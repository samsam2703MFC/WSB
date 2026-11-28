<?php
// GET : tout ce que la page doit savoir en s'ouvrant.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    // Les dépôts de l'entreprise se relient seuls : une synchronisation à la première ouverture (une seule fois).
    if (!getenv('TROOPER_SANS_SYNCHRO_AUTO') && !(int) tr_val('SELECT COUNT(*) FROM troop_depots') && tr_reglage('depots.premiere_synchro', '') === '') {
        tr_reglage_ecrire('depots.premiere_synchro', tr_maintenant());
        try { tr_mission_simple('synchro', 'Relier les dépôts de l\'entreprise'); } catch (Throwable $e) { error_log('trooper synchro : ' . $e->getMessage()); }
    }
    [$cle, $source] = tr_cle_anthropic();
    tr_json([
        'reglages' => tr_reglages_publics(),
        'cle' => ['connectee' => $cle !== '', 'source' => $source, 'fin' => $cle !== '' ? substr($cle, 0, 7) . '••••' . substr($cle, -3) : ''],
        'modele' => $cle !== '' ? tr_modele() : (tr_reglage('modele.auto') === '1' ? TR_MODELE_DEFAUT : (string) tr_reglage('modele.choisi')),
        'modeles' => json_decode((string) tr_reglage('modele.liste', '[]'), true) ?: [],
        'effort' => tr_effort(),
        'caractere' => tr_caractere_version(),
        'parametres' => array_column(tr_tous("SELECT cle, texte FROM troop_regles WHERE type = 'parametre'"), 'texte', 'cle'),
        'compteurs' => [
            'depots' => (int) tr_val('SELECT COUNT(*) FROM troop_depots WHERE actif = 1'),
            'api' => (int) tr_val('SELECT COUNT(*) FROM troop_api'),
            'memoire' => (int) tr_val('SELECT COUNT(*) FROM troop_memoire WHERE archive = 0'),
            'en_cours' => (int) tr_val("SELECT COUNT(*) FROM troop_missions WHERE parent_id IS NULL AND statut = 'en_cours'"),
            'attente' => (int) tr_val("SELECT COUNT(*) FROM troop_actions WHERE statut = 'attente'"),
        ],
        'jetons_github' => count(tr_jetons_github()),
        'voix_el' => (function () { [$c, $s] = tr_cle_elevenlabs(); return ['cle' => $c !== '', 'source' => $s, 'voix' => (string) tr_reglage('voix.elevenlabs_voix', '')]; })(),
        'derniere' => tr_question((int) tr_val('SELECT id FROM troop_questions ORDER BY id DESC LIMIT 1')),
    ]);
});
