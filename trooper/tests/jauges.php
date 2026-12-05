<?php
// ============================================================================
//  Trooper — les questions pondérées de chaque poste : leurs points haut et bas, le score en % de l'objectif, l'échelle
//  H1 → H5 et son ton, et les ordres du PDG à Troop (29/11/2026, Sam : « l'humeur dépend du % de l'objectif : normal est
//  H3 ; chaque demande est pondérée », « contrôles et rapport fusionnés dans un tableau », « H1 de 90 à 95 : 2 variables,
//  avec le ton », « les tableaux seront mis à jour avec les ordres que je donne à chaque Trooper », « le Trooper doit
//  toujours me demander, à chaque nouveau contrôle, quel est le point haut et bas »). Faux cockpit (port 18997, les
//  connexions semées par outils_test.php), SQLite.
//      php trooper/tests/jauges.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = tr_test_config('jauges');
$pk = 18997;
putenv("FAUX_COCKPIT_JOURNAL=$tmp/cockpit.jsonl");
tr_test_serveur(__DIR__ . '/faux_cockpit.php', $pk, $tmp);
require dirname(__DIR__) . '/src/tout.php';
// le faux cockpit, par sa connexion (src/connexions.php) : ses données et sa bibliothèque d'API (GET /trooper/routes)
tr_test_semer_connexions($pk);
$refus = function (callable $f, string $mot = ''): bool { try { $f(); return false; } catch (InvalidArgumentException $e) { return $mot === '' || str_contains($e->getMessage(), $mot); } };
$q = fn(array $m, string $cle) => array_values(array_filter($m['questions'], fn($x) => $x['cle'] === $cle))[0] ?? [];
$question = fn(string $t) => ['question_id' => tr_inserer('ai_tro_questions', ['texte' => $t, 'statut' => 'en_cours', 'personne_id' => 0, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()])];

echo "Les points haut et bas, le % de l'objectif, l'échelle\n";
$h = ['haut' => 110.0, 'bas' => 90.0]; $b = ['haut' => 0.0, 'bas' => 4.0];
$ph = array_map(fn($v) => tr_jauge_pct($v, $h), [100, 110, 90, 120, 50]); $pb = array_map(fn($v) => tr_jauge_pct($v, $b), [2, 0, 4, 6, 20]);
ok('en ligne droite : le milieu (le normal) = 100 %, le point haut = 115 %, le point bas = 85 % ; borné de 0 à 150 %', $ph === [100.0, 115.0, 85.0, 130.0, 25.0], json_encode($ph));
ok('« moins, c\'est mieux » se lit dans les points (haut 0, bas 4) : 2 → 100 %, 0 → 115 %, 4 → 85 %, 6 → 70 %, 20 → 0 %', $pb === [100.0, 115.0, 85.0, 70.0, 0.0], json_encode($pb));
$hs = array_map(fn($s) => tr_echelle_humeur('recruteur', $s), [130, 115, 114.9, 105, 100, 95, 94.9, 85, 84.9, 0]);
ok('l\'échelle d\'origine : H1 ≥ 115 (le point haut), H2 105–115, H3 95–105 (le normal), H4 85–95, H5 < 85 (sous le point bas)', $hs === [1, 1, 2, 2, 3, 3, 4, 4, 5, 5], json_encode($hs));
tr_echelle_ecrire('recruteur', [1 => ['de' => 90, 'a' => 95, 'ton' => 'Ravi.'], 2 => ['de' => 80, 'a' => 90], 3 => ['de' => 70, 'a' => 80], 4 => ['de' => 60, 'a' => 70], 5 => ['de' => '', 'a' => 60]]);
ok('« H1 de 90 à 95 » : deux variables et le ton, par poste ; un trou va à la tranche la plus proche', tr_echelle_humeur('recruteur', 92) === 1 && tr_echelle('recruteur')[1]['ton'] === 'Ravi.'
    && tr_echelle_humeur('recruteur', 99) === 1 && tr_echelle_humeur('recruteur', 50) === 5 && tr_echelle('assistant-direction')[1]['de'] === 115.0);
ok('refusées : de ≥ à, un nombre illisible', $refus(fn() => tr_echelle_ecrire('recruteur', [1 => ['de' => 95, 'a' => 90]]), '« de »') && $refus(fn() => tr_echelle_ecrire('recruteur', [2 => ['de' => 'beaucoup']]), 'nombres'));
tr_reglage_ecrire('humeurs.echelle', '{}');

echo "La bibliothèque d'API\n";
$bib = tr_api_bibliotheque();
ok('servie par le cockpit (GET /trooper/routes, sa connexion), avec leur commentaire ; sans les routes fermées', count($bib) >= 20 && isset($bib['/fournisseurs/reclamations'], $bib['/controles/qualite'])
    && $bib['/stores'] === 'Magasins' && !isset($bib['/coffre/cles']) && !isset($bib['/ventes/sync']) && !array_filter(array_keys($bib), fn($p) => preg_match(TR_COCKPIT_INTERDITS, $p)));
