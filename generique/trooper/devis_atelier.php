<?php
// ============================================================================
//  devis_atelier.php, ce que les écrans des devis partagent : les 4 étapes,
//  les noms des états et leur couleur, les contrôles en liste, les totaux,
//  les montants courts de la liste et l'accès refusé (404 sans corps).
//
//  Les écrans reprennent la maquette validée (docs/trooper-assistant-commercial/,
//  écrans devis, devis-1-demande à devis-4-validation, devis-regles), sans Troop
//  au lot 1. Chargé par pages/devis*.php.
// ============================================================================
defined('TROOPER') || exit;
require_once __DIR__ . '/catalogue_atelier.php';
require_once __DIR__ . '/devis_rendu.php';

/** Les états, leur nom à l'écran ; « Expiré » se calcule (wsm_ai_devis_etat). */
function tr_dv_statuts_noms(): array {
    return ['brouillon' => t('Brouillon'), 'pret' => t('Prêt'), 'envoye' => t('Envoyé'), 'accepte' => t('Accepté'), 'refuse' => t('Refusé'), 'expire' => t('Expiré')];
}

/** La couleur du texte d'un état dans la liste. */
function tr_dv_etat_classe(string $etat): string {
    return match ($etat) { 'accepte' => 'c-ok', 'refuse' => 'c-err', 'expire' => 'doux', default => 'c-amb' };
}

/** L'avancement : « Étape n sur 4 », la barre et les 4 étapes (des liens quand le devis existe). */
function tr_dv_etapes(int $n, ?array $devis): string {
    $noms = [t('La demande'), t('Les lignes et les prix'), t('Conditions et message'), t('Validation et envoi')];
    $qui = '';
    if ($devis) {
        $c = $devis['client'] ?? [];
        $nom = trim((string) ($c['societe'] ?? '')) !== '' ? (string) $c['societe'] : trim((string) ($c['contact'] ?? ''));
        $qui = $nom !== '' ? t('%s, %s', $nom, $devis['numero']) : $devis['numero'];
    }
    $h = '<div class="etapes"><div class="en-tete"><span>' . e(($devis ? '' : t('Nouveau devis') . ' · ') . t('Étape %d sur 4', $n)) . '</span>'
       . '<span>' . e($qui) . '</span></div><div class="barre" aria-hidden="true"><span style="width:' . ($n * 25) . '%"></span></div><ol class="quatre">';
    foreach ($noms as $i => $l) {
        $k = $i + 1;
        $etiquette = '<span>' . $k . '</span>' . e($l);
        $lien = $devis && $k !== $n ? '<a href="' . e(tr_url('devis-atelier', ['id' => $devis['id'], 'e' => $k])) . '">' . $etiquette . '</a>' : $etiquette;
        $h .= '<li class="' . ($k < $n ? 'fait' : ($k === $n ? 'ici' : '')) . '"' . ($k === $n ? ' aria-current="step"' : '') . '>' . $lien . '</li>';
    }
    return $h . '</ol></div>';
}

/** Le titre court d'un contrôle, par sa clé. */
function tr_dv_controle_titre(string $cle): string {
    return match (true) {
        str_starts_with($cle, 'prix_'), $cle === 'produit_retire' => t('Prix'),
        str_starts_with($cle, 'tva_') => t('TVA'),
        str_starts_with($cle, 'remise_') => t('Remise'),
        str_starts_with($cle, 'mentions_') => t('Mentions'),
        $cle === 'client_incomplet' => t('Client'),
        $cle === 'total_nul' => t('Totaux'),
        $cle === 'perime' => t('Validité'),
        default => '',
    };
}

/** Les contrôles d'un devis, en liste : ok, question (« à décider »), alerte (« à corriger »). */
function tr_dv_controles_html(array $ctl): string {
    $h = '<ul class="checks">';
    foreach ($ctl as $c) {
        $niveau = in_array($c['niveau'] ?? '', ['ok', 'question', 'alerte'], true) ? $c['niveau'] : 'question';
        $txt = wsm_ai_devis_controle_texte($c);
        $txt = mb_strtoupper(mb_substr($txt, 0, 1)) . mb_substr($txt, 1);
        $note = $niveau === 'question' ? t('à décider') : ($niveau === 'alerte' ? t('à corriger') : '');
        $h .= '<li class="k-' . e($niveau) . '"><b>' . e(tr_dv_controle_titre((string) ($c['cle'] ?? ''))) . '</b><span>' . e($txt) . '</span>'
            . ($note !== '' ? '<small>' . e($note) . '</small>' : '') . '</li>';
    }
    return $h . '</ul>';
}

/**
 * Le contrôle de l'étape 2, en coches comme la maquette (ul.verif) : ok coché, question en carré ambre
 * (« à décider »), alerte en carré rouge (« à corriger »).
 */
