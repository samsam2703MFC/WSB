<?php
// Étape 3 — Donner des connaissances : vérifier, masquer, puis seulement enregistrer (spec §6, §13).
defined('TROOPER') || exit;
$f = $ctx['firma']; $m = $ctx['membre'];
$admin = tr_admin($ctx);
$postes = wsm_ai_postes($pdo, (int) $f['id'], $m);
$posteSel = (int) ($_POST['poste_id'] ?? $_GET['poste'] ?? 0);
$types = ['texte' => t('Texte libre'), 'faq' => t('FAQ'), 'tarifs' => t('Tarifs'), 'procedure' => t('Procédure'), 'charte' => t('Charte / ton'), 'catalogue' => t('Catalogue'),
          'export' => t('Export de données'), 'modele' => t('Modèle de document'), 'autre' => t('Autre')];
$apercu = null; $texte = '';
if (tr_post()) {
    if (!$admin) tr_aller('connaissances', [], t('Seuls les administrateurs ajoutent des connaissances.'), 'err');
    if (isset($_POST['supprimer'])) {
        [$ok, $msg] = wsm_ai_source_supprimer($pdo, $f, $m, (int) $_POST['supprimer']);
        tr_aller('connaissances', [], $msg, $ok ? 'ok' : 'err');
    }
    $texte = (string) ($_POST['texte'] ?? '');
    // Un fichier texte remplace la saisie. PDF et Word : collez leur texte (pas d'extracteur tiers : rien ne sort du serveur).
    if (!empty($_FILES['fichier']['tmp_name']) && is_uploaded_file($_FILES['fichier']['tmp_name'])) {
        $ext = strtolower(pathinfo((string) $_FILES['fichier']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['txt', 'md', 'csv', 'json', 'tsv', 'html', 'htm'], true)) {
            tr_flash(t('Formats lus directement : .txt, .md, .csv, .tsv, .json, .html. Pour un PDF ou un document Word, copiez-collez son texte.'), 'err');
        } elseif ((int) $_FILES['fichier']['size'] > 2 * 1024 * 1024) {
            tr_flash(t('Fichier trop volumineux (2 Mo au plus) : découpez-le.'), 'err');
        } else {
            $brut = (string) file_get_contents($_FILES['fichier']['tmp_name']);
            if (!mb_check_encoding($brut, 'UTF-8')) $brut = mb_convert_encoding($brut, 'UTF-8', 'Windows-1252');
            $texte = in_array($ext, ['html', 'htm'], true) ? trim(html_entity_decode(strip_tags($brut), ENT_QUOTES, 'UTF-8')) : $brut;
            if (trim((string) ($_POST['titre'] ?? '')) === '') $_POST['titre'] = pathinfo((string) $_FILES['fichier']['name'], PATHINFO_FILENAME);
        }
        @unlink($_FILES['fichier']['tmp_name']);
    }
    if (isset($_POST['confirmer']) && trim($texte) !== '') {
        $trait = (string) ($_POST['traitement'] ?? 'masquer');
        if ($trait === 'reelles' && empty($_POST['assume'])) { tr_flash(t('Cochez la case pour confirmer l\'usage de données réelles non masquées.'), 'err'); }
        else {
            [$ok, $msg] = wsm_ai_source_ajouter($pdo, $f, $m, $posteSel, (string) ($_POST['titre'] ?? ''), (string) ($_POST['type'] ?? 'texte'), $texte, $trait);
            if ($ok) tr_aller('connaissances', $posteSel ? ['poste' => $posteSel] : [], $msg);
            tr_flash($msg, 'err');
        }
    }
    if (trim($texte) !== '') $apercu = wsm_ai_pii_analyser($texte);
}
$sources = wsm_ai_sources($pdo, (int) $f['id'], $m);
$noms = [0 => t('Toute l\'entreprise')];
foreach ($postes as $p) $noms[(int) $p['id']] = $p['agent']['nom'];
$auteurs = array_column(wsm_ai_membres($pdo, (int) $f['id']), 'email', 'id');
tr_head(t('Connaissances'), $ctx, 'connaissances');
?>
<h1><?= e(t('Connaissances')) ?></h1>
<p class="intro"><?= e(t('Vos agents répondent à partir de ces documents et les citent. Les importer n\'entraîne aucun modèle. Avant tout enregistrement, Trooper cherche les données sensibles (e-mails, téléphones, IBAN, cartes, identifiants, mots de passe, clés d\'API) et vous montre ce qu\'il masque. La détection aide à la relecture ; elle n\'est pas exhaustive.')) ?></p>

