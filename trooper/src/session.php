<?php
// Trooper — la connexion par les identifiants de l'ERP (29/11/2026, Sam : « je l'ouvre à moi, aux franchisés et aux
// consultants » ; il choisit la connexion par les identifiants de l'ERP). Trois réalms de l'ERP (TFBuddy) :
//   admin      → le siège (le PDG ; les autres comptes du siège : consultant par défaut, le PDG les règle) ;
//   consultant → un consultant (ses magasins : GET /consultant/shops, avec SES droits) ;
//   owner      → un franchisé (ses magasins : GET /owner/shops).
// Troop ne garde aucun mot de passe : il les présente à l'ERP, qui tranche. Les jetons rendus par l'ERP (pour lire
// avec les droits de la personne) sont gardés chiffrés (clé maîtresse hors base, hors web : <cles>/maitre.key, voir secrets.php).
// Le cookie troop_s porte un numéro de session et un secret tiré au hasard ; la base n'en garde que l'empreinte.
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_COOKIE_TROOP = 'troop_s';
const TR_SESSION_DUREE = 2592000;   // 30 jours
const TR_REALM_PROFIL = ['admin' => 'pdg', 'consultant' => 'consultant', 'owner' => 'franchise'];

/** Le client n'a pas d'ERP pour la connexion : pas d'adresse (réglage erp.url), ou une adresse qui n'est pas permise.
 *  La page le dit tel quel (public/api/connexion.php, 502), sans autre détail. */
final class TrSansErp extends RuntimeException {
    public function __construct() { parent::__construct("ce client n'a pas d'ERP pour la connexion"); }
}

/** L'adresse de l'API de l'ERP du client courant (lot 2, tâche 7) : son réglage erp.url (https://…/api/v1 ; les
 *  adresses d'essai permises sont celles de tr_connexion_url_valable), posé sur le serveur (php bin/connexion.php erp <url>) ou par
 *  l'export du lot 5. Sans elle : TrSansErp. */
function tr_erp_base(): string {
    $u = rtrim(trim((string) tr_reglage('erp.url', '')), '/');
    if ($u === '' || !tr_connexion_url_valable($u)) throw new TrSansErp();
    return $u;
}

/** Un appel à l'ERP : [code HTTP, corps décodé]. */
function tr_erp_http(string $methode, string $chemin, ?array $corps = null, string $jeton = '', int $delai = 25): array {
    $ch = curl_init(tr_erp_base() . $chemin);
    $h = ['Accept: application/json', 'Content-Type: application/json', 'User-Agent: trooper'];
    if ($jeton !== '') $h[] = 'Authorization: Bearer ' . $jeton;
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h,
        CURLOPT_TIMEOUT => $delai, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false]);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new RuntimeException('ERP injoignable : ' . $err);
    $j = json_decode((string) $r, true);
    return [$code, is_array($j) ? $j : []];
}

/** Les jetons d'une réponse de connexion, quelle que soit son enveloppe. */
function tr_erp_jetons(array $b): array {
    $d = is_array($b['data'] ?? null) ? $b['data'] : [];
    $pick = static function (array $cles) use ($b, $d): string {
        foreach ($cles as $k) foreach ([$b[$k] ?? null, $d[$k] ?? null] as $v) if (is_string($v) && $v !== '') return $v;
        return '';
    };
    $exp = 0;
    foreach ([$b['expires_in'] ?? null, $d['expires_in'] ?? null] as $v) if (is_numeric($v)) { $exp = (int) $v; break; }
    return ['acces' => $pick(['access_token', 'token']), 'renouvellement' => $pick(['refresh_token']), 'expire' => time() + ($exp > 60 ? $exp : 900) - 30];
}

/** Les magasins de la personne, lus avec SES droits (l'ERP filtre) : [[id, nom], …]. */
function tr_erp_magasins(string $realm, string $jeton): array {
    if (!in_array($realm, ['consultant', 'owner'], true)) return [];
    [$code, $b] = tr_erp_http('GET', '/' . $realm . '/shops', null, $jeton);
    if ($code !== 200) return [];
    $l = $b['data'] ?? $b;
    if (is_array($l) && isset($l['shops']) && is_array($l['shops'])) $l = $l['shops'];
    if (is_array($l) && isset($l['items']) && is_array($l['items'])) $l = $l['items'];
    $out = [];
    foreach (is_array($l) ? $l : [] as $s) {
        if (!is_array($s)) continue;
        $id = (int) ($s['id'] ?? $s['shop_id'] ?? $s['shopId'] ?? 0);
        if ($id > 0) $out[] = ['id' => $id, 'nom' => mb_substr((string) ($s['name'] ?? $s['nom'] ?? $s['label'] ?? ('Magasin ' . $id)), 0, 120)];
    }
    return $out;
}

