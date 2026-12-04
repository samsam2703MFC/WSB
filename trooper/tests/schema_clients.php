<?php
// ============================================================================
//  Trooper — le schéma des clients (lot 2, tâche 1) : client_id sur chaque table d'un client, les index uniques avec le
//  client, une base du lot 1 (tests/fixtures/schema_lot1.php) passée au client 1, une base neuve sans client. SQLite
//  temporaire.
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
ok('TR_SCHEMA_VERSION = 10', TR_SCHEMA_VERSION === 10);
ok('les 18 tables du lot 1, les sociétés et les magasins sont des tables de client (20)', count($duLot1) === 18 && count(TR_TABLES_CLIENT) === 20
    && !array_diff([...$duLot1, 'ai_tro_societes', 'ai_tro_magasins'], TR_TABLES_CLIENT));
ok('TR_TABLES_PLATEFORME = [ai_tro_clients]', TR_TABLES_PLATEFORME === ['ai_tro_clients']);
ok('chaque table créée est d\'un client ou de la plateforme, jamais des deux', count($toutes) === 21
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
ok('la version du schéma (10) est celle de la base : client 0, une seule ligne', tr_tous_brut("SELECT client_id, val FROM ai_tro_reglages WHERE cle = 'schema.version'")
    == [['client_id' => 0, 'val' => '10']]);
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
ok('la version 10, au client 0', $neuve->query("SELECT client_id, val FROM ai_tro_reglages WHERE cle = 'schema.version'")->fetchAll() == [['client_id' => 0, 'val' => '10']]);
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

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
