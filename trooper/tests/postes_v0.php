<?php
// ============================================================================
//  Trooper — la version 0 neutre des 12 postes (lot 4 du socle, Task 4) : TR_POSTES_V0 (src/postes_v0.php), écrite
//  pour n'importe quel réseau de franchise, sans nommer d'outil, de route ni de logiciel ; une ligne qui dépend d'une
//  connexion commence par sa marque ([cockpit], [social], [marketing], [github], [smsapi]) et n'est gardée, marque
//  retirée, que chez un client qui a cette connexion (tr_fiche_v0). La version validée du client passe d'abord
//  (tr_fiche) ; le back office reçoit la version 0 filtrée pour le client (tr_postes_formation, « defaut ») ;
//  docs/postes-v0.md est à jour (bin/postes_v0_doc.php).
//  Sans serveur : les connexions sont posées en base, leur adresse (port 18912) n'est jamais appelée.
//      php tests/postes_v0.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " : $detail" : '') . "\n"; }
}
set_exception_handler(function (Throwable $e): void {
    global $ok, $ko;
    echo "  ✗ arrêt : " . get_class($e) . ' : ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    echo "\n$ok réussis, " . ($ko + 1) . " échoués\n";
    exit(1);
});

$tmp = tr_test_config('postes_v0');   // le client 1 (« Client 1 ») et son dirigeant, fixé ; aucune connexion
$racine = dirname(__DIR__);
require "$racine/src/tout.php";

/** Une connexion du client courant (vers une adresse de test jamais appelée ; GitHub : son adresse fixe, sans jeton). */
$semer = function (string $type): void {
    $u = 'http://127.0.0.1:18912';
    match ($type) {
        'cockpit' => tr_connexion_ecrire('cockpit', "$u/api/cockpit", ['url_formation' => "$u/formation/api/cockpit"], TR_TEST_JETON),
        'marketing' => tr_connexion_ecrire('marketing', "$u/api/v1/marketing", [], TR_TEST_JETON),
        'social' => tr_connexion_ecrire('social', "$u/api/v1/social", ['ds_url' => "$u/"], TR_TEST_JETON),
        'github' => tr_connexion_ecrire('github', '', [], null),
        'smsapi' => tr_connexion_poser('smsapi', [], 'sms-test-jeton-factice-1234567890'),
    };
};
/** Retire une connexion comme l'écran (tr_connexion_retirer : inactive, sa clé effacée). */
$retirer = fn(string $type) => tr_connexion_retirer((int) tr_val('SELECT id FROM ai_tro_connexions WHERE client_id = ? AND type = ? AND actif = 1', [tr_client(), $type]));

echo "Le brief\n";
foreach (TR_ROLES as $poste => $_) foreach (TR_FICHE_CHAMPS as $champ => $_)
    ok("$poste · $champ rempli", trim(TR_POSTES_V0[$poste][$champ] ?? '') !== '');
$sansMarque = fn($t) => implode("\n", array_filter(explode("\n", $t), fn($l) => !preg_match('/^\[(cockpit|social|marketing|github|smsapi)\]/', $l)));
foreach (TR_POSTES_V0 as $poste => $champs) foreach ($champs as $champ => $t)
    ok("$poste · $champ : aucune route hors marque", !preg_match('~(^|\s)/[a-z][a-z0-9_-]+/~', $sansMarque($t)));
ok('client sans cockpit : aucune ligne [cockpit]', !str_contains(tr_fiche_texte('directeur-financier'), '[cockpit]') && !str_contains(tr_fiche_texte('directeur-financier'), '/exploitation/'));
$semer('cockpit');
ok('avec le cockpit : ses lignes, sans la marque', str_contains(tr_fiche_v0('directeur-financier', 'sources'), 'cockpit') && !str_contains(tr_fiche_v0('directeur-financier', 'sources'), '[cockpit]'));
ok('rien de la maison', !preg_match("/atelier|halle|croissant|boulanger/i", json_encode(TR_POSTES_V0)));
$retirer('cockpit');
ok('… et sans le cockpit, aucun mot de lui dans ses sources (la ligne s\'en va avec sa marque, pas de mémoire d\'un appel à l\'autre)',
    !str_contains(tr_fiche_v0('directeur-financier', 'sources'), 'cockpit') && trim(tr_fiche_v0('directeur-financier', 'sources')) !== '', tr_fiche_v0('directeur-financier', 'sources'));

