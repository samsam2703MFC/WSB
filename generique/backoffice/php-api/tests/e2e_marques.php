<?php
// ============================================================================
//  e2e_marques.php, le socle marques et magasins de Trooper.
//  Base SQLite temporaire. Usage : php tests/e2e_marques.php
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$tmp = sys_get_temp_dir() . '/wsm-agenci-' . getmypid();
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

$mails = [];
wsm_mail_transport(function (array $m) use (&$mails) { $mails[] = $m; return [true, '']; });
$lien = function (string $email) use (&$mails): string {
    for ($i = count($mails) - 1; $i >= 0; $i--) {
        if ($mails[$i]['to'] === $email && preg_match('#[?&]j=([a-f0-9]{48})#', $mails[$i]['body'], $m)) return $m[1];
    }
    return '';
};

wsm_ai_pret($pdo);
$racine = dirname(__DIR__, 4);
$base = "$racine/webshops/trooper-agents/katalog";
$k = json_decode((string) file_get_contents("$base/katalog.json"), true);
$b = wsm_katalog_import($pdo, $k, $base);
ok('catalogue Trooper importé', !empty($b['ok']), $b);

echo "webshop, end-to-end marques et magasins (Trooper)\n\n";

echo "-- 1. migration --\n";
// Un client « d'avant » : marque_id = 0, ton rempli.
$pdo->exec("UPDATE wsm_ai_firmy SET marque_id = 0");
$id0 = wsm_ai_firma_creer($pdo, 'Boulangerie Ancienne', 'ancienne@exemple.test', 'essai');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = 0, ton = ? WHERE id = ?")->execute(['vouvoiement, chaleureux', $id0]);
$n = wsm_ai_marques_migrer($pdo);
$f0 = wsm_ai_firma($pdo, $id0); $m0 = wsm_ai_marque_de($pdo, $f0);
ok('migration : une marque à son nom, dont il est propriétaire', $n >= 1 && $m0['nom'] === 'Boulangerie Ancienne' && wsm_ai_marque_proprietaire($m0, $f0));
ok('migration : le ton passe dans la charte', wsm_ai_charte($pdo, (int) $m0['id'])['ton'] === 'vouvoiement, chaleureux');
ok('migration idempotente', wsm_ai_marques_migrer($pdo) === 0);
$id1 = wsm_ai_firma_creer($pdo, 'Studio Neuf', 'neuf@exemple.test', 'en_attente');
ok('un nouveau client reçoit sa marque', ($m1 = wsm_ai_marque_de($pdo, wsm_ai_firma($pdo, $id1))) !== null && $m1['origine'] === 'client');
ok('sa marque est provisoire tant qu\'il est seul', wsm_ai_marque_provisoire($pdo, $m1));

echo "\n-- 1b. rattachement, supprimés, marque 0 --\n";
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id = ?")->execute([(int) $m1['id'], $id0]);
ok('deux clients : la marque n\'est plus provisoire', !wsm_ai_marque_provisoire($pdo, $m1));
ok('wsm_ai_marque_clients liste les deux', count(wsm_ai_marque_clients($pdo, (int) $m1['id'])) === 2);
$pdo->prepare("UPDATE wsm_ai_firmy SET donnees = 'supprimees' WHERE id = ?")->execute([$id0]);
ok('un client supprimé n\'est pas listé', count(wsm_ai_marque_clients($pdo, (int) $m1['id'])) === 1);
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = 0 WHERE id = ?")->execute([$id0]);
ok('migration : ignore les clients supprimés', wsm_ai_marques_migrer($pdo) === 0);
ok('marque_de : null sans marque', wsm_ai_marque_de($pdo, wsm_ai_firma($pdo, $id0)) === null);
ok('marque inconnue : null', wsm_ai_marque($pdo, 999999) === null);
ok('charte vide : chaînes vides', wsm_ai_charte($pdo, 999999)['ton'] === '');

