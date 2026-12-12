<?php
// L'atelier d'un devis : ?p=devis-atelier&id=N&e=1..4 (sans id : un nouveau devis, étape 1).
// Chaque étape est un formulaire qui enregistre (wsm_ai_devis_maj) puis mène à l'étape suivante ;
// un refus revient sur l'étape avec son message. Au lot 1, pas de Troop : ni e-mail lu, ni questions, ni e-mail d'envoi.
defined('TROOPER') || exit;
require_once __DIR__ . '/../devis_atelier.php';
$f = $ctx['firma']; $m = $ctx['membre']; $fid = (int) $f['id'];
$id = is_string($_GET['id'] ?? null) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;
$devis = $id > 0 ? wsm_ai_devis_un($pdo, $fid, $id) : null;
if ((isset($_GET['id']) && $id === 0) || ($id > 0 && !$devis)) tr_dv_introuvable();
if (!wsm_ai_cat_peut($pdo, $f, $m)) tr_aller('devis');
$e = max(1, min(4, (int) ($_GET['e'] ?? 1)));
if (!$devis && $e !== 1) tr_aller('devis-atelier', ['e' => 1]);
$fige = $devis && in_array($devis['statut'], ['envoye', 'accepte', 'refuse'], true);
$valider = wsm_ai_cat_peut($pdo, $f, $m, 'valider');
$retour = fn(int $etape, array $plus = []) => array_merge(['id' => $id, 'e' => $etape], $plus);