<?php if ($admin): ?>
<section class="carte">
  <h2><?= e($apercu ? t('Vérifier avant d\'enregistrer') : t('Ajouter un document')) ?></h2>
  <form method="post" enctype="multipart/form-data" class="pile"><?= tr_csrf_field() ?>
    <div class="trois">
      <label><?= e(t('Titre')) ?> <input type="text" name="titre" required maxlength="200" value="<?= tr_val('titre') ?>"></label>
      <label><?= e(t('Type')) ?> <select name="type"><?php foreach ($types as $k => $l): ?><option value="<?= $k ?>"<?= ($_POST['type'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('Pour')) ?> <select name="poste_id"><?php foreach ($noms as $id => $l): ?><option value="<?= $id ?>"<?= $posteSel === $id ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
    </div>
    <label><?= e(t('Texte')) ?> <small><?= e(t('Collez le contenu (FAQ, grille tarifaire, procédure…), ou joignez un fichier texte ci-dessous.')) ?></small>
      <textarea name="texte" rows="<?= $apercu ? 6 : 10 ?>" maxlength="200000"><?= e($texte) ?></textarea></label>
    <label><?= e(t('Fichier')) ?> <small><?= e(t('.txt, .md, .csv, .tsv, .json, .html : 2 Mo au plus')) ?></small><input type="file" name="fichier" accept=".txt,.md,.csv,.tsv,.json,.html,.htm"></label>
    <?php if ($apercu): ?>
      <div class="encadre">
        <?php if ($apercu['trouves']): ?>
          <p><b><?= e(t('Repéré :')) ?></b> <?= e(implode(' · ', array_map(fn($k, $v) => "$v × " . strtolower($k), array_keys($apercu['trouves']), $apercu['trouves']))) ?></p>
          <table class="mini"><thead><tr><th><?= e(t('Libellé')) ?></th><th><?= e(t('Valeur (abrégée)')) ?></th></tr></thead><tbody>
          <?php foreach (array_slice($apercu['exemples'], 0, 12) as [$lib, $ex]): ?><tr><td class="mono"><?= e($lib) ?></td><td><?= e($ex) ?></td></tr><?php endforeach; ?>
          </tbody></table>
        <?php else: ?><p><?= e(t('Aucune donnée sensible repérée.')) ?></p><?php endif; ?>
        <?php if ($apercu['rh']): ?><p class="attention"><?= e(t('Mentions RH sensibles signalées (non masquées) : %s. Retirez-les si elles ne sont pas nécessaires.', implode(', ', $apercu['rh']))) ?></p><?php endif; ?>
        <details><summary><?= e(t('Aperçu de la version masquée')) ?></summary><pre class="apercu"><?= e(mb_substr($apercu['masque'], 0, 3000)) ?><?= mb_strlen($apercu['masque']) > 3000 ? "\n…" : '' ?></pre></details>
      </div>
      <fieldset class="radios"><legend><?= e(t('Ce que vous enregistrez')) ?></legend>
        <label class="coche"><input type="radio" name="traitement" value="masquer" checked> <?= th('<b>Version masquée</b> : recommandé. Seule la version nettoyée est conservée ; l\'original n\'est gardé nulle part.') ?></label>
        <label class="coche"><input type="radio" name="traitement" value="fictives"> <?= th('<b>Données fictives</b> : un jeu de démonstration (supprimable d\'un clic dans Confidentialité).') ?></label>
        <label class="coche"><input type="radio" name="traitement" value="reelles"> <?= th('<b>Données réelles</b>, telles quelles (les mots de passe et clés restent masqués).') ?></label>
        <label class="coche petit"><input type="checkbox" name="assume" value="1"> <?= e(t('Je confirme que ces données réelles peuvent être utilisées par les agents.')) ?></label>
      </fieldset>
      <div class="actions"><button class="btn primaire" name="confirmer" value="1" type="submit"><?= e(t('Enregistrer ce document')) ?></button>
        <button class="btn" name="analyser" value="1" type="submit"><?= e(t('Analyser à nouveau')) ?></button></div>
    <?php else: ?>
      <div><button class="btn primaire" name="analyser" value="1" type="submit"><?= e(t('Vérifier les données sensibles')) ?></button></div>
    <?php endif; ?>
  </form>
</section>
<?php endif; ?>

<section class="carte">
  <h2><?= e(t('Vos documents')) ?></h2>
  <?php if (!$sources): ?><?= tr_vide(t('Aucun document'), t('Ajoutez une FAQ, vos tarifs ou une procédure : vos agents répondront à partir d\'eux.')) ?>
  <?php else: ?>
  <table class="rwd"><thead><tr><th><?= e(t('Document')) ?></th><th><?= e(t('Pour')) ?></th><th><?= e(t('Données')) ?></th><th><?= e(t('État')) ?></th><th><?= e(t('Ajouté')) ?></th><?php if ($admin): ?><th></th><?php endif; ?></tr></thead><tbody>
  <?php foreach ($sources as $s): $pii = json_decode((string) $s['pii_json'], true) ?: []; ?>
    <tr>
      <td data-l="<?= e(t('Document')) ?>"><b>S<?= (int) $s['id'] ?> · <?= e($s['titre']) ?></b><br><small class="doux"><?= e($types[$s['type']] ?? $s['type']) ?> · <?= e(t('%s caractères', number_format((int) $s['taille'], 0, ',', ' '))) ?>
        <?= !empty($pii['trouves']) ? ' · ' . e(t('%d masquage(s)', array_sum($pii['trouves']))) : '' ?></small></td>
      <td data-l="<?= e(t('Pour')) ?>"><?= e($noms[(int) $s['poste_id']] ?? t('Agent retiré')) ?></td>
      <td data-l="<?= e(t('Données')) ?>"><?= tr_tag(t(WSM_AI_SOURCES_DONNEES[$s['donnees']] ?? $s['donnees']), $s['donnees'] === 'reelles' ? 'warn' : ($s['donnees'] === 'fictives' ? 'info' : 'ok')) ?></td>
      <td data-l="<?= e(t('État')) ?>"><?= $s['statut'] === 'pret' ? tr_tag(t('Prêt'), 'ok') : tr_tag($s['statut'], 'err') ?></td>
      <td data-l="<?= e(t('Ajouté')) ?>"><?= e(tr_date($s['created_at'], $f)) ?><br><small class="doux"><?= e($auteurs[(int) $s['membre_id']] ?? '') ?></small></td>
      <?php if ($admin): ?><td><form method="post" onsubmit="return confirm('<?= e(addslashes(t('Supprimer ce document ? Les agents ne pourront plus s\'en servir.'))) ?>')"><?= tr_csrf_field() ?>
        <button class="lien danger" name="supprimer" value="<?= (int) $s['id'] ?>" type="submit"><?= e(t('Supprimer')) ?></button></form></td><?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</section>
<?php tr_foot();
