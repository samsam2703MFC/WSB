<?php
// Une demande de bureau (12/12/2026), lue en direct dans le cockpit à l'ouverture : rien n'en est gardé.
// Écran bx-demande (ses 4 étapes, la demande, « Que faire ? » ; hors zone : à lire seulement) ; pour le siège et un lead sans magasin, écran
// bx-relier (la suggestion, le choix du magasin) ; après Relier, la liste et son message (écran bx-relie).
// ?p=bureau&source=meta|questionnaire&id=<id du cockpit> ; POST relier + magasin (siège qui valide).
defined('TROOPER') || exit;
require_once __DIR__ . '/../bureaux_atelier.php';
$f = $ctx['firma']; $m = $ctx['membre'];
$now = time();
$source = is_string($_GET['source'] ?? null) ? $_GET['source'] : '';
$id = is_string($_GET['id'] ?? null) && preg_match('/^[1-9][0-9]{0,17}$/', $_GET['id']) ? (int) $_GET['id'] : 0;
$marque = wsm_ai_marque_de($pdo, $f);
$siege = $marque && wsm_ai_marque_proprietaire($marque, $f);
$peutRelier = $siege && wsm_ai_cat_peut($pdo, $f, $m, 'valider');

// Relier : le jeton de la page est déjà vérifié (index.php) ; hors siège qui valide, refus AVANT tout appel au cockpit.
if (tr_post() && isset($_POST['relier'])) {
    if (!$peutRelier || $source !== 'meta' || $id <= 0) {
        http_response_code(403);
        tr_head(t('Bureaux'), $ctx, 'mes-agents', ['css' => ['bureaux.css']]);
        echo tr_cat_onglets($pdo, $ctx, 'bureaux');
        echo tr_vide(t('Réservé au siège'), t('Seul le siège de la marque, avec le droit de valider, relie un lead à un magasin.'), tr_url('bureaux'), t('Les bureaux'));
        tr_foot();
        exit;
    }
    // Relié mais l'envoi dans l'ERP n'a pas abouti : un message calme (info), pas un succès (12/12/2026).
    [$ok, $msg, $genre] = wsm_ai_bureaux_relier($pdo, $f, $m, $id, (int) ($_POST['magasin'] ?? 0));
    if ($ok) tr_aller('bureaux', [], $msg, $genre);
    tr_aller('bureau', ['source' => 'meta', 'id' => $id], $msg, 'err');
}

if (!wsm_ai_cat_peut($pdo, $f, $m) || !in_array($source, ['meta', 'questionnaire'], true) || $id <= 0) tr_bx_introuvable($pdo, $ctx);
// Une demande que ce client ne voit pas : la même page qu'un numéro inexistant, et aucun appel au cockpit.
[$ligne, $direct, $erreur] = wsm_ai_bureaux_detail($pdo, $f, $source, $id);
if (!$ligne) tr_bx_introuvable($pdo, $ctx);

$cx = wsm_ai_bureaux_connexion($pdo, $f);
$meta = $source === 'meta';
$val = function ($a, string $k): string {
    $x = is_array($a) ? ($a[$k] ?? null) : null;
    if (is_array($x)) $x = implode(', ', array_filter($x, 'is_scalar'));
    return is_scalar($x) && !is_bool($x) ? trim((string) $x) : '';
};
$L = $meta ? ($direct['lead'] ?? null) : ($direct['demande'] ?? null);
$L = is_array($L) ? $L : [];
$reponses = $meta && is_array($direct['reponses'] ?? null) ? $direct['reponses'] : [];
$pasEncore = '<b class="doux">' . e(t('pas encore')) . '</b>';
$li = fn(string $l, string $v) => $v === '' ? '' : '<li><span>' . e($l) . '</span><b>' . e($v) . '</b></li>';
$lesReponses = function () use ($reponses, $val, $li): string {
    $h = '';
    foreach (array_slice($reponses, 0, 30) as $q) if (is_array($q)) $h .= $li(mb_substr($val($q, 'question'), 0, 120), mb_substr($val($q, 'reponse'), 0, 300));
    return $h;
};
$nom = tr_bx_nom($ligne);

