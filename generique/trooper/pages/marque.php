<?php
// La marque : sa charte (ton, mots à éviter, hashtags, exemples, couleurs,
// typographies), ses logos, et pour son propriétaire le réseau de franchisés
// (inviter, retirer). Un franchisé lit la charte et peut quitter la marque.
// Les droits sont revérifiés par la bibliothèque (agenci_marques.php), sauf
// le détachement, dont les rôles se vérifient ici (wsm_ai_detacher ne les
// contrôle pas, par construction).
// Le propriétaire peut aussi importer la charte depuis un PDF (agenci_import_charte.php) :
// la lecture range une PROPOSITION, comparée à la charte actuelle ; seul le clic
// « Appliquer la proposition » écrit, champ par champ, ce qui est coché.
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
        foreach ($champs as $c) $l[$c] = is_string($x[$c] ?? null) ? trim($x[$c]) : '';
        if (implode('', $l) !== '') $r[] = $l;
    }
    return $r;
};

$charte = wsm_ai_charte($pdo, $mid);
$signature = wsm_ai_signature_normaliser($marque['signature'] ?? '');
if (tr_post()) {
    if (isset($_POST['signature_marque'])) {
        // La signature des e-mails de la marque : mêmes droits que la charte (la bibliothèque les vérifie).
        [$ok, $msg] = wsm_ai_marque_signature_enregistrer($pdo, $f, $m, tr_champ('signature'));
        if ($ok) tr_aller('marque', [], $msg);
        tr_flash($msg, 'err');
        if ($proprio) $signature = tr_champ('signature');   // la saisie reste à l'écran
    } elseif (isset($_POST['charte'])) {
        $in = ['ton' => tr_champ('ton'), 'mots_eviter' => tr_champ('mots_eviter'), 'hashtags' => tr_champ('hashtags'),
               'exemples' => tr_champ('exemples'), 'couleurs' => $lignes($_POST['couleurs'] ?? [], ['nom', 'hex', 'usage']),
               'typos' => $lignes($_POST['typos'] ?? [], ['nom', 'usage', 'source'])];
        [$ok, $msg] = wsm_ai_charte_enregistrer($pdo, $f, $m, $in);
        if ($ok) tr_aller('marque', [], $msg);
        tr_flash($msg, 'err');
        if ($proprio) $charte = $in + $charte;   // la saisie reste à l'écran, pour qui peut l'écrire
    } elseif (isset($_POST['depot']) || isset($_POST['lire']) || isset($_POST['appliquer']) || isset($_POST['ignorer'])) {
        // L'import de la charte : le propriétaire seul (la bibliothèque le revérifie).
        if (!$proprio) tr_aller('marque', [], t('Seul le propriétaire de la marque modifie sa charte.'), 'err');
        if (isset($_POST['depot'])) {   // sans JavaScript : l'envoi classique (envoi.js sinon, en morceaux)
            $typeDepot = tr_champ('type');
            if (!in_array($typeDepot, ['document', 'typographie', 'illustration'], true)) tr_aller('marque', [], t('Type de média inconnu.'), 'err');
            [$ok, $msg] = wsm_ai_media_ajouter($pdo, $f, $m, is_array($_FILES['fichier'] ?? null) ? $_FILES['fichier'] : [], ['type' => $typeDepot, 'portee' => 'marque']);
        } elseif (isset($_POST['lire'])) {
            @set_time_limit(300);   // la lecture d'un PDF de 100 pages prend plusieurs dizaines de secondes
            [$ok, $msg] = wsm_ai_charte_lire($pdo, $f, $m, (int) tr_champ('media'));
        } elseif (isset($_POST['appliquer'])) {
            [$ok, $msg] = wsm_ai_charte_appliquer($pdo, $f, $m, array_values(array_filter((array) ($_POST['champs'] ?? []), 'is_string')));
        } else {
            wsm_ai_charte_proposition_effacer($pdo, $mid);
            [$ok, $msg] = [true, t('Proposition écartée : la charte n\'a pas changé.')];
        }
        tr_aller('marque', [], $msg, $ok ? 'ok' : 'err');
    } elseif (isset($_POST['fb_lier']) || isset($_POST['fb_delier'])) {
        // La page Facebook de la marque (magasin 0) : le propriétaire seul ; la bibliothèque revérifie. Le jeton n'est jamais renvoyé à l'écran.
        if (!$proprio) tr_aller('marque', [], t('Seul le propriétaire de la marque lie la page de la marque.'), 'err');
        if (isset($_POST['fb_delier'])) [$ok, $msg] = wsm_ai_fb_delier($pdo, $f, $m, 0);
        else [$ok, $msg] = wsm_ai_fb_lier($pdo, $f, $m, 0, tr_champ('page_id'), tr_champ('jeton'), false);
        tr_aller('marque', [], $msg, $ok ? 'ok' : 'err');
    } elseif (isset($_POST['inviter'])) {
        [$ok, $msg, $secours] = wsm_ai_invitation_creer($pdo, $f, $m, tr_champ('email'), tr_champ('entreprise'),
            array_map('intval', array_filter((array) ($_POST['magasins'] ?? []), 'is_string')));
        // Le lien de secours n'est jamais montré : il ouvrirait l'espace de l'invité à qui le lit.
        if ($ok) tr_aller('marque', ['reseau' => 1], $secours === null ? $msg : t('L\'invitation est enregistrée, mais l\'e-mail n\'a pas pu partir : vérifiez l\'adresse, ou réessayez plus tard.'),
                          $secours === null ? 'ok' : 'err');
        tr_flash($msg, 'err');
    } elseif (isset($_POST['retirer'])) {
        // Le propriétaire de la marque (et de son espace) retire un franchisé, son nom recopié.
        if (!$proprio || !tr_proprio($ctx)) tr_aller('marque', [], t('Seul le propriétaire de la marque retire un franchisé.'), 'err');
        $cible = null;
        foreach ($autres as $c) if ((int) $c['id'] === (int) tr_champ('retirer')) $cible = $c;
        if (!$cible) tr_aller('marque', ['reseau' => 1], t('Client introuvable.'), 'err');
        if (trim(tr_champ('confirmation')) !== trim((string) $cible['nom'])) {
            tr_aller('marque', ['reseau' => 1], t('Recopiez exactement le nom de l\'entreprise pour confirmer.'), 'err');
        }
        [$ok, $msg] = wsm_ai_detacher($pdo, (int) $cible['id'], (string) $m['email']);
        tr_aller('marque', ['reseau' => 1], $msg, $ok ? 'ok' : 'err');
    } elseif (isset($_POST['quitter'])) {
        // Le propriétaire de l'espace franchisé quitte la marque, son nom recopié.
        if ($proprio || !tr_proprio($ctx)) tr_aller('marque', [], t('Seul le propriétaire de l\'espace quitte la marque.'), 'err');
        if (trim(tr_champ('confirmation')) !== trim((string) $marque['nom'])) {
            tr_aller('marque', [], t('Recopiez exactement le nom de la marque pour confirmer.'), 'err');
        }
        [$ok, $msg] = wsm_ai_detacher($pdo, (int) $f['id'], (string) $m['email']);
        tr_aller('marque', [], $msg, $ok ? 'ok' : 'err');
    }
}

