<?php
// ============================================================================
//  devis_rendu.php, le devis en document A4, dans la charte DU CLIENT (ses
//  couleurs et ses polices, page Marque), jamais celles de Trooper.
//
//  Le document reprend celui de la maquette validée
//  (docs/trooper-assistant-commercial/maquette.js, devisDoc()). Les tailles
//  sont en cqw (devis.css) : il se rend pareil à l'écran et à l'impression
//  (186 mm de large entre les marges d'une feuille A4). Aucun texte inventé :
//  les lignes, les prix, les conditions et les mentions viennent du devis, de
//  la liste de produits et de la fiche de l'entreprise. Montants en centimes,
//  TVA en points de base ; la langue du document est celle du devis.
//
//  Chargé par la page d'impression et par les tests.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/catalogue_rendu.php';

/** Un montant en centimes : « 1 560,00 € » (espace fine insécable entre milliers, insécable avant €). L'euro dans toutes les langues. */
function tr_dv_montant(int $cents, string $lang = 'fr'): string {
    return ($cents < 0 ? "\u{2212}" : '') . number_format(abs($cents) / 100, 2, ',', "\u{202F}") . "\u{00A0}€";
}

/** Un taux en points de base : « 6 % », « 5,5 % ». */
function tr_dv_taux(int $bp): string {
    $n = number_format($bp / 100, 2, ',', '');
    return rtrim(rtrim($n, '0'), ',') . "\u{00A0}%";
}

/** Une date AAAA-MM-JJ (ou date et heure) en toutes lettres, dans la langue courante : « 10 janvier 2027 ». */
function tr_dv_date(string $d): string {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $d, $m)) return '';
    $mois = [1 => wsm_ai_t('janvier'), wsm_ai_t('février'), wsm_ai_t('mars'), wsm_ai_t('avril'), wsm_ai_t('mai'), wsm_ai_t('juin'),
             wsm_ai_t('juillet'), wsm_ai_t('août'), wsm_ai_t('septembre'), wsm_ai_t('octobre'), wsm_ai_t('novembre'), wsm_ai_t('décembre')];
    return (int) $m[3] . ' ' . ($mois[(int) $m[2]] ?? '') . ' ' . $m[1];
}

/**
 * Ce qu'il faut pour rendre un devis : la charte de la marque, son logo, les mentions de
 * l'entreprise, le magasin du devis, la langue du devis, et l'adresse d'un média
 * (`$urlMedia(int $id): string`).
 */
function tr_dv_contexte(PDO $pdo, array $firma, array $devis, callable $urlMedia): array {
    $marque = wsm_ai_marque($pdo, (int) ($devis['marque_id'] ?? 0)) ?: wsm_ai_marque_de($pdo, $firma);
    $mid = (int) ($marque['id'] ?? 0);
    $logo = null;
    foreach (['logo_clair', 'logo_principal', 'icone'] as $r) if ($logo = wsm_ai_media_logo($pdo, $mid, $r)) break;
    $lang = (string) ($devis['langue'] ?? 'fr');
    return [
        'charte' => wsm_ai_charte($pdo, $mid),
        'marque' => (string) ($marque['nom'] ?? $firma['nom'] ?? ''),
        'logo_id' => $logo ? (int) $logo['id'] : 0,
        'mentions' => wsm_ai_firma_mentions($firma),
        'magasin' => (int) ($devis['magasin_id'] ?? 0) > 0 ? wsm_ai_magasin($pdo, $firma, (int) $devis['magasin_id']) : null,
        'lang' => isset(WSM_AI_LANGUES[$lang]) ? $lang : 'fr',
        'url_media' => $urlMedia,
    ];
}

/** Les variables de la charte (tr_cat_variables), et --sur : la couleur du texte posé sur la couleur principale. */
function tr_dv_variables(array $charte): string {
    // Le titre d'un devis finit sur une police sans empattement, jamais sur Georgia : si la police de la charte ne charge pas, le document reste net.
    $s = str_replace("', Georgia, serif", "', system-ui, sans-serif", tr_cat_variables($charte));
    $sur = preg_match('/--v:(#[0-9A-F]{6})/', $s, $m) && tr_cat_luminance($m[1]) > 0.5 ? '#202326' : '#FFFFFF';
    return substr($s, 0, -1) . ';--sur:' . $sur . '"';
}

