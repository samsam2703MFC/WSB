<?php
// ============================================================================
//  Trooper — les quatre langues de l'écran (lot 3 du socle, Task 4) : fr (la source, le texte français est la clé),
//  pl, en, nl ; tr_t() côté serveur (src/langues.php, lang/<langue>.php), t() côté écran (public/i18n.js,
//  public/lang/<langue>.json produit par bin/textes.php). La langue : la personne, sinon son client, sinon fr ; avant
//  la connexion (et dans la console) : le cookie trooper_langue, sinon Accept-Language, sinon fr. La personne choisit
//  la sienne (connexion.php, op langue ; l'accès support n'écrit rien) ; le SMS de connexion part dans la langue de
//  l'écran qui l'a demandé. Troop parle toujours français. Sans réseau : SQLite, faux SMSAPI, vraies pages (php -S).
//  Ports 18966 (le site), 18967 (le faux SMSAPI).
//      php trooper/tests/langues.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
// Un arrêt en route (une réponse qui n'a pas la forme attendue) compte comme un échec, et le dit.
set_exception_handler(function (Throwable $e): void {
    global $ok, $ko;
    echo "  ✗ arrêt : " . get_class($e) . ' : ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    echo "\n$ok réussis, " . ($ko + 1) . " échoués\n";
    exit(1);
});

$tmp = tr_test_config('langues');
$racine = dirname(__DIR__);
$avecLangue = fn(string $langue, callable $f) => tr_dans_langue($langue, $f);

echo "Le mécanisme\n";
ok('fr par défaut', tr_t('Se connecter') === 'Se connecter');
$avecLangue('nl', fn() => ok('nl traduit', tr_t('Se connecter') === 'Inloggen'));
$avecLangue('pl', fn() => ok('texte manquant : le français', tr_t('Texte jamais traduit') === 'Texte jamais traduit'));
ok('valeurs', $avecLangue('en', fn() => tr_t('Code envoyé au %s', '+32 470') ) === 'Code sent to +32 470');
exec(PHP_BINARY . ' ' . dirname(__DIR__) . '/bin/textes.php --verifier', $sortie, $code);
ok('tous les textes traduits dans les trois langues', $code === 0, implode("\n", $sortie));
ok('aucun tiret cadratin dans les dictionnaires', !preg_match('/—/u', implode('', array_map('file_get_contents', glob(dirname(__DIR__) . '/lang/*.php')))));
ok('… ni dans ceux de l\'écran (public/lang/*.json), ni dans i18n.js', count(glob("$racine/public/lang/*.json")) === 3
    && !preg_match('/—/u', implode('', array_map('file_get_contents', [...glob("$racine/public/lang/*.json"), "$racine/public/i18n.js"]))));
ok('les quatre langues, chacune nommée dans sa langue (une seule définition, src/langues.php)', TR_LANGUES === ['fr' => 'Français', 'pl' => 'Polski', 'en' => 'English', 'nl' => 'Nederlands']
    && !str_contains((string) file_get_contents("$racine/src/client.php"), 'const TR_LANGUES'));
ok('une valeur %d, et %% pour un %', $avecLangue('en', fn() => tr_t('Étape %d sur %d', 2, 5)) === 'Step 2 of 5'
    && tr_t('sur %s, %d %%', '300 €', 50) === 'sur 300 €, 50 %' && $avecLangue('pl', fn() => tr_t('sur %s, %d %%', '300 €', 50)) === 'z 300 €, 50%');
ok('les retouches de la relecture : pl « Loguje się… », « wznowiony / Wznów » ; en « Director » (décision T5-3), « Enter an amount… », « recorded » ; nl « ingevoerd »',
    $avecLangue('pl', fn() => [tr_t('Il entre avec ce numéro, par un code SMS.'), tr_t('Client repris.'), tr_t('Reprendre le client')])
        === ['Loguje się tym numerem, kodem z SMS-a.', 'Klient wznowiony.', 'Wznów klienta']
    && $avecLangue('en', fn() => [tr_t('Dirigeant'), tr_t('montant en dollars attendu, par exemple 123.45'), tr_t('pas relevé'), tr_t('relevé le %s', '01/12/2026')])
        === ['Director', 'Enter an amount in dollars, for example 123.45', 'not recorded yet', 'recorded on 01/12/2026']
    && str_starts_with($avecLangue('en', fn() => tr_t('prix en euros attendu, positif ou nul, par exemple 0.00003 (8 décimales au plus comptent)')), 'Enter a price in euros')
    && $avecLangue('nl', fn() => [tr_t('pas relevé'), tr_t('relevé le %s', '01/12/2026')]) === ['nog niet ingevoerd', 'ingevoerd op 01/12/2026']);
ok('la relecture des traductions (Task 5, tour 1) : en « Director » partout ; nl « bevoegdheid » pour un droit, « functie » pour un poste, « opdracht », « opgeschort » ; pl « środki », « zakładka »',
    $avecLangue('en', fn() => [tr_t('Le PDG'), tr_t('Mémoire du PDG (lecture)')]) === ['The director', 'Director\'s memory (read)']
    && $avecLangue('nl', fn() => [tr_t('Fonctions par profil'), tr_t('%d fonctions', 3), tr_t('poste inconnu'), tr_t('Mission finie : %s', 'X'), tr_t('Ton accès à Troop est suspendu.'), tr_t('différent de')])
        === ['Bevoegdheden per profiel', '3 bevoegdheden', 'onbekende functie', 'Opdracht klaar: X', 'Je toegang tot Troop is opgeschort.', 'niet gelijk aan']
    && $avecLangue('pl', fn() => tr_t('Onglets')) === 'Zakładki'
    && str_contains($avecLangue('pl', fn() => tr_t('Plus de crédit chez Anthropic, chef. Recharge le compte dans la Console (Plans & Billing) et je reprends.')), 'skończyły się środki'));
ok('un texte sans valeur n\'est pas passé à sprintf (un % y reste tel quel)', tr_t('100 % du budget') === '100 % du budget');
ok('trop peu de valeurs : le texte tel quel, jamais une erreur', tr_t('Étape %d sur %d', 2) === 'Étape %d sur %d');
ok('un contexte (« personne\x04Nom ») : le français sans lui, la traduction selon lui', tr_t("personne\x04Nom") === 'Nom'
    && $avecLangue('pl', fn() => tr_t("personne\x04Nom") . ' / ' . tr_t('Nom')) === 'Imię i nazwisko / Nazwa');
ok('la langue forcée revient ensuite', $avecLangue('pl', fn() => $avecLangue('en', fn() => tr_langue()) . tr_langue()) === 'enpl' && tr_langue() === 'fr');
ok('… même quand $f lève', (function () { try { tr_dans_langue('nl', fn() => throw new RuntimeException('x')); } catch (RuntimeException) {} return tr_langue() === 'fr'; })());
// A9 : les refus du serveur qui peuvent atteindre un écran (la voix, l'écoute, les SMS métier, les réglages de la
// maison) passent par tr_t, dans la langue de l'écran.
$refusDe = function (callable $f): string { try { $f(); } catch (Throwable $e) { return $e->getMessage(); } return ''; };
$inconnu = $avecLangue('pl', fn() => $refusDe(fn() => tr_maison_valider('maison.inconnu', ['x'])));
$trop = $avecLangue('nl', fn() => $refusDe(fn() => tr_maison_valider('visuel.polices', array_fill(0, 21, 'x'))));
ok('A9 : un refus des réglages de la maison dans la langue de l\'écran (pl, nl), la valeur gardée',
    $inconnu === $avecLangue('pl', fn() => tr_t('réglage de la maison inconnu : %s', 'maison.inconnu')) && $inconnu !== 'réglage de la maison inconnu : maison.inconnu'
    && str_contains($inconnu, 'maison.inconnu')
    && $trop === $avecLangue('nl', fn() => tr_t('%s : %d entrées au plus', 'visuel.polices', 20)) && $trop !== 'visuel.polices : 20 entrées au plus'
    && str_contains($trop, 'visuel.polices') && str_contains($trop, '20'), "$inconnu / $trop");
$a9 = ['aucune clé ElevenLabs : elle se pose sur le serveur, par l\'exploitant de la plateforme', 'ElevenLabs injoignable : %s',
    'aucune voix ElevenLabs choisie : Réglages de Troop → Voix', 'ElevenLabs : HTTP %d : %s', 'ElevenLabs : HTTP %d', 'enregistrement vide ou trop court',
    'Scribe : HTTP %d : %s', 'Scribe : HTTP %d', 'aucun jeton SMSAPI : Réglages de Troop → Clé API → SMSAPI', 'numéro illisible : %s',
    'message vide ou trop long (%d caractères au plus)', TR_CLIENT_SUSPENDU];
