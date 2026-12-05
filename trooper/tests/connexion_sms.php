<?php
// ============================================================================
//  Trooper — la connexion par code SMS (lot 3 du socle, Task 1, 04/12/2026) : le téléphone, un code à 6 chiffres
//  (300 s, 5 essais, jamais en clair en base, le dernier seul vaut), le choix du compte quand le numéro est chez
//  plusieurs clients, la session personne + client (expire : un instant UTC, L2-R32). Freins (T1-7) : 3 envois par
//  numéro et par adresse en 15 minutes, 20 par adresse en une heure, 10 SMS par numéro en une heure, 20 essais faux de
//  verifier par adresse en une heure, une IPv6 par son /64 ; la même réponse, numéro connu ou non, et verifier en une
//  durée fixe ; le cookie d'appareil (T1-9) épargne à son numéro le plafond de 10 SMS. Les essais, le code juste et le
//  choix tiennent en parallèle (30 processus). Un numéro sans indicatif ni
//  0 en tête est refusé (T1-8). L2-R28 : trois clients A, B, C, un client ne peut ni bloquer ni sonder la connexion
//  d'un autre. Sans réseau : SQLite, faux SMSAPI (faux_smsapi.php, journal FAUX_SMS_JOURNAL), vraies pages (php -S).
//  Ports 18982 (le site), 18983 (le faux SMSAPI), 18984 (une plateforme d'un seul client).
//      php trooper/tests/connexion_sms.php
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

$tmp = tr_test_config('connexion-sms');
[$ps, $pf, $pu] = [18982, 18983, 18984];
putenv("TROOPER_SMSAPI_URL=http://127.0.0.1:$pf");
putenv("FAUX_SMS_JOURNAL=$tmp/sms.jsonl");
tr_test_serveur(__DIR__ . '/faux_smsapi.php', $pf, $tmp);
tr_test_serveur(dirname(__DIR__) . '/public', $ps, $tmp);
$site = "http://127.0.0.1:$ps";
// Le jeton SMSAPI de la plateforme (les codes de connexion partent à son nom, pas à celui d'un client).
try { tr_plateforme_reglage_ecrire('sms.plateforme_cle', 'sms-test-jeton-factice-1234567890', true); }
catch (Throwable $e) { ok('le jeton SMSAPI de la plateforme se range (sms.plateforme_cle)', false, $e->getMessage()); }

// Les clients : le client 1 (tr_test_config), A, B, C. Le numéro 32470000001 est une personne du client 1 (consultant)
// et de A (franchisé) ; 32470000002, une personne du client 1 seulement. Numéros factices.
$personne = function (int $client, string $nom, string $tel, string $profil): void {
    tr_client_fixer($client);
    tr_personne_ecrire(['nom' => $nom, 'telephone' => $tel, 'profil' => $profil, 'actif' => 1]);
    tr_client_fixer(1);
};
$nomA = 'Boulangerie Alpha';
$idA = tr_client_creer($nomA, 'alpha', '+32470000011');
$idB = tr_client_creer('Brasserie Bravo', 'bravo', '+32470000022');
$idC = tr_client_creer('Cave Charlie', 'charlie', '+32470000033');
$personne(1, 'Ola Nowak', '+32470000001', 'consultant');
$personne($idA, 'Ola Nowak', '+32470000001', 'franchise');
$personne(1, 'Piotr Lis', '+32470000002', 'franchise');
$personneC = '+32470000033';

/** Une requête à la page : [code HTTP, JSON, cookies posés (nom => valeur)]. $cookie : « troop_s=… » ; $ip : l'adresse
 *  du visiteur telle que le relais la donne (X-Forwarded-For) ; sans elle, une adresse neuve à chaque requête (le
 *  frein par adresse n'est éprouvé que là où on le veut). */
$n = 0;
$requete = function (string $methode, string $chemin, ?array $corps, string $cookie = '', string $ip = '') use (&$site, &$n): array {
    $ip = $ip !== '' ? $ip : '198.18.' . intdiv(++$n, 250) . '.' . ($n % 250 + 1);
    $ch = curl_init($site . $chemin);
    $h = ['Accept: application/json', 'X-Forwarded-For: ' . $ip];
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; $h[] = 'X-Trooper: 1'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps)); }
    if ($cookie !== '') $h[] = 'Cookie: ' . $cookie;
    $poses = [];
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60,
        CURLOPT_HEADERFUNCTION => function ($ch, string $l) use (&$poses): int {
            if (preg_match('/^set-cookie:\s*([^=]+)=([^;]*)/i', $l, $m)) { $poses[trim($m[1])] = $m[2]; $poses['_ligne'][trim($m[1])] = trim($l); }
            return strlen($l);
        }]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    $j = json_decode($r, true);
    return [$c, is_array($j) ? $j : [], $poses];
};
$post = fn(string $chemin, array $corps, string $cookie = '', string $ip = '') => $requete('POST', $chemin, $corps, $cookie, $ip);
$get = fn(string $chemin, string $cookie, string $ip = '') => $requete('GET', $chemin, null, $cookie, $ip);
$adminPost = fn(string $cookie, array $corps) => $post('/api/admin.php', $corps, $cookie);

/** Les SMS partis (le journal du faux SMSAPI : to, message, from…). Le code part après la réponse (sa durée ne dit
 *  rien du numéro) : une requête de plus au site d'abord, que php -S ne sert qu'une fois la précédente finie. */
