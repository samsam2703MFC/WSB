<?php
// ============================================================================
//  e2e_connexion_sms_http.php, la connexion par numéro de portable de l'espace
//  client Trooper, par HTTP : serveur intégré (router.php de l'audit), base
//  SQLite semée par audit_mise_en_page/seed.php, SMS capturés dans un fichier.
//  Usage : php tests/e2e_connexion_sms_http.php
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . mb_substr(is_string($got) ? $got : json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) . ")" : "") . "\n"; }
}

$ici = __DIR__;
$gen = dirname($ici, 3);
$tmp = sys_get_temp_dir() . '/wsm-connexion-sms-http-' . getmypid();
@mkdir("$tmp/sess", 0775, true);
$fichier = "$tmp/sms.txt";
$env = ['WSM_DB_ENGINE' => 'sqlite', 'WSM_SQLITE_PATH' => "$tmp/base.sqlite", 'WSM_DATA_DIR' => $tmp, 'WSM_MEDIA_DIR' => "$tmp/media",
        'WSM_DESIGN_SYSTEM' => 'trooper-agents', 'WSM_AI_SMS_FICHIER' => $fichier, 'WSM_SMSAPI_TOKEN' => 'test', 'WSM_SMSAPI_NADAWCA' => 'Trooper'];
foreach ($env as $k => $v) putenv("$k=$v");
$serveur = null;
register_shutdown_function(function () use ($tmp, &$serveur) {
    if (is_resource($serveur)) { proc_terminate($serveur); proc_close($serveur); }
    shell_exec('rm -rf ' . escapeshellarg($tmp));
});

// ---- base semée, serveur ------------------------------------------------------
exec('php ' . escapeshellarg("$ici/audit_mise_en_page/seed.php") . ' init ' . escapeshellarg($tmp) . ' 2>&1', $out, $rc);
if ($rc !== 0) { echo "seed KO : " . implode("\n", $out) . "\n"; exit(1); }
$jeton = fn(string $email): string => trim((string) shell_exec('php ' . escapeshellarg("$ici/audit_mise_en_page/seed.php") . ' jeton ' . escapeshellarg($tmp) . ' ' . escapeshellarg($email)));

$s = stream_socket_server('tcp://127.0.0.1:0', $en, $es); $port = (int) explode(':', stream_socket_get_name($s, false))[1]; fclose($s);
$serveur = proc_open(['php', '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', "session.save_path=$tmp/sess", '-S', "127.0.0.1:$port", '-t', $gen, "$ici/audit_mise_en_page/router.php"],
    [0 => ['file', '/dev/null', 'r'], 1 => ['file', "$tmp/serveur.log", 'w'], 2 => ['file', "$tmp/serveur.log", 'w']], $pipes, $gen, array_merge($_ENV, getenv(), $env, ['PHP_CLI_SERVER_WORKERS' => '2']));
$base = "http://127.0.0.1:$port";
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $port)) break; usleep(100000); }

// ---- client : un navigateur = un fichier de cookies ----------------------------
class Nav {
    public string $jar; public string $url = ''; public string $corps = ''; public array $chaine = [];
    function __construct(public string $base, string $jar) { $this->jar = $jar; }
    private function req(string $m, string $u, array $post = []): array {
        $c = curl_init($this->base . $u);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Accept-Language: fr']]);
        if ($m === 'POST') { curl_setopt($c, CURLOPT_POST, true); curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post)); }
        $r = (string) curl_exec($c);
        $h = (int) curl_getinfo($c, CURLINFO_HEADER_SIZE);
        $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        curl_close($c);
        $loc = preg_match('/^Location:\s*(\S+)/mi', substr($r, 0, $h), $mm) ? $mm[1] : '';
        return [$code, $loc, substr($r, $h)];
    }
    /** Suit les redirections ; $this->url = la page finale (« ?p=… »), $this->corps = son HTML. */
    function aller(string $m, string $u, array $post = []): static {
        $this->chaine = [];
        for ($i = 0; $i < 8; $i++) {
            [$code, $loc, $corps] = $this->req($m, $u, $post);
            $this->url = $u; $this->corps = $corps;
            if ($loc === '') return $this;
            $this->chaine[] = $loc;
            $u = '/trooper/' . ltrim($loc, './'); $m = 'GET'; $post = [];
            if (str_starts_with($loc, './')) $u = '/trooper/' . substr($loc, 2);
        }
        return $this;
    }
    function get(string $u): static { return $this->aller('GET', '/trooper/' . $u); }
    function post(string $u, array $champs): static {
        if (!preg_match('/name="_csrf" value="([^"]+)"/', $this->corps)) $this->get('?p=connexion');   // pas de page vue : en ouvrir une pour avoir le jeton
        $csrf = preg_match('/name="_csrf" value="([^"]+)"/', $this->corps, $m) ? $m[1] : '';
        return $this->aller('POST', '/trooper/' . $u, $champs + ['_csrf' => $csrf]);
    }
    function page(): string { return preg_match('/[?&]p=([a-z-]+)/', $this->url, $m) ? $m[1] : ''; }
    function texte(): string { return html_entity_decode(strip_tags($this->corps), ENT_QUOTES, 'UTF-8'); }
    function a(string $s): bool { return str_contains($this->texte(), $s) || str_contains($this->corps, $s); }
}
$nav = fn() => new Nav($base, "$tmp/cj-" . bin2hex(random_bytes(4)) . '.txt');

