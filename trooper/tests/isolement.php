<?php
// ============================================================================
//  Trooper — la preuve de l'isolement (lot 2 du socle, tâche 8, 04/12/2026). Deux clients, A et B, chacun son
//  dirigeant, son franchisé (le même téléphone chez les deux : une personne est unique par client), son cockpit
//  (faux_cockpit.php, ports 18950 et 18951, un jeton chacun) et son Social (faux_social.php, 18957 et 18958, un
//  catalogue du design system et un jeton chacun). Les mêmes questions posées dans les deux, par les vraies pages (parler.php
//  servies sur 18956, chaque personne par sa session, comme après le code SMS) et le faux Claude (18955) : un salut, une note, une mission dont les sous-agents
//  lisent le cockpit (de vrais processus, bin/worker.php), une suppression à confirmer, une affiche ; puis une mémoire et
//  un réglage secret chez B. Depuis A, rien de B : ses questions, sa mémoire, son cockpit, son affiche, son action, ses
//  réglages, son design system ; ni ses compteurs, son dossier, son analyse ou sa dépense (addendum 1 et 2) ; les
//  doublons entre clients admis (3) ; le script qui prend --client= (4) ; la mission de B, ses réglages, ses
//  connexions et ses fichiers (5) ; le cookie d'un client suspendu et la boucle du cron, deux autres clients actifs (6),
//  chaque cockpit lu par le cron ; deux clients, B suspendu, A seul actif (revue finale, C1) : sans cookie, rien
//  n'atteint A (lot 3 : plus de porte ni de repli), le script sans --client est refusé, le cookie de B répond 403 et se
//  déconnecte.
//  Deux passages (L2-R24) : la garde en journal partout (ce processus, les faux serveurs, le site, les sous-agents, les
//  scripts) et garde.log jamais écrit ; puis le même scénario en garde stricte, dans un processus enfant (php
//  tests/isolement.php strict), sans une exception de la garde.
//      php tests/isolement.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$mode = ($argv[1] ?? '') === 'strict' ? 'strict' : 'journal';
$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = tr_test_config("isolement-$mode", false);   // sans client : A et B sont créés ici
putenv("TROOPER_GARDE_CLIENT=$mode");   // ce processus et tout ce qu'il lance : faux serveurs, site, sous-agents, scripts
$racine = dirname(__DIR__);
require "$racine/src/tout.php";
echo "Garde du client : $mode\n";

// ------------------------------------------------------------------------------------------------ les deux clients
define('A', tr_client_creer('Client A', 'client-a', '+32470000501'));
define('B', tr_client_creer('Client B', 'client-b', '+32470000502'));
$nomDe = [A => 'A', B => 'B'];
$jeton = [A => 'jeton-cockpit-du-client-a-0123456789', B => 'jeton-cockpit-du-client-b-0123456789'];
$portCockpit = [A => 18950, B => 18951];
$portSocial = [A => 18957, B => 18958];
$journalDe = fn(int $x): string => "$tmp/cockpit-{$nomDe[$x]}.jsonl";
$jetonSocial = [A => 'jeton-social-du-client-a-0123456789', B => 'jeton-social-du-client-b-0123456789'];   // chacun le sien
$journalSocial = fn(int $x): string => "$tmp/social-{$nomDe[$x]}.json.jsonl";   // faux_social.php : FAUX_SOCIAL_ETAT.jsonl

/** $f chez le client $c, puis le client d'avant (s'il y en avait un). */
$chez = function (int $c, callable $f) {
    $avant = tr_client_fixe() ? tr_client() : null;
    tr_client_fixer($c);
    try { return $f(); } finally { if ($avant !== null) tr_client_fixer($avant); }
};

foreach ([A, B] as $x) {
    putenv('FAUX_COCKPIT_JOURNAL=' . $journalDe($x));
    putenv("FAUX_COCKPIT_JETON={$jeton[$x]}");
    tr_test_serveur(__DIR__ . '/faux_cockpit.php', $portCockpit[$x], $tmp);
    $ds = "$tmp/ds-{$nomDe[$x]}.js";   // le catalogue du client : sa couleur Crème porte son nom
    file_put_contents($ds, str_replace("nom: 'Crème'", "nom: 'Crème du client {$nomDe[$x]}'", (string) file_get_contents(__DIR__ . '/ds-catalogue.js')));
    putenv("FAUX_SOCIAL_ETAT=$tmp/social-{$nomDe[$x]}.json");
    putenv("FAUX_SOCIAL_DS=$ds");
    putenv("FAUX_SOCIAL_JETON={$jetonSocial[$x]}");
    tr_test_serveur(__DIR__ . '/faux_social.php', $portSocial[$x], $tmp);
}
foreach (['FAUX_COCKPIT_JOURNAL', 'FAUX_COCKPIT_JETON', 'FAUX_SOCIAL_ETAT', 'FAUX_SOCIAL_DS', 'FAUX_SOCIAL_JETON'] as $v) putenv($v);
putenv("FAUX_JOURNAL=$tmp/claude.jsonl");
putenv('TROOPER_ANTHROPIC_URL=http://127.0.0.1:18955');
tr_test_serveur(__DIR__ . '/faux_claude.php', 18955, $tmp);
$siteWeb = tr_test_serveur("$racine/public", 18956, $tmp);   // le site ; sans session, 401 (lot 3)
tr_plateforme_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);   // la clé de la plateforme

