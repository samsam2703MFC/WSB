<?php
// ============================================================================
//  Trooper — la consommation par client et le budget du mois (lot 3 du socle, Task 3, 04/12/2026). Chaque appel à
//  Claude, chaque voix, chaque écoute et chaque SMS de connexion font une ligne de ai_tro_conso au nom de son client
//  (src/conso.php) ; le budget du mois d'un client (ai_tro_clients.budget_mois_eur ; 0 : sans plafond) arrête Claude
//  (sous-agents compris), la voix, l'écoute et les SMS métier ; le SMS de connexion part toujours et se compte, hors du
//  plafond (revue finale du lot 3, A2). Sans réseau : SQLite, faux Claude (18973), faux ElevenLabs (18974), faux
//  SMSAPI (18975), le site (18976 : le SMS de connexion part de la vraie page, avant qu'un client soit fixé). Cinq
//  clients : 1 (budget 1 €), 2 (sans budget), 3 (une mission arrêtée au milieu), 4 (la borne, le fuseau), 5 (des SMS
//  de connexion au-delà de son budget).
//      php tests/budget.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

$tmp = tr_test_config('budget');   // le client 1, créé et fixé
putenv('TROOPER_ANTHROPIC_URL=http://127.0.0.1:18973');
putenv('TROOPER_ELEVENLABS_URL=http://127.0.0.1:18974');
putenv('TROOPER_SMSAPI_URL=http://127.0.0.1:18975');
putenv("FAUX_JOURNAL=$tmp/claude.jsonl");
putenv("FAUX_EL_JOURNAL=$tmp/el.jsonl");
putenv("FAUX_SMS_JOURNAL=$tmp/sms.jsonl");
tr_test_serveur(__DIR__ . '/faux_claude.php', 18973, $tmp);
tr_test_serveur(__DIR__ . '/faux_elevenlabs.php', 18974, $tmp);
tr_test_serveur(__DIR__ . '/faux_smsapi.php', 18975, $tmp);
tr_test_serveur(dirname(__DIR__) . '/public', 18976, $tmp);
tr_plateforme_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);
tr_plateforme_reglage_ecrire('voix.elevenlabs_cle', 'el-test-cle-factice-123456', true);
tr_plateforme_reglage_ecrire('sms.plateforme_cle', 'sms-test-jeton-factice-1234567890', true);

$compter = fn(string $f): int => is_file($f) ? count(file($f, FILE_IGNORE_NEW_LINES)) : 0;
$appelsClaude = fn(): int => $compter("$tmp/claude.jsonl");
$appelsVoix = fn(): int => $compter("$tmp/el.jsonl") + $compter("$tmp/el.jsonl.stt");
$sms = fn(): array => is_file("$tmp/sms.jsonl") ? array_map(fn($l) => json_decode($l, true), file("$tmp/sms.jsonl", FILE_IGNORE_NEW_LINES)) : [];
/** Les lignes de consommation d'un client (une lecture du test : le code, lui, ne la lit que par src/conso.php). */
$lignes = fn(int $c, string $genre): array => tr_tous_brut('SELECT modele, unites, cout_eur, quand FROM ai_tro_conso WHERE client_id = ? AND genre = ? ORDER BY id', [$c, $genre]);
/** $f chez le client $c, son dirigeant qui parle ; puis le client et la personne d'avant. */
$chez = function (int $c, callable $f) {
    $avant = tr_client(); $moi = $GLOBALS['TR_MOI'] ?? null;
    tr_client_fixer($c); tr_moi_poser(null);
    try { return $f(); } finally { tr_client_fixer($avant); tr_moi_poser($moi); }
};
$refus = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return get_class($e) . ' : ' . $e->getMessage(); } };

echo "Les prix de la plateforme\n";
ok('trois réglages de la plateforme (pas des secrets), 0 tant qu\'ils ne sont pas posés',
    !array_diff(['prix.voix_car', 'prix.ecoute_sec', 'prix.sms'], TR_REGLAGES_PLATEFORME) && !array_intersect(['prix.voix_car', 'prix.ecoute_sec', 'prix.sms'], TR_REGLAGES_PLATEFORME_SECRETS)
    && tr_prix_unites(TR_PRIX_SMS) === 0);
tr_plateforme_cle_saisir('prix.voix_car', '0,00003');   // comme bin/plateforme.php ecrire (la virgule admise)
tr_plateforme_cle_saisir('prix.ecoute_sec', '0.0001');
tr_plateforme_cle_saisir('prix.sms', '0.07');
ok('posés sur le serveur, la virgule lue comme un point', tr_plateforme_reglage('prix.voix_car') === '0.00003' && tr_prix_unites(TR_PRIX_VOIX_CAR) === 3000
    && tr_prix_unites(TR_PRIX_ECOUTE_SEC) === 10000 && tr_prix_unites(TR_PRIX_SMS) === 7000000);
