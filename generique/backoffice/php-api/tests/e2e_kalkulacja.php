<?php
// e2e_kalkulacja.php, le profil produits du siège et la Kalkulacja marży.
//
//   php tests/e2e_kalkulacja.php
//
// 1. Profil produits : défaut (tout, rien d'exigé), écrit par le siège,
//    lu par la boutique, refusé à la boutique elle-même ; exigences.
// 2. Kalkulacja : base de matières premières, recette (dont une matière
//    créée au passage), calcul (wydajność, frais, commission, prix conseillé),
//    coût posé comme cena zakupu, recalcul quand un prix change, suppression.
declare(strict_types=1);

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}
function prawie(float $a, float $b, float $eps = 0.005): bool { return abs($a - $b) < $eps; }

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/delivery.php';
require_once dirname(__DIR__) . '/settings.php';
require_once dirname(__DIR__) . '/shop.php';
require_once dirname(__DIR__) . '/cms.php';
require_once dirname(__DIR__) . '/siege_auth.php';
require_once dirname(__DIR__) . '/siec.php';
require_once dirname(__DIR__) . '/kalkulacja.php';
$pdo = wsm_bootstrap();

echo "webshop, profil produktów i kalkulacja marży\n\n";

// ════════════════════════════════════════════════════════════════════════
echo "-- profil produktów (siège → boutique) --\n";
$tmp = sys_get_temp_dir() . '/wsb-kalk-' . getmypid();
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
$d = wsb_siec_stan('kwiaciarnia-sklep')['produkty'];
ok('défaut : toutes les parties, rien d\'exigé', $d === ['rodzaj' => '', 'off' => [], 'wym' => []], $d);
$z = wsb_produkty_rodzaje()['kwiaty'][1];
$zm = wsb_siec_produkty_zapisz($c, 'kwiaciarnia-sklep', 'kwiaty', array_diff(array_keys(wsb_produkty_czesci()), $z['off']), $z['wym'], '+48 ••• ••200');
ok('le siège pose le profil « Kwiaty i dekoracje »', $zm);
$d = wsb_siec_stan('kwiaciarnia-sklep')['produkty'];
ok('… sans la partie Żywność, photo et description exigées', $d['rodzaj'] === 'kwiaty' && $d['off'] === ['zywnosc'] && $d['wym'] === ['zdjecie', 'opis'], $d);
ok('le même profil une seconde fois : rien à écrire', !wsb_siec_produkty_zapisz($c, 'kwiaciarnia-sklep', 'kwiaty', array_diff(array_keys(wsb_produkty_czesci()), ['zywnosc']), ['zdjecie', 'opis'], 'x'));
ok('journal : « profil produktów »', $c->query("SELECT akcja FROM wsb_dziennik ORDER BY id DESC LIMIT 1")->fetchColumn() === 'profil produktów');
wsb_siec_produkty_zapisz($c, 'kwiaciarnia-sklep', 'kwiaty', ['logistyka', 'kody', 'wlasciwosci', 'galeria', 'nieznana'], ['zdjecie', 'opis', 'kosmos'], 'x');
$d = wsb_siec_stan('kwiaciarnia-sklep')['produkty'];
ok('une partie ou une exigence inconnue est ignorée', $d['off'] === ['zywnosc'] && $d['wym'] === ['zdjecie', 'opis'], $d);

$sklep('kwiaciarnia-sklep');
wsb_klucze('kwiaciarnia-sklep', true);
$pp = wsm_produkty_profil();
ok('la boutique lit son profil', $pp['off'] === ['zywnosc'] && $pp['wym'] === ['zdjecie', 'opis'], $pp);
$refus = false;
try { wsb_siec_produkty_zapisz($c, 'kwiaciarnia-sklep', 'inny', [], [], 'pirate'); } catch (Throwable $e) { $refus = true; }
ok('une boutique ne peut pas changer son profil elle-même', $refus);
$sklep('szoko');
wsb_klucze('szoko', true);
ok('le profil d\'une boutique ne déborde pas sur une autre', wsm_produkty_profil()['off'] === []);
$siege();
wsb_siec_produkty_zapisz($c, 'kwiaciarnia-sklep', '', array_keys(wsb_produkty_czesci()), [], 'x');
ok('profil remis à zéro : la clé est vidée', wsb_siec_stan('kwiaciarnia-sklep')['produkty'] === ['rodzaj' => '', 'off' => [], 'wym' => []]);
wsm_config_overlay(['centrala' => ['engine' => '', 'boutique' => '', 'master' => '', 'klucz' => '']]);

