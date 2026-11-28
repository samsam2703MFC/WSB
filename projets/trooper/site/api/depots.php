<?php
// GET : dépôts et registre des API.  POST {op: synchro|audit|dossier|api} : lancer une mission, compléter une API.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $in = tr_entree();
    $mission = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        switch ((string) ($in['op'] ?? '')) {
            case 'synchro': $mission = tr_mission_simple('synchro', 'Synchroniser les dépôts'); break;
            case 'audit': $mission = tr_audit_lancer((array) ($in['depots'] ?? [])); break;
            case 'dossier': $mission = tr_mission_simple('dossier', 'Rédiger le dossier de passation'); break;
            case 'api': {
                $l = ['maj' => tr_maintenant()];
                foreach (['nom', 'role', 'base_url', 'doc_url', 'cle_ou', 'notes', 'en_tete', 'prefixe'] as $k) if (isset($in[$k])) $l[$k] = trim((string) $in[$k]);
                if (isset($in['lecture'])) $l['lecture'] = $in['lecture'] ? 1 : 0;
                if (isset($l['base_url']) && $l['base_url'] !== '' && !preg_match('~^https://~', $l['base_url'])) tr_erreur('adresse https attendue');
                if (!empty($in['id'])) tr_maj('troop_api', (int) $in['id'], $l);
                elseif (!empty($l['nom'])) tr_inserer('troop_api', $l + ['source' => 'manuel']);
                else tr_erreur('nom obligatoire');
                break;
            }
            default: tr_erreur('opération inconnue');
        }
    }
    $api = tr_tous('SELECT * FROM troop_api ORDER BY nom');
    foreach ($api as &$a) $a['cle_reglee'] = (string) tr_reglage('api.' . $a['id'] . '.cle', '') !== '';
    tr_json(['mission' => $mission, 'jetons' => count(tr_jetons_github()),
        'depots' => tr_tous('SELECT id, nom_complet, compte, nom, description, langage, prive, branche, pousse, instantane, fichiers, resume, audit_maj FROM troop_depots WHERE actif = 1 ORDER BY pousse DESC'),
        'api' => $api]);
});