// ---- Les enregistrements ---------------------------------------------------
if (tr_post()) {
    $q = $devis ? $retour($e) : ['e' => 1];
    $champ = fn(string $k) => tr_champ($k);
    if ($e === 1) {
        $cid = (int) $champ('client_id');
        $mag = (int) $champ('magasin_id');
        if ($mag > 0 && wsm_ai_magasin($pdo, $f, $mag) === null) tr_aller('devis-atelier', $q, t('Magasin introuvable.'), 'err');
        $langue = in_array($champ('langue'), ['fr', 'nl'], true) ? $champ('langue') : 'fr';
        if ($cid === 0 && (trim($champ('societe')) !== '' || trim($champ('contact')) !== '')) {
            $fiche = ['langue' => $langue, 'magasin_id' => $mag];
            foreach (['societe', 'contact', 'email', 'telephone', 'adresse', 'code_postal', 'ville', 'numero_tva', 'tarif'] as $k) $fiche[$k] = $champ($k);
            [$ok, $msg, $cid] = wsm_ai_client_ecrire($pdo, $f, $m, $fiche);
            if (!$ok) tr_aller('devis-atelier', $q, $msg, 'err');
        }
        if (!$devis) {
            [$ok, $msg, $nouveau] = wsm_ai_devis_creer($pdo, $f, $m, ['client_id' => $cid, 'demande' => $champ('demande'), 'langue' => $langue]);
            if (!$ok) tr_aller('devis-atelier', $q, $msg, 'err');
            [$ok, $msg] = wsm_ai_devis_maj($pdo, $f, $m, $nouveau, ['magasin_id' => $mag]);
            tr_aller('devis-atelier', ['id' => $nouveau, 'e' => $ok ? 2 : 1], $ok ? t('Devis créé.') : $msg, $ok ? 'ok' : 'err');
        }
        [$ok, $msg] = wsm_ai_devis_maj($pdo, $f, $m, $id, ['client_id' => $cid, 'demande' => $champ('demande'), 'langue' => $langue, 'magasin_id' => $mag]);
        tr_aller('devis-atelier', $ok ? $retour(2) : $q, $ok ? '' : $msg, 'err');
    }
    if ($e === 2) {
        $qte = fn(string $k) => trim($champ($k)) === '' ? 1 : $champ($k);
        if (isset($_POST['ajouter_produit'])) {
            [$ok, $msg] = wsm_ai_devis_maj($pdo, $f, $m, $id, ['ajouter' => ['produit_id' => (int) $champ('ajouter_produit'), 'qte' => $qte('qte'), 'option' => $champ('option') === '1']]);
            tr_aller('devis-atelier', $q, $ok ? t('Ligne ajoutée.') : $msg, $ok ? 'ok' : 'err');
        }
        if (isset($_POST['libre_libelle'])) {
            $prix = trim($champ('libre_prix')) === '' ? null : wsm_ai_produits_prix($champ('libre_prix'));
            if ($prix === null) tr_aller('devis-atelier', $q, t('Indiquez le prix de la ligne en euros, par exemple 12,50.'), 'err');
            try { $tva = wsm_ai_produits_tva($champ('libre_tva')); } catch (InvalidArgumentException) { $tva = -1; }
            if ($tva === null || $tva < 0) tr_aller('devis-atelier', $q, t('Indiquez le taux de TVA de la ligne, par exemple 6 ou 21.'), 'err');
            [$ok, $msg] = wsm_ai_devis_maj($pdo, $f, $m, $id, ['ajouter' => ['libelle' => $champ('libre_libelle'), 'qte' => $qte('libre_qte'), 'prix_cents' => $prix, 'tva_bp' => $tva, 'option' => $champ('libre_option') === '1']]);
            tr_aller('devis-atelier', $q, $ok ? t('Ligne ajoutée.') : $msg, $ok ? 'ok' : 'err');
        }
        // Les lignes (quantité, option), la récurrence, la livraison, la remise ; et, s'il est demandé, le retrait d'une ligne.
        $chg = ['livraison' => $champ('livraison') === '1'];
        foreach (['recurrence', 'livraisons_mois', 'remise_pct'] as $k) if (isset($_POST[$k])) $chg[$k] = trim($champ($k)) === '' && $k === 'remise_pct' ? 0 : $champ($k);
        $lignes = [];
        foreach ((array) ($_POST['lignes'] ?? []) as $i => $l) {
            if (!is_array($l) || !is_string($l['qte'] ?? null)) continue;
            $lignes[$i] = ['qte' => $l['qte'], 'option' => ($l['option'] ?? '') === '1'];
        }
        if ($lignes) $chg['lignes'] = $lignes;
        $retirer = $champ('retirer');
        if ($retirer !== '') $chg['retirer'] = $retirer;
        [$ok, $msg] = wsm_ai_devis_maj($pdo, $f, $m, $id, $chg);
        if (!$ok) tr_aller('devis-atelier', $q, $msg, 'err');
        if ($retirer !== '') tr_aller('devis-atelier', $q, t('Ligne retirée.'));
        if ($champ('action') === 'rester') tr_aller('devis-atelier', $q, t('Devis enregistré.'));
        tr_aller('devis-atelier', $retour(3));
    }
    if ($e === 3) {
        $cond = [];
        foreach (['validite', 'paiement', 'debut', 'livraison_txt', 'prix_fermes', 'modification'] as $k) if (isset($_POST[$k])) $cond[$k] = $champ($k);
        $v = $cond['validite'] ?? '';
        if ($v !== '' && (wsm_ai_devis_entier($v) === null || (int) $v < 1 || (int) $v > 365)) tr_aller('devis-atelier', $q, t('La validité va de 1 à 365 jours.'), 'err');
        $pf = $cond['prix_fermes'] ?? '';
        if ($pf !== '' && (wsm_ai_devis_entier($pf) === null || (int) $pf < 0 || (int) $pf > 120)) tr_aller('devis-atelier', $q, t('Les prix fermes vont de 0 à 120 mois.'), 'err');
        [$ok, $msg] = wsm_ai_devis_maj($pdo, $f, $m, $id, ['titre' => $champ('titre'), 'intro' => $champ('intro'), 'conditions' => $cond]);
        tr_aller('devis-atelier', $ok ? $retour(4) : $q, $ok ? '' : $msg, 'err');
    }
    if ($e === 4) {
        [$ok, $msg] = wsm_ai_devis_statut($pdo, $f, $m, $id, $champ('statut'));
        tr_aller('devis-atelier', $q, $msg, $ok ? 'ok' : 'err');
    }
    tr_aller('devis-atelier', $q);
}

// ---- Ce que les écrans partagent ---------------------------------------------
$rendu = $devis ? tr_dv_contexte($pdo, $f, $devis, fn(int $mid) => tr_url('media', ['id' => $mid])) : null;
$tete = $rendu && $e === 4 ? tr_html(tr_dv_polices_liens($rendu['charte'], '')) : null;
tr_head(($devis ? $devis['numero'] : t('Nouveau devis')) . ' · ' . t('Étape %d sur 4', $e), $ctx, 'mes-agents', ['css' => ['devis.css']] + ($tete ? ['tete' => $tete] : []));
echo tr_cat_onglets($pdo, $ctx, 'devis') . tr_dv_etapes($e, $devis);
if ($fige) echo '<div class="bandeau">' . e(t('Ce devis est envoyé : il ne se modifie plus.')) . '</div>';
$dis = $fige ? ' disabled' : '';
$suite = fn(int $n, string $libelle) => '<a class="btn primaire" href="' . e(tr_url('devis-atelier', $retour($n))) . '">' . e($libelle) . '</a>';
$precedent = fn(int $n) => '<a class="btn" href="' . e(tr_url('devis-atelier', $retour($n))) . '">' . e(t('Retour')) . '</a>';
$continuer = fn(int $n, string $libelle, string $form = '') => $fige ? $suite($n, $libelle) : '<button class="btn primaire" type="submit"' . ($form !== '' ? ' form="' . e($form) . '"' : '') . '>' . e($libelle) . '</button>';
$regles = wsm_ai_devis_regles($pdo, $fid);
$li = fn(string $k, string $v, string $cl = '') => '<li><span>' . e($k) . '</span><b' . ($cl !== '' ? ' class="' . $cl . '"' : '') . '>' . e($v) . '</b></li>';

