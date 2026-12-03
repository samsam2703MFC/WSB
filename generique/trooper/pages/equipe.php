<?php
// Équipe et droits : qui utilise quels agents, qui peut valider.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma']; $m = $ctx['membre'];
$postes = wsm_ai_postes($pdo, (int) $f['id']);
if (tr_post()) {
    if (isset($_POST['retirer'])) {
        [$ok, $msg] = wsm_ai_membre_desactiver($pdo, $f, $m, (int) $_POST['retirer']);
        tr_aller('equipe', [], $msg, $ok ? 'ok' : 'err');
    }
    [$ok, $msg] = wsm_ai_membre_enregistrer($pdo, $f, $m, (string) ($_POST['email'] ?? ''), (string) ($_POST['nom'] ?? ''), (string) ($_POST['role'] ?? 'collaborateur'),
        array_map('intval', (array) ($_POST['postes'] ?? [])), !empty($_POST['peut_valider']));
    if ($ok) tr_aller('equipe', [], $msg);
    tr_flash($msg, 'err');
}
$membres = wsm_ai_membres($pdo, (int) $f['id']);
$edit = null;
foreach ($membres as $x) if ((int) $x['id'] === (int) ($_GET['m'] ?? 0) && $x['role'] !== 'proprietaire') $edit = $x;
$nomsPostes = array_column(array_map(fn($p) => ['id' => (int) $p['id'], 'n' => $p['agent']['nom']], $postes), 'n', 'id');
$editPostes = $edit ? (wsm_ai_postes_du_membre($edit) ?? array_keys($nomsPostes)) : [];
tr_head('Équipe', $ctx, 'equipe');
?>
<h1>Équipe et droits</h1>
<p class="intro">L'accès à un agent ne donne pas accès à tout : un collaborateur ne voit que les agents qu'on lui ouvre, leurs documents et leurs tâches.
  Les administrateurs configurent ; le propriétaire gère aussi l'abonnement et la suppression de l'espace.</p>
<section class="carte">
  <table class="rwd"><thead><tr><th>Personne</th><th>Rôle</th><th>Agents</th><th>Valide</th><th>Dernière connexion</th><th></th></tr></thead><tbody>
  <?php foreach ($membres as $x): $l = wsm_ai_postes_du_membre($x); ?>
    <tr class="<?= $x['statut'] === 'desactive' ? 'indispo' : '' ?>">
      <td data-l="Personne"><b><?= e($x['nom'] ?: $x['email']) ?></b><br><small class="doux"><?= e($x['email']) ?></small></td>
      <td data-l="Rôle"><?= e(WSM_AI_ROLES[$x['role']] ?? $x['role']) ?><?= $x['statut'] === 'invite' ? ' ' . tr_tag('Invité') : ($x['statut'] === 'desactive' ? ' ' . tr_tag('Retiré', 'err') : '') ?></td>
      <td data-l="Agents"><?= $l === null ? 'Tous' : e(implode(', ', array_filter(array_map(fn($i) => $nomsPostes[$i] ?? '', $l))) ?: 'Aucun') ?></td>
      <td data-l="Valide"><?= in_array($x['role'], ['proprietaire', 'admin'], true) || !empty($x['peut_valider']) ? 'Oui' : 'Non' ?></td>
      <td data-l="Dernière connexion"><?= e(tr_date($x['last_login'], $f, true)) ?></td>
      <td><?php if ($x['role'] !== 'proprietaire' && $x['statut'] !== 'desactive' && ($x['role'] !== 'admin' || tr_proprio($ctx))): ?>
        <form method="post" class="actions"><?= tr_csrf_field() ?><a class="btn" href="<?= e(tr_url('equipe', ['m' => $x['id']])) ?>">Modifier</a>
          <button class="lien danger" name="retirer" value="<?= (int) $x['id'] ?>" type="submit" onclick="return confirm('Retirer l\'accès de cette personne ?')">Retirer</button></form>
      <?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table>
</section>
<section class="carte">
  <h2><?= $edit ? 'Modifier ' . e($edit['email']) : 'Inviter une personne' ?></h2>
  <form method="post" class="pile"><?= tr_csrf_field() ?>
    <div class="deux">
      <label>E-mail <input type="email" name="email" required value="<?= tr_val('email', (string) ($edit['email'] ?? '')) ?>"<?= $edit ? ' readonly' : '' ?>></label>
      <label>Nom <input type="text" name="nom" maxlength="200" value="<?= tr_val('nom', (string) ($edit['nom'] ?? '')) ?>"></label>
    </div>
    <label>Rôle <select name="role">
      <option value="collaborateur">Collaborateur — utilise les agents qu'on lui ouvre</option>
      <?php if (tr_proprio($ctx)): ?><option value="admin"<?= ($edit['role'] ?? '') === 'admin' ? ' selected' : '' ?>>Administrateur — configure agents, documents, connexions, équipe</option><?php endif; ?>
    </select></label>
    <fieldset><legend>Agents ouverts (collaborateur)</legend><div class="grille-cases">
      <?php foreach ($postes as $p): ?><label class="coche"><input type="checkbox" name="postes[]" value="<?= (int) $p['id'] ?>"<?= in_array((int) $p['id'], $editPostes, true) ? ' checked' : '' ?>> <?= e($p['agent']['nom']) ?></label><?php endforeach; ?>
    </div></fieldset>
    <label class="coche"><input type="checkbox" name="peut_valider" value="1"<?= !empty($edit['peut_valider']) ? ' checked' : '' ?>> Peut valider les actions de ces agents (envoi d'un e-mail, écriture dans une API…)</label>
    <div><button class="btn primaire" type="submit"><?= $edit ? 'Enregistrer' : 'Envoyer l\'invitation' ?></button>
      <?php if ($edit): ?><a class="btn" href="<?= e(tr_url('equipe')) ?>">Annuler</a><?php endif; ?></div>
  </form>
</section>
<?php tr_foot();
