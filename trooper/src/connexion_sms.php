<?php
// ============================================================================
//  Trooper — la connexion par code SMS (lot 3 du socle, Task 1, 04/12/2026 ; maquettes validées par le PDG le
//  04/12/2026 : le téléphone, le code à 6 chiffres, le choix du compte). Un seul geste par écran.
//
//  1. Le téléphone (tr_sms_code_demander) : la réponse est TOUJOURS le même message, que le numéro ait accès ou non. Un
//     code ne part que si le numéro est celui d'au moins une personne active d'un client actif (but « connexion ») et
//     que les freins le permettent : 3 envois par numéro en 15 minutes, 20 par adresse en une heure (chaque demande
//     compte, numéro connu ou non). Le code : 6 chiffres, 300 secondes, 5 essais ; en base, son empreinte seulement
//     (HMAC par la clé maîtresse) ; un nouveau code efface les anciens de ce numéro et de ce but.
//  2. Le code (tr_sms_code_verifier) : le dernier code de ce numéro, pas échu, moins de 5 essais ; juste, il est effacé
//     (il ne sert qu'une fois).
//  3. Le compte (tr_comptes_du_tel) : les clients actifs où ce numéro est une personne active. Un seul : la session
//     s'ouvre tout de suite. Plusieurs : leurs noms se montrent alors seulement (jamais avant le bon code, L2-R28), et
//     l'empreinte d'un choix à usage unique est gardée 5 minutes (but « choix », cookie troop_c).
//  Les SMS de connexion partent au nom de la plateforme (son jeton SMSAPI, sms.plateforme_cle ; son expéditeur,
//  sms.plateforme_expediteur) : le client n'est pas connu avant le code. Le but « console » (l'exploitant, Task 2) a
//  sa place ici ; tant que la Task 2 ne l'a pas branché, il n'envoie rien (le même message).
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_SMS_MESSAGE = 'Si ce numéro a accès à Trooper, un code vient de partir.';
const TR_SMS_BUTS = ['connexion', 'console'];
const TR_SMS_CODE_DUREE = 300;      // secondes
const TR_SMS_CODE_ESSAIS = 5;
const TR_SMS_CHOIX_DUREE = 300;     // le choix du compte, après le bon code
const TR_COOKIE_CHOIX = 'troop_c';
/** Les freins : [sorte => [envois au plus, fenêtre en secondes]]. */
const TR_SMS_FREINS = ['tel' => [3, 900], 'ip' => [20, 3600]];

/** Un numéro saisi en chiffres E.164 sans « + » (32470000001) ; '' s'il est illisible. « 0470… » prend l'indicatif
 *  $pays ; « 0032… » et « +32… » le gardent. 8 à 15 chiffres, le premier n'est pas 0. */
function tr_tel_normaliser(string $saisi, string $pays = '32'): string {
    $b = trim($saisi);
    $d = (string) preg_replace('/\D+/', '', $b);
    if ($d === '') return '';
    if (!str_starts_with($b, '+')) {
        if (str_starts_with($d, '00')) $d = substr($d, 2);
        elseif (str_starts_with($d, '0')) $d = $pays . substr($d, 1);
    }
    return preg_match('/^[1-9]\d{7,14}$/', $d) ? $d : '';
}

/** L'adresse du visiteur : celle de la connexion ; derrière le relais du serveur (une adresse privée ou locale : le
 *  Traefik de WSB), la dernière de X-Forwarded-For, celle que le relais a ajoutée (les précédentes, le visiteur peut
 *  les écrire). */
