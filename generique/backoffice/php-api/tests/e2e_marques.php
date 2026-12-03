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

echo "\n-- 2. rattachement, supprimés, marque 0 --\n";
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

echo "\n" . ($fail ? "✗ $fail échec(s), $pass réussite(s)\n" : "✓ $pass vérifications, toutes vertes\n");
exit($fail ? 1 : 0);
