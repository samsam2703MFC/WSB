<?php
// Les actions qui attendent une décision de la personne : rien ne part sans elle.
defined('TROOPER') || exit;
$f = $ctx['firma']; $m = $ctx['membre'];
$liste = wsm_ai_a_valider($pdo, $f, $m);
$exp = (int) wsm_ai_param($pdo, 'validation_heures');
$postes = wsm_ai_postes($pdo, (int) $f['id'], $m);
$noms = array_column(array_map(fn($p) => ['id' => (int) $p['id'], 'n' => $p['agent']['nom']], $postes), 'n', 'id');
tr_head('Validations', $ctx, 'validations');
?>
<h1>Validations</h1>
<p class="intro">Ce que vos agents proposent d'envoyer ou de modifier. Vous approuvez, corrigez ou refusez. Sans décision sous <?= $exp ?> heures, la proposition expire et rien n'est envoyé.</p>
<section class="carte">
<?php if (!$liste): ?><?= tr_vide('Rien à valider', 'Les propositions de vos agents apparaîtront ici.') ?>
<?php else: ?>
  <ul class="taches">
  <?php foreach ($liste as $t): $a = json_decode((string) $t['action_json'], true) ?: []; $n = count((array) ($a['appels'] ?? []));
        $reste = max(0, (int) ceil((strtotime((string) $t['updated_at']) + $exp * 3600 - time()) / 3600)); ?>
    <li><a href="<?= e(tr_url('tache', ['id' => $t['id']])) ?>"><b><?= e($noms[(int) $t['poste_id']] ?? '') ?></b>
      <span class="extrait"><?= $n ? e("$n appel(s) d'API à valider") : e(trim(($a['objet'] ?? '') !== '' ? $a['objet'] : mb_substr((string) ($a['contenu'] ?? ''), 0, 100))) ?></span></a>
      <span class="meta"><?= tr_tag('Expire dans ' . $reste . ' h', $reste < 12 ? 'warn' : '') ?></span></li>
  <?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
<?php tr_foot();
