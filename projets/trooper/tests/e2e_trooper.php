<?php
// ============================================================================
//  Trooper — test de bout en bout, sans réseau : SQLite, un faux serveur
//  Claude (faux_claude.php), le vrai code, les vraies pages HTTP et de vrais
//  processus de sous-agents.
//      php projets/trooper/tests/e2e_trooper.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

$tmp = sys_get_temp_dir() . '/trooper-e2e-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/trooper.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
$journal = "$tmp/faux.jsonl";
// WSB : projets/trooper/site (code dans site/lib) ; consultant_BO : trooper/public/trooper (code dans trooper/src).
$site = is_dir(dirname(__DIR__) . '/site') ? dirname(__DIR__) . '/site' : dirname(__DIR__) . '/public/trooper';
$lib = is_dir(dirname(__DIR__) . '/site') ? $site . '/lib/tout.php' : dirname(__DIR__) . '/src/tout.php';
$pf = 18931; $ps = 18932;
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv("TROOPER_ANTHROPIC_URL=http://127.0.0.1:$pf");
putenv('TROOPER_ELEVENLABS_URL=http://127.0.0.1:18933');
putenv("FAUX_JOURNAL=$journal");
putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
foreach (['ANTHROPIC_API_KEY', 'WSM_ANTHROPIC_API_KEY', 'GITHUB_TOKEN'] as $e) putenv($e);
$faux = proc_open([PHP_BINARY, '-S', "127.0.0.1:$pf", __DIR__ . '/faux_claude.php'], [1 => ['file', "$tmp/faux.log", 'a'], 2 => ['file', "$tmp/faux.log", 'a']], $p1, null, null);
$serv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$ps", '-t', $site], [1 => ['file', "$tmp/site.log", 'a'], 2 => ['file', "$tmp/site.log", 'a']], $p2, $site, null);
usleep(600000);
register_shutdown_function(function () use ($faux, $serv, $tmp) { proc_terminate($faux); proc_terminate($serv); exec('rm -rf ' . escapeshellarg($tmp)); });
$requetes = function () use ($journal): array { return is_file($journal) ? array_map(fn($l) => json_decode($l, true), file($journal, FILE_IGNORE_NEW_LINES)) : []; };

require $lib;

echo "La base et le caractère\n";
ok('tables créées, 20 règles de départ', (int) tr_val('SELECT COUNT(*) FROM troop_regles') === 20);
ok('caractère : version 1', tr_caractere_version() === 1);
$sys = tr_systeme('troop');
ok("le prompt dit qui il est (ami infatigable, L'Atelier by)", str_contains($sys, 'ami infatigable') && str_contains($sys, "L'Atelier by") && str_contains($sys, 'cynisme réaliste'));
ok('les curseurs sont dits en mots (humour 70, accent street)', str_contains($sys, 'Humour : 70/100') && str_contains($sys, 'Accent : street'));
ok('le protocole liste les 103 humeurs (106 moins les 3 visèmes)', substr_count(TR_HUMEURS, ' ') === 102 && str_contains($sys, 'mission-ok'));

echo "Le découpage d'une réponse\n";
$d = tr_decouper("[[sceptique]][[voix:crie]] Mouais, chef. Je vérifie.\n[[ecran]]\n## Détail\n- a [[choix: Oui | Non | Plus tard]]");
ok('humeur, voix, parole, détail, choix', $d['humeur'] === 'sceptique' && $d['voix'] === 'crie' && $d['parole'] === 'Mouais, chef. Je vérifie.' && str_starts_with($d['detail'], '## Détail') && $d['choix'] === ['Oui', 'Non', 'Plus tard'], json_encode($d, JSON_UNESCAPED_UNICODE));
$fb = tr_contenu_rejouable([(object) ['type' => 'thinking', 'thinking' => 'x'], (object) ['type' => 'text', 'text' => 'a'], (object) ['type' => 'tool_use', 'id' => 't'], (object) ['type' => 'fallback'], (object) ['type' => 'thinking', 'thinking' => 'y'], (object) ['type' => 'text', 'text' => 'b']]);
ok('relais en cours de réponse : réflexion et outils retirés AVANT le bloc fallback seulement', array_column(array_map(fn($b) => (array) $b, $fb), 'type') === ['text', 'fallback', 'thinking', 'text']);

echo "La clé et le modèle\n";
ok('sans clé : rien', tr_cle_wsb() === ['', '']);
tr_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);
ok('la clé est réglée et masquée pour la page', str_starts_with(tr_reglages_publics()['anthropic.cle'], '••••') && !str_contains(json_encode(tr_reglages_publics()), 'factice'));
ok('« toujours le plus puissant » : Fable 5.2 choisi dans la liste', tr_modele() === 'claude-fable-5-2');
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
ok('Fable 5.2, effort xhigh, réflexion adaptative, fallbacks default, flux', $q['model'] === 'claude-fable-5-2' && $q['output_config']['effort'] === 'xhigh' && $q['thinking']['type'] === 'adaptive' && $q['fallbacks'] === 'default' && $q['stream'] === true);
ok('prompt système en cache, messages : PDG puis contexte « system »', ($q['system'][0]['cache_control']['type'] ?? '') === 'ephemeral' && array_column($q['messages'], 'role') === ['user', 'system'] && str_contains($q['messages'][1]['content'], 'Maintenant'));
ok('pas de temperature (refusée par l\'API 2026-10-21)', !isset($q['temperature']));