ok('… ceux de la voix, de l\'écoute et des SMS métier traduits en pl, en, nl (et pas un mot laissé en français)',
    array_filter($a9, fn($k) => array_filter(['pl', 'en', 'nl'], fn($l) => in_array(tr_dico($l)[$k] ?? $k, [$k, ''], true))) === []);
$litteraux = preg_match_all('/new (?:TrRefusApi|InvalidArgumentException)\(\s*[\'"]/', implode('', array_map(fn($f) => (string) file_get_contents("$racine/src/$f"), ['voix.php', 'sms.php'])));
ok('… src/voix.php, src/sms.php : aucun refus écrit en dur (sans tr_t)', $litteraux === 0, (string) $litteraux);

echo "La langue : la personne, son client, sinon fr\n";
$idNl = tr_client_nouveau(['nom' => 'Bakkerij Nul', 'slug' => 'bakkerij-nul', 'langue_defaut' => 'nl', 'budget_mois_eur' => '50',
    'societes' => [['nom' => 'Bakkerij Nul', 'genre' => 'reseau']], 'dirigeant' => ['nom' => 'Jan Peeters', 'telephone' => '+32470001101', 'email' => '']]);
tr_client_fixer($idNl);
$dirNl = tr_dirigeant();
ok('un client nl, sa personne sans langue : nl (le client)', tr_langue() === 'nl' && $dirNl['langue'] === '');
tr_moi_poser(['langue' => 'pl'] + $dirNl);
ok('… la personne a choisi pl : pl', tr_langue() === 'pl' && tr_t('Se connecter') === 'Zaloguj się');
tr_moi_poser(['langue' => 'xx'] + $dirNl);
ok('… une langue inconnue en base : celle du client', tr_langue() === 'nl');
tr_moi_poser(null);
ok('un travail de fond (sans personne) : la langue du client, jamais celle du dirigeant à sa place', tr_langue() === 'nl');
tr_client_fixer(1);
ok('le client 1 (fr) : fr', tr_langue() === 'fr');

echo "Avant la connexion : le cookie, sinon le navigateur, sinon fr\n";
$avant = tr_client_ligne();
tr_client_poser(null);
$sans = function (?string $cookie, ?string $entete): string {
    $_COOKIE = $cookie === null ? [] : [TR_COOKIE_LANGUE => $cookie];
    if ($entete === null) unset($_SERVER['HTTP_ACCEPT_LANGUAGE']); else $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $entete;
    return tr_langue();
};
ok('rien : fr', $sans(null, null) === 'fr' && $sans(null, '') === 'fr');
ok('le navigateur : nl-BE d\'abord', $sans(null, 'nl-BE,nl;q=0.9,en-US;q=0.8,en;q=0.7') === 'nl');
ok('… l\'ordre de préférence (q), pas l\'ordre d\'écriture', $sans(null, 'en;q=0.2, pl-PL;q=0.8, fr;q=0.5') === 'pl');
ok('… une langue hors des quatre est passée', $sans(null, 'de-DE,de;q=0.9,en;q=0.5') === 'en' && $sans(null, 'de,it,*') === 'fr');
ok('… q=0 : refusée', $sans(null, 'pl;q=0, nl;q=0.1') === 'nl');
ok('le cookie passe avant le navigateur', $sans('pl', 'nl-BE,nl;q=0.9') === 'pl');
ok('… un cookie inconnu ne compte pas', $sans('xx', 'en-GB') === 'en' && $sans('<b>', null) === 'fr');
$_COOKIE = []; unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
tr_client_poser($avant);

echo "La page de connexion, l'état, le SMS\n";
[$ps, $pf] = [18966, 18967];
putenv("TROOPER_SMSAPI_URL=http://127.0.0.1:$pf");
putenv("FAUX_SMS_JOURNAL=$tmp/sms.jsonl");
tr_test_serveur(__DIR__ . '/faux_smsapi.php', $pf, $tmp);
tr_test_serveur("$racine/public", $ps, $tmp);
tr_plateforme_reglage_ecrire('sms.plateforme_cle', 'sms-test-jeton-factice-1234567890', true);
$n = 0;
/** Une requête : [code HTTP, JSON, cookies posés]. $entetes : Cookie, Accept-Language… Une adresse neuve à chaque fois. */
$requete = function (string $methode, string $chemin, ?array $corps, array $entetes = []) use ($ps, &$n): array {
    $ch = curl_init("http://127.0.0.1:$ps$chemin");
    $h = ['Accept: application/json', 'X-Forwarded-For: 198.19.' . intdiv(++$n, 250) . '.' . ($n % 250 + 1)];
    foreach ($entetes as $k => $v) $h[] = "$k: $v";
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; $h[] = 'X-Trooper: 1'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps)); }
    $poses = [];
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60,
        CURLOPT_HEADERFUNCTION => function ($ch, string $l) use (&$poses): int {
            if (preg_match('/^set-cookie:\s*([^=]+)=([^;]*)/i', $l, $m)) $poses[trim($m[1])] = $m[2];
            return strlen($l);
        }]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    $j = json_decode($r, true);
    return [$c, is_array($j) ? $j : [], $poses];
};
$get = fn(string $chemin, array $entetes = []) => $requete('GET', $chemin, null, $entetes);
$post = fn(string $chemin, array $corps, array $entetes = []) => $requete('POST', $chemin, $corps, $entetes);
$cookie = fn(string ...$c) => ['Cookie' => implode('; ', $c)];
$sms = function () use ($get, $tmp): array {
    $get('/api/connexion.php');   // le serveur de test sert une requête à la fois : le SMS d'avant est parti
    return is_file("$tmp/sms.jsonl") ? array_map(fn($l) => json_decode($l, true), file("$tmp/sms.jsonl", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) : [];
};

$g = $get('/api/connexion.php');
ok('sans session ni cookie : « pas connecté », langue fr', $g[0] === 200 && $g[1] === ['connecte' => false, 'moi' => null, 'langue' => 'fr'], json_encode($g[1]));
ok('… le navigateur en polonais : pl', ($get('/api/connexion.php', ['Accept-Language' => 'pl-PL,pl;q=0.9,en;q=0.8'])[1]['langue'] ?? '') === 'pl');
ok('… le lien NL choisi (cookie) passe avant le navigateur', ($get('/api/connexion.php', ['Accept-Language' => 'pl-PL'] + $cookie('trooper_langue=nl'))[1]['langue'] ?? '') === 'nl');
ok('… et aucun cookie n\'est posé par le serveur pour ça (lire seulement)', $get('/api/connexion.php', $cookie('trooper_langue=nl'))[2] === []);

$code = $post('/api/connexion.php', ['op' => 'code', 'telephone' => TR_TEST_TEL_CLIENT_1], $cookie('trooper_langue=pl'));
$parti = array_values(array_filter($sms(), fn($s) => ($s['to'] ?? '') === ltrim(TR_TEST_TEL_CLIENT_1, '+')));
ok('l\'écran en polonais : la réponse en polonais, et rien d\'autre ({message})', $code[0] === 200
    && $code[1] === ['message' => 'Jeśli ten numer ma dostęp do Troopera, kod właśnie został wysłany.'], json_encode($code[1], JSON_UNESCAPED_UNICODE));
ok('… le SMS aussi (« Trooper: twój kod 123456, ważny 5 min »)', count($parti) === 1 && preg_match('/^Trooper: twój kod \d{6}, ważny 5 min/u', (string) $parti[0]['message']) === 1,
    json_encode($parti, JSON_UNESCAPED_UNICODE));
$codeFr = $post('/api/connexion.php', ['op' => 'code', 'telephone' => TR_TEST_TEL_CLIENT_1]);
$parti = array_values(array_filter($sms(), fn($s) => ($s['to'] ?? '') === ltrim(TR_TEST_TEL_CLIENT_1, '+')));
ok('sans cookie ni navigateur : en français, comme avant', ($codeFr[1]['message'] ?? '') === TR_SMS_MESSAGE && count($parti) === 2
    && preg_match('/^Trooper : votre code \d{6}, valable 5 min/u', (string) $parti[1]['message']) === 1, json_encode($parti, JSON_UNESCAPED_UNICODE));
$sansInd = $post('/api/connexion.php', ['op' => 'code', 'telephone' => '600 000 000'], $cookie('trooper_langue=en'));
ok('un numéro sans indicatif, l\'écran en anglais : 422 en anglais', $sansInd[0] === 422 && ($sansInd[1]['erreur'] ?? '') === 'Add the country code, for example +48.', json_encode($sansInd[1]));
$faux = $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '+32470009911', 'code' => '000000'], ['Accept-Language' => 'nl-BE']);
ok('un code faux, le navigateur en néerlandais : 401 en néerlandais', $faux[0] === 401 && ($faux[1]['erreur'] ?? '') === 'Onjuiste of verlopen code.', json_encode($faux[1]));

