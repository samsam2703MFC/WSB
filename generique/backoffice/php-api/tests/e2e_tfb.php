<?php
// ============================================================================
//  e2e_tfb.php : le site de The Franchise Buddy (projets/tfb), tel que wsm le pose.
//
//    1. le site est complet : pages, assets, tarifs lisibles ;
//    2. la demande de devis (_wsb/app/demande.php) : le devis est RECALCULÉ par le
//       serveur avec assets/tarifs.json (formule possible selon les points de vente,
//       modules inclus, facturation mensuelle seulement), champs obligatoires, champ piège, limite ;
//    3. l'API privée (_wsb/prive/app/demandes.php) liste et marque les demandes ;
//    4. lib.php n'est jamais servi seul ; aucun tiret cadratin dans les textes.
//
//  Hors ligne : le site est assemblé dans un dossier temporaire (comme cmd_projet :
//  site/ + projets/_wsb + app/ → _wsb/app, app/prive/ → _wsb/prive/app), servi par
//  php -S, avec une base SQLite à la place de MySQL (schema.sql traduit).
//  Sans straz.php devant _wsb/prive (Apache le pose sur le serveur) : ici, l'API seule.
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}
function cp_r(string $de, string $vers): void {
    @mkdir($vers, 0777, true);
    foreach (scandir($de) as $f) {
        if ($f === '.' || $f === '..') continue;
        is_dir("$de/$f") ? cp_r("$de/$f", "$vers/$f") : copy("$de/$f", "$vers/$f");
    }
}

$racine = dirname(__DIR__, 4);
$P = "$racine/projets/tfb";
$tmp = sys_get_temp_dir() . '/e2e_tfb_' . getmypid();
$site = "$tmp/site";

echo "-- 1. le site est complet --\n";
foreach (['index.html', 'abonnement.html', 'panier.html', 'merci.html', 'Back office.dc.html', 'assets/site.css', 'assets/site.js', 'assets/gestion.js', 'assets/tarifs.json'] as $f)
    ok("site/$f", is_file("$P/site/$f"));
$T = json_decode((string) file_get_contents("$P/site/assets/tarifs.json"), true);
ok('tarifs.json lisible, trois formules', is_array($T) && count($T['formules'] ?? []) === 3);
$annuel = [];
foreach (array_merge(glob("$P/site/*.html"), ["$P/site/assets/site.js", "$P/site/assets/tarifs.json"]) as $f)
    if (preg_match('/data-act="fact"|Annuel|annuel_mois_offerts|mois offerts/u', (string) file_get_contents($f))) $annuel[] = basename($f);
