<?php
// ============================================================================
//  Trooper — le thème de chaque client (lot 3 du socle, Task 6) : src/theme.php, api/theme.php, api/manifest.php,
//  api/fichier.php. Sans réseau : SQLite, vraies pages (php -S). Port 18968 (le site).
//      php trooper/tests/theme.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " : $detail" : '') . "\n"; }
}
set_exception_handler(function (Throwable $e): void {
    global $ok, $ko;
    echo "  ✗ arrêt : " . get_class($e) . ' : ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    echo "\n$ok réussis, " . ($ko + 1) . " échoués\n";
    exit(1);
});

$tmp = tr_test_config('theme');
$racine = dirname(__DIR__);

/** Le CSS du thème du client $c (fixé le temps de l'appel). */
$css = function (int $c): string { $avant = tr_client(); tr_client_fixer($c); try { return tr_theme_css(tr_theme()); } finally { tr_client_fixer($avant); } };
/** Le manifeste de l'appli du client $c. */
$manifeste = function (int $c): array { $avant = tr_client(); tr_client_fixer($c); try { return tr_theme_manifeste(tr_theme()); } finally { tr_client_fixer($avant); } };

// Le client 2, son dirigeant ; une session pour chacun.
$id2 = tr_client_creer('Client 2', 'client-2', '+32470009902');
$pdg = fn(int $c) => (int) tr_val_brut("SELECT id FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg' ORDER BY id LIMIT 1", [$c]);
$cookieClient1 = tr_test_session(1, $pdg(1));
$cookieClient2 = tr_test_session($id2, $pdg($id2));

$ps = 18968;
tr_test_serveur("$racine/public", $ps, $tmp);
$n = 0;
/** Une requête au site : [code HTTP, corps, en-têtes (minuscules)]. */
$requete = function (string $methode, string $chemin, ?array $corps, string $cookie = '') use ($ps, &$n): array {
    $ch = curl_init("http://127.0.0.1:$ps$chemin");
    $h = ['X-Forwarded-For: 198.18.' . intdiv(++$n, 250) . '.' . ($n % 250 + 1)];
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; $h[] = 'X-Trooper: 1'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps)); }
    if ($cookie !== '') $h[] = 'Cookie: ' . $cookie;
    $entetes = [];
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60,
        CURLOPT_HEADERFUNCTION => function ($ch, string $l) use (&$entetes): int {
            if (str_contains($l, ':')) { [$k, $v] = explode(':', $l, 2); $entetes[strtolower(trim($k))] = trim($v); }
            return strlen($l);
        }]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, $r, $entetes];
};
$get = fn(string $chemin, string $cookie = '') => $requete('GET', $chemin, null, $cookie);

echo "Le thème du client (le brief)\n";
ok('sans thème : le défaut', str_contains($css(1), '--') && !str_contains($css(1), 'Gotham'));
tr_reglage_ecrire('theme', json_encode(['couleurs' => ['--accent' => '#B03048'], 'nom_app' => 'Troop', 'polices' => [['famille' => 'Essai', 'fichier' => 'essai.woff2', 'graisse' => '400']]]));
ok('la couleur du client', str_contains($css(1), '--accent:#B03048'));
ok('la police du client', str_contains($css(1), "font-family:'Essai'") && str_contains($css(1), 'api/fichier.php?f=theme/essai.woff2'));
ok('manifeste au nom du client', $manifeste(1)['name'] === 'Troop');
file_put_contents(tr_donnees('theme') . '/essai.woff2', 'wOF2 police d\'essai');
ok('fichier du client 1 : 404 pour le client 2', $get('/api/fichier.php?f=theme/essai.woff2', $cookieClient2)[0] === 404);
ok('chemin hors dossier refusé', $get('/api/fichier.php?f=../cles/maitre.key', $cookieClient1)[0] === 404);
ok('couleur invalide refusée', !tr_theme_valide(['couleurs' => ['--accent' => 'red;}body{']]));


echo "Le thème Trooper par défaut\n";
$racineDepot = dirname($racine);
$trooperCss = (string) file_get_contents("$racineDepot/generique/trooper/trooper.css");
$valeur = fn(string $v) => preg_match('/--' . preg_quote($v, '/') . ':\s*var\([^,]+,\s*(#[0-9A-Fa-f]{6})\)/', $trooperCss, $m) ? strtoupper($m[1]) : '';
$attendu = ['--accent' => 't-sun', '--color-text' => 't-ink', '--color-text-muted' => 't-soft', '--color-bg' => 't-page', '--color-surface' => 't-card',
    '--color-border' => 't-line', '--ok' => 't-ok', '--alerte' => 't-err'];
$ecarts = array_filter($attendu, fn($t, $v) => TR_THEME_DEFAUT['couleurs'][$v] !== $valeur($t), ARRAY_FILTER_USE_BOTH);
ok('les couleurs du défaut sont celles de generique/trooper/trooper.css', !$ecarts, json_encode($ecarts));
ok('… les cinq séries des graphiques en font partie', count(array_filter(array_keys(TR_THEME_DEFAUT['couleurs']), fn($k) => str_starts_with($k, '--chart-'))) === 5);
ok('… les polices du système, le nom « Trooper »', TR_THEME_POLICES_SYSTEME === 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif'
    && TR_THEME_DEFAUT['nom_app'] === 'Trooper' && TR_THEME_DEFAUT['polices'] === []);