$cache = json_decode((string) tr_reglage('cockpit.routes'), true);
ok('gardée une heure (réglage interne cockpit.routes, hors de la page)', isset($cache['routes']['/stores']) && (int) $cache['quand'] > time() - 60 && !isset(tr_reglages_publics()['cockpit.routes']));
ok('une question hors de la bibliothèque est refusée (chiffre comme oui / non, cockpit comme Social)', $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x ?', 'source' => 'cockpit', 'chemin' => '/n/existe/pas', 'haut' => 1, 'bas' => 0]), 'bibliothèque')
    && $refus(fn() => tr_controle_ecrire(['poste' => 'recruteur', 'question' => 'x ?', 'source' => 'cockpit', 'chemin' => '/n/existe/pas', 'operateur' => '=', 'valeur' => '1']), 'bibliothèque')
    && $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x ?', 'source' => 'social', 'chemin' => '/inconnu', 'haut' => 1, 'bas' => 0]), 'bibliothèque') && tr_api_dans_bibliotheque('social', '/bilan?periode=semaine'));
ok('refusées aussi : sans points, des points égaux, un poids hors de 0 à 100 %', $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x ?']), 'point haut')
    && $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x ?', 'haut' => 3, 'bas' => 3]), 'différents') && $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x ?', 'haut' => 1, 'bas' => 0, 'poids' => 101]), 'poids'));

echo "Le contrôle qualité : chiffres et oui / non dans un même score\n";
tr_controles_graine();
$m = tr_jauge_mesurer('controle-qualite', true);
$ro = $q($m, 'j:reclamations-ouvertes'); $r7 = $q($m, 'j:reclamations-7j');
ok('réclamations aux fournisseurs ouvertes (point haut 0, point bas 4) : Waterloo 2 → 100 %, Halle 0 → 115 % ; réseau 107,5 %',
    array_column($ro['magasins'], 'pct', 'magasin') === ['Halle' => 115.0, 'Waterloo' => 100.0] && $ro['pct'] === 107.5 && $ro['valeur'] === 2.0, json_encode($ro, JSON_UNESCAPED_UNICODE));
ok('… ouvertes depuis plus de 7 jours (0 / 2, poids 2) : Waterloo 1 → 100 %, Halle → 115 %', array_column($r7['magasins'], 'pct', 'magasin') === ['Halle' => 115.0, 'Waterloo' => 100.0] && $r7['poids'] === 2.0);
$ouinon = array_values(array_filter($m['questions'], fn($x) => $x['sorte'] === 'ouinon'));
ok('les 3 contrôles oui / non (points 100 % et 80 % des magasins oui) : 1 magasin sur 2 → 50 % oui → 40 % de l\'objectif', count($ouinon) === 3
    && array_unique(array_column($ouinon, 'pct')) === [40.0] && $ouinon[0]['oui'] === 1 && $ouinon[0]['non'] === 1, json_encode($ouinon, JSON_UNESCAPED_UNICODE));
ok('le score pondéré : (107,5 + 107,5 × 2 + 40 × 3) ÷ 6 = 73,8 % → H5, avec son ton', $m['score'] === 73.8 && $m['humeur'] === 5 && $m['ton'] === TR_ECHELLE_DEFAUT[5]['ton'], json_encode([$m['score'], $m['humeur']]));
ok('magasin par magasin : Waterloo 50 % (H5) d\'abord, Halle 115 % (H1)', array_column($m['magasins'], 'score', 'magasin') === ['Waterloo' => 50.0, 'Halle' => 115.0]
    && $m['magasins'][0]['humeur'] === 5 && $m['magasins'][1]['humeur'] === 1);
$cid = (int) substr($ouinon[0]['cle'], 2);
tr_ctrl_ponderation_ecrire($cid, 0, 50, 0);
$m2 = tr_jauge_mesurer('controle-qualite');
ok('un oui / non pondéré à 0 sort du score ; ses points 50 % / 0 % : la moitié qui dit oui = 115 %', $q($m2, "c:$cid")['pct'] === 115.0 && $m2['score'] === round((107.5 + 215 + 40 + 40) / 5, 1), json_encode([$m2['score']]));
ok('refusées : un poids, des points impossibles', $refus(fn() => tr_ctrl_ponderation_ecrire($cid, 101, 100, 80), 'poids') && $refus(fn() => tr_ctrl_ponderation_ecrire($cid, 1, 120, 80), 'point haut')
    && $refus(fn() => tr_ctrl_ponderation_ecrire($cid, 1, 80, 80), 'différents'));
tr_ctrl_ponderation_ecrire($cid, 1, 100, 80);

echo "L'assistant : tester, A ÷ B\n";
$rec = ['source' => 'cockpit', 'chemin' => '/fournisseurs/reclamations?mois=3', 'liste' => 'lignes', 'groupe' => 'magasin', 'champ' => '#', 'agregat' => 'somme'];
$id = tr_jauge_ecrire('specialiste-marketing', ['indicateur' => 'Quelle part des réclamations ouvertes traîne ?'] + $rec + ['filtre' => 'ouverte=1&age>7', 'op' => '%',
    'b' => $rec + ['filtre' => 'ouverte=1'], 'type' => 'pourcentage', 'haut' => '0', 'bas' => '100', 'poids' => 3, 'unite' => '%']);
$x = $q(tr_jauge_mesurer('specialiste-marketing', true), "j:$id");
ok('A ÷ B en %, magasin par magasin : Waterloo 1 ÷ 2 = 50 % (points 0 % / 100 % : le milieu) → 100 % ; Halle 0 ÷ 0 écarté', $x['valeur'] === 50.0
    && count($x['magasins']) === 1 && $x['magasins'][0]['pct'] === 100.0 && $x['poids'] === 3.0, json_encode($x, JSON_UNESCAPED_UNICODE));