ok('aucune facturation annuelle proposée', $annuel === [], $annuel);
$manquants = [];
foreach (glob("$P/site/*.html") as $page) {
    preg_match_all('/(?:src|href)="(assets\/[^"#?]+)"/', (string) file_get_contents($page), $m);
    foreach ($m[1] as $a) if (!is_file("$P/site/$a")) $manquants[] = basename($page) . ' → ' . $a;
}
ok('chaque asset cité par une page existe', $manquants === [], $manquants);
$accueil = (string) file_get_contents("$P/site/index.html");
ok('l’accueil cite les plateformes de livraison', str_contains($accueil, 'id="plateformes"') && str_contains($accueil, 'Uber Eats') && str_contains($accueil, 'Glovo') && str_contains($accueil, 'Localimus'));
$pla = array_values(array_filter($T['modules'] ?? [], fn($m) => $m['k'] === 'pla'))[0] ?? null;
ok('module « Plateformes de livraison » : en option, inclus dans Enterprise', $pla !== null && $pla['prix'] > 0 && ($pla['inclus'] ?? []) === ['enterprise'], $pla);
$ia = array_values(array_filter($T['modules'] ?? [], fn($m) => $m['k'] === 'ia'))[0] ?? null;
ok('module « Assistant IA » : en option, inclus dans Enterprise', $ia !== null && $ia['prix'] > 0 && ($ia['inclus'] ?? []) === ['enterprise'], $ia);
ok('l’accueil présente les agents Trooper, reliés à la base, avec le lien vers Trooper', str_contains($accueil, 'id="assistant-ia"') && str_contains($accueil, 'Animateur réseau') && str_contains($accueil, 'Responsable production') && str_contains($accueil, 'data-bc="trooper" data-bc-chemin="#agents"') && str_contains($accueil, 'n’entraînent aucun modèle'));
// Les deux dashboards : une page chacun, chaque fonction avec sa capture.
foreach (['dashboard-marque.html' => [15, 'marque'], 'dashboard-franchise.html' => [18, 'franchise']] as $page => [$n, $dossier]) {
    $h = (string) @file_get_contents("$P/site/$page");
    preg_match_all('/<article id="([a-z-]+)" class="ws-fonc__item">.*?<img src="assets\/ecrans\/' . $dossier . '\/([a-z-]+)\.webp"/s', $h, $m);
    ok("$page : $n fonctions, chacune avec sa capture", count($m[1]) === $n && $m[1] === $m[2], [count($m[1]), array_diff($m[1], $m[2])]);
    ok("$page : dans la navigation de l’accueil", str_contains($accueil, 'href="' . $page . '"'));
    ok("$page : ni nom ni logo d’une vraie marque", !preg_match('/atelier/i', $h));
}
$socle = array_column($T['socle'] ?? [], 'page', 'k');
ok('les cartes du socle mènent aux pages des dashboards', $socle === ['bof' => 'dashboard-marque.html', 'bofe' => 'dashboard-franchise.html'], $socle);

echo "-- 2. la demande de devis --\n";
cp_r("$P/site", $site);
cp_r("$racine/projets/_wsb", "$site/_wsb");
@mkdir("$site/_wsb/app", 0777, true); @mkdir("$site/_wsb/prive/app", 0777, true);
foreach (glob("$P/app/*.php") as $f) copy($f, "$site/_wsb/app/" . basename($f));
foreach (glob("$P/app/prive/*.php") as $f) copy($f, "$site/_wsb/prive/app/" . basename($f));
$sql = (string) file_get_contents("$P/schema.sql");
ok('schema.sql rejouable (CREATE TABLE IF NOT EXISTS)', str_contains($sql, 'CREATE TABLE IF NOT EXISTS tfb_demandes'));
$sql = implode("\n", array_filter(explode("\n", $sql), fn($l) => !preg_match('/^\s*(--|KEY )/', $l)));
$sql = preg_replace(['/,\s*\n\)/', '/\)\s*ENGINE=[^;]*;/'], ["\n)", ');'], $sql);
$sql = str_replace(['INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY', ' UNSIGNED'], ['INTEGER PRIMARY KEY AUTOINCREMENT', ''], $sql);
(new PDO("sqlite:$tmp/tfb.sqlite"))->exec($sql);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/tfb.sqlite', 'user' => '', 'pass' => ''];\n");

$port = 8300 + getmypid() % 500;
$srv = proc_open(['php', '-S', "127.0.0.1:$port", '-t', $site], [1 => ['file', "$tmp/srv.log", 'a'], 2 => ['file', "$tmp/srv.log", 'a']], $pp, null, ['PROJET_CONFIG' => "$tmp/config.php"] + getenv());
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
function req(string $meth, string $chemin, $corps = null, string $type = 'application/json', string $ip = ''): array {
    global $port;
    $h = $type !== '' ? "Content-Type: $type\r\n" : '';
    $ctx = stream_context_create(['http' => ['method' => $meth, 'header' => $h, 'content' => is_array($corps) ? json_encode($corps) : (string) $corps, 'ignore_errors' => true]]);
    $r = @file_get_contents("http://127.0.0.1:$port/$chemin", false, $ctx);
    $code = (int) (preg_match('/ (\d{3}) /', $http_response_header[0] ?? '', $m) ? $m[1] : 0);
    return [$code, json_decode((string) $r, true)];
}
$client = ['societe' => 'Réseau Exemple SRL', 'nom' => 'Camille Exemple', 'email' => 'camille@exemple.be', 'pays' => 'LU', 'tva' => 'LU 1234 5678', 'paiement' => 'sepa', 'accord' => true];

