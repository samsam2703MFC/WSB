<?php
// ============================================================================
//  logowanie_wsb.php, L'ENTRÉE GÉNÉRALE WSB, la même pour toutes les consoles
//  (boutiques, projets comme le site d'Ola flora) :
//
//    1. le numéro de téléphone → un code de 6 chiffres par SMS (le compte
//       SMSAPI de WSB : clés « smsapiwsb.* »), valable 5 minutes, 5 essais ;
//    2. le code → la console ouvre SA session de 24 heures, au nom et au rôle
//       que la liste donne à ce numéro.
//
//  OÙ SONT LES CHOSES (base centrale WSB, table des clés, chiffrée) :
//    wsb_sklepy                       les sklepy : numéro, code de 3 lettres (les 3
//                                     premières du nom : OLA, MYC…), sites du serveur
//    « sklep-ola » logowanie.konta    les comptes du sklep OLA, un par ligne :
//                                     « +48600100200; Aleksandra; Administrator »
//    « wsb » smsapiwsb.token / .nadawca / .region    le compte SMSAPI de l'entrée
//                                     (à défaut : celui du siège)
//  Un sklep sans compte dans sa liste garde le mot de passe de ses consoles.
//
//  QUI FAIT QUOI. Seul le siège lit les listes et le jeton SMSAPI ; il envoie et
//  vérifie les codes (siege/logowanie_api.php, servi au seul 127.0.0.1 sous le
//  nom « wsb-centrala.wewn »). Une console lui parle par une requête SIGNÉE avec
//  la clé de SON site (dérivée de la maîtresse, la même que pour ses clés
//  d'intégration) et vérifie la signature de la réponse : elle ne voit ni la
//  liste, ni le jeton, et ne peut pas parler au nom d'un autre site.
//
//  Un numéro absent de la liste reçoit EXACTEMENT la même réponse qu'un numéro
//  présent : la page ne dit pas qui a accès.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/centrala.php';

const WSB_LOG_KOD_SEK       = 300;          // un code vaut 5 minutes
const WSB_LOG_KOD_PROBY     = 5;            // et 5 essais
const WSB_LOG_LIMIT_SMS_TEL = [3, 900];     // codes demandés, par numéro
const WSB_LOG_LIMIT_SMS_IP  = [10, 3600];   // codes demandés, par adresse IP
const WSB_LOG_LIMIT_KOD_IP  = [20, 900];    // codes essayés, par adresse IP
const WSB_LOG_OKNO          = 120;          // tolérance sur l'heure d'une requête signée
const WSB_LOG_HOST          = 'wsb-centrala.wewn';
const WSB_LOG_URL           = 'http://127.0.0.1/logowanie_api.php';
const WSB_LOG_ROLA          = 'Administrator';
const WSB_LOG_NS_WSB        = 'wsb';        // les clés de WSB elle-même (smsapiwsb.*)

// ---------------------------------------------------------------------------
//  Partagé
// ---------------------------------------------------------------------------

/** « +48 530-668-683 », « 530668683 », « 0048… » → « +48530668683 » ; '' si ce n'est pas un numéro. */
function wsb_log_tel(string $t): string {
    $t = trim($t);
    $d = preg_replace('/\D+/', '', $t) ?? '';
    if (str_starts_with($d, '00')) $d = substr($d, 2);
    elseif (strlen($d) === 9 && !str_starts_with($t, '+')) $d = '48' . $d;   // numéro polonais sans indicatif
    // « 0470 11 12 22 » : un numéro national sans indicatif (aucun indicatif ne commence par 0).
    return (strlen($d) >= 10 && strlen($d) <= 15 && $d[0] !== '0') ? '+' . $d : '';
}

function wsb_log_maska(string $e164): string {
    return strlen($e164) < 7 ? '•••' : substr($e164, 0, 3) . ' ••• ••' . substr($e164, -3);
}

/** Le code d'un sklep : les 3 premières lettres de son nom (« poszla-w-las » → POS). */
function wsb_log_kod_z_nazwy(string $slug): string {
    return strtoupper(substr((string) preg_replace('/[^a-z]/', '', strtolower($slug)), 0, 3));
}

