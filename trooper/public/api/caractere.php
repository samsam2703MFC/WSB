<?php
// GET : la table (règles, réglages) et son historique.
// POST {op: ecrire, type, cle, texte, libelle?, raison?, actif?} · {op: revenir, id (historique)}
define('TR_PDG_SEUL', 1);   // le siège seulement (29/11/2026 : Troop s'ouvre aux consultants et aux franchisés)
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $in = tr_entree();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try {
            if (($in['op'] ?? '') === 'revenir') tr_regle_revenir((int) ($in['id'] ?? 0), 'pdg');
            elseif (($in['op'] ?? '') === 'ecrire') {
                $type = (string) ($in['type'] ?? '');
                $texte = (string) ($in['texte'] ?? '');
                if ($type === 'parametre' && ($in['cle'] ?? '') !== 'accent' && !preg_match('/^\d{1,3}$/', $texte)) tr_erreur(tr_t('valeur 0–100'));
                tr_regle_ecrire($type, (string) ($in['cle'] ?? ''), $texte, 'pdg', (string) ($in['raison'] ?? ''), $in['libelle'] ?? null,
                    array_key_exists('actif', $in) ? (bool) $in['actif'] : null);
            } else tr_erreur(tr_t('opération inconnue'));
        } catch (InvalidArgumentException $e) { tr_erreur($e->getMessage()); }
    }
    tr_json(['version' => tr_caractere_version(), 'regles' => tr_regles(true),
        'historique' => tr_tous('SELECT * FROM ai_tro_regles_hist WHERE client_id = ? ORDER BY version_globale DESC, id DESC LIMIT 200', [tr_client()])]);
});
