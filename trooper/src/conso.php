<?php
// ============================================================================
//  Trooper — la consommation de chaque client et son budget du mois (lot 3 du socle, Task 3, 04/12/2026).
//
//  Tous les clients parlent à Claude, à ElevenLabs et à SMSAPI avec les clés de la PLATEFORME. Chaque appel fait une
//  ligne de ai_tro_conso, au nom du client qui l'a fait. La table est à la plateforme et nomme son client : hors garde
//  (TR_TABLES_HORS_GARDE), elle ne se lit et ne s'écrit qu'ici, par tr_q_brut (tests/requetes_client.php le vérifie).
//    claude  une ligne par appel (src/claude.php, tr_claude_flux, sous-agents compris) : ses jetons, au prix public du
//            modèle (tr_cout_conso, en dollars, comptés 1 € = 1 $ comme les plafonds du jour, TR_DOLLARS_PAR_EURO) ;
//    voix    une phrase dite (src/voix.php, tr_el_dire) : ses caractères × prix.voix_car ;
//    ecoute  une dictée transcrite (tr_el_transcrire) : ses secondes × prix.ecoute_sec ;
//    sms     un SMS de connexion (src/connexion_sms.php) : prix.sms. Le client n'est pas encore connu : chaque client
//            actif où ce numéro est une personne active a sa ligne (une unité) et sa part ; la somme fait un SMS (T3-2).
//  Les trois prix sont des réglages de la plateforme (TR_PRIX_*, client 0 ; bin/plateforme.php ecrire prix.…, puis la
//  console) : ceux des factures ElevenLabs et SMSAPI de la plateforme, en euros ; 0 tant que l'exploitant ne les a pas
//  posés. Les SMS métier partent avec le jeton SMSAPI du client (src/sms.php) : ils ne sont pas sur la facture de la
//  plateforme et ne se comptent pas ici (ils s'arrêtent quand même au budget atteint).
//
//  Le budget du mois (ai_tro_clients.budget_mois_eur, posé par l'exploitant ; 0 : sans plafond, un client d'avant
//  « Nouveau client ») est le plafond de ce qu'un client dépense sur la plateforme (L2-R29). Atteint, la conso du mois
//  égale ou plus (tr_budget_client_refus) : plus d'appel à Claude (tr_budget_refus, vérifié avant chaque appel par
//  tr_boucle, sous-agents compris : leur mission s'arrête et le dit ; et tr_claude_flux lui-même), plus de voix ni
//  d'écoute, plus de SMS métier. Le SMS de connexion part toujours (sinon le client ne peut plus entrer voir pourquoi)
//  et se compte, mais ne pèse pas sur le budget (TR_CONSO_HORS_BUDGET, revue finale du lot 3, Ruling final-2 : qui
//  connaît un numéro en ferait partir assez pour épuiser le budget du client) ; il a ses freins (TR_SMS_FREINS, 20 par
//  numéro en 24 heures). Les plafonds du jour (budget.jour, budget.reseau, budget.audit, ceux des personnes : src/credit.php,
//  src/acces.php) restent, à l'intérieur.
//
//  L'argent : cout_eur est une chaîne décimale à 8 décimales ; les sommes et la comparaison au budget se font en
//  entiers (TR_CONSO_UNITE unités par euro), jamais en flottants : 0,70 + 0,10 atteint un budget de 0,80. Le mois :
//  le mois civil dans le fuseau du client (tr_client_fuseau) ; quand est en UTC, les bornes du mois y sont converties.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_CONSO_GENRES = ['claude', 'voix', 'ecoute', 'sms'];
/** Les genres comptés et montrés (la roue, la console), hors du plafond du budget du mois : sms, les seuls SMS de
 *  connexion (les SMS métier ne se comptent pas ici). Ruling final-2 de la revue finale du lot 3 (A2). */
const TR_CONSO_HORS_BUDGET = ['sms'];
/** Les prix de la plateforme : les clés de leurs réglages (TR_REGLAGES_PLATEFORME, en euros). */
const TR_PRIX_VOIX_CAR = 'prix.voix_car';
const TR_PRIX_ECOUTE_SEC = 'prix.ecoute_sec';
const TR_PRIX_SMS = 'prix.sms';
/** Les montants en entiers : 1 € = 10^8 unités (cout_eur a 8 décimales). */
const TR_CONSO_UNITE = 100000000;
const TR_BUDGET_MOIS_ATTEINT = 'Le budget du mois de votre compte Trooper est atteint. Votre contact Trooper peut le relever.';
/** L'écoute : la durée d'une dictée est au moins sa taille à 128 kbit/s (Scribe ne rend que la fin du dernier mot). */
const TR_ECOUTE_OCTETS_SEC = 16000;

