<?php
// ============================================================================
//  Trooper — les clés chiffrées hors base et la configuration sans cockpit (lot 1, tâche 2). SQLite temporaire.
//      php trooper/tests/secrets.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " : $detail" : '') . "\n"; }
}
$tmp = tr_test_config('secrets');
require dirname(__DIR__) . '/src/tout.php';

ok('la configuration vient de TROOPER_CONFIG', tr_config()['donnees'] === "$tmp/donnees");
ok('le dossier des clés est <donnees>/cles, en 0700', tr_dossier_cles() === "$tmp/donnees/cles" && (fileperms("$tmp/donnees/cles") & 0777) === 0700);

// un réglage secret quelconque (depuis le lot 4, la clé SMSAPI est dans sa connexion, plus un réglage)
tr_reglage_ecrire('essai.secret', 'cle-tres-secrete-1234', true);
$brut = (string) tr_val("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'essai.secret'", [tr_client()]);
ok('le secret est chiffré en base', str_starts_with($brut, 'tr1:') && !str_contains($brut, 'tres-secrete'));
ok('il se relit en clair', tr_reglage('essai.secret') === 'cle-tres-secrete-1234');
ok('la page ne voit que la fin', tr_reglages_publics()['essai.secret'] === '••••1234');
ok('la clé maîtresse est en 0600', (fileperms(tr_dossier_cles() . '/maitre.key') & 0777) === 0600);
ok('la clé maîtresse fait 32 octets', strlen(tr_cle_maitre()) === 32);
ok('aller-retour du chiffrement', tr_dechiffrer(tr_chiffrer('bonjour')) === 'bonjour' && tr_chiffrer('') === '');
ok('une valeur abîmée rend vide', tr_dechiffrer('tr1:abc') === '' && tr_dechiffrer('n\'importe quoi') === '');
file_put_contents(tr_dossier_cles() . '/maitre.key', random_bytes(32));   // une autre clé
ok('clé changée : vide, pas d\'exception', tr_dechiffrer($brut) === '');
ok('clé changée : la page voit « clé à ressaisir »', tr_reglages_publics()['essai.secret'] === 'clé à ressaisir');
file_put_contents(tr_dossier_cles() . '/maitre.key', base64_encode(random_bytes(32)));   // 44 octets : illisible
$lev = false; try { $pub = tr_reglages_publics(); $r = tr_reglage('essai.secret'); } catch (Throwable $e) { $lev = true; }
ok('clé abîmée (44 octets) : aucune exception, secret vide, à ressaisir', !$lev && $r === '' && $pub['essai.secret'] === 'clé à ressaisir');
unlink(tr_dossier_cles() . '/maitre.key');
ok('clé absente : une lecture ne la crée pas', tr_dechiffrer($brut) === '' && !is_file(tr_dossier_cles() . '/maitre.key'));
tr_chiffrer('x');
ok('seul chiffrer crée la clé (0600)', (fileperms(tr_dossier_cles() . '/maitre.key') & 0777) === 0600);
ok('un réglage non secret reste en clair', (tr_reglage_ecrire('langue', 'fr-FR') ?? true) && tr_val("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'langue'", [tr_client()]) === 'fr-FR');

foreach (['tr_cockpit', 'tr_reglage_cockpit', 'tr_racine_cockpit', 'tr_siege_valide', 'tr_connecter', 'tr_connexion_exigee', 'tr_schema_renommer', 'tr_connecte', 'tr_personne_pdg'] as $f) ok("$f est retirée", !function_exists($f));
ok('TR_COOKIE_SIEGE et TR_CONNEXION_EXIGEE sont retirées', !defined('TR_COOKIE_SIEGE') && !defined('TR_CONNEXION_EXIGEE'));
// Lot 3 : la porte Apache et l'accès « fermé » sont retirés ; seule une session (le code SMS) est une connexion.
foreach (['tr_acces_ouvert', 'tr_client_de_la_session', 'tr_connexion_client', 'tr_connecter_erp', 'tr_erp_jetons', 'tr_erp_magasins'] as $f) ok("$f est retirée (lot 3)", !function_exists($f));
ok('TR_REALM_PROFIL et TR_PROFIL_REALM sont retirées (lot 3)', !defined('TR_REALM_PROFIL') && !defined('TR_PROFIL_REALM'));
ok('sans session : pas de vraie connexion', tr_vraie_connexion() === false);
$_SERVER['REMOTE_USER'] = 'sam';
tr_reglage_ecrire('acces.ouvert', '0');
ok('REMOTE_USER (une porte Apache), même avec acces.ouvert à 0 : pas une connexion (lot 3)', tr_vraie_connexion() === false);
unset($_SERVER['REMOTE_USER']);
tr_session_ouvrir(tr_client(), (int) tr_dirigeant()['id']);
ok('une session ouverte : vraie connexion', tr_vraie_connexion() === true);
tr_deconnecter();
ok('déconnecté : plus de vraie connexion', tr_vraie_connexion() === false);
tr_moi_poser(null);

