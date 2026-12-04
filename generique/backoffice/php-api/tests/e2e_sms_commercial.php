<?php
// ============================================================================
//  e2e_sms_commercial.php, les contacts SMS du commercial (Trooper) : accord, désinscription.
//  Base SQLite temporaire. Usage : php tests/e2e_sms_commercial.php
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

echo "webshop, end-to-end contacts SMS du commercial (Trooper)\n\n";

$idFr = wsm_ai_firma_creer($pdo, 'Franchiseur Test', 'fr@atelier.test', 'essai');
$idA = wsm_ai_firma_creer($pdo, 'Franchisé A', 'a@atelier.test', 'essai');
$idB = wsm_ai_firma_creer($pdo, 'Franchisé B', 'b@atelier.test', 'essai');
$marqueId = wsm_ai_marque_creer($pdo, 'L\'Atelier test', $idFr, 'client');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id IN (?,?,?)")->execute([$marqueId, $idFr, $idA, $idB]);
$fr = wsm_ai_firma($pdo, $idFr); $fA = wsm_ai_firma($pdo, $idA); $fB = wsm_ai_firma($pdo, $idB);
$mFr = wsm_ai_membre($pdo, $idFr, 'fr@atelier.test');
$mA = wsm_ai_membre($pdo, $idA, 'a@atelier.test');
$mB = wsm_ai_membre($pdo, $idB, 'b@atelier.test');
wsm_ai_membre_enregistrer($pdo, $fA, $mA, 'collab@atelier.test', 'Collab', 'collaborateur', [], false);
$collabA = wsm_ai_membre($pdo, $idA, 'collab@atelier.test');
[, , $lille] = wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Lille', 'firma_id' => $idA]);
[, , $lyon] = wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Lyon', 'firma_id' => $idB]);
$posteCom = wsm_ai_poste_assurer($pdo, $idA, 'commercial', 'abonnement', 100);

$cnt = fn(int $f) => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_contacts WHERE firma_id = $f")->fetchColumn();
$base = ['nom' => 'Jan Kowalski', 'telephone' => '+48 601 234 567', 'langue' => 'pl', 'magasin_id' => 0, 'source' => 'formulaire', 'accord' => true, 'langue_interface' => 'fr'];

echo "-- 1. schéma --\n";
ok('table', wsm_table_exists($pdo, 'wsm_ai_sms_contacts'));
ok('colonne sms_nadawca', in_array('sms_nadawca', wsm_table_columns($pdo, 'wsm_ai_firmy'), true));
ok('colonne params_json', in_array('params_json', wsm_table_columns($pdo, 'wsm_ai_taches'), true));
ok('pas de table des envois (tâche 3)', !wsm_table_exists($pdo, 'wsm_ai_sms_envois'));

echo "\n-- 2. ajout --\n";
[$o, $msg, $id1] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, $base);
ok('un admin ajoute', $o === true && $id1 > 0, [$o, $msg, $id1]);
$c = wsm_ai_smsc_contact($pdo, $idA, $id1);
ok('numéro E.164', $c && $c['telephone'] === '+48601234567', $c);
ok('accord posé', $c && !empty($c['accord_at']) && $c['accord_par'] === 'a@atelier.test');
ok('stop_code de 10 caractères', $c && preg_match('/^[A-Za-z0-9]{10}$/', $c['stop_code']) === 1);
ok('envoyable', wsm_ai_smsc_envoyable($c));
ok('la liste porte magasin_nom', count(wsm_ai_smsc_contacts($pdo, $idA)) === 1 && array_key_exists('magasin_nom', wsm_ai_smsc_contacts($pdo, $idA)[0]));

