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

echo "-- 8. cibles de résultat : validation du type nombre --\n";
foreach (['12,5' => '12.5', '4' => '4', ' 0 ' => '0', '99.25' => '99.25', '7.0' => '7'] as $in => $norm) {
    [$o, $v] = wsm_ai_reglage_valider('cible.part_echec', (string) $in);
    ok("nombre accepté : '$in' -> $norm", $o && $v === $norm, [$o, $v]);
}
foreach (['-1', 'abc', '1,2,3', '', '1e5', '1000000000'] as $bad) {
    [$o] = wsm_ai_reglage_valider('cible.part_echec', $bad);
    ok("nombre refusé : '$bad'", !$o);
}
ok('indicateurs : six', count(WSM_AI_INDICATEURS) === 6 && isset(WSM_AI_INDICATEURS['delai_validation']));
foreach (WSM_AI_INDICATEURS as $ic => $di) {
    ok("clé cible.$ic déclarée, niveaux agent et poste, sans défaut", (WSM_AI_REGLAGES["cible.$ic"]['niveaux'] ?? null) === ['agent', 'poste'] && WSM_AI_REGLAGES["cible.$ic"]['defaut'] === null);
}
[$o] = wsm_ai_reglage_ecrire($pdo, 'global', '', 'cible.part_echec', '10', 'admin@test');
ok('cible au niveau global refusée', !$o);

echo "-- 9. humeur de résultat --\n";
ok('(3,4,10) -> 2', wsm_ai_humeur_resultat(3, 4, 10) === 2);
ok('(1,4,10) -> 4', wsm_ai_humeur_resultat(1, 4, 10) === 4);
ok('(0,4,10) -> 5', wsm_ai_humeur_resultat(0, 4, 10) === 5);
ok('(2,4,10) -> 3', wsm_ai_humeur_resultat(2, 4, 10) === 3);
ok('(4,4,10) -> 1', wsm_ai_humeur_resultat(4, 4, 10) === 1);
ok('moins de 5 tâches : null', wsm_ai_humeur_resultat(4, 4, 4) === null);
ok('aucune cible : null', wsm_ai_humeur_resultat(0, 0, 10) === null);

