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


// ---- 6. Recharger à la main par Stripe ---------------------------------------------------------
echo "\n-- 6. recharge Stripe : une vraie commande de la boutique --\n";
require_once dirname(__DIR__) . '/stripe.php';
$pose = fn(array $c) => wsm_config_overlay(['stripe' => array_replace(
    ['secret_key' => '', 'publishable_key' => '', 'webhook_secret' => '', 'account' => ''], $c)]);
$pose(['secret_key' => 'sk_test_A', 'publishable_key' => 'pk_test_B', 'account' => 'acct_1Sklep', 'webhook_secret' => 'whsec_X']);
$sessions = [];
wsm_stripe_transport(function ($m, $p, $params, $acct, $idem) use (&$sessions) {
    if ($m === 'POST' && $p === '/v1/checkout/sessions') {
        $sid = 'cs_test_r' . (count($sessions) + 1);
        $sessions[] = ['id' => $sid, 'params' => $params];
        return [200, ['id' => $sid, 'client_secret' => 'cs_secret_' . $sid]];
    }
    return [200, []];
});
$pr = $pdo->query("SELECT * FROM wsm_products WHERE id = 'tr-recharge'")->fetch();
ok('produit tr-recharge importé, TVA 23 %, 1 zł, hors vitrine', $pr && (float) $pr['vat_rate'] == 0.23 && (float) $pr['prix'] == 1.0
    && (int) $pr['shop_visible'] === 0 && (int) $pr['active'] === 1 && $pr['rodzaj'] === 'usluga', $pr);
ok('absent de la boutique publique', !in_array('tr-recharge', array_column(wsm_shop_products($pdo, 'pl'), 'id'), true));

$idR = wsm_ai_firma_creer($pdo, 'Recharge SA', 'prop@recharge.test', 'abonne', 'Paul Prop');
$firmaR = wsm_ai_firma($pdo, $idR);
$propR = wsm_ai_membre($pdo, $idR, 'prop@recharge.test');
wsm_ai_membre_enregistrer($pdo, $firmaR, $propR, 'collab@recharge.test', 'Colette', 'collaborateur', [], false);
wsm_ai_membre_enregistrer($pdo, $firmaR, $propR, 'adm@recharge.test', 'Adam', 'admin', [], false);
$collabR = wsm_ai_membre($pdo, $idR, 'collab@recharge.test');
$admR = wsm_ai_membre($pdo, $idR, 'adm@recharge.test');
$nbCmd = fn() => (int) $pdo->query("SELECT COUNT(*) FROM wsm_orders")->fetchColumn();

$n0 = $nbCmd();
[$o49, $m49] = wsm_ai_recharge_commande($pdo, $firmaR, $propR, 49);
ok('49 zł : refus « 50 zł au moins », aucune commande', $o49 === false && str_contains($m49, '50 zł au moins') && $nbCmd() === $n0, $m49);
$idE = wsm_ai_firma_creer($pdo, 'Essai SA', 'prop@essai.test', 'essai');
[$oE, $mE] = wsm_ai_recharge_commande($pdo, wsm_ai_firma($pdo, $idE), wsm_ai_membre($pdo, $idE, 'prop@essai.test'), 100);
ok('entreprise en essai : refus', $oE === false && $nbCmd() === $n0, $mE);
[$oC, $mC] = wsm_ai_recharge_commande($pdo, $firmaR, $collabR, 100);
ok('collaborateur : refus', $oC === false && $nbCmd() === $n0, $mC);
$pose([]);
[$oS, $mS, $cS] = wsm_ai_recharge_commande($pdo, $firmaR, $propR, 100);
ok('sans Stripe prêt : refus, jamais d\'argent fictif', $oS === false && $cS === null && $nbCmd() === $n0 && wsm_ai_solde($pdo, $idR) === 0, $mS);
$pose(['secret_key' => 'sk_test_A', 'publishable_key' => 'pk_test_B', 'account' => 'acct_1Sklep', 'webhook_secret' => 'whsec_X']);

$firmesAvant = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_firmy")->fetchColumn();
$postesAvant = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_postes")->fetchColumn();
[$ok200, $m200, $cmd] = wsm_ai_recharge_commande($pdo, $firmaR, $admR, 200);
$li = $cmd ? $pdo->query("SELECT product_id, qty FROM wsm_order_items WHERE order_id = " . (int) $cmd['id'])->fetchAll() : [];
ok('200 zł : commande tr-recharge × 200, total 20000, e-mail et société de l\'entreprise',
   $ok200 === true && $cmd && (int) $cmd['total_gross'] === 20000 && $cmd['email'] === 'prop@recharge.test' && $cmd['company'] === 'Recharge SA'
   && count($li) === 1 && $li[0]['product_id'] === 'tr-recharge' && (int) $li[0]['qty'] === 200 && (int) $cmd['shipping_gross'] === 0, [$m200, $cmd['total_gross'] ?? null, $li]);
ok('commande sans expédition : méthode sans envoi', $cmd && wsm_ship_kind($pdo, (string) $cmd['delivery_method']) === 'brak', $cmd['delivery_method'] ?? null);
ok('commande non payée : solde inchangé', wsm_ai_solde($pdo, $idR) === 0);

$cs1 = wsm_stripe_checkout($pdo, $cmd, 'https://trooper.test/retour');
ok('la session Stripe est ouverte pour 20000 grosze', $cs1['client_secret'] !== '' && ($sessions[0]['params']['line_items'][0]['price_data']['unit_amount'] ?? 0) === 20000, $cs1);
$retour = fn(string $sid, int $montant) => wsm_stripe_transport(function ($m, $p) use ($sid, $montant, $cmd) {
    return [200, ['id' => $sid, 'client_reference_id' => $cmd['code'], 'status' => 'complete', 'payment_status' => 'paid',
                  'amount_total' => $montant, 'currency' => 'pln']];
});
// Un montant différent n'est jamais crédité.
$retour('cs_test_r1', 19900);
ok('session à 19900 : « kwota », rien crédité', wsm_stripe_session_sync($pdo, $cmd, 'cs_test_r1') === 'kwota' && wsm_ai_solde($pdo, $idR) === 0);
ok('… l\'événement de la commande le dit', (int) $pdo->query("SELECT COUNT(*) FROM wsm_order_events WHERE order_id = " . (int) $cmd['id'] . " AND event = 'platnosc_kwota_niezgodna'")->fetchColumn() === 1);
$retour('cs_test_r1', 20000);
ok('session payée relue chez Stripe : solde +20000', wsm_stripe_session_sync($pdo, $cmd, 'cs_test_r1') === 'oplacone' && wsm_ai_solde($pdo, $idR) === 20000, wsm_ai_solde($pdo, $idR));
$mv = $pdo->query("SELECT type, montant, ref, libelle FROM wsm_ai_solde WHERE firma_id = $idR")->fetchAll();
ok('mouvement recharge, ref commande:<id>, libellé avec le code', count($mv) === 1 && $mv[0]['type'] === 'recharge' && (int) $mv[0]['montant'] === 20000
   && $mv[0]['ref'] === 'commande:' . $cmd['id'] && str_contains($mv[0]['libelle'], $cmd['code']), $mv);
$evt = json_encode(['id' => 'evt_r1', 'type' => 'checkout.session.completed', 'account' => 'acct_1Sklep', 'data' => ['object' =>
    ['id' => 'cs_test_r1', 'client_reference_id' => $cmd['code'], 'payment_status' => 'paid', 'amount_total' => 20000, 'currency' => 'pln']]]);
