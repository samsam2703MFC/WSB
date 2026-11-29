<?php
// ============================================================================
//  e2e_czat.php — « Czat z Troopem » : la requête à Claude, la réponse, les replis.
//
//  Aucun appel réseau : le transport est remplacé. Ce qui est démontré :
//   1. LA REQUÊTE : Claude Opus 5.5, effort « low », réponse en JSON contraint,
//      repli serveur sur refus, catalogue en cache, historique en tours alternés.
//   2. LA RÉPONSE est lue ; un refus, une erreur ou un JSON illisible donnent
//      ok=false (la boutique passe alors à la recherche de Troop).
//   3. LES PLAFONDS : par adresse IP et par heure ; le journal garde l'échange.
//  Usage :  php tests/e2e_czat.php
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/czat.php';
$pdo = wsm_bootstrap();
wsm_czat_ensure($pdo);

echo "webshop_mrszoko — end-to-end czat z Troopem\n\n-- zapytanie --\n";
$sys = wsm_czat_system('MyCobotBuddy', 'fr', 'EUR',
    [['id' => 'mcb-rob-5', 'nazwa' => 'Cobot 6 axes', 'cena' => '20 120 €', 'rayon' => 'Cobots', 'opis' => '5 kg']],
    [['nazwa' => 'Soudeur', 'produkty' => ['mcb-rob-10'], 'suma' => '29 360 €']], ['Rendez-vous', 'contact form: /kontakt']);
ok('le système dit la langue et la devise, et interdit d\'inventer', str_contains($sys[0]['text'], 'French') && str_contains($sys[0]['text'], 'EUR') && str_contains($sys[0]['text'], 'Never invent'));
ok('le catalogue est en cache (cache_control sur le dernier bloc stable)', ($sys[1]['cache_control']['type'] ?? '') === 'ephemeral' && str_contains($sys[1]['text'], 'mcb-rob-5 | Cobot 6 axes | 20 120 €'));

$vu = null;
wsm_czat_transport(function (array $body) use (&$vu) {
    $vu = $body;
    return [200, ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode(['odpowiedz' => 'Le cobot 6 axes convient.', 'produkty' => ['mcb-rob-5'], 'rozmowa' => false])]]]];
});
$r = wsm_czat_ai($sys, [['role' => 'assistant', 'text' => 'Bonjour'], ['role' => 'user', 'text' => 'Je veux palettiser'], ['role' => 'user', 'text' => 'des cartons']]);
ok('Claude Opus 5.5, effort low', ($vu['model'] ?? '') === 'claude-opus-5-5' && ($vu['output_config']['effort'] ?? '') === 'low', $vu['model'] ?? null);
ok('réponse en JSON contraint (json_schema strict)', ($vu['output_config']['format']['type'] ?? '') === 'json_schema' && ($vu['output_config']['format']['schema']['additionalProperties'] ?? null) === false);
ok('repli serveur sur refus (fallbacks: default)', ($vu['fallbacks'] ?? '') === 'default');
ok('pas de thinking désactivé, pas de temperature', !isset($vu['thinking']) && !isset($vu['temperature']));
ok('l\'historique commence par l\'utilisateur, tours alternés réunis', count($vu['messages']) === 1 && $vu['messages'][0]['role'] === 'user' && str_contains($vu['messages'][0]['content'], "palettiser\ndes cartons"), $vu['messages']);
ok('la réponse est lue : texte, produits, rappel', $r['ok'] && $r['odpowiedz'] === 'Le cobot 6 axes convient.' && $r['produkty'] === ['mcb-rob-5'] && $r['rozmowa'] === false, $r);

echo "\n-- repli --\n";
foreach ([['refus', [200, ['stop_reason' => 'refusal', 'content' => []]]], ['erreur 529', [529, null]], ['JSON illisible', [200, ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'pas du json']]]]]] as [$nom, $rep]) {
    wsm_czat_transport(fn(array $b) => $rep);
    $x = wsm_czat_ai($sys, [['role' => 'user', 'text' => 'Bonjour']]);
    ok("$nom → ok=false (la boutique passe à la recherche de Troop)", !$x['ok'] && $x['blad'] !== '', $x);
}

echo "\n-- limity i dziennik --\n";
$ip = '2001:db8:' . implode(':', str_split(bin2hex(random_bytes(8)), 4));
for ($i = 0; $i < WSM_CZAT_MAX_IP_H; $i++) wsm_czat_zapisz($pdo, $ip, 'fr', 'q' . $i, 'r', 'regula');
ok('le plafond par IP et par heure s\'applique', wsm_czat_limit_ip($pdo, $ip));
ok('… pas pour une autre adresse', !wsm_czat_limit_ip($pdo, '2001:db8::dead'));
$pdo->prepare("DELETE FROM wsm_czat WHERE ip = ?")->execute([$ip]);

echo "\n" . ($fail === 0 ? "OK — $pass assertions" : "ÉCHEC — $fail sur " . ($pass + $fail)) . "\n";
exit($fail === 0 ? 0 : 1);
