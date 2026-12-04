<?php
// Un faux cockpit pour les tests (php -S … faux_cockpit.php) : garde chaque requête dans $FAUX_COCKPIT_JOURNAL.
// Il EXIGE le jeton de Trooper (X-Trooper-Jeton, celui de tests/outils_test.php) : absent ou faux, 401, comme le cockpit.
// FAUX_COCKPIT_JETON : un autre jeton exigé (tests/isolement.php : chaque client a son cockpit et son jeton).
// Le journal garde aussi tout cookie (cookie), toute autre identité (autre : Authorization, X-Service-Token,
// X-Marketing-Service) et le User-Agent (agent) : Troop n'envoie que son jeton.
$j = getenv('FAUX_COCKPIT_JOURNAL') ?: sys_get_temp_dir() . '/faux_cockpit.jsonl';
$autre = implode(' ', array_filter([$_SERVER['HTTP_AUTHORIZATION'] ?? '', $_SERVER['HTTP_X_SERVICE_TOKEN'] ?? '', $_SERVER['HTTP_X_MARKETING_SERVICE'] ?? '']));
file_put_contents($j, json_encode(['methode' => $_SERVER['REQUEST_METHOD'], 'uri' => $_SERVER['REQUEST_URI'], 'cookie' => $_SERVER['HTTP_COOKIE'] ?? '', 'autre' => $autre,
    'agent' => $_SERVER['HTTP_USER_AGENT'] ?? '', 'jeton' => $_SERVER['HTTP_X_TROOPER_JETON'] ?? '',
    'corps' => json_decode((string) file_get_contents('php://input'), true)]) . "\n", FILE_APPEND);
