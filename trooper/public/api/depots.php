<?php
// GET : dépôts et registre des API.  POST {op: synchro|audit|dossier|api} : lancer une mission, compléter une API.
define('TR_PDG_SEUL', 1);   // le siège seulement (29/11/2026 : Troop s'ouvre aux consultants et aux franchisés)
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $in = tr_entree();
    $mission = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        switch ((string) ($in['op'] ?? '')) {
            case 'synchro': $mission = tr_mission_simple('synchro', 'Synchroniser les dépôts'); break;
            // L'audit = l'analyse complète, sous son propre plafond (29/11/2026, « seulement sur demande expresse de ma part »).
            case 'audit': try { $mission = tr_analyse_complete_lancer((float) str_replace(',', '.', (string) tr_reglage('budget.audit'))); } catch (InvalidArgumentException $e) { tr_erreur($e->getMessage(), 409); } break;
            case 'dossier': $mission = tr_mission_simple('dossier', 'Rédiger le dossier de passation'); break;
            case 'api': {
                $l = ['maj' => tr_maintenant()];
                foreach (['nom', 'role', 'base_url', 'doc_url', 'cle_ou', 'notes', 'en_tete', 'prefixe'] as $k) if (isset($in[$k])) $l[$k] = trim((string) $in[$k]);
                if (isset($in['lecture'])) $l['lecture'] = $in['lecture'] ? 1 : 0;
                if (isset($l['base_url']) && $l['base_url'] !== '' && !preg_match('~^https://~', $l['base_url'])) tr_erreur(tr_t('adresse https attendue'));
                if (!empty($in['id'])) {
                    // une API d'un autre client : inconnue, comme un numéro qui n'existe pas
                    if (!tr_un('SELECT id FROM ai_tro_api WHERE id = ? AND client_id = ?', [(int) $in['id'], tr_client()])) tr_erreur(tr_t('API inconnue'), 404);
                    tr_maj('ai_tro_api', (int) $in['id'], $l);
                }
                elseif (!empty($l['nom'])) tr_inserer('ai_tro_api', $l + ['source' => 'manuel']);
                else tr_erreur(tr_t('nom obligatoire'));
                break;
            }
            default: tr_erreur(tr_t('opération inconnue'));
        }
    }
    $api = tr_tous('SELECT * FROM ai_tro_api WHERE client_id = ? ORDER BY nom', [tr_client()]);
    foreach ($api as &$a) $a['cle_reglee'] = (string) tr_reglage('api.' . $a['id'] . '.cle', '') !== '';
    tr_json(['mission' => $mission, 'jetons' => count(tr_jetons_github()), 'comptes' => tr_depots_comptes(),   // les comptes GitHub de ses dépôts connus (l'aide des jetons)
        'depots' => tr_tous('SELECT id, nom_complet, compte, nom, description, langage, prive, branche, pousse, instantane, fichiers, resume, audit_maj FROM ai_tro_depots WHERE client_id = ? AND actif = 1 ORDER BY pousse DESC', [tr_client()]),
        'api' => $api]);
});
