<?php
// straz.php — posé par Apache devant chaque script de _wsb/prive (auto_prepend_file)
// quand le projet est relié à la porte générale WSB (serveur/wsm, projet_blocs) :
//   - SMS ouvert : sans session valable, 401 {"error":"logowanie"} (stockage.js renvoie
//     alors à la connexion) ; avec, l'auteur des changements est le téléphone (masqué) ;
//   - liste vide : le mot de passe du projet, vérifié ici (401 Basic sinon).
// Rien d'autre ne s'exécute sans l'un ou l'autre.
declare(strict_types=1);
require_once __DIR__ . '/dostep_lib.php';

(function (): void {
    if (ds_cfg() === null) { http_response_code(403); exit; }
    if (!ds_sms()) {
        if (!ds_haslo_ok()) ds_haslo_odmowa(true);
        $_SERVER['REMOTE_USER'] = (string) $_SERVER['PHP_AUTH_USER'];
        return;
    }
    $ja = ds_zalogowany();
    if ($ja === null) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo '{"error":"logowanie"}';
        exit;
    }
    $_SERVER['REMOTE_USER'] = $_SERVER['PHP_AUTH_USER'] = $ja['imie'] !== '' ? $ja['imie'] . ' (' . ds_tel_maska($ja['tel']) . ')' : ds_tel_maska($ja['tel']);
})();
