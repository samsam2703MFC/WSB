<?php
// ============================================================================
//  Trooper — le cron des rapports sous verrou, un processus par client (lot 3, tâche 7). Trois clients, un rapport échu
//  chez chacun, le faux Claude (port 18970) pour leurs sous-agents ; le 1 et le 3 à deux fuseaux loin de celui du cron ;
//  le 1 a le cockpit (un faux cockpit, 18972) et pas le module Social ; le 2 en panne, posée ici (plus aucun dirigeant
//  actif : son rapport ne peut pas partir). Deux passages lancés en même temps (bin/worker.php rapports, de vrais
//  processus) : un seul travaille, chaque rapport échu part une fois, à l'heure de son client, la panne du 2 ne touche ni
//  le passage ni les autres et ne va que dans SON journal ; un processus par client. Puis un client dont le cockpit ne
//  répond jamais (une prise sur 18971 qui accepte et se tait), tué au bout de la durée maximale, raccourcie pour l'essai
//  (TROOPER_CRON_DUREE_MAX, src/missions.php), pendant qu'il prépare un rapport échu : aucune question « rapport » sans
//  mission, son verrou rendu, son rapport refait une fois au passage suivant. Le verrou d'un client tenu ailleurs : son
//  processus sort à 0 sans rien écrire. Enfin le plafond : six clients lents de plus, jamais plus de 4 processus de
//  clients à la fois (compté dans /proc pendant le passage), et l'un d'eux suspendu entre la liste des clients et son
//  tour (sa panne dans son journal seulement, décision P1). Le journal d'un client qui a fini reste vide : une sortie
//  nette. SQLite.
//      php tests/cron.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = tr_test_config('cron', false);   // sans client : ils sont créés ici
require dirname(__DIR__) . '/src/tout.php';
[$pc, $pl, $pk] = [18970, 18971, 18972];
putenv("TROOPER_ANTHROPIC_URL=http://127.0.0.1:$pc");
putenv("FAUX_JOURNAL=$tmp/claude.jsonl");
putenv("FAUX_COCKPIT_JOURNAL=$tmp/cockpit.jsonl");
tr_test_serveur(__DIR__ . '/faux_claude.php', $pc, $tmp);
tr_test_serveur(__DIR__ . '/faux_cockpit.php', $pk, $tmp);
tr_plateforme_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);   // la clé de la plateforme
$don = "$tmp/donnees";
$worker = dirname(__DIR__) . '/bin/worker.php';

/** $f chez le client $c ; aucun client fixé ensuite (le test parle à la plateforme). */
$chez = function (int $c, callable $f) {
    tr_client_fixer($c);
    try { return $f(); } finally { tr_client_poser(null); }
};
/** Les rapports échus du client courant : $roles partent à leur créneau du jour, il y a deux minutes ; les autres jamais. */
$echus = function (array $roles): void {
    $r = array_fill_keys(array_keys(TR_ROLES), ['frequence' => 'jamais', 'jour' => 1, 'heure' => '08:00']);
    foreach ($roles as $role) $r[$role] = ['frequence' => 'jour', 'jour' => 1, 'heure' => date('H:i', time() - 120)];
    tr_reglage_ecrire('rapports', json_encode($r));
};
$clients = [];
foreach ([1, 2, 3] as $n) $clients[$n] = tr_client_creer("Client $n", "client-$n", "+3247000070$n");
// le 1 et le 3 à deux fuseaux loin de celui du cron (UTC) : leurs rapports sont échus à LEUR heure (date() ci-dessous, client
// fixé), et ne partent que si le processus de chaque client travaille à son fuseau
$chez($clients[1], fn() => tr_reglage_ecrire('fuseau', 'Pacific/Pago_Pago'));
$chez($clients[3], fn() => tr_reglage_ecrire('fuseau', 'Pacific/Kiritimati'));
foreach ($clients as $c) $chez($c, fn() => $echus(['assistant-direction']));
// six clients de plus, pour le plafond (à la fin) : créés ici (plus tard, le client 2 sans dirigeant l'interdirait), sans
// rapport échu, suspendus jusque-là
$lents = [];
foreach ([4, 5, 6, 7, 8, 9] as $n) {
    $lents[$n] = tr_client_creer("Client $n", "client-$n", "+3247000070$n");
    $chez($lents[$n], fn() => $echus([]));
}
tr_q_brut("UPDATE ai_tro_clients SET statut = 'suspendu' WHERE id >= ?", [$lents[4]]);
// le client 1 : le cockpit, pas le module Social (les questions du community manager n'ont pas leur connexion)
$chez($clients[1], fn() => tr_connexion_ecrire('cockpit', "http://127.0.0.1:$pk/consulant_bo/api/cockpit", [], TR_TEST_JETON));
// la panne du client 2 : plus aucun dirigeant actif (le rapport est pour lui : tr_rapport_lancer lève TrSansDirigeant)
$chez($clients[2], fn() => tr_q("UPDATE ai_tro_personnes SET actif = 0 WHERE client_id = ? AND profil = 'pdg'", [tr_client()]));

