<?php
// ============================================================================
//  e2e_import_charte.php, l'import de charte depuis un PDF (Trooper).
//  Base SQLite temporaire. Usage : php tests/e2e_import_charte.php
//  Section 1 : l'envoi en morceaux (agenci_envois.php, route ?p=envoi, envoi.js).
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$tmp = sys_get_temp_dir() . '/wsm-charte-' . getmypid();
@mkdir("$tmp/media", 0775, true);
putenv("WSM_SQLITE_PATH=$tmp/base.sqlite");
putenv('WSM_DB_ENGINE=sqlite');
putenv("WSM_MEDIA_DIR=$tmp/media");
putenv("WSM_DATA_DIR=$tmp");
register_shutdown_function(fn() => shell_exec('rm -rf ' . escapeshellarg($tmp)));

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/delivery.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/katalog.php';
require_once dirname(__DIR__) . '/shop.php';
require_once dirname(__DIR__) . '/mail.php';
require_once dirname(__DIR__) . '/agenci.php';
wsm_config_overlay(['shop_url' => 'https://trooper.test/shop', 'anthropic_api_key' => '']);
$pdo = wsm_bootstrap();
wsm_mail_transport(function (array $m) { return [true, '']; });
wsm_ai_pret($pdo);

// Une entreprise propriétaire de sa marque (F), un franchisé de cette marque (B), un collaborateur de F.
$idF = wsm_ai_firma_creer($pdo, 'Franchiseur Test', 'fr@atelier.test', 'essai');
$idB = wsm_ai_firma_creer($pdo, 'Franchisé B', 'b@atelier.test', 'essai');
$marqueId = wsm_ai_marque_creer($pdo, 'L\'Atelier test', $idF, 'client');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id IN (?,?)")->execute([$marqueId, $idF, $idB]);
$fF = wsm_ai_firma($pdo, $idF); $fB = wsm_ai_firma($pdo, $idB);
$mF = wsm_ai_membre($pdo, $idF, 'fr@atelier.test');
$mB = wsm_ai_membre($pdo, $idB, 'b@atelier.test');
wsm_ai_membre_enregistrer($pdo, $fF, $mF, 'collab@atelier.test', 'Collab', 'collaborateur', [], false);
$mC = wsm_ai_membre($pdo, $idF, 'collab@atelier.test');
wsm_ai_membre_enregistrer($pdo, $fF, $mF, 'admin2@atelier.test', 'Admin 2', 'admin', [], false);
$mA2 = wsm_ai_membre($pdo, $idF, 'admin2@atelier.test');

echo "webshop, end-to-end import de charte (Trooper)\n\n";
echo "-- 1. envoi en morceaux --\n";

$Mo = 1048576;
/** Un faux PDF de $n octets (signature %PDF- puis du hasard) et ses morceaux de 1 Mo. */
$faux = function (int $n): string { return '%PDF-1.4' . "\n" . random_bytes($n - 9); };
$decouper = fn(string $c): array => str_split($c, 1048576);
$envoyer = function (array $f, array $m, string $id, array $morceaux, array $indices = null) use ($tmp): array {
    $r = [true, ''];
    foreach ($indices ?? array_keys($morceaux) as $i) {
        file_put_contents("$tmp/piece.bin", $morceaux[$i]);
        $r = wsm_ai_envoi_morceau($f, $m, $id, $i, "$tmp/piece.bin");
        if (!$r[0]) return $r;
    }
    return $r;
};
$envois = wsm_data_dir() . '/trooper-envois';
$dossier = fn(string $id): string => wsm_data_dir() . '/trooper-envois/' . $id;
$nbMedias = fn(): int => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_medias")->fetchColumn();
$meta = ['portee' => 'client', 'titre' => 'Charte 3,4 Mo'];
/** Efface tous les envois en cours (le plafond par membre est de 3 : les scénarios repartent de zéro). */
$vider = function () { foreach (glob(wsm_data_dir() . '/trooper-envois/*', GLOB_ONLYDIR) ?: [] as $d) wsm_ai_envoi_effacer($d); };

$contenu = $faux((int) (3.4 * $Mo));
$morceaux = $decouper($contenu);
ok('3,4 Mo font 4 morceaux', count($morceaux) === 4 && strlen($morceaux[3]) < $Mo);
[$o, $id] = wsm_ai_envoi_ouvrir($fF, $mF, 'charte.pdf', strlen($contenu), 'document');
ok('ouvrir : identifiant de 24 hex', $o && preg_match('/^[a-f0-9]{24}$/', $id) === 1, $id);
ok('le dossier des envois refuse l\'accès web', is_file(wsm_data_dir() . '/trooper-envois/.htaccess') && trim((string) file_get_contents(wsm_data_dir() . '/trooper-envois/.htaccess')) === 'Require all denied');
ok('un dossier par envoi, avec ses métadonnées', is_file($dossier($id) . '/envoi.json'));
ok('les morceaux sont reçus', $envoyer($fF, $mF, $id, $morceaux)[0]);
$envJson = json_decode((string) file_get_contents($dossier($id) . '/envoi.json'), true);
ok('la méta garde entreprise, membre, nom, taille, morceaux reçus', (int) $envJson['firma_id'] === $idF && (int) $envJson['membre_id'] === (int) $mF['id']
   && $envJson['nom'] === 'charte.pdf' && (int) $envJson['taille'] === strlen($contenu) && $envJson['morceaux'] === [0, 1, 2, 3], $envJson);
[$okF, $msgF, $idMedia] = wsm_ai_envoi_finir($pdo, $fF, $mF, $id, $meta);
$fic = wsm_ai_media_fichier($pdo, $fF, (int) $idMedia);
ok('finir : un média, contenu identique octet pour octet', $okF && $nbMedias() === 1 && $fic && file_get_contents($fic['chemin']) === $contenu, $msgF);
ok('finir : le dossier de l\'envoi est effacé', !is_dir($dossier($id)));
ok('le média porte son titre et son nom d\'origine', wsm_ai_media($pdo, (int) $idMedia)['titre'] === 'Charte 3,4 Mo' && wsm_ai_media($pdo, (int) $idMedia)['type'] === 'document');
ok('finir une seconde fois : introuvable, toujours un seul média', !wsm_ai_envoi_finir($pdo, $fF, $mF, $id, $meta)[0] && $nbMedias() === 1);

// Reprise : le morceau 2 rejoué (et le 0 dans le désordre) ne change rien.
[, $id2] = wsm_ai_envoi_ouvrir($fF, $mF, 'rejoue.pdf', strlen($contenu), 'document');
$envoyer($fF, $mF, $id2, $morceaux, [3, 2, 0]);
ok('rejouer le morceau 2 est permis', $envoyer($fF, $mF, $id2, $morceaux, [2, 2, 1])[0]);
$envJson = json_decode((string) file_get_contents($dossier($id2) . '/envoi.json'), true);
ok('les morceaux reçus sont comptés une fois, dans l\'ordre', $envJson['morceaux'] === [0, 1, 2, 3], $envJson['morceaux']);
[$okF2, , $idM2] = wsm_ai_envoi_finir($pdo, $fF, $mF, $id2, ['portee' => 'client', 'titre' => 'Rejoué']);
ok('morceau rejoué : un seul média de plus, correct', $okF2 && $nbMedias() === 2 && file_get_contents(wsm_ai_media_fichier($pdo, $fF, (int) $idM2)['chemin']) === $contenu);

