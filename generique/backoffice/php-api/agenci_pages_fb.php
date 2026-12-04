<?php
// ============================================================================
//  agenci_pages_fb.php, les PAGES FACEBOOK liées à une marque et à ses magasins
//  (Trooper), et le client de l'API Graph de Meta.
//
//  Le community manager du propriétaire d'une marque vérifie les posts de ces
//  pages contre la charte ; rien n'est supprimé sans validation humaine. Ce
//  fichier ne contient que la bibliothèque des pages : lier, délier, lire,
//  oublier, et l'appel Graph. Le jeton d'une page est chiffré en base
//  (wsm_ai_chiffrer) ; il ne sort que par wsm_ai_fb_page()['jeton_clair'],
//  pour le serveur, jamais dans une page, un journal ou un export.
//
//  Tous les appels sortants passent par wsm_ai_api_http (HTTPS, adresse
//  épinglée, réseaux privés refusés) : les tests le remplacent par
//  wsm_ai_api_transport.
//
//  Chargé par agenci.php (qui fournit wsm_ai_maintenant, wsm_ai_journal,
//  wsm_ai_peut, wsm_ai_t) et par agenci_marques.php (marques, magasins).
// ============================================================================
declare(strict_types=1);

const WSM_AI_FB_GRAPH = 'https://graph.facebook.com/v21.0';
const WSM_AI_FB_LOT = 25;               // posts vérifiés par tâche
const WSM_AI_FB_PREMIER = 100;          // posts lus au premier passage d'une page
const WSM_AI_FB_IMAGE_MAX = 5242880;    // 5 Mo, au plus, par image

/** Base d'avant les pages liées : crée les deux tables au besoin. */
function wsm_ai_fb_pret(PDO $pdo): void {
    if (!wsm_table_exists($pdo, 'wsm_ai_pages_fb') || !wsm_table_exists($pdo, 'wsm_ai_posts_fb')) wsm_apply_schema($pdo);
}

/**
 * Un appel à l'API Graph. Le jeton part dans l'en-tête Authorization, jamais
 * dans l'adresse. Renvoie ['code' => int, 'json' => ?array, 'erreur' => string] ;
 * l'erreur est le message de Meta, ou celui du transport ; '' si l'appel a réussi.
 */
function wsm_ai_fb_graph(string $methode, string $chemin, string $jeton, array $query = []): array {
    $url = WSM_AI_FB_GRAPH . '/' . ltrim($chemin, '/');
    if ($query) $url .= '?' . str_replace(['%2C', '%2c'], ',', http_build_query($query));
    [$code, $corps, $err] = wsm_ai_api_http(strtoupper($methode), $url, ['Authorization: Bearer ' . $jeton, 'Accept: application/json']);
    $code = (int) $code;
    $json = json_decode((string) $corps, true);
    $json = is_array($json) ? $json : null;
    $erreur = '';
    if ($code >= 400 || $code === 0) {
        $erreur = (string) ($json['error']['message'] ?? '');
        if ($erreur === '') $erreur = (string) $err;
        if ($erreur === '') $erreur = wsm_ai_t('Facebook a répondu par une erreur (code %d).', $code);
    } elseif ($err !== '') {
        $erreur = (string) $err;
    }
    return ['code' => $code, 'json' => $json, 'erreur' => $erreur];
}

/**
 * Ce membre peut-il lier la page de ce magasin (0 = la page de la marque) ?
 * Il doit être admin. La page de la marque : son client possède la marque.
 * Une page de magasin : le magasin est de la marque, et le client en est
 * l'exploitant, ou le propriétaire de la marque quand le magasin n'a pas
 * d'exploitant ou qu'il l'exploite lui-même. Renvoie [ok, message].
 */
function wsm_ai_fb_peut_lier(PDO $pdo, array $firma, array $membre, int $magasinId): array {
    if (!wsm_ai_peut($membre, 'admin')) return [false, wsm_ai_t('Seul un administrateur peut lier une page Facebook.')];
    $marque = wsm_ai_marque_de($pdo, $firma);
    if (!$marque) return [false, wsm_ai_t('Ce compte n\'a pas de marque.')];
    $proprio = wsm_ai_marque_proprietaire($marque, $firma);
    if ($magasinId === 0) {
        return $proprio ? [true, ''] : [false, wsm_ai_t('Seul le propriétaire de la marque lie la page de la marque.')];
    }
    $st = $pdo->prepare("SELECT firma_id FROM wsm_ai_magasins WHERE id = ? AND marque_id = ?");
    $st->execute([$magasinId, (int) $marque['id']]);
    $exploitant = $st->fetchColumn();
    if ($exploitant === false) return [false, wsm_ai_t('Magasin introuvable.')];
    $exploitant = (int) $exploitant;
    if ($exploitant === (int) $firma['id']) return [true, ''];
    if ($proprio && $exploitant === 0) return [true, ''];
    return [false, wsm_ai_t('Vous ne pouvez lier que la page d\'un magasin que vous exploitez.')];
}

