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

echo "\n-- 5. les tâches débordent sur le solde --\n";
$racine = dirname(__DIR__, 4);
$kat = json_decode((string) file_get_contents("$racine/webshops/trooper-agents/katalog/katalog.json"), true);
wsm_katalog_import($pdo, $kat, "$racine/webshops/trooper-agents/katalog");
wsm_config_overlay(['anthropic_api_key' => 'sk-ant-test-0000']);
$usage = ['input_tokens' => 0, 'output_tokens' => 1];
wsm_ai_transport(function (array $body) use (&$usage) {
    return [200, ['model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn', 'usage' => $usage,
                  'content' => [['type' => 'text', 'text' => json_encode(['resultat' => 'ok', 'references' => [], 'manque' => [], 'action' => ['type' => 'aucune']])]]]];
});
$nf = 0;
$monter = function (string $etat = 'abonne', int $budgetClient = 0, int $solde = 10000, int $deja = 98) use ($pdo, &$nf): array {
    $nf++;
    $id = wsm_ai_firma_creer($pdo, "Firme $nf", "f$nf@solde.test", $etat);
    $pid = wsm_ai_poste_assurer($pdo, $id, 'commercial', 'abonnement', 100);
    $pdo->prepare("UPDATE wsm_ai_postes SET statut = 'actif', valide_jusqu = '2099-01-01 00:00:00', budget_client = ? WHERE id = ?")->execute([$budgetClient, $pid]);
    if ($etat === 'essai') $pdo->prepare("UPDATE wsm_ai_firmy SET essai_debut = ?, essai_fin = '2099-01-01 00:00:00' WHERE id = ?")->execute([wsm_ai_maintenant(), $id]);
    if ($deja > 0) wsm_ai_conso_ajouter($pdo, $id, 'commercial', 'x', $deja, 0, 0, 0);
    if ($solde > 0) wsm_ai_solde_mouvement($pdo, $id, 'recharge', $solde, "stripe:t$nf", '', 'test');
    $firma = wsm_ai_firma($pdo, $id);
    return [$firma, wsm_ai_poste($pdo, $id, $pid), wsm_ai_membre($pdo, $id, "f$nf@solde.test")];
};
// L'estimation d'une tâche (poste large) : sert de référence aux cas qui suivent.
[$fS, $pS, $mS] = $monter('abonne', 0, 0, 0);
[, , $tS] = wsm_ai_tache_creer($pdo, $fS, $pS, $mS, 'repondre', 'Sonde pour estimer');
$E = (int) $pdo->query("SELECT credits_reserves FROM wsm_ai_taches WHERE id = $tS")->fetchColumn();
ok('estimation d\'une tâche > 2 crédits (le cas du débordement existe)', $E > 2, $E);

[$f1, $p1, $m1] = $monter();
[$o, $msg, $t1] = wsm_ai_tache_creer($pdo, $f1, $p1, $m1, 'repondre', 'Réponds au client A');
$r1 = $o ? wsm_ai_tache($pdo, (int) $f1['id'], $t1) : null;
ok('poste à 2 restants, solde 100 zł : acceptée', $o === true, $msg);
ok('solde_reserve = grosze de la part au-delà des 2 crédits', $r1 && (int) $r1['solde_reserve'] === wsm_ai_credits_en_grosze($pdo, $E - 2), $r1['solde_reserve'] ?? null);
ok('le poste ne réserve que ses 2 crédits', $r1 && (int) $r1['credits_reserves'] === 2, $r1['credits_reserves'] ?? null);
ok('le disponible baisse du réservé', wsm_ai_solde_disponible($pdo, (int) $f1['id']) === 10000 - wsm_ai_credits_en_grosze($pdo, $E - 2));
$cv = wsm_ai_couverture($pdo, $f1, wsm_ai_poste($pdo, (int) $f1['id'], (int) $p1['id']), 25);
ok('wsm_ai_couverture : forme du résultat', isset($cv['ok'], $cv['credits'], $cv['solde'], $cv['raison']), $cv);
[$fc, $pc_, ] = $monter('abonne', 0, 10000, 90);
$cv = wsm_ai_couverture($pdo, $fc, $pc_, 25);
ok('couverture : 10 crédits du poste, 15 sur le solde', $cv['ok'] && $cv['credits'] === 10 && $cv['solde'] === wsm_ai_credits_en_grosze($pdo, 15), $cv);
$cv = wsm_ai_couverture($pdo, $fc, $pc_, 5);
ok('couverture : le poste suffit, rien sur le solde', $cv['ok'] && $cv['credits'] === 5 && $cv['solde'] === 0, $cv);