// Un morceau manquant : refus, le dossier est gardé et l'envoi peut être repris.
[, $id3] = wsm_ai_envoi_ouvrir($fF, $mF, 'trou.pdf', strlen($contenu), 'document');
$envoyer($fF, $mF, $id3, $morceaux, [0, 1, 3]);
[$okF3, $msgF3] = wsm_ai_envoi_finir($pdo, $fF, $mF, $id3, $meta);
ok('un morceau manquant : refus dit, rien d\'assemblé, dossier gardé', !$okF3 && $msgF3 !== '' && $nbMedias() === 2 && is_dir($dossier($id3)) && !is_file($dossier($id3) . '/assemble.bin'), $msgF3);
$envoyer($fF, $mF, $id3, $morceaux, [2]);
ok('après reprise du morceau manquant, l\'envoi se termine', wsm_ai_envoi_finir($pdo, $fF, $mF, $id3, ['portee' => 'client', 'titre' => 'Repris'])[0] && $nbMedias() === 3);

$vider();
// Taille annoncée 3 Mo, 3,4 Mo reçus.
[, $id4] = wsm_ai_envoi_ouvrir($fF, $mF, 'menteur.pdf', 3 * $Mo, 'document');
$r = $envoyer($fF, $mF, $id4, $morceaux);
ok('3 Mo annoncés, un 4e morceau : refusé (hors de l\'envoi)', !$r[0] && $r[1] !== '');
[, $id4b] = wsm_ai_envoi_ouvrir($fF, $mF, 'menteur2.pdf', 3 * $Mo, 'document');
$etroit = [$morceaux[0], $morceaux[1], $morceaux[3]];   // le dernier morceau (0,4 Mo) à la place du 3e (1 Mo)
$r = $envoyer($fF, $mF, $id4b, $etroit);
ok('3 Mo annoncés, un dernier morceau trop court : refusé', !$r[0]);
[$okF4, $msgF4] = wsm_ai_envoi_finir($pdo, $fF, $mF, $id4b, $meta);
ok('3 Mo annoncés, 3,4 Mo reçus : finir refuse, rien d\'assemblé', !$okF4 && $nbMedias() === 3 && is_dir($dossier($id4b)), $msgF4);
// Défense en profondeur : une taille falsifiée dans la méta est détectée à l'assemblage.
[, $id5] = wsm_ai_envoi_ouvrir($fF, $mF, 'falsifie.pdf', strlen($contenu), 'document');
$envoyer($fF, $mF, $id5, $morceaux);
$j = json_decode((string) file_get_contents($dossier($id5) . '/envoi.json'), true);
$j['taille'] = strlen($contenu) - 100000;
file_put_contents($dossier($id5) . '/envoi.json', json_encode($j));
[$okF5, $msgF5] = wsm_ai_envoi_finir($pdo, $fF, $mF, $id5, $meta);
ok('taille assemblée différente de la taille annoncée : refus, aucun média', !$okF5 && $nbMedias() === 3 && !is_file($dossier($id5) . '/assemble.bin'), $msgF5);

$vider();
// Morceau trop lourd.
[, $id6] = wsm_ai_envoi_ouvrir($fF, $mF, 'lourd.pdf', 5 * $Mo, 'document');
file_put_contents("$tmp/gros.bin", str_repeat('a', (int) (1.5 * $Mo)));
[$okG, $msgG] = wsm_ai_envoi_morceau($fF, $mF, $id6, 0, "$tmp/gros.bin");
ok('un morceau de 1,5 Mo est refusé', !$okG && $msgG !== '' && !is_file($dossier($id6) . '/p0'), $msgG);
file_put_contents("$tmp/vide.bin", '');
ok('un morceau vide est refusé', !wsm_ai_envoi_morceau($fF, $mF, $id6, 0, "$tmp/vide.bin")[0]);
ok('un index négatif est refusé', !wsm_ai_envoi_morceau($fF, $mF, $id6, -1, "$tmp/piece.bin")[0]);
ok('un chemin absent est refusé', !wsm_ai_envoi_morceau($fF, $mF, $id6, 0, "$tmp/nexiste-pas.bin")[0]);

$vider();
// Ouvrir : limites par type, droits.
ok('ouvrir : au-delà du maximum du type, refusé', !wsm_ai_envoi_ouvrir($fF, $mF, 'x.jpg', WSM_AI_MEDIA_MAX['photo'] + 1, 'photo')[0]);
ok('ouvrir : au maximum du type, accepté', wsm_ai_envoi_ouvrir($fF, $mF, 'x.jpg', WSM_AI_MEDIA_MAX['photo'], 'photo')[0]);
ok('ouvrir : type inconnu, taille nulle ou négative refusés', !wsm_ai_envoi_ouvrir($fF, $mF, 'x', 10, 'police')[0] && !wsm_ai_envoi_ouvrir($fF, $mF, 'x.pdf', 0, 'document')[0] && !wsm_ai_envoi_ouvrir($fF, $mF, 'x.pdf', -5, 'document')[0]);
ok('ouvrir : un collaborateur ne dépose rien', !wsm_ai_envoi_ouvrir($fF, $mC, 'x.pdf', 100, 'document')[0]);
$vider();
[, $idNom] = wsm_ai_envoi_ouvrir($fF, $mF, '../../etc/passwd', 10, 'document');
ok('le nom d\'origine n\'est jamais un chemin', json_decode((string) file_get_contents($dossier($idNom) . '/envoi.json'), true)['nom'] === 'passwd');

$vider();
// Qui peut toucher à quel envoi.
[, $idP] = wsm_ai_envoi_ouvrir($fF, $mF, 'prive.pdf', 2 * $Mo, 'document');
$deux = $decouper($faux(2 * $Mo));
ok('un autre membre de la même entreprise ne rejoint pas l\'envoi', !$envoyer($fF, $mA2, $idP, $deux)[0] && !is_file($dossier($idP) . '/p0'));
ok('un membre d\'une autre entreprise ne rejoint pas l\'envoi', !$envoyer($fB, $mB, $idP, $deux)[0] && !is_file($dossier($idP) . '/p0'));
$envoyer($fF, $mF, $idP, $deux);
ok('un autre membre ne finit pas l\'envoi', !wsm_ai_envoi_finir($pdo, $fF, $mA2, $idP, $meta)[0] && is_dir($dossier($idP)));
ok('une autre entreprise ne finit pas l\'envoi', !wsm_ai_envoi_finir($pdo, $fB, $mB, $idP, ['portee' => 'client'])[0] && is_dir($dossier($idP)) && $nbMedias() === 3);
ok('un membre d\'une entreprise avec le même identifiant de membre ne passe pas', !wsm_ai_envoi_finir($pdo, $fB, ['id' => $mF['id']] + $mB, $idP, ['portee' => 'client'])[0]);
$mauvaisAccepte = false;
foreach (['../x', '..', '../../etc', "$idP/../$idP", strtoupper($idP), substr($idP, 0, 23), $idP . 'a', '', '.', 'envoi.json'] as $mauvais) {
    $a = wsm_ai_envoi_morceau($fF, $mF, $mauvais, 0, "$tmp/piece.bin"); $b = wsm_ai_envoi_finir($pdo, $fF, $mF, $mauvais, $meta);
    if ($a[0] || $b[0]) { $mauvaisAccepte = true; ok("identifiant refusé : $mauvais", false); }
}
ok('des identifiants mal formés (« ../x » et autres) sont refusés', !$mauvaisAccepte);
ok('un identifiant bien formé mais inconnu est refusé', !wsm_ai_envoi_morceau($fF, $mF, str_repeat('0', 24), 0, "$tmp/piece.bin")[0] && !wsm_ai_envoi_finir($pdo, $fF, $mF, str_repeat('0', 24), $meta)[0]);
ok('rien n\'a été écrit hors des dossiers d\'envoi', !is_dir(wsm_data_dir() . '/x') && !is_dir(dirname(wsm_data_dir()) . '/x'));

