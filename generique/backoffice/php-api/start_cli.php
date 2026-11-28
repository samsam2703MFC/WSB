<?php
// ============================================================================
//  start_cli.php — l'avancement de « Start sklepu » d'UNE boutique, en JSON,
//  pour le siège.
//
//  POURQUOI UN PROCESSUS À PART. Les étapes se prouvent par la configuration
//  de la boutique (Stripe, poste, KSeF…), et cette configuration est un état
//  global du processus PHP (wsm_config, ses surcouches, ses caches). Le siège
//  ne peut pas « devenir » une boutique le temps d'une lecture sans risquer
//  de mélanger deux configurations. Il lance donc ce script avec le fichier
//  de la boutique (WSM_CONFIG_FILE), exactement comme wsm lance migrate.php :
//  la boutique se juge elle-même, avec ses propres règles (start.php).
//
//  LECTURE SEULE : ni schéma, ni seed, ni écriture — wsm_bootstrap() n'est
//  PAS appelé (il créerait des tables dans une base neuve).
//
//    WSM_CONFIG_FILE=/srv/webshops/boutiques/<b>/config.php php start_cli.php
//    → {"ok":true,"fait":9,"razem":13,"nastepny":"platnosci","etapy":[…]}
// ============================================================================
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/db.php';

function start_cli_sortie(array $d): never {
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

try {
    $cfg = wsm_config();
    // Une base SQLite absente n'est pas « vide » : wsm_pdo() la créerait.
    if (($cfg['engine'] ?? '') !== 'mysql' && !is_file((string) ($cfg['sqlite_path'] ?? ''))) {
        start_cli_sortie(['ok' => false, 'blad' => 'Baza sklepu nie istnieje.']);
    }
    $pdo = wsm_pdo();
    require_once __DIR__ . '/settings.php';
    wsm_settings_apply($pdo);
    require_once __DIR__ . '/start.php';
    $etapy = wsm_start_etapy();
    $etat  = wsm_start_etat($pdo);
    $av    = wsm_start_avancement($pdo, $etat);
    $out = [];
    foreach ($etapy as $k => $e) {
        $out[] = ['k' => $k, 'tytul' => $e['tytul'], 'po_co' => $e['po_co'], 'opcja' => !empty($e['opcja'])] + $etat[$k];
    }
    start_cli_sortie(['ok' => true, 'fait' => $av['fait'], 'razem' => $av['razem'], 'nastepny' => $av['nastepny'],
        'nastepny_tytul' => $av['nastepny'] !== null ? $etapy[$av['nastepny']]['tytul'] : '', 'etapy' => $out]);
} catch (Throwable $e) {
    start_cli_sortie(['ok' => false, 'blad' => 'Nie udało się sprawdzić: ' . mb_substr($e->getMessage(), 0, 160)]);
}
