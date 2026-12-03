<?php
// ============================================================================
//  agenci_marques.php, les MARQUES de Trooper.
//
//  Une marque regroupe des magasins, une médiathèque privée et une charte
//  éditoriale. Un client (wsm_ai_firmy) est rattaché à une marque ; il en est
//  le propriétaire (sa propre marque) ou l'exploitant d'un magasin d'une marque
//  qu'un autre possède (franchisé). Tout client a une marque : la migration
//  donne la sienne à ceux d'avant, wsm_ai_firma_creer() aux nouveaux.
//
//  Chargé par agenci.php (qui fournit wsm_ai_maintenant, wsm_ai_t, etc.).
// ============================================================================
declare(strict_types=1);

/** Ajoute la colonne marque_id aux clients d'avant (idempotent). */
function wsm_ai_marques_colonne(PDO $pdo): void {
    wsm_ensure_columns($pdo, 'wsm_ai_firmy', [
        'marque_id' => ['INT UNSIGNED NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'],
    ]);
}

/** Colonne puis migration, si un client actif n'a pas de marque. Une requête indexée quand tout est fait. */
function wsm_ai_marques_pret(PDO $pdo): void {
    wsm_ai_marques_colonne($pdo);
    $q = $pdo->query("SELECT 1 FROM wsm_ai_firmy WHERE marque_id = 0 AND donnees <> 'supprimees' LIMIT 1");
    if ($q && $q->fetchColumn() !== false) wsm_ai_marques_migrer($pdo);
}

function wsm_ai_marque_creer(PDO $pdo, string $nom, int $proprietaireFirmaId, string $origine): int {
    $now = wsm_ai_maintenant();
    $origine = $origine === 'console' ? 'console' : 'client';
    $pdo->prepare("INSERT INTO wsm_ai_marques (nom, proprietaire_firma_id, origine, created_at, updated_at) VALUES (?,?,?,?,?)")
        ->execute([mb_substr(trim($nom), 0, 200), max(0, $proprietaireFirmaId), $origine, $now, $now]);
    return (int) $pdo->lastInsertId();
}

function wsm_ai_marque(PDO $pdo, int $id): ?array {
    if ($id <= 0) return null;
    $st = $pdo->prepare("SELECT * FROM wsm_ai_marques WHERE id = ?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** La marque d'un client ; null s'il n'en a pas (marque_id = 0) ou si elle a disparu. */
function wsm_ai_marque_de(PDO $pdo, array $firma): ?array {
    return wsm_ai_marque($pdo, (int) ($firma['marque_id'] ?? 0));
}

/** Ce client possède-t-il cette marque ? (Un exploitant de magasin ne la possède pas.) */
function wsm_ai_marque_proprietaire(array $marque, array $firma): bool {
    $p = (int) ($marque['proprietaire_firma_id'] ?? 0);
    return $p > 0 && $p === (int) ($firma['id'] ?? -1);
}

/** Les clients rattachés à la marque, hors espaces supprimés. */
function wsm_ai_marque_clients(PDO $pdo, int $marqueId): array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_firmy WHERE marque_id = ? AND donnees <> 'supprimees' ORDER BY nom, id");
    $st->execute([$marqueId]);
    return $st->fetchAll() ?: [];
}

/** Provisoire : créée avec le client, qui y est seul. Un franchisé rattaché ou une marque de la console la rend définitive. */
function wsm_ai_marque_provisoire(PDO $pdo, array $marque): bool {
    if (($marque['origine'] ?? '') !== 'client' || (int) ($marque['proprietaire_firma_id'] ?? 0) <= 0) return false;
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_firmy WHERE marque_id = ? AND id <> ? AND donnees <> 'supprimees'");
    $st->execute([(int) $marque['id'], (int) $marque['proprietaire_firma_id']]);
    return (int) $st->fetchColumn() === 0;
}

/**
 * La charte d'une marque : ton, mots à éviter, hashtags, exemples (chaînes,
 * vides sans ligne). Version minimale, la charte complète vient avec son écran.
 */
function wsm_ai_charte(PDO $pdo, int $marqueId): array {
    $r = ['ton' => '', 'mots_eviter' => '', 'hashtags' => '', 'exemples' => ''];
    try {
        $st = $pdo->prepare("SELECT ton, mots_eviter, hashtags, exemples FROM wsm_ai_chartes WHERE marque_id = ?");
        $st->execute([$marqueId]);
        $l = $st->fetch();
    } catch (Throwable $e) { $l = false; }
    if ($l) foreach ($r as $k => $_) $r[$k] = (string) ($l[$k] ?? '');
    return $r;
}

/** Donne sa marque (et sa charte, depuis son ton) à chaque client qui n'en a pas. Renvoie le nombre migré. */
function wsm_ai_marques_migrer(PDO $pdo): int {
    $lignes = $pdo->query("SELECT id, nom, ton FROM wsm_ai_firmy WHERE marque_id = 0 AND donnees <> 'supprimees' ORDER BY id")->fetchAll() ?: [];
    $n = 0;
    foreach ($lignes as $f) {
        $now = wsm_ai_maintenant();
        $pdo->beginTransaction();
        try {
            $mid = wsm_ai_marque_creer($pdo, (string) $f['nom'], (int) $f['id'], 'client');
            $pdo->prepare("INSERT INTO wsm_ai_chartes (marque_id, ton, updated_at, updated_by) VALUES (?,?,?, 'migration')")
                ->execute([$mid, mb_substr((string) $f['ton'], 0, 1000), $now]);
            $pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = ? WHERE id = ? AND marque_id = 0")->execute([$mid, (int) $f['id']]);
            $pdo->commit();
            $n++;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
        }
    }
    return $n;
}
