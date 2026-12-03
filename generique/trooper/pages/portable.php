<?php
// « Ajoutez votre portable » (session ouverte par un lien e-mail) ou « Changer de numéro » (session par
// téléphone) : on envoie un code au numéro saisi, la page du code le vérifie. N'affiche aucune donnée d'entreprise.
defined('TROOPER') || exit;

if ($ctx['support'] !== null || $ctx['email'] === '' || !wsm_ai_sms_actif()) tr_aller($ctx['firma'] ? 'accueil' : 'connexion');
$changer = $ctx['tel'] !== '';
$msg = '';
if (tr_post()) {
    $tel = wsm_ai_tel(tr_champ('tel'));
    if ($changer && $tel !== '' && $tel === $ctx['tel']) {
        $msg = t('C\'est déjà votre numéro.');
    } else {
        $but = $changer ? 'changer' : 'portable';
        $r = wsm_ai_code_envoyer($pdo, $but, tr_champ('tel'), $ctx['email'], 0, tr_ip(), wsm_ai_langue());
        if ($r === 'ok') tr_code_attendre($but, $tel, $ctx['email']);
        $msg = match ($r) {
            'tel' => t('Numéro de portable invalide.'),
            'limit' => t('Trop de demandes. Réessayez dans quelques minutes.'),
            default => t('L\'envoi du SMS a échoué. Réessayez dans un instant.'),
        };
    }
}
tr_head($changer ? t('Changer de numéro') : t('Ajoutez votre portable'), $ctx, '');
?>
<section class="accueil-public">
  <div class="carte etroite">
    <div class="titre-troop"><?= tr_troop(1, 88) ?><h1><?= e($changer ? t('Changer de numéro') : t('Ajoutez votre portable')) ?></h1></div>
    <?php if ($changer): ?>
      <p class="doux"><?= th('Votre numéro actuel : %s. Saisissez le nouveau : nous y envoyons un code.', wsm_ai_tel_masque($ctx['tel'])) ?></p>
    <?php else: ?>
      <p class="doux"><?= e(t('Désormais, Trooper s\'ouvre avec un code reçu par SMS. Saisissez votre numéro de portable : nous y envoyons un code.')) ?></p>
    <?php endif; ?>
    <?php if ($msg !== ''): ?><div class="flash err" role="status"><?= e($msg) ?></div><?php endif; ?>
    <form method="post" class="pile">
      <?= tr_csrf_field() ?>
      <label><?= e(t('Numéro de portable')) ?>
        <input type="tel" name="tel" required autocomplete="tel" inputmode="tel" value="<?= tr_val('tel') ?>"></label>
      <button class="btn primaire" type="submit"><?= e(t('Recevoir mon code')) ?></button>
    </form>
    <?php if ($changer): ?>
      <p class="doux petit"><a href="<?= e(tr_url($ctx['firma'] ? 'accueil' : 'choisir')) ?>"><?= e(t('Retour à l\'accueil')) ?></a></p>
    <?php else: ?>
      <form method="post" action="<?= e(tr_url('sortie')) ?>"><?= tr_csrf_field() ?><button class="lien" type="submit"><?= e(t('Se déconnecter')) ?></button></form>
    <?php endif; ?>
  </div>
</section>
<?php tr_foot();
