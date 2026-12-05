<?php
// ============================================================================
//  Trooper — les API saisies à la main (lot 4 du socle, Task 3 ; src/api_manuelle.php) : le Swagger lu
//  (tr_openapi_lire : OpenAPI 3 et Swagger 2, références $ref locales sur 8 niveaux, « Swagger illisible : … »), le
//  transport (tr_api_cible, tr_api_http : HTTPS, adresses vérifiées, connexion épinglée à l'adresse vérifiée, pas de
//  redirection), l'authentification (tr_api_auth), l'enregistrement (admin.php connexion_enregistrer type manuelle :
//  tout ou rien), l'appel (l'outil api_<id> : une lecture s'exécute, une écriture devient une action « api » confirmée
//  par la personne qui l'a demandée), la clé jamais rendue (masquée à sa valeur exacte), les droits (api:<id> par
//  profil ou par personne, gardés quand l'API est retirée puis rebranchée), Tester et api_essayer, les suggestions
//  (ai_tro_api, noter_api), le compte de Bienvenue et la bibliothèque.
//  Sans réseau : SQLite, vraies pages (php -S). Ports 18909 (la fausse API, tests/faux_api.php), 18910 (le site),
//  18911 (personne n'y répond : une API injoignable).
//      php tests/api_manuelle.php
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

const CLE = 'cle-api-test-0123456789';
$tmp = tr_test_config('api_manuelle');   // le client 1 et son dirigeant, fixé ; TROOPER_API_HOTES_TEST=127.0.0.1
$racine = dirname(__DIR__);
[$pa, $ps, $pmort] = [18909, 18910, 18911];
$journal = "$tmp/api.jsonl";
putenv("FAUX_API_JOURNAL=$journal");
tr_test_serveur(__DIR__ . '/faux_api.php', $pa, $tmp);
tr_test_serveur("$racine/public", $ps, $tmp);
$u = "http://127.0.0.1:$pa";

$dir = (int) tr_dirigeant()['id'];
$cookiePdg = tr_test_session(1, $dir);
$n = 0; $reponses = [];
/** Une requête au site : [code HTTP, JSON (ou null), corps brut]. Chaque corps est gardé : la clé n'y est jamais. */
$requete = function (string $methode, string $chemin, ?array $corps, string $cookie) use ($ps, &$n, &$reponses): array {
    $ch = curl_init("http://127.0.0.1:$ps$chemin");
    $h = ['Accept: application/json', 'X-Forwarded-For: 198.18.9.' . (++$n % 250 + 1)];
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; $h[] = 'X-Trooper: 1'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps)); }
    if ($cookie !== '') $h[] = 'Cookie: ' . $cookie;
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    $reponses[] = $r;
    return [$c, json_decode($r, true), $r];
};
$admin = fn(array $corps) => $requete('POST', '/api/admin.php', $corps, $cookiePdg);
$page = fn() => $requete('GET', '/api/admin.php', null, $cookiePdg);
/** Ce que la fausse API a reçu, dans l'ordre. */
$vus = fn(): array => is_file($journal) ? array_map(fn($l) => json_decode($l, true), file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) : [];
$dernier = fn(): array => ($v = $vus()) ? end($v) : [];
$fauxApiAVu = fn(string $methode, string $chemin = ''): bool => (bool) array_filter($vus(), fn($r) => $r['methode'] === $methode && ($chemin === '' || $r['chemin'] === $chemin));
$combien = fn(string $methode): int => count(array_filter($vus(), fn($r) => $r['methode'] === $methode));
$erreurSwagger = function (string $texte, string $source = ''): string {
    try { tr_openapi_lire($texte, $source); return ''; } catch (InvalidArgumentException $e) { return $e->getMessage(); }
};
$peutCibler = function (string $url): bool { try { tr_api_cible($url); return true; } catch (InvalidArgumentException $e) { return false; } };
$refus = function (string $url): string { try { tr_api_cible($url); return ''; } catch (InvalidArgumentException $e) { return $e->getMessage(); } };
$oa = fn(array $paths, array $plus = []): string => json_encode(['openapi' => '3.0.0', 'info' => ['title' => 'X'], 'paths' => $paths] + $plus);
$fichiersApi = fn(): array => glob(tr_donnees('api') . '/*') ?: [];
$manuelles = fn(): int => (int) tr_val("SELECT COUNT(*) FROM ai_tro_connexions WHERE client_id = ? AND type = 'manuelle'", [tr_client()]);

echo "Le Swagger lu (tr_openapi_lire)\n";
$ops = tr_openapi_lire(file_get_contents("$u/openapi.json"), "$u/openapi.json");
ok('trois opérations lues', count($ops['operations']) === 3, json_encode($ops));
$par = array_column($ops['operations'], null, 'id');
ok('leur nom, méthode, chemin et résumé ; le titre', $ops['titre'] === 'Caisse d\'essai' && ($par['listerVentes']['methode'] ?? '') === 'GET' && $par['listerVentes']['chemin'] === '/ventes'
    && ($par['lireVente']['chemin'] ?? '') === '/ventes/{id}' && ($par['creerNote']['methode'] ?? '') === 'POST' && $par['creerNote']['resume'] === 'Écrire une note');
ok('une référence $ref locale résolue (le paramètre magasin, facultatif, de requête)', ($par['listerVentes']['parametres'][0]['nom'] ?? '') === 'magasin'
    && $par['listerVentes']['parametres'][0]['dans'] === 'query' && $par['listerVentes']['parametres'][0]['requis'] === false);
