<?php
// ============================================================================
//  semer.php, la base des captures des imprimés (lot 1) : une boulangerie
//  (Fournil Mercier), sa charte, la charte des catalogues, ses produits, deux
//  promotions, un catalogue « Restaurants et hôtels, hiver 2027 » (FR + NL),
//  un catalogue imprimé, et un franchisé (Wavre) de la même marque.
//
//  php semer.php DOSSIER            sème la base dans DOSSIER, écrit le JSON des ids
//  php semer.php DOSSIER --jeton E  un lien de connexion neuf pour l'adresse E
//  Les photos des produits : DOSSIER/photos/<id>.png (écrites par rendre.js).
// ============================================================================
declare(strict_types=1);
$dir = $argv[1] ?? '';
if ($dir === '' || !is_dir($dir)) { fwrite(STDERR, "usage : php semer.php DOSSIER [--jeton EMAIL]\n"); exit(2); }
@mkdir("$dir/media", 0775, true);
putenv("WSM_SQLITE_PATH=$dir/base.sqlite");
putenv('WSM_DB_ENGINE=sqlite');
putenv("WSM_MEDIA_DIR=$dir/media");
putenv("WSM_DATA_DIR=$dir");
$api = dirname(__DIR__, 2) . '/generique/backoffice/php-api';
foreach (['db', 'delivery', 'auth', 'katalog', 'shop', 'mail', 'agenci', 'funkcje'] as $f) require_once "$api/$f.php";
wsm_config_overlay(['shop_url' => 'https://trooper.test/shop', 'anthropic_api_key' => '']);
$pdo = wsm_bootstrap();
wsm_mail_transport(fn(array $m) => [true, '']);
wsm_ai_pret($pdo);
if (($argv[2] ?? '') === '--jeton') { echo wsm_ai_jeton_creer($pdo, (string) ($argv[3] ?? ''), 'connexion', '', 60); exit(0); }

$kBase = dirname(__DIR__, 2) . '/webshops/trooper-agents/katalog';
wsm_katalog_import($pdo, json_decode((string) file_get_contents("$kBase/katalog.json"), true), $kBase);
wsm_funkcja_zapisz($pdo, 'agenci', true, 'captures');
$fid = wsm_ai_firma_creer($pdo, 'Fournil Mercier', 'pdg@fournil.test', 'essai', 'Claire Mercier');
$f = wsm_ai_firma($pdo, $fid);
$m = wsm_ai_membre($pdo, $fid, 'pdg@fournil.test');
$mid = (int) $f['marque_id'];
$pdo->prepare("UPDATE wsm_ai_marques SET nom = ? WHERE id = ?")->execute(['Fournil Mercier', $mid]);
wsm_ai_poste_assurer($pdo, $fid, 'commercial', 'essai', 60);
[$charte] = wsm_ai_charte_normaliser([
    'ton' => 'Chaleureux et artisanal ; on parle du levain, des farines et des boulangers.',
    'mots_eviter' => 'industriel, pas cher, promo de folie',
    'couleurs' => [['nom' => 'Vert forêt', 'hex' => '#2F4A3A', 'usage' => 'couvertures, titres'], ['nom' => 'Ocre', 'hex' => '#C8873A', 'usage' => 'prix, rubans'],
                   ['nom' => 'Encre', 'hex' => '#23302A', 'usage' => 'textes'], ['nom' => 'Crème', 'hex' => '#F4EDE1', 'usage' => 'fonds, papier'], ['nom' => 'Abricot', 'hex' => '#E7C58E', 'usage' => 'filets']],
    'typos' => [['nom' => 'Georgia', 'usage' => 'titres'], ['nom' => 'Work Sans', 'usage' => 'textes, prix']],
]);
wsm_ai_charte_ecrire($pdo, $mid, $charte, 'captures');

