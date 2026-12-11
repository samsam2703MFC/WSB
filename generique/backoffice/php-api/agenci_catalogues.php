<?php
// ============================================================================
//  agenci_catalogues.php, les catalogues d'une entreprise et la charte des
//  catalogues de sa marque.
//
//  La charte des catalogues porte les 4 pages de la marque (couverture, page 2,
//  avant-dernière, dernière). Seul le propriétaire de la marque l'écrit (comme la
//  charte, agenci_marques.php) ; ses franchisés la lisent. Elle a des versions :
//  la dernière publiée fait foi, un catalogue imprimé fige la sienne.
//
//  Les règles des pages sont dans agenci_catalogues_regles.php.
// ============================================================================
declare(strict_types=1);

/** Les 4 pages de la marque, dans l'ordre du catalogue. */
const WSM_AI_CAT_PAGES_MARQUE = ['couverture', 'page2', 'avant_derniere', 'derniere'];
/** La place d'un texte de la page 2 et de l'avant-dernière, selon le gabarit (BRAND_TEXT_FIT du module). */
const WSM_AI_CAT_TEXTE_PLACE = ['A' => 1000, 'B' => 520, 'C' => 520];

/** Base d'avant les catalogues : les tables. */
function wsm_ai_catalogues_pret(PDO $pdo): void {
    static $fait = [];
    $k = spl_object_id($pdo);
    if (isset($fait[$k])) return;
    if (!wsm_table_exists($pdo, 'wsm_ai_charte_catalogues') || !wsm_table_exists($pdo, 'wsm_ai_catalogues')) wsm_apply_schema($pdo);
    $fait[$k] = true;
}

/** Le contenu d'une charte des catalogues neuve. */
function wsm_ai_charte_cat_defauts(): array {
    return [
        'couverture' => ['gabarit' => 'A', 'media_id' => null],
        'page2' => ['gabarit' => 'A', 'titre' => '', 'texte' => '', 'media_id' => null],
        'avant_derniere' => ['gabarit' => 'A', 'titre' => '', 'texte' => ''],
        'derniere' => ['gabarit' => 'A', 'qr_url' => '', 'texte' => ''],
    ];
}

/**
 * Normalise un contenu : gabarits connus, textes bornés, lien du QR en adresse web.
 * Renvoie [contenu, ''] ou [null, erreur].
 */
function wsm_ai_charte_cat_normaliser(array $in): array {
    $c = wsm_ai_charte_cat_defauts();
    foreach ($c as $slot => $champs) {
        $v = is_array($in[$slot] ?? null) ? $in[$slot] : [];
        foreach ($champs as $k => $def) {
            $x = $v[$k] ?? $def;
            $c[$slot][$k] = match ($k) {
                'gabarit' => in_array($x, WSM_AI_CAT_GABARITS, true) ? $x : 'A',
                'media_id' => is_numeric($x) && (int) $x > 0 ? (int) $x : null,
                'titre' => mb_substr(trim((string) $x), 0, 120),
                default => mb_substr(trim((string) $x), 0, 2000),
            };
        }
    }
    $url = $c['derniere']['qr_url'];
    if ($url !== '' && !preg_match('#^https?://[^\s<>"]+$#i', $url)) {
        return [null, wsm_ai_t('Le lien du QR code doit être une adresse web (https://…).')];
    }
    if (strlen($url) > 106) return [null, wsm_ai_t('Le lien du QR code a 106 caractères au plus : raccourcissez-le.')];
    return [$c, ''];
}

/** Une ligne de la table, décodée. */
function wsm_ai_charte_cat_ligne(array $r): array {
    [$c] = wsm_ai_charte_cat_normaliser(json_decode((string) ($r['contenu_json'] ?? ''), true) ?: []);
    return ['version' => (int) $r['version'], 'contenu' => $c ?? wsm_ai_charte_cat_defauts(), 'publie' => (bool) $r['publie'],
            'publie_at' => $r['publie_at'] ?? null, 'updated_at' => $r['updated_at'] ?? null, 'updated_by' => (string) ($r['updated_by'] ?? '')];
}

/** La charte des catalogues qui fait foi (la dernière publiée), ou une version donnée ; sans elle, version 0 et les défauts. */
function wsm_ai_charte_cat(PDO $pdo, int $marqueId, ?int $version = null): array {
    if ($version !== null) {
        $st = $pdo->prepare("SELECT * FROM wsm_ai_charte_catalogues WHERE marque_id = ? AND version = ?");
        $st->execute([$marqueId, $version]);
    } else {
        $st = $pdo->prepare("SELECT * FROM wsm_ai_charte_catalogues WHERE marque_id = ? AND publie = 1 ORDER BY version DESC LIMIT 1");
        $st->execute([$marqueId]);
    }
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ? wsm_ai_charte_cat_ligne($r) : ['version' => 0, 'contenu' => wsm_ai_charte_cat_defauts(), 'publie' => false, 'publie_at' => null, 'updated_at' => null, 'updated_by' => ''];
}

