<?php
// Les actions qui attendent une décision de la personne : rien ne part sans elle.
defined('TROOPER') || exit;
$f = $ctx['firma']; $m = $ctx['membre'];
$liste = wsm_ai_a_valider($pdo, $f, $m);
$exp = (int) wsm_ai_param($pdo, 'validation_heures');
$postes = wsm_ai_postes($pdo, (int) $f['id'], $m);
$noms = array_column(array_map(fn($p) => ['id' => (int) $p['id'], 'n' => $p['agent']['nom']], $postes), 'n', 'id');
tr_head(t('Validations'), $ctx, 'validations');
?>
<h1><?= e(t('Validations')) ?></h1>
<p class="intro"><?= e(t('Ce que vos agents proposent d\'envoyer ou de modifier. Vous approuvez, corrigez ou refusez. Sans décision sous %d heures, la proposition expire et rien n\'est envoyé.', $exp)) ?></p>
<section class="carte">
<?php if (!$liste): ?><?= tr_vide(t('Rien à valider'), t('Les propositions de vos agents apparaîtront ici.')) ?>
<?php else: ?>
  <ul class="taches">
  <?php foreach ($liste as $t): $a = json_decode((string) $t['action_json'], true) ?: []; $n = count((array) ($a['appels'] ?? []));
        $reste = max(0, (int) ceil((strtotime((string) $t['updated_at']) + $exp * 3600 - time()) / 3600)); ?>
    <li><a href="<?= e(tr_url('tache', ['id' => $t['id']])) ?>"><b><?= e($noms[(int) $t['poste_id']] ?? '') ?></b>
      <?php $extrait = $n ? t('%d appel(s) d\'API à valider', $n) : trim(($a['objet'] ?? '') !== '' ? $a['objet'] : mb_substr((string) ($a['contenu'] ?? ''), 0, 100)); ?>
      <span class="extrait" title="<?= e($extrait) ?>"><?= e($extrait) ?></span></a>
      <span class="meta"><?= tr_tag(t('Expire dans %d h', $reste), $reste < 12 ? 'warn' : '') ?></span></li>
  <?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
<?php tr_foot();
