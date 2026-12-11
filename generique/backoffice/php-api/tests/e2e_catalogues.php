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

echo "\n-- 3. catalogue --\n";
/** Aide de test : un catalogue lu, avec quelques champs changés. */
function wsm_ai_catalogue_avec(array $cat, array $changes): array { return array_replace($cat, $changes); }
wsm_ai_poste_assurer($pdo, $fid, 'commercial', 'essai', 60);
$f = $proprio; $m = $membreP;
$lignes = ["ref;nom;categorie;gamme;prix;description_fr"];
foreach ([['P', 'Pains', '', 6, '2,10'], ['V', 'Viennoiseries', '', 4, '1,40'], ['T', 'Pâtisseries', '', 3, '4,50'], ['G', 'Galettes', 'Épiphanie', 3, '19,50']] as [$pre, $cat, $gam, $n, $px]) {
    for ($k = 1; $k <= $n; $k++) $lignes[] = "$pre$k;$cat $k;$cat;$gam;$px;Fait maison";
}
$lignes[] = "B1;Baguette tradition;Pains;;1,20;Au levain";
$imp = wsm_ai_produits_importer_csv($pdo, $fid, implode("\n", $lignes), 'test');
ok('le scénario de la maquette est importé', $imp['erreurs'] === [] && count(wsm_ai_produits($pdo, $fid)) === 17, $imp);
$tous = wsm_ai_produits($pdo, $fid);
$ids = array_column(array_filter($tous, fn($p) => $p['ref'] !== 'B1'), 'id');
$galettes = array_values(array_column(array_filter($tous, fn($p) => $p['categorie'] === 'Galettes'), 'id'));
[, , $bundleId] = wsm_ai_promotion_ecrire($pdo, $fid, ['type' => 'bundle', 'libelle' => 'Galette et couronne', 'prix_cents' => 3500, 'produits' => [$galettes[0], $galettes[1]], 'du' => date('Y-m-d'), 'au' => date('Y-m-d', strtotime('+30 days'))]);
$pv = array_values(array_filter($tous, fn($p) => $p['ref'] === 'V1'))[0];
[, , $remiseId] = wsm_ai_promotion_ecrire($pdo, $fid, ['type' => 'remise', 'libelle' => 'Viennoiseries -10 %', 'pct' => 10, 'produits' => [$pv['id']], 'du' => date('Y-m-d'), 'au' => date('Y-m-d', strtotime('+30 days'))]);
[$ok, $msgC, $cid] = wsm_ai_catalogue_creer($pdo, $f, $m, ['titre' => 'Restaurants et hôtels, hiver 2027', 'format' => 'A4', 'source' => 'choix', 'langs' => ['fr'], 'produits' => $ids, 'gammes' => ['Épiphanie'], 'promotions' => [$bundleId, $remiseId]]);
ok('catalogue créé', $ok && $cid > 0, $msgC);
$c = wsm_ai_catalogue($pdo, $fid, $cid);
ok('12 pages, 4 de la marque aux bonnes places', count($c['pages_remplies']) === 12 && $c['pages_remplies'][0]['slot'] === 'couverture' && $c['pages_remplies'][1]['slot'] === 'page2' && $c['pages_remplies'][10]['slot'] === 'avant_derniere' && $c['pages_remplies'][11]['slot'] === 'derniere');
ok('les pages sont numérotées de 1 à 12', array_column($c['pages_remplies'], 'n') === range(1, 12));
$tousItems = array_merge(...array_column($c['pages_remplies'], 'items'));
ok('le bundle prend une case des galettes', in_array('promo', array_column($tousItems, 'type'), true));
$pageGal = array_values(array_filter($c['pages_remplies'], fn($pg) => ($pg['page']['category'] ?? null) === 'Galettes'))[0];
ok('le bundle est en tête de la page des galettes', $pageGal['items'][0]['type'] === 'promo' && $pageGal['items'][0]['prix_cents'] === 3500);
$v1 = array_values(array_filter($tousItems, fn($x) => ($x['ref'] ?? '') === 'V1'))[0];
ok('la remise barre le prix : 1,40 → 1,26, −10 %', $v1['prix_avant_cents'] === 140 && $v1['prix_cents'] === 126 && $v1['remise_pct'] === 10, $v1);
ok('16 produits placés, aucun reste', count(array_filter($tousItems, fn($x) => $x['type'] === 'produit')) === 16 && $c['restes'] === []);
ok('un autre client ne le lit pas', wsm_ai_catalogue($pdo, $fid2, $cid) === null);
ok('la liste des catalogues', count(wsm_ai_catalogues($pdo, $fid)) === 1 && wsm_ai_catalogues($pdo, $fid2) === []);
[$okR, $msg] = wsm_ai_catalogue_maj($pdo, $f, $m, $cid, ['taille' => 8]);
ok('réduire à 8 : refusé, la page nommée', !$okR && str_contains($msg, 'La page '), $msg);
[$okG] = wsm_ai_catalogue_maj($pdo, $f, $m, $cid, ['taille' => 14]);
ok('agrandir à 14 : fixé', $okG && wsm_ai_catalogue($pdo, $fid, $cid)['taille'] === 14 && wsm_ai_catalogue($pdo, $fid, $cid)['taille_fixe'] === true);
[$okA] = wsm_ai_catalogue_maj($pdo, $f, $m, $cid, ['taille' => 0, 'repartir' => true]);
ok('repasser en calculé : 12 pages', $okA && wsm_ai_catalogue($pdo, $fid, $cid)['taille'] === 12);
$pages = wsm_ai_catalogue($pdo, $fid, $cid)['reglages']['pages'];
$pages[0]['layout'] = 'liste';
[$okP] = wsm_ai_catalogue_maj($pdo, $f, $m, $cid, ['pages' => $pages]);
ok('une mise en page changée est enregistrée', $okP && wsm_ai_catalogue($pdo, $fid, $cid)['pages_remplies'][2]['page']['layout'] === 'liste');
[$okN] = wsm_ai_catalogue_maj($pdo, $f, $m, $cid, ['pages' => array_slice($pages, 0, 3)]);
ok('un plan qui n\'a pas le bon nombre de pages : refusé', !$okN);
$c = wsm_ai_catalogue($pdo, $fid, $cid);
$ctl = wsm_ai_catalogue_controles($pdo, $c);
ok('contrôles : taille ok', in_array('ok', array_column($ctl, 'niveau'), true));
ok('contrôles : produits sans photo, en question', in_array('question', array_column($ctl, 'niveau'), true));
ok('NL sans description : alerte', in_array('alerte', array_column(wsm_ai_catalogue_controles($pdo, wsm_ai_catalogue_avec($c, ['langs' => ['fr', 'nl']])), 'niveau'), true));
ok('FR seul : pas d\'alerte NL', !in_array('alerte', array_column($ctl, 'niveau'), true), $ctl);
$p1 = array_values(array_filter($tous, fn($p) => $p['ref'] === 'P1'))[0]['id'];
$trop = wsm_ai_catalogue_avec($c, ['restes' => [$p1]]);
ok('un produit sans place : alerte qui le nomme', count(array_filter(wsm_ai_catalogue_controles($pdo, $trop), fn($x) => $x['niveau'] === 'alerte' && str_contains($x['detail'], 'Pains'))) === 1);
[$okF2] = wsm_ai_catalogue_maj($pdo, $franchise, $membreF, $cid, ['titre' => 'Pirate']);
ok('une autre entreprise de la marque ne le modifie pas', !$okF2);
[$okS] = wsm_ai_catalogue_statut($pdo, $f, $m, $cid, 'imprime');
$vPub = wsm_ai_charte_cat($pdo, $mid)['version'];
ok('imprimé : la version de la charte est figée', $okS && wsm_ai_catalogue($pdo, $fid, $cid)['charte_version'] === $vPub && $vPub > 0);
[$okI] = wsm_ai_catalogue_maj($pdo, $f, $m, $cid, ['titre' => 'Encore']);
ok('imprimé : il ne se modifie plus', !$okI);
ok('statut inconnu : refusé', !wsm_ai_catalogue_statut($pdo, $f, $m, $cid, 'publie')[0]);
[$okD, , $cid2] = wsm_ai_catalogue_creer($pdo, $f, $m, ['titre' => 'Printemps 2027', 'depuis' => $cid]);
ok('partir d\'un catalogue en place : ses pages et ses produits', $okD && wsm_ai_catalogue($pdo, $fid, $cid2)['reglages']['pages'] === wsm_ai_catalogue($pdo, $fid, $cid)['reglages']['pages'] && wsm_ai_catalogue($pdo, $fid, $cid2)['statut'] === 'brouillon');
[$okCat] = wsm_ai_catalogue_maj($pdo, $f, $m, $cid2, ['categories' => ['Pains' => ['layout' => 'liste', 'template' => 'C', 'pleine' => $p1]]]);
$c2 = wsm_ai_catalogue($pdo, $fid, $cid2);
ok('étape 3 : les réglages d\'une catégorie répartissent les pages', $okCat && $c2['reglages']['categories']['Pains']['layout'] === 'liste'
   && count(array_filter($c2['pages_remplies'], fn($pg) => ($pg['page']['category'] ?? '') === 'Pains' && $pg['page']['layout'] === 'liste' && $pg['page']['template'] === 'C')) === 1);
