<?php
// ============================================================================
//  e2e_emails.php, les e-mails de Trooper aux couleurs du client.
//  Base SQLite temporaire. Usage : php tests/e2e_emails.php
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$tmp = sys_get_temp_dir() . '/wsm-emails-' . getmypid();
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

wsm_ai_pret($pdo);

$captured = [];
wsm_mail_transport(function (array $m) use (&$captured) { $captured[] = $m; return [true, '']; });

echo "webshop, end-to-end e-mails aux couleurs du client\n\n";

echo "-- 1. images intégrées (cid) --\n";
ok('colonne images', in_array('images', wsm_table_columns($pdo, 'wsm_messages'), true));

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$tmpPng = "$tmp/logo.png";
file_put_contents($tmpPng, $png);
$big = "$tmp/gros.png";
file_put_contents($big, str_repeat('A', 1048577));

// Texte seul
$id = wsm_mail_queue($pdo, ['email' => 'a@b.test', 'subject' => 'Texte', 'body' => "Bonjour\nSalut"]);
[$o, $e] = wsm_mail_send($pdo, $id);
$m = end($captured);
ok('texte : envoyé', $o === true && $e === '');
ok('texte : images vide', ($m['images'] ?? null) === []);
ok('texte : corps inchangé', wsm_mail_body($m) === "Bonjour\nSalut");
ok('texte : text/plain', str_starts_with(wsm_mail_headers($m)['Content-Type'], 'text/plain'));

// HTML sans image : octets d'avant
$id = wsm_mail_queue($pdo, ['email' => 'a@b.test', 'subject' => 'H', 'body' => 'txt', 'html' => '<p>Hi</p>']);
wsm_mail_send($pdo, $id);
$m = end($captured);
$b = wsm_mail_boundary($m);
$attendu = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode('txt') . "\r\n"
         . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode('<p>Hi</p>') . "\r\n--$b--\r\n";
ok('html sans image : octets identiques', wsm_mail_body($m) === $attendu);
ok('html sans image : pas de related', !str_contains(wsm_mail_body($m), 'multipart/related'));

// HTML + PNG
$id = wsm_mail_queue($pdo, ['email' => 'a@b.test', 'subject' => 'Logo', 'body' => 'txt',
    'html' => '<p><img src="cid:logo"></p>', 'images' => [['cid' => 'logo', 'chemin' => $tmpPng, 'mime' => 'image/png']]]);
[$o, $e] = wsm_mail_send($pdo, $id);
$m = end($captured);
$body = wsm_mail_body($m);
ok('png : envoyé', $o === true && $e === '');
ok('png : images transmises', count($m['images']) === 1 && $m['images'][0]['cid'] === 'logo');
ok('png : multipart/alternative', str_starts_with(wsm_mail_headers($m)['Content-Type'], 'multipart/alternative'));
ok('png : multipart/related', str_contains($body, 'multipart/related'));
ok('png : Content-ID', str_contains($body, 'Content-ID: <logo>'));
ok('png : inline', str_contains($body, 'Content-Disposition: inline'));
ok('png : base64 du fichier', str_contains($body, rtrim(chunk_split(base64_encode($png), 76, "\r\n"))));
ok('png : texte avant HTML', strpos($body, 'text/plain') < strpos($body, 'text/html'));
ok('png : related ferme', str_contains($body, '--' . wsm_mail_boundary($m) . '_r--'));

// Images invalides
$bad = [
    ['cid' => 'absent', 'chemin' => "$tmp/nexiste.png", 'mime' => 'image/png'],
    ['cid' => 'gros', 'chemin' => $big, 'mime' => 'image/png'],
    ['cid' => 'svg', 'chemin' => $tmpPng, 'mime' => 'image/svg+xml'],
    ['cid' => 'Bad Cid', 'chemin' => $tmpPng, 'mime' => 'image/png'],
];
$id = wsm_mail_queue($pdo, ['email' => 'a@b.test', 'subject' => 'Bad', 'body' => 'txt', 'html' => '<p>x</p>', 'images' => $bad]);
[$o, $e] = wsm_mail_send($pdo, $id);
$m = end($captured);
ok('images invalides : envoyé', $o === true && $e === '');
ok('images invalides : ignorées', !str_contains(wsm_mail_body($m), 'multipart/related') && !str_contains(wsm_mail_body($m), 'Content-ID'));

// Fichier supprimé entre la file et l'envoi
$tmp2 = "$tmp/ephemere.png"; file_put_contents($tmp2, $png);
$id = wsm_mail_queue($pdo, ['email' => 'a@b.test', 'subject' => 'Del', 'body' => 'txt', 'html' => '<p>x</p>',
    'images' => [['cid' => 'logo', 'chemin' => $tmp2, 'mime' => 'image/png']]]);
unlink($tmp2);
[$o, $e] = wsm_mail_send($pdo, $id);
ok('fichier supprimé : envoyé sans image', $o === true && !str_contains(wsm_mail_body(end($captured)), 'Content-ID'));

echo "\n-- 2. types d'e-mails et modèles réglables --\n";
$types = wsm_ai_emails_types();
ok('registre : 13 types', count($types) === 13, count($types));
$requisOk = true; $champsOk = true;
foreach ($types as $t => $d) {
    foreach ($d['requis'] as $r) if (!in_array($r, $d['vars_corps'], true)) $requisOk = false;
    foreach (['libelle', 'sujet', 'corps', 'vars_sujet', 'vars_corps', 'requis', 'bouton', 'marque', 'troop'] as $k) if (!array_key_exists($k, $d)) $champsOk = false;
    if (!in_array($d['marque'], ['firma', 'invitante', 'trooper'], true)) $champsOk = false;
}
ok('registre : chaque requis est dans vars_corps', $requisOk);
ok('registre : tous les champs, marque valide', $champsOk);
ok('registre : agents_prets et budget ont troop', $types['agents_prets']['troop'] === true && $types['budget']['troop'] === true && $types['connexion']['troop'] === false);

