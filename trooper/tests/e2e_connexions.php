<?php
// ============================================================================
//  Trooper — les connexions du groupe, de bout en bout (lot 1 du socle, 04/12/2026) : faux Claude qui appelle les
//  outils, Troop, tr_service, et les faux serveurs qui EXIGENT le jeton de Trooper (faux cockpit sur 18940, faux Social
//  et Marketing sur 18941, faux Claude sur 18942, la page sur 18943, par la session du dirigeant ; Landing sur le faux cockpit). SQLite. Le jeton ne
//  sort jamais ; sans connexion, pas d'outil ; un refus se dit en clair ; une adresse trafiquée, un jeton mal formé, un
//  chemin encodé (%) ou qui remonte (..) sont refusés.
//      php tests/e2e_connexions.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " : $detail" : '') . "\n"; }
}
$tmp = tr_test_config('connexions');
[$pk, $ps, $pc, $pp] = [18940, 18941, 18942, 18943];
putenv("TROOPER_ANTHROPIC_URL=http://127.0.0.1:$pc");
putenv("FAUX_JOURNAL=$tmp/claude.jsonl");
putenv("FAUX_COCKPIT_JOURNAL=$tmp/cockpit.jsonl");
putenv("FAUX_SOCIAL_ETAT=$tmp/social.json");
$site = dirname(__DIR__) . '/public';
tr_test_serveur(__DIR__ . '/faux_cockpit.php', $pk, $tmp);
tr_test_serveur(__DIR__ . '/faux_social.php', $ps, $tmp);
tr_test_serveur(__DIR__ . '/faux_claude.php', $pc, $tmp);
tr_test_serveur($site, $pp, $tmp);   // la page ; sans session, 401 (lot 3 : la session du dirigeant, plus bas)
require dirname(__DIR__) . '/src/tout.php';
tr_plateforme_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);   // la clé de la plateforme (lot 2)
// tout vers le faux cockpit, puis le Marketing et le Social vers le faux Social
tr_test_semer_connexions($pk);
$social = fn(string $jeton = TR_TEST_JETON) => tr_connexion_ecrire('social', "http://127.0.0.1:$ps/api/v1/social", ['ds_url' => "http://127.0.0.1:$ps/"], $jeton);
$social();
tr_connexion_ecrire('marketing', "http://127.0.0.1:$ps/api/v1/marketing", [], TR_TEST_JETON);

$lire = fn(string $f): array => is_file($f) ? array_values(array_filter(array_map(fn($l) => json_decode($l, true), file($f, FILE_IGNORE_NEW_LINES)))) : [];
$cockpit = fn(): array => $lire("$tmp/cockpit.jsonl");
$socialJ = fn(): array => $lire("$tmp/social.json.jsonl");
$vider = function () use ($tmp): void { foreach (['cockpit.jsonl', 'social.json.jsonl', 'claude.jsonl'] as $f) @unlink("$tmp/$f"); };
$chemin = fn(array $x): string => (string) parse_url((string) ($x['uri'] ?? ''), PHP_URL_PATH);
$refus = function (callable $f, string $classe, string $mot = ''): bool { try { $f(); return false; } catch (Throwable $e) { return $e instanceof $classe && ($mot === '' || str_contains($e->getMessage(), $mot)); } };
$noms = fn(): array => array_column(tr_outils('troop'), 'name');
$ctx = ['question_id' => null];
/** Le dernier résultat d'outil que Troop a renvoyé au faux Claude. */
$resultatOutil = function () use ($tmp, $lire): string {
    $r = '';
    foreach ($lire("$tmp/claude.jsonl") as $q) foreach ($q['body']['messages'] ?? [] as $m)
        if ($m['role'] === 'user' && is_array($m['content'])) foreach ($m['content'] as $b) if (($b['type'] ?? '') === 'tool_result') $r = is_string($b['content']) ? $b['content'] : json_encode($b['content']);
    return $r;
};
$cookieDirigeant = tr_test_session(tr_client(), (int) tr_dirigeant()['id']);   // comme après le code SMS
$http = function (string $m, string $page, ?array $corps = null) use ($pp, $cookieDirigeant): array {
    $ch = curl_init("http://127.0.0.1:$pp/api/$page");
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1'],
        CURLOPT_COOKIE => $cookieDirigeant]);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps));
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true)];
};
$urlCockpit = "http://127.0.0.1:$pk/consulant_bo/api/cockpit";
$cfgCockpit = ['url_formation' => "http://127.0.0.1:$pk/formation/api/cockpit"];

