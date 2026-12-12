<?php
// ============================================================================
//  agenci_lang/cles.php, l'inventaire des textes de l'espace client Trooper.
//
//    php agenci_lang/cles.php            bilan : clés, manquantes, en trop
//    php agenci_lang/cles.php --json     toutes les clés (avec leurs fichiers),
//                                        pour les donner à traduire
//    php agenci_lang/cles.php --manque nl   les clés sans traduction néerlandaise
//
//  Une clé = un texte français passé en littéral à t(), th(), tn() (espace
//  client) ou wsm_ai_t() (bibliothèque : agenci.php, agenci_api.php,
//  agenci_marques.php, agenci_medias.php, agenci_sms.php, agenci_pages_fb.php, agenci_sms_commercial.php, agenci_emails.php, agenci_produits.php,
//  agenci_catalogues.php, agenci_catalogues_regles.php, agenci_bureaux.php), plus les
//  libellés des constantes (rôles, états, statuts…), traduits à l'affichage. Outil de ligne de
//  commande : il refuse d'être appelé par le web.
// ============================================================================
declare(strict_types=1);
PHP_SAPI === 'cli' || exit;

$api = dirname(__DIR__);
$gen = dirname($api, 2);
$fichiers = array_merge(glob("$gen/trooper/*.php") ?: [], glob("$gen/trooper/pages/*.php") ?: [],
                        ["$api/agenci.php", "$api/agenci_api.php", "$api/agenci_marques.php", "$api/agenci_medias.php", "$api/agenci_envois.php", "$api/agenci_import_charte.php", "$api/agenci_solde.php", "$api/agenci_sms.php", "$api/agenci_pages_fb.php", "$api/agenci_sms_commercial.php", "$api/agenci_emails.php", "$api/agenci_produits.php", "$api/agenci_catalogues.php", "$api/agenci_catalogues_regles.php", "$api/agenci_devis_regles.php", "$api/agenci_devis.php", "$api/agenci_bureaux.php", "$gen/shop/vitrine_agents.php"]);
const CONSTANTES = ['WSM_AI_PROFILS_DEFAUT', 'WSM_AI_ROLES', 'WSM_AI_ETATS', 'WSM_AI_STATUTS_TACHE', 'WSM_AI_SOURCES_DONNEES', 'WSM_AI_DONNEES',
                    'WSM_AI_API_AUTH', 'WSM_AI_API_STATUTS', 'WSM_AI_MEDIA_TYPES', 'WSM_AI_LOGO_ROLES', 'WSM_AI_PORTEES', 'TR_ACTIONS', 'TR_JOURNAL',
                    'VA_BESOINS', 'VA_ACTIVITES', 'VA_TAILLES', 'VA_NIVEAUX'];

$cles = [];
$ajouter = function (string $k, string $ou, bool $html) use (&$cles) {
    if ($k === '') return;
    $cles[$k] ??= ['ou' => [], 'html' => false];
    $cles[$k]['ou'][] = $ou;
    $cles[$k]['html'] = $cles[$k]['html'] || $html;
};
$litteral = function ($tok): ?string {
    if (!is_array($tok) || $tok[0] !== T_CONSTANT_ENCAPSED_STRING) return null;
    $s = $tok[1];
    if ($s[0] === "'") return str_replace(["\\'", '\\\\'], ["'", '\\'], substr($s, 1, -1));
    // 12/12/2026 : « \u{A0} » (espace insécable écrite en échappement) est
    // décodé comme le fait PHP ; stripcslashes ne le connaît pas.
    return preg_replace_callback('/\\\\(u\{[0-9A-Fa-f]+\}|x[0-9A-Fa-f]{1,2}|[0-7]{1,3}|.)/s',
        fn($m) => $m[1][0] === 'u' && strlen($m[1]) > 1 ? mb_chr((int) hexdec(substr($m[1], 2, -1)), 'UTF-8') : stripcslashes('\\' . $m[1]),
        substr($s, 1, -1));
};

foreach ($fichiers as $fichier) {
    $toks = array_values(array_filter(token_get_all((string) file_get_contents($fichier)),
        fn($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    $n = count($toks);
    for ($i = 0; $i < $n; $i++) {
        $t = $toks[$i];
        if (!is_array($t) || $t[0] !== T_STRING || !in_array($t[1], ['t', 'th', 'tn', 'wsm_ai_t', 'vt'], true) || ($toks[$i + 1] ?? null) !== '(') continue;
        $avant = $toks[$i - 1] ?? null;
        if (is_array($avant) && in_array($avant[0], [T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW], true)) continue;
        // Les arguments de premier niveau
        $args = []; $cur = []; $prof = 0;
        for ($j = $i + 2; $j < $n; $j++) {
            $x = $toks[$j];
            if (in_array($x, ['(', '[', '{'], true) || (is_array($x) && in_array($x[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) $prof++;
            if (in_array($x, [')', ']', '}'], true)) { if ($prof === 0) { $args[] = $cur; break; } $prof--; }
            if ($x === ',' && $prof === 0) { $args[] = $cur; $cur = []; continue; }
            $cur[] = $x;
        }
        foreach ($t[1] === 'tn' ? [1, 2] : [0] as $p) {
            $morceaux = []; $ok = true;
            foreach ($args[$p] ?? [] as $k => $x) {          // 'a' . 'b' : littéraux mis bout à bout
                if ($k % 2 === 1) { if ($x !== '.') { $ok = false; break; } continue; }
                $v = $litteral($x);
                if ($v === null) { $ok = false; break; }
                $morceaux[] = $v;
            }
            if ($ok && $morceaux) $ajouter(implode('', $morceaux), basename($fichier) . ':' . $t[2], $t[1] === 'th');
        }
    }
}
// Les libellés des constantes
foreach ([...$fichiers] as $f) {
    $s = (string) file_get_contents($f);
    foreach (CONSTANTES as $c) {
        if (!preg_match('/^\s*const\s+' . $c . '\s*=\s*(\[.*?\]);/ms', $s, $m)) continue;
        $v = eval('return ' . $m[1] . ';');
        foreach ((array) $v as $x) {
            if (is_array($x) && array_is_list($x) && is_string($x[0] ?? null)) $ajouter($x[0], $c, false);   // profils : [nom, modèle, …]
            elseif (is_array($x)) { foreach (['libelle', 'nom', 'label'] as $kk) if (isset($x[$kk]) && is_string($x[$kk])) $ajouter($x[$kk], $c, false); }
            elseif (is_string($x)) $ajouter($x, $c, false);
        }
    }
}
ksort($cles, SORT_STRING);

if (in_array('--json', $argv, true)) {
    echo json_encode(['cles' => $cles], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
    exit;
}
$i = array_search('--manque', $argv, true);
if ($i !== false) {
    $l = (string) ($argv[$i + 1] ?? '');
    $d = is_file(__DIR__ . "/$l.php") ? (array) include __DIR__ . "/$l.php" : [];
    $manque = array_diff_key($cles, $d);
    echo json_encode(array_map(fn($x) => '', $manque), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
    exit;
}
echo count($cles), " textes à traduire\n";
foreach (['pl', 'en', 'nl'] as $l) {
    $d = is_file(__DIR__ . "/$l.php") ? (array) include __DIR__ . "/$l.php" : [];
    printf("  %s : %d traduits, %d manquants, %d en trop\n", $l, count(array_intersect_key($d, $cles)), count(array_diff_key($cles, $d)), count(array_diff_key($d, $cles)));
}