ok('un prix illisible ou négatif est refusé, rien ne change', str_contains($refus(fn() => tr_plateforme_cle_saisir('prix.sms', 'deux euros')), 'InvalidArgumentException')
    && str_contains($refus(fn() => tr_plateforme_cle_saisir('prix.sms', '-1')), 'InvalidArgumentException') && tr_plateforme_reglage('prix.sms') === '0.07');
ok('la roue d\'un client ne les écrit pas', str_contains($refus(fn() => tr_reglage_ecrire('prix.sms', '0')), 'clé de la plateforme'));

define('C2', tr_client_creer('Client 2', 'client-2', '+32470009920'));
define('C3', tr_client_creer('Client 3', 'client-3', '+32470009930'));
define('C4', tr_client_creer('Client 4', 'client-4', '+32470009940'));

// --------------------------------------------------------------------------------------------- le test du brief
echo "Le budget du mois (le test du brief)\n";
/** Une question du dirigeant du client courant ; 'erreur' : le refus dit à la place d'une réponse (le budget), sinon ''. */
$question = function (string $texte): array {
    $r = tr_parler($texte);
    return ['erreur' => ($r['humeur'] ?? '') === 'quota' ? (string) $r['parole'] : ''] + $r;
};
$questionClient2 = fn(string $texte): array => $chez(C2, fn() => $question($texte));
/** Une mission de deux sous-agents chez le client courant, leurs processus dans celui-ci (TROOPER_WORKER_SYNC) : la
 *  ligne de la mission parente, une fois l'ordonnanceur passé. */
$mission = function (array $sousTaches): array {
    putenv('TROOPER_WORKER_SYNC=1');
    try { $id = tr_mission_creer('Mission de test', 'Tout vérifier', $sousTaches); }
    finally { putenv('TROOPER_WORKER_SYNC'); }
    return tr_un('SELECT * FROM ai_tro_missions WHERE id = ? AND client_id = ?', [$id, tr_client()]);
};
$missionApresBudget = fn(): array => $mission([['titre' => 'A', 'consigne' => 'regarde A'], ['titre' => 'B', 'consigne' => 'regarde B']]);
/** Le SMS de connexion demandé par la vraie page (sans client fixé, sans session), pour $tel : true s'il est parti vers
 *  ce numéro. Il part après la réponse (tr_json_puis) : on attend sa ligne au journal du faux SMSAPI, puis sa conso. */
$smsConnexion = function (string $tel = TR_TEST_TEL_CLIENT_1) use ($sms): bool {
    $avant = count($sms());
    $consoAvant = (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_conso WHERE genre = 'sms'");
    $ch = curl_init('http://127.0.0.1:18976/api/connexion.php');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['op' => 'code', 'telephone' => $tel]), CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1']]);
    curl_exec($ch); curl_close($ch);
    for ($i = 0; $i < 50 && (count($sms()) === $avant || (int) tr_val_brut("SELECT COUNT(*) FROM ai_tro_conso WHERE genre = 'sms'") === $consoAvant); $i++) usleep(100000);
    usleep(200000);   // un client de plus peut encore s'écrire (T3-2)
    $l = $sms();
    return count($l) > $avant && ('+' . (string) (end($l)['to'] ?? '')) === $tel;
};
/** Une phrase dite par la voix ElevenLabs au client 1 ; son refus (le budget) rendu, pas levé. */
$direAuClient1 = fn(string $texte): array => $chez(1, function () use ($texte): array {
    try { return tr_el_dire($texte); } catch (TrRefusApi $e) { return ['refus' => $e->getMessage(), 'http' => $e->http]; }
});
$consoGenre = fn(int $c, string $genre): float => tr_conso_genres($c)[$genre];

$avantClaude = $appelsClaude();
tr_q_brut('UPDATE ai_tro_clients SET budget_mois_eur = ? WHERE id = 1', ['1']);
tr_conso_noter('claude', 'claude-fable-5-2', 1000, 0.99);
ok('sous le budget : réponse', ($question('bonjour')['erreur'] ?? '') === '');
ok('… Claude a été appelé, et l\'appel se compte (une ligne de plus)', $appelsClaude() === $avantClaude + 1 && count($lignes(1, 'claude')) === 2, json_encode($lignes(1, 'claude')));
tr_conso_noter('voix', 'eleven_flash_v2_5', 500, 0.02);
$avantClaude = $appelsClaude();
$rAtteint = $question('bonjour');
ok('budget atteint : plus de réponse', str_contains($rAtteint['erreur'], 'budget du mois'));
ok('… le message exact, et rien n\'est parti chez Claude', $rAtteint['erreur'] === 'Le budget du mois de votre compte Trooper est atteint. Votre contact Trooper peut le relever.'
    && $appelsClaude() === $avantClaude && ($rAtteint['question']['statut'] ?? '') === 'repondu', json_encode($rAtteint, JSON_UNESCAPED_UNICODE));
