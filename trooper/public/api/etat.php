<?php
// GET : tout ce que la page doit savoir en s'ouvrant.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    // Un consultant ou un franchisé (29/11/2026) : ce que sa page doit savoir, rien du siège (ni réglages, ni compteurs,
    // ni la fin des clés) ; sa dernière question à lui.
    if (!tr_est_pdg()) {
        $moi = tr_moi();
        $r = array_filter(tr_reglages_publics(), static fn($k) => str_starts_with($k, 'voix.') && $k !== 'voix.elevenlabs_cle'
            || in_array($k, ['langue', 'mains_libres', 'ecoute.moteur'], true), ARRAY_FILTER_USE_KEY);
        [$cle] = tr_cle_anthropic();
        tr_json(['reglages' => $r, 'cle' => ['connectee' => $cle !== '', 'source' => '', 'fin' => ''], 'modele' => tr_modele(), 'modeles' => [],
            'effort' => tr_effort(), 'mots' => ['familles' => [], 'erreurs' => [], 'gardes' => 0, 'le' => ''], 'effort_auto' => true, 'caractere' => 0, 'parametres' => [],
            'compteurs' => ['depots' => 0, 'api' => 0, 'memoire' => 0, 'en_cours' => 0, 'attente' => (int) tr_val("SELECT COUNT(*) FROM ai_tro_actions a JOIN ai_tro_questions q ON q.id = a.question_id AND q.client_id = a.client_id WHERE a.client_id = ? AND a.statut = 'attente' AND q.personne_id = ?", [tr_client(), (int) $moi['id']])],
            'jetons_github' => 0, 'sms' => ['cle' => false, 'source' => '', 'fin' => '', 'expediteur' => ''],
            'voix_el' => (function () { [$c] = tr_cle_elevenlabs(); return ['cle' => $c !== '', 'source' => '', 'voix' => $c !== '' ? tr_el_voix_choisie() : '']; })(),
            'derniere' => tr_question((int) tr_val('SELECT id FROM ai_tro_questions WHERE client_id = ? AND personne_id = ? ORDER BY id DESC LIMIT 1', [tr_client(), (int) $moi['id']])),
            'moi' => tr_moi_public(), 'client' => ['nom' => tr_client_nom()], 'langue' => tr_langue()]);
    }
    // Les rapports des postes à l'heure (src/rapports.php) : le cron du serveur s'en charge ; l'ouverture de Troop en secours.
    // L'accès support (lecture seule, src/exploitants.php) ne lance rien : ni rapports, ni synchronisation.
    $support = tr_support() > 0;
    if (!$support) try { tr_rapports_echus(); } catch (Throwable $e) { error_log('trooper rapports : ' . tr_sans_secret($e->getMessage())); }
    // Les dépôts de l'entreprise se relient seuls : une synchronisation à la première ouverture (une seule fois).
    $c = tr_client();
    if (!$support && !getenv('TROOPER_SANS_SYNCHRO_AUTO') && !(int) tr_val('SELECT COUNT(*) FROM ai_tro_depots WHERE client_id = ?', [$c]) && tr_reglage('depots.premiere_synchro', '') === '') {
        tr_reglage_ecrire('depots.premiere_synchro', tr_maintenant());
        try { tr_mission_simple('synchro', 'Relier les dépôts de l\'entreprise'); } catch (Throwable $e) { error_log('trooper synchro : ' . tr_sans_secret($e->getMessage())); }
    }
    // La clé Anthropic est à la plateforme (lot 2), posée dans la console de l'exploitant (lot 3) : le client sait
    // seulement qu'elle est là ; ni sa fin, ni d'où elle vient.
    [$cle] = tr_cle_anthropic();
    tr_json([
        'reglages' => tr_reglages_publics(),
        'cle' => ['connectee' => $cle !== '', 'source' => '', 'fin' => ''],
        'modele' => $cle !== '' ? tr_modele() : (tr_reglage('modele.auto') === '1' ? TR_MODELE_DEFAUT : (string) tr_reglage('modele.choisi')),
        'modeles' => json_decode((string) tr_plateforme_reglage('modele.liste', '[]'), true) ?: [],
        'effort' => tr_effort(),
        'mots' => (function () { tr_ecoute_mots_a_jour(); $c = json_decode((string) tr_reglage('ecoute.mots_auto_compte', '{}'), true) ?: [];
            return ['familles' => $c['familles'] ?? [], 'erreurs' => $c['erreurs'] ?? [], 'gardes' => count(tr_ecoute_mots()), 'le' => (string) tr_reglage('ecoute.mots_auto_le', '')]; })(),
        'effort_auto' => tr_reglage('effort.auto', '1') === '1',
        'caractere' => tr_caractere_version(),
        'parametres' => array_column(tr_tous("SELECT cle, texte FROM ai_tro_regles WHERE client_id = ? AND type = 'parametre'", [$c]), 'texte', 'cle'),
        'compteurs' => [
            'depots' => (int) tr_val('SELECT COUNT(*) FROM ai_tro_depots WHERE client_id = ? AND actif = 1', [$c]),
            'api' => (int) tr_val('SELECT COUNT(*) FROM ai_tro_api WHERE client_id = ?', [$c]),
            'memoire' => (int) tr_val('SELECT COUNT(*) FROM ai_tro_memoire WHERE client_id = ? AND archive = 0', [$c]),
            'en_cours' => (int) tr_val("SELECT COUNT(*) FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NULL AND statut = 'en_cours'", [$c]),
            'attente' => (int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ? AND statut = 'attente'", [$c]),
        ],
        'jetons_github' => count(tr_jetons_github()),
        'sms' => (function () { [$c, $s] = tr_cle_sms(); return ['cle' => $c !== '', 'source' => $s, 'fin' => $c !== '' ? '••••' . substr($c, -4) : '', 'expediteur' => tr_sms_expediteur()]; })(),   // la connexion smsapi (lot 4)
        'voix_el' => (function () { [$c] = tr_cle_elevenlabs(); return ['cle' => $c !== '', 'source' => '', 'voix' => $c !== '' ? tr_el_voix_choisie() : '']; })(),
        'derniere' => tr_question((int) tr_val("SELECT id FROM ai_tro_questions WHERE client_id = ? AND personne_id IN (SELECT id FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg') ORDER BY id DESC LIMIT 1", [$c, $c])),
        'moi' => tr_moi_public(),
        'client' => ['nom' => tr_client_nom()],   // le nom de l'entreprise (lot 2, tâche 7), pour la page
        'langue' => tr_langue(),                   // la langue de l'écran (lot 3, Task 4) ; Troop parle toujours français
    ]);
});
