<?php
// Étape 1 — Présenter l'entreprise : ce que chaque agent doit savoir de vous.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma'];

if (tr_post()) {
    $in = $_POST;
    $in['mode_demo'] = !empty($_POST['mode_demo']) ? 1 : 0;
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
  <label><?= e(t('Ton et éléments de marque')) ?> <small><?= e(t('Vouvoiement, style, mots à éviter, signature commune.')) ?></small>
    <textarea name="ton" rows="2" maxlength="1000" placeholder="<?= e(t('Ex. : vouvoiement, chaleureux et précis, jamais de superlatifs.')) ?>"><?= $v('ton') ?></textarea></label>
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
<?php tr_foot();
