<?php
// ============================================================================
//  Trooper — la maison sort du code (lot 2 du socle, tâche 7, 04/12/2026). Les polices, les sites et les modèles des
//  visuels, les mots et les sources de l'écoute, les dépôts connus, le fuseau et l'adresse de l'ERP sont des réglages du
//  client ; le code ne nomme plus aucune entreprise. Deux parties :
//    1. statique : src/ et public/ (le contenu et le nom de chaque fichier, binaires compris) ne nomment ni la marque, ni
//       ses magasins, ni ses comptes GitHub, ni ses polices (des mots entiers, sans tenir compte de la casse : « Halle »
//       ne trouve pas « challenge »). Seul le thème des écrans (ses polices et ses couleurs) reste, en liste blanche
//       (fichier, mot, raison) jusqu'aux maquettes du lot 3 ;
//    2. un cas réel : un client sans réglages de la maison (rien d'elle, aucun contrôle de départ sans cockpit, l'ERP
//       refusé sans adresse), puis ses réglages posés par la page (reglages.php : leur forme vérifiée ; un réglage simple
//       reçu en liste ou en objet, 400), ses polices et ses modèles pris dans tests/fixtures/ (une police libre, DejaVu ;
//       un fichier de police déclaré qui manque est dit), et le fuseau de chaque client ; enfin les polices
//       libres de la plateforme (correctif 1) : sans police réglée, « sans-serif » mène à une vraie police (fc-match, et
//       un rendu qui dessine des lettres), et sans elles l'essai et le rendu le disent.
//  Ports 18937 (faux Social), 18938 (la porte provisoire devant public/), 18939 (faux cockpit).
//      php tests/maison_hors_code.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " : $detail" : '') . "\n"; }
}
$racine = dirname(__DIR__);

// ---------------------------------------------------------------------------------------------------- 1. statique
echo "La maison hors du code (src/, public/)\n";
/** Les fichiers d'un dossier de trooper/ : chemin relatif → le chemin, puis le contenu (binaires compris : une police
 *  porte son nom dans ses tables). */
$lire = function (array $dossiers, bool $binaires = true) use ($racine): array {
    $out = [];
    foreach ($dossiers as $d) {
        if (is_file("$racine/$d")) { $out[$d] = $d . "\n" . (string) file_get_contents("$racine/$d"); continue; }
        if (!is_dir("$racine/$d")) continue;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$racine/$d", FilesystemIterator::SKIP_DOTS)) as $f) {
            $t = (string) file_get_contents($f->getPathname());
            if (!$binaires && str_contains(substr($t, 0, 8000), "\0")) continue;
            $rel = substr($f->getPathname(), strlen($racine) + 1);
            $out[$rel] = $rel . "\n" . $t;
        }
    }
    ksort($out);
    return $out;
};
$fichiers = $lire(['src', 'public']);
// Le thème des écrans (L2-R8) : ses polices et ses couleurs restent jusqu'aux maquettes avant/après du lot 3. Rien
// d'autre n'entre ici.
const TR_RAISON_THEME = 'thème du client, lot 3 (maquettes avant/après)';
$blanche = [
    ['public/app.css', 'Gotham', TR_RAISON_THEME], ['public/app.css', 'Vank', TR_RAISON_THEME], ['public/app.css', 'Ruby', TR_RAISON_THEME],
    ['public/admin/admin.css', 'Gotham', TR_RAISON_THEME], ['public/admin/admin.css', 'Vank', TR_RAISON_THEME],
    ['public/trooper-robot.js', 'Gotham', TR_RAISON_THEME],
    ['public/fonts/Gotham_Black.otf', 'Gotham', TR_RAISON_THEME], ['public/fonts/Gotham_Medium.otf', 'Gotham', TR_RAISON_THEME],
    ['public/fonts/Gotham_Regular_New.otf', 'Gotham', TR_RAISON_THEME], ['public/fonts/GC_Vank.ttf', 'Vank', TR_RAISON_THEME],
];
$admis = fn(string $f, string $mot): bool => array_filter($blanche, fn($b) => $b[0] === $f && strcasecmp($b[1], $mot) === 0) !== [];
/** Le mot entier, sans tenir compte de la casse : ni précédé ni suivi d'une lettre (d'un chiffre pour un bord en chiffre).
 *  « _ », « - », « . », un chiffre après une lettre ou un octet nul le bordent : « Gotham_Black.otf », « samsam2703MFC »
 *  et les noms des polices binaires se trouvent ; « challenge » ne donne pas « Halle ». Sans /u : binaires compris. */
$contient = function (string $texte, string $mot): bool {
    $bord = fn(string $c): string => ctype_digit($c) ? '[0-9]' : '[a-z]';
    return preg_match('/(?<!' . $bord($mot[0]) . ')' . preg_quote($mot, '/') . '(?!' . $bord(substr($mot, -1)) . ')/i', $texte) === 1;
};
ok('le mot entier, sans tenir compte de la casse : « Halle » ne trouve ni « challenge » ni « Hallebarde », trouve « HALLE » et « la_halle-1 »',
    !$contient('un challenge', 'Halle') && !$contient('Hallebarde', 'Halle') && $contient('HALLE', 'Halle') && $contient('la_halle-1', 'Halle'));
ok('… et le mot collé à ce qui n\'est pas une lettre : « samsam2703MFC », « Gotham_Black.otf », « GC_Vank », « Gotham-Black »',
    $contient('github.com/samsam2703MFC/x', 'samsam2703') && $contient('fonts/Gotham_Black.otf', 'Gotham') && $contient('GC_Vank.ttf', 'Vank')
    && $contient("\0Gotham-Black\0", 'Gotham') && !$contient('samsam27031', 'samsam2703'));
