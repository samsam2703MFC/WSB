<?php
// ============================================================================
//  agenci_api.php, les API du client, branchées sur ses agents Trooper.
//
//  Dans son admin (Connexions), le client déclare SES API : le Swagger /
//  OpenAPI (une adresse ou le JSON collé), l'URL de base, l'authentification
//  (jeton Bearer, clé dans un en-tête ou dans l'URL, Basic) et le jeton. Il
//  teste, choisit les opérations permises et les agents qui y ont droit.
//
//  Ensuite, pendant une tâche, l'agent (Claude) reçoit ces opérations comme
//  des outils :
//    · LECTURE (GET, HEAD) : appelée tout de suite par le serveur ; la réponse
//      est masquée (données personnelles) avant d'être montrée au modèle ;
//    · ÉCRITURE (POST, PUT, PATCH, DELETE) : JAMAIS exécutée pendant la tâche.
//      Elle devient une action « à valider » ; un humain autorisé relit, corrige
//      au besoin, approuve, et c'est seulement là que le serveur l'exécute.
//
//  Sécurité, dite franchement :
//    · le jeton est chiffré (libsodium) avec une clé hors de la base et ne
//      revient jamais au navigateur ni dans le journal ;
//    · HTTPS seulement, pas de redirection suivie, adresse résolue puis
//      épinglée, adresses privées, locales et réservées refusées (le serveur
//      ne sert pas de rebond vers le réseau interne) ;
//    · réponses limitées en taille et en temps.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/db.php';

const WSM_AI_API_AUTH = ['bearer' => 'Jeton « Bearer » (Authorization)', 'header' => 'Clé dans un en-tête', 'query' => 'Clé dans l\'adresse (paramètre)',
                         'basic' => 'Identifiant et mot de passe (Basic)', 'aucune' => 'Aucune authentification'];
const WSM_AI_API_STATUTS = ['a_tester' => 'À tester', 'ok' => 'Connectée', 'erreur' => 'En erreur'];
const WSM_AI_API_LECTURE = ['GET', 'HEAD'];
const WSM_AI_API_MAX_OCTETS = 2097152;      // 2 Mo par réponse
const WSM_AI_API_MAX_OUTILS = 40;           // outils montrés au modèle par tâche
const WSM_AI_API_MAX_TOURS = 8;             // allers-retours outil par tâche

// ---------------------------------------------------------------------------
//  Chiffrement des jetons
// ---------------------------------------------------------------------------

/**
 * La clé de chiffrement : config « trooper_cle » (base64, 32 octets) si
 * l'exploitant l'a posée, sinon un fichier généré une fois dans le dossier
 * de données (hors du web, droits 600). Perdre ce fichier = ressaisir les jetons.
 */
function wsm_ai_cle_chiffrement(): string {
    static $k = null;
    if ($k !== null) return $k;
    $c = trim((string) (wsm_config()['trooper_cle'] ?? ''));
    if ($c !== '' && ($b = base64_decode($c, true)) !== false && strlen($b) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) return $k = $b;
    $f = rtrim(wsm_data_dir(), '/') . '/trooper-api.key';
    if (is_file($f)) {
        $b = base64_decode(trim((string) file_get_contents($f)), true);
        if ($b !== false && strlen($b) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) return $k = $b;
        throw new RuntimeException('Clé de chiffrement Trooper illisible : ' . $f);
    }
    if (!is_dir(dirname($f))) @mkdir(dirname($f), 0700, true);
    $b = sodium_crypto_secretbox_keygen();
    $tmp = $f . '.' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, base64_encode($b), LOCK_EX) === false) throw new RuntimeException('Impossible d\'écrire la clé de chiffrement Trooper.');
    @chmod($tmp, 0600);
    // Deux requêtes simultanées : la première arrivée gagne, l'autre relit la sienne.
    if (!@link($tmp, $f)) { @unlink($tmp); return $k = wsm_ai_cle_chiffrement_relire($f); }
    @unlink($tmp);
    return $k = $b;
}

function wsm_ai_cle_chiffrement_relire(string $f): string {
    $b = base64_decode(trim((string) file_get_contents($f)), true);
    if ($b === false || strlen($b) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) throw new RuntimeException('Clé de chiffrement Trooper illisible.');
    return $b;
}

function wsm_ai_chiffrer(string $clair): string {
    if ($clair === '') return '';
    $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return 'v1:' . base64_encode($n . sodium_crypto_secretbox($clair, $n, wsm_ai_cle_chiffrement()));
}

