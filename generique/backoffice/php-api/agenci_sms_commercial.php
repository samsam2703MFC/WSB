<?php
// ============================================================================
//  agenci_sms_commercial.php, les SMS du commercial (Trooper) : contacts,
//  accord explicite et désinscription.
//
//  Un contact SMS est une personne qui a accepté de recevoir les SMS d'une
//  entreprise cliente. Le numéro est en E.164 (wsm_ai_tel), l'accord est daté
//  et signé de l'adresse du membre qui l'a recueilli, la désinscription (lien
//  STOP ou membre) est définitive tant qu'un nouvel accord explicite n'a pas
//  été posé. Le numéro n'apparaît jamais en clair dans le journal.
//
//  Chargé par agenci.php (qui fournit wsm_ai_journal, wsm_ai_peut, wsm_ai_t,
//  wsm_ai_postes, wsm_ai_export, wsm_ai_purger) ; wsm_ai_tel* vient de
//  agenci_sms.php, wsm_ai_magasins de agenci_marques.php.
// ============================================================================
declare(strict_types=1);

const WSM_AI_SMSC_LANGUES = ['fr', 'pl', 'en', 'nl'];
const WSM_AI_SMSC_SOURCES = ['formulaire', 'magasin', 'autre'];
const WSM_AI_SMSC_NOM_MAX = 80;

/** Base d'avant le SMS commercial : la table des contacts, et les deux colonnes que les tâches suivantes utilisent. */
function wsm_ai_smsc_pret(PDO $pdo): void {
    static $fait = [];
    $k = spl_object_id($pdo);
    if (isset($fait[$k])) return;
    if (!wsm_table_exists($pdo, 'wsm_ai_sms_contacts')) wsm_apply_schema($pdo);
    wsm_ensure_columns($pdo, 'wsm_ai_firmy', [
        'sms_nadawca' => ["VARCHAR(11) NOT NULL DEFAULT ''", "TEXT NOT NULL DEFAULT ''"],   // expéditeur SMS de l'entreprise ; vide = celui de la boutique
    ]);
    wsm_ensure_columns($pdo, 'wsm_ai_taches', [
        'params_json' => ['TEXT NULL', "TEXT NOT NULL DEFAULT ''"],   // paramètres propres à la fonction (contacts choisis, etc.)
    ]);
    $fait[$k] = true;
}

/** Admin, ou membre qui utilise un poste « commercial » de l'entreprise. */
function wsm_ai_smsc_peut(PDO $pdo, array $firma, array $membre): bool {
    if (wsm_ai_peut($membre, 'admin')) return true;
    $st = $pdo->prepare("SELECT * FROM wsm_ai_postes WHERE firma_id = ? AND agent_kod = 'commercial'");
    $st->execute([(int) $firma['id']]);
    foreach ($st->fetchAll() ?: [] as $p) if (wsm_ai_peut($membre, 'utiliser', $p)) return true;
    return false;
}

function wsm_ai_smsc_contacts(PDO $pdo, int $firmaId): array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_sms_contacts WHERE firma_id = ? ORDER BY nom, id");
    $st->execute([$firmaId]);
    $lignes = $st->fetchAll() ?: [];
    // Le nom d'un magasin ne se lit que parmi les magasins visibles de l'entreprise (même règle que wsm_ai_magasins) :
    // un magasin confié depuis à un autre franchisé n'est plus nommé.
    $noms = [];
    $firma = $lignes ? wsm_ai_firma($pdo, $firmaId) : null;
    if ($firma) foreach (wsm_ai_magasins($pdo, $firma) as $m) $noms[(int) $m['id']] = (string) $m['nom'];
    foreach ($lignes as &$l) $l['magasin_nom'] = $noms[(int) $l['magasin_id']] ?? '';
    unset($l);
    return $lignes;
}

function wsm_ai_smsc_contact(PDO $pdo, int $firmaId, int $id): ?array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_sms_contacts WHERE id = ? AND firma_id = ?");
    $st->execute([$id, $firmaId]);
    return $st->fetch() ?: null;
}

/** Un code STOP : 10 caractères [A-Za-z0-9], tirés au hasard (random_int). */
function wsm_ai_smsc_code(): string {
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
    $c = '';
    for ($i = 0; $i < 10; $i++) $c .= $a[random_int(0, 61)];
    return $c;
}

