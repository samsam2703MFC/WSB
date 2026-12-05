<?php
// ============================================================================
//  Trooper — test de bout en bout, sans réseau : SQLite, un faux serveur
//  Claude (faux_claude.php), le vrai code, les vraies pages HTTP et de vrais
//  processus de sous-agents (les pages par la session du dirigeant, comme après le code SMS). Ports 18931 à 18936 ; le Social et le Marketing sur le faux Social (18935), par les
//  connexions semées par outils_test.php. Le cockpit et Landing (cockpit_lire, landing_lire de bout en bout, adresses
//  trafiquées) : tests/e2e_connexions.php.
//      php tests/e2e_trooper.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

$tmp = tr_test_config('e2e');
$journal = "$tmp/faux.jsonl";
$site = dirname(__DIR__) . '/public'; $lib = dirname(__DIR__) . '/src/tout.php';
$pf = 18931; $ps = 18932;
putenv("TROOPER_ANTHROPIC_URL=http://127.0.0.1:$pf");
putenv('TROOPER_ELEVENLABS_URL=http://127.0.0.1:18933');
putenv('TROOPER_SMSAPI_URL=http://127.0.0.1:18934');
putenv("FAUX_SMS_JOURNAL=$tmp/sms.jsonl");
putenv("FAUX_JOURNAL=$journal");
putenv("FAUX_ERP_JOURNAL=$tmp/erp.jsonl");
putenv("FAUX_SOCIAL_ETAT=$tmp/social.json");
tr_test_serveur(__DIR__ . '/faux_claude.php', $pf, $tmp);
tr_test_serveur($site, $ps, $tmp);   // la page ; sans session, 401 (lot 3 : la session du dirigeant, plus bas)
tr_test_serveur(__DIR__ . '/faux_social.php', 18935, $tmp);
tr_test_serveur(__DIR__ . '/faux_erp.php', 18936, $tmp);
$requetes = function () use ($journal): array { return is_file($journal) ? array_map(fn($l) => json_decode($l, true), file($journal, FILE_IGNORE_NEW_LINES)) : []; };

require $lib;
tr_reglage_ecrire('erp.url', 'http://127.0.0.1:18936/api/v1');   // l'adresse de l'ERP, un réglage du client : la Médiathèque ne doit pas l'appeler (lot 3)
// le faux module Social (et le Marketing, même faux serveur), par leurs connexions (src/connexions.php) ; pas de cockpit
// ni de Landing ici (« pas de chiffre hors cockpit ») : tests/e2e_connexions.php appelle cockpit_lire et landing_lire
tr_test_semer_connexions(18935);
tr_q("UPDATE ai_tro_connexions SET actif = 0 WHERE client_id = ? AND type IN ('cockpit', 'landing')", [tr_client()]);
// GitHub, à son adresse fixe, sans jeton : les outils des dépôts suivent la connexion github (lot 4, Task 2)
tr_connexion_ecrire('github', '', [], null);

echo "La base et le caractère\n";
ok('tables créées, 20 règles de départ', (int) tr_val('SELECT COUNT(*) FROM ai_tro_regles WHERE client_id = ?', [tr_client()]) === 20);
ok('caractère : version 1', tr_caractere_version() === 1);
$sys = tr_systeme('troop');
ok("le prompt dit qui il est (ami infatigable, du PDG du client nommé à sa création)", str_contains($sys, 'ami infatigable') && str_contains($sys, 'président-directeur général de Client 1,') && str_contains($sys, 'cynisme réaliste'));
ok('les curseurs sont dits en mots (humour 70, accent standard)', str_contains($sys, 'Humour : 70/100') && str_contains($sys, 'Accent : standard') && !str_contains($sys, 'banlieue'));
ok('le protocole liste les 103 humeurs (106 moins les 3 visèmes)', substr_count(TR_HUMEURS, ' ') === 102 && str_contains($sys, 'mission-ok'));

echo "Le découpage d'une réponse\n";
$d = tr_decouper("[[sceptique]][[voix:crie]] Mouais, chef. Je vérifie.\n[[ecran]]\n## Détail\n- a [[choix: Oui | Non | Plus tard]]");
ok('humeur, voix, parole, détail, choix', $d['humeur'] === 'sceptique' && $d['voix'] === 'crie' && $d['parole'] === 'Mouais, chef. Je vérifie.' && str_starts_with($d['detail'], '## Détail') && $d['choix'] === ['Oui', 'Non', 'Plus tard'], json_encode($d, JSON_UNESCAPED_UNICODE));
$fb = tr_contenu_rejouable([(object) ['type' => 'thinking', 'thinking' => 'x'], (object) ['type' => 'text', 'text' => 'a'], (object) ['type' => 'tool_use', 'id' => 't'], (object) ['type' => 'fallback'], (object) ['type' => 'thinking', 'thinking' => 'y'], (object) ['type' => 'text', 'text' => 'b']]);
ok('relais en cours de réponse : réflexion et outils retirés AVANT le bloc fallback seulement', array_column(array_map(fn($b) => (array) $b, $fb), 'type') === ['text', 'fallback', 'thinking', 'text']);

echo "La clé et le modèle\n";
ok('sans clé (ni réglage, ni config, ni variable) : rien, et plus de recherche dans les boutiques WSB', tr_cle_anthropic() === ['', ''] && !function_exists('tr_cle_wsb'));
tr_plateforme_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);   // la clé de la plateforme (lot 2)
ok('la clé est réglée (plateforme) et ne va pas vers la page', tr_cle_anthropic()[0] === 'sk-ant-test-cle-factice-123456' && !isset(tr_reglages_publics()['anthropic.cle']) && !str_contains(json_encode(tr_reglages_publics()), 'factice'));
ok('Fable 5.2 par défaut (03/12/2026), effort Élevé, 3 sous-agents', tr_modele() === 'claude-fable-5-2' && tr_effort() === 'high' && tr_reglage('sousagents.max') === '3' && tr_reglage('economie.posee') !== '' && tr_reglage('fable.pose') !== '');
tr_reglage_ecrire('fable.pose', ''); tr_reglage_ecrire('modele.choisi', 'claude-sonnet-5-5');
ok('installation déjà économe (Sonnet 5.5) : passe UNE fois sur Fable 5.2', tr_modele() === 'claude-fable-5-2' && tr_reglage('fable.pose') !== '');
tr_reglage_ecrire('modele.choisi', 'claude-opus-5-5');
ok('un choix fait ensuite dans la roue est gardé', tr_modele() === 'claude-opus-5-5');
tr_reglage_ecrire('modele.choisi', 'claude-fable-5-2');
tr_reglage_ecrire('modele.auto', '1');
ok('« toujours le plus puissant » (roue) : Fable 5.2 choisi dans la liste', tr_modele() === 'claude-fable-5-2');
tr_reglage_ecrire('modele.auto', '0');
ok('relais : Opus 5.5', tr_reglage('modele.secours') === 'claude-opus-5-5');
ok('rang : Fable > Opus > Sonnet, les ids datés ignorés', tr_modele_meilleur(['claude-opus-5-5', 'claude-sonnet-5-5', 'claude-opus-4-5-20251101']) === 'claude-opus-5-5');

echo "Une conversation\n";
$evts = [];
$r = tr_parler('Salut Troop', function ($t, $d) use (&$evts) { $evts[] = $t; });
ok('il répond : salut, parole sans balises', $r['humeur'] === 'salut' && $r['parole'] === 'Salut chef ! Moteurs chauds.', json_encode($r, JSON_UNESCAPED_UNICODE));
ok('événements question, modele, texte', in_array('question', $evts, true) && in_array('modele', $evts, true) && in_array('texte', $evts, true));
$q = $requetes()[0]['body'] ?? [];
$h = $requetes()[0]['headers'] ?? [];
ok('version 2026-10-21, relais et réflexion « updates » en beta', $h['version'] === '2026-10-21' && str_contains($h['beta'], 'server-side-fallback-2026-07-01') && str_contains($h['beta'], 'thinking-display-updates'));
ok('Fable 5.2, « Salut Troop » en effort rapide (low), réflexion adaptative, fallbacks default, flux', $q['model'] === 'claude-fable-5-2' && $q['output_config']['effort'] === 'low' && $q['thinking']['type'] === 'adaptive' && $q['fallbacks'] === 'default' && $q['stream'] === true);
ok('prompt système en cache, messages : PDG puis contexte « system »', ($q['system'][0]['cache_control']['type'] ?? '') === 'ephemeral' && array_column($q['messages'], 'role') === ['user', 'system'] && str_contains($q['messages'][1]['content'], 'Maintenant'));
ok('pas de temperature (refusée par l\'API 2026-10-21)', !isset($q['temperature']));
ok('effort automatique : l\'effort du travail (Élevé) dès qu\'il y a du travail, rapide pour un échange', tr_effort_pour('donne-moi les chiffres de Halle') === 'high' && tr_effort_pour('pourquoi le CA baisse ?') === 'high'
    && tr_effort_pour('envoie un SMS à Alain') === 'high' && tr_effort_pour('Bonjour Troop') === 'low' && tr_effort_pour('tu vas bien mon robot préféré aujourd\'hui ?') === 'medium');
tr_reglage_ecrire('effort.auto', '0');
ok('effort automatique coupé : l\'effort du travail pour tout', tr_effort_pour('Bonjour Troop') === 'high');
tr_reglage_ecrire('effort.auto', '1');

$r = tr_parler('Troop, note cette idée : un abonnement fleurs');
ok("l'idée est dans la mémoire", (int) tr_val("SELECT COUNT(*) FROM ai_tro_memoire WHERE client_id = ? AND genre = 'idee' AND titre = 'Abonnement fleurs'", [tr_client()]) === 1);
ok('la question est rangée comme idée, avec choix et détail', $r['question']['genre'] === 'idee' && $r['choix'] === ['Oui', 'Plus tard'] && str_contains($r['detail'], '## Détail'), json_encode($r['question'], JSON_UNESCAPED_UNICODE));
$rq = $requetes();
$der = end($rq)['body'];
$roles = array_column($der['messages'], 'role');
ok('historique en ajout seulement : user, system, assistant, user, system, assistant, user(outil)', $roles === ['user', 'system', 'assistant', 'user', 'system', 'assistant', 'user'], implode(',', $roles));
$asst = $der['messages'][5]['content'];
ok('la réflexion est rejouée telle quelle (signature comprise)', $asst[0]['type'] === 'thinking' && str_starts_with($asst[0]['signature'], 'sig-'));
ok("l'entrée de l'outil est un objet complet", $asst[2]['type'] === 'tool_use' && $asst[2]['input']['titre'] === 'Abonnement fleurs');
ok('résultat d\'outil dans un seul message', $der['messages'][6]['content'][0]['type'] === 'tool_result' && str_contains($der['messages'][6]['content'][0]['content'], 'Noté'));
ok('même prompt système que le premier tour', $der['system'][0]['text'] === $rq[0]['body']['system'][0]['text']);

