<?php
// Chaque page de l'API commence ici. Le code serveur : src/tout.php, deux niveaux au-dessus de public/api/.
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/tout.php';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
// Qui parle (29/11/2026, src/session.php) : la session de connexion par l'ERP, s'il y en a une. Sinon :
//  - avant l'ouverture (acces.ouvert = 0), comme avant : le PDG (connexion du siège exigée si TROOPER_CONNEXION=1) ;
//  - après, une connexion est exigée : la session de l'ERP, ou le cookie du siège du cockpit (le PDG).
// Une page marquée TR_PDG_SEUL refuse les autres ; TR_AUTH_REELLE (le back office) exige une vraie connexion, même avant
// l'ouverture.
if (!defined('TR_SANS_GARDE')) {
    try {
        $moi = tr_session_ouvrir();
        $siege = tr_siege_valide();
        if (defined('TR_AUTH_REELLE') && !$moi && !$siege) tr_json(['erreur' => 'connexion', 'connexion' => true], 401);
        if (!$moi && !$siege && (tr_acces_ouvert() || !tr_connecte())) tr_json(['erreur' => 'connexion', 'connexion' => true], 401);
    } catch (Throwable $e) { error_log('trooper garde : ' . $e->getMessage()); tr_erreur('base de données indisponible', 503); }
    if (defined('TR_PDG_SEUL') && !tr_est_pdg()) tr_erreur('réservé au siège', 403);
}