echo "-- 10. résultats d'un poste --\n";
$idD = wsm_ai_firma_creer($pdo, 'Atelier D', 'd@reglages.test', 'essai');
$fD = wsm_ai_firma($pdo, $idD);
$pidD = wsm_ai_poste_assurer($pdo, $idD, 'acheteur', 'essai', 300);
$pD = wsm_ai_poste($pdo, $idD, $pidD);
$maint = date('Y-m-d H:i:s');
$tache = function (string $fonction, string $statut, int $credits = 0, int $test = 0, ?string $action = null) use ($pdo, $idD, $pidD, $maint): int {
    $pdo->prepare("INSERT INTO wsm_ai_taches (firma_id, poste_id, fonction, statut, test, credits, action_json, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?)")
        ->execute([$idD, $pidD, $fonction, $statut, $test, $credits, $action ?? '', $maint, $maint]);
    return (int) $pdo->lastInsertId();
};
$valid = function (int $tid, string $decision, string $final, int $heures) use ($pdo, $idD, $maint): void {
    $pdo->prepare("UPDATE wsm_ai_taches SET a_valider_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s', time() - $heures * 3600), $tid]);
    $pdo->prepare("INSERT INTO wsm_ai_validations (tache_id, firma_id, membre_id, decision, contenu_final, commentaire, created_at) VALUES (?,?,?,?,?,?,?)")
        ->execute([$tid, $idD, 1, $decision, $final, '', $maint]);
};
$act = fn(string $c) => json_encode(['type' => 'email', 'contenu' => $c, 'appels' => []]);
$cols = array_column($pdo->query("PRAGMA table_info(wsm_ai_taches)")->fetchAll(), 'name');
ok('colonne a_valider_at sur wsm_ai_taches', in_array('a_valider_at', $cols, true), $cols);
// Fonction « commande » : compte toujours (un refus compte) ; « envoyer » : jamais.
$def = $pD['def'];
foreach ($def['fonctions'] as $i => $fn) {
    if ($fn['id'] === 'commande') $def['fonctions'][$i]['compte'] = 'toujours';
    if ($fn['id'] === 'envoyer') $def['fonctions'][$i]['compte'] = 'jamais';
}
$pD['def'] = $def;
$t1 = $tache('comparer', 'terminee', 2);
$t2 = $tache('commande', 'terminee', 4, 0, $act('Bonjour'));  $valid($t2, 'approuver', 'Bonjour', 3);
$t3 = $tache('commande', 'terminee', 4, 0, $act('Bonjour'));  $valid($t3, 'approuver', 'Bonjour, modifié', 1);
$t4 = $tache('commande', 'refusee', 2, 0, $act('Bonjour'));   $valid($t4, 'refuser', '', 5);
$t5 = $tache('comparer', 'echouee', 0);
$t6 = $tache('comparer', 'terminee', 9, 1);   // test : ne compte pas
$t7 = $tache('envoyer', 'terminee', 9);        // fonction « jamais » : ne compte pas
$r0 = wsm_ai_resultats($pdo, $fD, $pD);
ok('aucune cible : raison brak celów', $r0['raison'] === 'brak celów' && $r0['humeur'] === null, $r0['raison']);
ok('comptées : 5 (test et fonction jamais exclus)', $r0['comptees'] === 5, $r0['comptees']);
$i = $r0['indicateurs'];
ok('taches_terminees = 4 (terminées + refusée de fonction toujours)', $i['taches_terminees']['valeur'] == 4, $i['taches_terminees']);
ok('part_approuvee = 66.67', abs($i['part_approuvee']['valeur'] - 200 / 3) < 0.01, $i['part_approuvee']);
ok('part_modifiee = 50', $i['part_modifiee']['valeur'] == 50, $i['part_modifiee']);
ok('delai_validation = 3 h (médiane de 1, 3, 5)', abs($i['delai_validation']['valeur'] - 3) < 0.05, $i['delai_validation']);
ok('part_echec = 20', $i['part_echec']['valeur'] == 20, $i['part_echec']);
ok('cout_moyen = 3', $i['cout_moyen']['valeur'] == 3, $i['cout_moyen']);
ok('sans cible : atteint null, source domyślne', $i['part_echec']['atteint'] === null && $i['part_echec']['cible'] === null && $i['part_echec']['source'] === 'domyślne');
ok('sens des indicateurs', $i['taches_terminees']['sens'] === 'min' && $i['part_echec']['sens'] === 'max');
wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidD, 'cible.taches_terminees', '4', 'admin@test');
wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidD, 'cible.part_echec', '10', 'admin@test');
$r1 = wsm_ai_resultats($pdo, $fD, $pD);
ok('cibles : terminées atteinte', $r1['indicateurs']['taches_terminees']['atteint'] === true && $r1['indicateurs']['taches_terminees']['source'] === 'stanowisko', $r1['indicateurs']['taches_terminees']);
ok('cibles : échec non atteinte', $r1['indicateurs']['part_echec']['atteint'] === false);
ok('1 cible sur 2 atteinte : humeur 3', $r1['humeur'] === 3 && $r1['raison'] === '', [$r1['humeur'], $r1['raison']]);
wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidD, 'cible.part_echec', '25', 'admin@test');
ok('toutes atteintes : humeur 1', wsm_ai_resultats($pdo, $fD, $pD)['humeur'] === 1);
$pD2 = $pD;   // sans « jamais » : la tâche d'envoi entre dans le compte
foreach ($pD2['def']['fonctions'] as $i2 => $fn) if ($fn['id'] === 'envoyer') unset($pD2['def']['fonctions'][$i2]['compte']);
ok('fonction sans compte : si_approuvee par défaut, la tâche entre dans le compte', wsm_ai_resultats($pdo, $fD, $pD2)['comptees'] === 6);
$pD3 = $pD; $pD3['def']['fonctions'] = array_map(fn($fn) => $fn['id'] === 'commande' ? array_diff_key($fn, ['compte' => 1]) : $fn, $pD['def']['fonctions']);
$r3 = wsm_ai_resultats($pdo, $fD, $pD3);
ok('commande en si_approuvee : la refusée reste dans comptees (5) et dans part_approuvee (< 100)', $r3['comptees'] === 5 && abs($r3['indicateurs']['part_approuvee']['valeur'] - 200 / 3) < 0.01, [$r3['comptees'], $r3['indicateurs']['part_approuvee']]);
ok('commande en si_approuvee : la refusée ne compte plus comme terminée (3)', $r3['indicateurs']['taches_terminees']['valeur'] == 3, $r3['indicateurs']['taches_terminees']);
ok('commande en si_approuvee : la refusée reste dans le délai (médiane 3) et part_echec (20)', abs($r3['indicateurs']['delai_validation']['valeur'] - 3) < 0.05 && $r3['indicateurs']['part_echec']['valeur'] == 20);
wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidD, 'cible.taches_terminees', '', 'admin@test');
wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidD, 'cible.part_echec', '', 'admin@test');
$pdo->exec("UPDATE wsm_ai_taches SET created_at = '2020-01-01 00:00:00' WHERE id = $t1");
ok('tâche hors période : écartée', wsm_ai_resultats($pdo, $fD, $pD)['comptees'] === 4);
// Zéro validation : pas de division par zéro
$idE = wsm_ai_firma_creer($pdo, 'Atelier E', 'e@reglages.test', 'essai');
$pidE = wsm_ai_poste_assurer($pdo, $idE, 'acheteur', 'essai', 300);
$pE = wsm_ai_poste($pdo, $idE, $pidE); $fE = wsm_ai_firma($pdo, $idE);
for ($n = 0; $n < 4; $n++) $pdo->prepare("INSERT INTO wsm_ai_taches (firma_id, poste_id, fonction, statut, created_at, updated_at) VALUES (?,?,?,?,?,?)")->execute([$idE, $pidE, 'comparer', 'terminee', $maint, $maint]);
wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidE, 'cible.part_approuvee', '80', 'admin@test');
$rE = wsm_ai_resultats($pdo, $fE, $pE);
ok('4 tâches : humeur null, za mało danych', $rE['humeur'] === null && $rE['raison'] === 'za mało danych' && $rE['comptees'] === 4, $rE);
ok('zéro validation : part_approuvee null, cible non jugée', $rE['indicateurs']['part_approuvee']['valeur'] === null && $rE['indicateurs']['part_approuvee']['atteint'] === null);
ok('zéro validation : délai et part modifiée null', $rE['indicateurs']['delai_validation']['valeur'] === null && $rE['indicateurs']['part_modifiee']['valeur'] === null);

