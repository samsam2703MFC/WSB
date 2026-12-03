<?php
// La marque : sa charte (ton, mots à éviter, hashtags, exemples, couleurs,
// typographies), ses logos, et pour son propriétaire le réseau de franchisés
// (inviter, retirer). Un franchisé lit la charte et peut quitter la marque.
// Les droits sont revérifiés par la bibliothèque (agenci_marques.php), sauf
// le détachement, dont les rôles se vérifient ici (wsm_ai_detacher ne les
// contrôle pas, par construction).
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma']; $m = $ctx['membre'];
$marque = wsm_ai_marque_de($pdo, $f);
if (!$marque) {
    tr_head(t('Marque'), $ctx, 'marque');
    echo tr_vide(t('Aucune marque'), t('Cet espace n\'est rattaché à aucune marque pour le moment. Contactez le support Trooper.'));
    tr_foot();
    exit;
}
$mid = (int) $marque['id'];
$proprio = wsm_ai_marque_proprietaire($marque, $f);
$autres = array_values(array_filter(wsm_ai_marque_clients($pdo, $mid), fn($c) => (int) $c['id'] !== (int) $f['id']));

/** Les lignes d'un tableau saisi (couleurs, typographies), sans les lignes vides. */
$lignes = function ($brut, array $champs): array {
    $r = [];
    foreach ((array) $brut as $x) {
        if (!is_array($x)) continue;
        $l = [];
        foreach ($champs as $c) $l[$c] = trim((string) ($x[$c] ?? ''));
        if (implode('', $l) !== '') $r[] = $l;
    }
    return $r;
};

$charte = wsm_ai_charte($pdo, $mid);
if (tr_post()) {
    if (isset($_POST['charte'])) {
        $in = ['ton' => (string) ($_POST['ton'] ?? ''), 'mots_eviter' => (string) ($_POST['mots_eviter'] ?? ''), 'hashtags' => (string) ($_POST['hashtags'] ?? ''),
               'exemples' => (string) ($_POST['exemples'] ?? ''), 'couleurs' => $lignes($_POST['couleurs'] ?? [], ['nom', 'hex', 'usage']),
               'typos' => $lignes($_POST['typos'] ?? [], ['nom', 'usage', 'source'])];
        [$ok, $msg] = wsm_ai_charte_enregistrer($pdo, $f, $m, $in);
        if ($ok) tr_aller('marque', [], $msg);
        tr_flash($msg, 'err');
        $charte = $in + $charte;   // la saisie reste à l'écran
    } elseif (isset($_POST['inviter'])) {
        [$ok, $msg, $secours] = wsm_ai_invitation_creer($pdo, $f, $m, (string) ($_POST['email'] ?? ''), (string) ($_POST['entreprise'] ?? ''),
            array_map('intval', (array) ($_POST['magasins'] ?? [])));
        // Le lien de secours n'est jamais montré : il ouvrirait l'espace de l'invité à qui le lit.
        if ($ok) tr_aller('marque', ['reseau' => 1], $secours === null ? $msg : t('L\'invitation est enregistrée, mais l\'e-mail n\'a pas pu partir : vérifiez l\'adresse, ou réessayez plus tard.'),
                          $secours === null ? 'ok' : 'err');
        tr_flash($msg, 'err');
    } elseif (isset($_POST['retirer'])) {
        // Le propriétaire de la marque (et de son espace) retire un franchisé, son nom recopié.
        if (!$proprio || !tr_proprio($ctx)) tr_aller('marque', [], t('Seul le propriétaire de la marque retire un franchisé.'), 'err');
        $cible = null;
        foreach ($autres as $c) if ((int) $c['id'] === (int) $_POST['retirer']) $cible = $c;
        if (!$cible) tr_aller('marque', ['reseau' => 1], t('Client introuvable.'), 'err');
        if (trim((string) ($_POST['confirmation'] ?? '')) !== trim((string) $cible['nom'])) {
            tr_aller('marque', ['reseau' => 1], t('Recopiez exactement le nom de l\'entreprise pour confirmer.'), 'err');
        }
        [$ok, $msg] = wsm_ai_detacher($pdo, (int) $cible['id'], (string) $m['email']);
        tr_aller('marque', ['reseau' => 1], $msg, $ok ? 'ok' : 'err');
    } elseif (isset($_POST['quitter'])) {
        // Le propriétaire de l'espace franchisé quitte la marque, son nom recopié.
        if ($proprio || !tr_proprio($ctx)) tr_aller('marque', [], t('Seul le propriétaire de l\'espace quitte la marque.'), 'err');
        if (trim((string) ($_POST['confirmation'] ?? '')) !== trim((string) $marque['nom'])) {
            tr_aller('marque', [], t('Recopiez exactement le nom de la marque pour confirmer.'), 'err');
        }
        [$ok, $msg] = wsm_ai_detacher($pdo, (int) $f['id'], (string) $m['email']);
        tr_aller('marque', [], $msg, $ok ? 'ok' : 'err');
    }
}

