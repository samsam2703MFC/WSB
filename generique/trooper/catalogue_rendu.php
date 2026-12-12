<?php
// ============================================================================
//  catalogue_rendu.php, le rendu des pages d'un catalogue, dans la charte DU
//  CLIENT (ses couleurs et ses polices, page Marque ; ses 4 pages de la marque,
//  Charte des catalogues), jamais celles de Trooper ni de L'Atelier by.
//
//  Les pages reprennent celles de la maquette validée
//  (docs/trooper-assistant-commercial/maquette.js, objet PG). Les tailles sont
//  en cqw (catalogue.css) : une page se rend pareil en vignette, en double page
//  et à l'impression. Aucun texte inventé : les titres, textes et prix viennent
//  du catalogue, de la liste de produits et de la charte.
//
//  Chargé par les pages qui montrent un catalogue, et par les tests.
// ============================================================================
declare(strict_types=1);

function tr_cat_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** #RGB ou #RRGGBB vers #RRGGBB ; null sinon. */
function tr_cat_hex($h): ?string {
    $h = trim((string) $h);
    if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i', $h, $m)) $h = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
    return preg_match('/^#[0-9a-f]{6}$/i', $h) ? strtoupper($h) : null;
}

/** La luminance relative d'une couleur #RRGGBB (0 noir, 1 blanc). */
function tr_cat_luminance(string $hex): float {
    $c = array_map(function ($i) use ($hex) {
        $v = hexdec(substr($hex, $i, 2)) / 255;
        return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }, [1, 3, 5]);
    return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}

/** Un nom de police sûr dans un style : lettres, chiffres, espaces, tirets. */
function tr_cat_police($n): ?string {
    $n = trim((string) $n);
    return $n !== '' && mb_strlen($n) <= 60 && preg_match('/^[\p{L}\p{N} \-]+$/u', $n) ? $n : null;
}

/**
 * Les variables d'une page, tirées de la charte (wsm_ai_charte) : un attribut style.
 * --v principale (1re couleur), --oc accent (2e), --cr fond clair (la plus claire),
 * --en encre (la plus foncée), --f-titre et --f-texte (1re et 2e police).
 * Sans couleur : les jetons de l'espace (--t-*) ; sans police : Baloo 2 et Work Sans.
 */
function tr_cat_variables(array $charte): string {
    $cols = [];
    foreach ((array) ($charte['couleurs'] ?? []) as $c) {
        $h = tr_cat_hex(is_array($c) ? ($c['hex'] ?? '') : $c);
        if ($h !== null && !in_array($h, $cols, true)) $cols[] = $h;
    }
    if ($cols) {
        $lum = array_combine($cols, array_map('tr_cat_luminance', $cols));
        asort($lum);
        $fonce = array_key_first($lum);
        $clair = array_key_last($lum);
        $v = ['--v' => $cols[0], '--oc' => $cols[1] ?? $cols[0],
              '--cr' => $lum[$clair] > 0.7 ? $clair : '#F6F5F1', '--en' => $lum[$fonce] < 0.15 ? $fonce : '#202326'];
    } else {
        // Les valeurs des jetons --t-* en clair : la page d'impression ne charge pas trooper.css.
        $v = ['--v' => '#1B1F4B', '--oc' => '#4A4F86', '--cr' => '#ECE4DB', '--en' => '#1B1F4B'];
    }
    $p = array_values(array_filter(array_map(fn($t) => tr_cat_police(is_array($t) ? ($t['nom'] ?? '') : $t), (array) ($charte['typos'] ?? []))));
    $v['--f-titre'] = "'" . ($p[0] ?? 'Baloo 2') . "', Georgia, serif";
    $v['--f-texte'] = "'" . ($p[1] ?? 'Work Sans') . "', system-ui, sans-serif";
    return 'style="' . implode(';', array_map(fn($k, $x) => $k . ':' . $x, array_keys($v), $v)) . '"';
}

/**
 * Les feuilles de style des polices de la charte, de Google Fonts seulement : une feuille d'un autre
 * hôte entrerait dans les pages des franchisés (jeton CSRF compris), et une page de présentation
 * (fonts.google.com/specimen) n'est pas une feuille de style.
 */