$sys = tr_systeme('troop');
ok('il annonce la durée et ce qu\'il y a à faire, de « Attends, je suis prêt » à « Va dormir »', str_contains($sys, 'Annoncer la durée') && str_contains($sys, 'Attends, je suis prêt') && str_contains($sys, 'Va boire un café') && str_contains($sys, 'Va faire un jogging') && str_contains($sys, 'Va dormir'));
ok('le contexte lui donne ses durées réelles', str_starts_with(tr_durees_reelles(), 'Tes durées réelles : réponses ') && str_contains(tr_contexte(tr_conversation_courante()), 'Tes durées réelles'), tr_durees_reelles());
ok('règles dictées : plus cynique, franchise 95, il crie quand ça ne va pas, sans accent street', str_contains($sys, 'Plus cynique') && str_contains($sys, 'Franchise : 95/100') && str_contains($sys, 'tu cries') && str_contains($sys, 'crie quand quelque chose ne va pas') && str_contains($sys, 'Accent : standard'));
echo "Le caractère s'affine à la voix\n";
tr_parler('Troop, sois plus brefs');
ok('version 11 (2 à 10 : les règles dictées après la v1), règle « oral » réécrite', tr_caractere_version() === 11 && str_contains((string) tr_val("SELECT texte FROM ai_tro_regles WHERE client_id = ? AND cle = 'oral'", [tr_client()]), 'Une phrase'));
ok("l'historique garde l'ancienne", (int) tr_val("SELECT COUNT(*) FROM ai_tro_regles_hist WHERE client_id = ? AND cle = 'oral'", [tr_client()]) === 2);
tr_parler('Salut encore');
$rq2 = $requetes(); $der = end($rq2)["body"];
$sysMsgs = array_values(array_filter($der['messages'], fn($m) => $m['role'] === 'system'));
ok('le changement arrive en message « system », le prompt système ne bouge pas', str_contains(end($sysMsgs)['content'], 'Ta table de caractère a changé') && $der['system'][0]['text'] === $rq[0]['body']['system'][0]['text']);
$hist = (int) tr_val("SELECT id FROM ai_tro_regles_hist WHERE client_id = ? AND cle = 'oral' AND version = 1", [tr_client()]);
tr_regle_revenir($hist, 'pdg');
ok('retour en arrière : version 12, ancien texte', tr_caractere_version() === 12 && str_contains((string) tr_val("SELECT texte FROM ai_tro_regles WHERE client_id = ? AND cle = 'oral'", [tr_client()]), 'deux phrases'));

echo "Refus\n";
$r = tr_parler('refus total');
ok('refus : Troop est gêné et le dit', $r['humeur'] === 'gene' && $r['parole'] !== '');

echo "Les dépôts (copie locale, recherche, classes, API)\n";
tr_inserer('ai_tro_depots', ['nom_complet' => 'acme/boutique', 'compte' => 'acme', 'nom' => 'boutique', 'branche' => 'main', 'pousse' => tr_maintenant(), 'maj' => tr_maintenant()]);
$z = "$tmp/a.zip"; $za = new ZipArchive(); $za->open($z, ZipArchive::CREATE);
$za->addFromString('acme-boutique-abc1234/src/Panier.php', "<?php\nfinal class Panier {\n  function total() { return 1; }\n}\nfunction tva_calcul() {}\n\$u = 'https://api.stripe.com/v1/charges'; // STRIPE_SECRET_KEY\n");
$za->addFromString('acme-boutique-abc1234/app/Caisse.tsx', "export default function Caisse() { return null }\nexport const Bouton = () => null;\n");
$za->addFromString('acme-boutique-abc1234/node_modules/x/index.js', 'class Ignore {}');
$za->addFromString('acme-boutique-abc1234/logo.png', 'PNG');
$za->addFromString('acme-boutique-abc1234/../../evil.php', 'x');
$za->close();
$res = tr_instantane_depuis_zip(tr_depot('acme/boutique'), $z);
ok('copie : 2 fichiers (ni node_modules, ni image, ni chemin piégé), sha lu', $res['fichiers'] === 2 && $res['sha'] === 'abc1234', json_encode($res));
ok('recherche dans le code', (bool) array_filter(tr_chercher_code('tva_calc'), fn($l) => str_contains($l, 'acme/boutique/src/Panier.php:5')));
ok('regex invalide traitée comme du texte', tr_chercher_code('total(') !== []);
ok('lecture avec numéros de ligne', str_contains(tr_lire_fichier(tr_depot('boutique'), 'src/Panier.php'), "2\tfinal class Panier"));
ok('chemin piégé refusé', (function () { try { tr_lire_fichier(tr_depot('boutique'), '../config.php'); return false; } catch (InvalidArgumentException $e) { return true; } })());
$cls = array_column(tr_tous('SELECT nom FROM ai_tro_classes WHERE client_id = ?', [tr_client()]), 'nom');
ok('index des classes : Panier, tva_calcul, Caisse, Bouton', !array_diff(['Panier', 'tva_calcul', 'Caisse', 'Bouton'], $cls), implode(',', $cls));
ok('API détectée : Stripe, avec le fichier', str_contains((string) tr_val("SELECT depots FROM ai_tro_api WHERE client_id = ? AND nom = 'Stripe'", [tr_client()]), 'acme/boutique/src/Panier.php'));
ok('nom de la clé repéré (jamais la valeur)', str_contains((string) tr_reglage('cles.noms.acme/boutique', ''), 'STRIPE_SECRET_KEY'));
[$t] = tr_outil_executer('proposer_pull_request', (object) ['depot' => 'boutique', 'titre' => 'Corriger la TVA', 'description' => 'x', 'fichiers' => [(object) ['chemin' => 'src/Panier.php', 'contenu' => 'a']]], ['question_id' => null]);
ok('pull request : seulement proposée, en attente de confirmation', str_contains($t, 'en attente') && (int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ? AND statut = 'attente'", [tr_client()]) === 1);
[$t, $e] = tr_outil_executer('api_999', (object) ['operation' => 'balance'], []);
ok('une API vue dans un dépôt mais pas branchée (écran Connexions) : refusé, rien n\'est appelé', $e && str_contains($t, 'pas de connexion'));
[$t] = tr_outil_executer('noter', (object) ['genre' => 'fait', 'titre' => 'Clé', 'contenu' => 'la clé est sk-ant-api03-abcdefghijklmnop'], []);
ok('un secret dicté ne finit pas en mémoire', !str_contains((string) tr_val("SELECT contenu FROM ai_tro_memoire WHERE client_id = ? AND titre = 'Clé'", [tr_client()]), 'abcdefghijklmnop'));

echo "Une mission, des sous-agents (dans ce processus)\n";
putenv('TROOPER_WORKER_SYNC=1');
$r = tr_parler('lance une mission sur les dépôts');
$m = tr_un("SELECT * FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NULL AND genre = 'mission' ORDER BY id DESC", [tr_client()]);
$enf = tr_tous('SELECT genre, statut FROM ai_tro_missions WHERE client_id = ? AND parent_id = ?', [tr_client(), (int) $m['id']]);
ok('2 sous-agents + synthèse, tous finis', count($enf) === 3 && !array_filter($enf, fn($e) => $e['statut'] !== 'fini'), json_encode($enf));
ok('mission finie, rapport de synthèse', $m['statut'] === 'fini' && str_contains((string) $m['resultat'], 'Tout est vérifié'));
$q = tr_question((int) $m['question_id']);
ok('la question devient « mission accomplie », avec le résumé à dire', $q['humeur'] === 'mission-ok' && str_contains((string) $q['parole'], 'Rien de grave'), json_encode($q, JSON_UNESCAPED_UNICODE));
$sa = array_values(array_filter($requetes(), fn($x) => str_contains($x['body']['system'][0]['text'], 'sous-agent de Troop')));
ok('les sous-agents ont leurs outils (rendre_rapport) et pas ceux qui écrivent dehors', $sa && in_array('rendre_rapport', array_column($sa[0]['body']['tools'], 'name'), true) && !in_array('proposer_pull_request', array_column($sa[0]['body']['tools'], 'name'), true));
tr_parler('Salut, des nouvelles ?');
$rq2 = $requetes(); $der = end($rq2)["body"];
$sysMsgs = array_values(array_filter($der['messages'], fn($x) => $x['role'] === 'system'));
ok('au tour suivant, Troop apprend que la mission est finie', str_contains(end($sysMsgs)['content'], 'terminée'));
putenv('TROOPER_WORKER_SYNC');

echo "Les pages HTTP\n";
$cookieDirigeant = tr_test_session(tr_client(), (int) tr_dirigeant()['id']);   // comme après le code SMS (lot 3)
$http = function (string $m, string $chemin, ?array $corps = null, bool $entete = true) use ($ps, $cookieDirigeant): array {
    $ch = curl_init("http://127.0.0.1:$ps/api/$chemin");
    $h = ['Content-Type: application/json']; if ($entete) $h[] = 'X-Trooper: 1';
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60, CURLOPT_COOKIE => $cookieDirigeant]);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps));
    $r = curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, (string) $r, json_decode((string) $r, true)];
};
putenv("TROOPER_CONFIG=$tmp/config.php");
[$c, , $j] = $http('GET', 'etat.php');
ok('etat.php : clé connectée, masquée, modèle, compteurs', $c === 200 && $j['cle']['connectee'] && !str_contains(json_encode($j), 'factice') && $j['modele'] === 'claude-fable-5-2' && $j['compteurs']['depots'] === 1, substr(json_encode($j), 0, 300));
[$c] = $http('POST', 'reglages.php', ['cle' => 'web', 'val' => '0'], false);
ok('POST sans en-tête X-Trooper : 403', $c === 403);
[$c, , $j] = $http('POST', 'reglages.php', ['cle' => 'effort', 'val' => 'low']);
ok("l'effort ne se baisse pas depuis la page", $c === 400);
[$c, , $j] = $http('POST', 'reglages.php', ['cle' => 'github.jeton', 'val' => 'pas-un-jeton']);
ok('jeton GitHub invalide refusé', $c === 400);
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Salut Troop']);
ok('parler.php : un flux SSE question → texte → fin', $c === 200 && str_contains($corps, "event: question") && str_contains($corps, "event: texte") && str_contains($corps, "event: fin"));
$bd = new PDO("sqlite:$tmp/t.sqlite");
$cl = tr_client();   // une seconde connexion, sans garde : chaque lecture dit son client (L2-R6)
$sal = $bd->query("SELECT texte, version FROM ai_tro_regles WHERE client_id = $cl AND cle = 'salut_assistant'")->fetch(PDO::FETCH_ASSOC);
$ecrit = $bd->query("SELECT texte FROM ai_tro_regles WHERE client_id = $cl AND cle = 'ecrit'")->fetchColumn();
ok('« À l\'écrit » : la règle de concision dictée par le PDG est dans la table', is_string($ecrit) && str_contains($ecrit, 'concis') && str_contains($ecrit, '3 à 8 lignes'));
ok('le curseur Concision passe à 90, une seule fois (un déplacement ensuite est gardé)', $bd->query("SELECT texte FROM ai_tro_regles WHERE client_id = $cl AND cle = 'concision'")->fetchColumn() === '90'
    && (int) $bd->query("SELECT COUNT(*) FROM ai_tro_regles_hist WHERE client_id = $cl AND cle = 'concision' AND auteur = 'pdg' AND texte = '90'")->fetchColumn() === 1);
