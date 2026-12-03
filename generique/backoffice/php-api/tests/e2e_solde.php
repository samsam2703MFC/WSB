<?php
// ============================================================================
//  e2e_solde.php, le grand livre du solde prépayé et le prix d'un crédit (Trooper).
//  Base SQLite temporaire. Usage : php tests/e2e_solde.php
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$tmp = sys_get_temp_dir() . '/wsm-solde-' . getmypid();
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

$idA = wsm_ai_firma_creer($pdo, 'Entreprise A', 'a@solde.test', 'abonne');
$idB = wsm_ai_firma_creer($pdo, 'Entreprise B', 'b@solde.test', 'abonne');

echo "webshop, end-to-end solde prépayé (Trooper)\n\n";

echo "-- 1. le grand livre --\n";
ok('solde vide = 0', wsm_ai_solde($pdo, $idA) === 0);
ok('recharge acceptée', wsm_ai_solde_mouvement($pdo, $idA, 'recharge', 20000, 'stripe:cs_1', 'Recharge 200 zł', 'stripe') === true);
ok('débit accepté', wsm_ai_solde_mouvement($pdo, $idA, 'debit', -1234, 'tache:1', 'Tâche #1', 'systeme') === true);
ok('recharge 20000, débit -1234 = 18766', wsm_ai_solde($pdo, $idA) === 18766, wsm_ai_solde($pdo, $idA));
$bis = null; $err = null;
try { $bis = wsm_ai_solde_mouvement($pdo, $idA, 'recharge', 20000, 'stripe:cs_1', 'Rejeu', 'stripe'); } catch (Throwable $e) { $err = $e->getMessage(); }
ok('même ref deux fois : false, sans exception', $bis === false && $err === null, [$bis, $err]);
ok('solde inchangé après le rejeu', wsm_ai_solde($pdo, $idA) === 18766);
ok('type inconnu refusé', wsm_ai_solde_mouvement($pdo, $idA, 'cadeau', 100, 'x:1', '', 'x') === false);
ok('solde d\'une autre entreprise = 0', wsm_ai_solde($pdo, $idB) === 0);

echo "\n-- 2. réservé et disponible --\n";
$poste = wsm_ai_poste_assurer($pdo, $idA, 'assistant-commercial', 'abonnement', 100);
$ins = fn(string $statut, int $res) => $pdo->prepare("INSERT INTO wsm_ai_taches (firma_id, poste_id, statut, solde_reserve) VALUES (?,?,?,?)")->execute([$idA, $poste ?: 1, $statut, $res]);
$ins('en_cours', 500);
ok('réservé d\'une tâche en cours = 500', wsm_ai_solde_reserve($pdo, $idA) === 500, wsm_ai_solde_reserve($pdo, $idA));
ok('disponible = 18766 - 500 = 18266', wsm_ai_solde_disponible($pdo, $idA) === 18266, wsm_ai_solde_disponible($pdo, $idA));
$ins('terminee', 500);
ok('tâche terminée non comptée', wsm_ai_solde_reserve($pdo, $idA) === 500);
$ins('en_cours', 99999);
ok('disponible jamais négatif', wsm_ai_solde_disponible($pdo, $idA) === 0, wsm_ai_solde_disponible($pdo, $idA));
$pdo->exec("DELETE FROM wsm_ai_taches WHERE solde_reserve = 99999");

echo "\n-- 3. le prix d'un crédit --\n";
ok('paramètres par défaut', wsm_ai_param($pdo, 'marge_pct') == 30 && wsm_ai_param($pdo, 'usd_pln') == 4.0 && wsm_ai_param($pdo, 'tva_pct') == 23 && wsm_ai_param($pdo, 'recharge_min') == 50);
ok('prix d\'un crédit = 12.792 grosze', abs(wsm_ai_prix_credit($pdo) - 12.792) < 1e-9, wsm_ai_prix_credit($pdo));
ok('10 crédits = 128 grosze (arrondi supérieur)', wsm_ai_credits_en_grosze($pdo, 10) === 128, wsm_ai_credits_en_grosze($pdo, 10));
ok('128 grosze = 10 crédits (arrondi inférieur)', wsm_ai_grosze_en_credits($pdo, 128) === 10, wsm_ai_grosze_en_credits($pdo, 128));
ok('0 crédit = 0 grosze', wsm_ai_credits_en_grosze($pdo, 0) === 0);
[$o] = wsm_ai_param_zapisz($pdo, 'usd_pln', '4,25', 'test');
ok('usd_pln décimal enregistré', $o && abs(wsm_ai_param($pdo, 'usd_pln') - 4.25) < 1e-9, wsm_ai_param($pdo, 'usd_pln'));
ok('prix suit le taux', abs(wsm_ai_prix_credit($pdo) - 0.02 * 4.25 * 1.3 * 1.23 * 100) < 1e-9);
[$o2] = wsm_ai_param_zapisz($pdo, 'usd_pln', '11', 'test');
ok('usd_pln hors bornes refusé', $o2 === false);
wsm_ai_param_zapisz($pdo, 'usd_pln', '4', 'test');

echo "\n-- 4. lignes, export, purge --\n";
$l = wsm_ai_solde_lignes($pdo, $idA);
ok('lignes : 2, la plus récente d\'abord', count($l) === 2 && $l[0]['ref'] === 'tache:1', array_column($l, 'ref'));
ok('limite respectée', count(wsm_ai_solde_lignes($pdo, $idA, 1)) === 1);
$exp = wsm_ai_export($pdo, $idA);
ok('export contient les lignes', isset($exp['solde']) && count($exp['solde']) === 2 && in_array('stripe:cs_1', array_column($exp['solde'], 'ref'), true), $exp['solde'] ?? null);
[$pok] = wsm_ai_purger($pdo, $idA, 'test', 'essai de purge');
ok('purge réussie', $pok === true);
$rows = $pdo->query("SELECT * FROM wsm_ai_solde WHERE firma_id = $idA")->fetchAll();
ok('purge : lignes gardées', count($rows) === 2);
ok('purge : libelle et created_by vidés', !array_filter($rows, fn($r) => $r['libelle'] !== '' || $r['created_by'] !== ''), $rows);
ok('purge : montants et refs intacts', wsm_ai_solde($pdo, $idA) === 18766);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
