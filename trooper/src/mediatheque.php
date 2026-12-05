<?php
// ============================================================================
//  La Médiathèque de l'ERP (TFBuddy), en LECTURE (03/12/2026, Sam colle la documentation « Mediateka » de l'ERP pendant
//  une annonce de fermeture : les photos du réseau pour les affiches et les visuels).
//
//  Deux routes seulement, celles des matériaux ACTIFS (« la liste et l'aperçu demandent un jeton d'accès ») :
//      GET /media-library               la liste (et ses tags)
//      GET /media-library/{id}/preview  un lien signé d'aperçu
//  Jamais /admin/media-library (dépôt, archive, tags, studio : zone NETWORK, écriture) : Troop ne range rien dans l'ERP.
//  Le jeton : celui de la personne dans l'ERP (tr_erp_jeton_moi, ses droits), seulement. Depuis le lot 3, la connexion
//  est un code SMS et ne garde aucun jeton de l'ERP : la Médiathèque attend le protocole TF Buddy (lot 5 ; l'outil est
//  déclaré pour la connexion tfbuddy, TR_OUTILS_CONNEXION de src/connexions.php : mediatheque_erp → tfbuddy, jamais
//  proposé d'ici là). Jamais montré à Claude.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les jetons à essayer, dans l'ordre : [jeton, d'où il vient]. Celui de la personne dans l'ERP, seulement (aucun avant
 *  le protocole TF Buddy). */
function tr_mediatheque_jetons(): array {
    $out = [];
    try { $j = tr_erp_jeton_moi(); if ($j !== '') $out[] = [$j, 'session']; } catch (Throwable $e) { /* pas de session */ }
    return $out;
}

/** GET sur la Médiathèque : [code, corps]. Lève si aucun jeton. */
function tr_mediatheque_get(string $chemin, array $params = []): array {
    if (!preg_match('#^/media-library(/[A-Za-z0-9_-]{1,64}/preview)?$#', $chemin)) throw new InvalidArgumentException('route de la Médiathèque refusée');
    $jetons = tr_mediatheque_jetons();
    if (!$jetons) throw new RuntimeException("pas de jeton de l'ERP pour toi (la Médiathèque de TF Buddy reviendra avec le protocole TF Buddy)");
    $q = $params ? '?' . http_build_query(array_map('strval', $params)) : '';
    $r = [0, []];
    foreach ($jetons as [$j]) {
        $r = tr_erp_http('GET', $chemin . $q, null, $j);
        if ($r[0] !== 401 && $r[0] !== 403) return $r;
    }
    return $r;
}

/** Le lien signé d'aperçu d'un matériau (la première adresse http(s) de la réponse, ses clés d'URL d'abord). */
function tr_mediatheque_url(string $id): string {
    if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) throw new InvalidArgumentException("matériau inconnu : $id");
    [$code, $b] = tr_mediatheque_get("/media-library/$id/preview");
    if ($code !== 200) throw new InvalidArgumentException("Médiathèque de l'ERP : matériau $id illisible (HTTP $code)");
    $trouver = function ($v) use (&$trouver): string {
        if (is_string($v)) return preg_match('#^https?://\S+$#', $v) ? $v : '';
        if (!is_array($v)) return '';
        foreach (['url', 'signedUrl', 'signed_url', 'previewUrl', 'preview_url', 'link', 'href'] as $k) if (isset($v[$k]) && ($u = $trouver($v[$k])) !== '') return $u;
        foreach ($v as $x) if (($u = $trouver($x)) !== '') return $u;
        return '';
    };
    $u = $trouver($b);
    if ($u === '') throw new InvalidArgumentException("Médiathèque de l'ERP : pas de lien d'aperçu pour $id");
    return $u;
}

/** L'outil mediatheque_erp : la liste (filtres de l'ERP passés tels quels), ou le lien d'aperçu d'un matériau. */
function tr_mediatheque_lire(array $in): array {
    try {
        $id = trim((string) ($in['id'] ?? ''));
        if ($id !== '') return ["Lien signé d'aperçu (temporaire) du matériau $id : " . tr_mediatheque_url($id) . "\nDans un visuel ou une affiche : <image href=\"erp-media:$id\" …/>.", false];
        $p = array_filter(array_map('strval', (array) ($in['parametres'] ?? [])), fn($v) => $v !== '');
        [$code, $b] = tr_mediatheque_get('/media-library', $p);
        return ["HTTP $code\n" . tr_couper(tr_sans_secret((string) json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), TR_SORTIE_MAX), $code >= 400];
    } catch (Throwable $e) { return ['Médiathèque de l\'ERP : ' . tr_sans_secret($e->getMessage()), true]; }
}
