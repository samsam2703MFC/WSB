<?php
// ============================================================================
//  Trooper — la connexion par code SMS (lot 3 du socle, Task 1, 04/12/2026 ; maquettes validées par le PDG le
//  04/12/2026 : le téléphone, le code à 6 chiffres, le choix du compte). Un seul geste par écran.
//
//  1. Le téléphone (tr_sms_code_demander) : la réponse est TOUJOURS le même message, que le numéro ait accès ou non. Un
//     code ne part que si le numéro est celui d'au moins une personne active d'un client actif (but « connexion ») et
//     que les freins le permettent (T1-7, L2-R28 : personne ne bloque la connexion d'un autre) : 3 envois par numéro et
//     par adresse en 15 minutes, 20 demandes par adresse en une heure (chaque demande compte, numéro connu ou non), et
//     10 SMS par numéro en une heure, toutes adresses (le coût des SMS). Une IPv6 compte par son /64. Le code : 6
//     chiffres, 300 secondes, 5 essais ; en base, son empreinte seulement (HMAC par la clé maîtresse) ; un nouveau code
//     efface les anciens de ce numéro et de ce but.
//  2. Le code (tr_sms_code_verifier) : le dernier code de ce numéro, pas échu, moins de 5 essais ; chaque essai se
//     réserve d'un coup (des demandes simultanées ne passent pas la limite) ; juste, il est effacé, et seule la demande
//     qui l'efface passe (il ne sert qu'une fois). 20 essais faux par adresse en une heure ; la réponse met toujours la
//     même durée (TR_SMS_VERIFIER_DUREE, public/api/connexion.php).
//  3. Le compte (tr_comptes_du_tel) : les clients actifs où ce numéro est une personne active. Un seul : la session
//     s'ouvre tout de suite. Plusieurs : leurs noms se montrent alors seulement (jamais avant le bon code, L2-R28), et
//     l'empreinte d'un choix à usage unique est gardée 5 minutes (but « choix », cookie troop_c).
//  Les SMS de connexion partent au nom de la plateforme (son jeton SMSAPI, sms.plateforme_cle ; son expéditeur,
//  sms.plateforme_expediteur) : le client n'est pas connu avant le code. Le but « console » (l'exploitant, Task 2,
//  public/api/console.php) : un code part seulement vers un exploitant actif (P3) ; tout autre numéro, le même message
//  et les mêmes freins.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_SMS_MESSAGE = 'Si ce numéro a accès à Trooper, un code vient de partir.';
const TR_SMS_BUTS = ['connexion', 'console'];
const TR_SMS_CODE_DUREE = 300;      // secondes
const TR_SMS_CODE_ESSAIS = 5;
const TR_SMS_CHOIX_DUREE = 300;     // le choix du compte, après le bon code
const TR_COOKIE_CHOIX = 'troop_c';
/** Les freins : [sorte => [demandes au plus, fenêtre en secondes]] (T1-7). tel_ip : les envois vers un numéro depuis une
 *  adresse ; ip : les demandes d'une adresse ; tel : les SMS partis vers un numéro, toutes adresses (le coût), 10 par
 *  heure ; tel_jour : les mêmes, 20 par 24 heures (revue finale du lot 3, A2 : sur 10 par heure, 240 par jour) ;
 *  verifier : les essais faux d'une adresse. */
const TR_SMS_FREINS = ['tel_ip' => [3, 900], 'ip' => [20, 3600], 'tel' => [10, 3600], 'tel_jour' => [20, 86400], 'verifier' => [20, 3600]];
/** La durée de toute réponse à l'op verifier, en secondes : la même, qu'un code soit en cours ou non pour ce numéro. */
const TR_SMS_VERIFIER_DUREE = 0.4;
/** Le cookie d'appareil (T1-9) : « ce navigateur est déjà entré avec ce numéro », un an (tr_appareil_poser). */
const TR_COOKIE_APPAREIL = 'troop_a';
const TR_APPAREIL_DUREE = 31536000;
/** Un numéro sans indicatif ni 0 en tête : on ne devine pas son pays (T1-8). */
const TR_TEL_SANS_INDICATIF = "Ajoutez l'indicatif du pays, par exemple +48.";

/** Un numéro saisi en chiffres E.164 sans « + » (32470000001) ; '' s'il est illisible. « 0470… » prend l'indicatif
 *  $pays ; « 0032… » et « +32… » le gardent ; sans « + », sans 00 et sans 0 en tête (« 600 000 000 ») : '' (T1-8,
 *  tr_tel_sans_indicatif). 8 à 15 chiffres, le premier n'est pas 0. */