// Le lead est-il à relier (siège) ? Sa suggestion vient de la vue du siège.
$aRelier = null;
if ($siege && $meta) {
    foreach (wsm_ai_bureaux_siege($pdo, $f, $now)['a_relier'] ?? [] as $r) if ((string) $r['ext_id'] === (string) $ligne['ext_id']) $aRelier = $r;
}

tr_head($nom, $ctx, 'mes-agents', ['css' => ['bureaux.css']]);
echo tr_cat_onglets($pdo, $ctx, 'bureaux');

if ($aRelier !== null):
    // ---- Relier un lead (siège) -------------------------------------------------------------------------
    $sug = $aRelier['suggestion'];
    $relies = array_values(array_filter(wsm_ai_magasins($pdo, $f), fn($x) => (string) ($x['cockpit_shop'] ?? '') !== ''));
    if ($sug) usort($relies, fn($a, $b) => ((int) $b['id'] === $sug['id']) <=> ((int) $a['id'] === $sug['id']));
    $cpSug = '';
    foreach ($relies as $x) if ($sug && (int) $x['id'] === $sug['id']) $cpSug = (string) ($x['code_postal'] ?? '');
    // Troop dit le motif du cockpit tel qu'il est, puis la suggestion : rien qu'il ne sache (12/12/2026, revue finale).
    $motif = trim((string) $ligne['motif']) !== '' ? rtrim(trim((string) $ligne['motif']), '.') : t('aucun code postal');
    $bulle = $sug && (string) $ligne['cp'] !== ''
        ? th("Le cockpit n'a pas pu attribuer ce lead\u{A0}: %s. Le plus proche du code postal <b>%s</b> est <b>%s</b>%s. C'est une suggestion\u{A0}: c'est vous qui choisissez.",
            $motif, (string) $ligne['cp'], $sug['nom'], $cpSug !== '' ? ' (' . $cpSug . ')' : '')
        : th("Le cockpit n'a pas pu attribuer ce lead\u{A0}: %s. Choisissez le magasin qui le reçoit.", $motif);
?>
<p class="fil"><a href="<?= e(tr_url('bureaux')) ?>"><?= e(t('Bureaux')) ?></a> › <?= e(t('À relier')) ?> › <?= e($nom) ?></p>
<div class="colonnes"><div>
<section class="carte"><div class="fil-troop"><?= tr_bx_troop('<p>' . $bulle . '</p>') ?></div></section>
<section class="carte"><h2><?= e(t('Le lead')) ?></h2><ul class="resume">
  <?= $li(t('Société'), $nom) ?><?= $li(t('Contact'), $val($L, 'contact')) ?>
  <?= $li(t('Code postal'), (string) $ligne['cp']) ?><?= $li(t('Formulaire'), $val($L, 'form')) ?>
  <?= $li(t('Reçue'), tr_bx_quand((string) $ligne['recu_at'], $f, $now)) ?><?= $lesReponses() ?></ul>
  <?php if ($direct === null): ?><p class="doux petit c-amb"><?= e($erreur) ?></p><?php endif; ?></section>
