<?php
// ============================================================================
//  Trooper — le client courant et la garde des requêtes (lot 2 du socle, tâche 2) : tr_client, tr_client_fixer, la
//  garde de tr_q (strict : refus ; journal : garde.log), tr_inserer et tr_maj qui portent le client, les réglages de la
//  plateforme (client 0), la création d'un client et sa graine, le client d'une requête web (la session, sinon le seul
//  client actif, sinon 401), d'un sous-agent (celui de sa mission) et d'une tâche de fond (chaque client à part), les
//  scripts de l'exploitant (bin/plateforme.php, bin/connexion.php --client=) ; puis (tâche 3) une question, une action,
//  une mission, une entrée de mémoire, une API ou une version du caractère d'un autre client, visée par son numéro, répond
//  comme une ligne absente (404 ou sans effet). SQLite temporaire, port 18952.
//  La garde est stricte ici (elle refuse) ; le site de test et les scripts qui passent par les requêtes d'avant le
//  client (tâches 3 et 4) tournent en journal, comme le reste de la suite jusqu'à la tâche 4.
//      php tests/garde_client.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = tr_test_config('garde_client', false);   // sans client : ce test crée les siens
$ps = 18952;
tr_test_serveur(dirname(__DIR__) . '/public', $ps, $tmp);   // le site, en journal (l'environnement de tr_test_config)
require dirname(__DIR__) . '/src/tout.php';

$refus = function (callable $f, string $classe, string $mot = ''): bool {
    try { $f(); return false; } catch (Throwable $e) { return $e instanceof $classe && ($mot === '' || str_contains($e->getMessage(), $mot)); }
};
/** Un script de bin/ : [code de sortie, sortie standard, erreurs]. $garde : le mode de la garde de ce processus. */
$cli = function (string $script, array $args, string $entree = '', string $garde = 'strict'): array {
    putenv("TROOPER_GARDE_CLIENT=$garde");
    $p = proc_open(array_merge([PHP_BINARY, dirname(__DIR__) . "/bin/$script"], $args), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tu);
    fwrite($tu[0], $entree); fclose($tu[0]);
    $o = stream_get_contents($tu[1]); $e = stream_get_contents($tu[2]); fclose($tu[1]); fclose($tu[2]);
    putenv('TROOPER_GARDE_CLIENT=strict');
    return [proc_close($p), $o, $e];
};
/** Une page de l'API : [code HTTP, JSON]. $cookie : « troop_s=<id>.<secret> » ou ''. */
$http = function (string $methode, string $chemin, ?array $corps = null, string $cookie = '') use ($ps): array {
    $ch = curl_init("http://127.0.0.1:$ps/api/$chemin");
    $h = ['Content-Type: application/json', 'X-Trooper: 1'];
    if ($cookie !== '') $h[] = "Cookie: $cookie";
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 30]);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps));
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true)];
};
$statut = fn(int $client, string $s) => tr_q_brut('UPDATE ai_tro_clients SET statut = ? WHERE id = ?', [$s, $client]);

