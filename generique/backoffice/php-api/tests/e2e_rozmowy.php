<?php
// ============================================================================
//  e2e_rozmowy.php — « Umów rozmowę » : la demande, l'heure, le SMS 5 min avant.
//
//  Ce qui est démontré :
//   1. LA DEMANDE est gardée comme le contact : piège, jeton horodaté, accord ;
//      le numéro est exigé pour « téléphone » et « SMS », l'adresse pour « e-mail ».
//   2. ELLE ENTRE DANS LA MESSAGERIE et dans wsm_rozmowy ; le client reçoit un
//      accusé par SMS.
//   3. LE RAPPEL PART 5 MINUTES AVANT, une seule fois ; pas avant ; pas la nuit ;
//      pas plus de 10 minutes après l'heure ; une panne de SMSAPI réessaie.
//
//  Aucun appel réseau : SMSAPI et l'horloge sont remplacés.
//  Usage :  php tests/e2e_rozmowy.php
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/rozmowy.php';
require_once dirname(__DIR__) . '/contact.php';
require_once dirname(__DIR__) . '/smsapi.php';
$pdo = wsm_bootstrap();
wsm_rozmowy_ensure($pdo);
$pdo->exec("DELETE FROM wsm_rozmowy");

// SMSAPI branché sur un faux : on note chaque SMS « envoyé ».
wsm_config_overlay(['smsapi' => ['token' => 'test-token', 'nadawca' => 'MyCobot']]);
$envoyes = []; $panne = false;
wsm_sms_transport(function (string $m, string $path, array $p) use (&$envoyes, &$panne) {
    if ($panne) return [503, null, 'fake'];
    $envoyes[] = $p;
    return [200, ['count' => 1, 'list' => [['id' => 'sms-' . count($envoyes)]]], 'fake'];
});
// Lundi 30 novembre 2026, 10:00 à Varsovie : en journée.
$t0 = (new DateTime('2026-11-30 10:00:00', new DateTimeZone('Europe/Warsaw')))->getTimestamp();
wsm_sms_teraz($t0);
// Une adresse propre à ce passage (2001:db8::/32, réservée à la documentation) :
// le plafond par IP du contact ne doit pas compter les passages précédents.
$_SERVER['REMOTE_ADDR'] = '2001:db8:' . implode(':', str_split(bin2hex(random_bytes(8)), 4));

echo "webshop_mrszoko — end-to-end Umów rozmowę\n\n-- prośba --\n";
$base = ['name' => 'Anna', 'kanal' => 'tel', 'phone' => '+48 600 100 200', 'consent' => '1', '_ts' => wsm_contact_stamp(time() - 30), '_zgoda' => 'zgoda test'];

[$id, $e] = wsm_rozmowa_submit($pdo, ['firma_www' => 'spam'] + $base, 'pl');
ok('le piège arrête un robot', $id === 0 && isset($e['_bot']), $e);
[$id, $e] = wsm_rozmowa_submit($pdo, array_merge($base, ['phone' => '']), 'pl');
ok('« téléphone » sans numéro : refusé', $id === 0 && isset($e['phone']), $e);
[$id, $e] = wsm_rozmowa_submit($pdo, array_merge($base, ['kanal' => 'mail', 'phone' => '', 'email' => '']), 'pl');
ok('« e-mail » sans adresse : refusé', $id === 0 && isset($e['email']), $e);
[$id, $e] = wsm_rozmowa_submit($pdo, array_merge($base, ['consent' => '']), 'pl');
ok('sans accord : refusé', $id === 0 && isset($e['consent']), $e);

$avant = count($envoyes);
[$id, $e] = wsm_rozmowa_submit($pdo, $base + ['temat' => 'Paletyzacja kartonów'], 'fr');
ok('une demande complète est gardée', $id > 0 && !$e, $e);
$r = wsm_rozmowa_get($pdo, $id);
ok('… « nowa », en français, avec le texte de l\'accord', ($r['status'] ?? '') === 'nowa' && $r['lang'] === 'fr' && $r['zgoda_tekst'] === 'zgoda test', $r);
$m = $pdo->query("SELECT subject, direction FROM wsm_messages WHERE id = " . (int) $r['message_id'])->fetch();
ok('… et dans la messagerie (Poczta)', $m && $m['direction'] === 'wejscie' && str_contains($m['subject'], 'Umów rozmowę'), $m);
ok('… le client reçoit un accusé par SMS, dans sa langue', count($envoyes) === $avant + 1 && str_contains($envoyes[$avant]['message'] ?? '', 'rappelons'), $envoyes[$avant] ?? null);

