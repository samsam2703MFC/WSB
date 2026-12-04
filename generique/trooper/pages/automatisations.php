<?php
// Automatisations : créées EN PAUSE, activées explicitement ; fuseau du client, plafond de crédits, historique.
defined('TROOPER') || exit;
$f = $ctx['firma']; $m = $ctx['membre'];
$postes = array_values(array_filter(wsm_ai_postes($pdo, (int) $f['id'], $m), fn($p) => $p['statut'] === 'actif'));
if (tr_post()) {
    if (isset($_POST['basculer'])) {
        [$ok, $msg] = wsm_ai_auto_basculer($pdo, $f, $m, (int) $_POST['basculer'], !empty($_POST['actif']));
        tr_aller('automatisations', [], $msg, $ok ? 'ok' : 'err');
    }
    if (isset($_POST['supprimer'])) {
        [$ok, $msg] = wsm_ai_auto_supprimer($pdo, $f, $m, (int) $_POST['supprimer']);
        tr_aller('automatisations', [], $msg, $ok ? 'ok' : 'err');
    }
    [$pid, $fonc] = array_pad(explode('|', (string) ($_POST['fonction_choix'] ?? ''), 2), 2, '');
    $_POST['fonction'] = $fonc;
    $p = wsm_ai_poste($pdo, (int) $f['id'], (int) $pid);
    if (!$p) tr_flash(t('Choisissez un agent actif.'), 'err');
    else {
        [$ok, $msg] = wsm_ai_auto_creer($pdo, $f, $m, $p, $_POST);
        if ($ok) tr_aller('automatisations', [], $msg);
        tr_flash($msg, 'err');
    }
}
$autos = wsm_ai_autos($pdo, (int) $f['id'], $m);
$noms = [];
foreach (wsm_ai_postes($pdo, (int) $f['id'], $m) as $p) {
    $noms[(int) $p['id']] = $p['agent']['nom'];
    foreach ((array) ($p['def']['fonctions'] ?? []) as $x) $noms['f:' . $p['id'] . ':' . $x['id']] = $x['nom'];
}
// Une phrase entière par jour de la semaine : l'accord du jour change selon la langue.
$quand = function (array $a): string {
    $h = sprintf('%02d:00', (int) $a['heure']);
    if ($a['frequence'] === 'quotidien') return t('Chaque jour à %s', $h);
    if ($a['frequence'] === 'mensuel') return t('Le %d de chaque mois à %s', (int) $a['jour'], $h);
    return match ((int) $a['jour']) {
        2 => t('Chaque mardi à %s', $h), 3 => t('Chaque mercredi à %s', $h), 4 => t('Chaque jeudi à %s', $h),
        5 => t('Chaque vendredi à %s', $h), 6 => t('Chaque samedi à %s', $h), 7 => t('Chaque dimanche à %s', $h),
        default => t('Chaque lundi à %s', $h),
    };
};
tr_head(t('Automatisations'), $ctx, 'automatisations');
?>
<h1><?= e(t('Automatisations')) ?></h1>
<p class="intro"><?= th('Une demande récurrente, confiée à un agent : le rapport du lundi, le tri du matin… Elle est créée <b>en pause</b> et ne tourne qu\'une fois activée. Heures dans votre fuseau (%s). Les actions proposées passent toujours par une validation.', $f['fuseau']) ?></p>
<section class="carte">
<?php if (!$autos): ?><?= tr_vide(t('Aucune automatisation'), t('Créez-en une ci-dessous à partir d\'un agent actif.')) ?>
<?php else: ?>
  <table class="rwd"><thead><tr><th><?= e(t('Nom')) ?></th><th><?= e(t('Agent')) ?></th><th><?= e(t('Quand')) ?></th><th><?= e(t('Prochaine')) ?></th><th><?= e(t('État')) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($autos as $a): ?>
    <tr><td data-l="<?= e(t('Nom')) ?>"><b><?= e($a['nom']) ?></b><br><small class="doux"><?= e($noms['f:' . $a['poste_id'] . ':' . $a['fonction']] ?? $a['fonction']) ?><?= (int) $a['credits_max'] > 0 ? ' · ' . e(t('%d crédits max / exécution', (int) $a['credits_max'])) : '' ?></small></td>
      <td data-l="<?= e(t('Agent')) ?>"><?= e($noms[(int) $a['poste_id']] ?? '') ?></td>
      <td data-l="<?= e(t('Quand')) ?>"><?= e($quand($a)) ?></td>
      <td data-l="<?= e(t('Prochaine')) ?>"><?= $a['actif'] ? e(tr_date($a['prochaine'], $f, true)) : '-' ?></td>
      <td data-l="<?= e(t('État')) ?>"><?= $a['actif'] ? tr_tag(t('Active'), 'ok') : tr_tag(t('En pause')) ?></td>
      <td><form method="post" class="actions"><?= tr_csrf_field() ?><input type="hidden" name="actif" value="<?= $a['actif'] ? 0 : 1 ?>">
        <button class="btn<?= $a['actif'] ? '' : ' sombre' ?>" name="basculer" value="<?= (int) $a['id'] ?>" type="submit"><?= e($a['actif'] ? t('Mettre en pause') : t('Activer')) ?></button>
        <a class="btn" href="<?= e(tr_url('taches', ['agent' => $a['poste_id']])) ?>"><?= e(t('Historique')) ?></a>
        <button class="lien danger" name="supprimer" value="<?= (int) $a['id'] ?>" type="submit" onclick="return confirm('<?= e(addslashes(t('Supprimer cette automatisation ?'))) ?>')"><?= e(t('Supprimer')) ?></button></form></td></tr>
  <?php endforeach; ?>
  </tbody></table>
