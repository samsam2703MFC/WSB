<?php
// ============================================================================
//  Trooper — les rapports des postes (29/11/2026, Sam : « un système de reporting : une fois par semaine le community
//  manager, etc., l'assistant tous les jours, ou à la demande »). Faux Claude, vrais processus de sous-agents, SQLite.
//      php trooper/tests/rapports.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = sys_get_temp_dir() . '/trooper-rapports-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
$pc = 18981;
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv("TROOPER_ANTHROPIC_URL=http://127.0.0.1:$pc");
putenv("FAUX_JOURNAL=$tmp/claude.jsonl");
putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
foreach (['ANTHROPIC_API_KEY', 'WSM_ANTHROPIC_API_KEY', 'GITHUB_TOKEN'] as $e) putenv($e);
$cla = proc_open([PHP_BINARY, '-S', "127.0.0.1:$pc", __DIR__ . '/faux_claude.php'], [1 => ['file', "$tmp/c.log", 'a'], 2 => ['file', "$tmp/c.log", 'a']], $x, null, null);
register_shutdown_function(function () use ($cla, $tmp) { proc_terminate($cla); sleep(1); if (getenv("GARDER")) return; exec('rm -rf ' . escapeshellarg($tmp)); });
usleep(500000);
require dirname(__DIR__) . '/src/tout.php';
tr_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);
$attendre = function (callable $fini, int $s = 90): bool { for ($i = 0; $i < $s * 4; $i++) { tr_ordonnancer(); if ($fini()) return true; usleep(250000); } return false; };

echo "Le rythme de chaque poste\n";
$c = tr_rapports_cfg();
ok('l\'assistant : chaque jour à 07:30 ; le community manager : chaque semaine, le lundi', $c['assistant-direction'] === ['frequence' => 'jour', 'jour' => 1, 'heure' => '07:30']
    && $c['community-manager']['frequence'] === 'semaine' && $c['community-manager']['jour'] === 1);
$lun = strtotime('2026-11-30 08:05:00');   // un lundi
ok('créneaux : le jour (07:30 aujourd\'hui), la semaine (lundi 07:50), avant l\'heure (la veille)', date('Y-m-d H:i', tr_rapport_creneau($c['assistant-direction'], $lun)) === '2026-11-30 07:30'
    && date('Y-m-d H:i', tr_rapport_creneau($c['community-manager'], $lun)) === '2026-11-30 07:50'
    && date('Y-m-d H:i', tr_rapport_creneau($c['assistant-direction'], strtotime('2026-11-30 06:00'))) === '2026-11-29 07:30');
ok('le mois (le 1er) et « jamais »', date('Y-m-d H:i', tr_rapport_creneau(['frequence' => 'mois', 'jour' => 1, 'heure' => '09:00'], $lun)) === '2026-11-01 09:00'
    && tr_rapport_creneau(['frequence' => 'jamais', 'jour' => 1, 'heure' => '09:00'], $lun) === null);
$refus = function (callable $f): bool { try { $f(); return false; } catch (InvalidArgumentException $e) { return true; } };
ok('refusés : une fréquence, une heure, un jour impossibles', $refus(fn() => tr_rapport_cfg_ecrire('recruteur', ['frequence' => 'heure']))
    && $refus(fn() => tr_rapport_cfg_ecrire('recruteur', ['frequence' => 'jour', 'heure' => '25:00'])) && $refus(fn() => tr_rapport_cfg_ecrire('recruteur', ['frequence' => 'mois', 'jour' => 31, 'heure' => '08:00'])));
tr_rapport_cfg_ecrire('recruteur', ['frequence' => 'jamais', 'heure' => '08:00']);
tr_rapport_cfg_ecrire('specialiste-marketing', ['frequence' => 'jamais', 'heure' => '08:00']);
tr_rapport_cfg_ecrire('controle-qualite', ['frequence' => 'jamais', 'heure' => '08:00']);
tr_rapport_cfg_ecrire('directeur-financier', ['frequence' => 'jamais', 'heure' => '08:00']);
tr_rapport_cfg_ecrire('specialiste-vente', ['frequence' => 'jamais', 'heure' => '08:00']);
tr_rapport_cfg_ecrire('assistant-technique', ['frequence' => 'jamais', 'heure' => '08:00']);
foreach (['animateur-reseau', 'acheteur', 'responsable-production', 'formateur'] as $p) tr_rapport_cfg_ecrire($p, ['frequence' => 'jamais', 'heure' => '08:00']);
ok('le back office règle un poste : « jamais » = seulement à la demande', tr_rapports_cfg()['recruteur']['frequence'] === 'jamais' && tr_rapport_prochain(tr_rapports_cfg()['recruteur']) === null);