$pagesFb = $proprio ? wsm_ai_fb_pages($pdo, $mid) : [];
$pageMarque = null; $pagesMagasins = [];
foreach ($pagesFb as $pg) { if ((int) $pg['magasin_id'] === 0) $pageMarque = $pg; else $pagesMagasins[] = $pg; }
$peutFb = $proprio && wsm_ai_fb_peut_lier($pdo, $f, $m, 0)[0];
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

$proposition = $proprio ? wsm_ai_charte_proposition($pdo, $mid) : null;
$import = [];   // les PDF de la marque, avec leur estimation (pages, crédits), pour « Lire la charte »
if ($proprio && !$proposition) {
    foreach (array_slice(array_filter(wsm_ai_medias($pdo, $f, ['type' => 'document', 'portee' => 'marque']), fn($x) => $x['mime'] === 'application/pdf'), 0, 3) as $x) $import[] = ['media' => $x, 'estimation' => wsm_ai_charte_estimer($pdo, $x)];
}
$nbDepots = [];
if ($proprio && !$proposition) foreach (['typographie', 'illustration'] as $k) $nbDepots[$k] = count(wsm_ai_medias($pdo, $f, ['type' => $k, 'portee' => 'marque']));

$champsCharte = ['ton' => t('Ton'), 'mots_eviter' => t('Mots à éviter'), 'hashtags' => t('Hashtags'), 'exemples' => t('Exemples'), 'couleurs' => t('Couleurs'), 'typos' => t('Typographies')];
$propose = []; $differents = [];
if ($proposition) {
    $propose = $proposition['proposition'] + ['ton' => '', 'mots_eviter' => '', 'hashtags' => '', 'exemples' => '', 'couleurs' => [], 'typos' => []];
    $differents = wsm_ai_charte_champs_differents($charte, $proposition['proposition']);
}
/** Le champ est-il vide dans la proposition ? (Un champ que le PDF ne donne pas n'est jamais coché d'office : il effacerait la charte.) */
$propVide = fn(string $k): bool => is_array($propose[$k] ?? null) ? !$propose[$k] : trim((string) ($propose[$k] ?? '')) === '';
/** Un champ pour la comparaison  ; $issue : la valeur vient de la proposition (une police peut y être reliée à un fichier de la médiathèque). */
$rendre = function (string $k, $v, bool $issue) use ($pastille, $pdo, $f): string {
    if (is_array($v) && !$v || (!is_array($v) && trim((string) $v) === '')) return '<p class="doux petit">' . e(t('Vide')) . '</p>';
    if ($k === 'couleurs') {
        $r = '<ul class="couleurs">';
        foreach ((array) $v as $c) $r .= '<li>' . $pastille((string) ($c['hex'] ?? '')) . '<b>' . e((string) ($c['nom'] ?? '')) . '</b> <span class="mono">' . e((string) ($c['hex'] ?? '')) . '</span>'
            . (trim((string) ($c['usage'] ?? '')) !== '' ? ' <span class="doux">' . e((string) $c['usage']) . '</span>' : '') . '</li>';
        return $r . '</ul>';
    }
    if ($k === 'typos') {
        $r = '<ul class="couleurs">';
        foreach ((array) $v as $x) {
            $fichier = '';
            $mx = $issue && (int) ($x['media_id'] ?? 0) > 0 ? wsm_ai_media($pdo, (int) $x['media_id']) : null;   // les propositions d'exemple n'ont pas de media_id
            if ($mx && wsm_ai_media_visible($pdo, $f, $mx)) $fichier = (string) ($mx['titre'] ?? '');
            $r .= '<li><b>' . e((string) ($x['nom'] ?? '')) . '</b>' . (trim((string) ($x['usage'] ?? '')) !== '' ? ' <span class="doux">' . e((string) $x['usage']) . '</span>' : '')
                . ($fichier !== '' ? ' ' . tr_tag(t('Fichier : %s', $fichier), 'info') : '') . '</li>';
        }
        return $r . '</ul>';
    }
    return '<p class="texte">' . e((string) $v) . '</p>';
};