// La personne connectée : sa langue, puis celle de son client.
$anna = tr_personne_ecrire(['nom' => 'Anna Nowak', 'telephone' => '+48600000101', 'profil' => 'franchise', 'actif' => 1]);
$piotr = tr_personne_ecrire(['nom' => 'Piotr Lis', 'telephone' => '+48600000102', 'profil' => 'franchise', 'actif' => 1]);
$langueEnBase = fn(int $id) => (string) tr_val_brut('SELECT langue FROM ai_tro_personnes WHERE id = ?', [$id]);
$cAnna = $cookie(tr_test_session(1, $anna), 'trooper_langue=nl');
ok('une session déjà ouverte ne relit pas le cookie à chaque page : sans langue en base, celle du client (fr), rien d\'écrit',
    ($get('/api/connexion.php', $cAnna)[1]['langue'] ?? '') === 'fr' && ($get('/api/etat.php', $cAnna)[1]['langue'] ?? '') === 'fr' && $langueEnBase($anna) === '');
$choix = $post('/api/connexion.php', ['op' => 'langue', 'langue' => 'pl'], $cAnna);
ok('elle choisit Polski : 200, écrit dans sa ligne seulement', $choix[0] === 200 && $choix[1] === ['ok' => true, 'langue' => 'pl']
    && $langueEnBase($anna) === 'pl' && $langueEnBase($piotr) === '' && $langueEnBase(tr_dirigeant()['id']) === '', json_encode($choix[1]));
ok('… l\'état et la page de connexion le disent (langue pl)', ($get('/api/etat.php', $cAnna)[1]['langue'] ?? '') === 'pl'
    && ($get('/api/connexion.php', $cAnna)[1]['langue'] ?? '') === 'pl');
ok('… le réglage « langue » de Troop (sa reconnaissance vocale, fr-FR) ne bouge pas', tr_reglage('langue', 'fr-FR') === 'fr-FR'
    && !array_key_exists('langue', array_diff_key($get('/api/etat.php', $cAnna)[1]['reglages'] ?? [], tr_reglages_publics())));
foreach (['de', '', 'FR', 'fr-FR', ['pl']] as $mauvaise) {
    $r = $post('/api/connexion.php', ['op' => 'langue', 'langue' => $mauvaise], $cAnna);
    if ($r[0] !== 400) break;
}
ok('une langue hors des quatre (de, vide, FR, fr-FR, une liste) : 400, rien d\'écrit', $r[0] === 400 && $langueEnBase($anna) === 'pl', json_encode($r));
ok('… le refus est dit dans sa langue', ($r[1]['erreur'] ?? '') === 'Język: Français, Polski, English lub Nederlands.', json_encode($r[1], JSON_UNESCAPED_UNICODE));
$sansSession = $post('/api/connexion.php', ['op' => 'langue', 'langue' => 'en'], $cookie('trooper_langue=en'));
ok('sans session : 401 (connexion exigée), rien d\'écrit', $sansSession[0] === 401 && ($sansSession[1]['connexion'] ?? false) === true
    && $langueEnBase($anna) === 'pl' && $langueEnBase($piotr) === '');
ok('retour au français : fr s\'écrit aussi', $post('/api/connexion.php', ['op' => 'langue', 'langue' => 'fr'], $cAnna)[0] === 200 && $langueEnBase($anna) === 'fr'
    && ($get('/api/etat.php', $cAnna)[1]['langue'] ?? '') === 'fr');

echo "L'entrée : la langue choisie avant la connexion (les liens, le cookie) devient celle de la personne qui n'en a pas (T4-6)\n";
// Comme à l'écran : le code (lu dans le journal du faux SMSAPI), puis verifier. Rend la réponse de verifier.
$entrer = function (string $tel, array $entetes) use ($post, $sms): array {
    $post('/api/connexion.php', ['op' => 'code', 'telephone' => $tel], $entetes);
    $siens = array_values(array_filter($sms(), fn($x) => ($x['to'] ?? '') === ltrim($tel, '+')));
    $dernier = $siens ? (string) $siens[count($siens) - 1]['message'] : '';
    $code = preg_match('/\d{6}/', $dernier, $m) ? $m[0] : '';
    return $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => $tel, 'code' => $code], $entetes);
};
$e = $entrer('+48600000102', $cookie('trooper_langue=en') + ['Accept-Language' => 'nl-BE']);
ok('Piotr, sans langue, entre après avoir choisi EN : sa langue devient en (et la réponse le dit)', $e[0] === 200 && ($e[1]['connecte'] ?? false) === true
    && ($e[1]['langue'] ?? '') === 'en' && $langueEnBase($piotr) === 'en' && $langueEnBase($anna) === 'fr' && $langueEnBase(tr_dirigeant()['id']) === '',
    json_encode($e[1], JSON_UNESCAPED_UNICODE));
$marek = tr_personne_ecrire(['nom' => 'Marek Wójcik', 'telephone' => '+48600000103', 'profil' => 'franchise', 'actif' => 1]);
$e = $entrer('+48600000103', $cookie('trooper_langue=xx') + ['Accept-Language' => 'pl-PL,pl;q=0.9']);
ok('Marek entre, le navigateur en polonais, un cookie inconnu : rien d\'écrit (le navigateur n\'est pas un choix), la langue du client',
    $e[0] === 200 && ($e[1]['langue'] ?? '') === 'fr' && $langueEnBase($marek) === '', json_encode($e[1], JSON_UNESCAPED_UNICODE));
tr_maj('ai_tro_personnes', $anna, ['langue' => 'fr']);
$e = $entrer('+48600000101', $cookie('trooper_langue=nl'));
ok('Anna a déjà sa langue en base (fr) : le cookie (nl) ne l\'écrase pas', $e[0] === 200 && ($e[1]['langue'] ?? '') === 'fr' && $langueEnBase($anna) === 'fr',
    json_encode($e[1], JSON_UNESCAPED_UNICODE));
// Le même numéro chez deux clients : le compte choisi seul prend la langue.
tr_client_fixer($idNl);
$marekNl = tr_personne_ecrire(['nom' => 'Marek Wójcik', 'telephone' => '+48600000103', 'profil' => 'franchise', 'actif' => 1]);
tr_client_fixer(1);
$e = $entrer('+48600000103', $cookie('trooper_langue=pl'));
$ch = $post('/api/connexion.php', ['op' => 'choisir', 'client_id' => $idNl], $cookie('troop_c=' . ($e[2]['troop_c'] ?? ''), 'trooper_langue=pl'));
ok('deux comptes, le choix fait chez le client nl : la personne de ce compte prend pl, celle de l\'autre client rien',
    count($e[1]['comptes'] ?? []) === 2 && $ch[0] === 200 && ($ch[1]['langue'] ?? '') === 'pl'
    && tr_val_brut('SELECT langue FROM ai_tro_personnes WHERE id = ? AND client_id = ?', [$marekNl, $idNl]) === 'pl' && $langueEnBase($marek) === '',
    json_encode([$e[1], $ch[1]], JSON_UNESCAPED_UNICODE));
// Un client en néerlandais : sa personne sans langue l'a ; une autre a la sienne.
$cJan = $cookie(tr_test_session($idNl, (int) $dirNl['id']));
$etatJan = $get('/api/etat.php', $cJan);
ok('le dirigeant d\'un client nl sans langue à lui : nl', ($etatJan[1]['langue'] ?? '') === 'nl', substr(json_encode($etatJan, JSON_UNESCAPED_UNICODE), 0, 300));

