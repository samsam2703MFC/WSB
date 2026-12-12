<?php
// Étape 4, Connecter vos services : VOS API, décrites par leur Swagger / OpenAPI.
//
// Le client donne : l'adresse (ou le contenu) du Swagger, l'URL de base, la
// manière de s'authentifier et le jeton. Trooper lit les opérations, le client
// coche celles que ses agents peuvent utiliser et à quels agents il ouvre
// l'API, puis la teste. Les LECTURES (GET) sont faites seules ; les ÉCRITURES
// (POST, PUT, PATCH, DELETE) ne partent qu'après une validation humaine.
// Le jeton est chiffré sur le serveur et n'est jamais réaffiché.
defined('TROOPER') || exit;
$f = $ctx['firma']; $m = $ctx['membre'];
tr_exiger($ctx, 'admin');
if (!$ctx['support']) wsm_ai_onboarding_marquer($pdo, (int) $f['id'], 4);

// ---- Le cockpit du réseau (bureaux, 12/12/2026), écran bx-connexion : ?p=connexions&bureaux=1 ----------------
// Réglé par le siège de la marque, administrateur. Le jeton n'est jamais réaffiché : ses 4 dernières lettres seulement.
// Les magasins du cockpit (id et nom, rien de secret) sont gardés en session après un test, pour la correspondance.
[$bxMarque, $bxRefus] = wsm_ai_bureaux_reglage_droit($pdo, $f, $m);
$bxEtats = ['ok' => [t('Reliée'), 'ok'], 'a_tester' => [t('À tester'), 'warn'], 'erreur' => [t('En erreur'), 'err']];
if (isset($_GET['bureaux'])) {
    if (!$bxMarque) tr_aller('connexions', [], $bxRefus, 'err');
    require_once __DIR__ . '/../bureaux_atelier.php';
    $bxMid = (int) $bxMarque['id'];
    $bxTester = function () use ($pdo, $f, $m, $bxMid): array {
        [$ok, $msg, $mc] = wsm_ai_bureaux_tester($pdo, $f, $m);
        if ($ok) $_SESSION['tr_bx_mc'][$bxMid] = array_slice($mc, 0, 500);
        return [$ok, $msg];
    };
    if (tr_post()) {
        if (isset($_POST['bx_tester'])) {
            [$ok, $msg] = $bxTester();
            tr_aller('connexions', ['bureaux' => 1], $msg, $ok ? 'ok' : 'err');
        }
        if (isset($_POST['bx_enregistrer'])) {
            // « Remplacer le jeton » sans jeton, à la même adresse : rien à remplacer, et pas de succès annoncé.
            $bxAvant = wsm_ai_bureaux_connexion($pdo, $f);
            if ($bxAvant && trim(tr_champ('jeton')) === '' && rtrim(trim(tr_champ('base_url')), '/') === (string) $bxAvant['base_url']) {
                tr_aller('connexions', ['bureaux' => 1], t('Saisissez le nouveau jeton.'), 'err');
            }
            [$ok, $msg] = wsm_ai_bureaux_connexion_enregistrer($pdo, $f, $m, tr_champ('base_url'), tr_champ('jeton'));
            if (!$ok) tr_aller('connexions', ['bureaux' => 1], $msg, 'err');
            [$tok, $tmsg] = $bxTester();
            tr_aller('connexions', ['bureaux' => 1], $msg . ' ' . t("Test\u{A0}: %s", $tmsg), $tok ? 'ok' : 'err');
        }
        if (isset($_POST['bx_magasins'])) {
            $map = [];
            foreach ((array) ($_POST['shop'] ?? []) as $k => $v) $map[(int) $k] = is_string($v) ? $v : '';
            [$ok, $msg] = wsm_ai_bureaux_correspondance_enregistrer($pdo, $f, $m, $map);
            tr_aller('connexions', ['bureaux' => 1], $msg, $ok ? 'ok' : 'err');
        }
    }
    $bxCx = wsm_ai_bureaux_connexion($pdo, $f);
    $bxMc = $_SESSION['tr_bx_mc'][$bxMid] ?? [];
    $bxNomsCockpit = [];
    foreach ($bxMc as $s) $bxNomsCockpit[(string) $s['id']] = (string) $s['nom'];
    // Sans test dans cette session : le nom du magasin du cockpit vient des demandes relues.
    foreach (wsm_ai_bureaux_lignes($pdo, $bxMid) as $r) if ((string) $r['shop'] !== '' && (string) $r['magasin_cockpit'] !== '') $bxNomsCockpit[(string) $r['shop']] ??= (string) $r['magasin_cockpit'];
    $bxMagasins = wsm_ai_magasins($pdo, $f);
    $bxLect = json_decode((string) ($bxCx['lectures_json'] ?? ''), true);
    $bxLect = is_array($bxLect) ? array_reverse(array_filter($bxLect, 'is_array')) : [];
    tr_head(t('Connexions'), $ctx, 'connexions', ['css' => ['bureaux.css']]);
?>
<p class="fil"><a href="<?= e(tr_url('connexions')) ?>"><?= e(t('Connexions')) ?></a> › <?= e(t('Cockpit du réseau')) ?></p>
<h1><?= e(t('Connexions')) ?></h1>
<p class="intro"><?= e(t("Le cockpit du réseau\u{A0}: Trooper y lit les demandes de bureau toutes les 15 minutes et y relie les leads sans magasin.")) ?></p>
<div class="colonnes"><div>
<section class="carte"><div class="entete-carte"><h2><?= e(t('Cockpit du réseau')) ?></h2><?php if ($bxCx): [$l, $c] = $bxEtats[$bxCx['statut']] ?? [$bxCx['statut'], '']; echo tr_tag($l, $c); endif; ?></div>
  <form method="post"><?= tr_csrf_field() ?><div class="champs-cat deux">
    <label><?= e(t('Adresse de l\'API')) ?> <input type="url" name="base_url" required maxlength="300" placeholder="https://cockpit.exemple/api/cockpit" value="<?= e((string) ($bxCx['base_url'] ?? '')) ?>"></label>
    <label><?= e(t('Jeton')) ?> <input type="password" name="jeton" autocomplete="new-password" spellcheck="false" maxlength="512" aria-describedby="bx-jt"
      placeholder="<?= e($bxCx ? '••••' . $bxCx['secret_fin'] : t('Collez le jeton')) ?>"<?= $bxCx ? '' : ' required' ?>>
      <small id="bx-jt" class="doux"><?= e($bxCx ? t('enregistré, chiffré, jamais réaffiché') : t('au moins %d caractères, chiffré, jamais réaffiché', WSM_AI_BUREAUX_JETON_MIN)) ?></small></label></div>
    <div class="actions bx-act">
    <?php // Tester appartient à son propre formulaire (form="bx-test") : Entrée dans le jeton enregistre, il ne teste pas. ?>
    <?php if ($bxCx): ?><button class="btn" form="bx-test" name="bx_tester" value="1" type="submit"><?= e(t('Tester')) ?></button><button class="btn" name="bx_enregistrer" value="1" type="submit"><?= e(t('Remplacer le jeton')) ?></button>
    <?php else: ?><button class="btn primaire" name="bx_enregistrer" value="1" type="submit"><?= e(t('Enregistrer et tester')) ?></button><?php endif; ?></div>
    <?php if ($bxCx && (string) $bxCx['lu_msg'] !== '' && $bxCx['statut'] === 'erreur'): ?><p class="petit c-amb bx-mot"><?= e($bxCx['lu_msg']) ?></p><?php endif; ?>
  </form><?php if ($bxCx): ?><form id="bx-test" method="post"><?= tr_csrf_field() ?></form><?php endif; ?></section>
<?php if ($bxCx): ?>
<section class="carte"><h2><?= e(t('Les magasins')) ?></h2>
  <p class="doux petit"><?= e($bxMc ? t("Pour chaque magasin Trooper, son magasin dans le cockpit. Proposé par le nom\u{A0}; à vérifier.")
                                      : t('Pour chaque magasin Trooper, son magasin dans le cockpit. Testez la connexion pour lister les magasins du cockpit.')) ?></p>
  <?php if (!$bxMagasins): ?><p class="doux"><?= e(t('Aucun magasin pour l\'instant : ajoutez-les dans Magasins.')) ?></p>
  <?php else: ?>
  <form method="post"><?= tr_csrf_field() ?>
  <table class="bx-t"><thead><tr><th><?= e(t('Magasin Trooper')) ?></th><th><?= e(t('Magasin du cockpit')) ?></th></tr></thead><tbody>
  <?php foreach ($bxMagasins as $mg):
      $actuel = (string) ($mg['cockpit_shop'] ?? '');
      $choix = $actuel !== '' ? $actuel : wsm_ai_bureaux_suggestion_nom((string) $mg['nom'], $bxMc);
      $opts = $bxNomsCockpit;
      if ($actuel !== '' && !isset($opts[$actuel])) $opts[$actuel] = $actuel; ?>
    <tr><td><?= e($mg['nom']) ?></td><td class="bx-sel"><select name="shop[<?= (int) $mg['id'] ?>]" aria-label="<?= e(t('Magasin du cockpit pour %s', $mg['nom'])) ?>">
      <?php foreach ($opts as $sid => $snom): ?><option value="<?= e((string) $sid) ?>"<?= (string) $sid === $choix ? ' selected' : '' ?>><?= e($snom !== '' ? $snom : (string) $sid) ?></option><?php endforeach; ?>
      <option value=""<?= $choix === '' ? ' selected' : '' ?>><?= e(t('Aucun')) ?></option></select></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <div class="actions bx-act"><button class="btn primaire" name="bx_magasins" value="1" type="submit"><?= e(t('Enregistrer')) ?></button></div></form>
  <?php endif; ?></section>
<?php endif; ?>
</div><aside>
<section class="carte petit"><h2><?= e(t('Ce que le jeton ouvre')) ?></h2><ul class="verif">
  <li><?= e(t('Lire les magasins du cockpit')) ?></li><li><?= e(t('Lire les leads et les demandes de bureau')) ?></li><li><?= e(t('Relier un lead à un magasin, rien d\'autre')) ?></li></ul></section>
<section class="carte"><h2><?= e(t('Dernières lectures')) ?></h2>
  <?php if (!$bxLect): ?><p class="doux petit"><?= e(t('Aucune lecture pour l\'instant.')) ?></p>
  <?php else: ?><ul class="resume"><?php foreach ($bxLect as $x):
      $d = tr_bx_dt((string) ($x['at'] ?? ''), $f);
      $quand = $d ? ($d->format('Y-m-d') === (new DateTime('now', $d->getTimezone()))->format('Y-m-d') ? tr_bx_heure($d) : $d->format('j/n') . ' ' . tr_bx_heure($d)) : '';
      $n = (int) ($x['n'] ?? 0);
      $txt = empty($x['ok']) ? (string) ($x['msg'] ?? '') : (!empty($x['rel']) ? tn($n, '%d demande lue', '%d demandes lues') : tn($n, 'Test, %d magasin', 'Test, %d magasins')); ?>
    <li><span><?= e($quand) ?></span><b class="<?= empty($x['ok']) ? 'c-amb' : 'c-ok' ?>"><?= e($txt) ?></b></li><?php endforeach; ?></ul><?php endif; ?></section>
</aside></div>
<?php
    tr_foot();
    return;
}