// Les expressions d'aujourd'hui, recopiées des appels (agenci.php, agenci_solde.php, agenci_marques.php, agenci_sms.php).
$PJ = '2026-12-24 10:00:00';
$ref = [
 'membre_invitation' => [
   fn($v) => wsm_ai_t('Invitation à rejoindre %s sur Trooper', $v['entreprise']),
   fn($v) => wsm_ai_t("Bonjour,\n\n%s vous invite à travailler avec les agents IA de « %s » sur Trooper.\n\nPour accepter (lien valable 72 heures, une seule fois) :\n%s\n\nVous y ajouterez votre numéro de portable et recevrez un code par SMS. Ensuite, vous vous connecterez toujours avec ce numéro et un code reçu par SMS.\n\nL'équipe Trooper",
                $v['qui'], $v['entreprise'], $v['lien']),
   ['entreprise' => 'Fleurs & Co « Nord »', 'qui' => 'Anna K.', 'lien' => 'https://x/l?j=a&b=1']],
 'membre_invitation_lien' => [
   fn($v) => wsm_ai_t('Invitation à rejoindre %s sur Trooper', $v['entreprise']),
   fn($v) => wsm_ai_t("Bonjour,\n\n%s vous invite à travailler avec les agents IA de « %s » sur Trooper.\n\nPour vous connecter (lien valable 72 heures, une seule fois) :\n%s\n\nEnsuite, demandez simplement un nouveau lien de connexion avec votre adresse.\n\nL'équipe Trooper",
                $v['qui'], $v['entreprise'], $v['lien']),
   ['entreprise' => 'Fleurs & Co « Nord »', 'qui' => 'Anna K.', 'lien' => 'https://x/l?j=a&b=1']],
 'connexion' => [
   fn($v) => wsm_ai_t('Votre lien de connexion Trooper'),
   fn($v) => wsm_ai_t("Bonjour,\n\nVoici votre lien de connexion à Trooper (valable 30 minutes, une seule fois) :\n%s\n\nSi vous n'avez rien demandé, ignorez ce message.\n\nL'équipe Trooper", $v['lien']),
   ['lien' => 'https://x/l']],
 'essai_confirmation' => [
   fn($v) => wsm_ai_t('Confirmez votre essai Trooper'),
   fn($v) => wsm_ai_t("%s\n\nPour confirmer votre adresse et démarrer l'essai de « %s » :\n%s\n\nLe lien est valable 24 heures. L'essai ne commence qu'au clic sur « Démarrer mon essai ».\n\nL'équipe Trooper",
                $v['personne'] !== '' ? wsm_ai_t('Bonjour %s,', $v['personne']) : wsm_ai_t('Bonjour,'), $v['entreprise'], $v['lien']),
   ['personne' => 'Marie', 'entreprise' => 'Boulangerie <b>Z</b>', 'lien' => 'https://x/l']],
 'agents_prets' => [
   fn($v) => wsm_ai_t('Vos agents Trooper sont prêts'),
   fn($v) => wsm_ai_t("Bonjour,\n\n%s\n\nPour vous connecter (lien valable 72 heures, une seule fois) :\n%s\n\nEnsuite : présentez votre entreprise, ajoutez vos documents, testez puis activez chaque agent.\n\nL'équipe Trooper",
                $v['nouvelle'] ? wsm_ai_t('Merci pour votre commande %s. Vos agents vous attendent dans votre espace Trooper, créé pour vous.', $v['code'])
                               : wsm_ai_t('Merci pour votre commande %s. Vos agents vous attendent dans votre espace Trooper.', $v['code']),
                $v['lien']),
   ['nouvelle' => true, 'code' => 'ZK-1042', 'lien' => 'https://x/l']],
 'agents_prets_existante' => null,
 'budget' => [
   fn($v) => wsm_ai_t('Trooper : %s %% du budget de « %s »', $v['seuil'], $v['agent']),
   fn($v) => wsm_ai_t("Bonjour,\n\n%s\n\nDétail : %s\n\nL'équipe Trooper",
                wsm_ai_t('%s : %s %% du budget utilisé (%s / %s crédits).', $v['agent'], $v['seuil'], $v['utilise'], $v['plafond'])
                . ($v['bloque'] ? ' ' . ($v['remise'] ? wsm_ai_t('Les nouvelles tâches sont bloquées jusqu\'au %s.', $v['remise'])
                                                      : wsm_ai_t('Les nouvelles tâches sont bloquées.')) : '')
                . ($v['deborde'] ? ' ' . ($v['solde'] > 0 ? wsm_ai_t('Au-delà, le solde de l\'entreprise (%s zł) paie la suite.', $v['solde'])
                                                         : wsm_ai_t('Au-delà, il faut recharger le solde pour continuer.')) : ''),
                $v['lien']),
   ['seuil' => 80, 'agent' => 'Agent Facture', 'utilise' => 40, 'plafond' => 50, 'bloque' => true, 'remise' => '1 janv. 2027', 'deborde' => true, 'solde' => '12,50', 'lien' => 'https://x/conso']],
 'essai_fin' => [
   fn($v) => wsm_ai_t('Votre essai Trooper est terminé'),
   fn($v) => wsm_ai_t("Bonjour,\n\nL'essai de « %s » est terminé : les nouvelles tâches sont arrêtées et rien ne vous sera facturé.\n\nVos données sont conservées jusqu'au %s. D'ici là, vous pouvez souscrire (tout est gardé), exporter ou tout supprimer :\n%s\n\nL'équipe Trooper",
                $v['entreprise'], $v['date'], $v['lien']),
   ['entreprise' => 'Fleurs & Co', 'date' => '3 janv. 2027', 'lien' => 'https://x/abo']],
 'essai_rappel' => [
   fn($v) => wsm_ai_t('Trooper : votre essai se termine dans %s jours', $v['jours']),
   fn($v) => wsm_ai_t("Bonjour,\n\nL'essai de « %s » se termine le %s.\nRien ne sera facturé automatiquement. Pour garder vos agents et vos réglages, choisissez une offre :\n%s\n\nL'équipe Trooper",
                $v['entreprise'], $v['date'], $v['lien']),
   ['jours' => 3, 'entreprise' => 'Fleurs & Co', 'date' => '3 janv. 2027 à 10:00', 'lien' => 'https://x/abo']],
 'essai_rappel_veille' => [
   fn($v) => wsm_ai_t('Trooper : votre essai se termine dans %s jour', $v['jours']),
   fn($v) => wsm_ai_t("Bonjour,\n\nL'essai de « %s » se termine le %s.\nRien ne sera facturé automatiquement. Pour garder vos agents et vos réglages, choisissez une offre :\n%s\n\nL'équipe Trooper",
                $v['entreprise'], $v['date'], $v['lien']),
   ['jours' => 1, 'entreprise' => 'Fleurs & Co', 'date' => '3 janv. 2027 à 10:00', 'lien' => 'https://x/abo']],
 'recharge_auto_echec' => [
   fn($v) => wsm_ai_t('Trooper : la recharge automatique a échoué'),
   fn($v) => wsm_ai_t("Bonjour,\n\nLa recharge automatique du solde de « %s » a échoué (%s). Elle est désactivée. Votre solde ne change que lorsque le paiement est confirmé.\n\nFaites une recharge à la main pour enregistrer une carte valide, puis réactivez la recharge automatique :\n%s\n\nL'équipe Trooper",
                $v['entreprise'], $v['raison'], $v['lien']),
   ['entreprise' => 'Fleurs & Co', 'raison' => 'carte refusée', 'lien' => 'https://x/recharge']],
 'solde_bas' => [
   fn($v) => wsm_ai_t('Trooper : solde bas, %s zł', $v['solde']),
   fn($v) => wsm_ai_t("Bonjour,\n\nLe solde de « %s » est de %s zł, sous le seuil de %s zł. Quand les crédits du mois d'un agent sont épuisés, une tâche que le solde ne couvre plus est refusée.\n\nRecharger le solde : %s\n\nVous ne recevrez pas d'autre message tant que le solde ne sera pas repassé au-dessus du seuil.\n\nL'équipe Trooper",
                $v['entreprise'], $v['solde'], $v['seuil'], $v['lien']),
   ['entreprise' => 'Fleurs & Co', 'solde' => '8,00', 'seuil' => '10,00', 'lien' => 'https://x/recharge']],
 'marque_invitation' => [
   fn($v) => wsm_ai_t('Invitation à rejoindre la marque %s sur Trooper', $v['marque']),
   fn($v) => wsm_ai_t("Bonjour,\n\n%s vous invite à rejoindre la marque « %s » sur Trooper : sa charte, ses logos et ses médias seront à la disposition de vos agents.\n\nPour accepter l'invitation (lien valable 7 jours) :\n%s\n\nSi vous ne vous attendiez pas à ce message, ignorez-le.\n\nL'équipe Trooper",
                $v['entreprise'], $v['marque'], $v['lien']),
   ['entreprise' => 'Fleurs & Co', 'marque' => 'L\'Atelier <i>', 'lien' => 'https://x/rejoindre?i=1']],
 'email_verifier' => [
   fn($v) => wsm_ai_t('Confirmez votre adresse e-mail Trooper'),
   fn($v) => wsm_ai_t("Bonjour,\n\nPour confirmer votre adresse e-mail sur Trooper, ouvrez ce lien dans le navigateur où vous êtes connecté à Trooper avec votre numéro de portable (valable 7 jours, une seule fois) :\n%s\n\nSi vous n'avez pas ouvert d'espace Trooper, ignorez ce message.\n\nL'équipe Trooper", $v['lien']),
   ['lien' => 'https://x/l']],
];
unset($ref['agents_prets_existante']);
ok('référence : couvre les 13 types', array_keys($ref) === array_keys($types) || (count($ref) === 13 && !array_diff(array_keys($ref), array_keys($types))), array_keys($ref));

// Les variables du registre : les morceaux composés à l'appel (salutation, message, détail) sont calculés comme aujourd'hui.
$pour = function (string $t, array $v): array {
    if ($t === 'essai_confirmation') $v['salutation'] = $v['personne'] !== '' ? wsm_ai_t('Bonjour %s,', $v['personne']) : wsm_ai_t('Bonjour,');
    if ($t === 'agents_prets') $v['message'] = $v['nouvelle'] ? wsm_ai_t('Merci pour votre commande %s. Vos agents vous attendent dans votre espace Trooper, créé pour vous.', $v['code'])
                                                              : wsm_ai_t('Merci pour votre commande %s. Vos agents vous attendent dans votre espace Trooper.', $v['code']);
    if ($t === 'budget') {
        $v['detail'] = wsm_ai_t('%s : %s %% du budget utilisé (%s / %s crédits).', $v['agent'], $v['seuil'], $v['utilise'], $v['plafond'])
            . ($v['bloque'] ? ' ' . ($v['remise'] ? wsm_ai_t('Les nouvelles tâches sont bloquées jusqu\'au %s.', $v['remise'])
                                                  : wsm_ai_t('Les nouvelles tâches sont bloquées.')) : '')
            . ($v['deborde'] ? ' ' . ($v['solde'] > 0 ? wsm_ai_t('Au-delà, le solde de l\'entreprise (%s zł) paie la suite.', $v['solde'])
                                                     : wsm_ai_t('Au-delà, il faut recharger le solde pour continuer.')) : '');
    }
    return $v;
};

// Variantes de bornes pour budget (autres branches du texte) : mêmes valeurs, autre forme.
$variantes = [
  'budget' => [
    ['bloque' => false, 'deborde' => false],
    ['bloque' => true, 'remise' => '', 'deborde' => true, 'solde' => 0],
  ],
  'agents_prets' => [['nouvelle' => false]],
];
foreach ($ref as $t => [$fs, $fc, $vals]) {
    $jeux = [$vals];
    foreach ($variantes[$t] ?? [] as $o) $jeux[] = array_merge($vals, $o);
    foreach (['fr', 'pl', 'en', 'nl'] as $l) {
        $tout = true; $got = null;
        foreach ($jeux as $v) {
            $a = wsm_ai_dans_langue($l, fn() => wsm_ai_email_textes($pdo, $t, $pour($t, $v)));
            $att = wsm_ai_dans_langue($l, fn() => ['sujet' => $fs($v), 'corps' => $fc($v)]);
            if ($a !== $att) { $tout = false; $got = [$a, $att]; }
        }
        ok("sans modèle : $t en $l identique à aujourd'hui", $tout, $got);
    }
}
$cnx = wsm_ai_dans_langue('pl', fn() => wsm_ai_email_textes($pdo, 'connexion', ['lien' => 'https://x/l']));
ok('connexion pl : traduit (pas du français)', $cnx['sujet'] !== 'Votre lien de connexion Trooper', $cnx['sujet']);

