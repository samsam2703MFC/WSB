<?php
// La console de l'exploitant (lot 3 du socle, Task 2 ; src/exploitants.php). L'exploitant y entre par un code SMS à son
// numéro (but « console » : seul un exploitant actif en reçoit un, P3) ; sa session (cookie trooper_console, 12 heures)
// est à part de toute session d'un client, et la page ne fixe aucun client : chaque requête sur les données d'un client
// nomme son client_id (la garde stricte).
//   POST {op: 'code', telephone}         → {message} : toujours le même (TR_SMS_MESSAGE), le code part après la réponse.
//   POST {op: 'verifier', telephone, code} → {connecte, exploitant} et le cookie, avec celui de l'appareil (troop_a,
//                                          comme l'appli : A3) ; 401 sinon. Durée fixe (T1-7).
//   POST {op: 'sortir'}                  → la session close, le cookie effacé.
//   GET                                  → {connecte, exploitant, langue} : la session du cookie, s'il y en a une ; langue :
//                                          celle de l'écran (le cookie trooper_langue, sinon le navigateur, src/langues.php).
// Le reste demande la session (401 {connexion: true} sinon) :
//   GET  op=clients                      → {clients, total_mois_eur} : sans budget, au-delà du budget, actifs, suspendus (T2-4).
//   GET  op=client&id=                   → la page d'un client (404 : inconnu).
//   GET  op=client_conso&id=&mois=AAAA-MM → sa consommation du mois : par genre, par modèle Claude, par jour (400 : mois illisible).
//   GET  op=slug_libre&slug=             → {libre}.
//   GET  op=plateforme_reglages          → {reglages} : les secrets masqués (••••1234).
//   POST op=client_creer                 → {id} ; 400 {erreur, champ} : la saisie refusée, rien d'écrit.
//   POST op=client_budget {id, budget_mois_eur}, client_suspendre {id}, client_reprendre {id}, support_ouvrir {id},
//        plateforme_reglage_ecrire {cle, val}.
define('TR_CONSOLE', 1);
require __DIR__ . '/_amorce.php';

tr_api(function () {
    $poste = tr_methode() === 'POST';
    $in = tr_entree();
    $op = (string) ($in['op'] ?? '');
    $exploitant = static fn(?array $s) => ['connecte' => $s !== null, 'exploitant' => $s ? ['nom' => $s['nom']] : null, 'langue' => tr_langue()];

    // L'entrée : un code SMS, comme l'appli.
    if ($poste && $op === 'code') {
        $saisi = (string) ($in['telephone'] ?? '');
        $tel = tr_tel_normaliser($saisi);
        if ($tel === '') tr_erreur(tr_tel_sans_indicatif($saisi) ? tr_t(TR_TEL_SANS_INDICATIF) : tr_t('Numéro de portable illisible.'), 422);
        $ip = tr_ip_client();
        tr_json_puis(['message' => tr_t(TR_SMS_MESSAGE)], fn() => tr_sms_code_demander('console', $tel, $ip, tr_appareil_reconnu($tel)));
    }
    if ($poste && $op === 'verifier') {
        $fin = microtime(true) + TR_SMS_VERIFIER_DUREE;
        $tel = tr_tel_normaliser((string) ($in['telephone'] ?? ''));
        $e = tr_sms_code_verifier('console', $tel, (string) ($in['code'] ?? ''), tr_ip_client()) ? tr_exploitant_du_tel($tel) : null;
        if ($e === null) { tr_attendre_jusqua($fin); tr_erreur(tr_t('Code faux ou expiré.'), 401); }
        tr_console_ouvrir($e['id']);
        tr_appareil_poser($tel);   // comme l'appli (T1-9, A3) : des adresses qui épuisent son numéro ne le tiennent pas dehors
        tr_attendre_jusqua($fin);
        tr_json(['connecte' => true, 'exploitant' => ['nom' => $e['nom']]]);
    }
    if ($poste && $op === 'sortir') { tr_console_sortir(); tr_json(['connecte' => false]); }

    $s = tr_console_session();
    if (!$poste && $op === '') tr_json($exploitant($s));
    if ($s === null) tr_json(['erreur' => tr_t('connexion exigée'), 'connexion' => true], 401);

    $id = (int) ($in['id'] ?? 0);
    $inconnu = static fn() => tr_erreur(tr_t('Client inconnu.'), 404);
    if (!$poste) {
        switch ($op) {
            case 'clients': {
                $l = tr_console_clients();
                $total = array_sum(array_map(static fn($c) => (int) tr_eur_unites($c['conso_mois_eur']), $l));
                tr_json(['clients' => $l, 'total_mois_eur' => tr_unites_eur2($total)]);
            }
            case 'client': tr_json(tr_console_client($id) ?? $inconnu());
            case 'client_conso': {
                if (!tr_console_client($id)) $inconnu();
                $mois = (string) ($in['mois'] ?? '');
                try { tr_json(tr_conso_detail($id, $mois === '' ? null : $mois)); }
                catch (InvalidArgumentException $e) { tr_erreur($e->getMessage(), 400); }
            }
            case 'slug_libre': {
                $slug = (string) ($in['slug'] ?? '');
                tr_json(['libre' => tr_slug_valable($slug) && tr_slug_libre($slug)]);
            }
            case 'plateforme_reglages': tr_json(['reglages' => tr_console_plateforme_reglages()]);
        }
        tr_erreur(tr_t('opération inconnue'), 400);
    }

    try {
        switch ($op) {
            case 'client_creer': tr_json(['id' => tr_client_nouveau($in)]);
            case 'client_budget': tr_console_budget_poser($id, $in['budget_mois_eur'] ?? null); tr_json(['ok' => true, 'budget' => tr_console_budget($id)]);
            case 'client_suspendre': tr_json(['ok' => true, 'missions_arretees' => tr_console_statut($id, true)]);
            case 'client_reprendre': tr_console_statut($id, false); tr_json(['ok' => true]);
            case 'support_ouvrir': tr_support_ouvrir($s['exploitant_id'], $id); tr_json(['ok' => true, 'adresse' => '/']);
            case 'plateforme_reglage_ecrire': {
                $cle = (string) ($in['cle'] ?? '');
                $val = $in['val'] ?? '';
                if (!is_scalar($val)) tr_erreur(tr_t('une valeur simple est attendue'), 400);
                tr_plateforme_cle_saisir($cle, (string) $val);
                tr_json(['ok' => true, 'reglages' => tr_console_plateforme_reglages()]);
            }
        }
    } catch (TrChampRefuse $e) {
        tr_json(['erreur' => $e->getMessage(), 'champ' => $e->champ], 400);
    } catch (InvalidArgumentException $e) {
        $code = in_array($e->getCode(), [400, 404, 409], true) ? $e->getCode() : 400;
        tr_erreur(tr_sans_secret($e->getMessage()), $code);
    }
    tr_erreur(tr_t('opération inconnue'), 400);
});