function tr_tel_normaliser(string $saisi, string $pays = '32'): string {
    $b = trim($saisi);
    $d = (string) preg_replace('/\D+/', '', $b);
    if ($d === '') return '';
    if (!str_starts_with($b, '+')) {
        if (str_starts_with($d, '00')) $d = substr($d, 2);
        elseif (str_starts_with($d, '0')) $d = $pays . substr($d, 1);
        else return '';
    }
    return preg_match('/^[1-9]\d{7,14}$/', $d) ? $d : '';
}

/** Le numéro saisi n'a ni « + », ni 00, ni 0 en tête : son pays ne se devine pas (TR_TEL_SANS_INDICATIF). */
function tr_tel_sans_indicatif(string $saisi): bool {
    $b = trim($saisi);
    $d = (string) preg_replace('/\D+/', '', $b);
    return $d !== '' && !str_starts_with($b, '+') && !str_starts_with($d, '0');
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

/** L'adresse telle que les freins la comptent : une IPv4 telle quelle (même écrite en IPv6, ::ffff:a.b.c.d) ; une IPv6
 *  par son /64, le bloc d'un seul abonné d'ordinaire (T1-7). */
function tr_ip_frein(string $ip): string {
    $b = @inet_pton($ip);
    if ($b === false) return $ip;
    if (strlen($b) === 4) return (string) inet_ntop($b);
    if (str_starts_with($b, str_repeat("\0", 10) . "\xff\xff")) return (string) inet_ntop(substr($b, 12));
    return inet_ntop(substr($b, 0, 8) . str_repeat("\0", 8)) . '/64';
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
        tr_sms_freins_purger($t);
        try { tr_q('INSERT INTO ai_tro_sms_freins (sorte, cle, compte, debut) VALUES (?, ?, 1, ?)', [$sorte, $k, $t]); }
        catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') throw $e;
            $plus();   // une autre demande l'a créé au même moment
        }
    }
    return (int) tr_val('SELECT compte FROM ai_tro_sms_freins WHERE sorte = ? AND cle = ?', [$sorte, $k]) <= $max;
}

/** Les lignes dont la fenêtre est finie s'en vont, chaque sorte la sienne (revue finale du lot 3, A8) : une entrée sans
 *  authentification écrit une ligne par numéro et par adresse ; à chaque ligne nouvelle, la table ne garde que les
 *  fenêtres ouvertes. Une ligne finie ne compte plus (tr_sms_frein la remet à zéro) : l'effacer ne change aucun frein. */
function tr_sms_freins_purger(int $t): void {
    $ou = []; $p = [];
    foreach (TR_SMS_FREINS as $sorte => [, $fenetre]) { $ou[] = '(sorte = ? AND debut <= ?)'; array_push($p, $sorte, $t - $fenetre); }
    tr_q('DELETE FROM ai_tro_sms_freins WHERE ' . implode(' OR ', $ou), $p);
}

/** Les plafonds d'un numéro, toutes adresses ($cle : « but|numéro ») : 10 SMS par heure (tel), 20 par 24 heures
 *  (tel_jour, A2). true si un SMS peut partir ; ne compte que les SMS qui partent (un refus du jour rend l'heure). */
function tr_sms_frein_numero(string $cle): bool {
    if (!tr_sms_frein('tel', $cle)) return false;
    if (tr_sms_frein('tel_jour', $cle)) return true;
    tr_sms_frein_rendre('tel', $cle);
    return false;
}

/** La valeur du cookie d'appareil pour un numéro (chiffres E.164) : un sel au hasard et le HMAC (clé maîtresse) du
 *  numéro et du sel ; le numéro n'y est jamais en clair. $sel : celui d'un cookie reçu, pour le vérifier. */
function tr_appareil_valeur(string $tel, ?string $sel = null): string {
    $sel ??= bin2hex(random_bytes(16));
    return $sel . '.' . hash_hmac('sha256', 'appareil|' . $tel . '|' . $sel, tr_cle_maitre());
}

/** À la connexion réussie (op verifier ou choisir ; le bon code de la console aussi, A3) : le cookie d'appareil de ce
 *  numéro, un an, httponly, Lax, secure en https (tr_cookie). Il ne donne aucun accès : il épargne seulement à son
 *  numéro les plafonds du numéro (10 SMS par heure, 20 par 24 heures). */
function tr_appareil_poser(string $tel): void {
    tr_cookie(TR_COOKIE_APPAREIL, tr_appareil_valeur($tel), time() + TR_APPAREIL_DUREE);
}