$sms = fn(): array => is_file($fichier) && trim((string) file_get_contents($fichier)) !== '' ? preg_split('/\n(?=\+\d)/', trim((string) file_get_contents($fichier))) : [];
$code_de = function (string $tel) use ($sms): string {
    foreach (array_reverse($sms()) as $l) {
        [$t, $txt] = explode("\t", $l, 2) + ['', ''];
        if ($t === $tel && preg_match('/\b(\d{6})\b/', $txt, $m)) return $m[1];
    }
    return '';
};
$nb_sms = fn(string $tel): int => count(array_filter($sms(), fn($l) => str_starts_with($l, $tel . "\t")));
$mauvais = fn(string $bon): string => $bon === '000000' ? '111111' : '000000';
$ouvrir_lien = function (Nav $n, string $email) use ($jeton): Nav {
    $n->get('?p=lien&j=' . $jeton($email));
    return $n->post('?p=lien', ['j' => preg_match('/name="j" value="([^"]+)"/', $n->corps, $m) ? $m[1] : '']);
};

// Les comptes de la base (côté serveur : mêmes variables), pour poser des numéros et des lignes.
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/delivery.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/katalog.php';
require_once dirname(__DIR__) . '/shop.php';
require_once dirname(__DIR__) . '/mail.php';
require_once dirname(__DIR__) . '/agenci.php';
$pdo = wsm_bootstrap();
wsm_ai_pret($pdo);

$T1 = '+48600100201'; $T2 = '+48600100202'; $INCONNU = '+48600999999'; $TF = '+48600100300';

echo "-- ancien membre sans numéro : lien e-mail, puis « Ajoutez votre portable » --\n";
$n = $nav();
$ouvrir_lien($n, 'membre@atelier.test');
ok('le lien e-mail mène à portable', $n->page() === 'portable', $n->url);
ok('titre « Ajoutez votre portable »', $n->a('Ajoutez votre portable'));
foreach (['accueil', 'choisir', 'admin', 'marque', 'taches'] as $p) {
    $n->get("?p=$p");
    ok("session e-mail : $p renvoie vers portable", $n->page() === 'portable', $n->url);
}
$n->get('?p=portable');
ok('portable ne montre aucune donnée d\'entreprise', !$n->a('Wrocław'), $n->texte());
$n->post('?p=portable', ['tel' => '+48 600 100 201']);
ok('portable -> code', $n->page() === 'code', $n->url);
ok('numéro masqué sur la page du code', $n->a('+48 ••• ••201'), $n->texte());
ok('un SMS est parti', $nb_sms($T1) === 1);
$bon = $code_de($T1);
ok('le code est lu dans le fichier', preg_match('/^\d{6}$/', $bon) === 1, $bon);
$n->post('?p=code', ['code' => $mauvais($bon)]);
ok('portable : mauvais code -> « Code incorrect. »', $n->page() === 'code' && $n->a('Code incorrect.'), $n->texte());
$n->post('?p=code', ['code' => $bon]);
ok('bon code -> espace ouvert (accueil)', $n->page() === 'accueil' && $n->a('Se déconnecter'), $n->url);
ok('le numéro est posé sur la ligne', (string) $pdo->query("SELECT telephone FROM wsm_ai_membres WHERE email = 'membre@atelier.test'")->fetchColumn() === $T1);
$n->get('?p=code');
ok('code sans attente -> connexion', $n->page() === 'connexion', $n->url);
$n2 = $nav();
$ouvrir_lien($n2, 'membre@atelier.test');
ok('le lien e-mail rejoué -> connexion avec le message du numéro', $n2->page() === 'connexion' && $n2->a('avec votre numéro de portable'), $n2->url);
$n2->get('?p=accueil');
ok('...et aucune session n\'est ouverte', $n2->page() === 'connexion', $n2->url);