function wsm_ai_dechiffrer(string $c): ?string {
    if ($c === '') return '';
    if (!str_starts_with($c, 'v1:')) return null;
    $b = base64_decode(substr($c, 3), true);
    if ($b === false || strlen($b) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return null;
    $r = sodium_crypto_secretbox_open(substr($b, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($b, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), wsm_ai_cle_chiffrement());
    return $r === false ? null : $r;
}

// ---------------------------------------------------------------------------
//  Appels sortants sûrs
// ---------------------------------------------------------------------------

/** Résolution DNS, remplaçable dans les tests. fn(string $hote): list<string> */
function wsm_ai_api_resolveur(?callable $set = null): callable {
    static $fn = null;
    if ($set !== null) $fn = $set;
    return $fn ?? function (string $h): array {
        $ips = @gethostbynamel($h) ?: [];
        $v6 = @dns_get_record($h, DNS_AAAA) ?: [];
        foreach ($v6 as $r) if (!empty($r['ipv6'])) $ips[] = (string) $r['ipv6'];
        return array_values(array_unique($ips));
    };
}

/** Transport HTTP, remplaçable dans les tests. fn(method, url, headers, ?body, ip): [code, corps, erreur] */
function wsm_ai_api_transport(?callable $set = null): callable {
    static $fn = null;
    if ($set !== null) $fn = $set;
    return $fn ?? 'wsm_ai_api_curl';
}

/** Une adresse IP publique ? (refuse privé, local, réservé, CGNAT, lien local, IPv4 dans IPv6). */
function wsm_ai_ip_publique(string $ip): bool {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $l = ip2long($ip);
        foreach ([['100.64.0.0', 10], ['192.0.0.0', 24], ['198.18.0.0', 15], ['169.254.0.0', 16], ['0.0.0.0', 8], ['127.0.0.0', 8]] as [$net, $bits])
            if (($l & (-1 << (32 - $bits))) === (ip2long($net) & (-1 << (32 - $bits)))) return false;
        return true;
    }
    $b = inet_pton($ip);
    if ($b === false) return false;
    if (str_starts_with($b, str_repeat("\0", 10) . "\xff\xff")) return wsm_ai_ip_publique((string) inet_ntop(substr($b, 12)));   // ::ffff:a.b.c.d
    $p = ord($b[0]);
    if (($p & 0xfe) === 0xfc) return false;                         // fc00::/7
    if ($p === 0xfe && (ord($b[1]) & 0xc0) === 0x80) return false;   // fe80::/10
    return true;
}

/**
 * Vérifie une adresse avant tout appel : HTTPS, hôte résolu, TOUTES ses
 * adresses publiques. Renvoie l'IP à épingler (contre le changement de DNS
 * entre la vérification et l'appel).
 * @return array{0:bool,1:string,2:string} [ok, message, ip]
 */
function wsm_ai_api_cible(string $url): array {
    $p = parse_url($url);
    if (!$p || empty($p['host'])) return [false, wsm_ai_t('Adresse invalide.'), ''];
    if (strtolower((string) ($p['scheme'] ?? '')) !== 'https') return [false, wsm_ai_t('L\'adresse doit commencer par https:// (les appels non chiffrés sont refusés).'), ''];
    if (isset($p['user']) || isset($p['pass'])) return [false, wsm_ai_t('Pas d\'identifiants dans l\'adresse : utilisez le champ d\'authentification.'), ''];
    $h = strtolower(trim((string) $p['host'], '[]'));
    if ($h === 'localhost' || str_ends_with($h, '.localhost') || str_ends_with($h, '.local') || str_ends_with($h, '.internal')) return [false, wsm_ai_t('Adresse interne refusée.'), ''];
    $ips = filter_var($h, FILTER_VALIDATE_IP) ? [$h] : (wsm_ai_api_resolveur())($h);
    if (!$ips) return [false, wsm_ai_t('Nom de domaine introuvable : %s.', $h), ''];
    foreach ($ips as $ip) if (!wsm_ai_ip_publique($ip)) return [false, wsm_ai_t('Cette adresse mène à un réseau privé ou réservé : refusée.'), ''];
    return [true, '', $ips[0]];
}

/** Le rappel d'écriture de curl : accumule dans $recu et s'arrête (0 octet) au-delà de $max octets. Isolé pour être testé sans réseau. */
function wsm_ai_api_ecriture(string &$recu, bool &$trop, ?int $max = null): Closure {
    $max = $max ?? WSM_AI_API_MAX_OCTETS;
    return function ($c, $d) use (&$recu, &$trop, $max) {
        if (strlen($recu) + strlen($d) > $max) { $trop = true; return 0; }
        $recu .= $d; return strlen($d);
    };
}

function wsm_ai_api_curl(string $method, string $url, array $headers, ?string $body, string $ip, ?int $max = null): array {
    $max = $max ?? WSM_AI_API_MAX_OCTETS;
    $entetes = [];
    $p = parse_url($url);
    $port = (int) ($p['port'] ?? 443);
    $recu = '';
    $trop = false;
    $ch = curl_init($url);
    $opts = [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_RESOLVE => [$p['host'] . ':' . $port . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)],
        CURLOPT_USERAGENT => 'Trooper-Agents/1.0',
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$entetes) {
            if (str_contains($l, ':')) { [$k, $v] = explode(':', $l, 2); $entetes[strtolower(trim($k))] = trim($v); }
            return strlen($l);
        },
        CURLOPT_WRITEFUNCTION => wsm_ai_api_ecriture($recu, $trop, $max),
    ];
    if (defined('CURLOPT_PROTOCOLS_STR')) $opts[CURLOPT_PROTOCOLS_STR] = 'https';
    elseif (defined('CURLOPT_PROTOCOLS')) $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
    if ($method === 'HEAD') $opts[CURLOPT_NOBODY] = true;
    if ($body !== null) $opts[CURLOPT_POSTFIELDS] = $body;
    curl_setopt_array($ch, $opts);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_errno($ch) && !$trop ? curl_error($ch) : '';
    curl_close($ch);
    if ($trop) return [$code, $recu, $max === WSM_AI_API_MAX_OCTETS ? wsm_ai_t('Réponse trop volumineuse (plus de 2 Mo) : tronquée.') : 'too_large', $entetes];
    return [$code, $recu, $err, $entetes];
}

/**
 * Un appel HTTP sûr. $max : taille de réponse acceptée (2 Mo par défaut).
 * @return array{0:int,1:string,2:string,3:array} [code, corps, erreur, en-têtes de réponse en minuscules (vide si le transport n'en donne pas)]
 */
function wsm_ai_api_http(string $method, string $url, array $headers = [], ?string $body = null, ?int $max = null): array {
    [$ok, $msg, $ip] = wsm_ai_api_cible($url);
    if (!$ok) return [0, '', $msg, []];
    try {
        $r = (wsm_ai_api_transport())(strtoupper($method), $url, $headers, $body, $ip, $max);
        return [(int) ($r[0] ?? 0), (string) ($r[1] ?? ''), (string) ($r[2] ?? ''), is_array($r[3] ?? null) ? array_change_key_case($r[3], CASE_LOWER) : []];
    }
    catch (Throwable $e) { return [0, '', wsm_ai_t('Appel impossible.'), []]; }
}