function tr_cat_polices_liens(array $charte): string {
    $out = '';
    foreach ((array) ($charte['typos'] ?? []) as $t) {
        $s = is_array($t) ? (string) ($t['source'] ?? '') : '';
        if (preg_match('#^https://fonts\.googleapis\.com/css2?\?[^\s"<>]+$#', $s)) $out .= '<link rel="stylesheet" href="' . tr_cat_e($s) . '">';
    }
    return $out;
}

/** Le QR code d'une adresse, en SVG ; '' si l'adresse est vide ou trop longue. */
function tr_cat_qr(string $url): string {
    return $url === '' ? '' : wsm_qr_svg($url);
}

/**
 * Ce qu'il faut pour rendre les pages d'un catalogue : la charte, la charte des catalogues
 * (la version figée si le catalogue est imprimé), la marque, son logo, la langue, et
 * l'adresse d'un média de la médiathèque (`$urlMedia(int $id): string`).
 */
function tr_cat_contexte(PDO $pdo, array $firma, array $cat, string $lang, callable $urlMedia): array {
    $marque = wsm_ai_marque($pdo, (int) $cat['marque_id']) ?: wsm_ai_marque_de($pdo, $firma);
    $mid = (int) ($marque['id'] ?? 0);
    $cc = $cat['charte_version'] ? wsm_ai_charte_cat($pdo, $mid, (int) $cat['charte_version']) : wsm_ai_charte_cat($pdo, $mid);
    $logo = null;
    foreach (['logo_clair', 'logo_principal', 'icone'] as $r) if ($logo = wsm_ai_media_logo($pdo, $mid, $r)) break;
    return [
        'lang' => in_array($lang, WSM_AI_CAT_LANGUES, true) ? $lang : 'fr',
        'charte' => wsm_ai_charte($pdo, $mid),
        'charte_cat' => $cc['contenu'], 'charte_cat_version' => $cc['version'],
        'marque' => (string) ($marque['nom'] ?? $firma['nom'] ?? ''),
        'logo_id' => $logo ? (int) $logo['id'] : 0,
        'url_media' => $urlMedia,
    ];
}

/** L'illustration de remplacement (un produit sans photo, une page libre sans photo) : un épi, aux couleurs de la page. */
function tr_cat_illu(string $classe = ''): string {
    return '<svg class="illu-pg ' . $classe . '" viewBox="0 0 120 90" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><rect width="120" height="90" fill="var(--cr)"/>'
        . '<g fill="none" stroke="var(--v)" stroke-width="2.2" stroke-linecap="round" opacity=".55"><path d="M60 76V24"/>'
        . '<path d="M60 34c-7-2-11-8-11-14 7 1 11 6 11 14zM60 34c7-2 11-8 11-14-7 1-11 6-11 14zM60 48c-7-2-11-8-11-14 7 1 11 6 11 14zM60 48c7-2 11-8 11-14-7 1-11 6-11 14zM60 62c-7-2-11-8-11-14 7 1 11 6 11 14zM60 62c7-2 11-8 11-14-7 1-11 6-11 14z"/></g></svg>';
}

/** La photo d'un média, ou l'illustration. */
function tr_cat_photo(array $ctx, int $mediaId, string $alt = ''): string {
    $u = $mediaId > 0 ? (string) ($ctx['url_media'])($mediaId) : '';
    return $u !== '' ? '<img src="' . tr_cat_e($u) . '" alt="' . tr_cat_e($alt) . '" loading="lazy">' : tr_cat_illu();
}

/** Des paragraphes depuis un texte saisi (lignes vides = nouveaux paragraphes). */
function tr_cat_paragraphes(string $t): string {
    $out = '';
    foreach (preg_split('/\n\s*\n/', trim($t)) ?: [] as $p) if (trim($p) !== '') $out .= '<p>' . nl2br(tr_cat_e(trim($p))) . '</p>';
    return $out;
}

