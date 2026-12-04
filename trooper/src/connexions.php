<?php
// ============================================================================
//  Trooper — les connexions aux applications du groupe (lot 1 du socle, 04/12/2026).
//
//  Le cockpit (et sa Formation), le module Marketing, le module Social, le site public Landing : une ligne par type
//  dans ai_tro_connexions, son adresse de base, ses réglages (config, JSON) et le jeton réservé à Trooper, chiffré par la
//  clé maîtresse (secrets.php). Un seul client HTTP, tr_service, les appelle avec l'en-tête X-Trooper-Jeton : jamais de
//  cookie ni d'autre identité, jamais de redirection suivie. HTTPS seulement ; http:// admis vers 127.0.0.1 et
//  localhost (les tests), jamais d'identifiants dans l'adresse. Le jeton ne sort jamais : ni journal, ni erreur, ni
//  réponse à Claude ou au navigateur.
//  Saisie sur le serveur : php bin/connexion.php (en attendant l'écran des connexions du lot 4).
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les types de connexion et les clés de config admises en plus de l'adresse. La Formation est la connexion du cockpit,
 *  à son adresse url_formation (type « formation » de tr_service). */
const TR_CONNEXION_TYPES = ['cockpit' => ['url_formation'], 'marketing' => [], 'social' => ['ds_url'], 'landing' => []];

/** Les noms pour les messages (« pas de connexion au cockpit »). */
const TR_CONNEXION_NOMS = ['cockpit' => 'au cockpit', 'formation' => 'à la Formation du cockpit', 'marketing' => 'au Marketing',
    'social' => 'au Social', 'landing' => 'au site Landing'];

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
        throw new InvalidArgumentException("$quoi refusée : https://…, ou http:// vers 127.0.0.1 ou localhost, sans identifiants ni paramètres");
    return $url;
}

/** Le jeton de Trooper : 16 caractères au moins, ASCII imprimable, sans espace ni retour à la ligne (il part dans un
 *  en-tête HTTP). Lève InvalidArgumentException, sans jamais répéter le jeton. */
function tr_connexion_jeton_verifier(string $jeton): void {
    if (!preg_match('/^[\x21-\x7e]{16,}$/D', $jeton))
        throw new InvalidArgumentException('jeton refusé : 16 caractères au moins, ASCII imprimable, sans espace ni retour à la ligne');
}

/**
 * La connexion d'un type, celle du client courant (lot 2 : la seule porte des connexions vers le client, tr_service et
 * les autres passent par elle) : ['url' => …, 'jeton' => le jeton en clair, …config], ou null (absente ou inactive).
 * « formation » : la connexion du cockpit, à son url_formation (null sans elle). Un jeton illisible (clé maîtresse
 * changée) rend 'jeton' => '' : l'application répond alors son 401, jamais d'exception ici.
 * Les adresses sont revérifiées à la lecture (une ligne modifiée en base, hors tr_connexion_ecrire) : une adresse de
 * base qui ne serait plus valable rend la connexion absente (null) ; une adresse de config (url_formation, ds_url) qui
 * ne le serait plus est ignorée.
 */
function tr_connexion(string $type): ?array {
    if ($type === 'formation') {
        $c = tr_connexion('cockpit');
        $u = (string) ($c['url_formation'] ?? '');
        return $c === null || $u === '' ? null : ['url' => $u] + $c;
    }
    if (!isset(TR_CONNEXION_TYPES[$type])) return null;
    $r = tr_un('SELECT url, config, secret, actif FROM ai_tro_connexions WHERE client_id = ? AND type = ?', [tr_client(), $type]);
    if ($r === null || !(int) $r['actif'] || !tr_connexion_url_valable((string) $r['url'])) return null;
    $cfg = json_decode((string) $r['config'], true);
    $cfg = is_array($cfg) ? array_intersect_key($cfg, array_flip(TR_CONNEXION_TYPES[$type])) : [];
    $cfg = array_filter(array_map(fn($v) => is_string($v) ? rtrim($v, '/') : '', $cfg), 'tr_connexion_url_valable');
    return ['url' => rtrim((string) $r['url'], '/'), 'jeton' => tr_dechiffrer((string) $r['secret'])] + $cfg;
}

function tr_a_connexion(string $type): bool { return tr_connexion($type) !== null; }

/**
 * Enregistre (ou remplace) la connexion d'un type et l'active. $config : les clés de TR_CONNEXION_TYPES (les adresses y
 * sont vérifiées comme l'adresse de base). $jeton : null garde le jeton actuel, '' l'efface, sinon il est vérifié
 * (tr_connexion_jeton_verifier) puis chiffré.
 */
function tr_connexion_ecrire(string $type, string $url, array $config = [], ?string $jeton = null): void {
    if (!isset(TR_CONNEXION_TYPES[$type])) throw new InvalidArgumentException('type de connexion inconnu : ' . implode(', ', array_keys(TR_CONNEXION_TYPES)));
    $url = tr_connexion_url($url, 'adresse');
    if ($jeton !== null && $jeton !== '') tr_connexion_jeton_verifier($jeton);
    $inconnues = array_diff(array_map('strval', array_keys($config)), TR_CONNEXION_TYPES[$type]);
    if ($inconnues) throw new InvalidArgumentException("réglage inconnu pour « $type » : " . implode(', ', $inconnues)
        . (TR_CONNEXION_TYPES[$type] ? ' (admis : ' . implode(', ', TR_CONNEXION_TYPES[$type]) . ')' : ' (aucun réglage)'));
    $cfg = [];
    foreach ($config as $k => $v) {
        $v = trim((string) $v);
        if ($v !== '') $cfg[(string) $k] = tr_connexion_url($v, (string) $k);   // url_formation, ds_url : des adresses
    }
    $r = tr_un('SELECT id, secret FROM ai_tro_connexions WHERE client_id = ? AND type = ?', [tr_client(), $type]);
    $secret = $jeton === null ? ($r['secret'] ?? null) : ($jeton === '' ? null : tr_chiffrer($jeton));
    $l = ['url' => $url, 'config' => $cfg ? json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null, 'secret' => $secret,
        'actif' => 1, 'maj' => tr_maintenant()];
    if ($r) tr_maj('ai_tro_connexions', (int) $r['id'], $l);
    else tr_inserer('ai_tro_connexions', ['type' => $type] + $l);
}

/** Les connexions enregistrées, actives ou non, SANS leur jeton : type, nom, url, config, actif, permise (l'adresse
 *  de base est valable : sinon la connexion compte comme absente), jeton (oui / non / illisible). Pour l'opérateur
 *  (bin/connexion.php) et l'écran du lot 4. */
function tr_connexions_liste(): array {
    $out = [];
    foreach (tr_tous('SELECT type, nom, url, config, secret, actif, maj FROM ai_tro_connexions WHERE client_id = ? ORDER BY type', [tr_client()]) as $r) {
        $s = (string) $r['secret'];
        $out[] = ['type' => (string) $r['type'], 'nom' => (string) $r['nom'], 'url' => (string) $r['url'],
            'config' => json_decode((string) $r['config'], true) ?: [], 'actif' => (bool) (int) $r['actif'],
            'permise' => tr_connexion_url_valable((string) $r['url']), 'maj' => $r['maj'],
            'jeton' => $s === '' ? 'non' : (tr_dechiffrer($s) !== '' ? 'oui' : 'illisible')];
    }
    return $out;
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
