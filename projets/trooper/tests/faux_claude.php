<?php
// Un faux serveur Claude pour les tests (php -S 127.0.0.1:PORT faux_claude.php).
// Il garde chaque requête dans $FAUX_JOURNAL et répond selon le dernier message.
$journal = getenv('FAUX_JOURNAL') ?: sys_get_temp_dir() . '/faux_claude.jsonl';
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$h = function_exists('getallheaders') ? array_change_key_case(getallheaders()) : [];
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
if ($sousagent) {
    $outils = array_column($corps['tools'], 'name');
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
if (str_contains($texteUser, 'note')) { $pensee('Le PDG veut noter une idée.'); $texte('[[memorise]] Je note.'); $outil('noter', ['genre' => 'idee', 'titre' => 'Abonnement fleurs', 'contenu' => 'Un abonnement mensuel, idée du PDG.']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'mission')) { $outil('lancer_mission', ['titre' => 'Vérifier les dépôts', 'consigne' => 'Tout vérifier', 'sous_taches' => [['titre' => 'A', 'consigne' => 'regarde A'], ['titre' => 'B', 'consigne' => 'regarde B']]]); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'brefs')) { $outil('affiner_caractere', ['type' => 'caractere', 'cle' => 'oral', 'texte' => 'Une phrase au plus.', 'raison' => 'le PDG a dit : sois plus bref']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'refus')) { $fin('refusal'); exit; }
if (str_contains($texteUser, 'lis le marketing')) { $outil('cockpit_lire', ['chemin' => '/marketing/mesure', 'parametres' => ['mois' => '2026-11']]); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'lance le cron marketing')) { $outil('cockpit_lire', ['chemin' => '/marketing/newsletter/cron']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'ventes de la semaine')) { $outil('cockpit_lire', ['chemin' => '/ventes/semaine', 'parametres' => ['shop' => '12']]); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'calendrier du module')) { $outil('marketing_module_lire', ['chemin' => '/campaigns/calendar']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'site public')) { $outil('landing_lire', ['route' => 'seasons']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'ouvre le coffre')) { $outil('cockpit_lire', ['chemin' => '/coffre/documents']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'lis la formation')) { $outil('formation_lire', ['chemin' => '/formation/sop/liste']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'écris la SOP')) { $outil('formation_ecrire', ['methode' => 'POST', 'chemin' => '/formation/sop/fiche', 'corps' => ['titre' => 'Ouvrir la caisse'], 'pourquoi' => 'nouvelle SOP caisse']); $fin('tool_use'); exit; }
if (str_contains($texteUser, 'supprime la compétence')) { $outil('formation_ecrire', ['methode' => 'DELETE', 'chemin' => '/formation/competences/12', 'pourquoi' => 'compétence en double']); $fin('tool_use'); exit; }
$texte('[[salut]] Salut chef ! Moteurs chauds.');
$fin('end_turn');