$conn = wsm_ai_connecteurs($pdo);
$postes = wsm_ai_postes($pdo, (int) $f['id']);
$id = (int) ($_GET['id'] ?? 0);
$api = $id > 0 ? wsm_ai_api($pdo, (int) $f['id'], $id) : null;
if ($id > 0 && !$api) tr_aller('connexions', [], t('API introuvable.'), 'err');
$form = $api !== null || isset($_GET['nouvelle']) || (tr_post() && isset($_POST['enregistrer']));

if (tr_post()) {
    if (isset($_POST['tester'])) {
        [$ok, $msg] = wsm_ai_api_tester($pdo, $f, $m, (int) $_POST['tester']);
        tr_aller('connexions', isset($_GET['id']) ? ['id' => (int) $_POST['tester']] : [], $msg, $ok ? 'ok' : 'err');
    }
    if (isset($_POST['supprimer'])) {
        [$ok, $msg] = wsm_ai_api_supprimer($pdo, $f, $m, (int) $_POST['supprimer']);
        tr_aller('connexions', [], $msg . ' ' . t('Pensez aussi à révoquer le jeton chez le fournisseur.'), $ok ? 'ok' : 'err');
    }
    if (isset($_POST['enregistrer'])) {
        $in = [
            'nom' => (string) ($_POST['nom'] ?? ''), 'categorie' => (string) ($_POST['categorie'] ?? 'autre'),
            'spec_url' => (string) ($_POST['spec_url'] ?? ''), 'spec_texte' => (string) ($_POST['spec_texte'] ?? ''), 'recharger' => !empty($_POST['recharger']),
            'base_url' => (string) ($_POST['base_url'] ?? ''), 'auth_type' => (string) ($_POST['auth_type'] ?? 'bearer'), 'auth_nom' => (string) ($_POST['auth_nom'] ?? ''),
            'secret' => (string) ($_POST['secret'] ?? ''), 'masquer' => !empty($_POST['masquer']) ? 1 : 0,
            'postes' => !empty($_POST['tous']) ? ['*'] : array_map('strval', (array) ($_POST['postes'] ?? [])),
            'test_operation' => (string) ($_POST['test_operation'] ?? ''),
        ];
        $secretSaisi = (string) ($_POST['secret'] ?? '');
        if ($secretSaisi !== '' && ($_POST['auth_type'] ?? '') === 'basic' && !str_contains($secretSaisi, ':')) {
            tr_flash(t('Pour « Identifiant et mot de passe », écrivez identifiant:motdepasse.'), 'err');
        } else {
            if (!empty($_POST['ops_form'])) $in['ops'] = array_map('strval', (array) ($_POST['ops'] ?? []));
            [$ok, $msg, $nid] = wsm_ai_api_enregistrer($pdo, $f, $m, $in, $id);
            if ($ok) {
                // Enregistrer, puis tester tout de suite : le client voit aussitôt si la connexion marche.
                [$tok, $tmsg] = wsm_ai_api_tester($pdo, $f, $m, $nid);
                tr_aller('connexions', ['id' => $nid], $msg . ' ' . t('Test : %s', $tmsg), $tok ? 'ok' : 'err');
            }
            tr_flash($msg, 'err');
        }
    }
}

