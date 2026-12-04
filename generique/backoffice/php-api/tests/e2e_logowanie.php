<?php
// ============================================================================
//  e2e_logowanie.php, l'entrée générale WSB (logowanie_wsb.php) : la table des
//  sklepy, les listes de comptes, le compte SMSAPI de WSB, la requête signée
//  d'une console au siège, les codes de 6 chiffres.
//
//   1. sklepy : code = 3 premières lettres, kwiaciarnia + kwiaciarnia-sklep → KWI
//   2. comptes : « numéro; nom; rôle », numéro polonais sans +48, rôle par défaut
//   3. SMSAPI : smsapiwsb.* d'abord, sinon le jeton du siège
//   4. requêtes signées : stan, kod, sprawdz, konto ; signature, rejeu, site
//      inconnu, clé d'un autre site refusés ; réponse vérifiée par la console
//   5. codes : 6 chiffres, numéro sans compte muet, mauvais code, 5 essais,
//      expiré, lié au site, numéro retiré, freins
//
//  Usage :  php tests/e2e_logowanie.php
// ============================================================================
$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/settings.php';
require_once dirname(__DIR__) . '/siege_auth.php';
require_once dirname(__DIR__) . '/logowanie_wsb.php';
echo "webshop, end-to-end logowanie WSB (numer → kod SMS → 24 h)\n\n";

