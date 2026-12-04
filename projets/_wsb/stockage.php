<?php
// Public : aucune clé n'est ouverte aux pages publiques d'un projet ; elles gardent
// leurs données dans le navigateur. Les écrans internes passent par prive/stockage.php.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? '{"cles":{},"gere":[]}' : '{"ok":0}';
