<?php
// L'atelier d'un catalogue : ?p=catalogue&id=N&e=1..6, et une page : ?p=catalogue&id=N&page=K.
// Chaque étape est un formulaire qui enregistre (wsm_ai_catalogue_maj) puis mène à l'étape suivante.
defined('TROOPER') || exit;
require_once __DIR__ . '/../catalogue_atelier.php';
$f = $ctx['firma']; $m = $ctx['membre']; $fid = (int) $f['id'];
$id = (int) ($_GET['id'] ?? 0);
$cat = $id > 0 ? wsm_ai_catalogue($pdo, $fid, $id) : null;
if ($id > 0 && !$cat) tr_cat_introuvable($ctx);
if (!wsm_ai_cat_peut($pdo, $f, $m)) tr_aller('catalogues');
$e = max(1, min(6, (int) ($_GET['e'] ?? 1)));
$K = (int) ($_GET['page'] ?? 0);
if (!$cat && ($e !== 1 || $K > 0)) tr_aller('catalogue', ['e' => 1]);
if ($cat && $K > 0 && ($K < 1 || $K > $cat['taille'])) tr_aller('catalogue', ['id' => $id, 'e' => 5]);
$imprime = $cat && $cat['statut'] === 'imprime';
$valider = wsm_ai_cat_peut($pdo, $f, $m, 'valider');
$tous = [];
foreach (wsm_ai_produits($pdo, $fid, false) as $p) $tous[$p['id']] = $p;
$retour = fn(int $etape, array $plus = []) => array_merge(['id' => $id, 'e' => $etape], $plus);

// ---- Les enregistrements ---------------------------------------------------
if (tr_post()) {
    $q = array_diff_key($_GET, ['p' => 1]);
    $champ = fn(string $k) => tr_champ($k);
    $liste = fn(string $k) => array_values(array_filter((array) ($_POST[$k] ?? []), 'is_scalar'));
    if ($K > 0) {
        // Une page intérieure : sa mise en page, sa catégorie, sa gamme, son gabarit, son en-tête…
        $pages = $cat['reglages']['pages'];
        $i = $K - 3;
        if (!isset($pages[$i])) tr_aller('catalogue', $q, t('Les pages de la marque se modifient dans la charte des catalogues.'), 'err');
        $pg = $pages[$i];
        $pg['layout'] = isset(WSM_AI_CAT_MISES[$champ('layout')]) || $champ('layout') === WSM_AI_CAT_LIBRE ? $champ('layout') : $pg['layout'];
        $pg['category'] = $champ('category') !== '' ? $champ('category') : null;
        $pg['gamme'] = $champ('gamme') !== '' ? $champ('gamme') : null;
        $pg['product'] = (int) $champ('product') > 0 ? (int) $champ('product') : null;
        $pg['template'] = $champ('template');
        $pg['header'] = $champ('header');
        $pg['script'] = $champ('script') === '1';
        $pg['desc'] = $champ('desc') === '1';
        $pg['filler'] = in_array($champ('filler'), WSM_AI_CAT_REMPLISSAGES, true) ? $champ('filler') : null;
        $pg['text'] = trim($champ('text')) !== '' ? mb_substr(trim($champ('text')), 0, 400) : null;
        $pages[$i] = $pg;
        [$ok, $msg] = wsm_ai_catalogue_maj($pdo, $f, $m, $id, ['pages' => $pages]);
        tr_aller('catalogue', $q, $ok ? t('Page enregistrée.') : $msg, $ok ? 'ok' : 'err');
    }
    $action = $champ('action');
    if ($e === 1) {
        $champs = ['titre' => $champ('titre'), 'format' => $champ('format'), 'source' => $champ('source') ?: 'choix', 'langs' => $liste('langs'), 'gammes' => $liste('gammes')];
        if ($action === 'depuis' && $cat) {
            [$ok, $msg, $nouveau] = wsm_ai_catalogue_creer($pdo, $f, $m, ['titre' => t('%s (copie)', $cat['titre']), 'depuis' => $id]);
            tr_aller('catalogue', $ok ? ['id' => $nouveau, 'e' => 1] : $q, $ok ? t('Nouveau catalogue, à partir de « %s ».', $cat['titre']) : $msg, $ok ? 'ok' : 'err');
        }
        if (!$cat) {
            if ((int) $champ('depuis') > 0) { $champs['depuis'] = (int) $champ('depuis'); unset($champs['format'], $champs['source'], $champs['langs'], $champs['gammes']); }
            if ((int) $champ('taille') > 0) $champs['taille'] = (int) $champ('taille');
            [$ok, $msg, $nouveau] = wsm_ai_catalogue_creer($pdo, $f, $m, $champs);
            if ($ok) tr_aller('catalogue', ['id' => $nouveau, 'e' => 2], $msg);
            tr_flash($msg, 'err');
        } else {
            $t = (int) $champ('taille');
            if (!(($t === 0 && !$cat['taille_fixe']) || ($t > 0 && $cat['taille_fixe'] && $t === $cat['taille']))) $champs['taille'] = $t;
            [$ok, $msg] = wsm_ai_catalogue_maj($pdo, $f, $m, $id, $champs);
            if ($ok) tr_aller('catalogue', $retour(2));
            tr_flash($msg, 'err');
        }
    } elseif ($e === 2) {
        [$ok, $msg] = wsm_ai_catalogue_maj($pdo, $f, $m, $id, ['produits' => array_map('intval', $liste('produits')), 'promotions' => array_map('intval', $liste('promotions'))]);
        tr_aller('catalogue', $ok ? $retour(3) : $q, $ok ? '' : $msg, 'err');
    } elseif ($e === 3) {
        if ($action === 'repartir') {
            [$ok, $msg] = wsm_ai_catalogue_maj($pdo, $f, $m, $id, ['repartir' => true]);
            tr_aller('catalogue', $q, $ok ? t('Pages réparties.') : $msg, $ok ? 'ok' : 'err');
        }
        if ($action === 'taille') {
            [$ok, $msg] = wsm_ai_catalogue_maj($pdo, $f, $m, $id, ['taille' => (int) $champ('taille')] + ((int) $champ('taille') === 0 ? ['repartir' => true] : []));
            tr_aller('catalogue', $q, $ok ? t('Nombre de pages enregistré.') : $msg, $ok ? 'ok' : 'err');
        }
        $c = $champ('categorie');
        [$ok, $msg] = wsm_ai_catalogue_maj($pdo, $f, $m, $id, ['categories' => [$c => [
            'layout' => $champ('layout'), 'template' => $champ('template'), 'header' => $champ('header'),
            'script' => $champ('script') === '1', 'desc' => $champ('desc') === '1',
            'pleine' => $champ('avec_pleine') === '1' ? (int) $champ('pleine') : 0]]]);
        if (!$ok) tr_aller('catalogue', $q, $msg, 'err');
        if ($action === 'rester') tr_aller('catalogue', $retour(3, ['cat' => $champ('suivante') !== '' ? $champ('suivante') : $c]), t('Catégorie « %s » enregistrée.', $c));
        tr_aller('catalogue', $retour(4));
    } elseif ($e === 6) {
        [$ok, $msg] = wsm_ai_catalogue_statut($pdo, $f, $m, $id, $champ('statut'));
        tr_aller('catalogue', $q, $msg, $ok ? 'ok' : 'err');
    }
    tr_aller('catalogue', $q);
}