// Modèle par défaut
$d = wsm_ai_email_defaut('connexion', 'fr');
ok('défaut fr : {lien} et pas de %s', str_contains($d['corps'], '{lien}') && !str_contains($d['corps'], '%s'), $d);
$d = wsm_ai_email_defaut('budget', 'fr');
ok('défaut budget : sujet avec {seuil} {agent}, sans %s', str_contains($d['sujet'], '{seuil}') && str_contains($d['sujet'], '{agent}') && !str_contains($d['sujet'], '%s'), $d['sujet']);
ok('défaut : langue courante restaurée', wsm_ai_langue() === 'fr');
$dpl = wsm_ai_email_defaut('connexion', 'pl');
ok('défaut pl : traduit, avec {lien}', str_contains($dpl['corps'], '{lien}') && $dpl['corps'] !== $d['corps']);
$m0 = wsm_ai_email_modele($pdo, 'connexion', 'pl');
ok('modèle sans surcharge : perso faux, = défaut', $m0['perso'] === false && $m0['corps'] === $dpl['corps']);

// Enregistrement : refus
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'connexion', 'pl', 'Temat', 'Dzień dobry, bez linku.', 'console@x');
ok('enregistrer : sans {lien} refusé', $o === false && $msg !== '', $msg);
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'connexion', 'pl', 'Temat', 'Link: {lien} {nieznane}', 'console@x');
ok('enregistrer : {nieznane} refusé', $o === false && $msg !== '', $msg);
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'connexion', 'pl', 'Temat {lien}', 'Link: {lien}', 'console@x');
ok('enregistrer : variable du corps seule dans le sujet refusée', $o === false, $msg);
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'connexion', 'pl', str_repeat('a', 201), 'Link: {lien}', 'console@x');
ok('enregistrer : sujet de 201 caractères refusé', $o === false, $msg);
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'connexion', 'pl', 'Temat', 'Link: {lien} ' . str_repeat('a', 5000), 'console@x');
ok('enregistrer : corps de plus de 5000 refusé', $o === false, $msg);
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'connexion', 'pl', '', 'Link: {lien}', 'console@x');
ok('enregistrer : sujet vide refusé', $o === false, $msg);
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'connexion', "pl", "Temat\r\nBcc: x@y", 'Link: {lien}', 'console@x');
ok('enregistrer : saut de ligne dans le sujet refusé', $o === false, $msg);
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'inconnu', 'pl', 'Temat', 'Link: {lien}', 'console@x');
ok('enregistrer : type inconnu refusé', $o === false, $msg);
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'connexion', 'de', 'Temat', 'Link: {lien}', 'console@x');
ok('enregistrer : langue inconnue refusée', $o === false, $msg);
ok('refus : rien d\'écrit', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_emails_modeles")->fetchColumn() === 0);
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'connexion', 'pl', 'a'.str_repeat('a', 199), str_repeat('b', 4980) . '{lien}', 'console@x');
ok('enregistrer : pile aux limites (200 / 5000) accepté', $o === true, $msg);

// Enregistrement : accepté, par langue
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'connexion', 'pl', 'Twój link 100% {lien}x', "Cześć!\n{lien}\n{lien} {zzz} 50%s", 'console@x');
ok('enregistrer : variable inconnue du sujet refusée', $o === false, $msg);
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'connexion', 'pl', 'Twój link 100%', "Cześć!\n{lien}\n{lien} 50%s", 'console@x');
ok('enregistrer : modèle valide accepté', $o === true && $msg !== '', $msg);
$pl = wsm_ai_dans_langue('pl', fn() => wsm_ai_email_textes($pdo, 'connexion', ['lien' => 'https://x/l?a=1&b=2']));
ok('surcharge pl : utilisée, lien remplacé, % littéral', $pl === ['sujet' => 'Twój link 100%', 'corps' => "Cześć!\nhttps://x/l?a=1&b=2\nhttps://x/l?a=1&b=2 50%s"], $pl);
$fr = wsm_ai_dans_langue('fr', fn() => wsm_ai_email_textes($pdo, 'connexion', ['lien' => 'https://x/l']));
ok('surcharge pl : le français est inchangé', $fr === ['sujet' => $ref['connexion'][0](['lien' => 'x']), 'corps' => $ref['connexion'][1](['lien' => 'https://x/l'])], $fr);
ok('modèle pl : perso vrai', wsm_ai_email_modele($pdo, 'connexion', 'pl')['perso'] === true);
ok('modèle fr : perso faux', wsm_ai_email_modele($pdo, 'connexion', 'fr')['perso'] === false);
$vv = wsm_ai_dans_langue('pl', fn() => wsm_ai_email_textes($pdo, 'connexion', ['lien' => '{lien}$1\\0']));
ok('surcharge : une valeur contenant {lien} ou $1 reste telle quelle', str_contains($vv['corps'], '{lien}$1\\0'), $vv);

// Réenregistrer remplace (une seule ligne par type et langue)
wsm_ai_email_modele_enregistrer($pdo, 'connexion', 'pl', 'Nowy temat', '{lien}', 'console@x');
ok('réenregistrer : une seule ligne', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_emails_modeles WHERE type='connexion' AND langue='pl'")->fetchColumn() === 1);
ok('réenregistrer : nouveau sujet', wsm_ai_email_modele($pdo, 'connexion', 'pl')['sujet'] === 'Nowy temat');

// Journal
$jr = wsm_ai_journal_lire($pdo, 0, 50);
$act = array_column($jr, 'action');
ok('journal : email_modele', in_array('email_modele', $act, true), $act);
$ligne = current(array_filter($jr, fn($r) => $r['action'] === 'email_modele'));
ok('journal : acteur et sans contenu', $ligne && $ligne['acteur'] === 'console@x' && !str_contains($ligne['detail'], '{lien}'), $ligne);

// Réinitialisation
wsm_ai_email_modele_effacer($pdo, 'connexion', 'pl', 'console@x');
$apres = wsm_ai_dans_langue('pl', fn() => wsm_ai_email_textes($pdo, 'connexion', ['lien' => 'https://x/l']));
$att = wsm_ai_dans_langue('pl', fn() => ['sujet' => $ref['connexion'][0](['lien' => '']), 'corps' => $ref['connexion'][1](['lien' => 'https://x/l'])]);
ok('effacer : retour au texte d\'aujourd\'hui', $apres === $att, $apres);
ok('effacer : journal email_modele_reset', in_array('email_modele_reset', array_column(wsm_ai_journal_lire($pdo, 0, 50), 'action'), true));
ok('effacer : sans modèle, sans erreur', (function () use ($pdo) { wsm_ai_email_modele_effacer($pdo, 'connexion', 'nl', 'console@x'); return true; })());

// Variables mal écrites : refusées, même quand le type n'a aucune variable requise
foreach (['{Lien}', '{lien2}', '{lien }', '{ lien }', '{}', '{lien', 'lien}', '{{lien}'] as $mal) {
    [$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'connexion', 'pl', 'Temat', "Link: {lien} $mal", 'console@x');
    ok("enregistrer : « $mal » refusé (connexion)", $o === false, $msg);
}
foreach (['{Entreprise}', '{entreprise }', '{date2}', '{Lien}'] as $mal) {
    [$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'essai_fin', 'pl', 'Temat', "Firma $mal {lien}", 'console@x');
    ok("enregistrer : « $mal » refusé (essai_fin, sans requis)", $o === false, $msg);
}
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'essai_fin', 'pl', 'Temat {Jours}', 'Firma {entreprise}', 'console@x');
ok('enregistrer : variable mal écrite dans le sujet refusée', $o === false, $msg);
ok('refus : toujours rien d\'écrit pour essai_fin', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_emails_modeles WHERE type='essai_fin'")->fetchColumn() === 0);

// Les textes d'origine passent leur propre validateur : 13 types x 4 langues
$defOk = true; $defGot = null;
foreach (array_keys($types) as $t) foreach (['fr', 'pl', 'en', 'nl'] as $l) {
    $dd = wsm_ai_email_defaut($t, $l);
    [$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, $t, $l, $dd['sujet'], $dd['corps'], 'console@x');
    if ($o !== true) { $defOk = false; $defGot = [$t, $l, $msg]; }
}
ok('défauts : les 52 textes d\'origine sont valides', $defOk, $defGot);
$pdo->exec("DELETE FROM wsm_ai_emails_modeles");

// Échec d'écriture : message, pas d'exception
$pdo->exec("ALTER TABLE wsm_ai_emails_modeles RENAME TO wsm_ai_emails_modeles_x");
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'connexion', 'pl', 'Temat', '{lien}', 'console@x');
ok('enregistrer : table absente, [false, Zapis nie powiódł się.]', $o === false && $msg === 'Zapis nie powiódł się.', $msg);
$pdo->exec("ALTER TABLE wsm_ai_emails_modeles_x RENAME TO wsm_ai_emails_modeles");

