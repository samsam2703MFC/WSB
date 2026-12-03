<?php
// Essai et abonnement : état commercial, état des données, et le chemin vers l'offre, jamais de prélèvement automatique.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma'];
$postes = wsm_ai_postes($pdo, (int) $f['id']);
$catalogue = wsm_ai_agents($pdo, true);
$paquets = wsm_ai_paquets($pdo);
tr_head(t('Abonnement'), $ctx, 'abonnement');
?>
<h1><?= e(t('Essai et abonnement')) ?></h1>
<?php if (!$ctx['support'] && (int) ($ctx['membre']['email_verifie'] ?? 1) === 0): // une commande n'est rattachée qu'à une adresse prouvée ?>
<div class="flash info" role="status"><?= th('Votre adresse e-mail n\'est pas encore confirmée : une commande passée avec elle ne serait pas ajoutée à cet espace. <a href="%s">Confirmez-la</a>.', tr_url('portable')) ?></div>
<?php endif; ?>
<div class="colonnes">
<section class="carte">
  <h2><?= e(t(WSM_AI_ETATS[$f['etat']] ?? $f['etat'])) ?></h2>
  <dl class="dates">
    <?php if ($f['essai_debut']): ?><dt><?= e(t('Essai')) ?></dt><dd><?= e(t('du %s au %s', tr_date($f['essai_debut'], $f), tr_date($f['essai_fin'], $f))) ?></dd><?php endif; ?>
    <dt><?= e(t('Vos données')) ?></dt><dd><?= e(t(WSM_AI_DONNEES[$f['donnees']] ?? $f['donnees'])) ?><?= $f['purge_le'] ? ', ' . e(t('suppression prévue le %s si vous ne vous abonnez pas', tr_date($f['purge_le'], $f))) : '' ?></dd>
  </dl>
  <table class="rwd"><thead><tr><th><?= e(t('Agent')) ?></th><th><?= e(t('Couvert par')) ?></th><th><?= e(t('Jusqu\'au')) ?></th></tr></thead><tbody>
  <?php foreach ($postes as $p): ?>
    <tr><td data-l="<?= e(t('Agent')) ?>"><?= e($p['agent']['nom']) ?></td>
      <td data-l="<?= e(t('Couvert par')) ?>"><?= e($p['origine'] === 'abonnement' ? t('Abonnement') : t('Essai')) ?></td>
      <td data-l="<?= e(t('Jusqu\'au')) ?>"><?= e(tr_date($p['origine'] === 'abonnement' ? $p['valide_jusqu'] : $f['essai_fin'], $f)) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</section>
<aside>
<section class="carte petit">
  <h2><?= e(t('Comment ça marche')) ?></h2>
  <ul>
    <li><?= e(t('L\'essai n\'est jamais converti tout seul : rien n\'est prélevé à son échéance.')) ?></li>
    <li><?= th('Pour vous abonner, commandez l\'agent ou le pack dans la boutique <b>avec l\'adresse %s</b> : dès le paiement confirmé, il est ajouté à cet espace, avec vos réglages, vos documents et vos connexions intacts. Chaque mois commandé prolonge l\'agent d\'un mois.', $f['email']) ?></li>
    <li><?= e(t('Un abonnement confirmé avant la date de suppression annule la suppression programmée.')) ?></li>
    <li><?= th('Les jeux de démonstration se retirent dans <a href="%s">Confidentialité</a>.', tr_url('confidentialite')) ?></li>
  </ul>
</section>
</aside>
</div>
<section class="carte">
  <h2><?= e(t('Les offres')) ?></h2>
  <div class="offres">
  <?php foreach ($catalogue as $k => $a): $o = wsm_ai_offre($pdo, (string) $a['produit']); if (!$o['visible']) continue; ?>
    <div class="offre"><div><b><?= e($a['nom']) ?></b><br><small class="doux"><?= e(t('%d crédits / mois', (int) $a['credits_mois'])) ?></small></div>
      <div class="offre-droite"><?= $o['prix'] !== null ? '<span class="prix">' . e(number_format($o['prix'], 0, ',', ' ')) . ' zł</span>' : '<span></span>' ?>
        <a class="btn" href="<?= e($o['url']) ?>"><?= e(t('Commander')) ?></a></div></div>
  <?php endforeach; ?>
  <?php foreach ($paquets as $prod => $l): $o = wsm_ai_offre($pdo, $prod); if (!$o['visible']) continue; ?>
    <div class="offre"><div><b><?= e(t('Pack')) ?></b> <small class="doux"><?= e(implode(', ', array_map(fn($k) => $catalogue[$k]['nom'] ?? $k, $l))) ?></small></div>
      <div class="offre-droite"><?= $o['prix'] !== null ? '<span class="prix">' . e(number_format($o['prix'], 0, ',', ' ')) . ' zł</span>' : '<span></span>' ?>
        <a class="btn" href="<?= e($o['url']) ?>"><?= e(t('Commander')) ?></a></div></div>
  <?php endforeach; ?>
  </div>
  <p class="doux petit"><?= e(t('Prix par mois, TTC. Factures et paiements : dans votre compte client de la boutique.')) ?></p>
</section>
<?php tr_foot();
