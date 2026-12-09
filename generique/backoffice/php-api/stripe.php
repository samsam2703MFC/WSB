<?php
// ============================================================================
//  stripe.php, encaissement des commandes par Stripe Connect.
//
//  QUI EST QUI. La plateforme (le propriétaire de l'outil) détient le compte
//  Stripe principal et ses clés. La boutique est un COMPTE CONNECTÉ : c'est
//  elle qui vend, qui encaisse et qui apparaît sur le relevé du client
//  (« direct charge »). À chaque paiement, Stripe verse à la plateforme sa
//  commission (application fee), le taux de Platforma, TVA comprise, et
//  le reste à la boutique. Le loyer, lui, reste au décompte mensuel.
//
//  INTÉGRÉ, PAS REDIRIGÉ. Le formulaire de paiement (BLIK, Przelewy24, carte,
//  Apple Pay, Google Pay, ce que le tableau de bord Stripe active) s'affiche
//  DANS la page « Zapłać » de la boutique (Checkout ui_mode embedded_page) ;
//  l'ouverture du compte, ses paiements et ses virements s'affichent DANS la
//  console (Connect embedded components). Le navigateur ne voit jamais que
//  des secrets de session à usage unique ; les clés restent ici.
//
//  CE QUI FAIT FOI. Comme pour tpay avant : jamais le retour navigateur. Une
//  commande ne passe « opłacone » que sur (1) un webhook dont la signature
//  HMAC est vérifiée, ou (2) une session relue CHEZ STRIPE avec la clé
//  secrète, et dans les deux cas le montant, la devise, la commande et le
//  compte connecté sont recomparés. L'idempotence tient à la base (event_key
//  UNIQUE), pas à un test applicatif qui perdrait une course.
//
//  Sans clés, tout est FERMÉ : aucune session n'est créée, aucun webhook n'est
//  accepté, et l'écran Płatności le dit. Pas de mode « on verra ».
//
//  VERSION ÉPINGLÉE. Le serveur parle la version d'API 2026-09-30.endive et
//  la page charge Stripe.js « endive » : les deux moitiés parlent la même
//  langue quel que soit le réglage par défaut du compte (le mode intégré
//  s'appelle `embedded_page` depuis dahlia ; `embedded` n'existe plus).
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/shop.php';

const WSM_STRIPE_API        = 'https://api.stripe.com';
const WSM_STRIPE_VERSION    = '2026-09-30.endive';
const WSM_STRIPE_JS         = 'https://js.stripe.com/endive/stripe.js';
const WSM_STRIPE_CONNECT_JS = 'https://connect-js.stripe.com/v1.0/connect.js';
/** Un webhook signé il y a plus de 5 minutes est refusé (rejeu). */
const WSM_STRIPE_TOLERANCE  = 300;

function wsm_stripe_cfg(): array {
    $c = wsm_config()['stripe'] ?? [];
    $sk = trim((string) ($c['secret_key'] ?? ''));
    return [
        'secret_key'      => $sk,
        'publishable_key' => trim((string) ($c['publishable_key'] ?? '')),
        'webhook_secret'  => trim((string) ($c['webhook_secret'] ?? '')),
        'account'         => trim((string) ($c['account'] ?? '')),
        // Le mode se lit sur la clé : sk_test_… / sk_live_… (rk_ : clé restreinte).
        'test'            => (bool) preg_match('/^(sk|rk)_test_/', $sk),
    ];
}

/** Les clés de la plateforme sont-elles là ? (sans elles, rien ne s'ouvre) */
function wsm_stripe_enabled(): bool {
    $c = wsm_stripe_cfg();
    return $c['secret_key'] !== '' && $c['publishable_key'] !== '';
}

/** Un webhook peut-il être cru ? (secret de signature présent) */
function wsm_stripe_can_verify(): bool {
    return wsm_stripe_cfg()['webhook_secret'] !== '';
}

/** Le compte connecté de la boutique (acct_…), ou ''. */
function wsm_stripe_account(): string {
    $a = wsm_stripe_cfg()['account'];
    return preg_match('/^acct_[A-Za-z0-9]+$/', $a) ? $a : '';
}

/** La boutique peut-elle encaisser ? Clés + compte connecté. */
function wsm_stripe_ready(): bool {
    return wsm_stripe_enabled() && wsm_stripe_account() !== '';
}

/**
 * Appel HTTP vers l'API Stripe (form-encoded). Renvoie [code, corps décodé].
 * $account : l'en-tête Stripe-Account, l'appel agit AU NOM du compte
 * connecté (direct charge). $idem : clé d'idempotence pour une création.
 */
function wsm_stripe_http(string $method, string $path, array $params = [], string $account = '', string $idem = ''): array {
    $c = wsm_stripe_cfg();
    $url = WSM_STRIPE_API . $path;
    $body = $params ? http_build_query($params, '', '&', PHP_QUERY_RFC1738) : '';
    if ($method === 'GET' && $body !== '') { $url .= '?' . $body; $body = ''; }
    $headers = ['Authorization: Bearer ' . $c['secret_key'], 'Stripe-Version: ' . WSM_STRIPE_VERSION,
                'Content-Type: application/x-www-form-urlencoded'];
    if ($account !== '') $headers[] = 'Stripe-Account: ' . $account;
    if ($idem !== '')    $headers[] = 'Idempotency-Key: ' . $idem;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_POSTFIELDS     => $method === 'GET' ? null : $body,
    ]);
    $raw  = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode((string) $raw, true)];
}

/**
 * LE TRANSPORT, REMPLAÇABLE, comme pour tpay, InPost, VIES et le registre MF.
 * Sans lui, aucun test ne pourrait éprouver ce qui compte : une clé de test en
 * production, un compte connecté qui n'a pas fini son ouverture, un webhook
 * qui arrive avant le retour du client.
 */
function wsm_stripe_transport(?callable $set = null): callable {
    static $fn = null;
    if ($set !== null) { $fn = $set; }
    return $fn ?? 'wsm_stripe_http';
}

function wsm_stripe_call(string $method, string $path, array $params = [], string $account = '', string $idem = ''): array {
    return (wsm_stripe_transport())($method, $path, $params, $account, $idem);
}

/** Le message d'erreur de Stripe, en clair, ou le code HTTP. */
function wsm_stripe_err($res, int $code): string {
    $m = is_array($res) ? (string) ($res['error']['message'] ?? '') : '';
    return $m !== '' ? $m : ('HTTP ' . $code);
}

/** L'adresse que Stripe doit appeler (webhook), à coller dans Workbench. */
function wsm_stripe_webhook_url(): string {
    return wsm_api_base_url() . '/shop/stripe/webhook';
}

// ---------------------------------------------------------------------------
//  Le compte connecté de la boutique
// ---------------------------------------------------------------------------

/** Range l'identifiant du compte connecté (réglage non secret). */
function wsm_stripe_account_store(PDO $pdo, string $acct, string $actor = ''): void {
    $now = date('Y-m-d H:i:s');
    $pdo->prepare("DELETE FROM wsm_settings WHERE cle = 'stripe.account'")->execute();
    if ($acct !== '') {
        $pdo->prepare("INSERT INTO wsm_settings (cle, val, secret, updated_at, updated_by) VALUES ('stripe.account', ?, 0, ?, ?)")
            ->execute([$acct, $now, $actor]);
    }
    // La surcouche de la requête en cours : la page qui vient de créer le
    // compte s'en sert tout de suite, sans attendre le prochain démarrage.
    wsm_config_overlay(['stripe' => ['account' => $acct]]);
}