ok('le paramètre posé au niveau du chemin : obligatoire', ($par['lireVente']['parametres'][0]['nom'] ?? '') === 'id' && $par['lireVente']['parametres'][0]['dans'] === 'path'
    && $par['lireVente']['parametres'][0]['requis'] === true && $par['lireVente']['parametres'][0]['type'] === 'integer');
ok('un corps : le POST seulement', $par['creerNote']['corps'] === true && $par['listerVentes']['corps'] === false);
ok('ses serveurs', $ops['serveurs'] === ["$u/v1"], json_encode($ops['serveurs']));
$v2 = tr_openapi_lire((string) json_encode(['swagger' => '2.0', 'info' => ['title' => 'Deux'], 'host' => 'api.exemple.be', 'basePath' => '/v2', 'schemes' => ['https'],
    'paths' => ['/a' => ['get' => ['operationId' => 'lire a!', 'summary' => 'A']],
        '/b/{x}' => ['delete' => ['parameters' => [['name' => 'x', 'in' => 'path', 'required' => true, 'type' => 'integer']]]],
        '/c' => ['post' => ['operationId' => 'c', 'parameters' => [['name' => 'corps', 'in' => 'body', 'schema' => ['type' => 'object']]]]]]]));
ok('Swagger 2 : le serveur (host, basePath), un identifiant nettoyé ou composé, un corps « in: body »', $v2['serveurs'] === ['https://api.exemple.be/v2']
    && array_column($v2['operations'], 'id') === ['lire_a', 'delete_b_x', 'c'] && $v2['operations'][2]['corps'] === true && $v2['operations'][2]['parametres'] === [], json_encode($v2));
$rel = tr_openapi_lire($oa(['/a' => ['get' => ['operationId' => 'a']]], ['servers' => [['url' => '/v1'], ['url' => 'https://{region}.exemple.be/v3', 'variables' => ['region' => ['default' => 'eu']]]]]),
    'https://api.exemple.be/docs/openapi.json');
ok('un serveur relatif lu depuis l\'adresse de la description ; une variable à sa valeur par défaut', $rel['serveurs'] === ['https://api.exemple.be/v1', 'https://eu.exemple.be/v3'], json_encode($rel['serveurs']));
$dup = tr_openapi_lire($oa(['/a' => ['get' => ['operationId' => 'meme'], 'put' => ['operationId' => 'meme']]]));
ok('deux opérations du même nom : la seconde devient meme_2', array_column($dup['operations'], 'id') === ['meme', 'meme_2']);

echo "Un Swagger illisible : « Swagger illisible : … », rien de plus\n";
ok('Swagger mal formé : message clair', str_contains($erreurSwagger('{"openapi": "3.0.0", "paths": 5}'), 'Swagger illisible'));
ok('… il dit ce qui ne va pas', $erreurSwagger('{"openapi": "3.0.0", "paths": 5}') === 'Swagger illisible : « paths » doit être une liste de chemins, ici c\'est un nombre',
    $erreurSwagger('{"openapi": "3.0.0", "paths": 5}'));
ok('pas du JSON', str_starts_with($erreurSwagger('{"openapi": "3.0'), 'Swagger illisible : '));
ok('du YAML sans yaml_parse : « donnez la version JSON »', function_exists('yaml_parse') || str_contains($erreurSwagger("openapi: 3.0.0\npaths: {}\n"), 'donnez la version JSON'));
ok('ni OpenAPI 3 ni Swagger 2', str_starts_with($erreurSwagger('{"swagger": "1.2", "paths": {}}'), 'Swagger illisible : '));
ok('aucune opération', str_contains($erreurSwagger($oa([])), 'aucune opération'));
$circ = $oa(['/a' => ['get' => ['operationId' => 'a', 'parameters' => [['$ref' => '#/components/parameters/A']]]]],
    ['components' => ['parameters' => ['A' => ['$ref' => '#/components/parameters/B'], 'B' => ['$ref' => '#/components/parameters/A']]]]);
ok('une référence circulaire : illisible, rien ne boucle', str_starts_with($erreurSwagger($circ), 'Swagger illisible : ') && str_contains($erreurSwagger($circ), 'circulaire'), $erreurSwagger($circ));
$chaine = function (int $n) use ($oa): string {
    $p = ['P0' => ['name' => 'q', 'in' => 'query']];
    for ($i = 1; $i <= $n; $i++) $p["P$i"] = ['$ref' => '#/components/parameters/P' . ($i - 1)];
    return $oa(['/a' => ['get' => ['operationId' => 'a', 'parameters' => [['$ref' => "#/components/parameters/P$n"]]]]], ['components' => ['parameters' => $p]]);
};
ok('8 références en chaîne : lues ; 9 : illisible', $erreurSwagger($chaine(7)) === '' && str_starts_with($erreurSwagger($chaine(9)), 'Swagger illisible : '), $erreurSwagger($chaine(7)) . ' | ' . $erreurSwagger($chaine(9)));
ok('une référence externe ou introuvable : illisible', str_contains($erreurSwagger($oa(['/a' => ['get' => ['parameters' => [['$ref' => 'autre.json#/P']]]]])), 'externe')
    && str_contains($erreurSwagger($oa(['/a' => ['get' => ['parameters' => [['$ref' => '#/components/parameters/Rien']]]]])), 'introuvable'));
