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
        'stripe_compte'      => ["VARCHAR(64) NOT NULL DEFAULT ''", "TEXT NOT NULL DEFAULT ''"],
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
    $r = wsm_ai_recharge_commande_creer($pdo, $firma, (string) ($membre['nom'] ?? ''), $montantZl);
    if ($r[0] && $r[2]) wsm_ai_journal($pdo, (int) $firma['id'], (string) $membre['email'], 'recharge_commande', $r[2]['code'] . ' · ' . $montantZl . ' zł');
    return $r;
}

/**
 * Le cœur commun de la recharge à la main et de la recharge automatique : états, limites, Stripe prêt,
 * identité de facturation, création de la commande. SANS contrôle de rôle (l'appelant le fait ou n'en a pas besoin).
 * $nom : le nom de la personne qui commande, ou '' (le nom de l'entreprise tient lieu de prénom).
 *
 * @return array [bool, message, ?commande]
 */
function wsm_ai_recharge_commande_creer(PDO $pdo, array $firma, string $nom, int $montantZl): array {
    if (($firma['etat'] ?? '') !== 'abonne') return [false, wsm_ai_t('La recharge est réservée aux entreprises abonnées.'), null];
    $min = (int) wsm_ai_param($pdo, 'recharge_min');
    if ($montantZl < $min) return [false, wsm_ai_t('Recharge de %d zł au moins.', $min), null];
    if ($montantZl > WSM_AI_RECHARGE_MAX) return [false, wsm_ai_t('Recharge de %d zł au plus.', WSM_AI_RECHARGE_MAX), null];
    if (!function_exists('wsm_stripe_ready')) require_once __DIR__ . '/stripe.php';
    $livraison = wsm_ai_livraison_numerique($pdo);
    if (!wsm_stripe_ready() || $livraison === '') return [false, wsm_ai_t('Le paiement en ligne est indisponible pour le moment.'), null];

    $nom = trim($nom);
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
    return [true, wsm_ai_t('Commande %s créée.', $order['code']), $order];
}

/** L'entreprise nommée par l'étiquette (source) d'une commande de recharge, 0 sans étiquette. */
function wsm_ai_recharge_etiquette(array $order): int {
    return preg_match('/^trooper-recharge-(\d+)$/', (string) ($order['source'] ?? ''), $m) ? (int) $m[1] : 0;
}

/**
 * L'entreprise d'une commande de recharge, pour le crédit comme pour la carte gardée. Étiquetée : celle-là
 * seule, et seulement si l'adresse de la commande est la sienne ou celle d'un propriétaire ou administrateur
 * (sinon personne, pas de repli). Sans étiquette : le propriétaire ou administrateur de cette adresse. 0 si aucune.
 */
