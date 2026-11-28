<?php
// ============================================================================
//  e2e_siec.php — ce que le siège décide pour chaque boutique (siec.php).
//
//   1. débrancher / rebrancher : la boutique le lit, le journal dit qui et
//      pourquoi, une boutique ne peut ni l'écrire ni le recopier d'une autre
//   2. les fonctions : coupées au siège → fermées dans la console, leurs
//      étapes de Start sklepu sortent du compte
//   3. l'avancement lu par le siège : start_cli.php lancé avec la
//      configuration de la boutique, en parallèle (wsb_start_sklepow)
//   4. clair / sombre / auto : le cookie, et rien d'autre
//
//  Usage :  php tests/e2e_siec.php
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/delivery.php';
require_once dirname(__DIR__) . '/settings.php';
require_once dirname(__DIR__) . '/siege_auth.php';
require_once dirname(__DIR__) . '/siege_dane.php';
require_once dirname(__DIR__) . '/siec.php';
require_once dirname(__DIR__) . '/motyw.php';
$pdo = wsm_bootstrap();

echo "webshop — end-to-end sieć (włączanie sklepów, funkcje, postęp, motyw)\n\n";

$tmp = sys_get_temp_dir() . '/wsb-siec-' . getmypid();
@mkdir($tmp, 0775, true);
register_shutdown_function(function () use ($tmp) { exec('rm -rf ' . escapeshellarg($tmp)); });
$master = bin2hex(random_bytes(32));
$c = new PDO('sqlite:' . $tmp . '/wsb.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
wsb_pdo($c);
wsb_schema($c);

$siege = fn() => wsm_config_overlay(['centrala' => ['engine' => 'sqlite', 'sqlite_path' => $tmp . '/wsb.sqlite', 'boutique' => '', 'master' => $master, 'klucz' => ''],
                                     'siege' => ['telefony' => '+48 600 100 200', 'boutique' => 'buddycorp', 'boutiques_dir' => $tmp . '/boutiques']]);
$sklep = fn(string $b) => wsm_config_overlay(['centrala' => ['boutique' => $b, 'master' => '', 'klucz' => wsb_cle_hex($master, $b)]]);
$siege();

// ---- 1. Débrancher ---------------------------------------------------------------------------
echo "-- włączanie i wyłączanie --\n";
ok('par défaut une boutique est branchée', wsb_siec_stan('mycobot')['wylaczony'] === null);
wsb_siec_wylacz($c, 'mycobot', '+48 ••• ••200', 'zaległa faktura');
$st = wsb_siec_stan('mycobot')['wylaczony'];
ok('le siège la débranche (quand, qui, pourquoi)', is_array($st) && $st['kto'] === '+48 ••• ••200' && $st['powod'] === 'zaległa faktura' && $st['od'] !== '', $st);
$j = $c->query("SELECT akcja, szczegoly FROM wsb_dziennik ORDER BY id DESC LIMIT 1")->fetch();
ok('le journal dit « sklep wyłączony » et le motif', $j['akcja'] === 'sklep wyłączony' && $j['szczegoly'] === 'zaległa faktura', $j);
ok('la valeur est chiffrée en base', !$c->query("SELECT 1 FROM wsb_integracje WHERE val LIKE '%faktura%'")->fetchColumn());

$sklep('mycobot');
ok('la boutique lit son état', wsm_sklep_wylaczony() !== null && wsb_actif() && !wsb_est_siege());
$refus = false;
try { wsb_siec_wlacz($c, 'mycobot', 'pirate'); } catch (Throwable $e) { $refus = true; }
ok('une boutique ne peut pas se rebrancher elle-même', $refus);

$sklep('szoko');
ok('l\'état d\'une boutique ne déborde pas sur une autre', wsm_sklep_wylaczony() === null);
// Recopier la ligne « débranchée » de mycobot sous szoko : elle ne se déchiffre pas.
$c->exec("INSERT INTO wsb_integracje (boutique, cle, val) SELECT 'szoko', cle, val FROM wsb_integracje WHERE boutique = 'mycobot' AND cle = 'siec.wylaczony'");
wsb_klucze('szoko', true);
ok('une ligne recopiée d\'une autre boutique est ignorée', wsm_sklep_wylaczony() === null);
$c->exec("DELETE FROM wsb_integracje WHERE boutique = 'szoko'");

$siege();
wsb_siec_wlacz($c, 'mycobot', '+48 ••• ••200');
ok('le siège la rebranche', wsb_siec_stan('mycobot')['wylaczony'] === null);
ok('journal : « sklep włączony »', $c->query("SELECT akcja FROM wsb_dziennik ORDER BY id DESC LIMIT 1")->fetchColumn() === 'sklep włączony');
$vitrine = (string) file_get_contents(dirname(__DIR__, 3) . '/shop/index.php');
ok('la vitrine répond 503 quand elle est débranchée', str_contains($vitrine, "if (wsm_sklep_wylaczony() !== null) wsm_sklep_wylaczony_strona("));
$code = (string) (new ReflectionFunction('wsm_sklep_wylaczony_strona'))->getReturnType();
ok('la page 503 ne rend jamais la main (never)', $code === 'never', $code);

// ---- 2. Fonctions ------------------------------------------------------------------------------
echo "-- funkcje --\n";
$kat = wsb_siec_funkcje_katalog();
ok('le catalogue ne propose pas de couper le cœur', !array_filter($kat, fn($f) => array_intersect($f[2], ['zamowienia.php', 'produkty.php', 'pulpit.php', 'start.php', 'uzytkownicy.php', 'ustawienia.php', 'platnosci.php'])));
$tout = array_keys($kat);
[$off, $on] = wsb_siec_funkcje_zapisz($c, 'mycobot', array_values(array_diff($tout, ['allegro', 'social'])), '+48 ••• ••200');
ok('couper Allegro et Facebook/Instagram', $off === ['social', 'allegro'] && $on === [], [$off, $on]);
[$off2, $on2] = wsb_siec_funkcje_zapisz($c, 'mycobot', array_values(array_diff($tout, ['allegro', 'social'])), '+48 ••• ••200');
ok('rien de changé : rien d\'écrit', $off2 === [] && $on2 === []);
ok('journal : « funkcje zmienione −social, −allegro »', $c->query("SELECT szczegoly FROM wsb_dziennik WHERE akcja = 'funkcje zmienione' ORDER BY id DESC LIMIT 1")->fetchColumn() === '−social, −allegro');

$sklep('mycobot');
wsb_klucze('mycobot', true);
ok('la console ferme allegro.php', wsm_ekran_wylaczony('allegro.php') === 'Allegro');
ok('… et posty.php, meta.php (Facebook i Instagram)', wsm_ekran_wylaczony('posty.php') === 'Facebook i Instagram' && wsm_ekran_wylaczony('meta.php') !== null);
ok('les autres écrans restent ouverts', wsm_ekran_wylaczony('produkty.php') === null && wsm_ekran_wylaczony('sms.php') === null);
require_once dirname(__DIR__) . '/start.php';
$etat = wsm_start_etat($pdo);
$av = wsm_start_avancement($pdo, $etat);
ok('Start sklepu : l\'étape Meta est sortie du compte', !empty($etat['meta']['off']) && $av['razem'] === 12, [$etat['meta']['mode'] ?? null, $av['razem']]);
$console = (string) file_get_contents(dirname(__DIR__, 2) . '/console.php');
ok('le rail et la porte de la console suivent la même règle', str_contains($console, 'if (console_funkcja_wylaczona($f) !== null) return false;')
   && str_contains($console, '$coupee = console_funkcja_wylaczona($ecran);'));

$siege();
wsb_siec_funkcje_zapisz($c, 'mycobot', $tout, '+48 ••• ••200');
$sklep('mycobot'); wsb_klucze('mycobot', true);
ok('tout rallumé : la console rouvre tout', wsm_ekran_wylaczony('allegro.php') === null && wsm_start_avancement($pdo)['razem'] === 13);
$siege();
[$o, $n] = wsb_siec_funkcje_zapisz($c, 'mycobot', array_merge($tout, ['pas-une-fonction']), 'x');
ok('une fonction inconnue est ignorée', $o === [] && $n === []);

// ---- 3. L'avancement, lu par la boutique elle-même ---------------------------------------------
echo "-- postęp Start sklepu z siedziby --\n";
$cfg = wsm_config();
$dir = $tmp . '/boutiques/demo';
@mkdir($dir . '/data', 0775, true);
file_put_contents($dir . '/config.php', '<?php return ' . var_export(['engine' => 'sqlite', 'sqlite_path' => $cfg['sqlite_path']], true) . ';');
file_put_contents($dir . '/boutique.conf', "DOMAINE=demo.example.pl\nWEBSHOP=demo\nCREEE=2026-11-28 10:00:00\n");
@mkdir($tmp . '/boutiques/pusty/data', 0775, true);
file_put_contents($tmp . '/boutiques/pusty/config.php', '<?php return ' . var_export(['engine' => 'sqlite', 'sqlite_path' => $tmp . '/nie-istnieje.sqlite'], true) . ';');
file_put_contents($tmp . '/boutiques/pusty/boutique.conf', "DOMAINE=pusty.example.pl\n");
putenv('WSM_DATA_DIR=' . $tmp);
$serw = wsb_sklepy_serwera();
ok('le siège voit les boutiques du serveur', array_keys($serw) === ['demo', 'pusty'], array_keys($serw));
$t0 = microtime(true);
$st = wsb_start_sklepow($serw, true);
ok('la boutique répond : n étapes sur m', ($st['demo']['ok'] ?? false) && $st['demo']['razem'] === 13 && count($st['demo']['etapy']) === 14, $st['demo']['blad'] ?? null);
ok('une base absente est dite, pas créée', ($st['pusty']['ok'] ?? true) === false && !is_file($tmp . '/nie-istnieje.sqlite'), $st['pusty'] ?? null);
ok('les deux en moins de 5 s', microtime(true) - $t0 < 5);
ok('le cache garde la réponse', is_file($tmp . '/siege-start.json') && isset(json_decode((string) file_get_contents($tmp . '/siege-start.json'), true)['demo']));
$cli = (string) file_get_contents(dirname(__DIR__) . '/start_cli.php');
ok('start_cli.php ne s\'ouvre pas par le web', str_contains($cli, "if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }"));
ok('start_cli.php n\'écrit rien (pas de wsm_bootstrap)', !preg_match('/^\s*\$pdo\s*=\s*wsm_bootstrap\(/m', $cli));

echo "-- adres IP serwera --\n";
ok('sans réglage ni alias : l\'IP par laquelle on ouvre le siège', wsb_ip_serwera('185.243.54.239:80') === '185.243.54.239');
ok('… ou celle que contient un nom sslip.io', wsb_ip_serwera('admin.185-243-54-239.sslip.io') === '185.243.54.239');
file_put_contents($tmp . '/boutiques/demo/boutique.conf', "DOMAINE=demo.example.pl\nALIAS=www.demo.example.pl,185.243.54.239\nWEBSHOP=demo\n");
ok('l\'IP notée par wsm (ALIAS d\'une boutique) l\'emporte sur l\'adresse du siège', wsb_ip_serwera('admin.example.pl') === '185.243.54.239');
wsm_config_overlay(['siege' => ['ip' => '10.0.0.5']]);
ok('une IP réglée (siege.ip) passe avant tout', wsb_ip_serwera('admin.185-243-54-239.sslip.io') === '10.0.0.5');
wsm_config_overlay(['siege' => ['ip' => '']]);

echo "-- adres sklepu (bez sslip.io) --\n";
// Client, 28.11.2026 : « arrêter avec les noms sslip.io — le serveur / le nom du shop / la page ».
$prov = ['slug' => 'szoko', 'chemin' => 'mrszoko', 'domena' => 'szoko.185-243-54-239.sslip.io'];
$wlasna = ['slug' => 'mycobot', 'chemin' => 'coboty', 'domena' => 'mycobot.pl'];
$_SERVER['HTTP_HOST'] = 'admin.185-243-54-239.sslip.io'; $_SERVER['HTTPS'] = 'on';
$u = wsb_adres_sklepu($prov, '/backoffice/skaner.php');
ok('adresse provisoire → https://<IP>/<dossier>/<page>', $u === 'https://185.243.54.239/mrszoko/backoffice/skaner.php', $u);
ok('… sans aucun « sslip.io »', !str_contains($u, 'sslip'));
ok('un vrai nom de domaine reste le sien', wsb_adres_sklepu($wlasna, '/shop/') === 'https://mycobot.pl/shop/', wsb_adres_sklepu($wlasna, '/shop/'));
$_SERVER['HTTP_HOST'] = '185.243.54.239';
ok('siège ouvert par l\'IP en https : https://<IP>/<dossier>/', wsb_adres_sklepu($wlasna, '/shop/') === 'https://185.243.54.239/coboty/shop/', wsb_adres_sklepu($wlasna, '/shop/'));
unset($_SERVER['HTTPS']);
ok('… en http, http://<IP>/<dossier>/', wsb_adres_sklepu($prov, '/shop/') === 'http://185.243.54.239/mrszoko/shop/', wsb_adres_sklepu($prov, '/shop/'));
unset($_SERVER['HTTP_HOST']);

// ---- 4. Clair / sombre -------------------------------------------------------------------------
echo "-- motyw --\n";
unset($_COOKIE['wsb_motyw']);
ok('sans choix : auto (le système décide)', wsb_motyw() === 'auto');
$_COOKIE['wsb_motyw'] = 'ciemny';
ok('le cookie choisit le sombre', wsb_motyw() === 'ciemny');
$_COOKIE['wsb_motyw'] = '"><script>';
ok('une valeur inconnue revient à auto', wsb_motyw() === 'auto');
$_COOKIE['wsb_motyw'] = 'jasny';
$html = wsb_motyw_przelacznik();
ok('le sélecteur : trois choix, celui en cours marqué', substr_count($html, 'data-motyw=') === 3 && str_contains($html, 'data-motyw="jasny" title="Jasny" aria-label="Wygląd: Jasny" aria-pressed="true"'));

echo "\n" . ($fail === 0 ? "OK" : "ÉCHEC") . " — $pass passés, $fail en échec\n";
exit($fail === 0 ? 0 : 1);
