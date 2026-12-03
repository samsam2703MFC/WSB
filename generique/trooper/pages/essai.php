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
if (tr_post()) {
    [$ok, $msg] = wsm_ai_essai_inscrire($pdo, $_POST, tr_ip());
    $kind = $ok ? 'ok' : 'err';
    $fait = $ok;
}
$coches = array_map('strval', (array) ($_POST['agents'] ?? (isset($_GET['agent']) ? [(string) $_GET['agent']] : [])));
tr_head('Essai gratuit', $ctx, '');
?>
<section class="accueil-public">
  <div class="carte large">
    <h1>Essayer Trooper <?= $jours ?> jours</h1>
    <p class="doux">Sans carte bancaire. À la fin, rien n'est prélevé : vous choisissez une offre, ou vous partez avec vos données.</p>
    <?php if ($msg !== ''): ?><div class="flash <?= e($kind) ?>" role="status"><?= e($msg) ?></div><?php endif; ?>
    <?php if (!$fait): ?>
    <form method="post" class="pile">
      <?= tr_csrf_field() ?>
      <div class="deux">
        <label>Entreprise <input type="text" name="entreprise" required maxlength="200" value="<?= tr_val('entreprise') ?>"></label>
        <label>Votre nom <input type="text" name="nom" maxlength="200" autocomplete="name" value="<?= tr_val('nom') ?>"></label>
      </div>
      <label>Adresse e-mail professionnelle <input type="email" name="email" required autocomplete="email" value="<?= tr_val('email') ?>"></label>
      <fieldset>
        <legend>Les agents à essayer — <?= $max ?> au plus</legend>
        <div class="grille-choix">
        <?php foreach ($agents as $k => $a): ?>
          <label class="case-agent"><input type="checkbox" name="agents[]" value="<?= e($k) ?>"<?= in_array($k, $coches, true) ? ' checked' : '' ?>>
            <span><b><?= e($a['nom']) ?></b><small><?= e(wsm_ai_txt($a['def']['accroche'] ?? '')) ?></small></span></label>
        <?php endforeach; ?>
        </div>
      </fieldset>
      <div class="encadre">
        <b>Les conditions de l'essai</b>
        <ul>
          <li><?= $jours ?> jours à partir du clic « Démarrer mon essai » — pas avant. Ajouter un collègue ou un agent ne prolonge pas la durée.</li>
          <li><?= $max ?> agents au plus, <?= $credits ?> crédits chacun pour toute la durée. Une tâche qui dépasserait le budget est refusée : jamais de dépassement facturé.</li>
          <li>Aucune facturation automatique. Passer à l'abonnement demande un choix et un paiement de votre part.</li>
          <li>À la fin sans abonnement : nouvelles tâches arrêtées, vos données gardées <?= $ret ?> jours (export possible), puis supprimées.</li>
          <li>Vos documents servent de références aux réponses ; ils n'entraînent aucun modèle. Les données sensibles détectées sont masquées avant usage.</li>
        </ul>
      </div>
      <label class="coche"><input type="checkbox" name="accepte" value="1" required<?= !empty($_POST['accepte']) ? ' checked' : '' ?>> J'ai lu ces conditions et je les accepte.</label>
      <button class="btn primaire" type="submit">Recevoir mon lien de confirmation</button>
    </form>
    <?php endif; ?>
    <p class="doux petit">Déjà un espace ? <a href="<?= e(tr_url('connexion')) ?>">Se connecter</a></p>
  </div>
</section>
<?php tr_foot();
