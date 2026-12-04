<?php
// ============================================================================
//  Trooper — le client courant et la garde des requêtes (lot 2 du socle, tâche 2) : tr_client, tr_client_fixer, la
//  garde de tr_q (strict : refus ; journal : garde.log), tr_inserer et tr_maj qui portent le client, les réglages de la
//  plateforme (client 0), la création d'un client et sa graine, le client d'une requête web (la session, sinon le seul
//  client actif, sinon 401), d'un sous-agent (celui de sa mission) et d'une tâche de fond (chaque client à part), les
//  scripts de l'exploitant (bin/plateforme.php, bin/connexion.php --client=) ; puis (tâche 3) une question, une action,
//  une mission, une entrée de mémoire, une API ou une version du caractère d'un autre client, visée par son numéro, répond
//  comme une ligne absente (404 ou sans effet) ; (tâche 4) de même pour une affiche, une personne, un savoir, un contrôle,
//  une API du back office, et une connexion ; le durcissement de la garde (table inconnue, client « actif » seulement,
//  réglages d'un autre client, panne de la base dite comme telle, transaction annulée chez chaque client, clé inconnue
//  jamais répétée, les listes de la plateforme en un seul fichier) ; (tâche 5) le dirigeant, une vraie personne à chaque
//  écriture, la page de connexion sans client, tr_api qui ne dit rien d'une panne. SQLite temporaire, ports 18952
//  (le site derrière la porte provisoire, faux_porte.php), 18953 et 18954.
//  La garde est stricte partout (ce processus, le site de test, les scripts) ; le mode journal n'est essayé qu'une fois,
//  exprès, et son garde.log effacé ensuite.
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
tr_test_serveur(__DIR__ . '/faux_porte.php', $ps, $tmp, dirname(__DIR__) . '/public');   // le site, en strict (l'environnement de tr_test_config), derrière la porte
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
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 30,
        CURLOPT_USERPWD => 'trooper:porte']);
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
// Un deuxième client quand un autre est actif (tâche 5, correctif) : le téléphone du dirigeant est exigé, et tant que le
// client 1 n'a pas de PDG au téléphone connu, aucun autre client ne s'ouvre (le 1 deviendrait injoignable).
$creer = function (string $tel = ''): string { try { tr_client_creer('Client 2', 'client-2', $tel); return ''; } catch (InvalidArgumentException $e) { return $e->getMessage(); } };
$sansTel = $creer();
$client1Seul = $creer('+32470000902');
ok('un deuxième client, le premier actif : sans téléphone de dirigeant, refusé, rien de créé', $sansTel === 'un autre client est actif : le téléphone du dirigeant est obligatoire (son numéro de connexion à l\'ERP, +32…)'
    && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients') === 1 && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_personnes') === 1, $sansTel);