ok('étape 3 : la pleine page porte le produit choisi', count(array_filter($c2['pages_remplies'], fn($pg) => ($pg['page']['layout'] ?? '') === 'pleine' && $pg['items'][0]['id'] === $p1)) === 1);
ok('étape 3 : une catégorie inconnue est ignorée', wsm_ai_catalogue_maj($pdo, $f, $m, $cid2, ['categories' => ['Inconnue' => ['layout' => 'liste']]])[0] && !isset(wsm_ai_catalogue($pdo, $fid, $cid2)['reglages']['categories']['Inconnue']));
ok('sans titre : refusé', !wsm_ai_catalogue_creer($pdo, $f, $m, ['titre' => ' ', 'format' => 'A4'])[0]);
ok('format inconnu : refusé', !wsm_ai_catalogue_creer($pdo, $f, $m, ['titre' => 'X', 'format' => 'A3'])[0]);
ok('un produit d\'une autre entreprise est ignoré', ($x = wsm_ai_catalogue_creer($pdo, $f, $m, ['titre' => 'X', 'format' => 'A5', 'produits' => [999999]]))[0] && wsm_ai_catalogue($pdo, $fid, $x[2])['reglages']['produits'] === []);

echo "\n-- 4. rendu --\n";
require_once dirname(__DIR__, 3) . '/trooper/catalogue_rendu.php';
$c = wsm_ai_catalogue($pdo, $fid, $cid2);
$ctxRendu = tr_cat_contexte($pdo, $proprio, $c, 'fr', fn(int $id) => '?p=media&id=' . $id);
$pg3 = $c['pages_remplies'][2];
$html = tr_cat_page($pg3, $c, $ctxRendu);
ok('rendu : la page 3 montre les noms et les prix', str_contains($html, 'Pains 1') && str_contains($html, '2,10'), mb_substr(strip_tags($html), 0, 200));
ok('rendu : variables de la charte', str_contains(tr_cat_variables(['couleurs' => [['hex' => '#2F4A3A'], ['hex' => '#C8873A']]]), '--v:#2F4A3A'));
ok('rendu : charte vide, pas d\'erreur, les couleurs des jetons de l\'espace', str_contains(tr_cat_variables(['couleurs' => [], 'typos' => []]), '#1B1F4B') && str_contains(tr_cat_variables([]), 'Baloo 2'));
ok('rendu : la plus claire en fond, la plus foncée en encre', str_contains($v = tr_cat_variables(['couleurs' => [['hex' => '#2F4A3A'], ['hex' => '#C8873A'], ['hex' => '#F4EDE1'], ['hex' => '#111111']]]), '--cr:#F4EDE1') && str_contains($v, '--en:#111111'));
ok('rendu : une couleur ou une police fausse n\'entre pas dans le style', !str_contains(tr_cat_variables(['couleurs' => [['hex' => 'red;}body{x']], 'typos' => [['nom' => 'X";} body {']]]), 'body'));
ok('rendu : polices de la charte', str_contains(tr_cat_variables(['typos' => [['nom' => 'Georgia'], ['nom' => 'Lora']]]), "--f-titre:'Georgia'"));
ok('QR : un SVG', str_starts_with(tr_cat_qr('https://exemple.test/'), '<svg'));
$refs = json_decode((string) file_get_contents(__DIR__ . '/qr_reference.json'), true);
foreach ($refs as $ref) {
    $mat = wsm_qr_matrice($ref['url'], $ref['mask']);
    $rows = array_map(fn($r) => implode('', array_map(fn($b) => $b ? '1' : '0', $r)), $mat);
    ok('QR : version ' . $ref['version'] . ', masque ' . $ref['mask'] . ', identique à la référence', $rows === $ref['rows']);
    $auto = wsm_qr_matrice($ref['url']);
    ok('QR : version ' . $ref['version'] . ', le masque choisi est celui de la référence (' . $ref['auto_mask'] . ')', array_map(fn($r) => implode('', array_map(fn($b) => $b ? '1' : '0', $r)), $auto) === array_map(fn($r) => implode('', array_map(fn($b) => $b ? '1' : '0', $r)), wsm_qr_matrice($ref['url'], $ref['auto_mask'])));
}
ok('QR : un lien trop long n\'a pas de QR, sans erreur', wsm_qr_matrice(str_repeat('a', 200)) === null && tr_cat_qr(str_repeat('a', 200)) === '');
ok('prix : 1,20 €', wsm_ai_prix_txt(120, 'fr') === "1,20\u{00A0}€" && wsm_ai_prix_txt(1950, 'nl') === "€\u{00A0}19,50");
$tout = '';
foreach ($c['pages_remplies'] as $pg) $tout .= tr_cat_page($pg, $c, $ctxRendu);
ok('toutes les pages se rendent', substr_count($tout, 'class="pg ') === 12);
ok('aucun tiret cadratin dans le rendu', !str_contains($tout, "\u{2014}"));
ok('le QR de la dernière page est dessiné', str_contains(tr_cat_page(end($c['pages_remplies']), $c, $ctxRendu), '<svg class="qr-svg"'));
ok('le texte de la page 2 vient de la charte des catalogues', str_contains(tr_cat_page($c['pages_remplies'][1], $c, $ctxRendu), 'Depuis 1987, au levain.'));
$pres = array_values(array_filter($c['pages_remplies'], fn($pg) => ($pg['page']['layout'] ?? '') === 'presentation'))[0];
ok('la présentation montre sa gamme', str_contains(tr_cat_page($pres, $c, $ctxRendu), 'Épiphanie'));
$nl = tr_cat_contexte($pdo, $proprio, $c, 'nl', fn(int $id) => '');
$gal = array_values(array_filter($c['pages_remplies'], fn($pg) => ($pg['page']['category'] ?? '') === 'Galettes'))[0];
$gal['page']['desc'] = true;
ok('en néerlandais : jamais la description française', !str_contains(tr_cat_page($gal, $c, $nl), 'Fait maison') && str_contains(tr_cat_page($gal, $c, $ctxRendu), 'Fait maison'));
$xss = $c; $xss['titre'] = '<script>alert(1)</script>';
ok('le titre est échappé', !str_contains(tr_cat_page($c['pages_remplies'][0], $xss, $ctxRendu), '<script>'));