echo "-- connexion par numéro --\n";
$n = $nav();
$n->get('?p=connexion');
ok('champ tel', $n->a('type="tel"') && $n->a('autocomplete="tel"') && $n->a('Recevoir mon code'));
$n->post('?p=connexion', ['tel' => 'abc']);
ok('numéro invalide', $n->page() === 'connexion' && $n->a('Numéro de portable invalide.'), $n->texte());
$n->post('?p=connexion', ['tel' => '+48 600 100 201']);
ok('connexion -> code', $n->page() === 'code' && $n->a('+48 ••• ••201') && $n->a('autocomplete="one-time-code"'), $n->url);
$av = $nb_sms($T1);
$bon = $code_de($T1);
$n->post('?p=code', ['code' => $mauvais($bon)]);
$texteZly = $n->texte();
ok('mauvais code -> « Code incorrect ou expiré. »', $n->a('Code incorrect ou expiré.'), $texteZly);
$n->post('?p=code', ['code' => $bon]);
ok('bon code -> espace ouvert', $n->page() === 'accueil' && $n->a('Se déconnecter'), $n->url);
ok('lien « Mon portable »', $n->a('?p=portable') && $n->a('Mon portable'));

echo "-- numéro inconnu : même page, aucun SMS --\n";
$n = $nav();
$avant = count($sms());
$n->post('?p=connexion', ['tel' => '+48 600 999 999']);
ok('numéro inconnu -> la même page code', $n->page() === 'code' && $n->a('Saisissez le code envoyé au +48 ••• ••999'), $n->texte());
ok('aucun SMS', count($sms()) === $avant);
$n->post('?p=code', ['code' => '123456']);
ok('même message d\'erreur que pour un mauvais code', $n->a('Code incorrect ou expiré.') && !$n->a('Ce code a expiré'), $n->texte());

echo "-- ligne invitée sans numéro : absente en session téléphone, présente après portable --\n";
$pdo->prepare("UPDATE wsm_ai_membres SET telephone = ? WHERE email = 'franchise@atelier.test'")->execute([$TF]);
$idF = (int) $pdo->query("SELECT id FROM wsm_ai_firmy WHERE email = 'proprio@atelier.test'")->fetchColumn();
$fF = wsm_ai_firma($pdo, $idF); $mF = wsm_ai_membre($pdo, $idF, 'proprio@atelier.test');
[$okI] = wsm_ai_membre_enregistrer($pdo, $fF, $mF, 'franchise@atelier.test', 'Małgorzata', 'collaborateur', [], false);
ok('ligne invitée créée', $okI === true);
$n = $nav();
$n->post('?p=connexion', ['tel' => '+48 600 100 300']);
$n->post('?p=code', ['code' => $code_de($TF)]);
ok('connexion de l\'ancien numéro : espace (une seule entreprise)', $n->page() === 'accueil' || $n->page() === 'admin', $n->url);
$n->get('?p=choisir');
ok('choisir : l\'entreprise sans numéro est absente', $n->a('Franczyza') && !$n->a('Wrocław Południe'), $n->texte());
$e = $nav();
$ouvrir_lien($e, 'franchise@atelier.test');
ok('lien e-mail permis (une ligne sans numéro) -> portable', $e->page() === 'portable', $e->url);
$e->get('?p=portable');
ok('portable (session e-mail) ne révèle aucune autre entreprise', !$e->a('Franczyza') && !$e->a('Wrocław'), $e->texte());
foreach (['choisir', 'accueil', 'marque'] as $p) { $e->get("?p=$p"); ok("session e-mail : $p renvoie vers portable", $e->page() === 'portable', $e->url); }
$e->get('?p=portable');
$e->post('?p=portable', ['tel' => '+48 600 100 300']);
$e->post('?p=code', ['code' => $code_de($TF)]);
ok('après portable : session téléphone', $e->page() === 'choisir', $e->url);
ok('choisir liste les deux entreprises', $e->a('Franczyza') && $e->a('Wrocław Południe'), $e->texte());
$e->post('?p=choisir', ['firma' => (string) $idF]);
ok('choisir une entreprise ouvre l\'espace', $e->page() === 'accueil', $e->url);