// ---------------------------------------------------------------------------
//  Lecture du Swagger / OpenAPI
// ---------------------------------------------------------------------------

/** Suit un « $ref » interne (#/components/schemas/X, #/definitions/X…). */
function wsm_ai_oa_ref(array $doc, $n, int $prof = 0) {
    $vus = 0;
    while (is_array($n) && isset($n['$ref']) && is_string($n['$ref'])) {
        if (++$vus > 8 || !str_starts_with($n['$ref'], '#/')) return ['type' => 'object'];
        $cur = $doc;
        foreach (explode('/', substr($n['$ref'], 2)) as $seg) {
            $seg = str_replace(['~1', '~0'], ['/', '~'], $seg);
            if (!is_array($cur) || !array_key_exists($seg, $cur)) return ['type' => 'object'];
            $cur = $cur[$seg];
        }
        $n = $cur;
    }
    return $n;
}

/** Ramène un schéma OpenAPI à ce qu'un outil Claude accepte sans surprise : types, propriétés, listes, énumérations. */
function wsm_ai_oa_schema(array $doc, $s, int $prof = 0): array {
    $s = wsm_ai_oa_ref($doc, $s);
    if (!is_array($s)) return ['type' => 'string'];
    if ($prof > 4) return ['type' => 'object', 'description' => 'Objet JSON'];
    if (isset($s['allOf']) && is_array($s['allOf'])) {
        $m = ['type' => 'object', 'properties' => [], 'required' => []];
        foreach ($s['allOf'] as $x) {
            $x = wsm_ai_oa_schema($doc, $x, $prof + 1);
            $m['properties'] += (array) ($x['properties'] ?? []);
            $m['required'] = array_values(array_unique(array_merge($m['required'], (array) ($x['required'] ?? []))));
        }
        if (!$m['required']) unset($m['required']);
        if (!$m['properties']) $m['properties'] = new stdClass();
        return $m;
    }
    foreach (['oneOf', 'anyOf'] as $k) if (isset($s[$k][0])) return wsm_ai_oa_schema($doc, $s[$k][0], $prof + 1);
    $t = $s['type'] ?? (isset($s['properties']) ? 'object' : (isset($s['items']) ? 'array' : 'string'));
    if (is_array($t)) $t = (string) (array_values(array_diff($t, ['null']))[0] ?? 'string');
    if (!in_array($t, ['string', 'integer', 'number', 'boolean', 'array', 'object'], true)) $t = 'string';
    $o = ['type' => $t];
    if (!empty($s['description'])) $o['description'] = mb_substr((string) $s['description'], 0, 200);
    if (!empty($s['enum']) && is_array($s['enum'])) $o['enum'] = array_slice(array_values(array_filter($s['enum'], 'is_scalar')), 0, 50);
    if ($t === 'array') $o['items'] = wsm_ai_oa_schema($doc, $s['items'] ?? ['type' => 'string'], $prof + 1);
    if ($t === 'object') {
        $props = [];
        foreach (array_slice((array) ($s['properties'] ?? []), 0, 40, true) as $k => $v) $props[(string) $k] = wsm_ai_oa_schema($doc, $v, $prof + 1);
        $o['properties'] = $props ?: new stdClass();
        $req = array_values(array_filter((array) ($s['required'] ?? []), fn($r) => isset($props[$r])));
        if ($req) $o['required'] = $req;
    }
    return $o;
}

/**
 * Lit un document Swagger 2.0 ou OpenAPI 3.x (JSON ; YAML si l'extension
 * yaml est présente). Garde, pour chaque opération, ce qu'il faut pour
 * l'appeler et la décrire à l'agent.
 * @return array{0:bool,1:string,2:array}
 */