function tr_dv_verif_html(array $ctl): string {
    $h = '<ul class="verif">';
    foreach ($ctl as $c) {
        $niveau = in_array($c['niveau'] ?? '', ['ok', 'question', 'alerte'], true) ? $c['niveau'] : 'question';
        $txt = wsm_ai_devis_controle_texte($c);
        $txt = mb_strtoupper(mb_substr($txt, 0, 1)) . mb_substr($txt, 1);
        if ($niveau === 'question') $txt = t('%s : %s', $txt, t('à décider'));
        if ($niveau === 'alerte') $txt = t('%s : %s', $txt, t('à corriger'));
        $h .= '<li' . ($niveau === 'question' ? ' class="amb"' : ($niveau === 'alerte' ? ' class="err"' : '')) . '>' . e($txt) . '</li>';
    }
    return $h . '</ul>';
}

/** Un montant de la liste : à l'euro quand il est rond (« 1 560 € »), sinon au centime. */
function tr_dv_montant_court(int $cents): string {
    if ($cents % 100 !== 0) return tr_dv_montant($cents);
    return ($cents < 0 ? "\u{2212}" : '') . number_format(abs($cents) / 100, 0, ',', "\u{202F}") . "\u{00A0}€";
}

/** Le montant d'un devis dans la liste : « 1 560 € HT par mois » ou « 420 € HT, une fois ». */
function tr_dv_montant_liste(array $d): string {
    if ($d['recurrence'] === 'livraison') return t('%s HT par mois', tr_dv_montant_court((int) $d['total_ht_cents'] * max(1, (int) $d['livraisons_mois'])));
    return t('%s HT, une fois', tr_dv_montant_court((int) $d['total_ht_cents']));
}

/** Le nom du client d'un devis : la société, sinon le contact. */
function tr_dv_client_nom(array $d): string {
    $c = $d['client'] ?? [];
    $n = trim((string) ($c['societe'] ?? ''));
    return $n !== '' ? $n : trim((string) ($c['contact'] ?? ''));
}

/** Les totaux de la marge (.tot-dv) : par livraison et par mois, ou une fois. */
function tr_dv_totaux_html(array $d): string {
    $calc = $d['calc'];
    $rec = $calc['mois'] !== null;
    $li = fn(string $lib, int $v, string $cl = '', string $suffixe = '') => '<li' . ($cl !== '' ? ' class="' . $cl . '"' : '') . '><span>' . e($lib) . '</span><b>' . e(tr_dv_montant($v) . $suffixe) . '</b></li>';
    $h = '<ul class="tot-dv">';
    if ((int) $calc['remise_cents'] > 0) $h .= $li(t('Remise %s', tr_dv_taux((int) $d['remise_pct'] * 100)), -(int) $calc['remise_cents']);
    $h .= $li($rec ? t('Par livraison, HT') : t('Total HT'), (int) $calc['ht']);
    foreach ($calc['tva'] as $bp => $v) $h .= $li(t('TVA %s', tr_dv_taux((int) $bp)), (int) $v);
    $h .= $li($rec ? t('Par livraison, TTC') : t('Total TTC'), (int) $calc['ttc'], 'fort');
    if ($rec) {
        $mo = $calc['mois'];
        $h .= $li((int) $mo['n'] === 1 ? t('Par mois (1 livraison), HT') : t('Par mois (%d livraisons), HT', (int) $mo['n']), (int) $mo['ht'], 'sep');
        $h .= $li(t('Par mois, TTC'), (int) $mo['ttc']);
        if ($calc['fidelite'] !== null) {
            $fi = $calc['fidelite'];
            $h .= $li(t('Dès le %de mois, fidélité −%s', (int) $fi['des_mois'], (int) $fi['pct'] . "\u{00A0}%"), (int) $fi['ht_mois'], 'doux', ' ' . t('HT'));
        }
    }
    if ((int) $calc['options_ht'] > 0) $h .= $li(t('En option'), (int) $calc['options_ht'], 'doux', ' ' . t('HT'));
    return $h . '</ul>';
}

/** Les règles en quelques lignes (.resume), pour la liste. */
function tr_dv_regles_resume(array $r, string $accord): string {
    $fi = $r['fidelite'];
    $li = fn(string $k, string $v) => '<li><span>' . e($k) . '</span><b>' . e($v) . '</b></li>';
    return '<ul class="resume">'
        . $li(t('Tarif'), t('professionnel ou public, selon le client'))
        . $li(t('Remise sans accord'), (int) $fi['pct'] > 0 ? t('fidélité %s dès le mois %d', tr_dv_taux((int) $fi['pct'] * 100), (int) $fi['des_mois']) : t('aucune'))
        . $li(t('Remise avec accord'), (int) $r['immediate_max_pct'] > 0 ? ($accord !== '' ? t('jusqu\'à %s, accord de %s', tr_dv_taux((int) $r['immediate_max_pct'] * 100), $accord) : t('jusqu\'à %s', tr_dv_taux((int) $r['immediate_max_pct'] * 100))) : t('aucune'))
        . $li(t('Livraison'), t('offerte dès %s HT', tr_dv_montant_court((int) $r['livraison']['offerte_des_cents'])))
        . $li(t('Validité'), tn((int) $r['validite_jours'], '%d jour', '%d jours'))
        . '</ul>';
}

/** Un devis qui ne peut pas s'ouvrir (inconnu, ou d'une autre entreprise) : 404 sans corps. */
function tr_dv_introuvable(): never {
    http_response_code(404);
    header('Cache-Control: no-store');
    header('Content-Length: 0');
    exit;
}
