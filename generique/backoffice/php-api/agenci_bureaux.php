<?php
// ============================================================================
//  agenci_bureaux.php, les bureaux de l'assistant Commercial (Trooper, lot 2) :
//  la connexion « Cockpit du réseau » (une par marque, jeton chiffré) et la
//  correspondance entre les magasins Trooper et ceux du cockpit.
//  12/12/2026. Le jeton n'est jamais réaffiché, journalisé ni passé à une page :
//  seules ses 4 dernières lettres (secret_fin) sortent d'ici.
// ============================================================================
declare(strict_types=1);

const WSM_AI_BUREAUX_JETON_MIN = 32;

/** Base d'avant les bureaux : la table de la connexion et la colonne de correspondance des magasins. */
function wsm_ai_bureaux_pret(PDO $pdo): void {
    static $fait = [];
    $k = spl_object_id($pdo);
    if (isset($fait[$k])) return;
    if (!wsm_table_exists($pdo, 'wsm_ai_bureaux_cockpit') || !wsm_table_exists($pdo, 'wsm_ai_bureaux')) wsm_apply_schema($pdo);
    wsm_ensure_columns($pdo, 'wsm_ai_magasins', ['cockpit_shop' => ["VARCHAR(40) NOT NULL DEFAULT ''", "TEXT NOT NULL DEFAULT ''"]]);
    $fait[$k] = true;
}

/** La connexion de la marque de ce client (franchisé compris), sans le jeton ; null s'il n'y en a pas. */
function wsm_ai_bureaux_connexion(PDO $pdo, array $firma): ?array {
    $marque = wsm_ai_marque_de($pdo, $firma);
    if (!$marque) return null;
    $st = $pdo->prepare("SELECT marque_id, base_url, secret_fin, statut, lu_at, lu_msg, prochain_at, lectures_json, membre_id, updated_at FROM wsm_ai_bureaux_cockpit WHERE marque_id = ?");
    $st->execute([(int) $marque['id']]);
    return $st->fetch() ?: null;
}

/** Le siège de la marque, administrateur : seul à régler la connexion et la correspondance. Renvoie [marque ou null, message]. */
function wsm_ai_bureaux_reglage_droit(PDO $pdo, array $firma, array $membre): array {
    $marque = wsm_ai_marque_de($pdo, $firma);
    if (!$marque || !wsm_ai_marque_proprietaire($marque, $firma)
        || (int) ($membre['firma_id'] ?? 0) !== (int) $firma['id'] || !wsm_ai_peut($membre, 'admin')) {
        return [null, wsm_ai_t('Seul le siège de la marque règle cette connexion.')];
    }
    return [$marque, ''];
}

/** Enregistre l'adresse et le jeton du cockpit. Jeton vide : celui qui est rangé reste. [ok, message] */
function wsm_ai_bureaux_connexion_enregistrer(PDO $pdo, array $firma, array $membre, string $baseUrl, string $jeton): array {
    [$marque, $msg] = wsm_ai_bureaux_reglage_droit($pdo, $firma, $membre);
    if (!$marque) return [false, $msg];
    $url = rtrim(trim($baseUrl), '/');
    [$okU, $msgU] = wsm_ai_api_cible($url);
    if (!$okU) return [false, $msgU];
    $jeton = trim($jeton);
    $mid = (int) $marque['id'];
    $st = $pdo->prepare("SELECT base_url FROM wsm_ai_bureaux_cockpit WHERE marque_id = ?");
    $st->execute([$mid]);
    $avant = $st->fetchColumn();
    $now = wsm_ai_maintenant();
    if ($jeton === '') {
        if ($avant === false) return [false, wsm_ai_t('Le jeton compte au moins %d caractères.', WSM_AI_BUREAUX_JETON_MIN)];
        // Le jeton rangé ne suit jamais une autre adresse : il serait envoyé à un autre serveur.
        if ($avant !== $url) return [false, wsm_ai_t("Nouvelle adresse\u{A0}: saisissez de nouveau le jeton.")];
    } else {
        if (strlen($jeton) < WSM_AI_BUREAUX_JETON_MIN) return [false, wsm_ai_t('Le jeton compte au moins %d caractères.', WSM_AI_BUREAUX_JETON_MIN)];
        // ASCII visible, sans espace ni saut de ligne : le jeton part tel quel dans un en-tête.
        if (!preg_match('/^[\x21-\x7E]{32,512}$/D', $jeton)) return [false, wsm_ai_t('Le jeton contient des caractères non permis.')];
        $chiffre = wsm_ai_chiffrer($jeton);
        $fin = mb_substr($jeton, -4);
        if ($avant === false) {
            $pdo->prepare("INSERT INTO wsm_ai_bureaux_cockpit (marque_id, base_url, secret, secret_fin, statut, membre_id, updated_at) VALUES (?,?,?,?, 'a_tester', ?, ?)")
                ->execute([$mid, $url, $chiffre, $fin, (int) ($membre['id'] ?? 0), $now]);
        } else {
            $pdo->prepare("UPDATE wsm_ai_bureaux_cockpit SET base_url = ?, secret = ?, secret_fin = ?, statut = 'a_tester', membre_id = ?, updated_at = ? WHERE marque_id = ?")
                ->execute([$url, $chiffre, $fin, (int) ($membre['id'] ?? 0), $now, $mid]);
        }
    }
    wsm_ai_journal($pdo, (int) $firma['id'], (string) ($membre['email'] ?? ''), 'bureaux_connexion', 'Cockpit du réseau, ' . (string) parse_url($url, PHP_URL_HOST));
    return [true, wsm_ai_t('Connexion enregistrée.')];
}

