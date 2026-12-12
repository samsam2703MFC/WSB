<?php
// La page d'un agent : sa mission, ses fonctions (avec la raison de celles indisponibles), et une demande à lui confier.
defined('TROOPER') || exit;
$f = $ctx['firma']; $m = $ctx['membre'];
$p = wsm_ai_poste($pdo, (int) $f['id'], (int) ($_GET['id'] ?? 0));
if (!$p || !$p['agent'] || !wsm_ai_peut($m, 'utiliser', $p)) tr_aller('mes-agents', [], t('Agent introuvable ou non ouvert pour vous.'), 'err');

if (tr_post()) {
    // Les contacts cochés ne servent qu'à « Envoyer un SMS » (wsm_ai_tache_creer les ignore pour les autres fonctions).
    [$ok, $msg, $id] = wsm_ai_tache_creer($pdo, $f, $p, $m, (string) ($_POST['fonction'] ?? ''), (string) ($_POST['demande'] ?? ''), ['contacts' => (array) ($_POST['contacts'] ?? [])]);
    if (!$ok) { tr_flash($msg, 'err'); }
    else { tr_flash($msg !== '' ? $msg : t('Demande transmise.'), 'ok'); tr_executer_puis($id, 'tache', ['id' => $id]); }
}
$et = wsm_ai_poste_etat($pdo, $f, $p);
$fonctions = wsm_ai_fonctions($pdo, $p);
// « Envoyer un SMS » : la liste des contacts qui peuvent recevoir un SMS, à cocher (20 au plus).
$fnSms = null;
foreach ($fonctions as $x) if ($x['id'] === 'envoyer-sms' && $x['dispo']) $fnSms = $x;
$smsContacts = $fnSms ? array_values(array_filter(wsm_ai_smsc_contacts($pdo, (int) $f['id']), 'wsm_ai_smsc_envoyable')) : [];
$smsCoches = array_map('intval', array_filter((array) ($_POST['contacts'] ?? []), 'is_scalar'));
$b = wsm_ai_budget($pdo, $f, $p);
$taches = wsm_ai_taches($pdo, (int) $f['id'], $m, ['poste_id' => $p['id']], 10);
$sel = (string) ($_POST['fonction'] ?? $_GET['fonction'] ?? '');
$ill = tr_ds(wsm_ai_illustration($p, $b['humeur']));
tr_head($p['agent']['nom'], $ctx, 'mes-agents');
if ($p['agent_kod'] === 'commercial') { require_once __DIR__ . '/../catalogue_atelier.php'; echo tr_cat_onglets($pdo, $ctx, 'accueil'); }
?>
<p class="fil"><a href="<?= e(tr_url('mes-agents')) ?>"><?= e(t('Mes agents')) ?></a> › <?= e($p['agent']['nom']) ?></p>
<div class="agent-tete">
  <?php if ($ill !== ''): ?><img class="illu" src="<?= e($ill) ?>" alt="" width="120"><?php endif; ?>
  <div><div class="titre-ligne"><h1><?= e($p['agent']['nom']) ?></h1><?= tr_etat_poste($et) ?></div>
    <p class="intro"><?= e((string) ($p['def']['mission'] ?? '')) ?></p>
    <p class="doux petit"><?= e($b['remise'] ? t('%d crédits restants jusqu\'au %s', (int) $b['restant'], tr_date($b['remise'], $f)) : t('%d crédits restants pour l\'essai', (int) $b['restant'])) ?></p></div>
