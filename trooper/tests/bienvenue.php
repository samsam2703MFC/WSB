<?php
// ============================================================================
//  Trooper — « Que veux-tu faire ? » du back office et l'assistant « Bienvenue » (lot 3 du socle, Task 8) :
//  src/bienvenue.php, public/api/admin.php (ops bienvenue, bienvenue_avancer, poste_activer), src/personnalisation.php
//  (tr_poste_activer). Le réglage `bienvenue` du client, le dirigeant seul (les autres : 403), la reprise à la première
//  étape non faite, ce qui reste (dans la langue de la personne), les connexions sans aucune clé, les agents (seul
//  `actif` change), l'isolement entre clients, l'accès support (rien d'écrit).
//  Sans réseau : SQLite, vraies pages (php -S). Port 18979 (le site). Numéros factices.
//      php tests/bienvenue.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " : $detail" : '') . "\n"; }
}
set_exception_handler(function (Throwable $e): void {
    global $ok, $ko;
    echo "  ✗ arrêt : " . get_class($e) . ' : ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    echo "\n$ok réussis, " . ($ko + 1) . " échoués\n";
    exit(1);
});

$tmp = tr_test_config('bienvenue');   // le client 1 et son dirigeant, fixé
$racine = dirname(__DIR__);

// Les personnes : le dirigeant du client 1, un franchisé et un consultant du client 1 ; le client 2 et son dirigeant.
$pdg = fn(int $c) => (int) tr_val_brut("SELECT id FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg' ORDER BY id LIMIT 1", [$c]);
$franchise = tr_personne_ecrire(['nom' => 'Franchisé essai', 'telephone' => '+32470000071', 'profil' => 'franchise', 'actif' => true]);
$consultant = tr_personne_ecrire(['nom' => 'Consultant essai', 'telephone' => '+32470000072', 'profil' => 'consultant', 'actif' => true]);
$id2 = tr_client_creer('Client 2', 'client-2', '+32470009902');
$cookiePdg = tr_test_session(1, $pdg(1));
$cookieFranchise = tr_test_session(1, $franchise);
$cookieConsultant = tr_test_session(1, $consultant);
$cookiePdgClient2 = tr_test_session($id2, $pdg($id2));

$ps = 18979;
tr_test_serveur("$racine/public", $ps, $tmp);
$n = 0;
/** Une requête au site : [code HTTP, JSON (ou null), corps brut]. */
$requete = function (string $methode, string $chemin, ?array $corps, string $cookie) use ($ps, &$n): array {
    $ch = curl_init("http://127.0.0.1:$ps$chemin");
    $h = ['Accept: application/json', 'X-Forwarded-For: 198.18.' . intdiv(++$n, 250) . '.' . ($n % 250 + 1)];
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; $h[] = 'X-Trooper: 1'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps)); }
    if ($cookie !== '') $h[] = 'Cookie: ' . $cookie;
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true), $r];
};
$adminGet = fn(string $op, string $cookie) => $requete('GET', '/api/admin.php' . ($op !== '' ? '?op=' . rawurlencode($op) : ''), null, $cookie);
$adminPost = fn(string $cookie, array $corps) => $requete('POST', '/api/admin.php', $corps, $cookie);
/** La mise en route vue par la personne du cookie (GET admin.php?op=bienvenue). */
$bienvenue = function (string $cookie) use ($adminGet): array {
    [$c, $j, $r] = $adminGet('bienvenue', $cookie);
    if ($c !== 200 || !is_array($j)) throw new RuntimeException("bienvenue : HTTP $c $r");
    return $j;
};
$avancer = fn(string $cookie, string $etape) => $adminPost($cookie, ['op' => 'bienvenue_avancer', 'etape' => $etape]);
/** Là où l'assistant reprend : la première étape non faite (la fin quand les trois sont faites). */
$premiereNonFaite = function (array $b): string {
    foreach ($b['etapes'] as $e) if ($e === 'fin' || !in_array($e, $b['faites'], true)) return $e;
    return 'fin';
};
$reglagePostes = fn() => json_decode((string) tr_reglage('postes', '{}'), true) ?: [];
$reglageBienvenue = fn(int $c) => tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'bienvenue'", [$c]);
$textesVerifies = function () use ($racine): int {
    exec('php ' . escapeshellarg("$racine/bin/textes.php") . ' --verifier 2>&1', $sortie, $code);
    return $code;
};

