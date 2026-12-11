<?php
// ============================================================================
//  agenci_catalogues_regles.php, le moteur des pages des catalogues.
//
//  Repris du module Marketing « Imprimés et catalogues » (consultant_BO,
//  marketing/app/api/src/Service/CatalogueService.php : smallestFormat,
//  autoPages, organise, fill, resize), en fonctions pures sans base.
//
//  Un catalogue a de 8 à 16 pages, par 2. Les 4 pages de la marque (couverture,
//  page 2, avant-dernière, dernière) ne sont pas ici : ces fonctions rangent les
//  pages INTÉRIEURES (taille − 4). Une page intérieure n est la page n + 3 du
//  catalogue entier (la couverture est la page 1).
//
//  Une catégorie est son nom ; une gamme aussi.
// ============================================================================
declare(strict_types=1);

const WSM_AI_CAT_PAGES = [8, 10, 12, 14, 16];
const WSM_AI_CAT_MARQUE = 4;
const WSM_AI_CAT_FORMATS = ['A5' => [148, 210], 'A4' => [210, 297]];
/** Les mises en page et leur capacité en produits (LAYOUTS du module). */
const WSM_AI_CAT_MISES = ['vedette' => 5, 'grille' => 6, 'liste' => 12, 'mosaique' => 4, 'une_image' => 1, 'deux_images' => 2, 'pleine' => 1, 'presentation' => 0, 'presentation_liste' => 8];
const WSM_AI_CAT_PRESENTATIONS = ['presentation', 'presentation_liste'];
/** Une page libre : ni produit ni présentation, une photo ou l'illustration de la marque la prend. */
const WSM_AI_CAT_LIBRE = 'libre';
const WSM_AI_CAT_GABARITS = ['A', 'B', 'C'];
const WSM_AI_CAT_ENTETES = ['titre', 'bandeau', 'grande'];
const WSM_AI_CAT_REMPLISSAGES = ['photo', 'illustration'];
const WSM_AI_CAT_STATUTS = ['brouillon', 'pret', 'imprime'];
const WSM_AI_CAT_LANGUES = ['fr', 'nl'];
const WSM_AI_CAT_VIDE = ['layout' => 'grille', 'category' => null];

/** Une page complète, avec ses réglages par défaut (l'ordre des clés est fixe). */
function wsm_ai_cat_page(array $p): array {
    $layout = (string) ($p['layout'] ?? 'grille');
    if (!isset(WSM_AI_CAT_MISES[$layout]) && $layout !== WSM_AI_CAT_LIBRE) $layout = 'grille';
    $txt = fn($k) => isset($p[$k]) && $p[$k] !== '' ? (string) $p[$k] : null;
    return [
        'layout' => $layout,
        'category' => $txt('category'),
        'gamme' => $txt('gamme'),
        'product' => isset($p['product']) && (int) $p['product'] > 0 ? (int) $p['product'] : null,
        'template' => in_array($p['template'] ?? '', WSM_AI_CAT_GABARITS, true) ? $p['template'] : 'A',
        'header' => in_array($p['header'] ?? '', WSM_AI_CAT_ENTETES, true) ? $p['header'] : 'titre',
        'script' => !empty($p['script']),
        'filler' => in_array($p['filler'] ?? '', WSM_AI_CAT_REMPLISSAGES, true) ? $p['filler'] : null,
        'filler_media' => isset($p['filler_media']) && (int) $p['filler_media'] > 0 ? (int) $p['filler_media'] : null,
        'desc' => !empty($p['desc']),
        'text' => $txt('text'),
    ];
}

/** La capacité d'une page en produits. */
function wsm_ai_cat_capacite(array $page): int {
    return WSM_AI_CAT_MISES[$page['layout']] ?? 0;
}

/** « Notre sélection » : une page de produits sans catégorie ni gamme ; elle prend ce qui reste. */
function wsm_ai_cat_est_selection(array $page): bool {
    return !in_array($page['layout'], [...WSM_AI_CAT_PRESENTATIONS, 'pleine', WSM_AI_CAT_LIBRE], true)
        && ($page['category'] ?? null) === null && ($page['gamme'] ?? null) === null;
}