/** Les fichiers de src/ et public/ qui contiennent le mot entier (sans tenir compte de la casse), hors liste blanche. */
$trouves = fn(string $mot): array => array_keys(array_filter($fichiers, fn($t, $f) => $contient($t, $mot) && !$admis($f, $mot), ARRAY_FILTER_USE_BOTH));
ok('les fichiers sont lus (src/, public/, binaires compris)', isset($fichiers['src/visuel.php'], $fichiers['public/app.js'], $fichiers['public/fonts/GC_Vank.ttf']) && count($fichiers) > 40, (string) count($fichiers));
foreach (['atelierby', "L'Atelier", 'Atelier By', 'Halle', 'Waterloo', 'samsam2703', 'ThaiZu', 'Gotham', 'Vank', 'Playwrite', 'Ruby'] as $mot)
    ok("aucun « $mot » dans le code", $trouves($mot) === [], implode(', ', $trouves($mot)));
$inutiles = array_filter($blanche, fn($b) => !isset($fichiers[$b[0]]) || !$contient($fichiers[$b[0]], $b[1]));
ok('la liste blanche : chaque entrée a son fichier, son mot et sa raison, et sert encore',
    !array_filter($blanche, fn($b) => count($b) !== 3 || in_array('', $b, true)) && $inutiles === [], json_encode(array_values($inutiles), JSON_UNESCAPED_UNICODE));
ok('la liste blanche : le thème des écrans seulement (feuilles de style, dessin du robot, polices des écrans)',
    !array_filter($blanche, fn($b) => $b[2] !== TR_RAISON_THEME || !preg_match('~^public/(app\.css|admin/admin\.css|trooper-robot\.js|fonts/[\w.-]+\.(otf|ttf))$~', $b[0])));

// Les constantes de la maison ont disparu (leurs lecteurs lisent les réglages du client).
$code = $lire(['src', 'public', 'bin'], false);
$avec = fn(array $dans, string $motif): array => array_keys(array_filter($dans, fn($t) => preg_match($motif, $t) === 1));
foreach (['TR_DEPOTS_CONNUS', 'TR_VISUEL_SITES', 'TR_VISUEL_MODELES', 'TR_ECOUTE_MOTS', 'TR_ECOUTE_SOURCES', 'TR_DS_POLICES'] as $c)
    ok("plus de $c (src/, public/, bin/)", $avec($code, "/\\b$c\\b/") === [], implode(', ', $avec($code, "/\\b$c\\b/")));
// L'environnement ne porte plus la maison : ni l'adresse de l'ERP (L2-R21, partout), ni les replis SMSAPI et GitHub, ni le fuseau.
$tout = $lire(['src', 'public', 'bin', 'docker', 'tests', 'README.md', 'CLAUDE.md'], false);
unset($tout['tests/maison_hors_code.php']);   // ce test les nomme pour les chercher
ok('TROOPER_ERP_URL nulle part (code, tests, docker, README, CLAUDE.md)', $avec($tout, '/TROOPER_ERP_URL/') === [], implode(', ', $avec($tout, '/TROOPER_ERP_URL/')));
$horsTests = array_filter($tout, fn($f) => !str_starts_with($f, 'tests/'), ARRAY_FILTER_USE_KEY);
foreach (['SMSAPI_TOKEN', 'GITHUB_TOKEN'] as $v)
    ok("$v n'est plus un repli (ni lu, ni conseillé)", $avec($horsTests, "/\\b$v\\b/") === [], implode(', ', $avec($horsTests, "/\\b$v\\b/")));
ok('aucun fuseau écrit dans le code (Europe/…)', $avec($tout, '~Europe/[A-Z]~') === [], implode(', ', $avec($tout, '~Europe/[A-Z]~')));
ok('plus de polices dans le dépôt', !is_dir(dirname(__DIR__) . '/visuel/polices'));
ok('plus de modèles dans le dépôt', !is_dir(dirname(__DIR__) . '/visuel/modeles'));
ok("l'image ne donne plus de polices à tout le conteneur (docker/fonts.conf retiré)", !is_file("$racine/docker/fonts.conf")
    && !preg_match('~fonts\.conf|/etc/fonts|visuel/polices~', (string) file_get_contents("$racine/docker/Dockerfile")));

// ---------------------------------------------------------------------------------------------------- 2. un cas réel
echo "\nUn client sans réglages de la maison\n";
$tmp = tr_test_config('maison');
putenv("FAUX_SOCIAL_ETAT=$tmp/social.json");
putenv("FAUX_COCKPIT_JOURNAL=$tmp/cockpit.jsonl");
tr_test_serveur(__DIR__ . '/faux_social.php', 18937, $tmp);
tr_connexion_ecrire('social', 'http://127.0.0.1:18937/api/v1/social', ['ds_url' => 'http://127.0.0.1:18937/'], TR_TEST_JETON);
$ctx = [];
$ds = tr_outil_executer('design_system_visuels', [], $ctx)[0];
ok('sans polices réglées, le design system le dit', str_contains(tr_outil_executer('design_system_visuels', [], $ctx)[0], 'aucune police'));
ok('sans modèles réglés, le design system et modele_visuel le disent', str_contains($ds, 'aucun modèle') && str_contains(tr_outil_executer('modele_visuel', (object) [], $ctx)[0], 'aucun modèle'), $ds);
$svg = fn(string $police): string => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350"><rect width="1080" height="1350" fill="#F5EFE4"/>'
    . '<text x="540" y="600" font-family="' . $police . '" font-size="80" fill="#8D1D2C">ESSAI</text></svg>';
