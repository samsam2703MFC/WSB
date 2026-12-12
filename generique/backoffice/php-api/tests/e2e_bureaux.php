<?php
// ============================================================================
//  e2e_bureaux.php, les bureaux de l'assistant Commercial (lot 2).
//  Base SQLite temporaire. Usage : php tests/e2e_bureaux.php
//  Les sections se suivent dans l'ordre des tâches et partagent leurs variables.
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$tmp = sys_get_temp_dir() . '/wsm-bureaux-' . getmypid();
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
wsm_mail_transport(fn(array $m) => [true, '']);
wsm_ai_pret($pdo);

echo "webshop, end-to-end bureaux (Trooper)\n\n";

// Mise en place : une marque Fournil, un siège propriétaire, un franchisé à Wavre, le siège à Namur.
$t0 = 1796000000;
$idSiege = wsm_ai_firma_creer($pdo, 'Boulangerie Test', 'boulangerie@exemple.test', 'essai');
$adminSiege = wsm_ai_membre($pdo, $idSiege, 'boulangerie@exemple.test');
$marqueId = (int) wsm_ai_firma($pdo, $idSiege)['marque_id'];
$pdo->prepare("UPDATE wsm_ai_marques SET nom = 'Fournil' WHERE id = ?")->execute([$marqueId]);
wsm_ai_marque_proprietaire_definir($pdo, $marqueId, $idSiege, 'test');
$idFranchise = wsm_ai_firma_creer($pdo, 'Franchisé Wavre', 'franchise@exemple.test', 'essai', '', 'fr', $marqueId);
$adminFranchise = wsm_ai_membre($pdo, $idFranchise, 'franchise@exemple.test');
$posteId = wsm_ai_poste_assurer($pdo, $idSiege, 'commercial', 'essai', 60);
$siege = wsm_ai_firma($pdo, $idSiege);
wsm_ai_membre_enregistrer($pdo, $siege, $adminSiege, 'commercial@exemple.test', 'Camille Commercial', 'collaborateur', [$posteId], false);
$commercialSiege = wsm_ai_membre($pdo, $idSiege, 'commercial@exemple.test');
$franchise = wsm_ai_firma($pdo, $idFranchise);
[, , $magWavre] = wsm_ai_magasin_enregistrer($pdo, $siege, $adminSiege, ['nom' => 'Wavre', 'code_postal' => '1340', 'firma_id' => (string) $idFranchise]);
[, , $magNamur] = wsm_ai_magasin_enregistrer($pdo, $siege, $adminSiege, ['nom' => 'Namur', 'code_postal' => '5000', 'firma_id' => (string) $idSiege]);
ok('en-tête : marque, deux magasins, commercial sans valider', $marqueId > 0 && $magWavre > 0 && $magNamur > 0
    && wsm_ai_cat_peut($pdo, $siege, $commercialSiege, 'utiliser') && !wsm_ai_cat_peut($pdo, $siege, $commercialSiege, 'valider'));

wsm_ai_api_resolveur(fn(string $h) => ['93.184.216.34']);
$appels = []; $reponses = [];
wsm_ai_api_transport(function (string $m, string $url, array $h, ?string $body, string $ip, ?int $max) use (&$appels, &$reponses) {
    global $base;
    $appels[] = [$m, $url, $h, $body];
    $chemin = str_starts_with($url, $base) ? substr($url, strlen($base)) : $url;
    $r = $reponses[$m . ' ' . $chemin] ?? [404, ''];
    return [$r[0], $r[1], $r[2] ?? '', $r[3] ?? []];
});

echo "-- 1. connexion --\n";
$base = 'https://cockpit.exemple.test/api/cockpit';
$jeton = str_repeat('k', 40);
[$okC, $msgC] = wsm_ai_bureaux_connexion_enregistrer($pdo, $siege, $adminSiege, $base, $jeton);
ok('connexion : enregistrée par le siège', $okC, $msgC);
$cx = wsm_ai_bureaux_connexion($pdo, $siege);
ok('connexion : jamais le jeton, sa fin seulement', !isset($cx['secret']) && $cx['secret_fin'] === 'kkkk' && $cx['statut'] === 'a_tester');
ok('connexion : rangée chiffrée', !str_contains((string) $pdo->query("SELECT secret FROM wsm_ai_bureaux_cockpit")->fetchColumn(), $jeton));
ok('connexion : le franchisé la voit (même marque)', wsm_ai_bureaux_connexion($pdo, $franchise)['base_url'] === $base);
ok('connexion : refusée au franchisé', !wsm_ai_bureaux_connexion_enregistrer($pdo, $franchise, $adminFranchise, $base, $jeton)[0]);
ok('connexion : http refusé', !wsm_ai_bureaux_connexion_enregistrer($pdo, $siege, $adminSiege, 'http://cockpit.exemple.test/api/cockpit', $jeton)[0]);
ok('connexion : jeton trop court refusé', wsm_ai_bureaux_connexion_enregistrer($pdo, $siege, $adminSiege, $base, 'court')[1] === 'Le jeton compte au moins 32 caractères.');
ok('connexion : jeton vide, le rangé reste', wsm_ai_bureaux_connexion_enregistrer($pdo, $siege, $adminSiege, $base, '')[0] && wsm_ai_bureaux_connexion($pdo, $siege)['secret_fin'] === 'kkkk');
$secretAvant = (string) $pdo->query("SELECT secret FROM wsm_ai_bureaux_cockpit")->fetchColumn();
ok('connexion : jeton vide, même adresse, secret identique', wsm_ai_bureaux_connexion_enregistrer($pdo, $siege, $adminSiege, $base . '/', '')[0]
    && (string) $pdo->query("SELECT secret FROM wsm_ai_bureaux_cockpit")->fetchColumn() === $secretAvant);
[$okA, $msgA] = wsm_ai_bureaux_connexion_enregistrer($pdo, $siege, $adminSiege, 'https://autre.exemple.test/api/cockpit', '');
$ligneA = $pdo->query("SELECT base_url, secret FROM wsm_ai_bureaux_cockpit")->fetch();
ok('connexion : jeton vide, autre adresse, refusé et rien ne change', !$okA && $msgA === "Nouvelle adresse\u{A0}: saisissez de nouveau le jeton." && $ligneA['base_url'] === $base && $ligneA['secret'] === $secretAvant, [$msgA, $ligneA['base_url']]);
[$okR, $msgR] = wsm_ai_bureaux_connexion_enregistrer($pdo, $siege, $adminSiege, $base, "kkkkkkkkkkkkkkkkkk\r\nX-Evil: 1kkkkkkkkkkk");
ok('connexion : jeton avec CR/LF refusé, rien de rangé', !$okR && $msgR === 'Le jeton contient des caractères non permis.'
    && (string) $pdo->query("SELECT secret FROM wsm_ai_bureaux_cockpit")->fetchColumn() === $secretAvant, $msgR);