echo "Les connexions semées\n";
$cx = tr_connexions_liste();
ok('cockpit, landing, marketing, social : actives, avec leur jeton', array_column($cx, 'type') === ['cockpit', 'landing', 'marketing', 'social']
    && !array_filter($cx, fn($c) => !$c['actif'] || $c['jeton'] !== 'oui'), json_encode($cx));
ok('le jeton est chiffré en base, jamais en clair', !str_contains(json_encode(tr_tous_brut('SELECT * FROM ai_tro_connexions')), 'jeton-trooper'));   // toute la base, exprès

echo "cockpit_lire, de bout en bout (faux Claude → Troop → faux cockpit)\n";
$vider();
tr_parler('Troop, donne-moi la liste des magasins');
$j = $cockpit();
ok('cockpit_lire passe le jeton', ($j[0]['jeton'] ?? '') === TR_TEST_JETON && ($j[0]['uri'] ?? '') === '/consulant_bo/api/cockpit/stores', json_encode($j));
ok('pas de cookie du siège', ($j[0]['cookie'] ?? '') === '');
ok('aucune autre identité (Authorization, X-Service-Token, X-Marketing-Service), User-Agent trooper', ($j[0]['autre'] ?? 'x') === '' && ($j[0]['agent'] ?? '') === 'trooper', json_encode($j[0] ?? null));
$ro = $resultatOutil();
ok('Claude reçoit la réponse du cockpit (Halle, Waterloo)', str_contains($ro, 'HTTP 200') && str_contains($ro, 'Waterloo'), mb_substr($ro, 0, 200));
ok('le jeton n\'est pas dans la réponse de l\'outil', !str_contains($ro, 'jeton-trooper'));
[$te] = tr_outil_executer('cockpit_lire', ['chemin' => '/essai/echo'], $ctx);
ok('un serveur qui renverrait le jeton : Troop le retire de la réponse', str_contains($te, '[jeton]') && !str_contains($te, 'jeton-trooper'), $te);
ok('rien de ce qui part chez Claude ne contient le jeton', !str_contains((string) file_get_contents("$tmp/claude.jsonl"), 'jeton-trooper'));

echo "La Formation, à l'adresse url_formation de la connexion du cockpit\n";
$vider();
tr_parler('Troop, écris la SOP de la caisse');
$jf = array_values(array_filter($cockpit(), fn($x) => str_starts_with($chemin($x), '/formation/')))[0] ?? [];
ok('formation_ecrire va à url_formation', str_starts_with((string) ($jf['uri'] ?? ''), '/formation/api/cockpit/formation/'), json_encode($jf));
ok('… en POST, avec son corps et le jeton, sans cookie', ($jf['methode'] ?? '') === 'POST' && ($jf['corps']['titre'] ?? '') === 'Ouvrir la caisse'
    && ($jf['jeton'] ?? '') === TR_TEST_JETON && ($jf['cookie'] ?? 'x') === '');
tr_parler('Troop, supprime la compétence 12');
$aid = (int) tr_val("SELECT id FROM ai_tro_actions WHERE client_id = ? AND genre = 'formation' AND statut = 'attente' ORDER BY id DESC", [tr_client()]);
$n = count($cockpit());
[$c] = $http('POST', 'questions.php', ['op' => 'confirmer', 'id' => $aid]);
$d = array_slice($cockpit(), $n);
ok('la suppression attend le PDG, puis part par la page (Questions) avec le jeton', $aid > 0 && $c === 200 && ($d[0]['methode'] ?? '') === 'DELETE'
    && ($d[0]['uri'] ?? '') === '/formation/api/cockpit/formation/competences/12' && ($d[0]['jeton'] ?? '') === TR_TEST_JETON
    && tr_val('SELECT statut FROM ai_tro_actions WHERE client_id = ? AND id = ?', [tr_client(), $aid]) === 'fait', json_encode($d));

echo "La bibliothèque d'API, le rapport, les mots et l'objectif du cockpit\n";
$vider();
ok('la bibliothèque vient de /trooper/routes', isset(tr_api_bibliotheque()['/stores']) && ($cockpit()[0]['uri'] ?? '') === '/consulant_bo/api/cockpit/trooper/routes'
    && ($cockpit()[0]['jeton'] ?? '') === TR_TEST_JETON, json_encode($cockpit()));