echo "Le brief\n";
ok('neuf : rien de fait, pas fini', $bienvenue($cookiePdg)['faites'] === [] && $bienvenue($cookiePdg)['fini'] === false);
ok('un franchisé n\'y a pas accès', $adminGet('bienvenue', $cookieFranchise)[0] === 403);
$avancer($cookiePdg, 'connexions');
ok('reprise : la première étape non faite', $premiereNonFaite($bienvenue($cookiePdg)) === 'equipe');
// le numéro avec son indicatif : sans « + » ni 0 en tête, il est refusé depuis la Task 1 (TR_TEL_SANS_INDICATIF)
$adminPost($cookiePdg, ['op' => 'personne', 'nom' => 'Ola', 'telephone' => '+32470000088', 'profil' => 'franchise', 'email' => 'ola@essai.be']);
ok('l\'équipe garde le courriel', tr_val_brut('SELECT email FROM ai_tro_personnes WHERE telephone = ?', ['+32470000088']) === 'ola@essai.be');
$posteAvant = $reglagePostes()['directeur-financier'] ?? [];
$adminPost($cookiePdg, ['op' => 'poste_activer', 'id' => 'directeur-financier', 'actif' => false]);
ok('poste_activer ne touche que actif', array_diff_key($reglagePostes()['directeur-financier'], ['actif' => 1]) == array_diff_key($posteAvant, ['actif' => 1]) && $reglagePostes()['directeur-financier']['actif'] === false);
ok('ce qui reste est dit', in_array('Aucune connexion', $bienvenue($cookiePdg)['reste'], true));
$avancer($cookiePdg, 'fin');
ok('fini : ne revient plus', $bienvenue($cookiePdg)['fini'] === true);
ok('le client 2 n\'a rien de la mise en route du client 1', $bienvenue($cookiePdgClient2)['faites'] === []);
ok('les écrans sont traduits', $textesVerifies() === 0);

echo "La forme de la mise en route\n";
$b = $bienvenue($cookiePdg);
ok('les quatre étapes, dans l\'ordre', $b['etapes'] === ['connexions', 'equipe', 'agents', 'fin']);
ok('le réglage du client : {"faites": […], "fini": …}', json_decode((string) $reglageBienvenue(1), true) === ['faites' => ['connexions'], 'fini' => true], (string) $reglageBienvenue(1));
$r2 = $avancer($cookiePdgClient2, 'agents');
$r2b = $avancer($cookiePdgClient2, 'connexions');
$avancer($cookiePdgClient2, 'agents');
ok('avancer rend la mise en route (et le reste de la page)', $r2[0] === 200 && ($r2[1]['bienvenue']['faites'] ?? null) === ['agents'] && isset($r2[1]['postes']), json_encode($r2[1]['bienvenue'] ?? $r2[2]));
ok('… les étapes faites dans l\'ordre des étapes, chacune une fois', $bienvenue($cookiePdgClient2)['faites'] === ['connexions', 'agents'] && $r2b[0] === 200);
ok('… la reprise saute ce qui est fait', $premiereNonFaite($bienvenue($cookiePdgClient2)) === 'equipe');
ok('… chez le client 2 seulement : le client 1 garde la sienne', json_decode((string) $reglageBienvenue(1), true) === ['faites' => ['connexions'], 'fini' => true]
    && $bienvenue($cookiePdg)['faites'] === ['connexions']);
$avant = $reglageBienvenue($id2);
$inconnue = $avancer($cookiePdgClient2, 'ailleurs');
ok('une étape inconnue : 422, rien d\'écrit', $inconnue[0] === 422 && $reglageBienvenue($id2) === $avant, $inconnue[2]);
$avancer($cookiePdgClient2, 'equipe');
ok('les trois faites, pas fini : la reprise va à la fin', $premiereNonFaite($bienvenue($cookiePdgClient2)) === 'fin' && $bienvenue($cookiePdgClient2)['fini'] === false);

echo "La reprise après une reconnexion\n";
$cookiePdgClient2Bis = tr_test_session($id2, $pdg($id2));
ok('une nouvelle session du dirigeant reprend là où il en était', $bienvenue($cookiePdgClient2Bis)['faites'] === ['connexions', 'equipe', 'agents']
    && $premiereNonFaite($bienvenue($cookiePdgClient2Bis)) === 'fin');
