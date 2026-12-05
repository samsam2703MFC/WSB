<?php
// ============================================================================
//  Trooper — l'écran « Connexions » du back office et tous les types de connexion (lot 4 du socle, Task 1) :
//  src/connexions.php (les types : groupe, github, smsapi, manuelle, tfbuddy réservé ; tr_connexion_tester),
//  public/api/admin.php (ops connexions, connexion_enregistrer, connexion_tester, connexion_retirer : le dirigeant seul,
//  jamais un secret, seulement ses 4 derniers caractères), le passage de schéma 15 (github.jetons, depots.connus,
//  sms.smsapi_cle, sms.expediteur, sms.pays passent dans leurs connexions, une fois, rejouable), la roue de l'appli
//  (reglages.php écrit dans la connexion), les actions en attente d'une connexion retirée (« connexion retirée »),
//  l'isolement entre clients, l'accès support (lecture seule), l'écran (admin.js, admin.css, index.html, les textes).
//  Revue de la Task 1 : les adresses de GitHub et de SMSAPI fixées par le serveur, sur chaque chemin (F1-1) ; aucune
//  adresse locale ou privée, à l'enregistrement comme à l'essai, et http:// seulement vers un hôte admis par
//  TROOPER_API_HOTES_TEST, posé par tr_test_config (F1-2) ; le faux GitHub note la route et l'en-tête reçus (F1-3).
//  Sans réseau : SQLite, vraies pages (php -S). Ports 18903 (le site), 18904 (faux cockpit et Landing), 18905 (faux
//  GitHub, SMSAPI, Social et Marketing : tests/faux_connexions.php). Numéros et jetons factices.
//      php tests/connexions_ecran.php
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

$tmp = tr_test_config('connexions_ecran');   // le client 1 et son dirigeant, fixé
$racine = dirname(__DIR__);
[$ps, $pk, $pf] = [18903, 18904, 18905];
$jetonCockpit = str_repeat('a', 40);
$ghBon1 = 'ghp_bon' . str_repeat('1', 30); $ghBon2 = 'ghp_bon' . str_repeat('2', 30); $ghMauvais = 'ghp_mauvais' . str_repeat('3', 30);
$smsJeton = 'sms-test-jeton-factice-1234567890';

$pdg = fn(int $c) => (int) tr_val_brut("SELECT id FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg' ORDER BY id LIMIT 1", [$c]);
$franchise = tr_personne_ecrire(['nom' => 'Franchisé essai', 'telephone' => '+32470000171', 'profil' => 'franchise', 'actif' => true]);
$id2 = tr_client_creer('Client 2', 'client-2', '+32470009912');
$cookiePdg = tr_test_session(1, $pdg(1));
$cookieFranchise = tr_test_session(1, $franchise);
$cookiePdg2 = tr_test_session($id2, $pdg($id2));
/** Les connexions d'un client, lues en base (type => lignes). */
$lignes = fn(int $c, string $type) => tr_tous_brut('SELECT * FROM ai_tro_connexions WHERE client_id = ? AND type = ? ORDER BY id', [$c, $type]);
$cfg = fn(array $l) => json_decode((string) ($l['config'] ?? ''), true) ?: [];

echo "Le passage de schéma : les réglages déménagent dans leurs connexions (une fois, rejouable)\n";
tr_reglage_ecrire('github.jetons', json_encode([$ghBon1, $ghBon2]), true);
tr_reglage_ecrire('depots.connus', json_encode([['nom' => 'exemple/outil', 'prive' => false], ['nom' => 'exemple/coffre', 'prive' => true]]));
tr_reglage_ecrire('sms.smsapi_cle', $smsJeton, true);
tr_reglage_ecrire('sms.expediteur', 'Troop');
tr_reglage_ecrire('sms.pays', '48');
tr_reglage_ecrire('sms.plateforme', 'https://api.smsapi.pl');
// le client 2 a déjà sa connexion smsapi (sa clé, sans expéditeur) et des réglages d'avant : la connexion garde sa clé
$maintenant = tr_maintenant();
tr_inserer_brut('ai_tro_connexions', ['client_id' => $id2, 'type' => 'smsapi', 'nom' => 'SMSAPI', 'url' => 'https://api.smsapi.com',
    'secret' => tr_chiffrer('cle-de-la-connexion-du-client-2-0123'), 'actif' => 1, 'maj' => $maintenant]);
foreach ([['sms.smsapi_cle', tr_chiffrer('cle-ancienne-du-client-2-0123456789'), 1], ['sms.expediteur', 'Deux', 0]] as [$cle, $val, $secret])
    tr_q_brut('INSERT INTO ai_tro_reglages (client_id, cle, val, secret, maj) VALUES (?,?,?,?,?)', [$id2, $cle, $val, $secret, $maintenant]);
// le client 3 : sa clé, et une plateforme d'ailleurs dans sms.plateforme : le passage ne la reprend pas (F1-1)
$id3 = tr_client_creer('Client 3', 'client-3', '+32470009913');
foreach ([['sms.smsapi_cle', tr_chiffrer('cle-du-client-3-0123456789abcdef'), 1], ['sms.plateforme', 'https://evil.example', 0]] as [$cle, $val, $secret])
    tr_q_brut('INSERT INTO ai_tro_reglages (client_id, cle, val, secret, maj) VALUES (?,?,?,?,?)', [$id3, $cle, $val, $secret, $maintenant]);