echo "La création d'un client\n";
$v1 = count(TR_CARACTERE_V1);
$regles = fn(int $c): int => (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_regles WHERE client_id = ?', [$c]);
$c1 = tr_client_creer('Client 1', 'client-1');
ok('le client 1 est créé, actif, avec son caractère de départ', $c1 === 1 && $regles(1) === $v1
    && tr_val_brut("SELECT statut FROM ai_tro_clients WHERE id = 1") === 'actif'
    && tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = 1 AND cle = 'caractere.version'") === '1');
$c2 = tr_client_creer('Client 2', 'client-2');
ok('le client 2 a sa propre graine (le client 1 déjà semé ne l\'empêche pas), celle du 1 reste intacte', $c2 === 2 && $regles(2) === $v1 && $regles(1) === $v1
    && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_regles_hist WHERE client_id = 2') === $v1 && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_regles') === 2 * $v1);
tr_caractere_graine(tr_pdo(), 2);
ok('la graine rejouée pour un client déjà semé : rien ne bouge', $regles(2) === $v1 && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_regles') === 2 * $v1);
ok('un slug déjà pris, ou illisible, ou un nom vide : refusé, aucun client de plus', $refus(fn() => tr_client_creer('Autre', 'client-2'), InvalidArgumentException::class, 'déjà')
    && $refus(fn() => tr_client_creer('Autre', 'Pas Un Slug'), InvalidArgumentException::class) && $refus(fn() => tr_client_creer(' ', 'client-9'), InvalidArgumentException::class)
    && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients') === 2);
$neuve = new PDO("sqlite:$tmp/neuve.sqlite", '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
tr_schema_a_jour($neuve);
ok('une base neuve : aucune règle, aucun client (la graine vient avec le client)', (int) $neuve->query('SELECT COUNT(*) FROM ai_tro_regles')->fetchColumn() === 0
    && (int) $neuve->query('SELECT COUNT(*) FROM ai_tro_clients')->fetchColumn() === 0);
$neuve = null;

echo "Le client courant et la garde (strict)\n";
// Le test du brief de la tâche 2, tel quel.
putenv('TROOPER_GARDE_CLIENT=strict');
$leve = function (callable $f) { try { $f(); return false; } catch (LogicException $e) { return true; } };
ok('sans client : refus', $leve(fn() => tr_client()));
tr_client_fixer(1);
ok('requête sans client refusée', $leve(fn() => tr_tous('SELECT * FROM ai_tro_memoire')));
ok('requête avec client admise', is_array(tr_tous('SELECT * FROM ai_tro_memoire WHERE client_id = ?', [tr_client()])));
ok('table de la plateforme admise', is_array(tr_tous('SELECT * FROM ai_tro_clients')));
$id = tr_inserer('ai_tro_memoire', ['genre' => 'idee', 'titre' => 'x', 'cree' => tr_maintenant()]);
ok('tr_inserer pose le client', tr_val_brut('SELECT client_id FROM ai_tro_memoire WHERE id = ?', [$id]) == 1);
tr_client_fixer(2); tr_maj('ai_tro_memoire', $id, ['titre' => 'pris']);
ok('tr_maj ne touche pas un autre client', tr_val_brut('SELECT titre FROM ai_tro_memoire WHERE id = ?', [$id]) === 'x');
tr_plateforme_reglage_ecrire('anthropic.cle', 'sk-ant-test-0000', true);
ok('clé de la plateforme hors des clients', tr_reglage('anthropic.cle') === null && tr_plateforme_reglage('anthropic.cle') === 'sk-ant-test-0000');
tr_q_brut("UPDATE ai_tro_clients SET statut = 'suspendu' WHERE id = 2");
ok('client suspendu refusé', (function () { try { tr_client_fixer(2); return false; } catch (RuntimeException $e) { return true; } })());
// La suite.
ok('le message de la garde cite la requête', $refus(fn() => tr_val('SELECT COUNT(*) FROM ai_tro_questions'), LogicException::class, 'requête sans client : SELECT COUNT(*) FROM ai_tro_questions'));
ok('un client absent (ou 0, la plateforme) : refusé', $refus(fn() => tr_client_fixer(99), RuntimeException::class, 'client absent ou suspendu')
    && $refus(fn() => tr_client_fixer(0), RuntimeException::class));
ok('tr_client_ligne : la ligne du client courant (le 2, fixé avant sa suspension)', tr_client_ligne()['slug'] === 'client-2' && tr_client() === 2);
ok('tr_clients_actifs : les actifs seulement', tr_clients_actifs() === [1]);
tr_client_fixer(1);
tr_maj('ai_tro_memoire', $id, ['titre' => 'repris']);
ok('tr_maj chez son client', tr_val_brut('SELECT titre FROM ai_tro_memoire WHERE id = ?', [$id]) === 'repris');
ok('tr_inserer refuse la ligne d\'un autre client', $refus(fn() => tr_inserer('ai_tro_memoire', ['client_id' => 2, 'genre' => 'idee', 'titre' => 'y']), LogicException::class)
    && (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_memoire WHERE titre = 'y'") === 0);
ok('tr_inserer admet le client courant écrit en toutes lettres', tr_val_brut('SELECT client_id FROM ai_tro_memoire WHERE id = ?',
    [tr_inserer('ai_tro_memoire', ['client_id' => 1, 'genre' => 'idee', 'titre' => 'z'])]) == 1);
ok('tr_maj refuse de passer une ligne à un autre client', $refus(fn() => tr_maj('ai_tro_memoire', $id, ['client_id' => 2]), LogicException::class)
    && tr_val_brut('SELECT client_id FROM ai_tro_memoire WHERE id = ?', [$id]) == 1);
tr_maj('ai_tro_clients', 2, ['nom' => 'Client deux']);
ok('tr_maj sur une table de la plateforme : sans client', tr_val_brut('SELECT nom FROM ai_tro_clients WHERE id = 2') === 'Client deux');
putenv('TROOPER_GARDE_CLIENT=journal');
$lev = false; try { $l = tr_tous('SELECT * FROM ai_tro_memoire'); } catch (Throwable $e) { $lev = true; }
putenv('TROOPER_GARDE_CLIENT=strict');
$journal = (string) @file_get_contents(tr_donnees() . '/garde.log');
ok('en journal : la requête passe, et garde.log dit d\'où elle vient', !$lev && count($l) === 2 && str_contains($journal, 'tests/garde_client.php:')
    && str_contains($journal, 'SELECT * FROM ai_tro_memoire'), $journal);

echo "Les réglages du client et de la plateforme\n";
tr_reglage_ecrire('langue', 'fr-BE');
ok('tr_reglage_ecrire refuse une clé de la plateforme (un client ne la pose pas)', $refus(fn() => tr_reglage_ecrire('anthropic.cle', 'sk-ant-client-1111', true), InvalidArgumentException::class, 'bin/plateforme.php ecrire anthropic.cle')
    && tr_plateforme_reglage('anthropic.cle') === 'sk-ant-test-0000');
$brut = tr_un_brut("SELECT val, secret FROM ai_tro_reglages WHERE client_id = 0 AND cle = 'anthropic.cle'");
ok('la clé de la plateforme : au client 0, chiffrée', (int) $brut['secret'] === 1 && str_starts_with((string) $brut['val'], 'tr1:') && !str_contains((string) $brut['val'], 'test-0000'));
ok('une clé qui n\'est pas de la plateforme ne s\'y écrit pas', $refus(fn() => tr_plateforme_reglage_ecrire('langue', 'xx'), InvalidArgumentException::class)
    && tr_plateforme_reglage('langue') === 'fr-FR');
tr_plateforme_reglage_ecrire('voix.elevenlabs_cle', 'el-plateforme-cle-1234');
ok('une clé secrète de la plateforme est chiffrée même sans le dire', str_starts_with((string) tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = 0 AND cle = 'voix.elevenlabs_cle'"), 'tr1:')
    && tr_cle_elevenlabs()[0] === 'el-plateforme-cle-1234');
ok('les lecteurs des clés de la plateforme la lisent au client 0', tr_cle_anthropic()[0] === 'sk-ant-test-0000' && !isset(tr_reglages_publics()['anthropic.cle']));
ok('un solde illisible est refusé ; « 250,00 » devient 250.00, daté', $refus(fn() => tr_plateforme_cle_saisir('anthropic.solde', '12abc'), InvalidArgumentException::class)
    && (tr_plateforme_cle_saisir('anthropic.solde', '250,00') ?? true) && tr_plateforme_reglage('anthropic.solde') === '250.00' && tr_plateforme_reglage('anthropic.solde_le') !== null);
ok('une clé admin doit en être une', $refus(fn() => tr_plateforme_cle_saisir('anthropic.cle_admin', 'sk-ant-api03-pas-admin'), InvalidArgumentException::class)
    && tr_plateforme_reglage('anthropic.cle_admin') === null);

echo "Le client d'une requête web\n";
$_COOKIE = [];
tr_client_de_la_requete();
ok('sans session, un seul client actif (le 2 est suspendu) : celui-là', tr_client() === 1);
$statut(2, 'actif');
$secret = bin2hex(random_bytes(24));
$p2 = tr_inserer_brut('ai_tro_personnes', ['client_id' => 2, 'nom' => 'Dirigeant du 2', 'telephone' => '+32470000202', 'profil' => 'pdg', 'realm' => 'admin',
    'magasins' => '[]', 'fonctions_plus' => '[]', 'fonctions_moins' => '[]', 'actif' => 1, 'cree' => tr_maintenant()]);
$s2 = tr_inserer_brut('ai_tro_sessions', ['client_id' => 2, 'personne_id' => $p2, 'empreinte' => hash('sha256', $secret), 'realm' => 'admin', 'jeton' => '',
    'renouvellement' => '', 'jeton_expire' => 0, 'expire' => date('Y-m-d H:i:s', time() + 3600), 'cree' => tr_maintenant(), 'vu' => tr_maintenant()]);
$cookie2 = "troop_s=$s2.$secret";
$_COOKIE['troop_s'] = "$s2.$secret";
tr_client_de_la_requete();
ok('une session : le client de sa personne (deux clients actifs)', tr_client() === 2);
tr_reglage_ecrire('langue', 'nl-BE');
$_COOKIE = [];
[$c, $j] = $http('GET', 'etat.php');
ok('sans session, deux clients actifs : 401 « connexion exigée » (la page montre la connexion)', $c === 401 && ($j['erreur'] ?? '') === 'connexion exigée' && ($j['connexion'] ?? false) === true, json_encode($j));
[$c, $j] = $http('GET', 'etat.php', null, "troop_s=$s2." . str_repeat('0', 48));
ok('une session au mauvais secret ne vaut rien : 401', $c === 401 && ($j['connexion'] ?? false) === true, json_encode($j));
[$c, $j] = $http('GET', 'reglages.php', null, $cookie2);
ok('avec la session du client 2 : ses réglages, pas ceux du 1', $c === 200 && ($j['reglages']['langue'] ?? '') === 'nl-BE', json_encode($j));
[$c, $j] = $http('POST', 'reglages.php', ['cle' => 'anthropic.cle', 'val' => 'sk-ant-pose-par-un-client-9999'], $cookie2);
ok('la roue d\'un client refuse une clé de la plateforme, et dit où la poser', $c === 403 && str_contains((string) ($j['erreur'] ?? ''), 'clé de la plateforme')
    && str_contains((string) ($j['erreur'] ?? ''), 'php bin/plateforme.php ecrire anthropic.cle') && tr_plateforme_reglage('anthropic.cle') === 'sk-ant-test-0000'
    && !(int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_reglages WHERE client_id <> 0 AND cle = 'anthropic.cle'"), json_encode($j));
[$c, $j] = $http('POST', 'reglages.php', ['cle' => 'voix.elevenlabs_cle', 'val' => 'el-pose-par-un-client-9999'], $cookie2);
ok('… de même pour ElevenLabs', $c === 403 && tr_plateforme_reglage('voix.elevenlabs_cle') === 'el-plateforme-cle-1234', json_encode($j));
$statut(2, 'suspendu');
[$c, $j] = $http('GET', 'etat.php', null, $cookie2);
ok('la session d\'un client suspendu : refusée, jamais le seul client actif à sa place', $c === 403 && !isset($j['reglages']), json_encode($j));
[$c, $j] = $http('GET', 'reglages.php');
ok('sans session, le seul client actif (le 1) : ses réglages', $c === 200 && ($j['reglages']['langue'] ?? '') === 'fr-BE', json_encode($j));

echo "Les sous-agents et les tâches de fond\n";
$mission = fn(int $client): int => tr_inserer_brut('ai_tro_missions', ['client_id' => $client, 'genre' => 'sousagent', 'titre' => 'mission du client ' . $client,
    'consigne' => 'rien', 'statut' => 'lance', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$m0 = $mission(0); $m2 = $mission(2); $m9 = $mission(99);
foreach ([$m0, $m2, $m9] as $m) $cli('worker.php', [(string) $m]);
$etat = fn(int $m): array => tr_un_brut('SELECT statut, erreur FROM ai_tro_missions WHERE id = ?', [$m]);
ok('une mission sans client (0), d\'un client suspendu ou absent : en erreur, « client absent ou suspendu »',
    array_map($etat, [$m0, $m2, $m9]) === array_fill(0, 3, ['statut' => 'erreur', 'erreur' => 'client absent ou suspendu']), json_encode(array_map($etat, [$m0, $m2, $m9])));
[$c, $o, $e] = $cli('worker.php', ['mots']);
[$c2, $o2, $e2] = $cli('worker.php', ['diag']);
ok('mots, diag : refusés sans client (« aucun client »)', $c !== 0 && $c2 !== 0 && str_contains($e, 'aucun client') && str_contains($e2, 'aucun client') && $o === '' && $o2 === '', "$c $o $e");
[$c, $o, $e] = $cli('worker.php', ['rapports', '2'], '', 'journal');
ok('rapports pour un client suspendu : refusé', $c !== 0 && str_contains($e, 'client absent ou suspendu') && !str_contains($o, 'rapports :'), "$c $o $e");
$statut(2, 'actif');
[$c, $o, $e] = $cli('worker.php', ['rapports'], '', 'journal');
ok('rapports sans client : chaque client actif, à part', $c === 0 && str_contains($o, 'client 1 : rapports') && str_contains($o, 'client 2 : rapports'), "$c $o $e");
[$c, $o, $e] = $cli('worker.php', ['rapports', '1'], '', 'journal');
ok('rapports pour un client donné : lui seul', $c === 0 && str_starts_with($o, 'rapports') && !str_contains($o, 'client 2'), "$c $o $e");
$c3 = tr_client_creer('Client 3', 'client-3');
tr_client_fixer(1);
[$faits, $pannes] = tr_chez_chaque_client(fn() => tr_client() === 2 ? throw new RuntimeException('cockpit injoignable') : 'fait chez ' . tr_client_ligne()['slug']);
ok('chez chaque client : la panne du 2 est dite, le 3 passe quand même', $faits === ['client 1 : fait chez client-1', 'client 3 : fait chez client-3']
    && $pannes === ['client 2 : échec : cockpit injoignable'] && tr_client() === 1, json_encode([$faits, $pannes]));

echo "Les scripts de l'exploitant\n";
[$c, $o, $e] = $cli('plateforme.php', ['client-creer', 'Client 4', 'client-4']);
ok('plateforme.php client-creer : le client et sa graine', $c === 0 && str_contains($o, 'n° 4') && $regles(4) === $v1, "$c $o $e");
[$c, $o, $e] = $cli('plateforme.php', ['client-creer', 'Autre', 'client-4']);
ok('… un slug déjà pris : refusé', $c === 1 && str_contains($e, 'déjà') && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients') === 4, "$c $o $e");
[$c, $o, $e] = $cli('plateforme.php', ['clients']);
ok('plateforme.php clients : numéro, slug, nom, statut', $c === 0 && str_contains($o, 'client-1') && str_contains($o, 'client-4') && str_contains($o, 'actif'), "$c $o $e");
[$c, $o, $e] = $cli('plateforme.php', ['ecrire', 'anthropic.cle_admin'], "sk-ant-admin01-plateforme-cli-4242\n");
ok('plateforme.php ecrire : la valeur lue sur l\'entrée standard, chiffrée, jamais répétée', $c === 0 && tr_plateforme_reglage('anthropic.cle_admin') === 'sk-ant-admin01-plateforme-cli-4242'
    && str_starts_with((string) tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = 0 AND cle = 'anthropic.cle_admin'"), 'tr1:') && !str_contains($o . $e, 'plateforme-cli-4242'), "$c $o $e");
[$c, $o, $e] = $cli('plateforme.php', ['ecrire', 'anthropic.solde'], "12abc\n");
ok('plateforme.php ecrire : une valeur refusée ne s\'écrit pas', $c === 1 && tr_plateforme_reglage('anthropic.solde') === '250.00', "$c $o $e");
[$c, $o, $e] = $cli('plateforme.php', ['ecrire', 'langue'], "fr-FR\n");
[$c2, $o2, $e2] = $cli('plateforme.php', ['ecrire', 'anthropic.cle', 'sk-ant-en-argument-0000'], "\n");
ok('plateforme.php ecrire : seulement une clé de la plateforme, et jamais la valeur en argument', $c === 2 && $c2 === 2 && tr_plateforme_reglage('anthropic.cle') === 'sk-ant-test-0000'
    && !str_contains($o2 . $e2, 'en-argument'), "$c $e / $c2 $e2");
[$c, $o, $e] = $cli('plateforme.php', ['liste']);
ok('plateforme.php liste : réglée ou absente, jamais la valeur', $c === 0 && preg_match('/anthropic\.cle : réglée/u', $o) && preg_match('/anthropic\.espace : absente/u', $o)
    && !str_contains($o, 'sk-ant') && !str_contains($o, 'el-plateforme') && !str_contains($o, '250'), "$c $o $e");
[$c, $o, $e] = $cli('connexion.php', ['liste'], '', 'journal');
ok('connexion.php sans --client, plusieurs clients actifs : refusé clairement', $c === 1 && str_contains($e, 'plusieurs clients') && str_contains($e, '--client='), "$c $o $e");
[$c, $o, $e] = $cli('connexion.php', ['--client=client-2', 'liste'], '', 'journal');
[$c2, $o2, $e2] = $cli('connexion.php', ['liste', '--client=inconnu'], '', 'journal');
ok('connexion.php --client=<slug> : ce client ; un slug inconnu : refusé', $c === 0 && str_contains($o, 'aucune connexion') && $c2 === 1 && str_contains($e2, 'client inconnu'), "$c $o $e / $c2 $e2");

echo "Une ligne d'un autre client répond comme une ligne absente (tâche 3)\n";
// Les lignes du client 1, puis le PDG du client 2 (sa session, $cookie2) qui les vise par leur numéro : 404 ou sans effet,
// la même réponse qu'une ligne qui n'existe pas, jamais un 403 qui dirait qu'elle existe ailleurs.
$statut(2, 'actif');
tr_client_fixer(1);
$q1 = tr_inserer('ai_tro_questions', ['texte' => 'question du client 1', 'parole' => 'réponse du client 1', 'statut' => 'repondu', 'personne_id' => 0, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$mem1 = tr_inserer('ai_tro_memoire', ['genre' => 'idee', 'titre' => 'Idée du client 1', 'contenu' => 'à garder chez le 1', 'source' => 'manuel', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$act1 = tr_inserer('ai_tro_actions', ['question_id' => $q1, 'genre' => 'pull_request', 'titre' => 'PR du client 1', 'statut' => 'attente', 'params' => '{}', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$mis1 = tr_mission_parent('groupe', 'Mission du client 1', '', null);
$api1 = tr_inserer('ai_tro_api', ['nom' => 'API du client 1', 'source' => 'troop', 'maj' => tr_maintenant()]);
$hist1 = (int) tr_val('SELECT MIN(id) FROM ai_tro_regles_hist WHERE client_id = ?', [tr_client()]);
$version = fn(int $c): string => (string) tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'caractere.version'", [$c]);
$v1Avant = $version(1); $v2Avant = $version(2);
tr_client_fixer(2);
$q2 = tr_inserer('ai_tro_questions', ['texte' => 'question du client 2', 'statut' => 'repondu', 'personne_id' => 0, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
[$c, $j] = $http('GET', "questions.php?id=$q2", null, $cookie2);
ok('questions.php?id= : sa propre question, 200', $c === 200 && (int) ($j['question']['id'] ?? 0) === $q2, json_encode($j));
[$c, $j] = $http('GET', "questions.php?id=$q1", null, $cookie2);
[$cx, $jx] = $http('GET', 'questions.php?id=999999', null, $cookie2);
ok('questions.php?id= d\'une question du client 1 : 404, la réponse d\'une question absente', $c === 404 && $cx === 404 && $j === $jx, json_encode([$j, $jx]));
[$c, $j] = $http('GET', 'questions.php', null, $cookie2);
$ids = array_map(fn($q) => (int) ($q['id'] ?? 0), (array) ($j['questions'] ?? []));
ok('la liste des questions et des missions : celles du client 2 seulement', $c === 200 && in_array($q2, $ids, true) && !in_array($q1, $ids, true)
    && !in_array($mis1, array_map('intval', array_column((array) ($j['missions'] ?? []), 'id')), true), json_encode($j));
[$c, $j] = $http('POST', 'questions.php', ['op' => 'confirmer', 'id' => $act1], $cookie2);
ok('confirmer l\'action du client 1 : 404 « introuvable », elle attend toujours', $c === 404 && str_contains((string) ($j['erreur'] ?? ''), 'introuvable')
    && tr_val_brut('SELECT statut FROM ai_tro_actions WHERE id = ?', [$act1]) === 'attente', json_encode($j));
$http('POST', 'questions.php', ['op' => 'refuser', 'id' => $act1], $cookie2);
$http('POST', 'questions.php', ['op' => 'arreter', 'id' => $mis1], $cookie2);
ok('refuser son action, arrêter sa mission : sans effet chez le client 1', tr_val_brut('SELECT statut FROM ai_tro_actions WHERE id = ?', [$act1]) === 'attente'
    && tr_val_brut('SELECT statut FROM ai_tro_missions WHERE id = ?', [$mis1]) === 'en_cours');
[$c, $j] = $http('GET', 'memoire.php', null, $cookie2);
ok('la mémoire du client 2 ne montre pas celle du 1 (liste et compteurs)', $c === 200 && !in_array('Idée du client 1', array_column((array) ($j['items'] ?? []), 'titre'), true)
    && !isset($j['compteurs']['idee']) && ($j['compteurs']['api'] ?? null) === 0, json_encode($j));
$http('POST', 'memoire.php', ['op' => 'modifier', 'id' => $mem1, 'titre' => 'réécrite par le client 2'], $cookie2);
$http('POST', 'memoire.php', ['op' => 'archiver', 'id' => $mem1], $cookie2);
ok('… ni modifiable ni archivable par le client 2', tr_un_brut('SELECT titre, archive FROM ai_tro_memoire WHERE id = ?', [$mem1]) == ['titre' => 'Idée du client 1', 'archive' => 0]);
[$c, $j] = $http('POST', 'reglages.php', ['cle' => "api.$api1.cle", 'val' => 'cle-posee-par-le-client-2'], $cookie2);
ok('la clé d\'une API du client 1 : 404 « API inconnue », rien n\'est écrit', $c === 404 && ($j['erreur'] ?? '') === 'API inconnue'
    && !(int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_reglages WHERE cle = ?', ["api.$api1.cle"]), json_encode($j));
[$c, $j] = $http('POST', 'caractere.php', ['op' => 'revenir', 'id' => $hist1], $cookie2);
[$cx, $jx] = $http('POST', 'caractere.php', ['op' => 'revenir', 'id' => 999999], $cookie2);
ok('revenir à une version du caractère du client 1 : « version introuvable », comme une version absente ; aucun caractère ne bouge',
    $c === 400 && $j === $jx && $version(1) === $v1Avant && $version(2) === $v2Avant, json_encode([$j, $jx]));
// En processus (garde stricte ici) : les lectures de la tâche 3 passent la garde et restent chez le client courant.
[$t, $err] = tr_outil_executer('modifier_memoire', (object) ['id' => $mem1, 'titre' => 'réécrite par Troop du client 2'], []);
ok('l\'outil modifier_memoire chez le client 2 : « entrée introuvable »', $err && $t === 'entrée introuvable', $t);
ok('tr_question, tr_missions_liste, le contexte : rien du client 1 chez le client 2', tr_question($q1) === null
    && !in_array($mis1, array_map('intval', array_column(tr_missions_liste(), 'id')), true)
    && !str_contains(tr_contexte(['id' => 0, 'caractere_version' => tr_caractere_version()], ''), 'Mission du client 1'));
tr_client_fixer(1);
ok('… et chez le client 1, tout est là', (string) (tr_question($q1)['parole'] ?? '') === 'réponse du client 1'
    && in_array($mis1, array_map('intval', array_column(tr_missions_liste(), 'id')), true) && (int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ? AND statut = 'attente'", [tr_client()]) === 1);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