$e = tr_jauge_essai(['source' => 'cockpit', 'chemin' => '/fournisseurs/reclamations?mois=3']);
$l = array_values(array_filter($e['a']['structure'], fn($s) => $s['genre'] === 'liste'))[0] ?? [];
ok('l\'essai (rien n\'est enregistré, pas encore de points) : la forme de la réponse — la liste « lignes », 3 lignes, ses champs', ($l['chemin'] ?? '') === 'lignes' && ($l['n'] ?? 0) === 3 && isset($l['cles']['ouverte'], $l['cles']['age']));
$e = tr_jauge_essai($rec + ['sorte' => 'ouinon', 'filtre' => 'ouverte=1', 'operateur' => '=', 'valeur' => '0']);
ok('… et pour un oui / non : la règle du oui jugée magasin par magasin (Halle : oui ; Waterloo : non)', array_column($e['mesure']['magasins'], 'oui', 'magasin') === ['Halle' => true, 'Waterloo' => false]);
tr_jauges_origine('specialiste-marketing');

echo "Les ordres du PDG à Troop\n";
$o = fn(array $in, array $ctx) => tr_outil_executer('poste_question', (object) $in, $ctx);
[$t, $err] = $o(['poste' => 'recruteur', 'action' => 'ajouter', 'sorte' => 'chiffre', 'question' => 'Les tâches d\'hier sont-elles faites ?', 'chemin' => '/taches/classement?date={hier}',
    'liste' => 'magasins', 'groupe' => 'nom', 'champ' => 'taux', 'agregat' => 'moyenne', 'point_haut' => 100, 'point_bas' => 60], $question('Ajoute au recruteur : les tâches d\'hier faites.'));
$nrec = count(tr_jauges_de('recruteur'));
ok('« ajoute une question » sans que le PDG ait dit les points : refusé, Troop doit les lui DEMANDER', $err && str_contains($t, 'DEMANDE') && count(tr_jauges_de('recruteur')) === $nrec, $t);
[$t, $err] = $o(['poste' => 'recruteur', 'action' => 'ajouter', 'sorte' => 'chiffre', 'question' => 'Les tâches d\'hier sont-elles faites ?', 'chemin' => '/taches/classement?date={hier}',
    'liste' => 'magasins', 'groupe' => 'nom', 'champ' => 'taux', 'agregat' => 'moyenne', 'point_haut' => 100, 'point_bas' => 60], $question('Point haut 100, point bas 60.'));
$j = array_values(array_filter(tr_jauges_de('recruteur'), fn($x) => $x['indicateur'] === 'Les tâches d\'hier sont-elles faites ?'))[0] ?? [];
ok('… avec SES points : la question est ajoutée, et Troop rend le tableau à jour (Halle 100 → 115 %, Waterloo 71 → 93,3 %)', !$err && ($j['haut'] ?? null) === 100.0 && ($j['bas'] ?? null) === 60.0
    && str_contains($t, '| j:' . $j['id']) && str_contains($t, '| 100 |') && str_contains($t, 'Score pondéré'), $t);
$avant = array_column(array_filter(tr_questions_ponderees('recruteur'), fn($q) => $q['cle'] !== 'j:' . $j['id'] && $q['poids'] > 0), 'poids', 'cle');
[$t, $err] = $o(['poste' => 'recruteur', 'action' => 'modifier', 'cle' => 'j:' . $j['id'], 'part' => 30], $question('Donne-lui 30 % du score.'));
$j2 = array_values(array_filter(tr_jauges_de('recruteur'), fn($x) => $x['id'] === $j['id']))[0] ?? [];
$apres = array_column(array_filter(tr_questions_ponderees('recruteur'), fn($q) => $q['cle'] !== 'j:' . $j['id'] && $q['poids'] > 0), 'poids', 'cle');
$somme = round(array_sum(array_column(tr_questions_ponderees('recruteur'), 'poids')), 1);
$k1 = array_key_first($avant); $k2 = array_key_last($avant);
ok('« donne-lui 30 % du score » : sa part est 30 %, les autres se partagent les 70 % dans leurs proportions (total 100), sans redemander les points',
    !$err && ($j2['poids'] ?? 0) === 30.0 && ($j2['haut'] ?? 0) === 100.0 && $somme === 100.0 && count($apres) === count($avant)
    && abs($apres[$k1] / $apres[$k2] - $avant[$k1] / $avant[$k2]) < 0.05, $t . ' ' . json_encode([$avant, $apres, $somme]));
$refusP = false; try { tr_poids_part('recruteur', 'j:' . $j['id'], 120); } catch (InvalidArgumentException $e) { $refusP = str_contains($e->getMessage(), '100'); }
$refusQ = false; try { tr_poids_part('recruteur', 'j:inconnue', 20); } catch (InvalidArgumentException $e) { $refusQ = str_contains($e->getMessage(), 'inconnue'); }
ok('… une part hors de 0 à 100 %, ou d\'une question inconnue : refusée', $refusP && $refusQ);
tr_connexion_poser('smsapi', [], 'sms-test-jeton-factice-1234567890');   // un contrôle avec un SMS demande le compte SMS du client (lot 4, Task 2)
[$t, $err] = $o(['poste' => 'recruteur', 'action' => 'ajouter', 'sorte' => 'ouinon', 'question' => 'Chaque magasin a-t-il zéro réclamation ouverte ?'] + $rec + ['filtre' => 'ouverte=1', 'operateur' => '=', 'valeur' => '0',
    'si_non_action' => 'sms', 'si_non_dest' => 'franchise', 'si_non_message' => '{magasin} : {valeur} réclamation(s) ouverte(s).', 'point_haut' => 100, 'point_bas' => 50], $question('Oui / non, haut 100 %, bas 50 %, SMS au franchisé.'));