$reponses['GET /stores'] = [200, json_encode([['id' => 'a1', 'name' => 'Fournil Namur'], ['id' => 'b2', 'name' => 'Fournil Wavre']])];
[$okT, , $mc] = wsm_ai_bureaux_tester($pdo, $siege, $adminSiege);
ok('tester : GET /stores, en-tête X-Trooper-Jeton', $okT && end($appels)[0] === 'GET' && end($appels)[1] === "$base/stores" && in_array("X-Trooper-Jeton: $jeton", end($appels)[2], true));
ok('tester : statut ok, magasins lus', wsm_ai_bureaux_connexion($pdo, $siege)['statut'] === 'ok' && $mc === [['id' => 'a1', 'nom' => 'Fournil Namur'], ['id' => 'b2', 'nom' => 'Fournil Wavre']]);
ok('suggestion par le nom', wsm_ai_bureaux_suggestion_nom('Wavre', $mc) === 'b2' && wsm_ai_bureaux_suggestion_nom('Liège', $mc) === '');
ok('correspondance : enregistrée', wsm_ai_bureaux_correspondance_enregistrer($pdo, $siege, $adminSiege, [$magNamur => 'a1', $magWavre => 'b2'])[0]);
ok('correspondance : un magasin du cockpit pour deux magasins Trooper, refusé', !wsm_ai_bureaux_correspondance_enregistrer($pdo, $siege, $adminSiege, [$magNamur => 'b2', $magWavre => 'b2'])[0]
    && wsm_ai_magasin($pdo, $siege, $magNamur)['cockpit_shop'] === 'a1');
ok('correspondance : refusée au franchisé', !wsm_ai_bureaux_correspondance_enregistrer($pdo, $franchise, $adminFranchise, [$magWavre => ''])[0]);
$reponses['GET /stores'] = [401, '{"error":"jeton"}'];
ok('tester : 401, statut erreur, message clair', !wsm_ai_bureaux_tester($pdo, $siege, $adminSiege)[0] && wsm_ai_bureaux_connexion($pdo, $siege)['statut'] === 'erreur');
ok('le jeton n\'apparaît dans aucun journal', !str_contains(json_encode($pdo->query("SELECT * FROM wsm_ai_journal")->fetchAll()), $jeton));

echo "\n-- 2. relève --\n";
$liste = ['lu' => '2026-12-12 10:00:00', 'jours' => 60,
  'leads' => [
    ['source' => 'meta', 'id' => 101, 'shopId' => null, 'magasin' => null, 'entreprise' => 'Atelier Vasseur', 'cp' => '1410', 'etat' => 'a_attribuer',
     'motif' => 'aucun magasin pour le code postal 1410', 'statut' => '', 'recu' => '2026-12-11 16:40:00', 'envoye' => null, 'vu' => null, 'contacte' => null, 'connecte' => null, 'retard' => null, 'lien' => null],
    ['source' => 'meta', 'id' => 102, 'shopId' => 'b2', 'magasin' => 'Fournil Wavre', 'entreprise' => 'Cabinet Lenoir', 'cp' => '1300', 'etat' => 'envoye',
     'motif' => '', 'statut' => 'nouveau', 'recu' => '2026-12-12 08:15:00', 'envoye' => '2026-12-12 08:16:00', 'vu' => null, 'contacte' => null, 'connecte' => null,
     'retard' => '2026-12-12 09:16:00', 'lien' => 'https://tfbuddy.exemple.test/leads/9', 'contact' => 'Jeanne Lenoir', 'email' => 'j@lenoir.test', 'telephone' => '0470000000'],
  ],
  'demandes' => [['source' => 'questionnaire', 'id' => 7, 'shopId' => 'a1', 'entreprise' => 'Studio Pixelle', 'cp' => '5000', 'statut' => 'a_valider', 'recu' => '2026-12-12 09:02:00', 'traite' => null]]];
