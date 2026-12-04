<?php
// ============================================================================
//  Trooper — ce qu'une personne lit d'un échec (revue finale du lot 2, I1) : la parole d'une question en erreur, l'erreur
//  d'un sous-agent et le résultat d'une action confirmée ne rangent jamais le texte d'une panne (une requête refusée par
//  la garde, un message de PDO, un chemin du serveur) ; un refus voulu garde le sien ; le détail va au journal du
//  serveur, sans secret (tr_message_personne, src/base.php). Une vraie requête fautive pendant le tour (la garde, la
//  base), un sous-agent dont la conversation a disparu, une action confirmée sur une copie de la base où les connexions
//  cassent à la lecture. SQLite temporaire ; le site derrière la porte provisoire (18959), un faux cockpit qui refuse
//  le jeton de Trooper (18960).
//      php tests/messages_personne.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = tr_test_config('messages_personne');   // le client 1, fixé
$racine = dirname(__DIR__);
tr_moi_poser(tr_dirigeant());
ini_set('error_log', "$tmp/erreurs.log");   // le journal du serveur de ce processus
$journal = fn(): string => (string) @file_get_contents("$tmp/erreurs.log");
/** Un texte qui raconte une panne : de la requête, de PDO, un chemin ou une fonction du code. */
$interne = fn(string $t): bool => preg_match('/SELECT|PDO|SQLSTATE|requête sans client|table inconnue|no such table|\.php|tr_boucle|Argument #/u', $t) === 1;

echo "La règle (tr_message_personne)\n";
$credit = 'Your credit balance is too low to access the Anthropic API. Please go to Plans & Billing to upgrade or purchase credits.';
$cockpit = 'DELETE /formation/modules/12 → HTTP 401 : connexion à la Formation du cockpit refusée (le jeton de Trooper manque ou n\'est plus le bon : à ressaisir sur le serveur).';
$cas = [
    'une saisie refusée (InvalidArgumentException) : son texte' => [new InvalidArgumentException('photo illisible : JPEG, PNG ou WebP'), false, 'photo illisible : JPEG, PNG ou WebP'],
    'une erreur connue d\'Anthropic, là où Claude répond : en français' => [new TrRefusApi($credit, 400, 'invalid_request_error'), true, tr_erreur_lisible($credit)],
    'le refus d\'une autre API (TrRefusApi), hors de Claude : son texte, jamais « la clé Anthropic » pour un 401' => [new TrRefusApi($cockpit, 401, 'cockpit'), false, $cockpit],
    'une panne de la base : « base de données indisponible »' => [new PDOException('SQLSTATE[HY000] [1045] Access denied, password=motdepasse-de-la-base-123'), true, 'base de données indisponible'],
    'une requête refusée par la garde : « erreur du serveur »' => [new LogicException('requête sans client : SELECT * FROM ai_tro_memoire'), true, 'erreur du serveur'],
    'un bogue (TypeError, un chemin du serveur) : « erreur du serveur »' => [new TypeError('tr_boucle(): Argument #1 ($conv) must be of type array, null given, called in /srv/trooper/src/missions.php on line 401'), true, 'erreur du serveur'],
    'toute autre panne : « erreur du serveur »' => [new RuntimeException('cockpit injoignable : token=jeton-du-cockpit-0123456789'), false, 'erreur du serveur'],
];
foreach ($cas as $quoi => [$e, $anthropic, $attendu]) {
    $m = tr_message_personne($e, 'essai', $anthropic);
    ok($quoi, $m === $attendu, $m);
}
ok('… le détail au journal du serveur (d\'où, la classe, le message), sans secret', str_contains($journal(), 'trooper essai : PDOException : SQLSTATE[HY000] [1045] Access denied')
    && str_contains($journal(), 'trooper essai : LogicException : requête sans client : SELECT * FROM ai_tro_memoire') && !str_contains($journal(), 'motdepasse-de-la-base-123')
    && !str_contains($journal(), 'jeton-du-cockpit-0123456789'), mb_substr($journal(), -600));