$apis = wsm_ai_apis($pdo, (int) $f['id']);
$nomsPostes = array_column(array_map(fn($p) => ['id' => (int) $p['id'], 'n' => $p['agent']['nom']], $postes), 'n', 'id');
// Les catégories dont vos agents ont besoin, et qui les couvre.
$besoins = [];
foreach ($postes as $p) foreach ((array) ($p['def']['connexions'] ?? []) as $c) $besoins[$c][] = $p['agent']['nom'];
$statutClasse = ['ok' => 'ok', 'a_tester' => 'warn', 'erreur' => 'err'];
$hote = fn(string $u) => (string) (parse_url($u, PHP_URL_HOST) ?: $u);

tr_head(t('Connexions'), $ctx, 'connexions');
?>
<h1><?= e(t('Connexions')) ?></h1>
<p class="intro"><?= th('Branchez vos propres API : CRM, messagerie, agenda, ERP, boutique… Donnez leur <b>Swagger / OpenAPI</b>, leur <b>adresse</b> et un <b>jeton</b>.') ?>
  <?= th('Vos agents <b>consultent</b> seuls (lectures) ; ils ne <b>modifient</b> rien sans qu\'une personne habilitée valide l\'appel exact.') ?>
  <?= e(t('Facultatif : sans API, vos agents travaillent sur vos documents et préparent des brouillons que vous envoyez.')) ?></p>

