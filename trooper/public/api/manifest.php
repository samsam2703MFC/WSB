<?php
// Le manifeste de l'appli (lot 3 du socle, Task 6, src/theme.php : tr_theme_manifeste) : le nom, le nom court, l'icône
// et les couleurs du thème du client de la session ; sans session, ceux de Trooper. Ses adresses partent de public/api/
// (l'appli : ../). index.html le demande avec crossorigin="use-credentials" : sans cela, le navigateur l'appelle sans
// le cookie de la session.
define('TR_THEME_SANS_SESSION', 1);
define('TR_SANS_GARDE', 1);
require __DIR__ . '/_amorce.php';
if (!in_array(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)) tr_erreur(tr_t('requête refusée'), 405);
try {
    if (isset($GLOBALS['TR_SESSION'])) tr_moi_poser(tr_personne((int) $GLOBALS['TR_SESSION']['personne_id']));   // sa langue
    $m = tr_theme_manifeste(tr_theme_courant());
} catch (Throwable $e) {
    error_log('trooper manifeste : ' . get_class($e) . ' : ' . tr_sans_secret($e->getMessage()));
    $m = tr_theme_manifeste(TR_THEME_DEFAUT);
}
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: private, no-cache');
header('Vary: Cookie');
echo json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
