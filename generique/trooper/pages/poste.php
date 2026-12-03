<?php
// Étapes 5 et 6 — Configurer un agent, le tester, l'activer. La page répond aux questions du guide (spec §7).
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma']; $m = $ctx['membre'];
$p = wsm_ai_poste($pdo, (int) $f['id'], (int) ($_GET['id'] ?? 0));
if (!$p || !$p['agent']) tr_aller('agents', [], 'Agent introuvable.', 'err');

if (tr_post()) {
    $q = ['id' => $p['id']];
    if (isset($_POST['configurer'])) {
        [$ok, $msg] = wsm_ai_poste_configurer($pdo, $f, $m, $p, (array) ($_POST['c'] ?? []), (int) ($_POST['budget_client'] ?? 0));
        tr_aller('poste', $q, $msg, $ok ? 'ok' : 'err');
    }
    if (isset($_POST['tester'])) {
        $fonc = (string) ($_POST['fonction'] ?? '');
        [$ok, $msg, $id] = wsm_ai_tache_creer($pdo, $f, $p, $m, $fonc, (string) ($_POST['demande'] ?? ''), ['test' => true]);
        if (!$ok) tr_aller('poste', $q, $msg, 'err');
        tr_flash('Test lancé.' . ($msg !== '' ? ' ' . $msg : ''));
        tr_executer_puis($id, 'tache', ['id' => $id]);
    }
    if (isset($_POST['activer'])) {
        [$ok, $msg] = wsm_ai_poste_activer($pdo, $f, $m, $p);
        tr_aller($ok ? 'agent' : 'poste', $q, $msg, $ok ? 'ok' : 'err');
    }
}
$d = $p['def'];
$et = wsm_ai_poste_etat($pdo, $f, $p);
$pr = wsm_ai_poste_prerequis($pdo, $f, $p);
$fonctions = wsm_ai_fonctions($pdo, $p);
$conn = wsm_ai_connecteurs($pdo);
$b = wsm_ai_budget($pdo, $f, $p);
$profils = wsm_ai_profils($pdo);
$sources = wsm_ai_sources($pdo, (int) $f['id'], null, (int) $p['id']);
$tests = wsm_ai_taches($pdo, (int) $f['id'], null, ['poste_id' => $p['id'], 'test' => 1], 5);
$niveaux = ['lire' => 'Consulter', 'preparer' => 'Préparer un brouillon', 'agir' => 'Agir (après validation)'];
tr_head($p['agent']['nom'], $ctx, 'agents');
?>
<p class="fil"><a href="<?= e(tr_url('agents')) ?>">Agents</a> › <?= e($p['agent']['nom']) ?></p>
<div class="titre-ligne"><h1><?= e($p['agent']['nom']) ?></h1><?= tr_etat_poste($et) ?></div>
<?php if ($et['cause'] !== ''): ?><p class="intro"><?= e($et['cause']) ?></p><?php endif; ?>

