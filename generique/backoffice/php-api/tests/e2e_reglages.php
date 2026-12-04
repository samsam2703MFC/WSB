<?php
// ============================================================================
//  e2e_reglages.php, réglages fins par niveau, plafond et seuils d'humeur.
//  Base SQLite temporaire. Usage : php tests/e2e_reglages.php
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$tmp = sys_get_temp_dir() . '/wsm-agenci-' . getmypid();
@mkdir("$tmp/media", 0775, true);
putenv("WSM_SQLITE_PATH=$tmp/base.sqlite");
putenv('WSM_DB_ENGINE=sqlite');
putenv("WSM_MEDIA_DIR=$tmp/media");
putenv("WSM_DATA_DIR=$tmp");
register_shutdown_function(fn() => shell_exec('rm -rf ' . escapeshellarg($tmp)));

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/delivery.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/katalog.php';
require_once dirname(__DIR__) . '/shop.php';
require_once dirname(__DIR__) . '/mail.php';
require_once dirname(__DIR__) . '/agenci.php';
wsm_config_overlay(['shop_url' => 'https://trooper.test/shop', 'anthropic_api_key' => '']);
$pdo = wsm_bootstrap();
wsm_mail_transport(function (array $m) { return [true, '']; });

wsm_ai_pret($pdo);
$racine = dirname(__DIR__, 4);
$base = "$racine/webshops/trooper-agents/katalog";
$k = json_decode((string) file_get_contents("$base/katalog.json"), true);
$b = wsm_katalog_import($pdo, $k, $base);
ok('catalogue Trooper importé', !empty($b['ok']), $b);

echo "webshop, end-to-end réglages par niveau (Trooper)\n\n";

$idA = wsm_ai_firma_creer($pdo, 'Atelier A', 'a@reglages.test', 'essai');
$idB = wsm_ai_firma_creer($pdo, 'Atelier B', 'b@reglages.test', 'essai');
$fA = wsm_ai_firma($pdo, $idA); $mA = wsm_ai_membre($pdo, $idA, 'a@reglages.test');
$pdo->exec("UPDATE wsm_ai_agents SET credits_mois = 300 WHERE kod = 'acheteur'");
$pidA = wsm_ai_poste_assurer($pdo, $idA, 'acheteur', 'essai', 300);
$pidB = wsm_ai_poste_assurer($pdo, $idB, 'acheteur', 'essai', 300);
$pA = wsm_ai_poste($pdo, $idA, $pidA);
$pB = wsm_ai_poste($pdo, $idB, $pidB);
ok('deux postes de l\'agent acheteur', $pA !== null && $pB !== null);

echo "-- 1. seuils : résolution --\n";
$r = wsm_ai_reglage($pdo, 'seuils', 'acheteur', $pidA);
ok('sans réglage : source domyślne', $r['source'] === 'domyślne', $r);
ok('sans réglage : seuils 50,80,90,100', wsm_ai_seuils($pdo, $pA) === [50, 80, 90, 100], wsm_ai_seuils($pdo, $pA));
[$o] = wsm_ai_reglage_ecrire($pdo, 'agent', 'acheteur', 'seuils', '40,70,85,95', 'admin@test');
ok('écriture agent acceptée', $o);
ok('agent : source katalog pour le poste A', wsm_ai_reglage($pdo, 'seuils', 'acheteur', $pidA)['source'] === 'katalog');
ok('agent : source katalog pour le poste B', wsm_ai_reglage($pdo, 'seuils', 'acheteur', $pidB)['source'] === 'katalog');
ok('agent : seuils 40,70,85,95', wsm_ai_seuils($pdo, $pB) === [40, 70, 85, 95]);
[$o] = wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidA, 'seuils', '60,80,90,100', 'admin@test');
ok('écriture poste acceptée', $o);
ok('poste A : source stanowisko', wsm_ai_reglage($pdo, 'seuils', 'acheteur', $pidA)['source'] === 'stanowisko');
ok('poste A : seuils 60,80,90,100', wsm_ai_seuils($pdo, $pA) === [60, 80, 90, 100]);
ok('poste B reste sur katalog', wsm_ai_reglage($pdo, 'seuils', 'acheteur', $pidB)['source'] === 'katalog');