$ctxC = (string) $bd->query("SELECT contenu FROM ai_tro_messages WHERE client_id = $cl AND role = 'system' AND contenu LIKE '%Ta table de caractère a changé%' ORDER BY id LIMIT 1")->fetchColumn();
ok('la conversation en cours l\'apprend par un message système (pas besoin d\'en recommencer une)', str_contains($ctxC, 'concis'), substr($ctxC, 0, 300));
ok("le salut de l'assistant dicté par le PDG (« Hello, on est à N % de l'objectif aujourd'hui ») est dans la table, une seule fois ; plus de sapeur", $sal && str_contains($sal['texte'], "Hello, on est à N % de l'objectif aujourd'hui") && (int) $sal['version'] === 1
    && (int) $bd->query("SELECT COUNT(*) FROM ai_tro_regles WHERE client_id = $cl AND cle IN ('salutation', 'salutation_toujours', 'salut_chef') AND actif = 1")->fetchColumn() === 0);
ok('le ton : cynique façon Iago (Aladdin), loyal et utile', str_contains((string) $bd->query("SELECT texte FROM ai_tro_regles WHERE client_id = $cl AND cle = 'ton_iago'")->fetchColumn(), 'Iago'));
$ctx = (string) $bd->query("SELECT contenu FROM ai_tro_messages WHERE client_id = $cl AND role = 'system' ORDER BY id DESC LIMIT 1")->fetchColumn();
ok("« Salut Troop » : sans objectif du jour lisible, le contexte lui donne « Hello ! Comment puis-je t'aider ? », sans chiffre inventé", str_contains($ctx, "Hello ! Comment puis-je t'aider ?") && str_contains($ctx, "Pas d'objectif du jour lisible") && !str_contains($ctx, 'sapeur'), $ctx);
[$c, , $j] = $http('GET', 'accueil.php');
ok("l'ouverture : « Hello ! Comment puis-je t'aider ? » (pas de chiffre hors cockpit)", $c === 200 && $j['texte'] === "Hello ! Comment puis-je t'aider ?" && $j['objectif'] === null, json_encode($j, JSON_UNESCAPED_UNICODE));
[$c, , $j] = $http('POST', 'caractere.php', ['op' => 'ecrire', 'type' => 'parametre', 'cle' => 'humour', 'texte' => '95', 'raison' => 'plus de sarcasme']);
ok('curseur Humour à 95 : nouvelle version', $c === 200 && $j['version'] === 13 && in_array('95', array_column(array_filter($j['regles'], fn($r) => $r['cle'] === 'humour'), 'texte'), true));
[$c, , $j] = $http('POST', 'memoire.php', ['op' => 'ajouter', 'genre' => 'savoir_faire', 'titre' => 'Ouvrir un franchisé', 'contenu' => '1. contrat 2. formation']);
ok('mémoire : ajout du savoir-faire, compteurs', $c === 200 && ($j['compteurs']['savoir_faire'] ?? 0) === 1 && $j['compteurs']['classes'] >= 4);
[$c, , $j] = $http('GET', 'depots.php');
ok('dépôts et API', $c === 200 && count($j['depots']) === 1 && in_array('Stripe', array_column($j['api'], 'nom'), true));
[$c, , $j] = $http('GET', 'dossier.php');
ok('dossier : savoir-faire, idées, dépôts, API, caractère', $c === 200 && count($j['memoire']['savoir_faire']) === 1 && count($j['memoire']['idee']) === 1 && $j['caractere']['version'] === 13);
$aid = (int) tr_val("SELECT id FROM ai_tro_actions WHERE client_id = ? AND statut = 'attente'", [tr_client()]);
[$c, , $j] = $http('POST', 'questions.php', ['op' => 'refuser', 'id' => $aid]);
ok('refuser la pull request', $c === 200 && tr_val('SELECT statut FROM ai_tro_actions WHERE client_id = ? AND id = ?', [tr_client(), $aid]) === 'refuse');

echo "La voix ElevenLabs\n";
$pe = 18933;
putenv("FAUX_EL_JOURNAL=$tmp/el.jsonl");
$fel = tr_test_serveur(__DIR__ . '/faux_elevenlabs.php', $pe, $tmp);
[$c, , $j] = $http('GET', 'voix.php');
ok('sans clé ElevenLabs : la page le sait (repli sur le navigateur)', $c === 200 && $j['cle'] === false);
tr_plateforme_reglage_ecrire('voix.elevenlabs_cle', 'el-test-cle-factice-123456', true);   // la clé de la plateforme (lot 2)
[$c, , $j] = $http('GET', 'voix.php?op=voix');
ok('les voix du compte ElevenLabs', $c === 200 && ($j['voix'][0]['id'] ?? '') === 'VoixTroop0001' && str_contains($j['voix'][0]['details'], 'male'), json_encode($j));
[$c, , $j] = $http('GET', 'etat.php');
ok('etat : avec la clé seule, Siba est la voix par défaut (ElevenLabs actif), clé jamais renvoyée', $j['voix_el']['cle'] && $j['voix_el']['voix'] === 'UkISSuKyxzas0T0C1LaL' && !str_contains(json_encode($j), 'el-test-cle'));
[$c] = $http('POST', 'reglages.php', ['cle' => 'voix.elevenlabs_voix', 'val' => 'VoixTroop0001']);
[$c, , $j] = $http('GET', 'etat.php');
ok('une voix choisie ensuite dans la roue est gardée (Siba n\'est posée qu\'une fois)', $j['voix_el']['voix'] === 'VoixTroop0001', json_encode($j['voix_el']));
[$c, , $j] = $http('POST', 'voix.php', ['texte' => 'Wesh frérot, chuis là.', 'mode' => 'crie']);
$l = json_decode((string) (@file("$tmp/el.jsonl")[0] ?? ''), true);
ok('dire : audio + minutage de chaque caractère', $c === 200 && strlen(base64_decode($j['audio'] ?? '')) > 1000 && count($j['alignement']['characters'] ?? []) === mb_strlen('Wesh frérot, chuis là.'), substr(json_encode($j), 0, 200));
ok('le volume « crie » donne une voix plus expressive (style 0,65)', ($l['corps']['voice_settings']['style'] ?? 0) == 0.65 && $l['voix'] === 'VoixTroop0001' && $l['format'] === 'mp3_44100_128', json_encode($l));
[$c, , $j] = $http('GET', 'voix.php');
ok('la voix ElevenLabs par défaut : Flash (deux fois plus rapide)', $c === 200 && $j['modele'] === 'eleven_flash_v2_5' && (json_decode((string) (@file("$tmp/el.jsonl")[0] ?? ''), true)['corps']['model_id'] ?? '') === 'eleven_flash_v2_5');
$dicte = function (string $audio, string $type, bool $entete = true) use ($ps, $cookieDirigeant): array {
    $ch = curl_init("http://127.0.0.1:$ps/api/ecoute.php");
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $audio, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_COOKIE => $cookieDirigeant,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: ' . $type], $entete ? ['X-Trooper: 1'] : [])]);
    $r = curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode((string) $r, true)];
};
[$c] = $dicte(str_repeat('x', 4000), 'audio/webm;codecs=opus', false);
ok('dictée sans en-tête X-Trooper : 403', $c === 403);
[$c, $j] = $dicte(str_repeat("\x1aE\xdf\xa3", 2000), 'audio/webm;codecs=opus');
$s = json_decode((string) (@file("$tmp/el.jsonl.stt")[0] ?? ''), true);
ok('dictée Scribe : l\'enregistrement part chez ElevenLabs et revient en texte', $c === 200 && ($j['texte'] ?? '') === 'Donne-moi les chiffres de Halle.', json_encode($j));
ok('Scribe v2, en français, avec les mots de la maison, fichier webm entier', ($s['post']['model_id'] ?? '') === 'scribe_v2' && ($s['post']['language_code'] ?? '') === 'fra' && isset($s['post']['keyterms']) && $s['nom'] === 'dictee.webm' && $s['type'] === 'audio/webm' && $s['taille'] === 8000, json_encode($s));
tr_reglage_ecrire('ecoute.mots', "Halle, Alain\nWaterloo");
ok('les mots de la roue s\'ajoutent à ceux de la maison', ($m = tr_ecoute_mots()) && in_array('Troop', $m, true) && in_array('Halle', $m, true) && in_array('Waterloo', $m, true) && count($m) === count(array_unique($m)));
tr_reglage_ecrire('ecoute.mots_auto', json_encode(array_map(fn($i) => "Produit numéro $i", range(1, 2000)), JSON_UNESCAPED_UNICODE));
$m = tr_ecoute_mots();
ok('2 000 noms du cockpit : la liste s\'arrête au budget de Scribe, la maison et la roue d\'abord', $m[0] === 'Troop' && in_array('Waterloo', $m, true) && mb_strlen(implode(' ', $m)) <= TR_ECOUTE_BUDGET && count($m) > 300 && count($m) < 2000, count($m) . ' mots');
ok('les doublons (même en majuscules) ne comptent qu\'une fois', count(array_unique(array_map('mb_strtolower', $m))) === count($m));
tr_reglage_ecrire('ecoute.mots_auto', null);
[$c, $j] = $dicte('trop court', 'audio/webm');
ok('enregistrement vide : refusé proprement', $c === 400 && str_contains($j['erreur'] ?? '', 'trop court'));
tr_test_arreter($fel);
echo "Les outils côté serveur : une pause, puis la reprise\n";
$r = tr_parler('Troop, cherche sur le web les prix du beurre');
$conv = (int) tr_val("SELECT conversation_id FROM ai_tro_questions WHERE client_id = ? AND texte LIKE '%cherche sur le web%' ORDER BY id DESC", [tr_client()]);
$assis = tr_tous("SELECT contenu FROM ai_tro_messages WHERE client_id = ? AND conversation_id = ? AND role = 'assistant' ORDER BY id DESC LIMIT 1", [tr_client(), $conv]);
$blocs = array_column(json_decode((string) $assis[0]['contenu'], true), 'type');
ok('pause_turn : Troop renvoie la réponse en pause, le serveur reprend, la réponse arrive', str_contains($r['parole'], 'Trouvé sur le web'), json_encode($r, JSON_UNESCAPED_UNICODE));
ok('un seul message pour tout le tour : l\'appel, son résultat, puis le texte', $blocs === ['server_tool_use', 'code_execution_tool_result', 'text'], json_encode($blocs));
$r = tr_parler('Et le prix du lait ?');
ok('le tour suivant passe (avant : « unexpected tool_use_id found in code_execution_tool_result blocks »)', ($r['parole'] ?? '') !== '' && !str_contains(json_encode($r, JSON_UNESCAPED_UNICODE), 'unexpected'), json_encode($r, JSON_UNESCAPED_UNICODE));
$r = tr_parler('Sont passés les magasins aujourd\'hui ?');
$fl = (string) tr_reglage('conv.' . $conv . '.sans_serveur', '');
ok('l\'API refuse l\'historique (« source tool … not found ») : mode de secours, la question repart et passe', ($r['parole'] ?? '') !== '' && str_contains($fl, 'source tool'), json_encode($r, JSON_UNESCAPED_UNICODE) . ' ' . $fl);
$r = tr_parler('Et demain ?');
ok('la conversation reste en mode de secours ensuite (plus d\'erreur)', ($r['parole'] ?? '') !== '', json_encode($r, JSON_UNESCAPED_UNICODE));
echo "Plus de sapeur (29/11/2026)\n";
[$c] = $http('GET', 'salut.php');
ok('plus de salutation inventée à l\'ouverture (salut.php retiré, pas d\'appel à Claude)', $c === 404);
// Sur le serveur, les règles de sapeur existent : le retrait les passe en « retirées », une fois.
tr_regle_ecrire('caractere', 'salutation', 'Salutation de sapeur, toujours nouvelle', 'pdg', 'ancienne règle', 'Salutation de sapeur');
tr_reglage_ecrire('caractere.ajout.caractere.salutation.retrait', null); tr_reglage_ecrire('caractere.ajouts', null);
tr_caractere_ajouts();
ok('une règle de sapeur déjà en place est retirée (nouvelle version, gardée dans l\'historique)', (int) tr_val("SELECT actif FROM ai_tro_regles WHERE client_id = ? AND cle = 'salutation'", [tr_client()]) === 0
    && !str_contains(tr_systeme('troop'), 'Salutation de sapeur'));
