<?php
// Chaque page de l'API commence ici. Le code serveur : src/tout.php, deux niveaux au-dessus de public/api/.
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/tout.php';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
tr_garde_annoncer();   // garde journal (un diagnostic) : une ligne au journal du serveur
// Le client de la requête (lot 2, src/client.php), avant toute autre requête et pour toutes les pages (la connexion
// comprise) : celui de la session ; sans session, le seul client de la plateforme s'il est actif (tr_client_seul ; deux
// clients, l'un suspendu : aucun) ; sinon 401 {"connexion": true}, sauf pour la page de connexion
// (TR_CONNEXION_SANS_CLIENT, qu'elle seule pose, L2-R18) : elle tourne alors sans client et le fixe quand elle a trouvé
// la personne. Chaque échec se dit pour ce qu'il est, sans détail : le client refusé (403), la base ou sa configuration
// (503), le reste (500).
try { tr_client_de_la_requete(defined('TR_CONNEXION_SANS_CLIENT')); }
catch (TrClientRefuse $e) { tr_erreur('client absent ou suspendu', 403); }
catch (RuntimeException $e) { error_log('trooper client : ' . tr_sans_secret($e->getMessage())); tr_erreur('base de données indisponible', 503); }
catch (Throwable $e) { error_log('trooper client : ' . tr_sans_secret($e->getMessage())); tr_erreur('erreur du serveur', 500); }
// Qui parle (29/11/2026, src/session.php) : la session de connexion par l'ERP, s'il y en a une. Sinon :
//  - avant l'ouverture (acces.ouvert = 0) : le dirigeant du client (tr_dirigeant, une vraie personne), derrière la
//    porte provisoire d'Apache (REMOTE_USER) seulement ;
//  - après, une session de l'ERP est exigée : la porte ne dit plus qui parle (R35, tr_vraie_connexion).
// Ni session ni porte : 401, toujours (lot 2, tâche 5 : fermé par défaut). Une page marquée TR_PDG_SEUL refuse les autres.
if (!defined('TR_SANS_GARDE')) {
    try {
        $moi = tr_session_ouvrir();
        if (!tr_vraie_connexion()) tr_json(['erreur' => 'connexion', 'connexion' => true], 401);
        if ($moi === null) tr_moi_poser(tr_dirigeant());
    } catch (TrSansDirigeant $e) { error_log('trooper garde : ' . tr_sans_secret($e->getMessage())); tr_erreur('erreur du serveur', 500); }
    catch (RuntimeException $e) { error_log('trooper garde : ' . tr_sans_secret($e->getMessage())); tr_erreur('base de données indisponible', 503); }
    catch (Throwable $e) { error_log('trooper garde : ' . tr_sans_secret($e->getMessage())); tr_erreur('erreur du serveur', 500); }
    if (defined('TR_PDG_SEUL') && !tr_est_pdg()) tr_erreur('réservé au siège', 403);
}