// ---- Ce que les écrans partagent ---------------------------------------------
$ver = $cat ? tr_cat_version($cat) : 'fr';
$rendu = $cat ? tr_cat_ctx_rendu($pdo, $f, $cat, $ver) : null;
$mises = tr_cat_mises_noms();
$verrou = fn() => '<span class="verrou" title="' . e(t('Page de la marque')) . '">' . tr_cat_cadenas() . '</span>';
$bandeauImprime = $imprime ? '<div class="bandeau">' . e(t('Ce catalogue est imprimé : il ne se modifie plus.')) . ' '
    . '<form method="post" action="' . e(tr_url('catalogue', ['id' => $id, 'e' => 1])) . '" style="display:inline">' . tr_csrf_field()
    . '<input type="hidden" name="action" value="depuis"><button class="lien" type="submit">' . e(t('Partir de ce catalogue')) . '</button></form></div>' : '';
$dis = $imprime ? ' disabled' : '';
$categories = [];
if ($cat) foreach ($cat['reglages']['produits'] as $pid) if (isset($tous[$pid])) $categories[$tous[$pid]['categorie']][] = $tous[$pid];
uksort($categories, fn($a, $b) => strcmp((string) $a, (string) $b));

// ---- Une page ------------------------------------------------------------------
if ($K > 0) {
    $pg = $cat['pages_remplies'][$K - 1];
    tr_head(t('Page %d', $K) . ' · ' . $cat['titre'], $ctx, 'mes-agents', ['css' => ['catalogue.css'], 'tete' => tr_html(tr_cat_polices_liens($rendu['charte']))]);
    echo tr_cat_onglets($pdo, $ctx, 'catalogues') . $bandeauImprime;
    echo '<p class="fil"><a href="' . e(tr_url('catalogues')) . '">' . e(t('Imprimés et catalogues')) . '</a> › <a href="' . e(tr_url('catalogue', $retour(5))) . '">' . e($cat['titre']) . '</a> › ' . e(t('Page %d', $K)) . '</p>';
    $vign = '';
    foreach ($cat['pages_remplies'] as $x) $vign .= '<a href="' . e(tr_url('catalogue', ['id' => $id, 'page' => $x['n'], 'ver' => $ver])) . '"' . ($x['n'] === $K ? ' aria-current="page"' : '') . '>' . tr_cat_page($x, $cat, $rendu) . '<small>' . $x['n'] . '</small></a>';
    echo tr_cat_conteneur($rendu, $cat, 'vignettes', $vign);
    echo '<div class="edition">' . tr_cat_conteneur($rendu, $cat, 'grande', tr_cat_page($pg, $cat, $rendu)) . '<div>';
    if ($pg['sorte'] === 'marque') {
        echo '<section class="carte"><h2>' . e(t('Page %d sur %d', $K, $cat['taille']) . ' · ' . tr_cat_page_titre($pg)) . '</h2>'
           . '<p>' . e(t('C\'est une page de la marque : elle vient de la charte des catalogues et ne se modifie pas ici.')) . '</p>'
           . '<div class="actions"><a class="btn" href="' . e(tr_url('catalogue', $retour(5))) . '">' . e(t('Retour')) . '</a><a class="btn primaire" href="' . e(tr_url('catalogue-charte')) . '">' . e(t('Voir la charte')) . '</a></div></section>';
    } else {
        $p = $pg['page'];
        $gammes = array_values(array_unique(array_filter(array_map(fn($pid) => $tous[$pid]['gamme'] ?? '', $cat['reglages']['produits']))));
        $seg = function (string $nom, array $choix, ?string $actuel) use ($dis) {
            $h = '<span class="seg" role="radiogroup">';
            foreach ($choix as $k => $l) $h .= '<label><input type="radio" name="' . e($nom) . '" value="' . e($k) . '"' . ((string) $actuel === (string) $k ? ' checked' : '') . $dis . '>' . e($l) . '</label>';
            return $h . '</span>';
        };
        ?>
        <form method="post" class="carte"><?= tr_csrf_field() ?>
          <h2><?= e(t('Page %d sur %d', $K, $cat['taille']) . ' · ' . tr_cat_page_titre($pg)) ?></h2>
          <div class="pile">
            <label><?= e(t('Mise en page')) ?> <select name="layout"<?= $dis ?>><?php foreach ($mises as $k => $l): ?><option value="<?= e($k) ?>"<?= $p['layout'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
            <div class="lignes-opt" style="margin:0">
              <div><span class="lab"><?= e(t('Catégorie')) ?></span><select name="category" style="width:auto;max-width:100%"<?= $dis ?>><option value=""><?= e(t('Toutes (Notre sélection)')) ?></option>
                <?php foreach (array_keys($categories) as $c): ?><option value="<?= e($c) ?>"<?= $p['category'] === $c ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
              <?php if ($gammes): ?><div><span class="lab"><?= e(t('Gamme')) ?></span><select name="gamme" style="width:auto;max-width:100%"<?= $dis ?>><option value=""><?= e(t('Aucune')) ?></option>
                <?php foreach ($gammes as $g): ?><option value="<?= e($g) ?>"<?= $p['gamme'] === $g ? ' selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select></div><?php endif; ?>
              <div><span class="lab"><?= e(t('Pleine page')) ?></span><select name="product" style="width:auto;max-width:100%"<?= $dis ?>><option value=""><?= e(t('Le premier produit de la page')) ?></option>
                <?php foreach ($cat['reglages']['produits'] as $pid): if (!isset($tous[$pid])) continue; ?><option value="<?= (int) $pid ?>"<?= (int) $p['product'] === (int) $pid ? ' selected' : '' ?>><?= e($tous[$pid]['nom']) ?></option><?php endforeach; ?></select></div>
              <div><span class="lab"><?= e(t('Gabarit')) ?></span><?= $seg('template', tr_cat_gabarits_noms(), $p['template']) ?></div>
              <div><span class="lab"><?= e(t('En-tête')) ?></span><?= $seg('header', tr_cat_entetes_noms(), $p['header']) ?></div>
              <div><span class="lab"><?= e(t('Place libre')) ?></span><?= $seg('filler', ['photo' => t('Photo'), 'illustration' => t('Illustration'), '' => t('Aucune (page pleine)')], $p['filler'] ?? '') ?></div>
              <div><span class="lab"><?= e(t('Texte')) ?></span><label class="coche"><input type="checkbox" name="desc" value="1"<?= $p['desc'] ? ' checked' : '' ?><?= $dis ?>> <?= e(t('Description sous les photos, 2 lignes')) ?></label>
                <label class="coche"><input type="checkbox" name="script" value="1"<?= $p['script'] ? ' checked' : '' ?><?= $dis ?>> <?= e(t('Titre en lettres manuscrites')) ?></label></div>
            </div>
            <label><?= e(t('Un mot sur la page')) ?> <small><?= e(t('Facultatif : un conseil, une saison. 400 caractères au plus.')) ?></small>
              <textarea name="text" rows="2" maxlength="400"<?= $dis ?>><?= e((string) $p['text']) ?></textarea></label>
          </div>
          <div class="actions" style="margin-top:14px"><a class="btn" href="<?= e(tr_url('catalogue', $retour(5))) ?>"><?= e(t('Annuler')) ?></a><button class="btn primaire" type="submit"<?= $dis ?>><?= e(t('Enregistrer la page')) ?></button></div>
        </form>
        <?php
    }
    echo '</div></div>';
    tr_foot();
    return;
}

// ---- Les étapes ------------------------------------------------------------
tr_head(($cat['titre'] ?? t('Nouveau catalogue')) . ' · ' . t('Étape %d sur 6', $e), $ctx, 'mes-agents', ['css' => ['catalogue.css'], 'tete' => tr_html($rendu ? tr_cat_polices_liens($rendu['charte']) : '')]);
echo tr_cat_onglets($pdo, $ctx, 'catalogues') . tr_cat_etapes($e, $cat) . $bandeauImprime;
$troop = fn(string $html) => '<div class="dit"><span class="av" style="background-image:url(\'' . e(tr_ds('obrazy/postes/commercial-fr.svg')) . '\')" aria-hidden="true"></span><div class="bulle">' . $html . '</div></div>';
$suite = fn(int $n, string $libelle) => '<a class="btn primaire" href="' . e(tr_url('catalogue', $retour($n))) . '">' . e($libelle) . '</a>';
$precedent = fn(int $n) => '<a class="btn" href="' . e(tr_url('catalogue', $retour($n))) . '">' . e(t('Retour')) . '</a>';

if ($e === 1):
    $marque = wsm_ai_marque_de($pdo, $f);
    $mid = (int) ($marque['id'] ?? 0);
    $charte = wsm_ai_charte($pdo, $mid);
    $cc = wsm_ai_charte_cat($pdo, $mid);
    $autres = array_values(array_filter(wsm_ai_catalogues($pdo, $fid), fn($c) => $c['id'] !== $id));
    $gammesConnues = array_values(array_unique(array_filter(array_column($tous, 'gamme'))));
    $v = $cat ?? ['titre' => tr_champ('titre'), 'format' => tr_champ('format') ?: 'A4', 'source' => 'choix', 'langs' => ['fr'], 'taille' => 0, 'taille_fixe' => false, 'reglages' => ['gammes' => []]];
    $supports = [['catalogue', t('Catalogue'), t('A5 ou A4'), t('8 à 16 pages, par 2'), true], ['leaflet', t('Leaflet A5'), t('A5 recto verso'), t('2 faces'), false],
                 ['depliant', t('Dépliant A4'), t('A4 plié en 3'), t('6 volets'), false], ['bon', t('Bon de commande'), t('A4'), t('1 feuille, 2 si besoin'), false]];
    // Les pages de la marque, en petit : un catalogue fictif de 4 pages suffit à les rendre.
    $demo = ['id' => 0, 'titre' => $v['titre'] !== '' ? $v['titre'] : t('Votre catalogue'), 'format' => $v['format'], 'taille' => 4, 'marque_id' => $mid, 'charte_version' => null, 'pages_remplies' => [], 'langs' => ['fr']];
    $rDemo = tr_cat_ctx_rendu($pdo, $f, $demo, 'fr');
    $pm = '';
    foreach (['couverture', 'page2', 'avant_derniere', 'derniere'] as $i => $slot) $pm .= '<span>' . tr_cat_page(['n' => $i + 1, 'sorte' => 'marque', 'slot' => $slot, 'items' => []], $demo, $rDemo) . '<i class="verrou">' . tr_cat_cadenas() . '</i></span>';
?>
<section class="carte"><div class="fil-troop"><?= $troop('<p>' . e(t('Je prépare votre imprimé avec vos produits, vos prix et votre charte. Dites-moi le support, le titre et le format : je calcule les pages.')) . '</p>') ?></div></section>
<form method="post" action="<?= e(tr_url('catalogue', $cat ? ['id' => $id, 'e' => 1] : ['e' => 1])) ?>"><?= tr_csrf_field() ?>
<div class="colonnes"><div>
<section class="carte"><h2><?= e(t('Le support')) ?></h2><div class="choix-sup">
  <?php foreach ($supports as [$k, $nom, $fmt, $pages, $actif]): ?>
    <label class="sup<?= $actif ? '' : ' bientot' ?>"><input type="radio" name="support" value="<?= e($k) ?>"<?= $actif ? ' checked' : ' disabled' ?>><span><b><?= e($nom) ?></b><small><?= e($fmt . ' · ' . $pages) ?></small><?php if (!$actif): ?><small><?= e(t('Bientôt')) ?></small><?php endif; ?></span></label>
  <?php endforeach; ?>
</div></section>
<section class="carte"><h2><?= e(t('Ce catalogue')) ?></h2><div class="champs-cat">
  <label><?= e(t('Titre')) ?> <input type="text" name="titre" required maxlength="160" value="<?= e($v['titre']) ?>"<?= $dis ?>></label>
  <label><?= e(t('Source')) ?> <select name="source"<?= $dis ?>><option value="choix"<?= $v['source'] === 'choix' ? ' selected' : '' ?>><?= e(t('Au choix')) ?></option><?php if ($gammesConnues): ?><option value="gamme"<?= $v['source'] === 'gamme' ? ' selected' : '' ?>><?= e(t('Une ou des gammes')) ?></option><?php endif; ?></select></label>
  <label><?= e(t('Format')) ?> <select name="format"<?= $dis ?>><?php foreach (array_keys(WSM_AI_CAT_FORMATS) as $fm): ?><option<?= $v['format'] === $fm ? ' selected' : '' ?>><?= e($fm) ?></option><?php endforeach; ?></select></label>
  <label><?= e(t('Pages')) ?> <select name="taille"<?= $dis ?>><option value="0"><?= e($cat && !$cat['taille_fixe'] ? t('%d (calculé)', $cat['taille']) : t('Calculé')) ?></option>
    <?php foreach (WSM_AI_CAT_PAGES as $n): ?><option value="<?= $n ?>"<?= $cat && $cat['taille_fixe'] && $cat['taille'] === $n ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></label>
</div>
<div class="lignes-opt">
  <div><span class="lab"><?= e(t('Langues')) ?></span><?php foreach (WSM_AI_CAT_LANGUES as $l): ?><label class="coche"><input type="checkbox" name="langs[]" value="<?= e($l) ?>"<?= in_array($l, $v['langs'], true) ? ' checked' : '' ?><?= $dis ?>> <?= e($l === 'fr' ? t('Français') : t('Néerlandais')) ?></label><?php endforeach; ?></div>
  <?php if ($gammesConnues): ?><div><span class="lab"><?= e(t('Gammes')) ?></span><?php foreach ($gammesConnues as $g): ?><label class="coche"><input type="checkbox" name="gammes[]" value="<?= e($g) ?>"<?= in_array($g, $v['reglages']['gammes'], true) ? ' checked' : '' ?><?= $dis ?>> <?= e($g) ?></label><?php endforeach; ?></div><?php endif; ?>
</div>
<p class="doux petit" style="margin-top:10px"><?= e(t('Calculé : le nombre de pages suit les catégories choisies, par 2, de 8 à 16. Une gamme commence sur une page de gauche.')) ?></p></section>
<?php if (!$cat && $autres): ?>
<section class="carte"><h2><?= e(t('Partir d\'un imprimé en place')) ?></h2><ul class="afaire">
  <li><div class="txt"><label class="coche"><input type="radio" name="depuis" value="0" checked> <span><b><?= e(t('Partir de zéro')) ?></b></span></label></div></li>
  <?php foreach ($autres as $a): ?><li><div class="txt"><label class="coche"><input type="radio" name="depuis" value="<?= (int) $a['id'] ?>"> <span><b><?= e($a['titre']) ?></b><small class="doux" style="display:block"><?= e(t('Catalogue %s · %d pages', $a['format'], $a['taille'])) ?></small></span></label></div></li><?php endforeach; ?>
</ul><p class="doux petit" style="margin-top:10px"><?= e(t('Je reprends ses pages, ses produits et ses réglages par catégorie ; les prix sont relus dans votre liste.')) ?></p></section>
<?php endif; ?>
</div><aside>
<section class="carte"><div class="entete-carte"><h2><?= e(t('La charte appliquée')) ?></h2><a class="petit" href="<?= e(tr_url('catalogue-charte')) ?>"><?= e(t('Voir')) ?></a></div>
  <p class="doux petit"><?= e($cc['version'] > 0 ? t('De la page Marque et de la Charte des catalogues, version %d.', $cc['version']) : t('De la page Marque. La Charte des catalogues n\'est pas encore publiée.')) ?></p>
  <?php if ($charte['couleurs']): ?><div class="pastilles"><?php foreach (array_slice($charte['couleurs'], 0, 8) as $c): $h = tr_cat_hex($c['hex'] ?? ''); if ($h === null) continue; ?><span title="<?= e(($c['nom'] ?? '') . ' ' . $h) ?>" style="background:<?= e($h) ?>"></span><?php endforeach; ?></div><?php endif; ?>
  <ul class="resume"><li><span><?= e(t('Polices')) ?></span><b><?= e($charte['typos'] ? implode(', ', array_slice(array_column($charte['typos'], 'nom'), 0, 3)) : t('celles de l\'espace')) ?></b></li></ul>
  <?= tr_cat_conteneur($rDemo, $demo, 'pages-marque', $pm) ?>
  <p class="doux petit" style="margin-top:8px"><?= e(t('Les 4 pages de la marque sont verrouillées : couverture, page 2, avant-dernière, dernière.')) ?></p></section>
</aside></div>
<div class="actions"><a class="btn" href="<?= e(tr_url('catalogues')) ?>"><?= e(t('Annuler')) ?></a><?= $imprime ? $suite(2, t('Continuer : les produits')) : '<button class="btn primaire" type="submit">' . e(t('Continuer : les produits')) . '</button>' ?></div>
</form>
<?php
elseif ($e === 2):
    $actifs = array_filter($tous, fn($p) => $p['actif']);
    $parCat = [];
    foreach ($actifs as $p) $parCat[$p['categorie'] !== '' ? $p['categorie'] : t('Sans catégorie')][] = $p;
    $choisis = array_flip($cat['reglages']['produits']);
    $jour = date('Y-m-d');
    $promos = array_filter(wsm_ai_promotions_toutes($pdo, $fid), fn($p) => $p['au'] === null || $p['au'] >= $jour || in_array($p['id'], $cat['reglages']['promotions'], true));
    $nCat = count(array_unique(array_map(fn($pid) => $tous[$pid]['categorie'] ?? '', $cat['reglages']['produits'])));
?>
<form method="post"><?= tr_csrf_field() ?>
<section class="carte">
  <?php if (!$actifs): ?>
    <?= tr_vide(t('Aucun produit'), t('Importez d\'abord votre liste de produits (CSV) : nom, catégorie, prix.'), tr_admin($ctx) ? tr_url('produits') : '', t('Importer mes produits')) ?>
  <?php else: ?>
  <div class="filtres-p"><span class="seg"><?php foreach (array_keys($parCat) as $i => $c): ?><a href="#cat-<?= $i ?>"><?= e($c) ?></a><?php endforeach; ?></span><span class="doux petit"><?= e(tn(count($actifs), '%d produit en vente', '%d produits en vente')) ?></span></div>
  <?php $i = 0; foreach ($parCat as $c => $ps): ?>
    <h3 id="cat-<?= $i++ ?>" class="petit" style="margin:16px 0 8px"><?= e($c) ?></h3>
    <div class="produits" <?= tr_cat_variables($rendu['charte']) ?>>
    <?php foreach ($ps as $p): ?>
      <label class="prod"><input type="checkbox" name="produits[]" value="<?= (int) $p['id'] ?>"<?= isset($choisis[$p['id']]) ? ' checked' : '' ?><?= $dis ?>>
        <span class="ph"><?= tr_cat_photo($rendu, (int) $p['media_id'], $p['nom']) ?></span><span class="coche" aria-hidden="true"></span>
        <?php if (!$p['media_id']): ?><span class="tag marque-p"><?= e(t('Sans photo')) ?></span><?php endif; ?>
        <span class="t"><b title="<?= e($p['nom']) ?>"><?= e($p['nom']) ?></b><span><?= e(($p['gamme'] !== '' ? $p['gamme'] . ' · ' : '') . wsm_ai_prix_txt((int) $p['prix_cents'], 'fr')) ?></span></span></label>
    <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
  <?php endif; ?>
</section>
<section class="carte"><h2><?= e(t('Les promotions')) ?></h2>
  <?php if (!$promos): ?><p class="doux petit"><?= e(t('Aucune promotion en cours ou à venir.')) ?></p><?php else: ?>
  <ul class="afaire"><?php foreach ($promos as $p): ?>
    <li><div class="txt"><label class="coche"><input type="checkbox" name="promotions[]" value="<?= (int) $p['id'] ?>"<?= in_array($p['id'], $cat['reglages']['promotions'], true) ? ' checked' : '' ?><?= $dis ?>> <span><b><?= e($p['libelle']) ?></b>
      <small class="doux" style="display:block"><?= e(($p['type'] === 'bundle' ? t('Lot à %s au lieu de %s', wsm_ai_prix_txt($p['prix_cents'], 'fr'), wsm_ai_prix_txt($p['prix_avant_cents'], 'fr')) : t('Remise de %d %%', $p['pct']))
        . ($p['du'] || $p['au'] ? ' · ' . t('du %s au %s', $p['du'] ? tr_date($p['du'], $f) : '…', $p['au'] ? tr_date($p['au'], $f) : '…') : '')) ?></small></span></label></div></li>
  <?php endforeach; ?></ul><?php endif; ?>
</section>
<div class="selection"><span class="txt"><?= th('<b>%d</b> produits · %d catégories · <b>%d pages</b>', count($cat['reglages']['produits']), $nCat, $cat['taille']) ?></span>
  <span class="actions"><?= $precedent(1) ?><?= $imprime ? $suite(3, t('Continuer : la présentation')) : '<button class="btn primaire" type="submit">' . e(t('Continuer : la présentation')) . '</button>' ?></span></div>
</form>
<?php
elseif ($e === 3):
    $noms = array_keys($categories);
    $ici = is_string($_GET['cat'] ?? null) && isset($categories[$_GET['cat']]) ? $_GET['cat'] : ($noms[0] ?? null);
    $pos = $ici !== null ? array_search($ici, $noms, true) : false;
    $suivante = $pos !== false ? ($noms[$pos + 1] ?? '') : '';
    $r = $ici !== null ? ($cat['reglages']['categories'][$ici] ?? []) + ['layout' => 'grille', 'template' => 'A', 'header' => 'titre', 'script' => false, 'desc' => false, 'pleine' => null] : null;
    $ctl = array_values(array_filter(wsm_ai_catalogue_controles($pdo, $cat), fn($c) => in_array($c['titre'], [t('Produits sans place'), t('Pages vides'), t('Nombre de pages')], true)));
    $radios = function (string $nom, array $choix, string $actuel) use ($dis) {
        $h = '<span class="seg" role="radiogroup">';
        foreach ($choix as $k => $l) $h .= '<label><input type="radio" name="' . e($nom) . '" value="' . e($k) . '"' . ($actuel === (string) $k ? ' checked' : '') . $dis . '>' . e($l) . '</label>';
        return $h . '</span>';
    };
?>
<div class="colonnes"><div>
<?php if ($ici === null): ?>
  <section class="carte"><?= tr_vide(t('Aucun produit choisi'), t('Choisissez d\'abord les produits du catalogue.'), tr_url('catalogue', $retour(2)), t('Choisir les produits')) ?></section>
<?php else: ?>
<form method="post" class="carte"><?= tr_csrf_field() ?><input type="hidden" name="categorie" value="<?= e($ici) ?>"><input type="hidden" name="suivante" value="<?= e($suivante) ?>">
  <div class="entete-carte"><h2><?= e($ici) ?> <small class="doux petit" style="font-family:var(--t-font);font-weight:400"><?= e(t('catégorie %d sur %d', $pos + 1, count($noms)) . ' · ' . tn(count($categories[$ici]), '%d produit', '%d produits')) ?></small></h2>
    <?php if (count($noms) > 1): ?><span class="seg"><?php foreach ($noms as $c): ?><a href="<?= e(tr_url('catalogue', $retour(3, ['cat' => $c]))) ?>"<?= $c === $ici ? ' aria-current="true"' : '' ?>><?= e($c) ?></a><?php endforeach; ?></span><?php endif; ?></div>
  <span class="lab-c"><?= e(t('Comment présenter ses produits')) ?></span>
  <div class="choix-mep">
    <?php foreach (WSM_AI_CAT_MISES_CATEGORIE as $k): $cap = WSM_AI_CAT_MISES[$k]; ?>
      <label class="mep"><input type="radio" name="layout" value="<?= e($k) ?>"<?= $r['layout'] === $k ? ' checked' : '' ?><?= $dis ?>><?= tr_cat_plan($k) ?><b><?= e($mises[$k]) ?></b><small><?= e(tn($cap, '%d produit', '%d produits')) ?></small></label>
    <?php endforeach; ?>
  </div>
  <div class="lignes-opt">
    <div><span class="lab"><?= e(t('Pleine page')) ?></span><label class="coche"><input type="checkbox" name="avec_pleine" value="1"<?= $r['pleine'] ? ' checked' : '' ?><?= $dis ?>> <?= e(t('Un produit seul sur sa page, avec sa promotion')) ?></label>
      <select name="pleine" style="width:auto;max-width:100%" aria-label="<?= e(t('Le produit en pleine page')) ?>"<?= $dis ?>><?php foreach ($categories[$ici] as $p): ?><option value="<?= (int) $p['id'] ?>"<?= (int) $r['pleine'] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['nom']) ?></option><?php endforeach; ?></select></div>
    <div><span class="lab"><?= e(t('Gabarit')) ?></span><?= $radios('template', tr_cat_gabarits_noms(), $r['template']) ?></div>
    <div><span class="lab"><?= e(t('En-tête')) ?></span><?= $radios('header', tr_cat_entetes_noms(), $r['header']) ?></div>
    <div><span class="lab"><?= e(t('Catégorie')) ?></span><label class="coche"><input type="checkbox" name="script" value="1"<?= $r['script'] ? ' checked' : '' ?><?= $dis ?>> <?= e(t('En lettres manuscrites')) ?></label>
      <label class="coche"><input type="checkbox" name="desc" value="1"<?= $r['desc'] ? ' checked' : '' ?><?= $dis ?>> <?= e(t('Description sous les photos, 2 lignes')) ?></label></div>
  </div>
  <div class="actions" style="margin-top:16px"><?= $precedent(2) ?><button class="btn" type="submit" name="action" value="rester"<?= $dis ?>><?= e($suivante !== '' ? t('Enregistrer, puis « %s »', $suivante) : t('Enregistrer')) ?></button>
    <?= $imprime ? $suite(4, t('Continuer : les questions de Troop')) : '<button class="btn primaire" type="submit">' . e(t('Continuer : les questions de Troop')) . '</button>' ?></div>
