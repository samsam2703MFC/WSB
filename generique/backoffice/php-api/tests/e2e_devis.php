<?php
// ============================================================================
//  e2e_devis.php, les devis clients de l'espace Trooper (lot 1).
//  Base SQLite temporaire. Usage : php tests/e2e_devis.php
//  Les sections se suivent dans l'ordre des tâches et partagent leurs variables.
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$tmp = sys_get_temp_dir() . '/wsm-devis-' . getmypid();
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

echo "webshop, end-to-end devis clients (Trooper)\n\n";

$fid  = wsm_ai_firma_creer($pdo, 'Boulangerie Test', 'boulangerie@exemple.test', 'essai');
$fid2 = wsm_ai_firma_creer($pdo, 'Autre Client', 'autre@exemple.test', 'essai');
$admin    = wsm_ai_membre($pdo, $fid, 'boulangerie@exemple.test');   // le propriétaire : administrateur
$membre2  = wsm_ai_membre($pdo, $fid2, 'autre@exemple.test');
$posteId  = wsm_ai_poste_assurer($pdo, $fid, 'commercial', 'essai', 60);
wsm_ai_poste_assurer($pdo, $fid2, 'commercial', 'essai', 60);
$firma = wsm_ai_firma($pdo, $fid);
wsm_ai_membre_enregistrer($pdo, $firma, $admin, 'commercial@exemple.test', 'Camille Commercial', 'collaborateur', [$posteId], false);
$commercial = wsm_ai_membre($pdo, $fid, 'commercial@exemple.test');
ok('en-tête : le commercial utilise le poste, sans valider',
    wsm_ai_cat_peut($pdo, $firma, $commercial, 'utiliser') && !wsm_ai_cat_peut($pdo, $firma, $commercial, 'valider'));

echo "-- 1. données --\n";
$csv = "ref;nom;categorie;prix;prix_pro;tva\n"
     . "C1;Pain de campagne 1 kg;Pains;4,50;3,90;6\n"
     . "B1;Baguette tradition;Pains;1,20;1,05;6 %\n"
     . "K1;Cookie noisette;Pâtisseries;1,50;;5,5\n";
$r = wsm_ai_produits_importer_csv($pdo, $fid, $csv, 'test');
ok('import : prix pro et TVA', $r['crees'] === 3 && $r['erreurs'] === [], $r);
$pp = array_column(wsm_ai_produits($pdo, $fid), null, 'ref');
ok('prix pro en centimes', $pp['C1']['prix_pro_cents'] === 390 && $pp['B1']['prix_pro_cents'] === 105);
ok('sans prix pro : null', $pp['K1']['prix_pro_cents'] === null);
ok('TVA en points de base', $pp['B1']['tva_bp'] === 600 && $pp['K1']['tva_bp'] === 550);
$r = wsm_ai_produits_importer_csv($pdo, $fid, "ref;nom;prix;tva\nX;X;1;140\n", 'test');
ok('TVA hors bornes : erreur de ligne', $r['erreurs'][0]['ligne'] === 2);
ok('lecture de la TVA', wsm_ai_produits_tva('5.5') === 550 && wsm_ai_produits_tva('21 %') === 2100 && wsm_ai_produits_tva('0') === 0 && wsm_ai_produits_tva('') === null);
$f = wsm_ai_firma($pdo, $fid);
[$okM] = wsm_ai_firma_mentions_ecrire($pdo, $f, $admin, ['raison' => 'Fournil Mercier SRL', 'adresse' => 'Rue de Fer 12', 'cp' => '5000', 'ville' => 'Namur',
        'pays' => 'BE', 'tva' => 'BE 0123.456.789', 'iban' => 'be71096123456769', 'tel' => '081 00 00 00']);
ok('IBAN valide enregistré', $okM && wsm_ai_firma_mentions(wsm_ai_firma($pdo, $fid))['iban'] === 'BE71 0961 2345 6769');
[$okX, $msgX] = wsm_ai_firma_mentions_ecrire($pdo, $f, $admin, ['iban' => 'BE00 0000 0000 0001']);
ok('IBAN faux refusé', !$okX && $msgX === "L'IBAN n'est pas valide.");
ok('écriture partielle : le reste ne bouge pas', wsm_ai_firma_mentions(wsm_ai_firma($pdo, $fid))['ville'] === 'Namur');
ok('un commercial n\'écrit pas les mentions', !wsm_ai_firma_mentions_ecrire($pdo, $f, $commercial, ['ville' => 'Liège'])[0]);
ok('un administrateur d\'une autre entreprise non plus', !wsm_ai_firma_mentions_ecrire($pdo, $f, $membre2, ['ville' => 'Liège'])[0]);
[$okV] = wsm_ai_firma_mentions_ecrire($pdo, $f, $admin, ['iban' => '']);
ok('IBAN vide : effacé', $okV && wsm_ai_firma_mentions(wsm_ai_firma($pdo, $fid))['iban'] === '');
ok('raison sociale vide : le nom', wsm_ai_firma_mentions(wsm_ai_firma($pdo, $fid2))['raison'] === 'Autre Client' && wsm_ai_firma_mentions(wsm_ai_firma($pdo, $fid2))['email'] === 'autre@exemple.test');

echo "\n$pass ✓, $fail ✗\n";
exit($fail ? 1 : 0);
