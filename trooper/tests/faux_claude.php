<?php
// Un faux serveur Claude pour les tests (php -S 127.0.0.1:PORT faux_claude.php).
// Il garde chaque requête dans $FAUX_JOURNAL et répond selon le dernier message.
$journal = getenv('FAUX_JOURNAL') ?: sys_get_temp_dir() . '/faux_claude.jsonl';
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$h = function_exists('getallheaders') ? array_change_key_case(getallheaders()) : [];
if ($uri === '/v1/organizations/analytics/cost') {
    header('Content-Type: application/json');
    file_put_contents($journal . '.cout', json_encode(['get' => $_GET, 'beta' => $h['anthropic-beta'] ?? '', 'version' => $h['anthropic-version'] ?? '']) . "\n", FILE_APPEND);
    if (($h['x-api-key'] ?? '') !== 'sk-ant-admin01-test-factice') { http_response_code(401); echo json_encode(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid admin key']]); exit; }
    if (($_GET['page'] ?? '') === 'p2') { echo json_encode(['data' => [['cost' => ['amount' => '250.000000', 'currency' => 'USD']]], 'has_more' => false, 'data_refreshed_at' => '2026-11-28T14:00:00Z']); exit; }
    echo json_encode(['data' => [['cost' => ['amount' => '1250.000000', 'currency' => 'USD']]], 'has_more' => true, 'next_page' => 'p2', 'data_refreshed_at' => '2026-11-28T14:00:00Z']);
    exit;
}
if (($h['x-api-key'] ?? '') !== 'sk-ant-test-cle-factice-123456') { http_response_code(401); echo json_encode(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]); exit; }
if ($uri === '/v1/models') {
    header('Content-Type: application/json');
    echo json_encode(['data' => [['id' => 'claude-opus-5-5'], ['id' => 'claude-sonnet-5-5'], ['id' => 'claude-fable-5-2'], ['id' => 'claude-haiku-5-5'], ['id' => 'claude-opus-4-5-20251101']], 'has_more' => false]);
    exit;
}
$corps = json_decode(file_get_contents('php://input'), true);
file_put_contents($journal, json_encode(['headers' => ['version' => $h['anthropic-version'] ?? '', 'beta' => $h['anthropic-beta'] ?? ''], 'body' => $corps]) . "\n", FILE_APPEND);
header('Content-Type: text/event-stream');
$evt = function (string $t, array $d) { echo "event: $t\ndata: " . json_encode($d, JSON_UNESCAPED_UNICODE) . "\n\n"; @ob_flush(); flush(); };
$msgs = $corps['messages'];
$sys = $corps['system'][0]['text'] ?? '';
$sousagent = str_contains($sys, 'sous-agent de Troop');
// Le dernier message du PDG (hors system) et le dernier résultat d'outil.
$dernierUser = null; $derTool = null;
foreach (array_reverse($msgs) as $m) {
    if ($m['role'] === 'user') { foreach ($m['content'] as $b) { if (($b['type'] ?? '') === 'tool_result') $derTool = $derTool ?? $b; } if ($dernierUser === null) $dernierUser = $m; }
}
$texteUser = '';
foreach ($msgs as $m) if ($m['role'] === 'user') foreach ($m['content'] as $b) if (($b['type'] ?? '') === 'text') $texteUser = $b['text'];
$finiParOutil = end($msgs)['role'] === 'user' && ($msgs[count($msgs) - 1]['content'][0]['type'] ?? '') === 'tool_result';
// Ce soir-là, la vraie API refusait de relire les blocs de la recherche web filtrée : on le rejoue.
if (str_contains($texteUser, 'magasins aujourd')) {
    foreach (array_slice($msgs, 0, -1) as $m) if ($m['role'] === 'assistant' && str_contains(json_encode($m['content']), 'server_tool_use')) {
        http_response_code(400); header('Content-Type: application/json');
        echo json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'source tool `srvtoolu_011VBAeYip2yYd9nwtn4Eo7A` not found for tool use block `srvtoolu_01ARj8h3YRbN45fa8CEjstu4`']]);
        exit;
    }
}
// La règle de la vraie API : un résultat d'outil serveur suit son appel, plus haut dans la conversation ; un bloc lancé par
// du code (« caller ») suit ce code.
$vus = [];
foreach ($msgs as $k => $m) {
    if ($m['role'] !== 'assistant' || !is_array($m['content'])) continue;
    foreach ($m['content'] as $n => $b) {
        if (isset($b['caller']['tool_id']) && !isset($vus[$b['caller']['tool_id']])) {
            http_response_code(400); header('Content-Type: application/json');
            echo json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => "source tool `{$b['caller']['tool_id']}` not found for tool use block `" . ($b['id'] ?? $b['tool_use_id'] ?? '') . "`"]]);
            exit;
        }
        if (($b['type'] ?? '') === 'server_tool_use') $vus[$b['id']] = true;
        elseif (isset($b['tool_use_id']) && ($b['type'] ?? '') !== 'tool_result' && !isset($vus[$b['tool_use_id']])) {
            http_response_code(400); header('Content-Type: application/json');
            echo json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => "messages.$k.content.$n: unexpected `tool_use_id` found in `{$b['type']}` blocks: {$b['tool_use_id']}. Each `{$b['type']}` block must have a corresponding `server_tool_use` block before it."]]);
            exit;
        }
    }
}
$evt('message_start', ['type' => 'message_start', 'message' => ['id' => 'msg_' . uniqid(), 'type' => 'message', 'role' => 'assistant', 'model' => $corps['model'], 'content' => [], 'stop_reason' => null, 'usage' => ['input_tokens' => 1200, 'output_tokens' => 1, 'cache_read_input_tokens' => 800]]]);
$i = 0;
$texte = function (string $t) use ($evt, &$i) {
    $evt('content_block_start', ['type' => 'content_block_start', 'index' => $i, 'content_block' => ['type' => 'text', 'text' => '']]);
    foreach (mb_str_split($t, 12) as $p) $evt('content_block_delta', ['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'text_delta', 'text' => $p]]);
    $evt('content_block_stop', ['type' => 'content_block_stop', 'index' => $i]); $i++;
};
$pensee = function (string $t) use ($evt, &$i) {
    $evt('content_block_start', ['type' => 'content_block_start', 'index' => $i, 'content_block' => ['type' => 'thinking', 'thinking' => '', 'signature' => '']]);
    $evt('content_block_delta', ['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'thinking_delta', 'thinking' => $t]]);
    $evt('content_block_delta', ['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'signature_delta', 'signature' => 'sig-' . md5($t)]]);
    $evt('content_block_stop', ['type' => 'content_block_stop', 'index' => $i]); $i++;
};
$outil = function (string $nom, array $in) use ($evt, &$i) {
    $evt('content_block_start', ['type' => 'content_block_start', 'index' => $i, 'content_block' => ['type' => 'tool_use', 'id' => 'toolu_' . uniqid(), 'name' => $nom, 'input' => new stdClass()]]);
    $j = json_encode($in ?: new stdClass(), JSON_UNESCAPED_UNICODE);
    foreach (str_split($j, max(1, intdiv(strlen($j), 2) + 1)) as $p) $evt('content_block_delta', ['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'input_json_delta', 'partial_json' => $p]]);
    $evt('content_block_stop', ['type' => 'content_block_stop', 'index' => $i]); $i++;
};
$fin = function (string $stop) use ($evt) {
    $evt('message_delta', ['type' => 'message_delta', 'delta' => ['stop_reason' => $stop, 'stop_sequence' => null], 'usage' => ['output_tokens' => 42]]);
    $evt('message_stop', ['type' => 'message_stop']);
};
// La formation d'un poste (src/formation_postes.php, tr_poste_reviser) : des propositions en JSON ; pas de JSON du tout
// quand une réponse du poste dit « (sans propositions) » (une révision illisible : un refus dit au PDG, lot 2, tâche 6).
if (str_starts_with($sys, 'RÉVISION DE POSTE') && str_contains($texteUser, '(sans propositions)')) { $texte('Je ne vois rien à proposer, tout me semble bien.'); $fin('end_turn'); exit; }
if (str_starts_with($sys, 'RÉVISION DE POSTE')) {
    $texte(json_encode(['fiche' => ['methode' => ['texte' => "1. Même jour de la semaine l'an passé.\n2. Effet clients puis effet panier.", 'raison' => 'les réponses mélangeaient les périodes'],
        'champ_inconnu' => ['texte' => 'x', 'raison' => 'y']], 'lecons' => [['texte' => 'Toujours dire la période comparée.', 'raison' => 'manquait dans 3 réponses'], ['texte' => str_repeat('trop long ', 100), 'raison' => 'z']]], JSON_UNESCAPED_UNICODE));
    $fin('end_turn'); exit;
}
// La recherche web qui fait tourner du code chez Anthropic : une pause (pause_turn), puis la reprise.
$derMsg = end($msgs);
if (!$sousagent && str_contains($texteUser, 'cherche sur le web')) {
    $enPause = $derMsg['role'] === 'assistant' && (end($derMsg['content'])['type'] ?? '') === 'server_tool_use';
    if (!$enPause && !str_contains(json_encode($msgs), 'code_execution_tool_result')) {
        $evt('content_block_start', ['type' => 'content_block_start', 'index' => $i, 'content_block' => ['type' => 'server_tool_use', 'id' => 'srvtoolu_faux01', 'name' => 'code_execution', 'input' => new stdClass()]]);
        $evt('content_block_delta', ['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{"code":"print(1)"}']]);
        $evt('content_block_stop', ['type' => 'content_block_stop', 'index' => $i]); $i++;
        $fin('pause_turn'); exit;
    }
    if ($enPause) {
        $evt('content_block_start', ['type' => 'content_block_start', 'index' => $i, 'content_block' => ['type' => 'code_execution_tool_result', 'tool_use_id' => end($derMsg['content'])['id'], 'content' => ['type' => 'code_execution_result', 'stdout' => '1', 'stderr' => '', 'return_code' => 0]]]);
        $evt('content_block_stop', ['type' => 'content_block_stop', 'index' => $i]); $i++;
        $texte('[[content]] Trouvé sur le web, chef.'); $fin('end_turn'); exit;
    }
}
if ($sousagent) {
    $outils = array_column($corps['tools'], 'name');
    // Un sous-agent qui tourne longtemps (tests/console.php : la suspension d'un client l'arrête, celui d'un autre client
    // continue) : une seconde par tour, un outil à chaque fois, jamais de rapport.
    if (str_contains($texteUser, 'tourne longtemps')) { sleep(1); $outil('lister_depots', []); $fin('tool_use'); exit; }
    // Un rapport de poste (src/rapports.php) : lit, joint un graphique, rend son rapport, son résumé et son bilan.
    if (str_contains(json_encode($msgs, JSON_UNESCAPED_UNICODE), 'Rédige ton RAPPORT')) {
        $faits = json_encode($msgs, JSON_UNESCAPED_UNICODE);
        if (!$finiParOutil) { $outil('lister_depots', []); $fin('tool_use'); }
        elseif (in_array('graphique', $outils, true) && !str_contains($faits, 'Graphique #')) {
            $outil('graphique', ['type' => 'courbe', 'titre' => 'Posts de la semaine', 'etiquettes' => ['lun', 'mar'], 'series' => [['nom' => 'Posts', 'role' => 'realise', 'valeurs' => [2, 3]]]]); $fin('tool_use');
        } else { $outil('rendre_rapport', ['rapport' => "## Bilan\nTout est répondu.\n## Actions\n- Poster jeudi.", 'resume' => 'Semaine propre, chef : tout est répondu.', 'bilan' => 2]); $fin('tool_use'); }
        exit;
    }
    // Un sous-agent qui lit le cockpit de SON client (tests/isolement.php) : la liste des magasins, marquée qui=sous-agent
    // pour la retrouver dans le journal du faux cockpit, puis son rapport.
    if (str_contains($texteUser, 'lis le cockpit') && in_array('cockpit_lire', $outils, true)) {
        if (!$finiParOutil) { $outil('cockpit_lire', ['chemin' => '/stores', 'parametres' => ['qui' => 'sous-agent']]); $fin('tool_use'); }
        else { $outil('rendre_rapport', ['rapport' => "## Cockpit\nLu : " . mb_substr(is_string($derTool['content'] ?? null) ? $derTool['content'] : 'ok', 0, 200), 'resume' => 'Cockpit lu, chef.']); $fin('tool_use'); }
        exit;
    }
    if (!$finiParOutil) { $pensee('Je regarde les dépôts.'); $outil('lister_depots', []); $fin('tool_use'); }
    elseif (in_array('enregistrer_audit', $outils, true) && !str_contains(json_encode($msgs), 'enregistr')) { $outil('enregistrer_audit', ['depot' => 'acme/boutique', 'resume' => 'La boutique en ligne.', 'audit' => "## Audit\n- ok", 'api' => [['nom' => 'Stripe', 'role' => 'paiements']]]); $fin('tool_use'); }
    else { $outil('rendre_rapport', ['rapport' => "## Rapport\nTout est vérifié.", 'resume' => 'Rien de grave, chef. Trois points à surveiller.']); $fin('tool_use'); }
    exit;
}
if ($finiParOutil) {
    $r = $derTool['content'] ?? '';
    $texte("[[fier]][[voix:parle]] C'est fait, chef : " . (is_string($r) ? mb_substr($r, 0, 60) : 'ok') . "\n[[ecran]]\n## Détail\n- fait [[choix: Oui | Plus tard]]");
    $fin('end_turn'); exit;
}
// Une question pour un rôle (29/11/2026) : le directeur financier répond, content.
if (str_contains($texteUser, "chiffre d'affaires")) { $texte("[[content]][[role:directeur-financier]][[bilan:h2]] Le chiffre d'affaires monte de 6 % sur l'an passé, chef."); $fin('end_turn'); exit; }
if (str_contains($texteUser, 'note')) { $pensee('Le PDG veut noter une idée.'); $texte('[[memorise]] Je note.'); $outil('noter', ['genre' => 'idee', 'titre' => 'Abonnement fleurs', 'contenu' => 'Un abonnement mensuel, idée du PDG.']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'mission cockpit')) { $outil('lancer_mission', ['titre' => 'Lire le cockpit', 'consigne' => 'Lire le cockpit', 'sous_taches' => [['titre' => 'Magasins', 'consigne' => 'lis le cockpit : la liste des magasins'], ['titre' => 'Encore', 'consigne' => 'lis le cockpit : la liste, encore']]]); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'mission')) { $outil('lancer_mission', ['titre' => 'Vérifier les dépôts', 'consigne' => 'Tout vérifier', 'sous_taches' => [['titre' => 'A', 'consigne' => 'regarde A'], ['titre' => 'B', 'consigne' => 'regarde B']]]); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'brefs')) { $outil('affiner_caractere', ['type' => 'caractere', 'cle' => 'oral', 'texte' => 'Une phrase au plus.', 'raison' => 'le PDG a dit : sois plus bref']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'refus')) { $fin('refusal'); exit; }
if (str_contains($texteUser, 'lis le marketing')) { $outil('cockpit_lire', ['chemin' => '/marketing/mesure', 'parametres' => ['mois' => '2026-11']]); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'lance le cron marketing')) { $outil('cockpit_lire', ['chemin' => '/marketing/newsletter/cron']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'liste des magasins')) { $outil('cockpit_lire', ['chemin' => '/stores']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'ventes de la semaine')) { $outil('cockpit_lire', ['chemin' => '/ventes/semaine', 'parametres' => ['shop' => '12']]); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'calendrier du module')) { $outil('marketing_module_lire', ['chemin' => '/campaigns/calendar']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'site public')) { $outil('landing_lire', ['route' => 'seasons']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'ouvre le coffre')) { $outil('cockpit_lire', ['chemin' => '/coffre/documents']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'lis la formation')) { $outil('formation_lire', ['chemin' => '/formation/sop/liste']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'écris la SOP')) { $outil('formation_ecrire', ['methode' => 'POST', 'chemin' => '/formation/sop/fiche', 'corps' => ['titre' => 'Ouvrir la caisse'], 'pourquoi' => 'nouvelle SOP caisse']); $fin('tool_use'); exit; }
// Une affiche A4 au design system (tests/isolement.php) : sa palette, une famille générique, le logo foncé.
if (str_contains($texteUser, "fais l'affiche")) {
    $outil('preparer_affiche', ['titre' => 'Fermé lundi', 'visuel' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1240 1754"><rect width="1240" height="1754" fill="#F5EFE4"/>'
        . '<text x="620" y="700" text-anchor="middle" font-family="sans-serif" font-size="110" fill="#8D1D2C">FERMÉ</text><image href="logo-fonce" x="470" y="1560" width="300" height="51"/></svg>']);
    $fin('tool_use'); exit;
}
if (str_contains($texteUser, 'supprime la compétence')) { $outil('formation_ecrire', ['methode' => 'DELETE', 'chemin' => '/formation/competences/12', 'pourquoi' => 'compétence en double']); $fin('tool_use'); exit; }
$texte('[[salut]] Salut chef ! Moteurs chauds.');
$fin('end_turn');
