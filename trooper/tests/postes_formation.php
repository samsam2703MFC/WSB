<?php
// ============================================================================
//  Trooper — la fiche des postes, leurs 5 humeurs et leur formation continue (29/11/2026, Sam : « pour chaque poste,
//  les specs de ce poste et comment, en formation continue, améliorer le prompt, sa vision et sa connaissance du
//  sujet », « chaque poste a ses 5 humeurs ») ; et les graphiques au design system (« le plus fin possible »).
//      php trooper/tests/postes_formation.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = tr_test_config('postes');
$pc = 18961;
putenv("TROOPER_ANTHROPIC_URL=http://127.0.0.1:$pc");
putenv("FAUX_JOURNAL=$tmp/claude.jsonl");
tr_test_serveur(__DIR__ . '/faux_claude.php', $pc, $tmp);
require dirname(__DIR__) . '/src/tout.php';
tr_plateforme_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);   // la clé de la plateforme (lot 2)

echo "La fiche de chaque poste\n";
ok('version 0 au départ', tr_fiche('directeur-financier')['version'] === 0);
// Lot 4 (Task 4) : le socle n'a plus que la version 0 neutre (TR_POSTES_V0) ; les fiches d'un client sont ses versions
// validées. Le test sème celles de son community manager comme le client n°1 les recevra (lot 5) : validées.
const FICHES_ESSAI = ['community-manager' => [
    'competences' => "- Créer un post suivant le design system de {entreprise} → design_system_visuels, modele_visuel, essayer_visuel, preparer_post_facebook → couleurs et gabarit du design system, photo réelle du produit, le nom du magasin\n"
        . "- Vérifier et adapter les posts des magasins → social_lire (/meta/calendriers, /state) → chaque post programmé relu avant sa sortie : design system, prix et dates justes\n"
        . "- Proposer des posts Facebook en fonction des campagnes commerciales → marketing_module_lire, preparer_post_facebook → au moins un post par campagne en cours, publié avant son début\n"
        . "- Tenir le calendrier de publication du réseau → social_lire (/meta/calendriers) → chaque magasin a au moins un post par semaine\n"
        . "- Répondre aux commentaires et aux messages → social_lire (/commentaires, /messages) → tout est répondu en moins de 24 h",
    'rapport' => "Rapport de la semaine :\n1. Publié : les posts par page (/meta/calendriers?du=&au=).\n2. En souffrance : commentaires et messages sans réponse (/commentaires, /messages).\n3. Avis Google : la note et les avis sans réponse (/google).\nGraphique : courbe de l'engagement par jour.",
    'controles' => "- Chaque magasin a-t-il publié au moins un post cette semaine ? → social_lire /meta/calendriers?du=&au=\n"
        . "- Tous les commentaires ont-ils une réponse en moins de 24 h ? → social_lire /commentaires\n"
        . "- Tous les messages ont-ils une réponse en moins de 24 h ? → social_lire /messages\n"
        . "- Tous les avis Google ont-ils une réponse ? → social_lire /google\n"
        . "- Le calendrier de la semaine prochaine est-il prêt ? → social_lire /meta/calendriers",
]];
foreach (FICHES_ESSAI as $poste => $champs) foreach ($champs as $champ => $texte) tr_savoir_ajouter($poste, 'fiche', $champ, $texte, "fiche d'essai", 'pdg', null, true);
$toutes = array_keys(TR_POSTES_V0_MARQUES);   // la version 0 de chaque poste, toutes connexions branchées
$vides = [];
foreach (array_keys(TR_ROLES) as $r) foreach (TR_FICHE_CHAMPS as $k => $n) if (trim(tr_fiche($r)['champs'][$k] ?? '') === '') $vides[] = "$r/$k";
ok('les six postes ont une fiche complète (12 champs, dont ce qu\'ils savent faire, leur rapport et leurs points de contrôle) et leurs 5 humeurs', $vides === [] && count(TR_FICHE_CHAMPS) === 17, implode(', ', $vides));
ok('les points de contrôle sont des questions oui / non avec leur source (5 par poste dans la version 0, toutes connexions branchées ; ceux validés par le client d\'abord)',
    !array_filter(array_keys(TR_ROLES), fn($r) => preg_match_all('/\? .*→ /u', tr_fiche_v0($r, 'controles', $toutes)) < 5)
    && str_contains(tr_fiche('community-manager')['champs']['controles'], 'Chaque magasin a-t-il publié au moins un post') && str_contains(tr_fiche('assistant-direction')['champs']['controles'], 'tâches'));