echo "\n-- 5. écrans --\n";
require_once dirname(__DIR__) . '/funkcje.php';
$kBase = dirname(__DIR__, 4) . '/webshops/trooper-agents/katalog';
wsm_katalog_import($pdo, json_decode((string) file_get_contents("$kBase/katalog.json"), true), $kBase);
wsm_funkcja_zapisz($pdo, 'agenci', true, 'e2e');
$srv = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr((string) stream_socket_get_name($srv, false), ':'), 1);
fclose($srv);
$journalSrv = "$tmp/serveur.log";
$env = 'WSM_DB_ENGINE=sqlite WSM_SQLITE_PATH=' . escapeshellarg("$tmp/base.sqlite") . ' WSM_DATA_DIR=' . escapeshellarg($tmp)
     . ' WSM_MEDIA_DIR=' . escapeshellarg("$tmp/media") . ' WSM_DESIGN_SYSTEM=trooper-agents';
$pidSrv = (int) trim((string) shell_exec("$env " . escapeshellarg(PHP_BINARY) . " -d display_errors=0 -d log_errors=1 -S 127.0.0.1:$port -t " . escapeshellarg(dirname(__DIR__, 3))
     . ' > ' . escapeshellarg($journalSrv) . ' 2>&1 & echo $!'));
register_shutdown_function(function () use ($pidSrv) { if ($pidSrv > 0) @exec("kill $pidSrv 2>/dev/null"); });
$jarre = "$tmp/cookies.txt";
$http = function (string $q, array|string|null $post = null) use ($port, $jarre): array {
    $ch = curl_init("http://127.0.0.1:$port/trooper/" . $q);
    $h = [];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEFILE => $jarre, CURLOPT_COOKIEJAR => $jarre,
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$h) { if (str_contains($l, ':')) { [$k, $v] = explode(':', $l, 2); $h[strtolower(trim($k))] = trim($v); } return strlen($l); }]);
    if ($post !== null) curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post]);
    $b = curl_exec($ch);
    $r = ['code' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'h' => $h, 'body' => (string) $b];
    curl_close($ch);
    return $r;
};
$csrf = fn(string $html) => preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $x) ? $x[1] : '';
for ($i = 0; $i < 50 && $http('?p=connexion')['code'] === 0; $i++) usleep(100000);
$ouvrirSession = function (string $email) use ($pdo, $http, $csrf, $jarre) {
    @unlink($jarre);
    $j = wsm_ai_jeton_creer($pdo, $email, 'connexion', '', 30);
    return $http('?p=lien', ['_csrf' => $csrf($http('?p=lien&j=' . $j)['body']), 'j' => $j]);
};
$propre = fn(string $b) => !str_contains($b, "\u{2014}") && !str_contains($b, 'Warning') && !str_contains($b, 'Fatal error');
$sc = $ouvrirSession('boulangerie@exemple.test');
ok('écrans : le propriétaire ouvre sa session', $sc['code'] === 303 && !str_contains($sc['h']['location'] ?? '', 'connexion'), [$sc['code'], substr((string) @file_get_contents($journalSrv), 0, 300)]);
$l = $http('?p=catalogues');
ok('la liste des imprimés : 200, ses catalogues', $l['code'] === 200 && str_contains($l['body'], 'Printemps 2027') && $propre($l['body']), [$l['code'], mb_substr(strip_tags($l['body']), 0, 300)]);
ok('la liste charge catalogue.css', str_contains($l['body'], 'catalogue.css?v='));
for ($e = 1; $e <= 6; $e++) {
    $r = $http("?p=catalogue&id=$cid2&e=$e");
    ok("étape $e : 200, « Étape $e sur 6 », une seule action principale, sans tiret cadratin", $r['code'] === 200 && str_contains($r['body'], "Étape $e sur 6") && substr_count($r['body'], 'btn primaire') === 1 && $propre($r['body']),
       [$r['code'], substr_count($r['body'], 'btn primaire'), mb_substr(strip_tags($r['body']), 0, 200)]);
}
$r = $http("?p=catalogue&id=$cid2&e=5");
ok('étape 5 : les pages rendues et les contrôles', substr_count($r['body'], 'class="pg ') >= 12 && str_contains($r['body'], 'class="checks"'));
$r = $http("?p=catalogue&id=$cid2&e=6");
ok('étape 6 : les trois sorties d\'impression', str_contains($r['body'], 'mode=imprimeur') && str_contains($r['body'], 'mode=apercu') && str_contains($r['body'], 'Livret A4 plié'));
$r = $http("?p=catalogue&id=$cid2&page=3");
ok('une page : 200, une seule action principale', $r['code'] === 200 && substr_count($r['body'], 'btn primaire') === 1 && $propre($r['body']), [$r['code'], mb_substr(strip_tags($r['body']), 0, 200)]);
$r = $http('?p=catalogue-charte');
ok('la charte appliquée : 200, le texte de la page 2', $r['code'] === 200 && str_contains($r['body'], 'Depuis 1987, au levain.') && $propre($r['body']), [$r['code'], mb_substr(strip_tags($r['body']), 0, 200)]);
$r = $http('?p=produits');
ok('les produits : 200, la liste', $r['code'] === 200 && str_contains($r['body'], 'Baguette tradition') && $propre($r['body']), [$r['code'], mb_substr(strip_tags($r['body']), 0, 200)]);
ok('le menu Administration mène aux produits', str_contains($r['body'], '?p=produits"'));
$pid = (int) wsm_ai_cat_poste($pdo, $fid)['id'];
$r = $http("?p=agent&id=$pid");
ok('l\'assistant commercial : les onglets, « Imprimés et catalogues » mène aux catalogues', $r['code'] === 200 && str_contains($r['body'], 'ac-onglets') && str_contains($r['body'], '?p=catalogues"'), [$r['code']]);