/**
 * Crée le compte connecté de la boutique. La boutique paie ses frais Stripe
 * et Stripe porte le risque des paiements (losses) : c'est le schéma du
 * « direct charge », la boutique est le vendeur aux yeux du client. Elle
 * garde aussi l'accès complet au tableau de bord Stripe.
 *
 * @return array [acct_…|null, erreur|null]
 */
function wsm_stripe_account_create(PDO $pdo, string $email, string $actor = ''): array {
    if (!wsm_stripe_enabled()) return [null, 'Brak kluczy Stripe platformy.'];
    if (wsm_stripe_account() !== '') return [wsm_stripe_account(), null];
    $params = [
        'country' => 'PL',
        'controller' => [
            'fees'             => ['payer' => 'account'],
            'losses'           => ['payments' => 'stripe'],
            'stripe_dashboard' => ['type' => 'full'],
        ],
        'capabilities' => [
            'card_payments' => ['requested' => 'true'],
            'transfers'     => ['requested' => 'true'],
            'blik_payments' => ['requested' => 'true'],
            'p24_payments'  => ['requested' => 'true'],
        ],
        'metadata' => ['sklep' => wsm_brand_name()],
    ];
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) $params['email'] = $email;
    // Idempotence À LA MINUTE : un double clic ne crée pas deux comptes, mais
    // un nouvel essai après correction n'hérite pas d'une erreur que Stripe
    // garderait en mémoire 24 h sous la même clé.
    [$code, $res] = wsm_stripe_call('POST', '/v1/accounts', $params, '',
        'acct-' . hash('sha256', wsm_brand_name() . '|' . $email . '|' . date('YmdHi')));
    $acct = (string) ($res['id'] ?? '');
    if ($code < 200 || $code >= 300 || !preg_match('/^acct_/', $acct)) {
        return [null, 'Stripe odrzucił utworzenie konta: ' . wsm_stripe_err($res, $code)];
    }
    wsm_stripe_account_store($pdo, $acct, $actor);
    return [$acct, null];
}

/** L'état du compte connecté, tel que Stripe le voit. */
function wsm_stripe_account_state(): array {
    $acct = wsm_stripe_account();
    if (!wsm_stripe_enabled() || $acct === '') return ['ok' => false];
    [$code, $res] = wsm_stripe_call('GET', '/v1/accounts/' . rawurlencode($acct));
    if ($code < 200 || $code >= 300 || !is_array($res)) return ['ok' => false, 'error' => wsm_stripe_err($res, $code)];
    return [
        'ok'                => true,
        'charges_enabled'   => !empty($res['charges_enabled']),
        'payouts_enabled'   => !empty($res['payouts_enabled']),
        'details_submitted' => !empty($res['details_submitted']),
        'due'               => array_values((array) ($res['requirements']['currently_due'] ?? [])),
        'name'              => (string) ($res['business_profile']['name'] ?? ($res['settings']['dashboard']['display_name'] ?? '')),
    ];
}

/**
 * Une session de compte pour les composants intégrés de la console :
 * ouverture du compte, paiements (remboursements et litiges compris),
 * virements, bandeau des demandes de Stripe.
 *
 * @return array [client_secret|null, erreur|null]
 */
function wsm_stripe_account_session(): array {
    $acct = wsm_stripe_account();
    if (!wsm_stripe_enabled() || $acct === '') return [null, 'Konto Stripe sklepu nie jest jeszcze utworzone.'];
    [$code, $res] = wsm_stripe_call('POST', '/v1/account_sessions', [
        'account' => $acct,
        'components' => [
            'account_onboarding'  => ['enabled' => 'true'],
            'notification_banner' => ['enabled' => 'true'],
            'payments' => ['enabled' => 'true', 'features' => [
                'refund_management' => 'true', 'dispute_management' => 'true', 'capture_payments' => 'false',
            ]],
            'payouts'  => ['enabled' => 'true'],
        ],
    ]);
    $cs = (string) ($res['client_secret'] ?? '');
    if ($code < 200 || $code >= 300 || $cs === '') return [null, 'Stripe: ' . wsm_stripe_err($res, $code)];
    return [$cs, null];
}

/**
 * « EST-CE QUE L'ENCAISSEMENT MARCHE ? », répondu AVANT le premier client.
 * Trois pannes distinctes, et chacune se dit à part :
 *   · clés absentes ou refusées : personne ne peut payer ;
 *   · compte connecté absent ou pas fini : personne ne peut payer non plus,
 *     et c'est la boutique qui doit agir (écran Płatności) ;
 *   · secret du webhook absent : le client paie, Stripe confirme, la boutique
 *     refuse la confirmation, la commande reste impayée sur de l'argent
 *     encaissé. La panne la plus chère, parce qu'invisible des deux côtés.
 *
 * @return array{0:string,1:string} [état 'ok'|'uwaga'|'zle', phrase polonaise]
 */
function wsm_stripe_diag(): array {
    $c = wsm_stripe_cfg();
    $brak = [];
    if ($c['secret_key'] === '')      $brak[] = 'klucz tajny (sk_…)';
    if ($c['publishable_key'] === '') $brak[] = 'klucz publiczny (pk_…)';
    if ($brak) return ['zle', 'Brak: ' . implode(' i ', $brak) . '. Bez tego klient nie zapłaci.'];
    $tryb = $c['test'] ? 'testowy' : 'produkcyjny';
    if ($c['test'] !== str_starts_with($c['publishable_key'], 'pk_test_')) {
        return ['zle', 'Klucz tajny i publiczny pochodzą z różnych trybów (test / produkcja), to najczęstsza pomyłka.'];
    }
    [$code, $res] = wsm_stripe_call('GET', '/v1/balance');
    if ($code === 401 || $code === 403) return ['zle', 'Stripe odrzucił klucz tajny (' . $code . ').'];
    if ($code < 200 || $code >= 300)   return ['uwaga', 'Stripe odpowiedział ' . $code . ', spróbuj ponownie za chwilę.'];
    if (wsm_stripe_account() === '') {
        return ['uwaga', 'Klucze działają (tryb ' . $tryb . '), ale sklep nie ma jeszcze konta Stripe, załóż je na ekranie Płatności.'];
    }
    $st = wsm_stripe_account_state();
    if (empty($st['ok']))              return ['zle', 'Konto sklepu ' . wsm_stripe_account() . ' nie odpowiada: ' . ($st['error'] ?? '')];
    if (empty($st['charges_enabled'])) return ['uwaga', 'Konto sklepu nie przyjmuje jeszcze płatności, dokończ zakładanie konta na ekranie Płatności.'];
    if (!wsm_stripe_can_verify()) {
        return ['uwaga', 'Płatności działają, ale BRAKUJE sekretu webhooka. Klient zapłaci, a sklep odrzuci potwierdzenie, '
                       . 'zamówienie zostanie jako nieopłacone mimo pobranych pieniędzy.'];
    }
    return ['ok', 'Płatności działają (tryb ' . $tryb . ').' . ($c['test'] ? ' To tryb testowy: prawdziwe pieniądze NIE są pobierane.' : '')];
}

// ---------------------------------------------------------------------------
//  La commission de la plateforme
// ---------------------------------------------------------------------------

/**
 * La commission prélevée par Stripe sur CETTE commande : le taux et la base de
 * Platforma (brut, ou marchandise seule), TVA de la plateforme comprise, le
 * décompte mensuel la reprend ensuite comme « déjà payée ». Sans module
 * Platforma, rien n'est prélevé : on ne prend pas d'argent sur une règle
 * qu'on ne sait pas lire.
 */