</form>
<?php endif; ?>
<section class="carte"><div class="entete-carte"><h2><?= e(tn($cat['taille'], 'La page', 'Les %d pages')) ?></h2><span class="doux petit"><?= e($cat['taille_fixe'] ? t('%d pages (fixé)', $cat['taille']) : t('%d pages (calculé)', $cat['taille'])) ?></span></div>
  <ul class="plan">
  <?php foreach ($cat['pages_remplies'] as $pg):
      $marque = $pg['sorte'] === 'marque';
      $k = $marque ? $pg['slot'] : $pg['page']['layout'];
      $nb = count(array_filter($pg['items'], fn($x) => $x['type'] === 'produit')); ?>
    <li class="<?= $marque ? 'marque-l' : '' ?>"><span class="poignee" aria-hidden="true"></span><span class="no"><?= $pg['n'] ?></span><?= tr_cat_plan($k) ?>
      <?php if ($marque): ?><span class="sel-fixe"><?= tr_cat_cadenas() ?> <?= e(tr_cat_page_titre($pg)) ?></span><span class="cont"></span><span class="etat doux"><?= e(t('Marque')) ?></span>
      <?php else: ?><span class="sel-fixe"><a href="<?= e(tr_url('catalogue', ['id' => $id, 'page' => $pg['n']])) ?>"><?= e($mises[$k] ?? $k) ?></a></span>
        <span class="cont"><b><?= e(tr_cat_page_titre($pg)) ?></b><?= $nb ? ' · ' . e(tn($nb, '%d produit', '%d produits')) : '' ?></span>
        <span class="etat <?= $nb || in_array($k, [WSM_AI_CAT_LIBRE, 'presentation'], true) ? 'c-ok' : 'c-amb' ?>"><?= e($nb || in_array($k, [WSM_AI_CAT_LIBRE, 'presentation'], true) ? t('Prête') : t('Vide')) ?></span><?php endif; ?></li>
  <?php endforeach; ?>
  </ul>
  <?php if (!$imprime): ?>
  <div class="actions" style="margin-top:14px">
    <form method="post"><?= tr_csrf_field() ?><input type="hidden" name="action" value="repartir"><button class="btn" type="submit"><?= e(t('Répartir automatiquement')) ?></button></form>
    <form method="post" class="actions"><?= tr_csrf_field() ?><input type="hidden" name="action" value="taille">
      <select name="taille" style="width:auto" aria-label="<?= e(t('Fixer le nombre de pages')) ?>"><option value="0"><?= e(t('Nombre de pages calculé')) ?></option><?php foreach (WSM_AI_CAT_PAGES as $n): ?><option value="<?= $n ?>"<?= $cat['taille_fixe'] && $cat['taille'] === $n ? ' selected' : '' ?>><?= e(t('%d pages', $n)) ?></option><?php endforeach; ?></select>
      <button class="btn" type="submit"><?= e(t('Fixer le nombre de pages')) ?></button></form>
  </div>
  <?php endif; ?>
