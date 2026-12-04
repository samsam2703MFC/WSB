<?php
// ============================================================================
//  Trooper — chaque requête d'une table d'un client filtre par son client (revue finale du lot 2, M2 et M3). Un test
//  statique, sans base ni serveur, sur src/, public/api/ et bin/ (commentaires exclus) :
//   1. le SQL passe par src/base.php (tr_q et la famille *_brut) : aucun ->prepare(, ->query(, ->exec( ailleurs que
//      dans src/base.php et src/schema.php, sauf les deux cas connus, nommés plus bas ;
//   2. chaque table d'un client (TR_TABLES_CLIENT) nommée dans une requête (FROM, JOIN, INTO, UPDATE) y est filtrée par
//      client_id : « client_id = », « client_id IN », la colonne d'un INSERT ; une table sous un alias, par
//      « alias.client_id ». La garde (tr_garde_client) ne lit que la présence du mot ; ce test lit le filtre. Les
//      exceptions voulues (la plateforme, la famille *_brut) sont nommées dans une liste blanche, avec leur raison.
//  Une requête est une expression PHP entière (chaînes concaténées, conditions comprises), lue jusqu'à la fin de
//  l'argument ou de l'instruction ; une partie calculée (variable, appel) n'est pas lue.
//      php tests/requetes_client.php
// ============================================================================
declare(strict_types=1);
define('TROOPER', true);
require dirname(__DIR__) . '/src/schema.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " : $detail" : '') . "\n"; }
}
$racine = dirname(__DIR__);
$fichiers = [];
foreach (array_merge(glob("$racine/src/*.php"), glob("$racine/public/api/*.php"), glob("$racine/bin/*.php")) as $f)
    $fichiers[substr($f, strlen($racine) + 1)] = (string) file_get_contents($f);
ksort($fichiers);

/** Les appels directs à la connexion d'un texte PHP : [ligne, fonction englobante, méthode]. */
function tr_t_appels_pdo(string $php): array {
    $out = []; $fonction = ''; $t = token_get_all($php);
    foreach ($t as $i => $x) {
        if (is_array($x) && $x[0] === T_FUNCTION) {
            for ($j = $i + 1; isset($t[$j]); $j++) if (is_array($t[$j]) && $t[$j][0] === T_STRING) { $fonction = $t[$j][1]; break; } elseif ($t[$j] === '(') break;
        }
        if (is_array($x) && $x[0] === T_OBJECT_OPERATOR && is_array($t[$i + 1] ?? null) && in_array(strtolower($t[$i + 1][1]), ['prepare', 'query', 'exec'], true)
            && ($t[$i + 2] ?? null) === '(') $out[] = [$t[$i + 1][2], $fonction, strtolower($t[$i + 1][1])];
    }
    return $out;
}

/** Les requêtes SQL d'un texte PHP : [ligne, fonction englobante, texte]. Une requête commence à une chaîne qui nomme
 *  une table ai_tro_ après FROM, JOIN, INTO ou UPDATE (ou commence par SELECT, INSERT, UPDATE, DELETE) ; elle va
 *  jusqu'à la fin de son expression (« , » « ; » « ) » « ] » au niveau où elle commence) ; ses chaînes sont mises bout
 *  à bout. Une variable vaut les chaînes de sa dernière affectation simple qui précède, dans la même fonction
 *  (`$w = ['client_id = ?', …]`, `$w = 'client_id = ? AND …'` : ce qui est là avant les ajouts conditionnels `$w[] =`,
 *  `$w .=`), liées par AND, si elles ne sont pas elles-mêmes une requête ; toute autre partie calculée vaut « ¤ ». */