header('Content-Type: application/json');
if (($_SERVER['HTTP_X_TROOPER_JETON'] ?? '') !== (getenv('FAUX_COCKPIT_JETON') ?: 'jeton-trooper-de-test-0123456789abcdef')) { http_response_code(401); echo json_encode(['error' => 'jeton de Trooper absent ou refusé']); exit; }
$chemin = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// Un serveur qui renverrait le jeton reçu (Troop doit le retirer de la réponse) ; une redirection vers un autre serveur
// (le faux Social de tests/e2e_connexions.php, port 18941) que Troop ne doit pas suivre : le jeton ne part pas ailleurs.
if ($chemin === '/consulant_bo/api/cockpit/essai/echo') { echo json_encode(['recu' => $_SERVER['HTTP_X_TROOPER_JETON']]); exit; }
if ($chemin === '/consulant_bo/api/cockpit/essai/redirection') { http_response_code(302); header('Location: http://127.0.0.1:18941/api/v1/social/vole'); echo json_encode(['vers' => 'ailleurs']); exit; }
// La Formation répond le code et le corps que le test choisit (tests/messages_personne.php : un 503, un 403).
if (preg_match('#^/formation/api/cockpit/formation/reponse/(\d{3})/([\w-]*)$#', $chemin, $m)) { http_response_code((int) $m[1]); echo $m[2]; exit; }
$listes = [
    '/consulant_bo/api/cockpit/stores' => [['id' => '12', 'code' => 'HAL', 'nom' => 'Halle', 'fr' => 'Alain Dubois SRL', 'zone' => 'Halle'], ['id' => '14', 'code' => 'WAT', 'nom' => 'Waterloo', 'fr' => '', 'zone' => 'Brabant wallon']],
    '/consulant_bo/api/cockpit/consultants' => [['id' => 'u3', 'nom' => 'Sophie Lambert', 'role' => 'Consultant réseau']],
    '/consulant_bo/api/cockpit/fournisseurs' => [['id' => 1, 'nom' => 'Puratos', 'perim' => 'farines']],
    '/consulant_bo/api/cockpit/produits/parametrage/liste' => ['produits' => [['pid' => 1, 'nom' => 'Croissant pur beurre', 'cat' => 'Viennoiseries', 'actif' => true],
        ['pid' => 2, 'nom' => 'Pain d\'antan', 'cat' => 'Pains', 'actif' => false]], 'magasins' => [['id' => '12', 'nom' => 'Halle']]],
];
// La bibliothèque d'API que le cockpit sert à Trooper (GET /trooper/routes : chemin → commentaire du routeur) : les routes
// des tests et des questions d'origine, et deux routes fermées que Trooper doit écarter s'il les recevait.
if ($chemin === '/consulant_bo/api/cockpit/trooper/routes') {
    $r = [];
    foreach (['/stores' => 'Magasins', '/stores/perf' => 'Performance des magasins', '/consultants' => 'Consultants', '/fournisseurs' => 'Fournisseurs',
        '/fournisseurs/reclamations' => 'Réclamations aux fournisseurs', '/controles/qualite' => 'Contrôle des tâches photo', '/leviers/magasins' => 'Leviers du mois par magasin',
        '/taches/classement' => 'Classement des tâches', '/exploitation/jour' => 'Le jour magasin par magasin', '/exploitation/periode' => 'Résultat de la période',
        '/exploitation/reseau' => 'Le réseau face à N-1', '/exploitation/invendus' => 'Invendus', '/ventes/semaines' => 'Trafic par semaine', '/ventes/reseau' => 'Tous les magasins face à N-1',
        '/analyse/pnl/mois' => 'P&L du mois', '/produits/parametrage/liste' => 'Produits', '/produits/completude' => 'Complétude des fiches', '/pwa/tasks/photos' => 'Photos des tâches',
        '/marketing/mesure' => 'Mesure marketing', '/marketing/hub' => 'Campagnes', '/marketing/avis' => 'Avis Google', '/visites/synthese' => 'Synthèse des visites',
        '/rayons/photos' => 'Photos types des rayons', '/formation/carte' => 'Carte des métiers', '/reclamations' => 'Réclamations', '/helpdesk/a-traiter' => 'Helpdesk',
        '/fidelite' => 'Fidélité', '/centrale/stock' => 'Stock de la centrale', '/centrale/commandes' => 'Commandes des franchisés', '/autocontrole/controles' => 'Autocontrôles',
        '/coffre/cles' => 'Coffre-fort', '/ventes/sync' => 'Synchronisation'] as $p => $c) $r[$p] = $c;
    echo json_encode($r, JSON_UNESCAPED_UNICODE); exit;
}
// Le résultat de la semaine (objectif du jour, réalisé) : 870 € sur 1 000 € aujourd'hui.
if ($chemin === '/consulant_bo/api/cockpit/exploitation/periode') {
    echo json_encode(['reseau' => ['jours' => [['date' => date('Y-m-d', strtotime('-1 day')), 'objectif' => 900, 'ca' => 950, 'passe' => true, 'aujourdhui' => false],
        ['date' => date('Y-m-d'), 'objectif' => 1000, 'ca' => 870, 'passe' => true, 'aujourdhui' => true]]]]);
    exit;
}
// Le jour magasin par magasin (/exploitation/jour) : la projection de fin de journée (réalisé + ce que les heures restantes
// rapportent d'habitude) et les heures habituelles. Halle 500 + 160 = 660 € sur 600 (110 %), Waterloo 370 + 30 = 400 € sur
// 400 (100 %), Braine sans vente encore (pas de projection, laissé de côté) : le réseau finirait à 1 060 / 1 000 = 106 %.
if ($chemin === '/consulant_bo/api/cockpit/exploitation/jour') {
    echo json_encode(['magasins' => [
        ['shopId' => '12', 'magasin' => 'Halle', 'ouvert' => true, 'ca' => 500, 'objectifJour' => 600, 'projectionReste' => 160, 'ouvertureHabituelle' => 7, 'fermetureHabituelle' => 19],
        ['shopId' => '14', 'magasin' => 'Waterloo', 'ouvert' => true, 'ca' => 370, 'objectifJour' => 400, 'projectionReste' => 30, 'ouvertureHabituelle' => 7, 'fermetureHabituelle' => 18],
        ['shopId' => '15', 'magasin' => 'Braine', 'ouvert' => true, 'ca' => 0, 'objectifJour' => 500, 'projectionReste' => null, 'ouvertureHabituelle' => 8, 'fermetureHabituelle' => 19],
        ['shopId' => '16', 'magasin' => 'Wavre', 'ouvert' => false]]]);
    exit;
}
// Le trafic par semaine d'un magasin (/ventes/semaines?shop=) : Halle 1 200 clients, Waterloo 800 (contrôles automatiques).
if ($chemin === '/consulant_bo/api/cockpit/ventes/semaines') {
    $t = ['12' => 1200, '14' => 800][(string) ($_GET['shop'] ?? '')] ?? null;
    if ($t === null) { http_response_code(400); echo json_encode(['error' => 'shop manquant']); exit; }
    echo json_encode(['shop' => $_GET['shop'], 'semaines' => [['tickets' => $t - 100], ['tickets' => $t]], 'total' => ['tickets' => 2 * $t - 100]]); exit;
}
// Les tâches (contrôles de départ) : le classement d'hier et les photos du mois.
if ($chemin === '/consulant_bo/api/cockpit/taches/classement') {
    echo json_encode(['date' => $_GET['date'] ?? '', 'magasins' => [['shopId' => '12', 'nom' => 'Halle', 'obligatoiresManquees' => 0, 'taux' => 100], ['shopId' => '14', 'nom' => 'Waterloo', 'obligatoiresManquees' => 2, 'taux' => 71]]]); exit;
}
if ($chemin === '/consulant_bo/api/cockpit/controles/qualite') {
    $h = date('Y-m-d', strtotime('-1 day')); $av = date('Y-m-d', strtotime('-2 day'));
    echo json_encode(['lignes' => [['shopId' => '12', 'shop' => 'Halle', 'date' => $h, 'etat' => 4, 'photo' => true, 'note' => 4], ['shopId' => '12', 'shop' => 'Halle', 'date' => $h, 'etat' => 5, 'photo' => true, 'note' => 5],
        ['shopId' => '14', 'shop' => 'Waterloo', 'date' => $h, 'etat' => 'a_noter', 'photo' => true, 'note' => null], ['shopId' => '14', 'shop' => 'Waterloo', 'date' => $h, 'etat' => 'a_noter', 'photo' => true, 'note' => null],
        ['shopId' => '14', 'shop' => 'Waterloo', 'date' => $h, 'etat' => 'non_rendue', 'photo' => false, 'note' => null], ['shopId' => '14', 'shop' => 'Waterloo', 'date' => $av, 'etat' => 'a_noter', 'photo' => true, 'note' => null]]]); exit;
}
// Le reporting du cockpit (consultant/src/rapports.php) : un aperçu, puis son HTML.
// Les réclamations aux fournisseurs (/fournisseurs/reclamations, la forme d'ep_fournisseurs_reclamations) : Waterloo en a deux
// ouvertes, dont une depuis 12 jours ; Halle, une réglée.
if ($chemin === '/consulant_bo/api/cockpit/fournisseurs/reclamations') {
    echo json_encode(['lignes' => [
        ['id' => 1, 'shopId' => '14', 'magasin' => 'Waterloo', 'le' => date('Y-m-d', strtotime('-12 day')), 'age' => 12, 'fournisseur' => 'Moulin Dupont', 'reference' => 'Farine T65', 'ouverte' => true, 'statut' => 'PENDING'],
        ['id' => 2, 'shopId' => '14', 'magasin' => 'Waterloo', 'le' => date('Y-m-d', strtotime('-2 day')), 'age' => 2, 'fournisseur' => 'Laiterie Nord', 'reference' => 'Beurre AOP', 'ouverte' => true, 'statut' => 'PENDING'],
        ['id' => 3, 'shopId' => '12', 'magasin' => 'Halle', 'le' => date('Y-m-d', strtotime('-20 day')), 'age' => 20, 'fournisseur' => 'Moulin Dupont', 'reference' => 'Farine T65', 'ouverte' => false, 'statut' => 'ACCEPTED']],
        'fournisseurs' => [], 'total' => 3, 'ouvertes' => 2]); exit;
}
// Les photos des tâches (/pwa/tasks/photos, la forme d'ep_pwa_tasks_photos) et une liste d'essai nommant les
// magasins en court (« Hal. »), avec leur numéro.
if ($chemin === '/consulant_bo/api/cockpit/pwa/tasks/photos') {
    // Waterloo (14) : la route fermée à Trooper (403), pour le test du refus d'une route (tests/controles_auto.php).
    if (($_GET['shop'] ?? '') === '14') { http_response_code(403); echo json_encode(['error' => 'route fermée à Trooper']); exit; }
    echo json_encode(['shopId' => $_GET['shop'] ?? '', 'date' => $_GET['date'] ?? '', 'photos' => [
        ['taskId' => '1206', 'photo' => 'https://r2.exemple.test/comptoir.jpg?sig=1', 'checklist' => '1.1.02 · Photos des comptoirs', 'reperes' => [], 'avis' => ['note' => 4, 'accepte' => true, 'comment' => 'Comptoir bien garni.']],
        ['taskId' => '1267', 'photo' => 'https://r2.exemple.test/etiquettes.jpg?sig=2', 'checklist' => '2.2.01 · Chambre froide et étiquetage', 'reperes' => [], 'avis' => ['note' => 2, 'comment' => 'Étiquette illisible.']],
        ['taskId' => '1208', 'photo' => 'https://r2.exemple.test/comptoir2.jpg?sig=3', 'checklist' => '1.1.02 · Photos des comptoirs', 'reperes' => [], 'avis' => []]],
        'validite' => 1200, 'api' => ['configure' => true, 'erreur' => null]]); exit;
}
if ($chemin === '/consulant_bo/api/cockpit/essai/photos-court') {
    $l = fn($n, $note, $etat, $photo = true) => ['shopId' => '12', 'shop' => 'Hal.', 'taskId' => $n, 'photo' => $photo, 'note' => $note, 'etat' => $etat];
    echo json_encode(['mois' => date('Y-m'), 'lignes' => [$l(1, 4, 4), $l(2, 5, 5), $l(3, 2, 2), $l(4, null, 'a_noter'), $l(5, null, 'a_noter'), $l(6, null, 'non_rendue', false),
        ['shopId' => '14', 'shop' => 'Wat.', 'taskId' => 7, 'photo' => false, 'note' => null, 'etat' => 'non_rendue']]]); exit;
}
// Les leviers du mois par magasin (/leviers/magasins, la forme d'ep_leviers_magasins) : le food cost du mois en mois.food.v.
if ($chemin === '/consulant_bo/api/cockpit/leviers/magasins') {
    $m = fn($nom, $fc) => ['id' => '1', 'nom' => $nom, 'mois' => ['ouverture' => false, 'food' => ['v' => $fc, 'n1' => null, 'delta' => null, 'niveau' => 'o'], 'labour' => ['v' => $nom === 'Halle' ? 17.0 : 23.0]], 'cumul' => ['food' => ['v' => $fc]]];
    echo json_encode(['annee' => 2026, 'mois' => 11, 'seuils' => ['food' => ['code' => 'food-cost-pct', 'alerte' => 40, 'critique' => 44, 'sens' => 'haut']],
        'magasins' => [$m('Halle', 38.0), $m('Waterloo', 44.0)], 'reseau' => ['mois' => ['food' => ['v' => 41.0]]]]); exit;
}
if ($chemin === '/consulant_bo/api/cockpit/rapports/apercu' && $_SERVER['REQUEST_METHOD'] === 'POST') { echo json_encode(['ok' => true, 'runId' => 77, 'statut' => 'genere', 'resume' => '2 tâches sous le seuil']); exit; }
if ($chemin === '/consulant_bo/api/cockpit/rapports/run/77') {
    header('Content-Type: text/html; charset=UTF-8');
    echo '<html><head><style>td{color:red}</style></head><body><h2>Bilan des tâches de la période</h2><table><tr><th>Magasin</th><th>Faites</th><th>Contrôlées</th></tr>'
        . '<tr><td>Halle</td><td>92 %</td><td>88 %</td></tr><tr><td>Waterloo</td><td>61 %</td><td>40 %</td></tr></table><p>Waterloo &amp; ses photos en retard.</p></body></html>';
    exit;
}
if (isset($listes[$chemin])) { echo json_encode($listes[$chemin], JSON_UNESCAPED_UNICODE); exit; }
echo json_encode(['ok' => true, 'sops' => [['code' => 'SOP-001', 'titre' => 'Ouverture du magasin']]]);
