<?php
// ============================================================================
//  agenci_medias.php, la médiathèque de Trooper : photos, vidéos, documents,
//  logos, polices et illustrations, rangés par marque, par client ou par magasin.
//
//  Les fichiers vivent HORS du dossier public (wsm_data_dir()/trooper-medias)
//  et ne sortent que par wsm_ai_media_fichier(), qui contrôle les droits :
//    · un franchisé ne voit jamais ce qu'un autre client a rangé ;
//    · le propriétaire de la marque lit les médias de portée magasin de ses
//      franchisés, sans pouvoir les modifier ;
//    · ce que l'on ne peut pas voir est null, sans rien dire de plus (un
//      identifiant deviné ne confirme pas qu'un fichier existe).
//
//  Un fichier est ce que son CONTENU dit, jamais ce que son nom ou le
//  navigateur annonce : image décodée et ré-encodée par GD, PDF reconnu à ses
//  premiers octets, MP4 à son « ftyp ». Le nom stocké est tiré au sort.
// ============================================================================
declare(strict_types=1);

const WSM_AI_MEDIA_TYPES = ['photo' => 'Photo', 'video' => 'Vidéo', 'document' => 'Document', 'logo' => 'Logo', 'typographie' => 'Typographie', 'illustration' => 'Illustration'];
const WSM_AI_LOGO_ROLES  = ['logo_principal' => 'Logo principal', 'logo_clair' => 'Logo clair', 'logo_fonce' => 'Logo foncé', 'icone' => 'Icône'];
const WSM_AI_PORTEES     = ['marque' => 'Toute la marque', 'client' => 'Notre entreprise', 'magasin' => 'Un magasin'];

const WSM_AI_MEDIA_MAX = ['photo' => 8 * 1048576, 'logo' => 8 * 1048576, 'illustration' => 8 * 1048576, 'typographie' => 10 * 1048576, 'document' => 50 * 1048576, 'video' => 50 * 1048576];
const WSM_AI_MEDIA_MIMES = ['webp' => 'image/webp', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf', 'mp4' => 'video/mp4',
                            'ttf' => 'font/ttf', 'otf' => 'font/otf', 'woff2' => 'font/woff2'];
/** Les extensions d'une police : ces fichiers ne sont jamais servis en ligne, toujours en pièce jointe. */
const WSM_AI_MEDIA_POLICES = ['ttf', 'otf', 'woff2'];
/** Métadonnées modifiables : champ => longueur maximale. */
const WSM_AI_MEDIA_META = ['titre' => 200, 'alt' => 300, 'mots_cles' => 500, 'occasion' => 100, 'produit' => 200, 'langue' => 5, 'credit' => 200, 'droits' => 300];

/** Le dossier privé des médias, créé au besoin avec un .htaccess qui refuse tout accès web. */
function wsm_ai_media_dir(): string {
    $d = wsm_data_dir() . '/trooper-medias';
    if (!is_dir($d)) @mkdir($d, 0775, true);
    $h = $d . '/.htaccess';
    if (is_dir($d) && !is_file($h)) @file_put_contents($h, "Require all denied\n");
    return $d;
}

