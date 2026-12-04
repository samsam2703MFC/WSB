<?php
// Une tâche : la demande, le résultat et ses références, ce qui manque, et l'action proposée,
// avec la validation (approuver, corriger, refuser). Les appels d'API proposés se corrigent en JSON ;
// les SMS du commercial et les posts Facebook se cochent un par un (le texte d'un SMS se corrige tel quel).
defined('TROOPER') || exit;
$f = $ctx['firma']; $m = $ctx['membre'];
$t = wsm_ai_tache($pdo, (int) $f['id'], (int) ($_GET['id'] ?? 0));
$p = $t ? wsm_ai_poste($pdo, (int) $f['id'], (int) $t['poste_id']) : null;
if (!$t || !$p || !wsm_ai_peut($m, 'utiliser', $p)) tr_aller('taches', [], t('Tâche introuvable.'), 'err');
$peutValider = wsm_ai_peut($m, 'valider', $p);

if (tr_post()) {
    $q = ['id' => $t['id']];
    if (isset($_POST['decision'])) {
        // Posts Facebook ou SMS du commercial : les cases décochées n'envoient rien, donc « aucune case » = [] (jamais null, qui voudrait dire « tout »).
        $nbAppels = count((array) (($t['action'] ?? [])['appels'] ?? []));
        $aCases = (bool) array_filter((array) (($t['action'] ?? [])['appels'] ?? []), fn($x) => wsm_ai_appel_interne($x, 'fb_supprimer') || wsm_ai_appel_interne($x, 'sms_envoyer'));
        $retenus = $aCases ? wsm_ai_fb_retenus_lire($_POST['retenus'] ?? [], $nbAppels) : null;
        [$ok, $msg] = wsm_ai_valider($pdo, $f, $m, (int) $t['id'], (string) $_POST['decision'], (string) ($_POST['contenu'] ?? ''),
                                     (string) ($_POST['commentaire'] ?? ''), array_map('strval', (array) ($_POST['args'] ?? [])), $retenus);
        tr_aller('tache', $q, $msg, $ok ? 'ok' : 'err');
    }
    if (isset($_POST['relancer']) && in_array($t['statut'], ['echouee', 'annulee'], true)) {
        // envoyer-sms : la relance reprend les contacts choisis (relus et revérifiés par wsm_ai_tache_creer).
        [$ok, $msg, $id] = wsm_ai_tache_creer($pdo, $f, $p, $m, (string) $t['fonction'], (string) $t['demande'], ['test' => (bool) $t['test'], 'contacts' => wsm_ai_smsc_params_contacts($t)]);
        if (!$ok) tr_aller('tache', $q, $msg, 'err');
        tr_flash(t('Tâche relancée.'));
        tr_executer_puis($id, 'tache', ['id' => $id]);
    }
}
$fn = null;
foreach ((array) ($p['def']['fonctions'] ?? []) as $x) if ($x['id'] === $t['fonction']) $fn = $x;
$a = $t['action'] ?? null;
$appels = (array) ($a['appels'] ?? []);
$sources = [];
foreach ($t['references'] as $r) { $s = wsm_ai_source($pdo, (int) $f['id'], (int) substr((string) $r, 1)); $sources[$r] = $s ? $s['titre'] : t('document supprimé depuis'); }
$enCours = $t['statut'] === 'en_cours';
// La signature des e-mails sortants (spec §5.4) : pour une fonction « messagerie » en attente de validation, chaque e-mail
// proposé où elle manque (ou s'il n'y en a aucune) est signalé au-dessus de son texte. Rien n'est jamais ajouté en silence.
$verifSignature = ($fn['connexion'] ?? null) === 'messagerie' && $t['action_statut'] === 'a_valider';
$signature = $verifSignature ? wsm_ai_signature($pdo, $f, $p) : '';
$sigManque = fn(array $appel): bool => $verifSignature && wsm_ai_signature_manque($signature, $appel);
$avisSignature = '<p class="bandeau attention signature-manque">' . e(t('La signature manque dans cet e-mail.')) . '</p>';
tr_head(t('Tâche #%d', $t['id']), $ctx, 'taches', $enCours ? ['refresh' => 3] : []);
?>
<p class="fil"><a href="<?= e(tr_url('taches')) ?>"><?= e(t('Tâches')) ?></a> › <a href="<?= e(tr_url('agent', ['id' => $p['id']])) ?>"><?= e($p['agent']['nom']) ?></a> › #<?= (int) $t['id'] ?></p>
<div class="titre-ligne"><h1><?= e($fn['nom'] ?? $t['fonction']) ?></h1><?= tr_statut_tache($t['statut']) ?>
  <?= $t['mode'] === 'demo' ? tr_tag(t('Démonstration'), 'info') : tr_tag(t('Réel')) ?><?= $t['test'] ? tr_tag(t('Test : actions en aperçu'), 'info') : '' ?></div>

