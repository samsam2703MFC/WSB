<?php
// Centre de confidentialité (spec §13) : ce qui est gardé, combien de temps, et les actions pour l'effacer.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma']; $m = $ctx['membre'];
$postes = wsm_ai_postes($pdo, (int) $f['id']);
$recent = (time() - (int) ($_SESSION['tr']['at'] ?? 0)) < 15 * 60;

if (tr_post()) {
    if (isset($_POST['nettoyer'])) {
        [$ok, $msg] = wsm_ai_nettoyer_tests($pdo, $f, $m);
        tr_aller('confidentialite', [], $msg, $ok ? 'ok' : 'err');
    }
    if (isset($_POST['effacer'])) {
        if (empty($_POST['sur'])) tr_aller('confidentialite', [], 'Cochez la case de confirmation.', 'err');
        [$ok, $msg] = wsm_ai_effacer_historique($pdo, $f, $m, (int) $_POST['poste']);
        tr_aller('confidentialite', [], $msg, $ok ? 'ok' : 'err');
    }
    if (isset($_POST['relien'])) {
        wsm_ai_connexion_demander($pdo, (string) $m['email'], tr_ip());
        tr_aller('confidentialite', [], 'Un lien de reconnexion vient de partir à ' . $m['email'] . '. Ouvrez-le, puis revenez ici.');
    }
    if (isset($_POST['supprimer_espace'])) {
        if (!$recent) tr_aller('confidentialite', [], 'Pour supprimer l\'espace, reconnectez-vous d\'abord (lien par e-mail).', 'err');
        [$ok, $msg] = wsm_ai_espace_supprimer($pdo, $f, $m, (string) ($_POST['confirmation'] ?? ''));
        if (!$ok) tr_aller('confidentialite', [], $msg, 'err');
        unset($_SESSION['tr']['firma']);
        tr_aller('choisir', [], 'Espace supprimé. ' . $msg . ' Les commandes et factures restent dans la boutique, selon leur durée légale.');
    }
}
$sources = wsm_ai_sources($pdo, (int) $f['id']);
$parType = array_count_values(array_column($sources, 'donnees'));
$apis = wsm_ai_apis($pdo, (int) $f['id']);
$st = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_taches WHERE firma_id = ? AND test = 1");
$st->execute([(int) $f['id']]);
$nbTests = (int) $st->fetchColumn();
$st = $pdo->prepare("SELECT poste_id, COUNT(*) n FROM wsm_ai_taches WHERE firma_id = ? GROUP BY poste_id");
$st->execute([(int) $f['id']]);
$nbTaches = array_column($st->fetchAll() ?: [], 'n', 'poste_id');
tr_head('Confidentialité', $ctx, 'confidentialite');
?>
<h1>Confidentialité</h1>
<p class="intro">Ce que Trooper garde pour <?= e($f['nom']) ?>, combien de temps, et comment l'effacer. Effacer chez Trooper ne supprime rien dans vos propres outils
  (CRM, messagerie…) : c'est une action distincte, chez eux.</p>