$reponses['GET /trooper/bureaux?jours=60'] = [200, json_encode($liste)];
[$okR, $nR] = wsm_ai_bureaux_relire($pdo, $marqueId, $t0);
ok('relève : 3 demandes rangées', $okR && $nR === 3 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_bureaux")->fetchColumn() === 3);
$brut = json_encode($pdo->query("SELECT * FROM wsm_ai_bureaux")->fetchAll());
ok('relève : ni contact, ni e-mail, ni téléphone rangés, même si le cockpit les envoie', !str_contains($brut, 'Jeanne') && !str_contains($brut, 'lenoir.test') && !str_contains($brut, '0470000000'));
$cx = wsm_ai_bureaux_connexion($pdo, $siege);
ok('relève : prochaine dans 15 minutes, lecture notée', strtotime($cx['prochain_at']) === $t0 + 900 && $cx['statut'] === 'ok' && count(json_decode($cx['lectures_json'], true)) === 1);
$liste['leads'] = [$liste['leads'][1]];
$reponses['GET /trooper/bureaux?jours=60'] = [200, json_encode($liste)];
wsm_ai_bureaux_relire($pdo, $marqueId, $t0 + 900);
ok('relève : une demande disparue du cockpit disparaît', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_bureaux WHERE ext_id = '101'")->fetchColumn() === 0);
foreach ([[500, 'oops'], [200, '<html>erreur</html>'], [200, '{"lu":"x"}'], [0, '']] as $i => $rep) {
    $reponses['GET /trooper/bureaux?jours=60'] = $rep;
    [$okE] = wsm_ai_bureaux_relire($pdo, $marqueId, $t0 + 1800 + $i);
    ok("relève en échec ($i) : la liste précédente reste, statut erreur", !$okE && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_bureaux")->fetchColumn() === 2
        && wsm_ai_bureaux_connexion($pdo, $siege)['statut'] === 'erreur');
}
ok('relève : 3 dernières lectures seulement', count(json_decode(wsm_ai_bureaux_connexion($pdo, $siege)['lectures_json'], true)) === 3);
$n0 = count($appels);
$z = wsm_ai_zegar($pdo, $t0 + 1801);
ok('horloge : pas avant l\'heure', $z['bureaux_lus'] === 0 && count($appels) === $n0);
$reponses['GET /trooper/bureaux?jours=60'] = [200, json_encode($liste)];
ok('horloge : relève due', wsm_ai_zegar($pdo, $t0 + 1803 + 900)['bureaux_lus'] === 1);

$liste['leads'][] = ['source' => 'meta', 'id' => str_repeat('9', 41), 'shopId' => 'b2', 'entreprise' => 'Trop long', 'recu' => '2026-12-12 08:00:00'];
$reponses['GET /trooper/bureaux?jours=60'] = [200, json_encode($liste)];
[$okL, $nL] = wsm_ai_bureaux_relire($pdo, $marqueId, $t0 + 7000);
ok('relève : un id de 41 caractères est écarté, les autres rangées', $okL && $nL === 2 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_bureaux")->fetchColumn() === 2);
$luAvant = wsm_ai_bureaux_connexion($pdo, $siege)['lu_at'];
$reponses['GET /stores'] = [500, 'x'];
wsm_ai_bureaux_tester($pdo, $siege, $adminSiege);
ok('tester : un essai raté ne touche pas lu_at', wsm_ai_bureaux_connexion($pdo, $siege)['lu_at'] === $luAvant);
wsm_ai_api_transport(function () { throw new RuntimeException('panne'); });
$z = wsm_ai_zegar($pdo, $t0 + 9000);
ok('horloge : un transport qui lève ne sort pas de zegar, prochaine relève posée à +15 min', $z['bureaux_lus'] === 0
    && strtotime(wsm_ai_bureaux_connexion($pdo, $siege)['prochain_at']) === $t0 + 9000 + 900);

echo "\n-- 3. vues --\n";
// La liste de la section 2, au complet, relue à 10 h 30 : le lead 102 est en retard.
$liste = ['lu' => '2026-12-12 10:00:00', 'jours' => 60,
  'leads' => [
    ['source' => 'meta', 'id' => 101, 'shopId' => null, 'magasin' => null, 'entreprise' => 'Atelier Vasseur', 'cp' => '1410', 'etat' => 'a_attribuer',
     'motif' => 'aucun magasin pour le code postal 1410', 'statut' => '', 'recu' => '2026-12-11 16:40:00', 'envoye' => null, 'vu' => null, 'contacte' => null, 'connecte' => null, 'retard' => null, 'lien' => null],
    ['source' => 'meta', 'id' => 102, 'shopId' => 'b2', 'magasin' => 'Fournil Wavre', 'entreprise' => 'Cabinet Lenoir', 'cp' => '1300', 'etat' => 'envoye',
     'motif' => '', 'statut' => 'nouveau', 'recu' => '2026-12-12 08:15:00', 'envoye' => '2026-12-12 08:16:00', 'vu' => null, 'contacte' => null, 'connecte' => null,
     'retard' => '2026-12-12 09:16:00', 'lien' => 'https://tfbuddy.exemple.test/leads/9'],
  ],
  'demandes' => [['source' => 'questionnaire', 'id' => 7, 'shopId' => 'a1', 'entreprise' => 'Studio Pixelle', 'cp' => '5000', 'statut' => 'a_valider', 'recu' => '2026-12-12 09:02:00', 'traite' => null]]];
$reponses['GET /trooper/bureaux?jours=60'] = [200, json_encode($liste)];
$t1 = strtotime('2026-12-12 10:30:00');
$pdo->prepare("UPDATE wsm_ai_magasins SET cockpit_shop = '' WHERE marque_id = ?")->execute([$marqueId]);
wsm_ai_bureaux_correspondance_enregistrer($pdo, $siege, $adminSiege, [$magNamur => 'a1', $magWavre => 'b2']);
wsm_ai_api_transport(function (string $m, string $url, array $h, ?string $body, string $ip, ?int $max) use (&$appels, &$reponses) {
    global $base;
    $appels[] = [$m, $url, $h, $body];
    $chemin = str_starts_with($url, $base) ? substr($url, strlen($base)) : $url;
    $r = $reponses[$m . ' ' . $chemin] ?? [404, ''];
    return [$r[0], $r[1], $r[2] ?? '', $r[3] ?? []];
});
[$okR3] = wsm_ai_bureaux_relire($pdo, $marqueId, $t1);
ok('vues : liste complète relue', $okR3 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_bureaux")->fetchColumn() === 3);
ok('étapes meta', wsm_ai_bureaux_etape(['source' => 'meta', 'statut' => 'nouveau', 'contacte_at' => null, 'connecte_at' => null]) === 1
    && wsm_ai_bureaux_etape(['source' => 'meta', 'statut' => 'bureau_cree', 'contacte_at' => 'x', 'connecte_at' => null]) === 3
    && wsm_ai_bureaux_etape(['source' => 'meta', 'statut' => 'perdu', 'contacte_at' => 'x', 'connecte_at' => null]) === 0);
ok('étapes questionnaire', wsm_ai_bureaux_etape(['source' => 'questionnaire', 'statut' => 'rejoint']) === 4 && wsm_ai_bureaux_etape(['source' => 'questionnaire', 'statut' => 'hors_zone']) === 1);
$mags = [['id' => 3, 'code_postal' => '1300'], ['id' => 1, 'code_postal' => '5000'], ['id' => 2, 'code_postal' => '1340']];
ok('suggestion : le plus proche', wsm_ai_bureaux_suggestion('1410', $mags)['id'] === 2);
ok('suggestion : égalité, le plus petit id', wsm_ai_bureaux_suggestion('1320', [['id' => 9, 'code_postal' => '1300'], ['id' => 4, 'code_postal' => '1340']])['id'] === 4);
ok('suggestion : sans code postal, aucune', wsm_ai_bureaux_suggestion('', $mags) === null && wsm_ai_bureaux_suggestion('B-1410', $mags)['id'] === 2);
ok('lien du dashboard', wsm_ai_bureaux_lien_dashboard('https://cockpit.exemple.test/api/cockpit', 'b 2') === 'https://cockpit.exemple.test/dashboard/?shop=b%202&vue=bureaux');
$vf = wsm_ai_bureaux_franchise($pdo, $franchise, null, $t1);
ok('franchisé : son lead à traiter, en retard', count($vf['a_traiter']) === 1 && $vf['a_traiter'][0]['entreprise'] === 'Cabinet Lenoir' && $vf['a_traiter'][0]['en_retard']);
ok('franchisé : rien de Namur, rien à relier', !str_contains(json_encode($vf), 'Studio Pixelle') && !str_contains(json_encode($vf), 'Atelier Vasseur'));
ok('franchisé : pas de vue siège', wsm_ai_bureaux_siege($pdo, $franchise, $t1) === null);
$vs = wsm_ai_bureaux_siege($pdo, $siege, $t1);
ok('siège : le lead à relier, avec sa suggestion', count($vs['a_relier']) === 1 && $vs['a_relier'][0]['suggestion']['id'] === $magWavre);
ok('siège : 2 magasins reliés sur 2', $vs['relies'] === 2 && $vs['magasins'] === 2);
ok('en ligne : 30 jours seulement', wsm_ai_bureaux_groupe(['source' => 'meta', 'etat' => 'envoye', 'statut' => 'bureau_connecte', 'connecte_at' => date('Y-m-d H:i:s', $t1 - 31 * 86400), 'contacte_at' => 'x', 'vu_at' => 'x'], $t1) === ''
    && wsm_ai_bureaux_groupe(['source' => 'meta', 'etat' => 'envoye', 'statut' => 'bureau_connecte', 'connecte_at' => date('Y-m-d H:i:s', $t1 - 29 * 86400), 'contacte_at' => 'x', 'vu_at' => 'x'], $t1) === 'en_ligne');
ok('lead relié (a_envoyer) à traiter aussitôt, a_attribuer jamais', wsm_ai_bureaux_groupe(['source' => 'meta', 'shop' => 'b2', 'etat' => 'a_envoyer', 'statut' => 'nouveau'], $t1) === 'a_traiter'
    && wsm_ai_bureaux_groupe(['source' => 'meta', 'shop' => '', 'etat' => 'a_attribuer', 'statut' => 'nouveau'], $t1) === '');
$n0 = count($appels);
[$l, $d] = wsm_ai_bureaux_detail($pdo, $franchise, 'questionnaire', 7);
ok('détail : demande d\'un autre magasin, introuvable et aucun appel', $l === null && $d === null && count($appels) === $n0);
$reponses['GET /trooper/bureaux/meta/102'] = [200, json_encode(['lead' => ['id' => 102, 'contact' => 'Jeanne Lenoir', 'email' => 'j@lenoir.test'], 'reponses' => [['question' => 'Combien de personnes ?', 'reponse' => '12']]])];
[$l, $d] = wsm_ai_bureaux_detail($pdo, $franchise, 'meta', 102);
ok('détail : lu en direct, jamais rangé', $d['lead']['contact'] === 'Jeanne Lenoir' && !str_contains(json_encode($pdo->query("SELECT * FROM wsm_ai_bureaux")->fetchAll()), 'Jeanne'));
unset($reponses['GET /trooper/bureaux/meta/102']);
[$l, $d, $e] = wsm_ai_bureaux_detail($pdo, $franchise, 'meta', 102);
ok('détail : cockpit muet, message clair', $l !== null && $d === null && $e === "Le cockpit ne répond pas\u{A0}: les coordonnées ne sont pas lisibles pour l'instant.", $e);
ok('visible : siège voit tout, franchisé seulement le sien', wsm_ai_bureaux_visible($pdo, $siege, 'questionnaire', 7) !== null && wsm_ai_bureaux_visible($pdo, $franchise, 'questionnaire', 7) === null
    && wsm_ai_bureaux_visible($pdo, $franchise, 'meta', 101) === null && wsm_ai_bureaux_visible($pdo, $franchise, 'meta', 102) !== null);
// 12/12/2026 (revue finale) : le siège voit les demandes des magasins qu'il exploite (Namur) et celles du magasin de la marque qu'il choisit.
$vp = wsm_ai_bureaux_franchise($pdo, $siege, null, $t1);
ok('siège : par défaut, les magasins qu\'il exploite (Namur)', array_column($vp['magasins'], 'id') === [$magNamur] && count($vp['a_traiter']) === 1
    && $vp['a_traiter'][0]['entreprise'] === 'Studio Pixelle' && !str_contains(json_encode($vp), 'Cabinet Lenoir'), array_column($vp['magasins'], 'nom'));
$vw = wsm_ai_bureaux_franchise($pdo, $siege, $magWavre, $t1);
ok('siège : le magasin de Wavre, choisi', count($vw['a_traiter']) === 1 && $vw['a_traiter'][0]['entreprise'] === 'Cabinet Lenoir' && !str_contains(json_encode($vw), 'Studio Pixelle'));
$vx = wsm_ai_bureaux_franchise($pdo, $franchise, $magNamur, $t1);
ok('franchisé : un magasin qui n\'est pas le sien, rien', $vx['magasins'] === [] && $vx['a_traiter'] === [] && !str_contains(json_encode($vx), 'Studio Pixelle'));
ok('à faire : siège 2 (1 à relier, 1 à traiter à Namur), franchisé 1', wsm_ai_bureaux_a_faire($pdo, $siege, $t1) === 2 && wsm_ai_bureaux_a_faire($pdo, $franchise, $t1) === 1,
    [wsm_ai_bureaux_a_faire($pdo, $siege, $t1), wsm_ai_bureaux_a_faire($pdo, $franchise, $t1)]);
ok('à faire, le détail du siège', wsm_ai_bureaux_a_faire_detail($pdo, $siege, $t1) === ['a_relier' => 1, 'a_traiter' => 1]
    && wsm_ai_bureaux_a_faire_detail($pdo, $franchise, $t1) === ['a_relier' => 0, 'a_traiter' => 1]);
// Un siège qui n'exploite aucun magasin : rien à traiter pour lui, les leads à relier seulement.
$pdo->prepare("UPDATE wsm_ai_magasins SET firma_id = ? WHERE id = ?")->execute([$idFranchise, $magNamur]);
ok('siège sans magasin à lui : aucun magasin par défaut, à faire 1', wsm_ai_bureaux_franchise($pdo, $siege, null, $t1)['magasins'] === [] && wsm_ai_bureaux_a_faire($pdo, $siege, $t1) === 1);
$pdo->prepare("UPDATE wsm_ai_magasins SET firma_id = ? WHERE id = ?")->execute([$idSiege, $magNamur]);
// Lead vu, pas contacté : reste à traiter (R6) ; pas_vues du siège ne le compte plus.
$pdo->exec("UPDATE wsm_ai_bureaux SET vu_at = '2026-12-12 10:00:00' WHERE ext_id = '102'");
ok('lead vu non contacté : toujours à traiter, compté à faire', count(wsm_ai_bureaux_franchise($pdo, $franchise, null, $t1)['a_traiter']) === 1 && wsm_ai_bureaux_a_faire($pdo, $franchise, $t1) === 1
    && array_sum(array_column(wsm_ai_bureaux_siege($pdo, $siege, $t1)['par_magasin'], 'pas_vues')) === 1);
ok('questionnaire : reprise à traiter, hors_zone dans son groupe', wsm_ai_bureaux_groupe(['source' => 'questionnaire', 'statut' => 'reprise'], $t1) === 'a_traiter'
    && wsm_ai_bureaux_groupe(['source' => 'questionnaire', 'statut' => 'hors_zone'], $t1) === 'hors_zone');
// Hors zone (R7 amendée, 12/12/2026) : ni à traiter, ni en cours, ni en ligne ; à lire seulement, dans un petit groupe à part.
$liste['demandes'][] = ['source' => 'questionnaire', 'id' => 8, 'shopId' => 'b2', 'entreprise' => 'Imprimerie Hautot', 'cp' => '4000', 'statut' => 'hors_zone', 'recu' => '2026-12-12 07:45:00', 'traite' => null];
$reponses['GET /trooper/bureaux?jours=60'] = [200, json_encode($liste)];
wsm_ai_bureaux_relire($pdo, $marqueId, $t1);
$vh = wsm_ai_bureaux_franchise($pdo, $franchise, null, $t1);
ok('hors zone : dans son groupe, ni à traiter ni compté à faire', count($vh['hors_zone']) === 1 && (string) $vh['hors_zone'][0]['ext_id'] === '8'
    && count($vh['a_traiter']) === 1 && $vh['en_cours'] === [] && $vh['en_ligne'] === [] && wsm_ai_bureaux_a_faire($pdo, $franchise, $t1) === 1, count($vh['hors_zone']));
ok('hors zone : le siège la voit dans le magasin de Wavre, pas dans les siens', count(wsm_ai_bureaux_franchise($pdo, $siege, $magWavre, $t1)['hors_zone']) === 1
    && wsm_ai_bureaux_franchise($pdo, $siege, null, $t1)['hors_zone'] === []);
// Suggestion : jamais un magasin non relié.
$pdo->prepare("UPDATE wsm_ai_magasins SET cockpit_shop = '' WHERE id = ?")->execute([$magWavre]);
ok('suggestion : le plus proche non relié est écarté', wsm_ai_bureaux_siege($pdo, $siege, $t1)['a_relier'][0]['suggestion']['id'] === $magNamur);
$pdo->prepare("UPDATE wsm_ai_magasins SET cockpit_shop = '' WHERE id = ?")->execute([$magNamur]);
ok('suggestion : aucun magasin relié, aucune suggestion', wsm_ai_bureaux_siege($pdo, $siege, $t1)['a_relier'][0]['suggestion'] === null);

echo "\n-- 4. relier --\n";
$nbsp = "\u{A0}";
foreach ([103, 104, 106, 107, 108] as $idL) {
    $liste['leads'][] = ['source' => 'meta', 'id' => $idL, 'shopId' => null, 'magasin' => null, 'entreprise' => "Lead $idL", 'cp' => '1340', 'etat' => 'a_attribuer',
        'motif' => 'aucun magasin', 'statut' => '', 'recu' => '2026-12-12 09:30:00', 'envoye' => null, 'vu' => null, 'contacte' => null, 'connecte' => null, 'retard' => null, 'lien' => null];
}
$reponses['GET /trooper/bureaux?jours=60'] = [200, json_encode($liste)];
wsm_ai_bureaux_correspondance_enregistrer($pdo, $siege, $adminSiege, [$magNamur => 'a1', $magWavre => 'b2']);
wsm_ai_bureaux_relire($pdo, $marqueId, $t1 + 60);
$n0 = count($appels);
ok('relier : refusé au franchisé, sans appel', !wsm_ai_bureaux_relier($pdo, $franchise, $adminFranchise, 101, $magWavre)[0] && count($appels) === $n0);
ok('relier : refusé à un collaborateur sans valider, sans appel', !wsm_ai_bureaux_relier($pdo, $siege, $commercialSiege, 101, $magWavre)[0] && count($appels) === $n0);
ok('relier : un lead déjà envoyé, refusé sans appel', !wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 102, $magWavre)[0] && count($appels) === $n0);
wsm_ai_bureaux_correspondance_enregistrer($pdo, $siege, $adminSiege, [$magNamur => '']);
ok('relier : magasin sans correspondance', wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 101, $magNamur) === [false, "Namur n'est pas relié au cockpit{$nbsp}: réglez la correspondance dans Connexions.", 'err'] && count($appels) === $n0);
wsm_ai_bureaux_correspondance_enregistrer($pdo, $siege, $adminSiege, [$magNamur => 'a1']);
$reponses['PUT /trooper/bureaux/meta/101'] = [200, json_encode(['ok' => true])];
[$okL, $msgL, $genreL] = wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 101, $magWavre);
ok('relier : PUT, corps {shopId} seul', $okL && end($appels)[0] === 'PUT' && end($appels)[1] === "$base/trooper/bureaux/meta/101" && json_decode(end($appels)[3], true) === ['shopId' => 'b2']);
ok('relier : envoi absent, la ligne passe à Wavre, message de succès', $genreL === 'ok' && $msgL === "Relié à Wavre. Le cockpit l'envoie dans son ERP et prévient le franchisé."
    && wsm_ai_bureaux_visible($pdo, $franchise, 'meta', 101) !== null);
$r101 = $pdo->query("SELECT * FROM wsm_ai_bureaux WHERE ext_id = '101'")->fetch();
ok('relier : ligne locale a_envoyer, motif vidé', $r101['shop'] === 'b2' && $r101['etat'] === 'a_envoyer' && $r101['motif'] === '');
// Le lead 103, relié entre-temps dans le cockpit.
$reponses['PUT /trooper/bureaux/meta/103'] = [409, json_encode(['error' => 'deja_relie', 'magasin' => 'Fournil Wavre'])];
ok('relier : 409, dit en clair, rien d\'autre', wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 103, $magWavre) === [false, "Déjà relié à Fournil Wavre dans le cockpit{$nbsp}: rien n'a changé.", 'err']);
$r103 = $pdo->query("SELECT * FROM wsm_ai_bureaux WHERE ext_id = '103'")->fetch();
ok('relier : 409, la ligne prend le magasin rendu, shop inchangé', $r103['magasin_cockpit'] === 'Fournil Wavre' && $r103['etat'] === 'envoye' && $r103['shop'] === '');
$reponses['PUT /trooper/bureaux/meta/104'] = [422, json_encode(['error' => 'magasin inconnu'])];
ok('relier : 422, magasin inconnu du cockpit', wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 104, $magWavre)[1] === "Le cockpit ne connaît pas ce magasin{$nbsp}: vérifiez la correspondance dans Connexions.");
$reponses['PUT /trooper/bureaux/meta/104'] = [500, 'oops'];
[$ok500, $m500] = wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 104, $magWavre);
ok('relier : 500, rien ne change', !$ok500 && str_contains($m500, 'Rien n\'a changé.') && $pdo->query("SELECT etat FROM wsm_ai_bureaux WHERE ext_id = '104'")->fetchColumn() === 'a_attribuer');
// Item 5 (12/12/2026) : le 200 du cockpit dit si l'envoi dans l'ERP a abouti (envoi.ok) ; s'il a échoué, Trooper le dit.
$reponses['PUT /trooper/bureaux/meta/106'] = [200, json_encode(['ok' => true, 'envoi' => ['ok' => true, 'erp' => 'tfbuddy']])];
ok('relier : envoi.ok vrai, message de succès', wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 106, $magWavre)
    === [true, "Relié à Wavre. Le cockpit l'envoie dans son ERP et prévient le franchisé.", 'ok']);