/** Le nom d'un magasin pour le journal ; la marque pour 0. */
function wsm_ai_fb_cible_nom(PDO $pdo, array $marque, int $magasinId): string {
    if ($magasinId === 0) return (string) $marque['nom'];
    $st = $pdo->prepare("SELECT nom FROM wsm_ai_magasins WHERE id = ?");
    $st->execute([$magasinId]);
    return (string) ($st->fetchColumn() ?: ('#' . $magasinId));
}

/** Efface une page liée et les posts qu'on suivait pour elle. */
function wsm_ai_fb_effacer(PDO $pdo, int $pageRef): void {
    $pdo->prepare("DELETE FROM wsm_ai_posts_fb WHERE page_ref = ?")->execute([$pageRef]);
    $pdo->prepare("DELETE FROM wsm_ai_pages_fb WHERE id = ?")->execute([$pageRef]);
}

/**
 * Lie une page Facebook à la marque (magasin 0) ou à un magasin : teste le
 * jeton par GET /{page_id}?fields=id,name, puis l'enregistre chiffré. Un
 * client qui ne possède pas la marque doit donner son accord. Remplace la
 * page déjà liée à ce magasin (et oublie ses posts). Renvoie [ok, message].
 */
function wsm_ai_fb_lier(PDO $pdo, array $firma, array $membre, int $magasinId, string $pageId, string $jeton, bool $accord): array {
    [$ok, $msg] = wsm_ai_fb_peut_lier($pdo, $firma, $membre, $magasinId);
    if (!$ok) return [false, $msg];
    $marque = wsm_ai_marque_de($pdo, $firma);
    $proprio = wsm_ai_marque_proprietaire($marque, $firma);
    $pageId = trim($pageId);
    $jeton = trim($jeton);
    if (!preg_match('/^\d{1,30}$/', $pageId)) return [false, wsm_ai_t('L\'identifiant de la page Facebook est un nombre.')];
    if ($jeton === '' || strlen($jeton) > 500) return [false, wsm_ai_t('Le jeton d\'accès de la page est manquant ou trop long.')];
    if (!$proprio && !$accord) return [false, wsm_ai_t('Votre accord est nécessaire pour lier cette page.')];
    $r = wsm_ai_fb_graph('GET', '/' . $pageId, $jeton, ['fields' => 'id,name']);
    if ($r['erreur'] !== '' || $r['code'] >= 400 || !is_array($r['json'])) {
        return [false, wsm_ai_t('Facebook refuse cette page : %s', $r['erreur'] !== '' ? $r['erreur'] : wsm_ai_t('réponse illisible.'))];
    }
    $nom = mb_substr(trim((string) ($r['json']['name'] ?? '')), 0, 200);
    if ($nom === '') $nom = $pageId;
    $mid = (int) $marque['id'];
    $now = wsm_ai_maintenant();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT id FROM wsm_ai_pages_fb WHERE marque_id = ? AND magasin_id = ?");
        $st->execute([$mid, $magasinId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) ?: [] as $ancien) wsm_ai_fb_effacer($pdo, (int) $ancien);
        $pdo->prepare("INSERT INTO wsm_ai_pages_fb (marque_id, magasin_id, firma_id, page_id, nom, jeton, statut, erreur, accord_at, accord_par, created_at, updated_at)
                       VALUES (?,?,?,?,?,?, 'ok', '', ?,?,?,?)")
            ->execute([$mid, $magasinId, (int) $firma['id'], $pageId, $nom, wsm_ai_chiffrer($jeton), $proprio ? null : $now, $proprio ? '' : (string) ($membre['email'] ?? ''), $now, $now]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('wsm_ai_fb_lier : client ' . (int) $firma['id'] . ' : ' . $e->getMessage());
        return [false, wsm_ai_t('La page n\'a pas pu être liée : rien n\'a changé.')];
    }
    wsm_ai_journal($pdo, (int) $firma['id'], (string) ($membre['email'] ?? ''), 'fb_page_liee', $nom . ' (' . $pageId . '), ' . wsm_ai_fb_cible_nom($pdo, $marque, $magasinId));
    return [true, wsm_ai_t('La page %s est liée.', $nom)];
}

/**
 * Délie la page de ce magasin (0 = la marque), avec les posts suivis. Les
 * droits de wsm_ai_fb_peut_lier ; le propriétaire de la marque (admin) peut
 * en plus délier la page de n'importe quel magasin de sa marque.
 */
function wsm_ai_fb_delier(PDO $pdo, array $firma, array $membre, int $magasinId): array {
    [$ok, $msg] = wsm_ai_fb_peut_lier($pdo, $firma, $membre, $magasinId);
    if (!$ok) {
        $marque = wsm_ai_marque_de($pdo, $firma);
        if (!$marque || !wsm_ai_peut($membre, 'admin') || !wsm_ai_marque_proprietaire($marque, $firma)) return [false, $msg];
        $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_magasins WHERE id = ? AND marque_id = ?");
        $st->execute([$magasinId, (int) $marque['id']]);
        if ((int) $st->fetchColumn() === 0) return [false, $msg];
    }
    $marque = wsm_ai_marque_de($pdo, $firma);
    $st = $pdo->prepare("SELECT id, nom, page_id FROM wsm_ai_pages_fb WHERE marque_id = ? AND magasin_id = ?");
    $st->execute([(int) $marque['id'], $magasinId]);
    $l = $st->fetch();
    if (!$l) return [false, wsm_ai_t('Aucune page n\'est liée ici.')];
    $pdo->beginTransaction();
    try {
        wsm_ai_fb_effacer($pdo, (int) $l['id']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('wsm_ai_fb_delier : ' . $e->getMessage());
        return [false, wsm_ai_t('La page n\'a pas pu être déliée : rien n\'a changé.')];
    }
    wsm_ai_journal($pdo, (int) $firma['id'], (string) ($membre['email'] ?? ''), 'fb_page_deliee', $l['nom'] . ' (' . $l['page_id'] . '), ' . wsm_ai_fb_cible_nom($pdo, $marque, $magasinId));
    return [true, wsm_ai_t('La page %s est déliée.', $l['nom'])];
}

/** Les pages liées de la marque, SANS le jeton, chacune avec le nom de son magasin (vide pour la page de la marque). */
function wsm_ai_fb_pages(PDO $pdo, int $marqueId): array {
    $st = $pdo->prepare("SELECT p.id, p.marque_id, p.magasin_id, p.firma_id, p.page_id, p.nom, p.statut, p.erreur, p.accord_at, p.accord_par, p.dernier_passage_at,
                                p.created_at, p.updated_at, COALESCE(m.nom, '') AS magasin_nom
                         FROM wsm_ai_pages_fb p LEFT JOIN wsm_ai_magasins m ON m.id = p.magasin_id
                         WHERE p.marque_id = ? ORDER BY p.magasin_id, p.id");
    $st->execute([$marqueId]);
    return $st->fetchAll() ?: [];
}

/** Une page de la marque avec son jeton déchiffré (jeton_clair). USAGE SERVEUR SEULEMENT : ne jamais renvoyer cette ligne au navigateur. */
function wsm_ai_fb_page(PDO $pdo, int $marqueId, int $pageRef): ?array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_pages_fb WHERE id = ? AND marque_id = ?");
    $st->execute([$pageRef, $marqueId]);
    $l = $st->fetch();
    if (!$l) return null;
    $l['jeton_clair'] = (string) (wsm_ai_dechiffrer((string) $l['jeton']) ?? '');
    unset($l['jeton']);
    return $l;
}

/** Efface les pages liées par ce client et leurs posts suivis (détachement, purge). Renvoie le nombre de pages effacées. */
function wsm_ai_fb_oublier_client(PDO $pdo, int $firmaId): int {
    $pdo->prepare("DELETE FROM wsm_ai_posts_fb WHERE page_ref IN (SELECT id FROM wsm_ai_pages_fb WHERE firma_id = ?)")->execute([$firmaId]);
    $st = $pdo->prepare("DELETE FROM wsm_ai_pages_fb WHERE firma_id = ?");
    $st->execute([$firmaId]);
    return $st->rowCount();
}

/** Efface la page liée à ce magasin de la marque (0 = la marque) et ses posts suivis ; à appeler dans la transaction de l'appelant. Renvoie le nombre de pages effacées. */
function wsm_ai_fb_oublier_magasin(PDO $pdo, int $marqueId, int $magasinId): int {
    $pdo->prepare("DELETE FROM wsm_ai_posts_fb WHERE page_ref IN (SELECT id FROM wsm_ai_pages_fb WHERE marque_id = ? AND magasin_id = ?)")->execute([$marqueId, $magasinId]);
    $st = $pdo->prepare("DELETE FROM wsm_ai_pages_fb WHERE marque_id = ? AND magasin_id = ?");
    $st->execute([$marqueId, $magasinId]);
    return $st->rowCount();
}

/** Efface les pages liées aux magasins de la marque que ce client exploite (quel que soit celui qui les a liées), et leurs posts suivis. */
function wsm_ai_fb_oublier_exploitant(PDO $pdo, int $marqueId, int $firmaId): int {
    $sel = "SELECT id FROM wsm_ai_magasins WHERE marque_id = ? AND firma_id = ?";
    $pdo->prepare("DELETE FROM wsm_ai_posts_fb WHERE page_ref IN (SELECT id FROM wsm_ai_pages_fb WHERE marque_id = ? AND magasin_id IN ($sel))")->execute([$marqueId, $marqueId, $firmaId]);
    $st = $pdo->prepare("DELETE FROM wsm_ai_pages_fb WHERE marque_id = ? AND magasin_id IN ($sel)");
    $st->execute([$marqueId, $marqueId, $firmaId]);
    return $st->rowCount();
}
