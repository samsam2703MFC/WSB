<?php
// ============================================================================
//  devis_regles.php, le calcul des devis (fonctions pures, sans base).
//  Usage : php tests/devis_regles.php
// ============================================================================
declare(strict_types=1);

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

require_once dirname(__DIR__) . '/agenci_devis_regles.php';

echo "calcul des devis\n\n";
$R = wsm_ai_devis_regles_normaliser(['tva_defaut' => 600, 'fidelite' => ['pct' => 3, 'des_mois' => 3],
      'volume' => ['pct' => 5, 'seuil_cents' => 200000], 'immediate_max_pct' => 5]);
$L = [['type' => 'produit', 'produit_id' => 1, 'libelle' => 'Pain de campagne 1 kg', 'qte' => 20, 'prix_cents' => 390, 'tva_bp' => 600, 'option' => false],
      ['type' => 'produit', 'produit_id' => 2, 'libelle' => 'Baguette tradition', 'qte' => 40, 'prix_cents' => 105, 'tva_bp' => 600, 'option' => false],
      ['type' => 'produit', 'produit_id' => 3, 'libelle' => 'Croissant beurre', 'qte' => 30, 'prix_cents' => 95, 'tva_bp' => 600, 'option' => true]];
$c = wsm_ai_devis_calculer($L, $R, ['recurrence' => 'livraison', 'livraisons_mois' => 13, 'livraison' => true, 'remise_pct' => 0]);
ok('Garnier : HT, TVA, TTC par livraison', [$c['ht'], $c['tva_total'], $c['ttc']] === [12000, 720, 12720], $c);
ok('Garnier : livraison offerte dès 100 €', $c['livraison']['offerte'] === true && $c['livraison']['frais_cents'] === 0);
ok('Garnier : option à part', $c['options_ht'] === 2850);
ok('Garnier : par mois', [$c['mois']['ht'], $c['mois']['tva_total'], $c['mois']['ttc']] === [156000, 9360, 165360]);
ok('Garnier : fidélité dès le 3e mois', $c['fidelite'] === ['pct' => 3, 'des_mois' => 3, 'ht_mois' => 151320]);
$c2 = wsm_ai_devis_calculer([['type' => 'libre', 'produit_id' => 0, 'libelle' => 'A', 'qte' => 1, 'prix_cents' => 1000, 'tva_bp' => 600, 'option' => false],
                             ['type' => 'libre', 'produit_id' => 0, 'libelle' => 'B', 'qte' => 1, 'prix_cents' => 1000, 'tva_bp' => 2100, 'option' => false]],
                            $R, ['recurrence' => 'une_fois', 'livraisons_mois' => 1, 'livraison' => false, 'remise_pct' => 10]);
ok('deux taux, remise 10 % répartie', $c2['remise_cents'] === 200 && $c2['tva'] === [600 => 54, 2100 => 189] && $c2['ttc'] === 2043, $c2);
$c3 = wsm_ai_devis_calculer([['type' => 'libre', 'produit_id' => 0, 'libelle' => 'C', 'qte' => 1, 'prix_cents' => 105, 'tva_bp' => 550, 'option' => false]],
                            $R, ['recurrence' => 'une_fois', 'livraisons_mois' => 1, 'livraison' => true, 'remise_pct' => 0]);
ok('arrondi à la moitié vers le haut', $c3['tva'][550] === 6 + 44, $c3);   // par taux : (105 + 800) × 5,5 % = 49,775 → 50
ok('livraison payante sous le seuil', $c3['livraison']['frais_cents'] === 800 && $c3['ht'] === 905);
$c4 = wsm_ai_devis_calculer([['type' => 'produit', 'produit_id' => 9, 'libelle' => 'Cookie', 'qte' => 5, 'prix_cents' => null, 'tva_bp' => 550, 'option' => false]],
                            $R, ['recurrence' => 'une_fois', 'livraisons_mois' => 1, 'livraison' => false, 'remise_pct' => 0]);
ok('non chiffré : ligne sans total, nommée', $c4['lignes'][0]['total_cents'] === null && $c4['non_chiffrees'] === [0]);
ok('plafonds : volume atteint au mois', $c['plafonds'] === ['sans_accord' => 0, 'avec_accord' => 5]
   && wsm_ai_devis_calculer($L, $R, ['recurrence' => 'livraison', 'livraisons_mois' => 20, 'livraison' => true, 'remise_pct' => 0])['plafonds'] === ['sans_accord' => 5, 'avec_accord' => 10]);
