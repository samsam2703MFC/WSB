<?php
// POST {mot_de_passe} : se connecter avec le mot de passe du siège (consultant_BO). GET : connecté ou non.
define('TR_SANS_GARDE', 1);
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $in = tr_entree();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $err = tr_connecter((string) ($in['mot_de_passe'] ?? ''));
        if ($err !== '') tr_erreur($err, 401);
        tr_json(['connecte' => true, 'cockpit' => tr_cockpit()]);   // le cookie part avec cette réponse
    }
    tr_json(['connecte' => tr_connecte(), 'cockpit' => tr_cockpit()]);
});
