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
    if (!wsm_table_exists($pdo, 'wsm_ai_charte_catalogues')) wsm_apply_schema($pdo);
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
    if ($url !== '' && (!preg_match('#^https?://[^\s<>"]+$#i', $url) || mb_strlen($url) > 300)) {
        return [null, wsm_ai_t('Le lien du QR code doit être une adresse web (https://…).')];
    }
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
