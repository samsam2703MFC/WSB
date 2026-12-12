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
//    7. le design system « Trooper Shop », réadapté en style Apple le
//       03/12/2026 (mêmes couleurs, même typo), l'habille : jetons, polices,
//       logos officiels intacts, un filet de 1 px, des ombres floues et
//       légères, pas de pilules, un seul jaune ;
//    8. l'espace client (/trooper/) prend le même habit : jetons, logos,
//       Troop dont l'humeur dit l'état, un seul jaune par écran.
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
ok("l'essai coche les agents de ?agents=a,b,c (au plus la limite)", str_contains($essai, "array_slice(explode(',', \$_GET['agents']), 0, \$max)"));
ok("l'essai coche encore l'agent de ?agent=kod", str_contains($essai, "is_string(\$_GET['agent'] ?? null) ? [\$_GET['agent']]"));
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
// Bureaux (12/12/2026) : pages/bureaux.php, pages/bureau.php et bureaux_atelier.php viennent des deux glob.
$code = [];
foreach (array_merge(glob("$racine/generique/trooper/*.php") ?: [], glob("$racine/generique/trooper/pages/*.php") ?: [],
                     ["$api/agenci.php", "$api/agenci_api.php", "$api/agenci_marques.php", "$api/agenci_medias.php", "$api/agenci_produits.php", "$api/agenci_catalogues.php", "$api/agenci_catalogues_regles.php", "$api/agenci_devis_regles.php", "$api/agenci_devis.php", "$api/agenci_bureaux.php", "$api/qr.php", "$racine/generique/trooper/catalogue.css", "$racine/generique/trooper/devis.css", "$racine/generique/trooper/bureaux.css", "$racine/generique/shop/vitrine_agents.php", "$racine/generique/shop/vitrine-agents.js"]) as $f) {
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

echo "-- 7. le design system « Trooper Shop », style Apple, habille la vitrine --\n";
$dsDir = "$racine/webshops/trooper-agents/design-system";
$jetons = $lire('webshops/trooper-agents/design-system/tokens/trooper-shop.css');
ok('ses jetons --trp- sont chargés', in_array('tokens/trooper-shop.css', (array) ($dsT['fichiers'] ?? []), true) && str_contains($jetons, '--trp-ink:         #1B1F4B;'));
ok('les couleurs et la typo du design system restent (marine, jaune, lavande, beige ; Baloo 2, Work Sans)',
   str_contains($jetons, '--trp-brand:       #FFC933;') && str_contains($jetons, '--trp-page:        #F6F6FF;') && str_contains($jetons, '--trp-beige:       #ECE4DB;')
   && str_contains($jetons, "--trp-font-display: 'Baloo 2'") && str_contains($jetons, "--trp-font-text:    'Work Sans'"));
// Le style Apple : un filet de 1 px, des ombres floues et légères (jamais
// pleines ni décalées), pas de pilules.
preg_match_all('/--trp-shadow-[a-z]+:\s*([^;]+);/', $jetons, $om);
$pleines = array_values(array_filter($om[1], fn($v) => !str_contains($v, 'rgba(') || preg_match('/\d+px \d+px 0 #/', $v)));
ok('les ombres du design system sont floues et légères', count($om[1]) >= 3 && $pleines === [], $pleines);
ok('un seul trait, de 1 px', str_contains($jetons, '--trp-border: 1px;') && !str_contains($jetons, '--trp-border-strong') && !str_contains($jetons, '--trp-radius-pill'));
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
ok("l'en-tête blanc et le pied lavande portent le logo clair", substr_count($va, "va_logo('clair')") === 2 && !str_contains($va, "va_logo('fonce')"));
/** Ce qu'une feuille Apple ne fait pas : contour de plus de 1 px, ombre hors des jetons, pilule. */
$horsApple = function (string $css, string $pre): array {
    $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
    $css = (string) preg_replace('/\.sablier \{[^}]*\}/', '', $css);  // un anneau qui tourne, pas un contour
    $h = [];
    preg_match_all('/\bborder(?:-(?:top|right|bottom|left))?:\s*([^;}]+)/', $css, $b);
    foreach ($b[1] as $v) if (preg_match('/\b([2-9]|\d{2,})px solid\b/', $v) && !preg_match('/^2px solid transparent$/', trim($v)) && !str_contains($v, 'border-top-color')) $h[] = 'border: ' . trim($v);
    preg_match_all('/box-shadow:\s*([^;}]+)/', $css, $o);
    foreach ($o[1] as $v) if (!preg_match('/^(none|var\(--' . $pre . '-(ombre-[a-z]+|anneau)\))$/', trim($v))) $h[] = 'box-shadow: ' . trim($v);
    if (preg_match_all('/border-radius:\s*(999px|9999px)/', $css, $p)) $h[] = 'pilule';
    return $h;
};
$vcss = $lire('generique/shop/vitrine-agents.css');
ok('la vitrine : un filet de 1 px, des ombres légères par les jetons, pas de pilules', ($x = $horsApple($vcss, 'va')) === [], $x);
ok('les cartes agent portent l\'ombre légère, qui grandit au survol ; le bouton principal n\'en a pas',
   (bool) preg_match('/\.va-carte-agent, \.va-carte-pack \{[^}]*box-shadow: var\(--va-ombre-carte\)/', $vcss)
   && (bool) preg_match('/\.va-carte-agent:hover, \.va-carte-pack:hover \{[^}]*box-shadow: var\(--va-ombre-survol\)/', $vcss)
   && !preg_match('/\.va-btn--primaire[^{]*\{[^}]*box-shadow/', $vcss));
// Un seul bouton jaune par écran : un par bloc de page, jamais dans l'en-tête.
preg_match('/function va_header\(.*?\n}\n/s', $va, $hd);
ok("l'en-tête n'a pas de bouton jaune (le sombre « Essayer »)", isset($hd[0]) && !str_contains($hd[0], 'va-btn--primaire') && str_contains($hd[0], 'va-btn--sombre'));
preg_match_all('/<(section|figure)\b.*?<\/\1>/s', $va, $blocs);
$deux = array_values(array_filter($blocs[0], fn($b) => substr_count($b, 'va-btn--primaire') > 1));
ok('pas deux boutons jaunes dans un même bloc', $deux === [], array_map(fn($b) => substr($b, 0, 80), $deux));
ok('la carte entière est le lien, sans bouton dedans',
   (bool) preg_match("/function va_carte_agent\(.*?return '<a class=\"va-carte va-carte-agent\"(?:(?!va-btn).)*?<\/a>';/s", $va));

echo "-- 8. l'espace client (/trooper/) prend le même habit --\n";
$tcss = $lire('generique/trooper/trooper.css');
$tlib = $lire('generique/trooper/lib.php');
ok("sa feuille lit les jetons --trp- du design system, avec des valeurs de secours",
   str_contains($tcss, '--t-ombre-carte: var(--trp-shadow-card, 0 1px 2px rgba(27, 31, 75, .04)') && str_contains($tcss, "--t-display: var(--trp-font-display, 'Baloo 2'")
   && str_contains($tcss, "--t-font: var(--trp-font-text, 'Work Sans'") && str_contains($tcss, '--t-sun: var(--trp-brand, #FFC933);'));
ok('un filet de 1 px, des ombres légères par les jetons, pas de pilules', ($x = $horsApple($tcss, 't')) === [], $x);
$tcssN = (string) preg_replace('~/\*.*?\*/~s', '', $tcss);
ok('les cartes agent portent l\'ombre légère ; le bouton principal n\'en a pas',
   (bool) preg_match('/\.carte\.poste \{[^}]*box-shadow: var\(--t-ombre-carte\)/', $tcssN)
   && (bool) preg_match('/\.agent-tuile \{[^}]*box-shadow: var\(--t-ombre-carte\)/', $tcssN)
   && !preg_match('/\.btn\.primaire[^{]*\{[^}]*box-shadow/', $tcssN));
ok("l'en-tête et le pied portent le logo clair",
   str_contains($tlib, "'obrazy/logo/troop-logo-' . \$variante . '.svg'") && str_contains($tlib, "tr_logo('clair', 22)") && str_contains($tlib, "'\">' . tr_logo() . '</a>'"));
ok('Troop est là, et son humeur dit l\'état (accueil, pages publiques, pages vides)',
   str_contains($tlib, "'obrazy/postes/assistant-direction-h' . \$h . '.svg'") && str_contains($lire('generique/trooper/pages/accueil.php'), 'tr_troop($humeur')
   && str_contains($tlib, 'tr_troop(3, 104)') && str_contains($lire('generique/trooper/pages/connexion.php'), 'tr_troop(1'));
foreach (glob("$racine/webshops/trooper-agents/design-system/obrazy/postes/assistant-direction-h[1-5].svg") as $f) $h5[] = basename($f);
ok('les cinq humeurs de Troop existent', count($h5 ?? []) === 5);
// Un seul bouton jaune par écran : les listes (un bouton par agent ou par
// automatisation) n'en ont pas ; la mise en route et la page d'un agent le
// donnent à une seule étape.
$jauneEnListe = array_values(array_filter(['mes-agents', 'agents', 'automatisations'], function ($p) use ($lire) {
    preg_match_all('/<\?php foreach.*?endforeach; \?>/s', $lire("generique/trooper/pages/$p.php"), $boucles);
    return (bool) array_filter($boucles[0], fn($b) => str_contains($b, 'primaire'));
}));
ok('pas de bouton jaune répété dans une liste', $jauneEnListe === [], $jauneEnListe);
$poste = $lire('generique/trooper/pages/poste.php');
ok('configurer, tester, activer : un seul jaune, à l\'étape où l\'on en est',
   !str_contains($poste, 'class="btn primaire"') && substr_count($poste, '<?= $bouton(') === 3 && str_contains($lire('generique/trooper/pages/admin.php'), "? 'sombre' : 'primaire'"));
// Les pages de la marque : Marque, Magasins, Rejoindre, Médiathèque, et media
// (les fichiers, servis après contrôle, sans HTML).
$tr = "$racine/generique/trooper";
$idx = $lire('generique/trooper/index.php');
foreach (['marque', 'magasins', 'rejoindre'] as $pg) ok("la page $pg est routée", str_contains($idx, "'$pg'") && is_file("$tr/pages/$pg.php"));
ok('rejoindre est publique, media ne l\'est pas', preg_match("/TR_PUBLIQUES = \[[^\]]*'rejoindre'/", $idx) && !preg_match("/TR_PUBLIQUES = \[[^\]]*'media'/", $idx));
ok('l\'entreprise ne porte plus le ton', !str_contains((string) file_get_contents("$tr/pages/entreprise.php"), 'name="ton"'));
foreach (['magasins', 'rejoindre'] as $pg) ok("$pg : au plus un bouton jaune", is_file("$tr/pages/$pg.php") && substr_count((string) file_get_contents("$tr/pages/$pg.php"), 'primaire') <= 1);
// La page Marque a deux boutons jaunes, jamais ensemble : « Appliquer la proposition » dans la vue de comparaison
// (qui remplace le formulaire de la charte), « Enregistrer la charte » dans l'autre ; l'import (dépôts, « Lire la charte ») n'en a aucun.
$pmq = is_file("$tr/pages/marque.php") ? (string) file_get_contents("$tr/pages/marque.php") : '';
$posCmp = (int) strpos($pmq, '<?php if ($proposition): ?>'); $posAutre = (int) strpos($pmq, '<?php else: ?>', $posCmp);
$vueCmp = substr($pmq, $posCmp, $posAutre - $posCmp); $vueForm = substr($pmq, $posAutre);
$posImp = (int) strpos($pmq, '<section class="carte import-charte">'); $blocImp = substr($pmq, $posImp, (int) strpos($pmq, '</section>', $posImp) - $posImp);
ok('marque : la vue de comparaison a un seul bouton jaune, « Appliquer la proposition », et aucun autre', substr_count($vueCmp, 'primaire') === 1 && preg_match('/class="btn primaire"[^>]*name="appliquer"/', $vueCmp) === 1 && !str_contains($vueCmp, 'Enregistrer la charte'));
ok('marque : le formulaire de la charte a le sien, le bloc d\'import aucun (dépôts et « Lire la charte » secondaires)',
   substr_count($vueForm, 'primaire') === 1 && str_contains($vueForm, 'Enregistrer la charte') && $blocImp !== '' && !str_contains($blocImp, 'primaire') && str_contains($blocImp, 'name="lire"') && str_contains($blocImp, 'data-envoi='));
ok('marque : la proposition d\'exemple est marquée, le coût estimé est affiché, rien ne s\'applique sans POST du propriétaire',
   str_contains($pmq, "tr_tag(t('exemple')") && str_contains($pmq, 'wsm_ai_charte_estimer(') && str_contains($pmq, 'wsm_ai_charte_appliquer(') && str_contains($pmq, 'wsm_ai_charte_lire(') && str_contains($pmq, "if (!\$proprio) tr_aller('marque'"));
foreach (['mediatheque', 'media'] as $pg) ok("la page $pg est routée", str_contains($idx, "'$pg'") && is_file("$tr/pages/$pg.php"));
ok('ni mediatheque ni media ne sont publiques', !preg_match("/TR_PUBLIQUES = \[[^\]]*'(mediatheque|media)'/", $idx));
ok('mediatheque : au plus un bouton jaune', is_file("$tr/pages/mediatheque.php") && substr_count((string) file_get_contents("$tr/pages/mediatheque.php"), 'primaire') <= 1);
ok('le menu donne la Médiathèque après la Marque', str_contains($tlib, "'marque' => t('Marque'), 'mediatheque' => t('Médiathèque')"));
$pmt = is_file("$tr/pages/mediatheque.php") ? (string) file_get_contents("$tr/pages/mediatheque.php") : '';
ok('la médiathèque : envoi en multipart, vignettes paresseuses, icône pour document et vidéo',
   str_contains($pmt, 'enctype="multipart/form-data"') && str_contains($pmt, 'loading="lazy"') && str_contains($pmt, 'wsm_ai_media_ajouter(') && str_contains($pmt, "'document', 'video'"));
$pmd = is_file("$tr/pages/media.php") ? (string) file_get_contents("$tr/pages/media.php") : '';
ok('media : aucun HTML, les en-têtes de la spec, un nom assaini, readfile puis exit',
   $pmd !== '' && !str_contains($pmd, 'tr_head(') && !str_contains($pmd, 'tr_foot(') && str_contains($pmd, 'wsm_ai_media_fichier(')
   && str_contains($pmd, "header('X-Content-Type-Options: nosniff')") && str_contains($pmd, "header('Cache-Control: private, max-age=300')")
   && str_contains($pmd, '[^A-Za-z0-9._-]') && str_contains($pmd, 'readfile(') && str_contains($pmd, 'http_response_code(404)') && str_contains($pmd, 'session_write_close()'));
$tcssN2 = (string) preg_replace('~/\*.*?\*/~s', '', $tcss);
ok('la grille de vignettes : proportion fixe (pas de saut de mise en page), colonnes souples',
   (bool) preg_match('/\.grille-medias \{[^}]*grid-template-columns: repeat\(auto-fill, minmax\(/', $tcssN2) && (bool) preg_match('/\.media-vignette \{[^}]*aspect-ratio:/', $tcssN2));
ok("le texte de l'accueil sans alerte est traduit",
   count(array_filter(['pl', 'en', 'nl'], fn($l) => isset((require "$api/agenci_lang/$l.php")['Tout est en ordre : rien ne demande votre attention.']))) === 3);

echo "-- 9. la recharge Trooper n'est pas un produit de vitrine --\n";
$kat = $json('webshops/trooper-agents/katalog/katalog.json');
$rech = array_values(array_filter($kat['produits'] ?? $kat['produkty'] ?? [], fn($p) => ($p['id'] ?? '') === 'tr-recharge'))[0] ?? [];
ok('tr-recharge : 1 zł TTC, TVA 23 %, ukryty (hors vitrine et rayons)', ($rech['cena'] ?? 0) == 1 && ($rech['vat'] ?? 0) == 0.23 && ($rech['ukryty'] ?? false) === true, $rech);
ok('tr-recharge : nommé « Recharge Trooper » / « Doładowanie Trooper »', ($rech['teksty']['fr']['name'] ?? '') === 'Recharge Trooper' && ($rech['teksty']['pl']['name'] ?? '') === 'Doładowanie Trooper');
ok('la vitrine ne le liste pas : elle lit wsm_shop_products (shop_visible = 1)', !str_contains($va, 'tr-recharge'));

echo "-- 10. le solde dans Consommation : un seul bouton jaune, pas de tiret cadratin --\n";
$conso = $lire('generique/trooper/pages/conso.php');
ok('conso : la carte Solde est en tête et la page n\'a pas de bouton jaune propre', str_contains($conso, 'tr_solde_carte($ctx, $pdo)') && substr_count($conso, 'primaire') === 0);
$carte = substr($tlib, (int) strpos($tlib, 'function tr_solde_carte'), (int) strpos($tlib, 'function tr_solde_bandeau') - (int) strpos($tlib, 'function tr_solde_carte'));
ok('la carte Solde : « Recharger » est le seul bouton jaune, et seulement pour qui peut recharger', substr_count($carte, 'btn primaire') === 1 && str_contains($carte, 'tr_admin($ctx)'));
ok('le bandeau de solde bas est un lien, jamais un bouton', !str_contains(substr($tlib, (int) strpos($tlib, 'function tr_solde_bandeau'), 700), 'btn'));
ok('le texte de Consommation ne promet plus un refus sans condition', !str_contains($conso, 'Une tâche qui dépasserait le budget restant est refusée avant de commencer'));
foreach (['generique/trooper/pages/conso.php', 'generique/trooper/pages/recharge.php', 'generique/trooper/README.md', 'generique/backoffice/php-api/agenci_solde.php'] as $f10)
    ok("$f10 : aucun tiret cadratin visible", !str_contains($lire($f10), "\u{2014}"));

echo "\n" . ($fail === 0 ? "OK : $pass assertions" : "ÉCHEC : $fail sur " . ($pass + $fail)) . "\n";
exit($fail === 0 ? 0 : 1);
