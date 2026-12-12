<?php
// ============================================================================
//  agenci_produits.php, la liste des produits d'une entreprise et ses promotions.
//
//  Imprimés et catalogues, lot 1 : un catalogue se construit à partir de la
//  liste de produits du client, importée en CSV (plus tard par l'API de sa
//  boutique). Aucun prix n'est inventé : il vient de cette liste, en centimes.
//
//  Un produit se reconnaît par sa référence (`ref`) : un nouvel import met à
//  jour les mêmes lignes (même id, donc même place dans les catalogues), et un
//  produit absent du fichier passe inactif sans être effacé.
// ============================================================================
declare(strict_types=1);

const WSM_AI_PRODUITS_MAX_LIGNES = 2000;

/** Les colonnes reconnues dans un CSV, et la colonne de la table qu'elles remplissent. */
const WSM_AI_PRODUITS_COLONNES = [
    'ref' => 'ref', 'nom' => 'nom', 'categorie' => 'categorie', 'gamme' => 'gamme',
    'prix' => 'prix_cents', 'unite' => 'unite', 'description_fr' => 'desc_fr', 'description_nl' => 'desc_nl',
    'photo' => 'media_id', 'dispo_du' => 'dispo_du', 'dispo_au' => 'dispo_au',
    'prix_pro' => 'prix_pro_cents', 'tva' => 'tva_bp',
];

/** Base d'avant les catalogues : les deux tables. */
function wsm_ai_produits_pret(PDO $pdo): void {
    static $fait = [];
    $k = spl_object_id($pdo);
    if (isset($fait[$k])) return;
    if (!wsm_table_exists($pdo, 'wsm_ai_produits') || !wsm_table_exists($pdo, 'wsm_ai_promotions')) wsm_apply_schema($pdo);
    wsm_ensure_columns($pdo, 'wsm_ai_produits', [   // base d'avant les devis : le tarif professionnel et la TVA
        'prix_pro_cents' => ['INT UNSIGNED NULL', 'INTEGER NULL'],
        'tva_bp'         => ['INT UNSIGNED NULL', 'INTEGER NULL'],
    ]);
    $fait[$k] = true;
}

/** Une ligne de la table, typée. */
function wsm_ai_produit_ligne(array $r): array {
    return [
        'id' => (int) $r['id'], 'ref' => (string) $r['ref'], 'nom' => (string) $r['nom'],
        'categorie' => (string) $r['categorie'], 'gamme' => (string) $r['gamme'],
        'prix_cents' => (int) $r['prix_cents'], 'unite' => (string) $r['unite'],
        'prix_pro_cents' => isset($r['prix_pro_cents']) ? (int) $r['prix_pro_cents'] : null,
        'tva_bp' => isset($r['tva_bp']) ? (int) $r['tva_bp'] : null,
        'desc_fr' => (string) ($r['desc_fr'] ?? ''), 'desc_nl' => (string) ($r['desc_nl'] ?? ''),
        'media_id' => (int) $r['media_id'],
        'dispo_du' => $r['dispo_du'] ? substr((string) $r['dispo_du'], 0, 10) : null,
        'dispo_au' => $r['dispo_au'] ? substr((string) $r['dispo_au'], 0, 10) : null,
        'actif' => (int) $r['actif'],
    ];
}

/** Les produits d'une entreprise, triés par catégorie puis par nom. */
function wsm_ai_produits(PDO $pdo, int $firmaId, bool $actifsSeuls = true): array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_produits WHERE firma_id = ?" . ($actifsSeuls ? " AND actif = 1" : "") . " ORDER BY categorie, nom, id");
    $st->execute([$firmaId]);
    return array_map('wsm_ai_produit_ligne', $st->fetchAll(PDO::FETCH_ASSOC));
}

/** Un en-tête de CSV, sans casse, sans accents, espaces en « _ ». */
function wsm_ai_produits_entete(string $h): string {
    $h = mb_strtolower(trim($h, " \t\"'\u{FEFF}"));
    $h = strtr($h, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'û' => 'u', 'ù' => 'u', 'ç' => 'c']);
    return (string) preg_replace('/[\s\-]+/', '_', $h);
}

/** Un prix en euros (« 1,20 », « 1.2 », « 3 € ») vers des centimes ; null s'il n'est pas lisible. */
function wsm_ai_produits_prix(string $v): ?int {
    $v = str_replace([' ', "\u{00A0}", "\u{202F}", '€'], '', trim($v));
    if ($v === '') return 0;
    if (!preg_match('/^(\d{1,6})(?:[.,](\d{1,2}))?$/', $v, $m)) return null;
    return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
}

/**
 * Un taux de TVA (« 6 », « 5,5 », « 21 % », « 0 ») vers des points de base (600, 550, 2100) ;
 * null si vide. Une valeur illisible ou hors de 0 à 10 000 points de base lève une
 * InvalidArgumentException : l'importeur la range en erreur de ligne.
 */