$refus = function (string $svg): string { try { tr_visuel_verifier($svg); return ''; } catch (InvalidArgumentException $e) { return $e->getMessage(); } };
ok('sans polices réglées, seules les familles génériques passent', str_contains($refus($svg('DejaVu Sans')), 'police hors design system') && $refus($svg('sans-serif')) === '');
ok('sans sites réglés, aucune photo d\'un site de la marque', !tr_visuel_hote_admis('marque.test'));
$dirs = fn(string $conf): array => preg_match_all('~<dir>([^<]+)</dir>~', (string) file_get_contents($conf), $m) ? $m[1] : [];
$conf = tr_visuel_fontconfig();
ok('le rendu voit les polices du client, puis les polices libres de la plateforme (fonts.conf ; ni celles du code ni les autres du système)',
    $dirs($conf) === [tr_donnees('polices'), TR_POLICES_LIBRES] && tr_polices_libres() === TR_POLICES_LIBRES, json_encode($dirs($conf)));
// Correctif 1 : sans polices réglées, une famille générique mène à une vraie police (avant : des carrés vides, sans erreur).
$fcMatch = trim((string) shell_exec('command -v fc-match 2>/dev/null'));
// Dans un nom donné à fc-match, « - » sépare la famille de la taille : « sans-serif » y est la famille « sans », que la
// configuration de rendu mène à sans-serif comme celle du système. La famille « sans-serif » elle-même, telle que la
// demande rsvg-convert, est vérifiée plus bas (un dossier des polices libres qui tient d'autres familles).
if ($fcMatch !== '') {
    $match = fn(string $famille): string => trim((string) shell_exec('FONTCONFIG_FILE=' . escapeshellarg($conf) . ' HOME=' . escapeshellarg($tmp) . ' '
        . escapeshellarg($fcMatch) . ' -f ' . escapeshellarg('%{file}|%{family}') . ' ' . escapeshellarg($famille) . ' 2>/dev/null'));
    ok('client sans polices : « sans-serif » mène à une vraie police libre de la plateforme (fc-match, sa configuration de rendu)',
        str_starts_with($match('sans-serif'), TR_POLICES_LIBRES . '/') && str_ends_with($match('sans-serif'), '|DejaVu Sans'), $match('sans-serif'));
    ok('… « serif » et « cursive » aussi', str_ends_with($match('serif'), '|DejaVu Serif') && str_ends_with($match('cursive'), '|DejaVu Serif')
        && str_starts_with($match('serif'), TR_POLICES_LIBRES . '/'), $match('serif') . ' / ' . $match('cursive'));
} else echo "  ~ SAUTÉ : fc-match absent (paquet fontconfig), la résolution des familles génériques n'est pas vérifiée par fontconfig\n";
if (trim((string) shell_exec('command -v rsvg-convert 2>/dev/null')) !== '') {
    $lettres = fn(string $t): string => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1080"><rect width="1080" height="1080" fill="#F5EFE4"/>'
        . '<text x="40" y="600" font-family="sans-serif" font-size="160" fill="#8D1D2C">' . $t . '</text></svg>';
    [$pngI] = tr_visuel_rendre($lettres('IIIII'), null, TR_DS_FORMATS, 'png', null, 0.25);
    [$pngW] = tr_visuel_rendre($lettres('WWWWW'), null, TR_DS_FORMATS, 'png', null, 0.25);
    ok('… et le rendu dessine des lettres, pas des carrés vides (« IIIII » et « WWWWW » en sans-serif : deux images différentes)', $pngI !== '' && $pngI !== $pngW);
} else echo "  ~ SAUTÉ : rsvg-convert absent, le rendu en sans-serif n'est pas essayé\n";
ok('sans mots réglés, seuls les mots communs (Troop, Trooper, SMSAPI, ElevenLabs)', tr_ecoute_mots() === ['Troop', 'Trooper', 'SMSAPI', 'ElevenLabs'], json_encode(tr_ecoute_mots(), JSON_UNESCAPED_UNICODE));
ok('sans sources réglées, rien à relire', tr_ecoute_sources() === [] && tr_ecoute_mots_relire() === []);
ok('sans dépôts réglés, aucun dépôt connu', tr_depots_connus([]) === 0 && (int) tr_val('SELECT COUNT(*) FROM ai_tro_depots WHERE client_id = ?', [tr_client()]) === 0);
putenv('SMSAPI_TOKEN=jeton-smsapi-de-l-environnement-0123456789'); putenv('GITHUB_TOKEN=jeton-github-de-l-environnement-0123456789');
ok('les jetons SMSAPI et GitHub de l\'environnement ne sont plus lus', tr_cle_sms() === ['', ''] && tr_jetons_github() === []);
putenv('SMSAPI_TOKEN'); putenv('GITHUB_TOKEN');
// Le logiciel du cockpit (contrôles de départ, indicateurs, blocs du rapport et leurs KPI) : seulement avec sa connexion.
tr_controles_echus();
ok('client sans cockpit : aucun contrôle de départ semé', (int) tr_val('SELECT COUNT(*) FROM ai_tro_controles WHERE client_id = ?', [tr_client()]) === 0);
ok('client sans cockpit : ni indicateurs de départ, ni blocs du rapport, ni leurs KPI', array_filter(tr_jauges()) === [] && array_filter(array_column(tr_jauges_bo(), 'defaut')) === []
    && tr_rapport_blocs('directeur-financier') === [] && tr_blocs_kpi() === [] && tr_reglage('controles.graine.faites') === null);