ok('le modèle de rapport ne part qu\'avec un rapport (pas dans chaque question)', !str_contains(tr_fiche_texte('community-manager'), 'Son rapport')
    && str_contains(tr_fiche_texte('community-manager', true, true), '## Son rapport') && str_contains(tr_fiche_texte('community-manager', true, true), '/commentaires')
    && !str_contains(tr_fiche_texte('controle-qualite'), 'points de contrôle') && str_contains(tr_fiche_texte('controle-qualite', true, true), '## Ses points de contrôle'));
$t = tr_fiche_texte('directeur-financier', true);
ok('dans le prompt du PDG : mission, vision, sources, ses 5 humeurs en bilans', str_contains($t, '## Mission') && str_contains($t, '## Vision') && str_contains($t, '## Sources')
    && str_contains($t, '[[bilan:h1]] très content : CA de +10 %') && str_contains($t, '[[bilan:h5]] pas content du tout') && str_contains($t, 'proposer_lecon'));
$t2 = tr_fiche_texte('directeur-financier', false);
ok('pour un consultant ou un franchisé : le métier et les humeurs, ni vision ni sources du siège, ni proposer_lecon', str_contains($t2, '## Méthode') && str_contains($t2, '[[bilan:h3]]')
    && !str_contains($t2, '## Vision') && !str_contains($t2, '## Sources') && !str_contains($t2, 'proposer_lecon'));

echo "La formation continue\n";
$id = tr_savoir_ajouter('directeur-financier', 'lecon', '', 'Le CA de décembre se lit sans les jours fériés (J-364).', 'le PDG l\'a dit', 'troop', 7);
ok('une leçon proposée n\'est pas encore apprise', tr_lecons('directeur-financier') === [] && count(tr_savoir('directeur-financier', '', ['propose'])) === 1);
tr_savoir_valider($id);
ok('validée : elle part dans le prompt du poste', str_contains(tr_fiche_texte('directeur-financier'), 'jours fériés (J-364)'));
ok('non partagée : pas dans le prompt d\'un franchisé', !str_contains(tr_fiche_texte('directeur-financier', false), 'J-364'));
tr_q('UPDATE ai_tro_savoir SET partage = 1 WHERE id = ? AND client_id = ?', [$id, tr_client()]);
ok('partagée : aussi pour lui', str_contains(tr_fiche_texte('directeur-financier', false), 'J-364'));
$f1 = tr_savoir_ajouter('directeur-financier', 'fiche', 'mission', 'Mission réécrite une première fois.', 'test', 'pdg', null, true);
$f2 = tr_savoir_ajouter('directeur-financier', 'fiche', 'mission', 'Mission réécrite une seconde fois.', 'test', 'pdg', null, true);
ok('un champ réécrit deux fois : la dernière version vaut, l\'autre passe « remplacée »', tr_fiche('directeur-financier')['champs']['mission'] === 'Mission réécrite une seconde fois.'
    && tr_val('SELECT statut FROM ai_tro_savoir WHERE id = ? AND client_id = ?', [$f1, tr_client()]) === 'remplace');
tr_savoir_revenir($f1);
ok('revenir à une version d\'avant', tr_fiche('directeur-financier')['champs']['mission'] === 'Mission réécrite une première fois.');
tr_fiche_origine('directeur-financier', 'mission');
ok('revenir à la version d\'origine', tr_fiche('directeur-financier')['champs']['mission'] === tr_fiche_v0('directeur-financier', 'mission') && tr_fiche('directeur-financier')['version'] >= 4);
tr_savoir_ajouter('directeur-financier', 'fiche', 'humeur_5', 'CA de −5 % ou pire.', 'le PDG est plus exigeant', 'pdg', null, true);
ok('une humeur du poste réécrite : son bilan suit', str_contains(tr_fiche_texte('directeur-financier'), '[[bilan:h5]] pas content du tout : CA de −5 % ou pire.'));
$refuse = function (callable $f): bool { try { $f(); return false; } catch (InvalidArgumentException $e) { return true; } };
ok('refusés : un poste inconnu, un champ inconnu, une leçon de plus de 600 caractères', $refuse(fn() => tr_savoir_ajouter('boulanger', 'lecon', '', 'x', '', 'pdg'))
    && $refuse(fn() => tr_savoir_ajouter('recruteur', 'fiche', 'salaire', 'x', '', 'pdg')) && $refuse(fn() => tr_savoir_ajouter('recruteur', 'lecon', '', str_repeat('a', 601), '', 'pdg')));