function wsm_stripe_fee(PDO $pdo, array $order): int {
    $f = __DIR__ . '/platform.php';
    if (!function_exists('wsm_platform_terms') && is_file($f)) require_once $f;
    if (!function_exists('wsm_platform_terms')) return 0;
    try { $t = wsm_platform_terms($pdo); } catch (Throwable $e) { return 0; }
    $rate = (float) ($t['rate'] ?? 0);
    $vat  = (float) ($t['vat_rate'] ?? 0);
    $base = (($t['basis'] ?? 'brutto') === 'towar') ? (int) $order['items_gross'] : (int) $order['total_gross'];
    if ($rate <= 0 || $base <= 0) return 0;
    $fee = (int) round(round($base * $rate) * (1 + $vat));
    return max(0, min($fee, (int) $order['total_gross']));
}

// ---------------------------------------------------------------------------
//  Recharge Trooper : carte gardée, prélèvement hors session
// ---------------------------------------------------------------------------

/** Une commande de recharge Trooper : toutes ses lignes (au moins une) sont le produit de recharge. */
function wsm_stripe_est_recharge(PDO $pdo, array $order): bool {
    $prod = defined('WSM_AI_PRODUIT_RECHARGE') ? WSM_AI_PRODUIT_RECHARGE : 'tr-recharge';
    try {
        $st = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN product_id = ? THEN 0 ELSE 1 END),0) AS autres FROM wsm_order_items WHERE order_id = ?");
        $st->execute([$prod, (int) $order['id']]);
        $r = $st->fetch();
        return $r && (int) $r['n'] > 0 && (int) $r['autres'] === 0;
    } catch (Throwable $e) { return false; }
}

/** Charge la bibliothèque Trooper (la résolution de l'entreprise d'une recharge y vit, partagée avec le crédit). */
function wsm_stripe_ai(): void {
    if (!function_exists('wsm_ai_recharge_firma') && is_file(__DIR__ . '/agenci.php')) require_once __DIR__ . '/agenci.php';
}

/** Stripe dit-il qu'un client, une carte ou un compte n'existe pas (ou plus) ? */
function wsm_stripe_introuvable($res): bool {
    return is_array($res) && (string) ($res['error']['code'] ?? '') === 'resource_missing';
}

/**
 * Le client Stripe déjà enregistré de l'entreprise de cette recharge, ou ''. Un client enregistré sur un autre
 * compte connecté que l'actuel est ignoré : Stripe ne le connaîtrait pas.
 */
function wsm_stripe_recharge_client(PDO $pdo, array $order): string {
    try {
        wsm_stripe_ai();
        if (!isset($order['source']) || !isset($order['email'])) {   // une commande tout juste créée peut être incomplète : on la relit
            $o = $pdo->prepare("SELECT * FROM wsm_orders WHERE id = ?");
            $o->execute([(int) $order['id']]);
            $order = $o->fetch() ?: $order;
        }
        $id = wsm_ai_recharge_firma($pdo, $order);
        if ($id <= 0) return '';
        $f = wsm_ai_firma($pdo, $id);
        if (!$f || (string) $f['stripe_compte'] !== wsm_stripe_account() || wsm_stripe_account() === '') return '';
        $c = (string) $f['stripe_customer'];
        return preg_match('/^cus_[A-Za-z0-9]+$/', $c) ? $c : '';
    } catch (Throwable $e) { return ''; }
}

/**
 * Garde le client et la carte d'une recharge payée, sur l'entreprise nommée par la commande. $pi est un
 * PaymentIntent AUTHENTIQUE (relu chez Stripe avec la clé secrète, ou reçu par webhook signé) : on
 * recompare compte, commande, montant et devise, comme pour le paiement lui-même.
 */
function wsm_stripe_recharge_carte(PDO $pdo, array $order, array $pi, string $account): bool {
    try {
        if ($account !== wsm_stripe_account() || !wsm_stripe_est_recharge($pdo, $order)) return false;
        wsm_stripe_ai();
        $firma = wsm_ai_recharge_firma($pdo, $order);          // la même résolution que le crédit
        if ($firma <= 0 || (string) ($pi['status'] ?? '') !== 'succeeded') return false;
        if ((string) ($pi['metadata']['order_code'] ?? '') !== (string) $order['code']) return false;
        if (strtolower((string) ($pi['currency'] ?? '')) !== 'pln' || (int) ($pi['amount_received'] ?? ($pi['amount'] ?? -1)) !== (int) $order['total_gross']) return false;
        $cus = $pi['customer'] ?? ''; if (is_array($cus)) $cus = $cus['id'] ?? '';
        $pm  = $pi['payment_method'] ?? ''; if (is_array($pm)) $pm = $pm['id'] ?? '';
        if (!preg_match('/^cus_[A-Za-z0-9]+$/', (string) $cus) || !preg_match('/^pm_[A-Za-z0-9]+$/', (string) $pm)) return false;
        $u = $pdo->prepare("UPDATE wsm_ai_firmy SET stripe_customer = ?, stripe_pm = ?, stripe_compte = ? WHERE id = ? AND donnees <> 'supprimees'
                               AND (stripe_customer <> ? OR stripe_pm <> ? OR stripe_compte <> ?)");
        $u->execute([(string) $cus, (string) $pm, $account, $firma, (string) $cus, (string) $pm, $account]);
        if ($u->rowCount() === 1 && function_exists('wsm_ai_journal')) wsm_ai_journal($pdo, $firma, 'stripe', 'carte_enregistree', 'recharge ' . $order['code']);
        return true;
    } catch (Throwable $e) {
        error_log('[trooper] carte non enregistrée, commande ' . ($order['code'] ?? '?') . ' : ' . $e->getMessage());
        return false;
    }
}

/** Relit chez Stripe le PaymentIntent d'une session payée et garde la carte (recharge seulement). Ne lève jamais. */
function wsm_stripe_recharge_carte_session(PDO $pdo, array $order, array $s, string $account): void {
    try {
        if (!wsm_stripe_est_recharge($pdo, $order)) return;
        $pid = $s['payment_intent'] ?? '';
        if (is_array($pid)) $pid = $pid['id'] ?? '';
        if (!preg_match('/^pi_[A-Za-z0-9_]+$/', (string) $pid)) return;
        [$code, $pi] = wsm_stripe_call('GET', '/v1/payment_intents/' . rawurlencode((string) $pid), [], $account);
        if ($code >= 200 && $code < 300 && is_array($pi)) wsm_stripe_recharge_carte($pdo, $order, $pi, $account);
    } catch (Throwable $e) { error_log('[trooper] relecture du PaymentIntent : ' . $e->getMessage()); }
}

function wsm_stripe_hors_session_params(array $order, string $customer, string $pm, int $fee): array {
    $params = [
        'amount' => (int) $order['total_gross'], 'currency' => 'pln', 'customer' => $customer, 'payment_method' => $pm,
        'off_session' => 'true', 'confirm' => 'true',
        'description' => wsm_brand_name() . ' ' . $order['code'],
        'metadata' => ['order_code' => (string) $order['code'], 'trooper_auto' => '1'],
    ];
    if ($fee > 0) $params['application_fee_amount'] = $fee;
    return $params;
}

/** POST du PaymentIntent hors session, clé d'idempotence dérivée de la commande : un rejeu (moins de 24 h) rend le même PaymentIntent. */
function wsm_stripe_hors_session_appel(array $order, array $params): array {
    try {
        return wsm_stripe_call('POST', '/v1/payment_intents', $params, wsm_stripe_account(), 'pi-' . $order['code']);
    } catch (Throwable $e) { return [0, null]; }
}

/**
 * Un prélèvement hors session est-il EN COURS (ligne non terminale, sans session Checkout) sur cette commande ? Alors la
 * commande ne se paie pas à la main : ce serait un second prélèvement dont rien ne créditerait le solde.
 */
function wsm_stripe_hors_session_en_cours(PDO $pdo, array $order): bool {
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_payments WHERE order_id = ? AND provider = 'stripe' AND status IN ('oczekuje','hs_attente')
                                AND (tr_id = '' OR SUBSTR(tr_id, 1, 3) = 'pi_')");
        $st->execute([(int) $order['id']]);
        return (int) $st->fetchColumn() > 0;
    } catch (Throwable $e) { return false; }
}