function tr_t_requetes(string $php): array {
    $t = token_get_all($php); $n = count($t); $out = []; $fonction = ''; $premiere = [];
    $texte = fn($x): string => is_array($x) ? $x[1] : $x;
    $chaine = function ($x): ?string {
        if (!is_array($x)) return null;
        if ($x[0] === T_CONSTANT_ENCAPSED_STRING) return stripcslashes(substr($x[1], 1, -1));
        if ($x[0] === T_ENCAPSED_AND_WHITESPACE) return $x[1];
        return null;
    };
    $sql = '/\b(?:FROM|JOIN|INTO|UPDATE)\s+ai_tro_\w+|^\s*(?:SELECT|INSERT|UPDATE|DELETE|REPLACE)\b/i';
    for ($i = 0; $i < $n; $i++) {
        $x = $t[$i];
        if (is_array($x) && $x[0] === T_FUNCTION) {
            for ($j = $i + 1; $j < $n; $j++) if (is_array($t[$j]) && $t[$j][0] === T_STRING) { $fonction = $t[$j][1]; $premiere = []; break; } elseif ($t[$j] === '(') break;
        }
        // La dernière affectation simple d'une variable dans la fonction : ses chaînes.
        if (is_array($x) && $x[0] === T_VARIABLE) {
            $j = $i + 1;
            while ($j < $n && is_array($t[$j]) && $t[$j][0] === T_WHITESPACE) $j++;
            if (($t[$j] ?? null) === '=') {
                $lits = []; $prof = 0;
                for ($j++; $j < $n; $j++) {
                    $y = $t[$j];
                    if (in_array($y, ['(', '['], true)) $prof++;
                    elseif (in_array($y, [')', ']'], true)) $prof--;
                    elseif ($y === ';' && $prof <= 0) break;
                    elseif (($c = $chaine($y)) !== null) $lits[] = $c;
                }
                $premiere[$x[1]] = implode(' AND ', $lits);
                if (preg_match($sql, $premiere[$x[1]])) unset($premiere[$x[1]]);
            }
        }
        $debut = $x === '"' || (is_array($x) && $x[0] === T_START_HEREDOC) || $chaine($x) !== null;
        if (!$debut) continue;
        // La chaîne seule (et celles qui la suivent) : est-ce une requête ?
        $ligne = 0;
        for ($j = $i; $j < $n && $ligne === 0; $j++) if (is_array($t[$j])) $ligne = $t[$j][2];
        $prof = 0; $dansGuillemets = false; $q = ''; $j = $i;
        for (; $j < $n; $j++) {
            $y = $t[$j];
            if ($y === '"' || (is_array($y) && in_array($y[0], [T_START_HEREDOC, T_END_HEREDOC], true))) { $dansGuillemets = !$dansGuillemets; continue; }
            $var = is_array($y) && $y[0] === T_VARIABLE && isset($premiere[$y[1]]) ? ' ' . $premiere[$y[1]] . ' ' : '¤';
            if ($dansGuillemets) { $q .= $chaine($y) ?? $var; continue; }
            if (is_array($y) && in_array($y[0], [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], true)) continue;
            if (in_array($y, ['(', '['], true)) { $prof++; continue; }
            if (in_array($y, [')', ']'], true)) { if (--$prof < 0) break; continue; }
            if (($y === ',' || $y === ';' || (is_array($y) && $y[0] === T_DOUBLE_ARROW)) && $prof <= 0) break;
            if ($y === ';') break;
            $s = $chaine($y);
            if ($s !== null) { $q .= $s; continue; }
            if ($y === '.' || $y === '?' || $y === ':' || (is_array($y) && in_array($y[0], [T_BOOLEAN_AND, T_BOOLEAN_OR, T_IS_EQUAL, T_IS_IDENTICAL, T_IS_NOT_IDENTICAL, T_IS_NOT_EQUAL, T_COALESCE], true))) continue;
            $q .= $var;
        }
        if (preg_match($sql, $q) && preg_match('/\bai_tro_\w+/i', $q)) $out[] = [$ligne, $fonction, $q];
        $i = max($i, $j - 1);
    }
    return $out;
}

/** Les tables d'un client nommées par une requête, sans leur filtre par client_id. Un filtre : « client_id = » une
 *  valeur (?, un nombre, une partie calculée) ou « client_id IN ( » ; sous un alias, « a.client_id » de même, ou la
 *  jointure « a.client_id = b.client_id » à un alias b lui-même filtré ; un INSERT : la colonne client_id. Un
 *  « SET client_id = » n'est pas un filtre. */