ok('une clé glissée dans une leçon est masquée', str_contains((string) tr_val('SELECT texte FROM ai_tro_savoir WHERE id = ? AND client_id = ?', [tr_savoir_ajouter('recruteur', 'lecon', '', 'la clé sk-ant-api03-abcdefghijklmnop', '', 'pdg'), tr_client()]), 'masqué'));

echo "Troop propose, le PDG valide\n";
[$txt, $err] = tr_outil_executer('proposer_lecon', (object) ['poste' => 'controle-qualite', 'texte' => 'Une DLC dépassée est toujours une alerte.', 'raison' => 'correction du PDG'], ['question_id' => 3]);
$p = tr_savoir('controle-qualite', 'lecon', ['propose']);
ok('proposer_lecon : une proposition, liée à la question, rien n\'est appris avant validation', !$err && count($p) === 1 && (int) $p[0]['question_id'] === 3 && $p[0]['source'] === 'troop' && !tr_lecons('controle-qualite'), $txt);
tr_reglage_ecrire('formation.auto_valider', '1');
tr_outil_executer('proposer_lecon', (object) ['poste' => 'controle-qualite', 'texte' => 'Les températures se lisent matin et soir.', 'raison' => 'le PDG'], []);
ok('validation automatique choisie au back office : apprise tout de suite', count(tr_lecons('controle-qualite')) === 1);
tr_reglage_ecrire('formation.auto_valider', '0');
[$txt] = tr_outil_executer('fiche_poste', (object) ['poste' => 'community-manager'], []);
ok('fiche_poste : Troop lit la fiche d\'un poste', str_contains($txt, 'Community manager') && str_contains($txt, '## Mission'));
ok('fiche_poste est ouvert à tous (outil commun), proposer_lecon au siège seul', in_array('fiche_poste', array_column(tr_outils_permis(tr_outils('troop'), ['id' => 9, 'profil' => 'franchise', 'actif' => 1, 'plus' => [], 'moins' => []] + tr_dirigeant()), 'name'), true)
    && !in_array('proposer_lecon', array_column(tr_outils_permis(tr_outils('troop'), ['id' => 9, 'profil' => 'franchise', 'actif' => 1, 'plus' => [], 'moins' => []] + tr_dirigeant()), 'name'), true));
$conv = tr_conversation_courante();
ok('une question pour un poste : sa fiche et ses leçons partent dans le contexte de la question', str_contains(tr_contexte($conv, 'Quel est le CA de Halle cette semaine ?'), 'Fiche du poste « Directeur financier »')
    && !str_contains(tr_contexte($conv, 'Salut, ça va ?'), 'Fiche du poste'));

