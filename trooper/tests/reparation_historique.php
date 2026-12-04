<?php
// L'historique cassé du 28/11/2026 (5 appels d'outils restés sans réponse : l'API refusait toute la suite).
// php trooper/tests/reparation_historique.php
declare(strict_types=1);
define('TROOPER', 1);
require __DIR__ . '/../src/claude.php';
require __DIR__ . '/../src/agent.php';
if (!function_exists('tr_sans_secret')) { function tr_sans_secret(string $s): string { return $s; } }
$ok = 0; $ko = 0;
$v = function (bool $c, string $q) use (&$ok, &$ko) { echo ($c ? '  ✓ ' : '  ✗ ') . $q . "\n"; $c ? $ok++ : $ko++; };
$tu = fn(string $id) => (object) ['type' => 'tool_use', 'id' => $id, 'name' => 'x', 'input' => new stdClass()];
$tr = fn(string $id) => (object) ['type' => 'tool_result', 'tool_use_id' => $id, 'content' => 'ok'];
$tx = fn(string $t) => (object) ['type' => 'text', 'text' => $t];
$r = tr_messages_reparer([
    (object) ['role' => 'user', 'content' => [$tx('q1')]],
    (object) ['role' => 'system', 'content' => 'ctx'],
    (object) ['role' => 'assistant', 'content' => [$tu('a')]],
    (object) ['role' => 'user', 'content' => [$tr('a')]],
    (object) ['role' => 'assistant', 'content' => [$tu('b'), $tu('c'), $tu('d')]],
    (object) ['role' => 'user', 'content' => null],
    (object) ['role' => 'user', 'content' => [$tx('q2')]],
    (object) ['role' => 'system', 'content' => 'ctx2'],
    (object) ['role' => 'assistant', 'content' => [$tu('e')]],
    (object) ['role' => 'system', 'content' => 'ctx3'],
    (object) ['role' => 'user', 'content' => [$tr('zzz'), $tx('q3')]],
    (object) ['role' => 'assistant', 'content' => [$tu('f')]],
]);
// Règle de l'API : chaque tool_use a son tool_result dans le message suivant, et aucun tool_result sans appel.
$bon = true;
foreach ($r as $i => $m) {
    if ($m->role !== 'assistant') continue;
    $ids = array_map(fn($b) => $b->id, array_filter((array) $m->content, fn($b) => $b->type === 'tool_use'));
    if (!$ids || $i === count($r) - 1) continue;
    $suiv = $r[$i + 1];
    $res = $suiv->role === 'user' && is_array($suiv->content) ? array_map(fn($b) => $b->tool_use_id, array_filter($suiv->content, fn($b) => $b->type === 'tool_result')) : [];
    if (array_diff($ids, $res)) $bon = false;
}
$v($bon, 'chaque appel d\'outil a sa réponse dans le message suivant');
$orph = 0; foreach ($r as $m) if (is_array($m->content)) foreach ($m->content as $b) if (($b->type ?? '') === 'tool_result' && $b->tool_use_id === 'zzz') $orph++;
$v($orph === 0, 'les réponses sans appel sont retirées');
$v(end($r)->role === 'assistant', 'le dernier message en attente est laissé à la reprise');
// Règle de l'API : un message system précède une réponse assistant, ou finit la liste.
$sysOk = function (array $r): bool { foreach ($r as $i => $m) if ($m->role === 'system' && $i < count($r) - 1 && $r[$i + 1]->role !== 'assistant') return false; return true; };
$v($sysOk($r), 'chaque contexte system précède une réponse');
// Le cas du téléphone (15:55) : deux tours refusés par l'API, chacun a laissé sa question et son contexte.
$r2 = tr_messages_reparer([
    (object) ['role' => 'user', 'content' => [$tx('q1')]],
    (object) ['role' => 'system', 'content' => 'ctx1'],
    (object) ['role' => 'assistant', 'content' => [$tu('a')]],
    (object) ['role' => 'user', 'content' => [$tr('a')]],
    (object) ['role' => 'assistant', 'content' => [$tu('b'), $tu('c')]],
    (object) ['role' => 'user', 'content' => [$tx('q2')]],
    (object) ['role' => 'system', 'content' => 'ctx2'],
    (object) ['role' => 'user', 'content' => [$tx('q3')]],
    (object) ['role' => 'system', 'content' => 'ctx3'],
]);
$v($sysOk($r2) && end($r2)->role === 'system' && end($r2)->content === "ctx2\n\nctx3", 'les contextes laissés par des tours refusés sont regroupés à la fin');
$v($r2[5]->role === 'user' && $r2[5]->content[0]->type === 'tool_result' && $r2[6]->content[0]->text === 'q3', 'les questions restent dans l\'ordre, après les réponses d\'outils');
$r3 = tr_messages_reparer([(object) ['role' => 'user', 'content' => [$tx('q')]], (object) ['role' => 'system', 'content' => 'c'], (object) ['role' => 'user', 'content' => [$tx('q2')]], (object) ['role' => 'system', 'content' => 'c2'], (object) ['role' => 'assistant', 'content' => [$tx('r')]]]);
$v($sysOk($r3) && $r3[2]->role === 'system' && $r3[3]->role === 'assistant', 'un contexte en attente passe juste avant la réponse suivante');
$v(tr_messages_reparer($r) == $r, 'la réparation ne change plus rien une seconde fois');
$j = json_encode([['type' => 'tool_result', 'content' => "abc\xC3"]], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
$v($j !== false, 'un résultat en UTF-8 invalide s\'enregistre quand même');

// L'erreur du 28/11/2026 au soir : « messages.3.content.0: unexpected tool_use_id found in code_execution_tool_result
// blocks » — la suite d'un tour en pause rangée comme une deuxième réponse.
$su = fn(string $id) => (object) ['type' => 'server_tool_use', 'id' => $id, 'name' => 'code_execution', 'input' => new stdClass()];
$ce = fn(string $id) => (object) ['type' => 'code_execution_tool_result', 'tool_use_id' => $id, 'content' => (object) ['type' => 'code_execution_result', 'stdout' => 'ok']];
$pairesOk = function (array $r): bool {   // la règle de l'API : chaque résultat serveur suit son appel dans la même réponse
    foreach ($r as $m) {
        if ($m->role !== 'assistant' || !is_array($m->content)) continue;
        $vus = [];
        foreach ($m->content as $b) {
            if (($b->type ?? '') === 'server_tool_use') $vus[$b->id] = true;
            elseif (tr_resultat_serveur($b) && !isset($vus[$b->tool_use_id])) return false;
        }
    }
    return true;
};
$r4 = tr_messages_reparer([
    (object) ['role' => 'user', 'content' => [$tx('cherche')]],
    (object) ['role' => 'system', 'content' => 'ctx'],
    (object) ['role' => 'assistant', 'content' => [$su('srvtoolu_A')]],
    (object) ['role' => 'assistant', 'content' => [$ce('srvtoolu_A'), $tx('trouvé')]],
    (object) ['role' => 'user', 'content' => [$tx('et ensuite ?')]],
    (object) ['role' => 'system', 'content' => 'ctx2'],
]);
$v($pairesOk($r4) && count(array_filter($r4, fn($m) => $m->role === 'assistant')) === 1 && count($r4[2]->content) === 3, 'deux réponses de Troop à la suite (suite d\'une pause) : fusionnées, le résultat suit son appel');
$r5 = tr_messages_reparer([
    (object) ['role' => 'user', 'content' => [$tx('q')]],
    (object) ['role' => 'assistant', 'content' => [$ce('srvtoolu_X'), $tx('r')]],
    (object) ['role' => 'user', 'content' => [$tx('q2')]],
    (object) ['role' => 'assistant', 'content' => [$su('srvtoolu_Y'), $tx('coupé')]],
    (object) ['role' => 'user', 'content' => [$tx('q3')]],
    (object) ['role' => 'assistant', 'content' => [$su('srvtoolu_Z')]],
]);
$v($pairesOk($r5) && count($r5[1]->content) === 1 && count($r5[3]->content) === 1, 'un résultat sans appel, un appel resté sans résultat : retirés');
$v(($r5[5]->content[0]->type ?? '') === 'server_tool_use', 'le dernier tour en pause garde son appel : le serveur le reprend');
// Le cas du serveur (diagnostic du 28/11/2026) : le code de la recherche web filtrée continue d'un tour à l'autre.
$cu = fn(string $id) => (object) ['type' => 'tool_use', 'id' => $id, 'name' => 'cockpit_lire', 'input' => new stdClass()];
$ws = fn(string $id, string $src) => (object) ['type' => 'server_tool_use', 'id' => $id, 'name' => 'web_search', 'input' => new stdClass(), 'caller' => (object) ['type' => 'code_execution_20260120', 'tool_id' => $src]];
$wr = fn(string $id, string $src) => (object) ['type' => 'web_search_tool_result', 'tool_use_id' => $id, 'content' => [], 'caller' => (object) ['type' => 'code_execution_20260120', 'tool_id' => $src]];
$r6 = tr_messages_reparer([
    (object) ['role' => 'user', 'content' => [$tx('les magasins ?')]],
    (object) ['role' => 'assistant', 'content' => [(object) ['type' => 'thinking', 'thinking' => '', 'signature' => 's'], $su('srvtoolu_CODE'), $cu('toolu_c1')]],
    (object) ['role' => 'user', 'content' => [$tr('toolu_c1')]],
    (object) ['role' => 'assistant', 'content' => [$ws('srvtoolu_WEB', 'srvtoolu_CODE'), $wr('srvtoolu_WEB', 'srvtoolu_CODE'), $ce('srvtoolu_CODE'), $tx('voilà')]],
    (object) ['role' => 'user', 'content' => [$tx('et demain ?')]],
]);
$v(count($r6[1]->content) === 3 && count($r6[3]->content) === 4, 'le code qui continue d\'un tour à l\'autre : son appel, ses recherches et son résultat sont gardés');
$r7 = tr_messages_reparer([
    (object) ['role' => 'user', 'content' => [$tx('q')]],
    (object) ['role' => 'assistant', 'content' => [$ws('srvtoolu_W2', 'srvtoolu_ABSENT'), $wr('srvtoolu_W2', 'srvtoolu_ABSENT'), $tx('r')]],
    (object) ['role' => 'user', 'content' => [$tx('q2')]],
]);
$v(count($r7[1]->content) === 1 && $r7[1]->content[0]->type === 'text', 'une recherche lancée par un code absent de l\'historique est retirée (avant : « source tool … not found »)');
// Le relais (fallback) : la règle de la documentation
$fb = (object) ['type' => 'fallback', 'from' => (object) ['model' => 'claude-fable-5-2'], 'to' => (object) ['model' => 'claude-opus-5']];
$th = (object) ['type' => 'thinking', 'thinking' => '', 'signature' => 's'];
$c1 = tr_contenu_rejouable([$th, $su('srvtoolu_P'), $ce('srvtoolu_P'), $su('srvtoolu_Q'), $tx('avant'), $fb, $tx('après')]);
$v(array_map(fn($b) => $b->type . (isset($b->id) ? ':' . $b->id : (isset($b->tool_use_id) ? ':' . $b->tool_use_id : '')), $c1)
    === ['server_tool_use:srvtoolu_P', 'code_execution_tool_result:srvtoolu_P', 'text', 'fallback', 'text'], 'relais : la paire serveur reste, la réflexion et l\'appel sans résultat partent, le relais à sa place');
$c2 = tr_contenu_rejouable([$su('srvtoolu_R'), $fb, $ce('srvtoolu_R'), $tx('fin')]);
$v(count($c2) === 4, 'relais : un appel avant la frontière et son résultat après restent ensemble');

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