$avancer($cookiePdgClient2Bis, 'fin');
$avancer($cookiePdgClient2Bis, 'equipe');
ok('fini : une étape rouverte ensuite ne le défait pas', $bienvenue($cookiePdgClient2)['fini'] === true);
tr_q_brut("DELETE FROM ai_tro_reglages WHERE client_id = ? AND cle = 'bienvenue'", [$id2]);
tr_q_brut("INSERT INTO ai_tro_reglages (client_id, cle, val, secret, maj) VALUES (?, 'bienvenue', ?, 0, ?)", [$id2, '{"faites": "tout", "fini": "oui"}', tr_maintenant()]);
ok('un réglage abîmé en base : rien de fait, pas fini (sans erreur)', $bienvenue($cookiePdgClient2)['faites'] === [] && $bienvenue($cookiePdgClient2)['fini'] === false);
tr_q_brut("UPDATE ai_tro_reglages SET val = ? WHERE client_id = ? AND cle = 'bienvenue'", ['{"faites": ["agents", "ailleurs", "agents", "connexions"], "fini": false}', $id2]);
ok('… des étapes inconnues ou en double : écartées', $bienvenue($cookiePdgClient2)['faites'] === ['connexions', 'agents']);

echo "Le dirigeant seul\n";
foreach (['franchisé' => $cookieFranchise, 'consultant' => $cookieConsultant] as $qui => $cookie) {
    $avantB = $reglageBienvenue(1); $avantP = tr_reglage('postes', '{}');
    $codes = [$adminGet('bienvenue', $cookie)[0], $adminGet('', $cookie)[0], $avancer($cookie, 'equipe')[0],
        $adminPost($cookie, ['op' => 'poste_activer', 'id' => 'acheteur', 'actif' => false])[0]];
    ok("un $qui : 403 partout (lire, avancer, activer un agent), rien d'écrit", $codes === [403, 403, 403, 403]
        && $reglageBienvenue(1) === $avantB && tr_reglage('postes', '{}') === $avantP, json_encode($codes));
}
ok('sans session : 401', $adminGet('bienvenue', '')[0] === 401 && $avancer('', 'equipe')[0] === 401);

echo "Les agents (tr_poste_activer)\n";
$adminPost($cookiePdg, ['op' => 'poste', 'id' => 'acheteur', 'nom' => 'Acheteur du réseau', 'mots' => 'stock, inventaire', 'prend' => 'achats, fournisseurs']);
$acheteur = $reglagePostes()['acheteur'];
$off = $adminPost($cookiePdg, ['op' => 'poste_activer', 'id' => 'acheteur', 'actif' => false]);
ok('couper un agent : seul actif change (nom, mots, prend restent)', $off[0] === 200 && $reglagePostes()['acheteur'] == ['actif' => false] + $acheteur && $reglagePostes()['acheteur']['actif'] === false
    && $reglagePostes()['acheteur']['nom'] === 'Acheteur du réseau' && $reglagePostes()['acheteur']['mots'] === 'stock, inventaire', json_encode($reglagePostes()['acheteur'], JSON_UNESCAPED_UNICODE));
ok('… il sort des postes actifs (tr_roles), reste au back office, inactif', !isset(tr_roles()['acheteur']) && isset(tr_roles(true)['acheteur'])
    && !array_values(array_filter($off[1]['postes'], fn($p) => $p['id'] === 'acheteur'))[0]['actif']);
$adminPost($cookiePdg, ['op' => 'poste_activer', 'id' => 'acheteur', 'actif' => true]);
ok('… le rallumer : actif, le reste intact', $reglagePostes()['acheteur'] == ['actif' => true] + $acheteur && $reglagePostes()['acheteur']['actif'] === true && isset(tr_roles()['acheteur']));
$avantP = tr_reglage('postes', '{}');
$inconnu = $adminPost($cookiePdg, ['op' => 'poste_activer', 'id' => 'astronaute', 'actif' => true]);
ok('un poste inconnu : 422 « poste inconnu », rien d\'écrit', $inconnu[0] === 422 && ($inconnu[1]['erreur'] ?? '') === 'poste inconnu' && tr_reglage('postes', '{}') === $avantP, $inconnu[2]);
try { tr_poste_activer('astronaute', false); $leve = false; } catch (InvalidArgumentException $e) { $leve = true; }
ok('… tr_poste_activer le refuse aussi, sans écrire', $leve && tr_reglage('postes', '{}') === $avantP);
tr_poste_activer('formateur', false);
ok('un agent jamais réglé : sa ligne ne porte que actif', $reglagePostes()['formateur'] === ['actif' => false]);
tr_poste_activer('formateur', true);
$adminPost($cookiePdg, ['op' => 'poste_activer', 'id' => 'acheteur', 'actif' => 'false']);
ok('… « false » en texte coupe aussi', ($reglagePostes()['acheteur']['actif'] ?? null) === false);
tr_poste_activer('acheteur', true);
// A7 (registre 233) : sans actif, ou illisible, l'agent était coupé sans rien dire (FILTER_VALIDATE_BOOLEAN rend false)
$avantP = tr_reglage('postes', '{}');
$refusActif = array_map(fn(array $corps) => $adminPost($cookiePdg, ['op' => 'poste_activer', 'id' => 'acheteur'] + $corps)[0],
    ['sans' => [], 'illisible' => ['actif' => 'peut-être'], 'vide' => ['actif' => ''], 'null' => ['actif' => null], 'liste' => ['actif' => [true]], 'nombre' => ['actif' => 5]]);