$sms = function () use ($get, $tmp): array {
    $get('/api/connexion.php', '');
    return is_file("$tmp/sms.jsonl") ? array_map(fn($l) => json_decode($l, true), file("$tmp/sms.jsonl", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) : [];
};
/** Le code du dernier SMS parti vers ce numéro (chiffres E.164 sans « + »), '' s'il n'y en a pas. */
$dernierCode = function (string $tel) use ($sms): string {
    $l = array_values(array_filter($sms(), fn($s) => ($s['to'] ?? '') === $tel));
    return $l && preg_match('/\b(\d{6})\b/', (string) end($l)['message'], $m) ? $m[1] : '';
};
/** Le temps passe pour les freins (ils comptent depuis le début de leur fenêtre). 86401 : un jour plus tard, toutes les
 *  fenêtres closes (le plafond du jour d'un numéro compris, A2) ; chaque partie repart de freins neufs. */
$freinsVieillir = fn(int $s) => tr_q_brut('UPDATE ai_tro_sms_freins SET debut = debut - ?', [$s]);
/** Se connecter de bout en bout : le code, le SMS, la vérification, le choix du compte s'il y en a plusieurs. Rend le
 *  client de la session ouverte et son cookie ; le cookie va aussi dans $dernierCookie. */
$dernierCookie = '';
$connecterEtChoisir = function (string $tel, int $client) use ($post, $get, $dernierCode, &$dernierCookie): array {
    $post('/api/connexion.php', ['op' => 'code', 'telephone' => $tel]);
    $chiffres = tr_tel_normaliser($tel);
    $v = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '+' . $chiffres, 'code' => $dernierCode($chiffres)]);
    $poses = $v[2];
    if (!isset($poses['troop_s'])) $poses = $post('/api/connexion.php', ['op' => 'choisir', 'client_id' => $client], 'troop_c=' . ($poses['troop_c'] ?? ''))[2];
    $dernierCookie = 'troop_s=' . ($poses['troop_s'] ?? '');
    $e = $get('/api/connexion.php', $dernierCookie);
    return ['client_id' => (int) ($e[1]['client']['id'] ?? 0), 'profil' => (string) ($e[1]['moi']['profil'] ?? ''), 'cookie' => $dernierCookie];
};
/** Ce que le back office d'un client montre de ses personnes : leurs téléphones. */
$personnesVuesPar = function (string $cookie) use ($get): array {
    $r = $get('/api/admin.php', $cookie);
    return array_column($r[1]['acces']['personnes'] ?? [], 'telephone');
};

echo "Le code\n";
$r1 = $post('/api/connexion.php', ['op' => 'code', 'telephone' => '0470 00 00 99']);   // inconnu
$r2 = $post('/api/connexion.php', ['op' => 'code', 'telephone' => '0470 00 00 01']);   // connu (deux clients)
ok('même réponse, connu ou non', $r1[1]['message'] === $r2[1]['message']);
ok('… le message générique, le même code HTTP, rien d\'autre', $r1[0] === 200 && $r2[0] === 200 && array_keys($r1[1]) === ['message'] && array_keys($r2[1]) === ['message']
    && ($r2[1]['message'] ?? '') === 'Si ce numéro a accès à Trooper, un code vient de partir.', json_encode([$r1, $r2], JSON_UNESCAPED_UNICODE));
ok('un seul SMS parti', count($sms()) === 1 && preg_match('/\b\d{6}\b/', $sms()[0]['message']));
ok('… vers le numéro connu, en chiffres internationaux, au jeton de la plateforme', ($sms()[0]['to'] ?? '') === '32470000001', json_encode($sms(), JSON_UNESCAPED_UNICODE));
$code = $dernierCode('32470000001');
ok('le code n\'est pas en clair en base', !str_contains(json_encode(tr_tous_brut('SELECT * FROM ai_tro_sms_codes')), $code));
ok('… une seule ligne pour ce numéro, son empreinte et son échéance (300 s)', $code !== ''
    && ($l = tr_tous_brut("SELECT * FROM ai_tro_sms_codes WHERE telephone = '32470000001' AND but = 'connexion'")) && count($l) === 1
    && strlen((string) $l[0]['empreinte']) === 64 && abs((int) $l[0]['expire'] - (time() + 300)) < 30);
$illisible = $post('/api/connexion.php', ['op' => 'code', 'telephone' => 'pas un numéro']);
ok('un numéro illisible : refusé (422), sans rien dire d\'un compte', $illisible[0] === 422 && !isset($illisible[1]['message']), json_encode($illisible, JSON_UNESCAPED_UNICODE));
for ($i = 0; $i < 5; $i++) $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '+32470000001', 'code' => '000000']);
$dernierPasse = false;
$verifierAncienCode = function () use ($post, $dernierCode, &$dernierPasse): ?bool {
    $post('/api/connexion.php', ['op' => 'code', 'telephone' => '+32 470 00 00 02']);
    $ancien = $dernierCode('32470000002');
    $post('/api/connexion.php', ['op' => 'code', 'telephone' => '+32 470 00 00 02']);
    $neuf = $dernierCode('32470000002');
    if ($ancien === '' || $ancien === $neuf) return null;
    $r = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '+32470000002', 'code' => $ancien]);
    $dernierPasse = isset($post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '+32470000002', 'code' => $neuf])[1]['comptes']);
    return isset($r[1]['comptes']);
};
ok('un ancien code juste est refusé après un nouvel envoi', $verifierAncienCode() === false);
ok('… le dernier code, lui, passe', $dernierPasse);
ok('5 essais faux : le bon code ne passe plus', !isset($post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '+32470000001', 'code' => $code])[1]['comptes']));
// nouveau code, juste :
$post('/api/connexion.php', ['op' => 'code', 'telephone' => '+32470000001']);
$codeJuste = $dernierCode('32470000001');
$verif = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '+32470000001', 'code' => $codeJuste]);
ok('deux comptes proposés', count($verif[1]['comptes']) === 2);
ok('… leurs noms et le profil de la personne chez chacun, pas encore de session', array_column($verif[1]['comptes'], 'client') === ['Client 1', $nomA]
    && array_column($verif[1]['comptes'], 'profil') === ['consultant', 'franchise'] && !isset($verif[2]['troop_s']) && isset($verif[2]['troop_c']),
    json_encode($verif, JSON_UNESCAPED_UNICODE));
