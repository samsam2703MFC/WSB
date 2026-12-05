<?php
// ============================================================================
//  Trooper — les connexions d'un client (lot 1 du socle, 04/12/2026 ; tous les types et leur écran : lot 4, Task 1).
//
//  Une ligne par connexion dans ai_tro_connexions : son type, son nom, son adresse de base, ses réglages (config, JSON),
//  son secret chiffré par la clé maîtresse (secrets.php) et son dernier essai (essai, JSON). Les types :
//    cockpit (url_formation), marketing, social (ds_url), landing  les applications du groupe, le jeton de Trooper ;
//    github (comptes, depots)   les dépôts du client : ses jetons GitHub dans le secret, séparés par des virgules
//                               (facultatifs : un dépôt public se lit sans jeton) ; depots, la liste du lot 2
//                               [{"nom": "compte/depot", "prive": false}] ; adresse par défaut https://api.github.com ;
//    smsapi (expediteur, pays)  le compte SMSAPI du client (ses SMS à lui) : son jeton dans le secret ;
//    manuelle                   une API saisie à la main (Task 3) : plusieurs par client, chacune sous son nom ;
//    tfbuddy                    réservé : jamais enregistré, l'écran dit « Arrive avec le protocole TF Buddy ».
//  Une seule connexion de chaque type, sauf manuelle (index unique (client_id, type, nom)).
//  Un seul client HTTP pour les applications du groupe, tr_service : l'en-tête X-Trooper-Jeton, jamais de cookie ni
//  d'autre identité, jamais de redirection suivie. HTTPS seulement ; http:// admis vers 127.0.0.1 et localhost (les
//  tests), jamais d'identifiants dans l'adresse. Un secret ne sort jamais : ni journal, ni erreur, ni réponse à Claude
//  ou au navigateur ; l'écran n'en voit que les 4 derniers caractères. Une clé ne suit pas une adresse vers un autre
//  serveur sans être ressaisie (sinon une session pourrait l'envoyer chez elle, par « Tester »).
//  Saisie : l'écran « Connexions » du back office (public/api/admin.php), ou sur le serveur, php bin/connexion.php.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les types de connexion et les clés de config admises en plus de l'adresse, dans l'ordre de l'écran. La Formation
 *  est la connexion du cockpit, à son adresse url_formation (type « formation » de tr_service). */
const TR_CONNEXION_TYPES = ['cockpit' => ['url_formation'], 'marketing' => [], 'social' => ['ds_url'], 'landing' => [],
    'github' => ['comptes', 'depots'], 'smsapi' => ['expediteur', 'pays'], 'manuelle' => [], 'tfbuddy' => []];

/** Les clés de config qui sont des adresses (vérifiées comme l'adresse de base). */
const TR_CONNEXION_ADRESSES = ['url_formation', 'ds_url'];

/** Les types réservés : connus, jamais enregistrés (« Arrive avec le protocole TF Buddy »). */
const TR_CONNEXION_RESERVEES = ['tfbuddy'];

/** Les types qu'un client peut avoir plusieurs fois, chacune sous son nom ; des autres, une seule. */
const TR_CONNEXION_PLUSIEURS = ['manuelle'];

/** Le nom par défaut de chaque type, et son adresse par défaut quand il en a une (GitHub, SMSAPI). */
const TR_CONNEXION_DEFAUTS = ['cockpit' => ['Cockpit', ''], 'marketing' => ['Marketing', ''], 'social' => ['Social', ''], 'landing' => ['Site Landing', ''],
    'github' => ['GitHub', 'https://api.github.com'], 'smsapi' => ['SMSAPI', 'https://api.smsapi.com'], 'manuelle' => ['', ''], 'tfbuddy' => ['TF Buddy', '']];

/** Les actions à confirmer qui passent par une connexion (genre => type) : retirée, ses actions en attente échouent,
 *  « connexion retirée » (tr_connexion_retirer). La Task 3 y ajoute celles des API saisies. */
const TR_ACTIONS_CONNEXION = ['sms' => 'smsapi', 'pull_request' => 'github', 'facebook' => 'social', 'formation' => 'cockpit'];

/** Les noms pour les messages (« pas de connexion au cockpit »). */
const TR_CONNEXION_NOMS = ['cockpit' => 'au cockpit', 'formation' => 'à la Formation du cockpit', 'marketing' => 'au Marketing',
    'social' => 'au Social', 'landing' => 'au site Landing', 'github' => 'à GitHub', 'smsapi' => 'à SMSAPI'];

/** Une adresse permise : https://, ou http:// vers 127.0.0.1 / localhost ; jamais d'identifiants, d'espace ni de \. */
function tr_url_permise(string $url): bool {
    if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) return false;
    $p = parse_url($url);
    if (!is_array($p) || empty($p['scheme']) || empty($p['host']) || isset($p['user']) || isset($p['pass'])) return false;
    $s = strtolower((string) $p['scheme']); $h = strtolower((string) $p['host']);
    if ($s === 'https') return true;
    return $s === 'http' && in_array($h, ['127.0.0.1', 'localhost'], true);
}

