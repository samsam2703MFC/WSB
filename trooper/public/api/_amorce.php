<?php
// Chaque page de l'API commence ici. Le code serveur : src/tout.php, deux niveaux au-dessus de public/api/.
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/tout.php';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
tr_garde_annoncer();   // garde journal (un diagnostic) : une ligne au journal du serveur
// Le client de la requête (src/client.php), avant toute autre requête et pour toutes les pages (la connexion comprise) :
// celui de la session du cookie (src/session.php) ; sans session valable, 401 {"connexion": true}, qu'il y ait un client
// ou dix (lot 3 : plus de porte, plus de repli « client unique »), sauf pour la page de connexion
// (TR_CONNEXION_SANS_CLIENT, qu'elle seule pose, L2-R18) : elle tourne alors sans client et le fixe quand la personne a
// choisi son compte. Chaque échec se dit pour ce qu'il est, sans détail : le client refusé (403), la base ou sa
// configuration (503), le reste (500).
try { tr_client_de_la_requete(defined('TR_CONNEXION_SANS_CLIENT')); }
catch (TrClientRefuse $e) { tr_erreur('client absent ou suspendu', 403); }
catch (RuntimeException $e) { error_log('trooper client : ' . tr_sans_secret($e->getMessage())); tr_erreur('base de données indisponible', 503); }
catch (Throwable $e) { error_log('trooper client : ' . tr_sans_secret($e->getMessage())); tr_erreur('erreur du serveur', 500); }
// Qui parle : la personne de la session (lot 3 : un code SMS, puis le choix du compte). Sans session : 401, toujours.
// Une page marquée TR_PDG_SEUL refuse les autres.
if (!defined('TR_SANS_GARDE')) {
    try {
        $s = tr_session();
        if ($s === null) tr_json(['erreur' => 'connexion exigée', 'connexion' => true], 401);
        $moi = tr_personne($s['personne_id']);
        if ($moi === null) tr_json(['erreur' => 'connexion exigée', 'connexion' => true], 401);
        tr_moi_poser($moi);
    } catch (RuntimeException $e) { error_log('trooper garde : ' . tr_sans_secret($e->getMessage())); tr_erreur('base de données indisponible', 503); }
    catch (Throwable $e) { error_log('trooper garde : ' . tr_sans_secret($e->getMessage())); tr_erreur('erreur du serveur', 500); }
    if (defined('TR_PDG_SEUL') && !tr_est_pdg()) tr_erreur('réservé au siège', 403);
}