echo "-- 2. validation --\n";
foreach (['80,50,90,100', '50,80,90', '0,50,80,100', '50,80,90,101', '50,50,90,100', 'abc'] as $bad) {
    [$o] = wsm_ai_reglage_ecrire($pdo, 'agent', 'vendeur', 'seuils', $bad, 'admin@test');
    ok("refusé : $bad", !$o);
}
ok('aucune écriture après les refus', wsm_ai_reglage($pdo, 'seuils', 'vendeur', 0)['source'] === 'domyślne');
foreach ([' 50 , 80 ,90, 100 ', '50%,80%,90%,100%'] as $good) {
    [$o] = wsm_ai_reglage_ecrire($pdo, 'agent', 'vendeur', 'seuils', $good, 'admin@test');
    ok("accepté : $good", $o);
    ok('  normalisé 50,80,90,100', wsm_ai_reglage($pdo, 'seuils', 'vendeur', 0)['valeur'] === '50,80,90,100');
}
[$o] = wsm_ai_reglage_ecrire($pdo, 'global', '', 'seuils', '50,80,90,100', 'admin@test');
ok('niveau global refusé pour seuils', !$o);
[$o] = wsm_ai_reglage_ecrire($pdo, 'agent', 'acheteur', 'inconnu', '1', 'admin@test');
ok('clé inconnue refusée', !$o);
[$o] = wsm_ai_reglage_ecrire($pdo, 'agent', 'acheteur', 'credits_mois', '-5', 'admin@test');
ok('credits_mois négatif refusé', !$o);

echo "-- 3. humeur de budget --\n";
$d = [50, 80, 90, 100];
ok('0.49 -> 1', wsm_ai_humeur_budget(0.49, $d) === 1);
ok('0.5 -> 2', wsm_ai_humeur_budget(0.5, $d) === 2);
ok('0.95 -> 4', wsm_ai_humeur_budget(0.95, $d) === 4);
ok('1.0 -> 5', wsm_ai_humeur_budget(1.0, $d) === 5);
$c = [40, 70, 85, 95];
ok('seuils 40.. : 0.45 -> 2', wsm_ai_humeur_budget(0.45, $c) === 2);
ok('seuils 40.. : 0.96 -> 5', wsm_ai_humeur_budget(0.96, $c) === 5);

echo "-- 4. plafond de crédits --\n";
ok('sans réglage : plafond = credits_mois du poste', wsm_ai_plafond($pdo, $pB) === 300 && wsm_ai_budget($pdo, $fA, $pB)['plafond'] === 300);
wsm_ai_reglage_ecrire($pdo, 'agent', 'acheteur', 'credits_mois', '500', 'admin@test');
ok('agent 500 : un poste d\'essai garde son crédit d\'essai', wsm_ai_plafond($pdo, $pB) === 300 && wsm_ai_budget($pdo, $fA, $pB)['plafond'] === 300);
$idC = wsm_ai_firma_creer($pdo, 'Atelier C', 'c@reglages.test', 'essai');
$pidC = wsm_ai_poste_assurer($pdo, $idC, 'acheteur', 'abonnement', 300);
$pC = wsm_ai_poste($pdo, $idC, $pidC);
ok('agent 500 : un poste sous abonnement prend 500', wsm_ai_plafond($pdo, $pC) === 500, wsm_ai_plafond($pdo, $pC));
[$o] = wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidB, 'credits_mois', '300', 'admin@test');
ok('poste 300 sur un essai accepté et appliqué', $o && wsm_ai_plafond($pdo, $pB) === 300);
[$o] = wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidB, 'credits_mois', '120', 'admin@test');
ok('poste 120 sur un essai : le réglage du poste remplace', $o && wsm_ai_plafond($pdo, $pB) === 120);
wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidB, 'credits_mois', '', 'admin@test');
ok('réglage du poste vidé : l\'essai retrouve son crédit', wsm_ai_plafond($pdo, $pB) === 300);
[$o] = wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidA, 'credits_mois', '900', 'admin@test');
ok('poste 900 accepté', $o);
ok('wsm_ai_budget plafond 900', wsm_ai_budget($pdo, $fA, $pA)['plafond'] === 900);
$pdo->prepare("UPDATE wsm_ai_postes SET budget_client = 200 WHERE id = ?")->execute([$pidA]);
$pA = wsm_ai_poste($pdo, $idA, $pidA);
ok('budget_client 200 < 900 : plafond 200', wsm_ai_budget($pdo, $fA, $pA)['plafond'] === 200);
$pdo->prepare("UPDATE wsm_ai_postes SET budget_client = 0 WHERE id = ?")->execute([$pidA]);
$pA = wsm_ai_poste($pdo, $idA, $pidA);
[$o] = wsm_ai_poste_configurer($pdo, $fA, $mA, $pA, [], 950);
$pA = wsm_ai_poste($pdo, $idA, $pidA);
ok('configurer 950 borné à 900', (int) $pA['budget_client'] === 900, $pA['budget_client']);