$k = fn($ctl) => array_column($ctl, 'niveau', 'cle');
$ctl = wsm_ai_devis_controles(['lignes' => $L, 'remise_pct' => 3, 'client' => ['societe' => 'Brasserie Garnier', 'adresse' => 'Rue Fictive 8'], 'valide_jusqu' => '2027-01-10'],
        $c, $R + ['accord_nom' => 'Sophie Mercier'], ['mentions' => ['raison' => 'Fournil', 'adresse' => 'x', 'tva' => 'x', 'iban' => 'x'], 'tarifs_actuels' => [1 => 410, 2 => 105, 3 => null], 'jour' => '2026-12-11']);
ok('contrôle : tarif changé', $k($ctl)['prix_change'] === 'question');
ok('contrôle : produit retiré', $k($ctl)['produit_retire'] === 'question');
ok('contrôle : remise demande l\'accord', $k($ctl)['remise_accord'] === 'question');
ok('contrôle : mentions complètes', $k($ctl)['mentions_ok'] === 'ok');

echo "\n-- cas limites --\n";
$P = ['prix_cents' => 390, 'prix_pro_cents' => null, 'tva_bp' => null, 'categorie' => 'Pains'];
ok('tarif pro sans prix pro : null, jamais le public', wsm_ai_devis_prix_tarif($P, 'pro') === null && wsm_ai_devis_prix_tarif($P, 'public') === 390);
ok('tva : produit, puis catégorie, puis défaut', wsm_ai_devis_tva($P + [], $R) === 600
   && wsm_ai_devis_tva($P, ['tva_categories' => ['Pains' => 550], 'tva_defaut' => 600]) === 550
   && wsm_ai_devis_tva(['tva_bp' => 2100] + $P, ['tva_categories' => ['Pains' => 550]]) === 2100
   && wsm_ai_devis_tva($P, ['tva_categories' => [], 'tva_defaut' => null]) === null);
$n = wsm_ai_devis_regles_normaliser(['volume' => ['pct' => 99], 'validite_jours' => 0, 'prefixe' => 'ab-12x!', 'inconnu' => 1, 'tva_categories' => ['A' => 99999]]);
ok('normaliser : bornes, préfixe, clés inconnues', $n['volume']['pct'] === 50 && $n['validite_jours'] === 1 && $n['prefixe'] === 'AB12X' && !isset($n['inconnu']) && $n['tva_categories'] === ['A' => 10000], $n);
ok('normaliser : défauts', wsm_ai_devis_regles_normaliser([])['prefixe'] === 'D' && wsm_ai_devis_regles_normaliser(['prefixe' => '!!'])['prefixe'] === 'D');
ok('une fois : mois et fidélité nuls', $c2['mois'] === null && $c2['fidelite'] === null);
ok('tva_total et ttc cohérents avec remise', $c2['tva_total'] === 243 && $c2['ht'] === 1800);
$cn = wsm_ai_devis_calculer([], $R, ['recurrence' => 'une_fois', 'livraisons_mois' => 1, 'livraison' => false, 'remise_pct' => 0]);
$ctn = wsm_ai_devis_controles(['lignes' => [], 'remise_pct' => 0, 'client' => [], 'valide_jusqu' => '2026-01-01'], $cn, $R + ['accord_nom' => ''], ['mentions' => [], 'tarifs_actuels' => [], 'jour' => '2026-12-11']);
$kn = $k($ctn);
ok('contrôles : total nul, périmé, client, mentions', ($kn['total_nul'] ?? '') === 'alerte' && ($kn['perime'] ?? '') === 'alerte' && ($kn['client_incomplet'] ?? '') === 'alerte' && ($kn['mentions_manquantes'] ?? '') === 'alerte', $ctn);
$ct4 = wsm_ai_devis_controles(['lignes' => [['type' => 'produit', 'produit_id' => 9, 'libelle' => 'Cookie', 'qte' => 5, 'prix_cents' => null, 'tva_bp' => 550, 'option' => false]], 'remise_pct' => 0, 'client' => ['contact' => 'X', 'adresse' => 'y'], 'valide_jusqu' => '2027-01-10'], $c4, $R + ['accord_nom' => ''], ['mentions' => [], 'tarifs_actuels' => [], 'jour' => '2026-12-11']);
ok('contrôle : prix non chiffré, nommé', ($k($ct4)['prix_non_chiffre'] ?? '') === 'alerte' && $ct4[0]['args'] === ['Cookie'] || in_array(['niveau' => 'alerte', 'cle' => 'prix_non_chiffre', 'args' => ['Cookie']], $ct4, true), $ct4);
ok('contrôle : remise dans les règles', ($k($ctl)['remise_ok'] ?? '') !== 'ok' && ($k($ct4)['remise_ok'] ?? '') === 'ok');

