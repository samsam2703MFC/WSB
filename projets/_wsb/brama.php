<?php
// brama.php — les écrans internes (Back office, Poczta…) quand le projet entre par SMS.
// Apache y renvoie ces pages (réécriture au niveau du site, serveur/wsm) ; elle les sert
// à une session valable, sinon elle renvoie vers logowanie.php. Les fichiers eux-mêmes
// restent interdits en accès direct.
declare(strict_types=1);
require_once __DIR__ . '/dostep_lib.php';

$sciezka = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$plik = rawurldecode(basename($sciezka));
$site = dirname(__DIR__);
$f = $site . '/' . $plik;
$prawdziwy = realpath($f);
if (ds_cfg() === null || !preg_match(DS_EKRANY, $plik) || str_contains($plik, "\0")
    || $prawdziwy === false || !is_file($prawdziwy) || dirname($prawdziwy) !== realpath($site)) {
    http_response_code(404);
    exit;
}
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
if (ds_zalogowany() === null) {
    header('Location: ' . ds_baza($sciezka) . '_wsb/logowanie.php?wroc=' . rawurlencode($plik), true, 303);
    exit;
}
header('Content-Type: text/html; charset=utf-8');
header('Content-Length: ' . (string) filesize($prawdziwy));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;
readfile($prawdziwy);
