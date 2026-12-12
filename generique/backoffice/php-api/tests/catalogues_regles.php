<?php
// ============================================================================
//  catalogues_regles.php, le moteur des pages des catalogues (fonctions pures,
//  sans base). Usage : php tests/catalogues_regles.php
// ============================================================================
declare(strict_types=1);

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

require_once dirname(__DIR__) . '/agenci_catalogues_regles.php';

echo "moteur des pages des catalogues\n\n-- tailles --\n";
ok('taille : 5 intérieures → 10', wsm_ai_cat_taille(5) === 10);
ok('taille : 12 → 16 ; 30 → 16', wsm_ai_cat_taille(12) === 16 && wsm_ai_cat_taille(30) === 16);
ok('taille : 0 → 8', wsm_ai_cat_taille(0) === 8);

// Le scénario de la maquette : 6 pains, 4 viennoiseries, 3 pâtisseries, 3 galettes (gamme Épiphanie).
$prods = [];
foreach ([['Pains', '', 6], ['Viennoiseries', '', 4], ['Pâtisseries', '', 3], ['Galettes', 'Épiphanie', 3]] as [$c, $g, $n]) {
    for ($k = 0; $k < $n; $k++) $prods[] = ['id' => count($prods) + 1, 'categorie' => $c, 'gamme' => $g];
}

echo "\n-- répartition automatique --\n";
$a = wsm_ai_cat_pages_auto($prods, ['Épiphanie']);
ok('12 pages calculées', $a['taille'] === 12, $a['taille']);
ok('autant de pages intérieures que la taille moins 4', count($a['pages']) === 8, count($a['pages']));
ok('la première page en vedette', $a['pages'][0]['layout'] === 'vedette' && $a['pages'][0]['category'] === 'Pains');
$i = array_search('presentation', array_column($a['pages'], 'layout'), true);
ok('présentation de la gamme sur une page paire', $i !== false && (($i + 3) % 2) === 0, $i + 3);
ok('la présentation porte sa gamme', $a['pages'][$i]['gamme'] === 'Épiphanie');
ok('une page libre de parité devant', $a['pages'][$i - 1]['layout'] === 'libre');
ok('la page des galettes suit, rattachée à la gamme', $a['pages'][$i + 1]['category'] === 'Galettes' && $a['pages'][$i + 1]['gamme'] === 'Épiphanie');
ok('chaque page a ses réglages par défaut', $a['pages'][0]['template'] === 'A' && $a['pages'][0]['header'] === 'titre' && $a['pages'][0]['script'] === false);
$r = wsm_ai_cat_remplir($a['pages'], $prods);
ok('aucun produit sans place', $r['restes'] === [], $r['restes']);
ok('grille : 6 au plus par page', max(array_map('count', $r['items'])) <= 6);
ok('chaque produit une seule fois', count(array_merge(...$r['items'])) === 16 && count(array_unique(array_merge(...$r['items']))) === 16);
ok('la page des galettes porte les 3 galettes', $r['items'][$i + 1] === [14, 15, 16], $r['items'][$i + 1]);
ok('la présentation seule ne porte rien', $r['items'][$i] === []);

$sans = wsm_ai_cat_pages_auto($prods, []);
ok('sans gamme cochée : ni présentation ni page libre', !in_array('presentation', array_column($sans['pages'], 'layout'), true) && !in_array('libre', array_column($sans['pages'], 'layout'), true));
ok('aucun produit : 8 pages, pas d\'erreur', wsm_ai_cat_pages_auto([], [])['taille'] === 8);

echo "\n-- trop de produits --\n";
$bigP = array_map(fn($n) => ['id' => $n, 'categorie' => 'C' . ($n % 20), 'gamme' => ''], range(1, 300));
$big = wsm_ai_cat_pages_auto($bigP, []);
ok('300 produits : 16 pages, la dernière « Notre sélection »', $big['taille'] === 16 && end($big['pages'])['layout'] === 'liste' && end($big['pages'])['category'] === null);
ok('300 produits : tout en listes', array_unique(array_column($big['pages'], 'layout')) === ['liste']);
$rb = wsm_ai_cat_remplir($big['pages'], $bigP);
ok('300 produits : les restes sont nommés, aucun perdu', count($rb['restes']) > 0 && count(array_merge(...$rb['items'])) + count($rb['restes']) === 300);
$moyen = array_map(fn($n) => ['id' => $n, 'categorie' => 'C' . ($n % 6), 'gamme' => ''], range(1, 100));
$m = wsm_ai_cat_pages_auto($moyen, []);
ok('100 produits en 6 catégories : passe en listes, tient en 16', $m['taille'] === 16 && wsm_ai_cat_remplir($m['pages'], $moyen)['restes'] === []);