/** Une adresse de base valable : permise, sans paramètres ni ancre. Vérifiée à l'enregistrement ET à chaque lecture. */
function tr_connexion_url_valable(string $url): bool { return tr_url_permise($url) && !preg_match('/[?#]/', $url); }

/** Une adresse de base à enregistrer : valable, sans / final. Lève InvalidArgumentException. */
function tr_connexion_url(string $url, string $quoi): string {
    $url = rtrim(trim($url), '/');
    if (!tr_connexion_url_valable($url))
        throw new InvalidArgumentException(tr_t('%s refusée : https://…, ou http:// vers 127.0.0.1 ou localhost, sans identifiants ni paramètres', $quoi));
    return $url;
}

/** Le jeton de Trooper : 16 caractères au moins, ASCII imprimable, sans espace ni retour à la ligne (il part dans un
 *  en-tête HTTP). Lève InvalidArgumentException, sans jamais répéter le jeton. */
function tr_connexion_jeton_verifier(string $jeton): void {
    if (!preg_match('/^[\x21-\x7e]{16,}$/D', $jeton))
        throw new InvalidArgumentException(tr_t('jeton refusé : 16 caractères au moins, ASCII imprimable, sans espace ni retour à la ligne'));
}

/** Le secret d'un type, vérifié et normalisé (jamais répété dans un refus) : GitHub, un ou plusieurs jetons séparés
 *  par des virgules (ghp_…, github_pat_…), rangés sans espace ni doublon ; SMSAPI, son jeton OAuth ; les autres, le
 *  jeton de Trooper. */
function tr_connexion_secret(string $type, string $jeton): string {
    $jeton = trim($jeton);
    if ($type === 'github') {
        $l = array_values(array_unique(array_filter(array_map('trim', explode(',', $jeton)), fn($x) => $x !== '')));
        foreach ($l as $j) if (!preg_match('/^(gh[pousr]_|github_pat_)[A-Za-z0-9_]{20,}$/D', $j)) throw new InvalidArgumentException(tr_t('jeton GitHub invalide (ghp_… ou github_pat_…)'));
        return implode(',', $l);
    }
    if ($type === 'smsapi') {
        if (!preg_match('/^[A-Za-z0-9_\-.]{20,200}$/D', $jeton)) throw new InvalidArgumentException(tr_t('jeton SMSAPI invalide'));
        return $jeton;
    }
    tr_connexion_jeton_verifier($jeton);
    return $jeton;
}

/** Une valeur de config d'un type, vérifiée et normalisée ; null pour une valeur vide (la clé s'efface).
 *  InvalidArgumentException sinon, en clair. Les comptes et l'expéditeur arrivent aussi en texte (bin/connexion.php). */
function tr_connexion_config_valeur(string $type, string $cle, mixed $v): mixed {
    if (in_array($cle, TR_CONNEXION_ADRESSES, true)) {
        if (!is_string($v)) throw new InvalidArgumentException(tr_t('%s : une adresse est attendue', $cle));
        $v = trim($v);
        return $v === '' ? null : tr_connexion_url($v, $cle);
    }
    switch ($cle) {
        case 'comptes': {   // les comptes GitHub du client : une liste, ou leur texte séparé par des virgules
            $l = is_string($v) ? preg_split('/[\s,]+/', $v, -1, PREG_SPLIT_NO_EMPTY) : $v;
            if (!is_array($l) || !array_is_list($l) || count($l) > 50) throw new InvalidArgumentException(tr_t('comptes : une liste de comptes GitHub (50 au plus)'));
            $out = [];
            foreach ($l as $c) {
                $c = is_string($c) ? trim($c) : '';
                if (!preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})$/D', $c)) throw new InvalidArgumentException(tr_t('comptes : le nom d\'un compte GitHub est attendu'));
                if (!in_array(strtolower($c), array_map('strtolower', $out), true)) $out[] = $c;
            }
            return $out ?: null;
        }
        case 'depots': return tr_depots_valider($v) ?: null;   // la forme du lot 2 (src/depots.php)
        case 'expediteur': {
            $v = is_scalar($v) ? trim((string) $v) : null;
            if ($v === null || !preg_match('/^[A-Za-z0-9 .\-]{0,11}$/D', $v)) throw new InvalidArgumentException(tr_t('expéditeur des SMS : 11 lettres ou chiffres au plus, le nom validé chez SMSAPI'));
            return $v === '' ? null : $v;
        }
        case 'pays': {
            $v = is_scalar($v) ? trim((string) $v) : null;
            if ($v === null || ($v !== '' && !preg_match('/^[1-9]\d{0,3}$/D', $v))) throw new InvalidArgumentException(tr_t('pays : l\'indicatif, de 1 à 4 chiffres (32, 48…)'));
            return $v === '' ? null : $v;
        }
    }
    throw new InvalidArgumentException(tr_t('réglage inconnu pour « %s » : %s', $type, $cle));
}