$f1 = $http('?p=catalogue&e=1');
$cr = $http('?p=catalogue&e=1', http_build_query(['_csrf' => $csrf($f1['body']), 'titre' => 'Créé à l\'écran', 'format' => 'A5', 'source' => 'choix', 'langs' => ['fr']]));
ok('étape 1 : créer un catalogue mène à l\'étape 2', $f1['code'] === 200 && $cr['code'] === 303 && str_contains($cr['h']['location'] ?? '', 'e=2'), [$cr['code'], $cr['h']['location'] ?? '']);
$f3 = $http("?p=catalogue&id=$cid2&e=3&cat=Pains");
$s3 = $http("?p=catalogue&id=$cid2&e=3&cat=Pains", http_build_query(['_csrf' => $csrf($f3['body']), 'categorie' => 'Pains', 'layout' => 'liste', 'template' => 'B', 'header' => 'titre', 'desc' => '1']));
ok('étape 3 : enregistrée, vers l\'étape 4', $s3['code'] === 303 && str_contains($s3['h']['location'] ?? '', 'e=4'), [$s3['code'], $s3['h']['location'] ?? '']);
$p3 = $http("?p=catalogue&id=$cid2&page=3");
ok('étape 3 : la page 3 montre la mise en page choisie', preg_match('/<option value="liste" selected>/', $p3['body']) === 1);
$sp = $http("?p=catalogue&id=$cid2&page=3", http_build_query(['_csrf' => $csrf($p3['body']), 'layout' => 'grille', 'template' => 'A', 'header' => 'titre']));
ok('une page : enregistrée, la mise en page changée', $sp['code'] === 303 && wsm_ai_catalogue($pdo, $fid, $cid2)['pages_remplies'][2]['page']['layout'] === 'grille', [$sp['code']]);
$f6 = $http("?p=catalogue&id=$cid2&e=6");
$st = $http("?p=catalogue&id=$cid2&e=6", http_build_query(['_csrf' => $csrf($f6['body']), 'statut' => 'pret']));
ok('étape 6 : l\'état « PDF prêt »', $st['code'] === 303 && wsm_ai_catalogue($pdo, $fid, $cid2)['statut'] === 'pret');
$fp = $http('?p=produits');
$csvF = "$tmp/produits.csv";
file_put_contents($csvF, implode("\n", $lignes) . "\nN9;Pain nouveau;Pains;;2,40;Nouveau\n");
$ip = $http('?p=produits', ['_csrf' => $csrf($fp['body']), 'csv' => new CURLFile($csvF, 'text/csv', 'produits.csv')]);
ok('les produits : un CSV importé', $ip['code'] === 303 && count(wsm_ai_produits($pdo, $fid)) === 18, [$ip['code'], count(wsm_ai_produits($pdo, $fid))]);