/** Le prix d'un produit tel qu'il s'affiche, remise comprise. */
function tr_cat_prix(array $it, string $lang): string {
    if (($it['prix_cents'] ?? 0) <= 0) return '';
    $p = tr_cat_e(wsm_ai_prix_txt((int) $it['prix_cents'], $lang));
    if (!empty($it['prix_avant_cents']) && !empty($it['remise_pct'])) {
        return '<s>' . tr_cat_e(wsm_ai_prix_txt((int) $it['prix_avant_cents'], $lang)) . '</s> ' . $p . ' <em>' . tr_cat_e("\u{2212}" . $it['remise_pct'] . ' %') . '</em>';
    }
    return $p;
}

/** La description d'un produit dans la langue du catalogue ; jamais une autre langue. */
function tr_cat_desc(array $it, string $lang): string {
    return (string) ($lang === 'nl' ? ($it['desc_nl'] ?? '') : ($it['desc_fr'] ?? ''));
}

/** Une date AAAA-MM-JJ en « 2/01 ». */
function tr_cat_jour(?string $d): string {
    return $d ? (int) substr($d, 8, 2) . '/' . substr($d, 5, 2) : '';
}

/** La vignette d'une promotion (un lot). */
function tr_cat_vignette_promo(array $it, string $lang): string {
    $dates = $it['du'] ?? null ? wsm_ai_t('du %s au %s', tr_cat_jour($it['du']), tr_cat_jour($it['au'] ?? null)) : '';
    return '<div class="vign-o"><span class="b">' . tr_cat_e(wsm_ai_t('Lot')) . '</span><b>' . tr_cat_e($it['libelle']) . '</b>'
        . '<span class="pr">' . tr_cat_e(wsm_ai_prix_txt((int) $it['prix_cents'], $lang)) . '</span>'
        . (!empty($it['prix_avant_cents']) ? '<s>' . tr_cat_e(wsm_ai_prix_txt((int) $it['prix_avant_cents'], $lang)) . '</s>' : '')
        . ($dates !== '' ? '<small>' . tr_cat_e($dates) . '</small>' : '') . '</div>';
}

/** Le pied d'une page : la marque et le numéro. */
function tr_cat_pied(int $n, array $ctx): string {
    return '<div class="pied-pg"><span>' . tr_cat_e($ctx['marque']) . '</span><span>' . $n . '</span></div>';
}

/** L'en-tête d'une page de produits : surtitre, titre, selon l'en-tête choisi (titre, bandeau, grande illustration). */
function tr_cat_entete(array $page, string $surtitre, string $titre): string {
    $h4 = '<h4' . ($page['script'] ? ' class="script"' : '') . '>' . tr_cat_e($titre) . '</h4>';
    return match ($page['header']) {
        'bandeau' => '<div class="band">' . tr_cat_illu('mini') . '<span>' . tr_cat_e($surtitre) . '</span></div>' . $h4,
        'grande' => '<div class="grande">' . tr_cat_illu() . '</div><span class="kick">' . tr_cat_e($surtitre) . '</span>' . $h4,
        default => '<span class="kick">' . tr_cat_e($surtitre) . '</span>' . $h4,
    };
}

/** La case d'un produit dans une grille ou une mosaïque. */
function tr_cat_case(array $it, array $page, array $ctx): string {
    if ($it['type'] === 'promo') return tr_cat_vignette_promo($it, $ctx['lang']);
    $d = $page['desc'] ? tr_cat_desc($it, $ctx['lang']) : '';
    return '<div><div class="ph-pg">' . tr_cat_photo($ctx, (int) $it['media_id'], $it['nom']) . '</div><b>' . tr_cat_e($it['nom']) . '</b>'
        . '<span>' . tr_cat_prix($it, $ctx['lang']) . '</span>' . ($d !== '' ? '<small class="desc">' . tr_cat_e($d) . '</small>' : '') . '</div>';
}

