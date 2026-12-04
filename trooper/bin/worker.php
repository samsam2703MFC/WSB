<?php
// Trooper — un sous-agent, dans son propre processus (lancé par l'ordonnanceur).
//   WSB : TROOPER_CONFIG=/srv/webshops/projets/trooper/config.php php worker.php <id>
//   consultant_BO : php trooper/bin/worker.php <id> (la base et les clés du cockpit)
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require is_file(__DIR__ . '/lib/tout.php') ? __DIR__ . '/lib/tout.php' : dirname(__DIR__) . '/src/tout.php';
set_time_limit(0);
ignore_user_abort(true);
$a = (string) ($argv[1] ?? '');
if (ctype_digit($a)) tr_worker((int) $a); else echo tr_tache($a), "\n";
