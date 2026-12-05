<?php
// ============================================================================
//  Trooper — les textes de l'écran et leurs traductions (lot 3 du socle, Task 4).
//      php bin/textes.php              relève les textes, écrit public/lang/<langue>.json, dit ce qui manque
//      php bin/textes.php --verifier   n'écrit rien : dit ce qui manque, et si un .json n'est plus à jour
//  Relève chaque tr_t('…') des fichiers PHP de src/ et public/ (le texte en toutes lettres, ou une constante déclarée
//  par const dans ces fichiers) et chaque t('…') des fichiers JS de public/ (en toutes lettres). Les dictionnaires
//  sont lang/pl.php, lang/en.php, lang/nl.php (texte français => traduction) ; public/lang/<langue>.json reprend les
//  textes de l'écran (ceux des t('…')), triés. Sort en erreur (code 1) en listant, par langue : les textes sans
//  traduction, les traductions dont les valeurs (%s, %d) ne sont pas celles du texte, les traductions d'un texte qui
//  n'est plus dans le code ; et tout tiret cadratin, tout appel sans texte en toutes lettres, tout .json pas à jour.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || define('TROOPER', 1);

$racine = dirname(__DIR__);
$verifier = in_array('--verifier', $argv, true);
$traduites = ['pl', 'en', 'nl'];
$problemes = [];
$cadratin = "\u{2014}";

/** Les fichiers d'un dossier, récursivement, d'une extension. */
$fichiers = function (string $dossier, string $ext): array {
    $liste = [];
    if (!is_dir($dossier)) return $liste;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->isFile() && strtolower($f->getExtension()) === $ext) $liste[] = $f->getPathname();
    sort($liste);
    return $liste;
};
$relatif = fn(string $f): string => substr($f, strlen($racine) + 1);

/** Le contenu d'une chaîne PHP littérale (T_CONSTANT_ENCAPSED_STRING), sans l'évaluer. */
$chainePhp = function (string $jeton): string {
    $dedans = substr($jeton, 1, -1);
    return $jeton[0] === "'" ? strtr($dedans, ['\\\\' => '\\', "\\'" => "'"]) : stripcslashes($dedans);
};

// --- 1. Les textes du code -----------------------------------------------------------------------------------------
$php = array_merge($fichiers("$racine/src", 'php'), $fichiers("$racine/public", 'php'));
$jetons = [];
foreach ($php as $f) $jetons[$f] = token_get_all((string) file_get_contents($f));