$vider();
$rc = tr_rapport_cockpit('controle-qualite', 'semaine');
$ap = array_values(array_filter($cockpit(), fn($x) => str_ends_with($chemin($x), '/rapports/apercu')))[0] ?? [];
ok('le rapport du cockpit : un APERÇU (POST /rapports/apercu, sans envoi ni destinataires), avec le jeton, lu en markdown', ($ap['methode'] ?? '') === 'POST'
    && ($ap['jeton'] ?? '') === TR_TEST_JETON && !array_key_exists('envoyer', $ap['corps'] ?? []) && !array_key_exists('destinataires', $ap['corps'] ?? [])
    && str_contains($rc, '| Waterloo | 61 % | 40 % |'), json_encode($ap, JSON_UNESCAPED_UNICODE) . ' ' . mb_substr($rc, 0, 200));
// Les sources de l'écoute sont un réglage du client (lot 2, tâche 7) : celles du test lisent les routes du faux cockpit.
tr_reglage_ecrire('ecoute.sources', tr_maison_valider('ecoute.sources', [
    ['connexion' => 'cockpit', 'chemin' => '/stores', 'champ' => 'nom', 'priorite' => 1, 'famille' => 'magasins'],
    ['connexion' => 'cockpit', 'chemin' => '/stores', 'champ' => 'fr', 'priorite' => 1, 'famille' => 'franchisés'],
    ['connexion' => 'cockpit', 'chemin' => '/consultants', 'champ' => 'nom', 'priorite' => 1, 'famille' => 'consultants'],
    ['connexion' => 'cockpit', 'chemin' => '/fournisseurs', 'champ' => 'nom', 'priorite' => 2, 'famille' => 'fournisseurs'],
    ['connexion' => 'cockpit', 'chemin' => '/produits/parametrage/liste', 'liste' => 'produits', 'champ' => 'nom', 'priorite' => 3,
        'famille' => 'produits', 'parametres' => ['rafraichir' => '1']],
]));
tr_ecoute_mots_relire();
$mots = json_decode((string) tr_reglage('ecoute.mots_auto', '[]'), true) ?: [];
ok('les mots de Scribe lus dans le cockpit (magasins, franchisés, consultants, fournisseurs, produits)', !array_diff(['Halle', 'Waterloo', 'Alain Dubois SRL', 'Sophie Lambert', 'Puratos', 'Croissant pur beurre'], $mots), json_encode($mots, JSON_UNESCAPED_UNICODE));
[$c, $acc] = $http('GET', 'accueil.php');
ok("l'accueil de la page : « on est à 87 % de l'objectif », lu dans le cockpit par sa connexion", $c === 200 && ($acc['texte'] ?? '') === "Hello, on est à 87 % de l'objectif aujourd'hui. Comment puis-je t'aider ?", json_encode($acc, JSON_UNESCAPED_UNICODE));

echo "Le Marketing et le Social (faux Social, même jeton)\n";
$vider();
tr_parler('Troop, le calendrier du module marketing');
$jm = $socialJ();
ok('marketing_module_lire : GET /api/v1/marketing/campaigns/calendar, avec le jeton', ($jm[0]['uri'] ?? '') === '/api/v1/marketing/campaigns/calendar' && ($jm[0]['jeton'] ?? '') === TR_TEST_JETON
    && ($jm[0]['cookie'] ?? 'x') === '', json_encode($jm));
$n = count($socialJ()); $fermees = [];
foreach (['/keys', '/variables', '/keys/anthropic', '/settings/variables', '/session', '/campaigns/3/print'] as $c) {
    [$t, $e] = tr_outil_executer('marketing_module_lire', ['chemin' => $c], $ctx);
    if ($e && str_contains($t, 'fermée')) $fermees[] = $c;
}
ok('marketing_module_lire ferme /keys et /variables (indices de secrets), comme /session et print : rien n\'est envoyé',
    count($fermees) === 6 && count($socialJ()) === $n, implode(', ', $fermees));
[$tl, $el] = tr_outil_executer('social_lire', ['chemin' => '/bilan', 'parametres' => ['periode' => 'semaine']], $ctx);
$js = $socialJ(); $js = end($js) ?: [];
ok('social_lire : par la connexion Social, avec le jeton, jamais rendu', !$el && str_contains($tl, '"posts":12') && str_starts_with((string) ($js['uri'] ?? ''), '/api/v1/social/bilan')
    && ($js['jeton'] ?? '') === TR_TEST_JETON && !str_contains($tl, 'jeton-trooper'), $tl);
