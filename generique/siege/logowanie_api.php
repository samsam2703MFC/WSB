<?php
// ============================================================================
//  logowanie_api.php — l'entrée générale WSB, côté siège (php-api/logowanie_wsb.php).
//
//  Les consoles (boutiques, projets) y demandent, par une requête SIGNÉE avec la
//  clé de leur site : l'état de l'entrée par SMS (stan), l'envoi d'un code (kod),
//  sa vérification (sprawdz), un compte encore valable (konto). Le siège seul lit
//  les listes de comptes et le jeton SMSAPI.
//
//  Servi sous le nom « wsb-centrala.wewn » au seul 127.0.0.1 (serveur/wsm) ; sous
//  tout autre nom (l'adresse publique du siège) : 404.
// ============================================================================
declare(strict_types=1);

$API = is_dir(__DIR__ . '/../backoffice/api') ? __DIR__ . '/../backoffice/api' : __DIR__ . '/../backoffice/php-api';
require_once $API . '/db.php';
require_once $API . '/settings.php';
require_once $API . '/siege_auth.php';
require_once $API . '/siege_dane.php';
require_once $API . '/logowanie_wsb.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$host = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
if ($host !== WSB_LOG_HOST || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !wsb_est_siege()) {
    http_response_code(404);
    exit;
}
$pdo = wsb_pdo();
if (!$pdo) { http_response_code(503); exit('{"blad":"centrala"}'); }
wsb_schema($pdo);

// Les sites du serveur : ses boutiques et ses projets — seuls ceux-là peuvent parler.
$boutiques = array_keys(wsb_sklepy_serwera());
$strony = array_merge($boutiques, array_keys(wsb_projekty_serwera()));
[$code, $cialo, $podpis] = wsb_log_obsluz($pdo, (string) file_get_contents('php://input'),
    (string) ($_SERVER['HTTP_X_WSB_PODPIS'] ?? ''), $strony, $boutiques);
http_response_code($code);
if ($podpis !== '') header('X-WSB-Podpis: ' . $podpis);
echo $cialo;
