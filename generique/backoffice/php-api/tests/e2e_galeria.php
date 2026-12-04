<?php
// ============================================================================
//  e2e_galeria.php, les photos en plus de la principale (wsm_products.galeria).
//
//  Un produit photographié trois fois, une fiche qui n'en montrait qu'une.
//  Ce qu'il tient :
//    1. un catalogue d'exemple (« galeria », écrit par ce test dans un dossier
//       temporaire) passe le contrôle et s'importe :
//       la photo principale + deux photos de galerie, ré-encodées dans media/ ;
//    2. la vitrine rend la galerie avec le produit ;
//    3. rejouer le fichier ne duplique rien, ne remplace pas une galerie déjà
//       là, et NE REMET PAS le stock d'un produit déjà vendu au chiffre du fichier ;
//    4. la médiathèque sait que les photos de galerie servent (sinon elle
//       proposerait de les effacer) ;
//    5. un fichier fautif est refusé ; la liste ne garde que nos médias.
//
//  Sur une base SQLite TEMPORAIRE, et un dossier media/ temporaire.
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$tmp = sys_get_temp_dir() . '/wsm-galeria-' . getmypid();
@mkdir("$tmp/media", 0775, true);
putenv("WSM_SQLITE_PATH=$tmp/base.sqlite");
putenv('WSM_DB_ENGINE=sqlite');
putenv("WSM_MEDIA_DIR=$tmp/media");
register_shutdown_function(fn() => shell_exec('rm -rf ' . escapeshellarg($tmp)));

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/delivery.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/katalog.php';
$pdo = wsm_bootstrap();
// Le catalogue d'exemple : une kwiaciarnia fictive, des photos unies tirées par GD.
$base = "$tmp/katalog";
@mkdir("$base/zdjecia", 0775, true);
$couleur = 0;
$photo = function (string $nom) use ($base, &$couleur): string {
    $im = imagecreatetruecolor(64, 64);
    $couleur++;
    imagefill($im, 0, 0, imagecolorallocate($im, (37 * $couleur) % 256, (91 * $couleur) % 256, (153 * $couleur) % 256));
    imagewebp($im, "$base/zdjecia/$nom.webp");
    return "zdjecia/$nom.webp";
};
$txt = fn(string $pl, string $en, string $de): array => ['pl' => ['name' => $pl], 'en' => ['name' => $en], 'de' => ['name' => $de]];
$produkt = fn(string $id, string $kat, string $nom, array $extra = []): array => [
    'id' => $id, 'kategoria' => $kat, 'rodzaj' => 'towar', 'cena' => 299, 'vat' => 0.23, 'stan' => 7,
    'jednostka' => 'szt.', 'sku' => strtoupper($id), 'zdjecie' => $photo($id), 'waga_g' => 1000,
    'teksty' => $txt("Produkt $nom", "Product $nom", "Produkt $nom")] + $extra;
$produkty = [];
foreach (range(1, 5) as $i) $produkty[] = $produkt("kw-de-0$i", 'Dekoracje', "D$i", ['aktywny' => false, 'cena' => 150, 'stan' => 12]);
$produkty[] = $produkt('kw-wi-01', 'Wianki', 'W1', ['aktywny' => false, 'cena' => 179, 'stan' => 12]);
$produkty[] = $produkt('kw-wi-04', 'Wianki', 'W4', ['galeria' => [$photo('a-2'), $photo('a-3')]]);
$produkty[] = $produkt('kw-wi-05', 'Wianki', 'W5', ['zdjecie' => $photo('b-4'), 'galeria' => [$photo('b'), $photo('b-2'), $photo('b-3')], 'zdjecia_wersja' => 2]);
$produkty[] = $produkt('kw-wi-06', 'Wianki', 'W6', ['galeria' => [$photo('c-2'), $photo('c-3')], 'zdjecia_wersja' => 2]);
$sprzedawca = ['seller.name' => 'Kwiaciarnia Testowa Sp. z o.o.', 'seller.address' => 'Wrocław, Polska', 'seller.ids' => 'NIP 123-456-78-83',
               'footer.phone' => '+48 600 700 800', 'footer.email' => 'sklep@kwiaciarnia.example'];