$ouvrirSession('autre@exemple.test');
foreach (["?p=catalogue&id=$cid2&e=1", "?p=catalogue&id=$cid2&e=5", "?p=catalogue&id=$cid2&page=3"] as $q) {
    $r = $http($q);
    ok('une autre entreprise : 404 ou redirection (' . $q . ')', in_array($r['code'], [302, 303, 404], true) && !str_contains($r['body'], 'Printemps 2027'), [$r['code']]);
}
ok('une autre entreprise : la liste ne le montre pas', !str_contains($http('?p=catalogues')['body'], 'Printemps 2027'));


echo "\n6. impression\n";
ok('imposition 8 pages', tr_cat_imposition(8) === [[8, 1], [2, 7], [6, 3], [4, 5]], tr_cat_imposition(8));
ok('imposition 12 : 6 faces, chaque page une fois', count(tr_cat_imposition(12)) === 6 && count(array_unique(array_merge(...tr_cat_imposition(12)))) === 12);
$i10 = tr_cat_imposition(10);
ok('imposition 10 : 3 feuilles, 2 faces blanches avant la dernière page', count($i10) === 6 && $i10[0] === [10, 1] && count(array_keys(array_merge(...$i10), 0, true)) === 2 && count(array_unique(array_filter(array_merge(...$i10)))) === 10, $i10);
$imp = $http("?p=catalogue-imprimer&id=$cid2&mode=imprimeur");
ok('une autre entreprise : l\'impression répond 404 sans corps', $imp['code'] === 404 && trim($imp['body']) === '', [$imp['code'], strlen($imp['body'])]);
$ouvrirSession('boulangerie@exemple.test');
$cA4 = wsm_ai_catalogue($pdo, $fid, $cid2);
$imp = $http("?p=catalogue-imprimer&id=$cid2&mode=imprimeur");
ok('PDF imprimeur A4 : feuille de 216 × 303 mm, une page par feuille', $imp['code'] === 200 && str_contains($imp['body'], 'size: 216mm 303mm') && substr_count($imp['body'], 'class="feuille') === $cA4['taille'] && $propre($imp['body']), [$imp['code'], substr_count($imp['body'], 'class="feuille'), $cA4['taille']]);
ok('PDF imprimeur : traits de coupe et fond perdu', substr_count($imp['body'], 'class="coupe') === 8 * $cA4['taille'] && str_contains($imp['body'], 'class="perdu"'));
ok('PDF imprimeur : le bouton imprime, sans l\'en-tête de l\'espace', str_contains($imp['body'], 'window.print()') && !str_contains($imp['body'], 'ac-onglets') && !str_contains($imp['body'], 'trooper.css'));
$ap = $http("?p=catalogue-imprimer&id=$cid2&mode=apercu");
ok('aperçu A4 : format fini, sans fond perdu', $ap['code'] === 200 && str_contains($ap['body'], 'size: 210mm 297mm') && !str_contains($ap['body'], 'class="coupe') && $propre($ap['body']), [$ap['code']]);
$lv = $http("?p=catalogue-imprimer&id=$cid2&mode=livret");
ok('livret d\'un catalogue A4 : refusé', $lv['code'] === 400 && str_contains($lv['body'], 'Le livret plie deux pages A5 sur une feuille A4.') && !str_contains($lv['body'], 'class="face'), [$lv['code']]);
[, , $cid5] = wsm_ai_catalogue_creer($pdo, $f, $m, ['titre' => 'Livret de fêtes', 'format' => 'A5', 'source' => 'choix', 'langs' => ['fr'], 'produits' => array_map(fn($p) => (int) $p['id'], wsm_ai_produits($pdo, $fid))]);
$c5 = wsm_ai_catalogue($pdo, $fid, $cid5);
$lv = $http("?p=catalogue-imprimer&id=$cid5&mode=livret");
ok('livret A5 : A4 paysage, deux pages par face', $lv['code'] === 200 && str_contains($lv['body'], 'size: 297mm 210mm') && substr_count($lv['body'], 'class="face"') === intdiv($c5['taille'] + 3, 4) * 2 && $propre($lv['body']), [$lv['code'], substr_count($lv['body'], 'class="face"'), $c5['taille']]);
$i5 = $http("?p=catalogue-imprimer&id=$cid5&mode=imprimeur");
ok('PDF imprimeur A5 : feuille de 154 × 216 mm', $i5['code'] === 200 && str_contains($i5['body'], 'size: 154mm 216mm'));
ok('un mode inconnu : 404', $http("?p=catalogue-imprimer&id=$cid5&mode=x")['code'] === 404);