tr_head(t('Marque'), $ctx, 'marque');
?>
<div class="titre-ligne"><h1><?= e($marque['nom']) ?></h1><?= tr_tag($proprio ? t('Propriétaire') : t('Franchisé')) ?></div>
<p class="intro"><?= $proprio ? e(t('Vous êtes propriétaire de la marque.')) . ' ' . e(t('Sa charte et ses logos sont donnés à chacun de vos agents, et à ceux de vos franchisés.'))
                             : e(t('Votre espace fait partie de cette marque : sa charte et ses logos sont donnés à vos agents.')) ?></p>
<div class="colonnes">
<div class="colonne">
<?php if ($proposition): ?>
  <section class="carte comparaison">
    <div class="entete-carte"><h2><?= e(t('Proposition de charte')) ?></h2>
      <span><?php if ($proposition['exemple']): ?><?= tr_tag(t('exemple'), 'warn') ?> <?php endif; ?><span class="doux petit"><?= e(t('Lue le %s', tr_date($proposition['created_at'], $f, true))) ?></span></span></div>
    <?php if ($proposition['exemple']): ?><p class="petit"><?= e(t('Ceci est un exemple : le PDF n\'a pas été lu (mode démonstration). Appliquez-le seulement pour essayer.')) ?></p><?php endif; ?>
    <?php if ($proposition['avertissements']): ?>
    <ul class="alertes avertissements"><?php foreach ($proposition['avertissements'] as $av): ?><li class="alerte"><?= e((string) $av) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <p class="doux petit"><?= e(t('Rien n\'est écrit dans la charte avant votre clic. Les champs qui changent sont cochés ; décochez ce que vous gardez tel quel.')) ?></p>
    <form method="post" class="pile"><?= tr_csrf_field() ?>
      <?php foreach ($champsCharte as $k => $libelle): $diff = !empty($differents[$k]); ?>
      <div class="cmp-champ">
        <label class="coche cmp-titre"><input type="checkbox" name="champs[]" value="<?= e($k) ?>"<?= $diff && !$propVide($k) ? ' checked' : '' ?>><span><?= e($libelle) ?></span></label>
        <?php if (!$diff): ?><?= tr_tag(t('Identique'), 'ok') ?><?php endif; ?>
        <div class="cmp-cols">
          <div><h3 class="cmp-legende"><?= e(t('Charte actuelle')) ?></h3><?= $rendre($k, $charte[$k], false) ?></div>
          <div><h3 class="cmp-legende"><?= e(t('Proposition')) ?></h3><?= $rendre($k, $propose[$k], true) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
      <div class="actions cmp-actions"><button class="btn primaire" type="submit" name="appliquer" value="1"><?= e(t('Appliquer la proposition')) ?></button>
        <button class="btn" type="submit" form="ignorer-proposition" name="ignorer" value="1" formnovalidate><?= e(t('Ignorer la proposition')) ?></button></div>
    </form>
    <form method="post" id="ignorer-proposition" hidden><?= tr_csrf_field() ?></form>
  </section>