echo "Douze postes, dix-sept champs, chacun rempli sans aucune connexion\n";
ok('les postes de TR_ROLES, ni plus ni moins, et les champs de TR_FICHE_CHAMPS (17), ni plus ni moins',
    array_keys(TR_POSTES_V0) === array_keys(TR_ROLES) && count(TR_ROLES) === 12 && count(TR_FICHE_CHAMPS) === 17
    && !array_filter(TR_POSTES_V0, fn($c) => array_keys($c) !== array_keys(TR_FICHE_CHAMPS)));
$vides = [];
foreach (array_keys(TR_ROLES) as $p) foreach (array_keys(TR_FICHE_CHAMPS) as $c) if (trim(tr_fiche_v0($p, $c)) === '') $vides[] = "$p · $c";
ok('sans aucune connexion, chaque champ garde au moins une ligne (12 × 17)', $vides === [], implode(', ', $vides));
ok('la fiche d\'un client sans connexion, c\'est cette version 0 filtrée (tr_fiche = tr_fiche_defaut = tr_fiche_v0, version 0)',
    !array_filter(array_keys(TR_ROLES), fn($p) => tr_fiche($p)['champs'] !== tr_fiche_defaut($p) || tr_fiche($p)['version'] !== 0
        || tr_fiche_defaut($p) !== array_map(fn($c) => tr_fiche_v0($p, $c), array_combine(array_keys(TR_FICHE_CHAMPS), array_keys(TR_FICHE_CHAMPS)))));

// Les noms des outils de Troop : ceux des connexions, ceux des fonctions, les outils communs ; ceux en snake_case (un
// outil d'un seul mot, « graphique », « synchroniser », est aussi un mot de la langue : la règle du snake_case le couvre).
$outils = array_keys(TR_OUTILS_CONNEXION);
foreach (TR_FONCTIONS as $f) array_push($outils, ...$f[2]);
$outils = array_values(array_filter(array_unique(array_merge($outils, TR_OUTILS_COMMUNS)), fn($o) => str_contains($o, '_')));
$nommes = fn(string $l) => array_values(array_filter($outils, fn($o) => preg_match('/(?<![\w])' . preg_quote($o, '/') . '(?![\w])/u', $l)));
$logiciels = '/\b(cockpit|github|smsapi|sms ?api|landing|facebook|instagram|google|erp|module social|module marketing)\b/iu';
$lignes = [];   // [poste, champ, marque ('' : sans marque), la ligne sans sa marque]
foreach (TR_POSTES_V0 as $p => $champs) foreach ($champs as $c => $t) foreach (explode("\n", $t) as $l)
    $lignes[] = preg_match('/^\[(cockpit|social|marketing|github|smsapi)\] (.+)$/u', $l, $m) ? [$p, $c, $m[1], $m[2]] : [$p, $c, '', $l];
$sans = array_filter($lignes, fn($x) => $x[2] === '');
$fautes = array_map(fn($x) => "$x[0] · $x[1] : $x[3]", array_filter($sans, fn($x) => $nommes($x[3]) || preg_match('/\b[a-z]+_[a-z_]+\b/u', $x[3]) || preg_match($logiciels, $x[3])
    || preg_match('~(?<![\w/])/[a-z][\w\-/]*~u', $x[3])));
ok('une ligne sans marque ne nomme ni outil (pas même un outil du socle), ni route, ni logiciel (Ruling T4-a, T4-c)', $fautes === [], implode("\n      ", array_slice($fautes, 0, 8)));

echo "Les marques\n";
$malFaites = array_map(fn($x) => "$x[0] · $x[1] : $x[3]", array_filter($lignes, fn($x) => $x[2] === '' && str_starts_with(ltrim($x[3]), '[')));
ok('une marque : en tête de ligne, l\'une des cinq, suivie d\'une espace et de la ligne (Ruling T4-c, T4-d)', $malFaites === [], implode("\n      ", $malFaites));
$autres = array_map(fn($x) => "$x[0] · $x[1] [$x[2]] : " . implode(', ', $nommes($x[3])), array_filter($lignes, fn($x) => $x[2] !== ''
    && array_filter($nommes($x[3]), fn($o) => (TR_OUTILS_CONNEXION[$o] ?? '') !== $x[2])));
