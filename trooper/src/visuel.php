<?php
// ============================================================================
//  Trooper — les visuels des posts, composés au design system de la marque (29/11/2026, Sam : « tu devrais pouvoir
//  faire avec le design system comme dans Claude », puis « attention : n'utiliser que les typos et le reste du design
//  system — voir le Marketing et la médiathèque »).
//
//  Le design system des visuels vient de SA source, le catalogue du module Social (ds-catalogue.js du dépôt marketing,
//  servi à /marketing/social/) : palette, polices, étiquettes, logos, illustrations. Troop compose le visuel en SVG ;
//  le serveur le VÉRIFIE (polices, couleurs et images du design system seulement, rien d'actif) puis le rend en PNG
//  (rsvg-convert, avec les polices du client puis les polices libres de la plateforme : tr_visuel_fontconfig). Images
//  admises : les logos et les illustrations du design system (par leur id), les photos de la médiathèque du Marketing,
//  du catalogue du webshop et des sites de la marque.
//  Ce qui est à la maison du client (lot 2, tâche 7 : src/maison.php) : ses polices (réglage visuel.polices, fichiers
//  dans <donnees>/clients/<client>/polices), ses sites (visuel.sites) et ses modèles (visuel.modeles, fichiers
//  <nom>.svg dans <donnees>/clients/<client>/modeles). Sans eux : aucune police nommée (les familles génériques, rendues
//  avec les polices libres de la plateforme), aucun site, aucun modèle.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les polices du client (réglage visuel.polices) : [['famille', 'fichier', 'usage'?], …]. La famille est le nom à
 *  écrire dans font-family, et celui que fontconfig trouve dans le fichier. */
function tr_ds_polices(): array { return tr_maison('visuel.polices'); }
/** Les fichiers déclarés dans visuel.polices qui manquent dans ses données (tr_donnees('polices')) : sans eux, fontconfig
 *  ne trouve pas la famille et le rendu passe aux polices libres de la plateforme sans rien dire. */
function tr_ds_polices_manquantes(): array {
    return array_values(array_unique(array_filter(array_column(tr_ds_polices(), 'fichier'),
        static fn($f) => !is_file(tr_donnees('polices') . '/' . basename((string) $f)))));
}
const TR_DS_FORMATS = ['carre' => [1080, 1080], 'portrait' => [1080, 1350], 'story' => [1080, 1920], 'paysage' => [1200, 630]];
// L'affiche A4 (03/12/2026, Sam : « ça doit être le Trooper », devant une affiche de fermeture faite à la main) :
// 1240 × 1754 (A4 à 150 dpi), rendue en PDF à 210 × 297 mm et en aperçu PNG.
const TR_DS_A4 = ['a4' => [1240, 1754]];
// Les MODÈLES éprouvés (03/12/2026, Sam : « le résultat via Troop est moins bon que via le prompt », puis « Troop doit être
// meilleur ») : ceux du client, validés par son PDG, en SVG à son design system (réglage visuel.modeles, fichiers dans ses
// données). Troop part d'un modèle, l'ESSAIE (essayer_visuel : il voit son rendu), corrige, puis prépare.
/** Les modèles du client : nom → description. */
function tr_visuel_modeles(): array { return array_column(tr_maison('visuel.modeles'), 'description', 'nom'); }
const TR_DS_GENERIQUES = ['sans-serif', 'serif', 'cursive', 'inherit'];
/** Les polices libres de la PLATEFORME (lot 2, tâche 7, correctif 1) : le repli de tous les clients, après leurs propres
 *  polices, dans la configuration de chaque rendu ; les familles génériques y mènent (TR_POLICES_LIBRES_FAMILLES). Le
 *  paquet fonts-dejavu-core, installé par docker/Dockerfile et par la CI ; un autre dossier par la clé polices_libres de
 *  la configuration du serveur. Les mêmes pour tous : ce n'est pas la maison d'un client, rien ne passe de l'un à l'autre.
 *  Sans elles, un texte en famille générique sortirait en carrés vides : le rendu est refusé (tr_visuel_fontconfig). */
const TR_POLICES_LIBRES = '/usr/share/fonts/truetype/dejavu';
/** Chaque famille générique admise et la police libre qui la rend. Celle de sans-serif est aussi le dernier recours de
 *  tout rendu (tr_visuel_fontconfig) : une famille sans police (aucune font-family, une famille déclarée dont le fichier
 *  manque) y mène, jamais à une autre police du dossier des polices libres (correctif 2 : le dossier de DejaVu peut
 *  tenir d'autres familles, DejaVu Math TeX Gyre, Condensed…, que fontconfig préférait faute de règle). */
const TR_POLICES_LIBRES_FAMILLES = ['sans-serif' => 'DejaVu Sans', 'serif' => 'DejaVu Serif', 'cursive' => 'DejaVu Serif'];
/** Les anciens noms des familles génériques, admis comme par la configuration du système (/etc/fonts/fonts.conf). */
const TR_POLICES_NOMS_GENERIQUES = ['sans' => 'sans-serif', 'sans serif' => 'sans-serif'];

/** Le dossier des polices libres de la plateforme : polices_libres de la configuration, sinon TR_POLICES_LIBRES. */
function tr_polices_libres(): string {
    $d = rtrim(trim((string) (tr_config()['polices_libres'] ?? '')), '/');
    return $d !== '' ? $d : TR_POLICES_LIBRES;
}

/** Les fichiers de polices (.ttf, .otf) du dossier des polices libres ; [] s'il manque ou s'il est vide. */
function tr_polices_libres_fichiers(): array {
    $d = tr_polices_libres();
    return is_dir($d) ? array_values(array_filter(scandir($d) ?: [], fn($f) => preg_match('/\.(ttf|otf)$/i', $f) === 1 && is_file("$d/$f"))) : [];
}

/** Les familles d'un fichier de police (.ttf, .otf), lues dans sa table « name » (nameID 1, la famille, et 16, la famille
 *  typographique ; Unicode et Windows en UTF-16BE, Mac en ASCII), sans fontconfig ; [] s'il est illisible. */