ok('plus de 2 Mo : illisible', str_contains($erreurSwagger('{"openapi":"3.0.0","x":"' . str_repeat('a', 2 * 1024 * 1024) . '","paths":{}}'), '2 Mo'));
$beaucoup = [];
for ($i = 1; $i <= 301; $i++) $beaucoup["/o$i"] = ['get' => ['operationId' => "o$i"]];
$b = tr_openapi_lire($oa($beaucoup));
ok('300 opérations lues au plus (le total dit)', count($b['operations']) === 300 && $b['total'] === 301);
ok('un chemin piégé (..) n\'est pas lu', array_column(tr_openapi_lire($oa(['/a/../b' => ['get' => ['operationId' => 'x']], '/c' => ['get' => ['operationId' => 'c']]]))['operations'], 'id') === ['c']);

echo "Le transport : HTTPS, adresses vérifiées, connexion épinglée, pas de redirection\n";
ok('tr_ip_publique : la seule, celle de connexions.php', str_ends_with((string) (new ReflectionFunction('tr_ip_publique'))->getFileName(), 'src/connexions.php'));
ok('métadonnées refusées', !tr_ip_publique('169.254.169.254') && !tr_ip_publique('10.1.2.3') && !tr_ip_publique('::1'));
ok('tr_api_cible : hôte, adresse vérifiée, port, adresse', tr_api_cible("$u/v1") === ['hote' => '127.0.0.1', 'ip' => '127.0.0.1', 'port' => $pa, 'url' => "$u/v1"], json_encode(tr_api_cible("$u/v1")));
ok('un nom qui mène à la boucle locale (localhost) : refusé, même en test (le DNS piégé)', !$peutCibler("http://localhost:$pa/") && str_contains($refus("https://localhost:$pa/"), 'locale ou privée'),
    $refus("https://localhost:$pa/"));
ok('identifiants, ftp, réseau privé, métadonnées, IPv6 locale, IPv4 déguisée : refusés', !$peutCibler('https://u:p@api.exemple.be/') && !$peutCibler('ftp://api.exemple.be/')
    && !$peutCibler('https://10.0.0.1/') && !$peutCibler('https://169.254.169.254/latest/meta-data') && !$peutCibler('https://[::1]/') && !$peutCibler('https://[::ffff:127.0.0.1]/')
    && !$peutCibler('https://2130706433/') && !$peutCibler('https://nom-introuvable.invalid/'));
[$c, $corps, $ent] = tr_api_http('GET', "$u/v1/redirige", ['Authorization: Bearer ' . CLE], null);
ok('une redirection n\'est pas suivie : 302 rendu, la cible jamais appelée', $c === 302 && !$fauxApiAVu('GET', '/v1/cible') && str_contains((string) ($ent['location'] ?? ''), '/v1/cible'), "$c " . json_encode($ent));
ok('une API injoignable : 0', tr_api_http('GET', "http://127.0.0.1:$pmort/", [], null)[0] === 0);
putenv('TROOPER_API_HOTES_TEST=127.0.0.1,api.faux.invalid');
[$c, $corps] = tr_api_http_vers(['hote' => 'api.faux.invalid', 'ip' => '127.0.0.1', 'port' => $pa, 'url' => "http://api.faux.invalid:$pa/v1/ventes"], 'GET', ['Authorization: Bearer ' . CLE], null);
ok('la connexion va à l\'adresse vérifiée, sans seconde résolution (un nom introuvable, épinglé ; aucun relais)', $c === 200 && str_contains($corps, '"ventes"')
    && ($dernier()['hote'] ?? '') === "api.faux.invalid:$pa", "$c " . json_encode($dernier()));
putenv('TROOPER_API_HOTES_TEST');
ok('127.0.0.1 refusé hors test', !$peutCibler("http://127.0.0.1:$pa/") && !$peutCibler("https://127.0.0.1:$pa/"));
putenv('TROOPER_API_HOTES_TEST=127.0.0.1');

echo "L'authentification (tr_api_auth)\n";
ok('bearer, en-tête, basique, paramètre', tr_api_auth('bearer', '', 's3cret-0123') === ['entetes' => ['Authorization: Bearer s3cret-0123'], 'requete' => []]
    && tr_api_auth('entete', 'X-Api-Key', 'abc') === ['entetes' => ['X-Api-Key: abc'], 'requete' => []]
    && tr_api_auth('basique', '', 'moi:mdp') === ['entetes' => ['Authorization: Basic ' . base64_encode('moi:mdp')], 'requete' => []]
    && tr_api_auth('requete', 'api_key', 'abc') === ['entetes' => [], 'requete' => ['api_key' => 'abc']]);
$authRefus = function (string $type, string $nom, string $s): bool { try { tr_api_auth($type, $nom, $s); return false; } catch (InvalidArgumentException $e) { return true; } };
ok('un type inconnu, un nom d\'en-tête piégé, une clé basique sans « : » : refusés', $authRefus('autre', '', 'x') && $authRefus('entete', "X-A\r\nHost: x", 'abc') && $authRefus('basique', '', 'sansdeuxpoints'));