$cs = tr_controles('recruteur'); $c = end($cs) ?: [];
ok('un oui / non avec SMS : ajouté INACTIF (le PDG l\'active au back office), ses points rangés', !$err && ($c['actif'] ?? 1) === 0 && tr_ctrl_ponderation((int) $c['id'])['bas'] === 50.0 && str_contains($t, 'INACTIVE'), $t);
[$t, $err] = $o(['poste' => 'recruteur', 'action' => 'ajouter', 'sorte' => 'rapport', 'question' => 'Les plannings de la semaine prochaine sont-ils complets ?', 'ou' => '/planning'], []);
$lr = tr_ctrl_lignes_rapport('recruteur');
ok('une question « dans le rapport » : dans sa fiche, sans points ni poids', !$err && end($lr)[0] === 'Les plannings de la semaine prochaine sont-ils complets ?', $t);
$nr = count(tr_ctrl_lignes_rapport('recruteur'));
[$t, $err] = $o(['poste' => 'recruteur', 'action' => 'retirer', 'cle' => 'r:' . ($nr - 1)], []);
ok('retirer : la question du rapport s\'en va', !$err && count(tr_ctrl_lignes_rapport('recruteur')) === $nr - 1);
[$t, $err] = tr_outil_executer('poste_echelle', (object) ['poste' => 'recruteur', 'humeurs' => [['n' => 1, 'de' => 120, 'ton' => 'Il exulte.']]], []);
ok('« règle son échelle » : H1 à partir de 120 %, son ton ; le reste garde son réglage', !$err && tr_echelle('recruteur')[1]['de'] === 120.0 && tr_echelle('recruteur')[1]['ton'] === 'Il exulte.' && tr_echelle('recruteur')[3]['de'] === 95.0, $t);
ok('ces outils sont au siège (former_postes), pas aux franchisés', !array_diff(['poste_questions', 'poste_question', 'poste_echelle'], TR_FONCTIONS['former_postes'][2]));

echo "Dans le prompt et dans le rapport\n";
$tx = tr_jauge_texte('controle-qualite');
ok('le prompt : le tableau des questions (demande, point haut, point bas, réponse, % de l\'objectif, poids), magasin par magasin, l\'échelle, le score, l\'humeur et SON TON',
    str_contains($tx, '| Question | Demande | Point haut | Point bas | Réponse | % de l\'objectif | Poids |') && str_contains($tx, '(oui / non)') && str_contains($tx, '0 réclamations | 4 réclamations')
    && str_contains($tx, '| Waterloo | 50 % | H5 |') && str_contains($tx, 'H3 95 – 105 %') && str_contains($tx, '73,8 % de l\'objectif → H5') && str_contains($tx, '[[bilan:h5]]') && str_contains($tx, 'TON TON : Alarmé'), $tx);