/**
 * Les feuilles de style des polices du document : celles de la charte (Google Fonts), et, à défaut de police
 * dans la charte, Baloo 2 et Work Sans par la feuille fonts.css du design system, comme l'en-tête de l'espace.
 * `$fontsUrl` : l'adresse de fonts.css ('' si le design system n'est pas compilé).
 */
function tr_dv_polices_liens(array $charte, string $fontsUrl): string {
    $h = $fontsUrl !== '' ? '<link rel="stylesheet" href="' . tr_cat_e($fontsUrl) . '">' : '';
    return $h . tr_cat_polices_liens($charte);
}

/** Les initiales d'une raison sociale, quand il n'y a pas de logo. */
function tr_dv_initiales(string $nom): string {
    $mots = preg_split('/[\s\-]+/u', trim($nom), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $i = '';
    foreach (array_slice($mots, 0, 2) as $w) $i .= mb_strtoupper(mb_substr($w, 0, 1));
    return $i;
}

/** Le devis en document : le <div class="dv-doc"> du A4, dans la langue du devis. */
function tr_dv_document(array $devis, array $ctx): string {
    return wsm_ai_dans_langue($ctx['lang'], fn() => tr_dv_document_corps($devis, $ctx));
}

function tr_dv_document_corps(array $d, array $ctx): string {
    $e = 'tr_cat_e';
    $m = $ctx['mentions'];
    $c = $d['client'] ?? [];
    $calc = $d['calc'];
    $lang = $ctx['lang'];
    $eur = fn(int $v) => $e(tr_dv_montant($v, $lang));
    $brouillon = ($d['statut'] ?? '') === 'brouillon';
    $h = '<div class="dv-doc" ' . tr_dv_variables($ctx['charte']) . '><div class="in">';
    // Un brouillon s'imprime marqué, sans case de signature : seul un devis « Prêt » se signe.
    if ($brouillon) $h .= '<div class="dv-projet">' . $e(wsm_ai_t('Projet, non valable')) . '</div>';

    // L'en-tête : la marque, puis le numéro et les dates.
    $logo = (int) $ctx['logo_id'] > 0 ? (string) ($ctx['url_media'])((int) $ctx['logo_id']) : '';
    $marque = $logo !== '' ? '<img class="logo" src="' . $e($logo) . '" alt="' . $e($m['raison']) . '">' : '<i>' . $e(tr_dv_initiales($m['raison'])) . '</i>';
    $ville = trim($m['cp'] . ' ' . $m['ville']);
    $adresse = implode(', ', array_filter([$m['adresse'], $ville]));
    $contact = implode(' · ', array_filter([$m['email'], $m['tel']]));
    $h .= '<div class="dv-haut"><div class="dv-marque">' . $marque . '<span><b>' . $e($m['raison']) . '</b>'
        . ($adresse !== '' || $contact !== '' ? '<small>' . $e($adresse) . ($adresse !== '' && $contact !== '' ? '<br>' : '') . $e($contact) . '</small>' : '') . '</span></div>';
    $date = tr_dv_date((string) $d['created_at']);
    $lieu = $m['ville'] !== '' ? wsm_ai_t('%s, le %s', $m['ville'], $date) : wsm_ai_t('Le %s', $date);
    $h .= '<div class="dv-ref"><b>' . $e(wsm_ai_t('Devis %s', $d['numero'])) . '</b><span>' . $e($lieu) . '</span>'
        . ($d['valide_jusqu'] !== '' ? '<span>' . $e(wsm_ai_t('Valable jusqu\'au %s', tr_dv_date($d['valide_jusqu']))) . '</span>' : '') . '</div></div>';

    // Le client.
    $cAdr = implode(', ', array_filter([trim((string) ($c['adresse'] ?? '')), trim(trim((string) ($c['code_postal'] ?? '')) . ' ' . trim((string) ($c['ville'] ?? '')))]));
    $nom = trim((string) ($c['societe'] ?? '')) !== '' ? (string) $c['societe'] : (string) ($c['contact'] ?? '');
    $h .= '<div class="dv-client"><span class="kick">' . $e(wsm_ai_t('Pour')) . '</span><b>' . $e($nom) . '</b>';
    if (trim((string) ($c['societe'] ?? '')) !== '' && trim((string) ($c['contact'] ?? '')) !== '') $h .= '<span>' . $e(wsm_ai_t('À l\'attention de %s', $c['contact'])) . '</span>';
    if ($cAdr !== '') $h .= '<span>' . $e($cAdr) . '</span>';
    if (trim((string) ($c['numero_tva'] ?? '')) !== '') $h .= '<span>' . $e(wsm_ai_t('TVA %s', $c['numero_tva'])) . '</span>';
    $h .= '</div>';

    // Le titre et l'introduction.
    if (trim($d['titre']) !== '') $h .= '<h4>' . $e($d['titre']) . '</h4>';
    $h .= tr_cat_paragraphes((string) $d['intro']);

    // Le tableau : les lignes du devis hors options, puis la livraison.
    $lignes = ''; $options = [];
    foreach ($calc['lignes'] as $l) {
        if (!empty($l['option'])) { $options[] = $l; continue; }
        $non = $l['total_cents'] === null;
        $lignes .= '<tr><td>' . $e($l['libelle']) . '</td><td class="r">' . (int) $l['qte'] . '</td><td class="r">' . ($non ? $e(wsm_ai_t('à chiffrer')) : $eur((int) $l['prix_cents'])) . '</td><td class="r">'
            . (isset($l['tva_bp']) ? $e(tr_dv_taux((int) $l['tva_bp'])) : '') . '</td><td class="r">' . ($non ? $e(wsm_ai_t('à chiffrer')) : $eur((int) $l['total_cents'])) . '</td></tr>';
    }
    if ($calc['livraison'] !== null) {
        $lv = $calc['livraison'];
        $lignes .= '<tr><td>' . $e(wsm_ai_t('Livraison')) . '</td><td class="r">1</td><td class="r">' . ($lv['offerte'] ? $e(wsm_ai_t('offerte')) : $eur((int) $lv['frais_cents'])) . '</td><td class="r">'
            . $e(tr_dv_taux((int) $lv['tva_bp'])) . '</td><td class="r">' . $eur((int) $lv['frais_cents']) . '</td></tr>';
    }
    $h .= '<table><thead><tr><th>' . $e(wsm_ai_t('Produit')) . '</th><th class="r">' . $e(wsm_ai_t('Qté')) . '</th><th class="r">' . $e(wsm_ai_t('Prix HT')) . '</th><th class="r">' . $e(wsm_ai_t('TVA')) . '</th><th class="r">' . $e(wsm_ai_t('Total HT')) . '</th></tr></thead>';
    $h .= '<tbody>' . $lignes . '</tbody>';

    // Les totaux : par livraison si le devis se répète, sinon une fois ; puis le mois.
    $rec = $calc['mois'] !== null;
    $f = '';
    $ligneT = fn(string $lib, string $val, string $cl = '') => '<tr' . ($cl !== '' ? ' class="' . $cl . '"' : '') . '><td colspan="4">' . $e($lib) . '</td><td class="r">' . $val . '</td></tr>';
    if ((int) $calc['remise_cents'] > 0) $f .= $ligneT(wsm_ai_t('Remise %s', (int) $d['remise_pct'] . "\u{00A0}%"), $eur(-(int) $calc['remise_cents']));
    $f .= $ligneT($rec ? wsm_ai_t('Par livraison, HT') : wsm_ai_t('Total HT'), $eur((int) $calc['ht']));
    foreach ($calc['tva'] as $bp => $v) $f .= $ligneT(wsm_ai_t('TVA %s', tr_dv_taux((int) $bp)), $eur((int) $v));
    $f .= $ligneT($rec ? wsm_ai_t('Par livraison, TTC') : wsm_ai_t('Total TTC'), $eur((int) $calc['ttc']), 'fort');
    if ($rec) {
        $mo = $calc['mois'];
        $lib = (int) $mo['n'] === 1 ? wsm_ai_t('Par mois (1 livraison), HT') : wsm_ai_t('Par mois (%d livraisons), HT', (int) $mo['n']);
        $f .= '<tr class="mois"><td colspan="4">' . $e($lib) . '</td><td class="r">' . $eur((int) $mo['ht']) . '<br><small>' . $e(wsm_ai_t('%s TTC', tr_dv_montant((int) $mo['ttc'], $lang))) . '</small></td></tr>';
        if ($calc['fidelite'] !== null) {
            $fi = $calc['fidelite'];
            $f .= $ligneT(wsm_ai_t('Dès le %de mois, fidélité −%s', (int) $fi['des_mois'], (int) $fi['pct'] . "\u{00A0}%"), $e(wsm_ai_t('%s HT', tr_dv_montant((int) $fi['ht_mois'], $lang))), 'fidel');
        }
    }
    $h .= '<tfoot>' . $f . '</tfoot></table>';

    // Les options.
    if ($options) {
        $h .= '<div class="opt-d"><b>' . $e(wsm_ai_t('En option')) . '</b><ul>';
        foreach ($options as $o) {
            $non = $o['total_cents'] === null;
            $h .= '<li><span>' . $e($o['libelle']) . '</span><span class="r">' . (int) $o['qte'] . ' × ' . ($non ? $e(wsm_ai_t('à chiffrer')) : $eur((int) $o['prix_cents']) . ' ' . $e(wsm_ai_t('HT')))
                . ($non ? '' : ' = ' . $eur((int) $o['total_cents']) . ' ' . $e(wsm_ai_t('HT'))) . '</span></li>';
        }
        $h .= '</ul></div>';
    }

    // Les conditions.
    $cd = (array) ($d['conditions'] ?? []);
    $cl = [];
    if (trim((string) ($cd['debut'] ?? '')) !== '') $cl[] = wsm_ai_t('Début : %s', trim((string) $cd['debut']));
    if (trim((string) ($cd['livraison_txt'] ?? '')) !== '') $cl[] = trim((string) $cd['livraison_txt']);
    if (trim((string) ($cd['modification'] ?? '')) !== '') $cl[] = trim((string) $cd['modification']);
    $pf = (int) ($cd['prix_fermes'] ?? 0);
    if ($pf > 0) $cl[] = $pf === 1 ? wsm_ai_t('Prix fermes pendant 1 mois.') : wsm_ai_t('Prix fermes pendant %d mois.', $pf);
    // Le paiement vide : celui par défaut, dans la langue du devis ; un texte saisi reste tel quel.
    $paiement = trim((string) ($cd['paiement'] ?? ''));
    if ($paiement === '' || $paiement === WSM_AI_DEVIS_PAIEMENT_DEFAUT) $paiement = wsm_ai_t('30 jours fin de mois');
    $cl[] = wsm_ai_t('Paiement : %s.', $paiement);
    if ($cl) $h .= '<div class="dv-cond"><span class="kick">' . $e(wsm_ai_t('Conditions')) . '</span><ul>' . implode('', array_map(fn($x) => '<li>' . $e($x) . '</li>', $cl)) . '</ul></div>';

    // Le bon pour accord, à partir de « Prêt ».
    if (!$brouillon) $h .= '<div class="dv-accord"><div class="sig"><b>' . $e(wsm_ai_t('Bon pour accord')) . '</b><small>' . $e(wsm_ai_t('Date, nom et signature')) . '</small></div></div>';

    // Le pied.
    $pied = array_filter([$m['raison'], $m['tva'] !== '' ? wsm_ai_t('TVA %s', $m['tva']) : '', $m['iban'] !== '' ? wsm_ai_t('IBAN %s', $m['iban']) : '']);
    if ($brouillon) $h .= '<div class="dv-fin"></div>';   // le pied reste en bas de la page, comme sous la signature
    $h .= '<div class="dv-pied">' . $e(implode(' · ', $pied)) . '</div>';
    return $h . '</div></div>';
}