function tr_t_sans_filtre(string $q): array {
    $mots = ['where', 'set', 'on', 'join', 'left', 'inner', 'cross', 'order', 'group', 'limit', 'values', 'select', 'and', 'or',
        'having', 'union', 'as', 'using', 'natural', 'right', 'outer', 'straight_join', 'default'];
    $valeur = '\s*(?:=\s*(?:\?|\d+\b|¤|:\w+)|IN\s*\()';
    // Les alias filtrés : par une valeur, puis, de proche en proche, par la jointure à un alias filtré.
    preg_match_all('/\b([a-z_]\w*)\.client_id' . $valeur . '/i', $q, $r);
    $filtres = array_fill_keys(array_map('strtolower', $r[1]), true);
    preg_match_all('/\b([a-z_]\w*)\.client_id\s*=\s*([a-z_]\w*)\.client_id\b/i', $q, $j, PREG_SET_ORDER);
    do {
        $avant = count($filtres);
        foreach ($j as [, $a, $b]) {
            if (isset($filtres[strtolower($b)])) $filtres[strtolower($a)] = true;
            if (isset($filtres[strtolower($a)])) $filtres[strtolower($b)] = true;
        }
    } while (count($filtres) > $avant);
    $manque = [];
    preg_match_all('/\b(FROM|JOIN|INTO|UPDATE)\s+(ai_tro_\w+)(?:\s+(?:AS\s+)?([a-z_]\w*))?/i', $q, $m, PREG_SET_ORDER);
    foreach ($m as $u) {
        $table = strtolower($u[2]);
        if (!in_array($table, TR_TABLES_CLIENT, true)) continue;
        $alias = isset($u[3]) && !in_array(strtolower($u[3]), $mots, true) ? strtolower($u[3]) : '';
        if (strtoupper($u[1]) === 'INTO') {
            $filtre = preg_match('/\bINTO\s+' . $table . '\s*\(([^)]*)\)/i', $q, $c) && preg_match('/\bclient_id\b/', $c[1]);
        } elseif ($alias !== '') {
            $filtre = isset($filtres[$alias]);
        } else {
            $filtre = preg_match('/(?<![.\w])(?<!SET )client_id' . $valeur . '/i', $q) === 1;
        }
        if (!$filtre) $manque[] = $table . ($alias !== '' ? " $alias" : '');
    }
    return array_values(array_unique($manque));
}

echo "Le SQL passe par src/base.php (M2)\n";
// Les deux cas connus : la connexion passée en paramètre (le client se crée dans une transaction ouverte par
// l'appelant ; l'indexation des classes d'un dépôt : une requête préparée une fois pour des milliers de lignes).
const TR_T_PDO_CONNUS = [
    'src/caractere.php' => ['tr_caractere_graine', 6, 'le caractère de départ d\'un client, posé dans la transaction de tr_client_creer (connexion passée en paramètre), chaque requête avec client_id'],
    'src/depots.php' => ['tr_classes_indexer', 1, 'les classes d\'un dépôt : un INSERT préparé une fois pour des milliers de lignes, dans une transaction, client_id en colonne'],
];
$directs = [];
foreach ($fichiers as $f => $php) {
    if (in_array($f, ['src/base.php', 'src/schema.php'], true)) continue;
    foreach (tr_t_appels_pdo($php) as [$l, $fn, $meth]) $directs[$f][$fn][] = "$f:$l ->$meth(";
}
$horsListe = [];
foreach ($directs as $f => $parFn) foreach ($parFn as $fn => $l) {
    $connu = TR_T_PDO_CONNUS[$f] ?? null;
    if ($connu === null || $connu[0] !== $fn || $connu[1] !== count($l)) $horsListe = array_merge($horsListe, $l);
}
ok('aucun ->prepare(, ->query(, ->exec( hors de src/base.php et src/schema.php, sauf les deux cas connus (' . count(TR_T_PDO_CONNUS) . ')', $horsListe === [], implode(' | ', $horsListe));
ok('… et les deux cas connus sont toujours là, à leur nombre d\'appels', array_map(fn($f) => count($directs[$f][TR_T_PDO_CONNUS[$f][0]] ?? []), array_keys(TR_T_PDO_CONNUS)) === array_column(TR_T_PDO_CONNUS, 1));

