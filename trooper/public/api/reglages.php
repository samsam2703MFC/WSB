<?php
// POST {cle, val} : un réglage du client. Les secrets (jetons GitHub, SMSAPI, clés d'API) ne repartent jamais vers la page.
// Les clés de la plateforme (Anthropic, ElevenLabs, le solde : TR_REGLAGES_PLATEFORME, lot 2) ne s'écrivent pas ici : 403,
// et le message dit où les poser (bin/plateforme.php, sur le serveur).
// GET ?op=modeles : relit la liste des modèles disponibles.
// La maison du client (lot 2, tâche 7 : TR_REGLAGES_MAISON, src/maison.php) : visuel.polices, visuel.sites,
// visuel.modeles, ecoute.mots_maison, ecoute.sources, et depots.connus (rangé depuis le lot 4 dans la connexion github),
// en liste JSON (ou son texte) ; leur forme est vérifiée (400 et la forme attendue, rien d'écrit) ; une liste vide les
// efface. Le fuseau : un nom IANA (Asia/Tokyo, UTC…).
// Deux ordres sans valeur (leur val n'est pas lue) : ecoute.relire relit tout de suite les mots des sources, github.vider
// oublie les jetons GitHub du client. Hors la maison et ces deux ordres, les réglages (le fuseau compris) attendent une
// valeur simple : reçus en liste ou en objet, 400 (rien d'écrit, rien d'effacé).
// L'adresse de l'ERP (erp.url) ne se pose pas d'ici : elle reçoit les mots de passe (php bin/connexion.php erp, sur le serveur).
// Les vérifications sont dans src/client.php (TR_REGLABLES, tr_reglage_client_poser), partagées avec bin/plateforme.php
// client-reglage : la même forme, le même refus, le même code (revue finale du lot 2, item 8).
define('TR_PDG_SEUL', 1);   // le siège seulement (29/11/2026 : Troop s'ouvre aux consultants et aux franchisés)
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $in = tr_entree();
    if (tr_methode() !== 'POST') {
        if (($in['op'] ?? '') === 'modeles') {
            tr_reglage_ecrire('modele.decouvert_le', '2000-01-01 00:00:00');
            tr_json(['modele' => tr_modele(), 'modeles' => json_decode((string) tr_plateforme_reglage('modele.liste', '[]'), true) ?: []]);
        }
        tr_json(['reglages' => tr_reglages_publics()]);
    }
    $cle = (string) ($in['cle'] ?? '');
    $val = $in['val'] ?? null;
    if ($cle === 'ecoute.relire') tr_ecoute_mots_a_jour(true);   // relire tout de suite les mots des sources
    else {
        // vérifié et rangé par src/client.php, comme bin/plateforme.php client-reglage (sans erp.url : réglage inconnu ici)
        try { tr_reglage_client_poser($cle, $val); } catch (InvalidArgumentException $e) { tr_erreur($e->getMessage(), in_array($e->getCode(), [403, 404], true) ? $e->getCode() : 400); }
    }
    tr_json(['ok' => true, 'reglages' => tr_reglages_publics()]);
});