function wsb_log_podpis(string $cialo, string $cle): string {
    return wsb_b64u(hash_hmac('sha256', $cialo, $cle, true));
}

// ---------------------------------------------------------------------------
//  Siège : la table des sklepy
// ---------------------------------------------------------------------------

function wsb_sklep_ns(string $kod): string { return 'sklep-' . strtolower($kod); }

/** @return array{id:int, kod:string, nazwa:string, strony:list<string>, aktywny:int} */
function wsb_sklep_z_wiersza(array $r): array {
    $s = array_values(array_filter(array_map('trim', explode(',', (string) $r['strony'])), fn($x) => $x !== ''));
    return ['id' => (int) $r['id'], 'kod' => (string) $r['kod'], 'nazwa' => (string) $r['nazwa'], 'strony' => $s, 'aktywny' => (int) $r['aktywny']];
}

/** @return list<array> les sklepy, par numéro */
function wsb_sklepy_lista(PDO $pdo): array {
    return array_map('wsb_sklep_z_wiersza', $pdo->query("SELECT id, kod, nazwa, strony, aktywny FROM wsb_sklepy ORDER BY id")->fetchAll() ?: []);
}

/**
 * Le sklep d'un site du serveur. Absent : la règle des 3 premières lettres le range
 * dans le sklep de ce code (créé au besoin), olaflora-sklep rejoint OLA.
 */
function wsb_sklep_dla(PDO $pdo, string $strona, bool $utworz = true): ?array {
    if (!preg_match('/^[a-z0-9][a-z0-9-]{1,39}$/', $strona)) return null;
    foreach (wsb_sklepy_lista($pdo) as $s) if (in_array($strona, $s['strony'], true)) return $s;
    $kod = wsb_log_kod_z_nazwy($strona);
    if (strlen($kod) !== 3 || !$utworz) return null;
    $st = $pdo->prepare("SELECT id, kod, nazwa, strony, aktywny FROM wsb_sklepy WHERE kod = ?");
    $st->execute([$kod]);
    $r = $st->fetch();
    if ($r) {
        $s = wsb_sklep_z_wiersza($r);
        $s['strony'][] = $strona;
        $pdo->prepare("UPDATE wsb_sklepy SET strony = ? WHERE id = ?")->execute([implode(',', $s['strony']), $s['id']]);
        return $s;
    }
    $pdo->prepare("INSERT INTO wsb_sklepy (kod, nazwa, strony, aktywny, utworzono) VALUES (?,?,?,1,?)")
        ->execute([$kod, ucfirst(str_replace('-', ' ', $strona)), $strona, date('Y-m-d H:i:s')]);
    return wsb_sklep_dla($pdo, $strona, false);
}

function wsb_sklep_po_kodzie(PDO $pdo, string $kod): ?array {
    $st = $pdo->prepare("SELECT id, kod, nazwa, strony, aktywny FROM wsb_sklepy WHERE kod = ?");
    $st->execute([strtoupper($kod)]);
    $r = $st->fetch();
    return $r ? wsb_sklep_z_wiersza($r) : null;
}

function wsb_sklep_nazwa(PDO $pdo, string $kod, string $nazwa): void {
    $nazwa = trim(mb_substr($nazwa, 0, 120));
    if ($nazwa !== '') $pdo->prepare("UPDATE wsb_sklepy SET nazwa = ? WHERE kod = ?")->execute([$nazwa, strtoupper($kod)]);
}

// ---------------------------------------------------------------------------
//  Siège : les comptes d'un sklep
// ---------------------------------------------------------------------------

/**
 * « +48600100200; Aleksandra; Administrator », un compte par ligne (« ; », « , », « | »
 * ou tabulation). Le rôle manque : Administrator. Une ligne sans numéro lisible est ignorée.
 * @return list<array{tel:string, imie:string, rola:string}>
 */
