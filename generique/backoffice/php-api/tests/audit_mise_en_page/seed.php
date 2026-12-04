<?php
// ============================================================================
//  seed.php, les données de l'audit de mise en page (Trooper).
//
//  Reprend les gestes des tests e2e_agenci.php, e2e_marques.php et
//  e2e_import_charte.php (mêmes fonctions, mêmes adresses de test) pour
//  remplir une base SQLite temporaire avec de quoi afficher CHAQUE état :
//  un propriétaire de marque (tâches à valider, agents, magasins, médias,
//  charte, proposition de charte d'exemple), un franchisé, un simple
//  collaborateur, un compte de console.
//
//  Usage :
//    php seed.php init  <dossier>            crée la base, imprime le JSON des comptes
//    php seed.php jeton <dossier> <email>    imprime un jeton de connexion neuf
//    php seed.php tels  <dossier>            pose un portable à chaque compte de l'audit (l'audit entre par SMS ; les e2e partent de comptes sans numéro)
//    php seed.php vider <dossier>            efface les freins d'envoi de SMS (l'audit ouvre bien plus de sessions qu'un humain)
//  Aucune écriture hors de <dossier>.
// ============================================================================
declare(strict_types=1);

$mode = $argv[1] ?? '';
$tmp  = rtrim((string) ($argv[2] ?? ''), '/');
if (!in_array($mode, ['init', 'jeton', 'vider', 'tels'], true) || $tmp === '') { fwrite(STDERR, "usage: php seed.php init|jeton <dossier> [email]\n"); exit(2); }
@mkdir("$tmp/media", 0775, true);
putenv("WSM_SQLITE_PATH=$tmp/base.sqlite");
putenv('WSM_DB_ENGINE=sqlite');
putenv("WSM_MEDIA_DIR=$tmp/media");
putenv("WSM_DATA_DIR=$tmp");
putenv('WSM_DESIGN_SYSTEM=trooper-agents');

$racine = dirname(__DIR__, 5);   // tests/audit_mise_en_page -> racine du dépôt
$api = "$racine/generique/backoffice/php-api";
require_once "$api/db.php";
require_once "$api/delivery.php";
require_once "$api/auth.php";
require_once "$api/katalog.php";
require_once "$api/shop.php";
require_once "$api/mail.php";
require_once "$api/agenci.php";
wsm_config_overlay(['shop_url' => 'http://127.0.0.1/shop', 'anthropic_api_key' => '']);
$pdo = wsm_bootstrap();
$mails = [];
wsm_mail_transport(function (array $m) use (&$mails) { $mails[] = $m; return [true, '']; });
wsm_ai_pret($pdo);

if ($mode === 'tels') {
    foreach (['proprio@atelier.test' => '+48600000001', 'franchise@atelier.test' => '+48600000002', 'membre@atelier.test' => '+48600000003', 'independant@atelier.test' => '+48600000004'] as $e => $t) wsm_ai_tel_poser_email($pdo, $e, $t);
    exit(0);
}
if ($mode === 'vider') {
    $pdo->exec('DELETE FROM wsm_ai_sms_freins');
    exit(0);
}
if ($mode === 'jeton') {
    echo wsm_ai_jeton_creer($pdo, (string) ($argv[3] ?? ''), 'connexion', '', 60), "\n";
    exit(0);
}

// ---- catalogue, fonction, langues -------------------------------------------
$base = "$racine/webshops/trooper-agents/katalog";
$k = json_decode((string) file_get_contents("$base/katalog.json"), true);
$b = wsm_katalog_import($pdo, $k, $base);
if (empty($b['ok'])) { fwrite(STDERR, json_encode($b) . "\n"); exit(1); }
require_once "$api/funkcje.php";
wsm_funkcja_zapisz($pdo, 'agenci', true, 'audit');
// La vitrine en pl, fr, en, nl (publiées comme le fait la console Języki).
if (is_file("$api/i18n.php")) {
    require_once "$api/i18n.php";
    $ins = $pdo->prepare("INSERT OR REPLACE INTO wsm_langs (code, published, sort_order) VALUES (?, 1, ?)");
    foreach (['pl', 'fr', 'en', 'nl'] as $i => $l) { try { $ins->execute([$l, $i]); } catch (Throwable $e) {} }
}