$passer = function (): void {
    tr_q_brut("DELETE FROM ai_tro_reglages WHERE client_id = 0 AND cle = 'schema.version'");
    tr_schema_a_jour(tr_pdo());
};
$passer();
ok('TR_SCHEMA_VERSION = 15, la version de la base', TR_SCHEMA_VERSION === 15 && tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = 0 AND cle = 'schema.version'") === '15');
ok('les jetons GitHub ont quitté les réglages', tr_reglage('github.jetons') === null && (tr_connexion('github')['jeton'] ?? '') !== '');
ok('… les deux jetons, séparés par une virgule, dans le secret chiffré de la connexion github', (tr_connexion('github')['jeton'] ?? '') === "$ghBon1,$ghBon2"
    && tr_jetons_github() === [$ghBon1, $ghBon2] && str_starts_with((string) ($lignes(1, 'github')[0]['secret'] ?? ''), 'tr1:'));
ok('… son adresse par défaut https://api.github.com, son nom GitHub', ($lignes(1, 'github')[0]['url'] ?? '') === 'https://api.github.com' && ($lignes(1, 'github')[0]['nom'] ?? '') === 'GitHub');
ok('les dépôts connus : config.depots de la connexion github, plus dans les réglages', tr_reglage('depots.connus') === null
    && tr_depots_connus_regles() === [['nom' => 'exemple/outil', 'prive' => false], ['nom' => 'exemple/coffre', 'prive' => true]]
    && ($cfg($lignes(1, 'github')[0] ?? [])['depots'] ?? null) === [['nom' => 'exemple/outil', 'prive' => false], ['nom' => 'exemple/coffre', 'prive' => true]]
    && tr_depots_comptes() === ['exemple']);
ok('le jeton SMSAPI, l\'expéditeur et le pays : dans la connexion smsapi, plus dans les réglages',
    tr_reglage('sms.smsapi_cle') === null && tr_reglage('sms.expediteur') === null && tr_reglage('sms.pays') === null
    && tr_cle_sms()[0] === $smsJeton && tr_sms_expediteur() === 'Troop' && tr_sms_numero('0470123456') === '48470123456'
    && $cfg($lignes(1, 'smsapi')[0] ?? []) === ['expediteur' => 'Troop', 'pays' => '48'], json_encode($lignes(1, 'smsapi')));
ok('… son adresse : la plateforme qui avait marché (sms.plateforme, gardé)', ($lignes(1, 'smsapi')[0]['url'] ?? '') === 'https://api.smsapi.pl'
    && tr_reglage('sms.plateforme') === 'https://api.smsapi.pl' && tr_sms_plateformes()[0] === 'https://api.smsapi.pl');
$l2 = $lignes($id2, 'smsapi');
ok('le client 2 : sa connexion garde sa clé, l\'expéditeur manquant est repris, ses réglages effacés, rien du client 1',
    count($l2) === 1 && tr_dechiffrer((string) $l2[0]['secret']) === 'cle-de-la-connexion-du-client-2-0123' && $cfg($l2[0]) === ['expediteur' => 'Deux']
    && !tr_val_brut("SELECT COUNT(*) FROM ai_tro_reglages WHERE client_id = ? AND cle LIKE 'sms.%'", [$id2]) && $lignes($id2, 'github') === [], json_encode($l2));
ok('une plateforme d\'ailleurs dans sms.plateforme n\'est pas reprise : la connexion du client 3 à https://api.smsapi.com (F1-1)',
    ($lignes($id3, 'smsapi')[0]['url'] ?? '') === 'https://api.smsapi.com' && tr_dechiffrer((string) ($lignes($id3, 'smsapi')[0]['secret'] ?? '')) === 'cle-du-client-3-0123456789abcdef',
    json_encode($lignes($id3, 'smsapi')));
$avant = tr_tous_brut('SELECT client_id, type, nom, url, config, actif FROM ai_tro_connexions ORDER BY id');
$secrets = array_map(fn($l) => tr_dechiffrer((string) $l['secret']), tr_tous_brut('SELECT secret FROM ai_tro_connexions ORDER BY id'));
$passer();
ok('rejouable : un second passage ne change rien (ni ligne en plus, ni clé, ni réglage)', tr_tous_brut('SELECT client_id, type, nom, url, config, actif FROM ai_tro_connexions ORDER BY id') === $avant
    && array_map(fn($l) => tr_dechiffrer((string) $l['secret']), tr_tous_brut('SELECT secret FROM ai_tro_connexions ORDER BY id')) === $secrets
    && tr_reglage('github.jetons') === null && tr_reglage('sms.smsapi_cle') === null);
ok('rien en clair dans la base (connexions et réglages)', !preg_match('/ghp_bon|sms-test-jeton|cle-de-la-connexion|cle-ancienne|cle-du-client-3/',
    json_encode(tr_tous_brut('SELECT * FROM ai_tro_connexions')) . json_encode(tr_tous_brut('SELECT * FROM ai_tro_reglages'))));

echo "Les faux serveurs et le site\n";
putenv("FAUX_COCKPIT_JETON=$jetonCockpit");
putenv("FAUX_COCKPIT_JOURNAL=$tmp/cockpit.jsonl");
putenv("FAUX_SOCIAL_ETAT=$tmp/social.json");
putenv("FAUX_SMS_JOURNAL=$tmp/sms.jsonl");
putenv("FAUX_GITHUB_JOURNAL=$tmp/github.jsonl");
tr_test_serveur(__DIR__ . '/faux_cockpit.php', $pk, $tmp);
tr_test_serveur(__DIR__ . '/faux_connexions.php', $pf, $tmp);
$site = tr_test_serveur("$racine/public", $ps, $tmp);
ok('les tests admettent 127.0.0.1 (TROOPER_API_HOTES_TEST, tr_test_config), et lui seul', getenv('TROOPER_API_HOTES_TEST') === '127.0.0.1');
ok('trois ports : 18903, 18904, 18905', tr_test_port_ouvert($ps) && tr_test_port_ouvert($pk) && tr_test_port_ouvert($pf));
$n = 0;
/** Une requête au site : [code HTTP, JSON (ou null), corps brut]. */
$requete = function (string $methode, string $chemin, ?array $corps, string $cookie) use ($ps, &$n): array {
    $ch = curl_init("http://127.0.0.1:$ps$chemin");
    $h = ['Accept: application/json', 'X-Forwarded-For: 198.18.' . intdiv(++$n, 250) . '.' . ($n % 250 + 1)];
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; $h[] = 'X-Trooper: 1'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps)); }
    if ($cookie !== '') $h[] = 'Cookie: ' . $cookie;
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true), $r];
};
$admin = fn(array $corps) => $requete('POST', '/api/admin.php', $corps, $cookiePdg);
$adminFranchise = fn(array $corps) => $requete('POST', '/api/admin.php', $corps, $cookieFranchise);
$admin2 = fn(array $corps) => $requete('POST', '/api/admin.php', $corps, $cookiePdg2);
$roue = fn(string $cle, $val) => $requete('POST', '/api/reglages.php', ['cle' => $cle, 'val' => $val], $cookiePdg);
/** Une connexion de la liste de l'écran (op connexions), par son type (la première) ou son numéro. */
$vue = function ($quoi) use ($admin): ?array {
    foreach ($admin(['op' => 'connexions'])[1]['connexions'] ?? [] as $c) if ($c['type'] === $quoi || $c['id'] === $quoi) return $c;
    return null;
};

echo "Le brief\n";
$r = $admin(['op' => 'connexion_enregistrer', 'type' => 'cockpit', 'nom' => 'Cockpit', 'url' => "http://127.0.0.1:$pk/consulant_bo/api/cockpit", 'config' => ['url_formation' => "http://127.0.0.1:$pk/formation/api/cockpit"], 'jeton' => $jetonCockpit]);
ok('enregistrée', $r[0] === 200, $r[2]);
ok('la liste ne montre pas le jeton', !str_contains(json_encode($admin(['op' => 'connexions'])[1]), str_repeat('a', 40)));
ok('tester : ok', $admin(['op' => 'connexion_tester', 'id' => $r[1]['id']])[1]['ok'] === true);
ok('tfbuddy refusé', $admin(['op' => 'connexion_enregistrer', 'type' => 'tfbuddy', 'nom' => 'TF Buddy', 'url' => 'https://x.example'])[0] === 400);
ok('un franchisé ne voit pas les connexions', $adminFranchise(['op' => 'connexions'])[0] === 403);
$idCockpit = (int) $r[1]['id'];

echo "La liste : jamais un secret, ses 4 derniers caractères\n";
$c = $vue('cockpit');
ok('le cockpit : nom, adresse, config, secret posé, ••••aaaa', ($c['nom'] ?? '') === 'Cockpit' && ($c['url'] ?? '') === "http://127.0.0.1:$pk/consulant_bo/api/cockpit"
    && ($c['config']['url_formation'] ?? '') === "http://127.0.0.1:$pk/formation/api/cockpit" && ($c['secret_pose'] ?? null) === true && ($c['fin'] ?? '') === '••••aaaa'
    && !array_intersect(['secret', 'jeton'], array_keys($c ?? [])), json_encode($c));
ok('… le dernier essai gardé : réussi, avec sa date', ($c['essai']['ok'] ?? null) === true && ($c['essai']['message'] ?? '') === 'réussi' && ($c['essai']['le'] ?? '') !== '', json_encode($c['essai'] ?? null));
[$cg, $jg] = $requete('GET', '/api/admin.php', null, $cookiePdg);
ok('la page (GET) porte les connexions, sans aucun secret ni chiffré', $cg === 200 && in_array('cockpit', array_column($jg['connexions'] ?? [], 'type'), true)
    && !preg_match('/aaaaaaaaaa|ghp_bon|sms-test-jeton|tr1:/', json_encode($jg)));
ok('… et GET ?op=connexions, la liste seule', ($requete('GET', '/api/admin.php?op=connexions', null, $cookiePdg)[1]['connexions'][0]['type'] ?? '') !== '');
$r2 = $admin(['op' => 'connexion_enregistrer', 'id' => $idCockpit, 'type' => 'cockpit', 'nom' => 'Cockpit', 'url' => "http://127.0.0.1:$pk/consulant_bo/api/cockpit",
    'config' => ['url_formation' => "http://127.0.0.1:$pk/formation/api/cockpit"], 'jeton' => '']);
