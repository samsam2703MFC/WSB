<?php
// GET : le dossier de passation — les chapitres rédigés par Troop, et tout ce
// que la base sait déjà (décisions, savoir-faire, idées, dépôts, API, caractère).
define('TR_PDG_SEUL', 1);   // le siège seulement (29/11/2026 : Troop s'ouvre aux consultants et aux franchisés)
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $c = tr_client();
    $m = fn(string $g) => tr_tous('SELECT titre, contenu, maj FROM ai_tro_memoire WHERE client_id = ? AND archive = 0 AND genre = ? ORDER BY cree', [$c, $g]);
    tr_json([
        'entreprise' => tr_client_nom(),   // le titre du dossier (lot 2, tâche 7 : le nom du client, plus celui du code)
        'genere' => tr_maintenant(),
        'chapitres' => tr_tous('SELECT chapitre, titre, contenu, maj FROM ai_tro_dossier WHERE client_id = ? ORDER BY ordre, id', [$c]),
        'memoire' => ['decision' => $m('decision'), 'savoir_faire' => array_merge($m('savoir_faire'), $m('procedure')), 'fait' => $m('fait'),
                      'personne' => $m('personne'), 'risque' => $m('risque'), 'idee' => $m('idee')],
        'depots' => tr_tous('SELECT nom_complet, langage, prive, pousse, resume, description, audit_maj FROM ai_tro_depots WHERE client_id = ? AND actif = 1 ORDER BY nom_complet', [$c]),
        'api' => tr_tous('SELECT nom, role, base_url, doc_url, cle_ou, etat FROM ai_tro_api WHERE client_id = ? ORDER BY nom', [$c]),
        'caractere' => ['version' => tr_caractere_version(), 'regles' => tr_regles()],
        'derniere_redaction' => tr_un("SELECT id, statut, maj FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NOT NULL AND genre = 'dossier' ORDER BY id DESC LIMIT 1", [$c]),
    ]);
});
