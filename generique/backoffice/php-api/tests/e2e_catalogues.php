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

echo "\n-- 2. charte des catalogues --\n";
$proprio = wsm_ai_firma($pdo, $fid);
$membreP = wsm_ai_membre($pdo, $fid, 'boulangerie@exemple.test');
$mid = (int) $proprio['marque_id'];
$fidF = wsm_ai_firma_creer($pdo, 'Franchisé Wavre', 'wavre@exemple.test', 'essai');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id = ?")->execute([$mid, $fidF]);
$franchise = wsm_ai_firma($pdo, $fidF);
$membreF = wsm_ai_membre($pdo, $fidF, 'wavre@exemple.test');
ok('sans charte publiée : version 0, défauts', wsm_ai_charte_cat($pdo, $mid)['version'] === 0 && wsm_ai_charte_cat($pdo, $mid)['contenu']['couverture']['gabarit'] === 'A');
$contenu = [
    'couverture' => ['gabarit' => 'B', 'media_id' => null],
    'page2' => ['gabarit' => 'A', 'titre' => 'Notre maison', 'texte' => 'Depuis 1987, au levain.', 'media_id' => null],
    'avant_derniere' => ['gabarit' => 'A', 'titre' => 'Commander', 'texte' => 'La veille avant 16 h.'],
    'derniere' => ['gabarit' => 'A', 'qr_url' => 'https://boulangerie.test/commander', 'texte' => 'Commandez en ligne.'],
];
[$okF] = wsm_ai_charte_cat_ecrire($pdo, $franchise, $membreF, $contenu, true);
ok('un franchisé ne l\'écrit pas', $okF === false);
ok('un franchisé la lit', wsm_ai_charte_cat($pdo, (int) $franchise['marque_id'])['version'] === 0);
[$ok, , $v] = wsm_ai_charte_cat_ecrire($pdo, $proprio, $membreP, $contenu, true);
ok('le propriétaire publie la version 1', $ok && $v === 1 && wsm_ai_charte_cat($pdo, $mid)['version'] === 1, [$ok, $v]);
$c2 = $contenu; $c2['page2']['titre'] = 'Notre histoire';
[$okB, , $v2] = wsm_ai_charte_cat_ecrire($pdo, $proprio, $membreP, $c2, false);
ok('un brouillon : version 2, la 1 fait toujours foi', $okB && $v2 === 2 && wsm_ai_charte_cat($pdo, $mid)['contenu']['page2']['titre'] === 'Notre maison');
ok('le brouillon se relit', wsm_ai_charte_cat_brouillon($pdo, $mid)['contenu']['page2']['titre'] === 'Notre histoire');
[, , $v2b] = wsm_ai_charte_cat_ecrire($pdo, $proprio, $membreP, $c2, true);
ok('publier le brouillon garde son numéro', $v2b === 2 && wsm_ai_charte_cat($pdo, $mid)['version'] === 2);
ok('une version ancienne se relit', wsm_ai_charte_cat($pdo, $mid, 1)['contenu']['page2']['titre'] === 'Notre maison');
$long = $contenu; $long['page2']['texte'] = str_repeat('a', 600); $long['page2']['gabarit'] = 'B';
ok('texte trop long : contrôle « alerte »', in_array('alerte', array_column(wsm_ai_charte_cat_controles_pour($long), 'niveau'), true));
$long['page2']['gabarit'] = 'A';
ok('le même texte tient en gabarit A', !in_array('alerte', array_column(wsm_ai_charte_cat_controles_pour($long), 'niveau'), true));
$http = $contenu; $http['derniere']['qr_url'] = 'http://boulangerie.test/';
ok('QR en http : alerte', in_array('alerte', array_column(wsm_ai_charte_cat_controles_pour($http), 'niveau'), true));
[$okH] = wsm_ai_charte_cat_ecrire($pdo, $proprio, $membreP, $http, true);
ok('publier avec une alerte : refusé', $okH === false && wsm_ai_charte_cat($pdo, $mid)['version'] === 2);
$js = $contenu; $js['derniere']['qr_url'] = 'javascript:alert(1)';
ok('un lien qui n\'est pas une adresse web : refusé', wsm_ai_charte_cat_ecrire($pdo, $proprio, $membreP, $js, false)[0] === false);
ok('contrôles d\'une charte complète : tout ok', array_unique(array_column(wsm_ai_charte_cat_controles($pdo, $mid), 'niveau')) === ['ok']);

echo "\n$pass ✓, $fail ✗\n";
exit($fail ? 1 : 0);
