<?php
// ============================================================================
//  Trooper — les outils et les fonctions suivent les connexions du client (lot 4 du socle, Task 2) :
//  TR_OUTILS_CONNEXION (src/connexions.php : outil → type), tr_outil_disponible, tr_outils_permis (le dirigeant compris),
//  tr_outil_executer (un outil sans sa connexion : « pas de connexion … pour ce compte », TF Buddy compris), tr_fonctions
//  (src/acces.php : une fonction sans aucun outil disponible disparaît des écrans), la matrice et le tiroir d'une personne
//  qui gardent l'état enregistré des fonctions cachées (Ruling T2-b), la phrase sous la matrice
//  (fonctions_sans_connexion, Rulings P5 et T2-c), le protocole d'un franchisé, les contrôles automatiques avec un SMS
//  (refusés sans compte SMS ; un contrôle déjà réglé l'écrit dans Questions au lieu d'envoyer, rien au journal).
//  Sans réseau : SQLite, vraies pages (php -S). Ports 18906 (le site), 18907 (faux cockpit), 18908 (faux SMSAPI).
//      php tests/outils_connexion.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " : $detail" : '') . "\n"; }
}
set_exception_handler(function (Throwable $e): void {
    global $ok, $ko;
    echo "  ✗ arrêt : " . get_class($e) . ' : ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    echo "\n$ok réussis, " . ($ko + 1) . " échoués\n";
    exit(1);
});

$tmp = tr_test_config('outils_connexion');   // le client 1 et son dirigeant, fixé
$racine = dirname(__DIR__);
[$ps, $pk, $psms] = [18906, 18907, 18908];
putenv("FAUX_COCKPIT_JOURNAL=$tmp/cockpit.jsonl");
putenv("TROOPER_SMSAPI_URL=http://127.0.0.1:$psms");
putenv("FAUX_SMS_JOURNAL=$tmp/sms.jsonl");
tr_test_serveur(__DIR__ . '/faux_cockpit.php', $pk, $tmp);
tr_test_serveur(__DIR__ . '/faux_smsapi.php', $psms, $tmp);
tr_test_serveur("$racine/public", $ps, $tmp);

$dir = (int) tr_dirigeant()['id'];
$cookiePdg = tr_test_session(1, $dir);
$n = 0;
/** Une requête au site : [code HTTP, JSON (ou null), corps brut]. */
$requete = function (string $methode, string $chemin, ?array $corps, string $cookie) use ($ps, &$n): array {
    $ch = curl_init("http://127.0.0.1:$ps$chemin");
    $h = ['Accept: application/json', 'X-Forwarded-For: 198.18.7.' . (++$n % 250 + 1)];
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; $h[] = 'X-Trooper: 1'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps)); }
    if ($cookie !== '') $h[] = 'Cookie: ' . $cookie;
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true), $r];
};
$admin = fn(array $corps) => $requete('POST', '/api/admin.php', $corps, $cookiePdg);
$page = fn() => $requete('GET', '/api/admin.php', null, $cookiePdg);

/** Une connexion du client courant, vers les faux serveurs (GitHub : son adresse fixe, sans jeton). */
$semer = function (string $type) use ($pk): void {
    $u = "http://127.0.0.1:$pk";
    match ($type) {
        'cockpit' => tr_connexion_ecrire('cockpit', "$u/consulant_bo/api/cockpit", ['url_formation' => "$u/formation/api/cockpit"], TR_TEST_JETON),
        'marketing' => tr_connexion_ecrire('marketing', "$u/api/v1/marketing", [], TR_TEST_JETON),
        'social' => tr_connexion_ecrire('social', "$u/api/v1/social", ['ds_url' => "$u/"], TR_TEST_JETON),
        'landing' => tr_connexion_ecrire('landing', "$u/landing", [], TR_TEST_JETON),
        'github' => tr_connexion_ecrire('github', '', [], null),
        'smsapi' => tr_connexion_poser('smsapi', [], 'sms-test-jeton-factice-1234567890'),
    };
};
/** Retire une connexion comme l'écran (tr_connexion_retirer : inactive, sa clé effacée). */
$retirer = fn(string $type) => tr_connexion_retirer((int) tr_val('SELECT id FROM ai_tro_connexions WHERE client_id = ? AND type = ? AND actif = 1', [tr_client(), $type]));
$ctx = ['question_id' => null];
$semer('cockpit');