ok('le code juste ne sert qu\'une fois', !isset($post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '+32470000001', 'code' => $codeJuste])[1]['comptes']));
$choisir = fn(int $c) => $post('/api/connexion.php', ['op' => 'choisir', 'client_id' => $c], 'troop_c=' . ($verif[2]['troop_c'] ?? ''));
$cookieChoisi = '';
$etatApres = function (array $r) use ($get, &$cookieChoisi): array {
    $cookieChoisi = 'troop_s=' . ($r[2]['troop_s'] ?? '');
    $e = $get('/api/connexion.php', $cookieChoisi);
    return ['client_id' => (int) ($e[1]['client']['id'] ?? 0), 'profil' => (string) ($e[1]['moi']['profil'] ?? ''), 'etat' => $get('/api/etat.php', $cookieChoisi)[0]];
};
$apres = $etatApres($choisir(2));
ok('le choix ouvre la session du bon client', $apres['client_id'] === 2);
ok('… avec la personne de ce client (franchisé chez A), l\'appli s\'ouvre', $apres['profil'] === 'franchise' && $apres['etat'] === 200, json_encode($apres));
ok('le choix ne sert qu\'une fois', $choisir(1)[0] === 401);
$verifierApres = function (int $s) use ($post, $dernierCode): ?bool {
    $post('/api/connexion.php', ['op' => 'code', 'telephone' => '+32470000001']);
    $c = $dernierCode('32470000001');
    tr_q_brut("UPDATE ai_tro_sms_codes SET expire = expire - ? WHERE telephone = '32470000001' AND but = 'connexion'", [$s]);
    return $c === '' ? null : isset($post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '+32470000001', 'code' => $c])[1]['comptes']);
};
ok('expiré après 300 s', $verifierApres(301) === false);
$freinsVieillir(86401);
ok('… encore bon à 290 s', $verifierApres(290) === true);

echo "Les freins\n";
$freinsVieillir(86401);
$avant = count($sms());
for ($i = 0; $i < 4; $i++) $r4 = $post('/api/connexion.php', ['op' => 'code', 'telephone' => '+32470000001'], '', '192.0.2.40');
ok('4e envoi en 15 min vers un numéro, d\'une même adresse : freiné', count($sms()) === 3 + $avant);
ok('… sans le dire (la même réponse)', $r4[0] === 200 && ($r4[1]['message'] ?? '') === $r1[1]['message']);
$post('/api/connexion.php', ['op' => 'code', 'telephone' => '+32470000001'], '', '192.0.2.41');
ok('… d\'une autre adresse, il part (T1-7 : 3 par numéro et par adresse)', count($sms()) === 4 + $avant);
$freinsVieillir(901);
$post('/api/connexion.php', ['op' => 'code', 'telephone' => '+32470000001'], '', '192.0.2.40');
ok('… un quart d\'heure plus tard, il repart de la première', count($sms()) === 5 + $avant);
$freinsVieillir(86401);
$avant = count($sms());
for ($i = 0; $i < 20; $i++) $post('/api/connexion.php', ['op' => 'code', 'telephone' => sprintf('0470 00 01 %02d', $i)], '', '192.0.2.77');   // inconnus
$post('/api/connexion.php', ['op' => 'code', 'telephone' => '+32470000002'], '', '192.0.2.77');
ok('le 21e envoi d\'une même adresse en une heure : freiné, même vers un numéro connu', count($sms()) === $avant);
$post('/api/connexion.php', ['op' => 'code', 'telephone' => '+32470000002'], '', '192.0.2.78');
ok('… d\'une autre adresse, il part', count($sms()) === $avant + 1);
$avant = count($sms());
$m = tr_sms_code_demander('console', '32470000001', '192.0.2.5');
ok('le but « console » (l\'exploitant, Task 2) : le message générique, aucun SMS pour une personne', $m === $r1[1]['message'] && count($sms()) === $avant);
try { tr_sms_code_demander('autre', '32470000001', '192.0.2.5'); $butRefuse = false; } catch (InvalidArgumentException $e) { $butRefuse = true; }
ok('un autre but : refusé', $butRefuse);

