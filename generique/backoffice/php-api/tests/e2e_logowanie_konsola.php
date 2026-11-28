<?php
// ============================================================================
//  e2e_logowanie_konsola.php — l'entrée par SMS d'une console de boutique
//  (logowanie_konsola.php), contre un vrai siège (logowanie_wsb.php) dans le
//  même processus : la boutique et le siège ont chacun LEUR configuration.
//
//   1. liste vide au siège : mot de passe, comme avant
//   2. liste remplie : SMS ouvert, mot de passe refusé
//   3. numéro → code → compte de la console (nom et rôle de la liste), jeton 24 h
//   4. rôles : Superadmin → Administrator, inconnu → Podgląd ; compte désactivé fermé
//   5. jeton : relu, expiré, numéro retiré au siège, siège injoignable
//   6. siège injoignable : le dernier état connu reste
//
//  Usage :  php tests/e2e_logowanie_konsola.php
// ============================================================================
$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/settings.php';
require_once dirname(__DIR__) . '/delivery.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/siege_auth.php';
$pdo = wsm_bootstrap();
echo "webshop — end-to-end logowanie SMS w konsoli sklepu\n\n";

$tmp = sys_get_temp_dir() . '/wsb-logk-test-' . getmypid() . '.sqlite';
@unlink($tmp);
$stan = wsm_data_dir() . '/logowanie_stan.json';
@unlink($stan);
register_shutdown_function(function () use ($tmp, $stan, $pdo) {
    @unlink($tmp); @unlink($stan);
    $pdo->exec("DELETE FROM wsm_users WHERE email LIKE '%@logowanie.wsb'");
    try { $pdo->exec("DROP TABLE wsm_log_sesje"); } catch (Throwable $e) { }
});
$master = bin2hex(random_bytes(32));
$c = new PDO('sqlite:' . $tmp, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
wsb_pdo($c);
wsb_schema($c);
$SIEGE = ['centrala' => ['engine' => 'sqlite', 'sqlite_path' => $tmp, 'boutique' => '', 'master' => $master, 'klucz' => '', 'tabela' => 'wsb_integracje'],
          'siege' => ['telefony' => '+48 600 999 000', 'boutique' => 'buddycorp']];
$SKLEP = ['centrala' => ['engine' => 'sqlite', 'sqlite_path' => $tmp, 'boutique' => 'olaflora-sklep', 'master' => '',
          'klucz' => wsb_cle_hex($master, 'olaflora-sklep'), 'tabela' => 'wsb_integracje']];
$jako = fn(array $cfg) => wsm_config_overlay($cfg);
$serwer = ['olaflora', 'olaflora-sklep', 'mycobot'];

// Le siège : son compte SMSAPI (simulé), la table des sklepy.
$jako($SIEGE);
wsb_zapisz($c, WSB_LOG_NS_WSB, 'smsapiwsb.token', 'tok-wsb', 'test');
wsb_sklep_dla($c, 'olaflora'); wsb_sklep_dla($c, 'olaflora-sklep'); wsb_sklep_nazwa($c, 'OLA', 'Ola flora');
$sms = [];
wsm_sms_transport(function (string $m, string $p, array $q) use (&$sms) { $sms[] = $q; return [200, ['count' => 1], 'x']; });
$siegeOk = true;
wsb_log_transport(function (string $u, string $h, string $cialo, string $p) use ($c, $serwer, $SIEGE, $SKLEP, $jako, &$siegeOk) {
    if (!$siegeOk) return [0, '', ''];
    $jako($SIEGE);
    try { return wsb_log_obsluz($c, $cialo, $p, $serwer); } finally { $jako($SKLEP); }
});
$kod = function () use (&$sms): string { preg_match('/kod logowania: (\d{6})/', (string) (end($sms)['message'] ?? ''), $m); return $m[1] ?? ''; };
$jako($SKLEP);

// ---- 1. Liste vide ----------------------------------------------------------------------------
echo "-- pusta lista: hasło --\n";
ok('la boutique est reliée à la centrale', wsb_actif() && !wsb_est_siege());
ok('SMS fermé : le sklep OLA n\'a pas de compte', wsm_log_stan(true)['sms'] === false);
$mail = 'test-sms-' . getmypid() . '@example.pl';
$pdo->prepare("INSERT INTO wsm_users (nom, email, role, portee, act, password_hash) VALUES ('Hasło', ?, 'Administrator', '', 1, ?)")
    ->execute([$mail, password_hash('Haslo-123456', PASSWORD_DEFAULT)]);
// (En ligne de commande, wsm_login s'arrête à la régénération de la session PHP, après la
//  vérification du mot de passe : on regarde seulement que la règle SMS ne la bloque pas.)
try { @wsm_login($pdo, $mail, 'Haslo-123456'); $msg = ''; } catch (Throwable $e) { $msg = $e->getMessage(); }
ok('le mot de passe n\'est pas bloqué par la règle SMS', $msg !== 'sms_only' && $pdo->query("SELECT last_login FROM wsm_users WHERE email = " . $pdo->quote($mail))->fetchColumn() !== null, $msg);

// ---- 2. Liste remplie -------------------------------------------------------------------------
echo "-- lista: SMS --\n";
$jako($SIEGE);
wsb_zapisz($c, wsb_sklep_ns('OLA'), 'logowanie.konta', "+48600100200; Aleksandra; Administrator\n+48600300400; Kasia; Podgląd\n+48600500600; Ktoś; Superadmin\n+48600700800; Ola; szef", 'test');
$jako($SKLEP);
$s = wsm_log_stan(true);
ok('SMS ouvert, sklep OLA', $s['sms'] === true && $s['kod'] === 'OLA' && $s['nazwa'] === 'Ola flora', $s);
try { wsm_login($pdo, $mail, 'Haslo-123456'); $ref = false; } catch (Throwable $e) { $ref = $e->getMessage() === 'sms_only'; }
ok('le mot de passe est refusé', $ref);
$pdo->prepare("DELETE FROM wsm_users WHERE email = ?")->execute([$mail]);

// ---- 3. Numéro → code → compte ----------------------------------------------------------------
echo "-- numer → kod → konto --\n";
ok('code envoyé (numéro sans +48)', wsm_log_wyslij('600 100 200') === 'ok' && end($sms)['to'] === '48600100200');
ok('mauvais code', wsm_log_sprawdz($pdo, '+48600100200', $kod() === '000000' ? '111111' : '000000') === 'zly');
ok('bon code : entré', wsm_log_sprawdz($pdo, '+48600100200', $kod()) === 'ok');
$u = $pdo->query("SELECT id, nom, role, act, password_hash FROM wsm_users WHERE email = 'sms48600100200@logowanie.wsb'")->fetch();
ok('compte créé : nom et rôle de la liste, sans mot de passe', $u && $u['nom'] === 'Aleksandra' && $u['role'] === 'Administrator' && (int) $u['act'] === 1 && empty($u['password_hash']), $u);
$n = (int) $pdo->query("SELECT COUNT(*) FROM wsm_log_sesje WHERE uid = " . (int) $u['id'])->fetchColumn();
ok('jeton de 24 h en base (empreinte)', $n === 1 && (int) $pdo->query("SELECT wygasa FROM wsm_log_sesje WHERE uid = " . (int) $u['id'])->fetchColumn() - time() > 86000);
ok('numéro sans compte : même réponse', wsm_log_wyslij('+48 600 555 555') === 'ok');

// ---- 4. Rôles ---------------------------------------------------------------------------------
echo "-- role --\n";
ok('Podgląd', wsm_log_rola('Podgląd') === 'Podgląd' && wsm_log_rola('podgląd') === 'Podgląd');
ok('Superadmin ne se donne pas par la liste → Administrator', wsm_log_rola('Superadmin') === 'Administrator');
ok('rôle inconnu → Podgląd (lecture seule)', wsm_log_rola('szef') === 'Podgląd');
$t = wsm_log_otworz($pdo, ['tel' => '+48600300400', 'imie' => 'Kasia', 'rola' => 'Podgląd']);
ok('Kasia : Podgląd', is_string($t) && $pdo->query("SELECT role FROM wsm_users WHERE email = 'sms48600300400@logowanie.wsb'")->fetchColumn() === 'Podgląd');
$pdo->exec("UPDATE wsm_users SET act = 0 WHERE email = 'sms48600300400@logowanie.wsb'");
wsm_log_wyslij('+48600300400');
ok('compte désactivé dans la console : fermé', wsm_log_sprawdz($pdo, '+48600300400', $kod()) === 'wylaczone');

// ---- 5. Le jeton ------------------------------------------------------------------------------
echo "-- token 24 h --\n";
$t = wsm_log_otworz($pdo, ['tel' => '+48600100200', 'imie' => 'Aleksandra', 'rola' => 'Administrator']);
ok('le jeton rouvre le compte', wsm_log_sesja($pdo, $t) === (int) $u['id']);
ok('un faux jeton : rien', wsm_log_sesja($pdo, str_repeat('a', 64)) === null);
$pdo->exec("UPDATE wsm_log_sesje SET sprawdzono = 0");
$siegeOk = false;
ok('siège injoignable : la session continue', wsm_log_sesja($pdo, $t) === (int) $u['id']);
$siegeOk = true;
$jako($SIEGE);
wsb_zapisz($c, wsb_sklep_ns('OLA'), 'logowanie.konta', "+48600100200; Aleksandra Nowak; Podgląd", 'test');
$jako($SKLEP);
$pdo->exec("UPDATE wsm_log_sesje SET sprawdzono = 0");
ok('relu au siège : rôle et nom suivent la liste', wsm_log_sesja($pdo, $t) === (int) $u['id']
    && $pdo->query("SELECT role || '|' || nom FROM wsm_users WHERE id = " . (int) $u['id'])->fetchColumn() === 'Podgląd|Aleksandra Nowak');
$jako($SIEGE);
wsb_zapisz($c, wsb_sklep_ns('OLA'), 'logowanie.konta', "+48600300400; Kasia; Podgląd", 'test');
$jako($SKLEP);
ok('pas encore relu (15 min) : la session tient', wsm_log_sesja($pdo, $t) === (int) $u['id']);
$pdo->exec("UPDATE wsm_log_sesje SET sprawdzono = 0");
ok('numéro retiré de la liste : la session se ferme', wsm_log_sesja($pdo, $t) === null);
ok('et ses jetons sont effacés', (int) $pdo->query("SELECT COUNT(*) FROM wsm_log_sesje WHERE tel = '+48600100200'")->fetchColumn() === 0);
$t2 = wsm_log_otworz($pdo, ['tel' => '+48600300400', 'imie' => 'Kasia', 'rola' => 'Podgląd']);
$pdo->exec("UPDATE wsm_users SET act = 1 WHERE email = 'sms48600300400@logowanie.wsb'");
$t2 = wsm_log_otworz($pdo, ['tel' => '+48600300400', 'imie' => 'Kasia', 'rola' => 'Podgląd']);
$pdo->exec("UPDATE wsm_log_sesje SET wygasa = " . (time() - 1));
ok('jeton expiré : rien', wsm_log_sesja($pdo, (string) $t2) === null);

// ---- 6. Siège injoignable ---------------------------------------------------------------------
echo "-- centrala niedostępna --\n";
$siegeOk = false;
ok('le dernier état connu reste (SMS ouvert)', wsm_log_stan(true)['sms'] === true);
ok('envoi impossible : dit comme tel', wsm_log_wyslij('+48600300400') === 'sms');
$siegeOk = true;
$jako($SIEGE);
wsb_zapisz($c, wsb_sklep_ns('OLA'), 'logowanie.konta', '', 'test');
$jako($SKLEP);
ok('liste vidée : retour au mot de passe', wsm_log_stan(true)['sms'] === false);

echo "\n" . ($fail === 0 ? "OK — $pass réussis, 0 en échec\n" : "ÉCHEC — $pass réussis, $fail en échec\n");
exit($fail === 0 ? 0 : 1);
