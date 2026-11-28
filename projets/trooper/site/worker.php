<?php
// Trooper — un sous-agent, dans son propre processus (lancé par l'ordonnanceur).
//   TROOPER_CONFIG=/srv/webshops/projets/trooper/config.php php worker.php <id>
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib/tout.php';
set_time_limit(0);
ignore_user_abort(true);
tr_worker((int) ($argv[1] ?? 0));
