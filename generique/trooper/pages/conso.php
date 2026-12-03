<?php
// Consommation et budgets par poste : des crédits, l'humeur de Troop, et les plafonds.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma'];
$postes = wsm_ai_postes($pdo, (int) $f['id']);
$mois = [];
for ($i = 5; $i >= 0; $i--) $mois[] = date('Y-m', (int) strtotime(date('Y-m-01') . " -$i month"));
$st = $pdo->prepare("SELECT agent_kod, mois, SUM(credits) c, SUM(appels) n FROM wsm_ai_conso WHERE firma_id = ? AND mois >= ? GROUP BY agent_kod, mois");
$st->execute([(int) $f['id'], $mois[0]]);
$hist = [];
foreach ($st->fetchAll() ?: [] as $r) $hist[(string) $r['agent_kod']][(string) $r['mois']] = [(int) $r['c'], (int) $r['n']];
$humeurs = [1 => 'Ravi', 2 => 'Serein', 3 => 'Attentif', 4 => 'Sur la réserve', 5 => 'À bout de crédits'];
$global = wsm_ai_conso_mois_firma($pdo, (int) $f['id']);
tr_head('Consommation', $ctx, 'conso');
?>
<h1>Consommation</h1>
<p class="intro">Chaque tâche consomme des crédits, selon sa taille. Une tâche qui dépasserait le budget restant est refusée avant de commencer :
  jamais de dépassement facturé. Alertes à 80 % et 100 %.</p>
<?php if ((int) $f['budget_global'] > 0): ?>
<section class="carte"><h2>Plafond de l'entreprise</h2>
  <p><?= $global ?> crédits utilisés ce mois sur <?= (int) $f['budget_global'] ?>, tous agents. <a href="<?= e(tr_url('entreprise')) ?>">Modifier</a></p>
  <div class="barre"><span style="width:<?= min(100, round($global / max(1, (int) $f['budget_global']) * 100)) ?>%"></span></div></section>
<?php endif; ?>
<div class="grille-postes">
<?php foreach ($postes as $p): $b = wsm_ai_budget($pdo, $f, $p); $ill = tr_ds(wsm_ai_illustration($p, $b['humeur'])); $pc = min(100, round($b['ratio'] * 100)); ?>
  <article class="carte poste">
    <?php if ($ill !== ''): ?><img class="illu" src="<?= e($ill) ?>" alt="Troop : <?= e($humeurs[$b['humeur']]) ?>" loading="lazy"><?php endif; ?>
    <div class="poste-txt">
      <h2><?= e($p['agent']['nom']) ?></h2>
      <p class="doux petit"><?= e($humeurs[$b['humeur']]) ?></p>
      <div class="barre<?= $b['humeur'] >= 4 ? ' haute' : '' ?>" role="progressbar" aria-valuenow="<?= $pc ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?= $pc ?>%"></span></div>
      <p class="petit"><b><?= (int) $b['restant'] ?></b> crédits restants · <?= (int) $b['utilise'] ?> utilisés<?= $b['reserve'] ? ' · ' . (int) $b['reserve'] . ' réservés' : '' ?> · plafond <?= (int) $b['plafond'] ?></p>
      <p class="doux petit"><?= $b['essai'] ? 'Budget pour toute la durée de l\'essai.' : 'Remise à zéro le ' . e(tr_date($b['remise'], $f)) . '.' ?>
        <a href="<?= e(tr_url('poste', ['id' => $p['id']])) ?>#test">Plafond de l'agent</a></p>
    </div>
  </article>
<?php endforeach; ?>
</div>
<?php if ($postes): ?>
<section class="carte">
  <h2>Six derniers mois</h2>
  <table class="rwd"><thead><tr><th>Agent</th><?php foreach ($mois as $mm): ?><th class="num"><?= e(substr($mm, 5) . '/' . substr($mm, 2, 2)) ?></th><?php endforeach; ?></tr></thead><tbody>
  <?php foreach ($postes as $p): ?>
    <tr><td data-l="Agent"><?= e($p['agent']['nom']) ?></td>
      <?php foreach ($mois as $mm): $h = $hist[$p['agent_kod']][$mm] ?? [0, 0]; ?><td class="num" data-l="<?= e($mm) ?>"><?= $h[0] ?: '—' ?><?= $h[1] ? '<br><small class="doux">' . $h[1] . ' tâche(s)</small>' : '' ?></td><?php endforeach; ?></tr>
  <?php endforeach; ?>
  </tbody></table>
  <p class="doux petit">Effacer des conversations ne rembourse pas les crédits déjà consommés.</p>
</section>
<?php endif; ?>
<?php tr_foot();
