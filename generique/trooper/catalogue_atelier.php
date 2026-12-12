<?php
// ============================================================================
//  catalogue_atelier.php, ce que les écrans des imprimés partagent : les onglets
//  de l'assistant commercial, les 6 étapes, les petits plans des mises en page,
//  le conteneur des pages (la charte du client en variables) et les accès.
//
//  Les écrans reprennent la maquette validée (docs/trooper-assistant-commercial/,
//  écrans cat-1 à cat-6, cat-page, charte). Chargé par pages/catalogue*.php.
// ============================================================================
defined('TROOPER') || exit;
require_once __DIR__ . '/catalogue_rendu.php';

/** Les mises en page, leur nom à l'écran (les LAYOUT_LABELS du module). */
function tr_cat_mises_noms(): array {
    return [
        'vedette' => t('1 vedette + 4'), 'grille' => t('Grille 2 × 3'), 'liste' => t('Liste avec prix'),
        'mosaique' => t('Grandes vignettes 2 × 2'), 'une_image' => t('1 image'), 'deux_images' => t('2 images'),
        'pleine' => t('Pleine page'), 'presentation' => t('Présentation seule'), 'presentation_liste' => t('Présentation + liste'),
        WSM_AI_CAT_LIBRE => t('Page libre'),
    ];
}
function tr_cat_gabarits_noms(): array { return ['A' => t('A · Classique'), 'B' => t('B · Bandeau'), 'C' => t('C · Épuré')]; }
function tr_cat_entetes_noms(): array { return ['titre' => t('Titre + pictogramme'), 'bandeau' => t('Bandeau illustré'), 'grande' => t('Grande illustration')]; }
function tr_cat_statuts_noms(): array { return ['brouillon' => t('Brouillon'), 'pret' => t('PDF prêt'), 'imprime' => t('Imprimé')]; }
function tr_cat_slots_noms(): array { return ['couverture' => t('Couverture'), 'page2' => t('Page 2'), 'avant_derniere' => t('Avant-dernière page'), 'derniere' => t('Dernière page')]; }

/** Le petit plan d'une mise en page (comme les icônes de l'assistant du module). */
function tr_cat_plan(string $k, string $classe = ''): string {
    $box = fn($x, $y, $w, $h, $c) => '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" rx="1.4" fill="' . $c . '"/>';
    $lignes = function ($x, $y, $n, $w, $pas = 3.4) use ($box) { $o = ''; for ($i = 0; $i < $n; $i++) $o .= $box($x, $y + $i * $pas, $i === $n - 1 ? $w * .6 : $w, 1.4, '#CDD0E3'); return $o; };
    [$d, $p, $f] = ['#4A4F86', '#ECE4DB', '#E1E3F0'];
    $s = match ($k) {
        'couverture' => $box(0, 0, 42, 59, $d) . $box(0, 16, 42, 26, $p) . $box(4, 5, 24, 3, '#AEB3DA') . $box(4, 50, 12, 3, '#AEB3DA'),
        'page2', 'avant_derniere' => $box(4, 4, 34, 16, $p) . $lignes(4, 25, 7, 34),
        'derniere' => $box(4, 6, 16, 16, $d) . $lignes(23, 8, 3, 15) . $box(0, 44, 42, 15, $f),
        'vedette' => $box(4, 4, 18, 2.6, $d) . $box(4, 9, 34, 20, $p) . $box(4, 32, 16, 10, $p) . $box(4, 45, 16, 10, $p) . $box(22, 32, 16, 10, $p) . $box(22, 45, 16, 10, $p),
        'liste' => $box(4, 4, 20, 2.6, $d) . implode('', array_map(fn($i) => $box(4, 10 + $i * 4.2, 24, 1.3, '#CDD0E3') . $box(31, 10 + $i * 4.2, 7, 1.3, '#CDD0E3'), range(0, 10))),
        'mosaique' => $box(4, 4, 18, 2.6, $d) . $box(4, 10, 16, 19, $p) . $box(22, 10, 16, 19, $p) . $box(4, 33, 16, 19, $p) . $box(22, 33, 16, 19, $p),
        'une_image' => $box(4, 4, 18, 2.6, $d) . $box(4, 10, 34, 34, $p) . $lignes(4, 48, 2, 30),
        'deux_images' => $box(4, 4, 18, 2.6, $d) . $box(4, 10, 34, 20, $p) . $box(4, 33, 34, 20, $p),
        'pleine' => $box(0, 0, 42, 40, $p) . $box(4, 44, 26, 3, $d) . $lignes(4, 50, 2, 30),
        'presentation' => $box(0, 0, 42, 59, '#D7C29A') . '<path d="M13 30l-2-10 7 5 3-8 3 8 7-5-2 10z" fill="#fff"/>' . $box(8, 40, 26, 3, '#fff'),
        'presentation_liste' => $box(0, 0, 42, 26, '#D7C29A') . $lignes(4, 30, 7, 34, 3.6),
        WSM_AI_CAT_LIBRE => $box(0, 0, 42, 59, $p),
        default => $box(4, 4, 18, 2.6, $d) . implode('', array_map(fn($r) => $box(4, 10 + $r * 16, 16, 11, $p) . $box(22, 10 + $r * 16, 16, 11, $p), [0, 1, 2])),
    };
    return '<span class="gab' . ($classe !== '' ? ' ' . e($classe) : '') . '"><svg viewBox="0 0 42 59" aria-hidden="true">' . $s . '</svg></span>';
}