echo "\n-- 2. magasins --\n";
$idFr = wsm_ai_firma_creer($pdo, 'Franchiseur Test', 'fr@atelier.test', 'essai');
$idA = wsm_ai_firma_creer($pdo, 'Franchisé A', 'a@atelier.test', 'essai');
$idB = wsm_ai_firma_creer($pdo, 'Franchisé B', 'b@atelier.test', 'essai');
$idInd = wsm_ai_firma_creer($pdo, 'Indépendant', 'ind@atelier.test', 'essai');
$marqueId = wsm_ai_marque_creer($pdo, 'L\'Atelier test', $idFr, 'client');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id IN (?,?,?)")->execute([$marqueId, $idFr, $idA, $idB]);
$franchiseur = wsm_ai_firma($pdo, $idFr); $fA = wsm_ai_firma($pdo, $idA); $fB = wsm_ai_firma($pdo, $idB); $ind = wsm_ai_firma($pdo, $idInd);
$mFr = wsm_ai_membre($pdo, $idFr, 'fr@atelier.test');
$mA = wsm_ai_membre($pdo, $idA, 'a@atelier.test');
$mB = wsm_ai_membre($pdo, $idB, 'b@atelier.test');
$mInd = wsm_ai_membre($pdo, $idInd, 'ind@atelier.test');
wsm_ai_membre_enregistrer($pdo, $ind, $mInd, 'collab@atelier.test', 'Collab', 'collaborateur', [], false);
$collabInd = wsm_ai_membre($pdo, $idInd, 'collab@atelier.test');

[$ok, , $lille] = wsm_ai_magasin_enregistrer($pdo, $franchiseur, $mFr, ['nom' => 'Lille', 'firma_id' => $fA['id']]);
ok('le franchiseur crée un magasin et le confie à A', $ok && wsm_ai_magasin($pdo, $fA, $lille) !== null);
ok('B ne voit pas le magasin de A', wsm_ai_magasin($pdo, $fB, $lille) === null && wsm_ai_magasins($pdo, $fB) === []);
ok('le franchiseur voit tous les magasins de sa marque', count(wsm_ai_magasins($pdo, $franchiseur)) === 1);
ok('chaque ligne porte le nom de l\'exploitant', wsm_ai_magasins($pdo, $franchiseur)[0]['exploitant_nom'] === 'Franchisé A');
[$ok2] = wsm_ai_magasin_enregistrer($pdo, $fA, $mA, ['nom' => 'Pirate']);
ok('un franchisé ne crée pas de magasin sur une marque possédée', !$ok2);
[$ok3] = wsm_ai_magasin_enregistrer($pdo, $fA, $mA, ['nom' => 'Lille', 'horaires' => '7h-19h', 'firma_id' => $fB['id']], $lille);
ok('A modifie les horaires de son magasin, pas son exploitant', $ok3 && (int) wsm_ai_magasin($pdo, $fA, $lille)['firma_id'] === (int) $fA['id']
    && wsm_ai_magasin($pdo, $fA, $lille)['horaires'] === '7h-19h');
