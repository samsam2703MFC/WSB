<?php
// ============================================================================
//  Trooper — ce qu'une personne lit d'un échec (revue finale du lot 2, I1) : la parole d'une question en erreur, l'erreur
//  d'un sous-agent et le résultat d'une action confirmée ne rangent jamais le texte d'une panne (une requête refusée par
//  la garde, un message de PDO, un chemin du serveur) ; un refus voulu garde le sien ; le détail va au journal du
//  serveur, sans secret et une fois (tr_message_personne, src/base.php). Une vraie requête fautive pendant le tour (la
//  garde, la base), un sous-agent dont la conversation a disparu, une action confirmée sur une copie de la base où les
//  connexions cassent à la lecture ; puis (ménage du lot 2) un post Facebook confirmé que le Social refuse ou dont la
//  base casse, une écriture de la Formation sans connexion, ou à laquelle elle répond 503 ou 403. SQLite temporaire ;
//  le site derrière la porte provisoire (18959), un faux cockpit qui refuse le jeton de Trooper (18960), un faux Social
//  (18962), un faux cockpit qui l'accepte (18963) ; enfin un Social injoignable (18964, rien n'y écoute) pour les outils,
//  un contrôle et les jauges.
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
// parler.php reçoit la panne du tour (relancée) et la dit à l'écran par tr_message_personne, comme le tour : une seule
// ligne au journal du serveur pour une seule panne.
$panne = null;
try { tr_parler('note une idée, puis tombe', function (string $t): void { if ($t === 'effort') throw new RuntimeException('panne-unique-du-tour-4242'); }); }
catch (Throwable $panne) { }
$dit = $panne !== null ? tr_message_personne($panne, 'parler', true) : '';
ok('une question ratée : une seule ligne au journal du serveur (le tour la dit, parler.php ne la redit pas) ; l\'écran lit « erreur du serveur »',
    $dit === 'erreur du serveur' && substr_count($journal(), 'panne-unique-du-tour-4242') === 1, mb_substr($journal(), -400));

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
/** Une suppression de la Formation en attente ($chemin : celui de l'action). */
$action = fn(string $chemin = '/formation/modules/12'): int => tr_inserer('ai_tro_actions', ['genre' => 'formation', 'statut' => 'attente', 'titre' => 'Supprimer le module 12',
    'params' => json_encode(['methode' => 'DELETE', 'chemin' => $chemin]), 'personne_id' => (int) tr_dirigeant()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$a1 = $action(); $a2 = $action();
$secret = bin2hex(random_bytes(24));
$sid = tr_inserer('ai_tro_sessions', ['personne_id' => (int) tr_dirigeant()['id'], 'empreinte' => hash('sha256', $secret), 'realm' => 'admin', 'jeton' => '',
    'renouvellement' => '', 'jeton_expire' => 0, 'expire' => date('Y-m-d H:i:s', time() + 3600), 'cree' => tr_maintenant(), 'vu' => tr_maintenant()]);
/** Le site derrière la porte provisoire (18959), sur la base de $config (celle du test par défaut). */
$site = function (?string $config = null) use ($tmp, $racine): array {
    putenv('TROOPER_CONFIG=' . ($config ?? "$tmp/config.php"));
    $s = tr_test_serveur(__DIR__ . '/faux_porte.php', 18959, $tmp, "$racine/public");
    putenv("TROOPER_CONFIG=$tmp/config.php");
    return $s;
};
$confirmer = function (int $id) use ($sid, $secret): array {
    $ch = curl_init('http://127.0.0.1:18959/api/questions.php');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['op' => 'confirmer', 'id' => $id]), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
        CURLOPT_USERPWD => 'trooper:porte', CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1', "Cookie: troop_s=$sid.$secret"]]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, $r];
};
/** Une copie de la base où ai_tro_connexions devient une vue dont la colonne config casse à la lecture : sa configuration.
 *  Faite avant la confirmation : l'action y est encore en attente. */
$copieCassee = function (string $nom) use ($tmp): string {
    tr_pdo()->exec("VACUUM INTO '$tmp/$nom.sqlite'");
    $cb = new PDO("sqlite:$tmp/$nom.sqlite", '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $cb->exec('ALTER TABLE ai_tro_connexions RENAME TO ai_tro_connexions_vraie');
    $cols = array_column($cb->query('PRAGMA table_info(ai_tro_connexions_vraie)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    $cb->exec('CREATE VIEW ai_tro_connexions AS SELECT ' . implode(', ', array_map(fn($x) => $x === 'config' ? "json_extract('{', '\$') AS config" : $x, $cols)) . ' FROM ai_tro_connexions_vraie');
    $cb = null;
    file_put_contents("$tmp/config-$nom.php", '<?php return ' . var_export(['dsn' => "sqlite:$tmp/$nom.sqlite"] + (require "$tmp/config.php"), true) . ";\n");
    return "$tmp/config-$nom.php";
};
/** L'action dans la base de $config : [statut, resultat]. */
$ligneAction = fn(int $id, ?string $config = null): array => (array) (new PDO((require $config ?? "$tmp/config.php")['dsn'], '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]))->query("SELECT statut, resultat FROM ai_tro_actions WHERE id = $id")->fetch();
$configCassee = $copieCassee('connexions-cassees');
$s = $site();
[$c1, $r1] = $confirmer($a1);
$res1 = $ligneAction($a1);
ok('le cockpit refuse le jeton (un refus voulu, TrRefusApi) : le résultat de l\'action le dit en clair, pas « erreur du serveur » ni « la clé Anthropic »', $c1 === 200
    && ($res1['statut'] ?? '') === 'erreur' && str_starts_with((string) ($res1['resultat'] ?? ''), 'DELETE /formation/modules/12 → HTTP 401 : connexion à la Formation du cockpit refusée')
    && !str_contains((string) $res1['resultat'], 'Anthropic'), "$c1 " . json_encode($res1, JSON_UNESCAPED_UNICODE));
tr_test_arreter($s);
$s = $site($configCassee);
[$c2, $r2] = $confirmer($a2);
$res2 = $ligneAction($a2, $configCassee);
ok('la lecture des connexions casse (la base) : le résultat de l\'action dit « base de données indisponible », sans le texte de PDO', $c2 === 200
    && ($res2['statut'] ?? '') === 'erreur' && ($res2['resultat'] ?? '') === 'base de données indisponible' && !$interne((string) ($res2['resultat'] ?? '')),
    "$c2 " . json_encode($res2, JSON_UNESCAPED_UNICODE));
tr_test_arreter($s);
$logSite = (string) @file_get_contents($s['log']);
ok('… la cause au journal du site', str_contains($logSite, "trooper action #$a2 : PDOException") && str_contains($logSite, 'malformed JSON'), mb_substr($logSite, -400));

echo "Le refus d'une API garde son texte, sa panne jamais (Facebook, la Formation)\n";
// Le Social (18962) refuse de programmer un post dont l'heure est passée : un refus qu'il formule. La Formation d'un
// cockpit qui accepte le jeton de Trooper (18963) répond le code et le corps que le test lui demande.
putenv("FAUX_SOCIAL_ETAT=$tmp/social.json");
tr_test_serveur(__DIR__ . '/faux_social.php', 18962, $tmp);
putenv('FAUX_SOCIAL_ETAT');
putenv("FAUX_COCKPIT_JOURNAL=$tmp/formation.jsonl");
tr_test_serveur(__DIR__ . '/faux_cockpit.php', 18963, $tmp);
putenv('FAUX_COCKPIT_JOURNAL');
tr_connexion_ecrire('social', 'http://127.0.0.1:18962/api/v1/social', [], TR_TEST_JETON);
$post = (string) (tr_social('POST', '/integration/posts', ['texte' => 'La galette est là', 'pages' => ['marque']])[1]['post']['id'] ?? '');
$texteRefusSocial = 'l’heure doit être à venir';   // tel que le Social le formule (faux_social.php)
/** Une action confirmée par la page, sur la base de $config : son résultat. */
$resultat = function (int $id, ?string $config = null) use ($site, $confirmer, $ligneAction): string {
    $s = $site($config);
    $confirmer($id);
    tr_test_arreter($s);
    return (string) ($ligneAction($id, $config)['resultat'] ?? '');
};
/** Le post confirmé, programmé hier ; 'panne-base' : sur une copie de la base où la lecture des connexions casse. */
$resultatFacebook = function (string $cas) use ($post, $resultat, $copieCassee): string {
    $id = tr_inserer('ai_tro_actions', ['genre' => 'facebook', 'statut' => 'attente', 'titre' => 'Post Facebook sur la marque',
        'params' => json_encode(['post' => $post, 'titre' => 'La galette', 'pages' => [['id' => 'marque', 'nom' => 'Client 1']],
            'programme' => ['date' => date('Y-m-d', time() - 86400), 'heure' => '10:00']]),
        'personne_id' => (int) tr_dirigeant()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    return $resultat($id, $cas === 'panne-base' ? $copieCassee("facebook-$id") : null);
};
/** Une suppression de la Formation confirmée quand le cockpit du client n'a pas d'adresse de la Formation. */
$resultatFormationSansConnexion = function () use ($action, $resultat): string {
    tr_connexion_ecrire('cockpit', 'http://127.0.0.1:18963/consulant_bo/api/cockpit', [], TR_TEST_JETON);
    return $resultat($action());
};
/** Une écriture de la Formation confirmée, à laquelle la Formation répond $code et $corps. */
$sortieOutil = function (int $code, string $corps) use ($action, $resultat): string {
    tr_connexion_ecrire('cockpit', 'http://127.0.0.1:18963/consulant_bo/api/cockpit', ['url_formation' => 'http://127.0.0.1:18963/formation/api/cockpit'], TR_TEST_JETON);
    return $resultat($action("/formation/reponse/$code/$corps"));
};
ok('facebook : une panne interne ne range pas son texte', !preg_match('/SQLSTATE|PDO|SELECT/', $resultatFacebook('panne-base')));
ok('facebook : un refus de Social garde son texte', str_contains($resultatFacebook('refus-social'), $texteRefusSocial));
ok('formation sans connexion : « pas de connexion » lisible', str_contains($resultatFormationSansConnexion(), 'pas de connexion'));
ok('cockpit 503 : rien du corps', !str_contains($sortieOutil(503, 'corps-du-503'), 'corps-du-503'));
ok('cockpit 403 : le refus dit', str_contains($sortieOutil(403, ''), 'refus'));
// les deux pannes ci-dessus disent bien quelque chose (une chaîne vide passerait les tests « rien de … »)
$pb = $resultatFacebook('panne-base'); $s503 = $sortieOutil(503, 'corps-du-503');
ok('… ce que la personne lit : « base de données indisponible » (Facebook, la base), « erreur du serveur » (la Formation en 503)',
    $pb === 'base de données indisponible' && $s503 === 'erreur du serveur', "$pb / $s503");

echo "Un outil, un contrôle, une jauge : une application injoignable\n";
// Le Social du client ne répond pas (18964 : rien n'y écoute). Ce que Claude reçoit de publier_post_facebook, et
// l'erreur d'une ligne de contrôle (le back office la montre), ne disent ni l'hôte ni le port ; le journal du serveur, si.
tr_connexion_ecrire('social', 'http://127.0.0.1:18964/api/v1/social', [], TR_TEST_JETON);
$qPoste = tr_inserer('ai_tro_questions', ['texte' => 'poste-le', 'statut' => 'en_cours', 'personne_id' => (int) tr_dirigeant()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$aPoste = tr_inserer('ai_tro_actions', ['question_id' => $qPoste, 'genre' => 'facebook', 'statut' => 'attente', 'titre' => 'Post Facebook sur la marque',
    'params' => json_encode(['post' => 'troop-1', 'titre' => 'La galette', 'pages' => [['id' => 'marque', 'nom' => 'Client 1']]]),
    'personne_id' => (int) tr_dirigeant()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
[$sortiePoste, $errPoste] = tr_outil_executer('publier_post_facebook', ['action' => $aPoste], ['question_id' => $qPoste]);
$hote = fn(string $t): bool => str_contains($t, '127.0.0.1') || str_contains($t, '18964');
ok('publier_post_facebook, le Social injoignable : le résultat d\'outil ne dit ni hôte ni port (« erreur du serveur ») ; le journal du serveur, si',
    $errPoste === true && $sortiePoste === 'Publication refusée : erreur du serveur' && !$hote($sortiePoste)
    && preg_match('/injoignable[^\n]*127\.0\.0\.1[^\n]*18964/', $journal()) === 1, $sortiePoste);
$ctrl = tr_inserer('ai_tro_controles', ['poste' => 'marketing', 'question' => 'Le bilan du Social a-t-il des posts ?', 'source' => 'social', 'chemin' => '/bilan',
    'champ' => 'posts', 'operateur' => '>', 'valeur' => '0', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$lignesCtrl = tr_controle_verifier((array) tr_un('SELECT * FROM ai_tro_controles WHERE id = ? AND client_id = ?', [$ctrl, tr_client()]), false);
$rangeCtrl = (string) tr_val('SELECT dernier FROM ai_tro_controles WHERE id = ? AND client_id = ?', [$ctrl, tr_client()]);
ok('tr_controle_verifier, le Social injoignable : l\'erreur de la ligne (et ce qui est rangé) ne dit ni hôte ni port (« erreur du serveur ») ; le journal du serveur, si',
    count($lignesCtrl) === 1 && ($lignesCtrl[0]['erreur'] ?? '') === 'erreur du serveur' && !$hote($rangeCtrl) && $rangeCtrl !== ''
    && str_contains($journal(), "trooper contrôle #$ctrl : RuntimeException : « social » injoignable"), json_encode($lignesCtrl, JSON_UNESCAPED_UNICODE));
// Toute panne d'un outil (la gestion d'erreur générale de tr_outil_executer) : « échec : erreur du serveur » pour Claude.
[$sortieLire, $errLire] = tr_outil_executer('social_lire', ['chemin' => '/bilan'], []);
ok('un outil (social_lire), le Social injoignable : « échec : erreur du serveur », ni hôte ni port ; le journal du serveur, si',
    $errLire === true && $sortieLire === 'échec : erreur du serveur' && !$hote($sortieLire)
    && preg_match('/trooper outil social_lire : RuntimeException : « social » injoignable[^\n]*127\.0\.0\.1[^\n]*18964/', $journal()) === 1, $sortieLire);
// Les jauges : une question « chiffre » lue au Social injoignable ; une question oui / non dont la mesure perd la base.
$jauge = tr_jauge_mesurer_un(['id' => 'essai', 'source' => 'social', 'chemin' => '/bilan', 'champ' => 'posts', 'liste' => '', 'agregat' => 'somme', 'op' => '', 'b' => null]);
ok('une jauge (chiffre), le Social injoignable : son erreur ne dit ni hôte ni port (« A : erreur du serveur ») ; le journal du serveur, si',
    $jauge['erreur'] === 'A : erreur du serveur' && $jauge['valeur'] === null && !$hote(json_encode($jauge))
    && str_contains($journal(), 'trooper jauge : RuntimeException : « social » injoignable'), json_encode($jauge, JSON_UNESCAPED_UNICODE));
$ligneCtrl = (array) tr_un('SELECT * FROM ai_tro_controles WHERE id = ? AND client_id = ?', [$ctrl, tr_client()]);
$ouiNon = tr_ctrl_mesurer($ligneCtrl);
tr_q_brut('ALTER TABLE ai_tro_controles RENAME TO ai_tro_controles_cachee');   // la base perdue pendant la mesure (l'écriture du contrôle)
try { $ouiNonBase = tr_ctrl_mesurer($ligneCtrl); } finally { tr_q_brut('ALTER TABLE ai_tro_controles_cachee RENAME TO ai_tro_controles'); }
ok('une jauge (oui / non), le Social injoignable : « erreur du serveur » ; la base perdue pendant sa mesure : « base de données indisponible », ni SQLSTATE, ni hôte, ni port',
    $ouiNon['erreur'] === 'erreur du serveur' && $ouiNonBase['erreur'] === 'base de données indisponible' && !$hote(json_encode([$ouiNon, $ouiNonBase])) && !$interne($ouiNonBase['erreur'])
    && str_contains($journal(), "trooper jauge, contrôle #$ctrl : PDOException : SQLSTATE"), json_encode([$ouiNon['erreur'], $ouiNonBase['erreur']], JSON_UNESCAPED_UNICODE));

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
