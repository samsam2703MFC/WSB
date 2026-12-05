<?php
// ============================================================================
//  Trooper — l'accès (29/11/2026, Sam : « je l'ouvre à moi, aux franchisés et aux consultants » ; budget au back
//  office, périmètre réglé par personne ; lot 3 du socle, Task 1 : la connexion par code SMS) : profils, fonctions,
//  budget, connexion, cloisonnement, back office, graphiques. Sans réseau : SQLite, faux SMSAPI (faux_smsapi.php : le
//  code de connexion se lit dans son journal), faux Claude (faux_claude.php), faux cockpit (faux_cockpit.php,
//  connexions semées par outils_test.php : les outils du cockpit existent, le franchisé ne les a pas), vraies pages, et
//  bin/sante.sh contre elles. Le faux ERP (faux_erp.php) ne sert plus qu'au protocole de l'ERP (tr_erp_http), que la
//  connexion TF Buddy du lot 4 reprendra : ni la connexion ni les outils ne l'appellent. Lot 2, tâche 5 : le
//  dirigeant, une vraie personne ; tâche 6 : la page de connexion sans client, et le cookie resté d'un client
//  suspendu ; lot 3 : un numéro chez plusieurs clients choisit son compte. Ports 18944 (faux ERP), 18945 (le site),
//  18946 (faux Claude), 18947 (faux cockpit), 18949 (faux SMSAPI, puis un site à la base illisible pour sante.sh).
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
putenv("TROOPER_SMSAPI_URL=http://127.0.0.1:$pp");
putenv("FAUX_JOURNAL=$tmp/claude.jsonl");
putenv("FAUX_ERP_JOURNAL=$tmp/erp.jsonl");
putenv("FAUX_COCKPIT_JOURNAL=$tmp/cockpit.jsonl");
putenv("FAUX_SMS_JOURNAL=$tmp/sms.jsonl");
tr_test_serveur(__DIR__ . '/faux_erp.php', $pe, $tmp);
tr_test_serveur(__DIR__ . '/faux_claude.php', $pc, $tmp);
tr_test_serveur(__DIR__ . '/faux_cockpit.php', $pk, $tmp);
$fauxSms = tr_test_serveur(__DIR__ . '/faux_smsapi.php', $pp, $tmp);
tr_test_serveur($site, $ps, $tmp);
require dirname(__DIR__) . '/src/tout.php';
tr_plateforme_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);   // la clé de la plateforme (lot 2)
tr_plateforme_reglage_ecrire('sms.plateforme_cle', 'sms-test-jeton-factice-1234567890', true);   // les codes partent à son nom (lot 3)
tr_test_semer_connexions($pk);

// Les personnes du client 1, posées au back office (la connexion n'en crée aucune, lot 3) ; numéros factices. Le PDG
// est le dirigeant du client, au téléphone de sa création (TR_TEST_TEL_CLIENT_1).
tr_personne_ecrire(['nom' => 'Franchisé Halle', 'telephone' => '+32470000003', 'profil' => 'franchise', 'actif' => true,
    'magasins' => [['id' => 4, 'nom' => 'Halle'], ['id' => 7, 'nom' => 'Corbais']]]);
tr_personne_ecrire(['nom' => 'Consultant', 'telephone' => '+32470000002', 'profil' => 'consultant', 'actif' => true,
    'magasins' => [['id' => 4, 'nom' => 'Halle'], ['id' => 9, 'nom' => 'Gosselies']]]);
tr_personne_ecrire(['nom' => 'Adjoint du siège', 'telephone' => '+32470000004', 'profil' => 'consultant', 'actif' => true]);

/** Une requête HTTP à la page, avec le cookie de la personne ($qui : son fichier de cookies). Chaque requête vient
 *  d'une adresse neuve (X-Forwarded-For, que pose le relais du serveur) : le frein par adresse est éprouvé dans
 *  connexion_sms.php, pas ici. $basic : des identifiants Basic (l'ancienne porte d'Apache). Rend [code, json]. */
function http(string $qui, string $chemin, ?array $corps = null, bool $basic = false): array {
    global $tmp, $ps;
    static $n = 0; $n++;
    $ch = curl_init("http://127.0.0.1:$ps/api/$chemin");
    $h = ['Accept: application/json', 'X-Forwarded-For: 198.18.' . intdiv($n, 250) . '.' . ($n % 250 + 1)];
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; $h[] = 'X-Trooper: 1'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps)); }
    if ($basic) curl_setopt($ch, CURLOPT_USERPWD, 'trooper:mot-de-passe-de-la-porte');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_COOKIEJAR => "$tmp/c-$qui", CURLOPT_COOKIEFILE => "$tmp/c-$qui", CURLOPT_TIMEOUT => 60]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true) ?? $r];
}
/** Les SMS partis (le journal du faux SMSAPI). Le code part après la réponse (sa durée ne dit rien du numéro) : une
 *  requête de plus au site d'abord, que php -S ne sert qu'une fois la précédente finie. */