if ($e === 1):
    $clients = wsm_ai_clients($pdo, $fid);
    $magasins = wsm_ai_magasins($pdo, $f);
    $c = $devis['client'] ?? [];
    $cidActuel = (int) ($devis['client_id'] ?? 0);
    $langue = (string) ($devis['langue'] ?? (in_array((string) ($f['langue'] ?? ''), ['fr', 'nl'], true) ? $f['langue'] : 'fr'));
    // Le nombre de jours du devis lui-même (étape 3) ; ceux des règles seulement pour un nouveau devis.
    $jours = $devis ? (wsm_ai_devis_entier($devis['conditions']['validite'] ?? null) ?? (int) $regles['validite_jours']) : (int) $regles['validite_jours'];
    $validite = $devis ? $devis['valide_jusqu'] : date('Y-m-d', strtotime('+' . $jours . ' days'));
    $magNom = '';
    foreach ($magasins as $mg) if ((int) $mg['id'] === (int) ($devis['magasin_id'] ?? 0)) $magNom = (string) $mg['nom'];
?>
<form method="post" action="<?= e(tr_url('devis-atelier', $devis ? $retour(1) : ['e' => 1])) ?>"><?= tr_csrf_field() ?>
<div class="colonnes"><div>
<section class="carte"><h2><?= e(t('Le client')) ?></h2>
  <div class="pile">
    <label><?= e(t('Client')) ?> <select name="client_id" id="dv-client"<?= $dis ?>>
      <option value="0"<?= $cidActuel === 0 ? ' selected' : '' ?>><?= e(t('Nouveau client')) ?></option>
      <?php foreach ($clients as $cl): $n = $cl['societe'] !== '' ? $cl['societe'] : $cl['contact']; ?>
        <option value="<?= (int) $cl['id'] ?>"<?= $cidActuel === (int) $cl['id'] ? ' selected' : '' ?>><?= e($n . ($cl['societe'] !== '' && $cl['contact'] !== '' ? ' · ' . $cl['contact'] : '')) ?></option>
      <?php endforeach; ?></select></label>
    <fieldset id="dv-nouveau" class="dv-nouveau"<?= $cidActuel > 0 ? ' hidden' : '' ?>><legend><?= e(t('Nouveau client')) ?></legend>
      <div class="champs-cat deux">
        <label><?= e(t('Société')) ?> <input type="text" name="societe" maxlength="160"<?= $dis ?>></label>
        <label><?= e(t('Contact')) ?> <input type="text" name="contact" maxlength="160"<?= $dis ?>></label>
        <label><?= e(t('E-mail')) ?> <input type="email" name="email" maxlength="200"<?= $dis ?>></label>
        <label><?= e(t('Téléphone')) ?> <input type="text" inputmode="tel" name="telephone" maxlength="40"<?= $dis ?>></label>
        <label><?= e(t('Adresse')) ?> <input type="text" name="adresse" maxlength="255"<?= $dis ?>></label>
        <label><?= e(t('Code postal et ville')) ?> <span class="dv-cp"><input type="text" name="code_postal" maxlength="20" aria-label="<?= e(t('Code postal')) ?>"<?= $dis ?>><input type="text" name="ville" maxlength="120" aria-label="<?= e(t('Ville')) ?>"<?= $dis ?>></span></label>
        <label><?= e(t('Numéro de TVA')) ?> <input type="text" name="numero_tva" maxlength="40"<?= $dis ?>></label>
        <label><?= e(t('Tarif')) ?> <select name="tarif"<?= $dis ?>><option value="pro"><?= e(t('Professionnel')) ?></option><option value="public"><?= e(t('Public')) ?></option></select></label>
      </div>
      <p class="doux petit"><?= e(t('Le client est enregistré avec le devis ; un client existant se choisit dans la liste.')) ?></p>
    </fieldset>
  </div></section>
