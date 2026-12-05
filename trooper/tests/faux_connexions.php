<?php
// Les faux serveurs de tests/connexions_ecran.php sur un seul port (lot 4, Task 1) : un faux GitHub sous /github (GET /user
// accepte un jeton Bearer qui commence par « ghp_bon », refuse les autres en 401 ; GET /rate_limit sans jeton ; chaque
// appel noté dans FAUX_GITHUB_JOURNAL, une ligne JSON {route, autorisation} : le test voit la route et l'en-tête reçus),
// le faux SMSAPI (tests/faux_smsapi.php) sous /smsapi, et tout le reste au faux Social et Marketing (tests/faux_social.php,
// sous /api/v1/social et /api/v1/marketing).
$p = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($p, '/github/')) {
    header('Content-Type: application/json');
    $jeton = (string) preg_replace('/^Bearer /', '', (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
    $route = substr($p, strlen('/github'));
    if (($j = getenv('FAUX_GITHUB_JOURNAL')) !== false && $j !== '')
        file_put_contents($j, json_encode(['route' => $route, 'autorisation' => (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '')]) . "\n", FILE_APPEND | LOCK_EX);
    if ($route === '/rate_limit') { echo json_encode(['rate' => ['limit' => 60, 'remaining' => 59]]); exit; }
    if ($route === '/user') {
        if (str_starts_with($jeton, 'ghp_bon')) { echo json_encode(['login' => 'exemple']); exit; }
        http_response_code(401); echo json_encode(['message' => 'Bad credentials']); exit;
    }
    http_response_code(404); echo json_encode(['message' => 'Not Found']); exit;
}
if (str_starts_with($p, '/smsapi/')) { $_SERVER['REQUEST_URI'] = substr((string) $_SERVER['REQUEST_URI'], strlen('/smsapi')); require __DIR__ . '/faux_smsapi.php'; exit; }
require __DIR__ . '/faux_social.php';