[$f2, $p2, $m2] = $monter('abonne', 100);
[$o2, $msg2] = wsm_ai_tache_creer($pdo, $f2, $p2, $m2, 'repondre', 'Réponds au client B');
ok('budget_client > 0 : jamais de débordement, refusée', $o2 === false && $pdo->query("SELECT COALESCE(SUM(solde_reserve),0) FROM wsm_ai_taches WHERE firma_id = " . (int) $f2['id'])->fetchColumn() == 0, $msg2);

[$f3, $p3, $m3] = $monter('abonne', 0, 5);
[$o3, $msg3] = wsm_ai_tache_creer($pdo, $f3, $p3, $m3, 'repondre', 'Réponds au client C');
ok('solde insuffisant : refus avec « Recharger »', $o3 === false && str_contains($msg3, 'Recharger'), $msg3);
[$f3b, $p3b, $m3b] = $monter('abonne', 0, 0, 100);
[$o3b, $msg3b] = wsm_ai_tache_creer($pdo, $f3b, $p3b, $m3b, 'repondre', 'Poste épuisé, solde vide');
ok('poste épuisé et solde vide : refus avec « Recharger »', $o3b === false && str_contains($msg3b, 'Recharger'), $msg3b);

[$f4, $p4, $m4] = $monter();
$pdo->prepare("UPDATE wsm_ai_firmy SET budget_global = 99 WHERE id = ?")->execute([(int) $f4['id']]);
$f4 = wsm_ai_firma($pdo, (int) $f4['id']);
[$o4, $msg4] = wsm_ai_tache_creer($pdo, $f4, $p4, $m4, 'repondre', 'Réponds au client D');
ok('budget_global atteint : refus du plafond, même avec du solde', $o4 === false && str_contains($msg4, 'plafond mensuel'), $msg4);

[$f5, $p5, $m5] = $monter('abonne', 0, wsm_ai_credits_en_grosze($pdo, $E - 2) + 5);
[$oa] = wsm_ai_tache_creer($pdo, $f5, $p5, $m5, 'repondre', 'Première tâche');
[$ob, $msgb] = wsm_ai_tache_creer($pdo, $f5, $p5, $m5, 'repondre', 'Seconde tâche');
ok('deux tâches qui dépassent ensemble le disponible : la seconde refusée', $oa === true && $ob === false, [$oa, $ob, $msgb]);

[$f6, $p6, $m6] = $monter('essai', 0, 10000, 99);
[$o6, $msg6] = wsm_ai_tache_creer($pdo, $f6, $p6, $m6, 'repondre', 'Essai sans débordement');
ok('entreprise en essai : jamais de débordement', $o6 === false, $msg6);