<div class="colonnes">
<div>
<?php if ($enCours): ?>
  <section class="carte attente"><div class="sablier" aria-hidden="true"></div><p><b><?= e(t('%s travaille…', $p['agent']['nom'])) ?></b><br>
    <span class="doux petit"><?= e(t('Cette page se met à jour toute seule.')) ?></span></p></section>
<?php elseif (in_array($t['statut'], ['echouee', 'annulee'], true)): ?>
  <section class="carte zone-danger"><h2><?= e($t['statut'] === 'echouee' ? t('La tâche a échoué') : t('La tâche a été annulée')) ?></h2>
    <p><?= e($t['erreur'] !== '' ? tr_message_stocke((string) $t['erreur']) : t('Aucune précision.')) ?></p>
    <?php if ($et = wsm_ai_poste_etat($pdo, $f, $p)): if ($et['code'] === 'actif' || ($t['test'] && tr_admin($ctx))): ?>
      <form method="post"><?= tr_csrf_field() ?><button class="btn" name="relancer" value="1" type="submit"><?= e(t('Relancer la même demande')) ?></button></form>
    <?php endif; endif; ?>
  </section>
<?php endif; ?>

<?php if ($t['resultat'] !== ''): ?>
<section class="carte resultat">
  <h2><?= e(t('Résultat')) ?></h2>
  <div class="md"><?= tr_md((string) $t['resultat']) ?></div>
  <?php if ($sources): ?><p class="refs petit"><b><?= e(t('Sources :')) ?></b> <?php foreach ($sources as $r => $ti): ?><span class="ref"><?= e($r) ?> · <?= e($ti) ?></span> <?php endforeach; ?></p><?php endif; ?>
  <?php if ($t['manque']): ?><div class="encadre petit"><?= th('<b>Ce qui manquait pour aller plus loin</b> : l\'agent ne l\'a pas inventé :') ?>
    <ul><?php foreach ($t['manque'] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul>
    <?php if (tr_admin($ctx)): ?><a href="<?= e(tr_url('connaissances', ['poste' => $p['id']])) ?>"><?= e(t('Ajouter un document')) ?></a><?php endif; ?></div><?php endif; ?>
</section>
<?php endif; ?>

<?php if ($a && ($a['contenu'] ?? '') !== '' || $appels): ?>
<section class="carte action" id="action">
  <div class="entete-carte"><h2><?= e(t('Action proposée')) ?></h2><?= tr_tag(t(TR_ACTIONS[$t['action_statut']] ?? ($t['action_statut'] ?: '-')), in_array($t['action_statut'], ['executee', 'a_envoyer_par_vous'], true) ? 'ok' : ($t['action_statut'] === 'a_valider' ? 'warn' : '')) ?></div>
  <?php $valider = $t['action_statut'] === 'a_valider' && $peutValider; ?>
  <?php if ($valider): ?><form method="post" class="pile"><?= tr_csrf_field() ?><?php endif; ?>
  <?php if (($a['contenu'] ?? '') !== ''): ?>
    <dl class="dates petit">
      <dt><?= e(t('Type')) ?></dt><dd><?= e($a['type'] ?? '') ?></dd>
      <?php if (($a['destinataire'] ?? '') !== ''): ?><dt><?= e(t('Destinataire')) ?></dt><dd><?= e($a['destinataire']) ?></dd><?php endif; ?>
      <?php if (($a['objet'] ?? '') !== ''): ?><dt><?= e(t('Objet')) ?></dt><dd><?= e($a['objet']) ?></dd><?php endif; ?>
    </dl>
    <?= ($a['type'] ?? '') === 'email' && $sigManque(['args' => ['contenu' => (string) $a['contenu']]]) ? $avisSignature : '' ?>
    <?php if ($valider): ?>
      <label><?= e(t('Contenu : corrigez-le si besoin')) ?> <textarea name="contenu" rows="10"><?= e((string) $a['contenu']) ?></textarea></label>
    <?php else: ?>
      <pre class="contenu" id="contenu"><?= e((string) $a['contenu']) ?></pre>
      <?php if ($t['action_statut'] === 'a_envoyer_par_vous'): ?><p class="petit"><?= e(t('Aucune API n\'est branchée pour cet envoi : copiez ce texte et envoyez-le vous-même.')) ?>
        <button type="button" class="btn" onclick="navigator.clipboard.writeText(document.getElementById('contenu').innerText);this.textContent=<?= e(json_encode(t('Copié'), JSON_UNESCAPED_UNICODE)) ?>"><?= e(t('Copier')) ?></button></p><?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>

  <?php if ($appels): ?>
    <?php // Appels internes (api_id 0) seulement : une opération d'une API du client au même nom reste un appel d'API.
          $queFb = !array_filter($appels, fn($x) => !wsm_ai_appel_interne($x, 'fb_supprimer'));
          $queSms = !array_filter($appels, fn($x) => !wsm_ai_appel_interne($x, 'sms_envoyer')); ?>
    <h3><?= e($queFb ? t('Posts à supprimer') : ($queSms ? t('SMS à envoyer') : t('Appels à vos API'))) ?></h3>
    <?php if (array_filter($appels, fn($x) => wsm_ai_appel_interne($x, 'fb_supprimer'))): ?><p class="petit"><b><?= e(t('La suppression sur Facebook est définitive.')) ?></b></p><?php endif; ?>
    <?php if (array_filter($appels, fn($x) => wsm_ai_appel_interne($x, 'sms_envoyer'))): ?><p class="petit"><b><?= e(t('Le SMS part au nom de %s. Un lien STOP est ajouté à la fin.', wsm_ai_smsc_expediteur($f))) ?></b></p><?php endif; ?>
    <?php if ($queSms): if ($t['action_statut'] === 'a_valider'): ?><p class="petit doux"><?= e(t('Rien n\'a été envoyé. Les SMS partent seulement si vous approuvez, et seulement ceux qui sont cochés.')) ?></p><?php endif; else: ?>
    <p class="petit doux"><?= e($queFb ? t('Rien n\'a été supprimé. La suppression part seulement si vous approuvez, et seulement pour les posts cochés.') : t('Rien n\'a été envoyé. Ces écritures partent seulement si vous approuvez, et seulement si l\'API et l\'opération sont toujours connectées et permises.')) ?></p>
    <?php endif; ?>
    <?php foreach ($appels as $i => $ap): if (wsm_ai_appel_interne($ap, 'fb_supprimer')): $lien = wsm_ai_fb_lien_sur((string) ($ap['args']['lien'] ?? '')); ?>
      <div class="appel">
        <p><b><?= e($ap['api']) ?></b></p>
        <?php if ($lien !== ''): ?><p><a href="<?= e($lien) ?>" rel="noopener" target="_blank"><?= e(t('Voir le post')) ?></a></p><?php endif; ?>
        <p class="petit"><?= e((string) ($ap['args']['extrait'] ?? '')) ?></p>
        <?php if (!empty($ap['args']['ecarts'])): ?><ul class="petit"><?php foreach ((array) $ap['args']['ecarts'] as $ec): ?><li><?= e((string) $ec) ?></li><?php endforeach; ?></ul><?php endif; ?>
        <?php if ($valider): ?><label><input type="checkbox" name="retenus[]" value="<?= (int) $i ?>" checked> <?= e(t('Supprimer ce post')) ?></label><?php endif; ?>
        <?php if (isset($a['resultats'][$i])): $r = $a['resultats'][$i]; $etat = (string) ($r['etat'] ?? ($r['ok'] ? 'supprime' : 'echec')); ?>
          <p class="petit"><?= match ($etat) {
              'supprime' => tr_tag(t('Supprimé'), 'ok'),
              'garde' => tr_tag(t('Gardé')),
              'demo' => tr_tag(t('Démonstration'), 'info'),
              'repropose' => tr_tag(t('Reproposé plus tard'), 'warn'),
              default => tr_tag(t('Échec'), 'err'),
          } ?> <span class="doux"><?= e(mb_substr((string) $r['detail'], 0, 300)) ?></span></p>
        <?php endif; ?>
      </div>
    <?php continue; endif; ?>
    <?php if (wsm_ai_appel_interne($ap, 'sms_envoyer')):
        // Le nom et le numéro (masqué) sont lus en base au rendu, jamais dans args ; l'aperçu donne les parties et les crédits.
        $cs = wsm_ai_smsc_contact($pdo, (int) $f['id'], (int) ($ap['args']['contact_id'] ?? 0));
        $txt = (string) ($ap['args']['texte'] ?? '');
        $apc = $cs ? wsm_ai_smsc_apercu($pdo, $cs, $txt) : null; ?>
      <div class="appel">
        <p><b><?= e($cs ? (string) $cs['nom'] : t('Contact effacé')) ?></b><?php if ($cs): ?> <span class="doux mono"><?= e(wsm_ai_tel_masque((string) $cs['telephone'])) ?></span><?php endif; ?>
          <?= !empty($ap['args']['demo']) ? tr_tag(t('Démonstration'), 'info') : '' ?></p>
        <?php if ($valider && (!$cs || !wsm_ai_smsc_envoyable($cs))): ?><p class="petit attention"><?= e(t('Ce contact ne peut plus recevoir de SMS : ce SMS ne partira pas.')) ?></p><?php endif; ?>
        <?php if ($valider): ?>
          <label class="coche"><input type="checkbox" name="retenus[]" value="<?= (int) $i ?>" checked> <?= e(t('Envoyer ce SMS')) ?></label>
          <label><?= e(t('Texte du SMS ({nom} sera remplacé par le nom du contact)')) ?> <textarea name="args[<?= (int) $i ?>]" rows="4"><?= e($txt) ?></textarea></label>
        <?php else: ?>
          <pre class="contenu petit"><?= e($txt) ?></pre>
        <?php endif; ?>
        <?php if ($apc): ?><p class="petit doux"><?= e(t('%s SMS, %s crédit(s)', $apc['parties'], $apc['credits'])) ?><?php if (!$apc['ok']): ?> <span class="attention"><?= e($apc['raison']) ?></span><?php endif; ?></p><?php endif; ?>
        <?php if (isset($a['resultats'][$i])): $r = (array) $a['resultats'][$i]; $etat = (string) ($r['etat'] ?? ''); $detail = (string) ($r['detail'] ?? '');
            // Une ligne d'envoi existe : son état réel fait foi (l'horloge a pu l'envoyer depuis la validation).
            if ((int) ($r['envoi_id'] ?? 0) > 0 && ($lv = wsm_ai_smsc_ligne($pdo, (int) $r['envoi_id'])) && (int) $lv['firma_id'] === (int) $f['id']) {
                $lv = wsm_ai_smsc_etat($lv); $etat = $lv['etat']; $detail = $lv['detail'];
            } ?>
          <p class="petit"><?= match ($etat) {
              'envoye' => tr_tag(t('Envoyé'), 'ok'),
              'attente' => tr_tag(t('En attente'), 'warn') . ' <span class="doux">' . e(mb_substr($detail, 0, 300)) . '</span>',
              'demo' => tr_tag(t('Démonstration'), 'info') . ' <span class="doux">' . e(t('Démonstration : rien n\'a été envoyé.')) . '</span>',
              'garde' => tr_tag(t('Gardé')),
              default => tr_tag(t('Échec'), 'err') . ' <span class="doux">' . e(mb_substr($detail, 0, 300)) . '</span>',
          } ?></p>
        <?php endif; ?>
      </div>
    <?php continue; endif; $restes = wsm_ai_api_libelles_restants($ap['args'] ?? []); ?>
      <div class="appel">
        <?= $sigManque($ap) ? $avisSignature : '' ?>
        <p><span class="mono meth <?= e(strtolower((string) $ap['methode'])) ?>"><?= e($ap['methode']) ?></span> <span class="mono"><?= e($ap['chemin']) ?></span> <small class="doux">· <?= e($ap['api']) ?></small></p>
        <?php if ($valider): ?>
          <label><?= e(t('Arguments (JSON)')) ?> <?php if ($restes): ?><small class="attention"><?= e(t('Remplacez les données masquées %s par les vraies valeurs avant d\'approuver.', implode(', ', $restes))) ?></small><?php endif; ?>
            <textarea name="args[<?= (int) $i ?>]" rows="6" class="mono"><?= e(json_encode($ap['args'] ?? new stdClass(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></textarea></label>
        <?php else: ?>
          <pre class="mono petit"><?= e(json_encode($ap['args'] ?? new stdClass(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
        <?php endif; ?>
        <?php if (isset($a['resultats'][$i])): $r = $a['resultats'][$i]; ?>
          <p class="petit"><?= $r['ok'] ? tr_tag(t('Exécuté · %s', $r['code']), 'ok') : tr_tag($r['code'] ? t('Échec · %s', $r['code']) : t('Échec'), 'err') ?> <span class="doux"><?= e(mb_substr((string) $r['detail'], 0, 300)) ?></span></p>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php if ($valider): ?>
    <label><?= e(t('Commentaire (facultatif)')) ?> <input type="text" name="commentaire" maxlength="500"></label>
    <div class="actions"><button class="btn primaire" name="decision" value="approuver" type="submit"><?= e($appels ? ($queSms ? t('Approuver et envoyer') : t('Approuver et exécuter')) : t('Approuver')) ?></button>
      <button class="btn danger" name="decision" value="refuser" type="submit"><?= e(t('Refuser')) ?></button></div>
  </form>
  <?php elseif ($t['action_statut'] === 'a_valider'): ?>
    <p class="petit doux"><?= e(t('En attente d\'une personne habilitée à valider pour cet agent.')) ?></p>
  <?php endif; ?>
</section>
<?php endif; ?>
</div>
<aside>
<section class="carte petit">
  <h2><?= e(t('Demande')) ?></h2>
  <p class="demande"><?= nl2br(e((string) $t['demande'])) ?></p>
  <?php if ((int) $t['masques'] > 0): ?><p class="doux"><?= e(t('%d donnée(s) sensible(s) masquée(s) avant envoi.', (int) $t['masques'])) ?></p><?php endif; ?>
</section>
<?php if (!empty($a['trace'])): ?>
<section class="carte petit">
  <h2><?= e(t('Appels faits pendant la tâche')) ?></h2>
  <ul class="trace"><?php foreach ($a['trace'] as $x): ?>
    <li><span class="mono meth <?= e(strtolower((string) $x['methode'])) ?>"><?= e($x['methode']) ?></span> <span class="mono"><?= e($x['chemin']) ?></span>
      · <?= e($x['statut'] === 'propose' ? t('proposé, non exécuté') : t('lu (%s)', $x['statut'])) ?> <small class="doux"><?= e($x['api']) ?></small></li>
  <?php endforeach; ?></ul>
</section>
<?php endif; ?>
<section class="carte petit">
  <h2><?= e(t('Détails')) ?></h2>
  <dl class="dates">
    <dt><?= e(t('Créée')) ?></dt><dd><?= e(tr_date($t['created_at'], $f, true)) ?></dd>
    <dt><?= e(t('Crédits')) ?></dt><dd><?= (int) $t['credits'] ?></dd>
    <?php if (tr_admin($ctx)): ?><dt><?= e(t('Moteur')) ?></dt><dd><?= e($t['modele'] === 'démonstration' ? t('démonstration') : $t['modele']) ?> · v<?= (int) $t['wersja'] ?></dd><?php endif; ?>
  </dl>
</section>
</aside>
</div>
<?php tr_foot();
