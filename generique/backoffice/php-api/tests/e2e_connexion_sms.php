<?php
// ============================================================================
//  e2e_connexion_sms.php, la bibliothèque des codes SMS de l'espace client
//  Trooper et le numéro des membres. SMS capturés dans un fichier, e-mails
//  dans un tableau ; base SQLite temporaire.
//  Usage : php tests/e2e_connexion_sms.php
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$tmp = sys_get_temp_dir() . '/wsm-connexion-sms-' . getmypid();
@mkdir("$tmp/media", 0775, true);
putenv("WSM_SQLITE_PATH=$tmp/base.sqlite");
putenv('WSM_DB_ENGINE=sqlite');
putenv("WSM_MEDIA_DIR=$tmp/media");
putenv("WSM_DATA_DIR=$tmp");
$fichier = "$tmp/sms.txt";
putenv("WSM_AI_SMS_FICHIER=$fichier");
register_shutdown_function(fn() => shell_exec('rm -rf ' . escapeshellarg($tmp)));

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/delivery.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/katalog.php';
require_once dirname(__DIR__) . '/shop.php';
require_once dirname(__DIR__) . '/mail.php';
require_once dirname(__DIR__) . '/agenci.php';
wsm_config_overlay(['shop_url' => 'https://trooper.test/shop', 'anthropic_api_key' => '',
                    'smsapi' => ['token' => 't', 'nadawca' => 'Trooper']]);
$pdo = wsm_bootstrap();
wsm_ai_pret($pdo);

$mails = [];
wsm_mail_transport(function (array $m) use (&$mails) { $mails[] = $m; return [true, '']; });

// Un SMS = « numéro TAB texte » ; le texte peut avoir des retours à la ligne (ligne @hôte).
$sms = fn(): array => is_file($fichier) && trim((string) file_get_contents($fichier)) !== '' ? preg_split('/\n(?=\+\d)/', trim((string) file_get_contents($fichier))) : [];
$dernier_code = function (string $tel) use ($sms): string {
    foreach (array_reverse($sms()) as $l) {
        [$t, $txt] = explode("\t", $l, 2) + ['', ''];
        if ($t === $tel && preg_match('/\b(\d{6})\b/', $txt, $m)) return $m[1];
    }
    return '';
};
$nb_codes = fn(): int => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_codes_sms")->fetchColumn();
$ip = '9.9.9.9';

echo "-- numéros --\n";
ok('600 100 200 -> E.164', wsm_ai_tel('600 100 200') === '+48600100200');
ok('0048600100200 -> E.164', wsm_ai_tel('0048600100200') === '+48600100200');
ok('un fixe est refusé', wsm_ai_tel('+48221234567') === '');
ok('du texte est refusé', wsm_ai_tel('abc') === '');
ok('masque', wsm_ai_tel_masque('+48600100200') === '+48 ••• ••200', wsm_ai_tel_masque('+48600100200'));
ok('masque court', wsm_ai_tel_masque('+4812') === '•••');
ok('canal SMS actif', wsm_ai_sms_actif());

echo "\n-- connexion --\n";
ok('numéro inconnu : ok sans SMS', wsm_ai_code_envoyer($pdo, 'connexion', '+48600100200', '', 0, $ip) === 'ok' && $sms() === []);
ok('numéro illisible : tel', wsm_ai_code_envoyer($pdo, 'connexion', 'abc', '', 0, $ip) === 'tel');

$fa = wsm_ai_firma_creer($pdo, 'Firme A', 'a@x.test', 'essai');
ok('tel_poser_email pose le numéro', wsm_ai_tel_poser_email($pdo, 'a@x.test', '+48600100200') === 1);
ok('tel_poser_email ne remplace jamais', wsm_ai_tel_poser_email($pdo, 'a@x.test', '+48600111111') === 0);
ok('envoi connexion', wsm_ai_code_envoyer($pdo, 'connexion', '+48600100200', '', 0, $ip) === 'ok');
$l = $sms();
ok('un SMS part', count($l) === 1, $l);
ok('texte fr et remplissage iPhone', str_contains($l[0] ?? '', 'Trooper : votre code') && str_contains($l[0] ?? '', '@trooper.test #'), $l);
$code = $dernier_code('+48600100200');
ok('code à 6 chiffres', preg_match('/^\d{6}$/', $code) === 1, $code);
$mauvais = $code === '000000' ? '111111' : '000000';
ok('mauvais code : zly', wsm_ai_code_verifier($pdo, 'connexion', '+48600100200', '', $mauvais, $ip)['wynik'] === 'zly');
$r = wsm_ai_code_verifier($pdo, 'connexion', '+48600100200', '', $code, $ip);
ok('bon code : ok, firme de la ligne', $r['wynik'] === 'ok' && $r['firma'] === 0, $r);
ok('deuxième usage : stary', wsm_ai_code_verifier($pdo, 'connexion', '+48600100200', '', $code, $ip)['wynik'] === 'stary');
ok('format invalide : zly', wsm_ai_code_verifier($pdo, 'connexion', '+48600100200', '', 'abc', $ip)['wynik'] === 'zly');

