<?php
// ============================================================================
//  Trooper — docs/postes-v0.md : la version 0 neutre des 12 postes, pour le PDG (lot 4 du socle, Task 4).
//      php bin/postes_v0_doc.php              écrit docs/postes-v0.md (s'il a changé)
//      php bin/postes_v0_doc.php --verifier   n'écrit rien : sort en erreur (code 1) si docs/postes-v0.md n'est plus à jour
//  Le texte vient de TR_POSTES_V0 (src/postes_v0.php) par tr_postes_v0_doc : un chapitre par poste, champ par champ,
//  chaque ligne marquée dite en clair (« Avec le cockpit : … »). Sans base ni configuration. Après tout changement de
//  TR_POSTES_V0 : relancer ce script (tests/postes_v0.php le vérifie).
// ============================================================================
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require is_file(__DIR__ . '/lib/tout.php') ? __DIR__ . '/lib/tout.php' : dirname(__DIR__) . '/src/tout.php';

$cible = dirname(__DIR__) . '/docs/postes-v0.md';
$contenu = tr_postes_v0_doc();
$actuel = is_file($cible) ? (string) file_get_contents($cible) : null;

if (in_array('--verifier', $argv, true)) {
    if ($actuel === $contenu) { echo "docs/postes-v0.md est à jour.\n"; exit(0); }
    fwrite(STDERR, "docs/postes-v0.md n'est plus à jour : lancez php bin/postes_v0_doc.php\n");
    exit(1);
}
if ($actuel === $contenu) { echo "docs/postes-v0.md est déjà à jour.\n"; exit(0); }
if (!is_dir(dirname($cible)) && !mkdir(dirname($cible), 0775, true)) { fwrite(STDERR, "impossible de créer docs/\n"); exit(1); }
if (file_put_contents($cible, $contenu) === false) { fwrite(STDERR, "impossible d'écrire docs/postes-v0.md\n"); exit(1); }
echo 'docs/postes-v0.md écrit (' . count(TR_POSTES_V0) . " postes).\n";