$k = [
    'kategorie' => [['nazwa' => 'Dekoracje', 'teksty' => ['en' => 'Decorations', 'de' => 'Dekorationen']],
                    ['nazwa' => 'Wianki', 'teksty' => ['en' => 'Wreaths', 'de' => 'Kränze']]],
    'dostawa' => [['id' => 'odbior_pracownia', 'carrier' => '', 'kind' => 'odbior', 'cena_netto' => 0, 'vat' => 0.23, 'kraje' => 'PL', 'kolejnosc' => 1,
                   'teksty' => ['pl' => ['label' => 'Odbiór w pracowni', 'note' => 'Bez opłat.'], 'en' => ['label' => 'Pickup', 'note' => 'Free.'],
                                'de' => ['label' => 'Abholung', 'note' => 'Kostenlos.']]]],
    'dostawa_tylko' => true,
    'strona_glowna' => 'https://kwiaciarnia.example/',
    'faktura' => ['seller_name' => 'Kwiaciarnia Testowa Sp. z o.o.', 'seller_nip' => '1234567883', 'seller_address' => 'Wrocław, Polska', 'place' => 'Wrocław'],
    'teksty' => ['pl' => ['brand' => 'Kwiaciarnia'] + $sprzedawca],
    'jezyki' => ['pl', 'en', 'de'],
    'produkty' => $produkty,
];
$ID = 'kw-wi-04';
$row = function () use ($pdo, $ID): array {
    $st = $pdo->prepare("SELECT image_url, galeria, stock, prix FROM wsm_products WHERE id = ?");
    $st->execute([$ID]);
    return $st->fetch() ?: [];
};

echo "webshop_mrszoko, end-to-end galeria\n\n";

// ---- 1. Import ----------------------------------------------------------------------
echo "-- katalog --\n";
ok('le fichier passe le contrôle', wsm_katalog_check($k, $base) === [], wsm_katalog_check($k, $base));
$b = wsm_katalog_import($pdo, $k, $base);
ok('import réussi', $b['ok'], $b['erreurs']);
$r = $row();
$gal = wsm_galeria_decode((string) ($r['galeria'] ?? ''));
ok('la photo principale est posée', preg_match('#^media/[a-f0-9]{24}\.webp$#', (string) ($r['image_url'] ?? '')) === 1, $r);
ok('deux photos de galerie, dans media/', count($gal) === 2 && !array_filter($gal, fn($u) => !is_file("$tmp/$u")), $gal);
ok('galerie et photo principale sont des fichiers distincts', !in_array($r['image_url'], $gal, true));
ok('prix et stock de départ suivent le fichier', (float) $r['prix'] === 299.0 && (int) $r['stock'] === 7, $r);

// ---- 2. Vitrine -----------------------------------------------------------------------
echo "\n-- vitrine --\n";
foreach (['pl', 'en', 'de'] as $l) {
    $p = wsm_shop_product($pdo, $ID, $l);
    ok("$l : la fiche porte la galerie", $p && $p['galeria'] === $gal && $p['image'] === $r['image_url'], $p['galeria'] ?? null);
}
$ligne = $pdo->query("SELECT * FROM wsm_products WHERE id = 'kw-wi-01'")->fetch();   // retiré de la vente : lu en base
$autre = $ligne ? wsm_shop_row_to_product($ligne, wsm_shop_strings($pdo, 'pl')) : null;
ok('un produit sans galerie : liste vide', $autre && $autre['galeria'] === [], $autre['galeria'] ?? null);

