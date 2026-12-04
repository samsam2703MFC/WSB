<?php
// ============================================================================
//  e2e_pages_fb.php, les pages Facebook liées à la marque et aux magasins (Trooper).
//  Base SQLite temporaire. Usage : php tests/e2e_pages_fb.php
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
// Le jeton du dernier e-mail : « j= » d'un lien de connexion, ou « i= » d'un lien « p=rejoindre ».
$lien = function (string $email, string $page = 'lien') use (&$mails): string {
    $re = $page === 'rejoindre' ? '#[?&]p=rejoindre&i=([a-f0-9]{48})#' : '#[?&]j=([a-f0-9]{48})#';
    for ($i = count($mails) - 1; $i >= 0; $i--) {
        if ($mails[$i]['to'] === $email && preg_match($re, $mails[$i]['body'], $m)) return $m[1];
    }
    return '';
};

wsm_ai_pret($pdo);


echo "webshop, end-to-end pages Facebook (Trooper)\n\n";

$idFr = wsm_ai_firma_creer($pdo, 'Franchiseur Test', 'fr@atelier.test', 'essai');
$idA = wsm_ai_firma_creer($pdo, 'Franchisé A', 'a@atelier.test', 'essai');
$idB = wsm_ai_firma_creer($pdo, 'Franchisé B', 'b@atelier.test', 'essai');
$marqueId = wsm_ai_marque_creer($pdo, 'L\'Atelier test', $idFr, 'client');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id IN (?,?,?)")->execute([$marqueId, $idFr, $idA, $idB]);
$fr = wsm_ai_firma($pdo, $idFr); $fA = wsm_ai_firma($pdo, $idA); $fB = wsm_ai_firma($pdo, $idB);
$mFr = wsm_ai_membre($pdo, $idFr, 'fr@atelier.test');
$mA = wsm_ai_membre($pdo, $idA, 'a@atelier.test');
wsm_ai_membre_enregistrer($pdo, $fA, $mA, 'collab@atelier.test', 'Collab', 'collaborateur', [], false);
$collabA = wsm_ai_membre($pdo, $idA, 'collab@atelier.test');
[, , $lille] = wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Lille', 'firma_id' => $idA]);
[, , $lyon] = wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Lyon', 'firma_id' => $idB]);
[, , $paris] = wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Paris', 'firma_id' => 0]);
[, , $nancy] = wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Nancy', 'firma_id' => $idFr]);

wsm_ai_api_resolveur(fn(string $h) => $h === 'graph.facebook.com' ? ['157.240.0.1'] : []);
$http = [];
$reponse = null;
wsm_ai_api_transport(function (string $m, string $url, array $h, ?string $body, string $ip) use (&$http, &$reponse) {
    $http[] = compact('m', 'url', 'h', 'body');
    if ($reponse !== null) return $reponse;
    if (preg_match('#/v21\.0/(\d+)\?#', $url, $mm)) return [200, json_encode(['id' => $mm[1], 'name' => 'Page ' . $mm[1]]), ''];
    return [404, '', ''];
});
$JETON = 'EAAB-secret-jeton-123';

echo "-- 1. lier --\n";
ok('constantes', WSM_AI_FB_LOT === 25 && WSM_AI_FB_PREMIER === 100 && WSM_AI_FB_IMAGE_MAX === 5242880 && str_ends_with(WSM_AI_FB_GRAPH, '/v21.0'));
[$o, $msg] = wsm_ai_fb_lier($pdo, $fr, $mFr, 0, '1001', $JETON, false);
ok('le propriétaire lie la page de marque', $o, $msg);
$p = wsm_ai_fb_pages($pdo, (int) $marqueId);
ok('le nom vient de Graph', count($p) === 1 && $p[0]['nom'] === 'Page 1001' && $p[0]['statut'] === 'ok', $p);
$brut = $pdo->query("SELECT jeton FROM wsm_ai_pages_fb")->fetchColumn();
ok('le jeton en base est chiffré', $brut !== '' && $brut !== $JETON && !str_contains((string) $brut, $JETON));
$pg = wsm_ai_fb_page($pdo, (int) $marqueId, (int) $p[0]['id']);
ok('jeton_clair', $pg !== null && $pg['jeton_clair'] === $JETON);
ok('la requête Graph : en-tête Bearer, jamais dans l\'URL', count($http) === 1 && in_array('Authorization: Bearer ' . $JETON, $http[0]['h'], true)
    && !str_contains($http[0]['url'], $JETON) && str_starts_with($http[0]['url'], WSM_AI_FB_GRAPH . '/1001?') && str_contains($http[0]['url'], 'fields=id,name'), $http);