echo "-- changer de numéro --\n";
$n = $nav();
$n->post('?p=connexion', ['tel' => '+48 600 100 201']);
$n->post('?p=code', ['code' => $code_de($T1)]);
$n->get('?p=portable');
ok('Changer de numéro, numéro actuel masqué', $n->a('Changer de numéro') && $n->a('+48 ••• ••201'), $n->texte());
$n->post('?p=portable', ['tel' => '+48 600 100 201']);
ok('le même numéro est refusé', $n->page() === 'portable' && $nb_sms($T2) === 0, $n->url);
$n->post('?p=portable', ['tel' => '+48 600 100 202']);
ok('code envoyé au nouveau numéro', $n->page() === 'code' && $n->a('+48 ••• ••202') && $nb_sms($T2) === 1, $n->url);
$n->post('?p=code', ['code' => $code_de($T2)]);
ok('numéro changé -> accueil, message', $n->page() === 'accueil' && $n->a('Votre numéro est enregistré.'), $n->texte());
$avant = $nb_sms($T1);
$pdo->exec('DELETE FROM wsm_ai_sms_freins');   // le frein par IP (50 envois/h) : tout ce test part de 127.0.0.1
$o = $nav();
$o->post('?p=connexion', ['tel' => '+48 600 100 201']);
ok('l\'ancien numéro ne reçoit plus rien', $nb_sms($T1) === $avant);
$o->post('?p=code', ['code' => '123456']);
ok('...et ne connecte plus', $o->page() === 'code');

echo "-- effacer le numéro ferme l'accès à la requête suivante --\n";
$n->get('?p=accueil');
ok('avant : connecté', $n->page() === 'accueil');
$pdo->prepare("UPDATE wsm_ai_membres SET telephone = '' WHERE email = 'membre@atelier.test'")->execute();
$n->get('?p=accueil');
ok('après : renvoyé à la connexion', $n->page() === 'connexion', $n->url);

echo "-- code périmé : même message ; numéro/but jamais repris du formulaire --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$pdo->prepare("UPDATE wsm_ai_membres SET telephone = ? WHERE email = 'membre@atelier.test'")->execute([$T2]);
$n = $nav();
$n->post('?p=connexion', ['tel' => '+48 600 100 202']);
$pdo->exec('UPDATE wsm_ai_codes_sms SET expire = ' . (time() - 5));
$n->post('?p=code', ['code' => $code_de($T2)]);
ok('code périmé -> « Code incorrect ou expiré. »', $n->a('Code incorrect ou expiré.') && !$n->a('Ce code a expiré'), $n->texte());
$n->post('?p=code', ['code' => '123456', 'tel' => $T1, 'but' => 'portable', 'email' => 'proprio@atelier.test']);
ok('le numéro et le but du formulaire sont ignorés', $n->page() === 'code' && $n->a('••200') === false && $n->a('••202'), $n->texte());
$m = $nav();
$m->post('?p=code', ['code' => '123456', 'tel' => $T2]);
ok('la page du code sans demande en session -> connexion', $m->page() === 'connexion', $m->url);

echo "-- six mauvais codes : numéro connu et inconnu indiscernables --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$suite = function (string $saisi, string $tel) use ($nav, $code_de, $mauvais): array {
    $n = $nav();
    $n->post('?p=connexion', ['tel' => $saisi]);
    $bon = $code_de($tel);
    $textes = [];
    for ($i = 0; $i < 6; $i++) { $n->post('?p=code', ['code' => $mauvais($bon)]); $textes[] = $n->texte(); }
    return $textes;
};
$connu = $suite('+48 600 100 202', $T2);
$inconnu = $suite('+48 600 999 999', $INCONNU);
ok('numéro connu : les six réponses sont « Code incorrect ou expiré. »', count(array_filter($connu, fn($t) => str_contains($t, 'Code incorrect ou expiré.') && !str_contains($t, 'Trop d'))) === 6);
ok('page du code (connexion) : « Pas reçu de SMS ? » pour le connu comme pour l\'inconnu', str_contains($connu[0], 'Pas reçu de SMS ? Recevoir un lien par e-mail') && str_contains($inconnu[0], 'Pas reçu de SMS ? Recevoir un lien par e-mail'));
ok('inconnu et connu : textes identiques, sauf les derniers chiffres du numéro', array_map(fn($t) => preg_replace('/\+48 ••• ••\d+/', 'N', $t), $connu) === array_map(fn($t) => preg_replace('/\+48 ••• ••\d+/', 'N', $t), $inconnu));