/** La config à enregistrer : les clés du type seulement (une autre : refusée, avec celles qui sont admises), chaque
 *  valeur vérifiée ; les vides retirées. */
function tr_connexion_config_valider(string $type, array $config): array {
    $admises = TR_CONNEXION_TYPES[$type] ?? [];
    $inconnues = array_diff(array_map('strval', array_keys($config)), $admises);
    if ($inconnues) throw new InvalidArgumentException(tr_t('réglage inconnu pour « %s » : %s', $type, implode(', ', $inconnues))
        . ($admises ? ' (' . tr_t('admis : %s', implode(', ', $admises)) . ')' : ''));
    $cfg = [];
    foreach ($config as $k => $v) {
        $v = tr_connexion_config_valeur($type, (string) $k, $v);
        if ($v !== null) $cfg[(string) $k] = $v;
    }
    return $cfg;
}

/** La config lue en base, revérifiée (une ligne modifiée hors de tr_connexion_ecrire) : une valeur qui ne serait plus
 *  valable est ignorée, jamais une exception. */
function tr_connexion_config_lue(string $type, mixed $config): array {
    $cfg = is_array($config) ? $config : json_decode((string) $config, true);
    $out = [];
    foreach (TR_CONNEXION_TYPES[$type] ?? [] as $k) {
        if (!is_array($cfg) || !array_key_exists($k, $cfg)) continue;
        try { $v = tr_connexion_config_valeur($type, $k, $cfg[$k]); } catch (InvalidArgumentException $e) { continue; }
        if ($v !== null) $out[$k] = $v;
    }
    return $out;
}

/** Le serveur d'une adresse : schéma, hôte et port, en minuscules ('' sans hôte). Un secret ne va qu'à son serveur. */
function tr_connexion_hote(string $url): string {
    $p = parse_url($url);
    if (!is_array($p) || empty($p['host'])) return '';
    $s = strtolower((string) ($p['scheme'] ?? ''));
    return $s . '://' . strtolower((string) $p['host']) . ':' . (int) ($p['port'] ?? ($s === 'https' ? 443 : 80));
}

/**
 * La connexion d'un type, celle du client courant (lot 2 : la seule porte des connexions vers le client, tr_service et
 * les autres passent par elle) : ['url' => …, 'jeton' => le secret en clair, …config], ou null (absente ou inactive).
 * « formation » : la connexion du cockpit, à son url_formation (null sans elle). Un secret illisible (clé maîtresse
 * changée) rend 'jeton' => '' : l'application répond alors son 401, jamais d'exception ici. Un type qu'un client a
 * plusieurs fois (manuelle) ou réservé (tfbuddy) n'a pas de connexion par son type : null.
 * Les adresses sont revérifiées à la lecture (une ligne modifiée en base, hors tr_connexion_ecrire) : une adresse de
 * base qui ne serait plus valable rend la connexion absente (null) ; une valeur de config qui ne le serait plus est
 * ignorée.
 */
function tr_connexion(string $type): ?array {
    if ($type === 'formation') {
        $c = tr_connexion('cockpit');
        $u = (string) ($c['url_formation'] ?? '');
        return $c === null || $u === '' ? null : ['url' => $u] + $c;
    }
    if (!isset(TR_CONNEXION_TYPES[$type]) || in_array($type, TR_CONNEXION_PLUSIEURS, true) || in_array($type, TR_CONNEXION_RESERVEES, true)) return null;
    $r = tr_un('SELECT url, config, secret, actif FROM ai_tro_connexions WHERE client_id = ? AND type = ? ORDER BY id LIMIT 1', [tr_client(), $type]);
    if ($r === null || !(int) $r['actif'] || !tr_connexion_url_valable((string) $r['url'])) return null;
    return ['url' => rtrim((string) $r['url'], '/'), 'jeton' => tr_dechiffrer((string) $r['secret'])] + tr_connexion_config_lue($type, $r['config']);
}

function tr_a_connexion(string $type): bool { return tr_connexion($type) !== null; }

/** Une connexion du client courant par son numéro (active ou non), la ligne en base ; null si elle n'est pas à lui. */
function tr_connexion_ligne(int $id): ?array {
    return tr_un('SELECT * FROM ai_tro_connexions WHERE id = ? AND client_id = ?', [$id, tr_client()]);
}

