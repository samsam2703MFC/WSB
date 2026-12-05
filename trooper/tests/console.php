<?php
// ============================================================================
//  Trooper — la console de l'exploitant (lot 3 du socle, Task 2, 04/12/2026). L'exploitant (bin/exploitant.php, sur le
//  serveur) entre par un code SMS (but « console », P3 : seul un exploitant actif reçoit un code ; les autres numéros,
//  la même réponse et les mêmes freins) ; sa session (cookie trooper_console, 12 heures) est à part de toute session
//  d'un client. api/console.php : les clients (le tableau, P5 et T2-4 : sans budget puis au-delà du budget en tête, les
//  suspendus en dernier), « Nouveau client » en une transaction (ce que les écrans refusent : 400 et le champ nommé,
//  rien d'écrit), le budget, la suspension (les sous-agents du client s'arrêtent, ceux des autres continuent) et la
//  reprise, la consommation par jour, par genre et par modèle, l'accès support (lecture seule pour CHAQUE requête qui
//  écrit, 2 heures côté serveur, chaque route au journal, ni le back office ni la console), les réglages de la
//  plateforme (secrets jamais renvoyés, sousagents.plafond). La roue de l'appli ne montre plus aucune clé de la
//  plateforme, ni le crédit de la plateforme (credit.php : jour et mois, Tour 1).
//  Sans réseau : SQLite, faux SMSAPI (18988), faux Claude (18989), le site (18987, php -S). Numéros factices.
//      php tests/console.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
// Un arrêt en route (une réponse qui n'a pas la forme attendue) compte comme un échec, et le dit.
set_exception_handler(function (Throwable $e): void {
    global $ok, $ko;
    echo "  ✗ arrêt : " . get_class($e) . ' : ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    echo "\n$ok réussis, " . ($ko + 1) . " échoués\n";
    exit(1);
});

$tmp = tr_test_config('console');   // le client 1 (budget du mois 0 : sans plafond), créé et fixé
[$ps, $pf, $pc] = [18987, 18988, 18989];
putenv("TROOPER_SMSAPI_URL=http://127.0.0.1:$pf");
putenv("FAUX_SMS_JOURNAL=$tmp/sms.jsonl");
putenv("TROOPER_ANTHROPIC_URL=http://127.0.0.1:$pc");
putenv("FAUX_JOURNAL=$tmp/claude.jsonl");
tr_test_serveur(__DIR__ . '/faux_smsapi.php', $pf, $tmp);
tr_test_serveur(__DIR__ . '/faux_claude.php', $pc, $tmp);
tr_test_serveur(dirname(__DIR__) . '/public', $ps, $tmp);
$site = "http://127.0.0.1:$ps";
tr_plateforme_reglage_ecrire('sms.plateforme_cle', 'sms-test-jeton-factice-1234567890', true);
tr_plateforme_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);

/** Une requête au site : [code HTTP, JSON, cookies posés (nom => valeur)]. Une adresse neuve à chaque requête (les
 *  freins par adresse ne sont pas l'objet de ce test). */
$n = 0;
$requete = function (string $methode, string $chemin, ?array $corps, string $cookie = '') use ($site, &$n): array {
    $ip = '198.19.' . intdiv(++$n, 250) . '.' . ($n % 250 + 1);
    $ch = curl_init($site . $chemin);
    $h = ['Accept: application/json', 'X-Forwarded-For: ' . $ip];
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; $h[] = 'X-Trooper: 1'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps)); }
    if ($cookie !== '') $h[] = 'Cookie: ' . $cookie;
    $poses = [];
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60,
        CURLOPT_HEADERFUNCTION => function ($ch, string $l) use (&$poses): int {
            if (preg_match('/^set-cookie:\s*([^=]+)=([^;]*)/i', $l, $m)) { $poses[trim($m[1])] = $m[2]; $poses['_ligne'][trim($m[1])] = trim($l); }
            elseif (preg_match('/^([a-z\-]+):\s*(.*)$/i', trim($l), $m)) $poses['_entetes'][strtolower($m[1])] = $m[2];   // les autres en-têtes (Allow)
            return strlen($l);
        }]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    $j = json_decode($r, true);
    return [$c, is_array($j) ? $j : [], $poses];
};
$post = fn(string $chemin, array $corps, string $cookie = '') => $requete('POST', $chemin, $corps, $cookie);
$get = fn(string $chemin, string $cookie = '') => $requete('GET', $chemin, null, $cookie);