echo "Sans session\n";
ok('sans session : 401', $get('/api/questions.php', '')[0] === 401);
ok('… {"connexion": true}, que la page lit pour montrer la connexion', ($get('/api/etat.php', '')[1]['connexion'] ?? false) === true);
// Une plateforme d'un seul client (sa base à elle, son site sur un autre port) : plus aucun repli sans session (L2-R29).
$avecUnSeulClient = function (callable $f) use ($tmp, $pu, &$site) {
    @mkdir("$tmp/seul/donnees", 0770, true);
    file_put_contents("$tmp/seul/config.php", '<?php return ' . var_export(['dsn' => "sqlite:$tmp/seul/t.sqlite", 'user' => '', 'pass' => '', 'donnees' => "$tmp/seul/donnees"], true) . ";\n");
    $avant = (string) getenv('TROOPER_CONFIG');
    putenv("TROOPER_CONFIG=$tmp/seul/config.php");
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/plateforme.php') . ' client-creer Seul seul 0470000055 2>&1', $sortie, $c);
    $srv = tr_test_serveur(dirname(__DIR__) . '/public', $pu, "$tmp/seul");
    putenv("TROOPER_CONFIG=$avant");
    $garde = $site; $site = $srv['url'];
    try {
        $clients = (int) (new PDO("sqlite:$tmp/seul/t.sqlite"))->query('SELECT COUNT(*) FROM ai_tro_clients')->fetchColumn();
        return $c === 0 && $clients === 1 ? $f() : 'pas un seul client : ' . implode(' ', $sortie);
    } finally { $site = $garde; tr_test_arreter($srv); }
};
ok('un seul client et pas de session : 401 aussi', $avecUnSeulClient(fn() => $get('/api/etat.php', '')[0]) === 401);

echo "L2-R28 : un client ne bloque ni ne sonde la connexion d'un autre\n";
$freinsVieillir(86401);
$cookiePdgB = $connecterEtChoisir('+32 470 00 00 22', $idB)['cookie'];
$cookiePdgC = $connecterEtChoisir('0470 00 00 33', $idC)['cookie'];
ok('un seul compte : la session s\'ouvre dès le code (le dirigeant de B, celui de C)', ($get('/api/connexion.php', $cookiePdgB)[1]['client']['id'] ?? 0) === $idB
    && ($get('/api/connexion.php', $cookiePdgC)[1]['client']['id'] ?? 0) === $idC);
// L2-R28, trois clients A, B, C ; 32470000001 est une personne de A
$ajoutB = $adminPost($cookiePdgB, ['op' => 'personne', 'nom' => 'X', 'telephone' => '+32470000001', 'profil' => 'equipe']);
$ajoutNeuf = $adminPost($cookiePdgB, ['op' => 'personne', 'nom' => 'Y', 'telephone' => '+32470000077', 'profil' => 'equipe']);
ok('B ajoute le numéro de A : même réponse qu\'un numéro neuf', $ajoutB[0] === $ajoutNeuf[0] && array_keys($ajoutB[1]) === array_keys($ajoutNeuf[1]));
ok('rien de A dans la réponse à B', !str_contains(json_encode($ajoutB), $nomA));
// « equipe » n'est pas un profil (pdg, consultant, franchise) : les deux réponses ci-dessus sont le même refus de profil.
// La même épreuve avec un profil valable, où l'ajout se fait vraiment :
$ajoutB2 = $adminPost($cookiePdgB, ['op' => 'personne', 'nom' => 'X', 'telephone' => '+32470000001', 'profil' => 'consultant', 'actif' => 1]);
$ajoutNeuf2 = $adminPost($cookiePdgB, ['op' => 'personne', 'nom' => 'Y', 'telephone' => '+32470000077', 'profil' => 'consultant', 'actif' => 1]);
ok('… avec un profil valable : les deux ajouts passent (200), la même forme de réponse, rien de A', $ajoutB2[0] === 200 && $ajoutNeuf2[0] === 200
    && array_keys($ajoutB2[1]) === array_keys($ajoutNeuf2[1]) && !str_contains(json_encode($ajoutB2), $nomA), json_encode([$ajoutB2[0], $ajoutNeuf2[0], $ajoutB2[1]['erreur'] ?? '']));
ok('la personne de A entre toujours chez A', $connecterEtChoisir('+32470000001', $idA)['client_id'] === $idA);
$cookieA = $dernierCookie;
ok('avant le code, aucun nom de client', !str_contains(json_encode($post('/api/connexion.php', ['op' => 'code', 'telephone' => '+32470000001'])), $nomA));
ok('C ne voit aucune personne de A ni de B', $personnesVuesPar($cookiePdgC) === [$personneC]);
$v = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '+32470000001', 'code' => $dernierCode('32470000001')]);
$horsListe = $post('/api/connexion.php', ['op' => 'choisir', 'client_id' => $idC], 'troop_c=' . ($v[2]['troop_c'] ?? ''));
ok('un client qui n\'est pas dans la liste du numéro : refusé, aucune session', count($v[1]['comptes'] ?? []) === 3 && $horsListe[0] === 403 && !isset($horsListe[2]['troop_s']),
    json_encode([$v[1], $horsListe[0], $horsListe[1]], JSON_UNESCAPED_UNICODE));

echo "L2-R32 : la fin d'une session est un instant\n";
$reglerFuseau = function (int $client, string $fuseau): void {
    tr_client_fixer($client);
    tr_reglage_ecrire('fuseau', $fuseau);
    tr_client_fixer(1);
};
$expireAvant = (int) tr_val_brut('SELECT expire FROM ai_tro_sessions WHERE client_id = ?', [$idA]);
ok('l\'échéance : secondes depuis 1970, 30 jours après l\'ouverture', abs($expireAvant - (time() + 2592000)) < 600, (string) $expireAvant);
$reglerFuseau($idA, 'Asia/Tokyo');
ok('changer le fuseau ne change pas la fin de la session', (int) tr_val_brut('SELECT expire FROM ai_tro_sessions WHERE client_id = ?', [$idA]) === $expireAvant && $get('/api/etat.php', $cookieA)[0] === 200);
$sortie = $post('/api/connexion.php', ['op' => 'deconnexion'], $cookieA);
ok('se déconnecter : le cookie effacé, la session close (401 ensuite)', $sortie[0] === 200 && ($sortie[2]['troop_s'] ?? '') === 'deleted' && $get('/api/etat.php', $cookieA)[0] === 401,
    json_encode($sortie));