ok('poste_activer sans actif, ou illisible (texte, vide, null, liste, nombre) : 422, l\'agent reste allumé, rien d\'écrit',
    $refusActif === array_fill_keys(array_keys($refusActif), 422) && tr_reglage('postes', '{}') === $avantP && ($reglagePostes()['acheteur']['actif'] ?? null) === true,
    json_encode($refusActif));
ok('… 1 et 0, « true » et « false », « on » et « off » se lisent', $adminPost($cookiePdg, ['op' => 'poste_activer', 'id' => 'acheteur', 'actif' => 0])[0] === 200
    && ($reglagePostes()['acheteur']['actif'] ?? null) === false && $adminPost($cookiePdg, ['op' => 'poste_activer', 'id' => 'acheteur', 'actif' => 'on'])[0] === 200
    && ($reglagePostes()['acheteur']['actif'] ?? null) === true);
ok('les postes de TR_ROLES, chacun avec son interrupteur (actif) au back office', count($off[1]['postes']) === count(TR_ROLES)
    && !array_filter($off[1]['postes'], fn($p) => !is_bool($p['actif'])));

echo "Ce qui reste (une liste courte)\n";
$reste = fn(string $cookie) => $bienvenue($cookie)['reste'];
ok('le client 2, neuf : aucune connexion, seul dans l\'équipe', $reste($cookiePdgClient2) === ['Aucune connexion', 'Seul dans l\'équipe'], json_encode($reste($cookiePdgClient2), JSON_UNESCAPED_UNICODE));
tr_client_fixer($id2);
foreach (array_keys(TR_ROLES) as $r) tr_poste_activer($r, false);
tr_personne_ecrire(['nom' => 'Anna essai', 'telephone' => '+48500000073', 'profil' => 'franchise', 'actif' => true]);
tr_client_fixer(1);
ok('… aucun agent actif ; une deuxième personne : plus seul', $reste($cookiePdgClient2) === ['Aucune connexion', 'Aucun agent actif'], json_encode($reste($cookiePdgClient2), JSON_UNESCAPED_UNICODE));
ok('… le client 1 n\'en a rien (ses agents, son équipe)', !in_array('Aucun agent actif', $reste($cookiePdg), true) && !in_array('Seul dans l\'équipe', $reste($cookiePdg), true));
tr_client_fixer($id2);
tr_connexion_poser('smsapi', [], 'cle-smsapi-factice-du-client-2-0123456789');
tr_client_fixer(1);
$avecSms = $bienvenue($cookiePdgClient2);
ok('une clé SMS : une connexion (plus « Aucune connexion »), dite branchée', !in_array('Aucune connexion', $avecSms['reste'], true)
    && $avecSms['connexions'] === ['cockpit' => false, 'social' => false, 'marketing' => false, 'landing' => false, 'sms' => true, 'api' => 0], json_encode($avecSms['connexions']));
tr_connexion_ecrire('cockpit', 'http://127.0.0.1:18980/consultant_bo/api/cockpit', [], TR_TEST_JETON);
tr_connexion_ecrire('marketing', 'http://127.0.0.1:18980/api/v1/marketing', [], TR_TEST_JETON);
$c1 = $bienvenue($cookiePdg)['connexions'];
ok('le cockpit et le Marketing du client 1 : chacun sous son nom ; « API de votre système » reste à 0 (T8-5)',
    $c1 === ['cockpit' => true, 'social' => false, 'marketing' => true, 'landing' => false, 'sms' => false, 'api' => 0] && !in_array('Aucune connexion', $bienvenue($cookiePdg)['reste'], true), json_encode($c1));
