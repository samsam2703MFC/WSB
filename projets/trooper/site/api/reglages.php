<?php
// POST {cle, val} : un réglage. Les secrets (clé Anthropic, jetons GitHub, clés d'API) ne repartent jamais vers la page.
// GET ?op=modeles : relit la liste des modèles disponibles.
require __DIR__ . '/_amorce.php';
const TR_REGLABLES = ['modele.auto' => '/^[01]$/', 'modele.choisi' => '/^claude-[a-z0-9-]+$/', 'sousagents.max' => '/^([1-9]|1[0-2])$/', 'web' => '/^[01]$/',
    'voix.nom' => '/^.{0,120}$/u', 'voix.hauteur' => '/^[0-2](\.\d+)?$/', 'voix.vitesse' => '/^[0-2](\.\d+)?$/', 'voix.bips' => '/^[01](\.\d+)?$/',
    'voix.robot' => '/^[01](\.\d+)?$/', 'voix.moteur' => '/^(elevenlabs|navigateur)$/',
    'voix.elevenlabs_voix' => '/^[A-Za-z0-9]{8,40}$/', 'voix.elevenlabs_modele' => '/^[a-z0-9_]{3,60}$/', 'mains_libres' => '/^[01]$/', 'langue' => '/^[a-z]{2}-[A-Z]{2}$/'];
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
        if (!tr_un('SELECT id FROM troop_api WHERE id = ?', [(int) $m[1]])) tr_erreur('API inconnue', 404);
        $v = trim((string) $val);
        tr_reglage_ecrire($cle, $v === '' ? null : $v, true);
    } elseif (isset(TR_REGLABLES[$cle])) {
        if ($cle === 'effort') tr_erreur('l\'effort est verrouillé sur Extra');
        $v = (string) $val;
        if (!preg_match(TR_REGLABLES[$cle], $v)) tr_erreur('valeur invalide pour ' . $cle);
        tr_reglage_ecrire($cle, $v);
    } else tr_erreur('réglage inconnu');
    tr_json(['ok' => true, 'reglages' => tr_reglages_publics()]);
});