function wsb_konta_z_tekstu(string $t): array {
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', $t) ?: [] as $l) {
        $p = array_map('trim', preg_split('/[;,|\t]/', $l) ?: []);
        $tel = wsb_log_tel($p[0] ?? '');
        if ($tel === '' || isset($out[$tel])) continue;
        $out[$tel] = ['tel' => $tel, 'imie' => mb_substr($p[1] ?? '', 0, 80), 'rola' => mb_substr(($p[2] ?? '') !== '' ? $p[2] : WSB_LOG_ROLA, 0, 40)];
    }
    return array_values($out);
}

/** Les comptes d'un sklep (siège). */
function wsb_konta(string $kod): array {
    return wsb_konta_z_tekstu((string) (wsb_klucze(wsb_sklep_ns($kod), true)['logowanie.konta'] ?? ''));
}

function wsb_konto(string $kod, string $tel): ?array {
    foreach (wsb_konta($kod) as $k) if ($k['tel'] === $tel) return $k;
    return null;
}

// ---------------------------------------------------------------------------
//  Siège : le SMS (compte SMSAPI de WSB)
// ---------------------------------------------------------------------------

/** Pose la configuration SMSAPI de l'entrée : smsapiwsb.*, sinon celle du siège. Rend false sans jeton. */
function wsb_log_sms_config(): bool {
    require_once __DIR__ . '/smsapi.php';
    $w = wsb_klucze(WSB_LOG_NS_WSB, true);
    $patch = [];
    foreach (['token', 'nadawca', 'region'] as $f) if (($w['smsapiwsb.' . $f] ?? '') !== '') $patch[$f] = $w['smsapiwsb.' . $f];
    if (($patch['token'] ?? '') === '') {
        $b = (string) ((wsm_config()['siege'] ?? [])['boutique'] ?? 'buddycorp');
        $s = wsb_klucze($b, true);
        $patch = [];
        foreach (['token', 'nadawca', 'region'] as $f) if (($s['smsapi.' . $f] ?? '') !== '') $patch[$f] = $s['smsapi.' . $f];
    }
    if ($patch) wsm_config_overlay(['smsapi' => $patch]);
    return wsm_sms_cfg()['token'] !== '';
}

function wsb_log_sms(string $tel, string $tekst): bool {
    if (!wsb_log_sms_config()) return false;
    // Essais de bout en bout : le SMS va dans un fichier (réglage d'essai du siège, jamais écrit par wsm).
    $plik = (string) ((wsm_config()['siege'] ?? [])['sms_test_plik'] ?? '');
    if ($plik !== '') return file_put_contents($plik, $tel . "\t" . $tekst . "\n", FILE_APPEND | LOCK_EX) !== false;
    // Sans « encoding », SMSAPI lit en windows-1250.
    $p = ['to' => ltrim($tel, '+'), 'message' => $tekst, 'format' => 'json', 'encoding' => 'utf-8'];
    if (wsm_sms_cfg()['nadawca'] !== '') $p['from'] = wsm_sms_cfg()['nadawca'];
    try { [$code, $res] = wsm_sms_call('POST', '/sms.do', $p); } catch (Throwable $e) { return false; }
    // SMSAPI répond 200 même pour un refus : c'est « error » qui fait foi. Rien n'est journalisé du corps.
    return $code >= 200 && $code < 300 && is_array($res) && !isset($res['error']);
}

function wsb_log_ascii(string $t): string {
    return strtr($t, ['ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
                      'Ą' => 'A', 'Ć' => 'C', 'Ę' => 'E', 'Ł' => 'L', 'Ń' => 'N', 'Ó' => 'O', 'Ś' => 'S', 'Ź' => 'Z', 'Ż' => 'Z']);
}

// ---------------------------------------------------------------------------
//  Siège : les codes
// ---------------------------------------------------------------------------

function wsb_log_kod_hash(string $strona, string $tel, string $kod): string {
    return hash('sha256', $strona . '|' . $tel . '|' . $kod);
}