/**
 * Enregistre (ou remplace) une connexion et l'active ; rend son numéro. $config : les clés de TR_CONNEXION_TYPES,
 * vérifiées (elle remplace l'ancienne). $jeton : null garde le secret actuel, '' l'efface, sinon il est vérifié
 * (tr_connexion_secret) puis chiffré. Le secret actuel ne suit pas une adresse vers un autre serveur : il est alors
 * à ressaisir (refus), sauf $cleAilleurs (bin/connexion.php : l'exploitant, sur le serveur, qui voit déjà tout).
 * $nom : le nom à l'écran (le défaut du type s'il est vide ; obligatoire pour une API saisie). $id : la connexion à
 * modifier (du client courant, du même type) ; sans lui, celle du type (une seule par type), ou celle de ce nom
 * (manuelle). Un type réservé (tfbuddy) : refusé, code 400. Le dernier essai s'efface quand l'adresse ou le secret
 * changent, ou quand la connexion revient.
 */
function tr_connexion_ecrire(string $type, string $url, array $config = [], ?string $jeton = null, ?string $nom = null, ?int $id = null, bool $cleAilleurs = false): int {
    if (in_array($type, TR_CONNEXION_RESERVEES, true)) throw new InvalidArgumentException(tr_t('Arrive avec le protocole TF Buddy'), 400);
    if (!isset(TR_CONNEXION_TYPES[$type]))
        throw new InvalidArgumentException(tr_t('type de connexion inconnu : %s', implode(', ', array_diff(array_keys(TR_CONNEXION_TYPES), TR_CONNEXION_RESERVEES))));
    $plusieurs = in_array($type, TR_CONNEXION_PLUSIEURS, true);
    $ligne = null;
    if ($id !== null) {
        $ligne = tr_connexion_ligne($id);
        if ($ligne === null) throw new InvalidArgumentException(tr_t('connexion inconnue'), 404);
        if ($ligne['type'] !== $type) throw new InvalidArgumentException(tr_t('une connexion ne change pas de type'));
    }
    $nom = trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string) $nom));
    if (mb_strlen($nom) > 120) throw new InvalidArgumentException(tr_t('nom : 120 caractères au plus'));
    if ($plusieurs && $nom === '') throw new InvalidArgumentException(tr_t('le nom de la connexion est attendu'));
    if ($ligne === null) $ligne = $plusieurs
        ? tr_un('SELECT * FROM ai_tro_connexions WHERE client_id = ? AND type = ? AND nom = ?', [tr_client(), $type, $nom])
        : tr_un('SELECT * FROM ai_tro_connexions WHERE client_id = ? AND type = ? ORDER BY id LIMIT 1', [tr_client(), $type]);
    if ($nom === '') $nom = (string) ($ligne['nom'] ?? '') ?: TR_CONNEXION_DEFAUTS[$type][0];
    if ($plusieurs && $ligne !== null && tr_un('SELECT id FROM ai_tro_connexions WHERE client_id = ? AND type = ? AND nom = ? AND id <> ?', [tr_client(), $type, $nom, (int) $ligne['id']]))
        throw new InvalidArgumentException(tr_t('une autre connexion porte déjà ce nom'));
    $url = tr_connexion_url(trim($url) === '' ? TR_CONNEXION_DEFAUTS[$type][1] : $url, tr_t('adresse'));
    $cfg = tr_connexion_config_valider($type, $config);
    if ($jeton !== null && trim($jeton) !== '') $jeton = tr_connexion_secret($type, $jeton);
    elseif ($jeton !== null) $jeton = '';
    $ancien = (string) ($ligne['secret'] ?? '');
    if ($jeton === null && $ancien !== '' && !$cleAilleurs && tr_connexion_hote((string) $ligne['url']) !== tr_connexion_hote($url))
        throw new InvalidArgumentException(tr_t('une adresse sur un autre serveur : la clé est à ressaisir (elle ne suit pas l\'adresse)'));
    $l = ['nom' => $nom, 'url' => $url, 'config' => $cfg ? json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
        'secret' => $jeton === null ? ($ancien !== '' ? $ancien : null) : ($jeton === '' ? null : tr_chiffrer($jeton)), 'actif' => 1, 'maj' => tr_maintenant()];
    if ($ligne === null) return tr_inserer('ai_tro_connexions', ['type' => $type] + $l);
    if ((string) $ligne['url'] !== $url || $jeton !== null || !(int) $ligne['actif']) $l['essai'] = null;
    tr_maj('ai_tro_connexions', (int) $ligne['id'], $l);
    return (int) $ligne['id'];
}

/**
 * Pose une partie d'une connexion d'un type (une seule par type) : la roue de l'appli et bin/plateforme.php
 * client-reglage (src/client.php) y rangent le jeton SMSAPI, l'expéditeur, le pays, les jetons GitHub, les dépôts
 * connus. $config : les clés à changer (null ou vide : la clé s'efface), le reste gardé ; $jeton comme
 * tr_connexion_ecrire. La connexion est créée si elle manque (à l'adresse par défaut du type), et active ; rend son
 * numéro (0 : rien à poser, aucune connexion créée).
 */