</div><aside>
<section class="carte"><h2><?= e(t('Relier à un magasin')) ?></h2>
  <?php if (!$peutRelier): ?><p class="doux petit"><?= e(t("Réservé aux personnes qui valident\u{A0}: demandez à un administrateur.")) ?></p>
  <?php elseif (!$relies): ?><p class="doux petit"><?= e(t("Aucun magasin relié au cockpit\u{A0}: réglez la correspondance dans Connexions.")) ?></p>
  <?php else: ?>
  <form method="post"><?= tr_csrf_field() ?><input type="hidden" name="relier" value="1">
    <label><?= e(t('Magasin')) ?> <select name="magasin" required>
      <?php if (!$sug): ?><option value=""><?= e(t('Choisissez un magasin')) ?></option><?php endif; ?>
      <?php foreach ($relies as $x): $estSug = $sug && (int) $x['id'] === $sug['id']; ?>
        <option value="<?= (int) $x['id'] ?>"><?= e($estSug ? t('%s (suggéré)', $x['nom']) : $x['nom']) ?></option>
      <?php endforeach; ?></select></label>
    <div class="pile bx-act"><button class="btn primaire" type="submit"><?= e($sug ? t('Relier à %s', $sug['nom']) : t('Relier')) ?></button><a class="btn" href="<?= e(tr_url('bureaux')) ?>"><?= e(t('Annuler')) ?></a></div>
  </form>
  <p class="doux petit bx-mot"><?= e(t('Le cockpit l\'envoie dans l\'ERP du magasin choisi et prévient le franchisé par SMS. Réservé aux personnes qui valident.')) ?></p>
  <?php endif; ?></section>
</aside></div>
<?php
else:
    // ---- Une demande (bx-demande) ----------------------------------------------------------------------
    $etape = wsm_ai_bureaux_etape($ligne);
    $groupe = wsm_ai_bureaux_groupe($ligne, $now);
    $rt = wsm_ai_bureaux_instant($ligne['retard_at'] ?? null);
    $enRetard = $etape === 1 && $rt !== null && $rt < $now;
    $pasVue = $meta && $etape === 1 && empty($ligne['vu_at']);
    $depuis = wsm_ai_bureaux_instant($ligne['envoye_at'] ?? null) ?? wsm_ai_bureaux_instant($ligne['recu_at'] ?? null) ?? $now;
    $magNom = (string) $ligne['magasin_cockpit'];
    // 12/12/2026 (revue finale) : le siège ouvre aussi les demandes des magasins de sa marque. « Chez vous » : un magasin
    // que ce client exploite lui-même (toujours vrai pour un franchisé) ; sinon on parle de l'ERP du magasin.
    $magId = 0; $chezVous = !$siege;
    foreach (wsm_ai_magasins($pdo, $f) as $x) if ((string) $ligne['shop'] !== '' && (string) ($x['cockpit_shop'] ?? '') === (string) $ligne['shop']) {
        $magNom = (string) $x['nom']; $magId = (int) $x['id'];
        if ((int) ($x['firma_id'] ?? 0) === (int) $f['id']) $chezVous = true;
    }
    $horsZone = $groupe === 'hors_zone';
    $dash = $cx && (string) $ligne['shop'] !== '' ? tr_bx_https(wsm_ai_bureaux_lien_dashboard((string) $cx['base_url'], (string) $ligne['shop'])) : '';
    $tf = $meta ? tr_bx_https((string) $ligne['lien']) : '';
    // Troop : d'où vient la demande, si quelqu'un l'a ouverte, et la suite.
    $pub = $val($L, 'campagne') !== '' ? $val($L, 'campagne') : $val($L, 'annonce');
    if ($meta) {
        $envoi = tr_bx_quand((string) $ligne['envoye_at'], $f, $now);
        if ($chezVous) $b = $pub !== '' && $envoi !== '' ? th('Un lead de la publicité <b>« %s »</b>, envoyé dans votre ERP %s.', $pub, $envoi)
           : ($envoi !== '' ? e(t('Un lead Meta, envoyé dans votre ERP %s.', $envoi)) : e(t('Un lead Meta, reçu %s.', tr_bx_quand((string) $ligne['recu_at'], $f, $now))));
        else $b = $pub !== '' && $envoi !== '' ? th('Un lead de la publicité <b>« %s »</b>, envoyé dans l\'ERP du magasin %s.', $pub, $envoi)
           : ($envoi !== '' ? e(t('Un lead Meta, envoyé dans l\'ERP du magasin %s.', $envoi)) : e(t('Un lead Meta, reçu %s.', tr_bx_quand((string) $ligne['recu_at'], $f, $now))));
        if ($etape === 1) $b .= ' ' . e(empty($ligne['vu_at']) ? t('Personne ne l\'a encore ouvert.') : t('Il a été ouvert %s, sans contact pour l\'instant.', tr_bx_quand((string) $ligne['vu_at'], $f, $now)));
    } else {
        $b = e(t('Une demande du questionnaire du magasin, reçue %s.', tr_bx_quand((string) $ligne['recu_at'], $f, $now)));
        if ($horsZone) $b .= ' ' . e(t('Elle vient d\'en dehors de la zone du magasin.'));
        elseif ($etape === 1) $b .= ' ' . e(($ligne['statut'] ?? '') === 'reprise' ? t('Elle est à reprendre.') : ($chezVous ? t('Elle attend votre validation.') : t('Elle attend la validation du magasin.')));
    }
    // Hors zone (R7 amendée) : rien à faire, Troop ne renvoie pas vers le dashboard.
    if (!$horsZone) $b .= ' ' . e(match ($etape) { 0 => t('Elle est arrêtée dans le cockpit.'), 3 => t('Le bureau est créé : il attend sa première connexion.'), 4 => t('Le bureau est en ligne.'), default => t('Pour le bureau, passez par le dashboard.') });
    $recu = tr_bx_quand((string) $ligne['recu_at'], $f, $now);
    $dRecu = tr_bx_dt((string) $ligne['recu_at'], $f); $dEnv = tr_bx_dt((string) $ligne['envoye_at'], $f);
    if ($meta && $dEnv) {
        $memeJour = $dRecu && $dRecu->format('Y-m-d') === $dEnv->format('Y-m-d');
        if ($chezVous) $recu .= $memeJour ? t(', dans votre ERP à %s', tr_bx_heure($dEnv)) : t(', dans votre ERP %s', tr_bx_quand((string) $ligne['envoye_at'], $f, $now));
        else $recu .= $memeJour ? t(', dans l\'ERP du magasin à %s', tr_bx_heure($dEnv)) : t(', dans l\'ERP du magasin %s', tr_bx_quand((string) $ligne['envoye_at'], $f, $now));
    }
    $etapeLi = fn(string $l, bool $fait, string $quand) => '<li><span>' . e($l) . '</span>' . ($fait ? '<b>' . e($quand !== '' ? $quand : t('oui')) . '</b>' : $pasEncore) . '</li>';
    $nomsGroupes = ['a_traiter' => t('À traiter'), 'en_cours' => t('En cours'), 'en_ligne' => t('En ligne'), 'hors_zone' => t('Hors zone')];
    // Le siège revient à la liste du magasin de la demande.
    $retour = $siege && $magId > 0 ? tr_url('bureaux', ['magasin' => $magId]) : tr_url('bureaux');
    $relances = $L['smsRelances'] ?? null;
