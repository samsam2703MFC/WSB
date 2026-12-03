<?php
// Mes agents (application) : ceux qui me sont ouverts, leur état, leur mission.
defined('TROOPER') || exit;
$f = $ctx['firma']; $m = $ctx['membre'];
$postes = wsm_ai_postes($pdo, (int) $f['id'], $m);
tr_head(t('Mes agents'), $ctx, 'mes-agents');
?>
<h1><?= e(t('Mes agents')) ?></h1>
<?php if (!$postes): ?><?= tr_vide(t('Aucun agent ouvert pour vous'), t('Un administrateur de votre entreprise peut vous en ouvrir dans Équipe.')) ?><?php endif; ?>
<div class="grille-postes">
<?php foreach ($postes as $p): $et = wsm_ai_poste_etat($pdo, $f, $p); $b = wsm_ai_budget($pdo, $f, $p); $ill = tr_ds(wsm_ai_illustration($p, $b['humeur'])); ?>
  <article class="carte poste">
    <?php if ($ill !== ''): ?><img class="illu" src="<?= e($ill) ?>" alt="" loading="lazy"><?php endif; ?>
    <div class="poste-txt">
      <h2><?= e($p['agent']['nom']) ?></h2>
      <p><?= tr_etat_poste($et) ?></p>
      <p class="petit"><?= e((string) ($p['def']['mission'] ?? '')) ?></p>
      <?php if ($et['cause'] !== ''): ?><p class="doux petit"><?= e($et['cause']) ?></p><?php endif; ?>
      <p class="actions"><?php if ($et['code'] === 'actif'): ?><a class="btn primaire" href="<?= e(tr_url('agent', ['id' => $p['id']])) ?>"><?= e(t('Ouvrir')) ?></a>
        <?php elseif (tr_admin($ctx)): ?><a class="btn" href="<?= e(tr_url('poste', ['id' => $p['id']])) ?>"><?= e(t('Terminer la configuration')) ?></a><?php endif; ?>
        <span class="doux petit"><?= e(t('%d crédits restants', (int) $b['restant'])) ?></span></p>
    </div>
  </article>
<?php endforeach; ?>
</div>
<?php tr_foot();
