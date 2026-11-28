<?php
// Un faux cockpit pour les tests (php -S … faux_cockpit.php) : garde chaque requête dans $FAUX_COCKPIT_JOURNAL.
$j = getenv('FAUX_COCKPIT_JOURNAL') ?: sys_get_temp_dir() . '/faux_cockpit.jsonl';
file_put_contents($j, json_encode(['methode' => $_SERVER['REQUEST_METHOD'], 'uri' => $_SERVER['REQUEST_URI'], 'cookie' => $_COOKIE['cockpit_s'] ?? '', 'service' => $_SERVER['HTTP_X_MARKETING_SERVICE'] ?? '',
    'corps' => json_decode((string) file_get_contents('php://input'), true)]) . "\n", FILE_APPEND);
header('Content-Type: application/json');
echo json_encode(['ok' => true, 'sops' => [['code' => 'SOP-001', 'titre' => 'Ouverture du magasin']]]);