/** La dernière version écrite, brouillon ou publiée (l'écran de la charte l'édite). */
function wsm_ai_charte_cat_brouillon(PDO $pdo, int $marqueId): array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_charte_catalogues WHERE marque_id = ? ORDER BY version DESC LIMIT 1");
    $st->execute([$marqueId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ? wsm_ai_charte_cat_ligne($r) : wsm_ai_charte_cat($pdo, $marqueId);
}

/**
 * Les contrôles « Avant de publier » d'un contenu (sans base).
 * @return list<array{niveau:string, titre:string, detail:string}>
 */
function wsm_ai_charte_cat_controles_pour(array $contenu): array {
    [$c, $err] = wsm_ai_charte_cat_normaliser($contenu);
    if ($c === null) return [['niveau' => 'alerte', 'titre' => wsm_ai_t('Dernière page'), 'detail' => $err]];
    $out = [];
    $noms = ['page2' => wsm_ai_t('Page 2'), 'avant_derniere' => wsm_ai_t('Avant-dernière page')];
    foreach ($noms as $slot => $nom) {
        $n = mb_strlen($c[$slot]['texte']);
        $place = WSM_AI_CAT_TEXTE_PLACE[$c[$slot]['gabarit']];
        if ($n === 0) $out[] = ['niveau' => 'question', 'titre' => $nom, 'detail' => wsm_ai_t('Le texte est vide.')];
        elseif ($n > $place) $out[] = ['niveau' => 'alerte', 'titre' => $nom, 'detail' => wsm_ai_t('Le texte a %d signes, la place en prend %d dans ce gabarit.', $n, $place)];
    }
    $url = $c['derniere']['qr_url'];
    if ($url === '') $out[] = ['niveau' => 'question', 'titre' => wsm_ai_t('Dernière page'), 'detail' => wsm_ai_t('Le QR code n\'a pas de lien.')];
    elseif (!str_starts_with(strtolower($url), 'https://')) $out[] = ['niveau' => 'alerte', 'titre' => wsm_ai_t('Dernière page'), 'detail' => wsm_ai_t('Le lien du QR code doit commencer par https://.')];
    if (!$out) $out[] = ['niveau' => 'ok', 'titre' => wsm_ai_t('Les 4 pages de la marque'), 'detail' => wsm_ai_t('Prêtes à publier.')];
    return $out;
}

/** Les contrôles de la dernière version écrite d'une marque. */
function wsm_ai_charte_cat_controles(PDO $pdo, int $marqueId): array {
    return wsm_ai_charte_cat_controles_pour(wsm_ai_charte_cat_brouillon($pdo, $marqueId)['contenu']);
}

/**
 * Écrit la charte des catalogues : seulement un administrateur du propriétaire de la marque.
 * Un brouillon remplace le brouillon en cours (même version) ; sinon une version neuve.
 * Publier est refusé tant qu'un contrôle est en alerte.
 *
 * @return array{0:bool, 1:string, 2:int}
 */
function wsm_ai_charte_cat_ecrire(PDO $pdo, array $firma, array $membre, array $contenu, bool $publier): array {
    if (!wsm_ai_peut($membre, 'admin')) return [false, wsm_ai_t('Seuls le propriétaire et les administrateurs modifient la charte.'), 0];
    $marque = wsm_ai_marque_de($pdo, $firma);
    if (!$marque) return [false, wsm_ai_t('Ce compte n\'a pas de marque.'), 0];
    if (!wsm_ai_marque_proprietaire($marque, $firma)) return [false, wsm_ai_t('Seul le propriétaire de la marque modifie sa charte.'), 0];
    [$c, $err] = wsm_ai_charte_cat_normaliser($contenu);
    if ($c === null) return [false, $err, 0];
    // Une image de la charte paraît chez tous les franchisés : un média de portée « Marque » seulement.
    foreach ($c as $slot => $champs) {
        $im = (int) ($champs['media_id'] ?? 0);
        if ($im <= 0) continue;
        $md = wsm_ai_media($pdo, $im);
        if (!$md || $md['portee'] !== 'marque' || (int) $md['marque_id'] !== (int) $marque['id']) {
            return [false, wsm_ai_t('Une image de la charte doit être un média de la marque (portée « Marque » dans la Médiathèque) : les franchisés la voient aussi.'), 0];
        }
    }
    if ($publier) {
        $alertes = array_filter(wsm_ai_charte_cat_controles_pour($c), fn($x) => $x['niveau'] === 'alerte');
        if ($alertes) return [false, wsm_ai_t('À corriger avant de publier : %s', implode(' ', array_column($alertes, 'detail'))), 0];
    }
    $mid = (int) $marque['id'];
    $acteur = mb_substr((string) ($membre['email'] ?? ''), 0, 200);
    $now = wsm_ai_maintenant();
    $der = $pdo->prepare("SELECT id, version, publie FROM wsm_ai_charte_catalogues WHERE marque_id = ? ORDER BY version DESC LIMIT 1");
    $der->execute([$mid]);
    $d = $der->fetch(PDO::FETCH_ASSOC);
    $json = json_encode($c, JSON_UNESCAPED_UNICODE);
    if ($d && !(int) $d['publie']) {
        $v = (int) $d['version'];
        $pdo->prepare("UPDATE wsm_ai_charte_catalogues SET contenu_json = ?, publie = ?, publie_at = ?, updated_at = ?, updated_by = ? WHERE id = ?")
            ->execute([$json, $publier ? 1 : 0, $publier ? $now : null, $now, $acteur, (int) $d['id']]);
    } else {
        $v = $d ? (int) $d['version'] + 1 : 1;
        $pdo->prepare("INSERT INTO wsm_ai_charte_catalogues (marque_id, version, contenu_json, publie, publie_at, updated_at, updated_by) VALUES (?,?,?,?,?,?,?)")
            ->execute([$mid, $v, $json, $publier ? 1 : 0, $publier ? $now : null, $now, $acteur]);
    }
    wsm_ai_journal($pdo, (int) $firma['id'], $acteur, $publier ? 'charte_catalogues_publiee' : 'charte_catalogues_modifiee', $marque['nom'] . ' (v' . $v . ')');
    return [true, $publier ? wsm_ai_t('Charte des catalogues publiée (version %d).', $v) : wsm_ai_t('Brouillon enregistré (version %d).', $v), $v];
}

// ---------------------------------------------------------------------------
//  Les catalogues
// ---------------------------------------------------------------------------

/** Le poste de l'assistant commercial d'une entreprise (la ligne brute), ou null. */
function wsm_ai_cat_poste(PDO $pdo, int $firmaId): ?array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_postes WHERE firma_id = ? AND agent_kod = 'commercial' LIMIT 1");
    $st->execute([$firmaId]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Ce membre peut-il créer et modifier ('utiliser') ou changer l'état ('valider') des catalogues ? */
function wsm_ai_cat_peut(PDO $pdo, array $firma, array $membre, string $droit = 'utiliser'): bool {
    if ((int) ($membre['firma_id'] ?? 0) !== (int) ($firma['id'] ?? -1)) return false;
    $poste = wsm_ai_cat_poste($pdo, (int) $firma['id']);
    return $poste !== null && wsm_ai_peut($membre, $droit, $poste);
}

/**
 * Les produits choisis, dans l'ordre de la liste (catégorie, puis nom), au format du moteur,
 * et l'index de tous les produits de l'entreprise par id (inactifs compris).
 * @return array{0: list<array{id:int, categorie:string, gamme:string}>, 1: array<int, array>}
 */
function wsm_ai_cat_produits_moteur(PDO $pdo, int $firmaId, array $ids): array {
    $tous = [];
    foreach (wsm_ai_produits($pdo, $firmaId, false) as $p) $tous[$p['id']] = $p;
    $voulus = array_flip(array_map('intval', $ids));
    $moteur = [];
    foreach ($tous as $id => $p) {
        if (isset($voulus[$id])) $moteur[] = ['id' => $id, 'categorie' => $p['categorie'], 'gamme' => $p['gamme']];
    }
    return [$moteur, $tous];
}

/** Les pages d'un catalogue calculées ; avec une taille fixée, ajustées à elle (« Notre sélection » en dernier si la place manque). */
function wsm_ai_cat_calculer(array $moteur, array $gammes, int $tailleFixe, array $prefs = []): array {
    $a = wsm_ai_cat_pages_auto($moteur, $gammes, $prefs);
    if ($tailleFixe <= 0) return [$a['pages'], $a['taille']];
    $interieures = $tailleFixe - WSM_AI_CAT_MARQUE;
    $pages = array_values(array_filter($a['pages'], fn($p) => $p !== wsm_ai_cat_page(WSM_AI_CAT_VIDE)));
    if (count($pages) > $interieures) {
        $pages = array_slice($pages, 0, $interieures);
        $pages[$interieures - 1] = wsm_ai_cat_page(['layout' => 'liste']);
    }
    while (count($pages) < $interieures) $pages[] = wsm_ai_cat_page(WSM_AI_CAT_VIDE);
    return [$pages, $tailleFixe];
}

/**
 * Les réglages d'une catégorie (étape « Présentation »), normalisés. Seules les catégories
 * des produits choisis sont gardées ; la pleine page doit porter un produit de la catégorie.
 * @param array<string, array> $in
 * @param list<array{id:int, categorie:string}> $moteur
 */
function wsm_ai_cat_prefs(array $in, array $moteur): array {
    $parCat = [];
    foreach ($moteur as $p) $parCat[$p['categorie']][] = $p['id'];
    $out = [];
    foreach ($in as $cat => $x) {
        $cat = (string) $cat;
        if (!isset($parCat[$cat]) || !is_array($x)) continue;
        $pleine = (int) ($x['pleine'] ?? 0);
        $out[$cat] = [
            'layout' => in_array($x['layout'] ?? '', WSM_AI_CAT_MISES_CATEGORIE, true) ? $x['layout'] : 'grille',
            'template' => in_array($x['template'] ?? '', WSM_AI_CAT_GABARITS, true) ? $x['template'] : 'A',
            'header' => in_array($x['header'] ?? '', WSM_AI_CAT_ENTETES, true) ? $x['header'] : 'titre',
            'script' => !empty($x['script']), 'desc' => !empty($x['desc']),
            'pleine' => in_array($pleine, $parCat[$cat], true) ? $pleine : null,
        ];
    }
    return $out;
}

/**
 * Valide les champs d'entrée d'un catalogue, fusionnés sur `$base`.
 * Les produits, gammes et promotions qui ne sont pas à l'entreprise sont ignorés.
 * Renvoie [champs, ''] ou [null, erreur].
 */
function wsm_ai_cat_champs(PDO $pdo, int $firmaId, array $base, array $e): array {
    $c = array_replace($base, array_intersect_key($e, array_flip(['titre', 'format', 'source', 'langs', 'produits', 'gammes', 'promotions'])));
    $c['titre'] = mb_substr(trim((string) $c['titre']), 0, 160);
    if ($c['titre'] === '') return [null, wsm_ai_t('Le titre manque.')];
    if (!isset(WSM_AI_CAT_FORMATS[$c['format']])) return [null, wsm_ai_t('Format inconnu : A4 ou A5.')];
    if (!in_array($c['source'], ['choix', 'gamme'], true)) return [null, wsm_ai_t('Source inconnue.')];
    $c['langs'] = array_values(array_intersect(WSM_AI_CAT_LANGUES, array_map('strval', (array) $c['langs'])));
    if (!$c['langs']) return [null, wsm_ai_t('Choisissez au moins une langue.')];
    $prods = wsm_ai_produits($pdo, $firmaId, false);
    $connus = array_column($prods, 'id');
    $c['produits'] = array_values(array_intersect(array_unique(array_map('intval', (array) $c['produits'])), $connus));
    $gammesConnues = array_values(array_unique(array_filter(array_column($prods, 'gamme'))));
    $c['gammes'] = array_values(array_intersect(array_unique(array_map('strval', (array) $c['gammes'])), $gammesConnues));
    // Source « gamme » : les produits des gammes cochées, quand la source ou les gammes changent
    // (à la création, ou à l'étape 1) ; un choix fait ensuite à l'étape 2 n'est plus touché.
    $gammesAvant = array_values(array_map('strval', (array) $base['gammes']));
    if ($c['source'] === 'gamme' && !array_key_exists('produits', $e) && ($c['gammes'] !== $gammesAvant || $c['source'] !== $base['source'])) {
        $c['produits'] = array_values(array_column(array_filter($prods, fn($p) => $p['actif'] && in_array($p['gamme'], $c['gammes'], true)), 'id'));
    }
    $promos = array_column(wsm_ai_promotions_toutes($pdo, $firmaId), 'id');
    $c['promotions'] = array_values(array_intersect(array_unique(array_map('intval', (array) $c['promotions'])), $promos));
    return [$c, ''];
}

/**
 * Crée un catalogue. `$e = {titre, format, source, langs, produits, gammes, promotions, taille?, depuis?}`.
 * `depuis` : un catalogue de l'entreprise dont on reprend les pages et les produits.
 * @return array{0:bool, 1:string, 2:int}
 */
function wsm_ai_catalogue_creer(PDO $pdo, array $firma, array $membre, array $e): array {
    if (!wsm_ai_cat_peut($pdo, $firma, $membre)) return [false, wsm_ai_t('Vous n\'avez pas accès à l\'assistant commercial.'), 0];
    $fid = (int) $firma['id'];
    $base = ['titre' => '', 'format' => 'A4', 'source' => 'choix', 'langs' => ['fr'], 'produits' => [], 'gammes' => [], 'promotions' => []];
    $pages = null; $taille = 0; $fixe = false; $manuelles = false; $prefs = [];
    if (!empty($e['depuis'])) {
        $src = wsm_ai_catalogue($pdo, $fid, (int) $e['depuis']);
        if (!$src) return [false, wsm_ai_t('Catalogue introuvable.'), 0];
        $base = array_replace($base, ['format' => $src['format'], 'source' => $src['source'], 'langs' => $src['langs']], array_intersect_key($src['reglages'], $base));
        [$pages, $taille, $fixe, $manuelles, $prefs] = [$src['reglages']['pages'], $src['taille'], $src['taille_fixe'], !empty($src['reglages']['pages_manuelles']), $src['reglages']['categories']];
    }
    [$c, $err] = wsm_ai_cat_champs($pdo, $fid, $base, $e);
    if ($c === null) return [false, $err, 0];
    if (isset($e['taille']) && (int) $e['taille'] > 0) {
        if (!in_array((int) $e['taille'], WSM_AI_CAT_PAGES, true)) return [false, wsm_ai_t('Un catalogue a de 8 à 16 pages, par 2.'), 0];
        [$fixe, $taille, $pages] = [true, (int) $e['taille'], null];
    }
    if ($pages === null) {
        [$moteur] = wsm_ai_cat_produits_moteur($pdo, $fid, $c['produits']);
        [$pages, $taille] = wsm_ai_cat_calculer($moteur, $c['gammes'], $fixe ? $taille : 0, $prefs);
    }
    $marque = wsm_ai_marque_de($pdo, $firma);
    $reglages = ['produits' => $c['produits'], 'gammes' => $c['gammes'], 'promotions' => $c['promotions'], 'pages' => $pages, 'pages_manuelles' => $manuelles, 'categories' => $prefs];
    $now = wsm_ai_maintenant();
    $acteur = mb_substr((string) ($membre['email'] ?? ''), 0, 200);
    $pdo->prepare("INSERT INTO wsm_ai_catalogues (firma_id, marque_id, titre, support, format, taille, taille_fixe, source, langs_json, statut, reglages_json, created_at, updated_at, updated_by)
                   VALUES (?,?,?, 'catalogue', ?,?,?,?,?, 'brouillon', ?,?,?,?)")
        ->execute([$fid, (int) ($marque['id'] ?? 0), $c['titre'], $c['format'], $taille, $fixe ? 1 : 0, $c['source'], json_encode($c['langs']),
                   json_encode($reglages, JSON_UNESCAPED_UNICODE), $now, $now, $acteur]);
    $id = (int) $pdo->lastInsertId();
    wsm_ai_journal($pdo, $fid, $acteur, 'catalogue_cree', $c['titre'] . ' (#' . $id . ')');
    return [true, wsm_ai_t('Catalogue créé.'), $id];
}

/** Les catalogues d'une entreprise, du plus récent au plus ancien (sans les pages remplies). */
function wsm_ai_catalogues(PDO $pdo, int $firmaId): array {
    $st = $pdo->prepare("SELECT id, titre, support, format, taille, statut, updated_at, updated_by FROM wsm_ai_catalogues WHERE firma_id = ? ORDER BY updated_at DESC, id DESC");
    $st->execute([$firmaId]);
    return array_map(fn($r) => ['id' => (int) $r['id'], 'titre' => (string) $r['titre'], 'support' => (string) $r['support'], 'format' => (string) $r['format'],
        'taille' => (int) $r['taille'], 'statut' => (string) $r['statut'], 'updated_at' => (string) $r['updated_at'], 'updated_by' => (string) $r['updated_by']], $st->fetchAll(PDO::FETCH_ASSOC));
}

/** Un produit tel qu'une page le montre : sa ligne, son type, et le prix remisé s'il en a un. */
function wsm_ai_cat_item_produit(array $p, ?int $pct): array {
    $it = ['type' => 'produit'] + $p + ['prix_avant_cents' => null, 'remise_pct' => null];
    if ($pct) {
        $it['prix_avant_cents'] = $p['prix_cents'];
        $it['prix_cents'] = (int) round($p['prix_cents'] * (100 - $pct) / 100);
        $it['remise_pct'] = $pct;
    }
    return $it;
}

/**
 * Un catalogue de l'entreprise, décodé, avec ses pages remplies : pour chaque page du catalogue
 * entier (marque comprise) `{n, sorte, slot?, page?, items}`. Null s'il n'est pas à elle.
 */
function wsm_ai_catalogue(PDO $pdo, int $firmaId, int $id): ?array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_catalogues WHERE id = ? AND firma_id = ?");
    $st->execute([$id, $firmaId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) return null;
    $reg = json_decode((string) $r['reglages_json'], true) ?: [];
    $reg += ['produits' => [], 'gammes' => [], 'promotions' => [], 'pages' => [], 'pages_manuelles' => false, 'categories' => []];
    $reg['pages'] = array_values(array_map('wsm_ai_cat_page', (array) $reg['pages']));
    $taille = (int) $r['taille'];
    [$moteur, $tous] = wsm_ai_cat_produits_moteur($pdo, $firmaId, $reg['produits']);
    $fill = wsm_ai_cat_remplir($reg['pages'], $moteur);
    $restes = $fill['restes'];

    $promos = array_values(array_filter(wsm_ai_promotions_toutes($pdo, $firmaId), fn($p) => in_array($p['id'], $reg['promotions'], true)));
    $remises = [];
    foreach ($promos as $p) if ($p['type'] === 'remise') foreach ($p['produits'] as $pid) $remises[$pid] ??= $p['pct'];
    $items = [];
    foreach ($fill['items'] as $i => $ids) $items[$i] = array_map(fn($pid) => wsm_ai_cat_item_produit($tous[$pid], $remises[$pid] ?? null), $ids);
    // Un lot (bundle) : en tête de la page de la catégorie de son premier produit ; il y prend une case.
    // Sans page de sa catégorie : sur la première page qui porte un de ses produits. Sans aucune
    // place : il est nommé par un contrôle (lots_sans_place), jamais perdu en silence.
    $lotsSansPlace = [];
    foreach ($promos as $p) {
        if ($p['type'] !== 'bundle' || !$p['produits'] || !isset($tous[$p['produits'][0]])) continue;
        $cat = $tous[$p['produits'][0]]['categorie'];
        $ouvre = fn(array $pg) => wsm_ai_cat_capacite($pg) > 1 && !in_array($pg['layout'], WSM_AI_CAT_PRESENTATIONS, true);
        $at = null;
        foreach ($reg['pages'] as $i => $pg) {
            if ($pg['category'] === $cat && $ouvre($pg)) { $at = $i; break; }
        }
        if ($at === null) foreach ($reg['pages'] as $i => $pg) {
            if ($ouvre($pg) && array_intersect($fill['items'][$i] ?? [], $p['produits'])) { $at = $i; break; }
        }
        if ($at === null) { $lotsSansPlace[] = $p['libelle']; continue; }
        array_unshift($items[$at], ['type' => 'promo', 'id' => $p['id'], 'libelle' => $p['libelle'], 'prix_cents' => $p['prix_cents'],
            'prix_avant_cents' => $p['prix_avant_cents'], 'produits' => array_map(fn($pid) => $tous[$pid]['nom'] ?? '', $p['produits']), 'media_id' => $tous[$p['produits'][0]]['media_id']]);
        while (count($items[$at]) > wsm_ai_cat_capacite($reg['pages'][$at])) {
            $sorti = array_pop($items[$at]);
            if ($sorti['type'] === 'produit') $restes[] = $sorti['id'];
        }
    }

    $remplies = [];
    $slots = [1 => 'couverture', 2 => 'page2', $taille - 1 => 'avant_derniere', $taille => 'derniere'];
    for ($n = 1; $n <= $taille; $n++) {
        if (isset($slots[$n])) $remplies[] = ['n' => $n, 'sorte' => 'marque', 'slot' => $slots[$n], 'items' => []];
        else $remplies[] = ['n' => $n, 'sorte' => 'interieure', 'page' => $reg['pages'][$n - 3] ?? wsm_ai_cat_page(WSM_AI_CAT_VIDE), 'items' => $items[$n - 3] ?? []];
    }
    return [
        'id' => (int) $r['id'], 'firma_id' => (int) $r['firma_id'], 'marque_id' => (int) $r['marque_id'], 'titre' => (string) $r['titre'],
        'support' => (string) $r['support'], 'format' => (string) $r['format'], 'taille' => $taille, 'taille_fixe' => (bool) $r['taille_fixe'],
        'source' => (string) $r['source'], 'langs' => json_decode((string) $r['langs_json'], true) ?: ['fr'], 'statut' => (string) $r['statut'],
        'charte_version' => $r['charte_version'] !== null ? (int) $r['charte_version'] : null, 'reglages' => $reg,
        'pages_remplies' => $remplies, 'restes' => $restes, 'lots_sans_place' => $lotsSansPlace, 'promotions' => $promos,
        'created_at' => (string) $r['created_at'], 'updated_at' => (string) $r['updated_at'], 'updated_by' => (string) $r['updated_by'],
    ];
}

/**
 * Modifie un catalogue : les champs de `creer`, plus `pages` (les pages intérieures) et `repartir`.
 * `taille` : 0 repasse en calculé ; sinon la taille est fixée, et une réduction qui retirerait
 * une page non vide est refusée (le message nomme les pages). Un catalogue imprimé ne se modifie plus.
 * @return array{0:bool, 1:string}
 */
function wsm_ai_catalogue_maj(PDO $pdo, array $firma, array $membre, int $id, array $e): array {
    $fid = (int) $firma['id'];
    $cat = wsm_ai_catalogue($pdo, $fid, $id);
    if (!$cat) return [false, wsm_ai_t('Catalogue introuvable.')];
    if (!wsm_ai_cat_peut($pdo, $firma, $membre)) return [false, wsm_ai_t('Vous n\'avez pas accès à l\'assistant commercial.')];
    if ($cat['statut'] === 'imprime') return [false, wsm_ai_t('Un catalogue imprimé ne se modifie plus : créez-en un nouveau à partir de lui.')];
    $reg = $cat['reglages'];
    $base = ['titre' => $cat['titre'], 'format' => $cat['format'], 'source' => $cat['source'], 'langs' => $cat['langs'],
             'produits' => $reg['produits'], 'gammes' => $reg['gammes'], 'promotions' => $reg['promotions']];
    [$c, $err] = wsm_ai_cat_champs($pdo, $fid, $base, $e);
    if ($c === null) return [false, $err];
    $taille = $cat['taille']; $fixe = $cat['taille_fixe']; $pages = $reg['pages']; $manuelles = !empty($reg['pages_manuelles']);
    $repartir = !empty($e['repartir']);
    $contenuChange = $c['produits'] !== $reg['produits'] || $c['gammes'] !== $reg['gammes'];
    [$moteur] = wsm_ai_cat_produits_moteur($pdo, $fid, $c['produits']);
    $prefs = wsm_ai_cat_prefs((array) $reg['categories'], $moteur);
    if (array_key_exists('categories', $e) && is_array($e['categories'])) {
        // Une présentation changée se recalcule ; la même, renvoyée telle quelle (« Continuer »),
        // ne touche pas aux pages, ni à celles réglées à la main.
        $avant = $prefs;
        $prefs = array_replace($prefs, wsm_ai_cat_prefs($e['categories'], $moteur));
        if ($prefs != $avant) $repartir = true;
    }
    if (array_key_exists('taille', $e)) {
        $t = (int) $e['taille'];
        if ($t === 0) { $fixe = false; $repartir = true; }
        elseif ($t !== $taille) {
            try { $pages = wsm_ai_cat_redimensionner($pages, $t, $moteur); }
            catch (InvalidArgumentException $x) { return [false, $x->getMessage()]; }
            [$taille, $fixe] = [$t, true];
        } else $fixe = true;
    }
    if (array_key_exists('pages', $e)) {
        $nouvelles = array_values(array_map('wsm_ai_cat_page', array_filter((array) $e['pages'], 'is_array')));
        if (count($nouvelles) !== $taille - WSM_AI_CAT_MARQUE) return [false, wsm_ai_t('Le plan doit avoir %d pages intérieures.', $taille - WSM_AI_CAT_MARQUE)];
        [$pages, $manuelles] = [$nouvelles, true];
    } elseif ($repartir || ($contenuChange && !$manuelles)) {
        [$pages, $taille] = wsm_ai_cat_calculer($moteur, $c['gammes'], $fixe ? $taille : 0, $prefs);
        $manuelles = false;
    }
    $reglages = ['produits' => $c['produits'], 'gammes' => $c['gammes'], 'promotions' => $c['promotions'], 'pages' => $pages, 'pages_manuelles' => $manuelles, 'categories' => $prefs];
    $acteur = mb_substr((string) ($membre['email'] ?? ''), 0, 200);
    $pdo->prepare("UPDATE wsm_ai_catalogues SET titre = ?, format = ?, taille = ?, taille_fixe = ?, source = ?, langs_json = ?, reglages_json = ?,
                   statut = 'brouillon', updated_at = ?, updated_by = ? WHERE id = ? AND firma_id = ?")
        ->execute([$c['titre'], $c['format'], $taille, $fixe ? 1 : 0, $c['source'], json_encode($c['langs']), json_encode($reglages, JSON_UNESCAPED_UNICODE),
                   wsm_ai_maintenant(), $acteur, $id, $fid]);
    return [true, wsm_ai_t('Catalogue enregistré.')];
}

/**
 * Change l'état d'un catalogue (Brouillon, PDF prêt, Imprimé) : propriétaire, administrateur,
 * ou membre qui peut valider. « Imprimé » fige la version de la charte des catalogues.
 * @return array{0:bool, 1:string}
 */
function wsm_ai_catalogue_statut(PDO $pdo, array $firma, array $membre, int $id, string $statut): array {
    $fid = (int) $firma['id'];
    $cat = wsm_ai_catalogue($pdo, $fid, $id);
    if (!$cat) return [false, wsm_ai_t('Catalogue introuvable.')];
    if (!in_array($statut, WSM_AI_CAT_STATUTS, true)) return [false, wsm_ai_t('État inconnu.')];
    if (!wsm_ai_cat_peut($pdo, $firma, $membre, 'valider')) return [false, wsm_ai_t('Seuls le propriétaire, les administrateurs et les membres qui valident changent l\'état d\'un catalogue.')];
    $version = $cat['charte_version'];
    if ($statut === 'imprime') {
        $version = wsm_ai_charte_cat($pdo, $cat['marque_id'])['version'];
        if ($version === 0) return [false, wsm_ai_t('Publiez d\'abord la charte des catalogues.')];
    }
    $acteur = mb_substr((string) ($membre['email'] ?? ''), 0, 200);
    $pdo->prepare("UPDATE wsm_ai_catalogues SET statut = ?, charte_version = ?, updated_at = ?, updated_by = ? WHERE id = ? AND firma_id = ?")
        ->execute([$statut, $version, wsm_ai_maintenant(), $acteur, $id, $fid]);
    wsm_ai_journal($pdo, $fid, $acteur, 'catalogue_statut', $cat['titre'] . ' : ' . $statut);
    return [true, wsm_ai_t('État enregistré.')];
}

/** « 3, 5 et 9 » */
function wsm_ai_cat_liste(array $x): string {
    $x = array_values(array_map('strval', $x));
    if (count($x) < 2) return $x[0] ?? '';
    return implode(', ', array_slice($x, 0, -1)) . ' ' . wsm_ai_t('et') . ' ' . end($x);
}

/**
 * Les contrôles d'un catalogue lu (wsm_ai_catalogue), avant de l'imprimer.
 * @return list<array{niveau:string, titre:string, detail:string, pages:list<int>}>
 */
function wsm_ai_catalogue_controles(PDO $pdo, array $cat): array {
    $out = [];
    $ajoute = function (string $niveau, string $titre, string $detail, array $pages = []) use (&$out): void {
        $out[] = ['niveau' => $niveau, 'titre' => $titre, 'detail' => $detail, 'pages' => array_values(array_unique($pages))];
    };
    $jour = date('Y-m-d');
    $tous = [];
    foreach (wsm_ai_produits($pdo, (int) $cat['firma_id'], false) as $p) $tous[$p['id']] = $p;
    $vides = []; $sansPhoto = []; $retires = []; $echus = []; $sansPrix = []; $sansNl = [];
    foreach ($cat['pages_remplies'] as $pg) {
        if ($pg['sorte'] !== 'interieure') continue;
        if ($pg['items'] === [] && !in_array($pg['page']['layout'], [WSM_AI_CAT_LIBRE, 'presentation'], true)) $vides[] = $pg['n'];
        foreach ($pg['items'] as $it) {
            if ($it['type'] !== 'produit') continue;
            $n = $pg['n'];
            if (!$it['media_id']) $sansPhoto[$it['id']] = $n;
            if (!$it['actif']) $retires[$it['id']] = $n;
            if ($it['dispo_au'] !== null && $it['dispo_au'] < $jour) $echus[$it['id']] = $n;
            if ($it['prix_cents'] === 0) $sansPrix[$it['id']] = $n;
            if ($it['desc_fr'] !== '' && $it['desc_nl'] === '') $sansNl[$it['id']] = $n;
        }
    }
    $noms = fn(array $ids) => wsm_ai_cat_liste(array_map(fn($id) => $tous[$id]['nom'] ?? ('#' . $id), array_slice($ids, 0, 8))) . (count($ids) > 8 ? '…' : '');
    if ($cat['lots_sans_place'] ?? []) $ajoute('alerte', wsm_ai_t('Lots sans place'), wsm_ai_t('Aucune page ne porte les produits de : %s. Donnez une page à leur catégorie.', wsm_ai_cat_liste($cat['lots_sans_place'])));
    if ($cat['restes']) $ajoute('alerte', wsm_ai_t('Produits sans place'), wsm_ai_t('%d produit(s) sans place : %s. Ajoutez des pages ou passez des pages en liste.', count($cat['restes']), $noms($cat['restes'])));
    if ($retires) $ajoute('alerte', wsm_ai_t('Produits retirés de votre liste'), $noms(array_keys($retires)), array_values($retires));
    if ($echus) $ajoute('alerte', wsm_ai_t('Produits plus disponibles'), $noms(array_keys($echus)), array_values($echus));
    foreach ($cat['promotions'] as $p) {
        if ($p['au'] !== null && $p['au'] < $jour) $ajoute('alerte', wsm_ai_t('Promotion échue'), wsm_ai_t('« %s » a pris fin le %s.', $p['libelle'], $p['au']));
    }
    if (wsm_ai_charte_cat($pdo, (int) $cat['marque_id'])['version'] === 0) $ajoute('alerte', wsm_ai_t('Charte des catalogues'), wsm_ai_t('Les 4 pages de la marque ne sont pas publiées.'), [1, 2, $cat['taille'] - 1, $cat['taille']]);
    if (in_array('nl', $cat['langs'], true) && $sansNl) {
        $ajoute('alerte', wsm_ai_t('Descriptions en néerlandais'), wsm_ai_t('%d produit(s) sans description en néerlandais : %s. Rien n\'est imprimé à leur place, jamais le français.', count($sansNl), $noms(array_keys($sansNl))), array_values($sansNl));
    }
    if ($vides) $ajoute('question', wsm_ai_t('Pages vides'), (count($vides) === 1 ? wsm_ai_t('Page %s : rien ne la remplit. Changez sa mise en page ou répartissez automatiquement.', $vides[0]) : wsm_ai_t('Pages %s : rien ne les remplit. Changez leur mise en page ou répartissez automatiquement.', wsm_ai_cat_liste($vides))), $vides);
    if ($sansPhoto) $ajoute('question', wsm_ai_t('Produits sans photo'), wsm_ai_t('%d produit(s) : %s. Une illustration les remplace.', count($sansPhoto), $noms(array_keys($sansPhoto))), array_values($sansPhoto));
    if ($sansPrix) $ajoute('question', wsm_ai_t('Produits sans prix'), $noms(array_keys($sansPrix)), array_values($sansPrix));
    if (in_array($cat['taille'], WSM_AI_CAT_PAGES, true)) $ajoute('ok', wsm_ai_t('Nombre de pages'), wsm_ai_t('%d pages, par 2, entre 8 et 16.', $cat['taille']));
    return $out;
}