echo "L'enregistrement : tout ou rien\n";
$enregistrer = function (array $o = []) use ($admin, $u, &$derniere): int {
    $corps = ['op' => 'connexion_enregistrer', 'type' => 'manuelle', 'nom' => $o['nom'] ?? 'Caisse d\'essai', 'url' => $o['url'] ?? "$u/v1",
        'config' => ['swagger_url' => $o['swagger_url'] ?? "$u/openapi.json", 'auth' => $o['auth'] ?? ['type' => 'bearer', 'nom' => ''], 'permises' => $o['permises'] ?? ['listerVentes']]];
    foreach (['id', 'jeton', 'droits', 'swagger_texte'] as $k) if (array_key_exists($k, $o)) $corps[$k] = $o[$k];
    $derniere = $admin($corps);
    return (int) ($derniere[1]['id'] ?? 0);
};
$erreur = function () use (&$derniere): string { return (string) ($derniere[1]['erreur'] ?? ''); };   // par référence : la dernière réponse
$enregistrer(['swagger_url' => "$u/openapi-casse.json", 'jeton' => CLE]);
ok('un Swagger illisible à son adresse : 400, « Swagger illisible : … »', $derniere[0] === 400 && str_starts_with($erreur(), 'Swagger illisible : '), $derniere[2]);
$enregistrer(['permises' => ['listerVentes', 'inventee'], 'jeton' => CLE]);
ok('une opération permise qui n\'est pas dans le Swagger : 400', $derniere[0] === 400 && str_contains($erreur(), 'inventee'), $derniere[2]);
$q41 = [];
for ($i = 1; $i <= 41; $i++) $q41["/l$i"] = ['get' => ['operationId' => "l$i"]];
$enregistrer(['swagger_url' => '', 'swagger_texte' => $oa($q41), 'permises' => array_map(fn($i) => "l$i", range(1, 41)), 'jeton' => CLE]);
ok('41 opérations permises : 400, 40 au plus', $derniere[0] === 400 && str_contains($erreur(), '40'), $derniere[2]);
$enregistrer(['url' => 'https://169.254.169.254/v1', 'jeton' => CLE]);
ok('une adresse de base vers les métadonnées : 400', $derniere[0] === 400, $derniere[2]);
$enregistrer(['url' => "http://localhost:$pa/v1", 'jeton' => CLE]);
ok('une adresse de base dont le nom mène à la boucle locale : 400', $derniere[0] === 400, $derniere[2]);
$enregistrer([]);
ok('une nouvelle API sans clé : 400', $derniere[0] === 400 && str_contains($erreur(), 'clé'), $derniere[2]);
$enregistrer(['auth' => ['type' => 'magique', 'nom' => ''], 'jeton' => CLE]);
ok('une authentification inconnue : 400', $derniere[0] === 400, $derniere[2]);
$enregistrer(['permises' => [], 'jeton' => CLE]);
ok('aucune opération permise : 400', $derniere[0] === 400, $derniere[2]);
ok('… rien n\'est à moitié enregistré : aucune connexion, aucun fichier', $manuelles() === 0 && $fichiersApi() === [], json_encode($fichiersApi()));

$avant = count($vus());
$l = $admin(['op' => 'api_lire_swagger', 'url' => "$u/openapi.json"]);
ok('api_lire_swagger {url} : les opérations, le titre, les serveurs', $l[0] === 200 && count($l[1]['operations'] ?? []) === 3 && ($l[1]['titre'] ?? '') === 'Caisse d\'essai'
    && ($l[1]['serveurs'] ?? []) === ["$u/v1"], $l[2]);
ok('… lu par le transport vérifié, rien n\'est gardé', count($vus()) === $avant + 1 && $manuelles() === 0 && $fichiersApi() === []);
$l = $admin(['op' => 'api_lire_swagger', 'texte' => '{"openapi": "3.0.0", "paths": 5}']);
ok('api_lire_swagger {texte} mal formé : 400, « Swagger illisible : … »', $l[0] === 400 && str_starts_with((string) ($l[1]['erreur'] ?? ''), 'Swagger illisible : '), $l[2]);
$l = $admin(['op' => 'api_lire_swagger', 'url' => 'https://169.254.169.254/openapi.json']);
ok('api_lire_swagger vers les métadonnées : 400, rien n\'est appelé', $l[0] === 400, $l[2]);

$id = $enregistrer(['permises' => ['listerVentes', 'creerNote'], 'jeton' => CLE]);
ok('enregistrée : son numéro', $derniere[0] === 200 && $id > 0, $derniere[2]);
ok('… la clé n\'est pas dans la réponse ; on n\'en voit que la fin', !str_contains($derniere[2], 'cle-api-test')
    && (array_values(array_filter($derniere[1]['connexions'] ?? [], fn($c) => $c['id'] === $id))[0]['fin'] ?? '') === '••••6789');
$ligne = tr_connexion_ligne($id);
$cfg = json_decode((string) $ligne['config'], true);
ok('… la clé chiffrée en base (tr1:)', str_starts_with((string) $ligne['secret'], 'tr1:') && !str_contains((string) $ligne['secret'], CLE));
ok('… la config : swagger_url, auth, les opérations permises décrites, permises', $cfg['swagger_url'] === "$u/openapi.json" && $cfg['auth'] === ['type' => 'bearer', 'nom' => '']
    && $cfg['permises'] === ['listerVentes', 'creerNote'] && array_column($cfg['operations'], 'id') === ['listerVentes', 'creerNote'], json_encode($cfg));
ok('… le Swagger complet gardé dans tr_donnees(\'api/<id>.json\')', is_file(tr_donnees('api') . "/$id.json")
    && count(tr_openapi_lire((string) file_get_contents(tr_donnees('api') . "/$id.json"))['operations']) === 3);