$reponses['PUT /trooper/bureaux/meta/107'] = [200, json_encode(['ok' => true, 'envoi' => ['ok' => false, 'motif' => "relié, mais l'envoi à l'ERP n'a pas abouti : à renvoyer depuis le cockpit", 'code' => 502]])];
[$ok107, $msg107, $genre107] = wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 107, $magWavre);
ok('relier : envoi.ok faux, dit en clair avec le motif du cockpit, sans succès annoncé', $ok107 && $genre107 === 'info'
    && $msg107 === "Relié à Wavre, mais l'envoi dans son ERP n'a pas abouti{$nbsp}: renvoyez-le depuis le cockpit. Le cockpit dit{$nbsp}: «{$nbsp}relié, mais l'envoi à l'ERP n'a pas abouti : à renvoyer depuis le cockpit{$nbsp}»."
    && !str_contains($msg107, 'prévient le franchisé'), $msg107);
$r107 = $pdo->query("SELECT * FROM wsm_ai_bureaux WHERE ext_id = '107'")->fetch();
ok('relier : envoi.ok faux, la ligne prend quand même le magasin', $r107['shop'] === 'b2' && $r107['etat'] === 'a_envoyer' && $r107['motif'] === '');
$reponses['PUT /trooper/bureaux/meta/108'] = [200, json_encode(['ok' => true, 'envoi' => ['ok' => false]])];
ok('relier : envoi.ok faux sans motif', wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 108, $magWavre)
    === [true, "Relié à Wavre, mais l'envoi dans son ERP n'a pas abouti{$nbsp}: renvoyez-le depuis le cockpit.", 'info']);