/** Le cadenas d'une page de la marque. */
function tr_cat_cadenas(): string {
    return '<svg class="cad" viewBox="0 0 24 24" role="img" aria-label="' . e(t('Page de la marque, verrouillée')) . '"><path d="M8 11V8a4 4 0 0 1 8 0v3"/><rect x="5" y="11" width="14" height="10" rx="2"/></svg>';
}

/** Les onglets de l'assistant commercial. Les autres travaux de l'agent restent sur sa page. */
function tr_cat_onglets(PDO $pdo, array $ctx, string $ici): string {
    $poste = wsm_ai_cat_poste($pdo, (int) $ctx['firma']['id']);
    $o = $poste ? ['accueil' => [t('Accueil'), tr_url('agent', ['id' => (int) $poste['id']])]] : [];
    $o['catalogues'] = [t('Imprimés et catalogues'), tr_url('catalogues')];
    $o['devis'] = [t('Devis'), tr_url('devis')];
    // Bureaux (12/12/2026) : seulement quand la marque est reliée au cockpit du réseau ; le nombre de choses à faire en badge
    // (leads à relier et demandes à traiter des magasins que ce client exploite, siège compris : wsm_ai_bureaux_a_faire).
    $nbBx = 0;
    if (wsm_ai_bureaux_connexion($pdo, $ctx['firma'])) {
        $o['bureaux'] = [t('Bureaux'), tr_url('bureaux')];
        if ($ctx['membre'] && wsm_ai_cat_peut($pdo, $ctx['firma'], $ctx['membre'])) $nbBx = wsm_ai_bureaux_a_faire($pdo, $ctx['firma']);
    }
    if ($poste) $o['historique'] = [t('Historique'), tr_url('taches', ['agent' => (int) $poste['id']])];
    $h = '<nav class="ac-onglets" aria-label="' . e(t('Assistant commercial')) . '">';
    foreach ($o as $k => [$l, $u]) $h .= '<a href="' . e($u) . '"' . ($k === $ici ? ' aria-current="page"' : '') . '>' . e($l)
        . ($k === 'bureaux' && $nbBx > 0 ? ' <span class="pastille">' . $nbBx . '</span>' : '') . '</a>';
    // Sur un petit écran la barre défile : l'onglet courant reste en vue (comme la maquette).
    return $h . '</nav><script>(function(){var o=document.currentScript.previousElementSibling,i=o&&o.querySelector("[aria-current]");'
         . 'if(i&&o.scrollWidth>o.clientWidth)o.scrollLeft=Math.max(0,i.offsetLeft-o.offsetLeft-(o.clientWidth-i.offsetWidth)/2);})();</script>';
}

