<?php
// Export JSON de tout ce que Trooper garde pour l'entreprise (propriétaire et administrateurs).
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
if ($ctx['support']) tr_aller('confidentialite', [], t('Accès support : l\'export est réservé à l\'entreprise.'), 'err');
$f = $ctx['firma'];
$data = wsm_ai_export($pdo, (int) $f['id']);
wsm_ai_journal($pdo, (int) $f['id'], (string) $ctx['membre']['email'], 'export', $ctx['support'] ? 'accès support' : '');
$nom = 'trooper-' . preg_replace('/[^a-z0-9]+/', '-', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT', (string) $f['nom']))) . '-' . date('Y-m-d') . '.json';
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nom . '"');
echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