$l = $admin(['op' => 'api_lire_swagger', 'id' => $id]);
ok('api_lire_swagger {id} : le Swagger gardé, relu sans réseau', $l[0] === 200 && count($l[1]['operations'] ?? []) === 3);

echo "L'appel : une lecture s'exécute, une écriture attend la personne qui l'a demandée\n";
tr_moi_poser(null);   // le dirigeant
$ctx = ['question_id' => null, 'role' => 'troop'];
$appel = fn(string $op, array $p = []) => tr_outil_executer("api_$id", ['operation' => $op, 'parametres' => $p], $ctx);
ok('GET permis : données, clé masquée', str_contains($appel('listerVentes')[0], '"ventes"') && !str_contains($appel('listerVentes')[0], 'cle-api-test'), $appel('listerVentes')[0]);
ok('… la clé est bien partie (la bonne), et sa valeur exacte masquée ailleurs dans la réponse', ($dernier()['auth'] ?? false) === true && str_contains($appel('listerVentes')[0], '[clé]'));
$appel('listerVentes', ['magasin' => 'Gand & Co']);
ok('… un paramètre de requête encodé', ($dernier()['get']['magasin'] ?? '') === 'Gand & Co', json_encode($dernier()));
ok('… un paramètre inconnu : refusé', $appel('listerVentes', ['inconnu' => 1])[1] === true);
$nGet = $combien('GET');
ok('opération non permise : refusée', $appel('lireVente', ['id' => 1])[1] === true);
ok('… rien n\'est appelé', $combien('GET') === $nGet);
ok('POST : action en attente, rien n\'est parti', str_contains($appel('creerNote', ['texte' => 'x'])[0], 'confirmer') && !$fauxApiAVu('POST'));
$a = tr_un("SELECT * FROM ai_tro_actions WHERE client_id = ? AND genre = 'api' ORDER BY id DESC LIMIT 1", [tr_client()]);
$p = json_decode((string) ($a['params'] ?? ''), true) ?: [];
ok('… l\'action api : connexion, opération, arguments, personne qui l\'a demandée', ($a['statut'] ?? '') === 'attente' && ($p['connexion'] ?? 0) === $id && ($p['operation'] ?? '') === 'creerNote'
    && ($p['arguments'] ?? null) === ['texte' => 'x'] && ($p['personne_id'] ?? 0) === $dir && (int) $a['personne_id'] === $dir, json_encode($a));
$outil = array_values(array_filter(tr_outils('troop'), fn($o) => $o['name'] === "api_$id"))[0] ?? null;
ok('l\'outil api_<id> : « <nom> : <titre> », operation (les permises), parametres', $outil !== null && str_starts_with($outil['description'], 'Caisse d\'essai : Caisse d\'essai')
    && ($outil['input_schema']['properties']['operation']['enum'] ?? []) === ['listerVentes', 'creerNote'] && isset($outil['input_schema']['properties']['parametres'])
    && $outil['input_schema']['required'] === ['operation'], json_encode($outil, JSON_UNESCAPED_UNICODE));
