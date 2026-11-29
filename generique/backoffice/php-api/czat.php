<?php
// ============================================================================
//  czat.php — « Czat z Troopem » : l'assistant qui aide le client, en direct.
//
//  LA DEMANDE (PDG, 29/11/2026) : « peut-être un chat box pour les aider » —
//  « avec l'IA, et un repli ». Deux moteurs, une seule réponse :
//
//   1. CLAUDE (Claude Opus 5.5, effort « low » : un chat doit répondre vite),
//      quand la clé Anthropic est posée (Integracje, la même que les
//      traductions). Il ne connaît QUE ce qu'on lui donne : le catalogue de la
//      boutique (noms, prix dans la devise du visiteur, rayons), les kits, et
//      les façons de nous joindre. Il répond dans la langue du visiteur, en
//      JSON contraint (output_config.format) : le texte, les produits à
//      montrer (des identifiants du catalogue, vérifiés ici), et s'il faut
//      proposer « Umów rozmowę ». Il n'invente ni prix, ni délai, ni remise.
//   2. LE REPLI, sans clé, en panne, au-delà du plafond ou sur un refus :
//      la recherche de Troop (la boutique la passe en $repli) — les produits
//      et le kit qu'elle trouve, ou l'invitation à demander un rappel.
//
//  CE QUE ÇA COÛTE EST BORNÉ : 30 messages par adresse IP et par heure, 1 500
//  réponses de Claude par jour pour la boutique ; au-delà, le repli. Chaque
//  échange est gardé (wsm_czat) : l'équipe voit ce que les clients demandent.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/translate.php';      // wsm_tr_key() : la clé Anthropic de la boutique

const WSM_CZAT_MODEL       = 'claude-opus-5-5';
const WSM_CZAT_MAX_IP_H    = 30;
const WSM_CZAT_MAX_AI_DZIEN = 1500;
const WSM_CZAT_HISTORIA    = 10;          // les derniers messages envoyés au modèle
const WSM_CZAT_MAX_ZNAKI   = 800;         // un message du visiteur, au plus

function wsm_czat_ensure(PDO $pdo): void {
    if (!wsm_table_exists($pdo, 'wsm_czat')) wsm_apply_schema($pdo);
}

/** L'IA est-elle utilisable ? (la clé de la boutique ; « xxxx » ne compte pas). */
function wsm_czat_ai_on(): bool { return wsm_tr_key() !== ''; }

/** Le transport HTTP, remplaçable dans les tests : jamais d'appel réel en test. */
function wsm_czat_transport(?callable $set = null): callable {
    static $fn = null;
    if ($set !== null) $fn = $set;
    return $fn ?? 'wsm_czat_http';
}

function wsm_czat_http(array $body): array {
    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 45, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['content-type: application/json', 'x-api-key: ' . wsm_tr_key(),
                               'anthropic-version: 2026-10-21', 'anthropic-beta: server-side-fallback-2026-07-01'],
    ]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, is_string($raw) ? (json_decode($raw, true) ?: null) : null];
}

/** Le schéma de la réponse : le texte, des produits du catalogue, et l'offre de rappel. */
function wsm_czat_schema(): array {
    return ['type' => 'object', 'additionalProperties' => false, 'required' => ['odpowiedz', 'produkty', 'rozmowa'],
        'properties' => [
            'odpowiedz' => ['type' => 'string', 'description' => 'The reply to the customer, in their language, plain text, 1-4 short sentences.'],
            'produkty'  => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Up to 4 product ids from the catalogue to show as cards; empty if none fit.'],
            'rozmowa'   => ['type' => 'boolean', 'description' => 'True when a human should call the customer back (custom project, quote, complaint, or you cannot answer).'],
        ]];
}

/**
 * Le prompt système : stable pour une langue et une devise données — il porte
 * le catalogue, mis en cache (cache_control) : seuls les messages changent.
 * $katalog : [['id','nazwa','cena','rayon','opis'], …] déjà dans la langue et la devise du visiteur.
 */
function wsm_czat_system(string $marka, string $lang, string $waluta, array $katalog, array $kity, array $kontakt, string $opis = '', string $asystent = 'Troop'): array {
    $jezyki = ['pl' => 'Polish', 'en' => 'English', 'uk' => 'Ukrainian', 'de' => 'German', 'fr' => 'French', 'nl' => 'Dutch'];
    // La boutique se décrit elle-même (Treści → meta.desc) : le même code sert
    // MyCobotBuddy, une chocolaterie ou un fleuriste.
    $opis = trim($opis) !== '' ? trim($opis) : 'an online shop based in Poland';
    $regles = "You are $asystent, the friendly assistant of $marka. About the shop: $opis\n"
        . "Answer in " . ($jezyki[$lang] ?? 'the customer\'s language') . " unless the customer clearly writes in another language; then use theirs.\n"
        . "Be short, warm and concrete: 1 to 4 sentences, plain text, no markdown, no emoji.\n"
        . "Use ONLY the facts below. Never invent a product, a price, a discount, a delivery time, a stock level or a technical figure. "
        . "If the catalogue does not answer the question, say so honestly and set rozmowa to true so the team calls back.\n"
        . "Prices are shown in $waluta" . ($waluta === 'EUR' ? " as indicative amounts; payment is always charged in Polish złoty (PLN)" : '') . ".\n"
        . "Recommend products by putting their ids in produkty (at most 4, only ids from the catalogue). "
        . "When a ready-made kit fits a job, mention the kit by name.\n"
        . "For custom projects, integration, quotes, complaints or anything needing a person: set rozmowa to true.\n"
        . "Never ask for or repeat card numbers, passwords or other sensitive data.";
    $kat = "CATALOGUE (id | name | price | category | summary):\n";
    foreach ($katalog as $p) $kat .= $p['id'] . ' | ' . $p['nazwa'] . ' | ' . $p['cena'] . ' | ' . $p['rayon'] . ' | ' . $p['opis'] . "\n";
    $kat .= "\nKITS (job assistant or kit | products | total):\n";
    foreach ($kity as $k) $kat .= $k['nazwa'] . ' | ' . implode(', ', $k['produkty']) . ' | ' . $k['suma'] . "\n";
    $kat .= "\nCONTACT: " . implode(' · ', array_filter($kontakt));
    return [
        ['type' => 'text', 'text' => $regles],
        ['type' => 'text', 'text' => $kat, 'cache_control' => ['type' => 'ephemeral']],
    ];
}

