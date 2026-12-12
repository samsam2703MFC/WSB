<?php
// ============================================================================
//  semer.php, la base des captures des bureaux (lot 2, 12/12/2026) : la marque
//  Fournil Mercier (le siège, Namur et Louvain-la-Neuve), un franchisé (Wavre
//  et Rixensart), la connexion « Cockpit du réseau », la correspondance des
//  quatre magasins et la liste légère du cockpit, écrite directement dans
//  wsm_ai_bureaux : aucun appel réseau.
//
//  Le détail d'une demande est lu en direct : php -S le reçoit d'une doublure
//  (DOSSIER/doublure.php, posée par auto_prepend_file) qui répond depuis
//  DOSSIER/cockpit.json. La doublure ne vit que dans DOSSIER, jamais dans le
//  code de production.
//
//  php semer.php DOSSIER                 sème la base, écrit le JSON des ids
//  php semer.php DOSSIER --jeton E       un lien de connexion neuf pour E
//  php semer.php DOSSIER --remettre      le lead 2044 redevient « à relier »
//                                        (avant chaque capture « relié »)
//  Les dates sont relatives à maintenant : « reçue hier », « il y a 6 min ».
// ============================================================================
declare(strict_types=1);
$dir = $argv[1] ?? '';
if ($dir === '' || !is_dir($dir)) { fwrite(STDERR, "usage : php semer.php DOSSIER [--jeton EMAIL | --remettre]\n"); exit(2); }
@mkdir("$dir/media", 0775, true);
putenv("WSM_SQLITE_PATH=$dir/base.sqlite");
putenv('WSM_DB_ENGINE=sqlite');
putenv("WSM_MEDIA_DIR=$dir/media");
putenv("WSM_DATA_DIR=$dir");
$api = dirname(__DIR__, 2) . '/generique/backoffice/php-api';
foreach (['db', 'delivery', 'auth', 'katalog', 'shop', 'mail', 'agenci', 'funkcje'] as $f) require_once "$api/$f.php";
wsm_config_overlay(['shop_url' => 'https://trooper.test/shop', 'anthropic_api_key' => '']);
$pdo = wsm_bootstrap();
wsm_mail_transport(fn(array $m) => [true, '']);
wsm_ai_pret($pdo);
if (($argv[2] ?? '') === '--jeton') { echo wsm_ai_jeton_creer($pdo, (string) ($argv[3] ?? ''), 'connexion', '', 60); exit(0); }
if (($argv[2] ?? '') === '--remettre') {
    $pdo->prepare("UPDATE wsm_ai_bureaux SET shop = '', magasin_cockpit = '', etat = 'a_attribuer', motif = ? WHERE source = 'meta' AND ext_id = '2044'")
        ->execute(['aucun magasin pour le code postal 1410']);
    exit(0);
}

$kBase = dirname(__DIR__, 2) . '/webshops/trooper-agents/katalog';
wsm_katalog_import($pdo, json_decode((string) file_get_contents("$kBase/katalog.json"), true), $kBase);
wsm_funkcja_zapisz($pdo, 'agenci', true, 'captures');

// Le siège (propriétaire de la marque) et le franchisé de Wavre, chacun avec son assistant Commercial.
$sid = wsm_ai_firma_creer($pdo, 'Fournil Mercier', 'siege@fournil.test', 'essai', 'Sophie Mercier');
$siege = wsm_ai_firma($pdo, $sid);
$admin = wsm_ai_membre($pdo, $sid, 'siege@fournil.test');
$mid = (int) $siege['marque_id'];
$pdo->prepare("UPDATE wsm_ai_marques SET nom = ? WHERE id = ?")->execute(['Fournil Mercier', $mid]);
wsm_ai_marque_proprietaire_definir($pdo, $mid, $sid, 'captures');
wsm_ai_poste_assurer($pdo, $sid, 'commercial', 'essai', 60);
$fid = wsm_ai_firma_creer($pdo, 'Fournil Mercier Wavre', 'wavre@fournil.test', 'essai', 'Julie Lambert', 'fr', $mid);
wsm_ai_poste_assurer($pdo, $fid, 'commercial', 'essai', 60);
// L'essai en cours et l'assistant actif (l'en-tête dit « Actif », comme la maquette).
$pdo->prepare("UPDATE wsm_ai_firmy SET essai_fin = ? WHERE id IN (?, ?)")->execute([date('Y-m-d H:i:s', time() + 30 * 86400), $sid, $fid]);
$pdo->prepare("UPDATE wsm_ai_postes SET statut = 'actif' WHERE firma_id IN (?, ?) AND agent_kod = 'commercial'")->execute([$sid, $fid]);
$siege = wsm_ai_firma($pdo, $sid);

