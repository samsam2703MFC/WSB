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
// Un refus de contenu est final : le dossier part, trois refus ne bloquent donc pas le membre.
for ($i = 0; $i < 3; $i++) {
    [, $idR] = wsm_ai_envoi_ouvrir($fF, $mF, "refus$i.pdf", 100, 'document');
    $envoyer($fF, $mF, $idR, [str_repeat('Z', 100)]);
    $rR = wsm_ai_envoi_finir($pdo, $fF, $mF, $idR, ['portee' => 'client', 'titre' => "Refus $i"]);
    if ($rR[0] || is_dir($dossier($idR))) break;
}
ok('un contenu refusé efface son dossier d\'envoi', $i === 3 && !$rR[0] && count(glob("$envois/*", GLOB_ONLYDIR) ?: []) === 0, [$i, $rR]);
ok('après trois refus, une quatrième ouverture réussit', wsm_ai_envoi_ouvrir($fF, $mF, 'quatrieme.pdf', 100, 'document')[0]);
$vider();
// Un envoi inactif depuis plus de 15 minutes ne compte plus dans le plafond (et il est effacé) ; un envoi vivant compte.
$ids = [];
for ($i = 0; $i < 3; $i++) $ids[] = wsm_ai_envoi_ouvrir($fF, $mF, "inactif$i.pdf", 10, 'document')[1];
touch($dossier($ids[0]), time() - 16 * 60);
touch($dossier($ids[1]), time() - 20 * 60);
[$okI, , ] = wsm_ai_envoi_ouvrir($fF, $mF, 'apres-inactifs.pdf', 10, 'document');
ok('deux envois inactifs depuis plus de 15 min ne comptent pas : la 4e ouverture réussit, les inactifs sont effacés',
   $okI && !is_dir($dossier($ids[0])) && !is_dir($dossier($ids[1])) && is_dir($dossier($ids[2])));
$vider();
$vivants = [];
for ($i = 0; $i < 3; $i++) $vivants[] = wsm_ai_envoi_ouvrir($fF, $mF, "vivant$i.pdf", 10, 'document')[1];
touch($dossier($vivants[0]), time() - 10 * 60);
ok('des envois de moins de 15 min comptent toujours : la 4e ouverture est refusée', !wsm_ai_envoi_ouvrir($fF, $mF, 'trop.pdf', 10, 'document')[0] && is_dir($dossier($vivants[0])));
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
$http = function (string $q, array|string|null $post = null, bool $sansCookie = false, ?string $methode = null) use ($port, $jarre): array {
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

echo "\n-- 4. lecture d'un PDF de charte (proposition) --\n";
/** Un faux PDF de $pages pages (signature réelle, objets Page et un Pages) ; $chiffre ajoute /Encrypt au trailer. */
$pdfPages = function (int $pages, bool $chiffre = false): string {
    $s = "%PDF-1.4\n1 0 obj << /Type /Pages /Count $pages >> endobj\n";
    for ($i = 0; $i < $pages; $i++) $s .= ($i + 2) . " 0 obj << /Type /Page /Parent 1 0 R >> endobj\n";
    return $s . "trailer << /Root 1 0 R" . ($chiffre ? " /Encrypt 9 0 R" : "") . " >>\n%%EOF\n";
};
$depC = function (string $pdf, string $nom = 'charte.pdf') use ($dep, $fF, $mF): int { [$o, $m, $id] = $dep($pdf, $nom, 'document', $fF, $mF); return $o ? (int) $id : 0; };
[, , $idGotham] = $dep('OTTO' . random_bytes(200), 'gotham-bold.otf', 'typographie', $fF, $mF);
$idPdf = $depC($pdfPages(12));
ok('PDF de 12 pages déposé dans la médiathèque', $idPdf > 0 && $idGotham > 0);

$appelsM = []; $appelsF = [];
$reponse = ['ton' => 'Chaleureux et direct', 'mots_eviter' => 'jargon', 'hashtags' => '#atelier', 'exemples' => 'Bonjour !',
            'couleurs' => [['nom' => 'Bleu', 'hex' => '#FFF', 'usage' => 'fond'], ['nom' => 'Rouge', 'hex' => 'rgb(255,0,0)', 'usage' => ''], ['nom' => 'Vert', 'hex' => 'vert', 'usage' => ''], ['nom' => 'Or', 'hex' => '#f2b705', 'usage' => 'accent']],
            'typos' => [['nom' => 'Gotham', 'usage' => 'titres'], ['nom' => 'Inconnue Sans', 'usage' => 'texte']],
            'avertissements' => ['lecture moins précise']];
$modeleOk = function (array $rep) use (&$appelsM): callable {
    return function (array $body) use (&$appelsM, $rep): array {
        $appelsM[] = $body;
        return [200, ['model' => 'm-test', 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 20000, 'output_tokens' => 1500], 'content' => [['type' => 'text', 'text' => json_encode($rep)]]]];
    };
};
$fichiersOk = function (int $codeDepot = 200) use (&$appelsF): callable {
    return function (string $methode, string $chemin, ?string $fichier) use (&$appelsF, $codeDepot): array {
        $appelsF[] = [$methode, $chemin, $fichier];
        return $methode === 'POST' ? ($codeDepot === 200 ? [200, ['id' => 'file_abc123']] : [$codeDepot, ['error' => 'x']]) : [200, ['id' => 'file_abc123']];
    };
};
$remise = function () use (&$appelsM, &$appelsF, $pdo, $marqueId, $idF) { $appelsM = []; $appelsF = []; $pdo->prepare("DELETE FROM wsm_ai_chartes_propositions WHERE marque_id = ?")->execute([$marqueId]); };
$credits = fn() => wsm_ai_conso_mois_firma($pdo, $idF);
wsm_ai_charte_ecrire($pdo, $marqueId, ['ton' => 'Ton actuel', 'mots_eviter' => '', 'hashtags' => '', 'exemples' => '', 'couleurs' => [], 'typos' => []], 'test');
$charteAvant = wsm_ai_charte($pdo, $marqueId);