ok('wsm_ai_fb_pages n\'expose pas le jeton', !array_key_exists('jeton', $p[0]) && !array_key_exists('jeton_clair', $p[0]) && array_key_exists('magasin_nom', $p[0]));
ok('page inconnue : null', wsm_ai_fb_page($pdo, (int) $marqueId, 99999) === null && wsm_ai_fb_page($pdo, 99999, (int) $p[0]['id']) === null);

echo "\n-- 2. refus --\n";
$reponse = [400, '{"error":{"message":"Invalid OAuth access token"}}', ''];
[$o, $msg] = wsm_ai_fb_lier($pdo, $fr, $mFr, (int) $nancy, '1002', 'mauvais', false);
ok('Graph 400 : refus avec le message Meta, rien écrit', !$o && str_contains($msg, 'Invalid OAuth access token') && count(wsm_ai_fb_pages($pdo, (int) $marqueId)) === 1, $msg);
$reponse = null;
[$o] = wsm_ai_fb_lier($pdo, $fA, $mA, (int) $lille, '2001', $JETON, false);
ok('un franchisé sans accord : refus', !$o);
[$o] = wsm_ai_fb_lier($pdo, $fA, $mA, (int) $lyon, '2002', $JETON, true);
ok('un franchisé lie un magasin qu\'il n\'exploite pas : refus', !$o);
[$o] = wsm_ai_fb_lier($pdo, $fA, $collabA, (int) $lille, '2001', $JETON, true);
ok('un collaborateur : refus', !$o);
[$o] = wsm_ai_fb_lier($pdo, $fA, $mA, 0, '2003', $JETON, true);
ok('un franchisé lie la page de marque : refus', !$o);
[$o] = wsm_ai_fb_lier($pdo, $fr, $mFr, 99999, '2004', $JETON, false);
ok('magasin inconnu : refus', !$o);
[$o] = wsm_ai_fb_lier($pdo, $fr, $mFr, (int) $nancy, '', $JETON, false);
ok('identifiant de page vide : refus', !$o);
[$o] = wsm_ai_fb_lier($pdo, $fr, $mFr, (int) $nancy, '12 ab/../x', $JETON, false);
ok('identifiant de page non numérique : refus', !$o);
[$o] = wsm_ai_fb_lier($pdo, $fr, $mFr, (int) $nancy, '1005', '', false);
ok('jeton vide : refus', !$o);
ok('les droits : franchisé sur son magasin', wsm_ai_fb_peut_lier($pdo, $fA, $mA, (int) $lille)[0] && !wsm_ai_fb_peut_lier($pdo, $fA, $mA, 0)[0]);
ok('les droits : le propriétaire sur un magasin sans exploitant ou exploité par lui-même', wsm_ai_fb_peut_lier($pdo, $fr, $mFr, (int) $paris)[0] && wsm_ai_fb_peut_lier($pdo, $fr, $mFr, (int) $nancy)[0]);
ok('les droits : le propriétaire sur un magasin franchisé : refus', !wsm_ai_fb_peut_lier($pdo, $fr, $mFr, (int) $lille)[0]);

echo "\n-- 3. avec accord, remplacement --\n";
[$o, $msg] = wsm_ai_fb_lier($pdo, $fA, $mA, (int) $lille, '2001', $JETON, true);
ok('le franchisé lie avec accord', $o, $msg);
$ligne = $pdo->query("SELECT * FROM wsm_ai_pages_fb WHERE magasin_id = " . (int) $lille)->fetch();
ok('accord_at et accord_par remplis', $ligne && $ligne['accord_at'] !== '' && $ligne['accord_at'] !== null && $ligne['accord_par'] === 'a@atelier.test', $ligne);
ok('firma_id = le client qui a lié', (int) $ligne['firma_id'] === $idA);
wsm_ai_fb_lier($pdo, $fA, $mA, (int) $lille, '2009', $JETON . '2', true);
$n = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_pages_fb WHERE magasin_id = " . (int) $lille)->fetchColumn();
$ligne = $pdo->query("SELECT * FROM wsm_ai_pages_fb WHERE magasin_id = " . (int) $lille)->fetch();
ok('relier remplace la page du magasin', $n === 1 && $ligne['page_id'] === '2009');
// Des posts suivis sur la page remplacée ne survivent pas à son remplacement.
$pdo->prepare("INSERT INTO wsm_ai_posts_fb (page_ref, post_id, lien, extrait, cree_le, verdict, verifie_at) VALUES (?,?,?,?,?,?,?)")
    ->execute([(int) $ligne['id'], '2009_1', 'https://fb.test/1', 'texte', '2026-01-01 10:00:00', 'conforme', '2026-01-02 10:00:00']);
