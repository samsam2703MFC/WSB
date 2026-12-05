<?php
// Un faux module Social (dépôt marketing, api/social/src/troop.php) pour les tests : les Pages, le brouillon et son
// aperçu, la publication. L'état (posts, publications) est gardé dans le fichier FAUX_SOCIAL_ETAT ; chaque requête est
// notée dans FAUX_SOCIAL_ETAT.jsonl (méthode, adresse, jeton, cookie, autre identité).
// Servi à la racine (tests/e2e_trooper.php) ou sous /api/v1/social et /api/v1/marketing (tests/e2e_connexions.php) :
// le préfixe est retiré avant de router. Il EXIGE le jeton de Trooper (X-Trooper-Jeton), sauf pour son public : le
// catalogue du design system (extrait de tests/ds-catalogue.js, ou le fichier FAUX_SOCIAL_DS : tests/isolement.php donne
// à chaque client le sien) et ses images (PNG dessinés ici). FAUX_SOCIAL_JETON : un autre jeton exigé
// (tests/isolement.php : chaque client a son Social et son jeton).
$f = (string) getenv('FAUX_SOCIAL_ETAT');
$autre = implode(' ', array_filter([$_SERVER['HTTP_AUTHORIZATION'] ?? '', $_SERVER['HTTP_X_SERVICE_TOKEN'] ?? '', $_SERVER['HTTP_X_MARKETING_SERVICE'] ?? '']));
if ($f !== '') file_put_contents("$f.jsonl", json_encode(['methode' => $_SERVER['REQUEST_METHOD'], 'uri' => $_SERVER['REQUEST_URI'], 'jeton' => $_SERVER['HTTP_X_TROOPER_JETON'] ?? '',
    'cookie' => $_SERVER['HTTP_COOKIE'] ?? '', 'autre' => $autre]) . "\n", FILE_APPEND);