echo "Le crédit Anthropic\n";
// La roue (credit.php) ne reçoit que jour et mois (Tour 1, Important 1) ; l'état complet, à la plateforme, se lit ici
// au serveur (tr_credit_etat), chez ce client, comme l'API le calculait.
[$c, , $j] = $http('GET', 'credit.php');
ok('credit.php : le plafond du jour et le budget du mois, rien de la plateforme', $c === 200 && array_keys((array) $j) === ['jour', 'mois'], json_encode($j));
$credit = fn(): array => [200, null, tr_credit_etat(true)];
[$c, , $j] = [200, null, tr_credit_etat()];
ok('sans solde relevé : l\'état complet le demande, lien vers la Console', $c === 200 && $j['saisi'] === null && str_contains($j['console'], 'platform.claude.com'), json_encode($j));
// Le solde est de la plateforme (lot 2) : saisi sur le serveur (bin/plateforme.php ecrire, tr_plateforme_cle_saisir).
ok('un solde illisible est refusé', (function () { try { tr_plateforme_cle_saisir('anthropic.solde', '12abc'); return false; } catch (InvalidArgumentException $e) { return true; } })());
// Le solde relevé il y a une heure ; une réponse de Troop depuis : 1 M jetons d'entrée et 100 000 de sortie sur Fable 5.2 = 8 + 4 = 12 $.
tr_plateforme_cle_saisir('anthropic.solde', '250,00');
tr_plateforme_reglage_ecrire('anthropic.solde_le', date('Y-m-d H:i:s', time() - 3600));
$conv = (int) tr_val('SELECT MAX(id) FROM ai_tro_conversations WHERE client_id = ?', [tr_client()]);
tr_message_ajouter($conv, 'assistant', [['type' => 'text', 'text' => 'compte']], 'claude-fable-5-2', ['input_tokens' => 1000000, 'output_tokens' => 100000]);
[$c, , $j] = $credit();
ok('sans clé admin : solde relevé − dépenses de Troop (au prix de Fable 5.2)', $c === 200 && $j['saisi'] == 250 && $j['source'] === 'troop' && $j['depense'] >= 12 && $j['depense'] < 13 && abs($j['estime'] - (250 - $j['depense'])) < 0.01, json_encode($j));
ok('plafond du jour (3 €, arrêt à 2,50 €, réponses courtes dès 2,10 €) : 12 $ dépensés, dit dans la roue', ($j['jour']['budget'] ?? null) == 3 && ($j['jour']['arret'] ?? null) == 2.5 && ($j['jour']['souple'] ?? null) == 2.1 && ($j['jour']['depense'] ?? 0) >= 12 && tr_budget_niveau() === 2, json_encode($j['jour'] ?? null));
$avant = count($requetes());
$r = tr_parler('donne-moi les chiffres de Halle');
ok('plafond atteint : Troop se tait, sans appel à Claude, et le dit', count($requetes()) === $avant && $r['humeur'] === 'quota' && str_contains($r['parole'], 'Plafond du jour') && $r['question']['statut'] === 'repondu', json_encode($r, JSON_UNESCAPED_UNICODE));
$cb = (int) tr_conversation_courante()['id'];
tr_message_ajouter($cb, 'user', [['type' => 'text', 'text' => 'encore une question']]);
$rb = tr_boucle(tr_conversation_courante(), ['role' => 'troop']);
ok('plafond vérifié avant CHAQUE appel (un tour long, les sous-agents) : rien ne part', count($requetes()) === $avant && $rb['stop'] === 'budget' && str_contains($rb['texte'], 'Plafond du jour'), json_encode($rb, JSON_UNESCAPED_UNICODE));
ok('une recherche web compte (10 $ les 1 000) ; sortie plafonnée à 16 000 jetons', abs(tr_cout_conso('claude-sonnet-5-5', ['server_tool_use' => ['web_search_requests' => 3]]) - 0.03) < 1e-9 && ($requetes()[0]['body']['max_tokens'] ?? 0) === 16000);
tr_reglage_ecrire('budget.jour', '16');
$res = tr_depenses_resume();
ok('diagnostic : les dépenses par jour, modèle et genre (la réponse à 12 $ sur Fable 5.2)', preg_match('/' . date('Y-m-d') . ' claude-fable-5-2 [a-z]+ : 12,[0-9]{2} \$/', $res) && str_contains($res, 'plafond de 16,00 €'), $res);
ok('70 % du plafond (12 € sur 16 €) : niveau 1, pas de mission', tr_budget_niveau() === 1 && tr_outil_executer('lancer_mission', ['titre' => 't', 'consigne' => 'c', 'sous_taches' => [['consigne' => 'x']]], [])[1] === true);
ok('budget dépassé : le contexte demande de répondre court', str_contains(tr_contexte(tr_conversation_courante()), 'Budget du jour presque épuisé'));
[$c] = $http('POST', 'reglages.php', ['cle' => 'budget.jour', 'val' => '0']);
ok('budget à 0 depuis la roue : sans limite', $c === 200 && tr_budget_niveau() === 0);
[$c] = $http('POST', 'reglages.php', ['cle' => 'effort', 'val' => 'max']);
[$c2] = $http('POST', 'reglages.php', ['cle' => 'effort', 'val' => 'xhigh']);
ok('effort du travail : Élevé ou Extra seulement', $c === 400 && $c2 === 200 && tr_effort() === 'xhigh');
tr_reglage_ecrire('effort', 'high');
echo "L'analyse complète et l'audit (seulement à la demande expresse du PDG)\n";
$avantM = (int) tr_val('SELECT COUNT(*) FROM ai_tro_missions WHERE client_id = ?', [tr_client()]);
[$texteA, $errA] = tr_outil_executer('lancer_audit', [], ['question_id' => null]);
$actA = tr_un("SELECT * FROM ai_tro_actions WHERE client_id = ? AND genre = 'audit' ORDER BY id DESC LIMIT 1", [tr_client()]);
ok('Troop ne lance rien : il propose, le PDG confirme à l\'écran (plafond à part, 15 €)', !$errA && str_contains($texteA, 'Rien n\'est lancé') && $actA && $actA['statut'] === 'attente'
    && (int) tr_val('SELECT COUNT(*) FROM ai_tro_missions WHERE client_id = ?', [tr_client()]) === $avantM && (json_decode((string) $actA['params'], true)['plafond'] ?? 0) == 15, $texteA);
[$c] = $http('POST', 'questions.php', ['op' => 'refuser', 'id' => (int) $actA['id']]);
ok('refusée : rien ne part', $c === 200 && (int) tr_val('SELECT COUNT(*) FROM ai_tro_missions WHERE client_id = ?', [tr_client()]) === $avantM);
tr_reglage_ecrire('sousagents.max', '1');
[$c, , $ja] = $http('POST', 'analyse.php', ['op' => 'lancer']);
$par = $c === 200 ? tr_un('SELECT * FROM ai_tro_missions WHERE client_id = ? AND id = ?', [tr_client(), (int) $ja['mission_id']]) : null;
$enfA = $par ? array_column(tr_tous('SELECT genre FROM ai_tro_missions WHERE client_id = ? AND parent_id = ? ORDER BY id', [tr_client(), (int) $par['id']]), 'genre') : [];
ok('le bouton : synchro des dépôts + 5 analystes de l\'entreprise, sous son plafond (15 €)', $par && (json_decode((string) $par['params'], true)['expres'] ?? 0) === 1
    && $enfA === ['synchro', 'analyse', 'analyse', 'analyse', 'analyse', 'analyse'], json_encode([$c, $ja, $enfA]));