<?php if (!$form): ?>
<?php if ($bxMarque): $bxCx = wsm_ai_bureaux_connexion($pdo, $f); ?>
<section class="carte">
  <div class="entete-carte"><h2><?= e(t('Cockpit du réseau')) ?></h2><?php if ($bxCx): [$l, $c] = $bxEtats[$bxCx['statut']] ?? [$bxCx['statut'], '']; echo tr_tag($l, $c); endif; ?></div>
  <p class="petit doux"><?= e(t("Le cockpit du réseau\u{A0}: Trooper y lit les demandes de bureau toutes les 15 minutes et y relie les leads sans magasin.")) ?></p>
  <?php if ($bxCx): ?><p class="petit"><?= e($hote((string) $bxCx['base_url'])) ?> · <?= e(t('Jeton')) ?> <span class="mono"><?= e('••••' . $bxCx['secret_fin']) ?></span></p><?php endif; ?>
  <p><a class="btn" href="<?= e(tr_url('connexions', ['bureaux' => 1])) ?>"><?= e($bxCx ? t('La connexion et les magasins') : t('Relier le cockpit')) ?></a></p>
</section>
<?php endif; ?>
<section class="carte">
  <div class="entete-carte"><h2><?= e(t('Vos API')) ?></h2><a class="btn primaire" href="<?= e(tr_url('connexions', ['nouvelle' => 1])) ?>"><?= e(t('Ajouter une API')) ?></a></div>
  <?php if (!$apis): ?>
    <?= tr_vide(t('Aucune API connectée'), t('Ajoutez l\'API de votre CRM, de votre messagerie ou de tout outil qui publie un Swagger : vos agents pourront y lire et vous proposer des modifications.')) ?>
  <?php else: ?>
  <table class="rwd"><thead><tr><th>API</th><th><?= e(t('État')) ?></th><th><?= e(t('Opérations permises')) ?></th><th><?= e(t('Ouverte à')) ?></th><th><?= e(t('Jeton')) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($apis as $a):
      $lect = count(array_filter($a['operations'], fn($o) => $o['lecture'] && in_array($o['id'], $a['actives'], true)));
      $ecr = count($a['actives']) - $lect;
      $ouv = trim((string) $a['postes']) === '*' ? t('Tous les agents') : (implode(', ', array_filter(array_map(fn($i) => $nomsPostes[(int) $i] ?? '', explode(',', (string) $a['postes'])))) ?: t('Aucun agent')); ?>
    <tr>
      <td data-l="API"><a href="<?= e(tr_url('connexions', ['id' => $a['id']])) ?>"><b><?= e($a['nom']) ?></b></a><br>
        <small class="doux"><?= e($conn[$a['categorie']]['nom'] ?? t('Autre')) ?> · <?= e($hote((string) $a['base_url'])) ?></small></td>
      <td data-l="<?= e(t('État')) ?>"><?= tr_tag(t(WSM_AI_API_STATUTS[$a['statut']] ?? $a['statut']), $statutClasse[$a['statut']] ?? '') ?>
        <?php if ($a['test_msg'] !== ''): ?><br><small class="doux"><?= e($a['test_msg']) ?><?= $a['test_at'] ? ' · ' . e(tr_date($a['test_at'], $f, true)) : '' ?></small><?php endif; ?></td>
      <td data-l="<?= e(t('Opérations')) ?>"><?= th('%d lecture(s), %d écriture(s) <small class="doux">sur %d</small>', $lect, $ecr, count($a['operations'])) ?></td>
      <td data-l="<?= e(t('Ouverte à')) ?>"><?= e($ouv) ?></td>
      <td data-l="<?= e(t('Jeton')) ?>"><span class="mono"><?= $a['auth_type'] === 'aucune' ? '-' : ($a['a_secret'] ? e($a['secret_fin'] ?: '••••') : e(t('absent'))) ?></span></td>
      <td><form method="post" class="actions"><?= tr_csrf_field() ?>
        <button class="btn" name="tester" value="<?= (int) $a['id'] ?>" type="submit"><?= e(t('Tester')) ?></button>
        <a class="btn" href="<?= e(tr_url('connexions', ['id' => $a['id']])) ?>"><?= e(t('Modifier')) ?></a></form></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</section>

