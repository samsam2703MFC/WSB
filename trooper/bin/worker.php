<?php
// Trooper — un sous-agent, dans son propre processus (lancé par l'ordonnanceur), ou une tâche de fond.
//   TROOPER_CONFIG=/srv/trooper/config.php php worker.php <mission>             le client de la mission (lot 2)
//   TROOPER_CONFIG=/srv/trooper/config.php php worker.php <tache> [<client>]    rapports sans client : chaque client actif
//                                                                               (le cron) ; mots, diag, visuel : le client exigé
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require is_file(__DIR__ . '/lib/tout.php') ? __DIR__ . '/lib/tout.php' : dirname(__DIR__) . '/src/tout.php';
set_time_limit(0);
ignore_user_abort(true);
$a = (string) ($argv[1] ?? '');
if (ctype_digit($a)) {
    if (!tr_worker_client((int) $a)) exit(1);   // mission sans client, ou client absent ou suspendu : déjà en erreur
    tr_worker((int) $a);
    exit(0);
}
[$sortie, $erreurs] = tr_tache_cli($a, (string) ($argv[2] ?? ''));
foreach ($sortie as $l) echo $l, "\n";
foreach ($erreurs as $l) fwrite(STDERR, $l . "\n");
exit($erreurs ? 1 : 0);
