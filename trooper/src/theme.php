<?php
// ============================================================================
//  Trooper — le thème de chaque client (lot 3 du socle, Task 6, 05/12/2026).
//
//  L'appli et le back office d'un client prennent ses couleurs, ses polices, son logo, le nom et l'icône de son appli.
//  Le thème est un réglage du client, en JSON :
//    theme  {"couleurs": {"--<variable>": "#RRGGBB", …}, "polices": [{"famille": "…", "fichier": "….woff2", "graisse": "400"}],
//            "police_titres": "<famille>", "police_texte": "<famille>", "logo": "….svg|png", "nom_app": "…",
//            "nom_court": "…", "icone": "….png", "fond_app": "#RRGGBB"}
//  Seul ce qui diffère du défaut est gardé ; ses fichiers sont dans tr_donnees('theme'). TR_THEME_DEFAUT est le thème
//  Trooper neutre (les valeurs de generique/trooper/trooper.css, les polices du système, le nom « Trooper ») : celui
//  de l'écran de connexion, de la console et d'un client qui n'a rien posé. Aucun client n'est écrit ici : le thème de
//  chacun arrive par son back office (section « Thème », PDG seul) ou, au lot 5, par l'export de sa maison.
//
//  Le thème sort par public/api/theme.php (la feuille :root{…} et ses @font-face), public/api/manifest.php (le
//  manifeste de l'appli) et public/api/fichier.php (les fichiers du client de la session, theme/ et polices/ seulement).
//  Les valeurs qui vont dans une feuille de style ne laissent passer que ce qu'elles doivent : des couleurs #RRGGBB, des
//  familles en lettres, chiffres, espace, point, tiret et souligné, des noms de fichiers [A-Za-z0-9._-]. Un fichier
//  déposé est vérifié avant d'être rangé : une police .otf, .ttf ou .woff2 (sa signature), une image PNG (lue comme
//  telle) ou SVG sans script ni référence externe (refusée, pas nettoyée), 2 Mo au plus.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les polices du système : celles du thème Trooper, et la suite de toute police d'un client. */
const TR_THEME_POLICES_SYSTEME = 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';

/** Le thème Trooper neutre. Les couleurs sont les variables CSS de app.css, admin.css et graphique.js (la console de
 *  l'exploitant garde son écran) ;
 *  leurs valeurs, celles de generique/trooper/trooper.css (:root) ; les séries des graphiques, celles de graphique.js. */
const TR_THEME_DEFAUT = [
    'couleurs' => [
        '--accent' => '#FFC933',               // Principale : les boutons principaux (--t-sun)
        '--color-text' => '#1B1F4B',           // Encre : les textes et les titres (--t-ink)
        '--color-text-muted' => '#4A4F86',     // Encre douce : les textes secondaires (--t-soft)
        '--color-bg' => '#F6F6FF',             // Fond : le fond des pages (--t-page)
        '--color-surface' => '#FFFFFF',        // Cartes : les cartes et les feuilles (--t-card)
        '--color-border' => '#E1E3F0',         // Filets : les traits et les bordures (--t-line)
        '--ok' => '#1F9D5C',                   // Réussite (--t-ok)
        '--alerte' => '#D93A2B',               // Alerte (--t-err)
        '--chart-1' => '#B03048',              // les graphiques, séries 1 à 5 (graphique.js)
        '--chart-2' => '#1B6FA8',
        '--chart-3' => '#1E8E3E',
        '--chart-4' => '#6B4FBB',
        '--chart-5' => '#D6286F',
    ],
    'polices' => [],
    'police_titres' => '',                     // une famille de polices, '' : celles du système
    'police_texte' => '',
    'logo' => '',                              // '' : le robot de Trooper
    'nom_app' => 'Trooper',
    'nom_court' => '',                         // '' : le nom de l'appli
    'icone' => '',                             // '' : l'icône de Trooper (troop-*.png)
    'fond_app' => '#FFFFFF',                   // l'écran de démarrage de l'appli installée
];

