<?php
// ============================================================================
//  Trooper — les outils communs des tests (lot 1 du socle, 04/12/2026). Pas un test : chaque test le charge
//  (require __DIR__ . '/outils_test.php') avant src/tout.php.
//    tr_test_config($nom, $client)         un dossier temporaire, sa configuration SQLite, TROOPER_CONFIG ; le client 1
//                                          créé et fixé (lot 2) ; la garde du client stricte, comme en ligne ;
//    tr_test_serveur($script, $port, $dir) un faux serveur (php -S), arrêté à la fin du test ;
//    tr_test_arreter_serveurs()            tous les faux serveurs lancés jusqu'ici, arrêtés tout de suite (les ports
//                                          libres : un test qui les relance, tests/isolement.php) ;
//    tr_test_session($client, $personne)   une session ouverte pour une personne d'un client, sans code SMS : le
//                                          cookie à envoyer (lot 3 : sans session, l'API répond 401) ;
//    tr_test_semer_connexions($port)       les connexions du groupe vers un faux serveur, avec le jeton de test ;
//    tr_test_fichiers_maison()             la police libre et les modèles d'essai (tests/fixtures) dans les données du
//                                          client courant (lot 2, tâche 7) ;
//    tr_test_semer_maison()                ces fichiers et les réglages de visuels qui les nomment.
//  À la fin du test : les faux serveurs s'arrêtent, puis le dossier temporaire s'efface (GARDER=1 le garde).
// ============================================================================
declare(strict_types=1);

/** Le jeton de Trooper des tests : celui qu'exigent les faux serveurs (faux_cockpit.php, faux_social.php). */
const TR_TEST_JETON = 'jeton-trooper-de-test-0123456789abcdef';

/** Le téléphone (factice) du dirigeant du client 1 des tests : tr_client_creer l'exige (lot 3, le dirigeant entre par
 *  un code SMS à ce numéro). */
const TR_TEST_TEL_CLIENT_1 = '+32470009900';

$GLOBALS['TR_TEST'] = ['dossiers' => [], 'serveurs' => []];
register_shutdown_function(function (): void {
    tr_test_arreter_serveurs();
    tr_test_arreter_taches_de_fond();
    if (getenv('GARDER')) { foreach ($GLOBALS['TR_TEST']['dossiers'] as $d) echo "(gardé : $d)\n"; return; }
    // Un processus lancé en tâche de fond par la page (un sous-agent, une tâche après la réponse) peut encore écrire dans
    // le dossier pendant qu'il s'efface : on réessaie, 3 s au plus.
    foreach ($GLOBALS['TR_TEST']['dossiers'] as $d)
        for ($i = 0; $i < 15 && is_dir($d); $i++) { exec('rm -rf ' . escapeshellarg($d) . ' 2>/dev/null'); if (is_dir($d)) usleep(200000); }
});

/**
 * Les sous-agents qu'une page a lancés en tâche de fond (setsid nohup bin/worker.php, src/missions.php) survivent au
 * test : ils gardent le port de la page (le socket du faux serveur, hérité) et écrivent encore dans le dossier. On
 * arrête ceux de CE test, reconnus à leur TROOPER_CONFIG (Linux : /proc/<pid>/environ).
 */
function tr_test_arreter_taches_de_fond(): void {
    $pids = [];
    foreach (glob('/proc/[0-9]*') ?: [] as $p) {
        $pid = (int) basename($p);
        if ($pid === getmypid()) continue;
        $env = @file_get_contents("$p/environ");
        if (!is_string($env) || $env === '') continue;
        foreach ($GLOBALS['TR_TEST']['dossiers'] as $d) if (str_contains("\0$env", "\0TROOPER_CONFIG=$d/config.php\0")) $pids[] = $pid;
    }
    if ($pids) exec('kill ' . implode(' ', array_unique($pids)) . ' 2>/dev/null');
}

