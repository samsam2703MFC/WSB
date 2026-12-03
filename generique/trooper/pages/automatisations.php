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
    if (!$p) tr_flash('Choisissez un agent actif.', 'err');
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
$jours = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];
$quand = function (array $a) use ($jours): string {
    $h = sprintf('%02d:00', (int) $a['heure']);
    return match ($a['frequence']) { 'quotidien' => "Chaque jour à $h", 'mensuel' => 'Le ' . (int) $a['jour'] . " de chaque mois à $h", default => 'Chaque ' . ($jours[(int) $a['jour']] ?? 'lundi') . " à $h" };
};
tr_head('Automatisations', $ctx, 'automatisations');
?>
<h1>Automatisations</h1>
<p class="intro">Une demande récurrente, confiée à un agent : le rapport du lundi, le tri du matin… Elle est créée <b>en pause</b> et ne tourne qu'une fois activée.
  Heures dans votre fuseau (<?= e($f['fuseau']) ?>). Les actions proposées passent toujours par une validation.</p>
<section class="carte">
<?php if (!$autos): ?><?= tr_vide('Aucune automatisation', 'Créez-en une ci-dessous à partir d\'un agent actif.') ?>
<?php else: ?>
  <table class="rwd"><thead><tr><th>Nom</th><th>Agent</th><th>Quand</th><th>Prochaine</th><th>État</th><th></th></tr></thead><tbody>
  <?php foreach ($autos as $a): ?>
    <tr><td data-l="Nom"><b><?= e($a['nom']) ?></b><br><small class="doux"><?= e($noms['f:' . $a['poste_id'] . ':' . $a['fonction']] ?? $a['fonction']) ?><?= (int) $a['credits_max'] > 0 ? ' · ' . (int) $a['credits_max'] . ' crédits max / exécution' : '' ?></small></td>
      <td data-l="Agent"><?= e($noms[(int) $a['poste_id']] ?? '') ?></td>
      <td data-l="Quand"><?= e($quand($a)) ?></td>
      <td data-l="Prochaine"><?= $a['actif'] ? e(tr_date($a['prochaine'], $f, true)) : '—' ?></td>
      <td data-l="État"><?= $a['actif'] ? tr_tag('Active', 'ok') : tr_tag('En pause') ?></td>
      <td><form method="post" class="actions"><?= tr_csrf_field() ?><input type="hidden" name="actif" value="<?= $a['actif'] ? 0 : 1 ?>">
        <button class="btn<?= $a['actif'] ? '' : ' primaire' ?>" name="basculer" value="<?= (int) $a['id'] ?>" type="submit"><?= $a['actif'] ? 'Mettre en pause' : 'Activer' ?></button>
        <a class="btn" href="<?= e(tr_url('taches', ['agent' => $a['poste_id']])) ?>">Historique</a>
        <button class="lien danger" name="supprimer" value="<?= (int) $a['id'] ?>" type="submit" onclick="return confirm('Supprimer cette automatisation ?')">Supprimer</button></form></td></tr>
  <?php endforeach; ?>
  </tbody></table>
<?php endif; ?>
</section>
<?php if ($postes): ?>
<section class="carte">
  <h2>Nouvelle automatisation</h2>
  <form method="post" class="pile"><?= tr_csrf_field() ?>
    <div class="deux">
      <label>Nom <input type="text" name="nom" required maxlength="200" placeholder="Rapport commercial du lundi" value="<?= tr_val('nom') ?>"></label>
      <label>Agent et fonction <select name="fonction_choix" id="fonction_choix" required>
        <?php foreach ($postes as $p): foreach (wsm_ai_fonctions($pdo, $p) as $x): if (!$x['dispo']) continue; ?>
          <option value="<?= (int) $p['id'] ?>|<?= e($x['id']) ?>"><?= e($p['agent']['nom'] . ' — ' . $x['nom']) ?></option>
        <?php endforeach; endforeach; ?></select></label>
    </div>
    <label>Demande <textarea name="demande" rows="4" required maxlength="20000"><?= tr_val('demande') ?></textarea></label>
    <div class="quatre">
      <label>Fréquence <select name="frequence"><option value="quotidien">Chaque jour</option><option value="hebdo" selected>Chaque semaine</option><option value="mensuel">Chaque mois</option></select></label>
      <label>Heure <select name="heure"><?php for ($h = 0; $h < 24; $h++): ?><option value="<?= $h ?>"<?= $h === 8 ? ' selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option><?php endfor; ?></select></label>
      <label>Jour <small>semaine : 1 = lundi ; mois : 1 à 28</small><input type="number" name="jour" min="1" max="28" value="1"></label>
      <label>Crédits max par exécution <small>0 = budget de l'agent</small><input type="number" name="credits_max" min="0" value="0"></label>
    </div>
    <div><button class="btn primaire" type="submit">Créer (en pause)</button></div>
  </form>
</section>
<?php else: ?>
<?= tr_vide('Aucun agent actif', 'Une automatisation se crée à partir d\'un agent actif.') ?>
<?php endif; ?>
<?php tr_foot();