/** Les polices déposées, au plus ; un fichier déposé, au plus (octets). */
const TR_THEME_POLICES_MAX = 12;
const TR_THEME_FICHIER_MAX = 2 * 1024 * 1024;
/** Les sous-dossiers des données du client que public/api/fichier.php sert, et ce qu'il y sert. */
const TR_THEME_SERVIS = ['theme' => ['woff2', 'ttf', 'otf', 'png', 'svg'], 'polices' => ['woff2', 'ttf', 'otf']];
const TR_THEME_TYPES = ['woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf', 'png' => 'image/png', 'svg' => 'image/svg+xml'];
const TR_THEME_SVG_NS = 'http://www.w3.org/2000/svg';
// Les éléments refusés dans un SVG déposé, quel que soit leur préfixe (leur nom local, en minuscules).
const TR_THEME_SVG_INTERDITS = ['script', 'foreignobject', 'iframe', 'embed', 'object', 'style', 'handler', 'listener', 'link', 'meta', 'base'];

// Chaque motif qui juge une valeur entière se termine par « $ » avec le modificateur D : sans lui, « $ » accepte un
// retour à la ligne final (« #FFC933\n », « essai.woff2\n »).

/** Une couleur #RRGGBB (en majuscules), ou null. */
function tr_theme_couleur(mixed $v): ?string {
    return is_string($v) && preg_match('/^#[0-9A-Fa-f]{6}$/D', $v) ? strtoupper($v) : null;
}

/** Un nom de fichier du thème : [A-Za-z0-9._-], sans point en tête, d'une des extensions $ext. */
function tr_theme_nom_fichier(mixed $v, array $ext): bool {
    return is_string($v) && strlen($v) <= 100 && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.([a-z0-9]+)$/D', $v, $m) === 1 && in_array($m[1], $ext, true);
}

/** Une famille de polices : lettres, chiffres, espace, point, tiret, souligné ; 40 signes au plus. */
function tr_theme_famille(mixed $v): bool {
    return is_string($v) && preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._-]{0,39}$/uD', $v) === 1 && !str_ends_with($v, ' ');
}

/** Un nom d'appli : 1 à $max signes, sans caractère de contrôle ni chevron. */
function tr_theme_nom(mixed $v, int $max): bool {
    return is_string($v) && trim($v) === $v && mb_strlen($v) <= $max && preg_match('/^[^\p{C}<>]*$/uD', $v) === 1;
}

/**
 * Le thème $t mis en forme sur le défaut. $strict (ce qu'envoie la page) : la première valeur fausse ou la première clé
 * inconnue lève une InvalidArgumentException, au message en clair ; sinon (ce que la base garde) elle est ignorée et
 * le défaut la remplace. Rien n'est lu sur le disque ici (tr_theme_verifier vérifie les fichiers).
 */
