<?php
// ============================================================================
//  e2e_galeria.php — les photos en plus de la principale (wsm_products.galeria).
//
//  Ola flora, 28/11/2026 : un wianek photographié trois fois, une fiche qui
//  n'en montrait qu'une. Ce qu'il tient :
//    1. le catalogue Ola flora (« galeria ») passe le contrôle et s'importe :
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
$racine = dirname(__DIR__, 4);
$fichier = "$racine/webshops/olaflora-sklep/katalog/katalog.json";
$k = json_decode((string) file_get_contents($fichier), true);
$base = dirname($fichier);
$ID = 'of-wi-04';
$row = function () use ($pdo, $ID): array {
    $st = $pdo->prepare("SELECT image_url, galeria, stock, prix FROM wsm_products WHERE id = ?");
    $st->execute([$ID]);
    return $st->fetch() ?: [];
};

echo "webshop_mrszoko — end-to-end galeria\n\n";

// ---- 1. Import ----------------------------------------------------------------------
echo "-- katalog Ola flora --\n";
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
$autre = wsm_shop_product($pdo, 'of-wi-01', 'pl');
ok('un produit sans galerie : liste vide', $autre && $autre['galeria'] === [], $autre['galeria'] ?? null);

// ---- 3. Rejouer -----------------------------------------------------------------------
echo "\n-- rejouer --\n";
// Trois ventes passées depuis le premier import, une correction de magasin ailleurs.
$pdo->prepare("UPDATE wsm_products SET stock = 4 WHERE id = ?")->execute([$ID]);
$pdo->prepare("UPDATE wsm_products SET stock = 9 WHERE id = 'of-wi-01'")->execute();
$nMedia = count(glob("$tmp/media/*"));
$b2 = wsm_katalog_import($pdo, $k, $base);
$r2 = $row();
ok('second import réussi', $b2['ok'], $b2['erreurs']);
ok('la galerie ne change pas (pas de doublon, pas de nouveaux fichiers)',
   $r2['galeria'] === $r['galeria'] && count(glob("$tmp/media/*")) === $nMedia, [$r2['galeria'], count(glob("$tmp/media/*")), $nMedia]);
ok('le stock vendu n\'est PAS remis à 7', (int) $r2['stock'] === 4, $r2['stock']);
ok('ni celui d\'un autre produit remis à 12', (int) $pdo->query("SELECT stock FROM wsm_products WHERE id = 'of-wi-01'")->fetchColumn() === 9);
ok('le prix, lui, suit toujours le fichier', (float) $r2['prix'] === 299.0);
// Une galerie composée dans la console n'est pas écrasée par le fichier.
$pdo->prepare("UPDATE wsm_products SET galeria = ? WHERE id = ?")->execute([wsm_galeria_encode([$gal[1]]), $ID]);
wsm_katalog_import($pdo, $k, $base);
ok('une galerie de la console reste ce qu\'elle est', wsm_galeria_decode((string) $row()['galeria']) === [$gal[1]]);
$pdo->prepare("UPDATE wsm_products SET galeria = ? WHERE id = ?")->execute([$r['galeria'], $ID]);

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
foreach ($mauvais['produkty'] as &$p) if ($p['id'] === $ID) $p['galeria'] = 'zdjecia/wianek-pomarancza-2.webp';
unset($p);
ok('une galerie qui n\'est pas une liste est refusée', (bool) array_filter(wsm_katalog_check($mauvais, $base), fn($e) => str_contains($e, 'galeria')));
foreach ($mauvais['produkty'] as &$p) if ($p['id'] === $ID) $p['galeria'] = array_fill(0, WSM_GALERIA_MAX + 1, 'zdjecia/wianek-pomarancza-2.webp');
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