</section>
</div><aside>
  <section class="carte"><h2><?= e(t('Le contrôle')) ?></h2><?= tr_cat_controles_html($ctl) ?></section>
  <?php if (array_filter($cat['promotions'], fn($p) => $p['type'] === 'bundle')): ?>
  <section class="carte petit"><h2><?= e(t('Les lots')) ?></h2><p><?= e(t('Un lot occupe une case de la page de sa catégorie, devant ses produits.')) ?></p></section>
  <?php endif; ?>
</aside></div>
<?php
elseif ($e === 4):
    $questions = array_values(array_filter(wsm_ai_catalogue_controles($pdo, $cat), fn($c) => $c['niveau'] !== 'ok'));
?>
<div class="colonnes"><div>
<section class="carte"><h2><?= e(t('Les questions de Troop')) ?></h2><div class="fil-troop">
  <?= $troop('<p>' . e(t('Bientôt, je vous poserai ici mes questions, page par page : une page libre à remplir, un produit en pleine page, une promotion à mettre en avant.')) . '</p><p>'
      . e($questions ? t('Pour l\'instant, voici ce que je relève : vous le retrouverez à la validation.') : t('Je ne relève rien : passez à la validation.')) . '</p>') ?>
</div>
<?php if ($questions): ?><div style="margin-top:14px"><?= tr_cat_controles_html($questions) ?></div><?php endif; ?>
</section>
</div><aside>
  <section class="carte petit"><h2><?= e(t('Déjà décidé')) ?></h2><ul class="verif">
    <?php foreach ($cat['reglages']['categories'] as $c => $r): ?><li><?= e($c . ' : ' . ($mises[$r['layout']] ?? $r['layout'])) ?></li><?php endforeach; ?>
    <li><?= e($cat['taille_fixe'] ? t('%d pages (fixé)', $cat['taille']) : t('%d pages (calculé)', $cat['taille'])) ?></li></ul></section>