echo "Former le poste\n";
for ($i = 0; $i < 3; $i++) tr_inserer('ai_tro_questions', ['texte' => "Le CA de Halle ? ($i)", 'parole' => 'Il monte.', 'statut' => 'repondu', 'role' => 'directeur-financier', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$n = tr_poste_reviser('directeur-financier');
$req = array_map(fn($l) => json_decode($l, true), file("$tmp/claude.jsonl", FILE_IGNORE_NEW_LINES));
$der = end($req)['body'] ?? [];
ok('Claude relit la fiche, les leçons et les 3 dernières réponses du poste', str_starts_with((string) ($der['system'][0]['text'] ?? ''), 'RÉVISION DE POSTE')
    && str_contains((string) ($der['messages'][0]['content'][0]['text'] ?? ''), 'Le CA de Halle ? (2)') && str_contains((string) ($der['messages'][0]['content'][0]['text'] ?? ''), 'J-364'));
$props = tr_savoir('directeur-financier', '', ['propose']);
ok('il PROPOSE (rien n\'est appliqué) : un champ de méthode et une leçon ; champ inconnu et leçon trop longue écartés', $n === 2 && count($props) === 2
    && in_array('methode', array_column($props, 'champ'), true) && tr_fiche('directeur-financier')['champs']['methode'] === tr_fiche_v0('directeur-financier', 'methode'), json_encode($props, JSON_UNESCAPED_UNICODE));
ok('l\'appel est compté dans le budget du PDG (conversation « formation »)', (int) tr_val("SELECT COUNT(*) FROM ai_tro_messages m JOIN ai_tro_conversations c ON c.id = m.conversation_id AND c.client_id = m.client_id WHERE m.client_id = ? AND c.type = 'formation' AND m.conso IS NOT NULL", [tr_client()]) === 1
    && tr_depense_troop(date('Y-m-d 00:00:00'), true, true) > 0);
$st = tr_postes_formation()['directeur-financier'];
ok('le back office voit : propositions, leçons, historique, nombre de réponses, date de formation', count($st['propositions']) === 2 && count($st['lecons']) === 1 && $st['questions'] === 3
    && $st['revise_le'] !== '' && count($st['historique']) >= 5 && isset($st['defaut']['humeur_1']));
// lot 2, tâche 6 : une révision que Claude rend sans propositions lisibles est un refus dit au PDG (TrRefusApi : admin.php
// la rend en 502 avec son message), pas une panne du serveur (que tr_api tait : « erreur du serveur »)
tr_inserer('ai_tro_questions', ['texte' => 'Que publier cette semaine ? (sans propositions)', 'parole' => 'Les galettes.', 'statut' => 'repondu', 'role' => 'community-manager', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$illisible = null;
try { tr_poste_reviser('community-manager'); } catch (Throwable $e) { $illisible = $e; }
ok('une révision sans propositions lisibles : un refus dit au PDG (TrRefusApi « illisible »), pas une panne', $illisible instanceof TrRefusApi && $illisible->type === 'illisible'
    && $illisible->getMessage() === 'la révision n\'a pas rendu de propositions lisibles', $illisible ? get_class($illisible) . ' : ' . $illisible->getMessage() : 'rien');
$cf = (int) tr_val("SELECT id FROM ai_tro_conversations WHERE client_id = ? AND type = 'formation' LIMIT 1", [tr_client()]);
tr_message_ajouter($cf, 'assistant', [['type' => 'text', 'text' => 'x']], 'claude-sonnet-5-5', ['input_tokens' => 1400000, 'output_tokens' => 0]);   // ≈ 2,80 € sur 3
ok('budget du jour presque épuisé : la formation attend', (function () { try { tr_poste_reviser('recruteur'); return false; } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), 'budget'); } })());

echo "Les graphiques au design system, fins\n";
$g = tr_graphique_valider(['type' => 'courbe', 'titre' => 'Trafic de Halle', 'etiquettes' => ['S44', 'S45'], 'series' => [['nom' => '2026', 'role' => 'realise', 'valeurs' => [1, 2]], ['nom' => '2025', 'role' => 'precedent', 'valeurs' => [1, 1]], ['nom' => 'x', 'role' => 'inventé', 'valeurs' => [0, 0]]]]);
ok('le rôle d\'une série est gardé (réalisé, précédent) ; un rôle inconnu est vidé', array_column($g['series'], 'role') === ['realise', 'precedent', '']);
ok('5 séries au plus', (function () { try { tr_graphique_valider(['type' => 'barres', 'etiquettes' => ['a'], 'series' => array_fill(0, 6, ['nom' => 'x', 'valeurs' => [1]])]); return false; } catch (InvalidArgumentException $e) { return true; } })());
$js = (string) file_get_contents(dirname(__DIR__) . '/public/graphique.js');
// lot 3, Task 6 : les séries au thème du client (--chart-1 à 5, lues dans la page), le défaut Trooper sinon.
ok('graphique.js : les couleurs du thème (--chart-1 à 5 ; réalisé la série 1, objectif la série 2, précédent la 1 pâlie) et des traits fins',
    str_contains($js, "const DEFAUT = ['#B03048', '#1B6FA8', '#1E8E3E', '#6B4FBB', '#D6286F'];") && str_contains($js, "variable('--chart-' + (i + 1), d)")
    && str_contains($js, 'realise: c[0], precedent: pali(c[0], 0.22), objectif: c[1]') && str_contains($js, 'stroke-width="1.5"') && !str_contains($js, '#3D5AFE'));
ok('Troop sait où lire le trafic d\'un magasin par semaine', str_contains(TR_COCKPIT_ROUTES, '/ventes/semaines?shop=<id>&vue=semaine'));

echo "Ce qu'il sait faire : un tableau par poste\n";
$tous = array_filter(array_keys(TR_ROLES), static fn($r) => count(tr_competences_lire(tr_fiche_v0($r, 'competences', $toutes))) >= 5);
ok('chaque poste a son tableau d\'origine (5 savoir-faire ou plus, avec quoi, bien fait quand ; la version 0, toutes connexions branchées)', count($tous) === count(TR_ROLES)
    && !array_filter(tr_competences('community-manager'), static fn($x) => $x[1] === '' || $x[2] === ''));
$cm = array_column(tr_competences('community-manager'), 0);
ok('le community manager : créer des posts suivant le design system, vérifier et adapter les posts, proposer des posts Facebook selon les campagnes',
    (bool) preg_grep('/design system/u', $cm) && (bool) preg_grep('/Vérifier et adapter/u', $cm) && (bool) preg_grep('/campagnes commerciales/u', $cm));
$avant = count(tr_competences('community-manager'));
$t = tr_competences_ordre(['poste' => 'community-manager', 'action' => 'ajouter', 'savoir_faire' => 'Faire une story Instagram par promotion', 'avec' => 'preparer_post_facebook', 'bien_fait' => 'une story par promotion en cours']);
$l = tr_competences('community-manager');
ok('ordre du PDG « ajoute » : une ligne de plus, rendue dans le tableau à jour, nouvelle version de la fiche', count($l) === $avant + 1 && end($l) === ['Faire une story Instagram par promotion', 'preparer_post_facebook', 'une story par promotion en cours']
    && str_contains($t, '| ' . ($avant + 1) . ' | Faire une story Instagram'));
tr_competences_ordre(['poste' => 'community-manager', 'action' => 'modifier', 'numero' => $avant + 1, 'bien_fait' => 'chaque promotion a sa story → avant son début']);
$l = tr_competences('community-manager');
ok('« change la ligne N » : seul ce qui est dit change (une flèche dans le texte ne casse pas les colonnes)', end($l) === ['Faire une story Instagram par promotion', 'preparer_post_facebook', 'chaque promotion a sa story -> avant son début']);
tr_competences_ordre(['poste' => 'community-manager', 'action' => 'retirer', 'numero' => $avant + 1]);
ok('« retire la ligne N »', count(tr_competences('community-manager')) === $avant);
ok('un numéro inconnu est refusé', (function () { try { tr_competences_ordre(['poste' => 'community-manager', 'action' => 'retirer', 'numero' => 99]); return false; } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), 'numéro'); } })());
$fx = tr_fiche_texte('community-manager', false);
ok('il part dans le prompt du poste, aussi pour un consultant ou un franchisé ; la fiche n\'est pas coupée', str_contains($fx, "## Ce qu'il sait faire") && str_contains($fx, 'design system') && !str_contains(tr_fiche_texte('community-manager', true, true), 'coupé'));
ok('Troop le change sur ordre : outil poste_savoir_faire, dans la fonction « Former les postes »', in_array('poste_savoir_faire', TR_FONCTIONS['former_postes'][2], true));