/**
 * Étape 1 : envoie un code. Rend 'ok' | 'tel' (numéro illisible) | 'limit' | 'sms'.
 * 'ok' AUSSI pour un numéro sans compte (rien n'est envoyé) : voir l'en-tête.
 */
function wsb_log_wyslij(PDO $pdo, string $strona, array $sklep, string $wpisany, string $ip, string $host, string $jezyk = 'pl'): string {
    require_once __DIR__ . '/siege_auth.php';     // wsb_hamulec()
    if (!wsb_hamulec($pdo, 'l-sms-ip', $ip, WSB_LOG_LIMIT_SMS_IP)) return 'limit';
    $tel = wsb_log_tel($wpisany);
    if ($tel === '') return 'tel';
    if (!wsb_hamulec($pdo, 'l-sms-tel', $tel, WSB_LOG_LIMIT_SMS_TEL)) return 'limit';
    if (!wsb_konto($sklep['kod'], $tel)) {
        wsb_dziennik($pdo, wsb_log_maska($tel), $strona, 'logowanie: numer bez konta');
        return 'ok';
    }
    $kod = sprintf('%06d', random_int(0, 999999));
    $pdo->prepare("DELETE FROM wsb_logowanie_kody WHERE strona = ? AND tel = ?")->execute([$strona, $tel]);
    $pdo->prepare("INSERT INTO wsb_logowanie_kody (strona, tel, kod, wygasa, proby) VALUES (?,?,?,?,0)")
        ->execute([$strona, $tel, wsb_log_kod_hash($strona, $tel, $kod), time() + WSB_LOG_KOD_SEK]);
    // Sans polskich znaków ni accents : le SMS reste en GSM-7 (160 caractères). La langue est
    // celle du site qui demande (« j », projets : app/marka.php). La dernière ligne
    // « @domaine #code » laisse l'iPhone proposer le code, sur ce site seulement.
    $tekst = wsb_log_ascii($sklep['nazwa'] !== '' ? $sklep['nazwa'] : $sklep['kod'])
           . ($jezyk === 'fr' ? ' - code de connexion : ' . $kod . ' (valable 5 minutes).' : ' - kod logowania: ' . $kod . ' (wazny 5 minut).');
    $host = strtolower((string) preg_replace('/:\d+$/', '', $host));
    if (preg_match('/^(?=.*[a-z])[a-z0-9-]+(\.[a-z0-9-]+)+$/', $host)) $tekst .= "\n\n@" . $host . ' #' . $kod;
    if (!wsb_log_sms($tel, $tekst)) {
        $pdo->prepare("DELETE FROM wsb_logowanie_kody WHERE strona = ? AND tel = ?")->execute([$strona, $tel]);
        wsb_dziennik($pdo, wsb_log_maska($tel), $strona, 'logowanie: SMS nie wysłany');
        return 'sms';
    }
    wsb_dziennik($pdo, wsb_log_maska($tel), $strona, 'logowanie: kod wysłany');
    return 'ok';
}

/** Étape 2 : le code. Rend ['wynik' => 'ok', 'konto' => …] | ['wynik' => 'zly'|'stary'|'limit']. */
function wsb_log_sprawdz(PDO $pdo, string $strona, array $sklep, string $wpisany, string $kod, string $ip): array {
    require_once __DIR__ . '/siege_auth.php';
    if (!wsb_hamulec($pdo, 'l-kod-ip', $ip, WSB_LOG_LIMIT_KOD_IP)) return ['wynik' => 'limit'];
    $tel = wsb_log_tel($wpisany);
    $kod = preg_replace('/\D+/', '', $kod) ?? '';
    if ($tel === '' || strlen($kod) !== 6) return ['wynik' => 'zly'];
    $st = $pdo->prepare("SELECT kod, wygasa, proby FROM wsb_logowanie_kody WHERE strona = ? AND tel = ?");
    $st->execute([$strona, $tel]);
    $r = $st->fetch();
    $usun = fn() => $pdo->prepare("DELETE FROM wsb_logowanie_kody WHERE strona = ? AND tel = ?")->execute([$strona, $tel]);
    if (!$r || (int) $r['wygasa'] < time()) { $usun(); return ['wynik' => 'stary']; }
    if ((int) $r['proby'] >= WSB_LOG_KOD_PROBY) { $usun(); return ['wynik' => 'limit']; }
    // L'essai est compté AVANT la comparaison : deux requêtes simultanées ne doublent pas les essais.
    $pdo->prepare("UPDATE wsb_logowanie_kody SET proby = proby + 1 WHERE strona = ? AND tel = ?")->execute([$strona, $tel]);
    if (!hash_equals((string) $r['kod'], wsb_log_kod_hash($strona, $tel, $kod))) return ['wynik' => 'zly'];
    $usun();
    $k = wsb_konto($sklep['kod'], $tel);   // retiré de la liste entre-temps : pas d'entrée
    if (!$k) return ['wynik' => 'stary'];
    wsb_dziennik($pdo, wsb_log_maska($tel), $strona, 'logowanie: zalogowano (24 h)');
    return ['wynik' => 'ok', 'konto' => $k];
}