<?php endif; ?>
</section>
<?php if ($postes): ?>
<section class="carte">
  <h2><?= e(t('Nouvelle automatisation')) ?></h2>
  <form method="post" class="pile"><?= tr_csrf_field() ?>
    <div class="deux">
      <label><?= e(t('Nom')) ?> <input type="text" name="nom" required maxlength="200" placeholder="<?= e(t('Rapport commercial du lundi')) ?>" value="<?= tr_val('nom') ?>"></label>
      <label><?= e(t('Agent et fonction')) ?> <select name="fonction_choix" id="fonction_choix" required>
        <?php foreach ($postes as $p): foreach (wsm_ai_fonctions($pdo, $p) as $x): if (!$x['dispo'] || $x['id'] === 'envoyer-sms') continue;   // envoyer-sms : contacts choisis à chaque demande ?>
          <option value="<?= (int) $p['id'] ?>|<?= e($x['id']) ?>"><?= e($p['agent']['nom'] . ' · ' . $x['nom']) ?></option>
        <?php endforeach; endforeach; ?></select></label>
    </div>
    <label><?= e(t('Demande')) ?> <textarea name="demande" rows="4" required maxlength="20000"><?= tr_val('demande') ?></textarea></label>
    <div class="quatre">
      <label><?= e(t('Fréquence')) ?> <select name="frequence"><option value="quotidien"><?= e(t('Chaque jour')) ?></option><option value="hebdo" selected><?= e(t('Chaque semaine')) ?></option><option value="mensuel"><?= e(t('Chaque mois')) ?></option></select></label>
      <label><?= e(t('Heure')) ?> <select name="heure"><?php for ($h = 0; $h < 24; $h++): ?><option value="<?= $h ?>"<?= $h === 8 ? ' selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option><?php endfor; ?></select></label>
      <label><?= e(t('Jour')) ?> <small><?= e(t('semaine : 1 = lundi ; mois : 1 à 28')) ?></small><input type="number" name="jour" min="1" max="28" value="1"></label>
      <label><?= e(t('Crédits max par exécution')) ?> <small><?= e(t('0 = budget de l\'agent')) ?></small><input type="number" name="credits_max" min="0" value="0"></label>
    </div>
    <div><button class="btn primaire" type="submit"><?= e(t('Créer (en pause)')) ?></button></div>
  </form>
</section>
<?php else: ?>
<?= tr_vide(t('Aucun agent actif'), t('Une automatisation se crée à partir d\'un agent actif.')) ?>
<?php endif; ?>
<?php tr_foot();