/** La place libre d'une page pas pleine : sa photo de la médiathèque, sinon l'illustration. */
function tr_cat_place_libre(array $page, array $ctx, int $cases): string {
    if ($cases <= 0) return '';
    $ph = $page['filler'] === 'photo' && $page['filler_media'] ? tr_cat_photo($ctx, (int) $page['filler_media']) : tr_cat_illu();
    return '<div class="libre" style="grid-column:span ' . min(2, $cases) . '"><div class="ph-pg">' . $ph . '</div></div>';
}

/** Les lignes d'une liste avec prix, par catégorie. */
function tr_cat_tarif(array $items, array $ctx): string {
    $lignes = ''; $cat = null;
    foreach ($items as $it) {
        if ($it['type'] === 'promo') {
            $lignes .= '<tr class="promo-l"><td>' . tr_cat_e($it['libelle']) . '</td><td class="r">' . tr_cat_e(wsm_ai_prix_txt((int) $it['prix_cents'], $ctx['lang'])) . '</td></tr>';
            continue;
        }
        if ($it['categorie'] !== $cat) { $cat = $it['categorie']; $lignes .= '<tr class="cat"><td colspan="2">' . tr_cat_e($cat) . '</td></tr>'; }
        $lignes .= '<tr><td>' . tr_cat_e($it['nom']) . '</td><td class="r">' . tr_cat_prix($it, $ctx['lang']) . '</td></tr>';
    }
    return '<table class="tar"><thead><tr><th>' . tr_cat_e(wsm_ai_t('Produit')) . '</th><th class="r">' . tr_cat_e(wsm_ai_t('Prix')) . '</th></tr></thead><tbody>' . $lignes . '</tbody></table>';
}

/** Une page de la marque, d'après la charte des catalogues. */
function tr_cat_page_marque(array $pg, array $cat, array $ctx): string {
    $n = (int) $pg['n'];
    $cc = $ctx['charte_cat'];
    $gab = fn(array $x) => ' gab-' . strtolower($x['gabarit'] ?? 'A');
    switch ($pg['slot']) {
        case 'couverture':
            $c = $cc['couverture'];
            $cats = [];
            foreach ($cat['pages_remplies'] as $p) if (!empty($p['page']['category']) && !in_array($p['page']['category'], $cats, true)) $cats[] = $p['page']['category'];
            $visuel = $c['gabarit'] === 'A' ? '' : '<div class="ph-pg">' . ($c['media_id'] ? tr_cat_photo($ctx, (int) $c['media_id']) : tr_cat_illu()) . '</div>';
            $logo = $ctx['logo_id'] ? '<img class="logo-img" src="' . tr_cat_e(($ctx['url_media'])($ctx['logo_id'])) . '" alt="' . tr_cat_e($ctx['marque']) . '">' : '';
            return '<div class="pg couv' . $gab($c) . '"><div class="in"><span class="kick">' . tr_cat_e(wsm_ai_t('Catalogue')) . '</span><h4>' . tr_cat_e($cat['titre']) . '</h4>'
                . ($cats ? '<p>' . tr_cat_e(wsm_ai_cat_liste(array_map('mb_strtolower', array_slice($cats, 0, 5)))) . '</p>' : '') . $visuel
                . '<div class="logo-cl">' . $logo . '<span class="se">' . tr_cat_e($ctx['marque']) . '</span></div></div></div>';
        case 'page2':
        case 'avant_derniere':
            $c = $cc[$pg['slot']];
            $img = $pg['slot'] === 'page2' && $c['gabarit'] !== 'A' ? '<div class="ph-pg img-m">' . tr_cat_photo($ctx, (int) ($c['media_id'] ?? 0)) . '</div>' : '';
            $haut = $c['gabarit'] === 'B' ? $img : '';
            $bas = $c['gabarit'] === 'C' ? $img : '';
            return '<div class="pg marque-pg' . $gab($c) . '"><div class="in">' . ($c['titre'] !== '' ? '<h4>' . tr_cat_e($c['titre']) . '</h4>' : '')
                . $haut . '<div class="texte-m">' . tr_cat_paragraphes($c['texte']) . '</div>' . $bas . tr_cat_pied($n, $ctx) . '</div></div>';
        default:
            $c = $cc['derniere'];
            $qr = tr_cat_qr($c['qr_url']);
            $lien = preg_replace('#^https?://#', '', $c['qr_url']);
            return '<div class="pg dos' . $gab($c) . '"><div class="in">'
                . ($qr !== '' ? '<div class="qr-l"><span class="qr">' . $qr . '</span><p><b>' . tr_cat_e($lien) . '</b></p></div>' : '')
                . '<div class="texte-m">' . tr_cat_paragraphes($c['texte']) . '</div>'
                . '<div class="carte-v"><p><b>' . tr_cat_e($ctx['marque']) . '</b></p></div>' . tr_cat_pied($n, $ctx) . '</div></div>';
    }
}