echo "Le brief\n";
$noms = fn() => array_column(tr_outils_permis(tr_outils('troop'), tr_dirigeant()), 'name');
ok('sans social : pas de post Facebook', !in_array('preparer_post_facebook', $noms(), true));
ok('sans tfbuddy : pas d\'ERP', !in_array('erp_mes_magasins', $noms(), true) && !in_array('mediatheque_erp', $noms(), true));
ok('forcé : refusé', str_contains(tr_outil_executer('preparer_post_facebook', ['texte' => 'x'], $ctx)[0], 'pas de connexion'));
ok('la fonction Facebook disparaît des écrans', !array_key_exists('facebook', tr_fonctions()));
$semer('social');
ok('avec social : le post revient', in_array('preparer_post_facebook', $noms(), true));
$ctrl = ['poste' => 'specialiste-marketing', 'question' => 'Le trafic de la semaine dépasse-t-il 1 000 clients ?', 'source' => 'cockpit',
    'chemin' => '/ventes/semaines?shop={shop}&vue=semaine&n=2', 'champ' => 'semaines.dernier.tickets', 'operateur' => '>=', 'valeur' => '1000', 'heure' => '18:00', 'actif' => true,
    'si_oui_action' => 'rien', 'si_non_action' => 'sms', 'si_non_dest' => 'pdg', 'si_non_message' => '{magasin} : {valeur} clients cette semaine.'];
$creerControleSms = fn(array $plus = []) => $admin(['op' => 'controle'] + $plus + $ctrl);
ok('contrôle SMS sans compte : refusé', $creerControleSms()[0] === 400);

echo "TR_OUTILS_CONNEXION : chaque outil nomme sa connexion\n";
ok('la forme du plan (outil → type) : cockpit, marketing, landing, social, smsapi, github, tfbuddy', TR_OUTILS_CONNEXION['cockpit_lire'] === 'cockpit'
    && TR_OUTILS_CONNEXION['rapport_cockpit'] === 'cockpit' && TR_OUTILS_CONNEXION['formation_ecrire'] === 'cockpit' && TR_OUTILS_CONNEXION['marketing_module_lire'] === 'marketing'
    && TR_OUTILS_CONNEXION['landing_lire'] === 'landing' && TR_OUTILS_CONNEXION['preparer_affiche'] === 'social' && TR_OUTILS_CONNEXION['envoyer_sms'] === 'smsapi'
    && TR_OUTILS_CONNEXION['enregistrer_audit'] === 'github' && TR_OUTILS_CONNEXION['erp_mes_magasins'] === 'tfbuddy' && TR_OUTILS_CONNEXION['mediatheque_erp'] === 'tfbuddy'
    && count(TR_OUTILS_CONNEXION) === 26 && !array_diff(array_unique(TR_OUTILS_CONNEXION), array_keys(TR_CONNEXION_TYPES)));
ok('l\'ancien mécanisme (type → outils, tr_outils_connexion_ouverts) est parti', !function_exists('tr_outils_connexion_ouverts') && !isset(TR_OUTILS_CONNEXION['tfbuddy']));
ok('tr_outil_disponible : un outil absent de la table n\'a besoin de rien ; un autre, de sa connexion', tr_outil_disponible('graphique') && tr_outil_disponible('chercher_memoire')
    && tr_outil_disponible('cockpit_lire') && tr_outil_disponible('social_lire') && !tr_outil_disponible('envoyer_sms') && !tr_outil_disponible('lister_depots')
    && !tr_outil_disponible('landing_lire'));