$vider();
// Le contenu est contrôlé par la médiathèque, comme pour un envoi classique.
[, $idHtml] = wsm_ai_envoi_ouvrir($fF, $mF, 'faux.pdf', 3000, 'document');
$envoyer($fF, $mF, $idHtml, ['<html><script>alert(1)</script></html>' . str_repeat(' ', 3000 - 38)]);
[$okH, $msgH] = wsm_ai_envoi_finir($pdo, $fF, $mF, $idHtml, $meta);
ok('un faux PDF assemblé est refusé par la médiathèque (signature)', !$okH && $nbMedias() === 3 && !is_file($dossier($idHtml) . '/assemble.bin'), $msgH);
[, $idRef] = wsm_ai_envoi_ouvrir($fF, $mF, 'a.pdf', 100, 'document');
$envoyer($fF, $mF, $idRef, [$faux(100)]);
ok('les droits de la médiathèque s\'appliquent (portée marque refusée à un franchisé)', !wsm_ai_envoi_finir($pdo, $fB, $mB, $idRef, ['portee' => 'marque'])[0]);

// Plafonds : 3 envois en cours par membre, 200 Mo annoncés par entreprise.
$vider();
$trois = [];
for ($i = 0; $i < 3; $i++) $trois[] = wsm_ai_envoi_ouvrir($fF, $mF, "plafond$i.pdf", 10, 'document');
[$okQ, $msgQ] = wsm_ai_envoi_ouvrir($fF, $mF, 'plafond3.pdf', 10, 'document');
ok('un membre ouvre 3 envois, pas un 4e (message dit, rien créé)', $trois[0][0] && $trois[1][0] && $trois[2][0] && !$okQ && $msgQ !== ''
   && count(glob("$envois/*", GLOB_ONLYDIR)) === 3, $msgQ);
ok('un autre membre de la même entreprise garde ses 3 envois', wsm_ai_envoi_ouvrir($fF, $mA2, 'autre.pdf', 10, 'document')[0]);
ok('une autre entreprise n\'est pas gênée', wsm_ai_envoi_ouvrir($fB, $mB, 'b.pdf', 10, 'document')[0]);
$envoyer($fF, $mF, $trois[0][1], [$faux(10)]);
ok('terminer un envoi libère une place', wsm_ai_envoi_finir($pdo, $fF, $mF, $trois[0][1], ['portee' => 'client', 'titre' => 'Libère'])[0] && wsm_ai_envoi_ouvrir($fF, $mF, 'apres.pdf', 10, 'document')[0]);
$vider();
$gros = 50 * $Mo;
$cinquante = [];
for ($i = 0; $i < 3; $i++) $cinquante[] = wsm_ai_envoi_ouvrir($fF, $mF, "video$i.mp4", $gros, 'video')[0];
ok('150 Mo annoncés par un membre : acceptés', $cinquante === [true, true, true]);
ok('200 Mo au total pour l\'entreprise : accepté', wsm_ai_envoi_ouvrir($fF, $mA2, 'video3.mp4', $gros, 'video')[0]);
[$okV, $msgV] = wsm_ai_envoi_ouvrir($fF, $mA2, 'video4.mp4', 1, 'video');
ok('au-delà de 200 Mo annoncés pour l\'entreprise : refusé et dit', !$okV && str_contains($msgV, '200') && count(glob("$envois/*", GLOB_ONLYDIR)) === 4, $msgV);
ok('les 200 Mo d\'une entreprise ne gênent pas une autre', wsm_ai_envoi_ouvrir($fB, $mB, 'video-b.mp4', $gros, 'video')[0]);
$vider();
// Un second « finir » sur le même envoi (séquentiel) : aucun second média.
[, $idDeux] = wsm_ai_envoi_ouvrir($fF, $mF, 'deux.pdf', 100, 'document');
$envoyer($fF, $mF, $idDeux, [$faux(100)]);
$avantDeux = $nbMedias();
$a = wsm_ai_envoi_finir($pdo, $fF, $mF, $idDeux, ['portee' => 'client', 'titre' => 'Une seule fois']);
$b = wsm_ai_envoi_finir($pdo, $fF, $mF, $idDeux, ['portee' => 'client', 'titre' => 'Une seule fois']);
ok('deux « finir » de suite : un seul média, le second est refusé', $a[0] && !$b[0] && $nbMedias() === $avantDeux + 1 && !is_dir($dossier($idDeux)), [$a, $b]);
// Le même, avec un « finir » qui a lu la méta avant la fin du premier : le dossier a disparu, le verrou obtenu ne suffit pas.
[, $idTrois] = wsm_ai_envoi_ouvrir($fF, $mF, 'trois.pdf', 100, 'document');
$envoyer($fF, $mF, $idTrois, [$faux(100)]);
$tenu = fopen($dossier($idTrois) . '/envoi.json', 'r');   // le « B » qui a déjà ouvert la méta
$a = wsm_ai_envoi_finir($pdo, $fF, $mF, $idTrois, ['portee' => 'client', 'titre' => 'Premier']);
ok('le dossier part avant le rendu du verrou : un second finir qui attendait n\'ajoute rien', $a[0] && !is_file($dossier($idTrois) . '/envoi.json') && flock($tenu, LOCK_EX | LOCK_NB) && !is_file($dossier($idTrois) . '/envoi.json'));
fclose($tenu);
$vider();

