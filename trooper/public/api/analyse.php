<?php
// L'analyse complète et l'audit (29/11/2026, Sam : « un bouton analyse complète et audit, seulement sur demande expresse
// de ma part ») : GET → son plafond, celle qui tourne et la dernière (avec ce qu'elle a coûté) ; POST {op: lancer} → la
// lance (le bouton de la roue, après la confirmation du PDG), sous le plafond budget.audit, hors du plafond du jour.
define('TR_PDG_SEUL', 1);   // le siège seulement (29/11/2026 : Troop s'ouvre aux consultants et aux franchisés)
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $in = tr_entree();
    $plafond = (float) str_replace(',', '.', (string) tr_reglage('budget.audit'));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (($in['op'] ?? '') !== 'lancer') tr_erreur(tr_t('opération inconnue'));
        try { $id = tr_analyse_complete_lancer($plafond); } catch (InvalidArgumentException $e) { tr_erreur($e->getMessage(), 409); }
        tr_json(['ok' => true, 'mission_id' => $id, 'plafond' => $plafond]);
    }
    $m = tr_un("SELECT id, statut, progression, etape, cree, maj, params FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NULL AND genre = 'audit' AND params LIKE '%\"expres\":1%' ORDER BY id DESC LIMIT 1", [tr_client()]);
    if ($m) { $p = json_decode((string) $m['params'], true) ?: []; unset($m['params']); $m['plafond'] = (float) ($p['plafond'] ?? 0); $m['depense'] = tr_expres_depense((int) $m['id']); }
    tr_json(['plafond' => $plafond, 'derniere' => $m ?: null]);
});