$t = time();
$sig = 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $evt, 'whsec_X');
[$corps, $http] = wsm_stripe_webhook($pdo, $evt, $sig);
ok('webhook signé rejoué : accepté, mais crédité une seule fois', $http === 200 && wsm_ai_solde($pdo, $idR) === 20000, [$corps, $http, wsm_ai_solde($pdo, $idR)]);
wsm_ai_sur_paiement($pdo, (int) $cmd['id']);
ok('wsm_ai_sur_paiement rejoué : toujours +20000 une fois', wsm_ai_solde($pdo, $idR) === 20000 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_solde WHERE firma_id = $idR")->fetchColumn() === 1);
ok('une recharge ne crée ni entreprise, ni poste, ni ne change l\'état',
   (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_firmy")->fetchColumn() === $firmesAvant
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_postes")->fetchColumn() === $postesAvant
   && wsm_ai_firma($pdo, $idR)['etat'] === 'abonne');

// Une commande de recharge d'une adresse inconnue : rien n'est créé ni crédité.
$pdo->prepare("INSERT INTO wsm_orders (code, access_token, email, first_name, last_name, company, lang, status, payment_status, total_gross, created_at, updated_at)
               VALUES ('TR-INCONNU', 'tok', 'inconnu@nulle.part', 'I', 'I', 'Inconnu', 'fr', 'nowe', 'oczekuje', 5000, datetime('now'), datetime('now'))")->execute();
$oi = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO wsm_order_items (order_id, product_id, name, qty, unit_gross, line_gross) VALUES (?, 'tr-recharge', 'Recharge', 50, 100, 5000)")->execute([$oi]);
wsm_order_mark_paid($pdo, $oi, 'e2e');
ok('adresse inconnue : aucune entreprise créée, rien crédité',
   (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_firmy")->fetchColumn() === $firmesAvant
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_solde WHERE ref = 'commande:$oi'")->fetchColumn() === 0);

// La page de l'espace client.
$page = (string) file_get_contents(dirname(__DIR__, 3) . '/trooper/pages/recharge.php');
$idx = (string) file_get_contents(dirname(__DIR__, 3) . '/trooper/index.php');
ok('la page recharge existe et est routée', $page !== '' && str_contains($idx, "'recharge'"));
ok('la page crée la commande puis envoie vers « zaplac »', str_contains($page, 'wsm_ai_recharge_commande') && str_contains($page, 'zaplac/'));
ok('sans Stripe : « paiement indisponible » et pas de bouton jaune', str_contains($page, 'wsm_stripe_ready()') && str_contains($page, 'Le paiement en ligne est indisponible'));
$shopIdx = (string) file_get_contents(dirname(__DIR__, 3) . '/shop/index.php');
ok('la page commande de la boutique renvoie une recharge vers Trooper « Consommation »', str_contains($shopIdx, 'WSM_AI_PRODUIT_RECHARGE') && str_contains($shopIdx, "wsm_ai_url('conso')"));

// ---- 7. Tour de correction : panier mêlé, trace, rejeu, facture, frontière publique --------------
echo "\n-- 7. recharge : sûreté du crédit et facture --\n";
$cmdBrute = function (string $code, string $email, array $lignes, array $extra = []) use ($pdo): int {
    $cols = ['code' => $code, 'access_token' => bin2hex(random_bytes(8)), 'email' => $email, 'first_name' => 'T', 'last_name' => 'T',
             'company' => 'Brute', 'lang' => 'fr', 'status' => 'nowe', 'payment_status' => 'oczekuje', 'total_gross' => 0];
    $cols = array_replace($cols, $extra);
    if (!isset($extra['total_gross'])) foreach ($lignes as [, , $lg]) $cols['total_gross'] += $lg;
    $pdo->prepare('INSERT INTO wsm_orders (' . implode(',', array_keys($cols)) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($cols));
    $id = (int) $pdo->lastInsertId();
    foreach ($lignes as [$prod, $qty, $lg]) $pdo->prepare("INSERT INTO wsm_order_items (order_id, product_id, name, qty, unit_gross, line_gross) VALUES (?,?,?,?,?,?)")->execute([$id, $prod, $prod, $qty, intdiv($lg, max(1, $qty)), $lg]);
    return $id;
};
$evts = fn(int $id, string $ev) => (int) $pdo->query("SELECT COUNT(*) FROM wsm_order_events WHERE order_id = $id AND event = '$ev'")->fetchColumn();
$soldeAvant = wsm_ai_solde($pdo, $idR);
$om = $cmdBrute('TR-MIXTE', 'prop@recharge.test', [['tr-recharge', 100, 10000], ['tr-agent-commercial', 1, 24900]], ['source' => 'trooper-recharge-' . $idR]);
wsm_order_mark_paid($pdo, $om, 'e2e');
ok('commande mixte payée : aucun crédit, événement écrit', wsm_ai_solde($pdo, $idR) === $soldeAvant && $evts($om, 'trooper_recharge_non_creditee') === 1);
$om2 = $cmdBrute('TR-PORT', 'prop@recharge.test', [['tr-recharge', 100, 10000]], ['source' => 'trooper-recharge-' . $idR, 'shipping_gross' => 1500, 'total_gross' => 11500]);
wsm_order_mark_paid($pdo, $om2, 'e2e');
ok('recharge avec frais de port : aucun crédit, événement écrit', wsm_ai_solde($pdo, $idR) === $soldeAvant && $evts($om2, 'trooper_recharge_non_creditee') === 1);

$on = $cmdBrute('TR-ORPHELINE', 'inconnu2@nulle.part', [['tr-recharge', 50, 5000]]);
wsm_order_mark_paid($pdo, $on, 'e2e');
ok('recharge payée sans entreprise : événement écrit, rien créé', $evts($on, 'trooper_recharge_non_creditee') === 1 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_solde WHERE ref = 'commande:$on'")->fetchColumn() === 0);
$pdo->prepare("UPDATE wsm_orders SET email = 'prop@recharge.test' WHERE id = ?")->execute([$on]);
wsm_order_mark_paid($pdo, $on, 'e2e');      // le webhook redélivré
wsm_order_mark_paid($pdo, $on, 'e2e');
ok('adresse corrigée puis rejeu : crédité une seule fois', wsm_ai_solde($pdo, $idR) === $soldeAvant + 5000 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_solde WHERE ref = 'commande:$on'")->fetchColumn() === 1, wsm_ai_solde($pdo, $idR));

// Autoliquidation UE : 100 zł choisis, 81,30 zł HT payés, crédités 100 zł TTC (la consommation est décomptée TTC).
$soldeRc = wsm_ai_solde($pdo, $idR);
$orc = $cmdBrute('TR-AUTOLIQ', 'prop@recharge.test', [['tr-recharge', 100, 8130]], ['source' => 'trooper-recharge-' . $idR, 'reverse_charge' => 1, 'total_gross' => 8130]);
$pdo->prepare('UPDATE wsm_order_items SET unit_gross = 100, unit_net = 81 WHERE order_id = ?')->execute([$orc]);
wsm_order_mark_paid($pdo, $orc, 'e2e');
ok('autoliquidation UE : crédité du montant TTC choisi (100 zł), pas du HT payé', wsm_ai_solde($pdo, $idR) === $soldeRc + 10000, wsm_ai_solde($pdo, $idR) - $soldeRc);
wsm_order_mark_paid($pdo, $orc, 'e2e');
ok('autoliquidation UE : rejeu, crédité une seule fois', wsm_ai_solde($pdo, $idR) === $soldeRc + 10000);
$onrc = $cmdBrute('TR-PL', 'prop@recharge.test', [['tr-recharge', 30, 3000]], ['source' => 'trooper-recharge-' . $idR]);
wsm_order_mark_paid($pdo, $onrc, 'e2e');
ok('sans autoliquidation : crédité du total encaissé', wsm_ai_solde($pdo, $idR) === $soldeRc + 13000);

// Propriétaire de deux entreprises : la commande nomme celle qui est créditée, et celle-là seule.
$idV = wsm_ai_firma_creer($pdo, 'Vieille SA', 'deux@recharge.test', 'abonne', 'Deux Firmes');
$idN = wsm_ai_firma_creer($pdo, 'Nouvelle SA', 'deux@recharge.test', 'abonne', 'Deux Firmes');
[, , $cV] = wsm_ai_recharge_commande($pdo, wsm_ai_firma($pdo, $idV), wsm_ai_membre($pdo, $idV, 'deux@recharge.test'), 60);
wsm_order_mark_paid($pdo, (int) $cV['id'], 'e2e');
ok('deux entreprises : la commande étiquetée crédite l\'ancienne, pas la plus récente', wsm_ai_solde($pdo, $idV) === 6000 && wsm_ai_solde($pdo, $idN) === 0, [wsm_ai_solde($pdo, $idV), wsm_ai_solde($pdo, $idN)]);
$ot = $cmdBrute('TR-ETIQ', 'deux@recharge.test', [['tr-recharge', 50, 5000]], ['source' => 'trooper-recharge-' . $idR]);
wsm_order_mark_paid($pdo, $ot, 'e2e');
ok('étiquette d\'une entreprise dont l\'adresse n\'est pas membre : personne n\'est crédité (pas de repli)',
   wsm_ai_solde($pdo, $idN) === 0 && wsm_ai_solde($pdo, $idV) === 6000 && $evts($ot, 'trooper_recharge_non_creditee') === 1);

// La facture : l'identité de l'abonnement payé (NIP, adresse), facture demandée.
$oa = $cmdBrute('TR-ABO-NIP', 'fact@recharge.test', [['tr-agent-commercial', 1, 24900]],
    ['client_type' => 'firma', 'company' => 'Facture Sp. z o.o.', 'nip' => '5260250995', 'invoice' => 1, 'bill_street' => 'Prosta', 'bill_building' => '1',
     'bill_postcode' => '00-001', 'bill_city' => 'Warszawa', 'bill_country' => 'PL']);
wsm_order_mark_paid($pdo, $oa, 'e2e');
$idF = (int) $pdo->query("SELECT firma_id FROM wsm_ai_provisions WHERE order_id = $oa")->fetchColumn();
[$okF, , $cF] = wsm_ai_recharge_commande($pdo, wsm_ai_firma($pdo, $idF), wsm_ai_membre($pdo, $idF, 'fact@recharge.test'), 100);
$rF = $okF ? $pdo->query("SELECT * FROM wsm_orders WHERE id = " . (int) $cF['id'])->fetch() : [];
ok('firme provisionnée par un abonnement avec NIP : recharge en client firma, même NIP, facture demandée',
   $okF && $rF['client_type'] === 'firma' && $rF['nip'] === '5260250995' && (int) $rF['invoice'] === 1 && $rF['company'] === 'Facture Sp. z o.o.'
   && $rF['bill_city'] === 'Warszawa' && (int) $rF['total_gross'] === 10000, $rF);
ok('… la page ne promet plus une facture sans condition', !str_contains($page, 'Facture et TVA : celles de la commande'));

// La frontière publique : ni le produit caché, ni les options internes ne passent par la boutique.
[$qp, $eq] = wsm_shop_quote($pdo, [['id' => 'tr-recharge', 'qty' => 5]], wsm_ai_livraison_numerique($pdo), 'fr');
ok('devis public sur tr-recharge : refusé', $eq !== [] && !$qp['lines'], $eq);
$corps = ['items' => [['id' => 'tr-recharge', 'qty' => 200]], 'qty_max' => 5000, 'produits_caches' => ['tr-recharge'], 'delivery_method' => wsm_ai_livraison_numerique($pdo),
          'email' => 'a@b.pl', 'phone' => '500600700', 'first_name' => 'A', 'last_name' => 'B', 'consent_terms' => 1];
$n1 = $nbCmd();
[$oPub, $ePub] = wsm_shop_create_order($pdo, $corps);
ok('commande publique de tr-recharge, avec qty_max et produits_caches dans le corps : refusée, rien créé', $oPub === null && $ePub !== [] && $nbCmd() === $n1, $ePub);

// ---- 8. Tour 2 : un crédit qui lève une exception, pays de facturation hors boutique -------------------
echo "\n-- 8. exception de crédit et pays de facturation --\n";
$oe = $cmdBrute('TR-PANNE', 'prop@recharge.test', [['tr-recharge', 70, 7000]], ['source' => 'trooper-recharge-' . $idR]);
$avant = wsm_ai_solde($pdo, $idR);
$pdo->exec('ALTER TABLE wsm_ai_solde RENAME TO wsm_ai_solde_panne');
$err = null;
try { wsm_order_mark_paid($pdo, $oe, 'e2e'); } catch (Throwable $e) { $err = $e->getMessage(); }
$pdo->exec('ALTER TABLE wsm_ai_solde_panne RENAME TO wsm_ai_solde');
ok('grand livre en panne : la commande reste payée, aucune exception vers le paiement', $err === null
   && $pdo->query("SELECT payment_status FROM wsm_orders WHERE id = $oe")->fetchColumn() === 'oplacone', $err);
ok('… un événement dit pourquoi', $evts($oe, 'trooper_recharge_non_creditee') === 1);
ok('… rien n\'est crédité', wsm_ai_solde($pdo, $idR) === $avant);
wsm_order_mark_paid($pdo, $oe, 'e2e');
wsm_order_mark_paid($pdo, $oe, 'e2e');
ok('rejeu après réparation : crédité une seule fois', wsm_ai_solde($pdo, $idR) === $avant + 7000, wsm_ai_solde($pdo, $idR));

$ob = $cmdBrute('TR-ABO-XX', 'horspays@recharge.test', [['tr-agent-commercial', 1, 24900]],
    ['client_type' => 'firma', 'company' => 'Hors Pays', 'nip' => '5260250995', 'invoice' => 1, 'bill_street' => 'X', 'bill_building' => '1',
     'bill_postcode' => '1000', 'bill_city' => 'Nowhere', 'bill_country' => 'ZZ']);
wsm_order_mark_paid($pdo, $ob, 'e2e');
$idZ = (int) $pdo->query("SELECT firma_id FROM wsm_ai_provisions WHERE order_id = $ob")->fetchColumn();
[$okZ, $mZ, $cZ] = wsm_ai_recharge_commande($pdo, wsm_ai_firma($pdo, $idZ), wsm_ai_membre($pdo, $idZ, 'horspays@recharge.test'), 100);
$rZ = $okZ ? $pdo->query("SELECT * FROM wsm_orders WHERE id = " . (int) $cZ['id'])->fetch() : [];
ok('pays de facturation non desservi : la recharge se crée, la facture garde son pays', $okZ && $rZ['bill_country'] === 'ZZ' && $rZ['ship_country'] === 'PL'
   && (int) $rZ['invoice'] === 1 && $rZ['nip'] === '5260250995' && (int) $rZ['total_gross'] === 10000, [$mZ, $rZ]);

// ---- 9. La recharge automatique ----------------------------------------------------------------
echo "\n-- 9. recharge automatique --\n";
$mails = [];
// Les alertes de solde bas (section 10, objet « … solde bas, 45,00 zł », dans la langue de l'entreprise) ne comptent pas ici :
// ces tests comptent les e-mails de la recharge automatique, dont l'objet ne porte jamais de montant.
wsm_mail_transport(function (array $m) use (&$mails) { if (!str_contains((string) $m['subject'], ' zł')) $mails[] = $m; return [true, '']; });
$appels = [];                       // tous les appels Stripe, dans l'ordre
$piMode = 'succeeded';              // comment répond la création d'un PaymentIntent hors session
$sessionPaid = [];                  // session => PaymentIntent relu chez Stripe
$pis = [];                          // PaymentIntents relus
$recherche = [];
wsm_stripe_transport(function ($m, $p, $params, $acct, $idem) use (&$appels, &$piMode, &$sessions, &$pis, &$recherche) {
    $appels[] = ['m' => $m, 'p' => $p, 'params' => $params, 'acct' => $acct, 'idem' => $idem];
    if ($m === 'POST' && $p === '/v1/checkout/sessions') {
        $sid = 'cs_test_a' . (count($sessions) + 1);
        $sessions[] = ['id' => $sid, 'params' => $params];
        return [200, ['id' => $sid, 'client_secret' => 'cs_secret_' . $sid]];
    }
    if ($m === 'POST' && $p === '/v1/payment_intents') {
        $code = $params['metadata']['order_code'];
        $pi = ['id' => 'pi_auto_' . count($appels), 'status' => $piMode, 'amount' => $params['amount'], 'currency' => $params['currency'],
               'customer' => $params['customer'], 'payment_method' => $params['payment_method'], 'metadata' => $params['metadata']];
        if ($piMode === 'declined') return [402, ['error' => ['message' => 'Your card was declined.', 'code' => 'card_declined',
            'payment_intent' => ['id' => 'pi_decl_' . count($appels), 'status' => 'requires_payment_method'] + $pi]]];
        if ($piMode === 'panne') return [0, null];
        return [200, $pi];
    }
    if ($m === 'GET' && $p === '/v1/payment_intents/search') {
        foreach ($recherche as $c => $pi) if (str_contains((string) ($params['query'] ?? ''), $c)) return [200, ['data' => [$pi]]];
        return [200, ['data' => []]];
    }
    if ($m === 'GET' && str_starts_with($p, '/v1/payment_intents/')) {
        $id = substr($p, strlen('/v1/payment_intents/'));
        return isset($pis[$id]) ? [200, $pis[$id]] : [404, ['error' => ['message' => 'No such payment_intent']]];
    }
    if ($m === 'GET' && str_starts_with($p, '/v1/checkout/sessions/')) {
        $id = substr($p, strlen('/v1/checkout/sessions/'));
        foreach ($sessions as $x) if ($x['id'] === $id && isset($x['relu'])) return [200, $x['relu']];
        return [404, null];
    }
    return [200, []];
});
$posts = function () use (&$appels) { return count(array_filter($appels, fn($a) => $a['m'] === 'POST' && $a['p'] === '/v1/payment_intents')); };
$signe = function (array $ev) {
    $raw = json_encode($ev); $t = time();
    return [$raw, 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $raw, 'whsec_X')];
};

// Une entreprise abonnée avec un poste couvert (l'horloge ne l'expire pas) et un propriétaire.
$idQ = wsm_ai_firma_creer($pdo, 'Auto SA', 'prop@auto.test', 'abonne', 'Alice Auto', 'en');
$pq = wsm_ai_poste_assurer($pdo, $idQ, 'commercial', 'abonnement', 100);
$pdo->prepare("UPDATE wsm_ai_postes SET statut = 'actif', valide_jusqu = '2099-01-01 00:00:00' WHERE id = ?")->execute([$pq]);
$fQ = fn() => wsm_ai_firma($pdo, $idQ);
$propQ = wsm_ai_membre($pdo, $idQ, 'prop@auto.test');
wsm_ai_membre_enregistrer($pdo, $fQ(), $propQ, 'collab@auto.test', 'Colin', 'collaborateur', [], false);
$collabQ = wsm_ai_membre($pdo, $idQ, 'collab@auto.test');

// Livré ÉTEINT : réglage console `solde_auto_actif` à 0 par défaut. Rien ne s'active, rien ne se prélève, la page se tait.
ok('réglage solde_auto_actif : présent, 0 par défaut', isset(WSM_AI_PARAMS['solde_auto_actif']) && WSM_AI_PARAMS['solde_auto_actif'][0] === 0 && wsm_ai_param($pdo, 'solde_auto_actif') == 0 && !wsm_ai_solde_auto_actif($pdo));
$pdo->prepare("UPDATE wsm_ai_firmy SET stripe_customer = 'cus_x', stripe_pm = 'pm_x', stripe_compte = 'acct_1Sklep' WHERE id = ?")->execute([$idQ]);
[$oOff, $mOff] = wsm_ai_solde_auto_regler($pdo, $fQ(), $propQ, true, 100, 200);
ok('éteint : l\'activation est refusée, même avec une carte enregistrée', $oOff === false && (int) $fQ()['solde_auto'] === 0, $mOff);
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_seuil = 100, solde_auto_montant = 200, solde_auto_at = NULL WHERE id = ?")->execute([$idQ]);   // posé de force, comme une base d'avant
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 1000, 'test:off1', '', 'test');                                                                           // solde 10 zł, sous le seuil
$appels = [];
ok('éteint : wsm_ai_solde_auto_verifier ne prélève rien', wsm_ai_solde_auto_verifier($pdo, $fQ()) === null && $posts() === 0);
$zOff = wsm_ai_zegar($pdo, time() + 100);
ok('éteint : l\'horloge ne prélève rien', $zOff['recharges_auto'] === 0 && $posts() === 0 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_orders WHERE source = 'trooper-recharge-$idQ'")->fetchColumn() === 0);
$pageR = (string) file_get_contents(dirname(__DIR__, 3) . '/trooper/pages/recharge.php');
ok('éteint : la page Recharger ne montre la section automatique que réglage allumé', str_contains($pageR, 'if ($abonne && $autoOuvert)') && str_contains($pageR, 'wsm_ai_solde_auto_actif($pdo)'));
$pdoCarte = new PDO('sqlite:' . getenv('WSM_SQLITE_PATH'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);   // le cours est mis en cache par connexion
require_once dirname(__DIR__, 3) . '/trooper/lib.php';
$carteOff = wsm_ai_dans_langue('fr', fn() => tr_solde_carte(['firma' => $fQ(), 'membre' => $propQ], $pdoCarte));
ok('éteint : la carte Solde ne dit rien de la recharge automatique', !str_contains($carteOff, 'Recharge automatique') && !str_contains($carteOff, '#auto') && str_contains($carteOff, 'Alerte sous'), $carteOff);
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 0, stripe_customer = '', stripe_pm = '', stripe_compte = '' WHERE id = ?")->execute([$idQ]);
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', -1000, 'test:off2', '', 'test');
// Allumé : tout ce qui suit l'est (les tests d'avant la livraison éteinte).
wsm_ai_param_zapisz($pdo, 'solde_auto_actif', '1', 'test');
ok('allumé : le réglage console s\'écrit et se lit', wsm_ai_solde_auto_actif($pdo));
$carteOn = wsm_ai_dans_langue('fr', fn() => tr_solde_carte(['firma' => $fQ(), 'membre' => $propQ], $pdoCarte));
ok('allumé : la carte Solde parle de la recharge automatique', str_contains($carteOn, 'Recharge automatique'), $carteOn);

// Réglages : refus.
[$o1, $m1] = wsm_ai_solde_auto_regler($pdo, $fQ(), $propQ, true, 100, 200);
ok('activer sans carte enregistrée : refus « faites d\'abord une recharge »', $o1 === false && str_contains($m1, "faites d'abord une recharge") && (int) $fQ()['solde_auto'] === 0, $m1);
$pdo->prepare("UPDATE wsm_ai_firmy SET stripe_customer = 'cus_x', stripe_pm = 'pm_x', stripe_compte = 'acct_1Sklep' WHERE id = ?")->execute([$idQ]);
[$o2] = wsm_ai_solde_auto_regler($pdo, $fQ(), $propQ, true, -1, 200);
[$o3, $m3] = wsm_ai_solde_auto_regler($pdo, $fQ(), $propQ, true, 100, 49);
[$o4] = wsm_ai_solde_auto_regler($pdo, $fQ(), $propQ, true, 100, 10001);
[$o5] = wsm_ai_solde_auto_regler($pdo, $fQ(), $collabQ, true, 100, 200);
ok('seuil négatif, montant < 50 ou > 10000, collaborateur : refusés',
   $o2 === false && $o3 === false && str_contains($m3, '50 zł au moins') && $o4 === false && $o5 === false && (int) $fQ()['solde_auto'] === 0);
$pdo->prepare("UPDATE wsm_ai_firmy SET stripe_customer = '', stripe_pm = '', stripe_compte = '' WHERE id = ?")->execute([$idQ]);

// Une recharge à la main : la session garde la carte et crée le client Stripe.
[$okQ, , $cmdQ] = wsm_ai_recharge_commande($pdo, $fQ(), $propQ, 200);
$appels = [];
wsm_stripe_checkout($pdo, $cmdQ, 'https://trooper.test/retour');
$prm = $sessions[count($sessions) - 1]['params'];
ok('session de recharge sans client connu : setup_future_usage off_session et customer_creation always, e-mail gardé',
   ($prm['payment_intent_data']['setup_future_usage'] ?? '') === 'off_session' && ($prm['customer_creation'] ?? '') === 'always'
   && !isset($prm['customer']) && ($prm['customer_email'] ?? '') === 'prop@auto.test', $prm);
$cmdShop = $cmdBrute('TR-SHOP-A', 'shop@auto.test', [['tr-agent-commercial', 1, 24900]]);
wsm_stripe_checkout($pdo, $pdo->query("SELECT * FROM wsm_orders WHERE id = $cmdShop")->fetch(), 'https://shop.test/retour');
$prs = $sessions[count($sessions) - 1]['params'];
ok('commande de boutique : paramètres inchangés (ni carte gardée, ni client)', !isset($prs['customer_creation']) && !isset($prs['customer'])
   && !isset($prs['payment_intent_data']['setup_future_usage']) && ($prs['customer_email'] ?? '') === 'shop@auto.test', $prs);
$cmdMix = $cmdBrute('TR-MIX-A', 'mix@auto.test', [['tr-recharge', 100, 10000], ['tr-agent-commercial', 1, 24900]]);
wsm_stripe_checkout($pdo, $pdo->query("SELECT * FROM wsm_orders WHERE id = $cmdMix")->fetch(), 'https://shop.test/retour');
$prm2 = $sessions[count($sessions) - 1]['params'];
ok('panier mêlé : pas de carte gardée', !isset($prm2['customer_creation']) && !isset($prm2['payment_intent_data']['setup_future_usage']));

// Le paiement relu chez Stripe : le PaymentIntent porte client et carte.
$sidQ = $sessions[count($sessions) - 3]['id'];
$piManuel = ['id' => 'pi_man_1', 'status' => 'succeeded', 'amount' => 20000, 'currency' => 'pln', 'customer' => 'cus_auto1', 'payment_method' => 'pm_auto1',
             'metadata' => ['order_code' => $cmdQ['code']]];
$pis['pi_man_1'] = $piManuel;
foreach ($sessions as &$sx) if ($sx['id'] === $sidQ) $sx['relu'] = ['id' => $sidQ, 'client_reference_id' => $cmdQ['code'], 'status' => 'complete', 'payment_status' => 'paid',
    'amount_total' => 20000, 'currency' => 'pln', 'payment_intent' => 'pi_man_1'];
unset($sx);
ok('session payée relue : solde crédité', wsm_stripe_session_sync($pdo, $cmdQ, $sidQ) === 'oplacone' && wsm_ai_solde($pdo, $idQ) === 20000, wsm_ai_solde($pdo, $idQ));
ok('… client et carte enregistrés sur l\'entreprise de l\'étiquette', $fQ()['stripe_customer'] === 'cus_auto1' && $fQ()['stripe_pm'] === 'pm_auto1', [$fQ()['stripe_customer'], $fQ()['stripe_pm']]);

// Un webhook non signé ne touche ni la carte ni le solde.
$cmdQ2 = wsm_ai_recharge_commande($pdo, $fQ(), $propQ, 60)[2];
$evFaux = ['id' => 'evt_faux1', 'type' => 'payment_intent.succeeded', 'account' => 'acct_1Sklep', 'data' => ['object' =>
    ['id' => 'pi_faux', 'status' => 'succeeded', 'amount' => 6000, 'currency' => 'pln', 'customer' => 'cus_pirate', 'payment_method' => 'pm_pirate', 'metadata' => ['order_code' => $cmdQ2['code']]]]];
[$rawF] = $signe($evFaux);
[$cF, $hF] = wsm_stripe_webhook($pdo, $rawF, 't=' . time() . ',v1=' . str_repeat('0', 64));
ok('payment_intent.succeeded non signé : 400, ni crédit ni carte', $hF === 400 && wsm_ai_solde($pdo, $idQ) === 20000 && $fQ()['stripe_customer'] === 'cus_auto1');
$cmdSession2 = wsm_stripe_checkout($pdo, $cmdQ2, 'https://trooper.test/retour');
ok('recharge suivante avec un client connu : customer envoyé, pas d\'e-mail, pas de création', ($sessions[count($sessions) - 1]['params']['customer'] ?? '') === 'cus_auto1'
   && !isset($sessions[count($sessions) - 1]['params']['customer_email']) && !isset($sessions[count($sessions) - 1]['params']['customer_creation']), $sessions[count($sessions) - 1]['params']);
// payment_intent.succeeded signé pour cette commande de recharge à la main (autre chemin que la session) : crédité une fois.
$piM2 = ['id' => 'pi_man_2', 'status' => 'succeeded', 'amount' => 6000, 'currency' => 'pln', 'customer' => 'cus_auto2', 'payment_method' => 'pm_auto2', 'metadata' => ['order_code' => $cmdQ2['code']]];
[$raw2, $sig2] = $signe(['id' => 'evt_pi_m2', 'type' => 'payment_intent.succeeded', 'account' => 'acct_1Sklep', 'data' => ['object' => $piM2]]);
[, $h2] = wsm_stripe_webhook($pdo, $raw2, $sig2);
[, $h2b] = wsm_stripe_webhook($pdo, $raw2, $sig2);
ok('payment_intent.succeeded signé d\'une recharge : +6000 une fois, carte mise à jour', $h2 === 200 && $h2b === 200 && wsm_ai_solde($pdo, $idQ) === 26000 && $fQ()['stripe_pm'] === 'pm_auto2', wsm_ai_solde($pdo, $idQ));
$pdo->prepare("UPDATE wsm_ai_firmy SET stripe_customer = 'cus_auto1', stripe_pm = 'pm_auto1', stripe_compte = 'acct_1Sklep' WHERE id = ?")->execute([$idQ]);

// Activation, puis le seuil : 100 zł, montant 200 zł, solde 90 zł.
[$oOn, $mOn] = wsm_ai_solde_auto_regler($pdo, $fQ(), $propQ, true, 100, 200);
ok('activation avec carte enregistrée', $oOn === true && (int) $fQ()['solde_auto'] === 1 && (int) $fQ()['solde_auto_seuil'] === 100 && (int) $fQ()['solde_auto_montant'] === 200, $mOn);
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', -(26000 - 9000), 'test:auto1', '', 'test');   // solde 90 zł
$appels = [];
ok('solde 100 zł, seuil 100 zł : pas sous le seuil, rien', (function () use ($pdo, $idQ, $fQ, &$appels, $posts) {
    wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 1000, 'test:auto2', '', 'test');
    $r = wsm_ai_solde_auto_verifier($pdo, $fQ()); wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', -1000, 'test:auto3', '', 'test');
    return $r === null && $posts() === 0;
})());
$soldeAv = wsm_ai_solde($pdo, $idQ);
$code1 = wsm_ai_solde_auto_verifier($pdo, $fQ());
$o1r = $code1 ? $pdo->query("SELECT * FROM wsm_orders WHERE code = " . $pdo->quote($code1))->fetch() : null;
$pc = array_values(array_filter($appels, fn($a) => $a['p'] === '/v1/payment_intents' && $a['m'] === 'POST'))[0] ?? null;
ok('solde 90 zł : une commande hors session de 200 zł, payée, créditée', $code1 !== null && $o1r && (int) $o1r['total_gross'] === 20000 && $o1r['payment_status'] === 'oplacone'
   && wsm_ai_solde($pdo, $idQ) === $soldeAv + 20000 && $posts() === 1, [$code1, wsm_ai_solde($pdo, $idQ)]);
ok('le PaymentIntent : 20000 pln, client, carte, hors session, confirmé, commande en métadonnée, compte connecté',
   $pc && $pc['params']['amount'] === 20000 && $pc['params']['currency'] === 'pln' && $pc['params']['customer'] === 'cus_auto1' && $pc['params']['payment_method'] === 'pm_auto1'
   && $pc['params']['off_session'] === 'true' && $pc['params']['confirm'] === 'true' && $pc['params']['metadata']['order_code'] === $code1 && $pc['acct'] === 'acct_1Sklep'
   && $pc['idem'] === 'pi-' . $code1, $pc);
ok('la commande porte l\'étiquette de l\'entreprise et sa tentative est enregistrée', $o1r['source'] === 'trooper-recharge-' . $idQ
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_payments WHERE order_id = " . (int) $o1r['id'] . " AND provider = 'stripe' AND status = 'oplacone'")->fetchColumn() === 1);
ok('solde_auto_at posé, en UTC', abs(strtotime($fQ()['solde_auto_at'] . ' UTC') - time()) < 30, $fQ()['solde_auto_at']);
// Deuxième vérification dans les 24 h : rien, même sous le seuil.
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', -(wsm_ai_solde($pdo, $idQ) - 5000), 'test:auto4', '', 'test');
ok('deuxième vérification dans les 24 h : rien', wsm_ai_solde_auto_verifier($pdo, $fQ()) === null && $posts() === 1);
$z = wsm_ai_zegar($pdo, time() + 3600);
ok('l\'horloge à +1 h : rien non plus', $z['recharges_auto'] === 0 && $posts() === 1);
$z = wsm_ai_zegar($pdo, time() + 25 * 3600);
ok('l\'horloge à +25 h : une nouvelle recharge', $z['recharges_auto'] === 1 && $posts() === 2 && wsm_ai_solde($pdo, $idQ) === 25000, [$z['recharges_auto'], $posts(), wsm_ai_solde($pdo, $idQ)]);

// Deux vérifications simultanées (même instantané de l'entreprise) : un seul prélèvement.
$idC = wsm_ai_firma_creer($pdo, 'Course SA', 'prop@course.test', 'abonne', 'Cora Course');
$pdo->prepare("UPDATE wsm_ai_firmy SET stripe_customer = 'cus_c', stripe_pm = 'pm_c', stripe_compte = 'acct_1Sklep', solde_auto = 1, solde_auto_seuil = 100, solde_auto_montant = 100 WHERE id = ?")->execute([$idC]);
$vieux = wsm_ai_firma($pdo, $idC);
$avant = $posts();
$ra = wsm_ai_solde_auto_verifier($pdo, $vieux);
$rb = wsm_ai_solde_auto_verifier($pdo, $vieux);
ok('deux vérifications successives du même instantané (le verrou SQL est dans le UPDATE) : un seul prélèvement', $ra !== null && $rb === null && $posts() === $avant + 1, [$ra, $rb]);

// Garde-fous : démonstration, entreprise non abonnée, Stripe pas prêt, transaction ouverte.
$cas = function (string $nom, callable $prepare) use ($pdo, &$posts, $idQ, $fQ) {
    $avant = $posts();
    $pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL, etat = 'abonne', mode_demo = 0 WHERE id = ?")->execute([$idQ]);
    $prepare();
    $r = wsm_ai_solde_auto_verifier($pdo, $fQ());
    ok($nom, $r === null && $posts() === $avant, $r);
};
$cas('mode démonstration : jamais de prélèvement', fn() => $pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 1 WHERE id = ?")->execute([$idQ]));
$cas('entreprise plus abonnée : rien', fn() => $pdo->prepare("UPDATE wsm_ai_firmy SET etat = 'abonnement_expire' WHERE id = ?")->execute([$idQ]));
$soldeNon = wsm_ai_solde($pdo, $idQ);
ok('… et rien n\'est débité ni crédité', wsm_ai_solde($pdo, $idQ) === $soldeNon);
$cas('Stripe pas prêt : rien', fn() => $pose([]));
$pose(['secret_key' => 'sk_test_A', 'publishable_key' => 'pk_test_B', 'account' => 'acct_1Sklep', 'webhook_secret' => 'whsec_X']);
$cas('transaction ouverte : rien, aucun appel Stripe', function () use ($pdo) { $pdo->beginTransaction(); });
if ($pdo->inTransaction()) $pdo->rollBack();
$cas('option désactivée : rien', fn() => $pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 0 WHERE id = ?")->execute([$idQ]));

// Le débit d'une tâche déclenche la vérification, seulement après le commit.
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL, etat = 'abonne', mode_demo = 0 WHERE id = ?")->execute([$idQ]);
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 10000 - wsm_ai_solde($pdo, $idQ), 'test:auto5', '', 'test');   // exactement 100 zł
$tt = ['id' => 777, 'solde_reserve' => 2000, 'credits_reserves' => 0];
$avant = $posts();
$pdo->beginTransaction();
wsm_ai_conso_regler($pdo, $tt, $idQ, 'commercial', 'x', 50, 0, 0, 0);
ok('débit dans une transaction ouverte : aucune recharge lancée', $posts() === $avant && wsm_ai_solde($pdo, $idQ) < 10000, [$posts(), $avant]);
$pdo->commit();
$z = wsm_ai_zegar($pdo);
ok('… l\'horloge la rattrape', $z['recharges_auto'] === 1 && $posts() === $avant + 1, [$z['recharges_auto'], $posts()]);
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto_at = NULL WHERE id = ?")->execute([$idQ]);
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 10000 - wsm_ai_solde($pdo, $idQ), 'test:auto6', '', 'test');
$tt2 = ['id' => 778, 'solde_reserve' => 2000, 'credits_reserves' => 0];
$avant = $posts();
wsm_ai_conso_regler($pdo, $tt2, $idQ, 'commercial', 'x', 50, 0, 0, 0);
ok('débit hors transaction : la recharge part tout de suite, après le commit', $posts() === $avant + 1, [$posts(), $avant]);

// Échecs : refus de la carte, authentification demandée, panne de transport.
$echec = function (string $mode, string $nom) use ($pdo, $idQ, $fQ, &$piMode, &$mails, &$appels, $posts, &$jetons) {
    $piMode = $mode; $mails = []; $jetons = ($jetons ?? 0) + 1;
    $pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL, etat = 'abonne', mode_demo = 0 WHERE id = ?")->execute([$idQ]);
    wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 1000 - wsm_ai_solde($pdo, $idQ), 'test:echec' . $jetons, '', 'test');
    $jr = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = $idQ AND action = 'recharge_auto_echec'")->fetchColumn();
    $code = wsm_ai_solde_auto_verifier($pdo, $fQ());
    $ev = $code ? (int) $pdo->query("SELECT COUNT(*) FROM wsm_order_events e JOIN wsm_orders o ON o.id = e.order_id WHERE o.code = " . $pdo->quote($code) . " AND e.event = 'trooper_recharge_auto_echec'")->fetchColumn() : 0;
    ok("$nom : option désactivée, journal, événement de commande, commande non payée",
       (int) $fQ()['solde_auto'] === 0 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = $idQ AND action = 'recharge_auto_echec'")->fetchColumn() === $jr + 1
       && $ev === 1 && $code !== null && $pdo->query("SELECT payment_status FROM wsm_orders WHERE code = " . $pdo->quote($code))->fetchColumn() !== 'oplacone', [$code, $ev]);
    ok("$nom : e-mail au propriétaire, en anglais (langue de l'entreprise)", count($mails) === 1 && $mails[0]['to'] === 'prop@auto.test'
       && str_contains($mails[0]['subject'], 'automatic') , array_map(fn($m) => [$m['to'] ?? '', $m['subject'] ?? ''], $mails));
};
$echec('declined', 'carte refusée');
$echec('requires_action', 'authentification demandée');
$piMode = 'succeeded';

// Pas de réponse de Stripe : en attente (pas d'échec), l'horloge rejoue UNE fois la même requête.
$piMode = 'panne'; $mails = [];
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL, etat = 'abonne', mode_demo = 0 WHERE id = ?")->execute([$idQ]);
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 1000 - wsm_ai_solde($pdo, $idQ), 'test:panne1', '', 'test');
$codeT = wsm_ai_solde_auto_verifier($pdo, $fQ());
ok('panne de transport : en attente, l\'option reste active, aucun e-mail', $codeT !== null && (int) $fQ()['solde_auto'] === 1 && !$mails
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_payments p JOIN wsm_orders o ON o.id = p.order_id WHERE o.code = " . $pdo->quote($codeT) . " AND p.status = 'hs_attente'")->fetchColumn() === 1);
$piMode = 'succeeded';
$av = $posts();
$z = wsm_ai_zegar($pdo, time() + 200);
$idemPanne = array_values(array_filter($appels, fn($a) => $a['p'] === '/v1/payment_intents' && $a['m'] === 'POST'));
ok('l\'horloge rejoue la requête avec la même clé d\'idempotence : crédité une fois, pas d\'échec',
   $posts() === $av + 1 && end($idemPanne)['idem'] === 'pi-' . $codeT && wsm_ai_solde($pdo, $idQ) === 21000 && (int) $fQ()['solde_auto'] === 1 && !$mails && $z['recharges_reglees'] === 1,
   [$posts() - $av, wsm_ai_solde($pdo, $idQ), $z]);
wsm_ai_zegar($pdo, time() + 260);
ok('… un tour de plus ne rejoue rien', $posts() === $av + 1 && wsm_ai_solde($pdo, $idQ) === 21000);
// Deux pannes de suite (le nouvel essai n'a pas de réponse non plus) : JAMAIS un échec dans les 23 h. La carte a pu être
// débitée au nouvel essai : la ligne reste en attente, la recherche du tour suivant trouve le PaymentIntent, crédité une fois, sans e-mail d'échec.
$piMode = 'panne'; $mails = [];
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL WHERE id = ?")->execute([$idQ]);
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 1000 - wsm_ai_solde($pdo, $idQ), 'test:panne2', '', 'test');
$codeT2 = wsm_ai_solde_auto_verifier($pdo, $fQ());
$av = $posts();
wsm_ai_zegar($pdo, time() + 200);
$oT2 = $pdo->query("SELECT * FROM wsm_orders WHERE code = " . $pdo->quote($codeT2))->fetch();
ok('deux pannes de suite : le nouvel essai a eu lieu, la ligne reste en attente, ni échec ni e-mail, option active',
   $codeT2 !== null && $posts() === $av + 1 && (int) $fQ()['solde_auto'] === 1 && !$mails && wsm_ai_solde($pdo, $idQ) === 1000
   && $oT2['payment_status'] !== 'nieudane' && (int) $pdo->query("SELECT COUNT(*) FROM wsm_payments WHERE order_id = " . (int) $oT2['id'] . " AND status = 'hs_attente'")->fetchColumn() === 1
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_order_events WHERE order_id = " . (int) $oT2['id'] . " AND event = 'platnosc_blad'")->fetchColumn() === 0,
   [$codeT2, count($mails), $oT2['payment_status']]);
// Le nouvel essai avait en fait débité la carte : la recherche du tour suivant trouve le PaymentIntent.
$recherche[$codeT2] = ['id' => 'pi_perdu2', 'status' => 'succeeded', 'amount' => (int) $oT2['total_gross'], 'currency' => 'pln', 'customer' => 'cus_auto1', 'payment_method' => 'pm_auto1', 'metadata' => ['order_code' => $codeT2, 'trooper_auto' => '1']];
$av = $posts();
wsm_ai_zegar($pdo, time() + 260); wsm_ai_zegar($pdo, time() + 320);
ok('… le tour suivant : la recherche trouve le PaymentIntent, crédité UNE fois, aucun POST, aucun e-mail d\'échec, commande payée',
   $posts() === $av && wsm_ai_solde($pdo, $idQ) === 1000 + (int) $oT2['total_gross'] && !$mails && (int) $fQ()['solde_auto'] === 1
   && (string) $pdo->query("SELECT payment_status FROM wsm_orders WHERE id = " . (int) $oT2['id'])->fetchColumn() === 'oplacone', [wsm_ai_solde($pdo, $idQ), $mails]);
unset($recherche[$codeT2]);
$piMode = 'succeeded';

// payment_intent.succeeded signé : pour une réponse synchrone « processing », le webhook règle.
$piMode = 'processing';
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL WHERE id = ?")->execute([$idQ]);
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 1000 - wsm_ai_solde($pdo, $idQ), 'test:proc', '', 'test');
$mails = [];
$codeP = wsm_ai_solde_auto_verifier($pdo, $fQ());
$oP = $pdo->query("SELECT * FROM wsm_orders WHERE code = " . $pdo->quote((string) $codeP))->fetch();
ok('réponse « processing » : ni crédit ni échec, l\'option reste active', $codeP !== null && wsm_ai_solde($pdo, $idQ) === 1000 && (int) $fQ()['solde_auto'] === 1 && !$mails, wsm_ai_solde($pdo, $idQ));
$piOk = ['id' => 'pi_proc', 'status' => 'succeeded', 'amount' => 20000, 'currency' => 'pln', 'customer' => 'cus_auto1', 'payment_method' => 'pm_auto1', 'metadata' => ['order_code' => $codeP, 'trooper_auto' => '1']];
$piOk['amount'] = 19900;
[$rawM, $sigM] = $signe(['id' => 'evt_pi_mm', 'type' => 'payment_intent.succeeded', 'account' => 'acct_1Sklep', 'data' => ['object' => $piOk]]);
[$cM, $hM] = wsm_stripe_webhook($pdo, $rawM, $sigM);
ok('événement signé au montant différent : non crédité', $hM === 409 && wsm_ai_solde($pdo, $idQ) === 1000, [$cM, $hM]);
$piOk['amount'] = (int) $oP['total_gross'];
[$rawA, $sigA] = $signe(['id' => 'evt_pi_ma', 'type' => 'payment_intent.succeeded', 'account' => 'acct_AUTRE', 'data' => ['object' => $piOk]]);
[$cA, $hA] = wsm_stripe_webhook($pdo, $rawA, $sigA);
ok('événement signé d\'un autre compte : non crédité', $hA === 409 && wsm_ai_solde($pdo, $idQ) === 1000, [$cA, $hA]);
[$rawG, $sigG] = $signe(['id' => 'evt_pi_mg', 'type' => 'payment_intent.succeeded', 'account' => 'acct_1Sklep', 'data' => ['object' => $piOk]]);
[, $hG] = wsm_stripe_webhook($pdo, $rawG, $sigG);
[, $hG2] = wsm_stripe_webhook($pdo, $rawG, $sigG);
[$rawG3, $sigG3] = $signe(['id' => 'evt_pi_mg_bis', 'type' => 'payment_intent.succeeded', 'account' => 'acct_1Sklep', 'data' => ['object' => $piOk]]);
[, $hG3] = wsm_stripe_webhook($pdo, $rawG3, $sigG3);
ok('payment_intent.succeeded signé : +20000 une seule fois (même événement rejoué, autre événement du même PaymentIntent)',
   $hG === 200 && $hG2 === 200 && $hG3 === 200 && wsm_ai_solde($pdo, $idQ) === 21000, wsm_ai_solde($pdo, $idQ));
$piMode = 'succeeded';

// Reprise d'un prélèvement dont la réponse s'est perdue : recherche d'abord, nouvel essai identique ensuite, jamais après 23 h.
$reset = function (string $ref) use ($pdo, $idQ) {
    $pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL, stripe_customer = 'cus_auto1', stripe_pm = 'pm_auto1', stripe_compte = 'acct_1Sklep' WHERE id = ?")->execute([$idQ]);
    wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 1000 - wsm_ai_solde($pdo, $idQ), $ref, '', 'test');
};
$derniersPost = function () use (&$appels) { return array_values(array_filter($appels, fn($a) => $a['p'] === '/v1/payment_intents' && $a['m'] === 'POST')); };
// a) la recherche trouve un PaymentIntent réussi : crédité une fois, aucun POST.
$piMode = 'panne'; $mails = []; $reset('test:rep1');
$codeR = wsm_ai_solde_auto_verifier($pdo, $fQ());
$oR = $pdo->query("SELECT * FROM wsm_orders WHERE code = " . $pdo->quote($codeR))->fetch();
$recherche[$codeR] = ['id' => 'pi_trouve1', 'status' => 'succeeded', 'amount' => (int) $oR['total_gross'], 'currency' => 'pln', 'customer' => 'cus_auto1', 'payment_method' => 'pm_auto1', 'metadata' => ['order_code' => $codeR, 'trooper_auto' => '1']];
$av = $posts();
wsm_ai_zegar($pdo, time() + 30);
ok('moins de 2 minutes : on attend, on ne cherche pas encore', $posts() === $av && wsm_ai_solde($pdo, $idQ) === 1000);
wsm_ai_zegar($pdo, time() + 200); wsm_ai_zegar($pdo, time() + 260);
ok('la recherche trouve un PaymentIntent réussi : crédité une seule fois, aucun nouveau POST, l\'option reste active',
   $posts() === $av && wsm_ai_solde($pdo, $idQ) === 21000 && (int) $fQ()['solde_auto'] === 1 && !$mails, [$posts() - $av, wsm_ai_solde($pdo, $idQ)]);
unset($recherche[$codeR]);
// b) rien trouvé à 1 h : un seul nouvel essai, même clé, paramètres d'origine, même si la carte a changé entre-temps.
$piMode = 'panne'; $mails = []; $reset('test:rep2');
$codeB = wsm_ai_solde_auto_verifier($pdo, $fQ());
$pdo->prepare("UPDATE wsm_ai_firmy SET stripe_customer = 'cus_nouveau', stripe_pm = 'pm_nouveau' WHERE id = ?")->execute([$idQ]);
$piMode = 'succeeded';
$av = $posts();
wsm_ai_zegar($pdo, time() + 3600); wsm_ai_zegar($pdo, time() + 3700);
$lp = $derniersPost();
$p1 = $lp[count($lp) - 1] ?? null; $p0 = $lp[count($lp) - 2] ?? null;
ok('rien trouvé à 1 h : un seul nouvel essai, même clé, paramètres de la première tentative (pas la carte actuelle)',
   $posts() === $av + 1 && $p1['idem'] === 'pi-' . $codeB && $p1['params']['customer'] === 'cus_auto1' && $p1['params']['payment_method'] === 'pm_auto1'
   && $p1["params"] === $p0["params"] && wsm_ai_solde($pdo, $idQ) === 21000 && (int) $fQ()["solde_auto"] === 1 && !$mails, [$posts() - $av, wsm_ai_solde($pdo, $idQ), $p1["params"] ?? null, $mails]);
// c) rien trouvé à 25 h : plus aucun POST, échec, événement pour le personnel, e-mail.
$piMode = 'panne'; $mails = []; $reset('test:rep3');
$codeC = wsm_ai_solde_auto_verifier($pdo, $fQ());
$piMode = 'succeeded';
$av = $posts();
wsm_ai_zegar($pdo, time() + 25 * 3600);
ok('rien trouvé à 25 h : aucun POST, échec, événement « état inconnu » pour le personnel, e-mail',
   $posts() === $av && (int) $fQ()['solde_auto'] === 0 && count($mails) === 1 && wsm_ai_solde($pdo, $idQ) === 1000
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_order_events e JOIN wsm_orders o ON o.id = e.order_id WHERE o.code = " . $pdo->quote($codeC) . " AND e.event = 'trooper_recharge_etat_inconnu'")->fetchColumn() === 1);
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 0 WHERE id = ?")->execute([$idQ]);
// Des lignes qui ne se résoudront jamais (PaymentIntent inconnu de Stripe) ne bloquent pas la relecture des suivantes.
for ($i = 0; $i < 60; $i++) {
    $oo = $cmdBrute('TR-404-' . $i, 'prop@auto.test', [['tr-recharge', 50, 5000]], ['source' => 'trooper-recharge-' . $idQ]);
    $pdo->prepare("INSERT INTO wsm_payments (order_id, provider, tr_id, tr_title, amount, currency, status) VALUES (?, 'stripe', ?, ?, 5000, 'PLN', 'oczekuje')")->execute([$oo, 'pi_gone' . $i, 'TR-404-' . $i]);
}
$ook = $cmdBrute('TR-LISIBLE', 'prop@auto.test', [['tr-recharge', 50, 5000]], ['source' => 'trooper-recharge-' . $idQ]);
$pdo->prepare("INSERT INTO wsm_payments (order_id, provider, tr_id, tr_title, amount, currency, status) VALUES (?, 'stripe', 'pi_lisible', 'TR-LISIBLE', 5000, 'PLN', 'oczekuje')")->execute([$ook]);
$pis['pi_lisible'] = ['id' => 'pi_lisible', 'status' => 'succeeded', 'amount' => 5000, 'currency' => 'pln', 'customer' => 'cus_auto1', 'payment_method' => 'pm_auto1', 'metadata' => ['order_code' => 'TR-LISIBLE']];
$sAv = wsm_ai_solde($pdo, $idQ);
wsm_ai_zegar($pdo, time() + 400); wsm_ai_zegar($pdo, time() + 460);
ok('60 lignes à jamais introuvables puis une lisible : l\'horloge atteint la lisible',
   wsm_ai_solde($pdo, $idQ) === $sAv + 5000 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_payments WHERE status = 'introuvable'")->fetchColumn() === 60, [wsm_ai_solde($pdo, $idQ) - $sAv]);
ok('… chaque ligne abandonnée a son événement', (int) $pdo->query("SELECT COUNT(*) FROM wsm_order_events WHERE event = 'trooper_recharge_auto_introuvable'")->fetchColumn() === 60);

// « processing » puis relecture de l'horloge (sans webhook) : crédité une fois, l'option reste active.
$piMode = 'processing'; $mails = [];
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL WHERE id = ?")->execute([$idQ]);
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 1000 - wsm_ai_solde($pdo, $idQ), 'test:lect1', '', 'test');
$codeL = wsm_ai_solde_auto_verifier($pdo, $fQ());
$trId = (string) $pdo->query("SELECT p.tr_id FROM wsm_payments p JOIN wsm_orders o ON o.id = p.order_id WHERE o.code = " . $pdo->quote($codeL))->fetchColumn();
$oL = $pdo->query("SELECT * FROM wsm_orders WHERE code = " . $pdo->quote($codeL))->fetch();
$pis[$trId] = ['id' => $trId, 'status' => 'processing', 'amount' => (int) $oL['total_gross'], 'currency' => 'pln', 'customer' => 'cus_auto1', 'payment_method' => 'pm_auto1', 'metadata' => ['order_code' => $codeL, 'trooper_auto' => '1']];
wsm_ai_zegar($pdo, time() + 60);
ok('relecture : toujours « processing », on attend', wsm_ai_solde($pdo, $idQ) === 1000 && (int) $fQ()['solde_auto'] === 1);
$pis[$trId]['status'] = 'succeeded';
$zL = wsm_ai_zegar($pdo, time() + 120);
wsm_ai_zegar($pdo, time() + 180);
ok('relecture sans webhook : « succeeded », crédité une seule fois, l\'option reste active, pas d\'e-mail',
   wsm_ai_solde($pdo, $idQ) === 21000 && (int) $fQ()['solde_auto'] === 1 && !$mails && $zL['recharges_reglees'] === 1, [wsm_ai_solde($pdo, $idQ), $zL]);
// Relecture d'un PaymentIntent resté « requires_payment_method » : échec après le court délai.
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL WHERE id = ?")->execute([$idQ]);
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 1000 - wsm_ai_solde($pdo, $idQ), 'test:lect2', '', 'test');
$codeL2 = wsm_ai_solde_auto_verifier($pdo, $fQ());
$trId2 = (string) $pdo->query("SELECT p.tr_id FROM wsm_payments p JOIN wsm_orders o ON o.id = p.order_id WHERE o.code = " . $pdo->quote($codeL2))->fetchColumn();
$oL2 = $pdo->query("SELECT * FROM wsm_orders WHERE code = " . $pdo->quote($codeL2))->fetch();
$pis[$trId2] = ['id' => $trId2, 'status' => 'requires_payment_method', 'amount' => (int) $oL2['total_gross'], 'currency' => 'pln', 'metadata' => ['order_code' => $codeL2, 'trooper_auto' => '1']];
wsm_ai_zegar($pdo, time() + 10);
$restait = (int) $fQ()['solde_auto'] === 1;
$mails = [];
wsm_ai_zegar($pdo, time() + 300);
ok('PaymentIntent resté « requires_payment_method » : en attente 2 minutes, puis échec (désactivée, e-mail)', $restait && (int) $fQ()['solde_auto'] === 0 && count($mails) === 1);
$piMode = 'succeeded';

// Une carte enregistrée sur un autre compte Stripe est ignorée ; un client disparu est oublié.
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL, stripe_customer = 'cus_vieux', stripe_pm = 'pm_vieux', stripe_compte = 'acct_ANCIEN' WHERE id = ?")->execute([$idQ]);
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 1000 - wsm_ai_solde($pdo, $idQ), 'test:vieux', '', 'test');
$avV = $posts(); $mails = [];
ok('carte d\'un autre compte : pas de prélèvement, option désactivée, e-mail', wsm_ai_solde_auto_verifier($pdo, $fQ()) === null && $posts() === $avV && (int) $fQ()['solde_auto'] === 0 && count($mails) === 1);
[$oV, $mV] = wsm_ai_solde_auto_regler($pdo, $fQ(), $propQ, true, 100, 200);
ok('… et on ne peut pas la réactiver avec cette carte', $oV === false && str_contains($mV, "faites d'abord une recharge"));
$cmdV = wsm_ai_recharge_commande($pdo, $fQ(), $propQ, 80)[2];
wsm_stripe_checkout($pdo, $cmdV, 'https://trooper.test/retour');
$pv = $sessions[count($sessions) - 1]['params'];
ok('Checkout : le client d\'un autre compte est ignoré (customer_creation always, e-mail)', !isset($pv['customer']) && ($pv['customer_creation'] ?? '') === 'always' && !empty($pv['customer_email']), $pv);
// Un client enregistré sur le bon compte mais disparu chez Stripe : resource_missing, on l'oublie, la session s'ouvre.
$pdo->prepare("UPDATE wsm_ai_firmy SET stripe_customer = 'cus_mort', stripe_pm = 'pm_mort', stripe_compte = 'acct_1Sklep' WHERE id = ?")->execute([$idQ]);
$ancien = wsm_stripe_transport();
wsm_stripe_transport(function ($m, $p, $params, $acct, $idem) use ($ancien) {
    if ($m === 'POST' && $p === '/v1/checkout/sessions' && ($params['customer'] ?? '') === 'cus_mort') return [400, ['error' => ['code' => 'resource_missing', 'message' => 'No such customer: cus_mort']]];
    return $ancien($m, $p, $params, $acct, $idem);
});
$cmdV2 = wsm_ai_recharge_commande($pdo, $fQ(), $propQ, 90)[2];
$rV = wsm_stripe_checkout($pdo, $cmdV2, 'https://trooper.test/retour');
$pv2 = $sessions[count($sessions) - 1]['params'];
ok('Checkout avec un client disparu : resource_missing, carte oubliée, la session s\'ouvre sans customer',
   $rV['client_secret'] !== '' && !isset($pv2['customer']) && ($pv2['customer_creation'] ?? '') === 'always' && $fQ()['stripe_customer'] === '' && $fQ()['stripe_pm'] === '' && $fQ()['stripe_compte'] === '', [$rV, $pv2]);
wsm_stripe_transport($ancien);
// Prélèvement hors session avec une carte disparue : échec, carte oubliée.
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL, stripe_customer = 'cus_mort', stripe_pm = 'pm_mort', stripe_compte = 'acct_1Sklep' WHERE id = ?")->execute([$idQ]);
wsm_stripe_transport(function ($m, $p, $params, $acct, $idem) use ($ancien) {
    if ($m === 'POST' && $p === '/v1/payment_intents') return [400, ['error' => ['code' => 'resource_missing', 'message' => 'No such customer']]];
    return $ancien($m, $p, $params, $acct, $idem);
});
$mails = [];
wsm_ai_solde_auto_verifier($pdo, $fQ());
ok('hors session avec un client disparu : échec, carte oubliée, e-mail', (int) $fQ()['solde_auto'] === 0 && $fQ()['stripe_customer'] === '' && count($mails) === 1);
wsm_stripe_transport($ancien);
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL, stripe_customer = 'cus_auto1', stripe_pm = 'pm_auto1', stripe_compte = 'acct_1Sklep' WHERE id = ?")->execute([$idQ]);
[$oH] = wsm_ai_solde_auto_regler($pdo, $fQ(), $propQ, true, 10001, 200);
ok('seuil au-dessus de 10000 zł refusé', $oH === false);

// L'horloge atteint une entreprise sous son seuil même derrière 60 entreprises au-dessus du leur.
$ids = [];
for ($i = 0; $i < 60; $i++) {
    $ii = wsm_ai_firma_creer($pdo, "Riche $i", "riche$i@auto.test", 'abonne');
    $pdo->prepare("UPDATE wsm_ai_firmy SET stripe_customer = 'cus_r', stripe_pm = 'pm_r', stripe_compte = 'acct_1Sklep', solde_auto = 1, solde_auto_seuil = 100, solde_auto_montant = 100 WHERE id = ?")->execute([$ii]);
    $pdo->prepare("INSERT INTO wsm_ai_postes (firma_id, agent_kod, statut, origine, valide_jusqu, created_at, updated_at) VALUES (?,?,?,?,?,?,?)")->execute([$ii, 'commercial', 'actif', 'abonnement', '2099-01-01 00:00:00', wsm_ai_maintenant(), wsm_ai_maintenant()]);
    wsm_ai_solde_mouvement($pdo, $ii, 'recharge', 50000, 'test:riche' . $i, '', 'test');
}
$idP = wsm_ai_firma_creer($pdo, 'Pauvre SA', 'pauvre@auto.test', 'abonne');
$pdo->prepare("UPDATE wsm_ai_firmy SET stripe_customer = 'cus_p', stripe_pm = 'pm_p', stripe_compte = 'acct_1Sklep', solde_auto = 1, solde_auto_seuil = 100, solde_auto_montant = 100 WHERE id = ?")->execute([$idP]);
$pdo->prepare("INSERT INTO wsm_ai_postes (firma_id, agent_kod, statut, origine, valide_jusqu, created_at, updated_at) VALUES (?,?,?,?,?,?,?)")->execute([$idP, 'commercial', 'actif', 'abonnement', '2099-01-01 00:00:00', wsm_ai_maintenant(), wsm_ai_maintenant()]);
wsm_ai_solde_mouvement($pdo, $idP, 'recharge', 3000, 'test:pauvre', '', 'test');
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 0 WHERE id = ?")->execute([$idQ]);
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 0 WHERE id = ?")->execute([$idC]);
$avP = $posts();
$zP = wsm_ai_zegar($pdo, time() + 3 * 86400);
ok('60 entreprises au-dessus de leur seuil puis une dessous : l\'horloge atteint la dernière', $zP['recharges_auto'] === 1 && $posts() === $avP + 1 && wsm_ai_solde($pdo, $idP) === 13000, [$zP['recharges_auto'], wsm_ai_solde($pdo, $idP)]);
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 0 WHERE id <> ?")->execute([$idQ]);

// payment_intent.payment_failed signé : désactive, prévient, journalise (recharge automatique seulement).
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL WHERE id = ?")->execute([$idQ]);
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 1000 - wsm_ai_solde($pdo, $idQ), 'test:pf', '', 'test');
$piMode = 'processing'; $mails = [];
$codeF = wsm_ai_solde_auto_verifier($pdo, $fQ());
$jr0 = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = $idQ AND action = 'recharge_auto_echec'")->fetchColumn();
$piKo = ['id' => 'pi_ko', 'status' => 'requires_payment_method', 'amount' => 20000, 'currency' => 'pln', 'metadata' => ['order_code' => $codeF, 'trooper_auto' => '1'],
         'last_payment_error' => ['message' => 'Your card has insufficient funds.']];
[$rawK, $sigK] = $signe(['id' => 'evt_pi_ko', 'type' => 'payment_intent.payment_failed', 'account' => 'acct_1Sklep', 'data' => ['object' => $piKo]]);
[, $hK] = wsm_stripe_webhook($pdo, $rawK, $sigK);
ok('payment_intent.payment_failed signé : option désactivée, e-mail au propriétaire, ligne de journal',
   $hK === 200 && (int) $fQ()['solde_auto'] === 0 && count($mails) === 1 && $mails[0]['to'] === 'prop@auto.test'
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = $idQ AND action = 'recharge_auto_echec'")->fetchColumn() === $jr0 + 1);
// Un échec de paiement à la main (Checkout, sans l'étiquette trooper_auto) ne touche pas à l'option.
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1 WHERE id = ?")->execute([$idQ]);
$cmdQ3 = wsm_ai_recharge_commande($pdo, $fQ(), $propQ, 70)[2];
$piMan = ['id' => 'pi_man_ko', 'status' => 'requires_payment_method', 'amount' => 7000, 'currency' => 'pln', 'metadata' => ['order_code' => $cmdQ3['code']]];
[$rawN, $sigN] = $signe(['id' => 'evt_pi_man_ko', 'type' => 'payment_intent.payment_failed', 'account' => 'acct_1Sklep', 'data' => ['object' => $piMan]]);
wsm_stripe_webhook($pdo, $rawN, $sigN);
ok('échec d\'une recharge à la main : l\'option automatique reste active', (int) $fQ()['solde_auto'] === 1);
// Une commande de boutique n'est jamais réglée par payment_intent.succeeded (sa session Checkout fait foi).
$soldeAvShop = wsm_ai_solde($pdo, $idQ);
[$rawS, $sigS] = $signe(['id' => 'evt_pi_shop', 'type' => 'payment_intent.succeeded', 'account' => 'acct_1Sklep', 'data' => ['object' =>
    ['id' => 'pi_shop', 'status' => 'succeeded', 'amount' => 24900, 'currency' => 'pln', 'metadata' => ['order_code' => 'TR-SHOP-A']]]]);
wsm_stripe_webhook($pdo, $rawS, $sigS);
ok('commande de boutique : non réglée par payment_intent.succeeded', $pdo->query("SELECT payment_status FROM wsm_orders WHERE code = 'TR-SHOP-A'")->fetchColumn() !== 'oplacone');

// Statique : la page porte les réglages.
$page = (string) file_get_contents(dirname(__DIR__, 3) . '/trooper/pages/recharge.php');
ok('la page recharge règle la recharge automatique (formulaire, CSRF global, un seul bouton jaune)',
   str_contains($page, 'wsm_ai_solde_auto_regler') && substr_count($page, 'btn primaire') === 1);


// ---- 9b. Relecture finale : Checkout simple de secours, double paiement, paiement à la main bloqué, sans ligne de paiement, horloge ----
echo "\n-- 9b. relecture finale --\n";
$mails = [];
$transportAvant = wsm_stripe_transport();
$refuseCarte = true;
wsm_stripe_transport(function ($m, $p, $params, $acct, $idem) use ($transportAvant, &$refuseCarte, &$appels) {
    if ($refuseCarte && $m === 'POST' && $p === '/v1/checkout/sessions' && isset($params['payment_intent_data']['setup_future_usage'])) {
        $appels[] = ['m' => $m, 'p' => $p, 'params' => $params, 'acct' => $acct, 'idem' => $idem];
        return [400, ['error' => ['type' => 'invalid_request_error', 'code' => 'parameter_invalid_empty', 'message' => 'Invalid request: setup_future_usage not allowed here']]];
    }
    return $transportAvant($m, $p, $params, $acct, $idem);
});
// 4. Les paramètres « carte gardée » refusés par Stripe : la recharge à la main s'ouvre quand même, en Checkout simple.
$pdo->prepare("UPDATE wsm_ai_firmy SET stripe_customer = 'cus_auto1', stripe_pm = 'pm_auto1', stripe_compte = 'acct_1Sklep' WHERE id = ?")->execute([$idQ]);
$cmdF = wsm_ai_recharge_commande($pdo, $fQ(), $propQ, 80)[2];
$appels = [];
$rF = wsm_stripe_checkout($pdo, $cmdF, 'https://trooper.test/retour');
$postsCs = array_values(array_filter($appels, fn($a) => $a['m'] === 'POST' && $a['p'] === '/v1/checkout/sessions'));
$p2 = $postsCs[1]['params'] ?? [];
ok('Checkout refusé avec les paramètres carte gardée (400 invalid_request) : la session s\'ouvre quand même', $rF['status'] === 'oczekuje' && $rF['client_secret'] !== '' && count($postsCs) === 2, [$rF, count($postsCs)]);
ok('… le second essai est le Checkout simple : sans customer, customer_creation, setup_future_usage ; e-mail, montant et commission gardés',
   !isset($p2['customer']) && !isset($p2['customer_creation']) && !isset($p2['payment_intent_data']['setup_future_usage'])
   && ($p2['customer_email'] ?? '') === 'prop@auto.test' && $p2['line_items'][0]['price_data']['unit_amount'] === 8000 && isset($postsCs[0]['params']['customer']), [$p2]);
ok('… un événement de commande le dit, la ligne de paiement est « oczekuje »', $evts((int) $cmdF['id'], 'trooper_checkout_simple') === 1
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_payments WHERE order_id = " . (int) $cmdF['id'] . " AND status = 'oczekuje'")->fetchColumn() === 1);
$refuseCarte = false;

// 6. Deux sessions Checkout pour une même recharge (deux onglets), toutes deux payées : le second paiement ne reste pas muet.
$cmdD = wsm_ai_recharge_commande($pdo, $fQ(), $propQ, 60)[2];
wsm_stripe_checkout($pdo, $cmdD, 'https://trooper.test/retour'); $sid1 = $sessions[count($sessions) - 1]['id'];
wsm_stripe_checkout($pdo, $cmdD, 'https://trooper.test/retour'); $sid2 = $sessions[count($sessions) - 1]['id'];
$sess = fn(string $sid) => ['id' => $sid, 'client_reference_id' => $cmdD['code'], 'status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 6000, 'currency' => 'pln', 'payment_intent' => 'pi_' . $sid];
$sAv = wsm_ai_solde($pdo, $idQ);
$r1 = wsm_stripe_apply_session($pdo, $sess($sid1), 'acct_1Sklep', 'stripe');
$piCs = ['id' => 'pi_' . $sid1, 'status' => 'succeeded', 'amount' => 6000, 'currency' => 'pln', 'metadata' => ['order_code' => $cmdD['code']]];
wsm_stripe_apply_intent($pdo, $piCs, 'acct_1Sklep', 'stripe');          // le PaymentIntent de la même session : jamais un « double paiement »
wsm_stripe_apply_session($pdo, $sess($sid1), 'acct_1Sklep', 'stripe');    // rejeu du premier paiement
ok('premier paiement, son PaymentIntent et son rejeu : crédité une fois, aucun événement « double paiement »', $r1 === 'oplacone' && wsm_ai_solde($pdo, $idQ) === $sAv + 6000 && $evts((int) $cmdD['id'], 'trooper_double_paiement') === 0, [wsm_ai_solde($pdo, $idQ) - $sAv]);
$logsAvant = [];
$r2 = wsm_stripe_apply_session($pdo, $sess($sid2), 'acct_1Sklep', 'stripe');
wsm_stripe_apply_session($pdo, $sess($sid2), 'acct_1Sklep', 'stripe');
$ev2 = $pdo->query("SELECT detail FROM wsm_order_events WHERE order_id = " . (int) $cmdD['id'] . " AND event = 'trooper_double_paiement'")->fetchAll(PDO::FETCH_COLUMN);
ok('second paiement de la même recharge : événement « à rembourser » pour le personnel (une fois), aucun second crédit',
   $r2 === 'oplacone' && count($ev2) === 1 && str_contains($ev2[0], $sid2) && str_contains($ev2[0], 'REMBOURSER') && wsm_ai_solde($pdo, $idQ) === $sAv + 6000, [$ev2, wsm_ai_solde($pdo, $idQ) - $sAv]);

// 5. Une recharge automatique en cours ne se paie pas à la main : aucune session ne s'ouvre.
$piMode = 'processing'; $mails = [];
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_at = NULL, etat = 'abonne', mode_demo = 0 WHERE id = ?")->execute([$idQ]);
wsm_ai_solde_mouvement($pdo, $idQ, 'ajustement', 1000 - wsm_ai_solde($pdo, $idQ), 'test:m1', '', 'test');
$codeM1 = wsm_ai_solde_auto_verifier($pdo, $fQ());
$oM1 = $pdo->query("SELECT * FROM wsm_orders WHERE code = " . $pdo->quote((string) $codeM1))->fetch();
$appels = [];
$rM1 = wsm_stripe_checkout($pdo, $oM1, 'https://trooper.test/retour');
ok('prélèvement automatique en cours (processing) : wsm_stripe_checkout n\'ouvre rien',
   $rM1['status'] === 'en_cours' && $rM1['client_secret'] === '' && !array_filter($appels, fn($a) => $a['p'] === '/v1/checkout/sessions') && wsm_stripe_hors_session_en_cours($pdo, $oM1), $rM1);
ok('… une recharge à la main (session ouverte) n\'est pas concernée', !wsm_stripe_hors_session_en_cours($pdo, $cmdF) && !wsm_stripe_hors_session_en_cours($pdo, $cmdD));
$shopIdx = (string) file_get_contents(dirname(__DIR__, 3) . '/shop/index.php');
ok('… la page Zapłać, sa session et le bouton « Zapłać teraz » de la commande le refusent aussi', substr_count($shopIdx, 'wsm_stripe_hors_session_en_cours') === 3);
$trM1 = (string) $pdo->query("SELECT tr_id FROM wsm_payments WHERE order_id = " . (int) $oM1['id'])->fetchColumn();
$pis[$trM1] = ['id' => $trM1, 'status' => 'succeeded', 'amount' => (int) $oM1['total_gross'], 'currency' => 'pln', 'customer' => 'cus_auto1', 'payment_method' => 'pm_auto1', 'metadata' => ['order_code' => $codeM1, 'trooper_auto' => '1']];
wsm_ai_zegar($pdo, time() + 200);
ok('… réglé par l\'horloge : commande payée, la commande ne bloque plus rien', (string) $pdo->query("SELECT payment_status FROM wsm_orders WHERE id = " . (int) $oM1['id'])->fetchColumn() === 'oplacone'
   && !wsm_stripe_hors_session_en_cours($pdo, $oM1));
$piMode = 'succeeded';

// 8. Charge réussie mais ligne de paiement jamais écrite : l'événement trooper_hs_params suffit à la retrouver.
$oM6 = $cmdBrute('TR-M6-A', 'prop@auto.test', [['tr-recharge', 50, 5000]], ['source' => 'trooper-recharge-' . $idQ]);
wsm_order_event($pdo, $oM6, 'trooper_hs_params', json_encode(['t' => time() - 300, 'c' => 'cus_auto1', 'p' => 'pm_auto1', 'f' => 0]), 'system');
$oM6neg = $cmdBrute('TR-M6-B', 'prop@auto.test', [['tr-recharge', 50, 5000]], ['source' => 'trooper-recharge-' . $idQ, 'payment_status' => 'nieudane']);
wsm_order_event($pdo, $oM6neg, 'trooper_hs_params', json_encode(['t' => time() - 300, 'c' => 'cus_auto1', 'p' => 'pm_auto1', 'f' => 0]), 'system');
$recherche['TR-M6-A'] = ['id' => 'pi_m6', 'status' => 'succeeded', 'amount' => 5000, 'currency' => 'pln', 'customer' => 'cus_auto1', 'payment_method' => 'pm_auto1', 'metadata' => ['order_code' => 'TR-M6-A', 'trooper_auto' => '1']];
$sAv = wsm_ai_solde($pdo, $idQ); $av = $posts();
wsm_ai_zegar($pdo, time() + 60);
wsm_ai_zegar($pdo, time() + 120);
ok('sans ligne de paiement mais avec trooper_hs_params : l\'horloge retrouve la charge par la recherche, créditée une fois, aucun POST',
   wsm_ai_solde($pdo, $idQ) === $sAv + 5000 && $posts() === $av && (string) $pdo->query("SELECT payment_status FROM wsm_orders WHERE id = $oM6")->fetchColumn() === 'oplacone'
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_payments WHERE order_id = $oM6")->fetchColumn() === 1, [wsm_ai_solde($pdo, $idQ) - $sAv, $posts() - $av]);
ok('… une commande déjà « nieudane » n\'est pas reprise', (int) $pdo->query("SELECT COUNT(*) FROM wsm_payments WHERE order_id = $oM6neg")->fetchColumn() === 0);
unset($recherche['TR-M6-A']);

// 3. L'horloge applique elle-même le schéma du solde : une base d'avant, sans page ouverte depuis le déploiement.
$pdoVieux = new PDO('sqlite:' . getenv('WSM_SQLITE_PATH'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdoVieux->exec('ALTER TABLE wsm_ai_taches DROP COLUMN solde_reserve');
$colonne = fn() => (int) $pdoVieux->query("SELECT COUNT(*) FROM pragma_table_info('wsm_ai_taches') WHERE name = 'solde_reserve'")->fetchColumn();
$errZ = null; $zV = null;
try { $zV = wsm_ai_zegar($pdoVieux); } catch (Throwable $e) { $errZ = $e->getMessage(); }
ok('base d\'avant le solde : l\'horloge ajoute la colonne et ne lève rien, sans page ouverte', $errZ === null && is_array($zV) && $colonne() === 1, [$errZ, $colonne()]);
ok('… statique : l\'horloge appelle wsm_ai_pret avant les étapes du solde', (function () {
    $src = (string) file_get_contents(dirname(__DIR__) . '/agenci.php');
    $a = strpos($src, 'function wsm_ai_zegar'); $b = strpos($src, 'wsm_ai_pret($pdo)', $a); $c = strpos($src, '4b. Tâches', $a);
    return $a !== false && $b !== false && $c !== false && $b < $c;
})());
wsm_stripe_transport($transportAvant);

// ---- 10. Le solde dans « Consommation », les alertes, la console ------------------------------
echo "\n-- 10. carte Solde, bandeau, alertes, console --\n";
require_once dirname(__DIR__, 3) . '/trooper/lib.php';
$mails = [];
wsm_mail_transport(function (array $m) use (&$mails) { $mails[] = $m; return [true, '']; });
$ctxDe = fn(array $f, array $m) => ['firma' => $f, 'membre' => $m, 'support' => null, 'email' => (string) $m['email'], 'firmy' => [$f]];
$rendre = function (array $ctx, string $lang = 'fr') use ($pdo) { return wsm_ai_dans_langue($lang, fn() => tr_solde_carte($ctx, $pdo)); };

// Le taux de la boutique (NBP) : 4,20 PLN pour 1 EUR.
$pdo->prepare("INSERT INTO wsm_settings (cle, val) VALUES ('kurs.eur', ?) ON CONFLICT(cle) DO UPDATE SET val = excluded.val")
    ->execute([json_encode(['mid' => 4.2, 'data' => date('Y-m-d'), 'pobrano' => time()])]);
$idS = wsm_ai_firma_creer($pdo, 'Solde SA', 'prop@solde10.test', 'abonne', 'Paul Prop');
$fS = fn() => wsm_ai_firma($pdo, $idS);
$propS = wsm_ai_membre($pdo, $idS, 'prop@solde10.test');
wsm_ai_membre_enregistrer($pdo, $fS(), $propS, 'collab@solde10.test', 'Colette', 'collaborateur', [], false);
$collS = wsm_ai_membre($pdo, $idS, 'collab@solde10.test');
wsm_ai_solde_mouvement($pdo, $idS, 'recharge', 20000, 'stripe:s10_1', 'Recharge 200 zł', 'stripe');
wsm_ai_solde_mouvement($pdo, $idS, 'debit', -1234, 'tache:42', 'Tâche #42', 'systeme');
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_seuil = 90, solde_auto_montant = 200 WHERE id = ?")->execute([$idS]);
$h = $rendre($ctxDe($fS(), $propS));
ok('carte : le solde en zł (187,66 zł) et en euros au taux de la boutique (≈ 45 €)', str_contains($h, '187,66 zł') && str_contains($h, '≈ 45 €'), $h);
ok('carte : le prix d\'un crédit au-delà (0,128 zł, TVA comprise)', str_contains($h, '0,128'));
ok('carte : le seuil (celui de la recharge automatique) et l\'état de la recharge automatique', str_contains($h, '90 zł') && str_contains($h, '200 zł') && str_contains($h, 'activée'));
ok('carte : un mouvement a son libellé (Tâche n°42, Recharge)', str_contains($h, 'Tâche n°42') && str_contains($h, '+200,00 zł') && str_contains($h, '-12,34 zł'));
ok('carte : une seule action jaune, « Recharger », pour le propriétaire', substr_count($h, 'btn primaire') === 1 && str_contains($h, 'p=recharge'), substr_count($h, 'btn primaire'));
// Le vrai chemin d'un collaborateur : la PAGE Consommation, rendue comme index.php la sert.
$pageConso = function (array $ctx) use ($pdo): string {
    $TR = dirname(__DIR__, 3) . '/trooper';
    ob_start();
    (function () use ($ctx, $pdo, $TR) { require $TR . '/pages/conso.php'; })();
    return (string) ob_get_clean();
};
$hc = $pageConso($ctxDe($fS(), $collS));
ok('collaborateur : la page Consommation s\'ouvre et montre le solde (187,66 zł)', str_contains($hc, '187,66 zł') && !str_contains($hc, 'Accès insuffisant'));
ok('collaborateur : ni « Recharger », ni « Régler », ni lien vers les recharges ou les plafonds, ni bouton jaune',
   !str_contains($hc, 'p=recharge') && !str_contains($hc, 'p=poste') && !str_contains($hc, 'p=entreprise') && !str_contains($hc, 'btn primaire') && !str_contains($hc, '>Régler<') && !str_contains($hc, '>Recharger<'));
ok('collaborateur : pas de cartes d\'agents ni d\'historique', !str_contains($hc, 'grille-postes') && !str_contains($hc, 'Six derniers mois'));
ok('collaborateur : une entrée « Consommation » dans son menu', str_contains($hc, 'p=conso'));
$ha = $pageConso($ctxDe($fS(), $propS));
ok('administrateur : la page garde « Recharger » (un seul bouton jaune) et les agents', substr_count($ha, 'btn primaire') === 1 && str_contains($ha, 'p=recharge'));
$ph = (string) file_get_contents(dirname(__DIR__, 3) . '/trooper/pages/recharge.php');
ok('recharge.php reste réservée aux administrateurs côté serveur', str_contains($ph, "tr_exiger(\$ctx, 'admin')"));
$hc = $rendre($ctxDe($fS(), $collS));
ok('collaborateur : la carte seule, sans bouton ni lien de recharge', str_contains($hc, '187,66 zł') && !str_contains($hc, 'btn') && !str_contains($hc, 'p=recharge'));
// Sans cours connu (autre connexion : le cours est gardé en mémoire par connexion), jamais d'euro inventé.
$pdo->exec("DELETE FROM wsm_settings WHERE cle = 'kurs.eur'");
$pdoNeuf = new PDO('sqlite:' . getenv('WSM_SQLITE_PATH'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
ok('sans cours de la boutique : pas d\'euro inventé', !str_contains(wsm_ai_dans_langue('fr', fn() => tr_solde_carte($ctxDe($fS(), $propS), $pdoNeuf)), '€'));
$pdo->prepare("INSERT INTO wsm_settings (cle, val) VALUES ('kurs.eur', ?)")->execute([json_encode(['mid' => 4.2, 'data' => date('Y-m-d'), 'pobrano' => time()])]);
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 0 WHERE id = ?")->execute([$idS]);
$h0 = $rendre($ctxDe($fS(), $propS));
ok('recharge automatique éteinte : seuil de 50 zł et « désactivée »', str_contains($h0, '50 zł') && str_contains($h0, 'désactivée'));
for ($i = 1; $i <= 25; $i++) wsm_ai_solde_mouvement($pdo, $idS, 'recharge', 100, "stripe:bulk$i", '', 'stripe');
ok('au plus 20 mouvements', substr_count($rendre($ctxDe($fS(), $propS)), 'class="mvt"') === 20);
$pdo->exec("DELETE FROM wsm_ai_solde WHERE ref LIKE 'stripe:bulk%'");
foreach (['pl', 'en', 'nl'] as $lg) {
    $x = $rendre($ctxDe($fS(), $propS), $lg);
    ok("carte en $lg : traduite, sans « — »", !str_contains($x, 'Recharger') && !str_contains($x, 'Au-delà') && !str_contains($x, "\u{2014}") && str_contains($x, '187,66'), $lg);
}
$a1 = wsm_ai_dans_langue('en', fn() => tr_solde_bandeau($ctxDe($fS(), $propS), $pdo));
ok('solde au-dessus du seuil : pas de bandeau', $a1 === '');

// Alerte : sous le seuil (50 zł sans recharge automatique), un e-mail et un bandeau, pas un second.
$idL = wsm_ai_firma_creer($pdo, 'Alerte SA', 'prop@alerte.test', 'abonne', 'Alice');
$fL = fn() => wsm_ai_firma($pdo, $idL);
$propL = wsm_ai_membre($pdo, $idL, 'prop@alerte.test');
wsm_ai_membre_enregistrer($pdo, $fL(), $propL, 'collab@alerte.test', 'Colin', 'collaborateur', [], false);
$collL = wsm_ai_membre($pdo, $idL, 'collab@alerte.test');
$mails = [];
wsm_ai_solde_alerte($pdo, $fL());
ok('jamais rechargée : aucune alerte', count($mails) === 0 && !wsm_ai_solde_bas($pdo, $fL()));
wsm_ai_solde_mouvement($pdo, $idL, 'recharge', 6000, 'stripe:al1', '', 'stripe');
wsm_ai_solde_alerte($pdo, $fL());
ok('60 zł (au-dessus de 50) : aucune alerte', count($mails) === 0);
wsm_ai_solde_mouvement($pdo, $idL, 'debit', -1500, 'tache:901', '', 'systeme');   // 45 zł
wsm_ai_solde_alerte($pdo, $fL());
ok('45 zł : un e-mail au propriétaire', count($mails) === 1 && $mails[0]['to'] === 'prop@alerte.test' && str_contains($mails[0]['body'], '45,00'), count($mails));
ok('… et solde_alerte_at est posé', (string) $fL()['solde_alerte_at'] !== '');
ok('le bandeau est là pour l\'administrateur, avec un lien « Recharger »', str_contains(tr_solde_bandeau($ctxDe($fL(), $propL), $pdo), 'p=recharge'));
$bc = tr_solde_bandeau($ctxDe($fL(), $collL), $pdo);
ok('… et pour le collaborateur, sans lien', str_contains($bc, '45,00 zł') && !str_contains($bc, '<a '), $bc);
wsm_ai_solde_alerte($pdo, $fL()); wsm_ai_solde_alerte($pdo, $fL());
wsm_ai_solde_mouvement($pdo, $idL, 'debit', -100, 'tache:902', '', 'systeme');
wsm_ai_solde_alerte($pdo, $fL());
ok('pas de second e-mail tant que le solde n\'est pas remonté', count($mails) === 1, count($mails));
wsm_ai_solde_mouvement($pdo, $idL, 'recharge', 10000, 'stripe:al2', '', 'stripe');   // 135 zł
wsm_ai_solde_alerte($pdo, $fL());
ok('solde remonté : l\'alerte est remise à zéro, pas d\'e-mail', (string) ($fL()['solde_alerte_at'] ?? '') === '' && count($mails) === 1);
ok('… et le bandeau disparaît', tr_solde_bandeau($ctxDe($fL(), $propL), $pdo) === '');
wsm_ai_solde_mouvement($pdo, $idL, 'debit', -9500, 'tache:903', '', 'systeme');   // 49 zł
wsm_ai_solde_alerte($pdo, $fL());
ok("repassé sous le seuil : un nouvel e-mail", count($mails) === 2 && str_contains($mails[1]["body"], "49,00"), count($mails));
// Seuil de la recharge automatique.
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_seuil = 40, solde_auto_montant = 100, solde_alerte_at = NULL WHERE id = ?")->execute([$idL]);
$mails = [];
wsm_ai_solde_alerte($pdo, $fL());
ok('seuil de la recharge automatique (40 zł) : 45 zł ne sonne pas', count($mails) === 0 && !wsm_ai_solde_bas($pdo, $fL()));
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto_seuil = 60 WHERE id = ?")->execute([$idL]);
wsm_ai_solde_alerte($pdo, $fL());
ok('seuil de la recharge automatique (60 zł) : 45 zł sonne', count($mails) === 1);
// L'horloge fait le même travail (rattrape un solde corrigé, remet à zéro).
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 0 WHERE id = ?")->execute([$idL]);
wsm_ai_solde_mouvement($pdo, $idL, 'recharge', 20000, 'stripe:al3', '', 'stripe');
$zz = wsm_ai_zegar($pdo);
ok('l\'horloge remet l\'alerte à zéro quand le solde est remonté', (string) ($fL()['solde_alerte_at'] ?? '') === '', [$zz, $fL()['solde_alerte_at'], wsm_ai_solde($pdo, $idL), $fL()['etat']]);
$idEs = wsm_ai_firma_creer($pdo, 'Essai Alerte', 'prop@essal.test', 'essai');
wsm_ai_solde_mouvement($pdo, $idEs, 'recharge', 100, 'stripe:es1', '', 'stripe');
$mails = [];
wsm_ai_solde_alerte($pdo, wsm_ai_firma($pdo, $idEs));
ok('entreprise en essai : jamais d\'alerte de solde', count($mails) === 0);

// Alertes de crédits à 80 % : l'e-mail dit ce qui se passe au-delà.
wsm_config_overlay(['anthropic_api_key' => 'sk-ant-test-0000']);
$mails = [];
[$fa, $pa] = $monter('abonne', 0, 10000, 80);
wsm_ai_alertes_budget($pdo, $fa, wsm_ai_poste($pdo, (int) $fa['id'], (int) $pa['id']));
ok('80 % avec du solde : « le solde paie la suite »', count($mails) >= 1 && str_contains($mails[0]['body'], 'le solde de l\'entreprise (100,00 zł) paie la suite'), $mails[0]['body'] ?? null);
$mails = [];
[$fb, $pb] = $monter('abonne', 0, 0, 80);
wsm_ai_alertes_budget($pdo, $fb, wsm_ai_poste($pdo, (int) $fb['id'], (int) $pb['id']));
ok('80 % sans solde : « il faut recharger le solde »', count($mails) >= 1 && str_contains($mails[0]['body'], 'il faut recharger le solde pour continuer'), $mails[0]['body'] ?? null);
$mails = [];
[$fc2, $pc2] = $monter('abonne', 100, 10000, 80);
wsm_ai_alertes_budget($pdo, $fc2, wsm_ai_poste($pdo, (int) $fc2['id'], (int) $pc2['id']));
ok('poste plafonné par le client : rien sur le solde', count($mails) >= 1 && !str_contains($mails[0]['body'], 'solde'), $mails[0]['body'] ?? null);
$mails = [];
[$fd, $pd] = $monter('abonne', 0, 10000, 100);
wsm_ai_alertes_budget($pdo, $fd, wsm_ai_poste($pdo, (int) $fd['id'], (int) $pd['id']));
ok('100 % avec du solde : les tâches ne sont pas dites bloquées', count($mails) >= 1 && !str_contains($mails[0]['body'], 'bloquées') && str_contains($mails[0]['body'], 'paie la suite'), $mails[0]['body'] ?? null);

// Le plafond de l'entreprise n'invite pas à recharger ; le solde manquant, si.
[$fp, $pp, $mp] = $monter('abonne', 0, 0, 98);
$pdo->prepare("UPDATE wsm_ai_firmy SET budget_global = 99 WHERE id = ?")->execute([(int) $fp['id']]);
[$oP, $msgP] = wsm_ai_tache_creer($pdo, wsm_ai_firma($pdo, (int) $fp['id']), $pp, $mp, 'repondre', 'Plafond et solde vide');
ok('plafond d\'entreprise atteint ET solde vide : message du plafond, sans « Recharger »', $oP === false && str_contains($msgP, 'plafond mensuel') && !str_contains($msgP, 'Recharger'), $msgP);
[$fq, $pq, $mq] = $monter('abonne', 0, 0, 100);
[$oQ, $msgQ] = wsm_ai_tache_creer($pdo, $fq, $pq, $mq, 'repondre', 'Solde vide, pas de plafond');
ok('c\'est le solde qui manque : « Recharger »', $oQ === false && str_contains($msgQ, 'Recharger'), $msgQ);
wsm_config_overlay(['anthropic_api_key' => '']);

// Console : ajustement.
$mails = [];
$idK = wsm_ai_firma_creer($pdo, 'Console SA', 'prop@console.test', 'abonne', 'Karol');
$adminK = ['role' => WSM_ROLE_ADMIN, 'email' => 'staff@console.test', 'nom' => 'Staff'];
$lectK = ['role' => 'Podgląd', 'email' => 'lecteur@console.test', 'nom' => 'Lecteur'];
[$o1, $m1] = wsm_ai_solde_ajuster_console($pdo, $idK, 5000, '', 'staff@console.test', $adminK);
ok('ajustement sans motif refusé (en polonais)', $o1 === false && str_contains($m1, 'powód') && wsm_ai_solde($pdo, $idK) === 0, $m1);
[$o2, $m2] = wsm_ai_solde_ajuster_console($pdo, $idK, 5000, 'Geste commercial', 'staff@console.test', $adminK);
$lg = $pdo->query("SELECT * FROM wsm_ai_solde WHERE firma_id = $idK")->fetchAll();
ok('avec motif : ligne ajustement signée du compte console', $o2 === true && count($lg) === 1 && $lg[0]['type'] === 'ajustement' && (int) $lg[0]['montant'] === 5000
   && $lg[0]['created_by'] === 'staff@console.test' && $lg[0]['libelle'] === 'Geste commercial', [$o2, $m2, $lg]);
ok('… journalisé', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = $idK AND action = 'solde_ajuste' AND acteur = 'staff@console.test'")->fetchColumn() === 1);
[$o3] = wsm_ai_solde_ajuster_console($pdo, $idK, 5000, 'Geste commercial', 'staff@console.test', $adminK);
ok('deux ajustements identiques : deux lignes (référence unique par ajustement)', $o3 === true && wsm_ai_solde($pdo, $idK) === 10000);
[$o4, $m4] = wsm_ai_solde_ajuster_console($pdo, $idK, -10001, 'Trop', 'staff@console.test', $adminK);
ok('retrait au-delà du solde : refusé, jamais négatif', $o4 === false && wsm_ai_solde($pdo, $idK) === 10000, $m4);
[$o5] = wsm_ai_solde_ajuster_console($pdo, $idK, -10000, 'Correction', 'staff@console.test', $adminK);
ok('retrait exact du solde : accepté, solde 0', $o5 === true && wsm_ai_solde($pdo, $idK) === 0);
wsm_ai_solde_mouvement($pdo, $idK, 'recharge', 3000, 'stripe:k1', '', 'stripe');
$posteK = wsm_ai_poste_assurer($pdo, $idK, 'assistant-commercial', 'abonnement', 100);
$pdo->prepare("INSERT INTO wsm_ai_taches (firma_id, poste_id, statut, solde_reserve) VALUES (?,?,?,?)")->execute([$idK, $posteK ?: 1, 'en_cours', 2000]);
[$o6, $m6] = wsm_ai_solde_ajuster_console($pdo, $idK, -2000, 'Tâche en cours', 'staff@console.test', $adminK);
ok('le disponible compte : une tâche a réservé 20 zł, retirer 20 zł sur 30 est refusé', $o6 === false && wsm_ai_solde($pdo, $idK) === 3000, $m6);
$pdo->exec("DELETE FROM wsm_ai_taches WHERE firma_id = $idK");
[$o7] = wsm_ai_solde_ajuster_console($pdo, $idK, 100, 'Sans droit', 'lecteur@console.test', $lectK);
ok('compte console sans droit d\'écriture : refusé', $o7 === false && wsm_ai_solde($pdo, $idK) === 3000);
[$o8] = wsm_ai_solde_ajuster_console($pdo, 999999, 100, 'Inconnue', 'staff@console.test', $adminK);
ok('entreprise inconnue : refusée', $o8 === false);
[$o9] = wsm_ai_solde_ajuster_console($pdo, $idK, 0, 'Zéro', 'staff@console.test', $adminK);
ok('montant nul refusé', $o9 === false);

// Console : rejouer un crédit.
$oPay = $cmdBrute('TR-REJ-1', 'prop@console.test', [['tr-recharge', 70, 7000]], ['source' => 'trooper-recharge-' . $idK, 'payment_status' => 'oplacone']);
$oAutre = $cmdBrute('TR-REJ-2', 'prop@alerte.test', [['tr-recharge', 40, 4000]], ['source' => 'trooper-recharge-' . $idL, 'payment_status' => 'oplacone']);
$oNonPaye = $cmdBrute('TR-REJ-3', 'prop@console.test', [['tr-recharge', 30, 3000]], ['source' => 'trooper-recharge-' . $idK]);
$liste = array_map(fn($o) => (int) $o['id'], wsm_ai_recharges_a_rejouer($pdo, $idK));
ok('la liste ne montre que les recharges payées sans ligne, de CETTE entreprise', $liste === [$oPay], $liste);
[$r0] = wsm_ai_recharge_rejouer_console($pdo, $idK, $oAutre, 'staff@console.test', $adminK);
ok('rejouer la commande d\'une autre entreprise : refusé', $r0 === false);
[$r1] = wsm_ai_recharge_rejouer_console($pdo, $idK, $oPay, 'lecteur@console.test', $lectK);
ok('rejouer sans droit : refusé, rien crédité', $r1 === false && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_solde WHERE ref = 'commande:$oPay'")->fetchColumn() === 0);
$avantK = wsm_ai_solde($pdo, $idK);
[$r2, $mr2] = wsm_ai_recharge_rejouer_console($pdo, $idK, $oPay, 'staff@console.test', $adminK);
ok('rejouer : crédité (7000), journalisé', $r2 === true && wsm_ai_solde($pdo, $idK) === $avantK + 7000
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = $idK AND action = 'recharge_rejouee'")->fetchColumn() === 1, [$r2, $mr2]);
[$r3] = wsm_ai_recharge_rejouer_console($pdo, $idK, $oPay, 'staff@console.test', $adminK);
ok('rejouer deux fois : refusé, jamais crédité deux fois', $r3 === false && wsm_ai_solde($pdo, $idK) === $avantK + 7000 && wsm_ai_recharges_a_rejouer($pdo, $idK) === []);

// Le nonce du formulaire : la même soumission deux fois n'est comptée qu'une fois.
$nonce = bin2hex(random_bytes(8));
$av = wsm_ai_solde($pdo, $idK);
[$n1] = wsm_ai_solde_ajuster_console($pdo, $idK, 1000, 'Nonce', 'staff@console.test', $adminK, $nonce);
[$n2, $mn2] = wsm_ai_solde_ajuster_console($pdo, $idK, 1000, 'Nonce', 'staff@console.test', $adminK, $nonce);
ok('même nonce deux fois : une seule ligne, message « już zaksięgowano »', $n1 === true && $n2 === false && str_contains($mn2, 'już zaksięgowano') && wsm_ai_solde($pdo, $idK) === $av + 1000, $mn2);
[$n3] = wsm_ai_solde_ajuster_console($pdo, $idK, 1000, 'Nonce', 'staff@console.test', $adminK, 'zz');
ok('nonce mal formé refusé', $n3 === false);
$fmSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/firmy.php');
ok('console : nonce dans le formulaire et redirection après le POST', str_contains($fmSrc, 'name="nonce"') && str_contains($fmSrc, "firmy_flash") && str_contains($fmSrc, '303'));

// Les recharges à rejouer : 300 recharges plus récentes, créditées, d'autres entreprises ne cachent pas une plus ancienne.
$idOld = wsm_ai_firma_creer($pdo, 'Ancienne SA', 'prop@ancienne.test', 'abonne', 'Ola');
$oVieux = $cmdBrute('TR-VIEUX', 'prop@ancienne.test', [['tr-recharge', 20, 2000]], ['source' => 'trooper-recharge-' . $idOld, 'payment_status' => 'oplacone']);
$pdo->beginTransaction();
for ($i = 0; $i < 300; $i++) {
    $oo = $cmdBrute("TR-BULK-$i", 'prop@console.test', [['tr-recharge', 10, 1000]], ['source' => 'trooper-recharge-' . $idK, 'payment_status' => 'oplacone']);
    wsm_ai_solde_mouvement($pdo, $idK, 'recharge', 1000, "commande:$oo", '', 'stripe');
}
$pdo->commit();
$lv = array_map(fn($o) => (int) $o['id'], wsm_ai_recharges_a_rejouer($pdo, $idOld));
ok('300 recharges créditées plus récentes ailleurs : la plus ancienne non créditée est listée', $lv === [$oVieux], $lv);
ok('… et la liste de l\'autre entreprise reste vide', wsm_ai_recharges_a_rejouer($pdo, $idK) === []);
$oMixte = $cmdBrute('TR-MIXTE2', 'prop@ancienne.test', [['tr-recharge', 10, 1000], ['tr-agent-commercial', 1, 24900]], ['source' => 'trooper-recharge-' . $idOld, 'payment_status' => 'oplacone']);
ok('une commande mixte (jamais créditée par conception) n\'est pas proposée', !in_array($oMixte, array_map(fn($o) => (int) $o['id'], wsm_ai_recharges_a_rejouer($pdo, $idOld)), true));

// Statique : console, page, README, garde-fous.
$rac = dirname(__DIR__, 4);
$fm = (string) file_get_contents("$rac/generique/backoffice/firmy.php");
ok('console : formulaires de correction et de réécriture, CSRF, droit d\'écriture', str_contains($fm, 'koryguj') && str_contains($fm, 'zaksieguj')
   && str_contains($fm, 'wsm_ai_solde_ajuster_console') && str_contains($fm, 'wsm_ai_recharge_rejouer_console') && substr_count($fm, 'console_csrf_field()') >= 9);
$cs = (string) file_get_contents("$rac/generique/trooper/pages/conso.php");
ok('conso : la carte Solde est en tête, aucun bouton jaune propre à la page', str_contains($cs, 'tr_solde_carte') && substr_count($cs, 'primaire') === 0);
$rd = (string) file_get_contents("$rac/generique/trooper/README.md");
ok('README : solde, prix d\'un crédit, recharge manuelle et automatique, grand livre, « opłacone », webhook, test Stripe à faire',
   preg_match('/solde/i', $rd) && str_contains($rd, 'marge') && str_contains($rd, 'opłacone') && str_contains($rd, 'payment_intent.payment_failed')
   && str_contains($rd, 'checkout.session.*') && str_contains($rd, 'grand livre') && str_contains($rd, 'mode test'));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
