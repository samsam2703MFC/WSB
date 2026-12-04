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
ok('table des envois (tâche 3)', wsm_table_exists($pdo, 'wsm_ai_sms_envois'));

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

echo "\n-- 10. corrections de la revue (tâche 1) --\n";
// A a été purgée en 9 : une entreprise neuve, franchisée de la même marque.
$idC = wsm_ai_firma_creer($pdo, 'Franchisé C', 'c@atelier.test', 'essai');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id = ?")->execute([$marqueId, $idC]);
$fC = wsm_ai_firma($pdo, $idC); $mC = wsm_ai_membre($pdo, $idC, 'c@atelier.test');
[, , $lille] = wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Lille', 'firma_id' => $idC]);
[$o, , $idL] = wsm_ai_smsc_enregistrer($pdo, $fC, $mC, ['telephone' => '+48 602 000 001', 'magasin_id' => $lille] + $base);
ok('contact avec magasin : le nom du magasin est lu', $o === true && (wsm_ai_smsc_contacts($pdo, $idC)[0]['magasin_nom'] ?? '') === 'Lille');
$cL = wsm_ai_smsc_contact($pdo, $idC, $idL);
wsm_ai_smsc_stop($pdo, (string) $cL['stop_code']);
$act = $pdo->query("SELECT acteur FROM wsm_ai_journal WHERE action = 'sms_contact_desinscrit' ORDER BY id DESC LIMIT 1")->fetchColumn();
ok('le lien STOP journalise l\'acteur « lien »', $act === 'lien', $act);
wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Lille', 'firma_id' => $idB], $lille);
ok('un magasin confié à un autre franchisé n\'affiche plus son nom', (wsm_ai_smsc_contacts($pdo, $idC)[0]['magasin_nom'] ?? 'x') === '', wsm_ai_smsc_contacts($pdo, $idC));
$logf = "$tmp/erreurs.log";
$ancien = ini_set('error_log', $logf);
$pdo->exec("CREATE TRIGGER t_sms_boum BEFORE INSERT ON wsm_ai_sms_contacts BEGIN SELECT RAISE(ABORT, 'boum'); END");
[$o] = wsm_ai_smsc_enregistrer($pdo, $fC, $mC, ['telephone' => '+48 603 111 222'] + $base);
$pdo->exec("DROP TRIGGER t_sms_boum");
ini_set('error_log', (string) $ancien);
$log = is_file($logf) ? (string) file_get_contents($logf) : '';
ok('erreur SQL autre qu\'un doublon de code : refus, journalisée une seule fois, sans numéro', $o === false && substr_count($log, 'smsc') === 1 && !str_contains($log, '603') && !str_contains($log, '111 222'), $log);

echo "\n-- 11. pages (sources) --\n";
$gen = dirname(__DIR__, 3);
$srcC = (string) file_get_contents("$gen/trooper/pages/contacts.php");
$srcS = (string) file_get_contents("$gen/trooper/pages/stop.php");
$srcI = (string) file_get_contents("$gen/trooper/index.php");
$srcL = (string) file_get_contents("$gen/trooper/lib.php");
ok('contacts.php appelle enregistrer, desinscrire, effacer, tel_masque', str_contains($srcC, 'wsm_ai_smsc_enregistrer(') && str_contains($srcC, 'wsm_ai_smsc_desinscrire(') && str_contains($srcC, 'wsm_ai_smsc_effacer(') && str_contains($srcC, 'wsm_ai_tel_masque('));
ok('contacts.php : texte exact de l\'accord et case required', str_contains($srcC, 'Ce contact a accepté de recevoir nos SMS') && preg_match('/name="accord"[^>]*required|required[^>]*name="accord"/', $srcC) === 1);
ok('contacts.php : case « Nouvel accord explicite » (reinscrire), non cochée', str_contains($srcC, 'name="reinscrire"') && str_contains($srcC, 'Nouvel accord explicite') && !preg_match('/name="reinscrire"[^>]*checked/', $srcC));
ok('contacts.php : langue_interface = wsm_ai_langue()', str_contains($srcC, "'langue_interface' => wsm_ai_langue()"));
ok('contacts.php : accès refusé sans wsm_ai_smsc_peut', str_contains($srcC, 'wsm_ai_smsc_peut(') && str_contains($srcC, "tr_aller('accueil'"));
ok('contacts.php n\'affiche pas stop_code', !str_contains($srcC, 'stop_code'));
ok('stop.php : par_code en GET, stop seulement sous tr_post()', str_contains($srcS, 'wsm_ai_smsc_par_code(') && preg_match('/tr_post\(\)\)\s*\{[^}]*wsm_ai_smsc_stop\(/s', $srcS) === 1 && substr_count($srcS, 'wsm_ai_smsc_stop(') === 1);
ok('stop.php : langue du contact', str_contains($srcS, "wsm_ai_langue(\$contact['langue'])") || str_contains($srcS, "wsm_ai_langue((string) \$contact['langue'])"));
ok('stop.php : textes exacts', str_contains($srcS, 'Ce lien n\\\'est pas valable.') && str_contains($srcS, 'C\\\'est fait : vous ne recevrez plus de SMS de %s.'));
ok('index.php : stop publique et page connue', preg_match('/TR_PUBLIQUES = \[[^\]]*\'stop\'/', $srcI) === 1 && preg_match('/TR_PAGES = \[[^\]]*\'stop\'[^\]]*\'contacts\'|TR_PAGES = \[[^\]]*\'contacts\'[^\]]*\'stop\'/s', $srcI) === 1);
ok('lib.php : menu « Contacts SMS » et libellés de journal', str_contains($srcL, "t('Contacts SMS')") && str_contains($srcL, 'wsm_ai_smsc_peut(') && preg_match("/'sms_contact_ajoute' =>.*'sms_contact_desinscrit' =>.*'sms_contact_efface' =>.*'sms_envoye' =>.*'sms_echec' =>/s", $srcL) === 1);
$ok11 = true; $det = [];
foreach (['pl', 'en', 'nl'] as $l) {
    $d = include dirname(__DIR__) . "/agenci_lang/$l.php";
    foreach (['Contacts SMS', 'Ce contact a accepté de recevoir nos SMS', 'Ce lien n\'est pas valable.', 'C\'est fait : vous ne recevrez plus de SMS de %s.', 'Nouvel accord explicite', 'Formulaire', 'En magasin'] as $k) {
        if (empty($d[$k]) || $d[$k] === $k || str_contains((string) $d[$k], '—')) { $ok11 = false; $det[] = "$l:$k"; }
    }
}
ok('traductions pl/en/nl présentes, sans tiret cadratin', $ok11, $det);


echo "\n-- 12. coût, envoi d'une ligne, pompe (tâche 3) --\n";
require_once dirname(__DIR__) . '/smsapi.php';
// SMSAPI simulé : chaque appel est noté ; la réponse se règle par $rep. Débordement sur le solde : il faut la clé Claude.
wsm_config_overlay(['smsapi' => ['token' => 'jeton-test', 'nadawca' => 'Boutique'], 'anthropic_api_key' => 'sk-ant-test-0000']);
$posts = [];
$repOk = [200, ['count' => 1, 'list' => [['id' => 'SID1', 'points' => 0.16]]], 'h'];
$rep = $repOk;
$rentre = null;   // une fonction appelée PENDANT le POST (seconde pompe simultanée)
wsm_sms_transport(function ($m, $p, $a) use (&$posts, &$rep, &$rentre) {
    $posts[] = [$m, $p, $a];
    if ($rentre) { $f = $rentre; $rentre = null; $f($a); }
    return $rep;
});
$wa = new DateTimeZone('Europe/Warsaw');
$h10 = (new DateTime('today 10:00', $wa))->getTimestamp();
$h22 = (new DateTime('today 22:00', $wa))->getTimestamp();
$h9d = (new DateTime('tomorrow 09:00', $wa))->getTimestamp();
wsm_sms_teraz($h10);
$ligne = function (int $id) use ($pdo): array { $st = $pdo->prepare("SELECT * FROM wsm_ai_sms_envois WHERE id = ?"); $st->execute([$id]); return $st->fetch() ?: []; };
$conso = fn(int $f) => (int) $pdo->query("SELECT COALESCE(SUM(credits),0) FROM wsm_ai_conso WHERE firma_id = $f AND modele = 'sms'")->fetchColumn();
$lignes = fn(int $f) => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_envois WHERE firma_id = $f")->fetchColumn();
$nE = 0;
$firme = function (string $etat = 'abonne', int $solde = 0, int $deja = 0) use ($pdo, &$nE, $base): array {
    $nE++;
    $id = wsm_ai_firma_creer($pdo, "Envoi $nE", "e$nE@envoi.test", $etat);
    $pid = wsm_ai_poste_assurer($pdo, $id, 'commercial', 'abonnement', 100);
    $pdo->prepare("UPDATE wsm_ai_postes SET statut = 'actif', valide_jusqu = '2099-01-01 00:00:00' WHERE id = ?")->execute([$pid]);
    if ($etat === 'essai') $pdo->prepare("UPDATE wsm_ai_firmy SET essai_debut = ?, essai_fin = '2099-01-01 00:00:00' WHERE id = ?")->execute([wsm_ai_maintenant(), $id]);
    if ($deja > 0) wsm_ai_conso_ajouter($pdo, $id, 'commercial', 'x', $deja, 0, 0, 0);
    if ($solde > 0) wsm_ai_solde_mouvement($pdo, $id, 'recharge', $solde, "stripe:envoi$nE", '', 'test');
    $pdo->prepare("UPDATE wsm_ai_membres SET telephone = ? WHERE firma_id = ?")->execute([sprintf('+48600000%03d', $nE), $id]);
    $f = wsm_ai_firma($pdo, $id); $m = wsm_ai_membre($pdo, $id, "e$nE@envoi.test");
    [, , $cid] = wsm_ai_smsc_enregistrer($pdo, $f, $m, $base);
    return [$f, wsm_ai_poste($pdo, $id, $pid), $m, $cid];
};

// Coût
ok('paramètre console sms_partie_pln', (WSM_AI_PARAMS['sms_partie_pln'] ?? null) === [0.20, 'Koszt jednej części SMS (zł, przed marżą)', 0.01, 5], WSM_AI_PARAMS['sms_partie_pln'] ?? null);
wsm_ai_param_zapisz($pdo, 'sms_partie_pln', '0.20', 'test');
wsm_ai_param_zapisz($pdo, 'credit_usd', '0.02', 'test');
wsm_ai_param_zapisz($pdo, 'usd_pln', '4.0', 'test');
ok('crédits d\'une partie : 0,20 zł / (0,02 USD × 4,0) = 3', wsm_ai_smsc_credits_partie($pdo) === 3, wsm_ai_smsc_credits_partie($pdo));

// Expéditeur et smsapi.php
ok('expéditeur : vide, celui de la boutique', wsm_ai_smsc_expediteur(['sms_nadawca' => '']) === 'Boutique');
ok('expéditeur : AtelierBy', wsm_ai_smsc_expediteur(['sms_nadawca' => 'AtelierBy']) === 'AtelierBy');
ok('expéditeur invalide (espace, chiffres seuls, trop long) : la boutique', wsm_ai_smsc_expediteur(['sms_nadawca' => 'Atelier By!']) === 'Boutique'
   && wsm_ai_smsc_expediteur(['sms_nadawca' => '123456']) === 'Boutique' && wsm_ai_smsc_expediteur(['sms_nadawca' => 'AtelierByTrop']) === 'Boutique');
$posts = [];
wsm_sms_send_raw('+48601234567', 'x', false, '', 'Autre');
wsm_sms_send_raw('+48601234567', 'x', false);
ok('wsm_sms_send_raw : $from remplace nadawca, sinon celui de la boutique', count($posts) === 2 && $posts[0][2]['from'] === 'Autre' && $posts[1][2]['from'] === 'Boutique', $posts);

// Texte
[$fD, $pD, $mD, $cD] = $firme('abonne');
$idD = (int) $fD['id'];
$cDr = wsm_ai_smsc_contact($pdo, $idD, $cD);
$tf = wsm_ai_smsc_texte_final($cDr, 'Zażółć {nom} !');
$stopUrl = wsm_ai_url('stop', ['c' => $cDr['stop_code']]);
ok('texte : {nom} remplacé, lettres polonaises en ASCII', str_starts_with($tf, 'Zazolc Jan Kowalski !'), $tf);
ok('texte : se termine par « \nSTOP: » et l\'URL du stop_code', str_ends_with($tf, "\nSTOP: " . $stopUrl) && str_contains($stopUrl, (string) $cDr['stop_code']), $tf);
ok('texte : accents français en ASCII', str_starts_with(wsm_ai_smsc_texte_final($cDr, 'à demain, ça va être prêt'), 'a demain, ca va etre pret'));
$ap = wsm_ai_smsc_apercu($pdo, $cDr, 'Bonjour {nom}');
ok('aperçu : 1 partie, 3 crédits, ok', $ap['ok'] === true && $ap['parties'] === 1 && $ap['credits'] === 3 && $ap['texte'] === wsm_ai_smsc_texte_final($cDr, 'Bonjour {nom}') && $ap['raison'] === '', $ap);
$ap = wsm_ai_smsc_apercu($pdo, $cDr, str_repeat('a', 400));
ok('aperçu : 400 caractères, ok=false « Trop long »', $ap['ok'] === false && $ap['parties'] > 2 && str_contains($ap['raison'], 'Trop long : ' . $ap['parties'] . ' SMS, 2 au plus.'), $ap);
ok('aperçu : texte vide refusé', wsm_ai_smsc_apercu($pdo, $cDr, "  \n ")['ok'] === false);

// Envoi à 10 h
$pdo->prepare("UPDATE wsm_ai_firmy SET sms_nadawca = 'AtelierBy' WHERE id = ?")->execute([$idD]);
$fD = wsm_ai_firma($pdo, $idD);
$posts = [];
$r = wsm_ai_smsc_programmer($pdo, $fD, $mD, $pD, 0, $cD, 'Bonjour {nom}, petit rappel.');
$l = $ligne((int) $r['envoi_id']);
ok('10 h : envoye', $r['etat'] === 'envoye' && $r['envoi_id'] > 0 && $l && $l['statut'] === 'envoye', $r);
ok('10 h : un seul POST /sms.do', count($posts) === 1 && $posts[0][0] === 'POST' && $posts[0][1] === '/sms.do', $posts);
$a = $posts[0][2] ?? [];
ok('10 h : from = expéditeur de l\'entreprise, idx trsms<sel><id>, check_idx', ($a['from'] ?? '') === 'AtelierBy' && ($a['idx'] ?? '') === wsm_ai_smsc_idx((int) $r['envoi_id']) && (int) ($a['check_idx'] ?? 0) === 1, $a);
ok('idx : trsms, 8 caractères propres à l\'installation, puis l\'id ; lettres et chiffres seulement, 255 au plus',
   preg_match('/^trsms[0-9a-f]{8}' . (int) $r['envoi_id'] . '$/', (string) ($a['idx'] ?? '')) === 1 && strlen((string) ($a['idx'] ?? '')) <= 255
   && substr(wsm_ai_smsc_idx(1), 5, 8) === substr(hash('sha256', 'trooper-sms|' . wsm_sms_raport_key()), 0, 8), $a['idx'] ?? null);
