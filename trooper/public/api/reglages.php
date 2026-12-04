<?php
// POST {cle, val} : un réglage du client. Les secrets (jetons GitHub, SMSAPI, clés d'API) ne repartent jamais vers la page.
// Les clés de la plateforme (Anthropic, ElevenLabs, le solde : TR_REGLAGES_PLATEFORME, lot 2) ne s'écrivent pas ici : 403,
// et le message dit où les poser (bin/plateforme.php, sur le serveur).
// GET ?op=modeles : relit la liste des modèles disponibles.
// La maison du client (lot 2, tâche 7 : TR_REGLAGES_MAISON, src/maison.php) : visuel.polices, visuel.sites,
// visuel.modeles, ecoute.mots_maison, ecoute.sources, depots.connus, en liste JSON (ou son texte) ; leur forme est
// vérifiée (400 et la forme attendue, rien d'écrit) ; une liste vide les efface. Le fuseau : un nom IANA (Asia/Tokyo, UTC…).
// Les autres réglages attendent une valeur simple : reçus en liste ou en objet, 400 (rien d'écrit, rien d'effacé).
// L'adresse de l'ERP (erp.url) ne se pose pas d'ici : elle reçoit les mots de passe (php bin/connexion.php erp, sur le serveur).
define('TR_PDG_SEUL', 1);   // le siège seulement (29/11/2026 : Troop s'ouvre aux consultants et aux franchisés)
require __DIR__ . '/_amorce.php';
const TR_REGLABLES = ['modele.auto' => '/^[01]$/', 'modele.choisi' => '/^claude-[a-z0-9-]+$/', 'sousagents.max' => '/^([1-9]|1[0-2])$/', 'web' => '/^[01]$/',
    'voix.nom' => '/^.{0,120}$/u', 'voix.hauteur' => '/^[0-2](\.\d+)?$/', 'voix.vitesse' => '/^[0-2](\.\d+)?$/', 'voix.bips' => '/^[01](\.\d+)?$/',
    'voix.robot' => '/^[01](\.\d+)?$/', 'voix.moteur' => '/^(elevenlabs|navigateur)$/',
    'voix.elevenlabs_voix' => '/^[A-Za-z0-9]{8,40}$/', 'voix.elevenlabs_modele' => '/^[a-z0-9_]{3,60}$/', 'mains_libres' => '/^[01]$/',
    'effort.auto' => '/^[01]$/', 'budget.jour' => '/^\d{1,4}(\.\d{1,2})?$/', 'budget.audit' => '/^\d{1,4}(\.\d{1,2})?$/', 'effort' => '/^(low|medium|high|xhigh|max)$/', 'ecoute.moteur' => '/^(scribe|navigateur)$/', 'ecoute.mots' => '/^[^<>]{0,3000}$/u',
    'sms.expediteur' => '/^[A-Za-z0-9 .\-]{0,11}$/', 'sms.pays' => '/^[1-9]\d{0,3}$/', 'langue' => '/^[a-z]{2}-[A-Z]{2}$/'];
/** Les réglages qui attendent une valeur simple (un texte, un nombre) : tous ceux de cette page, hors la maison du client
 *  (des listes JSON, src/maison.php) et les ordres sans valeur (ecoute.relire, github.vider). */
function tr_reglage_simple(string $cle): bool {
    return isset(TR_REGLABLES[$cle]) || in_array($cle, ['fuseau', 'sms.smsapi_cle', 'github.jeton'], true) || preg_match('/^api\.\d+\.cle$/', $cle) === 1;
}
tr_api(function () {
    $in = tr_entree();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        if (($in['op'] ?? '') === 'modeles') {
            tr_reglage_ecrire('modele.decouvert_le', '2000-01-01 00:00:00');
            tr_json(['modele' => tr_modele(), 'modeles' => json_decode((string) tr_plateforme_reglage('modele.liste', '[]'), true) ?: []]);
        }
        tr_json(['reglages' => tr_reglages_publics()]);
    }
    $cle = (string) ($in['cle'] ?? '');
    $val = $in['val'] ?? null;
    if (in_array($cle, TR_REGLAGES_PLATEFORME, true)) {   // la clé Anthropic, la clé admin, le solde, la clé ElevenLabs…
        tr_erreur('clé de la plateforme : sur le serveur, php bin/plateforme.php ecrire ' . $cle, 403);
    } elseif ($val !== null && !is_scalar($val) && tr_reglage_simple($cle)) {   // une liste ou un objet : refusé, pas lu « Array » ni effacé
        tr_erreur("$cle : une valeur simple est attendue (un texte ou un nombre), pas une liste ni un objet");
    } elseif ($cle === 'sms.smsapi_cle') {        // le jeton SMSAPI (OAuth, permission « sms »)
        $v = trim((string) $val);
        if ($v !== '' && !preg_match('/^[A-Za-z0-9_\-.]{20,200}$/', $v)) tr_erreur('jeton SMSAPI invalide');
        tr_reglage_ecrire('sms.smsapi_cle', $v === '' ? null : $v, true);
    } elseif (isset(TR_REGLAGES_MAISON[$cle])) {   // la maison du client : sa forme vérifiée, puis rangée normalisée
        try { $v = tr_maison_valider($cle, $val); } catch (InvalidArgumentException $e) { tr_erreur($e->getMessage()); }
        tr_reglage_ecrire($cle, $v);
    } elseif ($cle === 'fuseau') {               // le fuseau du client : « aujourd'hui », les heures des rapports et des contrôles
        $v = trim((string) $val);
        if ($v !== '' && !tr_fuseau_valable($v)) tr_erreur('fuseau : un nom IANA est attendu (America/Montreal, Asia/Tokyo, UTC…)');
        tr_reglage_ecrire('fuseau', $v === '' ? null : $v);
    } elseif ($cle === 'ecoute.relire') {        // relire tout de suite les mots des sources
        tr_ecoute_mots_a_jour(true);
    } elseif ($cle === 'github.jeton') {          // ajoute un jeton (un par compte GitHub)
        $v = trim((string) $val);
        if (!preg_match('/^(gh[pousr]_|github_pat_)[A-Za-z0-9_]{20,}$/', $v)) tr_erreur('jeton GitHub invalide (ghp_… ou github_pat_…)');
        $j = json_decode((string) tr_reglage('github.jetons', '[]'), true) ?: [];
        if (!in_array($v, $j, true)) $j[] = $v;
        tr_reglage_ecrire('github.jetons', json_encode(array_values($j)), true);
    } elseif ($cle === 'github.vider') {
        tr_reglage_ecrire('github.jetons', null);
    } elseif (preg_match('/^api\.(\d+)\.cle$/', $cle, $m)) {
        if (!tr_un('SELECT id FROM ai_tro_api WHERE id = ? AND client_id = ?', [(int) $m[1], tr_client()])) tr_erreur('API inconnue', 404);
        $v = trim((string) $val);
        tr_reglage_ecrire($cle, $v === '' ? null : $v, true);
    } elseif (isset(TR_REGLABLES[$cle])) {
        if ($cle === 'effort' && !in_array($val, ['high', 'xhigh'], true)) tr_erreur('effort du travail : high (Élevé) ou xhigh (Extra)');
        $v = (string) $val;
        if (!preg_match(TR_REGLABLES[$cle], $v)) tr_erreur('valeur invalide pour ' . $cle);
        tr_reglage_ecrire($cle, $v);
    } else tr_erreur('réglage inconnu');
    tr_json(['ok' => true, 'reglages' => tr_reglages_publics()]);
});