ok('client sans cockpit : les routes du cockpit ne sont pas dites à Claude', !str_contains(json_encode(tr_outils('troop'), JSON_UNESCAPED_UNICODE), '/ventes/semaines'));
// L'ERP : son adresse est un réglage du client ; sans elle, la connexion est refusée en clair.
try { tr_erp_base(); $erp = ''; } catch (TrSansErp $e) { $erp = $e->getMessage(); }
ok("sans adresse de l'ERP : « ce client n'a pas d'ERP pour la connexion »", $erp === "ce client n'a pas d'ERP pour la connexion", $erp);
$http = function (string $m, string $chemin, ?array $corps = null): array {
    $ch = curl_init("http://127.0.0.1:18938/api/$chemin");
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1'],
        CURLOPT_TIMEOUT => 60, CURLOPT_USERPWD => 'trooper:porte']);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps));
    $r = curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode((string) $r, true)];
};
tr_test_serveur(__DIR__ . '/faux_porte.php', 18938, $tmp, "$racine/public");
[$c, $j] = $http('POST', 'connexion.php', ['realm' => 'admin', 'telephone' => '+32470000777', 'mot_de_passe' => 'un mot de passe']);
ok("la connexion par l'ERP sans adresse : 502, le refus en clair, sans détail", $c === 502 && ($j['erreur'] ?? '') === "ce client n'a pas d'ERP pour la connexion", "$c " . json_encode($j, JSON_UNESCAPED_UNICODE));

echo "\nLes réglages de la maison, posés par la page\n";
$poser = fn(string $cle, $val): array => $http('POST', 'reglages.php', ['cle' => $cle, 'val' => $val]);
$mauvais = [
    ['visuel.polices', 'pas du json'], ['visuel.polices', [['famille' => 'DejaVu Sans']]],
    ['visuel.polices', [['famille' => 'DejaVu Sans', 'fichier' => '../../cles/maitre.key']]], ['visuel.polices', [['famille' => 'De"ja<vu>', 'fichier' => 'DejaVuSans.ttf']]],
    ['visuel.sites', ['https://marque.test/']], ['visuel.sites', 'marque.test'],
    ['visuel.modeles', [['nom' => '../annonce', 'description' => 'une annonce']]], ['visuel.modeles', [['nom' => 'annonce']]],
    ['ecoute.mots_maison', ['un mot', str_repeat('x', 80)]], ['ecoute.mots_maison', [['pas' => 'un mot']]],
    ['ecoute.sources', [['connexion' => 'cockpit', 'chemin' => '/coffre/cles', 'champ' => 'nom']]],
    ['ecoute.sources', [['connexion' => 'cockpit', 'chemin' => '/stores/../coffre', 'champ' => 'nom']]],
    ['ecoute.sources', [['connexion' => 'inconnue', 'chemin' => '/stores', 'champ' => 'nom']]],
    ['ecoute.sources', [['connexion' => 'cockpit', 'chemin' => '/stores', 'champ' => 'nom', 'priorite' => 42]]],
    ['depots.connus', [['nom' => 'pas-un-depot', 'prive' => false]]], ['depots.connus', [['nom' => 'exemple/outil', 'prive' => 'peut-être']]],
    ['fuseau', 'Mars/Olympus'], ['fuseau', 'UTC; DROP'],
    // un réglage attendu simple (un texte, un nombre), reçu en liste ou en objet : 400, pas un effacement ni « Array »
    ['fuseau', ['Pacific/Kiritimati']], ['fuseau', ['zone' => 'UTC']], ['sms.expediteur', ['Troop']], ['sms.expediteur', ['nom' => 'Troop']],
    ['sms.smsapi_cle', [str_repeat('a', 30)]], ['github.jeton', ['ghp_' . str_repeat('a', 30)]],
];
$rates = [];
foreach ($mauvais as [$cle, $val]) {
    [$c, $j] = $poser($cle, $val);
    if ($c !== 400 || trim((string) ($j['erreur'] ?? '')) === '' || tr_reglage($cle) !== null) $rates[] = "$cle " . json_encode($val, JSON_UNESCAPED_UNICODE) . " → $c " . json_encode($j, JSON_UNESCAPED_UNICODE);
}
ok('une forme fausse : 400, un message clair, rien d\'écrit (' . count($mauvais) . ' cas)', $rates === [], implode(' | ', $rates));
[, $j] = $poser('visuel.polices', 'pas du json');
ok('le message dit ce qui est attendu', str_contains((string) ($j['erreur'] ?? ''), 'visuel.polices') && str_contains((string) ($j['erreur'] ?? ''), 'famille'), json_encode($j, JSON_UNESCAPED_UNICODE));
$bons = [
    'visuel.polices' => [['famille' => 'DejaVu Sans', 'fichier' => 'DejaVuSans.ttf', 'usage' => 'titres en capitales et texte courant']],
    'visuel.sites' => ['marque.test', 'WWW.Marque.test', 'marque.test'],
    'visuel.modeles' => [['nom' => 'annonce', 'description' => 'une annonce d\'un magasin, post 4:5'], ['nom' => 'affiche', 'description' => 'la même annonce en affiche A4']],
    'ecoute.mots_maison' => ['Boulangerie Exemple', '  franchisé  ', 'Troop'],
    'ecoute.sources' => [['connexion' => 'cockpit', 'chemin' => '/stores', 'champ' => 'nom', 'priorite' => 2, 'famille' => 'magasins'],
        ['connexion' => 'cockpit', 'chemin' => '/consultants', 'champ' => 'nom', 'priorite' => 1, 'famille' => 'consultants']],
    'depots.connus' => [['nom' => 'exemple/outil-prive', 'prive' => true], ['nom' => 'exemple/site-prive', 'prive' => true]],
    'fuseau' => 'Pacific/Kiritimati',
];
$rates = [];
foreach ($bons as $cle => $val) { [$c, $j] = $poser($cle, $cle === 'depots.connus' ? json_encode($val) : $val); if ($c !== 200) $rates[] = "$cle → $c " . json_encode($j, JSON_UNESCAPED_UNICODE); }
ok('les bonnes formes : 200 (une liste JSON, ou son texte)', $rates === [], implode(' | ', $rates));
ok('rangées normalisées (sites en minuscules sans doublon, mots rognés, sources par priorité)',
    json_decode((string) tr_reglage('visuel.sites'), true) === ['marque.test', 'www.marque.test']
    && json_decode((string) tr_reglage('ecoute.mots_maison'), true) === ['Boulangerie Exemple', 'franchisé', 'Troop']
    && array_column(json_decode((string) tr_reglage('ecoute.sources'), true), 'chemin') === ['/consultants', '/stores']
    && tr_reglage('fuseau') === 'Pacific/Kiritimati', (string) tr_reglage('visuel.sites') . ' ' . tr_reglage('ecoute.sources'));
