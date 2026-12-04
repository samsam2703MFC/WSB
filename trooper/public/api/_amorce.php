<?php
// Chaque page de l'API commence ici. Le code serveur : src/tout.php, deux niveaux au-dessus de public/api/.
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/tout.php';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
// Le client de la requête (lot 2, src/client.php), avant toute autre requête et pour toutes les pages (la connexion
// comprise) : celui de la session ; sans session, le seul client actif ; sinon 401 {"connexion": true}.
try { tr_client_de_la_requete(); }
catch (Throwable $e) { error_log('trooper client : ' . $e->getMessage()); tr_erreur('base de données indisponible', 503); }
// Qui parle (29/11/2026, src/session.php) : la session de connexion par l'ERP, s'il y en a une. Sinon :
//  - avant l'ouverture (acces.ouvert = 0), comme avant : le PDG (derrière la porte provisoire d'Apache, REMOTE_USER) ;
//  - après, une session de l'ERP est exigée : la porte ne dit plus qui parle (R35, tr_vraie_connexion), 401.
// Une page marquée TR_PDG_SEUL refuse les autres ; TR_AUTH_REELLE (le back office) exige une vraie connexion, même avant
// l'ouverture.
if (!defined('TR_SANS_GARDE')) {
    try {
        $moi = tr_session_ouvrir();
        $vraie = tr_vraie_connexion();
        if (defined('TR_AUTH_REELLE') && !$vraie) tr_json(['erreur' => 'connexion', 'connexion' => true], 401);
        if (!$vraie && (tr_acces_ouvert() || !tr_connecte())) tr_json(['erreur' => 'connexion', 'connexion' => true], 401);
    } catch (Throwable $e) { error_log('trooper garde : ' . $e->getMessage()); tr_erreur('base de données indisponible', 503); }
    if (defined('TR_PDG_SEUL') && !tr_est_pdg()) tr_erreur('réservé au siège', 403);
}
