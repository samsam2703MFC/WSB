<?php
// Chaque page de l'API commence ici. Le code serveur : lib/ à côté (WSB) ou trooper/src/ (consultant_BO).
declare(strict_types=1);
require is_file(dirname(__DIR__) . '/lib/tout.php') ? dirname(__DIR__) . '/lib/tout.php' : dirname(__DIR__, 3) . '/src/tout.php';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
// Le cockpit : connexion du siège exigée (sauf pour se connecter).
if (!defined('TR_SANS_GARDE')) {
    try { $ok = tr_connecte(); } catch (Throwable $e) { error_log('trooper garde : ' . $e->getMessage()); tr_erreur('base de données indisponible', 503); }
    if (!$ok) tr_json(['erreur' => 'connexion', 'connexion' => true], 401);
}
