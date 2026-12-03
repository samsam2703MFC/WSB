<?php
// La marque de The Franchise Buddy sur la page de connexion de son Back office
// (projets/_wsb/logowanie.php : <adresse du site>/admin) : numéro de téléphone, code par SMS,
// session de 24 heures, comme les autres sites WSB. Le logo vient des assets du site ; la page
// et le SMS sont en français ; les couleurs sont celles du site (assets/site.css).
declare(strict_types=1);
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }

return [
    'logo'   => 'assets/logo-192.png',
    'logo_largeur' => 72,                  // le logo est carré : petit, au-dessus du nom
    'podpis' => 'The Franchise Buddy · Back office',
    'langue' => 'fr',
    'kolory' => [
        'tlo'    => '#F4EFE8',
        'karta'  => '#FFFFFF',
        'tekst'  => '#222222',
        'doux'   => '#66625D',
        'bord'   => 'rgba(34, 34, 34, 0.22)',
        'action' => '#8D1D2C',
        'info'   => '#EAE4DC',
        'police' => '-apple-system, BlinkMacSystemFont, "Helvetica Neue", "Segoe UI", Roboto, Arial, sans-serif',
    ],
];