[$c, $j] = $poser('fuseau', ['Asia/Tokyo']);
ok('un fuseau réglé, puis reçu en liste : 400 « une valeur simple », le fuseau d\'avant gardé (pas effacé en silence)',
    $c === 400 && str_contains((string) ($j['erreur'] ?? ''), 'fuseau') && str_contains((string) ($j['erreur'] ?? ''), 'valeur simple')
    && tr_reglage('fuseau') === 'Pacific/Kiritimati', "$c " . json_encode($j, JSON_UNESCAPED_UNICODE) . ' ' . tr_reglage('fuseau'));
$avant = tr_reglage('voix.nom');
[$c, $j] = $poser('voix.nom', ['Robot']);
ok('… de même un nom de voix reçu en liste : 400, et pas « Array » rangé à sa place', $c === 400 && tr_reglage('voix.nom') === $avant,
    "$c " . json_encode($j, JSON_UNESCAPED_UNICODE) . ' ' . var_export(tr_reglage('voix.nom'), true));
[$c] = $poser('fuseau', null);
ok('… un fuseau vide (null) l\'efface, comme avant', $c === 200 && tr_reglage('fuseau') === null);
$poser('fuseau', 'Pacific/Kiritimati');
[$c] = $poser('ecoute.mots_maison', []);
ok('une liste vide efface le réglage', $c === 200 && tr_reglage('ecoute.mots_maison') === null);
$poser('ecoute.mots_maison', $bons['ecoute.mots_maison']);

echo "\nSes polices et ses modèles (tests/fixtures/, une police libre)\n";
$police = tr_test_fichiers_maison();
$ds = tr_outil_executer('design_system_visuels', [], $ctx)[0];
ok('le design system dit ses polices et ses modèles', str_contains($ds, '"DejaVu Sans"') && str_contains($ds, 'titres en capitales') && !str_contains($ds, 'aucune police')
    && str_contains($ds, 'annonce : une annonce') && str_contains($ds, 'affiche : la même'), $ds);
ok('ses polices passent, les autres non', $refus($svg('DejaVu Sans')) === '' && str_contains($refus($svg('Comic Sans MS')), 'police hors design system : Comic Sans MS'));
ok('les photos de ses sites sont admises, pas les autres', tr_visuel_hote_admis('marque.test') && tr_visuel_hote_admis('www.marque.test') && !tr_visuel_hote_admis('marque.test.example.com'));
[$tm, $em] = tr_outil_executer('modele_visuel', (object) [], $ctx);
ok('modele_visuel : la liste de ses modèles', !$em && str_contains($tm, 'annonce (une annonce') && str_contains($tm, 'affiche (la même'), $tm);
[$tm, $em] = tr_outil_executer('modele_visuel', (object) ['nom' => 'affiche'], $ctx);
ok('modele_visuel : le SVG du modèle, pris dans ses données', !$em && str_contains($tm, 'viewBox="0 0 1240 1754"') && str_contains($tm, 'AFFICHE'), mb_substr($tm, 0, 200));
[$tm, $em] = tr_outil_executer('modele_visuel', (object) ['nom' => '../../config'], $ctx);
ok('modele_visuel : un nom hors de la liste ne lit aucun fichier', $em && !str_contains($tm, '<?php'), $tm);
$rendu = trim((string) shell_exec('command -v rsvg-convert 2>/dev/null')) !== '' && $police;
if ($rendu) {
    $e = tr_visuel_essai();
    ok('le rendu, avec la police du client, et ses deux modèles', str_contains($e, 'modèles : annonce ✓, affiche ✓'), $e);
} else echo "  (rsvg-convert ou DejaVu absent : rendu non essayé)\n";
// Une police déclarée dont le fichier manque dans ses données (visuel.polices[].fichier) : le design system et l'essai
// le disent (avant : rien, et le rendu passait en silence aux polices libres).
if ($police) {
    $policesAvant = tr_reglage('visuel.polices');
    tr_reglage_ecrire('visuel.polices', tr_maison_valider('visuel.polices', [['famille' => 'DejaVu Sans', 'fichier' => basename(TR_TEST_POLICE)],
        ['famille' => 'Titre Absent', 'fichier' => 'Titre-Absent.otf', 'usage' => 'les titres']]));
    $ds = tr_outil_executer('design_system_visuels', [], $ctx)[0];
    ok('une police déclarée sans son fichier : le design system nomme le fichier qui manque, pas celui qui est là',
        str_contains($ds, 'Titre-Absent.otf') && !str_contains($ds, basename(TR_TEST_POLICE)), $ds);
    ok('… tr_ds_polices_manquantes : ce fichier seulement', function_exists('tr_ds_polices_manquantes') && tr_ds_polices_manquantes() === ['Titre-Absent.otf']);
    if ($rendu) {
        $e = tr_visuel_essai();
        ok('… et l\'essai du déploiement le dit', str_contains($e, 'Titre-Absent.otf') && !str_contains($e, basename(TR_TEST_POLICE)), $e);
    }
    tr_reglage_ecrire('visuel.polices', $policesAvant);
    ok('… ses fichiers tous là : rien de signalé', !str_contains(tr_outil_executer('design_system_visuels', [], $ctx)[0], 'police qui manque'));
}

