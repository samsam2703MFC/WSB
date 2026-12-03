<?php
// Essai sans carte : choisir ses agents, lire les conditions, vérifier son adresse.
// L'essai ne démarre qu'au clic « Démarrer mon essai », dans l'espace.
defined('TROOPER') || exit;

$jours = (int) wsm_ai_param($pdo, 'essai_jours');
$max = (int) wsm_ai_param($pdo, 'essai_agents');
$credits = (int) wsm_ai_param($pdo, 'essai_credits');
$ret = (int) wsm_ai_param($pdo, 'retention_jours');
$agents = wsm_ai_agents($pdo, true);
$msg = ''; $kind = 'ok'; $fait = false;
$sms = wsm_ai_sms_actif();
// Une invitation à rejoindre une marque (?i=, depuis la page « Rejoindre ») : l'espace naît dans la marque,
// à l'adresse invitée. La lire ne la consomme pas ; l'inscription la consomme.
$jeton = tr_champ('invitation') !== '' ? tr_champ('invitation') : (is_string($_GET['i'] ?? null) ? $_GET['i'] : '');
$inv = $jeton !== '' ? (wsm_ai_invitation_lire($pdo, $jeton) ?? (wsm_ai_sms_actif() ? wsm_ai_invitation_en_attente($pdo, $jeton) : null)) : null;
if ($jeton !== '' && !$inv && !tr_post()) { $msg = t('Cette invitation n\'est plus valable : demandez-en une nouvelle.'); $kind = 'err'; }
if (tr_post()) {
    // Des champs texte, et des agents en liste de textes : un « champ[] » forgé ne devient jamais « Array ».
    $in = array_map(fn($v) => is_string($v) ? $v : '', $_POST);
    $in['agents'] = array_values(array_filter((array) ($_POST['agents'] ?? []), 'is_string'));
    // L'invitation lue dans ?i= vaut pour l'inscription, même si le champ caché manque.
    if ($inv) { $in['email'] = (string) $inv['email']; $in['invitation'] = $jeton; }
    $in['telephone'] = $in['tel'] ?? '';
    [$ok, $msg, , $code] = wsm_ai_essai_inscrire($pdo, $in, tr_ip());
    // Un code SMS est parti : la suite se passe sur la page du code (numéro, adresse et entreprise rangés en session).
    if ($ok && $code) tr_code_attendre('essai', $code['tel'], $code['email'], $code['firma']);
    $kind = $ok ? 'ok' : 'err';
    $fait = $ok;
}
// Les agents déjà cochés : ceux du formulaire, sinon ceux de la vitrine
// (?agent=kod depuis une fiche, ?agents=a,b,c depuis le conseiller de Troop).
$coches = array_values(array_filter((array) ($_POST['agents'] ?? (is_string($_GET['agents'] ?? null) ? array_slice(explode(',', $_GET['agents']), 0, $max)
          : (is_string($_GET['agent'] ?? null) ? [$_GET['agent']] : []))), 'is_string'));
tr_head(t('Essai gratuit'), $ctx, '');
?>
<section class="accueil-public">
  <div class="carte large">
    <div class="titre-troop"><?= tr_troop(1, 88) ?><h1><?= e(t('Essayer Trooper %d jours', $jours)) ?></h1></div>
    <p class="doux"><?= e(t('Sans carte bancaire. À la fin, rien n\'est prélevé : vous choisissez une offre, ou vous partez avec vos données.')) ?></p>
    <?php if ($inv): ?><p><?= th('Vous rejoignez la marque <b>%s</b>.', (string) $inv['marque_nom']) ?></p><?php endif; ?>
    <?php if ($msg !== ''): ?><div class="flash <?= e($kind) ?>" role="status"><?= e($msg) ?></div><?php endif; ?>
    <?php if (!$fait): ?>
    <form method="post" class="pile">
      <?= tr_csrf_field() ?>
      <?php if ($inv): ?><input type="hidden" name="invitation" value="<?= e($jeton) ?>"><?php endif; ?>
      <div class="deux">
        <label><?= e(t('Entreprise')) ?> <input type="text" name="entreprise" required maxlength="200" value="<?= tr_val('entreprise', (string) ($inv['firma_nom'] ?? '')) ?>"></label>
        <label><?= e(t('Votre nom')) ?> <input type="text" name="nom" maxlength="200" autocomplete="name" value="<?= tr_val('nom') ?>"></label>
      </div>
      <?php if ($inv): ?>
      <label><?= e(t('Adresse e-mail professionnelle')) ?> <input type="email" name="email" readonly value="<?= e((string) $inv['email']) ?>"></label>
      <?php else: ?>
      <label><?= e(t('Adresse e-mail professionnelle')) ?> <input type="email" name="email" required autocomplete="email" value="<?= tr_val('email') ?>"></label>
      <?php endif; ?>
      <?php if ($sms): ?>
      <label><?= e(t('Numéro de portable')) ?> <input type="tel" name="tel" required autocomplete="tel" inputmode="tel" value="<?= tr_val('tel') ?>"></label>
      <?php endif; ?>
      <fieldset>
        <legend><?= e(t('Les agents à essayer : %d au plus', $max)) ?></legend>
        <div class="grille-choix">
        <?php foreach ($agents as $k => $a): ?>
          <label class="case-agent"><input type="checkbox" name="agents[]" value="<?= e($k) ?>"<?= in_array($k, $coches, true) ? ' checked' : '' ?>>
            <span><b><?= e($a['nom']) ?></b><small><?= e(wsm_ai_txt($a['def']['accroche'] ?? '')) ?></small></span></label>
        <?php endforeach; ?>
        </div>
      </fieldset>
      <div class="encadre">
        <b><?= e(t('Les conditions de l\'essai')) ?></b>
        <ul>
          <li><?= e(t('%d jours à partir du clic « Démarrer mon essai », pas avant. Ajouter un collègue ou un agent ne prolonge pas la durée.', $jours)) ?></li>
          <li><?= e(t('%d agents au plus, %d crédits chacun pour toute la durée. Une tâche qui dépasserait le budget est refusée : jamais de dépassement facturé.', $max, $credits)) ?></li>
          <li><?= e(t('Aucune facturation automatique. Passer à l\'abonnement demande un choix et un paiement de votre part.')) ?></li>
          <li><?= e(t('À la fin sans abonnement : nouvelles tâches arrêtées, vos données gardées %d jours (export possible), puis supprimées.', $ret)) ?></li>
          <li><?= e(t('Vos documents servent de références aux réponses ; ils n\'entraînent aucun modèle. Les données sensibles détectées sont masquées avant usage.')) ?></li>
        </ul>
      </div>
      <label class="coche"><input type="checkbox" name="accepte" value="1" required<?= !empty($_POST['accepte']) ? ' checked' : '' ?>> <?= e(t('J\'ai lu ces conditions et je les accepte.')) ?></label>
      <button class="btn primaire" type="submit"><?= e($sms ? t('Recevoir mon code') : t('Recevoir mon lien de confirmation')) ?></button>
    </form>
    <?php endif; ?>
    <p class="doux petit"><?= th('Déjà un espace ? <a href="%s">Se connecter</a>', tr_url('connexion')) ?></p>
  </div>
</section>
<?php tr_foot();
