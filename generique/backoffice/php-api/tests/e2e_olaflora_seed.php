<?php
// ============================================================================
//  e2e_olaflora_seed.php : le seed.sql d'Ola flora passe sur MariaDB.
//
//  Le 03/12/2026, le déploiement du projet s'est arrêté sur :
//    ERROR 1267 Illegal mix of collations (utf8mb4_polish_ci,IMPLICIT)
//    and (utf8mb4_bin,NONE) for operation 'like'
//  seed.sql ouvre par SET NAMES utf8mb4 COLLATE utf8mb4_polish_ci : un '%'
//  y est en polish_ci, un littéral _utf8mb4 0x… dans la collation par défaut
//  du jeu de caractères. CONCAT('%', _utf8mb4 0x…, '%') mêle les deux,
//  MariaDB n'en garde aucune (NONE) et refuse le LIKE sur une colonne.
//  Le motif s'écrit donc en UN littéral : _utf8mb4 0x25…25 (« %…% »).
//
//  Hors ligne : ce test lit le fichier. La preuve sur une vraie base (ancien
//  seed avec tirets, puis celui-ci : 66 lignes nettoyées, rejouable) a été
//  faite sur MariaDB 10.11 ; le serveur tourne en 11.4.
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$racine = dirname(__DIR__, 4);
$sql = (string) @file_get_contents("$racine/projets/olaflora/seed.sql");
ok('seed.sql lu', $sql !== '');
ok('il fixe la collation de la connexion (la cause du conflit)', (bool) preg_match('/SET NAMES utf8mb4 COLLATE utf8mb4_polish_ci/', $sql));

// Aucun motif de LIKE assemblé par CONCAT avec un littéral introduit.
preg_match_all('/LIKE\s+CONCAT\s*\([^;]*_utf8mb4\s+0x/i', $sql, $m);
ok('aucun LIKE CONCAT(…, _utf8mb4 0x…, …)', $m[0] === [], array_slice($m[0], 0, 2));

// Le nettoyage des tirets : chaque UPDATE filtre sur le motif en un littéral.
preg_match_all('/^UPDATE ([a-z_]+) SET ([a-z_]+) = REPLACE\(.*$/m', $sql, $u);
ok('les UPDATE de nettoyage des tirets sont là', count($u[0]) >= 20, count($u[0]));
$mauvais = array_values(array_filter($u[0], fn($l) => !preg_match('/ WHERE [a-z_]+ LIKE _utf8mb4 0x25e2809425;$/', $l)));
ok('chacun filtre sur « %[tiret]% » écrit en un seul littéral', $mauvais === [], array_map(fn($l) => substr($l, 0, 60), array_slice($mauvais, 0, 2)));
ok('et le seed lui-même ne porte aucun tiret cadratin', !str_contains($sql, "\u{2014}"));

echo "\n" . ($fail === 0 ? "OK, $pass assertions" : "ÉCHEC, $fail sur " . ($pass + $fail)) . "\n";
exit($fail === 0 ? 0 : 1);
