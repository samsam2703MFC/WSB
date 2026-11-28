<?php
// ============================================================================
//  dostep_lib.php — l'entrée des écrans internes d'un projet par SMS.
//
//    1. le numéro de téléphone → un code de 6 chiffres par SMS (SMSAPI),
//       valable 5 minutes, 5 essais ;
//    2. le code → un cookie de session de 24 heures (HttpOnly, Secure,
//       SameSite=Lax). Retirer un numéro de la liste coupe sa session.
//
//  Un numéro absent de la liste reçoit EXACTEMENT la même réponse qu'un numéro
//  présent (« si ce numéro a accès, un SMS est parti ») : la page ne dit pas qui
//  a accès.
//
//  CONFIGURATION : projets/<nom>/dostep.php, HORS du site (à côté de config.php),
//  écrit par « wsm projet-dostep » depuis le secret GitHub PROJETS_TELEFONY :
//    ['nazwa' => 'Ola flora', 'telefony' => '+48…, +48…',
//     'smsapi' => ['token' => …, 'nadawca' => …, 'region' => 'pl']]
//  Sans ce fichier, le projet garde le mot de passe Apache (Basic) et l'entrée
//  par SMS n'existe pas (404).
//
//  Tables (base du projet, créées au premier passage) : wsb_dostep_kody,
//  wsb_dostep_sesje, wsb_dostep_proby.
// ============================================================================
declare(strict_types=1);
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }

const DS_SESJA_SEKUNDY = 24 * 3600;
const DS_KOD_SEKUNDY   = 300;
const DS_KOD_PROBY     = 5;             // essais pour un même code
// Freins : [essais, fenêtre en secondes]
const DS_LIMIT_SMS_TEL = [3, 900];      // SMS demandés, par numéro
const DS_LIMIT_SMS_IP  = [10, 3600];    // SMS demandés, par adresse IP
const DS_LIMIT_KOD_IP  = [20, 900];     // codes essayés, par adresse IP
// Les écrans internes : la même liste que serveur/wsm (projet_blocs), stockage.js et adapt.js.
const DS_EKRANY = '/^(Back office[^\/\\\\]*|Poczta|Super admin|Asystent rozmowy|Retroplan|Karta misji)\.dc\.html$/';

/** Le dossier du projet, hors du site : celui de PROJET_CONFIG (posé par Apache). */
function ds_katalog(): string {
    $f = (string) (getenv('PROJET_CONFIG') ?: ($_SERVER['PROJET_CONFIG'] ?? ''));
    return $f !== '' ? dirname($f) : '';
}

/** « +48 530-668-683 », « 530668683 », « 0048… » → « +48530668683 » ; '' si ce n'est pas un numéro. */
function ds_tel(string $t): string {
    $t = trim($t);
    $d = preg_replace('/\D+/', '', $t) ?? '';
    if (str_starts_with($d, '00')) $d = substr($d, 2);
    elseif (strlen($d) === 9 && !str_starts_with($t, '+')) $d = '48' . $d;   // numéro polonais sans indicatif
    return (strlen($d) >= 10 && strlen($d) <= 15) ? '+' . $d : '';
}

/** @return list<string> les numéros autorisés, normalisés */
function ds_telefony(?array $c): array {
    $out = [];
    foreach (preg_split('/[,;\n]+/', (string) ($c['telefony'] ?? '')) ?: [] as $p) {
        $n = ds_tel($p);
        if ($n !== '') $out[] = $n;
    }
    return array_values(array_unique($out));
}

/** La configuration de l'entrée par SMS, ou null (pas de fichier, ou aucun numéro). */
function ds_cfg(): ?array {
    static $c = false;
    if ($c !== false) return $c;
    $k = ds_katalog();
    $v = ($k !== '' && is_file($k . '/dostep.php')) ? (include $k . '/dostep.php') : null;
    $c = (is_array($v) && ds_telefony($v) !== []) ? $v : null;
    return $c;
}

function ds_nazwa(): string {
    $n = trim((string) (ds_cfg()['nazwa'] ?? ''));
    return $n !== '' ? $n : 'Panel';
}

function ds_tel_maska(string $e164): string {
    return strlen($e164) < 7 ? '•••' : substr($e164, 0, 3) . ' ••• ••' . substr($e164, -3);
}

