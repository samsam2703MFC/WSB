<?php
// Les règles des devis : ?p=devis-regles. Les tarifs, les remises, la livraison et la TVA, le devis.
// Un administrateur les écrit (en pour cent et en euros, convertis en points de base et en centimes) ;
// un commercial les lit, sans formulaire. Au lot 1, pas de carte « Franchisés ».
defined('TROOPER') || exit;
require_once __DIR__ . '/../devis_atelier.php';
$f = $ctx['firma']; $m = $ctx['membre']; $fid = (int) $f['id'];
if (!wsm_ai_cat_peut($pdo, $f, $m) && !tr_admin($ctx)) tr_aller('devis');
$admin = tr_admin($ctx);
$regles = wsm_ai_devis_regles($pdo, $fid);
$produits = wsm_ai_produits($pdo, $fid);
$categories = [];
foreach ($produits as $p) if ($p['categorie'] !== '') $categories[$p['categorie']] = true;
foreach (array_keys($regles['tva_categories']) as $c) $categories[$c] = true;
$categories = array_keys($categories);
sort($categories, SORT_STRING | SORT_FLAG_CASE);

// ---- L'enregistrement --------------------------------------------------------
if (tr_post()) {
    if (!$admin) tr_aller('devis-regles', [], t('Action réservée aux administrateurs.'), 'err');
    $erreur = function (string $msg): never { tr_aller('devis-regles', [], $msg, 'err'); };
    $a = fn(string $k) => array_key_exists($k, $_POST) && is_string($_POST[$k]);
    $pct = function (string $k) use ($erreur): int {
        $v = wsm_ai_devis_entier(tr_champ($k) === '' ? '0' : tr_champ($k));
        if ($v === null || $v < 0 || $v > 50) $erreur(t('Une remise va de 0 à 50 %, en nombre entier.'));
        return $v;
    };
    $euros = function (string $k) use ($erreur): int {
        $v = wsm_ai_produits_prix(tr_champ($k));
        if ($v === null) $erreur(t('Un montant s\'écrit en euros, par exemple 100 ou 8,50.'));
        return $v;
    };
    $taux = function (string $v) use ($erreur): ?int {
        try { return wsm_ai_produits_tva($v); } catch (InvalidArgumentException) { $erreur(t('Un taux de TVA va de 0 à 100 %, par exemple 6 ou 5,5.')); }
    };
    $entier = function (string $k, int $min, int $max, string $msg) use ($erreur): int {
        $v = wsm_ai_devis_entier(tr_champ($k));
        if ($v === null || $v < $min || $v > $max) $erreur($msg);
        return $v;
    };
    $in = [];
    if ($a('fidelite_pct') || $a('fidelite_des_mois')) $in['fidelite'] = ['pct' => $a('fidelite_pct') ? $pct('fidelite_pct') : $regles['fidelite']['pct'],
        'des_mois' => $a('fidelite_des_mois') ? $entier('fidelite_des_mois', 1, 120, t('La fidélité commence entre le mois 1 et le mois 120.')) : $regles['fidelite']['des_mois']];
    if ($a('volume_pct') || $a('volume_seuil')) $in['volume'] = ['pct' => $a('volume_pct') ? $pct('volume_pct') : $regles['volume']['pct'],
        'seuil_cents' => $a('volume_seuil') ? $euros('volume_seuil') : $regles['volume']['seuil_cents']];
    if ($a('immediate_max_pct')) $in['immediate_max_pct'] = $pct('immediate_max_pct');
    if ($a('accord_membre_id')) $in['accord_membre_id'] = (int) tr_champ('accord_membre_id');
    if ($a('livraison_offerte_des') || $a('livraison_frais') || $a('livraison_tva')) $in['livraison'] = [
        'offerte_des_cents' => $a('livraison_offerte_des') ? $euros('livraison_offerte_des') : $regles['livraison']['offerte_des_cents'],
        'frais_cents' => $a('livraison_frais') ? $euros('livraison_frais') : $regles['livraison']['frais_cents'],
        'tva_bp' => $a('livraison_tva') ? $taux(tr_champ('livraison_tva')) : $regles['livraison']['tva_bp']];
    if ($a('tva_defaut')) $in['tva_defaut'] = $taux(tr_champ('tva_defaut'));
    if (is_array($_POST['tva_cat'] ?? null)) {
        $in['tva_categories'] = [];
        foreach ($_POST['tva_cat'] as $c => $v) {
            if (!is_string($v) || !in_array((string) $c, $categories, true)) continue;
            $bp = $taux($v);
            if ($bp !== null) $in['tva_categories'][(string) $c] = $bp;
        }
    }
    if ($a('prefixe')) {
        if (!preg_match('/^[A-Za-z0-9]{1,6}$/', trim(tr_champ('prefixe')))) $erreur(t('Le préfixe compte de 1 à 6 lettres ou chiffres.'));
        $in['prefixe'] = trim(tr_champ('prefixe'));
    }
    if ($a('validite_jours')) $in['validite_jours'] = $entier('validite_jours', 1, 365, t('La validité va de 1 à 365 jours.'));
    if ($a('paiement')) $in['paiement'] = tr_champ('paiement');
    if ($a('prix_fermes_mois')) $in['prix_fermes_mois'] = $entier('prix_fermes_mois', 0, 120, t('Les prix fermes vont de 0 à 120 mois.'));
    [$ok, $msg] = wsm_ai_devis_regles_ecrire($pdo, $f, $m, $in);
    tr_aller('devis-regles', [], $msg, $ok ? 'ok' : 'err');
}