$r = tr_parler('Troop, note cette idée : un abonnement fleurs');
ok("l'idée est dans la mémoire", (int) tr_val("SELECT COUNT(*) FROM troop_memoire WHERE genre = 'idee' AND titre = 'Abonnement fleurs'") === 1);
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

echo "Le caractère s'affine à la voix\n";
tr_parler('Troop, sois plus brefs');
ok('version 2, règle « oral » réécrite', tr_caractere_version() === 2 && str_contains((string) tr_val("SELECT texte FROM troop_regles WHERE cle = 'oral'"), 'Une phrase'));
ok("l'historique garde l'ancienne", (int) tr_val("SELECT COUNT(*) FROM troop_regles_hist WHERE cle = 'oral'") === 2);
tr_parler('Salut encore');
$rq2 = $requetes(); $der = end($rq2)["body"];
$sysMsgs = array_values(array_filter($der['messages'], fn($m) => $m['role'] === 'system'));
ok('le changement arrive en message « system », le prompt système ne bouge pas', str_contains(end($sysMsgs)['content'], 'Ta table de caractère a changé') && $der['system'][0]['text'] === $rq[0]['body']['system'][0]['text']);
$hist = (int) tr_val("SELECT id FROM troop_regles_hist WHERE cle = 'oral' AND version = 1");
tr_regle_revenir($hist, 'pdg');
ok('retour en arrière : version 3, ancien texte', tr_caractere_version() === 3 && str_contains((string) tr_val("SELECT texte FROM troop_regles WHERE cle = 'oral'"), 'deux phrases'));

echo "Refus\n";
$r = tr_parler('refus total');
ok('refus : Troop est gêné et le dit', $r['humeur'] === 'gene' && $r['parole'] !== '');

echo "Les dépôts (copie locale, recherche, classes, API)\n";
tr_inserer('troop_depots', ['nom_complet' => 'acme/boutique', 'compte' => 'acme', 'nom' => 'boutique', 'branche' => 'main', 'pousse' => tr_maintenant(), 'maj' => tr_maintenant()]);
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
$cls = array_column(tr_tous('SELECT nom FROM troop_classes'), 'nom');
ok('index des classes : Panier, tva_calcul, Caisse, Bouton', !array_diff(['Panier', 'tva_calcul', 'Caisse', 'Bouton'], $cls), implode(',', $cls));
ok('API détectée : Stripe, avec le fichier', str_contains((string) tr_val("SELECT depots FROM troop_api WHERE nom = 'Stripe'"), 'acme/boutique/src/Panier.php'));
ok('nom de la clé repéré (jamais la valeur)', str_contains((string) tr_reglage('cles.noms.acme/boutique', ''), 'STRIPE_SECRET_KEY'));
[$t] = tr_outil_executer('proposer_pull_request', (object) ['depot' => 'boutique', 'titre' => 'Corriger la TVA', 'description' => 'x', 'fichiers' => [(object) ['chemin' => 'src/Panier.php', 'contenu' => 'a']]], ['question_id' => null]);
ok('pull request : seulement proposée, en attente de confirmation', str_contains($t, 'en attente') && (int) tr_val("SELECT COUNT(*) FROM troop_actions WHERE statut = 'attente'") === 1);
[$t, $e] = tr_outil_executer('appeler_api', (object) ['api' => 'Stripe', 'chemin' => '/v1/balance'], []);
ok('appeler une API sans « lecture permise » : refusé', $e && str_contains($t, "n'est pas permise"));
[$t] = tr_outil_executer('noter', (object) ['genre' => 'fait', 'titre' => 'Clé', 'contenu' => 'la clé est sk-ant-api03-abcdefghijklmnop'], []);
ok('un secret dicté ne finit pas en mémoire', !str_contains((string) tr_val("SELECT contenu FROM troop_memoire WHERE titre = 'Clé'"), 'abcdefghijklmnop'));