echo "\nSes mots, ses sources, ses dépôts\n";
$m = tr_ecoute_mots();
ok('les mots communs d\'abord, puis ceux de la maison (sans doublon)', array_slice($m, 0, 6) === ['Troop', 'Trooper', 'SMSAPI', 'ElevenLabs', 'Boulangerie Exemple', 'franchisé'] && count($m) === 6, json_encode($m, JSON_UNESCAPED_UNICODE));
tr_test_serveur(__DIR__ . '/faux_cockpit.php', 18939, $tmp);
tr_connexion_ecrire('cockpit', 'http://127.0.0.1:18939/consulant_bo/api/cockpit', ['url_formation' => 'http://127.0.0.1:18939/formation/api/cockpit'], TR_TEST_JETON);
$comptes = tr_ecoute_mots_relire();
ok('ses sources relues par sa connexion, dans l\'ordre de leurs priorités', $comptes === ['consultants' => 1, 'magasins' => 2]
    && json_decode((string) tr_reglage('ecoute.mots_auto'), true) === ['Sophie Lambert', 'Halle', 'Waterloo'], json_encode($comptes, JSON_UNESCAPED_UNICODE) . ' ' . tr_reglage('ecoute.mots_auto'));
tr_controles_echus();
ok('avec son cockpit : les contrôles de départ, les indicateurs, les blocs et leurs KPI', (int) tr_val('SELECT COUNT(*) FROM ai_tro_controles WHERE client_id = ?', [tr_client()]) > 0
    && tr_rapport_blocs('directeur-financier') !== [] && tr_blocs_kpi() !== [] && array_filter(tr_jauges()) !== []);
ok('ses dépôts connus (privés : notés, sans appel à GitHub)', tr_depots_connus([]) === 2
    && tr_tous('SELECT nom_complet, compte, prive, jeton FROM ai_tro_depots WHERE client_id = ? ORDER BY nom_complet', [tr_client()]) == [
        ['nom_complet' => 'exemple/outil-prive', 'compte' => 'exemple', 'prive' => 1, 'jeton' => -1], ['nom_complet' => 'exemple/site-prive', 'compte' => 'exemple', 'prive' => 1, 'jeton' => -1]]);
[$c, $j] = $http('GET', 'depots.php');
ok('la page des dépôts dit ses comptes GitHub', $c === 200 && ($j['comptes'] ?? null) === ['exemple'], "$c " . json_encode($j['comptes'] ?? null));
[$c, $j] = $http('GET', 'etat.php');
ok('la page sait le nom du client', $c === 200 && ($j['client']['nom'] ?? '') === 'Client 1', "$c " . json_encode($j['client'] ?? null, JSON_UNESCAPED_UNICODE));
tr_reglage_ecrire('erp.url', 'https://erp.exemple.test/api/v1/');
ok("son adresse de l'ERP, de ses réglages", tr_erp_base() === 'https://erp.exemple.test/api/v1');
tr_reglage_ecrire('erp.url', 'http://erp.exemple.test/api/v1');
try { tr_erp_base(); $erp = ''; } catch (TrSansErp $e) { $erp = $e->getMessage(); }
ok("une adresse de l'ERP refusée (http:// vers un autre hôte) vaut une adresse absente", $erp === "ce client n'a pas d'ERP pour la connexion");
tr_reglage_ecrire('erp.url', null);

echo "\nLe fuseau de chaque client\n";
tr_q_brut("UPDATE ai_tro_personnes SET telephone = '+32470000701' WHERE client_id = 1 AND profil = 'pdg'");   // la mise en route du client 1
$c2 = tr_client_creer('Client 2', 'client-2', '+32470000702');
tr_client_fixer($c2);
tr_reglage_ecrire('fuseau', 'Pacific/Pago_Pago');
$jour = function (int $c): array { tr_client_fixer($c); return [date_default_timezone_get(), date('Y-m-d'), strtotime('today')]; };
[$f1, $j1, $d1] = $jour(1);
[$f2, $j2, $d2] = $jour($c2);
ok('deux clients, deux fuseaux : deux « aujourd\'hui »', $f1 === 'Pacific/Kiritimati' && $f2 === 'Pacific/Pago_Pago' && $j1 !== $j2 && $d1 !== $d2, "$f1 $j1 · $f2 $j2");
[$faits] = tr_chez_chaque_client(fn() => date_default_timezone_get() . ' ' . date('Y-m-d'));
ok('le cron : chaque client à son fuseau, puis le fuseau d\'avant remis', $faits === ["client 1 : Pacific/Kiritimati $j1", "client $c2 : Pacific/Pago_Pago $j2"]
    && date_default_timezone_get() === 'Pacific/Pago_Pago' && tr_client() === $c2, json_encode($faits) . ' ' . date_default_timezone_get());
tr_reglage_ecrire('fuseau', null);
tr_client_fixer($c2);
ok('sans fuseau réglé ni fuseau_defaut au serveur : UTC', date_default_timezone_get() === 'UTC' && tr_fuseau_defaut() === 'UTC');
tr_q('INSERT INTO ai_tro_reglages (client_id, cle, val, secret, maj) VALUES (?, ?, ?, 0, ?)', [$c2, 'fuseau', 'Mars/Olympus', tr_maintenant()]);
tr_client_fixer($c2);
ok('un fuseau illisible en base : ignoré (UTC)', date_default_timezone_get() === 'UTC');
tr_reglage_ecrire('fuseau', null);
// fuseau_defaut, dans config.php du serveur : pour les clients sans fuseau, et la plateforme.
$cfg = (require "$tmp/config.php") + ['fuseau_defaut' => 'Asia/Tokyo'];
file_put_contents("$tmp/config-fuseau.php", '<?php return ' . var_export($cfg, true) . ";\n");
$sous = fn(string $php): string => trim((string) shell_exec('TROOPER_CONFIG=' . escapeshellarg("$tmp/config-fuseau.php") . ' ' . escapeshellarg(PHP_BINARY)
    . ' -r ' . escapeshellarg('require ' . var_export("$racine/src/tout.php", true) . '; ' . $php) . ' 2>&1'));