$vider();
// Nettoyage.
$envois = wsm_data_dir() . '/trooper-envois';
[, $vieux] = wsm_ai_envoi_ouvrir($fF, $mF, 'vieux.pdf', 10, 'document');
[, $recent] = wsm_ai_envoi_ouvrir($fF, $mF, 'recent.pdf', 10, 'document');
touch($dossier($vieux), time() - 25 * 3600);
touch($dossier($recent), time() - 3600);
@mkdir("$envois/pas-un-envoi", 0775);
touch("$envois/pas-un-envoi", time() - 99 * 3600);
$avantN = count(glob("$envois/*", GLOB_ONLYDIR));
$n = wsm_ai_envois_nettoyer();
ok('le nettoyage efface l\'envoi de 25 h et garde celui de 1 h', $n >= 1 && !is_dir($dossier($vieux)) && is_dir($dossier($recent)));
ok('le nettoyage ne touche qu\'aux dossiers d\'envoi (24 hex) et au .htaccess', is_dir("$envois/pas-un-envoi") && is_file("$envois/.htaccess"));
ok('le nettoyage compte ce qu\'il efface', $n === 1 || $n === $avantN - count(glob("$envois/*", GLOB_ONLYDIR)), $n);
ok('un âge maximal plus court efface davantage', wsm_ai_envois_nettoyer(1800) >= 1 && !is_dir($dossier($recent)));
[, $horloge] = wsm_ai_envoi_ouvrir($fF, $mF, 'horloge.pdf', 10, 'document');
touch($dossier($horloge), time() - 30 * 3600);
$z = wsm_ai_zegar($pdo);
ok('l\'horloge efface les envois de plus de 24 h et le compte', isset($z['envois_nettoyes']) && $z['envois_nettoyes'] >= 1 && !is_dir($dossier($horloge)), $z);
$resteVieux = false;
foreach (glob("$envois/*", GLOB_ONLYDIR) ?: [] as $d) if (preg_match('/^[a-f0-9]{24}$/', basename($d)) && time() - filemtime($d) >= 86400) $resteVieux = true;
ok('plus aucun envoi de plus de 24 h après l\'horloge', !$resteVieux);

// ---------------------------------------------------------------------------
$vider();
echo "\n-- 2. la route ?p=envoi et le script envoi.js --\n";
foreach (get_defined_vars() as $v) if ($v instanceof PDOStatement) $v->closeCursor();
require_once dirname(__DIR__) . '/funkcje.php';
wsm_funkcja_zapisz($pdo, 'agenci', true, 'e2e');
$srv = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr((string) stream_socket_get_name($srv, false), ':'), 1);
fclose($srv);
$journalSrv = "$tmp/serveur.log";
$env = 'WSM_DB_ENGINE=sqlite WSM_SQLITE_PATH=' . escapeshellarg("$tmp/base.sqlite") . ' WSM_DATA_DIR=' . escapeshellarg($tmp)
     . ' WSM_MEDIA_DIR=' . escapeshellarg("$tmp/media") . ' WSM_DESIGN_SYSTEM=trooper-agents';
$pidSrv = (int) trim((string) shell_exec("$env " . escapeshellarg(PHP_BINARY) . " -d display_errors=0 -d log_errors=1 -d upload_max_filesize=2M -d post_max_size=2M -S 127.0.0.1:$port -t " . escapeshellarg(dirname(__DIR__, 3))
     . ' > ' . escapeshellarg($journalSrv) . ' 2>&1 & echo $!'));
register_shutdown_function(function () use ($pidSrv) { if ($pidSrv > 0) @exec("kill $pidSrv 2>/dev/null"); });
$jarre = "$tmp/cookies.txt";
$http = function (string $q, ?array $post = null, bool $sansCookie = false, ?string $methode = null) use ($port, $jarre): array {
    $ch = curl_init("http://127.0.0.1:$port/trooper/" . $q);
    $h = [];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$h) { if (str_contains($l, ':')) { [$k, $v] = explode(':', $l, 2); $h[strtolower(trim($k))] = trim($v); } return strlen($l); }]);
    if (!$sansCookie) curl_setopt_array($ch, [CURLOPT_COOKIEFILE => $jarre, CURLOPT_COOKIEJAR => $jarre]);
    if ($post !== null) curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post]);
    if ($methode !== null) curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $methode);
    $b = curl_exec($ch);
    $r = ['code' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'type' => (string) ($h['content-type'] ?? ''), 'h' => $h, 'body' => (string) $b, 'json' => json_decode((string) $b, true)];
    curl_close($ch);
    return $r;
};
$csrf = fn(string $html) => preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $x) ? $x[1] : '';
for ($i = 0; $i < 50 && $http('?p=connexion')['code'] === 0; $i++) usleep(100000);
ok('le serveur de test répond', $http('?p=connexion')['code'] === 200, substr((string) @file_get_contents($journalSrv), 0, 300));
$ouvrirSession = function (string $email) use ($pdo, $http, $csrf, $jarre) {
    @unlink($jarre);
    $j = wsm_ai_jeton_creer($pdo, $email, 'connexion', '', 30);
    return $http('?p=lien', ['_csrf' => $csrf($http('?p=lien&j=' . $j)['body']), 'j' => $j]);
};

$sans = $http('?p=envoi', ['action' => 'ouvrir'], true);
ok('sans session : refus en JSON, rien d\'ouvert', $sans['code'] === 401 && str_starts_with($sans['type'], 'application/json') && ($sans['json']['ok'] ?? null) === false, [$sans['code'], $sans['type']]);
$c = $ouvrirSession('fr@atelier.test');
ok('le propriétaire ouvre sa session', $c['code'] === 303 && !str_contains($c['h']['location'] ?? '', 'connexion'));
$page = $http('?p=mediatheque');
$jeton = $csrf($page['body']);
ok('la page Médiathèque charge envoi.js (defer) et déclare l\'envoi', $page['code'] === 200 && preg_match('#<script defer src="envoi\.js\?v=\d+"></script>#', $page['body']) === 1
   && str_contains($page['body'], 'data-envoi="./?p=envoi"') && str_contains($page['body'], 'data-t-erreur='));
ok('le formulaire classique reste (sans JavaScript, envoi multipart)', preg_match('/<form[^>]*enctype="multipart\/form-data"[^>]*id="envoi"/', $page['body']) === 1 && str_contains($page['body'], 'type="file"'));
$js = $http('envoi.js', null, true);
ok('envoi.js est servi, sans dépendance, avec Blob.slice, 3 essais et une barre de progression', $js['code'] === 200 && str_contains($js['body'], '.slice(') && preg_match('/\b3\b/', $js['body']) === 1
   && str_contains($js['body'], 'progress') && !preg_match('/\b(import|require)\s*\(|jquery|\$\(/i', $js['body']));
ok('envoi.js : aucun tiret cadratin', !str_contains($js['body'], "\u{2014}"));
ok('GET ?p=envoi : 405 en JSON', ($g = $http('?p=envoi'))['code'] === 405 && ($g['json']['ok'] ?? null) === false);
$ns = $http('?p=envoi', ['action' => 'ouvrir', 'nom' => 'a.pdf', 'taille' => '10', 'type' => 'document']);
ok('sans jeton CSRF : 400, rien d\'ouvert', $ns['code'] === 400 && ($ns['json']['ok'] ?? null) === false && !isset($ns['json']['id']));
$avantD = count(glob("$envois/*", GLOB_ONLYDIR) ?: []);
$ns = $http('?p=envoi', ['_csrf' => 'faux', 'action' => 'ouvrir', 'nom' => 'a.pdf', 'taille' => '10', 'type' => 'document']);
ok('jeton CSRF faux : 400', $ns['code'] === 400 && count(glob("$envois/*", GLOB_ONLYDIR) ?: []) === $avantD);