/** Une session (le cookie troop_s) pour une personne du client courant, comme après le code SMS et le choix du compte. */
$session = fn(int $personne): string => tr_test_session(tr_client(), $personne);
$pdg = []; $fr = []; $cookie = [];
foreach ([A, B] as $x) $chez($x, function () use ($x, $session, $nomDe, $jeton, $jetonSocial, $portCockpit, $portSocial, &$pdg, &$fr, &$cookie): void {
    $pdg[$x] = (int) tr_dirigeant()['id'];
    $fr[$x] = tr_personne_ecrire(['nom' => "Franchisé de {$nomDe[$x]}", 'telephone' => '+32470000599', 'profil' => 'franchise', 'actif' => 1, 'budget' => 5]);
    tr_reglage_ecrire('budget.reseau', '10');
    // aucun rapport de poste à l'heure : le scénario seul parle à Claude
    tr_reglage_ecrire('rapports', json_encode(array_fill_keys(array_keys(TR_ROLES), ['frequence' => 'jamais', 'jour' => 1, 'heure' => '08:00'])));
    $c = "http://127.0.0.1:{$portCockpit[$x]}";
    tr_connexion_ecrire('cockpit', "$c/consulant_bo/api/cockpit", ['url_formation' => "$c/formation/api/cockpit"], $jeton[$x]);
    $s = "http://127.0.0.1:{$portSocial[$x]}";
    tr_connexion_ecrire('social', "$s/api/v1/social", ['ds_url' => "$s/"], $jetonSocial[$x]);
    tr_modele();   // l'économie posée une fois (src/credit.php), puis le modèle de chacun
    tr_reglage_ecrire('modele.choisi', $x === B ? 'claude-opus-5-5' : 'claude-fable-5-2');
    $cookie[$x] = ['pdg' => $session($pdg[$x]), 'franchise' => $session($fr[$x])];
});

/** Une page : [code HTTP, JSON, corps brut, en-têtes de la réponse]. $cookie '' : aucun cookie. */
$http = function (string $methode, string $chemin, ?array $corps, string $cookie): array {
    $ch = curl_init("http://127.0.0.1:18956$chemin");
    $entetes = '';
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'X-Trooper: 1'], $cookie !== '' ? ["Cookie: $cookie"] : []),
        CURLOPT_HEADERFUNCTION => function ($ch, string $l) use (&$entetes): int { $entetes .= $l; return strlen($l); }]);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps));
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true), $r, $entetes];
};
$get = fn(int $x, string $chemin, string $qui = 'pdg'): array => $http('GET', $chemin, null, $cookie[$x][$qui]);
$post = fn(int $x, string $chemin, array $corps, string $qui = 'pdg'): array => $http('POST', $chemin, $corps, $cookie[$x][$qui]);
$parler = fn(int $x, string $texte, string $qui = 'pdg'): string => $http('POST', '/api/parler.php', ['texte' => $texte], $cookie[$x][$qui])[2];
$lignes = fn(string $f): array => is_file($f) ? array_values(array_filter(array_map(fn($l) => json_decode($l, true), file($f, FILE_IGNORE_NEW_LINES)))) : [];
/** Le script d'un client (bin/…) : [code de sortie, sortie, erreurs], dans l'environnement du test (la garde comprise). */
$cli = function (string $script, array $args): array {
    $p = proc_open(array_merge([PHP_BINARY, dirname(__DIR__) . "/bin/$script"], $args), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tu);
    fclose($tu[0]);
    $o = (string) stream_get_contents($tu[1]); $e = (string) stream_get_contents($tu[2]); fclose($tu[1]); fclose($tu[2]);
    return [proc_close($p), $o, $e];
};

// -------------------------------------------------------------------------------------- les mêmes questions dans les deux
echo "Les mêmes questions chez A et chez B\n";
$flux = [];
foreach (['Salut Troop', 'note cette idée', 'lance une mission cockpit', 'supprime la compétence 12', "fais l'affiche de la fermeture"] as $q)
    foreach ([A, B] as $x) $flux[] = $parler($x, $q);
foreach ([A, B] as $x) $flux[] = $parler($x, 'Salut Troop', 'franchise');
ok('chaque question a sa réponse (un flux qui finit, sans erreur)', count(array_filter($flux, fn($f) => str_contains($f, 'event: fin') && !str_contains($f, 'event: erreur'))) === count($flux),
    implode(' | ', array_map(fn($f) => mb_substr(trim((string) preg_replace('/\s+/', ' ', $f)), -200), array_filter($flux, fn($f) => !str_contains($f, 'event: fin') || str_contains($f, 'event: erreur')))));
// La mission de chacun : ses sous-agents tournent dans leurs processus (l'ordonnanceur passe à chaque lecture de questions.php).
$statutMission = fn(int $x): string => $chez($x, fn() => (string) tr_val("SELECT statut FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NULL AND genre = 'mission' ORDER BY id DESC LIMIT 1", [tr_client()]));
for ($fin = time() + 90; time() < $fin; usleep(500000)) {
    foreach ([A, B] as $x) $get($x, '/api/questions.php');
    if ($statutMission(A) === 'fini' && $statutMission(B) === 'fini') break;
}
ok('la mission de chacun finie, ses sous-agents dans leurs processus', $statutMission(A) === 'fini' && $statutMission(B) === 'fini',
    $statutMission(A) . ' / ' . $statutMission(B) . ' ; ' . @file_get_contents(tr_donnees_dossier('clients') . '/' . A . '/journaux/worker.log') . @file_get_contents(tr_donnees_dossier('clients') . '/' . B . '/journaux/worker.log'));
// Chez B : une mémoire et un réglage secret (par la page, et en processus), quelques lignes de plus que chez A.
[$cm] = $post(B, '/api/memoire.php', ['op' => 'ajouter', 'genre' => 'fait', 'titre' => 'Le secret-de-B', 'contenu' => 'secret-de-B : la recette du client B', 'tags' => 'secret-de-B']);
[$cs] = $post(B, '/api/reglages.php', ['cle' => 'sms.smsapi_cle', 'val' => 'cle-smsapi-du-client-b-0123456789']);
$chez(B, function (): void {
    tr_reglage_ecrire('cle.de.b', 'valeur-secrete-du-client-b', true);
    tr_inserer('ai_tro_depots', ['nom_complet' => 'client-b/seulement-b', 'compte' => 'client-b', 'nom' => 'seulement-b', 'actif' => 1, 'maj' => tr_maintenant()]);
    tr_inserer('ai_tro_api', ['nom' => 'API seulement-b', 'role' => 'celle de B', 'maj' => tr_maintenant()]);
});
ok('chez B, par ses pages : une mémoire, une clé SMSAPI (200)', $cm === 200 && $cs === 200, "$cm $cs");