[$c2] = $http('POST', 'analyse.php', ['op' => 'lancer']);
ok('une seule analyse complète à la fois', $c2 === 409);
tr_mission_arreter((int) $par['id']);
// Ce qu'elle dépense : à part, hors du plafond du jour.
$enf1 = (int) tr_val('SELECT id FROM ai_tro_missions WHERE client_id = ? AND parent_id = ? ORDER BY id DESC LIMIT 1', [tr_client(), (int) $par['id']]);
$cvx = tr_conversation_creer('expres', 'x', 'sousagent');
tr_maj('ai_tro_missions', $enf1, ['conversation_id' => (int) $cvx['id']]);
$jourAvant = tr_budget_jour()['depense'];
tr_message_ajouter((int) $cvx['id'], 'assistant', [['type' => 'text', 'text' => 'analyse']], 'claude-sonnet-5-5', ['input_tokens' => 7000000]);
ok('l\'analyse compte à part (14 €), pas dans le plafond du jour', tr_expres_depense((int) $par['id']) == 14 && tr_budget_jour()['depense'] == $jourAvant, json_encode([tr_expres_depense((int) $par['id']), tr_budget_jour(), $jourAvant]));
ok('son plafond : arrêt à 13,50 € pour 15 €, avant chaque appel', tr_expres_arret((int) $par['id']));
tr_message_ajouter((int) $cvx['id'], 'user', [['type' => 'text', 'text' => 'suite']]);
$rx = tr_boucle(tr_un('SELECT * FROM ai_tro_conversations WHERE client_id = ? AND id = ?', [tr_client(), (int) $cvx['id']]) + [], ['role' => 'sousagent', 'expres' => (int) $par['id']]);
ok('un sous-agent de l\'analyse s\'arrête à son plafond', $rx['stop'] === 'budget' && str_contains($rx['texte'], 'analyse complète'));
[$c, , $jg] = $http('GET', 'analyse.php');
ok('la roue voit la dernière analyse et ce qu\'elle a coûté', $c === 200 && $jg['plafond'] == 15 && $jg['derniere']['id'] === (int) $par['id'] && $jg['derniere']['depense'] == 14, json_encode($jg));
tr_reglage_ecrire('sousagents.max', '3');
$c1 = (int) tr_conversation_courante()['id']; tr_reglage_ecrire('modele.choisi', 'claude-opus-5-5'); $c2 = (int) tr_conversation_courante()['id'];
ok('le modèle change : conversation neuve (la réflexion d\'un modèle ne se relit pas avec un autre)', $c2 !== $c1 && (int) tr_conversation_courante()['id'] === $c2);
tr_reglage_ecrire('modele.choisi', 'claude-fable-5-2');
ok('une clé qui n\'est pas une clé admin est refusée', (function () { try { tr_plateforme_cle_saisir('anthropic.cle_admin', 'sk-ant-api03-pas-admin'); return false; } catch (InvalidArgumentException $e) { return true; } })());
tr_plateforme_cle_saisir('anthropic.cle_admin', 'sk-ant-admin01-test-factice');   // la clé de la plateforme (lot 2)
[$c, , $j] = $credit();
$cout = json_decode((string) (@file("$journal.cout")[0] ?? ''), true);
ok('avec la clé admin : les dépenses de toute l\'organisation (deux pages, centimes → 15 $)', $c === 200 && $j['source'] === 'organisation' && $j['depense'] == 15 && $j['estime'] == 235 && $j['a_jour'] === '2026-11-28T14:00:00Z', json_encode($j));
ok('API de coûts : beta analytics-usage-cost-2026-08-24, depuis le relevé', ($cout['beta'] ?? '') === 'analytics-usage-cost-2026-08-24' && str_starts_with($cout['get']['starting_at'] ?? '', gmdate('Y-m-d', time() - 3600)), json_encode($cout));
[$c, , $e] = $http('GET', 'etat.php');
[, , $roue] = $http('GET', 'credit.php?frais=1');
ok('la clé admin ne repart jamais vers la page (etat.php, credit.php : jour et mois, même avec la clé admin)', !str_contains(json_encode($e), 'sk-ant-admin01-test-factice')
    && !str_contains(json_encode($j), 'sk-ant-admin01') && array_keys((array) $roue) === ['jour', 'mois'], json_encode($roue));