echo "Le retour après la connexion\n";
// La page de connexion revient où on allait (?retour=, le lien du back office : /admin/), un chemin de ce site seulement.
$bons = ['/admin/', '/admin/#personnes', '/?vue=questions', '/'];
$mauvais = ['//evil.example', '//evil.example/admin/', '/\\evil.example', '/\\/evil.example', "/\t/evil.example", "/\n/evil.example", '/ /x',
    'https://evil.example/admin/', 'javascript:alert(1)', 'admin/', '', '/' . str_repeat('a', 200), "/admin/\0", '/é'];
ok('un chemin de ce site est gardé tel quel', array_map('tr_chemin_retour', $bons) === $bons);
ok('« // », « /\\ », un schéma, un espace ou un caractère de contrôle, un chemin relatif, trop long : rien',
    array_filter(array_map('tr_chemin_retour', $mauvais)) === [], json_encode(array_filter(array_combine($mauvais, array_map('tr_chemin_retour', $mauvais)))));
$freinsVieillir(86401);
$verifierRetour = function (string $retour) use ($post, $dernierCode): array {
    $post('/api/connexion.php', ['op' => 'code', 'telephone' => '+32470000002']);
    return $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '+32470000002', 'code' => $dernierCode('32470000002'), 'retour' => $retour]);
};
$unCompte = $verifierRetour('/admin/');
ok('un seul compte : la session ouverte rend le retour (/admin/)', isset($unCompte[2]['troop_s']) && ($unCompte[1]['retour'] ?? null) === '/admin/',
    json_encode($unCompte[1], JSON_UNESCAPED_UNICODE));
$horsSite = $verifierRetour('//evil.example/admin/');
ok('… un autre site : la session s\'ouvre, le retour est vide (l\'appli)', isset($horsSite[2]['troop_s']) && ($horsSite[1]['retour'] ?? null) === '');
$post('/api/connexion.php', ['op' => 'code', 'telephone' => '+32470000001']);
$v = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '+32470000001', 'code' => $dernierCode('32470000001'), 'retour' => '/admin/']);
$choix = $post('/api/connexion.php', ['op' => 'choisir', 'client_id' => $idA, 'retour' => '/admin/'], 'troop_c=' . ($v[2]['troop_c'] ?? ''));
ok('plusieurs comptes : pas de retour avant le choix, puis le choix le rend', !isset($v[1]['retour']) && isset($choix[2]['troop_s'])
    && ($choix[1]['retour'] ?? null) === '/admin/', json_encode([$v[1], $choix[1]], JSON_UNESCAPED_UNICODE));
$app = (string) file_get_contents(dirname(__DIR__) . '/public/app.js');
$admin = (string) file_get_contents(dirname(__DIR__) . '/public/admin/admin.js');
ok('la page envoie ?retour= avec la vérification et le choix, et ne suit que le chemin rendu, de ce site',
    substr_count($app, 'retour: CX.retour') === 2 && substr_count($app, 'cxEntre(r.j.retour)') === 2 && str_contains($app, 'u.origin === location.origin'));
ok('le back office y renvoie avec son adresse', str_contains($admin, 'href="../?retour=${encodeURIComponent(location.pathname'));

echo "Les essais en parallèle (relecture, Important 1)\n";
// 30 processus lancés ensemble (une barrière d'horloge) sur la base du test (TROOPER_CONFIG, hérité), chacun d'une
// adresse à lui : la limite de 5 essais et l'usage unique du code et du choix tiennent.
$enParallele = function (int $n, string $corps) use ($tmp): array {
    $script = "$tmp/enfant-" . md5($corps) . '.php';
    file_put_contents($script, "<?php\ndeclare(strict_types=1);\nrequire " . var_export(dirname(__DIR__) . '/src/tout.php', true) . ";\ntr_pdo();\n"
        . "while (microtime(true) < (float) \$argv[1]) usleep(200);\n\$i = (int) \$argv[2];\n$corps\n");
    $depart = microtime(true) + 1.5;
    $p = [];
    for ($i = 0; $i < $n; $i++) $p[] = proc_open([PHP_BINARY, $script, (string) $depart, (string) $i], [0 => ['file', '/dev/null', 'r'],
        1 => ['file', "$tmp/enfant-$i.out", 'w'], 2 => ['file', "$tmp/enfant-$i.err", 'w']], $tuyaux);
    foreach ($p as $x) proc_close($x);
    return array_count_values(array_map(fn($i) => trim((string) file_get_contents("$tmp/enfant-$i.out")), range(0, $n - 1)));
};
$poserCode = function (string $tel, string $code): void {
    tr_q_brut('DELETE FROM ai_tro_sms_codes WHERE telephone = ?', [$tel]);
    tr_inserer_brut('ai_tro_sms_codes', ['telephone' => $tel, 'but' => 'connexion', 'empreinte' => tr_sms_empreinte('connexion', $tel, $code),
        'essais' => 0, 'expire' => time() + 300, 'ip' => '', 'cree' => tr_maintenant()]);
};
$freinsVieillir(86401);
$poserCode('32470000002', '123456');
$r = $enParallele(30, "echo tr_sms_code_verifier('connexion', '32470000002', '000000', '198.51.100.' . (\$i + 1)) ? 'oui' : 'non';");
$essais = (int) tr_val_brut("SELECT essais FROM ai_tro_sms_codes WHERE telephone = '32470000002' AND but = 'connexion'");
ok('30 essais faux en même temps : 5 comptés, pas un de plus', $essais === 5 && $r === ['non' => 30], "essais $essais, " . json_encode($r));
$poserCode('32470000002', '123456');
$r = $enParallele(30, "echo tr_sms_code_verifier('connexion', '32470000002', '123456', '198.51.100.' . (\$i + 1)) ? 'oui' : 'non';");
ok('30 fois le bon code en même temps : un seul passe (une seule session)', ($r['oui'] ?? 0) === 1 && ($r['non'] ?? 0) === 29, json_encode($r));
$secret = bin2hex(random_bytes(24));
tr_inserer_brut('ai_tro_sms_codes', ['telephone' => '32470000001', 'but' => 'choix', 'empreinte' => hash('sha256', $secret), 'essais' => 0,
    'expire' => time() + 300, 'ip' => '', 'cree' => tr_maintenant()]);