echo "\n7. revue finale\n";
$vide = tr_cat_variables([]);
ok('charte sans couleur : des couleurs réelles, même sans trooper.css (impression)', str_contains($vide, '#1B1F4B') && !preg_match('/var\(--t-[a-z]+\)/', $vide), $vide);
ok('polices : une feuille de Google Fonts est chargée', str_contains(tr_cat_polices_liens(['typos' => [['nom' => 'Lora', 'source' => 'https://fonts.googleapis.com/css2?family=Lora']]]), 'fonts.googleapis.com/css2?family=Lora'));
ok('polices : une feuille d\'un autre hôte n\'est jamais chargée', tr_cat_polices_liens(['typos' => [['nom' => 'X', 'source' => 'https://espion.example/x.css'], ['nom' => 'Y', 'source' => 'https://fonts.google.com/specimen/Lora']]]) === '');

$cp = mb_convert_encoding("ref;nom;catégorie;prix;stock\nP1;Pâtisserie crème;Pâtisseries;2,50;12\n", 'Windows-1252', 'UTF-8');
$rc = wsm_ai_produits_importer_csv($pdo, $fid2, $cp, 'test');
$pc = wsm_ai_produits($pdo, $fid2);
ok('CSV d\'Excel (Windows-1252) : les accents et la colonne catégorie sont lus', $rc['crees'] === 1 && ($pc[0]['nom'] ?? '') === 'Pâtisserie crème' && ($pc[0]['categorie'] ?? '') === 'Pâtisseries', [$rc, $pc[0] ?? null]);
ok('CSV : une colonne inconnue est signalée, pas ignorée en silence', ($rc['ignorees'] ?? null) === ['stock'], $rc['ignorees'] ?? null);

