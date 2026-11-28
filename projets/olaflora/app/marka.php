<?php
// La marque d'Ola flora sur la page de connexion de son panel (projets/_wsb/logowanie.php :
// https://olaflora.pl/admin). Les polices et les couleurs viennent du design system du site
// (_ds/…/tokens), le logo de ses assets.
declare(strict_types=1);
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }

return [
    'logo'   => 'assets/ola-flora/logotyp-poziom-black.png',
    'podpis' => 'Panel',
    // La boutique logée dans le site (webshops/olaflora-sklep : projet_dossier) : sa console est à
    // olaflora.pl/sklep/backoffice/, ouverte depuis le Back office (« Sklep », _wsb/sklep.php).
    'sklep'  => 'sklep',
];