$r = $enParallele(30, "\$_COOKIE['troop_c'] = '$secret'; echo tr_choix_prendre() === '32470000001' ? 'oui' : 'non';");
ok('30 fois le même choix en même temps : un seul le prend', ($r['oui'] ?? 0) === 1 && ($r['non'] ?? 0) === 29, json_encode($r));

echo "Personne ne bloque la connexion d'un autre (T1-7, L2-R28)\n";
// B, d'une autre adresse, épuise ses envois et ses essais sur le numéro de A : A, de son adresse, reçoit son code et
// entre. 3 envois par numéro et par adresse en 15 min, 10 par numéro en une heure (toutes adresses), 20 essais faux de
// verifier par adresse en une heure ; une IPv6 compte par son /64.
$freinsVieillir(86401);
[$telA, $chA, $ipA, $ipB] = ['+32470000002', '32470000002', '192.0.2.10', '192.0.2.66'];
$avant = count($sms());
for ($i = 0; $i < 5; $i++) $post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], '', $ipB);
ok('B demande 5 codes pour le numéro de A, d\'une même adresse : 3 partent', count($sms()) === $avant + 3);
$fauxB = [];
for ($i = 1; $i <= 21; $i++) $fauxB[] = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => $telA, 'code' => sprintf('9%05d', $i)], '', $ipB)[0];
ok('… puis 21 essais faux : tous refusés (401)', array_unique($fauxB) === [401], json_encode(array_count_values($fauxB)));
$post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], '', $ipA);
$codeA = $dernierCode($chA);
ok('la personne de A, de son adresse, reçoit toujours son code', count($sms()) === $avant + 4 && $codeA !== '');
$rA = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => $telA, 'code' => $codeA], '', $ipA);
ok('… et entre', $rA[0] === 200 && ($rA[1]['connecte'] ?? false) === true && isset($rA[2]['troop_s']), json_encode([$rA[0], $rA[1]], JSON_UNESCAPED_UNICODE));
$post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], '', $ipA);
$codeA = $dernierCode($chA);
$rB = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => $telA, 'code' => $codeA], '', $ipB);
$rA = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => $telA, 'code' => $codeA], '', $ipA);
ok('verifier freiné par adresse : après 20 essais faux, même le bon code est refusé de cette adresse', $rB[0] === 401 && !isset($rB[2]['troop_s']), (string) $rB[0]);
ok('… et passe d\'une autre adresse (le refus n\'a pas usé le code)', $rA[0] === 200 && isset($rA[2]['troop_s']), (string) $rA[0]);
$freinsVieillir(86401);
$avant = count($sms());
foreach (['192.0.2.101', '192.0.2.102', '192.0.2.103', '192.0.2.104'] as $ip) for ($i = 0; $i < 3; $i++) $post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], '', $ip);
ok('plafond par numéro : 12 demandes de 4 adresses en une heure, 10 SMS', count($sms()) === $avant + 10, (string) (count($sms()) - $avant));
ok('une IPv6 compte par son /64, une IPv4 telle quelle (même écrite en IPv6)', tr_ip_frein('2001:db8:1:2::1') === tr_ip_frein('2001:db8:1:2:ffff:aaaa::9')
    && tr_ip_frein('2001:db8:1:2::1') !== tr_ip_frein('2001:db8:1:3::1') && tr_ip_frein('192.0.2.5') === '192.0.2.5' && tr_ip_frein('::ffff:192.0.2.5') === '192.0.2.5');
