<?php
// Les devis de l'entreprise (assistant commercial) : la liste et ses filtres, « Nouveau devis », les règles en résumé.
// Au lot 1, pas de demande libre à Troop (elle arrive au lot 3).
defined('TROOPER') || exit;
require_once __DIR__ . '/../devis_atelier.php';
$f = $ctx['firma']; $m = $ctx['membre']; $fid = (int) $f['id'];
tr_head(t('Devis'), $ctx, 'mes-agents', ['css' => ['devis.css']]);
echo tr_cat_onglets($pdo, $ctx, 'devis');
if (!wsm_ai_cat_peut($pdo, $f, $m)) {
    echo tr_vide(t('L\'assistant commercial n\'est pas ouvert pour vous'),
        tr_admin($ctx) ? t('Ouvrez le poste « Commercial » dans Agents : il prépare vos devis avec vos produits, vos prix et vos règles de remise.')
                       : t('Demandez au propriétaire ou à un administrateur de vous ouvrir l\'assistant commercial.'),
        tr_admin($ctx) ? tr_url('agents') : '', t('Ouvrir l\'assistant'));
    tr_foot();
    return;
}
$tous = wsm_ai_devis_liste($pdo, $fid);
$filtres = ['tous' => t('Tous (%d)', count($tous)), 'cours' => t('En cours'), 'acceptes' => t('Acceptés')];
$filtre = is_string($_GET['f'] ?? null) && isset($filtres[$_GET['f']]) ? $_GET['f'] : 'tous';
$liste = array_values(array_filter($tous, fn($d) => match ($filtre) {
    'cours' => in_array($d['etat'], ['brouillon', 'pret', 'envoye'], true),
    'acceptes' => $d['etat'] === 'accepte',
    default => true,
}));
$noms = tr_dv_statuts_noms();
$regles = wsm_ai_devis_regles($pdo, $fid);
?>
<div class="titre-ligne"><h1><?= e(t('Devis')) ?></h1></div>
<p class="intro"><?= e(t('Vos devis, chiffrés avec vos tarifs et vos règles de remise, dans la charte de votre marque. Rien ne part sans votre accord.')) ?></p>
<div class="colonnes"><div>
<section class="carte">
  <div class="entete-carte"><h2><?= e(t('Vos devis')) ?></h2><span class="seg">
    <?php foreach ($filtres as $k => $l): ?><a href="<?= e(tr_url('devis', $k === 'tous' ? [] : ['f' => $k])) ?>"<?= $k === $filtre ? ' aria-current="true"' : '' ?>><?= e($l) ?></a><?php endforeach; ?></span></div>
  <?php if (!$tous): ?>
    <p class="doux"><?= e(t('Aucun devis pour l\'instant. Le premier part d\'un client et de vos produits : comptez quelques minutes.')) ?></p>
  <?php elseif (!$liste): ?>
    <p class="doux"><?= e(t('Aucun devis dans ce filtre.')) ?></p>
  <?php else: ?>
  <ul class="afaire liste-dv">
  <?php foreach ($liste as $d):
      $nom = tr_dv_client_nom($d);
      $ouvert = $d['statut'] === 'brouillon' ? 1 : 4;
      $detail = $d['titre'] !== '' ? $d['titre'] : t('Modifié le %s', tr_date($d['updated_at'], $f)); ?>
    <li><div class="txt"><b><?= e($nom !== '' ? $nom : t('Sans client')) ?></b>
      <small><span class="mono"><?= e($d['numero']) ?></span> · <?= e(tr_dv_montant_liste($d)) ?> · <span class="<?= e(tr_dv_etat_classe($d['etat'])) ?>"><?= e($noms[$d['etat']] ?? $d['etat']) ?></span></small>
      <small><?= e($detail) ?></small></div>
      <a class="btn" href="<?= e(tr_url('devis-atelier', ['id' => $d['id'], 'e' => $ouvert])) ?>"><?= e($d['statut'] === 'brouillon' ? t('Reprendre') : t('Ouvrir')) ?></a></li>
  <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
</div><aside>
<section class="carte"><h2><?= e(t('Nouveau devis')) ?></h2>
  <p class="doux petit"><?= e(t('Choisissez le client, puis les lignes : les prix viennent de votre liste de produits, au tarif du client.')) ?></p>
  <div class="pile"><a class="btn primaire" href="<?= e(tr_url('devis-atelier', ['e' => 1])) ?>"><?= e(t('Nouveau devis')) ?></a></div></section>
<section class="carte petit"><div class="entete-carte"><h2><?= e(t('Ses règles')) ?></h2><a href="<?= e(tr_url('devis-regles')) ?>"><?= e(t('Voir')) ?></a></div>
  <?= tr_dv_regles_resume($regles, wsm_ai_devis_accord_nom($pdo, $fid, $regles)) ?></section>
</aside></div>
<?php tr_foot();