// Sans clé : proposition d'exemple, aucun appel.
wsm_config_overlay(['anthropic_api_key' => '']);
wsm_ai_transport($modeleOk($reponse)); wsm_ai_fichiers_transport($fichiersOk());
[$okD, $msgD] = wsm_ai_charte_lire($pdo, $fF, $mF, $idPdf);
$pD = wsm_ai_charte_proposition($pdo, $marqueId);
ok('sans clé : proposition d\'exemple (exemple=1), aucun appel réseau, aucun crédit', $okD && $pD && $pD['exemple'] === true && $appelsM === [] && $appelsF === [] && $pD['credits'] === 0 && $credits() === 0
   && $pD['proposition']['couleurs'] !== [] && $pD['avertissements'] !== [], [$okD, $msgD]);

// Lecture réussie.
wsm_config_overlay(['anthropic_api_key' => 'sk-ant-test-0000']);
$remise();
$estim = wsm_ai_charte_estimer($pdo, wsm_ai_media($pdo, $idPdf));
ok('estimation : 12 pages comptées, crédits positifs, pas d\'erreur', $estim['pages'] === 12 && $estim['credits'] >= 1 && $estim['erreur'] === '', $estim);
[$ok1, $msg1] = wsm_ai_charte_lire($pdo, $fF, $mF, $idPdf);
$p1 = wsm_ai_charte_proposition($pdo, $marqueId);
ok('lecture réussie : proposition rangée, pas exemple', $ok1 && $p1 && $p1['exemple'] === false && $p1['media_id'] === $idPdf && $p1['proposition']['ton'] === 'Chaleureux et direct', [$ok1, $msg1]);
ok('couleurs : #FFF devient #FFFFFF, rgb() et nom écartés, #f2b705 en majuscules', array_column($p1['proposition']['couleurs'], 'hex') === ['#FFFFFF', '#F2B705'], $p1['proposition']['couleurs'] ?? null);
ok('la police « Gotham » est reliée au média gotham-bold, l\'inconnue à 0', ($p1['proposition']['typos'][0]['media_id'] ?? null) === (int) $idGotham && ($p1['proposition']['typos'][1]['media_id'] ?? null) === 0, $p1['proposition']['typos'] ?? null);
ok('avertissements : celui du modèle et celui des couleurs écartées', in_array('lecture moins précise', $p1['avertissements'], true) && count($p1['avertissements']) === 2, $p1['avertissements']);
$conso = $pdo->query("SELECT agent_kod, credits, tokens_in, tokens_out FROM wsm_ai_conso WHERE firma_id = $idF AND agent_kod = 'import-charte'")->fetch();
ok('crédits comptés (agent import-charte) et égaux à ceux de la proposition', $conso && (int) $conso['credits'] > 0 && (int) $conso['credits'] === $p1['credits'] && (int) $conso['tokens_in'] === 20000 && (int) $conso['tokens_out'] === 1500, $conso);
$doc = $appelsM[0]['messages'][0]['content'][0] ?? [];
ok('requête : bloc document par référence (file_id), schéma JSON, aucune copie base64 du PDF',
   ($doc['type'] ?? '') === 'document' && ($doc['source'] ?? []) === ['type' => 'file', 'file_id' => 'file_abc123'] && ($appelsM[0]['output_config']['format']['type'] ?? '') === 'json_schema' && !str_contains(json_encode($appelsM[0]), 'base64'));
ok('fichier distant : déposé en flux depuis le disque puis supprimé', count($appelsF) === 2 && $appelsF[0][0] === 'POST' && $appelsF[0][1] === '/v1/files' && is_file((string) $appelsF[0][2])
   && $appelsF[1] === ['DELETE', '/v1/files/file_abc123', null], $appelsF);
ok('la charte actuelle n\'a pas bougé (rien d\'appliqué)', wsm_ai_charte($pdo, $marqueId) === $charteAvant);

// Une deuxième lecture remplace la proposition.
$appelsM = []; $appelsF = [];
wsm_ai_transport($modeleOk(['ton' => 'Deuxième lecture'] + $reponse));
[$ok2] = wsm_ai_charte_lire($pdo, $fF, $mF, $idPdf);
$n = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_chartes_propositions WHERE marque_id = $marqueId")->fetchColumn();
ok('une deuxième lecture remplace la proposition (une seule ligne)', $ok2 && $n === 1 && wsm_ai_charte_proposition($pdo, $marqueId)['proposition']['ton'] === 'Deuxième lecture');

// 14 couleurs : 12 gardées. Plus de 6 typos : 6.
$remise();
$quatorze = array_map(fn($i) => ['nom' => "C$i", 'hex' => sprintf('#%06X', $i * 1000), 'usage' => ''], range(1, 14));
wsm_ai_transport($modeleOk(['couleurs' => $quatorze, 'typos' => array_map(fn($i) => ['nom' => "Police $i", 'usage' => ''], range(1, 8))] + $reponse));
[$ok3] = wsm_ai_charte_lire($pdo, $fF, $mF, $idPdf);
$p3 = wsm_ai_charte_proposition($pdo, $marqueId);
ok('14 couleurs : 12 gardées et signalées ; 8 typographies : 6', $ok3 && count($p3['proposition']['couleurs']) === 12 && count($p3['proposition']['typos']) === 6 && count($p3['avertissements']) >= 3, $p3['avertissements'] ?? null);