echo "\n-- 3. refus --\n";
[$o] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, ['telephone' => '+48 602 000 111', 'nom' => 'X'] + ['accord' => false] + $base);
ok('sans accord', $o === false && $cnt($idA) === 1);
[$o] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, ['telephone' => '06 12 34 56 78'] + $base);
ok('numéro français sans indicatif', $o === false && $cnt($idA) === 1);
[$o] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, ['telephone' => '+1 202 555 0100'] + $base);
ok('pays hors liste', $o === false && $cnt($idA) === 1);
[$o] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, ['telephone' => '+48 602 000 111', 'magasin_id' => (int) $lyon] + $base);
ok('magasin d\'une autre entreprise', $o === false && $cnt($idA) === 1);
[$o] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, ['telephone' => '+48 602 000 111', 'nom' => ''] + $base);
ok('nom vide', $o === false);
[$o] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, ['telephone' => '+48 602 000 111', 'nom' => str_repeat('a', 81)] + $base);
ok('nom trop long', $o === false);
[$o] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, ['telephone' => '+48 602 000 111', 'source' => 'inconnue'] + $base);
ok('source hors liste', $o === false);
[$o] = wsm_ai_smsc_enregistrer($pdo, $fA, $collabA, ['telephone' => '+48 602 000 111'] + $base);
ok('collaborateur sans accès au commercial', $o === false && $cnt($idA) === 1);
[$o, , $idMag] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, ['telephone' => '+48 602 000 112', 'magasin_id' => (int) $lille] + $base);
ok('magasin de l\'entreprise accepté', $o === true && (int) wsm_ai_smsc_contact($pdo, $idA, $idMag)['magasin_id'] === (int) $lille);
[$o, , $idPl] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, ['telephone' => '+48 602 000 113', 'langue' => ''] + $base);
ok('langue vide : celle de l\'entreprise', $o === true && wsm_ai_smsc_contact($pdo, $idA, $idPl)['langue'] === 'fr');

echo "\n-- 4. accès --\n";
$pdo->prepare("UPDATE wsm_ai_membres SET postes = ? WHERE id = ?")->execute([(string) $posteCom, (int) $collabA['id']]);
$collabA = wsm_ai_membre($pdo, $idA, 'collab@atelier.test');
ok('wsm_ai_smsc_peut : collaborateur du commercial', wsm_ai_smsc_peut($pdo, $fA, $collabA) && wsm_ai_smsc_peut($pdo, $fA, $mA));
[$o, , $idCo] = wsm_ai_smsc_enregistrer($pdo, $fA, $collabA, ['telephone' => '+48 602 000 114'] + $base);
ok('il ajoute', $o === true && wsm_ai_smsc_contact($pdo, $idA, $idCo)['accord_par'] === 'collab@atelier.test', $o);
[$o] = wsm_ai_smsc_effacer($pdo, $fA, $collabA, $idCo);
ok('mais n\'efface pas', $o === false && wsm_ai_smsc_contact($pdo, $idA, $idCo) !== null);
[$o] = wsm_ai_smsc_effacer($pdo, $fA, $mA, $idCo);
ok('l\'admin efface', $o === true && wsm_ai_smsc_contact($pdo, $idA, $idCo) === null);

echo "\n-- 5. même numéro actif : mise à jour --\n";
$avant = wsm_ai_smsc_contact($pdo, $idA, $id1);
[$o, , $idMaj] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, ['nom' => 'Jan K.', 'telephone' => '0048601234567', 'source' => 'magasin'] + $base);
$c = wsm_ai_smsc_contact($pdo, $idA, $id1);
ok('même ligne mise à jour', $o === true && $idMaj === $id1 && $c['nom'] === 'Jan K.' && $c['source'] === 'magasin' && $cnt($idA) === 3, [$idMaj, $c]);
ok('stop_code inchangé', $c['stop_code'] === $avant['stop_code']);

echo "\n-- 6. désinscription par lien --\n";
$code = $c['stop_code'];
ok('code inconnu : null', wsm_ai_smsc_stop($pdo, 'AAAAAAAAAA') === null);
ok('mauvais format : null', wsm_ai_smsc_stop($pdo, 'abc') === null && wsm_ai_smsc_stop($pdo, "x'; --") === null && wsm_ai_smsc_stop($pdo, '') === null && wsm_ai_smsc_par_code($pdo, 'abc') === null);
$p = wsm_ai_smsc_par_code($pdo, $code);
ok('par_code : firma_nom', $p && $p['firma_nom'] === 'Franchisé A', $p);
$s = wsm_ai_smsc_stop($pdo, $code);
ok('stop désinscrit par le lien', $s && !empty($s['desinscrit_at']) && $s['desinscrit_par'] === 'lien' && !wsm_ai_smsc_envoyable($s), $s);
$t1 = wsm_ai_smsc_contact($pdo, $idA, $id1)['desinscrit_at'];
$pdo->prepare("UPDATE wsm_ai_sms_contacts SET desinscrit_at = '2000-01-01 00:00:00' WHERE id = ?")->execute([$id1]);
$s2 = wsm_ai_smsc_stop($pdo, $code);
ok('second appel : rien ne change', $s2 && $s2['desinscrit_at'] === '2000-01-01 00:00:00' && $s2['desinscrit_par'] === 'lien');
$nj = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE action = 'sms_contact_desinscrit'")->fetchColumn();
ok('un seul journal de désinscription', $nj === 1, $nj);