$p = (string) preg_replace('#^/api/v1/(social|marketing)(?=/|$)#', '', (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($p === '/ds-catalogue.js') { header('Content-Type: text/javascript'); readfile(getenv('FAUX_SOCIAL_DS') ?: __DIR__ . '/ds-catalogue.js'); exit; }
if (preg_match('#^/img/[\w/.-]+\.png$#', $p)) {
    file_put_contents((string) getenv('FAUX_SOCIAL_ETAT') . '.img', $p . "\n", FILE_APPEND);
    $im = imagecreatetruecolor(300, 120); imagefill($im, 0, 0, imagecolorallocate($im, 245, 239, 228));
    header('Content-Type: image/png'); imagepng($im); exit;
}
header('Content-Type: application/json');
if (($_SERVER['HTTP_X_TROOPER_JETON'] ?? '') !== (getenv('FAUX_SOCIAL_JETON') ?: 'jeton-trooper-de-test-0123456789abcdef')) { http_response_code(401); echo json_encode(['error' => 'jeton de Trooper']); exit; }
// L'état du Social (l'essai d'une connexion social, lot 4).
if ($p === '/state') { echo json_encode(['ok' => true, 'pages' => 4]); exit; }
// Le Marketing (même faux serveur) : les boutiques et leur logo (Halle en a un, Corbais non), le calendrier des campagnes.
if ($p === '/catalogue-charter/checks') {
    echo json_encode(['success' => true, 'data' => ['shops' => [['id' => 1, 'erpShopId' => 4, 'name' => 'Halle', 'logoUrl' => 'http://127.0.0.1:' . $_SERVER['SERVER_PORT'] . '/img/logo-halle.png'],
        ['id' => 2, 'erpShopId' => 6, 'name' => 'Corbais', 'logoUrl' => null]]]]);
    exit;
}
if ($p === '/campaigns/calendar') { echo json_encode(['campagnes' => [['id' => 3, 'titre' => 'Galette des rois', 'du' => '2027-01-02', 'au' => '2027-01-15']]], JSON_UNESCAPED_UNICODE); exit; }
$etat = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
$etat += ['posts' => [], 'publications' => 0];
$pages = [['id' => 'marque', 'nom' => "L'Atelier By", 'marque' => true, 'facebook' => true, 'langues' => ['fr', 'nl']],
    ['id' => '4', 'nom' => 'Halle', 'marque' => false, 'facebook' => true, 'langues' => ['fr', 'nl']],
    ['id' => '5', 'nom' => 'Wavre', 'marque' => false, 'facebook' => false, 'langues' => ['fr']],
    ['id' => '7', 'nom' => 'Ninove', 'marque' => false, 'facebook' => true, 'langues' => ['nl']]];
$noms = array_column($pages, 'nom', 'id');
$chemin = $p;
$corps = json_decode((string) file_get_contents('php://input'), true) ?: [];
$rendre = function (array $p) use ($noms): array {
    return ['post' => ['id' => $p['id'], 'titre' => $p['titre'], 'statut' => $p['statut'], 'publieLe' => $p['publieLe'] ?? null,
            'programmeLe' => $p['programmeLe'] ?? null, 'erreur' => null, 'echecs' => []],
        'apercu' => ['pages' => array_map(fn($id) => ['id' => $id, 'nom' => $noms[$id], 'message' => str_replace('{ville}', $noms[$id], $id === '7' ? $p['texteNl'] : $p['texte'])], $p['pages']),
            'images' => $p['image'] ? [$p['image']] : []],
        'publiees' => $p['statut'] === 'Publié' ? $p['pages'] : []];
};
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $chemin === '/bilan') { echo json_encode(['periode' => $_GET['periode'] ?? 'semaine', 'forcer' => isset($_GET['forcer']), 'posts' => 12]); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $chemin === '/integration/pages') { echo json_encode(['pages' => $pages]); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $chemin === '/integration/posts') {
    $id = 'troop-' . (count($etat['posts']) + 1);
    $p = ['id' => $id, 'titre' => mb_substr((string) ($corps['texte'] ?? $corps['texteNl']), 0, 60), 'statut' => 'Brouillon', 'texte' => (string) ($corps['texte'] ?? ''),
        'texteNl' => (string) ($corps['texteNl'] ?? ''),
        'image' => (string) ($corps['image'] ?? ''), 'pages' => (array) ($corps['pages'] ?? ['marque'])];
    // Comme le vrai module : un visuel en data: est écrit en fichier ; l'aperçu donne son adresse publique.
    if (str_starts_with($p['image'], 'data:')) { $etat['visuels'][] = $p['image']; $p['image'] = 'https://social.test/uploads/202611/' . count($etat['visuels']) . '.png'; }
    $etat['posts'][$id] = $p;
    file_put_contents($f, json_encode($etat));
    http_response_code(201); echo json_encode($rendre($p)); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('#^/integration/posts/(troop-\d+)/publier$#', $chemin, $m) && isset($etat['posts'][$m[1]])) {
    $p = &$etat['posts'][$m[1]];
    if ($p['statut'] !== 'Publié') { $p['statut'] = 'Publié'; $p['publieLe'] = date('c'); $etat['publications']++; }
    file_put_contents($f, json_encode($etat));
    echo json_encode($rendre($p)); exit;
}
// Programmer (comme le vrai module : un brouillon, une date et une heure à venir) ; compté à part, rien n'est publié.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('#^/integration/posts/(troop-\d+)/programmer$#', $chemin, $m) && isset($etat['posts'][$m[1]])) {
    $p = &$etat['posts'][$m[1]];
    $t = strtotime(($corps['date'] ?? '') . ' ' . ($corps['heure'] ?? ''));
    if (!$t || $t < time() + 300) { http_response_code(422); echo json_encode(['error' => 'l’heure doit être à venir']); exit; }
    $p['statut'] = 'Programmé'; $p['programmeLe'] = $corps['date'] . ' ' . $corps['heure'];
    $etat['programmations'] = ($etat['programmations'] ?? 0) + 1;
    file_put_contents($f, json_encode($etat));
    echo json_encode($rendre($p)); exit;
}
http_response_code(404); echo json_encode(['error' => 'route inconnue']);
