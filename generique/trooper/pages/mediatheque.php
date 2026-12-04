<?php
// La médiathèque : photos, vidéos, documents et logos, rangés pour toute la
// marque (son propriétaire), pour l'entreprise ou pour un de ses magasins.
// Les droits se jouent dans agenci_medias.php (dépôt, modification,
// suppression, visibilité) ; la page ne propose que ce qui serait accepté.
// Les fichiers ne sortent que par la page « media », après contrôle.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma']; $m = $ctx['membre'];
$marque = wsm_ai_marque_de($pdo, $f);
if (!$marque) {
    tr_head(t('Médiathèque'), $ctx, 'mediatheque');
    echo tr_vide(t('Aucune marque'), t('Cet espace n\'est rattaché à aucune marque pour le moment. Contactez le support Trooper.'));
    tr_foot();
    exit;
}
$proprio = wsm_ai_marque_proprietaire($marque, $f);
$magasins = wsm_ai_magasins($pdo, $f);                 // ceux que l'on voit (tous ceux de la marque pour son propriétaire)
$nomsMagasins = array_column($magasins, 'nom', 'id');
$miens = array_values(array_filter($magasins, fn($x) => (int) $x['firma_id'] === (int) $f['id']));   // ceux où l'on dépose
$portees = WSM_AI_PORTEES;
if (!$proprio) unset($portees['marque']);
if (!$miens) unset($portees['magasin']);

// Les filtres (GET) : seules les valeurs connues passent.
$g = fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
$filtres = [];
if (isset(WSM_AI_PORTEES[$g('portee')])) $filtres['portee'] = $g('portee');
if (isset(WSM_AI_MEDIA_TYPES[$g('type')])) $filtres['type'] = $g('type');
if (ctype_digit($g('magasin_id')) && isset($nomsMagasins[(int) $g('magasin_id')])) $filtres['magasin_id'] = $g('magasin_id');
if ($g('q') !== '') $filtres['q'] = mb_substr($g('q'), 0, 100);
$edit = ctype_digit($g('m')) ? (int) $g('m') : 0;

if (tr_post()) {
    $meta = [];
    foreach (array_merge(array_keys(WSM_AI_MEDIA_META), ['publie_le', 'expire_le', 'role']) as $k) if (array_key_exists($k, $_POST)) $meta[$k] = tr_champ($k);
    if (isset($_POST['supprimer'])) {
        [$ok, $msg] = wsm_ai_media_supprimer($pdo, $f, $m, (int) tr_champ('supprimer'));
        tr_aller('mediatheque', $filtres, $msg, $ok ? 'ok' : 'err');
    }
    if (isset($_POST['modifier'])) {
        $id = (int) tr_champ('modifier');
        [$ok, $msg] = wsm_ai_media_modifier($pdo, $f, $m, $id, $meta);
        if ($ok) tr_aller('mediatheque', $filtres, $msg);
        tr_flash($msg, 'err');
        $edit = $id;
    } else {
        $fichier = $_FILES['fichier'] ?? [];
        if (!is_array($fichier) || !is_string($fichier['name'] ?? '')) $fichier = [];   // « fichier[] » : un seul fichier à la fois
        [$ok, $msg] = wsm_ai_media_ajouter($pdo, $f, $m, $fichier, $meta + ['type' => tr_champ('type'), 'portee' => tr_champ('portee'), 'magasin_id' => tr_champ('magasin_id')]);
        if ($ok) tr_aller('mediatheque', $filtres, $msg);
        tr_flash($msg, 'err');
    }
}

$medias = wsm_ai_medias($pdo, $f, $filtres);
$enEdition = null;
foreach ($medias as $x) if ((int) $x['id'] === $edit && $x['modifiable']) $enEdition = $x;
$aujourdhui = (new DateTime('now', new DateTimeZone((string) ($f['fuseau'] ?? '') ?: 'Europe/Paris')))->format('Y-m-d');