function tr_police_familles(string $fichier): array {
    $h = @fopen($fichier, 'rb');
    if ($h === false) return [];
    $lire = function (int $ou, int $combien) use ($h): string {
        return $combien > 0 && fseek($h, $ou) === 0 ? (string) fread($h, $combien) : '';
    };
    $tete = $lire(0, 12);
    $nom = '';
    if (strlen($tete) === 12 && in_array(substr($tete, 0, 4), ["\x00\x01\x00\x00", 'OTTO', 'true'], true)) {
        $n = min(unpack('n', $tete, 4)[1], 256);
        $tables = $lire(12, 16 * $n);
        for ($i = 0; $i + 16 <= strlen($tables); $i += 16) {
            if (substr($tables, $i, 4) !== 'name') continue;
            ['o' => $debut, 'l' => $long] = unpack('Nc/No/Nl', $tables, $i + 4);
            $nom = $lire($debut, min($long, 1 << 20));
            break;
        }
    }
    fclose($h);
    if (strlen($nom) < 6) return [];
    ['c' => $nb, 'o' => $chaines] = unpack('nf/nc/no', $nom);
    $familles = [];
    for ($j = 0; $j < $nb && 6 + 12 * $j + 12 <= strlen($nom); $j++) {
        ['p' => $plateforme, 'i' => $id, 'l' => $l, 'o' => $o] = unpack('np/ne/nla/ni/nl/no', $nom, 6 + 12 * $j);
        if (!in_array($id, [1, 16], true)) continue;
        $v = substr($nom, $chaines + $o, $l);
        $v = in_array($plateforme, [0, 3], true) ? (string) mb_convert_encoding($v, 'UTF-8', 'UTF-16BE') : $v;
        if (trim($v) !== '') $familles[] = trim($v);
    }
    return array_values(array_unique($familles));
}

/** Les familles que le rendu exige du dossier des polices libres (L2-R31) : chacune de TR_POLICES_LIBRES_FAMILLES et le
 *  dernier recours (celle de sans-serif), et celles d'entre elles qu'aucun fichier du dossier ne porte (casse et
 *  espaces ignorés) ; toutes quand le dossier manque ou est vide. Lu une fois par processus et par état du dossier.
 *  $fichiers : la liste que l'appelant vient de lire (tr_polices_libres_fichiers), pour ne pas relire le dossier. */
function tr_polices_libres_absentes(?array $fichiers = null): array {
    static $vu = [];
    $exigees = array_values(array_unique([...array_values(TR_POLICES_LIBRES_FAMILLES), TR_POLICES_LIBRES_FAMILLES['sans-serif']]));
    $d = tr_polices_libres();
    $fichiers ??= tr_polices_libres_fichiers();
    $etat = $d . '|' . implode('|', array_map(fn($f) => $f . ':' . (int) @filesize("$d/$f") . ':' . (int) @filemtime("$d/$f"), $fichiers));
    if (!isset($vu[$etat])) {
        $norme = fn(string $f): string => strtolower(str_replace(' ', '', $f));
        $la = [];
        foreach ($fichiers as $f) foreach (tr_police_familles("$d/$f") as $fam) $la[$norme($fam)] = true;
        $vu[$etat] = array_values(array_filter($exigees, fn($f) => !isset($la[$norme($f)])));
    }
    return $vu[$etat];
}

/** L'adresse du module Social public (le catalogue du design system, ses images) : le réglage ds_url de la connexion
 *  « social », sinon son adresse sans api/v1/social. '' sans connexion au Social. */
function tr_ds_base(): string {
    $c = tr_connexion('social');
    if ($c === null) return '';
    $b = (string) ($c['ds_url'] ?? '') ?: (string) preg_replace('#api/v1/social/?$#', '', $c['url']);
    return rtrim($b, '/') . '/';
}

