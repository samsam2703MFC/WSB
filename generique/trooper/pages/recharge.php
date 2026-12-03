<?php
// Recharger le solde : on crée la commande « Recharge Trooper » de la boutique puis on envoie le client
// sur sa page de paiement intégrée (même Stripe, même retour, même webhook que toute commande).
// Le solde n'est crédité que lorsque la boutique marque la commande payée.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
if (!function_exists('wsm_stripe_ready')) require_once $TR_API . '/stripe.php';
$f = $ctx['firma'];
$abonne = ($f['etat'] ?? '') === 'abonne';
$min = (int) wsm_ai_param($pdo, 'recharge_min');
$pret = wsm_stripe_ready();
$propose = [100, 200, 500];

$autoOuvert = wsm_ai_solde_auto_actif($pdo);   // réglage de la console : éteint tant que le paiement réel n'a pas été essayé
if (tr_post() && tr_champ('reglage') === 'auto') {
    $seuil = trim(tr_champ('seuil')); $mt = trim(tr_champ('montant_auto'));
    [$ok, $msg] = wsm_ai_solde_auto_regler($pdo, $f, $ctx['membre'], tr_champ('actif') === '1',
        ctype_digit($seuil) ? (int) $seuil : -1, ctype_digit($mt) ? (int) $mt : 0);
    tr_aller('recharge', [], $msg, $ok ? 'ok' : 'err');
}
if (tr_post()) {
    $libre = trim(tr_champ('libre'));
    $montant = $libre !== '' ? (ctype_digit($libre) ? (int) $libre : 0) : (int) tr_champ('montant');
    [$ok, $msg, $cmd] = wsm_ai_recharge_commande($pdo, $f, $ctx['membre'], $montant);
    if (!$ok || !$cmd) tr_aller('recharge', [], $montant > 0 ? $msg : t('Choisissez un montant.'), 'err');
    header('Location: ' . rtrim(wsm_shop_base_url(), '/') . '/zaplac/' . rawurlencode((string) $cmd['code']) . '?t=' . rawurlencode((string) $cmd['access_token']), true, 303);
    exit;
}

$solde = wsm_ai_solde($pdo, (int) $f['id']);
$zl = fn(int $g): string => number_format($g / 100, 2, ',', ' ') . ' zł';
tr_head(t('Recharger'), $ctx, 'recharge');
?>
<h1><?= e(t('Recharger le solde')) ?></h1>
<p class="intro"><?= e(t('Le solde prend le relais quand les crédits du mois d\'un agent sont épuisés. Il est en złotys, TVA comprise, et ce que vous ne dépensez pas est conservé sans limite.')) ?></p>
<section class="carte">
  <h2><?= e(t('Solde actuel')) ?></h2>
  <p><b><?= e($zl($solde)) ?></b> <a href="<?= e(tr_url('conso')) ?>"><?= e(t('Consommation')) ?></a></p>
</section>
<section class="carte">
  <h2><?= e(t('Choisir un montant')) ?></h2>
<?php if (!$abonne): ?>
  <p class="doux"><?= e(t('La recharge est réservée aux entreprises abonnées.')) ?> <a href="<?= e(tr_url('abonnement')) ?>"><?= e(t('Abonnement')) ?></a></p>
<?php elseif (!$pret): ?>
  <p class="doux"><?= e(t('Le paiement en ligne est indisponible pour le moment.')) ?></p>
<?php else: ?>
  <form method="post" class="pile">
    <?= tr_csrf_field() ?>
    <fieldset class="radios">
      <?php foreach ($propose as $i => $m): ?>
      <label class="coche"><input type="radio" name="montant" value="<?= $m ?>"<?= $i === 1 ? ' checked' : '' ?>> <?= e($m . ' zł') ?></label>
      <?php endforeach; ?>
    </fieldset>
    <label><?= e(t('Autre montant (zł)')) ?> <input type="number" name="libre" min="<?= $min ?>" step="1" inputmode="numeric" placeholder="<?= e(t('%d zł au minimum', $min)) ?>"></label>
    <p class="doux petit"><?= e(t('Paiement sécurisé par carte, sur la page de paiement de la boutique. Le solde est crédité dès que le paiement est confirmé. Une facture avec TVA est émise à l\'identité de votre commande d\'abonnement si elle portait un NIP ; sinon, vous recevez un reçu.')) ?></p>
    <p><button class="btn primaire" type="submit"><?= e(t('Payer')) ?></button></p>
  </form>
<?php endif; ?>
</section>
<?php if ($abonne && $autoOuvert): ?>
<section class="carte" id="auto">
  <h2><?= e(t('Recharge automatique')) ?></h2>
  <p class="doux"><?= e(t('Quand le solde disponible passe sous le seuil, il est rechargé du montant choisi avec la carte de votre dernière recharge, au plus une fois par 24 heures. Si le paiement échoue, la recharge automatique se désactive et le propriétaire est prévenu par e-mail.')) ?></p>
<?php if ((string) ($f['stripe_pm'] ?? '') === ''): ?>
  <p class="doux"><?= e(t('Aucune carte enregistrée : faites d\'abord une recharge ci-dessus, elle fournit la carte.')) ?></p>
<?php endif; ?>
  <form method="post" class="pile">
    <?= tr_csrf_field() ?>
    <input type="hidden" name="reglage" value="auto">
    <label class="coche"><input type="checkbox" name="actif" value="1"<?= !empty($f['solde_auto']) ? ' checked' : '' ?>> <?= e(t('Activer la recharge automatique')) ?></label>
    <label><?= e(t('Seuil (zł)')) ?> <input type="number" name="seuil" min="0" step="1" inputmode="numeric" value="<?= (int) $f['solde_auto_seuil'] ?>"></label>
    <label><?= e(t('Montant rechargé (zł)')) ?> <input type="number" name="montant_auto" min="<?= $min ?>" step="1" inputmode="numeric" value="<?= (int) $f['solde_auto_montant'] > 0 ? (int) $f['solde_auto_montant'] : 200 ?>"></label>
    <p><button class="btn" type="submit"><?= e(t('Enregistrer')) ?></button></p>
  </form>
</section>
<?php endif; ?>
<?php tr_foot();