<section class="carte"><h2><?= e(t('La demande')) ?></h2>
  <label><span class="doux petit"><?= e(t('Ce que le client demande, en quelques lignes : gardé avec le devis, il ne s\'imprime pas.')) ?></span>
    <textarea name="demande" rows="5" maxlength="5000"<?= $dis ?>><?= e((string) ($devis['demande'] ?? '')) ?></textarea></label></section>
</div><aside>
<?php if ($devis && $c): ?>
<section class="carte"><h2><?= e(t('Le client')) ?></h2><ul class="resume">
  <?= ($c['societe'] ?? '') !== '' ? $li(t('Société'), (string) $c['societe']) : '' ?>
  <?= ($c['contact'] ?? '') !== '' ? $li(t('Contact'), (string) $c['contact']) : '' ?>
  <?php $adr = implode(', ', array_filter([trim((string) ($c['adresse'] ?? '')), trim(trim((string) ($c['code_postal'] ?? '')) . ' ' . trim((string) ($c['ville'] ?? '')))])); ?>
  <?= $li(t('Adresse'), $adr !== '' ? $adr : t('à compléter'), $adr !== '' ? '' : 'c-amb') ?>
  <?= ($c['numero_tva'] ?? '') !== '' ? $li(t('TVA'), (string) $c['numero_tva']) : '' ?>
  <?= $li(t('Tarif'), ($c['tarif'] ?? '') === 'pro' ? t('Professionnel') : t('Public')) ?>
</ul></section>
<?php endif; ?>
<section class="carte"><h2><?= e(t('Le devis')) ?></h2><ul class="resume">
  <?= $li(t('Numéro'), $devis ? $devis['numero'] : t('donné à l\'enregistrement'), $devis ? 'mono' : 'doux') ?>
  <?= $li(t('Validité'), $validite !== '' ? t('%s, au %s', tn($jours, '%d jour', '%d jours'), tr_date($validite, $f)) : '') ?>
</ul>
  <div class="lignes-opt" style="margin-top:0">
    <div><span class="lab"><?= e(t('Livré par')) ?></span><select name="magasin_id" style="width:auto;max-width:100%"<?= $dis ?>><option value="0"><?= e(t('Aucun magasin')) ?></option>
      <?php foreach ($magasins as $mg): ?><option value="<?= (int) $mg['id'] ?>"<?= (int) $mg['id'] === (int) ($devis['magasin_id'] ?? 0) ? ' selected' : '' ?>><?= e((string) $mg['nom']) ?></option><?php endforeach; ?></select></div>
    <div><span class="lab"><?= e(t('Langue')) ?></span><span class="seg" role="radiogroup" aria-label="<?= e(t('Langue du devis')) ?>">
      <?php foreach (['fr' => 'FR', 'nl' => 'NL'] as $k => $l): ?><label><input type="radio" name="langue" value="<?= $k ?>"<?= $langue === $k ? ' checked' : '' ?><?= $dis ?>><?= $l ?></label><?php endforeach; ?></span></div>
  </div>
  <?php if (!$magasins): ?><p class="doux petit" style="margin-top:10px"><?= e(t('Aucun magasin : le devis porte l\'adresse de l\'entreprise.')) ?></p><?php endif; ?></section>
</aside></div>
<div class="actions"><a class="btn" href="<?= e(tr_url('devis')) ?>"><?= e(t('Annuler')) ?></a><?= $devis ? $continuer(2, t('Continuer : les lignes et les prix')) : '<button class="btn primaire" type="submit">' . e(t('Continuer : les lignes et les prix')) . '</button>' ?></div>
</form>
<script>
(function () {   // « Nouveau client » : ses champs, seulement quand il est choisi
  var s = document.getElementById('dv-client'), b = document.getElementById('dv-nouveau');
  if (!s || !b) return;
  var maj = function () { b.hidden = s.value !== '0'; };
  s.addEventListener('change', maj); maj();
})();
</script>
<?php
elseif ($e === 2):
    $calc = $devis['calc'];
    $tarif = (string) ($devis['client']['tarif'] ?? 'public');
    $index = wsm_ai_devis_produits_index($pdo, $fid);
    $actifs = array_filter($index, fn($p) => (int) $p['actif'] === 1);
    $parCat = [];
    foreach ($actifs as $p) $parCat[$p['categorie'] !== '' ? $p['categorie'] : t('Sans catégorie')][] = $p;
    $rec = $devis['recurrence'] === 'livraison';
    $camion = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="17" r="1.8"/><circle cx="17" cy="17" r="1.8"/></svg>';
    $feuille = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h9l4 4v14H6z"/><path d="M15 3v4h4M9 12h7M9 16h5"/></svg>';
    $pl = $calc['plafonds'];
    $rq = $devis['regles'];   // les règles gardées par le devis : celles de son calcul
    $accord = wsm_ai_devis_accord_nom($pdo, $fid, $rq);
