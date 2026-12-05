<?php
// ============================================================================
//  Trooper — le schéma des clients (lot 2, tâche 1) : client_id sur chaque table d'un client, les index uniques avec le
//  client, une base du lot 1 (tests/fixtures/schema_lot1.php) passée au client 1, une base neuve sans client ; le
//  dirigeant de chaque client, une vraie personne, qui reprend les lignes de la personne 0 (tâche 5). SQLite temporaire.
//      php trooper/tests/schema_clients.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';
require __DIR__ . '/fixtures/schema_lot1.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " : $detail" : '') . "\n"; }
}
$tmp = tr_test_config('schema_clients', false);   // sans client créé : la base du lot 1 d'abord
$ouvrir = fn(string $fichier): PDO => new PDO("sqlite:$fichier", '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$quand = '2026-12-01 10:00:00';

// Une base du lot 1, avant que Trooper ne l'ouvre : une mémoire, des réglages (dont une clé de la plateforme), une
// personne, une règle, une connexion.
$lot1 = $ouvrir("$tmp/t.sqlite");
tr_lot1_base($lot1);
$lot1->exec("INSERT INTO ai_tro_memoire (genre, titre, cree) VALUES ('idee', 'une idée du lot 1', '$quand')");
$lot1->exec("INSERT INTO ai_tro_reglages (cle, val, secret, maj) VALUES ('langue', 'fr-BE', 0, '$quand')");
$lot1->exec("INSERT INTO ai_tro_reglages (cle, val, secret, maj) VALUES ('anthropic.espace', 'espace-du-lot-1', 0, '$quand')");
$lot1->exec("INSERT INTO ai_tro_personnes (nom, telephone, profil, cree) VALUES ('Personne du lot 1', '32470000009', 'pdg', '$quand')");
$lot1->exec("INSERT INTO ai_tro_regles (type, cle, texte, maj) VALUES ('caractere', 'ton', 'Un ton sec.', '$quand')");
$lot1->exec("INSERT INTO ai_tro_connexions (type, url, maj) VALUES ('cockpit', 'https://cockpit.exemple.test/api', '$quand')");
$lot1 = null;

// Le premier appel ouvre la base (tr_pdo) et la fait passer au schéma d'aujourd'hui (tr_schema_a_jour).
require dirname(__DIR__) . '/src/tout.php';

/** Les colonnes d'une table : nom => [notnull, valeur par défaut]. */
$colonnes = function (string $t, ?PDO $pdo = null): array {
    $r = [];
    foreach (($pdo ?? tr_pdo())->query("PRAGMA table_info($t)")->fetchAll(PDO::FETCH_ASSOC) as $c) $r[$c['name']] = [(int) $c['notnull'], $c['dflt_value']];
    return $r;
};
/** Les index d'une table : nom => [unique, colonnes dans l'ordre]. */
$index = function (string $t, ?PDO $pdo = null): array {
    $pdo ??= tr_pdo(); $r = [];
    foreach ($pdo->query("PRAGMA index_list($t)")->fetchAll(PDO::FETCH_ASSOC) as $i)
        $r[$i['name']] = [(int) $i['unique'], array_column($pdo->query("PRAGMA index_info('{$i['name']}')")->fetchAll(PDO::FETCH_ASSOC), 'name')];
    return $r;
};
$uniquesDe = fn(string $t, ?PDO $pdo = null): array => array_values(array_map(fn($i) => $i[1], array_filter($index($t, $pdo), fn($i) => $i[0] === 1)));
$nomsIndex = fn(?PDO $pdo = null): array => array_column(($pdo ?? tr_pdo())->query("SELECT name FROM sqlite_master WHERE type = 'index'")->fetchAll(PDO::FETCH_ASSOC), 'name');
$refus = function (callable $f): bool { try { $f(); return false; } catch (PDOException $e) { return (string) $e->getCode() === '23000'; } };

// Ce que le schéma doit avoir : les index uniques avec le client, et ceux du lot 1 qui doivent avoir disparu.
$uniques = ['ai_tro_reglages' => ['client_id', 'cle'], 'ai_tro_regles' => ['client_id', 'type', 'cle'], 'ai_tro_depots' => ['client_id', 'nom_complet'],
    'ai_tro_api' => ['client_id', 'nom'], 'ai_tro_dossier' => ['client_id', 'chapitre'], 'ai_tro_personnes' => ['client_id', 'telephone'],
    'ai_tro_connexions' => ['client_id', 'type', 'nom']];
$anciens = ['ai_tro_regles_cle', 'ai_tro_depots_nom', 'ai_tro_api_nom', 'ai_tro_dossier_ch', 'ai_tro_personnes_tel', 'ai_tro_connexions_type'];

echo "Les tables\n";
preg_match_all('/CREATE TABLE IF NOT EXISTS (ai_tro_\w+)/', implode("\n", TR_LOT1_TABLES), $m);
$duLot1 = $m[1];
preg_match_all('/CREATE TABLE IF NOT EXISTS (ai_tro_\w+)/', implode("\n", TR_TABLES), $m);
$toutes = $m[1];
ok('TR_SCHEMA_VERSION = 15 (lot 3 : la connexion par code SMS, 12 ; la consommation par client, 13 ; la console de l\'exploitant, 14 ; lot 4 : les connexions de tous les types, 15)', TR_SCHEMA_VERSION === 15);
ok('les 18 tables du lot 1, les sociétés et les magasins sont des tables de client (20)', count($duLot1) === 18 && count(TR_TABLES_CLIENT) === 20
    && !array_diff([...$duLot1, 'ai_tro_societes', 'ai_tro_magasins'], TR_TABLES_CLIENT));
ok('TR_TABLES_PLATEFORME = [ai_tro_clients, ai_tro_sms_codes, ai_tro_sms_freins, ai_tro_conso, les exploitants, leurs sessions, le journal support] (lot 3) ; ai_tro_conso et le journal support hors garde',
    TR_TABLES_PLATEFORME === ['ai_tro_clients', 'ai_tro_sms_codes', 'ai_tro_sms_freins', 'ai_tro_conso', 'ai_tro_exploitants', 'ai_tro_exploitant_sessions', 'ai_tro_journal_support']
    && TR_TABLES_HORS_GARDE === ['ai_tro_conso', 'ai_tro_journal_support']);
ok('chaque table créée est d\'un client ou de la plateforme, jamais des deux', count($toutes) === 27
    && !array_diff($toutes, [...TR_TABLES_CLIENT, ...TR_TABLES_PLATEFORME]) && !array_diff([...TR_TABLES_CLIENT, ...TR_TABLES_PLATEFORME], $toutes)
    && !array_intersect(TR_TABLES_CLIENT, TR_TABLES_PLATEFORME));

echo "Le passage d'une base du lot 1\n";
foreach (TR_TABLES_CLIENT as $t) ok("$t a client_id", isset($colonnes($t)['client_id']));
ok('ai_tro_clients (la plateforme) n\'a pas de client_id', !isset($colonnes('ai_tro_clients')['client_id']));
ok('passage du lot 1 : mémoire au client 1', tr_val_brut('SELECT client_id FROM ai_tro_memoire') == 1);
ok('le client 1 existe', tr_val_brut('SELECT nom FROM ai_tro_clients WHERE id = 1') === 'Client 1');
ok('un seul client, actif, slug client-1, en français, sans budget', tr_tous_brut('SELECT id, slug, statut, langue_defaut, budget_mois_eur FROM ai_tro_clients')
    == [['id' => 1, 'slug' => 'client-1', 'statut' => 'actif', 'langue_defaut' => 'fr', 'budget_mois_eur' => '0']]);
ok('les lignes du lot 1 sont gardées, au client 1', tr_val_brut("SELECT titre FROM ai_tro_memoire WHERE client_id = 1") === 'une idée du lot 1'
    && tr_val_brut("SELECT nom FROM ai_tro_personnes WHERE client_id = 1 AND telephone = '32470000009'") === 'Personne du lot 1'
    && tr_val_brut("SELECT texte FROM ai_tro_regles WHERE client_id = 1 AND type = 'caractere' AND cle = 'ton'") === 'Un ton sec.'
    && tr_val_brut("SELECT url FROM ai_tro_connexions WHERE client_id = 1 AND type = 'cockpit'") === 'https://cockpit.exemple.test/api');
ok('aucune ligne au client 0 hors des réglages', array_sum(array_map(fn($t) => (int) tr_val_brut("SELECT COUNT(*) FROM $t WHERE client_id <> 1"),
    array_diff(TR_TABLES_CLIENT, ['ai_tro_reglages']))) === 0);
ok('un réglage du lot 1 va au client 1', tr_tous_brut("SELECT client_id, val FROM ai_tro_reglages WHERE cle = 'langue'") == [['client_id' => 1, 'val' => 'fr-BE']]);
ok('une clé de la plateforme va au client 0', tr_tous_brut("SELECT client_id, val FROM ai_tro_reglages WHERE cle = 'anthropic.espace'")
    == [['client_id' => 0, 'val' => 'espace-du-lot-1']]);
ok('la version du schéma (15) est celle de la base : client 0, une seule ligne', tr_tous_brut("SELECT client_id, val FROM ai_tro_reglages WHERE cle = 'schema.version'")
    == [['client_id' => 0, 'val' => '15']]);
$lot1Pdg = (int) tr_val_brut("SELECT id FROM ai_tro_personnes WHERE client_id = 1 AND nom = 'Personne du lot 1'");
ok('le PDG du lot 1 (une personne de profil pdg) est le dirigeant du client 1 : aucun « Dirigeant » de plus', $lot1Pdg > 0
    && (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_personnes WHERE client_id = 1 AND nom = 'Dirigeant'") === 0);
ok('la mémoire du lot 1 (à la personne 0) passe à lui', (int) tr_val_brut("SELECT personne_id FROM ai_tro_memoire WHERE titre = 'une idée du lot 1'") === $lot1Pdg);
ok('les index uniques du lot 1 sont retirés', !array_intersect($anciens, $nomsIndex()), implode(', ', array_intersect($anciens, $nomsIndex())));
foreach ($uniques as $t => $cols) ok("$t : un seul index unique, (" . implode(', ', $cols) . ')', $uniquesDe($t) === [$cols], json_encode($uniquesDe($t)));
ok('ai_tro_clients : slug unique', $uniquesDe('ai_tro_clients') === [['slug']], json_encode($uniquesDe('ai_tro_clients')));
foreach (array_diff(TR_TABLES_CLIENT, array_keys($uniques)) as $t) ok("$t : un index (client_id)", in_array(['client_id'], array_column($index($t), 1), true));

tr_inserer_brut('ai_tro_personnes', ['client_id' => 1, 'nom' => 'A', 'telephone' => '32470000001', 'profil' => 'pdg']);
tr_inserer_brut('ai_tro_personnes', ['client_id' => 2, 'nom' => 'B', 'telephone' => '32470000001', 'profil' => 'pdg']);
ok('même téléphone dans deux clients', (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_personnes WHERE telephone = '32470000001'") === 2);
$lev = null; try { tr_inserer_brut('ai_tro_personnes', ['client_id' => 2, 'nom' => 'C', 'telephone' => '32470000009', 'profil' => 'pdg']); } catch (Throwable $e) { $lev = $e->getMessage(); }
ok('base passée : le téléphone d\'une personne du lot 1 est admis dans un autre client', $lev === null, (string) $lev);
ok('le même téléphone deux fois dans un client : refusé', $refus(fn() => tr_inserer_brut('ai_tro_personnes', ['client_id' => 2, 'nom' => 'D', 'telephone' => '32470000009', 'profil' => 'pdg'])));
$lev = null; try {
    tr_inserer_brut('ai_tro_regles', ['client_id' => 2, 'type' => 'caractere', 'cle' => 'ton', 'texte' => 'Un autre ton.']);
    tr_inserer_brut('ai_tro_connexions', ['client_id' => 2, 'type' => 'cockpit', 'url' => 'https://autre.exemple.test/api']);
    tr_inserer_brut('ai_tro_reglages', ['client_id' => 2, 'cle' => 'langue', 'val' => 'nl-BE', 'secret' => 0]);
} catch (Throwable $e) { $lev = $e->getMessage(); }
ok('la même règle, la même connexion, le même réglage dans un autre client : admis', $lev === null, (string) $lev);
ok('le même réglage deux fois dans un client : refusé', $refus(fn() => tr_inserer_brut('ai_tro_reglages', ['client_id' => 2, 'cle' => 'langue', 'val' => 'x', 'secret' => 0])));
ok('base passée (SQLite) : une ligne sans client va au client 0, jamais au client 1',
    tr_inserer_brut('ai_tro_memoire', ['genre' => 'idee', 'titre' => 'sans client']) > 0
    && tr_val_brut("SELECT client_id FROM ai_tro_memoire WHERE titre = 'sans client'") == 0);

// Les réglages avec la clé (client_id, cle) (L2-R2) : ceux du client courant, le client 1 de la base passée.
tr_client_fixer(1);
tr_reglage_ecrire('langue', 'fr-FR');
ok('tr_reglage_ecrire : la ligne du client met à jour la sienne, pas celle d\'un autre client', tr_reglage('langue') === 'fr-FR'
    && tr_tous_brut("SELECT client_id, val FROM ai_tro_reglages WHERE cle = 'langue' ORDER BY client_id") == [['client_id' => 1, 'val' => 'fr-FR'], ['client_id' => 2, 'val' => 'nl-BE']]);
tr_reglage_ecrire('essai.cle', 'v1'); tr_reglage_ecrire('essai.cle', 'v2');
ok('tr_reglage_ecrire : une clé neuve, puis réécrite (une seule ligne)', tr_reglage('essai.cle') === 'v2' && (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_reglages WHERE cle = 'essai.cle'") === 1);
tr_reglage_ecrire('langue', null);
ok('tr_reglage_ecrire(null) n\'efface que la ligne du client', tr_tous_brut("SELECT client_id FROM ai_tro_reglages WHERE cle = 'langue'") == [['client_id' => 2]]);

$avant = [tr_tous_brut('SELECT * FROM ai_tro_clients'), (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_reglages'), $nomsIndex()];
$lev = null; try { tr_schema_clients(tr_pdo()); } catch (Throwable $e) { $lev = $e->getMessage(); }
ok('tr_schema_clients rejoué : rien ne bouge', $lev === null && $avant === [tr_tous_brut('SELECT * FROM ai_tro_clients'), (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_reglages'), $nomsIndex()], (string) $lev);

echo "Les requêtes sans garde (la famille *_brut)\n";
ok('tr_q_brut rend une requête préparée', tr_q_brut('SELECT 1') instanceof PDOStatement);
ok('tr_un_brut : une ligne, ou null', tr_un_brut('SELECT nom FROM ai_tro_clients WHERE id = ?', [1]) === ['nom' => 'Client 1'] && tr_un_brut('SELECT nom FROM ai_tro_clients WHERE id = ?', [99]) === null);
ok('tr_val_brut : une valeur, ou null', tr_val_brut('SELECT slug FROM ai_tro_clients WHERE id = ?', [1]) === 'client-1' && tr_val_brut('SELECT slug FROM ai_tro_clients WHERE id = 99') === null);
ok('tr_tous_brut : toutes les lignes', tr_tous_brut('SELECT id FROM ai_tro_clients') == [['id' => 1]]);
ok('tr_inserer_brut rend l\'identifiant', ($id = tr_inserer_brut('ai_tro_societes', ['client_id' => 1, 'nom' => 'Société', 'genre' => 'reseau'])) > 0
    && tr_val_brut('SELECT nom FROM ai_tro_societes WHERE id = ?', [$id]) === 'Société');

echo "Une base neuve\n";
$neuve = $ouvrir("$tmp/neuve.sqlite");
tr_schema_a_jour($neuve);
$sansClient = array_filter(TR_TABLES_CLIENT, fn($t) => ($colonnes($t, $neuve)['client_id'] ?? null) !== [1, null]);
ok('client_id sur chaque table d\'un client, NOT NULL et sans valeur par défaut', !$sansClient, implode(', ', $sansClient));
ok('aucun client', (int) $neuve->query('SELECT COUNT(*) FROM ai_tro_clients')->fetchColumn() === 0);
foreach ($uniques as $t => $cols) ok("$t : l'index unique avec le client, directement", $uniquesDe($t, $neuve) === [$cols], json_encode($uniquesDe($t, $neuve)));
ok('aucun index du lot 1', !array_intersect($anciens, $nomsIndex($neuve)));
ok('la version 15, au client 0', $neuve->query("SELECT client_id, val FROM ai_tro_reglages WHERE cle = 'schema.version'")->fetchAll() == [['client_id' => 0, 'val' => '15']]);
ok('une base neuve : aucune personne (le dirigeant vient avec le client)', (int) $neuve->query('SELECT COUNT(*) FROM ai_tro_personnes')->fetchColumn() === 0);
$ins = $neuve->prepare('INSERT INTO ai_tro_personnes (client_id, nom, telephone, profil) VALUES (?,?,?,?)');
$ins->execute([1, 'A', '32470000001', 'pdg']); $ins->execute([2, 'B', '32470000001', 'pdg']);
ok('même téléphone dans deux clients', (int) $neuve->query('SELECT COUNT(*) FROM ai_tro_personnes')->fetchColumn() === 2);
ok('une ligne sans client est refusée', $refus(fn() => $neuve->exec("INSERT INTO ai_tro_memoire (genre, titre) VALUES ('idee', 'sans client')")));
$neuve = null;

echo "Une base du lot 1 vide\n";
$vide = $ouvrir("$tmp/vide.sqlite");
tr_lot1_base($vide);
tr_schema_a_jour($vide);
ok('sans ligne du lot 1, pas de client 1', (int) $vide->query('SELECT COUNT(*) FROM ai_tro_clients')->fetchColumn() === 0);
ok('ses réglages ont la clé (client_id, cle)', $uniquesDe('ai_tro_reglages', $vide) === [['client_id', 'cle']]);
$vide = null;

echo "Le dirigeant est une personne (lot 2, tâche 5)\n";
// Une base du lot 1 sans personne pdg : le réglage acces.pdg donne le téléphone du dirigeant créé ; l'histoire d'avant
// (la personne 0 : conversation, question, action, mission, mémoire) passe à lui.
$d = $ouvrir("$tmp/dirigeant.sqlite");
tr_lot1_base($d);
$d->exec("INSERT INTO ai_tro_reglages (cle, val, secret, maj) VALUES ('acces.pdg', '0470 00 00 55, +32470000057', 0, '$quand')");
$d->exec("INSERT INTO ai_tro_personnes (nom, telephone, profil, cree) VALUES ('Un consultant', '+32470000056', 'consultant', '$quand')");
foreach (['ai_tro_conversations' => "(type, cree) VALUES ('troop', '$quand')", 'ai_tro_questions' => "(texte, cree) VALUES ('question de la porte', '$quand')",
    'ai_tro_actions' => "(genre, titre, statut, cree) VALUES ('sms', 'un SMS', 'fait', '$quand')", 'ai_tro_missions' => "(genre, titre, statut, cree) VALUES ('mission', 'une mission', 'fini', '$quand')",
    'ai_tro_memoire' => "(genre, titre, cree) VALUES ('idee', 'une idée de la porte', '$quand')"] as $t => $v) $d->exec("INSERT INTO $t $v");
$d->exec("INSERT INTO ai_tro_questions (texte, personne_id, cree) VALUES ('question du consultant', 1, '$quand')");
tr_schema_a_jour($d);
$dir1 = $d->query("SELECT id, nom, telephone, profil, actif FROM ai_tro_personnes WHERE client_id = 1 AND profil = 'pdg'")->fetchAll();
ok('sans pdg au lot 1 : un « Dirigeant » créé, profil pdg, actif, au premier numéro de acces.pdg', count($dir1) === 1 && $dir1[0]['nom'] === 'Dirigeant'
    && $dir1[0]['telephone'] === '+32470000055' && (int) $dir1[0]['actif'] === 1, json_encode($dir1));
$aZero = fn(int $c): int => array_sum(array_map(fn($t) => (int) $d->query("SELECT COUNT(*) FROM $t WHERE client_id = $c AND personne_id = 0")->fetchColumn(), TR_TABLES_PERSONNE));
$aLui = fn(int $c, int $p): int => array_sum(array_map(fn($t) => (int) $d->query("SELECT COUNT(*) FROM $t WHERE client_id = $c AND personne_id = $p")->fetchColumn(), TR_TABLES_PERSONNE));
ok('chaque ligne à la personne 0 (conversation, question, action, mission, mémoire) passe au dirigeant ; celle du consultant reste à lui', $aZero(1) === 0
    && $aLui(1, (int) $dir1[0]['id']) === 5 && (int) $d->query("SELECT personne_id FROM ai_tro_questions WHERE texte = 'question du consultant'")->fetchColumn() === 1);
// Un second client, arrivé sans dirigeant, avec des lignes à 0 et un acces.pdg déjà le numéro d'un des siens.
$d->exec("INSERT INTO ai_tro_clients (nom, slug, statut, cree, maj) VALUES ('Client 2', 'client-2', 'actif', '$quand', '$quand')");
$d->exec("INSERT INTO ai_tro_personnes (client_id, nom, telephone, profil, cree) VALUES (2, 'Consultant du 2', '+32470000056', 'consultant', '$quand')");
$d->exec("INSERT INTO ai_tro_reglages (client_id, cle, val, secret, maj) VALUES (2, 'acces.pdg', '+32470000056', 0, '$quand')");
$d->exec("INSERT INTO ai_tro_questions (client_id, texte, cree) VALUES (2, 'question du 2', '$quand')");
$d->exec("INSERT INTO ai_tro_memoire (client_id, genre, titre, cree) VALUES (2, 'idee', 'idée du 2', '$quand')");
tr_schema_dirigeants($d);
$dir2 = $d->query("SELECT id, nom, telephone FROM ai_tro_personnes WHERE client_id = 2 AND profil = 'pdg'")->fetchAll();
ok('deux clients : chacun son dirigeant ; un numéro déjà pris chez lui n\'est pas repris (sans téléphone)', count($dir2) === 1 && $dir2[0]['nom'] === 'Dirigeant'
    && $dir2[0]['telephone'] === '' && (int) $dir2[0]['id'] !== (int) $dir1[0]['id'], json_encode($dir2));
ok('… et ses lignes à 0 passent à SON dirigeant, pas à celui du client 1', $aZero(2) === 0 && $aLui(2, (int) $dir2[0]['id']) === 2 && $aLui(1, (int) $dir1[0]['id']) === 5);
$photo = fn(): array => [$d->query('SELECT id, client_id, nom, telephone, profil, actif FROM ai_tro_personnes ORDER BY id')->fetchAll(),
    array_map(fn($t) => $d->query("SELECT id, client_id, personne_id FROM $t ORDER BY id")->fetchAll(), TR_TABLES_PERSONNE)];
$avant = $photo();
tr_schema_dirigeants($d);
$d->exec("DELETE FROM ai_tro_reglages WHERE client_id = 0 AND cle = 'schema.version'");
tr_schema_a_jour($d);
ok('rejoué (tr_schema_dirigeants, puis tout le passage) : rien ne bouge, aucun dirigeant de plus', $photo() === $avant);
$d = null;

echo "La connexion par code SMS (lot 3, Task 1)\n";
// Une base d'avant (sessions de l'ERP : réalm, jetons, échéance en date locale ; personnes avec réalm et numéro de
// l'ERP) : les personnes perdent realm et erp_id et gagnent langue ; les sessions gardent leurs lignes, sans les colonnes
// de l'ERP, toutes closes (expire 0 : chacun entre une fois par code SMS) ; les tables du code SMS sont là.
$s = $ouvrir("$tmp/sms.sqlite");
tr_lot1_base($s);
$s->exec("INSERT INTO ai_tro_personnes (nom, telephone, profil, realm, erp_id, cree) VALUES ('Un consultant', '+32470000058', 'consultant', 'consultant', 'erp-58', '$quand')");
$s->exec("INSERT INTO ai_tro_sessions (personne_id, empreinte, realm, jeton, renouvellement, jeton_expire, expire, cree, vu)
    VALUES (1, '" . str_repeat('a', 64) . "', 'consultant', 'tr1:jeton', 'tr1:renouvellement', 0, '2027-01-01 10:00:00', '$quand', '$quand')");
$s->exec("INSERT INTO ai_tro_reglages (cle, val, secret, maj) VALUES ('connexion.echecs.0123456789abcdef', '2|1700000000', 0, '$quand')");
tr_schema_a_jour($s);
$cols = fn(string $t): array => array_column($s->query("PRAGMA table_info($t)")->fetchAll(), 'name');
ok('les personnes : plus de realm ni d\'erp_id, une langue (vide par défaut)', !array_intersect(['realm', 'erp_id'], $cols('ai_tro_personnes'))
    && in_array('langue', $cols('ai_tro_personnes'), true)
    && $s->query("SELECT langue FROM ai_tro_personnes WHERE telephone = '+32470000058'")->fetchColumn() === '', implode(', ', $cols('ai_tro_personnes')));
ok('les sessions : client, personne, empreinte, échéance (un instant), création, vue, l\'exploitant d\'un accès support (0 sinon) ; rien de l\'ERP',
    $cols('ai_tro_sessions') === ['id', 'client_id', 'personne_id', 'empreinte', 'expire', 'cree', 'vu', 'support'], implode(', ', $cols('ai_tro_sessions')));
$sess = $s->query('SELECT client_id, personne_id, empreinte, expire FROM ai_tro_sessions')->fetchAll();
ok('… la session d\'avant gardée, à son client, close (expire 0)', count($sess) === 1 && (int) $sess[0]['client_id'] === 1 && (int) $sess[0]['personne_id'] === 1
    && $sess[0]['empreinte'] === str_repeat('a', 64) && (int) $sess[0]['expire'] === 0, json_encode($sess));
ok('les tables du code SMS sont créées, à la plateforme', in_array('telephone', $cols('ai_tro_sms_codes'), true) && in_array('debut', $cols('ai_tro_sms_freins'), true)
    && in_array('ai_tro_sms_codes', TR_TABLES_PLATEFORME, true) && in_array('ai_tro_sms_freins', TR_TABLES_PLATEFORME, true));
$echecs = fn(): int => (int) $s->query("SELECT COUNT(*) FROM ai_tro_reglages WHERE cle LIKE 'connexion.echecs.%'")->fetchColumn();
ok('les échecs du mot de passe de l\'ERP (un lot 1 passé : au client 1) sont effacés', $echecs() === 0);
$s->exec("DELETE FROM ai_tro_reglages WHERE client_id = 0 AND cle = 'schema.version'");
$avantSms = [$cols('ai_tro_personnes'), $cols('ai_tro_sessions'), $s->query('SELECT * FROM ai_tro_sessions')->fetchAll()];
// Ceux d'une base du lot 2 : au client 0 ; le reste des réglages ne bouge pas.
$s->exec("INSERT INTO ai_tro_reglages (client_id, cle, val, secret, maj) VALUES (0, 'connexion.echecs.fedcba9876543210', '5|1700000000', 0, '$quand'),
    (0, 'connexion.echecsx', 'garde', 0, '$quand')");
$autres = $s->query("SELECT client_id, cle, val FROM ai_tro_reglages WHERE cle NOT LIKE 'connexion.echecs.%' AND cle <> 'schema.version' ORDER BY client_id, cle")->fetchAll();
tr_schema_a_jour($s);
ok('rejoué : rien ne bouge', [$cols('ai_tro_personnes'), $cols('ai_tro_sessions'), $s->query('SELECT * FROM ai_tro_sessions')->fetchAll()] === $avantSms);
ok('… les échecs d\'une base du lot 2 (au client 0) effacés, les autres réglages gardés', $echecs() === 0
    && $s->query("SELECT client_id, cle, val FROM ai_tro_reglages WHERE cle <> 'schema.version' ORDER BY client_id, cle")->fetchAll() === $autres);
$s = null;

echo "Un index unique qui ne se pose pas (revue finale du lot 2, M1)\n";
// Des doublons (client, clé naturelle) empêchent l'index unique : le passage échoue en le disant, la version du schéma
// n'est pas écrite (il repasse à la prochaine ouverture) ; une fois les doublons retirés, il passe.
$u = $ouvrir("$tmp/doublons.sqlite");
tr_schema_a_jour($u);
$u->exec('DROP INDEX ai_tro_dossier_client_ch');
$u->exec("INSERT INTO ai_tro_dossier (client_id, chapitre, titre) VALUES (1, 'marche', 'Le marché'), (1, 'marche', 'Le marché, bis'), (2, 'marche', 'Chez 2')");
$u->exec("DELETE FROM ai_tro_reglages WHERE client_id = 0 AND cle = 'schema.version'");
$journal = ini_get('error_log');
ini_set('error_log', "$tmp/m1.log");
$echec = null;
try { tr_schema_a_jour($u); } catch (Throwable $e) { $echec = $e; }
ini_set('error_log', (string) $journal);
$version = fn(): string|false => $u->query("SELECT val FROM ai_tro_reglages WHERE client_id = 0 AND cle = 'schema.version'")->fetchColumn();
ok('des doublons : le passage échoue (l\'index unique n\'est pas avalé)', $echec instanceof PDOException, $echec ? get_class($echec) . ' : ' . $echec->getMessage() : 'aucune exception');
ok('… la version du schéma n\'est pas écrite, l\'index absent', $version() === false && !in_array('ai_tro_dossier_client_ch', $nomsIndex($u), true));
ok('… et le journal nomme l\'index et la table', str_contains((string) @file_get_contents("$tmp/m1.log"), 'ai_tro_dossier_client_ch')
    && str_contains((string) @file_get_contents("$tmp/m1.log"), 'ai_tro_dossier'), (string) @file_get_contents("$tmp/m1.log"));
$u->exec("DELETE FROM ai_tro_dossier WHERE titre = 'Le marché, bis'");
tr_schema_a_jour($u);
ok('doublons retirés : le passage pose l\'index et la version', $version() === (string) TR_SCHEMA_VERSION && in_array('ai_tro_dossier_client_ch', $nomsIndex($u), true));
$u = null;

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
