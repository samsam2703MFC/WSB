<?php
// Les imprimés de l'entreprise (assistant commercial) : la liste, « Créer un imprimé », la charte et les produits.
defined('TROOPER') || exit;
require_once __DIR__ . '/../catalogue_atelier.php';
$f = $ctx['firma']; $m = $ctx['membre']; $fid = (int) $f['id'];
tr_head(t('Imprimés et catalogues'), $ctx, 'mes-agents', ['css' => ['catalogue.css']]);
echo tr_cat_onglets($pdo, $ctx, 'catalogues');
if (!wsm_ai_cat_peut($pdo, $f, $m)) {
    echo tr_vide(t('L\'assistant commercial n\'est pas ouvert pour vous'),
        tr_admin($ctx) ? t('Ouvrez le poste « Commercial » dans Agents : il prépare vos catalogues avec vos produits, vos prix et votre charte.')
                       : t('Demandez au propriétaire ou à un administrateur de vous ouvrir l\'assistant commercial.'),
        tr_admin($ctx) ? tr_url('agents') : '', t('Ouvrir l\'assistant'));
    tr_foot();
    return;
}
$liste = wsm_ai_catalogues($pdo, $fid);
$produits = wsm_ai_produits($pdo, $fid);
$charte = wsm_ai_charte_cat($pdo, (int) (wsm_ai_marque_de($pdo, $f)['id'] ?? 0));
$statuts = tr_cat_statuts_noms();
?>
<div class="titre-ligne"><h1><?= e(t('Imprimés et catalogues')) ?></h1></div>
<p class="intro"><?= e(t('Vos catalogues, préparés avec vos produits, vos prix et la charte de votre marque. Rien ne part à l\'imprimeur sans votre accord.')) ?></p>
<div class="colonnes"><div>
<section class="carte">
  <div class="entete-carte"><h2><?= e(t('Vos imprimés')) ?></h2><a class="btn primaire" href="<?= e(tr_url('catalogue', ['e' => 1])) ?>"><?= e(t('Créer un imprimé')) ?></a></div>
  <?php if (!$liste): ?>
    <p class="doux"><?= e(t('Aucun imprimé pour l\'instant. Le premier part de vos produits : comptez quelques minutes.')) ?></p>
  <?php else: ?>
  <ul class="liste-cat">
  <?php foreach ($liste as $c): ?>
    <li><?= tr_cat_plan('couverture', 'vg') ?><div class="txt" style="flex:1"><b><a href="<?= e(tr_url('catalogue', ['id' => $c['id'], 'e' => $c['statut'] === 'brouillon' ? 1 : 6])) ?>"><?= e($c['titre']) ?></a></b>
      <small><?= e(t('Catalogue %s · %d pages · modifié le %s', $c['format'], $c['taille'], tr_date($c['updated_at'], $f))) ?></small></div>
      <?= tr_tag($statuts[$c['statut']] ?? $c['statut'], $c['statut'] === 'brouillon' ? '' : 'ok') ?></li>
  <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
</div><aside>
<section class="carte"><div class="entete-carte"><h2><?= e(t('Vos produits')) ?></h2><?php if (tr_admin($ctx)): ?><a class="petit" href="<?= e(tr_url('produits')) ?>"><?= e(t('Gérer')) ?></a><?php endif; ?></div>
  <p class="petit"><?= e(tn(count($produits), '%d produit en vente', '%d produits en vente')) ?></p>
  <p class="doux petit"><?= e(t('La liste vient de votre fichier de produits (CSV) : les prix et les noms des catalogues la suivent.')) ?></p></section>
<section class="carte"><div class="entete-carte"><h2><?= e(t('La charte de vos imprimés')) ?></h2><a class="petit" href="<?= e(tr_url('catalogue-charte')) ?>"><?= e(t('Voir')) ?></a></div>
  <p class="doux petit"><?= e($charte['version'] > 0 ? t('Charte des catalogues, version %d.', $charte['version']) : t('La charte des catalogues n\'est pas encore publiée : les 4 pages de la marque attendent leurs textes.')) ?></p></section>
</aside></div>
<?php tr_foot();