// ---- 3. Rejouer -----------------------------------------------------------------------
echo "\n-- rejouer --\n";
// Trois ventes passées depuis le premier import, une correction de magasin ailleurs.
$pdo->prepare("UPDATE wsm_products SET stock = 4 WHERE id = ?")->execute([$ID]);
$pdo->prepare("UPDATE wsm_products SET stock = 9 WHERE id = 'kw-wi-01'")->execute();
$nMedia = count(glob("$tmp/media/*"));
$b2 = wsm_katalog_import($pdo, $k, $base);
$r2 = $row();
ok('second import réussi', $b2['ok'], $b2['erreurs']);
ok('la galerie ne change pas (pas de doublon, pas de nouveaux fichiers)',
   $r2['galeria'] === $r['galeria'] && count(glob("$tmp/media/*")) === $nMedia, [$r2['galeria'], count(glob("$tmp/media/*")), $nMedia]);
ok('le stock vendu n\'est PAS remis à 7', (int) $r2['stock'] === 4, $r2['stock']);
ok('ni celui d\'un autre produit remis à 12', (int) $pdo->query("SELECT stock FROM wsm_products WHERE id = 'kw-wi-01'")->fetchColumn() === 9);
ok('le prix, lui, suit toujours le fichier', (float) $r2['prix'] === 299.0);
// Une galerie composée dans la console n'est pas écrasée par le fichier.
$pdo->prepare("UPDATE wsm_products SET galeria = ? WHERE id = ?")->execute([wsm_galeria_encode([$gal[1]]), $ID]);
wsm_katalog_import($pdo, $k, $base);
ok('une galerie de la console reste ce qu\'elle est', wsm_galeria_decode((string) $row()['galeria']) === [$gal[1]]);
$pdo->prepare("UPDATE wsm_products SET galeria = ? WHERE id = ?")->execute([$r['galeria'], $ID]);

// ---- 3b. « zdjecia_wersja » : remplacer les photos d'un produit déjà en ligne ----------
echo "\n-- zdjecia_wersja --\n";
// État en ligne avant la retouche : kw-wi-05 importé avec l'ancienne photo principale.
$avant = $k;
foreach ($avant['produkty'] as &$p) if ($p['id'] === 'kw-wi-05') {
    unset($p['zdjecia_wersja']);
    $p['zdjecie'] = 'zdjecia/b.webp';
    $p['galeria'] = ['zdjecia/b-2.webp', 'zdjecia/b-3.webp', 'zdjecia/b-4.webp'];
}
unset($p);
$r5 = function () use ($pdo): array {
    $st = $pdo->prepare("SELECT image_url, galeria, zdjecia_wersja FROM wsm_products WHERE id = 'kw-wi-05'");
    $st->execute();
    return $st->fetch() ?: [];
};
$pdo->exec("UPDATE wsm_products SET image_url = '', galeria = '', zdjecia_wersja = 1 WHERE id = 'kw-wi-05'");
wsm_katalog_import($pdo, $avant, $base);
$v1 = $r5();
$g1 = wsm_galeria_decode((string) $v1['galeria']);
ok('version 1 : photo + 3 en galerie', $v1['image_url'] !== '' && count($g1) === 3 && (int) $v1['zdjecia_wersja'] === 1, $v1);
$b3 = wsm_katalog_import($pdo, $k, $base);   // le fichier dit « zdjecia_wersja »: 2
$v2 = $r5();
$g2 = wsm_galeria_decode((string) $v2['galeria']);
ok('version 2 : import réussi', $b3['ok'], $b3['erreurs']);
ok('la photo principale est remplacée', $v2['image_url'] !== $v1['image_url'] && is_file("$tmp/" . $v2['image_url']), $v2);
ok('la galerie est remplacée (3 photos neuves)', count($g2) === 3 && !array_intersect($g1, $g2), $g2);
ok('les anciennes photos ont quitté media/',
   !is_file("$tmp/" . $v1['image_url']) && !array_filter($g1, fn($u) => is_file("$tmp/$u")));