/** Le design system des visuels, lu dans ds-catalogue.js (gardé une heure). */
function tr_ds(bool $frais = false): array {
    static $parClient = [];   // le design system vient de la connexion Social DU CLIENT (lot 2) : gardé par client
    $k = tr_client();
    if (isset($parClient[$k]) && !$frais) return $parClient[$k];
    $c = json_decode((string) tr_reglage('ds.cache', ''), true);
    if (!$frais && is_array($c) && (int) ($c['quand'] ?? 0) > time() - 3600) return $parClient[$k] = $c['ds'];
    if (tr_ds_base() === '') {
        if (is_array($c)) return $parClient[$k] = $c['ds'];   // l'ancien, plutôt que rien
        throw new RuntimeException('design system illisible : ' . tr_sans_connexion('social'));
    }
    [$code, $js] = tr_get(tr_ds_base() . 'ds-catalogue.js');
    if ($code !== 200 || !str_contains($js, 'DS_ILLUS')) {
        if (is_array($c)) return $parClient[$k] = $c['ds'];   // l'ancien, plutôt que rien
        throw new RuntimeException('design system illisible (ds-catalogue.js : HTTP ' . $code . ')');
    }
    $bloc = function (string $nom) use ($js): string {
        return preg_match('/window\.' . $nom . '\s*=\s*(\[.*?\n\]|\{.*?\});/s', $js, $m) ? $m[1] : '';
    };
    $illus = [];
    preg_match_all("/\[\s*'(ds-[\w-]+)',\s*'([^']+)',\s*'((?:[^'\\\\]|\\\\.)*)',\s*'([^']*)',\s*'([^']*)'/u", $bloc('DS_ILLUS'), $mm, PREG_SET_ORDER);
    foreach ($mm as $m) $illus[$m[1]] = ['src' => $m[2], 'nom' => stripslashes($m[3]), 'cat' => $m[4], 'sous' => $m[5]];
    $palette = [];
    foreach (['DS_FONDS', 'DS_TRAITS'] as $t) {
        preg_match_all("/id:\s*'([\w-]+)',\s*nom:\s*'((?:[^'\\\\]|\\\\.)*)',\s*hex:\s*'(#[0-9A-Fa-f]{6})'(?:,\s*ton:\s*'(\w+)')?/u", $bloc($t), $mm, PREG_SET_ORDER);
        foreach ($mm as $m) $palette[strtoupper($m[3])] ??= ['id' => $m[1], 'nom' => stripslashes($m[2]), 'ton' => $m[4] ?? ''];
    }
    $logos = [];
    preg_match_all("/id:\s*'(\w+)',\s*nom:\s*'([^']+)',\s*src:\s*'([^']+)'/u", $bloc('DS_LOGOS'), $mm, PREG_SET_ORDER);
    foreach ($mm as $m) $logos['logo-' . $m[1]] = ['nom' => $m[2], 'src' => $m[3]];
    $etiquettes = [];
    preg_match_all("/\{\s*id:\s*'(ds-[\w-]+)',\s*nom:\s*'([^']+)',([^}]*)\}/u", $bloc('DS_ETIQUETTES'), $mm, PREG_SET_ORDER);
    foreach ($mm as $m) $etiquettes[$m[1]] = $m[2] . ' :' . preg_replace('/\s+/', ' ', $m[3]);
    if (!$illus || !$palette) throw new RuntimeException('design system illisible (ds-catalogue.js sans illustrations ni palette)');
    $ds = ['illus' => $illus, 'palette' => $palette, 'logos' => $logos, 'etiquettes' => $etiquettes];
    tr_reglage_ecrire('ds.cache', json_encode(['quand' => time(), 'ds' => $ds], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $parClient[$k] = $ds;
}

/** Le design system dit à Troop (l'outil design_system_visuels). */
function tr_ds_texte(): string {
    $ds = tr_ds();
    $l = ["# Le design system des visuels de la marque (source : ds-catalogue.js du module Social). RIEN d'autre n'est admis : le serveur refuse le reste.",
        "Écris un SVG complet, viewBox \"0 0 L H\" (formats : carré 1080×1080, portrait 1080×1350 — le mieux pour Facebook —, story 1080×1920, paysage 1200×630). Rendu en PNG ×2.",
        "## Couleurs (seulement ces codes, en fill/stroke/stop-color ; opacité permise ; none, transparent)"];
    foreach ($ds['palette'] as $hex => $c) $l[] = "- $hex {$c['nom']}" . ($c['ton'] ? " (fond {$c['ton']})" : '');
    $polices = tr_ds_polices();
    if (!$polices) $l[] = "## Polices : aucune police réglée pour ce client (réglage visuel.polices). Seules les familles génériques passent (" . implode(', ', TR_DS_GENERIQUES) . "), rendues avec les polices libres de la plateforme (" . implode(', ', array_unique(TR_POLICES_LIBRES_FAMILLES)) . ") ; dis au PDG que ses polices manquent.";
    else {
        $l[] = "## Polices (font-family exactement ainsi ; aucune autre)";
        foreach ($polices as $p) $l[] = "- \"{$p['famille']}\"" . (($p['usage'] ?? '') !== '' ? " : {$p['usage']}" : '');
        if ($manquent = tr_ds_polices_manquantes())
            $l[] = "Fichier(s) de police qui manque(nt) dans les données du client : " . implode(', ', $manquent) . " ; leur famille est rendue avec les polices libres de la plateforme : dis au PDG de les déposer.";
    }
    $l[] = "## Étiquettes du design system (forme, police, couleur du texte, fond, taille en px, rotation en °, position x/y en % du visuel)";
    foreach ($ds['etiquettes'] as $e) $l[] = "- $e";
    $l[] = "## Logo OFFICIEL (toujours, petit, en bas ou en haut, jamais déformé ; ratio 708×121) : <image href=\"logo-fonce\"/> sur fond clair, <image href=\"logo-clair\"/> sur fond foncé. Sur la Page d'un magasin qui a son propre logo (Marketing → catalogue → boutique), le serveur met le logo du franchisé à sa place, dans la même case : laisse-lui une case assez haute (ratio inconnu, il est centré sans déformation).";
    $l[] = "## Illustrations du design system : <image href=\"ds-…\"/> par leur id (PNG, souvent détourées)";
    $par = [];
    foreach ($ds['illus'] as $id => $i) $par[$i['cat']][] = "$id ({$i['nom']})";
    foreach ($par as $cat => $ids) $l[] = "- $cat : " . implode(', ', $ids);
    $l[] = "Les illustrations au trait sont foncées : pose-les sur un fond clair (Crème, Beige, Blanc, Abricot) ; sur un fond foncé, une photo ou rien.";
    $sites = tr_maison('visuel.sites');
    $l[] = "## Photos : celles de la médiathèque du Marketing (marketing_module_lire /media-assets : leur url) ou du catalogue du webshop (photos produits en https, *.r2.dev)"
        . ($sites ? ', et celles des sites de la marque (' . implode(', ', $sites) . ')' : '') . ", par leur adresse dans <image href=\"https://…\"/>.";
    $modeles = tr_visuel_modeles();
    $l[] = $modeles ? "## Modèles éprouvés (PARS D'UN MODÈLE, jamais d'une page blanche : modele_visuel) : " . implode(' ; ', array_map(fn($k, $v) => "$k : $v", array_keys($modeles), $modeles))
        : "## Modèles éprouvés : aucun modèle réglé pour ce client (réglage visuel.modeles) ; compose avec le design system seul.";
    $l[] = "## Méthode (comme un directeur artistique) : 1. le modèle qui va ; 2. ses textes changés (courts : raccourcis plutôt que de rapetisser) ; 3. essayer_visuel : REGARDE le rendu — textes qui débordent du cadre ou se chevauchent, vide mal placé, hiérarchie (une chose en grand), photo à fond gris non détourée, langue de la Page ; 4. corrige et réessaie (3 essais au plus) ; 5. alors seulement preparer_post_facebook / preparer_affiche.";
    $media = in_array('mediatheque_erp', tr_outils_connexion_ouverts(), true);   // la Médiathèque de l'ERP : avec TF Buddy (lot 4)
    $l[] = "## Photos à fond uni (webshop" . ($media ? ', Médiathèque' : '') . ", dessins du site) : ajoute #detourer à la fin de l'adresse (<image href=\"https://…webp#detourer\"/>" . ($media ? ', erp-media:12#detourer' : '') . ") : leur fond disparaît. Les photos des produits : landing_lire r=all → catalog → products[].image (avec prix, hook_fr, hook_nl) ; la façade d'un magasin : shops[].illus (sur le site Landing), son adresse et son téléphone : shops[].";
    $l[] = "## Règles : un seul message ; un titre court et grand ; 3 blocs de texte au plus ; marges de 64 px ; contraste fort (texte clair sur fond foncé et l'inverse) ; pas d'emoji dans le visuel ; le texte en néerlandais ET en français seulement si la Page est bilingue.";
    return implode("\n", $l);
}

/** Les hôtes dont une photo peut venir : ceux des connexions Marketing (médiathèque), Landing et Social (son design
 *  system compris), les sites de la marque (réglage visuel.sites), le catalogue du webshop (R2), et le réglage visuel.hotes. */
function tr_visuel_hote_admis(string $hote): bool {
    $hote = strtolower($hote);
    if ($hote === '') return false;
    if (preg_match('/^[a-z0-9-]+\.r2\.dev$/', $hote)) return true;
    $admis = tr_maison('visuel.sites');
    foreach (['marketing', 'landing', 'social'] as $t) {
        $c = tr_connexion($t);
        foreach ([$c['url'] ?? '', $c['ds_url'] ?? ''] as $u) if ($u !== '') $admis[] = strtolower((string) parse_url($u, PHP_URL_HOST));
    }
    foreach (preg_split('/[\s,]+/', (string) tr_reglage('visuel.hotes', '')) ?: [] as $h) if ($h !== '') $admis[] = strtolower($h);
    return in_array($hote, $admis, true);
}

/** Une image admise → data URI (PNG ou JPEG ; un WebP devient PNG). */
function tr_visuel_image(string $href, array $ds, ?string $logoFranchise = null): string {
    // « …#detourer » : le fond uni du dessin (celui de ses coins) devient transparent — une façade du site posée sur le fond
    // du visuel sans rectangle autour (03/12/2026, une annonce de fermeture).
    $detourer = str_ends_with($href, '#detourer');
    if ($detourer) $href = substr($href, 0, -strlen('#detourer'));
    if (isset($ds['logos'][$href]) && $logoFranchise !== null) $url = $logoFranchise;   // la Page d'un magasin qui a son logo
    elseif (isset($ds['logos'][$href])) $url = tr_ds_base() . $ds['logos'][$href]['src'];
    elseif (isset($ds['illus'][$href])) $url = tr_ds_base() . $ds['illus'][$href]['src'];
    elseif (preg_match('/^erp-media:([A-Za-z0-9_-]{1,64})$/', $href, $m)) {
        // la Médiathèque de l'ERP (lien signé) : avec la connexion TF Buddy seulement (lot 4, TR_OUTILS_CONNEXION)
        if (!in_array('mediatheque_erp', tr_outils_connexion_ouverts(), true)) throw new InvalidArgumentException("image refusée ($href) : la Médiathèque de l'ERP n'est pas encore branchée (elle viendra avec le protocole TF Buddy)");
        $url = tr_mediatheque_url($m[1]);
    }
    elseif (preg_match('#^https?://#i', $href)) {
        // une adresse écrite par Claude : permise d'abord (https://, sans identifiants ; http:// vers un hôte admis, non),
        // puis d'un hôte admis
        if (!tr_url_permise($href)) throw new InvalidArgumentException("image refusée ($href) : https:// seulement, sans identifiants");
        if (!tr_visuel_hote_admis((string) parse_url($href, PHP_URL_HOST))) {
            $sites = tr_maison('visuel.sites');
            throw new InvalidArgumentException("image refusée ($href) : seulement les logos et illustrations du design system, la médiathèque du Marketing, les photos du catalogue et celles des sites de la marque" . ($sites ? ' (' . implode(', ', $sites) . ')' : ''));
        }
        $url = $href;
    } else throw new InvalidArgumentException("image inconnue : « $href » (un id d'illustration ds-…, logo-fonce, logo-clair, "
        . (in_array('mediatheque_erp', tr_outils_connexion_ouverts(), true) ? "erp-media:<id> de la Médiathèque de l'ERP, " : '') . "ou une photo de la médiathèque)");
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXFILESIZE => 12 * 1024 * 1024,
        CURLOPT_HTTPHEADER => ['Accept: image/*', 'User-Agent: trooper']]);
    $b = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    if ($b === false || $code !== 200 || $b === '') throw new InvalidArgumentException("image illisible : $href (HTTP $code)");
    $info = @getimagesizefromstring((string) $b);
    $mime = (string) ($info['mime'] ?? '');
    if ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
        $im = @imagecreatefromstring((string) $b);
        if ($im) { ob_start(); imagepng($im); $b = (string) ob_get_clean(); $mime = 'image/png'; }
    }
    if (!in_array($mime, ['image/png', 'image/jpeg'], true)) throw new InvalidArgumentException("image refusée : $href n'est ni PNG ni JPEG");
    if ($detourer && ($im = @imagecreatefromstring((string) $b))) { $b = tr_visuel_detourer($im); $mime = 'image/png'; }
    return 'data:' . $mime . ';base64,' . base64_encode((string) $b);
}

