<?php
// ============================================================================
//  agenci_devis_regles.php, le calcul d'un devis (fonctions pures, sans base,
//  sans wsm_ai_t). Les contrôles rendent des clés de texte, traduites par
//  l'appelant. Montants en centimes, TVA en points de base (600 = 6 %).
//  Arrondi au centime, la moitié vers le haut, par taux, en entiers.
// ============================================================================
declare(strict_types=1);

const WSM_AI_DEVIS_QTE_MAX = 100000;
const WSM_AI_DEVIS_LIVRAISONS_MAX = 31;
/** Le paiement par défaut, en clé française : il se garde vide et se traduit au rendu, dans la langue du devis. */
const WSM_AI_DEVIS_PAIEMENT_DEFAUT = '30 jours fin de mois';

/** Arrondi demi-supérieur de $montant × $num / $den (montants positifs). */
function wsm_ai_devis_arrondi(int $montant, int $num, int $den): int
{
    if ($den <= 0) return 0;
    return intdiv(($montant * $num * 2) + $den, $den * 2);
}

/** Le prix d'un produit au tarif du client ; au tarif pro, jamais de repli sur le public. */
function wsm_ai_devis_prix_tarif(array $produit, string $tarif): ?int
{
    if ($tarif === 'pro') {
        return isset($produit['prix_pro_cents']) ? (int) $produit['prix_pro_cents'] : null;
    }
    if ($tarif === 'public') {
        return isset($produit['prix_cents']) ? (int) $produit['prix_cents'] : null;
    }
    return null;
}

/** Le taux de TVA d'un produit : le sien, puis celui de sa catégorie, puis le défaut. */
function wsm_ai_devis_tva(array $produit, array $regles): ?int
{
    if (isset($produit['tva_bp'])) return (int) $produit['tva_bp'];
    $cat = (string) ($produit['categorie'] ?? '');
    if (isset($regles['tva_categories'][$cat])) return (int) $regles['tva_categories'][$cat];
    return isset($regles['tva_defaut']) ? (int) $regles['tva_defaut'] : null;
}

function wsm_ai_devis_regles_defauts(): array
{
    return [
        'tva_defaut' => null,
        'tva_categories' => [],
        'fidelite' => ['pct' => 0, 'des_mois' => 3],
        'volume' => ['pct' => 0, 'seuil_cents' => 0],
        'immediate_max_pct' => 0,
        'accord_membre_id' => 0,
        'livraison' => ['offerte_des_cents' => 10000, 'frais_cents' => 800, 'tva_bp' => null],
        'validite_jours' => 30,
        'paiement' => '',   // vide : WSM_AI_DEVIS_PAIEMENT_DEFAUT, traduit au rendu
        'prix_fermes_mois' => 3,
        'prefixe' => 'D',
    ];
}

function wsm_ai_devis_borne($v, int $min, int $max, int $defaut): int
{
    if (!is_numeric($v)) return $defaut;
    return max($min, min($max, (int) round((float) $v)));
}