function wsm_ai_smsc_code_valide(string $code): bool {
    return preg_match('/^[A-Za-z0-9]{10}$/', $code) === 1;
}

/**
 * Ajoute un contact, ou met à jour (et renouvelle l'accord d')un contact actif ; un contact désinscrit exige
 * « reinscrire » et un nouvel accord. Renvoie [ok, message, id].
 */
function wsm_ai_smsc_enregistrer(PDO $pdo, array $firma, array $membre, array $in): array {
    $fid = (int) $firma['id'];
    if (!wsm_ai_smsc_peut($pdo, $firma, $membre)) return [false, wsm_ai_t('Accès refusé.'), 0];
    if (empty($in['accord'])) return [false, wsm_ai_t('Le contact doit avoir accepté de recevoir vos SMS.'), 0];
    $nom = trim((string) ($in['nom'] ?? ''));
    if ($nom === '' || mb_strlen($nom) > WSM_AI_SMSC_NOM_MAX) return [false, wsm_ai_t('Le nom doit faire de 1 à 80 caractères.'), 0];
    $source = (string) ($in['source'] ?? 'autre');
    if (!in_array($source, WSM_AI_SMSC_SOURCES, true)) return [false, wsm_ai_t('Source inconnue.'), 0];
    $langue = (string) ($in['langue'] ?? '');
    if ($langue === '') $langue = (string) ($firma['langue'] ?? 'fr');
    if (!in_array($langue, WSM_AI_SMSC_LANGUES, true)) return [false, wsm_ai_t('Langue inconnue.'), 0];
    $saisi = (string) ($in['telephone'] ?? '');
    $li = (string) ($in['langue_interface'] ?? 'fr');
    $tel = wsm_ai_tel($saisi, $li);
    if ($tel === '') return [false, wsm_ai_tel_refus($saisi, $li), 0];
    $magasin = (int) ($in['magasin_id'] ?? 0);
    if ($magasin !== 0) {
        $trouve = false;
        foreach (wsm_ai_magasins($pdo, $firma) as $m) if ((int) $m['id'] === $magasin) { $trouve = true; break; }
        if (!$trouve) return [false, wsm_ai_t('Magasin introuvable.'), 0];
    }
    $now = wsm_ai_maintenant();
    $st = $pdo->prepare("SELECT * FROM wsm_ai_sms_contacts WHERE firma_id = ? AND telephone = ?");
    $st->execute([$fid, $tel]);
    $ex = $st->fetch() ?: null;
    if ($ex) {
        $desinscrit = !empty($ex['desinscrit_at']);
        if ($desinscrit && empty($in['reinscrire'])) return [false, wsm_ai_t('Ce numéro s\'est désinscrit. Cochez « Nouvel accord explicite » pour le réinscrire.'), 0];
        $pdo->prepare("UPDATE wsm_ai_sms_contacts SET nom = ?, langue = ?, magasin_id = ?, source = ?, accord_at = ?, accord_par = ?,
                              desinscrit_at = NULL, desinscrit_par = '', updated_at = ? WHERE id = ? AND firma_id = ?")
            ->execute([$nom, $langue, $magasin, $source, $now, (string) $membre['email'], $now, (int) $ex['id'], $fid]);
        $id = (int) $ex['id'];
    } else {
        $id = 0;
        for ($i = 0; $i < 8 && $id === 0; $i++) {
            try {
                $pdo->prepare("INSERT INTO wsm_ai_sms_contacts (firma_id, magasin_id, nom, telephone, langue, source, accord_at, accord_par, stop_code, created_at, updated_at)
                               VALUES (?,?,?,?,?,?,?,?,?,?,?)")
                    ->execute([$fid, $magasin, $nom, $tel, $langue, $source, $now, (string) $membre['email'], wsm_ai_smsc_code(), $now, $now]);
                $id = (int) $pdo->lastInsertId();
            } catch (PDOException $e) {
                // Un doublon de numéro, né d'un appel simultané, repart sur la mise à jour.
                $st->execute([$fid, $tel]);
                if ($st->fetch()) return wsm_ai_smsc_enregistrer($pdo, $firma, $membre, $in);
                // Collision sur le code : nouveau tirage. Toute autre erreur est notée (sans numéro) et arrête la boucle.
                if (!str_contains($e->getMessage(), 'stop_code') && !str_contains($e->getMessage(), 'contacts_stop')) {
                    error_log('smsc: insertion d\'un contact refusée (entreprise ' . $fid . ', code ' . $e->getCode() . ')');
                    break;
                }
            }
        }
        if ($id === 0) return [false, wsm_ai_t('Enregistrement impossible. Réessayez.'), 0];
    }
    wsm_ai_journal($pdo, $fid, (string) $membre['email'], 'sms_contact_ajoute', wsm_ai_tel_masque($tel) . ' (' . $source . ')');
    return [true, wsm_ai_t('Contact enregistré.'), $id];
}

/** Désinscription par un membre. */
function wsm_ai_smsc_desinscrire(PDO $pdo, array $firma, array $membre, int $id): array {
    $fid = (int) $firma['id'];
    if (!wsm_ai_smsc_peut($pdo, $firma, $membre)) return [false, wsm_ai_t('Accès refusé.')];
    $c = wsm_ai_smsc_contact($pdo, $fid, $id);
    if (!$c) return [false, wsm_ai_t('Contact introuvable.')];
    if (empty($c['desinscrit_at'])) {
        $now = wsm_ai_maintenant();
        $u = $pdo->prepare("UPDATE wsm_ai_sms_contacts SET desinscrit_at = ?, desinscrit_par = ?, updated_at = ? WHERE id = ? AND firma_id = ? AND desinscrit_at IS NULL");
        $u->execute([$now, (string) $membre['email'], $now, $id, $fid]);
        if ($u->rowCount() === 1) wsm_ai_journal($pdo, $fid, (string) $membre['email'], 'sms_contact_desinscrit', wsm_ai_tel_masque((string) $c['telephone']));
    }
    return [true, wsm_ai_t('Contact désinscrit.')];
}

/** Efface la ligne : administrateurs seulement. */
function wsm_ai_smsc_effacer(PDO $pdo, array $firma, array $membre, int $id): array {
    $fid = (int) $firma['id'];
    if (!wsm_ai_peut($membre, 'admin')) return [false, wsm_ai_t('Réservé aux administrateurs.')];
    $c = wsm_ai_smsc_contact($pdo, $fid, $id);
    if (!$c) return [false, wsm_ai_t('Contact introuvable.')];
    $pdo->prepare("DELETE FROM wsm_ai_sms_contacts WHERE id = ? AND firma_id = ?")->execute([$id, $fid]);
    wsm_ai_journal($pdo, $fid, (string) $membre['email'], 'sms_contact_efface', wsm_ai_tel_masque((string) $c['telephone']));
    return [true, wsm_ai_t('Contact effacé.')];
}

/** Le contact d'un code STOP (format exact, sinon null), avec le nom de l'entreprise. */
function wsm_ai_smsc_par_code(PDO $pdo, string $code): ?array {
    if (!wsm_ai_smsc_code_valide($code)) return null;
    $st = $pdo->prepare("SELECT c.*, COALESCE(f.nom, '') AS firma_nom FROM wsm_ai_sms_contacts c LEFT JOIN wsm_ai_firmy f ON f.id = c.firma_id WHERE c.stop_code = ?");
    $st->execute([$code]);
    $c = $st->fetch() ?: null;
    // La base peut comparer sans tenir compte de la casse : le code doit être exact.
    return $c && hash_equals((string) $c['stop_code'], $code) ? $c : null;
}

/** Le lien STOP : désinscrit (une fois) et renvoie le contact ; null si le code est inconnu. */
function wsm_ai_smsc_stop(PDO $pdo, string $code): ?array {
    $c = wsm_ai_smsc_par_code($pdo, $code);
    if (!$c) return null;
    if (empty($c['desinscrit_at'])) {
        $now = wsm_ai_maintenant();
        $u = $pdo->prepare("UPDATE wsm_ai_sms_contacts SET desinscrit_at = ?, desinscrit_par = 'lien', updated_at = ? WHERE id = ? AND desinscrit_at IS NULL");
        $u->execute([$now, $now, (int) $c['id']]);
        if ($u->rowCount() === 1) wsm_ai_journal($pdo, (int) $c['firma_id'], 'lien', 'sms_contact_desinscrit', wsm_ai_tel_masque((string) $c['telephone']) . ' par le lien');
        $c = wsm_ai_smsc_par_code($pdo, $code);
    }
    return $c;
}

/** Accord posé et pas désinscrit. */
function wsm_ai_smsc_envoyable(array $contact): bool {
    return !empty($contact['accord_at']) && empty($contact['desinscrit_at']);
}
