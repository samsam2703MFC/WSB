<?php
// Chaque page de l'API commence ici. Le code serveur : src/tout.php, deux niveaux au-dessus de public/api/.
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/src/tout.php';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
tr_garde_annoncer();   // garde journal (un diagnostic) : une ligne au journal du serveur
// Le client de la requête (src/client.php), avant toute autre requête et pour toutes les pages (la connexion comprise) :
// celui de la session du cookie (src/session.php) ; sans session valable, 401 {"connexion": true}, qu'il y ait un client
// ou dix (lot 3 : plus de porte, plus de repli « client unique »), sauf pour la page de connexion
// (TR_CONNEXION_SANS_CLIENT, qu'elle seule pose, L2-R18) : elle tourne alors sans client et le fixe quand la personne a
// choisi son compte. Chaque échec se dit pour ce qu'il est, sans détail : le client refusé (403), la base ou sa
// configuration (503), le reste (500).
// La console de l'exploitant (TR_CONSOLE, public/api/console.php, lot 3, Task 2) ne lit aucune session d'un client et
// n'en fixe aucun : elle a la sienne (cookie trooper_console, src/exploitants.php), qu'elle vérifie elle-même.
// Le thème (TR_THEME_SANS_SESSION, public/api/theme.php, manifest.php, fichier.php, lot 3, Task 6) se lit aussi sans
// session : le thème Trooper par défaut (l'écran de connexion), aucun fichier.
if (defined('TR_CONSOLE')) return;
try { tr_client_de_la_requete(defined('TR_CONNEXION_SANS_CLIENT') || defined('TR_THEME_SANS_SESSION')); }
catch (TrClientRefuse $e) { tr_erreur(tr_t('client absent ou suspendu'), 403); }
catch (RuntimeException $e) { error_log('trooper client : ' . tr_sans_secret($e->getMessage())); tr_erreur(tr_t('base de données indisponible'), 503); }
catch (Throwable $e) { error_log('trooper client : ' . tr_sans_secret($e->getMessage())); tr_erreur(tr_t('erreur du serveur'), 500); }
// L'accès support (src/exploitants.php) : chaque requête écrit sa route au journal (sans journal, pas de support), puis
// toute requête qui écrit est refusée, sur toutes les pages, sauf la page de connexion (sa déconnexion seule :
// tr_entree). Les pages lisent seulement ; une page ouverte avant l'échéance n'écrit pas plus.
if (tr_support() > 0) {
    try { tr_support_journal_route(); }
    catch (Throwable $e) { error_log('trooper support : ' . tr_sans_secret($e->getMessage())); tr_erreur(tr_t('base de données indisponible'), 503); }
    if (!in_array(tr_methode(), ['GET', 'HEAD'], true) && !defined('TR_CONNEXION_SANS_CLIENT')) tr_erreur(tr_t(TR_SUPPORT_REFUS), 403);
}
// Qui parle : la personne de la session (lot 3 : un code SMS, puis le choix du compte). Sans session : 401, toujours.
// Une page marquée TR_PDG_SEUL refuse les autres.
if (!defined('TR_SANS_GARDE')) {
    try {
        $s = tr_session();
        if ($s === null) tr_json(['erreur' => tr_t('connexion exigée'), 'connexion' => true], 401);
        $moi = tr_personne($s['personne_id']);
        if ($moi === null) tr_json(['erreur' => tr_t('connexion exigée'), 'connexion' => true], 401);
        tr_moi_poser($moi);
    } catch (TrClientRefuse $e) { tr_erreur(tr_t('client absent ou suspendu'), 403); }   // un client suspendu : un refus, pas une panne (A6)
    catch (RuntimeException $e) { error_log('trooper garde : ' . tr_sans_secret($e->getMessage())); tr_erreur(tr_t('base de données indisponible'), 503); }
    catch (Throwable $e) { error_log('trooper garde : ' . tr_sans_secret($e->getMessage())); tr_erreur(tr_t('erreur du serveur'), 500); }
    // le refus du profil se marque (siege) : l'écran ne le confond pas avec un autre 403 (client suspendu, support ; B5)
    if (defined('TR_PDG_SEUL') && !tr_est_pdg()) tr_json(['erreur' => tr_t('réservé au siège'), 'siege' => true], 403);
}
