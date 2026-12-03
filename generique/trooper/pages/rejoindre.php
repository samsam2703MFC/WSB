<?php
// Rejoindre une marque : le lien d'une invitation reçue par e-mail (?i=<jeton>).
// GET montre la marque et l'invitant SANS RIEN consommer (un scanner d'e-mails
// qui ouvre le lien ne la brûle pas) ; POST rattache un espace de l'adresse
// invitée, choisi parmi ceux que l'invitation permet (la bibliothèque le
// revérifie), puis ouvre la session de cette adresse sur cet espace.
defined('TROOPER') || exit;

$i = tr_champ('i') !== '' ? tr_champ('i') : (is_string($_GET['i'] ?? null) ? $_GET['i'] : '');
$inv = wsm_ai_invitation_lire($pdo, $i);
$espaces = $inv ? wsm_ai_invitation_espaces($pdo, $inv) : [];

if (tr_post() && $inv) {
    $fid = (int) tr_champ('firma');
    if (!in_array($fid, array_column($espaces, 'id'), true)) {
        tr_aller('rejoindre', ['i' => $i], t('Cet espace ne peut pas rejoindre la marque avec cette invitation.'), 'err');
    }
    [$ok, $msg] = wsm_ai_rattacher($pdo, $i, $fid);
    if (!$ok) tr_aller('rejoindre', ['i' => $i], $msg, 'err');
    $email = (string) $inv['email'];
    // Le SMS actif et un numéro déjà posé sur cette ligne : on se connecte avec le numéro, pas avec l'invitation.
    if (wsm_ai_sms_porte($pdo)) {
        $st = $pdo->prepare("SELECT telephone FROM wsm_ai_membres WHERE firma_id = ? AND email = ?");
        $st->execute([$fid, strtolower(trim($email))]);
        if (wsm_ai_tel_valide((string) $st->fetchColumn())) tr_aller('connexion', [], $msg . ' ' . t('Connectez-vous avec votre numéro de portable.'));
    }
    wsm_ai_membre_connecte($pdo, $email);
    tr_ouvrir_session($email, $fid);
    tr_aller('marque', [], $msg);
}

tr_head(t('Rejoindre une marque'), $ctx, '');
if (!$inv) {
    echo '<div class="vide">' . tr_troop(4, 104) . '<h2>' . e(t('Cette invitation n\'est plus valable')) . '</h2><p>'
       . e(t('Elle a déjà servi, elle a expiré ou le lien est incomplet. Demandez une nouvelle invitation à la marque.')) . '</p><p>'
       . th('Déjà un espace ? <a href="%s">Se connecter</a>', tr_url('connexion')) . '</p></div>';
    tr_foot();
    exit;
}
$cible = wsm_ai_marque($pdo, (int) $inv['marque_id']);
$invitant = $cible && (int) $cible['proprietaire_firma_id'] > 0 ? wsm_ai_firma($pdo, (int) $cible['proprietaire_firma_id']) : null;
$creer = tr_url('essai', ['i' => $i]);
?>
<section class="accueil-public">
  <div class="carte etroite">
    <div class="titre-troop"><?= tr_troop(1, 88) ?><h1><?= e(t('Rejoindre la marque %s', $inv['marque_nom'])) ?></h1></div>
    <p><?= $invitant ? th('<b>%s</b> vous invite à rejoindre la marque <b>%s</b> sur Trooper : sa charte, ses logos et ses médias seront à la disposition de vos agents.', $invitant['nom'], $inv['marque_nom'])
                     : th('Vous êtes invité à rejoindre la marque <b>%s</b> sur Trooper : sa charte, ses logos et ses médias seront à la disposition de vos agents.', $inv['marque_nom']) ?></p>
    <p class="doux petit"><?= th('Invitation adressée à <b>%s</b>, valable jusqu\'au %s.', (string) $inv['email'], wsm_ai_date((string) $inv['expires_at'], 'Europe/Paris')) ?></p>
    <?php if ($espaces): ?>
      <p class="doux petit"><?= e(t('Votre espace garde ses agents, ses documents et ses tâches ; il prend la charte et les logos de la marque.')) ?></p>
      <div class="liste">
      <?php foreach ($espaces as $x): ?>
        <form method="post" class="ligne-choix"><?= tr_csrf_field() ?><input type="hidden" name="i" value="<?= e($i) ?>"><input type="hidden" name="firma" value="<?= (int) $x['id'] ?>">
          <button type="submit" class="choix"><b><?= e(t('Rattacher « %s » à la marque', $x['nom'])) ?></b><span><?= e(t(WSM_AI_ETATS[$x['etat']] ?? $x['etat'])) ?></span></button></form>
      <?php endforeach; ?>
      </div>
      <p class="doux petit"><?= th('Ou bien <a href="%s">créer un espace pour cette marque</a>.', $creer) ?></p>
    <?php else: ?>
      <p><a class="btn primaire" href="<?= e($creer) ?>"><?= e(t('Créer un espace pour cette marque')) ?></a></p>
      <p class="doux petit"><?= th('Déjà un espace ? <a href="%s">Se connecter</a>', tr_url('connexion')) ?></p>
    <?php endif; ?>
  </div>
</section>
<?php tr_foot();
