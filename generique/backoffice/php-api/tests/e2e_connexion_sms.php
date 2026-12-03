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
for ($i = 0; $i < 51; $i++) $r[] = wsm_ai_code_envoyer($pdo, 'connexion', '+4860050' . sprintf('%04d', $i), '', 0, '6.6.6.6');
ok('51e envoi depuis la même IP : limit', $r[49] === 'ok' && $r[50] === 'limit', array_slice($r, 48));
$r = [];
for ($i = 0; $i < 101; $i++) $r[] = wsm_ai_code_verifier($pdo, 'connexion', $tel3, '', '123456', '5.5.5.5')['wynik'];
ok('101e vérification depuis la même IP : limit', $r[99] !== 'limit' && $r[100] === 'limit', array_slice($r, 98));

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
ok('erreur 5xx : panne notée (repli e-mail)', wsm_ai_sms_en_panne($pdo));
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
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

echo "\n-- console : effacer un numéro (propriétaire compris), sur toutes les lignes qui le portent --\n";
$TPP = '+48600121212';
$pdo->prepare("UPDATE wsm_ai_membres SET telephone = ? WHERE firma_id = ? AND role = 'proprietaire'")->execute([$TPP, $fc]);
// La même personne, avec le même numéro, collaboratrice dans une autre entreprise.
$ins->execute([$fa, 'p@x.test', 'P', 'collaborateur', wsm_ai_maintenant(), $TPP]);
$nj = fn(int $f) => (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE firma_id = $f AND action = 'tel_efface_console'")->fetchColumn();
$njc = $nj($fc); $nja = $nj($fa);
ok('lien non permis tant que le propriétaire a un numéro', !wsm_ai_lien_permis($pdo, 'p@x.test'));
ok('la console efface le numéro : 2 lignes (toutes les entreprises)', wsm_ai_console_tel_effacer($pdo, $fc, $id('p@x.test'), 'ops@x.test') === 2);
ok('la ligne du propriétaire est vide', $tel_de($id('p@x.test')) === '');
ok('la ligne de la même personne dans une autre entreprise est vide aussi', $tel_de($id('p@x.test', $fa)) === '');
ok('les autres lignes sont intactes', $tel_de($id('ad@x.test')) === '+48600111222' && $tel_de($id('co2@x.test')) === '+48600555666' && $tel_de($id('co@x.test', $fa)) === '+48600333444');
ok('une ligne journal dans chaque entreprise touchée', $nj($fc) === $njc + 1 && $nj($fa) === $nja + 1);
ok('le journal ne contient jamais le numéro complet', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE detail LIKE '%600121212%'")->fetchColumn() === 0);
ok('le lien e-mail est permis pour le propriétaire', wsm_ai_lien_permis($pdo, 'p@x.test'));
ok('déjà vide : 0', wsm_ai_console_tel_effacer($pdo, $fc, $id('p@x.test'), 'ops@x.test') === 0);
ok('membre d\'une autre firme : refusé', wsm_ai_console_tel_effacer($pdo, $fc, $id('co@x.test', $fa), 'ops@x.test') === 0 && $tel_de($id('co@x.test', $fa)) === '+48600333444');
ok('membre inconnu : refusé', wsm_ai_console_tel_effacer($pdo, $fc, 999999, 'ops@x.test') === 0);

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
[$o, $m, $lien, $c] = $essai(['email' => 'E1@x.test', 'telephone' => '+48 600 444 555']);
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
[$o, $m, $lien, $c1] = $essai(['email' => 'e2@x.test', 'telephone' => '+48 600 555 001']);
$f2 = (int) $c1['firma'];
$nm = count($mails);
[$o, $m, $lien, $c2] = $essai(['email' => 'e2@x.test', 'telephone' => '+48 600 555 002', 'entreprise' => 'Autre nom']);
ok('re-soumission, propriétaire sans numéro : un code vers le nouveau numéro, même entreprise', $o && is_array($c2) && $c2['firma'] === $f2 && $c2['tel'] === '+48600555002' && $nf() === $nf0 + 1 && count($mails) === $nm, [$o, $m, $c2]);
ok('et le SMS est parti', $dernier_code('+48600555002') !== '');
// Propriétaire avec numéro : comportement d'avant (lien générique, pas de code).
wsm_ai_code_verifier($pdo, 'essai', '+48600555002', 'e2@x.test', $dernier_code('+48600555002'), $ip);
wsm_ai_essai_confirmer($pdo, $f2, 'e2@x.test', '+48600555002');
$nm = count($mails); $ns = count($sms());
[$o, $m, $lien, $c3] = $essai(['email' => 'e2@x.test', 'telephone' => '+48 600 555 003']);
$msgLien = 'Un espace Trooper existe déjà pour cette adresse : nous vous avons envoyé un lien de connexion.';
$msgTel = 'Un espace existe déjà pour cette adresse : connectez-vous avec votre numéro de portable.';
ok('propriétaire avec numéro, adresse non prouvée : un lien part, le message le dit (N4)', $o && $c3 === null && $m === $msgLien && count($sms()) === $ns && count($mails) === $nm + 1, [$o, $m, $c3]);
// Adresse prouvée avec numéro : aucun lien, on renvoie vers le portable.
wsm_ai_firma_creer($pdo, 'Firme P', 'prouve@x.test', 'essai');
wsm_ai_tel_poser_email($pdo, 'prouve@x.test', '+48600555777');
$pdo->exec("UPDATE wsm_ai_membres SET email_verifie = 1 WHERE email = 'prouve@x.test'");
$nm = count($mails);
[$o, $m, , $c3] = $essai(['email' => 'prouve@x.test', 'telephone' => '+48 600 555 004']);
ok('propriétaire avec numéro, adresse prouvée : pas de lien, message « portable » (N4)', $o && $c3 === null && $m === $msgTel && count($mails) === $nm, [$o, $m]);
// Panne SMSAPI récente : le lien est permis, le message dit qu'il est parti.
$pdo->prepare("INSERT INTO wsm_ai_sms_freins (sorte, cle, quand) VALUES ('panne', 'smsapi', ?)")->execute([time()]);
$nm = count($mails);
[$o, $m, , $c3] = $essai(['email' => 'prouve@x.test', 'telephone' => '+48 600 555 004']);
ok('panne SMSAPI : lien envoyé, message « lien » (N4)', $o && $c3 === null && $m === $msgLien && count($mails) === $nm + 1, [$o, $m]);
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
// Échec d'envoi : l'entreprise reste en attente.
putenv("WSM_AI_SMS_FICHIER=$tmp/dossier-inexistant/sms.txt");
$avant = $nf();
[$o, $m, , $c4] = $essai(['email' => 'e3@x.test', 'telephone' => '+48 600 555 010']);
putenv("WSM_AI_SMS_FICHIER=$fichier");
ok('envoi SMS impossible : erreur, entreprise gardée en attente', !$o && $c4 === null && $nf() === $avant + 1 && $m === 'L\'envoi du SMS a échoué. Réessayez dans un instant.', [$o, $m]);
[$o, , , $c5] = $essai(['email' => 'e3@x.test', 'telephone' => '+48 600 555 010']);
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
for ($i = 0; $i < 50; $i++) $pdo->prepare("INSERT INTO wsm_ai_sms_freins (sorte, cle, quand) VALUES ('sms-ip', ?, ?)")->execute([$ipx, time()]);
$av = $nf();
$r = wsm_ai_essai_inscrire($pdo, ['email' => 'fz@x.test', 'telephone' => '+48 600 666 001', 'entreprise' => 'Franchisé SMS', 'agents' => ['commercial'], 'accepte' => 1, 'invitation' => $jI], $ipx);
ok('frein IP atteint : refus, aucune entreprise, invitation encore valable', !$r[0] && $r[3] === null && $nf() === $av && wsm_ai_invitation_lire($pdo, $jI) !== null, $r[1]);
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE cle = '$ipx'");
// c. Envoi en échec : l'invitation est consommée, l'espace en attente ; le formulaire rejoué avec le jeton renvoie un code pour le même espace.
putenv("WSM_AI_SMS_FICHIER=$tmp/dossier-inexistant/sms.txt");
$r = wsm_ai_essai_inscrire($pdo, ['email' => 'fz@x.test', 'telephone' => '+48 600 666 001', 'entreprise' => 'Franchisé SMS', 'agents' => ['commercial'], 'accepte' => 1, 'invitation' => $jI], $ip);
putenv("WSM_AI_SMS_FICHIER=$fichier");
$fz = (int) $pdo->query("SELECT id FROM wsm_ai_firmy WHERE email = 'fz@x.test'")->fetchColumn();
ok('envoi en échec : erreur, espace en attente, invitation consommée', !$r[0] && $fz > 0 && wsm_ai_invitation_lire($pdo, $jI) === null && wsm_ai_invitation_en_attente($pdo, $jI) !== null, $r[1]);
$nfz = $nf();
$r = wsm_ai_essai_inscrire($pdo, ['email' => 'fz@x.test', 'telephone' => '+48 600 666 001', 'entreprise' => 'Franchisé SMS', 'agents' => ['commercial'], 'accepte' => 1, 'invitation' => $jI], $ip);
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
[$o, , , $c] = $essai(['email' => 'ouvert@x.test', 'telephone' => '+48 600 888 401', 'entreprise' => 'Ouvert']);
$fO = (int) $c['firma'];
$pdo->prepare("UPDATE wsm_ai_membres SET statut = 'actif', last_login = ? WHERE firma_id = ?")->execute([wsm_ai_maintenant(), $fO]);
$ns = count($sms()); $nf1 = $nf();
[$o, $m, , $c] = $essai(['email' => 'ouvert@x.test', 'telephone' => '+48 600 888 402']);
ok('propriétaire déjà ouvert : pas de code vers un autre numéro, message générique', $o && $c === null && count($sms()) === $ns && $nf() === $nf1 && str_contains($m, 'existe déjà'), [$o, $m]);

echo "\n-- divers --\n";
ok('changer le numéro', wsm_ai_tel_changer($pdo, '+48600111222', '+48600777888') === 1);
wsm_ai_membres_connectes_tel($pdo, '+48600777888');
ok('connectes_tel : actif + last_login', (string) $pdo->query("SELECT last_login FROM wsm_ai_membres WHERE telephone = '+48600777888'")->fetchColumn() !== '');
$pdo->exec("INSERT INTO wsm_ai_sms_freins (sorte, cle, quand) VALUES ('x','y'," . (time() - 90000) . ")");
wsm_ai_sms_frein($pdo, 'x', 'z', [3, 900]);
ok('purge des freins de plus de 24 h', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_freins WHERE quand < " . (time() - 86400))->fetchColumn() === 0);

echo "\n-- numéros étrangers : l'indicatif est exigé hors du polonais (I1), pays pris en charge (I8) --\n";
foreach (['fr', 'nl', 'en'] as $lg) {
    foreach (['06 12 34 56 78' => 'FR', '06 12345678' => 'NL', '0470 12 34 56' => 'BE', '600 100 200' => 'PL'] as $saisi => $pays)
        ok("$pays « $saisi » sans indicatif refusé en $lg", wsm_ai_tel($saisi, $lg) === '', wsm_ai_tel($saisi, $lg));
}
ok('+33 accepté', wsm_ai_tel('+33 6 12 34 56 78', 'fr') === '+33612345678');
ok('0033 accepté', wsm_ai_tel('0033 6 12 34 56 78', 'fr') === '+33612345678');
ok('+31 accepté', wsm_ai_tel('+31 6 12345678', 'nl') === '+31612345678');
ok('+32 accepté', wsm_ai_tel('+32 470 12 34 56', 'en') === '+32470123456');
ok('+48 accepté en fr', wsm_ai_tel('+48 600 100 200', 'fr') === '+48600100200');
ok('pl : « 600 100 200 » reste +48', wsm_ai_tel('600 100 200', 'pl') === '+48600100200');
ok('pl : par défaut', wsm_ai_tel('600 100 200') === '+48600100200');
$msgIndicatif = "Saisissez votre numéro avec l'indicatif du pays, par exemple +33 6 12 34 56 78.";
ok('message « indicatif » en fr', wsm_ai_tel_refus('06 12 34 56 78', 'fr') === $msgIndicatif, wsm_ai_tel_refus('06 12 34 56 78', 'fr'));
ok('message « invalide » pour du texte', wsm_ai_tel_refus('abc', 'fr') === 'Numéro de portable invalide.');
ok('message « invalide » pour un champ vide', wsm_ai_tel_refus('', 'fr') === 'Numéro de portable invalide.');
ok('le message pl montre +48', str_contains(wsm_ai_dans_langue('pl', fn() => wsm_ai_tel_refus('06 12 34 56 78', 'pl') . '|' . wsm_ai_t($msgIndicatif)), '+48'));
foreach (['+49 1512 3456789', '+352 621 123 456', '+41 79 123 45 67', '+44 7700 900123', '+43 664 1234567', '+420 601 123 456', '+34 612 345 678', '+39 312 345 6789'] as $x)
    ok("pays pris en charge : $x", wsm_ai_tel($x, 'fr') !== '', $x);
foreach (['+1 212 555 0100', '+353 85 123 4567', '+421 901 123 456', '+380 50 123 4567'] as $x) {
    ok("pays refusé : $x", wsm_ai_tel($x, 'fr') === '' && wsm_ai_tel_refus($x, 'fr') === 'Ce pays n\'est pas encore pris en charge pour les SMS.', wsm_ai_tel_refus($x, 'fr'));
}
ok('code_envoyer, numéro FR national en fr : tel, aucun SMS', ($ns = count($sms())) >= 0 && wsm_ai_code_envoyer($pdo, 'portable', '06 12 34 56 78', 'x@x.test', 0, '10.1.0.1', 'fr') === 'tel' && count($sms()) === $ns);
ok('code_envoyer, numéro +1 : tel', wsm_ai_code_envoyer($pdo, 'portable', '+1 212 555 0100', 'x@x.test', 0, '10.1.0.2', 'fr') === 'tel');
ok('code_envoyer, +33 en fr : ok, SMS vers +33', wsm_ai_code_envoyer($pdo, 'portable', '+33 6 12 34 56 78', 'x@x.test', 0, '10.1.0.3', 'fr') === 'ok' && $dernier_code('+33612345678') !== '');
[$o, $m] = wsm_ai_essai_inscrire($pdo, ['email' => 'fr1@x.test', 'telephone' => '06 12 34 56 78', 'entreprise' => 'Essai FR', 'agents' => ['commercial'], 'accepte' => 1], '10.1.0.4');
ok('essai en fr avec un numéro national : refus « indicatif »', !$o && $m === $msgIndicatif, $m);
$avantL = wsm_ai_langue();
wsm_ai_langue('pl');
[$o, , , $c] = wsm_ai_essai_inscrire($pdo, ['email' => 'pl1@x.test', 'telephone' => '600 100 909', 'entreprise' => 'Essai PL', 'agents' => ['commercial'], 'accepte' => 1], '10.1.0.5');
ok('essai en pl avec un numéro national : ok, +48', $o && ($c['tel'] ?? '') === '+48600100909', $c);
wsm_ai_langue($avantL);

echo "\n-- freins : 10 codes par numéro et par jour, 200 SMS par heure (I8) --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$TJ = '+48600246810';
$r = [];
for ($i = 0; $i < 11; $i++) {
    $pdo->exec("UPDATE wsm_ai_sms_freins SET quand = quand - 1000 WHERE sorte = 'sms-tel'");   // le frein du quart d'heure n'est pas celui qu'on teste
    $r[] = wsm_ai_code_envoyer($pdo, $i % 2 ? 'portable' : 'changer', $TJ, 'j@x.test', 0, '10.2.0.' . $i, 'fr');
}
ok('10 codes passent dans la journée, le 11e est refusé (tous buts)', array_slice($r, 0, 10) === array_fill(0, 10, 'ok') && $r[10] === 'limit', $r);
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$ins200 = $pdo->prepare("INSERT INTO wsm_ai_sms_freins (sorte, cle, quand) VALUES ('sms-global', 'global', ?)");
for ($i = 0; $i < 200; $i++) $ins200->execute([time() - 60]);
$ns = count($sms());
ok('200 SMS dans l\'heure : le suivant est refusé', wsm_ai_code_envoyer($pdo, 'portable', '+48600246811', 'j@x.test', 0, '10.2.1.1', 'fr') === 'limit' && count($sms()) === $ns);
ok('connexion : numéro connu et inconnu répondent pareil (ok), plafond global plein ou non', wsm_ai_code_envoyer($pdo, 'connexion', '+48600100200', '', 0, '10.2.1.2', 'fr') === 'ok'
    && wsm_ai_code_envoyer($pdo, 'connexion', '+48600246999', '', 0, '10.2.1.3', 'fr') === 'ok');
$pdo->exec("UPDATE wsm_ai_sms_freins SET quand = quand - 3600 WHERE sorte = 'sms-global'");
ok('une heure plus tard : ça repart', wsm_ai_code_envoyer($pdo, 'portable', '+48600246812', 'j@x.test', 0, '10.2.1.4', 'fr') === 'ok');
ok('un numéro inconnu (connexion) ne compte pas dans le plafond global', (function () use ($pdo) {
    $n = (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_freins WHERE sorte = 'sms-global' AND quand >= " . (time() - 3600))->fetchColumn();
    wsm_ai_code_envoyer($pdo, 'connexion', '+48600246998', '', 0, '10.2.1.5', 'fr');
    return (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_freins WHERE sorte = 'sms-global' AND quand >= " . (time() - 3600))->fetchColumn() === $n;
})());
// N1+N2 : les plafonds par numéro/jour et global ne protègent que les numéros non prouvés (essai, portable, changer).
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$TK = '+48600100200';   // numéro connu
$r = [];
for ($i = 0; $i < 12; $i++) {
    $pdo->exec("UPDATE wsm_ai_sms_freins SET quand = quand - 1000 WHERE sorte = 'sms-tel'");
    $r[] = wsm_ai_code_envoyer($pdo, 'connexion', $TK, '', 0, '10.4.0.' . $i, 'fr');
}
ok('connexion : 12 demandes espacées pour un numéro connu envoient toutes un code (pas de verrou 24 h) (N1)', $r === array_fill(0, 12, 'ok'), $r);
ok('connexion : aucune ligne sms-tel-jour', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_freins WHERE sorte = 'sms-tel-jour'")->fetchColumn() === 0);
ok('connexion : le frein 3 par quart d\'heure reste', (function () use ($pdo) {
    $pdo->exec('DELETE FROM wsm_ai_sms_freins');
    $t = '+48600100200'; $x = [];
    for ($i = 0; $i < 4; $i++) $x[] = wsm_ai_code_envoyer($pdo, 'connexion', $t, '', 0, '10.4.1.' . $i, 'fr');
    return $x === ['ok', 'ok', 'ok', 'limit'];
})());
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
for ($i = 0; $i < 200; $i++) $ins200->execute([time() - 60]);
$ns = count($sms());
ok('plafond global plein : connexion d\'un numéro connu envoie encore un code (N2)', wsm_ai_code_envoyer($pdo, 'connexion', $TK, '', 0, '10.4.2.1', 'fr') === 'ok' && count($sms()) === $ns + 1);
ok('plafond global plein : reconnexion aussi (N2)', wsm_ai_code_envoyer($pdo, 'reconnexion', $TK, 'a@x.test', 0, '10.4.2.2', 'fr') === 'ok');
ok('plafond global plein : numéro inconnu en connexion répond pareil (ok)', wsm_ai_code_envoyer($pdo, 'connexion', '+48600246997', '', 0, '10.4.2.3', 'fr') === 'ok');
ok('connexion ne compte pas dans le plafond global', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_freins WHERE sorte = 'sms-global'")->fetchColumn() === 200);
ok('plafond global plein : essai refusé', wsm_ai_code_envoyer($pdo, 'essai', '+48600246996', 'k@x.test', 0, '10.4.2.4', 'fr') === 'limit');
ok('plafond global plein : changer refusé', wsm_ai_code_envoyer($pdo, 'changer', '+48600246995', 'k@x.test', 0, '10.4.2.5', 'fr') === 'limit');
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$r = [];
for ($i = 0; $i < 11; $i++) {
    $pdo->exec("UPDATE wsm_ai_sms_freins SET quand = quand - 1000 WHERE sorte = 'sms-tel'");
    $r[] = wsm_ai_code_envoyer($pdo, 'essai', '+48600246994', 'k@x.test', 0, '10.4.3.' . $i, 'fr');
}
ok('essai : plafond par numéro et par jour toujours appliqué (11e refusé)', array_slice($r, 0, 10) === array_fill(0, 10, 'ok') && $r[10] === 'limit', $r);
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
// N5 : le schéma SMS n'est vérifié qu'une fois par PDO et par requête (preuve : une table retirée n'est pas recréée au second appel).
$pdo->exec('DROP TABLE wsm_ai_sms_freins');
wsm_ai_sms_pret($pdo);
ok('sms_pret : une seule vérification de schéma par PDO', !wsm_table_exists($pdo, 'wsm_ai_sms_freins'));
wsm_apply_schema($pdo);
ok('schéma réappliqué pour la suite', wsm_table_exists($pdo, 'wsm_ai_sms_freins'));

echo "\n-- codes périmés purgés (m5), envois simultanés (m6) --\n";
$pdo->prepare("INSERT INTO wsm_ai_codes_sms (but, telephone, email, firma_id, hash, expire, essais, created_at) VALUES ('connexion', '+48600135791', '', 0, 'h', ?, 0, ?)")->execute([time() - 4000, wsm_ai_maintenant()]);
$pdo->prepare("INSERT INTO wsm_ai_codes_sms (but, telephone, email, firma_id, hash, expire, essais, created_at) VALUES ('connexion', '+48600135792', '', 0, 'h', ?, 0, ?)")->execute([time() - 100, wsm_ai_maintenant()]);
wsm_ai_sms_frein($pdo, 'x', 'y', [3, 900]);
ok('un code périmé depuis plus d\'une heure est purgé', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_codes_sms WHERE telephone = '+48600135791'")->fetchColumn() === 0);
ok('un code périmé depuis peu reste (vérification « stary »)', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_codes_sms WHERE telephone = '+48600135792'")->fetchColumn() === 1);
// Une autre requête insère la même clé entre l'effacement et l'insertion : simulé par un déclencheur.
$TM = '+48600135793';
$pdo->prepare("INSERT INTO wsm_ai_codes_sms (but, telephone, email, firma_id, hash, expire, essais, created_at) VALUES ('portable', ?, 'm6@x.test', 0, 'h', ?, 0, ?)")->execute([$TM, time() + 200, wsm_ai_maintenant()]);
$pdo->exec("CREATE TRIGGER tr_m6 AFTER DELETE ON wsm_ai_codes_sms WHEN OLD.telephone = '$TM' AND OLD.hash = 'h'
            BEGIN INSERT INTO wsm_ai_codes_sms (but, telephone, email, firma_id, hash, expire, essais, created_at) VALUES (OLD.but, OLD.telephone, OLD.email, 0, 'h2', OLD.expire, 0, OLD.created_at); END");
$ns = count($sms());
try { $rm6 = wsm_ai_code_envoyer($pdo, 'portable', $TM, 'm6@x.test', 0, '10.3.0.1', 'fr'); } catch (Throwable $e) { $rm6 = 'exception : ' . $e->getMessage(); }
$pdo->exec('DROP TRIGGER tr_m6');
ok('envoi concurrent sur la même clé : limit, pas d\'exception, pas de SMS', $rm6 === 'limit' && count($sms()) === $ns, $rm6);

echo "\n-- paiement et recharge : une adresse non prouvée ne capte rien (I4) --\n";
$fVic = wsm_ai_firma_creer($pdo, 'Victime Paie', 'boss-paie@x.test', 'essai');
$pdo->prepare("INSERT INTO wsm_ai_membres (firma_id, email, nom, role, statut, postes, peut_valider, created_at) VALUES (?, 'paie@x.test', 'P', 'admin', 'actif', '*', 0, ?)")->execute([$fVic, wsm_ai_maintenant()]);
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
[$o, , , $c] = $essai(['email' => 'paie@x.test', 'telephone' => '+48 600 321 001', 'entreprise' => 'Squat Paie']);
$fSq = (int) ($c['firma'] ?? 0);
wsm_ai_essai_confirmer($pdo, $fSq, 'paie@x.test', '+48600321001');
ok('l\'espace squatté est plus récent, son adresse non prouvée', $fSq > $fVic && (int) $pdo->query("SELECT email_verifie FROM wsm_ai_membres WHERE firma_id = $fSq AND email = 'paie@x.test'")->fetchColumn() === 0);
require_once dirname(__DIR__) . '/agenci_solde.php';
ok('recharge sans étiquette : l\'entreprise de l\'adresse prouvée', wsm_ai_recharge_firma($pdo, ['email' => 'paie@x.test', 'source' => '']) === $fVic, wsm_ai_recharge_firma($pdo, ['email' => 'paie@x.test', 'source' => '']));
$prod = (string) $pdo->query("SELECT produit FROM wsm_ai_agents WHERE kod = 'commercial'")->fetchColumn();
$pdo->prepare("INSERT INTO wsm_orders (code, access_token, email, first_name, last_name, company, lang, status, payment_status, created_at, updated_at)
               VALUES ('TR-SMS-PAIE', ?, 'paie@x.test', 'P', 'P', 'P', 'fr', 'nowe', 'oplacone', datetime('now'), datetime('now'))")->execute([bin2hex(random_bytes(8))]);
$oidP = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO wsm_order_items (order_id, product_id, name, qty, unit_gross, line_gross) VALUES (?,?,?,1,24900,24900)")->execute([$oidP, $prod, $prod]);
$rp = wsm_ai_sur_paiement($pdo, $oidP);
ok('abonnement payé : attribué à l\'entreprise de l\'adresse prouvée', (int) ($rp['firma_id'] ?? 0) === $fVic, $rp);
ok('l\'espace squatté ne reçoit rien', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_postes WHERE firma_id = $fSq AND origine = 'abonnement'")->fetchColumn() === 0);

echo "\n-- journal des numéros (I5a) et numéro déjà pris dans l'entreprise (m7) --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$fJ = wsm_ai_firma_creer($pdo, 'Firme Journal', 'jboss@x.test', 'essai');
$fJ2 = wsm_ai_firma_creer($pdo, 'Firme Journal 2', 'jboss2@x.test', 'essai');
foreach ([$fJ, $fJ2] as $fx) $pdo->prepare("INSERT INTO wsm_ai_membres (firma_id, email, nom, role, statut, postes, peut_valider, created_at) VALUES (?, 'jm@x.test', '', 'collaborateur', 'invite', '', 0, ?)")->execute([$fx, wsm_ai_maintenant()]);
$jr = fn(int $f, string $a) => $pdo->query("SELECT acteur, detail FROM wsm_ai_journal WHERE firma_id = $f AND action = '$a' ORDER BY id DESC LIMIT 1")->fetch() ?: null;
ok('tel_poser_email : 2 lignes', wsm_ai_tel_poser_email($pdo, 'jm@x.test', '+48600468001') === 2);
ok('journal « tel_pose » dans chaque entreprise, numéro masqué', ($a = $jr($fJ, 'tel_pose')) && ($b = $jr($fJ2, 'tel_pose')) && str_contains($a['detail'], '+48 ••• ••001') && $a['acteur'] === 'jm@x.test', [$a ?? null]);
ok('tel_changer : 2 lignes', wsm_ai_tel_changer($pdo, '+48600468001', '+48600468002') === 2);
ok('journal « tel_change » dans chaque entreprise', ($a = $jr($fJ, 'tel_change')) && $jr($fJ2, 'tel_change') && str_contains($a['detail'], '••001') && str_contains($a['detail'], '••002'), $a ?? null);
ok('aucun numéro complet dans le journal', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_journal WHERE detail LIKE '%600468%' OR acteur LIKE '%600468%'")->fetchColumn() === 0);
// m7 : jboss@x.test (propriétaire de fJ) a déjà le numéro de jm ? Non : on pose un numéro qui est celui de jm dans fJ.
$pdo->prepare("UPDATE wsm_ai_membres SET telephone = '' WHERE email = 'jboss@x.test'")->execute();
ok('conflit : le numéro d\'une autre personne de l\'entreprise', wsm_ai_tel_conflit_email($pdo, 'jboss@x.test', '+48600468002'));
ok('tel_poser_email refuse (0), rien n\'est posé', wsm_ai_tel_poser_email($pdo, 'jboss@x.test', '+48600468002') === 0
    && (string) $pdo->query("SELECT telephone FROM wsm_ai_membres WHERE email = 'jboss@x.test'")->fetchColumn() === '');
ok('pas de conflit avec son propre numéro ailleurs', !wsm_ai_tel_conflit_email($pdo, 'jboss@x.test', '+48600468003'));
wsm_ai_tel_poser_email($pdo, 'jboss@x.test', '+48600468003');
ok('changer vers le numéro d\'une autre personne de l\'entreprise : conflit, 0', wsm_ai_tel_conflit_changer($pdo, '+48600468003', '+48600468002')
    && wsm_ai_tel_changer($pdo, '+48600468003', '+48600468002') === 0
    && (string) $pdo->query("SELECT telephone FROM wsm_ai_membres WHERE email = 'jboss@x.test'")->fetchColumn() === '+48600468003');
$pdo->prepare("UPDATE wsm_ai_membres SET statut = 'desactive' WHERE email = 'jm@x.test' AND firma_id = ?")->execute([$fJ]);
ok('une personne retirée ne bloque plus le numéro', !wsm_ai_tel_conflit_changer($pdo, '+48600468003', '+48600468002'));
$pdo->prepare("UPDATE wsm_ai_membres SET statut = 'invite' WHERE email = 'jm@x.test' AND firma_id = ?")->execute([$fJ]);
// Essai : confirmer avec un numéro qu'une autre personne de l'entreprise porte.
[$o, , , $c] = $essai(['email' => 'ej@x.test', 'telephone' => '+48 600 468 010', 'entreprise' => 'Essai Journal']);
$fEj = (int) $c['firma'];
$pdo->prepare("INSERT INTO wsm_ai_membres (firma_id, email, nom, role, statut, postes, peut_valider, created_at, telephone) VALUES (?, 'autre@x.test', '', 'collaborateur', 'actif', '', 0, ?, '+48600468010')")->execute([$fEj, wsm_ai_maintenant()]);
ok('essai_confirmer refuse un numéro porté par une autre personne de l\'entreprise', wsm_ai_tel_conflit_firma($pdo, $fEj, 'ej@x.test', '+48600468010') && wsm_ai_essai_confirmer($pdo, $fEj, 'ej@x.test', '+48600468010') === false);
$pdo->prepare("DELETE FROM wsm_ai_membres WHERE firma_id = ? AND email = 'autre@x.test'")->execute([$fEj]);
$nm = count($mails);
ok('essai_confirmer ensuite : ok', wsm_ai_essai_confirmer($pdo, $fEj, 'ej@x.test', '+48600468010') === true);
ok('journal « tel_pose » à la confirmation de l\'essai', ($a = $jr($fEj, 'tel_pose')) && str_contains($a['detail'], '••010'), $a ?? null);

echo "\n-- confirmer l'adresse d'un essai par SMS (I5b) --\n";
ok('un e-mail de confirmation part à la confirmation de l\'essai', count($mails) === $nm + 1 && ($mails[$nm]['email'] ?? $mails[$nm]['to'] ?? '') !== '' && preg_match('/p=lien&j=([a-f0-9]{48})/', (string) $mails[$nm]['body'], $mmV) === 1, $mails[$nm] ?? null);
$jV = $mmV[1] ?? '';
$rowV = $pdo->query("SELECT but, expires_at FROM wsm_ai_jetons WHERE hash = '" . hash('sha256', $jV) . "'")->fetch();
ok('jeton « verifier », valable 7 jours', $rowV && $rowV['but'] === 'verifier' && abs(strtotime((string) $rowV['expires_at']) - (time() + 7 * 86400)) < 120, $rowV);
ok('adresses à confirmer pour ce numéro', wsm_ai_tel_non_verifie($pdo, '+48600468010') === ['ej@x.test']);
ok('confirmer avec un autre numéro : 0', wsm_ai_email_verifier($pdo, '+48600468099', 'ej@x.test') === 0);
ok('confirmer avec le bon numéro : 1 ligne', wsm_ai_email_verifier($pdo, '+48600468010', 'ej@x.test') === 1);
ok('la ligne est prouvée, plus rien à confirmer', (int) $pdo->query("SELECT email_verifie FROM wsm_ai_membres WHERE firma_id = $fEj AND email = 'ej@x.test'")->fetchColumn() === 1 && wsm_ai_tel_non_verifie($pdo, '+48600468010') === []);
ok('journal « email_confirme »', $jr($fEj, 'email_confirme') !== null);
ok('numéro vide : rien', wsm_ai_email_verifier($pdo, '', 'ej@x.test') === 0 && wsm_ai_tel_non_verifie($pdo, '') === []);

echo "\n-- invitation (m3) et lien console (m4) --\n";
$fI = wsm_ai_firma_creer($pdo, 'Firme Invit', 'iboss@x.test', 'essai');
$nm = count($mails);
wsm_ai_membre_enregistrer($pdo, wsm_ai_firma($pdo, $fI), wsm_ai_membre($pdo, $fI, 'iboss@x.test'), 'inv@x.test', 'Inv', 'collaborateur', [], false);
ok('SMS actif : l\'invitation parle du portable et du code', str_contains((string) ($mails[$nm]['body'] ?? ''), 'numéro de portable') && !str_contains((string) ($mails[$nm]['body'] ?? ''), 'nouveau lien de connexion'), $mails[$nm]['body'] ?? null);
wsm_ai_tel_poser_email($pdo, 'iboss@x.test', '+48600468020');
[$okL, $msgL, $lienL] = wsm_ai_lien_proprietaire($pdo, $fI, 'ops@x.test');
ok('propriétaire avec numéro : pas de lien mort, avertissement', !$okL && $lienL === '' && $msgL === 'Właściciel ma numer: link nic nie otworzy. Najpierw usuń numer.', $msgL);
wsm_config_overlay(['smsapi' => ['token' => '']]);
$nm = count($mails);
wsm_ai_membre_enregistrer($pdo, wsm_ai_firma($pdo, $fI), wsm_ai_membre($pdo, $fI, 'iboss@x.test'), 'inv2@x.test', 'Inv2', 'collaborateur', [], false);
ok('SMS inactif : le texte d\'avant', str_contains((string) ($mails[$nm]['body'] ?? ''), 'nouveau lien de connexion'));
ok('SMS inactif : le lien console est donné', wsm_ai_lien_proprietaire($pdo, $fI, 'ops@x.test')[0] === true);
wsm_config_overlay(['smsapi' => ['token' => 't']]);

echo "\n-- SMSAPI en panne (I2) --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
$journalErr = "$tmp/erreurs.log";
$avantLog = ini_set('error_log', $journalErr);
putenv('WSM_AI_SMS_FICHIER');
ok('pas de panne au départ', !wsm_ai_sms_en_panne($pdo) && wsm_ai_sms_porte($pdo) && wsm_ai_sms_panne_derniere($pdo) === 0);
wsm_sms_transport(fn($m, $p, $a) => [200, ['error' => 13, 'message' => 'Numer 48600100200 nieprawidlowy'], 'h']);
ok('refus d\'un seul SMS : sms, pas de panne', wsm_ai_code_envoyer($pdo, 'connexion', '+48600100200', '', 0, '10.4.0.1', 'fr') === 'sms' && !wsm_ai_sms_en_panne($pdo));
wsm_sms_transport(fn($m, $p, $a) => [200, ['error' => 103, 'message' => 'Brak srodkow na koncie'], 'h']);
ok('crédit épuisé (103) : sms', wsm_ai_code_envoyer($pdo, 'connexion', '+48600100200', '', 0, '10.4.0.2', 'fr') === 'sms');
ok('la panne est notée', wsm_ai_sms_en_panne($pdo) && !wsm_ai_sms_porte($pdo) && wsm_ai_sms_panne_derniere($pdo) >= time() - 5);
$log = (string) @file_get_contents($journalErr);
ok('le journal d\'erreurs dit le code d\'erreur', str_contains($log, '103'), $log);
ok('...jamais le numéro complet', !str_contains($log, '600100200') && !str_contains($log, '48600100200'), $log);
$codesLog = array_filter(array_map(fn($l) => explode("\t", $l, 2)[1] ?? '', $sms()), 'strlen');
ok('...ni un code', !preg_match('/\b\d{6}\b/', $log), $log);
ok('en panne : le lien e-mail est permis à une adresse prouvée avec numéro', wsm_ai_lien_permis($pdo, 'prouve@x.test'));
$pdo->exec("UPDATE wsm_ai_sms_freins SET quand = quand - 1801 WHERE sorte = 'panne'");
ok('après 30 min : plus en panne, le lien redevient refusé', !wsm_ai_sms_en_panne($pdo) && wsm_ai_sms_porte($pdo) && !wsm_ai_lien_permis($pdo, 'prouve@x.test'));
ok('mais la console la voit encore (24 h)', wsm_ai_sms_en_panne($pdo, 86400) && wsm_ai_sms_panne_derniere($pdo) > 0);
$pdo->exec("UPDATE wsm_ai_sms_freins SET quand = " . (time() - 86400 - 600) . " WHERE sorte = 'panne'");
wsm_ai_sms_frein($pdo, 'x', 'purge', [3, 900]);
ok('la purge des freins (24 h) garde le marqueur de panne', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_freins WHERE sorte = 'panne'")->fetchColumn() === 1);
$pdo->exec("UPDATE wsm_ai_sms_freins SET quand = " . (time() - 8 * 86400) . " WHERE sorte = 'panne'");
wsm_ai_sms_frein($pdo, 'x', 'purge', [3, 900]);
ok('un marqueur de plus de 7 jours est purgé', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_sms_freins WHERE sorte = 'panne'")->fetchColumn() === 0);
wsm_sms_transport(fn($m, $p, $a) => [500, ['error' => 'x'], 'h']);
wsm_ai_code_envoyer($pdo, 'connexion', '+48600100200', '', 0, '10.4.0.3', 'fr');
ok('erreur 5xx : panne', wsm_ai_sms_en_panne($pdo));
$pdo->exec("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne'");
ini_set('error_log', (string) $avantLog);
putenv("WSM_AI_SMS_FICHIER=$fichier");

echo "\n-- code de reconnexion (I3) --\n";
$pdo->exec('DELETE FROM wsm_ai_sms_freins');
ok('le but « reconnexion » envoie un code', wsm_ai_code_envoyer($pdo, 'reconnexion', '+48600468003', '', 0, '10.5.0.1', 'fr') === 'ok' && ($cR = $dernier_code('+48600468003')) !== '');
ok('et se vérifie', wsm_ai_code_verifier($pdo, 'reconnexion', '+48600468003', '', $cR, '10.5.0.2')['wynik'] === 'ok');

echo "\n-- console (firmy.php) : alerte de panne, numéro effacé partout, lien mort --\n";
$fm = (string) file_get_contents(dirname(__DIR__, 2) . '/firmy.php');
ok('alerte de panne sur 24 h, texte polonais', str_contains($fm, 'SMSAPI nie wysyła SMS-ów (ostatni błąd: ') && str_contains($fm, 'Klienci logują się linkiem e-mail. Sprawdź środki i nadawcę w panelu SMSAPI.')
    && str_contains($fm, 'wsm_ai_sms_panne_derniere($pdo)') && str_contains($fm, 'time() - 86400'));
ok('« Usuń numer » : la confirmation dit « wszystkich przestrzeni », le message compte les lignes', str_contains($fm, 'Zniknie ze wszystkich przestrzeni tej osoby') && str_contains($fm, '(wierszy: '));
ok('lien du propriétaire : avertissement et bouton désactivé', str_contains($fm, 'Właściciel ma numer: link nic nie otworzy. Najpierw usuń numer.') && str_contains($fm, "\$linkMartwy ? ' disabled' : ''"));

echo "\n$pass ok, $fail échec(s)\n";
exit($fail ? 1 : 0);
