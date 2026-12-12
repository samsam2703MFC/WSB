<?php
// Les bureaux de l'assistant commercial (12/12/2026) : les demandes de bureau lues dans le cockpit du réseau.
// Franchisé (écran bx-bureaux) : les demandes de ses magasins en trois groupes et le dashboard pour l'onboarding.
// Siège (écran bx-siege) : les leads à relier, le tableau par magasin, la lecture du cockpit.
defined('TROOPER') || exit;
require_once __DIR__ . '/../bureaux_atelier.php';
$f = $ctx['firma']; $m = $ctx['membre'];
$now = time();
tr_head(t('Bureaux'), $ctx, 'mes-agents', ['css' => ['bureaux.css']]);
if (!wsm_ai_cat_peut($pdo, $f, $m)) {
    echo tr_cat_onglets($pdo, $ctx, 'bureaux');
    echo tr_vide(t('L\'assistant commercial n\'est pas ouvert pour vous'),
        tr_admin($ctx) ? t('Ouvrez le poste « Commercial » dans Agents : il suit les demandes de bureau de vos magasins.')
                       : t('Demandez au propriétaire ou à un administrateur de vous ouvrir l\'assistant commercial.'),
        tr_admin($ctx) ? tr_url('agents') : '', t('Ouvrir l\'assistant'));
    tr_foot();
    return;
}
$vs = wsm_ai_bureaux_siege($pdo, $f, $now);
$cx = wsm_ai_bureaux_connexion($pdo, $f);
if (!$cx) {
    echo tr_cat_onglets($pdo, $ctx, 'bureaux');
    $regle = $vs !== null && tr_admin($ctx);
    echo tr_vide(t('Le cockpit du réseau n\'est pas relié'),
        $regle ? t('Reliez le cockpit dans Connexions : Trooper y lira les demandes de bureau toutes les 15 minutes.')
               : t('Le siège de la marque relie le cockpit du réseau ; les demandes de vos magasins apparaîtront ici.'),
        $regle ? tr_url('connexions', ['bureaux' => 1]) : '', t('Relier le cockpit'));
    tr_foot();
    return;
}
[$luTxt] = tr_bx_lu($cx, $now);

if ($vs !== null):
    // ---- Le siège -------------------------------------------------------------------------------------
    $nR = count($vs['a_relier']);
    echo tr_bx_tete($pdo, $f, t('Les demandes de bureau du réseau, lues dans le cockpit. Celles qu\'aucun magasin n\'a prises sont à relier.'));
    echo tr_cat_onglets($pdo, $ctx, 'bureaux');
?>
<div class="colonnes"><div>
<section class="carte" id="a-relier"><div class="entete-carte"><h2><?= e(t('À relier')) ?></h2><span class="doux petit"><?= e(tn($nR, '%d lead Meta sans magasin', '%d leads Meta sans magasin')) ?></span></div>
  <?php if (!$vs['a_relier']): ?><p class="doux"><?= e(t('Aucun lead à relier : le cockpit a trouvé un magasin pour chacun.')) ?></p>
  <?php else: ?><ul class="afaire"><?php foreach ($vs['a_relier'] as $r) echo tr_bx_li_relier($r, $f, $now); ?></ul><?php endif; ?>
</section>
<section class="carte"><div class="entete-carte"><h2><?= e(t('Par magasin')) ?></h2><span class="doux petit"><?= e(t('30 jours')) ?></span></div>
  <?php if (!$vs['par_magasin']): ?><p class="doux"><?= e(t('Aucun magasin relié au cockpit : réglez la correspondance dans Connexions.')) ?></p>
  <?php else: ?>
  <table class="bx-t"><thead><tr><th><?= e(t('Magasin')) ?></th><th><?= e(t('Reçues')) ?></th><th><?= e(t('Pas vues')) ?></th><th class="opt"><?= e(t('En retard')) ?></th><th><?= e(t('En ligne')) ?></th></tr></thead><tbody>
  <?php foreach ($vs['par_magasin'] as $s): ?>
    <tr><td><?= e($s['nom']) ?></td><td><?= (int) $s['recues'] ?></td><td><?= (int) $s['pas_vues'] ?></td>
      <td class="opt"><?= $s['en_retard'] > 0 ? '<span class="c-amb">' . (int) $s['en_retard'] . '</span>' : '0' ?></td><td><?= (int) $s['en_ligne'] ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <p class="doux petit bx-mot"><?= e(t('En retard : selon le délai réglé dans le cockpit. Les coordonnées restent dans le cockpit et l\'ERP du magasin.')) ?></p>
  <?php endif; ?>