echo "-- essai : le code SMS ouvre l'espace --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$TN = '+48600100400';
$champs = ['entreprise' => 'Essai Http SARL', 'nom' => 'Zoe', 'email' => 'zoe@essai.test', 'agents' => ['commercial'], 'accepte' => '1'];
$n = $nav();
$n->get('?p=essai');
ok('la page essai demande le numéro de portable', $n->a('name="tel"') && $n->a('Numéro de portable') && $n->a('Recevoir mon code'), $n->texte());
$n->post('?p=essai', $champs + ['tel' => 'abc']);
ok('numéro illisible : reste sur essai, message', $n->page() === 'essai' && $n->a('Numéro de portable invalide.'), $n->texte());
ok('aucune entreprise créée', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_firmy WHERE nom = 'Essai Http SARL'")->fetchColumn() === 0);
$n->post('?p=essai', $champs + ['tel' => '+48 600 100 400']);
ok('essai -> page du code', $n->page() === 'code', $n->url);
ok('numéro masqué', $n->a('+48 ••• ••400'));
ok('un SMS est parti', $nb_sms($TN) === 1);
$n->post('?p=code', ['code' => $mauvais($code_de($TN))]);
ok('mauvais code : « Code incorrect. »', $n->page() === 'code' && $n->a('Code incorrect.') && !$n->a('Code incorrect ou expiré'), $n->texte());
$n->get('?p=admin');
ok('pas encore d\'espace sans le bon code', $n->page() === 'connexion', $n->url);
$n2 = $nav();
$n2->post('?p=essai', $champs + ['tel' => '+48 600 100 400']);
$n2->post('?p=code', ['code' => $code_de($TN), 'tel' => '+48600000000', 'but' => 'connexion', 'email' => 'proprio@atelier.test', 'firma' => '1']);
ok('bon code : page admin, « Bienvenue sur Trooper. »', $n2->page() === 'admin' && $n2->a('Bienvenue sur Trooper.'), [$n2->url, $n2->texte()]);
$ln = $pdo->query("SELECT m.telephone, m.statut, f.etat FROM wsm_ai_membres m JOIN wsm_ai_firmy f ON f.id = m.firma_id WHERE f.nom = 'Essai Http SARL' AND m.role = 'proprietaire'")->fetch();
ok('propriétaire actif avec le numéro, entreprise en attente (l\'essai démarre au clic)', $ln && $ln['telephone'] === $TN && $ln['statut'] === 'actif' && $ln['etat'] === 'en_attente', $ln);
$n2->get('?p=accueil');
ok('la session est une session de téléphone, l\'espace est ouvert', $n2->page() !== 'connexion' && $n2->page() !== 'portable', $n2->url);
$n3 = $nav();
$n3->post('?p=essai', $champs + ['tel' => '+48 600 100 401']);
ok('re-soumission de l\'adresse (propriétaire avec numéro, adresse non prouvée) : pas de code, le lien envoyé est annoncé (N4)', $n3->page() === 'essai' && $n3->a('Un espace Trooper existe déjà pour cette adresse : nous vous avons envoyé un lien de connexion.') && !$n3->a('connectez-vous avec votre numéro') && $nb_sms('+48600100401') === 0, $n3->texte());
$n4 = $nav();
$n4->post('?p=essai', ['email' => 'zoe2@essai.test', 'entreprise' => 'Zoe Deux', 'agents' => ['commercial'], 'accepte' => '1', 'tel' => '+48 600 100 402']);
$n4->post('?p=code', ['action' => 'renvoyer']);
ok('renvoi : nouveau code envoyé', $n4->page() === 'code' && $nb_sms('+48600100402') === 2, $n4->texte());
ok('page du code de l\'essai : pas de repli « Pas reçu de SMS ? »', !$n4->a('Pas reçu de SMS'));

echo "-- essai squatté : le vrai titulaire de l'adresse reprend l'espace --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$TA = '+48600100501'; $TV = '+48600100502';
$a = $nav();
$a->post('?p=essai', ['entreprise' => 'Squat SARL', 'email' => 'vraie@essai.test', 'agents' => ['commercial'], 'accepte' => '1', 'tel' => '+48 600 100 501']);
$a->post('?p=code', ['code' => $code_de($TA)]);
ok('l\'attaquant ouvre son essai sur l\'adresse d\'autrui', $a->page() === 'admin', $a->url);
$v = $nav();
$v->post('?p=connexion&par=email', ['email' => 'vraie@essai.test']);
$ouvrir_lien($v, 'vraie@essai.test');
ok('le lien e-mail de la victime ouvre une session « portable »', $v->page() === 'portable', $v->url);
$v->post('?p=portable', ['tel' => '+48 600 100 502']);
$v->post('?p=code', ['code' => $code_de($TV)]);
ok('numéro vérifié : l\'espace s\'ouvre', in_array($v->page(), ['admin', 'accueil'], true), $v->url);
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$b = $nav();
$b->post('?p=connexion', ['tel' => '+48 600 100 501']);
$b->post('?p=code', ['code' => $code_de($TA)]);
ok('le code de l\'attaquant n\'ouvre rien', !in_array($b->page(), ['admin', 'accueil'], true), $b->url);

echo "\n-- équipe : colonne Portable, effacer un numéro --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$TP = '+48600100888';
$pdo->prepare("UPDATE wsm_ai_membres SET telephone = ? WHERE email = 'proprio@atelier.test'")->execute([$TP]);
$pdo->prepare("UPDATE wsm_ai_membres SET telephone = ? WHERE email = 'membre@atelier.test'")->execute(['+48600100777']);
$pdo->prepare("UPDATE wsm_ai_membres SET telephone = '' WHERE email = 'admin2@atelier.test'")->execute();
$o = $nav();
$o->post('?p=connexion', ['tel' => '+48 600 100 888']);
$o->post('?p=code', ['code' => $code_de($TP)]);
$o->get('?p=equipe');
ok('l\'équipe a une colonne « Portable »', $o->page() === 'equipe' && $o->a('Portable'), $o->url);
ok('numéro masqué du collaborateur', $o->a('+48 ••• ••777') && !$o->a('600100777'), $o->texte());
ok('« À ajouter » pour un membre sans numéro', $o->a('À ajouter'));
ok('bouton « Effacer le numéro »', $o->a('Effacer le numéro') && $o->a('name="effacer_tel"'));
$idM = (int) $pdo->query("SELECT id FROM wsm_ai_membres WHERE email = 'membre@atelier.test'")->fetchColumn();
$o->post('?p=equipe', ['effacer_tel' => $idM]);
ok('l\'admin efface le numéro du collaborateur', $o->page() === 'equipe' && $o->a('Numéro effacé pour membre@atelier.test'), $o->texte());
ok('la ligne est vide', (string) $pdo->query("SELECT telephone FROM wsm_ai_membres WHERE id = $idM")->fetchColumn() === '');
$c = $nav();
$pdo->prepare("UPDATE wsm_ai_membres SET telephone = ? WHERE id = ?")->execute([$T2, $idM]);
$c->post('?p=connexion', ['tel' => '+48 600 100 202']);
$c->post('?p=code', ['code' => $code_de($T2)]);
$c->get('?p=equipe');
ok('un collaborateur reçoit « Accès insuffisant » sur équipe', $c->a('Accès insuffisant') && !$c->a('Effacer le numéro'), $c->texte());


echo "-- numéros : indicatif hors du polonais, pays (I1, I8) --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$n = $nav();
$n->post('?p=connexion', ['tel' => '06 12 34 56 78']);
ok('fr, numéro national : reste sur connexion, message « indicatif »', $n->page() === 'connexion' && $n->a('Saisissez votre numéro avec l\'indicatif du pays, par exemple +33 6 12 34 56 78.'), $n->texte());
$n->post('?p=connexion', ['tel' => '+1 212 555 0100']);
ok('pays non pris en charge : message', $n->page() === 'connexion' && $n->a('Ce pays n\'est pas encore pris en charge pour les SMS.'), $n->texte());
$n = $nav();
$n->get('?p=connexion&lang=pl');
$n->post('?p=connexion', ['tel' => '600 100 202']);
ok('pl, numéro national : page du code, +48', $n->page() === 'code' && $n->a('+48 ••• ••202'), $n->url);

echo "-- numéro d'une autre personne de l'entreprise (m7) --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$o = $nav();
$o->post('?p=connexion', ['tel' => '+48 600 100 888']);
$o->post('?p=code', ['code' => $code_de($TP)]);
$avT2 = $nb_sms($T2);
$o->post('?p=portable', ['tel' => '+48 600 100 202']);
ok('changer vers le numéro d\'un collègue : refusé, aucun SMS', $o->page() === 'portable' && $o->a('Ce numéro est déjà utilisé par une autre personne de cette entreprise.') && $nb_sms($T2) === $avT2, $o->texte());

echo "-- confirmer l'adresse d'un essai ouvert par SMS (I5) --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$lien_mail = function (string $email) use ($pdo): string {
    $st = $pdo->prepare("SELECT body FROM wsm_messages WHERE email = ? AND subject = 'Confirmez votre adresse e-mail Trooper' ORDER BY id DESC LIMIT 1");
    $st->execute([$email]);
    return preg_match('/p=lien&j=([a-f0-9]{48})/', (string) $st->fetchColumn(), $m) ? $m[1] : '';
};
$ouvrir_jeton = function (Nav $n, string $j): Nav { $n->get('?p=lien&j=' . $j); return $n->post('?p=lien', ['j' => $j]); };
$verifie = fn(): int => (int) $pdo->query("SELECT email_verifie FROM wsm_ai_membres WHERE email = 'zoe@essai.test' AND role = 'proprietaire'")->fetchColumn();
$jv = $lien_mail('zoe@essai.test');
ok('à la confirmation de l\'essai, un lien « confirmer votre adresse » est parti', strlen($jv) === 48 && $verifie() === 0);
$n2->get('?p=portable');
ok('Mon portable : « pas encore confirmée » et un bouton non jaune', $n2->a('Votre adresse e-mail n\'est pas encore confirmée.') && $n2->a('Renvoyer le lien de confirmation')
    && substr_count($n2->corps, 'btn primaire') === 1, $n2->texte());