// ---------------------------------------------------------------------------- les PDG
/** Les téléphones des PDG (le réglage acces.pdg) : un compte du siège qui s'y trouve a tout. */
function tr_pdg_telephones(): array {
    return array_values(array_filter(array_map('tr_telephone_normal', explode(',', (string) tr_reglage('acces.pdg', ''))), static fn($t) => $t !== ''));
}

/**
 * Le client d'une connexion (lot 2, L2-R4/R14) : le téléphone est cherché chez TOUS les clients actifs, parmi leurs
 * personnes actives (la seule lecture de ai_tro_personnes hors du client courant, d'où le _brut). Un seul client : le
 * sien. Plusieurs : la connexion doit nommer le client ($slug), sinon 400 « précisez le client ». Inconnu partout : le
 * seul client de la plateforme s'il est actif (tr_client_seul, src/client.php ; la mise en route du lot 1 : le premier
 * compte du siège y devient le dirigeant, les autres y sont créés à leur première connexion) ; dès qu'un deuxième client
 * existe, suspendu compris, plus de repli. Rend null quand rien ne va : un slug qui n'est pas un des clients de la
 * personne, un téléphone inconnu quand il y a plusieurs clients (la connexion répond alors comme à un mauvais mot de
 * passe : rien ne dit si le numéro ou le client existe).
 */