// Les quatre magasins : Namur et Louvain-la-Neuve au siège, Wavre et Rixensart au franchisé.
$mags = [];
foreach ([['Namur', '5000', $sid, 'nam'], ['Wavre', '1300', $fid, 'wav'], ['Rixensart', '1330', $fid, 'rix'], ['Louvain-la-Neuve', '1348', $sid, 'lln']] as [$nom, $cp, $qui, $shop]) {
    [$ok, $msg, $id] = wsm_ai_magasin_enregistrer($pdo, $siege, $admin, ['nom' => $nom, 'code_postal' => $cp, 'firma_id' => (string) $qui]);
    if (!$ok) { fwrite(STDERR, "magasin $nom : $msg\n"); exit(1); }
    $mags[$id] = $shop;
}

// La connexion (le jeton chiffré, jamais réaffiché) puis la correspondance.
$base = 'https://cockpit.fournil-mercier.test/api/cockpit';
wsm_ai_api_resolveur(fn(string $h) => ['93.184.216.34']);   // le nom de test se résout sans réseau
wsm_ai_api_transport(function () { throw new RuntimeException('aucun appel au cockpit en semant'); });
[$ok, $msg] = wsm_ai_bureaux_connexion_enregistrer($pdo, $siege, $admin, $base, str_repeat('c', 36) . 'k7Qz');
if (!$ok) { fwrite(STDERR, "connexion : $msg\n"); exit(1); }
[$ok, $msg] = wsm_ai_bureaux_correspondance_enregistrer($pdo, $siege, $admin, $mags);
if (!$ok) { fwrite(STDERR, "correspondance : $msg\n"); exit(1); }

// La dernière relève : il y a 6 minutes, la prochaine dans 9 ; les trois dernières lectures.
$now = time();
$d = fn(int $s): string => date('Y-m-d H:i:s', $now - $s);
$H = 3600; $J = 86400;
$lect = [['at' => $d(36 * 60), 'ok' => false, 'n' => 0, 'msg' => 'Le cockpit a répondu 503.', 'rel' => true],
         ['at' => $d(21 * 60), 'ok' => true, 'n' => 16, 'msg' => '', 'rel' => true],
         ['at' => $d(6 * 60), 'ok' => true, 'n' => 18, 'msg' => '', 'rel' => true]];
$pdo->prepare("UPDATE wsm_ai_bureaux_cockpit SET statut = 'ok', lu_at = ?, lu_msg = ?, prochain_at = ?, lectures_json = ? WHERE marque_id = ?")
    ->execute([$d(6 * 60), '18 demandes lues.', date('Y-m-d H:i:s', $now + 9 * 60), json_encode($lect, JSON_UNESCAPED_UNICODE), $mid]);