// Les connexions du groupe (lot 1, tâche 3) : l'adresse et le jeton de Trooper, chiffré ; un seul client, tr_service.
ok('http public refusé', !tr_url_permise('http://exemple.com/api'));
ok('identifiants dans l\'URL refusés', !tr_url_permise('https://a:b@exemple.com/api'));
ok('https admis', tr_url_permise('https://cockpit.exemple.com/consulant_bo/api/cockpit'));
ok('local admis pour les tests', tr_url_permise('http://127.0.0.1:18940/x'));
tr_connexion_ecrire('cockpit', 'http://127.0.0.1:18940/consulant_bo/api/cockpit', ['url_formation' => 'http://127.0.0.1:18940/formation/api/cockpit'], 'jeton-trooper-de-test-0123456789abcdef');
ok('jeton chiffré en base', !str_contains((string) tr_val("SELECT secret FROM ai_tro_connexions WHERE client_id = ? AND type = 'cockpit'", [tr_client()]), 'jeton-trooper'));
ok('connexion relue', (tr_connexion('cockpit')['jeton'] ?? '') === 'jeton-trooper-de-test-0123456789abcdef');
ok('pas de marketing', tr_connexion('marketing') === null);
$fo = tr_connexion('formation');
ok('la Formation : la connexion du cockpit, à son url_formation', ($fo['url'] ?? '') === 'http://127.0.0.1:18940/formation/api/cockpit' && ($fo['jeton'] ?? '') === 'jeton-trooper-de-test-0123456789abcdef' && tr_a_connexion('formation'));
$refus = function (callable $f, string $classe, string $mot = ''): bool { try { $f(); return false; } catch (Throwable $e) { return $e instanceof $classe && ($mot === '' || str_contains($e->getMessage(), $mot)); } };
ok('une adresse en http public refusée à l\'enregistrement', $refus(fn() => tr_connexion_ecrire('landing', 'http://exemple.com/landing'), InvalidArgumentException::class) && tr_connexion('landing') === null);
ok('sans connexion, tr_service le dit', $refus(fn() => tr_service('marketing', 'GET', '/campaigns'), RuntimeException::class, 'pas de connexion « marketing »'));
tr_connexion_ecrire('landing', 'https://www.exemple.com/landing', [], 'jeton-landing-0123456789abcdef0123');
tr_q("UPDATE ai_tro_connexions SET secret = 'tr1:abc' WHERE client_id = ? AND type = 'landing'", [tr_client()]);
$lev = false; try { $la = tr_connexion('landing'); } catch (Throwable $e) { $lev = true; }
ok('un jeton illisible : la connexion reste, jeton vide, sans exception', !$lev && ($la['url'] ?? '') === 'https://www.exemple.com/landing' && $la['jeton'] === '');
tr_q("UPDATE ai_tro_connexions SET actif = 0 WHERE client_id = ? AND type = 'landing'", [tr_client()]);
ok('une connexion inactive : absente', tr_connexion('landing') === null && !tr_a_connexion('landing'));

// bin/connexion.php : l'opérateur saisit le jeton sur le serveur (entrée standard), jamais en argument ni à l'écran.
$cli = function (array $args, string $entree = '') {
    $p = proc_open(array_merge([PHP_BINARY, dirname(__DIR__) . '/bin/connexion.php'], $args), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tu);
    fwrite($tu[0], $entree); fclose($tu[0]);
    $o = stream_get_contents($tu[1]) . stream_get_contents($tu[2]); fclose($tu[1]); fclose($tu[2]);
    return [proc_close($p), $o];
};
[$c1, $o1] = $cli(['ecrire', 'marketing', 'http://127.0.0.1:18941/api/v1/marketing'], "jeton-marketing-0123456789abcdef0123\n");
[$c2, $o2] = $cli(['liste']);
ok('CLI : ecrire puis liste, le jeton lu sur l\'entrée standard', $c1 === 0 && $c2 === 0 && (tr_connexion('marketing')['jeton'] ?? '') === 'jeton-marketing-0123456789abcdef0123'
    && str_contains($o2, 'marketing') && str_contains($o2, 'http://127.0.0.1:18941/api/v1/marketing') && preg_match('/marketing.*jeton : oui/u', $o2), "$o1 / $o2");
ok('CLI : le jeton n\'apparaît jamais', !str_contains($o1 . $o2, 'jeton-marketing') && !str_contains($o2, 'jeton-trooper'));
[$c3] = $cli(['ecrire', 'marketing', 'https://marketing.exemple.com/api/v1/marketing'], "\n");
[$c4, $o4] = $cli(['ecrire', 'social', 'http://exemple.com/api/v1/social', 'ds_url=https://exemple.com/social/'], "jeton-social-0123456789abcdef0123\n");
ok('CLI : une ligne vide garde le jeton ; une adresse refusée ne s\'écrit pas', $c3 === 0 && (tr_connexion('marketing')['jeton'] ?? '') === 'jeton-marketing-0123456789abcdef0123'
    && tr_connexion('marketing')['url'] === 'https://marketing.exemple.com/api/v1/marketing' && $c4 !== 0 && tr_connexion('social') === null && !str_contains($o4, 'jeton-social'), $o4);
