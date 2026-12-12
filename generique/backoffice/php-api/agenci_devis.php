<?php
// ============================================================================
//  agenci_devis.php, le stockage des devis clients de l'espace Trooper :
//  les clients, les règles, les devis, la numérotation et les états.
//  Le calcul vit dans agenci_devis_regles.php (fonctions pures). Toute lecture
//  et toute écriture filtrent par firma_id. Montants en centimes, TVA en
//  points de base.
// ============================================================================
declare(strict_types=1);

const WSM_AI_DEVIS_PRIX_LIBRE_MAX = 100000000;
const WSM_AI_DEVIS_LANGUES = ['fr', 'pl', 'en', 'nl'];

/** Base d'avant les devis : les trois tables. */
function wsm_ai_devis_pret(PDO $pdo): void {
    static $fait = [];
    $k = spl_object_id($pdo);
    if (isset($fait[$k])) return;
    foreach (['wsm_ai_clients', 'wsm_ai_devis_regles', 'wsm_ai_devis'] as $t) {
        if (!wsm_table_exists($pdo, $t)) { wsm_apply_schema($pdo); break; }
    }
    // Base d'avant les règles gardées : la colonne ; un devis sans elle les prend à sa première lecture (wsm_ai_devis_habiller).
    wsm_ensure_columns($pdo, 'wsm_ai_devis', ['regles_json' => ['MEDIUMTEXT NULL', 'TEXT NULL']]);
    $fait[$k] = true;
}

function wsm_ai_devis_json($v): array {
    $a = is_string($v) && $v !== '' ? json_decode($v, true) : null;
    return is_array($a) ? $a : [];
}

function wsm_ai_devis_texte($v, int $max): string {
    return mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $max);
}

// ---------------------------------------------------------------------------
//  Les clients
// ---------------------------------------------------------------------------

function wsm_ai_client_ligne(array $r): array {
    foreach (['societe', 'contact', 'email', 'telephone', 'adresse', 'code_postal', 'ville', 'pays', 'numero_tva', 'tarif', 'langue'] as $k) $r[$k] = (string) ($r[$k] ?? '');
    $r['id'] = (int) $r['id'];
    $r['firma_id'] = (int) $r['firma_id'];
    $r['magasin_id'] = (int) ($r['magasin_id'] ?? 0);
    return $r;
}

/** @return list<array> */
function wsm_ai_clients(PDO $pdo, int $firmaId): array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_clients WHERE firma_id = ? ORDER BY societe, contact, id");
    $st->execute([$firmaId]);
    return array_map('wsm_ai_client_ligne', $st->fetchAll(PDO::FETCH_ASSOC));
}

