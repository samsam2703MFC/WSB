<?php
// ============================================================================
//  qr.php, un encodeur QR code minimal : mode octets, correction M, versions 1
//  à 6 (106 octets au plus, assez pour le lien d'une boutique).
//
//  Pour le QR de la dernière page d'un catalogue imprimé. Sans dépendance.
//  Vérifié contre l'encodeur de référence segno (tests/qr_reference.json).
// ============================================================================
declare(strict_types=1);

/** Correction M : [codes de correction par bloc, nombre de blocs, octets de données par bloc]. */
const WSM_QR_BLOCS_M = [1 => [10, 1, 16], 2 => [16, 1, 28], 3 => [26, 1, 44], 4 => [18, 2, 32], 5 => [24, 2, 43], 6 => [16, 4, 27]];

/** La table des exposants et des logarithmes de GF(256), polynôme 0x11D. */
function wsm_qr_gf(): array {
    static $t = null;
    if ($t !== null) return $t;
    $exp = array_fill(0, 512, 0); $log = array_fill(0, 256, 0);
    $x = 1;
    for ($i = 0; $i < 255; $i++) {
        $exp[$i] = $x; $log[$x] = $i;
        $x <<= 1;
        if ($x & 0x100) $x ^= 0x11D;
    }
    for ($i = 255; $i < 512; $i++) $exp[$i] = $exp[$i - 255];
    return $t = [$exp, $log];
}

function wsm_qr_mul(int $a, int $b): int {
    if ($a === 0 || $b === 0) return 0;
    [$exp, $log] = wsm_qr_gf();
    return $exp[$log[$a] + $log[$b]];
}

/** Les codes de correction Reed-Solomon d'un bloc. */
function wsm_qr_rs(array $donnees, int $n): array {
    [$exp] = wsm_qr_gf();
    $gen = [1];
    for ($i = 0; $i < $n; $i++) {
        $suiv = array_fill(0, count($gen) + 1, 0);
        foreach ($gen as $j => $c) {
            $suiv[$j] ^= $c;
            $suiv[$j + 1] ^= wsm_qr_mul($c, $exp[$i]);
        }
        $gen = $suiv;
    }
    $reste = array_fill(0, $n, 0);
    foreach ($donnees as $o) {
        $f = $o ^ array_shift($reste);
        $reste[] = 0;
        for ($j = 0; $j < $n; $j++) $reste[$j] ^= wsm_qr_mul($gen[$j + 1], $f);
    }
    return $reste;
}

/** Les mots de code entrelacés (données puis correction) d'un texte pour une version. */
function wsm_qr_mots(string $texte, int $v): array {
    [$nec, $nb, $nd] = WSM_QR_BLOCS_M[$v];
    $cap = $nb * $nd;
    $bits = '0100' . sprintf('%08b', strlen($texte));
    foreach (str_split($texte) as $ch) $bits .= sprintf('%08b', ord($ch));
    $bits .= str_repeat('0', min(4, $cap * 8 - strlen($bits)));
    $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $octets = array_map('bindec', str_split($bits, 8));
    for ($i = 0; count($octets) < $cap; $i++) $octets[] = $i % 2 ? 0x11 : 0xEC;
    $blocs = array_chunk($octets, $nd);
    $corr = array_map(fn($b) => wsm_qr_rs($b, $nec), $blocs);
    $out = [];
    for ($i = 0; $i < $nd; $i++) foreach ($blocs as $b) $out[] = $b[$i];
    for ($i = 0; $i < $nec; $i++) foreach ($corr as $c) $out[] = $c[$i];
    return $out;
}

function wsm_qr_masque(int $m, int $y, int $x): bool {
    return match ($m) {
        0 => ($y + $x) % 2 === 0,
        1 => $y % 2 === 0,
        2 => $x % 3 === 0,
        3 => ($y + $x) % 3 === 0,
        4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
        5 => ($y * $x) % 2 + ($y * $x) % 3 === 0,
        6 => (($y * $x) % 2 + ($y * $x) % 3) % 2 === 0,
        default => (($y + $x) % 2 + ($y * $x) % 3) % 2 === 0,
    };
}

/** La pénalité d'une matrice (ISO 18004, 7.8.3), pour choisir le masque. */
function wsm_qr_penalite(array $m): int {
    $n = count($m);
    $p = 0;
    $lignes = [];
    for ($i = 0; $i < $n; $i++) {
        $lignes[] = $m[$i];
        $lignes[] = array_column($m, $i);
    }
    foreach ($lignes as $l) {
        $run = 1;
        for ($i = 1; $i <= $n; $i++) {
            if ($i < $n && $l[$i] === $l[$i - 1]) { $run++; continue; }
            if ($run >= 5) $p += 3 + $run - 5;
            $run = 1;
        }
        $s = implode('', array_map(fn($b) => $b ? '1' : '0', $l));
        foreach (['10111010000', '00001011101'] as $motif) {
            for ($o = strpos($s, $motif); $o !== false; $o = strpos($s, $motif, $o + 1)) $p += 40;
        }
    }
    for ($y = 0; $y < $n - 1; $y++) for ($x = 0; $x < $n - 1; $x++) {
        $c = $m[$y][$x];
        if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) $p += 3;
    }
    $sombres = 0;
    foreach ($m as $l) $sombres += count(array_filter($l));
    $pct = $sombres * 100 / ($n * $n);
    $bas = intdiv((int) floor($pct), 5) * 5;
    $p += (int) (min(abs($bas - 50), abs($bas + 5 - 50)) / 5) * 10;
    return $p;
}