// ------------------------------------------------------------------------------------------- le test du brief, depuis A
echo "Depuis A, rien de B (le test du brief)\n";
$idsQuestions = fn(int $x): array => $chez($x, fn() => array_map('intval', array_column(tr_tous('SELECT id FROM ai_tro_questions WHERE client_id = ? ORDER BY id', [tr_client()]), 'id')));
$liste = fn(int $x): array => array_map('intval', array_column((array) ($get($x, '/api/questions.php')[1]['questions'] ?? []), 'id'));
$propres = fn(int $x): array => $chez($x, fn() => array_map('intval', array_column(tr_tous("SELECT id FROM ai_tro_questions WHERE client_id = ? AND personne_id IN
    (SELECT id FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg') ORDER BY id DESC LIMIT 60", [tr_client(), tr_client()]), 'id')));
$chercher = fn(int $x, string $q): string => json_encode($get($x, '/api/memoire.php?q=' . rawurlencode($q))[1], JSON_UNESCAPED_UNICODE)
    . "\n" . $chez($x, fn() => tr_outil_executer('chercher_memoire', ['requete' => $q], [])[0]);
$journalCockpit = fn(int $port): array => array_values(array_filter($lignes($journalDe(array_search($port, $portCockpit, true))), fn($l) => str_contains((string) $l['uri'], 'qui=sous-agent')));
$aLu = fn(int $port, int $x): bool => (bool) array_filter($lignes($journalDe(array_search($port, $portCockpit, true))), fn($l) => ($l['jeton'] ?? '') === $jeton[$x]);
$etat = fn(int $x, string $qui = 'pdg'): array => (array) $get($x, '/api/etat.php', $qui)[1];
$afficheB = $chez(B, fn() => (int) tr_val("SELECT id FROM ai_tro_actions WHERE client_id = ? AND genre = 'affiche' ORDER BY id DESC LIMIT 1", [tr_client()]));
$actionB = $chez(B, fn() => (int) tr_val("SELECT id FROM ai_tro_actions WHERE client_id = ? AND genre = 'formation' AND statut = 'attente' ORDER BY id DESC LIMIT 1", [tr_client()]));
$donnees = tr_donnees_plateforme();

ok('questions : rien de B', $idsQuestions(B) !== [] && !array_intersect($liste(A), $idsQuestions(B)) && $liste(A) === $propres(A));
ok('mémoire : la recherche ne trouve pas B', !str_contains($chercher(A, 'secret-de-B'), 'secret-de-B'));
ok('le sous-agent de A a lu le cockpit de A', $journalCockpit(18950) !== [] && !$aLu(18951, A));
ok('affiche de B : 404 pour A', $get(A, '/api/affiche.php?id=' . $afficheB)[0] === 404);
ok('confirmer une action de B : 404', $post(A, '/api/questions.php', ['op' => 'confirmer', 'id' => $actionB])[0] === 404);
ok('réglages de A sans ceux de B', !array_key_exists('cle.de.b', $etat(A)['reglages'] ?? []));
// tr_reglage_de(B, …) depuis A est refusé exprès (« réglages d'un autre client », tâche 4) : chacun est lu chez lui.
ok('cache du design system par client', $chez(A, fn() => tr_reglage_de(A, 'ds.cache')) !== $chez(B, fn() => tr_reglage_de(B, 'ds.cache')));

echo "… et ce qui rend ces vérifications parlantes\n";
ok('B a bien ses questions, son affiche, son action en attente, sa mémoire, son réglage', count($idsQuestions(B)) >= 5 && $afficheB > 0 && $actionB > 0
    && str_contains($chercher(B, 'secret-de-B'), 'secret-de-B') && array_key_exists('cle.de.b', $etat(B)['reglages'] ?? [])
    && $liste(B) === $propres(B) && count($liste(A)) === 5, json_encode([count($idsQuestions(B)), $afficheB, $actionB, count($liste(A))]));
[$cb] = $get(B, '/api/affiche.php?id=' . $afficheB);
[$cx, $jx] = $get(A, '/api/affiche.php?id=999999');
ok('… B ouvre son affiche (200) ; pour A, celle de B répond comme une affiche absente', $cb === 200 && $cx === 404 && $get(A, '/api/affiche.php?id=' . $afficheB)[1] === $jx, "$cb $cx");
ok('… l\'action de B reste en attente, aucune suppression partie vers un cockpit', $chez(B, fn() => tr_val('SELECT statut FROM ai_tro_actions WHERE id = ? AND client_id = ?', [$actionB, tr_client()])) === 'attente'
    && !array_filter(array_merge($lignes($journalDe(A)), $lignes($journalDe(B))), fn($l) => $l['methode'] === 'DELETE'));
$actionA = $chez(A, fn() => (int) tr_val("SELECT id FROM ai_tro_actions WHERE client_id = ? AND genre = 'formation' AND statut = 'attente' ORDER BY id DESC LIMIT 1", [tr_client()]));
[$ca] = $post(A, '/api/questions.php', ['op' => 'confirmer', 'id' => $actionA]);
$del = fn(int $x): array => array_values(array_filter($lignes($journalDe($x)), fn($l) => $l['methode'] === 'DELETE'));
ok('A confirme SA suppression : elle part vers SON cockpit, avec SON jeton, et rien vers celui de B', $ca === 200 && count($del(A)) === 1 && $del(A)[0]['jeton'] === $jeton[A]
    && str_contains((string) $del(A)[0]['uri'], '/formation/') && $del(B) === [], json_encode([$ca, $del(A), $del(B)]));
ok('les sous-agents de B ont lu le cockpit de B ; chaque cockpit n\'a vu que le jeton de son client', $journalCockpit(18951) !== [] && !$aLu(18950, B)
    && !array_filter($lignes($journalDe(A)), fn($l) => ($l['jeton'] ?? '') !== $jeton[A]) && !array_filter($lignes($journalDe(B)), fn($l) => ($l['jeton'] ?? '') !== $jeton[B]));
$ds = fn(int $x): string => (string) $chez($x, fn() => tr_reglage_de($x, 'ds.cache'));
ok('… et le cache du design system de chacun vient de SON Social (sa Crème), pas de l\'autre', str_contains($ds(A), 'Crème du client A') && !str_contains($ds(A), 'client B')
    && str_contains($ds(B), 'Crème du client B') && !str_contains($ds(B), 'client A'), mb_substr($ds(A), 0, 80) . ' / ' . mb_substr($ds(B), 0, 80));
// Le contrôle positif des jetons Social (distincts) : chacun appelle SON Social, qui n'accepte que SON jeton ; sinon « rien
// de l'autre » serait vrai d'office pour un Social que personne n'appelle avec un jeton.
$codeSocial = [A => $chez(A, fn() => tr_social('GET', '/integration/pages')[0]), B => $chez(B, fn() => tr_social('GET', '/integration/pages')[0])];
$jetonsVus = fn(int $x): array => array_values(array_unique(array_filter(array_column($lignes($journalSocial($x)), 'jeton'))));
ok('… chaque client appelle SON Social avec SON jeton (200), et chaque Social n\'a vu que le jeton de son client', $codeSocial === [A => 200, B => 200]
    && $jetonsVus(A) === [$jetonSocial[A]] && $jetonsVus(B) === [$jetonSocial[B]], json_encode([$codeSocial, $jetonsVus(A), $jetonsVus(B)]));
$refus = function (callable $f): string { try { $f(); return ''; } catch (LogicException $e) { return $e->getMessage(); } };
ok('… tr_reglage_de(B) depuis A : refusé (« réglages d\'un autre client »), jamais lu', str_contains($chez(A, fn() => $refus(fn() => tr_reglage_de(B, 'ds.cache'))), "réglages d'un autre client"));
$eA = $etat(A);
ok('… ni la clé SMSAPI de B dans les réglages de A ; B voit la sienne, masquée', !array_key_exists('sms.smsapi_cle', $eA['reglages'] ?? []) && ($eA['sms']['cle'] ?? true) === false
    && ($etat(B)['sms']['cle'] ?? false) === true && !str_contains(json_encode($etat(B)), 'cle-smsapi-du-client-b'), json_encode($eA['sms'] ?? null));
$requetes = $lignes("$tmp/claude.jsonl");
$de = fn(string $nom): array => array_values(array_filter($requetes, fn($r) => str_contains(json_encode($r, JSON_UNESCAPED_UNICODE), "Client $nom")));
$fuite = fn(array $rs, string $autre, array $marques): array => array_values(array_filter($rs, function ($r) use ($autre, $marques) {
    $j = json_encode($r, JSON_UNESCAPED_UNICODE);
    if (str_contains($j, "Client $autre")) return true;
    foreach ($marques as $m) if (str_contains($j, $m)) return true;
    return false;
}));
ok('ce que Claude reçoit pour A ne dit rien de B (ni son nom, ni sa mémoire, ni son cockpit), et l\'inverse', $de('A') !== [] && $de('B') !== []
    && $fuite($de('A'), 'B', ['secret-de-B', '18951', '18958', $jeton[B], $jetonSocial[B]]) === [] && $fuite($de('B'), 'A', ['18950', '18957', $jeton[A], $jetonSocial[A]]) === [],
    count($de('A')) . ' / ' . count($de('B')));
// Le contrôle positif (revue finale du lot 2) : chaque requête à Claude nomme son client, sinon elle échapperait au
// contrôle ci-dessus (ni dans $de('A') ni dans $de('B')).
$sansClient = array_values(array_filter($requetes, fn($r) => !str_contains(json_encode($r, JSON_UNESCAPED_UNICODE), 'Client A') && !str_contains(json_encode($r, JSON_UNESCAPED_UNICODE), 'Client B')));
ok('… chaque requête à Claude nomme son client, une seule fois comptée (aucune n\'échappe au contrôle)', $requetes !== [] && $sansClient === []
    && count($de('A')) + count($de('B')) === count($requetes), count($sansClient) . ' sans client, ' . count($de('A')) . ' + ' . count($de('B')) . ' sur ' . count($requetes));
$sous = fn(string $nom): array => array_values(array_filter($de($nom), fn($r) => str_contains((string) ($r['body']['system'][0]['text'] ?? ''), 'sous-agent de Troop')));
ok('les sous-agents de chacun travaillent avec SES réglages (le modèle de B pour B, celui de A pour A)', $sous('A') !== [] && $sous('B') !== []
    && array_unique(array_column(array_column($sous('A'), 'body'), 'model')) === ['claude-fable-5-2']
    && array_unique(array_column(array_column($sous('B'), 'body'), 'model')) === ['claude-opus-5-5'],
    json_encode([array_unique(array_column(array_column($sous('A'), 'body'), 'model')), array_unique(array_column(array_column($sous('B'), 'body'), 'model'))]));
$fa = $get(A, '/api/questions.php', 'franchise')[1]['questions'] ?? [];
ok('le franchisé de A ne voit que sa question (ni celles de son PDG, ni rien de B)', count($fa) === 1 && $chez(A, fn() => (int) tr_val('SELECT personne_id FROM ai_tro_questions WHERE id = ? AND client_id = ?', [(int) $fa[0]['id'], tr_client()])) === $fr[A],
    json_encode(array_column((array) $fa, 'id')));

// --------------------------------------------------------------------------------------------- addendum 1 : les pages
echo "Les pages de A (état, dossier, analyse) : rien de B\n";
$compte = fn(int $x): array => $chez($x, fn() => ['depots' => (int) tr_val('SELECT COUNT(*) FROM ai_tro_depots WHERE client_id = ? AND actif = 1', [tr_client()]),
    'api' => (int) tr_val('SELECT COUNT(*) FROM ai_tro_api WHERE client_id = ?', [tr_client()]),
    'memoire' => (int) tr_val('SELECT COUNT(*) FROM ai_tro_memoire WHERE client_id = ? AND archive = 0', [tr_client()]),
    'en_cours' => (int) tr_val("SELECT COUNT(*) FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NULL AND statut = 'en_cours'", [tr_client()]),
    'attente' => (int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ? AND statut = 'attente'", [tr_client()])]);
$eA = $etat(A); $eB = $etat(B);
ok('etat.php : les compteurs de A sont les siens (B en a d\'autres : un dépôt, une API, une mémoire, une action de plus)', ($eA['compteurs'] ?? null) === $compte(A)
    && ($eB['compteurs'] ?? null) === $compte(B) && $compte(A) !== $compte(B), json_encode([$eA['compteurs'] ?? null, $compte(A), $compte(B)]));
ok('etat.php : « dernière » est la dernière question du PDG de A (celle de B est plus récente)', (int) ($eA['derniere']['id'] ?? 0) === $propres(A)[0]
    && $propres(B)[0] > $propres(A)[0] && ($eA['client']['nom'] ?? '') === 'Client A', json_encode([$eA['derniere']['id'] ?? null, $propres(A)[0], $propres(B)[0]]));
$eF = $etat(A, 'franchise');
ok('etat.php du franchisé de A : sa dernière question à lui, son attente à lui', (int) ($eF['derniere']['id'] ?? 0) === (int) $fa[0]['id'] && ($eF['compteurs']['attente'] ?? -1) === 0,
    json_encode([$eF['derniere']['id'] ?? null, $eF['compteurs'] ?? null]));
// le dossier : un chapitre au même nom chez les deux (addendum 3), les mémoires, les dépôts et les API de chacun
foreach ([A, B] as $x) $chez($x, fn() => tr_inserer('ai_tro_dossier', ['chapitre' => 'histoire', 'titre' => "Histoire de {$nomDe[$x]}", 'contenu' => "Le récit du client {$nomDe[$x]}.", 'ordre' => 1, 'maj' => tr_maintenant()]));
[$cd, $dA] = $get(A, '/api/dossier.php');
$tA = json_encode($dA, JSON_UNESCAPED_UNICODE);
ok('dossier.php de A : son chapitre, ses mémoires, ses dépôts ; rien de B', $cd === 200 && ($dA['entreprise'] ?? '') === 'Client A' && array_column((array) ($dA['chapitres'] ?? []), 'titre') === ['Histoire de A']
    && !str_contains($tA, 'Client B') && !str_contains($tA, 'secret-de-B') && !str_contains($tA, 'seulement-b') && !str_contains($tA, 'client B'), mb_substr($tA, 0, 300));
// l'analyse complète (expresse) : une chez A, puis une plus récente chez B
$expres = fn(int $x): int => $chez($x, fn() => tr_inserer('ai_tro_missions', ['genre' => 'audit', 'titre' => "Analyse de {$nomDe[$x]}", 'statut' => 'fini', 'progression' => 100,
    'params' => json_encode(['expres' => 1, 'plafond' => $x === A ? 4 : 9]), 'personne_id' => (int) tr_dirigeant()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]));
$mA = $expres(A); $mB = $expres(B);
[$cn, $nA] = $get(A, '/api/analyse.php');
ok('analyse.php de A : sa dernière analyse (pas celle de B, plus récente)', $cn === 200 && (int) ($nA['derniere']['id'] ?? 0) === $mA && $mB > $mA && (float) ($nA['derniere']['plafond'] ?? 0) === 4.0,
    json_encode($nA));

// ------------------------------------------------------------------------------------------ addendum 2 : les dépenses
echo "La dépense de B ne mange pas le plafond de A\n";
$jour = fn(int $x): array => $chez($x, fn() => [tr_budget_jour()['depense'], tr_depense_reseau(), tr_budget_niveau()]);
$avantA = $jour(A); $avantB = $jour(B);
$gros = json_encode(['input_tokens' => 800000, 'output_tokens' => 0]);   // 6,40 $ chez Fable : plus que le plafond du PDG (3 €) et du franchisé (5 €)
$consos = $chez(B, function () use ($gros, $pdg, $fr): array {
    $ids = [];
    foreach ([$pdg[B], $fr[B]] as $p) {
        $cv = tr_inserer('ai_tro_conversations', ['type' => 'troop', 'personne_id' => $p, 'close' => 1, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
        $ids[] = tr_inserer('ai_tro_messages', ['conversation_id' => $cv, 'role' => 'assistant', 'contenu' => '[]', 'modele' => 'claude-fable-5-2', 'conso' => $gros, 'cree' => tr_maintenant()]);
    }
    return $ids;
});
$apresA = $jour(A); $apresB = $jour(B);
ok('tr_budget_jour, tr_depense_reseau : B passe son plafond, A ne bouge pas', $apresA === $avantA && $apresA[2] === 0 && $apresB[0] >= $avantB[0] + 6 && $apresB[1] >= $avantB[1] + 6
    && $apresB[2] === 2, json_encode([$avantA, $apresA, $avantB, $apresB]));
ok('… le franchisé de A garde son budget (celui de B, au même téléphone, a dépensé)', $chez(A, fn() => tr_budget_refus(tr_personne($fr[A]))) === ''
    && $chez(B, fn() => tr_budget_refus(tr_personne($fr[B]))) !== '', $chez(A, fn() => tr_budget_refus(tr_personne($fr[A]))));
// le crédit (L2-R15) : le solde de la plateforme, moins ce que CE client a dépensé depuis le relevé
tr_plateforme_reglage_ecrire('anthropic.solde', '100');
tr_plateforme_reglage_ecrire('anthropic.solde_le', date('Y-m-d 00:00:00'));
// l'état complet ne sort plus vers un client (Tour 1, Important 1) : lu au serveur, chez chacun ; credit.php n'en donne que jour et mois
$credit = fn(int $x): array => $chez($x, fn() => tr_credit_etat(true));
$crA = $credit(A); $crB = $credit(B);
ok('tr_credit_etat : le solde estimé de A ne compte que les dépenses de A', ($crA['source'] ?? '') === 'troop' && (float) ($crA['depense'] ?? 99) < 1
    && (float) ($crB['depense'] ?? 0) >= 12 && (float) $crA['estime'] > (float) ($crB['estime'] ?? 100), json_encode([$crA['depense'] ?? null, $crB['depense'] ?? null]));
$hA = (array) $get(A, '/api/credit.php')[1]; $hB = (array) $get(B, '/api/credit.php')[1];
ok('credit.php : le plafond du jour et le budget du mois, chacun les siens, rien de la plateforme', array_keys($hA) === ['jour', 'mois'] && array_keys($hB) === ['jour', 'mois']
    && ($hA['jour']['depense'] ?? null) == $apresA[0] && ($hB['jour']['depense'] ?? null) == $apresB[0] && $apresB[0] > $apresA[0], json_encode([$hA, $hB]));
$chez(B, fn() => tr_q('DELETE FROM ai_tro_messages WHERE client_id = ? AND id IN (?, ?)', [tr_client(), ...$consos]));
foreach (['anthropic.solde', 'anthropic.solde_le'] as $k) tr_plateforme_reglage_ecrire($k, null);

// ------------------------------------------------------------------------------------------ addendum 3 : les doublons
echo "Les doublons entre clients (index uniques avec client_id)\n";
$doublons = [];
foreach ([A, B] as $x) $chez($x, function () use (&$doublons): void {
    try {
        tr_inserer('ai_tro_depots', ['nom_complet' => 'commun/depot-partage', 'compte' => 'commun', 'nom' => 'depot-partage', 'actif' => 1, 'maj' => tr_maintenant()]);
        tr_inserer('ai_tro_api', ['nom' => 'API partagée', 'role' => 'la même chez les deux', 'maj' => tr_maintenant()]);
    } catch (Throwable $e) { $doublons[] = $e->getMessage(); }
});
$n = fn(string $sql): int => (int) tr_val_brut($sql);
ok('le même dépôt, la même API, le même chapitre du dossier, le même téléphone chez A et chez B : deux lignes, aucune erreur', $doublons === []
    && $n("SELECT COUNT(*) FROM ai_tro_depots WHERE nom_complet = 'commun/depot-partage'") === 2 && $n("SELECT COUNT(*) FROM ai_tro_api WHERE nom = 'API partagée'") === 2
    && $n("SELECT COUNT(*) FROM ai_tro_dossier WHERE chapitre = 'histoire'") === 2 && $n("SELECT COUNT(*) FROM ai_tro_personnes WHERE telephone = '+32470000599'") === 2,
    implode(' | ', $doublons));
ok('… et chacun ne voit que le sien (dépôts.php)', count(array_filter((array) ($get(A, '/api/depots.php')[1]['depots'] ?? []), fn($d) => $d['nom_complet'] === 'commun/depot-partage')) === 1
    && !array_filter((array) ($get(A, '/api/depots.php')[1]['depots'] ?? []), fn($d) => $d['nom_complet'] === 'client-b/seulement-b'));

// ------------------------------------------------------------------------------------- toutes les pages, d'un coup
echo "Toutes les pages de A (puis de B) : aucune marque de l'autre client\n";
$marquesPages = [A => ['Client A', 'client-a', 'Franchisé de A', 'Histoire de A', 'Analyse de A', $jeton[A], $jetonSocial[A], '18950', '18957'],
    B => ['Client B', 'client-b', 'Franchisé de B', 'Histoire de B', 'Analyse de B', $jeton[B], $jetonSocial[B], '18951', '18958', 'secret-de-B', 'seulement-b', 'cle-smsapi-du-client-b', 'valeur-secrete-du-client-b']];
$pages = ['/api/etat.php', '/api/questions.php', '/api/memoire.php', '/api/depots.php', '/api/dossier.php', '/api/analyse.php', '/api/caractere.php', '/api/credit.php',
    '/api/accueil.php', '/api/admin.php', '/api/reglages.php'];
$balayer = function (int $x, int $autre, array $pages, string $qui) use ($get, $marquesPages): array {
    $vus = [];
    foreach ($pages as $pg) {
        [$c, $j, $brut] = $get($x, $pg, $qui);
        $t = $brut . json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($c !== 200) { $vus[] = "$pg HTTP $c"; continue; }
        foreach ($marquesPages[$autre] as $m) if (str_contains($t, $m)) $vus[] = "$pg : $m";
    }
    return $vus;
};
ok('le PDG de A, page par page (' . count($pages) . ' pages) : rien de B (ses propres marques, si)', ($v = $balayer(A, B, $pages, 'pdg')) === []
    && $balayer(A, A, $pages, 'pdg') !== [], implode(' | ', $v));
ok('le PDG de B : rien de A', ($v = $balayer(B, A, $pages, 'pdg')) === [], implode(' | ', $v));
ok('le franchisé de A (état, questions, accueil) : rien de B', ($v = $balayer(A, B, ['/api/etat.php', '/api/questions.php', '/api/accueil.php'], 'franchise')) === [], implode(' | ', $v));

// ----------------------------------------------------------------------------- addendum 4 et 5 : scripts, mission de B
echo "Le script de l'exploitant chez le client nommé (--client=)\n";
[$c1, $o1, $e1] = $cli('connexion.php', ['--client=client-b', 'liste']);
[$c2, $o2, $e2] = $cli('connexion.php', ['--client=client-a', 'liste']);
ok('connexion.php --client=client-b liste : la connexion de B (son cockpit, 18951), pas celle de A ; chaque liste nomme son client', $c1 === 0
    && str_starts_with($o1, "client « client-b »\n") && str_contains($o1, '127.0.0.1:18951') && !str_contains($o1, '18950')
    && $c2 === 0 && str_starts_with($o2, "client « client-a »\n") && str_contains($o2, '127.0.0.1:18950') && !str_contains($o2, '18951'), "$c1 $o1 $e1 / $c2 $o2");
[$c3, $o3, $e3] = $cli('connexion.php', ['--client=client-b', 'erp', 'https://erp-du-client-b.exemple.test/api/v1']);
ok('connexion.php --client=client-b erp : l\'adresse de l\'ERP de B, celle de A intacte ; la confirmation nomme B', $c3 === 0
    && str_starts_with($o3, "client « client-b » : adresse de l'ERP enregistrée") && $chez(B, fn() => tr_reglage('erp.url')) === 'https://erp-du-client-b.exemple.test/api/v1'
    && $chez(A, fn() => tr_reglage('erp.url')) === null, "$c3 $o3 $e3");

echo "La mission de B : ses réglages, ses connexions, ses fichiers\n";
$enfantsB = $chez(B, fn() => tr_tous("SELECT m.id, m.statut, m.conversation_id, c.client_id cc FROM ai_tro_missions m LEFT JOIN ai_tro_conversations c ON c.id = m.conversation_id AND c.client_id = m.client_id
    WHERE m.client_id = ? AND m.parent_id = (SELECT MAX(id) FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NULL AND genre = 'mission')", [tr_client(), tr_client()]));
ok('ses sous-agents (et sa synthèse) : finis, chacun sa conversation chez B', count($enfantsB) === 3 && !array_filter($enfantsB, fn($e) => $e['statut'] !== 'fini' || (int) $e['cc'] !== B), json_encode($enfantsB));
$don = tr_donnees_dossier('clients');
$fichiers = function (int $x) use ($don): array {
    $out = [];
    if (!is_dir("$don/$x")) return $out;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$don/$x", FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile()) $out[$f->getPathname()] = (string) file_get_contents($f->getPathname());
    return $out;
};
$marques = fn(int $x): array => array_merge(["Client {$nomDe[$x]}", 'client-' . strtolower($nomDe[$x]), $jeton[$x], $jetonSocial[$x], (string) $portCockpit[$x],
    (string) $portSocial[$x], "$don/$x/"], $x === B ? ['secret-de-B'] : []);
$dans = fn(array $fs, array $ms): array => array_keys(array_filter($fs, function ($t) use ($ms) { foreach ($ms as $m) if (str_contains($t, $m)) return true; return false; }));
ok('ses fichiers chez B (journal du worker, affiche, rendu), et rien de B dans les fichiers de A — ni de A chez B',
    is_file("$don/" . B . '/journaux/worker.log') && glob("$don/" . B . '/affiches/*.pdf') && is_file("$don/" . B . '/rendu/fonts.conf')
    && $dans($fichiers(A), $marques(B)) === [] && $dans($fichiers(B), $marques(A)) === [],
    json_encode([$dans($fichiers(A), $marques(B)), $dans($fichiers(B), $marques(A))]));

// ------------------------------------------- revue finale, C1 : deux clients, B suspendu, A le seul client actif
// Plus de repli côté web (lot 3, L2-R29) : avec deux clients, l'un suspendu, personne n'est fixé sur A sans session
// (avant le lot 2 : le seul client ACTIF, donc le dirigeant de A pour qui ôtait son cookie). Puis l'addendum 6 rejoué
// avec exactement un client actif restant : le cookie de B suspendu.
echo "Deux clients, B suspendu : sans session, rien n'atteint A\n";
tr_q_brut("UPDATE ai_tro_clients SET statut = 'suspendu' WHERE id = ?", [B]);
$deA = fn(string $t): array => array_values(array_filter($marquesPages[A], fn($m) => str_contains($t, $m)));
[$cm1, $jm1, $bm1] = $http('GET', '/api/memoire.php', null, '');
[$ce1, $je1, $be1] = $http('GET', '/api/etat.php', null, '');
[$cx1, $jx1, $bx1] = $http('GET', '/api/connexion.php', null, '');
ok('sans cookie : 401 « connexion exigée » (mémoire, état), jamais le dirigeant de A ; la page de connexion : pas connecté, sans client',
    $cm1 === 401 && $ce1 === 401 && ($jm1['erreur'] ?? '') === 'connexion exigée' && ($je1['connexion'] ?? false) === true
    && $cx1 === 200 && ($jx1['connecte'] ?? true) === false && array_key_exists('moi', (array) $jx1) && $jx1['moi'] === null && !isset($jx1['client'])
    && $deA($bm1 . $be1 . $bx1) === [], "$cm1 $bm1 / $ce1 $be1 / $cx1 $bx1");
[$cl1, $ol1, $el1] = $cli('connexion.php', ['liste']);
[$cl2, $ol2, $el2] = $cli('connexion.php', ['ecrire', 'cockpit', 'https://cockpit-de-b.exemple.test/api']);
ok('le script de l\'exploitant sans --client : refusé (« précisez --client=<slug> »), rien de A lu ni écrit', $cl1 === 1 && $cl2 === 1
    && str_contains($el1, 'précisez --client=<slug>') && str_contains($el2, 'précisez --client=<slug>') && $ol1 . $ol2 === '' && $deA($el1 . $el2) === []
    && $chez(A, fn() => tr_connexion('cockpit')['url'] ?? '') === 'http://127.0.0.1:18950/consulant_bo/api/cockpit', "$cl1 $ol1 $el1 / $cl2 $ol2 $el2");
[$cl3, $ol3, $el3] = $cli('connexion.php', ['--client=client-a', 'ecrire', 'cockpit', 'http://127.0.0.1:18950/consulant_bo/api/cockpit',
    'url_formation=http://127.0.0.1:18950/formation/api/cockpit']);   // la même adresse, le jeton gardé (entrée vide)
ok('… nommé (--client=client-a), il écrit chez A, et sa confirmation nomme A', $cl3 === 0
    && str_starts_with($ol3, 'client « client-a » : connexion « cockpit » enregistrée : http://127.0.0.1:18950/') && str_contains($ol3, 'jeton : oui')
    && $chez(A, fn() => tr_connexion('cockpit')['jeton'] ?? '') === $jeton[A], "$cl3 $ol3 $el3");
[$cs1, $js1, $bs1] = $http('GET', '/api/etat.php', null, $cookie[B]['pdg']);
[$cs2, $js2, $bs2] = $http('GET', '/api/memoire.php', null, $cookie[B]['pdg']);
[$cs3, $js3, $bs3] = $http('GET', '/api/connexion.php', null, $cookie[B]['pdg']);
[$cs4, $js4, $bs4, $hs4] = $http('POST', '/api/connexion.php', ['op' => 'deconnexion'], $cookie[B]['pdg']);
ok('le cookie de B (suspendu), A seul actif : 403 ; la page de connexion « pas connecté », sans client ; la déconnexion efface le cookie ; rien de A',
    $cs1 === 403 && $cs2 === 403 && ($js1['erreur'] ?? '') === 'client absent ou suspendu' && $cs3 === 200 && ($js3['connecte'] ?? true) === false
    && array_key_exists('moi', (array) $js3) && $js3['moi'] === null && $cs4 === 200 && ($js4['connecte'] ?? true) === false
    && preg_match('/^set-cookie: troop_s=deleted;/mi', $hs4) === 1 && $deA($bs1 . $bs2 . $bs3 . $bs4) === [], "$cs1 $bs1 / $cs2 / $cs3 $bs3 / $cs4 $bs4 $hs4");
tr_q_brut("UPDATE ai_tro_clients SET statut = 'actif' WHERE id = ?", [B]);

// --------------------------------------------------------------- addendum 6 : un client suspendu, deux autres actifs
echo "Un troisième client suspendu, A et B actifs\n";
define('C', tr_client_creer('Client C', 'client-c', '+32470000503'));
$cookieC = $chez(C, fn() => $session((int) tr_dirigeant()['id']));
tr_q_brut("UPDATE ai_tro_clients SET statut = 'suspendu' WHERE id = ?", [C]);
[$cg, $jg] = $http('GET', '/api/connexion.php', null, $cookieC);
[$ce, $je] = $http('GET', '/api/etat.php', null, $cookieC);
ok('son cookie resté : la page de connexion répond « pas connecté », sans client (ni A ni B à sa place) ; les autres pages, 403', $cg === 200
    && ($jg['connecte'] ?? true) === false && array_key_exists('moi', (array) $jg) && $jg['moi'] === null && !isset($jg['client']) && $ce === 403 && !isset($je['reglages']),
    "$cg " . json_encode($jg) . " / $ce " . json_encode($je));
$avantCockpit = [A => count($lignes($journalDe(A))), B => count($lignes($journalDe(B)))];
[$cc, $oc, $ec] = $cli('worker.php', ['rapports']);
ok('la boucle du cron (worker.php rapports) : A et B, chacun à part ; rien pour le client suspendu', $cc === 0 && preg_match('/^client ' . A . ' : rapports/m', $oc) === 1
    && preg_match('/^client ' . B . ' : rapports/m', $oc) === 1 && !str_contains($oc, 'client ' . C), "$cc $oc $ec");
// le contrôle positif (revue finale) : chaque cockpit a bien été lu pendant ce passage, sinon « rien de l'autre » serait
// vrai d'office pour un cron qui ne lit rien
$luPendant = [A => array_slice($lignes($journalDe(A)), $avantCockpit[A]), B => array_slice($lignes($journalDe(B)), $avantCockpit[B])];
ok('… chaque client y a lu son cockpit, et rien que lui, avec son jeton', $luPendant[A] !== [] && $luPendant[B] !== []
    && !array_filter($luPendant[A], fn($l) => ($l['jeton'] ?? '') !== $jeton[A]) && !array_filter($luPendant[B], fn($l) => ($l['jeton'] ?? '') !== $jeton[B]),
    json_encode([count($luPendant[A]), count($luPendant[B])]));

// ------------------------------------------------------------------------------------------------------- la garde
echo "La garde\n";
$journaux = array_merge(glob("$tmp/*.log") ?: [], glob("$don/*/journaux/*.log") ?: [], glob(tr_donnees_plateforme('journaux') . '/*.log') ?: []);
$exceptions = array_filter($journaux, fn($f) => preg_match('/requête sans client|table inconnue de la garde/', (string) file_get_contents($f)) === 1);
$sorties = implode("\n", [$e1, $e2, $e3, $ec]);
ok('aucune exception de la garde (journaux des faux serveurs, du site, des sous-agents ; sorties des scripts)', $exceptions === []
    && !preg_match('/requête sans client|table inconnue de la garde/', $sorties), implode(', ', $exceptions));
ok('aucune requête hors garde', !is_file($donnees . '/garde.log'));
// M6 (revue finale du lot 2) : en garde journal, chaque page servie le dit au journal du serveur, une ligne par requête
// au plus ; en strict, jamais ; un script ou un sous-agent (ligne de commande) ne le dit pas.
$site = (string) @file_get_contents($siteWeb['log']);
$annonce = 'la garde du client est en mode diagnostic';
$annonces = substr_count($site, $annonce);
$pages = preg_match_all('#\[\d{3}\]: [A-Z]+ /api/#', $site);
$ailleurs = array_filter(array_diff($journaux, [$siteWeb['log']]), fn($f) => str_contains((string) file_get_contents($f), $annonce));
ok($mode === 'journal' ? 'garde journal : le journal du site le dit, une ligne par page servie au plus' : 'garde stricte : le journal du site ne parle pas de diagnostic',
    ($mode === 'journal' ? $annonces >= 1 && $annonces <= $pages : $annonces === 0) && $ailleurs === [] && !str_contains($sorties, $annonce),
    "$annonces annonces, $pages pages ; ailleurs : " . implode(', ', $ailleurs));

// ---------------------------------------------------------------------------------- le passage en garde stricte
if ($mode === 'journal') {
    // Les faux serveurs et les tâches de fond de ce passage s'arrêtent : l'enfant reprend les mêmes ports.
    tr_test_arreter_serveurs();
    tr_test_arreter_taches_de_fond();
    echo "\nLe même scénario en garde stricte (php tests/isolement.php strict)\n";
    $p = proc_open([PHP_BINARY, __FILE__, 'strict'], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tu);
    $sortie = (string) stream_get_contents($tu[1]); $erreurs = (string) stream_get_contents($tu[2]); fclose($tu[1]); fclose($tu[2]);
    $code = proc_close($p);
    foreach (explode("\n", rtrim($sortie)) as $l) echo "  | $l\n";
    $derniere = (string) preg_replace('/^.*\n/s', '', rtrim($sortie));
    ok('garde stricte : le scénario passe en entier, sans une exception de la garde', $code === 0 && preg_match('/^\d+ réussis, 0 échoués$/', $derniere) === 1
        && str_contains($sortie, 'Garde du client : strict'), "sortie $code : $derniere " . mb_substr($erreurs, 0, 500));
}

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