ok('une ligne marquée ne nomme que les outils de SA connexion (Ruling T4-c)', $autres === [], implode("\n      ", $autres));
$marques = array_unique(array_column(array_filter($lignes, fn($x) => $x[2] !== ''), 2));
sort($marques);
ok('les cinq marques servent', $marques === ['cockpit', 'github', 'marketing', 'smsapi', 'social'], implode(', ', $marques));
ok('aucun tiret cadratin (les champs se montrent au back office, Ruling T4-f)', !str_contains(json_encode(TR_POSTES_V0, JSON_UNESCAPED_UNICODE), "\u{2014}"));
$numerotes = [];
foreach (TR_POSTES_V0 as $p => $champs) foreach ($champs as $c => $t)
    if (preg_match('/^\[/m', $t) && preg_match('/^(\[\w+\] )?\d+[.)] /m', $t)) $numerotes[] = "$p · $c";
ok('un champ qui a des lignes marquées est en puces, pas numéroté : aucun trou quand une ligne tombe (Ruling T4-f)', $numerotes === [], implode(', ', $numerotes));
$comp = array_filter($lignes, fn($x) => $x[1] === 'competences');
ok('ce qu\'il sait faire : chaque ligne, marque retirée, garde sa forme « - savoir-faire → avec quoi → bien fait quand »',
    !array_filter($comp, fn($x) => !preg_match('/^- [^→]+ → [^→]+ → [^→]+$/u', $x[3])) && count($comp) >= 12 * 5,
    implode("\n      ", array_map(fn($x) => "$x[0] : $x[3]", array_filter($comp, fn($x) => !preg_match('/^- [^→]+ → [^→]+ → [^→]+$/u', $x[3])))));
$ctrl = array_filter($lignes, fn($x) => $x[1] === 'controles');
ok('ses points de contrôle : chaque ligne une question oui / non, puis où la vérifier (« - … ? → … »)',
    !array_filter($ctrl, fn($x) => !preg_match('/^- .+\? → .+$/u', $x[3])),
    implode("\n      ", array_map(fn($x) => "$x[0] : $x[3]", array_filter($ctrl, fn($x) => !preg_match('/^- .+\? → .+$/u', $x[3])))));
$toutes = array_keys(TR_POSTES_V0_MARQUES);
$peu = array_filter(array_keys(TR_ROLES), fn($p) => count(tr_competences_lire(tr_fiche_v0($p, 'competences', $toutes))) < 5
    || preg_match_all('/\? .*→ /u', tr_fiche_v0($p, 'controles', $toutes)) < 5);
ok('toutes connexions branchées : 5 savoir-faire ou plus, 5 points de contrôle ou plus, par poste', $peu === [], implode(', ', $peu));

echo "Ce que garde chaque client\n";
$compte = fn(string $t) => count(array_filter(explode("\n", $t), fn($l) => trim($l) !== ''));
$tout = 0; $garde = 0; $vu = 0; $resteMarque = false;
foreach (TR_POSTES_V0 as $p => $champs) foreach ($champs as $c => $t) { $tout += $compte($t); $garde += $compte(tr_fiche_v0($p, $c)); }
ok('sans connexion : les lignes marquées tombent, les autres restent', $garde < $tout && $garde === count($sans), "$garde / $tout");
foreach ($toutes as $m) $semer($m);
foreach (TR_POSTES_V0 as $p => $champs) foreach ($champs as $c => $t) { $v = tr_fiche_v0($p, $c); $vu += $compte($v); if (preg_match('/^\[/m', $v)) $resteMarque = true; }
ok('les cinq connexions branchées : chaque ligne revient, aucune marque ne reste', $vu === $tout && !$resteMarque, "$vu / $tout");
ok('[github] et [smsapi] : les pull requests et les SMS de l\'assistant de direction', str_contains(tr_fiche_v0('assistant-direction', 'competences'), 'proposer_pull_request')
    && str_contains(tr_fiche_v0('assistant-direction', 'competences'), 'envoyer_sms'));
ok('{entreprise} devient le nom du client', !str_contains(json_encode(array_map(fn($p) => tr_fiche($p)['champs'], array_combine(array_keys(TR_ROLES), array_keys(TR_ROLES))), JSON_UNESCAPED_UNICODE), '{entreprise}')
    && str_contains(json_encode(TR_POSTES_V0, JSON_UNESCAPED_UNICODE), '{entreprise}') && str_contains(tr_fiche_v0('directeur-financier', 'vision'), 'Client 1'));
