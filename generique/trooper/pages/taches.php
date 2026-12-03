<?php
// Toutes les tâches visibles par la personne, filtrables.
defined('TROOPER') || exit;
$f = $ctx['firma']; $m = $ctx['membre'];
$postes = wsm_ai_postes($pdo, (int) $f['id'], $m);
$noms = array_column(array_map(fn($p) => ['id' => (int) $p['id'], 'n' => $p['agent']['nom']], $postes), 'n', 'id');
$filtre = [];
$statut = (string) ($_GET['statut'] ?? '');
if (isset(WSM_AI_STATUTS_TACHE[$statut])) $filtre['statut'] = $statut;
$posteId = (int) ($_GET['agent'] ?? 0);
if (isset($noms[$posteId])) $filtre['poste_id'] = $posteId;
$taches = wsm_ai_taches($pdo, (int) $f['id'], $m, $filtre, 200);
tr_head('Tâches', $ctx, 'taches');
?>
<h1>Tâches</h1>
<form method="get" class="filtres"><input type="hidden" name="p" value="taches">
  <select name="statut" aria-label="Statut"><option value="">Tous les états</option>
    <?php foreach (WSM_AI_STATUTS_TACHE as $k => $l): ?><option value="<?= e($k) ?>"<?= $statut === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
  <select name="agent" aria-label="Agent"><option value="0">Tous les agents</option>
    <?php foreach ($noms as $id => $n): ?><option value="<?= $id ?>"<?= $posteId === $id ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
  <button class="btn" type="submit">Filtrer</button>
</form>
<section class="carte">
<?php if (!$taches): ?><?= tr_vide('Aucune tâche', 'Ouvrez un agent et confiez-lui une demande.', tr_url('mes-agents'), 'Mes agents') ?>
<?php else: ?>
  <table class="rwd"><thead><tr><th>Demande</th><th>Agent</th><th>État</th><th>Mode</th><th class="num">Crédits</th><th>Date</th></tr></thead><tbody>
  <?php foreach ($taches as $t): ?>
    <tr><td data-l="Demande"><a href="<?= e(tr_url('tache', ['id' => $t['id']])) ?>">#<?= (int) $t['id'] ?> · <?= e(mb_substr((string) $t['demande'], 0, 90)) ?></a></td>
      <td data-l="Agent"><?= e($noms[(int) $t['poste_id']] ?? $t['agent_kod']) ?></td>
      <td data-l="État"><?= tr_statut_tache($t['statut']) ?></td>
      <td data-l="Mode"><?= $t['mode'] === 'demo' ? 'Démonstration' : 'Réel' ?><?= $t['test'] ? ' · test' : '' ?></td>
      <td data-l="Crédits" class="num"><?= (int) $t['credits'] ?: '—' ?></td>
      <td data-l="Date"><?= e(tr_date($t['created_at'], $f, true)) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
<?php endif; ?>
</section>
<?php tr_foot();
