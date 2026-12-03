<?php
// L'envoi en morceaux : le script envoi.js découpe un fichier en morceaux de 1 Mo
// et les poste ici, un à un (action = ouvrir, morceau, finir). Réponses en JSON
// {ok, id | message, media_id}. POST seulement, jeton CSRF exigé, jamais public,
// jamais en accès support (lecture seule). Ni HTML ni redirection : une page
// qui n'a pas à passer par tr_head().
defined('TROOPER') || exit;

$repondre = function (int $code, array $json): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($json, JSON_UNESCAPED_UNICODE);
    exit;
};
$non = fn(int $code, string $msg): never => $repondre($code, ['ok' => false, 'message' => $msg]);

if (!tr_post()) { header('Allow: POST'); $non(405, t('Cette adresse ne reçoit que des envois.')); }
if (!$connecte) $non(401, t('Connectez-vous pour continuer.'));
if ($ctx['support'] !== null) $non(403, t('Accès support : lecture seule.'));
if (!$ctx['firma'] || !$ctx['membre']) $non(403, t('Choisissez d\'abord une entreprise.'));
if (!tr_csrf_ok()) $non(400, t('La page a expiré : recommencez.'));
if (!tr_admin($ctx)) $non(403, t('Cette page est réservée au propriétaire et aux administrateurs de l\'espace. Demandez-leur si vous en avez besoin.'));
$f = $ctx['firma']; $m = $ctx['membre'];
$id = tr_champ('id');

switch (tr_champ('action')) {
    case 'ouvrir':
        [$ok, $r] = wsm_ai_envoi_ouvrir($f, $m, tr_champ('nom'), (int) tr_champ('taille'), tr_champ('type'));
        $ok ? $repondre(200, ['ok' => true, 'id' => $r]) : $non(400, $r);
    case 'morceau':
        $x = $_FILES['morceau'] ?? [];
        if (!is_array($x) || !is_string($x['tmp_name'] ?? null) || (int) ($x['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($x['tmp_name'])) {
            $non(400, t('Le morceau n\'est pas arrivé : recommencez.'));
        }
        $index = ctype_digit(tr_champ('index')) ? (int) tr_champ('index') : -1;
        [$ok, $r] = wsm_ai_envoi_morceau($f, $m, $id, $index, $x['tmp_name']);
        $ok ? $repondre(200, ['ok' => true]) : $non(400, $r);
    case 'finir':
        $meta = [];
        foreach (array_merge(array_keys(WSM_AI_MEDIA_META), ['publie_le', 'expire_le', 'role', 'portee', 'magasin_id']) as $k) if (array_key_exists($k, $_POST)) $meta[$k] = tr_champ($k);
        [$ok, $r, $mediaId] = wsm_ai_envoi_finir($pdo, $f, $m, $id, $meta);
        if (!$ok) $non(400, $r);
        tr_flash($r);   // affiché sur la page où le script ramène
        $repondre(200, ['ok' => true, 'message' => $r, 'media_id' => $mediaId]);
    default:
        $non(400, t('Action inconnue.'));
}