ok('le client 2 répond toujours', ($questionClient2('bonjour')['erreur'] ?? '') === '');
$avantClaude = $appelsClaude();
$m1 = $missionApresBudget();
ok('une mission s\'arrête avant l\'appel suivant', $m1['statut'] === 'arrete');
$enfants1 = tr_tous('SELECT statut FROM ai_tro_missions WHERE client_id = ? AND parent_id = ?', [tr_client(), (int) $m1['id']]);
ok('… aucun sous-agent n\'a appelé Claude ; ses enfants arrêtés ; la mission dit pourquoi', $appelsClaude() === $avantClaude
    && array_column($enfants1, 'statut') === ['arrete', 'arrete'] && str_contains((string) $m1['erreur'], 'budget du mois'), json_encode([$m1['erreur'], $enfants1]));
$conso1 = tr_conso_mois(1);
ok('le SMS de connexion part et se compte', $smsConnexion() && tr_conso_mois(1) > 1.01);
ok('… budget atteint ou non, au prix d\'un SMS (0,07 €), une unité', abs(tr_conso_mois(1) - $conso1 - 0.07) < 1e-9
    && array_column($lignes(1, 'sms'), 'cout_eur') === ['0.07000000'] && array_column($lignes(1, 'sms'), 'unites') == [1], json_encode($lignes(1, 'sms')));
$avantVoix = $appelsVoix();
$dit = $direAuClient1('bonjour');
ok('la voix se compte au client qui parle', $consoGenre(1, 'voix') > 0 && $consoGenre(2, 'voix') === 0.0);
ok('… mais le client 1 a passé son budget : sa voix est refusée avant ElevenLabs (402), rien de plus ne se compte',
    str_contains($dit['refus'] ?? '', 'budget du mois') && ($dit['http'] ?? 0) === 402 && $appelsVoix() === $avantVoix && abs($consoGenre(1, 'voix') - 0.02) < 1e-9, json_encode($dit));
// « console : un client sans budget vient en tête, « aucun » » : la console est de la Task 2 (son test).

// ------------------------------------------------------------------------------------------- ce qui se compte
echo "Ce qui se compte, au client qui le fait\n";
$l2 = $lignes(C2, 'claude');
$u = ['input_tokens' => 1200, 'output_tokens' => 42, 'cache_read_input_tokens' => 800];   // l'usage du faux Claude
ok('Claude : une ligne par appel, ses jetons, au prix public du modèle (1 € = 1 $)', count($l2) === 1 && $l2[0]['modele'] === 'claude-fable-5-2'
    && (int) $l2[0]['unites'] === 2042 && $l2[0]['cout_eur'] === tr_unites_eur((int) round(tr_cout_conso('claude-fable-5-2', $u) * 100000000)) && $l2[0]['cout_eur'] === '0.01144000', json_encode($l2));
ok('… quand est en UTC', abs(strtotime($l2[0]['quand'] . ' UTC') - time()) < 120, $l2[0]['quand'] . ' / ' . gmdate('Y-m-d H:i:s'));
$avantVoix = $appelsVoix();
$dit2 = $chez(C2, fn() => tr_el_dire('bonjour'));
$lv = $lignes(C2, 'voix');
ok('la voix du client 2 : ses 7 caractères × le prix de la plateforme, à lui seul', $appelsVoix() === $avantVoix + 1 && !empty($dit2['audio'])
    && count($lv) === 1 && (int) $lv[0]['unites'] === 7 && $lv[0]['cout_eur'] === '0.00021000' && $lv[0]['modele'] === 'eleven_flash_v2_5' && abs($consoGenre(1, 'voix') - 0.02) < 1e-9, json_encode($lv));
$audio = str_repeat("\x1aE\xdf\xa3", 5000);   // 20 000 octets
$ecrit = $chez(C2, fn() => tr_el_transcrire($audio, 'audio/webm;codecs=opus'));
$le = $lignes(C2, 'ecoute');
ok('l\'écoute du client 2 : ses secondes (la fin du dernier mot, 2,4 s → 3) × le prix', ($ecrit['texte'] ?? '') === 'Donne-moi les chiffres de Halle.'
    && count($le) === 1 && (int) $le[0]['unites'] === 3 && $le[0]['cout_eur'] === '0.00030000' && $le[0]['modele'] === 'scribe_v2', json_encode($le));