echo "\n-- freins --\n";
$tel2 = '+48600300300';
wsm_ai_firma_creer($pdo, 'Firme T', 't@x.test', 'essai');
wsm_ai_tel_poser_email($pdo, 't@x.test', $tel2);
wsm_ai_code_envoyer($pdo, 'connexion', $tel2, '', 0, '8.8.8.8');
$c = $dernier_code($tel2);
$bon = false;
for ($i = 0; $i < 5; $i++) wsm_ai_code_verifier($pdo, 'connexion', $tel2, '', $c === '123456' ? '654321' : '123456', '8.8.8.1');
ok('5 mauvais codes puis le bon : limit', wsm_ai_code_verifier($pdo, 'connexion', $tel2, '', $c, '8.8.8.1')['wynik'] === 'limit');

$tel3 = '+48600400400';
$r = [];
for ($i = 0; $i < 4; $i++) $r[] = wsm_ai_code_envoyer($pdo, 'connexion', $tel3, '', 0, '7.7.7.' . $i);
ok('4e envoi au même numéro : limit', $r === ['ok', 'ok', 'ok', 'limit'], $r);
$r = [];
for ($i = 0; $i < 11; $i++) $r[] = wsm_ai_code_envoyer($pdo, 'connexion', '+4860050' . sprintf('%04d', $i), '', 0, '6.6.6.6');
ok('11e envoi depuis la même IP : limit', $r[9] === 'ok' && $r[10] === 'limit', $r);
$r = [];
for ($i = 0; $i < 21; $i++) $r[] = wsm_ai_code_verifier($pdo, 'connexion', $tel3, '', '123456', '5.5.5.5')['wynik'];
ok('21e vérification depuis la même IP : limit', $r[19] !== 'limit' && $r[20] === 'limit', $r);

echo "\n-- expiration --\n";
$tel4 = '+48600700700';
wsm_ai_firma_creer($pdo, 'Firme E', 'e@x.test', 'essai');
wsm_ai_tel_poser_email($pdo, 'e@x.test', $tel4);
wsm_ai_code_envoyer($pdo, 'connexion', $tel4, '', 0, '4.4.4.4');
$c4 = $dernier_code($tel4);
$pdo->prepare("UPDATE wsm_ai_codes_sms SET expire = ? WHERE telephone = ?")->execute([time() - 10, $tel4]);
ok('code expiré : stary', wsm_ai_code_verifier($pdo, 'connexion', $tel4, '', $c4, '4.4.4.5')['wynik'] === 'stary');

echo "\n-- textes --\n";
wsm_config_overlay(['shop_url' => 'https://localhost/shop']);
ok('pl', wsm_ai_sms_texte('123456', 'pl') === 'Trooper: Twoj kod 123456, wazny 5 min', wsm_ai_sms_texte('123456', 'pl'));
ok('en', wsm_ai_sms_texte('123456', 'en') === 'Trooper: your code 123456, valid 5 min');
ok('nl', wsm_ai_sms_texte('123456', 'nl') === 'Trooper: uw code 123456, 5 min geldig');
ok('fr', wsm_ai_sms_texte('123456', 'fr') === 'Trooper : votre code 123456, valable 5 min');
ok('langue inconnue : fr', wsm_ai_sms_texte('123456', 'xx') === 'Trooper : votre code 123456, valable 5 min');
wsm_config_overlay(['shop_url' => 'https://trooper.test/shop']);
ok('avec domaine : ligne @hôte', wsm_ai_sms_texte('123456', 'en') === "Trooper: your code 123456, valid 5 min\n\n@trooper.test #123456");