/** Un montant en euros écrit (« 1 », « 0,07 », « 12.5 ») en unités entières ; null s'il est illisible ou négatif.
 *  Au-delà de 8 décimales, arrondi. */
function tr_eur_unites(string $v): ?int {
    if (!preg_match('/^(\d{1,9})(?:\.(\d+))?$/D', str_replace(',', '.', trim($v)), $m)) return null;
    $dec = $m[2] ?? '';
    $u = (int) $m[1] * TR_CONSO_UNITE + (int) str_pad(substr($dec, 0, 8), 8, '0');
    return strlen($dec) > 8 && (int) $dec[8] >= 5 ? $u + 1 : $u;
}

/** Des unités entières en chaîne décimale à 8 décimales (« 0.07000000 »). */
function tr_unites_eur(int $u): string {
    return intdiv($u, TR_CONSO_UNITE) . '.' . str_pad((string) ($u % TR_CONSO_UNITE), 8, '0', STR_PAD_LEFT);
}

/** Un prix de la plateforme (TR_PRIX_*), en unités ; 0 tant qu'il n'est pas posé (ou s'il est illisible). */
function tr_prix_unites(string $cle): int {
    return tr_eur_unites((string) tr_plateforme_reglage($cle, '0')) ?? 0;
}

/** Une ligne de consommation du client courant. $coutEur : en euros (Claude : tr_cout_conso, 1 € = 1 $). */
function tr_conso_noter(string $genre, string $modele, int $unites, float $coutEur): void {
    tr_conso_ecrire(tr_client(), $genre, $modele, $unites, (int) round(max(0.0, $coutEur) * TR_CONSO_UNITE));
}

/** Une ligne du client courant au prix de la plateforme : $unites × le prix $cle (TR_PRIX_VOIX_CAR, TR_PRIX_ECOUTE_SEC),
 *  calculé en entiers. */
function tr_conso_noter_au_prix(string $genre, string $modele, int $unites, string $cle): void {
    tr_conso_ecrire(tr_client(), $genre, $modele, $unites, max(0, $unites) * tr_prix_unites($cle));
}

/** Un appel à Claude (le message complet de tr_claude_flux), au client courant : ses jetons (entrée, sortie, cache lu
 *  et écrit), au prix public du modèle. */
function tr_conso_claude(stdClass $msg): void {
    $u = json_decode((string) json_encode($msg->usage ?? new stdClass()), true) ?: [];
    $modele = (string) ($msg->model ?? '');
    $jetons = (int) ($u['input_tokens'] ?? 0) + (int) ($u['output_tokens'] ?? 0) + (int) ($u['cache_read_input_tokens'] ?? 0) + (int) ($u['cache_creation_input_tokens'] ?? 0);
    tr_conso_noter('claude', $modele, $jetons, tr_cout_conso($modele, $u) / TR_DOLLARS_PAR_EURO);
}

/** Un SMS de connexion parti (src/connexion_sms.php, avant qu'un client soit fixé) : une ligne (une unité) à chacun des
 *  $clients (les clients actifs où ce numéro est une personne active, tr_comptes_du_tel), chacun sa part de prix.sms ;
 *  le reste de la division va aux premiers, au cent-millionième : la somme fait exactement un SMS (T3-2). */
function tr_conso_sms_connexion(array $clients): void {
    $clients = array_values(array_unique(array_map('intval', $clients)));
    $n = count($clients);
    if ($n === 0) return;
    $prix = tr_prix_unites(TR_PRIX_SMS);
    foreach ($clients as $i => $c) tr_conso_ecrire($c, 'sms', '', 1, intdiv($prix, $n) + ($i < $prix % $n ? 1 : 0));
}

/** La ligne elle-même ($cout en unités), quand en UTC. Un genre inconnu ou un client 0 : un défaut du code. */
function tr_conso_ecrire(int $client, string $genre, string $modele, int $unites, int $cout): void {
    if ($client <= 0) throw new LogicException('consommation sans client');
    if (!in_array($genre, TR_CONSO_GENRES, true)) throw new LogicException("genre de consommation inconnu : $genre");
    tr_q_brut('INSERT INTO ai_tro_conso (client_id, genre, modele, unites, cout_eur, quand) VALUES (?, ?, ?, ?, ?, ?)',
        [$client, $genre, mb_substr($modele, 0, 60), max(0, $unites), tr_unites_eur(max(0, $cout)), gmdate('Y-m-d H:i:s')]);
}