function tr_connexion_poser(string $type, array $config = [], ?string $jeton = null): int {
    $r = tr_un('SELECT * FROM ai_tro_connexions WHERE client_id = ? AND type = ? ORDER BY id LIMIT 1', [tr_client(), $type]);
    $vide = fn($v) => $v === null || $v === '' || $v === [];
    if ($r === null && ($jeton === null || $jeton === '') && !array_filter($config, fn($v) => !$vide($v))) return 0;   // rien à poser : rien de créé
    $cfg = array_filter(array_merge($r ? tr_connexion_config_lue($type, $r['config']) : [], $config), fn($v) => !$vide($v));
    $url = $r !== null && tr_connexion_url_valable((string) $r['url']) ? (string) $r['url'] : TR_CONNEXION_DEFAUTS[$type][1];
    return tr_connexion_ecrire($type, $url, $cfg, $jeton, $r['nom'] ?? null, $r !== null ? (int) $r['id'] : null);
}

/** Les connexions enregistrées, actives ou non, SANS leur secret : id, type, nom, url, config, actif, permise
 *  (l'adresse de base est valable : sinon la connexion compte comme absente), jeton (oui / non / illisible). Pour
 *  l'opérateur (bin/connexion.php). */
function tr_connexions_liste(): array {
    $out = [];
    foreach (tr_tous('SELECT id, type, nom, url, config, secret, actif, maj FROM ai_tro_connexions WHERE client_id = ? ORDER BY type, id', [tr_client()]) as $r) {
        $s = (string) $r['secret'];
        $out[] = ['id' => (int) $r['id'], 'type' => (string) $r['type'], 'nom' => (string) $r['nom'], 'url' => (string) $r['url'],
            'config' => json_decode((string) $r['config'], true) ?: [], 'actif' => (bool) (int) $r['actif'],
            'permise' => tr_connexion_url_valable((string) $r['url']), 'maj' => $r['maj'],
            'jeton' => $s === '' ? 'non' : (tr_dechiffrer($s) !== '' ? 'oui' : 'illisible')];
    }
    return $out;
}

/**
 * Les connexions actives du client courant pour l'écran « Connexions », dans l'ordre des types puis de leur création :
 * id, type, nom, url, config (revérifiée ; aucun secret n'y est), secret_pose (bool), fin (« ••••1234 », « clé à
 * ressaisir » si le secret est illisible, '' sans secret) et essai (le dernier : ok, message dans la langue de la
 * personne, le ; null : jamais essayé). Jamais un secret.
 */
function tr_connexions_ecran(): array {
    $ordre = array_flip(array_keys(TR_CONNEXION_TYPES));
    $out = [];
    foreach (tr_tous('SELECT id, type, nom, url, config, secret, essai FROM ai_tro_connexions WHERE client_id = ? AND actif = 1 ORDER BY id', [tr_client()]) as $r) {
        $type = (string) $r['type'];
        if (!isset(TR_CONNEXION_TYPES[$type]) || in_array($type, TR_CONNEXION_RESERVEES, true)) continue;
        $s = (string) $r['secret'];
        $e = json_decode((string) $r['essai'], true);
        $out[] = ['id' => (int) $r['id'], 'type' => $type, 'nom' => (string) $r['nom'] !== '' ? (string) $r['nom'] : TR_CONNEXION_DEFAUTS[$type][0],
            'url' => (string) $r['url'], 'config' => tr_connexion_config_lue($type, $r['config']), 'secret_pose' => $s !== '',
            'fin' => $s !== '' ? tr_masque_secret($s) : '',
            'essai' => is_array($e) ? ['ok' => !empty($e['ok']), 'message' => tr_connexion_essai_message($e), 'le' => (string) ($e['le'] ?? '')] : null];
    }
    usort($out, fn($a, $b) => [$ordre[$a['type']], $a['id']] <=> [$ordre[$b['type']], $b['id']]);
    return $out;
}

/** Le message d'un essai, dans la langue de la personne : « réussi », ou ce qui a été refusé (« clé refusée (401) »,
 *  « jeton 2 : … » pour un des jetons GitHub). */
function tr_connexion_essai_message(array $e): string {
    if (!empty($e['ok'])) return tr_t('réussi');
    $code = $e['code'] ?? 0;
    $m = match (true) {
        $code === 'rien' => tr_t('rien à essayer sans paramètre'),
        $code === 'sans' => tr_t('aucune clé'),
        $code === 'adresse' => tr_t('adresse refusée'),
        $code === 401 => tr_t('clé refusée (401)'),
        $code === 403 => tr_t('accès refusé (403)'),
        $code === 404 => tr_t('adresse introuvable (404)'),
        $code === 0 => tr_t('injoignable'),
        default => tr_t('réponse %d', (int) $code),
    };
    return isset($e['n']) ? tr_t('jeton %d : %s', (int) $e['n'], $m) : $m;
}