</aside></div>
<div class="actions"><?= $precedent(3) ?><?= $suite(5, t('Continuer : la validation')) ?></div>
<?php
elseif ($e === 5):
    $ctl = wsm_ai_catalogue_controles($pdo, $cat);
    $statuts = tr_cat_statuts_noms();
    $apercu = '';
    foreach ($cat['pages_remplies'] as $pg) {
        $apercu .= '<figure><a href="' . e(tr_url('catalogue', ['id' => $id, 'page' => $pg['n'], 'ver' => $ver])) . '">' . tr_cat_page($pg, $cat, $rendu) . '</a>' . ($pg['sorte'] === 'marque' ? $verrou() : '')
                 . '<figcaption><b>' . e($pg['n'] . '. ' . tr_cat_page_titre($pg)) . '</b><span class="doux">' . e($pg['sorte'] === 'marque' ? t('Marque') : '') . '</span></figcaption></figure>';
    }
?>
<div class="colonnes"><div>
<section class="carte"><div class="entete-carte"><h2><?= e(t('Ce qui s\'imprimera')) ?></h2><?= tr_cat_versions_seg($cat, $ver, $retour(5)) ?></div>
  <?= tr_cat_conteneur($rendu, $cat, 'apercu', $apercu) ?>
  <p class="doux petit" style="margin-top:12px"><?= e(t('Cliquez sur une page pour la modifier.')) ?></p></section>