echo "L'heure venue\n";
$r = tr_rapports_echus($lun);
ok('lundi 08:05 : l\'assistant (du jour) et le community manager (de la semaine) partent', ($r['assistant-direction'] ?? '') === 'lancé' && ($r['community-manager'] ?? '') === 'lancé' && count($r) === 2, json_encode($r, JSON_UNESCAPED_UNICODE));
ok('rappelé 5 minutes après : rien ne repart', tr_rapports_echus($lun + 300) === []);
ok('pendant qu\'il tourne, le même poste ne repart pas', $refus(fn() => tr_rapport_lancer('community-manager')));
$finis = $attendre(fn() => (int) tr_val("SELECT COUNT(*) FROM ai_tro_questions WHERE genre = 'rapport' AND statut = 'repondu'") === 2);
$q = tr_question((int) tr_val("SELECT id FROM ai_tro_questions WHERE genre = 'rapport' AND role = 'community-manager'"));
ok('le rapport arrive dans Questions : son résumé, le rapport en détail, le poste et son bilan', $finis && $q['statut'] === 'repondu' && $q['parole'] === 'Semaine propre, chef : tout est répondu.'
    && str_contains((string) $q['detail'], '## Actions') && $q['role'] === 'community-manager' && (int) $q['bilan'] === 2, json_encode([$finis, $q['statut'] ?? '', $q['parole'] ?? '', $q['erreur'] ?? '']));
ok('… avec le portrait du poste à son humeur (H2 content) et son nom', $q['portrait'] === 'metiers/trooper_M04-direction_MET-26_community-manager_H2-content.svg' && $q['role_nom'] === 'Community manager');
ok('… et son graphique', count(array_filter($q['actions'], fn($a) => $a['genre'] === 'graphique')) === 1);
$req = array_map(fn($l) => json_decode($l, true), file("$tmp/claude.jsonl", FILE_IGNORE_NEW_LINES));
$premier = array_values(array_filter($req, fn($x) => str_contains(json_encode($x['body']['messages'][0] ?? [], JSON_UNESCAPED_UNICODE), 'Community manager')))[0]['body'] ?? [];
$consigne = (string) ($premier['messages'][0]['content'][0]['text'] ?? '');
ok('le sous-agent reçoit sa fiche (KPI, ses 5 humeurs, SON modèle de rapport), la période, et les outils de lecture + graphique', str_contains($consigne, 'la semaine écoulée') && str_contains($consigne, '## KPI suivis')
    && str_contains($consigne, '## Son rapport') && str_contains($consigne, 'Avis Google') && str_contains($consigne, 'EXACTEMENT le modèle')
    && str_contains($consigne, '## Les contrôles') && str_contains($consigne, 'Chaque magasin a-t-il publié au moins un post') && str_contains($consigne, '✅ oui, ❌ non ou ❓') && str_contains($consigne, 'chaque chiffre va dans un tableau') && str_contains($consigne, '# Le rapport du cockpit pour ton poste')
    && str_contains($consigne, '[[bilan:h5]]') && in_array('graphique', array_column($premier['tools'] ?? [], 'name'), true) && !in_array('envoyer_sms', array_column($premier['tools'] ?? [], 'name'), true));
ok('ses dépenses comptent dans le budget du PDG', tr_depense_troop(date('Y-m-d 00:00:00'), true, true) > 0);

echo "À la demande\n";
[$txt, $err] = tr_outil_executer('lancer_rapport', (object) ['poste' => 'directeur-financier'], []);
ok('« fais le rapport du directeur financier » : lancé, même réglé sur « jamais » (période : la semaine)', !$err && str_contains($txt, 'Rapport lancé')
    && str_contains((string) tr_val("SELECT consigne FROM ai_tro_missions WHERE genre = 'rapport' AND params LIKE '%directeur-financier%'"), 'la semaine écoulée'), $txt);
