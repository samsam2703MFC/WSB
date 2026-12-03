<?php
// ============================================================================
//  e2e_vitrine_agents.php : LA VITRINE D'AGENTS IA (Trooper), SANS PANIER.
//
//  Ce test prouve :
//    1. la vitrine n'est allumée que par le design system qui le demande
//       (trooper-agents) : les autres boutiques gardent leur panier ;
//    2. chaque agent a sa page complète : ce qu'il fait gagner (3) et des
//       exemples de ce qu'il produit (2), en français et dans chaque langue ;
//    3. le conseiller de Troop ne recommande que des agents qui existent ;
//    4. l'essai s'ouvre avec les agents cochés (?agents=a,b,c), et
//       l'abonnement commandé depuis l'espace client passe par la fiche
//       (?abonnement=1), la seule porte vers le panier ;
//    5. aucun tiret cadratin « — » dans les textes Trooper (demande du
//       client, 03/12/2026), dans aucune langue ;
//    6. tous les textes de la vitrine sont traduits (pl, en, nl) ;
//    7. le design system « Trooper Shop » (03/12/2026) l'habille : jetons,
//       polices, logos officiels intacts, ombres pleines, un seul jaune.
//
//  Hors ligne, sans serveur ni base.
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$api    = dirname(__DIR__);
$racine = dirname(__DIR__, 4);
$lire   = fn(string $rel) => (string) @file_get_contents($racine . '/' . $rel);
$json   = fn(string $rel) => json_decode($lire($rel), true) ?: [];
$D = '—';

echo "-- 1. le design system allume la vitrine --\n";
$dsT = $json('webshops/trooper-agents/design-system/ds.json');
ok('trooper-agents : vitrine_agents allumée', ($dsT['vitrine_agents'] ?? false) === true);
$autres = [];
foreach (glob($racine . '/webshops/*/design-system/ds.json') ?: [] as $f) {
    if (str_contains($f, '/trooper-agents/')) continue;
    if (!empty((json_decode((string) file_get_contents($f), true) ?: [])['vitrine_agents'])) $autres[] = basename(dirname($f, 2));
}
ok('aucune autre boutique ne perd son panier', $autres === [], $autres);
$index = $lire('generique/shop/index.php');
$layout = $lire('generique/shop/layout.php');
ok("l'accueil passe à la vitrine avant le catalogue", (bool) preg_match("/if \\(\\\$page === '' && va_on\\(\\)\\) \\{\\s*va_page_accueil\\(/", $index));
ok('la fiche d\'un agent ou d\'un pack passe à la vitrine', str_contains($index, 'if (va_on() && va_page_produit($pdo, $S, $lang, $langs, $cartCount, $p)) exit;'));
ok("l'en-tête et le pied de la vitrine remplacent ceux de la boutique",
   substr_count($layout, "function_exists('va_on') && va_on()") === 3 && str_contains($layout, 'va_header(') && str_contains($layout, 'va_footer('));
$va = $lire('generique/shop/vitrine_agents.php');
ok("l'en-tête de la vitrine n'a pas d'icône de panier vide", (bool) preg_match('/if \(\$cartCount > 0\): \?>\s*<a class="va-panier"/', $va));

echo "-- 2. une page par agent : gains et exemples de sorties --\n";
$ag = $json('webshops/trooper-agents/agenci/agenci.json');
$kods = array_column($ag['agents'] ?? [], 'kod');
ok('13 agents', count($kods) === 13, count($kods));
$manque = [];
foreach ($ag['agents'] ?? [] as $a) {
    $g = $a['gains'] ?? []; $s = $a['sorties'] ?? [];
    if (count($g) !== 3 || array_filter($g, fn($x) => trim((string) ($x['chiffre'] ?? '')) === '' || trim((string) ($x['texte'] ?? '')) === '')) $manque[] = $a['kod'] . ':gains';
    if (count($s) !== 2 || array_filter($s, fn($x) => trim((string) ($x['titre'] ?? '')) === '' || trim((string) ($x['demande'] ?? '')) === '' || substr_count((string) ($x['sortie'] ?? ''), "\n") < 4)) $manque[] = $a['kod'] . ':sorties';
    foreach (['pl', 'en', 'nl'] as $l) {
        $t = $a['i18n'][$l] ?? [];
        if (count($t['gains'] ?? []) !== 3) $manque[] = "{$a['kod']}:$l:gains";
        if (count($t['sorties'] ?? []) !== 2) { $manque[] = "{$a['kod']}:$l:sorties"; continue; }
        foreach ($s as $i => $x) if (substr_count((string) $x['sortie'], "\n") !== substr_count((string) ($t['sorties'][$i]['sortie'] ?? ''), "\n")) $manque[] = "{$a['kod']}:$l:sorties[$i] lignes";
    }
}
ok('chaque agent : 3 gains, 2 exemples, traduits en pl/en/nl ligne pour ligne', $manque === [], $manque);