$cssDefaut = tr_theme_css(TR_THEME_DEFAUT);
ok('… sa feuille : les couleurs, le texte sur la couleur principale (l\'encre), les polices du système',
    str_contains($cssDefaut, '--accent:#FFC933') && str_contains($cssDefaut, '--sur-accent:#1B1F4B')
    && str_contains($cssDefaut, '--font-ui:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif') && !str_contains($cssDefaut, '@font-face'), $cssDefaut);
ok('… le texte sur une couleur principale foncée : le blanc', str_contains(tr_theme_css(['couleurs' => ['--accent' => '#1B1F4B']] + TR_THEME_DEFAUT), '--sur-accent:#FFFFFF'));
$mDefaut = tr_theme_manifeste(TR_THEME_DEFAUT);
ok('… son manifeste : Trooper, ses icônes, l\'appli un dossier au-dessus', $mDefaut['name'] === 'Trooper' && $mDefaut['short_name'] === 'Trooper'
    && $mDefaut['start_url'] === '../?source=pwa' && $mDefaut['scope'] === '../' && $mDefaut['id'] === './'
    && $mDefaut['icons'][0]['src'] === '../troop-192.png' && $mDefaut['background_color'] === '#FFFFFF' && $mDefaut['theme_color'] === '#F6F6FF');

echo "La forme d'un thème\n";
$refuse = fn(array $t) => !tr_theme_valide($t);
ok('une partie du thème suffit (le reste : le défaut)', tr_theme_valide(['couleurs' => ['--accent' => '#b03048']]) && tr_theme_valide([]));
ok('… une couleur en minuscules : rangée en majuscules', tr_theme_normaliser(['couleurs' => ['--accent' => '#b03048']], true)['couleurs']['--accent'] === '#B03048');
ok('couleurs refusées : courte, mot, injection, variable inconnue, liste', $refuse(['couleurs' => ['--accent' => '#FFF']]) && $refuse(['couleurs' => ['--accent' => 'red']])
    && $refuse(['couleurs' => ['--accent' => '#FFC933;}body{color:red']]) && $refuse(['couleurs' => ['--x' => '#FFFFFF']])
    && $refuse(['couleurs' => ['--accent;}body{' => '#FFFFFF']]) && $refuse(['couleurs' => '#FFFFFF']) && $refuse(['fond_app' => 'white']));
$police = fn(array $p) => ['polices' => [$p + ['famille' => 'Essai', 'fichier' => 'essai.woff2', 'graisse' => '400']]];
ok('polices refusées : une famille qui sort de ses guillemets, un fichier hors du dossier ou d\'un autre type, une graisse fausse',
    $refuse($police(['famille' => "Essai'}body{"])) && $refuse($police(['famille' => 'Essai;'])) && $refuse($police(['famille' => '</style>']))
    && $refuse($police(['famille' => 'Essai\\'])) && $refuse($police(['famille' => ''])) && $refuse($police(['fichier' => '../essai.woff2']))
    && $refuse($police(['fichier' => 'a/essai.woff2'])) && $refuse($police(['fichier' => '.essai.woff2'])) && $refuse($police(['fichier' => 'essai.woff']))
    && $refuse($police(['fichier' => 'essai.woff2") ;x'])) && $refuse($police(['fichier' => 'essai.php'])) && $refuse($police(['graisse' => '450']))
    && $refuse($police(['graisse' => '1000'])) && $refuse($police(['en_trop' => 1])) && $refuse(['polices' => ['a' => 1]]));
ok('… une famille avec espace, chiffres et accents passe', tr_theme_valide($police(['famille' => 'Éssai Sans 2'])));
ok('… treize polices : refusé', $refuse(['polices' => array_fill(0, 13, ['famille' => 'Essai', 'fichier' => 'essai.woff2', 'graisse' => '400'])]));
ok('… une police des titres qui n\'est pas déposée : refusée', $refuse(['police_titres' => 'Autre']) && tr_theme_valide($police([]) + ['police_titres' => 'Essai']));
ok('logo et icône : PNG ou SVG pour le logo, PNG pour l\'icône, sans chemin', tr_theme_valide(['logo' => 'logo.svg', 'icone' => 'icone.png'])
    && $refuse(['logo' => 'logo.gif']) && $refuse(['logo' => '../logo.svg']) && $refuse(['icone' => 'icone.svg']));
ok('noms : 1 à 40 signes, 20 pour le nom court, sans chevron ni contrôle', $refuse(['nom_app' => '']) && $refuse(['nom_app' => str_repeat('a', 41)])
    && $refuse(['nom_app' => '<b>x</b>']) && $refuse(['nom_app' => "a\nb"]) && $refuse(['nom_court' => str_repeat('a', 21)]) && tr_theme_valide(['nom_app' => 'Zażółć gęślą']));
ok('une clé inconnue : refusée', $refuse(['css' => 'body{}']));
ok('un retour à la ligne en fin de valeur : refusé (couleur, famille, fichier, graisse, logo, fond)', $refuse(['couleurs' => ['--accent' => "#FFC933\n"]])
    && $refuse($police(['famille' => "Essai\n"])) && $refuse($police(['fichier' => "essai.woff2\n"])) && $refuse($police(['graisse' => "400\n"]))
    && $refuse(['logo' => "logo.svg\n"]) && $refuse(['fond_app' => "#FFFFFF\n"]) && $refuse(['nom_court' => "Essai\n"]));
