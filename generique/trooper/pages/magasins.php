<?php
// Les magasins : le propriétaire de la marque les crée, les confie à un
// franchisé et les supprime ; un franchisé tient le détail des siens (adresse,
// horaires). Les droits se jouent dans agenci_marques.php
// (wsm_ai_magasin_enregistrer, wsm_ai_magasin_supprimer) : la page ne montre
// que ce qui serait accepté.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma']; $m = $ctx['membre'];
$marque = wsm_ai_marque_de($pdo, $f);
if (!$marque) {
    tr_head(t('Magasins'), $ctx, 'magasins');
    echo tr_vide(t('Aucune marque'), t('Cet espace n\'est rattaché à aucune marque pour le moment. Contactez le support Trooper.'));
    tr_foot();
    exit;
}
$proprio = wsm_ai_marque_proprietaire($marque, $f);
$sansProprio = (int) $marque['proprietaire_firma_id'] <= 0;
$creer = $proprio || $sansProprio;      // créer et supprimer
$edit = (int) ($_GET['m'] ?? 0);

if (tr_post()) {
    if (isset($_POST['fb_lier']) || isset($_POST['fb_delier'])) {
        // La page Facebook d'un magasin : la bibliothèque revérifie les droits (agenci_pages_fb.php). Le jeton n'est jamais renvoyé à l'écran.
        $cible = (int) ($_POST['magasin'] ?? 0);
        if (isset($_POST['fb_delier'])) [$ok, $msg] = wsm_ai_fb_delier($pdo, $f, $m, $cible);
        else [$ok, $msg] = wsm_ai_fb_lier($pdo, $f, $m, $cible, tr_champ('page_id'), tr_champ('jeton'), isset($_POST['accord']));
        tr_aller('magasins', [], $msg, $ok ? 'ok' : 'err');
    }
    if (isset($_POST['supprimer'])) {
        [$ok, $msg] = wsm_ai_magasin_supprimer($pdo, $f, $m, (int) $_POST['supprimer']);
        tr_aller('magasins', [], $msg, $ok ? 'ok' : 'err');
    }
    $id = (int) ($_POST['id'] ?? 0);
    $in = array_intersect_key(array_map(fn($v) => is_string($v) ? $v : '', $_POST), array_flip(array_merge(WSM_AI_MAGASIN_CHAMPS, ['signature'], $proprio ? ['firma_id'] : [])));
    [$ok, $msg] = wsm_ai_magasin_enregistrer($pdo, $f, $m, $in, $id);
    if ($ok) tr_aller('magasins', [], $msg);
    tr_flash($msg, 'err');
    $edit = $id;
}
$magasins = wsm_ai_magasins($pdo, $f);
$clients = $proprio ? wsm_ai_marque_clients($pdo, (int) $marque['id']) : [];
$pagesFb = [];
foreach (wsm_ai_fb_pages($pdo, (int) $marque['id']) as $pg) $pagesFb[(int) $pg['magasin_id']] = $pg;
$enEdition = null;
foreach ($magasins as $x) if ((int) $x['id'] === $edit) $enEdition = $x;