/** Le fond uni d'un dessin (la couleur médiane de ses quatre coins) rendu transparent, en fondu sur les bords du trait. PNG. */
function tr_visuel_detourer(GdImage $im): string {
    $w = imagesx($im); $h = imagesy($im);
    if ($w > 1600) { $im = imagescale($im, 1600); $w = imagesx($im); $h = imagesy($im); }
    $c = [];
    foreach ([[2, 2], [$w - 3, 2], [2, $h - 3], [$w - 3, $h - 3]] as [$x, $y]) $c[] = imagecolorat($im, $x, $y);
    $rgb = fn(int $v) => [($v >> 16) & 255, ($v >> 8) & 255, $v & 255];
    $cs = array_map($rgb, $c);
    $fond = [];
    for ($k = 0; $k < 3; $k++) { $v = array_column($cs, $k); sort($v); $fond[$k] = ($v[1] + $v[2]) / 2; }
    $out = imagecreatetruecolor($w, $h);
    imagealphablending($out, false); imagesavealpha($out, true);
    for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) {
        [$r, $g, $bl] = $rgb(imagecolorat($im, $x, $y));
        $d = max(abs($r - $fond[0]), abs($g - $fond[1]), abs($bl - $fond[2]));
        $a = $d <= 10 ? 127 : ($d >= 42 ? 0 : (int) round(127 * (42 - $d) / 32));
        imagesetpixel($out, $x, $y, ($a << 24) | ($r << 16) | ($g << 8) | $bl);
    }
    ob_start(); imagepng($out, null, 6); return (string) ob_get_clean();
}