echo "-- 13. part modifiée via wsm_ai_valider (appels, texte, CRLF) --\n";
$mD = wsm_ai_membre($pdo, $idD, 'd@reglages.test');
$idF = wsm_ai_firma_creer($pdo, 'Atelier F', 'f@reglages.test', 'essai');
$pidF = wsm_ai_poste_assurer($pdo, $idF, 'acheteur', 'essai', 300);
$fF = wsm_ai_firma($pdo, $idF); $pF = wsm_ai_poste($pdo, $idF, $pidF); $mF = wsm_ai_membre($pdo, $idF, 'f@reglages.test');
$propose = function (string $contenu, array $appels) use ($pdo, $idF, $pidF): int {
    $m = date('Y-m-d H:i:s');
    $aj = json_encode(['type' => 'email', 'contenu' => $contenu, 'appels' => $appels, 'trace' => []], JSON_UNESCAPED_UNICODE);
    $pdo->prepare("INSERT INTO wsm_ai_taches (firma_id, poste_id, fonction, statut, action_json, action_statut, created_at, updated_at, a_valider_at) VALUES (?,?,?,?,?,?,?,?,?)")
        ->execute([$idF, $pidF, 'comparer', 'a_valider', $aj, 'a_valider', $m, $m, $m]);
    return (int) $pdo->lastInsertId();
};
$modif = function () use ($pdo, $fF, $pF): ?float {
    return wsm_ai_resultats($pdo, $fF, $pF)['indicateurs']['part_modifiee']['valeur'];
};
$appelA = [['api_id' => 99, 'api' => 'x', 'op' => 'o', 'methode' => 'POST', 'chemin' => '/c', 'args' => ['qte' => 1]]];
$ta = $propose('', $appelA);
wsm_ai_valider($pdo, $fF, $mF, $ta, 'approuver');
ok('appel non modifié : part modifiée 0', $modif() === 0.0, $modif());
$tb = $propose('', $appelA);
wsm_ai_valider($pdo, $fF, $mF, $tb, 'approuver', '', '', [0 => '{"qte":5}']);
ok('appel édité : 1 modifiée sur 2 (50)', $modif() === 50.0, $modif());
$tc = $propose("Ligne 1\nLigne 2", []);
wsm_ai_valider($pdo, $fF, $mF, $tc, 'approuver', "Ligne 1\r\nLigne 2\r\n");
ok('texte multi-ligne en CRLF, inchangé : pas modifié (1 sur 3)', abs($modif() - 100 / 3) < 0.01, $modif());
$td = $propose("Ligne 1\nLigne 2", []);
wsm_ai_valider($pdo, $fF, $mF, $td, 'approuver', "Ligne 1\r\nLigne 3");
ok('texte réellement modifié : modifié (2 sur 4)', $modif() === 50.0, $modif());
$te = $propose('Texte proposé', $appelA);
wsm_ai_valider($pdo, $fF, $mF, $te, 'approuver', 'Texte réécrit');
ok('texte réécrit sur une tâche à appels : modifié (3 sur 5)', $modif() === 60.0, $modif());
$long = str_repeat("abc\n", 6000);   // plus de 20000 caractères
$tf = $propose($long, []);
wsm_ai_valider($pdo, $fF, $mF, $tf, 'approuver', str_replace("\n", "\r\n", $long));
ok('texte de plus de 20000 caractères, inchangé : pas modifié (3 sur 6)', $modif() === 50.0, $modif());
$act2 = json_decode((string) $pdo->query("SELECT action_json FROM wsm_ai_taches WHERE id = $tb")->fetchColumn(), true);
ok('appels_proposes conserve les appels d\'origine', ($act2['appels_proposes'][0]['args']['qte'] ?? null) === 1 && ($act2['appels'][0]['args']['qte'] ?? null) === 5, $act2['appels_proposes'] ?? null);
ok('anciennes validations sans appels_proposes : non modifiées', wsm_ai_validation_modifiee(json_encode(['appels' => $appelA]), json_encode([['api_id' => 1]])) === false);

