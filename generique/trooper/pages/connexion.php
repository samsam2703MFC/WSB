<?php
// Connexion : un code reçu par SMS sur le numéro de portable du membre (SMS actif), sinon
// un lien à usage unique par e-mail. Même réponse que le numéro ou l'adresse soit connu ou non.
defined('TROOPER') || exit;

$sms = wsm_ai_sms_actif();
$parEmail = !$sms || (is_string($_GET['par'] ?? null) && $_GET['par'] === 'email');
$msg = ''; $kind = 'ok';
if (tr_post()) {
    if ($parEmail) {
        [$ok, $msg] = wsm_ai_connexion_demander($pdo, (string) ($_POST['email'] ?? ''), tr_ip());
        $kind = $ok ? 'ok' : 'err';
    } else {
        $r = wsm_ai_code_envoyer($pdo, 'connexion', tr_champ('tel'), '', 0, tr_ip(), wsm_ai_langue());
        if ($r === 'ok') tr_code_attendre('connexion', wsm_ai_tel(tr_champ('tel')));
        $kind = 'err';
        $msg = match ($r) {
            'tel' => t('Numéro de portable invalide.'),
            'limit' => t('Trop de demandes. Réessayez dans quelques minutes.'),
            default => t('L\'envoi du SMS a échoué. Réessayez dans un instant.'),
        };
    }
}
tr_head(t('Connexion'), $ctx, '');
?>
<section class="accueil-public">
  <div class="carte etroite">
    <div class="titre-troop"><?= tr_troop(1, 88) ?><h1><?= e(t('Se connecter à Trooper')) ?></h1></div>
    <?php if (!$parEmail): ?>
    <p class="doux"><?= e(t('Sans mot de passe : nous envoyons un code par SMS sur votre portable.')) ?></p>
    <?php if ($msg !== ''): ?><div class="flash <?= e($kind) ?>" role="status"><?= e($msg) ?></div><?php endif; ?>
    <form method="post" class="pile">
      <?= tr_csrf_field() ?>
      <label><?= e(t('Numéro de portable')) ?>
        <input type="tel" name="tel" required autocomplete="tel" inputmode="tel" value="<?= tr_val('tel') ?>"></label>
      <button class="btn primaire" type="submit"><?= e(t('Recevoir mon code')) ?></button>
    </form>
    <p class="doux petit"><?= th('Pas encore de portable enregistré ? <a href="%s">Recevoir un lien par e-mail</a>', tr_url('connexion', ['par' => 'email'])) ?></p>
    <?php else: ?>
    <p class="doux"><?= e(t('Sans mot de passe : nous vous envoyons un lien de connexion, valable 30 minutes et une seule fois.')) ?></p>
    <?php if ($msg !== ''): ?><div class="flash <?= e($kind) ?>" role="status"><?= e($msg) ?></div><?php endif; ?>
    <form method="post" class="pile">
      <?= tr_csrf_field() ?>
      <label><?= e(t('Adresse e-mail professionnelle')) ?>
        <input type="email" name="email" required autocomplete="email" value="<?= tr_val('email') ?>"></label>
      <button class="btn primaire" type="submit"><?= e(t('Recevoir mon lien')) ?></button>
    </form>
    <?php endif; ?>
    <p class="doux petit"><?= th('Pas encore d\'espace ? <a href="%s">Essayer gratuitement</a>, sans carte bancaire.', tr_url('essai')) ?></p>
  </div>
</section>
<?php tr_foot();