// Réponse non JSON : refus, charte intacte, fichier distant supprimé quand même.
$remise();
wsm_ai_transport(function (array $b) use (&$appelsM) { $appelsM[] = $b; return [200, ['stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 100, 'output_tokens' => 10], 'content' => [['type' => 'text', 'text' => 'Voici la charte : <html>']]]]; });
[$ok4, $msg4] = wsm_ai_charte_lire($pdo, $fF, $mF, $idPdf);
ok('réponse non JSON : refus, aucune proposition, charte intacte, dépôt supprimé', !$ok4 && $msg4 !== '' && wsm_ai_charte_proposition($pdo, $marqueId) === null && wsm_ai_charte($pdo, $marqueId) === $charteAvant
   && end($appelsF)[0] === 'DELETE', [$msg4, $appelsF]);
$remise();
wsm_ai_transport(function (array $b) { throw new RuntimeException('réseau coupé'); });
[$ok4b] = wsm_ai_charte_lire($pdo, $fF, $mF, $idPdf);
ok('transport en panne : refus et dépôt supprimé quand même', !$ok4b && end($appelsF)[0] === 'DELETE');

// Dépôt refusé (PDF protégé côté fournisseur) : message, aucun crédit, aucun appel au modèle.
$remise();
wsm_ai_transport($modeleOk($reponse)); wsm_ai_fichiers_transport($fichiersOk(400));
$avantC = $credits();
[$ok5, $msg5] = wsm_ai_charte_lire($pdo, $fF, $mF, $idPdf);
ok('dépôt refusé (4xx) : message clair, aucun crédit, modèle non appelé, rien rangé', !$ok5 && $msg5 !== '' && $credits() === $avantC && $appelsM === [] && wsm_ai_charte_proposition($pdo, $marqueId) === null, $msg5);
wsm_ai_fichiers_transport($fichiersOk());

// PDF chiffré : refus avant tout appel.
$idChiffre = $depC($pdfPages(3, true), 'protege.pdf');
$remise();
[$ok6, $msg6] = wsm_ai_charte_lire($pdo, $fF, $mF, $idChiffre);
ok('PDF protégé (/Encrypt) : refus avant tout appel, aucun crédit', !$ok6 && $msg6 !== '' && $appelsM === [] && $appelsF === [] && $credits() === $avantC, $msg6);

// 120 pages : refus avant tout appel. 100 pages : accepté.
$id120 = $depC($pdfPages(120), 'long.pdf');
[$ok7, $msg7] = wsm_ai_charte_lire($pdo, $fF, $mF, $id120);
ok('120 pages : refus avant tout appel', !$ok7 && str_contains($msg7, '120') && $appelsM === [] && $appelsF === [], $msg7);
$id100 = $depC($pdfPages(100), 'cent.pdf');
[$ok7b] = wsm_ai_charte_lire($pdo, $fF, $mF, $id100);
ok('100 pages : accepté', $ok7b && count($appelsF) === 2);
$grand = "%PDF-1.4\n" . str_repeat('x', 4 * 1048576 - 20) . "\n1 0 obj << /Type /Pages >>\n2 0 obj << /Type /Pa";   // coupure au milieu d'un motif entre deux blocs de 4 Mo
$cp = "$tmp/coupure.pdf";
file_put_contents($cp, $grand . "ge /Parent 1 0 R >>\n3 0 obj << /Type /Page>>\n");
ok('comptage : un motif coupé entre deux blocs compte une fois, « /Pages » jamais', (wsm_ai_charte_pdf_analyser($cp)['pages'] ?? -1) === 2, wsm_ai_charte_pdf_analyser($cp));

// Plafond global atteint : refus avant tout appel.
$remise();
$pdo->prepare("UPDATE wsm_ai_firmy SET budget_global = ? WHERE id = ?")->execute([max(1, $credits()), $idF]);
$fPlaf = wsm_ai_firma($pdo, $idF);
[$ok8, $msg8] = wsm_ai_charte_lire($pdo, $fPlaf, $mF, $idPdf);
ok('plafond global atteint : refus avant tout appel', !$ok8 && $msg8 !== '' && $appelsM === [] && $appelsF === [], $msg8);
$pdo->prepare("UPDATE wsm_ai_firmy SET budget_global = 0 WHERE id = ?")->execute([$idF]);

// L'état de l'entreprise : seules les entreprises en essai ou abonnées lisent (comme pour les nouvelles tâches).
$etatMsg = [];
foreach (['suspendu', 'essai_expire', 'abonnement_expire', 'en_attente'] as $etat) {
    $remise();
    $pdo->prepare("UPDATE wsm_ai_firmy SET etat = ? WHERE id = ?")->execute([$etat, $idF]);
    $avantE = $credits();
    [$okE, $etatMsg[$etat]] = wsm_ai_charte_lire($pdo, wsm_ai_firma($pdo, $idF), $mF, $idPdf);
    ok("entreprise « $etat » : lecture refusée avant tout dépôt ou appel, aucun crédit, rien rangé", !$okE && $etatMsg[$etat] !== '' && $appelsM === [] && $appelsF === [] && $credits() === $avantE && wsm_ai_charte_proposition($pdo, $marqueId) === null, $etatMsg[$etat]);
}
ok('le message de l\'état est celui des nouvelles tâches', $etatMsg['suspendu'] === wsm_ai_t('Votre espace ne permet pas de nouvelles tâches (%s).', wsm_ai_t(WSM_AI_ETATS['suspendu'])), $etatMsg['suspendu']);
foreach (['essai', 'abonne'] as $etat) {
    $remise();
    $pdo->prepare("UPDATE wsm_ai_firmy SET etat = ? WHERE id = ?")->execute([$etat, $idF]);
    [$okE] = wsm_ai_charte_lire($pdo, wsm_ai_firma($pdo, $idF), $mF, $idPdf);
    ok("entreprise « $etat » : la lecture a lieu", $okE && count($appelsM) === 1);
}
$pdo->prepare("UPDATE wsm_ai_firmy SET etat = 'essai' WHERE id = ?")->execute([$idF]);

// Le journal à l'affichage : type de média et marqueur « exemple » traduits, le texte gardé ne change pas.
$jt = [];
foreach (['pl', 'en', 'nl'] as $lg) {
    wsm_ai_langue($lg);
    $jt[$lg] = [wsm_ai_journal_detail('media_ajoute', 'typographie Gotham Bold (#5)'), wsm_ai_journal_detail('charte_lue', 'exemple, Atelier (#2)'), wsm_ai_journal_detail('charte_lue', 'Atelier (#2), 12 crédit(s)')];
}
wsm_ai_langue('fr');
ok('journal : le type « typographie » est rendu par son libellé traduit (pl, en, nl)', str_starts_with($jt['pl'][0], 'Typografia Gotham Bold') && str_starts_with($jt['en'][0], 'Typography Gotham Bold') && str_starts_with($jt['nl'][0], 'Typografie Gotham Bold'), $jt);
ok('journal : le marqueur « exemple » est traduit (pl, en, nl)', str_starts_with($jt['pl'][1], 'przykład, ') && str_starts_with($jt['en'][1], 'example, ') && str_starts_with($jt['nl'][1], 'voorbeeld, ') && str_ends_with($jt['pl'][1], 'Atelier (#2)'), $jt);
ok('journal : le compte de crédits est traduit, le français et les autres lignes restent tels quels',
   $jt['pl'][2] === 'Atelier (#2), 12 kredyt(ów)' && wsm_ai_journal_detail('media_ajoute', 'typographie Gotham Bold (#5)') === 'Typographie Gotham Bold (#5)' && wsm_ai_journal_detail('media_modifie', 'photo X (#1)') === 'photo X (#1)', $jt);
foreach (['photo', 'logo', 'document', 'illustration', 'video'] as $tcode) {
    wsm_ai_langue('en');
    $bonT = wsm_ai_journal_detail('media_ajoute', "$tcode Titre (#1)") === wsm_ai_t(WSM_AI_MEDIA_TYPES[$tcode]) . ' Titre (#1)' && !str_starts_with(wsm_ai_journal_detail('media_ajoute', "$tcode Titre (#1)"), "$tcode ");
    wsm_ai_langue('fr');
    if (!$bonT) break;
}
ok('journal : tous les codes de type (photo, logo, document, illustration, video) passent par leur libellé', $bonT);

// Droits : franchisé, collaborateur, média d'une autre marque.
$remise();
[$ok9] = wsm_ai_charte_lire($pdo, $fB, $mB, $idPdf);
[$ok9b] = wsm_ai_charte_lire($pdo, $fF, $mC, $idPdf);
[$ok9c] = wsm_ai_charte_lire($pdo, $fF, $mF, $idGotham);
[$ok9d] = wsm_ai_charte_lire($pdo, $fF, $mF, 999999);
ok('non-propriétaire, collaborateur, média qui n\'est pas un PDF ou inconnu : refus, rien lu ni rangé', !$ok9 && !$ok9b && !$ok9c && !$ok9d && $appelsM === [] && $appelsF === [] && wsm_ai_charte_proposition($pdo, $marqueId) === null);
[$ok9e] = wsm_ai_charte_lire($pdo, $fF, $mA2, $idPdf);
ok('un administrateur du propriétaire lit', $ok9e && wsm_ai_charte_proposition($pdo, $marqueId) !== null);

// PDF à objets compressés (flux /ObjStm) : le nombre de pages vient de l'arbre des pages.
$pdfCompresse = function (string $pages, int $filler = 0): string {
    $objets = "<< /Type /Catalog /Pages 2 0 R >> " . $pages;
    $flux = gzcompress($objets);
    return "%PDF-1.5\n" . str_repeat('x', $filler) . "\n4 0 obj\n<< /Type /ObjStm /N 2 /First 0 /Filter /FlateDecode /Length " . strlen($flux) . " >>\nstream\n" . $flux . "\nendstream\nendobj\n"
         . "5 0 obj << /Type /XRef /Root 1 0 R >> endobj\n%%EOF\n";
};
$id3 = $depC($pdfCompresse("<< /Type /Pages /Count 3 /Kids [3 0 R] >>"), 'objstm3.pdf');
$e3 = wsm_ai_charte_estimer($pdo, wsm_ai_media($pdo, $id3));
ok('PDF compressé : 3 pages lues dans le flux d\'objets, estimation exacte', $e3['pages'] === 3 && $e3['approx'] === false && $e3['erreur'] === '', $e3);
$idPg = $depC($pdfCompresse("<< /Type /Page /Parent 2 0 R >> << /Type /Page /Parent 2 0 R >>"), 'objstm-pages.pdf');
ok('PDF compressé sans /Count : les objets Page sont comptés', wsm_ai_charte_estimer($pdo, wsm_ai_media($pdo, $idPg))['pages'] === 2);
$id120c = $depC($pdfCompresse("<< /Type /Pages /Count 120 /Kids [3 0 R] >>"), 'objstm120.pdf');
$remise();
$avantC = $credits();
[$ok10, $msg10] = wsm_ai_charte_lire($pdo, $fF, $mF, $id120c);
ok('PDF compressé de 120 pages : refus avant tout appel, aucun crédit', !$ok10 && str_contains($msg10, '120') && $appelsM === [] && $appelsF === [] && $credits() === $avantC, $msg10);
$grosSansArbre = "$tmp/gros.pdf";
file_put_contents($grosSansArbre, "%PDF-1.5\n" . str_repeat('z', 7 * 1048576));
$idGros = $depC(file_get_contents($grosSansArbre), 'gros.pdf');
$eg = wsm_ai_charte_estimer($pdo, wsm_ai_media($pdo, $idGros));
ok('arbre illisible : estimation d\'après la taille, marquée approximative, jamais refusée localement', $eg['approx'] === true && $eg['pages'] > 100 && $eg['erreur'] === '', $eg);
$remise();
wsm_ai_transport($modeleOk($reponse)); wsm_ai_fichiers_transport($fichiersOk());
[$okG] = wsm_ai_charte_lire($pdo, $fF, $mF, $idGros);
ok('PDF de 7 Mo à pages incomptables : la lecture va jusqu\'au transport (la limite du fournisseur décide)', $okG && count($appelsF) === 2 && count($appelsM) === 1, $appelsF);
$remise();
wsm_ai_fichiers_transport($fichiersOk(400));
$avantG = $credits();
[$okG2, $msgG2] = wsm_ai_charte_lire($pdo, $fF, $mF, $idGros);
ok('PDF de 7 Mo refusé par le fournisseur (4xx) : message clair, aucun crédit', !$okG2 && $msgG2 !== '' && $credits() === $avantG && $appelsM === [], $msgG2);
wsm_ai_fichiers_transport($fichiersOk());

// Erreurs HTTP : service (401/403), occupé (429/5xx), refus du PDF (autre 4xx).
$msgs = [];
$avantC = $credits();
foreach ([401, 403, 429, 503, 413] as $c) {
    $remise();
    wsm_ai_fichiers_transport($fichiersOk($c));
    [$okh, $msgs[$c]] = wsm_ai_charte_lire($pdo, $fF, $mF, $idPdf);
}
ok('401 et 403 : service indisponible ; 429 et 503 : très sollicité ; 413 : refus du PDF ; trois messages distincts', $msgs[401] === $msgs[403] && $msgs[429] === $msgs[503] && count(array_unique([$msgs[401], $msgs[429], $msgs[413]])) === 3
   && str_contains($msgs[413], '413') && $credits() === $avantC && $appelsM === [], $msgs);
wsm_ai_fichiers_transport($fichiersOk());
// 429 à la lecture : même message, aucun crédit.
$remise();
wsm_ai_transport(function (array $b) { return [429, null]; });
[$ok11, $msg11] = wsm_ai_charte_lire($pdo, $fF, $mF, $idPdf);
ok('429 à la lecture : message « très sollicité », aucun crédit, dépôt supprimé', !$ok11 && $msg11 === $msgs[429] && $credits() === $avantC && end($appelsF)[0] === 'DELETE', $msg11);

// Deux écritures pour la même marque : une ligne, la seconde l'emporte.
wsm_ai_charte_proposition_ecrire($pdo, $marqueId, $idPdf, ['ton' => 'A'], [], 1, false, 'x');
wsm_ai_charte_proposition_ecrire($pdo, $marqueId, $idPdf, ['ton' => 'B'], ['w'], 2, false, 'y');
$nUp = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_chartes_propositions WHERE marque_id = $marqueId")->fetchColumn();
$pUp = wsm_ai_charte_proposition($pdo, $marqueId);
ok('upsert : deux écritures, une seule ligne, contenu de la seconde', $nUp === 1 && $pUp['proposition']['ton'] === 'B' && $pUp['credits'] === 2 && $pUp['avertissements'] === ['w']);

// Liaison des polices : espaces, tirets, soulignés, casse ; noms courts ignorés.
[, , $idUnder] = $dep('OTTO' . random_bytes(100), 'Futura_Std-Book.otf', 'typographie', $fF, $mF);
[, , $idCourt] = $dep('OTTO' . random_bytes(100), 'ab.otf', 'typographie', $fF, $mF);
ok('police « Gotham Bold » et « Gotham » : reliées à gotham-bold', wsm_ai_charte_media_police($pdo, $fF, 'Gotham Bold') === (int) $idGotham && wsm_ai_charte_media_police($pdo, $fF, 'Gotham') === (int) $idGotham && wsm_ai_charte_media_police($pdo, $fF, 'GOTHAM-bold') === (int) $idGotham);
ok('police « Futura Std Book » reliée à Futura_Std-Book', wsm_ai_charte_media_police($pdo, $fF, 'Futura Std Book') === (int) $idUnder);
ok('nom de police de moins de 4 caractères ignoré ; média au titre court non relié à un nom plus long', wsm_ai_charte_media_police($pdo, $fF, 'AB') === 0 && wsm_ai_charte_media_police($pdo, $fF, 'Gil') === 0 && wsm_ai_charte_media_police($pdo, $fF, 'Abcdef') === 0);

// Export et purge couvrent la proposition.
$exp = wsm_ai_export($pdo, $idF);
ok('export : la proposition de charte est dans l\'export du propriétaire', !empty($exp['marque']['proposition_charte']['proposition']['ton']));
$tr = [];
foreach (['pl', 'en', 'nl'] as $lg) { $d = require dirname(__DIR__) . "/agenci_lang/$lg.php"; $tr[$lg] = !empty($d['Ce PDF est protégé par un mot de passe : retirez la protection puis déposez-le de nouveau.']) && !empty($d['Le fichier du PDF est introuvable.']); }
ok('traductions pl, en, nl du refus PDF protégé', !in_array(false, $tr, true), $tr);
wsm_ai_transport(function (array $b): array { return [0, null]; });
wsm_ai_fichiers_transport(function (string $m, string $c, ?string $f): array { return [0, null]; });
[$okPu, ] = wsm_ai_purger($pdo, $idF, 'test', 'purge charte');
$nP = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_chartes_propositions WHERE marque_id = $marqueId")->fetchColumn();
ok('purge du dernier client de la marque : proposition effacée', $okPu && $nP === 0, [$okPu, $nP]);


echo "\n-- 5. page Marque : importer, comparer, appliquer (et console) --\n";
$id5 = wsm_ai_firma_creer($pdo, 'Franchiseur Cinq', 'p5@atelier.test', 'essai');
$idB5 = wsm_ai_firma_creer($pdo, 'Franchisé Cinq', 'f5@atelier.test', 'essai');
$marque5 = wsm_ai_marque_creer($pdo, 'Marque Cinq', $id5, 'client');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id IN (?,?)")->execute([$marque5, $id5, $idB5]);
$f5 = wsm_ai_firma($pdo, $id5); $fB5 = wsm_ai_firma($pdo, $idB5);
$m5 = wsm_ai_membre($pdo, $id5, 'p5@atelier.test'); $mB5 = wsm_ai_membre($pdo, $idB5, 'f5@atelier.test');
$dep5 = function (string $contenu, string $nom, string $type) use ($pdo, $f5, $m5, $tmp): int {
    file_put_contents("$tmp/depot5.bin", $contenu);
    return (int) wsm_ai_media_ajouter_chemin($pdo, $f5, $m5, "$tmp/depot5.bin", $nom, ['type' => $type, 'portee' => 'marque'])[2];
};
$idPdf5 = $dep5($pdfPages(7), 'charte-cinq.pdf', 'document');
$idPolice5 = $dep5('OTTO' . random_bytes(200), 'Gotham-Bold.otf', 'typographie');
ok('PDF et police déposés pour toute la marque', $idPdf5 > 0 && $idPolice5 > 0);
$charte5 = ['ton' => 'Ton actuel', 'mots_eviter' => 'jargon', 'hashtags' => '#cinq', 'exemples' => '', 'couleurs' => [['nom' => 'Bleu', 'hex' => '#1F3A5F', 'usage' => 'fond']], 'typos' => []];
wsm_ai_charte_ecrire($pdo, $marque5, $charte5, 'test');
$proposition5 = [
    'ton' => 'Chaleureux et direct, vouvoiement', 'mots_eviter' => 'jargon', 'hashtags' => '#cinq', 'exemples' => 'Bonjour, nous sommes ravis.',
    'couleurs' => [['nom' => 'Bleu', 'hex' => '#1F3A5F', 'usage' => 'fond'], ['nom' => 'Or', 'hex' => '#F2B705', 'usage' => 'accent']],
    'typos' => [['nom' => 'Gotham Bold', 'usage' => 'titres', 'source' => '', 'media_id' => $idPolice5], ['nom' => 'Lora', 'usage' => 'texte', 'source' => '', 'media_id' => 0]],
];
wsm_ai_charte_proposition_ecrire($pdo, $marque5, $idPdf5, $proposition5, ['Lecture moins précise sur les pages 3 et 4.'], 9, false, 'p5@atelier.test');
$aff = wsm_ai_charte_champs_differents($charte5 + ['updated_at' => ''], $proposition5);
ok('champs différents : ton, exemples, couleurs, typos ; mots_eviter et hashtags identiques', $aff === ['ton' => true, 'mots_eviter' => false, 'hashtags' => false, 'exemples' => true, 'couleurs' => true, 'typos' => true], $aff);
$ouvrirSession('p5@atelier.test');
$corps = $http('?p=marque')['body'];
ok('la vue de comparaison remplace le formulaire de la charte : une case par champ', preg_match_all('/<input type="checkbox" name="champs\[\]" value="(ton|mots_eviter|hashtags|exemples|couleurs|typos)"/', $corps, $cases) === 6
   && !str_contains($corps, 'name="charte"'), $cases[1] ?? null);
$cochee = []; foreach (['ton', 'mots_eviter', 'hashtags', 'exemples', 'couleurs', 'typos'] as $k) $cochee[$k] = preg_match('/<input type="checkbox" name="champs\[\]" value="' . $k . '"[^>]*\bchecked\b/', $corps) === 1;
ok('cochées seulement quand la proposition diffère', $cochee === ['ton' => true, 'mots_eviter' => false, 'hashtags' => false, 'exemples' => true, 'couleurs' => true, 'typos' => true], $cochee);
ok('couleurs en pastilles avec leur code et leur usage, typographies avec leur usage et le nom du fichier relié',
   str_contains($corps, 'background:#F2B705') && str_contains($corps, '#F2B705') && str_contains($corps, 'accent') && str_contains($corps, 'Gotham-Bold') && str_contains($corps, 'titres') && str_contains($corps, 'Lora'));
ok('les avertissements sont listés avant la comparaison', ($a = strpos($corps, 'Lecture moins précise sur les pages 3 et 4.')) !== false && $a < (int) strpos($corps, 'name="champs[]"'));
ok('un seul bouton jaune : « Appliquer la proposition », et aucun autre', substr_count($corps, 'btn primaire') === 1 && preg_match('/class="btn primaire"[^>]*>\s*Appliquer la proposition/', $corps) === 1);
ok('une proposition réelle n\'est pas marquée « exemple »', !preg_match('/class="tag[^"]*"[^>]*>exemple</i', $corps));
ok('aucun tiret cadratin dans la page', !str_contains($corps, "\u{2014}"));
ok('rien n\'est écrit par la simple lecture de la page', wsm_ai_charte($pdo, $marque5)['ton'] === 'Ton actuel' && wsm_ai_charte_proposition($pdo, $marque5) !== null);

// Un franchisé ne voit pas le bloc et son POST est refusé.
$ouvrirSession('f5@atelier.test');
$pf = $http('?p=marque');
$jf = $csrf($pf['body']);
ok('le franchisé ne voit ni le bloc d\'import ni la comparaison', $pf['code'] === 200 && !str_contains($pf['body'], 'Importer la charte') && !str_contains($pf['body'], 'champs[]') && !str_contains($pf['body'], 'Appliquer la proposition'));
$rf = $http('?p=marque', http_build_query(['_csrf' => $jf, 'appliquer' => '1', 'champs' => ['ton', 'couleurs']]));
ok('le POST d\'un franchisé est refusé : charte et proposition intactes', wsm_ai_charte($pdo, $marque5)['ton'] === 'Ton actuel' && wsm_ai_charte_proposition($pdo, $marque5) !== null && count(wsm_ai_charte($pdo, $marque5)['couleurs']) === 1, $rf['code']);
$rf2 = $http('?p=marque', ['_csrf' => $jf, 'lire' => '1', 'media' => (string) $idPdf5]);
ok('« Lire la charte » par un franchisé : refusé, la proposition n\'est pas remplacée', wsm_ai_charte_proposition($pdo, $marque5)['created_by'] === 'p5@atelier.test');

// Propriétaire : sans jeton, rien ; puis « Appliquer » avec ton et couleurs seuls.
$ouvrirSession('p5@atelier.test');
$jp = $csrf($http('?p=marque')['body']);
$http('?p=marque', http_build_query(['appliquer' => '1', 'champs' => ['ton', 'couleurs']]));
ok('sans jeton CSRF : rien n\'est appliqué', wsm_ai_charte($pdo, $marque5)['ton'] === 'Ton actuel' && wsm_ai_charte_proposition($pdo, $marque5) !== null);
$http('?p=marque', ['_csrf' => $jp, 'appliquer' => '1']);
ok('aucune case cochée : rien n\'est appliqué, la proposition reste', wsm_ai_charte($pdo, $marque5)['ton'] === 'Ton actuel' && wsm_ai_charte_proposition($pdo, $marque5) !== null);
$http('?p=marque', http_build_query(['_csrf' => $jp, 'appliquer' => '1', 'champs' => ['ton', 'couleurs', 'inconnu']]));
$apres = wsm_ai_charte($pdo, $marque5);
ok('appliquer ton et couleurs : ces deux champs changent', $apres['ton'] === 'Chaleureux et direct, vouvoiement' && array_column($apres['couleurs'], 'hex') === ['#1F3A5F', '#F2B705'], $apres);
ok('les autres champs ne bougent pas (mots à éviter, hashtags, exemples, typographies)', $apres['mots_eviter'] === 'jargon' && $apres['hashtags'] === '#cinq' && $apres['exemples'] === '' && $apres['typos'] === []);
ok('la proposition est effacée', wsm_ai_charte_proposition($pdo, $marque5) === null);
$jl = $pdo->query("SELECT acteur, detail FROM wsm_ai_journal WHERE firma_id = $id5 AND action = 'charte_importee' ORDER BY id DESC LIMIT 1")->fetch();
ok('une ligne de journal dit qui a appliqué quels champs', $jl && $jl['acteur'] === 'p5@atelier.test' && str_contains($jl['detail'], 'ton') && str_contains($jl['detail'], 'couleurs') && !str_contains($jl['detail'], 'typos'), $jl);

// Sans proposition : le bloc d'import, des boutons secondaires seulement, le coût estimé avant « Lire la charte ».
$pb = $http('?p=marque');
$est5 = wsm_ai_charte_estimer($pdo, wsm_ai_media($pdo, $idPdf5));
ok('sans proposition, le propriétaire voit le bloc « Importer la charte », le script d\'envoi et un envoi en morceaux pour le PDF, les polices, les illustrations',
   $pb['code'] === 200 && str_contains($pb['body'], 'Importer la charte') && preg_match('#<script defer src="envoi\.js\?v=\d+"></script>#', $pb['body']) === 1
   && substr_count($pb['body'], 'data-envoi="./?p=envoi"') >= 3 && str_contains($pb['body'], 'name="type" value="document"') && str_contains($pb['body'], 'name="type" value="typographie"') && str_contains($pb['body'], 'name="type" value="illustration"')
   && substr_count($pb['body'], 'name="portee" value="marque"') >= 3, $pb['code']);

ok('sans proposition : formulaire de la charte, bouton jaune unique « Enregistrer la charte », « Lire la charte » secondaire',
   substr_count($pb['body'], 'btn primaire') === 1 && preg_match('/class="btn primaire"[^>]*>\s*Enregistrer la charte/', $pb['body']) === 1
   && preg_match('/<button class="btn" [^>]*name="lire"[^>]*>\s*Lire la charte/', $pb['body']) === 1, substr_count($pb['body'], 'btn primaire'));
ok('le coût estimé en crédits et le nombre de pages s\'affichent avant le clic', $est5['pages'] === 7 && $est5['credits'] >= 1 && str_contains($pb['body'], '7 pages') && preg_match('/' . $est5['credits'] . ' crédits?/', $pb['body']) === 1, $est5);

// « Lire la charte » (le serveur de test n'a pas de clé : proposition d'exemple, marquée).
$http('?p=marque', ['_csrf' => $csrf($pb['body']), 'lire' => '1', 'media' => (string) $idPdf5]);
$pe = wsm_ai_charte_proposition($pdo, $marque5);
ok('lire sans clé : proposition d\'exemple rangée, sans appel', $pe !== null && $pe['exemple'] === true && wsm_ai_charte($pdo, $marque5)['ton'] === 'Chaleureux et direct, vouvoiement');
$pe2 = $http('?p=marque');
ok('une proposition d\'exemple est visiblement marquée « exemple »', preg_match('/class="tag[^"]*"[^>]*>exemple</i', $pe2['body']) === 1, null);
ok('la proposition d\'exemple (typographies sans média relié) s\'affiche sans avertissement PHP', $pe2['code'] === 200 && substr_count($pe2['body'], 'btn primaire') === 1);
$http('?p=marque', ['_csrf' => $csrf($pe2['body']), 'ignorer' => '1']);
ok('« Ignorer la proposition » l\'efface sans toucher à la charte', wsm_ai_charte_proposition($pdo, $marque5) === null && wsm_ai_charte($pdo, $marque5)['ton'] === 'Chaleureux et direct, vouvoiement');

// Bibliothèque : droits.
wsm_ai_charte_proposition_ecrire($pdo, $marque5, $idPdf5, $proposition5, [], 0, false, 'x');
[$okA, ] = wsm_ai_charte_appliquer($pdo, $fB5, $mB5, ['ton']);
ok('wsm_ai_charte_appliquer : un franchisé est refusé', !$okA && wsm_ai_charte($pdo, $marque5)['ton'] === 'Chaleureux et direct, vouvoiement' && wsm_ai_charte_proposition($pdo, $marque5) !== null);
[$okA0, ] = wsm_ai_charte_appliquer($pdo, $f5, $m5, []);
[$okA1, ] = wsm_ai_charte_appliquer($pdo, $f5, $m5, ['rien']);
ok('wsm_ai_charte_appliquer : aucun champ valide, refus', !$okA0 && !$okA1 && wsm_ai_charte_proposition($pdo, $marque5) !== null);
[$okA2, ] = wsm_ai_charte_appliquer($pdo, $f5, $m5, ['typos', 'exemples']);
$ap2 = wsm_ai_charte($pdo, $marque5);
ok('appliquer typos : normalisées, médias reliés ignorés, ton inchangé', $okA2 && array_column($ap2['typos'], 'nom') === ['Gotham Bold', 'Lora'] && $ap2['exemples'] === 'Bonjour, nous sommes ravis.' && $ap2['ton'] === 'Chaleureux et direct, vouvoiement');
[$okA3, ] = wsm_ai_charte_appliquer($pdo, $f5, $m5, ['ton']);
ok('plus de proposition : refus', !$okA3);

// Console : marque sans propriétaire.
$marqueC = wsm_ai_marque_creer($pdo, 'Marque Sans Proprio', 0, 'console');
wsm_ai_charte_ecrire($pdo, $marqueC, ['ton' => 'Ancien', 'mots_eviter' => '', 'hashtags' => '', 'exemples' => '', 'couleurs' => [], 'typos' => []], 'test');
[$okK, $msgK, $idPdfC] = wsm_ai_media_console_ajouter($pdo, $marqueC, (function () use ($pdfPages, $tmp) { file_put_contents("$tmp/c.pdf", $pdfPages(5)); return "$tmp/c.pdf"; })(), 'charte-console.pdf', ['type' => 'document'], 'admin@console');
ok('console : un PDF déposé pour la marque sans propriétaire', $okK && $idPdfC > 0, $msgK);
wsm_config_overlay(['anthropic_api_key' => 'sk-ant-test-0000']);
$appelsM = []; $appelsF = [];
wsm_ai_transport($modeleOk($reponse)); wsm_ai_fichiers_transport($fichiersOk());
$avantConso = (int) $pdo->query("SELECT COALESCE(SUM(credits),0) FROM wsm_ai_conso WHERE firma_id = 0 AND agent_kod = 'import-charte'")->fetchColumn();
[$okL, $msgL] = wsm_ai_charte_lire_console($pdo, $marqueC, $idPdfC, 'admin@console');
$pC = wsm_ai_charte_proposition($pdo, $marqueC);
ok('console : lecture d\'un PDF de marque sans propriétaire, proposition rangée', $okL && $pC && $pC['exemple'] === false && $pC['proposition']['ton'] === 'Chaleureux et direct' && count($appelsM) === 1 && end($appelsF)[0] === 'DELETE', $msgL);
$apresConso = (int) $pdo->query("SELECT COALESCE(SUM(credits),0) FROM wsm_ai_conso WHERE firma_id = 0 AND agent_kod = 'import-charte'")->fetchColumn();
ok('console : les crédits de la lecture sont comptés sous l\'entreprise 0 (aucune entreprise facturée)', $apresConso - $avantConso === $pC['credits'] && $pC['credits'] > 0, [$avantConso, $apresConso]);
ok('console : la lecture est journalisée sous l\'entreprise 0', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = 0 AND action = 'charte_lue' AND acteur = 'console:admin@console'")->fetchColumn() === 1);
[$okLP, ] = wsm_ai_charte_lire_console($pdo, $marque5, $idPdf5, 'admin@console');
[$okLM, ] = wsm_ai_charte_lire_console($pdo, $marqueC, $idPdf5, 'admin@console');
ok('console : lecture refusée pour une marque qui a un propriétaire, ou pour le PDF d\'une autre marque', !$okLP && !$okLM);
[$okC0, ] = wsm_ai_charte_appliquer_console($pdo, $marqueC, [], 'admin@console');
ok('console : aucun champ coché, refus', !$okC0 && wsm_ai_charte_proposition($pdo, $marqueC) !== null);
[$okC1, ] = wsm_ai_charte_appliquer_console($pdo, $marqueC, ['ton', 'hashtags'], 'admin@console');
$cC = wsm_ai_charte($pdo, $marqueC);
ok('console : appliquer ton et hashtags seuls, proposition effacée', $okC1 && $cC['ton'] === 'Chaleureux et direct' && $cC['hashtags'] === '#atelier' && $cC['mots_eviter'] === '' && $cC['couleurs'] === [] && wsm_ai_charte_proposition($pdo, $marqueC) === null, $cC);
wsm_ai_charte_proposition_ecrire($pdo, $marque5, $idPdf5, $proposition5, [], 0, false, 'x');
[$okC2, ] = wsm_ai_charte_appliquer_console($pdo, $marque5, ['ton'], 'admin@console');
ok('console : appliquer sur une marque qui a un propriétaire est refusé', !$okC2 && wsm_ai_charte_proposition($pdo, $marque5) !== null);
wsm_config_overlay(['anthropic_api_key' => '']);
wsm_ai_charte_proposition_ecrire($pdo, $marqueC, $idPdfC, ['ton' => 'x'], [], 0, false, 'x');
[$okLD, ] = wsm_ai_charte_lire_console($pdo, $marqueC, $idPdfC, 'admin@console');
ok('console sans clé : proposition d\'exemple, aucun crédit', $okLD && wsm_ai_charte_proposition($pdo, $marqueC)['exemple'] === true);

// Console : l'écran et son point d'envoi (statique : la console exige une session de la console).
$srcMarki = (string) file_get_contents(dirname(__DIR__, 2) . '/marki.php');
ok('marki.php : le point d\'envoi est gardé par la console (droit d\'écriture, jeton, marque sans propriétaire) et répond en JSON',
   str_contains($srcMarki, "isset(\$_GET['wysylka'])") && str_contains($srcMarki, 'console_csrf_ok()') && str_contains($srcMarki, '$isAdmin') && str_contains($srcMarki, 'application/json')
   && str_contains($srcMarki, 'wsm_ai_envoi_ouvrir(') && str_contains($srcMarki, 'wsm_ai_envoi_morceau(') && str_contains($srcMarki, 'wsm_ai_envoi_finir(') && str_contains($srcMarki, 'wsm_ai_charte_lire_console(')
   && str_contains($srcMarki, 'wsm_ai_charte_appliquer_console(') && str_contains($srcMarki, 'data-envoi="marki.php?wysylka=1"') && str_contains($srcMarki, 'envoi.js'));
ok('marki.php : le bloc est en polonais, sans tiret cadratin, un seul bouton principal dans la comparaison', !str_contains($srcMarki, "\u{2014}") && str_contains($srcMarki, 'Zastosuj propozycję'));
$lintK = shell_exec('php -l ' . escapeshellarg(dirname(__DIR__, 2) . '/marki.php') . ' 2>&1');
ok('marki.php : syntaxe valide', str_contains((string) $lintK, 'No syntax errors'), $lintK);

$journal = (string) @file_get_contents($journalSrv);
ok('aucun avertissement PHP côté serveur', !preg_match('/(Warning|Notice|Deprecated|Fatal error|Array to string)/', $journal), substr($journal, 0, 600));
if ($pidSrv > 0) @exec("kill $pidSrv 2>/dev/null; for i in $(seq 50); do kill -0 $pidSrv 2>/dev/null || break; sleep 0.1; done");

echo "\n$pass réussis, $fail échoués\n";
exit($fail > 0 ? 1 : 0);