ok('la version appliquée est notée', (int) $v2['zdjecia_wersja'] === 2);
$n = count(glob("$tmp/media/*"));
wsm_katalog_import($pdo, $k, $base);
ok('rejouer la même version ne touche plus à rien', $r5() == $v2 && count(glob("$tmp/media/*")) === $n);
ok('le stock et les autres produits ne bougent pas', (int) $pdo->query("SELECT stock FROM wsm_products WHERE id = 'kw-wi-01'")->fetchColumn() === 9);
$mauv = $k;
foreach ($mauv['produkty'] as &$p) if ($p['id'] === 'kw-wi-05') $p['zdjecia_wersja'] = 'dwa';
unset($p);
ok('une version qui n\'est pas un nombre est refusée', (bool) array_filter(wsm_katalog_check($mauv, $base), fn($e) => str_contains($e, 'zdjecia_wersja')));

// ---- 3c. Le site de la marque (strona_glowna), où ramène le logo ------------------------
echo "\n-- strona_glowna --\n";
$val = fn() => (string) $pdo->query("SELECT val FROM wsm_settings WHERE cle = 'strona_glowna'")->fetchColumn();
ok('le catalogue pose l\'adresse du site', $val() === 'https://kwiaciarnia.example/', $val());
require_once dirname(__DIR__) . '/settings.php';
wsm_settings_apply($pdo);
ok('… lue par la configuration de la boutique', (wsm_config()['shop']['strona_glowna'] ?? null) === 'https://kwiaciarnia.example/',
   wsm_config()['shop']['strona_glowna'] ?? null);
$pdo->exec("UPDATE wsm_settings SET val = 'https://example.org/', updated_by = 'Ewa' WHERE cle = 'strona_glowna'");
wsm_katalog_import($pdo, $k, $base);
ok('une adresse changée dans la console n\'est pas écrasée', $val() === 'https://example.org/', $val());
$pdo->exec("UPDATE wsm_settings SET val = 'https://kwiaciarnia.example/', updated_by = 'katalog' WHERE cle = 'strona_glowna'");
foreach (['javascript:alert(1)', 'http://kwiaciarnia.example/', 'kwiaciarnia.example'] as $zle) {
    $m = $k; $m['strona_glowna'] = $zle;
    ok("« $zle » refusé", (bool) array_filter(wsm_katalog_check($m, $base), fn($e) => str_contains($e, 'strona_glowna')));
}

// ---- 3d. Le vendeur : pied de page et factures (celui du catalogue, pas Szoko) ------------------
echo "\n-- sprzedawca / faktura --\n";
// Comme en ligne : une boutique « vierge » (vendeur « DO UZUPEŁNIENIA »), rien dans Integracje → Faktura.
wsm_boutique_vierge($pdo, 'Kwiaciarnia');
$pdo->exec("DELETE FROM wsm_settings WHERE cle LIKE 'invoice.%'");
wsm_katalog_import($pdo, $k, $base);
$S = wsm_shop_strings($pdo, 'pl');
ok('pied de page : le vendeur est celui du catalogue', ($S['seller.name'] ?? '') === 'Kwiaciarnia Testowa Sp. z o.o.', $S['seller.name'] ?? null);
ok('… avec son NIP', ($S['seller.ids'] ?? '') === 'NIP 123-456-78-83', $S['seller.ids'] ?? null);
ok('… et plus de « DO UZUPEŁNIENIA » (vendeur, téléphone, e-mail)',
   !array_filter(['seller.name', 'seller.address', 'seller.ids', 'footer.phone', 'footer.email'], fn($c) => str_contains($S[$c] ?? '', 'UZUPE')));