// Les photos : les dessins de la maquette, déposés dans la médiathèque de la marque.
$photos = [];
foreach (glob("$dir/photos/*.png") ?: [] as $svg) {
    [$ok, $msgP, $id] = wsm_ai_media_ajouter_chemin($pdo, $f, $m, $svg, basename($svg), ['portee' => 'marque', 'type' => 'photo', 'titre' => basename($svg, '.png')]);
    if ($ok) $photos[basename($svg, '.png')] = $id; else fwrite(STDERR, "photo " . basename($svg) . " : $msgP\n");
}
$produits = [
    ['baguette', 'Baguette tradition', 'Pains', '', '1,20', 'Au levain naturel, cuite trois fois par jour.', 'Op natuurlijk zuurdesem.'],
    ['campagne', 'Pain de campagne 1 kg', 'Pains', '', '4,50', 'Farine de meule, croûte épaisse.', 'Molenmeel, dikke korst.'],
    ['mie', 'Pain de mie 500 g', 'Pains', '', '3,00', 'Moelleux, pour les toasts.', ''],
    ['cereales', 'Pain aux céréales 800 g', 'Pains', '', '3,90', 'Lin, tournesol, sésame.', 'Lijnzaad, zonnebloem, sesam.'],
    ['seigle', 'Pain de seigle 800 g', 'Pains', '', '4,10', 'Seigle et levain, mie dense.', 'Rogge en zuurdesem.'],
    ['fougasse', 'Fougasse aux olives', 'Pains', '', '3,30', 'Olives vertes et noires, huile d\'olive.', 'Groene en zwarte olijven.'],
    ['croissant', 'Croissant beurre', 'Viennoiseries', '', '1,10', 'Pur beurre AOP.', 'Pure AOP-boter.'],
    ['pac', 'Pain au chocolat', 'Viennoiseries', '', '1,20', 'Deux barres de chocolat noir.', 'Twee repen pure chocolade.'],
    ['brioche', 'Brioche tressée', 'Viennoiseries', '', '4,80', 'Beurre et œufs frais.', 'Boter en verse eieren.'],
    ['chausson', 'Chausson aux pommes', 'Viennoiseries', '', '1,40', 'Compote maison.', 'Huisgemaakte moes.'],
    ['tarte', 'Tarte aux pommes, 6 parts', 'Pâtisseries', '', '16,50', 'Pommes de Hesbaye.', 'Haspengouwse appels.'],
    ['eclair', 'Éclair au chocolat', 'Pâtisseries', '', '2,70', 'Crème pâtissière au chocolat.', 'Chocoladebanketbakkersroom.'],
    ['cookie', 'Cookie noisette', 'Pâtisseries', '', '1,50', 'Noisettes torréfiées.', 'Geroosterde hazelnoten.'],
    ['galette', 'Galette frangipane, 6 parts', 'Galettes', 'Épiphanie', '19,50', 'Pur beurre, une fève.', 'Pure boter, met boon.'],
    ['galpom', 'Galette pommes, 6 parts', 'Galettes', 'Épiphanie', '17,90', 'Pommes caramélisées.', 'Gekarameliseerde appels.'],
    ['couronne', 'Couronne briochée', 'Galettes', 'Épiphanie', '13,50', 'Fleur d\'oranger, sucre perlé.', 'Oranjebloesem, parelsuiker.'],
];
// Le tarif professionnel (devis) : trois produits en ont un ; le cookie n'en a pas, il reste non chiffré pour un client pro.
$pro = ['campagne' => '3,90', 'baguette' => '1,05', 'croissant' => '0,95'];
$csv = "ref;nom;categorie;gamme;prix;prix_pro;tva;unite;description_fr;description_nl;photo\n";
foreach ($produits as [$ref, $nom, $cat, $gam, $px, $fr, $nl]) $csv .= implode(';', [$ref, $nom, $cat, $gam, $px, $pro[$ref] ?? '', '6', 'pièce', $fr, $nl, $ref === 'cookie' ? '' : ($photos[$ref] ?? '')]) . "\n";
$imp = wsm_ai_produits_importer_csv($pdo, $fid, $csv, 'captures');
if ($imp['erreurs']) { fwrite(STDERR, json_encode($imp['erreurs'], JSON_UNESCAPED_UNICODE) . "\n"); exit(1); }
$ids = array_column(wsm_ai_produits($pdo, $fid), 'id', 'ref');
$jour = date('Y-m-d'); $fin = date('Y-m-d', strtotime('+40 days'));
[, , $bundle] = wsm_ai_promotion_ecrire($pdo, $fid, ['type' => 'bundle', 'libelle' => '3 galettes', 'prix_cents' => 4500, 'produits' => [$ids['galette'], $ids['galpom'], $ids['couronne']], 'du' => $jour, 'au' => $fin]);
[, , $remise] = wsm_ai_promotion_ecrire($pdo, $fid, ['type' => 'remise', 'libelle' => 'Pain au chocolat -10 %', 'pct' => 10, 'produits' => [$ids['pac']], 'du' => $jour, 'au' => $fin]);
wsm_ai_charte_cat_ecrire($pdo, $f, $m, [
    'couverture' => ['gabarit' => 'C', 'media_id' => $photos['campagne'] ?? null],
    'page2' => ['gabarit' => 'B', 'titre' => 'Notre maison', 'texte' => "Depuis 1987, nous pétrissons au levain naturel, avec des farines de meule de Hesbaye.\n\nChaque matin, nos boulangers livrent vos cuisines avant le premier service.", 'media_id' => $photos['baguette'] ?? null],
    'avant_derniere' => ['gabarit' => 'A', 'titre' => 'Commander', 'texte' => "La veille avant 16 h pour une livraison le lendemain dès 6 h 30.\n\nMinimum de commande : 40 € par livraison."],
    'derniere' => ['gabarit' => 'A', 'qr_url' => 'https://fournil-mercier.test/commander', 'texte' => 'Commandez en ligne, livrés le lendemain.'],
], true);
$tous = array_values($ids);
[, , $cid] = wsm_ai_catalogue_creer($pdo, $f, $m, ['titre' => 'Restaurants et hôtels, hiver 2027', 'format' => 'A4', 'source' => 'choix', 'langs' => ['fr', 'nl'],
    'produits' => $tous, 'gammes' => ['Épiphanie'], 'promotions' => [$bundle, $remise]]);