function wsm_ai_openapi_lire(string $texte, string $sourceUrl = ''): array {
    $texte = trim($texte);
    $doc = json_decode($texte, true);
    if (!is_array($doc) && function_exists('yaml_parse')) { $doc = @yaml_parse($texte); }
    if (!is_array($doc)) return [false, wsm_ai_t('Document illisible. Fournissez le Swagger / OpenAPI au format JSON (souvent /openapi.json, /swagger.json ou /v3/api-docs).'), []];
    $v3 = isset($doc['openapi']) && str_starts_with((string) $doc['openapi'], '3');
    $v2 = (string) ($doc['swagger'] ?? '') === '2.0';
    if (!$v3 && !$v2) return [false, wsm_ai_t('Ce n\'est pas un document OpenAPI 3 ni Swagger 2.0.'), []];
    if (empty($doc['paths']) || !is_array($doc['paths'])) return [false, wsm_ai_t('Le document ne décrit aucune opération (« paths » vide).'), []];

    // L'URL de base proposée.
    $base = '';
    if ($v3) {
        $base = (string) ($doc['servers'][0]['url'] ?? '');
        foreach ((array) ($doc['servers'][0]['variables'] ?? []) as $k => $v) $base = str_replace('{' . $k . '}', (string) ($v['default'] ?? ''), $base);
    } elseif (!empty($doc['host'])) {
        $sch = in_array('https', (array) ($doc['schemes'] ?? ['https']), true) ? 'https' : (string) ($doc['schemes'][0] ?? 'https');
        $base = $sch . '://' . $doc['host'] . (string) ($doc['basePath'] ?? '');
    } else {
        $base = (string) ($doc['basePath'] ?? '');
    }
    if ($base !== '' && !preg_match('#^https?://#i', $base) && $sourceUrl !== '') {
        $p = parse_url($sourceUrl);
        $base = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '') . '/' . ltrim($base, '/');
    }

    $ops = []; $ids = [];
    foreach ($doc['paths'] as $chemin => $item) {
        $item = wsm_ai_oa_ref($doc, $item);
        if (!is_array($item)) continue;
        $communs = (array) ($item['parameters'] ?? []);
        foreach (['get', 'post', 'put', 'patch', 'delete', 'head'] as $m) {
            if (empty($item[$m]) || !is_array($item[$m])) continue;
            if (count($ops) >= 300) break 2;
            $op = $item[$m];
            $params = []; $corps = null; $nonPris = false;
            $tous = [];
            foreach (array_merge($communs, (array) ($op['parameters'] ?? [])) as $pr) {
                $pr = wsm_ai_oa_ref($doc, $pr);
                if (!is_array($pr) || empty($pr['name'])) continue;
                $tous[$pr['in'] . ':' . $pr['name']] = $pr;   // l'opération l'emporte sur le chemin
            }
            foreach ($tous as $pr) {
                $in = (string) ($pr['in'] ?? '');
                if ($in === 'body') { $corps = wsm_ai_oa_schema($doc, $pr['schema'] ?? ['type' => 'object']); continue; }
                if ($in === 'formData') { $nonPris = true; continue; }
                if (!in_array($in, ['path', 'query'], true)) continue;          // en-têtes et cookies : l'authentification s'en charge
                $sch = $v3 ? wsm_ai_oa_schema($doc, $pr['schema'] ?? ['type' => 'string']) : wsm_ai_oa_schema($doc, $pr);
                if (!empty($pr['description'])) $sch['description'] = mb_substr((string) $pr['description'], 0, 200);
                $params[] = ['nom' => (string) $pr['name'], 'in' => $in, 'requis' => $in === 'path' || !empty($pr['required']), 'schema' => $sch];
            }
            if ($v3 && !empty($op['requestBody'])) {
                $rb = wsm_ai_oa_ref($doc, $op['requestBody']);
                $ct = (array) ($rb['content'] ?? []);
                $json = null;
                foreach ($ct as $type => $c) if (str_contains((string) $type, 'json')) { $json = $c; break; }
                if ($json !== null) $corps = wsm_ai_oa_schema($doc, $json['schema'] ?? ['type' => 'object']);
                elseif ($ct) $nonPris = true;
            }
            $id = (string) ($op['operationId'] ?? '');
            $id = trim((string) preg_replace('/[^A-Za-z0-9_]+/', '_', $id !== '' ? $id : $m . '_' . $chemin), '_');
            $id = substr($id !== '' ? $id : $m, 0, 48);
            $base0 = $id; $i = 2;
            while (isset($ids[$id])) $id = substr($base0, 0, 44) . '_' . $i++;
            $ids[$id] = true;
            $ops[] = ['id' => $id, 'methode' => strtoupper($m), 'chemin' => (string) $chemin,
                      'resume' => mb_substr(trim((string) ($op['summary'] ?? $op['description'] ?? '')), 0, 300),
                      'params' => $params, 'corps' => $corps, 'pris_en_charge' => !$nonPris,
                      'lecture' => in_array(strtoupper($m), WSM_AI_API_LECTURE, true)];
        }
    }
    if (!$ops) return [false, wsm_ai_t('Aucune opération trouvée dans le document.'), []];
    return [true, wsm_ai_t('%s opération(s) trouvée(s).', count($ops)), ['titre' => mb_substr((string) ($doc['info']['title'] ?? ''), 0, 200),
            'version' => (string) ($doc['info']['version'] ?? ''), 'base' => rtrim($base, '/'), 'operations' => $ops]];
}

// ---------------------------------------------------------------------------
//  Les API d'une entreprise
// ---------------------------------------------------------------------------

/** Les API d'une entreprise, SANS leurs secrets. */
function wsm_ai_apis(PDO $pdo, int $firmaId): array {
    if (!wsm_table_exists($pdo, 'wsm_ai_apis')) return [];
    $st = $pdo->prepare("SELECT * FROM wsm_ai_apis WHERE firma_id = ? ORDER BY nom");
    $st->execute([$firmaId]);
    return array_map('wsm_ai_api_decoder', $st->fetchAll() ?: []);
}

function wsm_ai_api(PDO $pdo, int $firmaId, int $id): ?array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_apis WHERE id = ? AND firma_id = ?");
    $st->execute([$id, $firmaId]);
    $r = $st->fetch();
    return $r ? wsm_ai_api_decoder($r) : null;
}

function wsm_ai_api_decoder(array $r): array {
    $r['operations'] = json_decode((string) $r['operations_json'], true) ?: [];
    $r['actives'] = array_values(array_filter(explode(',', (string) $r['ops_actives'])));
    $r['a_secret'] = (string) $r['secret'] !== '';
    unset($r['secret']);       // le secret ne sort jamais de ce fichier
    return $r;
}

/** Cette API est-elle ouverte à ce poste ? */
function wsm_ai_api_pour_poste(array $api, int $posteId): bool {
    $p = trim((string) $api['postes']);
    return $p === '*' || in_array($posteId, array_map('intval', explode(',', $p)), true);
}

/** Les API connectées utilisables par un poste (catégorie optionnelle). */
function wsm_ai_apis_du_poste(PDO $pdo, int $firmaId, int $posteId, ?string $categorie = null): array {
    return array_values(array_filter(wsm_ai_apis($pdo, $firmaId), fn($a) => $a['statut'] === 'ok' && wsm_ai_api_pour_poste($a, $posteId)
        && ($categorie === null || $a['categorie'] === $categorie) && $a['actives']));
}

/** Récupère un Swagger depuis une adresse (mêmes protections, même authentification que l'API). */
function wsm_ai_openapi_telecharger(string $url, array $entetes): array {
    [$code, $corps, $err] = wsm_ai_api_http('GET', $url, array_merge(['Accept: application/json, application/yaml;q=0.8, */*;q=0.5'], $entetes));
    if ($err !== '' && $code === 0) return [false, $err, ''];
    if ($code < 200 || $code >= 300) return [false, wsm_ai_t("Le Swagger n'a pas pu être téléchargé (réponse %s).", $code), ''];
    return [true, '', $corps];
}

