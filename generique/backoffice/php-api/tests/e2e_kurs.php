<?php
// ============================================================================
//  e2e_kurs.php — les prix en euros : le cours NBP et l'arrondi.
//
//  Ce qui est démontré :
//   1. L'ARRONDI NE JOUE JAMAIS CONTRE LE CLIENT : vers le bas, à la dizaine ;
//      sous 10 €, à l'euro (jamais zéro pour un prix non nul).
//   2. LE COURS VIENT DU NBP ET D'AILLEURS NULLE PART : une réponse illisible,
//      une erreur HTTP ou un cours absurde ne remplacent pas un cours connu.
//   3. UN COURS TROP VIEUX N'EST PAS UTILISÉ : la boutique reste en złotys.
//
//  Aucun appel réseau : le transport HTTP est remplacé.
//  Usage :  php tests/e2e_kurs.php
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/kurs.php';
$pdo = wsm_bootstrap();

echo "webshop_mrszoko — end-to-end kurs EUR (NBP)\n\n";

echo "-- zaokrąglanie w dół do dziesiątek --\n";
ok('89 900 zł à 4,20 → 21 400 € (21 404,76 arrondi vers le bas)', wsm_kurs_eur(8990000, 4.20) === 21400, wsm_kurs_eur(8990000, 4.20));
ok('249 zł à 4,25 → 50 € (58,59 → 50)', wsm_kurs_eur(24900, 4.25) === 50, wsm_kurs_eur(24900, 4.25));
ok('pile 100 € reste 100 €', wsm_kurs_eur(42000, 4.20) === 100, wsm_kurs_eur(42000, 4.20));
ok('99,99 € → 90 € (jamais vers le haut)', wsm_kurs_eur(41996, 4.20) === 90, wsm_kurs_eur(41996, 4.20));
ok('sous 10 € : à l\'euro (7,85 € → 7 €), jamais zéro', wsm_kurs_eur(3297, 4.20) === 7, wsm_kurs_eur(3297, 4.20));
ok('prix nul ou cours nul → 0', wsm_kurs_eur(0, 4.2) === 0 && wsm_kurs_eur(1000, 0.0) === 0);

echo "\n-- kurs z NBP --\n";
$pdo->prepare("DELETE FROM wsm_settings WHERE cle = ?")->execute([WSM_KURS_CLE]);
$aujourdhui = date('Y-m-d');
wsm_kurs_http(fn(string $url) => [200, json_encode(['table' => 'A', 'currency' => 'euro', 'code' => 'EUR',
    'rates' => [['no' => '231/A/NBP/2026', 'effectiveDate' => $aujourdhui, 'mid' => 4.2317]]])]);
[$okR, $msg] = wsm_kurs_odswiez($pdo, true);
ok('un cours NBP lisible est gardé', $okR && str_contains($msg, '4.2317'), $msg);
$st = $pdo->prepare("SELECT val FROM wsm_settings WHERE cle = ?"); $st->execute([WSM_KURS_CLE]);
$v = json_decode((string) $st->fetchColumn(), true);
ok('… avec sa date et son numéro de table', ($v['data'] ?? '') === $aujourdhui && ($v['tabela'] ?? '') === '231/A/NBP/2026', $v);

[$okR2, $msg2] = wsm_kurs_odswiez($pdo);
ok('moins de six heures après : on ne redemande pas', $okR2 && $msg2 === 'kurs aktualny', $msg2);

foreach ([[503, ''], [200, '<html>maintenance</html>'], [200, json_encode(['rates' => [['effectiveDate' => $aujourdhui, 'mid' => 42.0]]])]] as $i => $rep) {
    wsm_kurs_http(fn(string $url) => $rep);
    [$okX, ] = wsm_kurs_odswiez($pdo, true);
    $st->execute([WSM_KURS_CLE]); $v2 = json_decode((string) $st->fetchColumn(), true);
    ok('réponse fausse n°' . ($i + 1) . ' refusée, le cours connu reste', !$okX && (float) ($v2['mid'] ?? 0) === 4.2317, $v2);
}

echo "\n-- stary kurs --\n";
$vieux = json_encode(['mid' => 4.30, 'data' => date('Y-m-d', time() - 15 * 86400), 'pobrano' => time()]);
$pdo->prepare("DELETE FROM wsm_settings WHERE cle = ?")->execute([WSM_KURS_CLE]);
$pdo->prepare("INSERT INTO wsm_settings (cle, val, secret, updated_at, updated_by) VALUES (?,?,0,?,?)")
    ->execute([WSM_KURS_CLE, $vieux, date('Y-m-d H:i:s'), 'test']);
ok('un cours de quinze jours n\'est pas utilisé', wsm_kurs_get($pdo) === null);

$pdo->prepare("DELETE FROM wsm_settings WHERE cle = ?")->execute([WSM_KURS_CLE]);
echo "\n" . ($fail === 0 ? "OK — $pass assertions" : "ÉCHEC — $fail sur " . ($pass + $fail)) . "\n";
exit($fail === 0 ? 0 : 1);