</section>
</div><aside>
<section class="carte"><h2><?= e(t('Le cockpit')) ?></h2><ul class="resume">
  <li><span><?= e(t('Lu')) ?></span><?= tr_bx_lu_html($cx, $now) ?></li>
  <?php if ($cx['statut'] === 'erreur' && (string) $cx['lu_msg'] !== ''): ?><li><span><?= e(t('Dernière lecture')) ?></span><b class="c-amb"><?= e($cx['lu_msg']) ?></b></li><?php endif; ?>
  <li><span><?= e(t('Prochaine lecture')) ?></span><b><?= e(tr_bx_prochaine($cx, $now)) ?></b></li>
  <li><span><?= e(t('Magasins reliés')) ?></span><b<?= $vs['relies'] < $vs['magasins'] ? ' class="c-amb"' : '' ?>><?= e(t('%d sur %d', $vs['relies'], $vs['magasins'])) ?></b></li></ul>
  <?php if (tr_admin($ctx)): ?><p class="petit"><a href="<?= e(tr_url('connexions', ['bureaux' => 1])) ?>"><?= e(t('La connexion et les magasins')) ?></a></p><?php endif; ?></section>
<section class="carte petit"><h2><?= e(t('Ses limites')) ?></h2><ul>
  <li><?= e(t('Relie un lead seulement quand vous le choisissez.')) ?></li>
  <li><?= e(t('Ne touche pas un lead déjà parti dans l\'ERP d\'un magasin.')) ?></li>
  <li><?= e(t('Les zones et l\'envoi dans l\'ERP restent au cockpit.')) ?></li>
  <li><?= e(t("N'utilise pas Claude\u{A0}: aucun crédit.")) ?></li></ul></section>
</aside></div>
<?php
else:
    // ---- Le franchisé ---------------------------------------------------------------------------------
    $mesMagasins = wsm_ai_magasins($pdo, $f);
    $magId = (int) ($_GET['magasin'] ?? 0);
    if (!in_array($magId, array_map(fn($x) => (int) $x['id'], $mesMagasins), true)) $magId = 0;
    $vf = wsm_ai_bureaux_franchise($pdo, $f, $magId ?: null, $now);
    $nT = count($vf['a_traiter']);
    $nRetard = count(array_filter($vf['a_traiter'], fn($r) => !empty($r['en_retard'])));
    // Le dashboard : celui du magasin choisi, ou du premier magasin relié.
    $dash = $vf['magasins'] ? tr_bx_https(wsm_ai_bureaux_lien_dashboard((string) $cx['base_url'], $vf['magasins'][0]['cockpit_shop'])) : '';
    // Troop : ce qui attend, et depuis quand.
    if ($nT === 0) $bulle = e(t("Rien n'attend\u{A0}: les demandes de vos magasins sont toutes prises en charge."));
    else {
        $qui = [];
        foreach (array_slice($vf['a_traiter'], 0, 3) as $r) {
            $depuis = wsm_ai_bureaux_instant($r['envoye_at'] ?? null) ?? wsm_ai_bureaux_instant($r['recu_at'] ?? null) ?? $now;
            $qui[] = th('%s depuis <b>%s</b>', tr_bx_nom($r), tr_bx_duree($now - $depuis));
        }
        $lesQui = tr_html(implode(', ', $qui) . ($nT > 3 ? ', …' : ''));
        // Deux clés littérales (et non un choix dans th()) : agenci_lang/cles.php les trouve.
        $bulle = $nT === 1 ? th("<b>%d demande</b> attend\u{A0}: %s.", $nT, $lesQui) : th("<b>%d demandes</b> attendent\u{A0}: %s.", $nT, $lesQui);
        if ($nRetard > 0) $bulle .= ' ' . e($nRetard === $nT ? t('Le délai réglé dans le cockpit est dépassé.')
            : tn($nRetard, 'Le délai réglé dans le cockpit est dépassé pour l\'une d\'elles.', 'Le délai réglé dans le cockpit est dépassé pour %d d\'entre elles.'));
    }
    echo tr_bx_tete($pdo, $f, t('Les demandes de bureau de vos magasins, lues dans le cockpit du réseau toutes les 15 minutes. L\'onboarding se fait dans votre dashboard franchisé.'));
    echo tr_cat_onglets($pdo, $ctx, 'bureaux');