/** Les en-têtes et paramètres d'authentification d'une API. @return array{0:list<string>,1:array<string,string>} */
function wsm_ai_api_auth(string $type, string $nom, string $secret): array {
    if ($secret === '' || $type === 'aucune') return [[], []];
    switch ($type) {
        case 'bearer': return [['Authorization: Bearer ' . $secret], []];
        case 'header': return [[($nom !== '' ? $nom : 'X-API-Key') . ': ' . $secret], []];
        case 'query':  return [[], [($nom !== '' ? $nom : 'api_key') => $secret]];
        case 'basic':  return [['Authorization: Basic ' . base64_encode($secret)], []];
    }
    return [[], []];
}

/**
 * Ajoute ou modifie une API (propriétaire ou administrateur).
 * Le Swagger vient d'une adresse OU d'un JSON collé ; un champ jeton laissé
 * vide garde le jeton enregistré.
 * @return array{0:bool,1:string,2:int}
 */
function wsm_ai_api_enregistrer(PDO $pdo, array $firma, array $membre, array $in, int $id = 0): array {
    if (!wsm_ai_peut($membre, 'admin')) return [false, wsm_ai_t('Seuls le propriétaire et les administrateurs branchent des API.'), 0];
    if (!in_array((string) ($firma['donnees'] ?? ''), ['conservees', 'suppression_programmee'], true)) return [false, wsm_ai_t('Les données de cet espace sont en cours de suppression.'), 0];
    $ex = $id > 0 ? wsm_ai_api($pdo, (int) $firma['id'], $id) : null;
    if ($id > 0 && !$ex) return [false, wsm_ai_t('API introuvable.'), 0];
    $nom = mb_substr(trim((string) ($in['nom'] ?? '')), 0, 200);
    if ($nom === '') return [false, wsm_ai_t('Donnez un nom à cette API (ex. « Notre CRM »).'), 0];
    $cats = array_merge(array_keys(wsm_ai_connecteurs($pdo)), ['autre']);
    $cat = in_array((string) ($in['categorie'] ?? ''), $cats, true) ? (string) $in['categorie'] : 'autre';
    $auth = array_key_exists((string) ($in['auth_type'] ?? ''), WSM_AI_API_AUTH) ? (string) $in['auth_type'] : 'bearer';
    $authNom = trim((string) ($in['auth_nom'] ?? ''));
    if (in_array($auth, ['header', 'query'], true) && !preg_match('/^[A-Za-z0-9_.-]{1,100}$/', $authNom)) return [false, wsm_ai_t('Indiquez le nom de l\'en-tête ou du paramètre qui porte la clé (ex. X-API-Key).'), 0];
    $secretSaisi = trim((string) ($in['secret'] ?? ''));
    if (preg_match('/[\r\n]/', $secretSaisi . $authNom)) return [false, wsm_ai_t('Le jeton ne doit pas contenir de retour à la ligne.'), 0];
    $secretClair = $secretSaisi !== '' ? $secretSaisi : null;
    if ($secretClair === null && $ex) {
        $st = $pdo->prepare("SELECT secret FROM wsm_ai_apis WHERE id = ?");
        $st->execute([$id]);
        $secretClair = wsm_ai_dechiffrer((string) $st->fetchColumn());
        if ($secretClair === null) return [false, wsm_ai_t('Le jeton enregistré ne peut plus être lu : ressaisissez-le.'), 0];
    }
    $secretClair = $secretClair ?? '';
    if ($auth !== 'aucune' && $secretClair === '') return [false, wsm_ai_t('Indiquez le jeton (ou choisissez « Aucune authentification »).'), 0];
    [$hAuth, $qAuth] = wsm_ai_api_auth($auth, $authNom, $secretClair);

    // Le Swagger : nouveau document, ou celui déjà enregistré.
    $specUrl = trim((string) ($in['spec_url'] ?? ''));
    $specTexte = trim((string) ($in['spec_texte'] ?? ''));
    $spec = null;
    if ($specTexte !== '') {
        if (strlen($specTexte) > WSM_AI_API_MAX_OCTETS) return [false, wsm_ai_t('Document trop volumineux (2 Mo au plus).'), 0];
        [$ok, $msg, $spec] = wsm_ai_openapi_lire($specTexte, $specUrl);
        if (!$ok) return [false, $msg, 0];
        $source = 'collé';
    } elseif ($specUrl !== '' && (!$ex || $specUrl !== $ex['spec_source'] || !empty($in['recharger']))) {
        $u = $specUrl . ($qAuth ? (str_contains($specUrl, '?') ? '&' : '?') . http_build_query($qAuth) : '');
        [$ok, $msg, $txt] = wsm_ai_openapi_telecharger($u, $hAuth);
        if (!$ok) return [false, $msg, 0];
        [$ok, $msg, $spec] = wsm_ai_openapi_lire($txt, $specUrl);
        if (!$ok) return [false, $msg, 0];
        $source = $specUrl;
    } elseif (!$ex) {
        return [false, wsm_ai_t('Indiquez l\'adresse du Swagger / OpenAPI ou collez son contenu JSON.'), 0];
    }
    $ops = $spec !== null ? $spec['operations'] : $ex['operations'];
    $base = rtrim(trim((string) ($in['base_url'] ?? '')), '/');
    if ($base === '') $base = $spec['base'] ?? ($ex['base_url'] ?? '');
    [$ok, $msg] = wsm_ai_api_cible($base . '/');
    if (!$ok) return [false, wsm_ai_t('URL de base : %s', $msg), 0];

    // Les opérations permises : celles cochées ; à la création, toutes les lectures.
    $idsOps = array_column($ops, 'id');
    if (isset($in['ops']) && is_array($in['ops'])) $actives = array_values(array_intersect(array_map('strval', $in['ops']), $idsOps));
    elseif ($ex && $spec === null) $actives = $ex['actives'];
    elseif ($ex) $actives = array_values(array_intersect($ex['actives'], $idsOps));
    else $actives = array_column(array_filter($ops, fn($o) => $o['lecture'] && $o['pris_en_charge']), 'id');
    $actives = array_values(array_filter($actives, function ($oid) use ($ops) {
        foreach ($ops as $o) if ($o['id'] === $oid) return $o['pris_en_charge'];
        return false;
    }));

    $postes = '*';
    if (isset($in['postes']) && is_array($in['postes']) && !in_array('*', $in['postes'], true)) {
        $l = [];
        foreach ($in['postes'] as $p) if (wsm_ai_poste($pdo, (int) $firma['id'], (int) $p)) $l[] = (int) $p;
        $postes = implode(',', $l);
    }
    $masquer = array_key_exists('masquer', $in) ? (!empty($in['masquer']) ? 1 : 0) : (int) ($ex['masquer'] ?? 1);
    $testOp = trim((string) ($in['test_operation'] ?? ($ex['test_operation'] ?? '')));
    $now = wsm_ai_maintenant();
    $chiffre = $secretSaisi !== '' ? wsm_ai_chiffrer($secretSaisi) : null;
    $fin = $secretClair !== '' ? '…' . mb_substr($secretClair, -4) : '';
    if ($ex) {
        $sql = "UPDATE wsm_ai_apis SET nom = ?, categorie = ?, base_url = ?, operations_json = ?, ops_actives = ?, auth_type = ?, auth_nom = ?, masquer = ?, postes = ?,
                       test_operation = ?, statut = 'a_tester', test_msg = '', updated_at = ?" . ($spec !== null ? ', spec_source = ?, spec_titre = ?' : '')
             . ($chiffre !== null ? ', secret = ?, secret_fin = ?' : '') . " WHERE id = ? AND firma_id = ?";
        $a = [$nom, $cat, $base, json_encode($ops, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), implode(',', $actives), $auth, $authNom, $masquer, $postes, $testOp, $now];
        if ($spec !== null) { $a[] = mb_substr($source, 0, 500); $a[] = $spec['titre']; }
        if ($chiffre !== null) { $a[] = $chiffre; $a[] = $fin; }
        $a[] = $id; $a[] = (int) $firma['id'];
        $pdo->prepare($sql)->execute($a);
        wsm_ai_journal($pdo, (int) $firma['id'], (string) $membre['email'], 'api_modifiee', "API #$id « $nom »" . ($chiffre !== null ? ' · jeton remplacé' : ''));
    } else {
        $pdo->prepare("INSERT INTO wsm_ai_apis (firma_id, nom, categorie, base_url, spec_source, spec_titre, operations_json, ops_actives, auth_type, auth_nom, secret, secret_fin,
                              masquer, postes, test_operation, statut, test_msg, membre_id, created_at, updated_at)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'a_tester', '', ?, ?, ?)")
            ->execute([(int) $firma['id'], $nom, $cat, $base, mb_substr($source, 0, 500), $spec['titre'], json_encode($ops, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                       implode(',', $actives), $auth, $authNom, (string) $chiffre, $fin, $masquer, $postes, $testOp, (int) $membre['id'], $now, $now]);
        $id = (int) $pdo->lastInsertId();
        wsm_ai_journal($pdo, (int) $firma['id'], (string) $membre['email'], 'api_ajoutee', "API #$id « $nom » · " . count($ops) . ' opération(s)');
    }
    return [true, wsm_ai_t('API enregistrée (%s opération(s) permise(s)). Testez la connexion pour la rendre utilisable.', count($actives)), $id];
}