$avantVoix = $appelsVoix();
$e1 = $chez(1, fn() => $refus(fn() => tr_el_transcrire($audio, 'audio/webm')));
ok('l\'écoute du client 1 (budget atteint) : refusée avant ElevenLabs, rien ne se compte', str_contains($e1, 'budget du mois') && $appelsVoix() === $avantVoix && $lignes(1, 'ecoute') === [], $e1);
$s1 = $chez(1, fn() => $refus(fn() => tr_sms_envoyer('+32470000001', 'Un SMS métier')));
ok('un SMS métier du client 1 (budget atteint) : refusé avant SMSAPI', str_contains($s1, 'budget du mois') && ('+' . (string) (array_slice($sms(), -1)[0]['to'] ?? '')) === TR_TEST_TEL_CLIENT_1, $s1);
$chez(C2, fn() => tr_reglage_ecrire('sms.smsapi_cle', 'sms-test-jeton-factice-1234567890', true));
$s2 = $chez(C2, fn() => tr_sms_envoyer('+32470000001', 'Un SMS métier'));
ok('un SMS métier du client 2 part avec SON jeton SMSAPI : pas sur la facture de la plateforme, il ne se compte pas',
    ($s2['a'] ?? '') === '+32470000001' && $lignes(C2, 'sms') === [], json_encode([$s2, $lignes(C2, 'sms')]));
$fr1 = tr_personne_ecrire(['nom' => 'Franchisé du 1', 'telephone' => '+32470009911', 'profil' => 'franchise', 'actif' => 1, 'budget' => 5]);
tr_reglage_ecrire('budget.reseau', '10');
ok('tr_budget_refus : le budget du mois d\'abord, pour un franchisé comme pour le dirigeant', tr_budget_refus(tr_personne($fr1)) === TR_BUDGET_MOIS_ATTEINT
    && tr_budget_refus(tr_dirigeant()) === TR_BUDGET_MOIS_ATTEINT && $chez(C2, fn() => tr_budget_refus(tr_dirigeant())) === '');
$avantClaude = $appelsClaude();
$f1 = $refus(fn() => tr_poste_reviser('recruteur'));
ok('tout autre appel à Claude (la formation d\'un poste) : refusé avant de partir (tr_claude_flux)', str_contains($f1, 'TrRefusApi') && str_contains($f1, 'budget du mois') && $appelsClaude() === $avantClaude, $f1);
$missions = (int) tr_val('SELECT COUNT(*) FROM ai_tro_missions WHERE client_id = ?', [tr_client()]);
$r1 = $refus(fn() => tr_rapport_lancer('recruteur', 'creneau', true));
ok('le rapport d\'un poste (l\'horloge) attend, comme au plafond du jour : aucune mission créée pour rien', str_contains($r1, 'InvalidArgumentException') && str_contains($r1, 'budget du mois')
    && (int) tr_val('SELECT COUNT(*) FROM ai_tro_missions WHERE client_id = ?', [tr_client()]) === $missions, $r1);
$conv = tr_conversation_courante();
tr_message_ajouter((int) $conv['id'], 'user', [['type' => 'text', 'text' => 'encore une question']]);
$rb = tr_boucle(tr_conversation_courante(), ['role' => 'troop']);
ok('tr_boucle vérifie avant chaque appel : arrêt « budget », le message du mois', $rb['stop'] === 'budget' && str_contains($rb['texte'], 'budget du mois')
    && ($rb['budget_mois'] ?? '') === TR_BUDGET_MOIS_ATTEINT && $appelsClaude() === $avantClaude, json_encode($rb, JSON_UNESCAPED_UNICODE));
$chez(C2, fn() => tr_conso_noter('claude', 'claude-fable-5-2', 1, 50.0));
ok('un client sans budget (0) n\'a pas de plafond : 50 € de plus, il répond toujours', tr_conso_mois(C2) > 50 && ($questionClient2('bonjour')['erreur'] ?? '') === '');

// -------------------------------------------------------------------------------------- le SMS de connexion (T3-2)
echo "Le SMS de connexion : à chaque client actif de ce numéro, sa part\n";
tr_personne_ecrire(['nom' => 'Le même, chez le 1', 'telephone' => '+32470009950', 'profil' => 'franchise', 'actif' => 1]);
$chez(C2, fn() => tr_personne_ecrire(['nom' => 'Le même, chez le 2', 'telephone' => '+32470009950', 'profil' => 'franchise', 'actif' => 1]));
$sms1 = count($lignes(1, 'sms')); $sms2 = count($lignes(C2, 'sms'));
ok('un numéro chez deux clients : le SMS part une fois', $smsConnexion('+32470009950') && count(array_filter($sms(), fn($l) => ($l['to'] ?? '') === '32470009950')) === 1);
$p1 = array_slice($lignes(1, 'sms'), $sms1); $p2 = array_slice($lignes(C2, 'sms'), $sms2);
ok('… chacun sa ligne (une unité), la moitié du prix ; la somme fait un SMS', count($p1) === 1 && count($p2) === 1 && $p1[0]['cout_eur'] === '0.03500000'
    && $p2[0]['cout_eur'] === '0.03500000' && (int) $p1[0]['unites'] === 1 && (int) $p2[0]['unites'] === 1, json_encode([$p1, $p2]));
