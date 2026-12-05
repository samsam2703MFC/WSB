<?php
// GET ?id=N&f=pdf|png : une affiche A4 composée par Troop (src/visuel.php, tr_affiche_preparer), rangée dans les
// données de son client (donnees/clients/<client>/affiches/). Au PDG, ou à celui dont la question l'a demandée ; jamais
// un autre fichier que celui de l'action, et toujours cherché chez le client de la requête (tâche 6 : une ligne qui
// nommerait le fichier d'un autre client ne l'atteint pas).
require __DIR__ . '/_amorce.php';
$id = (int) ($_GET['id'] ?? 0);
$f = (string) ($_GET['f'] ?? 'pdf') === 'png' ? 'png' : 'pdf';
// Une affiche d'un autre client : introuvable, comme une affiche qui n'existe pas (jamais un refus qui dirait qu'elle existe).
$a = tr_un("SELECT * FROM ai_tro_actions WHERE id = ? AND client_id = ? AND genre = 'affiche'", [$id, tr_client()]);
if (!$a) tr_erreur(tr_t('affiche introuvable'), 404);
if (!tr_est_pdg() && (!$a['question_id'] || (int) tr_val('SELECT personne_id FROM ai_tro_questions WHERE id = ? AND client_id = ?', [(int) $a['question_id'], tr_client()]) !== (int) tr_moi()['id']))
    tr_erreur(tr_t('affiche introuvable'), 404);
$p = json_decode((string) $a['params'], true) ?: [];
$nom = (string) ($p['fichier'] ?? '');
if (!preg_match('#^affiches/\d{8}-\d{6}-[0-9a-f]{8}$#', $nom)) tr_erreur(tr_t('affiche introuvable'), 404);
$chemin = tr_donnees() . "/$nom.$f";
if (!is_file($chemin)) tr_erreur(tr_t('fichier absent'), 404);
$titre = trim((string) preg_replace('/[^\w\- ]+/u', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) ($p['titre'] ?? 'affiche')) ?: 'affiche')) ?: 'affiche';
header('Content-Type: ' . ($f === 'pdf' ? 'application/pdf' : 'image/png'));
header('Content-Length: ' . filesize($chemin));
header('Cache-Control: private, max-age=3600');
header('Content-Disposition: ' . (isset($_GET['telecharger']) ? 'attachment' : 'inline') . '; filename="' . str_replace(' ', '_', $titre) . ".$f\"");
readfile($chemin);