/** L'avancement : « Étape n sur 6 », la barre et les 6 étapes (des liens quand le catalogue existe). */
function tr_cat_etapes(int $n, ?array $cat): string {
    $noms = [t('Catalogue'), t('Produits'), t('Présentation'), t('Questions de Troop'), t('Validation'), t('Feuilleter, imprimer')];
    $h = '<div class="etapes"><div class="en-tete"><span>' . e(($cat ? '' : t('Nouveau catalogue') . ' · ') . t('Étape %d sur 6', $n)) . '</span>'
       . '<span>' . e($cat['titre'] ?? '') . '</span></div><div class="barre" aria-hidden="true"><span style="width:' . round($n / 6 * 100) . '%"></span></div><ol class="six">';
    foreach ($noms as $i => $l) {
        $k = $i + 1;
        $etiquette = '<span>' . $k . '</span>' . e($l);
        $lien = $cat && $k !== $n ? '<a href="' . e(tr_url('catalogue', ['id' => $cat['id'], 'e' => $k])) . '">' . $etiquette . '</a>' : $etiquette;
        $h .= '<li class="' . ($k < $n ? 'fait' : ($k === $n ? 'ici' : '')) . '"' . ($k === $n ? ' aria-current="step"' : '') . '>' . $lien . '</li>';
    }
    return $h . '</ol></div>';
}

/** Le contexte de rendu des pages dans l'espace (les médias passent par ?p=media). */
function tr_cat_ctx_rendu(PDO $pdo, array $firma, array $cat, string $lang): array {
    return tr_cat_contexte($pdo, $firma, $cat, $lang, fn(int $id) => tr_url('media', ['id' => $id]));
}

/** Un conteneur de pages : la charte du client en variables, le format. */
function tr_cat_conteneur(array $rendu, array $cat, string $classe, string $html): string {
    return '<div class="' . e($classe) . ' fmt-' . strtolower($cat['format']) . '" ' . tr_cat_variables($rendu['charte']) . '>' . $html . '</div>';
}

/** La langue des pages montrées : ?ver=fr|nl, parmi celles du catalogue. */
function tr_cat_version(array $cat): string {
    $v = is_string($_GET['ver'] ?? null) ? $_GET['ver'] : '';
    return in_array($v, $cat['langs'], true) ? $v : ($cat['langs'][0] ?? 'fr');
}

/** Le choix de la langue des pages, quand le catalogue en a deux. */
function tr_cat_versions_seg(array $cat, string $ver, array $q): string {
    if (count($cat['langs']) < 2) return '';
    $h = '<span class="seg">';
    foreach ($cat['langs'] as $l) $h .= '<a href="' . e(tr_url('catalogue', $q + ['ver' => $l])) . '"' . ($l === $ver ? ' aria-current="true"' : '') . '>' . e(strtoupper($l)) . '</a>';
    return $h . '</span>';
}

/** Le titre court d'une page dans les listes : la marque, ou sa catégorie, sa gamme, sa mise en page. */
function tr_cat_page_titre(array $pg): string {
    if ($pg['sorte'] === 'marque') return tr_cat_slots_noms()[$pg['slot']] ?? '';
    $p = $pg['page'];
    if ($p['layout'] === WSM_AI_CAT_LIBRE) return t('Page libre');
    return (string) ($p['category'] ?? $p['gamme'] ?? t('Notre sélection'));
}

/** Les contrôles d'un catalogue, en liste (alerte, question, ok). */
function tr_cat_controles_html(array $ctl): string {
    $h = '<ul class="checks">';
    foreach ($ctl as $c) {
        $pages = $c['pages'] ? '<small>' . e(t(count($c['pages']) > 1 ? 'pages %s' : 'page %s', wsm_ai_cat_liste($c['pages']))) . '</small>' : '';
        $h .= '<li class="k-' . e($c['niveau']) . '"><b>' . e($c['titre']) . '</b><span>' . e($c['detail']) . '</span>' . $pages . '</li>';
    }
    return $h . '</ul>';
}

/** Un écran qui ne peut pas s'ouvrir : 404, sans rien du catalogue. */
function tr_cat_introuvable(array $ctx): never {
    http_response_code(404);
    tr_head(t('Catalogue introuvable'), $ctx, 'mes-agents');
    echo tr_vide(t('Catalogue introuvable'), t('Ce catalogue n\'existe pas, ou il n\'est pas à votre entreprise.'), tr_url('catalogues'), t('Vos imprimés'));
    tr_foot();
    exit;
}