wsm_settings_apply($pdo);
$inv = wsm_config()['invoice'] ?? [];
ok('factures : NIP du catalogue, plus celui de Szoko', ($inv['seller_nip'] ?? '') === '1234567883', $inv['seller_nip'] ?? null);
ok('factures : nom, adresse, lieu', ($inv['seller_name'] ?? '') === 'Kwiaciarnia Testowa Sp. z o.o.'
   && str_contains($inv['seller_address'] ?? '', 'Wrocław') && ($inv['place'] ?? '') === 'Wrocław', $inv);
// Le fichier corrigé corrige les factures tant que la console n'y a pas touché…
$k2 = $k; $k2['faktura']['place'] = 'Wrocław-Krzyki';
wsm_katalog_import($pdo, $k2, $base);
ok('une valeur posée par le fichier suit le fichier corrigé', (string) $pdo->query("SELECT val FROM wsm_settings WHERE cle = 'invoice.place'")->fetchColumn() === 'Wrocław-Krzyki');
// … et une valeur saisie dans la console reste.
$pdo->exec("UPDATE wsm_settings SET val = 'Wrocław (pracownia)', updated_by = 'Ewa' WHERE cle = 'invoice.place'");
wsm_katalog_import($pdo, $k, $base);
ok('un réglage de facture changé dans la console reste', (string) $pdo->query("SELECT val FROM wsm_settings WHERE cle = 'invoice.place'")->fetchColumn() === 'Wrocław (pracownia)');
foreach (['5961729786' => 'cyfra kontrolna', '59617297' => 'za krótki'] as $zly => $po) {
    $m = $k; $m['faktura']['seller_nip'] = $zly;
    ok("NIP $zly refusé ($po)", (bool) array_filter(wsm_katalog_check($m, $base), fn($e) => str_contains($e, 'seller_nip')));
}
// Le contact du vendeur sur les factures et proformas : celui du pied de page, figé à l'émission.
require_once dirname(__DIR__) . '/invoice.php';
$ic = wsm_invoice_cfg();
ok('factures : téléphone et e-mail repris du pied de page', $ic['seller_phone'] === '+48 600 700 800' && $ic['seller_email'] === 'sklep@kwiaciarnia.example',
   [$ic['seller_phone'], $ic['seller_email']]);
$pdo->exec("UPDATE wsm_products SET active = 1, shop_visible = 1 WHERE id LIKE 'kw-%'");   // la boutique vierge plus haut les a retirés
[$zam, $bl] = wsm_shop_create_order($pdo, ['lang' => 'pl', 'delivery_method' => 'odbior_pracownia', 'items' => [['id' => $ID, 'qty' => 1]],
    'email' => 'klient@example.com', 'phone' => '600100200', 'consent_terms' => 1, 'client_type' => 'osoba',
    'first_name' => 'Anna', 'last_name' => 'Nowak']);
ok('une commande (odbiór w pracowni)', $zam !== null, $bl);
[$pf, $pe] = $zam ? wsm_invoice_proforma($pdo, $zam, 'test') : [null, 'pas de commande'];
ok('la proforma porte le vendeur du catalogue, téléphone et e-mail compris',
   $pf && $pf['seller_nip'] === '1234567883' && $pf['seller_phone'] === '+48 600 700 800' && $pf['seller_email'] === 'sklep@kwiaciarnia.example',
   $pf ? [$pf['seller_nip'], $pf['seller_phone'], $pf['seller_email']] : $pe);
$pdo->exec("UPDATE wsm_shop_i18n SET v = 'DO UZUPEŁNIENIA' WHERE k = 'footer.phone' AND lang = 'pl'");
ok('un « DO UZUPEŁNIENIA » n\'arrive pas sur une facture', wsm_invoice_cfg()['seller_phone'] === '');
$pdo->exec("UPDATE wsm_shop_i18n SET v = '+48 600 700 800' WHERE k = 'footer.phone' AND lang = 'pl'");
$m = $k; $m['faktura']['iban'] = 'PL00';
ok('un champ de facture inconnu est refusé', (bool) array_filter(wsm_katalog_check($m, $base), fn($e) => str_contains($e, 'nieznane pole')));