echo "\n-- échec d'envoi --\n";
putenv('WSM_AI_SMS_FICHIER');
wsm_sms_transport(fn($m, $p, $a) => [500, ['error' => 'x'], 'h']);
$av = $nb_codes();
ok('échec : sms', wsm_ai_code_envoyer($pdo, 'connexion', '+48600100200', '', 0, '3.3.3.3') === 'sms');
ok('aucune ligne restante pour ce numéro', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_codes_sms WHERE telephone = '+48600100200'")->fetchColumn() === 0);
putenv("WSM_AI_SMS_FICHIER=$fichier");

echo "\n-- usurpation --\n";
$pdo->prepare("INSERT INTO wsm_ai_membres (firma_id, email, nom, role, statut, postes, peut_valider, created_at) VALUES (?,?,?, 'collaborateur', 'invite', '', 0, ?)")
    ->execute([$fa, 'b@x.test', 'B', wsm_ai_maintenant()]);
$fb = wsm_ai_firma_creer($pdo, 'Firme B', 'b@x.test', 'essai');
$pdo->prepare("UPDATE wsm_ai_membres SET telephone = '+48600999999' WHERE firma_id = ? AND email = 'b@x.test'")->execute([$fb]);
$f = wsm_ai_firmy_du_tel($pdo, '+48600999999');
ok('firmy_du_tel ne contient que B', count($f) === 1 && (int) $f[0]['id'] === $fb && $f[0]['m_email'] === 'b@x.test', $f);

echo "\n-- lien e-mail --\n";
ok('a@x.test sans ligne vide : lien non permis', !wsm_ai_lien_permis($pdo, 'a@x.test'));
ok('email_sans_tel faux', !wsm_ai_email_sans_tel($pdo, 'a@x.test'));
$n = count($mails);
$res = wsm_ai_connexion_demander($pdo, 'a@x.test', '2.2.2.2');
ok('connexion_demander : ok sans mail', $res[0] === true && count($mails) === $n && $res[2] === null, $res);
ok('b@x.test : une ligne sans numéro dans A ? non (B a le sien, A a une ligne vide)', wsm_ai_email_sans_tel($pdo, 'b@x.test') && wsm_ai_lien_permis($pdo, 'b@x.test'));
$pdo->prepare("INSERT INTO wsm_ai_membres (firma_id, email, nom, role, statut, postes, peut_valider, created_at) VALUES (?,?,?, 'collaborateur', 'invite', '', 0, ?)")
    ->execute([$fb, 'a@x.test', 'A', wsm_ai_maintenant()]);
ok('nouvelle ligne invitée sans numéro : lien permis', wsm_ai_lien_permis($pdo, 'a@x.test'));
$res = wsm_ai_connexion_demander($pdo, 'a@x.test', '2.2.2.2');
ok('connexion_demander envoie alors un mail', count($mails) === $n + 1, $res);
wsm_config_overlay(['smsapi' => ['token' => '']]);
ok('SMS inactif : lien permis', !wsm_ai_sms_actif() && wsm_ai_lien_permis($pdo, 'e@x.test'));
wsm_config_overlay(['smsapi' => ['token' => 't']]);

echo "\n-- effacer un numéro --\n";
$fc = wsm_ai_firma_creer($pdo, 'Firme C', 'p@x.test', 'essai');
$ins = $pdo->prepare("INSERT INTO wsm_ai_membres (firma_id, email, nom, role, statut, postes, peut_valider, created_at, telephone) VALUES (?,?,?,?, 'actif', '', 0, ?, ?)");
$ins->execute([$fc, 'ad@x.test', 'Ad', 'admin', wsm_ai_maintenant(), '+48600111222']);
$ins->execute([$fc, 'co@x.test', 'Co', 'collaborateur', wsm_ai_maintenant(), '+48600333444']);
$ins->execute([$fc, 'co2@x.test', 'Co2', 'collaborateur', wsm_ai_maintenant(), '+48600555666']);
$ins->execute([$fa, 'co@x.test', 'Co', 'collaborateur', wsm_ai_maintenant(), '+48600333444']);
$firma = wsm_ai_firma($pdo, $fc);
$id = fn(string $e, int $f = 0) => (int) $pdo->query("SELECT id FROM wsm_ai_membres WHERE email = '$e' AND firma_id = " . ($f ?: $fc))->fetchColumn();
$par = fn(string $e) => wsm_ai_membre($pdo, $fc, $e);
$tel_de = fn(int $i) => (string) $pdo->query("SELECT telephone FROM wsm_ai_membres WHERE id = $i")->fetchColumn();
ok('un collaborateur est refusé', wsm_ai_membre_tel_effacer($pdo, $firma, $par('co@x.test'), $id('co2@x.test'))[0] === false);
ok('l\'admin efface un collaborateur', wsm_ai_membre_tel_effacer($pdo, $firma, $par('ad@x.test'), $id('co@x.test'))[0] === true);
ok('seule la ligne de cette firme est vidée', $tel_de($id('co@x.test')) === '' && $tel_de($id('co@x.test', $fa)) === '+48600333444');
ok('personne n\'efface le propriétaire', wsm_ai_membre_tel_effacer($pdo, $firma, $par('ad@x.test'), $id('p@x.test'))[0] === false
    && wsm_ai_membre_tel_effacer($pdo, $firma, $par('p@x.test'), $id('p@x.test'))[0] === false);
ok('un admin n\'efface pas un admin', wsm_ai_membre_tel_effacer($pdo, $firma, $par('ad@x.test'), $id('ad@x.test'))[0] === false);

echo "\n-- console : effacer un numéro (propriétaire compris) --\n";
$pdo->prepare("UPDATE wsm_ai_membres SET telephone = '+48600111222' WHERE firma_id = ? AND role = 'proprietaire'")->execute([$fc]);
$pdo->prepare("UPDATE wsm_ai_membres SET telephone = '+48600111222' WHERE email = 'p@x.test' AND firma_id <> ?")->execute([$fc]);
$nj = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = $fc AND action = 'tel_efface_console'")->fetchColumn();
ok('lien non permis tant que le propriétaire a un numéro', !wsm_ai_lien_permis($pdo, 'p@x.test'));
ok('la console efface le numéro du propriétaire', wsm_ai_console_tel_effacer($pdo, $fc, $id('p@x.test'), 'ops@x.test') === true);
ok('la ligne du propriétaire est vide', $tel_de($id('p@x.test')) === '');
ok('les autres lignes de la firme sont intactes', $tel_de($id('ad@x.test')) === '+48600111222' && $tel_de($id('co2@x.test')) === '+48600555666');
ok('la ligne d\'une autre firme n\'est pas touchée', $tel_de($id('co@x.test', $fa)) === '+48600333444');
ok('une ligne journal est écrite', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = $fc AND action = 'tel_efface_console'")->fetchColumn() === $nj + 1);
ok('le lien e-mail est permis pour le propriétaire', wsm_ai_lien_permis($pdo, 'p@x.test'));
ok('membre d\'une autre firme : refusé', wsm_ai_console_tel_effacer($pdo, $fc, $id('co@x.test', $fa), 'ops@x.test') === false && $tel_de($id('co@x.test', $fa)) === '+48600333444');
ok('membre inconnu : refusé', wsm_ai_console_tel_effacer($pdo, $fc, 999999, 'ops@x.test') === false);

echo "\n-- numéro vide --\n";
$sans = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_membres WHERE telephone = ''")->fetchColumn();
ok('il existe des lignes sans numéro', $sans > 0);
ok('firmy_du_tel vide : rien', wsm_ai_firmy_du_tel($pdo, '') === []);
ok('tel_changer depuis vide : 0', wsm_ai_tel_changer($pdo, '', '+48600123123') === 0);
ok('tel_changer vers vide : 0', wsm_ai_tel_changer($pdo, '+48600777888', '') === 0);
ok('tel_poser_email vide : 0', wsm_ai_tel_poser_email($pdo, 'a@x.test', '') === 0 && wsm_ai_tel_poser_email($pdo, '', '+48600123123') === 0);
$av = (string) $pdo->query("SELECT GROUP_CONCAT(statut) FROM wsm_ai_membres")->fetchColumn();
wsm_ai_membres_connectes_tel($pdo, '');
ok('connectes_tel vide : rien ne change', (string) $pdo->query("SELECT GROUP_CONCAT(statut) FROM wsm_ai_membres")->fetchColumn() === $av);
ok('lignes sans numéro intactes', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_membres WHERE telephone = ''")->fetchColumn() === $sans);

echo "\n-- concurrence (deux connexions) --\n";
$pdo2 = new PDO('sqlite:' . $tmp . '/base.sqlite');
$pdo2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo2->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$tc = '+48600888999';
wsm_ai_firma_creer($pdo, 'Firme R', 'r@x.test', 'essai');
wsm_ai_tel_poser_email($pdo, 'r@x.test', $tc);
wsm_ai_code_envoyer($pdo, 'connexion', $tc, '', 0, '1.1.1.1');
$cc = $dernier_code($tc);
$r1 = wsm_ai_code_verifier($pdo, 'connexion', $tc, '', $cc, '1.1.1.2')['wynik'];
$r2 = wsm_ai_code_verifier($pdo2, 'connexion', $tc, '', $cc, '1.1.1.3')['wynik'];
ok('le même bon code deux fois (deux connexions) : un seul ok', $r1 === 'ok' && $r2 !== 'ok', [$r1, $r2]);
wsm_ai_code_envoyer($pdo, 'connexion', $tc, '', 0, '1.1.1.1');
$cc = $dernier_code($tc);
$bad = $cc === '123456' ? '654321' : '123456';
$res = [];
for ($i = 0; $i < 7; $i++) $res[] = wsm_ai_code_verifier($i % 2 ? $pdo2 : $pdo, 'connexion', $tc, '', $bad, '1.1.2.' . $i)['wynik'];
ok('au plus 5 essais comptés, puis limit', array_slice($res, 0, 5) === array_fill(0, 5, 'zly') && $res[5] === 'limit', $res);
// Frein : l'inscription précède le décompte, la ligne refusée est retirée.
$n = 0; for ($i = 0; $i < 5; $i++) if (wsm_ai_sms_frein($pdo2, 'burst', 'k', [3, 900])) $n++;
ok('frein : 3 passent, 2 refusées, 3 lignes gardées', $n === 2 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_freins WHERE sorte = 'burst'")->fetchColumn() === 3, $n);

echo "\n-- essai ouvert par un code SMS --\n";
$racine = dirname(__DIR__, 4);
$katalogue = "$racine/webshops/trooper-agents/katalog";
wsm_katalog_import($pdo, json_decode((string) file_get_contents("$katalogue/katalog.json"), true), $katalogue);
$agents_essai = ['commercial'];
$essai = fn(array $o) => wsm_ai_essai_inscrire($pdo, $o + ['entreprise' => 'Essai SMS', 'agents' => $agents_essai, 'accepte' => 1], '3.3.3.3');
$nf = fn(): int => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_firmy")->fetchColumn();
$avant = $nf();
[$o, $m, , $c] = $essai(['email' => 'e1@x.test']);
ok('SMS actif sans numéro : refus, aucune entreprise', !$o && $m === 'Numéro de portable invalide.' && $nf() === $avant && $c === null, $m);
[$o, $m, , $c] = $essai(['email' => 'e1@x.test', 'telephone' => 'abc']);
ok('numéro illisible : refus, aucune entreprise', !$o && $nf() === $avant && $c === null, $m);
$nm = count($mails);
$TE = '+48600444555';
[$o, $m, $lien, $c] = $essai(['email' => 'E1@x.test', 'telephone' => '600 444 555']);
ok('essai avec numéro : ok, code rendu', $o && is_array($c) && $c['tel'] === $TE && $c['email'] === 'e1@x.test' && $c['firma'] > 0 && $lien === null, [$o, $m, $c]);
ok('un SMS est parti, aucun e-mail de lien', $dernier_code($TE) !== '' && count($mails) === $nm);
$fE = (int) $c['firma'];
ok('entreprise en attente, propriétaire sans numéro', (string) $pdo->query("SELECT etat FROM wsm_ai_firmy WHERE id = $fE")->fetchColumn() === 'en_attente'
    && (string) $pdo->query("SELECT telephone FROM wsm_ai_membres WHERE firma_id = $fE AND role = 'proprietaire'")->fetchColumn() === '');
ok('le numéro n\'ouvre rien tant que le code n\'est pas confirmé', wsm_ai_firmy_du_tel($pdo, $TE) === []);
$bon = $dernier_code($TE);
$v = wsm_ai_code_verifier($pdo, 'essai', $TE, 'e1@x.test', $bon === '123456' ? '654321' : '123456', $ip);
ok('mauvais code : refus', $v['wynik'] === 'zly');
$v = wsm_ai_code_verifier($pdo, 'essai', $TE, 'e1@x.test', $bon, $ip);
ok('bon code : ok et firma liée', $v['wynik'] === 'ok' && $v['firma'] === $fE, $v);
ok('confirmer pour une autre entreprise : rien', wsm_ai_essai_confirmer($pdo, $fE + 999, 'e1@x.test', $TE) === false);
ok('confirmer : une ligne', wsm_ai_essai_confirmer($pdo, $fE, 'e1@x.test', $TE) === true);
$l = $pdo->query("SELECT telephone, statut, last_login FROM wsm_ai_membres WHERE firma_id = $fE AND role = 'proprietaire'")->fetch();
ok('numéro posé, ligne active', $l['telephone'] === $TE && $l['statut'] === 'actif' && $l['last_login'] !== '', $l);
ok('confirmer deux fois : false', wsm_ai_essai_confirmer($pdo, $fE, 'e1@x.test', $TE) === false);
ok('firmy_du_tel : la nouvelle entreprise, propriétaire', count(wsm_ai_firmy_du_tel($pdo, $TE)) === 1 && wsm_ai_firmy_du_tel($pdo, $TE)[0]['m_role'] === 'proprietaire');

// Usurpation : l'adresse d'un tiers, collaborateur ailleurs et invité ailleurs, avec le numéro de l'usurpateur.
$fV = wsm_ai_firma_creer($pdo, 'Firme Victime', 'boss@x.test', 'essai');
$fW = wsm_ai_firma_creer($pdo, 'Firme Invitante', 'boss2@x.test', 'essai');
foreach ([$fV, $fW] as $fx) $pdo->prepare("INSERT INTO wsm_ai_membres (firma_id, email, nom, role, statut, postes, peut_valider, created_at) VALUES (?, 'victime@x.test', '', 'membre', 'invite', '*', 0, ?)")->execute([$fx, wsm_ai_maintenant()]);
$TU = '+48600777111';
[$o, , , $c] = $essai(['email' => 'victime@x.test', 'telephone' => $TU, 'entreprise' => 'Essai usurpé']);
ok('essai à l\'adresse d\'un collaborateur : ok', $o && $c !== null);
$v = wsm_ai_code_verifier($pdo, 'essai', $TU, 'victime@x.test', $dernier_code($TU), $ip);
wsm_ai_essai_confirmer($pdo, (int) $c['firma'], 'victime@x.test', $TU);
$ft = wsm_ai_firmy_du_tel($pdo, $TU);
ok('le numéro de l\'usurpateur ne voit que la nouvelle entreprise', count($ft) === 1 && (int) $ft[0]['id'] === (int) $c['firma'], array_column($ft, 'id'));
ok('les lignes collaborateur de la victime restent sans numéro et invitées',
    (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_membres WHERE email = 'victime@x.test' AND role = 'membre' AND telephone = '' AND statut = 'invite'")->fetchColumn() === 2);

// Adresse déjà propriétaire d'une entreprise en attente, sans numéro : un code pour CETTE entreprise.
$nf0 = $nf();
[$o, $m, $lien, $c1] = $essai(['email' => 'e2@x.test', 'telephone' => '600 555 001']);
$f2 = (int) $c1['firma'];
$nm = count($mails);
[$o, $m, $lien, $c2] = $essai(['email' => 'e2@x.test', 'telephone' => '600 555 002', 'entreprise' => 'Autre nom']);
ok('re-soumission, propriétaire sans numéro : un code vers le nouveau numéro, même entreprise', $o && is_array($c2) && $c2['firma'] === $f2 && $c2['tel'] === '+48600555002' && $nf() === $nf0 + 1 && count($mails) === $nm, [$o, $m, $c2]);
ok('et le SMS est parti', $dernier_code('+48600555002') !== '');
// Propriétaire avec numéro : comportement d'avant (lien générique, pas de code).
wsm_ai_code_verifier($pdo, 'essai', '+48600555002', 'e2@x.test', $dernier_code('+48600555002'), $ip);
wsm_ai_essai_confirmer($pdo, $f2, 'e2@x.test', '+48600555002');
$nm = count($mails); $ns = count($sms());
[$o, $m, $lien, $c3] = $essai(['email' => 'e2@x.test', 'telephone' => '600 555 003']);
ok('propriétaire avec numéro : pas de code, message générique', $o && $c3 === null && $m === 'Un espace Trooper existe déjà pour cette adresse : nous vous avons envoyé un lien de connexion.' && count($sms()) === $ns, [$o, $m, $c3]);
// Échec d'envoi : l'entreprise reste en attente.
putenv("WSM_AI_SMS_FICHIER=$tmp/dossier-inexistant/sms.txt");
$avant = $nf();
[$o, $m, , $c4] = $essai(['email' => 'e3@x.test', 'telephone' => '600 555 010']);
putenv("WSM_AI_SMS_FICHIER=$fichier");
ok('envoi SMS impossible : erreur, entreprise gardée en attente', !$o && $c4 === null && $nf() === $avant + 1 && $m === 'L\'envoi du SMS a échoué. Réessayez dans un instant.', [$o, $m]);
[$o, , , $c5] = $essai(['email' => 'e3@x.test', 'telephone' => '600 555 010']);
ok('nouvel envoi du formulaire : un code pour l\'entreprise en attente (pas de doublon)', $o && is_array($c5) && $nf() === $avant + 1, $c5);
// SMS inactif : le lien e-mail d'avant.
wsm_config_overlay(['smsapi' => ['token' => '', 'nadawca' => '']]);
$nm = count($mails);
[$o, $m, $lien, $c6] = $essai(['email' => 'e4@x.test']);
ok('SMS inactif : lien e-mail, pas de code', $o && $c6 === null && count($mails) === $nm + 1 && str_contains($mails[$nm]['subject'] ?? json_encode($mails[$nm]), 'essai'), [$o, $m]);
wsm_config_overlay(['smsapi' => ['token' => 't', 'nadawca' => 'Trooper']]);


echo "\n-- essai par invitation de marque : freins et reprise --\n";
$fFr = wsm_ai_firma_creer($pdo, 'Franchiseur SMS', 'fr@x.test', 'essai');
$pdo->prepare("UPDATE wsm_ai_membres SET statut = 'actif' WHERE firma_id = ?")->execute([$fFr]);
$frF = wsm_ai_firma($pdo, $fFr); $frM = wsm_ai_membre($pdo, $fFr, 'fr@x.test');
$jeton_inv = function (string $email) use ($pdo, $frF, $frM, &$mails): string {
    $n = count($mails);
    $r = wsm_ai_invitation_creer($pdo, $frF, $frM, $email, 'Franchisé SMS', []);
    for ($i = count($mails) - 1; $i >= $n; $i--) if (preg_match('/\b([a-f0-9]{48})\b/', $mails[$i]['body'], $m)) return $m[1];
    return is_string($r[2] ?? null) && preg_match('/([a-f0-9]{48})/', $r[2], $m) ? $m[1] : '';
};
$jI = $jeton_inv('fz@x.test');
ok('une invitation de marque existe', strlen($jI) === 48);
// a. IP saturée : refus AVANT toute création, invitation intacte.
$ipx = '4.4.4.4';
for ($i = 0; $i < 10; $i++) $pdo->prepare("INSERT INTO wsm_ai_sms_freins (sorte, cle, quand) VALUES ('sms-ip', ?, ?)")->execute([$ipx, time()]);
$av = $nf();
$r = wsm_ai_essai_inscrire($pdo, ['email' => 'fz@x.test', 'telephone' => '600 666 001', 'entreprise' => 'Franchisé SMS', 'agents' => ['commercial'], 'accepte' => 1, 'invitation' => $jI], $ipx);
ok('frein IP atteint : refus, aucune entreprise, invitation encore valable', !$r[0] && $r[3] === null && $nf() === $av && wsm_ai_invitation_lire($pdo, $jI) !== null, $r[1]);
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE cle = '$ipx'");
// c. Envoi en échec : l'invitation est consommée, l'espace en attente ; le formulaire rejoué avec le jeton renvoie un code pour le même espace.
putenv("WSM_AI_SMS_FICHIER=$tmp/dossier-inexistant/sms.txt");
$r = wsm_ai_essai_inscrire($pdo, ['email' => 'fz@x.test', 'telephone' => '600 666 001', 'entreprise' => 'Franchisé SMS', 'agents' => ['commercial'], 'accepte' => 1, 'invitation' => $jI], $ip);
putenv("WSM_AI_SMS_FICHIER=$fichier");
$fz = (int) $pdo->query("SELECT id FROM wsm_ai_firmy WHERE email = 'fz@x.test'")->fetchColumn();
ok('envoi en échec : erreur, espace en attente, invitation consommée', !$r[0] && $fz > 0 && wsm_ai_invitation_lire($pdo, $jI) === null && wsm_ai_invitation_en_attente($pdo, $jI) !== null, $r[1]);
$nfz = $nf();
$r = wsm_ai_essai_inscrire($pdo, ['email' => 'fz@x.test', 'telephone' => '600 666 001', 'entreprise' => 'Franchisé SMS', 'agents' => ['commercial'], 'accepte' => 1, 'invitation' => $jI], $ip);
ok('jeton rejoué : un code pour le même espace, pas de second espace', $r[0] && $r[3] !== null && $r[3]['firma'] === $fz && $nf() === $nfz && $dernier_code('+48600666001') !== '', $r);
ok('l\'invitation d\'un espace ouvert n\'est plus rejouable', (function () use ($pdo, $jI, $fz, $dernier_code) {
    wsm_ai_essai_confirmer($pdo, $fz, 'fz@x.test', '+48600666001');
    return wsm_ai_invitation_en_attente($pdo, $jI) === null;
})());
ok('un jeton inventé n\'est pas une invitation en attente', wsm_ai_invitation_en_attente($pdo, str_repeat('a', 48)) === null && wsm_ai_invitation_en_attente($pdo, 'x') === null);

echo "\n-- adresse squattée par numéro : l'adresse prouvée l'emporte --\n";
$TA = '+48600888111'; $TV = '+48600888222';
[$o, , , $c] = $essai(['email' => 'victime2@x.test', 'telephone' => $TA, 'entreprise' => 'Squat']);
$fS = (int) $c['firma'];
ok('l\'espace d\'essai par SMS a une adresse non prouvée', (int) $pdo->query("SELECT email_verifie FROM wsm_ai_membres WHERE firma_id = $fS AND role = 'proprietaire'")->fetchColumn() === 0);
wsm_ai_code_verifier($pdo, 'essai', $TA, 'victime2@x.test', $dernier_code($TA), $ip);
wsm_ai_essai_confirmer($pdo, $fS, 'victime2@x.test', $TA);
ok('après confirmation : numéro posé, adresse toujours non prouvée', (int) $pdo->query("SELECT email_verifie FROM wsm_ai_membres WHERE firma_id = $fS AND role = 'proprietaire' AND telephone = '$TA'")->fetchColumn() === 0);
ok('le lien est permis pour cette adresse malgré le numéro', wsm_ai_lien_permis($pdo, 'victime2@x.test'));
wsm_ai_firma_creer($pdo, 'Firme Prouvée', 'prouve@x.test', 'essai'); wsm_ai_tel_poser_email($pdo, 'prouve@x.test', '+48600888999');
ok('et pas pour une adresse prouvée qui a un numéro', !wsm_ai_lien_permis($pdo, 'prouve@x.test'));
$nm = count($mails);
[$o, $m, $lienS] = wsm_ai_connexion_demander($pdo, 'victime2@x.test', '5.5.5.5');
ok('la victime demande le lien : il part', $o && count($mails) === $nm + 1 && preg_match('/[a-f0-9]{48}/', $mails[$nm]['body']) === 1, $m);
// Le vrai titulaire prouve son adresse puis son numéro (code « portable »).
ok('le code « portable » remplace le numéro non prouvé', wsm_ai_tel_poser_email($pdo, 'victime2@x.test', $TV) === 1);
ok('l\'adresse est prouvée sur toutes ses lignes', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_membres WHERE email = 'victime2@x.test' AND email_verifie = 0")->fetchColumn() === 0);
ok('le numéro de la victime ouvre l\'espace, celui de l\'attaquant plus rien', array_column(wsm_ai_firmy_du_tel($pdo, $TV), 'id') === [(string) $fS] || array_map('intval', array_column(wsm_ai_firmy_du_tel($pdo, $TV), 'id')) === [$fS]);
ok('le numéro de l\'attaquant est vide', wsm_ai_firmy_du_tel($pdo, $TA) === []);
ok('un numéro d\'adresse prouvée n\'est plus jamais remplacé', wsm_ai_tel_poser_email($pdo, 'victime2@x.test', '+48600888333') === 0);
// Un espace en attente déjà ouvert (connexion faite) n'est pas repris par un nouvel essai d'un autre numéro.
[$o, , , $c] = $essai(['email' => 'ouvert@x.test', 'telephone' => '600 888 401', 'entreprise' => 'Ouvert']);
$fO = (int) $c['firma'];
$pdo->prepare("UPDATE wsm_ai_membres SET statut = 'actif', last_login = ? WHERE firma_id = ?")->execute([wsm_ai_maintenant(), $fO]);
$ns = count($sms()); $nf1 = $nf();
[$o, $m, , $c] = $essai(['email' => 'ouvert@x.test', 'telephone' => '600 888 402']);
ok('propriétaire déjà ouvert : pas de code vers un autre numéro, message générique', $o && $c === null && count($sms()) === $ns && $nf() === $nf1 && str_contains($m, 'existe déjà'), [$o, $m]);

echo "\n-- divers --\n";
ok('changer le numéro', wsm_ai_tel_changer($pdo, '+48600111222', '+48600777888') === 1);
wsm_ai_membres_connectes_tel($pdo, '+48600777888');
ok('connectes_tel : actif + last_login', (string) $pdo->query("SELECT last_login FROM wsm_ai_membres WHERE telephone = '+48600777888'")->fetchColumn() !== '');
$pdo->exec("INSERT INTO wsm_ai_sms_freins (sorte, cle, quand) VALUES ('x','y'," . (time() - 90000) . ")");
wsm_ai_sms_frein($pdo, 'x', 'z', [3, 900]);
ok('purge des freins de plus de 24 h', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_freins WHERE quand < " . (time() - 86400))->fetchColumn() === 0);

echo "\n$pass ok, $fail échec(s)\n";
exit($fail ? 1 : 0);