wsm_ai_fb_lier($pdo, $fA, $mA, (int) $lille, '2010', $JETON, true);
ok('page remplacée : ses posts suivis sont effacés', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb")->fetchColumn() === 0);
[$o] = wsm_ai_fb_lier($pdo, $fr, $mFr, (int) $paris, '3001', $JETON, false);
ok('le propriétaire lie un magasin sans exploitant, sans accord', $o);

echo "\n-- 4. délier --\n";
[$o] = wsm_ai_fb_delier($pdo, $fB, wsm_ai_membre($pdo, $idB, 'b@atelier.test'), (int) $lille);
ok('un autre franchisé ne délie pas', !$o);
[$o] = wsm_ai_fb_delier($pdo, $fA, $collabA, (int) $lille);
ok('un collaborateur ne délie pas', !$o);
[$o, $msg] = wsm_ai_fb_delier($pdo, $fr, $mFr, (int) $lille);
ok('le propriétaire délie la page d\'un magasin franchisé', $o && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_pages_fb WHERE magasin_id = " . (int) $lille)->fetchColumn() === 0, $msg);
[$o] = wsm_ai_fb_delier($pdo, $fr, $mFr, (int) $lille);
ok('délier une page absente : message, pas de plantage', !$o);

echo "\n-- 5. nettoyage, export, journal --\n";
wsm_ai_fb_lier($pdo, $fA, $mA, (int) $lille, '2020', $JETON, true);
$refA = (int) $pdo->query("SELECT id FROM wsm_ai_pages_fb WHERE firma_id = $idA")->fetchColumn();
$ins = $pdo->prepare("INSERT INTO wsm_ai_posts_fb (page_ref, post_id, lien, extrait, cree_le, verdict, verifie_at) VALUES (?,?,?,?,?,?,?)");
$ins->execute([$refA, '2020_1', 'https://fb.test/2', 'x', '2026-01-01 10:00:00', 'conforme', '2026-01-02 10:00:00']);
$exp = wsm_ai_marques_export($pdo, $fA);
ok('export franchisé : ses pages, sans jeton', count($exp['pages_fb'] ?? []) === 1 && $exp['pages_fb'][0]['page_id'] === '2020' && $exp['pages_fb'][0]['nom'] === 'Page 2020'
    && ($exp['pages_fb'][0]['magasin'] ?? '') === 'Lille' && !str_contains(json_encode($exp), $JETON) && !array_key_exists('jeton', $exp['pages_fb'][0]), $exp['pages_fb'] ?? null);
$expP = wsm_ai_marques_export($pdo, $fr);
ok('export propriétaire : ses pages seulement, sans jeton', count($expP['pages_fb']) === 2 && !str_contains(json_encode($expP), $JETON) && !str_contains(json_encode($expP), '"2020"'), $expP['pages_fb'] ?? null);
// Purge d'un autre client : pages de B sur Lyon.
$mB = wsm_ai_membre($pdo, $idB, 'b@atelier.test');
wsm_ai_fb_lier($pdo, $fB, $mB, (int) $lyon, '4001', $JETON, true);
$refB = (int) $pdo->query("SELECT id FROM wsm_ai_pages_fb WHERE firma_id = $idB")->fetchColumn();
$ins->execute([$refB, '4001_1', 'https://fb.test/3', 'x', '2026-01-01 10:00:00', 'conforme', '2026-01-02 10:00:00']);
$pdo->beginTransaction();
wsm_ai_marques_purger_client($pdo, $idB);
$pdo->commit();
ok('la purge efface ses pages et leurs posts', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_pages_fb WHERE firma_id = $idB")->fetchColumn() === 0
    && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE page_ref = $refB")->fetchColumn() === 0);
[$o, $msg] = wsm_ai_detacher($pdo, $idA, 'test');
ok('détacher réussit', $o, $msg);
ok('détacher efface la page liée et ses posts suivis', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_pages_fb WHERE firma_id = $idA")->fetchColumn() === 0
    && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE page_ref = $refA")->fetchColumn() === 0);
ok('wsm_ai_fb_oublier_client renvoie le nombre de pages', wsm_ai_fb_oublier_client($pdo, $idFr) === 2);
$tout = $pdo->query("SELECT acteur, action, detail FROM wsm_ai_journal")->fetchAll();
ok('aucune ligne de journal ne contient le jeton', !str_contains(json_encode($tout), 'EAAB') && count(array_filter($tout, fn($l) => $l['action'] === 'fb_page_liee')) >= 3);

echo "\n-- 6. magasin supprimé, réaffecté, client détaché --\n";
$idC = wsm_ai_firma_creer($pdo, 'Franchisé C', 'c@atelier.test', 'essai');
$idD = wsm_ai_firma_creer($pdo, 'Franchisé D', 'd@atelier.test', 'essai');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id IN (?,?)")->execute([$marqueId, $idC, $idD]);
$fC = wsm_ai_firma($pdo, $idC); $fD = wsm_ai_firma($pdo, $idD);
$mC = wsm_ai_membre($pdo, $idC, 'c@atelier.test'); $mD = wsm_ai_membre($pdo, $idD, 'd@atelier.test');
$fr = wsm_ai_firma($pdo, $idFr);
[, , $metz] = wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Metz', 'firma_id' => $idC]);
[, , $nice] = wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Nice', 'firma_id' => $idC]);
[, , $brest] = wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Brest', 'firma_id' => $idC]);
$nbPages = fn(int $mag) => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_pages_fb WHERE magasin_id = $mag")->fetchColumn();
$ref = fn(int $mag) => (int) $pdo->query("SELECT id FROM wsm_ai_pages_fb WHERE magasin_id = $mag")->fetchColumn();
$nbPosts = fn(int $r) => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE page_ref = $r")->fetchColumn();
$post = fn(int $r) => $pdo->prepare("INSERT INTO wsm_ai_posts_fb (page_ref, post_id, lien, extrait, cree_le, verdict, verifie_at) VALUES (?,?,?,?,?,?,?)")
    ->execute([$r, $r . '_1', 'https://fb.test/p', 'x', '2026-01-01 10:00:00', 'conforme', '2026-01-02 10:00:00']);

wsm_ai_fb_lier($pdo, $fC, $mC, (int) $metz, '5001', $JETON, true);
$r = $ref((int) $metz); $post($r);
[$o, $msg] = wsm_ai_magasin_supprimer($pdo, $fr, $mFr, (int) $metz);
ok('magasin supprimé : sa page et ses posts disparaissent', $o && $nbPages((int) $metz) === 0 && $nbPosts($r) === 0, $msg);

wsm_ai_fb_lier($pdo, $fC, $mC, (int) $nice, '5002', $JETON, true);
$r = $ref((int) $nice); $post($r);
wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Nice centre', 'firma_id' => $idC], (int) $nice);
ok('renommer sans changer d\'exploitant : la page reste', $nbPages((int) $nice) === 1 && $nbPosts($r) === 1);
[$o] = wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Nice centre', 'firma_id' => $idD], (int) $nice);
ok('réaffecter le magasin de C à D : la page de C, son jeton et ses posts disparaissent', $o && $nbPages((int) $nice) === 0 && $nbPosts($r) === 0);

// Page de Brest liée par le propriétaire (magasin sans exploitant), puis confié à C : la page ne le suit pas.
wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Brest', 'firma_id' => 0], (int) $brest);
wsm_ai_fb_lier($pdo, $fr, $mFr, (int) $brest, '5003', $JETON, false);
$r = $ref((int) $brest); $post($r);
wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Brest', 'firma_id' => $idC], (int) $brest);
ok('un magasin sans exploitant confié à C : la page liée par le propriétaire est oubliée', $nbPages((int) $brest) === 0 && $nbPosts($r) === 0);
// Le propriétaire exploite lui-même le magasin et lie sa page ; il le confie ensuite à C, puis C est détaché.
wsm_ai_magasin_enregistrer($pdo, $fr, $mFr, ['nom' => 'Brest', 'firma_id' => $idFr], (int) $brest);
wsm_ai_fb_lier($pdo, $fr, $mFr, (int) $brest, '5004', $JETON, false);
$pdo->prepare("UPDATE wsm_ai_magasins SET firma_id = ? WHERE id = ?")->execute([$idC, (int) $brest]);   // état d'avant : page du propriétaire sur un magasin exploité par C
$r = $ref((int) $brest); $post($r);
[$o, $msg] = wsm_ai_detacher($pdo, $idC, 'test');
ok('détacher C : la page liée par le propriétaire pour un magasin de C n\'est plus sur l\'ancienne marque', $o && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_pages_fb WHERE marque_id = $marqueId AND magasin_id = " . (int) $brest)->fetchColumn() === 0
    && $nbPosts($r) === 0, $msg);
ok('détacher C : aucune page orpheline sur l\'ancienne marque', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_pages_fb WHERE marque_id = $marqueId AND magasin_id <> 0 AND magasin_id NOT IN (SELECT id FROM wsm_ai_magasins WHERE marque_id = $marqueId)")->fetchColumn() === 0);

// ---- pages client : lier et délier (sources) ------------------------------------
echo "\nPages client : lier une page Facebook\n";
$gen = dirname(__DIR__, 3);
$srcMarque = (string) file_get_contents("$gen/trooper/pages/marque.php");
$srcMag = (string) file_get_contents("$gen/trooper/pages/magasins.php");
$srcLib = (string) file_get_contents("$gen/trooper/lib.php");
foreach (['marque' => $srcMarque, 'magasins' => $srcMag] as $nom => $src) {
    ok("$nom.php appelle wsm_ai_fb_lier", str_contains($src, 'wsm_ai_fb_lier('));
    ok("$nom.php appelle wsm_ai_fb_delier", str_contains($src, 'wsm_ai_fb_delier('));
    ok("$nom.php : champ jeton password, autocomplete off", (bool) preg_match('/name="jeton"[^>]*type="password"|type="password"[^>]*name="jeton"/', $src) && str_contains($src, 'autocomplete="off"'));
    ok("$nom.php n'affiche jamais le jeton", !str_contains($src, 'jeton_clair') && !str_contains($src, 'wsm_ai_fb_page('));
    ok("$nom.php : formulaire protégé par le jeton CSRF", str_contains($src, 'tr_csrf_field()'));
    ok("$nom.php : l'aide pour obtenir le jeton", str_contains($src, 'Meta Business Suite ou l\\\'explorateur de l\\\'API Graph'));
    ok("$nom.php : pas de tiret cadratin", !str_contains($src, '—'));
    ok("$nom.php : liste les pages par wsm_ai_fb_pages et teste wsm_ai_fb_peut_lier", str_contains($src, 'wsm_ai_fb_pages(') && str_contains($src, 'wsm_ai_fb_peut_lier('));
}
ok('magasins.php : le texte d\'accord exact', str_contains($srcMag, 'En liant cette page, vous acceptez que la marque %s vérifie ses posts et puisse, après validation, supprimer ceux qui ne respectent pas sa charte.'));
ok('magasins.php : la case d\'accord seulement hors propriétaire', (bool) preg_match('/!\$proprio[^\n]*name="accord"|name="accord"[^\n]*!\$proprio|if \(!\$proprio[^\n]*\):[^\n]*\n[^\n]*name="accord"/', $srcMag) || (bool) preg_match('/!\$proprio.{0,400}name="accord"/s', $srcMag));
ok('marque.php : le bloc est réservé au propriétaire', (bool) preg_match('/if \(\$proprio\)[^\n]*\n?.{0,3000}wsm_ai_fb_lier\(/s', $srcMarque) || str_contains($srcMarque, '!$proprio'));
ok('journal : fb_page_liee et fb_page_deliee ont un libellé', str_contains($srcLib, "'fb_page_liee' =>") && str_contains($srcLib, "'fb_page_deliee' =>"));
$cles = [
    'Aucune page liée',
    'Chaque page de magasin se lie ou se délie dans <a href="%s">Magasins</a>.',
    'Délier la page',
    'Délier la page %s ?',
    'En liant cette page, vous acceptez que la marque %s vérifie ses posts et puisse, après validation, supprimer ceux qui ne respectent pas sa charte.',
    'Identifiant de la page',
    'Jeton d\'accès de la page',
    'Lier cette page',
    'Liez la page Facebook d\'un magasin pour que Trooper en vérifie les posts avec la charte de la marque.',
    'Meta Business Suite ou l\'explorateur de l\'API Graph : un jeton de page longue durée avec les droits de lecture et de gestion des posts.',
    'Page Facebook de la marque',
    'Page Facebook déliée',
    'Page Facebook liée',
    'Page en erreur',
    'Page liée',
    'Pages Facebook',
    'Pages des magasins',
    'Remplacer la page',
];
foreach (['pl', 'en', 'nl'] as $l) {
    $tr = require dirname(__DIR__) . "/agenci_lang/$l.php";
    $manque = array_values(array_filter($cles, fn($k) => !isset($tr[$k]) || trim((string) $tr[$k]) === ''));
    ok("clés Facebook traduites en $l", !$manque, $manque);
}

echo "\n" . ($fail === 0 ? "OK" : "ÉCHEC") . " : $pass réussis, $fail en échec\n";
exit($fail === 0 ? 0 : 1);
