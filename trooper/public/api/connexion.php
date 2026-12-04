<?php
// POST {realm, telephone, mot_de_passe} : se connecter avec ses identifiants de l'ERP (29/11/2026, src/session.php) ;
// realm : admin (siège), consultant, owner (franchisé). POST {mot_de_passe} seul : retiré (410), le mot de passe du siège n'existe plus.
// POST {op: deconnexion}. GET : connecté ou non, qui, et si Troop est ouvert aux consultants et aux franchisés.
// Lot 2 : POST {client} (le slug) quand le téléphone est chez plusieurs clients (sinon 400 « précisez le client ») ; la
// page tourne sans client fixé tant que rien ne le dit (TR_CONNEXION_SANS_CLIENT, L2-R18 : elle seule le pose). Le
// cookie resté d'un client suspendu ne la ferme pas (tâche 6) : elle fait comme sans session (src/client.php,
// tr_client_de_la_requete), la déconnexion efface ce cookie et la connexion d'un autre client marche.
define('TR_SANS_GARDE', 1);
define('TR_CONNEXION_SANS_CLIENT', 1);
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $in = tr_entree();
    $moi = tr_client_fixe() ? tr_session_ouvrir() : null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (($in['op'] ?? '') === 'deconnexion') { tr_deconnecter(); tr_json(['connecte' => false]); }
        if (isset($in['telephone'])) {
            try { $moi = tr_connecter_erp((string) ($in['realm'] ?? ''), (string) $in['telephone'], (string) ($in['mot_de_passe'] ?? ''), (string) ($in['client'] ?? '')); }
            catch (InvalidArgumentException $e) { tr_erreur($e->getMessage(), $e->getCode() === 400 ? 400 : 401); }
            catch (PDOException $e) { throw $e; }   // la base : tr_api, 503
            catch (TrSansErp $e) { tr_erreur($e->getMessage(), 502); }   // le client n'a pas d'adresse d'ERP (réglage erp.url)
            catch (RuntimeException $e) { error_log('trooper connexion : ' . tr_sans_secret($e->getMessage())); tr_erreur("l'ERP ne répond pas", 502); }
            tr_json(['connecte' => true, 'moi' => tr_moi_public()]);
        }
        tr_erreur('La connexion du siège du cockpit est retirée.', 410);
    }
    // aucun client fixé (plusieurs clients, pas de session) : la connexion le dira ; l'ouverture est celle d'un client,
    // on n'en dit donc rien (null)
    if (!tr_client_fixe()) tr_json(['connecte' => false, 'ouvert' => null, 'moi' => null]);
    $ok = $moi !== null || tr_vraie_connexion();
    tr_json(['connecte' => $ok, 'ouvert' => tr_acces_ouvert(), 'moi' => $ok ? tr_moi_public() : null]);
});
