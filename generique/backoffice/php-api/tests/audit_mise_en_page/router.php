<?php
// Routeur du serveur intégré pour l'audit : la racine est generique/ (comme
// e2e_marques.php et e2e_import_charte.php), et /shop/… passe par le routeur
// de la boutique (adresses propres), comme .htaccess en production.
//   php -S 127.0.0.1:PORT -t generique generique/backoffice/php-api/tests/audit_mise_en_page/router.php
$path = parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
$root = (string) $_SERVER['DOCUMENT_ROOT'];
if (str_starts_with($path, '/shop/') || $path === '/shop') {
    $rest = substr($path, 5);
    $file = $root . '/shop' . $rest;
    if ($rest !== '/' && $rest !== '' && is_file($file) && !str_ends_with($rest, '.php')) return false;
    $_SERVER['SCRIPT_NAME'] = '/shop/index.php';
    $_SERVER['PATH_INFO'] = $rest === '' ? '/' : $rest;
    chdir($root . '/shop');
    require $root . '/shop/index.php';
    return true;
}
return false;
