<?php
// GET → la roue : le plafond du jour du client et son budget du mois (tr_credit_jour). Rien de la plateforme : ni son
// solde Anthropic, ni les dépenses de l'organisation, ni sa clé admin (Tour 1, 05/12/2026). ?frais=1 reste admis.
define('TR_PDG_SEUL', 1);   // le siège seulement (29/11/2026 : Troop s'ouvre aux consultants et aux franchisés)
require __DIR__ . '/_amorce.php';
tr_api(function () {
    tr_json(tr_credit_jour());
});