/** Complète les clés absentes, écarte les inconnues, borne les valeurs. */
function wsm_ai_devis_regles_normaliser(array $in): array
{
    $d = wsm_ai_devis_regles_defauts();
    $o = $d;
    $o['tva_defaut'] = isset($in['tva_defaut']) && is_numeric($in['tva_defaut'])
        ? wsm_ai_devis_borne($in['tva_defaut'], 0, 10000, 0) : null;
    $o['tva_categories'] = [];
    if (is_array($in['tva_categories'] ?? null)) {
        foreach ($in['tva_categories'] as $cat => $bp) {
            if (is_numeric($bp) && (string) $cat !== '') $o['tva_categories'][(string) $cat] = wsm_ai_devis_borne($bp, 0, 10000, 0);
        }
    }
    $f = is_array($in['fidelite'] ?? null) ? $in['fidelite'] : [];
    $o['fidelite'] = [
        'pct' => wsm_ai_devis_borne($f['pct'] ?? null, 0, 50, $d['fidelite']['pct']),
        'des_mois' => wsm_ai_devis_borne($f['des_mois'] ?? null, 1, 120, $d['fidelite']['des_mois']),
    ];
    $v = is_array($in['volume'] ?? null) ? $in['volume'] : [];
    $o['volume'] = [
        'pct' => wsm_ai_devis_borne($v['pct'] ?? null, 0, 50, 0),
        'seuil_cents' => wsm_ai_devis_borne($v['seuil_cents'] ?? null, 0, PHP_INT_MAX >> 8, 0),
    ];
    $o['immediate_max_pct'] = wsm_ai_devis_borne($in['immediate_max_pct'] ?? null, 0, 50, 0);
    $o['accord_membre_id'] = wsm_ai_devis_borne($in['accord_membre_id'] ?? null, 0, PHP_INT_MAX >> 8, 0);
    $l = is_array($in['livraison'] ?? null) ? $in['livraison'] : [];
    $o['livraison'] = [
        'offerte_des_cents' => wsm_ai_devis_borne($l['offerte_des_cents'] ?? null, 0, PHP_INT_MAX >> 8, $d['livraison']['offerte_des_cents']),
        'frais_cents' => wsm_ai_devis_borne($l['frais_cents'] ?? null, 0, PHP_INT_MAX >> 8, $d['livraison']['frais_cents']),
        'tva_bp' => isset($l['tva_bp']) && is_numeric($l['tva_bp']) ? wsm_ai_devis_borne($l['tva_bp'], 0, 10000, 0) : null,
    ];
    $o['validite_jours'] = wsm_ai_devis_borne($in['validite_jours'] ?? null, 1, 365, $d['validite_jours']);
    $p = is_string($in['paiement'] ?? null) ? trim($in['paiement']) : '';
    // Le défaut écrit en toutes lettres par une base d'avant redevient le défaut (traduit au rendu).
    $o['paiement'] = $p !== '' && $p !== WSM_AI_DEVIS_PAIEMENT_DEFAUT ? mb_substr($p, 0, 120) : $d['paiement'];
    $o['prix_fermes_mois'] = wsm_ai_devis_borne($in['prix_fermes_mois'] ?? null, 0, 120, $d['prix_fermes_mois']);
    $pre = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', is_string($in['prefixe'] ?? null) ? $in['prefixe'] : '') ?? '');
    $o['prefixe'] = $pre === '' ? 'D' : substr($pre, 0, 6);
    return $o;
}

