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
//  écriture, la page de connexion sans client, tr_api qui ne dit rien d'une panne ; (tâche 6) les fichiers rangés par
//  client (photos, affiches, fonts.conf du rendu), les tâches de fond lancées avec leur client, le cron qui tient quand
//  un client tombe, rien d'un client qui passe au suivant, les refus qui ne répètent rien, parler.php et la révision
//  d'un poste qui ne racontent pas une panne. SQLite temporaire, ports 18952 (le site derrière la porte provisoire,
//  faux_porte.php), 18953 et 18954.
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
// Le repli sans session (revue finale, C1) : le SEUL client de ai_tro_clients, s'il est actif. Un seul client, suspendu :
// aucun repli (401 ; un script de l'exploitant refusé).
[$cu, $ju] = $http('GET', 'connexion.php');
$statut(1, 'suspendu');
[$cs, $js] = $http('GET', 'connexion.php');
[$cr, $jr] = $http('GET', 'reglages.php');
[$cc, $oc, $ec] = $cli('connexion.php', ['liste']);
// un deuxième client sans téléphone de dirigeant, le premier suspendu : refusé aussi (deux clients, plus de repli : il
// serait injoignable)
try { tr_client_creer('Client 2', 'client-2'); $sansTelSuspendu = ''; } catch (InvalidArgumentException $e) { $sansTelSuspendu = $e->getMessage(); }
$statut(1, 'actif');
ok('un deuxième client sans téléphone, le seul autre suspendu : refusé, rien de créé', str_starts_with($sansTelSuspendu, 'un autre client existe : le téléphone du dirigeant est obligatoire')
    && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients') === 1, $sansTelSuspendu);
ok('un seul client, actif : la porte le prend (connecté, son dirigeant) ; suspendu : plus de repli (pas connecté, 401, le script refusé)', $cu === 200
    && ($ju['connecte'] ?? false) === true && ($ju['moi']['profil'] ?? '') === 'pdg' && $cs === 200 && ($js['connecte'] ?? true) === false && $js['moi'] === null
    && $cr === 401 && ($jr['connexion'] ?? false) === true && $cc === 1 && str_contains($ec, "le seul client n'est pas actif") && $oc === '',
    json_encode([$cu, $ju, $cs, $js, $cr, $jr, $cc, $oc, $ec], JSON_UNESCAPED_UNICODE));
// Un deuxième client quand un autre est actif (tâche 5, correctif) : le téléphone du dirigeant est exigé, et tant que le
// client 1 n'a pas de PDG au téléphone connu, aucun autre client ne s'ouvre (le 1 deviendrait injoignable).
$creer = function (string $tel = ''): string { try { tr_client_creer('Client 2', 'client-2', $tel); return ''; } catch (InvalidArgumentException $e) { return $e->getMessage(); } };
$sansTel = $creer();
$client1Seul = $creer('+32470000902');
ok('un deuxième client, le premier actif : sans téléphone de dirigeant, refusé, rien de créé', $sansTel === 'un autre client existe : le téléphone du dirigeant est obligatoire (son numéro de connexion à l\'ERP, +32…)'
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
$journal = (string) @file_get_contents(tr_donnees_plateforme() . '/garde.log');
ok('en journal : la requête passe, et garde.log dit d\'où elle vient', !$lev && count($l) === 2 && str_contains($journal, 'tests/garde_client.php:')
    && str_contains($journal, 'SELECT * FROM ai_tro_memoire'), $journal);
@unlink(tr_donnees_plateforme() . '/garde.log');   // l'essai du journal, voulu : la suite finit avec garde.log vide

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
[$c, $j] = $http('GET', 'etat.php');
ok('sans session, deux clients dont un suspendu (le 2) : aucun repli sur le seul actif, 401 « connexion exigée » (C1)', $c === 401
    && ($j['erreur'] ?? '') === 'connexion exigée' && !isset($j['reglages']), json_encode($j));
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
ok('… et sans session, le 2 suspendu : pas les réglages du 1 (le seul actif), 401 (C1)', $c === 401 && ($j['connexion'] ?? false) === true
    && !isset($j['reglages']), json_encode($j));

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
// effacer <cle> et client-reglage <slug> <cle> (revue finale du lot 2, item 8 et L2-R25)
$regl = fn(int $c, string $k): ?string => ($v = tr_val_brut('SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = ?', [$c, $k])) === null ? null : (string) $v;
$photoRegl = fn(int $c): array => tr_tous_brut('SELECT cle, val, secret FROM ai_tro_reglages WHERE client_id = ? ORDER BY cle', [$c]);
[$autres1, $autres3, $autres4, $avant2] = [$photoRegl(1), $photoRegl(3), $photoRegl(4), $photoRegl(2)];
[$c, $o, $e] = $cli('plateforme.php', ['client-reglage', 'client-2', 'fuseau'], "Asia/Tokyo\n");
ok('plateforme.php client-reglage <slug> fuseau : chez ce client seulement, même à plusieurs clients actifs ; nommé, sans la valeur', $c === 0
    && $regl(2, 'fuseau') === 'Asia/Tokyo' && str_contains($o, 'client « client-2 »') && str_contains($o, 'fuseau') && !str_contains($o . $e, 'Tokyo'), "$c $o $e");
[$c, $o, $e] = $cli('plateforme.php', ['client-reglage', 'client-2', 'erp.url'], "https://erp.client-2.example/api/v1/\n");
ok('… erp.url : vérifiée par tr_connexion_url et rangée sans la barre finale', $c === 0 && $regl(2, 'erp.url') === 'https://erp.client-2.example/api/v1', "$c $o $e");
[$c, $o, $e] = $cli('plateforme.php', ['client-reglage', 'client-2', 'sms.smsapi_cle'], "smsapi-jeton-client-2-abcdefghij\n");
ok('… un secret (SMSAPI) : chiffré, jamais répété', $c === 0 && str_starts_with((string) $regl(2, 'sms.smsapi_cle'), 'tr1:') && !str_contains($o . $e, 'smsapi-jeton'), "$c $o $e");
[$c, $o, $e] = $cli('plateforme.php', ['client-reglage', 'client-2', 'visuel.sites'], "[\"www.client-2.example\"]\n");
ok('… la maison (visuel.sites) : vérifiée par tr_maison_valider', $c === 0 && json_decode((string) $regl(2, 'visuel.sites'), true) === ['www.client-2.example'], "$c $o $e");
$refusCli = [];
foreach ([['fuseau', "Mars/Olympus\n", 'IANA'], ['erp.url', "http://erp.client-2.example/api\n", 'refusée'], ['visuel.sites', "{\"pas\": \"une liste\"}\n", 'visuel.sites'],
    ['effort', "max\n", 'effort'], ['sms.smsapi_cle', "court\n", 'SMSAPI']] as [$k, $v, $mot]) {
    $avant = $regl(2, $k);
    [$c, $o, $e] = $cli('plateforme.php', ['client-reglage', 'client-2', $k], $v);
    if ($c !== 1 || !str_contains($e, $mot) || $regl(2, $k) !== $avant) $refusCli[] = "$k : $c $o $e";
}
ok('… une valeur invalide est refusée (fuseau, erp.url, maison, effort, SMSAPI), sortie 1, rien de changé', $refusCli === [], implode(' | ', $refusCli));
$admin = tr_plateforme_reglage('anthropic.cle_admin');
[$c, $o, $e] = $cli('plateforme.php', ['client-reglage', 'client-2', 'anthropic.cle'], "sk-ant-pose-chez-un-client-9999\n");
ok('… une clé de la plateforme : refusée (bin/plateforme.php ecrire), ni chez le client ni à la plateforme', $c === 1 && str_contains($e, 'clé de la plateforme')
    && $regl(2, 'anthropic.cle') === null && tr_plateforme_reglage('anthropic.cle') === 'sk-ant-test-0000' && !str_contains($o . $e, 'pose-chez-un-client'), "$c $o $e");
[$c, $o, $e] = $cli('plateforme.php', ['client-reglage', 'client-2', 'sk-ant-colle-par-erreur-1234'], "x\n");
[$c2, $o2, $e2] = $cli('plateforme.php', ['client-reglage', 'client-2', 'fuseau', 'America/Montreal'], "\n");
[$c3, $o3, $e3] = $cli('plateforme.php', ['client-reglage', 'inconnu', 'fuseau'], "America/Montreal\n");
ok('… une clé inconnue (sans la répéter), une valeur en argument, un client inconnu : refusés', $c === 1 && str_contains($e, 'réglage inconnu') && !str_contains($o . $e, 'colle-par-erreur')
    && $c2 === 2 && !str_contains($o2 . $e2, 'America/Montreal') && $c3 === 1 && str_contains($e3, 'client inconnu') && $regl(2, 'fuseau') === 'Asia/Tokyo', "$c $e / $c2 $e2 / $c3 $e3");
ok('… les autres clients sont inchangés', $photoRegl(1) === $autres1 && $photoRegl(3) === $autres3 && $photoRegl(4) === $autres4);
// les réglages du client 2 reviennent à ce qu'ils étaient : la suite compte sur eux (son fuseau, son ERP)
tr_q_brut('DELETE FROM ai_tro_reglages WHERE client_id = 2');
foreach ($avant2 as $r) tr_inserer_brut('ai_tro_reglages', ['client_id' => 2, 'cle' => $r['cle'], 'val' => $r['val'], 'secret' => $r['secret'], 'maj' => tr_maintenant()]);
[$c, $o, $e] = $cli('plateforme.php', ['effacer', 'anthropic.cle_admin']);
ok('plateforme.php effacer <cle> : la clé de la plateforme effacée, sans sa valeur', $c === 0 && $admin !== null && tr_plateforme_reglage('anthropic.cle_admin') === null
    && str_contains($o, 'anthropic.cle_admin') && !str_contains($o . $e, (string) $admin), "$c $o $e");
[$c, $o, $e] = $cli('plateforme.php', ['effacer', 'sk-ant-colle-a-la-place-5678']);
[$c2, $o2, $e2] = $cli('plateforme.php', ['effacer', 'fuseau']);
ok('… une clé inconnue (sans la répéter) ou d\'un client : refusée, rien d\'effacé', $c === 2 && !str_contains($o . $e, 'colle-a-la-place') && $c2 === 2
    && tr_plateforme_reglage('anthropic.cle') === 'sk-ant-test-0000', "$c $e / $c2 $e2");
[$c, $o, $e] = $cli('plateforme.php', []);
ok('… l\'aide nomme effacer et client-reglage, et dit qu\'aucune valeur n\'est jamais affichée', str_contains($e, 'effacer <cle>') && str_contains($e, 'client-reglage <slug> <cle>')
    && str_contains($e, 'jamais affichée'), $e);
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
[$c3x, $j3x] = $admin(['op' => 'controle', 'id' => 999999, 'question' => 'Repris par le client 2 ?'] + $ctlChamps);
$admin(['op' => 'controle_supprimer', 'id' => $ctl1]);
ok('… son contrôle : « contrôle inconnu » à tester (404), à pondérer ou à réécrire (422), comme un contrôle absent ; il n\'est pas supprimé',
    $c === 404 && $j === $jx && ($j['erreur'] ?? '') === 'contrôle inconnu' && $c2 === 422 && $j2 === $j2x && ($j2['erreur'] ?? '') === 'contrôle inconnu'
    && $c3 === 422 && $c3x === 422 && $j3 === $j3x && ($j3['erreur'] ?? '') === 'contrôle inconnu'
    && tr_val_brut('SELECT question FROM ai_tro_controles WHERE id = ?', [$ctl1]) === 'Contrôle du client 1 ?', json_encode([$j, $jx, $j2, $j2x, $j3, $j3x]));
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
ok('… en journal aussi (elle n\'est pas écrite au journal : elle est refusée)', $inconnue && !is_file(tr_donnees_plateforme() . '/garde.log'));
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
if ($cas === "erp") { require ' . var_export(dirname(__DIR__) . '/public/api/connexion.php', true) . '; return true; }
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
// l'adresse de l'ERP est un réglage de chaque client (lot 2, tâche 7) : ici, un port fermé
$fixe = tr_client();
$erpDe = function (?string $url) use ($fixe): void { foreach (tr_clients_actifs() as $cl) { tr_client_fixer($cl); tr_reglage_ecrire('erp.url', $url); } tr_client_fixer($fixe); };
$erpDe('http://127.0.0.1:9/api/v1');
[$c, $r] = $brut('erp', ['realm' => 'auto', 'telephone' => '+32470000101', 'mot_de_passe' => 'peu-importe']);
ok('connexion.php, l\'ERP injoignable : 502 « l\'ERP ne répond pas », sans son adresse', $c === 502 && $r === '{"erreur":"l\'ERP ne répond pas"}', "$c $r");
$erpDe(null);
[$c, $r] = $brut('erp', ['realm' => 'auto', 'telephone' => '+32470000101', 'mot_de_passe' => 'peu-importe']);
ok('connexion.php, un client sans adresse d\'ERP : 502 « ce client n\'a pas d\'ERP pour la connexion », rien d\'autre', $c === 502
    && $r === '{"erreur":"ce client n\'a pas d\'ERP pour la connexion"}', "$c $r");
usleep(200000);
$log = (string) file_get_contents($sa['log']);
ok('… le détail est au journal du serveur, sans la clé', str_contains($log, 'requête sans client : SELECT val') && str_contains($log, 'SQLSTATE[HY000]')
    && str_contains($log, 'interne.exemple') && str_contains($log, 'trooper connexion : ERP injoignable') && !str_contains($log, 'sk-ant-api03-abcdefghijklmnop'), $log);
tr_test_arreter($sa);

echo "Les fichiers, les sous-agents et les tâches de fond portent leur client (tâche 6)\n";
$don = "$tmp/donnees";
$appel = fn(string $f, ...$a) => function_exists($f) ? $f(...$a) : null;   // une fonction de la tâche 6 : absente avant elle
/** Un bout de PHP dans son propre processus (src/tout.php chargé, aucun client fixé) : sa sortie. */
$php = function (string $code): string {
    $p = proc_open([PHP_BINARY, '-r', 'require ' . var_export(dirname(__DIR__) . '/src/tout.php', true) . '; ' . $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tu);
    $o = stream_get_contents($tu[1]) . stream_get_contents($tu[2]); fclose($tu[1]); fclose($tu[2]); proc_close($p);
    return $o;
};
$statut(2, 'actif'); $statut(3, 'actif');
// 1. tr_donnees : les données d'un client ; tr_donnees_plateforme : celles de tous ; la clé maîtresse reste à part
tr_client_fixer(2);
$d2 = tr_donnees('photos');
tr_client_fixer(1);
ok('tr_donnees : <donnees>/clients/<client>/<sous> ; tr_donnees_plateforme : <donnees>/plateforme/<sous> ; la clé maîtresse reste dans tr_dossier_cles',
    tr_donnees('photos') === "$don/clients/1/photos" && is_dir("$don/clients/1/photos") && $d2 === "$don/clients/2/photos"
    && $appel('tr_donnees_plateforme', 'journaux') === "$don/plateforme/journaux" && is_dir("$don/plateforme/journaux") && tr_dossier_cles() === "$don/cles",
    json_encode([tr_donnees('photos'), $d2, $appel('tr_donnees_plateforme', 'journaux')]));
$sansClient = $php('try { echo tr_donnees("photos"); } catch (LogicException $e) { echo "refus : ", $e->getMessage(); }');
ok('… sans client fixé : refusé (« aucun client »), jamais un dossier commun par défaut', $sansClient === 'refus : aucun client', $sansClient);

// 2. la photo d'une question : chez son client ; le même chemin chez un autre client est une photo absente
$jpeg = (function (): string { $im = imagecreatetruecolor(64, 48); imagefill($im, 0, 0, imagecolorallocate($im, 200, 160, 120)); ob_start(); imagejpeg($im); return 'data:image/jpeg;base64,' . base64_encode((string) ob_get_clean()); })();
// (tr_photo_ranger rend [chemin relatif, type] : le message garde le chemin relatif, photos/…, lu dans les données du client)
[$photo] = tr_photo_ranger($jpeg);
ok('photo rangée chez son client', preg_match('#^photos/[^/]+$#', $photo) === 1 && is_file("$don/clients/1/$photo")
    && !is_file("$don/clients/2/$photo") && !is_file("$don/$photo"), $photo);
$bloc = fn() => tr_messages_photos([(object) ['role' => 'user', 'content' => [(object) ['type' => 'image', 'tr_photo' => $photo, 'media_type' => 'image/jpeg'], (object) ['type' => 'text', 'text' => 'regarde']]]])[0]->content[0];
$chez1 = $bloc();
tr_client_fixer(2);
$chez2 = $bloc();
tr_client_fixer(1);
ok('… le client 2 ne la voit pas : le même chemin, chez lui, est « une photo, plus disponible »', ($chez1->type ?? '') === 'image' && ($chez2->text ?? '') === '(une photo, plus disponible)', json_encode([$chez1->type ?? '', $chez2]));

// 3. une affiche : son fichier chez son client ; une ligne d'un autre client qui la nommerait ne l'atteint pas
$nomAff = 'affiches/20261204-130000-0123abcd';
$pngAff = (function (): string { $im = imagecreatetruecolor(40, 56); ob_start(); imagepng($im); return (string) ob_get_clean(); })();
tr_donnees('affiches');
file_put_contents(tr_donnees() . "/$nomAff.png", $pngAff);
file_put_contents(tr_donnees() . "/$nomAff.pdf", '%PDF-1.4 affiche du client 1 (tâche 6)');
$aid = tr_inserer('ai_tro_actions', ['genre' => 'affiche', 'titre' => 'Affiche du client 1 (tâche 6)', 'statut' => 'fait', 'personne_id' => (int) tr_dirigeant()['id'],
    'params' => json_encode(['fichier' => $nomAff, 'titre' => 'Affiche du client 1']), 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
tr_client_fixer(2);
$aid2 = tr_inserer('ai_tro_actions', ['genre' => 'affiche', 'titre' => 'Affiche du client 2 qui nomme le fichier du 1', 'statut' => 'fait', 'personne_id' => (int) tr_dirigeant()['id'],
    'params' => json_encode(['fichier' => $nomAff, 'titre' => 'Affiche du client 2']), 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
tr_client_fixer(1);
$cookieClient2 = $cookie2;
$get = fn(string $chemin, string $cookie): array => $http('GET', substr($chemin, strlen('/api/')), null, $cookie);
[$c1a] = $get('/api/affiche.php?id=' . $aid . '&f=png', $cookie1);
ok('une affiche : son fichier dans les données de son client ; son PDG l\'ouvre (200)', $c1a === 200 && is_file("$don/clients/1/$nomAff.png") && !is_file("$don/$nomAff.png"), "HTTP $c1a");
ok('une affiche du client 1 en 404 pour le client 2', $get('/api/affiche.php?id=' . $aid . '&f=png', $cookieClient2)[0] === 404);
[$c2a, $j2a] = $get('/api/affiche.php?id=' . $aid2 . '&f=png', $cookie2);
ok('… même une ligne du client 2 qui nomme ce fichier : il est cherché chez le client 2, 404 « fichier absent »', $c2a === 404 && ($j2a['erreur'] ?? '') === 'fichier absent', json_encode([$c2a, $j2a]));

// 4. le rendu des visuels : un fonts.conf par client, qui voit ses polices puis les polices libres de la plateforme
$conf1 = (string) $appel('tr_visuel_fontconfig');
tr_client_fixer(2);
$conf2 = (string) $appel('tr_visuel_fontconfig');
tr_client_fixer(1);
$dirsConf = fn(string $f): array => $f !== '' && preg_match_all('#<dir>([^<]+)</dir>#', (string) @file_get_contents($f), $m) ? $m[1] : [];
ok('fonts.conf du rendu : un par client, dans ses données ; ses polices, puis les polices libres de la plateforme (les mêmes pour tous) ; ni celles du code, ni celles d\'un autre client',
    $conf1 === "$don/clients/1/rendu/fonts.conf" && $conf2 === "$don/clients/2/rendu/fonts.conf"
    && $dirsConf($conf1) === ["$don/clients/1/polices", tr_polices_libres()] && $dirsConf($conf2) === ["$don/clients/2/polices", tr_polices_libres()]
    && $conf1 !== '' && str_contains((string) @file_get_contents($conf1), "<cachedir>$don/clients/1/rendu/cache</cachedir>"), json_encode([$conf1, $dirsConf($conf1), $conf2, $dirsConf($conf2)]));
$fcList = trim((string) shell_exec('command -v fc-list 2>/dev/null'));
$libre = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';   // une police libre du système (L2-R7), jamais celle d'une marque
if ($conf2 !== '' && $fcList !== '' && is_file($libre)) {
    copy($libre, "$don/clients/2/polices/essai-du-client-2.ttf");
    $vues = fn(string $conf): string => (string) shell_exec('FONTCONFIG_FILE=' . escapeshellarg($conf) . ' HOME=' . escapeshellarg($tmp) . ' ' . escapeshellarg($fcList) . ' : file 2>/dev/null');
    ok('… fontconfig le confirme : la police du client 2 est vue par son rendu, jamais par celui du client 1', str_contains($vues($conf2), 'essai-du-client-2.ttf') && !str_contains($vues($conf1), 'essai-du-client-2.ttf'));
} else ok('… (fc-list ou une police libre absents : la vérification par fontconfig est sautée)', $conf2 !== '');

// 5. une tâche lancée en fond part avec son client, et son journal est celui du client
tr_client_fixer(2);
$appel('tr_tache_lancer', 'visuel');
$journalTache = '';
for ($i = 0; $i < 75 && !str_contains($journalTache, 'visuels'); $i++) { usleep(200000); $journalTache = (string) @file_get_contents("$don/clients/2/journaux/worker.log"); }
tr_client_fixer(1);
ok('tr_tache_lancer : la tâche part avec son client (worker.php visuel 2), dans le journal de ce client', str_contains($journalTache, 'visuels') && !str_contains($journalTache, 'aucun client')
    && !is_file("$don/journaux/worker.log"), $journalTache);

// 6. le cron : chaque client à part ; la panne de la base chez le 2 n'arrête ni le 1 ni les suivants
// Une copie de la base : aucun rapport à l'heure, aucune connexion (rien ne sort), aucun travail en cours ; chez le client 2,
// un sous-agent resté « lancé » que l'horloge veut relancer, et une base qui refuse toute écriture de ses missions.
tr_pdo()->exec("VACUUM INTO '$tmp/cron.sqlite'");
$cron = new PDO("sqlite:$tmp/cron.sqlite", '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$cron->exec('DELETE FROM ai_tro_connexions');
$cron->exec("UPDATE ai_tro_missions SET statut = 'arrete' WHERE statut IN ('en_attente', 'lance', 'en_cours')");
$cron->exec("DELETE FROM ai_tro_reglages WHERE cle = 'rapports'");
$jamais = json_encode(array_fill_keys(array_keys(TR_ROLES), ['frequence' => 'jamais', 'jour' => 1, 'heure' => '08:00']));
foreach ($cron->query('SELECT id FROM ai_tro_clients')->fetchAll(PDO::FETCH_COLUMN) as $cl)
    $cron->prepare("INSERT INTO ai_tro_reglages (client_id, cle, val, secret, maj) VALUES (?, 'rapports', ?, 0, ?)")->execute([(int) $cl, $jamais, tr_maintenant()]);
$cron->prepare("INSERT INTO ai_tro_missions (client_id, parent_id, genre, titre, consigne, statut, battement, essais, personne_id, cree, maj) VALUES (2, 1, 'sousagent', 'sous-agent du client 2', 'rien', 'lance', '2000-01-01 00:00:00', 0, ?, ?, ?)")
    ->execute([$p2, tr_maintenant(), tr_maintenant()]);
$mCron = (int) $cron->lastInsertId();
$cron->exec("CREATE TRIGGER panne_du_client_2 BEFORE UPDATE ON ai_tro_missions WHEN OLD.client_id = 2 BEGIN SELECT RAISE(ABORT, 'disque du client 2 illisible'); END");
$cron = null;
file_put_contents("$tmp/config-cron.php", '<?php return ' . var_export(['dsn' => "sqlite:$tmp/cron.sqlite", 'user' => '', 'pass' => '', 'donnees' => $don], true) . ";\n");
@unlink("$don/clients/2/journaux/rapports.log");
putenv("TROOPER_CONFIG=$tmp/config-cron.php");
[$cc, $sortieCron, $ec] = $cli('worker.php', ['rapports']);
[$cw, $ow, $ew] = $cli('worker.php', [(string) $mCron]);
putenv("TROOPER_CONFIG=$tmp/config-panne.php");   // la base de la tâche 4 : la liste des clients elle-même est illisible
[$ca, $oa, $ea] = $cli('worker.php', ['rapports']);
[$ct, $ot, $et] = $cli('worker.php', ['rapports', '2']);
putenv("TROOPER_CONFIG=$tmp/config.php");
ok('cron : le client 2 en panne n\'arrête pas le 1', str_contains($sortieCron, 'client 1 : rapports'));
// Un processus par client (lot 3, tâche 7) : au journal de la plateforme (la sortie du cron), une ligne neutre pour le 2 et
// le passage à 0 ; sa cause et le texte de PDO (son error_log) dans SON journal seulement.
ok('… ni les suivants ; au journal de la plateforme, le 2 en une ligne neutre « client 2 : en panne » (ni sa cause ni le texte de PDO), sortie 0, aucune trace',
    $cc === 0 && str_contains($sortieCron, 'client 3 : rapports') && str_contains($sortieCron, 'client 4 : rapports') && preg_match('/^client 2 : en panne$/m', $sortieCron) === 1
    && !str_contains($sortieCron . $ec, 'base de données indisponible') && !str_contains($sortieCron . $ec, 'SQLSTATE') && !str_contains($sortieCron . $ec, 'disque du client 2')
    && !str_contains($sortieCron . $ec, 'Stack trace') && !str_contains($sortieCron . $ec, 'Uncaught'), "$cc\n$sortieCron\n$ec");
$jc2 = (string) @file_get_contents("$don/clients/2/journaux/rapports.log");
ok('… et l\'échec est écrit dans le journal du client 2 (« client 2 : base de données indisponible », le texte de PDO sans secret), pas dans celui du 1',
    str_contains($jc2, 'client 2 : en panne') && str_contains($jc2, 'client 2 : base de données indisponible') && str_contains($jc2, 'disque du client 2 illisible')
    && !str_contains((string) @file_get_contents("$don/clients/1/journaux/rapports.log"), 'client 2'), $jc2);
ok('worker.php <mission> : la base refuse l\'écriture hors du try du sous-agent : une ligne claire, sortie 1, jamais la trace', $cw === 1 && $ow === ''
    && str_contains($ew, 'base de données indisponible') && !str_contains($ew, 'Stack trace') && !str_contains($ew, 'Uncaught'), "$cw $ow $ew");
ok('worker.php rapports, la liste des clients illisible : « base de données indisponible », sortie 1, sans trace (le détail au journal du serveur)', $ca === 1 && $oa === ''
    && preg_match('/^base de données indisponible$/m', $ea) && !str_contains($ea, 'Stack trace') && !str_contains($ea, 'Uncaught'), "$ca $oa $ea");
ok('worker.php rapports 2, la base en panne : la ligne claire, et la vraie cause écrite au journal du serveur (error_log)', $ct === 1
    && str_contains($et, 'client 2 : base de données indisponible') && str_contains($et, 'JSON'), "$ct $et");
$sansClient = $mission(0);
$cli('worker.php', [(string) $sansClient]);
ok('mission sans client : erreur', tr_val_brut('SELECT statut FROM ai_tro_missions WHERE id = ?', [$sansClient]) === 'erreur');

// 7. chez chaque client : rien d'un client ne passe au suivant (la personne, la transaction), et la boucle tient
tr_client_fixer(1);
$dir1 = tr_dirigeant();
tr_moi_poser($dir1);
[$faits] = tr_chez_chaque_client(function () { if (tr_client() === 1) tr_moi_poser(tr_dirigeant()); return tr_moi()['id'] . '/' . tr_dirigeant()['id']; });
ok('chez chaque client : la personne d\'un client (tr_moi) ne passe pas au suivant, et celle d\'avant revient ensuite', count($faits) === 4
    && !array_filter($faits, fn($l) => !preg_match('/^client \d+ : (\d+)\/\1$/', $l)) && (int) (($GLOBALS['TR_MOI'] ?? [])['id'] ?? 0) === (int) $dir1['id'], json_encode($faits));
tr_moi_poser(null);
$titre = fn(string $t): int => (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_memoire WHERE titre = ?', [$t]);
[$faits, $pannes] = tr_chez_chaque_client(function () {
    if (tr_client() === 2) { tr_pdo()->beginTransaction(); tr_inserer('ai_tro_memoire', ['genre' => 'idee', 'titre' => 'ouverte et oubliée chez 2', 'cree' => tr_maintenant()]); return 'rendu sans valider'; }
    tr_inserer('ai_tro_memoire', ['genre' => 'idee', 'titre' => 'écrite après, chez ' . tr_client(), 'cree' => tr_maintenant()]);
    return 'fait';
});
$encore = tr_pdo()->inTransaction();
if ($encore) tr_pdo()->rollBack();
ok('une transaction laissée ouverte par un travail qui a rendu normalement : annulée et dite comme un échec ; les suivants écrivent hors d\'elle',
    !$encore && $pannes === ['client 2 : échec : transaction laissée ouverte, annulée'] && $faits === ['client 1 : fait', 'client 3 : fait', 'client 4 : fait']
    && $titre('ouverte et oubliée chez 2') === 0 && $titre('écrite après, chez 3') === 1 && $titre('écrite après, chez 4') === 1, json_encode([$encore, $faits, $pannes]));
$perdu = false;
ini_set('error_log', "$tmp/annulation.log");
try {
    [$faits, $pannes] = tr_chez_chaque_client(function () {
        // la base ne sait plus annuler (comme une connexion perdue) : PDO croit à une transaction que SQLite n'a plus
        if (tr_client() === 2) { tr_pdo()->beginTransaction(); tr_pdo()->exec('COMMIT'); throw new RuntimeException('connexion perdue'); }
        return 'fait ' . tr_val('SELECT COUNT(*) FROM ai_tro_memoire WHERE client_id = ?', [tr_client()]);
    });
} catch (Throwable $e) { $perdu = true; $faits = []; $pannes = [get_class($e) . ' : ' . $e->getMessage()]; }
ini_restore('error_log');
if (tr_pdo()->inTransaction()) { tr_pdo()->exec('BEGIN'); tr_pdo()->rollBack(); }   // le test d'avant la tâche 6 : remettre la connexion d'aplomb
$annulation = (string) @file_get_contents("$tmp/annulation.log");
ok('l\'annulation elle-même en panne : dite, la boucle continue (connexion rouverte) pour les clients suivants', !$perdu && $pannes === ['client 2 : échec : connexion perdue']
    && count($faits) === 3 && str_starts_with($faits[1], 'client 3 : fait ') && !tr_pdo()->inTransaction() && tr_client() === 1
    && str_contains($annulation, 'annulation impossible') && str_contains($annulation, 'connexion rouverte'), json_encode([$faits, $pannes]) . ' ' . $annulation);
// Ménage du lot 2 : l'annulation dit ce qu'elle a fait (« annulée », ou la connexion rouverte quand elle n'a pas pu), et
// son journal dit d'où elle vient (la boucle et son client, un sous-agent, une tâche), plus « chaque client » partout.
ini_set('error_log', "$tmp/annulation-origine.log");
tr_pdo()->beginTransaction();
$annulee = tr_transaction_annuler('worker #7');
tr_pdo()->beginTransaction(); tr_pdo()->exec('COMMIT');   // PDO croit à une transaction que SQLite n'a plus
$rouverte = tr_transaction_annuler('worker #7');
$aucune = tr_transaction_annuler('worker #7');
[$faits, $pannes] = tr_chez_chaque_client(function () {
    if (tr_client() === 2) { tr_pdo()->beginTransaction(); tr_pdo()->exec('COMMIT'); return 'rendu, sa transaction plus annulable'; }
    return 'fait';
});
ini_restore('error_log');
$origine = (string) @file_get_contents("$tmp/annulation-origine.log");
ok('tr_transaction_annuler : « annulée », ou « annulation impossible, connexion rouverte » ; null sans transaction ; le journal nomme le sous-agent, jamais « chaque client »',
    $annulee === 'annulée' && $rouverte === 'annulation impossible, connexion rouverte' && $aucune === null && !tr_pdo()->inTransaction()
    && str_contains($origine, 'trooper worker #7 : annulation impossible') && !str_contains($origine, 'trooper chaque client :'), json_encode([$annulee, $rouverte, $aucune]) . ' ' . $origine);
ok('… chez chaque client, une transaction laissée ouverte qui ne s\'annule plus est dite telle (connexion rouverte, pas « annulée »), son client nommé au journal',
    $pannes === ['client 2 : échec : transaction laissée ouverte, annulation impossible, connexion rouverte'] && count($faits) === 3
    && str_contains($origine, 'trooper chaque client, client 2 : annulation impossible'), json_encode([$faits, $pannes]) . ' ' . $origine);
// L'échec de tr_client_fixer dans la boucle (le client 3, suspendu entre la liste des clients et son tour) : dans le
// journal du client 3, jamais dans celui d'un autre (décision P1).
foreach (glob("$don/clients/*/journaux/essai.log") ?: [] as $f) unlink($f);
[$faits, $pannes] = tr_chez_chaque_client(function () use ($statut) { if (tr_client() === 1) $statut(3, 'suspendu'); return 'fait'; }, 'essai.log');
$statut(3, 'actif');
$essais = array_map(fn($f) => substr($f, strlen("$don/clients/")), glob("$don/clients/*/journaux/essai.log") ?: []);
ok('l\'échec de tr_client_fixer dans la boucle (le 3 suspendu pendant le tour du 1) : dit, et écrit dans le journal du 3, dans aucun autre',
    $pannes === ['client 3 : client absent ou suspendu'] && $essais === ['3/journaux/essai.log']
    && str_contains((string) @file_get_contents("$don/clients/3/journaux/essai.log"), 'client 3 : client absent ou suspendu'), json_encode([$pannes, $essais]));
ini_set('error_log', "$tmp/erreurs.log");
[$faits, $pannes] = tr_chez_chaque_client(fn() => tr_client() === 2 ? throw new PDOException('SQLSTATE[HY000] [2002] Connection refused, token=sk-ant-api03-secretdu2secretdu2') : 'fait');
ini_restore('error_log');
$erreurs = (string) @file_get_contents("$tmp/erreurs.log");
ok('une panne de la base chez le 2 : « client 2 : base de données indisponible » ; son texte au journal du serveur, sans secret', $pannes === ['client 2 : base de données indisponible']
    && count($faits) === 3 && str_contains($erreurs, 'Connection refused') && !str_contains($erreurs, 'secretdu2'), json_encode($pannes) . ' ' . $erreurs);

// 8. les refus de client.php ne répètent rien et disent la même chose pour tout statut
$statut(3, 'en_pause');
$m4 = ''; try { tr_client_cli('client-3'); } catch (InvalidArgumentException $e) { $m4 = $e->getMessage(); }
$statut(3, 'actif');
ok('tr_client_cli : un client ni actif (en pause, suspendu…) : « client absent ou suspendu », jamais « suspendu » seul', str_contains($m4, 'client absent ou suspendu') && str_contains($m4, 'client-3'), $m4);
$m5 = ''; try { tr_plateforme_reglage_ecrire('sk-ant-api03-collee-a-la-place-du-nom', 'x'); } catch (InvalidArgumentException $e) { $m5 = $e->getMessage(); }
ok('tr_plateforme_reglage_ecrire : une clé qui n\'est pas de la plateforme, sans répéter son nom', $m5 === 'clé inconnue de la plateforme', $m5);

// 9. un enfant de mission n'existe que sous un parent de son client (jamais une ligne à la personne 0)
tr_client_fixer(1);
$parent1 = tr_mission_parent('groupe', 'Parent du client 1 (tâche 6)', '', null);
tr_client_fixer(2);
$vole = $refus(fn() => tr_mission_enfant($parent1, 'sousagent', 'enfant chez le 2 d\'un parent du 1', ''), LogicException::class, 'mission parente');
tr_client_fixer(1);
$orphelin = $refus(fn() => tr_mission_enfant(999999, 'sousagent', 'enfant d\'un parent absent', ''), LogicException::class, 'mission parente');
tr_q('UPDATE ai_tro_missions SET statut = ? WHERE id = ? AND client_id = ?', ['arrete', $parent1, tr_client()]);
ok('tr_mission_enfant : un parent absent, ou d\'un autre client : refusé, aucune ligne (ni à la personne 0)', $vole && $orphelin
    && !(int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_missions WHERE titre IN ('enfant chez le 2 d''un parent du 1', 'enfant d''un parent absent')"));

// 10. le flux de parler.php et la révision d'un poste ne racontent pas une panne (L2-R16)
// Une copie de la base où ai_tro_questions est une vue : on ne peut pas y écrire, et sa colonne parole casse à la lecture.
tr_pdo()->exec("VACUUM INTO '$tmp/questions.sqlite'");
$qb = new PDO("sqlite:$tmp/questions.sqlite", '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$qb->exec('ALTER TABLE ai_tro_questions RENAME TO ai_tro_questions_vraie');
// une réponse du recruteur chez le client 1 : la révision du poste la lit, donc lit sa parole, et casse avant tout appel à Claude
$qb->exec("INSERT INTO ai_tro_questions_vraie (client_id, texte, parole, statut, role) VALUES (1, 'qui recruter ?', 'un vendeur', 'repondu', 'recruteur')");
$colsQ = array_column($qb->query('PRAGMA table_info(ai_tro_questions_vraie)')->fetchAll(PDO::FETCH_ASSOC), 'name');
$qb->exec('CREATE VIEW ai_tro_questions AS SELECT ' . implode(', ', array_map(fn($x) => $x === 'parole' ? "json_extract('{', '\$') AS parole" : $x, $colsQ)) . ' FROM ai_tro_questions_vraie');
$qb = null;
file_put_contents("$tmp/config-questions.php", '<?php return ' . var_export(['dsn' => "sqlite:$tmp/questions.sqlite", 'user' => '', 'pass' => '', 'donnees' => $don], true) . ";\n");
putenv("TROOPER_CONFIG=$tmp/config-questions.php");
putenv('TROOPER_ANTHROPIC_URL=http://127.0.0.1:9');   // rien ne doit partir chez Claude ; s'il le fallait, nulle part
$sq = tr_test_serveur(dirname(__DIR__) . '/public', 18953, $tmp);
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv('TROOPER_ANTHROPIC_URL');
$flux = function (string $base, array $corps, string $cookie, bool $porte = false): string {
    $ch = curl_init("$base/api/parler.php");
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($corps), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1', "Cookie: $cookie"]] + ($porte ? [CURLOPT_USERPWD => 'trooper:porte'] : []));
    return (string) curl_exec($ch);
};
$erreurFlux = fn(string $corps): ?array => preg_match('/^event: erreur\ndata: (.+)$/m', $corps, $m) ? json_decode($m[1], true) : null;
$corpsQ = $flux($sq['url'], ['texte' => 'bonjour'], $cookie1);
ok('parler.php, la base en panne : l\'événement erreur dit « base de données indisponible », sans le texte de PDO', ($erreurFlux($corpsQ)['message'] ?? '') === 'base de données indisponible'
    && !str_contains($corpsQ, 'SQLSTATE') && !str_contains($corpsQ, 'view'), mb_substr(trim($corpsQ), -400));
$chA = curl_init($sq['url'] . '/api/admin.php');
curl_setopt_array($chA, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['op' => 'reviser', 'poste' => 'recruteur']), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1', "Cookie: $cookie1"]]);
$rA = (string) curl_exec($chA); $cA = (int) curl_getinfo($chA, CURLINFO_RESPONSE_CODE); curl_close($chA);
ok('admin.php, réviser un poste, la base en panne : 503 « base de données indisponible » (tr_api), jamais un 502 avec le texte de PDO', $cA === 503
    && (json_decode($rA, true)['erreur'] ?? '') === 'base de données indisponible' && !str_contains($rA, 'SQLSTATE'), "$cA $rA");
usleep(200000);
$logQ = (string) @file_get_contents($sq['log']);
ok('… le détail est au journal du serveur', str_contains($logQ, 'trooper parler : PDOException') && str_contains($logQ, 'trooper: PDOException'), mb_substr($logQ, -600));
tr_test_arreter($sq);
// une panne qui n'est pas la base (la photo ne peut pas être rangée) : « erreur du serveur », jamais son message ; un refus voulu garde le sien
tr_client_fixer(2);
@rmdir(tr_donnees() . '/photos');
file_put_contents(tr_donnees() . '/photos', 'un fichier à la place du dossier des photos');
$corpsP = $flux("http://127.0.0.1:$ps", ['texte' => 'est-ce bien cuit ?', 'photo' => $jpeg], $cookie2, true);
$corpsI = $flux("http://127.0.0.1:$ps", ['texte' => 'et celle-ci ?', 'photo' => 'data:image/gif;base64,R0lGODlhAQABAAAAACw='], $cookie2, true);
unlink(tr_donnees() . '/photos');
tr_client_fixer(1);
usleep(200000);
$logP = (string) @file_get_contents("$tmp/faux_porte-$ps.log");
ok('parler.php, une panne du serveur : « erreur du serveur », sans son message ni son chemin (la cause, la photo non rangée, au journal du serveur)',
    ($erreurFlux($corpsP)['message'] ?? '') === 'erreur du serveur' && !str_contains($corpsP, 'photo non enregistrée') && !str_contains($corpsP, $tmp)
    && str_contains($logP, 'trooper parler : RuntimeException : photo non enregistrée'), mb_substr(trim($corpsP), -400) . ' / ' . mb_substr($logP, -300));
ok('… un refus voulu (photo illisible) garde son message', str_contains((string) ($erreurFlux($corpsI)['message'] ?? ''), 'photo illisible'), mb_substr(trim($corpsI), -400));

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
