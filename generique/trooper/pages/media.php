<?php
// Un fichier de la médiathèque, servi après contrôle (wsm_ai_media_fichier :
// visible de ce client, nom produit par nous, présent sur disque). Aucun HTML :
// les octets du fichier, ou un 404 sans corps, qui ne dit pas si l'identifiant
// existe chez un autre client. index.php a déjà exigé la session et l'entreprise.
defined('TROOPER') || exit;

// La session n'a plus rien à écrire : la relâcher tout de suite, pour qu'une
// grille de vignettes ne fasse pas la queue derrière son verrou.
session_write_close();
// Rien ne doit précéder les octets : ni tampon de sortie, ni compression qui fausserait la longueur.
while (ob_get_level() > 0) ob_end_clean();
@ini_set('zlib.output_compression', '0');
// session_start() a posé ses en-têtes « pas de cache » : ce fichier a les siens.
header_remove('Expires');
header_remove('Pragma');

$id = is_string($_GET['id'] ?? null) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;
$m = $ctx['firma'] && $id > 0 ? wsm_ai_media_fichier($pdo, $ctx['firma'], $id) : null;
$taille = $m ? @filesize($m['chemin']) : false;
if ($m === null || $taille === false) {
    http_response_code(404);
    header('Cache-Control: no-store');
    header('Content-Length: 0');
    exit;
}

header('Content-Type: ' . $m['mime']);
header('X-Content-Type-Options: nosniff');
if ($m['inline']) {
    header('Content-Disposition: inline');
} else {
    // Le nom proposé au téléchargement : lettres sans accent, chiffres, « . _ - », rien d'autre.
    $nom = (string) $m['nom'];
    if (class_exists('Normalizer')) $nom = (string) preg_replace('/\p{Mn}+/u', '', (string) Normalizer::normalize($nom, Normalizer::FORM_D));
    elseif (function_exists('iconv')) $nom = (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nom);
    $nom = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $nom), '-.');
    $ext = strtolower(pathinfo((string) $m['chemin'], PATHINFO_EXTENSION));
    if ($nom === '' || !str_ends_with(strtolower($nom), '.' . $ext)) $nom = 'media-' . $id . '.' . $ext;
    header('Content-Disposition: attachment; filename="' . $nom . '"');
}
header('Cache-Control: private, max-age=300');
header('Content-Length: ' . $taille);
readfile($m['chemin']);
exit;