ok('… chez lui seulement : le client 2 n\'a ni cockpit ni Marketing', $bienvenue($cookiePdgClient2)['connexions']['cockpit'] === false
    && $bienvenue($cookiePdgClient2)['connexions']['marketing'] === false && $bienvenue($cookiePdgClient2)['connexions']['api'] === 0);
// T8-5 : le Marketing seul, puis Landing seul, chez deux clients neufs : chacun est une connexion sous son nom, pas une API saisie
$id3 = tr_client_creer('Client 3', 'client-3', '+32470009903');
$id4 = tr_client_creer('Client 4', 'client-4', '+32470009904');
tr_client_fixer($id3); tr_connexion_ecrire('marketing', 'http://127.0.0.1:18980/api/v1/marketing', [], TR_TEST_JETON);
tr_client_fixer($id4); tr_connexion_ecrire('landing', 'http://127.0.0.1:18980/landing', [], TR_TEST_JETON);
tr_client_fixer(1);
$b3 = $bienvenue(tr_test_session($id3, $pdg($id3)));
$b4 = $bienvenue(tr_test_session($id4, $pdg($id4)));
ok('le Marketing seul : dit sous « marketing », api à 0, plus « Aucune connexion »', $b3['connexions'] === ['cockpit' => false, 'social' => false, 'marketing' => true, 'landing' => false, 'sms' => false, 'api' => 0]
    && !in_array('Aucune connexion', $b3['reste'], true), json_encode($b3));
ok('Landing seul : dit sous « landing », api à 0, plus « Aucune connexion »', $b4['connexions'] === ['cockpit' => false, 'social' => false, 'marketing' => false, 'landing' => true, 'sms' => false, 'api' => 0]
    && !in_array('Aucune connexion', $b4['reste'], true), json_encode($b4));
[, , $brut1] = $adminGet('', $cookiePdg);
[, , $brut2] = $adminGet('', $cookiePdgClient2);
[, , $brutB] = $adminGet('bienvenue', $cookiePdgClient2);
ok('aucune clé dans les réponses (ni le jeton, ni la clé SMS, ni un bout)', !str_contains($brut1 . $brut2 . $brutB, TR_TEST_JETON)
    && !str_contains($brut1 . $brut2 . $brutB, 'cle-smsapi') && !str_contains($brut1 . $brut2 . $brutB, '23456789') && !str_contains($brut1 . $brut2 . $brutB, '89abcdef'));
$depuisPage = json_decode($brut1, true)['bienvenue'] ?? null;
ok('la page du back office porte la mise en route (connexions comprises)', is_array($depuisPage) && $depuisPage['connexions'] === $c1 && $depuisPage['etapes'] === ['connexions', 'equipe', 'agents', 'fin']);

echo "Dans la langue de la personne\n";
$pl = require "$racine/lang/pl.php";
tr_q_brut('UPDATE ai_tro_personnes SET langue = ? WHERE id = ?', ['pl', $pdg($id2)]);
$restePl = $bienvenue($cookiePdgClient2)['reste'];
ok('en polonais : ce qui reste en polonais (le texte de lang/pl.php)', isset($pl['Aucun agent actif']) && $restePl === [$pl['Aucun agent actif']], json_encode($restePl, JSON_UNESCAPED_UNICODE));
ok('… chaque texte de la mise en route traduit en pl, en, nl', !array_filter(['Aucune connexion', 'Seul dans l\'équipe', 'Aucun agent actif'],
    fn($t) => !isset($pl[$t], (require "$racine/lang/en.php")[$t], (require "$racine/lang/nl.php")[$t])));
tr_q_brut('UPDATE ai_tro_personnes SET langue = ? WHERE id = ?', ['fr', $pdg($id2)]);

echo "L'accès support (lecture seule)\n";
$exploitant = tr_exploitant_ajouter('+32470009977', 'Exploitant essai');
tr_support_ouvrir($exploitant, $id2);
$cookieSupport = 'troop_s=' . $_COOKIE[TR_COOKIE_TROOP];
unset($_COOKIE[TR_COOKIE_TROOP]);
tr_client_fixer(1);
$avantB = $reglageBienvenue($id2);
$avantP = tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'postes'", [$id2]);
$lu = $adminGet('', $cookieSupport);
$codes = [$lu[0], $adminGet('bienvenue', $cookieSupport)[0], $avancer($cookieSupport, 'fin')[0],
    $adminPost($cookieSupport, ['op' => 'poste_activer', 'id' => 'acheteur', 'actif' => true])[0],
    $adminPost($cookieSupport, ['op' => 'personne', 'nom' => 'Intrus', 'telephone' => '+32470000079', 'profil' => 'franchise'])[0]];