$invitations = $proprio ? wsm_ai_invitations_en_attente($pdo, $mid) : [];
$reseau = $proprio && ($autres || $invitations || isset($_GET['reseau']) || isset($_POST['inviter']));
$magasins = $reseau ? wsm_ai_magasins($pdo, $f) : [];
$parClient = [];
foreach ($magasins as $x) $parClient[(int) $x['firma_id']] = ($parClient[(int) $x['firma_id']] ?? 0) + 1;
$hex = fn(string $h) => preg_match('/^#[0-9A-Fa-f]{6}$/', $h) ? $h : '';
$pastille = fn(string $h) => '<span class="pastille"' . ($hex($h) !== '' ? ' style="background:' . e($hex($h)) . '"' : '') . ' aria-hidden="true"></span>';
$couleurs = array_values((array) $charte['couleurs']);
$typos = array_values((array) $charte['typos']);
$vide = trim($charte['ton'] . $charte['mots_eviter'] . $charte['hashtags'] . $charte['exemples']) === '' && !$couleurs && !$typos;

tr_head(t('Marque'), $ctx, 'marque');
?>
<div class="titre-ligne"><h1><?= e($marque['nom']) ?></h1><?= tr_tag($proprio ? t('Propriétaire') : t('Franchisé')) ?></div>
<p class="intro"><?= $proprio ? e(t('Vous êtes propriétaire de la marque.')) . ' ' . e(t('Sa charte et ses logos sont donnés à chacun de vos agents, et à ceux de vos franchisés.'))
                             : e(t('Votre espace fait partie de cette marque : sa charte et ses logos sont donnés à vos agents.')) ?></p>
