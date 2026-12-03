<?php
// ============================================================================
//  e2e_marques.php, le socle marques et magasins de Trooper.
//  Base SQLite temporaire. Usage : php tests/e2e_marques.php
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

$mails = [];
wsm_mail_transport(function (array $m) use (&$mails) { $mails[] = $m; return [true, '']; });
$lien = function (string $email) use (&$mails): string {
    for ($i = count($mails) - 1; $i >= 0; $i--) {
        if ($mails[$i]['to'] === $email && preg_match('#[?&]j=([a-f0-9]{48})#', $mails[$i]['body'], $m)) return $m[1];
    }
    return '';
};

wsm_ai_pret($pdo);
$racine = dirname(__DIR__, 4);
$base = "$racine/webshops/trooper-agents/katalog";
$k = json_decode((string) file_get_contents("$base/katalog.json"), true);
$b = wsm_katalog_import($pdo, $k, $base);
ok('catalogue Trooper importé', !empty($b['ok']), $b);

echo "webshop, end-to-end marques et magasins (Trooper)\n\n";

echo "-- 1. migration --\n";
// Un client « d'avant » : marque_id = 0, ton rempli.
$pdo->exec("UPDATE wsm_ai_firmy SET marque_id = 0");
$id0 = wsm_ai_firma_creer($pdo, 'Boulangerie Ancienne', 'ancienne@exemple.test', 'essai');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = 0, ton = ? WHERE id = ?")->execute(['vouvoiement, chaleureux', $id0]);
$n = wsm_ai_marques_migrer($pdo);
$f0 = wsm_ai_firma($pdo, $id0); $m0 = wsm_ai_marque_de($pdo, $f0);
ok('migration : une marque à son nom, dont il est propriétaire', $n >= 1 && $m0['nom'] === 'Boulangerie Ancienne' && wsm_ai_marque_proprietaire($m0, $f0));
ok('migration : le ton passe dans la charte', wsm_ai_charte($pdo, (int) $m0['id'])['ton'] === 'vouvoiement, chaleureux');
ok('migration idempotente', wsm_ai_marques_migrer($pdo) === 0);
$id1 = wsm_ai_firma_creer($pdo, 'Studio Neuf', 'neuf@exemple.test', 'en_attente');
ok('un nouveau client reçoit sa marque', ($m1 = wsm_ai_marque_de($pdo, wsm_ai_firma($pdo, $id1))) !== null && $m1['origine'] === 'client');
ok('sa marque est provisoire tant qu\'il est seul', wsm_ai_marque_provisoire($pdo, $m1));

echo "\n-- 1b. rattachement, supprimés, marque 0 --\n";
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id = ?")->execute([(int) $m1['id'], $id0]);
ok('deux clients : la marque n\'est plus provisoire', !wsm_ai_marque_provisoire($pdo, $m1));
ok('wsm_ai_marque_clients liste les deux', count(wsm_ai_marque_clients($pdo, (int) $m1['id'])) === 2);
$pdo->prepare("UPDATE wsm_ai_firmy SET donnees = 'supprimees' WHERE id = ?")->execute([$id0]);
ok('un client supprimé n\'est pas listé', count(wsm_ai_marque_clients($pdo, (int) $m1['id'])) === 1);
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = 0 WHERE id = ?")->execute([$id0]);
ok('migration : ignore les clients supprimés', wsm_ai_marques_migrer($pdo) === 0);
ok('marque_de : null sans marque', wsm_ai_marque_de($pdo, wsm_ai_firma($pdo, $id0)) === null);
ok('marque inconnue : null', wsm_ai_marque($pdo, 999999) === null);
ok('charte vide : chaînes vides', wsm_ai_charte($pdo, 999999)['ton'] === '');

echo "\n-- 2. magasins --\n";
$idFr = wsm_ai_firma_creer($pdo, 'Franchiseur Test', 'fr@atelier.test', 'essai');
$idA = wsm_ai_firma_creer($pdo, 'Franchisé A', 'a@atelier.test', 'essai');
$idB = wsm_ai_firma_creer($pdo, 'Franchisé B', 'b@atelier.test', 'essai');
$idInd = wsm_ai_firma_creer($pdo, 'Indépendant', 'ind@atelier.test', 'essai');
$marqueId = wsm_ai_marque_creer($pdo, 'L\'Atelier test', $idFr, 'client');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id IN (?,?,?)")->execute([$marqueId, $idFr, $idA, $idB]);
$franchiseur = wsm_ai_firma($pdo, $idFr); $fA = wsm_ai_firma($pdo, $idA); $fB = wsm_ai_firma($pdo, $idB); $ind = wsm_ai_firma($pdo, $idInd);
$mFr = wsm_ai_membre($pdo, $idFr, 'fr@atelier.test');
$mA = wsm_ai_membre($pdo, $idA, 'a@atelier.test');
$mB = wsm_ai_membre($pdo, $idB, 'b@atelier.test');
$mInd = wsm_ai_membre($pdo, $idInd, 'ind@atelier.test');
wsm_ai_membre_enregistrer($pdo, $ind, $mInd, 'collab@atelier.test', 'Collab', 'collaborateur', [], false);
$collabInd = wsm_ai_membre($pdo, $idInd, 'collab@atelier.test');

