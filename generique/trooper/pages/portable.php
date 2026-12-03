<?php
// « Ajoutez votre portable » (session ouverte par un lien e-mail) ou « Changer de numéro » (session par
// téléphone) : on envoie un code au numéro saisi, la page du code le vérifie. N'affiche aucune donnée d'entreprise.
// Session par téléphone dont une adresse n'est pas encore prouvée (essai ouvert par SMS) : le lien de confirmation se renvoie ici.
defined('TROOPER') || exit;

// Une session e-mail pendant une panne de SMSAPI est une session complète : rien à ajouter ici pour le moment.
if ($ctx['support'] !== null || $ctx['email'] === '' || !wsm_ai_sms_actif() || ($ctx['tel'] === '' && !wsm_ai_sms_porte($pdo))) tr_aller($ctx['firma'] ? 'accueil' : 'connexion');
$changer = $ctx['tel'] !== '';
$aConfirmer = $changer ? wsm_ai_tel_non_verifie($pdo, $ctx['tel']) : [];
$msg = '';
if (tr_post()) {
    if (tr_champ('action') === 'verifier') {
        if (!$aConfirmer) tr_aller('portable');
        $partis = array_values(array_filter($aConfirmer, fn($a) => wsm_ai_email_verifier_envoyer($pdo, $a)));
        if (!$partis) tr_aller('portable', [], t('Trop de demandes pour cette adresse. Réessayez dans une heure.'), 'err');
        tr_aller('portable', [], t('Lien de confirmation envoyé à %s.', implode(', ', $partis)));
    }
    $saisi = tr_champ('tel');
    $tel = wsm_ai_tel($saisi, wsm_ai_langue());
    $but = $changer ? 'changer' : 'portable';
    if ($changer && $tel !== '' && $tel === $ctx['tel']) {
        $msg = t('C\'est déjà votre numéro.');
    } elseif ($tel !== '' && ($changer ? wsm_ai_tel_conflit_changer($pdo, $ctx['tel'], $tel) : wsm_ai_tel_conflit_email($pdo, $ctx['email'], $tel))) {
        $msg = t('Ce numéro est déjà utilisé par une autre personne de cette entreprise.');
    } else {
        $r = wsm_ai_code_envoyer($pdo, $but, $saisi, $ctx['email'], 0, tr_ip(), wsm_ai_langue());
        if ($r === 'ok') tr_code_attendre($but, $tel, $ctx['email']);
        $msg = match ($r) {
            'tel' => wsm_ai_tel_refus($saisi, wsm_ai_langue()),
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
    <?php if ($aConfirmer): ?>
      <div class="encadre">
        <p class="petit"><?= e(t('Votre adresse e-mail n\'est pas encore confirmée.')) ?></p>
        <form method="post"><?= tr_csrf_field() ?><input type="hidden" name="action" value="verifier">
          <button class="btn" type="submit"><?= e(t('Renvoyer le lien de confirmation')) ?></button></form>
      </div>
    <?php endif; ?>
    <?php if ($changer): ?>
      <p class="doux petit"><a href="<?= e(tr_url($ctx['firma'] ? 'accueil' : 'choisir')) ?>"><?= e(t('Retour à l\'accueil')) ?></a></p>
    <?php else: ?>
      <form method="post" action="<?= e(tr_url('sortie')) ?>"><?= tr_csrf_field() ?><button class="lien" type="submit"><?= e(t('Se déconnecter')) ?></button></form>
    <?php endif; ?>
  </div>
</section>
<?php tr_foot();