echo "Une question qui échoue pendant son tour\n";
/** Une question dont le tour échoue sur $f (une vraie requête fautive, à l'annonce de l'effort, dans le tour) : sa ligne. */
$question = function (callable $f): array {
    try { tr_parler('note une idée, puis tombe', function (string $t) use ($f): void { if ($t === 'effort') $f(); }); } catch (Throwable $e) { }
    return (array) tr_un('SELECT statut, parole FROM ai_tro_questions WHERE client_id = ? ORDER BY id DESC LIMIT 1', [tr_client()]);
};
$qGarde = $question(fn() => tr_tous('SELECT * FROM ai_tro_memoire'));   // la garde : « requête sans client : SELECT … »
$qBase = $question(fn() => tr_q_brut('SELECT * FROM ai_tro_table_absente WHERE id = 1'));   // la base : PDOException
ok('une erreur de la garde : la parole rangée dit « erreur du serveur », ni « SELECT », ni « requête sans client »', ($qGarde['statut'] ?? '') === 'erreur'
    && ($qGarde['parole'] ?? '') === 'erreur du serveur' && !$interne((string) ($qGarde['parole'] ?? '')), json_encode($qGarde, JSON_UNESCAPED_UNICODE));
ok('une erreur de la base : « base de données indisponible », ni « PDO », ni « SQLSTATE »', ($qBase['statut'] ?? '') === 'erreur'
    && ($qBase['parole'] ?? '') === 'base de données indisponible' && !$interne((string) ($qBase['parole'] ?? '')), json_encode($qBase, JSON_UNESCAPED_UNICODE));
ok('… leur détail est au journal du serveur', str_contains($journal(), 'requête sans client : SELECT * FROM ai_tro_memoire') && str_contains($journal(), 'no such table: ai_tro_table_absente'),
    mb_substr($journal(), -500));
$qRefus = $question(fn() => throw new InvalidArgumentException('photo illisible : JPEG, PNG ou WebP'));
$qClaude = $question(fn() => throw new TrRefusApi($credit, 400, 'invalid_request_error'));
ok('un refus voulu garde son texte ; une erreur connue d\'Anthropic se dit en français', ($qRefus['parole'] ?? '') === 'photo illisible : JPEG, PNG ou WebP'
    && str_starts_with((string) ($qClaude['parole'] ?? ''), 'Plus de crédit chez Anthropic'), json_encode([$qRefus, $qClaude], JSON_UNESCAPED_UNICODE));