echo "\n-- remplissage --\n";
$pages = [
    wsm_ai_cat_page(['layout' => 'grille', 'category' => null]),
    wsm_ai_cat_page(['layout' => 'grille', 'category' => 'Pains']),
    wsm_ai_cat_page(['layout' => 'pleine', 'category' => 'Pains', 'product' => 3]),
];
$f = wsm_ai_cat_remplir($pages, $prods);
ok('« Notre sélection » placée avant prend ce qui reste, en dernier', !in_array(1, $f['items'][0], true) && in_array(1, $f['items'][1], true));
ok('une pleine page garde son produit', $f['items'][2] === [3], $f['items'][2]);
ok('la page des pains ne prend pas le produit réservé', !in_array(3, $f['items'][1], true));
$pl = wsm_ai_cat_remplir([wsm_ai_cat_page(['layout' => 'presentation_liste', 'gamme' => 'Épiphanie'])], $prods);
ok('présentation + liste : les produits de sa gamme', $pl['items'][0] === [14, 15, 16]);
ok('une page libre ne porte rien', wsm_ai_cat_remplir([wsm_ai_cat_page(['layout' => 'libre'])], $prods)['items'][0] === []);

echo "\n-- changer de taille --\n";
try { wsm_ai_cat_redimensionner($a['pages'], 8, $prods); ok('réduire : refusé', false); }
catch (InvalidArgumentException $e) { ok('réduire : refusé en nommant la page', str_contains($e->getMessage(), 'La page '), $e->getMessage()); }
$g = wsm_ai_cat_redimensionner($a['pages'], 16, $prods);
ok('agrandir à 16 : 12 pages intérieures, vides à la fin', count($g) === 12 && $g[11] === WSM_AI_CAT_VIDE + wsm_ai_cat_page([]));
$vide = array_merge(array_slice($a['pages'], 0, 4), [wsm_ai_cat_page(['layout' => 'libre'])], array_fill(0, 3, wsm_ai_cat_page(WSM_AI_CAT_VIDE)));
ok('réduire quand la fin est vide : accepté', count(wsm_ai_cat_redimensionner($vide, 8, array_slice($prods, 0, 13))) === 4);
try { wsm_ai_cat_redimensionner($a['pages'], 9, $prods); ok('taille impaire : refusée', false); }
catch (InvalidArgumentException $e) { ok('taille impaire : refusée', true); }

echo "\n-- réglages par catégorie (étape 3) --\n";
$pr = wsm_ai_cat_pages_auto($prods, ['Épiphanie'], ['Pains' => ['layout' => 'liste', 'template' => 'B', 'header' => 'bandeau', 'script' => true]]);
ok('Pains en liste : une seule page', count(array_filter($pr['pages'], fn($p) => $p['category'] === 'Pains')) === 1 && $pr['pages'][0]['layout'] === 'liste');
ok('ses réglages sont posés sur sa page', $pr['pages'][0]['template'] === 'B' && $pr['pages'][0]['header'] === 'bandeau' && $pr['pages'][0]['script'] === true);
$pp = wsm_ai_cat_pages_auto($prods, [], ['Pains' => ['layout' => 'grille', 'pleine' => 3]]);
ok('une pleine page en tête de sa catégorie, avec son produit', $pp['pages'][0]['layout'] === 'pleine' && $pp['pages'][0]['product'] === 3 && $pp['pages'][1]['layout'] === 'grille');
$rp = wsm_ai_cat_remplir($pp['pages'], $prods);
ok('la pleine page porte son produit, la grille les 5 autres', $rp['items'][0] === [3] && count($rp['items'][1]) === 5 && $rp['restes'] === []);
$pg = wsm_ai_cat_pages_auto($prods, ['Épiphanie'], ['Galettes' => ['layout' => 'mosaique', 'desc' => true]]);
$ig = array_search('Galettes', array_column($pg['pages'], 'category'), true);
ok('les réglages valent aussi dans une gamme', $pg['pages'][$ig]['layout'] === 'mosaique' && $pg['pages'][$ig]['desc'] === true);
ok('une mise en page inconnue est ignorée', wsm_ai_cat_pages_auto($prods, [], ['Pains' => ['layout' => 'presentation']])['pages'][0]['layout'] === 'vedette');

echo "\n$pass ✓, $fail ✗\n";
exit($fail ? 1 : 0);