echo "L'accès support : il lit la langue, il n'en écrit aucune\n";
// comme la console : sans client fixé, le client nommé par son numéro
tr_client_poser(null);
$exploitant = tr_exploitant_ajouter('+32470009977', 'Exploitant Langues');
$_COOKIE[TR_COOKIE_LANGUE] = 'en';   // le navigateur de l'exploitant a choisi EN : l'ouverture du support n'en fait rien
tr_support_ouvrir($exploitant, $idNl);
unset($_COOKIE[TR_COOKIE_LANGUE]);
tr_client_fixer(1);
$cSupport = $cookie(TR_COOKIE_TROOP . '=' . $_COOKIE[TR_COOKIE_TROOP]);
unset($_COOKIE[TR_COOKIE_TROOP]);
$avantSupport = tr_val_brut('SELECT COUNT(*) || \'/\' || COALESCE(MAX(maj), \'\') || \'/\' || GROUP_CONCAT(langue) FROM ai_tro_personnes WHERE client_id = ?', [$idNl]);
$etatSupport = $get('/api/etat.php', $cSupport);
ok('en support : l\'état dit la langue de l\'appli du client (nl)', $etatSupport[0] === 200 && ($etatSupport[1]['langue'] ?? '') === 'nl' && ($etatSupport[1]['moi']['support'] ?? false) === true);
$refus = $post('/api/connexion.php', ['op' => 'langue', 'langue' => 'en'], $cSupport);
ok('… choisir une langue : 403, et rien d\'écrit chez le client', $refus[0] === 403
    && tr_val_brut('SELECT COUNT(*) || \'/\' || COALESCE(MAX(maj), \'\') || \'/\' || GROUP_CONCAT(langue) FROM ai_tro_personnes WHERE client_id = ?', [$idNl]) === $avantSupport
    && $langueEnBase((int) $dirNl['id']) === '', json_encode($refus));

echo "La console : la langue de l'écran (le cookie, le navigateur), pas de langue en base\n";
ok('sans session : langue du cookie', ($get('/api/console.php', $cookie('trooper_langue=pl'))[1] ?? null) === ['connecte' => false, 'exploitant' => null, 'langue' => 'pl']);
ok('… du navigateur', ($get('/api/console.php', ['Accept-Language' => 'en-GB,en;q=0.9'])[1]['langue'] ?? '') === 'en');
$cCode = $post('/api/console.php', ['op' => 'code', 'telephone' => '+32470009977'], $cookie('trooper_langue=en'));
$smsExp = array_values(array_filter($sms(), fn($s) => ($s['to'] ?? '') === '32470009977'));
ok('le code de l\'exploitant, l\'écran en anglais : la réponse et le SMS en anglais', ($cCode[1]['message'] ?? '') === 'If this number has access to Trooper, a code is on its way.'
    && count($smsExp) === 1 && preg_match('/^Trooper: your code \d{6}, valid for 5 min/', (string) $smsExp[0]['message']) === 1, json_encode([$cCode[1], $smsExp], JSON_UNESCAPED_UNICODE));
tr_client_poser(null);
tr_console_ouvrir($exploitant);
tr_client_fixer(1);
$cConsole = TR_COOKIE_CONSOLE . '=' . $_COOKIE[TR_COOKIE_CONSOLE];
unset($_COOKIE[TR_COOKIE_CONSOLE]);
$ouverte = $get('/api/console.php', $cookie($cConsole, 'trooper_langue=nl'));
ok('ouverte : la langue du cookie, même avec un client fixé ailleurs', ($ouverte[1]['connecte'] ?? false) === true && ($ouverte[1]['langue'] ?? '') === 'nl');
$refuse = $post('/api/console.php', ['op' => 'client_creer', 'nom' => 'Zła', 'slug' => 'zla', 'langue_defaut' => 'de', 'budget_mois_eur' => '10',
    'societes' => [['nom' => 'Zła', 'genre' => 'reseau']], 'dirigeant' => ['nom' => 'Ewa', 'telephone' => '+48600000555', 'email' => '']], $cookie($cConsole, 'trooper_langue=pl'));
ok('« Nouveau client » refusé : le message dans la langue de l\'écran, le champ nommé', $refuse[0] === 400 && ($refuse[1]['champ'] ?? '') === 'langue_defaut'
    && ($refuse[1]['erreur'] ?? '') === 'Język domyślny: Français, Polski, English lub Nederlands.', json_encode($refuse[1], JSON_UNESCAPED_UNICODE));
$inconnu = $get('/api/console.php?op=client&id=999', $cookie($cConsole, 'trooper_langue=nl'));
ok('… un client inconnu : 404 en néerlandais', $inconnu[0] === 404 && ($inconnu[1]['erreur'] ?? '') === 'Onbekende klant.', json_encode($inconnu[1]));
$creePl = $post('/api/console.php', ['op' => 'client_creer', 'nom' => 'Ola Flora', 'slug' => 'ola-flora-essai', 'langue_defaut' => 'pl', 'budget_mois_eur' => '40',
    'societes' => [['nom' => 'Ola Flora', 'genre' => 'reseau']], 'dirigeant' => ['nom' => 'Ola Wiśniewska', 'telephone' => '+48600000556', 'email' => '']], $cookie($cConsole));
ok('l\'exploitant pose la langue par défaut d\'un client (pl) : sa personne sans langue l\'a', $creePl[0] === 200
    && (string) tr_val_brut('SELECT langue_defaut FROM ai_tro_clients WHERE id = ?', [(int) ($creePl[1]['id'] ?? 0)]) === 'pl'
    && (function () use ($creePl): bool { tr_client_fixer((int) $creePl[1]['id']); $l = tr_langue(); tr_client_fixer(1); return $l === 'pl'; })(), json_encode($creePl[1]));
echo "Les messages du serveur et les libellés du back office, dans la langue de la personne (Task 5) ; les clés ne changent pas\n";
tr_maj('ai_tro_personnes', $anna, ['langue' => 'pl']);
$bo = $get('/api/admin.php', $cookie(tr_test_session(1, $anna)));
// le refus du profil porte siege (B5 : l'écran ne le confond pas avec un autre 403, client suspendu ou support)
ok('le back office fermé à une franchisée en polonais : 403, en polonais, la même forme ({erreur, siege})', $bo[0] === 403 && $bo[1] === ['erreur' => 'tylko dla centrali', 'siege' => true], json_encode($bo, JSON_UNESCAPED_UNICODE));
$bo = $get('/api/admin.php', $cookie(tr_test_session(1, $piotr)));
ok('… en anglais pour Piotr (en)', $bo[0] === 403 && $bo[1] === ['erreur' => 'head office only', 'siege' => true], json_encode($bo, JSON_UNESCAPED_UNICODE));
$bo = $get('/api/admin.php', $cookie(tr_test_session(1, $marek), 'trooper_langue=nl'));
ok('… en français pour Marek (sans langue, client fr ; le cookie ne compte plus une fois connecté) : le texte d\'avant', $bo[0] === 403 && $bo[1] === ['erreur' => 'réservé au siège', 'siege' => true], json_encode($bo, JSON_UNESCAPED_UNICODE));
$sans = $get('/api/etat.php', $cookie('trooper_langue=pl'));
ok('sans session, l\'écran en polonais : 401, « connexion » reste la clé que l\'écran lit', $sans[0] === 401 && $sans[1] === ['erreur' => 'wymagane logowanie', 'connexion' => true], json_encode($sans, JSON_UNESCAPED_UNICODE));
// A11 (registre 157) : un cookie envoyé en tableau (trooper_langue[]=pl ; de même la session, le choix du compte,
// l'appareil, la console) ne compte pas, et ne laisse aucun avertissement « Array to string » au journal du serveur.
$journalSite = fn(): string => implode('', array_map('file_get_contents', glob("$tmp/*-$ps.log") ?: []));
$avantJournal = strlen($journalSite());
$enTableau = $get('/api/etat.php', $cookie('trooper_langue[]=pl', 'troop_s[]=1', 'troop_c[x]=2', 'troop_a[]=3') + ['Accept-Language' => 'en']);
$connexionTableau = $get('/api/connexion.php', $cookie('trooper_langue[]=pl', 'troop_s[]=1', 'troop_c[x]=2'));
$codeTableau = $post('/api/connexion.php', ['op' => 'code', 'telephone' => '+48600000101'], $cookie('trooper_langue[]=pl', 'troop_a[]=3'));
$consoleTableau = $get('/api/console.php?op=clients', $cookie('trooper_console[]=1', 'trooper_langue[]=nl'));
$get('/api/connexion.php');   // le code part après la réponse : une requête de plus, puis le journal
$nouveauJournal = substr($journalSite(), $avantJournal);
ok('des cookies en tableau : ignorés (la langue d\'Accept-Language, sans session), sans avertissement au journal du serveur',
    $enTableau[0] === 401 && $enTableau[1] === ['erreur' => tr_dans_langue('en', fn() => tr_t('connexion exigée')), 'connexion' => true]
    && $connexionTableau[0] === 200 && $codeTableau[0] === 200 && $consoleTableau[0] === 401
    && !preg_match('/Array to string|Warning|Deprecated|Notice/i', $nouveauJournal),
    json_encode([$enTableau, $connexionTableau[0], $codeTableau[0], $consoleTableau[0]], JSON_UNESCAPED_UNICODE) . ' ' . trim($nouveauJournal));