$desc = (string) (array_values(array_filter(tr_outils('troop'), fn($o) => $o['name'] === 'social_lire'))[0]['description'] ?? '');
ok('sa description dit la connexion Social (plus de « jeton de service »)', str_contains($desc, 'connexion') && !str_contains($desc, 'jeton de service'), mb_substr($desc, 0, 120));
$social('un-autre-jeton-0123456789abcdef');
[$tl, $el] = tr_outil_executer('social_lire', ['chemin' => '/bilan'], $ctx);
ok('jeton faux sur le Social : « connexion au Social refusée »', $el && str_contains($tl, 'connexion au Social refusée'), $tl);
$social();

echo "Landing, de bout en bout (faux Claude → Troop → faux serveur)\n";
$vider();
tr_parler('Troop, que dit le site public ?');
$jl = array_values(array_filter($cockpit(), fn($x) => str_starts_with($chemin($x), '/landing/')))[0] ?? [];
ok('landing_lire : GET /landing/lp_api.php?r=seasons par la connexion Landing, avec le jeton', ($jl['methode'] ?? '') === 'GET'
    && ($jl['uri'] ?? '') === '/landing/lp_api.php?r=seasons' && ($jl['jeton'] ?? '') === TR_TEST_JETON, json_encode($jl));
ok('… sans cookie ni autre identité, User-Agent trooper ; Claude reçoit la réponse, sans le jeton', ($jl['cookie'] ?? 'x') === '' && ($jl['autre'] ?? 'x') === ''
    && ($jl['agent'] ?? '') === 'trooper' && str_contains($resultatOutil(), 'HTTP 200') && !str_contains((string) file_get_contents("$tmp/claude.jsonl"), 'jeton-trooper'),
    mb_substr($resultatOutil(), 0, 200));

echo "Le client lui-même refuse un chemin encodé ou qui remonte (tr_service)\n";
$vider(); $refuses = [];
foreach (['/stores/%2e%2e/coffre/cles', '/%2E%2E/admin', '/stores%2f..%2fcoffre', '/stores/..', '/stores/../coffre', '/a..b', '/stores/%41'] as $c)
    if ($refus(fn() => tr_service('cockpit', 'GET', $c), InvalidArgumentException::class, 'chemin invalide')) $refuses[] = $c;
ok('% (encodage, %2e%2e) et .. dans le chemin : refusés avant tout envoi', count($refuses) === 7 && $cockpit() === [], implode(', ', $refuses) . ' | ' . json_encode($cockpit()));
[$code] = tr_service('cockpit', 'GET', '/stores?q=caf%C3%A9&p=a..b');
ok('… la requête, elle, garde son encodage (http_build_query) : elle part', $code === 200 && ($cockpit()[0]['uri'] ?? '') === '/consulant_bo/api/cockpit/stores?q=caf%C3%A9&p=a..b', json_encode($cockpit()));

echo "Une redirection n'est jamais suivie\n";
$vider();
[$code, $corps] = tr_service('cockpit', 'GET', '/essai/redirection');
ok('un 302 du cockpit est rendu tel quel, pas suivi : le jeton ne part pas ailleurs', $code === 302 && count($cockpit()) === 1 && $socialJ() === [], "$code " . json_encode($socialJ()));
[$t] = tr_outil_executer('cockpit_lire', ['chemin' => '/essai/redirection'], $ctx);
ok('… et Claude lit « HTTP 302 », sans la page d\'arrivée', str_starts_with($t, 'HTTP 302') && $socialJ() === [], $t);

echo "Une adresse trafiquée en base ne vaut rien\n";
tr_q("UPDATE ai_tro_connexions SET url = 'http://exemple.com/consulant_bo/api/cockpit' WHERE client_id = ? AND type = 'cockpit'", [tr_client()]);
ok('http vers un hôte public : la connexion compte comme absente (cockpit et Formation)', tr_connexion('cockpit') === null && !tr_a_connexion('cockpit') && !tr_a_connexion('formation'));
ok('… plus d\'outil cockpit_lire, et tr_service refuse', !in_array('cockpit_lire', $noms(), true) && $refus(fn() => tr_service('cockpit', 'GET', '/stores'), RuntimeException::class, 'pas de connexion'));
tr_q("UPDATE ai_tro_connexions SET url = 'https://a:b@exemple.com/api/v1/social' WHERE client_id = ? AND type = 'social'", [tr_client()]);
ok('des identifiants dans l\'adresse du Social : absente, son hôte n\'est pas admis pour les images', tr_connexion('social') === null && !tr_visuel_hote_admis('exemple.com'));
tr_test_semer_connexions($pk); $social();
tr_q("UPDATE ai_tro_connexions SET config = ? WHERE client_id = ? AND type = 'cockpit'", [json_encode(['url_formation' => 'http://exemple.com/formation/api/cockpit']), tr_client()]);
ok('une url_formation trafiquée : la Formation est absente, le cockpit reste', tr_connexion('formation') === null && tr_a_connexion('cockpit')
    && !in_array('formation_ecrire', $noms(), true) && in_array('cockpit_lire', $noms(), true));
