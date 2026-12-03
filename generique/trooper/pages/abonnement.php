<?php
// Essai et abonnement : état commercial, état des données, et le chemin vers l'offre — jamais de prélèvement automatique.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma'];
$postes = wsm_ai_postes($pdo, (int) $f['id']);
$catalogue = wsm_ai_agents($pdo, true);
$paquets = wsm_ai_paquets($pdo);
tr_head('Abonnement', $ctx, 'abonnement');
?>
<h1>Essai et abonnement</h1>
<div class="colonnes">
<div>
<section class="carte">
  <h2><?= e(WSM_AI_ETATS[$f['etat']] ?? $f['etat']) ?></h2>
  <dl class="dates">
    <?php if ($f['essai_debut']): ?><dt>Essai</dt><dd>du <?= e(tr_date($f['essai_debut'], $f)) ?> au <?= e(tr_date($f['essai_fin'], $f)) ?></dd><?php endif; ?>
    <dt>Vos données</dt><dd><?= e(WSM_AI_DONNEES[$f['donnees']] ?? $f['donnees']) ?><?= $f['purge_le'] ? ' — suppression prévue le ' . e(tr_date($f['purge_le'], $f)) . ' si vous ne vous abonnez pas' : '' ?></dd>
  </dl>
  <table class="rwd"><thead><tr><th>Agent</th><th>Couvert par</th><th>Jusqu'au</th></tr></thead><tbody>
  <?php foreach ($postes as $p): ?>
    <tr><td data-l="Agent"><?= e($p['agent']['nom']) ?></td>
      <td data-l="Couvert par"><?= $p['origine'] === 'abonnement' ? 'Abonnement' : 'Essai' ?></td>
      <td data-l="Jusqu'au"><?= e(tr_date($p['origine'] === 'abonnement' ? $p['valide_jusqu'] : $f['essai_fin'], $f)) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</section>
<section class="carte petit">
  <h2>Comment ça marche</h2>
  <ul>
    <li>L'essai n'est jamais converti tout seul : rien n'est prélevé à son échéance.</li>
    <li>Pour vous abonner, commandez l'agent ou le pack dans la boutique <b>avec l'adresse <?= e($f['email']) ?></b> : dès le paiement confirmé, il est ajouté à cet espace,
        avec vos réglages, vos documents et vos connexions intacts. Chaque mois commandé prolonge l'agent d'un mois.</li>
    <li>Un abonnement confirmé avant la date de suppression annule la suppression programmée.</li>
    <li>Les jeux de démonstration se retirent dans <a href="<?= e(tr_url('confidentialite')) ?>">Confidentialité</a>.</li>
  </ul>
</section>
</div>
<aside>
<section class="carte">
  <h2>Les offres</h2>
  <?php foreach ($catalogue as $k => $a): $o = wsm_ai_offre($pdo, (string) $a['produit']); if (!$o['visible']) continue; ?>
    <div class="offre"><div><b><?= e($a['nom']) ?></b><br><small class="doux"><?= (int) $a['credits_mois'] ?> crédits / mois</small></div>
      <div class="offre-droite"><?= $o['prix'] !== null ? '<span class="prix">' . e(number_format($o['prix'], 0, ',', ' ')) . ' zł</span>' : '' ?>
        <a class="btn" href="<?= e($o['url']) ?>">Commander</a></div></div>
  <?php endforeach; ?>
  <?php foreach ($paquets as $prod => $l): $o = wsm_ai_offre($pdo, $prod); if (!$o['visible']) continue; ?>
    <div class="offre"><div><b>Pack</b> <small class="doux"><?= e(implode(', ', array_map(fn($k) => $catalogue[$k]['nom'] ?? $k, $l))) ?></small></div>
      <div class="offre-droite"><?= $o['prix'] !== null ? '<span class="prix">' . e(number_format($o['prix'], 0, ',', ' ')) . ' zł</span>' : '' ?>
        <a class="btn" href="<?= e($o['url']) ?>">Commander</a></div></div>
  <?php endforeach; ?>
  <p class="doux petit">Prix par mois, TTC. Factures et paiements : dans votre compte client de la boutique.</p>
</section>
</aside>
</div>
<?php tr_foot();