ok('un jeton vide garde l\'ancien', $r2[0] === 200 && (tr_connexion('cockpit')['jeton'] ?? '') === $jetonCockpit && $r2[1]['id'] === $idCockpit, $r2[2]);
$r3 = $admin(['op' => 'connexion_enregistrer', 'type' => 'cockpit', 'nom' => 'Le cockpit', 'url' => "http://127.0.0.1:$pk/consulant_bo/api/cockpit", 'config' => ['url_formation' => "http://127.0.0.1:$pk/formation/api/cockpit"]]);
ok('un seul cockpit par client : sans numéro, la même ligne (renommée)', $r3[0] === 200 && count($lignes(1, 'cockpit')) === 1 && $lignes(1, 'cockpit')[0]['nom'] === 'Le cockpit');

echo "Tester, type par type\n";
$enr = fn(array $c) => $admin(['op' => 'connexion_enregistrer'] + $c);
$tester = fn(int $id) => $admin(['op' => 'connexion_tester', 'id' => $id])[1] ?? [];
$rm = $enr(['type' => 'marketing', 'nom' => 'Marketing', 'url' => "http://127.0.0.1:$pf/api/v1/marketing", 'jeton' => TR_TEST_JETON]);
$rs = $enr(['type' => 'social', 'nom' => 'Social', 'url' => "http://127.0.0.1:$pf/api/v1/social", 'config' => ['ds_url' => "http://127.0.0.1:$pf/"], 'jeton' => TR_TEST_JETON]);
$rl = $enr(['type' => 'landing', 'nom' => 'Site Landing', 'url' => "http://127.0.0.1:$pk/landing", 'jeton' => $jetonCockpit]);
ok('Marketing, Social, Landing enregistrés', $rm[0] === 200 && $rs[0] === 200 && $rl[0] === 200, $rm[2] . $rs[2] . $rl[2]);
$journal = fn(string $f) => is_file($f) ? array_map(fn($l) => json_decode($l, true), file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) : [];
$tm = $tester((int) $rm[1]['id']);
$uris = array_column($journal("$tmp/social.json.jsonl"), 'uri');
ok('Marketing : GET /session refusé n\'est pas une erreur, GET /catalogue-charter/checks rend 200', ($tm['ok'] ?? null) === true
    && in_array('/api/v1/marketing/session', $uris, true) && in_array('/api/v1/marketing/catalogue-charter/checks', $uris, true), json_encode($tm) . json_encode($uris));
ok('Social : GET /state', ($tester((int) $rs[1]['id'])['ok'] ?? null) === true && in_array('/api/v1/social/state', array_column($journal("$tmp/social.json.jsonl"), 'uri'), true));
ok('Landing : lp_api.php?r=all', ($tester((int) $rl[1]['id'])['ok'] ?? null) === true
    && in_array('/landing/lp_api.php?r=all', array_column($journal("$tmp/cockpit.jsonl"), 'uri'), true), json_encode(array_slice(array_column($journal("$tmp/cockpit.jsonl"), 'uri'), -3)));
ok('le cockpit : GET /stores, avec le jeton de Trooper', in_array('/consulant_bo/api/cockpit/stores', array_column($journal("$tmp/cockpit.jsonl"), 'uri'), true));
$enr(['id' => (int) $rs[1]['id'], 'type' => 'social', 'nom' => 'Social', 'url' => "http://127.0.0.1:$pf/api/v1/social", 'config' => ['ds_url' => "http://127.0.0.1:$pf/"], 'jeton' => 'jeton-faux-0123456789abcdef']);
$ts = $tester((int) $rs[1]['id']);
ok('un jeton refusé : pas ok, « clé refusée (401) », sans le jeton', ($ts['ok'] ?? null) === false && ($ts['message'] ?? '') === 'clé refusée (401)' && !str_contains(json_encode($ts), 'jeton-faux'), json_encode($ts));
ok('… gardé comme dernier essai', ($vue('social')['essai']['ok'] ?? null) === false && ($vue('social')['essai']['message'] ?? '') === 'clé refusée (401)');
$tb = $admin(['op' => 'connexion_tester', 'id' => (int) $rs[1]['id'], 'brouillon' => ['type' => 'social', 'url' => "http://127.0.0.1:$pf/api/v1/social", 'config' => ['ds_url' => "http://127.0.0.1:$pf/"], 'jeton' => TR_TEST_JETON]]);
ok('essayer la saisie (« Tester » de la fenêtre) : rien d\'enregistré, ni jeton ni dernier essai', ($tb[1]['ok'] ?? null) === true
    && (tr_connexion('social')['jeton'] ?? '') === 'jeton-faux-0123456789abcdef' && ($vue('social')['essai']['ok'] ?? null) === false, $tb[2]);
$tb2 = $admin(['op' => 'connexion_tester', 'id' => $idCockpit, 'brouillon' => ['type' => 'cockpit', 'url' => "http://127.0.0.1:$pk/consulant_bo/api/cockpit", 'config' => [], 'jeton' => '']]);
ok('… un jeton vide dans la saisie : celui de la connexion', ($tb2[1]['ok'] ?? null) === true, $tb2[2]);
ok('… une adresse refusée dans la saisie : 400, rien d\'essayé', $admin(['op' => 'connexion_tester', 'brouillon' => ['type' => 'cockpit', 'url' => 'http://exemple.com/api']])[0] === 400);
$enr(['id' => (int) $rs[1]['id'], 'type' => 'social', 'nom' => 'Social', 'url' => "http://127.0.0.1:$pf/api/v1/social", 'config' => ['ds_url' => "http://127.0.0.1:$pf/"], 'jeton' => TR_TEST_JETON]);
ok('une nouvelle clé : le dernier essai s\'efface (jamais essayé)', array_key_exists('essai', $vue('social') ?? []) && $vue('social')['essai'] === null);

echo "GitHub : comptes, dépôts, jetons séparés par des virgules (facultatifs)\n";
$gh = $lignes(1, 'github')[0];
$depots = [['nom' => 'exemple/outil', 'prive' => false], ['nom' => 'autre-compte/site', 'prive' => true]];
$rg0 = $enr(['id' => (int) $gh['id'], 'type' => 'github', 'nom' => 'GitHub', 'url' => "http://127.0.0.1:$pf/github", 'config' => ['depots' => $depots], 'jeton' => '']);
ok('une adresse sur un autre serveur, le jeton vide : 400, les jetons ne la suivent pas sans être ressaisis', $rg0[0] === 400
    && $lignes(1, 'github')[0]['url'] === 'https://api.github.com' && tr_jetons_github() === [$ghBon1, $ghBon2], $rg0[2]);
$ghVus = fn() => $journal("$tmp/github.jsonl");
$n0 = count($ghVus());
$tb3 = $admin(['op' => 'connexion_tester', 'id' => (int) $gh['id'], 'brouillon' => ['type' => 'github', 'url' => "http://127.0.0.1:$pf/github", 'jeton' => '']]);
$vus = array_slice($ghVus(), $n0);
ok('… ni dans un essai de la saisie : essayé sans jeton, le faux GitHub n\'a vu que /rate_limit, sans en-tête Authorization', ($tb3[1]['ok'] ?? null) === true
    && array_column($vus, 'route') === ['/rate_limit'] && array_column($vus, 'autorisation') === [''], $tb3[2] . ' ' . json_encode(array_column($vus, 'route')));