$freinsVieillir(86401);
$avant = count($sms());
foreach (['2001:db8:1:2::1', '2001:db8:1:2::1', '2001:db8:1:2:ffff::9', '2001:db8:1:2:ffff::9'] as $ip) $post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], '', $ip);
$post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], '', '2001:db8:1:3::1');
ok('… quatre demandes d\'un même /64 : 3 SMS ; d\'un autre /64 : il part', count($sms()) === $avant + 4, (string) (count($sms()) - $avant));
$freinsVieillir(86401);
$post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], '', $ipA);   // un code en cours pour A
$duree = function (string $tel) use ($post): float {
    $t = microtime(true);
    $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => $tel, 'code' => '000000']);
    return microtime(true) - $t;
};
$avec = []; $sans = [];
for ($i = 0; $i < 3; $i++) { $avec[] = $duree($telA); $sans[] = $duree('+32470000099'); }
sort($avec); sort($sans);
ok('verifier répond en une durée fixe, qu\'un code soit en cours ou non pour ce numéro', min([...$avec, ...$sans]) >= 0.39 && abs($avec[1] - $sans[1]) < 0.1,
    sprintf('avec un code : %s s ; sans : %s s', implode(' ', array_map(fn($x) => number_format($x, 3), $avec)), implode(' ', array_map(fn($x) => number_format($x, 3), $sans))));
printf("    (avec un code en cours : %s s ; sans : %s s ; cible %s s)\n", implode(' ', array_map(fn($x) => number_format($x, 3), $avec)),
    implode(' ', array_map(fn($x) => number_format($x, 3), $sans)), TR_SMS_VERIFIER_DUREE);

echo "Le cookie d'appareil (T1-9)\n";
// Quatre adresses épuisent les 10 SMS de l'heure d'un numéro : le navigateur où sa personne est déjà entrée (cookie
// troop_a, signé par la clé maîtresse, lié au numéro) n'est pas compté dans ce plafond ; il garde les autres freins, et
// ne donne aucun accès sans le code.
$freinsVieillir(86401);
$post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], '', $ipA);
$entree = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => $telA, 'code' => $dernierCode($chA)], '', $ipA);
$appareil = (string) ($entree[2]['troop_a'] ?? '');
$ligne = (string) ($entree[2]['_ligne']['troop_a'] ?? '');
ok('la connexion réussie pose un cookie d\'appareil, sans le numéro en clair', $entree[0] === 200 && preg_match('/^[a-f0-9]{32}\.[a-f0-9]{64}$/', $appareil)
    && !str_contains($appareil, '470000002'), $ligne);
ok('… pour un an, httponly, SameSite=Lax', preg_match('/Max-Age=(\d+)/i', $ligne, $m) && abs((int) $m[1] - 31536000) < 60
    && stripos($ligne, 'httponly') !== false && stripos($ligne, 'samesite=lax') !== false, $ligne);
$sansCode = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => $telA, 'code' => '000000'], 'troop_a=' . $appareil, '192.0.2.150');
ok('le cookie seul ne donne aucun accès : sans session (GET), un code faux reste refusé', ($get('/api/connexion.php', 'troop_a=' . $appareil)[1]['connecte'] ?? null) === false
    && $sansCode[0] === 401 && !isset($sansCode[2]['troop_s']));
$freinsVieillir(86401);
$avant = count($sms());
foreach (['192.0.2.111', '192.0.2.112', '192.0.2.113', '192.0.2.114'] as $ip) for ($i = 0; $i < 3; $i++) $post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], '', $ip);
ok('quatre adresses épuisent le plafond du numéro (10 SMS)', count($sms()) === $avant + 10, (string) (count($sms()) - $avant));
$trafique = substr($appareil, 0, -1) . (substr($appareil, -1) === '0' ? '1' : '0');
$autre = tr_appareil_valeur('32470000022');   // un cookie d'appareil valable, mais d'un autre numéro
foreach (['' => '192.0.2.121', $autre => '192.0.2.122', $trafique => '192.0.2.123'] as $c => $ip)
    $post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], $c === '' ? '' : 'troop_a=' . $c, $ip);
ok('… sans cookie, avec celui d\'un autre numéro ou un cookie trafiqué : aucun SMS de plus', count($sms()) === $avant + 10, (string) (count($sms()) - $avant));
$post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], 'troop_a=' . $appareil, $ipA);
$codeA = $dernierCode($chA);
$recu = count($sms()) === $avant + 11 && $codeA !== '';
ok('la personne avec son cookie d\'appareil reçoit encore son code', $recu);
$rA = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => $telA, 'code' => $codeA], 'troop_a=' . $appareil, $ipA);
ok('… et entre, avec ce code', $recu && $rA[0] === 200 && ($rA[1]['connecte'] ?? false) === true && isset($rA[2]['troop_s']), (string) $rA[0]);
for ($i = 0; $i < 3; $i++) $post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], 'troop_a=' . $appareil, $ipA);
ok('… et garde le frein de 3 par numéro et par adresse', count($sms()) === $avant + 13, (string) (count($sms()) - $avant));
// En https (derrière le relais : X-Forwarded-Proto), le cookie d'appareil est « secure ».
$post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], 'troop_a=' . $appareil, '192.0.2.160');
$ch = curl_init($site . '/api/connexion.php');
$lignes = [];
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['op' => 'verifier', 'telephone' => $telA, 'code' => $dernierCode($chA)]),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1', 'X-Forwarded-For: 192.0.2.160', 'X-Forwarded-Proto: https'],
    CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADERFUNCTION => function ($ch, string $l) use (&$lignes): int { $lignes[] = trim($l); return strlen($l); }]);
curl_exec($ch); curl_close($ch);
$https = (string) current(array_filter($lignes, fn($l) => stripos($l, 'set-cookie: troop_a=') === 0));
ok('… « secure » en https', $https !== '' && preg_match('/;\s*secure/i', $https), $https);