$epi = array_values(array_filter(wsm_ai_produits($pdo, $fid), fn($p) => $p['gamme'] === 'Épiphanie'));
[, , $cg] = wsm_ai_catalogue_creer($pdo, $f, $m, ['titre' => 'Galettes choisies', 'format' => 'A5', 'source' => 'gamme', 'langs' => ['fr'], 'gammes' => ['Épiphanie']]);
ok('source gamme : la création prend les produits de la gamme', count(wsm_ai_catalogue($pdo, $fid, $cg)['reglages']['produits']) === count($epi) && count($epi) >= 2, count($epi));
wsm_ai_catalogue_maj($pdo, $f, $m, $cg, ['produits' => [$epi[0]['id']]]);
wsm_ai_catalogue_maj($pdo, $f, $m, $cg, ['categories' => [$epi[0]['categorie'] => ['layout' => 'liste']]]);
wsm_ai_catalogue_maj($pdo, $f, $m, $cg, ['titre' => 'Galettes choisies', 'source' => 'gamme', 'gammes' => ['Épiphanie']]);
ok('source gamme : le choix de l\'étape 2 tient après les étapes 1 et 3', wsm_ai_catalogue($pdo, $fid, $cg)['reglages']['produits'] === [$epi[0]['id']], wsm_ai_catalogue($pdo, $fid, $cg)['reglages']['produits']);
$cm = wsm_ai_catalogue($pdo, $fid, $cg);
$pm = $cm['reglages']['pages']; $pm[0]['text'] = 'Mon conseil du boulanger';
wsm_ai_catalogue_maj($pdo, $f, $m, $cg, ['pages' => $pm]);
wsm_ai_catalogue_maj($pdo, $f, $m, $cg, ['categories' => $cm['reglages']['categories']]);
ok('étape 3 enregistrée sans changement : une page réglée à la main est gardée', (wsm_ai_catalogue($pdo, $fid, $cg)['reglages']['pages'][0]['text'] ?? null) === 'Mon conseil du boulanger');