$memoireNl = fn() => tr_val_brut('SELECT COUNT(*) || \'/\' || COALESCE(MAX(maj), \'\') FROM ai_tro_memoire WHERE client_id = ?', [$idNl]);
$avantMem = $memoireNl();
$refusSupport = $post('/api/memoire.php', ['op' => 'ajouter', 'genre' => 'idee', 'titre' => 'Essai du support'], $cSupport);
ok('l\'accès support (client nl) : un POST refusé (403) en néerlandais, rien d\'écrit', $refusSupport[0] === 403 && $refusSupport[1] === ['erreur' => 'supporttoegang is alleen-lezen']
    && $memoireNl() === $avantMem, json_encode($refusSupport, JSON_UNESCAPED_UNICODE));
$budgetJan = fn() => tr_val_brut('SELECT COALESCE(MAX(val), \'\') || \'/\' || COALESCE(MAX(maj), \'\') FROM ai_tro_reglages WHERE client_id = ? AND cle = ?', [$idNl, 'budget.jour']);
$avantBudget = $budgetJan();
$mauvais = $post('/api/admin.php', ['op' => 'budget', 'pdg' => 'beaucoup'], $cJan);
ok('le back office de Jan (nl) : un montant illisible, 422 en néerlandais, rien d\'écrit', $mauvais[0] === 422 && $mauvais[1] === ['erreur' => 'pdg: een bedrag in euro']
    && $budgetJan() === $avantBudget, json_encode($mauvais, JSON_UNESCAPED_UNICODE));
$inconnue = $post('/api/admin.php', ['op' => 'danser'], $cJan);
ok('… une opération inconnue : 400 en néerlandais', $inconnue[0] === 400 && $inconnue[1] === ['erreur' => 'onbekende bewerking'], json_encode($inconnue, JSON_UNESCAPED_UNICODE));
$opConsole = $post('/api/console.php', ['op' => 'danser'], $cookie($cConsole, 'trooper_langue=pl'));
ok('… la console aussi, dans la langue de son écran (pl)', $opConsole[0] === 400 && $opConsole[1] === ['erreur' => 'nieznana operacja'], json_encode($opConsole, JSON_UNESCAPED_UNICODE));
// Task 5, tour 1 : les refus des modules (src/, InvalidArgumentException) que le back office rend en 422 tels quels
echo "Les refus des modules au back office (422) : dans la langue de la personne, le français par défaut\n";
$personnesNl = fn() => tr_val_brut('SELECT COUNT(*) || \'/\' || COALESCE(MAX(maj), \'\') FROM ai_tro_personnes WHERE client_id = ?', [$idNl]);
$echelleNl = fn() => tr_val_brut('SELECT COALESCE(MAX(val), \'\') || \'/\' || COALESCE(MAX(maj), \'\') FROM ai_tro_reglages WHERE client_id = ? AND cle = ?', [$idNl, 'humeurs.echelle']);
[$avantP, $avantE] = [$personnesNl(), $echelleNl()];
tr_q('UPDATE ai_tro_personnes SET langue = ? WHERE id = ? AND client_id = ?', ['pl', (int) $dirNl['id'], $idNl]);   // Jan lit en polonais
$telPl = $post('/api/admin.php', ['op' => 'personne', 'nom' => 'Ewa Nowak', 'telephone' => '470123456', 'profil' => 'franchise', 'actif' => 1], $cJan);
$telAttendu = $avecLangue('pl', fn() => tr_t(TR_TEL_SANS_INDICATIF));
ok('un numéro sans indicatif (acces.php) : 422 en polonais, celui de la console, rien d\'écrit', $telPl[0] === 422 && $telPl[1] === ['erreur' => $telAttendu]
    && $telAttendu !== TR_TEL_SANS_INDICATIF && $personnesNl() === $avantP, json_encode([$telPl, $telAttendu], JSON_UNESCAPED_UNICODE));
$poste1 = (string) array_key_first(TR_ROLES);
$echPl = $post('/api/admin.php', ['op' => 'echelle', 'poste' => $poste1, 'echelle' => [2 => ['de' => '90', 'a' => '80']]], $cJan);
$echAttendu = $avecLangue('pl', fn() => tr_t('H%d : « de » doit être plus petit que « à »', 2));
ok('… une échelle à l\'envers (jauges.php, avec sa valeur) : 422 en polonais, rien d\'écrit', $echPl[0] === 422 && $echPl[1] === ['erreur' => $echAttendu]
    && !str_contains($echAttendu, 'doit être') && str_starts_with($echAttendu, 'H2') && $echelleNl() === $avantE, json_encode([$echPl, $echAttendu], JSON_UNESCAPED_UNICODE));
$ctrlPl = $post('/api/admin.php', ['op' => 'controle', 'poste' => $poste1, 'question' => 'Essai ?', 'source' => 'social', 'chemin' => '/bilan?periode=semaine', 'champ' => 'n',
    'operateur' => '>=', 'valeur' => '1', 'si_oui_action' => 'pigeon'], $cJan);
$ctrlFr = 'si oui : rien, notification ou sms';
ok('… un contrôle dont l\'action est inconnue (controles_auto.php, « si oui » traduit aussi) : 422 en polonais', $ctrlPl[0] === 422
    && ($ctrlPl[1]['erreur'] ?? '') === $avecLangue('pl', fn() => tr_t('%s : rien, notification ou sms', tr_t('si oui'))) && ($ctrlPl[1]['erreur'] ?? '') !== $ctrlFr,
    json_encode($ctrlPl, JSON_UNESCAPED_UNICODE));
tr_q('UPDATE ai_tro_personnes SET langue = ? WHERE id = ? AND client_id = ?', ['', (int) $dirNl['id'], $idNl]);
$cDir1 = $cookie(tr_test_session(1, (int) tr_dirigeant()['id']), 'trooper_langue=pl');
$telFr = $post('/api/admin.php', ['op' => 'personne', 'nom' => 'Ewa Nowak', 'telephone' => '470123456', 'profil' => 'franchise', 'actif' => 1], $cDir1);
$echFr = $post('/api/admin.php', ['op' => 'echelle', 'poste' => $poste1, 'echelle' => [2 => ['de' => '90', 'a' => '80']]], $cDir1);
ok('… le dirigeant du client 1 (fr, sans langue ; le cookie pl ne compte pas) : le texte d\'avant, mot pour mot', $telFr[0] === 422
    && $telFr[1] === ['erreur' => "Ajoutez l'indicatif du pays, par exemple +48."] && $echFr[0] === 422 && $echFr[1] === ['erreur' => 'H2 : « de » doit être plus petit que « à »'],
    json_encode([$telFr, $echFr], JSON_UNESCAPED_UNICODE));
ok('… le montant en euros à la façon de la langue (tr_euros) : la virgule en fr, pl, nl ; le point en en', tr_euros(1234.5) === '1 234,50'
    && $avecLangue('pl', fn() => tr_euros(1234.5)) === '1 234,50' && $avecLangue('nl', fn() => tr_euros(1234.5)) === '1.234,50'
    && $avecLangue('en', fn() => tr_euros(1234.5)) === '1,234.50', json_encode([tr_euros(1234.5), $avecLangue('en', fn() => tr_euros(1234.5)), $avecLangue('nl', fn() => tr_euros(1234.5))]));