/** Les familles d'une déclaration font-family. */
function tr_visuel_familles(string $v): array {
    return array_values(array_filter(array_map(fn($f) => trim(trim($f), "\"' "), explode(',', $v)), fn($f) => $f !== ''));
}

/**
 * Vérifie le SVG contre le design system et le prépare au rendu (images en data:). Rend le SVG prêt ; lève
 * InvalidArgumentException avec la liste de ce qui n'est pas admis (Troop corrige et recommence).
 */
function tr_visuel_verifier(string $svg, ?string $logoFranchise = null, array $formats = TR_DS_FORMATS, ?array $dimensions = null): array {
    if (strlen($svg) > 400_000) throw new InvalidArgumentException('visuel trop lourd (400 Ko de SVG au plus)');
    if (preg_match('/<!DOCTYPE|<!ENTITY|<\?xml-stylesheet/i', $svg)) throw new InvalidArgumentException('visuel refusé : DOCTYPE, entités et feuilles externes interdits');
    $ds = tr_ds();
    $doc = new DOMDocument();
    $prec = libxml_use_internal_errors(true);
    $ok = $doc->loadXML($svg, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors(); libxml_use_internal_errors($prec);
    $racine = $ok ? $doc->documentElement : null;
    if (!$racine || $racine->localName !== 'svg') throw new InvalidArgumentException('visuel illisible : un document SVG complet est attendu');
    $vb = preg_split('/[\s,]+/', trim($racine->getAttribute('viewBox')));
    $taille = count($vb) === 4 ? [(int) $vb[2], (int) $vb[3]] : [0, 0];
    if (!in_array($taille, array_values($formats), true)) throw new InvalidArgumentException('format refusé : viewBox ' . implode(' ou ', array_map(fn($f) => '"0 0 ' . $f[0] . ' ' . $f[1] . '"', array_values($formats))));
    $racine->setAttribute('width', (string) ($dimensions[0] ?? $taille[0])); $racine->setAttribute('height', (string) ($dimensions[1] ?? $taille[1]));
    $polices = array_map('strtolower', array_merge(array_column(tr_ds_polices(), 'famille'), TR_DS_GENERIQUES));
    $palette = array_keys($ds['palette']);
    $fautes = [];
    $couleur = function (string $v, string $ou) use ($palette, &$fautes): void {
        $v = trim($v);
        if ($v === '' || preg_match('/^(none|transparent|currentcolor|inherit|url\(#[\w-]+\))$/i', $v)) return;
        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $v, $m)) {
            $h = strtoupper(strlen($m[1]) === 3 ? '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2] : $v);
            if (in_array($h, $palette, true)) return;
        }
        $fautes[] = "couleur hors design system : $v ($ou)";
    };
    $style = function (string $css, string $ou) use ($couleur, $polices, &$fautes): void {
        if (preg_match('/@import|url\(\s*[\'"]?(?!#)/i', $css)) $fautes[] = "style refusé ($ou) : ni @import ni url() externe";
        preg_match_all('/(?<![\w-])(fill|stroke|stop-color|flood-color|lighting-color|color|background(?:-color)?)\s*:\s*([^;}"]+)/i', $css, $mm, PREG_SET_ORDER);
        foreach ($mm as $m) $couleur($m[2], $ou);
        preg_match_all('/font-family\s*:\s*([^;}]+)/i', $css, $mm);
        foreach ($mm[1] as $v) foreach (tr_visuel_familles($v) as $f) if (!in_array(strtolower($f), $polices, true)) $fautes[] = "police hors design system : $f";
        if (preg_match('/font\s*:/i', $css)) $fautes[] = "raccourci « font: » refusé ($ou) : font-family et font-size à part";
    };
    $interdits = ['script', 'foreignobject', 'iframe', 'object', 'embed', 'audio', 'video', 'animate', 'animatemotion', 'animatetransform', 'set', 'a', 'feimage'];
    $xlink = 'http://www.w3.org/1999/xlink';
    foreach (iterator_to_array($doc->getElementsByTagName('*')) as $el) {
        $nom = strtolower($el->localName);
        if (in_array($nom, $interdits, true)) { $fautes[] = "élément refusé : <$el->localName>"; continue; }
        if ($nom === 'style') { $style($el->textContent, '<style>'); continue; }
        foreach (iterator_to_array($el->attributes) as $a) {
            $an = strtolower($a->localName);
            if (str_starts_with($an, 'on')) { $fautes[] = "attribut refusé : $a->nodeName"; continue; }
            if (in_array($an, ['fill', 'stroke', 'stop-color', 'flood-color', 'lighting-color', 'color'], true)) $couleur($a->value, "<$el->localName $an>");
            elseif ($an === 'style') $style($a->value, "<$el->localName style>");
            elseif ($an === 'font-family') { foreach (tr_visuel_familles($a->value) as $f) if (!in_array(strtolower($f), $polices, true)) $fautes[] = "police hors design system : $f"; }
            elseif ($an === 'href' && $nom !== 'image' && !str_starts_with(trim($a->value), '#')) $fautes[] = "lien refusé sur <$el->localName> : $a->value";
        }
        if ($nom === 'image') {
            $href = trim($el->getAttribute('href') ?: $el->getAttributeNS($xlink, 'href'));
            try { $data = tr_visuel_image($href, $ds, $logoFranchise); } catch (InvalidArgumentException $e) { $fautes[] = $e->getMessage(); continue; }
            $el->removeAttributeNS($xlink, 'href');
            $el->setAttribute('href', $data);
        }
    }
    if ($fautes) throw new InvalidArgumentException("visuel refusé — n'utilise que le design system :\n- " . implode("\n- ", array_slice(array_unique($fautes), 0, 12)));
    return [$doc->saveXML($racine), $taille];
}