$qid = tr_inserer('ai_tro_questions', ['texte' => 'Rapport', 'statut' => 'en_cours', 'genre' => 'rapport', 'role' => 'controle-qualite', 'personne_id' => 0, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
tr_rapport_finir($qid, 'controle-qualite', "## Les contrôles\n| a | b |", 'Résumé.', 1);
ok('la fin d\'un rapport : le score impose l\'humeur (H5), même si le sous-agent disait H1 ; le portrait suit', (int) tr_question($qid)['bilan'] === 5 && str_contains((string) tr_question($qid)['portrait'], '_H5-'));
foreach (tr_jauges_de('community-manager') as $x) tr_jauge_supprimer('community-manager', $x['id']);   // un poste dont le PDG a retiré toutes les questions
$qid = tr_inserer('ai_tro_questions', ['texte' => 'Rapport', 'statut' => 'en_cours', 'genre' => 'rapport', 'role' => 'community-manager', 'personne_id' => 0, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
tr_rapport_finir($qid, 'community-manager', 'x', 'y', 4);
ok('un poste sans question pondérée garde le bilan de son rapport', (int) tr_question($qid)['bilan'] === 4 && tr_jauge_texte('community-manager') === '');

echo "Les tableaux de tous les postes\n";
$js = tr_jauges();
ok('chaque poste a ses questions d\'origine, toutes dans la bibliothèque : l\'assistant 2, le financier 3, le recruteur 2 (+ un oui / non « planning »), le marketing 2, le community manager 4 (Social), le contrôle qualité 2',
    count(TR_JAUGES_DEFAUT['assistant-direction']) === 2 && count(TR_JAUGES_DEFAUT['directeur-financier']) === 3 && count(TR_JAUGES_DEFAUT['recruteur']) === 2 && count(TR_JAUGES_DEFAUT['specialiste-marketing']) === 2
    && count(TR_JAUGES_DEFAUT['community-manager']) === 4 && in_array("Chaque magasin ouvert hier avait-il un planning ?", array_column(tr_controles('recruteur'), 'question'), true)
    && !array_filter(array_merge(...array_values(TR_JAUGES_DEFAUT)), function ($j) { try { tr_jauge_preparer($j); return false; } catch (Throwable $e) { return true; } }));
ok('une question d\'origine retirée par le PDG ne revient pas ; « questions d\'origine » la rend', !in_array('posts-quota', array_column(tr_jauges_de('community-manager'), 'id'), true)
    && (function () { tr_jauges_origine('community-manager'); return count(tr_jauges_de('community-manager')) === 4; })());
tr_jauges_ranger('specialiste-marketing', [['id' => 'perso', 'indicateur' => 'Ma question ?', 'source' => 'objectif', 'haut' => 110, 'bas' => 90]]);
ok('un tableau déjà réglé reçoit les questions d\'origine qui lui manquent, sans perdre les siennes', array_column(tr_jauges_de('specialiste-marketing'), 'id') === ['perso', 'note-google', 'campagnes']);
tr_jauges_origine('specialiste-marketing');
$n = count(tr_controles('recruteur')); tr_q('DELETE FROM ai_tro_controles WHERE client_id = ? AND question = ?', [tr_client(), "Chaque magasin ouvert hier avait-il un planning ?"]); tr_controles_graine();
ok('un contrôle de départ supprimé par le PDG n\'est pas reposé', count(tr_controles('recruteur')) === $n - 1);

echo "Le back office, les formats d'avant\n";
$bo = tr_jauges_bo();
ok('chaque poste : ses questions chiffre (et les réponses qui bornent chaque humeur), celles d\'origine, les pondérations des oui / non, son échelle, la mesure',
    count($bo) === 12 && count($bo['controle-qualite']['lignes']) === 2 && $bo['controle-qualite']['lignes'][0]['valeurs'][3] === [1.33, 2.67]
    && count($bo['controle-qualite']['ctrl']) === 3 && $bo['controle-qualite']['echelle'][3]['de'] === 95.0 && $bo['controle-qualite']['mesure']['humeur'] === 5, json_encode($bo['controle-qualite']['lignes'][0]['valeurs']));
tr_reglage_ecrire('humeurs.jauges', json_encode(['recruteur' => ['indicateur' => 'ancien', 'source' => 'objectif', 'sens' => 'bas', 'haut' => 5, 'bas' => 0], 'directeur-financier' => [['indicateur' => 'v2', 'objectif' => 100]]]));
ok('les formats d\'avant se relisent : « sens bas » → points échangés (haut 0, bas 5) ; un objectif seul → ± 10 %', tr_jauges_de('recruteur')[0]['haut'] === 0.0 && tr_jauges_de('recruteur')[0]['bas'] === 5.0
    && tr_jauges_de('directeur-financier')[0]['haut'] === 110.0 && round(tr_jauges_de('directeur-financier')[0]['bas'], 2) === 90.0);
tr_jauges_origine('recruteur'); tr_jauges_origine('directeur-financier');

echo "Le food cost du mois\n";
$fc = array_values(array_filter(TR_JAUGES_DEFAUT['directeur-financier'], fn($x) => $x['id'] === 'food-cost'))[0];
ok('il lit les leviers du cockpit (le P&L quotidien du panel rend un coût matière à 0), dans la bibliothèque ; normal (H3) = 40 %, la cible du réseau',
    $fc['chemin'] === '/leviers/magasins' && $fc['champ'] === 'mois.food.v' && tr_api_dans_bibliotheque('cockpit', '/leviers/magasins') && ($fc['haut'] + $fc['bas']) / 2 === 40.0);
$x = tr_jauge_mesurer_un(tr_jauge_normale($fc));
ok('Halle 38 % → 107,5 % ; Waterloo 44 % (le point bas) → 85 %', $x['erreur'] === '' && array_column($x['magasins'], 'pct', 'magasin') === ['Halle' => 107.5, 'Waterloo' => 85.0], json_encode($x, JSON_UNESCAPED_UNICODE));
$vieux = ['chemin' => '/analyse/pnl/mois?tous=1&du={mois}&au={mois}', 'champ' => 'cumul.matierePct', 'haut' => 30.0, 'bas' => 38.0, 'poids' => 7.5] + $fc;
$r1 = tr_jauge_reparee($vieux); $r2 = tr_jauge_reparee(['haut' => 32.0, 'bas' => 41.0] + $vieux);
ok('la question déjà rangée est réparée : sa demande remplacée, son poids gardé ; ses points d\'origine suivent, ceux du PDG restent',
    $r1['chemin'] === '/leviers/magasins' && $r1['champ'] === 'mois.food.v' && $r1['poids'] === 7.5 && $r1['haut'] === 36.0 && $r2['haut'] === 32.0 && $r2['bas'] === 41.0 && $r2['chemin'] === '/leviers/magasins');
$y = tr_jauge_mesurer_un(tr_jauge_normale(['champ' => 'mois.rien.v'] + $fc));
ok('aucun magasin lisible : une erreur, pas un zéro (qui passait pour un très bon chiffre)', $y['pct'] === null && str_contains($y['erreur'], 'aucun magasin lisible'), json_encode($y, JSON_UNESCAPED_UNICODE));

$lb = array_values(array_filter(array_merge(...array_values(TR_JAUGES_DEFAUT)), fn($x) => $x['id'] === 'labour'))[0];
$z = tr_jauge_mesurer_un(tr_jauge_normale($lb));
ok('la main-d\'œuvre aussi, par les leviers : Halle 17 % (la cible, le normal) → 100 % ; Waterloo 23 % (au-delà du point bas, 20) → 70 %',
    $lb['chemin'] === '/leviers/magasins' && $lb['champ'] === 'mois.labour.v' && $z['erreur'] === '' && array_column($z['magasins'], 'pct', 'magasin') === ['Halle' => 100.0, 'Waterloo' => 70.0], json_encode($z, JSON_UNESCAPED_UNICODE));
$r3 = tr_jauge_reparee(['chemin' => '/analyse/pnl/mois?tous=1&du={mois}&au={mois}', 'champ' => 'cumul.labourPct', 'haut' => 25.0, 'bas' => 35.0] + $lb);
ok('… et sa question déjà rangée est réparée (demande et points d\'origine)', $r3['chemin'] === '/leviers/magasins' && $r3['haut'] === 14.0 && $r3['bas'] === 20.0);

echo "L'assistant technique : l'analyse des photos\n";
[$bl, $er] = tr_photos_taches(['magasin' => 'Halle', 'date' => '2026-11-28', 'max' => 2]);
$imgs = array_values(array_filter($bl, fn($x) => $x['type'] === 'image'));
ok('photos_taches : les images elles-mêmes (adresse signée), avec la tâche, la checklist et l\'avis posé ; 2 au plus si demandé',
    !$er && count($imgs) === 2 && $imgs[0]['source'] === ['type' => 'url', 'url' => 'https://r2.exemple.test/comptoir.jpg?sig=1'] && str_contains($bl[0]['text'], '3 photo(s), les 2 premières')
    && str_contains($bl[1]['text'], 'avis posé : 4/5 « Comptoir bien garni. »'), json_encode($bl, JSON_UNESCAPED_UNICODE));
[$bl] = tr_photos_taches(['magasin' => '12', 'seulement' => 'sous_conforme']); [$bl2] = tr_photos_taches(['magasin' => 'Halle', 'contient' => 'comptoir', 'seulement' => 'a_noter']);
ok('… filtrées : sous conforme (note < 4), à noter (sans avis), par mot de la checklist', count(array_filter($bl, fn($x) => $x['type'] === 'image')) === 1 && str_contains(json_encode($bl), 'etiquettes.jpg')
    && count(array_filter($bl2, fn($x) => $x['type'] === 'image')) === 1 && str_contains(json_encode($bl2), 'comptoir2.jpg'));
[$t, $er] = tr_photos_taches(['magasin' => 'Mons']);
ok('… un magasin inconnu : refusé, avec la liste', $er && str_contains($t, '12 Halle'));
$at = TR_JAUGES_DEFAUT['assistant-technique'];
$conf = tr_jauge_mesurer_un(tr_jauge_normale($at[0])); $file = tr_jauge_mesurer_un(tr_jauge_normale($at[1]));
ok('ses questions (/controles/qualite) : Halle 2 photos conformes sur 2 notées (100 %) ; photos à noter : Halle 0, Waterloo 3',
    array_column($conf['magasins'], 'valeur', 'magasin') === ['Halle' => 100.0] && array_column($file['magasins'], 'valeur', 'magasin') === ['Halle' => 0.0, 'Waterloo' => 3.0],
    json_encode([$conf, $file], JSON_UNESCAPED_UNICODE));
$cc = fn($j) => tr_jauge_mesurer_un(tr_jauge_normale(['chemin' => '/essai/photos-court', 'b' => is_array($j['b'] ?? null) ? ['chemin' => '/essai/photos-court'] + $j['b'] : null] + $j));
$conf = $cc($at[0]); $file = $cc($at[1]);
ok('une liste qui nomme les magasins en court (« Hal. ») : 2 conformes sur 3 notées (66,7 %), 2 à noter — le magasin n\'est pas compté deux fois (reconnu par son numéro)',
    array_column($conf['magasins'], 'valeur', 'magasin') === ['Hal.' => 66.67] && array_column($file['magasins'], 'valeur', 'magasin') === ['Hal.' => 2.0, 'Waterloo' => 0.0],
    json_encode([$conf, $file], JSON_UNESCAPED_UNICODE));
$h = [(object) ['role' => 'user', 'content' => [(object) ['type' => 'text', 'text' => 'regarde Halle']]],
    (object) ['role' => 'assistant', 'content' => [(object) ['type' => 'tool_use', 'id' => 't1', 'name' => 'photos_taches', 'input' => (object) []]]],
    (object) ['role' => 'user', 'content' => [(object) ['type' => 'tool_result', 'tool_use_id' => 't1', 'content' => [(object) ['type' => 'image', 'source' => (object) ['type' => 'url', 'url' => 'https://r2.exemple.test/a.jpg']]]]]],
    (object) ['role' => 'assistant', 'content' => [(object) ['type' => 'text', 'text' => 'vu']]]];
$h1 = tr_messages_photos(json_decode(json_encode($h)));
$h2 = tr_messages_photos(array_merge(json_decode(json_encode($h)), [(object) ['role' => 'user', 'content' => [(object) ['type' => 'text', 'text' => 'et ensuite ?']]]]));
ok('l\'image d\'une photo de magasin reste dans le tour en cours, puis devient un rappel (son adresse expire en 20 minutes)',
    ($h1[2]->content[0]->content[0]->type ?? '') === 'image' && ($h2[2]->content[0]->content[0]->text ?? '') === '(photo regardée plus tôt)');

echo "L'écran principal : les agents et leur humeur du jour\n";
tr_reglage_ecrire('humeurs.mesure.formateur', '');
$hj = array_column(tr_humeurs_du_jour(), null, 'id');
$cq = $hj['controle-qualite'] ?? [];
ok('chaque agent actif, sa mesure d\'aujourd\'hui (humeur, score, ton, heure) et son portrait à cette humeur ; pas mesuré : pas d\'humeur, portrait H2',
    count($hj) === count(tr_roles()) && $hj['formateur']['humeur'] === null && str_ends_with($hj['formateur']['portrait'], '_H2-content.svg')
    && (($cq['humeur'] ?? null) === null || str_contains($cq['portrait'], '_H' . $cq['humeur'] . '-')), json_encode([count($hj), count(tr_roles()), $hj['formateur'] ?? null], JSON_UNESCAPED_UNICODE));
$vieille = json_encode(['humeur' => 4, 'score' => 90, 'ton' => 'x', 'le' => date('Y-m-d H:i:s', strtotime('-1 day')), 't' => time() - 86400, 'questions' => []]);
tr_reglage_ecrire('humeurs.mesure.directeur-financier', $vieille);
ok('une mesure d\'hier n\'est pas l\'humeur du jour', array_column(tr_humeurs_du_jour(), null, 'id')['directeur-financier']['humeur'] === null, json_encode(array_column(tr_humeurs_du_jour(), null, 'id')['directeur-financier'] ?? 'absent'));
$f = tr_humeurs_rafraichir(2);
$f2 = tr_humeurs_rafraichir(20);
$f3 = tr_humeurs_rafraichir(20);
ok('l\'horloge remesure 2 postes à la fois (les jamais mesurés d\'abord), puis le reste ; une mesure de moins d\'une heure n\'est pas refaite',
    count($f) === 2 && isset($f2['directeur-financier']) && !isset($f2[array_key_first($f)]) && $f3 === []
    && (int) (json_decode((string) tr_reglage('humeurs.mesure.directeur-financier', ''), true)['t'] ?? 0) > time() - 120, json_encode([$f, $f2, $f3], JSON_UNESCAPED_UNICODE));

echo "Son humeur et pourquoi, en une phrase (03/12/2026)\n";
$cles = array_column(tr_questions_ponderees('directeur-financier'), 'cle');
$mq = fn(array $pcts, array $vals) => array_map(fn($k) => ['cle' => $k, 'sorte' => 'chiffre', 'poids' => 1, 'pct' => $pcts[$k] ?? 100.0, 'valeur' => $vals[$k] ?? 1.0, 'erreur' => '', 'magasins' => []], $cles);
tr_reglage_ecrire('ouverture.jour', json_encode(['date' => date('Y-m-d'), 'quand' => time(), 'v' => 2, 'ouverture' => 7, 'fermeture' => 19, 'magasins' => 12]));
$quatorze = strtotime(date('Y-m-d 14:00:00'));
$bien = ['v' => 2, 'humeur' => 2, 'score' => 103, 'questions' => $mq(['j:objectif' => 98.0], ['j:objectif' => 98.0]), 'magasins' => []];
$p1 = tr_humeur_phrase('directeur-financier', $bien, $quatorze);
ok('UNE phrase courte, le fait seul (l\'humeur est sur la carte) : « On finirait à 98 % de l\'objectif, encore 5 h d\'ouverture. »', $p1 === 'On finirait à 98 % de l\'objectif, encore 5 h d\'ouverture.', $p1);
ok('avant l\'ouverture, après la fermeture', str_contains(tr_humeur_phrase('directeur-financier', $bien, strtotime(date('Y-m-d 06:10:00'))), 'ouverture à 7 h')
    && str_contains(tr_humeur_phrase('directeur-financier', $bien, strtotime(date('Y-m-d 19:30:00'))), 'magasins fermés')
    && str_contains(tr_humeur_phrase('directeur-financier', $bien, strtotime(date('Y-m-d 18:20:00'))), 'encore 40 min d\'ouverture'));
$mal = ['v' => 2, 'humeur' => 5, 'score' => 70, 'questions' => $mq([$cles[1] => 40.0, 'j:objectif' => 70.0], [$cles[1] => -18.0, 'j:objectif' => 82.0]), 'magasins' => [['magasin' => 'Halle', 'score' => 52.0, 'humeur' => 5], ['magasin' => 'Waterloo', 'score' => 99.0, 'humeur' => 3]]];
$p2 = tr_humeur_phrase('directeur-financier', $mal, $quatorze);
ok('ça ne va pas : la vraie cause (la plus basse) même si l\'objectif tient mieux ; ni seconde question, ni magasin, ni heures', $p2 === 'CA de la semaine : -18 % vs N-1.', $p2);
$sansObj = $mal; $sansObj['questions'] = array_values(array_filter($mal['questions'], fn($x) => $x['cle'] !== 'j:objectif'));
$p3 = tr_humeur_phrase('directeur-financier', $sansObj, $quatorze);
ok('sans l\'objectif : la question la plus basse, en quelques mots (le sujet, sans article ni « magasin par magasin »)', $p3 === 'CA de la semaine : -18 % vs N-1.', $p3);
ok('« Combien de… » : le nombre devant le nom', tr_humeur_libelle('Combien de références sous le stock minimum, par magasin ?', '179 références') === '179 références sous le stock minimum'
    && tr_humeur_libelle('Combien de réponses en retard (plus de 24 h), par magasin ?', '19 en retard') === '19 réponses en retard'
    && tr_humeur_libelle('Combien de CA par heure planifiée hier ?', '23 €/h') === 'CA par heure planifiée hier : 23 €/h');
ok('« Combien de… » sans verbe ni faute : 0 et 1 après le nom, « en attente », « sans procédure »',
    tr_humeur_libelle('Combien de campagnes sont en cours dans le réseau ?', '0 campagnes') === 'campagnes en cours : 0'
    && tr_humeur_libelle('Combien de campagnes sont en cours dans le réseau ?', '3 campagnes') === '3 campagnes en cours'
    && tr_humeur_libelle('Combien de commandes des franchisés attendent, par magasin ?', '115 commandes') === '115 commandes des franchisés en attente'
    && tr_humeur_libelle('Combien de compétences n\'ont pas encore de procédure ?', '113 compétences') === '113 compétences sans procédure'
    && tr_humeur_libelle('Combien de photos attendent leur avis, par magasin ?', '1 photo') === 'photos en attente d\'avis : 1'
    && tr_humeur_libelle('Combien de réclamations aux fournisseurs ouvertes depuis plus de 7 jours ?', '0') === 'réclamations aux fournisseurs ouvertes depuis plus de 7 jours : 0');
ok('pas de question sur l\'objectif du jour : pas d\'heures d\'ouverture', !str_contains(tr_humeur_phrase('controle-qualite', ['humeur' => 1, 'score' => 120, 'questions' => [], 'magasins' => []], $quatorze), 'ouverture'));
ok('une mesure d\'avant la projection : « on était à 13 % de l\'objectif » (le réalisé), pas « finirait »',
    str_contains(tr_humeur_phrase('directeur-financier', ['questions' => $mq(['j:objectif' => 60.0], ['j:objectif' => 13.0]), 'v' => 0] + $mal, $quatorze), 'On était à 13 % de l\'objectif'));
ok('pas mesuré : il le dit', str_contains(tr_humeur_phrase('directeur-financier', null), 'Pas encore mesuré'));
tr_reglage_ecrire('humeurs.mesure.directeur-financier', json_encode($bien + ['ton' => 'serein', 'le' => tr_maintenant(), 't' => time()]));
ok('l\'écran principal reçoit la phrase avec l\'agent', str_starts_with(array_column(tr_humeurs_du_jour(), null, 'id')['directeur-financier']['phrase'] ?? '', 'On finirait à 98 %'));

echo "Sans la connexion qu'elle lit, une question ne l'appelle pas : son erreur se montre, rien au journal\n";
// Lot 3, tâche 7, suite : chez un client qui a le cockpit mais pas le module Social, chaque passage du cron (les humeurs
// remesurées) écrivait au journal « trooper jauge : TrRefusApi : pas de connexion « social » », une ligne par demande du
// community manager : une sortie qui n'était jamais nette, pour un réglage normal, pas une panne.
$ctlSocial = tr_controle_ecrire(['poste' => 'community-manager', 'question' => 'Chaque magasin a-t-il publié cette semaine ?', 'source' => 'social',
    'chemin' => '/bilan?periode=semaine', 'liste' => 'lignes', 'groupe' => 'nom', 'champ' => 'posts', 'operateur' => '>', 'valeur' => '0', 'actif' => 1]);
tr_q("UPDATE ai_tro_connexions SET actif = 0 WHERE client_id = ? AND type = 'social'", [tr_client()]);
ini_set('error_log', "$tmp/sans-social.log");
$cm = tr_jauge_mesurer('community-manager', true);
ini_restore('error_log');
tr_q("UPDATE ai_tro_connexions SET actif = 1 WHERE client_id = ? AND type = 'social'", [tr_client()]);
$bruit = (string) @file_get_contents("$tmp/sans-social.log");
$sansSocial = array_column(array_filter($cm['questions'] ?? [], fn($x) => $x['sorte'] === 'ouinon' || ($x['erreur'] ?? '') !== ''), 'erreur', 'cle');
ok('sans connexion au module Social : ses questions (chiffres et oui / non) disent « pas de connexion « social » », et le journal reste vide',
    count($sansSocial) >= 5 && isset($sansSocial["c:$ctlSocial"]) && !array_filter($sansSocial, fn($e) => !str_contains((string) $e, 'pas de connexion « social »'))
    && $bruit === '', json_encode($sansSocial, JSON_UNESCAPED_UNICODE) . ' ' . $bruit);
tr_q('DELETE FROM ai_tro_controles WHERE id = ? AND client_id = ?', [$ctlSocial, tr_client()]);

echo "Un refus du cockpit, dit en clair (pas un « HTTP 401 » nu)\n";
$jt = tr_jauge_normale(['indicateur' => 'Trafic de Halle ?', 'source' => 'cockpit', 'chemin' => '/ventes/semaines?shop=12', 'champ' => 'total.tickets', 'haut' => 2400, 'bas' => 2000]);
ok('lue avec le jeton de test : le chiffre du cockpit', tr_jauge_lire_partie($jt)['valeur'] === 2300.0, json_encode(tr_jauge_lire_partie($jt)));
tr_connexion_ecrire('cockpit', "http://127.0.0.1:$pk/consulant_bo/api/cockpit", [], 'jeton-perime-0123456789abcdef0123456789');
$r = tr_jauge_lire_partie($jt);
ok('le jeton refusé (401) : « connexion au cockpit refusée (le jeton…) », pas de chiffre', $r['valeur'] === null && str_contains($r['erreur'], 'HTTP 401 : connexion au cockpit refusée (le jeton'), $r['erreur']);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