function wsm_ai_api_supprimer(PDO $pdo, array $firma, array $membre, int $id): array {
    if (!wsm_ai_peut($membre, 'admin')) return [false, wsm_ai_t('Réservé aux administrateurs.')];
    $a = wsm_ai_api($pdo, (int) $firma['id'], $id);
    if (!$a) return [false, wsm_ai_t('API introuvable.')];
    $pdo->prepare("DELETE FROM wsm_ai_apis WHERE id = ? AND firma_id = ?")->execute([$id, (int) $firma['id']]);
    wsm_ai_journal($pdo, (int) $firma['id'], (string) $membre['email'], 'api_supprimee', "API #$id « {$a['nom']} » · jeton effacé");
    return [true, wsm_ai_t('API supprimée, jeton effacé.')];
}

/** Le jeton déchiffré (usage interne seulement). */
function wsm_ai_api_secret(PDO $pdo, int $apiId): ?string {
    $st = $pdo->prepare("SELECT secret FROM wsm_ai_apis WHERE id = ?");
    $st->execute([$apiId]);
    $c = $st->fetchColumn();
    return $c === false ? null : wsm_ai_dechiffrer((string) $c);
}

/**
 * APPELLE une opération. Les arguments sont contrôlés contre la description :
 * paramètres de chemin et de requête déclarés seulement, corps JSON si prévu.
 * @return array{code:int, corps:string, erreur:string, url:string}
 */