ok('fuseau_defaut du serveur : la plateforme et les clients sans fuseau ; un client réglé garde le sien',
    $sous("tr_config(); echo date_default_timezone_get(), ' ';tr_client_fixer($c2); echo date_default_timezone_get(), ' '; tr_client_fixer(1); echo date_default_timezone_get();")
    === 'Asia/Tokyo Asia/Tokyo Pacific/Kiritimati', $sous("tr_config(); echo date_default_timezone_get();"));
file_put_contents("$tmp/config-fuseau.php", '<?php return ' . var_export(['fuseau_defaut' => 'Pas/Un_Fuseau'] + $cfg, true) . ";\n");
ok('un fuseau_defaut illisible : UTC', $sous('tr_config(); echo date_default_timezone_get();') === 'UTC');


echo "\nSans les polices libres de la plateforme\n";
// Le dossier des polices libres manque (polices_libres de la configuration vers un dossier absent) : l'essai le dit, rien
// n'est rendu en carrés vides.
file_put_contents("$tmp/config-polices.php", '<?php return ' . var_export(['polices_libres' => "$tmp/pas-de-polices-libres"] + (require "$tmp/config.php"), true) . ";\n");
$sansLibres = fn(string $php): string => trim((string) shell_exec('TROOPER_CONFIG=' . escapeshellarg("$tmp/config-polices.php") . ' ' . escapeshellarg(PHP_BINARY)
    . ' -r ' . escapeshellarg('require ' . var_export("$racine/src/tout.php", true) . '; tr_client_fixer(1); ' . $php) . ' 2>&1'));
$manque = 'rendu des visuels indisponible : les polices libres de la plateforme manquent sur le serveur (paquet fonts-dejavu-core)';
$essai = $sansLibres("try { \$r = tr_visuel_essai(); echo 'RÉUSSI ', \$r; } catch (RuntimeException \$e) { echo \$e->getMessage(); }");
ok('tr_visuel_essai : les polices libres absentes, il le dit au lieu de se dire réussi', $essai === $manque, $essai);
$tache = $sansLibres("echo tr_tache('visuel');");
ok('… la tâche « visuel » (worker.php visuel <client>) le rapporte aussi', $tache === "visuels : $manque", $tache);
$rendre = $sansLibres("try { tr_visuel_rendre(" . var_export($svg('sans-serif'), true) . "); echo 'RENDU'; } catch (RuntimeException \$e) { echo \$e->getMessage(); }");
ok('… et un visuel n\'est pas rendu (ni post, ni affiche) : le refus en clair', $rendre === $manque, $rendre);

echo "\nUn dossier des polices libres sans les familles de DejaVu (L2-R31)\n";
// Le dossier n'est pas vide, mais il ne tient ni DejaVu Sans (le dernier recours) ni DejaVu Serif : le rendu est refusé
// comme sans polices libres, en nommant les familles absentes, et l'essai le dit. Le témoin : DejaVu Sans Mono (une
// autre famille, de nom voisin), toujours là avec les polices libres (dans fonts-dejavu-core, ou fonts-dejavu-mono qu'il tire).
$autre = is_file(TR_POLICES_LIBRES . '/DejaVuSansMono.ttf') ? TR_POLICES_LIBRES . '/DejaVuSansMono.ttf' : null;
if ($autre === null) echo "  ~ SAUTÉ : DejaVuSansMono.ttf absente du dossier des polices libres (" . TR_POLICES_LIBRES . ")\n";
else {
    $autreDir = "$tmp/libres-sans-dejavu";
    @mkdir($autreDir, 0700, true);
    copy($autre, "$autreDir/" . basename($autre));
    file_put_contents("$tmp/config-sans-dejavu.php", '<?php return ' . var_export(['polices_libres' => $autreDir] + (require "$tmp/config.php"), true) . ";\n");
    $sansDejavu = fn(string $php): string => trim((string) shell_exec('TROOPER_CONFIG=' . escapeshellarg("$tmp/config-sans-dejavu.php") . ' ' . escapeshellarg(PHP_BINARY)
        . ' -r ' . escapeshellarg('require ' . var_export("$racine/src/tout.php", true) . '; tr_client_fixer(1); ' . $php) . ' 2>&1'));
    $manqueFamilles = 'rendu des visuels indisponible : les polices libres de la plateforme manquent sur le serveur (introuvables : DejaVu Sans, DejaVu Serif ; paquet fonts-dejavu-core)';
    $r = $sansDejavu("try { tr_visuel_rendre(" . var_export($svg('sans-serif'), true) . "); echo 'RENDU'; } catch (RuntimeException \$e) { echo \$e->getMessage(); }");
    ok('un dossier qui ne tient que ' . basename($autre) . ' : le rendu est refusé, les familles absentes nommées', $r === $manqueFamilles, $r);
    $essai = $sansDejavu("try { \$r = tr_visuel_essai(); echo 'RÉUSSI ', \$r; } catch (RuntimeException \$e) { echo \$e->getMessage(); }");
    ok('… tr_visuel_essai le dit au lieu de se dire réussi', $essai === $manqueFamilles, $essai);
    $tache = $sansDejavu("echo tr_tache('visuel');");
    ok('… et la tâche « visuel » le rapporte', $tache === "visuels : $manqueFamilles", $tache);
    // une seule famille manque (DejaVu Sans là, pas DejaVu Serif) : elle seule est nommée
    if (is_file(TR_POLICES_LIBRES . '/DejaVuSans.ttf')) {
        copy(TR_POLICES_LIBRES . '/DejaVuSans.ttf', "$autreDir/DejaVuSans.ttf");
        $r = $sansDejavu("try { tr_visuel_fontconfig(); echo 'CONFIGURÉ'; } catch (RuntimeException \$e) { echo \$e->getMessage(); }");
        ok('… DejaVu Sans posée, DejaVu Serif absente (serif, cursive) : refusé, elle seule nommée',
            $r === 'rendu des visuels indisponible : les polices libres de la plateforme manquent sur le serveur (introuvable : DejaVu Serif ; paquet fonts-dejavu-core)', $r);
    }
}

