<?php
// Test du mode cockpit (consultant_BO) sur une base MySQL/MariaDB de TEST : connexion du siège, clé d'erp_cles,
// conversation, sous-agents, Formation (lecture, écriture, suppression confirmée) sur un faux cockpit.
//   mysql -uroot -e "CREATE DATABASE atelierby_db; CREATE USER 'cockpit'@'localhost' IDENTIFIED BY 'essai'; GRANT ALL ON atelierby_db.* TO 'cockpit'@'localhost';"
//   php trooper/tests/e2e_cockpit.php
// Refuse de tourner si shared/config/config.php existe déjà (un vrai serveur) : il écrit le sien, puis l'efface.
declare(strict_types=1);
$C = dirname(__DIR__, 2); $S = sys_get_temp_dir() . '/trooper-cockpit-' . getmypid(); @mkdir("$S/cockpit", 0770, true);
if (is_file("$C/shared/config/config.php") && !getenv('TROOPER_TEST_CONFIG_OK')) { fwrite(STDERR, "shared/config/config.php existe : test refusé (serveur ?)
"); exit(2); }
register_shutdown_function(fn() => getenv('TROOPER_TEST_CONFIG_OK') ?: @unlink("$C/shared/config/config.php")); $pf = 18951; $ps = 18952;
$ok = 0; $ko = 0;
function ok($q, $v, $d = '') { global $ok, $ko; if ($v) { $ok++; echo "  ✓ $q\n"; } else { $ko++; echo "  ✗ $q — $d\n"; } }
file_put_contents("$C/shared/config/config.php", "<?php return ['db' => ['host' => '127.0.0.1', 'port' => '3306', 'name' => 'atelierby_db', 'user' => 'cockpit', 'password' => 'essai', 'charset' => 'utf8mb4']];\n");
require "$C/shared/src/Db.php"; require "$C/shared/src/erp_cles.php";
Db::exec('CREATE TABLE IF NOT EXISTS ceo_app_setting (`key` VARCHAR(64) PRIMARY KEY, value MEDIUMTEXT)');
erpClesSchema();
$secret = bin2hex(random_bytes(16));
foreach (['authSecret' => json_encode($secret), 'authPasswordHash' => json_encode(password_hash('motdepasse-siege', PASSWORD_DEFAULT))] as $k => $v)
  Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$k, $v]);