function wsm_ai_client(PDO $pdo, int $firmaId, int $id): ?array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_clients WHERE firma_id = ? AND id = ?");
    $st->execute([$firmaId, $id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ? wsm_ai_client_ligne($r) : null;
}

/**
 * Crée ($id = 0) ou modifie un client. Une clé absente de $c garde sa valeur.
 * @return array{0: bool, 1: string, 2: int}
 */
function wsm_ai_client_ecrire(PDO $pdo, array $firma, array $membre, array $c, int $id = 0): array {
    if (!wsm_ai_cat_peut($pdo, $firma, $membre, 'utiliser')) return [false, wsm_ai_t('Action non autorisée.'), 0];
    $fid = (int) $firma['id'];
    $ex = $id > 0 ? wsm_ai_client($pdo, $fid, $id) : null;
    if ($id > 0 && $ex === null) return [false, wsm_ai_t('Client introuvable.'), 0];
    $max = ['societe' => 160, 'contact' => 160, 'email' => 200, 'telephone' => 40, 'adresse' => 255, 'code_postal' => 20, 'ville' => 120, 'pays' => 60, 'numero_tva' => 40];
    $v = [];
    foreach ($max as $k => $n) $v[$k] = array_key_exists($k, $c) ? wsm_ai_devis_texte($c[$k], $n) : ($ex[$k] ?? '');
    if ($v['societe'] === '' && $v['contact'] === '') return [false, wsm_ai_t('Indiquez une société ou un contact.'), 0];
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) return [false, wsm_ai_t('Adresse e-mail invalide.'), 0];
    $tarif = array_key_exists('tarif', $c) ? (string) $c['tarif'] : ($ex['tarif'] ?? 'pro');
    if (!in_array($tarif, ['pro', 'public'], true)) return [false, wsm_ai_t('Le tarif est « pro » ou « public ».'), 0];
    $langue = array_key_exists('langue', $c) ? (string) $c['langue'] : ($ex['langue'] ?? (string) ($firma['langue'] ?? 'fr'));
    if (!in_array($langue, WSM_AI_DEVIS_LANGUES, true)) $langue = 'fr';
    $magasin = array_key_exists('magasin_id', $c) ? max(0, (int) $c['magasin_id']) : (int) ($ex['magasin_id'] ?? 0);
    $now = wsm_ai_maintenant();
    if ($ex) {
        $pdo->prepare("UPDATE wsm_ai_clients SET societe=?, contact=?, email=?, telephone=?, adresse=?, code_postal=?, ville=?, pays=?, numero_tva=?, tarif=?, magasin_id=?, langue=?, updated_at=? WHERE firma_id=? AND id=?")
            ->execute([$v['societe'], $v['contact'], $v['email'], $v['telephone'], $v['adresse'], $v['code_postal'], $v['ville'], $v['pays'], $v['numero_tva'], $tarif, $magasin, $langue, $now, $fid, $id]);
        return [true, wsm_ai_t('Client enregistré.'), $id];
    }
    $pdo->prepare("INSERT INTO wsm_ai_clients (firma_id, societe, contact, email, telephone, adresse, code_postal, ville, pays, numero_tva, tarif, magasin_id, langue, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$fid, $v['societe'], $v['contact'], $v['email'], $v['telephone'], $v['adresse'], $v['code_postal'], $v['ville'], $v['pays'], $v['numero_tva'], $tarif, $magasin, $langue, $now, $now]);
    return [true, wsm_ai_t('Client enregistré.'), (int) $pdo->lastInsertId()];
}

// ---------------------------------------------------------------------------
//  Les règles
// ---------------------------------------------------------------------------

/** Les règles d'une entreprise, normalisées ; les défauts si rien n'est écrit. */
function wsm_ai_devis_regles(PDO $pdo, int $firmaId): array {
    $st = $pdo->prepare("SELECT contenu_json FROM wsm_ai_devis_regles WHERE firma_id = ?");
    $st->execute([$firmaId]);
    return wsm_ai_devis_regles_normaliser(wsm_ai_devis_json($st->fetchColumn() ?: ''));
}

/**
 * Écrit les règles (administrateurs). Une clé absente de $in garde sa valeur.
 * @return array{0: bool, 1: string}
 */
function wsm_ai_devis_regles_ecrire(PDO $pdo, array $firma, array $membre, array $in): array {
    if ((int) ($membre['firma_id'] ?? 0) !== (int) ($firma['id'] ?? -1) || !wsm_ai_peut($membre, 'admin')) return [false, wsm_ai_t('Action réservée aux administrateurs.')];
    $fid = (int) $firma['id'];
    if (isset($in['accord_membre_id']) && (int) $in['accord_membre_id'] > 0) {
        $ok = false;
        foreach (wsm_ai_membres($pdo, $fid) as $m) if ((int) $m['id'] === (int) $in['accord_membre_id']) $ok = true;
        if (!$ok) return [false, wsm_ai_t('La personne qui donne l\'accord doit faire partie de l\'équipe.')];
    }
    $regles = wsm_ai_devis_regles_normaliser($in + wsm_ai_devis_regles($pdo, $fid));
    $json = json_encode($regles, JSON_UNESCAPED_UNICODE);
    $now = wsm_ai_maintenant();
    $st = $pdo->prepare("UPDATE wsm_ai_devis_regles SET contenu_json = ?, updated_at = ?, updated_by = ? WHERE firma_id = ?");
    $st->execute([$json, $now, (string) $membre['email'], $fid]);
    if ($st->rowCount() === 0) {
        $ex = $pdo->prepare("SELECT 1 FROM wsm_ai_devis_regles WHERE firma_id = ?");
        $ex->execute([$fid]);
        if (!$ex->fetchColumn()) $pdo->prepare("INSERT INTO wsm_ai_devis_regles (firma_id, contenu_json, updated_at, updated_by) VALUES (?,?,?,?)")->execute([$fid, $json, $now, (string) $membre['email']]);
    }
    wsm_ai_journal($pdo, $fid, (string) $membre['email'], 'devis_regles_modifiees', implode(',', array_keys($in)));
    return [true, wsm_ai_t('Règles des devis enregistrées.')];
}

// ---------------------------------------------------------------------------
//  Les textes des contrôles (réutilisés par les pages)
// ---------------------------------------------------------------------------

/** Les mentions de l'entreprise, en français lisible. */
function wsm_ai_devis_mention_texte(string $cle): string {
    return match ($cle) {
        'raison' => wsm_ai_t('raison sociale'),
        'adresse' => wsm_ai_t('adresse'),
        'tva' => wsm_ai_t('numéro de TVA'),
        'iban' => wsm_ai_t('IBAN'),
        default => $cle,
    };
}

/** Un contrôle ({niveau, cle, args}) en une phrase courte. */
function wsm_ai_devis_controle_texte(array $c): string {
    $a = $c['args'] ?? [];
    $a0 = (string) ($a[0] ?? '');
    switch ($c['cle'] ?? '') {
        case 'prix_non_chiffre': return wsm_ai_t('prix manquant pour %s', $a0);
        case 'prix_change': return wsm_ai_t('le tarif a changé pour %s', $a0);
        case 'produit_retire': return wsm_ai_t('produit retiré de la liste : %s', $a0);
        case 'prix_ok': return wsm_ai_t('prix à jour');
        case 'tva_manquante': return wsm_ai_t('TVA manquante pour %s', $a0);
        case 'tva_ok': return wsm_ai_t('TVA renseignée');
        case 'remise_accord':
            $qui = trim((string) ($a[1] ?? ''));
            return $qui !== '' ? wsm_ai_t('remise de %s %% : accord de %s requis', $a0, $qui) : wsm_ai_t('remise de %s %% : accord d\'un administrateur requis', $a0);
        case 'remise_ok': return wsm_ai_t('remise dans les règles');
        case 'mentions_manquantes':
            return wsm_ai_t('mentions de l\'entreprise à compléter (%s)', implode(', ', array_map('wsm_ai_devis_mention_texte', array_map('trim', explode(',', $a0)))));
        case 'mentions_ok': return wsm_ai_t('mentions de l\'entreprise complètes');
        case 'client_incomplet': return $a0 === 'adresse' ? wsm_ai_t('adresse du client manquante') : wsm_ai_t('nom du client manquant');
        case 'total_nul': return wsm_ai_t('le total est nul');
        case 'perime': return wsm_ai_t('la date de validité est dépassée');
    }
    return (string) ($c['cle'] ?? '');
}

// ---------------------------------------------------------------------------
//  Les devis
// ---------------------------------------------------------------------------

/** Les lignes de produits de l'entreprise, par id (inactifs compris). */
function wsm_ai_devis_produits_index(PDO $pdo, int $firmaId): array {
    $o = [];
    foreach (wsm_ai_produits($pdo, $firmaId, false) as $p) $o[$p['id']] = $p;
    return $o;
}

/** Le nom de la personne qui donne l'accord de remise, ou ''. */
function wsm_ai_devis_accord_nom(PDO $pdo, int $firmaId, array $regles): string {
    $id = (int) ($regles['accord_membre_id'] ?? 0);
    if ($id <= 0) return '';
    foreach (wsm_ai_membres($pdo, $firmaId) as $m) {
        if ((int) $m['id'] === $id) return trim((string) $m['nom']) !== '' ? (string) $m['nom'] : (string) $m['email'];
    }
    return '';
}

function wsm_ai_devis_options(array $row): array {
    return ['recurrence' => $row['recurrence'], 'livraisons_mois' => $row['livraisons_mois'], 'remise_pct' => $row['remise_pct'], 'livraison' => $row['livraison']];
}

/** Le devis décodé, avec son calcul et ses contrôles, à partir d'une ligne de base. */
function wsm_ai_devis_habiller(PDO $pdo, array $r): array {
    $fid = (int) $r['firma_id'];
    $d = [
        'id' => (int) $r['id'], 'firma_id' => $fid, 'marque_id' => (int) $r['marque_id'], 'magasin_id' => (int) $r['magasin_id'],
        'numero' => (string) $r['numero'], 'client_id' => (int) $r['client_id'], 'client' => wsm_ai_devis_json($r['client_json'] ?? ''),
        'titre' => (string) $r['titre'], 'demande' => (string) $r['demande'], 'intro' => (string) $r['intro'],
        'conditions' => wsm_ai_devis_json($r['conditions_json'] ?? ''), 'lignes' => array_values(wsm_ai_devis_json($r['lignes_json'] ?? '')),
        'recurrence' => (string) $r['recurrence'], 'livraisons_mois' => (int) $r['livraisons_mois'], 'livraison' => (int) $r['livraison'] === 1,
        'remise_pct' => (int) $r['remise_pct'], 'langue' => (string) $r['langue'], 'statut' => (string) $r['statut'],
        'valide_jusqu' => $r['valide_jusqu'] ? substr((string) $r['valide_jusqu'], 0, 10) : '',
        'total_ht_cents' => (int) $r['total_ht_cents'], 'created_at' => (string) $r['created_at'], 'updated_at' => (string) $r['updated_at'],
        'updated_by' => (string) $r['updated_by'],
    ];
    // Le paiement par défaut écrit en toutes lettres par une base d'avant : le défaut, traduit au rendu.
    if (($d['conditions']['paiement'] ?? null) === WSM_AI_DEVIS_PAIEMENT_DEFAUT) $d['conditions']['paiement'] = '';
    // Les règles de son calcul, gardées. Un devis d'avant qui n'en a pas prend celles du moment, une fois, et les garde.
    $gardees = wsm_ai_devis_json($r['regles_json'] ?? '');
    if (!$gardees) {
        $gardees = wsm_ai_devis_regles($pdo, $fid);
        $pdo->prepare("UPDATE wsm_ai_devis SET regles_json = ? WHERE firma_id = ? AND id = ? AND (regles_json IS NULL OR regles_json = '')")
            ->execute([wsm_ai_devis_regles_json($gardees), $fid, $d['id']]);
    }
    $d['regles'] = wsm_ai_devis_regles_normaliser($gardees);
    $d['etat'] = wsm_ai_devis_etat($d, date('Y-m-d'));
    return $d;
}

/** Les règles gardées avec un devis, en JSON. */
function wsm_ai_devis_regles_json(array $regles): string {
    return json_encode(wsm_ai_devis_regles_normaliser($regles), JSON_UNESCAPED_UNICODE);
}

/** Ce qu'un enregistrement peut changer d'un devis, pour savoir s'il a changé quelque chose. */
function wsm_ai_devis_empreinte(array $d): string {
    $k = ['client_id', 'client', 'magasin_id', 'titre', 'demande', 'intro', 'conditions', 'lignes', 'recurrence', 'livraisons_mois', 'livraison', 'remise_pct', 'langue'];
    return json_encode(array_intersect_key($d, array_flip($k)), JSON_UNESCAPED_UNICODE);
}

/** Calcul et contrôles d'un devis décodé (sans écriture), avec les règles gardées par le devis. */
function wsm_ai_devis_evaluer(PDO $pdo, array $d, ?array $regles = null): array {
    $fid = (int) $d['firma_id'];
    $regles ??= $d['regles'] ?? wsm_ai_devis_regles($pdo, $fid);
    $calc = wsm_ai_devis_calculer($d['lignes'], $regles, ['recurrence' => $d['recurrence'], 'livraisons_mois' => $d['livraisons_mois'], 'remise_pct' => $d['remise_pct'], 'livraison' => $d['livraison']]);
    $tarif = (string) ($d['client']['tarif'] ?? 'public');
    $produits = null;
    $actuels = [];
    foreach ($d['lignes'] as $l) {
        if (($l['type'] ?? '') !== 'produit') continue;
        $produits ??= wsm_ai_devis_produits_index($pdo, $fid);
        $id = (int) ($l['produit_id'] ?? 0);
        $p = $produits[$id] ?? null;
        if ($p === null || (int) $p['actif'] !== 1) $actuels[$id] = null;                 // retiré ou inactif
        elseif (($px = wsm_ai_devis_prix_tarif($p, $tarif)) !== null) $actuels[$id] = $px;   // sans prix à ce tarif : aucune clé
    }
    $firma = wsm_ai_firma($pdo, $fid) ?? [];
    $controles = wsm_ai_devis_controles(
        ['lignes' => $d['lignes'], 'remise_pct' => $d['remise_pct'], 'client' => $d['client'], 'valide_jusqu' => $d['valide_jusqu']],
        $calc, $regles + ['accord_nom' => wsm_ai_devis_accord_nom($pdo, $fid, $regles)],
        ['mentions' => wsm_ai_firma_mentions($firma), 'tarifs_actuels' => $actuels, 'jour' => date('Y-m-d')]);
    return [$calc, $controles];
}

function wsm_ai_devis_un(PDO $pdo, int $firmaId, int $id): ?array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_devis WHERE firma_id = ? AND id = ?");
    $st->execute([$firmaId, $id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) return null;
    $d = wsm_ai_devis_habiller($pdo, $r);
    [$d['calc'], $d['controles']] = wsm_ai_devis_evaluer($pdo, $d);
    return $d;
}

/** Les devis d'une entreprise, du plus récent au plus ancien (sans calcul : le total stocké). */
function wsm_ai_devis_liste(PDO $pdo, int $firmaId): array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_devis WHERE firma_id = ? ORDER BY id DESC");
    $st->execute([$firmaId]);
    return array_map(fn($r) => wsm_ai_devis_habiller($pdo, $r), $st->fetchAll(PDO::FETCH_ASSOC));
}

