<?php
// Trooper — tout le code serveur, dans l'ordre.
declare(strict_types=1);
defined('TROOPER') || define('TROOPER', 1);
date_default_timezone_set('UTC');   // puis fuseau_defaut du serveur (tr_config), puis celui du client fixé (tr_client_fixer)
require_once __DIR__ . '/secrets.php';
require_once __DIR__ . '/base.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/langues.php';
require_once __DIR__ . '/client.php';
require_once __DIR__ . '/connexions.php';
require_once __DIR__ . '/api_manuelle.php';
require_once __DIR__ . '/maison.php';
require_once __DIR__ . '/theme.php';
require_once __DIR__ . '/acces.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/connexion_sms.php';
require_once __DIR__ . '/exploitants.php';
require_once __DIR__ . '/caractere.php';
require_once __DIR__ . '/personnalisation.php';
require_once __DIR__ . '/bienvenue.php';
require_once __DIR__ . '/postes_v0.php';
require_once __DIR__ . '/formation_postes.php';
require_once __DIR__ . '/rapports.php';
require_once __DIR__ . '/rapports_cockpit.php';
require_once __DIR__ . '/controles_auto.php';
require_once __DIR__ . '/jauges.php';
require_once __DIR__ . '/claude.php';
require_once __DIR__ . '/depots.php';
require_once __DIR__ . '/outils.php';
require_once __DIR__ . '/agent.php';
require_once __DIR__ . '/missions.php';
require_once __DIR__ . '/voix.php';
require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/facebook.php';
require_once __DIR__ . '/visuel.php';
require_once __DIR__ . '/mediatheque.php';
require_once __DIR__ . '/credit.php';
require_once __DIR__ . '/conso.php';