/** Une lecture d'essai : GET <base><chemin>, sans redirection suivie, l'adresse finale sur l'hôte de la base et permise.
 *  [code HTTP (0 : injoignable ; -1 : adresse refusée), corps]. Le secret n'est jamais dans ce qui est rendu au-delà. */
function tr_connexion_get(string $base, string $chemin, array $entetes): array {
    $url = rtrim($base, '/') . $chemin;
    if (!tr_url_permise($url) || tr_connexion_hote($url) !== tr_connexion_hote($base)) return [-1, ''];
    $ch = curl_init($url);
    curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_HTTPGET => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_HTTPHEADER => $entetes]);
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return $r === false ? [0, ''] : [$code, (string) $r];
}

/**
 * Essaie une connexion (rien n'est écrit) : ['ok' => bool, 'code' => le code HTTP ou 'rien', 'sans', 'adresse'],
 * plus 'n' (le jeton GitHub refusé, compté à partir de 1). Une lecture par type :
 *   cockpit GET /stores ; marketing GET /session (refusé : pas une erreur), puis GET /catalogue-charter/checks ;
 *   social GET /state ; landing GET /lp_api.php?r=all (avec le jeton de Trooper) ;
 *   github GET /user par jeton (sans jeton : GET /rate_limit, les dépôts publics) ; smsapi GET /profile (une erreur
 *   101 dans la réponse : la clé refusée) ;
 *   manuelle : la première opération GET permise sans paramètre obligatoire (Task 3), sinon « rien à essayer sans
 *   paramètre ».
 */
function tr_connexion_essayer(string $type, string $url, array $cfg, string $jeton): array {
    $res = function (int $code): array {
        if ($code >= 200 && $code < 300) return ['ok' => true, 'code' => $code];
        return ['ok' => false, 'code' => $code === -1 ? 'adresse' : $code];
    };
    $groupe = array_merge(['Accept: application/json', 'User-Agent: trooper'], $jeton !== '' ? ['X-Trooper-Jeton: ' . $jeton] : []);
    switch ($type) {
        case 'cockpit': return $res(tr_connexion_get($url, '/stores', $groupe)[0]);
        case 'marketing': {
            $c = tr_connexion_get($url, '/session', $groupe)[0];
            return $c >= 200 && $c < 300 ? $res($c) : $res(tr_connexion_get($url, '/catalogue-charter/checks', $groupe)[0]);
        }
        case 'social': return $res(tr_connexion_get($url, '/state', $groupe)[0]);
        case 'landing': return $res(tr_connexion_get($url, '/lp_api.php?r=all', $groupe)[0]);
        case 'github': {
            $h = ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28', 'User-Agent: trooper'];
            $jetons = array_values(array_filter(array_map('trim', explode(',', $jeton)), fn($x) => $x !== ''));
            if (!$jetons) return $res(tr_connexion_get($url, '/rate_limit', $h)[0]);
            foreach ($jetons as $i => $j) {
                $e = $res(tr_connexion_get($url, '/user', [...$h, 'Authorization: Bearer ' . $j])[0]);
                if (!$e['ok']) return $e + ['n' => $i + 1];
            }
            return ['ok' => true, 'code' => 200];
        }
        case 'smsapi': {
            if ($jeton === '') return ['ok' => false, 'code' => 'sans'];
            [$c, $corps] = tr_connexion_get($url, '/profile', ['Accept: application/json', 'User-Agent: trooper', 'Authorization: Bearer ' . $jeton]);
            $d = json_decode($corps, true);
            if (is_array($d) && isset($d['error'])) $c = (int) $d['error'] === 101 ? 401 : ($c >= 400 ? $c : 400);
            return $res($c);
        }
    }
    return ['ok' => false, 'code' => 'rien'];   // manuelle : ses opérations arrivent à la Task 3
}

/** Teste une connexion active du client courant et garde le résultat (son dernier essai) : ['ok' => bool, 'message' =>
 *  « réussi » ou ce qui a été refusé, dans la langue de la personne]. Une connexion inconnue ou retirée : 404. */
function tr_connexion_tester(int $id): array {
    $r = tr_connexion_ligne($id);
    if ($r === null || !(int) $r['actif'] || !isset(TR_CONNEXION_TYPES[$r['type']])) throw new InvalidArgumentException(tr_t('connexion inconnue'), 404);
    $type = (string) $r['type'];
    $e = tr_connexion_url_valable((string) $r['url'])
        ? tr_connexion_essayer($type, rtrim((string) $r['url'], '/'), tr_connexion_config_lue($type, $r['config']), tr_dechiffrer((string) $r['secret']))
        : ['ok' => false, 'code' => 'adresse'];
    tr_q('UPDATE ai_tro_connexions SET essai = ? WHERE id = ? AND client_id = ?', [json_encode($e + ['le' => tr_maintenant()]), $id, tr_client()]);
    return ['ok' => (bool) $e['ok'], 'message' => tr_connexion_essai_message($e)];
}