function tr_theme_normaliser(array $t, bool $strict): array {
    $refus = function (string $m) use ($strict): bool { if ($strict) throw new InvalidArgumentException($m); return false; };
    $d = TR_THEME_DEFAUT;
    $r = $d;
    foreach (array_keys($t) as $k) if (!array_key_exists((string) $k, $d)) $refus(tr_t('thème : réglage inconnu (%s)', mb_substr((string) $k, 0, 30)));
    if (isset($t['couleurs'])) {
        if (!is_array($t['couleurs'])) $refus(tr_t('thème : les couleurs sont une liste'));
        else foreach ($t['couleurs'] as $var => $val) {
            if (!array_key_exists((string) $var, $d['couleurs'])) { $refus(tr_t('thème : couleur inconnue (%s)', mb_substr((string) $var, 0, 30))); continue; }
            $c = tr_theme_couleur($val);
            if ($c === null) { $refus(tr_t('thème : %s attend une couleur #RRGGBB', (string) $var)); continue; }
            $r['couleurs'][(string) $var] = $c;
        }
    }
    if (isset($t['polices'])) {
        if (!is_array($t['polices']) || !array_is_list($t['polices'])) $refus(tr_t('thème : les polices sont une liste'));
        else foreach ($t['polices'] as $p) {
            if (count($r['polices']) >= TR_THEME_POLICES_MAX) { $refus(tr_t('thème : %d polices au plus', TR_THEME_POLICES_MAX)); break; }
            $f = is_array($p) ? $p : [];
            $g = is_scalar($f['graisse'] ?? '400') ? (string) ($f['graisse'] ?? '400') : '';
            if (!tr_theme_famille($f['famille'] ?? null) || !tr_theme_nom_fichier($f['fichier'] ?? null, ['otf', 'ttf', 'woff2'])
                || !preg_match('/^[1-9]00$/D', $g) || array_diff(array_keys($f), ['famille', 'fichier', 'graisse'])) {
                $refus(tr_t('thème : une police attend une famille, un fichier .otf, .ttf ou .woff2 et une graisse (100 à 900)'));
                continue;
            }
            $r['polices'][] = ['famille' => $f['famille'], 'fichier' => $f['fichier'], 'graisse' => $g];
        }
    }
    $familles = array_column($r['polices'], 'famille');
    foreach (['police_titres', 'police_texte'] as $k) {
        if (!isset($t[$k]) || $t[$k] === '') continue;
        if (!is_string($t[$k]) || !in_array($t[$k], $familles, true)) { $refus(tr_t('thème : la police choisie n\'est pas déposée')); continue; }
        $r[$k] = $t[$k];
    }
    foreach (['logo' => ['png', 'svg'], 'icone' => ['png']] as $k => $ext) {
        if (!isset($t[$k]) || $t[$k] === '') continue;
        if (!tr_theme_nom_fichier($t[$k], $ext)) { $refus($k === 'logo' ? tr_t('thème : le logo est un fichier PNG ou SVG') : tr_t('thème : l\'icône est un fichier PNG')); continue; }
        $r[$k] = $t[$k];
    }
    if (isset($t['nom_app'])) {
        if (!tr_theme_nom($t['nom_app'], 40) || $t['nom_app'] === '') $refus(tr_t('thème : le nom de l\'appli, 1 à 40 signes'));
        else $r['nom_app'] = $t['nom_app'];
    }
    if (isset($t['nom_court'])) {
        if (!tr_theme_nom($t['nom_court'], 20)) $refus(tr_t('thème : le nom court, 20 signes au plus'));
        else $r['nom_court'] = $t['nom_court'];
    }
    if (isset($t['fond_app'])) {
        $c = tr_theme_couleur($t['fond_app']);
        if ($c === null) $refus(tr_t('thème : %s attend une couleur #RRGGBB', 'fond_app'));
        else $r['fond_app'] = $c;
    }
    return $r;
}

/** Le thème $t a-t-il la forme attendue (les couleurs, les polices, les noms) ? Sans lire le disque. */
function tr_theme_valide(array $t): bool {
    try { tr_theme_normaliser($t, true); return true; } catch (InvalidArgumentException $e) { return false; }
}

/** Le thème $t, vérifié pour être enregistré : sa forme (tr_theme_normaliser, strict), puis chacun de ses fichiers
 *  présent dans les données du client. Rend le thème complet ; InvalidArgumentException sinon. */
function tr_theme_verifier(array $t): array {
    $r = tr_theme_normaliser($t, true);
    $fichiers = array_merge(array_column($r['polices'], 'fichier'), array_filter([$r['logo'], $r['icone']]));
    foreach ($fichiers as $f) if (tr_theme_fichier('theme/' . $f) === null) throw new InvalidArgumentException(tr_t('thème : fichier absent (%s)', $f));
    return $r;
}

/** Le thème du client courant, sur le défaut. Un réglage illisible : le défaut (une ligne au journal du serveur). */
function tr_theme(): array {
    $brut = tr_reglage('theme');
    if ($brut === null || $brut === '') return TR_THEME_DEFAUT;
    $t = json_decode($brut, true);
    if (!is_array($t)) { error_log('trooper thème : réglage illisible (client ' . tr_client() . ')'); return TR_THEME_DEFAUT; }
    return tr_theme_normaliser($t, false);
}