echo "\n-- godzina i przypomnienie --\n";
[$okZ, ] = wsm_rozmowa_zaplanuj($pdo, $id, $t0 - 3600, 'test');
ok('une heure passée est refusée', !$okZ);
[$okZ, $msg] = wsm_rozmowa_zaplanuj($pdo, $id, $t0 + 30 * 60, 'test');
ok('l\'appel est fixé à 10:30', $okZ && wsm_rozmowa_get($pdo, $id)['status'] === 'zaplanowana', $msg);

$n0 = count($envoyes);
wsm_sms_teraz($t0 + 20 * 60);                          // 10:20 : trop tôt
ok('à 10:20, pas encore de rappel', wsm_rozmowy_pompa($pdo) === 0 && count($envoyes) === $n0);
$panne = true; wsm_sms_teraz($t0 + 25 * 60);          // 10:25, SMSAPI en panne
wsm_rozmowy_pompa($pdo);
ok('SMSAPI en panne : rien n\'est marqué, on réessaiera', wsm_rozmowa_get($pdo, $id)['przypomnienie_at'] === null);
$panne = false; wsm_sms_teraz($t0 + 26 * 60);         // 10:26
ok('à 10:26, le rappel part', wsm_rozmowy_pompa($pdo) === 1 && count($envoyes) === $n0 + 1, $envoyes[$n0] ?? null);
ok('… avec l\'heure de l\'appel, à l\'heure de Varsovie (10:30)', str_contains($envoyes[$n0]['message'] ?? '', '10:30'), $envoyes[$n0]['message'] ?? '');
ok('l\'heure saisie dans la console est celle de Varsovie', wsm_rozmowa_parse('2026-11-30T10:30') === $t0 + 30 * 60);
ok('… et une seule fois', wsm_rozmowy_pompa($pdo) === 0 && count($envoyes) === $n0 + 1);
ok('… noté « sms »', wsm_rozmowa_get($pdo, $id)['przypomnienie'] === 'sms');

echo "\n-- spóźnienie i noc --\n";
[$id2, ] = wsm_rozmowa_submit($pdo, array_merge($base, ['name' => 'Piotr']), 'pl');
wsm_sms_teraz($t0); wsm_rozmowa_zaplanuj($pdo, $id2, $t0 + 60, 'test');
$n1 = count($envoyes);
wsm_sms_teraz($t0 + 20 * 60);                          // 19 min après l'heure
wsm_rozmowy_pompa($pdo);
ok('un appel en retard de plus de 10 min n\'a plus de rappel', count($envoyes) === $n1 && str_starts_with(wsm_rozmowa_get($pdo, $id2)['przypomnienie'], 'pominięte'));

$nuit = (new DateTime('2026-11-30 21:30:00', new DateTimeZone('Europe/Warsaw')))->getTimestamp();
[$id3, ] = wsm_rozmowa_submit($pdo, array_merge($base, ['name' => 'Ewa', 'email' => '']), 'pl');
wsm_sms_teraz($nuit - 600); wsm_rozmowa_zaplanuj($pdo, $id3, $nuit + 4 * 60, 'test');
$n2 = count($envoyes);
wsm_sms_teraz($nuit); wsm_rozmowy_pompa($pdo);
ok('pas de SMS la nuit (21:30), et sans adresse rien d\'autre ne part', count($envoyes) === $n2 && wsm_rozmowa_get($pdo, $id3)['przypomnienie'] === 'pominięte: brak kanału', wsm_rozmowa_get($pdo, $id3));

[$okS, ] = wsm_rozmowa_status($pdo, $id, 'zrobiona', 'test');
ok('« zrobiona » ferme la demande', $okS && wsm_rozmowa_get($pdo, $id)['status'] === 'zrobiona');
$l = wsm_rozmowy_lista($pdo);
ok('la liste range nouvelles / prévues / closes', count($l['zamkniete']) >= 1 && is_array($l['nowe']) && is_array($l['zaplanowane']));

$pdo->exec("DELETE FROM wsm_rozmowy");
$pdo->prepare("DELETE FROM wsm_messages WHERE actor = ?")->execute(['formularz|' . $_SERVER['REMOTE_ADDR']]);
echo "\n" . ($fail === 0 ? "OK — $pass assertions" : "ÉCHEC — $fail sur " . ($pass + $fail)) . "\n";
exit($fail === 0 ? 0 : 1);