$contenuR = $faux((int) (3.4 * $Mo));
$mR = $decouper($contenuR);
$o = $http('?p=envoi', ['_csrf' => $jeton, 'action' => 'ouvrir', 'nom' => 'par-la-route.pdf', 'taille' => (string) strlen($contenuR), 'type' => 'document']);
$idR = (string) ($o['json']['id'] ?? '');
ok('route : ouvrir rend {ok, id}', $o['code'] === 200 && ($o['json']['ok'] ?? null) === true && preg_match('/^[a-f0-9]{24}$/', $idR) === 1, $o['body']);
foreach ($mR as $i => $p) {
    file_put_contents("$tmp/r$i.bin", $p);
    $r = $http('?p=envoi', ['_csrf' => $jeton, 'action' => 'morceau', 'id' => $idR, 'index' => (string) $i, 'morceau' => new CURLFile("$tmp/r$i.bin", 'application/octet-stream', 'blob')]);
    if (!($r['json']['ok'] ?? false)) ok("route : morceau $i reçu", false, $r['body']);
}
ok('route : les 4 morceaux de 1 Mo passent malgré une limite serveur de 2 Mo', is_file($dossier($idR) . '/p3') && filesize($dossier($idR) . '/p0') === $Mo);
file_put_contents("$tmp/r1.bin", $mR[1]);
$rej = $http('?p=envoi', ['_csrf' => $jeton, 'action' => 'morceau', 'id' => $idR, 'index' => '1', 'morceau' => new CURLFile("$tmp/r1.bin", 'application/octet-stream', 'blob')]);
ok('route : rejouer un morceau est permis', ($rej['json']['ok'] ?? null) === true);
$mal = $http('?p=envoi', ['_csrf' => $jeton, 'action' => 'morceau', 'id' => '../x', 'index' => '0', 'morceau' => new CURLFile("$tmp/r1.bin", 'application/octet-stream', 'blob')]);
ok('route : l\'identifiant « ../x » est refusé', ($mal['json']['ok'] ?? null) === false && $mal['code'] >= 400);
$sansMorceau = $http('?p=envoi', ['_csrf' => $jeton, 'action' => 'morceau', 'id' => $idR, 'index' => '1']);
ok('route : un morceau absent est refusé', ($sansMorceau['json']['ok'] ?? null) === false);
$inc = $http('?p=envoi', ['_csrf' => $jeton, 'action' => 'inconnue', 'id' => $idR]);
ok('route : une action inconnue est refusée', ($inc['json']['ok'] ?? null) === false && $inc['code'] === 400);
$tab = $http('?p=envoi', ['_csrf' => $jeton, 'action' => 'ouvrir', 'nom[]' => 'x', 'taille[]' => '1', 'type[]' => 'document']);
ok('route : des champs en tableau ne cassent rien', in_array($tab['code'], [200, 400], true) && ($tab['json']['ok'] ?? null) === false);
$fin = $http('?p=envoi', ['_csrf' => $jeton, 'action' => 'finir', 'id' => $idR, 'portee' => 'client', 'titre' => 'Par la route']);
$trouve = array_values(array_filter(wsm_ai_medias($pdo, $fF), fn($x) => $x['titre'] === 'Par la route'));
ok('route : finir rend {ok, media_id} et le média est identique octet pour octet', ($fin['json']['ok'] ?? null) === true && $trouve && (int) $fin['json']['media_id'] === (int) $trouve[0]['id']
   && file_get_contents(wsm_ai_media_fichier($pdo, $fF, (int) $trouve[0]['id'])['chemin']) === $contenuR && !is_dir($dossier($idR)), $fin['body']);
$page2 = $http('?p=mediatheque');
ok('route : le message de réussite s\'affiche à la page suivante', str_contains($page2['body'], 'flash'));
$refus = $http('?p=envoi', ['_csrf' => $jeton, 'action' => 'finir', 'id' => $idR, 'portee' => 'client']);
ok('route : finir un envoi déjà fini est refusé', ($refus['json']['ok'] ?? null) === false && !isset($refus['json']['media_id']));

// Une autre entreprise ne rejoint pas l'envoi d'un autre.
$o2 = $http('?p=envoi', ['_csrf' => $jeton, 'action' => 'ouvrir', 'nom' => 'x.pdf', 'taille' => '2000', 'type' => 'document']);
$idF2 = (string) ($o2['json']['id'] ?? '');
$ouvrirSession('b@atelier.test');
$jetonB = $csrf($http('?p=mediatheque')['body']);
file_put_contents("$tmp/r1.bin", $faux(2000));
$vole = $http('?p=envoi', ['_csrf' => $jetonB, 'action' => 'morceau', 'id' => $idF2, 'index' => '0', 'morceau' => new CURLFile("$tmp/r1.bin", 'application/octet-stream', 'blob')]);
ok('route : l\'envoi d\'une autre entreprise n\'est pas atteignable', ($vole['json']['ok'] ?? null) === false && !is_file($dossier($idF2) . '/p0'));
$voleF = $http('?p=envoi', ['_csrf' => $jetonB, 'action' => 'finir', 'id' => $idF2, 'portee' => 'client']);
ok('route : ni terminé', ($voleF['json']['ok'] ?? null) === false && is_dir($dossier($idF2)));
$pasAdmin = wsm_ai_membre_enregistrer($pdo, $fB, $mB, 'collab-b@atelier.test', 'Collab B', 'collaborateur', [], false);
$ouvrirSession('collab-b@atelier.test');
$jetonC = $csrf($http('?p=accueil')['body']) ?: $csrf($http('?p=agent')['body']);
ok('le collaborateur a un jeton CSRF valide pour ce test', $jetonC !== '');
$pasAdminR = $http('?p=envoi', ['_csrf' => $jetonC !== '' ? $jetonC : 'x', 'action' => 'ouvrir', 'nom' => 'a.pdf', 'taille' => '10', 'type' => 'document']);
ok('route : un collaborateur n\'ouvre aucun envoi', ($pasAdminR['json']['ok'] ?? null) === false && $pasAdminR['code'] === 403);
// Accès support (lecture seule) : 403, rien d'ouvert.
[$oks, , $urlSup] = wsm_ai_support_ouvrir($pdo, $idF, 'support@trooper.test', 'test envoi lecture seule');
preg_match('/[?&]j=([a-f0-9]+)/', (string) $urlSup, $mj); $jSup = $mj[1] ?? '';
@unlink($jarre);
$http('?p=lien', ['_csrf' => $csrf($http('?p=lien&j=' . $jSup)['body']), 'j' => $jSup]);
$jetonS = $csrf($http('?p=mediatheque')['body']);
$avantS = count(glob("$envois/*", GLOB_ONLYDIR) ?: []);
$supR = $http('?p=envoi', ['_csrf' => $jetonS, 'action' => 'ouvrir', 'nom' => 'a.pdf', 'taille' => '10', 'type' => 'document']);
ok('route : un accès support (lecture seule) reçoit 403 et n\'ouvre rien', $oks && $jetonS !== '' && $supR['code'] === 403 && ($supR['json']['ok'] ?? null) === false
   && count(glob("$envois/*", GLOB_ONLYDIR) ?: []) === $avantS, [$oks, $supR['code'], $supR['body']]);