// ---------------------------------------------------------------------------
//  Siège : la requête signée d'une console
// ---------------------------------------------------------------------------

/**
 * Traite une requête signée. $strony : les sites du serveur (boutiques et projets),
 * seuls ceux-là peuvent parler ; $boutiques : ceux qui ont une console (cibles de « sso »).
 * Rend [code HTTP, corps (string), signature ('' si aucune)].
 */
function wsb_log_obsluz(PDO $pdo, string $cialo, string $podpis, array $strony, array $boutiques = []): array {
    require_once __DIR__ . '/siege_auth.php';
    $d = json_decode($cialo, true);
    $strona = is_array($d) ? (string) ($d['b'] ?? '') : '';
    if (!wsb_est_siege() || !in_array($strona, $strony, true)) return [403, '{"blad":"strona"}', ''];
    $cle = wsb_cle_boutique($strona);
    if ($cle === '' || !hash_equals(wsb_log_podpis($cialo, $cle), $podpis)) return [403, '{"blad":"podpis"}', ''];
    $ts = (int) ($d['ts'] ?? 0); $n = (string) ($d['n'] ?? '');
    if (abs(time() - $ts) > WSB_LOG_OKNO || !preg_match('/^[0-9a-f]{32}$/', $n)) return [403, '{"blad":"czas"}', ''];
    // Une requête ne sert qu'une fois.
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsb_proby WHERE rodzaj = 'l-nonce' AND klucz = ?");
    $st->execute([$n]);
    if ((int) $st->fetchColumn() > 0) return [403, '{"blad":"powtorka"}', ''];
    $pdo->prepare("INSERT INTO wsb_proby (rodzaj, klucz, kiedy) VALUES ('l-nonce', ?, ?)")->execute([$n, time()]);

    $sklep = wsb_sklep_dla($pdo, $strona);
    if (!$sklep) return [403, '{"blad":"sklep"}', ''];
    $ip = substr((string) ($d['ip'] ?? ''), 0, 64);
    $odp = ['n' => $n, 'b' => $strona, 'kod' => $sklep['kod'], 'nazwa' => $sklep['nazwa']];
    switch ((string) ($d['a'] ?? '')) {
        case 'stan':     // l'entrée par SMS est-elle ouverte pour ce sklep ?
            $odp['sms'] = $sklep['aktywny'] === 1 && wsb_konta($sklep['kod']) !== [];
            break;
        case 'kod':
            $odp['wynik'] = $sklep['aktywny'] === 1
                ? wsb_log_wyslij($pdo, $strona, $sklep, (string) ($d['tel'] ?? ''), $ip, (string) ($d['host'] ?? ''), (string) ($d['j'] ?? 'pl')) : 'limit';
            break;
        case 'sprawdz':
            $odp += $sklep['aktywny'] === 1
                ? wsb_log_sprawdz($pdo, $strona, $sklep, (string) ($d['tel'] ?? ''), (string) ($d['kod'] ?? ''), $ip) : ['wynik' => 'limit'];
            break;
        case 'sso':
            // L'entrée directe d'une personne déjà entrée sur ce site (panel d'un projet) dans la
            // console d'une boutique du MÊME sklep (olaflora → olaflora-sklep) : un lien d'une
            // minute signé avec la clé de cette console, au compte de cette personne.
            $tel = wsb_log_tel((string) ($d['tel'] ?? ''));
            $k = ($sklep['aktywny'] === 1 && $tel !== '') ? wsb_konto($sklep['kod'], $tel) : null;
            $cele = array_values(array_filter($sklep['strony'], fn($s) => $s !== $strona && in_array($s, $boutiques, true)));
            $cel = (string) ($d['cel'] ?? '');
            if ($cel === '' || !in_array($cel, $cele, true)) $cel = $cele[0] ?? '';
            if (!$k || $cel === '') { $odp['wynik'] = 'brak'; break; }
            $odp['wynik'] = 'ok';
            $odp['cel'] = $cel;
            $odp['jeton'] = wsb_sso_jeton($cel, wsb_log_maska($tel), $k);
            wsb_dziennik($pdo, wsb_log_maska($tel), $cel, 'logowanie: wejście do konsoli z panelu ' . $strona);
            break;
        case 'konto':    // ce numéro a-t-il encore un compte (et lequel) ?
            $k = $sklep['aktywny'] === 1 ? wsb_konto($sklep['kod'], wsb_log_tel((string) ($d['tel'] ?? ''))) : null;
            $odp['aktywne'] = $k !== null;
            if ($k) $odp['konto'] = $k;
            break;
        default:
            return [400, '{"blad":"akcja"}', ''];
    }
    $out = (string) json_encode($odp, JSON_UNESCAPED_UNICODE);
    return [200, $out, wsb_log_podpis($out, $cle)];
}