$boJan = $get('/api/admin.php', $cJan);
$j = $boJan[1];
// les fonctions que le client de Jan peut avoir (lot 4, Task 2 : sans ses connexions, celles qui en dépendent sont cachées)
$fonctionsNl = (function () use ($idNl): array { tr_client_fixer($idNl); $f = tr_fonctions(); tr_client_fixer(1); return $f; })();
$cles = fn($a) => is_array($a) ? array_keys($a) : null;
ok('le back office de Jan (nl) : 200, les mêmes clés partout (fréquences, contrôles, indicateurs, fiche, profils, fonctions)', $boJan[0] === 200
    && $cles($j['frequences'] ?? null) === array_keys(TR_RAPPORT_FREQUENCES)
    && $cles($j['ctrl'] ?? null) === ['sources', 'operateurs', 'actions', 'destinataires']
    && $cles($j['ctrl']['operateurs'] ?? null) === array_keys(TR_CTRL_OPERATEURS) && $cles($j['ctrl']['destinataires'] ?? null) === array_keys(TR_CTRL_DESTINATAIRES)
    && $cles($j['jauge_sources'] ?? null) === array_keys(TR_JAUGE_SOURCES) && $cles($j['jauge_agregats'] ?? null) === array_keys(TR_JAUGE_AGREGATS)
    && $cles($j['jauge_types'] ?? null) === array_keys(TR_JAUGE_TYPES) && $cles($j['jauge_ops'] ?? null) === array_map('strval', array_keys(TR_JAUGE_OPS))
    && $cles($j['fiche_champs'] ?? null) === array_keys(TR_FICHE_CHAMPS) && $cles($j['acces']['noms_profils'] ?? null) === array_keys(TR_PROFILS)
    && array_column($j['acces']['fonctions'] ?? [], 'id') === array_keys($fonctionsNl)
    && array_column($j['acces']['fonctions'] ?? [], 'outils') === array_column(array_values($fonctionsNl), 2), substr(json_encode($boJan, JSON_UNESCAPED_UNICODE), 0, 400));
ok('… et les libellés en néerlandais', ($j['frequences']['jour'] ?? '') === 'Elke dag' && ($j['moi']['profil_nom'] ?? '') === 'Directeur'
    && ($j['acces']['noms_profils']['franchise'] ?? '') === 'Franchisenemer' && ($j['acces']['fonctions_sans_connexion'][0]['libelle'] ?? '') === 'KPI\'s van de eigen winkels'
    && ($j['ctrl']['operateurs']['>='] ?? '') === 'minstens' && ($j['jauge_agregats']['somme'] ?? '') === 'de som van de winkels'
    && ($j['fiche_champs']['vision'] ?? '') === 'Visie: waar Bakkerij Nul naartoe wil' && ($j['jauge_ops']['+'] ?? '') === 'A + B',
    json_encode([$j['frequences'] ?? null, $j['moi'] ?? null, $j['ctrl']['operateurs'] ?? null, $j['fiche_champs']['vision'] ?? null], JSON_UNESCAPED_UNICODE));
$graphiquesNl = array_values(array_filter($j['acces']['fonctions'] ?? [], fn($f) => $f['id'] === 'graphiques'))[0] ?? [];
ok('… la description d\'une fonction aussi', ($graphiquesNl['description'] ?? '') === $avecLangue('nl', fn() => tr_t('Courbes, barres, camemberts dans la bulle'))
    && ($graphiquesNl['description'] ?? '') !== TR_FONCTIONS['graphiques'][1]);
$etatAnna = $get('/api/etat.php', $cookie(tr_test_session(1, $anna)));
ok('l\'état d\'Anna (pl) : son profil dit en polonais (profil_nom), le code du profil inchangé', ($etatAnna[1]['moi']['profil_nom'] ?? '') === 'Franczyzobiorca'
    && ($etatAnna[1]['moi']['profil'] ?? '') === 'franchise', json_encode($etatAnna[1]['moi'] ?? null, JSON_UNESCAPED_UNICODE));

ok('en français, les libellés traduits sont mot pour mot ceux du code : rien ne change pour un client fr', function_exists('tr_rapport_frequences_libelles')
    && $avecLangue('fr', fn() => [tr_rapport_frequences_libelles(), tr_ctrl_libelles(), tr_jauge_libelles(), tr_fiche_champs_ecran(), tr_profils_noms(), tr_fonctions_libelles()]) === [
        TR_RAPPORT_FREQUENCES,
        ['sources' => TR_CTRL_SOURCES, 'operateurs' => TR_CTRL_OPERATEURS, 'actions' => TR_CTRL_ACTIONS, 'destinataires' => TR_CTRL_DESTINATAIRES],
        ['sources' => TR_JAUGE_SOURCES, 'agregats' => TR_JAUGE_AGREGATS, 'types' => TR_JAUGE_TYPES, 'ops' => TR_JAUGE_OPS],
        tr_fiche_champs(), TR_PROFILS, array_map(fn($f) => [$f[0], $f[1]], TR_FONCTIONS)]);
ok('… et Troop lit toujours la fiche et les profils en français (tr_fiche_champs, TR_PROFILS), quelle que soit la langue', $avecLangue('pl', fn() => tr_fiche_champs()) === array_map('tr_nommer', TR_FICHE_CHAMPS));

ok('les refus du budget dans la langue de la personne', $avecLangue('pl', fn() => tr_budget_refus(['id' => $anna, 'profil' => 'franchise', 'actif' => 0])) === 'Twój dostęp do Troopa jest zawieszony.'
    && $avecLangue('en', fn() => tr_budget_refus(['id' => $piotr, 'profil' => 'franchise', 'actif' => 1, 'budget' => 0])) === 'Your Troop budget isn\'t open yet: ask head office.'
    && tr_budget_refus(['id' => $marek, 'profil' => 'franchise', 'actif' => 0]) === 'Ton accès à Troop est suspendu.');
tr_client_fixer($idNl);
tr_q('UPDATE ai_tro_clients SET budget_mois_eur = ? WHERE id = ?', ['illisible', $idNl]);
$refusMois = [tr_budget_client_refus(), $avecLangue('pl', fn() => tr_budget_client_refus())];
tr_q('UPDATE ai_tro_clients SET budget_mois_eur = ? WHERE id = ?', ['50', $idNl]);
tr_client_fixer(1);
ok('… le budget du mois du client atteint : dans la langue du client (nl), ou de la personne', $refusMois[0] === 'Het maandbudget van je Trooper-account is bereikt. Je contactpersoon bij Trooper kan het verhogen.'
    && str_starts_with($refusMois[1], 'Miesięczny budżet') && tr_budget_client_refus() === '', json_encode($refusMois, JSON_UNESCAPED_UNICODE));
ok('les erreurs d\'Anthropic dites à la personne, dans sa langue ; une autre passe telle quelle', $avecLangue('pl', fn() => tr_erreur_lisible('HTTP 529 overloaded_error')) === 'Anthropic jest przeciążony. Spróbuj ponownie za minutę.'
    && $avecLangue('en', fn() => tr_erreur_lisible('rate_limit_error')) === 'Too many requests at once at Anthropic. Try again in a minute.'
    && tr_erreur_lisible('overloaded') === 'Anthropic est saturé. Réessaie dans une minute.' && $avecLangue('nl', fn() => tr_erreur_lisible('poste inconnu')) === 'poste inconnu');
ok('une panne dite à la personne (tr_message_personne) : dans sa langue, jamais le détail', $avecLangue('nl', fn() => tr_message_personne(new PDOException('SQLSTATE[HY000] panne factice'), 'test langues')) === 'database niet beschikbaar'
    && $avecLangue('pl', fn() => tr_message_personne(new RuntimeException('/var/www chemin'), 'test langues')) === 'błąd serwera'
    && tr_message_personne(new RuntimeException('x'), 'test langues') === 'erreur du serveur');
$agent = (string) file_get_contents("$racine/src/agent.php");
ok('les arrêts sur plafond (src/agent.php) passent par tr_t, plus aucun en dur', !preg_match('/"\\\\n\[\[quota\]\] (Plafond|Le budget)/u', $agent)
    && str_contains($agent, "tr_t('Plafond du jour atteint : je m\\'arrête là jusqu\\'à minuit.')")
    && str_contains($agent, "tr_t('Plafond de l\\'analyse complète atteint : je m\\'arrête là, avec ce que j\\'ai.')")
    && !str_contains($agent, 'sprintf("Plafond du jour atteint'));
tr_test_arreter_serveurs();

