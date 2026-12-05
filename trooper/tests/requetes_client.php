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
//  Les trous connus de ce balayage (vague finale du lot 2 : « tables par variable, tr_inserer/tr_maj non balayés »),
//  fermés au ménage du lot 3 :
//   3. chaque table que src/schema.php crée avec client_id est dans TR_TABLES_CLIENT, et chacune de ces tables a la
//      colonne (la garde, tr_inserer et tr_maj s'y fient) ; chaque table créée est dans une liste, une seule ;
//   4. un nom de table calculé (FROM $t, INTO ' . $table, UPDATE {$t}, un %s ; tr_inserer, tr_maj, tr_inserer_brut
//      d'une table qui n'est pas écrite ou pas connue du schéma) est une faute hors de src/base.php ;
//   5. une écriture *_brut (sans garde) sur une table d'un client, ou une requête brute qu'on ne peut pas lire, est une
//      faute. Les cas voulus de 4 et 5 : deux listes blanches, chaque entrée avec sa raison, et chacune sert encore.
//  Et depuis la consommation par client (lot 3, Task 3) :
//   6. une table hors garde (TR_TABLES_HORS_GARDE : une table de la plateforme qui nomme son client, que la garde
//      refuse ; ai_tro_conso) est l'exception raisonnée de 3, nommée dans une liste blanche avec son fichier et sa
//      raison ; elle ne se nomme que dans ce fichier (src/schema.php la crée et la range), et là par la famille *_brut
//      seulement, chaque requête avec client_id. L'entrée sert encore, et la liste de la garde est la sienne.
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

/** (a) Les écarts entre le schéma et les deux listes : une table créée avec client_id (TR_TABLES, ou ajoutée par
 *  TR_COLONNES) absente de TR_TABLES_CLIENT ; une table de TR_TABLES_CLIENT sans cette colonne ; une table créée qui
 *  n'est dans aucune des deux listes, ou dans les deux ; une table de la plateforme jamais créée. L'exception
 *  raisonnée : une table hors garde ($horsGarde) a client_id sans être dans TR_TABLES_CLIENT ; elle doit être de la
 *  plateforme, et avoir la colonne (sinon l'exception ne sert plus). */
function tr_t_ecarts_tables(array $creations, array $colonnes, array $client, array $plateforme, array $horsGarde = []): array {
    $avecClient = []; $creees = [];
    foreach ($creations as $sql) {
        if (!preg_match('/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(\w+)\s*\((.*)\)\s*$/is', $sql, $m)) { $creees['?'] = true; continue; }
        $t = strtolower($m[1]); $creees[$t] = true;
        if (preg_match('/(?:^|,)\s*client_id\s+\w/i', $m[2])) $avecClient[$t] = true;
    }
    foreach ($colonnes as [$t, $c]) if (strtolower((string) $c) === 'client_id') $avecClient[strtolower((string) $t)] = true;
    $e = [];
    foreach (array_keys($avecClient) as $t) if (!in_array($t, $client, true) && !in_array($t, $horsGarde, true)) $e[] = "$t : client_id au schéma, absente de TR_TABLES_CLIENT";
    foreach ($horsGarde as $t) {
        if (!in_array($t, $plateforme, true)) $e[] = "$t : hors garde, absente de TR_TABLES_PLATEFORME";
        elseif (!isset($avecClient[$t])) $e[] = "$t : hors garde, sans colonne client_id au schéma (l'exception ne sert plus)";
    }
    foreach ($client as $t) if (!isset($avecClient[$t])) $e[] = "$t : dans TR_TABLES_CLIENT, sans colonne client_id au schéma";
    foreach (array_keys($creees) as $t) {
        $n = (int) in_array($t, $client, true) + (int) in_array($t, $plateforme, true);
        if ($n !== 1) $e[] = "$t : " . ($n ? 'dans les deux listes' : 'ni dans TR_TABLES_CLIENT ni dans TR_TABLES_PLATEFORME');
    }
    foreach ($plateforme as $t) if (!isset($creees[$t])) $e[] = "$t : dans TR_TABLES_PLATEFORME, jamais créée";
    return $e;
}

/** (b) Les requêtes dont le nom de table est calculé : un mot FROM, JOIN, INTO, UPDATE ou TABLE au bout d'une chaîne
 *  (le début d'un nom, ai_tro_, compris) suivi d'une partie calculée : une variable ou une interpolation dans "…" ou un
 *  heredoc, ou, après « . », tout ce qui n'est pas une chaîne écrite ; ou un %s de sprintf. [ligne, fonction]. */