echo "-- 11. a_valider_at posé à l'exécution --\n";
$pdo->prepare("UPDATE wsm_ai_postes SET statut = 'actif', test_ok_at = ? WHERE id = ?")->execute([$maint, $pidA]);
$src = (string) file_get_contents(dirname(__DIR__) . '/agenci.php');
ok('agenci.php : a_valider_at posé là où le statut devient a_valider', preg_match("/\\\$statut = 'a_valider';.*?a_valider_at/s", $src) === 1);
ok('agenci.php : wsm_ensure_columns a_valider_at', preg_match("/wsm_ensure_columns\\(\\\$pdo, 'wsm_ai_taches', \\[\\s*'a_valider_at'/", $src) === 1);
foreach (['mysql', 'sqlite'] as $mot) {
    ok("schéma $mot : a_valider_at", str_contains((string) file_get_contents(dirname(__DIR__) . "/schema/webshop_mrszoko.$mot.sql"), 'a_valider_at'));
}

echo "-- 12. console : panneau Wyniki, espace client sans humeur de résultat --\n";
ok('stanowisko.php : panneau Wyniki', str_contains($stn, '<h2>Wyniki') && str_contains($stn, 'agenci_wyniki_panneau('));
ok('agenci_wspolne.php : le panneau lit wsm_ai_resultats', str_contains((string) file_get_contents($wsp), 'wsm_ai_resultats('));
if (function_exists('agenci_wyniki_panneau')) {
    $h1 = agenci_wyniki_panneau($pdo, $fE, $pE);
    ok('panneau : raison za mało danych affichée', str_contains($h1, 'za mało danych'));
    $pdo->exec("UPDATE wsm_ai_taches SET created_at = '$maint' WHERE id = $t1");
    $h2 = agenci_wyniki_panneau($pdo, $fD, $pD);
    ok('panneau : raison brak celów, tableau des indicateurs', str_contains($h2, 'brak celów') && str_contains($h2, 'Odsetek niepowodzeń'));
    wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidD, 'cible.part_echec', '25', 'admin@test');
    $h3 = agenci_wyniki_panneau($pdo, $fD, $pD);
    ok('panneau : humeur W1 et cible atteinte', str_contains($h3, 'W1') && str_contains($h3, 'tak') && str_contains($h3, 'maks. 25 %'), $h3);
    ok('panneau : pas de tiret cadratin', !str_contains($h1 . $h2 . $h3, '—'));
}
$l = agenci_reglages_tableau($pdo, 'poste', 'acheteur', $pidD, true, ['firma' => '1', 'poste' => '2']);
ok('tableau : sous-titre Cele wyników et 6 lignes de cible', str_contains($l, 'Cele wyników') && substr_count($l, 'name="reglage[cible.') === 6);
ok('agenci_wspolne.php : sous-titre Cele wyników', str_contains((string) file_get_contents($wsp), 'Cele wyników'));
$offenders = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$racine/generique/trooper", FilesystemIterator::SKIP_DOTS));
foreach ($it as $fi2) {
    if (!$fi2->isFile() || !preg_match('/\.(php|js|html)$/', $fi2->getFilename())) continue;
    $c = (string) file_get_contents($fi2->getPathname());
    if (str_contains($c, 'wsm_ai_resultats') || str_contains($c, 'wsm_ai_humeur_resultat')) $offenders[] = $fi2->getPathname();
}
ok('espace client (generique/trooper) : aucun appel aux résultats', $offenders === [], $offenders);