/** Le mois d'un client : $mois (AAAA-MM), ou le mois en cours dans son fuseau. InvalidArgumentException s'il est
 *  illisible. */
function tr_conso_mois_nom(int $client, ?string $mois = null): string {
    if ($mois === null) return (new DateTimeImmutable('now', new DateTimeZone(tr_client_fuseau($client))))->format('Y-m');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $mois)) throw new InvalidArgumentException(tr_t('mois illisible : AAAA-MM attendu'));
    return $mois;
}

/** Les bornes d'un mois civil dans le fuseau du client, en UTC (comme quand) : [début compris, fin exclue]. */
function tr_conso_bornes(int $client, ?string $mois = null): array {
    $mois = tr_conso_mois_nom($client, $mois);
    $debut = new DateTimeImmutable("$mois-01 00:00:00", new DateTimeZone(tr_client_fuseau($client)));
    $utc = new DateTimeZone('UTC');
    return [$debut->setTimezone($utc)->format('Y-m-d H:i:s'), $debut->modify('+1 month')->setTimezone($utc)->format('Y-m-d H:i:s')];
}

/** Ce qu'un client a consommé dans le mois, par genre, en unités entières. */
function tr_conso_unites(int $client, ?string $mois = null): array {
    [$debut, $fin] = tr_conso_bornes($client, $mois);
    $t = array_fill_keys(TR_CONSO_GENRES, 0);
    foreach (tr_q_brut('SELECT genre, cout_eur FROM ai_tro_conso WHERE client_id = ? AND quand >= ? AND quand < ?', [$client, $debut, $fin])->fetchAll() as $r)
        $t[(string) $r['genre']] = ($t[(string) $r['genre']] ?? 0) + (tr_eur_unites((string) $r['cout_eur']) ?? 0);
    return $t;
}

/** Ce qu'un client a consommé dans le mois, par genre (claude, voix, ecoute, sms), en euros. */
function tr_conso_genres(int $client, ?string $mois = null): array {
    return array_map(static fn(int $u): float => $u / TR_CONSO_UNITE, tr_conso_unites($client, $mois));
}

/** Ce qu'un client a consommé dans le mois ($mois AAAA-MM ; par défaut le mois en cours, dans son fuseau), en euros. */
function tr_conso_mois(int $client, ?string $mois = null): float {
    return array_sum(tr_conso_unites($client, $mois)) / TR_CONSO_UNITE;
}

/** Ce qui pèse sur le budget du mois d'un client, en unités : sa consommation du mois sans les genres hors budget
 *  (TR_CONSO_HORS_BUDGET, les SMS de connexion). La seule mesure qu'on compare au budget (la porte, la roue, la console). */
function tr_conso_budget_unites(int $client, ?string $mois = null): int {
    return array_sum(array_diff_key(tr_conso_unites($client, $mois), array_flip(TR_CONSO_HORS_BUDGET)));
}

/** Le budget du mois d'un client (ai_tro_clients, lu à chaque fois : l'exploitant le relève ou le baisse pendant qu'une
 *  mission tourne) : [tel que posé, en unités]. En unités : 0 sans plafond ; null s'il est illisible (dit une fois au
 *  journal du serveur). */
function tr_budget_mois(int $client): array {
    static $dit = [];
    $b = (string) tr_val('SELECT budget_mois_eur FROM ai_tro_clients WHERE id = ?', [$client]);
    $u = tr_eur_unites($b);
    if ($u === null && !isset($dit[$client])) { $dit[$client] = true; error_log("trooper budget : le budget du mois du client $client est illisible, il compte comme atteint"); }
    return [$b, $u];
}

/** Le budget du mois d'un client pour la roue et la console : ['mois' => AAAA-MM (son fuseau), 'budget' => tel que
 *  posé ('0' : sans plafond), 'conso' => euros (tout compris, les SMS de connexion aussi), 'atteint' => bool (ce qui
 *  pèse sur le budget seulement, tr_conso_budget_unites)]. */
function tr_budget_mois_etat(int $client): array {
    [$b, $bu] = tr_budget_mois($client);
    $cu = array_sum(tr_conso_unites($client));
    return ['mois' => tr_conso_mois_nom($client), 'budget' => $b, 'conso' => $cu / TR_CONSO_UNITE,
        'atteint' => $bu === null || ($bu > 0 && tr_conso_budget_unites($client) >= $bu)];
}