<?php if ($besoins): ?>
<section class="carte">
  <h2><?= e(t('Ce que vos agents peuvent utiliser')) ?></h2>
  <div class="grille-connecteurs">
  <?php foreach ($besoins as $c => $qui):
      $d = $conn[$c] ?? ['nom' => $c];
      $couv = array_filter($apis, fn($a) => $a['categorie'] === $c && $a['statut'] === 'ok'); ?>
    <article class="connecteur">
      <h3><?= e($d['nom']) ?> <?= $couv ? tr_tag(t('Connectée'), 'ok') : tr_tag(t('Non connectée')) ?></h3>
      <p class="petit"><?= e(t('Pour : %s.', implode(', ', array_unique($qui)))) ?></p>
      <?php if (!empty($d['fournisseurs'])): ?><p class="petit doux"><?= e(t('Par exemple : %s.', implode(', ', (array) $d['fournisseurs']))) ?></p><?php endif; ?>
      <details><summary><?= e(t('Accès, données, révocation')) ?></summary>
        <?php foreach (['acces' => t('Qui autorise'), 'donnees' => t('Données consultées'), 'actions' => t('Actions permises'), 'revocation' => t('Révoquer')] as $k => $l): if (empty($d[$k])) continue; ?>
          <p class="petit"><b><?= e($l) ?></b> : <?= e((string) $d[$k]) ?></p>
        <?php endforeach; ?>
        <p class="petit"><?= th('Il vous faut : l\'adresse du Swagger (souvent <span class="mono">/openapi.json</span> ou <span class="mono">/swagger.json</span>) et un jeton d\'API créé dans l\'outil, avec les seuls droits nécessaires.') ?></p>
      </details>
      <?php if (!$couv): ?><p><a class="btn" href="<?= e(tr_url('connexions', ['nouvelle' => 1, 'categorie' => $c])) ?>"><?= e(t('Connecter')) ?></a></p><?php endif; ?>
    </article>
  <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="carte petit">
  <h2><?= e(t('Sécurité')) ?></h2>
  <ul>
    <li><?= e(t('Le jeton est chiffré sur le serveur. Il n\'est jamais réaffiché, ni montré aux agents, ni écrit dans les journaux : seuls ses 4 derniers caractères servent à le reconnaître.')) ?></li>
    <li><?= e(t('Seules les adresses HTTPS publiques sont appelées ; les adresses internes sont refusées. Pas de redirection suivie, réponses limitées à 2 Mo.')) ?></li>
    <li><?= e(t('Les réponses de vos API sont des données : les agents ne prennent pas d\'ordres dedans. Les données personnelles y sont masquées avant de partir au moteur IA (option par API).')) ?></li>
    <li><?= e(t('Supprimer une API efface son jeton chez Trooper ; révoquez-le aussi dans l\'outil d\'origine.')) ?></li>
  </ul>