/** La ligne complète (avec le jeton chiffré), pour appeler le cockpit : jamais rendue à une page. */
function wsm_ai_bureaux_connexion_complete(PDO $pdo, int $marqueId): ?array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_bureaux_cockpit WHERE marque_id = ?");
    $st->execute([$marqueId]);
    return $st->fetch() ?: null;
}

/**
 * Un appel au cockpit : https et IP publique (wsm_ai_api_http), un seul essai.
 * $cx est la ligne complète. json est null si le corps n'est pas du JSON (objet ou liste).
 * @return array{0:int,1:?array,2:string} [code, json, erreur]
 */
function wsm_ai_bureaux_cockpit_appel(PDO $pdo, array $cx, string $method, string $chemin, ?array $corps = null, int $max = 2097152): array {
    $jeton = wsm_ai_dechiffrer((string) ($cx['secret'] ?? ''));
    if ($jeton === null || $jeton === '') return [0, null, wsm_ai_t("Jeton illisible\u{A0}: saisissez-le de nouveau.")];
    $entetes = ['X-Trooper-Jeton: ' . $jeton, 'Accept: application/json'];
    $body = null;
    if ($corps !== null) { $entetes[] = 'Content-Type: application/json'; $body = json_encode($corps, JSON_UNESCAPED_UNICODE); }
    [$code, $recu, $err] = wsm_ai_api_http($method, rtrim((string) $cx['base_url'], '/') . '/' . ltrim($chemin, '/'), $entetes, $body, $max);
    $json = null;
    if ($recu !== '' && $err === '') { $d = json_decode($recu, true); if (is_array($d)) $json = $d; }
    return [$code, $json, $err];
}

/** Les magasins du cockpit, lus dans une réponse de GET /stores : [['id' => string, 'nom' => string]]. */
function wsm_ai_bureaux_magasins_lire(array $json): array {
    $l = isset($json['stores']) && is_array($json['stores']) ? $json['stores'] : $json;
    $out = [];
    foreach ($l as $s) {
        if (!is_array($s) || !isset($s['id']) || !is_scalar($s['id'])) continue;
        $nom = $s['name'] ?? $s['nom'] ?? '';
        $out[] = ['id' => (string) $s['id'], 'nom' => is_scalar($nom) ? (string) $nom : ''];
    }
    return $out;
}

/** Teste la connexion (GET /stores), range le résultat et les 3 dernières lectures. [ok, message, magasinsCockpit] */
function wsm_ai_bureaux_tester(PDO $pdo, array $firma, array $membre): array {
    [$marque, $msg] = wsm_ai_bureaux_reglage_droit($pdo, $firma, $membre);
    if (!$marque) return [false, $msg, []];
    $cx = wsm_ai_bureaux_connexion_complete($pdo, (int) $marque['id']);
    if (!$cx) return [false, wsm_ai_t('Aucune connexion enregistrée.'), []];
    [$code, $json, $err] = wsm_ai_bureaux_cockpit_appel($pdo, $cx, 'GET', '/stores');
    $mc = [];
    if ($err !== '') $res = [false, $err];
    elseif ($code < 200 || $code >= 300) $res = [false, wsm_ai_t('Le cockpit a répondu %d.', $code)];
    elseif ($json === null) $res = [false, wsm_ai_t('Le cockpit a répondu autre chose que du JSON.')];
    else {
        $mc = wsm_ai_bureaux_magasins_lire($json);
        $res = [true, wsm_ai_t("Cockpit joint\u{A0}: %d magasins.", count($mc))];
    }
    $now = wsm_ai_maintenant();
    $lect = json_decode((string) ($cx['lectures_json'] ?? ''), true);
    $lect = is_array($lect) ? $lect : [];
    $lect[] = ['at' => $now, 'ok' => $res[0], 'n' => count($mc), 'msg' => mb_substr($res[1], 0, 200)];
    $lect = array_slice($lect, -3);
    $pdo->prepare("UPDATE wsm_ai_bureaux_cockpit SET statut = ?, lu_msg = ?, lectures_json = ?, updated_at = ? WHERE marque_id = ?")
        ->execute([$res[0] ? 'ok' : 'erreur', mb_substr($res[1], 0, 200), json_encode($lect, JSON_UNESCAPED_UNICODE), $now, (int) $marque['id']]);
    return [$res[0], $res[1], $mc];
}