/** Le client courant peut-il encore faire un appel payant ? '' s'il le peut ; TR_CLIENT_SUSPENDU s'il a été suspendu
 *  depuis (le statut relu à chaque appel : une question en route, une mission ou une tâche de fond déjà lancée
 *  s'arrêtent au suivant ; revue finale du lot 3, A4) ; TR_BUDGET_MOIS_ATTEINT s'il a atteint son budget du mois. Dans
 *  la langue de la personne, sinon du client. Sans budget (0) : jamais atteint. Un budget illisible arrête : la
 *  plateforme ne paie pas sans plafond lisible. */
function tr_budget_client_refus(): string {
    $c = tr_client();
    if ((string) tr_val('SELECT statut FROM ai_tro_clients WHERE id = ?', [$c]) !== 'actif') return tr_t(TR_CLIENT_SUSPENDU);
    [, $bu] = tr_budget_mois($c);
    if ($bu === 0) return '';
    return $bu === null || tr_conso_budget_unites($c) >= $bu ? tr_t(TR_BUDGET_MOIS_ATTEINT) : '';
}

/** Des unités en euros à 2 décimales, arrondis au centime (« 2.20 ») : ce que la console montre. */
function tr_unites_eur2(int $u): string {
    $c = intdiv(max(0, $u) + 500000, 1000000);   // 1 centime = 10^6 unités
    return intdiv($c, 100) . '.' . str_pad((string) ($c % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * Le détail de la consommation d'un client dans un mois (la console, page du client) : ['mois',
 * 'genres' => [genre => ['unites', 'eur']], 'modeles' => [['modele', 'appels', 'unites', 'eur']] (Claude seulement, du
 * plus cher au moins cher), 'jours' => [['jour' (son fuseau), claude, voix, ecoute, sms, total]] (en euros, 2 décimales)].
 * Les sommes en unités entières, arrondies une fois au centime. InvalidArgumentException : un mois illisible.
 */
function tr_conso_detail(int $client, ?string $mois = null): array {
    $mois = tr_conso_mois_nom($client, $mois);
    [$debut, $fin] = tr_conso_bornes($client, $mois);
    $genres = array_fill_keys(TR_CONSO_GENRES, ['unites' => 0, 'cout' => 0]);
    $modeles = $jours = [];
    $fuseau = new DateTimeZone(tr_client_fuseau($client));
    $utc = new DateTimeZone('UTC');
    $lignes = tr_q_brut('SELECT genre, modele, unites, cout_eur, quand FROM ai_tro_conso WHERE client_id = ? AND quand >= ? AND quand < ? ORDER BY quand',
        [$client, $debut, $fin])->fetchAll();
    foreach ($lignes as $r) {
        $g = (string) $r['genre'];
        if (!isset($genres[$g])) continue;
        $cout = tr_eur_unites((string) $r['cout_eur']) ?? 0;
        $genres[$g]['unites'] += (int) $r['unites'];
        $genres[$g]['cout'] += $cout;
        if ($g === 'claude') {
            $m = (string) $r['modele'];
            $modeles[$m] ??= ['modele' => $m, 'appels' => 0, 'unites' => 0, 'cout' => 0];
            $modeles[$m]['appels']++;
            $modeles[$m]['unites'] += (int) $r['unites'];
            $modeles[$m]['cout'] += $cout;
        }
        $jour = (new DateTimeImmutable((string) $r['quand'], $utc))->setTimezone($fuseau)->format('Y-m-d');
        $jours[$jour] ??= array_fill_keys(TR_CONSO_GENRES, 0);
        $jours[$jour][$g] += $cout;
    }
    usort($modeles, static fn($a, $b) => [$b['cout'], $a['modele']] <=> [$a['cout'], $b['modele']]);
    ksort($jours);
    return [
        'mois' => $mois,
        'genres' => array_map(static fn($t) => ['unites' => $t['unites'], 'eur' => tr_unites_eur2($t['cout'])], $genres),
        'modeles' => array_map(static fn($m) => ['modele' => $m['modele'], 'appels' => $m['appels'], 'unites' => $m['unites'], 'eur' => tr_unites_eur2($m['cout'])], $modeles),
        'jours' => array_map(static fn($j, $t) => ['jour' => $j] + array_map('tr_unites_eur2', $t) + ['total' => tr_unites_eur2(array_sum($t))],
            array_keys($jours), array_values($jours)),
    ];
}