ok('… une valeur d\'un autre type (liste, nombre) : refusée sans erreur', $refuse($police(['graisse' => [400]])) && $refuse($police(['famille' => ['Essai']]))
    && $refuse(['nom_app' => ['Essai']]) && $refuse(['police_titres' => ['Essai']]) && $refuse(['couleurs' => ['--accent' => 0xFFC933]]));

echo "Un réglage abîmé en base\n";
tr_reglage_ecrire('theme', json_encode(['couleurs' => ['--accent' => 'red;}body{', '--ok' => '#00AA00'], 'polices' => [['famille' => "x'}body{", 'fichier' => 'a.woff2', 'graisse' => '400']],
    'nom_app' => "<script>", 'police_titres' => 'x', 'css' => 'body{}']));
$abime = $css(1);
ok('… chaque valeur fausse retombe sur le défaut, les bonnes restent', !str_contains($abime, 'body{') && !str_contains($abime, '<script') && str_contains($abime, '--accent:#FFC933')
    && str_contains($abime, '--ok:#00AA00') && !str_contains($abime, '@font-face') && $manifeste(1)['name'] === 'Trooper', $abime);
tr_reglage_ecrire('theme', '{illisible');
ok('… un JSON illisible : le défaut', $css(1) === $cssDefaut);
tr_reglage_ecrire('theme', null);

echo "Les pages : la feuille, le manifeste\n";
$cookiePdg1 = $cookieClient1;
$r = $get('/api/theme.php');
ok('sans session : la feuille du thème Trooper', $r[0] === 200 && str_starts_with($r[2]['content-type'] ?? '', 'text/css') && $r[1] === $cssDefaut, $r[0] . ' ' . substr($r[1], 0, 120));
$m = json_decode($get('/api/manifest.php')[1], true);
ok('… le manifeste de Trooper', ($m['name'] ?? '') === 'Trooper', json_encode($m));
$autres = [];
foreach (['PUT', 'DELETE', 'PATCH', 'OPTIONS'] as $methode) foreach (['' => 'sans session', $cookieClient1 => 'le dirigeant'] as $c => $qui) {
    $r = $requete($methode, '/api/theme.php', ['op' => 'enregistrer', 'theme' => []], $c);
    if ($r[0] !== 405 || ($r[2]['allow'] ?? '') !== 'GET, HEAD, POST') $autres[] = "$methode ($qui) : {$r[0]}";
}
ok('… toute autre méthode que GET, HEAD et POST : 405 (Allow: GET, HEAD, POST), avec ou sans session', !$autres, implode(', ', $autres));
$poster = fn(array $corps, string $cookie = '') => $requete('POST', '/api/theme.php', $corps, $cookie);
$donnees = fn(string $bin, string $type = 'application/octet-stream') => "data:$type;base64," . base64_encode($bin);
$deposer = fn(string $genre, string $nom, string $bin, string $cookie = '') => $poster(['op' => 'deposer', 'genre' => $genre, 'nom' => $nom, 'donnees' => $donnees($bin)], $cookie ?: $cookiePdg1);
$deja = (string) file_get_contents(TR_TEST_POLICE);
$r = $deposer('police', 'DejaVuSans.ttf', $deja);
$j = json_decode($r[1], true) ?: [];
ok('déposer une police .ttf : sa famille et sa graisse lues dans le fichier', $r[0] === 200 && ($j['fichier'] ?? '') === 'DejaVuSans.ttf'
    && ($j['famille'] ?? '') === 'DejaVu Sans' && ($j['graisse'] ?? '') === '400' && is_file(tr_donnees('theme') . '/DejaVuSans.ttf'), $r[0] . ' ' . $r[1]);
$j2 = json_decode($deposer('police', 'DejaVuSans.ttf', $deja)[1], true) ?: [];
ok('… la même une deuxième fois : un autre nom, rien d\'écrasé', ($j2['fichier'] ?? '') === 'DejaVuSans-2.ttf');
$j3 = json_decode($deposer('police', 'Essai Fin-Bold.woff2', "wOF2\x00\x01\x00\x00" . str_repeat('x', 64))[1], true) ?: [];
ok('… un .woff2 : sa famille et sa graisse d\'après son nom', ($j3['fichier'] ?? '') === 'Essai-Fin-Bold.woff2' && ($j3['famille'] ?? '') === 'Essai Fin' && ($j3['graisse'] ?? '') === '700', json_encode($j3));
ok('… refusés (422) : plus de 2 Mo, un PNG nommé .ttf, un .woff, un fichier vide, des données illisibles',
    $deposer('police', 'gros.ttf', "\x00\x01\x00\x00" . str_repeat('x', 2 * 1024 * 1024))[0] === 422
    && $deposer('police', 'faux.ttf', "\x89PNG\r\n\x1a\n" . str_repeat('x', 40))[0] === 422 && $deposer('police', 'essai.woff', 'wOFF' . str_repeat('x', 40))[0] === 422
    && $poster(['op' => 'deposer', 'genre' => 'police', 'nom' => 'a.ttf', 'donnees' => 'data:font/ttf;base64,'], $cookiePdg1)[0] === 422
    && $poster(['op' => 'deposer', 'genre' => 'police', 'nom' => 'a.ttf', 'donnees' => 'pas des données'], $cookiePdg1)[0] === 422
    && $poster(['op' => 'deposer', 'genre' => 'script', 'nom' => 'a.js', 'donnees' => $donnees('x')], $cookiePdg1)[0] === 422);