/** Le délai au-delà duquel Stripe n'honore plus la clé d'idempotence (24 h), avec une heure de marge. */
const WSM_STRIPE_REPRISE_MAX = 23 * 3600;
/** Délai d'indexation de la recherche Stripe : on ne cherche pas avant. */
const WSM_STRIPE_RECHERCHE_APRES = 120;

/**
 * Interprète la réponse de Stripe pour une tentative hors session et range l'issue sur sa ligne wsm_payments.
 * $dernier : c'est un nouvel essai de l'horloge. Une absence de réponse (transport, 5xx) reste TOUJOURS EN ATTENTE, au premier
 * essai comme au nouvel essai (la carte a pu être débitée : on ne conclut pas à l'échec) ; l'horloge cherche, rejoue la même
 * requête, ou sort à 23 h avec un événement « état inconnu ».
 *
 * @return array ['status' => 'oplacone'|'oczekuje'|'echec', 'payment_intent', 'error']
 */
function wsm_stripe_hors_session_issue(PDO $pdo, array $order, int $rowId, int $code, $res, bool $dernier): array {
    $pi = is_array($res) ? (isset($res['id']) ? $res : (array) ($res['error']['payment_intent'] ?? [])) : [];
    $piId = (string) ($pi['id'] ?? '');
    $statut = (string) ($pi['status'] ?? '');
    $http = $code >= 200 && $code < 300 && $piId !== '';
    $maj = fn(string $st) => $pdo->prepare("UPDATE wsm_payments SET status = ?, tr_id = CASE WHEN ? <> '' THEN ? ELSE tr_id END WHERE id = ?")->execute([$st, $piId, $piId, $rowId]);
    if ($http && $statut === 'succeeded') {
        $maj('oczekuje');
        $r = wsm_stripe_apply_intent($pdo, $pi, wsm_stripe_account(), 'stripe');   // mêmes contrôles que le webhook
        if ($r === 'oplacone') return ['status' => 'oplacone', 'payment_intent' => $piId, 'error' => ''];
        $maj('nieudane');
        return ['status' => 'echec', 'payment_intent' => $piId, 'error' => 'paiement non conforme à la commande (' . $r . ')'];
    }
    if ($http && $statut === 'processing') {
        $maj('oczekuje');
        wsm_order_event($pdo, (int) $order['id'], 'platnosc_utworzona', 'Stripe ' . $piId . ' (en cours)', 'system');
        return ['status' => 'oczekuje', 'payment_intent' => $piId, 'error' => ''];
    }
    if ($piId === '' && ($code === 0 || $code >= 500)) {                  // pas de réponse exploitable de Stripe
        // Dans les 23 h, une absence de réponse n'est JAMAIS concluante, y compris au nouvel essai : la carte a pu être
        // débitée. La ligne reste en attente ; la recherche, le même essai (même clé) et la sortie à 23 h de l'horloge
        // (wsm_stripe_auto_relire) la règlent. $dernier ne change que la trace (un événement par minute serait du bruit).
        $maj('hs_attente');
        if (!$dernier) wsm_order_event($pdo, (int) $order['id'], 'platnosc_utworzona', 'Stripe sans réponse, nouvel essai à l\'horloge', 'system');
        return ['status' => 'oczekuje', 'payment_intent' => '', 'error' => ''];
    }
    if (wsm_stripe_introuvable($res)) {                                   // client ou carte disparus chez Stripe : on les oublie
        wsm_stripe_ai();
        $fid = function_exists('wsm_ai_recharge_firma') ? wsm_ai_recharge_firma($pdo, $order) : 0;
        if ($fid > 0) wsm_ai_carte_oublier($pdo, $fid);
    }
    $err = $http ? ($statut === 'requires_action' ? 'authentification de la carte demandée' : 'statut ' . $statut) : wsm_stripe_err($res, $code);
    $maj('nieudane');
    wsm_order_event($pdo, (int) $order['id'], 'platnosc_blad', 'Stripe ' . $err, 'system');
    return ['status' => 'echec', 'payment_intent' => $piId, 'error' => $err];
}

/**
 * Prélève une recharge automatique SANS le client : PaymentIntent hors session, sur le compte connecté,
 * avec la carte gardée. Une réponse synchrone « succeeded » (réponse authentifiée de l'API, montant, devise
 * et commande recomparés) marque la commande payée ; le webhook signé payment_intent.succeeded, ou la
 * relecture de l'horloge (wsm_stripe_auto_relire), fait de même, sans doublon. Refus ou authentification
 * demandée : « echec ». Pas de réponse : « oczekuje », l'horloge rejoue une fois la même requête.
 *
 * @return array ['status' => 'oplacone'|'oczekuje'|'echec', 'payment_intent', 'error']
 */
function wsm_stripe_paiement_hors_session(PDO $pdo, array $order, string $customer, string $pm): array {
    $total = (int) $order['total_gross'];
    if (!wsm_stripe_ready()) {
        $pdo->prepare("INSERT INTO wsm_payments (order_id, provider, tr_title, amount, currency, status) VALUES (?,?,?,?,?,?)")
            ->execute([$order['id'], 'stripe', $order['code'], $total, 'PLN', 'niedostepne']);
        wsm_order_event($pdo, (int) $order['id'], 'platnosc_niedostepna', 'Stripe nieskonfigurowany', 'system');
        return ['status' => 'echec', 'payment_intent' => '', 'error' => 'Stripe indisponible'];
    }
    $fee = wsm_stripe_fee($pdo, $order);
    // Les paramètres EXACTS de cette tentative sont gardés AVANT l'appel : si la réponse se perd, la reprise
    // renvoie la même requête (même clé, mêmes paramètres), jamais reconstruite avec la carte du moment.
    wsm_order_event($pdo, (int) $order['id'], 'trooper_hs_params', json_encode(['t' => time(), 'c' => $customer, 'p' => $pm, 'f' => $fee]), 'system');
    [$code, $res] = wsm_stripe_hors_session_appel($order, wsm_stripe_hors_session_params($order, $customer, $pm, $fee));
    $pdo->prepare("INSERT INTO wsm_payments (order_id, provider, tr_id, tr_title, amount, currency, status, app_fee) VALUES (?,?,?,?,?,?,?,?)")
        ->execute([$order['id'], 'stripe', '', $order['code'], $total, 'PLN', 'oczekuje', $fee]);
    return wsm_stripe_hors_session_issue($pdo, $order, (int) $pdo->lastInsertId(), $code, $res, false);
}