// Les constantes const NOM = '…'; des fichiers relevés (un texte peut passer par elles : TR_SMS_MESSAGE…).
$constantes = [];
$significatifs = fn(array $toks): array => array_values(array_filter($toks, fn($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
$sig = [];
foreach ($jetons as $f => $toks) {
    $s = $sig[$f] = $significatifs($toks);
    for ($i = 0, $n = count($s); $i + 3 < $n; $i++) {
        if (is_array($s[$i]) && $s[$i][0] === T_CONST && is_array($s[$i + 1]) && $s[$i + 2] === '='
            && is_array($s[$i + 3]) && $s[$i + 3][0] === T_CONSTANT_ENCAPSED_STRING && ($s[$i + 4] ?? null) === ';') {
            $constantes[$s[$i + 1][1]] = $chainePhp($s[$i + 3][1]);
        }
    }
}

$textes = [];      // texte français => ['ou' => première place, 'ecran' => relevé dans un .js]
$noter = function (string $texte, string $ou, bool $ecran) use (&$textes): void {
    $textes[$texte] ??= ['ou' => $ou, 'ecran' => false];
    if ($ecran) $textes[$texte]['ecran'] = true;
};
/** Les tr_t(…) d'une suite de jetons : [[texte|null, ligne]] ; null : pas un texte en toutes lettres (ni une constante
 *  connue), ou un texte suivi d'autre chose qu'une virgule ou la parenthèse (« 'a' . $b »). */
$appels = function (array $s) use ($chainePhp, &$constantes): array {
    $l = [];
    for ($i = 0, $n = count($s); $i < $n; $i++) {
        if (!is_array($s[$i]) || $s[$i][0] !== T_STRING || $s[$i][1] !== 'tr_t' || ($s[$i + 1] ?? null) !== '(') continue;
        $avant = $s[$i - 1] ?? null;
        if (is_array($avant) && in_array($avant[0], [T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NULLSAFE_OBJECT_OPERATOR], true)) continue;
        $arg = $s[$i + 2] ?? null;
        $texte = null;
        if (is_array($arg) && $arg[0] === T_CONSTANT_ENCAPSED_STRING) $texte = $chainePhp($arg[1]);
        elseif (is_array($arg) && $arg[0] === T_STRING && isset($constantes[$arg[1]])) $texte = $constantes[$arg[1]];
        if (!in_array($s[$i + 3] ?? null, [',', ')'], true)) $texte = null;
        $l[] = [$texte, $s[$i][2]];
    }
    return $l;
};
foreach ($sig as $f => $s) {
    foreach ($appels($s) as [$texte, $ligne]) {
        $ou = $relatif($f) . ":$ligne";
        if ($texte === null) $problemes[] = "tr_t sans texte en toutes lettres : $ou";
        else $noter($texte, $ou, false);
    }
}
// Les tests (tests/*.php) ne demandent aucune traduction, mais ceux qu'ils traduisent ne sont pas « hors du code ».
$desTests = [];
foreach ($fichiers("$racine/tests", 'php') as $f) {
    foreach ($appels($significatifs(token_get_all((string) file_get_contents($f)))) as [$texte]) if ($texte !== null) $desTests[$texte] = true;
}

// Les t('…') des écrans (public/**/*.js ; i18n.js est le mécanisme lui-même).
$chaineJs = function (string $dedans): string {
    return preg_replace_callback('/\\\\(u\{[0-9a-fA-F]+\}|u[0-9a-fA-F]{4}|x[0-9a-fA-F]{2}|.)/su', function ($m) {
        $e = $m[1];
        if ($e[0] === 'u' && strlen($e) > 1) return mb_chr((int) hexdec(trim(substr($e, 1), '{}')), 'UTF-8');
        if ($e[0] === 'x' && strlen($e) === 3) return mb_chr((int) hexdec(substr($e, 1)), 'UTF-8');
        return ['n' => "\n", 't' => "\t", 'r' => "\r", '0' => "\0"][$e] ?? $e;
    }, $dedans);
};
foreach ($fichiers("$racine/public", 'js') as $f) {
    if (basename($f) === 'i18n.js') continue;
    $src = (string) file_get_contents($f);
    if (!preg_match_all('/(?<![\w.$])t\(\s*(?:\'((?:[^\'\\\\\n]|\\\\.)*)\'|"((?:[^"\\\\\n]|\\\\.)*)"|([^)\s]))/u', $src, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) continue;
    foreach ($m as $x) {
        $ligne = substr_count(substr($src, 0, $x[0][1]), "\n") + 1;
        $ou = $relatif($f) . ":$ligne";
        if (isset($x[1]) && $x[1][1] >= 0) $noter($chaineJs($x[1][0]), $ou, true);
        elseif (isset($x[2]) && $x[2][1] >= 0) $noter($chaineJs($x[2][0]), $ou, true);
        else $problemes[] = "t( sans texte en toutes lettres : $ou";
    }
}
ksort($textes, SORT_STRING);
// Une clé à contexte (« personne\x04Nom », src/langues.php TR_CONTEXTE) : le français est ce qui suit le \x04.
$francais = fn(string $cle): string => ($p = strpos($cle, "\x04")) === false ? $cle : substr($cle, $p + 1);
$lisible = fn(string $cle): string => ($p = strpos($cle, "\x04")) === false ? $cle : substr($cle, $p + 1) . ' [' . substr($cle, 0, $p) . ']';
foreach ($textes as $texte => $o) {
    if (trim($francais($texte)) === '') $problemes[] = "texte vide : {$o['ou']}";
    if (str_contains($texte, $cadratin)) $problemes[] = "tiret cadratin dans le texte « {$lisible($texte)} » : {$o['ou']}";
}

// --- 2. Les traductions --------------------------------------------------------------------------------------------
/** Les valeurs d'un texte : [numéro => s|d] (%s, %d, %2$s ; %% n'en est pas une). */
$valeurs = function (string $t): array {
    preg_match_all('/%(?:(\d+)\$)?([sd%])/', $t, $m, PREG_SET_ORDER);
    $v = []; $n = 0;
    foreach ($m as $x) {
        if ($x[2] === '%') continue;
        $v[$x[1] !== '' ? (int) $x[1] : ++$n] = $x[2];
    }
    ksort($v);
    return $v;
};
$json = [];
foreach ($traduites as $l) {
    $f = "$racine/lang/$l.php";
    $dico = is_file($f) ? include $f : null;
    if (!is_array($dico)) { $problemes[] = "lang/$l.php : absent ou illisible (il rend un tableau texte => traduction)"; $dico = []; }
    $manque = [];
    foreach ($textes as $texte => $o) {
        $tr = $dico[$texte] ?? '';
        if (!is_string($tr) || trim($tr) === '') { $manque[] = "  - {$lisible($texte)}   ({$o['ou']})"; continue; }
        if (str_contains($tr, $cadratin)) $problemes[] = "$l : tiret cadratin dans la traduction de « {$lisible($texte)} »";
        if ($valeurs($tr) !== $valeurs($francais($texte))) $problemes[] = "$l : les valeurs (%s, %d) de la traduction de « {$lisible($texte)} » ne sont pas celles du texte";
        if ($o['ecran']) $json[$l][$texte] = $tr;
    }
    if ($manque) $problemes[] = "$l : " . count($manque) . " texte(s) sans traduction\n" . implode("\n", $manque);
    $vieux = array_diff_key($dico, $textes, $desTests);
    if ($vieux) $problemes[] = "$l : " . count($vieux) . " traduction(s) d'un texte qui n'est plus dans le code\n"
        . implode("\n", array_map(fn($t) => '  - ' . $lisible((string) $t), array_keys($vieux)));
}

// --- 3. Les dictionnaires de l'écran -------------------------------------------------------------------------------
foreach ($traduites as $l) {
    $d = $json[$l] ?? [];
    ksort($d, SORT_STRING);
    $contenu = json_encode((object) $d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    $cible = "$racine/public/lang/$l.json";
    if ($verifier) {
        if (!is_file($cible) || file_get_contents($cible) !== $contenu) $problemes[] = "public/lang/$l.json n'est pas à jour : php bin/textes.php";
    } else {
        @mkdir(dirname($cible), 0775, true);
        if (!is_file($cible) || file_get_contents($cible) !== $contenu) { file_put_contents($cible, $contenu); echo "écrit : public/lang/$l.json\n"; }
    }
}

$ecran = count(array_filter($textes, fn($o) => $o['ecran']));
echo count($textes) . " textes ($ecran à l'écran, " . (count($textes) - $ecran) . " du serveur seulement) ; langues : " . implode(', ', $traduites) . "\n";
if ($problemes) {
    echo implode("\n", $problemes) . "\n";
    exit(1);
}
echo "tout est traduit" . ($verifier ? ", les .json sont à jour" : '') . "\n";
exit(0);
