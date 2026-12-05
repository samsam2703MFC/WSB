<?php
// ============================================================================
//  Trooper — l'assistant « Bienvenue » du back office (lot 3 du socle, Task 8, 05/12/2026 ; spec des assistants 5.3 ;
//  maquettes docs/maquettes/lot3/bo-2 à bo-5, validées par le PDG). La mise en route d'un client par son dirigeant :
//  ses connexions (lecture seule au lot 3), son équipe, ses agents, puis ce qui reste. Chaque étape s'enregistre en
//  avançant (le réglage `bienvenue` du client) ; à la reconnexion, l'assistant reprend à la première étape non faite ;
//  fini, il ne revient plus, et « Que veux-tu faire ? » garde « Ajouter une personne » et « Choisir mes agents »
//  (public/admin/admin.js).
//  Le dirigeant seul : la page (public/api/admin.php) est TR_PDG_SEUL, les autres y ont 403.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les étapes, dans l'ordre. Les trois premières se marquent faites ; « fin » pose fini. */
const TR_BIENVENUE_ETAPES = ['connexions', 'equipe', 'agents', 'fin'];

/** Le réglage `bienvenue` du client courant, lu avec indulgence : {"faites": [...], "fini": bool}. Une étape inconnue
 *  ou en double est écartée ; les faites suivent l'ordre des étapes ; un réglage abîmé vaut « rien de fait ». */
function tr_bienvenue_lire(): array {
    $r = json_decode((string) tr_reglage('bienvenue', ''), true);
    $r = is_array($r) ? $r : [];
    $faites = is_array($r['faites'] ?? null) ? $r['faites'] : [];
    return ['faites' => array_values(array_filter(array_slice(TR_BIENVENUE_ETAPES, 0, 3), static fn($e) => in_array($e, $faites, true))),
        'fini' => ($r['fini'] ?? false) === true];
}

/**
 * Ce qui est branché chez le client courant, en lecture seule et sans aucune clé (rien que oui ou non) : chaque
 * connexion du groupe sous son nom (`cockpit`, `social`, `marketing`, `landing` : TR_CONNEXION_TYPES), le compte SMS
 * du client (le jeton de sa connexion `smsapi`, lot 4) et `api`, le nombre des API saisies à la main (« API de votre
 * système ») : ses connexions manuelles actives (lot 4, Task 3 ; Ruling T3-e).
 */
function tr_bienvenue_connexions(): array {
    $c = [];
    foreach (['cockpit', 'social', 'marketing', 'landing'] as $t) $c[$t] = tr_a_connexion($t);
    $api = (int) tr_val("SELECT COUNT(*) FROM ai_tro_connexions WHERE client_id = ? AND type = 'manuelle' AND actif = 1", [tr_client()]);
    return $c + ['sms' => tr_cle_sms()[0] !== '', 'api' => $api];
}

/**
 * La mise en route du client courant : les étapes, celles qui sont faites, fini ou non, ce qui reste (une liste courte,
 * dans la langue de la personne : aucune connexion ; seul dans l'équipe ; aucun agent actif), l'étape de chaque
 * reste (`reste_etapes`) et les connexions (tr_bienvenue_connexions). Ne lit que : rien ne s'écrit (l'accès support).
 */
function tr_bienvenue(): array {
    $b = tr_bienvenue_lire();
    $c = tr_bienvenue_connexions();
    $reste = [];
    // « Aucune connexion » : rien de branché, toutes comprises (le Marketing et Landing aussi)
    if (!array_filter($c)) $reste['connexions'] = tr_t('Aucune connexion');
    if ((int) tr_val('SELECT COUNT(*) FROM ai_tro_personnes WHERE client_id = ? AND actif = 1', [tr_client()]) <= 1) $reste['equipe'] = tr_t('Seul dans l\'équipe');
    if (!tr_roles()) $reste['agents'] = tr_t('Aucun agent actif');
    return ['etapes' => TR_BIENVENUE_ETAPES, 'faites' => $b['faites'], 'fini' => $b['fini'],
        'reste' => array_values($reste), 'reste_etapes' => array_keys($reste), 'connexions' => $c];
}

/** Marque une étape faite (« fin » pose fini ; fini, une étape rouverte ne le défait pas) et rend la mise en route.
 *  Une étape inconnue : InvalidArgumentException, rien d'écrit. */
function tr_bienvenue_avancer(string $etape): array {
    if (!in_array($etape, TR_BIENVENUE_ETAPES, true)) throw new InvalidArgumentException(tr_t('étape inconnue'));
    $b = tr_bienvenue_lire();
    if ($etape === 'fin') $b['fini'] = true;
    else $b['faites'] = array_values(array_filter(array_slice(TR_BIENVENUE_ETAPES, 0, 3), static fn($e) => $e === $etape || in_array($e, $b['faites'], true)));
    tr_reglage_ecrire('bienvenue', json_encode(['faites' => $b['faites'], 'fini' => $b['fini']]));
    return tr_bienvenue();
}