/** L'état affiché : « expire » pour un devis prêt ou envoyé dont la validité est passée. */
function wsm_ai_devis_etat(array $d, string $jour): string {
    $s = (string) ($d['statut'] ?? '');
    $j = (string) ($d['valide_jusqu'] ?? '');
    return (in_array($s, ['pret', 'envoye'], true) && $j !== '' && substr($j, 0, 10) < $jour) ? 'expire' : $s;
}

/** Ce que le client donne au devis : la copie figée de sa fiche. */
function wsm_ai_devis_client_copie(array $c): array {
    return array_intersect_key($c, array_flip(['id', 'societe', 'contact', 'email', 'telephone', 'adresse', 'code_postal', 'ville', 'pays', 'numero_tva', 'tarif', 'langue']));
}

/** Insère le devis avec le prochain numéro de l'entreprise pour l'année ; un seul nouvel essai sur conflit. */
function wsm_ai_devis_inserer(PDO $pdo, int $fid, string $prefixe, array $v): int {
    $an = date('Y');
    $debut = "$prefixe-$an-";
    for ($essai = 0; $essai < 2; $essai++) {
        $propre = !$pdo->inTransaction();
        if ($propre) $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT numero FROM wsm_ai_devis WHERE firma_id = ? AND numero LIKE ?");
            $st->execute([$fid, $debut . '%']);
            $max = 0;
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $n) {
                if (preg_match('/^' . preg_quote($debut, '/') . '(\d+)$/', (string) $n, $m)) $max = max($max, (int) $m[1]);
            }
            $numero = $debut . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
            $cols = array_merge(['firma_id' => $fid, 'numero' => $numero], $v);
            $pdo->prepare("INSERT INTO wsm_ai_devis (" . implode(', ', array_keys($cols)) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")")->execute(array_values($cols));
            $id = (int) $pdo->lastInsertId();
            if ($propre) $pdo->commit();
            return $id;
        } catch (PDOException $e) {
            if ($propre && $pdo->inTransaction()) $pdo->rollBack();
            if ($essai === 0 && $propre && ($e->getCode() === '23000' || stripos($e->getMessage(), 'unique') !== false || stripos($e->getMessage(), 'duplicate') !== false)) continue;
            throw $e;
        }
    }
    throw new RuntimeException('numerotation');
}