/** Le calcul complet d'un devis. */
function wsm_ai_devis_calculer(array $lignes, array $regles, array $o): array
{
    $regles = wsm_ai_devis_regles_normaliser($regles) + $regles;
    $recurrence = ($o['recurrence'] ?? 'une_fois') === 'livraison' ? 'livraison' : 'une_fois';
    $nLiv = max(1, (int) ($o['livraisons_mois'] ?? 1));
    $remisePct = max(0, (int) ($o['remise_pct'] ?? 0));

    $out = [];
    $nonChiffrees = [];
    $produitsHt = 0;
    $optionsHt = 0;
    $bases = []; // taux (ou 'sans') => base produit
    foreach (array_values($lignes) as $i => $l) {
        $qte = (int) ($l['qte'] ?? 0);
        $prix = isset($l['prix_cents']) ? (int) $l['prix_cents'] : null;
        $total = $prix === null ? null : $prix * $qte;
        $l['total_cents'] = $total;
        $out[] = $l;
        if ($total === null) { $nonChiffrees[] = $i; continue; }
        if (!empty($l['option'])) { $optionsHt += $total; continue; }
        $produitsHt += $total;
        $k = isset($l['tva_bp']) ? (int) $l['tva_bp'] : 'sans';
        $bases[$k] = ($bases[$k] ?? 0) + $total;
    }

    // La remise, sur les produits seulement, répartie au prorata des bases.
    $remise = wsm_ai_devis_arrondi($produitsHt, $remisePct, 100);
    $parts = [];
    if ($produitsHt > 0 && $bases) {
        $cles = array_keys($bases);
        $tauxCles = array_values(array_filter($cles, 'is_int'));
        sort($tauxCles);
        $ordre = isset($bases['sans']) ? array_merge(['sans'], $tauxCles) : $tauxCles;
        // Plus grand reste : parts entières, puis les centimes restants par plus grand reste, à égalité vers le taux le plus haut.
        $rest = [];
        $donne = 0;
        foreach ($ordre as $k) {
            $parts[$k] = intdiv($remise * $bases[$k], $produitsHt);
            $rest[$k] = ($remise * $bases[$k]) % $produitsHt;
            $donne += $parts[$k];
        }
        $rang = array_flip($ordre);
        $tri = $ordre;
        usort($tri, fn($x, $y) => [$rest[$y], $rang[$y]] <=> [$rest[$x], $rang[$x]]);
        for ($n = $remise - $donne, $j = 0; $n > 0 && $j < count($tri); $n--, $j++) $parts[$tri[$j]]++;
    }

    // La livraison.
    $livraison = null;
    $fraisPayes = 0;
    if (!empty($o['livraison'])) {
        $offerte = $produitsHt >= (int) $regles['livraison']['offerte_des_cents'];
        $frais = $offerte ? 0 : (int) $regles['livraison']['frais_cents'];
        $bp = $regles['livraison']['tva_bp'] ?? null;
        if ($bp === null) {
            $best = null; $bestBase = -1;
            foreach ($bases as $k => $b) {
                if (is_int($k) && ($b > $bestBase || ($b === $bestBase && $k > $best))) { $best = $k; $bestBase = $b; }
            }
            $bp = $best ?? ($regles['tva_defaut'] ?? 0);
        }
        $livraison = ['frais_cents' => $frais, 'offerte' => $offerte, 'tva_bp' => (int) $bp];
        $fraisPayes = $frais;
    }

    // La TVA par taux, après remise.
    $tvaBases = [];
    foreach ($bases as $k => $b) {
        if (is_int($k)) $tvaBases[$k] = $b - ($parts[$k] ?? 0);
    }
    if ($livraison !== null && $fraisPayes > 0) {
        $tvaBases[$livraison['tva_bp']] = ($tvaBases[$livraison['tva_bp']] ?? 0) + $fraisPayes;
    }
    ksort($tvaBases);
    $tva = [];
    $tvaTotal = 0;
    foreach ($tvaBases as $bp => $b) {
        $tva[$bp] = wsm_ai_devis_arrondi(max(0, $b), $bp, 10000);
        $tvaTotal += $tva[$bp];
    }
    $ht = $produitsHt - $remise + $fraisPayes;
    $ttc = $ht + $tvaTotal;

    $mois = null;
    $fidelite = null;
    if ($recurrence === 'livraison') {
        $mois = ['n' => $nLiv, 'ht' => $ht * $nLiv, 'tva_total' => $tvaTotal * $nLiv, 'ttc' => $ttc * $nLiv];
        $pct = (int) $regles['fidelite']['pct'];
        if ($pct > 0) {
            $fidelite = [
                'pct' => $pct,
                'des_mois' => (int) $regles['fidelite']['des_mois'],
                'ht_mois' => $mois['ht'] - wsm_ai_devis_arrondi($mois['ht'], $pct, 100),
            ];
        }
    }

    // Les plafonds de remise.
    $baseVolume = $produitsHt + $fraisPayes;
    if ($mois !== null) $baseVolume = ($produitsHt + $fraisPayes) * $nLiv;
    $vol = (int) $regles['volume']['pct'];
    $sans = ($vol > 0 && $baseVolume >= (int) $regles['volume']['seuil_cents']) ? $vol : 0;

    return [
        'lignes' => $out,
        'produits_ht' => $produitsHt,
        'livraison' => $livraison,
        'remise_cents' => $remise,
        'ht' => $ht,
        'tva' => $tva,
        'tva_total' => $tvaTotal,
        'ttc' => $ttc,
        'options_ht' => $optionsHt,
        'non_chiffrees' => $nonChiffrees,
        'mois' => $mois,
        'fidelite' => $fidelite,
        'plafonds' => ['sans_accord' => $sans, 'avec_accord' => $sans + (int) $regles['immediate_max_pct']],
    ];
}