</div><aside>
  <section class="carte"><h2><?= e(t('Les contrôles')) ?></h2><?= tr_cat_controles_html($ctl) ?>
    <p class="doux petit" style="margin-top:10px"><?= e(t('Une alerte n\'empêche pas d\'imprimer : elle se lit et se corrige.')) ?></p></section>
  <section class="carte petit"><h2><?= e(t('Résumé')) ?></h2><ul class="resume">
    <li><span><?= e(t('Support')) ?></span><b><?= e(t('Catalogue %s', $cat['format'])) ?></b></li>
    <li><span><?= e(t('Pages')) ?></span><b><?= e($cat['taille_fixe'] ? t('%d (fixé)', $cat['taille']) : t('%d (calculé)', $cat['taille'])) ?></b></li>
    <li><span><?= e(t('Produits')) ?></span><b><?= e(t('%d, %d catégories', count($cat['reglages']['produits']), count($categories))) ?></b></li>
    <li><span><?= e(t('Langues')) ?></span><b><?= e(strtoupper(implode(', ', $cat['langs']))) ?></b></li>
    <li><span><?= e(t('Charte')) ?></span><b><?= e($rendu['charte_cat_version'] > 0 ? t('version %d', $rendu['charte_cat_version']) : t('non publiée')) ?></b></li>
    <li><span><?= e(t('État')) ?></span><b><?= e($statuts[$cat['statut']] ?? '') ?></b></li></ul></section>