// Une surcharge du sujet d'un rappel avec {jours}
[$o, $msg] = wsm_ai_email_modele_enregistrer($pdo, 'essai_rappel', 'en', 'Trial ends in {jours} days', "Hi, {entreprise}: {date} {lien}", 'console@x');
$r = wsm_ai_dans_langue('en', fn() => wsm_ai_email_textes($pdo, 'essai_rappel', ['jours' => 3, 'entreprise' => 'A&B', 'date' => 'd', 'lien' => 'L']));
ok('surcharge essai_rappel en : {jours} remplacé', $o === true && $r === ['sujet' => 'Trial ends in 3 days', 'corps' => 'Hi, A&B: d L'], [$o, $msg, $r]);

echo "\n-- 3. mise en page aux couleurs de la marque, Troop --\n";
$racine = dirname(__DIR__, 4);
$kbase = "$racine/webshops/trooper-agents/katalog";
wsm_katalog_import($pdo, json_decode((string) file_get_contents("$kbase/katalog.json"), true), $kbase);
$mediaDir = wsm_ai_media_dir();
// Un logo de marque comme la médiathèque le range : fichier au nom tiré au sort, ligne wsm_ai_medias.
$logo = function (int $marqueId, string $role, string $contenu, string $ext, string $mime) use ($pdo, $mediaDir): array {
    $nom = bin2hex(random_bytes(12)) . '.' . $ext;
    file_put_contents("$mediaDir/$nom", $contenu);
    $pdo->prepare("INSERT INTO wsm_ai_medias (marque_id, portee, type, role, fichier, mime, octets) VALUES (?, 'marque', 'logo', ?, ?, ?, ?)")
        ->execute([$marqueId, $role, $nom, $mime, strlen($contenu)]);
    return ['id' => (int) $pdo->lastInsertId(), 'chemin' => "$mediaDir/$nom"];
};
$pngImg = function (int $w, int $h, bool $bruit = false): string {
    $im = imagecreatetruecolor($w, $h);
    if ($bruit) { for ($x = 0; $x < $w; $x++) for ($y = 0; $y < $h; $y++) imagesetpixel($im, $x, $y, mt_rand(0, 0xFFFFFF)); }
    else imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, 0x2244AA);
    ob_start(); imagepng($im); return (string) ob_get_clean();
};
$charte = fn(int $marqueId, array $hex) => wsm_ai_charte_ecrire($pdo, $marqueId,
    ['ton' => '', 'mots_eviter' => '', 'hashtags' => '', 'exemples' => '', 'couleurs' => array_map(fn($h) => ['nom' => '', 'hex' => $h, 'usage' => ''], $hex), 'typos' => []], 'e2e');
$dernier = function () use (&$captured) { return end($captured); };

// Une entreprise dont la marque a une charte (jaune) et un logo principal PNG.
$idJ = wsm_ai_firma_creer($pdo, 'Fleurs « Jaune » & Co', 'jaune@exemple.test', 'essai');
$fJ = wsm_ai_firma($pdo, $idJ);
$mJ = (int) $fJ['marque_id'];
$charte($mJ, ['#FFD400', '#111111']);
$lJ = $logo($mJ, 'logo_principal', $pngImg(160, 60), 'png', 'image/png');
$hab = wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fJ]);
ok('marque : nom de la marque', $hab['nom'] === 'Fleurs « Jaune » & Co', $hab['nom']);
ok('marque : première couleur de la charte', $hab['couleur'] === '#FFD400', $hab['couleur']);
ok('marque : texte noir sur jaune (contraste)', $hab['texte_bouton'] === '#000000', $hab['texte_bouton']);
ok('marque : logo principal PNG', $hab['logo'] !== null && $hab['logo']['chemin'] === $lJ['chemin'] && $hab['logo']['mime'] === 'image/png', $hab['logo']);
ok('marque : pied = nom de l\'entreprise', $hab['pied'] === 'Fleurs « Jaune » & Co', $hab['pied']);
ok('marque : pas de Troop pour essai_fin', $hab['troop'] === null && $hab['agent'] === '');

$vFin = ['entreprise' => 'Fleurs « Jaune » & Co', 'date' => '3 janv. 2027', 'lien' => 'https://trooper.test/trooper/?p=abonnement&x=1'];
$n0 = count($captured);
$r = wsm_ai_email($pdo, 'essai_fin', 'client@exemple.test', $vFin, ['firma' => $fJ]);
$m = $dernier();
$html = (string) ($m['html'] ?? '');
ok('envoi : vrai, un seul e-mail', $r === true && count($captured) === $n0 + 1);
ok('envoi : HTML avec cid:logo', str_contains($html, 'src="cid:logo"'));
ok('envoi : HTML avec #FFD400', str_contains($html, '#FFD400'));
ok('envoi : nom de l\'entreprise échappé', str_contains($html, 'Fleurs « Jaune » &amp; Co') && !str_contains($html, 'Jaune » & Co'));
ok('envoi : image logo transmise', count($m['images']) === 1 && $m['images'][0]['cid'] === 'logo' && $m['images'][0]['chemin'] === $lJ['chemin'] && $m['images'][0]['mime'] === 'image/png', $m['images']);
ok('envoi : la partie related porte le logo', str_contains(wsm_mail_body($m), 'Content-ID: <logo>'));
$tx = wsm_ai_email_textes($pdo, 'essai_fin', $vFin);
ok('texte inchangé : corps = rendu T2', $m['body'] === $tx['corps'] && $m['subject'] === $tx['sujet']);
ok('envoi : bouton vers le lien (échappé)', str_contains($html, 'href="https://trooper.test/trooper/?p=abonnement&amp;x=1"'));
ok('envoi : lien répété en clair sous le bouton', substr_count($html, '>https://trooper.test/trooper/?p=abonnement&amp;x=1</a>') === 1
    && substr_count($html, 'href="https://trooper.test/trooper/?p=abonnement&amp;x=1"') === 2, substr_count($html, 'abonnement&amp;x=1'));
ok('envoi : libellé du bouton traduit', str_contains($html, '>' . htmlspecialchars(wsm_ai_t('Ouvrir mon espace'), ENT_QUOTES) . '</a>'));
ok('envoi : texte noir dans le bouton', (bool) preg_match('/color:#000000[^"]*"[^>]*>' . preg_quote(htmlspecialchars(wsm_ai_t('Ouvrir mon espace'), ENT_QUOTES), '/') . '</', $html));
ok('gabarit : 600 px, tableaux', str_contains($html, 'width="600"') && str_contains($html, '<table'));
ok('gabarit : ni SVG, ni CSS externe, ni police web', !preg_match('/<svg|\.svg|<link|<style|@import|@font-face|url\(/i', $html));
ok('gabarit : aucun tiret cadratin', !str_contains($html, "\u{2014}"));
ok('gabarit : pied « Trooper » et entreprise', str_contains($html, 'Trooper') && substr_count($html, 'Fleurs « Jaune » &amp; Co') >= 1);
ok('gabarit : pas de data: à l\'envoi', !str_contains($html, 'data:'));

// Le même e-mail en polonais : HTML dans la langue, texte = T2 en polonais.
$r = wsm_ai_dans_langue('pl', fn() => wsm_ai_email($pdo, 'essai_fin', 'client@exemple.test', $vFin, ['firma' => $fJ]));
$m = $dernier();
$txPl = wsm_ai_dans_langue('pl', fn() => wsm_ai_email_textes($pdo, 'essai_fin', $vFin));
ok('pl : texte = T2 en polonais', $r === true && $m['body'] === $txPl['corps'] && $m['subject'] === $txPl['sujet']);
ok('pl : bouton en polonais, lang="pl"', str_contains($m['html'], 'Otwórz moją przestrzeń') && str_contains($m['html'], 'lang="pl"'));

// Aperçu : data: au lieu de cid:
$ap = wsm_ai_email_html($hab, $tx['sujet'], $tx['corps'], $vFin['lien'], true);
ok('aperçu : data:image/png du logo, aucun cid:', str_contains($ap, 'src="data:image/png;base64,' . base64_encode((string) file_get_contents($lJ['chemin'])) . '"') && !str_contains($ap, 'cid:'));

// Lien sans ligne à lui : le bouton après le corps (le lien est déjà dans le texte).
$hb = wsm_ai_email_html($hab, 'S', "Bonjour,\n\nDétail : https://x.test/conso\n\nL'équipe Trooper", 'https://x.test/conso');
ok('bouton sans ligne exacte : bouton après le corps, lien cliquable dans le texte', substr_count($hb, 'href="https://x.test/conso"') === 2
    && strpos($hb, 'Détail : <a') < strrpos($hb, 'href="https://x.test/conso"'));