/** La plus petite taille qui contient `$interieures` pages intérieures (16 au-delà). */
function wsm_ai_cat_taille(int $interieures): int {
    foreach (WSM_AI_CAT_PAGES as $n) {
        if ($interieures <= $n - WSM_AI_CAT_MARQUE) return $n;
    }
    return WSM_AI_CAT_PAGES[count(WSM_AI_CAT_PAGES) - 1];
}

/** Les mises en page qu'une catégorie peut prendre à l'étape « Présentation ». */
const WSM_AI_CAT_MISES_CATEGORIE = ['vedette', 'grille', 'liste', 'mosaique', 'une_image', 'deux_images'];

/**
 * Les pages d'une suite de catégories (catégorie → nombre de produits) : la première
 * en vedette si `$vedette`, puis des grilles ; en listes si `$dense`. Les réglages d'une
 * catégorie (`$prefs[cat]` : layout, template, header, script, desc, pleine) passent avant,
 * sauf la mise en page quand il faut tout passer en listes.
 */
function wsm_ai_cat_pages_categories(array $parCategorie, bool $dense, bool $vedette, ?string $gamme, array $prefs = []): array {
    $pages = [];
    foreach ($parCategorie as $cat => $n) {
        $cat = (string) $cat;
        $pref = is_array($prefs[$cat] ?? null) ? $prefs[$cat] : [];
        $voulue = in_array($pref['layout'] ?? '', WSM_AI_CAT_MISES_CATEGORIE, true) ? $pref['layout'] : null;
        $habillage = array_intersect_key($pref, array_flip(['template', 'header', 'script', 'desc']));
        $reste = $n;
        if (!empty($pref['pleine']) && $reste > 0) {
            $pages[] = wsm_ai_cat_page(['layout' => 'pleine', 'category' => $cat === '' ? null : $cat, 'gamme' => $gamme, 'product' => (int) $pref['pleine']] + $habillage);
            $reste--;
        }
        while ($reste > 0) {
            $layout = $dense ? 'liste' : ($voulue ?? ($vedette && $pages === [] ? 'vedette' : 'grille'));
            $pages[] = wsm_ai_cat_page(['layout' => $layout, 'category' => $cat === '' ? null : $cat, 'gamme' => $gamme] + $habillage);
            $reste -= WSM_AI_CAT_MISES[$layout];
        }
    }
    return $pages;
}

/**
 * La répartition automatique.
 *
 * Les produits hors des gammes cochées d'abord, une catégorie par page (la première en
 * vedette). Puis, gamme par gamme : sa présentation sur une page paire du catalogue entier
 * (une page libre intercalée quand il le faut), puis ses produits par catégorie.
 * Plus de 16 pages : on passe en listes ; puis les pages libres de parité partent ; au-delà,
 * la dernière page devient « Notre sélection » en liste (les produits restés sans place
 * sont rendus par `wsm_ai_cat_remplir`).
 *
 * @param list<array{id:int, categorie:string, gamme:string}> $produits
 * @param list<string> $gammes Les gammes cochées, dans leur ordre.
 * @param array<string, array> $prefs Les réglages par catégorie (étape « Présentation »).
 * @return array{pages: list<array>, taille: int}
 */