/** Sort une ligne de paiement du lot à relire (statut terminal) et le dit sur la commande : elle ne bloque plus les suivantes. */
function wsm_stripe_auto_terminer(PDO $pdo, int $rowId, array $order, string $statut, string $evenement, string $detail): void {
    $pdo->prepare("UPDATE wsm_payments SET status = ? WHERE id = ?")->execute([$statut, $rowId]);
    wsm_order_event($pdo, (int) $order['id'], $evenement, $detail, 'trooper');
    error_log('[trooper] recharge automatique ' . $order['code'] . ' : ' . $detail);
}

/**
 * Ce qu'un PaymentIntent authentique dit d'une recharge automatique en attente : « succeeded » est appliqué avec
 * les contrôles du webhook (crédit une fois) ; « requires_payment_method », « canceled », « requires_action » au-delà de
 * 2 minutes : échec ; « processing » : null (on attend).
 */
function wsm_stripe_auto_pi_traiter(PDO $pdo, array $pi, array $order, array $firma, int $rowId, int $now): ?array {
    $statut = (string) ($pi['status'] ?? '');
    if ($statut === 'succeeded') {
        $pdo->prepare("UPDATE wsm_payments SET tr_id = ? WHERE id = ?")->execute([(string) ($pi['id'] ?? ''), $rowId]);
        $ok = wsm_stripe_apply_intent($pdo, $pi, wsm_stripe_account(), 'stripe') === 'oplacone';
        if (!$ok) $pdo->prepare("UPDATE wsm_payments SET status = 'nieudane' WHERE id = ?")->execute([$rowId]);
        return ['status' => $ok ? 'oplacone' : 'echec', 'error' => 'paiement non conforme à la commande'];
    }
    if (in_array($statut, ['requires_payment_method', 'canceled', 'requires_action'], true)) {
        $depuis = !empty($firma['solde_auto_at']) ? (int) strtotime($firma['solde_auto_at'] . ' UTC') : 0;
        if ($now - $depuis < 120) return null;
        $pdo->prepare("UPDATE wsm_payments SET status = 'nieudane', tr_id = ? WHERE id = ?")->execute([(string) ($pi['id'] ?? ''), $rowId]);
        return ['status' => 'echec', 'error' => 'statut ' . $statut];
    }
    return null;
}

/**
 * Relecture de l'horloge, qui ne dépend pas du webhook : les recharges automatiques restées en attente.
 *  - PaymentIntent connu (« processing » à la réponse) : relu chez Stripe, voir wsm_stripe_auto_pi_traiter.
 *  - Requête sans réponse (état inconnu) : après 2 minutes, RECHERCHE chez Stripe un PaymentIntent portant le code de la
 *    commande ; trouvé, on l'adopte. Introuvable et moins de 23 h : UN nouvel essai, mêmes paramètres et même clé
 *    d'idempotence que le premier (Stripe rend alors le PaymentIntent d'origine ou le crée une fois). Introuvable à
 *    23 h ou plus : plus aucun POST (la clé n'est plus honorée, ce serait un second prélèvement), échec, événement pour le personnel.
 *  - Ligne qui ne se résoudra jamais (PaymentIntent inconnu de Stripe, entreprise disparue) : statut terminal et événement.
 *
 * @return int nombre de recharges réglées ou échouées
 */