echo "\n-- correctifs : répartition de la remise, tarif inconnu --\n";
$mk = fn($bp, $q) => ['type' => 'libre', 'produit_id' => 0, 'libelle' => 'L' . $bp, 'qte' => $q, 'prix_cents' => 1, 'tva_bp' => $bp, 'option' => false];
$c5 = wsm_ai_devis_calculer([$mk(0, 331), $mk(600, 331), $mk(1200, 331), $mk(2100, 7)], $R, ['recurrence' => 'une_fois', 'livraisons_mois' => 1, 'livraison' => false, 'remise_pct' => 2]);
ok('4 taux : remise 20, TVA par taux sans part négative', $c5['remise_cents'] === 20 && $c5['tva'] === [0 => 0, 600 => 19, 1200 => 39, 2100 => 1] && $c5['ttc'] === $c5['ht'] + array_sum($c5['tva']), $c5);
ok('tarif inconnu : jamais le prix public', wsm_ai_devis_prix_tarif($P, 'Pro') === null && wsm_ai_devis_prix_tarif($P, '') === null && wsm_ai_devis_prix_tarif($P, 'professionnel') === null);

echo "\n-- revue finale : total nul, paiement par défaut --\n";
$M = ['raison' => 'F', 'adresse' => 'x', 'tva' => 'x', 'iban' => 'x'];
$Lo = [['type' => 'libre', 'produit_id' => 0, 'libelle' => 'Croissants', 'qte' => 10, 'prix_cents' => 95, 'tva_bp' => 600, 'option' => true]];
$co = wsm_ai_devis_calculer($Lo, $R, ['recurrence' => 'une_fois', 'livraisons_mois' => 1, 'livraison' => true, 'remise_pct' => 0]);
$cto = wsm_ai_devis_controles(['lignes' => $Lo, 'remise_pct' => 0, 'client' => ['contact' => 'X', 'adresse' => 'y'], 'valide_jusqu' => '2027-01-10'], $co, $R + ['accord_nom' => ''], ['mentions' => $M, 'tarifs_actuels' => [], 'jour' => '2026-12-11']);
ok('options seules et livraison : le total est nul (la livraison seule ne compte pas)', $co['ht'] === 800 && ($k($cto)['total_nul'] ?? '') === 'alerte', [$co['ht'], $cto]);
$cv = wsm_ai_devis_calculer([], $R, ['recurrence' => 'livraison', 'livraisons_mois' => 4, 'livraison' => true, 'remise_pct' => 0]);
$ctv = wsm_ai_devis_controles(['lignes' => [], 'remise_pct' => 0, 'client' => ['contact' => 'X', 'adresse' => 'y'], 'valide_jusqu' => '2027-01-10'], $cv, $R + ['accord_nom' => ''], ['mentions' => $M, 'tarifs_actuels' => [], 'jour' => '2026-12-11']);
ok('devis vide avec livraison : le total est nul', $cv['ht'] === 800 && ($k($ctv)['total_nul'] ?? '') === 'alerte', $ctv);
ok('un produit chiffré : pas de total nul', !isset($k($ctl)['total_nul']));
ok('paiement : le défaut est vide (traduit au rendu), un texte saisi reste tel quel',
   wsm_ai_devis_regles_normaliser([])['paiement'] === '' && wsm_ai_devis_regles_normaliser(['paiement' => '30 jours fin de mois'])['paiement'] === ''
   && wsm_ai_devis_regles_normaliser(['paiement' => ' À la livraison '])['paiement'] === 'À la livraison', wsm_ai_devis_regles_normaliser([])['paiement']);

echo "\n$pass ✓, $fail ✗\n";
exit($fail ? 1 : 0);