$rg = $enr(['id' => (int) $gh['id'], 'type' => 'github', 'nom' => 'GitHub', 'url' => "http://127.0.0.1:$pf/github", 'config' => ['comptes' => ['exemple', 'autre-compte'], 'depots' => $depots], 'jeton' => "$ghBon1,$ghBon2"]);
ok('enregistrée, ses jetons ressaisis', $rg[0] === 200 && tr_jetons_github() === [$ghBon1, $ghBon2] && tr_depots_connus_regles() === $depots
    && tr_depots_comptes() === ['exemple', 'autre-compte'], $rg[2]);
$rg1 = $enr(['id' => (int) $gh['id'], 'type' => 'github', 'nom' => 'GitHub', 'url' => "http://127.0.0.1:$pf/github", 'config' => ['comptes' => ['exemple', 'autre-compte'], 'depots' => $depots], 'jeton' => '']);
ok('… le même serveur, le jeton vide : les deux jetons gardés', $rg1[0] === 200 && tr_jetons_github() === [$ghBon1, $ghBon2], $rg1[2]);
ok('la liste : ses comptes et ses dépôts, la fin du dernier jeton', ($vue('github')['config']['comptes'] ?? null) === ['exemple', 'autre-compte']
    && count($vue('github')['config']['depots'] ?? []) === 2 && ($vue('github')['fin'] ?? '') === '••••2222', json_encode($vue('github')));
$n0 = count($ghVus());
ok('tester : GET /user par jeton, tous acceptés (le faux GitHub a reçu chaque jeton en Bearer)', ($tester((int) $gh['id'])['ok'] ?? null) === true
    && array_slice($ghVus(), $n0) === [['route' => '/user', 'autorisation' => "Bearer $ghBon1"], ['route' => '/user', 'autorisation' => "Bearer $ghBon2"]]);
$enr(['id' => (int) $gh['id'], 'type' => 'github', 'nom' => 'GitHub', 'url' => "http://127.0.0.1:$pf/github", 'config' => ['comptes' => ['exemple'], 'depots' => $depots], 'jeton' => "$ghBon1, $ghMauvais"]);
$tg = $tester((int) $gh['id']);
ok('… un des jetons refusé : « jeton 2 : clé refusée (401) »', ($tg['ok'] ?? null) === false && ($tg['message'] ?? '') === 'jeton 2 : clé refusée (401)'
    && tr_jetons_github() === [$ghBon1, $ghMauvais], json_encode($tg));
$avantGh = $lignes(1, 'github');
$refus = [];
foreach ([['jeton' => 'pas-un-jeton'], ['jeton' => "$ghBon1,pas-un-jeton"], ['config' => ['depots' => [['nom' => 'pas-un-depot', 'prive' => false]]]],
    ['config' => ['depots' => [['nom' => 'exemple/outil', 'prive' => 'peut-être']]]], ['config' => ['comptes' => ['pas un compte']]], ['config' => ['inconnu' => 'x']],
    ['url' => 'http://exemple.com/github']] as $k => $mauvais) {
    $x = $enr($mauvais + ['id' => (int) $gh['id'], 'type' => 'github', 'nom' => 'GitHub', 'url' => "http://127.0.0.1:$pf/github", 'config' => ['depots' => $depots]]);
    if ($x[0] !== 400 || trim((string) ($x[1]['erreur'] ?? '')) === '' || str_contains($x[2], 'pas-un-jeton')) $refus[] = "$k → {$x[0]} {$x[2]}";
}
ok('une forme fausse (jeton, dépôt, compte, réglage inconnu, adresse) : 400, un message clair, sans le jeton, rien de changé', !$refus && $lignes(1, 'github') === $avantGh, implode(' | ', $refus));
$rg2 = $enr(['type' => 'github', 'nom' => 'Nos dépôts', 'url' => "http://127.0.0.1:$pf/github", 'config' => ['depots' => $depots]]);
ok('une seule connexion GitHub : sans numéro, la même ligne', $rg2[0] === 200 && count($lignes(1, 'github')) === 1 && $rg2[1]['id'] === (int) $gh['id']);
$roue('github.vider', '');
ok('sans jeton (dépôts publics seulement) : l\'essai lit /rate_limit, ok', tr_jetons_github() === [] && ($vue('github')['secret_pose'] ?? true) === false
    && ($tester((int) $gh['id'])['ok'] ?? null) === true);

echo "SMSAPI : expéditeur, pays, jeton\n";
$sm = $lignes(1, 'smsapi')[0];
$rsm = $enr(['id' => (int) $sm['id'], 'type' => 'smsapi', 'nom' => 'SMSAPI', 'url' => "http://127.0.0.1:$pf/smsapi", 'config' => ['expediteur' => 'OlaFlora', 'pays' => '32'], 'jeton' => $smsJeton]);
ok('enregistrée (une autre adresse, le jeton ressaisi) ; tester : GET /profile', $rsm[0] === 200 && tr_cle_sms()[0] === $smsJeton && tr_sms_expediteur() === 'OlaFlora'
    && ($tester((int) $sm['id'])['ok'] ?? null) === true, $rsm[2]);
ok('la liste : l\'expéditeur, ••••7890', ($vue('smsapi')['config']['expediteur'] ?? '') === 'OlaFlora' && ($vue('smsapi')['fin'] ?? '') === '••••7890');
$refus = [];
foreach ([['jeton' => 'court'], ['config' => ['expediteur' => 'Un expéditeur trop long']], ['config' => ['pays' => '0032']]] as $k => $mauvais) {
    $x = $enr($mauvais + ['id' => (int) $sm['id'], 'type' => 'smsapi', 'nom' => 'SMSAPI', 'url' => "http://127.0.0.1:$pf/smsapi"]);
    if ($x[0] !== 400 || trim((string) ($x[1]['erreur'] ?? '')) === '') $refus[] = "$k → {$x[0]} {$x[2]}";
}
ok('un jeton trop court, un expéditeur trop long, un pays faux : 400', !$refus && tr_cle_sms()[0] === $smsJeton, implode(' | ', $refus));
ok('… le refus du jeton nomme SMSAPI', str_contains((string) ($enr(['id' => (int) $sm['id'], 'type' => 'smsapi', 'nom' => 'SMSAPI', 'url' => "http://127.0.0.1:$pf/smsapi", 'jeton' => 'court'])[1]['erreur'] ?? ''), 'SMSAPI'));
$enr(['id' => (int) $sm['id'], 'type' => 'smsapi', 'nom' => 'SMSAPI', 'url' => "http://127.0.0.1:$pf/smsapi", 'config' => ['expediteur' => 'OlaFlora', 'pays' => '32'], 'jeton' => 'sms-jeton-refuse-0123456789']);
ok('un jeton refusé par SMSAPI (erreur 101) : « clé refusée (401) »', ($tester((int) $sm['id'])['message'] ?? '') === 'clé refusée (401)');
$enr(['id' => (int) $sm['id'], 'type' => 'smsapi', 'nom' => 'SMSAPI', 'url' => "http://127.0.0.1:$pf/smsapi", 'config' => ['expediteur' => 'OlaFlora', 'pays' => '32'], 'jeton' => $smsJeton]);