/** Essaie une saisie de la fenêtre « Modifier » ou « Ajouter » sans rien enregistrer (ni la saisie, ni le dernier
 *  essai) : $b = {type, url, config, jeton} ; $id, la connexion modifiée (son secret sert quand le jeton est vide, et
 *  seulement sur le même serveur). La saisie est vérifiée comme à l'enregistrement. */
function tr_connexion_essayer_saisie(array $b, ?int $id): array {
    $type = (string) ($b['type'] ?? '');
    if (in_array($type, TR_CONNEXION_RESERVEES, true)) throw new InvalidArgumentException(tr_t('Arrive avec le protocole TF Buddy'), 400);
    if (!isset(TR_CONNEXION_TYPES[$type])) throw new InvalidArgumentException(tr_t('type de connexion inconnu : %s', $type));
    $ligne = $id !== null ? tr_connexion_ligne($id) : null;
    if ($id !== null && ($ligne === null || $ligne['type'] !== $type)) throw new InvalidArgumentException(tr_t('connexion inconnue'), 404);
    $url = tr_connexion_url(trim((string) ($b['url'] ?? '')) === '' ? TR_CONNEXION_DEFAUTS[$type][1] : (string) $b['url'], tr_t('adresse'));
    if (isset($b['config']) && !is_array($b['config'])) throw new InvalidArgumentException(tr_t('config : un objet est attendu'));
    $cfg = tr_connexion_config_valider($type, $b['config'] ?? []);
    $jeton = is_string($b['jeton'] ?? null) ? trim($b['jeton']) : '';
    if ($jeton !== '') $jeton = tr_connexion_secret($type, $jeton);
    elseif ($ligne !== null && tr_connexion_hote((string) $ligne['url']) === tr_connexion_hote($url)) $jeton = tr_dechiffrer((string) $ligne['secret']);
    $e = tr_connexion_essayer($type, $url, $cfg, $jeton);
    return ['ok' => (bool) $e['ok'], 'message' => tr_connexion_essai_message($e)];
}

/** Enregistre la saisie de l'écran {id?, type, nom, url, config, jeton?} : un jeton vide garde l'actuel. Rend le numéro. */
function tr_connexion_enregistrer_saisie(array $in): int {
    if (isset($in['config']) && !is_array($in['config'])) throw new InvalidArgumentException(tr_t('config : un objet est attendu'));
    foreach (['type', 'nom', 'url', 'jeton'] as $k) if (isset($in[$k]) && !is_scalar($in[$k])) throw new InvalidArgumentException(tr_t('%s : une valeur simple est attendue (un texte ou un nombre), pas une liste ni un objet', $k));
    $jeton = trim((string) ($in['jeton'] ?? ''));
    $id = isset($in['id']) && $in['id'] !== '' && $in['id'] !== null ? (int) $in['id'] : null;
    return tr_connexion_ecrire((string) ($in['type'] ?? ''), (string) ($in['url'] ?? ''), $in['config'] ?? [], $jeton === '' ? null : $jeton, (string) ($in['nom'] ?? ''), $id);
}

/**
 * Retire une connexion active du client courant : actif = 0, son secret et son dernier essai effacés (sa config reste,
 * pour la rebrancher) ; ses actions en attente (TR_ACTIONS_CONNEXION) passent en échec, « connexion retirée », et une
 * question qui n'attend plus rien est répondue. Rend le nombre d'actions mises en échec. Une connexion inconnue ou
 * déjà retirée : 404.
 */