?>
<div class="colonnes"><div>
<section class="carte">
  <form method="post" id="dv-lignes"><?= tr_csrf_field() ?>
  <div class="entete-carte"><h2><?= e(t('Les lignes')) ?> <small class="doux petit"><?= e($rec ? t('par livraison') : t('une fois')) ?></small></h2>
    <span class="seg" role="radiogroup" aria-label="<?= e(t('Récurrence')) ?>">
      <label><input type="radio" name="recurrence" value="une_fois"<?= !$rec ? ' checked' : '' ?><?= $dis ?>><?= e(t('Une fois')) ?></label>
      <label><input type="radio" name="recurrence" value="livraison"<?= $rec ? ' checked' : '' ?><?= $dis ?>><?= e(t('À chaque livraison')) ?></label></span></div>
  <?php if (!$calc['lignes'] && $calc['livraison'] === null): ?>
    <p class="doux"><?= e(t('Aucune ligne pour l\'instant : ajoutez un produit de votre liste ou une ligne libre.')) ?></p>
  <?php else: ?>
  <div class="ldv-t" aria-hidden="true"><span></span><span><?= e(t('Produit')) ?></span><span><?= e(t('Qté')) ?></span><span><?= e(t('Prix HT')) ?></span><span><?= e(t('TVA')) ?></span><span><?= e(t('Total HT')) ?></span></div>
  <ul class="ldv">
  <?php foreach ($calc['lignes'] as $i => $l):
      $produit = ($l['type'] ?? '') === 'produit';
      $p = $produit ? ($index[(int) ($l['produit_id'] ?? 0)] ?? null) : null;
      $non = $l['total_cents'] === null;
      $opt = !empty($l['option']);
      if ($produit) {
          $sous = $p === null || (int) $p['actif'] !== 1 ? t('Retiré de votre liste de produits')
                : ($tarif === 'pro' ? t('Tarif professionnel · public %s', tr_dv_montant((int) $p['prix_cents'])) : t('Tarif public'));
      } else $sous = t('Ligne libre');
      if ($opt) $sous .= ' · ' . t('non compté dans le total'); ?>
    <li class="<?= $opt ? 'opt' : '' ?>"><span class="ph"><?= $p && (int) $p['media_id'] > 0 ? '<img src="' . e(tr_url('media', ['id' => (int) $p['media_id']])) . '" alt="" loading="lazy">' : $feuille ?></span>
      <span class="nom"><b><?= e((string) $l['libelle']) ?><?= $opt ? ', ' . e(t('en option')) : '' ?></b><small><?= e($sous) ?></small>
        <span class="ldv-act"><label class="coche"><input type="checkbox" name="lignes[<?= $i ?>][option]" value="1"<?= $opt ? ' checked' : '' ?><?= $dis ?>> <?= e(t('En option')) ?></label>
          <?php if (!$fige): ?><button class="lien" type="submit" name="retirer" value="<?= $i ?>"><?= e(t('Retirer')) ?></button><?php endif; ?></span></span>
      <span class="qte"><input type="number" name="lignes[<?= $i ?>][qte]" value="<?= (int) $l['qte'] ?>" min="1" max="<?= WSM_AI_DEVIS_QTE_MAX ?>" aria-label="<?= e(t('Quantité')) ?>"<?= $dis ?>></span>
      <span class="prix<?= $non ? ' c-err' : '' ?>"><?= e($non ? t('à chiffrer') : tr_dv_montant((int) $l['prix_cents'])) ?></span>
      <span class="tva"><?= isset($l['tva_bp']) ? e(tr_dv_taux((int) $l['tva_bp'])) : '<span class="c-err">' . e(t('manquante')) . '</span>' ?></span>
      <span class="tot"><?= e($non ? t('à chiffrer') : tr_dv_montant((int) $l['total_cents'])) ?></span></li>
  <?php endforeach; ?>
  <?php if ($calc['livraison'] !== null): $lv = $calc['livraison']; ?>
    <li class="livr"><span class="ph"><?= $camion ?></span>
      <span class="nom"><b><?= e(t('Livraison')) ?></b><small><?= e(t('Offerte dès %s HT', tr_dv_montant((int) $rq['livraison']['offerte_des_cents']))) ?></small></span>
      <span class="qte">1</span><span class="prix"><?= e($lv['offerte'] ? t('offerte') : tr_dv_montant((int) $lv['frais_cents'])) ?></span>
      <span class="tva"><?= e(tr_dv_taux((int) $lv['tva_bp'])) ?></span><span class="tot"><?= e(tr_dv_montant((int) $lv['frais_cents'])) ?></span></li>
  <?php endif; ?>
  </ul>
  <?php endif; ?>
  </form>
  <?php if (!$fige): ?>
  <form method="post" class="repondre"><?= tr_csrf_field() ?>
    <select name="ajouter_produit" aria-label="<?= e(t('Ajouter un produit de votre liste')) ?>" required><option value=""><?= e(t('Ajouter un produit de votre liste')) ?></option>
      <?php foreach ($parCat as $cat => $ps): ?><optgroup label="<?= e($cat) ?>">
        <?php foreach ($ps as $p): $px = wsm_ai_devis_prix_tarif($p, $tarif); ?><option value="<?= (int) $p['id'] ?>"><?= e($p['nom'] . ' · ' . ($px === null ? t('sans prix à ce tarif') : tr_dv_montant($px))) ?></option><?php endforeach; ?>
      </optgroup><?php endforeach; ?></select>
    <input type="number" name="qte" value="1" min="1" max="<?= WSM_AI_DEVIS_QTE_MAX ?>" class="dv-q" aria-label="<?= e(t('Quantité')) ?>">
    <button class="btn" type="submit"><?= e(t('Ajouter')) ?></button></form>
  <details class="dv-libre"><summary><?= e(t('Ajouter une ligne libre')) ?></summary>
    <form method="post"><?= tr_csrf_field() ?><div class="champs-cat dv-libre-ch">
      <label><?= e(t('Libellé')) ?> <input type="text" name="libre_libelle" maxlength="200" required></label>
      <label><?= e(t('Quantité')) ?> <input type="number" name="libre_qte" value="1" min="1" max="<?= WSM_AI_DEVIS_QTE_MAX ?>"></label>
      <label><?= e(t('Prix HT, en euros')) ?> <input type="text" name="libre_prix" inputmode="decimal" placeholder="12,50" required></label>
      <label><?= e(t('TVA, en %')) ?> <input type="text" name="libre_tva" inputmode="decimal" value="<?= $regles['tva_defaut'] !== null ? e(rtrim(rtrim(number_format($regles['tva_defaut'] / 100, 2, ',', ''), '0'), ',')) : '' ?>" required></label>
    </div>
    <div class="actions" style="margin-top:10px"><label class="coche"><input type="checkbox" name="libre_option" value="1"> <?= e(t('En option')) ?></label><button class="btn" type="submit"><?= e(t('Ajouter la ligne')) ?></button></div></form></details>
  <?php endif; ?>
  <p class="doux petit" style="margin-top:10px"><?= e($tarif === 'pro' ? t('Les prix viennent de votre liste de produits, au tarif professionnel (colonne « prix_pro ») : un produit sans ce prix reste à chiffrer.') : t('Les prix viennent de votre liste de produits, au tarif public.')) ?></p>