/** bin/worker.php lancé sans l'attendre, sans shell ; sa sortie et ses erreurs dans un même fichier (comme le cron). */
$lancer = function (array $args) use ($tmp, $worker): array {
    static $n = 0;
    $fichier = "$tmp/sortie-" . ++$n . '.txt';
    $f = fopen($fichier, 'w');
    $p = proc_open(array_merge([PHP_BINARY, $worker], $args), [0 => ['file', '/dev/null', 'r'], 1 => $f, 2 => $f], $tuyaux);
    fclose($f);
    return ['proc' => $p, 'fichier' => $fichier];
};
/** Attend sa fin : ['code' => sa sortie, 'sortie' => ce qu'il a écrit]. */
$fin = fn(array $l): array => ['code' => proc_close($l['proc']), 'sortie' => (string) file_get_contents($l['fichier'])];
$passage = fn(array $args = ['rapports']): array => $fin($lancer($args));
$deuxPassagesEnMemeTemps = function () use ($lancer, $fin): array {
    $a = $lancer(['rapports']); $b = $lancer(['rapports']);
    return [$fin($a), $fin($b)];
};
/** Les rapports partis, client par client (une question « rapport » chacun) ; un client sans rapport n'y est pas. */
$rapportsPartis = fn(): array => array_map('intval', array_column(tr_tous_brut("SELECT client_id, COUNT(*) AS n FROM ai_tro_questions WHERE genre = 'rapport' GROUP BY client_id ORDER BY client_id"), 'n', 'client_id'));
$journalClient = fn(int $c, string $f): string => (string) @file_get_contents("$don/clients/$c/journaux/$f");
/** Le processus qui tient (ou a tenu en dernier) un verrou : le numéro écrit dans son fichier. */
$pidDuVerrou = fn(string $nom): int => (int) @file_get_contents("$don/verrous/$nom.lock");
$pidsDesClients = fn(): array => array_map(fn(int $c): int => $pidDuVerrou("rapports.$c"), array_values($clients));
/** $f avec la durée maximale d'un client raccourcie à $s secondes (TROOPER_CRON_DUREE_MAX, pour ce test seulement). */
$avecDureeMax = function (int $s, callable $f) {
    putenv("TROOPER_CRON_DUREE_MAX=$s");
    try { return $f(); } finally { putenv('TROOPER_CRON_DUREE_MAX'); }
};
/** Le cockpit du client $c : une prise sur $pl qui accepte et ne répond jamais (le cron y lit les humeurs, la projection,
 *  les contrôles : son processus attend). */
$cockpitMuet = fn(int $c) => $chez($c, fn() => tr_connexion_ecrire('cockpit', "http://127.0.0.1:$pl/api/cockpit", [], TR_TEST_JETON));
/** Un passage où le cockpit du client 3 ne répond jamais : ce qu'est devenu le client 3 (« tué » : dit au journal de la
 *  plateforme et dans le sien, son processus arrêté, le passage sans l'attendre). */