ok('le support lit la mise en route ; avancer, activer, ajouter : 403', $codes === [200, 200, 403, 403, 403] && is_array($lu[1]['bienvenue'] ?? null), json_encode($codes));
ok('… rien d\'écrit (la mise en route, les agents, l\'équipe)', $reglageBienvenue($id2) === $avantB
    && tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'postes'", [$id2]) === $avantP
    && !tr_val_brut('SELECT id FROM ai_tro_personnes WHERE telephone = ?', ['+32470000079']));

echo "L'écran (admin/index.html, admin.js, admin.css)\n";
$lire = fn(string $f) => (string) file_get_contents("$racine/public/$f");
$js = $lire('admin/admin.js'); $html = $lire('admin/index.html'); $css = $lire('admin/admin.css');
ok('le back office s\'ouvre sur « Que veux-tu faire ? » (en tête du rail, la section par défaut)',
    preg_match('#<nav id="menu"[^>]*>\s*<button data-s="accueil" class="on">Que veux-tu faire \?</button>#', $html) === 1
    && str_contains($js, "(location.hash || '#accueil')") && !str_contains($js, "'#acces'"));
ok('la bande des postes ne se montre ni à l\'accueil, ni dans l\'assistant, ni sur les connexions (ni dans « Ajouter une API »)', str_contains($js, "\$('#bande-postes').hidden = ['theme', 'accueil', 'bienvenue', 'connexions', 'api'].includes(section)"));
ok('« Terminer la mise en route » : tant que Bienvenue n\'est pas fini', preg_match("/if \\(!b\\.fini\\)[^\\n]*Terminer la mise en route/", $js) === 1);
ok('les textes de l\'accueil et de l\'assistant passent par t()', !preg_match('/>(Que veux-tu faire|Reprendre|Suivant|Plus tard|Terminer|Votre équipe|Vos agents|Vos connexions)\b/u', $js));
// les commentaires du code ne sont pas l'écran (même règle que tests/theme.php)
$sansCommentaires = fn(string $s) => (string) preg_replace(['#/\*.*?\*/#s', '#(?<![:"\'])//[^\n]*#'], '', $s);
// la relecture (T8-3, T8-4, T8-5) : seuls les états validés (bo-1 à bo-5)
ok('l\'accueil fini : ni « Revoir la mise en route » ni autre tuile que les deux validées (T8-3)', !str_contains($js, 'Revoir la mise en route')
    && substr_count($js, 'class="bv-action"') === 2);
ok('un non-dirigeant : l\'écran d\'avant (l\'alerte seule dans #corps), sans accueil réduit (T8-3)', !preg_match('/accueilReduit|bo-reduit/', $js . $css)
    && str_contains($js, "if (r.status === 403 && !corps) { \$('#corps').innerHTML = `<div class=\"alerte\">\${esc(j.siege ? t('Le back office est réservé au siège (profil Dirigeant).') : j.erreur || 'HTTP 403')}</div>`; throw new Error('refusé'); }")
    && str_contains($js, "if (!['connexion', 'refusé'].includes(e.message))"));
ok('« Votre contact Trooper les branche pour vous. » : seulement quand rien n\'est branché (T8-4)',
    preg_match('/\$\{rien \? `<p class="bv-doux bv-note">\$\{esc\(t\(\'Votre contact Trooper les branche pour vous\.\'\)\)\}<\/p>` : \'\'\}/', $js) === 1
    && str_contains($js, 'rien = !(c.cockpit || c.social || c.marketing || c.landing || c.sms || c.api)'));
ok('Marketing et Landing : une ligne chacun, seulement branchés ; l\'API ne compte que les API saisies (T8-5)',
    str_contains($js, "c.marketing ? ligne('Marketing'") && str_contains($js, "c.landing ? ligne(t('Site Landing')"));
ok('les règles de forme : ni tiret cadratin, ni pilule (admin.css, admin.js)', !str_contains($sansCommentaires($js . $css), "\u{2014}")
    && !preg_match('/border-radius:\s*(50%|999px|[2-9][0-9]px)/', $sansCommentaires($css)));

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