/** Le thème de la page : celui du client de la session, le défaut sans client (l'écran de connexion, la console). */
function tr_theme_courant(): array { return tr_client_fixe() ? tr_theme() : TR_THEME_DEFAUT; }

/** Ce que le thème $t change au défaut : ce qu'on garde en base. */
function tr_theme_ecart(array $t): array {
    $e = [];
    $c = array_diff_assoc($t['couleurs'], TR_THEME_DEFAUT['couleurs']);
    if ($c) $e['couleurs'] = $c;
    foreach (TR_THEME_DEFAUT as $k => $v) if ($k !== 'couleurs' && $t[$k] !== $v) $e[$k] = $t[$k];
    return $e;
}

/** La luminance relative d'une couleur #RRGGBB (WCAG). */
function tr_theme_luminance(string $c): float {
    $l = 0.0;
    foreach ([[1, 0.2126], [3, 0.7152], [5, 0.0722]] as [$i, $k]) {
        $v = hexdec(substr($c, $i, 2)) / 255;
        $l += $k * ($v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4);
    }
    return $l;
}

/** Le contraste de deux couleurs #RRGGBB (1 à 21). */
function tr_theme_contraste(string $a, string $b): float {
    [$x, $y] = [tr_theme_luminance($a), tr_theme_luminance($b)];
    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}

/** La pile CSS d'une famille : la famille, puis les polices du système. */
function tr_theme_pile(string $famille): string {
    return ($famille !== '' ? "'$famille'," : '') . str_replace(', ', ',', TR_THEME_POLICES_SYSTEME);
}

/**
 * La feuille du thème $t : :root{…} (ses couleurs ; --sur-accent, le texte sur la couleur principale, l'encre ou le
 * blanc, celui qui se lit le mieux ; --font-display et --font-ui, les titres et le texte), puis un @font-face par police
 * déposée, vers api/fichier.php. $t passe d'abord par tr_theme_normaliser : rien d'autre que ses valeurs vérifiées.
 */
function tr_theme_css(array $t): string {
    $t = tr_theme_normaliser($t, false);
    $c = $t['couleurs'];
    $sur = tr_theme_contraste($c['--accent'], $c['--color-text']) >= tr_theme_contraste($c['--accent'], '#FFFFFF') ? $c['--color-text'] : '#FFFFFF';
    $vars = [];
    foreach ($c as $k => $v) $vars[] = "$k:$v";
    $vars[] = "--sur-accent:$sur";
    $vars[] = '--font-display:' . tr_theme_pile($t['police_titres']);
    $vars[] = '--font-ui:' . tr_theme_pile($t['police_texte']);
    $css = ':root{' . implode(';', $vars) . "}\n";
    $formats = ['woff2' => 'woff2', 'ttf' => 'truetype', 'otf' => 'opentype'];
    foreach ($t['polices'] as $p) {
        $ext = pathinfo($p['fichier'], PATHINFO_EXTENSION);
        $css .= "@font-face{font-family:'{$p['famille']}';src:url(\"../api/fichier.php?f=theme/{$p['fichier']}\") format('{$formats[$ext]}');"
              . "font-weight:{$p['graisse']};font-style:normal;font-display:swap}\n";
    }
    return $css;
}

