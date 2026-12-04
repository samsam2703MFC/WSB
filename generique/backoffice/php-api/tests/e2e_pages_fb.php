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
ok('marque.php : le bloc « Page Facebook de la marque » est dans un if ($proprio) et le POST refuse un non-propriétaire',
    (bool) preg_match('/<\?php if \(\$proprio\): \?>\s*<section class="carte">\s*<h2><\?= e\(t\(\'Page Facebook de la marque\'\)\) \?><\/h2>/', $srcMarque)
    && (bool) preg_match('/if \(!\$proprio\) tr_aller\(\'marque\', \[\], t\(\'Seul le propriétaire de la marque lie la page de la marque\.\'\), \'err\'\);/', $srcMarque)
    && substr_count($srcMarque, 'Page Facebook de la marque') === 1);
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


// ---- 3. vérification des posts (Task 3) -----------------------------------------
echo "\n-- 3. vérifier les posts --\n";
wsm_ai_api_resolveur(fn(string $h) => in_array($h, ['graph.facebook.com', 'scontent.xx.fbcdn.net', 'evil.example', 'x.fbcdn.net.evil.com'], true) ? ['157.240.0.1'] : []);
$V_TOKEN = 'EAAB-verif-jeton-777';
$vGraph = [];        // pageId => liste de posts ['id','message','full_picture']
$vErr = [];          // pageId => code d'erreur Graph
$vHttp = [];         // journal des appels sortants
$vImg = ['code' => 200, 'ct' => 'image/jpeg', 'len' => 20, 'cl' => null];
$vEvilNext = false;
$vErrAfter = [];
$vDel = [];       // post_id => réponse Graph au DELETE (défaut : 200 success)
wsm_ai_api_transport(function (string $m, string $url, array $h, ?string $body, string $ip) use (&$vGraph, &$vErr, &$vHttp, &$vImg, &$vEvilNext, &$vErrAfter, &$vDel) {
    $vHttp[] = compact('m', 'url', 'h');
    $u = parse_url($url);
    if ($u['host'] === 'graph.facebook.com') {
        parse_str($u['query'] ?? '', $q);
        if ($m === 'GET' && preg_match('#/v21\.0/(\d+_\d+)$#', $u['path'], $mm) && isset($vDel['GET:' . $mm[1]])) return $vDel['GET:' . $mm[1]];
        if ($m === 'DELETE' && preg_match('#/v21\.0/([\w]+)$#', $u['path'], $mm)) return $vDel[$mm[1]] ?? [200, json_encode(['success' => true]), '', []];
        if (preg_match('#/v21\.0/(\d+)/posts$#', $u['path'], $mm)) {
            $pid = $mm[1];
            if (!empty($vErr[$pid])) return [$vErr[$pid] >= 429 ? $vErr[$pid] : 400, json_encode(['error' => ['message' => 'Session expirée, jeton ' . 'EAAB-verif-jeton-777' . ' révoqué ' . str_repeat('x', 800), 'code' => $vErr[$pid]]]), ''];
            $after = (int) ($q['after'] ?? 0);
            if (!empty($vErrAfter[$pid]) && $after > 0) return [$vErrAfter[$pid], json_encode(['error' => ['message' => 'Panne passagère']]), '', []];
            $tous = $vGraph[$pid] ?? [];
            $lot = array_slice($tous, $after, 25);
            $r = ['data' => $lot];
            if ($after + 25 < count($tous)) $r['paging'] = ['next' => ($vEvilNext ? 'https://evil.example/v21.0/' : 'https://graph.facebook.com/v21.0/') . $pid . '/posts?fields=id&limit=25&after=' . ($after + 25) . '&access_token=LEAKED'];
            return [200, json_encode($r), '', []];
        }
        if (preg_match('#/v21\.0/(\d+)$#', $u['path'], $mm)) return [200, json_encode(['id' => $mm[1], 'name' => 'Page ' . $mm[1]]), '', []];
        return [404, '', '', []];
    }
    if ($vImg['code'] === 0) return [0, '', 'x', []];
    $hd = ['content-type' => $vImg['ct']];
    if ($vImg['cl'] !== null) $hd['content-length'] = (string) $vImg['cl'];
    return [$vImg['code'], str_repeat("\xff", $vImg['len']), '', $hd];
});

// images
$im = 'wsm_ai_fb_image';
$vImg = ['code' => 200, 'ct' => 'image/jpeg', 'len' => 20, 'cl' => null];
$r = $im('https://scontent.xx.fbcdn.net/a.jpg');
ok('image : fbcdn en https et jpeg acceptée', is_array($r) && $r['media_type'] === 'image/jpeg' && $r['data'] === base64_encode(str_repeat("\xff", 20)), $r);
$n = count($vHttp);
ok('image : http refusé sans appel', $im('http://scontent.xx.fbcdn.net/x.jpg') === null && count($vHttp) === $n);
ok('image : hôte étranger refusé sans appel', $im('https://evil.example/x.jpg') === null && count($vHttp) === $n);
ok('image : x.fbcdn.net.evil.com refusé sans appel', $im('https://x.fbcdn.net.evil.com/a.jpg') === null && count($vHttp) === $n);
ok('image : identifiants dans l\'adresse refusés', $im('https://a@scontent.xx.fbcdn.net/x.jpg') === null);
$vImg['len'] = 6 * 1048576;
ok('image : corps de 6 Mo refusé', $im('https://scontent.xx.fbcdn.net/a.jpg') === null);
$vImg['len'] = 20; $vImg['cl'] = 6 * 1048576;
ok('image : content-length de 6 Mo refusé', $im('https://scontent.xx.fbcdn.net/a.jpg') === null);
$vImg['cl'] = null; $vImg['ct'] = 'text/html';
ok('image : text/html refusé', $im('https://scontent.xx.fbcdn.net/a.jpg') === null);
$vImg['ct'] = 'image/png; charset=binary';
ok('image : image/png avec paramètre accepté', ($im('https://scontent.xx.fbcdn.net/a.png')['media_type'] ?? '') === 'image/png');
$vImg['ct'] = 'image/svg+xml';
ok('image : svg refusé', $im('https://scontent.xx.fbcdn.net/a.svg') === null);
$vImg['ct'] = 'image/jpeg'; $vImg['code'] = 404;
ok('image : code 404 refusé', $im('https://scontent.xx.fbcdn.net/a.jpg') === null);
$vImg['code'] = 200;
$last = end($vHttp);
ok('image : le jeton de page ne part pas vers le CDN', !str_contains(json_encode($last['h']), 'Bearer'));

// conformité
$vMarque = wsm_ai_marque_creer($pdo, 'Verif Marque', 0, 'client');
$vFirmaId = wsm_ai_firma_creer($pdo, 'Franchiseur Verif', 'verif@atelier.test', 'essai', '', 'fr', $vMarque);
$vFirma = wsm_ai_firma($pdo, $vFirmaId);
$vMembre = wsm_ai_membre($pdo, $vFirmaId, 'verif@atelier.test');
$pdo->prepare("UPDATE wsm_ai_marques SET proprietaire_firma_id = ? WHERE id = ?")->execute([$vFirmaId, $vMarque]);
wsm_ai_charte_ecrire($pdo, $vMarque, ['ton' => 'Chaleureux et direct', 'mots_eviter' => 'gratuit', 'hashtags' => '#verif', 'exemples' => '', 'couleurs' => [['nom' => 'Rouge', 'hex' => '#FF0000', 'usage' => 'logo']], 'typos' => []], 'test');
$vMq = wsm_ai_marque_de($pdo, $vFirma);
$vCharte = wsm_ai_charte($pdo, $vMarque);
$modReq = [];
$modRep = null;
wsm_ai_transport(function (array $b) use (&$modReq, &$modRep) {
    $modReq[] = $b;
    if (is_callable($modRep)) return ($modRep)($b);
    if ($modRep !== null) return $modRep;
    $txt = json_encode($b, JSON_UNESCAPED_UNICODE);
    $bad = str_contains($txt, 'BADPOST');
    $ill = str_contains($txt, 'ILLPOST');
    $out = $ill ? 'pas du json' : json_encode($bad ? ['conforme' => false, 'ecarts' => ['Ecart un']] : ['conforme' => true, 'ecarts' => []]);
    return [200, ['model' => 'claude-opus-5-5', 'content' => [['type' => 'text', 'text' => $out]], 'usage' => ['input_tokens' => 3000, 'output_tokens' => 2000]]];
});
$modRep = [200, ['model' => 'claude-opus-5-5', 'content' => [['type' => 'text', 'text' => '{"conforme":false,"ecarts":["Logo déformé"]}']], 'usage' => ['input_tokens' => 1000, 'output_tokens' => 100]]];
$c = wsm_ai_fb_conformite($pdo, $vFirma, $vMq, $vCharte, 'Texte du post TXT42', null);
ok('conformité : non_conforme avec l\'écart', $c['verdict'] === 'non_conforme' && $c['ecarts'] === ['Logo déformé'], $c);
ok('conformité : usd, tin, tout, modèle', $c['tin'] === 1000 && $c['tout'] === 100 && abs($c['usd'] - (1000 * 4 + 100 * 20) / 1e6) < 1e-9 && $c['modele'] === 'claude-opus-5-5', $c);
$rq = end($modReq); $rqj = json_encode($rq, JSON_UNESCAPED_UNICODE);
ok('conformité : la requête porte la charte et le texte du post', str_contains($rqj, 'Chaleureux et direct') && str_contains($rqj, 'TXT42'));
ok('conformité : sans image, pas de bloc image', !str_contains($rqj, '"type":"image"'));
ok('conformité : sortie JSON schema', ($rq['output_config']['format']['type'] ?? '') === 'json_schema');
wsm_ai_fb_conformite($pdo, $vFirma, $vMq, $vCharte, 'Avec image', ['media_type' => 'image/png', 'data' => 'QUJD']);
$rqj = json_encode(end($modReq), JSON_UNESCAPED_UNICODE);
ok('conformité : bloc image base64', str_contains($rqj, '"type":"image"') && str_contains($rqj, '"media_type":"image\/png"') && str_contains($rqj, '"data":"QUJD"') && str_contains($rqj, '"type":"base64"'));
$modRep = [200, ['content' => [['type' => 'text', 'text' => 'pas du json']], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]]];
$c = wsm_ai_fb_conformite($pdo, $vFirma, $vMq, $vCharte, 'x', null);
ok('conformité : texte non JSON = illisible', $c['verdict'] === 'illisible' && $c['ecarts'] === [], $c);
$modRep = [500, null];
ok('conformité : code 500 = illisible', wsm_ai_fb_conformite($pdo, $vFirma, $vMq, $vCharte, 'x', null)['verdict'] === 'illisible');
$modRep = [200, ['stop_reason' => 'refusal', 'content' => [], 'usage' => ['input_tokens' => 10, 'output_tokens' => 0]]];
ok('conformité : refus = illisible', wsm_ai_fb_conformite($pdo, $vFirma, $vMq, $vCharte, 'x', null)['verdict'] === 'illisible');
$modRep = [200, ['content' => [['type' => 'text', 'text' => '{"conforme":"oui","ecarts":[]}']], 'usage' => []]];
ok('conformité : conforme non booléen = illisible', wsm_ai_fb_conformite($pdo, $vFirma, $vMq, $vCharte, 'x', null)['verdict'] === 'illisible');
$ec = []; for ($i = 0; $i < 15; $i++) $ec[] = str_repeat('é', 400);
$modRep = [200, ['content' => [['type' => 'text', 'text' => json_encode(['conforme' => false, 'ecarts' => $ec])]], 'usage' => []]];
$c = wsm_ai_fb_conformite($pdo, $vFirma, $vMq, $vCharte, 'x', null);
ok('conformité : au plus 10 écarts de 300 caractères', count($c['ecarts']) === 10 && mb_strlen($c['ecarts'][0]) === 300, count($c['ecarts']));
$modRep = null;