// ---- L'écran -------------------------------------------------------------------
$taux = fn(?int $bp) => $bp === null ? '' : rtrim(rtrim(number_format($bp / 100, 2, ',', ''), '0'), ',');
$euros = fn(int $c) => $c % 100 === 0 ? (string) intdiv($c, 100) : number_format($c / 100, 2, ',', '');
// Un champ pour l'administrateur, sa valeur pour les autres.
$champ = fn(string $nom, string $val, string $lib, string $classe = 'court', string $plus = '') => $admin
    ? '<input type="text" name="' . e($nom) . '" value="' . e($val) . '" class="' . $classe . '" aria-label="' . e($lib) . '"' . $plus . '>'
    : e($val !== '' ? $val : '0');
$li = fn(string $k, string $html) => '<li><span>' . e($k) . '</span><b>' . $html . '</b></li>';
$fi = $regles['fidelite']; $vo = $regles['volume']; $lv = $regles['livraison'];
$membres = wsm_ai_membres($pdo, $fid);
$accord = wsm_ai_devis_accord_nom($pdo, $fid, $regles);
$pros = count(array_filter($produits, fn($p) => $p['prix_pro_cents'] !== null));
$pctTxt = fn(int $p) => e(tr_dv_taux($p * 100));

tr_head(t('Les règles de vos devis'), $ctx, 'mes-agents', ['css' => ['devis.css']]);
echo tr_cat_onglets($pdo, $ctx, 'devis');
?>
<p class="fil"><a href="<?= e(tr_url('devis')) ?>"><?= e(t('Devis')) ?></a> › <?= e(t('Les règles')) ?></p>
<h1><?= e(t('Les règles de vos devis')) ?></h1>
<p class="intro"><?= e(t('Vos devis se chiffrent seulement avec ces règles : vos tarifs, vos remises, votre livraison et votre TVA.')) ?></p>
<?php if (!$admin): ?><div class="bandeau"><?= e(t('Seul un administrateur modifie ces règles ; vous les lisez.')) ?></div><?php endif; ?>
<?php if ($admin): ?><form method="post" class="regles-f"><?= tr_csrf_field() ?><?php endif; ?>
<div class="colonnes"><div>
<section class="carte"><h2><?= e(t('Les tarifs')) ?></h2><ul class="resume">
  <?= $li(t('Public'), e(t('le prix de votre liste de produits'))) ?>
  <?= $li(t('Professionnel'), e(t('la colonne « prix_pro », %d produits sur %d', $pros, count($produits)))) ?>
  <?= $li(t('Par client'), e(t('le tarif se choisit sur la fiche du client'))) ?></ul>
  <p class="doux petit"><?= e(t('Un produit sans prix professionnel n\'est pas chiffré pour un client professionnel : le devis le signale.')) ?></p></section>
<section class="carte"><h2><?= e(t('Les remises')) ?></h2>
  <table class="regles-t"><thead><tr><th><?= e(t('Remise')) ?></th><th><?= e(t('Quand')) ?></th><th><?= e(t('Accord')) ?></th></tr></thead><tbody>
    <tr><td><?= e(t('Fidélité')) ?> <span class="nw"><?= $champ('fidelite_pct', (string) $fi['pct'], t('Fidélité, en %'), 'court', ' inputmode="numeric"') ?>&nbsp;%</span></td>
      <td><?= e(t('à partir du mois')) ?> <?= $champ('fidelite_des_mois', (string) $fi['des_mois'], t('Fidélité, à partir du mois'), 'court', ' inputmode="numeric"') ?> <?= e(t('d\'un contrat')) ?></td><td class="c-ok"><?= e(t('sans accord')) ?></td></tr>
    <tr><td><?= e(t('Volume')) ?> <span class="nw"><?= $champ('volume_pct', (string) $vo['pct'], t('Volume, en %'), 'court', ' inputmode="numeric"') ?>&nbsp;%</span></td>
      <td><?= e(t('à partir de')) ?> <span class="nw"><?= $champ('volume_seuil', $euros((int) $vo['seuil_cents']), t('Volume, seuil en euros'), 'moyen', ' inputmode="decimal"') ?>&nbsp;<?= e(t('€ HT par mois')) ?></span></td><td class="c-ok"><?= e(t('sans accord')) ?></td></tr>
    <tr><td><?= e(t('Immédiate, jusqu\'à')) ?> <span class="nw"><?= $champ('immediate_max_pct', (string) $regles['immediate_max_pct'], t('Remise immédiate, en %'), 'court', ' inputmode="numeric"') ?>&nbsp;%</span></td>
      <td><?= e(t('sur demande du client')) ?></td>
      <td class="c-amb"><?php if ($admin): ?><select name="accord_membre_id" aria-label="<?= e(t('Qui donne l\'accord')) ?>"><option value="0"><?= e(t('un administrateur')) ?></option>
        <?php foreach ($membres as $mb): if (!in_array($mb['role'], ['proprietaire', 'admin'], true)) continue; ?><option value="<?= (int) $mb['id'] ?>"<?= (int) $mb['id'] === (int) $regles['accord_membre_id'] ? ' selected' : '' ?>><?= e(trim((string) $mb['nom']) !== '' ? $mb['nom'] : $mb['email']) ?></option><?php endforeach; ?></select>
        <?php else: ?><?= e($accord !== '' ? $accord : t('un administrateur')) ?><?php endif; ?></td></tr>
    <tr><td><?= e(t('Au-delà')) ?></td><td><?= e(t('refusée par l\'atelier des devis')) ?></td><td class="doux"><?= e(t('jamais')) ?></td></tr></tbody></table></section>