[$ok4] = wsm_ai_magasin_enregistrer($pdo, $fA, $mA, ['nom' => 'Renommé'], $lille);
ok('A ne renomme pas le magasin', $ok4 && wsm_ai_magasin($pdo, $fA, $lille)['nom'] === 'Lille');
ok('B ne modifie pas le magasin de A', !wsm_ai_magasin_enregistrer($pdo, $fB, $mB, ['nom' => 'Lille', 'horaires' => 'x'], $lille)[0]);
ok('le franchiseur ne confie qu\'à un client de sa marque', !wsm_ai_magasin_enregistrer($pdo, $franchiseur, $mFr, ['nom' => 'Gand', 'firma_id' => $ind['id']])[0]);
[$okn, , $nonConfie] = wsm_ai_magasin_enregistrer($pdo, $franchiseur, $mFr, ['nom' => 'Roubaix', 'firma_id' => 0]);
ok('le franchiseur crée un magasin non confié', $okn && (int) wsm_ai_magasin($pdo, $franchiseur, $nonConfie)['firma_id'] === 0);
ok('nom requis, 2 caractères au moins', !wsm_ai_magasin_enregistrer($pdo, $franchiseur, $mFr, ['nom' => 'X'])[0]);
[$ok5] = wsm_ai_magasin_enregistrer($pdo, $ind, $mInd, ['nom' => 'Atelier Gand']);
ok('un indépendant crée son magasin', $ok5 && count(wsm_ai_magasins($pdo, $ind)) === 1);
ok('un collaborateur ne crée rien', !wsm_ai_magasin_enregistrer($pdo, $ind, $collabInd, ['nom' => 'X'])[0]);
ok('le franchiseur ne voit pas les magasins de l\'indépendant', count(wsm_ai_magasins($pdo, $franchiseur)) === 2);
$gand = (int) wsm_ai_magasins($pdo, $ind)[0]['id'];
ok('A ne supprime pas son magasin', !wsm_ai_magasin_supprimer($pdo, $fA, $mA, $lille)[0]);
ok('l\'indépendant ne supprime pas celui d\'un autre', !wsm_ai_magasin_supprimer($pdo, $ind, $mInd, $lille)[0]);
$pdo->prepare("INSERT INTO wsm_ai_medias (marque_id, firma_id, magasin_id, portee) VALUES (?,?,?, 'magasin')")->execute([$marqueId, $idA, $nonConfie]);
[$okm, $msgm] = wsm_ai_magasin_supprimer($pdo, $franchiseur, $mFr, $nonConfie);
ok('suppression refusée si des médias y sont rattachés', !$okm && stripos($msgm, 'média') !== false, $msgm);
$pdo->exec("DELETE FROM wsm_ai_medias");
ok('le franchiseur supprime un magasin', wsm_ai_magasin_supprimer($pdo, $franchiseur, $mFr, $nonConfie)[0] && wsm_ai_magasin($pdo, $franchiseur, $nonConfie) === null);
ok('l\'indépendant supprime le sien', wsm_ai_magasin_supprimer($pdo, $ind, $mInd, $gand)[0] && wsm_ai_magasins($pdo, $ind) === []);
[$okc, , $viaConsole] = wsm_ai_magasin_console($pdo, $marqueId, ['nom' => 'Tours', 'firma_id' => $idB], 0, 'support@trooper.test');
ok('la console crée un magasin et le journalise', $okc && wsm_ai_magasin($pdo, $fB, $viaConsole) !== null
    && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE action = 'magasin_cree'")->fetchColumn() >= 3);
ok('la console refuse un exploitant hors marque', !wsm_ai_magasin_console($pdo, $marqueId, ['nom' => 'Tours', 'firma_id' => $idInd], 0, 'support@trooper.test')[0]);

echo "\n-- 3. médiathèque --\n";
$photo = "$tmp/photo.jpg"; $im = imagecreatetruecolor(300, 200); imagefill($im, 0, 0, imagecolorallocate($im, 200, 90, 40)); imagejpeg($im, $photo);
$png = "$tmp/logo.png"; $im = imagecreatetruecolor(40, 20); imagesavealpha($im, true);
imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127)); imagepng($im, $png);
[$ok, , $idLogo] = wsm_ai_media_ajouter_chemin($pdo, $franchiseur, $mFr, $png, 'logo.png', ['type' => 'logo', 'portee' => 'marque', 'role' => 'logo_principal', 'titre' => 'Logo']);
$fic = wsm_ai_media_fichier($pdo, $fA, $idLogo);
ok('le franchiseur dépose le logo de la marque, A le voit', $ok && $fic !== null);
$cheminLogo = $fic['chemin'] ?? '';
$re = imagecreatefromstring((string) file_get_contents($cheminLogo));
ok('la transparence du logo survit', (imagecolorat($re, 0, 0) >> 24 & 0x7F) === 127);
ok('le fichier est hors du dossier public', str_starts_with($cheminLogo, wsm_ai_media_dir()) && !str_starts_with($cheminLogo, wsm_media_dir()));
ok('le dossier refuse tout accès web', trim((string) file_get_contents(wsm_ai_media_dir() . '/.htaccess')) === 'Require all denied');
ok('le logo est en ligne, d\'un type image', $fic['inline'] === true && str_starts_with($fic['mime'], 'image/'));
file_put_contents("$tmp/faux.jpg", '<?php echo 1;');
ok('un faux JPEG est refusé', !wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, "$tmp/faux.jpg", 'faux.jpg', ['type' => 'photo', 'portee' => 'client'])[0]);
file_put_contents("$tmp/faux.pdf", 'pas un pdf');
ok('un faux PDF est refusé', !wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, "$tmp/faux.pdf", 'faux.pdf', ['type' => 'document', 'portee' => 'client'])[0]);
file_put_contents("$tmp/vrai.pdf", "%PDF-1.4\n1 0 obj<<>>endobj\n");
[$okPdf, , $idPdf] = wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, "$tmp/vrai.pdf", 'carte.pdf', ['type' => 'document', 'portee' => 'client']);
$fPdf = wsm_ai_media_fichier($pdo, $fA, $idPdf);
ok('un vrai PDF passe, stocké tel quel, à télécharger', $okPdf && $fPdf['inline'] === false && $fPdf['mime'] === 'application/pdf'
    && str_ends_with($fPdf['chemin'], '.pdf') && file_get_contents($fPdf['chemin']) === file_get_contents("$tmp/vrai.pdf") && wsm_ai_media($pdo, $idPdf)['titre'] === 'carte');
