<?php
// straz.php — posé par Apache devant chaque script de _wsb/prive (auto_prepend_file)
// quand le projet entre par SMS (serveur/wsm, projet_blocs) : sans session valable,
// 401 et rien d'autre ne s'exécute. Avec une session, l'auteur des changements est le
// téléphone (masqué), là où le mot de passe Apache donnait son login.
declare(strict_types=1);
require_once __DIR__ . '/dostep_lib.php';

(function (): void {
    $tel = ds_zalogowany();
    if ($tel === null) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo '{"error":"logowanie"}';
        exit;
    }
    $_SERVER['REMOTE_USER'] = $_SERVER['PHP_AUTH_USER'] = ds_tel_maska($tel);
})();
