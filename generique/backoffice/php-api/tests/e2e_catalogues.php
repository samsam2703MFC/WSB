<?php
// ============================================================================
//  e2e_catalogues.php, imprimés et catalogues de l'espace client Trooper (lot 1).
//  Base SQLite temporaire. Usage : php tests/e2e_catalogues.php
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$tmp = sys_get_temp_dir() . '/wsm-catalogues-' . getmypid();
@mkdir("$tmp/media", 0775, true);
putenv("WSM_SQLITE_PATH=$tmp/base.sqlite");
putenv('WSM_DB_ENGINE=sqlite');
putenv("WSM_MEDIA_DIR=$tmp/media");
putenv("WSM_DATA_DIR=$tmp");
register_shutdown_function(fn() => shell_exec('rm -rf ' . escapeshellarg($tmp)));

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/delivery.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/katalog.php';
require_once dirname(__DIR__) . '/shop.php';
require_once dirname(__DIR__) . '/mail.php';
require_once dirname(__DIR__) . '/agenci.php';
wsm_config_overlay(['shop_url' => 'https://trooper.test/shop', 'anthropic_api_key' => '']);
$pdo = wsm_bootstrap();
wsm_mail_transport(fn(array $m) => [true, '']);
wsm_ai_pret($pdo);

echo "webshop, end-to-end imprimés et catalogues (Trooper)\n\n";

$fid  = wsm_ai_firma_creer($pdo, 'Boulangerie Test', 'boulangerie@exemple.test', 'essai');
$fid2 = wsm_ai_firma_creer($pdo, 'Autre Client', 'autre@exemple.test', 'essai');

echo "-- 1. produits --\n";
$csv = "ref;nom;categorie;gamme;prix;unite;description_fr;description_nl\n"
     . "B1;Baguette tradition;Pains;;1,20;pièce;Au levain;\n"
     . "G1;Galette frangipane, 6 parts;Galettes;Épiphanie;19,50;pièce;;\n";
$r = wsm_ai_produits_importer_csv($pdo, $fid, $csv, 'test');
ok('import : 2 créés', $r['crees'] === 2 && $r['erreurs'] === [], $r);
$p = wsm_ai_produits($pdo, $fid);
ok('prix en centimes', $p[0]['prix_cents'] === 120 || $p[1]['prix_cents'] === 120, $p);
$id1 = (int) array_values(array_filter($p, fn($x) => $x['ref'] === 'B1'))[0]['id'];
$r2 = wsm_ai_produits_importer_csv($pdo, $fid, "ref;nom;categorie;prix\nB1;Baguette tradition;Pains;1,30\n", 'test');
ok('réimport : mis à jour par ref, même id', $r2['maj'] === 1 && (int) wsm_ai_produits($pdo, $fid)[0]['id'] === $id1, $r2);
ok('réimport : G1 absent passe inactif', $r2['retires'] === 1 && count(wsm_ai_produits($pdo, $fid)) === 1, $r2);
ok('réimport : G1 garde sa ligne (inactive)', count(wsm_ai_produits($pdo, $fid, false)) === 2);
$r3 = wsm_ai_produits_importer_csv($pdo, $fid, "ref;nom;prix\n;Sans ref;abc\n", 'test');
ok('ligne fausse : erreur nommée, rien d\'écrit', $r3['crees'] === 0 && ($r3['erreurs'][0]['ligne'] ?? 0) === 2, $r3);
$r4 = wsm_ai_produits_importer_csv($pdo, $fid, "ref,nom,prix\nN1,Nouveau,2.5\nN2,,1\n", 'test');
ok('une ligne fausse sur deux : rien d\'écrit, B1 reste actif', $r4['crees'] === 0 && count($r4['erreurs']) === 1 && count(wsm_ai_produits($pdo, $fid)) === 1, $r4);
$r5 = wsm_ai_produits_importer_csv($pdo, $fid, "Réf,Nom,Catégorie,Prix,Dispo_du\nB1,Baguette tradition,Pains,1.30,01/01/2027\n", 'test');
ok('séparateur virgule, en-têtes accentués, date JJ/MM/AAAA', $r5['erreurs'] === [] && wsm_ai_produits($pdo, $fid)[0]['dispo_du'] === '2027-01-01', $r5);
ok('fichier vide : une erreur, pas d\'exception', wsm_ai_produits_importer_csv($pdo, $fid, '', 'test')['erreurs'] !== []);
ok('autre entreprise : rien', wsm_ai_produits($pdo, $fid2) === []);
[$okP, , $promoId] = wsm_ai_promotion_ecrire($pdo, $fid, ['type' => 'remise', 'libelle' => 'Janvier', 'pct' => 10, 'produits' => [$id1], 'du' => '2027-01-01', 'au' => '2027-01-31']);
ok('promotion écrite', $okP && $promoId > 0);
ok('promotion : active le 15 janvier', count(wsm_ai_promotions($pdo, $fid, '2027-01-15')) === 1);
ok('promotion : échue en février', wsm_ai_promotions($pdo, $fid, '2027-02-15') === []);
[$okP2] = wsm_ai_promotion_ecrire($pdo, $fid, ['type' => 'bundle', 'libelle' => 'Lot', 'prix_cents' => 1000, 'produits' => [999999], 'du' => '2027-01-01', 'au' => '2027-01-31']);
ok('promotion : produit d\'une autre entreprise refusé', $okP2 === false);

echo "\n$pass ✓, $fail ✗\n";
exit($fail ? 1 : 0);