foreach ([1, C2, C3] as $c) $chez($c, fn() => tr_personne_ecrire(['nom' => 'Le même, trois fois', 'telephone' => '+32470009960', 'profil' => 'franchise', 'actif' => 1]));
$chez(C4, fn() => tr_personne_ecrire(['nom' => 'Le même, inactif', 'telephone' => '+32470009960', 'profil' => 'franchise', 'actif' => 0]));
$n = [1 => count($lignes(1, 'sms')), C2 => count($lignes(C2, 'sms')), C3 => count($lignes(C3, 'sms')), C4 => count($lignes(C4, 'sms'))];
$smsConnexion('+32470009960');
$parts = []; foreach ([1, C2, C3, C4] as $c) $parts[$c] = array_column(array_slice($lignes($c, 'sms'), $n[$c]), 'cout_eur');
ok('trois clients actifs (et un quatrième où la personne est inactive) : trois parts, la somme exacte (0,07 €), rien au quatrième',
    $parts[1] === ['0.02333334'] && $parts[C2] === ['0.02333333'] && $parts[C3] === ['0.02333333'] && $parts[C4] === []
    && array_sum(array_map(fn($v) => tr_eur_unites($v), [...$parts[1], ...$parts[C2], ...$parts[C3]])) === 7000000, json_encode($parts));
