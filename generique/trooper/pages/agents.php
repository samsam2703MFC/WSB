<?php
// Étape 2 — Découvrir tous les agents : inclus dans mon offre, à configurer, actif, disponible à l'achat.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma'];
if (!$ctx['support']) wsm_ai_onboarding_marquer($pdo, (int) $f['id'], 2);

$postes = wsm_ai_postes($pdo, (int) $f['id']);
$inclus = array_column(array_map(fn($p) => ['k' => $p['agent_kod'], 'p' => $p], $postes), 'p', 'k');
$catalogue = wsm_ai_agents($pdo, true);
$objectifs = mb_strtolower((string) $f['objectifs'] . ' ' . $f['activite']);
tr_head(t('Agents'), $ctx, 'agents');
?>
<h1><?= e(t('Vos agents')) ?></h1>
<p class="intro"><?= e(t('Chaque agent occupe un poste dans votre entreprise. Configurez-le, testez-le, activez-le : il n\'attend pas que les autres soient prêts.')) ?></p>
<?php if (!$postes): ?>
  <?= tr_vide(t('Aucun agent pour l\'instant'), t('Choisissez un agent dans le catalogue ci-dessous : il apparaîtra ici après votre commande.')) ?>
<?php else: ?>
<div class="grille-postes">
<?php foreach ($postes as $p): $et = wsm_ai_poste_etat($pdo, $f, $p); $b = wsm_ai_budget($pdo, $f, $p); $ill = tr_ds(wsm_ai_illustration($p, $b['humeur'])); ?>
  <article class="poste carte">
    <?php if ($ill !== ''): ?><img class="illu" src="<?= e($ill) ?>" alt="" loading="lazy"><?php endif; ?>
    <div class="poste-txt">
      <h2><?= e($p['agent']['nom']) ?></h2>
      <p><?= tr_etat_poste($et) ?> <span class="doux petit"><?= e($p['origine'] === 'abonnement' ? ($p['valide_jusqu'] ? t('Abonnement jusqu\'au %s', tr_date($p['valide_jusqu'], $f)) : t('Abonnement')) : t('Essai')) ?></span></p>
      <?php if ($et['cause'] !== ''): ?><p class="doux petit"><?= e($et['cause']) ?></p><?php endif; ?>
      <p class="doux petit"><?= e(t('%d crédits restants sur %d', (int) $b['restant'], (int) $b['plafond'])) ?></p>
      <p class="actions">
        <a class="btn<?= in_array($et['code'], ['a_configurer', 'pret_a_tester', 'pret_a_activer'], true) ? ' primaire' : '' ?>" href="<?= e(tr_url('poste', ['id' => $p['id']])) ?>">
          <?= e(['a_configurer' => t('Configurer'), 'pret_a_tester' => t('Tester mon agent'), 'pret_a_activer' => t('Activer')][$et['code']] ?? t('Réglages')) ?></a>
        <?php if ($et['code'] === 'actif'): ?><a class="btn" href="<?= e(tr_url('agent', ['id' => $p['id']])) ?>"><?= e(t('Ouvrir')) ?></a><?php endif; ?>
      </p>
    </div>
  </article>
<?php endforeach; ?>
</div>
<?php endif; ?>

<h2 class="section"><?= e(t('Le catalogue')) ?></h2>
<p class="intro"><?= e(t('Les autres agents de Trooper. Une recommandation selon vos objectifs n\'ajoute rien à votre abonnement : vous choisissez.')) ?></p>
<div class="grille-catalogue">
<?php foreach ($catalogue as $k => $a): if (isset($inclus[$k])) continue;
  $d = $a['def']; $o = wsm_ai_offre($pdo, (string) $a['produit']);
  $mots = array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower(implode(' ', (array) ($d['resultats'] ?? [])))) ?: [], fn($w) => mb_strlen($w) > 5);
  $reco = $objectifs !== ' ' && array_filter($mots, fn($w) => str_contains($objectifs, $w)); ?>
  <article class="carte agent-cat">
    <h3><?= e($a['nom']) ?> <?= $reco ? tr_tag(t('Recommandé pour vous'), 'info') : '' ?></h3>
    <p><?= e(wsm_ai_txt($d['accroche'] ?? '')) ?></p>
    <details><summary><?= e(t('Ce qu\'il fait')) ?></summary>
      <ul><?php foreach ((array) ($d['fonctions'] ?? []) as $fn): ?><li><?= e($fn['nom']) ?><?= !empty($fn['connexion']) ? ' <small class="doux">' . e(t('(avec une connexion)')) . '</small>' : '' ?></li><?php endforeach; ?></ul>
      <?php if (!empty($d['exemples'][0])): ?><p class="doux petit"><?= e(t('Exemple : « %s »', $d['exemples'][0])) ?></p><?php endif; ?>
      <p class="doux petit"><?= e(t('À lui fournir : %s.', implode(', ', (array) ($d['sources']['indispensables'] ?? [])))) ?></p>
    </details>
    <p class="actions"><?= $o['prix'] !== null ? '<span class="prix">' . e(t('%s zł / mois', number_format($o['prix'], 0, ',', ' '))) . '</span>' : '' ?>
      <?= tr_tag(t('Disponible à l\'achat')) ?>
      <?php if ($o['url'] !== '' && $o['visible']): ?><a class="btn" href="<?= e($o['url']) ?>"><?= e(t('Voir l\'offre')) ?></a><?php endif; ?></p>
  </article>
<?php endforeach; ?>
</div>
<?php tr_foot();