?>
<p class="fil"><a href="<?= e($retour) ?>"><?= e(t('Bureaux')) ?></a> › <?= e($nomsGroupes[$groupe] ?? t('Demandes')) ?> › <?= e($nom) ?></p>
<div class="bx-tete"><h2><?= e($nom) ?><?php if ($pasVue): ?> <small class="<?= $enRetard ? 'c-amb' : 'doux' ?>"><?= e(t('Pas vue depuis %s', tr_bx_duree($now - $depuis))) ?></small><?php endif; ?></h2></div>
<div class="colonnes"><div>
<section class="carte"><div class="fil-troop"><?= tr_bx_troop('<p>' . $b . '</p>') ?></div></section>
<section class="carte"><div class="entete-carte"><h2><?= e(t('Où elle en est')) ?></h2><?= $horsZone ? tr_tag(t('Hors zone')) : ($etape === 0 ? tr_tag(($ligne['statut'] ?? '') === 'refuse' ? t('Refusée') : t('Perdue'), 'err') : tr_bx_pas($etape)) ?></div><ul class="resume">
  <li><span><?= e(t('Reçue')) ?></span><b><?= e($recu) ?></b></li>
  <?= $etapeLi(t('Contactée'), $etape >= 2 || !empty($ligne['contacte_at']), tr_bx_quand((string) $ligne['contacte_at'], $f, $now)) ?>
  <?= $etapeLi(t('Bureau créé'), $etape >= 3, tr_bx_quand((string) $ligne['traite_at'], $f, $now)) ?>
  <?= $etapeLi(t('En ligne'), $etape >= 4, tr_bx_quand((string) ($ligne['connecte_at'] ?: $ligne['traite_at']), $f, $now)) ?></ul></section>