/**
 * Rend le visuel : PNG ×2 (un post), ou PDF (l'affiche, aux dimensions données : '210mm', '297mm'), ou PNG ×$zoom ;
 * rsvg-convert et les polices du client. Rend [octets, largeur, hauteur] (en pixels du rendu ; ceux du viewBox en PDF).
 */
function tr_visuel_rendre(string $svg, ?string $logoFranchise = null, array $formats = TR_DS_FORMATS, string $sortie = 'png', ?array $dimensions = null, float $zoom = 2.0): array {
    [$pret, [$l, $h]] = tr_visuel_verifier($svg, $logoFranchise, $formats, $sortie === 'pdf' ? $dimensions : null);
    $outil = trim((string) shell_exec('command -v rsvg-convert 2>/dev/null'));
    if ($outil === '') throw new RuntimeException('rendu des visuels indisponible : rsvg-convert absent du serveur (paquet librsvg2-bin)');
    $polices = tr_visuel_fontconfig();   // celle du client : ses polices, puis les polices libres de la plateforme
    $tmp = sys_get_temp_dir() . '/troop-visuel-' . bin2hex(random_bytes(6));
    @mkdir($tmp, 0700, true);
    file_put_contents("$tmp/visuel.svg", $pret);
    $env = ['FONTCONFIG_FILE' => $polices, 'PATH' => '/usr/local/bin:/usr/bin:/bin', 'HOME' => $tmp];
    $pdf = $sortie === 'pdf';
    $cmd = $pdf ? ['timeout', '60', $outil, '--format=pdf', '--output', "$tmp/visuel.out", "$tmp/visuel.svg"]
        : ['timeout', '60', $outil, '--zoom=' . rtrim(rtrim(sprintf('%.3F', $zoom), '0'), '.'), '--format=png', '--output', "$tmp/visuel.out", "$tmp/visuel.svg"];
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $env);
    $err = $p ? stream_get_contents($pipes[2]) : 'proc_open';
    if ($p) { fclose($pipes[1]); fclose($pipes[2]); $code = proc_close($p); } else $code = 1;
    $out = is_file("$tmp/visuel.out") ? (string) file_get_contents("$tmp/visuel.out") : '';
    exec('rm -rf ' . escapeshellarg($tmp));
    if ($code !== 0 || $out === '') throw new RuntimeException('rendu du visuel raté : ' . mb_substr(trim((string) $err), 0, 300));
    return $pdf ? [$out, $l, $h] : [$out, (int) round($l * $zoom), (int) round($h * $zoom)];
}

/**
 * La configuration de fontconfig des rendus du client courant (lot 2, tâches 6 et 7) : <donnees>/clients/<client>/rendu/
 * fonts.conf. Elle voit les polices de ce client (<donnees>/clients/<client>/polices, celles de son réglage
 * visuel.polices), puis les polices libres de la plateforme (tr_polices_libres, les mêmes pour tous), où mènent les
 * familles génériques et, en dernier recours, toute famille sans police ; ni les autres polices du système, ni celles
 * d'un autre client. Sans polices libres, ou sans l'une des familles qu'elles doivent porter
 * (tr_polices_libres_absentes), le rendu est refusé (un texte générique sortirait en carrés vides). Son cache est à elle (rendu/cache). Réécrite seulement quand
 * elle change, et d'un coup (un rendu en cours ne lit jamais un fichier à moitié écrit). Rend son chemin.
 */