$cfgAvant = wsm_config()['admin_token'] ?? '';
wsm_config_overlay(['admin_token' => 'une-autre-installation']);
$idxAutre = wsm_ai_smsc_idx((int) $r['envoi_id']);
wsm_config_overlay(['admin_token' => $cfgAvant]);
ok('idx : une autre installation (autre secret), même id : un autre idx', $idxAutre !== wsm_ai_smsc_idx((int) $r['envoi_id']) && str_ends_with($idxAutre, (string) $r['envoi_id']), [$idxAutre, wsm_ai_smsc_idx((int) $r['envoi_id'])]);
ok('10 h : numéro sans +, texte final, sans notify_url', ($a['to'] ?? '') === '48601234567' && ($a['message'] ?? '') === $l['texte'] && str_ends_with((string) $l['texte'], $stopUrl) && !isset($a['notify_url']));
ok('10 h : ligne complète (sid, envoye_at, parties, credits, membre, poste)', $l['sid'] === 'SID1' && !empty($l['envoye_at']) && (int) $l['parties'] === 1 && (int) $l['credits'] === 3
   && (int) $l['membre_id'] === (int) $mD['id'] && (int) $l['poste_id'] === (int) $pD['id'] && (int) $l['contact_id'] === $cD, $l);
ok('10 h : wsm_ai_conso + 3 crédits (modèle sms)', $conso($idD) === 3, $conso($idD));
ok('10 h : journal sms_envoye, numéro masqué', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = $idD AND action = 'sms_envoye'")->fetchColumn() === 1
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = $idD AND (detail LIKE '%601234567%' OR detail LIKE '%234 567%')")->fetchColumn() === 0);
ok('ligne déjà partie : envoyer_ligne ne fait rien', wsm_ai_smsc_envoyer_ligne($pdo, (int) $r['envoi_id'])['etat'] === 'envoye' && count($posts) === 1 && $conso($idD) === 3);
$posts = [];
$r = wsm_ai_smsc_programmer($pdo, $fD, $mD, $pD, 0, $cD, str_repeat('a', 400));
ok('texte trop long : echec, aucune ligne de plus, aucun POST', $r['etat'] === 'echec' && str_contains($r['detail'], 'Trop long') && $lignes($idD) === 1 && $posts === [], $r);
$r = wsm_ai_smsc_programmer($pdo, $fD, $mD, $pD, 0, (int) $idB1, 'Bonjour');
ok('contact d\'une autre entreprise (forgé) : echec, aucune ligne', $r['etat'] === 'echec' && $r['detail'] === 'Contact désinscrit ou introuvable.' && $r['envoi_id'] === 0 && $lignes($idD) === 1 && $posts === [], $r);
$r = wsm_ai_smsc_programmer($pdo, $fD, $mD, $pD, 0, 999999, 'Bonjour');
ok('contact inexistant : echec', $r['etat'] === 'echec' && $posts === []);

// Débordement sur le solde
[$fO, $pO, $mO, $cO] = $firme('abonne', 10000, 99);   // 1 crédit restant, l'envoi en coûte 3
$posts = [];
$r = wsm_ai_smsc_programmer($pdo, $fO, $mO, $pO, 0, $cO, 'Bonjour {nom}');
$du = wsm_ai_credits_en_grosze($pdo, 2);
ok('débordement : envoye, expéditeur de la boutique', $r['etat'] === 'envoye' && count($posts) === 1 && $posts[0][2]['from'] === 'Boutique', $r);
ok('débordement : le solde baisse de la part au-delà des crédits', wsm_ai_solde($pdo, (int) $fO['id']) === 10000 - $du, [wsm_ai_solde($pdo, (int) $fO['id']), $du]);
$mv = $pdo->prepare("SELECT type, montant FROM wsm_ai_solde WHERE firma_id = ? AND ref = ?");
$mv->execute([(int) $fO['id'], 'sms:' . $r['envoi_id']]);
$mvr = $mv->fetch();
$mv = null;   // pas de curseur ouvert (verrou SQLite) pour la course plus bas, qui écrit par une seconde connexion
ok('débordement : mouvement sms:<id>', $mvr && $mvr['type'] === 'debit' && (int) $mvr['montant'] === -$du, $mvr);
ok('débordement : conso + 3', $conso((int) $fO['id']) === 3);
[$fN, $pN, $mN, $cN] = $firme('abonne', 0, 100);
$posts = [];
$r = wsm_ai_smsc_programmer($pdo, $fN, $mN, $pN, 0, $cN, 'Bonjour {nom}');
$lN = $ligne((int) $r['envoi_id']);
ok('crédits épuisés sans solde : echec avec la raison, aucun POST, aucun débit', $r['etat'] === 'echec' && $r['detail'] !== '' && $posts === [] && $conso((int) $fN['id']) === 0
   && $lN && $lN['statut'] === 'echec' && $lN['erreur'] === $r['detail'], [$r, $lN]);
// Débit plafonné au solde (appel direct)
[$fC, $pC] = $firme('abonne', 10, 100);
wsm_ai_smsc_debiter($pdo, $fC, $pC, 999999, 3);
ok('débit plafonné : solde à 0, jamais négatif', wsm_ai_solde($pdo, (int) $fC['id']) === 0);
ok('débit plafonné : journal solde_plafonne sms:<id>', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = " . (int) $fC['id'] . " AND action = 'solde_plafonne' AND detail LIKE 'sms:999999%'")->fetchColumn() === 1);
ok('débit plafonné : conso + 3', $conso((int) $fC['id']) === 3);

// Essai
[$fE, $pE, $mE, $cE] = $firme('essai');
$posts = [];
$r = wsm_ai_smsc_programmer($pdo, $fE, $mE, $pE, 0, $cE, 'Bonjour');
ok('essai, autre numéro : echec, aucun POST, aucune ligne', $r['etat'] === 'echec' && $r['detail'] === 'Pendant l\'essai, les SMS ne partent que vers votre propre portable vérifié.' && $posts === [] && $lignes((int) $fE['id']) === 0, $r);
[, , $cE2] = wsm_ai_smsc_enregistrer($pdo, $fE, $mE, ['telephone' => (string) $mE['telephone']] + $base);
$r = wsm_ai_smsc_programmer($pdo, $fE, $mE, $pE, 0, $cE2, 'Bonjour');
ok('essai, son propre numéro : envoye', $r['etat'] === 'envoye' && count($posts) === 1 && $posts[0][2]['to'] === ltrim((string) $mE['telephone'], '+'), $r);
$mSans = ['telephone' => ''] + $mE;
$r = wsm_ai_smsc_programmer($pdo, $fE, $mSans, $pE, 0, $cE2, 'Bonjour');
ok('essai, membre sans portable vérifié : echec', $r['etat'] === 'echec' && count($posts) === 1);

// 22 h, puis la pompe
[$fH, $pH, $mH, $cH] = $firme('abonne');
wsm_sms_teraz($h22);
$posts = [];
$r = wsm_ai_smsc_programmer($pdo, $fH, $mH, $pH, 0, $cH, 'Bonjour {nom}');
$idH = (int) $r['envoi_id'];
ok('22 h : attente, « Envoi à partir de 8 h. », aucun POST', $r['etat'] === 'attente' && $r['detail'] === 'Envoi à partir de 8 h.' && $posts === [] && $ligne($idH)['statut'] === 'attente', $r);
ok('pompe à 22 h : rien', wsm_ai_smsc_pompe($pdo) === 0 && $posts === [] && $ligne($idH)['statut'] === 'attente');
wsm_sms_teraz($h9d);
ok('pompe à 9 h le lendemain : un envoi, même idx', wsm_ai_smsc_pompe($pdo) === 1 && count($posts) === 1 && $posts[0][2]['idx'] === wsm_ai_smsc_idx((int) $idH) && $ligne($idH)['statut'] === 'envoye', $posts);
ok('seconde pompe : plus rien', wsm_ai_smsc_pompe($pdo) === 0 && count($posts) === 1);
ok('débit une seule fois', $conso((int) $fH['id']) === 3, $conso((int) $fH['id']));

// Deux pompes simultanées : la seconde arrive PENDANT le POST de la première
wsm_sms_teraz($h10);
[$fS, $pS, $mS, $cS] = $firme('abonne');
$posts = []; $vu = null;
$rentre = function (array $a) use ($pdo, &$vu) { $vu = [wsm_ai_smsc_envoyer_ligne($pdo, (int) substr((string) $a['idx'], 13)), wsm_ai_smsc_pompe($pdo)]; };
$r = wsm_ai_smsc_programmer($pdo, $fS, $mS, $pS, 0, $cS, 'Bonjour');
ok('simultané : un seul POST, la seconde pompe ne renvoie pas', $r['etat'] === 'envoye' && count($posts) === 1 && is_array($vu) && $vu[0]['etat'] === 'attente' && $vu[1] === 0, [$r, $vu]);
ok('simultané : un seul débit', $conso((int) $fS['id']) === 3);
// Course plus serrée : deux pompes lisent la même ligne « attente » ; l'autre la prend et l'envoie juste avant notre prise.
class PdoEspion extends PDO {
    public $avant = null;
    public function prepare(string $q, array $o = []): PDOStatement|false {
        if ($this->avant && str_contains($q, "SET statut = 'envoi'")) { $f = $this->avant; $this->avant = null; $f(); }
        return parent::prepare($q, $o);
    }
}
$esp = new PdoEspion("sqlite:$tmp/base.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 3]);
wsm_sms_teraz($h22);
$r = wsm_ai_smsc_programmer($pdo, $fS, $mS, $pS, 0, $cS, 'Course');
wsm_sms_teraz($h10);
$esp->avant = function () use ($esp, $r) { wsm_ai_smsc_envoyer_ligne($esp, (int) $r['envoi_id']); };
$posts = [];
$res = wsm_ai_smsc_envoyer_ligne($esp, (int) $r['envoi_id']);
ok('course : la prise conditionnelle échoue, un seul POST, un seul débit', $r['etat'] === 'attente' && count($posts) === 1 && $res['etat'] === 'envoye' && $conso((int) $fS['id']) === 6, [$res, count($posts), $conso((int) $fS['id'])]);
// Une ligne restée « envoi » (pompe interrompue) : rendue à la file après 10 min, pas avant.
$r = wsm_ai_smsc_programmer($pdo, $fS, $mS, $pS, 0, $cS, 'Deux');
$pdo->prepare("UPDATE wsm_ai_sms_envois SET statut = 'envoi', pris_at = ?, sid = '', envoye_at = NULL WHERE id = ?")->execute([wsm_ai_maintenant(time() - 60), (int) $r['envoi_id']]);
$posts = [];
ok('ligne prise il y a 1 min : la pompe n\'y touche pas', wsm_ai_smsc_pompe($pdo) === 0 && $posts === [] && $ligne((int) $r['envoi_id'])['statut'] === 'envoi');
$pdo->prepare("UPDATE wsm_ai_sms_envois SET pris_at = ? WHERE id = ?")->execute([wsm_ai_maintenant(time() - 11 * 60), (int) $r['envoi_id']]);
ok('ligne prise il y a 11 min : rendue, renvoyée avec le même idx', wsm_ai_smsc_pompe($pdo) === 1 && count($posts) === 1 && $posts[0][2]['idx'] === wsm_ai_smsc_idx((int) $r['envoi_id']) && $ligne((int) $r['envoi_id'])['statut'] === 'envoye');

// Panne du compte, erreur de numéro
[$fP, $pP, $mP, $cP] = $firme('abonne');
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
$rep = [200, ['error' => 103, 'message' => 'Brak srodkow'], 'h'];
$posts = [];
$r = wsm_ai_smsc_programmer($pdo, $fP, $mP, $pP, 0, $cP, 'Bonjour');
ok('panne (103) : attente, aucun débit, panne notée', $r['etat'] === 'attente' && count($posts) === 1 && $ligne((int) $r['envoi_id'])['statut'] === 'attente'
   && $conso((int) $fP['id']) === 0 && wsm_ai_sms_panne_derniere($pdo) > 0, $r);
$r2 = wsm_ai_smsc_programmer($pdo, $fP, $mP, $pP, 0, $cP, 'Encore');
ok('panne : la seconde ligne attend aussi', $r2['etat'] === 'attente' && count($posts) === 2);
ok('panne : la pompe s\'arrête au premier refus du compte (un POST pour deux lignes)', wsm_ai_smsc_pompe($pdo) === 0 && count($posts) === 3);
$rep = $repOk;
ok('SMSAPI revenu : la pompe envoie les deux, mêmes idx, débit', wsm_ai_smsc_pompe($pdo) === 2 && count($posts) === 5 && $posts[3][2]['idx'] === wsm_ai_smsc_idx((int) $r['envoi_id'])
   && $posts[4][2]['idx'] === wsm_ai_smsc_idx((int) $r2['envoi_id']) && $conso((int) $fP['id']) === 6);
$rep = [200, ['error' => 13, 'message' => 'Numer 48601234567 nieprawidlowy'], 'h'];
$r = wsm_ai_smsc_programmer($pdo, $fP, $mP, $pP, 0, $cP, 'Bonjour');
$lP = $ligne((int) $r['envoi_id']);
ok('erreur de numéro (13) : echec, aucun débit', $r['etat'] === 'echec' && $lP['statut'] === 'echec' && $conso((int) $fP['id']) === 6, $r);
ok('erreur : sans suite de 6 chiffres', !preg_match('/\d{6,}/', (string) $lP['erreur']) && !preg_match('/\d{6,}/', $r['detail']) && (string) $lP['erreur'] !== '', $lP['erreur']);
ok('erreur : journal sms_echec, numéro masqué', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = " . (int) $fP['id'] . " AND action = 'sms_echec'")->fetchColumn() === 1
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = " . (int) $fP['id'] . " AND detail LIKE '%601234567%'")->fetchColumn() === 0);
$rep = $repOk;

// Corrections de la revue (tâche 3)
$panneNotee = fn() => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_freins WHERE sorte = 'panne' AND cle = 'smsapi'")->fetchColumn();
// Réponse perdue (code 0) : la ligne attend ; au renvoi, SMSAPI refuse le doublon d'idx (53) : c'est qu'il est PARTI.
[$fR, $pR, $mR, $cR] = $firme('abonne');
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
$rep = [0, null, 'h'];
$posts = [];
$r = wsm_ai_smsc_programmer($pdo, $fR, $mR, $pR, 0, $cR, 'Perdu');
ok('réponse perdue (code 0) : attente, « ne répond pas », panne notée', $r['etat'] === 'attente' && $r['detail'] === 'SMSAPI ne répond pas : nouvel essai automatique.' && $panneNotee() === 1 && $conso((int) $fR['id']) === 0, $r);
$rep = [200, ['error' => 53, 'message' => 'Nieunikalny parametr idx. Wiadomość o podanym idx została wysłana w ostatnich 24 godzinach'], 'h'];
ok('doublon d\'idx (53) au renvoi : compté comme envoyé', wsm_ai_smsc_pompe($pdo) === 1 && count($posts) === 2 && $posts[1][2]['idx'] === wsm_ai_smsc_idx((int) $r['envoi_id']));
$lR = $ligne((int) $r['envoi_id']);
ok('doublon d\'idx : ligne envoye, sid vide, envoye_at, débit une fois', $lR['statut'] === 'envoye' && $lR['sid'] === '' && !empty($lR['envoye_at']) && $conso((int) $fR['id']) === 3, $lR);
ok('doublon d\'idx : journal sms_envoye « déjà accepté par SMSAPI », numéro masqué',
   (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = " . (int) $fR['id'] . " AND action = 'sms_envoye' AND detail LIKE '%déjà accepté par SMSAPI%' AND detail NOT LIKE '%601234567%'")->fetchColumn() === 1);
ok('doublon d\'idx : une seconde pompe ne fait rien', wsm_ai_smsc_pompe($pdo) === 0 && count($posts) === 2 && $conso((int) $fR['id']) === 3);
// Expéditeur propre à l'entreprise refusé (14) : l'erreur de CETTE ligne, pas une panne de tout le compte.
[$fX, $pX, $mX, $cX] = $firme('abonne');
[$fY, $pY, $mY, $cY] = $firme('abonne');
$pdo->prepare("UPDATE wsm_ai_firmy SET sms_nadawca = 'PasValide' WHERE id = ?")->execute([(int) $fX['id']]);
$fX = wsm_ai_firma($pdo, (int) $fX['id']);
wsm_sms_teraz($h22);
$rX = wsm_ai_smsc_programmer($pdo, $fX, $mX, $pX, 0, $cX, 'Expediteur');
$rY = wsm_ai_smsc_programmer($pdo, $fY, $mY, $pY, 0, $cY, 'Autre entreprise');
wsm_sms_teraz($h10);
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
$posts = [];
wsm_sms_transport(function ($m, $p, $a) use (&$posts, $repOk) {
    $posts[] = [$m, $p, $a];
    return $a['from'] === 'PasValide' ? [200, ['error' => 14, 'message' => 'Nadawca niezatwierdzony'], 'h'] : $repOk;
});
ok('expéditeur de l\'entreprise refusé (14) : la pompe continue avec les autres', wsm_ai_smsc_pompe($pdo) === 1 && count($posts) === 2 && $ligne((int) $rY['envoi_id'])['statut'] === 'envoye');
$lX = $ligne((int) $rX['envoi_id']);
ok('14, expéditeur propre : echec « Expéditeur non validé chez SMSAPI. », sans panne ni débit', $lX['statut'] === 'echec' && $lX['erreur'] === 'Expéditeur non validé chez SMSAPI.' && $panneNotee() === 0 && $conso((int) $fX['id']) === 0, $lX);
ok('14, expéditeur propre : journal sms_echec', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = " . (int) $fX['id'] . " AND action = 'sms_echec'")->fetchColumn() === 1);
wsm_sms_transport(function ($m, $p, $a) use (&$posts, &$rep) { $posts[] = [$m, $p, $a]; return $rep; });
// 14 avec l'expéditeur de la boutique, 103, 105 : le compte entier, la ligne attend avec un texte neutre.
foreach ([14 => 'Nadawca', 103 => 'Brak srodkow', 105 => 'Niepoprawny adres IP'] as $kod => $msg) {
    $pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
    $rep = [200, ['error' => $kod, 'message' => $msg], 'h'];
    $r = wsm_ai_smsc_programmer($pdo, $fY, $mY, $pY, 0, $cY, 'Compte ' . $kod);
    ok("refus du compte ($kod) : attente, panne notée, texte neutre", $r['etat'] === 'attente' && $ligne((int) $r['envoi_id'])['statut'] === 'attente' && $panneNotee() === 1
       && $r['detail'] === 'SMSAPI refuse l\'envoi pour le moment (compte) : nouvel essai automatique.', $r);
    $pdo->prepare("UPDATE wsm_ai_sms_envois SET statut = 'echec' WHERE id = ?")->execute([(int) $r['envoi_id']]);   // hors de la file pour la suite
}
$rep = $repOk;

// Désinscrit entre-temps, effacé entre-temps
[$fU, $pU, $mU, $cU] = $firme('abonne');
wsm_sms_teraz($h22);
$r1 = wsm_ai_smsc_programmer($pdo, $fU, $mU, $pU, 0, $cU, 'Un');
[, , $cU2] = wsm_ai_smsc_enregistrer($pdo, $fU, $mU, ['telephone' => '+48 602 000 222'] + $base);
$r2 = wsm_ai_smsc_programmer($pdo, $fU, $mU, $pU, 0, $cU2, 'Deux');
wsm_ai_smsc_desinscrire($pdo, $fU, $mU, $cU);
wsm_ai_smsc_effacer($pdo, $fU, $mU, $cU2);
wsm_sms_teraz($h10);
$posts = [];
ok('désinscrit ou effacé entre-temps : echec à la pompe, aucun POST', $r1['etat'] === 'attente' && $r2['etat'] === 'attente' && wsm_ai_smsc_pompe($pdo) === 0 && $posts === []
   && $ligne((int) $r1['envoi_id'])['statut'] === 'echec' && $ligne((int) $r2['envoi_id'])['statut'] === 'echec' && $ligne((int) $r1['envoi_id'])['erreur'] === 'Contact désinscrit ou introuvable.');

// Démonstration
[$fM, $pM, $mM, $cM] = $firme('abonne', 10000);
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 1 WHERE id = ?")->execute([(int) $fM['id']]);
$fM = wsm_ai_firma($pdo, (int) $fM['id']);
$posts = [];
$r = wsm_ai_smsc_programmer($pdo, $fM, $mM, $pM, 0, $cM, 'Bonjour');
ok('mode_demo : demo, aucun POST, aucun débit', $r['etat'] === 'demo' && $posts === [] && $conso((int) $fM['id']) === 0 && wsm_ai_solde($pdo, (int) $fM['id']) === 10000 && $ligne((int) $r['envoi_id'])['statut'] === 'demo', $r);
wsm_sms_teraz($h22);
$r = wsm_ai_smsc_programmer($pdo, $fM, $mM, $pM, 0, $cM, 'Bonjour');
ok('démonstration à 22 h : demo tout de suite (n\'attend pas)', $r['etat'] === 'demo' && $posts === []);
wsm_sms_teraz($h10);
// SMSAPI pas réglé : une vraie entreprise attend (jamais « demo »), sans prise, sans panne notée, sans débit ; elle part une fois SMSAPI réglé.
wsm_config_overlay(['smsapi' => ['token' => '']]);
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
[$fT, $pT, $mT, $cT] = $firme('abonne');
$r = wsm_ai_smsc_programmer($pdo, $fT, $mT, $pT, 0, $cT, 'Bonjour');
$lT = $ligne((int) $r['envoi_id']);
ok('SMSAPI non réglé : attente (texte neutre), aucun POST, aucune prise, aucune panne, aucun débit', $r['etat'] === 'attente' && $r['detail'] === 'En attente : envoi automatique dès que possible.'
   && $posts === [] && $lT['statut'] === 'attente' && (int) $lT['essais'] === 0 && $panneNotee() === 0 && $conso((int) $fT['id']) === 0, [$r, $lT]);
ok('SMSAPI non réglé : la ligne relue dit « en attente », jamais « Démonstration »', wsm_ai_smsc_etat($lT)['detail'] === 'En attente : envoi automatique dès que possible.', wsm_ai_smsc_etat($lT));
ok('SMSAPI non réglé : la pompe la laisse en attente', wsm_ai_smsc_pompe($pdo) === 0 && $posts === [] && $ligne((int) $r['envoi_id'])['statut'] === 'attente' && $panneNotee() === 0);
$rM = wsm_ai_smsc_programmer($pdo, $fM, $mM, $pM, 0, $cM, 'Bonjour');
ok('SMSAPI non réglé, entreprise en démonstration : demo', $rM['etat'] === 'demo' && $posts === []);
// Une ligne de 4 jours pendant que SMSAPI n'est pas réglé : « Expiré », pas « en attente » pour toujours.
$rV = wsm_ai_smsc_programmer($pdo, $fT, $mT, $pT, 0, $cT, 'Vieux, sans SMSAPI');
$pdo->prepare("UPDATE wsm_ai_sms_envois SET created_at = ? WHERE id = ?")->execute([wsm_ai_maintenant(time() - 4 * 86400), (int) $rV['envoi_id']]);
wsm_ai_smsc_pompe($pdo);
ok('SMSAPI non réglé, ligne de 4 jours : echec « Expiré »', $ligne((int) $rV['envoi_id'])['statut'] === 'echec' && $ligne((int) $rV['envoi_id'])['erreur'] === 'Expiré : pas envoyé dans les 3 jours.' && $posts === []);
wsm_config_overlay(['smsapi' => ['token' => 'jeton-test']]);
ok('SMSAPI réglé : la pompe envoie la ligne restée en attente, une fois, débit', wsm_ai_smsc_pompe($pdo) === 1 && count($posts) === 1 && $ligne((int) $r['envoi_id'])['statut'] === 'envoye'
   && $conso((int) $fT['id']) === 3 && $posts[0][2]['idx'] === wsm_ai_smsc_idx((int) $r['envoi_id']), [$ligne((int) $r['envoi_id']), count($posts)]);
$posts = [];

// Expiration
wsm_sms_teraz($h22);
$r = wsm_ai_smsc_programmer($pdo, $fT, $mT, $pT, 0, $cT, 'Vieux');
$pdo->prepare("UPDATE wsm_ai_sms_envois SET created_at = ? WHERE id = ?")->execute([wsm_ai_maintenant(time() - 4 * 86400), (int) $r['envoi_id']]);
wsm_sms_teraz($h10);
$posts = [];
ok('ligne de 4 jours : echec « Expiré », aucun POST', wsm_ai_smsc_pompe($pdo) === 0 && $posts === [] && $ligne((int) $r['envoi_id'])['statut'] === 'echec'
   && $ligne((int) $r['envoi_id'])['erreur'] === 'Expiré : pas envoyé dans les 3 jours.', $ligne((int) $r['envoi_id']));

// Horloge
wsm_sms_teraz($h22);
$r = wsm_ai_smsc_programmer($pdo, $fT, $mT, $pT, 0, $cT, 'Horloge');
wsm_sms_teraz($h9d);
$posts = [];
$nz = wsm_ai_zegar($pdo);
ok('wsm_ai_zegar à 9 h : envoie la ligne en attente, compte sms_envoyes', ($nz['sms_envoyes'] ?? null) === 1 && count($posts) === 1 && $ligne((int) $r['envoi_id'])['statut'] === 'envoye', $nz);
ok('aucune ligne hors des quatre statuts publics (aucune restée « envoi »)', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_envois WHERE statut NOT IN ('attente','envoye','echec','demo')")->fetchColumn() === 0);

// Export et purge
$e = wsm_ai_export($pdo, $idD);
ok('export : envois_sms de l\'entreprise', isset($e['envois_sms']) && count($e['envois_sms']) === $lignes($idD) && isset($e['envois_sms'][0]['texte'], $e['envois_sms'][0]['statut']), $e['envois_sms'] ?? null);
ok('export : aucun jeton SMSAPI', !str_contains(json_encode($e), 'jeton-test'));
[$o] = wsm_ai_purger($pdo, $idD, 'test', 'test');
ok('purge : les envois de l\'entreprise sont effacés, les autres restent', $o === true && $lignes($idD) === 0 && $lignes((int) $fO['id']) === 1);
ok('aucun jeton SMSAPI dans le journal', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE detail LIKE '%jeton-test%'")->fetchColumn() === 0);

// Les sections suivantes retrouvent l'horloge réelle, un transport qui ne répond pas, et pas de SMSAPI.
wsm_sms_teraz(0);
wsm_sms_transport(fn($m, $p, $a) => [0, null, '']);
wsm_config_overlay(['smsapi' => ['token' => '', 'nadawca' => ''], 'anthropic_api_key' => '']);

echo "\n-- 13. la fonction « Envoyer un SMS » dans le moteur de tâches (tâche 4) --\n";
$racine = dirname(__DIR__, 4);
$catJson = (string) file_get_contents("$racine/webshops/trooper-agents/agenci/agenci.json");
$def = json_decode($catJson, true);
ok('catalogue : agenci.json est un JSON valide', is_array($def) && json_last_error() === JSON_ERROR_NONE);
$bil = wsm_ai_definitions_import($pdo, $def, 'test');
ok('catalogue : wsm_ai_definitions_import passe', $bil['erreurs'] === [] && $bil['agents'] > 0, $bil);
$com = null; foreach ($def['agents'] as $a) if ($a['kod'] === 'commercial') $com = $a;
$fs = array_values(array_filter($com['fonctions'], fn($f) => $f['id'] === 'envoyer-sms'))[0] ?? null;
ok('catalogue : envoyer-sms déclarée (agir, redaction, sans connexion)', $fs === ['id' => 'envoyer-sms', 'nom' => 'Envoyer un SMS', 'niveau' => 'agir', 'type_tache' => 'redaction', 'connexion' => null], $fs);
$nomL = function (string $l) use ($com) { foreach ($com['i18n'][$l]['fonctions'] as $f) if ($f['id'] === 'envoyer-sms') return $f['nom']; return null; };
ok('catalogue : noms pl, en, nl', $nomL('pl') === 'Wysłanie SMS-a' && $nomL('en') === 'Send a text message' && $nomL('nl') === 'Een sms versturen', [$nomL('pl'), $nomL('en'), $nomL('nl')]);
ok('catalogue : un exemple de plus dans les quatre langues', in_array('Relance par SMS les contacts choisis pour leur proposer un rendez-vous cette semaine.', $com['exemples'], true)
   && count($com['exemples']) === 3 && count($com['i18n']['pl']['exemples']) === 3 && count($com['i18n']['en']['exemples']) === 3 && count($com['i18n']['nl']['exemples']) === 3);
ok('catalogue : aucun tiret cadratin', !str_contains($catJson, "\u{2014}"));

// L'entreprise : abonnée, poste commercial actif, 3 contacts dont 1 désinscrit (Jan Kowalski, +48 601 234 567, vient de $firme).
wsm_config_overlay(['smsapi' => ['token' => 'jeton-test', 'nadawca' => 'Boutique'], 'anthropic_api_key' => 'sk-ant-test-0000']);
$smsPosts = [];
wsm_sms_transport(function ($m, $p, $a) use (&$smsPosts) { $smsPosts[] = $a; return [200, ['count' => 1, 'list' => [['id' => 'X', 'points' => 0.16]]], 'h']; });
wsm_sms_teraz(0);
[$fV, $pV, $mV, $cJan] = $firme('abonne');
$idV = (int) $fV['id'];
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id = ?")->execute([$marqueId, $idV]);
$fV = wsm_ai_firma($pdo, $idV);
[, , $gdansk] = wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Gdańsk Centrum', 'firma_id' => $idV]);
[, , $cEwa] = wsm_ai_smsc_enregistrer($pdo, $fV, $mV, ['nom' => 'Ewa Zielińska', 'telephone' => '+48 603 456 789', 'langue' => 'fr', 'magasin_id' => (int) $gdansk] + $base);
[, , $cPio] = wsm_ai_smsc_enregistrer($pdo, $fV, $mV, ['nom' => 'Piotr Wiśniewski', 'telephone' => '+48 604 567 890'] + $base);
wsm_ai_smsc_desinscrire($pdo, $fV, $mV, $cPio);
$pV = wsm_ai_poste($pdo, $idV, (int) $pV['id']);
$fnSms = function (array $poste) use ($pdo) { foreach (wsm_ai_fonctions($pdo, $poste) as $f) if ($f['id'] === 'envoyer-sms') return $f; return null; };
$f13 = $fnSms($pV);
ok('disponibilité : SMSAPI actif et contacts envoyables', $f13 && $f13['dispo'] === true && $f13['raison'] === '', $f13);

// Disponibilité
[$fW, $pW, $mW, $cW] = $firme('abonne');
wsm_ai_smsc_desinscrire($pdo, $fW, $mW, $cW);
$f13 = $fnSms($pW);
ok('disponibilité : sans contact envoyable, indisponible avec la raison', $f13 && !$f13['dispo'] && $f13['raison'] === 'Ajoutez d\'abord des contacts SMS, avec leur accord.', $f13);
ok('disponibilité : la tâche est refusée', !wsm_ai_tache_creer($pdo, $fW, $pW, $mW, 'envoyer-sms', 'Relance mes contacts', ['contacts' => [$cW]])[0]);
wsm_config_overlay(['smsapi' => ['token' => '']]);
$f13 = $fnSms($pV);
ok('disponibilité : SMSAPI inactif hors démonstration, indisponible', $f13 && !$f13['dispo'] && $f13['raison'] === 'Les SMS ne sont pas encore activés sur Trooper.', $f13);
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 1 WHERE id = ?")->execute([$idV]);
$f13 = $fnSms($pV);
ok('disponibilité : SMSAPI inactif mais entreprise en démonstration, disponible', $f13 && $f13['dispo'] === true, $f13);
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 0 WHERE id = ?")->execute([$idV]);
$fV = wsm_ai_firma($pdo, $idV);
wsm_config_overlay(['smsapi' => ['token' => 'jeton-test']]);
$pl = wsm_ai_dans_langue('pl', fn() => $fnSms(wsm_ai_poste($pdo, $idV, (int) $pV['id'])));
ok('disponibilité : nom traduit (pl)', $pl && $pl['nom'] === 'Wysłanie SMS-a', $pl['nom'] ?? null);

// Création
$nbT = fn() => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_taches WHERE firma_id = $idV")->fetchColumn();
$cree = fn($contacts) => wsm_ai_tache_creer($pdo, $fV, $pV, $mV, 'envoyer-sms', 'Relance par SMS les contacts choisis pour leur proposer un rendez-vous cette semaine.', ['contacts' => $contacts]);
$refusC = 'Choisissez de 1 à 20 contacts SMS.';
[$o, $msg] = $cree([]);
ok('création : 0 contact, refus', $o === false && $msg === $refusC && $nbT() === 0, $msg);
[$o, $msg] = wsm_ai_tache_creer($pdo, $fV, $pV, $mV, 'envoyer-sms', 'Relance par SMS les contacts choisis.');
ok('création : sans option contacts, refus', $o === false && $msg === $refusC, $msg);
[$o, $msg] = $cree(range(1, 21));
ok('création : 21 contacts, refus', $o === false && $msg === $refusC && $nbT() === 0, $msg);
[$o, $msg] = $cree([$cJan, $cPio]);
ok('création : un contact désinscrit, refus', $o === false && $msg === $refusC && $nbT() === 0, $msg);
[$o, $msg] = $cree([$cJan, (int) $idB1]);
ok('création : un contact d\'une autre entreprise, refus', $o === false && $msg === $refusC && $nbT() === 0, $msg);
[$o, $msg] = $cree([$cJan, 'abc']);
ok('création : une valeur qui n\'est pas un id, refus', $o === false && $msg === $refusC, $msg);
[$o, $msg] = $cree([999999]);
ok('création : un contact inconnu, refus', $o === false && $msg === $refusC, $msg);
[$o, $msg, $tid] = $cree([(string) $cJan, $cEwa, $cJan]);
$tr = $pdo->query("SELECT * FROM wsm_ai_taches WHERE id = " . (int) $tid)->fetch();
ok('création : 2 contacts valides (chaînes acceptées, doublon retiré), tâche créée', $o === true && $tid > 0 && $tr['statut'] === 'en_cours' && $tr['mode'] === 'claude', [$o, $msg]);
ok('création : params_json porte les contacts dans l\'ordre', json_decode((string) $tr['params_json'], true) === ['contacts' => [$cJan, $cEwa]], $tr['params_json'] ?? null);
ok('création : réservation d\'une tâche de rédaction', (int) $tr['credits_reserves'] > 0, $tr['credits_reserves']);
ok('création : une autre fonction n\'écrit pas params_json', (function () use ($pdo, $fV, $pV, $mV) {
    [$o, , $id] = wsm_ai_tache_creer($pdo, $fV, $pV, $mV, 'repondre', 'Une réponse commerciale', ['contacts' => [1]]);
    $v = $pdo->query("SELECT params_json FROM wsm_ai_taches WHERE id = " . (int) $id)->fetchColumn();
    $pdo->prepare("UPDATE wsm_ai_taches SET statut = 'annulee', credits_reserves = 0 WHERE id = ?")->execute([$id]);
    return $o && ($v === null || $v === '');
})());

// Exécution : le modèle simulé rend 2 messages et un pour une référence inconnue (C9).
$modReq = [];
$modRep = null;
$msgsRep = function (array $messages, int $code = 200) {
    return [$code, ['model' => 'modele-test', 'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode(['messages' => $messages], JSON_UNESCAPED_UNICODE)]],
                    'usage' => ['input_tokens' => 2000, 'output_tokens' => 500]]];
};
wsm_ai_transport(function (array $b) use (&$modReq, &$modRep) { $modReq[] = $b; return is_callable($modRep) ? ($modRep)($b) : $modRep; });
$modRep = $msgsRep([['contact' => 'C1', 'texte' => 'Dzień dobry {nom}, zapraszamy na spotkanie w tym tygodniu.'],
                    ['contact' => 'C2', 'texte' => 'Bonjour {nom}, un rendez-vous cette semaine ?'],
                    ['contact' => 'C9', 'texte' => 'Inconnu']]);
$smsPosts = [];
[$ox] = wsm_ai_tache_executer($pdo, $tid);
$t13 = wsm_ai_tache($pdo, $idV, $tid);
$ap13 = $t13['action']['appels'] ?? [];
ok('exécution : a_valider, action à valider, délai posé', $ox === true && $t13['statut'] === 'a_valider' && $t13['action_statut'] === 'a_valider' && !empty($t13['a_valider_at']), [$t13['statut'], $t13['erreur']]);
ok('exécution : 2 appels sms_envoyer (C9 ignoré)', count($ap13) === 2 && $ap13[0]['op'] === 'sms_envoyer' && $ap13[1]['op'] === 'sms_envoyer', $ap13);
ok('exécution : forme exacte d\'un appel', ($ap13[0] ?? null) === ['api_id' => 0, 'api' => 'SMS', 'op' => 'sms_envoyer', 'methode' => 'POST', 'chemin' => '/sms',
   'args' => ['contact_id' => $cJan, 'texte' => 'Dzień dobry {nom}, zapraszamy na spotkanie w tym tygodniu.']], $ap13[0] ?? null);
ok('exécution : les bons contact_id', ($ap13[0]['args']['contact_id'] ?? 0) === $cJan && ($ap13[1]['args']['contact_id'] ?? 0) === $cEwa, $ap13);
ok('exécution : un seul appel au modèle', count($modReq) === 1);
$rq = json_encode($modReq[0] ?? [], JSON_UNESCAPED_UNICODE);
ok('exécution : la requête ne contient ni le nom ni le numéro des contacts', !str_contains($rq, 'Kowalski') && !str_contains($rq, 'Jan ') && !str_contains($rq, 'Zieli')
   && !str_contains($rq, '601234567') && !str_contains($rq, '601 234 567') && !str_contains($rq, '603456789') && !str_contains($rq, 'Piotr'), $rq);
$uc = fn(array $b): string => (string) ($b['messages'][0]['content'] ?? '');   // le message de l'utilisateur : la liste des contacts et la demande
ok('exécution : la requête présente C1, C2, la langue et le magasin', str_contains($uc($modReq[0] ?? []), 'C1 : langue polonais') && str_contains($uc($modReq[0] ?? []), 'C2 : langue français, magasin « Gdańsk Centrum »')
   && !str_contains($uc($modReq[0] ?? []), 'C3'), $uc($modReq[0] ?? []));
ok('exécution : prompt habituel (entreprise) et consigne ({nom}, 250, STOP)', str_contains($rq, "L'entreprise cliente") && str_contains($rq, '{nom}') && str_contains($rq, '250') && str_contains($rq, 'STOP'));
ok('exécution : sortie JSON schema messages[contact, texte]', ($modReq[0]['output_config']['format']['type'] ?? '') === 'json_schema'
   && isset($modReq[0]['output_config']['format']['schema']['properties']['messages']['items']['properties']['contact'], $modReq[0]['output_config']['format']['schema']['properties']['messages']['items']['properties']['texte']));
ok('exécution : la demande est transmise', str_contains($rq, 'proposer un rendez-vous cette semaine'));
ok('exécution : crédits réglés sur le coût réel', (int) $t13['credits'] > 0 && (int) $t13['tokens_in'] === 2000 && (int) $t13['tokens_out'] === 500 && $t13['modele'] === 'modele-test'
   && (int) $t13['credits_reserves'] === 0, [$t13['credits'], $t13['tokens_in']]);
ok('exécution : consommation écrite', (int) $pdo->query("SELECT COALESCE(SUM(credits),0) FROM wsm_ai_conso WHERE firma_id = $idV AND modele = 'modele-test'")->fetchColumn() === (int) $t13['credits']);
ok('exécution : rapport court (2 SMS préparés)', str_contains((string) $t13['resultat'], '2 SMS préparé(s)'), $t13['resultat']);
ok('exécution : aucun SMS envoyé, aucune ligne d\'envoi', $smsPosts === [] && $lignes($idV) === 0);
ok('exécution : aucun numéro dans le journal', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = $idV AND (detail LIKE '%601234567%' OR detail LIKE '%603456789%')")->fetchColumn() === 0);

// Un contact sans message : cité dans le rapport
[, , $tid] = $cree([$cJan, $cEwa]);
$modRep = $msgsRep([['contact' => 'C2', 'texte' => 'Bonjour {nom} !'], ['contact' => 'C2', 'texte' => 'Doublon']]);
wsm_ai_tache_executer($pdo, $tid);
$t13 = wsm_ai_tache($pdo, $idV, $tid);
$ap13 = $t13['action']['appels'] ?? [];
ok('sans message : 1 appel (le doublon C2 ignoré), Jan cité dans le rapport', $t13['statut'] === 'a_valider' && count($ap13) === 1 && $ap13[0]['args']['contact_id'] === $cEwa
   && $ap13[0]['args']['texte'] === 'Bonjour {nom} !' && str_contains((string) $t13['resultat'], 'Jan Kowalski'), [$ap13, $t13['resultat']]);

// Aucun message valide : terminee, pas d'action
[, , $tid] = $cree([$cJan]);
$modRep = $msgsRep([['contact' => 'C9', 'texte' => 'x'], ['contact' => 'C1', 'texte' => '   '], ['contact' => 'C1', 'texte' => '{nom}']]);
wsm_ai_tache_executer($pdo, $tid);
$t13 = wsm_ai_tache($pdo, $idV, $tid);
ok('aucun message valide : terminee, sans action', $t13['statut'] === 'terminee' && $t13['action_json'] === '' && $t13['action_statut'] === '' && (int) $t13['credits'] > 0, [$t13['statut'], $t13['action_json']]);

// Contact désinscrit entre la création et l'exécution : sauté, cité, absent du prompt
[, , $tid] = $cree([$cJan, $cEwa]);
[, , $cTmp] = wsm_ai_smsc_enregistrer($pdo, $fV, $mV, ['nom' => 'Tymczasowy', 'telephone' => '+48 605 000 001'] + $base);
wsm_ai_smsc_desinscrire($pdo, $fV, $mV, $cEwa);
$modReq = [];
$modRep = $msgsRep([['contact' => 'C1', 'texte' => 'Czesc {nom}'], ['contact' => 'C2', 'texte' => 'Pas de C2']]);
wsm_ai_tache_executer($pdo, $tid);
$t13 = wsm_ai_tache($pdo, $idV, $tid);
$ap13 = $t13['action']['appels'] ?? [];
$rq = json_encode($modReq[0] ?? [], JSON_UNESCAPED_UNICODE);
ok('désinscrit depuis : sauté, cité dans le rapport, une seule référence au modèle', count($ap13) === 1 && $ap13[0]['args']['contact_id'] === $cJan
   && str_contains((string) $t13['resultat'], 'Ewa Zielińska') && str_contains($uc($modReq[0] ?? []), 'C1 :') && !str_contains($uc($modReq[0] ?? []), 'C2 :') && !str_contains($rq, 'Gdańsk'), [$ap13, $t13['resultat']]);
wsm_ai_smsc_enregistrer($pdo, $fV, $mV, ['nom' => 'Ewa Zielińska', 'telephone' => '+48 603 456 789', 'langue' => 'fr', 'magasin_id' => (int) $gdansk, 'reinscrire' => true] + $base);

// Réponse non 200, réponse illisible : echouee, crédits du coût engagé
[, , $tid] = $cree([$cJan]);
$modRep = [529, null];
[$ox] = wsm_ai_tache_executer($pdo, $tid);
$t13 = wsm_ai_tache($pdo, $idV, $tid);
ok('réponse non 200 : echouee, réservation rendue', $ox === false && $t13['statut'] === 'echouee' && $t13['erreur'] !== '' && (int) $t13['credits_reserves'] === 0 && $t13['action_json'] === '', $t13['erreur']);
[, , $tid] = $cree([$cJan]);
$modRep = [200, ['model' => 'modele-test', 'content' => [['type' => 'text', 'text' => 'pas du json']], 'usage' => ['input_tokens' => 100, 'output_tokens' => 10]]];
[$ox] = wsm_ai_tache_executer($pdo, $tid);
$t13 = wsm_ai_tache($pdo, $idV, $tid);
ok('réponse illisible : echouee, coût engagé réglé', $ox === false && $t13['statut'] === 'echouee' && $t13['erreur'] === 'Réponse illisible.' && (int) $t13['credits'] > 0, [$t13['statut'], $t13['erreur']]);
[, , $tid] = $cree([$cJan]);
$modRep = [200, ['model' => 'modele-test', 'content' => [['type' => 'text', 'text' => '{"messages":"pas une liste"}']], 'usage' => ['input_tokens' => 100, 'output_tokens' => 10]]];
[$ox] = wsm_ai_tache_executer($pdo, $tid);
ok('réponse hors schéma : echouee', $ox === false && wsm_ai_tache($pdo, $idV, $tid)['statut'] === 'echouee');

// Tâche interrompue pendant l'appel (nettoyage passé avant) : pas d'action orpheline, coût reporté
[, , $tid] = $cree([$cJan]);
$modRep = function (array $b) use ($pdo, $tid, $msgsRep) {
    $pdo->prepare("UPDATE wsm_ai_taches SET statut = 'echouee', credits_reserves = 0, solde_reserve = 0 WHERE id = ?")->execute([$tid]);
    return $msgsRep([['contact' => 'C1', 'texte' => 'Bonjour {nom}']]);
};
[$ox] = wsm_ai_tache_executer($pdo, $tid);
$t13 = wsm_ai_tache($pdo, $idV, $tid);
ok('interrompue : false, pas d\'action, coût reporté', $ox === false && $t13['statut'] === 'echouee' && $t13['action_json'] === '' && (int) $t13['credits'] > 0, [$t13['statut'], $t13['credits']]);

// Démonstration : aucun appel au modèle, appels args.demo = true
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 1 WHERE id = ?")->execute([$idV]);
$fV = wsm_ai_firma($pdo, $idV);
[$o, , $tid] = wsm_ai_tache_creer($pdo, $fV, $pV, $mV, 'envoyer-sms', 'Relance par SMS les contacts choisis.', ['contacts' => [$cJan, $cEwa]]);
$modReq = [];
$smsPosts = [];
[$ox] = wsm_ai_tache_executer($pdo, $tid);
$t13 = wsm_ai_tache($pdo, $idV, $tid);
$ap13 = $t13['action']['appels'] ?? [];
ok('démonstration : aucun appel au transport', $o && $ox === true && $modReq === [] && $smsPosts === []);
ok('démonstration : a_valider, mode demo', $t13['statut'] === 'a_valider' && $t13['action_statut'] === 'a_valider' && $t13['mode'] === 'demo', [$t13['statut'], $t13['mode']]);
ok('démonstration : un appel par contact, args.demo = true, texte avec {nom}', count($ap13) === 2 && $ap13[0]['args']['contact_id'] === $cJan && $ap13[1]['args']['contact_id'] === $cEwa
   && ($ap13[0]['args']['demo'] ?? null) === true && ($ap13[1]['args']['demo'] ?? null) === true && str_contains($ap13[1]['args']['texte'], '{nom}') && $ap13[0]['op'] === 'sms_envoyer', $ap13);
ok('démonstration : texte d\'exemple dans la langue du contact (fr : « Bonjour {nom}, »)', str_starts_with($ap13[1]['args']['texte'], 'Bonjour {nom}, ') && $ap13[0]['args']['texte'] !== $ap13[1]['args']['texte'], $ap13);
ok('démonstration : le rapport le dit', str_contains((string) $t13['resultat'], 'Démonstration'), $t13['resultat']);
ok('démonstration : texte d\'exemple sous 2 parties', wsm_ai_smsc_apercu($pdo, wsm_ai_smsc_contact($pdo, $idV, $cJan), $ap13[0]['args']['texte'])['ok']);

// Test du poste (administrateur) : aperçu, aucun appel
[$o, , $tid] = wsm_ai_tache_creer($pdo, $fV, $pV, $mV, 'envoyer-sms', 'Relance par SMS les contacts choisis.', ['contacts' => [$cJan], 'test' => true]);
wsm_ai_tache_executer($pdo, $tid);
$t13 = wsm_ai_tache($pdo, $idV, $tid);
ok('test : terminee, aperçu', $o && $t13['statut'] === 'terminee' && $t13['action_statut'] === 'apercu' && $modReq === [], [$t13['statut'], $t13['action_statut']]);
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 0 WHERE id = ?")->execute([$idV]);

// Sans clé Claude : chemin démonstration aussi
wsm_config_overlay(['anthropic_api_key' => '']);
$fV = wsm_ai_firma($pdo, $idV);
[$o, , $tid] = $cree([$cJan]);
wsm_ai_tache_executer($pdo, $tid);
$t13 = wsm_ai_tache($pdo, $idV, $tid);
ok('sans clé Claude : démonstration, args.demo = true', $o && $modReq === [] && ($t13['action']['appels'][0]['args']['demo'] ?? null) === true, $t13['action'] ?? null);

// Automatisation : refusée pour envoyer-sms (les contacts se choisissent à chaque fois)
[$o] = wsm_ai_auto_creer($pdo, $fV, $mV, $pV, ['nom' => 'Relance', 'demande' => 'Relance mes contacts', 'fonction' => 'envoyer-sms']);
ok('automatisation : refusée pour envoyer-sms', $o === false);

// Page agent.php
$srcA = (string) file_get_contents(dirname(__DIR__, 3) . '/trooper/pages/agent.php');
ok('page : cases contacts[]', str_contains($srcA, 'name="contacts[]"'));
ok('page : contacts passés à wsm_ai_tache_creer', preg_match('/wsm_ai_tache_creer\([^;]*\'contacts\'\s*=>/s', $srcA) === 1);
ok('page : numéro masqué', str_contains($srcA, 'wsm_ai_tel_masque('));
ok('page : seulement les contacts envoyables', str_contains($srcA, 'wsm_ai_smsc_envoyable'));
ok('page : aucun tiret cadratin', !str_contains($srcA, "\u{2014}"));

echo "\n-- 14. corrections de la revue (tâche 4) --\n";
wsm_config_overlay(['smsapi' => ['token' => 'jeton-test', 'nadawca' => 'Boutique'], 'anthropic_api_key' => 'sk-ant-test-0000']);
$fV = wsm_ai_firma($pdo, $idV);
$annuler = fn(int $id) => $pdo->prepare("UPDATE wsm_ai_taches SET statut = 'annulee', credits_reserves = 0, solde_reserve = 0 WHERE id = ?")->execute([$id]);
$reserve = fn(int $id) => (int) $pdo->query("SELECT credits_reserves FROM wsm_ai_taches WHERE id = $id")->fetchColumn();

// Relance d'une tâche SMS échouée : comme tache.php, les contacts de la tâche sont repris.
[, , $tid] = $cree([$cJan, $cEwa]);
$modRep = [529, null];
wsm_ai_tache_executer($pdo, $tid);
$tE = wsm_ai_tache($pdo, $idV, $tid);
[$o, $msg, $tid2] = wsm_ai_tache_creer($pdo, $fV, $pV, $mV, (string) $tE['fonction'], (string) $tE['demande'], ['test' => (bool) $tE['test'], 'contacts' => wsm_ai_smsc_params_contacts($tE)]);
$t2 = $pdo->query("SELECT params_json FROM wsm_ai_taches WHERE id = " . (int) $tid2)->fetchColumn();
ok('relance : la tâche échouée est relancée avec ses contacts', $tE['statut'] === 'echouee' && $o === true && json_decode((string) $t2, true) === ['contacts' => [$cJan, $cEwa]], [$o, $msg, $t2]);
$annuler((int) $tid2);
$srcT = (string) file_get_contents(dirname(__DIR__, 3) . '/trooper/pages/tache.php');
ok('relance : tache.php passe les contacts de la tâche', preg_match('/\'relancer\'.*wsm_ai_tache_creer\([^;]*\'contacts\'\s*=>\s*wsm_ai_smsc_params_contacts\(\$t\)/s', $srcT) === 1);

// Fonction devenue indisponible à l'exécution : la raison est gardée comme erreur.
[, , $tid] = $cree([$cJan]);
wsm_config_overlay(['smsapi' => ['token' => '']]);
[$ox, $mx] = wsm_ai_tache_executer($pdo, $tid);
$tE = wsm_ai_tache($pdo, $idV, $tid);
ok('exécution : SMS coupés depuis la création, echouee avec la raison', $ox === false && $tE['statut'] === 'echouee' && $tE['erreur'] === 'Les SMS ne sont pas encore activés sur Trooper.'
   && $mx === 'Les SMS ne sont pas encore activés sur Trooper.', [$tE['statut'], $tE['erreur']]);
wsm_config_overlay(['smsapi' => ['token' => 'jeton-test']]);

// Réservation : pas de ×3 des API du client pour envoyer-sms (un seul appel au modèle).
[, , $tid] = $cree([$cJan]);
$resBase = $reserve((int) $tid);
$annuler((int) $tid);
[, , $tidR] = wsm_ai_tache_creer($pdo, $fV, $pV, $mV, 'repondre', 'Une réponse commerciale');
$resRep = $reserve((int) $tidR);
$annuler((int) $tidR);
$pdo->prepare("INSERT INTO wsm_ai_apis (firma_id, nom, categorie, base_url, ops_actives, postes, statut) VALUES (?, 'CRM test', 'crm', 'https://crm.test', 'lireClient', '*', 'ok')")->execute([$idV]);
ok('réservation : une API du client est branchée sur le poste', count(wsm_ai_apis_du_poste($pdo, $idV, (int) $pV['id'])) === 1);
[$o, , $tid] = $cree([$cJan]);
[, , $tidR] = wsm_ai_tache_creer($pdo, $fV, $pV, $mV, 'repondre', 'Une réponse commerciale');
ok('réservation : envoyer-sms réserve l\'estimation simple (pas ×3)', $o && $resBase > 0 && $reserve((int) $tid) === $resBase, [$resBase, $reserve((int) $tid)]);
ok('réservation : une autre fonction garde le ×3', $reserve((int) $tidR) === 3 * $resRep, [$resRep, $reserve((int) $tidR)]);
$annuler((int) $tid); $annuler((int) $tidR);
$pdo->prepare("DELETE FROM wsm_ai_apis WHERE firma_id = ?")->execute([$idV]);

// Pages : envoyer-sms n'est proposée ni aux automatisations ni au test du poste ; l'aide près des contacts.
$gen = dirname(__DIR__, 3);
ok('automatisations.php : envoyer-sms n\'est pas proposée', str_contains((string) file_get_contents("$gen/trooper/pages/automatisations.php"), "\$x['id'] === 'envoyer-sms'"));
ok('poste.php : envoyer-sms n\'est pas proposée au test', str_contains((string) file_get_contents("$gen/trooper/pages/poste.php"), "\$fn['id'] === 'envoyer-sms'"));
ok('agent.php : l\'aide « inutile d\'écrire leur nom »', str_contains((string) file_get_contents("$gen/trooper/pages/agent.php"), "t('Choisissez les contacts ici : inutile d\\'écrire leur nom ou leur numéro dans la demande.')"));

echo "\n-- 15. valider et envoyer, ligne par ligne (tâche 5) --\n";
wsm_config_overlay(['smsapi' => ['token' => 'jeton-test', 'nadawca' => 'Boutique'], 'anthropic_api_key' => 'sk-ant-test-0000']);
$posts15 = [];
wsm_sms_transport(function ($m, $p, $a) use (&$posts15) { $posts15[] = $a; return [200, ['count' => 1, 'list' => [['id' => 'SID15', 'points' => 0.16]]], 'h']; });
wsm_sms_teraz($h10);
[$fS, $pS, $mS, $cS1] = $firme('abonne');   // Jan Kowalski, +48 601 234 567
$idS = (int) $fS['id'];
[, , $cS2] = wsm_ai_smsc_enregistrer($pdo, $fS, $mS, ['nom' => 'Ewa Zielińska', 'telephone' => '+48 603 456 789', 'langue' => 'fr'] + $base);
$jan15 = wsm_ai_smsc_contact($pdo, $idS, $cS1);
$stop15 = wsm_ai_url('stop', ['c' => (string) $jan15['stop_code']]);
$appelSms = fn(int $cid, string $texte, bool $demo = false) => ['api_id' => 0, 'api' => 'SMS', 'op' => 'sms_envoyer', 'methode' => 'POST', 'chemin' => '/sms',
                                                                  'args' => ['contact_id' => $cid, 'texte' => $texte] + ($demo ? ['demo' => true] : [])];
// Une tâche « envoyer-sms » à valider, avec les appels donnés (comme les rend la tâche 4).
$proposer = function (array $appels) use ($pdo, $fS, $pS, $mS, $cS1, $idS): int {
    [$o, $msg, $tid] = wsm_ai_tache_creer($pdo, $fS, $pS, $mS, 'envoyer-sms', 'Relance par SMS les contacts choisis.', ['contacts' => [$cS1]]);
    if (!$o) throw new RuntimeException("proposer : $msg");
    $pdo->prepare("UPDATE wsm_ai_taches SET statut = 'a_valider', action_statut = 'a_valider', credits_reserves = 0, solde_reserve = 0, updated_at = ?, action_json = ? WHERE id = ?")
        ->execute([wsm_ai_maintenant(), json_encode(['type' => 'sms', 'contenu' => '', 'appels' => $appels], JSON_UNESCAPED_UNICODE), $tid]);
    return (int) $tid;
};
$deux = fn() => [$appelSms($cS1, 'Dzień dobry {nom}, zapraszamy.'), $appelSms($cS2, 'Bonjour {nom}, un rendez-vous ?')];
$tS = fn(int $tid) => wsm_ai_tache($pdo, $idS, $tid);
$fS = wsm_ai_firma($pdo, $idS);

// Approbations
$tid = $proposer($deux());
$posts15 = [];
[$o, $msg] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'approuver', '', '', [], [0]);
$t15 = $tS($tid); $res = $t15['action']['resultats'] ?? [];
ok('retenus [0] : un seul POST, pour Jan', count($posts15) === 1 && ($posts15[0]['to'] ?? '') === '48601234567', $posts15);
ok('retenus [0] : ligne 0 envoye (envoi_id), ligne 1 garde', ($res[0]['etat'] ?? '') === 'envoye' && (int) ($res[0]['envoi_id'] ?? 0) > 0 && $res[0]['ok'] === true
   && ($res[1]['ok'] ?? null) === true && ($res[1]['code'] ?? null) === 0 && ($res[1]['detail'] ?? '') === 'Gardé' && ($res[1]['etat'] ?? '') === 'garde', $res);
ok('retenus [0] : forme du résultat SMS', ($res[0]['api'] ?? '') === 'SMS' && ($res[0]['methode'] ?? '') === 'POST' && ($res[0]['chemin'] ?? '') === '/sms' && ($res[0]['code'] ?? null) === 0, $res[0] ?? null);
ok('retenus [0] : message exact', $o === true && $msg === 'Approuvé : 1 SMS envoyé(s), 0 en attente, 1 gardé(s).', $msg);
ok('retenus [0] : executee, terminee', $t15['action_statut'] === 'executee' && $t15['statut'] === 'terminee', [$t15['action_statut'], $t15['statut']]);
$l15 = $ligne((int) ($res[0]['envoi_id'] ?? 0));
ok('retenus [0] : la ligne porte la tâche, le contact et le membre qui valide', $l15 && (int) $l15['tache_id'] === $tid && (int) $l15['contact_id'] === $cS1 && (int) $l15['membre_id'] === (int) $mS['id']
   && ($posts15[0]['message'] ?? '') === $l15['texte'] && str_starts_with((string) $l15['texte'], 'Dzien dobry Jan Kowalski, zapraszamy.'), $l15);
ok('retenus [0] : une seule ligne écrite', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_envois WHERE tache_id = $tid")->fetchColumn() === 1);
[$o2, $msg2] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'approuver', '', '', [], [0, 1]);
ok('deuxième approbation : refusée, rien ne repart', $o2 === false && $msg2 === 'Cette action a déjà été traitée.' && count($posts15) === 1
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_envois WHERE tache_id = $tid")->fetchColumn() === 1, $msg2);

$tid = $proposer($deux());
$posts15 = [];
[$o, $msg] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'approuver');
$res = $tS($tid)['action']['resultats'] ?? [];
ok('retenus absent (null) : aucun POST, aucune ligne, tout gardé', $posts15 === [] && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_envois WHERE tache_id = $tid")->fetchColumn() === 0
   && ($res[0]['etat'] ?? '') === 'garde' && ($res[1]['etat'] ?? '') === 'garde' && $msg === 'Approuvé : 0 SMS envoyé(s), 0 en attente, 2 gardé(s).', [$msg, $res]);

$tid = $proposer($deux());
$posts15 = [];
[$o, $msg] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'refuser', '', '', [], [0, 1]);
ok('refus : aucun POST, aucune ligne', $o === true && $posts15 === [] && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_envois WHERE tache_id = $tid")->fetchColumn() === 0
   && $tS($tid)['action_statut'] === 'refusee', $msg);

// Correction
$tid = $proposer($deux());
$posts15 = [];
[$o, $msg] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'approuver', '', '', [0 => 'Bonjour {nom}, à demain !', 1 => "  \n "], [0, 1]);
$t15 = $tS($tid);
ok('correction : le POST porte le texte corrigé, en ASCII, {nom} remplacé, puis la ligne STOP', count($posts15) === 2
   && ($posts15[0]['message'] ?? '') === "Bonjour Jan Kowalski, a demain !\nSTOP: " . $stop15, $posts15[0]['message'] ?? null);
ok('correction : texte vide ou blanc = le texte proposé', str_starts_with((string) ($posts15[1]['message'] ?? ''), 'Bonjour Ewa Zielinska, un rendez-vous ?'), $posts15[1]['message'] ?? null);
ok('correction : action.appels garde le texte utilisé, appels_proposes l\'original', ($t15['action']['appels'][0]['args']['texte'] ?? '') === 'Bonjour {nom}, à demain !'
   && ($t15['action']['appels'][1]['args']['texte'] ?? '') === 'Bonjour {nom}, un rendez-vous ?'
   && ($t15['action']['appels_proposes'][0]['args']['texte'] ?? '') === 'Dzień dobry {nom}, zapraszamy.' && ($t15['action']['appels'][0]['args']['contact_id'] ?? 0) === $cS1, $t15['action']);
ok('correction : message, 2 envoyés', $o === true && $msg === 'Approuvé : 2 SMS envoyé(s), 0 en attente, 0 gardé(s).', $msg);

$tid = $proposer($deux());
$posts15 = [];
[$o, $msg] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'approuver', '', '', [0 => str_repeat('a', 400)], [0, 1]);
$t15 = $tS($tid); $res = $t15['action']['resultats'] ?? [];
ok('correction de 400 caractères : cette ligne echec (Trop long), l\'autre part', ($res[0]['etat'] ?? '') === 'echec' && $res[0]['ok'] === false && str_contains((string) $res[0]['detail'], 'Trop long')
   && ($res[1]['etat'] ?? '') === 'envoye' && count($posts15) === 1 && ($posts15[0]['to'] ?? '') === '48603456789', [$res, count($posts15)]);
ok('correction de 400 caractères : echec_partiel, message avec le renvoi aux échecs', $o === false && $t15['action_statut'] === 'echec_partiel'
   && $msg === 'Approuvé : 1 SMS envoyé(s), 0 en attente, 0 gardé(s). Voir le détail des échecs ci-dessous.', $msg);

// Contrôles
$tid = $proposer($deux());
wsm_ai_smsc_desinscrire($pdo, $fS, $mS, $cS2);
$posts15 = [];
[$o, $msg] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'approuver', '', '', [], [0, 1]);
$res = $tS($tid)['action']['resultats'] ?? [];
ok('désinscrit depuis la proposition : echec avec la raison, aucun POST pour lui, l\'autre part', ($res[1]['etat'] ?? '') === 'echec' && ($res[1]['detail'] ?? '') === 'Contact désinscrit ou introuvable.'
   && ($res[0]['etat'] ?? '') === 'envoye' && count($posts15) === 1 && ($posts15[0]['to'] ?? '') === '48601234567', [$res, $posts15]);
wsm_ai_smsc_enregistrer($pdo, $fS, $mS, ['nom' => 'Ewa Zielińska', 'telephone' => '+48 603 456 789', 'langue' => 'fr', 'reinscrire' => true] + $base);

$tid = $proposer([$appelSms((int) $idB1, 'Bonjour {nom}'), $appelSms($cS1, 'Bonjour {nom}')]);
$posts15 = [];
[$o, $msg] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'approuver', '', '', [], [0, 1]);
$res = $tS($tid)['action']['resultats'] ?? [];
ok('contact_id forgé (autre entreprise) : echec, aucun POST pour lui, aucune ligne pour lui', ($res[0]['etat'] ?? '') === 'echec' && ($res[1]['etat'] ?? '') === 'envoye' && count($posts15) === 1
   && ($posts15[0]['to'] ?? '') === '48601234567' && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_envois WHERE contact_id = " . (int) $idB1)->fetchColumn() === 0, [$res, $posts15]);

// Démonstration : jamais envoyé, même SMSAPI actif
$tid = $proposer([$appelSms($cS1, 'Bonjour {nom}', true), $appelSms($cS2, 'Bonjour {nom}', true)]);
$posts15 = [];
[$o, $msg] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'approuver', '', '', [], [0]);
$res = $tS($tid)['action']['resultats'] ?? [];
ok('démonstration : aucun POST, aucune ligne, etat demo, l\'autre gardée', $posts15 === [] && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_envois WHERE tache_id = $tid")->fetchColumn() === 0
   && ($res[0]['etat'] ?? '') === 'demo' && $res[0]['ok'] === true && ($res[0]['detail'] ?? '') === 'Démonstration : rien n\'a été envoyé.' && ($res[1]['etat'] ?? '') === 'garde', $res);
ok('démonstration : rien compté comme envoyé, et dit (toutes les lignes cochées sont des démonstrations)', $o === true && $msg === 'Approuvé : 0 SMS envoyé(s), 0 en attente, 1 gardé(s). Démonstration : rien n\'a été envoyé.', $msg);

// 22 h : la ligne attend, l'horloge l'envoie après 8 h une seule fois
wsm_sms_teraz($h22);
$tid = $proposer($deux());
$posts15 = [];
$avant15 = $conso($idS);
[$o, $msg] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'approuver', '', '', [], [0]);
$t15 = $tS($tid); $res = $t15['action']['resultats'] ?? [];
ok('22 h : attente, aucun POST, aucun débit', ($res[0]['etat'] ?? '') === 'attente' && $res[0]['ok'] === true && (int) ($res[0]['envoi_id'] ?? 0) > 0 && $posts15 === [] && $conso($idS) === $avant15, $res);
ok('22 h : message « en attente », executee', $o === true && $msg === 'Approuvé : 0 SMS envoyé(s), 1 en attente, 1 gardé(s).' && $t15['action_statut'] === 'executee', $msg);
wsm_sms_teraz($h9d);
wsm_ai_smsc_pompe($pdo);
wsm_ai_smsc_pompe($pdo);
$l15 = $ligne((int) $res[0]['envoi_id']);
ok('22 h puis 9 h : l\'horloge l\'envoie une fois, débité une fois', count($posts15) === 1 && ($posts15[0]['idx'] ?? '') === wsm_ai_smsc_idx((int) $res[0]['envoi_id']) && $l15['statut'] === 'envoye'
   && $conso($idS) === $avant15 + (int) $l15['credits'], [count($posts15), $l15['statut'] ?? null]);
wsm_sms_teraz($h10);

// Erreur de base APRÈS l'écriture de la ligne (envoyer_ligne lève) : la ligne est fermée « echec », l'écran la retrouve, l'horloge n'envoie rien.
$tid = $proposer($deux());
$posts15 = [];
$avant15 = $conso($idS);
$pdo->exec("ALTER TABLE wsm_ai_membres RENAME TO wsm_ai_membres_cache");   // envoyer_ligne lit l'adresse du membre : elle lève
try { [$o, $msg] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'approuver', '', '', [], [0]); }
finally { $pdo->exec("ALTER TABLE wsm_ai_membres_cache RENAME TO wsm_ai_membres"); }
$res = $tS($tid)['action']['resultats'] ?? [];
$l15 = $ligne((int) ($res[0]['envoi_id'] ?? 0));
ok('erreur après l\'écriture : echec avec l\'envoi_id réel, la ligne est fermée « echec »', ($res[0]['etat'] ?? '') === 'echec' && (int) ($res[0]['envoi_id'] ?? 0) > 0
   && ($l15['statut'] ?? '') === 'echec' && (int) $l15['tache_id'] === $tid && $posts15 === [], [$res, $l15['statut'] ?? null]);
wsm_ai_smsc_pompe($pdo);
ok('erreur après l\'écriture : l\'horloge n\'envoie rien, aucun débit', $posts15 === [] && $ligne((int) $res[0]['envoi_id'])['statut'] === 'echec' && $conso($idS) === $avant15);
// La ligne a avancé sans nous (prise, ou déjà envoyée) : son état réel, jamais « echec ».
$pdo->prepare("UPDATE wsm_ai_sms_envois SET statut = 'envoi', erreur = '' WHERE id = ?")->execute([(int) $res[0]['envoi_id']]);
$x15 = wsm_ai_smsc_apres_erreur($pdo, (int) $res[0]['envoi_id'], 'Erreur technique pendant l\'envoi de ce SMS.');
ok('après erreur, ligne « envoi » : attente « Envoi en cours. » avec son envoi_id', $x15 === ['etat' => 'attente', 'detail' => 'Envoi en cours.', 'envoi_id' => (int) $res[0]['envoi_id']], $x15);
$pdo->prepare("UPDATE wsm_ai_sms_envois SET statut = 'envoye' WHERE id = ?")->execute([(int) $res[0]['envoi_id']]);
$x15 = wsm_ai_smsc_apres_erreur($pdo, (int) $res[0]['envoi_id'], 'x');
ok('après erreur, ligne « envoye » : envoye', $x15['etat'] === 'envoye' && $x15['envoi_id'] === (int) $res[0]['envoi_id'], $x15);
ok('après erreur, aucune ligne : echec, envoi_id 0', wsm_ai_smsc_apres_erreur($pdo, 999999, 'x') === ['etat' => 'echec', 'detail' => 'x', 'envoi_id' => 0]);
$pdo->prepare("UPDATE wsm_ai_sms_envois SET statut = 'echec' WHERE id = ?")->execute([(int) $res[0]['envoi_id']]);

// Écran tache.php (sources)
$srcT = (string) file_get_contents(dirname(__DIR__, 3) . '/trooper/pages/tache.php');
$debS = strpos($srcT, "<?php if (wsm_ai_appel_interne(\$ap, 'sms_envoyer')):");
$blocS = $debS === false ? '' : substr($srcT, $debS);
$blocS = substr($blocS, 0, (int) strpos($blocS, 'continue; endif;'));
ok('tache.php : un bloc propre aux appels sms_envoyer, après celui de Facebook', $blocS !== '' && $debS > (int) strpos($srcT, "wsm_ai_appel_interne(\$ap, 'fb_supprimer')): \$lien"), $debS);
ok('tache.php : case retenus[] cochée « Envoyer ce SMS »', str_contains($blocS, 'name="retenus[]"') && str_contains($blocS, 'checked') && str_contains($blocS, "t('Envoyer ce SMS')"));
ok('tache.php : textarea args[i] avec le texte, sans JSON', str_contains($blocS, 'name="args[<?= (int) $i ?>]"') && !str_contains($blocS, 'json_encode'));
ok('tache.php : parties et crédits par wsm_ai_smsc_apercu, nom et numéro masqué lus en base', str_contains($blocS, 'wsm_ai_smsc_apercu(') && str_contains($blocS, 'wsm_ai_tel_masque(')
   && str_contains($blocS, 'wsm_ai_smsc_contact($pdo, (int) $f[\'id\']'));
ok('tache.php : la mention exacte, avec l\'expéditeur', str_contains($srcT, "t('Le SMS part au nom de %s. Un lien STOP est ajouté à la fin.', wsm_ai_smsc_expediteur(\$f))"));
ok('tache.php : états après exécution (envoyé, en attente, démonstration, gardé, échec), ligne relue', str_contains($blocS, "'envoye' => tr_tag(t('Envoyé')") && str_contains($blocS, "'attente' => tr_tag(t('En attente')")
   && str_contains($blocS, "'demo' => tr_tag(t('Démonstration')") && str_contains($blocS, "'garde' => tr_tag(t('Gardé')") && str_contains($blocS, "default => tr_tag(t('Échec')")
   && str_contains($blocS, 'wsm_ai_smsc_ligne(') && str_contains($blocS, "t('Démonstration : rien n\\'a été envoyé.')"));
ok('tache.php : la ligne d\'envoi est relue pour tout résultat qui a un envoi_id (pas seulement « attente »)', str_contains($blocS, "if ((int) (\$r['envoi_id'] ?? 0) > 0 && (\$lv = wsm_ai_smsc_ligne(")
   && !str_contains($blocS, "\$etat === 'attente' && (int) (\$r['envoi_id']"));
$postT = substr($srcT, 0, (int) strpos($srcT, 'wsm_ai_fb_retenus_lire'));
ok('tache.php : le POST lit retenus pour les tâches SMS aussi', str_contains($postT, "'sms_envoyer'"));
ok('tache.php : aucun tiret cadratin', !str_contains($srcT, "\u{2014}"));

// ---- 16. Console : expéditeur SMS de l'entreprise, solde, chiffres ----
echo "\n== 16. console ==\n";
[$o1] = wsm_ai_smsc_nadawca_zapisz($pdo, $idA, 'AtelierBy', 'console@test');
ok('nadawca : AtelierBy accepté et gardé', $o1 === true && wsm_ai_smsc_expediteur(wsm_ai_firma($pdo, $idA)) === 'AtelierBy');
[$o2] = wsm_ai_smsc_nadawca_zapisz($pdo, $idA, 'Atelier By!', 'console@test');
ok('nadawca : « Atelier By! » refusé', $o2 === false);
[$o3] = wsm_ai_smsc_nadawca_zapisz($pdo, $idA, '123456', 'console@test');
ok('nadawca : 123456 refusé (aucune lettre)', $o3 === false);
ok('nadawca : un refus ne change rien', wsm_ai_firma($pdo, $idA)['sms_nadawca'] === 'AtelierBy');
[$o4] = wsm_ai_smsc_nadawca_zapisz($pdo, $idA, '', 'console@test');
ok('nadawca : vide accepté, remis à zéro', $o4 === true && wsm_ai_firma($pdo, $idA)['sms_nadawca'] === '');
$jn = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = ? AND action = 'sms_nadawca'"); $jn->execute([$idA]);
ok('nadawca : journal sms_nadawca (2 changements)', (int) $jn->fetchColumn() === 2);
$ch = wsm_ai_smsc_chiffres($pdo, $idA);
ok('chiffres : tableau actifs, désinscrits, envoyés du mois', isset($ch['actifs'], $ch['desinscrits'], $ch['envoyes_mois']) && $ch['actifs'] >= 0);
$mCur = date('Y-m-15 10:00:00'); $mPrev = date('Y-m-15 10:00:00', strtotime('first day of last month'));
$insE = $pdo->prepare("INSERT INTO wsm_ai_sms_envois (firma_id, statut, created_at, envoye_at) VALUES (?,?,?,?)");
$avant = wsm_ai_smsc_chiffres($pdo, $idC)['envoyes_mois'];
$insE->execute([$idC, 'envoye', $mPrev, $mCur]);        // mis en file le mois dernier, envoyé ce mois-ci : compté
$insE->execute([$idC, 'envoye', $mPrev, $mPrev]);       // envoyé le mois dernier : ignoré
$insE->execute([$idB, 'envoye', $mCur, $mCur]);         // autre entreprise : ignoré
$insE->execute([$idC, 'echec', $mCur, null]);           // pas envoyé : ignoré
ok('chiffres : compte par envoye_at (file le mois dernier, envoyé ce mois-ci)', wsm_ai_smsc_chiffres($pdo, $idC)['envoyes_mois'] === $avant + 1, wsm_ai_smsc_chiffres($pdo, $idC));
$srcF = (string) file_get_contents(dirname(__DIR__, 2) . '/firmy.php');
ok('firmy.php : appelle wsm_ai_smsc_nadawca_zapisz', str_contains($srcF, 'wsm_ai_smsc_nadawca_zapisz('));
ok('firmy.php : référence sms: affichée « SMS nr »', str_contains($srcF, 'sms:') && str_contains($srcF, 'SMS nr '));
ok('firmy.php : aide du champ, CSRF', str_contains($srcF, 'Wpisz dopiero po zatwierdzeniu nazwy w SMSAPI. Puste = nadawca sklepu.') && str_contains($srcF, 'name="sms_nadawca"'));
ok('firmy.php : aucun tiret cadratin', !str_contains($srcF, "\u{2014}"));

wsm_ai_transport(fn(array $b) => [0, null]);
wsm_sms_teraz(0);
wsm_sms_transport(fn($m, $p, $a) => [0, null, '']);
wsm_config_overlay(['smsapi' => ['token' => '', 'nadawca' => ''], 'anthropic_api_key' => '']);

// ---- 17. Revue finale : suspension, idx, erreurs neutres, routage interne, SMSAPI pas réglé, plafond, opposition ----
echo "\n== 17. revue finale ==\n";
wsm_config_overlay(['smsapi' => ['token' => 'jeton-test', 'nadawca' => 'Boutique'], 'anthropic_api_key' => 'sk-ant-test-0000']);
$posts17 = [];
$rep17 = [200, ['count' => 1, 'list' => [['id' => 'SID17', 'points' => 0.16]]], 'h'];
$pendant17 = null;   // appelée PENDANT le POST
wsm_sms_transport(function ($m, $p, $a) use (&$posts17, &$rep17, &$pendant17) {
    $posts17[] = $a;
    if ($pendant17) { $f = $pendant17; $pendant17 = null; $f(); }
    return $rep17;
});
$repOk17 = $rep17;
wsm_sms_teraz($h10);
$journal17 = function (int $fid, string $action, string $like = '%') use ($pdo): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = ? AND action = ? AND detail LIKE ?");
    $st->execute([$fid, $action, $like]);
    return (int) $st->fetchColumn();
};
ok('17 : l\'agent commercial existe (catalogue importé)', wsm_ai_agent($pdo, 'commercial') !== null);

// I1. Suspension : entreprise, poste, agent (pour tous) : echec avec la cause, aucun POST, aucun débit.
[$fZ, $pZ, $mZ, $cZ] = $firme('abonne');
$idZ = (int) $fZ['id'];
$pdo->prepare("UPDATE wsm_ai_firmy SET etat = 'suspendu', motif = 'Impayé' WHERE id = ?")->execute([$idZ]);
$posts17 = [];
$r = wsm_ai_smsc_programmer($pdo, wsm_ai_firma($pdo, $idZ), $mZ, $pZ, 0, $cZ, 'Bonjour');
ok('I1 entreprise suspendue : echec « Espace suspendu : Impayé », aucun POST, aucun débit', $r['etat'] === 'echec' && $r['detail'] === 'Espace suspendu : Impayé' && $posts17 === []
   && $conso($idZ) === 0 && $ligne((int) $r['envoi_id'])['statut'] === 'echec' && $journal17($idZ, 'sms_echec') === 1, $r);
$pdo->prepare("UPDATE wsm_ai_firmy SET etat = 'abonne', motif = '' WHERE id = ?")->execute([$idZ]);
$pdo->prepare("UPDATE wsm_ai_postes SET statut = 'suspendu', motif = 'Contrôle en cours' WHERE id = ?")->execute([(int) $pZ['id']]);
$r = wsm_ai_smsc_programmer($pdo, wsm_ai_firma($pdo, $idZ), $mZ, $pZ, 0, $cZ, 'Bonjour');
ok('I1 poste suspendu : echec avec le motif, aucun POST, aucun débit', $r['etat'] === 'echec' && $r['detail'] === 'Contrôle en cours' && $posts17 === [] && $conso($idZ) === 0, $r);
$pdo->prepare("UPDATE wsm_ai_postes SET statut = 'actif', motif = '' WHERE id = ?")->execute([(int) $pZ['id']]);
wsm_ai_agent_statut($pdo, 'commercial', 'suspendu', 'Incident SMS', 'test');
$r = wsm_ai_smsc_programmer($pdo, wsm_ai_firma($pdo, $idZ), $mZ, $pZ, 0, $cZ, 'Bonjour');
ok('I1 agent suspendu pour tous : echec « Suspendu par Trooper : Incident SMS », aucun POST, aucun débit', $r['etat'] === 'echec' && $r['detail'] === 'Suspendu par Trooper : Incident SMS'
   && $posts17 === [] && $conso($idZ) === 0, $r);
wsm_ai_agent_statut($pdo, 'commercial', 'publie', '', 'test');
// Mise en file à 22 h, suspendue pendant la nuit : la pompe du matin ne l'envoie pas.
wsm_sms_teraz($h22);
$r = wsm_ai_smsc_programmer($pdo, wsm_ai_firma($pdo, $idZ), $mZ, $pZ, 0, $cZ, 'La nuit');
$pdo->prepare("UPDATE wsm_ai_firmy SET etat = 'suspendu', motif = 'Impayé' WHERE id = ?")->execute([$idZ]);
wsm_sms_teraz($h10);
ok('I1 suspendue pendant l\'attente : la pompe ne l\'envoie pas, echec', $r['etat'] === 'attente' && wsm_ai_smsc_pompe($pdo) === 0 && $posts17 === []
   && $ligne((int) $r['envoi_id'])['statut'] === 'echec' && $ligne((int) $r['envoi_id'])['erreur'] === 'Espace suspendu : Impayé' && $conso($idZ) === 0);
$pdo->prepare("UPDATE wsm_ai_firmy SET etat = 'abonne', motif = '' WHERE id = ?")->execute([$idZ]);
// À la validation : la même vérification (tâche proposée avant la suspension).
$tid = $proposer($deux());
$pdo->prepare("UPDATE wsm_ai_firmy SET etat = 'suspendu', motif = 'Impayé' WHERE id = ?")->execute([$idS]);
$posts17 = [];
[$o, $msg] = wsm_ai_valider($pdo, wsm_ai_firma($pdo, $idS), $mS, $tid, 'approuver', '', '', [], [0, 1]);
$res = $tS($tid)['action']['resultats'] ?? [];
ok('I1 validation, entreprise suspendue : chaque ligne echec avec la cause, aucun POST', $posts17 === [] && ($res[0]['etat'] ?? '') === 'echec' && ($res[1]['etat'] ?? '') === 'echec'
   && ($res[0]['detail'] ?? '') === 'Espace suspendu : Impayé' && $o === false, [$res, $msg]);
$pdo->prepare("UPDATE wsm_ai_firmy SET etat = 'abonne', motif = '' WHERE id = ?")->execute([$idS]);
$fS = wsm_ai_firma($pdo, $idS);

// I2. idx : un 53 à la toute première prise est une collision (autre installation) : rien n'est parti, rien n'est débité.
[$fK, $pK, $mK, $cK] = $firme('abonne');
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
$rep17 = [200, ['error' => 53, 'message' => 'Nieunikalny parametr idx'], 'h'];
$posts17 = [];
$r = wsm_ai_smsc_programmer($pdo, $fK, $mK, $pK, 0, $cK, 'Collision');
$lK = $ligne((int) $r['envoi_id']);
ok('I2 53 à la première prise : echec, aucun débit, aucune panne', $r['etat'] === 'echec' && count($posts17) === 1 && $lK['statut'] === 'echec' && (int) $lK['essais'] === 1
   && $lK['erreur'] === 'Identifiant d\'envoi déjà utilisé chez SMSAPI : rien n\'est parti.' && $conso((int) $fK['id']) === 0 && $panneNotee() === 0, [$r, $lK]);
ok('I2 53 à la première prise : pas de journal sms_envoye', $journal17((int) $fK['id'], 'sms_envoye') === 0 && $journal17((int) $fK['id'], 'sms_echec') === 1);
// Après une première prise (réponse perdue), le 53 dit bien « déjà parti » : envoye, débité une fois.
$rep17 = [0, null, 'h'];
$r = wsm_ai_smsc_programmer($pdo, $fK, $mK, $pK, 0, $cK, 'Perdu puis doublon');
$rep17 = [200, ['error' => 53, 'message' => 'Nieunikalny parametr idx'], 'h'];
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
wsm_ai_smsc_pompe($pdo);
$lK = $ligne((int) $r['envoi_id']);
ok('I2 53 à la seconde prise : envoye, essais 2, débité une fois', $lK['statut'] === 'envoye' && (int) $lK['essais'] === 2 && $conso((int) $fK['id']) === 3, $lK);
$rep17 = $repOk17;

// I3. Panne : rien du texte de SMSAPI (polonais, aide, hôte) dans la ligne ni dans ce que voit le client ; traduit à l'affichage.
[$fQ, $pQ, $mQ, $cQ] = $firme('abonne');
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
$rep17 = [200, ['error' => 103, 'message' => 'Brak srodkow na koncie'], 'https://api.smsapi.pl'];
$posts17 = [];
$r = wsm_ai_smsc_programmer($pdo, $fQ, $mQ, $pQ, 0, $cQ, 'Panne');
$lQ = $ligne((int) $r['envoi_id']);
$vu = wsm_ai_smsc_etat($lQ)['detail'];
$brut = fn(string $x) => str_contains($x, 'Brak') || str_contains($x, 'kod') || str_contains($x, 'smsapi.pl') || str_contains($x, 'środków') || str_contains($x, '[');
ok('I3 panne (103) : la ligne garde un code neutre, pas le texte de SMSAPI', $lQ['statut'] === 'attente' && $lQ['erreur'] === 'attente:compte' && !$brut((string) $lQ['erreur']), $lQ['erreur']);
ok('I3 panne (103) : le détail relu est neutre', $vu === 'SMSAPI refuse l\'envoi pour le moment (compte) : nouvel essai automatique.' && !$brut($vu) && !$brut($r['detail']), [$vu, $r]);
$vuPl = wsm_ai_dans_langue('pl', fn() => wsm_ai_smsc_etat($lQ)['detail']);
$vuEn = wsm_ai_dans_langue('en', fn() => wsm_ai_smsc_etat($lQ)['detail']);
ok('I3 panne : traduit à l\'affichage (pl, en)', $vuPl === 'SMSAPI chwilowo odrzuca wysyłkę (konto): ponowna próba automatycznie.' && str_starts_with($vuEn, 'SMSAPI is refusing'), [$vuPl, $vuEn]);
$rep17 = [0, null, 'https://api.smsapi.pl'];
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
$r2 = wsm_ai_smsc_programmer($pdo, $fQ, $mQ, $pQ, 0, $cQ, 'Silence');
ok('I3 sans réponse : code neutre « attente:reseau », relu « ne répond pas »', $ligne((int) $r2['envoi_id'])['erreur'] === 'attente:reseau'
   && wsm_ai_smsc_etat($ligne((int) $r2['envoi_id']))['detail'] === 'SMSAPI ne répond pas : nouvel essai automatique.');
$rep17 = [200, ['error' => 13, 'message' => 'Numer odbiorcy nieprawidlowy'], 'https://api.smsapi.pl'];
$r3 = wsm_ai_smsc_programmer($pdo, $fQ, $mQ, $pQ, 0, $cQ, 'Numero');
$l3 = $ligne((int) $r3['envoi_id']);
ok('I3 refus d\'un numéro (13) : echec « SMS refusé par SMSAPI (code 13). », sans le texte de SMSAPI', $l3['statut'] === 'echec' && $l3['erreur'] === 'SMS refusé par SMSAPI (code 13).'
   && $r3['detail'] === 'SMS refusé par SMSAPI (code 13).' && !$brut((string) $l3['erreur']), $l3['erreur']);
ok('I3 refus : le journal ne porte pas non plus le texte de SMSAPI', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = " . (int) $fQ['id'] . " AND (detail LIKE '%Numer%' OR detail LIKE '%Brak%' OR detail LIKE '%smsapi.pl%')")->fetchColumn() === 0);
$pdo->prepare("UPDATE wsm_ai_sms_envois SET statut = 'echec' WHERE firma_id = ? AND statut = 'attente'")->execute([(int) $fQ['id']]);   // hors de la file pour la suite
// Le message de validation pendant une panne : « en attente », sans « à partir de 8 h ».
$rep17 = [200, ['error' => 103, 'message' => 'Brak srodkow'], 'h'];
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
$tid = $proposer($deux());
[$o, $msg] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'approuver', '', '', [], [0]);
$res = $tS($tid)['action']['resultats'] ?? [];
ok('I3 validation pendant une panne : « 1 en attente », sans heure, détail neutre', $msg === 'Approuvé : 0 SMS envoyé(s), 1 en attente, 1 gardé(s).' && ($res[0]['etat'] ?? '') === 'attente'
   && !$brut((string) ($res[0]['detail'] ?? '')), [$msg, $res]);
$pdo->prepare("UPDATE wsm_ai_sms_envois SET statut = 'echec' WHERE id = ?")->execute([(int) ($res[0]['envoi_id'] ?? 0)]);
$rep17 = $repOk17;

// I4. Une opération d'une API du client nommée « sms_envoyer » ou « fb_supprimer » n'est pas l'appel interne.
ok('I4 wsm_ai_appel_interne : op et api_id 0', wsm_ai_appel_interne(['op' => 'sms_envoyer', 'api_id' => 0], 'sms_envoyer') && !wsm_ai_appel_interne(['op' => 'sms_envoyer', 'api_id' => 7], 'sms_envoyer')
   && !wsm_ai_appel_interne(['op' => 'sms_envoyer'], 'sms_envoyer') && !wsm_ai_appel_interne(['op' => 'fb_supprimer', 'api_id' => 3], 'fb_supprimer') && !wsm_ai_appel_interne('x', 'sms_envoyer'));
$tid = $proposer([['api_id' => 999, 'api' => 'API du client', 'op' => 'sms_envoyer', 'methode' => 'POST', 'chemin' => '/sms', 'args' => ['contact_id' => $cS1, 'texte' => 'Bonjour {nom}']],
                  ['api_id' => 999, 'api' => 'API du client', 'op' => 'fb_supprimer', 'methode' => 'DELETE', 'chemin' => '/x', 'args' => ['page_ref' => 1, 'post_id' => 'p']]]);
$posts17 = [];
[$o, $msg] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'approuver');
$res = $tS($tid)['action']['resultats'] ?? [];
ok('I4 appel d\'API du client « sms_envoyer » : aucun POST SMSAPI, aucune ligne d\'envoi, traité comme une API (non exécuté)', $posts17 === []
   && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_envois WHERE tache_id = $tid")->fetchColumn() === 0
   && ($res[0]['detail'] ?? '') === 'Non exécuté : API ou opération retirée, désactivée ou non connectée.' && !isset($res[0]['etat'])
   && ($res[1]['detail'] ?? '') === 'Non exécuté : API ou opération retirée, désactivée ou non connectée.'
   && $msg === 'Approuvé : 0 appel(s) sur 2 exécuté(s) avec succès. Voir le détail des échecs ci-dessous.', [$msg, $res]);