function tr_connexion_retirer(int $id): int {
    $r = tr_connexion_ligne($id);
    if ($r === null || !(int) $r['actif']) throw new InvalidArgumentException(tr_t('connexion inconnue'), 404);
    $c = tr_client(); $maintenant = tr_maintenant();
    tr_q('UPDATE ai_tro_connexions SET actif = 0, secret = NULL, essai = NULL, maj = ? WHERE id = ? AND client_id = ?', [$maintenant, $id, $c]);
    $genres = array_keys(TR_ACTIONS_CONNEXION, (string) $r['type'], true);
    if (!$genres) return 0;
    $dans = implode(',', array_fill(0, count($genres), '?'));
    $actions = tr_tous("SELECT id, question_id FROM ai_tro_actions WHERE client_id = ? AND statut = 'attente' AND genre IN ($dans)", [$c, ...$genres]);
    foreach ($actions as $a)
        tr_q("UPDATE ai_tro_actions SET statut = 'erreur', resultat = ?, signale = 0, maj = ? WHERE id = ? AND client_id = ? AND statut = 'attente'", [tr_t('connexion retirée'), $maintenant, (int) $a['id'], $c]);
    foreach (array_unique(array_filter(array_map(fn($a) => (int) $a['question_id'], $actions))) as $q)
        if (!(int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ? AND question_id = ? AND statut = 'attente'", [$c, $q]))
            tr_q("UPDATE ai_tro_questions SET statut = 'repondu' WHERE id = ? AND client_id = ? AND statut = 'attente'", [$q, $c]);
    return count($actions);
}

/**
 * Le client des applications du groupe : [code HTTP, corps]. $chemin s'ajoute à l'adresse de la connexion (il peut
 * porter sa requête, $params s'y ajoute) ; $corps (tableau → JSON, ou texte) part avec toute méthode sauf GET.
 * En-têtes : X-Trooper-Jeton (si la connexion en a un), User-Agent: trooper. Pas de redirection suivie. Le jeton est
 * retiré du corps rendu. Sans connexion, ou une adresse finale refusée : TrRefusApi (« pas de connexion « <type> » »,
 * « adresse de la connexion « <type> » refusée » : la personne les lit telles quelles, tr_message_personne) ; une
 * application injoignable : RuntimeException (une panne : la personne lit « erreur du serveur », le détail va au
 * journal du serveur).
 */
function tr_service(string $type, string $methode, string $chemin, array $params = [], $corps = null, int $delai = 60): array {
    $c = tr_connexion($type);
    if ($c === null) throw new TrRefusApi("pas de connexion « $type »", 0, 'connexion');
    $methode = strtoupper($methode);
    if (!in_array($methode, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) throw new InvalidArgumentException('méthode refusée : ' . $methode);
    $chemin = '/' . ltrim($chemin, '/');
    // Le chemin (avant « ? ») : ni « % » (un encodage, %2e%2e, se décode chez l'application), ni « .. », ni segment « . ».
    // La requête (après « ? ») garde son encodage : http_build_query l'écrit ainsi.
    $p = explode('?', $chemin, 2)[0];
    if (preg_match('/[\x00-\x20\x7f#\\\\]/', $chemin) || str_contains($p, '%') || str_contains($p, '..') || preg_match('~(^|/)\.(/|$)~', $p))
        throw new InvalidArgumentException('chemin invalide');
    $url = $c['url'] . $chemin;
    if ($params) $url .= (str_contains($chemin, '?') ? '&' : '?') . http_build_query($params);
    // l'adresse finale reste sur l'hôte de la connexion, et permise (Review : refusée à l'enregistrement ET à l'appel)
    if (!tr_url_permise($url) || strtolower((string) parse_url($url, PHP_URL_HOST)) !== strtolower((string) parse_url($c['url'], PHP_URL_HOST)))
        throw new TrRefusApi("adresse de la connexion « $type » refusée", 0, 'connexion');
    $jeton = (string) $c['jeton'];
    $h = ['Accept: application/json', 'User-Agent: trooper'];
    if ($jeton !== '') $h[] = 'X-Trooper-Jeton: ' . $jeton;
    $ch = curl_init($url);
    $opt = [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $delai, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS];
    if ($corps !== null && $methode !== 'GET') {
        $h[] = 'Content-Type: application/json';
        $opt[CURLOPT_POSTFIELDS] = is_string($corps) ? $corps : json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    curl_setopt_array($ch, tr_curl_vivant() + $opt + [CURLOPT_HTTPHEADER => $h]);
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new RuntimeException("« $type » injoignable : $err");
    $r = (string) $r;
    return [$code, $jeton !== '' ? str_replace($jeton, '[jeton]', $r) : $r];
}

/** Le refus d'une application, dit en clair (401 : le jeton de Trooper manque ou n'est plus le bon ; 403 : la route est
 *  fermée à Trooper) ; null pour tout autre code. Pour l'écran (une action, un contrôle) comme pour Claude. */
function tr_connexion_refus(string $type, int $code): ?string {
    $nom = TR_CONNEXION_NOMS[$type] ?? "« $type »";
    if ($code === 401) return "HTTP 401 : connexion $nom refusée (le jeton de Trooper manque ou n'est plus le bon : à ressaisir sur le serveur).";
    if ($code === 403) return "HTTP 403 : connexion $nom refusée pour cette route (fermée à Trooper).";
    return null;
}

/** Le résultat d'une lecture pour Claude : « HTTP code » et le corps ; un refus de l'application (jeton absent ou faux,
 *  route fermée à Trooper) dit clairement, plutôt qu'un chiffre vide. [texte, erreur ?]. */
function tr_service_resultat(string $type, int $code, string $corps, int $max = TR_SORTIE_MAX): array {
    $refus = tr_connexion_refus($type, $code);
    if ($refus !== null) return [$refus . ($code === 401 ? " Dis-le au PDG, n'invente aucun chiffre." : ''), true];
    return ["HTTP $code\n" . tr_couper(tr_sans_secret($corps), $max), $code >= 400];
}

/** Le message d'un outil dont la connexion manque. */
function tr_sans_connexion(string $type): string {
    return 'pas de connexion ' . (TR_CONNEXION_NOMS[$type] ?? "« $type »") . ' pour ce compte';
}