echo "Le dirigeant : seulement les outils de ses connexions\n";
ok('sans GitHub : ni dépôts ni code ; sans SMSAPI : pas de SMS', !array_intersect(['lister_depots', 'lire_fichier', 'chercher_code', 'synchroniser', 'proposer_pull_request', 'envoyer_sms'], $noms()),
    implode(',', $noms()));
ok('… les outils sans connexion restent (mémoire, graphique, missions), et ceux du cockpit', !array_diff(['chercher_memoire', 'graphique', 'lancer_mission', 'cockpit_lire', 'formation_lire', 'fiche_poste'], $noms()));
$semer('github'); $semer('smsapi');
ok('GitHub et SMSAPI branchés : les dépôts, le code et les SMS reviennent', !array_diff(['lister_depots', 'lire_fichier', 'chercher_code', 'synchroniser', 'proposer_pull_request', 'envoyer_sms'], $noms()));
ok('un audit sans GitHub n\'enregistre rien : enregistrer_audit suit la connexion github', in_array('enregistrer_audit', array_column(tr_outils_permis(tr_outils('audit'), tr_dirigeant()), 'name'), true));
$retirer('github');
ok('… GitHub retiré : enregistrer_audit et les dépôts s\'en vont', !in_array('enregistrer_audit', array_column(tr_outils_permis(tr_outils('audit'), tr_dirigeant()), 'name'), true)
    && !in_array('lister_depots', $noms(), true));
$semer('github');