[$c5, $o5] = $cli(['ecrire', 'marketing', 'https://marketing.exemple.com/api/v1/marketing'], "trop-court-123\n");
ok('CLI : un jeton trop court est refusé (16 caractères au moins), sans être répété ; l\'ancien reste', $c5 === 1 && str_contains($o5, 'jeton refusé')
    && !str_contains($o5, 'trop-court-123') && (tr_connexion('marketing')['jeton'] ?? '') === 'jeton-marketing-0123456789abcdef0123', $o5);
tr_q("UPDATE ai_tro_connexions SET url = 'http://exemple.com/api/v1/marketing' WHERE client_id = ? AND type = 'marketing'", [tr_client()]);
[$c6, $o6] = $cli(['liste']);
ok('CLI : une adresse modifiée en base, hors de l\'outil, est signalée dans la liste (et la connexion ignorée)', $c6 === 0 && str_contains($o6, 'adresse refusée')
    && tr_connexion('marketing') === null, $o6);
// Lancé par un autre utilisateur que le propriétaire de cles/ (root sur une installation neuve, où cles/ est à www-data et
// maitre.key pas encore là), il créait maitre.key à son nom, 0600 : le site lisait tous les secrets vides. Refusé.
if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    $cles = tr_dossier_cles(); $proprio = fileowner($cles);
    rename("$cles/maitre.key", "$tmp/maitre.key.de-cote");
    chown($cles, 65534);
    [$c7, $o7] = $cli(['ecrire', 'landing', 'https://www.exemple.com/landing'], "jeton-landing-0123456789abcdef0123\n");
    [$c8, $o8] = $cli(['liste']);
    $cree = is_file("$cles/maitre.key");
    chown($cles, $proprio); @unlink("$cles/maitre.key"); rename("$tmp/maitre.key.de-cote", "$cles/maitre.key");
    ok('CLI sous un autre que le propriétaire de cles/ (root) : refusé avant tout, la bonne commande dite, aucune clé créée', $c7 === 1 && $c8 === 1 && !$cree
        && str_contains($o7, '-u www-data') && str_contains($o8, 'refusé') && tr_connexion('landing') === null && !str_contains($o7 . $o8, 'jeton-landing'), "$c7 $c8 $o7");
} else echo "  (sauté : le propriétaire de cles/ ne se change qu'en root)\n";

echo "Le journal du serveur (revue finale du lot 2, M5)\n";
// Chaque error_log de src/, public/api/ et bin/ qui reçoit le message d'une exception (une API, PDO, cURL : il peut
// porter une clé) le passe par tr_sans_secret. Test statique : l'argument entier de chaque appel, parenthèses et
// chaînes comprises.
/** Les arguments de chaque appel error_log(…) d'un texte PHP (jusqu'à sa parenthèse fermante, hors chaînes). */
$appels = function (string $t): array {
    $out = [];
    $off = 0;
    while (preg_match('/\berror_log\(/', $t, $m, PREG_OFFSET_CAPTURE, $off)) {
        $i = $m[0][1] + strlen($m[0][0]); $prof = 1; $q = ''; $debut = $i;
        for ($n = strlen($t); $i < $n && $prof > 0; $i++) {
            $c = $t[$i];
            if ($q !== '') { if ($c === '\\') $i++; elseif ($c === $q) $q = ''; continue; }
            if ($c === '"' || $c === "'") $q = $c;
            elseif ($c === '(') $prof++;
            elseif ($c === ')') $prof--;
        }
        $out[] = substr($t, $debut, $i - $debut - 1);
        $off = $i;
    }
    return $out;
};
/** Un message d'exception qui n'est pas passé par tr_sans_secret. */
$nu = fn(string $arg): bool => substr_count($arg, 'getMessage()') !== preg_match_all('/tr_sans_secret\(\$\w+->getMessage\(\)\)/', $arg);
$racine = dirname(__DIR__);
$nus = []; $vus = 0;
foreach (array_merge(glob("$racine/src/*.php"), glob("$racine/public/api/*.php"), glob("$racine/bin/*.php")) as $f)
    foreach ($appels((string) file_get_contents($f)) as $arg) {
        $vus++;
        if ($nu($arg)) $nus[] = basename($f) . ' : error_log(' . mb_substr(trim($arg), 0, 90);
    }
ok('chaque error_log qui reçoit le message d\'une exception le passe par tr_sans_secret (' . $vus . ' appels lus)', $vus >= 25 && $nus === [], implode(' | ', $nus));
$deux = $appels("error_log('x : ' . \$e->getMessage()); error_log(sprintf('%s', tr_sans_secret(\$e->getMessage())));");
ok('… et le contrôle le voit quand il manque', count($deux) === 2 && $nu($deux[0]) && !$nu($deux[1])
    && $nu("'a ' . tr_sans_secret(\$e->getMessage()) . \$e2->getMessage()")
    && $appels("error_log('a (b) \" ) \" ' . \$e->getMessage());")[0] === "'a (b) \" ) \" ' . \$e->getMessage()");

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