// Starter pour 12 points de vente : passe en Pro ; Webshop y est inclus, Consultant non ;
// « annee » envoyé par un ancien panier : facturé au mois quand même.
[$c, $j] = req('POST', '_wsb/app/demande.php', ['panier' => ['formule' => 'starter', 'pdv' => 12, 'facturation' => 'annee', 'modules' => ['con' => true, 'web' => true], 'materiel' => ['pos' => 2], 'services' => ['mer' => true]], 'client' => $client, 'site_web' => '']);
ok('demande acceptée, numéro TFB-AAAA-0001', $c === 200 && ($j['numero'] ?? '') === 'TFB-' . date('Y') . '-0001', [$c, $j]);
[$c, $j] = req('GET', '_wsb/prive/app/demandes.php');
$d = $j['demandes'][0] ?? [];
ok('Starter au-delà de 9 points de vente → Pro', ($d['formule'] ?? '') === 'pro', $d['formule'] ?? null);
ok('par mois : (149 + 19) × 12 points de vente = 2 016 €', ($d['mensuel_ht_cents'] ?? 0) === 201600, $d['mensuel_ht_cents'] ?? null);
ok('facturation mensuelle seulement : chaque mois = 2 016 €, « annee » ignoré', ($d['recurrent_ht_cents'] ?? 0) === 201600 && ($d['facturation'] ?? '') === 'mois', [$d['recurrent_ht_cents'] ?? null, $d['facturation'] ?? null]);
ok('une fois : 2 × 1 290 + 1 500 = 4 080 €', ($d['unique_ht_cents'] ?? 0) === 408000, $d['unique_ht_cents'] ?? null);
ok('Webshop inclus dans Pro : pas de ligne', !in_array('web', array_column($d['lignes'] ?? [], 'k'), true));
ok('n° de TVA nettoyé', ($d['tva'] ?? '') === 'LU12345678', $d['tva'] ?? null);

// Enterprise : sur devis, les modules sont tous inclus.
[$c, $j] = req('POST', '_wsb/app/demande.php', ['panier' => ['formule' => 'enterprise', 'pdv' => 80, 'modules' => ['con' => true, 'aff' => true, 'pla' => true]], 'client' => $client]);
[, $l] = req('GET', '_wsb/prive/app/demandes.php');
$d = $l['demandes'][0] ?? [];
ok('Enterprise : montant mensuel « sur devis » (null)', $c === 200 && array_key_exists('mensuel_ht_cents', $d) && $d['mensuel_ht_cents'] === null, $d);
ok('Enterprise : une seule ligne, la formule', count($d['lignes'] ?? []) === 1);

// Plateformes de livraison : en option dans Pro, par point de vente.
[$c, $j] = req('POST', '_wsb/app/demande.php', ['panier' => ['formule' => 'pro', 'pdv' => 3, 'modules' => ['pla' => true]], 'client' => $client]);
[, $l] = req('GET', '_wsb/prive/app/demandes.php');
$d = $l['demandes'][0] ?? [];
ok('Plateformes dans Pro : (149 + ' . $pla['prix'] . ') × 3 par mois', $c === 200 && ($d['mensuel_ht_cents'] ?? 0) === (149 + $pla['prix']) * 3 * 100 && in_array('pla', array_column($d['lignes'] ?? [], 'k'), true), $d);

