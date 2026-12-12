<?php
// Imprimer un devis : ?p=devis-imprimer&id=N.
// Un document à lui seul, sans l'en-tête de l'espace (comme catalogue-imprimer) : le navigateur
// l'imprime ou l'enregistre en PDF, en A4, dans la charte du client.
// Droits vérifiés avant toute sortie : un devis d'une autre entreprise ou un accès sans le droit
// d'utiliser l'assistant répondent 404 sans corps.
defined('TROOPER') || exit;
require_once __DIR__ . '/../devis_rendu.php';

$f = $ctx['firma']; $m = $ctx['membre'];
$id = is_string($_GET['id'] ?? null) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;
$devis = $f && $id > 0 ? wsm_ai_devis_un($pdo, (int) $f['id'], $id) : null;
if (!$devis || !wsm_ai_cat_peut($pdo, $f, $m, 'utiliser')) {
    http_response_code(404);
    header('Cache-Control: no-store');
    header('Content-Length: 0');
    exit;
}
session_write_close();
header('Cache-Control: no-store');

$rendu = tr_dv_contexte($pdo, $f, $devis, fn(int $mid) => tr_url('media', ['id' => $mid]));
$lang = $rendu['lang'];
$doc = tr_dv_document($devis, $rendu);
[$titre, $note, $bouton] = wsm_ai_dans_langue($lang, fn() => [
    wsm_ai_t('Devis %s', $devis['numero']),
    wsm_ai_t('Dans la fenêtre d\'impression : format A4, échelle 100 %.'),
    wsm_ai_t('Imprimer ou enregistrer en PDF'),
]);

$style = '@page { size: A4; margin: 12mm }'
    . 'html, body { margin: 0; padding: 0 }'
    . 'body { background: #E4E3DE; font-family: system-ui, sans-serif; color: #1B1F4B }'
    . '.outil { position: sticky; top: 0; z-index: 2; display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; padding: 12px 20px; background: #fff; border-bottom: 1px solid #E2E0EE }'
    . '.outil b { font-size: 15px } .outil span { font-size: 13px; color: #5B5F86; flex: 1 1 240px }'
    . '.outil button { font: inherit; font-weight: 600; font-size: 14px; padding: 9px 16px; border: 0; border-radius: 10px; background: #FFC933; color: #1B1F4B; cursor: pointer }'
    . '.feuille { width: 210mm; margin: 10mm auto; background: #fff; box-shadow: 0 2px 10px rgba(27,31,75,.15); padding: 12mm; box-sizing: border-box }'
    . '.feuille .dv-doc { width: 186mm; aspect-ratio: auto; min-height: 273mm; border-radius: 0; box-shadow: none; overflow: visible }'
    . '.feuille .dv-doc .in { padding: 0; min-height: 273mm }'
    . '@media print { body { background: none } .outil { display: none } .feuille { margin: 0; padding: 0; width: auto; box-shadow: none } .feuille .dv-doc, .feuille .dv-doc .in { min-height: 0 } }'
    . '@media screen and (max-width: 900px) { .feuille { zoom: .45 } }';

echo '<!DOCTYPE html><html lang="' . e($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
    . '<meta name="robots" content="noindex"><title>' . e($titre) . '</title>';
$u = wsm_ds_compile() ? tr_ds('fonts.css') : '';
if ($u !== '') echo '<link rel="stylesheet" href="' . e($u) . '">';
echo tr_cat_polices_liens($rendu['charte']);
$css = dirname(__DIR__) . '/devis.css';
echo '<link rel="stylesheet" href="devis.css?v=' . (is_file($css) ? filemtime($css) : 1) . '">';
echo '<style>' . $style . '</style></head><body>';
echo '<div class="outil"><b>' . e($titre) . '</b><span>' . e($note) . '</span><button type="button" onclick="window.print()">' . e($bouton) . '</button></div>';
echo '<div class="feuille">' . $doc . '</div></body></html>';
