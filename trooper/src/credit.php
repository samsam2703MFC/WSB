<?php
// ============================================================================
//  Trooper — le crédit Anthropic dans la roue (28/11/2026, Sam : « rajoute dans
//  la roue paramètres le montant de crédit chez Anthropic Console »), et les
//  plafonds de dépense de chaque client.
//
//  Anthropic n'expose PAS le solde de crédits prépayés par API (vérifié dans la
//  documentation de l'Admin API et de l'API Usage and Cost Analytics : le coût
//  y est « avant application des crédits »). Le solde ne se lit que dans la
//  Console (Facturation). Troop affiche donc un solde ESTIMÉ :
//    le solde de la PLATEFORME (réglages du client 0 : anthropic.solde, relevé dans la Console et saisi sur le
//    serveur par php bin/plateforme.php ecrire anthropic.solde, et anthropic.solde_le, sa date, posée à ce moment)
//    − ce qui a été dépensé depuis :
//      • avec la clé admin de la plateforme (anthropic.cle_admin, sinon ANTHROPIC_ADMIN_KEY ; sk-ant-admin…) : toute
//        l'organisation, par GET /v1/organizations/analytics/cost (beta analytics-usage-cost-2026-08-24 ; 31 jours au
//        plus par requête ; données en retard de 4 à 24 h) ;
//      • sans elle, ou si elle est refusée : les dépenses de Troop chez CE client seulement (tr_depense_troop), comptées
//        sur ses jetons (ai_tro_messages.conso) au prix public des modèles. À plusieurs clients, l'estimation est donc
//        trop haute (L2-R15) : un client ne voit pas ce que dépensent les autres. Ce n'est plus elle qui protège la
//        plateforme : depuis le lot 3 (Task 3), chaque client a son budget du mois, le plafond de ce qu'il dépense sur
//        les clés de la plateforme, compté sur sa consommation (src/conso.php ; l'exploitant le pose dans la console).
//  L'état complet (tr_credit_etat : le solde de la plateforme, les dépenses de toute l'organisation, la clé admin, ses
//  erreurs) est à la plateforme : aucune route d'un client ne le sert (Tour 1, 05/12/2026). La roue (api/credit.php)
//  ne reçoit que tr_credit_jour() : le plafond du jour du client et son budget du mois (mois, budget, conso, atteint).
//  L'état complet est gardé 15 minutes, chez chaque client (son réglage credit.cache).
//  Les plafonds du jour (tr_budget_jour, tr_budget_niveau ; ceux des consultants et des franchisés : src/acces.php) ne
//  comptent que les dépenses du client courant : celles d'un client ne mangent pas le plafond d'un autre. Ils restent,
//  à l'intérieur du budget du mois.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_CREDIT_BETA = 'analytics-usage-cost-2026-08-24';
const TR_CREDIT_CONSOLE = 'https://platform.claude.com/settings/billing';
/** Prix publics en dollars par million de jetons : [entrée, sortie, lecture du cache]. L'écriture du cache : 1,25 × l'entrée. */
const TR_PRIX_MODELES = [
    'claude-fable-5-2' => [8.0, 40.0, 0.20], 'claude-mythos-5-2' => [8.0, 40.0, 0.20],
    'claude-fable-5-1' => [10.0, 50.0, 1.0], 'claude-mythos-5-1' => [10.0, 50.0, 1.0], 'claude-fable-5' => [10.0, 50.0, 1.0],
    'claude-opus-5-5' => [4.0, 20.0, 0.20], 'claude-opus-5' => [5.0, 25.0, 0.50], 'claude-opus-4' => [5.0, 25.0, 0.50],
    'claude-sonnet-5-5' => [2.0, 10.0, 0.10], 'claude-sonnet-5' => [2.0, 10.0, 0.20], 'claude-sonnet-4' => [3.0, 15.0, 0.30],
    'claude-haiku-5-5' => [0.10, 0.50, 0.01], 'claude-haiku-4' => [1.0, 5.0, 0.10],
];