echo "\nUn dossier des polices libres qui tient d'autres familles\n";
// Correctif 2 : sur le runner de la CI, le dossier de DejaVu tient aussi DejaVu Math TeX Gyre (paquet fonts-dejavu-extra),
// que fontconfig choisissait pour une famille sans police (« sans », aucune font-family, une famille inconnue). Le cas est
// rejoué avec une autre police libre posée à côté de DejaVu Sans et DejaVu Serif, dans un dossier à part (polices_libres
// de la configuration), pour le client 2 (sans polices à lui).
$intrus = array_filter([TR_POLICES_LIBRES . '/DejaVuMathTeXGyre.ttf' => 'DejaVu Math TeX Gyre', '/usr/share/fonts/opentype/inter/Inter-Regular.otf' => 'Inter'],
    fn($f) => is_file($f), ARRAY_FILTER_USE_KEY);
$base = [TR_POLICES_LIBRES . '/DejaVuSans.ttf', TR_POLICES_LIBRES . '/DejaVuSerif.ttf'];
if ($fcMatch === '' || !$intrus || array_filter($base, fn($f) => !is_file($f)))
    echo "  ~ SAUTÉ : fc-match, DejaVu Sans et DejaVu Serif, ou une autre police libre (DejaVu Math TeX Gyre, Inter) manquent ici\n";
else {
    $plusDir = "$tmp/libres-plus";
    @mkdir($plusDir, 0700, true);
    foreach ([...$base, ...array_keys($intrus)] as $f) copy($f, "$plusDir/" . basename($f));
    file_put_contents("$tmp/config-libres-plus.php", '<?php return ' . var_export(['polices_libres' => $plusDir] + (require "$tmp/config.php"), true) . ";\n");
    $plus = fn(string $php): string => trim((string) shell_exec('TROOPER_CONFIG=' . escapeshellarg("$tmp/config-libres-plus.php") . ' ' . escapeshellarg(PHP_BINARY)
        . ' -r ' . escapeshellarg('require ' . var_export("$racine/src/tout.php", true) . "; tr_client_fixer($c2); " . $php) . ' 2>&1'));
    $confPlus = $plus('echo tr_visuel_fontconfig();');
    // La famille telle que la demande rsvg-convert : le « - » d'un nom générique échappé pour fc-match.
    $fc = fn(string $famille): string => trim((string) shell_exec('FONTCONFIG_FILE=' . escapeshellarg($confPlus) . ' HOME=' . escapeshellarg($tmp) . ' '
        . escapeshellarg($fcMatch) . ' -f ' . escapeshellarg('%{file}|%{family}') . ' ' . escapeshellarg(str_replace('-', '\-', $famille)) . ' 2>/dev/null'));
    $famIntrus = reset($intrus);
    ok("la configuration de rendu voit bien l'autre police libre ($famIntrus)", str_ends_with($fc($famIntrus), "|$famIntrus"), $fc($famIntrus));
    $vues = [];
    foreach (['sans-serif', 'sans', 'sans serif', 'Times New Roman', 'Marque Absente'] as $famille) $vues[$famille] = $fc($famille);
    ok('« sans-serif », « sans », et une famille sans police mènent à DejaVu Sans du dossier des polices libres, jamais à l\'autre police',
        !array_filter($vues, fn($v) => !str_starts_with($v, "$plusDir/") || !str_ends_with($v, '|DejaVu Sans')), json_encode($vues, JSON_UNESCAPED_UNICODE));
    ok('« serif » et « cursive » à DejaVu Serif', str_ends_with($fc('serif'), '|DejaVu Serif') && str_ends_with($fc('cursive'), '|DejaVu Serif'),
        $fc('serif') . ' / ' . $fc('cursive'));
    if (trim((string) shell_exec('command -v rsvg-convert 2>/dev/null')) !== '') {
        // Le vrai chemin du rendu (tr_visuel_rendre) : un texte sans font-family est dessiné comme en sans-serif. Le design
        // system du client 2 vient du même faux Social.
        tr_client_fixer($c2);
        tr_connexion_ecrire('social', 'http://127.0.0.1:18937/api/v1/social', ['ds_url' => 'http://127.0.0.1:18937/'], TR_TEST_JETON);
        $rendus = [$svg('sans-serif'), str_replace(' font-family="sans-serif"', '', $svg('sans-serif')), $svg('serif')];
        $md5 = explode(' ', $plus('foreach (' . var_export($rendus, true) . ' as $s) { [$png] = tr_visuel_rendre($s, null, TR_DS_FORMATS, "png", null, 0.25); echo md5($png), " "; }'));
        ok('rendu : un texte sans font-family est dessiné en DejaVu Sans, comme sans-serif (pas avec l\'autre police), serif reste à part',
            count($md5) === 3 && strlen($md5[0]) === 32 && $md5[1] === $md5[0] && $md5[2] !== $md5[0], implode(' ', $md5));
    } else echo "  ~ SAUTÉ : rsvg-convert absent, le rendu sans font-family n'est pas essayé\n";
    tr_client_fixer($c2);
    tr_visuel_fontconfig();   // la configuration de rendu du client 2 revient aux polices libres de la plateforme
}

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