echo "Les API saisies à la main (manuelle) : plusieurs par client (l'assistant « Ajouter une API » : tests/api_manuelle.php)\n";
// Depuis la Task 3, une API saisie se branche avec sa description (ici, le fichier déposé), une clé et ses opérations permises.
$descr = json_encode(['openapi' => '3.0.3', 'info' => ['title' => 'Caisse', 'version' => '1'], 'paths' => [
    '/ventes/{id}' => ['get' => ['operationId' => 'lireVente', 'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]]]],
    '/notes' => ['post' => ['operationId' => 'creerNote']]]]);
$api = fn(array $c) => $enr($c + ['type' => 'manuelle', 'swagger_texte' => $descr, 'config' => ['auth' => ['type' => 'bearer'], 'permises' => ['lireVente', 'creerNote']]]);
$ra = $api(['nom' => 'Caisse Nova', 'url' => "http://127.0.0.1:$pf/v1", 'jeton' => 'cle-caisse-nova-0123456789']);
$rb = $api(['nom' => 'Planning Pro', 'url' => "http://127.0.0.1:$pf/v2", 'jeton' => 'cle-planning-pro-0123456789']);
$rc = $api(['nom' => 'Caisse Nova', 'url' => "http://127.0.0.1:$pf/v3", 'jeton' => 'cle-caisse-nova-0123456789']);
$rd = $api(['id' => (int) ($ra[1]['id'] ?? 0), 'nom' => 'Caisse Nova', 'url' => "http://127.0.0.1:$pf/v2"]);
ok('deux API, chacune sous son nom ; le nom d\'une autre : 400 ; modifiée par son numéro (la clé gardée) : la même ligne', $ra[0] === 200 && $rb[0] === 200
    && $rc[0] === 400 && $rd[0] === 200 && count($lignes(1, 'manuelle')) === 2 && $rd[1]['id'] === $ra[1]['id'] && $lignes(1, 'manuelle')[0]['url'] === "http://127.0.0.1:$pf/v2",
    $ra[2] . $rb[2] . $rc[2] . $rd[2]);
ok('… sans nom : 400', $api(['nom' => ' ', 'url' => "http://127.0.0.1:$pf/v1", 'jeton' => 'cle-caisse-nova-0123456789'])[0] === 400);
ok('… à une adresse introuvable, ou sans sa description : 400, rien d\'écrit', $api(['nom' => 'Ailleurs', 'url' => 'https://api.caisse-nova.example/v1', 'jeton' => 'cle-caisse-nova-0123456789'])[0] === 400
    && $enr(['type' => 'manuelle', 'nom' => 'Ailleurs', 'url' => "http://127.0.0.1:$pf/v1", 'jeton' => 'cle-caisse-nova-0123456789', 'config' => ['auth' => ['type' => 'bearer'], 'permises' => ['lireVente']]])[0] === 400
    && count($lignes(1, 'manuelle')) === 2);
$tmn = $tester((int) $ra[1]['id']);
ok('tester : rien à essayer sans paramètre (pas encore d\'opération permise)', ($tmn['ok'] ?? null) === false && ($tmn['message'] ?? '') === 'rien à essayer sans paramètre', json_encode($tmn));
ok('tr_connexion_tester, directement : la même forme', tr_connexion_tester((int) $ra[1]['id']) === ['ok' => false, 'message' => 'rien à essayer sans paramètre']
    && tr_connexion_tester($idCockpit) === ['ok' => true, 'message' => 'réussi']);
ok('un type inconnu : 400', $enr(['type' => 'ftp', 'nom' => 'FTP', 'url' => 'https://ftp.example'])[0] === 400);
ok('TF Buddy refusé dit pourquoi : « Arrive avec le protocole TF Buddy », et rien d\'écrit', str_contains((string) ($enr(['type' => 'tfbuddy', 'nom' => 'TF Buddy', 'url' => 'https://x.example'])[1]['erreur'] ?? ''), 'Arrive avec le protocole TF Buddy')
    && $lignes(1, 'tfbuddy') === []);

echo "Le dirigeant seul ; chacun ses connexions\n";
$codes = array_map(fn($op) => $adminFranchise($op)[0], [['op' => 'connexions'], ['op' => 'connexion_enregistrer', 'type' => 'marketing', 'nom' => 'M', 'url' => 'https://m.example'],
    ['op' => 'connexion_tester', 'id' => $idCockpit], ['op' => 'connexion_retirer', 'id' => $idCockpit]]);
ok('un franchisé : 403 pour chaque opération, rien de changé', $codes === [403, 403, 403, 403] && count($lignes(1, 'marketing')) === 1 && (int) $lignes(1, 'cockpit')[0]['actif'] === 1, json_encode($codes));
$id2sms = (int) $lignes($id2, 'smsapi')[0]['id'];
$codes = [$admin(['op' => 'connexion_tester', 'id' => $id2sms])[0], $admin(['op' => 'connexion_retirer', 'id' => $id2sms])[0],
    $admin(['op' => 'connexion_enregistrer', 'id' => $id2sms, 'type' => 'smsapi', 'nom' => 'SMSAPI', 'url' => 'https://api.smsapi.com', 'jeton' => 'cle-volee-0123456789abcdefgh'])[0]];
ok('la connexion d\'un autre client : 404 (tester, retirer, enregistrer), rien de changé', $codes === [404, 404, 404] && (int) $lignes($id2, 'smsapi')[0]['actif'] === 1
    && tr_dechiffrer((string) $lignes($id2, 'smsapi')[0]['secret']) === 'cle-de-la-connexion-du-client-2-0123', json_encode($codes));
$l2 = $admin2(['op' => 'connexions'])[1]['connexions'] ?? [];
ok('le dirigeant du client 2 ne voit que les siennes', array_column($l2, 'type') === ['smsapi'] && ($l2[0]['fin'] ?? '') === '••••0123', json_encode($l2));
$exploitant = tr_exploitant_ajouter('+32470009978', 'Exploitant essai');
tr_support_ouvrir($exploitant, $id2);
$cookieSupport = 'troop_s=' . $_COOKIE[TR_COOKIE_TROOP];
unset($_COOKIE[TR_COOKIE_TROOP]);
tr_client_fixer(1);
$lu = $requete('GET', '/api/admin.php?op=connexions', null, $cookieSupport);
$codes = [$lu[0], $requete('POST', '/api/admin.php', ['op' => 'connexion_tester', 'id' => $id2sms], $cookieSupport)[0], $requete('POST', '/api/admin.php', ['op' => 'connexion_retirer', 'id' => $id2sms], $cookieSupport)[0]];
ok('l\'accès support : il lit la liste ; tester, retirer : 403', $codes === [200, 403, 403] && ($lu[1]['connexions'][0]['type'] ?? '') === 'smsapi' && (int) $lignes($id2, 'smsapi')[0]['actif'] === 1, json_encode($codes));

echo "Retirer : la connexion s'éteint, ses actions en attente échouent (« connexion retirée »)\n";
$q = tr_inserer('ai_tro_questions', ['texte' => 'envoie un SMS à Halle', 'statut' => 'attente', 'personne_id' => $pdg(1), 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$aSms = tr_inserer('ai_tro_actions', ['question_id' => $q, 'genre' => 'sms', 'titre' => 'SMS', 'params' => json_encode(['numero' => '+32470000001', 'message' => 'Bonjour']), 'statut' => 'attente', 'personne_id' => $pdg(1), 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$q2 = tr_inserer('ai_tro_questions', ['texte' => 'lance une analyse', 'statut' => 'attente', 'personne_id' => $pdg(1), 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$aAudit = tr_inserer('ai_tro_actions', ['question_id' => $q2, 'genre' => 'audit', 'titre' => 'Analyse', 'params' => '{}', 'statut' => 'attente', 'personne_id' => $pdg(1), 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$aSms2 = tr_inserer_brut('ai_tro_actions', ['client_id' => $id2, 'genre' => 'sms', 'titre' => 'SMS', 'params' => '{}', 'statut' => 'attente', 'personne_id' => $pdg($id2), 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$rr = $admin(['op' => 'connexion_retirer', 'id' => (int) $sm['id']]);
$action = fn(int $id) => tr_un_brut('SELECT statut, resultat FROM ai_tro_actions WHERE id = ?', [$id]);
ok('retirée : 200, plus dans la liste, plus de clé SMSAPI pour Troop', $rr[0] === 200 && $vue('smsapi') === null && tr_cle_sms() === ['', ''] && tr_connexion('smsapi') === null, $rr[2]);
ok('… actif = 0, son secret effacé', (int) $lignes(1, 'smsapi')[0]['actif'] === 0 && ($lignes(1, 'smsapi')[0]['secret'] ?? null) === null);
ok('… le SMS en attente : en échec, « connexion retirée » ; sa question répondue', $action($aSms) === ['statut' => 'erreur', 'resultat' => 'connexion retirée']
    && tr_val_brut('SELECT statut FROM ai_tro_questions WHERE id = ?', [$q]) === 'repondu', json_encode($action($aSms)));
ok('… les autres actions restent (une analyse, le SMS du client 2)', $action($aAudit)['statut'] === 'attente' && $action($aSms2)['statut'] === 'attente'
    && tr_val_brut('SELECT statut FROM ai_tro_questions WHERE id = ?', [$q2]) === 'attente');
ok('… le compte des actions échouées', ($rr[1]['actions'] ?? null) === 1, $rr[2]);
$rp = $requete('POST', '/api/questions.php', ['op' => 'confirmer', 'id' => $aSms], $cookiePdg);
ok('… le SMS ne peut plus être confirmé', $rp[0] === 404 && !is_file("$tmp/sms.jsonl"), $rp[2]);
$rg3 = $admin(['op' => 'connexion_retirer', 'id' => (int) $gh['id']]);
ok('GitHub retiré : plus de dépôts connus ni de jetons', $rg3[0] === 200 && tr_depots_connus_regles() === [] && tr_jetons_github() === []);

echo "La roue de l'appli écrit dans les connexions (ce qu'elle montre ne change pas)\n";
[$c1] = $roue('sms.smsapi_cle', $smsJeton);
[$c2] = $roue('sms.expediteur', 'Troop');
[$c3] = $roue('sms.pays', '33');
[$ce, $je] = $requete('GET', '/api/etat.php', null, $cookiePdg);
ok('le jeton SMSAPI, l\'expéditeur et le pays : la connexion smsapi revient, active, rien dans les réglages', [$c1, $c2, $c3] === [200, 200, 200]
    && tr_cle_sms()[0] === $smsJeton && tr_sms_expediteur() === 'Troop' && count($lignes(1, 'smsapi')) === 1 && (int) $lignes(1, 'smsapi')[0]['actif'] === 1
    && tr_reglage('sms.smsapi_cle') === null && tr_reglage('sms.expediteur') === null && tr_reglage('sms.pays') === null, json_encode([$c1, $c2, $c3]));
ok('… la roue voit la même chose qu\'avant (réglé, la fin, l\'expéditeur)', $ce === 200 && ($je['sms'] ?? null) === ['cle' => true, 'source' => 'réglage de Troop', 'fin' => '••••7890', 'expediteur' => 'Troop'], json_encode($je['sms'] ?? null));
[$c4] = $roue('github.jeton', $ghBon1);
[$c5] = $roue('github.jeton', $ghBon2);
[$c6] = $roue('github.jeton', $ghBon1);
ok('github.jeton : ajouté à la connexion github (sans doublon), active', [$c4, $c5, $c6] === [200, 200, 200] && tr_jetons_github() === [$ghBon1, $ghBon2]
    && (int) $lignes(1, 'github')[0]['actif'] === 1 && tr_reglage('github.jetons') === null);
[$c7] = $roue('depots.connus', json_encode([['nom' => 'exemple/neuf', 'prive' => false]]));
[$c8, $j8] = $roue('depots.connus', [['nom' => 'pas-un-depot', 'prive' => false]]);
ok('depots.connus : config.depots de la connexion github ; une forme fausse : 400, rien d\'écrit', $c7 === 200 && tr_depots_connus_regles() === [['nom' => 'exemple/neuf', 'prive' => false]]
    && $c8 === 400 && trim((string) ($j8['erreur'] ?? '')) !== '' && tr_reglage('depots.connus') === null && tr_depots_connus_regles() === [['nom' => 'exemple/neuf', 'prive' => false]]);
ok('… etat.php compte les jetons GitHub', ($requete('GET', '/api/etat.php', null, $cookiePdg)[1]['jetons_github'] ?? null) === 2);
[$c9] = $roue('github.vider', '');
ok('github.vider : les jetons oubliés, la connexion et ses dépôts restent', $c9 === 200 && tr_jetons_github() === [] && tr_depots_connus_regles() === [['nom' => 'exemple/neuf', 'prive' => false]]);
ok('… un jeton GitHub mal formé, une clé SMSAPI courte : 400', $roue('github.jeton', 'pas-un-jeton')[0] === 400 && $roue('sms.smsapi_cle', 'court')[0] === 400 && tr_cle_sms()[0] === $smsJeton);
ok('rien en clair dans la base', !preg_match('/ghp_bon|sms-test-jeton|cle-planning|aaaaaaaaaa/', json_encode(tr_tous_brut('SELECT * FROM ai_tro_connexions')) . json_encode(tr_tous_brut('SELECT * FROM ai_tro_reglages'))));

/** Un outil de l'exploitant (bin/<script>) : [code de sortie, sortie et erreurs]. Le jeton sur l'entrée standard. */
$cli = function (string $script, array $args, string $entree = '') use ($racine): array {
    $p = proc_open(array_merge([PHP_BINARY, "$racine/bin/$script"], $args), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tu);
    fwrite($tu[0], $entree); fclose($tu[0]);
    $o = stream_get_contents($tu[1]) . stream_get_contents($tu[2]); fclose($tu[1]); fclose($tu[2]);
    return [proc_close($p), $o];
};
$erreur = fn(array $r) => (string) ($r[1]['erreur'] ?? '');

echo "Les adresses locales ou privées : refusées à l'enregistrement et à l'essai (F1-2)\n";
$privees = ['127.0.0.1', '127.8.9.10', '10.1.2.3', '172.16.0.1', '172.31.255.255', '192.168.1.1', '169.254.169.254', '169.254.1.1', '100.64.0.1',
    '100.127.255.255', '0.0.0.0', '255.255.255.255', '224.0.0.1', '198.18.0.1', '::1', '::', 'fe80::1', 'fc00::1', 'fd12:3456::1', '::ffff:127.0.0.1',
    '::ffff:10.0.0.1', '::ffff:7f00:1', '::127.0.0.1', '::ffff:0:a00:1', '64:ff9b::a00:1', '2002:7f00:1::1', '[::1]', '127.1', '2130706433', 'pas une adresse', ''];
$publiques = ['8.8.8.8', '1.1.1.1', '140.82.114.5', '100.128.0.1', '100.63.255.255', '172.32.0.1', '2606:4700:4700::1111', '::ffff:8.8.8.8', '2002:808:808::1'];
$admises = array_values(array_filter($privees, fn($ip) => tr_ip_publique($ip)));
$rejetees = array_values(array_filter($publiques, fn($ip) => !tr_ip_publique($ip)));
ok('tr_ip_publique : boucle locale, privé, lien local, métadonnées, CGNAT, local unique, non spécifiée, formes IPv6 qui portent une IPv4 : refusés ; Internet admis',
    $admises === [] && $rejetees === [], json_encode([$admises, $rejetees]));
ok('la résolution (A et AAAA ; getaddrinfo, ou son repli sans l\'extension sockets) : localhost et 2130706433 mènent à 127.0.0.1',
    in_array('127.0.0.1', tr_hote_adresses('localhost'), true) && in_array('127.0.0.1', tr_hote_adresses('localhost', true), true)
    && tr_hote_adresses('2130706433') === ['127.0.0.1'] && tr_hote_adresses('2130706433', true) === ['127.0.0.1'] && tr_hote_adresses('nulle-part.invalid') === [],
    json_encode([tr_hote_adresses('localhost'), tr_hote_adresses('localhost', true), tr_hote_adresses('2130706433', true)]));
ok('… tr_hote_public : un nom qui mène à la boucle locale, refusé ; 127.0.0.1, admis par le drapeau des tests ; un nom introuvable ne mène nulle part',
    !tr_hote_public('localhost') && !tr_hote_public('2130706433') && tr_hote_public('127.0.0.1') && tr_hote_public('nulle-part.invalid'));
$idM = (int) $rm[1]['id'];
$avantM = $lignes(1, 'marketing');
$refus = [];
foreach (['https://localhost/api/v1/marketing', 'https://LOCALHOST:8443/api', 'https://10.1.2.3/api', 'https://[::1]/api', 'https://169.254.169.254/latest',
    'https://[::ffff:127.0.0.1]/api', 'https://100.64.0.1/api', 'https://2130706433/api', 'https://0x7f.1/api', 'https://127.1/api', 'https://017700000001/api'] as $u) {
    $x = $enr(['id' => $idM, 'type' => 'marketing', 'nom' => 'Marketing', 'url' => $u, 'jeton' => TR_TEST_JETON]);
    if ($x[0] !== 400 || !str_contains($erreur($x), 'locale ou privée')) $refus[] = "$u → {$x[0]} {$x[2]}";
}
ok('l\'écran : un nom qui mène à 127.0.0.1, une adresse IP locale, privée, de lien local, CGNAT, mappée ou abrégée : 400, « locale ou privée », rien de changé',
    !$refus && $lignes(1, 'marketing') === $avantM, implode(' | ', $refus));
$x1 = $enr(['id' => $idM, 'type' => 'marketing', 'nom' => 'Marketing', 'url' => 'https://localhost./api', 'jeton' => TR_TEST_JETON]);
$x2 = $enr(['id' => $idM, 'type' => 'marketing', 'nom' => 'Marketing', 'url' => 'https://exämple.com/api', 'jeton' => TR_TEST_JETON]);
ok('… un nom écrit autrement que le DNS ne le lit (point final, lettres accentuées : xn--…) : 400', $x1[0] === 400 && $x2[0] === 400 && $lignes(1, 'marketing') === $avantM, $x1[2] . $x2[2]);
$x = $enr(['id' => (int) $rs[1]['id'], 'type' => 'social', 'nom' => 'Social', 'url' => "http://127.0.0.1:$pf/api/v1/social", 'config' => ['ds_url' => 'https://localhost/ds/'], 'jeton' => TR_TEST_JETON]);
ok('… une adresse de la config (ds_url) de même', $x[0] === 400 && str_contains($erreur($x), 'locale ou privée'), $x[2]);
$x = $enr(['type' => 'manuelle', 'nom' => 'Interne', 'url' => 'https://localhost/api']);
ok('… une API saisie à la main de même, rien d\'écrit', $x[0] === 400 && !in_array('Interne', array_column($lignes(1, 'manuelle'), 'nom'), true), $x[2]);
$xa = $admin(['op' => 'connexion_tester', 'id' => $idM, 'brouillon' => ['type' => 'marketing', 'url' => 'https://localhost/api/v1/marketing', 'jeton' => '']]);
$xb = $admin(['op' => 'connexion_tester', 'brouillon' => ['type' => 'marketing', 'url' => 'https://169.254.169.254/latest', 'jeton' => TR_TEST_JETON]]);
ok('« Tester » une saisie : refusée de même (400, « locale ou privée »), rien d\'essayé', $xa[0] === 400 && $xb[0] === 400
    && str_contains($erreur($xa), 'locale ou privée') && str_contains($erreur($xb), 'locale ou privée'), $xa[2] . $xb[2]);
tr_q_brut('UPDATE ai_tro_connexions SET url = ? WHERE id = ?', ['https://localhost/api/v1/marketing', $idM]);
$tx = $tester($idM);
ok('« Tester » une connexion dont le nom mène à 127.0.0.1 (modifiée en base) : vérifié à l\'essai, « adresse refusée »', ($tx['ok'] ?? null) === false
    && ($tx['message'] ?? '') === 'adresse refusée', json_encode($tx));
tr_q_brut('UPDATE ai_tro_connexions SET url = ? WHERE id = ?', ["http://127.0.0.1:$pf/api/v1/marketing", $idM]);
$leve = function (callable $f): string { try { $f(); return ''; } catch (InvalidArgumentException $e) { return $e->getMessage(); } };
ok('l\'adresse de l\'ERP (la roue côté serveur, client-reglage) : de même', str_contains($leve(fn() => tr_reglage_client_poser('erp.url', 'https://localhost/api/v1', true)), 'locale ou privée')
    && tr_reglage('erp.url') === null);
[$cc, $oc] = $cli('connexion.php', ['--client=client-1', 'ecrire', 'manuelle', 'https://localhost/api', 'nom=Interne'], "\n");
[$ce, $oe] = $cli('connexion.php', ['--client=client-1', 'erp', 'https://10.1.2.3/api/v1']);
ok('bin/connexion.php (ecrire, erp) : refusé, code 1, rien d\'écrit', $cc === 1 && $ce === 1 && str_contains($oc, 'locale ou privée') && str_contains($oe, 'locale ou privée')
    && !in_array('Interne', array_column($lignes(1, 'manuelle'), 'nom'), true) && tr_reglage('erp.url') === null, "$oc / $oe");

echo "Les adresses de GitHub et de SMSAPI : fixées par le serveur (F1-1)\n";
$ghL = $lignes(1, 'github')[0];
$admin(['op' => 'connexion_retirer', 'id' => (int) $ghL['id']]);
$xe = $enr(['type' => 'github', 'nom' => 'GitHub', 'url' => 'https://evil.example', 'jeton' => '']);
$ghApres = $lignes(1, 'github')[0];
ok('le scénario de la revue : GitHub retiré, puis ajouté à https://evil.example sans jeton : 400, la ligne reste retirée, à son adresse',
    $xe[0] === 400 && str_contains($erreur($xe), 'https://api.github.com') && (int) $ghApres['actif'] === 0 && $ghApres['url'] === $ghL['url'], $xe[2]);
$refus = [];
foreach (['github' => ['https://api.github.com.evil.example', 'https://api.github.com:8443', 'https://api.github.com/autre', 'http://api.github.com', 'https://github.exemple.com/api/v3'],
    'smsapi' => ['https://evil.example', 'https://api.smsapi.com.evil.example', 'https://api.smsapi.com/autre', 'https://api.smsapi.io']] as $type => $adresses)
    foreach ($adresses as $u) {
        $x = $enr(['type' => $type, 'nom' => TR_CONNEXION_DEFAUTS[$type][0], 'url' => $u, 'jeton' => $type === 'github' ? $ghBon1 : $smsJeton]);
        if ($x[0] !== 400 || !str_contains($erreur($x), $type === 'github' ? 'https://api.github.com' : 'https://api.smsapi.com')) $refus[] = "$type $u → {$x[0]} {$x[2]}";
    }
ok('l\'écran : toute autre adresse (GitHub Enterprise compris) : 400, l\'adresse permise dite', !$refus, implode(' | ', $refus));
$xt = $admin(['op' => 'connexion_tester', 'brouillon' => ['type' => 'github', 'url' => 'https://evil.example', 'jeton' => $ghBon1]]);
$xs = $admin(['op' => 'connexion_tester', 'brouillon' => ['type' => 'smsapi', 'url' => 'https://evil.example', 'jeton' => $smsJeton]]);
ok('« Tester » une saisie GitHub ou SMSAPI ailleurs : 400', $xt[0] === 400 && $xs[0] === 400 && str_contains($erreur($xt), 'https://api.github.com'), $xt[2] . $xs[2]);
[$cc, $oc] = $cli('connexion.php', ['--client=client-1', 'ecrire', 'github', 'https://evil.example'], "$ghBon1\n");
ok('bin/connexion.php : GitHub ailleurs refusé (code 1), rien d\'écrit', $cc === 1 && str_contains($oc, 'https://api.github.com') && $lignes(1, 'github')[0]['url'] === $ghL['url'], $oc);
$xg = $enr(['type' => 'github', 'nom' => 'GitHub', 'url' => 'https://api.github.com/', 'jeton' => $ghBon1]);
$xp = $enr(['type' => 'smsapi', 'nom' => 'SMSAPI', 'url' => 'https://api.smsapi.pl', 'jeton' => $smsJeton]);
ok('les adresses permises : https://api.github.com, https://api.smsapi.pl (une plateforme de SMSAPI)', $xg[0] === 200 && $xp[0] === 200
    && $lignes(1, 'github')[0]['url'] === 'https://api.github.com' && $lignes(1, 'smsapi')[0]['url'] === 'https://api.smsapi.pl', $xg[2] . $xp[2]);
tr_q_brut("UPDATE ai_tro_connexions SET url = 'https://evil.example' WHERE client_id = 1 AND type IN ('github', 'smsapi')");
ok('une adresse d\'ailleurs posée en base (hors de l\'outil) : la connexion compte comme absente, rien ne part vers elle',
    tr_connexion('github') === null && tr_gh_base() === 'https://api.github.com' && tr_connexion('smsapi') === null
    && !in_array('https://evil.example', tr_sms_plateformes(), true), json_encode(tr_sms_plateformes()));
[$cr] = $roue('github.jeton', $ghBon2);
ok('… la roue : le jeton GitHub collé va à https://api.github.com, jamais à l\'adresse d\'ailleurs', $cr === 200 && $lignes(1, 'github')[0]['url'] === 'https://api.github.com'
    && tr_gh_base() === 'https://api.github.com' && tr_jetons_github() === [$ghBon2]);
[$cp, $op] = $cli('plateforme.php', ['client-reglage', 'client-1', 'sms.smsapi_cle'], "$smsJeton\n");
ok('… bin/plateforme.php client-reglage : la clé SMSAPI va à une plateforme de SMSAPI, jamais à l\'adresse d\'ailleurs', $cp === 0
    && in_array($lignes(1, 'smsapi')[0]['url'], TR_SMS_PLATEFORMES, true) && tr_cle_sms()[0] === $smsJeton, $op);
tr_reglage_ecrire('sms.plateforme', 'https://evil.example');
ok('… et sms.plateforme d\'ailleurs (posé en base) n\'est jamais essayé', !in_array('https://evil.example', tr_sms_plateformes(), true), json_encode(tr_sms_plateformes()));
tr_reglage_ecrire('sms.plateforme', null);

echo "L'écran (admin/index.html, admin.js, admin.css) et ses textes\n";
$lire = fn(string $f) => (string) file_get_contents("$racine/public/$f");
$js = $lire('admin/admin.js'); $html = $lire('admin/index.html'); $css = $lire('admin/admin.css');
$sansCommentaires = fn(string $s) => (string) preg_replace(['#/\*.*?\*/#s', '#(?<![:"\'])//[^\n]*#'], '', $s);
ok('« Connexions » en tête du groupe Troop du rail', preg_match('#<span class="groupe">Troop</span>\s*<button data-s="connexions">Connexions</button>\s*<button data-s="humeurs">#', $html) === 1);
ok('… et dans « Les réglages » de l\'accueil, après « Tous les rapports »', str_contains($js, "['rapports', t('Tous les rapports')], ['connexions', t('Connexions')]"));
ok('… sans la bande des postes (ni dans « Ajouter une API »)', str_contains($js, "\$('#bande-postes').hidden = ['theme', 'accueil', 'bienvenue', 'connexions', 'api'].includes(section)"));
ok('la section et ses fenêtres : le tableau, « Ajouter », « Modifier », TF Buddy grisé', str_contains($js, 'SECTIONS.connexions') && str_contains($js, "t('Que voulez-vous brancher ?')")
    && str_contains($js, "t('Arrive avec le protocole TF Buddy')") && str_contains($js, 'l4-gris') && str_contains($js, "t('vide : on garde l\\'actuel')"));
ok('PDG-2 : Marketing, Social et Landing offerts seulement avec un cockpit ; le cockpit jamais offert', preg_match('/groupe:\s*true/', $js) === 1 && str_contains($js, "a('cockpit')"));
ok('aucune nouvelle tuile à l\'accueil (Task 10)', substr_count($js, 'class="bv-action"') === 2);
ok('les règles de forme : ni tiret cadratin, ni pilule', !str_contains($sansCommentaires($js . $css), "\u{2014}") && !preg_match('/border-radius:\s*(50%|999px|[2-9][0-9]px)/', $sansCommentaires($css)));
exec('php ' . escapeshellarg("$racine/bin/textes.php") . ' --verifier 2>&1', $sortie, $code);
ok('tous les textes traduits (pl, en, nl), les .json à jour', $code === 0, implode("\n", array_slice($sortie, 0, 15)));
ok('les messages d\'essai traduits', tr_t('clé refusée (401)') === 'clé refusée (401)' && is_string((require "$racine/lang/pl.php")['clé refusée (401)'] ?? null)
    && is_string((require "$racine/lang/nl.php")['rien à essayer sans paramètre'] ?? null) && is_string((require "$racine/lang/en.php")['Arrive avec le protocole TF Buddy'] ?? null));

echo "Sans TROOPER_API_HOTES_TEST (la production) : ni http://, ni 127.0.0.1 (F1-2)\n";
putenv('TROOPER_API_HOTES_TEST');
ok('tr_url_permise : http:// et https:// vers 127.0.0.1 refusés ; une connexion enregistrée vers 127.0.0.1 compte comme absente',
    !tr_url_permise("http://127.0.0.1:$pf/x") && !tr_url_permise("https://127.0.0.1:$pf/x") && !tr_hote_public('127.0.0.1')
    && tr_connexion('cockpit') === null && tr_connexion('landing') === null);
ok('… enregistrer, essayer une saisie, poser l\'adresse de l\'ERP : refusés', $leve(fn() => tr_connexion_enregistrer_saisie(['type' => 'landing', 'nom' => 'Site Landing', 'url' => "http://127.0.0.1:$pk/landing"])) !== ''
    && $leve(fn() => tr_connexion_essayer_saisie(['type' => 'landing', 'url' => "https://127.0.0.1:$pk/landing"], null)) !== ''
    && $leve(fn() => tr_reglage_client_poser('erp.url', "http://127.0.0.1:$pk/api/v1", true)) !== '');
[$cc, $oc] = $cli('connexion.php', ['--client=client-1', 'ecrire', 'landing', "http://127.0.0.1:$pk/landing"], "\n");
ok('… bin/connexion.php : refusé (code 1)', $cc === 1, $oc);
tr_test_arreter($site);
tr_test_serveur("$racine/public", $ps, $tmp);
$avantL = $lignes(1, 'landing');
$xa = $admin(['op' => 'connexion_enregistrer', 'type' => 'landing', 'nom' => 'Site Landing', 'url' => "http://127.0.0.1:$pk/landing", 'jeton' => $jetonCockpit]);
$xb = $admin(['op' => 'connexion_tester', 'brouillon' => ['type' => 'landing', 'url' => "http://127.0.0.1:$pk/landing", 'jeton' => $jetonCockpit]]);
$xc = $admin(['op' => 'connexion_tester', 'brouillon' => ['type' => 'github', 'url' => "http://127.0.0.1:$pf/github", 'jeton' => '']]);
ok('… le site sans le drapeau : enregistrer et « Tester » une saisie vers 127.0.0.1 (GitHub compris) : 400, rien de changé',
    $xa[0] === 400 && $xb[0] === 400 && $xc[0] === 400 && $lignes(1, 'landing') === $avantL, $xa[2] . $xb[2] . $xc[2]);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
