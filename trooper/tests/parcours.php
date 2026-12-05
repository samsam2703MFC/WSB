<?php
// ============================================================================
//  Trooper : un parcours dans un navigateur par application (lot 4 du socle, Task 0, 05/12/2026 ; Ruling final-4 du
//  lot 3). Les écrans d'aujourd'hui, tels quels, dans Chromium (Playwright : tests/parcours/parcours.mjs) :
//    (1) l'appli : la connexion par code SMS (le code lu dans le journal du faux SMSAPI), le choix du compte (le numéro
//        est chez les deux clients), l'appli s'ouvre, une question reçoit sa réponse du faux Claude ;
//    (2) la console : l'exploitant entre par son code, ouvre l'accès support du client A : le bandeau « Accès support,
//        lecture seule » ; une question refusée se dit en toast, rien n'est écrit ;
//    (3) l'appli : se déconnecter, puis entrer chez l'autre client : la page est rechargée, rien du premier client ne
//        reste à l'écran.
//  Puis, en base : chez A la seule question du parcours 1, chez B aucune, le faux Claude n'a reçu qu'elle, le refus du
//  support est au journal du support.
//  Sans `playwright` que node résout depuis tests/parcours (son node_modules, que la CI remplit d'après son
//  package.json ; sinon NODE_PATH) : « parcours sautés : pas de navigateur », sortie 0 ; avec TROOPER_PARCOURS_EXIGE=1
//  (la CI, après l'installation de Playwright et de Chromium) : sortie 1.
//  Sans réseau : SQLite, le site (18900), le faux SMSAPI (18901), le faux Claude (18902). Numéros factices.
//      php tests/parcours.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " : $detail" : '') . "\n"; }
}
// Un arrêt en route compte comme un échec, et le dit.
set_exception_handler(function (Throwable $e): void {
    global $ok, $ko;
    echo "  ✗ arrêt : " . get_class($e) . ' : ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    echo "\n$ok réussis, " . ($ko + 1) . " échoués\n";
    exit(1);
});

// ------------------------------------------------------------------------------------------------ le navigateur
$node = trim((string) shell_exec('command -v node 2>/dev/null')) ?: (is_executable('/opt/node22/bin/node') ? '/opt/node22/bin/node' : '');
$playwright = false;
if ($node !== '') {
    $p = proc_open([$node, '-e', "require.resolve('playwright')"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $t, __DIR__ . '/parcours');
    $playwright = is_resource($p) && proc_close($p) === 0;
}
if (!$playwright) {
    echo "parcours sautés : pas de navigateur\n";
    $exige = getenv('TROOPER_PARCOURS_EXIGE') === '1';
    echo "\n0 réussis, " . ($exige ? 1 : 0) . " échoués\n";
    exit($exige ? 1 : 0);
}

// ------------------------------------------------------------------------------------------------ le site et les faux
$tmp = tr_test_config('parcours', false);   // sans client : les deux sont semés ici
require dirname(__DIR__) . '/src/tout.php';
[$ps, $pf, $pc] = [18900, 18901, 18902];
putenv("TROOPER_SMSAPI_URL=http://127.0.0.1:$pf");
putenv("FAUX_SMS_JOURNAL=$tmp/sms.jsonl");
putenv("TROOPER_ANTHROPIC_URL=http://127.0.0.1:$pc");
putenv("FAUX_JOURNAL=$tmp/claude.jsonl");
tr_test_serveur(__DIR__ . '/faux_smsapi.php', $pf, $tmp);
tr_test_serveur(__DIR__ . '/faux_claude.php', $pc, $tmp);
tr_test_serveur(dirname(__DIR__) . '/public', $ps, $tmp);
tr_plateforme_reglage_ecrire('sms.plateforme_cle', 'sms-test-jeton-factice-1234567890', true);
tr_plateforme_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);

