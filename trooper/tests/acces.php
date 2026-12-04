<?php
// ============================================================================
//  Trooper — l'accès (29/11/2026, Sam : « je l'ouvre à moi, aux franchisés et aux consultants » ; connexion par
//  l'ERP, budget au back office, périmètre réglé par personne) : profils, fonctions, budget, connexion, cloisonnement,
//  back office, graphiques. Sans réseau : SQLite, faux ERP (faux_erp.php), faux Claude (faux_claude.php), faux cockpit
//  (faux_cockpit.php, connexions semées par outils_test.php : les outils du cockpit existent, le franchisé ne les a pas),
//  vraies pages ; les mêmes derrière la porte provisoire (faux_porte.php joue Apache : REMOTE_USER), et bin/sante.sh
//  contre elle (R35 : accès ouvert, la porte n'est plus une identité). Lot 2, tâche 5 : le dirigeant, une vraie
//  personne ; la connexion quand un numéro est chez plusieurs clients. Tâche 6 : la page de connexion sans client, et
//  le cookie resté d'un client suspendu. Ports 18944 à 18947, et 18949 (la porte).
//      php trooper/tests/acces.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = tr_test_config('acces');
$site = dirname(__DIR__) . '/public';
[$pe, $ps, $pc, $pk, $pp] = [18944, 18945, 18946, 18947, 18949];
tr_reglage_ecrire('erp.url', "http://127.0.0.1:$pe/api/v1");   // l'adresse de l'ERP : un réglage du client (lot 2, tâche 7)
putenv("TROOPER_ANTHROPIC_URL=http://127.0.0.1:$pc");
putenv("FAUX_JOURNAL=$tmp/claude.jsonl");
putenv("FAUX_ERP_JOURNAL=$tmp/erp.jsonl");
putenv("FAUX_COCKPIT_JOURNAL=$tmp/cockpit.jsonl");
tr_test_serveur(__DIR__ . '/faux_erp.php', $pe, $tmp);
tr_test_serveur(__DIR__ . '/faux_claude.php', $pc, $tmp);
tr_test_serveur(__DIR__ . '/faux_cockpit.php', $pk, $tmp);
tr_test_serveur($site, $ps, $tmp);
tr_test_serveur(__DIR__ . '/faux_porte.php', $pp, $tmp, $site);   // le même site, derrière la porte (REMOTE_USER)
require dirname(__DIR__) . '/src/tout.php';
tr_plateforme_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);   // la clé de la plateforme (lot 2)
tr_test_semer_connexions($pk);

/** Une requête HTTP à la page, avec le cookie de la personne ($qui) ; $porte : derrière la porte provisoire (le mot de
 *  passe Apache, REMOTE_USER « trooper »). Rend [code, json]. */
function http(string $qui, string $chemin, ?array $corps = null, bool $porte = false): array {
    global $tmp, $ps, $pp;
    $ch = curl_init('http://127.0.0.1:' . ($porte ? $pp : $ps) . "/api/$chemin");
    $h = ['Accept: application/json'];
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; $h[] = 'X-Trooper: 1'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps)); }
    if ($porte) curl_setopt($ch, CURLOPT_USERPWD, 'trooper:mot-de-passe-de-la-porte');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_COOKIEJAR => "$tmp/c-$qui", CURLOPT_COOKIEFILE => "$tmp/c-$qui", CURLOPT_TIMEOUT => 60]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true) ?? $r];
}

echo "Profils et fonctions\n";
$f = ['id' => 5, 'nom' => 'Franchisé Halle', 'telephone' => '+32470000099', 'profil' => 'franchise', 'realm' => 'owner', 'magasins' => [['id' => 4, 'nom' => 'Halle']],
    'plus' => [], 'moins' => [], 'budget' => null, 'actif' => 1, 'derniere' => null];
ok('le PDG (le dirigeant du client) a toutes les fonctions', count(tr_fonctions_de(tr_dirigeant())) === count(TR_FONCTIONS));
ok('un franchisé a celles de son profil (KPI, commandes, graphiques, Formation)', tr_fonctions_de($f) === ['kpi_magasins', 'commandes', 'graphiques', 'formation_lire']);
ok('une fonction ajoutée, une retirée', tr_fonctions_de(['plus' => ['web'], 'moins' => ['commandes']] + $f) === ['kpi_magasins', 'graphiques', 'formation_lire', 'web']);
ok('suspendu : aucune fonction', tr_fonctions_de(['actif' => 0] + $f) === []);
$tous = array_column(tr_outils('troop'), 'name');
ok('les connexions semées : le PDG a les outils du cockpit et de la Formation', !array_diff(['cockpit_lire', 'formation_lire', 'formation_ecrire', 'photos_taches'], $tous), implode(',', $tous));
$noms = array_column(tr_outils_permis(array_merge(tr_outils('troop'), [['name' => 'web_search'], ['name' => 'erp_mes_magasins']]), $f), 'name');
ok('le franchisé : la Formation en lecture, pas en écriture', in_array('formation_lire', $noms, true) && !in_array('formation_ecrire', $noms, true), implode(',', $noms));
ok('ses outils : le graphique et ses magasins, pas la mémoire, le code, les SMS ni le cockpit', in_array('graphique', $noms, true) && in_array('erp_mes_magasins', $noms, true)
    && !array_intersect($noms, ['chercher_memoire', 'noter', 'lire_fichier', 'envoyer_sms', 'cockpit_lire', 'web_search', 'preparer_post_facebook']), implode(',', $noms));