// La liste légère du cockpit (aucune coordonnée) : [source, id, shop, magasin du cockpit, entreprise, cp, etat, motif, statut, dates…, lien].
$noms = ['nam' => 'Fournil Namur', 'wav' => 'Fournil Wavre', 'rix' => 'Fournil Rixensart', 'lln' => 'Fournil LLN'];
$tf = fn(string $id) => 'https://tfbuddy.fournil-mercier.test/leads/' . $id;
$lignes = [
    // Le franchisé : à traiter
    ['meta', '2041', 'wav', 'Assurances Delcour', '1300', 'envoye', '', 'nouveau', ['recu' => 26 * $H + 60, 'envoye' => 26 * $H, 'retard' => 2 * $H], $tf('2041')],
    ['questionnaire', '318', 'wav', 'Studio Pixelle', '1310', '', '', 'a_valider', ['recu' => 90 * 60], ''],
    // Le franchisé : en cours
    ['meta', '2017', 'rix', 'Cabinet Verhaegen', '1330', 'envoye', '', 'bureau_cree', ['recu' => 7 * $J, 'envoye' => 7 * $J, 'vu' => 6 * $J, 'contacte' => 5 * $J, 'traite' => 3 * $J], $tf('2017')],
    ['meta', '2009', 'wav', 'Coworking La Verrière', '1300', 'envoye', '', 'contacte', ['recu' => 5 * $J, 'envoye' => 5 * $J, 'vu' => 5 * $J, 'contacte' => 4 * $J], $tf('2009')],
    ['questionnaire', '305', 'wav', 'Bureau d\'études Moreau', '1300', '', '', 'cree', ['recu' => 6 * $J, 'traite' => 2 * $J], ''],
    // Le franchisé : en ligne (30 jours)
    ['meta', '1987', 'wav', 'Agence Lumen', '1300', 'envoye', '', 'bureau_connecte', ['recu' => 16 * $J, 'envoye' => 16 * $J, 'vu' => 16 * $J, 'contacte' => 14 * $J, 'traite' => 12 * $J, 'connecte' => 10 * $J], $tf('1987')],
    ['questionnaire', '290', 'rix', 'Notaires Dumont et Lebrun', '1330', '', '', 'rejoint', ['recu' => 28 * $J, 'traite' => 24 * $J], ''],
    // Le franchisé : hors zone (une adresse à Liège, loin de Wavre), à lire seulement (12/12/2026, revue finale)
    ['questionnaire', '321', 'wav', 'Imprimerie Hautot', '4000', '', '', 'hors_zone', ['recu' => 3 * $J], ''],
    // Le siège : à relier (le cockpit n'a pas su attribuer)
    ['meta', '2044', '', 'Clinique vétérinaire Saint-Roch', '1410', 'a_attribuer', 'aucun magasin pour le code postal 1410', '', ['recu' => 22 * $H], ''],
    ['meta', '2047', '', 'Groupe Hennaux', '1440', 'a_attribuer', 'aucun magasin pour le code postal 1440', '', ['recu' => 2 * $H], ''],
    ['meta', '2036', '', 'Bureau Vanbel', '', 'a_attribuer', 'pas de code postal dans les réponses', '', ['recu' => 2 * $J], ''],
    // Namur et Louvain-la-Neuve (le tableau du siège)
    ['meta', '2045', 'lln', 'Cabinet Renard', '1348', 'envoye', '', 'nouveau', ['recu' => 3 * $H, 'envoye' => 3 * $H, 'retard' => $H], $tf('2045')],
    ['meta', '2046', 'lln', 'Quanta Labs', '1348', 'envoye', '', 'nouveau', ['recu' => 50 * 60, 'envoye' => 50 * 60, 'retard' => -$H], $tf('2046')],
    ['meta', '2030', 'nam', 'Fiduciaire Collard', '5000', 'envoye', '', 'contacte', ['recu' => 4 * $J, 'envoye' => 4 * $J, 'vu' => 4 * $J, 'contacte' => 3 * $J], $tf('2030')],
    ['questionnaire', '300', 'nam', 'Agence Delvaux', '5000', '', '', 'rejoint', ['recu' => 12 * $J, 'traite' => 8 * $J], ''],
    ['meta', '2001', 'nam', 'Studio Hublot', '5100', 'envoye', '', 'bureau_connecte', ['recu' => 20 * $J, 'envoye' => 20 * $J, 'vu' => 20 * $J, 'contacte' => 19 * $J, 'traite' => 17 * $J, 'connecte' => 15 * $J], $tf('2001')],
];
$ins = $pdo->prepare("INSERT INTO wsm_ai_bureaux (marque_id, source, ext_id, shop, magasin_cockpit, entreprise, cp, etat, motif, statut,
    recu_at, envoye_at, vu_at, contacte_at, connecte_at, traite_at, retard_at, lien, lu_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
foreach ($lignes as [$src, $id, $shop, $ent, $cp, $etat, $motif, $statut, $t, $lien]) {
    $at = fn(string $k) => isset($t[$k]) ? $d($t[$k]) : null;
    $ins->execute([$mid, $src, $id, $shop, $shop !== '' ? $noms[$shop] : '', $ent, $cp, $etat, $motif, $statut,
        $at('recu'), $at('envoye'), $at('vu'), $at('contacte'), $at('connecte'), $at('traite'), $at('retard'), $lien, $d(6 * 60)]);
}

// Ce que le cockpit répond en direct (le détail d'une demande, Relier) : lu par la doublure.
$cockpit = [
    'GET /trooper/bureaux/meta/2041' => [200, json_encode(['lead' => ['id' => 2041, 'contact' => 'Anne Delcour', 'email' => 'a.delcour@exemple.be', 'telephone' => '010 00 00 12',
        'form' => 'Lunch au bureau, FR', 'campagne' => 'Bureaux, hiver 2027', 'smsRelances' => 1],
        'reponses' => [['question' => 'Combien de personnes ?', 'reponse' => '40'], ['question' => 'Votre demande', 'reponse' => 'Petits-déjeuners le mardi et le jeudi, dès janvier.']]], JSON_UNESCAPED_UNICODE)],
    'GET /trooper/bureaux/meta/2044' => [200, json_encode(['lead' => ['id' => 2044, 'contact' => 'Dr Claire Wauters', 'form' => 'Lunch au bureau, FR'],
        'reponses' => [['question' => 'Combien de personnes ?', 'reponse' => '15']]], JSON_UNESCAPED_UNICODE)],
    'GET /trooper/bureaux/questionnaire/318' => [200, json_encode(['demande' => ['id' => 318, 'personne' => 'Inès Martin', 'fonction' => 'office manager', 'email' => 'ines@pixelle.test',
        'tel' => '010 00 00 34', 'adresse' => 'Rue Exemple 3', 'ville' => 'La Hulpe', 'personnes' => '12', 'jours' => ['mardi', 'jeudi'], 'remarque' => 'Un plateau le jeudi midi.']], JSON_UNESCAPED_UNICODE)],
    'GET /trooper/bureaux/questionnaire/321' => [200, json_encode(['demande' => ['id' => 321, 'personne' => 'Marc Hautot', 'fonction' => 'gérant', 'email' => 'marc@hautot.test',
        'tel' => '04 000 00 56', 'adresse' => 'Rue Exemple 8', 'ville' => 'Liège', 'personnes' => '25', 'jours' => ['lundi', 'mercredi'], 'remarque' => 'Des sandwichs pour l\'équipe le lundi.']], JSON_UNESCAPED_UNICODE)],
    // Relier : le cockpit relie et rend le résultat de l'envoi dans l'ERP du magasin.
    'PUT /trooper/bureaux/meta/2044' => [200, '{"ok":true,"envoi":{"ok":true}}'],
];
file_put_contents("$dir/cockpit.json", json_encode($cockpit, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
file_put_contents("$dir/doublure.php", '<?php
// La doublure du cockpit pour les captures (12/12/2026) : jamais dans le code de production.
require_once ' . var_export("$api/agenci_api.php", true) . ';
wsm_ai_api_resolveur(fn(string $h) => ["93.184.216.34"]);
wsm_ai_api_transport(function (string $m, string $url, array $h, ?string $body, string $ip, ?int $max) {
    $base = ' . var_export($base, true) . ';
    $chemin = str_starts_with($url, $base) ? substr($url, strlen($base)) : $url;
    $rep = json_decode((string) @file_get_contents(' . var_export("$dir/cockpit.json", true) . '), true) ?: [];
    $r = $rep[$m . " " . $chemin] ?? [404, ""];
    return [$r[0], $r[1], "", []];
});
');
echo json_encode(['siege' => 'siege@fournil.test', 'franchise' => 'wavre@fournil.test', 'meta' => '2041', 'relier' => '2044', 'questionnaire' => '318', 'horszone' => '321']), "\n";