$hn = wsm_ai_email_html($hab, 'S', "Lien : javascript:alert(1)\nhttps://ok.test/a.", 'javascript:alert(1)');
ok('bouton : seulement http(s), ponctuation finale hors du lien', !str_contains($hn, 'href="javascript') && str_contains($hn, 'href="https://ok.test/a"'));

// Une marque sans rien : couleurs Trooper, nom en texte, l'e-mail part (Review Focus 1).
$idV = wsm_ai_firma_creer($pdo, 'Studio Vide', 'vide@exemple.test', 'essai');
$fV = wsm_ai_firma($pdo, $idV);
$hv = wsm_ai_email_habillage($pdo, 'solde_bas', ['firma' => $fV]);
ok('marque vide : #3D5AFE, texte blanc, sans logo', $hv['couleur'] === '#3D5AFE' && $hv['texte_bouton'] === '#FFFFFF' && $hv['logo'] === null && $hv['nom'] === 'Studio Vide', $hv);
$r = wsm_ai_email($pdo, 'solde_bas', 'vide@exemple.test', ['entreprise' => 'Studio Vide', 'solde' => '8,00', 'seuil' => '10,00', 'lien' => 'https://x.test/recharge'], ['firma' => $fV]);
$m = $dernier();
ok('marque vide : envoyé, nom en texte, pas de cid:logo, aucune image', $r === true && str_contains($m['html'], 'Studio Vide') && !str_contains($m['html'], 'cid:logo') && $m['images'] === []);
ok('marque vide : #3D5AFE dans le HTML', str_contains($m['html'], '#3D5AFE'));

// Entreprise sans marque (marque_id = 0) et marque disparue : Trooper.
ok('sans marque : Trooper', wsm_ai_email_habillage($pdo, 'solde_bas', ['firma' => ['id' => 0, 'nom' => 'X', 'marque_id' => 0]])['nom'] === 'Trooper');
ok('marque inconnue : Trooper', wsm_ai_email_habillage($pdo, 'solde_bas', ['marque_id' => 999999])['nom'] === 'Trooper');
// Une couleur de charte abîmée en base : le défaut.
$pdo->prepare("UPDATE wsm_ai_chartes SET couleurs_json = ? WHERE marque_id = ?")->execute(['[{"hex":"red;background:url(x)"}]', $mJ]);
ok('couleur abîmée : #3D5AFE', wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fJ])['couleur'] === '#3D5AFE');
$charte($mJ, ['#FFD400', '#111111']);

// Marque « trooper » : même avec une entreprise, gabarit Trooper.
$ht = wsm_ai_email_habillage($pdo, 'connexion', ['firma' => $fJ]);
ok('trooper : nom Trooper, #3D5AFE, blanc, sans logo', $ht['nom'] === 'Trooper' && $ht['couleur'] === '#3D5AFE' && $ht['texte_bouton'] === '#FFFFFF' && $ht['logo'] === null, $ht);
$r = wsm_ai_email($pdo, 'connexion', 'jaune@exemple.test', ['lien' => 'https://x.test/l?j=abc'], []);
$m = $dernier();
ok('trooper : envoyé, sans cid:logo, bouton Se connecter', $r === true && !str_contains($m['html'], 'cid:logo') && str_contains($m['html'], '>' . wsm_ai_t('Se connecter') . '</a>'));

// Marque invitante : celle de ctx.marque_id.
$hi = wsm_ai_email_habillage($pdo, 'marque_invitation', ['marque_id' => $mJ]);
ok('invitante : la marque qui invite', $hi['nom'] === 'Fleurs « Jaune » & Co' && $hi['couleur'] === '#FFD400' && $hi['pied'] === '', $hi);

// Repli du logo : principal en WebP (refusé), clair en PNG.
$idW = wsm_ai_firma_creer($pdo, 'Logo WebP', 'webp@exemple.test', 'essai');
$fW = wsm_ai_firma($pdo, $idW);
$logo((int) $fW['marque_id'], 'logo_principal', 'RIFF0000WEBPVP8 ', 'webp', 'image/webp');
$lC = $logo((int) $fW['marque_id'], 'logo_clair', $pngImg(80, 30), 'png', 'image/png');
ok('logo : principal WebP illisible écarté, clair PNG pris', (wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fW])['logo']['chemin'] ?? '') === $lC['chemin']);
unlink($lC['chemin']);
ok('logo : fichier absent, nom en texte', wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fW])['logo'] === null);
// La médiathèque range les logos en WebP quand GD le sait : converti en PNG pour l'e-mail, dans le cache privé.
$imW = imagecreatetruecolor(90, 30); imagefilledrectangle($imW, 0, 0, 89, 29, 0xAA3311);
ob_start(); imagewebp($imW); $webp = (string) ob_get_clean();
$lW = $logo((int) $fW['marque_id'], 'logo_principal', $webp, 'webp', 'image/webp');
$hw = wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fW]);
$cw = (string) ($hw['logo']['chemin'] ?? '');
ok('logo WebP : converti en PNG dans le cache privé, même taille', $cw !== '' && str_starts_with($cw, $mediaDir . '/cache-email/') && $hw['logo']['mime'] === 'image/png'
    && getimagesize($cw)[2] === IMAGETYPE_PNG && getimagesize($cw)[0] === 90, $hw['logo']);
// Un SVG (jamais rendu sur le serveur) : écarté.
$logo((int) $fW['marque_id'], 'logo_principal', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>', 'png', 'image/png');
ok('logo SVG : écarté, nom en texte', wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fW])['logo'] === null);

// Logo de plus de 200 Ko : réduit à 400 px dans le cache privé, refait quand le logo change.
$idG = wsm_ai_firma_creer($pdo, 'Gros Logo', 'gros@exemple.test', 'essai');
$fG = wsm_ai_firma($pdo, $idG);
$gros = $pngImg(700, 400, true);
$lG = $logo((int) $fG['marque_id'], 'logo_principal', $gros, 'png', 'image/png');
$hg = wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fG]);
$cg = (string) ($hg['logo']['chemin'] ?? '');
ok('gros logo : plus de 200 Ko au départ', strlen($gros) > 200 * 1024, strlen($gros));
ok('gros logo : copie réduite dans le dossier privé des médias', $cg !== '' && $cg !== $lG['chemin'] && str_starts_with($cg, $mediaDir . '/') && is_file($cg), $cg);
ok('gros logo : 400 px de large, PNG', $cg !== '' && getimagesize($cg)[0] === 400 && $hg['logo']['mime'] === 'image/png');
ok('gros logo : le cache resservi tel quel', (wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fG])['logo']['chemin'] ?? '') === $cg);
touch($lG['chemin'], time() + 10); clearstatcache();
$cg2 = (string) (wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fG])['logo']['chemin'] ?? '');
ok('gros logo : refait quand le fichier change, l\'ancien effacé', $cg2 !== '' && $cg2 !== $cg && is_file($cg2) && !is_file($cg), [$cg, $cg2]);

// Noms hostiles (Review Focus 4) : échappés dans le HTML, tels quels dans le texte.
$idH = wsm_ai_firma_creer($pdo, 'A<script>&B', 'hostile@exemple.test', 'essai');
$fH = wsm_ai_firma($pdo, $idH);
$vH = ['entreprise' => 'A<script>&B', 'date' => '3 janv. 2027', 'lien' => 'https://x.test/abo'];
$r = wsm_ai_email($pdo, 'essai_fin', 'hostile@exemple.test', $vH, ['firma' => $fH]);
$m = $dernier();
ok('hostile : nom de la marque échappé dans le HTML', $r === true && str_contains($m['html'], 'A&lt;script&gt;&amp;B'));
ok('hostile : aucune balise <script> dans le HTML', !str_contains($m['html'], '<script'));
ok('hostile : tel quel dans le texte', str_contains($m['body'], 'A<script>&B') && $m['body'] === wsm_ai_email_textes($pdo, 'essai_fin', $vH)['corps']);
$hh = wsm_ai_email_html(wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fH]), 'Sujet <b>&', "x\"><img src=x onerror=alert(1)>\nhttps://x.test/?a=\"><b>", null);
ok('hostile : corps et sujet échappés, lien compris', !str_contains($hh, '<img src=x') && !str_contains($hh, '<b>') && str_contains($hh, 'Sujet &lt;b&gt;&amp;'));