tr_moi_poser($f);
[$txt, $err] = tr_outil_executer('chercher_memoire', (object) ['requete' => 'Liège'], []);
ok('un outil hors de ses droits n\'est pas exécuté, même appelé', $err && str_contains($txt, 'pas ouvert'), $txt);
tr_moi_poser(null);
tr_profils_ecrire(['franchise' => ['fonctions' => ['kpi_magasins', 'graphiques', 'inconnue'], 'budget' => '0.5']]);
ok('le back office règle un profil (fonction inconnue écartée, budget 0,50 €)', tr_profils()['franchise'] === ['fonctions' => ['kpi_magasins', 'graphiques'], 'budget' => '0.5']);
tr_profils_ecrire(['franchise' => ['fonctions' => TR_PROFILS_DEFAUT['franchise']['fonctions'], 'budget' => '0']]);

echo "Budget\n";
ok('0 € au profil : Troop ne lui répond pas (« pas encore ouvert »)', str_contains(tr_budget_refus($f), 'pas encore ouvert'));
ok('son budget à lui, mais pas celui du réseau : fermé aussi', str_contains(tr_budget_refus(['budget' => '1'] + $f), 'réseau'));
tr_reglage_ecrire('budget.reseau', '5');
ok('son budget et celui du réseau : il parle', tr_budget_refus(['budget' => '1'] + $f) === '');
ok('le PDG garde son plafond à lui (aucun refus de ce côté)', tr_budget_refus(tr_dirigeant()) === '');

echo "Graphiques\n";
$g = tr_graphique_valider(['type' => 'barres', 'titre' => 'CA', 'unite' => '€', 'etiquettes' => ['Halle', 'Corbais'], 'series' => [['nom' => '2026', 'valeurs' => [10, '12.5']]]]);
ok('un graphique propre : valeurs en nombres', $g['series'][0]['valeurs'] === [10.0, 12.5] && $g['etiquettes'] === ['Halle', 'Corbais']);
$refus = function (array $in): bool { try { tr_graphique_valider($in); return false; } catch (InvalidArgumentException $e) { return true; } };
ok('refusés : une valeur manquante, du texte, un camembert à 2 séries, 7 séries', $refus(['type' => 'barres', 'etiquettes' => ['a', 'b'], 'series' => [['nom' => 'x', 'valeurs' => [1]]]])
    && $refus(['type' => 'courbe', 'etiquettes' => ['a'], 'series' => [['nom' => 'x', 'valeurs' => ['beaucoup']]]])
    && $refus(['type' => 'camembert', 'etiquettes' => ['a'], 'series' => [['nom' => 'x', 'valeurs' => [1]], ['nom' => 'y', 'valeurs' => [2]]]])
    && $refus(['type' => 'barres', 'etiquettes' => ['a'], 'series' => array_fill(0, 7, ['nom' => 'x', 'valeurs' => [1]])]));