echo "-- 14. plafond dur sous credits_mois : jamais de débordement --\n";
wsm_config_overlay(['anthropic_api_key' => 'sk-ant-test-0000']);
$monterAbo = function (string $mail, int $deja, int $solde) use ($pdo): array {
    $id = wsm_ai_firma_creer($pdo, "Abo $mail", "$mail@reglages.test", 'abonne');
    $pid = wsm_ai_poste_assurer($pdo, $id, 'commercial', 'abonnement', 300);
    $pdo->prepare("UPDATE wsm_ai_postes SET statut = 'actif', valide_jusqu = '2099-01-01 00:00:00' WHERE id = ?")->execute([$pid]);
    if ($deja > 0) wsm_ai_conso_ajouter($pdo, $id, 'commercial', 'x', $deja, 0, 0, 0);
    if ($solde > 0) wsm_ai_solde_mouvement($pdo, $id, 'recharge', $solde, "stripe:$mail", '', 'test');
    return [wsm_ai_firma($pdo, $id), $id, $pid];
};
$agentCr = function (?string $v) use ($pdo): void { wsm_ai_reglage_ecrire($pdo, 'agent', 'commercial', 'credits_mois', $v, 'admin@test'); };
// a. agent à 0 : agent en pause, rien sur le solde
[$fa, $ida, $pida] = $monterAbo('plafond0', 0, 10000);
$agentCr('0');
$cv = wsm_ai_couverture($pdo, $fa, wsm_ai_poste($pdo, $ida, $pida), 40);
ok('a. plafond 0 : couverture refusée, rien sur le solde', $cv['ok'] === false && $cv['solde'] === 0 && wsm_ai_solde($pdo, $ida) === 10000, $cv);
// b. agent à 100 sur 300, déjà 100 consommés : pas de débordement
[$fb, $idb, $pidb] = $monterAbo('plafond100', 100, 10000);
$agentCr('100');
$cv = wsm_ai_couverture($pdo, $fb, wsm_ai_poste($pdo, $idb, $pidb), 40);
ok('b. plafond 100 < 300 atteint : pas de débordement', $cv['ok'] === false && $cv['solde'] === 0, $cv);
// c. agent à 500 : un plafond au-dessus de credits_mois reste un cadeau, le débordement joue comme avant
[$fc2, $idc, $pidc] = $monterAbo('plafond500', 500, 10000);
$agentCr('500');
$cv = wsm_ai_couverture($pdo, $fc2, wsm_ai_poste($pdo, $idc, $pidc), 40);
ok('c. plafond 500 >= 300 atteint : le solde paie la suite', $cv['ok'] === true && $cv['solde'] > 0, $cv);
$agentCr(null);
[$fd, $idd2, $pidd2] = $monterAbo('plafondegal', 300, 10000);
$cv = wsm_ai_couverture($pdo, $fd, wsm_ai_poste($pdo, $idd2, $pidd2), 40);
ok('sans réglage (plafond = credits_mois) : débordement comme avant', $cv['ok'] === true && $cv['solde'] > 0, $cv);
$src14 = (string) file_get_contents(dirname(__DIR__) . '/agenci.php');
ok('wsm_ai_alertes_budget : $deborde teste le plafond dur', preg_match('/\$deborde = [^;]*wsm_ai_plafond\(\$pdo, \$poste\) >= \(int\) \$poste\[\'credits_mois\'\]/', $src14) === 1);