$x = $nav();
$ouvrir_jeton($x, $jv);
ok('ouvert sans session : message, connexion, rien de confirmé', $x->page() === 'connexion' && $x->a('Ouvrez ce lien dans le navigateur où vous êtes connecté à Trooper.') && $verifie() === 0, $x->texte());
$x->get('?p=accueil');
ok('...et aucune session ouverte', $x->page() === 'connexion');
$n2->post('?p=portable', ['action' => 'verifier']);
$jv2 = $lien_mail('zoe@essai.test');
ok('renvoi du lien depuis Mon portable', $n2->page() === 'portable' && $n2->a('Lien de confirmation envoyé à zoe@essai.test.') && strlen($jv2) === 48 && $jv2 !== $jv, [$n2->page(), strlen($jv2), $jv2 === $jv, preg_match('/flash[^>]*>([^<]*)/', $n2->corps, $mm) ? $mm[1] : '']);
$ouvrir_jeton($o, $jv2);
ok('ouvert dans la session d\'un autre numéro : rien de confirmé', $o->page() === 'connexion' && $o->a('Ouvrez ce lien dans le navigateur') && $verifie() === 0, $o->texte());
$n2->post('?p=portable', ['action' => 'verifier']);
$ouvrir_jeton($n2, $lien_mail('zoe@essai.test'));
ok('ouvert dans la session du bon numéro : adresse confirmée', $n2->a('Votre adresse e-mail est confirmée.') && $verifie() === 1 && $n2->page() !== 'connexion', [$n2->url, $n2->texte()]);
$n2->get('?p=portable');
ok('Mon portable : plus de rappel', !$n2->a('pas encore confirmée') && !$n2->a('Renvoyer le lien de confirmation'));