$jr = json_encode($pdo->query("SELECT * FROM wsm_ai_journal WHERE action = 'bureaux_relier'")->fetchAll());
ok('relier : journal avec le lead, sans jeton ni adresse', str_contains($jr, '101') && !str_contains($jr, $jeton) && !str_contains($jr, $base));

echo "\n-- 5. pages --\n";
// Les pages tournent dans un serveur PHP intégré : le transport doublé y est posé par auto_prepend_file
// (doublure.php) et répond depuis cockpit.json ; chaque appel s'ajoute à appels.json (sans les en-têtes).
// R1 : la liste du cockpit de la section 3 (101 à relier, 102 chez Wavre en retard, 7 chez Namur), relue d'abord.
$liste['leads'] = array_slice($liste['leads'], 0, 2);
$reponses['GET /trooper/bureaux?jours=60'] = [200, json_encode($liste)];
wsm_ai_bureaux_correspondance_enregistrer($pdo, $siege, $adminSiege, [$magNamur => 'a1', $magWavre => 'b2']);
[$okR5] = wsm_ai_bureaux_relire($pdo, $marqueId);
ok('pages : la liste du cockpit relue, 101 à relier', $okR5 && $pdo->query("SELECT etat FROM wsm_ai_bureaux WHERE ext_id = '101'")->fetchColumn() === 'a_attribuer');
// Le franchisé a son assistant Commercial (il lit les demandes de ses magasins).
wsm_ai_poste_assurer($pdo, $idFranchise, 'commercial', 'essai', 60);
$reponses['GET /trooper/bureaux/meta/102'] = [200, json_encode(['lead' => ['id' => 102, 'contact' => 'Jeanne Lenoir', 'email' => 'j@lenoir.test', 'telephone' => '0470000000',
    'form' => 'Lunch au bureau, FR', 'campagne' => 'Bureaux, hiver 2027'], 'reponses' => [['question' => 'Combien de personnes ?', 'reponse' => '12']]])];