[$ok, , $lille] = wsm_ai_magasin_enregistrer($pdo, $franchiseur, $mFr, ['nom' => 'Lille', 'firma_id' => $fA['id']]);
ok('le franchiseur crée un magasin et le confie à A', $ok && wsm_ai_magasin($pdo, $fA, $lille) !== null);
ok('B ne voit pas le magasin de A', wsm_ai_magasin($pdo, $fB, $lille) === null && wsm_ai_magasins($pdo, $fB) === []);
ok('le franchiseur voit tous les magasins de sa marque', count(wsm_ai_magasins($pdo, $franchiseur)) === 1);
ok('chaque ligne porte le nom de l\'exploitant', wsm_ai_magasins($pdo, $franchiseur)[0]['exploitant_nom'] === 'Franchisé A');
[$ok2] = wsm_ai_magasin_enregistrer($pdo, $fA, $mA, ['nom' => 'Pirate']);
ok('un franchisé ne crée pas de magasin sur une marque possédée', !$ok2);
[$ok3] = wsm_ai_magasin_enregistrer($pdo, $fA, $mA, ['nom' => 'Lille', 'horaires' => '7h-19h', 'firma_id' => $fB['id']], $lille);
ok('A modifie les horaires de son magasin, pas son exploitant', $ok3 && (int) wsm_ai_magasin($pdo, $fA, $lille)['firma_id'] === (int) $fA['id']
    && wsm_ai_magasin($pdo, $fA, $lille)['horaires'] === '7h-19h');
[$ok4] = wsm_ai_magasin_enregistrer($pdo, $fA, $mA, ['nom' => 'Renommé'], $lille);
ok('A ne renomme pas le magasin', $ok4 && wsm_ai_magasin($pdo, $fA, $lille)['nom'] === 'Lille');
ok('B ne modifie pas le magasin de A', !wsm_ai_magasin_enregistrer($pdo, $fB, $mB, ['nom' => 'Lille', 'horaires' => 'x'], $lille)[0]);
ok('le franchiseur ne confie qu\'à un client de sa marque', !wsm_ai_magasin_enregistrer($pdo, $franchiseur, $mFr, ['nom' => 'Gand', 'firma_id' => $ind['id']])[0]);
[$okn, , $nonConfie] = wsm_ai_magasin_enregistrer($pdo, $franchiseur, $mFr, ['nom' => 'Roubaix', 'firma_id' => 0]);
ok('le franchiseur crée un magasin non confié', $okn && (int) wsm_ai_magasin($pdo, $franchiseur, $nonConfie)['firma_id'] === 0);
ok('nom requis, 2 caractères au moins', !wsm_ai_magasin_enregistrer($pdo, $franchiseur, $mFr, ['nom' => 'X'])[0]);
[$ok5] = wsm_ai_magasin_enregistrer($pdo, $ind, $mInd, ['nom' => 'Atelier Gand']);
ok('un indépendant crée son magasin', $ok5 && count(wsm_ai_magasins($pdo, $ind)) === 1);
ok('un collaborateur ne crée rien', !wsm_ai_magasin_enregistrer($pdo, $ind, $collabInd, ['nom' => 'X'])[0]);
ok('le franchiseur ne voit pas les magasins de l\'indépendant', count(wsm_ai_magasins($pdo, $franchiseur)) === 2);
$gand = (int) wsm_ai_magasins($pdo, $ind)[0]['id'];
ok('A ne supprime pas son magasin', !wsm_ai_magasin_supprimer($pdo, $fA, $mA, $lille)[0]);
ok('l\'indépendant ne supprime pas celui d\'un autre', !wsm_ai_magasin_supprimer($pdo, $ind, $mInd, $lille)[0]);
$pdo->prepare("INSERT INTO wsm_ai_medias (marque_id, firma_id, magasin_id, portee) VALUES (?,?,?, 'magasin')")->execute([$marqueId, $idA, $nonConfie]);
[$okm, $msgm] = wsm_ai_magasin_supprimer($pdo, $franchiseur, $mFr, $nonConfie);
ok('suppression refusée si des médias y sont rattachés', !$okm && stripos($msgm, 'média') !== false, $msgm);
$pdo->exec("DELETE FROM wsm_ai_medias");
ok('le franchiseur supprime un magasin', wsm_ai_magasin_supprimer($pdo, $franchiseur, $mFr, $nonConfie)[0] && wsm_ai_magasin($pdo, $franchiseur, $nonConfie) === null);
ok('l\'indépendant supprime le sien', wsm_ai_magasin_supprimer($pdo, $ind, $mInd, $gand)[0] && wsm_ai_magasins($pdo, $ind) === []);
[$okc, , $viaConsole] = wsm_ai_magasin_console($pdo, $marqueId, ['nom' => 'Tours', 'firma_id' => $idB], 0, 'support@trooper.test');
ok('la console crée un magasin et le journalise', $okc && wsm_ai_magasin($pdo, $fB, $viaConsole) !== null
    && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE action = 'magasin_cree'")->fetchColumn() >= 3);
ok('la console refuse un exploitant hors marque', !wsm_ai_magasin_console($pdo, $marqueId, ['nom' => 'Tours', 'firma_id' => $idInd], 0, 'support@trooper.test')[0]);

echo "\n" . ($fail ? "✗ $fail échec(s), $pass réussite(s)\n" : "✓ $pass vérifications, toutes vertes\n");
exit($fail ? 1 : 0);