// Budget avec un poste : Troop dans l'humeur du budget.
$pdo->prepare("INSERT INTO wsm_ai_postes (firma_id, agent_kod, statut, origine, credits_mois) VALUES (?, 'acheteur', 'actif', 'essai', 100)")->execute([$idJ]);
$pA = wsm_ai_poste($pdo, $idJ, (int) $pdo->lastInsertId());
$pdo->prepare("INSERT INTO wsm_ai_conso (firma_id, agent_kod, mois, credits) VALUES (?, 'acheteur', ?, 85)")->execute([$idJ, date('Y-m')]);
$hum = wsm_ai_budget($pdo, $fJ, $pA)['humeur'];
$hb = wsm_ai_email_habillage($pdo, 'budget', ['firma' => $fJ, 'poste' => $pA]);
ok('budget : humeur au-delà de H1', $hum > 1, $hum);
ok('budget : Troop = PNG du poste dans son humeur', $hb['troop'] !== null && str_ends_with($hb['troop']['chemin'], "/obrazy/postes-png/acheteur-h$hum.png") && is_file($hb['troop']['chemin']) && $hb['troop']['mime'] === 'image/png', $hb['troop']);
ok('budget : nom de l\'agent', $hb['agent'] === $pA['agent']['nom'] && $hb['agent'] !== '', $hb['agent']);
$vB = ['seuil' => 80, 'agent' => $pA['agent']['nom'], 'detail' => 'Acheteur : 85 % du budget utilisé.', 'lien' => 'https://x.test/conso'];
$r = wsm_ai_email($pdo, 'budget', 'jaune@exemple.test', $vB, ['firma' => $fJ, 'poste' => $pA]);
$m = $dernier();
ok('budget : cid:troop à 120 px', $r === true && (bool) preg_match('/<img[^>]+src="cid:troop"[^>]+width="120"/', $m['html']));
ok('budget : images logo et troop', array_column($m['images'], 'cid') === ['logo', 'troop'], $m['images']);
ok('budget : nom de l\'agent dans le HTML', str_contains($m['html'], htmlspecialchars($pA['agent']['nom'], ENT_QUOTES)));
ok('budget : related porte Troop', str_contains(wsm_mail_body($m), 'Content-ID: <troop>'));
ok('budget : bouton Voir la consommation après le corps', str_contains($m['html'], '>' . wsm_ai_t('Voir la consommation') . '</a>'));
ok('budget : texte = T2', $m['body'] === wsm_ai_email_textes($pdo, 'budget', $vB)['corps']);
// Le poste « commercial » a un dessin à lui.
$pdo->prepare("INSERT INTO wsm_ai_postes (firma_id, agent_kod, statut, origine, credits_mois) VALUES (?, 'commercial', 'actif', 'essai', 100)")->execute([$idJ]);
$pCo = wsm_ai_poste($pdo, $idJ, (int) $pdo->lastInsertId());
ok('budget : commercial, commercial-fr.png', str_ends_with((string) (wsm_ai_email_habillage($pdo, 'budget', ['firma' => $fJ, 'poste' => $pCo])['troop']['chemin'] ?? ''), '/postes-png/commercial-fr.png'));
// agents_prets sans poste : Troop assistant de direction, ravi.
$hp = wsm_ai_email_habillage($pdo, 'agents_prets', ['firma' => $fJ]);
ok('agents_prets sans poste : assistant-direction-h1.png, sans nom d\'agent', str_ends_with((string) ($hp['troop']['chemin'] ?? ''), '/postes-png/assistant-direction-h1.png') && $hp['agent'] === '', $hp['troop']);
ok('type sans troop : pas de Troop même avec un poste', wsm_ai_email_habillage($pdo, 'solde_bas', ['firma' => $fJ, 'poste' => $pA])['troop'] === null);
$ap = wsm_ai_email_html($hb, 'S', 'Corps', null, true);
ok('aperçu : Troop en data:', str_contains($ap, 'src="data:image/png;base64,' . base64_encode((string) file_get_contents($hb['troop']['chemin'])) . '"'));

// Logo effacé entre la file et l'envoi (Review Focus 3, avec T1) : l'e-mail part sans lui.
$lE = $logo((int) $fV['marque_id'], 'logo_principal', $pngImg(120, 40), 'png', 'image/png');
$corpsEnvoye = null;
wsm_mail_transport(function (array $mm) use (&$captured, &$corpsEnvoye, $lE) {
    @unlink($lE['chemin']);                 // supprimé après la mise en file, avant la lecture des images
    $corpsEnvoye = wsm_mail_body($mm);
    $captured[] = $mm; return [true, ''];
});
$r = wsm_ai_email($pdo, 'solde_bas', 'vide@exemple.test', ['entreprise' => 'Studio Vide', 'solde' => '8,00', 'seuil' => '10,00', 'lien' => 'https://x.test/recharge'], ['firma' => $fV]);
$m = $dernier();
ok('logo effacé : la file portait le logo', str_contains($m['html'], 'cid:logo') && count($m['images']) === 1);
ok('logo effacé : envoyé sans image, sans erreur', $r === true && is_string($corpsEnvoye) && !str_contains($corpsEnvoye, 'Content-ID') && str_contains($corpsEnvoye, 'text/html'));
wsm_mail_transport(function (array $mm) use (&$captured) { $captured[] = $mm; return [true, '']; });

// Échec de la mise en page : texte seul, toujours vrai.
$GLOBALS['wsm_ai_email_casse'] = true;
$journal = ini_set('error_log', "$tmp/php.log");
$vC = ['lien' => 'https://x.test/l?j=casse'];
$r = wsm_ai_email($pdo, 'connexion', 'casse@exemple.test', $vC, ['firma' => $fJ]);
$m = $dernier();
unset($GLOBALS['wsm_ai_email_casse']);
ini_set('error_log', (string) $journal);
ok('gabarit cassé : envoyé en texte seul, vrai', $r === true && ($m['html'] ?? '') === '' && $m['images'] === [] && $m['body'] === wsm_ai_email_textes($pdo, 'connexion', $vC)['corps']);
ok('gabarit cassé : text/plain', str_starts_with(wsm_mail_headers($m)['Content-Type'], 'text/plain'));
ok('gabarit cassé : la cause est journalisée', str_contains((string) @file_get_contents("$tmp/php.log"), 'mise en page'));

// Même clé que wsm_ai_mail : un événement ne part qu'une fois ; mêmes champs de file.
$n0 = count($captured);
$r1 = wsm_ai_email($pdo, 'connexion', 'cle@exemple.test', ['lien' => 'https://x.test/k'], [], 'e2e:cle1');
$r2 = wsm_ai_email($pdo, 'connexion', 'cle@exemple.test', ['lien' => 'https://x.test/k'], [], 'e2e:cle1');
ok('clé : premier vrai, second faux, un seul envoi', $r1 === true && $r2 === false && count($captured) === $n0 + 1);
$row = $pdo->query("SELECT template_code, event_key, actor, status FROM wsm_messages WHERE event_key = 'trooper:e2e:cle1'")->fetch(PDO::FETCH_ASSOC);
ok('clé : file comme wsm_ai_mail (trooper, trooper:<clé>, wyslana)', $row && $row['template_code'] === 'trooper' && $row['actor'] === 'trooper' && $row['status'] === 'wyslana', $row);
ok('adresse invalide : faux, comme wsm_ai_mail', wsm_ai_email($pdo, 'connexion', 'pas-une-adresse', ['lien' => 'https://x.test/k']) === false);
ok('type inconnu : faux, sans exception', wsm_ai_email($pdo, 'inconnu', 'a@b.test', []) === false);

echo "\n-- 3b. garde-fous : images démesurées, cache des logos effacé avec eux --\n";
// Un PNG au IHDR forgé : petit sur disque, dimensions énormes annoncées ; rembourré au-delà de 200 Ko (chemin GD).
$pngForge = function (int $w, int $h, int $bourre = 210 * 1024): string {
    $chunk = fn(string $t, string $d) => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));
    return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0))
         . $chunk('tEXt', "Comment\0" . str_repeat('a', $bourre)) . $chunk('IDAT', gzcompress("\0\0\0\0")) . $chunk('IEND', '');
};
$idB = wsm_ai_firma_creer($pdo, 'Bombe Logo', 'bombe@exemple.test', 'essai');
$fB = wsm_ai_firma($pdo, $idB);
$lB = $logo((int) $fB['marque_id'], 'logo_principal', $pngForge(40000, 40000), 'png', 'image/png');
ok('bombe : getimagesize annonce 40000 x 40000', (getimagesize($lB['chemin'])[0] ?? 0) === 40000);
ok('bombe : plus de 16 Mpx, pas de logo', wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fB])['logo'] === null);
$r = wsm_ai_email($pdo, 'essai_fin', 'bombe@exemple.test', ['entreprise' => 'Bombe Logo', 'date' => 'd', 'lien' => 'https://x.test/a'], ['firma' => $fB]);
$m = $dernier();
ok('bombe : l\'e-mail part, nom en texte, sans image', $r === true && str_contains($m['html'], 'Bombe Logo') && !str_contains($m['html'], 'cid:logo') && $m['images'] === []);
// Un vrai WebP uni de 4100 x 4100 (16,8 Mpx) : quelques Ko sur disque, que GD décoderait en 67 Mo.
$webpUni = function (int $w, int $h): string {
    $im = imagecreatetruecolor($w, $h); imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, 0x33AA55);
    ob_start(); imagewebp($im, null, 80); imagedestroy($im); return (string) ob_get_clean();
};
$wGros = $webpUni(4100, 4100);
$lWg = $logo((int) $fB['marque_id'], 'logo_principal', $wGros, 'webp', 'image/webp');
ok('bombe WebP : petit fichier (moins de 200 Ko), 16,8 Mpx annoncés', strlen($wGros) < 200 * 1024 && getimagesize($lWg['chemin'])[0] === 4100, strlen($wGros));
ok('bombe WebP : plus de 16 Mpx, pas de logo', wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fB])['logo'] === null);
// Sous le plafond de pixels (9 Mpx) mais au-delà de la mémoire restante : écarté avant GD. Sans le garde-fou,
// imagecreatefromwebp réserverait 36 Mo sous une limite de +32 Mo : erreur fatale, e-mail perdu.
$lM = $logo((int) $fB['marque_id'], 'logo_principal', $webpUni(3000, 3000), 'webp', 'image/webp');
$limite = ini_get('memory_limit');
ini_set('memory_limit', (string) (memory_get_usage() + 32 * 1048576));
$avecPeu = wsm_ai_email_logo_fichier(wsm_ai_media($pdo, $lM['id']));
$rPeu = wsm_ai_email($pdo, 'essai_fin', 'bombe@exemple.test', ['entreprise' => 'Bombe Logo', 'date' => 'd', 'lien' => 'https://x.test/b'], ['firma' => $fB]);
ini_set('memory_limit', (string) $limite);
ok('mémoire : 9 Mpx sous une limite serrée, pas de logo, pas d\'erreur fatale', $avecPeu === null);
ok('mémoire : l\'e-mail part quand même, nom en texte', $rPeu === true && !str_contains($dernier()['html'], 'cid:logo') && str_contains($dernier()['html'], 'Bombe Logo'));
ok('mémoire : avec assez de mémoire, le même logo est converti', ($aise = wsm_ai_email_logo_fichier(wsm_ai_media($pdo, $lM['id']))) !== null && getimagesize($aise['chemin'])[0] === 3000);
ok('mémoire : estimation', wsm_ai_email_memoire_suffit(1024) && !wsm_ai_email_memoire_suffit(PHP_INT_MAX >> 2) || ini_get('memory_limit') === '-1');
ok('mémoire : sans limite (-1), toujours assez', (function () { $l = ini_get('memory_limit'); ini_set('memory_limit', '-1'); $r = wsm_ai_email_memoire_suffit(PHP_INT_MAX >> 2); ini_set('memory_limit', (string) $l); return $r; })());