/** Enregistre la correspondance : $map [magasinId => cockpitShop], '' délie. Un magasin du cockpit pour un seul magasin Trooper. [ok, message] */
function wsm_ai_bureaux_correspondance_enregistrer(PDO $pdo, array $firma, array $membre, array $map): array {
    [$marque, $msg] = wsm_ai_bureaux_reglage_droit($pdo, $firma, $membre);
    if (!$marque) return [false, $msg];
    $magasins = [];
    foreach (wsm_ai_magasins($pdo, $firma) as $m) $magasins[(int) $m['id']] = $m;
    $final = [];
    foreach ($magasins as $id => $m) $final[$id] = (string) ($m['cockpit_shop'] ?? '');
    foreach ($map as $id => $shop) {
        $id = (int) $id;
        if (!isset($magasins[$id])) return [false, wsm_ai_t('Magasin introuvable.')];
        $shop = trim((string) $shop);
        if ($shop !== '' && !preg_match('/^[A-Za-z0-9_.:\-]{1,40}$/', $shop)) return [false, wsm_ai_t('Identifiant de magasin du cockpit invalide.')];
        $final[$id] = $shop;
    }
    $vu = [];
    foreach ($final as $id => $shop) {
        if ($shop === '') continue;
        if (isset($vu[$shop])) return [false, wsm_ai_t('Ce magasin du cockpit est déjà relié à %s.', (string) $magasins[$vu[$shop]]['nom'])];
        $vu[$shop] = $id;
    }
    $now = wsm_ai_maintenant();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("UPDATE wsm_ai_magasins SET cockpit_shop = ?, updated_at = ? WHERE id = ? AND marque_id = ?");
        foreach ($map as $id => $shop) $st->execute([$final[(int) $id], $now, (int) $id, (int) $marque['id']]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    wsm_ai_journal($pdo, (int) $firma['id'], (string) ($membre['email'] ?? ''), 'bureaux_correspondance', count($map) . ' magasin(s), ' . count($vu) . ' relié(s)');
    return [true, wsm_ai_t('Correspondance enregistrée.')];
}

/** Sans casse ni accents. */
function wsm_ai_bureaux_plier(string $s): string {
    $s = mb_strtolower(trim($s));
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT', $s);
    $s = ($t !== false && $t !== '') ? $t : $s;
    return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $s));
}

/** L'id du magasin du cockpit dont le nom contient le nom Trooper ou l'inverse ; '' sinon. */
function wsm_ai_bureaux_suggestion_nom(string $nomTrooper, array $magasinsCockpit): string {
    $a = wsm_ai_bureaux_plier($nomTrooper);
    if ($a === '') return '';
    foreach ($magasinsCockpit as $s) {
        $b = wsm_ai_bureaux_plier((string) ($s['nom'] ?? ''));
        if ($b !== '' && (str_contains($b, $a) || str_contains($a, $b))) return (string) $s['id'];
    }
    return '';
}

// ---------------------------------------------------------------------------
//  La relève : la liste légère du cockpit, toutes les 15 minutes (12/12/2026)
// ---------------------------------------------------------------------------

/** Les colonnes de wsm_ai_bureaux qui viennent du cockpit, et la clé du cockpit qui les remplit. Rien d'autre n'est rangé. */
const WSM_AI_BUREAUX_CHAMPS = [
    'ext_id' => 'id', 'shop' => 'shopId', 'magasin_cockpit' => 'magasin', 'entreprise' => 'entreprise', 'cp' => 'cp', 'etat' => 'etat',
    'motif' => 'motif', 'statut' => 'statut', 'recu_at' => 'recu', 'envoye_at' => 'envoye', 'vu_at' => 'vu', 'contacte_at' => 'contacte',
    'connecte_at' => 'connecte', 'traite_at' => 'traite', 'retard_at' => 'retard', 'lien' => 'lien',
];
const WSM_AI_BUREAUX_DATES = ['recu_at', 'envoye_at', 'vu_at', 'contacte_at', 'connecte_at', 'traite_at', 'retard_at'];

