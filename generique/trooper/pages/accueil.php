<?php
// Accueil de travail : agents accessibles, tâches en cours, résultats récents, validations, alertes.
defined('TROOPER') || exit;
$f = $ctx['firma']; $m = $ctx['membre'];
$postes = wsm_ai_postes($pdo, (int) $f['id'], $m);
$aValider = wsm_ai_a_valider($pdo, $f, $m);
$recent = wsm_ai_taches($pdo, (int) $f['id'], $m, ['test' => 0], 8);
$enCours = array_filter($recent, fn($t) => $t['statut'] === 'en_cours');
$noms = array_column(array_map(fn($p) => ['k' => $p['agent_kod'], 'n' => $p['agent']['nom']], $postes), 'n', 'k');

// Les alertes qui demandent une intervention, chacune avec l'humeur qu'elle donne
// à Troop (design system « Trooper Shop » : son humeur dit l'état) :
// 3 neutre, 4 inquiet, 5 fâché ; sans alerte, il est très content.
$alertes = [];
$etats = []; $budgets = [];
foreach ($postes as $p) {
    $et = $etats[$p['id']] = wsm_ai_poste_etat($pdo, $f, $p);
    if ($et['code'] === 'suspendu') $alertes[] = [t('%s est suspendu : %s', $p['agent']['nom'], $et['cause']), '', 5];
    $b = $budgets[$p['id']] = wsm_ai_budget($pdo, $f, $p);
    if ($et['code'] === 'actif' && $b['humeur'] >= 4) $alertes[] = [$b['restant'] <= 0 ? t('%s : budget épuisé', $p['agent']['nom']) : t('%s : plus que %d crédits', $p['agent']['nom'], $b['restant']), tr_admin($ctx) ? tr_url('conso') : '', $b['restant'] <= 0 ? 5 : 4];
}
if (tr_admin($ctx)) {
    foreach (wsm_ai_apis($pdo, (int) $f['id']) as $a) if ($a['statut'] === 'erreur') $alertes[] = [t('Connexion à rétablir : %s', $a['nom']), tr_url('connexions', ['id' => $a['id']]), 4];
}
// Bureaux (12/12/2026) : les demandes à traiter (franchisé, siège pour ses magasins) et les leads à relier (siège), pour qui a l'assistant Commercial ;
// la connexion au cockpit à rétablir, pour les administrateurs du siège, comme toute connexion (même sans le poste Commercial).
if ($bxCx = wsm_ai_bureaux_connexion($pdo, $f)) {
    $bxMarque = wsm_ai_marque_de($pdo, $f);
    $bxSiege = $bxMarque && wsm_ai_marque_proprietaire($bxMarque, $f);
    // 12/12/2026 (revue finale) : le siège a aussi les demandes à traiter des magasins qu'il exploite lui-même.
    if (wsm_ai_cat_peut($pdo, $f, $m)) {
        $bxN = wsm_ai_bureaux_a_faire_detail($pdo, $f);
        if ($bxN['a_relier'] > 0) $alertes[] = [tn($bxN['a_relier'], '%d lead à relier à un magasin', '%d leads à relier à un magasin'), tr_url('bureaux'), 3];
        if ($bxN['a_traiter'] > 0) $alertes[] = [tn($bxN['a_traiter'], '%d demande de bureau à traiter', '%d demandes de bureau à traiter'), tr_url('bureaux') . '#a-traiter', 3];
    }
    if ($bxSiege && tr_admin($ctx) && ($bxCx['statut'] ?? '') === 'erreur') {
        $alertes[] = [t("Connexion à rétablir\u{A0}: %s", t('Cockpit du réseau')), tr_url('connexions', ['bureaux' => 1]), 4];
    }
}
$jr = wsm_ai_jours_restants($f);
if ($jr !== null && $jr <= 3) $alertes[] = [$jr <= 1 ? ($jr === 0 ? t('Votre essai se termine aujourd\'hui.') : t('Votre essai se termine demain.')) : t('Plus que %d jours d\'essai.', $jr), tr_proprio($ctx) ? tr_url('abonnement') : '', 3];
$humeur = max([1, ...array_column($alertes, 2)]);
tr_head(t('Accueil'), $ctx, 'accueil');
?>
<section class="scene" data-humeur="<?= $humeur ?>">
  <?= tr_troop($humeur, 136) ?>
  <div class="scene-txt">
    <h1><?= e($m['nom'] !== '' && !$ctx['support'] ? t('Bonjour %s', explode(' ', (string) $m['nom'])[0]) : t('Bonjour')) ?></h1>
    <?php if ($alertes): ?>
    <ul class="alertes" aria-label="<?= e(t('Alertes')) ?>">
      <?php foreach ($alertes as [$t, $u]): ?><li class="alerte"><?= e($t) ?><?= $u !== '' ? ' <a href="' . e($u) . '">' . e(t('Voir')) . '</a>' : '' ?></li><?php endforeach; ?>
    </ul>
    <?php else: ?><p><?= e(t('Tout est en ordre : rien ne demande votre attention.')) ?></p><?php endif; ?>
  </div>