/** Le cookie d'appareil de la requête vaut-il pour CE numéro ? (hash_equals ; un autre numéro, un cookie trafiqué : non) */
function tr_appareil_reconnu(string $tel): bool {
    $c = tr_cookie_lu(TR_COOKIE_APPAREIL);
    if ($tel === '' || !preg_match('/^([a-f0-9]{32})\.[a-f0-9]{64}$/D', $c, $m)) return false;
    return hash_equals(tr_appareil_valeur($tel, $m[1]), $c);
}

/** Rend une demande comptée par tr_sms_frein (un essai de verifier qui s'est révélé juste : seuls les faux comptent). */
function tr_sms_frein_rendre(string $sorte, string $cle): void {
    tr_q('UPDATE ai_tro_sms_freins SET compte = compte - 1 WHERE sorte = ? AND cle = ? AND compte > 0', [$sorte, hash('sha256', $sorte . '|' . $cle)]);
}

/** Attend jusqu'à l'instant $fin (microtime) : une réponse de durée fixe, quel que soit le travail fait avant. */
function tr_attendre_jusqua(float $fin): void {
    $reste = $fin - microtime(true);
    if ($reste > 0) usleep((int) round($reste * 1e6));
}

/** L'empreinte d'un code : HMAC-SHA256 par la clé maîtresse, liée au but et au numéro. */
function tr_sms_empreinte(string $but, string $tel, string $code): string {
    return hash_hmac('sha256', $but . '|' . $tel . '|' . $code, tr_cle_maitre());
}

/**
 * Demande un code pour $but (connexion, console) et le numéro $tel (chiffres E.164, tr_tel_normaliser) depuis
 * l'adresse $ip. Rend toujours le message générique (TR_SMS_MESSAGE). Le code part si le numéro a accès (connexion :
 * une personne active d'un client actif ; console : un exploitant actif, ai_tro_exploitants, P3) et que
 * les freins le permettent ; il remplace alors les anciens codes de ce numéro et de ce but. $appareil : la requête
 * présente le cookie d'appareil de ce numéro (tr_appareil_reconnu) ; elle n'est pas comptée dans le plafond du numéro
 * (T1-9) et garde les freins de l'adresse. InvalidArgumentException : un but inconnu.
 */
function tr_sms_code_demander(string $but, string $tel, string $ip, bool $appareil = false): string {
    if (!in_array($but, TR_SMS_BUTS, true)) throw new InvalidArgumentException('but inconnu');
    if ($tel === '') return TR_SMS_MESSAGE;
    tr_q('DELETE FROM ai_tro_sms_codes WHERE expire < ?', [time()]);
    // Les freins de l'adresse comptent chaque demande, numéro connu ou non (l'un ne se lit pas à travers l'autre) : ils
    // ne bloquent que cette adresse (T1-7, L2-R28), adresse par adresse ; contre beaucoup d'adresses, seuls les plafonds
    // du numéro tiennent. Les plafonds du numéro, toutes adresses (10 par heure, 20 par 24 heures : tr_sms_frein_numero),
    // ne comptent que les SMS qui partent : des demandes freinées ne les usent pas ; un navigateur déjà entré avec ce
    // numéro (son cookie d'appareil) n'y compte pas, pour que quatre adresses qui les épuisent n'empêchent pas sa
    // personne d'entrer (T1-9).
    $ipf = tr_ip_frein($ip);
    $telIpOk = tr_sms_frein('tel_ip', $but . '|' . $tel . '|' . $ipf);
    $ipOk = tr_sms_frein('ip', $ipf);
    $comptes = $but === 'connexion' ? tr_comptes_du_tel($tel) : [];   // la console : l'exploitant, à aucun client
    $acces = match ($but) {
        'connexion' => $comptes !== [],
        'console' => tr_exploitant_du_tel($tel) !== null,   // un exploitant actif à ce numéro (P3), src/exploitants.php
    };
    if (!$acces || !$telIpOk || !$ipOk || (!$appareil && !tr_sms_frein_numero($but . '|' . $tel))) return TR_SMS_MESSAGE;
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    tr_q('DELETE FROM ai_tro_sms_codes WHERE telephone = ? AND but = ?', [$tel, $but]);
    tr_inserer('ai_tro_sms_codes', ['telephone' => $tel, 'but' => $but, 'empreinte' => tr_sms_empreinte($but, $tel, $code), 'essais' => 0,
        'expire' => time() + TR_SMS_CODE_DUREE, 'ip' => mb_substr($ip, 0, 45), 'cree' => tr_maintenant()]);
    // Dans la langue de l'écran qui l'a demandé (le cookie trooper_langue de la page de connexion, T4-2).
    $texte = tr_t('Trooper : votre code %s, valable 5 min', $code);
    // La ligne que les téléphones lisent pour remplir le code tout seuls (« @domaine #code ») : le domaine de la page.
    $hote = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (preg_match('/^[a-z0-9.-]{3,100}$/', $hote) && str_contains($hote, '.')) $texte .= "\n\n@" . $hote . ' #' . $code;
    if (!tr_sms_plateforme_envoyer($tel, $texte)) { tr_q('DELETE FROM ai_tro_sms_codes WHERE telephone = ? AND but = ?', [$tel, $but]); return TR_SMS_MESSAGE; }
    // Le SMS de connexion part toujours, budget du mois atteint ou non (sinon le client ne peut plus entrer voir
    // pourquoi), et se compte : à chaque client actif où ce numéro est une personne active, sa part (src/conso.php, T3-2),
    // hors du plafond du budget (TR_CONSO_HORS_BUDGET, A2).
    tr_conso_sms_connexion(array_column($comptes, 'client_id'));
    return TR_SMS_MESSAGE;
}