[$txt, $err] = tr_outil_executer('graphique', (object) ['type' => 'courbe', 'titre' => 'CA semaine', 'etiquettes' => ['S1', 'S2'], 'series' => [['nom' => 'Réseau', 'valeurs' => [1, 2]]]], ['question_id' => 1]);
ok('l\'outil graphique range le graphique avec la question (action « graphique », faite)', !$err && (int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ? AND genre = 'graphique' AND statut = 'fait' AND question_id = 1", [tr_client()]) === 1, $txt);

echo "Connexion par l'ERP\n";
[$c, $j] = http('fr', 'connexion.php', ['realm' => 'owner', 'telephone' => '0470 00 00 03', 'mot_de_passe' => 'faux']);
ok('mauvais mot de passe : 401, en français', $c === 401 && str_contains((string) ($j['erreur'] ?? ''), 'incorrect'), json_encode($j));
[$c, $j] = http('fr', 'connexion.php', ['realm' => 'consultant', 'telephone' => '0470000003', 'mot_de_passe' => 'franchise-secret']);
ok('un type de compte imposé qui n\'est pas le sien : refusé, dit pourquoi', $c === 401 && str_contains((string) ($j['erreur'] ?? ''), 'pas un compte consultant'), json_encode($j));
[$c, $j] = http('x', 'connexion.php', ['realm' => 'auto', 'telephone' => '0470000077', 'mot_de_passe' => 'peu-importe']);
ok('un téléphone inconnu de l\'ERP : « incorrect » (rien ne dit s\'il existe)', $c === 401 && str_contains((string) ($j['erreur'] ?? ''), 'incorrect'), json_encode($j));
@unlink("$tmp/erp.jsonl");
[$c, $j] = http('fr', 'connexion.php', ['realm' => 'auto', 'telephone' => '0470000003', 'mot_de_passe' => 'franchise-secret']);
$essais = array_values(array_filter(array_map(fn($l) => json_decode($l, true)['u'] ?? '', file("$tmp/erp.jsonl", FILE_IGNORE_NEW_LINES)), fn($u) => str_contains($u, '/auth/login')));
ok('le type de compte se trouve d\'après le téléphone (siège ? consultant ? franchisé : oui)', $essais === ['/api/v1/admin/auth/login', '/api/v1/consultant/auth/login', '/api/v1/owner/auth/login'], json_encode($essais));
ok('franchisé connecté : profil franchisé, ses magasins lus dans l\'ERP avec SES droits', $c === 200 && ($j['moi']['profil'] ?? '') === 'franchise'
    && array_column($j['moi']['magasins'] ?? [], 'nom') === ['Halle', 'Corbais'], json_encode($j, JSON_UNESCAPED_UNICODE));
$pers = tr_un("SELECT * FROM ai_tro_personnes WHERE client_id = ? AND telephone = '+32470000003'", [tr_client()]);
$ses = tr_un('SELECT * FROM ai_tro_sessions WHERE client_id = ? AND personne_id = ?', [tr_client(), (int) $pers['id']]);
ok('le jeton de l\'ERP est gardé chiffré, le secret du cookie en empreinte seulement', $ses && !str_contains((string) $ses['jeton'], 'tok-') && tr_dechiffrer((string) $ses['jeton']) === 'tok-owner-3'
    && strlen((string) $ses['empreinte']) === 64 && !str_contains((string) file_get_contents("$tmp/c-fr"), (string) $ses['empreinte']));
[$c, $j] = http('fr', 'etat.php');
ok('son état : qui il est, ses magasins ; ni compteurs du siège ni bout de clé', $c === 200 && ($j['moi']['nom'] ?? '') !== '' && ($j['compteurs']['depots'] ?? 1) === 0
    && ($j['cle']['fin'] ?? 'x') === '' && !isset($j['reglages']['budget.jour']) && !isset($j['reglages']['anthropic.cle']), json_encode($j, JSON_UNESCAPED_UNICODE));
foreach (['memoire.php', 'depots.php', 'reglages.php', 'caractere.php', 'credit.php', 'dossier.php', 'admin.php'] as $page) {
    [$c] = http('fr', $page);
    ok("$page : refusé au franchisé (403)", $c === 403, "HTTP $c");
}
[$c, $j] = http('fr', 'accueil.php');
ok('son accueil : sans le chiffre du réseau, sans danse', $c === 200 && $j['objectif'] === null && $j['danse'] === false && $j['texte'] === 'Hello ! Comment puis-je t\'aider ?', json_encode($j, JSON_UNESCAPED_UNICODE));

echo "Il parle à Troop\n";
$parler = function (string $qui, string $texte): string {
    global $tmp, $ps;
    $ch = curl_init("http://127.0.0.1:$ps/api/parler.php");
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['texte' => $texte]), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1'], CURLOPT_COOKIEJAR => "$tmp/c-$qui", CURLOPT_COOKIEFILE => "$tmp/c-$qui"]);
    $r = (string) curl_exec($ch); curl_close($ch); return $r;
};
@unlink("$tmp/claude.jsonl");
$r = $parler('fr', 'Combien on a vendu aujourd\'hui ?');
ok('budget du profil à 0 € : il reçoit « pas encore ouvert », sans appel à Claude', str_contains($r, 'pas encore ouvert') && !is_file("$tmp/claude.jsonl"), substr($r, -300));
tr_maj('ai_tro_personnes', (int) $pers['id'], ['budget_jour' => '1']);
$r = $parler('fr', 'Combien on a vendu aujourd\'hui ?');
$req = is_file("$tmp/claude.jsonl") ? array_map(fn($l) => json_decode($l, true), file("$tmp/claude.jsonl", FILE_IGNORE_NEW_LINES)) : [];
$corps = $req[0]['corps'] ?? $req[0]['body'] ?? $req[0] ?? [];
$outils = array_column($corps['tools'] ?? [], 'name');
$sys = (string) ($corps['system'][0]['text'] ?? '');
ok('budget ouvert : Claude est appelé', count($req) >= 1 && str_contains($r, 'event: fin'), substr($r, -300));
ok('Claude ne reçoit que SES outils (ses magasins, graphiques, Formation)', in_array('erp_mes_magasins', $outils, true) && in_array('graphique', $outils, true) && in_array('formation_lire', $outils, true)
    && !array_intersect($outils, ['chercher_memoire', 'cockpit_lire', 'lire_fichier', 'envoyer_sms', 'lancer_mission', 'web_search']), implode(',', $outils));
ok('le prompt dit à qui il parle et ce qui reste au siège', str_contains($sys, 'Tu ne parles PAS au PDG') && str_contains($sys, 'Halle (#4)'));
$conv = tr_un('SELECT * FROM ai_tro_conversations WHERE client_id = ? ORDER BY id DESC LIMIT 1', [tr_client()]);
ok('sa conversation et ses questions sont à son nom', (int) $conv['personne_id'] === (int) $pers['id']
    && (int) tr_val('SELECT COUNT(*) FROM ai_tro_questions WHERE client_id = ? AND personne_id = ?', [tr_client(), (int) $pers['id']]) === 2);
tr_inserer('ai_tro_questions', ['texte' => 'question du PDG', 'statut' => 'repondu', 'personne_id' => (int) tr_dirigeant()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$qPdg = (int) tr_val('SELECT MAX(id) FROM ai_tro_questions WHERE client_id = ?', [tr_client()]);
[$c, $j] = http('fr', 'questions.php');
ok('l\'onglet Questions : les siennes seulement', $c === 200 && count($j['questions']) === 2 && !in_array('question du PDG', array_column($j['questions'], 'texte'), true) && $j['missions'] === []);
[$c] = http('fr', "questions.php?id=$qPdg");
ok('une question du PDG par son numéro : introuvable pour lui', $c === 404, "HTTP $c");

echo "Ses magasins par l'ERP\n";
$sesFr = tr_un('SELECT * FROM ai_tro_sessions WHERE client_id = ? AND personne_id = ? ORDER BY id DESC LIMIT 1', [tr_client(), (int) $pers['id']]);
tr_moi_poser(tr_personne((int) $pers['id'])); $GLOBALS['TR_SESSION'] = $sesFr;
ok('erp_mes_magasins : une route de son réalm, lue avec SON jeton', str_contains(tr_erp_moi_lire('/owner/network/dashboard/today', []), '1234.5')
    && str_contains((string) file_get_contents("$tmp/erp.jsonl"), 'Bearer tok-owner-3'));
$refus = function (string $ch, array $p = []) { try { tr_erp_moi_lire($ch, $p); return false; } catch (InvalidArgumentException $e) { return true; } };
ok('refusé : une route d\'un autre réalm, l\'authentification, un magasin qui n\'est pas le sien', $refus('/consultant/shops') && $refus('/owner/auth/login') && $refus('/owner/shops', ['shopId' => '9']));
tr_q("UPDATE ai_tro_sessions SET jeton_expire = 0 WHERE id = ? AND client_id = ?", [(int) $sesFr['id'], tr_client()]); $GLOBALS['TR_SESSION'] = tr_un('SELECT * FROM ai_tro_sessions WHERE id = ? AND client_id = ?', [(int) $sesFr['id'], tr_client()]);
ok('jeton expiré : renouvelé auprès de l\'ERP, gardé chiffré', tr_erp_jeton_moi() === 'tok-owner-neuf'
    && tr_dechiffrer((string) tr_val('SELECT jeton FROM ai_tro_sessions WHERE id = ? AND client_id = ?', [(int) $sesFr['id'], tr_client()])) === 'tok-owner-neuf');
tr_moi_poser(null); unset($GLOBALS['TR_SESSION']);

echo "Consultant\n";
[$c, $j] = http('co', 'connexion.php', ['realm' => 'auto', 'telephone' => '+32470000002', 'mot_de_passe' => 'conseil-secret']);
ok('consultant connecté : ses magasins (Halle, Gosselies)', $c === 200 && ($j['moi']['profil'] ?? '') === 'consultant' && array_column($j['moi']['magasins'], 'id') === [4, 9]);

echo "Le siège et le back office\n";
[$c] = http('pdg', 'admin.php');
ok('back office sans connexion : 401, même avant l\'ouverture', $c === 401, "HTTP $c");
// La porte provisoire (R35) : tant que l'accès est fermé, le mot de passe de la porte est celui du PDG (rien ne change).
[$c] = http('porte', 'admin.php', null, true);
[$c2, $j2] = http('porte', 'etat.php', null, true);
ok('accès fermé : derrière la porte, sans session de l\'ERP, c\'est le PDG (back office, état)', $c === 200 && $c2 === 200 && ($j2['moi']['profil'] ?? '') === 'pdg', "$c $c2");
ok('… et ce PDG est le dirigeant du client, une vraie personne (jamais le numéro 0)', ($j2['moi']['id'] ?? 0) === (int) tr_dirigeant()['id'] && $j2['moi']['id'] > 0, json_encode($j2['moi'] ?? null));
/** bin/sante.sh (le contrôle du déploiement) contre la porte : [code de sortie, sortie]. */
$sante = function () use ($tmp, $pp): array {
    file_put_contents("$tmp/porte.motdepasse", "mot-de-passe-de-la-porte\n");
    exec('bash ' . escapeshellarg(dirname(__DIR__) . '/bin/sante.sh') . ' --local --porte ' . escapeshellarg("$tmp/porte.motdepasse") . " http://127.0.0.1:$pp 2>&1", $o, $rc);
    return [$rc, implode("\n", $o)];
};
[$rc, $so] = $sante();
ok('sante.sh, accès fermé : 401 sans la porte, 200 et du JSON avec', $rc === 0 && str_contains($so, 'HTTP 401') && str_contains($so, 'HTTP 200'), $so);
[$c, $j] = http('pdg', 'connexion.php', ['realm' => 'admin', 'telephone' => '+32470000001', 'mot_de_passe' => 'pdg-secret']);
ok('premier compte du siège : il devient le PDG (mise en route)', $c === 200 && ($j['moi']['profil'] ?? '') === 'pdg' && tr_pdg_telephones() === ['+32470000001'], json_encode($j));
[$c, $j] = http('adj', 'connexion.php', ['realm' => 'admin', 'telephone' => '+32470000004', 'mot_de_passe' => 'adjoint-secret']);
ok('un second compte du siège : consultant par défaut, pas PDG', $c === 200 && ($j['moi']['profil'] ?? '') === 'consultant');
[$c] = http('adj', 'admin.php');
ok('… et le back office lui est fermé (403)', $c === 403, "HTTP $c");
[$c, $j] = http('pdg', 'admin.php');
ok('le PDG ouvre le back office : fonctions, profils, personnes, postes, humeurs, danses', $c === 200 && count($j['acces']['fonctions']) === count(TR_FONCTIONS)
    && count($j['acces']['personnes']) === 4 && count($j['postes']) === 12 && count($j['danses']) === 10 && isset($j['humeurs']['bilans'][5]), is_array($j) ? implode(',', array_keys($j)) : (string) $j);
[$c, $j] = http('pdg', 'admin.php', ['op' => 'pdg', 'telephones' => '+32470000004']);
ok('il ne peut pas s\'enlever lui-même de la liste des PDG', $c === 422 && str_contains((string) $j['erreur'], 'ton propre téléphone'));
[$c, $j] = http('pdg', 'admin.php', ['op' => 'personne', 'id' => (int) $pers['id'], 'nom' => 'Sophie (Halle)', 'telephone' => '+32470000003', 'profil' => 'franchise',
    'magasins' => [['id' => 4, 'nom' => 'Halle']], 'plus' => ['web'], 'moins' => ['commandes'], 'budget' => '0.8', 'actif' => true]);
$p2 = tr_personne((int) $pers['id']);
ok('il règle une personne : nom, un seul magasin, +web −commandes, 0,80 €', $c === 200 && $p2['nom'] === 'Sophie (Halle)' && count($p2['magasins']) === 1
    && $p2['plus'] === ['web'] && $p2['moins'] === ['commandes'] && $p2['budget'] === '0.8', json_encode($j));
[$c] = http('pdg', 'admin.php', ['op' => 'poste', 'id' => 'directeur-financier', 'nom' => 'Directrice financière', 'mots' => 'trésor, banque', 'actif' => true]);
ok('il renomme un poste et lui ajoute des mots : Troop le devine', $c === 200 && tr_roles()['directeur-financier'][0] === 'Directrice financière' && tr_role_devine('on parle à la banque ?') === 'directeur-financier');
[$c] = http('pdg', 'admin.php', ['op' => 'poste', 'id' => 'recruteur', 'actif' => false]);
ok('il désactive un poste : hors de la matrice et de l\'équipe', $c === 200 && !isset(tr_roles()['recruteur']) && count(tr_equipe()) === 11 && !str_contains(tr_roles_texte(), 'recruteur'));
[$c] = http('pdg', 'admin.php', ['op' => 'humeurs', 'bilans' => ['1' => 'aux anges', '5' => 'furax'], 'crier' => false]);
ok('il renomme les humeurs et coupe le cri', $c === 200 && tr_humeurs()['bilans'][1] === 'aux anges' && tr_humeurs()['bilans'][5] === 'furax' && !tr_humeurs()['crier']);
[$c] = http('pdg', 'admin.php', ['op' => 'danse', 'seuil' => 110, 'duree' => 8, 'danses' => ['03_disco', '07_dab'], 'salut' => false, 'texte' => 'objectif pulvérisé']);
$d = tr_danse_cfg();
ok('il règle la danse : 110 %, 8 s, deux danses, pas au salut', $c === 200 && $d['seuil'] === 110 && $d['duree'] === 8 && $d['danses'] === ['03_disco', '07_dab'] && !$d['salut'] && $d['texte'] === 'objectif pulvérisé');
ok('… et elle suit : 105 % ne danse plus, 112 % danse à l\'ouverture mais pas au salut', !tr_danse_pour(['pct' => 105], 'ouverture') && tr_danse_pour(['pct' => 112], 'ouverture') && !tr_danse_pour(['pct' => 112], 'salut'));
[$c, $j] = http('pdg', 'admin.php', ['op' => 'danse', 'danses' => ['99_inconnue']]);
ok('une danse inconnue seule : refusée', $c === 422);
[$c] = http('pdg', 'admin.php', ['op' => 'parametre', 'cle' => 'humour', 'valeur' => 40]);
ok('il règle un curseur du caractère (humour 40, nouvelle version)', $c === 200 && tr_val("SELECT texte FROM ai_tro_regles WHERE client_id = ? AND type = 'parametre' AND cle = 'humour'", [tr_client()]) === '40');

echo "L'ouverture\n";
[$c, $j] = http('anonyme', 'etat.php');
ok('fermé (par défaut) : sans connexion ni porte, 401 (fermé par défaut, lot 2), jamais le PDG', $c === 401 && ($j['connexion'] ?? false) === true, "HTTP $c");
[$c] = http('pdg', 'admin.php', ['op' => 'ouverture', 'ouvert' => true]);
[$c2] = http('anonyme', 'etat.php');
[$c3, $j3] = http('fr', 'etat.php');
[$c4, $j4] = http('pdg', 'etat.php');
ok('ouvert : sans connexion, 401 ; le franchisé et le PDG connectés passent', $c === 200 && $c2 === 401 && $c3 === 200 && $c4 === 200 && ($j4['moi']['profil'] ?? '') === 'pdg', "$c $c2 $c3 $c4");
// R35 : ouvert, la porte laisse atteindre la page de connexion, mais son mot de passe n'est plus une identité.
$non401 = [];
foreach (['admin.php', 'reglages.php', 'memoire.php', 'etat.php', 'questions.php'] as $page) { [$c] = http('porte', $page, null, true); if ($c !== 401) $non401[] = "$page $c"; }
ok('ouvert : derrière la porte, sans session de l\'ERP, personne — 401 partout (back office, réglages…), jamais le PDG', $non401 === [], implode(', ', $non401));
[$c, $j] = http('porte', 'connexion.php', null, true);
ok('… la page de connexion, elle, répond : « pas connecté »', $c === 200 && ($j['connecte'] ?? true) === false && array_key_exists('moi', $j) && $j['moi'] === null, json_encode($j));
[$c, $j] = http('porte-pdg', 'connexion.php', ['realm' => 'admin', 'telephone' => '+32470000001', 'mot_de_passe' => 'pdg-secret'], true);
[$c2] = http('porte-pdg', 'admin.php', null, true);
ok('… et le PDG qui s\'y connecte par l\'ERP retrouve son back office', $c === 200 && ($j['moi']['profil'] ?? '') === 'pdg' && $c2 === 200, "$c $c2");
[$rc, $so] = $sante();
ok('sante.sh, accès ouvert : la porte passe, l\'application demande la connexion de l\'ERP (le déploiement reste vert)', $rc === 0, $so);
[$c] = http('fr', 'connexion.php', ['op' => 'deconnexion']);
[$c2] = http('fr', 'etat.php');
ok('déconnecté : sa session ne vaut plus rien', $c === 200 && $c2 === 401, "HTTP $c2");
tr_maj('ai_tro_personnes', (int) $pers['id'], ['actif' => 0]);
@unlink("$tmp/erp.jsonl");
[$c, $j] = http('fr', 'connexion.php', ['realm' => 'auto', 'telephone' => '+32470000003', 'mot_de_passe' => 'franchise-secret']);
$essais = array_values(array_filter(array_map(fn($l) => json_decode($l, true)['u'] ?? '', file("$tmp/erp.jsonl", FILE_IGNORE_NEW_LINES)), fn($u) => str_contains($u, '/auth/login')));
ok('déjà connu au back office : son type de compte est essayé d\'abord (un seul appel)', $essais === ['/api/v1/owner/auth/login'], json_encode($essais));
ok('suspendu au back office : il ne peut plus se connecter', $c === 401 && str_contains((string) $j['erreur'], 'suspendu'));

echo "Le dirigeant est une personne (lot 2, tâche 5)\n";
tr_moi_poser(null); unset($GLOBALS['TR_SESSION']);
ok('sans session, c\'est le dirigeant du client', tr_moi()['id'] === tr_dirigeant()['id'] && tr_moi()['id'] > 0);
ok('plus aucune ligne à la personne 0', (int) tr_val('SELECT COUNT(*) FROM ai_tro_questions WHERE client_id = ? AND personne_id = 0', [tr_client()]) === 0);
$dir = tr_dirigeant();
ok('le premier compte du siège a pris le dirigeant sans téléphone (il garde son histoire)', $dir['telephone'] === '+32470000001' && $dir['nom'] === 'Dirigeant'
    && (int) tr_val("SELECT COUNT(*) FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg'", [tr_client()]) === 1, json_encode($dir, JSON_UNESCAPED_UNICODE));
$refusDir = '';
try { tr_personne_ecrire(['id' => $dir['id'], 'nom' => 'Dirigeant', 'telephone' => $dir['telephone'], 'profil' => 'consultant', 'actif' => true]); }
catch (InvalidArgumentException $e) { $refusDir = $e->getMessage(); }
ok('le dernier dirigeant actif ne perd pas son profil (il en faut toujours un)', str_contains($refusDir, 'toujours un dirigeant actif') && tr_dirigeant()['id'] === $dir['id'], $refusDir);

echo "La connexion quand il y a plusieurs clients (lot 2, tâche 5)\n";
$refusCreer = '';
try { tr_client_creer('Client 2', 'client-2'); } catch (InvalidArgumentException $e) { $refusCreer = $e->getMessage(); }
ok('un deuxième client sans téléphone de dirigeant, le premier actif : refusé, dit pourquoi, rien de créé',
    $refusCreer === 'un autre client est actif : le téléphone du dirigeant est obligatoire (son numéro de connexion à l\'ERP, +32…)'
    && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients') === 1 && (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_personnes WHERE nom = 'Dirigeant'") === 1, $refusCreer);
$c2 = tr_client_creer('Client 2', 'client-2', '0470 00 00 05');
tr_client_fixer($c2); tr_reglage_ecrire('erp.url', "http://127.0.0.1:$pe/api/v1"); tr_client_fixer(1);   // son ERP : un réglage à lui (tâche 7)
ok('un client créé a son dirigeant (une personne « Dirigeant », profil pdg)', (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg' AND actif = 1 AND nom = 'Dirigeant'", [$c2]) === 1);
$dir2 = tr_un_brut("SELECT id, telephone FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg'", [$c2]);
ok('… à son téléphone normalisé comme à la connexion, que le réglage acces.pdg du client 2 tient aussi', $dir2['telephone'] === '+32470000005'
    && tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'acces.pdg'", [$c2]) === '+32470000005', json_encode($dir2));
[$c, $j] = http('dir2', 'connexion.php', ['realm' => 'auto', 'telephone' => '+32470000005', 'mot_de_passe' => 'dirigeant2-secret']);
$ses = tr_un_brut('SELECT client_id, personne_id FROM ai_tro_sessions ORDER BY id DESC LIMIT 1');
[$c2e, $j2e] = http('dir2', 'etat.php');
ok('… et ce dirigeant se connecte par connexion.php : PDG de SON client, la session y naît', $c === 200 && ($j['moi']['id'] ?? 0) === (int) $dir2['id'] && ($j['moi']['profil'] ?? '') === 'pdg'
    && (int) $ses['client_id'] === $c2 && (int) $ses['personne_id'] === (int) $dir2['id'] && $c2e === 200 && ($j2e['moi']['id'] ?? 0) === (int) $dir2['id'],
    "HTTP $c " . json_encode($j, JSON_UNESCAPED_UNICODE));
tr_client_fixer($c2);
$coB = tr_personne_ecrire(['nom' => 'Conseil chez B', 'telephone' => '+32470000002', 'profil' => 'consultant', 'actif' => true]);   // le même numéro que le consultant du client 1
tr_client_fixer(1);
$sessions = static fn(): int => (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_sessions');
$avant = $sessions();
[$c, $j] = http('co2', 'connexion.php', ['realm' => 'auto', 'telephone' => '+32470000002', 'mot_de_passe' => 'conseil-secret']);
ok('un numéro chez deux clients, sans dire lequel : 400 « précisez le client », aucune session', $c === 400 && ($j['erreur'] ?? '') === 'ce numéro est dans plusieurs clients : précisez le client'
    && $sessions() === $avant, "HTTP $c " . json_encode($j, JSON_UNESCAPED_UNICODE));
[$c, $j] = http('co2', 'connexion.php', ['realm' => 'auto', 'telephone' => '+32470000002', 'mot_de_passe' => 'conseil-secret', 'client' => 'client-2']);
$ses = tr_un_brut('SELECT client_id, personne_id FROM ai_tro_sessions ORDER BY id DESC LIMIT 1');
ok('… avec le bon client : connecté, la session naît chez ce client, à sa personne de ce client', $c === 200 && ($j['moi']['id'] ?? 0) === $coB
    && (int) $ses['client_id'] === $c2 && (int) $ses['personne_id'] === $coB, "HTTP $c " . json_encode($j, JSON_UNESCAPED_UNICODE));
[$c, $j] = http('co2', 'etat.php');
ok('… et ses pages suivantes sont celles de ce client (la session fixe le client)', $c === 200 && ($j['moi']['id'] ?? 0) === $coB, "HTTP $c");
[$cMdp, $jMdp] = http('co3', 'connexion.php', ['realm' => 'auto', 'telephone' => '+32470000002', 'mot_de_passe' => 'faux', 'client' => 'client-1']);
[$c, $j] = http('co3', 'connexion.php', ['realm' => 'auto', 'telephone' => '+32470000002', 'mot_de_passe' => 'conseil-secret', 'client' => 'client-inconnu']);
ok('un client qui n\'est pas le sien : le même 401 qu\'un mauvais mot de passe', $cMdp === 401 && $c === 401 && $j === $jMdp && $j === ['erreur' => 'Téléphone ou mot de passe incorrect.'],
    "$cMdp " . json_encode($jMdp, JSON_UNESCAPED_UNICODE) . " / $c " . json_encode($j, JSON_UNESCAPED_UNICODE));
@unlink("$tmp/erp.jsonl");
[$c, $j] = http('x2', 'connexion.php', ['realm' => 'auto', 'telephone' => '0470000088', 'mot_de_passe' => 'peu-importe']);
ok('un numéro inconnu partout quand deux clients sont actifs : le même 401, sans demander à l\'ERP', $c === 401 && $j === $jMdp && !is_file("$tmp/erp.jsonl"), "HTTP $c " . json_encode($j, JSON_UNESCAPED_UNICODE));
[$c, $j] = http('anonyme2', 'etat.php');
[$cc, $jc] = http('anonyme2', 'connexion.php');
ok('deux clients actifs, sans session : les pages répondent 401, la page de connexion « pas connecté »', $c === 401 && ($j['connexion'] ?? false) === true
    && $cc === 200 && ($jc['connecte'] ?? true) === false && $jc['moi'] === null, "$c $cc " . json_encode($jc));
[$c, $j] = http('pdg2', 'connexion.php', ['realm' => 'admin', 'telephone' => '+32470000001', 'mot_de_passe' => 'pdg-secret']);
[$c2p, $j2p] = http('pdg2', 'etat.php');
ok('… et la connexion marche : un numéro d\'un seul client s\'y connecte sans le nommer', $c === 200 && ($j['moi']['id'] ?? 0) === $dir['id'] && $c2p === 200
    && (int) tr_val_brut('SELECT client_id FROM ai_tro_sessions ORDER BY id DESC LIMIT 1') === 1, "$c $c2p " . json_encode($j, JSON_UNESCAPED_UNICODE));

echo "La page de connexion sans client, et le cookie d'un client suspendu (lot 2, tâche 6)\n";
[$c, $j] = http('anonyme3', 'connexion.php');
ok('deux clients actifs, sans session : la page de connexion ne dit rien de l\'ouverture (« ouvert » : null, aucun client n\'est fixé)', $c === 200
    && is_array($j) && array_key_exists('ouvert', $j) && $j['ouvert'] === null && ($j['connecte'] ?? true) === false, "$c " . json_encode($j));
tr_q_brut("UPDATE ai_tro_clients SET statut = 'suspendu' WHERE id = ?", [$c2]);
copy("$tmp/c-dir2", "$tmp/c-dir2-ailleurs");   // le même cookie resté, pour se connecter ailleurs
[$cg, $jg] = http('dir2', 'connexion.php');
[$ce, $je] = http('dir2', 'etat.php');
ok('le cookie resté d\'un client suspendu ne ferme pas la page de connexion : « pas connecté » ; les autres pages gardent leur 403', $cg === 200
    && ($jg['connecte'] ?? true) === false && is_array($jg) && $jg['moi'] === null && $ce === 403, "$cg " . json_encode($jg) . " / $ce " . json_encode($je));
[$cd, $jd] = http('dir2', 'connexion.php', ['op' => 'deconnexion']);
[$ce2, $je2] = http('dir2', 'etat.php');
ok('… la déconnexion répond et efface le cookie (ensuite : la connexion demandée, plus le 403)', $cd === 200 && ($jd['connecte'] ?? true) === false
    && $ce2 === 401 && ($je2['connexion'] ?? false) === true, "$cd " . json_encode($jd) . " / $ce2 " . json_encode($je2));
[$cl, $jl] = http('dir2-ailleurs', 'connexion.php', ['realm' => 'admin', 'telephone' => '+32470000001', 'mot_de_passe' => 'pdg-secret']);
[$cl2, $jl2] = http('dir2-ailleurs', 'etat.php');
ok('… et, ce cookie encore là, la connexion d\'un compte d\'un autre client marche : sa session naît chez lui', $cl === 200 && ($jl['moi']['id'] ?? 0) === $dir['id']
    && (int) tr_val_brut('SELECT client_id FROM ai_tro_sessions ORDER BY id DESC LIMIT 1') === 1 && $cl2 === 200 && ($jl2['moi']['id'] ?? 0) === $dir['id'],
    "$cl " . json_encode($jl, JSON_UNESCAPED_UNICODE) . " / $cl2");
tr_q_brut("UPDATE ai_tro_clients SET statut = 'actif' WHERE id = ?", [$c2]);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
