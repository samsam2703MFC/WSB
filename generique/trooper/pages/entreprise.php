<?php
// Étape 1, Présenter l'entreprise : ce que chaque agent doit savoir de vous.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma'];

if (tr_post() && isset($_POST['mentions'])) {
    $in = [];
    foreach (['raison', 'adresse', 'cp', 'ville', 'pays', 'tva', 'iban', 'tel'] as $k) $in[$k] = tr_champ($k);
    [$ok, $msg] = wsm_ai_firma_mentions_ecrire($pdo, $f, $ctx['membre'], $in);
    if ($ok) tr_aller('entreprise', [], $msg);
    tr_flash($msg, 'err');
} elseif (tr_post()) {
    $in = $_POST;
    $in['mode_demo'] = !empty($_POST['mode_demo']) ? 1 : 0;
    $in['ton'] = (string) $f['ton'];   // le ton se règle dans la charte de la marque ; l'ancien reste, jamais effacé ici
    [$ok, $msg] = wsm_ai_firma_profil($pdo, $f, $ctx['membre'], $in);
    if ($ok) tr_aller('entreprise', [], $msg);
    tr_flash($msg, 'err');
}
$v = fn(string $k) => tr_val($k, (string) ($f[$k] ?? ''));
$fuseaux = ['Europe/Paris', 'Europe/Brussels', 'Europe/Zurich', 'Europe/Luxembourg', 'Europe/Warsaw', 'Europe/London', 'Europe/Lisbon', 'Europe/Madrid',
            'Europe/Berlin', 'Europe/Rome', 'America/Montreal', 'America/New_York', 'Africa/Casablanca', 'Africa/Dakar', 'Africa/Abidjan', 'Indian/Reunion',
            'America/Guadeloupe', 'America/Martinique', 'Pacific/Noumea', 'Pacific/Tahiti', 'UTC'];
if (!in_array($f['fuseau'], $fuseaux, true)) $fuseaux[] = $f['fuseau'];
tr_head(t('Entreprise'), $ctx, 'entreprise');
?>
<h1><?= e(t('Présenter votre entreprise')) ?></h1>
<p class="intro"><?= e(t('Ces informations sont données à chaque agent, à chaque tâche. Quelques phrases suffisent : votre métier, vos clients, ce que vous attendez.')) ?></p>
<form method="post" class="carte pile">
  <?= tr_csrf_field() ?>
  <div class="deux">
    <label><?= e(t('Nom de l\'entreprise')) ?> <input type="text" name="nom" required maxlength="200" value="<?= $v('nom') ?>"></label>
    <label><?= e(t('Site web')) ?> <input type="text" name="site" maxlength="300" placeholder="https://" value="<?= $v('site') ?>"></label>
  </div>
  <label><?= e(t('Activité')) ?> <small><?= e(t('Ce que vous faites, pour qui, où.')) ?></small>
    <textarea name="activite" rows="3" maxlength="2000" placeholder="<?= e(t('Ex. : distributeur de matériel de cuisine professionnelle pour la restauration, 12 personnes, Lyon.')) ?>"><?= $v('activite') ?></textarea></label>
  <label><?= e(t('Objectifs')) ?> <small><?= e(t('Ce que les agents doivent vous aider à obtenir.')) ?></small>
    <textarea name="objectifs" rows="3" maxlength="2000" placeholder="<?= e(t('Ex. : répondre aux devis dans la journée, relancer les prospects, désengorger le support.')) ?>"><?= $v('objectifs') ?></textarea></label>
  <p class="doux petit"><?= th('Le ton, les mots à éviter, les couleurs et les logos se règlent dans la charte de la <a href="%s">marque</a>.', tr_url('marque')) ?></p>
  <div class="trois">
    <label><?= e(t('Langue de travail')) ?> <select name="langue">
      <?php foreach (WSM_AI_LANGUES as $k => $l): ?><option value="<?= e($k) ?>"<?= $f['langue'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select></label>
    <label><?= e(t('Fuseau horaire')) ?> <select name="fuseau">
      <?php foreach ($fuseaux as $z): ?><option<?= $f['fuseau'] === $z ? ' selected' : '' ?>><?= e($z) ?></option><?php endforeach; ?>
    </select></label>
    <label><?= e(t('Plafond mensuel, tous agents')) ?> <small><?= e(t('en crédits ; 0 = aucun')) ?></small>
      <input type="number" name="budget_global" min="0" value="<?= (int) $f['budget_global'] ?>"></label>
  </div>
  <label class="coche"><input type="checkbox" name="mode_demo" value="1"<?= !empty($f['mode_demo']) ? ' checked' : '' ?>>
    <?= e(t('Mode démonstration : réponses simulées, aucun appel au moteur IA ni à vos API, aucune consommation réelle.')) ?></label>
  <div><button class="btn primaire" type="submit"><?= e(t('Enregistrer')) ?></button></div>
</form>
<?php $mv = fn(string $k) => tr_val($k, (string) ($f['leg_' . $k] ?? '')); ?>
<form method="post" class="carte pile" id="mentions">
  <?= tr_csrf_field() ?>
  <input type="hidden" name="mentions" value="1">
  <h2><?= e(t('Mentions des devis')) ?></h2>
  <p class="doux petit"><?= e(t('Ces mentions figurent en en-tête et en pied de vos devis. Laissez la raison sociale vide pour reprendre le nom de l\'entreprise.')) ?></p>
  <div class="deux">
    <label><?= e(t('Raison sociale')) ?> <input type="text" name="raison" maxlength="200" placeholder="<?= e((string) $f['nom']) ?>" value="<?= $mv('raison') ?>"></label>
    <label><?= e(t('Numéro de TVA')) ?> <input type="text" name="tva" maxlength="40" value="<?= $mv('tva') ?>"></label>
  </div>
  <label><?= e(t('Adresse')) ?> <input type="text" name="adresse" maxlength="300" value="<?= $mv('adresse') ?>"></label>
  <div class="trois">
    <label><?= e(t('Code postal')) ?> <input type="text" name="cp" maxlength="20" value="<?= $mv('cp') ?>"></label>
    <label><?= e(t('Ville')) ?> <input type="text" name="ville" maxlength="120" value="<?= $mv('ville') ?>"></label>
    <label><?= e(t('Pays')) ?> <input type="text" name="pays" maxlength="60" value="<?= $mv('pays') ?>"></label>
  </div>
  <div class="deux">
    <label><?= e(t('IBAN')) ?> <input type="text" name="iban" maxlength="42" value="<?= $mv('iban') ?>"></label>
    <label><?= e(t('Téléphone')) ?> <input type="text" name="tel" maxlength="40" value="<?= $mv('tel') ?>"></label>
  </div>
  <div><button class="btn" type="submit"><?= e(t('Enregistrer les mentions')) ?></button></div>
</form>
<?php tr_foot();