echo "Appelé quand même : « pas de connexion … pour ce compte », rien n'est appelé\n";
$retirer('smsapi');
[$t, $e] = tr_outil_executer('envoyer_sms', ['numero' => '+32470000001', 'message' => 'x'], $ctx);
ok('envoyer_sms sans SMSAPI : refusé, aucune action préparée', $e && $t === 'pas de connexion à SMSAPI pour ce compte'
    && !(int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ? AND genre = 'sms'", [tr_client()]), $t);
[$t1, $e1] = tr_outil_executer('erp_mes_magasins', ['chemin' => '/owner/shops'], $ctx);
[$t2, $e2] = tr_outil_executer('mediatheque_erp', ['parametres' => ['search' => 'halle']], $ctx);
ok('les outils TF Buddy (réservé) : « pas de connexion à TF Buddy », plus « outil inconnu »', $e1 && $e2 && $t1 === 'pas de connexion à TF Buddy pour ce compte'
    && $t2 === 'pas de connexion à TF Buddy pour ce compte', "$t1 | $t2");
tr_inserer_brut('ai_tro_connexions', ['client_id' => 1, 'type' => 'tfbuddy', 'nom' => 'TF Buddy', 'url' => "http://127.0.0.1:$pk/tfbuddy", 'actif' => 1, 'maj' => tr_maintenant()]);
ok('une ligne tfbuddy posée en base hors de l\'écran ne compte pas : TF Buddy reste réservé', !tr_outil_disponible('erp_mes_magasins') && !tr_outil_disponible('mediatheque_erp')
    && !array_key_exists('kpi_magasins', tr_fonctions()) && !array_key_exists('commandes', tr_fonctions()));
tr_q("DELETE FROM ai_tro_connexions WHERE client_id = ? AND type = 'tfbuddy'", [tr_client()]);
$retirer('social');
[$t, $e] = tr_outil_executer('publier_post_facebook', ['action' => 1], $ctx);
ok('publier_post_facebook sans Social : « pas de connexion au Social pour ce compte »', $e && $t === 'pas de connexion au Social pour ce compte', $t);
$retirer('cockpit');
[$t, $e] = tr_outil_executer('cockpit_lire', ['chemin' => '/stores'], $ctx);
$journal = (string) @file_get_contents("$tmp/cockpit.jsonl");
ok('cockpit_lire sans cockpit : le texte d\'avant, mot pour mot, et rien n\'est appelé', $e && $t === 'pas de connexion au cockpit pour ce compte' && !str_contains($journal, '/stores'), $t);
$semer('cockpit');

echo "Les fonctions : celles dont aucun outil n'est disponible disparaissent des écrans\n";
// Le client de la maquette (acces-fonctions) : cockpit, GitHub, SMSAPI ; ni Marketing, ni Social, ni Landing.
$semer('smsapi');
$fs = tr_fonctions();
ok('tr_fonctions : TR_FONCTIONS sans les fonctions de TF Buddy, du Marketing (lecture) ni de Facebook, dans le même ordre',
    array_keys($fs) === array_values(array_diff(array_keys(TR_FONCTIONS), ['kpi_magasins', 'commandes', 'marketing_lire', 'facebook'])) && $fs['code'] === TR_FONCTIONS['code'],
    implode(',', array_keys($fs)));
ok('le dirigeant a toutes les fonctions disponibles, pas les autres', tr_fonctions_de(tr_dirigeant()) === array_keys($fs));
$fr = tr_personne_ecrire(['nom' => 'Franchisé Waterloo', 'telephone' => '+32470000014', 'profil' => 'franchise', 'magasins' => [['id' => 14, 'nom' => 'Waterloo']], 'actif' => true]);
$pf = tr_personne($fr);
ok('un franchisé (profil par défaut : KPI, commandes, graphiques, Formation) : ni KPI ni commandes sans TF Buddy', tr_fonctions_de($pf) === ['graphiques', 'formation_lire'],
    json_encode(tr_fonctions_de($pf)));
ok('… ses outils : la Formation et le graphique, jamais l\'ERP', !array_intersect(['erp_mes_magasins', 'mediatheque_erp'], array_column(tr_outils_permis(tr_outils('troop'), $pf), 'name'))
    && !array_diff(['formation_lire', 'graphique', 'fiche_poste'], array_column(tr_outils_permis(tr_outils('troop'), $pf), 'name')));
$sys = tr_systeme_personne($pf);
ok('le protocole ne cite que ce que le client a : ni les KPI de ses magasins, ni les commandes, ni l\'outil de l\'ERP', str_contains($sys, 'Graphiques, Formation (lecture)')
    && !str_contains($sys, 'KPI de ses magasins') && !str_contains($sys, 'Commandes') && !str_contains($sys, 'erp_mes_magasins'), $sys);
tr_moi_poser($pf);
ok('la page du franchisé (« Ce que tu peux me demander ») reçoit la même liste', tr_moi_public()['fonctions'] === ['graphiques', 'formation_lire']);
tr_moi_poser(null);

echo "Ruling T2-f : la Formation demande le cockpit ET son url_formation, une seule règle pour les outils et les fonctions\n";
tr_connexion_ecrire('cockpit', "http://127.0.0.1:$pk/consulant_bo/api/cockpit", [], TR_TEST_JETON);   // le cockpit, sans url_formation
$permisDir = fn() => array_column(tr_outils_permis(tr_outils('troop'), tr_dirigeant()), 'name');
ok('un cockpit sans url_formation : ni « Formation (lecture) » ni « Formation (écriture) » dans tr_fonctions, les KPI du réseau restent',
    tr_connexion('formation') === null && tr_a_connexion('cockpit') && !array_key_exists('formation_lire', tr_fonctions())
    && !array_key_exists('formation_ecrire', tr_fonctions()) && array_key_exists('reseau_kpi', tr_fonctions()), implode(',', array_keys(tr_fonctions())));
ok('… ni outil de la Formation proposé (tr_outils comme tr_outils_permis), le cockpit oui', !array_intersect(['formation_lire', 'formation_ecrire'], $permisDir())
    && !array_intersect(['formation_lire', 'formation_ecrire'], array_column(tr_outils('troop'), 'name')) && in_array('cockpit_lire', $permisDir(), true)
    && !tr_outil_disponible('formation_lire') && !tr_outil_disponible('formation_ecrire') && tr_outil_disponible('cockpit_lire'), implode(',', $permisDir()));
[$t, $e] = tr_outil_executer('formation_lire', ['chemin' => '/formation/manuel'], $ctx);
ok('… appelée quand même : « pas de connexion à la Formation du cockpit pour ce compte », rien n\'est appelé', $e && $t === 'pas de connexion à la Formation du cockpit pour ce compte'
    && !str_contains((string) @file_get_contents("$tmp/cockpit.jsonl"), '/formation/manuel'), $t);
ok('… et la phrase sous la matrice la range sous le cockpit (le type de la table)', array_column(tr_fonctions_sans_connexion(), 'connexions', 'fonction')['formation_lire'] === ['cockpit']
    && array_column(tr_fonctions_sans_connexion(), 'connexions', 'fonction')['formation_ecrire'] === ['cockpit']);
$semer('cockpit');   // url_formation revenue
ok('url_formation revenue : les deux fonctions et les deux outils reviennent', array_key_exists('formation_lire', tr_fonctions()) && array_key_exists('formation_ecrire', tr_fonctions())
    && !array_diff(['formation_lire', 'formation_ecrire'], $permisDir()), implode(',', $permisDir()));

echo "La page du back office : la matrice ne liste que tr_fonctions(), et la phrase dit les autres\n";
[$c, $j] = $page();
ok('GET : la matrice (acces.fonctions) suit tr_fonctions(), libellés compris', $c === 200 && array_column($j['acces']['fonctions'] ?? [], 'id') === array_keys($fs)
    && array_column($j['acces']['fonctions'] ?? [], 'outils') === array_column(array_values($fs), 2) && ($j['acces']['fonctions'][0]['nom'] ?? '') === 'Graphiques', json_encode($j['acces']['fonctions'] ?? null));
ok('… fonctions_sans_connexion, comme la maquette : KPI de ses magasins et Commandes (TF Buddy), Marketing (lecture) (Marketing, Social ou Landing), Posts Facebook et affiches (Social)',
    ($j['acces']['fonctions_sans_connexion'] ?? null) === [
        ['fonction' => 'kpi_magasins', 'libelle' => 'KPI de ses magasins', 'connexions' => ['tfbuddy']],
        ['fonction' => 'commandes', 'libelle' => 'Commandes', 'connexions' => ['tfbuddy']],
        ['fonction' => 'marketing_lire', 'libelle' => 'Marketing (lecture)', 'connexions' => ['marketing', 'social', 'landing']],
        ['fonction' => 'facebook', 'libelle' => 'Posts Facebook et affiches', 'connexions' => ['social']]], json_encode($j['acces']['fonctions_sans_connexion'] ?? null, JSON_UNESCAPED_UNICODE));
$retirer('cockpit'); $retirer('smsapi'); $retirer('github');
[, $j] = $page();
$sans = array_column($j['acces']['fonctions_sans_connexion'] ?? [], 'connexions', 'fonction');
ok('sans cockpit, GitHub ni SMSAPI : la Formation, les KPI du réseau, les SMS et le code s\'y ajoutent, chacun avec la sienne', ($sans['formation_lire'] ?? null) === ['cockpit']
    && ($sans['reseau_kpi'] ?? null) === ['cockpit'] && ($sans['formation_ecrire'] ?? null) === ['cockpit'] && ($sans['sms'] ?? null) === ['smsapi'] && ($sans['code'] ?? null) === ['github']
    && array_keys($sans) === ['kpi_magasins', 'commandes', 'formation_lire', 'marketing_lire', 'reseau_kpi', 'formation_ecrire', 'facebook', 'sms', 'code'], json_encode($sans));
$semer('cockpit'); $semer('smsapi'); $semer('github');
tr_q('UPDATE ai_tro_personnes SET langue = ? WHERE id = ? AND client_id = ?', ['nl', $dir, tr_client()]);
[, $j] = $page();
tr_q('UPDATE ai_tro_personnes SET langue = ? WHERE id = ? AND client_id = ?', ['', $dir, tr_client()]);
ok('… le libellé dans la langue de la personne (nl), les clés inchangées', ($j['acces']['fonctions_sans_connexion'][0] ?? null) === ['fonction' => 'kpi_magasins',
    'libelle' => 'KPI\'s van de eigen winkels', 'connexions' => ['tfbuddy']], json_encode($j['acces']['fonctions_sans_connexion'][0] ?? null, JSON_UNESCAPED_UNICODE));
$semer('social'); $semer('marketing'); $semer('landing');
[, $j] = $page();
ok('tout branché sauf TF Buddy : seules ses deux fonctions restent dans la phrase', array_column($j['acces']['fonctions_sans_connexion'] ?? [], 'fonction') === ['kpi_magasins', 'commandes']);
$js = (string) file_get_contents("$racine/public/admin/admin.js");
ok('l\'écran : la phrase sous la matrice, par groupes de connexions (Intl.ListFormat, « et » pour les fonctions, « ou » pour les connexions), rien sans fonction cachée',
    str_contains($js, "t('Sans leur connexion, ces fonctions ne sont pas proposées : %s.'") && str_contains($js, 'fonctions_sans_connexion')
    && str_contains($js, "type: 'disjunction'") && str_contains($js, "tfbuddy: 'TF Buddy'"));
$dicos = array_map(fn($l) => require "$racine/lang/$l.php", ['pl' => 'pl', 'en' => 'en', 'nl' => 'nl']);
ok('… traduite en pl, en, nl, comme le refus du SMS', !array_filter($dicos, fn($d) => ($d['Sans leur connexion, ces fonctions ne sont pas proposées : %s.'] ?? '') === ''
    || ($d['pas de compte SMS pour ce client'] ?? '') === ''));

echo "Ruling T2-b : enregistrer la matrice ou une personne garde l'état des fonctions cachées\n";
$retirer('marketing'); $retirer('landing');   // Social seul : Marketing (lecture) et Facebook restent proposées
tr_profils_ecrire(['consultant' => ['fonctions' => ['graphiques', 'web', 'facebook', 'marketing_lire'], 'budget' => '2']]);
// les KPI de ses magasins (cachées : TF Buddy) restent cochées comme le profil par défaut les avait
ok('Facebook cochée pour les consultants, avec Social ; les KPI de ses magasins (cachées) gardées', tr_profils()['consultant']['fonctions'] === ['kpi_magasins', 'graphiques', 'web', 'marketing_lire', 'facebook'],
    json_encode(tr_profils()['consultant']));
$retirer('social');
[, $j] = $page();
$visibles = array_column($j['acces']['fonctions'], 'id');
ok('Social retiré : Facebook n\'est plus dans la matrice', !in_array('facebook', $visibles, true) && !in_array('marketing_lire', $visibles, true));
// la page enregistre ce qu'elle montre : les cases cochées de la matrice (les fonctions visibles), Graphiques décochée
$cochees = fn(string $p) => array_values(array_filter($j['acces']['profils'][$p]['fonctions'], fn($f) => in_array($f, $visibles, true) && $f !== 'graphiques'));
$r = $admin(['op' => 'profils', 'profils' => ['consultant' => ['fonctions' => $cochees('consultant'), 'budget' => '2'],
    'franchise' => ['fonctions' => array_values(array_intersect($j['acces']['profils']['franchise']['fonctions'], $visibles)), 'budget' => '0']]]);
ok('la matrice enregistrée depuis l\'écran : Graphiques décochée, Facebook et Marketing (lecture) gardées (cachées), KPI et commandes du franchisé aussi',
    $r[0] === 200 && tr_profils()['consultant']['fonctions'] === ['kpi_magasins', 'web', 'marketing_lire', 'facebook']
    && tr_profils()['franchise']['fonctions'] === ['kpi_magasins', 'commandes', 'graphiques', 'formation_lire'], $r[2]);
ok('… une fonction cachée envoyée quand même ne change rien : ce qui est enregistré l\'emporte', (function () use ($admin): bool {
    $admin(['op' => 'profils', 'profils' => ['franchise' => ['fonctions' => ['graphiques', 'formation_lire', 'facebook'], 'budget' => '0']]]);
    return !in_array('facebook', tr_profils()['franchise']['fonctions'], true) && in_array('kpi_magasins', tr_profils()['franchise']['fonctions'], true);
})());
$semer('social');
ok('Social revenu : Facebook revient cochée, comme avant', in_array('facebook', tr_profils()['consultant']['fonctions'], true)
    && in_array('facebook', array_column($page()[1]['acces']['fonctions'], 'id'), true));
$co = tr_personne_ecrire(['nom' => 'Consultant Halle', 'telephone' => '+32470000015', 'profil' => 'consultant', 'actif' => true, 'plus' => ['facebook'], 'moins' => ['marketing_lire']]);
$retirer('social');
[, $j] = $page();
$pc = array_values(array_filter($j['acces']['personnes'], fn($p) => $p['id'] === $co))[0] ?? [];
ok('le tiroir : ni Facebook (en plus) ni Marketing (lecture) (en moins) à l\'écran, Social retiré', $pc['plus'] === [] && $pc['moins'] === [], json_encode($pc));
$r = $admin(['op' => 'personne', 'id' => $co, 'nom' => 'Consultant Halle', 'telephone' => '+32470000015', 'profil' => 'consultant', 'actif' => true, 'budget' => '', 'note' => '', 'email' => '',
    'magasins' => [], 'plus' => ['code'], 'moins' => []]);
$pb = tr_personne($co);
ok('la personne enregistrée depuis l\'écran (Oui au code) : son Oui à Facebook et son Non à Marketing (lecture) restent en base', $r[0] === 200
    && $pb['plus'] === ['facebook', 'code'] && $pb['moins'] === ['marketing_lire'], $r[2] . json_encode($pb));
$semer('social');
ok('Social revenu : Facebook lui revient, Marketing (lecture) reste fermée', in_array('facebook', tr_fonctions_de(tr_personne($co)), true)
    && in_array('code', tr_fonctions_de(tr_personne($co)), true) && !in_array('marketing_lire', tr_fonctions_de(tr_personne($co)), true));

echo "Les contrôles automatiques : un SMS demande le compte SMS du client\n";
$retirer('smsapi');
$page();   // les contrôles de départ du cockpit posés une fois (la page les sème)
$nCtrl = fn() => (int) tr_val('SELECT COUNT(*) FROM ai_tro_controles WHERE client_id = ?', [tr_client()]);
$avant = $nCtrl();
$r1 = $creerControleSms();
$r2 = $creerControleSms(['si_oui_action' => 'sms', 'si_oui_dest' => 'pdg', 'si_oui_message' => 'Bravo {magasin}.', 'si_non_action' => 'rien']);
ok('le back office : « si non » ou « si oui » en SMS sans compte SMS : 400 « pas de compte SMS pour ce client », rien d\'écrit', $r1[0] === 400 && $r2[0] === 400
    && ($r1[1]['erreur'] ?? '') === 'pas de compte SMS pour ce client' && ($r2[1]['erreur'] ?? '') === 'pas de compte SMS pour ce client' && $nCtrl() === $avant, $r1[2] . $r2[2]);
[$t, $e] = tr_outil_executer('creer_controle', (object) ($ctrl + ['point_haut' => 100, 'point_bas' => 60]), $ctx);
ok('… Troop (creer_controle) : le même refus, rien d\'écrit', $e && str_contains($t, 'pas de compte SMS pour ce client') && $nCtrl() === $avant, $t);
$r3 = $creerControleSms(['si_non_action' => 'notification']);
ok('une notification, elle, s\'enregistre sans compte SMS', $r3[0] === 200 && $nCtrl() === $avant + 1, $r3[2]);
tr_q('DELETE FROM ai_tro_controles WHERE id = ? AND client_id = ?', [(int) ($r3[1]['controle_id'] ?? 0), tr_client()]);   // elle aurait sa propre alerte à 18 h
$semer('smsapi');
$r4 = $creerControleSms(['question' => 'Le trafic tient-il au-dessus de 1 000 ?']);
$id = (int) ($r4[1]['controle_id'] ?? 0);
ok('avec le compte SMS : enregistré', $r4[0] === 200 && $id > 0, $r4[2]);
tr_controles_echus(strtotime(date('Y-m-d') . ' 18:02'));
$journalSms = fn() => (string) @file_get_contents("$tmp/sms.jsonl");
$nSms = substr_count($journalSms(), "\n");
ok('… à son heure, avec le compte SMS : le SMS part (le faux SMSAPI le reçoit)', $nSms >= 1 && str_contains($journalSms(), 'Waterloo'), $journalSms());
// le lendemain, en quelque sorte : la marque du jour et la dernière vérification effacées
tr_q('DELETE FROM ai_tro_reglages WHERE client_id = ? AND cle LIKE ?', [tr_client(), "ctrl.fait.$id.%"]);
$retirer('smsapi');
tr_maj('ai_tro_controles', $id, ['dernier_le' => null]);
$alertes = fn() => (int) tr_val("SELECT COUNT(*) FROM ai_tro_questions WHERE client_id = ? AND genre = 'alerte' AND texte LIKE ?", [tr_client(), '%Le trafic tient-il%']);
$avantAlertes = $alertes();
ini_set('error_log', "$tmp/sans-sms.log");
$res = tr_controles_echus(strtotime(date('Y-m-d') . ' 18:02'));
ini_restore('error_log');
$al = tr_un("SELECT * FROM ai_tro_questions WHERE client_id = ? AND genre = 'alerte' AND texte LIKE ? ORDER BY id DESC LIMIT 1", [tr_client(), '%Le trafic tient-il%']);
$cl = array_values(array_filter(tr_controles('specialiste-marketing'), fn($x) => $x['id'] === $id))[0] ?? [];
$wat = array_values(array_filter($cl['dernier']['lignes'] ?? [], fn($l) => $l['magasin'] === 'Waterloo'))[0] ?? [];
ok('le compte SMS retiré depuis : à son heure, aucun SMS ne part', isset($res[$id]) && substr_count($journalSms(), "\n") === $nSms, json_encode($res));
ok('… l\'alerte s\'écrit dans Questions, au dirigeant, avec son message et la raison', $alertes() === $avantAlertes + 1 && (int) $al['personne_id'] === $dir
    && $al['parole'] === 'Waterloo : 800 clients cette semaine. (pas de compte SMS pour ce client)' && str_contains((string) $al['texte'], 'Waterloo'), json_encode($al, JSON_UNESCAPED_UNICODE));
ok('… la suite du contrôle le dit, et rien au journal', ($wat['action'] ?? '') === 'pas de compte SMS : alerte écrite dans Questions'
    && (string) @file_get_contents("$tmp/sans-sms.log") === '', json_encode($wat, JSON_UNESCAPED_UNICODE) . ' ' . @file_get_contents("$tmp/sans-sms.log"));
tr_controles_echus(strtotime(date('Y-m-d') . ' 18:30'));
ok('… une fois par jour, comme une notification', $alertes() === $avantAlertes + 1);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