$reponses['GET /trooper/bureaux/meta/101'] = [200, json_encode(['lead' => ['id' => 101, 'contact' => 'Claire Wauters', 'form' => 'Lunch au bureau, FR'], 'reponses' => []])];
$api = realpath(dirname(__DIR__) . '/agenci_api.php');
file_put_contents("$tmp/doublure.php", '<?php
// La doublure du cockpit pour le serveur de test (jamais en production).
require_once ' . var_export($api, true) . ';
wsm_ai_api_resolveur(fn(string $h) => ["93.184.216.34"]);
wsm_ai_api_transport(function (string $m, string $url, array $h, ?string $body, string $ip, ?int $max) {
    $dir = ' . var_export($tmp, true) . ';
    $base = ' . var_export($base, true) . ';
    $chemin = str_starts_with($url, $base) ? substr($url, strlen($base)) : $url;
    $rep = json_decode((string) @file_get_contents("$dir/cockpit.json"), true) ?: [];
    $l = json_decode((string) @file_get_contents("$dir/appels.json"), true) ?: [];
    $l[] = [$m, $url, $body];
    file_put_contents("$dir/appels.json", json_encode($l), LOCK_EX);
    $r = $rep[$m . " " . $chemin] ?? [404, ""];
    return [$r[0], $r[1], "", []];
});
');
$srv = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr((string) stream_socket_get_name($srv, false), ':'), 1);
fclose($srv);
$journalSrv = "$tmp/serveur.log";
$env = 'WSM_DB_ENGINE=sqlite WSM_SQLITE_PATH=' . escapeshellarg("$tmp/base.sqlite") . ' WSM_DATA_DIR=' . escapeshellarg($tmp)
     . ' WSM_MEDIA_DIR=' . escapeshellarg("$tmp/media") . ' WSM_DESIGN_SYSTEM=trooper-agents';
$pidSrv = (int) trim((string) shell_exec("$env " . escapeshellarg(PHP_BINARY) . " -d display_errors=0 -d log_errors=1 -d auto_prepend_file=" . escapeshellarg("$tmp/doublure.php")
     . " -S 127.0.0.1:$port -t " . escapeshellarg(dirname(__DIR__, 3)) . ' > ' . escapeshellarg($journalSrv) . ' 2>&1 & echo $!'));
register_shutdown_function(function () use ($pidSrv) { if ($pidSrv > 0) @exec("kill $pidSrv 2>/dev/null"); });
$jarre = "$tmp/cookies.txt";
$httpBrut = function (string $q, array|string|null $post = null) use ($port, $jarre): array {
    $ch = curl_init("http://127.0.0.1:$port/trooper/" . $q);
    $h = [];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEFILE => $jarre, CURLOPT_COOKIEJAR => $jarre,
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$h) { if (str_contains($l, ':')) { [$k, $v] = explode(':', $l, 2); $h[strtolower(trim($k))] = trim($v); } return strlen($l); }]);
    if ($post !== null) curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post]);
    $b = curl_exec($ch);
    $r = ['code' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'h' => $h, 'body' => (string) $b];
    curl_close($ch);
    return $r;
};
// Avant chaque requête, le cockpit doublé du serveur reçoit les réponses du moment.
$http = function (string $q, array|string|null $post = null) use ($httpBrut, &$reponses, $tmp): array {
    file_put_contents("$tmp/cockpit.json", json_encode($reponses), LOCK_EX);
    return $httpBrut($q, $post);
};
$appelsSrv = fn() => json_decode((string) @file_get_contents("$tmp/appels.json"), true) ?: [];
$csrf = fn(string $html) => preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $x) ? $x[1] : '';
for ($i = 0; $i < 50 && $httpBrut('?p=connexion')['code'] === 0; $i++) usleep(100000);
$ouvrirSession = function (string $email) use ($pdo, $http, $csrf, $jarre) {
    @unlink($jarre);
    $j = wsm_ai_jeton_creer($pdo, $email, 'connexion', '', 30);
    return $http('?p=lien', ['_csrf' => $csrf($http('?p=lien&j=' . $j)['body']), 'j' => $j]);
};
$propre = fn(string $b) => !str_contains($b, "\u{2014}") && !str_contains($b, 'Warning') && !str_contains($b, 'Fatal error');

$ouvrirSession('franchise@exemple.test');
$h = $http('?p=bureaux');
ok('franchisé : 200, un seul bouton jaune, propre', $h['code'] === 200 && substr_count($h['body'], 'btn primaire') === 1 && $propre($h['body']), [$h['code'], substr_count($h['body'], 'btn primaire'), substr((string) @file_get_contents($journalSrv), -400)]);
ok('franchisé : onglet Bureaux courant, badge 1', str_contains($h['body'], 'aria-current="page">Bureaux') && str_contains($h['body'], 'class="pastille">1<'));
ok('franchisé : son lead, pas celui de Namur ni le lead à relier', str_contains($h['body'], 'Cabinet Lenoir') && !str_contains($h['body'], 'Studio Pixelle') && !str_contains($h['body'], 'Atelier Vasseur'));
ok('franchisé : le lien du dashboard', str_contains($h['body'], 'https://cockpit.exemple.test/dashboard/?shop=b2&amp;vue=bureaux'));
$n0 = count($appelsSrv());
ok('franchisé : demande d\'un autre magasin introuvable, aucun appel', $http('?p=bureau&source=questionnaire&id=7')['code'] === 404 && count($appelsSrv()) === $n0);
$x = $http('?p=bureaux&magasin=' . $magNamur);
ok('franchisé : le magasin d\'un autre forcé dans l\'adresse, rien de lui', $x['code'] === 200 && !str_contains($x['body'], 'Studio Pixelle') && str_contains($x['body'], 'Cabinet Lenoir'));
// Hors zone (R7 amendée) : un petit bloc à lire, « Ouvrir » sans action ; le détail sans bouton jaune.
ok('franchisé : Hors zone, à lire, avec Ouvrir', str_contains($h['body'], 'id="hors-zone"') && str_contains($h['body'], 'Imprimerie Hautot')
    && str_contains($h['body'], 'source=questionnaire&amp;id=8'));
$hz = $http('?p=bureau&source=questionnaire&id=8');
ok('hors zone : le détail, à lire seulement, aucun bouton jaune', $hz['code'] === 200 && substr_count($hz['body'], 'btn primaire') === 0 && str_contains($hz['body'], 'Imprimerie Hautot')
    && str_contains($hz['body'], htmlspecialchars("Hors de la zone du magasin\u{A0}: cette demande se lit seulement, il n'y a rien à faire.", ENT_QUOTES))
    && !str_contains($hz['body'], 'Faire l&#039;onboarding') && str_contains($hz['body'], '› Hors zone ›') && $propre($hz['body']), [$hz['code'], substr_count($hz['body'], 'btn primaire')]);