/** Une ligne du cockpit réduite aux colonnes permises ; null si elle est inutilisable. */
function wsm_ai_bureaux_ligne(array $r, string $sourceDefaut): ?array {
    $source = (string) ($r['source'] ?? $sourceDefaut);
    if (!in_array($source, ['meta', 'questionnaire'], true)) return null;
    $id = $r['id'] ?? null;
    // L'identifiant porte l'unicité (colonne de 40) : trop long ou vide, la ligne est écartée, jamais tronquée.
    if ((!is_int($id) && !is_string($id)) || (string) $id === '' || mb_strlen((string) $id) > 40) return null;
    $l = ['source' => $source];
    foreach (WSM_AI_BUREAUX_CHAMPS as $col => $cle) {
        $v = $r[$cle] ?? null;
        $v = (is_string($v) || is_int($v)) ? (string) $v : '';
        if (in_array($col, WSM_AI_BUREAUX_DATES, true)) {
            $l[$col] = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $v) ? $v : null;
        } else {
            // Largeurs des colonnes (schéma MySQL) : ext_id et shop 40, lien et motif 300, le reste 150.
            $l[$col] = mb_substr($v, 0, in_array($col, ['ext_id', 'shop'], true) ? 40 : ($col === 'lien' || $col === 'motif' ? 300 : 150));
        }
    }
    return $l;
}

/** Relit la liste du cockpit d'une marque. Un échec ne change rien aux demandes rangées. [ok, nombre, message] */
function wsm_ai_bureaux_relire(PDO $pdo, int $marqueId, ?int $now = null): array {
    $now = $now ?? time();
    $maint = wsm_ai_maintenant($now);
    $cx = wsm_ai_bureaux_connexion_complete($pdo, $marqueId);
    if (!$cx) return [false, 0, wsm_ai_t('Aucune connexion enregistrée.')];
    // La prochaine relève est posée AVANT l'appel : si quelque chose lève, le cockpit n'est pas sollicité chaque minute.
    $pdo->prepare("UPDATE wsm_ai_bureaux_cockpit SET prochain_at = ? WHERE marque_id = ?")->execute([wsm_ai_maintenant($now + 900), $marqueId]);
    [$code, $json, $err] = wsm_ai_bureaux_cockpit_appel($pdo, $cx, 'GET', '/trooper/bureaux?jours=60', null, 2097152);
    $lignes = [];
    $msg = '';
    if ($err !== '') $msg = $err;
    elseif ($code !== 200) $msg = wsm_ai_t('Le cockpit a répondu %d.', $code);
    elseif ($json === null || !isset($json['leads'], $json['demandes']) || !is_array($json['leads']) || !is_array($json['demandes'])
        || !array_is_list($json['leads']) || !array_is_list($json['demandes'])) $msg = wsm_ai_t('Réponse illisible du cockpit.');
    else {
        foreach ([['leads', 'meta'], ['demandes', 'questionnaire']] as [$cle, $src]) {
            foreach ($json[$cle] as $r) {
                if (!is_array($r)) continue;
                $l = wsm_ai_bureaux_ligne($r, $src);
                if ($l) $lignes[$l['source'] . '|' . $l['ext_id']] = $l;
            }
        }
    }
    $ok = $msg === '';
    $n = count($lignes);
    if ($ok) {
        $cols = array_keys(WSM_AI_BUREAUX_CHAMPS);
        $sql = "INSERT INTO wsm_ai_bureaux (marque_id, source, " . implode(', ', $cols) . ", lu_at) VALUES (?, ?, " . implode(', ', array_fill(0, count($cols), '?')) . ", ?)";
        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM wsm_ai_bureaux WHERE marque_id = ?")->execute([$marqueId]);
            $ins = $pdo->prepare($sql);
            foreach ($lignes as $l) {
                $ins->execute(array_merge([$marqueId, $l['source']], array_map(fn($c) => $l[$c], $cols), [$maint]));
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $ok = false; $n = 0;
            $msg = wsm_ai_t('Les demandes n\'ont pas pu être rangées.');
        }
    }
    // Les 3 dernières relèves ; les lectures d'un test de connexion ne comptent pas dans cet historique.
    $lect = json_decode((string) ($cx['lectures_json'] ?? ''), true);
    $lect = is_array($lect) ? array_values(array_filter($lect, fn($x) => is_array($x) && !empty($x['rel']))) : [];
    $lect[] = ['at' => $maint, 'ok' => $ok, 'n' => $n, 'msg' => mb_substr($msg, 0, 200), 'rel' => true];
    $lect = array_slice($lect, -3);
    $suiv = wsm_ai_maintenant($now + 900);
    $pdo->prepare("UPDATE wsm_ai_bureaux_cockpit SET statut = ?, lu_at = ?, lu_msg = ?, prochain_at = ?, lectures_json = ?, updated_at = ? WHERE marque_id = ?")
        ->execute([$ok ? 'ok' : 'erreur', $ok ? $maint : ($cx['lu_at'] ?? null), mb_substr($ok ? wsm_ai_t('%d demandes lues.', $n) : $msg, 0, 200), $suiv, json_encode($lect, JSON_UNESCAPED_UNICODE), $maint, $marqueId]);
    return [$ok, $n, $ok ? '' : $msg];
}