echo "-- 3. le conseiller de Troop --\n";
preg_match_all("/'([a-z-]+)'/", (string) (preg_match('/const VA_BESOINS = \[(.*?)\];\nconst VA_ACTIVITES = \[(.*?)\];/s', $va, $m) ? $m[1] . $m[2] : ''), $mm);
$cites = array_values(array_unique(array_filter($mm[1], fn($k) => !in_array($k, ['emails', 'ventes', 'clients', 'contenus', 'equipe', 'chiffres', 'magasins', 'production', 'services', 'commerce', 'industrie', 'en-ligne'], true))));
ok('il ne recommande que des agents du catalogue', $cites && !array_diff($cites, $kods), array_values(array_diff($cites, $kods)));
ok('chaque agent est recommandable par au moins une réponse', !array_diff($kods, $cites), array_values(array_diff($kods, $cites)));
$js = $lire('generique/shop/vitrine-agents.js');
ok("sa recommandation mène à l'essai, agents cochés", str_contains($js, "D.essai.replace('__', encodeURIComponent(reco.join(',')))") && str_contains($va, "va_essai(['__'])"));
ok('pas plus de trois agents (la limite de l\'essai)', str_contains($va, "'max' => 3") && str_contains($js, 'Math.min(D.max'));

echo "-- 4. essai et abonnement --\n";
$essai = $lire('generique/trooper/pages/essai.php');
ok("l'essai coche les agents de ?agents=a,b,c (au plus la limite)", str_contains($essai, "array_slice(explode(',', (string) \$_GET['agents']), 0, \$max)"));
ok("l'essai coche encore l'agent de ?agent=kod", str_contains($essai, "[(string) \$_GET['agent']]"));
ok("« Commander » (espace client) ouvre l'abonnement sur la fiche", str_contains($lire('generique/backoffice/php-api/agenci.php'), "rawurlencode((string) \$r['slug']) . '?abonnement=1'"));
ok('la fiche ne montre la commande que pour ?abonnement=1', str_contains($va, "if (empty(\$_GET['abonnement'])) return '';") && str_contains($va, 'name="add"'));

echo "-- 5. aucun tiret cadratin --\n";
$avecTiret = function ($x, string $ou) use (&$avecTiret, $D): array {
    if (is_string($x)) return str_contains($x, $D) ? [$ou] : [];
    $r = [];
    if (is_array($x)) foreach ($x as $k => $v) { if ($k === '_opis') continue; $r = array_merge($r, $avecTiret($v, "$ou.$k"), is_string($k) && str_contains($k, $D) ? ["$ou.$k"] : []); }
    return $r;
};
ok('agenci.json', ($t = $avecTiret($ag, 'agenci')) === [], array_slice($t, 0, 5));
ok('katalog.json', ($t = $avecTiret($json('webshops/trooper-agents/katalog/katalog.json'), 'katalog')) === [], array_slice($t, 0, 5));
foreach (['pl', 'en', 'nl'] as $l) {
    $d = include "$api/agenci_lang/$l.php";
    ok("dictionnaire $l (clés et traductions)", ($t = $avecTiret($d, $l)) === [], array_slice($t, 0, 5));
}
$cles = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$api/agenci_lang/cles.php") . ' --json'), true)['cles'] ?? [];
ok('les textes français du code (espace client, vitrine, e-mails)', ($t = array_values(array_filter(array_keys($cles), fn($k) => str_contains($k, $D)))) === [], array_slice($t, 0, 5));
// Les littéraux affichés hors traduction (séparateurs, cases vides) : hors commentaires.
$code = [];
foreach (array_merge(glob("$racine/generique/trooper/*.php") ?: [], glob("$racine/generique/trooper/pages/*.php") ?: [],
                     ["$api/agenci.php", "$api/agenci_api.php", "$racine/generique/shop/vitrine_agents.php", "$racine/generique/shop/vitrine-agents.js"]) as $f) {
    foreach (token_get_all((string) file_get_contents($f)) as $tok) {
        if (is_array($tok) && !in_array($tok[0], [T_COMMENT, T_DOC_COMMENT], true) && str_contains($tok[1], $D)) $code[] = basename($f) . ':' . $tok[2];
    }
}
ok('aucun « — » affiché par le code', $code === [], array_slice($code, 0, 5));
ok('le logo dit « Trooper » aux lecteurs d\'écran', str_contains($lire('webshops/trooper-agents/design-system/assets/logo.svg'), 'aria-label="Trooper"'));

