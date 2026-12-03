<?php
// Ouverture d'un lien reçu par e-mail. GET montre un bouton ; POST consomme le lien
// (les antivirus de messagerie qui visitent les liens ne le « brûlent » pas). Le lien « verifier » confirme une
// adresse dans la session par téléphone en cours, sans jamais en ouvrir une.
defined('TROOPER') || exit;

$j = (string) ($_POST['j'] ?? $_GET['j'] ?? '');
if (tr_post()) {
    $r = wsm_ai_jeton_utiliser($pdo, $j);
    if (!$r) tr_aller('connexion', [], t('Ce lien n\'est plus valable (déjà utilisé ou expiré). Demandez-en un nouveau.'), 'err');
    $but = (string) $r['but'];
    if (str_starts_with($but, 'support:')) {
        $fid = (int) substr($but, 8);
        session_regenerate_id(true);
        $_SESSION['tr'] = ['email' => '', 'support' => ['firma' => $fid, 'console' => (string) $r['email'], 'jusqu' => time() + 30 * 60], 'at' => time()];
        tr_aller('accueil', [], t('Accès support ouvert pour 30 minutes, en lecture seule.'));
    }
    $email = (string) $r['email'];
    // « Confirmer votre adresse » (essai ouvert par SMS) : seulement dans la session du numéro qui porte cette adresse non prouvée.
    // Le lien n'ouvre jamais de session ; ouvert ailleurs, il est dit clairement (et reste consommé).
    if ($but === 'verifier') {
        if ($ctx['support'] === null && $ctx['tel'] !== '' && wsm_ai_email_verifier($pdo, $ctx['tel'], $email) > 0) {
            tr_aller($ctx['firma'] ? 'accueil' : 'choisir', [], t('Votre adresse e-mail est confirmée.'));
        }
        tr_aller('connexion', [], t('Ouvrez ce lien dans le navigateur où vous êtes connecté à Trooper.'), 'err');
    }
    // Le SMS actif : le lien e-mail ne sert qu'à poser un premier numéro (une ligne sans numéro), jamais à entrer.
    if (!wsm_ai_lien_permis($pdo, $email)) tr_aller('connexion', [], t('Votre espace s\'ouvre maintenant avec votre numéro de portable.'), 'info');
    wsm_ai_membre_connecte($pdo, $email);
    tr_entree($pdo, wsm_ai_firmy_de($pdo, $email), $email, '', $but);
}
tr_head(t('Ouvrir Trooper'), $ctx, '');
?>
<section class="accueil-public">
  <div class="carte etroite">
    <div class="titre-troop"><?= tr_troop(1, 88) ?><h1><?= e(t('Ouvrir votre espace Trooper')) ?></h1></div>
    <p class="doux"><?= e(t('Cliquez pour vous connecter. Ce lien ne sert qu\'une fois.')) ?></p>
    <form method="post"><?= tr_csrf_field() ?><input type="hidden" name="j" value="<?= e($j) ?>">
      <button class="btn primaire" type="submit"><?= e(t('Continuer')) ?></button></form>
  </div>
</section>
<?php tr_foot();