/**
 * Crée un devis « brouillon » : numéro, validité, copie du client, conditions des règles.
 * @return array{0: bool, 1: string, 2: int}
 */
function wsm_ai_devis_creer(PDO $pdo, array $firma, array $membre, array $e): array {
    if (!wsm_ai_cat_peut($pdo, $firma, $membre, 'utiliser')) return [false, wsm_ai_t('Action non autorisée.'), 0];
    $fid = (int) $firma['id'];
    $client = null;
    if ((int) ($e['client_id'] ?? 0) > 0) {
        $client = wsm_ai_client($pdo, $fid, (int) $e['client_id']);
        if ($client === null) return [false, wsm_ai_t('Client introuvable.'), 0];
    }
    $regles = wsm_ai_devis_regles($pdo, $fid);
    $langue = (string) ($e['langue'] ?? ($client['langue'] ?? ($firma['langue'] ?? 'fr')));
    if (!in_array($langue, WSM_AI_DEVIS_LANGUES, true)) $langue = 'fr';
    $cond = ['validite' => (string) $regles['validite_jours'], 'paiement' => $regles['paiement'], 'debut' => '', 'livraison_txt' => '',
             'prix_fermes' => (string) $regles['prix_fermes_mois'], 'modification' => ''];
    $now = wsm_ai_maintenant();
    try {
        $id = wsm_ai_devis_inserer($pdo, $fid, (string) $regles['prefixe'], [
            'marque_id' => (int) ($firma['marque_id'] ?? 0), 'magasin_id' => (int) ($client['magasin_id'] ?? 0),
            'client_id' => (int) ($client['id'] ?? 0), 'client_json' => json_encode($client ? wsm_ai_devis_client_copie($client) : new stdClass(), JSON_UNESCAPED_UNICODE),
            'titre' => wsm_ai_devis_texte($e['titre'] ?? '', 200), 'demande' => wsm_ai_devis_texte($e['demande'] ?? '', 5000), 'intro' => wsm_ai_devis_texte($e['intro'] ?? '', 5000),
            'conditions_json' => json_encode($cond, JSON_UNESCAPED_UNICODE), 'lignes_json' => '[]', 'regles_json' => wsm_ai_devis_regles_json($regles), 'langue' => $langue, 'statut' => 'brouillon',
            'valide_jusqu' => date('Y-m-d', strtotime('+' . (int) $regles['validite_jours'] . ' days')),
            'created_at' => $now, 'updated_at' => $now, 'updated_by' => (string) $membre['email'],
        ]);
    } catch (Throwable $x) {
        error_log('[trooper] devis, numérotation : ' . $x->getMessage());
        return [false, wsm_ai_t('Le devis n\'a pas pu être créé : réessayez.'), 0];
    }
    wsm_ai_journal($pdo, $fid, (string) $membre['email'], 'devis_cree', (string) $id);
    return [true, wsm_ai_t('Devis créé.'), $id];
}