$d = $http('?p=bureau&source=meta&id=102');
ok('franchisé : le détail, lu en direct, un seul jaune', $d['code'] === 200 && str_contains($d['body'], 'Jeanne Lenoir') && str_contains($d['body'], "Que faire\u{A0}?") && substr_count($d['body'], 'btn primaire') === 1 && str_contains($d['body'], 'Ouvrir dans TF Buddy') && $propre($d['body']),
    [$d['code'], substr_count($d['body'], 'btn primaire'), substr((string) @file_get_contents($journalSrv), -400)]);
ok('franchisé : pas de formulaire Relier', !str_contains($d['body'], 'name="relier"'));
$n0 = count($appelsSrv());
$r = $http('?p=bureau&source=meta&id=101', ['_csrf' => $csrf($d['body']), 'relier' => '1', 'magasin' => (string) $magWavre]);
ok('franchisé : Relier posté à la main, refusé, aucun PUT', $r['code'] >= 400 && count($appelsSrv()) === $n0, [$r['code'], count($appelsSrv()) - $n0]);
ok('franchisé : pas de carte Cockpit dans Connexions', !str_contains($http('?p=connexions')['body'], 'Cockpit du réseau'));
$ouvrirSession('boulangerie@exemple.test');
$s = $http('?p=bureaux');
ok('siège : À relier, motif du cockpit, un seul jaune', str_contains($s['body'], 'aucun magasin pour le code postal 1410') && substr_count($s['body'], 'btn primaire') <= 1 && $propre($s['body']), [$s['code'], substr((string) @file_get_contents($journalSrv), -400)]);
// 12/12/2026 (revue finale) : sous À relier et Par magasin, les demandes des magasins du siège (Namur), par défaut.
ok('siège : ses magasins par défaut (Namur), pas Wavre', str_contains($s['body'], 'Studio Pixelle') && !str_contains($s['body'], 'Cabinet Lenoir') && str_contains($s['body'], 'id="a-traiter"'));
ok('siège : badge 2 (un lead à relier, une demande à Namur)', str_contains($s['body'], 'class="pastille">2<'));
ok('siège : chaque magasin du tableau mène à ses demandes', str_contains($s['body'], 'href="./?p=bureaux&amp;magasin=' . $magWavre . '#a-traiter"')
    && str_contains($s['body'], 'href="./?p=bureaux&amp;magasin=' . $magNamur . '#a-traiter"'));
ok('siège : le filtre, ses magasins et tous ceux de la marque', str_contains($s['body'], 'name="magasin"') && str_contains($s['body'], '>Mes magasins</option>')
    && str_contains($s['body'], '<option value="' . $magWavre . '">Wavre</option>'));
$sw = $http('?p=bureaux&magasin=' . $magWavre);
ok('siège : le magasin de Wavre choisi, ses demandes et son hors zone, un seul jaune au plus', $sw['code'] === 200 && str_contains($sw['body'], 'Cabinet Lenoir') && !str_contains($sw['body'], 'Studio Pixelle')
    && str_contains($sw['body'], 'Imprimerie Hautot') && str_contains($sw['body'], '<option value="' . $magWavre . '" selected>Wavre</option>')
    && substr_count($sw['body'], 'btn primaire') <= 1 && $propre($sw['body']));
$sd = $http('?p=bureau&source=meta&id=102');
ok('siège : ouvre la demande d\'un magasin de la marque, lue en direct, un seul jaune', $sd['code'] === 200 && str_contains($sd['body'], 'Jeanne Lenoir')
    && substr_count($sd['body'], 'btn primaire') === 1 && str_contains($sd['body'], '>Ouvrir le dashboard<') && str_contains($sd['body'], 'l&#039;ERP du magasin')
    && !str_contains($sd['body'], 'votre ERP') && str_contains($sd['body'], 'href="./?p=bureaux&amp;magasin=' . $magWavre . '"') && $propre($sd['body']), $sd['code']);
ok('siège : la demande d\'un de ses magasins, l\'onboarding', str_contains($q7 = $http('?p=bureau&source=questionnaire&id=7')['body'], 'Faire l&#039;onboarding dans le dashboard') && str_contains($q7, 'Elle attend votre validation.'));
$f = $http('?p=bureau&source=meta&id=101')['body'];
ok('siège : Relier, la suggestion', str_contains($f, 'Relier à Wavre') && str_contains($f, '(suggéré)') && substr_count($f, 'btn primaire') === 1 && $propre($f));
ok('siège : Relier, Troop dit le motif du cockpit', str_contains($f, "Le cockpit n'a pas pu attribuer ce lead\u{A0}: aucun magasin pour le code postal 1410.")
    && str_contains($f, 'Le plus proche du code postal <b>1410</b> est <b>Wavre</b>'));
$r = $http('?p=bureau&source=meta&id=101', ['_csrf' => $csrf($f), 'relier' => '1', 'magasin' => (string) $magWavre]);
ok('siège : Relier, 303 puis confirmation', $r['code'] === 303 && str_contains($http('?p=bureau&source=meta&id=101')['body'], 'flash ok'), $r['code']);
$puts = array_values(array_filter($appelsSrv(), fn($a) => $a[0] === 'PUT'));
ok('siège : un seul PUT, vers 101, corps {shopId}', count($puts) === 1 && $puts[0][1] === "$base/trooper/bureaux/meta/101" && json_decode((string) $puts[0][2], true) === ['shopId' => 'b2'], $puts);
$c = $http('?p=connexions&bureaux=1');
ok('siège : Connexions, la carte et la correspondance', str_contains($c['body'], 'Cockpit du réseau') && str_contains($c['body'], '••••') && !str_contains($c['body'], str_repeat('k', 40))
    && substr_count($c['body'], 'btn primaire') === 1 && $propre($c['body']), [$c['code'], substr((string) @file_get_contents($journalSrv), -400)]);
// Le formulaire du jeton : Entrée enregistre (le premier bouton du formulaire est « Remplacer »), Tester a son propre formulaire.
$formJeton = preg_match('#<form method="post">(?:(?!</form>).)*name="jeton"(?:(?!</form>).)*</form>#su', $c['body'], $x) ? $x[0] : '';
$premier = preg_match('/<button(?![^>]*\sform=)[^>]*>/u', $formJeton, $y) ? $y[0] : '';
ok('jeton : le premier bouton du formulaire enregistre, Tester à part', str_contains($premier, 'name="bx_enregistrer"') && str_contains($formJeton, 'form="bx-test"')
    && str_contains($c['body'], '<form id="bx-test" method="post">'), $premier);
$secretAvant = (string) $pdo->query("SELECT secret FROM wsm_ai_bureaux_cockpit")->fetchColumn();
$r = $http('?p=connexions&bureaux=1', ['_csrf' => $csrf($c['body']), 'bx_enregistrer' => '1', 'base_url' => $base, 'jeton' => '']);
$apres = $http('?p=connexions&bureaux=1')['body'];
ok('jeton : Remplacer sans jeton, « Saisissez le nouveau jeton. », pas de succès, rien ne change', $r['code'] === 303 && str_contains($apres, 'flash err')
    && str_contains($apres, 'Saisissez le nouveau jeton.') && !str_contains($apres, 'Connexion enregistrée.')
    && (string) $pdo->query("SELECT secret FROM wsm_ai_bureaux_cockpit")->fetchColumn() === $secretAvant, $r['code']);
