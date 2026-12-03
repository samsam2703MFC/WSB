<?php
// Ouverture d'un lien reçu par e-mail. GET montre un bouton ; POST consomme le lien
// (les antivirus de messagerie qui visitent les liens ne le « brûlent » pas).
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
    wsm_ai_membre_connecte($pdo, $email);
    $firmy = wsm_ai_firmy_de($pdo, $email);
    if (!$firmy) { tr_ouvrir_session($email); tr_aller('connexion', [], t('Aucun espace Trooper n\'est ouvert pour cette adresse.'), 'err'); }
    $choix = 0;
    if ($but === 'essai') {
        foreach ($firmy as $f) if ($f['m_role'] === 'proprietaire' && $f['etat'] === 'en_attente') $choix = (int) $f['id'];
    }
    if ($choix === 0 && count($firmy) === 1) $choix = (int) $firmy[0]['id'];
    tr_ouvrir_session($email, $choix);
    if ($choix === 0) tr_aller('choisir');
    $f = wsm_ai_firma($pdo, $choix);
    $m = wsm_ai_membre($pdo, $choix, $email);
    $admin = $m && wsm_ai_peut($m, 'admin');
    if ($but === 'essai' || ($admin && $f && ($f['etat'] === 'en_attente' || !array_filter(wsm_ai_postes($pdo, $choix), fn($p) => $p['statut'] === 'actif')))) {
        tr_aller('admin', [], t('Bienvenue sur Trooper.'));
    }
    tr_aller('accueil', [], t('Bienvenue.'));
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
