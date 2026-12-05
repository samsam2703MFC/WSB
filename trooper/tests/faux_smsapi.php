<?php
// Un faux SMSAPI pour les tests : POST /sms.do (jeton Bearer, expéditeur « NonValide » refusé comme chez SMSAPI : 14) ;
// GET /profile, le compte (l'essai d'une connexion smsapi, lot 4).
header('Content-Type: application/json');
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer sms-test-jeton-factice-1234567890') { echo json_encode(['error' => 101, 'message' => 'Authorization failed']); exit; }
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/profile') { echo json_encode(['name' => 'Compte essai', 'points' => 12.5]); exit; }
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/sms.do') { http_response_code(404); exit; }
file_put_contents((string) getenv('FAUX_SMS_JOURNAL'), json_encode($_POST, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
if (($_POST['from'] ?? '') === 'NonValide') { echo json_encode(['error' => 14, 'message' => 'Invalid from field']); exit; }
echo json_encode(['count' => 1, 'list' => [['id' => 'SMS' . count(file((string) getenv('FAUX_SMS_JOURNAL'))), 'points' => 0.16, 'number' => $_POST['to'] ?? '', 'status' => 'QUEUE']]]);