/** Le formulaire d'un magasin ($x null : création). Un seul à l'écran, d'où un seul bouton jaune. */
$formulaire = function (?array $x) use ($proprio, $creer, $clients, $f): string {
    $v = fn(string $k, string $def = '') => tr_val($k, (string) ($x[$k] ?? $def));
    $nomLibre = $creer || $x === null;
    ob_start(); ?>
    <form method="post" class="pile"><?= tr_csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($x['id'] ?? 0) ?>">
      <div class="deux">
        <label><?= e(t('Nom du magasin')) ?> <input type="text" name="nom" maxlength="200"<?= $nomLibre ? ' required' : ' readonly' ?> value="<?= $v('nom') ?>"></label>
        <?php if ($proprio): $choisi = (int) (isset($_POST['firma_id']) ? $_POST['firma_id'] : ($x['firma_id'] ?? 0)); ?>
        <label><?= e(t('Exploitant')) ?> <select name="firma_id">
          <option value="0"><?= e(t('Sans exploitant')) ?></option>
          <?php foreach ($clients as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === $choisi ? ' selected' : '' ?>><?= e((int) $c['id'] === (int) $f['id'] ? t('%s (vous)', $c['nom']) : $c['nom']) ?></option><?php endforeach; ?>
        </select></label>
        <?php endif; ?>
      </div>
      <label><?= e(t('Adresse')) ?> <input type="text" name="adresse" maxlength="300" autocomplete="street-address" value="<?= $v('adresse') ?>"></label>
      <div class="trois">
        <label><?= e(t('Code postal')) ?> <input type="text" name="code_postal" maxlength="20" autocomplete="postal-code" value="<?= $v('code_postal') ?>"></label>
        <label><?= e(t('Ville')) ?> <input type="text" name="ville" maxlength="120" value="<?= $v('ville') ?>"></label>
        <label><?= e(t('Pays')) ?> <input type="text" name="pays" maxlength="2" placeholder="FR" title="<?= e(t('Code du pays, deux lettres')) ?>" value="<?= $v('pays', 'FR') ?>"></label>
      </div>
      <label><?= e(t('Horaires')) ?> <textarea name="horaires" rows="2" maxlength="1000" placeholder="<?= e(t('Ex. : du lundi au samedi, 9 h 30 à 19 h')) ?>"><?= $v('horaires') ?></textarea></label>
      <label><?= e(t('Signature des e-mails')) ?> <small><?= e(t('Celle des agents de l\'exploitant quand il n\'exploite que ce magasin ; sinon, celle de la marque. %d caractères au plus.', 1000)) ?></small>
        <textarea name="signature" rows="3" maxlength="1000"><?= $v('signature') ?></textarea></label>
      <div class="actions"><button class="btn primaire" type="submit"><?= e($x ? t('Enregistrer') : t('Ajouter le magasin')) ?></button>
        <?php if ($x): ?><a class="btn" href="<?= e(tr_url('magasins')) ?>"><?= e(t('Annuler')) ?></a><?php endif; ?></div>
    </form>
    <?php return (string) ob_get_clean();
};

tr_head(t('Magasins'), $ctx, 'magasins');
?>
<h1><?= e(t('Magasins')) ?></h1>
<p class="intro"><?= e($proprio ? t('Tous les magasins de la marque %s, et le franchisé qui exploite chacun.', $marque['nom'])
                   : ($sansProprio ? t('Les magasins que vous exploitez pour la marque %s.', $marque['nom'])
                                   : t('Les magasins que vous exploitez pour la marque %s. Son propriétaire les crée et vous les confie ; vous en tenez l\'adresse et les horaires.', $marque['nom']))) ?></p>
<?php if (!$magasins): ?>
  <?= tr_vide(t('Aucun magasin'), $creer ? t('Ajoutez votre premier magasin ci-dessous.') : t('Le propriétaire de la marque ne vous a pas encore confié de magasin.')) ?>
<?php else: ?>
<section class="carte">
  <table class="rwd magasins"><thead><tr><th><?= e(t('Magasin')) ?></th><th><?= e(t('Ville')) ?></th><th><?= e(t('Exploitant')) ?></th><th><?= e(t('Horaires')) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($magasins as $x): ?>
    <tr id="mag-<?= (int) $x['id'] ?>">
      <td data-l="<?= e(t('Magasin')) ?>"><b><?= e($x['nom']) ?></b><?php if ($x['adresse'] !== ''): ?><br><small class="doux"><?= e($x['adresse']) ?></small><?php endif; ?></td>
      <td data-l="<?= e(t('Ville')) ?>"><?= e(trim($x['code_postal'] . ' ' . $x['ville'])) ?></td>
      <td data-l="<?= e(t('Exploitant')) ?>"><?= $x['exploitant_nom'] !== '' ? e((int) $x['firma_id'] === (int) $f['id'] ? t('%s (vous)', $x['exploitant_nom']) : $x['exploitant_nom']) : '<span class="doux">' . e(t('Sans exploitant')) . '</span>' ?></td>
      <td data-l="<?= e(t('Horaires')) ?>" class="texte petit"><?= e($x['horaires']) ?></td>
      <td><?php if ((int) $x['id'] !== $edit): ?>
        <form method="post" class="actions"><?= tr_csrf_field() ?><a class="btn" href="<?= e(tr_url('magasins', ['m' => (int) $x['id']])) ?>#mag-<?= (int) $x['id'] ?>"><?= e(t('Modifier')) ?></a>
          <?php if ($creer): ?><button class="lien danger" name="supprimer" value="<?= (int) $x['id'] ?>" type="submit" onclick="return confirm(<?= e(json_encode(t('Supprimer le magasin %s ?', $x['nom']), JSON_UNESCAPED_UNICODE)) ?>)"><?= e(t('Supprimer')) ?></button><?php endif; ?></form>
      <?php endif; ?></td>
    </tr>
    <?php if ((int) $x['id'] === $edit): ?>
    <tr class="edition"><td colspan="5"><?= $formulaire($x) ?></td></tr>
    <?php endif; ?>
  <?php endforeach; ?>
  </tbody></table>
</section>
<?php endif; ?>
<?php if ($magasins): ?>
<section class="carte">
  <h2><?= e(t('Pages Facebook')) ?></h2>
  <p class="intro"><?= e(t('Liez la page Facebook d\'un magasin pour que Trooper en vérifie les posts avec la charte de la marque.')) ?></p>
  <?php foreach ($magasins as $x): $mid = (int) $x['id']; $pg = $pagesFb[$mid] ?? null; [$peut] = wsm_ai_fb_peut_lier($pdo, $f, $m, $mid); ?>
  <div class="pile" id="fb-<?= $mid ?>">
    <h3><?= e($x['nom']) ?></h3>
    <?php if (!$pg): ?><p><?= tr_tag(t('Aucune page liée')) ?></p>
    <?php elseif ((string) $pg['statut'] === 'ok'): ?><p><?= tr_tag(t('Page liée'), 'ok') ?> <b><?= e($pg['nom']) ?></b></p>
    <?php else: ?><p><?= tr_tag(t('Page en erreur'), 'err') ?> <b><?= e($pg['nom']) ?></b><br><small class="doux"><?= e($pg['erreur']) ?></small></p>
    <?php endif; ?>
    <?php if ($peut): ?>
    <form method="post" class="pile"><?= tr_csrf_field() ?><input type="hidden" name="magasin" value="<?= $mid ?>">
      <div class="deux">
        <label><?= e(t('Identifiant de la page')) ?> <input type="text" name="page_id" inputmode="numeric" maxlength="30" required></label>
        <label><?= e(t('Jeton d\'accès de la page')) ?> <input name="jeton" type="password" autocomplete="off" maxlength="500" required></label>
      </div>
      <p class="doux petit"><?= e(t('Meta Business Suite ou l\'explorateur de l\'API Graph : un jeton de page longue durée avec les droits de lecture et de gestion des posts.')) ?></p>
      <?php if (!$proprio): ?>
      <label class="case"><input type="checkbox" name="accord" value="1" required> <?= e(t('En liant cette page, vous acceptez que la marque %s vérifie ses posts et puisse, après validation, supprimer ceux qui ne respectent pas sa charte.', $marque['nom'])) ?></label>
      <?php endif; ?>
      <div class="actions"><button class="btn" name="fb_lier" value="1" type="submit"><?= e($pg ? t('Remplacer la page') : t('Lier cette page')) ?></button></div>
    </form>
    <?php endif; ?>
    <?php if ($pg && ($peut || $proprio)): ?>
    <form method="post" class="actions"><?= tr_csrf_field() ?><input type="hidden" name="magasin" value="<?= $mid ?>">
      <button class="lien danger" name="fb_delier" value="1" type="submit" onclick="return confirm(<?= e(json_encode(t('Délier la page %s ?', $pg['nom']), JSON_UNESCAPED_UNICODE)) ?>)"><?= e(t('Délier la page')) ?></button></form>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>
<?php if ($creer && !$enEdition): ?>
<section class="carte">
  <h2><?= e(t('Ajouter un magasin')) ?></h2>
  <?= $formulaire(null) ?>
</section>
<?php endif; ?>
<?php tr_foot();