$png = function (int $l, int $h): string { $i = imagecreatetruecolor($l, $h); imagefill($i, 0, 0, imagecolorallocate($i, 40, 90, 160)); ob_start(); imagepng($i); return (string) ob_get_clean(); };
$rl = json_decode($deposer('logo', 'logo essai.png', $png(120, 40))[1], true) ?: [];
ok('déposer un logo PNG', ($rl['fichier'] ?? '') === 'logo-essai.png', json_encode($rl));
$svgPropre = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<!-- un logo -->'
    . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10" xml:space="preserve"><defs><linearGradient id="g"><stop offset="0" stop-color="#123456"/></linearGradient>'
    . '<path id="p" d="M0 0h10v10z"/><filter id="f"><feImage href="#p"/></filter></defs><rect width="10" height="10" fill="url(#g)" style="fill:url(\'#g\')" filter="url(#f)"/>'
    . '<use xlink:href="#p"/><use href="#p"/><a href="#p"><text>Bonjour on dit</text></a><animate attributeName="opacity" from="0" to="1" dur="1s"/></svg>';
$rs = $deposer('logo', 'logo.svg', $svgPropre);
ok('… un logo SVG propre (déclaration XML, commentaire, dégradé, filtre, use, a et feImage vers #…, animation d\'opacité)', $rs[0] === 200 && (json_decode($rs[1], true)['fichier'] ?? '') === 'logo.svg', $rs[1]);
$mechants = [
    'un script' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
    'un script en majuscules' => '<svg xmlns="http://www.w3.org/2000/svg"><SCRIPT>alert(1)</SCRIPT></svg>',
    'un attribut onload' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>',
    'un attribut on… après une barre' => '<svg xmlns="http://www.w3.org/2000/svg"><rect/onclick="alert(1)"/></svg>',
    'javascript: dans un lien' => '<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:alert(1)"><rect/></a></svg>',
    'javascript: en entités' => '<svg xmlns="http://www.w3.org/2000/svg"><a href="&#106;avascript:alert(1)"><rect/></a></svg>',
    'javascript: coupé d\'un blanc' => '<svg xmlns="http://www.w3.org/2000/svg"><a href="java&#x09;script:alert(1)"><rect/></a></svg>',
    'foreignObject' => '<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><div xmlns="http://www.w3.org/1999/xhtml">x</div></foreignObject></svg>',
    'un href externe' => '<svg xmlns="http://www.w3.org/2000/svg"><image href="https://exemple.invalid/a.png"/></svg>',
    'un xlink:href externe' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><use xlink:href="autre.svg#a"/></svg>',
    'un href sans guillemets' => '<svg xmlns="http://www.w3.org/2000/svg"><use href=x/></svg>',
    'une url() externe' => '<svg xmlns="http://www.w3.org/2000/svg"><rect style="fill:url(https://exemple.invalid/a)"/></svg>',
    'un @import' => '<svg xmlns="http://www.w3.org/2000/svg"><style>@import "https://exemple.invalid/a.css";</style></svg>',
    'un DOCTYPE à entités' => '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg"><text>&x;</text></svg>',
    'une animation de href' => '<svg xmlns="http://www.w3.org/2000/svg"><a><set attributeName="href" to="https://exemple.invalid"/><rect/></a></svg>',
    'pas du SVG' => '<html><body>x</body></html>',
    'du XML cassé' => '<svg xmlns="http://www.w3.org/2000/svg"><rect></svg>',
    'un attribut on… préfixé' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:x="http://www.w3.org/2000/svg" x:onload="alert(1)"/>',
    'un image-set() externe' => '<svg xmlns="http://www.w3.org/2000/svg"><rect style="fill:image-set(\'https://exemple.invalid/a.png\' 1x)"/></svg>',
    // Tour 1 (relecture) : ce que seule la lecture du DOM attrape
    'un script préfixé (espace SVG)' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:x="http://www.w3.org/2000/svg"><x:script>alert(1)</x:script></svg>',
    'un script XHTML préfixé' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:h="http://www.w3.org/1999/xhtml"><h:script>alert(1)</h:script></svg>',
    'un foreignObject préfixé' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:x="http://www.w3.org/2000/svg"><x:foreignObject><h:iframe xmlns:h="http://www.w3.org/1999/xhtml" src="x"/></x:foreignObject></svg>',
    'un iframe XHTML préfixé et son src' => '<svg xmlns="http://www.w3.org/2000/svg"><foo:iframe xmlns:foo="http://www.w3.org/1999/xhtml" src="https://exemple.invalid"/></svg>',
    'un iframe XHTML sans préfixe' => '<svg xmlns="http://www.w3.org/2000/svg"><iframe xmlns="http://www.w3.org/1999/xhtml"/></svg>',
    'un élément d\'un autre espace' => '<svg xmlns="http://www.w3.org/2000/svg"><x:rect xmlns:x="urn:exemple:autre"/></svg>',
    'une racine hors de l\'espace SVG' => '<svg><rect/></svg>',
    'une url() échappée en CSS' => '<svg xmlns="http://www.w3.org/2000/svg"><rect style="fill:u\\72l(https://exemple.invalid/a)"/></svg>',
    'une url() échappée dans un attribut' => '<svg xmlns="http://www.w3.org/2000/svg"><rect fill="u\\72l(https://exemple.invalid/a)"/></svg>',
    'un @import échappé' => '<svg xmlns="http://www.w3.org/2000/svg"><style>@\\69mport "https://exemple.invalid/a.css";</style></svg>',
    'une url() dans un CDATA' => '<svg xmlns="http://www.w3.org/2000/svg"><style><![CDATA[rect{fill:url(https://exemple.invalid/a)}]]></style></svg>',
    'une feuille <style>, même sage' => '<svg xmlns="http://www.w3.org/2000/svg"><style>rect{fill:#123456}</style><rect/></svg>',
    'une feuille xml-stylesheet' => '<?xml-stylesheet type="text/css" href="https://exemple.invalid/a.css"?><svg xmlns="http://www.w3.org/2000/svg"/>',
    'une animation de onclick' => '<svg xmlns="http://www.w3.org/2000/svg"><set attributeName="onclick" to="alert(1)"/></svg>',
    'une animation de xlink:href' => '<svg xmlns="http://www.w3.org/2000/svg"><a><animate attributeName=" xlink:href" values="#a;https://exemple.invalid"/><rect/></a></svg>',
    'une animation de src' => '<svg xmlns="http://www.w3.org/2000/svg"><set attributeName="SRC" to="https://exemple.invalid"/></svg>',
    'une animation vers une url() externe' => '<svg xmlns="http://www.w3.org/2000/svg"><rect><set attributeName="fill" to="url(https://exemple.invalid/a)"/></rect></svg>',
    'un attribut src' => '<svg xmlns="http://www.w3.org/2000/svg"><image src="https://exemple.invalid/a.png"/></svg>',
    'un href préfixé d\'un autre espace' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:z="urn:exemple:autre"><image z:href="https://exemple.invalid/a.png"/></svg>',
    'une image intégrée (data:)' => '<svg xmlns="http://www.w3.org/2000/svg"><image href="data:image/png;base64,iVBORw0KGgo="/></svg>',
];
$passes = array_keys(array_filter($mechants, fn($svg) => $deposer('logo', 'mechant.svg', $svg)[0] !== 422));
ok('… un SVG refusé (422, pas nettoyé) : ' . implode(', ', array_keys($mechants)), !$passes, 'passés : ' . implode(', ', $passes));
ok('… rien de rangé pour eux', !glob(tr_donnees('theme') . '/mechant*'));
ok('un dépôt aux champs d\'un autre type (listes) : 422', $poster(['op' => 'deposer', 'genre' => ['logo'], 'nom' => ['a.png'], 'donnees' => ['x']], $cookiePdg1)[0] === 422);
ok('l\'icône : un PNG carré de 512 px au moins', $deposer('icone', 'icone.png', $png(512, 400))[0] === 422 && $deposer('icone', 'icone.png', $png(256, 256))[0] === 422
    && $deposer('icone', 'icone.svg', $svgPropre)[0] === 422 && (json_decode($deposer('icone', 'icone.png', $png(512, 512))[1], true)['fichier'] ?? '') === 'icone.png');