/**
 * Demande une réponse à Claude.
 * @param array $historia [['role' => 'user'|'assistant', 'text' => …], …] — le dernier est la question.
 * @return array{ok:bool, odpowiedz:string, produkty:array, rozmowa:bool, blad:string}
 */
function wsm_czat_ai(array $system, array $historia): array {
    $msgs = [];
    foreach (array_slice($historia, -WSM_CZAT_HISTORIA) as $m) {
        $role = ($m['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
        $t = trim(mb_substr((string) ($m['text'] ?? ''), 0, WSM_CZAT_MAX_ZNAKI));
        if ($t === '') continue;
        // Deux tours du même côté à la suite : on les réunit (l'API alterne).
        if ($msgs && $msgs[count($msgs) - 1]['role'] === $role) { $msgs[count($msgs) - 1]['content'] .= "\n" . $t; continue; }
        $msgs[] = ['role' => $role, 'content' => $t];
    }
    while ($msgs && $msgs[0]['role'] !== 'user') array_shift($msgs);
    if (!$msgs || $msgs[count($msgs) - 1]['role'] !== 'user') return ['ok' => false, 'odpowiedz' => '', 'produkty' => [], 'rozmowa' => false, 'blad' => 'pusta rozmowa'];

    $body = [
        'model' => WSM_CZAT_MODEL, 'max_tokens' => 4000, 'system' => $system, 'messages' => $msgs,
        'output_config' => ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => wsm_czat_schema()]],
        'fallbacks' => 'default',
    ];
    try { [$code, $d] = (wsm_czat_transport())($body); }
    catch (Throwable $e) { return ['ok' => false, 'odpowiedz' => '', 'produkty' => [], 'rozmowa' => false, 'blad' => 'sieć: ' . $e->getMessage()]; }
    if ($code !== 200 || !is_array($d)) return ['ok' => false, 'odpowiedz' => '', 'produkty' => [], 'rozmowa' => false, 'blad' => 'API ' . $code];
    if (($d['stop_reason'] ?? '') === 'refusal') return ['ok' => false, 'odpowiedz' => '', 'produkty' => [], 'rozmowa' => false, 'blad' => 'odmowa'];
    $txt = '';
    foreach ((array) ($d['content'] ?? []) as $c) if (($c['type'] ?? '') === 'text') $txt .= (string) $c['text'];
    $j = json_decode($txt, true);
    if (!is_array($j) || trim((string) ($j['odpowiedz'] ?? '')) === '') return ['ok' => false, 'odpowiedz' => '', 'produkty' => [], 'rozmowa' => false, 'blad' => 'nieczytelna odpowiedź'];
    return ['ok' => true, 'odpowiedz' => trim((string) $j['odpowiedz']), 'produkty' => array_values(array_map('strval', (array) ($j['produkty'] ?? []))),
            'rozmowa' => !empty($j['rozmowa']), 'blad' => ''];
}

/** Ce visiteur a-t-il trop écrit dans l'heure ? */
function wsm_czat_limit_ip(PDO $pdo, string $ip): bool {
    if ($ip === '') return false;
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_czat WHERE ip = ? AND created_at >= ?");
    $st->execute([$ip, date('Y-m-d H:i:s', time() - 3600)]);
    return (int) $st->fetchColumn() >= WSM_CZAT_MAX_IP_H;
}

/** La boutique a-t-elle déjà fait répondre Claude assez de fois aujourd'hui ? */
function wsm_czat_limit_ai(PDO $pdo): bool {
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_czat WHERE zrodlo = 'ai' AND created_at >= ?");
    $st->execute([date('Y-m-d 00:00:00')]);
    return (int) $st->fetchColumn() >= WSM_CZAT_MAX_AI_DZIEN;
}

/** Garde un échange : l'équipe voit ce que les clients demandent. */
function wsm_czat_zapisz(PDO $pdo, string $ip, string $lang, string $pytanie, string $odpowiedz, string $zrodlo, string $blad = ''): void {
    try {
        $pdo->prepare("INSERT INTO wsm_czat (ip, lang, pytanie, odpowiedz, zrodlo, blad, created_at) VALUES (?,?,?,?,?,?,?)")
            ->execute([$ip, $lang, mb_substr($pytanie, 0, WSM_CZAT_MAX_ZNAKI), mb_substr($odpowiedz, 0, 2000), $zrodlo, mb_substr($blad, 0, 200), date('Y-m-d H:i:s')]);
    } catch (Throwable $e) { /* le journal ne doit jamais empêcher la réponse */ }
}