$avantSms = count($sms()); $avantConso = (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_conso');
$smsConnexion('+32470009999');
ok('un numéro sans personne active : pas de SMS, rien de compté', count($sms()) === $avantSms && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_conso') === $avantConso);

// ------------------------------------------------------- les SMS de connexion hors du plafond (A2, Ruling final-2)
echo "Les SMS de connexion se comptent et se montrent, mais ne pèsent pas sur le budget du mois (revue finale du lot 3, A2)\n";
// Qui connaît un numéro faisait partir jusqu'à 10 SMS par heure et épuisait le budget du client. Le client 5 : un
// budget de 0,50 €, et 30 demandes de code pour son dirigeant, chacune d'une autre adresse.
define('C5', tr_client_creer('Client 5', 'client-5', '+32470009970'));
tr_q_brut('UPDATE ai_tro_clients SET budget_mois_eur = ? WHERE id = ?', ['0.5', C5]);
$avantSms = count($sms());
for ($i = 1; $i <= 30; $i++) {
    $ch = curl_init('http://127.0.0.1:18976/api/connexion.php');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['op' => 'code', 'telephone' => '+32470009970']), CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1', 'X-Forwarded-For: 198.51.100.' . $i]]);
    curl_exec($ch); curl_close($ch);
}
// le dernier SMS part après sa réponse : une requête de plus (php -S la sert une fois la précédente finie), puis sa ligne
$ch = curl_init('http://127.0.0.1:18976/api/connexion.php'); curl_setopt($ch, CURLOPT_RETURNTRANSFER, true); curl_exec($ch); curl_close($ch);
usleep(200000);
$partis5 = count(array_filter(array_slice($sms(), $avantSms), fn($l) => ($l['to'] ?? '') === '32470009970'));
$etat5 = tr_budget_mois_etat(C5);
ok('30 demandes de code pour un numéro : 10 SMS partent (le frein de l\'heure), chacun compté à son client (0,70 € sur un budget de 0,50 €)',
    $partis5 === 10 && count($lignes(C5, 'sms')) === 10 && abs($consoGenre(C5, 'sms') - 0.70) < 1e-9, json_encode([$partis5, count($lignes(C5, 'sms'))]));
ok('… la consommation les montre (la roue, la console), sans dire le budget atteint', abs($etat5['conso'] - 0.70) < 1e-9 && $etat5['atteint'] === false
    && tr_console_budget(C5)['conso_eur'] === '0.70' && tr_console_budget(C5)['atteint'] === false
    && (array_values(array_filter(tr_console_clients(), fn($c) => $c['id'] === C5))[0]['atteint'] ?? null) === false, json_encode([$etat5, tr_console_budget(C5)]));
$avantClaude = $appelsClaude();
$q5 = $chez(C5, fn() => $question('bonjour'));
ok('… le budget du client n\'est pas atteint : Claude répond encore', $chez(C5, fn() => tr_budget_client_refus()) === '' && $q5['erreur'] === ''
    && $appelsClaude() === $avantClaude + 1, json_encode([$q5['erreur'], $appelsClaude() - $avantClaude], JSON_UNESCAPED_UNICODE));

// ------------------------------------------------------------------- la suspension arrête ce qui est en route (A4)
echo "Un client suspendu : la même porte refuse, relue à chaque appel payant (revue finale du lot 3, A4)\n";
// La suspension arrêtait les missions, pas une question de Troop en vol (tr_boucle, jusqu'à 40 tours), ni une tâche de
// fond déjà lancée : la porte lisait le budget, pas le statut. Le client 2 (sans budget) est suspendu PENDANT son tour.
$suspendre = fn(int $c, string $statut) => tr_q_brut('UPDATE ai_tro_clients SET statut = ? WHERE id = ?', [$statut, $c]);
$a4 = $chez(C2, function () use ($suspendre, $appelsClaude, $appelsVoix, $refus, $question, $sms): array {
    $r = [];
    $suspendre(C2, 'suspendu');
    try {
        [$claude, $voix, $smsAvant] = [$appelsClaude(), $appelsVoix(), count($sms())];
        $r['porte'] = tr_budget_client_refus();
        $r['parler'] = $question('bonjour')['erreur'];
        $r['voix'] = $refus(fn() => tr_el_dire('bonjour'));
        $r['sms'] = $refus(fn() => tr_sms_envoyer('+32470000001', 'Un SMS métier'));
        $conv = tr_conversation_courante();
        tr_message_ajouter((int) $conv['id'], 'user', [['type' => 'text', 'text' => 'encore une question']]);
        $r['boucle'] = tr_boucle(tr_conversation_courante(), ['role' => 'troop']);
        $r['appels'] = [$appelsClaude() - $claude, $appelsVoix() - $voix, count($sms()) - $smsAvant];
    } finally { $suspendre(C2, 'actif'); }
    return $r;
});
ok('suspendu : la porte du budget refuse (« Votre compte Trooper est suspendu… »)', $a4['porte'] === TR_CLIENT_SUSPENDU, $a4['porte']);
ok('… Troop ne répond plus, la voix et un SMS métier sont refusés : rien n\'est parti (Claude, ElevenLabs, SMSAPI)', $a4['parler'] === TR_CLIENT_SUSPENDU
    && str_contains($a4['voix'], 'suspendu') && str_contains($a4['sms'], 'suspendu') && $a4['appels'] === [0, 0, 0], json_encode($a4, JSON_UNESCAPED_UNICODE));
ok('… un tour en route (tr_boucle) s\'arrête avant l\'appel suivant, et le dit', $a4['boucle']['stop'] === 'budget' && ($a4['boucle']['budget_mois'] ?? '') === TR_CLIENT_SUSPENDU
    && str_contains($a4['boucle']['texte'], '[[quota]] ' . TR_CLIENT_SUSPENDU), json_encode($a4['boucle'], JSON_UNESCAPED_UNICODE));
// La course (registre 95) : la suspension (ou le budget) tombe entre la vérification de tr_boucle et celle de
// tr_claude_flux. Le refus de tr_claude_flux (402 budget) arrête le tour comme la vérification de tr_boucle, au lieu de
// le finir en erreur. Le moment est forcé : la suspension tombe pendant que le corps de l'appel se prépare (la lecture
// du réglage economie.posee, tr_modele dans tr_corps), après la vérification de tr_boucle.
final class EssaiCourse extends PDOStatement {
    public static ?Closure $avant = null;
    protected function __construct() {}
    public function execute(?array $params = null): bool {
        $f = self::$avant;
        if ($f !== null && in_array('economie.posee', $params ?? [], true)) { self::$avant = null; $f(); }
        return parent::execute($params);
    }
}
$course = $chez(C2, function () use ($suspendre, $appelsClaude): array {
    $conv = tr_conversation_courante();
    tr_message_ajouter((int) $conv['id'], 'user', [['type' => 'text', 'text' => 'et maintenant ?']]);
    $conv = tr_conversation_courante();
    $claude = $appelsClaude();
    $vu = [];   // où la suspension est tombée : la porte de tr_boucle l'a-t-elle vue ?
    EssaiCourse::$avant = function () use ($suspendre, &$vu): void { $vu = array_column(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), 'function'); $suspendre(C2, 'suspendu'); };
    tr_pdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [EssaiCourse::class, []]);
    try { $r = tr_boucle($conv, ['role' => 'troop']); }
    catch (Throwable $e) { $r = ['exception' => get_class($e) . ' : ' . $e->getMessage()]; }
    finally { tr_pdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PDOStatement::class]); EssaiCourse::$avant = null; $suspendre(C2, 'actif'); }
    return $r + ['appels' => $appelsClaude() - $claude, 'tombee' => $vu];
});
ok('la course : suspendu entre la vérification de tr_boucle et l\'appel, le tour s\'arrête (« budget »), sans erreur ni appel à Claude',
    ($course['stop'] ?? '') === 'budget' && ($course['budget_mois'] ?? '') === TR_CLIENT_SUSPENDU && $course['appels'] === 0
    && in_array('tr_corps', $course['tombee'], true) && str_contains((string) ($course['texte'] ?? ''), '[[quota]] ' . TR_CLIENT_SUSPENDU), json_encode($course, JSON_UNESCAPED_UNICODE));