echo "Enregistrer le thème\n";
$essai = ['couleurs' => ['--accent' => '#2A6F97', '--color-bg' => '#F4F7F6', '--chart-1' => '#2A6F97'], 'polices' => [['famille' => 'DejaVu Sans', 'fichier' => 'DejaVuSans.ttf', 'graisse' => '400']],
    'police_titres' => 'DejaVu Sans', 'police_texte' => '', 'logo' => 'logo.svg', 'nom_app' => 'Essai', 'nom_court' => 'Essai', 'icone' => 'icone.png', 'fond_app' => '#F4F7F6'];
$r = $poster(['op' => 'enregistrer', 'theme' => $essai], $cookiePdg1);
$garde = json_decode((string) tr_reglage('theme'), true) ?: [];
ok('le PDG enregistre : seul l\'écart au défaut est gardé', $r[0] === 200 && ($garde['couleurs'] ?? []) === $essai['couleurs'] && !isset($garde['police_texte'])
    && ($garde['nom_app'] ?? '') === 'Essai' && !isset($garde['couleurs']['--ok']), $r[0] . ' ' . json_encode($garde));
$restent = array_map('basename', glob(tr_donnees('theme') . '/*'));
sort($restent);
ok('… les fichiers qu\'il ne nomme plus sont retirés', $restent === ['DejaVuSans.ttf', 'icone.png', 'logo.svg'], json_encode($restent));
$r = $get('/api/theme.php', $cookieClient1);
ok('… sa feuille : ses couleurs, sa police des titres et son @font-face', $r[0] === 200 && str_contains($r[1], '--accent:#2A6F97')
    && str_contains($r[1], "--font-display:'DejaVu Sans',system-ui") && str_contains($r[1], 'url("../api/fichier.php?f=theme/DejaVuSans.ttf") format(\'truetype\')')
    && ($r[2]['cache-control'] ?? '') === 'private, no-cache', substr($r[1], 0, 300));
$m = $get('/api/manifest.php', $cookieClient1);
$mj = json_decode($m[1], true) ?: [];
ok('… son manifeste : son nom, son icône, ses couleurs', str_starts_with($m[2]['content-type'] ?? '', 'application/manifest+json') && ($mj['name'] ?? '') === 'Essai'
    && ($mj['icons'][0]['src'] ?? '') === 'fichier.php?f=theme/icone.png' && ($mj['background_color'] ?? '') === '#F4F7F6' && ($mj['theme_color'] ?? '') === '#F4F7F6', $m[1]);