</section>

<?php else:
    $v = fn(string $k, string $def = '') => tr_val($k, (string) ($api[$k] ?? $def));
    $cat = (string) ($_POST['categorie'] ?? $api['categorie'] ?? ($_GET['categorie'] ?? 'autre'));
    $auth = (string) ($_POST['auth_type'] ?? $api['auth_type'] ?? 'bearer');
    $ouvTous = $api === null || trim((string) $api['postes']) === '*';
    $ouvIds = $api ? array_map('intval', explode(',', (string) $api['postes'])) : [];
    $testables = $api ? array_values(array_filter($api['operations'], fn($o) => $o['methode'] === 'GET' && !array_filter($o['params'], fn($p) => !empty($p['requis'])))) : [];
?>
<p class="fil"><a href="<?= e(tr_url('connexions')) ?>"><?= e(t('Connexions')) ?></a> › <?= $api ? e($api['nom']) : e(t('Nouvelle API')) ?></p>
<?php if ($api): ?>
<div class="titre-ligne"><h1><?= e($api['nom']) ?></h1><?= tr_tag(t(WSM_AI_API_STATUTS[$api['statut']] ?? $api['statut']), $statutClasse[$api['statut']] ?? '') ?></div>
<?php if ($api['test_msg'] !== ''): ?><p class="intro"><?= e($api['test_msg']) ?></p><?php endif; ?>
<?php else: ?><h1><?= e(t('Ajouter une API')) ?></h1><?php endif; ?>