/** Le dossier du test (sys_get_temp_dir()/trooper-<nom>-<pid>) : donnees/, config.php (SQLite t.sqlite), et
 *  TROOPER_CONFIG pointé dessus ; pas de synchronisation des dépôts ni de clé de l'environnement. La garde du client
 *  (src/client.php) stricte, comme en ligne, pour ce processus et ceux qu'il lance (faux serveurs, sous-agents,
 *  scripts) : une requête sans client lève, même si l'environnement du terminal avait posé journal (lot 2, tâche 4 ;
 *  <donnees>/plateforme/garde.log reste vide). $client : le client 1 créé (tr_client_creer, avec son dirigeant au
 *  téléphone TR_TEST_TEL_CLIENT_1 et son caractère de départ) et fixé,
 *  src/tout.php chargé ; sans lui (schema_clients.php, garde_client.php), la base n'est pas encore ouverte. Rend le
 *  dossier. */
function tr_test_config(string $nom, bool $client = true): string {
    $tmp = sys_get_temp_dir() . "/trooper-$nom-" . getmypid();
    @mkdir("$tmp/donnees", 0770, true);
    $cfg = ['dsn' => "sqlite:$tmp/t.sqlite", 'user' => '', 'pass' => '', 'donnees' => "$tmp/donnees"];
    file_put_contents("$tmp/config.php", '<?php return ' . var_export($cfg, true) . ";\n");
    putenv("TROOPER_CONFIG=$tmp/config.php");
    putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
    foreach (['ANTHROPIC_API_KEY', 'WSM_ANTHROPIC_API_KEY'] as $e) putenv($e);
    putenv('TROOPER_GARDE_CLIENT=strict');
    putenv('TROOPER_API_HOTES_TEST=127.0.0.1');   // les faux serveurs : http:// et 127.0.0.1 admis (src/connexions.php)
    $GLOBALS['TR_TEST']['dossiers'][] = $tmp;
    if ($client) {
        require_once dirname(__DIR__) . '/src/tout.php';
        tr_client_fixer(tr_client_creer('Client 1', 'client-1', TR_TEST_TEL_CLIENT_1));
    }
    return $tmp;
}

/** Le port répond-il ? */
function tr_test_port_ouvert(int $port): bool {
    $s = @fsockopen('127.0.0.1', $port, $no, $err, 0.2);
    if ($s === false) return false;
    fclose($s);
    return true;
}

/**
 * Un faux serveur : php -S 127.0.0.1:<port> <script> (un dossier : servi comme racine, -t), journal dans
 * <dossier>/<nom>-<port>.log, l'environnement du test (putenv d'avant compris). Attend qu'il réponde (5 s au plus).
 * $racine : un script routeur devant le dossier $racine servi (-t).
 * Un port déjà pris (un faux serveur resté d'un test précédent) arrête le test tout de suite, en le disant.
 * Rend ['proc' => le processus, 'url' => http://127.0.0.1:<port>, 'log' => le journal]. Arrêté à la fin du test.
 */
function tr_test_serveur(string $script, int $port, string $dossier, ?string $racine = null): array {
    $arret = function (string $pourquoi): void { echo "\n✗ $pourquoi\n\n0 réussis, 1 échoués\n"; exit(1); };
    if (tr_test_port_ouvert($port)) $arret("port $port déjà pris (un faux serveur resté d'un test précédent ? pkill -f 'php -S 127.0.0.1:189')");
    $racine ??= is_dir($script) ? $script : null;
    $log = "$dossier/" . pathinfo($script, PATHINFO_FILENAME) . "-$port.log";
    $cmd = array_merge([PHP_BINARY, '-S', "127.0.0.1:$port"], $racine !== null ? ['-t', $racine] : [], is_dir($script) ? [] : [$script]);
    $p = proc_open($cmd, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $tuyaux, $racine, null);
    if (!is_resource($p)) $arret("faux serveur $script : proc_open a échoué");
    $GLOBALS['TR_TEST']['serveurs'][] = $p;
    for ($i = 0; $i < 50 && !tr_test_port_ouvert($port); $i++) {
        if (!proc_get_status($p)['running']) break;
        usleep(100000);
    }
    if (!tr_test_port_ouvert($port)) $arret("faux serveur $script sur le port $port : ne répond pas (" . trim((string) @file_get_contents($log)) . ')');
    return ['proc' => $p, 'url' => "http://127.0.0.1:$port", 'log' => $log];
}

