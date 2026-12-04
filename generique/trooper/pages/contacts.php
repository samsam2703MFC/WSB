<?php
// Les contacts SMS : les personnes qui ont accepté de recevoir les SMS de l'entreprise (le commercial n'écrit qu'à elles).
// Les droits et l'accord se jouent dans agenci_sms_commercial.php ; la page ne montre que ce qui serait accepté.
// Le code STOP d'un contact n'est jamais affiché : il n'existe que dans le SMS.
defined('TROOPER') || exit;
$f = $ctx['firma']; $m = $ctx['membre'];
if (!$m || !wsm_ai_smsc_peut($pdo, $f, $m)) tr_aller('accueil', [], t('Cette page est réservée aux administrateurs et aux utilisateurs de l\'agent commercial.'), 'err');
$admin = tr_admin($ctx);
$sources = ['formulaire' => t('Formulaire'), 'magasin' => t('En magasin'), 'autre' => t('Autre')];

if (tr_post()) {
    if (isset($_POST['desinscrire'])) {
        [$ok, $msg] = wsm_ai_smsc_desinscrire($pdo, $f, $m, (int) $_POST['desinscrire']);
        tr_aller('contacts', [], $msg, $ok ? 'ok' : 'err');
    }
    if (isset($_POST['effacer'])) {
        [$ok, $msg] = wsm_ai_smsc_effacer($pdo, $f, $m, (int) $_POST['effacer']);
        tr_aller('contacts', [], $msg, $ok ? 'ok' : 'err');
    }
    [$ok, $msg] = wsm_ai_smsc_enregistrer($pdo, $f, $m, [
        'nom' => tr_champ('nom'), 'telephone' => tr_champ('telephone'), 'langue' => tr_champ('langue'),
        'magasin_id' => (int) tr_champ('magasin'), 'source' => tr_champ('source'),
        'accord' => isset($_POST['accord']), 'reinscrire' => isset($_POST['reinscrire']),
        'langue_interface' => wsm_ai_langue(),
    ]);
    if ($ok) tr_aller('contacts', [], $msg);
    tr_flash($msg, 'err');
}
$contacts = wsm_ai_smsc_contacts($pdo, (int) $f['id']);
$magasins = wsm_ai_magasins($pdo, $f);
$langueDef = tr_champ('langue') !== '' ? tr_champ('langue') : (string) ($f['langue'] ?? 'fr');
$sourceDef = tr_champ('source') !== '' ? tr_champ('source') : 'formulaire';
$magasinDef = (int) tr_champ('magasin');

tr_head(t('Contacts SMS'), $ctx, 'contacts');
?>
<h1><?= e(t('Contacts SMS')) ?></h1>
<p class="intro"><?= e(t('Les personnes qui ont accepté de recevoir les SMS de votre entreprise. L\'agent commercial ne peut écrire qu\'à elles, et chaque SMS se termine par un lien STOP.')) ?></p>
<?php if (!$contacts): ?>
  <?= tr_vide(t('Aucun contact'), t('Ajoutez votre premier contact ci-dessous.')) ?>
<?php else: ?>
<section class="carte">
  <table class="rwd contacts"><thead><tr><th><?= e(t('Nom')) ?></th><th><?= e(t('Téléphone')) ?></th><th><?= e(t('Magasin')) ?></th><th><?= e(t('Langue')) ?></th><th><?= e(t('Accord')) ?></th><th><?= e(t('État')) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($contacts as $c): $id = (int) $c['id']; $actif = empty($c['desinscrit_at']); ?>
    <tr id="contact-<?= $id ?>">
      <td data-l="<?= e(t('Nom')) ?>"><b><?= e($c['nom']) ?></b><br><small class="doux"><?= e($sources[$c['source']] ?? $c['source']) ?></small></td>
      <td data-l="<?= e(t('Téléphone')) ?>"><?= e(wsm_ai_tel_masque((string) $c['telephone'])) ?></td>
      <td data-l="<?= e(t('Magasin')) ?>"><?= $c['magasin_nom'] !== '' ? e($c['magasin_nom']) : '<span class="doux">-</span>' ?></td>
      <td data-l="<?= e(t('Langue')) ?>"><?= e(WSM_AI_LANGUES[$c['langue']] ?? $c['langue']) ?></td>
      <td data-l="<?= e(t('Accord')) ?>" class="petit"><?= e(tr_date($c['accord_at'], $f)) ?><br><small class="doux"><?= e($c['accord_par']) ?></small></td>
      <td data-l="<?= e(t('État')) ?>"><?= $actif ? tr_tag(t('Actif'), 'ok') : tr_tag(t('Désinscrit le %s', tr_date($c['desinscrit_at'], $f)), 'err') ?></td>
      <td><form method="post" class="actions"><?= tr_csrf_field() ?>
        <?php if ($actif): ?><button class="lien" name="desinscrire" value="<?= $id ?>" type="submit" onclick="return confirm(<?= e(json_encode(t('Désinscrire %s ?', $c['nom']), JSON_UNESCAPED_UNICODE)) ?>)"><?= e(t('Désinscrire')) ?></button><?php endif; ?>
        <?php if ($admin): ?><button class="lien danger" name="effacer" value="<?= $id ?>" type="submit" onclick="return confirm(<?= e(json_encode(t('Effacer %s ?', $c['nom']), JSON_UNESCAPED_UNICODE)) ?>)"><?= e(t('Effacer')) ?></button><?php endif; ?></form></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table>
</section>
<?php endif; ?>
<section class="carte">
  <h2><?= e(t('Ajouter un contact')) ?></h2>
  <form method="post" class="pile"><?= tr_csrf_field() ?>
    <div class="deux">
      <label><?= e(t('Nom')) ?> <input type="text" name="nom" maxlength="80" required value="<?= tr_val('nom') ?>"></label>
      <label><?= e(t('Téléphone')) ?> <input type="tel" name="telephone" maxlength="30" required autocomplete="off" inputmode="tel" value="<?= tr_val('telephone') ?>"></label>
    </div>
    <div class="trois">
      <label><?= e(t('Langue du contact')) ?> <select name="langue">
        <?php foreach (WSM_AI_LANGUES as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === $langueDef ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= e(t('Magasin')) ?> <select name="magasin">
        <option value="0"><?= e(t('Aucun')) ?></option>
        <?php foreach ($magasins as $x): ?><option value="<?= (int) $x['id'] ?>"<?= (int) $x['id'] === $magasinDef ? ' selected' : '' ?>><?= e($x['nom']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= e(t('Source de l\'accord')) ?> <select name="source">
        <?php foreach ($sources as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === $sourceDef ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select></label>
    </div>
    <label class="case"><input type="checkbox" name="accord" value="1" required> <?= e(t('Ce contact a accepté de recevoir nos SMS')) ?></label>
    <label class="case"><input type="checkbox" name="reinscrire" value="1"> <?= e(t('Nouvel accord explicite')) ?></label>
    <p class="doux petit"><?= e(t('Cochez « Nouvel accord explicite » seulement pour réinscrire une personne qui s\'était désinscrite et qui vient de vous redonner son accord.')) ?></p>
    <div class="actions"><button class="btn primaire" type="submit"><?= e(t('Ajouter le contact')) ?></button></div>
  </form>
</section>
<?php tr_foot();