/** Relit chaque connexion dont l'heure est venue (horloge, chaque minute). Rend le nombre de relèves réussies. */
function wsm_ai_bureaux_releve_due(PDO $pdo, ?int $now = null): int {
    $now = $now ?? time();
    $st = $pdo->prepare("SELECT marque_id FROM wsm_ai_bureaux_cockpit WHERE secret <> '' AND (prochain_at IS NULL OR prochain_at <= ?) ORDER BY marque_id LIMIT 50");
    $st->execute([wsm_ai_maintenant($now)]);
    $lus = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) ?: [] as $mid) {
        try { if (wsm_ai_bureaux_relire($pdo, (int) $mid, $now)[0]) $lus++; }
        catch (Throwable $e) { error_log('[trooper] relève des bureaux : ' . $e->getMessage()); }
    }
    return $lus;
}

// ---------------------------------------------------------------------------
//  Ce que voient le franchisé et le siège (12/12/2026). Dates en heure du serveur, comme wsm_ai_maintenant.
// ---------------------------------------------------------------------------

/** Un instant « Y-m-d H:i:s » rangé en heure du serveur, en secondes ; null s'il est vide. */
function wsm_ai_bureaux_instant($v): ?int {
    if (!is_string($v) || $v === '') return null;
    $t = strtotime($v);
    return $t === false ? null : $t;
}

/** L'étape de la demande : 1 reçue, 2 contactée, 3 bureau créé, 4 en ligne, 0 perdue ou refusée. */
function wsm_ai_bureaux_etape(array $row): int {
    $statut = (string) ($row['statut'] ?? '');
    if (($row['source'] ?? '') === 'questionnaire') {
        return match ($statut) { 'rejoint' => 4, 'cree' => 3, 'refuse' => 0, default => 1 };
    }
    if ($statut === 'perdu') return 0;
    if (!empty($row['connecte_at'])) return 4;
    if ($statut === 'bureau_cree') return 3;
    if (!empty($row['contacte_at']) || $statut === 'contacte') return 2;
    return 1;
}

/**
 * Le groupe franchisé de la demande : a_traiter, en_cours, en_ligne (30 jours), hors_zone, ou ''.
 * 12/12/2026 (revue finale, R7 amendée) : une demande du questionnaire « hors zone » n'est ni à traiter, ni en cours,
 * ni en ligne ; elle a son petit groupe, à lire seulement.
 */
function wsm_ai_bureaux_groupe(array $row, int $now): string {
    $etape = wsm_ai_bureaux_etape($row);
    if (($row['source'] ?? '') === 'questionnaire') {
        if ($etape === 1) {
            $statut = (string) ($row['statut'] ?? '');
            if ($statut === 'hors_zone') return 'hors_zone';
            return in_array($statut, ['a_valider', 'reprise'], true) ? 'a_traiter' : '';
        }
    } elseif ($etape === 1) {
        // Un lead pas encore attribué n'est jamais d'un franchisé ; un lead relié (a_envoyer) se voit aussitôt.
        $etat = (string) ($row['etat'] ?? '');
        if (!in_array($etat, ['a_envoyer', 'envoye'], true) || (string) ($row['shop'] ?? '') === '') return '';
        return empty($row['contacte_at']) ? 'a_traiter' : '';
    }
    if ($etape === 2 || $etape === 3) return 'en_cours';
    if ($etape === 4) {
        $t = wsm_ai_bureaux_instant($row['connecte_at'] ?? null) ?? wsm_ai_bureaux_instant($row['traite_at'] ?? null);
        return ($t !== null && $t >= $now - 30 * 86400) ? 'en_ligne' : '';
    }
    return '';
}

/** Les demandes rangées de la marque, les plus récentes d'abord. */
function wsm_ai_bureaux_lignes(PDO $pdo, int $marqueId): array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_bureaux WHERE marque_id = ? ORDER BY recu_at DESC, id DESC");
    $st->execute([$marqueId]);
    return $st->fetchAll() ?: [];
}

/**
 * La vue du franchisé : ses magasins, ses demandes en trois groupes (plus hors_zone, à lire), les magasins sans correspondance.
 * 12/12/2026 (revue finale) : le siège a la même vue. Sans magasin choisi, celle des magasins qu'il exploite lui-même ;
 * avec un magasin choisi, celle de n'importe quel magasin de sa marque. Un franchisé ne voit que les siens
 * (wsm_ai_magasins) : un autre magasin choisi ne rend rien.
 */