$passageAvecClientLent = function () use ($pl, $clients, $cockpitMuet, $passage, $pidDuVerrou, $journalClient): array {
    $prise = @stream_socket_server("tcp://127.0.0.1:$pl", $no, $err);
    if ($prise === false) return ['client_lent' => "port $pl pris : $err"];
    $cockpitMuet($clients[3]);
    $t = microtime(true);
    $r = $passage();
    $duree = microtime(true) - $t;
    $pid = $pidDuVerrou('rapports.' . $clients[3]);
    $vivant = $pid > 0 && is_dir("/proc/$pid");
    fclose($prise);
    $tue = str_contains($r['sortie'], "client {$clients[3]} : tué") && str_contains($journalClient($clients[3], 'rapports.log'), "client {$clients[3]} : tué") && $pid > 0 && !$vivant && $duree < 30;
    return ['client_lent' => $tue ? 'tué' : json_encode(['code' => $r['code'], 'sortie' => $r['sortie'], 'pid' => $pid, 'vivant' => $vivant, 'duree' => round($duree, 1)], JSON_UNESCAPED_UNICODE),
        'passage' => $r];
};
/** Les processus de clients que le passage $ppid fait tourner en ce moment, lus dans /proc : ses enfants dont la commande
 *  est « … worker.php rapports <client> » (rend leurs numéros de client). */
$enfantsDe = function (int $ppid): array {
    $n = [];
    foreach (glob('/proc/[0-9]*/stat') ?: [] as $f) {
        $stat = (string) @file_get_contents($f);
        $apres = strrpos($stat, ')');
        if ($apres === false || (int) (explode(' ', substr($stat, $apres + 2))[1] ?? 0) !== $ppid) continue;
        $cmd = explode("\0", (string) @file_get_contents(dirname($f) . '/cmdline'));
        if (($cmd[2] ?? '') === 'rapports' && ctype_digit($cmd[3] ?? '')) $n[] = (int) $cmd[3];
    }
    return $n;
};

echo "Deux passages en même temps\n";
[$a, $b] = $deuxPassagesEnMemeTemps();
ok('deux passages en même temps : un seul travaille', ($a['code'] === 0 && $b['code'] === 0) && (str_contains($a['sortie'] . $b['sortie'], 'déjà en cours')), json_encode([$a, $b], JSON_UNESCAPED_UNICODE));
ok('… l\'autre le dit en une ligne, rien d\'autre', in_array("rapports : un passage est déjà en cours\n", [$a['sortie'], $b['sortie']], true), json_encode([$a, $b], JSON_UNESCAPED_UNICODE));
$travail = str_contains($a['sortie'], 'déjà en cours') ? $b['sortie'] : $a['sortie'];
ok('chaque rapport échu ne part qu\'une fois (le 1 à Pago Pago, UTC−11, et le 3 à Kiritimati, UTC+14 : chaque processus à son fuseau)',
    $rapportsPartis() === [1 => 1, 3 => 1], json_encode($rapportsPartis()));
ok('la panne du client 2 n\'empêche pas le client 3', $rapportsPartis()[3] === 1);
ok('la panne du client 2 est dans son journal', str_contains($journalClient(2, 'rapports.log'), 'client 2 : en panne')
    && str_contains($journalClient(2, 'rapports.log'), 'client 2 : échec : aucun dirigeant actif pour ce client'), $journalClient(2, 'rapports.log'));
ok('rien du client 2 dans le journal des autres (ni rien d\'autre : le 1, avec son cockpit sans le module Social, a une sortie nette)',
    $journalClient(1, 'rapports.log') === '' && $journalClient(3, 'rapports.log') === '', $journalClient(1, 'rapports.log') . ' / ' . $journalClient(3, 'rapports.log'));
ok('au journal de la plateforme, une ligne neutre pour le 2 (« client 2 : en panne », sans la cause) ; le 1 et le 3 disent leur passage',
    str_contains($travail, "client 2 : en panne\n") && !str_contains($travail, 'dirigeant') && preg_match('/^client 1 : rapports : /m', $travail) === 1
    && preg_match('/^client 3 : rapports : /m', $travail) === 1, $travail);