<form method="post" class="pile">
  <?= tr_csrf_field() ?>
  <section class="carte pile">
    <h2><?= e(t('1. L\'API')) ?></h2>
    <div class="deux">
      <label><?= e(t('Nom')) ?> <small><?= e(t('Comme vous l\'appelez : « Notre CRM », « Boutique en ligne »…')) ?></small>
        <input type="text" name="nom" required maxlength="200" value="<?= $v('nom') ?>"></label>
      <label><?= e(t('Catégorie')) ?> <small><?= e(t('Elle rend disponibles les fonctions des agents qui en ont besoin.')) ?></small>
        <select name="categorie">
          <?php foreach ($conn as $k => $c): ?><option value="<?= e($k) ?>"<?= $cat === $k ? ' selected' : '' ?>><?= e($c['nom']) ?></option><?php endforeach; ?>
          <option value="autre"<?= $cat === 'autre' ? ' selected' : '' ?>><?= e(t('Autre')) ?></option>
        </select></label>
    </div>
  </section>

  <section class="carte pile">
    <h2><?= e(t('2. Le Swagger / OpenAPI')) ?></h2>
    <p class="doux petit"><?= e(function_exists('yaml_parse') ? t('La description de l\'API, au format OpenAPI 3 ou Swagger 2 (JSON ou YAML). Trooper y lit les opérations disponibles.')
                                                    : t('La description de l\'API, au format OpenAPI 3 ou Swagger 2 (JSON). Trooper y lit les opérations disponibles.')) ?></p>
    <label><?= e(t('Adresse du document')) ?> <input type="url" name="spec_url" placeholder="https://api.exemple.com/openapi.json" value="<?= $v('spec_url', $api && str_starts_with((string) $api['spec_source'], 'http') ? (string) $api['spec_source'] : '') ?>"></label>
    <details<?= !empty($_POST['spec_texte']) ? ' open' : '' ?>><summary><?= e(t('… ou collez son contenu')) ?></summary>
      <textarea name="spec_texte" rows="8" class="mono" placeholder='{"openapi": "3.0.0", …}'><?= tr_val('spec_texte') ?></textarea></details>
    <?php if ($api): ?>
      <p class="petit doux"><?= e(t('Document actuel : %s (%s), %d opération(s).', $api['spec_titre'] ?: '-', $api['spec_source'] === 'collé' ? t('contenu collé') : $api['spec_source'], count($api['operations']))) ?></p>
      <label class="coche petit"><input type="checkbox" name="recharger" value="1"> <?= e(t('Recharger le document depuis son adresse (vos cases restent cochées pour les opérations qui existent toujours).')) ?></label>
    <?php endif; ?>
    <label><?= e(t('URL de base de l\'API')) ?> <small><?= e(t('Laissez vide pour prendre celle du Swagger.')) ?></small>
      <input type="url" name="base_url" placeholder="https://api.exemple.com/v1" value="<?= $v('base_url') ?>"></label>
  </section>

  <section class="carte pile">
    <h2><?= e(t('3. L\'authentification')) ?></h2>
    <div class="deux">
      <label><?= e(t('Méthode')) ?> <select name="auth_type" id="auth_type">
        <?php foreach (WSM_AI_API_AUTH as $k => $l): ?><option value="<?= e($k) ?>"<?= $auth === $k ? ' selected' : '' ?>><?= e(t($l)) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= e(t('Nom de l\'en-tête ou du paramètre')) ?> <small><?= e(t('Pour « clé dans un en-tête » ou « dans l\'adresse » : X-API-Key, api_key…')) ?></small>
        <input type="text" name="auth_nom" maxlength="100" pattern="[A-Za-z0-9_.\-]{1,100}" value="<?= $v('auth_nom') ?>"></label>
    </div>
    <label><?= e(t('Jeton / clé d\'API')) ?> <small><?= $auth === 'basic' ? e(t('Écrivez identifiant:motdepasse.')) . ' ' : '' ?><?= e(t('Créez-le dans votre outil avec les seuls droits nécessaires.')) ?></small>
      <input type="password" name="secret" autocomplete="new-password" spellcheck="false"
        placeholder="<?= e($api && $api['a_secret'] ? t('Enregistré (%s) : laissez vide pour le garder', $api['secret_fin']) : t('Collez le jeton')) ?>"></label>
    <p class="petit doux"><?= e(t('Chiffré sur le serveur, jamais réaffiché ni transmis aux agents.')) ?></p>
  </section>

  <section class="carte pile">
    <h2><?= e(t('4. Ce que les agents peuvent faire')) ?></h2>
    <fieldset><legend><?= e(t('Agents autorisés')) ?></legend>
      <label class="coche"><input type="checkbox" name="tous" value="1"<?= $ouvTous ? ' checked' : '' ?>> <?= e(t('Tous les agents (y compris ceux ajoutés plus tard)')) ?></label>
      <div class="grille-cases">
      <?php foreach ($postes as $p): ?><label class="coche"><input type="checkbox" name="postes[]" value="<?= (int) $p['id'] ?>"<?= !$ouvTous && in_array((int) $p['id'], $ouvIds, true) ? ' checked' : '' ?>> <?= e($p['agent']['nom']) ?></label><?php endforeach; ?>
      </div>
    </fieldset>
    <label class="coche"><input type="checkbox" name="masquer" value="1"<?= ($api === null || !empty($api['masquer'])) ? ' checked' : '' ?>>
      <?= e(t('Masquer les données personnelles des réponses avant de les transmettre au moteur IA (recommandé).')) ?></label>
    <?php if ($api && $api['operations']): ?>
      <input type="hidden" name="ops_form" value="1">
      <p class="petit"><?= th('Cochez les opérations permises. %s faite par l\'agent seul · %s proposée, exécutée seulement après validation.', tr_html(tr_tag(t('Lecture'), 'ok')), tr_html(tr_tag(t('Écriture'), 'warn'))) ?></p>
      <div class="ops">
        <div class="ops-actions petit"><button type="button" class="lien" data-cocher="lecture"><?= e(t('Toutes les lectures')) ?></button> · <button type="button" class="lien" data-cocher="tout"><?= e(t('Tout')) ?></button> · <button type="button" class="lien" data-cocher="rien"><?= e(t('Rien')) ?></button></div>
        <table class="rwd ops-table"><thead><tr><th></th><th><?= e(t('Méthode')) ?></th><th><?= e(t('Chemin')) ?></th><th><?= e(t('Description')) ?></th><th><?= e(t('Type')) ?></th></tr></thead><tbody>
        <?php foreach ($api['operations'] as $o): $act = in_array($o['id'], $api['actives'], true); ?>
          <tr class="<?= $o['pris_en_charge'] ? '' : 'indispo' ?>">
            <td><input type="checkbox" name="ops[]" value="<?= e($o['id']) ?>" data-lecture="<?= $o['lecture'] ? 1 : 0 ?>" aria-label="<?= e($o['id']) ?>"<?= $act ? ' checked' : '' ?><?= $o['pris_en_charge'] ? '' : ' disabled' ?>></td>
            <td data-l="<?= e(t('Méthode')) ?>"><span class="mono meth <?= e(strtolower($o['methode'])) ?>"><?= e($o['methode']) ?></span></td>
            <td data-l="<?= e(t('Chemin')) ?>" class="mono"><?= e($o['chemin']) ?></td>
            <td data-l="<?= e(t('Description')) ?>"><?= e($o['resume'] ?: $o['id']) ?><?= $o['pris_en_charge'] ? '' : ' <small class="doux">' . e(t('(format non pris en charge : envoi de fichiers)')) . '</small>' ?></td>
            <td data-l="<?= e(t('Type')) ?>"><?= $o['lecture'] ? tr_tag(t('Lecture'), 'ok') : tr_tag(t('Écriture'), 'warn') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table>
      </div>
      <?php if ($testables): ?>
      <label><?= e(t('Opération utilisée pour le test')) ?> <small><?= e(t('Une lecture sans paramètre obligatoire.')) ?></small>
        <select name="test_operation"><?php foreach ($testables as $o): ?><option value="<?= e($o['id']) ?>"<?= $api['test_operation'] === $o['id'] ? ' selected' : '' ?>><?= e($o['methode'] . ' ' . $o['chemin']) ?></option><?php endforeach; ?></select></label>
      <?php endif; ?>
    <?php else: ?>
      <p class="petit doux"><?= th('À l\'enregistrement, toutes les <b>lectures</b> sont permises et aucune écriture : vous choisirez ensuite, opération par opération.') ?></p>
    <?php endif; ?>
  </section>

  <div class="actions">
    <button class="btn primaire" name="enregistrer" value="1" type="submit"><?= e($api ? t('Enregistrer et tester') : t('Ajouter et tester')) ?></button>
    <a class="btn" href="<?= e(tr_url('connexions')) ?>"><?= e(t('Annuler')) ?></a>
  </div>
</form>
<?php if ($api): ?>
<section class="carte zone-danger">
  <h2><?= e(t('Déconnecter cette API')) ?></h2>
  <p class="petit"><?= e(t('Le jeton est effacé de Trooper et les agents ne l\'appellent plus. Les données de votre outil ne sont pas touchées ; révoquez aussi le jeton chez le fournisseur.')) ?></p>
  <form method="post" onsubmit="return confirm(<?= e(json_encode(t('Déconnecter cette API et effacer son jeton ?'), JSON_UNESCAPED_UNICODE)) ?>)"><?= tr_csrf_field() ?>
    <button class="btn danger" name="supprimer" value="<?= (int) $api['id'] ?>" type="submit"><?= e(t('Déconnecter et effacer le jeton')) ?></button></form>
</section>
<?php endif; ?>
<script>
document.querySelectorAll('[data-cocher]').forEach(function (b) {
  b.addEventListener('click', function () {
    var m = b.getAttribute('data-cocher');
    document.querySelectorAll('input[name="ops[]"]:not([disabled])').forEach(function (c) {
      c.checked = m === 'tout' || (m === 'lecture' && c.getAttribute('data-lecture') === '1');
    });
  });
});
</script>
<?php endif;
tr_foot();
