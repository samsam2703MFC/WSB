<?php
// La charte des imprimés : ce que l'assistant lit de la page Marque, et la Charte des catalogues
// (les 4 pages de la marque). Le propriétaire de la marque l'écrit ; un franchisé la lit.
defined('TROOPER') || exit;
require_once __DIR__ . '/../catalogue_atelier.php';
$f = $ctx['firma']; $m = $ctx['membre'];
$marque = wsm_ai_marque_de($pdo, $f);
$mid = (int) ($marque['id'] ?? 0);
$auteur = $marque && tr_admin($ctx) && wsm_ai_marque_proprietaire($marque, $f);

if (tr_post()) {
    $contenu = [];
    foreach (array_keys(wsm_ai_charte_cat_defauts()) as $slot) $contenu[$slot] = is_array($_POST[$slot] ?? null) ? array_map(fn($x) => is_scalar($x) ? (string) $x : '', $_POST[$slot]) : [];
    [$ok, $msg] = wsm_ai_charte_cat_ecrire($pdo, $f, $m, $contenu, tr_champ('action') === 'publier');
    tr_aller('catalogue-charte', [], $msg, $ok ? 'ok' : 'err');
}

$charte = wsm_ai_charte($pdo, $mid);
$pub = wsm_ai_charte_cat($pdo, $mid);
$brouillon = wsm_ai_charte_cat_brouillon($pdo, $mid);
$montre = $auteur ? $brouillon : $pub;
$demo = ['id' => 0, 'titre' => t('Votre catalogue'), 'format' => 'A4', 'taille' => 4, 'marque_id' => $mid, 'charte_version' => null, 'pages_remplies' => [], 'langs' => ['fr']];
$rendu = tr_cat_ctx_rendu($pdo, $f, $demo, 'fr');
$rendu['charte_cat'] = $montre['contenu'];
$apercu = '';
$noms = tr_cat_slots_noms();
foreach (array_keys($noms) as $i => $slot) {
    $apercu .= '<figure>' . tr_cat_page(['n' => $i + 1, 'sorte' => 'marque', 'slot' => $slot, 'items' => []], $demo, $rendu)
             . '<span class="verrou" title="' . e(t('Page de la marque')) . '">' . tr_cat_cadenas() . '</span><figcaption><b>' . e($noms[$slot]) . '</b></figcaption></figure>';
}
$images = $auteur ? array_values(array_filter(wsm_ai_medias($pdo, $f), fn($x) => $x['portee'] === 'marque' && in_array($x['type'], ['photo', 'illustration'], true))) : [];
$c = $montre['contenu'];
tr_head(t('La charte de vos imprimés'), $ctx, 'mes-agents', ['css' => ['catalogue.css'], 'tete' => tr_html(tr_cat_polices_liens($charte))]);
echo tr_cat_onglets($pdo, $ctx, 'catalogues');
?>
<h1><?= e(t('La charte de vos imprimés')) ?></h1>
<p class="intro"><?= th('Troop ne choisit ni couleur ni police : il lit votre page <b>Marque</b> et la <b>Charte des catalogues</b>.') ?></p>
<div class="colonnes"><div>
<section class="carte"><div class="entete-carte"><h2><?= e(t('Les 4 pages de la marque')) ?></h2>
  <span class="doux petit"><?= e($montre['version'] === 0 ? t('Pas encore publiée') : ($montre['publie'] ? t('Version %d, publiée', $montre['version']) : t('Version %d, brouillon', $montre['version']))) ?></span></div>
  <?= tr_cat_conteneur($rendu, $demo, 'apercu', $apercu) ?>
  <p class="doux petit" style="margin-top:12px"><?= e(t('Ces pages ouvrent et ferment chaque catalogue de la marque, franchisés compris. Un catalogue « Imprimé » garde la version qui l\'a fait.')) ?></p></section>
