<?php
// POST {cle, val} : un réglage. Les secrets (clé Anthropic, jetons GitHub, clés d'API) ne repartent jamais vers la page.
// GET ?op=modeles : relit la liste des modèles disponibles.
define('TR_PDG_SEUL', 1);   // le siège seulement (29/11/2026 : Troop s'ouvre aux consultants et aux franchisés)
require __DIR__ . '/_amorce.php';
const TR_REGLABLES = ['modele.auto' => '/^[01]$/', 'modele.choisi' => '/^claude-[a-z0-9-]+$/', 'sousagents.max' => '/^([1-9]|1[0-2])$/', 'web' => '/^[01]$/',
    'voix.nom' => '/^.{0,120}$/u', 'voix.hauteur' => '/^[0-2](\.\d+)?$/', 'voix.vitesse' => '/^[0-2](\.\d+)?$/', 'voix.bips' => '/^[01](\.\d+)?$/',
    'voix.robot' => '/^[01](\.\d+)?$/', 'voix.moteur' => '/^(elevenlabs|navigateur)$/',
    'voix.elevenlabs_voix' => '/^[A-Za-z0-9]{8,40}$/', 'voix.elevenlabs_modele' => '/^[a-z0-9_]{3,60}$/', 'mains_libres' => '/^[01]$/',
    'effort.auto' => '/^[01]$/', 'budget.jour' => '/^\d{1,4}(\.\d{1,2})?$/', 'budget.audit' => '/^\d{1,4}(\.\d{1,2})?$/', 'effort' => '/^(low|medium|high|xhigh|max)$/', 'ecoute.moteur' => '/^(scribe|navigateur)$/', 'ecoute.mots' => '/^[^<>]{0,3000}$/u',
    'sms.expediteur' => '/^[A-Za-z0-9 .\-]{0,11}$/', 'sms.pays' => '/^[1-9]\d{0,3}$/', 'langue' => '/^[a-z]{2}-[A-Z]{2}$/'];
tr_api(function () {
    $in = tr_entree();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        if (($in['op'] ?? '') === 'modeles') {
            tr_reglage_ecrire('modele.decouvert_le', '2000-01-01 00:00:00');
            tr_json(['modele' => tr_modele(), 'modeles' => json_decode((string) tr_reglage('modele.liste', '[]'), true) ?: []]);
        }
        tr_json(['reglages' => tr_reglages_publics()]);
    }
    $cle = (string) ($in['cle'] ?? '');
    $val = $in['val'] ?? null;
    if ($cle === 'anthropic.cle') {
        $v = trim((string) $val);
        tr_reglage_ecrire('anthropic.cle', $v === '' ? null : $v, true);
    } elseif ($cle === 'anthropic.solde') {      // le solde lu dans la Console, en dollars ; daté maintenant
        $v = str_replace([',', ' ', '$'], ['.', '', ''], trim((string) $val));
        if ($v !== '' && !preg_match('/^\d{1,7}(\.\d{1,2})?$/', $v)) tr_erreur('montant en dollars attendu, par exemple 123.45');
        tr_reglage_ecrire('anthropic.solde', $v === '' ? null : $v);
        tr_reglage_ecrire('anthropic.solde_le', $v === '' ? null : tr_maintenant());
    } elseif ($cle === 'anthropic.cle_admin') {  // clé admin de la Console (sk-ant-admin…) : les dépenses de toute l'organisation
        $v = trim((string) $val);
        if ($v !== '' && !str_starts_with($v, 'sk-ant-admin')) tr_erreur('une clé admin commence par sk-ant-admin (Console → Settings → Admin keys)');
        tr_reglage_ecrire('anthropic.cle_admin', $v === '' ? null : $v, true);
    } elseif ($cle === 'sms.smsapi_cle') {        // le jeton SMSAPI (OAuth, permission « sms »)
        $v = trim((string) $val);
        if ($v !== '' && !preg_match('/^[A-Za-z0-9_\-.]{20,200}$/', $v)) tr_erreur('jeton SMSAPI invalide');
        tr_reglage_ecrire('sms.smsapi_cle', $v === '' ? null : $v, true);
    } elseif ($cle === 'ecoute.relire') {        // relire tout de suite les mots du cockpit
        tr_ecoute_mots_a_jour(true);
    } elseif ($cle === 'voix.elevenlabs_cle') {
        $v = trim((string) $val);
        tr_reglage_ecrire('voix.elevenlabs_cle', $v === '' ? null : $v, true);
    } elseif ($cle === 'github.jeton') {          // ajoute un jeton (un par compte GitHub)
        $v = trim((string) $val);
        if (!preg_match('/^(gh[pousr]_|github_pat_)[A-Za-z0-9_]{20,}$/', $v)) tr_erreur('jeton GitHub invalide (ghp_… ou github_pat_…)');
        $j = json_decode((string) tr_reglage('github.jetons', '[]'), true) ?: [];
        if (!in_array($v, $j, true)) $j[] = $v;
        tr_reglage_ecrire('github.jetons', json_encode(array_values($j)), true);
    } elseif ($cle === 'github.vider') {
        tr_reglage_ecrire('github.jetons', null);
    } elseif (preg_match('/^api\.(\d+)\.cle$/', $cle, $m)) {
        if (!tr_un('SELECT id FROM ai_tro_api WHERE id = ?', [(int) $m[1]])) tr_erreur('API inconnue', 404);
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