/** Un entier de saisie (nombre ou texte numérique entier), ou null. */
function wsm_ai_devis_entier($v): ?int {
    if (is_int($v)) return $v;
    if (is_string($v) && preg_match('/^\s*-?\d+\s*$/', $v)) return (int) $v;
    if (is_float($v) && $v == floor($v)) return (int) $v;
    return null;
}

/**
 * Modifie un devis. Valide tout avant d'écrire : un refus ne change rien. Un devis enregistré
 * se chiffre avec les règles du moment, qu'il garde ; un devis « Prêt » modifié repasse brouillon,
 * mais un enregistrement qui ne change rien le laisse « Prêt », tel quel.
 * Champs : client_id, magasin_id, titre, demande, intro, langue, conditions, recurrence, livraisons_mois,
 * livraison, lignes, retirer, ajouter, remise_pct.
 * @return array{0: bool, 1: string}
 */
function wsm_ai_devis_maj(PDO $pdo, array $firma, array $membre, int $id, array $e): array {
    if (!wsm_ai_cat_peut($pdo, $firma, $membre, 'utiliser')) return [false, wsm_ai_t('Action non autorisée.')];
    $fid = (int) $firma['id'];
    $st = $pdo->prepare("SELECT * FROM wsm_ai_devis WHERE firma_id = ? AND id = ?");
    $st->execute([$fid, $id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return [false, wsm_ai_t('Devis introuvable.')];
    $d = wsm_ai_devis_habiller($pdo, $row);
    if (in_array($d['statut'], ['envoye', 'accepte', 'refuse'], true)) return [false, wsm_ai_t('Ce devis est envoyé : il ne se modifie plus.')];
    $empreinte = wsm_ai_devis_empreinte($d);
    $regles = wsm_ai_devis_regles($pdo, $fid);
    $etaitBrouillon = $d['statut'] === 'brouillon';

    // Le client.
    $tarifAvant = (string) ($d['client']['tarif'] ?? 'public');
    if (array_key_exists('client_id', $e)) {
        $cid = (int) $e['client_id'];
        if ($cid !== $d['client_id']) {
            $c = $cid > 0 ? wsm_ai_client($pdo, $fid, $cid) : null;
            if ($cid > 0 && $c === null) return [false, wsm_ai_t('Client introuvable.')];
            $d['client_id'] = $cid;
            $d['client'] = $c ? wsm_ai_devis_client_copie($c) : [];
            $d['magasin_id'] = (int) ($c['magasin_id'] ?? 0);
            $etaitBrouillon = false;   // la copie vient d'être prise
        }
    }
    if ($etaitBrouillon && $d['client_id'] > 0) {
        $c = wsm_ai_client($pdo, $fid, $d['client_id']);
        if ($c) $d['client'] = wsm_ai_devis_client_copie($c);
    }

    // Le magasin qui livre : un magasin visible de l'entreprise, ou aucun.
    if (array_key_exists('magasin_id', $e)) {
        $mg = wsm_ai_devis_entier($e['magasin_id']) ?? -1;
        if ($mg < 0 || ($mg > 0 && wsm_ai_magasin($pdo, $firma, $mg) === null)) return [false, wsm_ai_t('Magasin introuvable.')];
        $d['magasin_id'] = $mg;
    }

    // Le tarif a changé : toutes les lignes produits sont rechiffrées (jamais de prix public pour un client pro).
    if ((string) ($d['client']['tarif'] ?? 'public') !== $tarifAvant) {
        $tarifNouveau = (string) ($d['client']['tarif'] ?? 'public');
        $index = wsm_ai_devis_produits_index($pdo, $fid);
        foreach ($d['lignes'] as $i => $l) {
            $p = $index[(int) ($l['produit_id'] ?? 0)] ?? null;
            if (($l['type'] ?? '') !== 'produit' || $p === null || (int) $p['actif'] !== 1) continue;
            $d['lignes'][$i]['prix_cents'] = wsm_ai_devis_prix_tarif($p, $tarifNouveau);
            $d['lignes'][$i]['tva_bp'] = wsm_ai_devis_tva($p, $regles);
        }
    }

    // Les textes.
    foreach (['titre' => 200, 'demande' => 5000, 'intro' => 5000] as $k => $n) if (array_key_exists($k, $e)) $d[$k] = wsm_ai_devis_texte($e[$k], $n);
    if (array_key_exists('langue', $e)) {
        if (!in_array((string) $e['langue'], WSM_AI_DEVIS_LANGUES, true)) return [false, wsm_ai_t('Langue inconnue.')];
        $d['langue'] = (string) $e['langue'];
    }
    $jours = null;   // la validité recomptée d'aujourd'hui, si le devis s'enregistre
    if (is_array($e['conditions'] ?? null)) {
        foreach (['validite' => 10, 'paiement' => 160, 'debut' => 160, 'livraison_txt' => 400, 'prix_fermes' => 10, 'modification' => 400] as $k => $n) {
            if (array_key_exists($k, $e['conditions'])) $d['conditions'][$k] = wsm_ai_devis_texte($e['conditions'][$k], $n);
        }
        if (($d['conditions']['paiement'] ?? null) === WSM_AI_DEVIS_PAIEMENT_DEFAUT) $d['conditions']['paiement'] = '';
        $j = wsm_ai_devis_entier($e['conditions']['validite'] ?? null);
        if ($j !== null && $j >= 1 && $j <= 365) $jours = $j;
    }

    // La récurrence, les livraisons.
    if (array_key_exists('recurrence', $e)) {
        if (!in_array($e['recurrence'], ['une_fois', 'livraison'], true)) return [false, wsm_ai_t('Récurrence inconnue.')];
        $d['recurrence'] = $e['recurrence'];
    }
    if (array_key_exists('livraisons_mois', $e)) {
        $n = wsm_ai_devis_entier($e['livraisons_mois']);
        if ($n === null || $n < 1 || $n > WSM_AI_DEVIS_LIVRAISONS_MAX) return [false, wsm_ai_t('Le nombre de livraisons par mois va de 1 à %d.', WSM_AI_DEVIS_LIVRAISONS_MAX)];
        $d['livraisons_mois'] = $n;
    }
    if (array_key_exists('livraison', $e)) $d['livraison'] = !empty($e['livraison']);

    // Les lignes : modifier, retirer, ajouter.
    $lignes = $d['lignes'];
    $nb = count($lignes);
    if (is_array($e['lignes'] ?? null)) {
        foreach ($e['lignes'] as $i => $m) {
            if (!is_int($i) && !(is_string($i) && ctype_digit($i))) return [false, wsm_ai_t('Ligne introuvable.')];
            $i = (int) $i;
            if ($i < 0 || $i >= $nb || !is_array($m)) return [false, wsm_ai_t('Ligne introuvable.')];
            if (array_key_exists('qte', $m)) {
                $q = wsm_ai_devis_entier($m['qte']);
                if ($q === null || $q < 1 || $q > WSM_AI_DEVIS_QTE_MAX) return [false, wsm_ai_t('La quantité va de 1 à %d.', WSM_AI_DEVIS_QTE_MAX)];
                $lignes[$i]['qte'] = $q;
            }
            if (array_key_exists('option', $m)) $lignes[$i]['option'] = !empty($m['option']);
        }
    }
    if (array_key_exists('retirer', $e)) {
        $idx = is_array($e['retirer']) ? $e['retirer'] : [$e['retirer']];
        $sup = [];
        foreach ($idx as $i) {
            $i = wsm_ai_devis_entier($i);
            if ($i === null || $i < 0 || $i >= $nb) return [false, wsm_ai_t('Ligne introuvable.')];
            $sup[$i] = true;
        }
        $lignes = array_values(array_diff_key($lignes, $sup));
    }
    if (is_array($e['ajouter'] ?? null)) {
        $a = $e['ajouter'];
        $q = wsm_ai_devis_entier($a['qte'] ?? 1);
        if ($q === null || $q < 1 || $q > WSM_AI_DEVIS_QTE_MAX) return [false, wsm_ai_t('La quantité va de 1 à %d.', WSM_AI_DEVIS_QTE_MAX)];
        $option = !empty($a['option']);
        if (isset($a['produit_id'])) {
            $p = wsm_ai_devis_produits_index($pdo, $fid)[(int) $a['produit_id']] ?? null;
            if ($p === null || (int) $p['actif'] !== 1) return [false, wsm_ai_t('Produit inconnu.')];
            $prix = wsm_ai_devis_prix_tarif($p, (string) ($d['client']['tarif'] ?? 'public'));
            $lignes[] = ['type' => 'produit', 'produit_id' => (int) $p['id'], 'ref' => $p['ref'], 'libelle' => $p['nom'], 'categorie' => $p['categorie'], 'unite' => $p['unite'],
                         'qte' => $q, 'prix_cents' => $prix, 'tva_bp' => wsm_ai_devis_tva($p, $regles), 'option' => $option];
        } else {
            $lib = wsm_ai_devis_texte($a['libelle'] ?? '', 200);
            if ($lib === '') return [false, wsm_ai_t('Indiquez le libellé de la ligne.')];
            $prix = wsm_ai_devis_entier($a['prix_cents'] ?? null);
            if ($prix === null || $prix < 0 || $prix > WSM_AI_DEVIS_PRIX_LIBRE_MAX) return [false, wsm_ai_t('Le prix de la ligne est hors limites.')];
            $tva = wsm_ai_devis_entier($a['tva_bp'] ?? null);
            if ($tva === null || $tva < 0 || $tva > 10000) return [false, wsm_ai_t('La TVA de la ligne est hors limites.')];
            $lignes[] = ['type' => 'libre', 'libelle' => $lib, 'qte' => $q, 'prix_cents' => $prix, 'tva_bp' => $tva, 'option' => $option];
        }
    }
    $d['lignes'] = $lignes;

    // La remise : au plus le plafond avec accord, calculé sur les lignes d'après.
    if (array_key_exists('remise_pct', $e)) {
        $r = wsm_ai_devis_entier($e['remise_pct']);
        if ($r === null || $r < 0) return [false, wsm_ai_t('La remise ne peut pas être négative.')];
        $d['remise_pct'] = $r;
    }
    // « Prêt » et rien de changé : rien ne s'écrit, il reste « Prêt » avec ses règles et sa validité.
    if ($d['statut'] === 'pret' && wsm_ai_devis_empreinte($d) === $empreinte) return [true, wsm_ai_t('Devis enregistré.')];
    if ($jours !== null) $d['valide_jusqu'] = date('Y-m-d', strtotime("+$jours days"));
    $calc = wsm_ai_devis_calculer($d['lignes'], $regles, ['recurrence' => $d['recurrence'], 'livraisons_mois' => $d['livraisons_mois'], 'remise_pct' => $d['remise_pct'], 'livraison' => $d['livraison']]);
    if ($d['remise_pct'] > (int) $calc['plafonds']['avec_accord']) return [false, wsm_ai_t('La remise dépasse le plafond de %d %% (accord compris).', (int) $calc['plafonds']['avec_accord'])];

    $statut = $d['statut'] === 'pret' ? 'brouillon' : $d['statut'];
    $pdo->prepare("UPDATE wsm_ai_devis SET client_id=?, client_json=?, magasin_id=?, titre=?, demande=?, intro=?, conditions_json=?, lignes_json=?, regles_json=?, recurrence=?, livraisons_mois=?, livraison=?, remise_pct=?, langue=?, statut=?, valide_jusqu=?, total_ht_cents=?, updated_at=?, updated_by=? WHERE firma_id=? AND id=?")
        ->execute([$d['client_id'], json_encode($d['client'] ?: new stdClass(), JSON_UNESCAPED_UNICODE), $d['magasin_id'], $d['titre'], $d['demande'], $d['intro'],
                   json_encode($d['conditions'], JSON_UNESCAPED_UNICODE), json_encode($d['lignes'], JSON_UNESCAPED_UNICODE), wsm_ai_devis_regles_json($regles), $d['recurrence'], $d['livraisons_mois'],
                   $d['livraison'] ? 1 : 0, $d['remise_pct'], $d['langue'], $statut, $d['valide_jusqu'] !== '' ? $d['valide_jusqu'] : null, (int) $calc['ht'],
                   wsm_ai_maintenant(), (string) $membre['email'], $fid, $id]);
    return [true, wsm_ai_t('Devis enregistré.')];
}

/** Les états où un devis peut passer depuis $statut (l'atelier n'offre que ceux-là). @return list<string> */
function wsm_ai_devis_passages(string $statut): array {
    return ['brouillon' => ['pret'], 'pret' => ['brouillon', 'envoye'], 'envoye' => ['accepte', 'refuse']][$statut] ?? [];
}

/**
 * Change l'état (droit « valider »). « Prêt » est refusé tant qu'un contrôle est une alerte.
 * @return array{0: bool, 1: string}
 */
function wsm_ai_devis_statut(PDO $pdo, array $firma, array $membre, int $id, string $statut): array {
    if (!wsm_ai_cat_peut($pdo, $firma, $membre, 'valider')) return [false, wsm_ai_t('Action non autorisée.')];
    $fid = (int) $firma['id'];
    $d = wsm_ai_devis_un($pdo, $fid, $id);
    if ($d === null) return [false, wsm_ai_t('Devis introuvable.')];
    if (!in_array($statut, wsm_ai_devis_passages($d['statut']), true)) return [false, wsm_ai_t('Ce changement d\'état n\'est pas possible.')];
    if ($statut === 'pret') {
        $alertes = array_values(array_filter($d['controles'], fn($c) => $c['niveau'] === 'alerte'));
        if ($alertes) return [false, wsm_ai_t('Corrigez d\'abord : %s.', implode(' ; ', array_map('wsm_ai_devis_controle_texte', $alertes)))];
    }
    $pdo->prepare("UPDATE wsm_ai_devis SET statut = ?, updated_at = ?, updated_by = ? WHERE firma_id = ? AND id = ?")
        ->execute([$statut, wsm_ai_maintenant(), (string) $membre['email'], $fid, $id]);
    wsm_ai_journal($pdo, $fid, (string) $membre['email'], 'devis_' . $statut, $d['numero']);
    return [true, wsm_ai_t('État du devis modifié.')];
}