<div class="colonnes">
  <section class="carte">
    <div class="entete-carte"><h2><?= e(t('Charte')) ?></h2>
      <?php if ($charte['updated_at'] !== ''): ?><span class="doux petit"><?= e(t('Modifiée le %s', tr_date($charte['updated_at'], $f))) ?></span><?php endif; ?></div>
    <?php if ($proprio): ?>
    <form method="post" class="pile"><?= tr_csrf_field() ?><input type="hidden" name="charte" value="1">
      <label><?= e(t('Ton')) ?> <small><?= e(t('Vouvoiement, style, signature commune.')) ?></small>
        <textarea name="ton" rows="2" maxlength="1000" placeholder="<?= e(t('Ex. : vouvoiement, chaleureux et précis, jamais de superlatifs.')) ?>"><?= e($charte['ton']) ?></textarea></label>
      <div class="deux">
        <label><?= e(t('Mots à éviter')) ?> <input type="text" name="mots_eviter" maxlength="1000" value="<?= e($charte['mots_eviter']) ?>"></label>
        <label><?= e(t('Hashtags')) ?> <input type="text" name="hashtags" maxlength="500" placeholder="#" value="<?= e($charte['hashtags']) ?>"></label>
      </div>
      <label><?= e(t('Exemples')) ?> <small><?= e(t('Quelques phrases dans le style de la marque, une par ligne.')) ?></small>
        <textarea name="exemples" rows="3" maxlength="5000"><?= e($charte['exemples']) ?></textarea></label>
      <fieldset><legend><?= e(t('Couleurs')) ?></legend>
        <div class="lignes-charte">
        <?php foreach (array_slice(array_merge($couleurs, [[], []]), 0, 12) as $i => $c): $h = (string) ($c['hex'] ?? ''); ?>
          <div class="ligne-couleur"><?= $pastille($h) ?>
            <input type="text" name="couleurs[<?= $i ?>][nom]" maxlength="60" placeholder="<?= e(t('Nom')) ?>" aria-label="<?= e(t('Nom')) ?>" value="<?= e((string) ($c['nom'] ?? '')) ?>">
            <input type="text" class="mono" name="couleurs[<?= $i ?>][hex]" maxlength="7" placeholder="#RRGGBB" aria-label="<?= e(t('Code')) ?>" value="<?= e($h) ?>"
              oninput="this.parentNode.firstElementChild.style.background=/^#([0-9a-f]{3}){1,2}$/i.test(this.value)?this.value:''">
            <input type="text" class="usage" name="couleurs[<?= $i ?>][usage]" maxlength="200" placeholder="<?= e(t('Usage')) ?>" aria-label="<?= e(t('Usage')) ?>" value="<?= e((string) ($c['usage'] ?? '')) ?>">
          </div>
        <?php endforeach; ?>
        </div>
        <p class="doux petit"><?= e(t('Code #RRGGBB. 12 couleurs au plus ; enregistrez pour avoir de nouvelles lignes.')) ?></p>
      </fieldset>
      <fieldset><legend><?= e(t('Typographies')) ?></legend>
        <div class="lignes-charte">
        <?php foreach (array_slice(array_merge($typos, [[]]), 0, 6) as $i => $x): ?>
          <div class="ligne-typo">
            <input type="text" name="typos[<?= $i ?>][nom]" maxlength="100" placeholder="<?= e(t('Nom')) ?>" aria-label="<?= e(t('Nom')) ?>" value="<?= e((string) ($x['nom'] ?? '')) ?>">
            <input type="text" name="typos[<?= $i ?>][usage]" maxlength="200" placeholder="<?= e(t('Usage')) ?>" aria-label="<?= e(t('Usage')) ?>" value="<?= e((string) ($x['usage'] ?? '')) ?>">
            <input type="url" class="source" name="typos[<?= $i ?>][source]" maxlength="500" placeholder="https://" aria-label="<?= e(t('Source')) ?>" value="<?= e((string) ($x['source'] ?? '')) ?>">
          </div>
        <?php endforeach; ?>
        </div>
      </fieldset>
      <div><button class="btn primaire" type="submit"><?= e(t('Enregistrer la charte')) ?></button></div>
    </form>
    <?php else: ?>
    <p class="doux petit"><?= e(t('Fournie par votre marque : %s', $marque['nom'])) ?></p>
    <?php if ($vide): ?>
      <p class="doux"><?= e(t('La marque n\'a pas encore de charte.')) ?></p>
    <?php else: ?>
      <dl class="charte">
        <?php foreach (['ton' => t('Ton'), 'mots_eviter' => t('Mots à éviter'), 'hashtags' => t('Hashtags'), 'exemples' => t('Exemples')] as $k => $l): if (trim($charte[$k]) === '') continue; ?>
          <dt><?= e($l) ?></dt><dd class="texte"><?= e($charte[$k]) ?></dd>
        <?php endforeach; ?>
        <?php if ($couleurs): ?><dt><?= e(t('Couleurs')) ?></dt><dd><ul class="couleurs">
          <?php foreach ($couleurs as $c): ?><li><?= $pastille((string) $c['hex']) ?><b><?= e($c['nom']) ?></b> <span class="mono"><?= e($c['hex']) ?></span><?php if ($c['usage'] !== ''): ?> <span class="doux"><?= e($c['usage']) ?></span><?php endif; ?></li><?php endforeach; ?>
        </ul></dd><?php endif; ?>
        <?php if ($typos): ?><dt><?= e(t('Typographies')) ?></dt><dd><ul class="couleurs">
          <?php foreach ($typos as $x): ?><li><b><?= e($x['nom']) ?></b><?php if ($x['usage'] !== ''): ?> <span class="doux"><?= e($x['usage']) ?></span><?php endif; ?>
            <?php if (str_starts_with((string) $x['source'], 'https://')): ?> <a href="<?= e($x['source']) ?>" rel="noopener noreferrer"><?= e(t('Source')) ?></a><?php endif; ?></li><?php endforeach; ?>
        </ul></dd><?php endif; ?>
      </dl>
    <?php endif; ?>
    <?php endif; ?>
  </section>
  <aside>
    <section class="carte">
      <h2><?= e(t('Logos')) ?></h2>
      <ul class="logos">
      <?php foreach (WSM_AI_LOGO_ROLES as $role => $libelle): $logo = wsm_ai_media_logo($pdo, $mid, $role); ?>
        <li><span class="vignette<?= $role === 'logo_fonce' && $logo ? ' fonce' : '' ?>"><?php if ($logo): ?><img src="<?= e(tr_url('media', ['id' => (int) $logo['id']])) ?>" alt="<?= e($logo['alt'] ?: t($libelle)) ?>" loading="lazy"><?php endif; ?></span>
          <span><?= e(t($libelle)) ?><?php if (!$logo): ?><br><small class="doux"><?= e(t('Aucun')) ?></small><?php endif; ?></span></li>
      <?php endforeach; ?>
      </ul>
      <p class="doux petit"><?= $proprio ? th('Les logos se choisissent dans la <a href="%s">médiathèque</a>.', tr_url('mediatheque')) : e(t('Fournis par la marque.')) ?></p>
    </section>
    <?php if (!$proprio && tr_proprio($ctx)): ?>
    <section class="carte zone-danger">
      <h2><?= e(t('Quitter la marque')) ?></h2>
      <p class="petit"><?= e(t('Votre espace reprend sa propre marque. Les magasins que vous exploitez et vos médias vous suivent ; la charte, les logos et les médias de la marque restent à la marque.')) ?></p>
      <form method="post" class="pile"><?= tr_csrf_field() ?>
        <label><?= th('Recopiez le nom de la marque : <b>%s</b>', $marque['nom']) ?><input type="text" name="confirmation" required autocomplete="off"></label>
        <div><button class="btn danger" name="quitter" value="1" type="submit"><?= e(t('Quitter la marque')) ?></button></div></form>
    </section>
    <?php endif; ?>
  </aside>