[, , $cb] = wsm_ai_catalogue_creer($pdo, $f, $m, ['titre' => 'Lot orphelin', 'format' => 'A4', 'source' => 'choix', 'langs' => ['fr'], 'produits' => array_map(fn($p) => (int) $p['id'], wsm_ai_produits($pdo, $fid)), 'promotions' => [$bundleId]]);
$pb = wsm_ai_catalogue($pdo, $fid, $cb)['reglages']['pages'];
$pb = array_map(fn($pg) => array_replace($pg, ['category' => null, 'gamme' => null, 'layout' => 'liste']), $pb);
wsm_ai_catalogue_maj($pdo, $f, $m, $cb, ['pages' => $pb]);
$lotPlace = false;
foreach (wsm_ai_catalogue($pdo, $fid, $cb)['pages_remplies'] as $pg) foreach ($pg['items'] as $it) if (($it['type'] ?? '') === 'promo' && $it['id'] === $bundleId) $lotPlace = true;
ok('un lot sans page de sa catégorie : placé avec ses produits', $lotPlace);
wsm_ai_catalogue_maj($pdo, $f, $m, $cb, ['pages' => array_map(fn($pg) => array_replace($pg, ['layout' => 'libre']), $pb)]);
$ctlB = wsm_ai_catalogue_controles($pdo, wsm_ai_catalogue($pdo, $fid, $cb));
ok('un lot sans aucune place : un contrôle « alerte » le nomme', (bool) array_filter($ctlB, fn($c) => $c['niveau'] === 'alerte' && str_contains($c['detail'], 'Galette et couronne')), array_column($ctlB, 'titre'));

$cl = wsm_ai_catalogue($pdo, $fid, $cid2);
$pgSel = ['n' => 3, 'sorte' => 'interieure', 'page' => wsm_ai_cat_page(['layout' => 'liste', 'category' => null]), 'items' => []];
wsm_ai_langue('fr');
$hNl = tr_cat_page($pgSel, $cl, tr_cat_contexte($pdo, $f, $cl, 'nl', fn($i) => ''));
ok('version NL, interface en français : les mots de la page sont en néerlandais', str_contains($hNl, tr_cat_e(wsm_ai_dico('nl')['Notre sélection'])) && !str_contains($hNl, 'Notre sélection') && !str_contains($hNl, 'Tout le catalogue'));
wsm_ai_langue('pl');
$hFr = tr_cat_page($pgSel, $cl, tr_cat_contexte($pdo, $f, $cl, 'fr', fn($i) => ''));
ok('version FR, interface en polonais : la page reste en français', str_contains($hFr, 'Notre sélection') && wsm_ai_langue() === 'pl');
wsm_ai_langue('fr');

$pngF = sys_get_temp_dir() . '/charte-' . getmypid() . '.png';
$imG = imagecreatetruecolor(40, 30); imagepng($imG, $pngF);
[$okMc, $msgMc, $mClient] = wsm_ai_media_ajouter_chemin($pdo, $proprio, $membreP, $pngF, 'privee.png', ['portee' => 'client', 'type' => 'photo', 'titre' => 'Privée']);
imagepng($imG, $pngF);
[$okMm, $msgMm, $mMarque] = wsm_ai_media_ajouter_chemin($pdo, $proprio, $membreP, $pngF, 'marque.png', ['portee' => 'marque', 'type' => 'photo', 'titre' => 'De la marque']);
@unlink($pngF);
$cImg = $contenu; $cImg['couverture'] = ['gabarit' => 'C', 'media_id' => $mClient];
[$okImg, $msgImg] = wsm_ai_charte_cat_ecrire($pdo, $proprio, $membreP, $cImg, false);
ok('charte : une image privée du propriétaire est refusée (les franchisés ne la voient pas)', $okMc && $mClient > 0 && !$okImg, [$msgMc, $msgImg]);
$cImg['couverture']['media_id'] = $mMarque;
ok('charte : une image de portée « Marque » est acceptée', $okMm && wsm_ai_charte_cat_ecrire($pdo, $proprio, $membreP, $cImg, false)[0], $msgMm);

echo "\n$pass ✓, $fail ✗\n";
exit($fail ? 1 : 0);
