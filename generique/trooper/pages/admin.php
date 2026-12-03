<?php
// Mise en route (admin client) : démarrer l'essai, puis six étapes qui se reprennent où on les a laissées.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma']; $m = $ctx['membre'];

if (tr_post() && isset($_POST['demarrer'])) {
    [$ok, $msg] = wsm_ai_essai_demarrer($pdo, $f, $m);
    tr_aller('admin', [], $msg, $ok ? 'ok' : 'err');
}
$etapes = wsm_ai_onboarding($pdo, $f);
$faites = count(array_filter($etapes, fn($e) => $e['fait']));
$suivante = null;
foreach ($etapes as $e) if (!$e['fait']) { $suivante = $e; break; }
$postes = wsm_ai_postes($pdo, (int) $f['id']);
tr_head('Mise en route', $ctx, 'admin');
?>
<h1>Mise en route</h1>
<?php if ($f['etat'] === 'en_attente'): ?>
<section class="carte mise-en-avant">
  <h2>Démarrer mon essai</h2>
  <p>Votre adresse est vérifiée. L'essai de <b><?= (int) wsm_ai_param($pdo, 'essai_jours') ?> jours</b> commence au clic ci-dessous — pas avant :
     prenez le temps de lire ce qui est inclus.</p>
  <ul class="doux">
    <li><?= count($postes) ?> agent(s) : <?= e(implode(', ', array_map(fn($p) => $p['agent']['nom'], $postes))) ?>.</li>
    <li><?= (int) wsm_ai_param($pdo, 'essai_credits') ?> crédits par agent pour tout l'essai ; une tâche qui dépasserait le budget est refusée.</li>
    <li>Aucun prélèvement à la fin. Vos données sont gardées <?= (int) wsm_ai_param($pdo, 'retention_jours') ?> jours après, puis supprimées si vous ne vous abonnez pas.</li>
  </ul>
  <?php if (tr_proprio($ctx)): ?>
  <form method="post"><?= tr_csrf_field() ?><button class="btn primaire" name="demarrer" value="1" type="submit">Démarrer mon essai</button></form>
  <?php else: ?><p class="doux">Seul le propriétaire démarre l'essai.</p><?php endif; ?>
</section>
<?php endif; ?>

<section class="carte">
  <div class="entete-carte"><h2>Votre progression</h2><span class="doux"><?= $faites ?> / <?= count($etapes) ?></span></div>
  <div class="barre" role="progressbar" aria-valuemin="0" aria-valuemax="<?= count($etapes) ?>" aria-valuenow="<?= $faites ?>"><span style="width:<?= round($faites / count($etapes) * 100) ?>%"></span></div>
  <ol class="etapes">
  <?php foreach ($etapes as $e): ?>
    <li class="<?= $e['fait'] ? 'faite' : ($suivante && $suivante['n'] === $e['n'] ? 'suivante' : '') ?>">
      <span class="num"><?= $e['fait'] ? '✓' : $e['n'] ?></span>
      <div><a href="<?= e(tr_url($e['page'])) ?>"><b><?= e($e['titre']) ?></b></a><p class="doux"><?= e($e['texte']) ?></p></div>
    </li>
  <?php endforeach; ?>
  </ol>
  <?php if ($suivante): ?><p><a class="btn primaire" href="<?= e(tr_url($suivante['page'])) ?>">Continuer : <?= e($suivante['titre']) ?></a></p>
  <?php else: ?><p><a class="btn primaire" href="<?= e(tr_url('accueil')) ?>">Ouvrir Trooper</a></p><?php endif; ?>
</section>

<section class="carte">
  <h2>Vos agents</h2>
  <div class="grille-postes">
  <?php foreach ($postes as $p): $et = wsm_ai_poste_etat($pdo, $f, $p); ?>
    <a class="poste" href="<?= e(tr_url('poste', ['id' => $p['id']])) ?>">
      <b><?= e($p['agent']['nom']) ?></b><?= tr_etat_poste($et) ?>
      <?php if ($et['cause'] !== ''): ?><small class="doux"><?= e($et['cause']) ?></small><?php endif; ?>
    </a>
  <?php endforeach; ?>
  </div>
</section>
<section class="carte">
  <h2>Dates de votre espace</h2>
  <dl class="dates">
    <dt>État</dt><dd><?= e(WSM_AI_ETATS[$f['etat']] ?? $f['etat']) ?></dd>
    <?php if ($f['essai_debut']): ?><dt>Essai</dt><dd>du <?= e(tr_date($f['essai_debut'], $f)) ?> au <?= e(tr_date($f['essai_fin'], $f)) ?></dd><?php endif; ?>
    <dt>Données</dt><dd><?= e(WSM_AI_DONNEES[$f['donnees']] ?? $f['donnees']) ?><?= $f['purge_le'] ? ' — suppression prévue le ' . e(tr_date($f['purge_le'], $f)) . ' sans abonnement' : '' ?></dd>
    <dt>Fuseau horaire</dt><dd><?= e($f['fuseau']) ?></dd>
  </dl>
</section>
<?php tr_foot();