$jt = json_decode($get('/api/theme.php?json', $cookieClient1)[1], true) ?: [];
ok('… ?json : le thème complet et le défaut (le back office)', ($jt['theme']['nom_app'] ?? '') === 'Essai' && ($jt['theme']['couleurs']['--ok'] ?? '') === '#1F9D5C'
    && ($jt['defaut']['nom_app'] ?? '') === 'Trooper');
ok('… le client 2 garde le thème Trooper', $get('/api/theme.php', $cookieClient2)[1] === $cssDefaut && (json_decode($get('/api/manifest.php', $cookieClient2)[1], true)['name'] ?? '') === 'Trooper');
$avant = tr_reglage('theme');
ok('refus de forme : 422 et rien de changé', $poster(['op' => 'enregistrer', 'theme' => ['couleurs' => ['--accent' => 'red']]], $cookiePdg1)[0] === 422
    && $poster(['op' => 'enregistrer', 'theme' => ['logo' => 'absent.svg']], $cookiePdg1)[0] === 422 && $poster(['op' => 'enregistrer'], $cookiePdg1)[0] === 422
    && tr_reglage('theme') === $avant);
$fr = tr_personne_ecrire(['nom' => 'Franchisé Essai', 'telephone' => '+32470009931', 'profil' => 'franchise', 'actif' => 1]);
$cookieFr = tr_test_session(1, $fr);
ok('un autre profil que le PDG : 403 ; sans session : 401 ; sans l\'en-tête X-Trooper : 403', $poster(['op' => 'enregistrer', 'theme' => []], $cookieFr)[0] === 403
    && $deposer('logo', 'x.png', $png(10, 10), $cookieFr)[0] === 403 && $poster(['op' => 'enregistrer', 'theme' => []])[0] === 401
    && (function () use ($ps, $cookiePdg1): bool {
        $ch = curl_init("http://127.0.0.1:$ps/api/theme.php");
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{"op":"enregistrer","theme":{}}', CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Cookie: ' . $cookiePdg1, 'X-Forwarded-For: 198.18.9.9']]);
        curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        return $c === 403;
    })() && tr_reglage('theme') === $avant);
ok('… un franchisé lit la feuille de son client', $get('/api/theme.php', $cookieFr)[1] === $get('/api/theme.php', $cookieClient1)[1]);

echo "Les fichiers du client (api/fichier.php)\n";
$r = $get('/api/fichier.php?f=theme/DejaVuSans.ttf', $cookieClient1);
ok('un fichier du client de la session : servi, au bon type, nosniff', $r[0] === 200 && $r[1] === $deja && ($r[2]['content-type'] ?? '') === 'font/ttf'
    && ($r[2]['x-content-type-options'] ?? '') === 'nosniff', $r[0] . ' ' . json_encode($r[2]));
$r = $get('/api/fichier.php?f=theme/logo.svg', $cookieClient1);
ok('… un SVG : avec une politique de contenu fermée', $r[0] === 200 && ($r[2]['content-type'] ?? '') === 'image/svg+xml'
    && ($r[2]['content-security-policy'] ?? '') === "default-src 'none'; style-src 'unsafe-inline'", json_encode($r[2]));
$r2 = $requete('GET', '/api/fichier.php?f=theme/icone.png', null, $cookieClient1);
ok('… le même fichier redemandé avec son ETag : 304', (function () use ($ps, $cookieClient1, $r2): bool {
    $ch = curl_init("http://127.0.0.1:$ps/api/fichier.php?f=theme/icone.png");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Cookie: ' . $cookieClient1, 'If-None-Match: ' . ($r2[2]['etag'] ?? 'x'), 'X-Forwarded-For: 198.18.9.10']]);
    curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return $r2[0] === 200 && $c === 304;
})());
copy(TR_TEST_POLICE, tr_donnees('polices') . '/Visuel.ttf');
ok('… polices/ (celles des visuels) aussi', $get('/api/fichier.php?f=polices/Visuel.ttf', $cookieClient1)[0] === 200);
file_put_contents(tr_donnees('photos') . '/photo.png', $png(4, 4));
file_put_contents(tr_donnees('theme') . '/note.php', '<?php echo 1;');
@symlink(tr_donnees('photos') . '/photo.png', tr_donnees('theme') . '/lien.png');
$refus = ['theme/../photos/photo.png', '../cles/maitre.key', 'theme/..%2f..%2fcles%2fmaitre.key', '..%2Fcles%2Fmaitre.key', 'photos/photo.png', 'theme/', 'theme',
    'theme/.htaccess', 'theme/note.php', 'theme/lien.png', 'theme/DejaVuSans.ttf%00.png', 'theme/DejaVuSans.ttf/', '/etc/passwd', 'theme//DejaVuSans.ttf',
    'theme/DejaVuSans.TTF', 'THEME/DejaVuSans.ttf', 'cles/maitre.key', 'journaux/worker.log', 'theme/absent.ttf', 'theme\\DejaVuSans.ttf', '',
    'theme/DejaVuSans.ttf%0A', 'theme/DejaVuSans.ttf%0D%0A'];
$codes = [];
foreach ($refus as $f) $codes[$f] = $get('/api/fichier.php?f=' . str_replace(['%2f', '%2F', '%00'], ['%2f', '%2F', '%00'], $f), $cookieClient1)[0];
ok('… 404 : hors dossier, sous-dossier inconnu, nom ou extension hors liste, lien, octet nul (' . count($refus) . ' essais)',
    !array_filter($codes, fn($c) => $c !== 404), json_encode(array_filter($codes, fn($c) => $c !== 404)));