/** Les SMS partis (le journal du faux SMSAPI). Le code part après la réponse : une requête de plus au site d'abord. */
$sms = function () use ($get, $tmp): array {
    $get('/api/connexion.php');
    return is_file("$tmp/sms.jsonl") ? array_map(fn($l) => json_decode($l, true), file("$tmp/sms.jsonl", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) : [];
};
$dernierCode = function (string $tel) use ($sms): string {
    $l = array_values(array_filter($sms(), fn($s) => ($s['to'] ?? '') === $tel));
    return $l && preg_match('/\b(\d{6})\b/', (string) end($l)['message'], $m) ? $m[1] : '';
};

/** bin/exploitant.php, comme sur le serveur : [code de sortie, sortie]. */
$cli = function (string ...$args): array {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/exploitant.php') . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
    exec($cmd, $sortie, $code);
    return [$code, implode("\n", $sortie)];
};

echo "L'exploitant, sur le serveur (bin/exploitant.php)\n";
$telExploitant = '+32470001111';
[$c, $o] = $cli('ajouter', $telExploitant, 'Exploitant Essai');
ok('ajouter : un exploitant actif à ce numéro', $c === 0 && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_exploitants WHERE telephone = ? AND actif = 1', [$telExploitant]) === 1, $o);
ok('… le même numéro deux fois : refusé', $cli('ajouter', $telExploitant, 'Encore')[0] !== 0 && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_exploitants') === 1);
ok('… un numéro sans indicatif : refusé', $cli('ajouter', '470001112', 'Sans Indicatif')[0] !== 0 && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_exploitants') === 1);
[$c, $o] = $cli('liste');
ok('liste : son nom, son numéro, actif', $c === 0 && str_contains($o, 'Exploitant Essai') && str_contains($o, $telExploitant) && str_contains($o, 'actif'), $o);
ok('… sans argument : l\'usage, rien de fait', $cli()[0] !== 0);

echo "La connexion à la console (P3)\n";
ok('sans exploitant : 401', $get('/api/console.php?op=clients')[0] === 401);
/** Demande un code « console » pour $tel, puis le vérifie : [réponse à code, réponse à verifier, SMS partis vers lui]. */
$consoleEntrer = function (string $tel, ?string $code = null) use ($post, $sms, $dernierCode): array {
    $chiffres = tr_tel_normaliser($tel);
    $avant = count(array_filter($sms(), fn($s) => ($s['to'] ?? '') === $chiffres));
    $r1 = $post('/api/console.php', ['op' => 'code', 'telephone' => $tel]);
    $partis = count(array_filter($sms(), fn($s) => ($s['to'] ?? '') === $chiffres)) - $avant;
    $r2 = $post('/api/console.php', ['op' => 'verifier', 'telephone' => $tel, 'code' => $code ?? $dernierCode($chiffres)]);
    return [$r1, $r2, $partis];
};
[$inconnu, $vInconnu, $smsInconnu] = $consoleEntrer('+32470009999', '000000');
[$dirigeant, , $smsDirigeant] = $consoleEntrer(TR_TEST_TEL_CLIENT_1, '000000');   // une personne d'un client : pas un exploitant
[$exp, $vExp, $smsExp] = $consoleEntrer($telExploitant);
ok('un numéro inconnu, un dirigeant de client, l\'exploitant : la même réponse', $inconnu[0] === 200 && $inconnu[1] === $dirigeant[1] && $dirigeant[1] === $exp[1]
    && ($exp[1]['message'] ?? '') === 'Si ce numéro a accès à Trooper, un code vient de partir.', json_encode([$inconnu[1], $exp[1]], JSON_UNESCAPED_UNICODE));
ok('… seul l\'exploitant actif reçoit un code (P3)', $smsInconnu === 0 && $smsDirigeant === 0 && $smsExp === 1, json_encode([$smsInconnu, $smsDirigeant, $smsExp]));
ok('… un faux code : 401, sans cookie de la console', $vInconnu[0] === 401 && !isset($vInconnu[2]['trooper_console']));
$cookieConsole = 'trooper_console=' . ($vExp[2]['trooper_console'] ?? '');
ok('le bon code : la session de la console (cookie trooper_console, httponly, 12 heures)', $vExp[0] === 200 && ($vExp[1]['connecte'] ?? false) === true
    && preg_match('/^\d+\.[a-f0-9]{48}$/', $vExp[2]['trooper_console'] ?? '') === 1 && str_contains(strtolower($vExp[2]['_ligne']['trooper_console'] ?? ''), 'httponly')
    && ($exp12 = (int) tr_val_brut('SELECT expire FROM ai_tro_exploitant_sessions ORDER BY id DESC LIMIT 1')) > time() + 43100 && $exp12 <= time() + 43200,
    json_encode($vExp, JSON_UNESCAPED_UNICODE));
ok('… à part de toute session d\'un client : aucun cookie troop_s posé, ni de session d\'un client ouverte', !isset($vExp[2]['troop_s'])
    && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_sessions') === 0);
ok('… la console dit qui est entré', ($get('/api/console.php', $cookieConsole)[1]['exploitant']['nom'] ?? '') === 'Exploitant Essai');
ok('… et la session d\'un client n\'ouvre pas la console', $get('/api/console.php?op=clients', 'troop_s=' . ($vExp[2]['trooper_console'] ?? ''))[0] === 401);
// A3 : le bon code de la console pose le cookie d'appareil de ce numéro, comme la connexion de l'appli (T1-9) : des
// adresses qui épuisent le plafond de son numéro ne tiennent pas l'exploitant hors de la console.
$appareilExp = (string) ($vExp[2]['troop_a'] ?? '');
ok('le bon code de la console pose aussi le cookie d\'appareil de ce numéro (httponly), sans le numéro en clair',
    preg_match('/^[a-f0-9]{32}\.[a-f0-9]{64}$/', $appareilExp) === 1 && stripos($vExp[2]['_ligne']['troop_a'] ?? '', 'httponly') !== false
    && !str_contains($appareilExp, '470001111') && tr_appareil_valeur('32470001111', substr($appareilExp, 0, 32)) === $appareilExp, json_encode($vExp[2]['_ligne'] ?? []));
$chiffresExp = tr_tel_normaliser($telExploitant);
$smsVers = fn(): int => count(array_filter($sms(), fn($s) => ($s['to'] ?? '') === $chiffresExp));
tr_q_brut('UPDATE ai_tro_sms_freins SET debut = debut - 86401');   // des freins neufs : son entrée ci-dessus ne compte plus
$avantExp = $smsVers();
for ($i = 0; $i < 12; $i++) $post('/api/console.php', ['op' => 'code', 'telephone' => $telExploitant]);   // chacune d'une autre adresse
$apres12 = $smsVers() - $avantExp;
$post('/api/console.php', ['op' => 'code', 'telephone' => $telExploitant], 'troop_a=' . $appareilExp);
$avecCookie = $smsVers() - $avantExp;
$vCookie = $post('/api/console.php', ['op' => 'verifier', 'telephone' => $telExploitant, 'code' => $dernierCode($chiffresExp)], 'troop_a=' . $appareilExp);
ok('… 12 demandes épuisent le plafond de son numéro (10 SMS) : avec ce cookie, son code part encore, et il entre',
    $apres12 === 10 && $avecCookie === 11 && $vCookie[0] === 200 && isset($vCookie[2]['trooper_console']), json_encode([$apres12, $avecCookie, $vCookie[0]]));
tr_q_brut('UPDATE ai_tro_sms_freins SET debut = debut - 86401');   // un jour plus tard : des freins neufs pour la suite

$consoleGet = fn(string $op, string $qs = '') => $get("/api/console.php?op=$op" . ($qs !== '' ? "&$qs" : ''), $cookieConsole);   // [code, JSON, cookies]
$consolePost = fn(array $corps) => $post('/api/console.php', $corps, $cookieConsole);                                    // [code, JSON, cookies]
$console = fn(string $op) => $consoleGet($op)[1][$op] ?? null;   // la liste d'une op de lecture (clients)

echo "Nouveau client (le test du brief)\n";
$id = $consolePost(['op' => 'client_creer', 'nom' => 'Essai SA', 'slug' => 'essai', 'langue_defaut' => 'nl', 'budget_mois_eur' => '50',
    'societes' => [['nom' => 'Essai SA', 'genre' => 'reseau']], 'dirigeant' => ['nom' => 'Jan', 'telephone' => '+32470000055', 'email' => 'jan@essai.be']])[1]['id'] ?? 0;
ok('client_creer : son numéro', is_int($id) && $id > 1, (string) $id);
$ligne = tr_un_brut('SELECT * FROM ai_tro_clients WHERE id = ?', [$id]) ?? [];
ok('… le client actif, sa langue par défaut, son budget du mois', ($ligne['statut'] ?? '') === 'actif' && ($ligne['langue_defaut'] ?? '') === 'nl' && ($ligne['budget_mois_eur'] ?? '') === '50'
    && ($ligne['slug'] ?? '') === 'essai', json_encode($ligne));
ok('… ses sociétés', tr_tous_brut('SELECT nom, genre FROM ai_tro_societes WHERE client_id = ?', [$id]) === [['nom' => 'Essai SA', 'genre' => 'reseau']]);
$dir = tr_un_brut("SELECT nom, telephone, profil, email, actif FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg'", [$id]) ?? [];
ok('… son dirigeant : une personne de profil pdg, son nom (pas « Dirigeant »), son numéro', ($dir['nom'] ?? '') === 'Jan' && ($dir['telephone'] ?? '') === '+32470000055'
    && (int) ($dir['actif'] ?? 0) === 1 && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_personnes WHERE client_id = ?', [$id]) === 1, json_encode($dir));
ok('le dirigeant garde son courriel', tr_val_brut('SELECT email FROM ai_tro_personnes WHERE client_id = ? AND profil = ?', [$id, 'pdg']) === 'jan@essai.be');
ok('… son numéro dans acces.pdg, et le caractère de départ', tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'acces.pdg'", [$id]) === '+32470000055'
    && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_regles WHERE client_id = ?', [$id]) > 5);

/** Se connecter à l'appli par le code SMS (un seul compte à ce numéro) : le client de la session, son cookie, la personne. */
$connecter = function (string $tel) use ($post, $get, $dernierCode): array {
    $post('/api/connexion.php', ['op' => 'code', 'telephone' => $tel]);
    $chiffres = tr_tel_normaliser($tel);
    $v = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => $tel, 'code' => $dernierCode($chiffres)]);
    $cookie = 'troop_s=' . ($v[2]['troop_s'] ?? '');
    $e = $get('/api/connexion.php', $cookie);
    return ['client_id' => (int) ($e[1]['client']['id'] ?? 0), 'cookie' => $cookie, 'moi' => $e[1]['moi'] ?? []];
};
$jan = $connecter('+32470000055');
$cookieJan = $jan['cookie'];
ok('le dirigeant peut se connecter au nouveau client', $jan['client_id'] === $id, json_encode($jan, JSON_UNESCAPED_UNICODE));
// son client est en néerlandais (langue_defaut nl) : « Dirigeant » s'y dit « Directeur » (lot 3, Task 5)
ok('… sous son nom, profil « Dirigeant » à l\'écran, dans la langue de son client (la clé pdg reste)', ($jan['moi']['nom'] ?? '') === 'Jan' && ($jan['moi']['profil'] ?? '') === 'pdg'
    && ($jan['moi']['profil_nom'] ?? '') === 'Directeur' && tr_dans_langue('nl', fn() => tr_t('Dirigeant')) === 'Directeur' && TR_PROFILS['pdg'] === 'Dirigeant',
    json_encode($jan['moi'], JSON_UNESCAPED_UNICODE));
$roue = $get('/api/reglages.php', $cookieJan);
// (le moteur de voix du client, voix.moteur « elevenlabs », et son modèle de voix, voix.elevenlabs_modele, sont des
// préférences du client, pas des clés : le brief cherchait « elevenlabs » partout, on cherche la clé)
ok('la roue ne montre aucune clé de la plateforme', $roue[0] === 200 && !array_intersect(array_keys($roue[1]['reglages'] ?? []), TR_REGLAGES_PLATEFORME)
    && !preg_match('/anthropic|elevenlabs_cle|plateforme|sk-ant/', json_encode($roue[1])), substr(json_encode($roue), 0, 300));
$etat = $get('/api/etat.php', $cookieJan);
ok('… ni l\'état de l\'appli (la clé dite présente, rien de sa valeur ni de sa source)', $etat[0] === 200 && ($etat[1]['cle']['connectee'] ?? false) === true
    && ($etat[1]['cle']['fin'] ?? 'x') === '' && ($etat[1]['cle']['source'] ?? 'x') === '' && !str_contains(json_encode($etat[1]), 'sk-ant') && !str_contains(json_encode($etat[1]), '123456'), json_encode($etat[1]['cle'] ?? null));
$appJs = (string) file_get_contents(dirname(__DIR__) . '/public/app.js');
ok('… ni la roue de app.js (plus de champ pour une clé de la plateforme), et la clé manquante se dit au contact Trooper',
    !preg_match("/'(anthropic\.cle|anthropic\.cle_admin|anthropic\.solde|voix\.elevenlabs_cle)'/", $appJs) && !str_contains($appJs, 'Ouvre les Réglages de Troop')
    && substr_count($appJs, "t('Il me manque la clé Anthropic. Votre contact Trooper peut la poser.')") === 2);   // B5 : les deux par t()
ok('reglages.php refuse une clé de la plateforme (403), et le refus nomme la console', ($r = $post('/api/reglages.php', ['cle' => 'anthropic.cle', 'val' => 'sk-ant-x'], $cookieJan))[0] === 403
    && str_contains((string) ($r[1]['erreur'] ?? ''), 'console'), json_encode($r[1], JSON_UNESCAPED_UNICODE));
// Tour 1 (Important 1) : la roue d'un client ne reçoit que son plafond du jour et son budget du mois. Le solde de la
// plateforme relevé, credit.php ne le renvoie pas, ni ce qui s'en déduit (dépenses, estimation), ni la clé admin.
tr_plateforme_reglage_ecrire('anthropic.solde', '250');
tr_plateforme_reglage_ecrire('anthropic.solde_le', date('Y-m-d H:i:s', time() - 3600));
$cr = $get('/api/credit.php?frais=1', $cookieJan);
$crCles = array_keys(is_array($cr[1]) ? $cr[1] : []);
ok('credit.php, lu par le dirigeant d\'un second client : jour et mois, ni saisi, ni depense, ni estime, ni cle_admin*, ni erreur',
    $cr[0] === 200 && $crCles === ['jour', 'mois'] && !preg_grep('/^(saisi|depense|estime|cle_admin|erreur)/', $crCles)
    && ($cr[1]['mois']['budget'] ?? null) === '50', json_encode($cr[1], JSON_UNESCAPED_UNICODE));
foreach (['anthropic.solde', 'anthropic.solde_le'] as $k) tr_plateforme_reglage_ecrire($k, null);

echo "Ce que les écrans refusent, client_creer le refuse (400, le champ nommé, rien d'écrit)\n";
$clientValide = ['op' => 'client_creer', 'nom' => 'Autre SA', 'slug' => 'autre', 'langue_defaut' => 'pl', 'budget_mois_eur' => '20',
    'societes' => [['nom' => 'Autre SA', 'genre' => 'autre']], 'dirigeant' => ['nom' => 'Ola', 'telephone' => '+48600000077', 'email' => '']];
// array_replace_recursive ne vide pas une liste ([] y laisse l'ancienne) : le haut remplacé, le dirigeant complété.
$avec = fn(array $chg): array => array_replace($clientValide, $chg, isset($chg['dirigeant']) ? ['dirigeant' => $chg['dirigeant'] + $clientValide['dirigeant']] : []);
$nbClients = (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients');
$nbPersonnes = (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_personnes');
$nbSocietes = (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_societes');
$refus = [];
$mauvais = function (array $chg) use ($consolePost, $avec, &$refus): int {
    $r = $consolePost($avec($chg));
    $refus[] = $r[1];
    return $r[0];
};
// (une fonction fléchée copierait $refus vide à sa création : la référence, pour lire le dernier refus)
$champ = function () use (&$refus): string { $d = end($refus); return (string) (is_array($d) ? ($d['champ'] ?? '') : ''); };
ok('sans société : 400', $mauvais(['societes' => []]) === 400 && $champ() === 'societes');
ok('dirigeant sans téléphone : 400', $mauvais(['dirigeant' => ['telephone' => '']]) === 400 && $champ() === 'dirigeant.telephone');
ok('budget 0 : 400', $mauvais(['budget_mois_eur' => '0']) === 400 && $champ() === 'budget_mois_eur');
ok('slug pris : 400, rien d\'écrit', $mauvais(['slug' => 'essai']) === 400 && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients') === $nbClients && $champ() === 'slug');
ok('slug_libre', ($consoleGet('slug_libre', 'slug=essai')[1]['libre'] ?? null) === false && ($consoleGet('slug_libre', 'slug=neuf')[1]['libre'] ?? null) === true);
ok('… un slug illisible n\'est pas libre', ($consoleGet('slug_libre', 'slug=' . urlencode('Pas Bon'))[1]['libre'] ?? null) === false
    && ($consoleGet('slug_libre', 'slug=a')[1]['libre'] ?? null) === false);
ok('courriel invalide : 400', $mauvais(['slug' => 'autre', 'dirigeant' => ['email' => 'pas-un-courriel']]) === 400 && $champ() === 'dirigeant.email');
ok('un slug hors de la règle : 400', $mauvais(['slug' => 'A']) === 400 && $mauvais(['slug' => str_repeat('a', 41)]) === 400 && $mauvais(['slug' => 'été']) === 400);
// A5 (registre 131) : une seule règle, partout (la console, tr_client_creer, bin/plateforme.php) : lettres et chiffres,
// un tiret seulement entre deux, 2 à 40. « -- » et « -a » passaient la console (et « --client=-a » se lit mal en ligne
// de commande) ; tr_client_creer refusait « -a » mais prenait « a--b » et 60 caractères.
ok('… « -- », « -a », « a- », « a--b », « a » : 400 ; « a-b » est libre', $mauvais(['slug' => '--']) === 400 && $mauvais(['slug' => '-a']) === 400
    && $mauvais(['slug' => 'a-']) === 400 && $mauvais(['slug' => 'a--b']) === 400 && $mauvais(['slug' => 'a']) === 400 && $champ() === 'slug'
    && ($consoleGet('slug_libre', 'slug=--')[1]['libre'] ?? null) === false && ($consoleGet('slug_libre', 'slug=a-b')[1]['libre'] ?? null) === true);
$creerRefuse = function (string $slug): bool { try { tr_client_creer('Règle', $slug, '+32470000919'); return false; } catch (InvalidArgumentException $e) { return true; } };
ok('… tr_client_creer (bin/plateforme.php) la même règle : « a--b », « -a », « a », 41 caractères refusés',
    $creerRefuse('a--b') && $creerRefuse('-a') && $creerRefuse('a') && $creerRefuse(str_repeat('a', 41)) && $creerRefuse('a-')
    && tr_slug_valable('a-b') && tr_slug_valable('client-1') && tr_slug_valable(str_repeat('a', 40)) && !tr_slug_valable("a-b\n")
    && (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_personnes WHERE telephone = '+32470000919'") === 0);
ok('… et l\'écran de la console aussi (console.js)', str_contains((string) file_get_contents(dirname(__DIR__) . '/public/console/console.js'),
    'const slugValable = (s) => s.length >= 2 && s.length <= 40 && /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(s);'));
ok('une langue hors des quatre : 400', $mauvais(['langue_defaut' => 'de']) === 400 && $champ() === 'langue_defaut');
ok('un genre de société inconnu, une société sans nom : 400', $mauvais(['societes' => [['nom' => 'X', 'genre' => 'banque']]]) === 400
    && $mauvais(['societes' => [['nom' => '  ', 'genre' => 'erp']]]) === 400 && $champ() === 'societes');
ok('un téléphone sans indicatif : 400, le message le dit', $mauvais(['dirigeant' => ['telephone' => '600000077']]) === 400 && str_contains((string) (end($refus)['erreur'] ?? ''), 'indicatif'));
ok('un dirigeant sans nom, un client sans nom, un budget illisible : 400', $mauvais(['dirigeant' => ['nom' => '']]) === 400 && $mauvais(['nom' => '']) === 400
    && $mauvais(['budget_mois_eur' => 'beaucoup']) === 400 && $mauvais(['budget_mois_eur' => '-5']) === 400);
ok('… et rien de tout cela n\'est écrit', (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients') === $nbClients
    && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_personnes') === $nbPersonnes && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_societes') === $nbSocietes);
$pl = $consolePost($avec([]));
ok('le client valide (Pologne, +48) : créé, sans courriel', $pl[0] === 200 && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients') === $nbClients + 1
    && tr_val_brut("SELECT telephone FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg'", [(int) ($pl[1]['id'] ?? 0)]) === '+48600000077'
    && tr_val_brut("SELECT email FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg'", [(int) ($pl[1]['id'] ?? 0)]) === '', json_encode($pl[1], JSON_UNESCAPED_UNICODE));
ok('… une transaction : une écriture qui échoue au milieu (une société que la base refuse) ne laisse ni le client ni son dirigeant',
    (function (): bool {
        $avant = [(int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients'), (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_personnes'), (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_reglages')];
        try {
            tr_client_inserer(['nom' => 'Milieu', 'slug' => 'milieu', 'langue_defaut' => 'fr', 'budget_mois_eur' => '5', 'societes' => [['nom' => null, 'genre' => 'autre']],
                'dirigeant' => ['nom' => 'Marc', 'telephone' => '+32470000099', 'email' => '']]);
            return false;
        } catch (PDOException $e) {
            return [(int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients'), (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_personnes'), (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_reglages')] === $avant;
        }
    })());

echo "Le tableau des clients (P5)\n";
$zenith = (int) ($consolePost(['op' => 'client_creer', 'nom' => 'Zénith Bureau', 'slug' => 'zenith', 'langue_defaut' => 'fr', 'budget_mois_eur' => '1',
    'societes' => [['nom' => 'Zénith Bureau', 'genre' => 'erp']], 'dirigeant' => ['nom' => 'Zoé', 'telephone' => '+32470000066']])[1]['id'] ?? 0);
tr_conso_ecrire($zenith, 'claude', 'claude-sonnet-5-5', 120000, (int) tr_eur_unites('1.5'));   // au-delà de son budget (1 €)
tr_conso_ecrire($zenith, 'claude', 'claude-haiku-5-5', 30000, (int) tr_eur_unites('0.25'));
tr_conso_ecrire($zenith, 'voix', 'eleven_flash_v2_5', 2000, (int) tr_eur_unites('0.36'));
tr_conso_ecrire($zenith, 'sms', 'smsapi', 2, (int) tr_eur_unites('0.09'));
// T2-4 (Tour 1, console-7) : Bêta Conseil (10 €, rien consommé) et Essai SA (50 €, 1 € consommé : 2 %) actifs, Autre SA
// suspendu. Par nom, Autre et Bêta viendraient avant Essai.
$beta = (int) ($consolePost(['op' => 'client_creer', 'nom' => 'Bêta Conseil', 'slug' => 'beta', 'langue_defaut' => 'fr', 'budget_mois_eur' => '10',
    'societes' => [['nom' => 'Bêta Conseil', 'genre' => 'autre']], 'dirigeant' => ['nom' => 'Bea', 'telephone' => '+32470000044']])[1]['id'] ?? 0);
tr_conso_ecrire($id, 'claude', 'claude-haiku-5-5', 10000, (int) tr_eur_unites('1'));
$autreId = (int) ($pl[1]['id'] ?? 0);
$consolePost(['op' => 'client_suspendre', 'id' => $autreId]);
$clients = $console('clients');
ok('console : un client sans budget vient en tête, « aucun »', $clients[0]['budget_mois_eur'] === '0');
ok('… puis au-delà du budget, puis les actifs (la plus forte part du budget consommée d\'abord), les suspendus en dernier (T2-4)',
    $beta > 0 && array_column($clients, 'slug') === ['client-1', 'zenith', 'essai', 'beta', 'autre'], json_encode(array_column($clients, 'slug')));
$consolePost(['op' => 'client_reprendre', 'id' => $autreId]);
ok('… chaque ligne : id, nom, slug, statut, langue, budget, consommation du mois, personnes, dernière activité',
    array_keys($clients[1]) === ['id', 'nom', 'slug', 'statut', 'langue_defaut', 'budget_mois_eur', 'conso_mois_eur', 'personnes', 'derniere_activite', 'atteint']
    && $clients[1]['conso_mois_eur'] === '2.20' && $clients[1]['atteint'] === true && $clients[1]['personnes'] === 1 && $clients[1]['derniere_activite'] === null,
    json_encode($clients[1], JSON_UNESCAPED_UNICODE));
$cEssai = array_values(array_filter($clients, fn($c) => $c['slug'] === 'essai'))[0] ?? [];
ok('… la dernière activité : la session du dirigeant entré', is_string($cEssai['derniere_activite'] ?? null) && $cEssai['atteint'] === false, json_encode($cEssai));
ok('… « aucun » s\'écrit à l\'écran pour un budget 0', str_contains((string) file_get_contents(dirname(__DIR__) . '/public/console/console.js'), "'aucun'"));
$ecransConsole = [];
foreach (glob(dirname(__DIR__) . '/public/console/*') ?: [] as $f) $ecransConsole[basename($f)] = (string) file_get_contents($f);
ok('aucun tiret cadratin (U+2014) dans les écrans de la console (public/console/*)', count($ecransConsole) >= 3
    && !array_filter($ecransConsole, fn($t) => str_contains($t, "\u{2014}")));
ok('l\'en-tête de la console ne nomme pas l\'exploitant : « Se déconnecter » seul (console-1 à 9)', !str_contains($ecransConsole['console.js'] ?? 'x', 'class="moi"')
    && str_contains($ecransConsole['console.js'] ?? '', 'Se déconnecter'));
$fiche = $consoleGet('client', "id=$zenith");
ok('la page d\'un client : sa ligne, ses sociétés, son dirigeant, son budget du mois', $fiche[0] === 200 && ($fiche[1]['client']['slug'] ?? '') === 'zenith'
    && ($fiche[1]['societes'] ?? null) === [['nom' => 'Zénith Bureau', 'genre' => 'erp']] && ($fiche[1]['dirigeant']['telephone'] ?? '') === '+32470000066'
    && ($fiche[1]['budget']['atteint'] ?? false) === true, json_encode($fiche[1], JSON_UNESCAPED_UNICODE));
$conso = $consoleGet('client_conso', "id=$zenith");
$mois = (new DateTimeImmutable('now', new DateTimeZone(tr_client_fuseau($zenith))))->format('Y-m');
ok('client_conso : par genre (unités, coût)', $conso[0] === 200 && ($conso[1]['mois'] ?? '') === $mois && ($conso[1]['genres']['claude'] ?? null) === ['unites' => 150000, 'eur' => '1.75']
    && ($conso[1]['genres']['voix'] ?? null) === ['unites' => 2000, 'eur' => '0.36'] && ($conso[1]['genres']['sms'] ?? null) === ['unites' => 2, 'eur' => '0.09']
    && ($conso[1]['genres']['ecoute'] ?? null) === ['unites' => 0, 'eur' => '0.00'], json_encode($conso[1], JSON_UNESCAPED_UNICODE));
ok('… par modèle pour Claude (appels, jetons, coût), le plus cher en tête', ($conso[1]['modeles'] ?? null) === [
        ['modele' => 'claude-sonnet-5-5', 'appels' => 1, 'unites' => 120000, 'eur' => '1.50'], ['modele' => 'claude-haiku-5-5', 'appels' => 1, 'unites' => 30000, 'eur' => '0.25']],
    json_encode($conso[1]['modeles'] ?? null));
$aujourdhui = (new DateTimeImmutable('now', new DateTimeZone(tr_client_fuseau($zenith))))->format('Y-m-d');
ok('… et par jour', ($conso[1]['jours'] ?? null) === [['jour' => $aujourdhui, 'claude' => '1.75', 'voix' => '0.36', 'ecoute' => '0.00', 'sms' => '0.09', 'total' => '2.20']],
    json_encode($conso[1]['jours'] ?? null));
ok('… un autre mois : vide ; un mois illisible : 400 ; un client inconnu : 404', ($consoleGet('client_conso', "id=$zenith&mois=2020-01")[1]['jours'] ?? null) === []
    && $consoleGet('client_conso', "id=$zenith&mois=2020-13")[0] === 400 && $consoleGet('client_conso', 'id=999')[0] === 404 && $consoleGet('client', 'id=999')[0] === 404);
ok('client_budget : le budget changé (la virgule admise) ; 0 ou illisible : 400', $consolePost(['op' => 'client_budget', 'id' => $zenith, 'budget_mois_eur' => '2,5'])[0] === 200
    && tr_val_brut('SELECT budget_mois_eur FROM ai_tro_clients WHERE id = ?', [$zenith]) === '2.5'
    && $consolePost(['op' => 'client_budget', 'id' => $zenith, 'budget_mois_eur' => '0'])[0] === 400 && $consolePost(['op' => 'client_budget', 'id' => 999, 'budget_mois_eur' => '5'])[0] === 404);

echo "Suspendre, reprendre\n";
$consolePost(['op' => 'client_suspendre', 'id' => $id]);
ok('client suspendu : sa session refusée', $get('/api/etat.php', $cookieJan)[0] === 403);
ok('… et le tableau le dit', (array_values(array_filter($console('clients'), fn($c) => $c['id'] === $id))[0]['statut'] ?? '') === 'suspendu');
ok('… son dirigeant ne reçoit plus de code (le même message)', (function () use ($consoleEntrer, $post, $sms): bool {
    $avant = count($sms());
    $r = $post('/api/connexion.php', ['op' => 'code', 'telephone' => '+32470000055']);
    return $r[0] === 200 && count($sms()) === $avant;
})());
// A6 (registre 125) : theme.php (la seule page dont la garde lit la session après coup) refusait par 503 « base de
// données indisponible » : TrClientRefuse hérite de RuntimeException, prise pour une panne de la base.
$themeSuspendu = $post('/api/theme.php', ['op' => 'enregistrer', 'theme' => []], $cookieJan);
ok('… un POST de son dirigeant (theme.php) : 403 « client absent ou suspendu », pas 503', $themeSuspendu[0] === 403
    && ($themeSuspendu[1]['erreur'] ?? '') === 'client absent ou suspendu', json_encode([$themeSuspendu[0], $themeSuspendu[1]], JSON_UNESCAPED_UNICODE));
$consolePost(['op' => 'client_reprendre', 'id' => $id]);
ok('client_reprendre : sa session revient', $get('/api/etat.php', $cookieJan)[0] === 200);
ok('suspendre, reprendre un client inconnu : 404', $consolePost(['op' => 'client_suspendre', 'id' => 999])[0] === 404 && $consolePost(['op' => 'client_reprendre', 'id' => 999])[0] === 404);

echo "Une page qui écrit refuse ce qui n'est pas POST (405, Allow: POST ; revue finale du lot 3, A1)\n";
$im = imagecreatetruecolor(48, 48); imagefill($im, 0, 0, imagecolorallocate($im, 120, 90, 60)); ob_start(); imagepng($im);
$photoPng = 'data:image/png;base64,' . base64_encode((string) ob_get_clean());
$parlerEnGet = '/api/parler.php?texte=bonjour&photo=' . rawurlencode($photoPng);
$questionsDe = fn(int $c): int => (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_questions WHERE client_id = ?', [$c]);
$appelsClaude = fn(): int => is_file("$tmp/claude.jsonl") ? count(file("$tmp/claude.jsonl")) : 0;
[$qAvant, $cAvant] = [$questionsDe($id), $appelsClaude()];
$parlerGet = $get($parlerEnGet, $cookieJan);
ok('GET parler.php (le cookie de session seul, sans X-Trooper) : 405, Allow: POST ; ni question, ni appel à Claude, ni photo rangée',
    $parlerGet[0] === 405 && ($parlerGet[2]['_entetes']['allow'] ?? '') === 'POST' && $questionsDe($id) === $qAvant && $appelsClaude() === $cAvant
    && !glob("$tmp/donnees/clients/$id/photos/*"), json_encode([$parlerGet[0], $parlerGet[2]['_entetes']['allow'] ?? null, $questionsDe($id) - $qAvant, $appelsClaude() - $cAvant]));
ok('… ecoute.php de même (405, Allow: POST) ; sans X-Trooper, un POST reste refusé (403)', ($e = $get('/api/ecoute.php', $cookieJan))[0] === 405
    && ($e[2]['_entetes']['allow'] ?? '') === 'POST' && $requete('POST', '/api/ecoute.php', null, $cookieJan)[0] === 403, (string) $e[0]);
// registre 130 : la méthode se lit sans casse. « post » est un POST, qui demande X-Trooper (theme.php la lisait en POST,
// tr_entree non : il rendait $_GET, sans X-Trooper). Le serveur de test (php -S) ferme la connexion sur une méthode en
// minuscules : tr_methode se vérifie ici, et aucune page ne relit REQUEST_METHOD sans elle.
$methodeAvant = $_SERVER['REQUEST_METHOD'] ?? null;
$_SERVER['REQUEST_METHOD'] = 'post';
$methodeLue = tr_methode();
unset($_SERVER['REQUEST_METHOD']);
$methodeSans = tr_methode();
if ($methodeAvant !== null) $_SERVER['REQUEST_METHOD'] = $methodeAvant;
$lisentLaMethode = array_filter(array_merge(glob(dirname(__DIR__) . '/public/api/*.php') ?: [], glob(dirname(__DIR__) . '/src/*.php') ?: []),
    fn($f) => str_contains((string) file_get_contents($f), "\$_SERVER['REQUEST_METHOD']"));
ok('« post » en minuscules est un POST (tr_methode) ; sans méthode, GET ; seule tr_methode lit REQUEST_METHOD (src/base.php)',
    $methodeLue === 'POST' && $methodeSans === 'GET' && array_map('basename', array_values($lisentLaMethode)) === ['base.php'],
    json_encode([$methodeLue, $methodeSans, array_map('basename', array_values($lisentLaMethode))]));

echo "L'accès support\n";
$support = $consolePost(['op' => 'support_ouvrir', 'id' => 1]);
$cookieSupport = 'troop_s=' . ($support[2]['troop_s'] ?? '');
$sid = (int) explode('.', (string) ($support[2]['troop_s'] ?? '0.'))[0];
ok('support_ouvrir : une session troop_s du client 1, marquée support = l\'exploitant', $support[0] === 200
    && (int) tr_val_brut('SELECT support FROM ai_tro_sessions WHERE id = ?', [$sid]) === (int) tr_val_brut('SELECT id FROM ai_tro_exploitants WHERE telephone = ?', [$telExploitant])
    && (int) tr_val_brut('SELECT client_id FROM ai_tro_sessions WHERE id = ?', [$sid]) === 1, json_encode($support, JSON_UNESCAPED_UNICODE));
$expire = (int) tr_val_brut('SELECT expire FROM ai_tro_sessions WHERE id = ?', [$sid]);
ok('… pour 2 heures (l\'échéance en base)', $expire > time() + 7100 && $expire <= time() + 7200, (string) ($expire - time()));
ok('support : lecture admise', $get('/api/questions.php', $cookieSupport)[0] === 200);
ok('… l\'appli le sait (le bandeau « Accès support, lecture seule »)', ($get('/api/connexion.php', $cookieSupport)[1]['moi']['support'] ?? false) === true
    && ($get('/api/connexion.php', $cookieJan)[1]['moi']['support'] ?? true) === false && str_contains($appJs, 'Accès support, lecture seule'));
$ecriture = $post('/api/memoire.php', ['op' => 'noter', 'titre' => 'x'], $cookieSupport);
ok('support : écriture refusée', $ecriture[0] === 403);
ok('… « accès support en lecture seule »', ($ecriture[1]['erreur'] ?? '') === 'accès support en lecture seule', json_encode($ecriture[1], JSON_UNESCAPED_UNICODE));
ok('… chaque POST, toutes les pages (le back office, la roue, parler, une page sans tr_entree)',
    $post('/api/admin.php', ['op' => 'personne', 'nom' => 'X', 'telephone' => '+32470000077', 'profil' => 'franchise'], $cookieSupport)[0] === 403
    && $post('/api/reglages.php', ['cle' => 'web', 'val' => '0'], $cookieSupport)[0] === 403
    && $post('/api/parler.php', ['texte' => 'bonjour'], $cookieSupport)[0] === 403
    && $requete('PUT', '/api/memoire.php', ['op' => 'noter'], $cookieSupport)[0] === 403
    && (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_personnes WHERE client_id = 1 AND telephone = '+32470000077'") === 0
    && tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = 1 AND cle = 'web'") === null);
ok('… le back office se lit', $get('/api/admin.php', $cookieSupport)[0] === 200);
ok('… la console reste fermée à la session support', $get('/api/console.php?op=clients', $cookieSupport)[0] === 401
    && $post('/api/console.php', ['op' => 'client_suspendre', 'id' => 1], $cookieSupport)[0] === 401);
ok('support journalisé', (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_journal_support WHERE client_id = 1') >= 2);
$journal = tr_tous_brut('SELECT exploitant_id, action, detail FROM ai_tro_journal_support WHERE client_id = 1 ORDER BY id');
ok('… l\'ouverture, puis chaque route (les refus compris), à l\'exploitant', ($journal[0]['action'] ?? '') === 'ouverture'
    && in_array('GET /api/questions.php', array_column($journal, 'detail'), true) && in_array('POST /api/memoire.php', array_column($journal, 'detail'), true)
    && count(array_unique(array_column($journal, 'exploitant_id'))) === 1, json_encode($journal, JSON_UNESCAPED_UNICODE));
ok('… sans toucher la dernière connexion du dirigeant', tr_val_brut("SELECT derniere_connexion FROM ai_tro_personnes WHERE client_id = 1 AND profil = 'pdg'") === null);

// T2-1 : en support, aucune donnée du client n'est écrite, même par un GET (ni cache gardé, ni mesure, ni ordonnanceur).
/** L'empreinte des données d'un client : chaque ligne de ses tables, sa consommation, et les réglages de la plateforme ;
 *  hors le `vu` des sessions (la tenue de la session) et le journal du support. */
$empreinte = function (int $client): array {
    $e = [];
    $lignes = function (array $rs, ?string $sans = null): array {
        $l = array_map(function ($r) use ($sans) { if ($sans !== null) unset($r[$sans]); return json_encode($r, JSON_UNESCAPED_UNICODE); }, $rs);
        sort($l);
        return $l;
    };
    foreach (TR_TABLES_CLIENT as $t) $e[$t] = $lignes(tr_tous_brut("SELECT * FROM $t WHERE client_id = ?", [$client]), $t === 'ai_tro_sessions' ? 'vu' : null);
    $e['ai_tro_conso'] = $lignes(tr_tous_brut('SELECT * FROM ai_tro_conso WHERE client_id = ?', [$client]));
    $e['plateforme'] = $lignes(tr_tous_brut('SELECT * FROM ai_tro_reglages WHERE client_id = 0'));
    return $e;
};
$ecart = function (array $avant, array $apres): string {
    $d = [];
    foreach ($apres as $t => $l) if ($l !== $avant[$t]) $d[] = "$t : +" . implode(' +', array_diff($l, $avant[$t])) . ' -' . implode(' -', array_diff($avant[$t], $l));
    return implode("\n      ", $d);
};
// Ce qu'une lecture garderait : les caches effacés, la découverte des modèles échue, un sous-agent en attente que
// l'ordonnanceur lancerait (questions.php), des caractères à poser.
tr_q("DELETE FROM ai_tro_reglages WHERE client_id = ? AND cle IN ('credit.cache', 'modele.decouvert_le', 'modele.decouvert', 'objectif.jour', 'cockpit.routes')", [1]);
$autoAvant = tr_val("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'modele.auto'", [1]);
tr_reglage_ecrire('modele.auto', '1');
$attente = tr_mission_parent('mission', 'En attente', 'bonjour', null);
tr_mission_enfant($attente, 'sousagent', 'Attend', 'bonjour', []);
$avantSweep = $empreinte(1);
/** Les fichiers d'un client (ses données hors base : photos, affiches, journaux), chacun avec sa taille. */
$fichiersClient = function (int $c) use ($tmp): array {
    $d = "$tmp/donnees/clients/$c";
    $l = [];
    if (is_dir($d)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS)) as $f) $l[] = substr((string) $f, strlen($d) + 1) . ' ' . $f->getSize();
    sort($l);
    return $l;
};
$fichiersAvant = $fichiersClient(1);
$pages = ['/api/etat.php', '/api/accueil.php', '/api/questions.php', '/api/memoire.php', '/api/depots.php', '/api/dossier.php',
    '/api/caractere.php', '/api/credit.php', '/api/credit.php?frais=1', '/api/reglages.php', '/api/reglages.php?op=modeles', '/api/admin.php',
    '/api/analyse.php', '/api/voix.php?op=etat', '/api/voix.php?op=voix', '/api/connexion.php'];
$codes = [];
foreach ($pages as $p) $codes[$p] = $get($p, $cookieSupport)[0];
// voix.php?op=voix demande les voix à ElevenLabs, sans clé ici : son refus (401) passe tel quel, ni 403 ni panne.
$journalSite = implode('', array_map('file_get_contents', glob("$tmp/*-$ps.log") ?: []));
ok('support : les pages principales se lisent (aucune n\'écrit en douce, aucune ne tombe)',
    !array_filter($codes, fn($c, $p) => $p === '/api/voix.php?op=voix' ? ($c === 403 || $c >= 500) : $c !== 200, ARRAY_FILTER_USE_BOTH)
    && !str_contains($journalSite, 'accès support : lecture seule'), json_encode($codes));
// A1 : un GET de parler.php avec une photo (il rangeait la photo dans photos/ du client : le filet SQL n'arrête que la base)
$parlerSupport = $get($parlerEnGet, $cookieSupport);
ok('support : GET parler.php avec une photo : 405, aucun fichier du client écrit', $parlerSupport[0] === 405 && $fichiersClient(1) === $fichiersAvant,
    $parlerSupport[0] . ' +' . implode(' +', array_diff($fichiersClient(1), $fichiersAvant)));
$apresSweep = $empreinte(1);
ok('… et ne changent rien : ni ligne du client, ni réglage, ni consommation (hors le vu de la session, le journal)',
    $apresSweep === $avantSweep, $ecart($avantSweep, $apresSweep));
ok('… le sous-agent en attente n\'est pas lancé', (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_missions WHERE client_id = 1 AND statut <> 'en_attente' AND parent_id IS NOT NULL") === 0);
tr_q_brut("UPDATE ai_tro_missions SET statut = 'arrete' WHERE client_id = 1");
tr_reglage_ecrire('modele.auto', $autoAvant === null ? null : (string) $autoAvant);
/** Le temps passe pour la session support (son échéance reculée de $s secondes) : son cookie. */
$supportApres = function (int $s) use ($sid, $cookieSupport): string {
    tr_q_brut('UPDATE ai_tro_sessions SET expire = expire - ? WHERE id = ?', [$s, $sid]);
    return $cookieSupport;
};
ok('support expiré après 2 h', $get('/api/questions.php', $supportApres(7201))[0] === 401);
$support2 = $consolePost(['op' => 'support_ouvrir', 'id' => 1]);
$cookieSupport2 = 'troop_s=' . ($support2[2]['troop_s'] ?? '');
$sortie = $post('/api/connexion.php', ['op' => 'deconnexion'], $cookieSupport2);
ok('support : seule la déconnexion s\'écrit, et elle ferme la session', $sortie[0] === 200 && $get('/api/questions.php', $cookieSupport2)[0] === 401);
ok('support_ouvrir : un client inconnu 404, un client suspendu refusé', $consolePost(['op' => 'support_ouvrir', 'id' => 999])[0] === 404
    && (function () use ($consolePost, $id): bool {
        $consolePost(['op' => 'client_suspendre', 'id' => $id]);
        $r = $consolePost(['op' => 'support_ouvrir', 'id' => $id]);
        $consolePost(['op' => 'client_reprendre', 'id' => $id]);
        return $r[0] === 409 && !isset($r[2]['troop_s']);
    })());

echo "Suspendre arrête les sous-agents du client, pas ceux des autres\n";
$id2 = $consolePost(array_replace_recursive($clientValide, ['slug' => 'essai2', 'dirigeant' => ['telephone' => '+48600000088']]))[1]['id'] ?? 0;
/** Une mission d'un sous-agent qui tourne longtemps chez le client $c, son worker en tâche de fond (bin/worker.php) :
 *  le numéro de la mission du sous-agent, une fois qu'il tourne (en_cours, son processus noté). */
$lancerMission = function (int $c): int {
    $avant = tr_client();
    tr_client_fixer($c); tr_moi_poser(null);
    try {
        $p = tr_mission_creer('Mission longue', 'Tout regarder', [['titre' => 'Long', 'consigne' => 'tourne longtemps']]);
        $enfant = (int) tr_val('SELECT id FROM ai_tro_missions WHERE client_id = ? AND parent_id = ?', [$c, $p]);
    } finally { tr_client_fixer($avant); }
    for ($i = 0; $i < 150; $i++) {
        $m = tr_un_brut('SELECT statut, pid FROM ai_tro_missions WHERE id = ?', [$enfant]);
        if (($m['statut'] ?? '') === 'en_cours' && (int) $m['pid'] > 0) break;
        usleep(100000);
    }
    return $enfant;
};
$statutMission = fn(int $m): string => (string) tr_val_brut('SELECT statut FROM ai_tro_missions WHERE id = ?', [$m]);
/** Le processus du sous-agent a-t-il fini (dans $s secondes au plus) ? Un processus orphelin peut rester zombie si
 *  personne ne le relève : fini aussi. */
$vivant = function (int $pid): bool {
    $st = @file_get_contents("/proc/$pid/stat");
    return is_string($st) && !preg_match('/^\d+ \(.*\) Z/s', $st);
};
$workerFini = function (int $m, int $s) use ($vivant): bool {
    $pid = (int) tr_val_brut('SELECT pid FROM ai_tro_missions WHERE id = ?', [$m]);
    for ($i = 0; $i < $s * 10 && $pid > 0 && $vivant($pid); $i++) usleep(100000);
    return $pid > 0 && !$vivant($pid);
};
$missionClient1 = $lancerMission(1);
$mission = $lancerMission($id2);
ok('les deux sous-agents tournent', $statutMission($missionClient1) === 'en_cours' && $statutMission($mission) === 'en_cours',
    $statutMission($missionClient1) . ' / ' . $statutMission($mission) . ' ' . @file_get_contents("$tmp/donnees/clients/$id2/journaux/worker.log"));
$susp = $consolePost(['op' => 'client_suspendre', 'id' => $id2]);
ok('suspendu : ses sous-agents s\'arrêtent', $statutMission($mission) === 'arrete' && $workerFini($mission, 10));
ok('… client_suspendre le compte (la mission et son sous-agent)', ($susp[1]['missions_arretees'] ?? null) === 2, json_encode($susp[1]));
// A9 : le pourquoi gardé par la mission se lit dans Questions : dans la langue du client (pl), plus « client suspendu »
$pourquoi = (string) tr_val_brut('SELECT erreur FROM ai_tro_missions WHERE id = ?', [$mission]);
ok('… et le dit dans la langue du client (pl), par tr_t', $pourquoi === tr_dans_langue('pl', fn() => tr_t(TR_CLIENT_SUSPENDU)) && $pourquoi !== TR_CLIENT_SUSPENDU, $pourquoi);
ok('le sous-agent d\'un autre client continue', $statutMission($missionClient1) === 'en_cours'
    && $vivant((int) tr_val_brut('SELECT pid FROM ai_tro_missions WHERE id = ?', [$missionClient1])));
$consolePost(['op' => 'client_reprendre', 'id' => $id2]);
ok('client_reprendre ne relance pas ses sous-agents', $statutMission($mission) === 'arrete'
    && (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_missions WHERE client_id = ? AND statut <> 'arrete'", [$id2]) === 0);
ok('tr_missions_arreter_client : rien à arrêter chez un client sans mission', tr_missions_arreter_client($zenith) === 0);
tr_q_brut("UPDATE ai_tro_missions SET statut = 'arrete' WHERE client_id = 1");   // le sous-agent du client 1 s'arrête aussi

echo "Les réglages de la plateforme\n";
$pr = $consoleGet('plateforme_reglages');
$cles = array_column($pr[1]['reglages'] ?? [], null, 'cle');
ok('plateforme_reglages : chaque clé de TR_REGLAGES_PLATEFORME écrite par l\'exploitant, et sousagents.plafond', $pr[0] === 200
    && array_keys($cles) === array_values(array_diff([...TR_REGLAGES_PLATEFORME], ['anthropic.solde_le', 'modele.liste'])), json_encode(array_keys($cles)));
ok('… les secrets masqués (••••3456), jamais renvoyés', ($cles['anthropic.cle']['val'] ?? '') === '••••3456' && ($cles['anthropic.cle']['secret'] ?? false) === true
    && ($cles['sms.plateforme_cle']['val'] ?? '') === '••••7890' && !str_contains(json_encode($pr[1]), 'factice') && ($cles['voix.elevenlabs_cle']['val'] ?? 'x') === '');
ok('… le plafond des sous-agents : 3 par défaut', ($cles['sousagents.plafond']['val'] ?? '') === '3');
$w = $consolePost(['op' => 'plateforme_reglage_ecrire', 'cle' => 'voix.elevenlabs_cle', 'val' => 'el-cle-de-la-console-9012']);
ok('plateforme_reglage_ecrire : un secret rangé chiffré, la réponse sans lui', $w[0] === 200 && !str_contains(json_encode($w[1]), 'el-cle-de-la-console')
    && str_starts_with((string) tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = 0 AND cle = 'voix.elevenlabs_cle'"), 'tr1:')
    && tr_plateforme_reglage('voix.elevenlabs_cle') === 'el-cle-de-la-console-9012', json_encode($w[1], JSON_UNESCAPED_UNICODE));
ok('… un prix (la virgule admise), le solde daté, l\'expéditeur', $consolePost(['op' => 'plateforme_reglage_ecrire', 'cle' => 'prix.sms', 'val' => '0,045'])[0] === 200
    && tr_plateforme_reglage('prix.sms') === '0.045' && $consolePost(['op' => 'plateforme_reglage_ecrire', 'cle' => 'anthropic.solde', 'val' => '250'])[0] === 200
    && (string) tr_plateforme_reglage('anthropic.solde_le') !== '' && $consolePost(['op' => 'plateforme_reglage_ecrire', 'cle' => 'sms.plateforme_expediteur', 'val' => 'Trooper'])[0] === 200);
ok('… refusés (400) : une clé écrite par Trooper, une clé inconnue, un prix illisible, une clé admin mal formée, une valeur vide',
    $consolePost(['op' => 'plateforme_reglage_ecrire', 'cle' => 'modele.liste', 'val' => '[]'])[0] === 400
    && $consolePost(['op' => 'plateforme_reglage_ecrire', 'cle' => 'budget.jour', 'val' => '3'])[0] === 400
    && $consolePost(['op' => 'plateforme_reglage_ecrire', 'cle' => 'prix.sms', 'val' => 'cher'])[0] === 400
    && $consolePost(['op' => 'plateforme_reglage_ecrire', 'cle' => 'anthropic.cle_admin', 'val' => 'sk-ant-pas-admin'])[0] === 400
    && $consolePost(['op' => 'plateforme_reglage_ecrire', 'cle' => 'anthropic.cle', 'val' => ''])[0] === 400
    && tr_plateforme_reglage('prix.sms') === '0.045' && tr_plateforme_reglage('anthropic.cle') === 'sk-ant-test-cle-factice-123456');
/** Le plafond posé par la console, puis $f : true si la console l'a accepté. */
$avecPlafond = function (int $p, callable $f) use ($consolePost): bool {
    $r = $consolePost(['op' => 'plateforme_reglage_ecrire', 'cle' => 'sousagents.plafond', 'val' => (string) $p]);
    $f();
    return $r[0] === 200;
};
ok('sousagents.max borné par le plafond', $avecPlafond(2, fn() => tr_reglage_ecrire('sousagents.max', '9')) && tr_sousagents_max() === 2);
ok('… sous le plafond, le réglage du client', $avecPlafond(12, fn() => null) && tr_sousagents_max() === 9);
ok('… le plafond de 1 à 12 seulement (400)', $consolePost(['op' => 'plateforme_reglage_ecrire', 'cle' => 'sousagents.plafond', 'val' => '13'])[0] === 400
    && $consolePost(['op' => 'plateforme_reglage_ecrire', 'cle' => 'sousagents.plafond', 'val' => '0'])[0] === 400 && tr_plateforme_reglage('sousagents.plafond') === '12');
ok('… un client ne le pose pas', (function (): bool { try { tr_reglage_ecrire('sousagents.plafond', '12'); return false; } catch (InvalidArgumentException $e) { return true; } })());
// sousagents.max ne se lit plus que dans tr_sousagents_max (src/missions.php), qui le borne
$srcMissions = (string) file_get_contents(dirname(__DIR__) . '/src/missions.php');
$srcOutils = (string) file_get_contents(dirname(__DIR__) . '/src/outils.php');
ok('… l\'ordonnanceur et l\'outil de mission lisent tr_sousagents_max', substr_count($srcMissions, "tr_reglage('sousagents.max')") === 1
    && preg_match("/function tr_sousagents_max\\(\\): int \\{[^}]*tr_reglage\\('sousagents\\.max'\\)/", $srcMissions) === 1
    && str_contains($srcMissions, '$max = tr_sousagents_max();') && !str_contains($srcOutils, "tr_reglage('sousagents.max')") && str_contains($srcOutils, 'tr_sousagents_max()'));

echo "La sortie, l'exploitant retiré\n";
$sortieConsole = $consolePost(['op' => 'sortir']);
ok('sortir : la session close, le cookie effacé', $sortieConsole[0] === 200 && in_array($sortieConsole[2]['trooper_console'] ?? 'x', ['', 'deleted'], true) && $consoleGet('clients')[0] === 401);
[, $vExp2] = $consoleEntrer($telExploitant);
$cookieConsole2 = 'trooper_console=' . ($vExp2[2]['trooper_console'] ?? '');
ok('… il revient par un nouveau code', $get('/api/console.php?op=clients', $cookieConsole2)[0] === 200);
$support3 = $post('/api/console.php', ['op' => 'support_ouvrir', 'id' => 1], $cookieConsole2);
$cookieSupport3 = 'troop_s=' . ($support3[2]['troop_s'] ?? '');
ok('… son accès support se lit', $support3[0] === 200 && $get('/api/questions.php', $cookieSupport3)[0] === 200);
[$c, $o] = $cli('retirer', $telExploitant);
ok('retirer : sa session tombe tout de suite, plus de code', $c === 0 && $get('/api/console.php?op=clients', $cookieConsole2)[0] === 401
    && $consoleEntrer($telExploitant, '000000')[2] === 0, $o);
ok('… son accès support aussi', $get('/api/questions.php', $cookieSupport3)[0] === 401);
ok('… un numéro qui n\'est pas exploitant : refusé', $cli('retirer', '+32470009998')[0] !== 0);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
