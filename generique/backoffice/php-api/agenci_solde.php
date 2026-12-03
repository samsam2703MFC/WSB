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