ok('… sans session : 404 ; le client 2 : 404 ; sans f : 404', $get('/api/fichier.php?f=theme/DejaVuSans.ttf')[0] === 404
    && $get('/api/fichier.php?f=theme/DejaVuSans.ttf', $cookieClient2)[0] === 404 && $get('/api/fichier.php', $cookieClient1)[0] === 404);
$r = $requete('POST', '/api/fichier.php?f=theme/DejaVuSans.ttf', [], $cookieClient1);
ok('… un POST : 405 (Allow: GET, HEAD)', $r[0] === 405 && ($r[2]['allow'] ?? '') === 'GET, HEAD', $r[0] . ' ' . ($r[2]['allow'] ?? ''));
ok('… f en liste : 404', $get('/api/fichier.php?f[]=theme/DejaVuSans.ttf', $cookieClient1)[0] === 404);
$avantClient2 = tr_donnees_dossier('clients/' . $id2, '', false);
ok('… et rien n\'est créé chez le client 2 (son dossier theme/ n\'existe pas)', !is_dir("$avantClient2/theme"));

echo "L'accès support\n";
$expl = tr_exploitant_ajouter('+32470009977', 'Exploitant essai');
tr_support_ouvrir($expl, $id2);
$cookieSupport = 'troop_s=' . $_COOKIE[TR_COOKIE_TROOP];
unset($_COOKIE[TR_COOKIE_TROOP], $GLOBALS['TR_SESSION']);
$empreinte = function (int $client): array {
    $e = [];
    foreach (TR_TABLES_CLIENT as $t) {
        $l = array_map(function ($r) use ($t) { if ($t === 'ai_tro_sessions') unset($r['vu']); return json_encode($r); }, tr_tous_brut("SELECT * FROM $t WHERE client_id = ?", [$client]));
        sort($l);
        $e[$t] = $l;
    }
    return $e;
};
$avantSupport = $empreinte($id2);
$lectures = [$get('/api/theme.php', $cookieSupport)[0], $get('/api/theme.php?json', $cookieSupport)[0], $get('/api/manifest.php', $cookieSupport)[0],
    $get('/api/fichier.php?f=theme/absent.png', $cookieSupport)[0]];
ok('support : la feuille, ?json et le manifeste se lisent (un fichier absent : 404)', $lectures === [200, 200, 200, 404], json_encode($lectures));
ok('… enregistrer, déposer : 403', $poster(['op' => 'enregistrer', 'theme' => ['nom_app' => 'Support']], $cookieSupport)[0] === 403
    && $deposer('logo', 'x.png', $png(10, 10), $cookieSupport)[0] === 403);
