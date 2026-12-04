<?php
// POST {realm, telephone, mot_de_passe} : se connecter avec ses identifiants de l'ERP (29/11/2026, src/session.php) ;
// realm : admin (siège), consultant, owner (franchisé). POST {mot_de_passe} seul : le mot de passe du siège du cockpit.
// POST {op: deconnexion}. GET : connecté ou non, qui, et si Troop est ouvert aux consultants et aux franchisés.
define('TR_SANS_GARDE', 1);
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $in = tr_entree();
    $moi = tr_session_ouvrir();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (($in['op'] ?? '') === 'deconnexion') { tr_deconnecter(); tr_json(['connecte' => false]); }
        if (isset($in['telephone'])) {
            try { $moi = tr_connecter_erp((string) ($in['realm'] ?? ''), (string) $in['telephone'], (string) ($in['mot_de_passe'] ?? '')); }
            catch (InvalidArgumentException $e) { tr_erreur($e->getMessage(), 401); }
            catch (RuntimeException $e) { error_log('trooper connexion : ' . $e->getMessage()); tr_erreur(tr_sans_secret($e->getMessage()), 502); }
            tr_json(['connecte' => true, 'moi' => tr_moi_public()]);
        }
        $err = tr_connecter((string) ($in['mot_de_passe'] ?? ''));
        if ($err !== '') tr_erreur($err, 401);
        tr_json(['connecte' => true, 'cockpit' => tr_cockpit()]);   // le cookie part avec cette réponse
    }
    $ok = $moi !== null || tr_siege_valide() || (!tr_acces_ouvert() && tr_connecte());
    tr_json(['connecte' => $ok, 'cockpit' => tr_cockpit(), 'ouvert' => tr_acces_ouvert(), 'moi' => $ok ? tr_moi_public() : null]);
});