<?php if ($auteur): ?>
<form method="post" class="carte"><?= tr_csrf_field() ?>
  <h2><?= e(t('Modifier la charte des catalogues')) ?></h2>
  <?php foreach ($noms as $slot => $nom): $x = $c[$slot]; ?>
  <fieldset class="pile" style="margin-bottom:16px"><legend><b><?= e($nom) ?></b></legend>
    <div class="lignes-opt" style="margin:0"><div><span class="lab"><?= e(t('Gabarit')) ?></span><span class="seg" role="radiogroup">
      <?php foreach (tr_cat_gabarits_noms() as $k => $l): ?><label><input type="radio" name="<?= e($slot) ?>[gabarit]" value="<?= e($k) ?>"<?= $x['gabarit'] === $k ? ' checked' : '' ?>><?= e($l) ?></label><?php endforeach; ?></span></div></div>
    <?php if (array_key_exists('titre', $x)): ?><label><?= e(t('Titre')) ?> <input type="text" name="<?= e($slot) ?>[titre]" maxlength="120" value="<?= e($x['titre']) ?>"></label><?php endif; ?>
    <?php if (array_key_exists('texte', $x)): ?><label><?= e(t('Texte')) ?> <small><?= e(t('Une ligne vide commence un paragraphe.')) ?></small><textarea name="<?= e($slot) ?>[texte]" rows="4" maxlength="2000"><?= e($x['texte']) ?></textarea></label><?php endif; ?>
    <?php if (array_key_exists('media_id', $x)): ?><label><?= e(t('Image (gabarits B et C)')) ?> <select name="<?= e($slot) ?>[media_id]"><option value=""><?= e(t('L\'illustration de la marque')) ?></option>
      <?php foreach ($images as $im): ?><option value="<?= (int) $im['id'] ?>"<?= (int) $x['media_id'] === (int) $im['id'] ? ' selected' : '' ?>><?= e((string) ($im['titre'] !== '' ? $im['titre'] : t('Média %d', (int) $im['id']))) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <?php if (array_key_exists('qr_url', $x)): ?><label><?= e(t('Lien du QR code')) ?> <small><?= e(t('Votre boutique en ligne, en https://, 106 caractères au plus.')) ?></small><input type="url" name="<?= e($slot) ?>[qr_url]" maxlength="106" value="<?= e($x['qr_url']) ?>" placeholder="https://"></label><?php endif; ?>
  </fieldset>
  <?php endforeach; ?>
  <div class="actions"><button class="btn" type="submit" name="action" value="brouillon"><?= e(t('Enregistrer le brouillon')) ?></button><button class="btn primaire" type="submit" name="action" value="publier"><?= e(t('Publier')) ?></button></div>
</form>
<?php endif; ?>
</div><aside>
<section class="carte"><div class="entete-carte"><h2><?= e(t('De la page Marque')) ?></h2><?php if ($auteur): ?><a class="petit" href="<?= e(tr_url('marque')) ?>"><?= e(t('Modifier')) ?></a><?php endif; ?></div>
  <?php if ($charte['couleurs']): ?><ul class="couleurs-l"><?php foreach ($charte['couleurs'] as $co): $h = tr_cat_hex($co['hex'] ?? ''); if ($h === null) continue; ?>
    <li><i style="background:<?= e($h) ?>"></i><b><?= e((string) ($co['nom'] ?? '')) ?></b><span class="mono"><?= e($h) ?></span><?php if (($co['usage'] ?? '') !== ''): ?><small><?= e((string) $co['usage']) ?></small><?php endif; ?></li><?php endforeach; ?></ul>
  <?php else: ?><p class="doux petit"><?= e(t('Aucune couleur : les pages prennent les couleurs de l\'espace.')) ?></p><?php endif; ?>
  <ul class="resume"><?php foreach (array_slice($charte['typos'], 0, 2) as $i => $ty): ?><li><span><?= e($i === 0 ? t('Titres') : t('Textes')) ?></span><b><?= e((string) ($ty['nom'] ?? '')) ?></b></li><?php endforeach; ?></ul>
  <?php if ($charte['ton'] !== ''): ?><p class="petit"><b><?= e(t('Ton')) ?></b> : <?= e($charte['ton']) ?></p><?php endif; ?>
  <?php if ($charte['mots_eviter'] !== ''): ?><p class="petit"><b><?= e(t('Mots à éviter')) ?></b> : <?= e($charte['mots_eviter']) ?></p><?php endif; ?></section>
<?php if ($auteur): ?>
<section class="carte petit"><h2><?= e(t('Avant de publier')) ?></h2><?= tr_cat_controles_html(array_map(fn($x) => $x + ['pages' => []], wsm_ai_charte_cat_controles($pdo, $mid))) ?></section>
<?php else: ?>
<section class="carte petit"><h2><?= e(t('Franchisés')) ?></h2><p><?= e(t('La charte est celle de la marque : vous la lisez, vous ne la modifiez pas. Vos catalogues prennent vos produits et vos prix.')) ?></p></section>
<?php endif; ?>
</aside></div>
<?php tr_foot();
