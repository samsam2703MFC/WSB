<?php
// ============================================================================
//  agenci_solde.php, le SOLDE prépayé d'une entreprise (Trooper).
//
//  Au-delà des crédits du mois, une tâche peut se payer sur un solde rechargé.
//  Il est tenu en grosze (entier), en złotys, TTC : un GRAND LIVRE, une ligne
//  par mouvement, montant signé (un débit est négatif). Le solde est la somme.
//  La référence d'un mouvement (paiement Stripe, tâche…) ne passe qu'une fois,
//  garantie par un index UNIQUE. Le grand livre survit à la purge, comme
//  wsm_ai_conso : sans libellé ni auteur, donc sans donnée personnelle.
//
//  Chargé par agenci.php (qui fournit wsm_ai_param, wsm_ai_maintenant).
// ============================================================================
declare(strict_types=1);

const WSM_AI_SOLDE_TYPES = ['recharge', 'debit', 'ajustement', 'remboursement'];

/** Crée la table et les colonnes du solde sur une base d'avant (idempotent). */
function wsm_ai_solde_colonnes(PDO $pdo): void {
    if (!wsm_table_exists($pdo, 'wsm_ai_solde')) wsm_apply_schema($pdo);
    wsm_ensure_columns($pdo, 'wsm_ai_firmy', [
        'solde_auto'         => ['TINYINT(1) NOT NULL DEFAULT 0',   'INTEGER NOT NULL DEFAULT 0'],
        'solde_auto_seuil'   => ['INT UNSIGNED NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
        'solde_auto_montant' => ['INT UNSIGNED NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
        'stripe_customer'    => ["VARCHAR(64) NOT NULL DEFAULT ''", "TEXT NOT NULL DEFAULT ''"],
        'stripe_pm'          => ["VARCHAR(64) NOT NULL DEFAULT ''", "TEXT NOT NULL DEFAULT ''"],
        'solde_alerte_at'    => ['DATETIME NULL', 'TEXT NULL'],
        'solde_auto_at'      => ['DATETIME NULL', 'TEXT NULL'],
    ]);
    wsm_ensure_columns($pdo, 'wsm_ai_taches', [
        'solde_reserve'      => ['INT UNSIGNED NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
    ]);
}

/** Le solde de l'entreprise, en grosze : la somme de son grand livre. */
function wsm_ai_solde(PDO $pdo, int $firmaId): int {
    $st = $pdo->prepare("SELECT COALESCE(SUM(montant),0) FROM wsm_ai_solde WHERE firma_id = ?");
    $st->execute([$firmaId]);
    return (int) $st->fetchColumn();
}

/** Ce que les tâches en cours ont déjà mis de côté sur le solde, en grosze. */
function wsm_ai_solde_reserve(PDO $pdo, int $firmaId): int {
    $st = $pdo->prepare("SELECT COALESCE(SUM(solde_reserve),0) FROM wsm_ai_taches WHERE firma_id = ? AND statut = 'en_cours'");
    $st->execute([$firmaId]);
    return (int) $st->fetchColumn();
}

/** Ce qu'une nouvelle tâche peut encore dépenser : solde moins réservé, jamais négatif. */
function wsm_ai_solde_disponible(PDO $pdo, int $firmaId): int {
    return max(0, wsm_ai_solde($pdo, $firmaId) - wsm_ai_solde_reserve($pdo, $firmaId));
}

/**
 * Écrit un mouvement. FALSE, sans exception, si la référence existe déjà (un
 * événement rejoué ne double rien) ou si le type est inconnu.
 */
function wsm_ai_solde_mouvement(PDO $pdo, int $firmaId, string $type, int $montant, string $ref, string $libelle, string $par): bool {
    if (!in_array($type, WSM_AI_SOLDE_TYPES, true) || $ref === '') return false;
    try {
        $pdo->prepare("INSERT INTO wsm_ai_solde (firma_id, type, montant, ref, libelle, created_at, created_by) VALUES (?,?,?,?,?,?,?)")
            ->execute([$firmaId, $type, $montant, mb_substr($ref, 0, 120), mb_substr($libelle, 0, 250), wsm_ai_maintenant(), mb_substr($par, 0, 200)]);
        return true;
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') return false;   // référence déjà passée
        throw $e;
    }
}

/** Le prix TTC d'un crédit au-delà de l'inclus, en grosze (fractionnaire) : coût fournisseur, marge, taux USD→PLN, TVA. */
function wsm_ai_prix_credit(PDO $pdo): float {
    return wsm_ai_param($pdo, 'credit_usd') * wsm_ai_param($pdo, 'usd_pln')
         * (1 + wsm_ai_param($pdo, 'marge_pct') / 100) * (1 + wsm_ai_param($pdo, 'tva_pct') / 100) * 100;
}

/** Combien de grosze pour ce nombre de crédits (arrondi supérieur : on ne vend jamais à perte). */
function wsm_ai_credits_en_grosze(PDO $pdo, int $credits): int {
    return max(0, (int) ceil($credits * wsm_ai_prix_credit($pdo) - 1e-9));
}

/** Combien de crédits pour ce nombre de grosze (arrondi inférieur). */
function wsm_ai_grosze_en_credits(PDO $pdo, int $grosze): int {
    $p = wsm_ai_prix_credit($pdo);
    return $p > 0 ? max(0, (int) floor($grosze / $p + 1e-9)) : 0;
}

/** Les derniers mouvements, le plus récent d'abord. */
function wsm_ai_solde_lignes(PDO $pdo, int $firmaId, int $limite = 50): array {
    $st = $pdo->prepare("SELECT id, type, montant, ref, libelle, created_at, created_by FROM wsm_ai_solde WHERE firma_id = ? ORDER BY id DESC LIMIT " . max(1, min(500, $limite)));
    $st->execute([$firmaId]);
    return $st->fetchAll() ?: [];
}

// ---------------------------------------------------------------------------
//  Recharger à la main : une VRAIE commande de la boutique
// ---------------------------------------------------------------------------
//
//  La recharge est une commande du produit « tr-recharge » (1,00 zł TTC pièce,
//  quantité = montant en zł) : même paiement Stripe que le reste de la
//  boutique, même webhook signé, même facture, même TVA. Le solde n'est crédité
//  que lorsque la boutique marque la commande payée (wsm_ai_sur_paiement).

const WSM_AI_PRODUIT_RECHARGE = 'tr-recharge';
const WSM_AI_RECHARGE_MAX     = 10000;   // zł par commande : garde-fou contre une faute de frappe

/** Le mode de livraison « sans expédition » de la boutique (kind « brak »), ou ''. */
function wsm_ai_livraison_numerique(PDO $pdo): string {
    $st = $pdo->query("SELECT id FROM wsm_shipping_methods WHERE kind = 'brak' AND active = 1 ORDER BY sort_order, id LIMIT 1");
    return (string) ($st ? $st->fetchColumn() : '');
}

/**
 * Crée la commande de recharge. Seuls le propriétaire et les administrateurs,
 * et seulement pour une entreprise abonnée (pas pendant l'essai). Sans Stripe
 * prêt, rien n'est créé : on ne fabrique jamais d'argent fictif.
 *
 * @return array [bool, message, ?commande]
 */
function wsm_ai_recharge_commande(PDO $pdo, array $firma, array $membre, int $montantZl): array {
    if (!wsm_ai_peut($membre, 'admin')) return [false, wsm_ai_t('Seuls le propriétaire et les administrateurs rechargent le solde.'), null];
    if (($firma['etat'] ?? '') !== 'abonne') return [false, wsm_ai_t('La recharge est réservée aux entreprises abonnées.'), null];
    $min = (int) wsm_ai_param($pdo, 'recharge_min');
    if ($montantZl < $min) return [false, wsm_ai_t('Recharge de %d zł au moins.', $min), null];
    if ($montantZl > WSM_AI_RECHARGE_MAX) return [false, wsm_ai_t('Recharge de %d zł au plus.', WSM_AI_RECHARGE_MAX), null];
    if (!function_exists('wsm_stripe_ready')) require_once __DIR__ . '/stripe.php';
    $livraison = wsm_ai_livraison_numerique($pdo);
    if (!wsm_stripe_ready() || $livraison === '') return [false, wsm_ai_t('Le paiement en ligne est indisponible pour le moment.'), null];

    $nom = trim((string) ($membre['nom'] ?? ''));
    $parts = preg_split('/\s+/', $nom, 2) ?: [];
    $client = [
        'client_type' => 'osoba', 'email' => (string) $firma['email'], 'phone' => '',
        'first_name' => (string) ($parts[0] ?? '') !== '' ? (string) $parts[0] : (string) $firma['nom'],
        'last_name'  => (string) ($parts[1] ?? ''),
        'company' => (string) $firma['nom'], 'nip' => '', 'vat_eu' => '', 'invoice' => 0,
        'bill_street' => '', 'bill_building' => '', 'bill_postcode' => '', 'bill_city' => '', 'bill_country' => 'PL',
        'inpost_point' => '', 'ship_street' => '', 'ship_building' => '', 'ship_postcode' => '', 'ship_city' => '', 'ship_country' => 'PL',
        'note' => '', 'delivery_method' => $livraison, 'vies' => ['status' => 'skipped'], 'voucher' => '',
        // L'entreprise visée voyage avec la commande : un propriétaire de deux entreprises ne crédite pas la mauvaise.
        'source' => 'trooper-recharge-' . (int) $firma['id'], 'paragon_forma' => '',
        'sans_remise' => true, 'qty_max' => WSM_AI_RECHARGE_MAX, 'produits_caches' => [WSM_AI_PRODUIT_RECHARGE],
    ];
    // La recharge est facturée tout de suite, au nom de l'entreprise : on reprend l'identité de facturation
    // de la commande d'abonnement payée qui l'a provisionnée (NIP, adresse, TVA UE). Sans elle, données de base.
    $abo = $pdo->prepare("SELECT o.* FROM wsm_ai_provisions p JOIN wsm_orders o ON o.id = p.order_id
                           WHERE p.firma_id = ? AND o.payment_status = 'oplacone' ORDER BY o.id DESC LIMIT 1");
    $abo->execute([(int) $firma['id']]);
    $ref = $abo->fetch();
    if ($ref && (string) $ref['client_type'] === 'firma' && (string) $ref['nip'] !== '') {
        foreach (['client_type', 'company', 'nip', 'vat_eu', 'bill_street', 'bill_building', 'bill_postcode', 'bill_city', 'bill_country'] as $k) {
            $client[$k] = (string) $ref[$k];
        }
        $client['invoice'] = 1;
        // Le pays de facturation reste une donnée de facturation. Il ne sert de pays de TVA (autoliquidation UE)
        // que s'il est un pays actif de la boutique ; sinon pays par défaut : une recharge n'a pas d'expédition
        // et ne doit jamais être bloquée par un pays que la boutique ne dessert pas.
        $cr = wsm_shop_country($pdo, (string) $client['bill_country']);
        if ($cr !== null && $cr['active']) $client['ship_country'] = (string) $client['bill_country'];
        if ($client['vat_eu'] !== '') {
            if (!function_exists('wsm_vies_check')) require_once __DIR__ . '/vies.php';
            $vies = wsm_vies_check($pdo, $client['vat_eu']);
            if (wsm_vies_blocks($vies)) { $client['vat_eu'] = ''; $client['vies'] = ['status' => 'skipped']; }
            else $client['vies'] = $vies;
        }
    }
    [$order, $err] = wsm_order_creer($pdo, $client, [['id' => WSM_AI_PRODUIT_RECHARGE, 'qty' => $montantZl]], (string) ($firma['langue'] ?? 'pl'));
    if (!$order) {
        error_log('[trooper] commande de recharge refusée, entreprise ' . (int) $firma['id'] . ' : ' . json_encode($err, JSON_UNESCAPED_UNICODE));
        return [false, wsm_ai_t('La commande de recharge n\'a pas pu être créée.'), null];
    }
    wsm_ai_journal($pdo, (int) $firma['id'], (string) $membre['email'], 'recharge_commande', $order['code'] . ' · ' . $montantZl . ' zł');
    return [true, wsm_ai_t('Commande %s créée.', $order['code']), $order];
}

/** Une trace sur la commande (visible du personnel) et dans le journal du serveur : jamais de silence. */
function wsm_ai_recharge_trace(PDO $pdo, array $order, string $detail): void {
    error_log('[trooper] recharge non créditée, commande ' . $order['code'] . ' : ' . $detail);
    $dej = $pdo->prepare("SELECT COUNT(*) FROM wsm_order_events WHERE order_id = ? AND event = 'trooper_recharge_non_creditee' AND detail = ?");
    $dej->execute([(int) $order['id'], mb_substr($detail, 0, 255)]);
    if ((int) $dej->fetchColumn() === 0) wsm_order_event($pdo, (int) $order['id'], 'trooper_recharge_non_creditee', $detail, 'trooper');
}

/**
 * Crédite le solde d'une commande de recharge payée. Appelée par
 * wsm_ai_sur_paiement. Idempotent (la référence ne passe qu'une fois), et
 * rejouable après correction (wsm_ai_recharge_rejouer). Renvoie l'id de
 * l'entreprise créditée, 0 si rien n'est crédité (une trace est alors écrite).
 */
function wsm_ai_recharge_crediter(PDO $pdo, array $order): int {
    // Le crédit est le total encaissé : seulement si TOUTES les lignes sont la recharge, sans port.
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_order_items WHERE order_id = ? AND product_id <> ?");
    $st->execute([(int) $order['id'], WSM_AI_PRODUIT_RECHARGE]);
    if ((int) $st->fetchColumn() > 0 || (int) $order['shipping_gross'] > 0) {
        wsm_ai_recharge_trace($pdo, $order, 'commande mixte (recharge et autre chose) : aucun crédit, à traiter à la main');
        return 0;
    }
    try {
        $email = strtolower(trim((string) $order['email']));
        $firmaId = 0;
        if (preg_match('/^trooper-recharge-(\d+)$/', (string) ($order['source'] ?? ''), $m)) {
            // L'entreprise est nommée : on crédite celle-là, ou personne.
            $st = $pdo->prepare("SELECT f.id FROM wsm_ai_firmy f WHERE f.id = ? AND f.donnees <> 'supprimees'
                                    AND (f.email = ? OR EXISTS (SELECT 1 FROM wsm_ai_membres x WHERE x.firma_id = f.id AND x.email = ?
                                                                 AND x.role IN ('proprietaire','admin') AND x.statut <> 'desactive'))");
            $st->execute([(int) $m[1], $email, $email]);
            $firmaId = (int) ($st->fetchColumn() ?: 0);
        } else {
            $st = $pdo->prepare("SELECT f.id FROM wsm_ai_firmy f JOIN wsm_ai_membres m ON m.firma_id = f.id
                                  WHERE m.email = ? AND m.role IN ('proprietaire','admin') AND m.statut <> 'desactive' AND f.donnees <> 'supprimees'
                                  ORDER BY CASE m.role WHEN 'proprietaire' THEN 0 ELSE 1 END, f.id DESC LIMIT 1");
            $st->execute([$email]);
            $firmaId = (int) ($st->fetchColumn() ?: 0);
        }
        if ($firmaId === 0) {
            wsm_ai_recharge_trace($pdo, $order, 'aucune entreprise Trooper ne correspond à ' . $email);
            return 0;
        }
        $ok = wsm_ai_solde_mouvement($pdo, $firmaId, 'recharge', (int) $order['total_gross'], 'commande:' . (int) $order['id'],
                                     wsm_ai_t('Recharge %s', (string) $order['code']), 'stripe');
        if ($ok) wsm_ai_journal($pdo, $firmaId, 'paiement', 'recharge', 'commande ' . $order['code'] . ' · ' . wsm_money((int) $order['total_gross']) . ' zł');
        return $firmaId;
    } catch (Throwable $e) {
        // Jamais d'exception vers le chemin de paiement : la commande reste payée, la trace est écrite, le rejeu réessaiera.
        try { wsm_ai_recharge_trace($pdo, $order, 'crédit en échec : ' . $e->getMessage()); } catch (Throwable $e2) { error_log('[trooper] trace impossible : ' . $e2->getMessage()); }
        return 0;
    }
}

/** Rejoue le crédit d'une commande de recharge déjà payée (sans effet si déjà crédité). */
function wsm_ai_recharge_rejouer(PDO $pdo, int $orderId): void {
    if (!wsm_ai_installe($pdo)) return;
    $o = $pdo->prepare("SELECT * FROM wsm_orders WHERE id = ? AND payment_status = 'oplacone'
                          AND EXISTS (SELECT 1 FROM wsm_order_items i WHERE i.order_id = wsm_orders.id AND i.product_id = ?)");
    $o->execute([$orderId, WSM_AI_PRODUIT_RECHARGE]);
    $order = $o->fetch();
    if ($order) wsm_ai_recharge_crediter($pdo, $order);
}