echo "\n-- 7. réinscription --\n";
[$o, $msg] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, $base);
ok('refus sans reinscrire', $o === false && str_contains($msg, 'Nouvel accord explicite'), $msg);
ok('toujours désinscrit', !wsm_ai_smsc_envoyable(wsm_ai_smsc_contact($pdo, $idA, $id1)));
$pdo->prepare("UPDATE wsm_ai_sms_contacts SET accord_at = '2000-01-01 00:00:00' WHERE id = ?")->execute([$id1]);
[$o, , $idRe] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, ['reinscrire' => true] + $base);
$c = wsm_ai_smsc_contact($pdo, $idA, $id1);
ok('avec reinscrire : actif, nouvel accord', $o === true && $idRe === $id1 && $c['desinscrit_at'] === null && $c['accord_at'] > '2000-01-01 00:00:00' && wsm_ai_smsc_envoyable($c), $c);
[$o] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, ['reinscrire' => true, 'accord' => false] + $base);
ok('reinscrire sans accord : refus', $o === false);
[$o] = wsm_ai_smsc_desinscrire($pdo, $fA, $mA, $id1);
$c = wsm_ai_smsc_contact($pdo, $idA, $id1);
ok('désinscription par un membre', $o === true && $c['desinscrit_par'] === 'a@atelier.test' && !empty($c['desinscrit_at']));
[$o] = wsm_ai_smsc_desinscrire($pdo, $fB, $mB, $id1);
ok('pas celle d\'une autre entreprise', $o === false);

echo "\n-- 8. isolement --\n";
ok('B ne lit pas le contact de A', wsm_ai_smsc_contact($pdo, $idB, $id1) === null && wsm_ai_smsc_contacts($pdo, $idB) === []);
[$o, , $idB1] = wsm_ai_smsc_enregistrer($pdo, $fB, $mB, $base);
ok('le même numéro existe dans A et dans B', $o === true && $idB1 !== $id1 && wsm_ai_smsc_contact($pdo, $idB, $idB1)['telephone'] === '+48601234567', $o);
ok('codes distincts', wsm_ai_smsc_contact($pdo, $idB, $idB1)['stop_code'] !== $code);
[$o] = wsm_ai_smsc_effacer($pdo, $fB, $mB, $id1);
ok('B n\'efface pas le contact de A', $o === false && wsm_ai_smsc_contact($pdo, $idA, $id1) !== null);

echo "\n-- 9. journal, export, purge --\n";
$j = $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE detail LIKE '%601234567%' OR detail LIKE '%601 234 567%'")->fetchColumn();
ok('aucun numéro en clair dans le journal', (int) $j === 0, $j);
ok('journal sms_contact_ajoute', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE action = 'sms_contact_ajoute'")->fetchColumn() >= 1);
$e = wsm_ai_export($pdo, $idA);
ok('export contacts_sms sans stop_code', isset($e['contacts_sms']) && count($e['contacts_sms']) === $cnt($idA) && !array_key_exists('stop_code', $e['contacts_sms'][0]) && isset($e['contacts_sms'][0]['telephone']), $e['contacts_sms'] ?? null);
ok('export de A sans stop_code de A', !str_contains(json_encode($e), $code));
[$o] = wsm_ai_purger($pdo, $idA, 'test', 'test');
ok('purge', $o === true);
ok('plus de contact pour A, B intact', $cnt($idA) === 0 && $cnt($idB) === 1);


echo "\n$pass réussis, $fail échoués\n";
exit($fail ? 1 : 0);