echo "Une mission, des sous-agents (dans ce processus)\n";
putenv('TROOPER_WORKER_SYNC=1');
$r = tr_parler('lance une mission sur les dépôts');
$m = tr_un("SELECT * FROM troop_missions WHERE parent_id IS NULL AND genre = 'mission' ORDER BY id DESC");
$enf = tr_tous('SELECT genre, statut FROM troop_missions WHERE parent_id = ?', [(int) $m['id']]);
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
$http = function (string $m, string $chemin, ?array $corps = null, bool $entete = true) use ($ps): array {
    $ch = curl_init("http://127.0.0.1:$ps/api/$chemin");
    $h = ['Content-Type: application/json']; if ($entete) $h[] = 'X-Trooper: 1';
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60]);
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
[$c, , $j] = $http('POST', 'caractere.php', ['op' => 'ecrire', 'type' => 'parametre', 'cle' => 'humour', 'texte' => '95', 'raison' => 'plus de sarcasme']);
ok('curseur Humour à 95 : nouvelle version', $c === 200 && $j['version'] === 4 && in_array('95', array_column(array_filter($j['regles'], fn($r) => $r['cle'] === 'humour'), 'texte'), true));
[$c, , $j] = $http('POST', 'memoire.php', ['op' => 'ajouter', 'genre' => 'savoir_faire', 'titre' => 'Ouvrir un franchisé', 'contenu' => '1. contrat 2. formation']);
ok('mémoire : ajout du savoir-faire, compteurs', $c === 200 && ($j['compteurs']['savoir_faire'] ?? 0) === 1 && $j['compteurs']['classes'] >= 4);
[$c, , $j] = $http('GET', 'depots.php');
ok('dépôts et API', $c === 200 && count($j['depots']) === 1 && in_array('Stripe', array_column($j['api'], 'nom'), true));
[$c, , $j] = $http('GET', 'dossier.php');
ok('dossier : savoir-faire, idées, dépôts, API, caractère', $c === 200 && count($j['memoire']['savoir_faire']) === 1 && count($j['memoire']['idee']) === 1 && $j['caractere']['version'] === 4);
$aid = (int) tr_val("SELECT id FROM troop_actions WHERE statut = 'attente'");
[$c, , $j] = $http('POST', 'questions.php', ['op' => 'refuser', 'id' => $aid]);
ok('refuser la pull request', $c === 200 && tr_val('SELECT statut FROM troop_actions WHERE id = ?', [$aid]) === 'refuse');

echo "La voix ElevenLabs\n";
$pe = 18933;
putenv("FAUX_EL_JOURNAL=$tmp/el.jsonl");
$fel = proc_open([PHP_BINARY, '-S', "127.0.0.1:$pe", __DIR__ . '/faux_elevenlabs.php'], [1 => ['file', "$tmp/el.log", 'a'], 2 => ['file', "$tmp/el.log", 'a']], $p4);
usleep(500000);
[$c, , $j] = $http('GET', 'voix.php');
ok('sans clé ElevenLabs : la page le sait (repli sur le navigateur)', $c === 200 && $j['cle'] === false);
[$c] = $http('POST', 'reglages.php', ['cle' => 'voix.elevenlabs_cle', 'val' => 'el-test-cle-factice-123456']);
[$c, , $j] = $http('GET', 'voix.php?op=voix');
ok('les voix du compte ElevenLabs', $c === 200 && ($j['voix'][0]['id'] ?? '') === 'VoixTroop0001' && str_contains($j['voix'][0]['details'], 'male'), json_encode($j));
[$c] = $http('POST', 'reglages.php', ['cle' => 'voix.elevenlabs_voix', 'val' => 'VoixTroop0001']);
[$c, , $j] = $http('GET', 'etat.php');
ok('etat : voix ElevenLabs réglée, clé jamais renvoyée', $j['voix_el']['cle'] && $j['voix_el']['voix'] === 'VoixTroop0001' && !str_contains(json_encode($j), 'el-test-cle'));
[$c, , $j] = $http('POST', 'voix.php', ['texte' => 'Wesh frérot, chuis là.', 'mode' => 'crie']);
$l = json_decode((string) (@file("$tmp/el.jsonl")[0] ?? ''), true);
ok('dire : audio + minutage de chaque caractère', $c === 200 && strlen(base64_decode($j['audio'] ?? '')) > 1000 && count($j['alignement']['characters'] ?? []) === mb_strlen('Wesh frérot, chuis là.'), substr(json_encode($j), 0, 200));
ok('le volume « crie » donne une voix plus expressive (style 0,65)', ($l['corps']['voice_settings']['style'] ?? 0) == 0.65 && $l['voix'] === 'VoixTroop0001' && $l['format'] === 'mp3_44100_128', json_encode($l));
proc_terminate($fel);
echo "Une mission en vrais processus\n";
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'lance une mission en vrai']);
$mid = (int) tr_val("SELECT id FROM troop_missions WHERE parent_id IS NULL AND genre = 'mission' ORDER BY id DESC");
$fin = time() + 40; $st = '';
while (time() < $fin) { $http('GET', 'questions.php'); $st = (string) tr_val('SELECT statut FROM troop_missions WHERE id = ?', [$mid]); if ($st === 'fini') break; usleep(500000); }
ok('les sous-agents ont tourné dans leurs processus et la mission est finie', $st === 'fini', "statut $st ; journal : " . @file_get_contents("$tmp/donnees/journaux/worker.log"));
[$c, , $j] = $http('GET', 'questions.php');
ok('questions.php : la liste et les missions', $c === 200 && count($j['questions']) >= 8 && $j['missions'][0]['enfants']);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