ok('un processus par client', count(array_unique($pidsDesClients())) === 3, json_encode($pidsDesClients()));
ok('… chacun à part du passage (le processus du cron)', !in_array(0, $pidsDesClients(), true) && !in_array($pidDuVerrou('rapports'), $pidsDesClients(), true) && $pidDuVerrou('rapports') > 0,
    json_encode([$pidDuVerrou('rapports'), $pidsDesClients()]));
ok('les verrous hors de tout dossier de client : <donnees>/verrous/', is_file("$don/verrous/rapports.lock") && is_file("$don/verrous/rapports.1.lock") && !glob("$don/clients/*/verrous"));

echo "Un client trop long\n";
// Il a un rapport échu (le directeur financier) : sa consigne lit les humeurs du poste au cockpit, qui ne répond pas ; le
// processus est tué pendant qu'il le prépare (relecture, tour 1 : la question « rapport » restait en cours sans mission,
// une de plus à chaque passage).
$chez($clients[3], fn() => $echus(['directeur-financier']));
$orphelins = fn(): array => array_map('intval', array_column(tr_tous_brut("SELECT id FROM ai_tro_questions WHERE genre = 'rapport' AND statut = 'en_cours'
    AND (mission_id IS NULL OR mission_id = 0) ORDER BY id"), 'id'));
$lent = $avecDureeMax(1, fn() => $passageAvecClientLent());
ok('un client trop long est arrêté', $lent['client_lent'] === 'tué', $lent['client_lent']);
$fait = $chez($clients[3], fn() => tr_reglage('rapports.dernier.directeur-financier'));
ok('… tué pendant qu\'il préparait un rapport échu : aucune question « rapport » en cours sans mission, rien de marqué fait', $orphelins() === [] && $fait === null
    && ($rapportsPartis()[$clients[3]] ?? 0) === 1, json_encode([$orphelins(), $fait, $rapportsPartis()]));
$chez($clients[3], fn() => tr_q("UPDATE ai_tro_connexions SET actif = 0 WHERE client_id = ? AND type = 'cockpit'", [tr_client()]));   // sa prise est fermée
$r = $passage(['rapports', (string) $clients[3]]);
ok('… son verrou rendu : le passage suivant le reprend', $r['code'] === 0 && preg_match('/^rapports : /m', $r['sortie']) === 1 && !str_contains($r['sortie'], 'déjà en cours'), json_encode($r, JSON_UNESCAPED_UNICODE));
ok('… et son rapport échu part alors, une fois, avec sa mission', str_contains($r['sortie'], 'directeur-financier lancé') && $rapportsPartis()[$clients[3]] === 2 && $orphelins() === [],
    json_encode([$r, $rapportsPartis(), $orphelins()], JSON_UNESCAPED_UNICODE));

echo "Le verrou d'un client tenu ailleurs (son processus d'un passage précédent, toujours là)\n";
$chez($clients[1], fn() => $echus(['directeur-financier']));   // un autre rapport échu chez le 1
$v = @fopen("$don/verrous/rapports.{$clients[1]}.lock", 'c');
$pris = !is_resource($v) || !flock($v, LOCK_EX | LOCK_NB);   // tenu par ce test, comme par un processus resté d'avant
$r = $passage();
$seul = $passage(['rapports', (string) $clients[1]]);
ok('le client 1 n\'est pas fait deux fois : son processus sort à 0 sans rien faire ni rien écrire, le passage continue', !$pris && $r['code'] === 0 && $seul === ['code' => 0, 'sortie' => '']
    && !str_contains($r['sortie'], "client {$clients[1]} ") && preg_match('/^client 3 : rapports : /m', $r['sortie']) === 1 && $rapportsPartis()[1] === 1
    && $journalClient($clients[1], 'rapports.log') === '', json_encode([$r, $seul, $rapportsPartis()], JSON_UNESCAPED_UNICODE));
if (is_resource($v)) { flock($v, LOCK_UN); fclose($v); }
$r = $passage(['rapports', (string) $clients[1]]);
ok('… rendu, il travaille : son rapport échu part', $r['code'] === 0 && $rapportsPartis()[1] === 2, json_encode([$r, $rapportsPartis()], JSON_UNESCAPED_UNICODE));

echo "Le plafond : jamais plus de " . TR_CRON_PARALLELE . " processus de clients à la fois\n";
// Les six clients de plus, actifs et lents (leur cockpit ne répond jamais) ; le 9 est suspendu pendant le passage, dès le
// premier processus de client vu (la liste des clients est alors lue), donc avant son tour (le dernier) : décision P1.
$prise = @stream_socket_server("tcp://127.0.0.1:$pl", $no, $err);
tr_q_brut("UPDATE ai_tro_clients SET statut = 'actif' WHERE id >= ?", [$lents[4]]);
foreach ($lents as $c) $cockpitMuet($c);
$suspendu = $lents[9];
$mesure = $avecDureeMax(3, function () use ($lancer, $enfantsDe, $suspendu): array {
    $l = $lancer(['rapports']);
    $st = proc_get_status($l['proc']);
    [$plus, $vus, $pose, $t] = [0, [], false, microtime(true)];
    while ($st['running'] && microtime(true) - $t < 90) {
        $en = $enfantsDe((int) $st['pid']);
        $plus = max($plus, count($en));
        foreach ($en as $c) $vus[$c] = true;
        if ($en && !$pose) { tr_q_brut("UPDATE ai_tro_clients SET statut = 'suspendu' WHERE id = ?", [$suspendu]); $pose = true; }
        usleep(20000);
        $st = proc_get_status($l['proc']);
    }
    $code = $st['running'] ? null : $st['exitcode'];
    if ($st['running']) proc_terminate($l['proc'], 9);
    proc_close($l['proc']);
    ksort($vus);
    return ['plus' => $plus, 'vus' => array_keys($vus), 'pose' => $pose, 'code' => $code, 'sortie' => (string) file_get_contents($l['fichier']), 'duree' => round(microtime(true) - $t, 1)];
});
if (is_resource($prise)) fclose($prise);
$tues = array_map(fn(int $n): string => "client {$lents[$n]} : tué après 3 s", [4, 5, 6, 7, 8]);
ok('compté dans /proc pendant le passage : jamais plus de 4 processus de clients à la fois, et 4 atteints', $mesure['plus'] === 4, json_encode($mesure, JSON_UNESCAPED_UNICODE));
ok('… les cinq lents ont tous tourné (le cinquième quand une place s\'est libérée), chacun tué au bout de 3 s, le passage à 0',
    $prise !== false && $mesure['code'] === 0 && !array_diff(array_map(fn(int $n): int => $lents[$n], [4, 5, 6, 7, 8]), $mesure['vus'])
    && !array_filter($tues, fn(string $l): bool => !str_contains($mesure['sortie'], "$l\n")), json_encode($mesure, JSON_UNESCAPED_UNICODE));
$j9 = $journalClient($suspendu, 'rapports.log');
$ailleurs = array_values(array_filter(glob("$don/clients/*/journaux/*") ?: [], fn(string $f): bool => !str_starts_with($f, "$don/clients/$suspendu/")
    && str_contains((string) file_get_contents($f), "client $suspendu ")));
ok('un client suspendu entre la liste et son tour (le 9) : « client 9 : en panne » à la plateforme, « client absent ou suspendu » dans son journal, dans aucun autre',
    $mesure['pose'] && str_contains($mesure['sortie'], "client $suspendu : en panne\n") && str_contains($j9, "client $suspendu : en panne (sortie 1)")
    && str_contains($j9, "client $suspendu : client absent ou suspendu") && $ailleurs === [], json_encode([$mesure['sortie'], $j9, $ailleurs], JSON_UNESCAPED_UNICODE));
ok('une sortie nette : après tous ces passages, rien au journal du 1 (fini à chaque fois) ; au journal du 3, seulement le passage où il a été tué',
    $journalClient($clients[1], 'rapports.log') === '' && preg_match('/\A(?:\S+ \S+ · client 3 : tué après 1 s\n)+\z/', $journalClient($clients[3], 'rapports.log')) === 1,
    $journalClient($clients[1], 'rapports.log') . ' / ' . $journalClient($clients[3], 'rapports.log'));

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