</div>

<?php if ($reseau): ?>
<h2 class="section" id="reseau"><?= e(t('Réseau')) ?></h2>
<section class="carte">
  <h3><?= e(t('Franchisés')) ?></h3>
  <?php if (!$autres): ?>
    <p class="doux"><?= e(t('Aucun franchisé pour le moment.')) ?></p>
  <?php else: ?>
  <table class="rwd"><thead><tr><th><?= e(t('Entreprise')) ?></th><th><?= e(t('Magasins')) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($autres as $c): ?>
    <tr>
      <td data-l="<?= e(t('Entreprise')) ?>"><b><?= e($c['nom']) ?></b><br><small class="doux"><?= e($c['email']) ?></small></td>
      <td data-l="<?= e(t('Magasins')) ?>"><?= (int) ($parClient[(int) $c['id']] ?? 0) ?></td>
      <td><?php if (tr_proprio($ctx)): ?>
        <details class="retirer"><summary><?= e(t('Retirer de la marque')) ?></summary>
          <form method="post" class="pile"><?= tr_csrf_field() ?><input type="hidden" name="retirer" value="<?= (int) $c['id'] ?>">
            <p class="petit doux"><?= e(t('Il garde son espace, ses agents, les magasins qu\'il exploite et ses médias ; il perd la charte, les logos et les médias de la marque.')) ?></p>
            <label><?= th('Recopiez le nom de l\'entreprise : <b>%s</b>', $c['nom']) ?><input type="text" name="confirmation" required autocomplete="off"></label>
            <div><button class="btn danger" type="submit"><?= e(t('Retirer de la marque')) ?></button></div></form>
        </details>
      <?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
  <?php if ($invitations): ?>
  <h3><?= e(t('Invitations en attente')) ?></h3>
  <table class="rwd"><thead><tr><th><?= e(t('E-mail')) ?></th><th><?= e(t('Entreprise')) ?></th><th><?= e(t('Magasins')) ?></th><th><?= e(t('Valable jusqu\'au')) ?></th></tr></thead><tbody>
  <?php foreach ($invitations as $x): ?>
    <tr><td data-l="<?= e(t('E-mail')) ?>"><?= e($x['email']) ?></td><td data-l="<?= e(t('Entreprise')) ?>"><?= e($x['firma_nom']) ?></td>
      <td data-l="<?= e(t('Magasins')) ?>"><?= count(wsm_ai_invitation_magasin_ids($x)) ?></td><td data-l="<?= e(t('Valable jusqu\'au')) ?>"><?= e(tr_date($x['expires_at'], $f)) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</section>
