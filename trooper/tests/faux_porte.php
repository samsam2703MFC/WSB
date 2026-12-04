<?php
// La porte provisoire d'Apache pour les tests (php -S 127.0.0.1:<port> -t public/ faux_porte.php ; tests/acces.php) :
// sans identifiants Basic, 401 et une page HTML comme Apache ; avec, REMOTE_USER = l'utilisateur, puis la page demandée
// est servie telle quelle (return false). Le mot de passe n'est pas vérifié : c'est l'affaire d'Apache, pas de Trooper.
$u = (string) ($_SERVER['PHP_AUTH_USER'] ?? '');
if ($u === '') {
    http_response_code(401);
    header('WWW-Authenticate: Basic realm="Trooper"');
    header('Content-Type: text/html; charset=iso-8859-1');
    echo "<!DOCTYPE HTML PUBLIC \"-//IETF//DTD HTML 2.0//EN\">\n<html><head><title>401 Unauthorized</title></head><body><h1>Unauthorized</h1></body></html>\n";
    return true;
}
$_SERVER['REMOTE_USER'] = $u;
return false;