ok('… rien d\'écrit : ni ligne du client, ni dossier theme/', $empreinte($id2) === $avantSupport && !is_dir("$avantClient2/theme"));
ok('… chaque route au journal du support', (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_journal_support WHERE client_id = ? AND detail LIKE '%theme.php%'", [$id2]) >= 3);

echo "L'écran suit le thème (fichiers de public/)\n";
$lire = fn(string $f) => (string) file_get_contents("$racine/public/$f");
$sansCommentaires = fn(string $s) => (string) preg_replace(['#/\*.*?\*/#s', '#(?<![:"\'])//[^\n]*#'], '', $s);
$duTheme = array_merge(array_keys(TR_THEME_DEFAUT['couleurs']), ['--sur-accent', '--font-display', '--font-ui']);
foreach (['appli' => ['app.css', 'app.js', 'graphique.js'], 'back office' => ['admin/admin.css', 'admin/admin.js', 'graphique.js']] as $ecran => $fichiers) {
    $tout = implode("\n", array_map($lire, $fichiers));
    preg_match_all('/var\(\s*(--[A-Za-z0-9-]+)\s*\)/', $tout, $u);        // sans valeur de repli
    preg_match_all('/(--[A-Za-z0-9-]+)\s*:/', $tout, $d);
    $orphelines = array_values(array_diff(array_unique($u[1]), $d[1], $duTheme));
    ok("$ecran : chaque variable lue est posée (par le thème ou par la feuille)", !$orphelines, implode(' ', $orphelines));
}
ok('… la feuille du thème pose chaque variable du défaut', !array_filter($duTheme, fn($v) => !str_contains($cssDefaut, "$v:")));
$racineDe = function (string $css) use ($sansCommentaires): array {
    preg_match('/:root\s*\{([^}]*)\}/', $sansCommentaires($css), $m);
    preg_match_all('/(--[A-Za-z0-9-]+)\s*:\s*([^;]+)/', $m[1] ?? '', $d);
    return array_combine($d[1], array_map(fn($v) => strtolower((string) preg_replace('/\s+/', '', $v)), $d[2]));
};
$secours = $racineDe($lire('app.css'));
$ecarts = array_filter($racineDe($cssDefaut), fn($v, $k) => ($secours[$k] ?? '') !== $v, ARRAY_FILTER_USE_BOTH);
ok('app.css : le thème Trooper en secours dans son :root, les mêmes valeurs que la feuille par défaut (TR_THEME_DEFAUT)',
    count($racineDe($cssDefaut)) === count($duTheme) && !$ecarts, json_encode(array_map(fn($k) => "$k: " . ($secours[$k] ?? '(absente)') . ' au lieu de ' . $ecarts[$k], array_keys($ecarts))));
$ecrans = ['app.css', 'admin/admin.css', 'index.html', 'admin/index.html', 'app.js', 'admin/admin.js', 'graphique.js', 'sw.js', 'console/console.css'];
$marque = array_filter($ecrans, fn($f) => preg_match('/\b(Gotham|Vank|Ruby|rubis)\b|GC_Vank/i', $lire($f)));
ok('aucune police d\'un client dans l\'écran (Gotham, Vank, Ruby, rubis : les mots de tests/maison_hors_code.php)', !$marque, implode(', ', $marque));
ok('… plus de public/fonts/ ni de manifest.webmanifest', !is_dir("$racine/public/fonts") && !is_file("$racine/public/manifest.webmanifest"));
$formes = [];
foreach (['app.css', 'admin/admin.css'] as $f) {
    $c = $sansCommentaires($lire($f));
    // un seul arrondi pour les quatre coins (une feuille qui monte du bas garde ses deux coins du haut)
    if (preg_match_all('/radius-pill|border-radius\s*:\s*(50%|[0-9]{3,}px|[2-9][0-9]px|[1-9][0-9.]*em)\s*[;}]/', $c, $m)) $formes[$f] = $m[0];
    if (str_contains($c, '.robot::before')) $formes[$f][] = '.robot::before';
}
ok('les formes : ni pilule, ni disque, ni halo derrière le robot (au plus 18 px d\'arrondi)', !$formes, json_encode($formes, JSON_UNESCAPED_UNICODE));
ok('… les boutons, les champs, les onglets : 8 px ; les bascules et les cases : 6 à 8 px', str_contains($lire('app.css'), '--radius-md: 8px')
    && preg_match('/\.bascule\s*\{[^}]*border-radius:\s*var\(--radius-md\)/', $lire('app.css')) && preg_match('/\.bascule::after\s*\{[^}]*border-radius:\s*var\(--radius-sm\)/', $lire('app.css')) && preg_match('/--r:\s*8px/', $lire('admin/admin.css')));
$index = $lire('index.html');
ok('index.html : le manifeste du thème (avec le cookie), sa feuille après app.css, le titre de Trooper',
    str_contains($index, '<link rel="manifest" href="api/manifest.php" crossorigin="use-credentials">')
    && strpos($index, 'href="app.css"') < strpos($index, 'href="api/theme.php"') && str_contains($index, '<title>Trooper</title>'));
$admin = $lire('admin/index.html');
ok('admin/index.html : la feuille du thème après admin.css, la section « Thème » dans le groupe Troop',
    strpos($admin, 'href="admin.css"') < strpos($admin, 'href="../api/theme.php"')
    && preg_match('#<span class="groupe">Troop</span>(?:(?!class="groupe").)*data-s="theme"#s', $admin));
$sw = $lire('sw.js');
ok('sw.js : la feuille et le manifeste du thème en réseau d\'abord, le reste de /api/ jamais en cache',
    str_contains($sw, "endsWith('/api/theme.php')") && str_contains($sw, "endsWith('/api/manifest.php')") && !str_contains($sw, 'manifest.webmanifest'));
ok('graphique.js : ses couleurs de secours sont celles du défaut, lues dans --chart-1 à --chart-5',
    preg_match("/const DEFAUT = \[([^\]]+)\]/", $lire('graphique.js'), $g)
    && array_map(fn($x) => trim($x, " '"), explode(',', $g[1])) === array_values(array_filter(TR_THEME_DEFAUT['couleurs'], fn($k) => str_starts_with($k, '--chart-'), ARRAY_FILTER_USE_KEY))
    && str_contains($lire('graphique.js'), "variable('--chart-' + (i + 1), d)"));
preg_match("/\\$\\('#qui'\\)\\.innerHTML = [^\\n]*/", $lire('admin/admin.js'), $q);
ok('l\'en-tête du back office (maquette bo-theme) : le nom de la personne seul, « Se déconnecter » en lien souligné',
    str_contains($q[0] ?? '', '<span class="qui-nom">${esc(S.moi.nom)}</span>') && !str_contains($q[0] ?? '', 'profil_nom') && !str_contains($q[0] ?? '', '·')
    && str_contains($q[0] ?? '', '<button class="lien" id="sortir">') && !str_contains($q[0] ?? '', 'btn'), $q[0] ?? '(introuvable)');
ok('le nom de l\'appli vient du thème (le titre, l\'en-tête) ; Troop garde le sien dans ses phrases',
    str_contains($lire('app.js'), "document.title = nom") && str_contains($lire('admin/admin.js'), "t('%s · Back office', nom)"));

echo "Une police d'un autre format, abîmée\n";
mt_srand(6);
$fautes = 0;
for ($i = 0; $i < 40; $i++) {
    $bin = ["\x00\x01\x00\x00", 'OTTO', 'true'][$i % 3] . random_bytes(mt_rand(8, 600));
    try { [$fam, $gr] = tr_theme_police_lire($bin, "Essai Hasard-$i.ttf"); if (!tr_theme_famille($fam) || !in_array($gr, ['100', '200', '300', '400', '500', '600', '700', '800', '900'], true)) $fautes++; }
    catch (Throwable $e) { $fautes++; }
}
ok('40 fichiers de police au hasard : jamais d\'erreur, toujours une famille et une graisse valables', $fautes === 0, "$fautes fautes");

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