// passage
function vposts(int $n, string $prefix, array $spec = []): array {
    $o = [];
    for ($i = 1; $i <= $n; $i++) $o[] = ['id' => $prefix . '_' . $i, 'message' => ($spec[$i] ?? 'Joli post ') . $i, 'permalink_url' => 'https://www.facebook.com/p/' . $i, 'created_time' => '2026-11-01T10:00:00+0000'];
    return $o;
}
[, , $vLille] = wsm_ai_magasin_enregistrer($pdo, $vFirma, $vMembre, ['nom' => 'VLille', 'firma_id' => 0]);
[$o1] = wsm_ai_fb_lier($pdo, $vFirma, $vMembre, 0, '5001', $V_TOKEN, false);
[$o2] = wsm_ai_fb_lier($pdo, $vFirma, $vMembre, (int) $vLille, '5002', $V_TOKEN, false);
ok('passage : deux pages liées', $o1 && $o2);
$pA = (int) $pdo->query("SELECT id FROM wsm_ai_pages_fb WHERE marque_id = $vMarque AND magasin_id = 0")->fetchColumn();
$pB = (int) $pdo->query("SELECT id FROM wsm_ai_pages_fb WHERE marque_id = $vMarque AND magasin_id = $vLille")->fetchColumn();
$estim = (3000 * 4.0 + 2000 * 20.0) / 1e6;
$nbV = fn(int $ref) => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE page_ref = $ref")->fetchColumn();

// 3a. 60 posts, lot de 25, puis les 35 restants
$vGraph = ['5001' => vposts(60, '5001'), '5002' => []];
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 901, 100.0);
ok('passage : 25 verdicts et arrêt lot', $nbV($pA) === 25 && $r['arret'] === 'lot' && count($modReq) === 25, [$nbV($pA), $r['arret']]);
ok('passage : restants = 35 sur la page', $r['pages'][$pA]['restants'] === 35 && $r['pages'][$pA]['verifies'] === 25, $r['pages'][$pA]);
ok('passage : usd, tin, tout cumulés', $r['tin'] === 75000 && $r['tout'] === 50000 && abs($r['usd'] - 25 * $estim) < 1e-6, [$r['usd'], $r['tin']]);
ok('passage : page non terminée, pas de dernier passage', ($pdo->query("SELECT dernier_passage_at FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() ?: null) === null);
ok('passage : la ligne garde lien, extrait, tâche, date', (function () use ($pdo, $pA) {
    $l = $pdo->query("SELECT * FROM wsm_ai_posts_fb WHERE page_ref = $pA ORDER BY id LIMIT 1")->fetch();
    return $l['post_id'] === '5001_1' && $l['lien'] === 'https://www.facebook.com/p/1' && $l['extrait'] === 'Joli post 1' && (int) $l['tache_id'] === 901 && $l['verdict'] === 'conforme' && str_starts_with((string) $l['cree_le'], '2026-11-01 10:00');
})());
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 902, 100.0);
ok('passage suivant : 25 nouveaux, sans revérifier les premiers', $nbV($pA) === 50 && count($modReq) === 25 && $r['arret'] === 'lot' && $r['pages'][$pA]['restants'] === 10, [$nbV($pA), count($modReq)]);
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 903, 100.0);
ok('3e passage : les 10 derniers, plus d\'arrêt', $nbV($pA) === 60 && count($modReq) === 10 && $r['arret'] === '' && $r['pages'][$pA]['restants'] === 0, [$nbV($pA), count($modReq), $r['arret']]);
ok('3e passage : dernier passage posé', ($pdo->query("SELECT dernier_passage_at FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() ?: null) !== null);
$modReq = [];
$vGraph['5001'] = array_merge(vposts(3, '5001n'), $vGraph['5001']);
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 904, 100.0);
ok('passage ultérieur : s\'arrête au premier post déjà vérifié', count($modReq) === 3 && $nbV($pA) === 63 && $r['pages'][$pA]['verifies'] === 3, [count($modReq), $nbV($pA)]);
ok('aucun doublon (page, post)', (int) $pdo->query("SELECT COUNT(*) FROM (SELECT page_ref, post_id FROM wsm_ai_posts_fb GROUP BY page_ref, post_id HAVING COUNT(*) > 1) x")->fetchColumn() === 0);
ok('le jeton passe dans l\'en-tête, jamais dans l\'adresse', (function () use ($vHttp, $V_TOKEN) {
    foreach ($vHttp as $h) {
        if (str_contains($h['url'], $V_TOKEN) || str_contains($h['url'], 'LEAKED')) return false;
    }
    return true;
})());
ok('le jeton part en Bearer vers Graph', (function () use ($vHttp, $V_TOKEN) {
    foreach ($vHttp as $h) if (str_contains($h['url'], '/posts') && in_array('Authorization: Bearer ' . $V_TOKEN, $h['h'], true)) return true;
    return false;
})());

// 3b. plafond pour 3 posts
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL");
$vGraph = ['5001' => vposts(10, '5001'), '5002' => []];
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 910, 3 * $estim + 1e-7);
ok('budget : 3 verdicts puis arrêt budget', $nbV($pA) === 3 && $r['arret'] === 'budget' && count($modReq) === 3 && $r['usd'] <= 3 * $estim + 1e-7, [$nbV($pA), $r['arret'], $r['usd']]);
ok('budget : restants dit 7', $r['pages'][$pA]['restants'] === 7, $r['pages'][$pA]);
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 911, 0.0);
ok('budget nul : aucun appel', count($modReq) === 0 && $r['arret'] === 'budget');

// 3c. illisible revérifié ; non_conforme garde absent de hors_charte
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL");
$vGraph = ['5001' => vposts(4, '5001', [2 => 'ILLPOST ', 3 => 'BADPOST ', 4 => 'BADPOST ']), '5002' => []];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 920, 100.0);
$pg = $r['pages'][$pA];
ok('passage : verdicts conformes, illisibles et hors charte', $pg['verifies'] === 4 && $pg['conformes'] === 1 && $pg['illisibles'] === 1 && count($pg['hors_charte']) === 2, $pg);
ok('passage : hors_charte porte les écarts et le lien', ($pg['hors_charte'][0]['post_id'] ?? '') === '5001_3' && str_contains((string) $pg['hors_charte'][0]['ecarts_json'], 'Ecart un') && $pg['hors_charte'][0]['lien'] === 'https://www.facebook.com/p/3');
$pdo->exec("UPDATE wsm_ai_posts_fb SET retrait = 'garde' WHERE post_id = '5001_3'");
$vGraph['5001'] = vposts(4, '5001', [2 => 'Maintenant correct ', 3 => 'BADPOST ', 4 => 'BADPOST ']);
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 921, 100.0);
$pg = $r['pages'][$pA];
ok('illisible revérifié au passage suivant, et seulement lui', count($modReq) === 1 && $pg['verifies'] === 1 && $pg['conformes'] === 1 && $pg['illisibles'] === 0, [count($modReq), $pg]);
ok('l\'illisible est mis à jour sans doublon', (string) $pdo->query("SELECT verdict FROM wsm_ai_posts_fb WHERE post_id = '5001_2'")->fetchColumn() === 'conforme' && $nbV($pA) === 4);
ok('garde n\'est pas dans hors_charte', count($pg['hors_charte']) === 1 && $pg['hors_charte'][0]['post_id'] === '5001_4', $pg['hors_charte']);

// 3d. erreur Graph 190 sur la page A, la page B est vérifiée quand même
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL, statut = 'ok', erreur = ''");
$vGraph = ['5001' => vposts(3, '5001'), '5002' => vposts(2, '5002')];
$vErr = ['5001' => 190];
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 930, 100.0);
$st = $pdo->query("SELECT statut, erreur FROM wsm_ai_pages_fb WHERE id = $pA")->fetch();
ok('erreur 190 : la page A passe en erreur', $st['statut'] === 'erreur' && $st['erreur'] !== '' && $r['pages'][$pA]['erreur'] === $st['erreur'], $st);
ok('erreur : ni jeton ni message démesuré', !str_contains($st['erreur'], $V_TOKEN) && mb_strlen($st['erreur']) <= 300, $st['erreur']);
ok('erreur 190 : la page B est vérifiée quand même', $nbV($pB) === 2 && $r['pages'][$pB]['verifies'] === 2 && $r['pages'][$pB]['erreur'] === '', $r['pages'][$pB]);
$vErr = [];
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 931, 100.0);
ok('une page en erreur n\'est plus lue', !isset($r['pages'][$pA]) && count($modReq) === 0);
$pdo->exec("UPDATE wsm_ai_pages_fb SET statut = 'ok', erreur = ''");