echo "Le test des textes (bin/textes.php)\n";
// Une copie de ce que le script lit (src/, public/, lang/, tests/, bin/textes.php), abîmée exprès.
$copie = "$tmp/copie";
@mkdir($copie, 0770, true);
foreach (['src', 'public', 'lang', 'tests', 'bin'] as $d) exec('cp -R ' . escapeshellarg("$racine/$d") . ' ' . escapeshellarg("$copie/$d"));
$textes = function (string ...$args) use ($copie): array {
    exec(PHP_BINARY . ' ' . escapeshellarg("$copie/bin/textes.php") . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1', $o, $c);
    return [$c, implode("\n", $o)];
};
ok('la copie est juste : --verifier passe', $textes('--verifier')[0] === 0, $textes('--verifier')[1]);
$pl = (string) file_get_contents("$copie/lang/pl.php");
file_put_contents("$copie/lang/pl.php", str_replace("    'Valider' => 'Zatwierdź',\n", '', $pl));
[$c, $o] = $textes('--verifier');
ok('une traduction qui manque : code 1, le texte nommé sous sa langue, avec sa place', $c === 1 && preg_match("/^pl : 1 texte\\(s\\) sans traduction\n  - Valider   \\(public\\/(?:admin\\/admin|app)\\.js:\\d+\\)/m", $o) === 1
    && !str_contains($o, 'en : '), $o);
[$c2, $o2] = $textes();
ok('… sans --verifier : il écrit les .json quand même, et dit encore ce qui manque', $c2 === 1 && str_contains($o2, 'pl : 1 texte(s) sans traduction')
    && !str_contains((string) file_get_contents("$copie/public/lang/pl.json"), '"Valider"') && str_contains((string) file_get_contents("$copie/public/lang/en.json"), '"Valider": "Confirm"'), $o2);
file_put_contents("$copie/lang/pl.php", $pl);
ok('… la traduction remise : il manque seulement le .json à refaire', ($r = $textes('--verifier'))[0] === 1 && str_contains($r[1], "public/lang/pl.json n'est pas à jour")
    && !str_contains($r[1], 'sans traduction'), $r[1]);
ok('… refait : tout passe', $textes()[0] === 0 && $textes('--verifier')[0] === 0);
$abimer = function (string $fichier, string $avant, string $apres) use ($copie, $textes): array {
    $f = "$copie/$fichier"; $orig = (string) file_get_contents($f);
    file_put_contents($f, str_replace($avant, $apres, $orig));
    $r = $textes('--verifier');
    file_put_contents($f, $orig);
    return $r;
};
[$c, $o] = $abimer('public/lang/nl.json', '"Inloggen"', '"Aanmelden"');
ok('un .json retouché à la main : pas à jour', $c === 1 && str_contains($o, "public/lang/nl.json n'est pas à jour"), $o);
[$c, $o] = $abimer('lang/en.php', "'Step %d of %d'", "'Step %d'");
ok('une traduction qui perd une valeur (%d) : signalée', $c === 1 && str_contains($o, 'en : les valeurs (%s, %d) de la traduction de « Étape %d sur %d »'), $o);
[$c, $o] = $abimer('lang/nl.php', "'Uitloggen'", "'Uitloggen \u{2014} nu'");
ok('un tiret cadratin dans une traduction : signalé', $c === 1 && str_contains($o, 'nl : tiret cadratin'), $o);
[$c, $o] = $abimer('lang/en.php', "return [\n", "return [\n    'Un texte disparu du code' => 'A text gone from the code',\n");
ok('une traduction d\'un texte qui n\'est plus dans le code : signalée', $c === 1 && str_contains($o, "en : 1 traduction(s) d'un texte qui n'est plus dans le code\n  - Un texte disparu du code"), $o);
[$c, $o] = $abimer('public/console/console.js', "t('Annuler')", "t(etiquette)");
ok('un t( sans texte en toutes lettres (une variable) : signalé, avec sa place', $c === 1 && preg_match('/t\( sans texte en toutes lettres : public\/console\/console\.js:\d+/', $o) === 1, $o);
[$c, $o] = $abimer('src/langues.php', "tr_t('Langue : Français", "tr_t('Langue ' . 'x' . ' : Français");
ok('un tr_t qui colle des morceaux : signalé', $c === 1 && str_contains($o, 'tr_t sans texte en toutes lettres : src/langues.php'), $o);
[$c, $o] = $abimer('public/app.js', "t('Se connecter')", "t('Se connecter \u{2014} vite')");
ok('un tiret cadratin dans un texte de l\'écran : signalé', $c === 1 && str_contains($o, 'tiret cadratin dans le texte « Se connecter'), $o);
[$c, $o] = $abimer('public/app.js', "t('Se connecter')", "t('Se connecter maintenant')");
ok('un texte nouveau à l\'écran : sans traduction dans les trois langues', $c === 1 && substr_count($o, "  - Se connecter maintenant   (public/app.js:") === 3, $o);
[$c, $o] = $abimer('src/connexion_sms.php', "const TR_SMS_MESSAGE = 'Si ce numéro", "const TR_SMS_MESSAGE = 'Peut-être : si ce numéro");
ok('un texte passé par une constante (tr_t(TR_SMS_MESSAGE)) est relevé aussi', $c === 1 && str_contains($o, '  - Peut-être : si ce numéro a accès'), $o);
exec('rm -r ' . escapeshellarg($copie));

echo "L'écran : i18n.js (t(), la langue chargée avant le premier rendu)\n";
$node = trim((string) shell_exec('command -v node 2>/dev/null')) ?: (is_executable('/opt/node22/bin/node') ? '/opt/node22/bin/node' : '');
if ($node === '') { ok('node est là pour essayer i18n.js', false, 'ni node dans le PATH, ni /opt/node22/bin/node'); }
else {
    $js = <<<'JS'
const vm = require('vm'), fs = require('fs');
const [racine] = process.argv.slice(2);
const docs = { cookie: '' }, html = { lang: 'fr' };
let manque = false;
const ctx = { console, URL, Promise, JSON, Object, String, Number, Math, isNaN,
  location: { href: 'https://troop.example/', protocol: 'https:' },
  document: { currentScript: { src: 'https://troop.example/i18n.js' }, documentElement: html, set cookie(v) { docs.cookie = v; }, get cookie() { return docs.cookie; } },
  fetch: async (u) => { const f = racine + '/public/lang/' + String(u).split('/lang/')[1];
    if (manque || !fs.existsSync(f)) return { ok: false, json: async () => ({}) };
    return { ok: true, json: async () => JSON.parse(fs.readFileSync(f, 'utf8')) }; } };
ctx.window = ctx;
vm.createContext(ctx);
vm.runInContext(fs.readFileSync(racine + '/public/i18n.js', 'utf8'), ctx);
(async () => {
  const t = ctx.t, I = ctx.I18n, r = {};
  r.frAvant = t('Se connecter') + '|' + I.langue() + '|' + I.locale();
  r.direFr = [I.dire('Plafond du jour atteint.', true), I.dire('Bonjour.', false)];
  const formes = () => [0, 1, 2, 5].map(n => I.pluriel(n, 'un', 'plus')).join(',');
  r.plurielFr = formes();
  r.charge = await I.charger('pl');
  r.pl = [t('Se connecter'), t('Code reçu au %s', '+48 600 000 101'), t('Texte jamais traduit'), t('Étape %d sur %d', 2, 5), t('sur %s, %d %%', '300 €', '50.7'),
          t('personne\u0004Nom'), t('Nom'), t('Étape %d sur %d', 2), html.lang, I.locale()];
  r.plurielPl = formes();
  r.direPl = [I.dire('Limit dzienny osiągnięty.', true), I.dire('Bonjour.', false), I.dire(null, false)];
  await I.charger('en'); r.plurielEn = formes();
  await I.charger('nl'); r.plurielNl = formes();
  r.inconnue = await I.charger('de');
  r.frApres = t('Se connecter') + '|' + t('personne\u0004Nom') + '|' + html.lang;
  manque = true;
  r.panne = await I.charger('nl') + '|' + t('Se connecter');
  manque = false;
  r.choisie = await I.choisir('nl') + '|' + docs.cookie + '|' + t('Se connecter');
  r.refus = await I.choisir('xx') + '|' + docs.cookie;
  r.liens = I.liens('Taal');
  console.log(JSON.stringify(r));
})();
JS;
    file_put_contents("$tmp/i18n_essai.js", $js);
    $r = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg("$tmp/i18n_essai.js") . ' ' . escapeshellarg($racine) . ' 2>&1'), true) ?? [];
    ok('avant tout chargement : le français, sans rien demander', ($r['frAvant'] ?? '') === 'Se connecter|fr|fr-BE', json_encode($r, JSON_UNESCAPED_UNICODE));
    ok('pl chargé : traduit, valeurs (%s, %d, %%), le français pour un texte inconnu, le contexte, la langue de la page',
        ($r['charge'] ?? '') === 'pl' && ($r['pl'] ?? []) === ['Zaloguj się', 'Kod wysłany na numer +48 600 000 101', 'Texte jamais traduit', 'Krok 2 z 5', 'z 300 €, 50%',
        'Imię i nazwisko', 'Nazwa', 'Étape %d sur %d', 'pl', 'pl-PL'], json_encode($r['pl'] ?? null, JSON_UNESCAPED_UNICODE));
    ok('un ou plusieurs, selon la langue (Intl.PluralRules) : fr « 0 client », en et nl « 0 clients », pl une forme',
        ($r['plurielFr'] ?? '') === 'un,un,plus,plus' && ($r['plurielEn'] ?? '') === 'plus,un,plus,plus' && ($r['plurielNl'] ?? '') === 'plus,un,plus,plus'
        && ($r['plurielPl'] ?? '') === 'plus,un,plus,plus', json_encode($r));
    ok('la voix de Troop est française : un texte du système se dit en fr, hors fr il s\'affiche sans se dire ; ce que Troop dit lui-même se dit toujours',
        ($r['direFr'] ?? null) === ['Plafond du jour atteint.', 'Bonjour.'] && ($r['direPl'] ?? null) === ['', 'Bonjour.', ''], json_encode([$r['direFr'] ?? null, $r['direPl'] ?? null]));
    ok('une langue inconnue : fr (et le contexte retiré du français)', ($r['inconnue'] ?? '') === 'fr' && ($r['frApres'] ?? '') === 'Se connecter|Nom|fr');
    ok('le dictionnaire introuvable : fr, la page reste lisible', ($r['panne'] ?? '') === 'fr|Se connecter');
    ok('un lien choisi : le cookie trooper_langue (un an, tout le site, https), puis la langue', ($r['choisie'] ?? '') === 'nl|trooper_langue=nl; path=/; max-age=31536000; samesite=lax; secure|Inloggen');
    ok('… une langue inconnue n\'y touche pas', ($r['refus'] ?? '') === 'nl|trooper_langue=nl; path=/; max-age=31536000; samesite=lax; secure');
    ok('les liens FR PL EN NL : la langue en cours marquée (aria-current), chacun dans sa langue', str_contains($r['liens'] ?? '', '<nav class="langues" aria-label="Taal">')
        && substr_count($r['liens'] ?? '', 'data-langue-lien=') === 4 && str_contains($r['liens'] ?? '', 'lang="nl" hreflang="nl" title="Nederlands" aria-current="true">NL</a>')
        && substr_count($r['liens'] ?? '', 'aria-current') === 1, $r['liens'] ?? '');
}