echo "Chaque table d'un client est filtrée par client_id (M3)\n";
// La liste blanche : fichier, un morceau exact de la requête, la raison. Rien d'autre n'en sort.
const TR_T_SANS_FILTRE_VOULU = [
    ['src/client.php', 'FROM ai_tro_sessions WHERE id = ?', 'tr_client_de_la_session (*_brut) : la session du cookie, lue par son numéro AVANT que le client soit fixé ; elle DIT le client (secret et échéance vérifiés)'],
    ['src/client.php', 'FROM ai_tro_personnes WHERE id = ?', 'tr_client_de_la_session (*_brut) : la personne de cette session, par son numéro ; son client doit être celui de la session'],
    ['src/missions.php', 'SELECT client_id FROM ai_tro_missions WHERE id = ?', 'tr_worker_client (*_brut) : le client d\'un sous-agent est celui de sa mission, lu avant d\'être fixé'],
    ['src/missions.php', "UPDATE ai_tro_missions SET statut = 'erreur'", 'tr_worker_client (*_brut) : la mission dont le client est absent ou suspendu passe en erreur, par son numéro (aucun client à fixer)'],
    ['src/client.php', 'SELECT c.slug FROM ai_tro_clients c WHERE NOT EXISTS (SELECT 1 FROM ai_tro_personnes p', 'tr_client_creer (*_brut, la plateforme) : un client sans PDG au téléphone connu, cherché chez tous les clients'],
    ['src/session.php', 'SELECT DISTINCT p.client_id, c.slug FROM ai_tro_personnes p JOIN ai_tro_clients c', 'tr_connexion_client (*_brut) : le téléphone de la connexion cherché chez tous les clients actifs, la seule lecture hors du client courant (CLAUDE.md, « Plusieurs clients »)'],
    ['src/schema.php', 'SELECT COUNT(*) FROM ai_tro_reglages WHERE cle NOT IN', 'tr_schema_clients_lot1 : le passage d\'une base du lot 1 (sans client_id) compte toutes ses lignes'],
    ['src/schema.php', 'INSERT INTO ai_tro_reglages_neuf', 'tr_schema_clients_lot1 : les réglages du lot 1 recopiés avec leur client (0 la plateforme, 1 le reste)'],
];
$requetes = []; $fautes = []; $vues = []; $nb = 0;
foreach ($fichiers as $f => $php) foreach (tr_t_requetes($php) as [$l, $fn, $q]) {
    $nb++;
    $manque = tr_t_sans_filtre($q);
    if ($manque === []) continue;
    $voulu = array_filter(TR_T_SANS_FILTRE_VOULU, fn($w) => $w[0] === $f && str_contains($q, $w[1]));
    if ($voulu) { foreach (array_keys($voulu) as $k) $vues[$k] = true; continue; }
    $fautes[] = "$f:$l ($fn) " . implode(', ', $manque) . ' — ' . mb_substr(preg_replace('/\s+/', ' ', $q), 0, 140);
}
ok("chaque requête lue ($nb) filtre chaque table d'un client par client_id, hors liste blanche", $nb > 150 && $fautes === [], "\n    " . implode("\n    ", $fautes));
ok('… et chaque entrée de la liste blanche sert encore (' . count(TR_T_SANS_FILTRE_VOULU) . ')', count($vues) === count(TR_T_SANS_FILTRE_VOULU),
    implode(', ', array_diff_key(array_map(fn($w) => $w[0] . ' « ' . $w[1] . ' »', TR_T_SANS_FILTRE_VOULU), $vues)));