$srcs = ['agenci.php' => (string) file_get_contents(dirname(__DIR__) . '/agenci.php'), 'agenci_api.php' => (string) file_get_contents(dirname(__DIR__) . '/agenci_api.php'),
         'agenci_pages_fb.php' => (string) file_get_contents(dirname(__DIR__) . '/agenci_pages_fb.php'), 'tache.php' => (string) file_get_contents(dirname(__DIR__, 3) . '/trooper/pages/tache.php')];
$nus = [];
foreach ($srcs as $n => $src) if (preg_match("/\\['op'\\] \\?\\? ''\\)? *(?:[!=]==|,) *(?:\\[)?'(?:sms_envoyer|fb_supprimer)'/", $src)) $nus[] = $n;
ok('I4 sources : plus aucun test du seul nom d\'opération (agenci, agenci_api, pages_fb, tache.php)', $nus === [], $nus);

// I5. SMSAPI pas réglé à la validation, entreprise réelle : la ligne attend, puis part une fois SMSAPI réglé.
$tid = $proposer($deux());
wsm_config_overlay(['smsapi' => ['token' => '']]);
$posts17 = [];
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
$avant17 = $conso($idS);
[$o, $msg] = wsm_ai_valider($pdo, $fS, $mS, $tid, 'approuver', '', '', [], [0]);
$res = $tS($tid)['action']['resultats'] ?? [];
ok('I5 validation, SMSAPI pas réglé : attente (jamais demo), aucun POST, aucune panne', ($res[0]['etat'] ?? '') === 'attente' && $posts17 === [] && $panneNotee() === 0
   && $msg === 'Approuvé : 0 SMS envoyé(s), 1 en attente, 1 gardé(s).' && $ligne((int) $res[0]['envoi_id'])['statut'] === 'attente', [$msg, $res]);