// Deux clients, le même dirigeant (un numéro chez les deux : le choix du compte), comme « Nouveau client » les crée ;
// l'exploitant de la console.
$tel = '+32470000801';
$client = fn(string $nom, string $slug): int => tr_client_nouveau(['nom' => $nom, 'slug' => $slug, 'langue_defaut' => 'fr', 'budget_mois_eur' => '50',
    'societes' => [['nom' => "$nom SRL", 'genre' => 'reseau']], 'dirigeant' => ['nom' => 'Ola Nowak', 'telephone' => $tel, 'email' => '']]);
$a = ['id' => $client('Boulangerie Alpha', 'alpha'), 'nom' => 'Boulangerie Alpha'];
$b = ['id' => $client('Brasserie Bravo', 'bravo'), 'nom' => 'Brasserie Bravo'];
// Aucun rapport de poste à l'heure (etat.php lance ceux qui sont échus) : seuls les parcours parlent à Claude.
foreach ([$a['id'], $b['id']] as $c) {
    tr_client_fixer($c);
    tr_reglage_ecrire('rapports', json_encode(array_fill_keys(array_keys(TR_ROLES), ['frequence' => 'jamais', 'jour' => 1, 'heure' => '08:00'])));
}
tr_client_poser(null);
$exploitant = '+32470000802';
$idExploitant = tr_exploitant_ajouter($exploitant, 'Exploitant Essai');
$question = 'Un point rapide sur Alpha, Troop ?';
$questionSupport = 'Écris quelque chose chez ce client';

// ------------------------------------------------------------------------------------------------ les parcours
$donnees = ['site' => "http://127.0.0.1:$ps", 'sms' => "$tmp/sms.jsonl", 'tel' => $tel, 'dirigeant' => 'Ola Nowak',
    'exploitant' => $exploitant, 'a' => $a, 'b' => $b, 'question' => $question, 'question_support' => $questionSupport];
$p = proc_open([$node, __DIR__ . '/parcours/parcours.mjs', json_encode($donnees, JSON_UNESCAPED_UNICODE)],
    [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $tuyaux, __DIR__ . '/parcours');
if (!is_resource($p)) throw new RuntimeException('node : proc_open a échoué');
$koNode = $ko;
while (($l = fgets($tuyaux[1])) !== false) {
    echo $l;
    if (str_starts_with($l, '  ✓ ')) $ok++;
    elseif (str_starts_with($l, '  ✗ ')) $ko++;
}
fclose($tuyaux[1]);
$sortie = proc_close($p);
if ($sortie !== 0 && $ko === $koNode) ok('les parcours vont jusqu\'au bout', false, "node : sortie $sortie");

// ------------------------------------------------------------------------------------------------ ce qui est en base
echo "Ce que les parcours laissent en base\n";
$questions = fn(int $c): array => array_column(tr_tous_brut('SELECT texte FROM ai_tro_questions WHERE client_id = ? ORDER BY id', [$c]), 'texte');
ok('chez A : la seule question du parcours 1 (l\'accès support n\'a rien écrit)', $questions($a['id']) === [$question], json_encode($questions($a['id']), JSON_UNESCAPED_UNICODE));
ok('chez B : aucune question', $questions($b['id']) === [], json_encode($questions($b['id']), JSON_UNESCAPED_UNICODE));
// Le journal du faux Claude : une requête par ligne, en JSON tel que json_encode l'écrit (sans option).
$claude = is_file("$tmp/claude.jsonl") ? file("$tmp/claude.jsonl", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
$enJson = fn(string $s): string => substr(json_encode($s), 1, -1);
ok('le faux Claude n\'a reçu que la question du parcours 1', count($claude) === 1 && str_contains($claude[0], $enJson($question))
    && !str_contains($claude[0], $enJson($questionSupport)), count($claude) . ' requête(s)');
ok('le refus du support est au journal de l\'accès support (sa route, au nom de l\'exploitant)', (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_journal_support
    WHERE client_id = ? AND exploitant_id = ? AND action = 'route' AND detail = 'POST /api/parler.php'", [$a['id'], $idExploitant]) === 1);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