echo "-- 6. les textes de la vitrine sont traduits --\n";
$vit = array_filter($cles, fn($c) => (bool) array_filter($c['ou'], fn($o) => str_starts_with($o, 'vitrine_agents.php') || str_starts_with($o, 'VA_')));
ok('la vitrine a ses textes dans l\'inventaire', count($vit) > 60, count($vit));
foreach (['pl', 'en', 'nl'] as $l) {
    $d = include "$api/agenci_lang/$l.php";
    ok("vitrine traduite en $l", ($m = array_values(array_diff(array_keys($vit), array_keys($d)))) === [], array_slice($m, 0, 5));
}

echo "-- 7. le design system « Trooper Shop » (03/12/2026) habille la vitrine --\n";
$dsDir = "$racine/webshops/trooper-agents/design-system";
ok('ses jetons --trp- sont chargés', in_array('tokens/trooper-shop.css', (array) ($dsT['fichiers'] ?? []), true)
   && str_contains($lire('webshops/trooper-agents/design-system/tokens/trooper-shop.css'), '--trp-shadow-card:   5px 6px 0 #1B1F4B;'));
$fonts = $lire('webshops/trooper-agents/design-system/tokens/fonts.css');
$polices = [];
foreach (['baloo-2-latin-wght-normal', 'baloo-2-latin-ext-wght-normal', 'work-sans-latin-wght-normal', 'work-sans-latin-ext-wght-normal'] as $f) {
    if (!is_file("$dsDir/fonts/$f.woff2") || !str_contains($fonts, "url(fonts/$f.woff2)")) $polices[] = $f;
}
ok('Baloo 2 et Work Sans hébergées ici (latin et latin-ext, pour le polonais)', $polices === [], $polices);
ok('les pages communes de la boutique prennent aussi Work Sans et Baloo 2',
   (bool) preg_match('/:root \{[^}]*--font-sans: var\(--va-text\);[^}]*--font-display: var\(--va-display\);/', $lire('generique/shop/vitrine-agents.css')));
ok('pas de thème sombre : le design system n\'en définit pas', ($dsT['motyw_ciemny'] ?? null) === false);
// Les logos officiels, tels que livrés : ni redessinés, ni recolorés.
$logos = ['troop-logo-clair.svg' => 'e1d3b6a9578fd27fac305123659375428374f325aa2c6d638006243453bc99bb',
          'troop-logo-fonce.svg' => '1b5ff755bf431efff45db28814b9e629437a4ce766bad99d50d9420a8cb52d0c',
          'troop-icone-jaune.svg' => '1f6e44f6881ba26c9238486a3ab16c94417d48728aa02f01740e3fd5de2cbee0'];
$retouches = array_keys(array_filter($logos, fn($h, $f) => @hash_file('sha256', "$dsDir/obrazy/logo/$f") !== $h, ARRAY_FILTER_USE_BOTH));
ok('les logos officiels sont ceux du design system, octet pour octet', $retouches === [], $retouches);
ok("l'en-tête porte le logo clair, le pied le logo foncé", str_contains($va, "va_logo('clair')") && str_contains($va, "va_logo('fonce')"));
$css = $lire('generique/shop/vitrine-agents.css');
$css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
preg_match_all('/box-shadow:\s*([^;}]+)/', $css, $m);
$floues = array_values(array_filter(array_map('trim', $m[1]), fn($v) => !preg_match('/^(none|var\(--va-ombre-(btn|carte)\)|\d+px \d+px 0 var\(--va-ink\))$/', $v)));
ok("l'ombre est pleine et décalée, jamais floue", $m[1] && $floues === [], $floues);
ok('les cartes agent et le bouton principal portent l\'ombre',
   (bool) preg_match('/\.va-carte-agent, \.va-carte-pack \{[^}]*box-shadow: var\(--va-ombre-carte\)/', $css)
   && (bool) preg_match('/\.va-btn--primaire \{[^}]*box-shadow: var\(--va-ombre-btn\)/', $css));
// Un seul bouton jaune par écran : un par bloc de page, jamais dans l'en-tête.
preg_match('/function va_header\(.*?\n}\n/s', $va, $hd);
ok("l'en-tête n'a pas de bouton jaune (le sombre « Essayer »)", isset($hd[0]) && !str_contains($hd[0], 'va-btn--primaire') && str_contains($hd[0], 'va-btn--sombre'));
preg_match_all('/<(section|figure)\b.*?<\/\1>/s', $va, $blocs);
$deux = array_values(array_filter($blocs[0], fn($b) => substr_count($b, 'va-btn--primaire') > 1));
ok('pas deux boutons jaunes dans un même bloc', $deux === [], array_map(fn($b) => substr($b, 0, 80), $deux));
ok('la carte entière est le lien, sans bouton dedans',
   (bool) preg_match("/function va_carte_agent\(.*?return '<a class=\"va-carte va-carte-agent\"(?:(?!va-btn).)*?<\/a>';/s", $va));

echo "\n" . ($fail === 0 ? "OK : $pass assertions" : "ÉCHEC : $fail sur " . ($pass + $fail)) . "\n";
exit($fail === 0 ? 0 : 1);
