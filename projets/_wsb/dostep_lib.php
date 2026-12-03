<?php
// ============================================================================
//  dostep_lib.php, l'entrée des écrans internes d'un projet (Back office…) par
//  la PORTE GÉNÉRALE WSB, la même que celle des consoles de boutique :
//
//    1. le numéro de téléphone → un code de 6 chiffres par SMS (valable 5 minutes) ;
//    2. le code → une session de 24 heures (cookie HttpOnly, Secure, SameSite=Lax).
//
//  QUI DÉCIDE. Le siège (generique/siege/logowanie_api.php) : il garde la table des
//  sklepy (ce projet y a un code de 3 lettres, ex. OLA pour olaflora), la liste des
//  comptes de chaque sklep et le compte SMSAPI de WSB (smsapiwsb). Ce projet lui
//  parle par une requête SIGNÉE avec la clé de SON site, que wsm dépose hors du
//  site : projets/<nom>/centrala.php. Il ne voit ni la liste, ni le jeton SMSAPI.
//
//  LISTE VIDE. Tant que le sklep n'a pas de compte, le mot de passe du projet sert
//  (projets/<nom>/htpasswd), vérifié ici, Apache ne le demande plus lui-même.
//
//  Toutes les 15 minutes, le siège redit si le numéro a toujours un compte : retiré
//  de la liste → la session se ferme. Siège injoignable : la session continue
//  jusqu'à ses 24 h, et l'état connu en dernier (SMS ou mot de passe) reste.
// ============================================================================
declare(strict_types=1);
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }

const DS_SESJA_SEKUNDY = 24 * 3600;
const DS_KOD_SEKUNDY   = 300;
const DS_KONTROLA      = 900;
const DS_STAN_SEKUNDY  = 60;
const DS_API_URL       = 'http://127.0.0.1/logowanie_api.php';
const DS_API_HOST      = 'wsb-centrala.wewn';
// Les écrans internes : la même liste que serveur/wsm (projet_blocs), stockage.js et adapt.js.
const DS_EKRANY = '/^(Back office[^\/\\\\]*|Poczta|Super admin|Asystent rozmowy|Retroplan|Karta misji)\.dc\.html$/';

/** Le dossier du projet, hors du site : celui de PROJET_CONFIG (posé par Apache). */
function ds_katalog(): string {
    $f = (string) (getenv('PROJET_CONFIG') ?: ($_SERVER['PROJET_CONFIG'] ?? ''));
    return $f !== '' ? dirname($f) : '';
}

/** Le lien de ce projet avec la porte générale (centrala.php, écrit par wsm), ou null. */
function ds_cfg(): ?array {
    static $c = false;
    if ($c !== false) return $c;
    $k = ds_katalog();
    $v = ($k !== '' && is_file($k . '/centrala.php')) ? (include $k . '/centrala.php') : null;
    $c = (is_array($v) && preg_match('/^[a-z0-9][a-z0-9-]{1,39}$/', (string) ($v['strona'] ?? ''))
          && preg_match('/^[0-9a-f]{64}$/', (string) ($v['klucz'] ?? ''))) ? $v : null;
    return $c;
}

/**
 * La marque du projet (app/marka.php, posé dans _wsb/app/ par wsm) : 'logo', 'logo_largeur',
 * 'podpis', 'langue' (pl par défaut, fr), 'kolory' (les couleurs de la page de connexion), 'sklep'.
 */
function ds_marka(): array {
    static $m = null;
    if ($m !== null) return $m;
    $f = __DIR__ . '/app/marka.php';
    $v = is_file($f) ? (include $f) : [];
    return $m = is_array($v) ? $v : [];
}

/** La langue de la porte de ce projet : celle de la page de connexion et du SMS. */
function ds_jezyk(): string {
    return (ds_marka()['langue'] ?? '') === 'fr' ? 'fr' : 'pl';
}

/** « +48 530-668-683 », « 530668683 », « 0048… » → « +48530668683 » ; '' si ce n'est pas un numéro. */
function ds_tel(string $t): string {
    $t = trim($t);
    $d = preg_replace('/\D+/', '', $t) ?? '';
    if (str_starts_with($d, '00')) $d = substr($d, 2);
    elseif (strlen($d) === 9 && !str_starts_with($t, '+')) $d = '48' . $d;   // numéro polonais sans indicatif
    // « 0470 11 12 22 » : un numéro national sans indicatif (aucun indicatif ne commence par 0).
    return (strlen($d) >= 10 && strlen($d) <= 15 && $d[0] !== '0') ? '+' . $d : '';
}

function ds_tel_maska(string $e164): string {
    return strlen($e164) < 7 ? '•••' : substr($e164, 0, 3) . ' ••• ••' . substr($e164, -3);
}