// 3e. premier passage : 150 posts, les 100 premiers (les plus récents) seulement
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL");
$vGraph = ['5001' => vposts(150, '5001'), '5002' => []];
$modReq = []; $vHttp = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 940, 1000.0);
$lus = 0; foreach ($vHttp as $h) if (str_contains($h['url'], '/5001/posts')) $lus++;
ok('premier passage : 100 posts examinés (4 requêtes), 25 vérifiés', $lus === 4 && $nbV($pA) === 25 && $r['pages'][$pA]['restants'] === 75, [$lus, $nbV($pA), $r['pages'][$pA]['restants']]);
for ($i = 0; $i < 4; $i++) wsm_ai_fb_passage($pdo, $vFirma, $vMq, 941 + $i, 1000.0);
ok('premier passage : jamais au-delà de 100 posts', $nbV($pA) === 100 && (string) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE post_id IN ('5001_101','5001_150')")->fetchColumn() === '0');
ok('premier passage : dernier passage posé en fin de fenêtre', ($pdo->query("SELECT dernier_passage_at FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() ?: null) !== null);

// 3f. images : refusée, absente, acceptée
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL");
$vGraph = ['5001' => [
    ['id' => '5001_a', 'message' => 'Avec bonne image', 'full_picture' => 'https://scontent.xx.fbcdn.net/ok.jpg', 'created_time' => '2026-11-01T10:00:00+0000'],
    ['id' => '5001_b', 'message' => 'Image étrangère', 'full_picture' => 'https://evil.example/x.jpg', 'created_time' => '2026-11-01T10:00:00+0000'],
    ['id' => '5001_c', 'message' => 'Sans image', 'created_time' => '2026-11-01T10:00:00+0000'],
    ['id' => '5001_d', 'created_time' => '2026-11-01T10:00:00+0000'],
], '5002' => []];
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 950, 100.0);
$flag = fn(string $id) => (int) $pdo->query("SELECT image_ignoree FROM wsm_ai_posts_fb WHERE post_id = '$id'")->fetchColumn();
ok('image acceptée : bloc image envoyé, image vérifiée', str_contains(json_encode($modReq[0]), '"type":"image"') && $flag('5001_a') === 0);
ok('image refusée : texte seul, image non vérifiée signalée', !str_contains(json_encode($modReq[1]), '"type":"image"') && $flag('5001_b') === 1);
ok('sans image : texte seul, pas de signalement', $flag('5001_c') === 0 && !str_contains(json_encode($modReq[2]), '"type":"image"'));
ok('ni texte ni image : aucun appel, conforme', count($modReq) === 3 && (string) $pdo->query("SELECT verdict FROM wsm_ai_posts_fb WHERE post_id = '5001_d'")->fetchColumn() === 'conforme');

// 3g. nouveau jeton jamais dans une erreur de transport ; schéma
ok('schéma : colonne image_ignoree des deux côtés', str_contains((string) file_get_contents("$gen/backoffice/php-api/schema/webshop_mrszoko.mysql.sql"), '`image_ignoree`') && str_contains((string) file_get_contents("$gen/backoffice/php-api/schema/webshop_mrszoko.sqlite.sql"), 'image_ignoree'));
// 3h. paging.next hors graph.facebook.com : refusé, aucun appel, page en erreur
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL, statut = 'ok', erreur = ''");
$vGraph = ['5001' => vposts(2, '5001'), '5002' => []];
$suiv = wsm_ai_fb_graph_url('https://evil.example/v21.0/5001/posts?after=1', $V_TOKEN);
ok('graph_url : hôte étranger refusé', $suiv['code'] === 0 && $suiv['erreur'] !== '');
$n = count($vHttp);
ok('graph_url : http refusé', wsm_ai_fb_graph_url('http://graph.facebook.com/v21.0/5001/posts', $V_TOKEN)['code'] === 0 && count($vHttp) === $n);
ok('graph_url : graph.facebook.com.evil.com refusé', wsm_ai_fb_graph_url('https://graph.facebook.com.evil.com/x', $V_TOKEN)['code'] === 0 && count($vHttp) === $n);
$vGraph['5001'] = vposts(30, '5001');
$vEvilNext = true;
$modReq = []; $n = count($vHttp);
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 960, 100.0);
$evilVu = false; foreach (array_slice($vHttp, $n) as $h) if (str_contains($h['url'], 'evil.example')) $evilVu = true;
ok('paging.next étranger : jamais appelé, erreur passagère, page toujours ok', !$evilVu && $r['pages'][$pA]['erreur'] !== '' && (string) $pdo->query("SELECT statut FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() === 'ok', $r['pages'][$pA]['erreur'] ?? null);
$vEvilNext = false;


// ---- 4. correctifs du tour 1 ------------------------------------------------------
echo "\n-- 4. curl, reprise, images, erreurs passagères --\n";
// C1 : le rappel d'écriture réel de curl, sans réseau, avec les avertissements en exceptions
set_error_handler(function ($no, $msg) { throw new ErrorException($msg, 0, $no); });
try {
    $recu = ''; $trop = false;
    $w = wsm_ai_api_ecriture($recu, $trop, null);
    $n1 = $w(null, 'abc'); $n2 = $w(null, 'defg');
    ok('curl : le rappel accumule (cap par défaut 2 Mo), sans avertissement', $n1 === 3 && $n2 === 4 && $recu === 'abcdefg' && !$trop, [$n1, $n2, $recu]);
    $recu = ''; $trop = false;
    $w = wsm_ai_api_ecriture($recu, $trop, 5);
    $a = $w(null, 'abc'); $b = $w(null, 'def');
    ok('curl : le rappel s\'arrête au-delà du cap donné', $a === 3 && $b === 0 && $trop && $recu === 'abc', [$a, $b, $recu]);
    $recu = ''; $trop = false;
    $w = wsm_ai_api_ecriture($recu, $trop, null);
    ok('curl : cap par défaut = 2 Mo exactement', $w(null, str_repeat('a', WSM_AI_API_MAX_OCTETS)) === WSM_AI_API_MAX_OCTETS && $w(null, 'b') === 0 && $trop);
} finally { restore_error_handler(); }
$srcApi = (string) file_get_contents(dirname(__DIR__) . '/agenci_api.php');
ok('curl : la fonction curl utilise la fabrique du rappel', str_contains($srcApi, 'CURLOPT_WRITEFUNCTION => wsm_ai_api_ecriture($recu, $trop, $max)'));

// C2 : reprise d'un lot interrompu sur une page déjà passée
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL, reprise = 0, statut = 'ok', erreur = ''");
$vErr = []; $vGraph = ['5001' => vposts(5, '5001'), '5002' => []];
wsm_ai_fb_passage($pdo, $vFirma, $vMq, 970, 100.0);
ok('reprise : page passée jusqu\'au bout', ($pdo->query("SELECT dernier_passage_at FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() ?: null) !== null);
$vGraph['5001'] = array_merge(vposts(40, '5001n'), $vGraph['5001']);
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 971, 100.0);
ok('reprise : 25 vérifiés, arrêt lot, 15 restants', count($modReq) === 25 && $r['arret'] === 'lot' && $r['pages'][$pA]['restants'] === 15, [count($modReq), $r['pages'][$pA]['restants']]);
ok('reprise : la page est marquée à reprendre', (int) $pdo->query("SELECT reprise FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() === 1);
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 972, 100.0);
ok('reprise : les 15 restants, sans rien revérifier', count($modReq) === 15 && $r['arret'] === '' && $r['pages'][$pA]['restants'] === 0 && $nbV($pA) === 45, [count($modReq), $nbV($pA)]);
ok('reprise : marque effacée à la fin', (int) $pdo->query("SELECT reprise FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() === 0);
$modReq = [];
wsm_ai_fb_passage($pdo, $vFirma, $vMq, 973, 100.0);
ok('après la reprise : on s\'arrête de nouveau au premier post connu', count($modReq) === 0);
ok('schéma : colonne reprise des deux côtés', str_contains((string) file_get_contents("$gen/backoffice/php-api/schema/webshop_mrszoko.mysql.sql"), '`reprise`') && str_contains((string) file_get_contents("$gen/backoffice/php-api/schema/webshop_mrszoko.sqlite.sql"), 'reprise '));

// I1 : post sans texte
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL, reprise = 0");
$vGraph = ['5001' => [
    ['id' => '5001_p', 'full_picture' => 'https://scontent.xx.fbcdn.net/ko.jpg', 'created_time' => '2026-11-01T10:00:00+0000'],
    ['id' => '5001_n', 'created_time' => '2026-11-01T10:00:00+0000'],
], '5002' => []];
$vImg = ['code' => 503, 'ct' => 'image/jpeg', 'len' => 20, 'cl' => null];
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 980, 100.0);
$rowp = $pdo->query("SELECT verdict, image_ignoree FROM wsm_ai_posts_fb WHERE post_id = '5001_p'")->fetch();
$rown = $pdo->query("SELECT verdict, image_ignoree FROM wsm_ai_posts_fb WHERE post_id = '5001_n'")->fetch();
ok('image seule, téléchargement en échec : illisible, image non vérifiée, aucun appel', $rowp['verdict'] === 'illisible' && (int) $rowp['image_ignoree'] === 1 && count($modReq) === 0, $rowp);
ok('ni texte ni image : conforme, aucun appel', $rown['verdict'] === 'conforme' && (int) $rown['image_ignoree'] === 0, $rown);
$vImg = ['code' => 200, 'ct' => 'image/jpeg', 'len' => 20, 'cl' => null];
$pdo->exec("UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL");
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 981, 100.0);
ok('image seule : revérifiée au passage suivant, image cette fois lue', count($modReq) === 1 && str_contains(json_encode($modReq[0]), '"type":"image"') && (string) $pdo->query("SELECT verdict FROM wsm_ai_posts_fb WHERE post_id = '5001_p'")->fetchColumn() === 'conforme');

// I2 : erreurs passagères et re-lien de la même page
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL, reprise = 0, statut = 'ok', erreur = ''");
$vGraph = ['5001' => vposts(3, '5001'), '5002' => []];
$vErr = ['5001' => 503];
$modReq = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 990, 100.0);
ok('503 : la page reste ok, erreur seulement dans le rapport', (string) $pdo->query("SELECT statut FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() === 'ok' && $r['pages'][$pA]['erreur'] !== '' && (string) $pdo->query("SELECT erreur FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() === '');
$vErr = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 991, 100.0);
ok('503 : le passage suivant lit la page', $r['pages'][$pA]['verifies'] === 3 && $r['pages'][$pA]['erreur'] === '', $r['pages'][$pA]);
$vErr = ['5001' => 190];
wsm_ai_fb_passage($pdo, $vFirma, $vMq, 992, 100.0);
ok('190 : statut erreur', (string) $pdo->query("SELECT statut FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() === 'erreur');
$vErr = [];
$avant = $nbV($pA);
[$okr] = wsm_ai_fb_lier($pdo, $vFirma, $vMembre, 0, '5001', 'EAAB-nouveau-jeton', false);
$pg = wsm_ai_fb_page($pdo, $vMarque, $pA);
ok('re-lier la même page : verdicts gardés, même ligne, statut ok, jeton remplacé', $okr && $avant === 3 && $nbV($pA) === 3 && $pg && $pg['statut'] === 'ok' && $pg['erreur'] === '' && $pg['jeton_clair'] === 'EAAB-nouveau-jeton', [$okr, $nbV($pA), $pg['statut'] ?? null]);
[$okr2] = wsm_ai_fb_lier($pdo, $vFirma, $vMembre, 0, '5009', $V_TOKEN, false);
ok('lier une autre page : les anciens posts sont effacés', $okr2 && $nbV($pA) === 0 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE page_ref = $pA")->fetchColumn() === 0);


// ---- 5. correctifs du tour 2 ------------------------------------------------------
echo "\n-- 5. reprise après une erreur en cours de lecture --\n";
wsm_ai_fb_lier($pdo, $vFirma, $vMembre, 0, '5001', $V_TOKEN, false);   // la page de la marque a été remplacée par 5009 plus haut
$pA = (int) $pdo->query("SELECT id FROM wsm_ai_pages_fb WHERE marque_id = $vMarque AND magasin_id = 0")->fetchColumn();
$reset = fn() => $pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL, reprise = 0, statut = 'ok', erreur = ''");
$reprise = fn() => (int) $pdo->query("SELECT reprise FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn();
foreach ([503 => 'un 503', 429 => 'un 429', 404 => 'un 4xx'] as $code => $nom) {
    $reset(); $vErr = []; $vErrAfter = [];
    $vGraph = ['5001' => vposts(5, '5001'), '5002' => []];
    wsm_ai_fb_passage($pdo, $vFirma, $vMq, 1000, 100.0);          // page passée jusqu'au bout
    $vGraph['5001'] = array_merge(vposts(40, '5001n'), $vGraph['5001']);
    $vErrAfter = ['5001' => $code];                              // la 2e page du fil échoue
    $modReq = [];
    $r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 1001, 100.0);
    $statut = (string) $pdo->query("SELECT statut FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn();
    ok("fil coupé par $nom : 25 vérifiés, erreur au rapport, reprise posée", count($modReq) === 25 && $r['pages'][$pA]['erreur'] !== '' && $reprise() === 1, [count($modReq), $reprise()]);
    ok("fil coupé par $nom : statut " . ($code === 404 ? 'erreur' : 'ok'), $statut === ($code === 404 ? 'erreur' : 'ok'), $statut);
    if ($code === 404) continue;
    $vErrAfter = [];
    $modReq = [];
    $r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 1002, 100.0);
    ok("fil coupé par $nom : le passage suivant vérifie les 15 restants, rien de plus", count($modReq) === 15 && $nbV($pA) === 45 && $reprise() === 0, [count($modReq), $nbV($pA)]);
}
// 429 sur la première requête : la page reste ok
$reset(); $vErrAfter = []; $vErr = ['5001' => 429]; $vGraph = ['5001' => vposts(3, '5001'), '5002' => []];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 1010, 100.0);
ok('429 : la page reste ok, erreur au rapport seulement', (string) $pdo->query("SELECT statut FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() === 'ok' && $r['pages'][$pA]['erreur'] !== '' && $reprise() === 0);
$vErr = [];
// plafond de 40 requêtes : la reprise est posée
$reset(); $vGraph = ['5001' => vposts(1100, '5001'), '5002' => []];
$pdo->exec("UPDATE wsm_ai_pages_fb SET dernier_passage_at = '2026-01-01 00:00:00', reprise = 1");
$ins = $pdo->prepare("INSERT INTO wsm_ai_posts_fb (page_ref, post_id, verdict, ecarts_json, retrait) VALUES (?,?, 'conforme', '[]', '')");
for ($i = 1; $i <= 1100; $i++) $ins->execute([$pA, '5001_' . $i]);       // tous connus : le balayage ne vérifie rien et atteint le plafond de 40 requêtes
$modReq = []; $vHttp = [];
$r = wsm_ai_fb_passage($pdo, $vFirma, $vMq, 1021, 100.0);
$lus = 0; foreach ($vHttp as $h) if (str_contains($h['url'], '/5001/posts')) $lus++;
ok('plafond de requêtes : 40 lectures, reprise gardée, dernier passage inchangé', $lus === 40 && count($modReq) === 0 && $reprise() === 1 && (string) $pdo->query("SELECT dernier_passage_at FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() === '2026-01-01 00:00:00', [$lus, $reprise()]);

// ---- 7. la fonction « verifier-pages » dans le moteur de tâches (Task 4) -------------
echo "\n-- 7. moteur de tâches --\n";
$racine6 = dirname(__DIR__, 4);
$catJson = "$racine6/webshops/trooper-agents/agenci/agenci.json";
$def6 = json_decode((string) file_get_contents($catJson), true);
ok('agenci.json est un JSON valide', is_array($def6) && json_last_error() === JSON_ERROR_NONE);
$bil6 = wsm_ai_definitions_import($pdo, $def6, 'test');
ok('wsm_ai_definitions_import passe sans erreur', ($bil6['erreurs'] ?? ['x']) === [], $bil6['erreurs'] ?? null);
$kat6 = json_decode((string) file_get_contents("$racine6/webshops/trooper-agents/katalog/katalog.json"), true);
wsm_katalog_import($pdo, $kat6, "$racine6/webshops/trooper-agents/katalog");
$cm6 = null; foreach ($def6['agents'] as $a) if ($a['kod'] === 'community-manager') $cm6 = $a;
$fv6 = array_values(array_filter($cm6['fonctions'], fn($f) => $f['id'] === 'verifier-pages'))[0] ?? null;
ok('la fonction est déclarée : agir, classification, sans connexion', $fv6 && $fv6['niveau'] === 'agir' && $fv6['type_tache'] === 'classification' && $fv6['connexion'] === null && $fv6['nom'] === 'Vérifier les posts des pages liées');
ok('noms et exemples dans les quatre langues', count($cm6['exemples']) === 3 && count($cm6['i18n']['pl']['exemples']) === 3 && count($cm6['i18n']['en']['exemples']) === 3 && count($cm6['i18n']['nl']['exemples']) === 3
    && array_filter($cm6['i18n']['pl']['fonctions'], fn($f) => $f['id'] === 'verifier-pages') && array_filter($cm6['i18n']['en']['fonctions'], fn($f) => $f['id'] === 'verifier-pages') && array_filter($cm6['i18n']['nl']['fonctions'], fn($f) => $f['id'] === 'verifier-pages'));

wsm_config_overlay(['anthropic_api_key' => 'sk-ant-test-0000']);
wsm_ai_api_resolveur(fn(string $h) => in_array($h, ['graph.facebook.com', 'scontent.xx.fbcdn.net', 'evil.example'], true) ? ['157.240.0.1'] : []);
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL, reprise = 0, statut = 'ok', erreur = ''");
$pdo->prepare("INSERT INTO wsm_ai_postes (firma_id, agent_kod, statut, origine, valide_jusqu, credits_mois, config_json, created_at, updated_at) VALUES (?,?,?,?,?,?, '{}', ?, ?)")
    ->execute([$vFirmaId, 'community-manager', 'actif', 'abonnement', '2099-01-01 00:00:00', 400, wsm_ai_maintenant(), wsm_ai_maintenant()]);
$cmPoste = fn() => wsm_ai_poste($pdo, $vFirmaId, (int) $pdo->query("SELECT id FROM wsm_ai_postes WHERE firma_id = $vFirmaId AND agent_kod = 'community-manager'")->fetchColumn());
$fnVP = function (array $firma, array $poste) use ($pdo) { foreach (wsm_ai_fonctions($pdo, $poste) as $f) if ($f['id'] === 'verifier-pages') return $f; return null; };
$vFirma = wsm_ai_firma($pdo, $vFirmaId);
$f6 = $fnVP($vFirma, $cmPoste());
ok('disponible : propriétaire, charte remplie, pages ok', $f6 && $f6['dispo'] === true && $f6['raison'] === '', $f6);

// disponibilité : sans page ok, charte vide, franchisé
$pdo->exec("UPDATE wsm_ai_pages_fb SET statut = 'erreur'");
$f6 = $fnVP($vFirma, $cmPoste());
ok('sans page ok : indisponible avec la raison', !$f6['dispo'] && $f6['raison'] === 'Liez au moins une page Facebook (Marque ou Magasins).', $f6);
$pdo->exec("UPDATE wsm_ai_pages_fb SET statut = 'ok'");
$ch6 = wsm_ai_charte($pdo, $vMarque);
wsm_ai_charte_ecrire($pdo, $vMarque, ['ton' => '', 'mots_eviter' => '', 'hashtags' => '', 'exemples' => '', 'couleurs' => [], 'typos' => []], 'test');
$f6 = $fnVP($vFirma, $cmPoste());
ok('charte vide : indisponible avec la raison', !$f6['dispo'] && $f6['raison'] === 'Remplissez d\'abord la charte de la marque.', $f6);
wsm_ai_charte_ecrire($pdo, $vMarque, ['ton' => $ch6['ton'], 'mots_eviter' => $ch6['mots_eviter'], 'hashtags' => $ch6['hashtags'], 'exemples' => $ch6['exemples'], 'couleurs' => $ch6['couleurs'], 'typos' => $ch6['typos']], 'test');
$idFx = wsm_ai_firma_creer($pdo, 'Franchisé Verif', 'franch@atelier.test', 'essai', '', 'fr', $vMarque);
$pdo->prepare("INSERT INTO wsm_ai_postes (firma_id, agent_kod, statut, origine, valide_jusqu, credits_mois, config_json, created_at, updated_at) VALUES (?,?,?,?,?,?, '{}', ?, ?)")
    ->execute([$idFx, 'community-manager', 'actif', 'abonnement', '2099-01-01 00:00:00', 400, wsm_ai_maintenant(), wsm_ai_maintenant()]);
$fx = wsm_ai_firma($pdo, $idFx); $mx = wsm_ai_membre($pdo, $idFx, 'franch@atelier.test');
$px = wsm_ai_poste($pdo, $idFx, (int) $pdo->query("SELECT id FROM wsm_ai_postes WHERE firma_id = $idFx")->fetchColumn());
$f6 = $fnVP($fx, $px);
ok('franchisé : indisponible, réservé au propriétaire', !$f6['dispo'] && $f6['raison'] === 'Réservé au propriétaire de la marque.', $f6);
ok('franchisé : la tâche est refusée', !wsm_ai_tache_creer($pdo, $fx, $px, $mx, 'verifier-pages', 'Vérifie les pages')[0]);

// cas nominal : 5 posts dont 2 hors charte
$moi6 = wsm_ai_membre($pdo, $vFirmaId, 'verif@atelier.test');
$vGraph = ['5001' => vposts(5, '5001', [2 => 'BADPOST contact jean.dupont@client.fr ', 4 => 'BADPOST ']), '5002' => []];
$modReq = []; $modRep = null; $vHttp = [];
$poste6 = $cmPoste();
[$o, $m, $tid1] = wsm_ai_tache_creer($pdo, $vFirma, $poste6, $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
$tt = $pdo->query("SELECT * FROM wsm_ai_taches WHERE id = $tid1")->fetch();
$est6 = (int) ceil(((3000 * 4.0 + 2000 * 20.0) / 1e6) * 25 / 0.02);
ok('création : réservation = estimation d\'un post × 25', $o && (int) $tt['credits_reserves'] === $est6 && $tt['statut'] === 'en_cours', [$o, $m, $tt['credits_reserves'], $est6]);
[$o2, $m2] = wsm_ai_tache_creer($pdo, $vFirma, $poste6, $moi6, 'verifier-pages', 'Une seconde vérification');
ok('une seconde vérification est refusée tant que la première est en cours', !$o2 && $m2 === 'Une vérification des pages est déjà en cours : attendez sa fin.', $m2);
[$ok1] = wsm_ai_tache_executer($pdo, $tid1);
$tt = wsm_ai_tache($pdo, $vFirmaId, $tid1);
$aj = json_decode((string) $tt['action_json'], true);
ok('2 hors charte sur 5 : à valider, action à valider, délai posé', $ok1 && $tt['statut'] === 'a_valider' && $tt['action_statut'] === 'a_valider' && !empty($tt['a_valider_at']), $tt['statut']);
$ap = $aj['appels'] ?? [];
ok('2 appels fb_supprimer au bon format', count($ap) === 2 && $ap[0]['api_id'] === 0 && $ap[0]['api'] === 'Facebook · Page 5001' && $ap[0]['op'] === 'fb_supprimer' && $ap[0]['methode'] === 'DELETE' && $ap[0]['chemin'] === '/5001_2', $ap);
ok('args : page_ref, post_id, lien, extrait, ecarts', $ap[0]['args']['page_ref'] === $pA && $ap[0]['args']['post_id'] === '5001_2' && $ap[0]['args']['lien'] === 'https://www.facebook.com/p/2'
    && $ap[0]['args']['ecarts'] === ['Ecart un'] && $ap[1]['args']['post_id'] === '5001_4' && is_string($ap[0]['args']['extrait']), $ap[0]['args'] ?? null);
ok('l\'extrait est masqué et court', !str_contains($ap[0]['args']['extrait'], 'jean.dupont') && mb_strlen($ap[0]['args']['extrait']) <= 280, $ap[0]['args']['extrait']);
ok('le rapport cite la page, les chiffres et les deux liens', str_contains($tt['resultat'], 'Page 5001') && str_contains($tt['resultat'], 'https://www.facebook.com/p/2') && str_contains($tt['resultat'], 'https://www.facebook.com/p/4')
    && str_contains($tt['resultat'], '5 post(s) vérifié(s), 3 conforme(s), 0 illisible(s).'), $tt['resultat']);
ok('les deux posts proposés sont suivis « propose »', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE retrait = 'propose'")->fetchColumn() === 2);
ok('crédits réglés sur le coût réel, réservation rendue', (int) $tt['credits'] > 0 && (int) $tt['credits'] === (int) ceil(5 * $estim / 0.02) && (int) $tt['credits_reserves'] === 0 && (int) $tt['cout_micro'] > 0 && (int) $tt['tokens_in'] === 15000, [$tt['credits'], $tt['cout_micro']]);
ok('la consommation du mois est enregistrée', (int) $pdo->query("SELECT COALESCE(SUM(credits),0) FROM wsm_ai_conso WHERE firma_id = $vFirmaId")->fetchColumn() >= (int) $tt['credits']);
ok('plus aucune tâche en cours : une nouvelle vérification redevient possible', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_taches WHERE firma_id = $vFirmaId AND statut = 'en_cours'")->fetchColumn() === 0);

// image ignorée signalée dans le rapport
$pdo->exec("DELETE FROM wsm_ai_posts_fb");
$vGraph = ['5001' => [['id' => '5001_9', 'message' => 'BADPOST avec image ', 'full_picture' => 'https://evil.example/i.jpg', 'permalink_url' => 'https://www.facebook.com/p/9', 'created_time' => '2026-11-01T10:00:00+0000']], '5002' => []];
[, , $tid] = wsm_ai_tache_creer($pdo, $vFirma, $poste6, $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
wsm_ai_tache_executer($pdo, $tid);
$tt = wsm_ai_tache($pdo, $vFirmaId, $tid);
ok('une image non vérifiée est dite dans le rapport', str_contains($tt['resultat'], 'Image non vérifiée.') && $tt['statut'] === 'a_valider', $tt['resultat']);

// tout est conforme : terminée, aucun appel
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL, reprise = 0");
$vGraph = ['5001' => vposts(3, '5001'), '5002' => vposts(2, '5002')];
[, , $tid] = wsm_ai_tache_creer($pdo, $vFirma, $poste6, $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
wsm_ai_tache_executer($pdo, $tid);
$tt = wsm_ai_tache($pdo, $vFirmaId, $tid);
ok('tout conforme : terminée, sans action ni appel', $tt['statut'] === 'terminee' && (string) $tt['action_json'] === '' && (string) $tt['action_statut'] === '' && str_contains($tt['resultat'], 'Aucune suppression proposée.') && str_contains($tt['resultat'], 'Page 5002'), $tt);

// budget de réservation trop bas : 2 posts payables, arrêt budget, restants dits
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL, reprise = 0");
$vGraph = ['5001' => vposts(6, '5001', [1 => 'BADPOST ']), '5002' => []];
[, , $tid] = wsm_ai_tache_creer($pdo, $vFirma, $poste6, $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
$pdo->prepare("UPDATE wsm_ai_taches SET credits_reserves = 6 WHERE id = ?")->execute([$tid]);   // 6 crédits = 0,12 USD : deux posts à 0,052
$modReq = [];
wsm_ai_tache_executer($pdo, $tid);
$tt = wsm_ai_tache($pdo, $vFirmaId, $tid);
ok('budget bas : 2 appels au modèle seulement', count($modReq) === 2, count($modReq));
ok('budget bas : le rapport dit combien restent', str_contains($tt['resultat'], '4 post(s) restent à vérifier') && str_contains($tt['resultat'], 'Le budget réservé pour cette tâche est atteint'), $tt['resultat']);
ok('budget bas : jamais au-delà de la réservation, rien ne reste en cours', (int) $tt['credits'] <= 6 && $tt['statut'] === 'a_valider' && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_taches WHERE statut = 'en_cours'")->fetchColumn() === 0, $tt['credits']);

// plafond de 25 appels : 10 anciens non_conforme jamais proposés + 20 nouveaux
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = '2026-01-01 00:00:00', reprise = 0");
$ins6 = $pdo->prepare("INSERT INTO wsm_ai_posts_fb (page_ref, post_id, lien, extrait, verdict, ecarts_json, retrait) VALUES (?,?,?,?, 'non_conforme', '[\"Ancien écart\"]', '')");
for ($i = 1; $i <= 10; $i++) $ins6->execute([$pA, '5001_old' . $i, 'https://www.facebook.com/p/old' . $i, 'Ancien post ' . $i]);
$vGraph = ['5001' => vposts(20, '5001n', array_fill(1, 20, 'BADPOST ')), '5002' => []];
[, , $tid] = wsm_ai_tache_creer($pdo, $vFirma, $poste6, $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
wsm_ai_tache_executer($pdo, $tid);
$tt = wsm_ai_tache($pdo, $vFirmaId, $tid);
$ap = json_decode((string) $tt['action_json'], true)['appels'] ?? [];
$nProp = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE retrait = 'propose'")->fetchColumn();
$nResteVide = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE verdict = 'non_conforme' AND retrait = ''")->fetchColumn();
ok('25 appels au plus, les autres restent à proposer plus tard', count($ap) === 25 && $nProp === 25 && $nResteVide === 5, [count($ap), $nProp, $nResteVide]);
ok('le rapport annonce les posts différés', str_contains($tt['resultat'], '5 autre(s) post(s) hors charte seront proposés à la prochaine vérification.'), $tt['resultat']);

// mode démonstration : aucun appel Graph ni modèle
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL, reprise = 0");
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 1 WHERE id = ?")->execute([$vFirmaId]);
$vFirmaD = wsm_ai_firma($pdo, $vFirmaId);
$vGraph = ['5001' => vposts(4, '5001', [1 => 'BADPOST ']), '5002' => []];
$modReq = []; $vHttp = [];
[$od, $md, $tid] = wsm_ai_tache_creer($pdo, $vFirmaD, $poste6, $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
wsm_ai_tache_executer($pdo, $tid);
$tt = wsm_ai_tache($pdo, $vFirmaId, $tid);
ok('démo : aucun appel Graph ni modèle', $od && $modReq === [] && $vHttp === [], [count($modReq), count($vHttp)]);
ok('démo : rapport marqué démonstration, à valider avec un appel d\'exemple', $tt['mode'] === 'demo' && $tt['statut'] === 'a_valider' && (string) $tt['action_json'] !== '' && str_contains($tt['resultat'], 'Démonstration') && str_contains($tt['resultat'], 'aucune suppression n\'est possible'), $tt['resultat']);
ok('démo : aucun post suivi', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb")->fetchColumn() === 0);
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 0 WHERE id = ?")->execute([$vFirmaId]);

// langue du client : le rapport est dans sa langue
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL, reprise = 0");
$pdo->prepare("UPDATE wsm_ai_firmy SET langue = 'en' WHERE id = ?")->execute([$vFirmaId]);
$vFirmaEn = wsm_ai_firma($pdo, $vFirmaId);
$vGraph = ['5001' => vposts(2, '5001', [1 => 'BADPOST ']), '5002' => []];
[, , $tid] = wsm_ai_tache_creer($pdo, $vFirmaEn, $poste6, $moi6, 'verifier-pages', 'Check my pages');
wsm_ai_tache_executer($pdo, $tid);
$tt = wsm_ai_tache($pdo, $vFirmaId, $tid);
ok('le rapport est en anglais pour un client en anglais', str_contains($tt['resultat'], '2 post(s) checked, 1 compliant, 0 unreadable.') && str_contains($tt['resultat'], 'Issues: Ecart un'), $tt['resultat']);
$pdo->prepare("UPDATE wsm_ai_firmy SET langue = 'fr' WHERE id = ?")->execute([$vFirmaId]);

// une exception en cours de route : la tâche n'est pas laissée en cours, rien n'est facturé
$pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL, reprise = 0");
$vGraph = ['5001' => vposts(2, '5001'), '5002' => []];
[, , $tid] = wsm_ai_tache_creer($pdo, $vFirma, $poste6, $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
$avant6 = (int) $pdo->query("SELECT COALESCE(SUM(credits),0) FROM wsm_ai_conso WHERE firma_id = $vFirmaId")->fetchColumn();
$pdo->exec("ALTER TABLE wsm_ai_posts_fb RENAME TO wsm_ai_posts_fb_x");
[$oe] = wsm_ai_tache_executer($pdo, $tid);
$pdo->exec("ALTER TABLE wsm_ai_posts_fb_x RENAME TO wsm_ai_posts_fb");
$tt = wsm_ai_tache($pdo, $vFirmaId, $tid);
ok('exception : tâche échouée avec le message, jamais en cours, réservation rendue', !$oe && $tt['statut'] === 'echouee' && $tt['erreur'] === 'La vérification a échoué : relancez-la.' && (int) $tt['credits_reserves'] === 0, $tt);
ok('exception : rien de facturé', (int) $pdo->query("SELECT COALESCE(SUM(credits),0) FROM wsm_ai_conso WHERE firma_id = $vFirmaId")->fetchColumn() === $avant6);

// la marque vient du client : plus propriétaire au moment d'exécuter, la tâche échoue sans lire Facebook
[, , $tid] = wsm_ai_tache_creer($pdo, $vFirma, $poste6, $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
$pdo->prepare("UPDATE wsm_ai_marques SET proprietaire_firma_id = 0 WHERE id = ?")->execute([$vMarque]);
$vHttp = [];
wsm_ai_tache_executer($pdo, $tid);
$tt = wsm_ai_tache($pdo, $vFirmaId, $tid);
ok('plus propriétaire à l\'exécution : échouée, aucun appel Graph', $tt['statut'] === 'echouee' && $vHttp === [], $tt['statut']);
$pdo->prepare("UPDATE wsm_ai_marques SET proprietaire_firma_id = ? WHERE id = ?")->execute([$vFirmaId, $vMarque]);

// ---- 8. tour de correction 1 : réservation bornée, démo, tâche concurrente, expiration ----
echo "\n-- 8. correctifs du tour 1 --\n";
$reset8 = function () use ($pdo) { $pdo->exec("DELETE FROM wsm_ai_posts_fb; UPDATE wsm_ai_pages_fb SET dernier_passage_at = NULL, reprise = 0, statut = 'ok', erreur = ''"); };
$BADREP = [200, ['model' => 'claude-opus-5-5', 'content' => [['type' => 'text', 'text' => json_encode(['conforme' => false, 'ecarts' => ['Ecart un']])]], 'usage' => ['input_tokens' => 3000, 'output_tokens' => 2000]]];
$vFirma = wsm_ai_firma($pdo, $vFirmaId);
$poste6 = $cmPoste();
$budgetDe = fn(int $reste) => $pdo->prepare("UPDATE wsm_ai_postes SET budget_client = ? WHERE id = ?")->execute([wsm_ai_budget($pdo, $vFirma, $cmPoste())['utilise'] + $reste, (int) $poste6['id']]);

// 1. réservation bornée : crédits pour 3 posts (2,6 crédits le post : 3 posts = 8 crédits, 4 = 11)
$reset8();
$vGraph = ['5001' => vposts(6, '5001', array_fill(1, 6, 'BADPOST ')), '5002' => []];
$budgetDe(8);
[$o, $m, $tid] = wsm_ai_tache_creer($pdo, $vFirma, $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
$tt = $pdo->query("SELECT * FROM wsm_ai_taches WHERE id = " . (int) $tid)->fetch();
ok('réservation bornée : créée avec 8 crédits (3 posts) au lieu du refus', $o && (int) $tt['credits_reserves'] === 8, [$o, $m, $tt['credits_reserves'] ?? null]);
$modReq = []; $modRep = null;
wsm_ai_tache_executer($pdo, $tid);
$tt = wsm_ai_tache($pdo, $vFirmaId, $tid);
ok('réservation bornée : 3 posts vérifiés, arrêt budget, 3 restants', count($modReq) === 3 && str_contains($tt['resultat'], '3 post(s) restent à vérifier') && str_contains($tt['resultat'], 'Le budget réservé') && (int) $tt['credits'] <= 8 && $tt['statut'] === 'a_valider', [count($modReq), $tt['credits']]);
$reset8();
$budgetDe(2);   // moins qu'un post (2,6 crédits)
[$o, $m] = wsm_ai_tache_creer($pdo, $vFirma, $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
ok('même un post n\'est pas couvert : refus habituel', !$o && str_contains($m, 'Crédits insuffisants'), $m);
$budgetDe(100000);
[$o, , $tid] = wsm_ai_tache_creer($pdo, $vFirma, $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
ok('budget large : le lot complet de 25 posts est réservé', $o && (int) $pdo->query("SELECT credits_reserves FROM wsm_ai_taches WHERE id = $tid")->fetchColumn() === $est6);
$pdo->prepare("UPDATE wsm_ai_taches SET statut = 'annulee', credits_reserves = 0 WHERE id = ?")->execute([$tid]);
$pdo->prepare("UPDATE wsm_ai_postes SET budget_client = 0 WHERE id = ?")->execute([(int) $poste6['id']]);

// 2 et 5. démo : une proposition d'exemple (demo), une réservation d'un crédit ; test : aperçu, un crédit
$reset8();
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 1 WHERE id = ?")->execute([$vFirmaId]);
$vFirmaD = wsm_ai_firma($pdo, $vFirmaId);
$modReq = []; $vHttp = [];
[$od, , $tid] = wsm_ai_tache_creer($pdo, $vFirmaD, $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
ok('démo : réservation d\'un crédit, comme les autres tâches démo', $od && (int) $pdo->query("SELECT credits_reserves FROM wsm_ai_taches WHERE id = $tid")->fetchColumn() === 1);
wsm_ai_tache_executer($pdo, $tid);
$tt = wsm_ai_tache($pdo, $vFirmaId, $tid);
$ap = json_decode((string) $tt['action_json'], true)['appels'] ?? [];
ok('démo : à valider avec UN appel d\'exemple marqué demo', $tt['statut'] === 'a_valider' && $tt['action_statut'] === 'a_valider' && !empty($tt['a_valider_at']) && count($ap) === 1
    && $ap[0]['op'] === 'fb_supprimer' && $ap[0]['methode'] === 'DELETE' && $ap[0]['args']['page_ref'] === 0 && $ap[0]['args']['post_id'] === 'demo' && $ap[0]['args']['lien'] === '' && $ap[0]['args']['demo'] === true
    && $ap[0]['args']['extrait'] !== '' && $ap[0]['args']['ecarts'] !== [], $ap);
ok('démo : ni Graph, ni modèle, ni ligne de post', $modReq === [] && $vHttp === [] && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb")->fetchColumn() === 0 && (int) $tt['credits_reserves'] === 0);
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 0 WHERE id = ?")->execute([$vVFx = $vFirmaId]);
$vFirma = wsm_ai_firma($pdo, $vFirmaId);
[$ot, , $tidT] = wsm_ai_tache_creer($pdo, $vFirma, $cmPoste(), $moi6, 'verifier-pages', 'Test des pages', ['test' => true]);
ok('test : réservation d\'un crédit (chemin démo)', $ot && (int) $pdo->query("SELECT credits_reserves FROM wsm_ai_taches WHERE id = $tidT")->fetchColumn() === 1);
wsm_ai_tache_executer($pdo, $tidT);
$tt = wsm_ai_tache($pdo, $vFirmaId, $tidT);
ok('test : démo en aperçu, aucun appel Graph ni modèle', $tt['mode'] === 'demo' && $tt['statut'] === 'terminee' && $tt['action_statut'] === 'apercu' && $modReq === [] && $vHttp === []);

// 3. le nettoyage des tâches interrompues passe en cours de route
$reset8();
$vGraph = ['5001' => vposts(3, '5001', array_fill(1, 3, 'BADPOST ')), '5002' => []];
[, , $tid] = wsm_ai_tache_creer($pdo, $vFirma, $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
$avant8 = (int) $pdo->query("SELECT COALESCE(SUM(credits),0) FROM wsm_ai_conso WHERE firma_id = $vFirmaId")->fetchColumn();
$modRep = function (array $b) use ($pdo, $tid, $BADREP) {
    $pdo->prepare("UPDATE wsm_ai_taches SET statut = 'echouee', credits_reserves = 0, solde_reserve = 0, erreur = 'Tâche interrompue avant la fin : relancez-la.' WHERE id = ? AND statut = 'en_cours'")->execute([$tid]);
    return $BADREP;
};
[$or] = wsm_ai_tache_executer($pdo, $tid);
$tt = wsm_ai_tache($pdo, $vFirmaId, $tid);
$delta = (int) $pdo->query("SELECT COALESCE(SUM(credits),0) FROM wsm_ai_conso WHERE firma_id = $vFirmaId")->fetchColumn() - $avant8;
ok('nettoyage en cours de route : la tâche reste échouée, aucune proposition ni action', !$or && $tt['statut'] === 'echouee' && (string) $tt['action_json'] === '' && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE retrait = 'propose'")->fetchColumn() === 0, $tt['statut']);
ok('nettoyage : coût réglé une seule fois, la ligne le reflète, réservation déjà rendue', $delta > 0 && $delta === (int) $tt['credits'] && (int) $tt['credits_reserves'] === 0, [$delta, $tt['credits']]);
ok('nettoyage : les posts vérifiés restent à proposer plus tard', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE verdict = 'non_conforme' AND retrait = ''")->fetchColumn() >= 1);
// le battement : arrêt dès le prochain battement (5 posts), et updated_at rafraîchi
$reset8();
$vGraph = ['5001' => vposts(12, '5001', array_fill(1, 12, 'BADPOST ')), '5002' => []];
[, , $tid] = wsm_ai_tache_creer($pdo, $vFirma, $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
$modReq = [];
$modRep = function (array $b) use ($pdo, $tid, $BADREP, &$modReq) {
    if (count($modReq) === 1) $pdo->prepare("UPDATE wsm_ai_taches SET statut = 'echouee', credits_reserves = 0, solde_reserve = 0 WHERE id = ? AND statut = 'en_cours'")->execute([$tid]);
    return $BADREP;
};
wsm_ai_tache_executer($pdo, $tid);
ok('battement : une tâche nettoyée arrête le passage au plus tard au 5e post', count($modReq) === 5 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE retrait = 'propose'")->fetchColumn() === 0, count($modReq));
$reset8();
[, , $tid] = wsm_ai_tache_creer($pdo, $vFirma, $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
$vieux = wsm_ai_maintenant(time() - 1200);
$pdo->prepare("UPDATE wsm_ai_taches SET updated_at = ? WHERE id = ?")->execute([$vieux, $tid]);
$vu = null; $modReq = [];
$modRep = function (array $b) use ($pdo, $tid, $BADREP, &$modReq, &$vu) {
    if (count($modReq) === 7) $vu = (string) $pdo->query("SELECT updated_at FROM wsm_ai_taches WHERE id = $tid")->fetchColumn();
    return $BADREP;
};
wsm_ai_tache_executer($pdo, $tid);
ok('battement : updated_at rafraîchi pendant une exécution longue', $vu !== null && $vu > $vieux, [$vu, $vieux]);
$modRep = null;

// 4. une proposition expirée ou annulée rend ses posts
$mk8 = function () use ($pdo, $vFirma, $cmPoste, $moi6, &$vGraph, $reset8) {
    $reset8();
    $vGraph = ['5001' => vposts(4, '5001', [2 => 'BADPOST ', 3 => 'BADPOST ']), '5002' => []];
    [, , $tid] = wsm_ai_tache_creer($pdo, $vFirma, $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
    wsm_ai_tache_executer($pdo, $tid);
    return $tid;
};
$nProp8 = fn() => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE retrait = 'propose'")->fetchColumn();
$tid = $mk8();
ok('avant expiration : 2 posts proposés', $nProp8() === 2);
$pdo->prepare("UPDATE wsm_ai_taches SET updated_at = ? WHERE id = ?")->execute([wsm_ai_maintenant(time() - 10 * 86400), $tid]);
wsm_ai_zegar($pdo, time());
ok('zegar : validation expirée, les posts redeviennent proposables', wsm_ai_tache($pdo, $vFirmaId, $tid)['statut'] === 'annulee' && $nProp8() === 0 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE verdict = 'non_conforme' AND retrait = ''")->fetchColumn() === 2);
[, , $tid2] = wsm_ai_tache_creer($pdo, $vFirma, $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
wsm_ai_tache_executer($pdo, $tid2);
$ap = json_decode((string) wsm_ai_tache($pdo, $vFirmaId, $tid2)['action_json'], true)['appels'] ?? [];
ok('une vérification suivante les repropose', count($ap) === 2 && $nProp8() === 2);
$tid = $tid2;
$pdo->prepare("UPDATE wsm_ai_taches SET updated_at = ? WHERE id = ?")->execute([wsm_ai_maintenant(time() - 10 * 86400), $tid]);
[$ov, $mv] = wsm_ai_valider($pdo, $vFirma, $moi6, $tid, 'approuver');
ok('valider : validation expirée, les posts redeviennent proposables', !$ov && wsm_ai_tache($pdo, $vFirmaId, $tid)['statut'] === 'annulee' && $nProp8() === 0, $mv);
$tid = $mk8();
wsm_ai_fin_acces($pdo, $vFirmaId, wsm_ai_maintenant());
ok('fin d\'accès : proposition annulée, posts rendus', wsm_ai_tache($pdo, $vFirmaId, $tid)['statut'] === 'annulee' && $nProp8() === 0);
$reset8();
$pdo->prepare("INSERT INTO wsm_ai_posts_fb (page_ref, post_id, lien, extrait, verdict, ecarts_json, retrait) VALUES (?, 'autre', '', '', 'non_conforme', '[]', 'propose')")->execute([$pA]);
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 1 WHERE id = ?")->execute([$vFirmaId]);
[, , $tid] = wsm_ai_tache_creer($pdo, wsm_ai_firma($pdo, $vFirmaId), $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
wsm_ai_tache_executer($pdo, $tid);
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 0 WHERE id = ?")->execute([$vFirmaId]);
$pdo->prepare("UPDATE wsm_ai_taches SET updated_at = ? WHERE id = ?")->execute([wsm_ai_maintenant(time() - 10 * 86400), $tid]);
wsm_ai_zegar($pdo, time());
ok('l\'expiration d\'une démo ne touche à aucun post', wsm_ai_tache($pdo, $vFirmaId, $tid)['statut'] === 'annulee' && $nProp8() === 1);

echo "\n-- 9. valider : supprimer post par post --\n";
$vDel = [];
$pdo->prepare("UPDATE wsm_ai_postes SET budget_client = 0 WHERE id = ?")->execute([(int) $cmPoste()['id']]);
$nettoie9 = fn() => $pdo->exec("DELETE FROM wsm_ai_conso WHERE firma_id = $vFirmaId");   // chaque tâche consomme : on repart d'un budget plein
$posts9 = fn() => $pdo->query("SELECT post_id, retrait FROM wsm_ai_posts_fb ORDER BY post_id")->fetchAll(PDO::FETCH_KEY_PAIR);
$dels9 = function () use (&$vHttp) { return array_values(array_filter($vHttp, fn($x) => $x['m'] === 'DELETE')); };
$fraiche9 = fn() => wsm_ai_firma($pdo, $vFirmaId);
$res9 = fn(int $tid) => (json_decode((string) wsm_ai_tache($pdo, $vFirmaId, $tid)['action_json'], true)['resultats'] ?? []);
$mk9 = function (array $graph = null) use ($pdo, $vFirma, $cmPoste, $moi6, &$vGraph, $reset8, &$vFirmaId) {
    $reset8(); $pdo->exec("DELETE FROM wsm_ai_conso WHERE firma_id = $vFirmaId");
    $vGraph = $graph ?? ['5001' => vposts(4, '5001', [2 => 'BADPOST contact jean.dupont@client.fr ', 3 => 'BADPOST ']), '5002' => []];
    [, , $tid] = wsm_ai_tache_creer($pdo, wsm_ai_firma($pdo, $vFirmaId), $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
    wsm_ai_tache_executer($pdo, $tid);
    return $tid;
};
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 0 WHERE id = ?")->execute([$vFirmaId]);
$tid = $mk9();
$ap9 = json_decode((string) wsm_ai_tache($pdo, $vFirmaId, $tid)['action_json'], true)['appels'] ?? [];
ok('9 : deux appels proposés (le premier avec un extrait masqué)', count($ap9) === 2 && $ap9[0]['args']['post_id'] === '5001_2' && $ap9[1]['args']['post_id'] === '5001_3', $ap9);
$vHttp = [];
[$o, $m] = wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [0 => '{"post_id":"pirate"}'], [0]);
$d = $dels9();
ok('retenus=[0] : un seul DELETE, au bon post, avec Bearer, et les données masquées ne bloquent pas', $o && count($d) === 1 && str_ends_with($d[0]['url'], '/v21.0/5001_2') && in_array('Authorization: Bearer ' . $V_TOKEN, $d[0]['h'], true) && !str_contains($d[0]['url'], $V_TOKEN), [$o, $m, $d]);
ok('retenus=[0] : post 0 supprimé, post 1 gardé', $posts9() === ['5001_1' => '', '5001_2' => 'supprime', '5001_3' => 'garde', '5001_4' => ''] || ($posts9()['5001_2'] === 'supprime' && $posts9()['5001_3'] === 'garde'), $posts9());
$r9 = $res9($tid);
ok('résultats : exécuté puis gardé, tâche exécutée, args intacts', count($r9) === 2 && $r9[0]['ok'] && $r9[1]['ok'] && $r9[1]['detail'] === 'Gardé' && wsm_ai_tache($pdo, $vFirmaId, $tid)['action_statut'] === 'executee'
    && (json_decode((string) wsm_ai_tache($pdo, $vFirmaId, $tid)['action_json'], true)['appels'][0]['args']['post_id'] ?? '') === '5001_2', $r9);
ok('résultats : états structurés supprime et garde', $r9[0]['etat'] === 'supprime' && $r9[1]['etat'] === 'garde', $r9);
ok('journal : fb_post_supprime', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE action = 'fb_post_supprime'")->fetchColumn() === 1);

$tid = $mk9(); $vHttp = [];
[$o] = wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], []);
$pp = $posts9();
ok('retenus=[] : aucun DELETE, les deux gardés', $o && $dels9() === [] && $pp['5001_2'] === 'garde' && $pp['5001_3'] === 'garde', $pp);
[, , $tid2] = wsm_ai_tache_creer($pdo, $fraiche9(), $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
wsm_ai_tache_executer($pdo, $tid2);
ok('retenus=[] : un nouveau passage ne les repropose pas', (string) wsm_ai_tache($pdo, $vFirmaId, $tid2)['action_json'] === '' && $posts9()['5001_2'] === 'garde');

$tid = $mk9(); $vHttp = [];
[$o] = wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'refuser');
$pp = $posts9();
ok('refuser : aucun DELETE, les deux gardés', $o && $dels9() === [] && $pp['5001_2'] === 'garde' && $pp['5001_3'] === 'garde', $pp);

$tid = $mk9(); $vHttp = [];
[$o] = wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [7, -1, 0, 0]);
$pp = $posts9();
ok('retenus hors bornes ignorés, doublons sans effet : seul l\'index 0 part', count($dels9()) === 1 && $pp['5001_2'] === 'supprime' && $pp['5001_3'] === 'garde', $pp);
$tid = $mk9(); $vHttp = [];
wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], ['0', 1.0, null, [1], 'x']);
ok('retenus non entiers (chaînes, flottants, tableaux) abandonnés dans valider', $dels9() === [], count($dels9()));
ok('wsm_ai_fb_retenus_lire : entiers et chaînes numériques seulement, bornés, sans doublon', wsm_ai_fb_retenus_lire(['0', '1', '1', 'x', '2', '-1', '1.5', [3]], 2) === [0, 1] && wsm_ai_fb_retenus_lire(null, 2) === [] && wsm_ai_fb_retenus_lire('1', 2) === []);

// page déliée entre la proposition et l'approbation
$tid = $mk9();
wsm_ai_fb_delier($pdo, $fraiche9(), $moi6, 0);
$vHttp = [];
[$o, $m] = wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [0, 1]);
$r9 = $res9($tid);
ok('page déliée : aucun DELETE, échec avec raison', !$o && $dels9() === [] && !$r9[0]['ok'] && $r9[0]['detail'] !== '' && wsm_ai_tache($pdo, $vFirmaId, $tid)['action_statut'] === 'echec_partiel', $r9);
ok('journal : fb_post_echec', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE action = 'fb_post_echec'")->fetchColumn() >= 1);
ok('page déliée avant l\'approbation : l\'effacement a nettoyé les posts, la ligne est un échec, rien ne casse', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE page_ref = $pA")->fetchColumn() === 0
    && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_pages_fb WHERE marque_id = $vMarque AND magasin_id = 0")->fetchColumn() === 0 && $r9[0]['etat'] === 'echec' && $r9[1]['etat'] === 'echec', $r9);
[$o1] = wsm_ai_fb_lier($pdo, $fraiche9(), $moi6, 0, '5001', $V_TOKEN, false);
$pA = (int) $pdo->query("SELECT id FROM wsm_ai_pages_fb WHERE marque_id = $vMarque AND magasin_id = 0")->fetchColumn();

// franchisé détaché, ou plus propriétaire
$tid = $mk9();
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = 0 WHERE id = ?")->execute([$vFirmaId]);
$vHttp = [];
wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [0, 1]);
ok('client détaché de la marque : aucun DELETE, échec', $dels9() === [] && !$res9($tid)[0]['ok'] && !$res9($tid)[1]['ok'], $res9($tid));
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id = ?")->execute([$vMarque, $vFirmaId]);
$tid = $mk9();
$pdo->prepare("UPDATE wsm_ai_marques SET proprietaire_firma_id = 0 WHERE id = ?")->execute([$vMarque]);
$vHttp = [];
wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [0, 1]);
ok('plus propriétaire de la marque : aucun DELETE, échec', $dels9() === [] && !$res9($tid)[0]['ok'], $res9($tid));
$pdo->prepare("UPDATE wsm_ai_marques SET proprietaire_firma_id = ? WHERE id = ?")->execute([$vFirmaId, $vMarque]);

// Graph répond 190 : échec, la page passe en erreur, la page suivante est quand même tentée
$tid = $mk9(['5001' => vposts(3, '5001', [2 => 'BADPOST ', 3 => 'BADPOST ']), '5002' => vposts(2, '5002', [1 => 'BADPOST '])]);
$ap9 = json_decode((string) wsm_ai_tache($pdo, $vFirmaId, $tid)['action_json'], true)['appels'] ?? [];
$vDel = ['5001_2' => [400, json_encode(['error' => ['message' => 'Session expirée, jeton ' . $V_TOKEN . ' révoqué', 'code' => 190]]), '', []]];
$vHttp = [];
[$o] = wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [0, 1, 2]);
$vDel = [];
$d = $dels9(); $r9 = []; foreach ($res9($tid) as $x) $r9[$x['chemin']] = $x;
$urls9 = array_map(fn($x) => basename($x['url']), $d); sort($urls9);
ok('190 : 5001_2 tentée, 5001_3 non (page en erreur), 5002_1 tentée, même page ou non', count($ap9) === 3 && $urls9 === ['5001_2', '5002_1'], $urls9);
ok('190 : échec, page en erreur sans jeton, autre page intacte', !$o && !$r9['/5001_2']['ok'] && !$r9['/5001_3']['ok'] && $r9['/5002_1']['ok'] && $posts9()['5001_2'] === '' && $posts9()['5001_3'] === '' && $posts9()['5002_1'] === 'supprime'
    && $pdo->query("SELECT statut FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() === 'erreur'
    && !str_contains((string) $pdo->query("SELECT erreur FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn(), $V_TOKEN), $r9);
ok('190 : défaut de page, lignes « Reproposé plus tard » (post 5001_2 et 5001_3), l\'autre supprimé',
    $r9['/5001_2']['etat'] === 'repropose' && $r9['/5001_3']['etat'] === 'repropose' && $r9['/5002_1']['etat'] === 'supprime' && $r9['/5001_2']['detail'] !== '', $r9);
// la page est reliée (même page_id : les posts sont gardés) : un nouveau passage repropose les deux posts
$nettoie9();
[$ol] = wsm_ai_fb_lier($pdo, $fraiche9(), $moi6, 0, '5001', $V_TOKEN, false);
[, , $tidR] = wsm_ai_tache_creer($pdo, $fraiche9(), $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
wsm_ai_tache_executer($pdo, $tidR);
$apR = array_map(fn($a) => $a['args']['post_id'], json_decode((string) wsm_ai_tache($pdo, $vFirmaId, $tidR)['action_json'], true)['appels'] ?? []);
sort($apR);
ok('190 puis page reliée : le nouveau passage repropose les posts hors charte', $ol && $apR === ['5001_2', '5001_3'] && $posts9()['5001_2'] === 'propose', [$apR, $posts9()]);
wsm_ai_valider($pdo, $fraiche9(), $moi6, $tidR, 'refuser');
$tout = json_encode($pdo->query("SELECT action_json FROM wsm_ai_taches")->fetchAll(), JSON_UNESCAPED_UNICODE) . json_encode($pdo->query("SELECT detail FROM wsm_ai_journal")->fetchAll(), JSON_UNESCAPED_UNICODE) . json_encode($pdo->query("SELECT * FROM wsm_ai_validations")->fetchAll(), JSON_UNESCAPED_UNICODE);
ok('le jeton n\'apparaît ni dans les résultats, ni dans le journal, ni dans les validations', !str_contains($tout, $V_TOKEN));

// 5xx : passagère, la page reste ok
$tid = $mk9();
$vDel = ['5001_2' => [503, '', '', []]];
wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [0, 1]);
$vDel = [];
ok('503 : échec passager, le post reste proposable (retrait vide), la page reste ok, l\'autre post est tenté', $posts9()['5001_2'] === '' && $posts9()['5001_3'] === 'supprime' && $pdo->query("SELECT statut FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() === 'ok');

// déjà absent de Facebook
$g404 = [404, '{"error":{"message":"gone","code":803}}', '', []];
$g33 = [400, '{"error":{"message":"gone","code":100,"error_subcode":33}}', '', []];
foreach ([[404, '{"error":{"message":"Unsupported delete request","code":803}}', $g404], [400, '{"error":{"message":"Object does not exist","code":100,"error_subcode":33}}', $g404], [400, '{"error":{"code":100,"error_subcode":33}}', $g33]] as [$hc, $corps, $lect]) {
    $tid = $mk9();
    $vDel = ['5001_2' => [$hc, $corps, '', []], 'GET:5001_2' => $lect];
    wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [0]);
    $vDel = []; $r9 = $res9($tid);
    ok("déjà absent ($hc) : supprimé, détail dédié, page toujours ok", $r9[0]['ok'] && $r9[0]['detail'] === 'Déjà absent de Facebook.' && $posts9()['5001_2'] === 'supprime'
        && $pdo->query("SELECT statut FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() === 'ok', $r9[0]);
}

// 100/33 au DELETE mais le post existe encore : refus, pas « déjà absent »
$tid = $mk9();
$vDel = ['5001_2' => [400, '{"error":{"message":"cannot","code":100,"error_subcode":33}}', '', []], 'GET:5001_2' => [200, '{"id":"5001_2"}', '', []]];
wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [0]);
$vDel = []; $r9 = $res9($tid);
ok('100/33 puis lecture 200 : échec « refusé », post en echec, page ok', !$r9[0]['ok'] && $r9[0]['detail'] === 'Facebook a refusé la suppression de ce post.' && $posts9()['5001_2'] === 'echec' && $r9[0]['etat'] === 'echec'
    && $pdo->query("SELECT statut FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() === 'ok', $r9[0]);
// la lecture de confirmation échoue passagèrement
$tid = $mk9();
$vDel = ['5001_2' => [404, '', '', []], 'GET:5001_2' => [503, '', '', []]];
wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [0]);
$vDel = []; $r9 = $res9($tid);
ok('lecture de confirmation en 503 : échec passager, retrait vide', !$r9[0]['ok'] && $r9[0]['detail'] === 'Facebook indisponible, le post sera reproposé.' && $posts9()['5001_2'] === '', $r9[0]);
foreach ([0, 429] as $hc) {
    $tid = $mk9();
    $vDel = ['5001_2' => [$hc, '', $hc === 0 ? 'timeout' : '', []]];
    wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [0]);
    $vDel = [];
    ok("DELETE en $hc : échec passager, retrait vide, page ok", $posts9()['5001_2'] === '' && $res9($tid)[0]['detail'] === 'Facebook indisponible, le post sera reproposé.' && $pdo->query("SELECT statut FROM wsm_ai_pages_fb WHERE id = $pA")->fetchColumn() === 'ok');
}
// la page n'est plus « ok » au moment de l'exécution : défaut de page, le post n'est pas perdu (retrait vide), aucun DELETE
$tid = $mk9();
$pdo->prepare("UPDATE wsm_ai_pages_fb SET statut = 'erreur', erreur = 'jeton expiré' WHERE id = ?")->execute([$pA]); $vHttp = [];
wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [0]);
$r9 = $res9($tid);
ok('page en erreur à l\'exécution : aucun DELETE, retrait vide, ligne reproposée', $dels9() === [] && !$r9[0]['ok'] && $r9[0]['etat'] === 'repropose' && $posts9()['5001_2'] === '', [$r9[0], $posts9()]);
$pdo->prepare("UPDATE wsm_ai_pages_fb SET statut = 'ok', erreur = '' WHERE id = ?")->execute([$pA]);
// retenus null sur une tâche fb : rien n'est supprimé
$tid = $mk9(); $vHttp = [];
[$o] = wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver');
ok('retenus null sur une tâche fb : aucun DELETE, tout gardé', $o && $dels9() === [] && $posts9()['5001_2'] === 'garde' && $posts9()['5001_3'] === 'garde', $posts9());

// effacer l'historique d'un agent : les posts d'une vérification encore à valider redeviennent proposables
$tid = $mk9();
ok('historique : avant l\'effacement, deux posts sont « propose »', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE retrait = 'propose'")->fetchColumn() === 2 && wsm_ai_tache($pdo, $vFirmaId, $tid)['action_statut'] === 'a_valider');
[$oh] = wsm_ai_effacer_historique($pdo, $fraiche9(), $moi6, (int) $cmPoste()['id']);
ok('historique effacé : plus de tâche, plus aucun post « propose », les posts redeviennent proposables', $oh && !wsm_ai_tache($pdo, $vFirmaId, $tid)
    && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE retrait = 'propose'")->fetchColumn() === 0
    && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE verdict = 'non_conforme' AND retrait = ''")->fetchColumn() === 2, $posts9());

// args forgés : page d'une autre marque
$autreM = wsm_ai_marque_creer($pdo, 'Autre Marque', 0, 'client');
$autreF = wsm_ai_firma_creer($pdo, 'Autre Franchiseur', 'autre@atelier.test', 'essai', '', 'fr', $autreM);
$pdo->prepare("UPDATE wsm_ai_marques SET proprietaire_firma_id = ? WHERE id = ?")->execute([$autreF, $autreM]);
$aF = wsm_ai_firma($pdo, $autreF); $aMb = wsm_ai_membre($pdo, $autreF, 'autre@atelier.test');
[$oa, $moa] = wsm_ai_fb_lier($pdo, $aF, $aMb, 0, '6001', 'EAAB-autre-jeton', false);
$pX = (int) $pdo->query("SELECT id FROM wsm_ai_pages_fb WHERE marque_id = $autreM")->fetchColumn();
$tid = $mk9();
$pdo->prepare("INSERT INTO wsm_ai_posts_fb (page_ref, post_id, lien, extrait, verdict, ecarts_json, retrait) VALUES (?, '6001_1', '', '', 'non_conforme', '[]', 'propose')")->execute([$pX]);
$aj = json_decode((string) wsm_ai_tache($pdo, $vFirmaId, $tid)['action_json'], true);
$aj['appels'][0]['args']['page_ref'] = $pX; $aj['appels'][0]['args']['post_id'] = '6001_1'; $aj['appels'][0]['chemin'] = '/6001_1';
$pdo->prepare("UPDATE wsm_ai_taches SET action_json = ? WHERE id = ?")->execute([json_encode($aj), $tid]);
$vHttp = [];
wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [0]);
ok('args forgés (page d\'une autre marque) : aucun DELETE, le post étranger est intact', $oa && $dels9() === [] && !$res9($tid)[0]['ok']
    && $pdo->query("SELECT retrait FROM wsm_ai_posts_fb WHERE post_id = '6001_1'")->fetchColumn() === 'propose');
// post inconnu de la page
$tid = $mk9();
$aj = json_decode((string) wsm_ai_tache($pdo, $vFirmaId, $tid)['action_json'], true);
$aj['appels'][0]['args']['post_id'] = 'inconnu_9';
$pdo->prepare("UPDATE wsm_ai_taches SET action_json = ? WHERE id = ?")->execute([json_encode($aj), $tid]);
$vHttp = [];
wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [0]);
ok('post absent de la table pour cette page : aucun DELETE', $dels9() === [] && !$res9($tid)[0]['ok']);

// démonstration : l'appel d'exemple ne supprime rien
$reset8(); $nettoie9();
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 1 WHERE id = ?")->execute([$vFirmaId]);
[, , $tid] = wsm_ai_tache_creer($pdo, $fraiche9(), $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
wsm_ai_tache_executer($pdo, $tid);
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 0 WHERE id = ?")->execute([$vFirmaId]);
$vHttp = [];
[$o, $m] = wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], [0]);
$r9 = $res9($tid);
ok('démo : approuver ne fait aucun appel Graph, aucun post écrit, résultat ok traduit', $o && $vHttp === [] && count($r9) === 1 && $r9[0]['ok'] && $r9[0]['detail'] === 'Démonstration : rien n\'a été supprimé.' && $r9[0]['etat'] === 'demo'
    && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb")->fetchColumn() === 0 && wsm_ai_tache($pdo, $vFirmaId, $tid)['action_statut'] === 'executee', [$m, $r9]);
$reset8();
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 1 WHERE id = ?")->execute([$vFirmaId]);
[, , $tid] = wsm_ai_tache_creer($pdo, $fraiche9(), $cmPoste(), $moi6, 'verifier-pages', 'Vérifie mes pages Facebook');
wsm_ai_tache_executer($pdo, $tid);
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 0 WHERE id = ?")->execute([$vFirmaId]);
$pdo->prepare("INSERT INTO wsm_ai_posts_fb (page_ref, post_id, lien, extrait, verdict, ecarts_json, retrait) VALUES (?, 'demo', '', '', 'non_conforme', '[]', 'propose')")->execute([$pA]);
$vHttp = [];
wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'approuver', '', '', [], []);
wsm_ai_valider($pdo, $fraiche9(), $moi6, $tid, 'refuser');
ok('démo : jamais de DELETE, même un post nommé « demo » n\'est pas touché', $dels9() === [] && $pdo->query("SELECT retrait FROM wsm_ai_posts_fb WHERE post_id = 'demo'")->fetchColumn() === 'propose');

// l'écran
$src = file_get_contents(dirname(__DIR__, 3) . '/trooper/pages/tache.php');
ok('tache.php : case retenus[] cochée, mention exacte, pas de textarea pour fb_supprimer', str_contains($src, 'name="retenus[]"') && str_contains($src, 'checked') && str_contains($src, "t('La suppression sur Facebook est définitive.')")
    && str_contains($src, "t('Supprimer ce post')") && str_contains($src, "t('Voir le post')") && str_contains($src, 'rel="noopener"') && str_contains($src, 'target="_blank"')
    && str_contains($src, 'wsm_ai_fb_retenus_lire') && !str_contains($src, '—'));
ok('tache.php : le lien passe par un contrôle d\'hôte facebook', str_contains($src, 'wsm_ai_fb_lien_sur'));
ok('wsm_ai_fb_lien_sur : https et facebook.com ou fb.com seulement', wsm_ai_fb_lien_sur('https://www.facebook.com/p/2') !== '' && wsm_ai_fb_lien_sur('https://fb.com/p/2') !== '' && wsm_ai_fb_lien_sur('https://m.facebook.com/x') !== ''
    && wsm_ai_fb_lien_sur('http://www.facebook.com/p') === '' && wsm_ai_fb_lien_sur('https://evil.com/facebook.com') === '' && wsm_ai_fb_lien_sur('https://facebook.com.evil.com/') === ''
    && wsm_ai_fb_lien_sur('https://notfacebook.com/') === '' && wsm_ai_fb_lien_sur('javascript:alert(1)') === '' && wsm_ai_fb_lien_sur('https://u:p@facebook.com/') === '');
ok('libellés de journal traduisibles', str_contains((string) file_get_contents(dirname(__DIR__, 3) . '/trooper/lib.php'), "'fb_post_supprime'") && str_contains((string) file_get_contents(dirname(__DIR__, 3) . '/trooper/lib.php'), "'fb_post_echec'"));

$marki = (string) file_get_contents(dirname(__DIR__, 2) . '/marki.php');
ok('console marki.php : liste les pages par wsm_ai_fb_pages, jamais le jeton', str_contains($marki, 'wsm_ai_fb_pages(') && !str_contains($marki, 'jeton_clair'));

echo "\n-- 10. revue finale : réaffectation, rattachement, écran, traductions --\n";
wsm_ai_api_transport(function (string $m, string $url, array $h, ?string $body, string $ip) {
    if (preg_match('#/v21\.0/(\d+)\?#', $url, $mm)) return [200, json_encode(['id' => $mm[1], 'name' => 'Page ' . $mm[1]]), ''];
    return [404, '', ''];
});
// 10a. un magasin confié à un autre exploitant par invitation : la page de l'ancien ne le suit pas
$idO = wsm_ai_firma_creer($pdo, 'Franchiseur R', 'o@r.test', 'essai');
$idA2 = wsm_ai_firma_creer($pdo, 'Franchisé A2', 'a2@r.test', 'essai');
$idB2 = wsm_ai_firma_creer($pdo, 'Franchisé B2', 'b2@r.test', 'essai');
$mqR = wsm_ai_marque_creer($pdo, 'Marque R', $idO, 'client');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id IN (?,?,?)")->execute([$mqR, $idO, $idA2, $idB2]);
$fO = wsm_ai_firma($pdo, $idO); $fA2 = wsm_ai_firma($pdo, $idA2);
$mO = wsm_ai_membre($pdo, $idO, 'o@r.test'); $mA2 = wsm_ai_membre($pdo, $idA2, 'a2@r.test');
[, , $sR] = wsm_ai_magasin_enregistrer($pdo, $fO, $mO, ['nom' => 'Boutique R', 'firma_id' => $idA2]);
[, , $sR2] = wsm_ai_magasin_enregistrer($pdo, $fO, $mO, ['nom' => 'Boutique R2', 'firma_id' => $idA2]);
[$oL] = wsm_ai_fb_lier($pdo, $fA2, $mA2, (int) $sR, '7001', 'EAAB-a2', true);
[$oL2] = wsm_ai_fb_lier($pdo, $fA2, $mA2, (int) $sR2, '7002', 'EAAB-a2b', true);
$pg = (int) $pdo->query("SELECT id FROM wsm_ai_pages_fb WHERE magasin_id = " . (int) $sR)->fetchColumn();
$pdo->prepare("INSERT INTO wsm_ai_posts_fb (page_ref, post_id, verdict, ecarts_json, retrait) VALUES (?, '7001_1', 'conforme', '[]', '')")->execute([$pg]);
wsm_ai_invitation_confier($pdo, ['marque_id' => $mqR, 'magasins' => (string) $sR], $idB2);
$nbPg = fn(int $mag) => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_pages_fb WHERE magasin_id = $mag")->fetchColumn();
ok('invitation_confier : le magasin passe à B', $oL && $oL2 && (int) $pdo->query("SELECT firma_id FROM wsm_ai_magasins WHERE id = " . (int) $sR)->fetchColumn() === $idB2);
ok('invitation_confier : la page de A (jeton, accord) et ses posts disparaissent', $nbPg((int) $sR) === 0 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE page_ref = $pg")->fetchColumn() === 0);
ok('invitation_confier : un autre magasin de A garde sa page', $nbPg((int) $sR2) === 1);
// le même exploitant redésigné : la page reste
[$oL3] = wsm_ai_fb_lier($pdo, wsm_ai_firma($pdo, $idB2), wsm_ai_membre($pdo, $idB2, 'b2@r.test'), (int) $sR, '7003', 'EAAB-b2', true);
wsm_ai_invitation_confier($pdo, ['marque_id' => $mqR, 'magasins' => (string) $sR], $idB2);
ok('invitation_confier : même exploitant, la page reste', $oL3 && $nbPg((int) $sR) === 1);

// 10b. un client rejoint une marque : les pages de sa marque provisoire ne restent pas orphelines
$idP = wsm_ai_firma_creer($pdo, 'Solo P', 'p@r.test', 'essai');
$mqP = wsm_ai_marque_creer($pdo, 'Solo P', $idP, 'client');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id = ?")->execute([$mqP, $idP]);
$fP = wsm_ai_firma($pdo, $idP); $mP = wsm_ai_membre($pdo, $idP, 'p@r.test');
[, , $sP] = wsm_ai_magasin_enregistrer($pdo, $fP, $mP, ['nom' => 'Boutique P', 'firma_id' => $idP]);
[$oP1] = wsm_ai_fb_lier($pdo, $fP, $mP, 0, '7101', 'EAAB-p1', false);
[$oP2] = wsm_ai_fb_lier($pdo, $fP, $mP, (int) $sP, '7102', 'EAAB-p2', false);
$pdo->prepare("INSERT INTO wsm_ai_posts_fb (page_ref, post_id, verdict, ecarts_json, retrait) VALUES (?, '7101_1', 'conforme', '[]', '')")->execute([(int) $pdo->query("SELECT id FROM wsm_ai_pages_fb WHERE marque_id = $mqP AND magasin_id = 0")->fetchColumn()]);
$avantR = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_pages_fb WHERE marque_id = $mqR")->fetchColumn();
[$oRej, $mRej] = wsm_ai_rattacher_console($pdo, $idP, $mqR, 'support@trooper.test');
ok('rattachement : réussi', $oP1 && $oP2 && $oRej, $mRej);
ok('rattachement : plus aucune page ni post sous la marque provisoire disparue',
    (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_pages_fb WHERE marque_id = $mqP")->fetchColumn() === 0 && $nbPg((int) $sP) === 0
    && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_posts_fb WHERE post_id = '7101_1'")->fetchColumn() === 0 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_marques WHERE id = $mqP")->fetchColumn() === 0);
ok('rattachement : les pages de la marque d\'accueil sont intactes', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_pages_fb WHERE marque_id = $mqR")->fetchColumn() === $avantR);
ok('rattachement : aucune page orpheline (marque inexistante)', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_pages_fb WHERE marque_id NOT IN (SELECT id FROM wsm_ai_marques)")->fetchColumn() === 0);

// 10c. l'écran de validation : étiquettes propres aux posts Facebook, traduites, échappées, sans code HTTP
$src = (string) file_get_contents(dirname(__DIR__, 3) . '/trooper/pages/tache.php');
$bloc = substr($src, (int) strpos($src, "'fb_supprimer'"));
ok('tache.php : fb_supprimer a ses étiquettes (Supprimé, Gardé, Démonstration, Échec, Reproposé plus tard), traduites',
    str_contains($bloc, "'supprime' => tr_tag(t('Supprimé')") && str_contains($bloc, "'garde' => tr_tag(t('Gardé')") && str_contains($bloc, "'demo' => tr_tag(t('Démonstration')") && str_contains($bloc, "'repropose' => tr_tag(t('Reproposé plus tard')")
    && str_contains($bloc, "default => tr_tag(t('Échec')") && str_contains($bloc, "e(mb_substr((string) \$r['detail']"));
$ligneFb = substr($bloc, 0, (int) strpos($bloc, 'continue; endif;'));
ok('tache.php : la ligne fb_supprimer n\'affiche ni « Exécuté » ni code HTTP', !str_contains($ligneFb, 'Exécuté') && !str_contains($ligneFb, "\$r['code']"));
ok('tache.php : titre et note propres aux posts Facebook', str_contains($src, "t('Posts à supprimer')") && str_contains($src, 'Rien n\\\'a été supprimé. La suppression part seulement si vous approuvez') && str_contains($src, '$queFb'));
$lg = dirname(__DIR__) . '/agenci_lang';
$ok10 = true; $det = [];
foreach (['pl', 'en', 'nl'] as $l) {
    $d = require "$lg/$l.php";
    foreach (['Supprimé', 'Gardé', 'Démonstration', 'Échec', 'Reproposé plus tard', 'Posts à supprimer', 'La suppression sur Facebook est définitive.',
              'Rien n\'a été supprimé. La suppression part seulement si vous approuvez, et seulement pour les posts cochés.', 'Réponse illisible.', 'Adresse de pagination refusée.'] as $k) {
        if (!isset($d[$k]) || $d[$k] === '' || $d[$k] === $k || str_contains((string) $d[$k], '—')) { $ok10 = false; $det[] = "$l:$k"; }
    }
}
ok('traductions pl/en/nl présentes, sans tiret cadratin', $ok10, $det);

// 10d. les messages d'erreur de transport sont traduits
$srcFb = (string) file_get_contents(dirname(__DIR__) . '/agenci_pages_fb.php');
ok('agenci_pages_fb.php : « Réponse illisible. » et « Adresse de pagination refusée. » passent par wsm_ai_t',
    !preg_match("/(?<!wsm_ai_t\()'Réponse illisible\.'/", $srcFb) && str_contains($srcFb, "wsm_ai_t('Adresse de pagination refusée.')") && !preg_match("/'erreur' => 'Adresse/", $srcFb));
$gu = wsm_ai_fb_graph_url('http://evil.test/x', 'jeton');
$enGu = wsm_ai_dans_langue('en', fn() => wsm_ai_fb_graph_url('http://evil.test/x', 'jeton')['erreur']);
ok('adresse de pagination refusée : traduite selon la langue', $gu['erreur'] === 'Adresse de pagination refusée.' && $enGu === 'Pagination address refused.', [$gu['erreur'], $enGu]);

echo "\n" . ($fail === 0 ? "OK" : "ÉCHEC") . " : $pass réussis, $fail en échec\n";
exit($fail === 0 ? 0 : 1);