function wsm_ai_produits_tva(string $v): ?int {
    $x = str_replace([' ', "\u{00A0}", '%'], '', trim($v));
    if ($x === '') return null;
    if (!preg_match('/^(\d{1,5})(?:[.,](\d{1,2}))?$/', $x, $m)) throw new InvalidArgumentException('tva');
    $bp = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    if ($bp > 10000) throw new InvalidArgumentException('tva');
    return $bp;
}

/** Une date AAAA-MM-JJ ou JJ/MM/AAAA vers AAAA-MM-JJ ; '' pour vide ; null si fausse. */
function wsm_ai_produits_date(string $v): ?string {
    $v = trim($v);
    if ($v === '') return '';
    if (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $v, $m)) [$a, $mo, $j] = [$m[1], $m[2], $m[3]];
    elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $v, $m)) [$a, $mo, $j] = [$m[3], $m[2], $m[1]];
    else return null;
    return checkdate((int) $mo, (int) $j, (int) $a) ? sprintf('%04d-%02d-%02d', $a, $mo, $j) : null;
}

/**
 * Importe une liste de produits en CSV.
 *
 * Séparateur « ; » ou « , », deviné sur l'en-tête. `ref` et `nom` sont obligatoires.
 * Une ligne fausse n'arrête pas la lecture des autres, mais si une seule est fausse
 * rien n'est écrit : les erreurs sont rendues, ligne par ligne (la ligne 1 est l'en-tête).
 * Seules les colonnes présentes dans le fichier sont mises à jour. Un import réussi
 * passe inactifs les produits absents du fichier.
 *
 * Les colonnes que l'import ne connaît pas sont rendues dans `ignorees`, pour être signalées.
 *
 * @return array{crees:int, maj:int, retires:int, erreurs:list<array{ligne:int, message:string}>, ignorees:list<string>}
 */
