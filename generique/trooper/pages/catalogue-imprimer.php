<?php
// Imprimer un catalogue : ?p=catalogue-imprimer&id=N&mode=imprimeur|apercu|livret[&ver=fr|nl].
// Un document à lui seul, sans l'en-tête de l'espace (comme pages/media.php) : le
// navigateur l'imprime ou l'enregistre en PDF, une page du catalogue par feuille.
//   imprimeur : feuille = format fini + 2 × 3 mm de fond perdu, traits de coupe dans le fond perdu ;
//   apercu    : feuille = format fini ;
//   livret    : A4 paysage, deux pages A5 par face, dans l'ordre d'un cahier piqué (A5 seulement).
// Droits vérifiés avant toute sortie : un catalogue d'une autre entreprise, un accès
// sans le droit d'utiliser l'assistant ou un mode inconnu répondent 404 sans corps.
defined('TROOPER') || exit;
require_once __DIR__ . '/../catalogue_atelier.php';

$f = $ctx['firma']; $m = $ctx['membre'];
$id = is_string($_GET['id'] ?? null) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;
$mode = is_string($_GET['mode'] ?? null) ? $_GET['mode'] : '';
$cat = $f && $id > 0 ? wsm_ai_catalogue($pdo, (int) $f['id'], $id) : null;
if (!$cat || !in_array($mode, ['imprimeur', 'apercu', 'livret'], true) || !wsm_ai_cat_peut($pdo, $f, $m)) {
    http_response_code(404);
    header('Cache-Control: no-store');
    header('Content-Length: 0');
    exit;
}
// Les photos se chargent en parallèle : ne pas les faire attendre derrière le verrou de session.
session_write_close();
header('Cache-Control: no-store');

$ver = tr_cat_version($cat);
$rendu = tr_cat_ctx_rendu($pdo, $f, $cat, $ver);
$titre = (string) $cat['titre'];
$tete = function (string $style) use ($rendu, $ver, $titre): void {
    echo '<!DOCTYPE html><html lang="' . e($ver) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . e($titre) . '</title>';
    $u = wsm_ds_compile() ? tr_ds('fonts.css') : '';
    if ($u !== '') echo '<link rel="stylesheet" href="' . e($u) . '">';
    echo tr_cat_polices_liens($rendu['charte']);
    $css = dirname(__DIR__) . '/catalogue.css';
    echo '<link rel="stylesheet" href="catalogue.css?v=' . (is_file($css) ? filemtime($css) : 1) . '">';
    echo '<style>' . $style . '</style></head><body>';
};

// Le livret plie deux pages A5 : un catalogue A4 n'en fait pas.
if ($mode === 'livret' && $cat['format'] !== 'A5') {
    http_response_code(400);
    $tete('body{margin:0;font:16px/1.5 system-ui,sans-serif;color:#1B1F4B;background:#F6F5F1}main{max-width:520px;margin:15vh auto;padding:0 24px}a{color:inherit}');
    echo '<main><h1 style="font-size:22px">' . e(t('Pas de livret pour ce catalogue')) . '</h1><p>' . e(t('Le livret plie deux pages A5 sur une feuille A4.'))
        . ' ' . e(t('Ce catalogue est en A4 : imprimez le PDF imprimeur ou l\'aperçu.')) . '</p><p><a href="'
        . e(tr_url('catalogue', ['id' => $id, 'e' => 6, 'ver' => $ver])) . '">' . e(t('Retour au catalogue')) . '</a></p></main></body></html>';
    exit;
}

// Les dimensions, en mm : le format fini (L × H), le fond perdu, la feuille.
[$L, $H] = $cat['format'] === 'A5' ? [148, 210] : [210, 297];
$fp = $mode === 'imprimeur' ? 3 : 0;
[$fl, $fh] = $mode === 'livret' ? [297, 210] : [$L + 2 * $fp, $H + 2 * $fp];
$pages = $cat['pages_remplies'];
$page = fn(int $n) => tr_cat_page($pages[$n - 1], $cat, $rendu);
$trait = max(0, $fp - 1);