function tr_t_tables_calculees(string $php): array {
    $t = token_get_all($php); $n = count($t); $out = []; $fonction = '';
    $mot = '/\b(?:FROM|JOIN|INTO|UPDATE|TABLE)\s+\w*$/i';
    $calcule = fn($y): bool => is_array($y) ? in_array($y[0], [T_VARIABLE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true) : false;
    for ($i = 0; $i < $n; $i++) {
        $x = $t[$i];
        if (is_array($x) && $x[0] === T_FUNCTION) {
            for ($j = $i + 1; $j < $n; $j++) if (is_array($t[$j]) && $t[$j][0] === T_STRING) { $fonction = $t[$j][1]; break; } elseif ($t[$j] === '(') break;
        }
        if (!is_array($x) || !in_array($x[0], [T_ENCAPSED_AND_WHITESPACE, T_CONSTANT_ENCAPSED_STRING], true)) continue;
        $s = $x[0] === T_CONSTANT_ENCAPSED_STRING ? stripcslashes(substr($x[1], 1, -1)) : $x[1];
        $ligne = $x[2] + substr_count($x[1], "\n");
        if (preg_match('/\b(?:FROM|JOIN|INTO|UPDATE|TABLE)\s+%s\b/i', $s)) { $out[] = [$ligne, $fonction]; continue; }
        if (!preg_match($mot, $s)) continue;
        if ($x[0] === T_ENCAPSED_AND_WHITESPACE) { if ($calcule($t[$i + 1] ?? null)) $out[] = [$ligne, $fonction]; continue; }
        $j = $i + 1;   // 'INTO ' . $table : ce qui suit le point
        while ($j < $n && is_array($t[$j]) && $t[$j][0] === T_WHITESPACE) $j++;
        if (($t[$j] ?? null) !== '.') continue;
        for ($j++; $j < $n && is_array($t[$j]) && $t[$j][0] === T_WHITESPACE; $j++);
        if (isset($t[$j]) && !(is_array($t[$j]) && $t[$j][0] === T_CONSTANT_ENCAPSED_STRING)) $out[] = [$ligne, $fonction];
    }
    return $out;
}

/** Les appels des fonctions $noms : [ligne, fonction englobante, nom appelé, premier argument (ses chaînes bout à bout,
 *  « ¤ » pour chaque partie calculée), texte de l'appel]. */
function tr_t_appels(string $php, array $noms): array {
    $t = token_get_all($php); $n = count($t); $out = []; $fonction = '';
    for ($i = 0; $i < $n; $i++) {
        $x = $t[$i];
        if (is_array($x) && $x[0] === T_FUNCTION) {
            for ($j = $i + 1; $j < $n; $j++) if (is_array($t[$j]) && $t[$j][0] === T_STRING) { $fonction = $t[$j][1]; break; } elseif ($t[$j] === '(') break;
            $i = $j;   // le nom d'une déclaration n'est pas un appel
            continue;
        }
        if (!is_array($x) || $x[0] !== T_STRING || !in_array(strtolower($x[1]), $noms, true)) continue;
        if (is_array($t[$i - 1] ?? null) && in_array($t[$i - 1][0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NULLSAFE_OBJECT_OPERATOR], true)) continue;
        $j = $i + 1;
        while ($j < $n && is_array($t[$j]) && $t[$j][0] === T_WHITESPACE) $j++;
        if (($t[$j] ?? null) !== '(') continue;
        $prof = 0; $arg = ''; $src = $x[1]; $premier = true; $guillemets = false;
        for (; $j < $n; $j++) {
            $y = $t[$j];
            $src .= is_array($y) ? $y[1] : $y;
            if ($y === '"' || (is_array($y) && in_array($y[0], [T_START_HEREDOC, T_END_HEREDOC], true))) { $guillemets = !$guillemets; continue; }
            if ($guillemets) { if ($premier) $arg .= is_array($y) && $y[0] === T_ENCAPSED_AND_WHITESPACE ? $y[1] : '¤'; continue; }
            if (in_array($y, ['(', '['], true)) { if ($prof++ > 0 && $premier) $arg .= '¤'; continue; }
            if (in_array($y, [')', ']'], true)) { if (--$prof === 0) break; continue; }
            if ($y === ',' && $prof === 1) { $premier = false; continue; }
            if (!$premier || $y === '.' || (is_array($y) && in_array($y[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true))) continue;
            $arg .= $prof === 1 && is_array($y) && $y[0] === T_CONSTANT_ENCAPSED_STRING ? stripcslashes(substr($y[1], 1, -1)) : '¤';
        }
        $out[] = [$x[2], $fonction, strtolower($x[1]), (string) preg_replace('/¤+/u', '¤', $arg), $src];
    }
    return $out;
}

/** (e) Une table hors garde ($voulu : [table, son fichier, raison]) ne se nomme (une chaîne, pas un commentaire) que
 *  dans son fichier, et là dans le premier argument d'un appel *_brut seulement, chacun avec client_id ; src/schema.php
 *  la crée (CREATE TABLE, CREATE INDEX) et la range dans ses listes (la chaîne de son nom seul). Un appel gardé qui la
 *  nomme (tr_q, tr_tous, tr_inserer…) est une faute : la garde la refuse. Rend [fautes, appels *_brut par table]. */
function tr_t_hors_garde(array $fichiers, array $voulu): array {
    $fautes = []; $appels = array_fill_keys(array_column($voulu, 0), 0);
    $requetes = ['tr_q', 'tr_un', 'tr_tous', 'tr_val', 'tr_inserer', 'tr_maj', ...TR_T_BRUTS];
    foreach ($voulu as [$table, $chez]) {
        $nom = '/\b' . preg_quote($table, '/') . '\b/i';
        foreach ($fichiers as $f => $php) {
            $chaines = 0;
            foreach (token_get_all($php) as $x) {
                if (!is_array($x) || !in_array($x[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true) || !preg_match($nom, $x[1])) continue;
                $s = $x[0] === T_CONSTANT_ENCAPSED_STRING ? stripcslashes(substr($x[1], 1, -1)) : $x[1];
                if ($f === 'src/schema.php' && (preg_match('/^\s*CREATE\s+(?:TABLE|INDEX)\b/i', $s) || $s === $table)) continue;
                if ($f !== $chez) { $fautes[] = "$f:{$x[2]} $table nommée hors de $chez"; continue; }
                $chaines += preg_match_all($nom, $s);
            }
            if ($f !== $chez) continue;
            $dansAppels = 0;
            foreach (tr_t_appels($php, $requetes) as [$l, $fn, $appel, $arg, $src]) {
                if (!($n = preg_match_all($nom, $arg))) continue;
                $dansAppels += $n;
                if (!in_array($appel, TR_T_BRUTS, true)) { $fautes[] = "$f:$l ($fn) $appel : $table par la garde, qui la refuse (la famille *_brut)"; continue; }
                $appels[$table]++;
                if (!preg_match('/\bclient_id\b/', $src)) $fautes[] = "$f:$l ($fn) $appel : $table sans client_id";
            }
            if ($chaines !== $dansAppels) $fautes[] = "$f : $table nommée hors du premier argument d'un appel *_brut (" . ($chaines - $dansAppels) . ')';
        }
    }
    return [$fautes, $appels];
}

/** (b) La table d'un appel de tr_inserer, tr_maj ou tr_inserer_brut est-elle écrite, et connue du schéma (une table
 *  d'un client ou de la plateforme) ? Une table calculée ou inconnue : false. */
function tr_t_table_ecrite(string $arg): bool {
    return preg_match('/^ai_tro_\w+$/', $arg) === 1 && in_array($arg, [...TR_TABLES_CLIENT, ...TR_TABLES_PLATEFORME], true);
}

/** (c) Une écriture d'un appel *_brut sur une table d'un client : la table ; « ? » quand la requête (ou la table) est
 *  calculée, on ne sait pas ce qu'elle écrit ; '' pour une lecture ou une écriture de la plateforme. */
function tr_t_ecriture_brute(string $nom, string $arg): string {
    if ($nom === 'tr_inserer_brut') return preg_match('/^ai_tro_\w+$/', $arg) ? (in_array($arg, TR_TABLES_CLIENT, true) ? $arg : '') : '?';
    if (!preg_match('/^\s*([a-z]+)\b/i', $arg, $v)) return '?';
    if (!in_array(strtoupper($v[1]), ['INSERT', 'UPDATE', 'DELETE', 'REPLACE'], true)) return '';
    if (!preg_match('/^\s*(?:INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+(ai_tro_\w+)\b(?!¤)/i', $arg, $m)) return '?';
    return in_array(strtolower($m[1]), TR_TABLES_CLIENT, true) ? strtolower($m[1]) : '';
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
    ['src/session.php', 'FROM ai_tro_sessions WHERE id = ?', 'tr_session (*_brut) : la session du cookie, lue par son numéro AVANT que le client soit fixé ; elle DIT le client (secret et échéance vérifiés)'],
    ['src/session.php', 'FROM ai_tro_personnes WHERE id = ?', 'tr_session (*_brut) : la personne de cette session, par son numéro ; son client doit être celui de la session'],
    ['src/missions.php', 'SELECT client_id FROM ai_tro_missions WHERE id = ?', 'tr_worker_client (*_brut) : le client d\'un sous-agent est celui de sa mission, lu avant d\'être fixé'],
    ['src/missions.php', "UPDATE ai_tro_missions SET statut = 'erreur'", 'tr_worker_client (*_brut) : la mission dont le client est absent passe en erreur, par son numéro (aucun client à fixer)'],
    ['src/missions.php', "UPDATE ai_tro_missions SET statut = 'arrete', erreur = ?", 'tr_worker_client (*_brut) : la mission dont le client vient d\'être suspendu s\'arrête, par son numéro (aucun client à fixer : il est refusé ; A4)'],
    ['src/connexion_sms.php', 'SELECT p.client_id, c.nom, p.id, p.profil FROM ai_tro_personnes p JOIN ai_tro_clients c', 'tr_comptes_du_tel (*_brut) : le numéro du code SMS cherché chez tous les clients actifs, la seule lecture hors du client courant (CLAUDE.md, « La connexion par code SMS ») ; les noms ne sortent qu\'après le bon code'],
    ['src/schema.php', 'SELECT COUNT(*) FROM ai_tro_reglages WHERE cle NOT IN', 'tr_schema_clients_lot1 : le passage d\'une base du lot 1 (sans client_id) compte toutes ses lignes'],
    ['src/schema.php', 'INSERT INTO ai_tro_reglages_neuf', 'tr_schema_clients_lot1 : les réglages du lot 1 recopiés avec leur client (0 la plateforme, 1 le reste)'],
    ['src/schema.php', 'INSERT INTO ai_tro_sessions_neuf', 'tr_schema_connexion_sms : les sessions de l\'ERP recopiées sans leurs colonnes de l\'ERP, chacune avec son client, toutes closes'],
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

echo "Les trous connus du balayage M3 : le schéma, les tables calculées, les écritures brutes\n";
// (a) Les deux listes disent ce que le schéma crée : la garde et tr_inserer/tr_maj s'y fient (une table d'un client
// absente de TR_TABLES_CLIENT ne serait ni gardée, ni remplie de son client, ni balayée ici).
$creees = [];
foreach ($fichiers as $f => $php) foreach (token_get_all($php) as $x)   // les chaînes seules (pas les commentaires)
    if (is_array($x) && in_array($x[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true) && preg_match_all('/\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(\w+)/i', $x[1], $m))
        foreach ($m[1] as $t) $creees[strtolower($t)] = $f;
$dansTrTables = array_map(fn($sql) => preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(\w+)/i', $sql, $m) ? strtolower($m[1]) : '?', TR_TABLES);
// L'exception raisonnée : une table de la plateforme qui nomme son client, hors garde (TR_TABLES_HORS_GARDE ; la garde
// la refuse), lue et écrite dans son fichier seulement, par la famille *_brut ; (e) plus bas le vérifie.
const TR_T_HORS_GARDE_VOULU = [
    ['ai_tro_conso', 'src/conso.php', 'la consommation de chaque client (lot 3, Task 3) : écrite au client qui consomme, lue pour son budget du mois et par la console de l\'exploitant (tous les clients) ; une table de la plateforme, ce que la plateforme paie'],
    ['ai_tro_journal_support', 'src/exploitants.php', 'le journal de l\'accès support (lot 3, Task 2) : chaque route d\'une session support, au client regardé et à l\'exploitant qui regarde ; écrit pendant la requête du client, lu par la console (aucun client fixé) ; une table de la plateforme, la trace de ce que l\'exploitant a vu'],
];
$ecarts = [...tr_t_ecarts_tables(TR_TABLES, TR_COLONNES, TR_TABLES_CLIENT, TR_TABLES_PLATEFORME, array_column(TR_T_HORS_GARDE_VOULU, 0)),
    ...array_map(fn($t) => "$t : créée par {$creees[$t]} hors de TR_TABLES", array_values(array_diff(array_keys($creees), $dansTrTables)))];
ok('(a) chaque table créée avec client_id est dans TR_TABLES_CLIENT (ou hors garde, ' . count(TR_T_HORS_GARDE_VOULU) . '), chaque table de TR_TABLES_CLIENT a la colonne ; chaque table créée (' . count(TR_TABLES) . ') est dans une liste, une seule',
    $ecarts === [] && count($creees) >= count(TR_TABLES), implode(' | ', $ecarts));

// (b) Un nom de table calculé échappe au balayage (il ne lit que ai_tro_…) : une faute hors de src/base.php (tr_inserer,
// tr_maj : ils ajoutent ou filtrent client_id d'après TR_TABLES_CLIENT), sauf ces cas, avec leur raison.
const TR_T_ECRIVAINS = ['tr_inserer', 'tr_maj', 'tr_inserer_brut'];
const TR_T_TABLE_CALCULEE_VOULUE = [
    ['src/schema.php', 'ALTER TABLE $t ADD COLUMN $c $def', 'tr_schema_a_jour : les colonnes ajoutées après coup, aux tables nommées par TR_COLONNES'],
    ['src/schema.php', 'SELECT $colonne FROM $table LIMIT 0', 'tr_schema_a_colonne : la colonne existe-t-elle ? une lecture vide (LIMIT 0), sur une table des listes du schéma'],
    ['src/schema.php', 'ALTER TABLE $t ADD COLUMN client_id INTEGER NOT NULL DEFAULT 0', 'tr_schema_clients_lot1 : une base du lot 1, client_id posé sur chaque table de TR_TABLES_CLIENT'],
    ['src/schema.php', 'UPDATE $t SET client_id = 1 WHERE client_id = 0', 'tr_schema_clients_lot1 : les lignes du lot 1 (client 0, le temps du passage) au client 1'],
    ['src/schema.php', 'ALTER TABLE $t MODIFY COLUMN client_id INTEGER NOT NULL', 'tr_schema_clients_lot1 : MariaDB, le défaut 0 retiré, comme une base neuve'],
    ['src/schema.php', 'SELECT COUNT(*) FROM $t WHERE client_id = 1', 'tr_schema_clients_lot1 : les lignes du client 1 comptées (le client 1 créé s\'il en a)'],
    ['src/schema.php', 'UPDATE $t SET personne_id = ? WHERE client_id = ? AND personne_id = 0', 'tr_schema_dirigeants : chaque table de TR_TABLES_PERSONNE, chez chaque client, au dirigeant'],
    ['src/schema.php', 'ALTER TABLE $t DROP COLUMN $c', 'tr_schema_connexion_sms : les colonnes de la connexion par l\'ERP retirées, aux tables nommées par TR_COLONNES_RETIREES'],
];
$fautes = []; $vues = []; $nbEcrivains = 0;
$voulue = function (array $liste, string $f, string $texte) use (&$vues): bool {
    $k = array_keys(array_filter($liste, fn($w) => $w[0] === $f && str_contains($texte, $w[1])));
    foreach ($k as $i) $vues[$liste[$i][1]] = true;
    return $k !== [];
};
foreach ($fichiers as $f => $php) {
    if ($f === 'src/base.php') continue;
    $lignes = explode("\n", $php);
    foreach (tr_t_tables_calculees($php) as [$l, $fn]) if (!$voulue(TR_T_TABLE_CALCULEE_VOULUE, $f, $lignes[$l - 1] ?? ''))
        $fautes[] = "$f:$l ($fn) " . trim($lignes[$l - 1] ?? '');
    foreach (tr_t_appels($php, TR_T_ECRIVAINS) as [$l, $fn, $nom, $arg, $src]) {
        $nbEcrivains++;
        if (!tr_t_table_ecrite($arg) && !$voulue(TR_T_TABLE_CALCULEE_VOULUE, $f, $src)) $fautes[] = "$f:$l ($fn) " . mb_substr($src, 0, 120);
    }
}
ok("(b) aucun nom de table calculé hors de src/base.php : les chaînes SQL, et tr_inserer, tr_maj, tr_inserer_brut ($nbEcrivains appels) sur une table écrite et connue du schéma, hors liste blanche",
    $nbEcrivains > 80 && $fautes === [], "\n    " . implode("\n    ", $fautes));
ok('… et chaque entrée de cette liste blanche sert encore (' . count(TR_T_TABLE_CALCULEE_VOULUE) . ')', count($vues) === count(TR_T_TABLE_CALCULEE_VOULUE),
    implode(', ', array_diff(array_column(TR_T_TABLE_CALCULEE_VOULUE, 1), array_keys($vues))));

// (c) La famille *_brut passe sans garde : une écriture sur une table d'un client (ou une requête brute qu'on ne peut
// pas lire) est une faute, sauf ces cas, avec leur raison. La famille elle-même (src/base.php) et tr_q, qui garde avant
// de l'appeler, ne sont pas des appelants.
const TR_T_BRUTS = ['tr_q_brut', 'tr_un_brut', 'tr_tous_brut', 'tr_val_brut', 'tr_inserer_brut'];
const TR_T_BRUT_ECRITURE_VOULUE = [
    ['src/client.php', "INSERT INTO ai_tro_reglages (client_id, cle, val, secret, maj) VALUES (?, 'acces.pdg'", 'tr_client_inserer (la console, Nouveau client ; et tr_client_creer) : le téléphone du dirigeant du client créé, dans la transaction de sa création (le client n\'est pas encore fixé), client_id donné'],
    ['src/missions.php', "UPDATE ai_tro_missions SET statut = 'erreur', erreur = ?", 'tr_worker_client : la mission dont le client est absent passe en erreur, par son numéro (aucun client à fixer)'],
    ['src/missions.php', "UPDATE ai_tro_missions SET statut = 'arrete', erreur = ?", 'tr_worker_client : la mission dont le client vient d\'être suspendu s\'arrête, par son numéro (aucun client à fixer : il est refusé ; A4)'],
];
$fautes = []; $vues = []; $nbBruts = 0;
foreach ($fichiers as $f => $php) foreach (tr_t_appels($php, TR_T_BRUTS) as [$l, $fn, $nom, $arg, $src]) {
    if ($f === 'src/base.php' && in_array($fn, ['tr_q', ...TR_T_BRUTS], true)) continue;
    $nbBruts++;
    $table = tr_t_ecriture_brute($nom, $arg);
    if ($table !== '' && !$voulue(TR_T_BRUT_ECRITURE_VOULUE, $f, $src)) $fautes[] = "$f:$l ($fn) $nom, $table : " . mb_substr($src, 0, 120);
}
ok("(c) aucune écriture *_brut ($nbBruts appels) sur une table d'un client, ni requête brute illisible, hors liste blanche", $nbBruts > 15 && $fautes === [],
    "\n    " . implode("\n    ", $fautes));
ok('… et chaque entrée de cette liste blanche sert encore (' . count(TR_T_BRUT_ECRITURE_VOULUE) . ')', count($vues) === count(TR_T_BRUT_ECRITURE_VOULUE),
    implode(', ', array_diff(array_column(TR_T_BRUT_ECRITURE_VOULUE, 1), array_keys($vues))));

// (e) Une table hors garde ne se nomme que dans son fichier, par la famille *_brut, chaque requête avec client_id.
[$fautes, $appelsHorsGarde] = tr_t_hors_garde($fichiers, TR_T_HORS_GARDE_VOULU);
ok('(e) chaque table hors garde (' . implode(', ', array_column(TR_T_HORS_GARDE_VOULU, 0)) . ') ne se nomme que dans son fichier, par la famille *_brut (' . array_sum($appelsHorsGarde) . ' appels), chacun avec client_id',
    $fautes === [], "\n    " . implode("\n    ", $fautes));
ok('… la liste de la garde (TR_TABLES_HORS_GARDE) est celle-ci, et chaque entrée sert encore', TR_TABLES_HORS_GARDE === array_column(TR_T_HORS_GARDE_VOULU, 0)
    && !in_array(0, $appelsHorsGarde, true), json_encode([TR_TABLES_HORS_GARDE, $appelsHorsGarde]));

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

// (d) Les trous connus : le contrôle voit chacun des trois cas, et laisse passer les formes justes.
$sch = fn(array $creations, array $client, array $plateforme, array $colonnes = [], array $horsGarde = []): array => tr_t_ecarts_tables($creations, $colonnes, $client, $plateforme, $horsGarde);
$x = 'CREATE TABLE IF NOT EXISTS ai_tro_x (id INTEGER PRIMARY KEY, client_id INTEGER NOT NULL, nom TEXT)';
$y = 'CREATE TABLE IF NOT EXISTS ai_tro_y (id INTEGER PRIMARY KEY, ancien_client_id INTEGER, nom TEXT)';
$z = "CREATE TABLE IF NOT EXISTS ai_tro_z (id INTEGER PRIMARY KEY,\n client_id INTEGER NOT NULL)";
ok('(a) il voit une table créée avec client_id hors de TR_TABLES_CLIENT, une table de la liste sans la colonne, une table dans aucune liste ou dans les deux',
    $sch([$x], [], ['ai_tro_x']) === ['ai_tro_x : client_id au schéma, absente de TR_TABLES_CLIENT']
    && $sch([$y], ['ai_tro_y'], []) === ['ai_tro_y : dans TR_TABLES_CLIENT, sans colonne client_id au schéma']
    && $sch([$x, $y], ['ai_tro_x'], []) === ['ai_tro_y : ni dans TR_TABLES_CLIENT ni dans TR_TABLES_PLATEFORME']
    && $sch([$x, $y], ['ai_tro_x'], ['ai_tro_x', 'ai_tro_y']) === ['ai_tro_x : dans les deux listes']
    && $sch([$x], ['ai_tro_x'], ['ai_tro_w']) === ['ai_tro_w : dans TR_TABLES_PLATEFORME, jamais créée'],
    json_encode([$sch([$x], [], ['ai_tro_x']), $sch([$y], ['ai_tro_y'], [])], JSON_UNESCAPED_UNICODE));
ok('(a) une table hors garde : client_id hors de TR_TABLES_CLIENT passe, si elle est de la plateforme et a la colonne',
    $sch([$x], [], ['ai_tro_x'], [], ['ai_tro_x']) === []
    && $sch([$x], [], [], [], ['ai_tro_x']) === ['ai_tro_x : hors garde, absente de TR_TABLES_PLATEFORME', 'ai_tro_x : ni dans TR_TABLES_CLIENT ni dans TR_TABLES_PLATEFORME']
    && $sch([$y], [], ['ai_tro_y'], [], ['ai_tro_y']) === ['ai_tro_y : hors garde, sans colonne client_id au schéma (l\'exception ne sert plus)'],
    json_encode([$sch([$x], [], [], [], ['ai_tro_x']), $sch([$y], [], ['ai_tro_y'], [], ['ai_tro_y'])], JSON_UNESCAPED_UNICODE));
ok('… il laisse passer le schéma juste (client_id en tête, sur sa ligne, ou ajouté par TR_COLONNES)', $sch([$x, $y, $z], ['ai_tro_x', 'ai_tro_z'], ['ai_tro_y']) === []
    && $sch([$x, $y], ['ai_tro_x', 'ai_tro_y'], [], [['ai_tro_y', 'client_id', 'INTEGER NOT NULL DEFAULT 0']]) === []);
$calcules = fn(string $php): int => count(tr_t_tables_calculees("<?php\n$php\n"))
    + count(array_filter(tr_t_appels("<?php\n$php\n", TR_T_ECRIVAINS), fn($a) => !tr_t_table_ecrite($a[3])));
ok('(b) il voit un nom de table calculé : FROM $t, INTO \' . $table, UPDATE {$t}, JOIN ai_tro_$x, un %s, un heredoc, tr_maj($t, …), tr_inserer d\'une table inconnue',
    $calcules("tr_tous(\"SELECT * FROM \$t WHERE client_id = ?\", [\$c]);") === 1
    && $calcules("tr_q('INSERT INTO ' . \$table . ' (client_id) VALUES (?)', [\$c]);") === 1
    && $calcules("tr_q(\"UPDATE {\$t} SET a = 1 WHERE client_id = ?\", [\$c]);") === 1
    && $calcules("tr_tous(\"SELECT * FROM ai_tro_memoire m JOIN ai_tro_\$x y ON y.id = m.id WHERE m.client_id = ?\", [\$c]);") === 1
    && $calcules("tr_q(sprintf('DELETE FROM %s WHERE client_id = ?', \$t), [\$c]);") === 1
    && $calcules("tr_q(<<<SQL\nUPDATE \$t SET a = 1 WHERE client_id = ?\nSQL, [\$c]);") === 1
    && $calcules("tr_q('SELECT * FROM ' . TR_UNE_TABLE . ' WHERE client_id = ?', [\$c]);") === 1
    && $calcules("tr_maj(\$t, \$id, ['a' => 1]);") === 1
    && $calcules("tr_inserer('ai_tro_' . \$nom, ['a' => 1]);") === 1
    && $calcules("tr_inserer('ai_tro_inconnue', ['a' => 1]);") === 1);
ok('… il laisse passer les tables écrites (une condition ou des colonnes calculées comprises)',
    $calcules("tr_tous(\"SELECT * FROM ai_tro_memoire WHERE client_id = ? AND genre = \$g\", [\$c]);") === 0
    && $calcules("tr_q('INSERT INTO ai_tro_actions (' . implode(',', \$cols) . ') VALUES (?)', \$v);") === 0
    && $calcules("tr_tous('SELECT * FROM ai_tro_memoire WHERE ' . \$w, \$p);") === 0
    && $calcules("tr_maj('ai_tro_actions', \$id, ['a' => 1]); tr_inserer('ai_tro_memoire', ['a' => 1]); tr_inserer_brut('ai_tro_clients', ['nom' => \$n]);") === 0
    && $calcules("\$o->tr_maj(\$t, 1, []); // UPDATE \$t dans un commentaire") === 0);
$ecrit = fn(string $php): array => array_map(fn($a) => tr_t_ecriture_brute($a[2], $a[3]), tr_t_appels("<?php\n$php\n", TR_T_BRUTS));
ok('(c) il voit une écriture brute sur une table d\'un client (INSERT, UPDATE, DELETE, tr_inserer_brut, même par tr_val_brut) et une requête brute calculée',
    $ecrit("tr_q_brut('INSERT INTO ai_tro_memoire (client_id, titre) VALUES (?, ?)', [\$c, \$t]);") === ['ai_tro_memoire']
    && $ecrit("tr_q_brut(\"UPDATE ai_tro_questions SET lu = 1 WHERE id = ?\", [\$id]);") === ['ai_tro_questions']
    && $ecrit("tr_q_brut('DELETE FROM ai_tro_sessions WHERE expire < ?', [\$t]);") === ['ai_tro_sessions']
    && $ecrit("tr_inserer_brut('ai_tro_actions', ['genre' => 'sms']);") === ['ai_tro_actions']
    && $ecrit("tr_val_brut('DELETE FROM ai_tro_memoire WHERE id = ?', [\$id]);") === ['ai_tro_memoire']
    && $ecrit("tr_q_brut(\$sql, \$p); tr_inserer_brut(\$t, []); tr_q_brut(\"UPDATE ai_tro_\$x SET a = 1\");") === ['?', '?', '?']);
ok('… il laisse passer les lectures brutes, les écritures brutes de la plateforme, et tr_q (gardé)',
    $ecrit("tr_tous_brut('SELECT p.id FROM ai_tro_personnes p WHERE p.telephone = ?', [\$t]); tr_val_brut(\"SELECT COUNT(*) FROM ai_tro_clients\");") === ['', '']
    && $ecrit("tr_q_brut(\"UPDATE ai_tro_clients SET statut = 'suspendu' WHERE id = ?\", [\$id]); tr_inserer_brut('ai_tro_clients', ['nom' => \$n]);") === ['', '']
    && $ecrit("tr_q('INSERT INTO ai_tro_memoire (client_id, titre) VALUES (?, ?)', [\$c, \$t]);") === []);

$hg = fn(array $f): array => tr_t_hors_garde(array_map(fn($php) => "<?php\n$php\n", $f), [['ai_tro_w', 'src/w.php', 'essai']]);
$juste = ['src/w.php' => "tr_q_brut('INSERT INTO ai_tro_w (client_id, a) VALUES (?, ?)', [\$c, \$a]); tr_tous_brut('SELECT a FROM ai_tro_w WHERE client_id = ?', [\$c]); tr_inserer_brut('ai_tro_w', ['client_id' => \$c]);",
    'src/schema.php' => "const T = ['CREATE TABLE IF NOT EXISTS ai_tro_w (id INTEGER, client_id INTEGER NOT NULL)', 'CREATE INDEX IF NOT EXISTS ai_tro_w_c ON ai_tro_w (client_id)']; const L = ['ai_tro_w'];",
    'src/x.php' => "// ai_tro_w dans un commentaire\ntr_tous('SELECT * FROM ai_tro_memoire WHERE client_id = ?', [\$c]);"];
ok('(e) il voit une table hors garde nommée hors de son fichier, par la garde, hors d\'un appel *_brut, ou sans client_id',
    $hg(['src/x.php' => "tr_tous_brut('SELECT * FROM ai_tro_w WHERE client_id = ?', [\$c]);"])[0] === ['src/x.php:2 ai_tro_w nommée hors de src/w.php']
    && $hg(['src/w.php' => "tr_tous('SELECT * FROM ai_tro_w WHERE client_id = ?', [\$c]);"])[0] === ['src/w.php:2 () tr_tous : ai_tro_w par la garde, qui la refuse (la famille *_brut)']
    && $hg(['src/w.php' => "\$q = 'SELECT * FROM ai_tro_w WHERE client_id = ?'; tr_tous_brut(\$q, [\$c]);"])[0] === ['src/w.php : ai_tro_w nommée hors du premier argument d\'un appel *_brut (1)']
    && $hg(['src/w.php' => "tr_q_brut('DELETE FROM ai_tro_w WHERE quand < ?', [\$t]);"])[0] === ['src/w.php:2 () tr_q_brut : ai_tro_w sans client_id']
    && $hg(['src/schema.php' => "tr_q_brut('UPDATE ai_tro_w SET a = 1 WHERE client_id = ?', [\$c]);"])[0] === ['src/schema.php:2 ai_tro_w nommée hors de src/w.php'],
    json_encode($hg(['src/w.php' => "\$q = 'SELECT * FROM ai_tro_w WHERE client_id = ?'; tr_tous_brut(\$q, [\$c]);"]), JSON_UNESCAPED_UNICODE));
ok('… il laisse passer son fichier par la famille *_brut avec client_id, le schéma qui la crée, un commentaire ailleurs ; une entrée qui ne sert plus se voit',
    $hg($juste) === [[], ['ai_tro_w' => 3]] && $hg(['src/x.php' => "tr_tous('SELECT 1');"]) === [[], ['ai_tro_w' => 0]], json_encode($hg($juste), JSON_UNESCAPED_UNICODE));

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