function wsm_ai_bureaux_franchise(PDO $pdo, array $firma, ?int $magasinId = null, ?int $now = null): array {
    $now = $now ?? time();
    $marque = wsm_ai_marque_de($pdo, $firma);
    $vue = ['connexion' => wsm_ai_bureaux_connexion($pdo, $firma), 'magasins' => [], 'a_traiter' => [], 'en_cours' => [], 'en_ligne' => [], 'hors_zone' => [], 'sans_correspondance' => []];
    if (!$marque) return $vue;
    $proprietaire = wsm_ai_marque_proprietaire($marque, $firma);
    $nomDe = [];
    foreach (wsm_ai_magasins($pdo, $firma) as $m) {
        if ($magasinId !== null && (int) $m['id'] !== $magasinId) continue;
        if ($magasinId === null && $proprietaire && (int) ($m['firma_id'] ?? 0) !== (int) $firma['id']) continue;
        $shop = (string) ($m['cockpit_shop'] ?? '');
        if ($shop === '') { $vue['sans_correspondance'][] = (string) $m['nom']; continue; }
        $vue['magasins'][] = ['id' => (int) $m['id'], 'nom' => (string) $m['nom'], 'cockpit_shop' => $shop];
        $nomDe[$shop] = (string) $m['nom'];
    }
    if (!$nomDe) return $vue;
    foreach (wsm_ai_bureaux_lignes($pdo, (int) $marque['id']) as $r) {
        if (!isset($nomDe[(string) $r['shop']])) continue;
        $g = wsm_ai_bureaux_groupe($r, $now);
        if ($g === '') continue;
        $r['etape'] = wsm_ai_bureaux_etape($r);
        $rt = wsm_ai_bureaux_instant($r['retard_at'] ?? null);
        $r['en_retard'] = $r['etape'] === 1 && $rt !== null && $rt < $now;
        $r['magasin_nom'] = $nomDe[(string) $r['shop']];
        $vue[$g][] = $r;
    }
    return $vue;
}

/** Le magasin dont le code postal (chiffres seulement) est le plus proche ; égalité : le plus petit id. */
function wsm_ai_bureaux_suggestion(string $cp, array $magasins): ?array {
    $c = preg_replace('/\D+/', '', $cp);
    if ($c === '' || $c === null) return null;
    $meilleur = null; $dist = null;
    foreach ($magasins as $m) {
        $mc = preg_replace('/\D+/', '', (string) ($m['code_postal'] ?? ''));
        if ($mc === '' || $mc === null) continue;
        $d = abs((int) $c - (int) $mc);
        if ($dist === null || $d < $dist || ($d === $dist && (int) $m['id'] < $meilleur['id'])) {
            $dist = $d; $meilleur = ['id' => (int) $m['id'], 'nom' => (string) ($m['nom'] ?? '')];
        }
    }
    return $meilleur;
}

/** La vue du siège ; null hors propriétaire de la marque. */
function wsm_ai_bureaux_siege(PDO $pdo, array $firma, ?int $now = null): ?array {
    $now = $now ?? time();
    $marque = wsm_ai_marque_de($pdo, $firma);
    if (!$marque || !wsm_ai_marque_proprietaire($marque, $firma)) return null;
    $magasins = wsm_ai_magasins($pdo, $firma);
    $vue = ['a_relier' => [], 'par_magasin' => [], 'connexion' => wsm_ai_bureaux_connexion($pdo, $firma), 'relies' => 0, 'magasins' => count($magasins)];
    $stats = [];
    $reliesMag = [];
    foreach ($magasins as $m) {
        $shop = (string) ($m['cockpit_shop'] ?? '');
        if ($shop === '') continue;
        $reliesMag[] = $m;
        $vue['relies']++;
        $stats[$shop] = ['id' => (int) $m['id'], 'nom' => (string) $m['nom'], 'recues' => 0, 'pas_vues' => 0, 'en_retard' => 0, 'en_ligne' => 0];
    }
    $depuis = $now - 30 * 86400;
    foreach (wsm_ai_bureaux_lignes($pdo, (int) $marque['id']) as $r) {
        if (($r['source'] ?? '') === 'meta' && ($r['etat'] ?? '') === 'a_attribuer') {
            $r['etape'] = 1; $r['en_retard'] = false;
            $r['suggestion'] = wsm_ai_bureaux_suggestion((string) ($r['cp'] ?? ''), $reliesMag);
            $vue['a_relier'][] = $r;
            continue;
        }
        $shop = (string) ($r['shop'] ?? '');
        if (!isset($stats[$shop])) continue;
        $recu = wsm_ai_bureaux_instant($r['recu_at'] ?? null);
        if ($recu !== null && $recu >= $depuis) $stats[$shop]['recues']++;
        $g = wsm_ai_bureaux_groupe($r, $now);
        if ($g === 'a_traiter') {
            if (empty($r['vu_at'])) $stats[$shop]['pas_vues']++;
            $rt = wsm_ai_bureaux_instant($r['retard_at'] ?? null);
            if (wsm_ai_bureaux_etape($r) === 1 && $rt !== null && $rt < $now) $stats[$shop]['en_retard']++;
        } elseif ($g === 'en_ligne') $stats[$shop]['en_ligne']++;
    }
    $vue['par_magasin'] = array_values($stats);
    return $vue;
}