ok('… avec son téléphone, mais le client 1 n\'a pas encore de PDG au téléphone connu : refusé aussi, le slug du 1 nommé',
    str_starts_with($client1Seul, 'le client « client-1 » n\'a pas encore de PDG au téléphone connu') && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients') === 1, $client1Seul);
tr_q_brut("UPDATE ai_tro_personnes SET telephone = '+32470000901' WHERE client_id = 1 AND profil = 'pdg'");   // ce que fait la mise en route du client 1
$c2 = tr_client_creer('Client 2', 'client-2', '0470 00 09 02');
ok('le client 2, avec le téléphone de son dirigeant : créé ; le numéro normalisé chez le dirigeant et dans son acces.pdg', $c2 === 2
    && tr_val_brut("SELECT telephone FROM ai_tro_personnes WHERE client_id = 2 AND profil = 'pdg'") === '+32470000902'
    && tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = 2 AND cle = 'acces.pdg'") === '+32470000902'
    && tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = 1 AND cle = 'acces.pdg'") === null);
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
@unlink(tr_donnees() . '/garde.log');   // l'essai du journal, voulu : la suite finit avec garde.log vide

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
[$c, $o, $e] = $cli('worker.php', ['rapports', '2']);
ok('rapports pour un client suspendu : refusé', $c !== 0 && str_contains($e, 'client absent ou suspendu') && !str_contains($o, 'rapports :'), "$c $o $e");
$statut(2, 'actif');
[$c, $o, $e] = $cli('worker.php', ['rapports']);
ok('rapports sans client : chaque client actif, à part', $c === 0 && str_contains($o, 'client 1 : rapports') && str_contains($o, 'client 2 : rapports'), "$c $o $e");
[$c, $o, $e] = $cli('worker.php', ['rapports', '1']);
ok('rapports pour un client donné : lui seul', $c === 0 && str_starts_with($o, 'rapports') && !str_contains($o, 'client 2'), "$c $o $e");
$c3 = tr_client_creer('Client 3', 'client-3', '+32470000903');
tr_client_fixer(1);
[$faits, $pannes] = tr_chez_chaque_client(fn() => tr_client() === 2 ? throw new RuntimeException('cockpit injoignable') : 'fait chez ' . tr_client_ligne()['slug']);
ok('chez chaque client : la panne du 2 est dite, le 3 passe quand même', $faits === ['client 1 : fait chez client-1', 'client 3 : fait chez client-3']
    && $pannes === ['client 2 : échec : cockpit injoignable'] && tr_client() === 1, json_encode([$faits, $pannes]));

echo "Les scripts de l'exploitant\n";
[$c0, $o0, $e0] = $cli('plateforme.php', ['client-creer', 'Client 4', 'client-4']);
ok('plateforme.php client-creer sans téléphone, d\'autres clients actifs : refusé, sortie 1, dit pourquoi, aucun client de plus', $c0 === 1
    && str_contains($e0, 'le téléphone du dirigeant est obligatoire') && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients') === 3, "$c0 $o0 $e0");
[$c, $o, $e] = $cli('plateforme.php', ['client-creer', 'Client 4', 'client-4', '+32470000904']);
ok('plateforme.php client-creer <nom> <slug> <telephone> : le client, son dirigeant à ce numéro (et acces.pdg), sa graine', $c === 0 && str_contains($o, 'n° 4') && $regles(4) === $v1
    && tr_val_brut("SELECT telephone FROM ai_tro_personnes WHERE client_id = 4 AND profil = 'pdg'") === '+32470000904'
    && tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = 4 AND cle = 'acces.pdg'") === '+32470000904', "$c $o $e");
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
[$c, $o, $e] = $cli('connexion.php', ['liste']);
ok('connexion.php sans --client, plusieurs clients actifs : refusé clairement', $c === 1 && str_contains($e, 'plusieurs clients') && str_contains($e, '--client='), "$c $o $e");
[$c, $o, $e] = $cli('connexion.php', ['--client=client-2', 'liste']);
[$c2, $o2, $e2] = $cli('connexion.php', ['liste', '--client=inconnu']);
ok('connexion.php --client=<slug> : ce client ; un slug inconnu : refusé', $c === 0 && str_contains($o, 'aucune connexion') && $c2 === 1 && str_contains($e2, 'client inconnu'), "$c $o $e / $c2 $e2");

echo "Une ligne d'un autre client répond comme une ligne absente (tâche 3)\n";
// Les lignes du client 1, puis le PDG du client 2 (sa session, $cookie2) qui les vise par leur numéro : 404 ou sans effet,
// la même réponse qu'une ligne qui n'existe pas, jamais un 403 qui dirait qu'elle existe ailleurs.
$statut(2, 'actif');
tr_client_fixer(1);
$q1 = tr_inserer('ai_tro_questions', ['texte' => 'question du client 1', 'parole' => 'réponse du client 1', 'statut' => 'repondu', 'personne_id' => (int) tr_dirigeant()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$mem1 = tr_inserer('ai_tro_memoire', ['genre' => 'idee', 'titre' => 'Idée du client 1', 'contenu' => 'à garder chez le 1', 'source' => 'manuel', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$act1 = tr_inserer('ai_tro_actions', ['question_id' => $q1, 'genre' => 'pull_request', 'titre' => 'PR du client 1', 'statut' => 'attente', 'params' => '{}', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$mis1 = tr_mission_parent('groupe', 'Mission du client 1', '', null);
$api1 = tr_inserer('ai_tro_api', ['nom' => 'API du client 1', 'source' => 'troop', 'maj' => tr_maintenant()]);
$hist1 = (int) tr_val('SELECT MIN(id) FROM ai_tro_regles_hist WHERE client_id = ?', [tr_client()]);
$version = fn(int $c): string => (string) tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'caractere.version'", [$c]);
$v1Avant = $version(1); $v2Avant = $version(2);
tr_client_fixer(2);
$q2 = tr_inserer('ai_tro_questions', ['texte' => 'question du client 2', 'statut' => 'repondu', 'personne_id' => (int) tr_dirigeant()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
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

echo "Une ligne d'un autre client répond comme une ligne absente (tâche 4 : affiche, back office, dépôts, connexions, session)\n";
// Le client 1 : une personne (franchisé), son PDG et sa session ($cookie1), une leçon proposée, un contrôle, une affiche
// avec son fichier, un dépôt, une question d'activité. Le PDG du client 2 ($cookie2) les vise par leur numéro.
tr_client_fixer(1);
$pers1 = tr_personne_ecrire(['nom' => 'Franchisé du 1', 'telephone' => '+32470000101', 'profil' => 'franchise', 'actif' => 1]);
$pdg1 = tr_inserer('ai_tro_personnes', ['nom' => 'Dirigeant du 1', 'telephone' => '+32470000102', 'profil' => 'pdg', 'realm' => 'admin',
    'magasins' => '[]', 'fonctions_plus' => '[]', 'fonctions_moins' => '[]', 'actif' => 1, 'cree' => tr_maintenant()]);
$secret1 = bin2hex(random_bytes(24));
$s1 = tr_inserer('ai_tro_sessions', ['personne_id' => $pdg1, 'empreinte' => hash('sha256', $secret1), 'realm' => 'admin', 'jeton' => '',
    'renouvellement' => '', 'jeton_expire' => 0, 'expire' => date('Y-m-d H:i:s', time() + 3600), 'cree' => tr_maintenant(), 'vu' => tr_maintenant()]);
$cookie1 = "troop_s=$s1.$secret1";
$sav1 = tr_savoir_ajouter('recruteur', 'lecon', '', 'Leçon du client 1.', 'test', 'pdg');
$ctlChamps = ['poste' => 'recruteur', 'source' => 'cockpit', 'chemin' => '/ventes/semaines?shop={shop}&vue=semaine&n=2', 'operateur' => '>', 'valeur' => '1',
    'si_oui_action' => 'rien', 'si_non_action' => 'rien'];
$ctl1 = tr_controle_ecrire(['question' => 'Contrôle du client 1 ?'] + $ctlChamps);
$fichierAff = 'affiches/20261204-120000-abcdef01';
@mkdir(tr_donnees('affiches'), 0770, true);
file_put_contents(tr_donnees() . "/$fichierAff.pdf", '%PDF-1.4 affiche du client 1');
$aff1 = tr_inserer('ai_tro_actions', ['genre' => 'affiche', 'titre' => 'Affiche du client 1', 'statut' => 'fait', 'params' => json_encode(['fichier' => $fichierAff, 'titre' => 'Affiche du client 1']),
    'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$dep1 = tr_inserer('ai_tro_depots', ['nom_complet' => 'client-un/depot-du-1', 'compte' => 'client-un', 'nom' => 'depot-du-1', 'actif' => 1, 'maj' => tr_maintenant()]);
tr_inserer('ai_tro_questions', ['texte' => 'Activité du franchisé du client 1', 'statut' => 'repondu', 'personne_id' => $pers1, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
tr_client_fixer(2);
// une question du client 2 au numéro de personne du franchisé du client 1 : la jointure ne doit pas les marier
tr_inserer('ai_tro_questions', ['texte' => 'Question du client 2, personne au numéro du client 1', 'statut' => 'repondu', 'personne_id' => $pers1, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);

[$c, $j] = $http('GET', "affiche.php?id=$aff1", null, $cookie1);
ok('affiche.php?id= : le PDG du client 1 ouvre son affiche (200)', $c === 200, "HTTP $c");
[$c, $j] = $http('GET', "affiche.php?id=$aff1", null, $cookie2);
[$cx, $jx] = $http('GET', 'affiche.php?id=999999', null, $cookie2);
ok('affiche.php?id= d\'une affiche du client 1, par le client 2 : 404 « affiche introuvable », comme une affiche absente', $c === 404 && $cx === 404 && $j === $jx
    && ($j['erreur'] ?? '') === 'affiche introuvable', json_encode([$c, $j, $cx, $jx]));

$admin = fn(array $corps) => $http('POST', 'admin.php', $corps, $cookie2);
[$c, $j] = $admin(['op' => 'personne', 'id' => $pers1, 'nom' => 'Repris par le client 2', 'telephone' => '+32470000101', 'profil' => 'franchise', 'actif' => 1]);
[$cx, $jx] = $admin(['op' => 'personne', 'id' => 999999, 'nom' => 'Repris par le client 2', 'telephone' => '+32470000101', 'profil' => 'franchise', 'actif' => 1]);
ok('back office : la personne du client 1 est « personne inconnue » pour le client 2, comme une personne absente ; rien ne change', $c === 422 && $j === $jx
    && ($j['erreur'] ?? '') === 'personne inconnue' && tr_val_brut('SELECT nom FROM ai_tro_personnes WHERE id = ?', [$pers1]) === 'Franchisé du 1', json_encode([$j, $jx]));
[$c, $j] = $admin(['op' => 'savoir_valider', 'id' => $sav1]);
[$cx, $jx] = $admin(['op' => 'savoir_valider', 'id' => 999999]);
$admin(['op' => 'savoir_refuser', 'id' => $sav1]);
$admin(['op' => 'savoir_partage', 'id' => $sav1, 'partage' => true]);
ok('… sa leçon : « proposition inconnue » à valider, sans effet à refuser ou partager', $c === 422 && $j === $jx && ($j['erreur'] ?? '') === 'proposition inconnue'
    && tr_un_brut('SELECT statut, partage FROM ai_tro_savoir WHERE id = ?', [$sav1]) == ['statut' => 'propose', 'partage' => 0], json_encode([$j, $jx]));
[$c, $j] = $admin(['op' => 'controle_tester', 'id' => $ctl1]);
[$cx, $jx] = $admin(['op' => 'controle_tester', 'id' => 999999]);
[$c2, $j2] = $admin(['op' => 'ctrl_ponderation', 'id' => $ctl1, 'poids' => 5, 'haut' => 100, 'bas' => 50]);
[$c2x, $j2x] = $admin(['op' => 'ctrl_ponderation', 'id' => 999999, 'poids' => 5, 'haut' => 100, 'bas' => 50]);
[$c3, $j3] = $admin(['op' => 'controle', 'id' => $ctl1, 'question' => 'Repris par le client 2 ?'] + $ctlChamps);
$admin(['op' => 'controle_supprimer', 'id' => $ctl1]);
ok('… son contrôle : « contrôle inconnu » à tester (404), à pondérer ou à réécrire (422), comme un contrôle absent ; il n\'est pas supprimé',
    $c === 404 && $j === $jx && ($j['erreur'] ?? '') === 'contrôle inconnu' && $c2 === 422 && $j2 === $j2x && ($j2['erreur'] ?? '') === 'contrôle inconnu'
    && $c3 === 422 && ($j3['erreur'] ?? '') === 'contrôle inconnu'
    && tr_val_brut('SELECT question FROM ai_tro_controles WHERE id = ?', [$ctl1]) === 'Contrôle du client 1 ?', json_encode([$j, $jx, $j2, $j2x, $j3]));
[$c, $j] = $http('GET', 'admin.php', null, $cookie2);
$activite = array_column((array) ($j['activite'] ?? []), 'texte');
ok('le back office du client 2 : ni les personnes, ni les contrôles, ni les leçons, ni l\'activité du client 1 ; la jointure tient le client des deux côtés',
    $c === 200 && !in_array($pers1, array_column((array) ($j['acces']['personnes'] ?? []), 'id'), true)
    && !in_array($ctl1, array_column((array) ($j['controles'] ?? []), 'id'), true)
    && !in_array($sav1, array_map('intval', array_column((array) ($j['formation']['recruteur']['propositions'] ?? []), 'id')), true)
    && !in_array('Activité du franchisé du client 1', $activite, true) && !in_array('Question du client 2, personne au numéro du client 1', $activite, true),
    json_encode([$c, $activite]));
ok('… et le client 2 n\'a rien écrit pour ce contrôle dans ses propres réglages', !str_contains((string) tr_reglage('humeurs.ctrl', ''), "\"$ctl1\""));

[$c, $j] = $http('POST', 'depots.php', ['op' => 'api', 'id' => $api1, 'nom' => 'API reprise par le client 2'], $cookie2);
[$cx, $jx] = $http('POST', 'depots.php', ['op' => 'api', 'id' => 999999, 'nom' => 'API reprise par le client 2'], $cookie2);
ok('dépôts : l\'API du client 1 par son numéro, 404 « API inconnue » comme une API absente ; elle ne change pas', $c === 404 && $j === $jx && ($j['erreur'] ?? '') === 'API inconnue'
    && tr_val_brut('SELECT nom FROM ai_tro_api WHERE id = ?', [$api1]) === 'API du client 1', json_encode([$j, $jx]));
[$c, $j] = $http('GET', 'depots.php', null, $cookie2);
ok('… la liste du client 2 : ni l\'API ni le dépôt du client 1', $c === 200 && !in_array($api1, array_map('intval', array_column((array) ($j['api'] ?? []), 'id')), true)
    && !in_array($dep1, array_map('intval', array_column((array) ($j['depots'] ?? []), 'id')), true), json_encode($j));

// En processus : la session, les personnes, les dépôts, les connexions.
$_COOKIE = ['troop_s' => "$s1.$secret1"];
ok('la session du client 1, lue chez le client 2 : aucune', tr_session() === null);
$_COOKIE = [];
ok('tr_personne, tr_personnes, tr_depot : rien du client 1 chez le client 2', tr_personne($pers1) === null && !in_array($pers1, array_column(tr_personnes(), 'id'), true)
    && $refus(fn() => tr_depot('client-un/depot-du-1'), InvalidArgumentException::class, 'dépôt inconnu'));
tr_client_fixer(1);
tr_connexion_ecrire('cockpit', 'https://cockpit-du-client-1.exemple.test/api', ['url_formation' => 'https://cockpit-du-client-1.exemple.test/formation'], 'jeton-du-client-1-0123456789abcdef');
tr_client_fixer(2);
ok('tr_connexion du client 2 ne rend jamais celle du client 1 (ni le cockpit, ni sa Formation, ni dans la liste)', tr_connexion('cockpit') === null
    && !tr_a_connexion('formation') && tr_connexions_liste() === [] && $refus(fn() => tr_service('cockpit', 'GET', '/stores'), RuntimeException::class, 'pas de connexion'));
tr_connexion_ecrire('cockpit', 'https://cockpit-du-client-2.exemple.test/api', [], 'jeton-du-client-2-0123456789abcdef');
$cx2 = tr_connexion('cockpit');
tr_client_fixer(1);
$cx1 = tr_connexion('cockpit');
ok('chacun sa connexion du même type (clé unique client, type, nom) : chacun lit la sienne, son jeton', ($cx2['url'] ?? '') === 'https://cockpit-du-client-2.exemple.test/api'
    && ($cx2['jeton'] ?? '') === 'jeton-du-client-2-0123456789abcdef' && ($cx1['url'] ?? '') === 'https://cockpit-du-client-1.exemple.test/api'
    && ($cx1['jeton'] ?? '') === 'jeton-du-client-1-0123456789abcdef' && (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_connexions WHERE type = 'cockpit'") === 2);

echo "Le durcissement de la garde (tâche 4)\n";
// 1. un client n'est admis que « actif » (la même règle que tr_clients_actifs)
$statut(3, 'en_pause');
ok('un client ni actif ni suspendu (« en_pause ») : refusé, « client absent ou suspendu », hors des actifs', $refus(fn() => tr_client_fixer(3), TrClientRefuse::class, 'client absent ou suspendu')
    && !in_array(3, tr_clients_actifs(), true) && tr_client() === 1);
$statut(3, '');
ok('… un statut vide aussi', $refus(fn() => tr_client_fixer(3), TrClientRefuse::class, 'client absent ou suspendu'));
$statut(3, 'actif');
// 2. une table ai_tro_ inconnue de la garde : refusée, client_id ou pas, en strict comme en journal
ok('une table inconnue de la garde : refusée, même avec client_id', $refus(fn() => tr_tous('SELECT * FROM ai_tro_inconnue WHERE client_id = ?', [1]), LogicException::class, 'table inconnue de la garde : ai_tro_inconnue')
    && $refus(fn() => tr_val('SELECT COUNT(*) FROM ai_tro_memoire m JOIN ai_tro_fantome f ON f.id = m.id WHERE m.client_id = ?', [1]), LogicException::class, 'ai_tro_fantome'));
ok('… un nom avec un chiffre aussi ; une table d\'un client écrite en capitales reste une table d\'un client', $refus(fn() => tr_tous('SELECT * FROM ai_tro_memoire2 WHERE client_id = ?', [1]), LogicException::class, 'table inconnue de la garde : ai_tro_memoire2')
    && $refus(fn() => tr_tous('SELECT * FROM AI_TRO_MESSAGES'), LogicException::class, 'requête sans client'));
putenv('TROOPER_GARDE_CLIENT=journal');
$inconnue = $refus(fn() => tr_tous('SELECT * FROM ai_tro_inconnue'), LogicException::class, 'table inconnue de la garde');
putenv('TROOPER_GARDE_CLIENT=strict');
ok('… en journal aussi (elle n\'est pas écrite au journal : elle est refusée)', $inconnue && !is_file(tr_donnees() . '/garde.log'));
// 3. les réglages : le client courant ou la plateforme (0), jamais un autre client
$langue2 = tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = 2 AND cle = 'langue'");
ok('tr_reglage_de / tr_reglage_ecrire_de : un autre client que le courant est refusé, rien n\'est écrit', $refus(fn() => tr_reglage_de(2, 'langue'), LogicException::class, 'autre client')
    && $refus(fn() => tr_reglage_ecrire_de(2, 'langue', 'xx'), LogicException::class, 'autre client') && $refus(fn() => tr_reglage_ecrire_de(99, 'langue', 'xx'), LogicException::class)
    && tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = 2 AND cle = 'langue'") === $langue2 && !(int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_reglages WHERE client_id = 99'));
ok('… le client courant et la plateforme restent admis', tr_reglage_de(1, 'langue') === 'fr-BE' && tr_reglage_de(0, 'anthropic.cle') === 'sk-ant-test-0000');
// 4. le client courant ne se pose que dans src/client.php
$poseurs = [];
foreach (array_merge(glob(dirname(__DIR__) . '/src/*.php'), glob(dirname(__DIR__) . '/public/api/*.php'), glob(dirname(__DIR__) . '/bin/*.php')) as $f)
    if (preg_match('/\btr_client_etat\(\s*[^)\s]/', (string) file_get_contents($f))) $poseurs[] = basename($f);
ok('tr_client_etat n\'est appelée pour poser le client que dans src/client.php', $poseurs === ['client.php'], json_encode($poseurs));
// 5. une panne de la base se dit « base de données indisponible », jamais « client absent ou suspendu » ni le texte de PDO.
// Une copie de la base où ai_tro_clients est une vue qui casse dès qu'on lit le statut (SQLite : « malformed JSON ») :
// son numéro par le slug se lit, la ligne entière (tr_client_fixer) lève une PDOException.
tr_pdo()->exec("VACUUM INTO '$tmp/panne.sqlite'");
$panne = new PDO("sqlite:$tmp/panne.sqlite", '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$panne->exec('ALTER TABLE ai_tro_clients RENAME TO ai_tro_clients_vraie');
$panne->exec("CREATE VIEW ai_tro_clients AS SELECT id, nom, slug, json_extract('{', '$') AS statut, langue_defaut, budget_mois_eur, cree, maj FROM ai_tro_clients_vraie");
$panne->prepare("INSERT INTO ai_tro_missions (client_id, genre, titre, consigne, statut, cree, maj) VALUES (2, 'sousagent', 'mission en panne', 'rien', 'lance', ?, ?)")->execute([tr_maintenant(), tr_maintenant()]);
$mPanne = (int) $panne->lastInsertId();
file_put_contents("$tmp/config-panne.php", '<?php return ' . var_export(['dsn' => "sqlite:$tmp/panne.sqlite", 'user' => '', 'pass' => '', 'donnees' => "$tmp/donnees"], true) . ";\n");
putenv("TROOPER_CONFIG=$tmp/config-panne.php");
$sp = tr_test_serveur(dirname(__DIR__) . '/public', 18953, $tmp);
[$cw, $ow, $ew] = $cli('worker.php', [(string) $mPanne]);
[$ct, $ot, $et] = $cli('worker.php', ['rapports', '2']);
[$cc, $oc, $ec] = $cli('connexion.php', ['--client=client-2', 'liste']);
putenv("TROOPER_CONFIG=$tmp/config.php");
$httpPanne = function (string $cookie) use ($sp): array {
    $ch = curl_init($sp['url'] . '/api/etat.php');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $cookie !== '' ? ["Cookie: $cookie"] : [], CURLOPT_TIMEOUT => 30]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, $r];
};
[$c, $r] = $httpPanne($cookie2);
[$cx, $rx] = $httpPanne('');
ok('la page, session du client 2, base en panne : 503 « base de données indisponible » (jamais 403 « client absent ou suspendu »), sans le texte de PDO',
    $c === 503 && (json_decode($r, true)['erreur'] ?? '') === 'base de données indisponible' && !str_contains($r, 'SQLSTATE') && !str_contains($r, 'JSON'), "$c $r");
ok('… sans session non plus : 503, sans détail', $cx === 503 && (json_decode($rx, true)['erreur'] ?? '') === 'base de données indisponible' && !str_contains($rx, 'SQLSTATE'), "$cx $rx");
$mp = $panne->query("SELECT statut, erreur FROM ai_tro_missions WHERE id = $mPanne")->fetch(PDO::FETCH_ASSOC);
ok('un sous-agent dont la base tombe en lisant son client : la mission passe en erreur « base de données indisponible », sans le texte de PDO',
    $cw === 1 && $mp == ['statut' => 'erreur', 'erreur' => 'base de données indisponible'], json_encode([$cw, $mp]));
ok('… worker.php rapports 2 : « client 2 : base de données indisponible », pas « client absent ou suspendu »', $ct === 1
    && str_contains($et, 'client 2 : base de données indisponible') && !str_contains($et, 'suspendu'), "$ct $et");
ok('… connexion.php --client=client-2 : un échec de la base, jamais « client « client-2 » suspendu »', $cc === 1 && str_contains($ec, 'échec') && !str_contains($ec, 'suspendu'), "$cc $ec");
tr_test_arreter($sp);
$panne = null;
// 6. chez chaque client : la transaction laissée ouverte par une panne est annulée avant le client suivant
$tx = fn(int $c) => (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_memoire WHERE client_id = ? AND titre = ?', [$c, "transaction du client $c"]);
[$faits, $pannes] = tr_chez_chaque_client(function () {
    tr_pdo()->beginTransaction();
    tr_inserer('ai_tro_memoire', ['genre' => 'idee', 'titre' => 'transaction du client ' . tr_client(), 'cree' => tr_maintenant()]);
    if (tr_client() === 2) throw new RuntimeException('panne au milieu');
    tr_pdo()->commit();
    return 'fait';
});
ok('une panne au milieu d\'une transaction chez le client 2 : annulée (rien d\'écrit chez lui), les clients suivants passent et écrivent les leurs',
    $pannes === ['client 2 : échec : panne au milieu'] && $faits === ['client 1 : fait', 'client 3 : fait', 'client 4 : fait'] && $tx(2) === 0 && $tx(1) === 1 && $tx(3) === 1
    && !tr_pdo()->inTransaction() && tr_client() === 1, json_encode([$faits, $pannes]));
// 7. bin/plateforme.php ecrire : un nom de clé inconnu n'est pas répété (une valeur collée à sa place)
[$c, $o, $e] = $cli('plateforme.php', ['ecrire', 'sk-ant-api03-collee-par-erreur-4242'], "\n");
[$c2, $o2, $e2] = $cli('plateforme.php', ['ecrire', 'el0123456789abcdefcolleeparerreur'], "\n");
ok('plateforme.php ecrire <valeur collée à la place du nom> : « clé inconnue », sortie 2, la valeur jamais répétée', $c === 2 && $c2 === 2 && str_contains($e, 'clé inconnue')
    && !str_contains($o . $e, 'collee-par-erreur') && !str_contains($o2 . $e2, 'colleeparerreur'), "$e / $e2");
ok('… ni par tr_plateforme_cle_saisir', $refus(fn() => tr_plateforme_cle_saisir('el0123456789abcdefcolleeparerreur', 'x'), InvalidArgumentException::class, 'clé inconnue')
    && (function () { try { tr_plateforme_cle_saisir('el0123456789abcdefcolleeparerreur', 'x'); } catch (Throwable $e) { return !str_contains($e->getMessage(), 'colleeparerreur'); } return false; })());
// 8. les deux listes de la plateforme : un seul fichier
$defs = [];
foreach (glob(dirname(__DIR__) . '/src/*.php') as $f)
    if (preg_match_all('/^const (TR_REGLAGES_PLATEFORME(?:_SECRETS)?) =/m', (string) file_get_contents($f), $m)) foreach ($m[1] as $n) $defs[$n][] = basename($f);
ok('TR_REGLAGES_PLATEFORME et TR_REGLAGES_PLATEFORME_SECRETS : une définition chacune, toutes deux dans base.php ; les secrets sont des clés de la plateforme',
    $defs === ['TR_REGLAGES_PLATEFORME' => ['base.php'], 'TR_REGLAGES_PLATEFORME_SECRETS' => ['base.php']] && !array_diff(TR_REGLAGES_PLATEFORME_SECRETS, TR_REGLAGES_PLATEFORME), json_encode($defs));

echo "Le dirigeant, la page de connexion sans client, tr_api (tâche 5)\n";
// 1. chaque écriture d'une table à personne dit à qui elle est : plus jamais la personne 0 par défaut
$sansPersonne = [];
foreach (['src', 'public', 'bin'] as $d) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . "/$d", FilesystemIterator::SKIP_DOTS)) as $f) {
    if (!str_ends_with((string) $f, '.php')) continue;
    $src = (string) file_get_contents((string) $f);
    foreach (TR_TABLES_PERSONNE as $t) for ($o = 0; ($p = strpos($src, "tr_inserer('$t'", $o)) !== false; $o = $p + 1) {
        for ($i = strpos($src, '(', $p), $n = 0; $i < strlen($src); $i++) { if ($src[$i] === '(') $n++; elseif ($src[$i] === ')' && --$n === 0) break; }
        if (!str_contains(substr($src, $p, $i - $p), "'personne_id'")) $sansPersonne[] = basename((string) $f) . ':' . (substr_count(substr($src, 0, $p), "\n") + 1) . " $t";
    }
}
ok('chaque tr_inserer d\'une table à personne (conversations, questions, actions, missions, mémoire) pose personne_id', $sansPersonne === [], implode(', ', $sansPersonne));
// 2. la page de connexion est la seule à tourner sans client
$marque = [];
foreach (['src', 'public', 'bin'] as $d) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . "/$d", FilesystemIterator::SKIP_DOTS)) as $f)
    if (str_ends_with((string) $f, '.php') && preg_match("/define\(\s*'TR_CONNEXION_SANS_CLIENT'/", (string) file_get_contents((string) $f))) $marque[] = substr((string) $f, strlen(dirname(__DIR__)) + 1);
ok('TR_CONNEXION_SANS_CLIENT : posé par public/api/connexion.php seulement', $marque === ['public/api/connexion.php'], implode(', ', $marque));
ok('chaque client a son dirigeant, une vraie personne', (function (): bool {
    foreach (tr_clients_actifs() as $c) if (!(int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg' AND actif = 1 AND id > 0", [$c])) return false;
    return true;
})());
// 3. plusieurs clients actifs : la page de connexion répond sans client ; une session garde le sien ; les autres pages 401
ok('(plusieurs clients actifs)', count(tr_clients_actifs()) > 1);
[$c, $j] = $http('GET', 'connexion.php');
ok('connexion.php sans session : 200 « pas connecté », sans client fixé', $c === 200 && ($j['connecte'] ?? true) === false && array_key_exists('moi', (array) $j) && $j['moi'] === null, json_encode($j));
[$c, $j] = $http('GET', 'connexion.php', null, $cookie2);
ok('connexion.php avec la session du client 2 : c\'est elle (son client l\'emporte)', $c === 200 && ($j['connecte'] ?? false) === true && (int) ($j['moi']['id'] ?? 0) === $p2, json_encode($j));
[$c, $j] = $http('POST', 'connexion.php', ['op' => 'deconnexion']);
[$c2, $j2] = $http('GET', 'memoire.php');
ok('déconnexion sans client : 200 ; une autre page sans session : 401', $c === 200 && ($j['connecte'] ?? true) === false && $c2 === 401 && ($j2['connexion'] ?? false) === true, "$c $c2");
// 4. tr_api : une panne ne se raconte pas (L2-R16) ; les refus voulus gardent leur message ; le détail va au journal
$routeur = "$tmp/api_panne.php";
file_put_contents($routeur, '<?php
declare(strict_types=1);
$cas = (string) ($_GET["cas"] ?? "");
if ($cas === "erp") { putenv("TROOPER_ERP_URL=http://127.0.0.1:9/api/v1"); require ' . var_export(dirname(__DIR__) . '/public/api/connexion.php', true) . '; return true; }
require ' . var_export(dirname(__DIR__) . '/src/tout.php', true) . ';
tr_api(function () use ($cas) {
    match ($cas) {
        "garde" => throw new LogicException("requête sans client : SELECT val FROM ai_tro_reglages WHERE cle = 1"),
        "base" => throw new PDOException("SQLSTATE[HY000]: General error: 1 no such table: ai_tro_x"),
        "runtime" => throw new RuntimeException("injoignable : interne.exemple, cle sk-ant-api03-abcdefghijklmnop"),
        "type" => throw new TypeError("tr_x(): Argument #1 must be of type int, called in /var/www/trooper/src/x.php"),
        "saisie" => throw new InvalidArgumentException("nom : 1 à 120 caractères"),
        default => tr_json(["ok" => true]),
    };
});
');
$sa = tr_test_serveur($routeur, 18954, $tmp);
$brut = function (string $cas, ?array $corps = null) use ($sa): array {
    $ch = curl_init($sa['url'] . "/?cas=$cas");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1']]
        + ($corps !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($corps)] : []));
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, $r];
};
[$c, $r] = $brut('garde');
ok('tr_api, la garde (LogicException) : 500 « erreur du serveur », sans la requête', $c === 500 && $r === '{"erreur":"erreur du serveur"}', "$c $r");
[$c, $r] = $brut('base');
ok('tr_api, la base (PDOException) : 503 « base de données indisponible », sans le texte de PDO', $c === 503 && $r === '{"erreur":"base de données indisponible"}', "$c $r");
[$c, $r] = $brut('runtime');
[$c2, $r2] = $brut('type');
ok('tr_api, une panne (RuntimeException, TypeError) : 500 « erreur du serveur », ni hôte, ni chemin, ni clé', $c === 500 && $r === '{"erreur":"erreur du serveur"}'
    && $c2 === 500 && $r2 === '{"erreur":"erreur du serveur"}', "$c $r / $c2 $r2");
[$c, $r] = $brut('saisie');
ok('tr_api, un refus voulu (InvalidArgumentException) : son message reste', $c === 500 && (json_decode($r, true)['erreur'] ?? '') === 'erreur du serveur : nom : 1 à 120 caractères', "$c $r");
[$c, $r] = $brut('erp', ['realm' => 'auto', 'telephone' => '+32470000101', 'mot_de_passe' => 'peu-importe']);
ok('connexion.php, l\'ERP injoignable : 502 « l\'ERP ne répond pas », sans son adresse', $c === 502 && $r === '{"erreur":"l\'ERP ne répond pas"}', "$c $r");
usleep(200000);
$log = (string) file_get_contents($sa['log']);
ok('… le détail est au journal du serveur, sans la clé', str_contains($log, 'requête sans client : SELECT val') && str_contains($log, 'SQLSTATE[HY000]')
    && str_contains($log, 'interne.exemple') && str_contains($log, 'trooper connexion : ERP injoignable') && !str_contains($log, 'sk-ant-api03-abcdefghijklmnop'), $log);
tr_test_arreter($sa);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