</aside></div>
<div class="actions"><?= $precedent(4) ?><?= $suite(6, t('Continuer : feuilleter, imprimer')) ?></div>
<?php
else: // 6
    $n = $cat['taille'];
    // Les doubles pages : la couverture seule, puis (2, 3), (4, 5)…, la dernière seule.
    $doubles = [[1]];
    for ($k = 2; $k < $n; $k += 2) $doubles[] = [$k, $k + 1];
    $doubles[] = [$n];
    $d = max(0, min(count($doubles) - 1, (int) ($_GET['d'] ?? 1)));
    $pagesD = array_map(fn($k) => tr_cat_page($cat['pages_remplies'][$k - 1], $cat, $rendu), $doubles[$d]);
    $vign = '';
    foreach ($cat['pages_remplies'] as $pg) {
        $di = $pg['n'] === 1 ? 0 : ($pg['n'] === $n ? count($doubles) - 1 : intdiv($pg['n'], 2));
        $vign .= '<a href="' . e(tr_url('catalogue', $retour(6, ['d' => $di, 'ver' => $ver]))) . '"' . (in_array($pg['n'], $doubles[$d], true) ? ' aria-current="page"' : '') . '>' . tr_cat_page($pg, $cat, $rendu) . '<small>' . $pg['n'] . '</small></a>';
    }
    $imprimer = fn(string $mode) => tr_url('catalogue-imprimer', ['id' => $id, 'mode' => $mode, 'ver' => $ver]);
    $statuts = tr_cat_statuts_noms();
