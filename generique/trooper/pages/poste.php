<?php
// Étapes 5 et 6, Configurer un agent, le tester, l'activer. La page répond aux questions du guide (spec §7).
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma']; $m = $ctx['membre'];
$p = wsm_ai_poste($pdo, (int) $f['id'], (int) ($_GET['id'] ?? 0));
if (!$p || !$p['agent']) tr_aller('agents', [], t('Agent introuvable.'), 'err');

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
        tr_flash(t('Test lancé.') . ($msg !== '' ? ' ' . $msg : ''));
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
$plafondPoste = wsm_ai_plafond($pdo, $p);   // le plafond effectif du poste (réglage de la console, sinon celui de l'agent)
$b = wsm_ai_budget($pdo, $f, $p);
$profils = wsm_ai_profils($pdo);
$sources = wsm_ai_sources($pdo, (int) $f['id'], null, (int) $p['id']);
$tests = wsm_ai_taches($pdo, (int) $f['id'], null, ['poste_id' => $p['id'], 'test' => 1], 5);
// Un seul bouton jaune par écran : l'activation quand le test a réussi, sinon le test
// quand il est possible, sinon l'enregistrement des réglages.
$jaune = $et['code'] === 'pret_a_activer' ? 'activer' : ($pr['ok'] && !in_array($et['code'], ['expire', 'suspendu'], true) ? 'tester' : 'configurer');
$bouton = fn(string $etape) => $etape === $jaune ? 'btn primaire' : 'btn sombre';
$niveaux = ['lire' => t('Consulter'), 'preparer' => t('Préparer un brouillon'), 'agir' => t('Agir (après validation)')];
tr_head($p['agent']['nom'], $ctx, 'agents');
?>
<p class="fil"><a href="<?= e(tr_url('agents')) ?>"><?= e(t('Agents')) ?></a> › <?= e($p['agent']['nom']) ?></p>
<div class="titre-ligne"><h1><?= e($p['agent']['nom']) ?></h1><?= tr_etat_poste($et) ?></div>
<?php if ($et['cause'] !== ''): ?><p class="intro"><?= e($et['cause']) ?></p><?php endif; ?>