/** [clé admin, d'où elle vient] : la clé de la plateforme (anthropic.cle_admin, client 0), puis ANTHROPIC_ADMIN_KEY. */
function tr_cle_admin(): array {
    $v = trim((string) tr_plateforme_reglage('anthropic.cle_admin', ''));
    if ($v !== '') return [$v, 'réglage de Troop'];
    $v = trim((string) getenv('ANTHROPIC_ADMIN_KEY'));
    return $v !== '' ? [$v, 'variable ANTHROPIC_ADMIN_KEY'] : ['', ''];
}

/** Le prix d'un modèle (le plus long préfixe connu ; Fable 5.2 par défaut). */
function tr_prix_modele(string $modele): array {
    $m = strtolower($modele); $meilleur = '';
    foreach (array_keys(TR_PRIX_MODELES) as $k) if (str_starts_with($m, $k) && strlen($k) > strlen($meilleur)) $meilleur = $k;
    return TR_PRIX_MODELES[$meilleur !== '' ? $meilleur : TR_MODELE_DEFAUT];
}

/** Le coût d'une réponse en dollars : jetons au prix du modèle (écriture du cache × 1,25), recherches web à 10 $ les 1 000. */
function tr_cout_conso(string $modele, array $u): float {
    [$in, $out, $lu] = tr_prix_modele($modele);
    return ((int) ($u['input_tokens'] ?? 0) * $in + (int) ($u['output_tokens'] ?? 0) * $out
        + (int) ($u['cache_read_input_tokens'] ?? 0) * $lu + (int) ($u['cache_creation_input_tokens'] ?? 0) * $in * 1.25) / 1e6
        + (int) ($u['server_tool_use']['web_search_requests'] ?? 0) * 0.01;
}

/** Ce que Troop a dépensé depuis une date, en dollars, chez le client courant (lot 2 : ses conversations seulement).
 *  $horsExpres : sans l'analyse complète (elle a son propre plafond). */
function tr_depense_troop(string $depuis, bool $horsExpres = false, bool $pdgSeul = false): float {
    $total = 0.0;
    $c = tr_client();
    // Le plafond du PDG ne compte que ses conversations (29/11/2026 : consultants et franchisés ont les leurs, src/acces.php).
    $sql = "SELECT m.modele, m.conso FROM ai_tro_messages m"
        . ($horsExpres || $pdgSeul ? " JOIN ai_tro_conversations c ON c.id = m.conversation_id AND c.client_id = m.client_id" . ($horsExpres ? " AND c.type <> 'expres'" : '')
            . ($pdgSeul ? " AND c.personne_id IN (SELECT id FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg')" : '') : '')
        . " WHERE m.client_id = ? AND m.role = 'assistant' AND m.conso IS NOT NULL AND m.cree >= ?";
    foreach (tr_tous($sql, $pdgSeul ? [$c, $c, $depuis] : [$c, $depuis]) as $r) {
        $u = json_decode((string) $r['conso'], true);
        if (is_array($u)) $total += tr_cout_conso((string) $r['modele'], $u);
    }
    return $total;
}

/** Ce que l'organisation a dépensé depuis une date, en dollars (API de coûts, par tranches de 31 jours). Rend [dollars, données à jour au]. */
function tr_depense_organisation(string $cle, int $depuis): array {
    $total = 0.0; $frais = null; $fin = time();
    for ($debut = $depuis; $debut < $fin; $debut += 31 * 86400) {
        $q = ['starting_at' => gmdate('Y-m-d\TH:i:s\Z', $debut), 'ending_at' => gmdate('Y-m-d\TH:i:s\Z', min($fin, $debut + 31 * 86400)), 'limit' => 1000];
        $page = null;
        do {
            $url = tr_api_url() . '/v1/organizations/analytics/cost?' . http_build_query($q + ($page ? ['page' => $page] : []));
            $ch = curl_init($url);
            curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_HTTPHEADER => ['x-api-key: ' . $cle, 'anthropic-version: ' . TR_API_VERSION, 'anthropic-beta: ' . TR_CREDIT_BETA]]);
            $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
            $j = json_decode((string) $r, true);
            if ($code !== 200 || !is_array($j)) {
                $msg = is_array($j) ? (string) ($j['error']['message'] ?? '') : '';
                throw new TrRefusApi('API de coûts : HTTP ' . $code . ($msg !== '' ? ' — ' . tr_sans_secret($msg) : ''), $code ?: 502, 'credit');
            }
            foreach ((array) ($j['data'] ?? []) as $ligne) $total += (float) ($ligne['cost']['amount'] ?? 0) / 100;   // centimes → dollars
            if (!empty($j['data_refreshed_at'])) $frais = $frais === null ? (string) $j['data_refreshed_at'] : min($frais, (string) $j['data_refreshed_at']);
            $page = !empty($j['has_more']) ? (string) ($j['next_page'] ?? '') : null;
        } while ($page);
    }
    return [$total, $frais];
}