function wsm_ai_cat_pages_auto(array $produits, array $gammes, array $prefs = []): array {
    $gammes = array_values(array_unique(array_filter(array_map('strval', $gammes), fn($g) => $g !== '')));
    $hors = [];
    $parGamme = array_fill_keys($gammes, []);
    foreach ($produits as $p) {
        $cat = (string) ($p['categorie'] ?? '');
        $g = (string) ($p['gamme'] ?? '');
        if ($g !== '' && array_key_exists($g, $parGamme)) $parGamme[$g][$cat] = ($parGamme[$g][$cat] ?? 0) + 1;
        else $hors[$cat] = ($hors[$cat] ?? 0) + 1;
    }
    $max = WSM_AI_CAT_PAGES[count(WSM_AI_CAT_PAGES) - 1] - WSM_AI_CAT_MARQUE;
    $construire = function (bool $dense, bool $parite) use ($hors, $parGamme, $prefs): array {
        $out = wsm_ai_cat_pages_categories($hors, $dense, true, null, $prefs);
        foreach ($parGamme as $g => $cats) {
            if ($parite && (count($out) + 3) % 2 === 1) $out[] = wsm_ai_cat_page(['layout' => WSM_AI_CAT_LIBRE]);
            $out[] = wsm_ai_cat_page(['layout' => 'presentation', 'gamme' => (string) $g]);
            $out = array_merge($out, wsm_ai_cat_pages_categories($cats, $dense, false, (string) $g, $prefs));
        }
        return $out;
    };
    $pages = $construire(false, true);
    if (count($pages) > $max) $pages = $construire(true, true);
    if (count($pages) > $max) $pages = $construire(true, false);
    if (count($pages) > $max) {
        $pages = array_slice($pages, 0, $max);
        $pages[$max - 1] = wsm_ai_cat_page(['layout' => 'liste']);
    }
    $taille = wsm_ai_cat_taille(count($pages));
    while (count($pages) < $taille - WSM_AI_CAT_MARQUE) $pages[] = wsm_ai_cat_page(WSM_AI_CAT_VIDE);
    return ['pages' => $pages, 'taille' => $taille];
}

/**
 * Range les produits dans les pages.
 *
 * Une pleine page garde son produit (`product`), réservé avant tout. Chaque page de produits
 * prend ceux de sa catégorie (et de sa gamme quand elle en a), dans la limite de sa capacité ;
 * puis une page de catégorie rattachée à une gamme prend les produits de sa catégorie restés
 * sans place ; une présentation avec liste prend les premiers de sa gamme restés sans page ;
 * « Notre sélection » prend ce qui reste, en dernier, où qu'elle soit placée.
 *
 * @param list<array> $pages
 * @param list<array{id:int, categorie:string, gamme:string}> $produits
 * @return array{items: list<list<int>>, restes: list<int>}
 */