echo "\n-- 3. types Typographie et Illustration --\n";
$mediaDir = wsm_ai_media_dir();
$dep = fn(string $contenu, string $nom, string $type, array $f = null, array $m = null) => (function () use ($contenu, $nom, $type, $f, $m, $pdo, $fF, $mF, $tmp) {
    file_put_contents("$tmp/depot.bin", $contenu);
    return wsm_ai_media_ajouter_chemin($pdo, $f ?? $fF, $m ?? $mF, "$tmp/depot.bin", $nom, ['type' => $type, 'portee' => 'client']);
})();
$entetes = ['ttf' => "\x00\x01\x00\x00", 'ttf2' => 'true', 'otf' => 'OTTO', 'woff2' => 'wOF2'];
$ids = [];
foreach ($entetes as $cle => $tete) {
    $ext = $cle === 'ttf2' ? 'ttf' : $cle;
    [$okp, $msgp, $idp] = $dep($tete . random_bytes(300), "Marque-$cle.$ext", 'typographie');
    $ligne = $okp ? wsm_ai_media($pdo, $idp) : null;
    ok("police $cle (signature réelle) acceptée, stockée en .$ext sous un nom aléatoire", $okp && $ligne && $ligne['type'] === 'typographie' && $ligne['mime'] === WSM_AI_MEDIA_MIMES[$ext]
       && preg_match('/^[a-f0-9]{24}\.' . $ext . '$/', $ligne['fichier']) === 1 && wsm_ai_media_nom_valide($ligne['fichier']) && is_file("$mediaDir/{$ligne['fichier']}"), [$okp, $msgp]);
    if ($okp) $ids[$cle] = $idp;
}
[$okH, $msgH] = $dep('<html><script>alert(1)</script></html>' . str_repeat(' ', 100), 'faux.woff2', 'typographie');
ok('un HTML renommé .woff2 est refusé par la signature', !$okH && $msgH !== '');
[$okS, ] = $dep('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'x.ttf', 'typographie');
ok('un SVG avec script renommé .ttf est refusé', !$okS);
[$okP, ] = $dep("\x89PNG\r\n\x1a\n" . random_bytes(100), 'x.otf', 'typographie');
ok('un PNG renommé .otf est refusé', !$okP);
[$okG, $msgG] = $dep("\x00\x01\x00\x00" . str_repeat('a', 10 * $Mo), 'gros.ttf', 'typographie');
ok('une police de plus de 10 Mo est refusée', !$okG && str_contains($msgG, '10'));
ok('plafonds : police 10 Mo, illustration 8 Mo, PDF 50 Mo', WSM_AI_MEDIA_MAX['typographie'] === 10 * $Mo && WSM_AI_MEDIA_MAX['illustration'] === 8 * $Mo && WSM_AI_MEDIA_MAX['document'] === 50 * $Mo);
ok('l\'envoi en morceaux accepte les nouveaux types', wsm_ai_envoi_ouvrir($fF, $mF, 'a.ttf', 100, 'typographie')[0] && wsm_ai_envoi_ouvrir($fF, $mF, 'a.png', 100, 'illustration')[0]
   && !wsm_ai_envoi_ouvrir($fF, $mF, 'a.ttf', 11 * $Mo, 'typographie')[0]);
$vider();

// Illustration : image ré-encodée comme une photo.
$gd = imagecreatetruecolor(40, 30); imagefill($gd, 0, 0, imagecolorallocate($gd, 200, 30, 30));
ob_start(); imagepng($gd); $png = (string) ob_get_clean(); imagedestroy($gd);
[$okI, $msgI, $idI] = $dep($png, 'motif.png', 'illustration');
$li = $okI ? wsm_ai_media($pdo, $idI) : null;
ok('illustration PNG acceptée et ré-encodée', $okI && $li && $li['type'] === 'illustration' && in_array($li['mime'], ['image/webp', 'image/png', 'image/jpeg'], true) && (int) $li['largeur'] === 40, [$okI, $msgI]);
[$okT, ] = $dep('juste du texte, pas une image', 'x.png', 'illustration');
ok('un texte n\'est pas une illustration', !$okT);

// SVG : jamais gardé.
$svgSain = '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="30"><rect width="40" height="30" fill="#c81e1e"/></svg>';
$svgScript = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert("PWNED")</script><rect width="9" height="9"/></svg>';
$aucunSvg = function () use ($mediaDir): bool { foreach (glob("$mediaDir/*") ?: [] as $x) if (preg_match('/svg/i', basename($x)) || str_contains((string) @file_get_contents($x, false, null, 0, 400), '<svg')) return false; return true; };
foreach ([
    'script' => $svgScript, 'onload' => '<svg xmlns="http://www.w3.org/2000/svg" onload="x()"><rect/></svg>', 'on* simple quote' => "<svg xmlns='http://www.w3.org/2000/svg'><rect onclick='x()'/></svg>",
    'href http' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><image xlink:href="http://evil.test/a.png"/></svg>',
    'href file' => '<svg xmlns="http://www.w3.org/2000/svg"><image href="file:///etc/passwd"/></svg>',
    'href data' => '<svg xmlns="http://www.w3.org/2000/svg"><image href="data:image/png;base64,AAAA"/></svg>',
    'url http' => '<svg xmlns="http://www.w3.org/2000/svg"><rect style="fill:url(http://evil.test/x)"/></svg>',
    'entité externe' => '<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg"><text>&x;</text></svg>',
    'foreignObject' => '<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><div/></foreignObject></svg>',
] as $nomSvg => $contenuSvg) ok("wsm_ai_media_svg_sur refuse : $nomSvg", !wsm_ai_media_svg_sur($contenuSvg));
ok('wsm_ai_media_svg_sur accepte un SVG sain (href interne « # » compris)', wsm_ai_media_svg_sur($svgSain) && wsm_ai_media_svg_sur('<svg xmlns="http://www.w3.org/2000/svg"><defs><g id="a"/></defs><use href="#a"/><rect fill="url(#a)"/></svg>'));
$avant = $nbMedias();
[$okV, $msgV] = $dep($svgScript, 'piege.svg', 'illustration');
ok('un SVG avec script est refusé avec un message, aucun média, aucun .svg sur disque', !$okV && $msgV !== '' && $nbMedias() === $avant && $aucunSvg(), $msgV);
ok('le message de refus d\'un SVG dangereux n\'est pas la clé brute vide', !str_contains($msgV, "\u{2014}"));
// Durcissement (relecture 1) : racine prouvée, dimensions plafonnées, balises à préfixe, DOCTYPE externe, SMIL sur href.
$avant = $nbMedias();
$mvg = "push graphic-context\n# <svg> dans un commentaire\nviewbox 0 0 640 480\nimage Over 0,0 0,0 'https://evil.test/x.png'\npop graphic-context\n";
[$okM, $msgM] = $dep($mvg, 'faux.svg', 'illustration');
ok('un MVG qui cite « <svg » en commentaire est refusé (racine non svg), aucun média', !$okM && $msgM === wsm_ai_t('Ce fichier n\'est pas un SVG valide.') && $nbMedias() === $avant, $msgM);
[$okM2, $msgM2] = $dep('<msl><image><read filename="https://evil.test/x"/></image></msl><!-- <svg> -->', 'faux2.svg', 'illustration');
ok('un MSL déguisé est refusé', !$okM2 && $msgM2 === wsm_ai_t('Ce fichier n\'est pas un SVG valide.'), $msgM2);
ok('wsm_ai_media_svg_valide : racine svg (préfixe d\'espace de noms compris) acceptée', wsm_ai_media_svg_valide($svgSain) === '' && wsm_ai_media_svg_valide('<s:svg xmlns:s="http://www.w3.org/2000/svg" width="10" height="10"/>') === ''
   && wsm_ai_media_svg_valide('<html><svg/></html>') === 'racine' && wsm_ai_media_svg_valide('pas du xml <svg') === 'racine');
[$okD, $msgD] = $dep('<svg xmlns="http://www.w3.org/2000/svg" width="100000" height="100000"><rect width="9" height="9"/></svg>', 'enorme.svg', 'illustration');
ok('un SVG de 100000 x 100000 est refusé avant tout rendu', !$okD && $msgD === wsm_ai_t('Les dimensions de ce SVG sont trop grandes.') && $nbMedias() === $avant, $msgD);
[$okD2, $msgD2] = $dep('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 99999 20"><rect/></svg>', 'vb.svg', 'illustration');
ok('un viewBox démesuré est refusé', !$okD2 && $msgD2 === wsm_ai_t('Les dimensions de ce SVG sont trop grandes.'), $msgD2);
ok('des dimensions raisonnables (12cm, 50%, viewBox 0 0 800 600) passent la validation', wsm_ai_media_svg_valide('<svg xmlns="http://www.w3.org/2000/svg" width="12cm" height="50%" viewBox="0 0 800 600"/>') === '');
ok('un width non numérique est refusé', wsm_ai_media_svg_valide('<svg xmlns="http://www.w3.org/2000/svg" width="calc(1px)"/>') === 'dimensions');
foreach ([
    'svg:script' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:svg="http://www.w3.org/2000/svg"><svg:script>alert(1)</svg:script></svg>',
    's:foreignObject' => '<s:svg xmlns:s="http://www.w3.org/2000/svg"><s:foreignObject><div/></s:foreignObject></s:svg>',
    'DOCTYPE avec sous-ensemble interne' => '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd" [ <!ELEMENT x ANY> ]><svg xmlns="http://www.w3.org/2000/svg"/>',
    'DOCTYPE public id non W3C' => '<!DOCTYPE svg PUBLIC "-//EVIL//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg xmlns="http://www.w3.org/2000/svg"/>',
    'DOCTYPE W3C mais adresse étrangère' => '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://evil.test/svg11.dtd"><svg xmlns="http://www.w3.org/2000/svg"/>',
    'DOCTYPE SYSTEM' => '<!DOCTYPE svg SYSTEM "http://evil.test/x.dtd"><svg xmlns="http://www.w3.org/2000/svg"/>',
    'DOCTYPE PUBLIC' => '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://evil.test/svg11.dtd"><svg xmlns="http://www.w3.org/2000/svg"/>',
    'SMIL set sur href' => '<svg xmlns="http://www.w3.org/2000/svg"><a href="#x"><set attributeName="href" to="javascript:alert(1)"/><text>x</text></a></svg>',
    'SMIL animate sur xlink:href' => '<svg xmlns="http://www.w3.org/2000/svg"><a><animate attributeName="xlink:href" values="http://evil.test"/></a></svg>',
    'SMIL préfixé' => '<svg xmlns="http://www.w3.org/2000/svg"><s:set xmlns:s="http://www.w3.org/2000/svg" attributeName=\'href\' to="x"/></svg>',
] as $nomSvg => $contenuSvg) {
    [$okX, $msgX] = $dep($contenuSvg, 'x.svg', 'illustration');
    ok("wsm_ai_media_svg_sur refuse : $nomSvg (et le dépôt aussi)", !wsm_ai_media_svg_sur($contenuSvg) && !$okX && $nbMedias() === $avant && $aucunSvg());
}
$illustrator = '<?xml version="1.0" encoding="utf-8"?>' . "\n" . '<!-- Generator: Adobe Illustrator 27 -->' . "\n"
    . '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">' . "\n"
    . '<svg version="1.1" xmlns="http://www.w3.org/2000/svg" width="40px" height="30px" viewBox="0 0 40 30"><rect width="40" height="30" fill="#c81e1e"/></svg>';
ok('un SVG 1.1 d\'Illustrator (DOCTYPE W3C officiel) passe le filtre et la validation', wsm_ai_media_svg_sur($illustrator) && wsm_ai_media_svg_valide($illustrator) === ''
   && wsm_ai_media_svg_sur('<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.0//EN" "http://www.w3.org/TR/2001/REC-SVG-20010904/DTD/svg10.dtd"><svg xmlns="http://www.w3.org/2000/svg"/>'));
if (!wsm_ai_media_svg_dispo()) {
    [$okIl, $msgIl] = $dep($illustrator, 'ai.svg', 'illustration');
    ok('Illustrator sans Imagick : refusé pour la raison Imagick, pas pour le DOCTYPE', !$okIl && $msgIl === wsm_ai_t('Ce serveur n\'accepte pas le SVG : exportez l\'illustration en PNG, JPEG ou WebP.') && $aucunSvg(), $msgIl);
}
ok('une animation sans lien (animate sur fill) reste permise', wsm_ai_media_svg_sur('<svg xmlns="http://www.w3.org/2000/svg"><rect><animate attributeName="fill" values="red;blue"/></rect></svg>'));
if (wsm_ai_media_svg_dispo()) {
    [$okV2, $msgV2, $idV2] = $dep($svgSain, 'logo.svg', 'illustration');
    $lv = $okV2 ? wsm_ai_media($pdo, $idV2) : null;
    ok('avec Imagick : un SVG sain est converti, le .svg n\'est pas gardé', $okV2 && $lv && !str_ends_with($lv['fichier'], '.svg') && $aucunSvg(), [$okV2, $msgV2]);
    [$okV3, ] = $dep($svgScript, 'piege.svg', 'illustration');
    ok('avec Imagick : le SVG avec script reste refusé avant conversion', !$okV3 && $aucunSvg());
    $pngSvg = wsm_ai_media_svg_png("$tmp/depot.bin");
    ok('wsm_ai_media_svg_png rend un PNG', $pngSvg !== null && str_starts_with((string) @file_get_contents((string) $pngSvg, false, null, 0, 8), "\x89PNG"));
    if ($pngSvg) @unlink($pngSvg);
} else {
    echo "  - SKIP : branche Imagick (conversion SVG vers PNG) : Imagick avec SVG est absent de ce serveur ; wsm_ai_media_svg_png est isolée, testée seulement en refus\n";
    [$okV2, $msgV2] = $dep($svgSain, 'logo.svg', 'illustration');
    ok('sans Imagick : même un SVG sain est refusé avec le message dédié, aucun .svg sur disque', !$okV2 && $msgV2 !== '' && $aucunSvg() && wsm_ai_media_svg_png("$tmp/depot.bin") === null, $msgV2);
}

// La page « media » : une police est toujours en pièce jointe.
$ouvrirSession('fr@atelier.test');
$pf = $http('?p=media&id=' . $ids['woff2']);
ok('media : une police WOFF2 est servie en pièce jointe, font/woff2, nosniff', $pf['code'] === 200 && str_starts_with($pf['h']['content-type'] ?? '', 'font/woff2')
   && str_starts_with($pf['h']['content-disposition'] ?? '', 'attachment') && ($pf['h']['x-content-type-options'] ?? '') === 'nosniff' && !str_contains($pf['h']['content-disposition'] ?? '', 'inline'), $pf['h']);
foreach (['ttf' => 'font/ttf', 'otf' => 'font/otf'] as $e => $mime) {
    $pp = $http('?p=media&id=' . $ids[$e]);
    ok("media : la police .$e a le bon Content-Type et reste en pièce jointe", $pp['code'] === 200 && str_starts_with($pp['h']['content-type'] ?? '', $mime) && str_starts_with($pp['h']['content-disposition'] ?? '', 'attachment') && str_contains($pp['h']['content-disposition'] ?? '', '.' . $e . '"'));
}
$pi = $http('?p=media&id=' . $idI);
ok('media : une illustration est servie en ligne', $pi['code'] === 200 && str_starts_with($pi['h']['content-disposition'] ?? '', 'inline') && str_starts_with($pi['h']['content-type'] ?? '', 'image/'));
$ficPol = wsm_ai_media_fichier($pdo, $fF, (int) $ids['woff2']);
ok('wsm_ai_media_fichier : une police n\'est jamais « inline »', $ficPol && $ficPol['inline'] === false);
// Même si la ligne annonçait un autre type, l'extension de police force la pièce jointe.
$pdo->prepare("UPDATE wsm_ai_medias SET type = 'photo' WHERE id = ?")->execute([$ids['woff2']]);
ok('une police étiquetée « photo » reste en pièce jointe (extension)', wsm_ai_media_fichier($pdo, $fF, (int) $ids['woff2'])['inline'] === false);
$pdo->prepare("UPDATE wsm_ai_medias SET type = 'typographie' WHERE id = ?")->execute([$ids['woff2']]);

// La médiathèque : filtres, icônes, vignettes, libellés.
$pm = $http('?p=mediatheque');
ok('médiathèque : « Typographie » et « Illustration » dans le formulaire et les filtres', substr_count($pm['body'], 'value="typographie"') >= 2 && substr_count($pm['body'], 'value="illustration"') >= 2);
ok('médiathèque : les polices ont une tuile icône, les illustrations une vignette image', str_contains($pm['body'], 'media-vignette icone') && preg_match('#<a class="media-vignette icone"[^>]*>.{0,900}?Typographie#s', $pm['body']) === 1
   && str_contains($pm['body'], '?p=media&amp;id=' . $idI . '"'));
$pfil = $http('?p=mediatheque&type=typographie');
ok('médiathèque : le filtre Typographie ne garde que les polices', substr_count($pfil['body'], 'class="media"') === 0 ? false : (substr_count($pfil['body'], '<li class="media"') === 4 && !str_contains($pfil['body'], '?p=media&amp;id=' . $idI . '"')), substr_count($pfil['body'], '<li class="media"'));
ok('médiathèque : l\'aide mentionne TTF, OTF, WOFF2 et le plafond de 10 Mo', str_contains($pm['body'], 'TTF, OTF') && str_contains($pm['body'], '10 Mo'));
ok('médiathèque : aucun tiret cadratin visible', !str_contains($pm['body'], "\u{2014}") && !str_contains($pfil['body'], "\u{2014}"));
foreach (['pl', 'en', 'nl'] as $lg) {
    $tr = require dirname(__DIR__) . "/agenci_lang/$lg.php";
    $bon = true;
    foreach (['Typographie', 'Illustration', 'Seules les polices TTF, OTF et WOFF2 sont acceptées.', 'Ce SVG contient du code actif ou des liens extérieurs : il est refusé.',
              'Ce fichier SVG est illisible.', 'Une illustration SVG est convertie en PNG.'] as $k) $bon = $bon && !empty($tr[$k]) && !str_contains($tr[$k], "\u{2014}");
    $bon = $bon && !empty($tr["Ce serveur n'accepte pas le SVG : exportez l'illustration en PNG, JPEG ou WebP."]);
    ok("traductions $lg : libellés des deux types et messages", $bon);
}
ok('traductions : fr garde « Typographie », « Illustration »', WSM_AI_MEDIA_TYPES['typographie'] === 'Typographie' && WSM_AI_MEDIA_TYPES['illustration'] === 'Illustration');

// Export et purge couvrent les nouveaux types.
[$okB, , $idPolB] = $dep("wOF2" . random_bytes(200), 'franchise.woff2', 'typographie', $fB, $mB);
[$okB2, , $idIlB] = $dep($png, 'franchise.png', 'illustration', $fB, $mB);
$fichB = [wsm_ai_media($pdo, $idPolB)['fichier'] ?? '', wsm_ai_media($pdo, $idIlB)['fichier'] ?? ''];
$exp = wsm_ai_marques_export($pdo, $fB);
$typesExp = array_column($exp['medias'] ?? [], 'type');
ok('export : les polices et illustrations du client sont dans son export', $okB && $okB2 && in_array('typographie', $typesExp, true) && in_array('illustration', $typesExp, true), $typesExp);
ok('les fichiers existent avant la purge', is_file("$mediaDir/{$fichB[0]}") && is_file("$mediaDir/{$fichB[1]}"));
[$okPu, ] = wsm_ai_purger($pdo, $idB, 'test', 'purge types');
$resteB = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_medias WHERE firma_id = $idB")->fetchColumn();
ok('purge : lignes et fichiers des nouveaux types effacés', $okPu && $resteB === 0 && !is_file("$mediaDir/{$fichB[0]}") && !is_file("$mediaDir/{$fichB[1]}"));
ok('purge : le fichier d\'une autre entreprise reste', is_file("$mediaDir/" . wsm_ai_media($pdo, $ids['otf'])['fichier']));

$journal = (string) @file_get_contents($journalSrv);
ok('aucun avertissement PHP côté serveur', !preg_match('/(Warning|Notice|Deprecated|Fatal error|Array to string)/', $journal), substr($journal, 0, 600));
if ($pidSrv > 0) @exec("kill $pidSrv 2>/dev/null; for i in $(seq 50); do kill -0 $pidSrv 2>/dev/null || break; sleep 0.1; done");

echo "\n$pass réussis, $fail échoués\n";
exit($fail > 0 ? 1 : 0);
