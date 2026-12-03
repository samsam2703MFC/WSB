<?php
// Centre de confidentialité (spec §13) : ce qui est gardé, combien de temps, et les actions pour l'effacer.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma']; $m = $ctx['membre'];
$postes = wsm_ai_postes($pdo, (int) $f['id']);
$recent = (time() - (int) ($_SESSION['tr']['at'] ?? 0)) < 15 * 60;
// Session par téléphone : l'identité se reprouve par un code SMS au numéro de la session (but « reconnexion »).
$parSms = $ctx['tel'] !== '' && wsm_ai_sms_actif();

if (tr_post()) {
    if (isset($_POST['nettoyer'])) {
        [$ok, $msg] = wsm_ai_nettoyer_tests($pdo, $f, $m);
        tr_aller('confidentialite', [], $msg, $ok ? 'ok' : 'err');
    }
    if (isset($_POST['effacer'])) {
        if (empty($_POST['sur'])) tr_aller('confidentialite', [], t('Cochez la case de confirmation.'), 'err');
        [$ok, $msg] = wsm_ai_effacer_historique($pdo, $f, $m, (int) $_POST['poste']);
        tr_aller('confidentialite', [], $msg, $ok ? 'ok' : 'err');
    }
    if (isset($_POST['recode']) && $parSms) {
        $r = wsm_ai_code_envoyer($pdo, 'reconnexion', $ctx['tel'], '', 0, tr_ip(), wsm_ai_langue());
        if ($r === 'ok') tr_code_attendre('reconnexion', $ctx['tel']);
        tr_aller('confidentialite', [], $r === 'limit' ? t('Trop de demandes. Réessayez dans quelques minutes.') : t('L\'envoi du SMS a échoué. Réessayez dans un instant.'), 'err');
    }
    if (isset($_POST['relien']) && !$parSms) {
        wsm_ai_connexion_demander($pdo, (string) $m['email'], tr_ip());
        tr_aller('confidentialite', [], t('Un lien de reconnexion vient de partir à %s. Ouvrez-le, puis revenez ici.', $m['email']));
    }
    if (isset($_POST['supprimer_espace'])) {
        if (!$recent) tr_aller('confidentialite', [], $parSms ? t('Pour supprimer l\'espace, confirmez d\'abord votre identité (code par SMS).') : t('Pour supprimer l\'espace, reconnectez-vous d\'abord (lien par e-mail).'), 'err');
        [$ok, $msg] = wsm_ai_espace_supprimer($pdo, $f, $m, (string) ($_POST['confirmation'] ?? ''));
        if (!$ok) tr_aller('confidentialite', [], $msg, 'err');
        unset($_SESSION['tr']['firma']);
        tr_aller('choisir', [], t('Espace supprimé. %s Les commandes et factures restent dans la boutique, selon leur durée légale.', $msg));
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
tr_head(t('Confidentialité'), $ctx, 'confidentialite');
?>
<h1><?= e(t('Confidentialité')) ?></h1>
<p class="intro"><?= e(t('Ce que Trooper garde pour %s, combien de temps, et comment l\'effacer. Effacer chez Trooper ne supprime rien dans vos propres outils (CRM, messagerie…) : c\'est une action distincte, chez eux.', $f['nom'])) ?></p>
<div class="colonnes">
<div>
  <section class="carte">
    <h2><?= e(t('Ce qui est conservé')) ?></h2>
    <ul>
      <li><?= th('<b>%d</b> document(s) : %s.', count($sources), implode(', ', array_map(fn($k, $n) => $n . ' ' . mb_strtolower(t(WSM_AI_SOURCES_DONNEES[$k] ?? $k)), array_keys($parType), $parType)) ?: t('aucun')) ?>
        <a href="<?= e(tr_url('connaissances')) ?>"><?= e(t('Gérer')) ?></a></li>
      <li><?= th('<b>%d</b> tâche(s) et leurs résultats, dont %d de test.', (int) array_sum($nbTaches), $nbTests) ?></li>
      <li><?= th('<b>%d</b> API connectée(s), jetons chiffrés.', count($apis)) ?> <a href="<?= e(tr_url('connexions')) ?>"><?= e(t('Déconnecter')) ?></a></li>
      <li><?= e(t('La consommation (crédits, sans aucun contenu) et un journal des actions, sans contenu.')) ?></li>
    </ul>
    <h3><?= e(t('Durées')) ?></h3>
    <ul class="petit">
      <?php foreach ($postes as $p): if (empty($p['def']['conservation'])) continue; ?><li><b><?= e($p['agent']['nom']) ?></b> : <?= e($p['def']['conservation']) ?></li><?php endforeach; ?>
      <li><?= e(t('Fin d\'essai ou d\'abonnement : données gardées %d jours, puis supprimées.', (int) wsm_ai_param($pdo, 'retention_jours'))) ?><?= $f['purge_le'] ? ' ' . e(t('Date prévue : %s.', tr_date($f['purge_le'], $f))) : '' ?></li>
      <li><?= e(t('Sauvegardes du serveur : effacées au fil de leur rotation (30 jours au plus).')) ?></li>
      <li><?= e(t('Le moteur IA (Claude, Anthropic) reçoit les extraits utiles à chaque tâche, données sensibles masquées ; il ne s\'en sert pas pour s\'entraîner.')) ?></li>
    </ul>
  </section>
  <section class="carte">
    <h2><?= e(t('Exporter')) ?></h2>
    <p class="petit"><?= e(t('Tout ce que Trooper garde pour vous, en un fichier JSON : entreprise, membres, agents et réglages, documents, tâches, automatisations, API (sans jetons), consommation, journal.')) ?></p>
    <p><a class="btn" href="<?= e(tr_url('export')) ?>"><?= e(t('Télécharger l\'export')) ?></a></p>
  </section>
  <?php $journal = wsm_ai_journal_lire($pdo, (int) $f['id'], 30); ?>
  <section class="carte">
    <h2><?= e(t('Journal')) ?></h2>
    <p class="petit"><?= e(t('Les dernières actions sur votre espace, sans aucun contenu. Chaque accès du support Trooper y figure, avec son motif.')) ?></p>
    <?php if (!$journal): ?>
      <p class="petit"><?= e(t('Rien pour l\'instant.')) ?></p>
    <?php else: ?>
      <table class="rwd">
        <thead><tr><th><?= e(t('Date')) ?></th><th><?= e(t('Action')) ?></th><th><?= e(t('Par')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($journal as $j): $sup = (string) $j['action'] === 'acces_support'; ?>
          <tr>
            <td data-l="<?= e(t('Date')) ?>" class="petit"><?= e(tr_date((string) $j['created_at'], $f, true)) ?></td>
            <td data-l="<?= e(t('Action')) ?>"><?= $sup ? tr_tag(t('Accès support'), 'warn') . ' ' : e(t(TR_JOURNAL[(string) $j['action']] ?? ucfirst(str_replace('_', ' ', (string) $j['action'])))) ?>
              <?php if ((string) $j['detail'] !== ''): ?><div class="petit"><?= e(wsm_ai_journal_detail((string) $j['action'], (string) $j['detail'])) ?></div><?php endif; ?></td>
            <td data-l="<?= e(t('Par')) ?>" class="petit"><?= e((string) $j['acteur']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>
</div>
<aside>
  <section class="carte">
    <h2><?= e(t('Nettoyer les données de test')) ?></h2>
    <p class="petit"><?= e(t('Supprime les tâches de test (%d) et les documents marqués « données fictives » (%d).', $nbTests, (int) ($parType['fictives'] ?? 0))) ?></p>
    <form method="post"><?= tr_csrf_field() ?><button class="btn" name="nettoyer" value="1" type="submit"><?= e(t('Nettoyer')) ?></button></form>
  </section>
  <section class="carte">
    <h2><?= e(t('Effacer l\'historique d\'un agent')) ?></h2>
    <p class="petit"><?= e(t('Conversations, résultats et validations de cet agent. Ses réglages et ses documents restent. Les crédits consommés ne sont pas remboursés.')) ?></p>
    <form method="post" class="pile"><?= tr_csrf_field() ?>
      <select name="poste"><?php foreach ($postes as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e(t('%s (%d tâche(s))', $p['agent']['nom'], (int) ($nbTaches[$p['id']] ?? 0))) ?></option><?php endforeach; ?></select>
      <label class="coche petit"><input type="checkbox" name="sur" value="1"> <?= e(t('Je comprends que cet historique sera définitivement effacé.')) ?></label>
      <button class="btn" name="effacer" value="1" type="submit"><?= e(t('Effacer l\'historique')) ?></button></form>
  </section>
  <?php if (tr_proprio($ctx)): ?>
  <section class="carte zone-danger">
    <h2><?= e(t('Supprimer l\'espace')) ?></h2>
    <p class="petit"><?= e(t('Supprime définitivement : documents, tâches et résultats, validations, automatisations, API et jetons, réglages des agents, accès de toute l\'équipe. Restent : la consommation agrégée, un journal minimal, et dans la boutique les commandes et factures (obligation légale). Ce n\'est pas réversible.')) ?></p>
    <?php if (!$recent && $parSms): ?>
      <p class="petit"><?= e(t('Par sécurité, confirmez d\'abord votre identité : nous envoyons un code par SMS au %s.', wsm_ai_tel_masque($ctx['tel']))) ?></p>
      <form method="post"><?= tr_csrf_field() ?><button class="btn" name="recode" value="1" type="submit"><?= e(t('Recevoir un code de confirmation')) ?></button></form>
    <?php elseif (!$recent): ?>
      <p class="petit"><?= e(t('Par sécurité, reconnectez-vous d\'abord : nous envoyons un lien à %s.', $m['email'])) ?></p>
      <form method="post"><?= tr_csrf_field() ?><button class="btn" name="relien" value="1" type="submit"><?= e(t('Recevoir un lien de reconnexion')) ?></button></form>
    <?php else: ?>
      <form method="post" class="pile" onsubmit="return confirm('<?= e(addslashes(t('Supprimer définitivement l\'espace %s ?', $f['nom']))) ?>')"><?= tr_csrf_field() ?>
        <label><?= th('Recopiez le nom de l\'entreprise : <b>%s</b>', $f['nom']) ?><input type="text" name="confirmation" required autocomplete="off"></label>
        <button class="btn danger" name="supprimer_espace" value="1" type="submit"><?= e(t('Supprimer définitivement')) ?></button></form>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</aside>
</div>
<?php tr_foot();