$sa = array_values(array_filter(tr_outils('sousagent'), fn($o) => $o['name'] === "api_$id"))[0] ?? null;
ok('… un sous-agent : les lectures seulement', ($sa['input_schema']['properties']['operation']['enum'] ?? []) === ['listerVentes']);
ok('… et une écriture qu\'il tenterait : refusée', tr_outil_executer("api_$id", ['operation' => 'creerNote', 'parametres' => ['texte' => 'y']], ['role' => 'sousagent'])[1] === true
    && (int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ? AND genre = 'api'", [tr_client()]) === 1);
ok('lister_api et appeler_api retirés', !array_intersect(['lister_api', 'appeler_api'], array_column(tr_outils('troop'), 'name'))
    && !array_intersect(['lister_api', 'appeler_api'], array_column(tr_outils('dossier'), 'name')) && !function_exists('tr_appeler_api'));
ok('Registre des API : noter_api seulement, « Noter une API vue dans un dépôt : … »', TR_FONCTIONS['api_registre'][2] === ['noter_api']
    && TR_FONCTIONS['api_registre'][1] === 'Noter une API vue dans un dépôt : elle devient une suggestion de l\'écran Connexions'
    && tr_fonctions_libelles()['api_registre'][1] === TR_FONCTIONS['api_registre'][1]);
ok('tr_fonctions : api:<id> pour la connexion', (tr_fonctions()["api:$id"] ?? null) === ['Caisse d\'essai', 'L\'API Caisse d\'essai, opérations permises', ["api_$id"], false],
    json_encode(tr_fonctions()["api:$id"] ?? null, JSON_UNESCAPED_UNICODE));
$fa = array_values(array_filter($page()[1]['acces']['fonctions'] ?? [], fn($f) => $f['id'] === "api:$id"))[0] ?? null;
ok('… la matrice du back office la montre (son nom, sa description)', ($fa['nom'] ?? '') === 'Caisse d\'essai' && ($fa['description'] ?? '') === 'L\'API Caisse d\'essai, opérations permises');

echo "Les droits : api:<id> par profil ou par personne\n";
$fr = tr_personne_ecrire(['nom' => 'Franchisé A', 'telephone' => '+32470000101', 'profil' => 'franchise', 'actif' => true]);
$frApi = tr_personne_ecrire(['nom' => 'Franchisé B', 'telephone' => '+32470000102', 'profil' => 'franchise', 'actif' => true, 'plus' => ["api:$id"]]);
$franchise = tr_personne($fr); $franchiseAvecApi = tr_personne($frApi);
$outilsDe = fn(array $p) => array_column(tr_outils_permis(tr_outils('troop'), $p), 'name');
ok('un franchisé sans api:<id> ne voit pas l\'outil', !in_array("api_$id", $outilsDe($franchise), true));
ok('donnée par le dirigeant : il la voit', in_array("api_$id", $outilsDe($franchiseAvecApi), true));
tr_moi_poser($franchise);
$nGet = $combien('GET');
ok('appelé de force par le franchisé sans droit : refusé, rien n\'est appelé', $appel('listerVentes')[1] === true && $combien('GET') === $nGet);
tr_moi_poser(null);
ok('… le back office (et ses connexions) lui reste fermé', $requete('GET', '/api/admin.php', null, tr_test_session(1, $fr))[0] === 403);
tr_profils_ecrire(['franchise' => ['fonctions' => array_merge(tr_profils()['franchise']['fonctions'], ["api:$id"]), 'budget' => '1']]);
ok('par le profil (la matrice) : gardé, et tout le profil la voit', in_array("api:$id", tr_profils()['franchise']['fonctions'], true) && in_array("api_$id", $outilsDe(tr_personne($fr)), true));

echo "Retirée puis rebranchée : ses droits reviennent\n";
tr_connexion_retirer($id);
ok('retirée : la fonction et l\'outil disparaissent', !isset(tr_fonctions()["api:$id"]) && !in_array("api_$id", $outilsDe(tr_dirigeant()), true));
ok('… appelée quand même : refusé, rien n\'est appelé', str_contains($appel('listerVentes')[0], 'pas de connexion'));
tr_profils_ecrire(['franchise' => ['fonctions' => ['graphiques'], 'budget' => '1']]);
tr_personne_ecrire(['id' => $frApi, 'nom' => 'Franchisé B', 'telephone' => '+32470000102', 'profil' => 'franchise', 'actif' => true, 'plus' => []]);
ok('… la matrice et la personne enregistrées sans elle (l\'écran ne la montre plus) la gardent', in_array("api:$id", tr_profils()['franchise']['fonctions'], true)
    && in_array("api:$id", tr_personne($frApi)['plus'], true), json_encode([tr_profils()['franchise'], tr_personne($frApi)['plus']]));
$id2 = $enregistrer(['permises' => ['listerVentes', 'creerNote'], 'jeton' => CLE]);
ok('rebranchée sous son nom : le même numéro, ses droits reviennent', $id2 === $id && in_array("api_$id", $outilsDe(tr_personne($frApi)), true)
    && in_array("api_$id", $outilsDe(tr_personne($fr)), true));
$enregistrer(['id' => $id, 'permises' => ['listerVentes', 'creerNote'], 'droits' => ['consultant' => true, 'franchise' => false]]);
$cx = array_values(array_filter($derniere[1]['connexions'] ?? [], fn($c) => $c['id'] === $id))[0] ?? [];
ok('les droits de l\'assistant (écran 5) : par profil, en même temps ; la clé gardée (vide)', $derniere[0] === 200 && in_array("api:$id", tr_profils()['consultant']['fonctions'], true)
    && !in_array("api:$id", tr_profils()['franchise']['fonctions'], true) && ($cx['droits'] ?? null) === ['consultant' => true, 'franchise' => false] && ($cx['fin'] ?? '') === '••••6789', $derniere[2]);
tr_profils_ecrire(['franchise' => ['fonctions' => ['graphiques', "api:$id"], 'budget' => '1']]);

echo "La confirmation : seulement par la personne qui l'a demandée\n";
$question = fn(int $p) => tr_inserer('ai_tro_questions', ['texte' => 'Écris une note', 'statut' => 'attente', 'personne_id' => $p, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$ecrire = function (int $p, string $texte, int $cx) use ($question): int {
    tr_moi_poser(tr_personne($p));
    $r = tr_outil_executer("api_$cx", ['operation' => 'creerNote', 'parametres' => ['texte' => $texte]], ['question_id' => $question($p), 'role' => 'troop']);
    tr_moi_poser(null);
    if ($r[1]) throw new RuntimeException('écriture refusée : ' . $r[0]);
    return (int) tr_val("SELECT MAX(id) FROM ai_tro_actions WHERE client_id = ? AND genre = 'api'", [tr_client()]);
};
$confirmer = fn(int $action, int $personne) => $requete('POST', '/api/questions.php', ['op' => 'confirmer', 'id' => $action], tr_test_session(1, $personne));
$action = fn(int $a) => tr_un('SELECT statut, resultat FROM ai_tro_actions WHERE id = ? AND client_id = ?', [$a, tr_client()]);
$actionId = $ecrire($frApi, 'x', $id);
$demandeur = $frApi; $autrePersonne = $fr;
ok('confirmée par un autre : 404', $confirmer($actionId, $autrePersonne)[0] === 404);
ok('… même par le dirigeant : 404, rien n\'est parti', $confirmer($actionId, $dir)[0] === 404 && !$fauxApiAVu('POST'));
ok('confirmée par le demandeur : partie', $confirmer($actionId, $demandeur)[0] === 200 && $fauxApiAVu('POST'));
$post = array_values(array_filter($vus(), fn($r) => $r['methode'] === 'POST'))[0] ?? [];
ok('… son corps JSON et la bonne clé', json_decode((string) ($post['corps'] ?? ''), true) === ['texte' => 'x'] && ($post['auth'] ?? false) === true && $post['chemin'] === '/v1/notes', json_encode($post));
ok('… l\'action faite, son résultat sans la clé', ($action($actionId)['statut'] ?? '') === 'fait' && str_contains((string) $action($actionId)['resultat'], '201')
    && !str_contains((string) $action($actionId)['resultat'], 'cle-api-test'), json_encode($action($actionId)));
ok('… confirmée deux fois : 404', $confirmer($actionId, $demandeur)[0] === 404 && $combien('POST') === 1);

$a2 = $ecrire($frApi, 'deux', $id);
$idAutre = $enregistrer(['nom' => 'Autre caisse', 'permises' => ['creerNote'], 'jeton' => CLE]);
$aAutre = $ecrire($dir, 'autre', $idAutre);
tr_connexion_retirer($id);
ok('connexion retirée pendant l\'attente : l\'action échoue, « connexion retirée »', ($action($a2)['statut'] ?? '') === 'erreur' && $action($a2)['resultat'] === 'connexion retirée');
ok('… celles d\'une autre API saisie attendent toujours', ($action($aAutre)['statut'] ?? '') === 'attente');
ok('… et confirmée quand même : rien ne part', $confirmer($a2, $frApi)[0] === 404 && $combien('POST') === 1);
$enregistrer(['permises' => ['listerVentes', 'creerNote'], 'jeton' => CLE]);
$a3 = $ecrire($frApi, 'trois', $id);
tr_q('UPDATE ai_tro_connexions SET actif = 0 WHERE id = ? AND client_id = ?', [$id, tr_client()]);   // retirée hors de l'écran
ok('retirée hors de l\'écran, puis confirmée : « connexion retirée », rien ne part', $confirmer($a3, $frApi)[0] === 200 && ($action($a3)['statut'] ?? '') === 'erreur'
    && $action($a3)['resultat'] === 'connexion retirée' && $combien('POST') === 1, json_encode($action($a3)));
tr_q('UPDATE ai_tro_connexions SET actif = 1 WHERE id = ? AND client_id = ?', [$id, tr_client()]);
$a4 = $ecrire($frApi, 'quatre', $id);
$enregistrer(['id' => $id, 'permises' => ['listerVentes']]);
ok('l\'opération n\'est plus permise : « opération plus permise », rien ne part', $confirmer($a4, $frApi)[0] === 200 && ($action($a4)['statut'] ?? '') === 'erreur'
    && $action($a4)['resultat'] === 'opération plus permise' && $combien('POST') === 1, json_encode($action($a4)));
$enregistrer(['id' => $id, 'permises' => ['listerVentes', 'lireVente', 'creerNote']]);
$a5 = $ecrire($frApi, 'cinq', $id);
tr_personne_ecrire(['id' => $frApi, 'nom' => 'Franchisé B', 'telephone' => '+32470000102', 'profil' => 'franchise', 'actif' => true, 'plus' => [], 'moins' => ["api:$id"]]);
ok('le droit retiré à la personne entre-temps : rien ne part', $confirmer($a5, $frApi)[0] === 200 && ($action($a5)['statut'] ?? '') === 'erreur' && $combien('POST') === 1, json_encode($action($a5)));

echo "Les chemins, les erreurs, la coupe\n";
ok('un paramètre de chemin encodé (rien ne sort du chemin)', $appel('lireVente', ['id' => '1/../2'])[1] === false && ($dernier()['chemin'] ?? '') === '/v1/ventes/1%2F..%2F2', json_encode($dernier()));
ok('un paramètre de chemin manquant : refusé', $appel('lireVente', [])[1] === true && str_contains($appel('lireVente', [])[0], 'id'));
$idFausse = $enregistrer(['nom' => 'Clé fausse', 'permises' => ['listerVentes'], 'jeton' => 'cle-fausse-0123456789']);
[$t, $e] = tr_outil_executer("api_$idFausse", ['operation' => 'listerVentes', 'parametres' => []], $ctx);
ok('une erreur (401) qui répète la clé : masquée aussi', $e === true && str_contains($t, '401') && !str_contains($t, 'cle-fausse'), $t);
$c = tr_api_connexion($id);
[$t] = tr_api_appeler(['operations' => [['id' => 'gros', 'methode' => 'GET', 'chemin' => '/ventes', 'resume' => '', 'parametres' => [['nom' => 'grand', 'dans' => 'query', 'requis' => false, 'type' => 'string', 'description' => '']], 'corps' => false]],
    'permises' => ['gros']] + $c, 'gros', ['grand' => '1']);
ok('une réponse de plus de 15 000 caractères : coupée', mb_strlen($t) < TR_SORTIE_MAX + 200 && str_contains($t, '[coupé'), (string) mb_strlen($t));

echo "Tester, et l'essai de l'assistant (les lectures seulement)\n";
$r = $admin(['op' => 'connexion_tester', 'id' => $id]);
ok('Tester : la première lecture permise sans paramètre obligatoire, avec la clé', $r[0] === 200 && ($r[1]['ok'] ?? false) === true && ($dernier()['chemin'] ?? '') === '/v1/ventes'
    && ($dernier()['auth'] ?? false) === true, $r[2]);
$r = $admin(['op' => 'connexion_tester', 'id' => $idAutre]);
ok('… une API sans lecture permise : « rien à essayer sans paramètre »', $r[0] === 200 && ($r[1]['ok'] ?? true) === false && ($r[1]['message'] ?? '') === 'rien à essayer sans paramètre', $r[2]);
$r = $admin(['op' => 'api_essayer', 'id' => $id, 'operation' => 'lireVente', 'parametres' => ['id' => 3]]);
ok('api_essayer {id} : le code, la durée, la taille, le début de la réponse', $r[0] === 200 && ($r[1]['code'] ?? 0) === 200 && isset($r[1]['duree'], $r[1]['taille'])
    && str_contains((string) ($r[1]['texte'] ?? ''), '12.5'), $r[2]);
$r = $admin(['op' => 'api_essayer', 'id' => $id, 'operation' => 'listerVentes', 'parametres' => []]);
ok('… la clé n\'apparaît nulle part', $r[0] === 200 && !str_contains($r[2], 'cle-api-test') && str_contains($r[2], 'ventes'), $r[2]);
$r = $admin(['op' => 'api_essayer', 'id' => $id, 'operation' => 'creerNote', 'parametres' => ['texte' => 'z']]);
ok('… une écriture ne s\'essaie pas : 400, rien ne part', $r[0] === 400 && $combien('POST') === 1, $r[2]);
$brouillon = ['url' => "$u/v1", 'auth' => ['type' => 'bearer', 'nom' => ''], 'jeton' => CLE, 'swagger_url' => "$u/openapi.json"];
$r = $admin(['op' => 'api_essayer', 'brouillon' => $brouillon, 'operation' => 'lireVente', 'parametres' => ['id' => 4]]);
ok('api_essayer {brouillon} : avant tout enregistrement, avec la clé saisie', $r[0] === 200 && ($r[1]['code'] ?? 0) === 200 && !str_contains($r[2], 'cle-api-test'), $r[2]);
$r = $admin(['op' => 'api_essayer', 'brouillon' => ['url' => 'https://169.254.169.254/v1'] + $brouillon, 'operation' => 'lireVente', 'parametres' => ['id' => 4]]);
ok('… vers les métadonnées : 400', $r[0] === 400, $r[2]);

echo "Les suggestions : ce que Troop a vu dans les dépôts\n";
tr_inserer('ai_tro_api', ['nom' => 'Caisse Nova', 'hotes' => 'api.caisse-nova.example', 'base_url' => 'https://api.caisse-nova.example', 'doc_url' => 'https://api.caisse-nova.example/openapi.json',
    'depots' => "ola-flora/caisse/docs/openapi.json\nola-flora/site/src/x.php", 'source' => 'detecte', 'maj' => '2026-11-28 10:00:00']);
tr_inserer('ai_tro_api', ['nom' => 'Caisse locale', 'hotes' => '127.0.0.1', 'base_url' => "$u/v1", 'depots' => 'ola-flora/caisse/src/caisse.php', 'source' => 'detecte', 'maj' => '2026-12-02 09:00:00']);
tr_outil_executer('noter_api', ['nom' => 'Livraisons', 'base_url' => 'https://api.livraisons.example/v2', 'depot' => 'ola-flora/site-web/src/livraison.php'], $ctx);
$s = array_column($page()[1]['suggestions'] ?? [], null, 'nom');
ok('une suggestion : nom, dépôt, fichier, date, adresse (sa description d\'abord)', ($s['Caisse Nova'] ?? null) !== null && $s['Caisse Nova']['depot'] === 'ola-flora/caisse'
    && $s['Caisse Nova']['fichier'] === 'docs/openapi.json' && $s['Caisse Nova']['le'] === '2026-11-28' && $s['Caisse Nova']['adresse'] === 'https://api.caisse-nova.example/openapi.json'
    && $s['Caisse Nova']['branchee'] === false, json_encode($s, JSON_UNESCAPED_UNICODE));
ok('… déjà branchée (une API saisie sur le même serveur) : « branchée »', ($s['Caisse locale']['branchee'] ?? false) === true);
ok('noter_api y range une suggestion', ($s['Livraisons']['adresse'] ?? '') === 'https://api.livraisons.example/v2' && $s['Livraisons']['depot'] === 'ola-flora/site-web'
    && $s['Livraisons']['fichier'] === 'src/livraison.php');

echo "Bienvenue, la bibliothèque, et la clé nulle part\n";
ok('Bienvenue : le nombre des API saisies actives', tr_bienvenue_connexions()['api'] === 3, (string) tr_bienvenue_connexions()['api']);
$bib = $page()[1]['api_bibliotheque']['manuelles'] ?? [];
ok('la bibliothèque : les GET permis des API saisies s\'ajoutent (pas les écritures)', in_array(['connexion' => $id, 'nom' => 'Caisse d\'essai', 'operation' => 'listerVentes', 'chemin' => '/ventes', 'aide' => 'Lister les ventes'], $bib, true)
    && !in_array('creerNote', array_column($bib, 'operation'), true), json_encode($bib, JSON_UNESCAPED_UNICODE));
$fichiers = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile()) $fichiers[] = $f->getPathname();
$trouve = array_filter($fichiers, fn($f) => str_contains((string) file_get_contents($f), CLE));
ok('la clé n\'est dans aucune réponse du site, aucun journal, ni la base', !array_filter($reponses, fn($r) => str_contains($r, CLE)) && $trouve === [], implode(', ', $trouve));

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
