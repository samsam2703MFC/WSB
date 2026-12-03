<?php
// Saisie du code reçu par SMS. Le numéro, l'adresse et le but viennent UNIQUEMENT de la session
// ($_SESSION['tr_code'], posée par tr_code_attendre) : rien n'est repris du formulaire sauf le code.
defined('TROOPER') || exit;

$c = $_SESSION['tr_code'] ?? null;
$but = is_array($c) ? (string) ($c['but'] ?? '') : '';
$valide = is_array($c) && in_array($but, ['connexion', 'essai', 'portable', 'changer', 'reconnexion'], true) && wsm_ai_tel_valide((string) ($c['tel'] ?? ''))
       && time() - (int) ($c['at'] ?? 0) <= 600 && wsm_ai_sms_actif();
// Un code « portable », « changer » ou « reconnexion » n'a de sens que dans la session qui l'a demandé.
if ($valide && $but === 'portable') $valide = $ctx['tel'] === '' && $ctx['support'] === null && $ctx['email'] !== '' && $ctx['email'] === (string) $c['email'];
if ($valide && $but === 'changer') $valide = $ctx['tel'] !== '' && $ctx['tel'] !== (string) $c['tel'];
if ($valide && $but === 'reconnexion') $valide = $ctx['support'] === null && $ctx['tel'] !== '' && $ctx['tel'] === (string) $c['tel'];
if (!$valide) {
    unset($_SESSION['tr_code']);
    tr_aller('connexion');
}
$tel = (string) $c['tel'];
$email = (string) $c['email'];
$retour = match ($but) { 'essai' => 'essai', 'connexion' => 'connexion', 'reconnexion' => 'confidentialite', default => 'portable' };
$dejaPris = t('Ce numéro est déjà utilisé par une autre personne de cette entreprise.');

if (tr_post()) {
    $action = tr_champ('action');
    if ($action === 'renvoyer') {
        $r = wsm_ai_code_envoyer($pdo, $but, $tel, $email, (int) $c['firma'], tr_ip(), wsm_ai_langue());
        if ($r === 'ok') { $_SESSION['tr_code']['at'] = time(); tr_aller('code', [], t('Un nouveau code vient d\'être envoyé.')); }
        tr_aller('code', [], $r === 'limit' ? t('Trop de demandes. Réessayez dans quelques minutes.') : t('L\'envoi du SMS a échoué. Réessayez dans un instant.'), 'err');
    }
    $r = wsm_ai_code_verifier($pdo, $but, $tel, $email, tr_champ('code'), tr_ip());
    if ($r['wynik'] !== 'ok') {
        // Connexion : un code faux, périmé ou trop essayé se disent pareil (un numéro inconnu n'a jamais de code).
        $msg = match ($r['wynik']) {
            'limit' => $but === 'connexion' ? t('Code incorrect ou expiré.') : t('Trop d\'essais. Demandez un nouveau code.'),
            'stary' => $but === 'connexion' ? t('Code incorrect ou expiré.') : t('Ce code a expiré. Demandez-en un nouveau.'),
            default => $but === 'connexion' ? t('Code incorrect ou expiré.') : t('Code incorrect.'),
        };
        tr_aller('code', [], $msg, 'err');
    }
    // Essai : l'entreprise vient de la session ET du code ; elles doivent être la même, sinon rien n'est ouvert.
    if ($but === 'essai' && ((int) $r['firma'] <= 0 || (int) $r['firma'] !== (int) ($c['firma'] ?? 0))) {
        unset($_SESSION['tr_code']);
        tr_aller('essai', [], t('Code incorrect.'), 'err');
    }
    unset($_SESSION['tr_code']);
    switch ($but) {
        case 'connexion':
            wsm_ai_membres_connectes_tel($pdo, $tel);
            tr_entree($pdo, wsm_ai_firmy_du_tel($pdo, $tel), '', $tel, 'connexion');
        case 'portable':
            if (wsm_ai_tel_conflit_email($pdo, $email, $tel)) tr_aller('portable', [], $dejaPris, 'err');
            wsm_ai_tel_poser_email($pdo, $email, $tel);
            wsm_ai_membres_connectes_tel($pdo, $tel);
            tr_entree($pdo, wsm_ai_firmy_du_tel($pdo, $tel), $email, $tel, 'connexion');
        case 'changer':
            $ancien = $ctx['tel'];
            if (wsm_ai_tel_conflit_changer($pdo, $ancien, $tel)) tr_aller('portable', [], $dejaPris, 'err');
            $firma = (int) ($_SESSION['tr']['firma'] ?? 0);
            wsm_ai_tel_changer($pdo, $ancien, $tel);
            tr_ouvrir_session($ctx['email'], $firma, $tel);
            tr_aller('accueil', [], t('Votre numéro est enregistré.'));
        case 'reconnexion':
            // L'identité est de nouveau prouvée : la session repart de maintenant (« at »), même entreprise, même numéro.
            tr_ouvrir_session($ctx['email'], (int) ($_SESSION['tr']['firma'] ?? 0), $tel);
            tr_aller('confidentialite', [], t('Identité confirmée : vous pouvez supprimer l\'espace pendant 15 minutes.'));
        default:   // essai : le numéro n'est posé que sur le propriétaire de CETTE entreprise (jamais sur les autres lignes de l'adresse)
            if (wsm_ai_tel_conflit_firma($pdo, (int) $r['firma'], $email, $tel)) tr_aller('essai', [], $dejaPris, 'err');
            if (!wsm_ai_essai_confirmer($pdo, (int) $r['firma'], $email, $tel)) tr_aller('connexion', [], t('Code incorrect.'), 'err');
            tr_entree($pdo, wsm_ai_firmy_du_tel($pdo, $tel), '', $tel, 'essai');
    }
}
tr_head(t('Code de connexion'), $ctx, '');
?>
<section class="accueil-public">
  <div class="carte etroite">
    <div class="titre-troop"><?= tr_troop(1, 88) ?><h1><?= e(t('Saisissez votre code')) ?></h1></div>
    <p class="doux"><?= th('Saisissez le code envoyé au %s', wsm_ai_tel_masque($tel)) ?></p>
    <form method="post" class="pile">
      <?= tr_csrf_field() ?><input type="hidden" name="action" value="valider">
      <label><?= e(t('Code à 6 chiffres')) ?>
        <input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6" autofocus></label>
      <button class="btn primaire" type="submit"><?= e(t('Valider')) ?></button>
    </form>
    <form method="post" class="pile">
      <?= tr_csrf_field() ?><input type="hidden" name="action" value="renvoyer">
      <button class="btn" type="submit"><?= e(t('Renvoyer le code')) ?></button>
    </form>
    <?php if ($but === 'connexion'): ?>
    <p class="doux petit"><?= th('Pas reçu de SMS ? <a href="%s">Recevoir un lien par e-mail</a>', tr_url('connexion', ['par' => 'email'])) ?></p>
    <?php endif; ?>
    <p class="doux petit"><a href="<?= e(tr_url($retour)) ?>"><?= e($but === 'reconnexion' ? t('Annuler') : t('Changer de numéro')) ?></a></p>
  </div>
</section>
<?php tr_foot();