// Le cache des logos part avec le média (suppression dans la médiathèque).
$cacheDe = fn(array $l) => glob($mediaDir . '/cache-email/*-' . pathinfo($l['chemin'], PATHINFO_FILENAME) . '-*') ?: [];
$idS = wsm_ai_firma_creer($pdo, 'Logo Supprime', 'suppr@exemple.test', 'essai');
$fS = wsm_ai_firma($pdo, $idS);
$lS = $logo((int) $fS['marque_id'], 'logo_principal', $pngImg(700, 400, true), 'png', 'image/png');
$cS = (string) (wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fS])['logo']['chemin'] ?? '');
ok('suppression : une copie en cache existe', $cS !== '' && is_file($cS) && count($cacheDe($lS)) === 1, $cS);
// Un fichier temporaire d'une autre requête en cours n'est pas effacé par le ménage des anciennes copies…
$tmpAutre = $cS . '.tmp-deadbeef'; file_put_contents($tmpAutre, 'x');
touch($lS['chemin'], time() + 20); clearstatcache();
$cS2 = (string) (wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fS])['logo']['chemin'] ?? '');
ok('ménage : l\'ancienne copie effacée, le .tmp- d\'une autre requête gardé', $cS2 !== $cS && !is_file($cS) && is_file($cS2) && is_file($tmpAutre));
$mS = wsm_ai_membre($pdo, $idS, 'suppr@exemple.test');
[$okS, $msgS] = wsm_ai_media_supprimer($pdo, $fS, $mS, $lS['id']);
ok('suppression : média supprimé', $okS === true, $msgS);
ok('suppression : plus aucune copie en cache (ni temporaire)', $cacheDe($lS) === [] && !is_file($cS2), $cacheDe($lS));
ok('suppression : la copie d\'un autre logo reste', is_file((string) (wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fG])['logo']['chemin'] ?? '')));

// Le cache part aussi à la purge de l'entreprise (dernier client de la marque : les médias de la marque sont effacés).
$idP = wsm_ai_firma_creer($pdo, 'Logo Purge', 'purge@exemple.test', 'essai');
$fP = wsm_ai_firma($pdo, $idP);
$lP = $logo((int) $fP['marque_id'], 'logo_principal', $pngImg(700, 400, true), 'png', 'image/png');
$cP = (string) (wsm_ai_email_habillage($pdo, 'essai_fin', ['firma' => $fP])['logo']['chemin'] ?? '');
ok('purge : une copie en cache existe', $cP !== '' && is_file($cP));
[$okP, $msgP] = wsm_ai_purger($pdo, $idP, 'e2e', 'test');
ok('purge : faite, logo effacé', $okP === true && !is_file($lP['chemin']), $msgP);
ok('purge : plus aucune copie en cache', $cacheDe($lP) === [] && !is_file($cP), $cacheDe($lP));

echo "\n-- 4. les 13 envois passent au gabarit --\n";
// Chaque flux est déclenché par sa fonction publique ; l'e-mail capturé porte du HTML et le même texte qu'avant.
$envoyes = function (callable $f) use (&$captured): array { $n = count($captured); $f(); return array_slice($captured, $n); };
$un = function (string $label, array $mm, ?string $contient = null) {
    $m = $mm[0] ?? null;
    ok("$label : un seul e-mail, HTML présent", count($mm) === 1 && is_array($m) && ($m['html'] ?? '') !== '' && str_contains($m['html'], '<html'), count($mm));
    return $m;
};
$idF = wsm_ai_firma_creer($pdo, 'Tulipes 4', 'prop@tulipes4.test', 'abonne', 'Alice');
$fF = fn() => wsm_ai_firma($pdo, $idF);
$propF = wsm_ai_membre($pdo, $idF, 'prop@tulipes4.test');

// 1. membre_invitation_lien (SMS inactif) puis membre_invitation (SMS actif)
$mm = $envoyes(fn() => wsm_ai_membre_enregistrer($pdo, $fF(), $propF, 'lien4@tulipes4.test', 'Lou', 'collaborateur', [], false));
$m = $un('invitation (lien)', $mm);
ok('invitation (lien) : texte « Pour vous connecter »', str_contains($m['body'], 'Pour vous connecter (lien valable 72 heures'));
wsm_config_overlay(['smsapi' => ['token' => 't', 'nadawca' => 'Trooper']]);
$mm = $envoyes(fn() => wsm_ai_membre_enregistrer($pdo, $fF(), $propF, 'sms4@tulipes4.test', 'Sam', 'collaborateur', [], false));
$m = $un('invitation (SMS)', $mm);
ok('invitation (SMS) : texte « Pour accepter »', str_contains($m['body'], 'Pour accepter (lien valable 72 heures'));
wsm_config_overlay(['smsapi' => ['token' => '', 'nadawca' => '']]);

// 2. connexion : couleur Trooper
$mm = $envoyes(fn() => wsm_ai_connexion_demander($pdo, 'prop@tulipes4.test', '9.9.9.1'));
$m = $un('connexion', $mm);
ok('connexion : couleur Trooper #3D5AFE', str_contains($m['html'], '#3D5AFE'));
ok('connexion : texte inchangé', str_starts_with($m['body'], "Bonjour,\n\nVoici votre lien de connexion à Trooper (valable 30 minutes") && $m['subject'] === 'Votre lien de connexion Trooper');

// 3. essai_confirmation
$mm = $envoyes(fn() => wsm_ai_essai_inscrire($pdo, ['email' => 'essai4@tulipes4.test', 'nom' => 'Eva', 'entreprise' => 'Essai Quatre', 'agents' => ['commercial'], 'accepte' => 1], '9.9.9.2'));
$m = $un('essai_confirmation', $mm);
ok('essai_confirmation : salutation et entreprise dans le texte', str_contains($m['body'], 'Essai Quatre') && str_contains($m['subject'], 'Confirmez votre essai Trooper'));