/** Le cookie de session : un par projet (l'adresse IP du serveur les sert tous). */
function ds_ciastko(): string {
    return 'wsb_dostep_' . (preg_replace('/[^a-z0-9]/', '', strtolower(basename(ds_katalog()))) ?: 'projet');
}

function ds_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function ds_ip(): string {
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function ds_pdo(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $f = (string) (getenv('PROJET_CONFIG') ?: ($_SERVER['PROJET_CONFIG'] ?? ''));
    $c = $f !== '' && is_file($f) ? (include $f) : null;
    if (!is_array($c)) throw new RuntimeException('configuration du projet introuvable');
    $pdo = new PDO((string) $c['dsn'], (string) ($c['user'] ?? ''), (string) ($c['pass'] ?? ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    return $pdo;
}

function ds_tabele(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS wsb_dostep_kody (tel VARCHAR(20) NOT NULL PRIMARY KEY,
        kod CHAR(64) NOT NULL, wygasa INT NOT NULL, proby INT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS wsb_dostep_sesje (id CHAR(64) NOT NULL PRIMARY KEY, tel VARCHAR(20) NOT NULL,
        wygasa INT NOT NULL, ip VARCHAR(45) NOT NULL DEFAULT '', utworzono DATETIME NOT NULL, KEY wygasa (wygasa))
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS wsb_dostep_proby (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        rodzaj VARCHAR(10) NOT NULL, klucz VARCHAR(64) NOT NULL, kiedy INT NOT NULL, KEY rk (rodzaj, klucz, kiedy))
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Le frein : true si encore permis (et l'essai est compté). */
function ds_hamulec(PDO $pdo, string $rodzaj, string $klucz, array $limit): bool {
    [$max, $okno] = $limit;
    $now = time();
    $pdo->prepare("DELETE FROM wsb_dostep_proby WHERE kiedy < ?")->execute([$now - 86400]);
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsb_dostep_proby WHERE rodzaj = ? AND klucz = ? AND kiedy > ?");
    $st->execute([$rodzaj, $klucz, $now - $okno]);
    if ((int) $st->fetchColumn() >= $max) return false;
    $pdo->prepare("INSERT INTO wsb_dostep_proby (rodzaj, klucz, kiedy) VALUES (?,?,?)")->execute([$rodzaj, $klucz, $now]);
    return true;
}

/** Le journal d'Apache (en ASCII : il échappe le reste en \xNN). Le numéro, masqué. */
function ds_dziennik(string $co, string $tel = ''): void {
    $maska = strlen($tel) < 7 ? '' : ' ' . substr($tel, 0, 3) . '***' . substr($tel, -3);
    error_log('wsb dostep [' . basename(ds_katalog()) . '] ' . ds_ascii($co) . $maska . ' ip=' . ds_ip());
}

function ds_kod_hash(string $tel, string $kod): string {
    return hash('sha256', $tel . '|' . $kod);
}

/**
 * Le SMS, par SMSAPI (/sms.do). Repli sur api2 seulement si le premier serveur n'a
 * pas pu recevoir la demande : une réponse perdue après la connexion peut cacher
 * un SMS déjà parti.
 */
function ds_sms(string $tel, string $tekst): bool {
    $s = (array) (ds_cfg()['smsapi'] ?? []);
    // Essais : la configuration d'essai écrit le SMS dans un fichier au lieu de l'envoyer.
    // (« wsm projet-dostep » n'écrit jamais cette clé.)
    $plik = (string) ($s['test_plik'] ?? '');
    if ($plik !== '') return file_put_contents($plik, $tel . "\t" . $tekst . "\n", FILE_APPEND | LOCK_EX) !== false;
    $token = trim((string) ($s['token'] ?? ''));
    if ($token === '') return false;
    $hosty = strtolower((string) ($s['region'] ?? '')) === 'com'
        ? ['https://api.smsapi.com', 'https://api2.smsapi.com'] : ['https://api.smsapi.pl', 'https://api2.smsapi.pl'];
    // Sans « encoding », SMSAPI lit en windows-1250.
    $p = ['to' => ltrim($tel, '+'), 'message' => $tekst, 'format' => 'json', 'encoding' => 'utf-8'];
    if (trim((string) ($s['nadawca'] ?? '')) !== '') $p['from'] = trim((string) $s['nadawca']);
    $res = false; $code = 0;
    foreach ($hosty as $i => $h) {
        $ch = curl_init($h . '/sms.do');
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15,
            CURLOPT_POSTFIELDS => http_build_query($p),
        ]);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $joint = (float) curl_getinfo($ch, CURLINFO_CONNECT_TIME) > 0;
        curl_close($ch);
        $rejouable = ($res === false && !$joint) || in_array($code, [502, 503, 504], true);
        if (!$rejouable || $i === count($hosty) - 1) break;
    }
    // SMSAPI répond 200 même pour un refus : c'est « error » qui fait foi. La réponse n'est pas journalisée.
    $j = json_decode((string) $res, true);
    if ($code >= 200 && $code < 300 && is_array($j) && !isset($j['error'])) return true;
    error_log('wsb dostep : SMS refusé par SMSAPI (HTTP ' . $code . (is_array($j) && isset($j['error']) ? ', erreur ' . (int) $j['error'] : '') . ')');
    return false;
}

/**
 * Étape 1 : envoie un code de 6 chiffres. Rend 'ok' | 'tel' (numéro illisible) | 'limit' | 'sms'.
 * 'ok' AUSSI pour un numéro sans accès (rien n'est envoyé) : voir l'en-tête.
 */
function ds_wyslij_kod(PDO $pdo, string $wpisany, string $host = ''): string {
    ds_tabele($pdo);
    if (!ds_hamulec($pdo, 'sms-ip', ds_ip(), DS_LIMIT_SMS_IP)) return 'limit';
    $n = ds_tel($wpisany);
    if ($n === '') return 'tel';
    if (!ds_hamulec($pdo, 'sms-tel', $n, DS_LIMIT_SMS_TEL)) return 'limit';
    if (!in_array($n, ds_telefony(ds_cfg()), true)) { ds_dziennik('numer bez dostępu', $n); return 'ok'; }
    $kod = sprintf('%06d', random_int(0, 999999));
    $pdo->prepare("DELETE FROM wsb_dostep_kody WHERE tel = ?")->execute([$n]);
    $pdo->prepare("INSERT INTO wsb_dostep_kody (tel, kod, wygasa, proby) VALUES (?,?,?,0)")
        ->execute([$n, ds_kod_hash($n, $kod), time() + DS_KOD_SEKUNDY]);
    // Sans polskich znaków : le SMS reste en GSM-7 (160 caractères). La dernière ligne
    // « @domaine #code » laisse l'iPhone proposer le code dans Safari, pour ce site seulement.
    $tekst = ds_ascii(ds_nazwa()) . ' - kod logowania: ' . $kod . ' (wazny 5 minut).';
    $host = strtolower((string) preg_replace('/:\d+$/', '', $host));
    if (preg_match('/^(?=.*[a-z])[a-z0-9-]+(\.[a-z0-9-]+)+$/', $host)) $tekst .= "\n\n@" . $host . ' #' . $kod;
    if (!ds_sms($n, $tekst)) {
        $pdo->prepare("DELETE FROM wsb_dostep_kody WHERE tel = ?")->execute([$n]);
        ds_dziennik('SMS nie wysłany', $n);
        return 'sms';
    }
    ds_dziennik('SMS z kodem wysłany', $n);
    return 'ok';
}

function ds_ascii(string $t): string {
    return strtr($t, ['ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
                      'Ą' => 'A', 'Ć' => 'C', 'Ę' => 'E', 'Ł' => 'L', 'Ń' => 'N', 'Ó' => 'O', 'Ś' => 'S', 'Ź' => 'Z', 'Ż' => 'Z']);
}

/** Étape 2 : le code. Rend 'ok' (session ouverte) | 'zly' | 'stary' (expiré ou absent) | 'limit'. */
function ds_sprawdz_kod(PDO $pdo, string $wpisany, string $kod): string {
    ds_tabele($pdo);
    if (!ds_hamulec($pdo, 'kod-ip', ds_ip(), DS_LIMIT_KOD_IP)) return 'limit';
    $n = ds_tel($wpisany);
    $kod = preg_replace('/\D+/', '', $kod) ?? '';
    if ($n === '' || strlen($kod) !== 6) return 'zly';
    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT kod, wygasa, proby FROM wsb_dostep_kody WHERE tel = ? FOR UPDATE");
    $st->execute([$n]);
    $r = $st->fetch();
    if (!$r || (int) $r['wygasa'] < time()) {
        $pdo->prepare("DELETE FROM wsb_dostep_kody WHERE tel = ?")->execute([$n]);
        $pdo->commit();
        return 'stary';
    }
    if ((int) $r['proby'] >= DS_KOD_PROBY) {
        $pdo->prepare("DELETE FROM wsb_dostep_kody WHERE tel = ?")->execute([$n]);
        $pdo->commit();
        ds_dziennik('za dużo błędnych kodów', $n);
        return 'limit';
    }
    if (!hash_equals((string) $r['kod'], ds_kod_hash($n, $kod))) {
        $pdo->prepare("UPDATE wsb_dostep_kody SET proby = proby + 1 WHERE tel = ?")->execute([$n]);
        $pdo->commit();
        return 'zly';
    }
    $pdo->prepare("DELETE FROM wsb_dostep_kody WHERE tel = ?")->execute([$n]);
    $pdo->commit();
    // Un numéro retiré de la liste entre l'envoi et la saisie n'entre pas.
    if (!in_array($n, ds_telefony(ds_cfg()), true)) return 'stary';
    ds_sesja_otworz($pdo, $n);
    ds_dziennik('zalogowano (24 h)', $n);
    return 'ok';
}

/** Ouvre la session de 24 h. Le navigateur garde le jeton ; la base, son empreinte. */
function ds_sesja_otworz(PDO $pdo, string $tel): void {
    $jeton = bin2hex(random_bytes(32));
    $pdo->prepare("DELETE FROM wsb_dostep_sesje WHERE wygasa < ?")->execute([time()]);
    $pdo->prepare("INSERT INTO wsb_dostep_sesje (id, tel, wygasa, ip, utworzono) VALUES (?,?,?,?,?)")
        ->execute([hash('sha256', $jeton), $tel, time() + DS_SESJA_SEKUNDY, ds_ip(), date('Y-m-d H:i:s')]);
    if (!headers_sent()) {
        setcookie(ds_ciastko(), $jeton, ['expires' => time() + DS_SESJA_SEKUNDY, 'path' => '/',
            'secure' => ds_https(), 'httponly' => true, 'samesite' => 'Lax']);
    }
}

/** Le téléphone de la session en cours (toujours dans la liste), ou null. */
function ds_zalogowany(): ?string {
    $c = ds_cfg();
    if ($c === null) return null;
    $j = (string) ($_COOKIE[ds_ciastko()] ?? '');
    if (!preg_match('/^[0-9a-f]{64}$/', $j)) return null;
    try {
        $st = ds_pdo()->prepare("SELECT tel, wygasa FROM wsb_dostep_sesje WHERE id = ?");
        $st->execute([hash('sha256', $j)]);
        $r = $st->fetch();
    } catch (Throwable $e) {
        return null;   // pas encore de table, base indisponible : pas de session
    }
    if (!$r || (int) $r['wygasa'] < time()) return null;
    $tel = (string) $r['tel'];
    if (in_array($tel, ds_telefony($c), true)) return $tel;
    // Numéro retiré de la liste : sa session est effacée (le remettre ne la ranime pas).
    try { ds_pdo()->prepare("DELETE FROM wsb_dostep_sesje WHERE tel = ?")->execute([$tel]); } catch (Throwable $e) { }
    return null;
}

function ds_sesja_zamknij(): void {
    $j = (string) ($_COOKIE[ds_ciastko()] ?? '');
    if (preg_match('/^[0-9a-f]{64}$/', $j)) {
        try { ds_pdo()->prepare("DELETE FROM wsb_dostep_sesje WHERE id = ?")->execute([hash('sha256', $j)]); } catch (Throwable $e) { }
    }
    if (!headers_sent()) {
        setcookie(ds_ciastko(), '', ['expires' => 1, 'path' => '/', 'secure' => ds_https(), 'httponly' => true, 'samesite' => 'Lax']);
    }
}

/**
 * Le début d'adresse du projet, tiré de l'adresse demandée : « / » sur son domaine,
 * « /olaflora/ » sur l'adresse IP du serveur. Rien d'autre n'est accepté (pas de
 * renvoi vers un autre site).
 */
function ds_baza(string $sciezka, string $koniec = ''): string {
    if ($koniec !== '' && ($p = strpos($sciezka, $koniec)) !== false) $b = substr($sciezka, 0, $p);
    else $b = substr($sciezka, 0, (int) strrpos($sciezka, '/') + 1);
    return preg_match('#^/([a-z0-9][a-z0-9-]{0,39}/)?$#', $b) ? $b : '/';
}