<section class="carte"><h2><?= e(t('Livraison et TVA')) ?></h2><ul class="resume">
  <?= $li(t('Livraison offerte dès'), $champ('livraison_offerte_des', $euros((int) $lv['offerte_des_cents']), t('Livraison offerte dès, en euros'), 'moyen', ' inputmode="decimal"') . '&nbsp;' . e(t('€ HT'))) ?>
  <?= $li(t('Sinon, frais de'), $champ('livraison_frais', $euros((int) $lv['frais_cents']), t('Frais de livraison, en euros'), 'moyen', ' inputmode="decimal"') . '&nbsp;' . e(t('€ HT'))) ?>
  <?= $li(t('TVA de la livraison'), $admin || $lv['tva_bp'] !== null ? $champ('livraison_tva', $taux($lv['tva_bp']), t('TVA de la livraison, en %'), 'court', ' inputmode="decimal" placeholder="' . e(t('auto')) . '"') . '&nbsp;%' : e(t('celle des produits'))) ?>
  <?= $li(t('TVA par défaut'), $admin || $regles['tva_defaut'] !== null ? $champ('tva_defaut', $taux($regles['tva_defaut']), t('TVA par défaut, en %'), 'court', ' inputmode="decimal"') . '&nbsp;%' : e(t('aucune'))) ?>
</ul>
  <p class="doux petit"><?= e(t('La TVA de la livraison vide : celle des produits du devis. Un produit prend sa TVA de la liste, puis celle de sa catégorie, puis la TVA par défaut.')) ?></p>
  <h3 class="petit" style="margin:14px 0 6px"><?= e(t('La TVA par catégorie')) ?></h3>
  <?php if (!$categories): ?><p class="doux petit"><?= e(t('Aucune catégorie dans votre liste de produits.')) ?></p><?php else: ?>
  <ul class="resume"><?php foreach ($categories as $c): $bp = $regles['tva_categories'][$c] ?? null; ?>
    <?= $li($c, $admin ? $champ('tva_cat[' . $c . ']', $taux($bp), t('TVA de la catégorie %s, en %%', $c), 'court', ' inputmode="decimal"') . '&nbsp;%' : e($bp !== null ? tr_dv_taux($bp) : t('par défaut'))) ?>
  <?php endforeach; ?></ul><?php endif; ?></section>
</div><aside>
<section class="carte"><h2><?= e(t('Le devis')) ?></h2><ul class="resume">
  <?= $li(t('Préfixe'), $champ('prefixe', (string) $regles['prefixe'], t('Préfixe du numéro'), 'court', ' maxlength="6"')) ?>
  <?= $li(t('Numéro'), '<span class="mono">' . e($regles['prefixe'] . '-' . t('AAAA') . '-0000') . '</span>') ?>
  <?= $li(t('Validité, en jours'), $champ('validite_jours', (string) $regles['validite_jours'], t('Validité, en jours'), 'court', ' inputmode="numeric"')) ?>
  <?= $li(t('Paiement'), $admin ? $champ('paiement', (string) $regles['paiement'], t('Paiement'), 'long', ' maxlength="120" placeholder="' . e(t('30 jours fin de mois')) . '"')
        : e($regles['paiement'] !== '' ? $regles['paiement'] : t('30 jours fin de mois'))) ?>
  <?= $li(t('Prix fermes, en mois'), $champ('prix_fermes_mois', (string) $regles['prix_fermes_mois'], t('Prix fermes, en mois'), 'court', ' inputmode="numeric"')) ?>
</ul>
  <p class="doux petit"><?= th('Mentions lues sur la page <a href="%s">Entreprise</a> : raison sociale, adresse, numéro de TVA, IBAN.', tr_url('entreprise')) ?></p></section>
<?php if ($admin): ?><div class="pile"><button class="btn primaire" type="submit"><?= e(t('Enregistrer les règles')) ?></button></div><?php endif; ?>
</aside></div>
<?php if ($admin): ?></form><?php endif; ?>
<?php tr_foot();