echo "-- 5. retour à l'héritage --\n";
wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidA, 'seuils', '', 'admin@test');
ok('poste vidé : retour à katalog', wsm_ai_reglage($pdo, 'seuils', 'acheteur', $pidA)['source'] === 'katalog');
wsm_ai_reglage_ecrire($pdo, 'agent', 'acheteur', 'seuils', null, 'admin@test');
ok('agent vidé : retour à domyślne', wsm_ai_reglage($pdo, 'seuils', 'acheteur', $pidA)['source'] === 'domyślne');
$n = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_reglages WHERE cle = 'seuils' AND cible IN ('acheteur', '$pidA')")->fetchColumn();
ok('lignes supprimées', $n === 0, $n);

echo "-- 6. journal --\n";
$j = $pdo->query("SELECT firma_id, acteur, detail FROM wsm_ai_journal WHERE action = 'reglage' ORDER BY id")->fetchAll();
ok('une ligne de journal par écriture réussie', count($j) === 11, count($j));
ok('détail agent', in_array('agent:acheteur:seuils=40,70,85,95', array_column($j, 'detail'), true));
$jp = array_values(array_filter($j, fn($x) => $x['detail'] === "poste:$pidA:seuils=60,80,90,100"));
ok('détail poste, rattaché à l\'entreprise', count($jp) === 1 && (int) $jp[0]['firma_id'] === $idA && $jp[0]['acteur'] === 'admin@test', $jp);
ok('détail suppression', in_array("poste:$pidA:seuils=", array_column($j, 'detail'), true));