echo "Un sous-agent qui échoue\n";
$m = tr_inserer('ai_tro_missions', ['genre' => 'sousagent', 'titre' => 'sa conversation a disparu', 'consigne' => 'rien', 'statut' => 'lance',
    'conversation_id' => 999999, 'personne_id' => (int) tr_dirigeant()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
tr_worker($m);
$mi = (array) tr_un('SELECT statut, erreur FROM ai_tro_missions WHERE id = ? AND client_id = ?', [$m, tr_client()]);
ok('sa conversation disparue (un bogue, TypeError) : la mission dit « erreur du serveur », sans chemin ni fonction du code', ($mi['statut'] ?? '') === 'erreur'
    && ($mi['erreur'] ?? '') === 'erreur du serveur' && !$interne((string) ($mi['erreur'] ?? '')), json_encode($mi, JSON_UNESCAPED_UNICODE));
ok('… la cause au journal du serveur', str_contains($journal(), "trooper worker #$m : TypeError : tr_boucle()"), mb_substr($journal(), -400));

echo "Une action confirmée qui échoue (questions.php)\n";
// Le cockpit du client refuse le jeton de Trooper (un autre jeton exigé) : la suppression confirmée échoue sur un refus
// voulu, dit en clair. Puis la même confirmation sur une copie de la base où la lecture des connexions casse.
putenv('FAUX_COCKPIT_JOURNAL=' . "$tmp/cockpit.jsonl");
putenv('FAUX_COCKPIT_JETON=un-autre-jeton-que-celui-de-trooper-0123');
tr_test_serveur(__DIR__ . '/faux_cockpit.php', 18960, $tmp);
putenv('FAUX_COCKPIT_JOURNAL'); putenv('FAUX_COCKPIT_JETON');
tr_connexion_ecrire('cockpit', 'http://127.0.0.1:18960/consulant_bo/api/cockpit', ['url_formation' => 'http://127.0.0.1:18960/formation/api/cockpit'], TR_TEST_JETON);
$action = fn(): int => tr_inserer('ai_tro_actions', ['genre' => 'formation', 'statut' => 'attente', 'titre' => 'Supprimer le module 12',
    'params' => json_encode(['methode' => 'DELETE', 'chemin' => '/formation/modules/12']), 'personne_id' => (int) tr_dirigeant()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$a1 = $action(); $a2 = $action();
$secret = bin2hex(random_bytes(24));
$sid = tr_inserer('ai_tro_sessions', ['personne_id' => (int) tr_dirigeant()['id'], 'empreinte' => hash('sha256', $secret), 'realm' => 'admin', 'jeton' => '',
    'renouvellement' => '', 'jeton_expire' => 0, 'expire' => date('Y-m-d H:i:s', time() + 3600), 'cree' => tr_maintenant(), 'vu' => tr_maintenant()]);
$confirmer = function (int $id) use ($sid, $secret): array {
    $ch = curl_init('http://127.0.0.1:18959/api/questions.php');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['op' => 'confirmer', 'id' => $id]), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
        CURLOPT_USERPWD => 'trooper:porte', CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1', "Cookie: troop_s=$sid.$secret"]]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, $r];
};
// la copie de la base, avant toute confirmation : ai_tro_connexions y devient une vue dont la colonne config casse à la lecture
tr_pdo()->exec("VACUUM INTO '$tmp/connexions-cassees.sqlite'");
$cb = new PDO("sqlite:$tmp/connexions-cassees.sqlite", '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$cb->exec('ALTER TABLE ai_tro_connexions RENAME TO ai_tro_connexions_vraie');
$cols = array_column($cb->query('PRAGMA table_info(ai_tro_connexions_vraie)')->fetchAll(PDO::FETCH_ASSOC), 'name');
$cb->exec('CREATE VIEW ai_tro_connexions AS SELECT ' . implode(', ', array_map(fn($x) => $x === 'config' ? "json_extract('{', '\$') AS config" : $x, $cols)) . ' FROM ai_tro_connexions_vraie');
$cb = null;
$site = tr_test_serveur(__DIR__ . '/faux_porte.php', 18959, $tmp, "$racine/public");
[$c1, $r1] = $confirmer($a1);
$res1 = (array) tr_un('SELECT statut, resultat FROM ai_tro_actions WHERE id = ? AND client_id = ?', [$a1, tr_client()]);
ok('le cockpit refuse le jeton (un refus voulu, TrRefusApi) : le résultat de l\'action le dit en clair, pas « erreur du serveur » ni « la clé Anthropic »', $c1 === 200
    && ($res1['statut'] ?? '') === 'erreur' && str_starts_with((string) ($res1['resultat'] ?? ''), 'DELETE /formation/modules/12 → HTTP 401 : connexion à la Formation du cockpit refusée')
    && !str_contains((string) $res1['resultat'], 'Anthropic'), "$c1 " . json_encode($res1, JSON_UNESCAPED_UNICODE));
tr_test_arreter($site);
file_put_contents("$tmp/config-cassee.php", '<?php return ' . var_export(['dsn' => "sqlite:$tmp/connexions-cassees.sqlite"] + (require "$tmp/config.php"), true) . ";\n");
putenv("TROOPER_CONFIG=$tmp/config-cassee.php");
$site = tr_test_serveur(__DIR__ . '/faux_porte.php', 18959, $tmp, "$racine/public");
putenv("TROOPER_CONFIG=$tmp/config.php");
[$c2, $r2] = $confirmer($a2);
$res2 = (array) (new PDO("sqlite:$tmp/connexions-cassees.sqlite", '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]))
    ->query("SELECT statut, resultat FROM ai_tro_actions WHERE id = $a2")->fetch();
ok('la lecture des connexions casse (la base) : le résultat de l\'action dit « base de données indisponible », sans le texte de PDO', $c2 === 200
    && ($res2['statut'] ?? '') === 'erreur' && ($res2['resultat'] ?? '') === 'base de données indisponible' && !$interne((string) ($res2['resultat'] ?? '')),
    "$c2 " . json_encode($res2, JSON_UNESCAPED_UNICODE));
tr_test_arreter($site);
$logSite = (string) @file_get_contents($site['log']);
ok('… la cause au journal du site', str_contains($logSite, "trooper action #$a2 : PDOException") && str_contains($logSite, 'malformed JSON'), mb_substr($logSite, -400));

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
