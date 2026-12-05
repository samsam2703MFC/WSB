<?php
// Une fausse API saisie à la main pour tests/api_manuelle.php (lot 4, Task 3) :
//   GET /openapi.json          sa description OpenAPI 3 (servers : http://127.0.0.1:<port>/v1) : listerVentes (GET
//                              /ventes, le paramètre magasin par une référence $ref), lireVente (GET /ventes/{id}, le
//                              paramètre de chemin posé au niveau du chemin), creerNote (POST /notes, un corps JSON) ;
//   GET /openapi-casse.json    une description mal formée (« paths » est un nombre) ;
//   /v1/…                      exige Authorization: Bearer cle-api-test-0123456789 (sinon 401, et l'en-tête reçu
//                              répété dans la réponse, comme une API maladroite) ;
//   GET /v1/ventes             les ventes, et la clé reçue répétée (« vu ») : Trooper doit la masquer ; ?grand=1 : une
//                              réponse de 40 000 caractères ;
//   GET /v1/ventes/{id}        une vente ; POST /v1/notes : la note créée (201) ;
//   GET /v1/redirige           une redirection 302 vers /v1/cible (jamais suivie : la cible n'est jamais appelée).
// Chaque requête est notée dans FAUX_API_JOURNAL, une ligne JSON {methode, chemin (brut, tel que reçu), get, hote, auth
// (la clé reçue est-elle la bonne : oui / non, jamais sa valeur), corps}.
const FAUX_API_CLE = 'cle-api-test-0123456789';
$brut = (string) $_SERVER['REQUEST_URI'];
$chemin = (string) explode('?', $brut, 2)[0];
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
$corps = (string) file_get_contents('php://input');
if (($j = getenv('FAUX_API_JOURNAL')) !== false && $j !== '')
    file_put_contents($j, json_encode(['methode' => $_SERVER['REQUEST_METHOD'], 'chemin' => $chemin, 'get' => $_GET, 'hote' => (string) ($_SERVER['HTTP_HOST'] ?? ''),
        'auth' => $auth === 'Bearer ' . FAUX_API_CLE, 'corps' => $corps], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
header('Content-Type: application/json');
$port = (int) $_SERVER['SERVER_PORT'];

if ($chemin === '/openapi.json') {
    echo json_encode([
        'openapi' => '3.0.3',
        'info' => ['title' => 'Caisse d\'essai', 'version' => '1.0'],
        'servers' => [['url' => "http://127.0.0.1:$port/v1"]],
        'paths' => [
            '/ventes' => ['get' => ['operationId' => 'listerVentes', 'summary' => 'Lister les ventes', 'parameters' => [['$ref' => '#/components/parameters/Magasin']]]],
            '/ventes/{id}' => ['parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                'get' => ['operationId' => 'lireVente', 'summary' => 'Lire une vente']],
            '/notes' => ['post' => ['operationId' => 'creerNote', 'summary' => 'Écrire une note',
                'requestBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Note']]]]]],
        ],
        'components' => [
            'parameters' => ['Magasin' => ['name' => 'magasin', 'in' => 'query', 'required' => false, 'description' => 'le nom du magasin', 'schema' => ['type' => 'string']]],
            'schemas' => ['Note' => ['type' => 'object', 'properties' => ['texte' => ['type' => 'string']]]],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if ($chemin === '/openapi-casse.json') { echo '{"openapi": "3.0.0", "info": {"title": "Cassée"}, "paths": 5}'; exit; }
if (!str_starts_with($chemin, '/v1/')) { http_response_code(404); echo '{"message": "introuvable"}'; exit; }
if ($auth !== 'Bearer ' . FAUX_API_CLE) { http_response_code(401); echo json_encode(['message' => "clé refusée : en-tête reçu « Authorization: $auth »"], JSON_UNESCAPED_UNICODE); exit; }

$m = $_SERVER['REQUEST_METHOD'];
if ($m === 'GET' && $chemin === '/v1/ventes') {
    $ventes = [['id' => 1, 'magasin' => 'Gand', 'total' => 128.5], ['id' => 2, 'magasin' => 'Liège', 'total' => 96.0]];
    if (($_GET['grand'] ?? '') === '1') $ventes = array_map(fn($i) => ['id' => $i, 'magasin' => 'Magasin ' . $i, 'total' => $i * 1.5], range(1, 1200));
    echo json_encode(['ventes' => $ventes, 'magasin' => (string) ($_GET['magasin'] ?? ''), 'vu' => ['cle' => FAUX_API_CLE, 'autorisation' => $auth]], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($m === 'GET' && preg_match('~^/v1/ventes/([^/]+)$~', $chemin, $x)) { echo json_encode(['id' => rawurldecode($x[1]), 'total' => 12.5], JSON_UNESCAPED_UNICODE); exit; }
if ($m === 'POST' && $chemin === '/v1/notes') {
    http_response_code(201);
    echo json_encode(['id' => 7, 'note' => json_decode($corps, true), 'cle_vue' => FAUX_API_CLE], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($m === 'GET' && $chemin === '/v1/redirige') { http_response_code(302); header("Location: http://127.0.0.1:$port/v1/cible"); echo '{}'; exit; }
if ($chemin === '/v1/cible') { echo '{"suivie": true}'; exit; }
http_response_code(404);
echo '{"message": "introuvable"}';