echo "-- SMSAPI en panne : repli par lien e-mail (I2) --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$pdo->exec("INSERT INTO wsm_ai_sms_freins (sorte, cle, quand) VALUES ('panne', 'smsapi', " . time() . ")");
$p = $nav();
$p->get('?p=connexion');
ok('connexion : le formulaire e-mail directement, avec le message', $p->a('name="email"') && !$p->a('name="tel"') && $p->a('Les SMS ne partent pas pour le moment : recevez un lien par e-mail.'), $p->texte());
$ouvrir_lien($p, 'proprio@atelier.test');
ok('le lien e-mail d\'un membre qui a un numéro ouvre l\'espace (pas « portable »)', in_array($p->page(), ['accueil', 'admin', 'choisir'], true), $p->url);
$p->get('?p=equipe');
ok('...l\'espace entier', $p->page() === 'equipe' && $p->a('Équipe et droits'), $p->url);
$pdo->exec("UPDATE wsm_ai_sms_freins SET quand = quand - 1801 WHERE sorte = 'panne'");
$p->get('?p=equipe');
ok('panne de plus de 30 min : la session e-mail ne mène plus qu\'à « portable »', $p->page() === 'portable', $p->url);
$q = $nav();
$q->get('?p=connexion');
ok('connexion : le numéro de nouveau', $q->a('name="tel"') && !$q->a('Les SMS ne partent pas'));
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");