<div class="colonnes">
<div>
  <section class="carte">
    <h2><?= e(t('À quoi il sert')) ?></h2>
    <p><?= e((string) ($d['mission'] ?? '')) ?></p>
    <?php if (!empty($d['resultats'])): ?><ul><?php foreach ($d['resultats'] as $r): ?><li><?= e($r) ?></li><?php endforeach; ?></ul><?php endif; ?>
  </section>

  <section class="carte">
    <h2><?= e(t('Réglages')) ?></h2>
    <form method="post" class="pile"><?= tr_csrf_field() ?>
      <?php foreach ((array) ($d['champs'] ?? []) as $c): ?>
        <label><?= e($c['label']) ?><?= !empty($c['requis']) ? ' <small>' . e(t('(obligatoire)')) . '</small>' : '' ?>
          <?php if (($c['aide'] ?? '') !== ''): ?><small><?= e($c['aide']) ?></small><?php endif; ?>
          <textarea name="c[<?= e($c['id']) ?>]" rows="2" maxlength="1000"<?= !empty($c['requis']) ? ' required' : '' ?>><?= e((string) ($p['config'][$c['id']] ?? '')) ?></textarea></label>
      <?php endforeach; ?>
      <label><?= e(t('Plafond de crédits de cet agent')) ?> <small><?= e($b['essai'] ? t('Au plus %d (pour l\'essai). 0 = le plafond de votre offre.', $plafondPoste)
                                                                        : t('Au plus %d (par mois). 0 = le plafond de votre offre.', $plafondPoste)) ?></small>
        <input type="number" name="budget_client" min="0"<?= $plafondPoste > 0 ? ' max="' . $plafondPoste . '"' : '' ?> value="<?= $plafondPoste > 0 ? min((int) $p['budget_client'], $plafondPoste) : (int) $p['budget_client'] ?>"></label>
      <div class="actions"><button class="<?= $bouton('configurer') ?>" name="configurer" value="1" type="submit"><?= e(t('Enregistrer les réglages')) ?></button>
        <small class="doux"><?= e(t('Modifier les réglages d\'un agent pas encore actif demande un nouveau test.')) ?></small></div>
    </form>
  </section>

  <section class="carte" id="test">
    <h2><?= e(t('Tester mon agent')) ?></h2>
    <?php if (!$pr['ok']): ?>
      <p><?= e(t('Avant le test, il manque :')) ?></p>
      <ul class="manque"><?php foreach ($pr['manque'] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul>
      <p><a class="btn" href="<?= e(tr_url('connaissances', ['poste' => $p['id']])) ?>"><?= e(t('Ajouter mes documents')) ?></a></p>
    <?php elseif ($et['code'] === 'expire' || $et['code'] === 'suspendu'): ?>
      <p class="doux"><?= e($et['cause']) ?></p>
    <?php else: ?>
      <p class="doux"><?= th('Une tâche représentative, en <b>mode test</b> : le résultat et les actions prévues s\'affichent en aperçu ; rien n\'est envoyé, aucune écriture n\'est faite dans vos outils. Les lectures de vos API, elles, sont réelles.') ?></p>
      <form method="post" class="pile"><?= tr_csrf_field() ?>
        <label><?= e(t('Fonction')) ?> <select name="fonction">
          <?php foreach ($fonctions as $fn): if (!$fn['dispo'] || $fn['id'] === 'envoyer-sms') continue;   // envoyer-sms : pas de choix des contacts ici ?><option value="<?= e($fn['id']) ?>"><?= e($fn['nom']) ?></option><?php endforeach; ?>
        </select></label>
        <label><?= e(t('Demande de test')) ?> <textarea name="demande" rows="4" required><?= e((string) ($d['test']['demande'] ?? '')) ?></textarea></label>
        <p class="doux petit"><?= e(t('Résultat attendu : %s', (string) ($d['test']['attendu'] ?? ''))) ?></p>
        <div><button class="<?= $bouton('tester') ?>" name="tester" value="1" type="submit"><?= e(t('Lancer le test')) ?></button></div>
      </form>
      <?php if ($tests): ?><p class="petit"><?= e(t('Derniers tests :')) ?>
        <?php foreach ($tests as $t): ?><a href="<?= e(tr_url('tache', ['id' => $t['id']])) ?>">#<?= (int) $t['id'] ?></a> <?= tr_statut_tache($t['statut']) ?> <?php endforeach; ?></p><?php endif; ?>
      <?php if ($et['code'] === 'pret_a_activer'): ?>
        <form method="post" class="activer"><?= tr_csrf_field() ?><p><?= e(t('Le test a réussi. L\'activation ne souscrit aucun abonnement.')) ?></p>
          <button class="<?= $bouton('activer') ?>" name="activer" value="1" type="submit"><?= e(t('Activer %s', $p['agent']['nom'])) ?></button></form>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>

<aside>
  <section class="carte">
    <h2><?= e(t('Ce qu\'il peut faire')) ?></h2>
    <ul class="fonctions">
    <?php foreach ($fonctions as $fn): ?>
      <li class="<?= $fn['dispo'] ? '' : 'indispo' ?>"><b><?= e($fn['nom']) ?></b>
        <span class="doux petit"><?= e($niveaux[$fn['niveau']] ?? $fn['niveau']) ?><?= $fn['apis'] ? ' · ' . e(t('via %s', implode(', ', $fn['apis']))) : '' ?></span>
        <?php if (!$fn['dispo']): ?><small><?= e($fn['raison']) ?> <a href="<?= e(tr_url('connexions')) ?>"><?= e(t('Connexions')) ?></a></small><?php endif; ?></li>
    <?php endforeach; ?>
    </ul>
  </section>
  <section class="carte">
    <h2><?= e(t('Ce qu\'il lui faut')) ?></h2>
    <?php foreach (['indispensables' => t('Indispensable'), 'recommandees' => t('Recommandé'), 'facultatives' => t('Facultatif')] as $k => $l): if (empty($d['sources'][$k])) continue; ?>
      <p class="petit"><?= th('<b>%s</b> : %s', $l, wsm_ai_liste($d['sources'][$k])) ?></p>
    <?php endforeach; ?>
    <p class="petit"><?= th('Documents disponibles pour lui : <b>%d</b> (<a href="%s">gérer</a>)', count($sources), tr_url('connaissances', ['poste' => $p['id']])) ?></p>
    <?php if (!empty($d['connexions'])): ?>
      <p class="petit"><?= th('<b>Connexions utiles</b> : %s. Sans elles, il travaille sur vos documents et prépare des brouillons que vous envoyez.',
                              implode(', ', array_map(fn($c) => $conn[$c]['nom'] ?? $c, $d['connexions']))) ?></p>
    <?php endif; ?>
  </section>
  <section class="carte">
    <h2><?= e(t('Validation et limites')) ?></h2>
    <?php if (!empty($d['validation'])): ?><p class="petit"><?= th('<b>Toujours validé par un humain</b> : %s.', wsm_ai_liste($d['validation'])) ?></p><?php endif; ?>
    <ul class="petit"><?php foreach ((array) ($d['limites'] ?? []) as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
    <p class="petit"><?= th('Qui valide : le propriétaire, les administrateurs et les collaborateurs autorisés (<a href="%s">Équipe</a>).', tr_url('equipe')) ?></p>
  </section>
  <section class="carte">
    <h2><?= e(t('Données et consommation')) ?></h2>
    <p class="petit"><?= e((string) ($d['conservation'] ?? '')) ?></p>
    <p class="petit"><?= e($b['remise'] ? t('Crédits : %d utilisés, %d restants sur %d, remise à zéro le %s.', (int) $b['utilise'], (int) $b['restant'], (int) $b['plafond'], tr_date($b['remise'], $f))
                                        : t('Crédits : %d utilisés, %d restants sur %d pour l\'essai.', (int) $b['utilise'], (int) $b['restant'], (int) $b['plafond'])) ?></p>
    <p class="petit doux"><?= e(t('Modèle : %s (Claude, choisi par Trooper selon la tâche).',
                                  implode(', ', array_unique(array_map(fn($fn) => t($profils[$fn['type_tache']]['nom'] ?? $fn['type_tache']), $fonctions))))) ?></p>
  </section>
</aside>
</div>
<?php tr_foot();