<div class="colonnes">
<div>
  <section class="carte">
    <h2>À quoi il sert</h2>
    <p><?= e((string) ($d['mission'] ?? '')) ?></p>
    <?php if (!empty($d['resultats'])): ?><ul><?php foreach ($d['resultats'] as $r): ?><li><?= e($r) ?></li><?php endforeach; ?></ul><?php endif; ?>
  </section>

  <section class="carte">
    <h2>Réglages</h2>
    <form method="post" class="pile"><?= tr_csrf_field() ?>
      <?php foreach ((array) ($d['champs'] ?? []) as $c): ?>
        <label><?= e($c['label']) ?><?= !empty($c['requis']) ? ' <small>(obligatoire)</small>' : '' ?>
          <?php if (($c['aide'] ?? '') !== ''): ?><small><?= e($c['aide']) ?></small><?php endif; ?>
          <textarea name="c[<?= e($c['id']) ?>]" rows="2" maxlength="1000"<?= !empty($c['requis']) ? ' required' : '' ?>><?= e((string) ($p['config'][$c['id']] ?? '')) ?></textarea></label>
      <?php endforeach; ?>
      <label>Plafond de crédits de cet agent <small>Au plus <?= (int) $p['credits_mois'] ?> (<?= $b['essai'] ? 'pour l\'essai' : 'par mois' ?>). 0 = le plafond de votre offre.</small>
        <input type="number" name="budget_client" min="0" max="<?= (int) $p['credits_mois'] ?>" value="<?= (int) $p['budget_client'] ?>"></label>
      <div><button class="btn primaire" name="configurer" value="1" type="submit">Enregistrer les réglages</button>
        <small class="doux">Modifier les réglages d'un agent pas encore actif demande un nouveau test.</small></div>
    </form>
  </section>

  <section class="carte" id="test">
    <h2>Tester mon agent</h2>
    <?php if (!$pr['ok']): ?>
      <p>Avant le test, il manque :</p>
      <ul class="manque"><?php foreach ($pr['manque'] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul>
      <p><a class="btn" href="<?= e(tr_url('connaissances', ['poste' => $p['id']])) ?>">Ajouter mes documents</a></p>
    <?php elseif ($et['code'] === 'expire' || $et['code'] === 'suspendu'): ?>
      <p class="doux"><?= e($et['cause']) ?></p>
    <?php else: ?>
      <p class="doux">Une tâche représentative, en <b>mode test</b> : le résultat et les actions prévues s'affichent en aperçu ; rien n'est envoyé,
        aucune écriture n'est faite dans vos outils. Les lectures de vos API, elles, sont réelles.</p>
      <form method="post" class="pile"><?= tr_csrf_field() ?>
        <label>Fonction <select name="fonction">
          <?php foreach ($fonctions as $fn): if (!$fn['dispo']) continue; ?><option value="<?= e($fn['id']) ?>"><?= e($fn['nom']) ?></option><?php endforeach; ?>
        </select></label>
        <label>Demande de test <textarea name="demande" rows="4" required><?= e((string) ($d['test']['demande'] ?? '')) ?></textarea></label>
        <p class="doux petit">Résultat attendu : <?= e((string) ($d['test']['attendu'] ?? '')) ?></p>
        <div><button class="btn primaire" name="tester" value="1" type="submit">Lancer le test</button></div>
      </form>
      <?php if ($tests): ?><p class="petit">Derniers tests :
        <?php foreach ($tests as $t): ?><a href="<?= e(tr_url('tache', ['id' => $t['id']])) ?>">#<?= (int) $t['id'] ?></a> <?= tr_statut_tache($t['statut']) ?> <?php endforeach; ?></p><?php endif; ?>
      <?php if ($et['code'] === 'pret_a_activer'): ?>
        <form method="post" class="activer"><?= tr_csrf_field() ?><p>Le test a réussi. L'activation ne souscrit aucun abonnement.</p>
          <button class="btn primaire" name="activer" value="1" type="submit">Activer <?= e($p['agent']['nom']) ?></button></form>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>

<aside>
  <section class="carte">
    <h2>Ce qu'il peut faire</h2>
    <ul class="fonctions">
    <?php foreach ($fonctions as $fn): ?>
      <li class="<?= $fn['dispo'] ? '' : 'indispo' ?>"><b><?= e($fn['nom']) ?></b>
        <span class="doux petit"><?= e($niveaux[$fn['niveau']] ?? $fn['niveau']) ?><?= $fn['apis'] ? ' · via ' . e(implode(', ', $fn['apis'])) : '' ?></span>
        <?php if (!$fn['dispo']): ?><small><?= e($fn['raison']) ?> <a href="<?= e(tr_url('connexions')) ?>">Connexions</a></small><?php endif; ?></li>
    <?php endforeach; ?>
    </ul>
  </section>
  <section class="carte">
    <h2>Ce qu'il lui faut</h2>
    <?php foreach (['indispensables' => 'Indispensable', 'recommandees' => 'Recommandé', 'facultatives' => 'Facultatif'] as $k => $l): if (empty($d['sources'][$k])) continue; ?>
      <p class="petit"><b><?= $l ?></b> : <?= e(implode(' ; ', $d['sources'][$k])) ?></p>
    <?php endforeach; ?>
    <p class="petit">Documents disponibles pour lui : <b><?= count($sources) ?></b> — <a href="<?= e(tr_url('connaissances', ['poste' => $p['id']])) ?>">gérer</a></p>
    <?php if (!empty($d['connexions'])): ?>
      <p class="petit"><b>Connexions utiles</b> : <?= e(implode(', ', array_map(fn($c) => $conn[$c]['nom'] ?? $c, $d['connexions']))) ?>.
        Sans elles, il travaille sur vos documents et prépare des brouillons que vous envoyez.</p>
    <?php endif; ?>
  </section>
  <section class="carte">
    <h2>Validation et limites</h2>
    <?php if (!empty($d['validation'])): ?><p class="petit"><b>Toujours validé par un humain</b> : <?= e(implode(' ; ', $d['validation'])) ?>.</p><?php endif; ?>
    <ul class="petit"><?php foreach ((array) ($d['limites'] ?? []) as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
    <p class="petit">Qui valide : le propriétaire, les administrateurs et les collaborateurs autorisés (<a href="<?= e(tr_url('equipe')) ?>">Équipe</a>).</p>
  </section>
  <section class="carte">
    <h2>Données et consommation</h2>
    <p class="petit"><?= e((string) ($d['conservation'] ?? '')) ?></p>
    <p class="petit">Crédits : <?= (int) $b['utilise'] ?> utilisés, <?= (int) $b['restant'] ?> restants sur <?= (int) $b['plafond'] ?><?= $b['remise'] ? ', remise à zéro le ' . e(tr_date($b['remise'], $f)) : ' pour l\'essai' ?>.</p>
    <p class="petit doux">Modèle : <?= e(implode(', ', array_unique(array_map(fn($fn) => $profils[$fn['type_tache']]['nom'] ?? $fn['type_tache'], $fonctions)))) ?> — Claude, choisi par Trooper selon la tâche.</p>
  </section>
</aside>
</div>
<?php tr_foot();