/**
 * La matrice d'un QR code (lignes de booléens, vrai = module foncé), sans marge.
 * Masque choisi par la pénalité la plus basse, sauf s'il est donné. Null au-delà de 106 octets.
 *
 * @return ?list<list<bool>>
 */
function wsm_qr_matrice(string $texte, ?int $masque = null): ?array {
    $v = null;
    foreach (WSM_QR_BLOCS_M as $ver => [, $nb, $nd]) {
        if (strlen($texte) <= intdiv($nb * $nd * 8 - 12, 8)) { $v = $ver; break; }
    }
    if ($v === null) return null;
    $n = 17 + 4 * $v;
    $m = array_fill(0, $n, array_fill(0, $n, false));
    $fn = array_fill(0, $n, array_fill(0, $n, false));
    $pose = function (int $x, int $y, bool $sombre) use (&$m, &$fn): void { $m[$y][$x] = $sombre; $fn[$y][$x] = true; };
    for ($i = 0; $i < $n; $i++) { $pose(6, $i, $i % 2 === 0); $pose($i, 6, $i % 2 === 0); }
    foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {
        for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
            $x = $cx + $dx; $y = $cy + $dy;
            if ($x < 0 || $y < 0 || $x >= $n || $y >= $n) continue;
            $d = max(abs($dx), abs($dy));
            $pose($x, $y, $d !== 2 && $d !== 4);
        }
    }
    if ($v >= 2) {
        $c = 4 * $v + 10;
        for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $pose($c + $dx, $c + $dy, max(abs($dx), abs($dy)) !== 1);
    }
    // Les places du format (réservées ici, écrites après le masque) et le module sombre.
    for ($i = 0; $i < 9; $i++) if ($i !== 6) { $pose(8, $i, false); $pose($i, 8, false); }
    for ($i = 0; $i < 8; $i++) { $pose($n - 1 - $i, 8, false); $pose(8, $n - 1 - $i, false); }
    $pose(8, $n - 8, true);

    $bits = '';
    foreach (wsm_qr_mots($texte, $v) as $o) $bits .= sprintf('%08b', $o);
    $k = 0;
    for ($droite = $n - 1; $droite >= 1; $droite -= 2) {
        if ($droite === 6) $droite = 5;
        for ($vert = 0; $vert < $n; $vert++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $droite - $j;
                $monte = (($droite + 1) & 2) === 0;
                $y = $monte ? $n - 1 - $vert : $vert;
                if ($fn[$y][$x]) continue;
                $m[$y][$x] = $k < strlen($bits) && $bits[$k] === '1';
                $k++;
            }
        }
    }

    $essai = function (int $mq) use ($m, $fn, $n): array {
        for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) {
            if (!$fn[$y][$x] && wsm_qr_masque($mq, $y, $x)) $m[$y][$x] = !$m[$y][$x];
        }
        $d = (0b00 << 3) | $mq;   // correction M = 00
        $r = $d;
        for ($i = 0; $i < 10; $i++) $r = ($r << 1) ^ (($r >> 9) * 0x537);
        $f = (($d << 10) | $r) ^ 0x5412;
        $b = fn(int $i) => (($f >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) $m[$i][8] = $b($i);
        $m[7][8] = $b(6); $m[8][8] = $b(7); $m[8][7] = $b(8);
        for ($i = 9; $i < 15; $i++) $m[8][14 - $i] = $b($i);
        for ($i = 0; $i < 8; $i++) $m[8][$n - 1 - $i] = $b($i);
        for ($i = 8; $i < 15; $i++) $m[$n - 15 + $i][8] = $b($i);
        $m[$n - 8][8] = true;
        return $m;
    };
    if ($masque !== null) return $essai($masque & 7);
    $meilleur = null; $score = PHP_INT_MAX;
    for ($mq = 0; $mq < 8; $mq++) {
        $t = $essai($mq);
        $s = wsm_qr_penalite($t);
        if ($s < $score) { $score = $s; $meilleur = $t; }
    }
    return $meilleur;
}

/** Un QR code en SVG (marge de 4 modules), ou '' si le texte est trop long. */
function wsm_qr_svg(string $texte, string $classe = 'qr-svg'): string {
    $m = wsm_qr_matrice($texte);
    if ($m === null) return '';
    $n = count($m) + 8;
    $d = '';
    foreach ($m as $y => $l) foreach ($l as $x => $s) if ($s) $d .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
    return '<svg class="' . htmlspecialchars($classe, ENT_QUOTES) . '" viewBox="0 0 ' . $n . ' ' . $n . '" shape-rendering="crispEdges" role="img" aria-label="QR code">'
        . '<rect width="' . $n . '" height="' . $n . '" fill="#fff"/><path fill="#000" d="' . $d . '"/></svg>';
}
