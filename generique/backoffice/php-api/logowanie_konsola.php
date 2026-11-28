<?php
// ============================================================================
//  logowanie_konsola.php — l'entrée par SMS d'une console de boutique : la porte
//  générale WSB (logowanie_wsb.php), vue d'ici.
//
//  QUAND. Dès que le sklep de la boutique (son code de 3 lettres, ex. OLA) a au
//  moins un compte dans sa liste au siège (Logowanie). Alors le mot de passe ne
//  sert plus : login.php montre « numéro → code », wsm_login refuse, et une
//  session ouverte par mot de passe se ferme (sauf celle du siège, sso.php).
//  Liste vide : le mot de passe, comme avant.
//
//  LE COMPTE. Le numéro trouve SON compte de la console (créé au premier passage :
//  « sms+48600100200@logowanie.wsb », sans mot de passe), avec le nom et le rôle
//  de la liste. Superadmin ne se donne pas par la liste (→ Administrator) ; un rôle
//  inconnu → Podgląd (lecture seule). Un compte désactivé ici (Użytkownicy) reste
//  fermé.
//
//  24 HEURES. Un jeton dans un cookie (HttpOnly, Lax), son empreinte en base
//  (wsm_log_sesje) : la session PHP peut expirer (24 min d'inactivité), le jeton
//  la rouvre. Toutes les 15 minutes, le siège redit si le numéro a toujours un
//  compte : retiré de la liste → la session se ferme. Siège injoignable : la
//  session continue jusqu'à ses 24 h.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/logowanie_wsb.php';

const WSM_LOG_SESJA     = 86400;
const WSM_LOG_KONTROLA  = 900;
const WSM_LOG_STAN_SEK  = 60;
const WSM_LOG_DOMENA    = '@logowanie.wsb';

function wsm_log_ciastko(): string {
    $i = function_exists('wsm_instance') ? wsm_instance() : '';
    return 'wsm_sms' . ($i !== '' ? '_' . $i : '');
}

function wsm_log_ip(): string {
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
}

/** Un appel au siège, au nom de CETTE boutique (sa clé de la centrale). */
function wsm_log_api(string $akcja, array $dane = []): ?array {
    if (!wsb_actif() || wsb_est_siege()) return null;
    $c = wsb_cfg();
    return wsb_log_api((string) $c['boutique'], wsb_cle_boutique(), $akcja, $dane,
        (string) ($c['logowanie_url'] ?? WSB_LOG_URL), (string) ($c['logowanie_host'] ?? WSB_LOG_HOST));
}

/**
 * L'entrée par SMS est-elle ouverte ici ? ['sms' => bool, 'kod', 'nazwa'], relu au siège
 * au plus une fois par minute. Siège injoignable : le dernier état connu (jamais connu : non).
 */
function wsm_log_stan(bool $odswiez = false): array {
    static $mem = null;
    if ($mem !== null && !$odswiez) return $mem;
    $nic = ['sms' => false, 'kod' => '', 'nazwa' => '', 'czas' => 0];
    if (!wsb_actif() || wsb_est_siege()) return $mem = $nic;
    $f = wsm_data_dir() . '/logowanie_stan.json';
    $c = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    $c = is_array($c) ? $c + $nic : null;
    if (!$odswiez && $c && time() - (int) $c['czas'] < WSM_LOG_STAN_SEK) return $mem = $c;
    $r = wsm_log_api('stan');
    if ($r === null) return $mem = ($c ?? $nic);
    $mem = ['sms' => !empty($r['sms']), 'kod' => (string) ($r['kod'] ?? ''), 'nazwa' => (string) ($r['nazwa'] ?? ''), 'czas' => time()];
    @file_put_contents($f, (string) json_encode($mem), LOCK_EX);
    return $mem;
}

function wsm_log_wlaczone(): bool { return wsm_log_stan()['sms']; }

/** Étape 1. 'ok' | 'tel' | 'limit' | 'sms' (le SMS n'est pas parti, ou le siège ne répond pas). */
function wsm_log_wyslij(string $tel): string {
    $r = wsm_log_api('kod', ['tel' => $tel, 'ip' => wsm_log_ip(), 'host' => (string) ($_SERVER['HTTP_HOST'] ?? '')]);
    return $r === null ? 'sms' : (string) ($r['wynik'] ?? 'sms');
}

/** Étape 2. 'ok' (session ouverte) | 'zly' | 'stary' | 'limit' | 'wylaczone' (compte désactivé ici) | 'blad'. */
function wsm_log_sprawdz(PDO $pdo, string $tel, string $kod): string {
    $r = wsm_log_api('sprawdz', ['tel' => $tel, 'kod' => $kod, 'ip' => wsm_log_ip()]);
    if ($r === null) return 'blad';
    if (($r['wynik'] ?? '') !== 'ok' || !is_array($r['konto'] ?? null)) return (string) ($r['wynik'] ?? 'blad');
    return wsm_log_otworz($pdo, $r['konto']) !== null ? 'ok' : 'wylaczone';
}

/** Le rôle de la liste, tel que la console le connaît. */
function wsm_log_rola(string $r): string {
    $r = mb_strtolower(trim($r));
    foreach (array_keys(wsm_roles()) as $k) {
        if (mb_strtolower($k) === $r) return $k === WSM_ROLE_SUPERADMIN ? WSM_ROLE_ADMIN : $k;
    }
    return 'Podgląd';
}

function wsm_log_email(string $tel): string {
    return 'sms' . preg_replace('/\D+/', '', $tel) . WSM_LOG_DOMENA;
}