function wsm_stripe_auto_relire(PDO $pdo, ?int $now = null): int {
    $now = $now ?? time();
    if (!wsm_stripe_ready()) return 0;
    wsm_stripe_ai();
    // Une recharge automatique dont les paramètres ont été gardés avant l'appel (trooper_hs_params) mais qui n'a AUCUNE ligne
    // de paiement : l'écriture de la ligne a échoué après l'appel (la carte a pu être débitée). On lui rend une ligne
    // « hs_attente » : la recherche chez Stripe, puis la reprise, la règlent comme tout état inconnu.
    try {
        $orph = $pdo->query("SELECT o.id, o.total_gross, o.code FROM wsm_orders o
                              WHERE o.source LIKE 'trooper-recharge-%' AND o.payment_status NOT IN ('oplacone','nieudane')
                                AND EXISTS (SELECT 1 FROM wsm_order_events e WHERE e.order_id = o.id AND e.event = 'trooper_hs_params')
                                AND NOT EXISTS (SELECT 1 FROM wsm_payments p WHERE p.order_id = o.id AND p.provider = 'stripe')
                              ORDER BY o.id LIMIT 50");
        foreach ($orph->fetchAll() ?: [] as $o) {
            $pdo->prepare("INSERT INTO wsm_payments (order_id, provider, tr_id, tr_title, amount, currency, status) VALUES (?,?,?,?,?,?,?)")
                ->execute([(int) $o['id'], 'stripe', '', $o['code'], (int) $o['total_gross'], 'PLN', 'hs_attente']);
            wsm_order_event($pdo, (int) $o['id'], 'platnosc_utworzona', 'Prélèvement sans ligne de paiement : relu par la recherche chez Stripe', 'system');
        }
    } catch (Throwable $e) { error_log('[trooper] recharges sans ligne de paiement : ' . $e->getMessage()); }
    $st = $pdo->query("SELECT p.id AS pid, p.tr_id, p.status AS pstatus, o.id AS oid FROM wsm_payments p JOIN wsm_orders o ON o.id = p.order_id
                        WHERE p.provider = 'stripe' AND o.payment_status <> 'oplacone' AND o.source LIKE 'trooper-recharge-%'
                          AND ((p.status = 'oczekuje' AND SUBSTR(p.tr_id, 1, 3) = 'pi_') OR p.status = 'hs_attente')
                        ORDER BY p.id LIMIT 50");
    $n = 0;
    foreach ($st->fetchAll() ?: [] as $row) {
        try {
            $o = $pdo->prepare("SELECT * FROM wsm_orders WHERE id = ?");
            $o->execute([(int) $row['oid']]);
            $order = $o->fetch();
            if (!$order) continue;
            $fid = wsm_ai_recharge_firma($pdo, $order);
            $firma = $fid > 0 ? wsm_ai_firma($pdo, $fid) : null;
            if (!$firma) { wsm_stripe_auto_terminer($pdo, (int) $row['pid'], $order, 'orpheline', 'trooper_recharge_auto_orpheline', 'entreprise introuvable : relecture abandonnée'); continue; }
            $rowId = (int) $row['pid'];
            $r = null;
            if ($row['pstatus'] === 'hs_attente') {
                $ev = $pdo->prepare("SELECT detail FROM wsm_order_events WHERE order_id = ? AND event = 'trooper_hs_params' ORDER BY id LIMIT 1");
                $ev->execute([(int) $order['id']]);
                $prm = json_decode((string) ($ev->fetchColumn() ?: ''), true);
                $age = $now - (int) ($prm['t'] ?? 0);
                if ($age < WSM_STRIPE_RECHERCHE_APRES && $prm) continue;
                [$cs, $rs] = wsm_stripe_call('GET', '/v1/payment_intents/search', ['query' => "metadata['order_code']:'" . $order['code'] . "'", 'limit' => 1], wsm_stripe_account());
                $trouve = ($cs >= 200 && $cs < 300 && is_array($rs)) ? ($rs['data'][0] ?? null) : false;
                if (is_array($trouve) && (string) ($trouve['id'] ?? '') !== '') {
                    $r = wsm_stripe_auto_pi_traiter($pdo, $trouve, $order, $firma, $rowId, $now);
                    if ($r === null) $pdo->prepare("UPDATE wsm_payments SET status = 'oczekuje', tr_id = ? WHERE id = ?")->execute([(string) $trouve['id'], $rowId]);   // « processing » : désormais relu par son id
                } elseif ($trouve === false) {
                    continue;                                          // recherche indisponible : au prochain tour
                } elseif (!$prm || $age >= WSM_STRIPE_REPRISE_MAX) {
                    // Aucun PaymentIntent trouvé et la clé d'idempotence n'est plus sûre : on ne renvoie RIEN.
                    wsm_stripe_auto_terminer($pdo, $rowId, $order, 'nieudane', 'trooper_recharge_etat_inconnu', 'état du prélèvement inconnu (aucune réponse de Stripe, aucun PaymentIntent trouvé) : à vérifier chez Stripe');
                    $r = ['status' => 'echec', 'error' => 'état du prélèvement inconnu, à vérifier chez Stripe'];
                } else {
                    $params = wsm_stripe_hors_session_params($order, (string) $prm['c'], (string) $prm['p'], (int) $prm['f']);   // ceux de la première tentative
                    [$code, $res] = wsm_stripe_hors_session_appel($order, $params);
                    $r = wsm_stripe_hors_session_issue($pdo, $order, $rowId, $code, $res, true);
                }
            } else {
                [$code, $pi] = wsm_stripe_call('GET', '/v1/payment_intents/' . rawurlencode((string) $row['tr_id']), [], wsm_stripe_account());
                if ($code === 404 || wsm_stripe_introuvable($pi)) {
                    wsm_stripe_auto_terminer($pdo, $rowId, $order, 'introuvable', 'trooper_recharge_auto_introuvable', 'PaymentIntent ' . $row['tr_id'] . ' inconnu de Stripe : relecture abandonnée');
                    continue;
                }
                if ($code < 200 || $code >= 300 || !is_array($pi)) continue;
                $r = wsm_stripe_auto_pi_traiter($pdo, $pi, $order, $firma, $rowId, $now);
            }
            if ($r === null) continue;
            if ($r['status'] === 'echec') wsm_ai_solde_auto_echec($pdo, $firma, $order, (string) ($r['error'] ?? ''));
            if ($r['status'] !== 'oczekuje') $n++;
        } catch (Throwable $e) { error_log('[trooper] relecture de la recharge automatique : ' . $e->getMessage()); }
    }
    return $n;
}

/**
 * Un SECOND paiement confirmé sur une recharge déjà payée (deux onglets, deux sessions Checkout) : l'argent est entré
 * et rien ne le crédite (la commande ne passe payée qu'une fois, le crédit non plus). On ne le laisse pas muet : un
 * événement de commande pour le personnel (à rembourser) et une ligne d'error_log. $trId : la session ou le PaymentIntent
 * relu ; la ligne de paiement qui le porte n'est pas encore « oplacone » (un rejeu du premier paiement ne déclenche rien).
 */
function wsm_stripe_double_paiement(PDO $pdo, array $order, string $trId, string $source): void {
    try {
        if ($trId === '' || (string) $order['payment_status'] !== 'oplacone' || !wsm_stripe_est_recharge($pdo, $order)) return;
        $st = $pdo->prepare("SELECT status FROM wsm_payments WHERE provider = 'stripe' AND order_id = ? AND tr_id = ? LIMIT 1");
        $st->execute([(int) $order['id'], $trId]);
        $statut = $st->fetchColumn();
        if ($statut === false || $statut === 'oplacone') return;
        wsm_order_event($pdo, (int) $order['id'], 'trooper_double_paiement',
            'Stripe ' . $trId . ' payé alors que la commande était déjà payée : rien n\'est crédité, à REMBOURSER chez Stripe', $source);
        error_log('[trooper] double paiement, commande ' . $order['code'] . ' : ' . $trId . ' à rembourser');
    } catch (Throwable $e) { error_log('[trooper] double paiement : ' . $e->getMessage()); }
}

/**
 * Applique à une commande de RECHARGE ce qu'un PaymentIntent AUTHENTIQUE dit de lui (réponse de l'API ou
 * webhook signé) : compte, devise, montant recomparés. Les autres commandes ne passent pas par ici
 * (leur session Checkout fait foi). Idempotent : la commande ne passe payée qu'une fois.
 */
function wsm_stripe_apply_intent(PDO $pdo, array $pi, string $account, string $source): string {
    $code = (string) ($pi['metadata']['order_code'] ?? '');
    if ($code === '') return 'brak_zamowienia';
    $st = $pdo->prepare("SELECT * FROM wsm_orders WHERE code = ?");
    $st->execute([$code]);
    $order = $st->fetch();
    if (!$order) return 'brak_zamowienia';
    if (!wsm_stripe_est_recharge($pdo, $order)) return 'ignore';
    if ($account !== wsm_stripe_account()) {
        wsm_order_event($pdo, (int) $order['id'], 'platnosc_obce_konto', $account, $source);
        return 'obce_konto';
    }
    $montant = (int) ($pi['amount_received'] ?? ($pi['amount'] ?? -1));
    $cur = strtolower((string) ($pi['currency'] ?? ''));
    if ($cur !== 'pln' || $montant !== (int) $order['total_gross']) {
        wsm_order_event($pdo, (int) $order['id'], 'platnosc_kwota_niezgodna',
            wsm_money(max(0, $montant)) . ' ' . strtoupper($cur) . ' ≠ ' . wsm_money((int) $order['total_gross']), $source);
        return 'kwota';
    }
    if ((string) ($pi['status'] ?? '') !== 'succeeded') return 'oczekuje';
    $pid = (string) ($pi['id'] ?? '');
    // Le PaymentIntent d'une session Checkout n'a pas sa ligne (celle-ci porte la session) : seul un prélèvement automatique est suivi ici.
    if ((string) ($pi['metadata']['trooper_auto'] ?? '') === '1') wsm_stripe_double_paiement($pdo, $order, $pid, $source);
    if ($pid !== '') $pdo->prepare("UPDATE wsm_payments SET status = 'oplacone' WHERE provider = 'stripe' AND tr_id = ?")->execute([$pid]);
    wsm_order_mark_paid($pdo, (int) $order['id'], 'stripe');
    wsm_stripe_recharge_carte($pdo, $order, $pi, $account);
    return 'oplacone';
}

/**
 * Un PaymentIntent de recharge AUTOMATIQUE échoué (webhook signé) : on éteint l'option et on prévient.
 * Un échec dans une session Checkout (paiement à la main) n'y touche pas : le client peut réessayer.
 */
function wsm_stripe_intent_echoue(PDO $pdo, array $pi, string $account, string $source): string {
    $code = (string) ($pi['metadata']['order_code'] ?? '');
    if ($code === '' || (string) ($pi['metadata']['trooper_auto'] ?? '') !== '1') return 'ignore';
    $st = $pdo->prepare("SELECT * FROM wsm_orders WHERE code = ?");
    $st->execute([$code]);
    $order = $st->fetch();
    if (!$order || !wsm_stripe_est_recharge($pdo, $order)) return 'ignore';
    if ($account !== wsm_stripe_account()) {
        wsm_order_event($pdo, (int) $order['id'], 'platnosc_obce_konto', $account, $source);
        return 'obce_konto';
    }
    if ((int) ($pi['amount'] ?? -1) !== (int) $order['total_gross'] || (string) $order['payment_status'] === 'oplacone') return 'ignore';
    $ai = __DIR__ . '/agenci.php';
    if (!function_exists('wsm_ai_solde_auto_echec') && is_file($ai)) require_once $ai;
    wsm_stripe_ai();
    $fid = function_exists('wsm_ai_recharge_firma') ? wsm_ai_recharge_firma($pdo, $order) : 0;
    $firma = $fid > 0 ? wsm_ai_firma($pdo, $fid) : null;
    if (!$firma) return 'ignore';
    wsm_ai_solde_auto_echec($pdo, $firma, $order, (string) ($pi['last_payment_error']['message'] ?? ($pi['last_payment_error']['code'] ?? 'paiement refusé')));
    return 'echec';
}

// ---------------------------------------------------------------------------
//  La session de paiement (intégrée dans la page « Zapłać »)
// ---------------------------------------------------------------------------

/**
 * Ouvre une session Checkout INTÉGRÉE pour une commande, au nom du compte
 * connecté, et enregistre la tentative. Une seule ligne, au montant exact de
 * la commande : les remises (paliers, code) sont déjà dedans, et Stripe ne
 * doit jamais recalculer un total que la facture affirme autrement.
 *
 * @return array ['status', 'client_secret', 'session_id', 'error']
 */
function wsm_stripe_checkout(PDO $pdo, array $order, string $returnUrl): array {
    $total = (int) $order['total_gross'];
    if (!wsm_stripe_ready()) {
        $pdo->prepare("INSERT INTO wsm_payments (order_id, provider, tr_title, amount, currency, status) VALUES (?,?,?,?,?,?)")
            ->execute([$order['id'], 'stripe', $order['code'], $total, 'PLN', 'niedostepne']);
        wsm_order_event($pdo, (int) $order['id'], 'platnosc_niedostepna', 'Stripe nieskonfigurowany', 'system');
        return ['status' => 'niedostepne', 'client_secret' => '', 'session_id' => '', 'error' => ''];
    }
    if (wsm_stripe_hors_session_en_cours($pdo, $order)) {   // déjà en cours de paiement : aucune session ne s'ouvre
        return ['status' => 'en_cours', 'client_secret' => '', 'session_id' => '', 'error' => ''];
    }
    $fee = wsm_stripe_fee($pdo, $order);
    $n = 0;
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_order_items WHERE order_id = ?");
        $st->execute([(int) $order['id']]);
        $n = (int) $st->fetchColumn();
    } catch (Throwable $e) {}
    $lang = (string) ($order['lang'] ?? 'pl');
    $params = [
        'ui_mode'    => 'embedded_page',
        'mode'       => 'payment',
        'return_url' => $returnUrl,
        'client_reference_id' => (string) $order['code'],
        'locale'     => $lang === 'en' ? 'en' : ($lang === 'pl' ? 'pl' : 'auto'),
        'line_items' => [[
            'quantity'   => 1,
            'price_data' => [
                'currency'     => 'pln',
                'unit_amount'  => $total,
                'product_data' => [
                    'name'        => wsm_brand_name() . ', ' . $order['code'],
                    'description' => ($n > 0 ? $n . ' poz. · ' : '') . 'z dostawą, VAT wliczony',
                ],
            ],
        ]],
        'metadata' => ['order_code' => (string) $order['code']],
        'payment_intent_data' => [
            'description' => wsm_brand_name() . ' ' . $order['code'],
            'metadata'    => ['order_code' => (string) $order['code']],
        ],
    ];
    if (filter_var((string) ($order['email'] ?? ''), FILTER_VALIDATE_EMAIL)) $params['customer_email'] = (string) $order['email'];
    // Une recharge Trooper garde la carte (sur le compte connecté) pour la recharge automatique. Seulement elle :
    // les commandes de la boutique gardent exactement leurs paramètres.
    if (wsm_stripe_est_recharge($pdo, $order)) {
        $params['payment_intent_data']['setup_future_usage'] = 'off_session';
        $cus = wsm_stripe_recharge_client($pdo, $order);
        if ($cus !== '') { $params['customer'] = $cus; unset($params['customer_email']); }   // Stripe refuse les deux ensemble
        else $params['customer_creation'] = 'always';
    }
    if ($fee > 0) $params['payment_intent_data']['application_fee_amount'] = $fee;

    [$code, $res] = wsm_stripe_call('POST', '/v1/checkout/sessions', $params, wsm_stripe_account(),
        'cs-' . $order['code'] . '-' . bin2hex(random_bytes(6)));
    if (isset($params['customer']) && wsm_stripe_introuvable($res)) {
        // Le client enregistré n'existe plus chez Stripe : on l'oublie et on rouvre la session avec un nouveau client.
        wsm_stripe_ai();
        $fid = function_exists('wsm_ai_recharge_firma') ? wsm_ai_recharge_firma($pdo, $order) : 0;
        if ($fid > 0) wsm_ai_carte_oublier($pdo, $fid);
        unset($params['customer']);
        if (filter_var((string) ($order['email'] ?? ''), FILTER_VALIDATE_EMAIL)) $params['customer_email'] = (string) $order['email'];
        $params['customer_creation'] = 'always';
        [$code, $res] = wsm_stripe_call('POST', '/v1/checkout/sessions', $params, wsm_stripe_account(),
            'cs-' . $order['code'] . '-' . bin2hex(random_bytes(6)));
    }
    if (($code < 200 || $code >= 300) && wsm_stripe_est_recharge($pdo, $order)
        && (isset($params['customer']) || isset($params['customer_creation']) || isset($params['payment_intent_data']['setup_future_usage']))) {
        // Les paramètres « garder la carte » ne doivent JAMAIS empêcher une recharge à la main : un seul nouvel essai
        // avec le Checkout simple de la boutique (sans client, sans création de client, sans carte gardée).
        $raison = wsm_stripe_err($res, $code);
        unset($params['customer'], $params['customer_creation'], $params['payment_intent_data']['setup_future_usage']);
        if (filter_var((string) ($order['email'] ?? ''), FILTER_VALIDATE_EMAIL)) $params['customer_email'] = (string) $order['email'];
        wsm_order_event($pdo, (int) $order['id'], 'trooper_checkout_simple', 'Stripe a refusé les paramètres carte gardée (' . $raison . ') : paiement ouvert sans enregistrer la carte', 'system');
        error_log('[trooper] recharge ' . $order['code'] . ' : Checkout sans carte gardée (' . $raison . ')');
        [$code, $res] = wsm_stripe_call('POST', '/v1/checkout/sessions', $params, wsm_stripe_account(),
            'cs-' . $order['code'] . '-' . bin2hex(random_bytes(6)));
    }
    $sid = (string) ($res['id'] ?? '');
    $cs  = (string) ($res['client_secret'] ?? '');
    $ok  = $code >= 200 && $code < 300 && $sid !== '' && $cs !== '';
    $pdo->prepare("INSERT INTO wsm_payments (order_id, provider, tr_id, tr_title, amount, currency, status, app_fee)
                   VALUES (?,?,?,?,?,?,?,?)")
        ->execute([$order['id'], 'stripe', $sid, $order['code'], $total, 'PLN', $ok ? 'oczekuje' : 'blad_utworzenia', $fee]);
    wsm_order_event($pdo, (int) $order['id'], $ok ? 'platnosc_utworzona' : 'platnosc_blad',
        'Stripe ' . ($ok ? $sid : wsm_stripe_err($res, $code)), 'system');
    return ['status' => $ok ? 'oczekuje' : 'blad_utworzenia', 'client_secret' => $ok ? $cs : '',
            'session_id' => $sid, 'error' => $ok ? '' : wsm_stripe_err($res, $code)];
}

/**
 * Applique à la commande ce qu'une session Stripe AUTHENTIQUE dit d'elle (lue
 * chez Stripe ou reçue par webhook signé). Recompare tout : la commande, le
 * compte connecté, la devise, le montant. Renvoie un mot d'état.
 */
function wsm_stripe_apply_session(PDO $pdo, array $s, string $account, string $source): string {
    $code = (string) ($s['client_reference_id'] ?? ($s['metadata']['order_code'] ?? ''));
    if ($code === '') return 'brak_zamowienia';
    $st = $pdo->prepare("SELECT * FROM wsm_orders WHERE code = ?");
    $st->execute([$code]);
    $order = $st->fetch();
    if (!$order) return 'brak_zamowienia';
    if ($account !== wsm_stripe_account()) {
        wsm_order_event($pdo, (int) $order['id'], 'platnosc_obce_konto', $account, $source);
        return 'obce_konto';
    }
    $paidAmount = (int) ($s['amount_total'] ?? -1);
    $cur = strtolower((string) ($s['currency'] ?? ''));
    if ($cur !== 'pln' || $paidAmount !== (int) $order['total_gross']) {
        wsm_order_event($pdo, (int) $order['id'], 'platnosc_kwota_niezgodna',
            wsm_money(max(0, $paidAmount)) . ' ' . strtoupper($cur) . ' ≠ ' . wsm_money((int) $order['total_gross']), $source);
        return 'kwota';
    }
    $sid = (string) ($s['id'] ?? '');
    $status = (string) ($s['payment_status'] ?? '');
    if ($status === 'paid' || $status === 'no_payment_required') {
        wsm_stripe_double_paiement($pdo, $order, $sid, $source);
        if ($sid !== '') {
            $pdo->prepare("UPDATE wsm_payments SET status = 'oplacone' WHERE provider = 'stripe' AND tr_id = ?")
                ->execute([$sid]);
        }
        wsm_order_mark_paid($pdo, (int) $order['id'], 'stripe');
        wsm_stripe_recharge_carte_session($pdo, $order, $s, $account);
        return 'oplacone';
    }
    return 'oczekuje';
}

/**
 * Relit une session CHEZ STRIPE (clé secrète), pour la page de retour, qui
 * n'attend pas le webhook pour dire « payé ». Le navigateur ne donne qu'un
 * identifiant ; tout le reste vient de Stripe et se recompare.
 */
function wsm_stripe_session_sync(PDO $pdo, array $order, string $sessionId): string {
    if (!wsm_stripe_ready() || !preg_match('/^cs_[A-Za-z0-9_]+$/', $sessionId)) return 'nieznana';
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_payments WHERE order_id = ? AND provider = 'stripe' AND tr_id = ?");
    $st->execute([(int) $order['id'], $sessionId]);
    if (!(int) $st->fetchColumn()) return 'nieznana';         // une session qui n'est pas celle de cette commande
    [$code, $res] = wsm_stripe_call('GET', '/v1/checkout/sessions/' . rawurlencode($sessionId), [], wsm_stripe_account());
    if ($code < 200 || $code >= 300 || !is_array($res)) return 'blad';
    if (($res['client_reference_id'] ?? '') !== $order['code']) return 'nieznana';
    if (($res['status'] ?? '') === 'open') return 'otwarta';
    return wsm_stripe_apply_session($pdo, $res, wsm_stripe_account(), 'stripe');
}

// ---------------------------------------------------------------------------
//  Le webhook
// ---------------------------------------------------------------------------

/**
 * L'en-tête Stripe-Signature : « t=1730000000,v1=hex[,v1=hex] ».
 * HMAC-SHA256( secret, t . '.' . corps brut ), comparé avec hash_equals, et
 * pas plus vieux que la tolérance, sinon un webhook capté se rejouerait.
 */
function wsm_stripe_signature_ok(string $raw, string $header, ?int $now = null): bool {
    $secret = wsm_stripe_cfg()['webhook_secret'];
    if ($secret === '' || $header === '') return false;             // fail-closed
    $t = 0; $sigs = [];
    foreach (explode(',', $header) as $part) {
        [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($k === 't' && ctype_digit($v)) $t = (int) $v;
        if ($k === 'v1' && $v !== '') $sigs[] = strtolower($v);
    }
    if ($t <= 0 || !$sigs) return false;
    if (abs(($now ?? time()) - $t) > WSM_STRIPE_TOLERANCE) return false;
    $expected = hash_hmac('sha256', $t . '.' . $raw, $secret);
    foreach ($sigs as $s) if (hash_equals($expected, $s)) return true;
    return false;
}

/**
 * Traite un webhook Stripe (événements des comptes connectés). Renvoie
 * [corps de réponse, code HTTP]. Stripe réémet tant qu'il ne reçoit pas 2xx.
 */
function wsm_stripe_webhook(PDO $pdo, string $raw, string $sigHeader, ?int $now = null): array {
    if (!wsm_stripe_can_verify()) return ['webhook not configured', 503];
    $ev = json_decode($raw, true);
    $evId = is_array($ev) ? (string) ($ev['id'] ?? '') : '';
    $type = is_array($ev) ? (string) ($ev['type'] ?? '') : '';
    $insert = $pdo->prepare("INSERT INTO wsm_payment_events (provider, event_key, status, amount, signature_ok, raw)
                             VALUES (?,?,?,?,?,?)");
    // La signature AVANT tout. Un webhook non signé est archivé sous une clé
    // qui ne peut entrer en collision avec rien : s'il occupait la clé de
    // l'événement authentique, il suffirait de connaître un evt_… pour
    // empêcher une commande d'être encaissée.
    if (!wsm_stripe_signature_ok($raw, $sigHeader, $now) || $evId === '') {
        $insert->execute(['stripe', 'rej:' . bin2hex(random_bytes(12)), substr($type, 0, 24), 0, 0, mb_substr($raw, 0, 4000)]);
        return ['bad signature', 400];
    }
    $obj = (array) ($ev['data']['object'] ?? []);
    try {
        $insert->execute(['stripe', 'stripe:' . $evId, substr($type, 0, 24), (int) ($obj['amount_total'] ?? ($obj['amount'] ?? 0)), 1, mb_substr($raw, 0, 4000)]);
    } catch (Throwable $e) {
        return ['duplicate', 200];                                   // déjà traité : on acquitte sans rejouer
    }
    $account = (string) ($ev['account'] ?? '');
    switch ($type) {
        case 'checkout.session.completed':
        case 'checkout.session.async_payment_succeeded':
            $r = wsm_stripe_apply_session($pdo, $obj, $account, 'stripe');
            if (in_array($r, ['kwota', 'obce_konto'], true)) return [$r, 409];
            return [$r, 200];
        case 'payment_intent.succeeded':
            $r = wsm_stripe_apply_intent($pdo, $obj, $account, 'stripe');
            if (in_array($r, ['kwota', 'obce_konto'], true)) return [$r, 409];
            return [$r, 200];
        case 'payment_intent.payment_failed':
            return [wsm_stripe_intent_echoue($pdo, $obj, $account, 'stripe'), 200];
        case 'checkout.session.async_payment_failed':
            $code = (string) ($obj['client_reference_id'] ?? '');
            if ($code !== '' && $account === wsm_stripe_account()) {
                $st = $pdo->prepare("SELECT id FROM wsm_orders WHERE code = ?");
                $st->execute([$code]);
                $oid = (int) $st->fetchColumn();
                if ($oid) {
                    $pdo->prepare("UPDATE wsm_orders SET payment_status = 'nieudane' WHERE id = ? AND payment_status <> 'oplacone'")->execute([$oid]);
                    wsm_order_event($pdo, $oid, 'platnosc_nieudana', 'Stripe', 'stripe');
                }
            }
            return ['failed noted', 200];
        default:
            return ['ignored', 200];
    }
}