</section>

<div class="kpis">
  <a class="kpi" href="<?= e(tr_url('validations')) ?>"><b><?= count($aValider) ?></b><span><?= e(t('À valider')) ?></span></a>
  <a class="kpi" href="<?= e(tr_url('taches', ['statut' => 'en_cours'])) ?>"><b><?= count($enCours) ?></b><span><?= e(t('En cours')) ?></span></a>
  <a class="kpi" href="<?= e(tr_url('mes-agents')) ?>"><b><?= count(array_filter($postes, fn($p) => $p['statut'] === 'actif')) ?></b><span><?= e(t('Agents actifs')) ?></span></a>
</div>

<section class="carte">
  <div class="entete-carte"><h2><?= e(t('Vos agents')) ?></h2><a href="<?= e(tr_url('mes-agents')) ?>"><?= e(t('Tous')) ?></a></div>
  <?php if (!$postes): ?><?= tr_vide(t('Aucun agent ouvert pour vous'), t('Demandez à un administrateur de votre entreprise de vous ouvrir un agent.')) ?>
  <?php else: ?>
  <div class="grille-agents">
  <?php foreach ($postes as $p): $et = $etats[$p['id']]; $ill = tr_ds(wsm_ai_illustration($p, $budgets[$p['id']]['humeur'])); ?>
    <a class="agent-tuile" href="<?= e(tr_url($et['code'] === 'actif' || !tr_admin($ctx) ? 'agent' : 'poste', ['id' => $p['id']])) ?>">
      <?php if ($ill !== ''): ?><span class="tuile-media"><img src="<?= e($ill) ?>" alt="" width="120" height="105" loading="lazy"></span><?php endif; ?>
      <b><?= e($p['agent']['nom']) ?></b><?= tr_etat_poste($et) ?><small class="doux"><?= e(wsm_ai_txt($p['def']['accroche'] ?? '')) ?></small></a>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<section class="carte">
  <div class="entete-carte"><h2><?= e(t('Résultats récents')) ?></h2><a href="<?= e(tr_url('taches')) ?>"><?= e(t('Toutes les tâches')) ?></a></div>
  <?php if (!$recent): ?><p class="doux"><?= e(t('Aucune tâche pour l\'instant. Ouvrez un agent et confiez-lui une demande.')) ?></p>
  <?php else: ?>
  <ul class="taches">
  <?php foreach ($recent as $t): ?>
    <li><a href="<?= e(tr_url('tache', ['id' => $t['id']])) ?>"><b><?= e($noms[$t['agent_kod']] ?? $t['agent_kod']) ?></b>
      <span class="extrait" title="<?= e(mb_substr((string) $t['demande'], 0, 300)) ?>"><?= e(mb_substr((string) $t['demande'], 0, 110)) ?></span></a>
      <span class="meta"><?= tr_statut_tache($t['statut']) ?> <small class="doux"><?= e(tr_date($t['created_at'], $f, true)) ?></small></span></li>
  <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
<?php tr_foot();