wsm_ai_catalogue_maj($pdo, $f, $m, $cid, ['categories' => ['Pains' => ['layout' => 'grille', 'template' => 'A', 'header' => 'titre', 'desc' => true, 'pleine' => $ids['fougasse']],
    'Viennoiseries' => ['layout' => 'mosaique', 'template' => 'B', 'header' => 'bandeau']]]);
[, , $cidA5] = wsm_ai_catalogue_creer($pdo, $f, $m, ['titre' => 'Fêtes de fin d\'année 2026', 'format' => 'A5', 'source' => 'choix', 'langs' => ['fr'], 'produits' => array_slice($tous, 0, 10)]);
wsm_ai_catalogue_statut($pdo, $f, $m, $cidA5, 'imprime');
$fidW = wsm_ai_firma_creer($pdo, 'Fournil Mercier Wavre', 'wavre@fournil.test', 'essai', 'Julie Lambert', 'fr', $mid);
wsm_ai_poste_assurer($pdo, $fidW, 'commercial', 'essai', 60);
// Les devis (lot 1) : les mentions de l'entreprise, les règles, un client au tarif pro et son devis.
wsm_ai_firma_mentions_ecrire($pdo, $f, $m, ['raison' => 'Fournil Mercier SRL', 'adresse' => 'Rue de Fer 12', 'cp' => '5000', 'ville' => 'Namur',
    'pays' => 'BE', 'tva' => 'BE 0123.456.789', 'iban' => 'BE71 0961 2345 6769', 'tel' => '081 00 00 00']);
wsm_ai_devis_regles_ecrire($pdo, $f, $m, ['tva_defaut' => 600, 'immediate_max_pct' => 5, 'accord_membre_id' => (int) $m['id'],
    'fidelite' => ['pct' => 3, 'des_mois' => 3], 'livraison' => ['offerte_des_cents' => 10000, 'frais_cents' => 1500]]);
[, , $gid] = wsm_ai_client_ecrire($pdo, $f, $m, ['societe' => 'Brasserie Garnier', 'contact' => 'Paul Garnier', 'email' => 'paul@garnier.test',
    'telephone' => '081 11 22 33', 'adresse' => 'Rue Fictive 8', 'code_postal' => '5000', 'ville' => 'Namur', 'tarif' => 'pro']);
[, , $did] = wsm_ai_devis_creer($pdo, $f, $m, ['client_id' => $gid, 'titre' => 'Pains et viennoiseries, livraison trois fois par semaine',
    'demande' => 'Bonjour, nous cherchons un boulanger pour notre brasserie : pain de campagne et baguettes, livrés tôt le matin.']);
wsm_ai_devis_maj($pdo, $f, $m, $did, ['ajouter' => ['produit_id' => $ids['campagne'], 'qte' => 20, 'option' => false]]);
wsm_ai_devis_maj($pdo, $f, $m, $did, ['ajouter' => ['produit_id' => $ids['baguette'], 'qte' => 40, 'option' => false],
    'recurrence' => 'livraison', 'livraisons_mois' => 13, 'livraison' => true, 'remise_pct' => 0]);
wsm_ai_devis_maj($pdo, $f, $m, $did, ['ajouter' => ['produit_id' => $ids['croissant'], 'qte' => 30, 'option' => true]]);
echo json_encode(['devis' => $did, 'catalogue' => $cid, 'catalogue_a5' => $cidA5, 'poste' => (int) wsm_ai_cat_poste($pdo, $fid)['id'], 'proprio' => 'pdg@fournil.test', 'franchise' => 'wavre@fournil.test']), "\n";
