<?php
// ============================================================================
//  Trooper — les clés chiffrées hors base et la configuration sans cockpit (lot 1, tâche 2). SQLite temporaire.
//      php trooper/tests/secrets.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " : $detail" : '') . "\n"; }
}
$tmp = sys_get_temp_dir() . '/trooper-sec-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees'];\n");
putenv("TROOPER_CONFIG=$tmp/config.php");
register_shutdown_function(function () use ($tmp) { exec('rm -rf ' . escapeshellarg($tmp)); });
require dirname(__DIR__) . '/src/tout.php';

ok('la configuration vient de TROOPER_CONFIG', tr_config()['donnees'] === "$tmp/donnees");
ok('le dossier des clés est <donnees>/cles, en 0700', tr_dossier_cles() === "$tmp/donnees/cles" && (fileperms("$tmp/donnees/cles") & 0777) === 0700);

tr_reglage_ecrire('sms.smsapi_cle', 'cle-tres-secrete-1234', true);
$brut = (string) tr_val("SELECT val FROM ai_tro_reglages WHERE cle = 'sms.smsapi_cle'");
ok('le secret est chiffré en base', str_starts_with($brut, 'tr1:') && !str_contains($brut, 'tres-secrete'));
ok('il se relit en clair', tr_reglage('sms.smsapi_cle') === 'cle-tres-secrete-1234');
ok('la page ne voit que la fin', tr_reglages_publics()['sms.smsapi_cle'] === '••••1234');
ok('la clé maîtresse est en 0600', (fileperms(tr_dossier_cles() . '/maitre.key') & 0777) === 0600);
ok('la clé maîtresse fait 32 octets', strlen(tr_cle_maitre()) === 32);
ok('aller-retour du chiffrement', tr_dechiffrer(tr_chiffrer('bonjour')) === 'bonjour' && tr_chiffrer('') === '');
ok('une valeur abîmée rend vide', tr_dechiffrer('tr1:abc') === '' && tr_dechiffrer('n\'importe quoi') === '');
file_put_contents(tr_dossier_cles() . '/maitre.key', random_bytes(32));   // une autre clé
ok('clé changée : vide, pas d\'exception', tr_dechiffrer($brut) === '');
ok('clé changée : la page voit « clé à ressaisir »', tr_reglages_publics()['sms.smsapi_cle'] === 'clé à ressaisir');
file_put_contents(tr_dossier_cles() . '/maitre.key', base64_encode(random_bytes(32)));   // 44 octets : illisible
$lev = false; try { $pub = tr_reglages_publics(); $r = tr_reglage('sms.smsapi_cle'); } catch (Throwable $e) { $lev = true; }
ok('clé abîmée (44 octets) : aucune exception, secret vide, à ressaisir', !$lev && $r === '' && $pub['sms.smsapi_cle'] === 'clé à ressaisir');
unlink(tr_dossier_cles() . '/maitre.key');
ok('clé absente : une lecture ne la crée pas', tr_dechiffrer($brut) === '' && !is_file(tr_dossier_cles() . '/maitre.key'));
tr_chiffrer('x');
ok('seul chiffrer crée la clé (0600)', (fileperms(tr_dossier_cles() . '/maitre.key') & 0777) === 0600);
ok('un réglage non secret reste en clair', (tr_reglage_ecrire('langue', 'fr-FR') ?? true) && tr_val("SELECT val FROM ai_tro_reglages WHERE cle = 'langue'") === 'fr-FR');

ok('plus de branche cockpit : le cockpit n\'est jamais détecté', tr_cockpit() === false);
foreach (['tr_racine_cockpit', 'tr_siege_valide', 'tr_connecter', 'tr_connexion_exigee', 'tr_schema_renommer'] as $f) ok("$f est retirée", !function_exists($f));
ok('TR_COOKIE_SIEGE et TR_CONNEXION_EXIGEE sont retirées', !defined('TR_COOKIE_SIEGE') && !defined('TR_CONNEXION_EXIGEE'));
ok('sans session ni REMOTE_USER : pas de vraie connexion', tr_vraie_connexion() === false);
$_SERVER['REMOTE_USER'] = 'sam';
ok('REMOTE_USER (Apache) : vraie connexion', tr_vraie_connexion() === true);
unset($_SERVER['REMOTE_USER']);
ok('accès non ouvert : tr_connecte reste vrai', tr_connecte() === true);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