$coupes = array_filter(array_keys(TR_ROLES), fn($p) => str_contains(tr_fiche_texte($p, true, true), '[coupé'));
ok('toutes connexions branchées, aucune fiche n\'est coupée (6 000 caractères, rapport et points de contrôle compris)', $coupes === [],
    implode(', ', array_map(fn($p) => $p . ' ' . mb_strlen(tr_fiche_texte($p, true, true)), array_keys(TR_ROLES))));
ok('le rapport d\'un poste : ses sections et où les lire, au cockpit (/ventes/reseau?vue=semaine) et au Social (Avis Google, /google)',
    str_contains(tr_fiche_v0('directeur-financier', 'rapport'), '/ventes/reseau?vue=semaine') && str_contains(tr_fiche_texte('community-manager', true, true), 'Avis Google')
    && str_contains(tr_fiche_texte('community-manager', true, true), '/google') && str_contains(tr_fiche_texte('community-manager', true, true), 'Chaque magasin a-t-il publié au moins un post'));
$retirer('social');
ok('le Social retiré en cours de route : ses lignes s\'en vont tout de suite, celles du cockpit restent', !str_contains(tr_fiche_v0('community-manager', 'rapport'), '/google')
    && str_contains(tr_fiche_v0('directeur-financier', 'rapport'), '/ventes/reseau?vue=semaine'));

echo "La version validée du client d'abord\n";
$v0 = tr_fiche_v0('acheteur', 'mission');
tr_savoir_ajouter('acheteur', 'fiche', 'mission', 'Acheter les matières du réseau au meilleur prix (fiche du client).', 'fiche du client', 'pdg', null, true);
$f = tr_fiche('acheteur');
ok('un champ validé chez le client remplace la version 0 ; les autres restent ceux de la version 0, filtrée pour lui', $f['champs']['mission'] === 'Acheter les matières du réseau au meilleur prix (fiche du client).'
    && $f['champs']['sources'] === tr_fiche_v0('acheteur', 'sources') && $f['version'] === 1 && tr_fiche_defaut('acheteur')['mission'] === $v0);
$bo = tr_postes_formation()['acheteur'];
ok('le back office : « defaut » est la version 0 filtrée pour le client (le cockpit branché : ses lignes, sans marque)', $bo['defaut'] === tr_fiche_defaut('acheteur')
    && str_contains($bo['defaut']['sources'], '/centrale/commandes') && !str_contains(json_encode($bo['defaut'], JSON_UNESCAPED_UNICODE), '[cockpit]'));
$retirer('cockpit');
ok('… et sans le cockpit, sans elles', !str_contains(json_encode(tr_postes_formation()['acheteur']['defaut'], JSON_UNESCAPED_UNICODE), '/centrale/'));
tr_fiche_origine('acheteur', 'mission');
ok('revenir à la version d\'origine : la version 0 neutre', tr_fiche('acheteur')['champs']['mission'] === $v0);
tr_savoir_ajouter('acheteur', 'fiche', 'vision', 'La centrale de {entreprise}, la meilleure du réseau.', 'fiche du client', 'pdg', null, true);
ok('{entreprise} devient aussi le nom du client dans une version validée (les fiches reprises au lot 5)', tr_fiche('acheteur')['champs']['vision'] === 'La centrale de Client 1, la meilleure du réseau.');

echo "Le document pour le PDG\n";
$doc = tr_postes_v0_doc();
ok('docs/postes-v0.md est à jour (ce qu\'écrirait php bin/postes_v0_doc.php)', is_file("$racine/docs/postes-v0.md") && (string) file_get_contents("$racine/docs/postes-v0.md") === $doc);
ok('un chapitre par poste, champ par champ, les marques lisibles (« Avec le cockpit : … »), aucune marque brute',
    !array_filter(TR_ROLES, fn($r) => !str_contains($doc, "\n## " . $r[0])) && substr_count($doc, "\n### ") === 12 * 17
    && str_contains($doc, 'Avec le cockpit : ') && str_contains($doc, 'Avec le Social : ') && str_contains($doc, 'Avec GitHub : ')
    && !preg_match('/\[(cockpit|social|marketing|github|smsapi)\]/', $doc));
exec('php ' . escapeshellarg("$racine/bin/postes_v0_doc.php") . ' --verifier 2>&1', $sortie, $code);
ok('php bin/postes_v0_doc.php --verifier : sort à 0, n\'écrit rien', $code === 0, implode("\n", $sortie));

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