// ── Exigences avant la vente ─────────────────────────────────────────────
echo "\n-- wymagane przed wystawieniem --\n";
$pid = 'kalk-test-' . substr(bin2hex(random_bytes(3)), 0, 6);
$kat = (int) $pdo->query("SELECT id FROM wsm_categories ORDER BY id LIMIT 1")->fetchColumn();
$pdo->prepare("INSERT INTO wsm_products (id, category_id, nom, slug, statut, active, shop_visible, sort_order, prix, vat_rate, rodzaj)
               VALUES (?,?,?,?, 'Szkic', 1, 0, 999, 299, 0.23, 'towar')")->execute([$pid, $kat, 'Wianek testowy', $pid]);
register_shutdown_function(function () use ($pdo, $pid) {
    foreach (['wsm_receptury_poz', 'wsm_receptury_koszty', 'wsm_receptury'] as $t) $pdo->prepare("DELETE FROM $t WHERE product_id = ?")->execute([$pid]);
    $pdo->prepare("DELETE FROM wsm_products WHERE id = ?")->execute([$pid]);
    $pdo->prepare("DELETE FROM wsm_shop_i18n WHERE k LIKE ?")->execute(['product.' . $pid . '.%']);
});
ok('rien d\'exigé : rien ne manque', wsm_produkt_braki($pdo, $pid, []) === []);
$b = wsm_produkt_braki($pdo, $pid, ['zdjecie', 'opis', 'koszt', 'waga', 'wymiary', 'ean']);
ok('produit vide : tout manque, dans l\'ordre', $b === ['Zdjęcie', 'Opis', 'Cena zakupu', 'Waga', 'Wymiary', 'Kod EAN'], $b);
$pdo->prepare("UPDATE wsm_products SET image_url = 'media/x.webp', weight_g = 900 WHERE id = ?")->execute([$pid]);
$pdo->prepare("INSERT INTO wsm_shop_i18n (lang, k, v) VALUES ('pl', ?, 'Ręcznie robiony wianek.')")->execute(['product.' . $pid . '.desc']);
$b = wsm_produkt_braki($pdo, $pid, ['zdjecie', 'opis', 'waga']);
ok('photo, description et poids remplis : plus rien ne manque', $b === [], $b);

// ════════════════════════════════════════════════════════════════════════
echo "\n-- kalkulacja marży --\n";
wsm_kalk_ensure($pdo);
foreach (['wsm_surowce_kat', 'wsm_surowce', 'wsm_receptury', 'wsm_receptury_poz', 'wsm_receptury_koszty', 'wsm_koszty_szablony'] as $t)
    ok("table $t", wsm_table_exists($pdo, $t));
foreach (['wsm_receptury_poz', 'wsm_receptury_koszty', 'wsm_receptury', 'wsm_surowce', 'wsm_surowce_kat', 'wsm_koszty_szablony'] as $t) $pdo->exec("DELETE FROM $t");

[$kBaza] = wsm_kalk_kat_zapisz($pdo, 'Bazy i konstrukcje');
[$kZiel] = wsm_kalk_kat_zapisz($pdo, 'Zieleń');
[, $e] = wsm_kalk_kat_zapisz($pdo, 'zieleń');
ok('une catégorie en double est refusée (casse comprise)', $e === 'taka kategoria już jest', $e);
[$sW, $e1] = wsm_kalk_surowiec_zapisz($pdo, ['nazwa' => 'Wianek bazowy 30 cm', 'kat_id' => $kBaza, 'jednostka' => 'szt.', 'cena' => '18,00']);
[$sJ] = wsm_kalk_surowiec_zapisz($pdo, ['nazwa' => 'Jodła kaukaska', 'kat_id' => $kZiel, 'jednostka' => 'kg', 'cena' => '25']);
[$sP] = wsm_kalk_surowiec_zapisz($pdo, ['nazwa' => 'Pomarańcza suszona', 'jednostka' => 'szt.', 'cena' => '1.20']);
ok('trois matières premières', $sW > 0 && $sJ > 0 && $sP > 0 && !$e1, [$sW, $sJ, $sP, $e1]);
[, $e] = wsm_kalk_surowiec_zapisz($pdo, ['nazwa' => '', 'cena' => 'abc']);
ok('nom vide et prix illisible refusés', isset($e['nazwa'], $e['cena']), $e);
wsm_kalk_szablon_zapisz($pdo, ['nazwa' => 'Robocizna', 'sposob' => 'ilosc', 'ilosc' => '1,5', 'stawka' => '45', 'domyslny' => '1']);
wsm_kalk_szablon_zapisz($pdo, ['nazwa' => 'Opakowanie', 'sposob' => 'stala', 'ilosc' => '1', 'stawka' => '12', 'domyslny' => '1']);
wsm_kalk_szablon_zapisz($pdo, ['nazwa' => 'Prowizja', 'sposob' => 'proc', 'ilosc' => '1,9', 'stawka' => '0', 'domyslny' => '1']);
wsm_kalk_szablon_zapisz($pdo, ['nazwa' => 'Energia', 'sposob' => 'stala', 'ilosc' => '1', 'stawka' => '1,5']);
[, $e] = wsm_kalk_szablon_zapisz($pdo, ['nazwa' => 'Zła', 'sposob' => 'proc', 'ilosc' => '120']);
ok('une commission de 100 % ou plus est refusée', isset($e['ilosc']), $e);
$nowa = wsm_kalk_nowa($pdo);
ok('une nouvelle recette reprend les frais « domyślne » (pas Energia)', array_column($nowa['koszty'], 'nazwa') === ['Robocizna', 'Opakowanie', 'Prowizja'], array_column($nowa['koszty'], 'nazwa'));

// La recette : 1 base, 0,6 kg de sapin, 8 oranges, et une matière créée au passage (6 × cannelle à 0,90).
$post = ['wydajnosc' => '1', 'cel' => '45',
         's' => [(string) $sW, (string) $sJ, (string) $sP, 'nowy', ''], 'q' => ['1', '0,6', '8', '6', ''],
         'nz' => [3 => 'Cynamon laska'], 'nj' => [3 => 'szt.'], 'nc' => [3 => '0,90'], 'nk' => [3 => '0'],
         'kn' => ['Robocizna', 'Opakowanie', 'Prowizja', ''], 'ks' => ['ilosc', 'stala', 'proc', 'stala'],
         'ki' => ['1,5', '1', '1,9', '1'], 'kw' => ['45', '12', '0', '0']];
[$ok, $e, $w] = wsm_kalk_zapisz($pdo, $pid, $post, 'test');
ok('la recette s\'enregistre', $ok && !$e, $e);
ok('la cannelle est entrée dans la base', (int) $pdo->query("SELECT COUNT(*) FROM wsm_surowce WHERE nazwa = 'Cynamon laska'")->fetchColumn() === 1);
// Matières : 18 + 15 + 9,60 + 5,40 = 48 ; frais : 67,50 + 12 + 1,9 % × 299 = 5,681 → 85,181 ; total 133,181.
ok('matières premières 48,00 zł', prawie($w['surowce'], 48.0), $w['surowce']);
ok('frais 85,18 zł (commission sur le prix brut)', prawie($w['koszty'], 85.181), $w['koszty']);
ok('coût total 133,18 zł', prawie($w['razem'], 133.181), $w['razem']);
$net = 299 / 1.23;
ok('zysk = netto − coût', prawie($w['zysk'], $net - 133.181), $w['zysk']);
// Prix pour 45 % : (48 + 79,50) / ((1 − 0,45) − 0,019 × 1,23) × 1,23 = 297,8 → 298.
ok('prix conseillé pour 45 % : 298 zł', $w['sugestia'] === 298.0, $w['sugestia']);
ok('le coût devient la cena zakupu du produit', prawie((float) $pdo->query("SELECT base_cost FROM wsm_products WHERE id = " . $pdo->quote($pid))->fetchColumn(), 133.18));
$rec = wsm_kalk_receptura($pdo, $pid);
ok('la recette relue : 4 lignes, 3 frais (la ligne vide ignorée)', count($rec['poz']) === 4 && count($rec['koszty']) === 3, [count($rec['poz']), count($rec['koszty'])]);

// Un prix de matière première change : la recette et la cena zakupu suivent.
wsm_kalk_surowiec_zapisz($pdo, ['nazwa' => 'Jodła kaukaska', 'kat_id' => $kZiel, 'jednostka' => 'kg', 'cena' => '30'], $sJ);
ok('sapin à 30 zł/kg : coût +3 zł, cena zakupu recalculée', prawie((float) $pdo->query("SELECT base_cost FROM wsm_products WHERE id = " . $pdo->quote($pid))->fetchColumn(), 136.18));

// Une partie pour dix unités : matières et frais fixes divisés par 10, la commission non.
$post['wydajnosc'] = '10';
[, , $w10] = wsm_kalk_zapisz($pdo, $pid, $post, 'test');
ok('wydajność 10 : (48 + 3 + 79,50) / 10 + 5,68', prawie($w10['razem'], (51.0 + 79.5) / 10 + 0.019 * 299), $w10['razem']);

// Erreurs de saisie : rien n'est écrit.
$avant = (float) $pdo->query("SELECT base_cost FROM wsm_products WHERE id = " . $pdo->quote($pid))->fetchColumn();
[$ok, $e] = wsm_kalk_zapisz($pdo, $pid, ['wydajnosc' => '0', 'cel' => '150', 's' => [(string) $sW], 'q' => ['abc']], 'test');
ok('wydajność 0, marge 150 %, quantité illisible : refusé', !$ok && isset($e['wydajnosc'], $e['cel'], $e['q0']), $e);
ok('… et rien n\'a bougé', prawie((float) $pdo->query("SELECT base_cost FROM wsm_products WHERE id = " . $pdo->quote($pid))->fetchColumn(), $avant));
[$ok, $e] = wsm_kalk_zapisz($pdo, $pid, ['s' => ['nowy'], 'q' => ['2'], 'nz' => [''], 'nc' => ['1']], 'test');
ok('une matière « nowy » sans nom est refusée', !$ok && isset($e['nz0']), $e);

// Retirer une matière citée : elle se cache, la recette compte toujours.
ok('matière citée par une recette : cachée, pas effacée', wsm_kalk_surowiec_usun($pdo, $sP) === 'ukryty'
   && (int) $pdo->query("SELECT aktywny FROM wsm_surowce WHERE id = $sP")->fetchColumn() === 0);
ok('… elle n\'est plus proposée, mais reste lue par la recette', !isset(wsm_kalk_surowce($pdo)[$sP]) && isset(wsm_kalk_surowce($pdo, true)[$sP]));
[$sX] = wsm_kalk_surowiec_zapisz($pdo, ['nazwa' => 'Szyszki', 'cena' => '0,5']);
ok('matière jamais utilisée : effacée', wsm_kalk_surowiec_usun($pdo, $sX) === 'usuniety');
wsm_kalk_kat_usun($pdo, $kZiel);
ok('catégorie supprimée : ses matières restent, sans catégorie', (int) $pdo->query("SELECT COUNT(*) FROM wsm_surowce WHERE id = $sJ AND kat_id IS NULL")->fetchColumn() === 1);

ok('la liste « z recepturą » connaît le produit', isset(wsm_kalk_z_receptura($pdo)[$pid]));
wsm_kalk_usun($pdo, $pid);
ok('recette supprimée ; la cena zakupu garde sa dernière valeur', wsm_kalk_receptura($pdo, $pid) === null
   && (float) $pdo->query("SELECT base_cost FROM wsm_products WHERE id = " . $pdo->quote($pid))->fetchColumn() > 0);

// ── Les écrans et les droits ─────────────────────────────────────────────
echo "\n-- ekran i uprawnienia --\n";
require_once dirname(__DIR__, 2) . '/console.php';
$rail = [];
foreach (console_sections(['email' => 'x@y.pl', 'role' => 'Administrator']) as $items) $rail += $items;
ok('le rail porte « Kalkulacja marży »', ($rail['kalkulacja.php'] ?? '') === 'Kalkulacja marży');
ok('Magazyn écrit, Sprzedaż et Księgowość lisent', wsm_droit_ecran(['role' => 'Magazyn'], 'kalkulacja.php') === 'w'
   && wsm_droit_ecran(['role' => 'Sprzedaż'], 'kalkulacja.php') === 'r' && wsm_droit_ecran(['role' => 'Księgowość'], 'kalkulacja.php') === 'r');
ok('le siège peut couper la fonction', isset(wsb_siec_funkcje_katalog()['kalkulacja']) && in_array('kalkulacja.php', wsb_siec_funkcje_katalog()['kalkulacja'][2], true));

foreach (['wsm_surowce', 'wsm_surowce_kat', 'wsm_koszty_szablony'] as $t) $pdo->exec("DELETE FROM $t");
echo "\n" . ($fail === 0 ? "OK, $pass assertions\n" : "ÉCHEC, $fail sur " . ($pass + $fail) . "\n");
exit($fail === 0 ? 0 : 1);