<section class="carte"><div class="entete-carte"><h2><?= e(t('La demande')) ?></h2><span class="doux petit"><?= e(t('lue en direct, non gardée')) ?></span></div><ul class="resume">
  <?= $li(t('Société'), $nom) ?>
  <?php if ($meta): ?>
    <?= $li(t('Contact'), $val($L, 'contact')) ?><?= $li(t('E-mail'), $val($L, 'email')) ?><?= $li(t('Téléphone'), $val($L, 'telephone')) ?>
    <?= $li(t('Code postal'), (string) $ligne['cp']) ?><?= $lesReponses() ?>
  <?php else: ?>
    <?= $li(t('Contact'), trim($val($L, 'personne') . ($val($L, 'fonction') !== '' ? ', ' . $val($L, 'fonction') : ''))) ?><?= $li(t('E-mail'), $val($L, 'email')) ?><?= $li(t('Téléphone'), $val($L, 'tel')) ?>
    <?= $li(t('Adresse'), trim($val($L, 'adresse') . ($val($L, 'ville') !== '' ? ', ' . $val($L, 'ville') : ''), ', ')) ?><?= $li(t('Code postal'), (string) $ligne['cp']) ?>
    <?= $li(t('Personnes'), $val($L, 'personnes')) ?><?= $li(t('Jours'), $val($L, 'jours')) ?><?= $li(t('Message'), $val($L, 'remarque')) ?>
  <?php endif; ?></ul>
  <?php if ($direct === null): ?><p class="doux petit c-amb"><?= e($erreur) ?></p><?php endif; ?></section>
</div><aside>
<section class="carte"><h2><?= e(t("Que faire\u{A0}?")) ?></h2>
  <?php if ($horsZone): ?><p><?= e(t("Hors de la zone du magasin\u{A0}: cette demande se lit seulement, il n'y a rien à faire.")) ?></p>
  <?php else: ?>
  <?php if ($dash !== '' || $tf !== ''): ?><div class="pile">
    <?php if ($dash !== ''): ?><a class="btn primaire" href="<?= e($dash) ?>" target="_blank" rel="noopener"><?= e($chezVous ? t('Faire l\'onboarding dans le dashboard') : t('Ouvrir le dashboard')) ?></a><?php endif; ?>
    <?php if ($tf !== ''): ?><a class="btn" href="<?= e($tf) ?>" target="_blank" rel="noopener"><?= e(t('Ouvrir dans TF Buddy')) ?></a><?php endif; ?></div><?php endif; ?>
  <p class="doux petit bx-mot"><?= e(t("Le dashboard\u{A0}: Livraison › Bureaux › Ajouter un bureau. Les étapes se mettent à jour ici à la lecture suivante.")) ?></p>
  <?php endif; ?></section>
<section class="carte"><h2><?= e(t('D\'où elle vient')) ?></h2><ul class="resume">
  <?= $li(t('Source'), $meta ? t('Formulaire Meta') : t('Questionnaire du magasin')) ?>
  <?= $li(t('Publicité'), $pub) ?><?= $meta ? $li(t('Formulaire'), $val($L, 'form')) : '' ?>
  <?= $li(t('Magasin'), $magNom) ?>
  <?= is_int($relances) && $relances > 0 ? $li(t('Relances SMS'), (string) $relances) : '' ?></ul>
  <span class="doux petit"><?= e(t('Lu dans le cockpit %s', tr_bx_lu($cx, $now)[0])) ?></span></section>
</aside></div>
<?php
endif;
tr_foot();