/** Arrête tous les faux serveurs lancés jusqu'ici (tr_test_serveur), et les oublie : leurs ports sont libres au retour. */
function tr_test_arreter_serveurs(): void {
    foreach ($GLOBALS['TR_TEST']['serveurs'] as $p) if (is_resource($p)) { proc_terminate($p); proc_close($p); }
    $GLOBALS['TR_TEST']['serveurs'] = [];
}

/**
 * Une session ouverte pour une personne active d'un client actif (src/session.php, tr_session_ouvrir), comme après le
 * bon code SMS et le choix du compte : rend le cookie à envoyer, « troop_s=<numéro>.<secret> ». Le client fixé avant
 * l'appel, et la personne qui parle, le restent (la session n'est pas gardée dans ce processus).
 */
function tr_test_session(int $client, int $personne): string {
    $avant = tr_client_fixe() ? tr_client_ligne() : null;
    $moi = $GLOBALS['TR_MOI'] ?? null;
    try {
        tr_session_ouvrir($client, $personne);
        return 'troop_s=' . $_COOKIE[TR_COOKIE_TROOP];
    } finally {
        unset($_COOKIE[TR_COOKIE_TROOP], $GLOBALS['TR_SESSION']);
        tr_client_poser($avant);
        tr_moi_poser($moi);
    }
}

/** Arrête un faux serveur avant la fin du test (le port est libre au retour). */
function tr_test_arreter(array $serveur): void {
    if (!is_resource($serveur['proc'])) return;
    proc_terminate($serveur['proc']);
    proc_close($serveur['proc']);
}

/**
 * Les connexions du groupe vers un faux serveur, avec le jeton de test (src/connexions.php) : le cockpit
 * (/consulant_bo/api/cockpit) et sa Formation (url_formation /formation/api/cockpit), le Marketing (/api/v1/marketing),
 * le Social (/api/v1/social, design system à la racine), Landing (/landing). Après src/tout.php.
 */
function tr_test_semer_connexions(int $port): void {
    $u = "http://127.0.0.1:$port";
    tr_connexion_ecrire('cockpit', "$u/consulant_bo/api/cockpit", ['url_formation' => "$u/formation/api/cockpit"], TR_TEST_JETON);
    tr_connexion_ecrire('marketing', "$u/api/v1/marketing", [], TR_TEST_JETON);
    tr_connexion_ecrire('social', "$u/api/v1/social", ['ds_url' => "$u/"], TR_TEST_JETON);
    tr_connexion_ecrire('landing', "$u/landing", [], TR_TEST_JETON);
}

/** La police des tests : une police libre du système (L2-R7), jamais celle d'une marque. */
const TR_TEST_POLICE = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';

/**
 * Les fichiers de la maison d'essai (lot 2, tâche 7) dans les données du client courant : la police libre dans
 * tr_donnees('polices'), les modèles de tests/fixtures/modeles dans tr_donnees('modeles'). Rend false si la police
 * libre manque au système (le rendu n'est alors pas essayé ; les réglages, si).
 */
function tr_test_fichiers_maison(): bool {
    foreach (glob(__DIR__ . '/fixtures/modeles/*.svg') ?: [] as $m) copy($m, tr_donnees('modeles') . '/' . basename($m));
    return is_file(TR_TEST_POLICE) && copy(TR_TEST_POLICE, tr_donnees('polices') . '/' . basename(TR_TEST_POLICE));
}

/** La maison d'essai entière (ses fichiers et ses réglages de visuels) pour le client courant : la police DejaVu Sans,
 *  les modèles annonce (4:5) et affiche (A4), le site marque.test. Rend comme tr_test_fichiers_maison. */
function tr_test_semer_maison(): bool {
    tr_reglage_ecrire('visuel.polices', tr_maison_valider('visuel.polices', [['famille' => 'DejaVu Sans', 'fichier' => basename(TR_TEST_POLICE), 'usage' => 'titres en capitales et texte courant']]));
    tr_reglage_ecrire('visuel.modeles', tr_maison_valider('visuel.modeles', [['nom' => 'annonce', 'description' => 'une annonce d\'un magasin, post 4:5'],
        ['nom' => 'affiche', 'description' => 'la même annonce en affiche A4']]));
    tr_reglage_ecrire('visuel.sites', tr_maison_valider('visuel.sites', ['marque.test', 'www.marque.test']));
    return tr_test_fichiers_maison();
}