/**
 * L'économie (29/11/2026, Sam : « une utilisation pareille est beaucoup de trop », Console : 15 $ en un jour, 5 millions
 * de jetons d'entrée) : posée UNE fois sur une installation existante (les réglages déjà écrits gardaient Fable 5.2 et
 * Extra) ; le PDG peut ensuite tout remonter dans la roue.
 */
function tr_economie_poser(): void {
    if (tr_reglage('economie.posee', '') === '') {
        foreach (['modele.auto' => '0', 'modele.choisi' => 'claude-sonnet-5-5', 'effort' => 'high', 'sousagents.max' => '3'] as $k => $v) tr_reglage_ecrire($k, $v);
        tr_reglage_ecrire('economie.posee', tr_maintenant());
    }
    // 03/12/2026, Sam : « passe sur Fable ». Posé UNE fois (marque fable.pose) : un autre choix fait ensuite dans la roue
    // (Réglages → Modèle) est gardé.
    if (tr_reglage('fable.pose', '') === '') {
        tr_reglage_ecrire('modele.auto', '0');
        tr_reglage_ecrire('modele.choisi', 'claude-fable-5-2');
        tr_reglage_ecrire('fable.pose', tr_maintenant());
    }
}

/**
 * Le plafond du jour (29/11/2026, Sam : « ça doit me coûter max 3 euros par jour »). Le budget est en euros ; les prix de
 * l'API sont en dollars, comptés 1 € = 1 $ PAR PRUDENCE (l'euro vaut plus qu'un dollar : 3 $ restent sous 3 €).
 * À 70 % : effort rapide, plus de mission ni d'audit. Au plafond moins une marge (un appel en cours peut encore coûter
 * jusqu'à ≈ 0,40 $ : 100 000 jetons de contexte et 16 000 de sortie sur Sonnet 5.5) : plus AUCUN appel à Claude jusqu'à
 * minuit, vérifié avant chaque appel (tr_boucle : les sous-agents aussi).
 */
const TR_DOLLARS_PAR_EURO = 1.0;

function tr_dollars(float $v): string { return number_format($v, 2, ',', ' '); }
/** Un montant en euros à la façon de la langue de la personne (lot 3, tr_langue) : « 1 234,50 » en fr et en pl,
 *  « 1.234,50 » en nl, « 1,234.50 » en en. */
function tr_euros(float $v): string {
    [$virgule, $milliers] = ['en' => ['.', ','], 'nl' => [',', '.']][tr_langue()] ?? [',', ' '];
    return number_format($v, 2, $virgule, $milliers);
}

function tr_budget_jour(): array {
    $b = max(0.0, (float) str_replace(',', '.', (string) tr_reglage('budget.jour')));
    $marge = min(0.5, $b * 0.2);
    return ['depense' => round(tr_depense_troop(date('Y-m-d 00:00:00'), true, true) / TR_DOLLARS_PAR_EURO, 2), 'budget' => $b,
        'souple' => round($b * 0.7, 2), 'arret' => round($b - $marge, 2)];
}

/** 0 : dans le budget ; 1 : 70 % atteints (réponses courtes, pas de mission) ; 2 : plafond (plus d'appel jusqu'à minuit). */
function tr_budget_niveau(): int {
    $j = tr_budget_jour();
    if ($j['budget'] <= 0) return 0;
    return $j['depense'] >= $j['arret'] ? 2 : ($j['depense'] >= $j['souple'] ? 1 : 0);
}