</section>
<section class="carte"><h2><?= e(t('Livraison et remise')) ?></h2>
  <div class="lignes-opt" style="margin-top:0">
    <div><span class="lab"><?= e(t('Livraisons')) ?></span><input type="number" name="livraisons_mois" form="dv-lignes" value="<?= (int) $devis['livraisons_mois'] ?>" min="1" max="<?= WSM_AI_DEVIS_LIVRAISONS_MAX ?>" class="dv-q" aria-label="<?= e(t('Livraisons par mois')) ?>"<?= $dis ?>> <span><?= e(t('par mois, quand le devis se répète à chaque livraison')) ?></span></div>
    <div><span class="lab"><?= e(t('Livraison')) ?></span><label class="coche"><input type="checkbox" name="livraison" value="1" form="dv-lignes"<?= $devis['livraison'] ? ' checked' : '' ?><?= $dis ?>> <?= e(t('Compter la livraison : offerte dès %s HT, sinon %s HT', tr_dv_montant((int) $rq['livraison']['offerte_des_cents']), tr_dv_montant((int) $rq['livraison']['frais_cents']))) ?></label></div>
    <div><span class="lab"><?= e(t('Remise')) ?></span><input type="number" name="remise_pct" form="dv-lignes" value="<?= (int) $devis['remise_pct'] ?>" min="0" max="<?= (int) $pl['avec_accord'] ?>" class="dv-q" aria-label="<?= e(t('Remise en %')) ?>"<?= $dis ?>> <span>%</span>
      <small class="doux"><?= e((int) $pl['avec_accord'] > 0 ? t('Plafond : %s sans accord, %s avec l\'accord de %s.', tr_dv_taux((int) $pl['sans_accord'] * 100), tr_dv_taux((int) $pl['avec_accord'] * 100), $accord !== '' ? $accord : t('un administrateur')) : t('Vos règles ne prévoient pas de remise.')) ?></small></div>
  </div></section>