<?php else: ?>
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
  <?php if ($proprio): ?>
  <section class="carte import-charte">
    <h2><?= e(t('Importer la charte')) ?></h2>
    <p class="doux petit"><?= e(t('Déposez le PDF de votre charte graphique : une lecture en propose le ton, les couleurs et les typographies. Rien n\'est changé avant que vous compariez et appliquiez.')) ?></p>
    <div class="depots">
    <?php foreach ([['document', t('Charte (PDF)'), 'application/pdf', t('PDF, %d Mo au plus.', intdiv(WSM_AI_MEDIA_MAX['document'], 1048576))],
                    ['typographie', t('Polices'), '.ttf,.otf,.woff2', t('TTF, OTF ou WOFF2, %d Mo au plus.', intdiv(WSM_AI_MEDIA_MAX['typographie'], 1048576))],
                    ['illustration', t('Illustrations'), 'image/jpeg,image/png,image/webp,image/gif' . (wsm_ai_media_svg_dispo() ? ',image/svg+xml' : ''),
                     t('JPEG, PNG, WebP, GIF%s, %d Mo au plus.', wsm_ai_media_svg_dispo() ? ', SVG' : '', intdiv(WSM_AI_MEDIA_MAX['illustration'], 1048576))]] as [$typeDepot, $titreDepot, $accept, $aide]): ?>
      <form method="post" enctype="multipart/form-data" class="depot pile" data-envoi="<?= e(tr_url('envoi')) ?>" data-retour="<?= e(tr_url('marque')) ?>"
            data-t-progres="<?= e(t('Envoi en cours : %s', '{n} %')) ?>" data-t-fin="<?= e(t('Assemblage et contrôle du fichier…')) ?>"
            data-t-erreur="<?= e(t('L\'envoi a échoué : vérifiez votre connexion, puis recommencez.')) ?>"><?= tr_csrf_field() ?>
        <input type="hidden" name="depot" value="1"><input type="hidden" name="type" value="<?= e($typeDepot) ?>"><input type="hidden" name="portee" value="marque">
        <label><?= e($titreDepot) ?> <?= tr_champ_fichier('fichier', $accept, true) ?><small><?= e($aide) ?></small></label>
        <div class="depot-actions"><button class="btn" type="submit"><?= e(t('Déposer')) ?></button></div>
      </form>
    <?php endforeach; ?>
    </div>
    <?php if ($nbDepots['typographie'] + $nbDepots['illustration'] > 0): ?>
    <p class="doux petit"><?= e(t('Déjà dans la médiathèque de la marque : %d police(s), %d illustration(s).', $nbDepots['typographie'], $nbDepots['illustration'])) ?>
      <a href="<?= e(tr_url('mediatheque', ['type' => 'typographie'])) ?>"><?= e(t('Médiathèque')) ?></a></p>
    <?php endif; ?>
    <h3><?= e(t('Lire la charte')) ?></h3>
    <?php if (!$import): ?>
      <p class="doux petit"><?= e(t('Déposez d\'abord un PDF : il apparaît ici, avec le coût de sa lecture.')) ?></p>
    <?php else: ?>
    <ul class="lectures">
    <?php foreach ($import as $x): $est = $x['estimation']; ?>
      <li>
        <span class="lecture-nom"><b><?= e($x['media']['titre'] ?: t('Charte')) ?></b>
          <small class="doux"><?php if ($est['erreur'] === ''): ?><?= e(($est['approx'] ? t('environ %d pages', $est['pages']) : tn((int) $est['pages'], '%d page', '%d pages'))
              . ', ' . tn((int) $est['credits'], 'environ %d crédit', 'environ %d crédits')) ?><?php else: ?><?= e($est['erreur']) ?><?php endif; ?></small></span>
        <?php if ($est['erreur'] === ''): ?>
        <form method="post" class="actions"><?= tr_csrf_field() ?><input type="hidden" name="media" value="<?= (int) $x['media']['id'] ?>">
          <button class="btn" type="submit" name="lire" value="1"><?= e(t('Lire la charte')) ?></button></form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
    </ul>
    <p class="doux petit"><?= e(t('Les crédits de la lecture sont comptés sur votre entreprise. La lecture peut prendre une minute.')) ?></p>
    <?php endif; ?>
  </section>
  <?php endif; ?>
