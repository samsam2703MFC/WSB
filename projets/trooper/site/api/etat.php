<?php
// GET : tout ce que la page doit savoir en s'ouvrant.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    [$cle, $source] = tr_cle_anthropic();
    tr_json([
        'reglages' => tr_reglages_publics(),
        'cle' => ['connectee' => $cle !== '', 'source' => $source, 'fin' => $cle !== '' ? substr($cle, 0, 7) . '••••' . substr($cle, -3) : ''],
        'modele' => $cle !== '' ? tr_modele() : (tr_reglage('modele.auto') === '1' ? TR_MODELE_DEFAUT : (string) tr_reglage('modele.choisi')),
        'modeles' => json_decode((string) tr_reglage('modele.liste', '[]'), true) ?: [],
        'effort' => tr_effort(),
        'caractere' => tr_caractere_version(),
        'parametres' => array_column(tr_tous("SELECT cle, texte FROM tr_regles WHERE type = 'parametre'"), 'texte', 'cle'),
        'compteurs' => [
            'depots' => (int) tr_val('SELECT COUNT(*) FROM tr_depots WHERE actif = 1'),
            'api' => (int) tr_val('SELECT COUNT(*) FROM tr_api'),
            'memoire' => (int) tr_val('SELECT COUNT(*) FROM tr_memoire WHERE archive = 0'),
            'en_cours' => (int) tr_val("SELECT COUNT(*) FROM tr_missions WHERE parent_id IS NULL AND statut = 'en_cours'"),
            'attente' => (int) tr_val("SELECT COUNT(*) FROM tr_actions WHERE statut = 'attente'"),
        ],
        'jetons_github' => count(tr_jetons_github()),
        'derniere' => tr_question((int) tr_val('SELECT id FROM tr_questions ORDER BY id DESC LIMIT 1')),
    ]);
});
