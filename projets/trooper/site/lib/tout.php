<?php
// Trooper — tout le code serveur, dans l'ordre.
declare(strict_types=1);
defined('TROOPER') || define('TROOPER', 1);
date_default_timezone_set('Europe/Warsaw');
require_once __DIR__ . '/base.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/caractere.php';
require_once __DIR__ . '/claude.php';
require_once __DIR__ . '/depots.php';
require_once __DIR__ . '/outils.php';
require_once __DIR__ . '/agent.php';
require_once __DIR__ . '/missions.php';
require_once __DIR__ . '/voix.php';