echo "Le contrôle lui-même\n";
// Il voit une requête fautive : un filtre manquant, un alias sans le sien, un INSERT sans la colonne ; il laisse passer
// les formes justes (le filtre, IN, la jointure par alias, la colonne d'un INSERT), une condition calculée comprise.
$essai = fn(string $php): array => array_map(fn($r) => tr_t_sans_filtre($r[2]), tr_t_requetes("<?php\n$php\n"));
ok('il voit les fautes', $essai("tr_tous('SELECT * FROM ai_tro_memoire WHERE genre = ?', [\$g]);") === [['ai_tro_memoire']]
    && $essai("tr_tous(\"SELECT m.* FROM ai_tro_messages m JOIN ai_tro_conversations c ON c.id = m.conversation_id WHERE c.client_id = ?\", [\$c]);") === [['ai_tro_messages m']]
    && $essai("tr_q('INSERT INTO ai_tro_actions (genre, titre) VALUES (?, ?)', [\$a, \$b]);") === [['ai_tro_actions']]
    && $essai("tr_q('UPDATE ai_tro_questions SET lu = 1 WHERE personne_id = ?', [\$p]);") === [['ai_tro_questions']]
    && $essai("tr_val('SELECT COUNT(*) FROM ai_tro_memoire WHERE ' . (\$x ? 'genre = ?' : 'titre = ?'), [\$v]);") === [['ai_tro_memoire']]
    && $essai("tr_tous(\"SELECT p.id FROM ai_tro_personnes p JOIN ai_tro_clients c ON c.id = p.client_id WHERE p.telephone = ?\", [\$t]);") === [['ai_tro_personnes p']]
    && $essai("tr_q('UPDATE ai_tro_memoire SET client_id = ? WHERE id = ?', [\$c, \$id]);") === [['ai_tro_memoire']]
    && $essai("tr_tous(\"SELECT m.* FROM ai_tro_messages m JOIN ai_tro_conversations c ON c.client_id = m.client_id WHERE c.type = ?\", [\$t]);") === [['ai_tro_messages m', 'ai_tro_conversations c']]);
ok('il laisse passer les formes justes', $essai("tr_tous('SELECT * FROM ai_tro_memoire WHERE client_id = ? AND genre = ?', [\$c, \$g]);") === [[]]
    && $essai("tr_tous(\"SELECT a.* FROM ai_tro_actions a JOIN ai_tro_questions q ON q.id = a.question_id AND q.client_id = a.client_id WHERE a.client_id = ?\", [\$c]);") === [[]]
    && $essai("tr_q('INSERT INTO ai_tro_reglages (client_id, cle, val) VALUES (?, ?, ?)', [\$c, \$k, \$v]);") === [[]]
    && $essai("tr_q('DELETE FROM ai_tro_sessions WHERE client_id IN (' . \$ids . ') AND fin < ?', [\$t]);") === [[]]
    && $essai("tr_val('SELECT COUNT(*) FROM ai_tro_memoire WHERE ' . (\$x ? 'client_id = ? AND genre = ?' : 'client_id = ?'), [\$c]);") === [[]]
    && $essai("tr_tous_brut('SELECT id, slug FROM ai_tro_clients ORDER BY id');") === [[]]
    && $essai("function f() { \$w = ['client_id = ?', 'archive = 0']; if (\$g) \$w[] = 'genre = ?'; return tr_tous('SELECT * FROM ai_tro_memoire WHERE ' . implode(' AND ', \$w), \$p); }") === [[]]
    && $essai("function f() { \$w = 'client_id = ? AND actif = 1'; return tr_tous(\"SELECT * FROM ai_tro_depots WHERE \$w ORDER BY pousse\", \$p); }") === [[]]);
ok('… mais une variable dont l\'affectation qui précède n\'a pas le filtre ne passe pas', $essai("function f() { \$w = ['archive = 0']; \$w[] = 'client_id = ?'; return tr_tous('SELECT * FROM ai_tro_memoire WHERE ' . implode(' AND ', \$w), \$p); }") === [['ai_tro_memoire']]
    && $essai("function f() { \$w = ['client_id = ?']; } function g() { return tr_tous('SELECT * FROM ai_tro_memoire WHERE ' . implode(' AND ', \$w), \$p); }") === [['ai_tro_memoire']]);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