function tr_visuel_fontconfig(): string {
    // un dossier sans police, ou dont les fichiers ne portent pas chaque famille exigée (L2-R31 : la famille générique,
    // ou le dernier recours, serait rendue par une autre police, ou en carrés vides)
    $fichiers = tr_polices_libres_fichiers();   // lu une fois : la vérification et le message
    $absentes = tr_polices_libres_absentes($fichiers);
    if ($absentes)
        throw new RuntimeException('rendu des visuels indisponible : les polices libres de la plateforme manquent sur le serveur ('
            . ($fichiers ? (count($absentes) > 1 ? 'introuvables' : 'introuvable') . ' : ' . implode(', ', $absentes) . ' ; ' : '')
            . 'paquet fonts-dejavu-core)');
    $rendu = tr_donnees('rendu');
    $dirs = [tr_donnees('polices'), tr_polices_libres()];
    $x = fn(string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    // Les règles, dans cet ordre : les anciens noms deviennent la famille générique ; chaque famille générique mène à sa
    // police libre ; en dernier recours (une famille sans police), DejaVu Sans, en liaison forte : ni une autre police du
    // dossier des polices libres, ni le choix de fontconfig parmi elles.
    $regles = '';
    foreach (TR_POLICES_NOMS_GENERIQUES as $ancien => $generique)
        $regles .= '<match target="pattern"><test qual="any" name="family"><string>' . $x($ancien) . '</string></test>'
            . '<edit name="family" mode="assign" binding="same"><string>' . $x($generique) . '</string></edit></match>';
    foreach (TR_POLICES_LIBRES_FAMILLES as $generique => $famille)
        $regles .= '<alias binding="same"><family>' . $x($generique) . '</family><prefer><family>' . $x($famille) . '</family></prefer></alias>';
    $regles .= '<match target="pattern"><edit name="family" mode="append_last" binding="strong"><string>'
        . $x(TR_POLICES_LIBRES_FAMILLES['sans-serif']) . '</string></edit></match>';
    $xml = "<?xml version=\"1.0\"?>\n<fontconfig>" . implode('', array_map(fn($d) => '<dir>' . $x($d) . '</dir>', $dirs))
        . '<cachedir>' . $x("$rendu/cache") . "</cachedir>$regles<config></config></fontconfig>\n";
    $f = "$rendu/fonts.conf";
    if (@file_get_contents($f) !== $xml) {
        $t = "$f." . bin2hex(random_bytes(4));
        if (@file_put_contents($t, $xml) === false || !@rename($t, $f)) {
            @unlink($t);
            throw new RuntimeException('rendu des visuels indisponible : la configuration des polices n\'a pas pu être écrite (dossier des données)');
        }
    }
    return $f;
}

/**
 * L'AFFICHE A4 (03/12/2026, Sam : « ça doit être le Trooper », devant une annonce de fermeture faite à la main :
 * affiche A4 en PDF, visuel Facebook 4:5, post programmé sur la Page du magasin, en néerlandais). Troop la compose en SVG
 * au design system (viewBox 0 0 1240 1754), le serveur la vérifie comme un visuel, la rend en PDF A4 (210 × 297 mm) et en
 * aperçu PNG, et la range dans les données de son client (donnees/clients/<client>/affiches/). Rien n'est envoyé ni
 * imprimé : le PDG la voit à l'écran et la télécharge (api/affiche.php). Une action `affiche` (faite) la rattache à la
 * question. Rend [texte pour Claude, erreur ?].
 */
function tr_affiche_preparer(array $in, array $ctx): array {
    $svg = trim((string) ($in['visuel'] ?? ''));
    $titre = trim((string) ($in['titre'] ?? '')) ?: 'Affiche';
    if ($svg === '') return ['visuel vide : l\'affiche en SVG complet, viewBox "0 0 1240 1754"', true];
    try {
        [$pdf] = tr_visuel_rendre($svg, null, TR_DS_A4, 'pdf', ['210mm', '297mm']);
        [$png, $l, $h] = tr_visuel_rendre($svg, null, TR_DS_A4, 'png', null, 1.0);
    } catch (InvalidArgumentException $e) { return [$e->getMessage(), true]; }
    catch (Throwable $e) { return ['affiche : ' . tr_sans_secret($e->getMessage()), true]; }
    $nom = 'affiches/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4));
    tr_donnees('affiches');
    if (file_put_contents(tr_donnees() . "/$nom.pdf", $pdf) === false || file_put_contents(tr_donnees() . "/$nom.png", $png) === false)
        return ['affiche non enregistrée (dossier des données)', true];
    $id = tr_inserer('ai_tro_actions', ['question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'affiche',
        'titre' => mb_substr($titre, 0, 255), 'params' => json_encode(['fichier' => $nom, 'titre' => $titre, 'format' => 'A4', 'png' => [$l, $h],
            'ko' => intdiv(strlen($pdf), 1024)], JSON_UNESCAPED_UNICODE),
        'statut' => 'fait', 'resultat' => 'Affiche A4 prête (PDF)', 'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    return ["Affiche #$id prête : A4 (210 × 297 mm) en PDF, " . intdiv(strlen($pdf), 1024) . " Ko, et son aperçu. Le PDG la voit sous ta réponse et la télécharge ; rien n'est envoyé ni imprimé.", false];
}

/** Un modèle éprouvé du client (son SVG, pris dans ses données), ou la liste de ses modèles. Seul un nom de la liste
 *  (réglage visuel.modeles : a-z, 0-9, tirets) mène à un fichier. */
function tr_visuel_modele(string $nom): array {
    $modeles = tr_visuel_modeles();
    if (!$modeles) return ['aucun modèle réglé pour ce client (réglage visuel.modeles) : compose avec le design system seul (design_system_visuels)', $nom !== ''];
    if (!isset($modeles[$nom])) return ['Modèles : ' . implode(' ; ', array_map(fn($k, $v) => "$k ($v)", array_keys($modeles), $modeles)), $nom !== ''];
    $svg = (string) @file_get_contents(tr_donnees('modeles') . "/$nom.svg");
    if ($svg === '') return ["modèle $nom absent des données du client", true];
    return ["Le modèle $nom ({$modeles[$nom]}) : copie-le, change ses textes et ses images, puis essayer_visuel :\n$svg", false];
}

/**
 * L'essai d'un visuel : vérifié et rendu comme pour de vrai, RIEN n'est créé ; Troop reçoit l'IMAGE du rendu (JPEG réduit)
 * pour la regarder et la corriger avant de la montrer au PDG. Rend [blocs (texte + image), erreur ?].
 */
function tr_visuel_essayer(array $in): array {
    $svg = trim((string) ($in['visuel'] ?? ''));
    if ($svg === '') return ['visuel vide', true];
    $a4 = (string) ($in['format'] ?? '') === 'affiche';
    try { [$png, $l, $h] = tr_visuel_rendre($svg, null, $a4 ? TR_DS_A4 : TR_DS_FORMATS, 'png', null, $a4 ? 0.45 : 0.5); }
    catch (InvalidArgumentException $e) { return [$e->getMessage(), true]; }
    catch (Throwable $e) { return ['essai : ' . tr_sans_secret($e->getMessage()), true]; }
    $im = @imagecreatefromstring($png);
    $jpg = '';
    if ($im) { $fond = imagecreatetruecolor($l, $h); imagefill($fond, 0, 0, imagecolorallocate($fond, 255, 255, 255)); imagecopy($fond, $im, 0, 0, 0, 0, $l, $h);
        ob_start(); imagejpeg($fond, null, 84); $jpg = (string) ob_get_clean(); }
    $txt = "Voici le rendu (" . ($a4 ? 'affiche A4' : 'post') . ", réduit). Regarde-le comme le PDG le verra : textes coupés ou qui débordent, chevauchements, vide mal placé, "
        . "hiérarchie, photo à fond gris (#detourer), contraste, langue. Si quelque chose cloche, corrige et réessaie ; sinon prépare-le tel quel.";
    return [[['type' => 'text', 'text' => $txt], ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $jpg !== '' ? 'image/jpeg' : 'image/png',
        'data' => base64_encode($jpg !== '' ? $jpg : $png)]]], false];
}

/** L'essai du déploiement : le design system lu, les polices du client trouvées (un fichier déclaré qui manque est
 *  nommé), un visuel rendu, ses modèles rendus.
 *  Sans les polices libres de la plateforme, ou sans l'une de leurs familles, il ne rend rien et le dit
 *  (RuntimeException de tr_visuel_fontconfig). */
function tr_visuel_essai(): string {
    $fichiers = tr_polices_libres_fichiers();   // lu une fois : le compte de l'essai et la vérification
    $libres = count($fichiers);
    if (tr_polices_libres_absentes($fichiers)) tr_visuel_fontconfig();   // lève : les polices libres (ou l'une de leurs familles) manquent ; un dossier vide les a toutes absentes
    $ds = tr_ds(true);
    $x = fn(string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $polices = array_column(tr_ds_polices(), 'famille');
    $titre = $polices[0] ?? 'sans-serif'; $texte = $polices[1] ?? $titre;
    // un fond foncé et un texte clair de SA palette (le ton que donne le catalogue), sinon ses deux premières couleurs
    $tons = array_column($ds['palette'], 'ton');
    $hex = array_keys($ds['palette']);
    $i = array_search('fonce', $tons, true); $j = array_search('clair', $tons, true);
    $fond = $hex[$i === false ? 0 : $i]; $clair = $hex[$j === false ? (count($hex) > 1 ? 1 : 0) : $j];
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350"><rect width="1080" height="1350" fill="' . $fond . '"/>'
        . '<text x="540" y="600" text-anchor="middle" font-family="' . $x($titre) . '" font-size="120" fill="' . $clair . '">ESSAI</text>'
        . '<text x="540" y="700" text-anchor="middle" font-family="' . $x($texte) . '" font-size="40" fill="' . $clair . '">Troop</text>'
        . (isset($ds['logos']['logo-clair']) ? '<image href="logo-clair" x="390" y="1210" width="300" height="51"/>' : '') . '</svg>';
    $t = microtime(true);
    [$png, $l, $h] = tr_visuel_rendre($svg);
    $modeles = [];
    foreach (array_keys(tr_visuel_modeles()) as $nom) {   // les modèles éprouvés, rendus pour de vrai (leurs images comprises)
        try { tr_visuel_rendre((string) @file_get_contents(tr_donnees('modeles') . "/$nom.svg"), null, array_merge(TR_DS_FORMATS, TR_DS_A4), 'png', null, 0.25); $modeles[] = "$nom ✓"; }
        catch (Throwable $e) { $modeles[] = "$nom ✗ " . mb_substr(tr_sans_secret($e->getMessage()), 0, 160); }
    }
    $manquent = tr_ds_polices_manquantes();
    return sprintf('visuels : design system lu (%d illustrations, %d couleurs, %d logos), %s, %d police(s) libre(s) de la plateforme, rendu %d×%d en %.1f s (%d Ko) ; modèles : %s',
        count($ds['illus']), count($ds['palette']), count($ds['logos']), $polices ? count($polices) . ' police(s) du client'
        . ($manquent ? ' (fichier absent de ses données : ' . implode(', ', $manquent) . ')' : '') : 'aucune police réglée', $libres, $l, $h,
        microtime(true) - $t, intdiv(strlen($png), 1024), $modeles ? implode(', ', $modeles) : 'aucun');
}

/**
 * Le logo du franchisé (29/11/2026, Sam : « le logo de la marque doit être l'officiel, et en fallback s'il n'y a pas
 * le logo du franchisé ») : celui que le Marketing garde pour la boutique (catalogue → boutique → logo, une image de
 * la médiathèque ; GET /catalogue-charter/checks, `logoUrl`), relu une fois par jour. Null : pas de logo à elle, le
 * visuel garde le logo officiel de la marque (DS_LOGOS).
 */
function tr_logo_franchise(string $shopId): ?string {
    $c = json_decode((string) tr_reglage('logos.franchise', ''), true);
    if (!is_array($c) || (int) ($c['quand'] ?? 0) < time() - 86400) {
        if (!tr_a_connexion('marketing')) return is_array($c) ? ($c['logos'][$shopId] ?? null) : null;   // le logo de la marque
        [$code, $rep] = tr_service('marketing', 'GET', '/catalogue-charter/checks', [], null, 30);
        $d = json_decode($rep, true);
        $shops = (array) ($d['data']['shops'] ?? $d['shops'] ?? []);
        if ($code !== 200 || !$shops) return is_array($c) ? ($c['logos'][$shopId] ?? null) : null;
        $logos = [];
        foreach ($shops as $s) {
            $url = trim((string) ($s['logoUrl'] ?? ''));
            if ($url === '') continue;
            foreach (array_filter([(string) ($s['erpShopId'] ?? ''), (string) ($s['id'] ?? '')]) as $k) $logos[$k] = $url;
            $logos['nom:' . mb_strtolower(trim((string) ($s['name'] ?? '')))] = $url;
        }
        $c = ['quand' => time(), 'logos' => $logos];
        tr_reglage_ecrire('logos.franchise', json_encode($c, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
    return $c['logos'][$shopId] ?? null;
}