function tr_connexion_client(string $tel, string $slug): ?int {
    $l = tr_tous_brut("SELECT DISTINCT p.client_id, c.slug FROM ai_tro_personnes p JOIN ai_tro_clients c ON c.id = p.client_id
        WHERE p.telephone = ? AND p.actif = 1 AND c.statut = 'actif' ORDER BY p.client_id", [$tel]);
    if (!$l) {
        $seul = tr_client_seul();
        if ($seul === null) return null;
        $l = [['client_id' => $seul, 'slug' => (string) tr_val_brut('SELECT slug FROM ai_tro_clients WHERE id = ?', [$seul])]];
    }
    if ($slug !== '') {
        foreach ($l as $r) if ((string) $r['slug'] === $slug) return (int) $r['client_id'];
        return null;
    }
    if (count($l) > 1) throw new InvalidArgumentException('ce numéro est dans plusieurs clients : précisez le client', 400);
    return (int) $l[0]['client_id'];
}

/**
 * Se connecter : le téléphone et le mot de passe ; le réalm de l'ERP se TROUVE d'après le téléphone (29/11/2026, Sam :
 * « en fonction du téléphone, on dit quelle session il a ») : celui de son profil s'il est déjà au back office, sinon
 * siège, puis consultant, puis franchisé — le premier où l'ERP dit oui. Un réalm donné ('admin' pour le back office)
 * n'essaie que celui-là. Rend la personne. Le client se trouve d'après le téléphone (tr_connexion_client ; $client, son
 * slug, quand le numéro est chez plusieurs) et se fixe avant de demander à l'ERP ; la session naît chez lui. Le premier
 * compte du siège qui se connecte quand aucun dirigeant n'a encore de téléphone le devient (la mise en route ; le back
 * office le montre et le change). Les échecs se comptent par téléphone, à la plateforme (le client n'est pas encore
 * connu) : 5 en un quart d'heure ferment le numéro.
 */
function tr_connecter_erp(string $realm, string $telephone, string $mdp, string $client = ''): array {
    if ($realm !== '' && $realm !== 'auto' && !isset(TR_REALM_PROFIL[$realm])) throw new InvalidArgumentException('type de compte inconnu');
    $tel = tr_telephone_normal($telephone);
    if ($tel === '' || $mdp === '') throw new InvalidArgumentException('téléphone et mot de passe');
    $cleEssais = 'connexion.echecs.' . substr(hash('sha256', $tel), 0, 16);
    [$n, $quand] = array_map('intval', explode('|', (string) tr_reglage_de(0, $cleEssais, '0|0')) + [1 => 0]);
    if ($n >= 5 && time() - $quand < 900) throw new InvalidArgumentException('Trop d\'essais. Réessaie dans un quart d\'heure.');
    $refus = static function () use ($cleEssais, $n): never {
        tr_reglage_ecrire_de(0, $cleEssais, ($n + 1) . '|' . time());
        usleep(400000);
        throw new InvalidArgumentException('Téléphone ou mot de passe incorrect.');
    };
    $c = tr_connexion_client($tel, trim($client));
    if ($c === null) $refus();
    try { tr_client_fixer($c); } catch (TrClientRefuse $e) { $refus(); }
    tr_erp_base();   // un client sans ERP : TrSansErp, avant tout essai
    $connu = tr_un('SELECT profil FROM ai_tro_personnes WHERE client_id = ? AND telephone = ?', [tr_client(), $tel]);
    $ordre = $realm !== '' && $realm !== 'auto' ? [$realm]
        : array_values(array_unique(array_filter([$connu ? (TR_PROFIL_REALM[$connu['profil']] ?? null) : null, 'admin', 'consultant', 'owner'])));
    $codes = [];
    foreach ($ordre as $r) {
        [$code, $b] = tr_erp_http('POST', '/' . $r . '/auth/login', ['phone' => $tel, 'password' => $mdp]);
        $codes[] = $code;
        if ($code === 200) { $realm = $r; break; }
        if ($code >= 500 || $code === 0) throw new RuntimeException("L'ERP a répondu $code à la connexion.");
    }
    if (($code ?? 0) !== 200) {
        if (array_intersect($codes, [401, 422])) $refus();
        if (count($ordre) === 1) {
            $qui = ['admin' => 'du siège', 'consultant' => 'consultant', 'owner' => 'franchisé'][$ordre[0]];
            throw new InvalidArgumentException("Ce compte n'est pas un compte $qui dans l'ERP.");
        }
        throw new InvalidArgumentException("Ce téléphone n'a pas de compte dans l'ERP (ni siège, ni consultant, ni franchisé).");
    }
    tr_reglage_ecrire_de(0, $cleEssais, null);
    $j = tr_erp_jetons($b);
    if ($j['acces'] === '') throw new RuntimeException("L'ERP n'a pas rendu de jeton.");

    $ligne = tr_un('SELECT * FROM ai_tro_personnes WHERE client_id = ? AND telephone = ?', [tr_client(), $tel]);
    $p = $ligne ? tr_personne_ligne($ligne) : null;
    $pdgs = tr_pdg_telephones();
    // La mise en route : le premier compte du siège est le dirigeant, tant qu'aucun dirigeant n'a de téléphone. Le
    // dirigeant sans téléphone (posé au passage du lot 2 ou à la création du premier client ; seul un client actif
    // unique en a un, tr_client_creer) prend alors le sien : il garde l'histoire d'avant (ses conversations, sa mémoire).
    if ($realm === 'admin' && !$pdgs && !(int) tr_val("SELECT COUNT(*) FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg' AND telephone <> ''", [tr_client()])) {
        tr_reglage_ecrire('acces.pdg', $tel);
        $pdgs = [$tel];
        $sansTel = $p ? null : tr_un("SELECT id FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg' AND actif = 1 AND telephone = '' ORDER BY id LIMIT 1", [tr_client()]);
        if ($sansTel) { tr_maj('ai_tro_personnes', (int) $sansTel['id'], ['telephone' => $tel, 'maj' => tr_maintenant()]); $p = tr_personne((int) $sansTel['id']); }
    }
    $profil = $realm === 'admin' ? (in_array($tel, $pdgs, true) ? 'pdg' : ($p['profil'] ?? 'consultant')) : TR_REALM_PROFIL[$realm];
    if ($p && $p['profil'] !== $profil && !($realm === 'admin' && in_array($p['profil'], ['pdg', 'consultant'], true))) {
        $attendu = ['pdg' => 'siège', 'consultant' => 'consultant', 'franchise' => 'franchisé'][$p['profil']];
        throw new InvalidArgumentException("Au back office de Troop, tu es « $attendu » : connecte-toi avec ce type de compte.");
    }
    if ($p && !$p['actif']) throw new InvalidArgumentException('Ton accès à Troop est suspendu. Demande au siège.');
    if ($realm === 'admin' && $p) $profil = in_array($tel, $pdgs, true) ? 'pdg' : $p['profil'];
    $magasins = tr_erp_magasins($realm, $j['acces']);
    $maj = ['profil' => $profil, 'realm' => $realm, 'derniere_connexion' => tr_maintenant(), 'maj' => tr_maintenant()];
    if ($magasins && $realm !== 'admin') $maj['magasins'] = json_encode($magasins, JSON_UNESCAPED_UNICODE);
    if ($p) { tr_maj('ai_tro_personnes', $p['id'], $maj); $id = $p['id']; }
    else $id = tr_inserer('ai_tro_personnes', $maj + ['nom' => ['pdg' => 'PDG', 'consultant' => 'Consultant', 'franchise' => 'Franchisé'][$profil] . ' ' . substr($tel, -4),
        'telephone' => $tel, 'magasins' => json_encode($magasins, JSON_UNESCAPED_UNICODE), 'fonctions_plus' => '[]', 'fonctions_moins' => '[]',
        'budget_jour' => null, 'actif' => 1, 'note' => 'créé à sa première connexion', 'cree' => tr_maintenant()]);

    $secret = bin2hex(random_bytes(24));
    $sid = tr_inserer('ai_tro_sessions', ['personne_id' => $id, 'empreinte' => hash('sha256', $secret), 'realm' => $realm,
        'jeton' => tr_chiffrer($j['acces']), 'renouvellement' => tr_chiffrer($j['renouvellement']), 'jeton_expire' => $j['expire'],
        'expire' => date('Y-m-d H:i:s', time() + TR_SESSION_DUREE), 'cree' => tr_maintenant(), 'vu' => tr_maintenant()]);
    tr_cookie(TR_COOKIE_TROOP, $sid . '.' . $secret, time() + TR_SESSION_DUREE);
    $moi = tr_personne($id);
    tr_moi_poser($moi);
    return $moi;
}

function tr_cookie(string $nom, string $val, int $exp): void {
    if (PHP_SAPI === 'cli' || headers_sent()) { $_COOKIE[$nom] = $val; return; }
    setcookie($nom, $val, ['expires' => $exp, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => (($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')]);
    $_COOKIE[$nom] = $val;
}

/** La session du cookie, si elle est valide : [session, personne] ; sinon null. */
function tr_session(): ?array {
    if (!tr_client_fixe()) return null;   // la page de connexion sans client (L2-R18) : aucune session n'a pu le fixer
    $c = (string) ($_COOKIE[TR_COOKIE_TROOP] ?? '');
    if (!preg_match('/^(\d+)\.([a-f0-9]{48})$/', $c, $m)) return null;
    $s = tr_un('SELECT * FROM ai_tro_sessions WHERE id = ? AND client_id = ?', [(int) $m[1], tr_client()]);
    if (!$s || !hash_equals((string) $s['empreinte'], hash('sha256', $m[2])) || strtotime((string) $s['expire']) < time()) return null;
    $p = tr_personne((int) $s['personne_id']);
    if (!$p || !$p['actif']) return null;
    if ($p['profil'] === 'pdg' || ($p['realm'] === 'admin' && in_array($p['telephone'], tr_pdg_telephones(), true))) $p['profil'] = 'pdg';
    if (strtotime((string) $s['vu']) < time() - 300) tr_q('UPDATE ai_tro_sessions SET vu = ? WHERE id = ? AND client_id = ?', [tr_maintenant(), (int) $s['id'], tr_client()]);
    return [$s, $p];
}

/** Pose la personne qui parle (tr_moi) d'après le cookie. Rend la personne, ou null sans session. */
function tr_session_ouvrir(): ?array {
    $s = tr_session();
    if (!$s) return null;
    tr_moi_poser($s[1]);
    $GLOBALS['TR_SESSION'] = $s[0];
    return $s[1];
}

function tr_deconnecter(): void {
    $s = tr_session();
    if ($s) tr_q('UPDATE ai_tro_sessions SET expire = ? WHERE id = ? AND client_id = ?', [tr_maintenant(), (int) $s[0]['id'], tr_client()]);
    tr_cookie(TR_COOKIE_TROOP, '', time() - 3600);
}

/** Le jeton de l'ERP de la personne connectée, renouvelé s'il a expiré. '' si elle n'en a pas. */
function tr_erp_jeton_moi(): string {
    $s = $GLOBALS['TR_SESSION'] ?? null;
    if (!is_array($s)) return '';
    if ((int) $s['jeton_expire'] > time()) return tr_dechiffrer((string) $s['jeton']);
    $r = tr_dechiffrer((string) $s['renouvellement']);
    if ($r === '') return '';
    [$code, $b] = tr_erp_http('POST', '/' . $s['realm'] . '/auth/refresh', ['refresh_token' => $r]);
    if ($code !== 200) return '';
    $j = tr_erp_jetons($b);
    if ($j['acces'] === '') return '';
    tr_q('UPDATE ai_tro_sessions SET jeton = ?, renouvellement = ?, jeton_expire = ? WHERE id = ? AND client_id = ?',
        [tr_chiffrer($j['acces']), tr_chiffrer($j['renouvellement'] ?: $r), $j['expire'], (int) $s['id'], tr_client()]);
    $GLOBALS['TR_SESSION'] = tr_un('SELECT * FROM ai_tro_sessions WHERE id = ? AND client_id = ?', [(int) $s['id'], tr_client()]);
    return $j['acces'];
}