/** La ligne brute, sans contrôle d'accès : usage interne, jamais avec un identifiant venu du navigateur. */
function wsm_ai_media(PDO $pdo, int $id): ?array {
    if ($id <= 0) return null;
    $st = $pdo->prepare("SELECT * FROM wsm_ai_medias WHERE id = ?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Ce client possède-t-il la marque de ce média ? */
function wsm_ai_media_proprio(PDO $pdo, array $firma, int $marqueId): bool {
    $marque = wsm_ai_marque_de($pdo, $firma);
    return $marque !== null && (int) $marque['id'] === $marqueId && wsm_ai_marque_proprietaire($marque, $firma);
}

function wsm_ai_media_visible(PDO $pdo, array $firma, array $media): bool {
    $mid = (int) ($firma['marque_id'] ?? 0);
    if ($mid <= 0 || (int) $media['marque_id'] !== $mid) return false;
    if ($media['portee'] === 'marque') return true;
    if ((int) $media['firma_id'] === (int) $firma['id']) return true;
    return $media['portee'] === 'magasin' && wsm_ai_media_proprio($pdo, $firma, $mid);
}

function wsm_ai_media_modifiable(PDO $pdo, array $firma, array $media): bool {
    if (!wsm_ai_media_visible($pdo, $firma, $media)) return false;
    if ($media['portee'] === 'marque') return wsm_ai_media_proprio($pdo, $firma, (int) $media['marque_id']);
    return (int) $media['firma_id'] === (int) $firma['id'];
}

/** Les médias visibles par ce client. Filtres : portee, type, magasin_id, q. */
function wsm_ai_medias(PDO $pdo, array $firma, array $filtres = []): array {
    $mid = (int) ($firma['marque_id'] ?? 0);
    if ($mid <= 0) return [];
    $where = ['marque_id = ?'];
    $args = [$mid];
    if (wsm_ai_media_proprio($pdo, $firma, $mid)) {
        $where[] = "(portee = 'marque' OR firma_id = ? OR portee = 'magasin')";
    } else {
        $where[] = "(portee = 'marque' OR firma_id = ?)";
    }
    $args[] = (int) $firma['id'];
    $portee = (string) ($filtres['portee'] ?? '');
    if (isset(WSM_AI_PORTEES[$portee])) { $where[] = 'portee = ?'; $args[] = $portee; }
    $type = (string) ($filtres['type'] ?? '');
    if (isset(WSM_AI_MEDIA_TYPES[$type])) { $where[] = 'type = ?'; $args[] = $type; }
    if ((int) ($filtres['magasin_id'] ?? 0) > 0) { $where[] = 'magasin_id = ?'; $args[] = (int) $filtres['magasin_id']; }
    $q = trim((string) ($filtres['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $cols = [];
        foreach (['titre', 'alt', 'mots_cles', 'produit', 'occasion'] as $c) { $cols[] = "$c LIKE ? ESCAPE '\\'"; $args[] = $like; }
        $where[] = '(' . implode(' OR ', $cols) . ')';
    }
    $st = $pdo->prepare("SELECT * FROM wsm_ai_medias WHERE " . implode(' AND ', $where) . " ORDER BY id DESC");
    $st->execute($args);
    $lignes = $st->fetchAll() ?: [];
    foreach ($lignes as &$l) $l['modifiable'] = wsm_ai_media_modifiable($pdo, $firma, $l);
    return $lignes;
}

/** Un nom de fichier que nous avons produit nous-mêmes, jamais autre chose. */
function wsm_ai_media_nom_valide(string $f): bool {
    return (bool) preg_match('/^[a-f0-9]{24}\.(webp|jpg|png|pdf|mp4|ttf|otf|woff2)$/', $f);
}

/** Le fichier à servir, s'il est visible de ce client et présent sur disque ; null sinon. */
function wsm_ai_media_fichier(PDO $pdo, array $firma, int $id): ?array {
    $m = wsm_ai_media($pdo, $id);
    if (!$m || !wsm_ai_media_visible($pdo, $firma, $m)) return null;
    if (!wsm_ai_media_nom_valide((string) $m['fichier'])) return null;
    $chemin = wsm_ai_media_dir() . '/' . $m['fichier'];
    if (!is_file($chemin)) return null;
    $ext = strtolower(pathinfo($chemin, PATHINFO_EXTENSION));
    $nom = trim((string) $m['titre']) !== '' ? (string) $m['titre'] : 'media-' . $id;
    $nom = preg_replace('/[^\p{L}\p{N} ._-]+/u', '', $nom) ?: 'media-' . $id;
    return [
        'chemin' => $chemin,
        'mime'   => WSM_AI_MEDIA_MIMES[$ext] ?? 'application/octet-stream',
        'nom'    => $nom . '.' . $ext,
        'inline' => !in_array($m['type'], ['document', 'typographie'], true) && !in_array($ext, WSM_AI_MEDIA_POLICES, true),
    ];
}

/** Le logo d'un rôle donné pour une marque ; null s'il n'y en a pas. */
function wsm_ai_media_logo(PDO $pdo, int $marqueId, string $role): ?array {
    if (!isset(WSM_AI_LOGO_ROLES[$role])) return null;
    $st = $pdo->prepare("SELECT * FROM wsm_ai_medias WHERE marque_id = ? AND portee = 'marque' AND type = 'logo' AND role = ? ORDER BY id DESC LIMIT 1");
    $st->execute([$marqueId, $role]);
    return $st->fetch() ?: null;
}

/** Une date AAAA-MM-JJ qui existe ; null si vide ; false sinon (heure, autre format, 30 février). */
function wsm_ai_media_date($v): string|false|null {
    if ($v === null) return null;
    if (!is_scalar($v)) return false;
    $v = trim((string) $v);
    if ($v === '') return null;
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) return false;
    return $v;
}

/** Une valeur reçue en texte : un tableau (champ « x[] » d'un formulaire) n'en est pas une. */
function wsm_ai_media_texte($v): string {
    return is_scalar($v) ? (string) $v : '';
}

/**
 * Les métadonnées reçues, nettoyées ; seules les clés présentes (et scalaires)
 * sont renvoyées. Renvoie [valeurs, erreur] : une date invalide est refusée,
 * jamais enregistrée à moitié.
 */
function wsm_ai_media_meta(array $in): array {
    $r = [];
    foreach (WSM_AI_MEDIA_META as $c => $max) {
        if (array_key_exists($c, $in) && is_scalar($in[$c])) $r[$c] = mb_substr(trim((string) $in[$c]), 0, $max);
    }
    if (array_key_exists('publie_le', $in)) {
        $d = wsm_ai_media_date($in['publie_le']);
        if ($d === false) return [$r, wsm_ai_t('La date de publication n\'est pas une date valide (AAAA-MM-JJ).')];
        $r['publie_le'] = $d;
    }
    if (array_key_exists('expire_le', $in)) {
        $d = wsm_ai_media_date($in['expire_le']);
        if ($d === false) return [$r, wsm_ai_t('La date d\'expiration n\'est pas une date valide (AAAA-MM-JJ).')];
        $r['expire_le'] = $d;
    }
    return [$r, ''];
}

/** L'expiration ne précède pas la publication. */
function wsm_ai_media_dates_ok(?string $publie, ?string $expire): bool {
    return $publie === null || $expire === null || $publie === '' || $expire === '' || substr($expire, 0, 10) >= substr($publie, 0, 10);
}

/** L'extension d'une police d'après ses premiers octets (jamais son nom) : TTF 00 01 00 00 ou « true », OTF « OTTO », WOFF2 « wOF2 ». null sinon. */
function wsm_ai_media_police_ext(string $chemin): ?string {
    $h = @fopen($chemin, 'rb');
    if (!$h) return null;
    $b = (string) fread($h, 4);
    fclose($h);
    return match ($b) { "\x00\x01\x00\x00", 'true' => 'ttf', 'OTTO' => 'otf', 'wOF2' => 'woff2', default => null };
}

/** Les 4 octets « ftyp » d'un MP4 sont aux positions 4 à 7, le PDF commence par %PDF-, une police par sa signature. */
function wsm_ai_media_signature(string $chemin, string $type): bool {
    if ($type === 'typographie') return wsm_ai_media_police_ext($chemin) !== null;
    $h = @fopen($chemin, 'rb');
    if (!$h) return false;
    $b = (string) fread($h, 12);
    fclose($h);
    return $type === 'document' ? substr($b, 0, 5) === '%PDF-' : substr($b, 4, 4) === 'ftyp';
}

/** Ce contenu est-il un SVG (balise <svg> dans ses premiers Ko) ? */
function wsm_ai_media_est_svg(string $chemin): bool {
    $h = @fopen($chemin, 'rb');
    if (!$h) return false;
    $b = (string) fread($h, 4096);
    fclose($h);
    return preg_match('/<svg[\s>]/i', $b) === 1;
}

/** Ce serveur sait-il convertir un SVG (Imagick avec le format SVG) ? */
function wsm_ai_media_svg_dispo(): bool {
    if (!class_exists('Imagick')) return false;
    try { return (bool) Imagick::queryFormats('SVG'); } catch (Throwable $e) { return false; }
}

/**
 * Un SVG ne porte ni script, ni gestionnaire d'événement (onload=), ni
 * référence extérieure (href autre que « #ancre », url(http…), @import,
 * entité externe). Refusé AVANT toute conversion : le moteur de rendu ne lit
 * jamais un SVG qui irait chercher autre chose que lui-même.
 */
function wsm_ai_media_svg_sur(string $svg): bool {
    $s = html_entity_decode($svg, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    foreach ([$svg, $s] as $t) {
        if (preg_match('/<\s*(?:[\w-]+:)?(script|foreignObject|iframe|embed|object)\b/i', $t)) return false;
        if (preg_match_all('/<!DOCTYPE[^>]*>?/i', $t, $dt)) {
            // Seuls les DOCTYPE officiels du W3C passent, sans sous-ensemble interne ; rien n'est jamais téléchargé (LIBXML_NONET).
            foreach ($dt[0] as $d) {
                $officiel = preg_match('~^<!DOCTYPE\s+svg\s+PUBLIC\s+"-//W3C//DTD SVG (?:1\.1|1\.1 Basic|1\.1 Tiny)//EN"\s+"http://www\.w3\.org/Graphics/SVG/1\.[A-Za-z0-9/._-]+"\s*>$~i', $d)
                         || preg_match('~^<!DOCTYPE\s+svg\s+PUBLIC\s+"-//W3C//DTD SVG 1\.0//EN"\s+"http://www\.w3\.org/TR/2001/REC-SVG-20010904/DTD/svg10\.dtd"\s*>$~i', $d);
                if (!$officiel) return false;
            }
        }
        if (preg_match('/<\s*(?:[\w-]+:)?(set|animate)\b[^>]*attributeName\s*=\s*["\']?\s*(?:xlink:)?href/i', $t)) return false;
        if (preg_match('/[\s"\'\/]on[a-z]+\s*=/i', $t)) return false;
        if (preg_match('/<!ENTITY/i', $t)) return false;
        if (preg_match('/javascript\s*:/i', $t)) return false;
        if (preg_match('/@import/i', $t)) return false;
        if (preg_match_all('/\b(?:xlink:)?href\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $t, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) { $v = trim((string) ($x[1] ?? '') . (string) ($x[2] ?? '') . (string) ($x[3] ?? '')); if ($v !== '' && $v[0] !== '#') return false; }
        }
        if (preg_match_all('/url\(\s*([^)]*)\)/i', $t, $m)) {
            foreach ($m[1] as $v) { $v = trim($v, " \t\r\n\"'"); if ($v !== '' && $v[0] !== '#') return false; }
        }
    }
    return true;
}

/** La plus grande dimension déclarée (largeur, hauteur, viewBox) qu'un SVG accepté peut avoir, en unités utilisateur. */
const WSM_AI_SVG_DIM_MAX = 10000;

/**
 * Prouve qu'un contenu est bien un SVG : XML bien formé, lu sans réseau ni
 * substitution d'entités, dont la racine est « svg » (un MVG ou un MSL qui
 * citerait « <svg » dans un commentaire n'en est pas un), et dont les
 * dimensions déclarées restent raisonnables. Renvoie '' si tout va bien, sinon
 * 'racine' ou 'dimensions'. Tourne AVANT Imagick, donc aussi sans lui.
 */
function wsm_ai_media_svg_valide(string $svg): string {
    $avant = libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $ok = $doc->loadXML($svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($avant);
    $racine = $ok ? $doc->documentElement : null;
    if (!$racine || $racine->localName !== 'svg') return 'racine';
    $nombre = function (string $v): ?float {
        return preg_match('/^\s*([0-9]*\.?[0-9]+(?:e[+-]?\d+)?)\s*[a-z%]*\s*$/i', $v, $m) ? (float) $m[1] : null;
    };
    $dims = [];
    foreach (['width', 'height'] as $a) {
        if (!$racine->hasAttribute($a)) continue;
        $n = $nombre($racine->getAttribute($a));
        if ($n === null) return 'dimensions';
        $dims[$a] = $n;
    }
    if ($racine->hasAttribute('viewBox')) {
        $vb = preg_split('/[\s,]+/', trim($racine->getAttribute('viewBox'))) ?: [];
        if (count($vb) !== 4) return 'dimensions';
        foreach ($vb as $x) if (!is_numeric($x)) return 'dimensions';
        $dims['vw'] = abs((float) $vb[2]); $dims['vh'] = abs((float) $vb[3]);
    }
    foreach ($dims as $n) if (!is_finite($n) || $n > WSM_AI_SVG_DIM_MAX) return 'dimensions';
    return '';
}

/**
 * Convertit un SVG en PNG (Imagick) : renvoie le chemin d'un PNG temporaire,
 * ou null (pas d'Imagick, SVG illisible). Le seul endroit qui touche Imagick.
 */
function wsm_ai_media_svg_png(string $chemin): ?string {
    if (!wsm_ai_media_svg_dispo() || !is_file($chemin)) return null;
    $svg = @file_get_contents($chemin);
    if ($svg === false || $svg === '') return null;
    $sortie = tempnam(sys_get_temp_dir(), 'svg');
    if ($sortie === false) return null;
    try {
        // Garde-fous avant tout rendu : mémoire, carte mémoire, surface (pixels) et temps (s).
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MEMORY, 256 * 1048576);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MAP, 256 * 1048576);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_AREA, 64 * 1000000);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_TIME, 20);
        if (!wsm_ai_media_svg_sur($svg) || wsm_ai_media_svg_valide($svg) !== '') { @unlink($sortie); return null; }   // jamais un blob non vérifié
        $im = new Imagick();
        $im->setBackgroundColor(new ImagickPixel('transparent'));
        $im->setResolution(144, 144);
        $im->setFormat('svg');
        $im->readImageBlob($svg, 'svg:image.svg');   // format imposé : un MVG ou un MSL déguisé est refusé
        if (!in_array(strtoupper($im->getImageFormat()), ['SVG', 'MSVG'], true)) { $im->clear(); @unlink($sortie); return null; }
        $im->setImageFormat('png32');
        $w = $im->getImageWidth(); $h = $im->getImageHeight();
        if ($w < 1 || $h < 1) { $im->clear(); @unlink($sortie); return null; }
        if (max($w, $h) > WSM_MEDIA_MAX_EDGE) $im->thumbnailImage(WSM_MEDIA_MAX_EDGE, WSM_MEDIA_MAX_EDGE, true);
        $ok = $im->writeImage('png32:' . $sortie);
        $im->clear();
        if (!$ok || (int) @filesize($sortie) <= 0) { @unlink($sortie); return null; }
        return $sortie;
    } catch (Throwable $e) {
        @unlink($sortie);
        return null;
    }
}

/**
 * Le cœur du dépôt : valide le contenu, écrit le fichier, insère la ligne.
 * Les droits sont vérifiés par l'appelant. Renvoie [ok, message, id].
 */
function wsm_ai_media_creer(PDO $pdo, int $marqueId, int $firmaId, int $magasinId, string $portee, array $membre, string $chemin, string $nomOrigine, array $meta, string $acteur, int $journalFirmaId): array {
    $type = wsm_ai_media_texte($meta['type'] ?? '');
    if (!isset(WSM_AI_MEDIA_TYPES[$type])) return [false, wsm_ai_t('Type de média inconnu.'), 0];
    [$v, $err] = wsm_ai_media_meta($meta);   // avant d'écrire le moindre fichier
    if ($err !== '') return [false, $err, 0];
    if (!wsm_ai_media_dates_ok($v['publie_le'] ?? null, $v['expire_le'] ?? null)) return [false, wsm_ai_t('La date d\'expiration précède la date de publication.'), 0];
    if (!is_file($chemin) || !is_readable($chemin)) return [false, wsm_ai_t('Fichier illisible.'), 0];
    $taille = (int) filesize($chemin);
    if ($taille <= 0) return [false, wsm_ai_t('Fichier vide.'), 0];
    if ($taille > WSM_AI_MEDIA_MAX[$type]) return [false, wsm_ai_t('Fichier trop lourd (%d Mo au plus).', intdiv(WSM_AI_MEDIA_MAX[$type], 1048576)), 0];

    $dir = wsm_ai_media_dir();
    if (!is_dir($dir) || !is_writable($dir)) return [false, wsm_ai_t('Le dossier des médias n\'est pas disponible.'), 0];
    $largeur = 0; $hauteur = 0;
    if ($type === 'photo' || $type === 'logo' || $type === 'illustration') {
        $source = $chemin; $temporaire = '';
        if ($type === 'illustration' && wsm_ai_media_est_svg($chemin)) {
            // Un SVG n'est jamais gardé : converti en PNG, puis ré-encodé comme une image ; refusé sans Imagick.
            if (!wsm_ai_media_svg_sur((string) file_get_contents($chemin))) return [false, wsm_ai_t('Ce SVG contient du code actif ou des liens extérieurs : il est refusé.'), 0];
            $contenuSvg = wsm_ai_media_svg_valide((string) file_get_contents($chemin));
            if ($contenuSvg === 'racine') return [false, wsm_ai_t('Ce fichier n\'est pas un SVG valide.'), 0];
            if ($contenuSvg === 'dimensions') return [false, wsm_ai_t('Les dimensions de ce SVG sont trop grandes.'), 0];
            if (!wsm_ai_media_svg_dispo()) return [false, wsm_ai_t('Ce serveur n\'accepte pas le SVG : exportez l\'illustration en PNG, JPEG ou WebP.'), 0];
            $temporaire = (string) wsm_ai_media_svg_png($chemin);
            if ($temporaire === '') return [false, wsm_ai_t('Ce fichier SVG est illisible.'), 0];
            $source = $temporaire;
        }
        [$nom, $code, $largeur, $hauteur] = wsm_media_reencoder($source, $dir, $type !== 'photo');
        if ($temporaire !== '') @unlink($temporaire);
        if ($nom === null) {
            return [false, [
                'pas_image' => wsm_ai_t('Ce fichier n\'est pas une image.'),
                'format'    => wsm_ai_t('Formats acceptés : JPEG, PNG, WebP, GIF.'),
                'gd'        => wsm_ai_t('Le serveur ne sait pas traiter les images.'),
                'lecture'   => wsm_ai_t('Cette image est illisible.'),
                'dossier'   => wsm_ai_t('Le dossier des médias n\'est pas disponible.'),
            ][(string) $code] ?? wsm_ai_t('L\'écriture du fichier a échoué.'), 0];
        }
        $ext = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
    } else {
        if (!wsm_ai_media_signature($chemin, $type)) {
            return [false, $type === 'document' ? wsm_ai_t('Seuls les documents PDF sont acceptés.')
                         : ($type === 'typographie' ? wsm_ai_t('Seules les polices TTF, OTF et WOFF2 sont acceptées.') : wsm_ai_t('Seules les vidéos MP4 sont acceptées.')), 0];
        }
        $ext = $type === 'document' ? 'pdf' : ($type === 'typographie' ? (string) wsm_ai_media_police_ext($chemin) : 'mp4');
        $nom = bin2hex(random_bytes(12)) . '.' . $ext;
        if (!@copy($chemin, $dir . '/' . $nom)) return [false, wsm_ai_t('L\'écriture du fichier a échoué.'), 0];
        @chmod($dir . '/' . $nom, 0644);
    }
    $cible = $dir . '/' . $nom;

    if (($v['titre'] ?? '') === '') {
        $v['titre'] = mb_substr(trim(pathinfo(basename(str_replace('\\', '/', $nomOrigine)), PATHINFO_FILENAME)), 0, 200);
    }
    $role = wsm_ai_media_texte($meta['role'] ?? '');
    if ($type !== 'logo' || $portee !== 'marque' || !isset(WSM_AI_LOGO_ROLES[$role])) $role = '';
    $now = wsm_ai_maintenant();
    try {
        $pdo->prepare("INSERT INTO wsm_ai_medias (marque_id, firma_id, magasin_id, portee, type, role, fichier, mime, octets, largeur, hauteur, titre, alt, mots_cles, occasion, produit, langue, publie_le, expire_le, credit, droits, membre_id, created_at, updated_at)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([$marqueId, $firmaId, $magasinId, $portee, $type, $role, $nom, WSM_AI_MEDIA_MIMES[$ext], (int) filesize($cible), $largeur, $hauteur,
                $v['titre'], $v['alt'] ?? '', $v['mots_cles'] ?? '', $v['occasion'] ?? '', $v['produit'] ?? '', $v['langue'] ?? '',
                $v['publie_le'] ?? null, $v['expire_le'] ?? null, $v['credit'] ?? '', $v['droits'] ?? '', (int) ($membre['id'] ?? 0), $now, $now]);
        $id = (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
        @unlink($cible);   // pas de fichier sans ligne
        error_log('wsm_ai_media_creer : ' . $e->getMessage());
        return [false, wsm_ai_t('L\'enregistrement du média a échoué.'), 0];
    }
    if ($role !== '') wsm_ai_media_role_unique($pdo, $marqueId, $role, $id);
    wsm_ai_journal($pdo, $journalFirmaId, $acteur, 'media_ajoute', $type . ' ' . $v['titre'] . ' (#' . $id . ')');
    return [true, wsm_ai_t('Média ajouté.'), $id];
}

/** Un seul logo par rôle et par marque : les autres perdent ce rôle. */
function wsm_ai_media_role_unique(PDO $pdo, int $marqueId, string $role, int $garde): void {
    $pdo->prepare("UPDATE wsm_ai_medias SET role = '' WHERE marque_id = ? AND portee = 'marque' AND role = ? AND id <> ?")
        ->execute([$marqueId, $role, $garde]);
}

/** Dépôt depuis un fichier local (tests, console, import) : droits puis contenu. Renvoie [ok, message, id]. */
function wsm_ai_media_ajouter_chemin(PDO $pdo, array $firma, array $membre, string $chemin, string $nomOrigine, array $meta): array {
    if (!wsm_ai_peut($membre, 'admin')) return [false, wsm_ai_t('Seuls le propriétaire et les administrateurs gèrent la médiathèque.'), 0];
    $marque = wsm_ai_marque_de($pdo, $firma);
    if (!$marque) return [false, wsm_ai_t('Ce compte n\'a pas de marque.'), 0];
    $portee = wsm_ai_media_texte($meta['portee'] ?? '');
    $magasinId = 0;
    if ($portee === 'marque') {
        if (!wsm_ai_marque_proprietaire($marque, $firma)) return [false, wsm_ai_t('Seul le propriétaire de la marque dépose un média pour toute la marque.'), 0];
    } elseif ($portee === 'client') {
        // rien de plus : c'est à ce client
    } elseif ($portee === 'magasin') {
        $magasinId = (int) wsm_ai_media_texte($meta['magasin_id'] ?? 0);
        $m = wsm_ai_magasin($pdo, $firma, $magasinId);
        if (!$m || (int) $m['firma_id'] !== (int) $firma['id']) return [false, wsm_ai_t('Magasin introuvable.'), 0];
    } else {
        return [false, wsm_ai_t('Portée inconnue.'), 0];
    }
    return wsm_ai_media_creer($pdo, (int) $marque['id'], (int) $firma['id'], $magasinId, $portee, $membre, $chemin, $nomOrigine, $meta,
        (string) ($membre['email'] ?? ''), (int) $firma['id']);
}

/** Dépôt depuis un envoi HTTP : une entrée de $_FILES. Renvoie [ok, message, id]. */
function wsm_ai_media_ajouter(PDO $pdo, array $firma, array $membre, array $fichier, array $meta): array {
    $err = (int) ($fichier['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) return [false, wsm_ai_t('Aucun fichier choisi.'), 0];
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) return [false, wsm_ai_t('Fichier trop lourd.'), 0];
    if ($err !== UPLOAD_ERR_OK) return [false, wsm_ai_t('Échec de l\'envoi (code %d).', $err), 0];
    $tmp = (string) ($fichier['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) return [false, wsm_ai_t('Fichier invalide.'), 0];
    return wsm_ai_media_ajouter_chemin($pdo, $firma, $membre, $tmp, (string) ($fichier['name'] ?? ''), $meta);
}

/** Pour la console : portée marque, firma_id = 0, seulement si la marque n'a pas de propriétaire. */
function wsm_ai_media_console_ajouter(PDO $pdo, int $marqueId, string $chemin, string $nomOrigine, array $meta, string $kto): array {
    $marque = wsm_ai_marque($pdo, $marqueId);
    if (!$marque) return [false, wsm_ai_t('Marque introuvable.'), 0];
    if ((int) $marque['proprietaire_firma_id'] > 0) return [false, wsm_ai_t('Cette marque a un propriétaire : c\'est lui qui gère sa médiathèque.'), 0];
    return wsm_ai_media_creer($pdo, $marqueId, 0, 0, 'marque', [], $chemin, $nomOrigine, $meta, 'console:' . $kto, 0);
}

/** Modifie les métadonnées (jamais le fichier, le type ni la portée). Renvoie [ok, message]. */
function wsm_ai_media_modifier(PDO $pdo, array $firma, array $membre, int $id, array $meta): array {
    if (!wsm_ai_peut($membre, 'admin')) return [false, wsm_ai_t('Seuls le propriétaire et les administrateurs gèrent la médiathèque.')];
    $m = wsm_ai_media($pdo, $id);
    if (!$m || !wsm_ai_media_visible($pdo, $firma, $m)) return [false, wsm_ai_t('Média introuvable.')];
    if (!wsm_ai_media_modifiable($pdo, $firma, $m)) return [false, wsm_ai_t('Ce média n\'est pas le vôtre : vous pouvez le consulter, pas le modifier.')];
    [$v, $err] = wsm_ai_media_meta($meta);
    if ($err !== '') return [false, $err];
    $publie = array_key_exists('publie_le', $v) ? $v['publie_le'] : $m['publie_le'];
    $expire = array_key_exists('expire_le', $v) ? $v['expire_le'] : $m['expire_le'];
    if (!wsm_ai_media_dates_ok($publie, $expire)) return [false, wsm_ai_t('La date d\'expiration précède la date de publication.')];
    if (array_key_exists('titre', $v) && $v['titre'] === '') unset($v['titre']);   // un média garde un titre
    $role = null;
    if ($m['type'] === 'logo' && $m['portee'] === 'marque' && array_key_exists('role', $meta) && is_scalar($meta['role'])) {
        $r = (string) $meta['role'];
        $role = isset(WSM_AI_LOGO_ROLES[$r]) ? $r : '';
        $v['role'] = $role;
    }
    if (!$v) return [true, wsm_ai_t('Média enregistré.')];
    $set = []; $args = [];
    foreach ($v as $c => $val) { $set[] = "$c = ?"; $args[] = $val; }
    $set[] = 'updated_at = ?'; $args[] = wsm_ai_maintenant();
    $args[] = $id;
    try {
        $pdo->prepare("UPDATE wsm_ai_medias SET " . implode(', ', $set) . " WHERE id = ?")->execute($args);
        if ($role !== null && $role !== '') wsm_ai_media_role_unique($pdo, (int) $m['marque_id'], $role, $id);
    } catch (Throwable $e) {
        error_log('wsm_ai_media_modifier : ' . $e->getMessage());
        return [false, wsm_ai_t('L\'enregistrement du média a échoué.')];
    }
    wsm_ai_journal($pdo, (int) $firma['id'], (string) ($membre['email'] ?? ''), 'media_modifie', ($v['titre'] ?? $m['titre']) . ' (#' . $id . ')');
    return [true, wsm_ai_t('Média enregistré.')];
}

/**
 * Efface les copies d'un média faites pour les e-mails (cache-email/<id>-<fichier>-…, voir
 * wsm_ai_email_logo_fichier) : à la suppression du média ou à la purge de la marque.
 */
function wsm_ai_media_cache_email_effacer(string $fichier): void {
    if (!wsm_ai_media_nom_valide($fichier)) return;
    foreach (glob(wsm_ai_media_dir() . '/cache-email/*-' . pathinfo($fichier, PATHINFO_FILENAME) . '-*') ?: [] as $c) {
        if (is_file($c) && !@unlink($c)) error_log('wsm_ai_media_cache_email_effacer : impossible d\'effacer ' . $c);
    }
}

/** Supprime la ligne ET le fichier. La ligne ne part qu'une fois le fichier parti (ou déjà absent). */
function wsm_ai_media_supprimer(PDO $pdo, array $firma, array $membre, int $id): array {
    if (!wsm_ai_peut($membre, 'admin')) return [false, wsm_ai_t('Seuls le propriétaire et les administrateurs gèrent la médiathèque.')];
    $m = wsm_ai_media($pdo, $id);
    if (!$m || !wsm_ai_media_visible($pdo, $firma, $m)) return [false, wsm_ai_t('Média introuvable.')];
    if (!wsm_ai_media_modifiable($pdo, $firma, $m)) return [false, wsm_ai_t('Ce média n\'est pas le vôtre : vous pouvez le consulter, pas le supprimer.')];
    if (wsm_ai_media_nom_valide((string) $m['fichier'])) {
        $chemin = wsm_ai_media_dir() . '/' . $m['fichier'];
        if (file_exists($chemin) && !@unlink($chemin)) {
            error_log('wsm_ai_media_supprimer : impossible d\'effacer ' . $chemin);
            return [false, wsm_ai_t('Le fichier n\'a pas pu être effacé, le média est conservé.')];
        }
        wsm_ai_media_cache_email_effacer((string) $m['fichier']);
    }
    $pdo->prepare("DELETE FROM wsm_ai_medias WHERE id = ?")->execute([$id]);
    wsm_ai_journal($pdo, (int) $firma['id'], (string) ($membre['email'] ?? ''), 'media_supprime', $m['titre'] . ' (#' . $id . ')');
    return [true, wsm_ai_t('Média supprimé.')];
}