echo "Le plafond du jour d'un numéro (revue finale du lot 3, A2, Ruling final-2)\n";
// 10 SMS par heure feraient 240 par jour vers un numéro (des SMS de connexion à la charge de la plateforme) : 20 par
// numéro en 24 heures, toutes adresses ; le cookie d'appareil de ce numéro en exempte, comme du plafond de l'heure.
$ipJour = 0;
$demander = function (int $n, string $cookie = '') use ($post, $telA, &$ipJour): void {
    for ($i = 0; $i < $n; $i++) $post('/api/connexion.php', ['op' => 'code', 'telephone' => $telA], $cookie, '198.51.100.' . (++$ipJour));
};
$freinsVieillir(86401);
$avant = count($sms());
$demander(10); $freinsVieillir(3601); $demander(10); $freinsVieillir(3601);
$vingt = count($sms()) - $avant;
$demander(1);
ok('le 21e SMS vers un numéro en 24 heures : freiné, une heure après les 10 de l\'heure', $vingt === 20 && count($sms()) === $avant + 20, (string) (count($sms()) - $avant));
$demander(1, 'troop_a=' . $appareil);
ok('… avec le cookie d\'appareil de ce numéro, il part', count($sms()) === $avant + 21, (string) (count($sms()) - $avant));
$freinsVieillir(86401);
$demander(1);
ok('… un jour plus tard, il repart sans cookie', count($sms()) === $avant + 22, (string) (count($sms()) - $avant));
ok('les freins : 20 par numéro en 24 heures (tel_jour), à côté des 10 de l\'heure', (TR_SMS_FREINS['tel_jour'] ?? null) === [20, 86400] && TR_SMS_FREINS['tel'] === [10, 3600]);

echo "La table des freins se purge (revue finale du lot 3, A8)\n";
// Une entrée sans authentification écrit une ligne par numéro et par adresse : à chaque ligne nouvelle, celles dont la
// fenêtre est finie s'en vont (chaque sorte sa fenêtre) ; les fenêtres ouvertes restent.
$freinsVieillir(86401);
$t = time();
$cles = ['tel_ip' => [$t - 901, $t - 899], 'ip' => [$t - 3601, $t - 3599], 'tel' => [$t - 3601, $t - 3599], 'tel_jour' => [$t - 86401, $t - 3601], 'verifier' => [$t - 3601, $t - 10]];
tr_q_brut('DELETE FROM ai_tro_sms_freins');
foreach ($cles as $sorte => [$finie, $ouverte]) {
    tr_q_brut('INSERT INTO ai_tro_sms_freins (sorte, cle, compte, debut) VALUES (?, ?, 1, ?)', [$sorte, "finie-$sorte", $finie]);
    tr_q_brut('INSERT INTO ai_tro_sms_freins (sorte, cle, compte, debut) VALUES (?, ?, 1, ?)', [$sorte, "ouverte-$sorte", $ouverte]);
}
tr_sms_frein('tel_ip', 'un numéro jamais vu|192.0.2.250');
$restent = tr_tous_brut("SELECT cle FROM ai_tro_sms_freins WHERE cle LIKE 'finie-%' OR cle LIKE 'ouverte-%' ORDER BY cle");
ok('une ligne nouvelle purge les fenêtres finies (chaque sorte la sienne), garde les ouvertes', array_column($restent, 'cle')
    === ['ouverte-ip', 'ouverte-tel', 'ouverte-tel_ip', 'ouverte-tel_jour', 'ouverte-verifier'] && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_sms_freins') === 6,
    json_encode(array_column($restent, 'cle')));
tr_q_brut("DELETE FROM ai_tro_sms_freins WHERE cle LIKE 'ouverte-%'");

echo "Un numéro sans indicatif (T1-8)\n";
$sansInd = $post('/api/connexion.php', ['op' => 'code', 'telephone' => '600 000 000']);
ok('9 chiffres sans indicatif ni 0 en tête : refusés (422), « Ajoutez l\'indicatif du pays, par exemple +48. »', $sansInd[0] === 422
    && ($sansInd[1]['erreur'] ?? '') === "Ajoutez l'indicatif du pays, par exemple +48." && tr_tel_normaliser('600 000 000') === '', json_encode($sansInd, JSON_UNESCAPED_UNICODE));
$pl = $post('/api/connexion.php', ['op' => 'code', 'telephone' => '+48 600 000 000']);
ok('… +48 600 000 000 passe (le message générique) ; 0048… aussi ; 0470… prend l\'indicatif belge', $pl[0] === 200 && ($pl[1]['message'] ?? '') === TR_SMS_MESSAGE
    && tr_tel_normaliser('+48 600 000 000') === '48600000000' && tr_tel_normaliser('0048 600 000 000') === '48600000000' && tr_tel_normaliser('0470 00 00 01') === '32470000001');
$bo = $adminPost($cookiePdgB, ['op' => 'personne', 'nom' => 'Z', 'telephone' => '600 000 000', 'profil' => 'consultant', 'actif' => 1]);
ok('… le back office le dit aussi', $bo[0] >= 400 && ($bo[1]['erreur'] ?? '') === "Ajoutez l'indicatif du pays, par exemple +48.", json_encode($bo, JSON_UNESCAPED_UNICODE));
ok('la page le dit avant d\'envoyer, et envoie le numéro avec son « + »', str_contains($app, "Ajoutez l'indicatif du pays, par exemple +48.")
    && substr_count($app, "telephone: '+' + ") === 3);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
