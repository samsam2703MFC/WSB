<?php
// Connexion : un lien à usage unique, par e-mail. Même réponse que l'adresse soit connue ou non.
defined('TROOPER') || exit;

$msg = ''; $kind = 'ok';
if (tr_post()) {
    [$ok, $msg] = wsm_ai_connexion_demander($pdo, (string) ($_POST['email'] ?? ''), tr_ip());
    $kind = $ok ? 'ok' : 'err';
}
tr_head(t('Connexion'), $ctx, '');
?>
<section class="accueil-public">
  <div class="carte etroite">
    <div class="titre-troop"><?= tr_troop(1, 88) ?><h1><?= e(t('Se connecter à Trooper')) ?></h1></div>
    <p class="doux"><?= e(t('Sans mot de passe : nous vous envoyons un lien de connexion, valable 30 minutes et une seule fois.')) ?></p>
    <?php if ($msg !== ''): ?><div class="flash <?= e($kind) ?>" role="status"><?= e($msg) ?></div><?php endif; ?>
    <form method="post" class="pile">
      <?= tr_csrf_field() ?>
      <label><?= e(t('Adresse e-mail professionnelle')) ?>
        <input type="email" name="email" required autocomplete="email" value="<?= tr_val('email') ?>"></label>
      <button class="btn primaire" type="submit"><?= e(t('Recevoir mon lien')) ?></button>
    </form>
    <p class="doux petit"><?= th('Pas encore d\'espace ? <a href="%s">Essayer gratuitement</a>, sans carte bancaire.', tr_url('essai')) ?></p>
  </div>
</section>
<?php tr_foot();