function wsm_ai_api_appeler(PDO $pdo, array $api, array $op, array $args): array {
    $secret = wsm_ai_api_secret($pdo, (int) $api['id']);
    if ($secret === null) return ['code' => 0, 'corps' => '', 'erreur' => wsm_ai_t('Jeton illisible : ressaisissez-le dans Connexions.'), 'url' => ''];
    [$h, $q] = wsm_ai_api_auth((string) $api['auth_type'], (string) $api['auth_nom'], $secret);
    $chemin = (string) $op['chemin'];
    $query = [];
    foreach ((array) $op['params'] as $p) {
        $v = $args[$p['nom']] ?? null;
        if ($v === null || $v === '') {
            if (!empty($p['requis'])) return ['code' => 0, 'corps' => '', 'erreur' => wsm_ai_t('Paramètre requis manquant : %s', $p['nom']), 'url' => ''];
            continue;
        }
        if (is_array($v)) $v = implode(',', array_map('strval', $v));
        elseif (is_bool($v)) $v = $v ? 'true' : 'false';
        if ($p['in'] === 'path') $chemin = str_replace('{' . $p['nom'] . '}', rawurlencode((string) $v), $chemin);
        else $query[$p['nom']] = (string) $v;
    }
    if (preg_match('/\{[^}]+\}/', $chemin)) return ['code' => 0, 'corps' => '', 'erreur' => wsm_ai_t('Paramètre de chemin manquant.'), 'url' => ''];
    $url = rtrim((string) $api['base_url'], '/') . '/' . ltrim($chemin, '/');
    $tout = $query + $q;
    if ($tout) $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($tout);
    $body = null;
    $h[] = 'Accept: application/json';
    if (!empty($op['corps']) && array_key_exists('body', $args)) {
        $body = json_encode($args['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $h[] = 'Content-Type: application/json';
    }
    [$code, $corps, $err] = wsm_ai_api_http((string) $op['methode'], $url, $h, $body);
    // L'adresse rapportée ne montre jamais une clé passée en paramètre.
    $visible = rtrim((string) $api['base_url'], '/') . '/' . ltrim($chemin, '/') . ($query ? '?' . http_build_query($query) : '');
    return ['code' => (int) $code, 'corps' => (string) $corps, 'erreur' => (string) $err, 'url' => $visible];
}

/** Trouve une opération par son identifiant. */
function wsm_ai_api_op(array $api, string $opId): ?array {
    foreach ($api['operations'] as $o) if ($o['id'] === $opId) return $o;
    return null;
}

/** Teste la connexion : l'opération de test choisie (lecture sans paramètre requis), sinon la première qui convient. */
function wsm_ai_api_tester(PDO $pdo, array $firma, array $membre, int $id): array {
    if (!wsm_ai_peut($membre, 'admin')) return [false, wsm_ai_t('Réservé aux administrateurs.')];
    $api = wsm_ai_api($pdo, (int) $firma['id'], $id);
    if (!$api) return [false, wsm_ai_t('API introuvable.')];
    $cands = array_values(array_filter($api['operations'], fn($o) => $o['lecture'] && $o['methode'] === 'GET'
        && !array_filter($o['params'], fn($p) => !empty($p['requis']))));
    $op = null;
    foreach ($cands as $o) if ($o['id'] === $api['test_operation']) $op = $o;
    $op = $op ?? ($cands[0] ?? null);
    if (!$op) {
        $msg = wsm_ai_t('Aucune opération de lecture sans paramètre obligatoire pour tester. Choisissez-en une ou ajoutez-en une à votre Swagger.');
        $pdo->prepare("UPDATE wsm_ai_apis SET statut = 'erreur', test_at = ?, test_msg = ? WHERE id = ?")->execute([wsm_ai_maintenant(), $msg, $id]);
        return [false, $msg];
    }
    $r = wsm_ai_api_appeler($pdo, $api, $op, []);
    $ok = $r['code'] >= 200 && $r['code'] < 300;
    $msg = $ok ? wsm_ai_t('Connexion réussie : %s %s → %s.', $op['methode'], $op['chemin'], $r['code'])
               : ($r['code'] === 0 ? (($r['url'] ?? '') === '' && $r['erreur'] !== ''
                                         ? wsm_ai_t('Échec : %s.', $r['erreur'])   // refusé avant l'appel (jeton, paramètre, adresse)
                                         : ($r['erreur'] !== '' ? wsm_ai_t("Échec : l'API n'a pas répondu : vérifiez l'URL de base (HTTPS), le pare-feu et le certificat (détail : %s).", $r['erreur'])
                                                                : wsm_ai_t("Échec : l'API n'a pas répondu : vérifiez l'URL de base (HTTPS), le pare-feu et le certificat.")))
                  : (in_array($r['code'], [401, 403], true) ? wsm_ai_t('Échec : %s %s → %s (jeton refusé ou droits insuffisants).', $op['methode'], $op['chemin'], $r['code'])
                                                            : wsm_ai_t('Échec : %s %s → %s.', $op['methode'], $op['chemin'], $r['code'])));
    $pdo->prepare("UPDATE wsm_ai_apis SET statut = ?, test_at = ?, test_msg = ?, test_operation = ? WHERE id = ?")
        ->execute([$ok ? 'ok' : 'erreur', wsm_ai_maintenant(), mb_substr($msg, 0, 500), $op['id'], $id]);
    wsm_ai_journal($pdo, (int) $firma['id'], (string) $membre['email'], 'api_test', "API #$id · " . ($ok ? 'ok' : 'échec ' . $r['code']));
    return [$ok, $msg];
}

// ---------------------------------------------------------------------------
//  Outils pour l'agent, et appels proposés à la validation
// ---------------------------------------------------------------------------

/**
 * Les outils (au format de l'API Claude) qu'une tâche de ce poste peut
 * utiliser, et la table nom d'outil → [api, opération].
 * @return array{0:list<array>,1:array<string,array{0:array,1:array}>}
 */
function wsm_ai_api_outils(PDO $pdo, array $firma, array $poste): array {
    $outils = []; $carte = [];
    foreach (wsm_ai_apis_du_poste($pdo, (int) $firma['id'], (int) $poste['id']) as $api) {
        foreach ($api['operations'] as $op) {
            if (count($outils) >= WSM_AI_API_MAX_OUTILS) break 2;
            if (!in_array($op['id'], $api['actives'], true) || empty($op['pris_en_charge'])) continue;
            $nom = substr('api' . $api['id'] . '_' . $op['id'], 0, 64);
            $props = []; $req = [];
            foreach ($op['params'] as $p) { $props[$p['nom']] = $p['schema']; if (!empty($p['requis'])) $req[] = $p['nom']; }
            if (!empty($op['corps'])) { $props['body'] = $op['corps']; $req[] = 'body'; }
            $schema = ['type' => 'object', 'properties' => $props ?: new stdClass()];
            if ($req) $schema['required'] = array_values(array_unique($req));
            $outils[] = ['name' => $nom, 'input_schema' => $schema,
                'description' => mb_substr('[' . $api['nom'] . '] ' . $op['methode'] . ' ' . $op['chemin'] . ($op['resume'] !== '' ? ' : ' . $op['resume'] : '')
                    . ($op['lecture'] ? ' (LECTURE : exécutée tout de suite.)' : ' (ÉCRITURE : n\'est PAS exécutée ; elle est proposée à un humain qui la valide.)'), 0, 900)];
            $carte[$nom] = [$api, $op];
        }
    }
    return [$outils, $carte];
}

/**
 * Exécute un appel d'outil demandé par l'agent pendant la tâche.
 * Lecture : appel réel, réponse masquée et tronquée. Écriture : rien n'est
 * envoyé, l'appel est ajouté aux propositions.
 * @return array{0:string,1:bool} [contenu du tool_result, is_error]
 */
function wsm_ai_api_outil_executer(PDO $pdo, array $firma, array $carte, string $nom, array $args, array &$proposes, array &$trace): array {
    if (!isset($carte[$nom])) return ['Outil inconnu.', true];
    [$api, $op] = $carte[$nom];
    if (!$op['lecture']) {
        if (count($proposes) >= 10) return ['Trop d\'actions proposées dans une même tâche (10 au plus).', true];
        $proposes[] = ['api_id' => (int) $api['id'], 'api' => (string) $api['nom'], 'op' => (string) $op['id'], 'methode' => (string) $op['methode'],
                       'chemin' => (string) $op['chemin'], 'args' => $args];
        $trace[] = ['api' => (string) $api['nom'], 'methode' => $op['methode'], 'chemin' => $op['chemin'], 'statut' => 'propose'];
        return ['Action enregistrée pour validation humaine : elle N\'A PAS été exécutée. Ne la répète pas ; décris-la dans « resultat ».', false];
    }
    $r = wsm_ai_api_appeler($pdo, $api, $op, $args);
    $trace[] = ['api' => (string) $api['nom'], 'methode' => $op['methode'], 'chemin' => $op['chemin'], 'statut' => (string) $r['code']];
    wsm_ai_journal($pdo, (int) $firma['id'], 'agent', 'api_lecture', "API #{$api['id']} {$op['methode']} {$op['chemin']} → " . ($r['code'] ?: 'échec'));
    if ($r['code'] === 0) return ['Appel impossible : ' . $r['erreur'], true];
    $corps = $r['corps'];
    if (!empty($api['masquer'])) $corps = wsm_ai_pii_analyser($corps)['masque'];
    if (mb_strlen($corps) > 12000) $corps = mb_substr($corps, 0, 12000) . "\n[…réponse tronquée à 12 000 caractères]";
    return ["HTTP {$r['code']}\n" . $corps, $r['code'] >= 400];
}

/** Des libellés de masquage ([EMAIL_001]…) restent-ils dans ces arguments ? */
function wsm_ai_api_libelles_restants($args): array {
    preg_match_all('/\[(?:EMAIL|TEL|IBAN|CARTE|SECU|IDENTIFIANT|SECRET)_\d{3}\]/', json_encode($args, JSON_UNESCAPED_UNICODE) ?: '', $m);
    return array_values(array_unique($m[0]));
}

/**
 * Exécute, APRÈS validation humaine, les écritures proposées. Chaque appel
 * revérifie que l'API existe, qu'elle est connectée, ouverte au poste et que
 * l'opération est toujours permise.
 * @return list<array{api:string,methode:string,chemin:string,code:int,ok:bool,detail:string}>
 */
function wsm_ai_api_executer_proposes(PDO $pdo, array $firma, int $posteId, array $appels): array {
    $out = [];
    foreach ($appels as $a) {
        if (wsm_ai_appel_interne($a, 'fb_supprimer')) {   // appel interne (Facebook) : il n'y a pas d'API du client à chercher
            $r = wsm_ai_fb_supprimer($pdo, $firma, (array) ($a['args'] ?? []));
            $out[] = ['api' => (string) ($a['api'] ?? ''), 'methode' => (string) ($a['methode'] ?? ''), 'chemin' => (string) ($a['chemin'] ?? '')] + $r;
            continue;
        }
        $api = wsm_ai_api($pdo, (int) $firma['id'], (int) ($a['api_id'] ?? 0));
        $op = $api ? wsm_ai_api_op($api, (string) ($a['op'] ?? '')) : null;
        $ligne = ['api' => (string) ($a['api'] ?? ''), 'methode' => (string) ($a['methode'] ?? ''), 'chemin' => (string) ($a['chemin'] ?? ''), 'code' => 0, 'ok' => false, 'detail' => ''];
        if (!$api || !$op || $api['statut'] !== 'ok' || !wsm_ai_api_pour_poste($api, $posteId) || !in_array($op['id'], $api['actives'], true)) {
            $ligne['detail'] = wsm_ai_t('Non exécuté : API ou opération retirée, désactivée ou non connectée.');
        } else {
            $r = wsm_ai_api_appeler($pdo, $api, $op, (array) ($a['args'] ?? []));
            $ligne['code'] = $r['code'];
            $ligne['ok'] = $r['code'] >= 200 && $r['code'] < 300;
            $ligne['detail'] = $r['code'] === 0 ? $r['erreur'] : mb_substr(wsm_ai_pii_analyser($r['corps'])['masque'], 0, 500);
            wsm_ai_journal($pdo, (int) $firma['id'], 'validation', 'api_ecriture', "API #{$api['id']} {$op['methode']} {$op['chemin']} → " . ($r['code'] ?: 'échec'));
        }
        $out[] = $ligne;
    }
    return $out;
}