echo "-- 7. console : fonctions partagées et écrans --\n";
if (!function_exists('h')) { function h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); } }
if (!function_exists('console_csrf_field')) { function console_csrf_field(): string { return '<input type="hidden" name="_csrf" value="t">'; } }
$wsp = dirname(__DIR__, 2) . '/agenci_wspolne.php';
ok('agenci_wspolne.php existe', is_file($wsp));
require_once $wsp;
ok('agenci_reglages_post existe', function_exists('agenci_reglages_post'));
ok('agenci_reglage_ligne existe', function_exists('agenci_reglage_ligne'));
ok('agenci_poste_de_firmy existe', function_exists('agenci_poste_de_firmy'));
if (function_exists('agenci_reglages_post') && function_exists('agenci_reglage_ligne') && function_exists('agenci_poste_de_firmy')) {
    [$o, $m] = agenci_reglages_post($pdo, ['reglage' => ['seuils' => '30,60,80,95']], false, 'agent', 'acheteur', 'lecteur@test');
    ok('non admin : refusé, message Tylko podgląd', !$o && str_contains($m, 'Tylko podgląd'), $m);
    ok('non admin : rien écrit', wsm_ai_reglage($pdo, 'seuils', 'acheteur', $pidA)['source'] === 'domyślne');
    [$o] = agenci_reglages_post($pdo, ['reglage' => ['seuils' => '30,60,80,95']], true, 'agent', 'acheteur', 'admin@test');
    ok('admin : écriture agent', $o && wsm_ai_reglage($pdo, 'seuils', 'acheteur', $pidA)['valeur'] === '30,60,80,95');
    [$o, $m] = agenci_reglages_post($pdo, ['reglage' => ['seuils' => '90,80,70,60']], true, 'agent', 'acheteur', 'admin@test');
    ok('valeur invalide : refusée avec message', !$o && $m !== '', $m);
    ok('valeur invalide : l\'ancienne reste', wsm_ai_reglage($pdo, 'seuils', 'acheteur', $pidA)['valeur'] === '30,60,80,95');
    [$o] = agenci_reglages_post($pdo, ['reglage' => ['seuils' => '10,20,30,40', 'credits_mois' => '777']], true, 'poste', (string) $pidA, 'admin@test');
    ok('admin : écriture poste', $o && wsm_ai_reglage($pdo, 'credits_mois', 'acheteur', $pidA)['source'] === 'stanowisko');
    [$o] = agenci_reglages_post($pdo, ['przywroc' => 'seuils'], true, 'poste', (string) $pidA, 'admin@test');
    ok('przywroc : retour à katalog', $o && wsm_ai_reglage($pdo, 'seuils', 'acheteur', $pidA)['source'] === 'katalog');
    [$o] = agenci_reglages_post($pdo, ['przywroc' => 'seuils'], false, 'poste', (string) $pidA, 'lecteur@test');
    ok('przywroc non admin : refusé', !$o);
    [$o] = agenci_reglages_post($pdo, ['przywroc' => 'inconnu'], true, 'poste', (string) $pidA, 'admin@test');
    ok('przywroc clé inconnue : refusé', !$o);

    $def = WSM_AI_REGLAGES['seuils'];
    $effK = ['valeur' => '30,60,80,95', 'source' => 'katalog'];
    $hid = ['kod' => 'acheteur', 'niveau' => 'agent'];
    $l = agenci_reglage_ligne('seuils', $def, $effK, true, $hid);
    ok('ligne agent/katalog : source katalog', str_contains($l, 'katalog'));
    ok('ligne agent/katalog : bouton Przywróć dziedziczenie', str_contains($l, 'Przywróć dziedziczenie'));
    ok('ligne : champ reglage[seuils]', str_contains($l, 'name="reglage[seuils]"'));
    $l = agenci_reglage_ligne('seuils', $def, $effK, true, ['firma' => '1', 'poste' => '2', 'niveau' => 'poste']);
    ok('ligne poste/katalog : pas de bouton', !str_contains($l, 'Przywróć dziedziczenie'));
    $l = agenci_reglage_ligne('seuils', $def, ['valeur' => '50,80,90,100', 'source' => 'domyślne'], true, $hid);
    ok('ligne défaut : source domyślne, pas de bouton', str_contains($l, 'domyślne') && !str_contains($l, 'Przywróć dziedziczenie'));
    $l = agenci_reglage_ligne('seuils', $def, $effK, false, $hid);
    ok('ligne non admin : lecture seule, pas de bouton', str_contains($l, 'readonly') && !str_contains($l, 'Przywróć dziedziczenie') && !str_contains($l, 'type="submit"'));
    ok('pas de tiret cadratin', !str_contains($l, '—'));

    ok('poste de sa firma retrouvé', (agenci_poste_de_firmy($pdo, $idA, $pidA)['id'] ?? 0) == $pidA);
    ok('poste d\'une autre firma : null', agenci_poste_de_firmy($pdo, $idA, $pidB) === null);
    ok('poste inexistant : null', agenci_poste_de_firmy($pdo, $idA, 99999) === null);
}
$bo = dirname(__DIR__, 2);
$ag = (string) file_get_contents("$bo/agenci.php");
$stn = (string) @file_get_contents("$bo/stanowisko.php");
$fi = (string) file_get_contents("$bo/firmy.php");
ok('agenci.php : CSRF avant le gestionnaire', ($a = strpos($ag, 'console_csrf_ok()')) !== false && ($b = strpos($ag, 'agenci_reglages_post(')) !== false && $a < $b);
ok('agenci.php : panneau Ustawienia + mention abonament', str_contains($ag, 'Ustawienia') && str_contains($ag, 'Dotyczy stanowisk w abonamencie; okres próbny zachowuje swój limit'));
ok('stanowisko.php existe', $stn !== '');
ok('stanowisko.php : CSRF avant le gestionnaire', ($a = strpos($stn, 'console_csrf_ok()')) !== false && ($b = strpos($stn, 'agenci_reglages_post(')) !== false && $a < $b);
ok('stanowisko.php : 404 si le poste n\'est pas de la firma', preg_match('/agenci_poste_de_firmy\(.*?\).*?http_response_code\(404\)/s', $stn) === 1);
ok('stanowisko.php : titre Ustawienia stanowiska', str_contains($stn, 'Ustawienia stanowiska'));
ok('firmy.php : lien vers stanowisko.php', str_contains($fi, 'stanowisko.php?firma='));
foreach (['agenci.php' => $ag, 'stanowisko.php' => $stn, 'firmy.php' => $fi, 'agenci_wspolne.php' => (string) file_get_contents($wsp)] as $n => $c) {
    $pl = preg_replace('~/\*.*?\*/|//[^\n]*~s', '', $c);
    ok("$n : pas de tiret cadratin", !str_contains($pl, '—'));
}

echo "\n$pass ok, $fail ko\n";
exit($fail ? 1 : 0);
