<?php
// GET : les questions et les missions (et l'ordonnanceur passe : rien ne reste coincé).
// POST {op: arreter|confirmer|refuser, id} : arrêter une mission, confirmer/refuser une action. Une écriture dans une
// API saisie (genre « api ») ne se confirme que par la personne qui l'a demandée.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $in = tr_entree();
    // Chacun ses questions (29/11/2026) : un consultant ou un franchisé ne voit et ne confirme que les siennes ; le PDG,
    // celles des comptes PDG (le dirigeant du client et les autres comptes du siège au profil PDG). Les missions sont au PDG.
    // Le client courant (lot 2) : une question, une action ou une mission d'un autre client répond comme une ligne absente.
    $pdg = tr_est_pdg();
    $c = tr_client();
    [$miennes, $miennesP] = $pdg ? ["personne_id IN (SELECT id FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg')", [$c]]
        : ['personne_id = ?', [(int) tr_moi()['id']]];
    $aMoi = static fn(int $qid): bool => $pdg || (int) tr_val('SELECT personne_id FROM ai_tro_questions WHERE id = ? AND client_id = ?', [$qid, $c]) === (int) tr_moi()['id'];
    if (tr_methode() === 'POST') {
        $id = (int) ($in['id'] ?? 0);
        if (in_array((string) ($in['op'] ?? ''), ['refuser', 'confirmer'], true) && !$pdg) {
            $qa = (int) tr_val('SELECT question_id FROM ai_tro_actions WHERE id = ? AND client_id = ?', [$id, $c]);
            if (!$qa || !$aMoi($qa)) tr_erreur(tr_t('action introuvable'), 404);
        }
        switch ((string) ($in['op'] ?? '')) {
            case 'arreter': if (!$pdg) tr_erreur(tr_t('réservé au siège'), 403); tr_mission_arreter($id); break;
            case 'refuser':
                tr_q("UPDATE ai_tro_actions SET statut = 'refuse', maj = ? WHERE id = ? AND client_id = ? AND statut = 'attente'", [tr_maintenant(), $id, $c]);
                break;
            case 'confirmer': {
                $a = tr_un("SELECT * FROM ai_tro_actions WHERE id = ? AND client_id = ? AND statut = 'attente'", [$id, $c]);
                if (!$a) tr_erreur(tr_t('action introuvable ou déjà traitée'), 404);
                // une écriture dans une API saisie (lot 4, Task 3) : confirmée par la personne qui l'a demandée, elle
                // seule, le dirigeant compris (src/api_manuelle.php, tr_api_confirmee)
                if ($a['genre'] === 'api' && (int) $a['personne_id'] !== (int) tr_moi()['id']) tr_erreur(tr_t('action introuvable ou déjà traitée'), 404);
                if ($a['genre'] === 'facebook') {   // le post Facebook : publié par le module Social (src/facebook.php)
                    try { tr_fb_publier($id); } catch (Throwable $e) { /* l'échec est gardé dans l'action */ }
                    if ($a['question_id'] && !(int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ? AND question_id = ? AND statut = 'attente'", [$c, (int) $a['question_id']]))
                        tr_q("UPDATE ai_tro_questions SET statut = 'repondu' WHERE id = ? AND client_id = ? AND statut = 'attente'", [(int) $a['question_id'], $c]);
                    break;
                }
                // la prendre : seulement si elle attend toujours, et une seule fois. Deux confirmations en même temps
                // (deux onglets, un double clic) lisent toutes deux « attente » ; une seule la fait passer « en_cours »,
                // l'autre répond comme une action déjà traitée et rien ne part deux fois (revue de la Task 3, T3-h).
                if (tr_q("UPDATE ai_tro_actions SET statut = 'en_cours', maj = ? WHERE id = ? AND client_id = ? AND statut = 'attente'", [tr_maintenant(), $id, $c])->rowCount() !== 1)
                    tr_erreur(tr_t('action introuvable ou déjà traitée'), 404);
                try {
                    $p = json_decode((string) $a['params'], true) ?: [];
                    if ($a['genre'] === 'sms') {
                        $r = tr_sms_envoyer((string) $p['numero'], (string) $p['message']);
                        $url = "SMS envoyé à {$r['a']} par {$r['plateforme']}" . ($r['id'] !== '' ? " (id {$r['id']})" : '') . ($r['expediteur'] !== '' ? ", expéditeur {$r['expediteur']}" : '');
                    } elseif ($a['genre'] === 'audit') {
                        $mid = tr_analyse_complete_lancer((float) ($p['plafond'] ?? 0), $a['question_id'] ? (int) $a['question_id'] : null);
                        $url = "Analyse complète #$mid lancée (plafond " . tr_euros((float) $p['plafond']) . ' €) : son avancement dans Questions';
                    } elseif ($a['genre'] === 'formation') {
                        $url = tr_formation_confirmee($p);   // un refus du cockpit (jeton, route fermée) dit en clair
                    } elseif ($a['genre'] === 'api') {
                        $url = tr_api_confirmee($a);   // « connexion retirée », « opération plus permise » : rien ne part
                    } else $url = tr_pull_request(tr_depot((string) $p['depot']), (string) $p['titre'], (string) $p['description'], (array) $p['fichiers']);
                    tr_maj('ai_tro_actions', $id, ['statut' => 'fait', 'resultat' => $url, 'signale' => 0, 'maj' => tr_maintenant()]);
                } catch (Throwable $e) {   // un refus voulu (le cockpit, GitHub, SMSAPI) dit en clair ; une panne, jamais son texte (I1)
                    tr_maj('ai_tro_actions', $id, ['statut' => 'erreur', 'resultat' => tr_message_personne($e, "action #$id"), 'signale' => 0, 'maj' => tr_maintenant()]);
                }
                if ($a['question_id'] && !(int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ? AND question_id = ? AND statut = 'attente'", [$c, (int) $a['question_id']]))
                    tr_q("UPDATE ai_tro_questions SET statut = 'repondu' WHERE id = ? AND client_id = ? AND statut = 'attente'", [(int) $a['question_id'], $c]);
                break;
            }
            default: tr_erreur(tr_t('opération inconnue'));
        }
    }
    // GET ?id=N : une question seule (la page la suit quand le flux de parler.php a été coupé).
    if (isset($_GET['id'])) {
        $q = tr_question((int) $_GET['id']);
        if (!$q || !$aMoi((int) $q['id'])) tr_erreur(tr_t('question introuvable'), 404);
        tr_json(['question' => $q]);
    }
    if ($pdg) tr_ordonnancer();
    $q = array_map(fn($r) => tr_question((int) $r['id']), tr_tous("SELECT id FROM ai_tro_questions WHERE client_id = ? AND $miennes ORDER BY id DESC LIMIT 60", [$c, ...$miennesP]));
    tr_json(['questions' => $q, 'missions' => $pdg ? tr_missions_liste(30) : []]);
});
