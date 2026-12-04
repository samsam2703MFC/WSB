<?php
// ============================================================================
//  Trooper — plus aucune attache au cockpit (lot 1 du socle, 04/12/2026). Un test statique, sans base ni serveur :
//  il lit src/, public/ et bin/, commentaires compris, et cherche ce qui reliait Troop au cockpit (le cookie du siège,
//  la racine du cockpit, ses clés, le jeton de service des portails). Tout passe désormais par les connexions
//  (src/connexions.php), seul fichier où l'adresse 127.0.0.1 a le droit d'apparaître (les tests locaux en http).
//      php tests/sans_cockpit.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " : $detail" : '') . "\n"; }
}
$racine = dirname(__DIR__);
// Tous les fichiers texte de src/, public/ et bin/ (les polices et les images sont binaires : sautées).
$fichiers = [];
foreach (['src', 'public', 'bin'] as $d) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$racine/$d", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $t = (string) file_get_contents($f->getPathname());
        if (str_contains(substr($t, 0, 8000), "\0")) continue;
        $fichiers[substr($f->getPathname(), strlen($racine) + 1)] = $t;
    }
}
ksort($fichiers);
/** Les fichiers (chemins relatifs à trooper/) qui contiennent le mot, sans tenir compte de la casse. */
$trouves = fn(string $mot, array $dans = ['src/', 'public/', 'bin/']): array => array_keys(array_filter($fichiers,
    fn($t, $f) => stripos($t, $mot) !== false && array_filter($dans, fn($p) => str_starts_with($f, $p)) !== [], ARRAY_FILTER_USE_BOTH));

echo "Ce qui reliait Troop au cockpit\n";
ok('les fichiers sont lus (src/, public/, bin/)', isset($fichiers['src/connexions.php'], $fichiers['public/app.js'], $fichiers['bin/worker.php']) && count($fichiers) > 30, (string) count($fichiers));
foreach (['tr_cockpit(', 'erpCle(', 'ceo_app_setting', 'cockpit_s', 'tr_racine_cockpit', 'TROOPER_COCKPIT_URL', 'service-token'] as $mot)
    ok("aucun « $mot »", $trouves($mot) === [], implode(', ', $trouves($mot)));
// Le réglage du mot de passe du siège et la constante de son cookie (R4 de la relecture du lot 1).
foreach (['tr_reglage_cockpit', 'TR_COOKIE_SIEGE'] as $mot)
    ok("aucun « $mot »", $trouves($mot) === [], implode(', ', $trouves($mot)));
// Le jeton de service des portails (X-Marketing-Service, erp_jeton_service) : Troop n'a que le jeton de ses connexions.
foreach (['jeton de service', 'erp_jeton_service', 'X-Marketing-Service'] as $mot)
    ok("aucun « $mot »", $trouves($mot) === [], implode(', ', $trouves($mot)));
// La table des clés du cockpit : ni lue ni conseillée côté serveur. (L'aide de la clé ElevenLabs dans public/app.js
// la cite encore : un changement d'écran, laissé au lot 3 avec les maquettes, comme le lien du mot de passe du siège.)
ok('aucun « erp_cles » dans src/ ni bin/', $trouves('erp_cles', ['src/', 'bin/']) === [], implode(', ', $trouves('erp_cles', ['src/', 'bin/'])));
// La clé Claude cherchée dans les boutiques WSB (tr_cle_wsb lançait le translate.php d'une boutique, avec sa
// configuration) : le socle ne lance aucun code d'une boutique (revue finale du lot 1, R36).
foreach (['tr_cle_wsb', 'wsm_tr_key', 'translate.php', "['boutiques']"] as $mot)
    ok("aucun « $mot »", $trouves($mot) === [], implode(', ', $trouves($mot)));
ok('127.0.0.1 seulement dans connexions.php', array_diff($trouves('127.0.0.1'), ['src/connexions.php']) === [], implode(', ', $trouves('127.0.0.1')));

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