</div>
<div class="colonnes">
<div>
<section class="carte">
  <h2><?= e(t('Nouvelle demande')) ?></h2>
  <?php if ($et['code'] !== 'actif'): ?>
    <p><?= e($et['cause'] ?: t('Cet agent n\'est pas encore actif.')) ?></p>
    <?php if (tr_admin($ctx)): ?><p><a class="btn" href="<?= e(tr_url('poste', ['id' => $p['id']])) ?>"><?= e(t('Terminer la configuration')) ?></a></p><?php endif; ?>
  <?php else: ?>
  <form method="post" class="pile"><?= tr_csrf_field() ?>
    <label><?= e(t('Ce que vous voulez')) ?> <select name="fonction">
      <?php foreach ($fonctions as $fn): if (!$fn['dispo']) continue; ?><option value="<?= e($fn['id']) ?>"<?= $sel === $fn['id'] ? ' selected' : '' ?>><?= e($fn['nom']) ?></option><?php endforeach; ?>
    </select></label>
    <label><?= e(t('Votre demande')) ?> <small><?= e(t('Collez le texte utile (e-mail reçu, notes…). Les données sensibles sont masquées avant envoi au moteur IA.')) ?></small>
      <textarea name="demande" id="demande" rows="7" required maxlength="20000"><?= tr_val('demande') ?></textarea></label>
    <?php if (!empty($p['def']['exemples'])): ?>
      <div class="exemples petit"><span class="doux"><?= e(t('Exemples :')) ?></span>
        <?php foreach ($p['def']['exemples'] as $x): ?><button type="button" class="exemple" data-texte="<?= e($x) ?>"><?= e($x) ?></button><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if ($fnSms): ?>
    <fieldset id="sms-contacts"><legend><?= e(t('Contacts (pour %s)', $fnSms['nom'])) ?></legend>
      <p class="doux petit"><?= e(t('Cochez de 1 à 20 contacts. Seuls ceux qui ont accepté de recevoir vos SMS sont listés.')) ?>
        <?= e(t('Choisissez les contacts ici : inutile d\'écrire leur nom ou leur numéro dans la demande.')) ?></p>
      <?php foreach ($smsContacts as $c): ?><label class="coche"><input type="checkbox" name="contacts[]" value="<?= (int) $c['id'] ?>"<?= in_array((int) $c['id'], $smsCoches, true) ? ' checked' : '' ?>> <?= e((string) $c['nom']) ?>
        <small class="doux"><?= e(wsm_ai_tel_masque((string) $c['telephone'])) ?><?= (string) $c['magasin_nom'] !== '' ? ' · ' . e((string) $c['magasin_nom']) : '' ?></small></label><?php endforeach; ?>
    </fieldset>
    <?php endif; ?>
    <div><button class="btn primaire" type="submit"><?= e(t('Confier à %s', $p['agent']['nom'])) ?></button></div>
  </form>
  <?php endif; ?>
</section>
<section class="carte">
  <h2><?= e(t('Ses dernières tâches')) ?></h2>
  <?php if (!$taches): ?><p class="doux"><?= e(t('Aucune pour l\'instant.')) ?></p><?php else: ?>
  <ul class="taches"><?php foreach ($taches as $t): ?>
    <li><a href="<?= e(tr_url('tache', ['id' => $t['id']])) ?>"><span class="extrait" title="<?= e(mb_substr((string) $t['demande'], 0, 300)) ?>"><?= e(mb_substr((string) $t['demande'], 0, 120)) ?></span></a>
      <span class="meta"><?= tr_statut_tache($t['statut']) ?><?= $t['test'] ? ' ' . tr_tag(t('Test')) : '' ?> <small class="doux"><?= e(tr_date($t['created_at'], $f, true)) ?></small></span></li>
  <?php endforeach; ?></ul>
  <?php endif; ?>
</section>
</div>
<aside>
<section class="carte">
  <h2><?= e(t('Ce qu\'il sait faire')) ?></h2>
  <ul class="fonctions">
  <?php foreach ($fonctions as $fn): ?>
    <li class="<?= $fn['dispo'] ? '' : 'indispo' ?>"><b><?= e($fn['nom']) ?></b><?= $fn['apis'] ? ' <small class="doux">' . e(t('via %s', implode(', ', $fn['apis']))) . '</small>' : '' ?>
      <?php if (!$fn['dispo']): ?><small><?= e($fn['raison']) ?></small><?php endif; ?></li>
  <?php endforeach; ?>
  </ul>
</section>
<section class="carte petit">
  <h2><?= e(t('Ses limites')) ?></h2>
  <ul><?php foreach ((array) ($p['def']['limites'] ?? []) as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
  <?php if (!empty($p['def']['validation'])): ?><p><?= e(t('Toujours soumis à validation : %s.', wsm_ai_liste($p['def']['validation']))) ?></p><?php endif; ?>
</section>
</aside>
</div>
<script>
document.querySelectorAll('.exemple').forEach(function (b) {
  b.addEventListener('click', function () { var t = document.getElementById('demande'); t.value = b.getAttribute('data-texte'); t.focus(); });
});
(function () {   // les contacts SMS : visibles pour « Envoyer un SMS » seulement, 20 cases au plus
  var s = document.querySelector('select[name=fonction]'), b = document.getElementById('sms-contacts');
  if (!s || !b) return;
  var cases = b.querySelectorAll('input[type=checkbox]');
  var maj = function () { b.hidden = s.value !== 'envoyer-sms'; };
  var limite = function () { var n = b.querySelectorAll('input:checked').length; cases.forEach(function (c) { c.disabled = !c.checked && n >= 20; }); };
  s.addEventListener('change', maj);
  cases.forEach(function (c) { c.addEventListener('change', limite); });
  maj(); limite();
})();
</script>
<?php tr_foot();
