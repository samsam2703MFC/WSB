<?php
// Déconnexion (POST seulement).
defined('TROOPER') || exit;

if (tr_post()) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $c = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $c['path'], 'secure' => $c['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    }
    session_destroy();
    tr_session();
    tr_aller('connexion', [], t('Vous êtes déconnecté.'));
}
tr_aller('connexion');
