<?php
// Désinscription par le lien STOP d'un SMS. GET montre l'entreprise et un bouton ; POST désinscrit
// (un antivirus ou un aperçu qui visite le lien ne désinscrit personne). Page publique, dans la langue du contact.
// Un code inconnu ne révèle rien d'autre que « ce lien n'est pas valable ».
defined('TROOPER') || exit;

$code = (string) ($_POST['c'] ?? $_GET['c'] ?? '');
$contact = wsm_ai_smsc_par_code($pdo, $code);
if ($contact) wsm_ai_langue((string) $contact['langue']);
$fait = false;
if ($contact && tr_post()) {
    $contact = wsm_ai_smsc_stop($pdo, $code) ?? $contact;
    $fait = true;
}
$vide = ['firma' => null, 'membre' => null, 'support' => null, 'email' => '', 'firmy' => [], 'tel' => ''];
tr_head(t('Désinscription SMS'), $vide, '');
?>
<section class="accueil-public">
  <div class="carte etroite">
    <?php if (!$contact): ?>
      <h1><?= e(t('Ce lien n\'est pas valable.')) ?></h1>
    <?php elseif ($fait): ?>
      <h1><?= e(t('C\'est fait : vous ne recevrez plus de SMS de %s.', $contact['firma_nom'])) ?></h1>
    <?php else: ?>
      <h1><?= e(t('Ne plus recevoir de SMS de %s', $contact['firma_nom'])) ?></h1>
      <form method="post"><?= tr_csrf_field() ?><input type="hidden" name="c" value="<?= e($code) ?>">
        <button class="btn primaire" type="submit"><?= e(t('Me désinscrire')) ?></button></form>
    <?php endif; ?>
  </div>
</section>
<?php tr_foot();