function wsm_ai_recharge_firma(PDO $pdo, array $order): int {
    wsm_ai_sms_pret($pdo);   // email_verifie sur une base d'avant la connexion par SMS
    $email = strtolower(trim((string) ($order['email'] ?? '')));
    $tag = wsm_ai_recharge_etiquette($order);
    if ($tag > 0) {
        $st = $pdo->prepare("SELECT f.id FROM wsm_ai_firmy f WHERE f.id = ? AND f.donnees <> 'supprimees'
                                AND (f.email = ? OR EXISTS (SELECT 1 FROM wsm_ai_membres x WHERE x.firma_id = f.id AND x.email = ?
                                                             AND x.role IN ('proprietaire','admin') AND x.statut <> 'desactive'))");
        $st->execute([$tag, $email, $email]);
        return (int) ($st->fetchColumn() ?: 0);
    }
    // Sans étiquette : seules les lignes à adresse PROUVÉE comptent (un essai par SMS à l'adresse d'autrui ne capte rien).
    $st = $pdo->prepare("SELECT f.id FROM wsm_ai_firmy f JOIN wsm_ai_membres m ON m.firma_id = f.id
                          WHERE m.email = ? AND m.role IN ('proprietaire','admin') AND m.statut <> 'desactive' AND m.email_verifie = 1 AND f.donnees <> 'supprimees'
                          ORDER BY CASE m.role WHEN 'proprietaire' THEN 0 ELSE 1 END, f.id DESC LIMIT 1");
    $st->execute([$email]);
    return (int) ($st->fetchColumn() ?: 0);
}

/** Un instant en UTC pour solde_auto_at : la fenêtre de 24 h ne dépend ni du fuseau ni de l'heure d'été. */
function wsm_ai_utc(int $t): string { return gmdate('Y-m-d H:i:s', $t); }

/** La carte enregistrée de l'entreprise sert-elle ? Client et carte présents, et enregistrés sur le compte connecté actuel. */
function wsm_ai_carte_valide(array $firma): bool {
    if (!function_exists('wsm_stripe_account')) require_once __DIR__ . '/stripe.php';
    return (string) ($firma['stripe_customer'] ?? '') !== '' && (string) ($firma['stripe_pm'] ?? '') !== ''
        && (string) ($firma['stripe_compte'] ?? '') === wsm_stripe_account() && wsm_stripe_account() !== '';
}

/** Oublie la carte d'une entreprise (client ou carte disparus chez Stripe, compte changé). */
function wsm_ai_carte_oublier(PDO $pdo, int $firmaId): void {
    $pdo->prepare("UPDATE wsm_ai_firmy SET stripe_customer = '', stripe_pm = '', stripe_compte = '' WHERE id = ?")->execute([$firmaId]);
    wsm_ai_journal($pdo, $firmaId, 'stripe', 'carte_oubliee', 'client ou carte introuvable chez Stripe');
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
        $firmaId = wsm_ai_recharge_firma($pdo, $order);
        if ($firmaId === 0) {
            wsm_ai_recharge_trace($pdo, $order, 'aucune entreprise Trooper ne correspond à ' . $email);
            return 0;
        }
        $montant = wsm_ai_recharge_montant($pdo, $order);
        $ok = wsm_ai_solde_mouvement($pdo, $firmaId, 'recharge', $montant, 'commande:' . (int) $order['id'],
                                     wsm_ai_t('Recharge %s', (string) $order['code']), 'stripe');
        if ($ok) wsm_ai_journal($pdo, $firmaId, 'paiement', 'recharge', 'commande ' . $order['code'] . ' · ' . wsm_money($montant) . ' zł');
        if ($ok) wsm_ai_solde_alerte_sure($pdo, $firmaId);   // remonté au-dessus du seuil : l'alerte se réarme
        return $firmaId;
    } catch (Throwable $e) {
        // Jamais d'exception vers le chemin de paiement : la commande reste payée, la trace est écrite, le rejeu réessaiera.
        try { wsm_ai_recharge_trace($pdo, $order, 'crédit en échec : ' . $e->getMessage()); } catch (Throwable $e2) { error_log('[trooper] trace impossible : ' . $e2->getMessage()); }
        return 0;
    }
}

/**
 * Le montant crédité au solde pour une commande de recharge payée. En principe le total encaissé.
 * En autoliquidation de TVA (entreprise UE), le client paie le hors-taxe et autoliquide la TVA chez lui,
 * alors que sa consommation est décomptée TTC : il est crédité du montant TTC qu'il a choisi
 * (quantité × prix TTC du catalogue), sinon il perdrait l'équivalent de la TVA à l'usage.
 */
function wsm_ai_recharge_montant(PDO $pdo, array $order): int {
    $st = $pdo->prepare('SELECT reverse_charge FROM wsm_orders WHERE id = ?');
    $st->execute([(int) $order['id']]);
    if ((int) $st->fetchColumn() !== 1) return (int) $order['total_gross'];
    $st = $pdo->prepare('SELECT COALESCE(SUM(qty * unit_gross), 0) FROM wsm_order_items WHERE order_id = ? AND product_id = ?');
    $st->execute([(int) $order['id'], WSM_AI_PRODUIT_RECHARGE]);
    $ttc = (int) $st->fetchColumn();
    return $ttc > 0 ? $ttc : (int) $order['total_gross'];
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

// ---------------------------------------------------------------------------
//  La recharge automatique : sous un seuil, un montant, au plus une fois par 24 h.
//  La carte est celle de la dernière recharge payée (enregistrée chez Stripe, sur le compte de la
//  boutique). Un échec, quel qu'il soit, désactive l'option et prévient le propriétaire.
// ---------------------------------------------------------------------------

/** La recharge automatique est-elle ouverte aux clients ? Éteinte par défaut : la console l'allume après un essai réel en mode test Stripe. */
function wsm_ai_solde_auto_actif(PDO $pdo): bool {
    return wsm_ai_param($pdo, 'solde_auto_actif') >= 1;
}

/**
 * Règle la recharge automatique. Propriétaire et administrateurs seulement. On ne l'active pas sans carte
 * enregistrée (une recharge payée à la main en fournit une). Désactiver n'exige rien.
 *
 * @return array [bool, message]
 */
function wsm_ai_solde_auto_regler(PDO $pdo, array $firma, array $membre, bool $actif, int $seuilZl, int $montantZl): array {
    if (!wsm_ai_peut($membre, 'admin')) return [false, wsm_ai_t('Seuls le propriétaire et les administrateurs règlent la recharge automatique.')];
    $id = (int) $firma['id'];
    $cur = wsm_ai_firma($pdo, $id);
    if (!$cur) return [false, wsm_ai_t('Entreprise introuvable.')];
    $maint = wsm_ai_maintenant();
    if ($actif && !wsm_ai_solde_auto_actif($pdo)) return [false, wsm_ai_t('La recharge automatique n\'est pas encore disponible.')];
    if (!$actif) {
        $u = $pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 0, updated_at = ? WHERE id = ?");
        $u->execute([$maint, $id]);
        if ((int) $cur['solde_auto'] === 1) wsm_ai_journal($pdo, $id, (string) $membre['email'], 'recharge_auto', 'désactivée');
        return [true, wsm_ai_t('Recharge automatique désactivée.')];
    }
    $min = (int) wsm_ai_param($pdo, 'recharge_min');
    if ($seuilZl < 0) return [false, wsm_ai_t('Le seuil ne peut pas être négatif.')];
    if ($seuilZl > WSM_AI_RECHARGE_MAX) return [false, wsm_ai_t('Seuil de %d zł au plus.', WSM_AI_RECHARGE_MAX)];
    if ($montantZl < $min) return [false, wsm_ai_t('Recharge de %d zł au moins.', $min)];
    if ($montantZl > WSM_AI_RECHARGE_MAX) return [false, wsm_ai_t('Recharge de %d zł au plus.', WSM_AI_RECHARGE_MAX)];
    if (!wsm_ai_carte_valide($cur)) {
        return [false, wsm_ai_t('Pour activer la recharge automatique, faites d\'abord une recharge : votre carte est enregistrée à ce paiement.')];
    }
    $pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 1, solde_auto_seuil = ?, solde_auto_montant = ?, updated_at = ? WHERE id = ?")
        ->execute([$seuilZl, $montantZl, $maint, $id]);
    wsm_ai_journal($pdo, $id, (string) $membre['email'], 'recharge_auto', 'activée : sous ' . $seuilZl . ' zł, ' . $montantZl . ' zł');
    return [true, wsm_ai_t('Recharge automatique activée.')];
}

/**
 * Un échec de recharge automatique (refus de la carte, authentification demandée, panne, commande
 * impossible) : l'option s'éteint, le propriétaire est prévenu dans la langue de l'entreprise, le
 * journal et la commande en gardent la trace. Rejouable sans doublon (webhook après réponse synchrone).
 */
function wsm_ai_solde_auto_echec(PDO $pdo, array $firma, ?array $order, string $raison): void {
    $id = (int) $firma['id'];
    $raison = mb_substr(trim($raison) !== '' ? trim($raison) : 'refusée', 0, 200);
    $u = $pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto = 0, updated_at = ? WHERE id = ? AND solde_auto = 1");
    $u->execute([wsm_ai_maintenant(), $id]);
    $change = $u->rowCount() === 1;
    if ($order) {
        $pdo->prepare("UPDATE wsm_orders SET payment_status = 'nieudane' WHERE id = ? AND payment_status <> 'oplacone'")->execute([(int) $order['id']]);
        $dej = $pdo->prepare("SELECT COUNT(*) FROM wsm_order_events WHERE order_id = ? AND event = 'trooper_recharge_auto_echec'");
        $dej->execute([(int) $order['id']]);
        if ((int) $dej->fetchColumn() === 0) wsm_order_event($pdo, (int) $order['id'], 'trooper_recharge_auto_echec', $raison, 'trooper');
    }
    error_log('[trooper] recharge automatique en échec, entreprise ' . $id . ' : ' . $raison);
    if (!$change) return;
    $cur = wsm_ai_firma($pdo, $id) ?: $firma;
    wsm_ai_journal($pdo, $id, 'trooper', 'recharge_auto_echec', ($order ? $order['code'] . ' · ' : '') . $raison);
    $st = $pdo->prepare("SELECT email FROM wsm_ai_membres WHERE firma_id = ? AND role = 'proprietaire' AND statut <> 'desactive' ORDER BY id LIMIT 1");
    $st->execute([$id]);
    $dest = (string) ($st->fetchColumn() ?: $firma['email']);
    wsm_ai_dans_langue((string) ($firma['langue'] ?? 'fr'), fn() => wsm_ai_mail($pdo, $dest,
        wsm_ai_t('Trooper : la recharge automatique a échoué'),
        wsm_ai_t("Bonjour,\n\nLa recharge automatique du solde de « %s » a échoué (%s). Elle est désactivée. Votre solde ne change que lorsque le paiement est confirmé.\n\nFaites une recharge à la main pour enregistrer une carte valide, puis réactivez la recharge automatique :\n%s\n\nL'équipe Trooper",
            $firma['nom'], $raison, wsm_ai_url('recharge')),
        'recharge_auto_echec:' . $id . ':' . ($order ? (int) $order['id'] : 0) . ':' . (string) ($cur['solde_auto_at'] ?? wsm_ai_utc(time()))));
}

/**
 * Lance la recharge automatique si elle est due : option active, entreprise abonnée, hors démonstration,
 * Stripe prêt, carte enregistrée, solde disponible sous le seuil, pas de recharge dans les 24 h.
 * Jamais dans une transaction ouverte (un appel à Stripe ne tient aucun verrou) : l'horloge rattrape.
 * Le verrou est une mise à jour conditionnelle de solde_auto_at : deux vérifications simultanées
 * ne donnent qu'un seul prélèvement.
 *
 * @return ?string le code de la commande lancée (payée ou non, voir son issue dans la commande), sinon null
 */
function wsm_ai_solde_auto_verifier(PDO $pdo, array $firma, ?int $now = null): ?string {
    if ($pdo->inTransaction()) return null;
    $now = $now ?? time();
    try {
        if (!wsm_ai_solde_auto_actif($pdo)) return null;                            // réglage console éteint : rien n'est prélevé
        $f = wsm_ai_firma($pdo, (int) ($firma['id'] ?? 0));
        if (!$f || (int) $f['solde_auto'] !== 1 || (string) $f['etat'] !== 'abonne') return null;
        if (!empty($f['mode_demo']) || wsm_ai_cle() === '') return null;           // jamais de prélèvement en démonstration
        if ((string) $f['stripe_customer'] === '' || (string) $f['stripe_pm'] === '') return null;
        if (!function_exists('wsm_stripe_ready')) require_once __DIR__ . '/stripe.php';
        if (!wsm_stripe_ready()) return null;
        if (!wsm_ai_carte_valide($f)) {     // carte enregistrée sur un autre compte Stripe : on ne prélève pas, on le dit
            wsm_ai_solde_auto_echec($pdo, $f, null, 'carte enregistrée sur un autre compte de paiement');
            return null;
        }
        if (wsm_ai_solde_disponible($pdo, (int) $f['id']) >= (int) $f['solde_auto_seuil'] * 100) return null;

        $lock = $pdo->prepare("UPDATE wsm_ai_firmy SET solde_auto_at = :now WHERE id = :id AND solde_auto = 1 AND etat = 'abonne'
                                  AND (solde_auto_at IS NULL OR solde_auto_at <= :limite)");
        $lock->execute([':now' => wsm_ai_utc($now), ':id' => (int) $f['id'], ':limite' => wsm_ai_utc($now - 86400)]);
        if ($lock->rowCount() !== 1) return null;

        [$ok, $msg, $order] = wsm_ai_recharge_commande_creer($pdo, $f, '', (int) $f['solde_auto_montant']);
        if (!$ok || !$order) { wsm_ai_solde_auto_echec($pdo, $f, null, $msg); return null; }
        wsm_ai_journal($pdo, (int) $f['id'], 'trooper', 'recharge_auto', $order['code'] . ' · ' . (int) $f['solde_auto_montant'] . ' zł');
        $r = wsm_stripe_paiement_hors_session($pdo, $order, (string) $f['stripe_customer'], (string) $f['stripe_pm']);
        if ($r['status'] === 'echec') wsm_ai_solde_auto_echec($pdo, $f, $order, (string) $r['error']);
        return (string) $order['code'];
    } catch (Throwable $e) {
        error_log('[trooper] recharge automatique : ' . $e->getMessage());
        return null;
    }
}

// ---------------------------------------------------------------------------
//  L'alerte de solde bas et les gestes de la console
// ---------------------------------------------------------------------------

/** Un montant en grosze, en zł pour les messages : « 187,66 ». */
function wsm_ai_zl(int $grosze): string { return number_format($grosze / 100, 2, ',', ' '); }

/** Le seuil d'alerte par défaut, en zł, quand la recharge automatique n'en fixe pas. */
const WSM_AI_SOLDE_SEUIL_DEFAUT = 50;

/** Le seuil d'alerte d'une entreprise, en grosze : celui de la recharge automatique si elle est réglée, sinon 50 zł. */
function wsm_ai_solde_seuil(array $firma): int {
    $s = !empty($firma['solde_auto']) ? (int) ($firma['solde_auto_seuil'] ?? 0) : 0;
    return ($s > 0 ? $s : WSM_AI_SOLDE_SEUIL_DEFAUT) * 100;
}

/**
 * Le solde est-il sous le seuil d'alerte ? Seulement pour une entreprise abonnée qui s'en est servie (un grand
 * livre non vide) : une entreprise qui n'a jamais rechargé n'a pas de « solde bas ». On compare le solde du grand
 * livre, pas le disponible : une réservation de tâche, passagère, ne fait ni sonner ni taire l'alerte.
 */
function wsm_ai_solde_bas(PDO $pdo, array $firma): bool {
    if (($firma['etat'] ?? '') !== 'abonne') return false;
    $id = (int) $firma['id'];
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_solde WHERE firma_id = ?");
    $st->execute([$id]);
    return (int) $st->fetchColumn() > 0 && wsm_ai_solde($pdo, $id) < wsm_ai_solde_seuil($firma);
}

/**
 * L'alerte de solde bas : UN e-mail (propriétaire et administrateurs, dans la langue de l'entreprise) à
 * chaque passage sous le seuil, puis plus rien tant que le solde n'est pas remonté au-dessus (solde_alerte_at est
 * alors remis à zéro). Idempotente : le marquage est un UPDATE conditionnel, un seul appel concurrent l'emporte.
 */
function wsm_ai_solde_alerte(PDO $pdo, array $firma, ?int $now = null): void {
    $id = (int) $firma['id'];
    $f = wsm_ai_firma($pdo, $id) ?: $firma;
    $marque = (string) ($f['solde_alerte_at'] ?? '') !== '';
    if (!wsm_ai_solde_bas($pdo, $f)) {
        if ($marque) $pdo->prepare("UPDATE wsm_ai_firmy SET solde_alerte_at = NULL WHERE id = ? AND solde_alerte_at IS NOT NULL")->execute([$id]);
        return;
    }
    if ($marque) return;
    $now = wsm_ai_utc($now ?? time());
    $u = $pdo->prepare("UPDATE wsm_ai_firmy SET solde_alerte_at = ? WHERE id = ? AND solde_alerte_at IS NULL");
    $u->execute([$now, $id]);
    if ($u->rowCount() !== 1) return;
    $solde = wsm_ai_solde($pdo, $id);
    $seuil = wsm_ai_solde_seuil($f);
    // Une occurrence = un passage sous le seuil (l'UPDATE conditionnel ci-dessus la rend unique) : sa clé d'e-mail lui est propre.
    $occ = $now . ':' . bin2hex(random_bytes(4));
    wsm_ai_journal($pdo, $id, 'trooper', 'solde_bas', wsm_ai_zl($solde) . ' zł, seuil ' . wsm_ai_zl($seuil) . ' zł');
    foreach (wsm_ai_membres($pdo, $id) as $m) {
        if (!in_array($m['role'], ['proprietaire', 'admin'], true) || $m['statut'] === 'desactive') continue;
        wsm_ai_dans_langue((string) $f['langue'], fn() => wsm_ai_mail($pdo, (string) $m['email'], wsm_ai_t('Trooper : solde bas, %s zł', wsm_ai_zl($solde)),
            wsm_ai_t("Bonjour,\n\nLe solde de « %s » est de %s zł, sous le seuil de %s zł. Quand les crédits du mois d'un agent sont épuisés, une tâche que le solde ne couvre plus est refusée.\n\nRecharger le solde : %s\n\nVous ne recevrez pas d'autre message tant que le solde ne sera pas repassé au-dessus du seuil.\n\nL'équipe Trooper",
                     (string) $f['nom'], wsm_ai_zl($solde), wsm_ai_zl($seuil), wsm_ai_url('recharge')),
            'solde:' . $id . ':' . $occ . ':' . $m['id']));
    }
}

/** L'alerte, sans jamais remonter d'exception vers l'appelant (paiement, tâche, horloge). */
function wsm_ai_solde_alerte_sure(PDO $pdo, int $firmaId, ?int $now = null): void {
    try { $f = wsm_ai_firma($pdo, $firmaId); if ($f) wsm_ai_solde_alerte($pdo, $f, $now); }
    catch (Throwable $e) { error_log('[trooper] alerte de solde : ' . $e->getMessage()); }
}

/**
 * Le geste de la console : corriger le solde d'une entreprise (ligne `ajustement`, signée du compte console,
 * journalisée, visible du client). Montant en grosze, positif ou négatif ; jamais de solde négatif dans cette
 * livraison, donc un retrait ne dépasse pas le solde DISPONIBLE (moins ce que les tâches en cours ont réservé).
 * Un motif est exigé. $me, quand il est donné, est le compte console : il doit pouvoir écrire sur l'écran des
 * entreprises. Messages en polonais (console).
 *
 * @return array [bool, message]
 */
function wsm_ai_solde_ajuster_console(PDO $pdo, int $firmaId, int $montantGrosze, string $motif, string $kto, array $me, string $nonce = ''): array {
    if (wsm_droit_ecran($me, 'firmy.php') !== 'w') return [false, 'Brak uprawnień do zmiany salda tej firmy.'];
    $f = wsm_ai_firma($pdo, $firmaId);
    if (!$f || $f['donnees'] === 'supprimees') return [false, 'Nie ma takiej firmy albo jej dane są usunięte.'];
    $motif = trim($motif);
    if ($motif === '') return [false, 'Podaj powód korekty: klient zobaczy go w historii salda.'];
    if ($montantGrosze === 0) return [false, 'Kwota korekty nie może być zerowa.'];
    if (abs($montantGrosze) > 100000000) return [false, 'Kwota korekty jest zbyt duża.'];
    if ($montantGrosze < 0) {
        $dispo = wsm_ai_solde_disponible($pdo, $firmaId);
        if (-$montantGrosze > $dispo) return [false, 'Saldo nie może spaść poniżej zera: do dyspozycji jest ' . wsm_ai_zl($dispo) . ' zł (saldo bez kwot zarezerwowanych przez trwające zadania).'];
    }
    // Le nonce du formulaire (à usage unique) rend un renvoi sans effet : la référence UNIQUE du grand livre ne passe qu'une fois.
    if ($nonce !== '' && !preg_match('/^[a-f0-9]{8,64}$/', $nonce)) return [false, 'Nieprawidłowy token formularza: odśwież stronę.'];
    $ref = 'ajustement:' . $firmaId . ':' . ($nonce !== '' ? $nonce : bin2hex(random_bytes(8)));
    $pdo->beginTransaction();
    try {
        if (wsm_ai_mysql()) $pdo->prepare("SELECT id FROM wsm_ai_firmy WHERE id = ? FOR UPDATE")->execute([$firmaId]);
        if ($montantGrosze < 0 && -$montantGrosze > wsm_ai_solde_disponible($pdo, $firmaId)) { $pdo->rollBack(); return [false, 'Saldo nie może spaść poniżej zera.']; }
        if (!wsm_ai_solde_mouvement($pdo, $firmaId, 'ajustement', $montantGrosze, $ref, mb_substr($motif, 0, 200), $kto)) { $pdo->rollBack(); return [false, 'Ta korekta została już zaksięgowana (już zaksięgowano): nic nie zmieniono.']; }
        wsm_ai_journal($pdo, $firmaId, $kto, 'solde_ajuste', ($montantGrosze > 0 ? '+' : '') . wsm_ai_zl($montantGrosze) . ' zł · ' . mb_substr($motif, 0, 200));
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    wsm_ai_solde_alerte_sure($pdo, $firmaId);
    return [true, 'Korekta zapisana: ' . ($montantGrosze > 0 ? '+' : '') . wsm_ai_zl($montantGrosze) . ' zł. Nowe saldo: ' . wsm_ai_zl(wsm_ai_solde($pdo, $firmaId)) . ' zł.'];
}

/**
 * Les commandes de recharge PAYÉES de cette entreprise sans ligne au grand livre (le crédit a échoué ou n'a pas
 * eu lieu), pour la console. L'entreprise est celle que `wsm_ai_recharge_firma` désigne : le crédit se rejouera
 * exactement là.
 *
 * @return list<array>
 */
function wsm_ai_recharges_a_rejouer(PDO $pdo, int $firmaId): array {
    $f = wsm_ai_firma($pdo, $firmaId);
    if (!$f) return [];
    $ref = wsm_ai_mysql() ? "CONCAT('commande:', o.id)" : "'commande:' || o.id";
    // Tout le filtre est en SQL, la limite vient après : étiquetée pour CETTE entreprise, ou sans étiquette et à l'adresse de son
    // propriétaire, de ses administrateurs ou de l'entreprise (wsm_ai_recharge_firma tranche ensuite). Les commandes mixtes
    // (recharge et autre chose, jamais créditées par conception) n'en font pas partie.
    $st = $pdo->prepare("SELECT o.* FROM wsm_orders o
                          WHERE o.payment_status = 'oplacone' AND o.shipping_gross = 0
                            AND EXISTS (SELECT 1 FROM wsm_order_items i WHERE i.order_id = o.id AND i.product_id = ?)
                            AND NOT EXISTS (SELECT 1 FROM wsm_order_items i2 WHERE i2.order_id = o.id AND i2.product_id <> ?)
                            AND NOT EXISTS (SELECT 1 FROM wsm_ai_solde s WHERE s.ref = $ref)
                            AND (o.source = ? OR (o.source NOT LIKE 'trooper-recharge-%'
                                 AND (LOWER(o.email) = ? OR LOWER(o.email) IN (SELECT LOWER(m.email) FROM wsm_ai_membres m WHERE m.firma_id = ? AND m.role IN ('proprietaire','admin')))))
                          ORDER BY o.id DESC LIMIT 100");
    $st->execute([WSM_AI_PRODUIT_RECHARGE, WSM_AI_PRODUIT_RECHARGE, 'trooper-recharge-' . $firmaId, strtolower((string) $f['email']), $firmaId]);
    $out = [];
    foreach ($st->fetchAll() ?: [] as $o) if (wsm_ai_recharge_firma($pdo, $o) === $firmaId) $out[] = $o;
    return $out;
}

/**
 * Rejoue, depuis la console, le crédit d'une commande de recharge payée de CETTE entreprise. Idempotent (la
 * référence du grand livre ne passe qu'une fois). Journalisé. Messages en polonais.
 *
 * @return array [bool, message]
 */
function wsm_ai_recharge_rejouer_console(PDO $pdo, int $firmaId, int $orderId, string $kto, array $me): array {
    if (wsm_droit_ecran($me, 'firmy.php') !== 'w') return [false, 'Brak uprawnień do księgowania doładowań tej firmy.'];
    $cible = null;
    foreach (wsm_ai_recharges_a_rejouer($pdo, $firmaId) as $o) if ((int) $o['id'] === $orderId) $cible = $o;
    if (!$cible) return [false, 'To zamówienie nie czeka na zaksięgowanie w tej firmie (opłacone doładowanie bez wpisu w saldzie).'];
    wsm_ai_recharge_rejouer($pdo, $orderId);
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_solde WHERE ref = ? AND firma_id = ?");
    $st->execute(['commande:' . $orderId, $firmaId]);
    if ((int) $st->fetchColumn() !== 1) return [false, 'Nie udało się zaksięgować: powód jest w zdarzeniach zamówienia ' . $cible['code'] . '.'];
    $kwota = wsm_ai_recharge_montant($pdo, $cible);
    wsm_ai_journal($pdo, $firmaId, $kto, 'recharge_rejouee', 'commande ' . $cible['code'] . ' · ' . wsm_ai_zl($kwota) . ' zł');
    return [true, 'Zaksięgowano doładowanie ' . $cible['code'] . ': ' . wsm_ai_zl($kwota) . ' zł.'];
}