$style = '@page { size: ' . $fl . 'mm ' . $fh . 'mm; margin: 0 }'
    . 'html, body { margin: 0; padding: 0 }'
    . 'body { background: #E4E3DE; font-family: system-ui, sans-serif; color: #1B1F4B }'
    . '.outil { position: sticky; top: 0; z-index: 2; display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; padding: 12px 20px; background: #fff; border-bottom: 1px solid #E2E0EE }'
    . '.outil b { font-size: 15px } .outil span { font-size: 13px; color: #5B5F86; flex: 1 1 240px }'
    . '.outil button { font: inherit; font-weight: 600; font-size: 14px; padding: 9px 16px; border: 0; border-radius: 10px; background: #FFC933; color: #1B1F4B; cursor: pointer }'
    . '.feuille, .face { position: relative; overflow: hidden; width: ' . $fl . 'mm; height: ' . $fh . 'mm; margin: 10mm auto; background: #fff; box-shadow: 0 2px 10px rgba(27,31,75,.15); break-after: page; page-break-after: always }'
    . '.impression > div:last-child { break-after: auto; page-break-after: auto }'
    . '.impression .pg { border-radius: 0; box-shadow: none }'
    . '.fini { position: absolute; left: ' . $fp . 'mm; top: ' . $fp . 'mm; width: ' . $L . 'mm }'
    // Le fond perdu : la même page, étirée à la taille de la feuille, sous la page au format fini.
    . '.perdu { position: absolute; left: 0; top: 0; width: ' . $L . 'mm; transform-origin: 0 0; transform: scale(' . round($fl / $L, 5) . ', ' . round($fh / $H, 5) . ') }'
    . '.coupe { position: absolute; background: #000; box-shadow: 0 0 0 .12mm #fff }'
    . '.coupe.h { height: .1mm; width: ' . $trait . 'mm } .coupe.v { width: .1mm; height: ' . $trait . 'mm }'
    . '.face { display: flex; justify-content: center; align-items: center }'
    . '.face > div { width: ' . $L . 'mm; height: ' . $H . 'mm } .face .blanc { background: #fff }'
    . '@media print { body { background: none } .outil { display: none } .feuille, .face { margin: 0; box-shadow: none } }'
    . '@media screen and (max-width: 900px) { .feuille, .face { zoom: .45 } }';

$tete($style);
$noms = ['imprimeur' => t('PDF imprimeur : fond perdu 3 mm, traits de coupe.'), 'apercu' => t('Aperçu au format fini.'),
         'livret' => t('Livret : A4 paysage, recto verso sur le bord court, puis plié et agrafé.')];
echo '<div class="outil"><b>' . e($titre) . '</b><span>' . e($noms[$mode] . ' ' . t('Dans la fenêtre d\'impression : marges « Aucune », échelle 100 %.'))
    . '</span><button type="button" onclick="window.print()">' . e(t('Imprimer ou enregistrer en PDF')) . '</button></div>';

$h = '';
if ($mode === 'livret') {
    foreach (tr_cat_imposition(count($pages)) as $face) {
        $h .= '<div class="face">';
        foreach ($face as $n) $h .= $n > 0 ? '<div>' . $page($n) . '</div>' : '<div class="blanc"></div>';
        $h .= '</div>';
    }
} else {
    foreach (array_keys($pages) as $i) {
        $html = $page($i + 1);
        $h .= '<div class="feuille">';
        if ($fp > 0) $h .= '<div class="perdu" aria-hidden="true">' . $html . '</div>';
        $h .= '<div class="fini">' . $html . '</div>';
        if ($fp > 0) {
            // Deux traits par coin, sur le prolongement des bords du format fini, dans le fond perdu,
            // à 1 mm du coin : la coupe ne les touche pas.
            foreach ([[$fp, $fp], [$fp + $L, $fp], [$fp, $fp + $H], [$fp + $L, $fp + $H]] as [$x, $y]) {
                $h .= '<i class="coupe h" style="top:' . $y . 'mm;left:' . ($x === $fp ? 0 : $x + 1) . 'mm"></i>';
                $h .= '<i class="coupe v" style="left:' . $x . 'mm;top:' . ($y === $fp ? 0 : $y + 1) . 'mm"></i>';
            }
        }
        $h .= '</div>';
    }
}
echo tr_cat_conteneur($rendu, $cat, 'impression', $h);
echo '</body></html>';