wsm_config_overlay(['smsapi' => ['token' => 'jeton-test']]);
wsm_ai_smsc_pompe($pdo);
ok('I5 SMSAPI réglé : l\'horloge l\'envoie, débit une fois', count($posts17) === 1 && $ligne((int) $res[0]['envoi_id'])['statut'] === 'envoye' && $conso($idS) === $avant17 + 3);
$srcR = (string) file_get_contents(dirname(__DIR__, 3) . '/trooper/README.md');
ok('I5 README : SMSAPI pas réglé = en attente, plus « Démonstration »', str_contains($srcR, 'Tant que SMSAPI n\'est pas réglé, la') && !str_contains($srcR, '(ou tant que SMSAPI n\'est'));

// I6. Le plafond mensuel de l'entreprise (budget_global) : la ligne échoue, rien ne part, rien n'est débité.
[$fG, $pG, $mG, $cG] = $firme('abonne');
$idG = (int) $fG['id'];
$pdo->prepare("UPDATE wsm_ai_firmy SET budget_global = 2 WHERE id = ?")->execute([$idG]);
$posts17 = [];
$r = wsm_ai_smsc_programmer($pdo, wsm_ai_firma($pdo, $idG), $mG, $pG, 0, $cG, 'Plafond');
ok('I6 plafond de l\'entreprise (2 < 3 crédits) : echec avec la raison, aucun POST, aucun débit', $r['etat'] === 'echec' && $r['detail'] === 'Le plafond mensuel fixé pour votre entreprise est atteint.'
   && $posts17 === [] && $conso($idG) === 0 && $ligne((int) $r['envoi_id'])['statut'] === 'echec', $r);