$tmp = sys_get_temp_dir() . '/wsb-log-test-' . getmypid() . '.sqlite';
@unlink($tmp);
register_shutdown_function(fn() => @unlink($tmp));
$master = bin2hex(random_bytes(32));
$c = new PDO('sqlite:' . $tmp, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
wsb_pdo($c);
wsb_schema($c);
wsm_config_overlay(['centrala' => ['engine' => 'sqlite', 'sqlite_path' => $tmp, 'boutique' => '', 'master' => $master, 'klucz' => ''],
                    'siege' => ['telefony' => '+48 600 999 000', 'boutique' => 'buddycorp']]);
$serwer = ['kwiaciarnia', 'kwiaciarnia-sklep', 'mycobot', 'zielony-ogrod'];

// ---- 1. Sklepy ------------------------------------------------------------------------------
echo "-- sklepy --\n";
ok('code : 3 premières lettres', wsb_log_kod_z_nazwy('zielony-ogrod') === 'ZIE' && wsb_log_kod_z_nazwy('kwiaciarnia-sklep') === 'KWI' && wsb_log_kod_z_nazwy('szoko') === 'SZO');
$a = wsb_sklep_dla($c, 'kwiaciarnia'); $b = wsb_sklep_dla($c, 'kwiaciarnia-sklep'); $m = wsb_sklep_dla($c, 'mycobot');
ok('kwiaciarnia → KWI, numéro 1', $a['kod'] === 'KWI' && $a['id'] === 1);
ok('kwiaciarnia-sklep rejoint KWI (même numéro)', $b['kod'] === 'KWI' && $b['id'] === 1 && $b['strony'] === ['kwiaciarnia', 'kwiaciarnia-sklep']);
ok('mycobot → MYC, numéro 2', $m['kod'] === 'MYC' && $m['id'] === 2);
ok('relu : pas de doublon', count(wsb_sklepy_lista($c)) === 2 && wsb_sklep_dla($c, 'kwiaciarnia-sklep')['id'] === 1);
wsb_sklep_nazwa($c, 'kwi', 'Kwiaciarnia');
ok('le nom se change', wsb_sklep_po_kodzie($c, 'KWI')['nazwa'] === 'Kwiaciarnia');
ok('slug invalide : rien', wsb_sklep_dla($c, '../x') === null);

// ---- 2. Comptes -----------------------------------------------------------------------------
echo "-- konta --\n";
$k = wsb_konta_z_tekstu("+48 600 100 200; Anna; Administrator\n600700800, Ewa\n\n  0048600300400 | Kasia | Podgląd\nnimporte quoi\n+48600100200; doublon; Podgląd");
ok('trois comptes lus (ligne illisible et doublon ignorés)', count($k) === 3, $k);
ok('numéro normalisé, nom, rôle', $k[0] === ['tel' => '+48600100200', 'imie' => 'Anna', 'rola' => 'Administrator']);
ok('sans +48 : polonais ; rôle absent : Administrator', $k[1] === ['tel' => '+48600700800', 'imie' => 'Ewa', 'rola' => 'Administrator']);
ok('0048… et « | »', $k[2] === ['tel' => '+48600300400', 'imie' => 'Kasia', 'rola' => 'Podgląd']);
wsb_zapisz($c, wsb_sklep_ns('KWI'), 'logowanie.konta', "+48 600 100 200; Anna; Administrator\n+48600300400; Kasia; Podgląd", 'test');
ok('la liste est chiffrée dans la table des clés (sklep-kwi)', !str_contains((string) $c->query("SELECT val FROM wsb_integracje WHERE boutique = 'sklep-kwi'")->fetchColumn(), '600100200'));
ok('le siège la relit', count(wsb_konta('KWI')) === 2 && wsb_konto('KWI', '+48600300400')['rola'] === 'Podgląd');
ok('MYC : aucun compte', wsb_konta('MYC') === []);

// ---- 3. SMSAPI ------------------------------------------------------------------------------
echo "-- smsapiwsb --\n";
$sms = [];
wsm_sms_transport(function (string $m, string $p, array $q) use (&$sms) {
    $sms[] = ['path' => $p, 'q' => $q, 'token' => wsm_sms_cfg()['token'], 'from' => $q['from'] ?? ''];
    return [200, ['count' => 1, 'list' => [['id' => 'x']]], 'https://api.smsapi.pl'];
});
ok('sans aucun jeton : pas de SMS', wsb_log_sms_config() === false);
wsb_zapisz($c, 'buddycorp', 'smsapi.token', 'tok-siege', 'test');
ok('repli : le jeton du siège', wsb_log_sms_config() && wsm_sms_cfg()['token'] === 'tok-siege');
wsb_zapisz($c, WSB_LOG_NS_WSB, 'smsapiwsb.token', 'tok-wsb', 'test');
wsb_zapisz($c, WSB_LOG_NS_WSB, 'smsapiwsb.nadawca', 'WSB', 'test');
ok('smsapiwsb d\'abord', wsb_log_sms_config() && wsm_sms_cfg()['token'] === 'tok-wsb' && wsm_sms_cfg()['nadawca'] === 'WSB');

// ---- 4. Requêtes signées --------------------------------------------------------------------
echo "-- zapytania podpisane --\n";
$ostatnie = null;   // la dernière requête brute, pour les essais de rejeu
wsb_log_transport(function (string $url, string $host, string $cialo, string $podpis) use ($c, $serwer, &$ostatnie) {
    $ostatnie = [$cialo, $podpis];
    return wsb_log_obsluz($c, $cialo, $podpis, $serwer);
});
$kO = wsb_cle_boutique('kwiaciarnia'); $kS = wsb_cle_boutique('kwiaciarnia-sklep'); $kM = wsb_cle_boutique('mycobot');
$s = wsb_log_api('kwiaciarnia', $kO, 'stan');
ok('stan KWI : SMS ouvert, code et nom du sklep', $s && $s['sms'] === true && $s['kod'] === 'KWI' && $s['nazwa'] === 'Kwiaciarnia', $s);
$s = wsb_log_api('mycobot', $kM, 'stan');
ok('stan MYC : pas de compte → mot de passe', $s && $s['sms'] === false);
ok('la clé d\'un autre site : refusé', wsb_log_api('kwiaciarnia', $kM, 'stan') === null);
ok('un site absent du serveur : refusé', wsb_log_api('szoko', wsb_cle_boutique('szoko'), 'stan') === null);
[$cialo, $podpis] = $ostatnie;
ok('rejeu de la même requête : refusé', wsb_log_obsluz($c, $cialo, $podpis, $serwer)[0] === 403);
$vieux = json_encode(['b' => 'kwiaciarnia', 'a' => 'stan', 'ts' => time() - 600, 'n' => bin2hex(random_bytes(16))]);
ok('requête trop vieille : refusée', wsb_log_obsluz($c, $vieux, wsb_log_podpis($vieux, $kO), $serwer)[0] === 403);
$falsifie = str_replace('"stan"', '"konto"', $cialo);
ok('corps modifié : signature refusée', wsb_log_obsluz($c, $falsifie, $podpis, $serwer)[0] === 403);
wsb_log_transport(function (string $url, string $host, string $cialo, string $podpis) use ($c, $serwer) {
    [$code, $out, $p] = wsb_log_obsluz($c, $cialo, $podpis, $serwer);
    return [$code, str_replace('"sms":false', '"sms":true', $out), $p];      // réponse trafiquée en route
});
ok('réponse trafiquée : la console la rejette', wsb_log_api('mycobot', $kM, 'stan') === null);
wsb_log_transport(fn(string $u, string $h, string $cialo, string $p) => wsb_log_obsluz($c, $cialo, $p, $serwer));

// ---- 5. Codes -------------------------------------------------------------------------------
echo "-- kody --\n";
$kod = function () use (&$sms): string { preg_match('/kod logowania: (\d{6})/', (string) end($sms)['q']['message'], $m); return $m[1] ?? ''; };
$r = wsb_log_api('kwiaciarnia', $kO, 'kod', ['tel' => '600 100 200', 'ip' => '1.2.3.4', 'host' => 'kwiaciarnia.pl']);
$msg = (string) end($sms)['q']['message'];
ok('numéro avec compte : SMS envoyé', $r['wynik'] === 'ok' && end($sms)['q']['to'] === '48600100200' && end($sms)['path'] === '/sms.do');
ok('6 chiffres, nom du sklep, sans accents', (bool) preg_match('/^Kwiaciarnia - kod logowania: \d{6} \(wazny 5 minut\)\./', $msg), $msg);
ok('ligne iPhone « @kwiaciarnia.pl #code »', str_contains($msg, "\n\n@kwiaciarnia.pl #" . $kod()));
ok('avec le compte SMSAPI de WSB', end($sms)['token'] === 'tok-wsb' && end($sms)['from'] === 'WSB');
ok('le code n\'est pas en clair dans la base', !str_contains(json_encode($c->query("SELECT * FROM wsb_logowanie_kody")->fetchAll()), $kod()));
$n0 = count($sms);
$r = wsb_log_api('kwiaciarnia', $kO, 'kod', ['tel' => '+48 600 555 555', 'ip' => '1.2.3.4']);
ok('numéro sans compte : même réponse, aucun SMS', $r['wynik'] === 'ok' && count($sms) === $n0);
ok('numéro illisible', wsb_log_api('kwiaciarnia', $kO, 'kod', ['tel' => '12', 'ip' => '1.2.3.4'])['wynik'] === 'tel');
ok('numéro national sans indicatif (0470…) : illisible, pas un faux +0470…', wsb_log_api('kwiaciarnia', $kO, 'kod', ['tel' => '0470 11 12 22', 'ip' => '1.2.3.9'])['wynik'] === 'tel' && wsb_log_tel('0470 11 12 22') === '');
$r = wsb_log_api('kwiaciarnia', $kO, 'kod', ['tel' => '+48 600 300 400', 'ip' => '1.2.3.9', 'j' => 'fr']);
ok('site en français (« j » : fr) : le SMS aussi', $r['wynik'] === 'ok' && (bool) preg_match('/^Kwiaciarnia - code de connexion : \d{6} \(valable 5 minutes\)\./', (string) end($sms)['q']['message']), end($sms)['q']['message']);
$c->exec("DELETE FROM wsb_logowanie_kody");
$r = wsb_log_api('kwiaciarnia', $kO, 'kod', ['tel' => '600100200', 'ip' => '1.2.3.4']); $bon = $kod();
$mauvais = $bon === '000000' ? '111111' : '000000';
ok('mauvais code', wsb_log_api('kwiaciarnia', $kO, 'sprawdz', ['tel' => '600100200', 'kod' => $mauvais, 'ip' => '1.2.3.4'])['wynik'] === 'zly');
ok('le code d\'un site ne sert pas sur l\'autre (même sklep KWI)', wsb_log_api('kwiaciarnia-sklep', $kS, 'sprawdz', ['tel' => '600100200', 'kod' => $bon, 'ip' => '1.2.3.4'])['wynik'] === 'stary');
$r = wsb_log_api('kwiaciarnia', $kO, 'sprawdz', ['tel' => '600100200', 'kod' => $bon, 'ip' => '1.2.3.4']);
ok('bon code : compte, nom et rôle', $r['wynik'] === 'ok' && $r['konto'] === ['tel' => '+48600100200', 'imie' => 'Anna', 'rola' => 'Administrator'], $r);
ok('un code ne sert qu\'une fois', wsb_log_api('kwiaciarnia', $kO, 'sprawdz', ['tel' => '600100200', 'kod' => $bon, 'ip' => '1.2.3.4'])['wynik'] === 'stary');
wsb_log_api('kwiaciarnia-sklep', $kS, 'kod', ['tel' => '+48600300400', 'ip' => '1.2.3.5']); $bon = $kod();
$r = wsb_log_api('kwiaciarnia-sklep', $kS, 'sprawdz', ['tel' => '+48600300400', 'kod' => $bon, 'ip' => '1.2.3.5']);
ok('la boutique de Kwiaciarnia : même liste, rôle Podgląd', $r['wynik'] === 'ok' && $r['konto']['rola'] === 'Podgląd' && $r['konto']['imie'] === 'Kasia');
$c->exec("DELETE FROM wsb_proby");
wsb_log_api('kwiaciarnia', $kO, 'kod', ['tel' => '600100200', 'ip' => '1.2.3.6']); $bon = $kod();
for ($i = 0; $i < 5; $i++) wsb_log_api('kwiaciarnia', $kO, 'sprawdz', ['tel' => '600100200', 'kod' => $mauvais, 'ip' => '1.2.3.6']);
ok('5 mauvais codes : le bon ne passe plus', wsb_log_api('kwiaciarnia', $kO, 'sprawdz', ['tel' => '600100200', 'kod' => $bon, 'ip' => '1.2.3.6'])['wynik'] !== 'ok');
wsb_log_api('kwiaciarnia', $kO, 'kod', ['tel' => '600100200', 'ip' => '1.2.3.6']); $bon = $kod();
$c->exec("UPDATE wsb_logowanie_kody SET wygasa = " . (time() - 1));
ok('code expiré', wsb_log_api('kwiaciarnia', $kO, 'sprawdz', ['tel' => '600100200', 'kod' => $bon, 'ip' => '1.2.3.6'])['wynik'] === 'stary');
$c->exec("DELETE FROM wsb_proby");
$w = []; for ($i = 0; $i < 4; $i++) $w[] = wsb_log_api('kwiaciarnia', $kO, 'kod', ['tel' => '600100200', 'ip' => '1.2.3.' . (10 + $i)])['wynik'];
ok('4e code en 15 min pour un numéro : refusé', $w === ['ok', 'ok', 'ok', 'limit'], $w);
ok('konto : le compte est toujours là', wsb_log_api('kwiaciarnia', $kO, 'konto', ['tel' => '+48600100200'])['aktywne'] === true);
$c->exec("DELETE FROM wsb_proby");
wsb_log_api('kwiaciarnia', $kO, 'kod', ['tel' => '600100200', 'ip' => '1.2.3.7']); $bon = $kod();
wsb_zapisz($c, wsb_sklep_ns('KWI'), 'logowanie.konta', "+48600300400; Kasia; Podgląd", 'test');
ok('numéro retiré : konto le dit', wsb_log_api('kwiaciarnia', $kO, 'konto', ['tel' => '+48600100200'])['aktywne'] === false);
ok('numéro retiré : son code ne sert plus', wsb_log_api('kwiaciarnia', $kO, 'sprawdz', ['tel' => '600100200', 'kod' => $bon, 'ip' => '1.2.3.7'])['wynik'] === 'stary');
$c->exec("UPDATE wsb_sklepy SET aktywny = 0 WHERE kod = 'KWI'");
ok('sklep désactivé : plus d\'entrée par SMS', wsb_log_api('kwiaciarnia', $kO, 'stan')['sms'] === false);
ok('journal : des noms d\'événements, jamais un code', !preg_match('/\d{6}/', json_encode($c->query("SELECT akcja, szczegoly FROM wsb_dziennik")->fetchAll())));

// ---- 6. Du panel du projet à la console de la boutique (sso) -----------------------------------
echo "-- sso: panel → konsola sklepu --\n";
$c->exec("UPDATE wsb_sklepy SET aktywny = 1 WHERE kod = 'KWI'");
wsb_zapisz($c, wsb_sklep_ns('KWI'), 'logowanie.konta', "+48600100200; Anna; Administrator\n+48600300400; Kasia; Podgląd", 'test');
$boutiques = ['kwiaciarnia-sklep', 'mycobot'];
wsb_log_transport(fn(string $u, string $h, string $cialo, string $p) => wsb_log_obsluz($c, $cialo, $p, $serwer, $boutiques));
$r = wsb_log_api('kwiaciarnia', $kO, 'sso', ['tel' => '+48600300400']);
ok('sso : la console du même sklep (kwiaciarnia-sklep)', $r && $r['wynik'] === 'ok' && $r['cel'] === 'kwiaciarnia-sklep', $r);
[$pl, $sig] = explode('.', (string) $r['jeton'], 2);
ok('jeton signé avec la clé de LA CONSOLE', hash_equals(wsb_b64u(hash_hmac('sha256', $pl, $kS, true)), $sig) && !hash_equals(wsb_b64u(hash_hmac('sha256', $pl, $kO, true)), $sig));
$d = json_decode(wsb_b64u_dec($pl), true);
ok('… au compte de la personne : numéro, nom, rôle', $d['b'] === 'kwiaciarnia-sklep' && $d['t'] === '+48600300400' && $d['i'] === 'Kasia' && $d['r'] === 'Podgląd' && $d['exp'] - time() <= WSB_SSO_DUREE, $d);
ok('numéro hors liste : pas de lien', wsb_log_api('kwiaciarnia', $kO, 'sso', ['tel' => '+48600555555'])['wynik'] === 'brak');
ok('une console d\'un autre sklep : jamais', wsb_log_api('kwiaciarnia', $kO, 'sso', ['tel' => '+48600100200', 'cel' => 'mycobot'])['cel'] === 'kwiaciarnia-sklep');
ok('un sklep sans console : pas de lien', wsb_log_api('mycobot', $kM, 'sso', ['tel' => '+48600100200'])['wynik'] === 'brak');

echo "\n" . ($fail === 0 ? "OK, $pass réussis, 0 en échec\n" : "ÉCHEC, $pass réussis, $fail en échec\n");
exit($fail === 0 ? 0 : 1);