// 4. agents_prets : par une commande payée (nouvelle adresse)
$cmd = function (string $email, array $lignes) use ($pdo): int {
    static $n = 0; $n++;
    $pdo->prepare("INSERT INTO wsm_orders (code, access_token, email, first_name, last_name, company, lang, status, payment_status, created_at, updated_at)
                   VALUES (?, ?, ?, 'Ana', 'A', 'Alpha', 'fr', 'nowe', 'oczekuje', datetime('now'), datetime('now'))")
        ->execute(['TR-E4-' . $n, bin2hex(random_bytes(8)), $email]);
    $id = (int) $pdo->lastInsertId();
    foreach ($lignes as [$prod, $qty]) {
        $pdo->prepare("INSERT INTO wsm_order_items (order_id, product_id, name, qty, unit_gross, line_gross) VALUES (?,?,?,?,24900,?)")
            ->execute([$id, $prod, $prod, $qty, 24900 * $qty]);
    }
    return $id;
};
$oid = $cmd('prets4@tulipes4.test', [['tr-agent-commercial', 1]]);
$mm = $envoyes(function () use ($pdo, $oid) { wsm_order_mark_paid($pdo, $oid, 'e2e'); wsm_ai_sur_paiement($pdo, $oid); });
$mm = array_values(array_filter($mm, fn($x) => ($x['subject'] ?? '') === 'Vos agents Trooper sont prêts'));
$m = $un('agents_prets', $mm);
ok('agents_prets : cid:troop, texte avec le code de commande', str_contains($m['html'], 'cid:troop') && str_contains($m['body'], 'TR-E4-') && str_contains($m['body'], 'créé pour vous'));

// 5. budget : poste à 98 % de son budget
$pB = wsm_ai_poste_assurer($pdo, $idF, 'commercial', 'abonnement', 100);
$pdo->prepare("UPDATE wsm_ai_postes SET statut = 'actif', valide_jusqu = '2099-01-01 00:00:00' WHERE id = ?")->execute([$pB]);
wsm_ai_conso_ajouter($pdo, $idF, 'commercial', 'x', 98, 0, 0, 0);
$mm = $envoyes(fn() => wsm_ai_alertes_budget($pdo, $fF(), wsm_ai_poste($pdo, $idF, $pB)));
$m = $un('budget', $mm);
ok('budget : contient cid:troop, texte « Détail : »', str_contains($m['html'], 'cid:troop') && str_contains($m['body'], 'Détail : ') && str_contains($m['subject'], '80 % du budget'), $m['subject'] ?? null);
ok('budget : une image troop jointe', count($m['images'] ?? []) >= 1 && in_array('troop', array_column($m['images'], 'cid'), true));

// 6. essai_fin, essai_rappel (3 jours), essai_rappel_veille (1 jour) : par l'horloge
$idT = wsm_ai_firma_creer($pdo, 'Essai Fin 4', 'fin4@tulipes4.test', 'essai');
$pdo->prepare("UPDATE wsm_ai_firmy SET essai_debut = ?, essai_fin = ? WHERE id = ?")->execute([wsm_ai_maintenant(), wsm_ai_maintenant(time() - 60), $idT]);
$mm = $envoyes(fn() => wsm_ai_zegar($pdo));
$mm = array_values(array_filter($mm, fn($x) => $x['to'] === 'fin4@tulipes4.test'));
$m = $un('essai_fin', $mm);
ok('essai_fin : texte inchangé', $m['subject'] === 'Votre essai Trooper est terminé' && str_contains($m['body'], 'est terminé : les nouvelles tâches'));
$idR3 = wsm_ai_firma_creer($pdo, 'Rappel Trois', 'r3@tulipes4.test', 'essai');
$pdo->prepare("UPDATE wsm_ai_firmy SET essai_debut = ?, essai_fin = ? WHERE id = ?")->execute([wsm_ai_maintenant(), wsm_ai_maintenant(time() + 3 * 86400 - 600), $idR3]);
$idR1 = wsm_ai_firma_creer($pdo, 'Rappel Un', 'r1@tulipes4.test', 'essai');
$pdo->prepare("UPDATE wsm_ai_firmy SET essai_debut = ?, essai_fin = ? WHERE id = ?")->execute([wsm_ai_maintenant(), wsm_ai_maintenant(time() + 86400 - 600), $idR1]);
$mm = $envoyes(fn() => wsm_ai_zegar($pdo));
$m3 = $un('essai_rappel', array_values(array_filter($mm, fn($x) => $x['to'] === 'r3@tulipes4.test')));
$m1 = $un('essai_rappel_veille', array_values(array_filter($mm, fn($x) => $x['to'] === 'r1@tulipes4.test')));
ok('rappels : sujets pluriel et singulier conservés', $m3['subject'] === 'Trooper : votre essai se termine dans 3 jours' && $m1['subject'] === 'Trooper : votre essai se termine dans 1 jour', [$m3['subject'] ?? null, $m1['subject'] ?? null]);

// 7. recharge_auto_echec, 8. solde_bas
$pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1 WHERE id = ?")->execute([$idF]);
$mm = $envoyes(fn() => wsm_ai_solde_auto_echec($pdo, $fF(), null, 'refusée'));
$m = $un('recharge_auto_echec', $mm);
ok('recharge_auto_echec : texte inchangé', $m['subject'] === 'Trooper : la recharge automatique a échoué' && str_contains($m['body'], 'a échoué (refusée)'));
$idL4 = wsm_ai_firma_creer($pdo, 'Solde Bas 4', 'sb4@tulipes4.test', 'abonne', 'Bob');
wsm_ai_solde_mouvement($pdo, $idL4, 'recharge', 1000, 'stripe:e4', '', 'stripe');   // 10 zł, sous le seuil de 50 zł
$mm = $envoyes(fn() => wsm_ai_solde_alerte($pdo, wsm_ai_firma($pdo, $idL4)));
$m = $un('solde_bas', $mm);
ok('solde_bas : texte inchangé', str_contains($m['subject'], 'solde bas, 10,00 zł') && str_contains($m['body'], 'sous le seuil de'), $m['subject'] ?? null);

// 9. marque_invitation : la couleur de la marque qui invite
$idM = wsm_ai_firma_creer($pdo, 'Franchiseur 4', 'franch4@tulipes4.test', 'abonne', 'Fred');
$fM = wsm_ai_firma($pdo, $idM);
$charte((int) $fM['marque_id'], ['#C0392B']);
$mM = wsm_ai_membre($pdo, $idM, 'franch4@tulipes4.test');
$mm = $envoyes(function () use ($pdo, $fM, $mM, &$rInv) { $rInv = wsm_ai_invitation_creer($pdo, $fM, $mM, 'franchise4@tulipes4.test', 'Franchisé 4', []); });
$m = $un('marque_invitation', $mm);
ok('marque_invitation : invitation créée', ($rInv[0] ?? false) === true, $rInv);
ok('marque_invitation : couleur de la marque qui invite', str_contains($m['html'], '#C0392B') && !str_contains($m['html'], '#3D5AFE'));

// 10. email_verifier : couleur Trooper
$mm = $envoyes(fn() => wsm_ai_email_verifier_envoyer($pdo, 'verif4@tulipes4.test'));
$m = $un('email_verifier', $mm);
ok('email_verifier : couleur Trooper', str_contains($m['html'], '#3D5AFE') && str_contains($m['body'], 'confirmer votre adresse e-mail sur Trooper'));

// ---------------------------------------------------------------------------
// 5. Écran de la console « E-maile Trooper » (emaile.php), contrôles de source
// ---------------------------------------------------------------------------
echo "\n-- 5. console : emaile.php --\n";
$bo = dirname(__DIR__, 2);
$srcE = (string) @file_get_contents($bo . '/emaile.php');
ok('emaile.php existe', $srcE !== '');
ok('emaile.php : enregistre par la bibliothèque, jeton vérifié, échappement h(', str_contains($srcE, 'wsm_ai_email_modele_enregistrer(') && str_contains($srcE, 'wsm_ai_email_modele_effacer(') && str_contains($srcE, 'console_csrf_ok()') && str_contains($srcE, 'h('));
ok('emaile.php : écritures réservées à l\'administrateur', str_contains($srcE, '$isAdmin'));
ok('emaile.php : aperçu dans un iframe sandbox sans allow-scripts', str_contains($srcE, '<iframe sandbox') && !str_contains($srcE, 'allow-scripts') && str_contains($srcE, 'srcdoc='));
ok('emaile.php : aperçu en mode data: (apercu = true)', str_contains($srcE, 'wsm_ai_email_html(') && str_contains($srcE, ', true)'));
ok('emaile.php : sans tiret cadratin', !str_contains($srcE, "\u{2014}"));
$lintE = shell_exec('php -l ' . escapeshellarg($bo . '/emaile.php') . ' 2>&1');
ok('emaile.php : syntaxe valide', str_contains((string) $lintE, 'No syntax errors'), $lintE);
$srcC = (string) file_get_contents($bo . '/console.php');
ok('menu : emaile.php après marki.php', preg_match("/'marki\.php'\s*=>\s*'[^']*',\s*'emaile\.php'\s*=>\s*'E-maile Trooper'/", $srcC) === 1);
$srcL = (string) file_get_contents(dirname(__DIR__, 3) . '/trooper/lib.php');
ok('journal : libellés email_modele et email_modele_reset', str_contains($srcL, "'email_modele' =>") && str_contains($srcL, "'email_modele_reset' =>"));

// Plus aucun appel direct à wsm_ai_mail() hors du gabarit (agenci_emails.php) et de sa définition.
$restes = [];
$fichiers = glob(dirname(__DIR__) . '/*.php') ?: [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/trooper', FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() === 'php') $fichiers[] = $f->getPathname();
}
foreach ($fichiers as $fichier) {
    if (basename($fichier) === 'agenci_emails.php') continue;
    foreach (file($fichier) as $i => $ligne) {
        if (str_contains($ligne, 'wsm_ai_mail(') && !str_contains($ligne, 'function wsm_ai_mail(')) $restes[] = basename($fichier) . ':' . ($i + 1);
    }
}
ok('plus aucun appel direct à wsm_ai_mail() hors agenci_emails.php', $restes === [], $restes);

echo "\n$pass réussis, $fail échoués\n";
exit($fail ? 1 : 0);