$pdo->prepare("UPDATE wsm_ai_firmy SET budget_global = 3 WHERE id = ?")->execute([$idG]);
$r = wsm_ai_smsc_programmer($pdo, wsm_ai_firma($pdo, $idG), $mG, $pG, 0, $cG, 'Juste');
$r2 = wsm_ai_smsc_programmer($pdo, wsm_ai_firma($pdo, $idG), $mG, $pG, 0, $cG, 'De trop');
ok('I6 plafond à 3 : le premier part, le second échoue', $r['etat'] === 'envoye' && $r2['etat'] === 'echec' && $r2['detail'] === 'Le plafond mensuel fixé pour votre entreprise est atteint.'
   && count($posts17) === 1 && $conso($idG) === 3, [$r, $r2]);

// I7. L'opposition survit à l'effacement.
ok('I7 table des oppositions', wsm_table_exists($pdo, 'wsm_ai_sms_oppositions') && in_array('essais', wsm_table_columns($pdo, 'wsm_ai_sms_envois'), true));
[$fW, $pW, $mW, $cW] = $firme('abonne');
$idW = (int) $fW['id'];
$telW = (string) wsm_ai_smsc_contact($pdo, $idW, $cW)['telephone'];
$opp = fn(int $f) => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_oppositions WHERE firma_id = $f")->fetchColumn();
wsm_ai_smsc_stop($pdo, (string) wsm_ai_smsc_contact($pdo, $idW, $cW)['stop_code']);
[$o] = wsm_ai_smsc_effacer($pdo, $fW, $mW, $cW);
$empW = $pdo->query("SELECT empreinte FROM wsm_ai_sms_oppositions WHERE firma_id = $idW")->fetchColumn();
ok('I7 STOP puis effacé : contact effacé, une opposition (empreinte, jamais le numéro)', $o === true && wsm_ai_smsc_contact($pdo, $idW, $cW) === null && $opp($idW) === 1
   && $empW === hash('sha256', $idW . '|' . $telW) && !str_contains((string) $empW, ltrim($telW, '+')), $empW);