// ---------------------------------------------------------------------------
//  Console : l'appel au siège
// ---------------------------------------------------------------------------

/** Le transport, remplaçable : les tests ne passent pas par le réseau. fn(url, host, corps, podpis) → [code, corps, podpis]. */
function wsb_log_transport(?callable $set = null): callable {
    static $fn = null;
    if ($set !== null) $fn = $set;
    return $fn ?? 'wsb_log_http';
}

function wsb_log_http(string $url, string $host, string $cialo, string $podpis): array {
    $odp_podpis = '';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => $cialo,
        CURLOPT_HTTPHEADER => ['Host: ' . $host, 'Content-Type: application/json', 'X-WSB-Podpis: ' . $podpis],
        CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 20, CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*',
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$odp_podpis) {
            if (stripos($l, 'X-WSB-Podpis:') === 0) $odp_podpis = trim(substr($l, 13));
            return strlen($l);
        },
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$res === false ? 0 : $code, $res === false ? '' : (string) $res, $odp_podpis];
}

/**
 * Une requête au siège, au nom du site $strona (signée avec $cle, la clé brute du site).
 * Rend la réponse vérifiée (signature, même nonce, même site), ou null.
 */
function wsb_log_api(string $strona, string $cle, string $akcja, array $dane = [], string $url = WSB_LOG_URL, string $host = WSB_LOG_HOST): ?array {
    if ($cle === '' || $strona === '') return null;
    $n = bin2hex(random_bytes(16));
    $cialo = (string) json_encode(['b' => $strona, 'a' => $akcja, 'ts' => time(), 'n' => $n] + $dane, JSON_UNESCAPED_UNICODE);
    try {
        [$code, $out, $podpis] = (wsb_log_transport())($url, $host, $cialo, wsb_log_podpis($cialo, $cle));
    } catch (Throwable $e) {
        return null;
    }
    if ($code !== 200 || !hash_equals(wsb_log_podpis((string) $out, $cle), (string) $podpis)) return null;
    $d = json_decode((string) $out, true);
    if (!is_array($d) || ($d['n'] ?? '') !== $n || ($d['b'] ?? '') !== $strona) return null;
    return $d;
}