// ---- 3e. « aktywny » : seuls les trois wianki actifs restent en vente ---------------------
echo "\n-- aktywny --\n";
$pdo->exec("UPDATE wsm_products SET active = 1, shop_visible = 1 WHERE id LIKE 'kw-%'");   // comme en ligne avant
wsm_katalog_import($pdo, $k, $base);
$wVente = array_map(fn($p) => $p['id'], wsm_shop_products($pdo, 'pl'));
sort($wVente);
ok('en vente : exactement les trois couronnes', $wVente === ['kw-wi-04', 'kw-wi-05', 'kw-wi-06'], $wVente);
$rayons = array_map(fn($c) => $c['name'], wsm_shop_categories($pdo, wsm_shop_strings($pdo, 'pl')));
ok('le rayon « Dekoracje », vide, ne s\'affiche plus', $rayons === ['Wianki'], $rayons);
ok('les produits retirés restent en base (commandes, factures)', (int) $pdo->query("SELECT COUNT(*) FROM wsm_products WHERE id LIKE 'kw-de-%'")->fetchColumn() === 5);
$m = $k; $m['produkty'][0]['aktywny'] = 'nie';
ok('« aktywny » qui n\'est pas true/false est refusé', (bool) array_filter(wsm_katalog_check($m, $base), fn($e) => str_contains($e, 'aktywny')));
$m = $k; $m['produkty'][0]['aktywny'] = true;
wsm_katalog_import($pdo, $m, $base);
ok('« aktywny »: true remet en vente', in_array('kw-de-01', array_map(fn($p) => $p['id'], wsm_shop_products($pdo, 'pl')), true));
wsm_katalog_import($pdo, $k, $base);

// ---- 4. Médiathèque -------------------------------------------------------------------
echo "\n-- media --\n";
$u = wsm_media_usages($pdo);
ok('chaque photo de galerie est notée « en usage »', !array_filter($gal, fn($g) => empty($u[$g])), array_map(fn($g) => $u[$g] ?? null, $gal));

// ---- 5. Refus et nettoyage ------------------------------------------------------------
echo "\n-- refus --\n";
$mauvais = $k;
foreach ($mauvais['produkty'] as &$p) if ($p['id'] === $ID) $p['galeria'] = ['zdjecia/nie-ma.webp'];
unset($p);
ok('une photo de galerie absente est refusée', (bool) array_filter(wsm_katalog_check($mauvais, $base), fn($e) => str_contains($e, 'galeria')));
foreach ($mauvais['produkty'] as &$p) if ($p['id'] === $ID) $p['galeria'] = 'zdjecia/a-2.webp';
unset($p);
ok('une galerie qui n\'est pas une liste est refusée', (bool) array_filter(wsm_katalog_check($mauvais, $base), fn($e) => str_contains($e, 'galeria')));
foreach ($mauvais['produkty'] as &$p) if ($p['id'] === $ID) $p['galeria'] = array_fill(0, WSM_GALERIA_MAX + 1, 'zdjecia/a-2.webp');
unset($p);
ok('plus de ' . WSM_GALERIA_MAX . ' photos : refusé', (bool) array_filter(wsm_katalog_check($mauvais, $base), fn($e) => str_contains($e, 'maks')));

$a = 'media/' . str_repeat('a', 24) . '.webp';
$c = 'media/' . str_repeat('c', 24) . '.jpg';
ok('la liste ne garde que nos médias, sans doublon',
   wsm_galeria_clean([$a, $a, 'https://evil.test/x.webp', '../etc/passwd', 'media/x.webp', $c]) === [$a, $c]);
ok('JSON illisible = pas de galerie', wsm_galeria_decode('{pas du json') === [] && wsm_galeria_decode('') === []);
ok('galerie vide = colonne vide', wsm_galeria_encode([]) === '');

echo "\n$pass ok, $fail échec(s)\n";
exit($fail ? 1 : 0);