$reponses['GET /stores'] = [200, json_encode([['id' => 'a1', 'name' => 'Fournil Namur'], ['id' => 'b2', 'name' => 'Fournil Wavre']])];
$n0 = count($appelsSrv());
$r = $http('?p=connexions&bureaux=1', ['_csrf' => $csrf($apres), 'bx_tester' => '1']);
$l = $appelsSrv();
ok('jeton : Tester, par son formulaire, un seul GET /stores', $r['code'] === 303 && count($l) === $n0 + 1 && end($l)[0] === 'GET' && end($l)[1] === "$base/stores", $r['code']);
ok('siège : Connexions, la carte résumée dans la liste', str_contains($http('?p=connexions')['body'], 'Cockpit du réseau'));
// R2 : le cockpit a envoyé 101 chez Wavre ; un nouveau lead 105 arrive sans code postal.
$liste['leads'][0] = array_merge($liste['leads'][0], ['shopId' => 'b2', 'magasin' => 'Fournil Wavre', 'etat' => 'envoye', 'motif' => '', 'statut' => 'nouveau', 'envoye' => '2026-12-12 10:40:00']);
$liste['leads'][] = ['source' => 'meta', 'id' => 105, 'shopId' => null, 'magasin' => null, 'entreprise' => 'Agence Delmotte', 'cp' => '', 'etat' => 'a_attribuer',
    'motif' => 'pas de code postal dans les réponses', 'statut' => '', 'recu' => '2026-12-12 11:00:00', 'envoye' => null, 'vu' => null, 'contacte' => null, 'connecte' => null, 'retard' => null, 'lien' => null];
$reponses['GET /trooper/bureaux?jours=60'] = [200, json_encode($liste)];
wsm_ai_bureaux_relire($pdo, $marqueId);
// Forme au singulier (tn) : « 1 lead à relier à un magasin ».
ok('accueil : la ligne À faire du siège', str_contains($a = $http('?p=accueil')['body'], '1 lead à relier à un magasin') && $propre($a));
$b105 = $http('?p=bureau&source=meta&id=105')['body'];
// Un autre motif : Troop ne dit pas « pas de magasin pour le code postal », il dit le motif du cockpit.
$pdo->exec("UPDATE wsm_ai_bureaux SET cp = '1342', motif = 'formulaire sans magasin' WHERE ext_id = '105'");
$b106 = $http('?p=bureau&source=meta&id=105')['body'];
ok('relier : un autre motif, Troop dit seulement ce qui est vrai', str_contains($b106, "Le cockpit n'a pas pu attribuer ce lead\u{A0}: formulaire sans magasin.")
    && !str_contains($b106, 'pas de magasin pour le code postal') && str_contains($b106, '(suggéré)'));
$pdo->exec("UPDATE wsm_ai_bureaux SET cp = '', motif = 'pas de code postal dans les réponses' WHERE ext_id = '105'");
ok('accueil : la ligne À faire du siège pour Namur', str_contains($a, '1 demande de bureau à traiter'));
ok('relier sans code postal : aucune suggestion, le bouton dit « Relier »', !preg_match('/<button[^>]*>Relier à /u', $b105) && !str_contains($b105, '(suggéré)') && str_contains($b105, '>Relier</button>') && !str_contains($b105, ' selected'));
$ouvrirSession('franchise@exemple.test');
ok('accueil : la ligne À faire du franchisé', str_contains($http('?p=accueil')['body'], '2 demandes de bureau à traiter'));
$ouvrirSession('boulangerie@exemple.test');
$reponses['GET /trooper/bureaux?jours=60'] = [500, ''];
wsm_ai_bureaux_relire($pdo, $marqueId);
ok('accueil : connexion à rétablir', str_contains($http('?p=accueil')['body'], "Connexion à rétablir\u{A0}: Cockpit du réseau"));
// Un administrateur du siège sans le poste Commercial est prévenu lui aussi (comme toute connexion).
$poste = $pdo->query("SELECT * FROM wsm_ai_postes WHERE id = " . (int) $posteId)->fetch(PDO::FETCH_ASSOC);
$pdo->exec("DELETE FROM wsm_ai_postes WHERE id = " . (int) $posteId);
$a = $http('?p=accueil');
ok('accueil : connexion à rétablir, même sans le poste Commercial', !wsm_ai_cat_peut($pdo, $siege, $adminSiege) && $a['code'] === 200
    && str_contains($a['body'], "Connexion à rétablir\u{A0}: Cockpit du réseau") && !str_contains($a['body'], 'à relier à un magasin') && $propre($a['body']), $a['code']);
$pdo->prepare("INSERT INTO wsm_ai_postes (" . implode(', ', array_keys($poste)) . ") VALUES (" . implode(', ', array_fill(0, count($poste), '?')) . ")")->execute(array_values($poste));
ok('le poste Commercial du siège est remis', wsm_ai_cat_peut($pdo, $siege, $adminSiege));
ok('liste : lu il y a, en orange', str_contains($http('?p=bureaux')['body'], 'class="lu retard"'));
ok('le jeton n\'est sur aucune page ni dans les appels journalisés', !str_contains((string) @file_get_contents("$tmp/appels.json"), $jeton) && !str_contains((string) @file_get_contents($journalSrv), $jeton));
unset($reponses['GET /trooper/bureaux/meta/102']);
$ouvrirSession('franchise@exemple.test');
ok('détail : cockpit muet, la ligne légère et le message', str_contains($x = $http('?p=bureau&source=meta&id=102')['body'], htmlspecialchars("Le cockpit ne répond pas\u{A0}: les coordonnées ne sont pas lisibles pour l'instant.", ENT_QUOTES)) && str_contains($x, 'Cabinet Lenoir'));

// Item 5 (12/12/2026) : Relier au bout du formulaire, l'envoi dans l'ERP n'a pas abouti, la page le dit calmement (info, pas ok).
$ouvrirSession('boulangerie@exemple.test');
$reponses['PUT /trooper/bureaux/meta/105'] = [200, json_encode(['ok' => true, 'envoi' => ['ok' => false, 'motif' => "l'ERP a refusé <le lead>"]])];
$p105 = $http('?p=bureau&source=meta&id=105')['body'];
$r = $http('?p=bureau&source=meta&id=105', ['_csrf' => $csrf($p105), 'relier' => '1', 'magasin' => (string) $magWavre]);
$apres = $http('?p=bureaux')['body'];
ok('relier, envoi non abouti : 303, message calme (info), motif échappé, pas de succès', $r['code'] === 303 && str_contains($apres, 'class="flash info"')
    && str_contains($apres, htmlspecialchars("Relié à Wavre, mais l'envoi dans son ERP n'a pas abouti\u{A0}: renvoyez-le depuis le cockpit. Le cockpit dit\u{A0}: «\u{A0}l'ERP a refusé <le lead>\u{A0}».", ENT_QUOTES))
    && !str_contains($apres, '<le lead>') && !str_contains($apres, 'flash ok') && $propre($apres), $r['code']);

echo "\n$pass ok, $fail ko\n";
exit($fail ? 1 : 0);