// Rapprochement : 30 crédits réels pour 10 restants (tâche estimée 25 : 10 sur le poste, 15 réservés sur le solde).
$ins = function (array $f, array $p, array $m, int $cr, int $sr) use ($pdo): int {
    $now = wsm_ai_maintenant();
    $pdo->prepare("INSERT INTO wsm_ai_taches (firma_id, poste_id, membre_id, automatisation_id, fonction, demande, statut, mode, test, resultat, references_json, manque_json,
                          action_json, action_statut, credits_reserves, solde_reserve, modele, wersja, masques, created_at, updated_at)
                   VALUES (?,?,?,0,'repondre','Demande', 'en_cours', 'claude', 0, '', '[]', '[]', '', '', ?, ?, 'x', 1, 0, ?, ?)")
        ->execute([(int) $f['id'], (int) $p['id'], (int) $m['id'], $cr, $sr, $now, $now]);
    return (int) $pdo->lastInsertId();
};
[$f1, $p1, $m1] = $monter('abonne', 0, 10000, 90);
$t1 = $ins($f1, $p1, $m1, 10, wsm_ai_credits_en_grosze($pdo, 15));
$pr = wsm_ai_profil_resolu($pdo, $f1, 'redaction');
$usage = ['input_tokens' => 0, 'output_tokens' => (int) floor(29.5 * wsm_ai_param($pdo, 'credit_usd') * 1e6 / $pr['prix_out'])];
wsm_ai_tache_executer($pdo, $t1);
$r1 = wsm_ai_tache($pdo, (int) $f1['id'], $t1);
ok('tâche réelle de 30 crédits', (int) $r1['credits'] === 30 && $r1['statut'] === 'terminee', [$r1['credits'], $r1['statut'], $r1['erreur'] ?? '']);
$mv = array_map('intval', $pdo->query("SELECT montant FROM wsm_ai_solde WHERE ref = 'tache:$t1'")->fetchAll(PDO::FETCH_COLUMN));
ok('débit tache:<id> de credits_en_grosze(20)', $mv === [-wsm_ai_credits_en_grosze($pdo, 20)], $mv);
ok('solde_reserve remis à 0', (int) $r1['solde_reserve'] === 0);
ok('solde = recharge - débit', wsm_ai_solde($pdo, (int) $f1['id']) === 10000 - wsm_ai_credits_en_grosze($pdo, 20), wsm_ai_solde($pdo, (int) $f1['id']));
$pdo->prepare("UPDATE wsm_ai_taches SET statut = 'en_cours' WHERE id = ?")->execute([$t1]);
wsm_ai_tache_executer($pdo, $t1);
ok('rapprochement rejoué : un seul débit', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_solde WHERE ref = 'tache:$t1'")->fetchColumn() === 1);

// Plafonné : solde plus petit que le coût réel, jamais négatif.
[$f7, $p7, $m7] = $monter('abonne', 0, 100, 90);
$usage = ['input_tokens' => 0, 'output_tokens' => (int) floor(29.5 * wsm_ai_param($pdo, 'credit_usd') * 1e6 / $pr['prix_out'])];
$t7 = $ins($f7, $p7, $m7, 10, wsm_ai_credits_en_grosze($pdo, 5));
wsm_ai_tache_executer($pdo, $t7);
ok('jamais de solde négatif : débit plafonné au solde', wsm_ai_solde($pdo, (int) $f7['id']) === 0, wsm_ai_solde($pdo, (int) $f7['id']));
$jr = $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = " . (int) $f7['id'] . " AND action = 'solde_plafonne'")->fetchColumn();
ok('l\'écart est journalisé', (int) $jr === 1, $jr);

// Échec, annulation : aucun débit, réservation libérée.
[$f8, $p8, $m8] = $monter('abonne', 0, 10000, 90);
$t8 = $ins($f8, $p8, $m8, 10, 500);
wsm_ai_transport(fn(array $b) => [500, null]);
wsm_ai_tache_executer($pdo, $t8);
$r8 = wsm_ai_tache($pdo, (int) $f8['id'], $t8);
ok('tâche échouée : aucun débit, réservation libérée', $r8['statut'] === 'echouee' && (int) $r8['solde_reserve'] === 0 && wsm_ai_solde($pdo, (int) $f8['id']) === 10000, [$r8['statut'], $r8['solde_reserve']]);
$t9 = $ins($f8, $p8, $m8, 10, 500);
$pdo->prepare("UPDATE wsm_ai_taches SET updated_at = ? WHERE id = ?")->execute([wsm_ai_maintenant(time() - 3600), $t9]);
wsm_ai_zegar($pdo);
ok('tâche interrompue : réservation libérée, aucun débit', (int) wsm_ai_tache($pdo, (int) $f8['id'], $t9)['solde_reserve'] === 0 && wsm_ai_solde($pdo, (int) $f8['id']) === 10000);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