/** La demande (source, id du cockpit) si ce client la voit ; sinon null. */
function wsm_ai_bureaux_visible(PDO $pdo, array $firma, string $source, int $id): ?array {
    if (!in_array($source, ['meta', 'questionnaire'], true)) return null;
    $marque = wsm_ai_marque_de($pdo, $firma);
    if (!$marque) return null;
    $st = $pdo->prepare("SELECT * FROM wsm_ai_bureaux WHERE marque_id = ? AND source = ? AND ext_id = ?");
    $st->execute([(int) $marque['id'], $source, (string) $id]);
    $r = $st->fetch();
    if (!$r) return null;
    if (wsm_ai_marque_proprietaire($marque, $firma)) return $r;
    $shop = (string) ($r['shop'] ?? '');
    if ($shop === '') return null;
    foreach (wsm_ai_magasins($pdo, $firma) as $m) {
        if ((string) ($m['cockpit_shop'] ?? '') === $shop) return $r;
    }
    return null;
}

/** La demande et ses coordonnées lues en direct dans le cockpit (jamais rangées). [ligne, direct, erreur] */
function wsm_ai_bureaux_detail(PDO $pdo, array $firma, string $source, int $id): array {
    $ligne = wsm_ai_bureaux_visible($pdo, $firma, $source, $id);
    if (!$ligne) return [null, null, ''];
    $marque = wsm_ai_marque_de($pdo, $firma);
    $cx = $marque ? wsm_ai_bureaux_connexion_complete($pdo, (int) $marque['id']) : null;
    $erreur = wsm_ai_t("Le cockpit ne répond pas\u{A0}: les coordonnées ne sont pas lisibles pour l'instant.");
    if (!$cx) return [$ligne, null, $erreur];
    [$code, $json] = wsm_ai_bureaux_cockpit_appel($pdo, $cx, 'GET', '/trooper/bureaux/' . $source . '/' . rawurlencode((string) $ligne['ext_id']), null, 262144);
    if ($code !== 200 || $json === null) return [$ligne, null, $erreur];
    return [$ligne, $json, ''];
}

/** Le lien vers le dashboard du cockpit, ouvert sur les bureaux du magasin. */
function wsm_ai_bureaux_lien_dashboard(string $baseUrl, string $shop): string {
    $b = rtrim($baseUrl, '/');
    if (str_ends_with($b, '/api/cockpit')) $b = substr($b, 0, -strlen('/api/cockpit'));
    return $b . '/dashboard/?shop=' . rawurlencode($shop) . '&vue=bureaux';
}

/**
 * Ce qui est à faire, en détail : les leads à relier (siège seulement) et les demandes à traiter des magasins que ce
 * client exploite lui-même (12/12/2026, revue finale : pour le siège, ses propres magasins, pas toute la marque).
 * @return array{a_relier:int,a_traiter:int}
 */
function wsm_ai_bureaux_a_faire_detail(PDO $pdo, array $firma, ?int $now = null): array {
    $s = wsm_ai_bureaux_siege($pdo, $firma, $now);
    return ['a_relier' => $s !== null ? count($s['a_relier']) : 0, 'a_traiter' => count(wsm_ai_bureaux_franchise($pdo, $firma, null, $now)['a_traiter'])];
}

/** Le nombre de choses à faire (le badge de l'onglet) : leads à relier (siège) et demandes à traiter de ses magasins. */
function wsm_ai_bureaux_a_faire(PDO $pdo, array $firma, ?int $now = null): int {
    return array_sum(wsm_ai_bureaux_a_faire_detail($pdo, $firma, $now));
}

/**
 * Relie au bon magasin un lead Meta que le cockpit n'a pas su attribuer (12/12/2026).
 * $leadId est l'identifiant du cockpit (ext_id). Seul le siège propriétaire avec le droit « valider » relie.
 * Le troisième élément est le genre du message : ok, info (relié, mais l'envoi dans l'ERP n'a pas abouti) ou err.
 * @return array{0:bool,1:string,2:string} [ok, message, genre]
 */
