<?php
// La page d'un agent : sa mission, ses fonctions (avec la raison de celles indisponibles), et une demande à lui confier.
defined('TROOPER') || exit;
$f = $ctx['firma']; $m = $ctx['membre'];
$p = wsm_ai_poste($pdo, (int) $f['id'], (int) ($_GET['id'] ?? 0));
if (!$p || !$p['agent'] || !wsm_ai_peut($m, 'utiliser', $p)) tr_aller('mes-agents', [], 'Agent introuvable ou non ouvert pour vous.', 'err');

if (tr_post()) {
    [$ok, $msg, $id] = wsm_ai_tache_creer($pdo, $f, $p, $m, (string) ($_POST['fonction'] ?? ''), (string) ($_POST['demande'] ?? ''));
    if (!$ok) { tr_flash($msg, 'err'); }
    else { tr_flash($msg !== '' ? $msg : 'Demande transmise.', 'ok'); tr_executer_puis($id, 'tache', ['id' => $id]); }
}
$et = wsm_ai_poste_etat($pdo, $f, $p);
$fonctions = wsm_ai_fonctions($pdo, $p);
$b = wsm_ai_budget($pdo, $f, $p);
$taches = wsm_ai_taches($pdo, (int) $f['id'], $m, ['poste_id' => $p['id']], 10);
$sel = (string) ($_POST['fonction'] ?? $_GET['fonction'] ?? '');
$ill = tr_ds(wsm_ai_illustration($p, $b['humeur']));
tr_head($p['agent']['nom'], $ctx, 'mes-agents');
?>
<p class="fil"><a href="<?= e(tr_url('mes-agents')) ?>">Mes agents</a> › <?= e($p['agent']['nom']) ?></p>
<div class="agent-tete">
  <?php if ($ill !== ''): ?><img class="illu" src="<?= e($ill) ?>" alt="" width="120"><?php endif; ?>
  <div><div class="titre-ligne"><h1><?= e($p['agent']['nom']) ?></h1><?= tr_etat_poste($et) ?></div>
    <p class="intro"><?= e((string) ($p['def']['mission'] ?? '')) ?></p>
    <p class="doux petit"><?= (int) $b['restant'] ?> crédits restants<?= $b['remise'] ? ' jusqu\'au ' . e(tr_date($b['remise'], $f)) : ' pour l\'essai' ?></p></div>
</div>
<div class="colonnes">
<div>
<section class="carte">
  <h2>Nouvelle demande</h2>
  <?php if ($et['code'] !== 'actif'): ?>
    <p><?= e($et['cause'] ?: 'Cet agent n\'est pas encore actif.') ?></p>
    <?php if (tr_admin($ctx)): ?><p><a class="btn" href="<?= e(tr_url('poste', ['id' => $p['id']])) ?>">Terminer la configuration</a></p><?php endif; ?>
  <?php else: ?>
  <form method="post" class="pile"><?= tr_csrf_field() ?>
    <label>Ce que vous voulez <select name="fonction">
      <?php foreach ($fonctions as $fn): if (!$fn['dispo']) continue; ?><option value="<?= e($fn['id']) ?>"<?= $sel === $fn['id'] ? ' selected' : '' ?>><?= e($fn['nom']) ?></option><?php endforeach; ?>
    </select></label>
    <label>Votre demande <small>Collez le texte utile (e-mail reçu, notes…). Les données sensibles sont masquées avant envoi au moteur IA.</small>
      <textarea name="demande" id="demande" rows="7" required maxlength="20000"><?= tr_val('demande') ?></textarea></label>
    <?php if (!empty($p['def']['exemples'])): ?>
      <div class="exemples petit"><span class="doux">Exemples :</span>
        <?php foreach ($p['def']['exemples'] as $x): ?><button type="button" class="exemple" data-texte="<?= e($x) ?>"><?= e($x) ?></button><?php endforeach; ?></div>
    <?php endif; ?>
    <div><button class="btn primaire" type="submit">Confier à <?= e($p['agent']['nom']) ?></button></div>
  </form>
  <?php endif; ?>
</section>
<section class="carte">
  <h2>Ses dernières tâches</h2>
  <?php if (!$taches): ?><p class="doux">Aucune pour l'instant.</p><?php else: ?>
  <ul class="taches"><?php foreach ($taches as $t): ?>
    <li><a href="<?= e(tr_url('tache', ['id' => $t['id']])) ?>"><span class="extrait"><?= e(mb_substr((string) $t['demande'], 0, 120)) ?></span></a>
      <span class="meta"><?= tr_statut_tache($t['statut']) ?><?= $t['test'] ? ' ' . tr_tag('Test') : '' ?> <small class="doux"><?= e(tr_date($t['created_at'], $f, true)) ?></small></span></li>
  <?php endforeach; ?></ul>
  <?php endif; ?>
</section>
</div>
<aside>
<section class="carte">
  <h2>Ce qu'il sait faire</h2>
  <ul class="fonctions">
  <?php foreach ($fonctions as $fn): ?>
    <li class="<?= $fn['dispo'] ? '' : 'indispo' ?>"><b><?= e($fn['nom']) ?></b><?= $fn['apis'] ? ' <small class="doux">via ' . e(implode(', ', $fn['apis'])) . '</small>' : '' ?>
      <?php if (!$fn['dispo']): ?><small><?= e($fn['raison']) ?></small><?php endif; ?></li>
  <?php endforeach; ?>
  </ul>
</section>
<section class="carte petit">
  <h2>Ses limites</h2>
  <ul><?php foreach ((array) ($p['def']['limites'] ?? []) as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
  <?php if (!empty($p['def']['validation'])): ?><p>Toujours soumis à validation : <?= e(implode(' ; ', $p['def']['validation'])) ?>.</p><?php endif; ?>
</section>
</aside>
</div>
<script>
document.querySelectorAll('.exemple').forEach(function (b) {
  b.addEventListener('click', function () { var t = document.getElementById('demande'); t.value = b.getAttribute('data-texte'); t.focus(); });
});
</script>
<?php tr_foot();
