<?php
// Sélecteur d'entreprise : changer d'entreprise recharge tous les droits et toutes les données.
defined('TROOPER') || exit;

if (tr_post()) {
    $fid = (int) ($_POST['firma'] ?? 0);
    foreach ($ctx['firmy'] as $f) {
        if ((int) $f['id'] === $fid) {
            $_SESSION['tr']['firma'] = $fid;
            if ($ctx['tel'] !== '') $_SESSION['tr']['email'] = (string) $f['m_email'];   // session par téléphone : l'adresse de CETTE ligne
            tr_aller('accueil');
        }
    }
    tr_aller('choisir', [], t('Entreprise inconnue.'), 'err');
}
tr_head(t('Choisir une entreprise'), $ctx, '');
?>
<section class="accueil-public">
  <div class="carte etroite">
    <div class="titre-troop"><?= tr_troop(1, 88) ?><h1><?= e(t('Choisir une entreprise')) ?></h1></div>
    <?php if (!$ctx['firmy']): ?>
      <p><?= th('Aucun espace Trooper n\'est ouvert pour <b>%s</b>.', $ctx['email']) ?></p>
      <p><a class="btn primaire" href="<?= e(tr_url('essai')) ?>"><?= e(t('Démarrer un essai')) ?></a></p>
    <?php else: ?>
      <p class="doux"><?= e(t('Vous travaillez pour plusieurs entreprises. Les droits et les données changent avec elle.')) ?></p>
      <div class="liste">
      <?php foreach ($ctx['firmy'] as $f): ?>
        <form method="post" class="ligne-choix"><?= tr_csrf_field() ?><input type="hidden" name="firma" value="<?= (int) $f['id'] ?>">
          <button type="submit" class="choix<?= (int) ($ctx['firma']['id'] ?? 0) === (int) $f['id'] ? ' courant' : '' ?>">
            <b><?= e($f['nom']) ?></b><span><?= e(t(WSM_AI_ROLES[$f['m_role']] ?? '')) ?> · <?= e(t(WSM_AI_ETATS[$f['etat']] ?? $f['etat'])) ?></span></button></form>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php tr_foot();
