<?php
// Consommation et budgets par poste : des crédits, l'humeur de Troop, et les plafonds.
// Un collaborateur n'y voit, en lecture seule, que la carte Solde (ni bouton, ni lien vers les plafonds).
defined('TROOPER') || exit;
$f = $ctx['firma'];
$postes = wsm_ai_postes($pdo, (int) $f['id']);
$mois = [];
for ($i = 5; $i >= 0; $i--) $mois[] = date('Y-m', (int) strtotime(date('Y-m-01') . " -$i month"));
$st = $pdo->prepare("SELECT agent_kod, mois, SUM(credits) c, SUM(appels) n FROM wsm_ai_conso WHERE firma_id = ? AND mois >= ? GROUP BY agent_kod, mois");
$st->execute([(int) $f['id'], $mois[0]]);
$hist = [];
foreach ($st->fetchAll() ?: [] as $r) $hist[(string) $r['agent_kod']][(string) $r['mois']] = [(int) $r['c'], (int) $r['n']];
$humeurs = [1 => t('Ravi'), 2 => t('Serein'), 3 => t('Attentif'), 4 => t('Sur la réserve'), 5 => t('À bout de crédits')];
$global = wsm_ai_conso_mois_firma($pdo, (int) $f['id']);
tr_head(t('Consommation'), $ctx, 'conso');
?>
<h1><?= e(t('Consommation')) ?></h1>
<p class="intro"><?= e(t('Chaque tâche consomme des crédits, selon sa taille. Les crédits du mois de l\'agent paient d\'abord, puis le solde de l\'entreprise, s\'il couvre la tâche. Sinon la tâche est refusée avant de commencer : jamais de dépassement facturé. Alertes à 80 % et 100 %.')) ?></p>
<?= tr_solde_carte($ctx, $pdo) ?>
<?php if (!tr_admin($ctx)) { tr_foot(); return; } ?>
<?php if ((int) $f['budget_global'] > 0): ?>
<section class="carte"><h2><?= e(t('Plafond de l\'entreprise')) ?></h2>
  <p><?= e(t('%d crédits utilisés ce mois sur %d, tous agents.', (int) $global, (int) $f['budget_global'])) ?> <a href="<?= e(tr_url('entreprise')) ?>"><?= e(t('Modifier')) ?></a></p>
  <div class="barre"><span style="width:<?= min(100, round($global / max(1, (int) $f['budget_global']) * 100)) ?>%"></span></div></section>
<?php endif; ?>
<div class="grille-postes">
<?php foreach ($postes as $p): $b = wsm_ai_budget($pdo, $f, $p); $ill = tr_ds(wsm_ai_illustration($p, $b['humeur'])); $pc = min(100, round($b['ratio'] * 100)); ?>
  <article class="carte poste">
    <?php if ($ill !== ''): ?><img class="illu" src="<?= e($ill) ?>" alt="<?= e(t('Troop : %s', $humeurs[$b['humeur']])) ?>" loading="lazy"><?php endif; ?>
    <div class="poste-txt">
      <h2><?= e($p['agent']['nom']) ?></h2>
      <p class="doux petit"><?= e($humeurs[$b['humeur']]) ?></p>
      <div class="barre<?= $b['humeur'] >= 4 ? ' haute' : '' ?>" role="progressbar" aria-valuenow="<?= $pc ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?= $pc ?>%"></span></div>
      <p class="petit"><?= $b['reserve'] ? th('<b>%d</b> crédits restants · %d utilisés · %d réservés · plafond %d', (int) $b['restant'], (int) $b['utilise'], (int) $b['reserve'], (int) $b['plafond'])
                                          : th('<b>%d</b> crédits restants · %d utilisés · plafond %d', (int) $b['restant'], (int) $b['utilise'], (int) $b['plafond']) ?></p>
      <p class="doux petit"><?= e($b['essai'] ? t('Budget pour toute la durée de l\'essai.') : t('Remise à zéro le %s.', tr_date($b['remise'], $f))) ?>
        <a href="<?= e(tr_url('poste', ['id' => $p['id']])) ?>#test"><?= e(t('Plafond de l\'agent')) ?></a></p>
    </div>
  </article>
<?php endforeach; ?>
</div>
<?php if ($postes): ?>
<section class="carte">
  <h2><?= e(t('Six derniers mois')) ?></h2>
  <table class="rwd"><thead><tr><th><?= e(t('Agent')) ?></th><?php foreach ($mois as $mm): ?><th class="num"><?= e(substr($mm, 5) . '/' . substr($mm, 2, 2)) ?></th><?php endforeach; ?></tr></thead><tbody>
  <?php foreach ($postes as $p): ?>
    <tr><td data-l="<?= e(t('Agent')) ?>"><?= e($p['agent']['nom']) ?></td>
      <?php foreach ($mois as $mm): $h = $hist[$p['agent_kod']][$mm] ?? [0, 0]; ?><td class="num" data-l="<?= e($mm) ?>"><?= $h[0] ?: '-' ?><?= $h[1] ? '<br><small class="doux">' . e(t('%d tâche(s)', $h[1])) . '</small>' : '' ?></td><?php endforeach; ?></tr>
  <?php endforeach; ?>
  </tbody></table>
  <p class="doux petit"><?= e(t('Effacer des conversations ne rembourse pas les crédits déjà consommés.')) ?></p>
</section>
<?php endif; ?>
<?php tr_foot();
