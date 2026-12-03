<?php
// ============================================================================
//  zegar.php — les petites tâches de chaque minute, SANS la file marketing.
//
//  kolejka.php envoie les newsletters et les campagnes SMS ; elle n'est pas
//  planifiée sur le nouveau serveur, et l'allumer enverrait d'un coup ce qui
//  attendrait dans la file de chaque boutique — une décision à part. Ici,
//  seulement ce qui ne part vers personne sans qu'on l'ait demandé :
//   · le cours NBP de l'euro (kurs.php), redemandé toutes les six heures ;
//   · les rappels « Umów rozmowę » (rozmowy.php), 5 minutes avant chaque
//     appel que l'équipe a fixé.
//
//  LIGNE DE COMMANDE UNIQUEMENT (404 depuis un navigateur). Lancé chaque
//  minute pour chaque boutique par « wsm zegar --toutes » (/etc/cron.d).
//  Deux passages ne se chevauchent jamais (verrou de fichier).
// ============================================================================
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/db.php';

$uid = function_exists('posix_geteuid') ? (string) posix_geteuid() : get_current_user();
$verrou = @fopen(sys_get_temp_dir() . '/wsm-zegar-' . md5(__DIR__ . '|' . (string) getenv('WSM_CONFIG_FILE')) . '-' . $uid . '.lock', 'c');
if (!$verrou) { echo "zegar: nie można utworzyć pliku blokady\n"; exit(1); }
if (!flock($verrou, LOCK_EX | LOCK_NB)) exit(0);

$pdo = wsm_bootstrap();

try {
    require_once __DIR__ . '/kurs.php';
    [$okK, $msgK] = wsm_kurs_odswiez($pdo);
    if (!$okK || $msgK !== 'kurs aktualny') echo 'zegar: kurs EUR — ' . $msgK . "\n";
} catch (Throwable $e) {
    echo 'zegar: kurs EUR — ' . $e->getMessage() . "\n";
}

try {
    require_once __DIR__ . '/rozmowy.php';
    $n = wsm_rozmowy_pompa($pdo);
    if ($n) echo 'zegar: rozmowy — przypomnienia ' . $n . "\n";
} catch (Throwable $e) {
    echo 'zegar: rozmowy — ' . $e->getMessage() . "\n";
}
// Les agents IA (boutique Trooper) : fins d'essai, purges, validations
// expirées, automatisations. Seulement là où le module est installé.
try {
    if (is_file(__DIR__ . '/agenci.php')) {
        require_once __DIR__ . '/agenci.php';
        if (wsm_ai_installe($pdo)) {
            $n = array_filter(wsm_ai_zegar($pdo));
            if ($n) echo 'zegar: agenci — ' . implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($n), $n)) . "\n";
        }
    }
} catch (Throwable $e) {
    echo 'zegar: agenci — ' . $e->getMessage() . "\n";
}
flock($verrou, LOCK_UN);