tr_q("UPDATE ai_tro_connexions SET config = ? WHERE client_id = ? AND type = 'social'", [json_encode(['ds_url' => 'http://exemple.com/']), tr_client()]);
ok('un ds_url trafiqué : ignoré (pas d\'hôte admis pour lui)', !isset(tr_connexion('social')['ds_url']) && !tr_visuel_hote_admis('exemple.com'));
tr_test_semer_connexions($pk); $social();
$l = tr_connexions_liste();
tr_q("UPDATE ai_tro_connexions SET url = 'http://exemple.com/landing' WHERE client_id = ? AND type = 'landing'", [tr_client()]);
$l2 = array_column(tr_connexions_liste(), null, 'type');
ok('Landing en http vers un hôte public : absente, son hôte n\'est pas admis pour les images, et la liste de l\'opérateur le dit (adresse refusée)',
    tr_connexion('landing') === null && !tr_visuel_hote_admis('exemple.com') && ($l2['landing']['permise'] ?? true) === false
    && !array_filter($l, fn($c) => !($c['permise'] ?? false)), json_encode($l2['landing'] ?? null));
tr_test_semer_connexions($pk); $social();

echo "Un jeton mal formé est refusé à l'enregistrement\n";
$sans = function (string $jeton) use ($urlCockpit, $cfgCockpit): bool {
    try { tr_connexion_ecrire('cockpit', $urlCockpit, $cfgCockpit, $jeton); return false; }
    catch (InvalidArgumentException $e) { return !str_contains($e->getMessage(), $jeton) && !str_contains($e->getMessage(), 'X-Autre'); }
};
ok('un retour à la ligne (CR LF, injection d\'en-tête) : refusé, sans le répéter', $sans("jeton-trooper-0123456789\r\nX-Autre: 1"));
ok('trop court (moins de 16 caractères) : refusé', $sans('court-12345'));
ok('une espace ou un caractère hors ASCII : refusé', $sans('jeton trooper 0123456789abcdef') && $sans('jeton-trooper-é-0123456789abcdef'));
ok('… la connexion garde son jeton', (tr_connexion('cockpit')['jeton'] ?? '') === TR_TEST_JETON);

echo "Sans connexion, plus d'outil ; un jeton faux ou absent : refusé en clair\n";
tr_q("UPDATE ai_tro_connexions SET actif = 0 WHERE client_id = ? AND type = 'cockpit'", [tr_client()]);
ok('sans cockpit, plus d\'outil cockpit_lire', !in_array('cockpit_lire', array_column(tr_outils('troop'), 'name'), true));
ok('… ni Formation, ni photos des tâches, ni bibliothèque', !array_intersect(['formation_lire', 'formation_ecrire', 'photos_taches'], $noms()) && tr_api_bibliotheque() === []);
[$t, $e] = tr_outil_executer('cockpit_lire', ['chemin' => '/stores'], $ctx);
ok('… et appelé quand même : « pas de connexion au cockpit pour ce compte »', $e && $t === 'pas de connexion au cockpit pour ce compte', $t);
tr_connexion_ecrire('cockpit', $urlCockpit, $cfgCockpit, 'jeton-faux-0123456789abcdef');
ok('jeton faux : 401 dit clairement', str_contains(tr_outil_executer('cockpit_lire', ['chemin' => '/stores'], $ctx)[0], 'refus'));
$vider();
tr_connexion_ecrire('cockpit', $urlCockpit, $cfgCockpit, '');
[$t, $e] = tr_outil_executer('cockpit_lire', ['chemin' => '/stores'], $ctx);
$j = $cockpit();
ok('sans jeton : aucune identité envoyée, le cockpit répond 401, Troop dit « refusée »', $e && str_contains($t, 'connexion au cockpit refusée') && ($j[0]['jeton'] ?? 'x') === ''
    && ($j[0]['cookie'] ?? 'x') === '' && ($j[0]['autre'] ?? 'x') === '', $t);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