erpCleEcrire('anthropic_api_key', 'sk-ant-test-cle-factice-123456', true, 'Anthropic');
putenv("FAUX_JOURNAL=$S/cockpit/faux.jsonl");
$faux = proc_open([PHP_BINARY, '-S', "127.0.0.1:$pf", "$C/trooper/tests/faux_claude.php"], [1 => ['file', "$S/cockpit/faux.log", 'a'], 2 => ['file', "$S/cockpit/faux.log", 'a']], $p1);
file_put_contents("$S/cockpit/service-token", str_repeat('j', 40));
$env = ['TROOPER_SANS_SYNCHRO_AUTO' => '1', 'TROOPER_MARKETING_URL' => 'http://127.0.0.1:18953/marketing/api/v1/marketing', 'TROOPER_LANDING_URL' => 'http://127.0.0.1:18953/landing',
        'TROOPER_MARKETING_JETON_FICHIER' => "$S/cockpit/service-token", 'TROOPER_CONNEXION' => '1', 'TROOPER_COCKPIT_URL' => 'http://127.0.0.1:18953', 'TROOPER_ANTHROPIC_URL' => "http://127.0.0.1:$pf", 'TROOPER_DONNEES' => "$S/cockpit/donnees", 'PATH' => getenv('PATH')];
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$ps", '-t', "$C/trooper/public/trooper"], [1 => ['file', "$S/cockpit/site.log", 'a'], 2 => ['file', "$S/cockpit/site.log", 'a']], $p2, "$C/trooper/public/trooper", $env);
putenv("FAUX_COCKPIT_JOURNAL=$S/cockpit/cockpit.jsonl");
$fck = proc_open([PHP_BINARY, '-S', '127.0.0.1:18953', "$C/trooper/tests/faux_cockpit.php"], [1 => ['file', "$S/cockpit/fck.log", 'a'], 2 => ['file', "$S/cockpit/fck.log", 'a']], $p3);
usleep(700000);
register_shutdown_function(function () use ($faux, $srv, $fck) { proc_terminate($faux); proc_terminate($srv); proc_terminate($fck); });
$jar = "$S/cockpit/cookies.txt"; @unlink($jar);
$http = function (string $m, string $ch, ?array $b = null) use ($ps, $jar) {
  $c = curl_init("http://127.0.0.1:$ps/api/$ch"); curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 60,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1']]);
  if ($b !== null) curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($b));
  $r = curl_exec($c); $code = curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c); return [$code, (string) $r, json_decode((string) $r, true)];
};
[$c, , $j] = $http('GET', 'etat.php');
ok('sans connexion : 401, la page demande le mot de passe', $c === 401 && !empty($j['connexion']));
[$c, , $j] = $http('POST', 'connexion.php', ['mot_de_passe' => 'faux']);
ok('mauvais mot de passe : refusé', $c === 401 && str_contains($j['erreur'], 'incorrect'));
[$c, , $j] = $http('POST', 'connexion.php', ['mot_de_passe' => 'motdepasse-siege']);
ok('mot de passe du siège : connecté (cookie du cockpit)', $c === 200 && $j['connecte'] && $j['cockpit']);
[$c, , $j] = $http('GET', 'etat.php');
ok('etat : la clé vient d\'erp_cles, masquée ; modèle le plus puissant', $c === 200 && $j['cle']['connectee'] && str_contains($j['cle']['source'], 'erp_cles') && !str_contains(json_encode($j), 'factice') && $j['modele'] === 'claude-fable-5-2', substr(json_encode($j), 0, 300));
ok('tables troop_ créées dans la base du cockpit', (int) Db::row("SELECT COUNT(*) n FROM information_schema.tables WHERE table_schema = 'atelierby_db' AND table_name LIKE 'troop\\_%'")['n'] === 13);
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, note cette idée : la carte cadeau']);
ok('conversation en flux (MariaDB)', $c === 200 && str_contains($corps, 'event: fin'), substr($corps, -300));
ok("l'idée est dans troop_memoire", (int) Db::row("SELECT COUNT(*) n FROM troop_memoire WHERE genre = 'idee'")['n'] === 1);
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'lance une mission']);
$fin = time() + 40; $st = '';
while (time() < $fin) { $http('GET', 'questions.php'); $st = (string) (Db::row("SELECT statut FROM troop_missions WHERE parent_id IS NULL ORDER BY id DESC LIMIT 1")['statut'] ?? ''); if ($st === 'fini') break; usleep(500000); }
ok('sous-agents en vrais processus, mode cockpit : mission finie', $st === 'fini', $st . ' ' . @file_get_contents("$S/cockpit/donnees/journaux/worker.log"));
$h = json_decode((string) file("$S/cockpit/faux.jsonl")[0], true)['headers'];
ok('appel à Claude : version 2026-10-21', $h['version'] === '2026-10-21');
$lc = fn() => array_map(fn($l) => json_decode($l, true), @file("$S/cockpit/cockpit.jsonl", FILE_IGNORE_NEW_LINES) ?: []);
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, lis la formation']);
$r = $lc();
ok('Formation, lecture : GET /formation/api/cockpit/formation/sop/liste, en siège', ($r[0]['methode'] ?? '') === 'GET' && ($r[0]['uri'] ?? '') === '/formation/api/cockpit/formation/sop/liste' && str_contains($r[0]['cookie'] ?? '', '.'), json_encode($r));
[$exp, $sig] = array_pad(explode('.', (string) ($r[0]['cookie'] ?? '.'), 2), 2, '');
ok('le cookie du siège est valide (même secret que le cockpit)', hash_equals(hash_hmac('sha256', $exp, $secret), $sig));
ok('Troop a reçu la réponse du cockpit', str_contains($corps, 'HTTP 200'), substr($corps, -300));
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, écris la SOP de la caisse']);
$r = $lc();
ok('Formation, écriture : POST /formation/sop/fiche avec le corps', ($r[1]['methode'] ?? '') === 'POST' && ($r[1]['uri'] ?? '') === '/formation/api/cockpit/formation/sop/fiche' && ($r[1]['corps']['titre'] ?? '') === 'Ouvrir la caisse', json_encode($r[1] ?? null));
ok("l'écriture est gardée au journal de Troop", (int) Db::row("SELECT COUNT(*) n FROM troop_actions WHERE genre = 'formation' AND statut = 'fait'")['n'] === 1);
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, supprime la compétence 12']);
ok("Formation, suppression : rien n'est envoyé, action en attente", count($lc()) === 2 && (int) Db::row("SELECT COUNT(*) n FROM troop_actions WHERE genre = 'formation' AND statut = 'attente'")['n'] === 1);
$aid = (int) (Db::row("SELECT id FROM troop_actions WHERE genre = 'formation' AND statut = 'attente'")['id'] ?? 0);
[$c] = $http('POST', 'questions.php', ['op' => 'confirmer', 'id' => $aid]);
$r = $lc();
ok('le PDG confirme : DELETE /formation/competences/12 envoyé', ($r[2]['methode'] ?? '') === 'DELETE' && ($r[2]['uri'] ?? '') === '/formation/api/cockpit/formation/competences/12' && (Db::row('SELECT statut FROM troop_actions WHERE id = ?', [$aid])['statut'] ?? '') === 'fait', json_encode($r[2] ?? null));
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, lis le marketing']);
$r = $lc(); $d = end($r);
ok('Marketing, lecture : GET /consulant_bo/api/cockpit/marketing/mesure?mois=…, en siège', ($d['methode'] ?? '') === 'GET' && ($d['uri'] ?? '') === '/consulant_bo/api/cockpit/marketing/mesure?mois=2026-11' && str_contains($d['cookie'] ?? '', '.'), json_encode($d));
$n = count($lc());
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, lance le cron marketing']);
ok('Marketing : une route qui lance un travail (cron) est refusée, rien n\'est envoyé', count($lc()) === $n && str_contains($corps, 'fermée'), substr($corps, -400));
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, les ventes de la semaine du magasin 12']);
$r = $lc(); $d = end($r);
ok('Dashboard : GET /consulant_bo/api/cockpit/ventes/semaine?shop=12, en siège', ($d['uri'] ?? '') === '/consulant_bo/api/cockpit/ventes/semaine?shop=12' && ($d['methode'] ?? '') === 'GET', json_encode($d));
$n = count($lc());
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, ouvre le coffre']);
ok('Le coffre-fort est fermé à Troop, rien n\'est envoyé', count($lc()) === $n && str_contains($corps, 'fermée'), substr($corps, -300));
ok('Cockpit : pas d\'outil pour y écrire (hors Formation)', !in_array('cockpit_ecrire', array_column(json_decode((string) file("$S/cockpit/faux.jsonl")[0], true)['body']['tools'], 'name'), true));
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, le calendrier du module marketing']);
$r = $lc(); $d = end($r);
ok('Module Marketing : GET /marketing/api/v1/marketing/campaigns/calendar avec le jeton de service', ($d['uri'] ?? '') === '/marketing/api/v1/marketing/campaigns/calendar' && ($d['service'] ?? '') === str_repeat('j', 40), json_encode($d));
ok('le jeton de service ne revient jamais à Claude', !str_contains((string) file_get_contents("$S/cockpit/faux.jsonl"), str_repeat('j', 40)));
[$c, $corps] = $http('POST', 'parler.php', ['texte' => 'Troop, regarde le site public']);
$r = $lc(); $d = end($r);
ok('Landing : GET /landing/lp_api.php?r=seasons', ($d['uri'] ?? '') === '/landing/lp_api.php?r=seasons' && ($d['methode'] ?? '') === 'GET', json_encode($d));
echo "\n$ok réussis, $ko échoués\n";