function ds_ip(): string {
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function ds_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** Le cookie de session : un par projet (l'adresse IP du serveur les sert tous). */
function ds_ciastko(): string {
    return 'wsb_dostep_' . (preg_replace('/[^a-z0-9]/', '', strtolower(basename(ds_katalog()))) ?: 'projet');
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

function ds_dziennik(string $co, string $tel = ''): void {
    $maska = strlen($tel) < 7 ? '' : ' ' . substr($tel, 0, 3) . '***' . substr($tel, -3);
    error_log('wsb dostep [' . basename(ds_katalog()) . '] ' . $co . $maska . ' ip=' . ds_ip());
}

// ---------------------------------------------------------------------------
//  La requête signée au siège (même format que php-api/logowanie_wsb.php)
// ---------------------------------------------------------------------------

function ds_b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function ds_podpis(string $cialo, string $cle): string { return ds_b64u(hash_hmac('sha256', $cialo, $cle, true)); }

/** Rend la réponse vérifiée du siège (signature, même requête, même site), ou null. */
function ds_api(string $akcja, array $dane = []): ?array {
    $c = ds_cfg();
    if ($c === null) return null;
    $cle = (string) hex2bin((string) $c['klucz']);
    $n = bin2hex(random_bytes(16));
    $cialo = (string) json_encode(['b' => $c['strona'], 'a' => $akcja, 'ts' => time(), 'n' => $n] + $dane, JSON_UNESCAPED_UNICODE);
    $odp_podpis = '';
    $ch = curl_init((string) ($c['url'] ?? DS_API_URL));
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => $cialo,
        CURLOPT_HTTPHEADER => ['Host: ' . (string) ($c['host'] ?? DS_API_HOST), 'Content-Type: application/json',
                               'X-WSB-Podpis: ' . ds_podpis($cialo, $cle)],
        CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 20, CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*',
        CURLOPT_HEADERFUNCTION => function ($ch, $l) use (&$odp_podpis) {
            if (stripos($l, 'X-WSB-Podpis:') === 0) $odp_podpis = trim(substr($l, 13));
            return strlen($l);
        },
    ]);
    $out = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($out === false || $code !== 200 || !hash_equals(ds_podpis((string) $out, $cle), $odp_podpis)) return null;
    $d = json_decode((string) $out, true);
    return (is_array($d) && ($d['n'] ?? '') === $n && ($d['b'] ?? '') === $c['strona']) ? $d : null;
}

/**
 * L'entrée par SMS est-elle ouverte ? ['sms' => bool, 'kod', 'nazwa'], relu au siège au plus
 * une fois par minute (fichier dans projets/<nom>/donnees). Siège injoignable : le dernier
 * état connu (jamais connu : le mot de passe).
 */
function ds_stan(): array {
    static $mem = null;
    if ($mem !== null) return $mem;
    $nic = ['sms' => false, 'kod' => '', 'nazwa' => '', 'czas' => 0];
    if (ds_cfg() === null) return $mem = $nic;
    $f = ds_katalog() . '/donnees/logowanie_stan.json';
    $c = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    $c = is_array($c) ? $c + $nic : null;
    if ($c && time() - (int) $c['czas'] < DS_STAN_SEKUNDY) return $mem = $c;
    $r = ds_api('stan');
    if ($r === null) return $mem = ($c ?? $nic);
    $mem = ['sms' => !empty($r['sms']), 'kod' => (string) ($r['kod'] ?? ''), 'nazwa' => (string) ($r['nazwa'] ?? ''), 'czas' => time()];
    @file_put_contents($f, (string) json_encode($mem), LOCK_EX);
    return $mem;
}

function ds_sms(): bool { return ds_stan()['sms']; }

function ds_nazwa(): string {
    $n = trim(ds_stan()['nazwa']);
    return $n !== '' ? $n : ucfirst(basename(ds_katalog()));
}

// ---------------------------------------------------------------------------
//  Liste vide : le mot de passe du projet (htpasswd, bcrypt), vérifié ici
// ---------------------------------------------------------------------------

function ds_haslo_ok(): bool {
    $u = (string) ($_SERVER['PHP_AUTH_USER'] ?? '');
    $p = (string) ($_SERVER['PHP_AUTH_PW'] ?? '');
    $f = ds_katalog() . '/htpasswd';
    if ($u === '' || $p === '' || !is_file($f)) return false;
    foreach ((array) @file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
        [$k, $h] = array_pad(explode(':', (string) $l, 2), 2, '');
        if (hash_equals($k, $u) && $h !== '' && password_verify($p, $h)) return true;
    }
    return false;
}

function ds_haslo_odmowa(bool $json = false): never {
    header('WWW-Authenticate: Basic realm="' . (preg_replace('/[^a-z0-9-]/', '', basename(ds_katalog())) ?: 'projet') . '"');
    http_response_code(401);
    if ($json) { header('Content-Type: application/json; charset=utf-8'); echo '{"error":"haslo"}'; }
    exit;
}

// ---------------------------------------------------------------------------
//  SMS : les codes (au siège) et la session de 24 h (ici)
// ---------------------------------------------------------------------------

/** Étape 1. 'ok' | 'tel' | 'limit' | 'sms' (le SMS n'est pas parti, ou le siège ne répond pas). */
function ds_wyslij_kod(string $tel, string $host = ''): string {
    $r = ds_api('kod', ['tel' => $tel, 'ip' => ds_ip(), 'host' => $host, 'j' => ds_jezyk()]);
    return $r === null ? 'sms' : (string) ($r['wynik'] ?? 'sms');
}

/** Étape 2. 'ok' (session ouverte) | 'zly' | 'stary' | 'limit' | 'blad'. */
function ds_sprawdz_kod(string $tel, string $kod): string {
    $r = ds_api('sprawdz', ['tel' => $tel, 'kod' => $kod, 'ip' => ds_ip()]);
    if ($r === null) return 'blad';
    if (($r['wynik'] ?? '') !== 'ok' || !is_array($r['konto'] ?? null)) return (string) ($r['wynik'] ?? 'blad');
    ds_sesja_otworz(ds_pdo(), (string) $r['konto']['tel'], (string) ($r['konto']['imie'] ?? ''));
    ds_dziennik('zalogowano (24 h)', (string) $r['konto']['tel']);
    return 'ok';
}

function ds_tabela(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS wsb_dostep_sesje (id CHAR(64) NOT NULL PRIMARY KEY, tel VARCHAR(20) NOT NULL,
        imie VARCHAR(80) NOT NULL DEFAULT '', wygasa INT NOT NULL, sprawdzono INT NOT NULL DEFAULT 0,
        ip VARCHAR(45) NOT NULL DEFAULT '', utworzono DATETIME NOT NULL, KEY wygasa (wygasa)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Ouvre la session de 24 h. Le navigateur garde le jeton ; la base, son empreinte. */
function ds_sesja_otworz(PDO $pdo, string $tel, string $imie): void {
    ds_tabela($pdo);
    $jeton = bin2hex(random_bytes(32));
    $pdo->prepare("DELETE FROM wsb_dostep_sesje WHERE wygasa < ?")->execute([time()]);
    $pdo->prepare("INSERT INTO wsb_dostep_sesje (id, tel, imie, wygasa, sprawdzono, ip, utworzono) VALUES (?,?,?,?,?,?,?)")
        ->execute([hash('sha256', $jeton), $tel, mb_substr($imie, 0, 80), time() + DS_SESJA_SEKUNDY, time(), ds_ip(), date('Y-m-d H:i:s')]);
    if (!headers_sent()) {
        setcookie(ds_ciastko(), $jeton, ['expires' => time() + DS_SESJA_SEKUNDY, 'path' => '/',
            'secure' => ds_https(), 'httponly' => true, 'samesite' => 'Lax']);
    }
}

/**
 * La session en cours : ['tel', 'imie'], ou null. Toutes les 15 minutes, le siège redit si
 * le numéro a toujours un compte (retiré : la session est effacée).
 */
function ds_zalogowany(): ?array {
    if (ds_cfg() === null) return null;
    $j = (string) ($_COOKIE[ds_ciastko()] ?? '');
    if (!preg_match('/^[0-9a-f]{64}$/', $j)) return null;
    $id = hash('sha256', $j);
    try {
        $st = ds_pdo()->prepare("SELECT tel, imie, wygasa, sprawdzono FROM wsb_dostep_sesje WHERE id = ?");
        $st->execute([$id]);
        $r = $st->fetch();
    } catch (Throwable $e) {
        return null;   // pas encore de table, base indisponible : pas de session
    }
    if (!$r || (int) $r['wygasa'] < time()) return null;
    if (time() - (int) $r['sprawdzono'] > DS_KONTROLA) {
        $o = ds_api('konto', ['tel' => (string) $r['tel']]);
        if ($o !== null) {
            if (empty($o['aktywne'])) {
                ds_pdo()->prepare("DELETE FROM wsb_dostep_sesje WHERE tel = ?")->execute([$r['tel']]);
                ds_dziennik('numer usunięty z listy: sesja zamknięta', (string) $r['tel']);
                return null;
            }
            ds_pdo()->prepare("UPDATE wsb_dostep_sesje SET sprawdzono = ?, imie = ? WHERE id = ?")
                ->execute([time(), mb_substr((string) ($o['konto']['imie'] ?? $r['imie']), 0, 80), $id]);
        }
    }
    return ['tel' => (string) $r['tel'], 'imie' => (string) $r['imie']];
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