function sms_partis(): array {
    global $tmp;
    http('barriere', 'connexion.php');
    return is_file("$tmp/sms.jsonl") ? array_map(fn($l) => json_decode($l, true), file("$tmp/sms.jsonl", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) : [];
}
/** Le code du dernier SMS parti vers ce numéro, '' s'il n'y en a pas. */
function dernier_code(string $tel): string {
    $chiffres = tr_tel_normaliser($tel);
    $l = array_values(array_filter(sms_partis(), fn($s) => ($s['to'] ?? '') === $chiffres));
    return $l && preg_match('/\b(\d{6})\b/', (string) end($l)['message'], $m) ? $m[1] : '';
}
/** Se connecter par code SMS, comme à l'écran : le code demandé, lu dans le SMS parti, vérifié ; un numéro chez
 *  plusieurs clients choisit ensuite son compte ($client). Les freins (TR_SMS_FREINS) repartent de
 *  zéro d'abord : ils sont éprouvés dans connexion_sms.php. Rend [code, json] de la dernière étape. */
function connecter(string $qui, string $tel, ?int $client = null): array {
    tr_q_brut('DELETE FROM ai_tro_sms_freins');
    http($qui, 'connexion.php', ['op' => 'code', 'telephone' => $tel]);
    $r = http($qui, 'connexion.php', ['op' => 'verifier', 'telephone' => $tel, 'code' => dernier_code($tel)]);
    if ($client !== null && $r[0] === 200 && !isset($r[1]['connecte'])) $r = http($qui, 'connexion.php', ['op' => 'choisir', 'client_id' => $client]);
    return $r;
}
/** bin/sante.sh (le contrôle du déploiement) contre un site : [code de sortie, sortie]. */
$sante = function (int $port): array {
    exec('bash ' . escapeshellarg(dirname(__DIR__) . '/bin/sante.sh') . " --local http://127.0.0.1:$port 2>&1", $o, $rc);
    return [$rc, implode("\n", $o)];
};
$json = static fn($j): string => is_array($j) ? (string) json_encode($j, JSON_UNESCAPED_UNICODE) : (string) $j;

echo "Profils et fonctions\n";
$f = ['id' => 5, 'nom' => 'Franchisé Halle', 'telephone' => '+32470000099', 'profil' => 'franchise', 'magasins' => [['id' => 4, 'nom' => 'Halle']],
    'plus' => [], 'moins' => [], 'budget' => null, 'actif' => 1, 'derniere' => null];
// Les fonctions suivent les connexions du client (lot 4, Task 2) : ni GitHub, ni SMSAPI, ni TF Buddy (réservé) ici, donc ni
// le code, ni les SMS, ni les KPI de ses magasins, ni les commandes (tests/outils_connexion.php les branche)
ok('le PDG (le dirigeant du client) a toutes les fonctions du client', tr_fonctions_de(tr_dirigeant()) === array_keys(tr_fonctions())
    && !array_intersect(['kpi_magasins', 'commandes', 'code', 'sms'], tr_fonctions_de(tr_dirigeant())) && in_array('reseau_kpi', tr_fonctions_de(tr_dirigeant()), true));
ok('un franchisé a celles de son profil (KPI, commandes, graphiques, Formation), parmi celles du client : graphiques, Formation', tr_fonctions_de($f) === ['graphiques', 'formation_lire']);
ok('une fonction ajoutée, une retirée', tr_fonctions_de(['plus' => ['web'], 'moins' => ['formation_lire']] + $f) === ['graphiques', 'web']);
ok('suspendu : aucune fonction', tr_fonctions_de(['actif' => 0] + $f) === []);
$tous = array_column(tr_outils('troop'), 'name');
ok('les connexions semées : le PDG a les outils du cockpit et de la Formation', !array_diff(['cockpit_lire', 'formation_lire', 'formation_ecrire', 'photos_taches'], $tous), implode(',', $tous));
ok('les outils de la connexion TF Buddy (lot 4) ne sont proposés à personne, même au PDG', !array_intersect($tous, ['erp_mes_magasins', 'mediatheque_erp']), implode(',', $tous));
$noms = array_column(tr_outils_permis(array_merge(tr_outils('troop'), [['name' => 'web_search'], ['name' => 'erp_mes_magasins']]), $f), 'name');
ok('le franchisé : la Formation en lecture, pas en écriture', in_array('formation_lire', $noms, true) && !in_array('formation_ecrire', $noms, true), implode(',', $noms));
ok('ses outils : le graphique, pas ses magasins par l\'ERP (TF Buddy, réservé), ni la mémoire, le code, les SMS ou le cockpit', in_array('graphique', $noms, true)
    && !array_intersect($noms, ['erp_mes_magasins', 'chercher_memoire', 'noter', 'lire_fichier', 'envoyer_sms', 'cockpit_lire', 'web_search', 'preparer_post_facebook']), implode(',', $noms));
tr_moi_poser($f);
[$txt, $err] = tr_outil_executer('chercher_memoire', (object) ['requete' => 'Liège'], []);
ok('un outil hors de ses droits n\'est pas exécuté, même appelé', $err && str_contains($txt, 'pas ouvert'), $txt);
tr_moi_poser(null);
tr_profils_ecrire(['franchise' => ['fonctions' => ['kpi_magasins', 'graphiques', 'inconnue'], 'budget' => '0.5']]);
ok('le back office règle un profil (fonction inconnue écartée, Formation décochée, les cachées gardées, budget 0,50 €)',
    tr_profils()['franchise'] === ['fonctions' => ['kpi_magasins', 'commandes', 'graphiques'], 'budget' => '0.5'], json_encode(tr_profils()['franchise']));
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


echo "La connexion par code SMS\n";
tr_q_brut('DELETE FROM ai_tro_sms_freins');
http('fr', 'connexion.php', ['op' => 'code', 'telephone' => '0470 00 00 03']);
$bon = dernier_code('0470 00 00 03');
[$c, $j] = http('fr', 'connexion.php', ['op' => 'verifier', 'telephone' => '0470 00 00 03', 'code' => $bon === '000000' ? '111111' : '000000']);
ok('un code faux : 401, en français, aucune session', $bon !== '' && $c === 401 && $j === ['erreur' => 'Code faux ou expiré.'], "HTTP $c " . $json($j));
$partis = count(sms_partis());
http('x', 'connexion.php', ['op' => 'code', 'telephone' => '0470000077']);
[$c, $j] = http('x', 'connexion.php', ['op' => 'verifier', 'telephone' => '0470000077', 'code' => '123456']);
ok('un numéro inconnu : le même 401, et aucun SMS parti (rien ne dit s\'il existe)', $c === 401 && $j === ['erreur' => 'Code faux ou expiré.'] && count(sms_partis()) === $partis, "HTTP $c " . $json($j));
@unlink("$tmp/erp.jsonl");
[$c, $j] = connecter('fr', '0470 00 00 03');
ok('franchisé connecté par son code : profil franchisé, ses magasins du back office (Halle, Corbais)', $c === 200 && ($j['connecte'] ?? false) === true
    && ($j['moi']['profil'] ?? '') === 'franchise' && array_column($j['moi']['magasins'] ?? [], 'nom') === ['Halle', 'Corbais'] && ($j['client']['id'] ?? 0) === tr_client(), $json($j));
ok('… sans un seul appel à l\'ERP (ni identifiants, ni jeton, ni magasins lus là-bas)', !is_file("$tmp/erp.jsonl"));
$pers = tr_un("SELECT * FROM ai_tro_personnes WHERE client_id = ? AND telephone = '+32470000003'", [tr_client()]);
$ses = tr_un('SELECT * FROM ai_tro_sessions WHERE client_id = ? AND personne_id = ? ORDER BY id DESC LIMIT 1', [tr_client(), (int) $pers['id']]);
ok('la session : la personne et son client, aucun jeton ; le secret du cookie en empreinte seulement ; 30 jours, un instant UTC', is_array($ses)
    && array_keys($ses) === ['id', 'client_id', 'personne_id', 'empreinte', 'expire', 'cree', 'vu', 'support'] && (int) $ses['support'] === 0 && strlen((string) $ses['empreinte']) === 64
    && !str_contains((string) file_get_contents("$tmp/c-fr"), (string) $ses['empreinte']) && abs((int) $ses['expire'] - (time() + 30 * 86400)) < 300, $json($ses));
[$c, $j] = http('fr', 'etat.php');
ok('son état : qui il est, ses magasins ; ni compteurs du siège ni bout de clé', $c === 200 && ($j['moi']['nom'] ?? '') !== '' && ($j['compteurs']['depots'] ?? 1) === 0
    && ($j['cle']['fin'] ?? 'x') === '' && !isset($j['reglages']['budget.jour']) && !isset($j['reglages']['anthropic.cle']), $json($j));
foreach (['memoire.php', 'depots.php', 'reglages.php', 'caractere.php', 'credit.php', 'dossier.php', 'admin.php'] as $page) {
    [$c] = http('fr', $page);
    ok("$page : refusé au franchisé (403)", $c === 403, "HTTP $c");
}
[$c, $j] = http('fr', 'accueil.php');
ok('son accueil : sans le chiffre du réseau, sans danse', $c === 200 && $j['objectif'] === null && $j['danse'] === false && $j['texte'] === 'Hello ! Comment puis-je t\'aider ?', $json($j));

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
ok('Claude ne reçoit que SES outils (graphiques, Formation ; ses magasins par l\'ERP attendent TF Buddy)', in_array('graphique', $outils, true) && in_array('formation_lire', $outils, true)
    && !array_intersect($outils, ['erp_mes_magasins', 'mediatheque_erp', 'chercher_memoire', 'cockpit_lire', 'lire_fichier', 'envoyer_sms', 'lancer_mission', 'web_search']), implode(',', $outils));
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

echo "L'ERP attend la connexion TF Buddy (lot 4)\n";
tr_moi_poser(tr_personne((int) $pers['id']));
@unlink("$tmp/erp.jsonl");
[$txt, $err] = tr_outil_executer('erp_mes_magasins', (object) ['chemin' => '/owner/shops'], []);
ok('erp_mes_magasins, appelé quand même : « pas de connexion à TF Buddy », sans appel à l\'ERP', $err && $txt === 'pas de connexion à TF Buddy pour ce compte' && !is_file("$tmp/erp.jsonl"), $txt);
$refusErp = '';
try { tr_erp_moi_lire('/owner/shops', []); } catch (InvalidArgumentException $e) { $refusErp = $e->getMessage(); }
ok('… plus de jeton ni de réalm de l\'ERP dans une session : la lecture de ses magasins le dit', tr_erp_jeton_moi() === '' && tr_erp_realm_moi() === ''
    && str_contains($refusErp, 'protocole TF Buddy'), $refusErp);
tr_moi_poser(null);
ok('ses routes restent écrites (TR_ERP_ROUTES), pour le lot 4', in_array('/owner/network/dashboard/today', TR_ERP_ROUTES['owner'] ?? [], true) && in_array('/consultant/shops', TR_ERP_ROUTES['consultant'] ?? [], true));
[$codeErp, $corpsErp] = tr_erp_http('GET', '/owner/network/dashboard/today', null, 'tok-owner-3');
ok('le protocole de l\'ERP répond encore (tr_erp_http contre le faux ERP, le jeton en Bearer)', $codeErp === 200 && ($corpsErp['data']['revenue'] ?? 0) === 1234.5
    && str_contains((string) @file_get_contents("$tmp/erp.jsonl"), 'Bearer tok-owner-3'), $json($corpsErp));

echo "Consultant\n";
[$c, $j] = connecter('co', '+32470000002');
ok('consultant connecté par son code : ses magasins du back office (Halle, Gosselies)', $c === 200 && ($j['moi']['profil'] ?? '') === 'consultant'
    && array_column($j['moi']['magasins'] ?? [], 'id') === [4, 9], $json($j));

echo "Le siège et le back office\n";
[$c] = http('pdg', 'admin.php');
ok('back office sans connexion : 401', $c === 401, "HTTP $c");
[$c, $j] = connecter('pdg', TR_TEST_TEL_CLIENT_1);
ok('le dirigeant entre par son code : PDG, la personne « Dirigeant » du client', $c === 200 && ($j['moi']['profil'] ?? '') === 'pdg'
    && ($j['moi']['id'] ?? 0) === (int) tr_dirigeant()['id'] && tr_pdg_telephones() === [TR_TEST_TEL_CLIENT_1], $json($j));
[$c, $j] = connecter('adj', '+32470000004');
ok('un adjoint du siège, consultant au back office : consultant, pas PDG', $c === 200 && ($j['moi']['profil'] ?? '') === 'consultant', $json($j));
[$c] = http('adj', 'admin.php');
ok('… et le back office lui est fermé (403)', $c === 403, "HTTP $c");
[$c, $j] = http('pdg', 'admin.php');
ok('le PDG ouvre le back office : fonctions, profils, personnes, postes, humeurs, danses', $c === 200 && array_column($j['acces']['fonctions'], 'id') === array_keys(tr_fonctions())
    && count($j['acces']['personnes']) === 4 && count($j['postes']) === 12 && count($j['danses']) === 10 && isset($j['humeurs']['bilans'][5]), is_array($j) ? implode(',', array_keys($j)) : (string) $j);
[$c, $j] = http('pdg', 'admin.php', ['op' => 'pdg', 'telephones' => '+32470000004']);
ok('il ne peut pas s\'enlever lui-même de la liste des PDG', $c === 422 && str_contains((string) $j['erreur'], 'ton propre téléphone'));
// A12 (registre 85) : la liste ne donne plus l'accès (le profil Dirigeant le donne) ; le refus dit ce qui se passe vraiment.
ok('… et dit pourquoi : les alertes des contrôles « au dirigeant », pas l\'accès', str_contains((string) $j['erreur'], 'alertes') && !str_contains((string) $j['erreur'], 'accès'), (string) $j['erreur']);
[$c, $j] = http('pdg', 'admin.php', ['op' => 'personne', 'id' => (int) $pers['id'], 'nom' => 'Sophie (Halle)', 'telephone' => '+32470000003', 'profil' => 'franchise',
    'magasins' => [['id' => 4, 'nom' => 'Halle']], 'plus' => ['web'], 'moins' => ['formation_lire'], 'budget' => '0.8', 'actif' => true]);
$p2 = tr_personne((int) $pers['id']);
ok('il règle une personne : nom, un seul magasin, +web −Formation, 0,80 €', $c === 200 && $p2['nom'] === 'Sophie (Halle)' && count($p2['magasins']) === 1
    && $p2['plus'] === ['web'] && $p2['moins'] === ['formation_lire'] && $p2['budget'] === '0.8', json_encode($j));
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

echo "Sans session : 401, toujours\n";
[$c, $j] = http('anonyme', 'etat.php');
ok('sans session : 401 {connexion: true}, jamais le dirigeant', $c === 401 && ($j['connexion'] ?? false) === true, "HTTP $c " . $json($j));
$non401 = [];
foreach (['admin.php', 'reglages.php', 'memoire.php', 'etat.php', 'questions.php'] as $page) { [$c] = http('porte', $page, null, true); if ($c !== 401) $non401[] = "$page $c"; }
ok('les identifiants de l\'ancienne porte d\'Apache ne sont pas une identité : 401 partout (back office, réglages…)', $non401 === [], implode(', ', $non401));
[$c] = http('pdg', 'admin.php', ['op' => 'ouverture', 'ouvert' => true]);
ok('l\'ouverture n\'existe plus au back office : opération inconnue (400)', $c === 400, "HTTP $c");
tr_reglage_ecrire('acces.ouvert', '1');
[$c2] = http('anonyme', 'etat.php');
tr_q('DELETE FROM ai_tro_reglages WHERE client_id = ? AND cle = ?', [tr_client(), 'acces.ouvert']);
[$c3] = http('anonyme', 'etat.php');
ok('… et un acces.ouvert resté en base ne change rien : 401, qu\'il dise ouvert ou rien', $c2 === 401 && $c3 === 401, "$c2 $c3");
[$rc, $so] = $sante($ps);
ok('sante.sh : sans session, le 401 de Trooper, la base a répondu (le déploiement reste vert)', $rc === 0 && str_contains($so, 'HTTP 401'), $so);
[$c] = http('fr', 'connexion.php', ['op' => 'deconnexion']);
[$c2] = http('fr', 'etat.php');
ok('déconnecté : sa session ne vaut plus rien', $c === 200 && $c2 === 401, "HTTP $c2");
[$c] = connecter('fr', '+32470000003');
tr_maj('ai_tro_personnes', (int) $pers['id'], ['actif' => 0]);
[$c2, $j2] = http('fr', 'etat.php');
ok('suspendu au back office : sa session ouverte ne vaut plus rien (401)', $c === 200 && $c2 === 401 && ($j2['connexion'] ?? false) === true, "$c $c2");
$partis = count(sms_partis());
tr_q_brut('DELETE FROM ai_tro_sms_freins');
http('fr', 'connexion.php', ['op' => 'code', 'telephone' => '+32470000003']);
[$c3, $j3] = http('fr', 'connexion.php', ['op' => 'verifier', 'telephone' => '+32470000003', 'code' => dernier_code('+32470000003')]);
ok('… aucun code ne lui part plus, et il ne peut plus entrer (le même 401)', count(sms_partis()) === $partis && $c3 === 401 && $j3 === ['erreur' => 'Code faux ou expiré.'], "HTTP $c3 " . $json($j3));

echo "L'accès support n'écrit rien, même par un GET (lot 3, Task 2, T2-1)\n";
$sessionAvant = $GLOBALS['TR_SESSION'] ?? null;
$GLOBALS['TR_SESSION'] = ['id' => 0, 'client_id' => tr_client(), 'personne_id' => tr_dirigeant()['id'], 'support' => 9];
$refusSupport = function (callable $f): string { try { $f(); return ''; } catch (LogicException $e) { return $e->getMessage(); } };
$reglagesAvant = tr_tous_brut('SELECT * FROM ai_tro_reglages WHERE client_id IN (0, ?) ORDER BY client_id, cle', [tr_client()]);
tr_reglage_ecrire('essai.support', 'x');
tr_plateforme_reglage_ecrire('modele.liste', '["essai"]');
tr_reglage_ecrire('effort', null);
ok('un réglage (du client, de la plateforme) ne s\'écrit ni ne s\'efface : la lecture ne garde rien',
    tr_tous_brut('SELECT * FROM ai_tro_reglages WHERE client_id IN (0, ?) ORDER BY client_id, cle', [tr_client()]) === $reglagesAvant);
$refusI = $refusSupport(fn() => tr_inserer('ai_tro_memoire', ['titre' => 'x']));
$refusM = $refusSupport(fn() => tr_maj('ai_tro_personnes', tr_dirigeant()['id'], ['note' => 'x']));
$refusD = $refusSupport(fn() => tr_q('DELETE FROM ai_tro_questions WHERE client_id = ? AND id = 0', [tr_client()]));
ok('le dernier filet : une requête gardée qui écrit est refusée (INSERT, UPDATE, DELETE)', str_starts_with($refusI, 'accès support : lecture seule')
    && str_starts_with($refusM, 'accès support : lecture seule') && str_starts_with($refusD, 'accès support : lecture seule'), "$refusI / $refusM / $refusD");
ok('… la lecture passe, et la tenue de la session aussi (son vu, la déconnexion)', $refusSupport(fn() => tr_val('SELECT COUNT(*) FROM ai_tro_memoire WHERE client_id = ?', [tr_client()])) === ''
    && $refusSupport(fn() => tr_q('UPDATE ai_tro_sessions SET vu = ? WHERE id = 0 AND client_id = ?', [tr_maintenant(), tr_client()])) === '');
ok('… l\'ordonnanceur ne passe pas', $refusSupport('tr_ordonnancer') === '');
$GLOBALS['TR_SESSION'] = $sessionAvant;
if ($sessionAvant === null) unset($GLOBALS['TR_SESSION']);
tr_reglage_ecrire('essai.support', 'x');
ok('hors support, tout s\'écrit comme avant', tr_reglage('essai.support') === 'x');
tr_reglage_ecrire('essai.support', null);

echo "Le dirigeant est une personne (lot 2, tâche 5)\n";
tr_moi_poser(null); unset($GLOBALS['TR_SESSION']);
ok('sans session, c\'est le dirigeant du client', tr_moi()['id'] === tr_dirigeant()['id'] && tr_moi()['id'] > 0);
ok('plus aucune ligne à la personne 0', (int) tr_val('SELECT COUNT(*) FROM ai_tro_questions WHERE client_id = ? AND personne_id = 0', [tr_client()]) === 0);
$dir = tr_dirigeant();
ok('la connexion ne crée personne (lot 3) : les quatre du back office, le dirigeant à son nom et au téléphone de sa création', $dir['telephone'] === TR_TEST_TEL_CLIENT_1
    && $dir['nom'] === 'Dirigeant' && (int) tr_val('SELECT COUNT(*) FROM ai_tro_personnes WHERE client_id = ?', [tr_client()]) === 4
    && (int) tr_val("SELECT COUNT(*) FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg'", [tr_client()]) === 1, $json($dir));
$refusDir = '';
try { tr_personne_ecrire(['id' => $dir['id'], 'nom' => 'Dirigeant', 'telephone' => $dir['telephone'], 'profil' => 'consultant', 'actif' => true]); }
catch (InvalidArgumentException $e) { $refusDir = $e->getMessage(); }
ok('le dernier dirigeant actif ne perd pas son profil (il en faut toujours un)', str_contains($refusDir, 'toujours un dirigeant actif') && tr_dirigeant()['id'] === $dir['id'], $refusDir);

echo "La connexion quand il y a plusieurs clients (lot 2, tâche 5 ; lot 3 : le choix du compte)\n";
$refusCreer = '';
try { tr_client_creer('Client 2', 'client-2', ''); } catch (InvalidArgumentException $e) { $refusCreer = $e->getMessage(); }
ok('un client sans téléphone de dirigeant : refusé, dit pourquoi, rien de créé',
    $refusCreer === 'le téléphone du dirigeant est obligatoire : son numéro de portable, celui du code de connexion (+32…)'
    && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients') === 1 && (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_personnes WHERE nom = 'Dirigeant'") === 1, $refusCreer);
$c2 = tr_client_creer('Client 2', 'client-2', '0470 00 00 05');
ok('un client créé a son dirigeant (une personne « Dirigeant », profil pdg)', (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg' AND actif = 1 AND nom = 'Dirigeant'", [$c2]) === 1);
$dir2 = tr_un_brut("SELECT id, telephone FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg'", [$c2]);
ok('… à son téléphone normalisé comme à la connexion, que le réglage acces.pdg du client 2 tient aussi', $dir2['telephone'] === '+32470000005'
    && tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'acces.pdg'", [$c2]) === '+32470000005', $json($dir2));
[$c, $j] = connecter('dir2', '0470 00 00 05');
$ses = tr_un_brut('SELECT client_id, personne_id FROM ai_tro_sessions ORDER BY id DESC LIMIT 1');
[$c2e, $j2e] = http('dir2', 'etat.php');
ok('… et ce dirigeant entre par son code : PDG de SON client, la session y naît', $c === 200 && ($j['moi']['id'] ?? 0) === (int) $dir2['id'] && ($j['moi']['profil'] ?? '') === 'pdg'
    && (int) $ses['client_id'] === $c2 && (int) $ses['personne_id'] === (int) $dir2['id'] && $c2e === 200 && ($j2e['moi']['id'] ?? 0) === (int) $dir2['id'], "HTTP $c " . $json($j));
tr_client_fixer($c2);
$coB = tr_personne_ecrire(['nom' => 'Conseil chez B', 'telephone' => '+32470000002', 'profil' => 'consultant', 'actif' => true]);   // le même numéro que le consultant du client 1
tr_client_fixer(1);
$sessions = static fn(): int => (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_sessions');
$avant = $sessions();
tr_q_brut('DELETE FROM ai_tro_sms_freins');
http('co2', 'connexion.php', ['op' => 'code', 'telephone' => '+32470000002']);
[$c, $j] = http('co2', 'connexion.php', ['op' => 'verifier', 'telephone' => '+32470000002', 'code' => dernier_code('+32470000002')]);
ok('un numéro chez deux clients : le bon code rend ses deux comptes, et pas encore de session', $c === 200 && array_column($j['comptes'] ?? [], 'client_id') === [1, $c2]
    && !isset($j['connecte']) && $sessions() === $avant, "HTTP $c " . $json($j));
[$c, $j] = http('co2', 'connexion.php', ['op' => 'choisir', 'client_id' => $c2]);
$ses = tr_un_brut('SELECT client_id, personne_id FROM ai_tro_sessions ORDER BY id DESC LIMIT 1');
ok('… il choisit le client 2 : connecté, la session naît chez ce client, à sa personne de ce client', $c === 200 && ($j['moi']['id'] ?? 0) === $coB && ($j['client']['id'] ?? 0) === $c2
    && (int) $ses['client_id'] === $c2 && (int) $ses['personne_id'] === $coB, "HTTP $c " . $json($j));
[$c, $j] = http('co2', 'etat.php');
ok('… et ses pages suivantes sont celles de ce client (la session fixe le client)', $c === 200 && ($j['moi']['id'] ?? 0) === $coB, "HTTP $c");
tr_q_brut('DELETE FROM ai_tro_sms_freins');
http('co3', 'connexion.php', ['op' => 'code', 'telephone' => '+32470000002']);
http('co3', 'connexion.php', ['op' => 'verifier', 'telephone' => '+32470000002', 'code' => dernier_code('+32470000002')]);
[$c, $j] = http('co3', 'connexion.php', ['op' => 'choisir', 'client_id' => 999]);
ok('un client qui n\'est pas dans ses comptes : 403, aucune session', $c === 403 && $j === ['erreur' => 'Ce compte n\'est pas proposé à ce numéro.'] && $sessions() === $avant + 1, "HTTP $c " . $json($j));
@unlink("$tmp/erp.jsonl");
$partis = count(sms_partis());
http('x2', 'connexion.php', ['op' => 'code', 'telephone' => '0470000088']);
[$c, $j] = http('x2', 'connexion.php', ['op' => 'verifier', 'telephone' => '0470000088', 'code' => '123456']);
ok('un numéro inconnu partout quand deux clients sont actifs : le même 401, sans SMS ni ERP', $c === 401 && $j === ['erreur' => 'Code faux ou expiré.']
    && count(sms_partis()) === $partis && !is_file("$tmp/erp.jsonl"), "HTTP $c " . $json($j));
[$c, $j] = http('anonyme2', 'etat.php');
[$cc, $jc] = http('anonyme2', 'connexion.php');
ok('deux clients actifs, sans session : les pages répondent 401, la page de connexion « pas connecté »', $c === 401 && ($j['connexion'] ?? false) === true
    && $cc === 200 && ($jc['connecte'] ?? true) === false && $jc['moi'] === null, "$c $cc " . $json($jc));
[$c, $j] = connecter('pdg2', TR_TEST_TEL_CLIENT_1);
[$c2p, $j2p] = http('pdg2', 'etat.php');
ok('… et un numéro d\'un seul client entre sans choisir', $c === 200 && ($j['moi']['id'] ?? 0) === $dir['id'] && $c2p === 200
    && (int) tr_val_brut('SELECT client_id FROM ai_tro_sessions ORDER BY id DESC LIMIT 1') === 1, "$c $c2p " . $json($j));

echo "La page de connexion sans client, et le cookie d'un client suspendu (lot 2, tâche 6)\n";
[$c, $j] = http('anonyme3', 'connexion.php');
ok('sans session : la page de connexion dit « pas connecté », rien d\'autre (ni client, ni ouverture)', $c === 200 && $j === ['connecte' => false, 'moi' => null, 'langue' => 'fr'], "$c " . $json($j));
tr_q_brut("UPDATE ai_tro_clients SET statut = 'suspendu' WHERE id = ?", [$c2]);
copy("$tmp/c-dir2", "$tmp/c-dir2-ailleurs");   // le même cookie resté, pour se connecter ailleurs
[$cg, $jg] = http('dir2', 'connexion.php');
[$ce, $je] = http('dir2', 'etat.php');
ok('le cookie resté d\'un client suspendu ne ferme pas la page de connexion : « pas connecté » ; les autres pages gardent leur 403', $cg === 200
    && ($jg['connecte'] ?? true) === false && is_array($jg) && $jg['moi'] === null && $ce === 403, "$cg " . $json($jg) . " / $ce " . $json($je));
[$cd, $jd] = http('dir2', 'connexion.php', ['op' => 'deconnexion']);
[$ce2, $je2] = http('dir2', 'etat.php');
ok('… la déconnexion répond et efface le cookie (ensuite : la connexion demandée, plus le 403)', $cd === 200 && ($jd['connecte'] ?? true) === false
    && $ce2 === 401 && ($je2['connexion'] ?? false) === true, "$cd " . $json($jd) . " / $ce2 " . $json($je2));
[$cl, $jl] = connecter('dir2-ailleurs', TR_TEST_TEL_CLIENT_1);
[$cl2, $jl2] = http('dir2-ailleurs', 'etat.php');
ok('… et, ce cookie encore là, un compte d\'un autre client entre par son code : sa session naît chez lui', $cl === 200 && ($jl['moi']['id'] ?? 0) === $dir['id']
    && (int) tr_val_brut('SELECT client_id FROM ai_tro_sessions ORDER BY id DESC LIMIT 1') === 1 && $cl2 === 200 && ($jl2['moi']['id'] ?? 0) === $dir['id'], "$cl " . $json($jl) . " / $cl2");
tr_q_brut("UPDATE ai_tro_clients SET statut = 'actif' WHERE id = ?", [$c2]);

echo "sante.sh quand la base ne répond pas\n";
tr_test_arreter($fauxSms);   // son port sert maintenant à un site dont la base est illisible
@mkdir("$tmp/casse/donnees", 0770, true);
file_put_contents("$tmp/casse/config.php", '<?php return ' . var_export(['dsn' => "sqlite:$tmp/casse/absent/t.sqlite", 'user' => '', 'pass' => '', 'donnees' => "$tmp/casse/donnees"], true) . ";\n");
putenv("TROOPER_CONFIG=$tmp/casse/config.php");
tr_test_serveur($site, $pp, "$tmp/casse");
putenv("TROOPER_CONFIG=$tmp/config.php");
[$rc, $so] = $sante($pp);
ok('la base illisible : 503, sante.sh dit l\'échec et sort en 1 (le déploiement s\'arrête)', $rc === 1 && str_contains($so, 'HTTP 503') && str_contains($so, 'ÉCHEC'), $so);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