function wsm_ai_produits_importer_csv(PDO $pdo, int $firmaId, string $csv, string $par): array {
    $res = ['crees' => 0, 'maj' => 0, 'retires' => 0, 'erreurs' => [], 'ignorees' => []];
    // Excel (Windows, français) enregistre son « CSV (séparateur : point-virgule) » en Windows-1252.
    if (!mb_check_encoding($csv, 'UTF-8')) $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
    $lignes = preg_split('/\r\n|\r|\n/', trim($csv, "\r\n"));
    if ($lignes === false || trim($lignes[0] ?? '') === '') {
        $res['erreurs'][] = ['ligne' => 1, 'message' => wsm_ai_t('Le fichier est vide.')];
        return $res;
    }
    $sep = substr_count($lignes[0], ';') >= substr_count($lignes[0], ',') ? ';' : ',';
    $entetes = array_map('wsm_ai_produits_entete', str_getcsv($lignes[0], $sep, '"', ''));
    $cols = [];
    foreach ($entetes as $i => $h) {
        if (isset(WSM_AI_PRODUITS_COLONNES[$h])) $cols[$i] = $h;
        elseif ($h !== '') $res['ignorees'][] = $h;
    }
    if (!in_array('ref', $cols, true) || !in_array('nom', $cols, true)) {
        $res['erreurs'][] = ['ligne' => 1, 'message' => wsm_ai_t('Les colonnes « ref » et « nom » sont obligatoires.')];
        return $res;
    }
    if (count($lignes) - 1 > WSM_AI_PRODUITS_MAX_LIGNES) {
        $res['erreurs'][] = ['ligne' => 1, 'message' => wsm_ai_t('%d lignes au plus.', WSM_AI_PRODUITS_MAX_LIGNES)];
        return $res;
    }
    $firma = wsm_ai_firma($pdo, $firmaId);
    $lus = [];
    foreach (array_slice($lignes, 1) as $n => $brut) {
        $no = $n + 2;
        if (trim($brut) === '') continue;
        $v = str_getcsv($brut, $sep, '"', '');
        $p = [];
        $err = [];
        foreach ($cols as $i => $h) {
            $x = trim((string) ($v[$i] ?? ''));
            switch ($h) {
                case 'prix':
                    $c = wsm_ai_produits_prix($x);
                    if ($c === null) $err[] = wsm_ai_t('prix illisible « %s »', mb_substr($x, 0, 20));
                    else $p['prix_cents'] = $c;
                    break;
                case 'prix_pro':
                    // Vide, ou seulement « € » et des espaces (insécable, fine) : pas de prix pro, jamais 0 €.
                    if (str_replace([' ', "\u{00A0}", "\u{202F}", '€'], '', $x) === '') { $p['prix_pro_cents'] = null; break; }
                    $c = wsm_ai_produits_prix($x);
                    if ($c === null) $err[] = wsm_ai_t('prix pro illisible « %s »', mb_substr($x, 0, 20));
                    else $p['prix_pro_cents'] = $c;
                    break;
                case 'tva':
                    try { $p['tva_bp'] = wsm_ai_produits_tva($x); }
                    catch (InvalidArgumentException $e) { $err[] = wsm_ai_t('TVA illisible ou hors de 0 à 100 %% « %s »', mb_substr($x, 0, 20)); }
                    break;
                case 'dispo_du': case 'dispo_au':
                    $d = wsm_ai_produits_date($x);
                    if ($d === null) $err[] = wsm_ai_t('date illisible « %s »', mb_substr($x, 0, 20));
                    else $p[$h] = $d === '' ? null : $d;
                    break;
                case 'photo':
                    $mid = ctype_digit($x) ? (int) $x : 0;
                    $m = $mid > 0 && $firma ? wsm_ai_media($pdo, $mid) : null;
                    if ($m && wsm_ai_media_visible($pdo, $firma, $m)) $p['media_id'] = $mid;
                    break;
                default:
                    $p[WSM_AI_PRODUITS_COLONNES[$h]] = mb_substr($x, 0, $h === 'ref' ? 64 : ($h === 'nom' ? 200 : ($h === 'unite' ? 40 : 2000)));
            }
        }
        if (($p['ref'] ?? '') === '') $err[] = wsm_ai_t('la référence manque');
        if (($p['nom'] ?? '') === '') $err[] = wsm_ai_t('le nom manque');
        if (isset($p['ref']) && $p['ref'] !== '' && isset($lus[$p['ref']])) $err[] = wsm_ai_t('la référence « %s » est déjà à la ligne %d', $p['ref'], $lus[$p['ref']]['ligne']);
        if ($err) { $res['erreurs'][] = ['ligne' => $no, 'message' => implode(', ', $err)]; continue; }
        $lus[$p['ref']] = ['ligne' => $no, 'p' => $p];
    }
    if ($res['erreurs']) return $res;
    if (!$lus) {
        $res['erreurs'][] = ['ligne' => 2, 'message' => wsm_ai_t('Aucun produit dans le fichier.')];
        return $res;
    }

    $existants = [];
    $st = $pdo->prepare("SELECT id, ref FROM wsm_ai_produits WHERE firma_id = ?");
    $st->execute([$firmaId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $existants[(string) $r['ref']] = (int) $r['id'];
    $maintenant = wsm_ai_maintenant();
    $pdo->beginTransaction();
    try {
        foreach ($lus as $ref => $l) {
            $p = $l['p'];
            $p['actif'] = 1;
            $p['updated_at'] = $maintenant;
            if (isset($existants[$ref])) {
                $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($p)));
                $pdo->prepare("UPDATE wsm_ai_produits SET $set WHERE id = ? AND firma_id = ?")->execute([...array_values($p), $existants[$ref], $firmaId]);
                $res['maj']++;
            } else {
                $p['firma_id'] = $firmaId;
                $c = array_keys($p);
                $pdo->prepare("INSERT INTO wsm_ai_produits (" . implode(', ', $c) . ") VALUES (" . implode(', ', array_fill(0, count($c), '?')) . ")")->execute(array_values($p));
                $res['crees']++;
            }
        }
        $absents = array_diff_key($existants, $lus);
        if ($absents) {
            $in = implode(',', array_map('intval', $absents));
            $res['retires'] = $pdo->exec("UPDATE wsm_ai_produits SET actif = 0, updated_at = " . $pdo->quote($maintenant) . " WHERE firma_id = " . $firmaId . " AND actif = 1 AND id IN ($in)") ?: 0;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log("wsm_ai_produits_importer_csv ($par) : " . $e->getMessage());
        return ['crees' => 0, 'maj' => 0, 'retires' => 0, 'erreurs' => [['ligne' => 1, 'message' => wsm_ai_t('L\'import n\'a pas pu être enregistré.')]]];
    }
    return $res;
}

/** Une promotion de la table, typée. */
function wsm_ai_promotion_ligne(array $r): array {
    return [
        'id' => (int) $r['id'], 'type' => (string) $r['type'], 'libelle' => (string) $r['libelle'],
        'prix_cents' => (int) $r['prix_cents'], 'prix_avant_cents' => (int) $r['prix_avant_cents'], 'pct' => (int) $r['pct'],
        'produits' => array_values(array_map('intval', json_decode((string) ($r['produits_json'] ?? '[]'), true) ?: [])),
        'du' => $r['du'] ? substr((string) $r['du'], 0, 10) : null, 'au' => $r['au'] ? substr((string) $r['au'], 0, 10) : null,
    ];
}

/** Les promotions actives ce jour-là (aujourd'hui par défaut). */
function wsm_ai_promotions(PDO $pdo, int $firmaId, ?string $jour = null): array {
    $jour ??= date('Y-m-d');
    $st = $pdo->prepare("SELECT * FROM wsm_ai_promotions WHERE firma_id = ? AND actif = 1
                         AND (du IS NULL OR du <= ?) AND (au IS NULL OR au >= ?) ORDER BY du, id");
    $st->execute([$firmaId, $jour, $jour]);
    return array_map('wsm_ai_promotion_ligne', $st->fetchAll(PDO::FETCH_ASSOC));
}

/** Toutes les promotions d'une entreprise, échues comprises (pour les contrôles d'un catalogue). */
function wsm_ai_promotions_toutes(PDO $pdo, int $firmaId): array {
    $st = $pdo->prepare("SELECT * FROM wsm_ai_promotions WHERE firma_id = ? ORDER BY du, id");
    $st->execute([$firmaId]);
    return array_map('wsm_ai_promotion_ligne', $st->fetchAll(PDO::FETCH_ASSOC));
}

/**
 * Écrit une promotion (création, ou mise à jour si `id` est donné).
 * bundle : un lot à prix fixe (`prix_cents`), le prix d'avant est la somme des produits.
 * remise : `pct` % sur chacun des produits.
 *
 * @return array{0:bool, 1:string, 2:int}
 */
function wsm_ai_promotion_ecrire(PDO $pdo, int $firmaId, array $p): array {
    $type = (string) ($p['type'] ?? '');
    if (!in_array($type, ['bundle', 'remise'], true)) return [false, wsm_ai_t('Type de promotion inconnu.'), 0];
    $libelle = mb_substr(trim((string) ($p['libelle'] ?? '')), 0, 200);
    if ($libelle === '') return [false, wsm_ai_t('Le libellé manque.'), 0];
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($p['produits'] ?? [])), fn($i) => $i > 0)));
    if (!$ids) return [false, wsm_ai_t('Choisissez au moins un produit.'), 0];
    $st = $pdo->prepare("SELECT id, prix_cents FROM wsm_ai_produits WHERE firma_id = ? AND id IN (" . implode(',', $ids) . ")");
    $st->execute([$firmaId]);
    $prix = array_column($st->fetchAll(PDO::FETCH_ASSOC), 'prix_cents', 'id');
    if (count($prix) !== count($ids)) return [false, wsm_ai_t('Un des produits n\'est pas dans votre liste.'), 0];
    $du = wsm_ai_produits_date((string) ($p['du'] ?? ''));
    $au = wsm_ai_produits_date((string) ($p['au'] ?? ''));
    if ($du === null || $au === null || ($du !== '' && $au !== '' && $au < $du)) return [false, wsm_ai_t('Les dates de la promotion sont fausses.'), 0];
    $pct = 0; $cents = 0; $avant = 0;
    if ($type === 'remise') {
        $pct = (int) ($p['pct'] ?? 0);
        if ($pct < 1 || $pct > 90) return [false, wsm_ai_t('La remise va de 1 à 90 %.'), 0];
    } else {
        $cents = (int) ($p['prix_cents'] ?? 0);
        if ($cents <= 0) return [false, wsm_ai_t('Le prix du lot manque.'), 0];
        $avant = (int) array_sum(array_map('intval', $prix));
    }
    $val = [$type, $libelle, $cents, $avant, $pct, json_encode($ids), $du ?: null, $au ?: null];
    $id = (int) ($p['id'] ?? 0);
    if ($id > 0) {
        $u = $pdo->prepare("UPDATE wsm_ai_promotions SET type = ?, libelle = ?, prix_cents = ?, prix_avant_cents = ?, pct = ?, produits_json = ?, du = ?, au = ? WHERE id = ? AND firma_id = ?");
        $u->execute([...$val, $id, $firmaId]);
        if ($u->rowCount() === 0) return [false, wsm_ai_t('Promotion introuvable.'), 0];
        return [true, wsm_ai_t('Promotion enregistrée.'), $id];
    }
    $pdo->prepare("INSERT INTO wsm_ai_promotions (type, libelle, prix_cents, prix_avant_cents, pct, produits_json, du, au, firma_id) VALUES (?,?,?,?,?,?,?,?,?)")
        ->execute([...$val, $firmaId]);
    return [true, wsm_ai_t('Promotion enregistrée.'), (int) $pdo->lastInsertId()];
}

/** Un prix affiché : « 1,20 € » en français, « € 1,20 » en néerlandais (espace insécable). */
function wsm_ai_prix_txt(int $cents, string $lang): string {
    $n = number_format($cents / 100, 2, ',', "\u{202F}");
    return $lang === 'nl' ? "€\u{00A0}" . $n : $n . "\u{00A0}€";
}