// ---- console -----------------------------------------------------------------
// Un compte par largeur : la console ne garde qu'une session ouverte par compte, et l'audit en ouvre quatre à la fois.
foreach ([1440, 1024, 768, 390] as $w) wsm_set_password($pdo, "audit$w@konsola.test", 'Audyt-Ukladu-2026!', WSM_ROLE_ADMIN, "Audyt $w");

// ---- le propriétaire de marque, avec des données -----------------------------
[$o, $msg] = wsm_ai_essai_inscrire($pdo, ['email' => 'proprio@atelier.test', 'entreprise' => 'L\'Atelier by Wrocław Południe', 'nom' => 'Anna Kowalska-Nowakowska',
    'agents' => ['commercial', 'support-client', 'acheteur'], 'accepte' => 1, 'telephone' => '+48600000001'], '127.0.0.1');
// Avec le canal SMS actif l'inscription envoie un code : la graine n'en garde ni le code ni le frein.
$pdo->exec('DELETE FROM wsm_ai_codes_sms');
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$idF = (int) $pdo->query("SELECT id FROM wsm_ai_firmy WHERE email = 'proprio@atelier.test'")->fetchColumn();
$fF = wsm_ai_firma($pdo, $idF);
$mF = wsm_ai_membre($pdo, $idF, 'proprio@atelier.test');
wsm_ai_essai_demarrer($pdo, $fF, $mF);
$fF = wsm_ai_firma($pdo, $idF);
$marqueId = (int) $fF['marque_id'];
if ($marqueId <= 0) { $marqueId = wsm_ai_marque_creer($pdo, 'L\'Atelier by', $idF, 'client'); $pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id = ?")->execute([$marqueId, $idF]); }
$pdo->prepare("UPDATE wsm_ai_marques SET nom = ? WHERE id = ?")->execute(['L\'Atelier by', $marqueId]);
$fF = wsm_ai_firma($pdo, $idF);

// Un collaborateur (simple membre), un admin.
$postesF = wsm_ai_postes($pdo, $idF);
$pc = null; foreach ($postesF as $p) if ($p['agent_kod'] === 'commercial') $pc = $p;
wsm_ai_membre_enregistrer($pdo, $fF, $mF, 'membre@atelier.test', 'Zbigniew Przybyszewski', 'collaborateur', [(int) $pc['id']], false);
wsm_ai_membre_enregistrer($pdo, $fF, $mF, 'sanstel@atelier.test', 'Ewa Bez-Telefonu', 'collaborateur', [(int) $pc['id']], false);   // sans portable : « Ajoutez votre portable »
wsm_ai_membre_enregistrer($pdo, $fF, $mF, 'admin2@atelier.test', 'Admin Deux', 'admin', [], true);
$mC = wsm_ai_membre($pdo, $idF, 'membre@atelier.test');

// Agent commercial : configuré, testé (démo), activé ; sources.
wsm_ai_poste_configurer($pdo, $fF, $mF, $pc, ['remise_max' => '10', 'signature' => 'Anna, L\'Atelier by'], 0);
[, , $sid] = wsm_ai_source_ajouter($pdo, $fF, $mF, 0, 'Tarifs 2026 des ateliers et des formations en boutique', 'tarifs', "Tarifs 2026 : atelier découverte 45 €, atelier complet 120 €, carte cadeau de 50 à 200 €. Contact jean.dupont@client.fr", 'masquer');
wsm_ai_source_ajouter($pdo, $fF, $mF, (int) $pc['id'], 'Conditions générales de vente', 'texte', str_repeat("Les réservations se font en ligne ou en boutique. Annulation gratuite 48 h avant. ", 6), 'masquer');
$pc = wsm_ai_poste($pdo, $idF, (int) $pc['id']);
[, , $tid] = wsm_ai_tache_creer($pdo, $fF, $pc, $mF, 'repondre', 'Un client demande le prix de l\'atelier complet pour un groupe de 8 personnes.', ['test' => true]);
wsm_ai_tache_executer($pdo, $tid);
$pc = wsm_ai_poste($pdo, $idF, (int) $pc['id']);
wsm_ai_poste_activer($pdo, $fF, $mF, $pc);
$pc = wsm_ai_poste($pdo, $idF, (int) $pc['id']);
[, , $tid2] = wsm_ai_tache_creer($pdo, $fF, $pc, $mC, 'repondre', 'Prix d\'une carte cadeau de 100 € avec emballage ?');
wsm_ai_tache_executer($pdo, $tid2);

// Claude simulé : deux tâches à valider (action e-mail), comme e2e_agenci.php.
wsm_config_overlay(['anthropic_api_key' => 'sk-ant-test-0000']);
$reponses = [];
wsm_ai_transport(function (array $body) use (&$reponses) { return [200, array_shift($reponses)]; });
$fin = fn(array $j) => ['model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode($j, JSON_UNESCAPED_UNICODE)]],
                        'usage' => ['input_tokens' => 3000, 'output_tokens' => 800]];
$aValider = [];
foreach ([['Réponds à la demande de devis pour un atelier d\'équipe de 12 personnes', 'Devis atelier d\'équipe, 12 personnes, samedi 14 décembre'],
          ['Relance le client qui n\'a pas confirmé sa réservation de la semaine dernière', 'Votre réservation chez L\'Atelier by']] as [$dem, $objet]) {
    $reponses[] = $fin(['resultat' => "Voici la proposition de réponse.\n\nBonjour,\nmerci pour votre demande. L'atelier complet coûte 120 € par personne ; pour un groupe de 12, nous proposons 10 % de remise.\n\nAnna", 'references' => ['S' . $sid], 'manque' => ['Disponibilités du samedi'],
        'action' => ['type' => 'email', 'destinataire' => 'client@exemple.fr', 'objet' => $objet, 'contenu' => "Bonjour,\n\nmerci pour votre demande. L'atelier complet coûte 120 € par personne ; pour un groupe de 12 personnes nous proposons une remise de 10 %, soit 1 296 € au total.\n\nBien cordialement,\nAnna, L'Atelier by"]]);
    [, , $t] = wsm_ai_tache_creer($pdo, $fF, $pc, $mF, 'repondre', $dem);
    wsm_ai_tache_executer($pdo, $t);
    $aValider[] = $t;
}
wsm_config_overlay(['anthropic_api_key' => '']);
// SMS du commercial (démonstration : SMSAPI n'est pas branché ici) : une tâche à valider, une validée (une ligne démo, une gardée).
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 1 WHERE id = ?")->execute([$idF]);
$fF = wsm_ai_firma($pdo, $idF);
$smsC = [];
foreach ([['Katarzyna Wiśniewska-Nowakowska', '+48 601 234 567', 'pl'], ['Camille Dupont', '+48 602 345 678', 'fr']] as [$nomC, $telC, $lgC]) {
    [, , $smsC[]] = wsm_ai_smsc_enregistrer($pdo, $fF, $mF, ['nom' => $nomC, 'telephone' => $telC, 'langue' => $lgC, 'magasin_id' => 0, 'source' => 'magasin', 'accord' => true, 'langue_interface' => 'fr']);
}
$sms = [];
foreach ([0, 1] as $_) {
    [, , $t] = wsm_ai_tache_creer($pdo, $fF, $pc, $mF, 'envoyer-sms', 'Relance par SMS les contacts choisis pour leur proposer un rendez-vous cette semaine.', ['contacts' => $smsC]);
    wsm_ai_tache_executer($pdo, $t);
    $sms[] = $t;
}
wsm_ai_valider($pdo, $fF, $mF, (int) $sms[1], 'approuver', '', '', [], [0]);
$pdo->prepare("UPDATE wsm_ai_firmy SET mode_demo = 0 WHERE id = ?")->execute([$idF]);
$fF = wsm_ai_firma($pdo, $idF);
wsm_ai_auto_creer($pdo, $fF, $mF, $pc, ['nom' => 'Relance hebdomadaire des devis sans réponse', 'fonction' => 'repondre', 'demande' => 'Relance poliment les devis envoyés il y a plus de 7 jours.', 'frequence' => 'hebdo', 'heure' => 9, 'jour' => 1]);

// ---- marque : franchisé, magasins, médias, charte, proposition ----------------
$idA = wsm_ai_firma_creer($pdo, 'Franczyza Gdańsk Wrzeszcz Sp. z o.o.', 'franchise@atelier.test', 'essai', 'Małgorzata Wiśniewska', 'pl');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id = ?")->execute([$marqueId, $idA]);
$fA = wsm_ai_firma($pdo, $idA); $mA = wsm_ai_membre($pdo, $idA, 'franchise@atelier.test');
foreach (wsm_ai_postes($pdo, $idA) as $p) {}
wsm_ai_poste_assurer($pdo, $idA, 'support-client', 'essai', 200);
[, , $mag1] = wsm_ai_magasin_enregistrer($pdo, $fF, $mF, ['nom' => 'Gdańsk Wrzeszcz, Galeria Bałtycka', 'firma_id' => $idA, 'horaires' => 'pon.-sob. 10:00-21:00, niedz. 10:00-20:00']);
[, , $mag2] = wsm_ai_magasin_enregistrer($pdo, $fF, $mF, ['nom' => 'Wrocław Południe', 'firma_id' => $idF, 'horaires' => '10h-20h']);
wsm_ai_magasin_enregistrer($pdo, $fF, $mF, ['nom' => 'Poznań Stary Browar (à confier)', 'firma_id' => 0]);
wsm_ai_invitation_creer($pdo, $fF, $mF, 'nouveau.franchise@exemple.test', 'Atelier Nieuwegein Centrum', []);
$invitation = '';
foreach ($mails as $x) if (preg_match('#[?&]i=([a-f0-9]{48})#', (string) $x['body'], $mm)) $invitation = $mm[1];

// Un indépendant propriétaire de SA marque, charte remplie, sans proposition :
// la page Marque montre alors le formulaire de la charte et le bloc d'import.
$idI = wsm_ai_firma_creer($pdo, 'Kwiaciarnia Pod Zielonym Parasolem', 'independant@atelier.test', 'essai', 'Jan Brzęczyszczykiewicz', 'pl');
$fI = wsm_ai_firma($pdo, $idI); $mI = wsm_ai_membre($pdo, $idI, 'independant@atelier.test');
$mqI = (int) $fI['marque_id'];
if ($mqI <= 0) { $mqI = wsm_ai_marque_creer($pdo, 'Pod Zielonym Parasolem', $idI, 'client'); $pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id = ?")->execute([$mqI, $idI]); }
wsm_ai_charte_ecrire($pdo, $mqI, ['ton' => 'Ciepło i prosto.', 'mots_eviter' => 'tanio', 'hashtags' => '#kwiaty', 'exemples' => 'Dzień dobry!',
    'couleurs' => [['nom' => 'Zieleń', 'hex' => '#2E7D32', 'usage' => 'tła']], 'typos' => [['nom' => 'Lato', 'usage' => 'tekst', 'source' => 'Google Fonts']]], 'audit');
wsm_ai_poste_assurer($pdo, $idI, 'community-manager', 'essai', 200);

// Un indépendant ABONNÉ avec un solde : la carte « Solde » de Consommation, la page « Recharger » (recharge automatique réglée), le cours de l'euro de la boutique.
$pdo->prepare("UPDATE wsm_ai_firmy SET etat = 'abonne', solde_auto = 1, solde_auto_seuil = 90, solde_auto_montant = 200, stripe_customer = 'cus_audit', stripe_pm = 'pm_audit', stripe_compte = 'acct_audit' WHERE id = ?")->execute([$idI]);
wsm_ai_solde_mouvement($pdo, $idI, 'recharge', 20000, 'stripe:audit1', 'Recharge 200 zł', 'stripe');
wsm_ai_solde_mouvement($pdo, $idI, 'recharge', 10000, 'stripe:audit2', 'Recharge 100 zł', 'stripe');
wsm_ai_solde_mouvement($pdo, $idI, 'debit', -4321, 'tache:101', 'Tâche #101', 'systeme');
wsm_ai_solde_mouvement($pdo, $idI, 'debit', -6913, 'tache:102', 'Tâche #102', 'systeme');
wsm_ai_solde_mouvement($pdo, $idI, 'ajustement', 1500, 'ajustement:audit', 'Geste commercial', 'support@trooper.test');
// Une recharge payée dont le crédit a échoué : la console propose « Ponów zaksięgowanie ».
$pdo->prepare("INSERT INTO wsm_orders (code, access_token, email, first_name, last_name, company, lang, status, payment_status, total_gross, source) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
    ->execute(['TR-AUDIT-1', bin2hex(random_bytes(8)), 'independant@atelier.test', 'J', 'B', 'Kwiaciarnia', 'pl', 'nowe', 'oplacone', 5000, 'trooper-recharge-' . $idI]);
$oidAudit = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO wsm_order_items (order_id, product_id, name, qty, unit_gross, line_gross) VALUES (?,?,?,?,?,?)")->execute([$oidAudit, 'tr-recharge', 'Recharge Trooper', 50, 100, 5000]);
$pdo->prepare("INSERT INTO wsm_settings (cle, val) VALUES ('kurs.eur', ?) ON CONFLICT(cle) DO UPDATE SET val = excluded.val")
    ->execute([json_encode(['mid' => 4.2, 'data' => date('Y-m-d'), 'pobrano' => time()])]);

$photo = "$tmp/photo.jpg"; $im = imagecreatetruecolor(600, 400); imagefill($im, 0, 0, imagecolorallocate($im, 200, 90, 40)); imagejpeg($im, $photo);
$png = "$tmp/logo.png"; $im = imagecreatetruecolor(240, 80); imagefill($im, 0, 0, imagecolorallocate($im, 27, 31, 75)); imagepng($im, $png);
wsm_ai_media_ajouter_chemin($pdo, $fF, $mF, $png, 'logo.png', ['type' => 'logo', 'portee' => 'marque', 'role' => 'logo_principal', 'titre' => 'Logo principal de la marque']);
wsm_ai_media_ajouter_chemin($pdo, $fF, $mF, $photo, 'vitrine.jpg', ['type' => 'photo', 'portee' => 'marque', 'titre' => 'Vitrine de Noël 2026, version longue pour tester le titre']);
wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, $photo, 'gdansk.jpg', ['type' => 'photo', 'portee' => 'magasin', 'magasin_id' => $mag1, 'titre' => 'Witryna Gdańsk']);
$pdfPages = function (int $pages): string {
    $s = "%PDF-1.4\n1 0 obj << /Type /Pages /Count $pages >> endobj\n";
    for ($i = 0; $i < $pages; $i++) $s .= ($i + 2) . " 0 obj << /Type /Page /Parent 1 0 R >> endobj\n";
    return $s . "trailer << /Root 1 0 R >>\n%%EOF\n";
};
file_put_contents("$tmp/charte.pdf", $pdfPages(12));
[, , $idPdf] = wsm_ai_media_ajouter_chemin($pdo, $fF, $mF, "$tmp/charte.pdf", 'charte-graphique-atelier-by-2026.pdf', ['type' => 'document', 'portee' => 'marque', 'titre' => 'Charte graphique 2026']);
file_put_contents("$tmp/police.otf", 'OTTO' . random_bytes(200));
wsm_ai_media_ajouter_chemin($pdo, $fF, $mF, "$tmp/police.otf", 'gotham-bold.otf', ['type' => 'typographie', 'portee' => 'marque', 'titre' => 'Gotham Bold']);

wsm_ai_charte_ecrire($pdo, $marqueId, ['ton' => 'Chaleureux, simple et direct, en vouvoyant. On parle comme en boutique, sans jargon.',
    'mots_eviter' => 'jargon, pas cher, low cost', 'hashtags' => '#atelierby #faitmain #creatif', 'exemples' => "Bonjour ! Merci pour votre message, nous revenons vers vous aujourd'hui.",
    'couleurs' => [['nom' => 'Bleu nuit', 'hex' => '#1B1F4B', 'usage' => 'titres, fonds sombres'], ['nom' => 'Jaune soleil', 'hex' => '#FFC933', 'usage' => 'accents']],
    'typos' => [['nom' => 'Gotham', 'usage' => 'titres', 'source' => ''], ['nom' => 'Work Sans', 'usage' => 'texte courant', 'source' => 'Google Fonts']]], 'audit');
// Sans clé : la proposition d'exemple (mode démonstration).
[$okP, $msgP] = wsm_ai_charte_lire($pdo, $fF, $mF, (int) $idPdf);

foreach (get_defined_vars() as $v) if ($v instanceof PDOStatement) $v->closeCursor();
echo json_encode(['ok' => true, 'proposition' => [$okP, $msgP], 'a_valider' => $aValider, 'sms' => $sms, 'tache' => $tid2, 'poste' => (int) $pc['id'],
                  'magasin' => $mag1, 'invitation' => $invitation, 'marque' => $marqueId, 'firma_solde' => $idI,
                  'comptes' => ['proprio' => 'proprio@atelier.test', 'franchise' => 'franchise@atelier.test', 'membre' => 'membre@atelier.test', 'independant' => 'independant@atelier.test', 'sanstel' => 'sanstel@atelier.test'],
                  'tels' => ['proprio' => '+48600000001', 'franchise' => '+48600000002', 'membre' => '+48600000003', 'independant' => '+48600000004'],
                  'console' => ['email' => 'audit%d@konsola.test', 'mdp' => 'Audyt-Ukladu-2026!']], JSON_UNESCAPED_UNICODE), "\n";