?>
<div class="colonnes"><div>
<section class="carte"><div class="entete-carte"><h2><?= e(t('Feuilleter')) ?></h2><?= tr_cat_versions_seg($cat, $ver, $retour(6, ['d' => $d])) ?></div>
  <?= tr_cat_conteneur($rendu, $cat, 'double', count($pagesD) === 1 ? ($doubles[$d][0] === 1 ? '<span></span>' . $pagesD[0] : $pagesD[0] . '<span></span>') : implode('', $pagesD)) ?>
  <div class="feuil">
    <?php if ($d > 0): ?><a class="btn" href="<?= e(tr_url('catalogue', $retour(6, ['d' => $d - 1, 'ver' => $ver]))) ?>" aria-label="<?= e(t('Pages précédentes')) ?>">‹</a><?php endif; ?>
    <span class="doux petit"><?= e(count($doubles[$d]) === 2 ? t('Pages %d et %d sur %d', $doubles[$d][0], $doubles[$d][1], $n) : t('Page %d sur %d', $doubles[$d][0], $n)) ?></span>
    <?php if ($d < count($doubles) - 1): ?><a class="btn" href="<?= e(tr_url('catalogue', $retour(6, ['d' => $d + 1, 'ver' => $ver]))) ?>" aria-label="<?= e(t('Pages suivantes')) ?>">›</a><?php endif; ?>
  </div>
  <?= tr_cat_conteneur($rendu, $cat, 'vignettes', $vign) ?>
</section>
</div><aside>
<section class="carte"><h2><?= e(t('Imprimer')) ?></h2><div class="pile">
  <a class="btn primaire" href="<?= e($imprimer('imprimeur')) ?>" target="_blank" rel="noopener"><?= e(t('PDF imprimeur')) ?></a>
  <a class="btn" href="<?= e($imprimer('apercu')) ?>" target="_blank" rel="noopener"><?= e(t('Aperçu au format fini')) ?></a>
  <?php if ($cat['format'] === 'A5'): ?><a class="btn" href="<?= e($imprimer('livret')) ?>" target="_blank" rel="noopener"><?= e(t('Livret A4 plié')) ?></a>
  <?php else: ?><span class="btn" aria-disabled="true" style="opacity:.5"><?= e(t('Livret A4 plié')) ?></span><small class="doux"><?= e(t('Le livret plie deux pages A5 sur une feuille A4 : il se fait pour un catalogue A5.')) ?></small><?php endif; ?>
</div>
  <p class="doux petit" style="margin-top:10px"><?= e(t('Imprimeur : fond perdu 3 mm, traits de coupe. Le navigateur enregistre le PDF.')) ?></p></section>
<section class="carte petit"><h2><?= e(t('État')) ?></h2>
  <?php if ($valider): ?>
  <form method="post" class="seg"><?= tr_csrf_field() ?>
    <?php foreach ($statuts as $k => $l): ?><button type="submit" name="statut" value="<?= e($k) ?>"<?= $cat['statut'] === $k ? ' aria-current="true" disabled' : '' ?>><?= e($l) ?></button><?php endforeach; ?></form>
  <?php else: ?><p><b><?= e($statuts[$cat['statut']] ?? '') ?></b></p><?php endif; ?>
  <p class="doux" style="margin-top:8px"><?= e(t('« Imprimé » fige la version de la charte : ses pages de la marque ne bougent plus.')) ?></p></section>
</aside></div>
<?php endif;
tr_foot();