<?php if (tr_proprio($ctx)): ?>
<section class="carte">
  <h2><?= e(t('Inviter un franchisé')) ?></h2>
  <p class="doux petit"><?= e(t('Il reçoit un lien valable 7 jours. Avec un espace Trooper à lui, il le rattache à la marque ; sinon il en crée un, déjà dans la marque.')) ?></p>
  <form method="post" class="pile"><?= tr_csrf_field() ?><input type="hidden" name="inviter" value="1">
    <div class="deux">
      <label><?= e(t('Entreprise')) ?> <input type="text" name="entreprise" maxlength="200" value="<?= tr_val('entreprise') ?>"></label>
      <label><?= e(t('E-mail')) ?> <input type="email" name="email" required value="<?= tr_val('email') ?>"></label>
    </div>
    <?php if ($magasins): $coches = array_map('intval', (array) ($_POST['magasins'] ?? [])); ?>
    <fieldset><legend><?= e(t('Magasins à lui confier')) ?></legend>
      <div class="grille-choix">
      <?php foreach ($magasins as $x): ?>
        <label class="coche"><input type="checkbox" name="magasins[]" value="<?= (int) $x['id'] ?>"<?= in_array((int) $x['id'], $coches, true) ? ' checked' : '' ?>>
          <span><?= e($x['nom']) ?><?= $x['ville'] !== '' ? ', ' . e($x['ville']) : '' ?><br><small class="doux"><?= $x['exploitant_nom'] !== '' ? e(t('Exploité par %s', $x['exploitant_nom'])) : e(t('Sans exploitant')) ?></small></span></label>
      <?php endforeach; ?>
      </div>
      <p class="doux petit"><?= e(t('Un magasin déjà exploité passe au franchisé invité quand il accepte.')) ?></p>
    </fieldset>
    <?php endif; ?>
    <div><button class="btn" type="submit"><?= e(t('Envoyer l\'invitation')) ?></button></div>
  </form>
</section>
<?php endif; ?>
<?php elseif ($proprio && tr_proprio($ctx)): ?>
<section class="carte mise-en-avant">
  <p><?= e(t('Vous avez des franchisés ? Invitez-les : leurs agents suivront votre charte et vos logos.')) ?>
    <a href="<?= e(tr_url('marque', ['reseau' => 1])) ?>#reseau"><?= e(t('Inviter un franchisé')) ?></a></p>
</section>
<?php endif; ?>
<?php tr_foot();