/**
 * Les contrôles avant de passer « Prêt ». Rend des {niveau, cle, args}; les clés :
 * prix_non_chiffre, prix_change, produit_retire, tva_manquante, remise_accord,
 * remise_ok, mentions_manquantes, client_incomplet, total_nul, perime, prix_ok,
 * tva_ok, mentions_ok. Les textes sont traduits par l'appelant.
 */
function wsm_ai_devis_controles(array $devis, array $calc, array $regles, array $ctx): array
{
    $r = [];
    $add = function (string $niveau, string $cle, array $args = []) use (&$r) {
        $r[] = ['niveau' => $niveau, 'cle' => $cle, 'args' => array_map('strval', array_values($args))];
    };
    $lignes = array_values($devis['lignes'] ?? []);
    $actuels = $ctx['tarifs_actuels'] ?? [];

    // Les prix.
    $nonChiffres = [];
    foreach ($calc['non_chiffrees'] ?? [] as $i) $nonChiffres[] = (string) ($calc['lignes'][$i]['libelle'] ?? $lignes[$i]['libelle'] ?? '');
    $changes = []; $retires = [];
    foreach ($lignes as $l) {
        if (($l['type'] ?? '') !== 'produit') continue;
        $id = (int) ($l['produit_id'] ?? 0);
        if (!array_key_exists($id, $actuels)) continue;
        if ($actuels[$id] === null) { $retires[] = (string) $l['libelle']; continue; }
        if (isset($l['prix_cents']) && (int) $l['prix_cents'] !== (int) $actuels[$id]) $changes[] = (string) $l['libelle'];
    }
    if ($nonChiffres) $add('alerte', 'prix_non_chiffre', [implode(', ', $nonChiffres)]);
    if ($changes) $add('question', 'prix_change', [implode(', ', $changes)]);
    if ($retires) $add('question', 'produit_retire', [implode(', ', $retires)]);
    if (!$nonChiffres && !$changes && !$retires) $add('ok', 'prix_ok');

    // La TVA.
    $sansTva = [];
    foreach ($lignes as $l) {
        if (isset($l['prix_cents']) && !isset($l['tva_bp'])) $sansTva[] = (string) $l['libelle'];
    }
    if ($sansTva) $add('alerte', 'tva_manquante', [implode(', ', $sansTva)]);
    else $add('ok', 'tva_ok');

    // La remise.
    $pct = (int) ($devis['remise_pct'] ?? 0);
    if ($pct > (int) ($calc['plafonds']['sans_accord'] ?? 0)) $add('question', 'remise_accord', [(string) $pct, (string) ($regles['accord_nom'] ?? '')]);
    else $add('ok', 'remise_ok');

    // Les mentions de l'entreprise.
    $manque = [];
    foreach (['raison', 'adresse', 'tva', 'iban'] as $m) {
        if (trim((string) ($ctx['mentions'][$m] ?? '')) === '') $manque[] = $m;
    }
    if ($manque) $add('alerte', 'mentions_manquantes', [implode(', ', $manque)]);
    else $add('ok', 'mentions_ok');

    // Le client.
    $c = $devis['client'] ?? [];
    if (trim((string) ($c['societe'] ?? '')) === '' && trim((string) ($c['contact'] ?? '')) === '') $add('alerte', 'client_incomplet', ['nom']);
    if (trim((string) ($c['adresse'] ?? '')) === '') $add('alerte', 'client_incomplet', ['adresse']);

    // Les produits, pas le HT : la livraison seule (devis vide ou fait d'options) ne fait pas un total.
    if ((int) ($calc['produits_ht'] ?? 0) === 0 && empty($calc['non_chiffrees'])) $add('alerte', 'total_nul');
    $jusqu = (string) ($devis['valide_jusqu'] ?? '');
    if ($jusqu !== '' && $jusqu < (string) ($ctx['jour'] ?? '')) $add('alerte', 'perime');
    return $r;
}