[$c, $j] = req('POST', '_wsb/app/demande.php', ['panier' => ['formule' => 'pro'], 'client' => ['societe' => '', 'nom' => 'x', 'email' => 'pas-un-mail', 'accord' => true]]);
ok('champs manquants : 422 avec la liste', $c === 422 && ($j['champs'] ?? []) === ['societe', 'email'], [$c, $j]);
[$c, $j] = req('POST', '_wsb/app/demande.php', ['panier' => ['formule' => 'inconnue'], 'client' => $client]);
ok('sans formule valable : 422', $c === 422 && in_array('formule', $j['champs'] ?? [], true), [$c, $j]);
[$c, $j] = req('POST', '_wsb/app/demande.php', ['panier' => ['formule' => 'pro'], 'client' => ['accord' => false] + $client]);
ok('sans accord : 422', $c === 422 && in_array('accord', $j['champs'] ?? [], true), [$c, $j]);
[$c, $j] = req('POST', '_wsb/app/demande.php', ['panier' => ['formule' => 'pro'], 'client' => $client, 'site_web' => 'http://spam.example']);
[, $l] = req('GET', '_wsb/prive/app/demandes.php');
ok('champ piège rempli : réponse normale, rien d’écrit', $c === 200 && ($j['numero'] ?? null) === '' && count($l['demandes'] ?? []) === 3, [$c, $j, count($l['demandes'] ?? [])]);
[$c] = req('POST', '_wsb/app/demande.php', 'societe=x', 'application/x-www-form-urlencoded');
ok('un formulaire ordinaire (pas du JSON) : 415', $c === 415, $c);
[$c] = req('GET', '_wsb/app/demande.php');
ok('GET : 405', $c === 405, $c);
for ($i = 0; $i < 2; $i++) req('POST', '_wsb/app/demande.php', ['panier' => ['formule' => 'pro'], 'client' => $client]);
[$c] = req('POST', '_wsb/app/demande.php', ['panier' => ['formule' => 'pro'], 'client' => $client]);
ok('6e demande de la même adresse dans l’heure : 429', $c === 429, $c);

echo "-- 3. l'API privée --\n";
[, $l] = req('GET', '_wsb/prive/app/demandes.php');
$id = (int) ($l['demandes'][0]['id'] ?? 0);
[$c] = req('POST', '_wsb/prive/app/demandes.php', ['id' => $id, 'statut' => 'traitee']);
[, $l] = req('GET', '_wsb/prive/app/demandes.php');
ok('marquer une demande « traitée »', $c === 200 && ($l['demandes'][0]['statut'] ?? '') === 'traitee' && !empty($l['demandes'][0]['traitee_le']));
[$c] = req('POST', '_wsb/prive/app/demandes.php', json_encode(['id' => $id, 'statut' => 'nouvelle']), 'text/plain');
ok('marquer sans JSON (formulaire d’un autre site) : 415', $c === 415, $c);
[$c] = req('POST', '_wsb/prive/app/demandes.php', ['id' => $id, 'statut' => 'supprimee']);
ok('statut inconnu : 422', $c === 422, $c);

echo "-- 4. ce qui ne doit pas sortir --\n";
[$c] = req('GET', '_wsb/app/lib.php');
ok('lib.php servi seul : 404', $c === 404, $c);
[$c] = req('GET', '_wsb/app/marka.php');
ok('marka.php servi seul : 404', $c === 404, $c);
$tirets = [];
foreach (array_merge(glob("$P/site/*.html"), ["$P/site/assets/site.js", "$P/site/assets/gestion.js", "$P/site/assets/tarifs.json"]) as $f)
    if (str_contains((string) file_get_contents($f), '—')) $tirets[] = basename($f);
ok('aucun « — » dans les textes du site', $tirets === [], $tirets);
$log = (string) @file_get_contents("$tmp/srv.log");
ok('le journal du serveur est propre', !preg_match('/(Fatal|Warning|Deprecated|Notice)/', $log), substr($log, 0, 400));

proc_terminate($srv);
exec('rm -rf ' . escapeshellarg($tmp));
echo "\n" . ($fail ? "ÉCHEC : $fail sur " . ($pass + $fail) : "OK, $pass assertions") . "\n";
exit($fail ? 1 : 0);