?>
<section class="carte"><div class="fil-troop"><?= tr_bx_troop('<p>' . $bulle . '</p>') ?></div></section>
<div class="kpis">
  <a class="kpi" href="#a-traiter"><b><?= $nT ?></b><span><?= e($nRetard > 0 ? t('à traiter, dont %d en retard', $nRetard) : t('à traiter')) ?></span></a>
  <a class="kpi" href="#en-cours"><b><?= count($vf['en_cours']) ?></b><span><?= e(t('en cours')) ?></span></a>
  <a class="kpi" href="#en-ligne"><b><?= count($vf['en_ligne']) ?></b><span><?= e(t('en ligne depuis 30 jours')) ?></span></a>
</div>
<div class="colonnes"><div>
<section class="carte" id="a-traiter"><div class="entete-carte"><h2><?= e(t('À traiter')) ?></h2>
  <?php if (count($mesMagasins) > 1): ?><span class="seg"><a href="<?= e(tr_url('bureaux')) ?>"<?= $magId === 0 ? ' aria-current="true"' : '' ?>><?= e(t('Tous')) ?></a><?php
    foreach ($mesMagasins as $mg): ?><a href="<?= e(tr_url('bureaux', ['magasin' => (int) $mg['id']])) ?>"<?= $magId === (int) $mg['id'] ? ' aria-current="true"' : '' ?>><?= e($mg['nom']) ?></a><?php endforeach; ?></span><?php endif; ?></div>
  <?php foreach ($vf['sans_correspondance'] as $nomSans): ?>
    <p class="bx-sans"><?= tr_tag(t('Pas relié au cockpit'), 'warn') ?> <?= e(t('%s ne reçoit rien tant que le siège ne l\'a pas relié au cockpit.', $nomSans)) ?></p>
  <?php endforeach; ?>
  <?php if (!$vf['a_traiter']): ?><p class="doux"><?= e(t('Aucune demande à traiter.')) ?></p>
  <?php else: ?><ul class="afaire"><?php foreach ($vf['a_traiter'] as $r) echo tr_bx_li($r, 'a_traiter', $f, $now); ?></ul><?php endif; ?>
</section>
<section class="carte" id="en-cours"><h2><?= e(t('En cours')) ?></h2>
  <?php if (!$vf['en_cours']): ?><p class="doux"><?= e(t('Aucune demande en cours.')) ?></p>
  <?php else: ?><ul class="afaire"><?php foreach ($vf['en_cours'] as $r) echo tr_bx_li($r, 'en_cours', $f, $now); ?></ul><?php endif; ?>
</section>
<section class="carte" id="en-ligne"><div class="entete-carte"><h2><?= e(t('En ligne')) ?></h2><span class="doux petit"><?= e(t('30 derniers jours')) ?></span></div>
  <?php if (!$vf['en_ligne']): ?><p class="doux"><?= e(t('Aucun bureau en ligne ces 30 derniers jours.')) ?></p>
  <?php else: ?><ul class="afaire"><?php foreach ($vf['en_ligne'] as $r) echo tr_bx_li($r, 'en_ligne', $f, $now); ?></ul><?php endif; ?>
</section>
</div><aside>
<section class="carte"><h2><?= e(t('L\'onboarding')) ?></h2>
  <p><?= e(t("Il se fait dans votre dashboard franchisé\u{A0}: Livraison › Bureaux › Ajouter un bureau.")) ?></p>
  <?php if ($dash !== ''): ?><div class="pile"><a class="btn primaire" href="<?= e($dash) ?>" target="_blank" rel="noopener"><?= e(t('Ouvrir le dashboard')) ?></a></div>
  <?php else: ?><p class="doux petit"><?= e(t('Aucun de vos magasins n\'est relié au cockpit : le siège règle la correspondance.')) ?></p><?php endif; ?></section>
<section class="carte"><h2><?= e(t('D\'où ça vient')) ?></h2><ul class="resume">
  <li><span><?= e(t('Source')) ?></span><b><?= e(t('cockpit du réseau')) ?></b></li>
  <li><span><?= e(t('Lu')) ?></span><?= tr_bx_lu_html($cx, $now) ?></li>
  <li><span><?= e(t('Prochaine lecture')) ?></span><b><?= e(tr_bx_prochaine($cx, $now)) ?></b></li></ul></section>
<section class="carte petit"><h2><?= e(t('Ses limites')) ?></h2><ul>
  <li><?= e(t('Lit le cockpit, n\'y écrit rien pour vous.')) ?></li>
  <li><?= e(t("N'écrit ni au bureau ni à vous\u{A0}: le cockpit envoie déjà les SMS.")) ?></li>
  <li><?= e(t('Ne montre jamais les demandes d\'un autre magasin.')) ?></li>
  <li><?= e(t("Ne garde pas les coordonnées\u{A0}: il les lit quand vous ouvrez une demande.")) ?></li></ul></section>
</aside></div>
<?php
endif;
tr_foot();