</div><aside>
  <section class="carte"><h2><?= e(t('Les totaux')) ?></h2><?= tr_dv_totaux_html($devis) ?></section>
  <section class="carte"><h2><?= e(t('Le contrôle')) ?></h2><?= tr_dv_verif_html($devis['controles']) ?>
    <p class="petit" style="margin-top:10px"><a href="<?= e(tr_url('devis-regles')) ?>"><?= e(t('Les règles des devis')) ?></a></p></section>
</aside></div>
<div class="actions"><?= $precedent(1) ?><?php if (!$fige): ?><button class="btn" type="submit" form="dv-lignes" name="action" value="rester"><?= e(t('Enregistrer')) ?></button><?php endif; ?><?= $continuer(3, t('Continuer : conditions et message'), 'dv-lignes') ?></div>
<?php
elseif ($e === 3):
    $cd = $devis['conditions'];
    $calc = $devis['calc'];
    $champ = fn(string $nom, string $lib, string $val, string $type = 'text', string $plus = '') => '<label>' . e($lib) . ' <input type="' . $type . '" name="' . $nom . '" value="' . e($val) . '"' . $plus . $dis . '></label>';
    $options = array_filter($calc['lignes'], fn($l) => !empty($l['option']));
?>
<form method="post"><?= tr_csrf_field() ?>
<div class="colonnes"><div>
<section class="carte"><h2><?= e(t('Les conditions')) ?></h2><div class="champs-cat deux">
  <?= $champ('validite', t('Validité, en jours'), (string) ($cd['validite'] ?? ''), 'number', ' min="1" max="365"') ?>
  <?= $champ('paiement', t('Paiement'), (string) ($cd['paiement'] ?? ''), 'text', ' placeholder="' . e(wsm_ai_dans_langue($rendu['lang'], fn() => t('30 jours fin de mois'))) . '" maxlength="160"') ?>
  <?= $champ('debut', t('Début des livraisons'), (string) ($cd['debut'] ?? ''), 'text', ' maxlength="160"') ?>
  <?= $champ('livraison_txt', t('Heure de livraison'), (string) ($cd['livraison_txt'] ?? ''), 'text', ' maxlength="400"') ?>
  <?= $champ('prix_fermes', t('Prix fermes, en mois'), (string) ($cd['prix_fermes'] ?? ''), 'number', ' min="0" max="120"') ?>
  <?= $champ('modification', t('Modification'), (string) ($cd['modification'] ?? ''), 'text', ' maxlength="400"') ?>
</div>
  <p class="doux petit" style="margin-top:10px"><?= e(t('Proposées par vos règles ; ce devis seul peut s\'en écarter, la règle ne change pas.')) ?></p></section>
<section class="carte"><h2><?= e(t('Le mot d\'introduction')) ?></h2><div class="pile">
  <label><?= e(t('Titre du devis')) ?> <input type="text" name="titre" maxlength="200" value="<?= e($devis['titre']) ?>"<?= $dis ?>></label>
  <label><?= e(t('Introduction')) ?> <textarea name="intro" rows="5" maxlength="5000"<?= $dis ?>><?= e($devis['intro']) ?></textarea></label></div>
  <p class="doux petit" style="margin-top:8px"><?= e(t('Le titre et l\'introduction s\'impriment en tête du devis, avant les lignes.')) ?></p></section>