function wsm_ai_cat_remplir(array $pages, array $produits): array {
    $pages = array_values(array_map('wsm_ai_cat_page', $pages));
    // L'ordre de rangement : par catégorie, dans l'ordre où elles apparaissent, puis l'ordre des produits.
    $rang = [];
    foreach ($produits as $p) $rang[(string) ($p['categorie'] ?? '')] ??= count($rang);
    $ordre = array_keys($produits);
    usort($ordre, fn($a, $b) => [$rang[(string) ($produits[$a]['categorie'] ?? '')], $a] <=> [$rang[(string) ($produits[$b]['categorie'] ?? '')], $b]);
    $parId = [];
    foreach ($ordre as $k) $parId[(int) $produits[$k]['id']] ??= $k;

    $out = array_fill(0, count($pages), []);
    $place = [];
    $reserve = [];
    foreach ($pages as $i => $pg) {
        if ($pg['layout'] === 'pleine' && $pg['product'] !== null && isset($parId[$pg['product']]) && !isset($reserve[$parId[$pg['product']]])) {
            $reserve[$parId[$pg['product']]] = $i;
        }
    }
    $va = function (array $pg, int $k) use ($produits): bool {
        $p = $produits[$k];
        if ($pg['category'] !== null && (string) ($p['categorie'] ?? '') !== $pg['category']) return false;
        if ($pg['gamme'] !== null && (string) ($p['gamme'] ?? '') !== $pg['gamme']) return false;
        return true;
    };
    $prendre = function (int $i, callable $ok) use (&$out, &$place, &$reserve, $pages, $ordre, $produits): void {
        $cap = wsm_ai_cat_capacite($pages[$i]);
        foreach ($ordre as $k) {
            if (count($out[$i]) >= $cap) break;
            if (isset($place[$k]) || isset($reserve[$k]) || !$ok($k)) continue;
            $place[$k] = true;
            $out[$i][] = (int) $produits[$k]['id'];
        }
    };

    // 1. Les pleines pages : leur produit réservé, sinon le premier de leur catégorie (et gamme).
    foreach ($pages as $i => $pg) {
        if ($pg['layout'] !== 'pleine') continue;
        $mien = array_search($i, $reserve, true);
        if ($mien !== false) {
            unset($reserve[$mien]);
            $place[$mien] = true;
            $out[$i][] = (int) $produits[$mien]['id'];
        } else {
            $prendre($i, fn($k) => $va($pg, $k));
        }
    }
    $selections = [];
    $listes = [];
    // 2. Les pages de produits d'une catégorie ou d'une gamme.
    foreach ($pages as $i => $pg) {
        if ($pg['layout'] === 'pleine' || $pg['layout'] === WSM_AI_CAT_LIBRE || $pg['layout'] === 'presentation') continue;
        if ($pg['layout'] === 'presentation_liste') { $listes[] = $i; continue; }
        if (wsm_ai_cat_est_selection($pg)) { $selections[] = $i; continue; }
        $prendre($i, fn($k) => $va($pg, $k));
    }
    // 3. Une page de catégorie rattachée à une gamme prend sa catégorie, quelle que soit la gamme.
    foreach ($pages as $i => $pg) {
        if ($pg['category'] === null || $pg['gamme'] === null || in_array($pg['layout'], ['pleine', 'presentation', 'presentation_liste', WSM_AI_CAT_LIBRE], true)) continue;
        $prendre($i, fn($k) => (string) ($produits[$k]['categorie'] ?? '') === $pg['category']);
    }
    // 4. Les présentations avec liste, dans l'ordre des produits.
    foreach ($listes as $i) $prendre($i, fn($k) => $va($pages[$i], $k));
    // 5. « Notre sélection » : ce qui reste.
    foreach ($selections as $i) $prendre($i, fn($k) => true);

    $restes = [];
    foreach ($ordre as $k) if (!isset($place[$k])) $restes[] = (int) $produits[$k]['id'];
    return ['items' => $out, 'restes' => $restes];
}

/**
 * Change le nombre de pages. En agrandissant, des pages vides s'ajoutent à la fin ; en
 * réduisant, seules des pages de la fin sans produit ni présentation sont retirées. Une page
 * qui en porte n'est jamais retirée en silence (CATALOGUE_PAGES_NOT_EMPTY du module).
 *
 * @throws InvalidArgumentException taille inconnue, ou pages non vides (« La page %d porte %d produit(s). »)
 * @return list<array> Les pages intérieures, exactement taille − 4.
 */
function wsm_ai_cat_redimensionner(array $pages, int $taille, array $produits): array {
    if (!in_array($taille, WSM_AI_CAT_PAGES, true)) {
        throw new InvalidArgumentException(sprintf('Un catalogue a de 8 à 16 pages, par 2 (pas %d).', $taille));
    }
    $pages = array_values(array_map('wsm_ai_cat_page', $pages));
    $interieures = $taille - WSM_AI_CAT_MARQUE;
    if (count($pages) <= $interieures) {
        while (count($pages) < $interieures) $pages[] = wsm_ai_cat_page(WSM_AI_CAT_VIDE);
        return $pages;
    }
    $items = wsm_ai_cat_remplir($pages, $produits)['items'];
    $details = [];
    for ($i = $interieures; $i < count($pages); $i++) {
        if ($items[$i] !== []) $details[] = sprintf('La page %d porte %d produit(s).', $i + 3, count($items[$i]));
        elseif (in_array($pages[$i]['layout'], WSM_AI_CAT_PRESENTATIONS, true)) $details[] = sprintf('La page %d présente une gamme.', $i + 3);
    }
    if ($details) {
        throw new InvalidArgumentException(sprintf('Passer à %d pages retirerait des pages qui portent des produits. ', $taille) . implode(' ', $details)
            . ' Changez leur mise en page, ou répartissez automatiquement.');
    }
    return array_slice($pages, 0, $interieures);
}