[$o, $msg] = wsm_ai_smsc_enregistrer($pdo, $fW, $mW, $base);
ok('I7 ré-ajout avec l\'accord ordinaire : refusé, aucun contact', $o === false && str_contains($msg, 'Nouvel accord explicite') && $cnt($idW) === 0 && $opp($idW) === 1, $msg);
[$o, , $cW2] = wsm_ai_smsc_enregistrer($pdo, $fW, $mW, ['reinscrire' => true] + $base);
ok('I7 ré-ajout avec « Nouvel accord explicite » : accepté, envoyable, opposition levée', $o === true && $cW2 > 0 && wsm_ai_smsc_envoyable(wsm_ai_smsc_contact($pdo, $idW, $cW2)) && $opp($idW) === 0);
[$o] = wsm_ai_smsc_effacer($pdo, $fW, $mW, $cW2);
ok('I7 effacer un contact actif (jamais désinscrit) : aucune opposition', $o === true && $opp($idW) === 0);
[$o] = wsm_ai_smsc_enregistrer($pdo, $fW, $mW, $base);
ok('I7 et il revient avec l\'accord ordinaire', $o === true && $cnt($idW) === 1);
[, , $cW3] = wsm_ai_smsc_enregistrer($pdo, $fW, $mW, ['telephone' => '+48 602 000 333'] + $base);
wsm_ai_smsc_desinscrire($pdo, $fW, $mW, $cW3);
wsm_ai_smsc_effacer($pdo, $fW, $mW, $cW3);
[$o] = wsm_ai_smsc_enregistrer($pdo, $fA, $mA, ['telephone' => '+48 602 000 333'] + $base);
ok('I7 l\'opposition est propre à l\'entreprise : une autre entreprise peut l\'ajouter avec son accord', $o === true && $opp($idW) === 1);
$e = wsm_ai_export($pdo, $idW);
ok('I7 export : pas de table d\'oppositions (des empreintes, pas des données lisibles)', !isset($e['oppositions_sms']) && !str_contains(json_encode($e), (string) $pdo->query("SELECT empreinte FROM wsm_ai_sms_oppositions WHERE firma_id = $idW")->fetchColumn()));
$autres = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_oppositions WHERE firma_id <> $idW")->fetchColumn();
[$o] = wsm_ai_purger($pdo, $idW, 'test', 'test');
ok('I7 purge de l\'entreprise : ses oppositions effacées, celles des autres restent', $o === true && $opp($idW) === 0 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_oppositions WHERE firma_id <> $idW")->fetchColumn() === $autres);

// M1. Envoyé mais le débit n'a pas pu s'écrire : journal sms_debit_echec avec l'envoi, pour le rapprochement.
[$fD1, $pD1, $mD1, $cD1] = $firme('abonne');
$posts17 = [];
$pendant17 = function () use ($pdo) { $pdo->exec("ALTER TABLE wsm_ai_conso RENAME TO wsm_ai_conso_cache"); };
try { $r = wsm_ai_smsc_programmer($pdo, $fD1, $mD1, $pD1, 0, $cD1, 'Debit'); }
finally { $pdo->exec("ALTER TABLE wsm_ai_conso_cache RENAME TO wsm_ai_conso"); }
ok('M1 débit en erreur : envoye, journal sms_debit_echec « envoi #<id> »', $r['etat'] === 'envoye' && count($posts17) === 1 && $conso((int) $fD1['id']) === 0
   && $journal17((int) $fD1['id'], 'sms_debit_echec', 'envoi #' . $r['envoi_id'] . '%') === 1, $r);
ok('M1 libellé de journal sms_debit_echec (TR_JOURNAL)', str_contains((string) file_get_contents(dirname(__DIR__, 3) . '/trooper/lib.php'), "'sms_debit_echec' => 'Débit d\\'un SMS non écrit'"));

// M3. Après le débit d'un SMS, les alertes de budget, comme après une tâche.
$pl = wsm_ai_budget($pdo, $fS, $pS)['plafond'];
[$fB8, $pB8, $mB8, $cB8] = $firme('abonne', 0, (int) ceil($pl * 0.8) - 1);
$r = wsm_ai_smsc_programmer($pdo, $fB8, $mB8, $pB8, 0, $cB8, 'Alerte');
ok('M3 le SMS fait passer 80 % : journal budget_80', $pl > 10 && $r['etat'] === 'envoye' && $journal17((int) $fB8['id'], 'budget_80') === 1, [$pl, $r]);

wsm_ai_transport(fn(array $b) => [0, null]);
wsm_sms_teraz(0);
wsm_sms_transport(fn($m, $p, $a) => [0, null, '']);
wsm_config_overlay(['smsapi' => ['token' => '', 'nadawca' => ''], 'anthropic_api_key' => '']);

echo "\n$pass réussis, $fail échoués\n";
exit($fail ? 1 : 0);