<div class="colonnes">
<div>
  <section class="carte">
    <h2>Ce qui est conservé</h2>
    <ul>
      <li><b><?= count($sources) ?></b> document(s) : <?= e(implode(', ', array_map(fn($k, $n) => $n . ' ' . mb_strtolower(WSM_AI_SOURCES_DONNEES[$k] ?? $k), array_keys($parType), $parType)) ?: 'aucun') ?>.
        <a href="<?= e(tr_url('connaissances')) ?>">Gérer</a></li>
      <li><b><?= array_sum($nbTaches) ?></b> tâche(s) et leurs résultats, dont <?= $nbTests ?> de test.</li>
      <li><b><?= count($apis) ?></b> API connectée(s), jetons chiffrés. <a href="<?= e(tr_url('connexions')) ?>">Déconnecter</a></li>
      <li>La consommation (crédits, sans aucun contenu) et un journal des actions, sans contenu.</li>
    </ul>
    <h3>Durées</h3>
    <ul class="petit">
      <?php foreach ($postes as $p): if (empty($p['def']['conservation'])) continue; ?><li><b><?= e($p['agent']['nom']) ?></b> : <?= e($p['def']['conservation']) ?></li><?php endforeach; ?>
      <li>Fin d'essai ou d'abonnement : données gardées <?= (int) wsm_ai_param($pdo, 'retention_jours') ?> jours, puis supprimées.<?= $f['purge_le'] ? ' Date prévue : ' . e(tr_date($f['purge_le'], $f)) . '.' : '' ?></li>
      <li>Sauvegardes du serveur : effacées au fil de leur rotation (30 jours au plus).</li>
      <li>Le moteur IA (Claude, Anthropic) reçoit les extraits utiles à chaque tâche, données sensibles masquées ; il ne s'en sert pas pour s'entraîner.</li>
    </ul>
  </section>
  <section class="carte">
    <h2>Exporter</h2>
    <p class="petit">Tout ce que Trooper garde pour vous, en un fichier JSON : entreprise, membres, agents et réglages, documents, tâches, automatisations, API (sans jetons), consommation, journal.</p>
    <p><a class="btn" href="<?= e(tr_url('export')) ?>">Télécharger l'export</a></p>
  </section>
  <?php $journal = wsm_ai_journal_lire($pdo, (int) $f['id'], 30); ?>
  <section class="carte">
    <h2>Journal</h2>
    <p class="petit">Les dernières actions sur votre espace, sans aucun contenu. Chaque accès du support Trooper y figure, avec son motif.</p>
    <?php if (!$journal): ?>
      <p class="petit">Rien pour l'instant.</p>
    <?php else: ?>
      <table class="rwd">
        <thead><tr><th>Date</th><th>Action</th><th>Par</th></tr></thead>
        <tbody>
        <?php foreach ($journal as $j): $sup = (string) $j['action'] === 'acces_support'; ?>
          <tr>
            <td data-l="Date" class="petit"><?= e(tr_date((string) $j['created_at'], $f, true)) ?></td>
            <td data-l="Action"><?= $sup ? tr_tag('Accès support', 'warn') . ' ' : e(TR_JOURNAL[(string) $j['action']] ?? ucfirst(str_replace('_', ' ', (string) $j['action']))) ?>
              <?php if ((string) $j['detail'] !== ''): ?><div class="petit"><?= e((string) $j['detail']) ?></div><?php endif; ?></td>
            <td data-l="Par" class="petit"><?= e((string) $j['acteur']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>
</div>
<aside>
  <section class="carte">
    <h2>Nettoyer les données de test</h2>
    <p class="petit">Supprime les tâches de test (<?= $nbTests ?>) et les documents marqués « données fictives » (<?= (int) ($parType['fictives'] ?? 0) ?>).</p>
    <form method="post"><?= tr_csrf_field() ?><button class="btn" name="nettoyer" value="1" type="submit">Nettoyer</button></form>
  </section>
  <section class="carte">
    <h2>Effacer l'historique d'un agent</h2>
    <p class="petit">Conversations, résultats et validations de cet agent. Ses réglages et ses documents restent. Les crédits consommés ne sont pas remboursés.</p>
    <form method="post" class="pile"><?= tr_csrf_field() ?>
      <select name="poste"><?php foreach ($postes as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['agent']['nom']) ?> (<?= (int) ($nbTaches[$p['id']] ?? 0) ?> tâche(s))</option><?php endforeach; ?></select>
      <label class="coche petit"><input type="checkbox" name="sur" value="1"> Je comprends que cet historique sera définitivement effacé.</label>
      <button class="btn" name="effacer" value="1" type="submit">Effacer l'historique</button></form>
  </section>
  <?php if (tr_proprio($ctx)): ?>
  <section class="carte zone-danger">
    <h2>Supprimer l'espace</h2>
    <p class="petit">Supprime définitivement : documents, tâches et résultats, validations, automatisations, API et jetons, réglages des agents, accès de toute l'équipe.
      Restent : la consommation agrégée, un journal minimal, et dans la boutique les commandes et factures (obligation légale). Ce n'est pas réversible.</p>
    <?php if (!$recent): ?>
      <p class="petit">Par sécurité, reconnectez-vous d'abord : nous envoyons un lien à <?= e($m['email']) ?>.</p>
      <form method="post"><?= tr_csrf_field() ?><button class="btn" name="relien" value="1" type="submit">Recevoir un lien de reconnexion</button></form>
    <?php else: ?>
      <form method="post" class="pile" onsubmit="return confirm('Supprimer définitivement l\'espace <?= e(addslashes($f['nom'])) ?> ?')"><?= tr_csrf_field() ?>
        <label>Recopiez le nom de l'entreprise : <b><?= e($f['nom']) ?></b><input type="text" name="confirmation" required autocomplete="off"></label>
        <button class="btn danger" name="supprimer_espace" value="1" type="submit">Supprimer définitivement</button></form>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</aside>
</div>
<?php tr_foot();
