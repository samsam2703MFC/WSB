<?php
// Les produits de l'entreprise (Administration) : la liste importée d'un CSV, et les promotions.
defined('TROOPER') || exit;
tr_exiger($ctx, 'admin');
$f = $ctx['firma']; $fid = (int) $f['id'];

if (tr_post()) {
    if (tr_champ('action') === 'promotion') {
        $refs = array_filter(array_map('trim', explode(',', tr_champ('refs'))));
        $parRef = array_column(wsm_ai_produits($pdo, $fid), 'id', 'ref');
        $inconnues = array_values(array_diff($refs, array_keys($parRef)));
        if ($inconnues) tr_aller('produits', [], t('Références inconnues : %s.', implode(', ', $inconnues)), 'err');
        $prix = wsm_ai_produits_prix(tr_champ('prix'));
        [$ok, $msg] = wsm_ai_promotion_ecrire($pdo, $fid, ['type' => tr_champ('type'), 'libelle' => tr_champ('libelle'), 'pct' => (int) tr_champ('pct'),
            'prix_cents' => (int) $prix, 'produits' => array_map(fn($r) => $parRef[$r], $refs), 'du' => tr_champ('du'), 'au' => tr_champ('au')]);
        tr_aller('produits', [], $msg, $ok ? 'ok' : 'err');
    }
    $fic = $_FILES['csv'] ?? null;
    if (!is_array($fic) || ($fic['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $fic['tmp_name'])) tr_aller('produits', [], t('Choisissez un fichier CSV.'), 'err');
    if ((int) $fic['size'] > 2 * 1024 * 1024) tr_aller('produits', [], t('Le fichier dépasse 2 Mo.'), 'err');
    $r = wsm_ai_produits_importer_csv($pdo, $fid, (string) file_get_contents((string) $fic['tmp_name']), (string) ($ctx['email'] ?? ''));
    if ($r['erreurs']) {
        $_SESSION['tr_produits_erreurs'] = array_slice($r['erreurs'], 0, 50);
        tr_aller('produits', [], tn(count($r['erreurs']), 'Rien n\'est importé : %d ligne à corriger.', 'Rien n\'est importé : %d lignes à corriger.'), 'err');
    }
    tr_aller('produits', [], t('Import terminé : %d créés, %d mis à jour, %d retirés.', $r['crees'], $r['maj'], $r['retires'])
        . ($r['ignorees'] ? ' ' . t('Colonnes ignorées : %s.', implode(', ', $r['ignorees'])) : ''));
}

$erreurs = $_SESSION['tr_produits_erreurs'] ?? [];
unset($_SESSION['tr_produits_erreurs']);
$produits = wsm_ai_produits($pdo, $fid, false);
$promos = wsm_ai_promotions_toutes($pdo, $fid);
$noms = array_column($produits, 'nom', 'id');
tr_head(t('Produits'), $ctx, 'produits');
?>
<h1><?= e(t('Produits')) ?></h1>
<p class="intro"><?= e(t('La liste que l\'assistant commercial met dans vos catalogues : noms, catégories, prix, descriptions. Importez-la de votre caisse ou de votre webshop, en CSV.')) ?></p>
<div class="colonnes"><div>
<section class="carte"><div class="entete-carte"><h2><?= e(t('Votre liste')) ?></h2><span class="doux petit"><?= e(tn(count(array_filter($produits, fn($p) => $p['actif'])), '%d produit en vente', '%d produits en vente')) ?></span></div>
  <?php if (!$produits): ?><p class="doux"><?= e(t('Aucun produit pour l\'instant : importez votre premier fichier.')) ?></p>
  <?php else: ?><table class="rwd"><thead><tr><th><?= e(t('Réf.')) ?></th><th><?= e(t('Nom')) ?></th><th><?= e(t('Catégorie')) ?></th><th><?= e(t('Gamme')) ?></th><th class="num"><?= e(t('Prix')) ?></th><th class="num"><?= e(t('Prix pro')) ?></th><th class="num"><?= e(t('TVA')) ?></th><th><?= e(t('État')) ?></th></tr></thead><tbody>
    <?php foreach ($produits as $p): ?><tr><td data-l="<?= e(t('Réf.')) ?>"><?= e($p['ref']) ?></td><td data-l="<?= e(t('Nom')) ?>"><?= e($p['nom']) ?></td><td data-l="<?= e(t('Catégorie')) ?>"><?= e($p['categorie']) ?></td><td data-l="<?= e(t('Gamme')) ?>"><?= e($p['gamme']) ?></td>
      <td class="num" data-l="<?= e(t('Prix')) ?>" style="white-space:nowrap"><?= e(wsm_ai_prix_txt((int) $p['prix_cents'], 'fr')) ?></td><td class="num" data-l="<?= e(t('Prix pro')) ?>" style="white-space:nowrap"><?= $p['prix_pro_cents'] === null ? '·' : e(wsm_ai_prix_txt((int) $p['prix_pro_cents'], 'fr')) ?></td><td class="num" data-l="<?= e(t('TVA')) ?>" style="white-space:nowrap"><?= $p['tva_bp'] === null ? '·' : e(rtrim(rtrim(number_format($p['tva_bp'] / 100, 2, ',', ''), '0'), ',') . ' %') ?></td><td data-l="<?= e(t('État')) ?>"><?= $p['actif'] ? tr_tag(t('En vente'), 'ok') : tr_tag(t('Retiré de la vente')) ?></td></tr><?php endforeach; ?>
  </tbody></table><?php endif; ?>
</section>
<section class="carte"><h2><?= e(t('Les promotions')) ?></h2>
  <?php if ($promos): ?><ul class="afaire" style="margin-bottom:16px"><?php foreach ($promos as $p): ?>
    <li><div class="txt"><b><?= e($p['libelle']) ?></b><small><?= e(($p['type'] === 'bundle' ? t('Lot à %s', wsm_ai_prix_txt($p['prix_cents'], 'fr')) : t('Remise de %d %%', $p['pct']))
      . ' · ' . implode(', ', array_map(fn($id) => $noms[$id] ?? '#' . $id, $p['produits'])) . ($p['du'] || $p['au'] ? ' · ' . t('du %s au %s', $p['du'] ? tr_date($p['du'], $f) : '…', $p['au'] ? tr_date($p['au'], $f) : '…') : '')) ?></small></div></li><?php endforeach; ?></ul><?php endif; ?>
  <form method="post" class="pile"><?= tr_csrf_field() ?><input type="hidden" name="action" value="promotion">
    <div class="champs-cat">
      <label><?= e(t('Libellé')) ?> <input type="text" name="libelle" maxlength="200" required></label>
      <label><?= e(t('Type')) ?> <select name="type"><option value="remise"><?= e(t('Remise en %')) ?></option><option value="bundle"><?= e(t('Lot à prix fixe')) ?></option></select></label>
      <label><?= e(t('Remise (%)')) ?> <input type="number" name="pct" min="1" max="90"></label>
      <label><?= e(t('Prix du lot')) ?> <input type="text" name="prix" inputmode="decimal" placeholder="12,50"></label>
    </div>
    <div class="champs-cat trois">
      <label><?= e(t('Références des produits')) ?> <input type="text" name="refs" required placeholder="B1, B2"></label>
      <label><?= e(t('Du')) ?> <input type="date" name="du"></label>
      <label><?= e(t('Au')) ?> <input type="date" name="au"></label>
    </div>
    <div><button class="btn sombre" type="submit"><?= e(t('Ajouter la promotion')) ?></button></div>
  </form>
</section>
</div><aside>
<section class="carte"><h2><?= e(t('Importer un fichier')) ?></h2>
  <form method="post" enctype="multipart/form-data" class="pile"><?= tr_csrf_field() ?>
    <?= tr_champ_fichier('csv', '.csv,text/csv', true) ?>
    <div><button class="btn primaire" type="submit"><?= e(t('Importer')) ?></button></div></form>
  <p class="doux petit" style="margin-top:10px"><?= e(t('Le fichier remplace la liste : un produit absent passe « Retiré » (il reste dans les catalogues imprimés). Si une ligne est fausse, rien n\'est importé.')) ?></p>
  <?php if ($erreurs): ?><ul class="checks" style="margin-top:10px"><?php foreach ($erreurs as $x): ?><li class="k-alerte"><b><?= e(t('Ligne %d', (int) $x['ligne'])) ?></b><span><?= e($x['message']) ?></span></li><?php endforeach; ?></ul><?php endif; ?></section>
<section class="carte petit"><h2><?= e(t('Les colonnes')) ?></h2>
  <p><?= e(t('Séparateur point-virgule ou virgule, une ligne d\'en-tête :')) ?></p>
  <p><code>ref ; nom ; categorie ; gamme ; prix ; unite ; description_fr ; description_nl ; photo ; dispo_du ; dispo_au ; prix_pro ; tva</code></p>
  <p class="doux"><?= e(t('ref et nom sont obligatoires. Prix et prix_pro en euros (1,20) ; prix_pro vide : le produit n\'est pas chiffré au tarif professionnel. tva en % (6, 5,5, 21). Photo : le numéro d\'un média de la Médiathèque. Dates JJ/MM/AAAA.')) ?></p></section>
</aside></div>
<?php tr_foot();