// Le registre 95, le mineur du siège : un sous-agent dont le worker démarre (« lance ») quand son client vient d'être
// suspendu finissait en « erreur » ; il s'arrête, comme les missions que la suspension arrête, et le dit.
[$parent2, $enfant2] = $chez(C2, function (): array {
    $p = tr_mission_parent('mission', 'Une mission', 'tout regarder', null);
    return [$p, tr_mission_enfant($p, 'sousagent', 'Un sous-agent', 'regarde')];
});
tr_q_brut("UPDATE ai_tro_missions SET statut = 'lance' WHERE id = ?", [$enfant2]);
$suspendre(C2, 'suspendu');
$fixe = tr_client();
$workerParti = tr_worker_client($enfant2);
tr_client_fixer($fixe);
$suspendre(C2, 'actif');
$m2 = tr_un_brut('SELECT statut, erreur FROM ai_tro_missions WHERE id = ?', [$enfant2]);
ok('un worker qui démarre chez un client suspendu : sa mission s\'arrête (« arrete », pas « erreur »), le message dit la suspension',
    $workerParti === false && ($m2['statut'] ?? '') === 'arrete' && ($m2['erreur'] ?? '') === TR_CLIENT_SUSPENDU, json_encode($m2, JSON_UNESCAPED_UNICODE));
tr_q_brut("UPDATE ai_tro_missions SET statut = 'arrete' WHERE id IN (?, ?)", [$parent2, $enfant2]);

// -------------------------------------------------------------------------------- une mission arrêtée au milieu
echo "Le budget atteint au milieu d'une mission\n";
$r3 = $chez(C3, function () use ($mission, $appelsClaude, $lignes): array {
    tr_q_brut('UPDATE ai_tro_clients SET budget_mois_eur = ? WHERE id = ?', ['0.5', tr_client()]);
    // ce qui pèse déjà sur son budget : rien (sa part du SMS de connexion, plus haut, n'y pèse pas : A2)
    $deja = tr_conso_budget_unites(tr_client()) / TR_CONSO_UNITE;
    tr_conso_noter('claude', 'claude-fable-5-2', 1, 0.495 - $deja);   // 0,495 en tout, sous le budget : le premier appel du sous-agent part, et le passe
    $avant = $appelsClaude();
    $m = $mission([['titre' => 'Seul', 'consigne' => 'regarde tout']]);
    return ['m' => $m, 'appels' => $appelsClaude() - $avant, 'claude' => $lignes(tr_client(), 'claude'), 'conso' => tr_conso_budget_unites(tr_client()) / TR_CONSO_UNITE,
        'enfants' => tr_tous('SELECT statut FROM ai_tro_missions WHERE client_id = ? AND parent_id = ?', [tr_client(), (int) $m['id']])];
});
ok('le sous-agent a fait son premier appel (sous le budget), puis s\'est arrêté avant le suivant', $r3['appels'] === 1 && count($r3['claude']) === 2 && $r3['m']['statut'] === 'arrete'
    && array_column($r3['enfants'], 'statut') === ['arrete'], json_encode([$r3['appels'], $r3['m']['statut'], $r3['enfants']]));
$modele3 = (string) ($r3['claude'][1]['modele'] ?? '?');
ok('… rien n\'est compté au-delà du dernier appel commencé : 0,495 + un appel', abs($r3['conso'] - (0.495 + tr_cout_conso($modele3, $u))) < 1e-9, $r3['conso'] . " ($modele3)");
ok('… la mission le dit', str_contains((string) $r3['m']['erreur'], 'budget du mois'), (string) $r3['m']['erreur']);
$chez(C3, fn() => tr_q_brut('UPDATE ai_tro_clients SET budget_mois_eur = ? WHERE id = ?', ['5', tr_client()]));
ok('l\'exploitant relève le budget : le client 3 répond de nouveau', $chez(C3, fn() => $question('bonjour')['erreur']) === '');

