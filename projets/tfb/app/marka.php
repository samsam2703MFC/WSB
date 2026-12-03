<?php
// La marque de The Franchise Buddy sur la page de connexion de son Back office
// (projets/_wsb/logowanie.php : <adresse du site>/admin). Le logo vient des assets du site.
declare(strict_types=1);
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }

return [
    'logo'   => 'assets/logo-192.png',
    'podpis' => 'Back office',
];