function tr_ip_client(): string {
    $ra = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if ($ra !== '' && filter_var($ra, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        $l = array_map('trim', explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')));
        $der = (string) end($l);
        if (filter_var($der, FILTER_VALIDATE_IP) !== false) return $der;
    }
    return $ra;
}

/** Les comptes d'un numéro (chiffres E.164) : chaque client actif où il est une personne active, dans l'ordre des
 *  clients. Lu chez tous les clients (la seule lecture de ai_tro_personnes hors d'un client, d'où le _brut). */
function tr_comptes_du_tel(string $tel): array {
    if ($tel === '') return [];
    $l = tr_tous_brut("SELECT p.client_id, c.nom, p.id, p.profil FROM ai_tro_personnes p JOIN ai_tro_clients c ON c.id = p.client_id
        WHERE p.telephone = ? AND p.actif = 1 AND c.statut = 'actif' ORDER BY p.client_id, p.id", ['+' . $tel]);
    return array_map(static fn($r) => ['client_id' => (int) $r['client_id'], 'client' => (string) $r['nom'], 'personne_id' => (int) $r['id'],
        'profil' => (string) $r['profil']], $l);
}

/** Un frein compte une demande de plus ; rend true si elle reste sous le plafond de sa fenêtre. La clé (le numéro,
 *  l'adresse) n'est gardée qu'en empreinte : la table ne dit pas qui a essayé quoi. */
function tr_sms_frein(string $sorte, string $cle): bool {
    [$max, $fenetre] = TR_SMS_FREINS[$sorte];
    $k = hash('sha256', $sorte . '|' . $cle);
    $t = time();
    tr_q('UPDATE ai_tro_sms_freins SET compte = 0, debut = ? WHERE sorte = ? AND cle = ? AND debut <= ?', [$t, $sorte, $k, $t - $fenetre]);
    $plus = fn() => tr_q('UPDATE ai_tro_sms_freins SET compte = compte + 1 WHERE sorte = ? AND cle = ?', [$sorte, $k])->rowCount();
    if ($plus() === 0) {
        try { tr_q('INSERT INTO ai_tro_sms_freins (sorte, cle, compte, debut) VALUES (?, ?, 1, ?)', [$sorte, $k, $t]); }
        catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') throw $e;
            $plus();   // une autre demande l'a créé au même moment
        }
    }
    return (int) tr_val('SELECT compte FROM ai_tro_sms_freins WHERE sorte = ? AND cle = ?', [$sorte, $k]) <= $max;
}

/** L'empreinte d'un code : HMAC-SHA256 par la clé maîtresse, liée au but et au numéro. */
function tr_sms_empreinte(string $but, string $tel, string $code): string {
    return hash_hmac('sha256', $but . '|' . $tel . '|' . $code, tr_cle_maitre());
}

/**
 * Demande un code pour $but (connexion, console) et le numéro $tel (chiffres E.164, tr_tel_normaliser) depuis
 * l'adresse $ip. Rend toujours le message générique (TR_SMS_MESSAGE). Le code part si le numéro a accès (connexion :
 * une personne active d'un client actif ; console : un exploitant actif, branché par la Task 2, rien d'ici là) et que
 * les freins le permettent ; il remplace alors les anciens codes de ce numéro et de ce but. InvalidArgumentException :
 * un but inconnu.
 */
function tr_sms_code_demander(string $but, string $tel, string $ip): string {
    if (!in_array($but, TR_SMS_BUTS, true)) throw new InvalidArgumentException('but inconnu');
    if ($tel === '') return TR_SMS_MESSAGE;
    tr_q('DELETE FROM ai_tro_sms_codes WHERE expire < ?', [time()]);
    // Les deux freins comptent chaque demande, numéro connu ou non (l'un ne se lit pas à travers l'autre).
    $telOk = tr_sms_frein('tel', $but . '|' . $tel);
    $ipOk = tr_sms_frein('ip', $ip);
    $acces = match ($but) {
        'connexion' => tr_comptes_du_tel($tel) !== [],
        'console' => false,   // Task 2 : un exploitant actif à ce numéro
    };
    if (!$acces || !$telOk || !$ipOk) return TR_SMS_MESSAGE;
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    tr_q('DELETE FROM ai_tro_sms_codes WHERE telephone = ? AND but = ?', [$tel, $but]);
    tr_inserer('ai_tro_sms_codes', ['telephone' => $tel, 'but' => $but, 'empreinte' => tr_sms_empreinte($but, $tel, $code), 'essais' => 0,
        'expire' => time() + TR_SMS_CODE_DUREE, 'ip' => mb_substr($ip, 0, 45), 'cree' => tr_maintenant()]);
    $texte = sprintf('Trooper : votre code %s, valable 5 min', $code);
    // La ligne que les téléphones lisent pour remplir le code tout seuls (« @domaine #code ») : le domaine de la page.
    $hote = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (preg_match('/^[a-z0-9.-]{3,100}$/', $hote) && str_contains($hote, '.')) $texte .= "\n\n@" . $hote . ' #' . $code;
    if (!tr_sms_plateforme_envoyer($tel, $texte)) tr_q('DELETE FROM ai_tro_sms_codes WHERE telephone = ? AND but = ?', [$tel, $but]);
    return TR_SMS_MESSAGE;
}

/**
 * Vérifie le code d'un numéro pour $but : le dernier code de ce numéro et de ce but, pas échu, moins de 5 essais. Juste :
 * effacé (une fois), true. Faux : un essai de plus, false. $ip : gardé pour le journal du serveur seulement.
 */
function tr_sms_code_verifier(string $but, string $tel, string $code, string $ip): bool {
    if (!in_array($but, TR_SMS_BUTS, true) || $tel === '') return false;
    $r = tr_un('SELECT id, empreinte, essais, expire FROM ai_tro_sms_codes WHERE telephone = ? AND but = ? ORDER BY id DESC LIMIT 1', [$tel, $but]);
    if (!$r || (int) $r['expire'] <= time() || (int) $r['essais'] >= TR_SMS_CODE_ESSAIS) return false;
    $code = (string) preg_replace('/\D+/', '', $code);
    if (strlen($code) === 6 && hash_equals((string) $r['empreinte'], tr_sms_empreinte($but, $tel, $code))) {
        tr_q('DELETE FROM ai_tro_sms_codes WHERE id = ?', [(int) $r['id']]);
        return true;
    }
    tr_q('UPDATE ai_tro_sms_codes SET essais = essais + 1 WHERE id = ?', [(int) $r['id']]);
    if ((int) $r['essais'] + 1 >= TR_SMS_CODE_ESSAIS) error_log('trooper connexion : 5 essais faux pour un code (adresse ' . tr_sans_secret(mb_substr($ip, 0, 45)) . ')');
    return false;
}

/** L'empreinte d'un choix de compte, après le bon code : gardée 5 minutes, à usage unique ; son secret va dans le
 *  cookie troop_c. Un nouveau choix efface l'ancien de ce numéro. */
function tr_choix_ouvrir(string $tel): void {
    $secret = bin2hex(random_bytes(24));
    tr_q("DELETE FROM ai_tro_sms_codes WHERE telephone = ? AND but = 'choix'", [$tel]);
    tr_inserer('ai_tro_sms_codes', ['telephone' => $tel, 'but' => 'choix', 'empreinte' => hash('sha256', $secret), 'essais' => 0,
        'expire' => time() + TR_SMS_CHOIX_DUREE, 'ip' => '', 'cree' => tr_maintenant()]);
    tr_cookie(TR_COOKIE_CHOIX, $secret, time() + TR_SMS_CHOIX_DUREE);
}

/** Le numéro du choix du cookie troop_c, s'il vaut encore ; le choix est effacé (il ne sert qu'une fois), le cookie
 *  aussi. '' sinon. */
function tr_choix_prendre(): string {
    $secret = (string) ($_COOKIE[TR_COOKIE_CHOIX] ?? '');
    tr_cookie(TR_COOKIE_CHOIX, '', time() - 3600);
    if (!preg_match('/^[a-f0-9]{48}$/', $secret)) return '';
    $r = tr_un("SELECT id, telephone, expire FROM ai_tro_sms_codes WHERE but = 'choix' AND empreinte = ?", [hash('sha256', $secret)]);
    if (!$r) return '';
    tr_q('DELETE FROM ai_tro_sms_codes WHERE id = ?', [(int) $r['id']]);
    return (int) $r['expire'] > time() ? (string) $r['telephone'] : '';
}

/** Où revenir une fois la session ouverte (le paramètre « retour » de la page de connexion ; le back office y met
 *  « /admin/ ») : un chemin de ce site seulement. Il commence par « / » mais pas par « // » (un autre site pour le
 *  navigateur), sans schéma ; des caractères ASCII visibles, sans barre oblique inverse (« /\ » vaut « // » pour le
 *  navigateur), ni espace ni caractère de contrôle (il en retire certains avant de lire l'adresse) ; 200 au plus.
 *  Sinon '' : la page ouvre l'appli. */
function tr_chemin_retour(string $retour): string {
    return preg_match('~^/(?!/)[\x21-\x5b\x5d-\x7e]{0,199}$~D', $retour) ? $retour : '';
}

/**
 * Envoie un SMS au nom de la plateforme (les codes de connexion) : son jeton SMSAPI (sms.plateforme_cle), son
 * expéditeur (sms.plateforme_expediteur, facultatif). Les plateformes de SMSAPI l'une après l'autre (TROOPER_SMSAPI_URL
 * pour les tests) ; un expéditeur refusé (14) repart sans lui. Rend true si SMSAPI l'a pris. Un refus va au journal du
 * serveur, sans secret ; jamais à la page (la réponse reste la même).
 */
function tr_sms_plateforme_envoyer(string $tel, string $texte): bool {
    $jeton = trim((string) tr_plateforme_reglage('sms.plateforme_cle', ''));
    if ($jeton === '') { error_log('trooper connexion : aucun jeton SMSAPI de la plateforme (php bin/plateforme.php ecrire sms.plateforme_cle)'); return false; }
    $exp = trim((string) tr_plateforme_reglage('sms.plateforme_expediteur', ''));
    $f = trim((string) getenv('TROOPER_SMSAPI_URL'));
    $bases = $f !== '' ? [rtrim($f, '/')] : TR_SMS_PLATEFORMES;
    $dernier = '';
    foreach ($bases as $base) {
        foreach (array_values(array_unique([$exp, ''])) as $from) {
            $champs = ['to' => $tel, 'message' => $texte, 'encoding' => 'utf-8', 'format' => 'json'] + ($from !== '' ? ['from' => $from] : []);
            $ch = curl_init($base . '/sms.do');
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($champs), CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $jeton], CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 6]);
            $raw = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
            $res = $raw === false ? null : json_decode((string) $raw, true);
            if ($code >= 200 && $code < 300 && is_array($res) && !isset($res['error'])) return true;
            $err = is_array($res) ? (int) ($res['error'] ?? 0) : 0;
            $dernier = tr_sms_erreur($code, $res, $base);
            if ($err === 14) continue;                                   // expéditeur refusé : sans expéditeur
            if ($err === 101 || ($code === 401 && !$err)) continue 2;     // jeton refusé ici : l'autre plateforme
            break 2;
        }
    }
    error_log('trooper connexion : SMS du code non parti : ' . tr_sans_secret($dernier));
    return false;
}