$attendre(fn() => (int) tr_val("SELECT COUNT(*) FROM ai_tro_questions WHERE genre = 'rapport' AND statut = 'repondu'") === 3);
$cf = (int) tr_val("SELECT id FROM ai_tro_conversations ORDER BY id DESC LIMIT 1");
// ≈ 2,40 € sur 3 en tout, ce que les rapports d'avant ont déjà coûté compris (sur Fable 5.2 depuis le 03/12/2026)
tr_message_ajouter($cf, 'assistant', [['type' => 'text', 'text' => 'x']], 'claude-sonnet-5-5', ['input_tokens' => (int) max(0, (2.4 - tr_budget_jour()['depense']) / 2.0 * 1e6), 'output_tokens' => 0]);
ok('au-delà de 70 % du budget du jour : l\'horloge ne lance pas, la demande expresse encore', $refus(fn() => tr_rapport_lancer('recruteur', 'creneau', true))
    && tr_rapport_lancer('recruteur', 'demande') > 0);
$attendre(fn() => !(int) tr_val("SELECT COUNT(*) FROM ai_tro_missions WHERE statut IN ('en_attente','lance','en_cours')"), 60);
$bo = tr_rapports_bo();
ok('le back office voit chaque poste : rythme, prochain créneau, derniers rapports', isset($bo['community-manager']['prochain']) && count($bo['community-manager']['derniers']) === 1
    && $bo['assistant-direction']['frequence'] === 'jour');
$ap = $bo['directeur-financier']['appels'] ?? []; $ac = $bo['community-manager']['appels'] ?? [];
ok('les appels à l\'API de chaque rapport : l\'aperçu du cockpit (ses blocs, sans e-mail), sa lecture, les routes de ses contrôles et de ses sections', ($ap[0]['methode'] ?? '') === 'POST'
    && ($ap[0]['route'] ?? '') === '/api/cockpit/rapports/apercu' && str_contains($ap[0]['corps'], '"trafic-nvn1"') && !str_contains($ap[0]['corps'], 'envoyer')
    && in_array('/api/cockpit/rapports/run/{id}', array_column($ap, 'route'), true) && in_array('/api/cockpit/ventes/reseau?vue=semaine', array_column($ap, 'route'), true)
    && in_array('/social/google', array_column($ac, 'route'), true) && count(TR_BLOCS_KPI) === count(TR_BLOCS_COCKPIT) && !array_diff_key(TR_BLOCS_COCKPIT, TR_BLOCS_KPI), json_encode(array_column($ap, 'route')));
ok('l\'horloge du serveur : worker.php rapports répond', str_starts_with(tr_tache('rapports'), 'rapports :'));

echo "Tous les rapports\n";
tr_reglage_ecrire('budget.jour', '0');   // sans limite pour cet essai
$tous = tr_rapports_tous();
ok('« fais les rapports pour chaque poste » : un par poste actif, lancés ensemble', count($tous) === 12 && count(array_filter($tous, 'is_int')) === 12, json_encode($tous, JSON_UNESCAPED_UNICODE));
$fini = $attendre(fn() => (int) tr_val("SELECT COUNT(*) FROM ai_tro_questions WHERE genre = 'rapport' AND statut = 'repondu'") === 16, 120);
ok('les douze arrivent dans Questions, chacun avec le portrait de son poste', $fini && (int) tr_val("SELECT COUNT(DISTINCT role) FROM ai_tro_questions WHERE genre = 'rapport' AND statut = 'repondu' AND bilan IS NOT NULL") === 12);
[$txt] = tr_outil_executer('lancer_rapport', (object) ['poste' => 'tous'], []);
ok('par la voix (poste « tous ») : lancés aussi', str_contains($txt, 'Rapports lancés'), $txt);
$attendre(fn() => !(int) tr_val("SELECT COUNT(*) FROM ai_tro_missions WHERE statut IN ('en_attente','lance','en_cours')"), 120);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
