<?php
// sklep.php — « Sklep » dans le Back office (adapt.js) : la console de la boutique du projet,
// sur le domaine du projet (app/marka.php : 'sklep' => dossier → olaflora.pl/sklep/backoffice/).
//
// La personne déjà entrée ici par SMS y entre sans second code : le siège (porte générale WSB)
// vérifie son numéro dans la liste du sklep et donne un lien d'une minute, signé pour CETTE
// console, à son compte et son rôle. Sans session SMS (mot de passe du projet), ou si le siège
// ne répond pas : la page de connexion de la console.
declare(strict_types=1);
require_once __DIR__ . '/dostep_lib.php';

$marka = is_file(__DIR__ . '/app/marka.php') ? (include __DIR__ . '/app/marka.php') : [];
$dossier = is_array($marka) ? (string) ($marka['sklep'] ?? '') : '';
if (ds_cfg() === null || !preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $dossier)) { http_response_code(404); exit; }

$sciezka = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$konsola = ds_baza($sciezka, '_wsb/') . $dossier . '/backoffice/';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$ja = ds_sms() ? ds_zalogowany() : null;
if ($ja !== null) {
    $r = ds_api('sso', ['tel' => $ja['tel']]);
    $jeton = is_array($r) && ($r['wynik'] ?? '') === 'ok' ? (string) ($r['jeton'] ?? '') : '';
    if (preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $jeton)) {
        header('Location: ' . $konsola . 'sso.php?k=' . rawurlencode($jeton), true, 303);
        exit;
    }
    ds_dziennik('wejście do sklepu: brak linku z centrali', $ja['tel']);
}
header('Location: ' . $konsola, true, 303);