echo "-- 15. plafond client jamais écrasé à 0 par un plafond console nul --\n";
[$fe, $ide, $pide] = $monterAbo('clientcap', 0, 10000);
$mE = wsm_ai_membre($pdo, $ide, 'clientcap@reglages.test');
$p15 = wsm_ai_poste($pdo, $ide, $pide);
wsm_ai_poste_configurer($pdo, $fe, $mE, $p15, [], 200);
ok('budget_client 200 posé', (int) wsm_ai_poste($pdo, $ide, $pide)['budget_client'] === 200);
wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pide, 'credits_mois', '0', 'admin@test');
$p15 = wsm_ai_poste($pdo, $ide, $pide);
wsm_ai_poste_configurer($pdo, $fe, $mE, $p15, [], 200);
ok('plafond console 0 : le client enregistre 200, reste 200', (int) wsm_ai_poste($pdo, $ide, $pide)['budget_client'] === 200, wsm_ai_poste($pdo, $ide, $pide)['budget_client']);
wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pide, 'credits_mois', '', 'admin@test');
$p15 = wsm_ai_poste($pdo, $ide, $pide);
ok('héritage rendu : plafond 200', wsm_ai_budget($pdo, $fe, $p15)['plafond'] === 200);
wsm_ai_conso_ajouter($pdo, $ide, 'commercial', 'x', 200, 0, 0, 0);
$cv = wsm_ai_couverture($pdo, $fe, $p15, 40);
ok('héritage rendu : pas de débordement', $cv['ok'] === false && $cv['solde'] === 0, $cv);
wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pide, 'credits_mois', '0', 'admin@test');
wsm_ai_poste_configurer($pdo, $fe, $mE, wsm_ai_poste($pdo, $ide, $pide), [], 900);
ok('plafond console 0 : borné par credits_mois du poste (300)', (int) wsm_ai_poste($pdo, $ide, $pide)['budget_client'] === 300, wsm_ai_poste($pdo, $ide, $pide)['budget_client']);
wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pide, 'credits_mois', '', 'admin@test');
$pg = (string) file_get_contents(dirname(__DIR__, 3) . '/trooper/pages/poste.php');
ok('poste.php : max seulement si le plafond est > 0', str_contains($pg, '$plafondPoste > 0') && !preg_match('/min="0" max="<\?= \$plafondPoste \?>"/', $pg));
ok('poste.php : value borné par le plafond', str_contains($pg, 'min((int) $p[\'budget_client\'], $plafondPoste)'));

echo "-- 16. console : valeur effective du limite de crédits --\n";
ok('libellé : Limit kredytów, plus « na miesiąc »', WSM_AI_REGLAGES['credits_mois']['nom'] === 'Limit kredytów' && str_contains((string) (WSM_AI_REGLAGES['credits_mois']['aide'] ?? ''), 'na cały okres próbny'));
ok('fonction agenci_credits_efektywne', function_exists('agenci_credits_efektywne'));
if (function_exists('agenci_credits_efektywne')) {
    $agC = wsm_ai_agent($pdo, 'commercial');
    $pAbo = wsm_ai_poste($pdo, $idd2, $pidd2);
    $ef = agenci_credits_efektywne($pdo, 'poste', 'commercial', $pAbo, null);
    ok('poste sans ligne : valeur effective = plafond, source domyślne', ($ef['credits_mois']['valeur'] ?? null) === '300' && ($ef['credits_mois']['source'] ?? null) === 'domyślne', $ef);
    $l = agenci_reglages_tableau($pdo, 'poste', 'commercial', (int) $pidd2, true, ['firma' => (string) $idd2, 'poste' => (string) $pidd2], $ef);
    $ligne = substr($l, (int) strpos($l, 'Limit kredytów'), 900);
    ok('tableau poste : 300 et domyślne affichés, pas « brak »', str_contains($ligne, '>300<') && str_contains($ligne, 'domyślne') && !str_contains($ligne, 'brak'), $ligne);
    $efA = agenci_credits_efektywne($pdo, 'agent', 'commercial', null, $agC);
    ok('agent sans ligne : valeur du catalogue', ($efA['credits_mois']['valeur'] ?? null) === (string) (int) $agC['credits_mois'], $efA);
    $pEss = wsm_ai_poste($pdo, $idA, $pidA);   // poste d'essai (credits 300)
    wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidA, 'credits_mois', '', 'admin@test');
    wsm_ai_reglage_ecrire($pdo, 'agent', 'acheteur', 'credits_mois', '500', 'admin@test');
    $efE = agenci_credits_efektywne($pdo, 'poste', 'acheteur', $pEss, null);
    ok('essai sous un réglage d\'agent : valeur du poste et note okresu próbnego', ($efE['credits_mois']['valeur'] ?? null) === '300' && str_contains((string) ($efE['credits_mois']['note'] ?? ''), 'nie dotyczy okresu próbnego'), $efE);
    $l = agenci_reglages_tableau($pdo, 'poste', 'acheteur', (int) $pidA, true, ['firma' => '1', 'poste' => (string) $pidA], $efE);
    ok('tableau essai : note affichée', str_contains($l, 'nie dotyczy okresu próbnego'));
    wsm_ai_reglage_ecrire($pdo, 'agent', 'acheteur', 'credits_mois', '', 'admin@test');
}
ok('pages : passent la valeur effective', str_contains($ag, 'agenci_credits_efektywne(') && str_contains($stn, 'agenci_credits_efektywne('));