/**
 * Le HTML d'une page du catalogue entier (`$pg` : une entrée de `pages_remplies`).
 * Le style de la charte (tr_cat_variables) se pose sur le conteneur des pages.
 */
function tr_cat_page(array $pg, array $cat, array $ctx): string {
    // Les mots fixes de la page (« Notre sélection », « Gamme », « Lot »…) sont dans la langue
    // de la version imprimée, pas dans celle de l'interface de la personne qui la regarde.
    return wsm_ai_dans_langue($ctx['lang'] ?? 'fr', fn() => tr_cat_page_dans($pg, $cat, $ctx));
}

/** tr_cat_page, la langue du catalogue déjà posée. */
function tr_cat_page_dans(array $pg, array $cat, array $ctx): string {
    if (($pg['sorte'] ?? '') === 'marque') return tr_cat_page_marque($pg, $cat, $ctx);
    $n = (int) $pg['n'];
    $page = wsm_ai_cat_page($pg['page'] ?? []);
    $items = $pg['items'] ?? [];
    $lang = $ctx['lang'];
    $classes = 'pg gab-' . strtolower($page['template']) . ($page['header'] === 'bandeau' ? ' bande' : '');
    $titre = $page['category'] ?? ($page['gamme'] ?? wsm_ai_t('Notre sélection'));
    $surtitre = $page['gamme'] ?? ($page['category'] !== null ? $cat['titre'] : wsm_ai_t('Tout le catalogue'));
    $pied = tr_cat_pied($n, $ctx);
    $texte = $page['text'] !== null ? '<p class="conseil">' . tr_cat_e($page['text']) . '</p>' : '';
    switch ($page['layout']) {
        case WSM_AI_CAT_LIBRE:
            $ph = $page['filler_media'] ? tr_cat_photo($ctx, (int) $page['filler_media']) : tr_cat_illu();
            return '<div class="pg libre-p"><div class="ph-pg">' . $ph . '</div>' . ($page['text'] !== null ? '<span class="leg">' . tr_cat_e($page['text']) . '</span>' : '') . '<span class="num-p">' . $n . '</span></div>';
        case 'presentation':
        case 'presentation_liste':
            $liste = $page['layout'] === 'presentation_liste' && $items ? tr_cat_tarif($items, $ctx) : '';
            return '<div class="pg pres' . ($liste !== '' ? ' pres-l' : '') . '"><div class="in"><span class="kick">' . tr_cat_e(wsm_ai_t('Gamme')) . '</span><h4>' . tr_cat_e($page['gamme'] ?? $titre) . '</h4>'
                . ($liste === '' ? '<div class="dess">' . tr_cat_illu() . '</div>' : '') . ($page['text'] !== null ? '<p>' . tr_cat_e($page['text']) . '</p>' : '') . $liste . $pied . '</div></div>';
        case 'pleine':
        case 'une_image':
            $p = null; $promo = null;
            foreach ($items as $it) { if ($it['type'] === 'produit' && !$p) $p = $it; elseif ($it['type'] === 'promo') $promo = $it; }
            if (!$p) return '<div class="' . $classes . ' ved"><div class="in">' . tr_cat_entete($page, $surtitre, $titre) . $pied . '</div></div>';
            $d = tr_cat_desc($p, $lang);
            $promoTxt = $promo ? tr_cat_e($promo['libelle'] . ' : ' . wsm_ai_prix_txt((int) $promo['prix_cents'], $lang)) : (!empty($p['remise_pct']) ? tr_cat_e("\u{2212}" . $p['remise_pct'] . ' %') : '');
            return '<div class="' . $classes . ' ved"><div class="in"><div class="ph-pg">' . tr_cat_photo($ctx, (int) $p['media_id'], $p['nom']) . '</div>'
                . '<span class="kick">' . tr_cat_e($page['category'] ?? $surtitre) . '</span><h4' . ($page['script'] ? ' class="script"' : '') . '>' . tr_cat_e($p['nom']) . '</h4>'
                . ($d !== '' ? '<p>' . tr_cat_e($d) . '</p>' : '') . '<div class="prix-v">' . tr_cat_prix($p, $lang) . '</div>'
                . ($promoTxt !== '' ? '<div class="promo-v">' . $promoTxt . '</div>' : '') . $texte . $pied . '</div></div>';
        case 'liste':
            return '<div class="' . $classes . ' grille"><div class="in">' . tr_cat_entete($page, $surtitre, $titre) . tr_cat_tarif($items, $ctx) . $texte . $pied . '</div></div>';
        case 'mosaique':
        case 'deux_images':
            $cases = implode('', array_map(fn($it) => tr_cat_case($it, $page, $ctx), $items));
            return '<div class="' . $classes . ' grille"><div class="in">' . tr_cat_entete($page, $surtitre, $titre) . '<div class="m4' . ($page['layout'] === 'deux_images' ? ' m2' : '') . '">' . $cases . '</div>' . $texte . $pied . '</div></div>';
        case 'vedette':
            $first = null; $reste = [];
            foreach ($items as $it) { if ($first === null && $it['type'] === 'produit') $first = $it; else $reste[] = $it; }
            $haut = '';
            if ($first) {
                $d = tr_cat_desc($first, $lang);
                $haut = '<div class="vedette-l"><div class="ph-pg">' . tr_cat_photo($ctx, (int) $first['media_id'], $first['nom']) . '</div><div><b>' . tr_cat_e($first['nom']) . '</b>'
                    . ($d !== '' ? '<small class="desc">' . tr_cat_e($d) . '</small>' : '') . '<span>' . tr_cat_prix($first, $lang) . '</span></div></div>';
            }
            $cases = implode('', array_map(fn($it) => tr_cat_case($it, $page, $ctx), $reste));
            return '<div class="' . $classes . ' grille"><div class="in">' . tr_cat_entete($page, $surtitre, $titre) . $haut . '<div class="g6">' . $cases . '</div>' . $texte . $pied . '</div></div>';
        default: // grille
            $cases = implode('', array_map(fn($it) => tr_cat_case($it, $page, $ctx), $items));
            $libres = $items ? wsm_ai_cat_capacite($page) - count($items) : 0;
            return '<div class="' . $classes . ' grille"><div class="in">' . tr_cat_entete($page, $surtitre, $titre) . '<div class="g6">' . $cases . tr_cat_place_libre($page, $ctx, $libres) . '</div>' . $texte . $pied . '</div></div>';
    }
}

/**
 * L'ordre d'imposition d'un cahier piqué de $n pages (livret A4 plié, 2 pages A5 par face).
 * Feuille k : recto (N − 2k, 2k + 1), verso (2k + 2, N − 2k − 1), N étant $n arrondi au
 * multiple de 4 supérieur. Les positions en trop deviennent des faces blanches (0), placées
 * juste avant la dernière page, qui reste au dos du livret.
 * @return list<array{0:int,1:int}> les faces, [gauche, droite], dans l'ordre d'impression
 */
function tr_cat_imposition(int $n): array {
    if ($n < 1) return [];
    $N = intdiv($n + 3, 4) * 4;
    $page = fn(int $p) => $p === $N ? $n : ($p >= $n ? 0 : $p);
    $faces = [];
    for ($k = 0; $k < $N / 4; $k++) {
        $faces[] = [$page($N - 2 * $k), $page(2 * $k + 1)];
        $faces[] = [$page(2 * $k + 2), $page($N - 2 * $k - 1)];
    }
    return $faces;
}
