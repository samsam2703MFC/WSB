<?php
// brama.php — les écrans internes (Back office, Poczta…) d'un projet relié à la porte
// générale WSB. Apache y renvoie ces pages (réécriture au niveau du site, serveur/wsm) ;
// les fichiers eux-mêmes restent interdits en accès direct. Elle les sert :
//   - SMS ouvert pour le sklep du projet : à une session valable, sinon → logowanie.php ;
//   - liste vide : au mot de passe du projet (htpasswd), vérifié ici.
declare(strict_types=1);
require_once __DIR__ . '/dostep_lib.php';

$sciezka = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$plik = rawurldecode(basename($sciezka));
$site = dirname(__DIR__);
$prawdziwy = realpath($site . '/' . $plik);
if (ds_cfg() === null || !preg_match(DS_EKRANY, $plik) || str_contains($plik, "\0")
    || $prawdziwy === false || !is_file($prawdziwy) || dirname($prawdziwy) !== realpath($site)) {
    http_response_code(404);
    exit;
}
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
if (ds_sms()) {
    if (ds_zalogowany() === null) {
        // La page de connexion, à son adresse simple (olaflora.pl/logowanie) ; l'écran demandé suit.
        header('Location: ' . ds_baza($sciezka) . 'logowanie' . ($plik !== 'Back office.dc.html' ? '?wroc=' . rawurlencode($plik) : ''), true, 303);
        exit;
    }
} elseif (!ds_haslo_ok()) {
    ds_haslo_odmowa();
}
header('Content-Type: text/html; charset=utf-8');
header('Content-Length: ' . (string) filesize($prawdziwy));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;
readfile($prawdziwy);