/** Le manifeste de l'appli du thème $t (servi par public/api/manifest.php : ses adresses partent de public/api/). */
function tr_theme_manifeste(array $t): array {
    $t = tr_theme_normaliser($t, false);
    $court = $t['nom_court'] !== '' ? $t['nom_court'] : mb_substr($t['nom_app'], 0, 20);
    $icones = $t['icone'] !== ''
        ? [['src' => 'fichier.php?f=theme/' . $t['icone'], 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
           ['src' => 'fichier.php?f=theme/' . $t['icone'], 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable']]
        : [['src' => '../troop-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
           ['src' => '../troop-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
           ['src' => '../troop-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable']];
    $raccourci = fn(string $nom, string $vue) => ['name' => $nom, 'short_name' => $nom, 'url' => "../?vue=$vue", 'icons' => [$icones[0]]];
    return [
        'id' => './', 'name' => $t['nom_app'], 'short_name' => $court, 'lang' => tr_langue(), 'dir' => 'ltr',
        'start_url' => '../?source=pwa', 'scope' => '../', 'display' => 'standalone', 'orientation' => 'portrait',
        'background_color' => $t['fond_app'], 'theme_color' => $t['couleurs']['--color-bg'],
        'categories' => ['business', 'productivity'], 'icons' => $icones,
        'shortcuts' => [$raccourci(tr_t('Questions'), 'questions'), $raccourci(tr_t('Mémoire'), 'memoire')],
    ];
}

/** Le chemin d'un fichier servi « <sous-dossier>/<nom> » des données du client courant (TR_THEME_SERVIS), ou null :
 *  un autre sous-dossier, un nom hors [A-Za-z0-9._-], une extension non servie, un fichier absent, un lien. Rien n'est
 *  créé sur le disque (l'accès support lit seulement). */
function tr_theme_fichier(string $f): ?string {
    if (!preg_match('#^([a-z]+)/([A-Za-z0-9][A-Za-z0-9._-]*)$#D', $f, $m) || !isset(TR_THEME_SERVIS[$m[1]])) return null;
    if (!tr_theme_nom_fichier($m[2], TR_THEME_SERVIS[$m[1]])) return null;
    $dossier = tr_donnees($m[1], false);
    $chemin = "$dossier/{$m[2]}";
    if (!is_file($chemin) || is_link($chemin)) return null;
    $vrai = realpath($chemin); $base = realpath($dossier);
    return ($vrai !== false && $base !== false && str_starts_with($vrai, $base . '/')) ? $vrai : null;
}

/** Le type d'un fichier servi, d'après son extension. */
function tr_theme_type(string $chemin): string { return TR_THEME_TYPES[strtolower(pathinfo($chemin, PATHINFO_EXTENSION))] ?? 'application/octet-stream'; }

/**
 * Enregistre le thème $t du client courant (le PDG, par le back office) : vérifié (tr_theme_verifier), gardé sans ce qui
 * est au défaut (effacé s'il n'en diffère pas), puis les fichiers de tr_donnees('theme') qu'il ne nomme plus sont
 * retirés. Rend le thème complet.
 */
function tr_theme_enregistrer(array $t): array {
    $r = tr_theme_verifier($t);
    $e = tr_theme_ecart($r);
    tr_reglage_ecrire('theme', $e ? (string) json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null);
    $garde = array_merge(array_column($r['polices'], 'fichier'), array_filter([$r['logo'], $r['icone']]));
    $dossier = tr_donnees('theme', false);
    if (is_dir($dossier)) foreach (scandir($dossier) ?: [] as $f) {
        if ($f !== '.' && $f !== '..' && !in_array($f, $garde, true) && is_file("$dossier/$f")) @unlink("$dossier/$f");
    }
    return $r;
}

/** Les octets d'une URL de données (data:…;base64,…), ou une InvalidArgumentException. */
function tr_theme_octets(string $donnees): string {
    if (!preg_match('#^data:[a-z0-9.+/-]*(;[a-z0-9=.-]+)*;base64,#i', $donnees, $m)) throw new InvalidArgumentException(tr_t('fichier illisible'));
    if (strlen($donnees) - strlen($m[0]) > intdiv(TR_THEME_FICHIER_MAX * 4, 3) + 4) throw new InvalidArgumentException(tr_t('fichier trop lourd : 2 Mo au plus'));
    $bin = base64_decode(substr($donnees, strlen($m[0])), true);
    if ($bin === false || $bin === '') throw new InvalidArgumentException(tr_t('fichier illisible'));
    if (strlen($bin) > TR_THEME_FICHIER_MAX) throw new InvalidArgumentException(tr_t('fichier trop lourd : 2 Mo au plus'));
    return $bin;
}

/**
 * Range un fichier déposé dans tr_donnees('theme') : $genre police (.otf, .ttf, .woff2), logo (PNG ou SVG) ou icone
 * (PNG carré, 512 px au moins), $nom le nom du fichier sur le poste, $donnees son URL de données. Vérifié avant tout
 * (InvalidArgumentException sinon) ; nommé d'après $nom, en [A-Za-z0-9._-], sans écraser un fichier rangé. Rend
 * ['fichier' => …] et, pour une police, sa famille et sa graisse (lues dans le fichier ; un .woff2, d'après son nom).
 */
function tr_theme_deposer(string $genre, string $nom, string $donnees): array {
    $ext = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
    $admises = ['police' => ['otf', 'ttf', 'woff2'], 'logo' => ['png', 'svg'], 'icone' => ['png']][$genre] ?? null;
    if ($admises === null) throw new InvalidArgumentException(tr_t('dépôt inconnu'));
    if (!in_array($ext, $admises, true)) throw new InvalidArgumentException(match ($genre) {
        'police' => tr_t('une police .otf, .ttf ou .woff2'), 'logo' => tr_t('un logo PNG ou SVG'), default => tr_t('une icône PNG') });
    $bin = tr_theme_octets($donnees);
    $retour = [];
    if ($genre === 'police') {
        $sig = substr($bin, 0, 4);
        $bon = $ext === 'woff2' ? $sig === 'wOF2' : in_array($sig, ["\x00\x01\x00\x00", 'OTTO', 'true'], true);
        if (!$bon) throw new InvalidArgumentException(tr_t('ce fichier n\'est pas une police .otf, .ttf ou .woff2'));
        [$famille, $graisse] = tr_theme_police_lire($bin, $nom);
        $retour = ['famille' => $famille, 'graisse' => $graisse];
    } elseif ($ext === 'png') {
        $i = str_starts_with($bin, "\x89PNG\r\n\x1a\n") ? @getimagesizefromstring($bin) : false;
        if (!$i || $i[2] !== IMAGETYPE_PNG) throw new InvalidArgumentException(tr_t('ce fichier n\'est pas une image PNG'));
        if ($genre === 'icone' && ($i[0] !== $i[1] || $i[0] < 512)) throw new InvalidArgumentException(tr_t('l\'icône est un PNG carré de 512 px au moins'));
    } elseif (!tr_theme_svg_sain($bin)) {
        throw new InvalidArgumentException(tr_t('ce SVG est refusé : un script, un lien, une feuille de style ou un élément qui n\'est pas du SVG ; enregistrez-le en SVG simple, ou déposez un PNG'));
    }
    $base = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) pathinfo($nom, PATHINFO_FILENAME)), '.-_');
    $base = substr($base !== '' ? $base : $genre, 0, 60);
    $dossier = tr_donnees('theme');
    for ($i = 1, $f = "$base.$ext"; file_exists("$dossier/$f"); $f = "$base-" . ++$i . ".$ext");
    if (file_put_contents("$dossier/$f", $bin) === false) throw new RuntimeException('fichier du thème non enregistré');
    return ['fichier' => $f] + $retour;
}

/** La famille et la graisse d'une police : dans sa table name (16, sinon 1) et sa table OS/2 (usWeightClass) pour un
 *  .otf ou un .ttf ; d'après le nom du fichier pour un .woff2 (compressé) ou une table illisible. */
function tr_theme_police_lire(string $bin, string $nom): array {
    $famille = ''; $graisse = 0;
    if (strlen($bin) >= 12 && substr($bin, 0, 4) !== 'wOF2') try {
        $tables = [];
        $n = unpack('n', $bin, 4)[1];
        for ($i = 0; $i < $n && 12 + 16 * ($i + 1) <= strlen($bin); $i++) {
            $r = unpack('a4tag/Nsomme/Noffset/Nlongueur', $bin, 12 + 16 * $i);
            $tables[$r['tag']] = [$r['offset'], $r['longueur']];
        }
        if (isset($tables['OS/2']) && $tables['OS/2'][0] + 6 <= strlen($bin)) $graisse = unpack('n', $bin, $tables['OS/2'][0] + 4)[1];
        if (isset($tables['name']) && $tables['name'][0] + 6 <= strlen($bin)) {
            [$o] = $tables['name'];
            $e = unpack('nformat/ncompte/nchaines', $bin, $o);
            $trouves = [];
            for ($i = 0; $i < $e['compte'] && $o + 6 + 12 * ($i + 1) <= strlen($bin); $i++) {
                $r = unpack('nplateforme/ncodage/nlangue/nid/nlongueur/noffset', $bin, $o + 6 + 12 * $i);
                if (!in_array($r['id'], [1, 16], true)) continue;
                $s = substr($bin, $o + $e['chaines'] + $r['offset'], $r['longueur']);
                // Windows et Unicode : UTF-16BE ; Macintosh : Mac Roman, lu en ISO-8859-1 (les lettres ASCII d'un nom de famille)
                $s = (string) mb_convert_encoding($s, 'UTF-8', $r['plateforme'] === 3 || $r['plateforme'] === 0 ? 'UTF-16BE' : 'ISO-8859-1');
                $rang = ($r['id'] === 16 ? 0 : 2) + ($r['plateforme'] === 3 && $r['langue'] === 0x409 ? 0 : 1);
                $trouves[$rang] ??= $s;
            }
            ksort($trouves);
            foreach ($trouves as $s) { $s = tr_theme_famille_propre($s); if ($s !== '') { $famille = $s; break; } }
        }
    } catch (Throwable $e) { $famille = ''; $graisse = 0; }   // une table illisible : d'après le nom du fichier
    $base = (string) pathinfo($nom, PATHINFO_FILENAME);
    if ($famille === '') $famille = tr_theme_famille_propre((string) preg_replace('/[-_ ]?(thin|extralight|ultralight|light|regular|book|medium|semibold|demibold|bold|extrabold|ultrabold|black|heavy)?(italic)?$/i', '', $base)) ?: tr_t('Police');
    if ($graisse < 100 || $graisse > 900) {
        $mots = ['thin' => 100, 'extralight' => 200, 'ultralight' => 200, 'light' => 300, 'medium' => 500, 'semibold' => 600, 'demibold' => 600,
            'extrabold' => 800, 'ultrabold' => 800, 'bold' => 700, 'black' => 900, 'heavy' => 900];
        $graisse = 400;
        foreach ($mots as $mot => $g) if (stripos($base, $mot) !== false) { $graisse = $g; break; }
    }
    return [$famille, (string) max(100, min(900, (int) round($graisse / 100) * 100))];
}

/** Une famille ramenée aux signes admis (tr_theme_famille) ; '' si rien ne reste. */
function tr_theme_famille_propre(string $s): string {
    $s = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\p{N} ._-]+/u', ' ', $s)));
    $s = trim((string) preg_replace('/^[^\p{L}\p{N}]+/u', '', mb_substr($s, 0, 40)));
    return tr_theme_famille($s) ? $s : '';
}

/**
 * Un SVG sans danger, refusé sinon (jamais nettoyé). C'est la lecture du DOM qui décide (relecture de la Task 6,
 * tour 1 : un préfixe, un échappement CSS ou un attribut src passaient les filtres sur le texte) : DOMDocument, sans
 * réseau ni entité ; la racine <svg> dans l'espace SVG ; aucun DOCTYPE, aucune entité, aucune instruction de traitement
 * (<?xml-stylesheet …?>) ; chaque élément dans l'espace SVG, et aucun de TR_THEME_SVG_INTERDITS (script, foreignObject,
 * iframe, embed, object, style…), quel que soit son préfixe ; aucun attribut dont le nom local commence par « on » ;
 * href et src, dans tout espace, vers « #… » seulement ; un attributeName ni « on… », ni href, ni src ; aucune valeur
 * d'attribut avec « \ » (un échappement CSS), une url() qui ne mène pas à « #… », image-set(), image() ni src(). Les
 * filtres sur le texte d'avant restent devant, en plus : ils ne font que refuser davantage.
 */
function tr_theme_svg_sain(string $svg): bool {
    if ($svg === '' || str_contains($svg, "\0") || !mb_check_encoding($svg, 'UTF-8')) return false;
    if (preg_match('/<!DOCTYPE|<!ENTITY|<\s*(script|foreignObject|iframe|embed|object|link|meta|base)\b|@import|@font-face|image-set\s*\(/i', $svg)) return false;
    if (preg_match('#(?<![A-Za-z0-9_.-])on[a-z]+\s*=#i', $svg)) return false;   // onload=, x:onload=, <rect/onclick=…
    $decode = html_entity_decode($svg, ENT_QUOTES | ENT_XML1 | ENT_HTML5, 'UTF-8');
    $serre = strtolower((string) preg_replace('/[\s\x00-\x1f]+/', '', $decode));
    if (str_contains($serre, 'javascript:') || str_contains($serre, 'vbscript:') || str_contains($serre, 'data:text/html')) return false;
    // chaque href (xlink:href compris) entre guillemets, et vers « #… » seulement
    $hrefs = preg_match_all('/href\s*=/i', $decode);
    if (preg_match_all('/href\s*=\s*(["\'])(.*?)\1/is', $decode, $m) !== $hrefs) return false;
    foreach ($m[2] as $v) if (!str_starts_with(trim($v), '#')) return false;
    if (preg_match_all('/url\(\s*([^)]*)\)/i', $decode, $m)) foreach ($m[1] as $v) if (!str_starts_with(trim($v, " \t\n\r\"'"), '#')) return false;
    if (preg_match('/attributeName\s*=\s*["\']\s*(xlink:)?href/i', $decode)) return false;
    // la décision : le DOM
    $d = new DOMDocument();
    $avant = libxml_use_internal_errors(true);
    $lu = $d->loadXML($svg, LIBXML_NONET);
    libxml_clear_errors(); libxml_use_internal_errors($avant);
    $racine = $lu ? $d->documentElement : null;
    if (!$racine || $d->doctype !== null || $racine->localName !== 'svg' || $racine->namespaceURI !== TR_THEME_SVG_NS) return false;
    for ($pile = [$d]; $pile; ) {
        foreach (array_pop($pile)->childNodes as $n) {
            if ($n instanceof DOMProcessingInstruction || $n instanceof DOMEntityReference || $n instanceof DOMDocumentType) return false;
            if (!$n instanceof DOMElement) continue;    // texte, CDATA, commentaire : rien qui s'exécute hors de <script> et <style>
            if ($n->namespaceURI !== TR_THEME_SVG_NS || in_array(strtolower((string) $n->localName), TR_THEME_SVG_INTERDITS, true)) return false;
            foreach ($n->attributes ?? [] as $a) if (!tr_theme_svg_attribut_sain($a)) return false;
            $pile[] = $n;
        }
    }
    return true;
}

/** Un attribut d'un SVG déposé (tr_theme_svg_sain) : sa valeur est celle que lit le navigateur, entités décodées. */
function tr_theme_svg_attribut_sain(DOMAttr $a): bool {
    $nom = strtolower((string) $a->localName);
    $v = (string) $a->value;
    if (str_starts_with($nom, 'on')) return false;
    if (($nom === 'href' || $nom === 'src') && !str_starts_with(trim($v), '#')) return false;
    if ($nom === 'attributename') {
        $cible = strtolower(trim($v));
        $cible = substr($cible, (int) strrpos(":$cible", ':'));      // « xlink:href » → « href »
        if (str_starts_with($cible, 'on') || $cible === 'href' || $cible === 'src') return false;
    }
    if (str_contains($v, '\\')) return false;                         // un échappement CSS : u\72l(…), \@import…
    if (preg_match('/(?<![a-z0-9_-])(-webkit-)?(image-set|image|src)\s*\(/i', $v)) return false;
    // chaque url( : « # » d'abord (après blancs et guillemet), même sans parenthèse fermante
    if (preg_match_all('/url\(\s*["\']?\s*(.?)/is', $v, $m)) foreach ($m[1] as $c) if ($c !== '#') return false;
    return true;
}