echo "Les pages\n";
$app = (string) file_get_contents("$racine/public/app.js");
$index = (string) file_get_contents("$racine/public/index.html");
$console = (string) file_get_contents("$racine/public/console/console.js");
$consoleHtml = (string) file_get_contents("$racine/public/console/index.html");
ok('i18n.js avant app.js et avant console.js ; dans la coquille de la PWA (cache neuf)', strpos($index, 'src="i18n.js"') < strpos($index, 'src="app.js"') && str_contains($index, 'src="i18n.js"')
    && str_contains($consoleHtml, 'src="../i18n.js"') && strpos($consoleHtml, 'src="../i18n.js"') < strpos($consoleHtml, 'src="console.js"')
    && preg_match("/COQUILLE = \\[[^\\]]*'i18n\\.js'/s", (string) file_get_contents("$racine/public/sw.js")) === 1 && str_contains((string) file_get_contents("$racine/public/sw.js"), "'troop-v4'"));
ok('chaque écran de connexion (appli, console) a son titre traduit et les liens des langues sous la carte',
    preg_match_all('/cxEcran\(t\(/', $app) === 3 && !preg_match("/cxEcran\\('/", $app) && preg_match_all('/cxEcran\(t\(/', $console) === 2
    && str_contains($app, "I18n.liens(t('Langue'))") && str_contains($console, "I18n.liens(t('Langue'))"));
ok('la langue chargée avant le premier écran : connexion (appli), l\'état (appli), le départ (console)',
    str_contains($app, "await I18n.charger((await r.json()).langue)") && str_contains($app, 'await I18n.charger(lu.langue)') && str_contains($console, 'await I18n.charger(r.j.langue)'));
ok('le bouton au nom de la personne, en haut, ouvre les réglages (un bouton, plus une pastille)', str_contains($index, '<button class="etat" id="etat" type="button"')
    && preg_match('/<button class="etat" id="etat"[^>]*><span>…<\/span><\/button>/u', $index) === 1 && str_contains($app, "\$('#etat').onclick"));
ok('la section Langue : quatre cases (radio), « Troop parle toujours français. », juste sous la personne', str_contains($app, 'role="radiogroup"') && str_contains($app, 'role="radio"')
    && str_contains($app, "t('Troop parle toujours français.')") && str_contains($app, 'lignePersonne(e)}${sectionLangue(e)}')
    && str_contains($app, 'lignePersonne(e) + sectionLangue(e)') && str_contains($app, "op: 'langue'"));
ok('la console : un ou plusieurs par la règle de la langue (I18n.pluriel), plus « n > 1 »', str_contains($console, 'I18n.pluriel(') && !str_contains($console, 'n > 1 ? plus : un'));
ok('… et son pourcentage se traduit (« 42 % », « 42% ») : plus de « %) » écrit en dur', !preg_match('/\} %\)/', $console) && str_contains($console, "t('%d %%'")
    && tr_t('%d %%', 42) === '42 %' && $avecLangue('en', fn() => tr_t('%d %%', 42)) === '42%' && $avecLangue('pl', fn() => tr_t('%d %%', 42)) === '42%'
    && $avecLangue('nl', fn() => tr_t('%d %%', 42)) === '42%');
$graphique = (string) file_get_contents("$racine/public/graphique.js");
ok('un refus du système (humeur quota sans un mot du modèle), la phrase de secours d\'une mission, « Réécouter » un refus : par I18n.dire, hors fr affichés sans être dits',
    str_contains($app, "const refus = !brut.trim() && fin.humeur === 'quota';") && str_contains($app, 'if (I18n.dire(brut, refus)) direLaSuite(true);')
    && str_contains($app, "t('Mission accomplie : %s.', m.titre)") && str_contains($app, "t('La mission %s a échoué.', m.titre)") && !str_contains($app, '`Mission accomplie : ${')
    && str_contains($app, "const dite = I18n.dire(phrase, !(q && q.parole) || q.humeur === 'quota');")
    && str_contains($app, "I18n.dire(q.parole || '', q.humeur === 'quota')") && substr_count($app, 'Voix.dire(') === 5);
ok('plus d\'identifiant brut à l\'écran : le statut d\'une action, la source et le genre d\'un souvenir, le statut de la dernière analyse',
    !str_contains($app, 'esc(a.resultat || a.statut)') && !str_contains($app, '· ${esc(x.source)}') && !str_contains($app, '<small>${esc(x.genre)} ·')
    && !preg_match("/m\\.statut === 'en_cours' \\? t\\('en cours \\(%d %%\\)', m\\.progression\\) : m\\.statut,/", $app)
    && str_contains($app, 'STATUTS_ACTION') && str_contains($app, 'STATUTS_ANALYSE') && substr_count($app, 'origineSouvenir(x)') === 2);
ok('les pourcentages par t(\'%d %%\') / t(\'%s %%\') : ni « }% » dans la vignette, ni « \' %\' » dans les graphiques', !str_contains($app, '${Math.round(+a.score)}%')
    && str_contains($app, "t('%d %%', Math.round(+a.score))") && !str_contains($graphique, "' %'") && str_contains($graphique, "t('%s %%'"));
$css = (string) file_get_contents("$racine/public/app.css") . (string) file_get_contents("$racine/public/console/console.css");
ok('ni pilule ni disque pour les langues : coins de 6 à 8 px, case carrée', preg_match('/\.langue \.coche \{[^}]*border-radius: 6px/', $css) === 1
    && preg_match('/\.etat \{[^}]*border-radius: var\(--radius-md\)/', $css) === 1 && !preg_match('/\.langues?[^{]*\{[^}]*(999px|50%|radius-pill)/', $css));
ok('les Réglages comme la maquette roue-langue : « Se déconnecter » et ✕ à coins de 8 px, ni pilule ni disque',
    // depuis la Task 6 (le thème du client), la règle vaut pour tout l'écran : chaque .ferme et chaque .btn à 8 px
    preg_match('/\n\.ferme \{[^}]*border-radius: var\(--radius-md\)/', $css) === 1 && preg_match('/\n\.btn \{[^}]*border-radius: var\(--radius-md\)/', $css) === 1
    && str_contains($css, '--radius-md: 8px') && str_contains($app, 'id="r-sortir"'));
ok('rien dans le thème commun (generique/trooper/trooper.css)', !str_contains((string) @file_get_contents(dirname($racine) . '/generique/trooper/trooper.css'), 'langues-choix'));

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