/**
 * Vérifie le code d'un numéro pour $but depuis l'adresse $ip : le dernier code de ce numéro et de ce but, pas échu, moins
 * de 5 essais. Chaque essai se réserve d'un coup (UPDATE … essais < 5 : des demandes simultanées ne passent pas la
 * limite) ; juste, seule la demande qui efface le code passe (il ne sert qu'une fois, une seule session). L'adresse a 20
 * essais faux par heure (frein « verifier ») : chaque essai y est compté d'abord, rendu s'il est juste ; au-delà, même le
 * bon code est refusé d'elle (pas d'un autre). Rend true si le code est juste.
 */
function tr_sms_code_verifier(string $but, string $tel, string $code, string $ip): bool {
    if (!in_array($but, TR_SMS_BUTS, true)) return false;
    $ipf = tr_ip_frein($ip);
    if (!tr_sms_frein('verifier', $ipf)) return false;
    $juste = tr_sms_code_essayer($but, $tel, $code, $ip);
    if ($juste) tr_sms_frein_rendre('verifier', $ipf);
    return $juste;
}

/** L'essai lui-même (tr_sms_code_verifier, sous le frein de l'adresse). */
function tr_sms_code_essayer(string $but, string $tel, string $code, string $ip): bool {
    if ($tel === '') return false;
    $r = tr_un('SELECT id, empreinte FROM ai_tro_sms_codes WHERE telephone = ? AND but = ? ORDER BY id DESC LIMIT 1', [$tel, $but]);
    if (!$r) return false;
    $id = (int) $r['id'];
    if (tr_q('UPDATE ai_tro_sms_codes SET essais = essais + 1 WHERE id = ? AND essais < ? AND expire > ?', [$id, TR_SMS_CODE_ESSAIS, time()])->rowCount() !== 1) return false;
    $code = (string) preg_replace('/\D+/', '', $code);
    if (strlen($code) === 6 && hash_equals((string) $r['empreinte'], tr_sms_empreinte($but, $tel, $code)))
        return tr_q('DELETE FROM ai_tro_sms_codes WHERE id = ?', [$id])->rowCount() === 1;
    if ((int) tr_val('SELECT essais FROM ai_tro_sms_codes WHERE id = ?', [$id]) >= TR_SMS_CODE_ESSAIS)
        error_log('trooper connexion : 5 essais faux pour un code (adresse ' . tr_sans_secret(mb_substr($ip, 0, 45)) . ')');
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

/** Le numéro du choix du cookie troop_c, s'il vaut encore ; le choix est effacé (il ne sert qu'une fois : seule la
 *  demande qui l'efface le prend), le cookie aussi. '' sinon. */
function tr_choix_prendre(): string {
    $secret = tr_cookie_lu(TR_COOKIE_CHOIX);
    tr_cookie(TR_COOKIE_CHOIX, '', time() - 3600);
    if (!preg_match('/^[a-f0-9]{48}$/', $secret)) return '';
    $r = tr_un("SELECT id, telephone FROM ai_tro_sms_codes WHERE but = 'choix' AND empreinte = ?", [hash('sha256', $secret)]);
    if (!$r) return '';
    if (tr_q('DELETE FROM ai_tro_sms_codes WHERE id = ? AND expire > ?', [(int) $r['id'], time()])->rowCount() === 1) return (string) $r['telephone'];
    tr_q('DELETE FROM ai_tro_sms_codes WHERE id = ?', [(int) $r['id']]);   // échu : effacé quand même
    return '';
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