/** Le compte de ce numéro, créé ou mis à jour (nom, rôle). null : désactivé dans cette console. */
function wsm_log_konto(PDO $pdo, array $k): ?int {
    $email = wsm_log_email((string) $k['tel']);
    $nom = trim((string) ($k['imie'] ?? '')) !== '' ? trim((string) $k['imie']) : wsb_log_maska((string) $k['tel']);
    $rola = wsm_log_rola((string) ($k['rola'] ?? ''));
    $st = $pdo->prepare("SELECT id, act, nom, role FROM wsm_users WHERE LOWER(email) = ?");
    $st->execute([$email]);
    $u = $st->fetch(PDO::FETCH_ASSOC);
    if (!$u) {
        $pdo->prepare("INSERT INTO wsm_users (nom, email, role, portee, act) VALUES (?, ?, ?, '', 1)")->execute([$nom, $email, $rola]);
        $st->execute([$email]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u) return null;
    }
    if (!(int) $u['act']) return null;
    if ((string) $u['nom'] !== $nom || (string) $u['role'] !== $rola) {
        $pdo->prepare("UPDATE wsm_users SET nom = ?, role = ? WHERE id = ?")->execute([$nom, $rola, $u['id']]);
    }
    return (int) $u['id'];
}

function wsm_log_tabela(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS wsm_log_sesje (id VARCHAR(64) NOT NULL PRIMARY KEY, uid INTEGER NOT NULL,
        tel VARCHAR(20) NOT NULL, wygasa INTEGER NOT NULL, sprawdzono INTEGER NOT NULL DEFAULT 0)");
}

/** Ouvre la session de 24 h du compte ; rend son jeton. null : compte désactivé dans cette console. */
function wsm_log_otworz(PDO $pdo, array $k): ?string {
    $uid = wsm_log_konto($pdo, $k);
    if ($uid === null) return null;
    wsm_log_tabela($pdo);
    $jeton = bin2hex(random_bytes(32));
    $pdo->prepare("DELETE FROM wsm_log_sesje WHERE wygasa < ?")->execute([time()]);
    $pdo->prepare("INSERT INTO wsm_log_sesje (id, uid, tel, wygasa, sprawdzono) VALUES (?,?,?,?,?)")
        ->execute([hash('sha256', $jeton), $uid, (string) $k['tel'], time() + WSM_LOG_SESJA, time()]);
    $pdo->prepare("UPDATE wsm_users SET last_login = ?, failed_attempts = 0, locked_until = NULL WHERE id = ?")->execute([date('Y-m-d H:i:s'), $uid]);
    if (PHP_SAPI !== 'cli') {
        wsm_session_start();
        session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
        $_SESSION['seen'] = time();
        $_SESSION['sms'] = 1;
        if (!headers_sent()) {
            setcookie(wsm_log_ciastko(), $jeton, ['expires' => time() + WSM_LOG_SESJA, 'path' => '/',
                'secure' => wsm_is_https(), 'httponly' => true, 'samesite' => 'Lax']);
        }
    }
    if (function_exists('wsm_audit')) {
        wsm_audit($pdo, (string) ($k['imie'] ?? '') !== '' ? (string) $k['imie'] : wsb_log_maska((string) $k['tel']),
            'Logowanie SMS', 'wsm_users ' . wsb_log_maska((string) $k['tel']), 'Sieć');
    }
    return $jeton;
}

/**
 * Le compte du jeton de 24 h, ou null (pas de jeton, expiré, numéro retiré de la liste).
 * Relit la liste au siège toutes les 15 minutes.
 */
function wsm_log_sesja(PDO $pdo, ?string $jeton = null): ?int {
    $j = $jeton ?? (string) ($_COOKIE[wsm_log_ciastko()] ?? '');
    if (!preg_match('/^[0-9a-f]{64}$/', $j)) return null;
    $id = hash('sha256', $j);
    try {
        $st = $pdo->prepare("SELECT uid, tel, wygasa, sprawdzono FROM wsm_log_sesje WHERE id = ?");
        $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return null;
    }
    if (!$r || (int) $r['wygasa'] < time()) return null;
    if (time() - (int) $r['sprawdzono'] > WSM_LOG_KONTROLA) {
        $o = wsm_log_api('konto', ['tel' => (string) $r['tel']]);
        if ($o !== null) {
            if (empty($o['aktywne'])) {
                $pdo->prepare("DELETE FROM wsm_log_sesje WHERE tel = ?")->execute([$r['tel']]);
                return null;
            }
            if (is_array($o['konto'] ?? null) && wsm_log_konto($pdo, $o['konto']) === null) return null;
            $pdo->prepare("UPDATE wsm_log_sesje SET sprawdzono = ? WHERE id = ?")->execute([time(), $id]);
        }
    }
    return (int) $r['uid'];
}

/** Ferme la session SMS de ce navigateur (le jeton est effacé en base). */
function wsm_log_zamknij(?PDO $pdo = null): void {
    $j = (string) ($_COOKIE[wsm_log_ciastko()] ?? '');
    if (preg_match('/^[0-9a-f]{64}$/', $j)) {
        try { ($pdo ?? wsm_pdo())->prepare("DELETE FROM wsm_log_sesje WHERE id = ?")->execute([hash('sha256', $j)]); } catch (Throwable $e) { }
    }
    if (PHP_SAPI !== 'cli' && !headers_sent() && isset($_COOKIE[wsm_log_ciastko()])) {
        setcookie(wsm_log_ciastko(), '', ['expires' => 1, 'path' => '/', 'secure' => wsm_is_https(), 'httponly' => true, 'samesite' => 'Lax']);
        unset($_COOKIE[wsm_log_ciastko()]);
    }
}