<?php endif; ?>
  <section class="carte" id="signature">
    <h2><?= e(t('Signature des e-mails')) ?></h2>
    <p class="doux petit"><?= e(t('Vos agents terminent par elle chaque e-mail qu\'ils préparent, sauf si l\'agent ou le magasin a la sienne. À la validation, un e-mail où elle manque est signalé : rien n\'est ajouté sans vous.')) ?></p>
    <?php if ($proprio): ?>
    <form method="post" class="pile"><?= tr_csrf_field() ?><input type="hidden" name="signature_marque" value="1">
      <label><?= e(t('Texte de la signature')) ?> <small><?= e(t('%d caractères au plus. Vide : aucune signature de marque.', WSM_AI_SIGNATURE_MAX)) ?></small>
        <textarea name="signature" rows="4" maxlength="1000" placeholder="<?= e(t('Ex. : L\'équipe %s', $marque['nom'])) ?>"><?= e($signature) ?></textarea></label>
      <div><button class="btn" type="submit"><?= e(t('Enregistrer la signature')) ?></button></div>
    </form>
    <?php elseif ($signature !== ''): ?>
    <p class="doux petit"><?= e(t('Fournie par votre marque : %s', $marque['nom'])) ?></p>
    <p class="texte"><?= e($signature) ?></p>
    <?php else: ?>
    <p class="doux"><?= e(t('La marque n\'a pas de signature : celle de votre magasin ou de l\'agent est utilisée.')) ?></p>
    <?php endif; ?>
  </section>