tr_plateforme_reglage_ecrire('anthropic.cle_admin', 'sk-ant-admin01-mauvaise', true);
[$c, , $j] = $credit();
ok('clé admin refusée : retour aux dépenses de Troop, et l\'erreur est dite', $c === 200 && $j['source'] === 'troop' && str_contains((string) $j['erreur'], 'HTTP 401'), json_encode($j));
tr_plateforme_reglage_ecrire('anthropic.cle_admin', null);
echo "Les SMS (SMSAPI)\n";
tr_connexion_ecrire('smsapi', '', [], null);   // le compte SMS du client, sans clé encore : envoyer_sms suit la connexion smsapi (lot 4, Task 2)
$fsms = tr_test_serveur(__DIR__ . '/faux_smsapi.php', 18934, $tmp);
[$t, $err] = tr_outil_executer('envoyer_sms', (object) ['numero' => '0476 12 34 56', 'message' => 'Rappelle-moi pour Halle. Sam', 'destinataire' => 'Alain, Halle'], ['question_id' => (int) tr_val('SELECT MAX(id) FROM ai_tro_questions WHERE client_id = ?', [tr_client()])]);
$aid = (int) tr_val("SELECT id FROM ai_tro_actions WHERE client_id = ? AND genre = 'sms' ORDER BY id DESC", [tr_client()]);
ok('envoyer_sms prépare le SMS sans l\'envoyer, et dit qu\'il manque le jeton', !$err && $aid && str_contains($t, 'Rien n\'est encore parti') && str_contains($t, 'aucun jeton SMSAPI') && !is_file("$tmp/sms.jsonl"), $t);
[$t, $err] = tr_outil_executer('envoyer_sms', (object) ['numero' => '12', 'message' => 'x'], []);
ok('numéro illisible refusé', $err && str_contains($t, 'illisible'));
[$c] = $http('POST', 'reglages.php', ['cle' => 'sms.smsapi_cle', 'val' => 'sms-test-jeton-factice-1234567890']);
[$c2] = $http('POST', 'reglages.php', ['cle' => 'sms.expediteur', 'val' => 'NonValide']);
[$c3, , $j] = $http('GET', 'etat.php');
ok('roue : jeton SMSAPI rangé dans la table de Troop, masqué, expéditeur réglé', $c === 200 && $c2 === 200 && $j['sms']['cle'] && $j['sms']['source'] === 'réglage de Troop' && !str_contains(json_encode($j), 'sms-test-jeton') && $j['sms']['expediteur'] === 'NonValide', json_encode($j['sms'] ?? null));
[$c, , $j] = $http('GET', 'questions.php');
$carte = array_values(array_filter(array_merge(...array_map(fn($q) => $q['actions'], $j['questions'])), fn($a) => (int) $a['id'] === $aid))[0] ?? [];
ok('l\'écran montre le numéro et le texte à confirmer', ($carte['numero'] ?? '') === '+32476123456' && ($carte['message'] ?? '') === 'Rappelle-moi pour Halle. Sam', json_encode($carte));
[$c, , $j] = $http('POST', 'questions.php', ['op' => 'confirmer', 'id' => $aid]);
$envois = array_map(fn($l) => json_decode($l, true), @file("$tmp/sms.jsonl", FILE_IGNORE_NEW_LINES) ?: []);
$fait = tr_un('SELECT statut, resultat FROM ai_tro_actions WHERE client_id = ? AND id = ?', [tr_client(), $aid]);
ok('confirmé : parti en +32, expéditeur refusé (14) → reparti sans expéditeur', $fait['statut'] === 'fait' && count($envois) === 2 && $envois[0]['to'] === '32476123456' && $envois[0]['from'] === 'NonValide' && !isset($envois[1]['from']) && $envois[1]['encoding'] === 'utf-8', json_encode([$fait, $envois]));
ok('le résultat dit où et comment il est parti', str_contains((string) $fait['resultat'], 'SMS envoyé à +32476123456') && str_contains((string) $fait['resultat'], 'id SMS2'), (string) $fait['resultat']);
[$t, $err] = tr_outil_executer('envoyer_sms', (object) ['numero' => '+32476000000', 'message' => 'test'], []);
$aid2 = (int) tr_val("SELECT id FROM ai_tro_actions WHERE client_id = ? AND genre = 'sms' ORDER BY id DESC", [tr_client()]);
[$c] = $http('POST', 'questions.php', ['op' => 'refuser', 'id' => $aid2]);
ok('refusé : rien ne part', tr_val('SELECT statut FROM ai_tro_actions WHERE client_id = ? AND id = ?', [tr_client(), $aid2]) === 'refuse' && count(file("$tmp/sms.jsonl")) === 2);
tr_test_arreter($fsms);
echo "Les posts Facebook (module Social)\n";
$fbEtat = fn(): array => json_decode((string) @file_get_contents("$tmp/social.json"), true) ?: ['publications' => 0];
$noms = array_column(tr_outils('troop'), 'name');
ok('Troop a les outils Facebook (préparer, publier)', in_array('preparer_post_facebook', $noms, true) && in_array('publier_post_facebook', $noms, true));
$qf = tr_inserer('ai_tro_questions', ['texte' => 'fais un post pour la brioche à Halle', 'statut' => 'en_cours', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
[$tf, $ef] = tr_outil_executer('preparer_post_facebook', (object) ['texte' => 'Nouvelle brioche à {ville} !', 'image' => 'https://cdn.example/brioche.jpg', 'pages' => ['halle']], ['question_id' => $qf]);
$af = tr_un("SELECT * FROM ai_tro_actions WHERE client_id = ? AND genre = 'facebook' ORDER BY id DESC LIMIT 1", [tr_client()]);
ok('préparer : un brouillon, rien de publié, une action à confirmer', !$ef && str_contains($tf, 'RIEN n\'est publié') && $af && $af['statut'] === 'attente' && ($fbEtat()['publications'] ?? 0) === 0, $tf);
[$tf2, $ef2] = tr_outil_executer('preparer_post_facebook', (object) ['texte' => 'x', 'pages' => ['Bruxelles']], []);
[$tf3, $ef3] = tr_outil_executer('preparer_post_facebook', (object) ['texte' => 'x', 'pages' => ['Wavre']], []);
ok('une Page inconnue, ou sans Page Facebook : refusée, et il dit lesquelles existent', $ef2 && str_contains($tf2, 'Halle') && $ef3 && str_contains($tf3, 'pas de Page Facebook'), "$tf2 | $tf3");
[$c, , $jq] = $http('GET', "questions.php?id=$qf");
$apf = $jq['question']['actions'][0]['apercu'] ?? [];
ok('l\'écran reçoit l\'aperçu : la Page, le message tel que publié, la photo', $c === 200 && ($apf['pages'][0]['nom'] ?? '') === 'Halle'
    && ($apf['pages'][0]['message'] ?? '') === 'Nouvelle brioche à Halle !' && ($apf['images'][0] ?? '') === 'https://cdn.example/brioche.jpg', json_encode($jq));
$qok = tr_inserer('ai_tro_questions', ['texte' => 'ok merci', 'statut' => 'en_cours', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
[$tp, $ep] = tr_outil_executer('publier_post_facebook', (object) ['action' => (int) $af['id']], ['question_id' => $qok]);
ok('publier sans que le PDG l\'ait demandé en toutes lettres : refusé, rien ne part', $ep && ($fbEtat()['publications'] ?? 0) === 0
    && tr_val('SELECT statut FROM ai_tro_actions WHERE client_id = ? AND id = ?', [tr_client(), (int) $af['id']]) === 'attente', $tp);
$qgo = tr_inserer('ai_tro_questions', ['texte' => 'parfait, poste-le', 'statut' => 'en_cours', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
[$tp, $ep] = tr_outil_executer('publier_post_facebook', (object) ['action' => (int) $af['id']], ['question_id' => $qgo]);
ok('« poste-le » : publié sur la Page de Halle, l\'action est faite', !$ep && str_contains($tp, 'Publié sur Facebook : Halle') && ($fbEtat()['publications'] ?? 0) === 1
    && tr_val('SELECT statut FROM ai_tro_actions WHERE client_id = ? AND id = ?', [tr_client(), (int) $af['id']]) === 'fait', $tp);
[$tp, $ep] = tr_outil_executer('publier_post_facebook', (object) ['action' => (int) $af['id']], ['question_id' => $qgo]);
ok('le redemander ne republie pas', !$ep && str_contains($tp, 'déjà publié') && ($fbEtat()['publications'] ?? 0) === 1, $tp);
tr_outil_executer('preparer_post_facebook', (object) ['texte' => 'Le pain du dimanche'], ['question_id' => $qf]);
$af2 = (int) tr_val("SELECT id FROM ai_tro_actions WHERE client_id = ? AND genre = 'facebook' ORDER BY id DESC LIMIT 1", [tr_client()]);
[$c] = $http('POST', 'questions.php', ['op' => 'confirmer', 'id' => $af2]);
ok('le bouton « Publier sur Facebook » : publié sur la page de la marque', $c === 200 && tr_val('SELECT statut FROM ai_tro_actions WHERE client_id = ? AND id = ?', [tr_client(), $af2]) === 'fait'
    && str_contains((string) tr_val('SELECT resultat FROM ai_tro_actions WHERE client_id = ? AND id = ?', [tr_client(), $af2]), "L'Atelier By") && ($fbEtat()['publications'] ?? 0) === 2);

// 03/12/2026 (Sam : « ça doit être le Trooper », devant la fermeture de Halle annoncée à la main) : la langue de la Page,
// la programmation, l'affiche A4.
[$tn, $en] = tr_outil_executer('preparer_post_facebook', (object) ['texte' => 'Fermé lundi', 'pages' => ['Ninove']], []);
ok('une Page flamande (néerlandais seul) sans texte en néerlandais : refusé, il dit pourquoi', $en && str_contains($tn, 'publie en néerlandais'), $tn);
$demain = date('Y-m-d', time() + 86400);
[$tn, $en] = tr_outil_executer('preparer_post_facebook', (object) ['texte_nl' => 'Gesloten op maandag', 'pages' => ['Ninove'], 'date' => date('Y-m-d', time() - 86400), 'heure' => '19:00'], []);
ok('programmer dans le passé : refusé', $en && str_contains($tn, 'passé'), $tn);
[$tn, $en] = tr_outil_executer('preparer_post_facebook', (object) ['texte_nl' => 'Gesloten op maandag', 'pages' => ['Ninove'], 'date' => $demain], []);
ok('programmer sans l\'heure : refusé', $en && str_contains($tn, 'HH:MM'), $tn);
$qn = tr_inserer('ai_tro_questions', ['texte' => 'annonce la fermeture de Ninove, programme le post demain à 19 h', 'statut' => 'en_cours', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
[$tn, $en] = tr_outil_executer('preparer_post_facebook', (object) ['texte_nl' => 'Gesloten op maandag', 'pages' => ['Ninove'], 'date' => $demain, 'heure' => '19:00'], ['question_id' => $qn]);
$an = tr_un("SELECT * FROM ai_tro_actions WHERE client_id = ? AND genre = 'facebook' ORDER BY id DESC LIMIT 1", [tr_client()]);
ok('préparé avec une date : un brouillon, RIEN de programmé ni de publié, la langue de la Page dite', !$en && str_contains($tn, 'RIEN n\'est programmé') && str_contains($tn, 'Ninove : nl')
    && $an['statut'] === 'attente' && ($fbEtat()['programmations'] ?? 0) === 0 && str_contains($an['titre'], 'programmé le'), $tn);
[$c, , $jn] = $http('GET', "questions.php?id=$qn");
$apn = $jn['question']['actions'][0]['apercu'] ?? [];
ok('l\'écran reçoit l\'aperçu en néerlandais et la date (« Programmer le … à 19:00 »)', $c === 200 && ($apn['pages'][0]['message'] ?? '') === 'Gesloten op maandag'
    && ($apn['programme']['date'] ?? '') === $demain && str_ends_with((string) ($apn['programme']['texte'] ?? ''), 'à 19:00'), json_encode($apn));
[$c] = $http('POST', 'questions.php', ['op' => 'confirmer', 'id' => (int) $an['id']]);
ok('le bouton « Programmer » : programmé au module Social, rien publié maintenant', $c === 200 && tr_val('SELECT statut FROM ai_tro_actions WHERE client_id = ? AND id = ?', [tr_client(), (int) $an['id']]) === 'fait'
    && str_contains((string) tr_val('SELECT resultat FROM ai_tro_actions WHERE client_id = ? AND id = ?', [tr_client(), (int) $an['id']]), 'Programmé sur Facebook : Ninove')
    && ($fbEtat()['programmations'] ?? 0) === 1 && ($fbEtat()['publications'] ?? 0) === 2);
$qp = tr_inserer('ai_tro_questions', ['texte' => 'ok programme-le', 'statut' => 'en_cours', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
tr_outil_executer('preparer_post_facebook', (object) ['texte' => 'Fermé lundi', 'texte_nl' => 'Gesloten maandag', 'pages' => ['Halle'], 'date' => $demain, 'heure' => '18:30'], ['question_id' => $qn]);
$ap2 = (int) tr_val("SELECT id FROM ai_tro_actions WHERE client_id = ? AND genre = 'facebook' ORDER BY id DESC LIMIT 1", [tr_client()]);
[$tp, $ep] = tr_outil_executer('publier_post_facebook', (object) ['action' => $ap2], ['question_id' => $qp]);
ok('« programme-le » en toutes lettres : programmé (pas publié)', !$ep && str_contains($tp, 'Programmé sur Facebook : Halle') && str_contains($tp, 'à 18:30')
    && ($fbEtat()['programmations'] ?? 0) === 2 && ($fbEtat()['publications'] ?? 0) === 2, $tp);

[$tl, $el] = tr_outil_executer('social_lire', (object) ['chemin' => '/bilan', 'parametres' => ['periode' => 'mois', 'forcer' => '1']], []);
ok('Troop lit tout le module Social (lecture, par la connexion Social), sans jamais « forcer » un calcul', !$el && str_contains($tl, '"periode":"mois"') && str_contains($tl, '"forcer":false'), $tl);
[$tl, $el] = tr_outil_executer('social_lire', (object) ['chemin' => '/integration/posts'], []);
ok('… mais pas ses routes d\'écriture', $el);
echo "Les rôles de Troop (la matrice)\n";
$sysR = tr_systeme('troop');
ok('la matrice des rôles est dans son prompt : qui prend quoi, ce qu\'il lit, ce dont il rend compte, son bilan', str_contains($sysR, '[[role:<id>]]') && str_contains($sysR, 'directeur-financier (Directeur financier)')
    && str_contains($sysR, 'Rend compte de : CA face à l\'an passé') && str_contains($sysR, 'community-manager (Community manager)'));
$dR = tr_decouper("[[content]][[role:directeur-financier]][[bilan:h2]] Le CA monte de 6 %.\n[[ecran]]\n- détail");
ok('le rôle et son bilan sont lus, la parole reste propre, le portrait existe', $dR['role'] === 'directeur-financier' && $dR['bilan'] === 2 && $dR['parole'] === 'Le CA monte de 6 %.'
    && $dR['portrait'] === 'metiers/trooper_M04-direction_MET-25_directeur-financier_H2-content.svg' && is_file(dirname(__DIR__) . '/public/' . $dR['portrait']), json_encode($dR, JSON_UNESCAPED_UNICODE));
$dR = tr_decouper('[[content]][[role:astronaute]][[bilan:h1]] Hop.');
ok('un rôle inconnu : le robot habituel', $dR['role'] === null && $dR['portrait'] === null && $dR['parole'] === 'Hop.');
$manquants = [];
foreach (TR_ROLES as $id => $r) foreach (TR_BILANS as $n => $b) if (!is_file(dirname(__DIR__) . "/public/metiers/trooper_M04-direction_{$r[1]}_{$id}_H$n-$b.svg")) $manquants[] = "$id H$n";
ok('les 30 portraits (6 rôles × 5 humeurs) sont livrés', !$manquants, implode(', ', $manquants));
$rR = tr_parler("donne-moi le chiffre d'affaires du mois");
ok('une question de finances : le directeur financier répond (portrait H2 content)', ($rR['role'] ?? '') === 'directeur-financier' && ($rR['bilan'] ?? 0) === 2, json_encode($rR, JSON_UNESCAPED_UNICODE));

ok('le poste deviné dès la question (post → community manager, CA → directeur financier, « postes à pourvoir » → recruteur, bonjour → aucun)',
    tr_role_devine('vraiment faire un poste') === 'community-manager' && tr_role_devine("le chiffre d'affaires du mois") === 'directeur-financier'
    && tr_role_devine('3 postes à pourvoir') === 'recruteur' && tr_role_devine('combien de réclamations ?') === 'controle-qualite' && tr_role_devine('Bonjour Troop') === null);
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'fais un post pour la brioche']);
ok('la page reçoit le poste tout de suite (événement « role »), avant la réponse de Claude', $c === 200 && preg_match('/event: role\ndata: \{"role":"community-manager"/', $corps) === 1
    && strpos($corps, 'event: role') < strpos($corps, 'event: texte'), substr($corps, 0, 400));
ok('une erreur de crédit Anthropic est dite en français, avec quoi faire', str_contains(tr_erreur_lisible('Your credit balance is too low to access the Anthropic API. Please go to Plans & Billing'), 'Plus de crédit chez Anthropic'));

[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'présente-moi tous tes postes']);
ok("« présente tous tes postes » : la fiche de l'équipe (12 postes, portrait, ce qu'ils font et rendent compte) arrive tout de suite, sans un poste seul",
    $c === 200 && preg_match('/event: equipe\ndata: (\{.*\})/', $corps, $mq) === 1 && count(json_decode($mq[1], true)['roles'] ?? []) === 12
    && !str_contains($corps, 'event: role') && str_contains($mq[1], 'Rend') === false && str_contains($mq[1], '"compte"'), substr($corps, 0, 300));

// Une photo (29/11/2026, Sam : « Assistant technique (possibilité de mettre une photo) : est-ce poussé, est-ce bien cuit ? »)
$im = imagecreatetruecolor(80, 60); imagefill($im, 0, 0, imagecolorallocate($im, 214, 160, 78)); ob_start(); imagejpeg($im); $jpg = ob_get_clean();
file_put_contents($journal, '');
[$c, $corps] = $http('POST', 'parler.php', ['texte' => '', 'photo' => 'data:image/jpeg;base64,' . base64_encode($jpg)]);
$req = array_values(array_filter(array_map(fn($l) => json_decode($l, true), file($journal) ?: [])));
$rq = array_values(array_filter($req, fn($r) => str_contains(json_encode($r['body']['messages'] ?? []), 'POUSSE')))[0] ?? ['body' => ['messages' => []]];
$umsg = array_values(array_filter($rq['body']['messages'], fn($m) => $m['role'] === 'user'));
$der = end($umsg) ?: ['content' => []]; $blocs = array_column($der['content'], 'type');
$img = array_values(array_filter($der['content'], fn($b) => ($b['type'] ?? '') === 'image'))[0] ?? [];
ok('une photo seule : l\'assistant technique tout de suite, la question par défaut, l\'image en base64 pour Claude (et la consigne : pousse, cuisson)',
    $c === 200 && preg_match('/event: role\ndata: \{"role":"assistant-technique"/', $corps) === 1 && $blocs === ['image', 'text']
    && ($img['source']['type'] ?? '') === 'base64' && ($img['source']['media_type'] ?? '') === 'image/jpeg' && base64_decode($img['source']['data'] ?? '') === $jpg
    && str_contains($der['content'][1]['text'], 'Est-ce bien poussé ? Est-ce bien cuit ?') && str_contains($der['content'][1]['text'], 'POUSSE') && !isset($img['tr_photo']),
    substr($corps, 0, 300) . json_encode($blocs));
$rangee = json_decode((string) tr_val("SELECT contenu FROM ai_tro_messages WHERE client_id = ? AND role = 'user' AND contenu LIKE '%tr_photo%' ORDER BY id DESC LIMIT 1", [tr_client()]), true);
ok('… rangée dans les données de Troop (photos/), pas dans la conversation', is_file(tr_donnees() . '/' . ($rangee[0]['tr_photo'] ?? 'x')) && !str_contains(json_encode($rangee), base64_encode($jpg))
    && str_starts_with((string) tr_val("SELECT texte FROM ai_tro_questions WHERE client_id = ? ORDER BY id DESC LIMIT 1", [tr_client()]), '📷 '));
file_put_contents($journal, '');
[$c] = $http('POST', 'parler.php', ['texte' => 'Et la suivante ?']);
$req = array_values(array_filter(array_map(fn($l) => json_decode($l, true), file($journal) ?: [])));
$tout = ''; foreach ($req as $r) { $t = json_encode($r['body']['messages'], JSON_UNESCAPED_UNICODE); if (str_contains($t, 'Et la suivante ?')) { $tout = $t; break; } }
ok('au tour suivant, la photo ne repart pas (un rappel à sa place)', $c === 200 && !str_contains($tout, '"type":"image"') && str_contains($tout, 'une photo envoyée plus tôt'), substr($tout, 0, 1500));
$nq = (int) tr_val('SELECT COUNT(*) FROM ai_tro_questions WHERE client_id = ?', [tr_client()]);
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'x', 'photo' => 'data:image/jpeg;base64,' . base64_encode('pas une image')]);
ok('une photo illisible est refusée, sans question créée', str_contains($corps, 'event: erreur') && str_contains($corps, 'photo') && (int) tr_val('SELECT COUNT(*) FROM ai_tro_questions WHERE client_id = ?', [tr_client()]) === $nq, substr($corps, 0, 300));

// Objectif du jour dépassé (le cockpit dit 112 %) : Troop danse, à l'ouverture et quand le PDG salue.
tr_reglage_ecrire('objectif.jour', json_encode(['date' => date('Y-m-d'), 'quand' => time(), 'pct' => 112, 'ca' => 1120.0, 'objectif' => 1000.0]));
[$c, , $j] = $http('GET', 'accueil.php');
ok('au-delà de 100 % de l\'objectif du jour : « on est à 112 % » et Troop danse', $c === 200 && $j['danse'] === true && str_contains($j['texte'], '112 %'), json_encode($j, JSON_UNESCAPED_UNICODE));
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Salut Troop']);
ok('le PDG salue un jour à 112 % : la page reçoit « danse »', $c === 200 && str_contains($corps, "event: danse\ndata: {\"pct\":112,\"cfg\":"), substr($corps, 0, 300));
tr_reglage_ecrire('objectif.jour', json_encode(['date' => date('Y-m-d'), 'quand' => time(), 'pct' => 87, 'ca' => 870.0, 'objectif' => 1000.0]));
[$c, , $j] = $http('GET', 'accueil.php');
ok('sous 100 % : pas de danse', $j['danse'] === false);
$danses = glob(dirname(__DIR__) . '/public/danses/trooper_D0*_DNS-*.svg');
ok('les 60 danses du design (10 danses × 6 moments de la journée) sont livrées', count($danses) === 60);
$js = file_get_contents(dirname(__DIR__) . '/public/app.js'); $css = file_get_contents(dirname(__DIR__) . '/public/app.css');
ok('la danse : 5 s en plein écran, puis Troop revient', str_contains($js, 'const DANSE_MS = 5000;') && str_contains($js, 'function finDanse()')
    && str_contains($css, '#danse { position: fixed; inset: 0;') && count(array_filter(['D01-tres-tot', 'D02-tot', 'D03-midi', 'D04-apres-midi', 'D05-soir', 'D06-nuit'], fn($p) => str_contains($js, "'$p': ['#"))) === 6);
ok('la danse montre le chiffre : « 112 % » de l\'objectif du jour (accueil et salutation le passent)', str_contains($js, "if (ev === 'danse') danser(d.pct, d.cfg);")
    && str_contains($js, 'danser(j.objectif && j.objectif.pct, j.danse_cfg)') && str_contains($js, "de l'objectif du jour") && str_contains($css, '#danse .danse-pct {'));
tr_reglage_ecrire('objectif.jour', null);

echo "Les visuels au design system\n";
// la maison d'essai (lot 2, tâche 7) : la police libre DejaVu Sans, les modèles annonce et affiche (tests/fixtures/), le site marque.test
ok('la maison d\'essai : sa police libre est là', tr_test_semer_maison(), TR_TEST_POLICE);
$dsT = tr_outil_executer('design_system_visuels', (object) [], [])[0];
ok('le design system lu à sa source (catalogue du module Social) : palette, polices, logos, illustrations', str_contains($dsT, '#8D1D2C Ruby') && str_contains($dsT, '"DejaVu Sans"')
    && str_contains($dsT, 'logo-clair') && str_contains($dsT, 'ds-p-croissant (Croissant)') && str_contains($dsT, 'Pastille Ruby'), substr($dsT, 0, 400));
$svgOk = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350"><rect width="1080" height="1350" fill="#8D1D2C"/>'
    . '<text x="540" y="500" text-anchor="middle" font-family="DejaVu Sans" font-size="120" fill="#F5EFE4">FERMÉ LUNDI</text>'
    . '<text x="540" y="620" text-anchor="middle" style="font-family:\'DejaVu Sans\';fill:#F5EFE4" font-size="40">Réouverture mardi</text>'
    . '<image href="ds-p-croissant" x="390" y="700" width="300" height="120"/><image href="logo-clair" x="390" y="1210" width="300" height="51"/></svg>';
[$tv, $ev] = tr_outil_executer('preparer_post_facebook', (object) ['texte' => 'Fermé lundi', 'visuel' => $svgOk, 'pages' => ['Halle']], ['question_id' => $qf]);
$vis = $fbEtat()['visuels'] ?? [];
$pngV = $vis ? base64_decode(substr((string) end($vis), strlen('data:image/png;base64,'))) : '';
$dimV = $pngV !== '' ? getimagesizefromstring($pngV) : false;
$apV = json_decode((string) tr_val("SELECT params FROM ai_tro_actions WHERE client_id = ? AND genre = 'facebook' ORDER BY id DESC LIMIT 1", [tr_client()]), true);
ok('le visuel au design system est rendu en PNG ×2 (2160×2700) et part au module Social ; l\'aperçu montre l\'image publiée', !$ev && $dimV && $dimV[0] === 2160 && $dimV[1] === 2700
    && str_starts_with((string) ($apV['images'][0] ?? ''), 'https://social.test/uploads/'), $tv);
$imgs = fn(): array => file_exists("$tmp/social.json.img") ? file("$tmp/social.json.img", FILE_IGNORE_NEW_LINES) : [];
ok('sur la Page de Halle, qui a son logo : le logo du franchisé à la place du logo officiel', str_contains($tv, 'Logo : celui du franchisé') && in_array('/img/logo-halle.png', $imgs(), true)
    && !in_array('/img/logo-white.png', $imgs(), true), $tv . ' | ' . implode(',', $imgs()));
@unlink("$tmp/social.json.img");
[$tv, $ev] = tr_outil_executer('preparer_post_facebook', (object) ['texte' => 'Fermé lundi', 'visuel' => $svgOk], ['question_id' => $qf]);
ok('sur la page de la marque : le logo officiel', !$ev && str_contains($tv, "Logo : l'officiel de la marque") && in_array('/img/logo-white.png', $imgs(), true) && !in_array('/img/logo-halle.png', $imgs(), true), $tv);
[$tv, $ev] = tr_outil_executer('preparer_post_facebook', (object) ['texte' => 'x', 'visuel' => str_replace(['DejaVu Sans', 'fill="#8D1D2C"'], ['Arial', 'fill="red"'], $svgOk)], []);
ok('une police ou une couleur hors design system : refusé, et il dit quoi corriger', $ev && str_contains($tv, 'police hors design system : Arial') && str_contains($tv, 'couleur hors design system : red'), $tv);
[$tv, $ev] = tr_outil_executer('preparer_post_facebook', (object) ['texte' => 'x', 'visuel' => str_replace('ds-p-croissant', 'https://example.com/photo.png', $svgOk)], []);
ok('une image venue d\'ailleurs que le design system, la médiathèque ou le catalogue : refusée', $ev && str_contains($tv, 'image refusée'), $tv);
[$tv, $ev] = tr_outil_executer('preparer_post_facebook', (object) ['texte' => 'x', 'visuel' => str_replace('ds-p-croissant', 'http://marque.test/landing/facade.png', $svgOk)], []);
ok('une photo d\'un hôte admis, mais en http:// : refusée sans être lue (tr_url_permise)', $ev && str_contains($tv, 'image refusée'), $tv);
[$tv, $ev] = tr_outil_executer('preparer_post_facebook', (object) ['texte' => 'x', 'visuel' => str_replace('<rect', '<script>alert(1)</script><rect', $svgOk)], []);
ok('rien d\'actif dans un visuel (script) : refusé', $ev && str_contains($tv, 'élément refusé'), $tv);
[$tv, $ev] = tr_outil_executer('preparer_post_facebook', (object) ['texte' => 'x', 'visuel' => str_replace('0 0 1080 1350', '0 0 800 800', $svgOk)], []);
ok('un format hors design system : refusé', $ev && str_contains($tv, 'format refusé'), $tv);
// L'affiche A4 (03/12/2026)
$svgA4 = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1240 1754"><rect width="1240" height="1754" fill="#F5EFE4"/>'
    . '<text x="620" y="700" text-anchor="middle" font-family="DejaVu Sans" font-size="110" fill="#8D1D2C">GESLOTEN</text>'
    . '<text x="620" y="820" text-anchor="middle" font-family="DejaVu Sans" font-size="60" fill="#8D1D2C">Fermé · maandag 30.11</text>'
    . '<image href="logo-fonce" x="470" y="1560" width="300" height="51"/></svg>';
ok('Troop a l\'outil d\'affiche', in_array('preparer_affiche', array_column(tr_outils('troop'), 'name'), true));
$qa = tr_inserer('ai_tro_questions', ['texte' => 'fais l\'affiche A4 de la fermeture', 'statut' => 'en_cours', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
[$ta, $ea] = tr_outil_executer('preparer_affiche', (object) ['visuel' => $svgA4, 'titre' => 'Halle — fermé le 30/11'], ['question_id' => $qa]);
$aa = tr_un("SELECT * FROM ai_tro_actions WHERE client_id = ? AND genre = 'affiche' ORDER BY id DESC LIMIT 1", [tr_client()]);
$pa = json_decode((string) ($aa['params'] ?? '{}'), true) ?: [];
$pdfA = (string) @file_get_contents(tr_donnees() . '/' . ($pa['fichier'] ?? 'x') . '.pdf');
$pngA = (string) @file_get_contents(tr_donnees() . '/' . ($pa['fichier'] ?? 'x') . '.png');
$dimA = $pngA !== '' ? getimagesizefromstring($pngA) : false;
// la taille de la page : dans un flux compressé du PDF (rsvg-convert)
$mediaBox = function (string $pdf): string {
    preg_match_all('#stream\r?\n(.*?)endstream#s', $pdf, $mm);
    foreach (array_merge([$pdf], array_map(fn($x) => (string) @gzuncompress($x), $mm[1])) as $t) if (preg_match('#/MediaBox\s*\[\s*([^\]]+?)\s*\]#', $t, $m)) return $m[1];
    return '';
};
ok('l\'affiche : vérifiée au design system, rendue en PDF A4 (595 × 842 pt) et en aperçu 1240 × 1754, rien envoyé', !$ea && $aa && $aa['statut'] === 'fait'
    && str_starts_with($pdfA, '%PDF') && $mediaBox($pdfA) === '0 0 595.275591 841.889764' && $dimA && $dimA[0] === 1240 && $dimA[1] === 1754, $ta);
[$c, $corpsA] = $http('GET', 'affiche.php?id=' . (int) $aa['id'] . '&f=pdf');
ok('elle se télécharge (PDF)', $c === 200 && str_starts_with((string) $corpsA, '%PDF'), (string) $c);
[$c, , $ja] = $http('GET', "questions.php?id=$qa");
ok('l\'écran la reçoit avec la réponse (titre, aperçu)', $c === 200 && ($ja['question']['actions'][0]['affiche']['titre'] ?? '') === 'Halle — fermé le 30/11', json_encode($ja['question']['actions'] ?? null));
[$ta, $ea] = tr_outil_executer('preparer_affiche', (object) ['visuel' => $svgOk], []);
ok('une affiche hors format A4 : refusée', $ea && str_contains($ta, '0 0 1240 1754'), $ta);
[$ta, $ea] = tr_outil_executer('preparer_affiche', (object) ['visuel' => str_replace('DejaVu Sans', 'Comic Sans MS', $svgA4)], []);
ok('une affiche hors design system : refusée', $ea && str_contains($ta, 'police hors design system'), $ta);
// Mieux que la page blanche (03/12/2026, Sam : « le résultat via Troop est moins bon que via le prompt ») : les modèles
// éprouvés, et l'essai qui rend l'IMAGE du rendu à Claude.
$noms = array_column(tr_outils('troop'), 'name');
ok('Troop a les modèles et l\'essai', in_array('modele_visuel', $noms, true) && in_array('essayer_visuel', $noms, true));
[$tm, $em] = tr_outil_executer('modele_visuel', (object) [], []);
ok('la liste des modèles (ceux du client)', !$em && str_contains($tm, 'annonce (') && str_contains($tm, 'affiche ('), $tm);
foreach (['annonce' => TR_DS_FORMATS, 'affiche' => TR_DS_A4] as $mn => $fm) {
    [$tm, $em] = tr_outil_executer('modele_visuel', (object) ['nom' => $mn], []);
    $svgM = (string) preg_replace('#href="https://[^"]+"#', 'href="logo-fonce"', substr($tm, (int) strpos($tm, '<svg')));
    $okM = !$em; try { tr_visuel_verifier($svgM, null, $fm); } catch (Throwable $e) { $okM = false; $tm = $e->getMessage(); }
    ok("le modèle $mn est au design system (polices, couleurs, format)", $okM, $tm);
}
$avantA = (int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ?", [tr_client()]);
[$te, $ee] = tr_outil_executer('essayer_visuel', (object) ['visuel' => $svgOk], []);
$imgE = is_array($te) ? array_values(array_filter($te, fn($b) => ($b['type'] ?? '') === 'image')) : [];
$dimE = $imgE ? getimagesizefromstring(base64_decode($imgE[0]['source']['data'])) : false;
ok('l\'essai rend l\'IMAGE du rendu (JPEG 540×675) à Claude, et rien n\'est créé', !$ee && $dimE && $dimE[0] === 540 && $dimE[1] === 675 && $dimE['mime'] === 'image/jpeg'
    && (int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ?", [tr_client()]) === $avantA, is_string($te) ? $te : '');
[$te, $ee] = tr_outil_executer('essayer_visuel', (object) ['visuel' => $svgA4, 'format' => 'affiche'], []);
$imgE = is_array($te) ? array_values(array_filter($te, fn($b) => ($b['type'] ?? '') === 'image')) : [];
$dimE = $imgE ? getimagesizefromstring(base64_decode($imgE[0]['source']['data'])) : false;
ok('l\'essai d\'une affiche A4', !$ee && $dimE && $dimE[0] === 558 && $dimE[1] === 789, is_string($te) ? $te : '');
[$te, $ee] = tr_outil_executer('essayer_visuel', (object) ['visuel' => str_replace('DejaVu Sans', 'Arial', $svgOk)], []);
ok('l\'essai refuse ce qui sort du design system, comme pour de vrai', $ee && str_contains((string) $te, 'police hors design system'));
// le détourage : le fond uni d'un dessin devient transparent
$imD = imagecreatetruecolor(60, 40); imagefill($imD, 0, 0, imagecolorallocate($imD, 253, 245, 239)); imagefilledrectangle($imD, 20, 10, 40, 30, imagecolorallocate($imD, 141, 29, 44));
$pD = imagecreatefromstring(tr_visuel_detourer($imD));
ok('#detourer : le fond devient transparent, le trait reste', (imagecolorat($pD, 2, 2) >> 24) === 127 && (imagecolorat($pD, 30, 20) >> 24) === 0);
// l'image d'un essai ne repart pas aux tours suivants
$msgsE = [(object) ['role' => 'user', 'content' => [(object) ['type' => 'text', 'text' => 'fais un post']]],
    (object) ['role' => 'assistant', 'content' => [(object) ['type' => 'tool_use', 'id' => 't1', 'name' => 'essayer_visuel', 'input' => new stdClass()]]],
    (object) ['role' => 'user', 'content' => [(object) ['type' => 'tool_result', 'tool_use_id' => 't1', 'content' => [(object) ['type' => 'image', 'source' => (object) ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => 'AAAA']]]]]],
    (object) ['role' => 'assistant', 'content' => [(object) ['type' => 'text', 'text' => 'voilà']]],
    (object) ['role' => 'user', 'content' => [(object) ['type' => 'text', 'text' => 'et maintenant ?']]]];
$msgsE = tr_messages_photos($msgsE);
ok('le rendu regardé ne repart pas aux tours suivants (un rappel à sa place)', ($msgsE[2]->content[0]->content[0]->type ?? '') === 'text');
// La Médiathèque de l'ERP (03/12/2026) : sa définition reste, déclarée pour la connexion TF Buddy (TR_OUTILS_CONNEXION,
// outil → type, lot 4, Task 2) ; réservée jusqu'au protocole, jamais proposée ni exécutée (lot 3 : la connexion par code
// SMS ne garde aucun jeton de l'ERP)
ok('la Médiathèque de l\'ERP et erp_mes_magasins : déclarées pour la connexion tfbuddy, pas proposées à Claude', TR_OUTILS_CONNEXION['mediatheque_erp'] === 'tfbuddy'
    && TR_OUTILS_CONNEXION['erp_mes_magasins'] === 'tfbuddy' && !array_intersect(['mediatheque_erp', 'erp_mes_magasins'], array_column(tr_outils_permis(tr_outils('troop'), tr_dirigeant()), 'name')));
[$tm, $em] = tr_outil_executer('mediatheque_erp', (object) ['parametres' => ['search' => 'halle']], []);
ok('… ni exécutée si Claude l\'appelle quand même : « pas de connexion à TF Buddy », rien n\'est appelé', $em && $tm === 'pas de connexion à TF Buddy pour ce compte' && !is_file("$tmp/erp.jsonl"), $tm);
[$ta, $ea] = tr_outil_executer('preparer_affiche', (object) ['visuel' => str_replace('<image href="logo-fonce"', '<image href="erp-media:12" x="320" y="900" width="600" height="450"/><image href="logo-fonce"', $svgA4), 'titre' => 'Avec la façade'], []);
ok('une photo de la Médiathèque dans une affiche (erp-media:<id>) : refusée en clair, rien n\'est appelé', $ea && str_contains($ta, 'pas encore branchée') && !is_file("$tmp/erp.jsonl"), $ta);
ok('les photos des sites de la marque (réglage visuel.sites) sont admises, pas les autres', tr_visuel_hote_admis('marque.test') && tr_visuel_hote_admis('www.marque.test') && !tr_visuel_hote_admis('marque.test.example.com'));

echo "Une mission en vrais processus\n";
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'lance une mission en vrai']);
$mid = (int) tr_val("SELECT id FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NULL AND genre = 'mission' ORDER BY id DESC", [tr_client()]);
$fin = time() + 40; $st = '';
while (time() < $fin) { $http('GET', 'questions.php'); $st = (string) tr_val('SELECT statut FROM ai_tro_missions WHERE client_id = ? AND id = ?', [tr_client(), $mid]); if ($st === 'fini') break; usleep(500000); }
ok('les sous-agents ont tourné dans leurs processus et la mission est finie', $st === 'fini', "statut $st ; journal : " . @file_get_contents("$tmp/donnees/clients/1/journaux/worker.log"));
[$c, , $j] = $http('GET', 'questions.php');
ok('questions.php : la liste et les missions', $c === 200 && count($j['questions']) >= 8 && $j['missions'][0]['enfants']);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