function wsm_ai_bureaux_relier(PDO $pdo, array $firma, array $membre, int $leadId, int $magasinId): array {
    $marque = wsm_ai_marque_de($pdo, $firma);
    if (!$marque || !wsm_ai_marque_proprietaire($marque, $firma) || !wsm_ai_cat_peut($pdo, $firma, $membre, 'valider')) {
        return [false, wsm_ai_t('Seul le siège de la marque, avec le droit de valider, relie un lead.'), 'err'];
    }
    $ligne = wsm_ai_bureaux_visible($pdo, $firma, 'meta', $leadId);
    if (!$ligne || (string) $ligne['etat'] !== 'a_attribuer' || (string) ($ligne['shop'] ?? '') !== '') {
        return [false, wsm_ai_t('Ce lead n\'est plus à relier.'), 'err'];
    }
    $mag = wsm_ai_magasin($pdo, $firma, $magasinId);
    if (!$mag) return [false, wsm_ai_t('Magasin introuvable.'), 'err'];
    $shop = (string) ($mag['cockpit_shop'] ?? '');
    if ($shop === '') return [false, wsm_ai_t("%s n'est pas relié au cockpit\u{A0}: réglez la correspondance dans Connexions.", (string) $mag['nom']), 'err'];
    $cx = wsm_ai_bureaux_connexion_complete($pdo, (int) $marque['id']);
    if (!$cx) return [false, wsm_ai_t('Aucune connexion enregistrée.'), 'err'];
    $acteur = (string) ($membre['email'] ?? '');
    $trace = fn(string $res) => wsm_ai_journal($pdo, (int) $firma['id'], $acteur, 'bureaux_relier', 'lead ' . $leadId . ', magasin ' . $mag['nom'] . ' (' . $shop . '), ' . $res);
    $cle = [(int) $marque['id'], (string) $ligne['source'], (string) $ligne['ext_id']];
    [$code, $json, $err] = wsm_ai_bureaux_cockpit_appel($pdo, $cx, 'PUT', '/trooper/bureaux/meta/' . rawurlencode((string) $ligne['ext_id']), ['shopId' => $shop], 262144);
    if ($code === 200) {
        // Le nom du magasin du cockpit n'est pas connu ici : il vient avec la prochaine relève.
        $pdo->prepare("UPDATE wsm_ai_bureaux SET shop = ?, magasin_cockpit = '', etat = 'a_envoyer', motif = '' WHERE marque_id = ? AND source = ? AND ext_id = ?")
            ->execute(array_merge([$shop], $cle));
        // 12/12/2026 (revue finale) : le cockpit rend le résultat de l'envoi dans l'ERP (envoi.ok). S'il n'a pas abouti,
        // le lead est relié quand même, mais Trooper ne dit pas qu'il est parti : il faut le renvoyer depuis le cockpit.
        $envoi = is_array($json) && is_array($json['envoi'] ?? null) ? $json['envoi'] : null;
        if ($envoi !== null && ($envoi['ok'] ?? null) === false) {
            $motif = is_string($envoi['motif'] ?? null) ? trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', mb_substr($envoi['motif'], 0, 300))) : '';
            $trace('relié, envoi à l\'ERP non abouti');
            return [true, $motif !== ''
                ? wsm_ai_t("Relié à %s, mais l'envoi dans son ERP n'a pas abouti\u{A0}: renvoyez-le depuis le cockpit. Le cockpit dit\u{A0}: «\u{A0}%s\u{A0}».", (string) $mag['nom'], rtrim($motif, '.'))
                : wsm_ai_t("Relié à %s, mais l'envoi dans son ERP n'a pas abouti\u{A0}: renvoyez-le depuis le cockpit.", (string) $mag['nom']), 'info'];
        }
        $trace('relié');
        return [true, wsm_ai_t("Relié à %s. Le cockpit l'envoie dans son ERP et prévient le franchisé.", (string) $mag['nom']), 'ok'];
    }
    if ($code === 409 && is_array($json) && ($json['error'] ?? '') === 'deja_relie' && is_string($json['magasin'] ?? null) && $json['magasin'] !== '') {
        $nom = mb_substr($json['magasin'], 0, 150);
        $pdo->prepare("UPDATE wsm_ai_bureaux SET magasin_cockpit = ?, etat = 'envoye' WHERE marque_id = ? AND source = ? AND ext_id = ?")
            ->execute(array_merge([$nom], $cle));
        $trace('déjà relié à ' . $nom);
        return [false, wsm_ai_t("Déjà relié à %s dans le cockpit\u{A0}: rien n'a changé.", $nom), 'err'];
    }
    if ($code === 422) {
        $trace('refusé, magasin inconnu du cockpit');
        return [false, wsm_ai_t("Le cockpit ne connaît pas ce magasin\u{A0}: vérifiez la correspondance dans Connexions."), 'err'];
    }
    $trace('échec ' . ($err !== '' ? 'réseau' : $code));
    return [false, wsm_ai_t("Le cockpit n'a pas pu relier ce lead (%s). Rien n'a changé.", $err !== '' ? $err : (string) $code), 'err'];
}
