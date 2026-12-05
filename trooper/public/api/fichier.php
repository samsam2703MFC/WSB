<?php
// GET ?f=<sous-dossier>/<nom> : un fichier des données du client de la session (lot 3 du socle, Task 6) : theme/ (ses
// polices, son logo, son icône) et polices/ (celles de ses visuels) seulement ; un nom en [A-Za-z0-9._-], d'une
// extension servie (src/theme.php, tr_theme_fichier). Tout le reste : 404, sans dire pourquoi (un fichier d'un autre
// client, un chemin hors dossier, un sous-dossier inconnu, pas de session). Rien n'est créé ni écrit : l'accès support
// lit. Servi avec nosniff (_amorce.php) et une politique de contenu fermée : un SVG ouvert seul n'exécute rien.
define('TR_THEME_SANS_SESSION', 1);
define('TR_SANS_GARDE', 1);
require __DIR__ . '/_amorce.php';
if (!in_array(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)) { header('Allow: GET, HEAD'); tr_erreur(tr_t('requête refusée'), 405); }
$chemin = isset($GLOBALS['TR_SESSION']) && tr_client_fixe() && is_string($_GET['f'] ?? null) ? tr_theme_fichier($_GET['f']) : null;
if ($chemin === null) tr_erreur(tr_t('fichier absent'), 404);
$etiquette = '"' . md5(filemtime($chemin) . ':' . filesize($chemin) . ':' . $chemin) . '"';
header('Content-Type: ' . tr_theme_type($chemin));
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
header('Content-Disposition: inline; filename="' . basename($chemin) . '"');
header('Cache-Control: private, no-cache');
header('ETag: ' . $etiquette);
if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etiquette) { http_response_code(304); exit; }
header('Content-Length: ' . filesize($chemin));
readfile($chemin);