</div><aside>
  <section class="carte"><h2><?= e(t('Résumé')) ?></h2><ul class="resume">
    <?= $li(t('Client'), tr_dv_client_nom($devis) !== '' ? tr_dv_client_nom($devis) : t('à choisir'), tr_dv_client_nom($devis) !== '' ? '' : 'c-amb') ?>
    <?php if ($calc['mois'] !== null): ?>
      <?= $li(t('Par livraison'), t('%s HT', tr_dv_montant((int) $calc['ht']))) ?><?= $li(t('Par mois'), t('%s HT', tr_dv_montant((int) $calc['mois']['ht']))) ?>
    <?php else: ?><?= $li(t('Total'), t('%s HT', tr_dv_montant((int) $calc['ht']))) ?><?php endif; ?>
    <?= $li(t('Remise'), (int) $devis['remise_pct'] > 0 ? tr_dv_taux((int) $devis['remise_pct'] * 100) : ($calc['fidelite'] !== null ? t('fidélité %s dès le mois %d', tr_dv_taux((int) $calc['fidelite']['pct'] * 100), (int) $calc['fidelite']['des_mois']) : t('aucune'))) ?>
    <?= $options ? $li(t('Options'), tn(count($options), '%d ligne', '%d lignes')) : '' ?>
  </ul></section>
  <section class="carte petit"><h2><?= e(t('La charte')) ?></h2><p><?= e(t('Le PDF prend votre logo, vos couleurs et vos polices, comme vos catalogues.')) ?></p>
    <?php $cc = $rendu['charte']['couleurs'] ?? []; if ($cc): ?><div class="pastilles"><?php foreach (array_slice($cc, 0, 8) as $co): $hx = tr_cat_hex($co['hex'] ?? ''); if ($hx === null) continue; ?><span title="<?= e(($co['nom'] ?? '') . ' ' . $hx) ?>" style="background:<?= e($hx) ?>"></span><?php endforeach; ?></div><?php endif; ?></section>
</aside></div>
<div class="actions"><?= $precedent(2) ?><?= $continuer(4, t('Continuer : la validation')) ?></div>
</form>
<?php
else: // 4
    $noms = tr_dv_statuts_noms();
    $imprimer = tr_url('devis-imprimer', ['id' => $id]);
    // Seuls les passages permis depuis l'état du devis (wsm_ai_devis_passages), l'état lui-même en texte.
    $passages = $valider ? wsm_ai_devis_passages($devis['statut']) : [];
    $actions = ['pret' => t('Passer en Prêt'), 'brouillon' => t('Repasser en brouillon'), 'envoye' => t('Marquer envoyé'), 'accepte' => $noms['accepte'], 'refuse' => $noms['refuse']];
?>
<div class="colonnes"><div>
<section class="carte"><div class="entete-carte"><h2><?= e(t('Le devis')) ?></h2><span class="doux petit"><?= e(t('A4, dans votre charte')) ?></span></div>
  <div class="dv-ecran"><?= tr_dv_document($devis, $rendu) ?></div></section>
</div><aside>
  <section class="carte"><h2><?= e(t('Les contrôles')) ?></h2><?= tr_dv_controles_html($devis['controles']) ?>
    <p class="doux petit" style="margin-top:10px"><?= e(t('Une alerte empêche de passer le devis « Prêt » : elle se corrige d\'abord.')) ?></p></section>
  <section class="carte petit"><h2><?= e(t('État')) ?></h2>
    <p><b class="<?= e(tr_dv_etat_classe($devis['etat'])) ?>"><?= e($noms[$devis['etat']] ?? '') ?></b></p>
    <?php if ($passages): ?>
    <form method="post" class="pile" style="margin-top:10px"><?= tr_csrf_field() ?>
      <?php foreach ($passages as $k): ?><button class="btn" type="submit" name="statut" value="<?= e($k) ?>"><?= e($actions[$k]) ?></button><?php endforeach; ?></form>
    <?php endif; ?>
    <p class="doux" style="margin-top:8px"><?= e($valider ? t('Brouillon, puis Prêt quand les contrôles sont bons, puis Envoyé ; le client l\'accepte ou le refuse.') : t('L\'état se change par une personne qui valide les devis.')) ?></p></section>
  <section class="carte"><h2><?= e(t('Imprimer')) ?></h2><div class="pile">
    <a class="btn primaire" href="<?= e($imprimer) ?>" target="_blank" rel="noopener"><?= e(t('Imprimer ou enregistrer en PDF')) ?></a></div>
    <p class="doux petit" style="margin-top:10px"><?= e(t('Le devis s\'ouvre dans un nouvel onglet, au format A4 : le navigateur l\'imprime ou l\'enregistre en PDF.')) ?></p></section>
</aside></div>
<div class="actions"><?= $precedent(3) ?><a class="btn" href="<?= e(tr_url('devis')) ?>"><?= e(t('Vos devis')) ?></a></div>
<?php endif;
tr_foot();