file_put_contents("$tmp/faux.mp4", 'pas une video du tout');
ok('un faux MP4 est refusé', !wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, "$tmp/faux.mp4", 'faux.mp4', ['type' => 'video', 'portee' => 'client'])[0]);
file_put_contents("$tmp/vrai.mp4", "\0\0\0\x18ftypmp42\0\0\0\0mp42isom");
[$okV, , $idV] = wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, "$tmp/vrai.mp4", 'clip.mp4', ['type' => 'video', 'portee' => 'client']);
ok('un vrai MP4 passe, lu en ligne', $okV && wsm_ai_media_fichier($pdo, $fA, $idV)['inline'] === true && wsm_ai_media_fichier($pdo, $fA, $idV)['mime'] === 'video/mp4');
ok('une image déposée comme document est refusée', !wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, $photo, 'p.jpg', ['type' => 'document', 'portee' => 'client'])[0]);
ok('un type inconnu est refusé', !wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, $photo, 'p.jpg', ['type' => 'script', 'portee' => 'client'])[0]);
ok('le nom du fichier est tiré au sort', preg_match('#/[a-f0-9]{24}\.pdf$#', $fPdf['chemin']) === 1);
[, , $mediaA] = wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, $photo, 'vitrine.jpg', ['type' => 'photo', 'portee' => 'magasin', 'magasin_id' => $lille, 'titre' => 'Vitrine de Lille', 'mots_cles' => 'vitrine, hiver']);
$cheminA = (string) (wsm_ai_media_fichier($pdo, $fA, $mediaA)['chemin'] ?? '');
ok('B ne voit pas la photo du magasin de A (identifiant deviné)', wsm_ai_media_fichier($pdo, $fB, $mediaA) === null);
ok('le franchiseur la voit, sans pouvoir la modifier', wsm_ai_media_fichier($pdo, $franchiseur, $mediaA) !== null && !wsm_ai_media_modifier($pdo, $franchiseur, $mFr, $mediaA, ['titre' => 'X'])[0]);
ok('A ne dépose rien au niveau de la marque', !wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, $photo, 'x.jpg', ['type' => 'photo', 'portee' => 'marque'])[0]);
ok('A ne dépose pas dans le magasin d\'un autre', !wsm_ai_media_ajouter_chemin($pdo, $fB, $mB, $photo, 'x.jpg', ['type' => 'photo', 'portee' => 'magasin', 'magasin_id' => $lille])[0]);
ok('un collaborateur ne dépose rien', !wsm_ai_media_ajouter_chemin($pdo, $ind, $collabInd, $photo, 'x.jpg', ['type' => 'photo', 'portee' => 'client'])[0]);
ok('A ne modifie pas le logo de la marque', !wsm_ai_media_supprimer($pdo, $fA, $mA, $idLogo)[0] && !wsm_ai_media_modifier($pdo, $fA, $mA, $idLogo, ['titre' => 'X'])[0]);
ok('un rôle de logo n\'a de sens que pour un logo de la marque', wsm_ai_media($pdo, $mediaA)['role'] === '');
[, , $idLogo2] = wsm_ai_media_ajouter_chemin($pdo, $franchiseur, $mFr, $png, 'logo2.png', ['type' => 'logo', 'portee' => 'marque', 'role' => 'logo_principal']);
ok('un seul logo principal par marque', (int) wsm_ai_media_logo($pdo, $marqueId, 'logo_principal')['id'] === $idLogo2 && wsm_ai_media($pdo, $idLogo)['role'] === '');
ok('le média de A reste invisible de l\'indépendant', wsm_ai_media_fichier($pdo, $ind, $idLogo) === null && wsm_ai_media_fichier($pdo, $ind, $mediaA) === null);
ok('un identifiant inconnu donne null', wsm_ai_media_fichier($pdo, $fA, 999999) === null);
$noms = array_column(wsm_ai_medias($pdo, $fA), 'id');
ok('A liste le logo de la marque, ses médias, pas ceux de B', in_array($idLogo2, array_map('intval', $noms), true) && in_array($mediaA, array_map('intval', $noms), true));
$lm = array_column(wsm_ai_medias($pdo, $fA), 'modifiable', 'id');
ok('la liste dit ce qui est modifiable', $lm[$mediaA] === true && $lm[$idLogo2] === false);
ok('la liste ne montre pas à B les médias de A', !in_array($mediaA, array_map('intval', array_column(wsm_ai_medias($pdo, $fB), 'id')), true));
ok('le franchiseur lit les médias de magasin, sans les modifier', ($x = array_column(wsm_ai_medias($pdo, $franchiseur), 'modifiable', 'id')) && $x[$mediaA] === false && $x[$idLogo2] === true);
ok('filtre par recherche', array_map('intval', array_column(wsm_ai_medias($pdo, $fA, ['q' => 'hiver']), 'id')) === [$mediaA]);
ok('filtre par type', count(wsm_ai_medias($pdo, $fA, ['type' => 'video'])) === 1);
ok('filtre par portée et magasin', array_map('intval', array_column(wsm_ai_medias($pdo, $fA, ['portee' => 'magasin', 'magasin_id' => $lille]), 'id')) === [$mediaA]);
[$okM] = wsm_ai_media_modifier($pdo, $fA, $mA, $mediaA, ['titre' => 'Vitrine d\'hiver', 'alt' => 'La vitrine', 'type' => 'logo', 'portee' => 'marque', 'fichier' => 'x']);
$ligne = wsm_ai_media($pdo, $mediaA);
ok('modifier ne change que les métadonnées', $okM && $ligne['titre'] === 'Vitrine d\'hiver' && $ligne['alt'] === 'La vitrine' && $ligne['type'] === 'photo' && $ligne['portee'] === 'magasin' && $ligne['fichier'] !== 'x');
[$okC, , $idCons] = wsm_ai_media_console_ajouter($pdo, $marqueId, $png, 'c.png', ['type' => 'logo'], 'support@trooper.test');
ok('la console ne dépose pas dans une marque qui a un propriétaire', !$okC);
$marqueLibre = wsm_ai_marque_creer($pdo, 'Marque console', 0, 'console');
[$okC2, , $idCons2] = wsm_ai_media_console_ajouter($pdo, $marqueLibre, $png, 'c.png', ['type' => 'logo', 'titre' => 'Logo console'], 'support@trooper.test');
ok('la console dépose dans une marque sans propriétaire', $okC2 && (int) wsm_ai_media($pdo, $idCons2)['marque_id'] === $marqueLibre && wsm_ai_media($pdo, $idCons2)['portee'] === 'marque');
ok('l\'action est journalisée', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE action = 'media_ajoute'")->fetchColumn() >= 4);
[$okS] = wsm_ai_media_supprimer($pdo, $fA, $mA, $mediaA);
ok('supprimer efface aussi le fichier', $okS && !is_file($cheminA) && wsm_ai_media($pdo, $mediaA) === null);
ok('supprimer un fichier déjà absent passe', ($f = wsm_ai_media_fichier($pdo, $fA, $idPdf)) && unlink($f['chemin']) && wsm_ai_media_fichier($pdo, $fA, $idPdf) === null && wsm_ai_media_supprimer($pdo, $fA, $mA, $idPdf)[0]);

echo "\n-- 4. charte --\n";
[$okC] = wsm_ai_charte_enregistrer($pdo, $franchiseur, $mFr, ['ton' => 'tutoiement, joyeux', 'couleurs' => [['nom' => 'Marine', 'hex' => '#1b1f4b', 'usage' => 'texte'], ['nom' => 'Jaune', 'hex' => '#fc3', 'usage' => 'bouton']], 'hashtags' => '#atelier']);
$c = wsm_ai_charte($pdo, $marqueId);
ok('le franchiseur enregistre la charte, couleurs normalisées', $okC && $c['couleurs'][0]['hex'] === '#1B1F4B' && $c['couleurs'][1]['hex'] === '#FFCC33', $c);
ok('une couleur « red » est refusée', !wsm_ai_charte_enregistrer($pdo, $franchiseur, $mFr, ['couleurs' => [['nom' => 'R', 'hex' => 'red']]])[0]);
ok('un franchisé ne modifie pas la charte', !wsm_ai_charte_enregistrer($pdo, $fA, $mA, ['ton' => 'pirate'])[0] && wsm_ai_charte($pdo, $marqueId)['ton'] === 'tutoiement, joyeux');
ok('une typo avec une source http:// est refusée', !wsm_ai_charte_enregistrer($pdo, $franchiseur, $mFr, ['typos' => [['nom' => 'X', 'source' => 'http://x.test']]])[0]);
ok('plus de 12 couleurs : refusé', !wsm_ai_charte_enregistrer($pdo, $franchiseur, $mFr, ['couleurs' => array_fill(0, 13, ['nom' => 'C', 'hex' => '#000'])])[0]);
ok('une charte refusée ne change rien', wsm_ai_charte($pdo, $marqueId)['hashtags'] === '#atelier' && count(wsm_ai_charte($pdo, $marqueId)['couleurs']) === 2);
[$okT] = wsm_ai_charte_enregistrer($pdo, $franchiseur, $mFr, ['typos' => [['nom' => 'Lora', 'usage' => 'titres', 'source' => 'https://fonts.test/lora']]]);
ok('une typo https:// est acceptée, le reste de la charte est remplacé', $okT && wsm_ai_charte($pdo, $marqueId)['typos'][0]['nom'] === 'Lora' && wsm_ai_charte($pdo, $marqueId)['ton'] === '');
wsm_ai_charte_enregistrer($pdo, $franchiseur, $mFr, ['ton' => 'tutoiement, joyeux', 'couleurs' => [['nom' => 'Marine', 'hex' => '#1b1f4b', 'usage' => 'texte']], 'hashtags' => '#atelier']);
$c = wsm_ai_charte($pdo, $marqueId);
$bloc = wsm_ai_charte_prompt(wsm_ai_marque($pdo, $marqueId), $c);
ok('le bloc de l\'agent porte le ton et les couleurs', str_contains($bloc, 'tutoiement, joyeux') && str_contains($bloc, '#1B1F4B') && str_contains($bloc, '## La marque'), $bloc);
ok('une charte vide donne un bloc vide', wsm_ai_charte_prompt(['nom' => ''], wsm_ai_charte($pdo, 999999)) === '');
ok('la charte est journalisée', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE action = 'charte_modifiee'")->fetchColumn() >= 2);
ok('la console ne touche pas à une marque qui a un propriétaire', !wsm_ai_charte_console($pdo, $marqueId, ['ton' => 'x'], 'support@trooper.test')[0]);
[$okCc] = wsm_ai_charte_console($pdo, $marqueLibre, ['ton' => 'sobre'], 'support@trooper.test');
ok('la console écrit la charte d\'une marque sans propriétaire', $okCc && wsm_ai_charte($pdo, $marqueLibre)['ton'] === 'sobre');

// L'agent de A reçoit la charte de la marque : tâche de test de A, système lu au transport simulé.
wsm_config_overlay(['anthropic_api_key' => 'sk-ant-test-0000']);
$systemeCapture = '';
wsm_ai_transport(function (array $body) use (&$systemeCapture) {
    $systemeCapture = (string) ($body['system'][0]['text'] ?? '');
    return [200, ['model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode(['resultat' => 'ok', 'references' => [], 'manque' => [], 'action' => null])]],
                  'usage' => ['input_tokens' => 100, 'output_tokens' => 20]]];
});
$pdo->prepare("UPDATE wsm_ai_firmy SET essai_fin = ? WHERE id = ?")->execute([wsm_ai_maintenant(time() + 86400), (int) $fA['id']]);   // essai en cours : le poste est couvert
$fA = wsm_ai_firma($pdo, (int) $fA['id']);
$posteA = wsm_ai_poste($pdo, (int) $fA['id'], wsm_ai_poste_assurer($pdo, (int) $fA['id'], 'commercial', 'essai', 100));
wsm_ai_poste_configurer($pdo, $fA, $mA, $posteA, ['remise_max' => '10', 'signature' => 'A'], 0);
wsm_ai_source_ajouter($pdo, $fA, $mA, 0, 'Tarifs', 'tarifs', 'Tarifs 2026 : pack A 100 euros, pack B 200 euros.', 'masquer');
$posteA = wsm_ai_poste($pdo, (int) $fA['id'], (int) $posteA['id']);
[$okTa, $msgTa, $tidA] = wsm_ai_tache_creer($pdo, $fA, $posteA, $mA, 'repondre', 'Un client demande le prix du pack A.', ['test' => true]);
ok('la tâche de test de A est créée', $okTa, $msgTa);
wsm_ai_tache_executer($pdo, $tidA);
ok('l\'agent du franchisé reçoit la charte de sa marque', str_contains($systemeCapture, 'tutoiement, joyeux') && str_contains($systemeCapture, '#1B1F4B'), $systemeCapture);
$pdo->prepare("UPDATE wsm_ai_firmy SET ton = ? WHERE id = ?")->execute(['ton du client', (int) $fA['id']]);
[, , $tidA2] = wsm_ai_tache_creer($pdo, $fA, $posteA, $mA, 'repondre', 'Un autre client demande le prix.', ['test' => true]);
wsm_ai_tache_executer($pdo, $tidA2);
ok('avec un ton de charte, la ligne « Ton et marque » du client n\'est pas écrite', !str_contains($systemeCapture, 'ton du client'));
$pdo->prepare("UPDATE wsm_ai_chartes SET ton = '' WHERE marque_id = ?")->execute([$marqueId]);
[, , $tidA3] = wsm_ai_tache_creer($pdo, $fA, $posteA, $mA, 'repondre', 'Encore un client demande le prix.', ['test' => true]);
wsm_ai_tache_executer($pdo, $tidA3);
ok('sans ton de charte, le ton du client reste le repli', str_contains($systemeCapture, 'Ton et marque : ton du client'), $systemeCapture);

echo "\n" . ($fail ? "✗ $fail échec(s), $pass réussite(s)\n" : "✓ $pass vérifications, toutes vertes\n");
exit($fail ? 1 : 0);
