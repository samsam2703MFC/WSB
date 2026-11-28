<?php
// GET : les questions et les missions (et l'ordonnanceur passe : rien ne reste coincé).
// POST {op: arreter|confirmer|refuser, id} : arrêter une mission, confirmer/refuser une action.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $in = tr_entree();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $id = (int) ($in['id'] ?? 0);
        switch ((string) ($in['op'] ?? '')) {
            case 'arreter': tr_mission_arreter($id); break;
            case 'refuser':
                tr_q("UPDATE troop_actions SET statut = 'refuse', maj = ? WHERE id = ? AND statut = 'attente'", [tr_maintenant(), $id]);
                break;
            case 'confirmer': {
                $a = tr_un("SELECT * FROM troop_actions WHERE id = ? AND statut = 'attente'", [$id]);
                if (!$a) tr_erreur('action introuvable ou déjà traitée', 404);
                tr_maj('troop_actions', $id, ['statut' => 'en_cours', 'maj' => tr_maintenant()]);
                try {
                    $p = json_decode((string) $a['params'], true) ?: [];
                    if ($a['genre'] === 'formation') {
                        [$code, $rep] = tr_cockpit_api((string) $p['methode'], (string) $p['chemin'], [], $p['corps'] ?? null);
                        if ($code >= 400) throw new RuntimeException("{$p['methode']} {$p['chemin']} → HTTP $code " . mb_substr($rep, 0, 200));
                        $url = "{$p['methode']} {$p['chemin']} → HTTP $code";
                    } else $url = tr_pull_request(tr_depot((string) $p['depot']), (string) $p['titre'], (string) $p['description'], (array) $p['fichiers']);
                    tr_maj('troop_actions', $id, ['statut' => 'fait', 'resultat' => $url, 'signale' => 0, 'maj' => tr_maintenant()]);
                } catch (Throwable $e) {
                    tr_maj('troop_actions', $id, ['statut' => 'erreur', 'resultat' => tr_sans_secret($e->getMessage()), 'signale' => 0, 'maj' => tr_maintenant()]);
                }
                if ($a['question_id'] && !(int) tr_val("SELECT COUNT(*) FROM troop_actions WHERE question_id = ? AND statut = 'attente'", [(int) $a['question_id']]))
                    tr_q("UPDATE troop_questions SET statut = 'repondu' WHERE id = ? AND statut = 'attente'", [(int) $a['question_id']]);
                break;
            }
            default: tr_erreur('opération inconnue');
        }
    }
    tr_ordonnancer();
    $q = array_map(fn($r) => tr_question((int) $r['id']), tr_tous('SELECT id FROM troop_questions ORDER BY id DESC LIMIT 60'));
    tr_json(['questions' => $q, 'missions' => tr_missions_liste(30)]);
});
