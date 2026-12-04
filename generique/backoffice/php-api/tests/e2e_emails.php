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

echo "\n$pass réussis, $fail échoués\n";
exit($fail ? 1 : 0);