// Ce que le serveur accepte en un envoi (upload_max_filesize, post_max_size), en octets.
$octets = function (string $v): int {
    $v = trim($v);
    $n = (int) $v;
    return match (strtolower(substr($v, -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
};
$limites = array_filter([$octets((string) ini_get('upload_max_filesize')), $octets((string) ini_get('post_max_size'))], fn($x) => $x > 0);
$serveur = $limites ? min($limites) : 0;

/** Les champs de détail, communs à l'envoi et à la modification. $v(clé, défaut) : la valeur échappée. */
$details = function (callable $v): string {
    $langue = html_entity_decode($v('langue'), ENT_QUOTES, 'UTF-8');
    ob_start(); ?>
      <div class="deux">
        <label><?= e(t('Mots-clés')) ?> <input type="text" name="mots_cles" maxlength="500" placeholder="<?= e(t('Ex. : vitrine, hiver, nouveauté')) ?>" value="<?= $v('mots_cles') ?>"></label>
        <label><?= e(t('Occasion')) ?> <input type="text" name="occasion" maxlength="100" placeholder="<?= e(t('Ex. : Noël, soldes, ouverture')) ?>" value="<?= $v('occasion') ?>"></label>
        <label><?= e(t('Produit')) ?> <input type="text" name="produit" maxlength="200" value="<?= $v('produit') ?>"></label>
        <label><?= e(t('Langue')) ?> <select name="langue">
          <option value=""><?= e(t('Toutes les langues')) ?></option>
          <?php foreach (WSM_AI_LANGUES + ($langue !== '' && !isset(WSM_AI_LANGUES[$langue]) ? [$langue => strtoupper($langue)] : []) as $c => $nom): ?>
            <option value="<?= e($c) ?>" lang="<?= e($c) ?>"<?= $c === $langue ? ' selected' : '' ?>><?= e($nom) ?></option>
          <?php endforeach; ?>
        </select></label>
        <label><?= e(t('Publié à partir du')) ?> <input type="date" name="publie_le" value="<?= $v('publie_le') ?>"></label>
        <label><?= e(t('Expire le')) ?> <input type="date" name="expire_le" value="<?= $v('expire_le') ?>"></label>
        <label><?= e(t('Crédit')) ?> <input type="text" name="credit" maxlength="200" placeholder="<?= e(t('Ex. : photo Studio Martin')) ?>" value="<?= $v('credit') ?>"></label>
        <label><?= e(t('Droits d\'usage')) ?> <input type="text" name="droits" maxlength="300" placeholder="<?= e(t('Ex. : réseaux sociaux, jusqu\'à fin 2027')) ?>" value="<?= $v('droits') ?>"></label>
      </div>
    <?php return (string) ob_get_clean();
};

/** La vignette d'un média : l'image elle-même (paresseuse, proportion fixe), une icône pour un document ou une vidéo. */
$vignette = function (array $x, bool $lien = true): string {
    $url = tr_url('media', ['id' => (int) $x['id']]);
    $classe = 'media-vignette' . ($x['type'] === 'logo' ? ' logo' : '') . ($x['role'] === 'logo_fonce' ? ' fonce' : '');
    if (in_array($x['type'], ['document', 'video', 'typographie'], true)) {
        $icone = $x['type'] === 'typographie'
            ? '<svg viewBox="0 0 24 24" width="30" height="30" aria-hidden="true"><path d="M3.5 19 9 5l5.5 14M5.4 14.5h7.2M15.5 19l3-7.5 3 7.5M16.6 16.8h3.8" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>'
            : ($x['type'] === 'video'
            ? '<svg viewBox="0 0 24 24" width="30" height="30" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="3" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M10 9.2v5.6l4.8-2.8z" fill="currentColor"/></svg>'
            : '<svg viewBox="0 0 24 24" width="30" height="30" aria-hidden="true"><path d="M7 3h7l5 5v11a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="M14 3v5h5M8.5 13h7M8.5 16.5h5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>');
        $dedans = '<span class="media-icone">' . $icone . '<span>' . e(t(WSM_AI_MEDIA_TYPES[$x['type']])) . '</span></span>';
        $classe .= ' icone';
    } else {
        $dedans = '<img src="' . e($url) . '" loading="lazy" decoding="async" width="320" height="240" alt="' . e($x['alt'] !== '' ? $x['alt'] : $x['titre']) . '">';
    }
    if (!$lien) return '<span class="' . $classe . '">' . $dedans . '</span>';
    $telecharge = in_array($x['type'], ['document', 'typographie'], true);
    $titre = $telecharge ? t('Télécharger %s', $x['titre']) : t('Ouvrir %s', $x['titre']);
    return '<a class="' . $classe . '" href="' . e($url) . '"' . ($telecharge ? '' : ' target="_blank" rel="noopener"') . ' title="' . e($titre) . '">' . $dedans . '</a>';
};

$mo = intdiv(WSM_AI_MEDIA_MAX['photo'], 1048576);
tr_head(t('Médiathèque'), $ctx, 'mediatheque');
?>
<h1><?= e(t('Médiathèque')) ?></h1>
<p class="intro"><?= e($proprio ? t('Photos, vidéos, documents et logos de la marque %s. Ce que vous rangez pour toute la marque sert à vos agents et à ceux de vos franchisés.', $marque['nom'])
                             : t('Les médias de la marque %s, à consulter, et les vôtres. Ceux de votre entreprise ne sont vus que par vous ; ceux d\'un magasin, aussi par le propriétaire de la marque.', $marque['nom'])) ?></p>
<div class="mediatheque<?= $enEdition ? ' sans-envoi' : '' ?>">
<?php if (!$enEdition): ?>
  <section class="carte envoi">
    <h2><?= e(t('Ajouter un média')) ?></h2>
    <?php $type = tr_val('type', 'photo'); $portee = tr_val('portee', isset($portees['client']) ? 'client' : (string) array_key_first($portees)); $plus = false;
          foreach (['mots_cles', 'occasion', 'produit', 'langue', 'publie_le', 'expire_le', 'credit', 'droits'] as $k) $plus = $plus || tr_val($k) !== ''; ?>
    <form method="post" enctype="multipart/form-data" class="pile" id="envoi" data-media data-envoi="<?= e(tr_url('envoi')) ?>" data-retour="<?= e(tr_url('mediatheque', $filtres)) ?>"
          data-t-progres="<?= e(t('Envoi en cours : %s', '{n} %')) ?>" data-t-fin="<?= e(t('Assemblage et contrôle du fichier…')) ?>"
          data-t-erreur="<?= e(t('L\'envoi a échoué : vérifiez votre connexion, puis recommencez.')) ?>"><?= tr_csrf_field() ?>
      <label><?= e(t('Fichier')) ?> <?= tr_champ_fichier('fichier', 'image/jpeg,image/png,image/webp,image/gif,application/pdf,video/mp4,.ttf,.otf,.woff2' . (wsm_ai_media_svg_dispo() ? ',image/svg+xml' : ''), true) ?>
        <small><?= e(t('Photo, logo ou illustration : JPEG, PNG, WebP ou GIF, %d Mo au plus. Document : PDF, %d Mo. Vidéo : MP4, %d Mo. Typographie : TTF, OTF ou WOFF2, %d Mo.', $mo, intdiv(WSM_AI_MEDIA_MAX['document'], 1048576), intdiv(WSM_AI_MEDIA_MAX['video'], 1048576), intdiv(WSM_AI_MEDIA_MAX['typographie'], 1048576))) ?>
          <?php if (wsm_ai_media_svg_dispo()): ?><?= e(t('Une illustration SVG est convertie en PNG.')) ?><?php endif; ?>
          <?php if ($serveur > 0 && $serveur < WSM_AI_MEDIA_MAX['video']): ?><noscript><?= e(t('Ce serveur accepte %d Mo au plus par envoi.', max(1, intdiv($serveur, 1048576)))) ?></noscript><?php endif; ?></small></label>
      <div class="deux">
        <label><?= e(t('Type')) ?> <select name="type">
          <?php foreach (WSM_AI_MEDIA_TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === $type ? ' selected' : '' ?>><?= e(t($l)) ?></option><?php endforeach; ?>
        </select></label>
        <label><?= e(t('Portée')) ?> <select name="portee">
          <?php foreach ($portees as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === $portee ? ' selected' : '' ?>><?= e(t($l)) ?></option><?php endforeach; ?>
        </select></label>
      </div>
      <?php if ($miens): $choisi = tr_val('magasin_id'); ?>
      <label data-si-portee="magasin"><?= e(t('Magasin')) ?> <select name="magasin_id">
        <?php foreach ($miens as $x): ?><option value="<?= (int) $x['id'] ?>"<?= (string) $x['id'] === $choisi ? ' selected' : '' ?>><?= e($x['nom']) ?></option><?php endforeach; ?>
      </select></label>
      <?php endif; ?>
      <?php if ($proprio): $role = tr_val('role'); ?>
      <label data-si-logo><?= e(t('Rôle du logo')) ?> <select name="role">
        <option value=""><?= e(t('Aucun rôle')) ?></option>
        <?php foreach (WSM_AI_LOGO_ROLES as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === $role ? ' selected' : '' ?>><?= e(t($l)) ?></option><?php endforeach; ?>
      </select><small><?= e(t('Un seul logo par rôle : le nouveau remplace l\'ancien sur la page Marque.')) ?></small><small><?= e(t('Pour les e-mails, déposez aussi votre logo en PNG.')) ?></small></label>
      <?php endif; ?>
      <label><?= e(t('Titre')) ?> <input type="text" name="titre" maxlength="200" placeholder="<?= e(t('À défaut, le nom du fichier')) ?>" value="<?= tr_val('titre') ?>"></label>
      <label><?= e(t('Texte alternatif')) ?> <input type="text" name="alt" maxlength="300" value="<?= tr_val('alt') ?>"><small><?= e(t('Ce que montre l\'image, pour qui ne la voit pas.')) ?></small></label>
      <details class="plus"<?= $plus ? ' open' : '' ?>><summary><?= e(t('Plus de détails')) ?></summary>
        <?= $details(fn(string $k) => tr_val($k)) ?>
      </details>
      <div><button class="btn primaire" type="submit"><?= e(t('Envoyer')) ?></button></div>
    </form>
  </section>
<?php endif; ?>
  <div class="liste-medias">
    <form method="get" class="filtres" role="search"><input type="hidden" name="p" value="mediatheque">
      <input type="search" name="q" maxlength="100" placeholder="<?= e(t('Rechercher')) ?>" aria-label="<?= e(t('Rechercher')) ?>" value="<?= e($filtres['q'] ?? '') ?>">
      <select name="type" aria-label="<?= e(t('Type')) ?>"><option value=""><?= e(t('Tous les types')) ?></option>
        <?php foreach (WSM_AI_MEDIA_TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === ($filtres['type'] ?? '') ? ' selected' : '' ?>><?= e(t($l)) ?></option><?php endforeach; ?></select>
      <select name="portee" aria-label="<?= e(t('Portée')) ?>"><option value=""><?= e(t('Toutes les portées')) ?></option>
        <?php foreach (WSM_AI_PORTEES as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === ($filtres['portee'] ?? '') ? ' selected' : '' ?>><?= e(t($l)) ?></option><?php endforeach; ?></select>
      <?php if ($magasins): ?>
      <select name="magasin_id" aria-label="<?= e(t('Magasin')) ?>"><option value=""><?= e(t('Tous les magasins')) ?></option>
        <?php foreach ($magasins as $x): ?><option value="<?= (int) $x['id'] ?>"<?= (string) $x['id'] === ($filtres['magasin_id'] ?? '') ? ' selected' : '' ?>><?= e($x['nom']) ?></option><?php endforeach; ?></select>
      <?php endif; ?>
      <button class="btn" type="submit"><?= e(t('Filtrer')) ?></button>
      <?php if ($filtres): ?><a class="petit" href="<?= e(tr_url('mediatheque')) ?>"><?= e(t('Effacer les filtres')) ?></a><?php endif; ?>
    </form>
    <?php if (!$medias): ?>
      <?= $filtres ? '<p class="doux">' . e(t('Aucun média ne correspond à ces filtres.')) . '</p>'
                   : tr_vide(t('Aucun média'), t('Ajoutez une photo, un logo, une vidéo ou un document : vos agents pourront s\'en servir.')) ?>
    <?php else: ?>
    <p class="doux petit"><?= e(tn(count($medias), '%d média', '%d médias')) ?></p>
    <ul class="grille-medias">
    <?php foreach ($medias as $x):
        $lieu = t(WSM_AI_PORTEES[$x['portee']] ?? $x['portee']) . ($x['portee'] === 'magasin' && isset($nomsMagasins[(int) $x['magasin_id']]) ? ' · ' . $nomsMagasins[(int) $x['magasin_id']] : '');
        if ($enEdition && (int) $x['id'] === (int) $enEdition['id']):
            $v = fn(string $k) => tr_val($k, (string) ($x[$k] ?? '')); ?>
      <li class="media-edition" id="media-<?= (int) $x['id'] ?>">
        <?= $vignette($x, false) ?>
        <form method="post" class="pile"><?= tr_csrf_field() ?><input type="hidden" name="modifier" value="<?= (int) $x['id'] ?>">
          <h2><?= e(t('Modifier « %s »', $x['titre'])) ?></h2>
          <p class="doux petit"><?= e(t(WSM_AI_MEDIA_TYPES[$x['type']] ?? $x['type'])) ?> · <?= e($lieu) ?></p>
          <div class="deux">
            <label><?= e(t('Titre')) ?> <input type="text" name="titre" maxlength="200" value="<?= $v('titre') ?>"></label>
            <label><?= e(t('Texte alternatif')) ?> <input type="text" name="alt" maxlength="300" value="<?= $v('alt') ?>"></label>
          </div>
          <?php if ($x['type'] === 'logo' && $x['portee'] === 'marque'): $role = $v('role'); ?>
          <label><?= e(t('Rôle du logo')) ?> <select name="role">
            <option value=""><?= e(t('Aucun rôle')) ?></option>
            <?php foreach (WSM_AI_LOGO_ROLES as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === $role ? ' selected' : '' ?>><?= e(t($l)) ?></option><?php endforeach; ?>
          </select><small><?= e(t('Un seul logo par rôle : le nouveau remplace l\'ancien sur la page Marque.')) ?></small></label>
          <?php endif; ?>
          <?= $details($v) ?>
          <div class="actions"><button class="btn" type="submit"><?= e(t('Enregistrer')) ?></button>
            <a href="<?= e(tr_url('mediatheque', $filtres)) ?>"><?= e(t('Annuler')) ?></a></div>
        </form>
      </li>
        <?php else: ?>
      <li class="media" id="media-<?= (int) $x['id'] ?>">
        <?= $vignette($x) ?>
        <div class="media-txt">
          <b class="media-titre" title="<?= e($x['titre']) ?>"><?= e($x['titre']) ?></b>
          <span class="doux petit"><?= e($lieu) ?></span>
          <span class="badges"><?= tr_tag(t(WSM_AI_MEDIA_TYPES[$x['type']] ?? $x['type'])) ?>
            <?php if ($x['role'] !== '' && isset(WSM_AI_LOGO_ROLES[$x['role']])): ?><?= tr_tag(t(WSM_AI_LOGO_ROLES[$x['role']]), 'info') ?><?php endif; ?>
            <?php if ($x['langue'] !== ''): ?><?= tr_tag(strtoupper($x['langue'])) ?><?php endif; ?>
            <?php if (!empty($x['expire_le']) && substr((string) $x['expire_le'], 0, 10) < $aujourdhui): ?><?= tr_tag(t('Expiré'), 'err') ?>
            <?php elseif (!empty($x['publie_le']) && substr((string) $x['publie_le'], 0, 10) > $aujourdhui): ?><?= tr_tag(t('À venir'), 'warn') ?><?php endif; ?></span>
          <?php if ($x['modifiable']): ?>
          <form method="post" class="actions"><?= tr_csrf_field() ?>
            <a href="<?= e(tr_url('mediatheque', $filtres + ['m' => (int) $x['id']])) ?>#media-<?= (int) $x['id'] ?>"><?= e(t('Modifier')) ?></a>
            <button class="lien danger" name="supprimer" value="<?= (int) $x['id'] ?>" type="submit" onclick="return confirm(<?= e(json_encode(t('Supprimer le média « %s » ? Le fichier est effacé.', $x['titre']), JSON_UNESCAPED_UNICODE)) ?>)"><?= e(t('Supprimer')) ?></button>
          </form>
          <?php endif; ?>
        </div>
      </li>
        <?php endif; ?>
    <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
</div>
<script defer src="envoi.js?v=<?= (int) @filemtime(__DIR__ . '/../envoi.js') ?>"></script>
<script>
// Le magasin ne sert qu'à la portée « magasin » ; le rôle, qu'à un logo de toute la marque.
document.querySelectorAll('form[data-media]').forEach(function (f) {
  function maj() {
    var t = f.elements.type ? f.elements.type.value : '', p = f.elements.portee ? f.elements.portee.value : '';
    f.querySelectorAll('[data-si-portee]').forEach(function (x) { x.hidden = x.getAttribute('data-si-portee') !== p; });
    f.querySelectorAll('[data-si-logo]').forEach(function (x) { x.hidden = !(t === 'logo' && p === 'marque'); });
  }
  f.addEventListener('change', maj);
  maj();
});
</script>
<?php tr_foot();