echo "Douze postes\n";
$d = fn($t) => tr_role_devine($t);
ok('les quatre derniers devinés dès la question (commandes → acheteur, plan de production → responsable production, visite → animateur réseau, formation → formateur) ; les réclamations restent au contrôle qualité',
    $d('combien de commandes en attente à la centrale ?') === 'acheteur' && $d('le plan de production de demain') === 'responsable-production'
    && $d('prépare la visite de Halle') === 'animateur-reseau' && $d('une formation pour les nouveaux') === 'formateur' && $d('combien de réclamations aux fournisseurs ?') === 'controle-qualite',
    json_encode([$d('combien de commandes en attente à la centrale ?'), $d('le plan de production de demain'), $d('prépare la visite de Halle'), $d('une formation pour les nouveaux'), $d('combien de réclamations aux fournisseurs ?')]));
ok('chacun a son portrait dans ses 5 humeurs, sa fiche, son tableau « Ce qu\'il sait faire » et ses questions chiffrées',
    !array_filter(['animateur-reseau', 'acheteur', 'responsable-production', 'formateur'], fn($r) => count(glob(dirname(__DIR__) . '/public/metiers/*_' . $r . '_H*.svg')) !== 5
        || count(tr_competences_lire(tr_fiche_v0($r, 'competences', $toutes))) < 5 || trim(tr_fiche($r)['champs']['mission']) === '' || count(TR_JAUGES_DEFAUT[$r] ?? []) < 2));

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