// ---------------------------------------------------------------------------------------- la borne et le mois
echo "La borne, sans dérive des flottants ; le mois du client\n";
$chez(C4, function () use ($refus): void {
    tr_q_brut('UPDATE ai_tro_clients SET budget_mois_eur = ? WHERE id = ?', ['0.8', tr_client()]);
    tr_conso_noter('claude', 'claude-fable-5-2', 1, 0.7);
    ok('0,70 sur un budget de 0,80 : pas atteint', tr_budget_client_refus() === '');
    tr_conso_noter('voix', 'eleven_flash_v2_5', 1, 0.1);
    ok('0,70 + 0,10 : la conso égale le budget, atteint (en flottants, 0,7 + 0,1 donne 0,7999… et passerait)', tr_budget_client_refus() === TR_BUDGET_MOIS_ATTEINT
        && tr_conso_mois(tr_client()) === 0.8 && 0.7 + 0.1 < 0.8);
    tr_q_brut('UPDATE ai_tro_clients SET budget_mois_eur = ? WHERE id = ?', ['0.80000001', tr_client()]);
    ok('… un budget d\'un cent-millionième de plus : pas atteint', tr_budget_client_refus() === '');
    tr_q_brut('UPDATE ai_tro_clients SET budget_mois_eur = ? WHERE id = ?', ['0,8', tr_client()]);
    ok('… le budget écrit avec une virgule se lit pareil', tr_budget_client_refus() === TR_BUDGET_MOIS_ATTEINT);
    tr_q_brut('UPDATE ai_tro_clients SET budget_mois_eur = ? WHERE id = ?', ['huit euros', tr_client()]);
    ok('… un budget illisible arrête (prudence : la plateforme ne paie pas sans plafond lisible)', tr_budget_client_refus() === TR_BUDGET_MOIS_ATTEINT);
    tr_q_brut('UPDATE ai_tro_clients SET budget_mois_eur = ? WHERE id = ?', ['0.8', tr_client()]);
});
$mois = gmdate('Y-m');
$precedent = gmdate('Y-m', strtotime(gmdate('Y-m-01') . ' -1 month UTC'));
ok('tr_conso_mois : le mois courant par défaut, rien le mois d\'avant', tr_conso_mois(1) === tr_conso_mois(1, $mois) && tr_conso_mois(1) > 1 && tr_conso_mois(1, $precedent) === 0.0);
ok('un mois illisible est refusé', str_contains($refus(fn() => tr_conso_mois(1, '2026-13')), 'InvalidArgumentException') && str_contains($refus(fn() => tr_conso_mois(1, 'décembre')), 'InvalidArgumentException'));
$chez(C4, fn() => tr_reglage_ecrire('fuseau', 'Africa/Lagos'));
$chez(C3, fn() => tr_reglage_ecrire('fuseau', 'Pacific/Kiritimati'));
ok('le mois civil dans le fuseau du client, ses bornes en UTC (quand est en UTC)', tr_conso_bornes(C4, '2026-12') === ['2026-11-30 23:00:00', '2026-12-31 23:00:00']
    && tr_conso_bornes(C3, '2026-12') === ['2026-11-30 10:00:00', '2026-12-31 10:00:00'] && tr_conso_bornes(C2, '2026-12') === ['2026-12-01 00:00:00', '2027-01-01 00:00:00'],
    json_encode([tr_conso_bornes(C4, '2026-12'), tr_conso_bornes(C3, '2026-12'), tr_conso_bornes(C2, '2026-12')]));
ok('le crédit de la roue (tr_credit_jour, credit.php) dit le budget du mois du client et sa conso', ($b = tr_credit_jour()['mois'] ?? null) !== null && $b['budget'] === '1' && $b['atteint'] === true
    && abs($b['conso'] - tr_conso_mois(1)) < 1e-9 && $b['mois'] === $mois, json_encode($b));

// ---------------------------------------------------------------------------------------------- hors garde
echo "ai_tro_conso : une table de la plateforme, hors garde (src/conso.php seulement)\n";
ok('une table de la plateforme, qui nomme son client', in_array('ai_tro_conso', TR_TABLES_PLATEFORME, true) && !in_array('ai_tro_conso', TR_TABLES_CLIENT, true)
    && in_array('ai_tro_conso', TR_TABLES_HORS_GARDE, true));
ok('une requête gardée qui la nomme est refusée (tr_q, tr_inserer)', str_contains($refus(fn() => tr_tous('SELECT * FROM ai_tro_conso WHERE client_id = ?', [tr_client()])), 'LogicException')
    && str_contains($refus(fn() => tr_inserer('ai_tro_conso', ['client_id' => 1, 'genre' => 'sms', 'unites' => 1, 'cout_eur' => '0'])), 'LogicException'));
ok('un genre inconnu est refusé', str_contains($refus(fn() => tr_conso_noter('autre', '', 1, 0.0)), 'LogicException'));

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