/**
 * L'analyse complète et l'audit (29/11/2026, Sam : « un bouton analyse complète et audit, seulement sur demande expresse
 * de ma part ») : son propre plafond (budget.audit, en euros, pris au lancement), hors du plafond du jour ; ses
 * conversations sont du type « expres ». Arrêt au plafond moins une marge (trois sous-agents peuvent finir un appel).
 */
function tr_expres_depense(int $parent): float {
    $t = 0.0;
    foreach (tr_tous("SELECT m.modele, m.conso FROM ai_tro_messages m JOIN ai_tro_missions x ON x.conversation_id = m.conversation_id AND x.client_id = m.client_id
                      WHERE m.client_id = ? AND x.parent_id = ? AND m.role = 'assistant' AND m.conso IS NOT NULL", [tr_client(), $parent]) as $r) {
        $u = json_decode((string) $r['conso'], true);
        if (is_array($u)) $t += tr_cout_conso((string) $r['modele'], $u);
    }
    return round($t / TR_DOLLARS_PAR_EURO, 2);
}

function tr_expres_arret(int $parent): bool {
    $p = json_decode((string) tr_val('SELECT params FROM ai_tro_missions WHERE id = ? AND client_id = ?', [$parent, tr_client()]), true) ?: [];
    $plafond = (float) ($p['plafond'] ?? 0);
    return $plafond > 0 && tr_expres_depense($parent) >= $plafond - min(1.5, $plafond * 0.1);
}

/** Ce que la roue d'un client reçoit (api/credit.php) : son plafond du jour et son budget du mois, jamais en cache.
 *  Rien de la plateforme : ni son solde, ni les dépenses de l'organisation, ni sa clé admin (Tour 1, Important 1). */
function tr_credit_jour(): array {
    return ['jour' => tr_budget_jour(), 'mois' => tr_budget_mois_etat(tr_client())];
}

/** L'état complet du crédit (l'en-tête de ce fichier), à la plateforme : aucune route d'un client ne le sert.
 *  $frais : sans le cache de 15 minutes. */
function tr_credit_etat(bool $frais = false): array {
    $jour = tr_budget_jour();
    $saisi = tr_plateforme_reglage('anthropic.solde', '');   // le solde de la plateforme (client 0), relevé dans la Console
    $le = (string) tr_plateforme_reglage('anthropic.solde_le', '');
    [$cle, $source] = tr_cle_admin();
    $base = ['console' => TR_CREDIT_CONSOLE, 'cle_admin' => $cle !== '', 'cle_admin_source' => $source, 'jour' => $jour,
        'mois' => tr_budget_mois_etat(tr_client())];   // le budget du mois du client (src/conso.php), jamais en cache
    if ($saisi === null || $saisi === '' || $le === '') return $base + ['saisi' => null];
    $cache = json_decode((string) tr_reglage('credit.cache', ''), true);
    $cleCache = md5($saisi . '|' . $le . '|' . ($cle !== '' ? substr(hash('sha256', $cle), 0, 12) : ''));
    if (!$frais && is_array($cache) && ($cache['cle'] ?? '') === $cleCache && (int) ($cache['quand'] ?? 0) > time() - 900) return $base + $cache['etat'];
    $etat = ['saisi' => (float) $saisi, 'saisi_le' => $le, 'erreur' => null];
    try {
        if ($cle !== '') {
            [$dep, $aJour] = tr_depense_organisation($cle, (int) strtotime($le));
            $etat += ['depense' => round($dep, 2), 'source' => 'organisation', 'a_jour' => $aJour];
        } else {
            $etat += ['depense' => round(tr_depense_troop($le), 2), 'source' => 'troop', 'a_jour' => null];
        }
    } catch (Throwable $e) {
        // La clé admin refusée : on retombe sur les dépenses de Troop, et on le dit.
        $etat = ['saisi' => (float) $saisi, 'saisi_le' => $le, 'erreur' => tr_sans_secret($e->getMessage()),
            'depense' => round(tr_depense_troop($le), 2), 'source' => 'troop', 'a_jour' => null];
    }
    $etat['estime'] = round($etat['saisi'] - $etat['depense'], 2);
    $etat['calcule'] = tr_maintenant();
    tr_reglage_ecrire('credit.cache', json_encode(['cle' => $cleCache, 'quand' => time(), 'etat' => $etat]));
    return $base + $etat;
}
