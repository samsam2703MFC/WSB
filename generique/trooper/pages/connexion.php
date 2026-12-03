<?php
// Connexion : un lien à usage unique, par e-mail. Même réponse que l'adresse soit connue ou non.
defined('TROOPER') || exit;

$msg = ''; $kind = 'ok';
if (tr_post()) {
    [$ok, $msg] = wsm_ai_connexion_demander($pdo, (string) ($_POST['email'] ?? ''), tr_ip());
    $kind = $ok ? 'ok' : 'err';
}
tr_head('Connexion', $ctx, '');
?>
<section class="accueil-public">
  <div class="carte etroite">
    <h1>Se connecter à Trooper</h1>
    <p class="doux">Sans mot de passe : nous vous envoyons un lien de connexion, valable 30 minutes et une seule fois.</p>
    <?php if ($msg !== ''): ?><div class="flash <?= e($kind) ?>" role="status"><?= e($msg) ?></div><?php endif; ?>
    <form method="post" class="pile">
      <?= tr_csrf_field() ?>
      <label>Adresse e-mail professionnelle
        <input type="email" name="email" required autocomplete="email" value="<?= tr_val('email') ?>"></label>
      <button class="btn primaire" type="submit">Recevoir mon lien</button>
    </form>
    <p class="doux petit">Pas encore d'espace ? <a href="<?= e(tr_url('essai')) ?>">Essayer gratuitement</a> — sans carte bancaire.</p>
  </div>
</section>
<?php tr_foot();