echo "-- supprimer l'espace : se reconnecter par un code SMS (I3) --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$session_fichier = function (Nav $n) use ($tmp): string {
    foreach (file($n->jar) ?: [] as $l) { $c = explode("\t", trim($l)); if (count($c) >= 7 && str_starts_with($c[5], 'trooper_sid')) return "$tmp/sess/sess_" . $c[6]; }
    return '';
};
$vieillir = function (Nav $n) use ($session_fichier): void {
    $f = $session_fichier($n);
    file_put_contents($f, preg_replace('/s:2:"at";i:\d+;/', 's:2:"at";i:' . (time() - 3600) . ';', (string) file_get_contents($f)));
};
$o = $nav();
$o->post('?p=connexion', ['tel' => '+48 600 100 888']);
$o->post('?p=code', ['code' => $code_de($TP)]);
$o->get('?p=confidentialite');
ok('session récente : le formulaire de suppression', $o->page() === 'confidentialite' && $o->a('name="supprimer_espace"'), $o->url);
$vieillir($o);
$o->get('?p=confidentialite');
ok('session ancienne, par téléphone : un code SMS au numéro de la session, pas de lien e-mail', $o->a('Recevoir un code de confirmation') && $o->a('+48 ••• ••888')
    && !$o->a('Recevoir un lien de reconnexion') && !$o->a('name="supprimer_espace"'), $o->texte());
$o->post('?p=confidentialite', ['supprimer_espace' => '1', 'confirmation' => 'x']);
ok('supprimer sans reconnexion : refus, « code par SMS »', $o->a('confirmez d\'abord votre identité (code par SMS)'), $o->texte());
$av = $nb_sms($TP);
$o->post('?p=confidentialite', ['recode' => '1']);
ok('code demandé : page du code, SMS au numéro de la session', $o->page() === 'code' && $nb_sms($TP) === $av + 1 && $o->a('+48 ••• ••888') && !$o->a('Pas reçu de SMS'), $o->texte());
$o->post('?p=code', ['code' => $mauvais($code_de($TP))]);
ok('mauvais code : « Code incorrect. »', $o->page() === 'code' && $o->a('Code incorrect.'), $o->texte());
$o->post('?p=code', ['code' => $code_de($TP)]);
ok('bon code : retour à Confidentialité, identité confirmée, suppression possible', $o->page() === 'confidentialite' && $o->a('Identité confirmée') && $o->a('name="supprimer_espace"'), $o->texte());
// Le code « reconnexion » ne vaut que pour la session du même numéro.
$vieillir($o);
$o->get('?p=confidentialite');
$o->post('?p=confidentialite', ['recode' => '1']);
$f = $session_fichier($o);
file_put_contents($f, preg_replace('/s:3:"tel";s:12:"\+48600100888";/', 's:3:"tel";s:12:"' . $T2 . '";', (string) file_get_contents($f), 1));
$o->post('?p=code', ['code' => $code_de($TP)]);
ok('session d\'un autre numéro : le code « reconnexion » est refusé', $o->page() === 'connexion', $o->url);

echo "-- repli e-mail --\n";
$n = $nav();
$n->get('?p=connexion&par=email');
ok('?par=email montre le formulaire e-mail', $n->a('name="email"') && $n->a('Recevoir mon lien'));

echo "\n$pass ok, $fail échec(s)\n";
exit($fail ? 1 : 0);