echo "-- 17. POST agent : l'agent doit exister --\n";
[$o, $m] = agenci_reglages_post($pdo, ['reglage' => ['seuils' => '30,60,80,95']], true, 'agent', 'agent-fantome', 'admin@test');
ok('agent inconnu : refusé avec message', !$o && $m !== '', $m);
ok('agent inconnu : rien écrit', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_reglages WHERE cible = 'agent-fantome'")->fetchColumn() === 0);
[$o, $m] = agenci_reglages_post($pdo, ['przywroc' => 'seuils'], true, 'agent', 'agent-fantome', 'admin@test');
ok('agent inconnu : przywroc refusé aussi', !$o);

echo "-- 18. libellés et bornes --\n";
ok('indicateur coût : Koszt na zakończone zadanie', WSM_AI_INDICATEURS['cout_moyen']['nom'] === 'Koszt na zakończone zadanie');
ok('cible coût : libellé aligné', str_contains(WSM_AI_REGLAGES['cible.cout_moyen']['nom'], 'koszt na zakończone zadanie'));
foreach (['part_approuvee', 'part_modifiee', 'part_echec'] as $ic) {
    [$o1] = wsm_ai_reglage_valider("cible.$ic", '100');
    [$o2] = wsm_ai_reglage_valider("cible.$ic", '100.5');
    [$o3] = wsm_ai_reglage_valider("cible.$ic", '101');
    ok("cible.$ic : 100 accepté, 100.5 et 101 refusés", $o1 && !$o2 && !$o3);
}
[$o] = wsm_ai_reglage_valider('cible.delai_validation', '500');
ok('cible en heures : pas bornée à 100', $o);
$idG = wsm_ai_firma_creer($pdo, 'Atelier G', 'g@reglages.test', 'essai');
$pidG = wsm_ai_poste_assurer($pdo, $idG, 'acheteur', 'essai', 300);
$pG = wsm_ai_poste($pdo, $idG, $pidG); $fG = wsm_ai_firma($pdo, $idG);
for ($n = 0; $n < 5; $n++) $pdo->prepare("INSERT INTO wsm_ai_taches (firma_id, poste_id, fonction, statut, created_at, updated_at) VALUES (?,?,?,?,?,?)")->execute([$idG, $pidG, 'comparer', 'terminee', $maint, $maint]);
$rG0 = wsm_ai_resultats($pdo, $fG, $pG);
ok('5 tâches, aucune cible : brak celów', $rG0['raison'] === 'brak celów', $rG0['raison']);
wsm_ai_reglage_ecrire($pdo, 'poste', (string) $pidG, 'cible.part_approuvee', '80', 'admin@test');
$rG = wsm_ai_resultats($pdo, $fG, $pG);
ok('cible posée mais valeur nulle : brak ocenianych celów', $rG['raison'] === 'brak ocenianych celów' && $rG['humeur'] === null, $rG['raison']);

echo "\n$pass ok, $fail ko\n";
exit($fail ? 1 : 0);