</div>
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
    <?php if ($proprio): ?>
    <section class="carte">
      <h2><?= e(t('Page Facebook de la marque')) ?></h2>
      <?php if (!$pageMarque): ?><p><?= tr_tag(t('Aucune page liée')) ?></p>
      <?php elseif ((string) $pageMarque['statut'] === 'ok'): ?><p><?= tr_tag(t('Page liée'), 'ok') ?> <b><?= e($pageMarque['nom']) ?></b></p>
      <?php else: ?><p><?= tr_tag(t('Page en erreur'), 'err') ?> <b><?= e($pageMarque['nom']) ?></b><br><small class="doux"><?= e($pageMarque['erreur']) ?></small></p>
      <?php endif; ?>
      <?php if ($peutFb): ?>
      <form method="post" class="pile"><?= tr_csrf_field() ?>
        <label><?= e(t('Identifiant de la page')) ?> <input type="text" name="page_id" inputmode="numeric" maxlength="30" required></label>
        <label><?= e(t('Jeton d\'accès de la page')) ?> <input name="jeton" type="password" autocomplete="off" maxlength="500" required></label>
        <p class="doux petit"><?= e(t('Meta Business Suite ou l\'explorateur de l\'API Graph : un jeton de page longue durée avec les droits de lecture et de gestion des posts.')) ?></p>
        <div class="actions"><button class="btn" name="fb_lier" value="1" type="submit"><?= e($pageMarque ? t('Remplacer la page') : t('Lier cette page')) ?></button></div>
      </form>
      <?php if ($pageMarque): ?>
      <form method="post" class="actions"><?= tr_csrf_field() ?>
        <button class="lien danger" name="fb_delier" value="1" type="submit" onclick="return confirm(<?= e(json_encode(t('Délier la page %s ?', $pageMarque['nom']), JSON_UNESCAPED_UNICODE)) ?>)"><?= e(t('Délier la page')) ?></button></form>
      <?php endif; ?>
      <?php endif; ?>
      <?php if ($pagesMagasins): ?>
      <h3><?= e(t('Pages des magasins')) ?></h3>
      <ul>
      <?php foreach ($pagesMagasins as $pg): ?>
        <li><b><?= e($pg['magasin_nom']) ?></b> : <?= e($pg['nom']) ?> <?= (string) $pg['statut'] === 'ok' ? tr_tag(t('Page liée'), 'ok') : tr_tag(t('Page en erreur'), 'err') . ' <small class="doux">' . e($pg['erreur']) . '</small>' ?></li>
      <?php endforeach; ?>
      </ul>
      <p class="doux petit"><?= th('Chaque page de magasin se lie ou se délie dans <a href="%s">Magasins</a>.', tr_url('magasins')) ?></p>
      <?php endif; ?>
    </section>
    <?php endif; ?>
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
    <?php if ($magasins): $coches = array_map('intval', array_filter((array) ($_POST['magasins'] ?? []), 'is_string')); ?>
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
<?php if ($proprio && !$proposition): ?><script defer src="envoi.js?v=<?= (int) @filemtime(__DIR__ . '/../envoi.js') ?>"></script><?php endif; ?>
<?php tr_foot();
