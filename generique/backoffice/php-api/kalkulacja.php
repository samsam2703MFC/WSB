<?php
// ============================================================================
//  kalkulacja.php — la marge d'un produit, calculée depuis sa recette.
//
//  Client, 28.11.2026 : « pour chaque produit, un bouton calcul des marges où
//  ils peuvent créer la recette du produit de façon facile (tableau avec
//  ajouter une ligne), créer leur base de matières premières et de catégories,
//  rajouter des frais ».
//
//  CE QUI EST GARDÉ, par boutique (sa propre base) :
//    wsm_surowce_kat        les catégories de matières premières
//    wsm_surowce            la base des matières premières : unité, prix net
//                           à l'unité, fournisseur
//    wsm_koszty_szablony    les frais types (main d'œuvre, emballage,
//                           commission) proposés dans chaque nouvelle recette
//    wsm_receptury          la recette d'un produit : combien d'unités elle
//                           donne (wydajność), la marge visée, le coût calculé
//    wsm_receptury_poz      ses lignes de matières premières
//    wsm_receptury_koszty   ses frais
//
//  LE COÛT DE LA RECETTE DEVIENT LA CENA ZAKUPU du produit (base_cost) : la
//  liste Produkty, la fiche, l'Audyt lisent déjà ce champ. Changer le prix
//  d'une matière première recalcule toutes les recettes qui l'utilisent.
//
//  LES TROIS SORTES DE FRAIS :
//    ilosc   quantité × taux     (1,5 h × 45 zł ; 2 boîtes × 3 zł)
//    stala   montant fixe        (emballage 12 zł)
//    proc    % du prix brut      (commission de paiement 1,9 %)
//  Matières et frais ilosc / stala valent pour TOUTE la recette et se
//  partagent entre ses unités (wydajność) ; la commission se prend sur le
//  prix d'une unité vendue.
// ============================================================================
declare(strict_types=1);

const WSM_KALK_SPOSOBY = ['ilosc' => 'ilość × stawka', 'stala' => 'kwota stała', 'proc' => '% ceny brutto'];
const WSM_KALK_JEDNOSTKI = ['szt.', 'kg', 'g', 'l', 'ml', 'm', 'cm', 'pęczek', 'opak.', 'h'];
const WSM_KALK_MAX_POZ = 60;

/** Les tables, créées au premier passage (MySQL en ligne, SQLite en local). */
function wsm_kalk_ensure(PDO $pdo): void {
    if (wsm_table_exists($pdo, 'wsm_receptury_koszty') && wsm_table_exists($pdo, 'wsm_koszty_szablony')) return;
    $my = (wsm_config()['engine'] ?? '') === 'mysql';
    $id  = $my ? 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $v   = fn(int $n): string => $my ? "VARCHAR($n)" : 'TEXT';
    $dec = $my ? 'DECIMAL(14,4)' : 'REAL';
    $dt  = $my ? 'DATETIME NULL DEFAULT NULL' : 'TEXT DEFAULT NULL';
    $suf = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS wsm_surowce_kat (id $id, nazwa {$v(80)} NOT NULL, sort_order INT NOT NULL DEFAULT 0)$suf");
    $pdo->exec("CREATE TABLE IF NOT EXISTS wsm_surowce (id $id, nazwa {$v(120)} NOT NULL, kat_id INT NULL DEFAULT NULL,
        jednostka {$v(16)} NOT NULL DEFAULT 'szt.', cena $dec NOT NULL DEFAULT 0, dostawca {$v(120)} NOT NULL DEFAULT '',
        aktywny INT NOT NULL DEFAULT 1, zmieniono $dt)$suf");
    $pdo->exec("CREATE TABLE IF NOT EXISTS wsm_receptury (product_id {$v(48)} NOT NULL PRIMARY KEY, wydajnosc $dec NOT NULL DEFAULT 1,
        cel $dec NOT NULL DEFAULT 0, koszt $dec NOT NULL DEFAULT 0, zmieniono $dt, kto {$v(120)} NOT NULL DEFAULT '')$suf");
    $pdo->exec("CREATE TABLE IF NOT EXISTS wsm_receptury_poz (id $id, product_id {$v(48)} NOT NULL, surowiec_id INT NOT NULL,
        ilosc $dec NOT NULL DEFAULT 0, sort_order INT NOT NULL DEFAULT 0)$suf");
    $pdo->exec("CREATE TABLE IF NOT EXISTS wsm_receptury_koszty (id $id, product_id {$v(48)} NOT NULL, nazwa {$v(120)} NOT NULL,
        sposob {$v(8)} NOT NULL DEFAULT 'stala', ilosc $dec NOT NULL DEFAULT 1, stawka $dec NOT NULL DEFAULT 0, sort_order INT NOT NULL DEFAULT 0)$suf");
    $pdo->exec("CREATE TABLE IF NOT EXISTS wsm_koszty_szablony (id $id, nazwa {$v(120)} NOT NULL, sposob {$v(8)} NOT NULL DEFAULT 'stala',
        ilosc $dec NOT NULL DEFAULT 1, stawka $dec NOT NULL DEFAULT 0, domyslny INT NOT NULL DEFAULT 1, sort_order INT NOT NULL DEFAULT 0)$suf");
}

/** « 1,5 » / « 1.5 » / « 1 234,50 » → 1.5 ; null si ce n'est pas un nombre ≥ 0. */
function wsm_kalk_liczba(string $s): ?float {
    $s = str_replace([' ', "\u{a0}", 'zł', '%'], '', trim($s));
    if ($s === '') return 0.0;
    $s = str_replace(',', '.', $s);
    if (!preg_match('/^\d{1,9}(\.\d{1,4})?$/', $s)) return null;
    return (float) $s;
}

function wsm_kalk_sposob(string $s): string { return isset(WSM_KALK_SPOSOBY[$s]) ? $s : 'stala'; }

// ---------------------------------------------------------------------------
//  Lire
// ---------------------------------------------------------------------------

/** @return array<int, array{id:int, nazwa:string, sort_order:int, n:int}> */
function wsm_kalk_kategorie(PDO $pdo): array {
    $out = [];
    foreach ($pdo->query("SELECT k.id, k.nazwa, k.sort_order, (SELECT COUNT(*) FROM wsm_surowce s WHERE s.kat_id = k.id AND s.aktywny = 1) AS n
                            FROM wsm_surowce_kat k ORDER BY k.sort_order, k.nazwa")->fetchAll() ?: [] as $r) {
        $out[(int) $r['id']] = ['id' => (int) $r['id'], 'nazwa' => (string) $r['nazwa'], 'sort_order' => (int) $r['sort_order'], 'n' => (int) $r['n']];
    }
    return $out;
}

/** Les matières premières actives (et les inactives encore citées par une recette, si $wszystkie). */
function wsm_kalk_surowce(PDO $pdo, bool $wszystkie = false): array {
    $out = [];
    $sql = "SELECT s.*, (SELECT COUNT(DISTINCT p.product_id) FROM wsm_receptury_poz p WHERE p.surowiec_id = s.id) AS w
              FROM wsm_surowce s" . ($wszystkie ? '' : ' WHERE s.aktywny = 1') . " ORDER BY s.nazwa";
    foreach ($pdo->query($sql)->fetchAll() ?: [] as $r) {
        $out[(int) $r['id']] = ['id' => (int) $r['id'], 'nazwa' => (string) $r['nazwa'], 'kat_id' => $r['kat_id'] !== null ? (int) $r['kat_id'] : null,
                                'jednostka' => (string) $r['jednostka'], 'cena' => (float) $r['cena'], 'dostawca' => (string) $r['dostawca'],
                                'aktywny' => (int) $r['aktywny'], 'zmieniono' => (string) ($r['zmieniono'] ?? ''), 'w' => (int) $r['w']];
    }
    return $out;
}

function wsm_kalk_szablony(PDO $pdo): array {
    $out = [];
    foreach ($pdo->query("SELECT * FROM wsm_koszty_szablony ORDER BY sort_order, id")->fetchAll() ?: [] as $r) {
        $out[(int) $r['id']] = ['id' => (int) $r['id'], 'nazwa' => (string) $r['nazwa'], 'sposob' => wsm_kalk_sposob((string) $r['sposob']),
                                'ilosc' => (float) $r['ilosc'], 'stawka' => (float) $r['stawka'], 'domyslny' => (int) $r['domyslny']];
    }
    return $out;
}

/** La recette d'un produit, ou null s'il n'en a pas. */
function wsm_kalk_receptura(PDO $pdo, string $pid): ?array {
    $st = $pdo->prepare("SELECT * FROM wsm_receptury WHERE product_id = ?");
    $st->execute([$pid]);
    $r = $st->fetch();
    if (!$r) return null;
    $st = $pdo->prepare("SELECT surowiec_id, ilosc FROM wsm_receptury_poz WHERE product_id = ? ORDER BY sort_order, id");
    $st->execute([$pid]);
    $poz = array_map(fn($x) => ['surowiec_id' => (int) $x['surowiec_id'], 'ilosc' => (float) $x['ilosc']], $st->fetchAll() ?: []);
    $st = $pdo->prepare("SELECT nazwa, sposob, ilosc, stawka FROM wsm_receptury_koszty WHERE product_id = ? ORDER BY sort_order, id");
    $st->execute([$pid]);
    $koszty = array_map(fn($x) => ['nazwa' => (string) $x['nazwa'], 'sposob' => wsm_kalk_sposob((string) $x['sposob']),
                                   'ilosc' => (float) $x['ilosc'], 'stawka' => (float) $x['stawka']], $st->fetchAll() ?: []);
    return ['wydajnosc' => max(1.0, (float) $r['wydajnosc']), 'cel' => (float) $r['cel'], 'koszt' => (float) $r['koszt'],
            'zmieniono' => (string) ($r['zmieniono'] ?? ''), 'kto' => (string) $r['kto'], 'poz' => $poz, 'koszty' => $koszty];
}

/** Une recette vide, préremplie des frais types « domyślne ». */
function wsm_kalk_nowa(PDO $pdo): array {
    $koszty = [];
    foreach (wsm_kalk_szablony($pdo) as $t) {
        if ($t['domyslny']) $koszty[] = ['nazwa' => $t['nazwa'], 'sposob' => $t['sposob'], 'ilosc' => $t['ilosc'], 'stawka' => $t['stawka']];
    }
    return ['wydajnosc' => 1.0, 'cel' => 0.0, 'koszt' => 0.0, 'zmieniono' => '', 'kto' => '', 'poz' => [], 'koszty' => $koszty];
}

// ---------------------------------------------------------------------------
//  Calculer
// ---------------------------------------------------------------------------

/**
 * Le compte d'UNE unité vendue, en złotych.
 *
 * @param array $rec      wsm_kalk_receptura() / wsm_kalk_nowa()
 * @param array $surowce  wsm_kalk_surowce(…, true), indexé par id
 * @return array{surowce:float, koszty:float, razem:float, netto:float, zysk:float, marza:float, narzut:float, sugestia:?float}
 */
function wsm_kalk_licz(array $rec, array $surowce, float $brutto, float $vat): array {
    $wyd = max(1.0, (float) ($rec['wydajnosc'] ?? 1));
    $sur = 0.0;
    foreach ($rec['poz'] as $p) $sur += (float) $p['ilosc'] * (float) ($surowce[$p['surowiec_id']]['cena'] ?? 0);
    $stale = 0.0; $proc = 0.0;
    foreach ($rec['koszty'] as $k) {
        if ($k['sposob'] === 'proc') $proc += (float) $k['ilosc'] / 100;
        elseif ($k['sposob'] === 'stala') $stale += (float) $k['stawka'];
        else $stale += (float) $k['ilosc'] * (float) $k['stawka'];
    }
    $sur /= $wyd; $stale /= $wyd;
    $koszty = $stale + $proc * $brutto;
    $razem = $sur + $koszty;
    $netto = $brutto / (1 + $vat);
    $zysk = $netto - $razem;
    // Le prix qui donne la marge visée : netto·(1 − cel) − proc·brutto = coûts fixes.
    $cel = (float) ($rec['cel'] ?? 0) / 100;
    $den = (1 - $cel) - $proc * (1 + $vat);
    $sug = ($cel > 0 && $cel < 1 && $den > 0) ? ($sur + $stale) / $den * (1 + $vat) : null;
    return ['surowce' => $sur, 'koszty' => $koszty, 'razem' => $razem, 'netto' => $netto, 'zysk' => $zysk,
            'marza' => $netto > 0 ? $zysk / $netto * 100 : 0.0, 'narzut' => $razem > 0 ? $zysk / $razem * 100 : 0.0,
            'sugestia' => $sug !== null ? ceil($sug) : null];
}

/** Le prix brut et le taux de TVA d'un produit, ou null s'il n'existe pas. */
function wsm_kalk_produkt(PDO $pdo, string $pid): ?array {
    $st = $pdo->prepare("SELECT id, nom, prix, vat_rate, base_cost, image_url, category_id FROM wsm_products WHERE id = ?");
    $st->execute([$pid]);
    $p = $st->fetch();
    return $p ?: null;
}

/**
 * Recalcule le coût des recettes et l'écrit comme cena zakupu (base_cost).
 * $pids null : toutes les recettes. Rend le nombre de produits mis à jour.
 */
function wsm_kalk_przelicz(PDO $pdo, ?array $pids = null): int {
    if ($pids === []) return 0;
    $surowce = wsm_kalk_surowce($pdo, true);
    $liste = $pids ?? array_map('strval', $pdo->query("SELECT product_id FROM wsm_receptury")->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $n = 0;
    $upR = $pdo->prepare("UPDATE wsm_receptury SET koszt = ? WHERE product_id = ?");
    $upP = $pdo->prepare("UPDATE wsm_products SET base_cost = ? WHERE id = ?");
    foreach (array_unique($liste) as $pid) {
        $rec = wsm_kalk_receptura($pdo, (string) $pid);
        $p = $rec ? wsm_kalk_produkt($pdo, (string) $pid) : null;
        if (!$rec || !$p) continue;
        $w = wsm_kalk_licz($rec, $surowce, (float) $p['prix'], (float) ($p['vat_rate'] ?? 0.23));
        $upR->execute([round($w['razem'], 4), $pid]);
        $upP->execute([round($w['razem'], 2), $pid]);
        $n++;
    }
    return $n;
}

/** Les produits dont la recette utilise ces matières premières. */
function wsm_kalk_produkty_z(PDO $pdo, array $surowceIds): array {
    $ids = array_values(array_filter(array_map('intval', $surowceIds), fn($i) => $i > 0));
    if (!$ids) return [];
    $st = $pdo->prepare("SELECT DISTINCT product_id FROM wsm_receptury_poz WHERE surowiec_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
    $st->execute($ids);
    return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
}

// ---------------------------------------------------------------------------
//  Écrire
// ---------------------------------------------------------------------------

/**
 * Enregistre une matière première (nouvelle si $id null). Un prix changé
 * recalcule les recettes qui l'utilisent. Rend [id, erreurs].
 */
function wsm_kalk_surowiec_bledy(array $in): array {
    $e = [];
    $nazwa = trim((string) ($in['nazwa'] ?? ''));
    if ($nazwa === '') $e['nazwa'] = 'podaj nazwę';
    elseif (mb_strlen($nazwa) > 120) $e['nazwa'] = 'maks. 120 znaków';
    $j = trim((string) ($in['jednostka'] ?? 'szt.'));
    if ($j === '' || mb_strlen($j) > 16) $e['jednostka'] = 'jednostka, np. szt., kg, m';
    if (wsm_kalk_liczba((string) ($in['cena'] ?? '0')) === null) $e['cena'] = 'cena, np. 12,50';
    return $e;
}

function wsm_kalk_surowiec_zapisz(PDO $pdo, array $in, ?int $id = null): array {
    $e = wsm_kalk_surowiec_bledy($in);
    if ($e) return [0, $e];
    $nazwa = trim((string) $in['nazwa']);
    $j = trim((string) ($in['jednostka'] ?? 'szt.'));
    $cena = (float) wsm_kalk_liczba((string) ($in['cena'] ?? '0'));
    $kat = (int) ($in['kat_id'] ?? 0);
    $dost = mb_substr(trim((string) ($in['dostawca'] ?? '')), 0, 120);
    $kat = $kat > 0 && isset(wsm_kalk_kategorie($pdo)[$kat]) ? $kat : null;
    $now = date('Y-m-d H:i:s');
    if ($id) {
        $st = $pdo->prepare("SELECT cena FROM wsm_surowce WHERE id = ?");
        $st->execute([$id]);
        $stara = $st->fetchColumn();
        if ($stara === false) return [0, ['nazwa' => 'nie ma takiego surowca']];
        $pdo->prepare("UPDATE wsm_surowce SET nazwa = ?, kat_id = ?, jednostka = ?, cena = ?, dostawca = ?, zmieniono = ? WHERE id = ?")
            ->execute([$nazwa, $kat, $j, $cena, $dost, $now, $id]);
        if (abs((float) $stara - $cena) > 0.00001) wsm_kalk_przelicz($pdo, wsm_kalk_produkty_z($pdo, [$id]));
        return [$id, []];
    }
    $pdo->prepare("INSERT INTO wsm_surowce (nazwa, kat_id, jednostka, cena, dostawca, aktywny, zmieniono) VALUES (?,?,?,?,?,1,?)")
        ->execute([$nazwa, $kat, $j, $cena, $dost, $now]);
    return [(int) $pdo->lastInsertId(), []];
}

/** Retire une matière première : effacée si aucune recette ne la cite, sinon désactivée. */
function wsm_kalk_surowiec_usun(PDO $pdo, int $id): string {
    if (wsm_kalk_produkty_z($pdo, [$id])) {
        $pdo->prepare("UPDATE wsm_surowce SET aktywny = 0 WHERE id = ?")->execute([$id]);
        return 'ukryty';
    }
    $pdo->prepare("DELETE FROM wsm_surowce WHERE id = ?")->execute([$id]);
    return 'usuniety';
}

/** Ajoute ou renomme une catégorie. Rend [id, erreur]. */
function wsm_kalk_kat_zapisz(PDO $pdo, string $nazwa, ?int $id = null): array {
    $nazwa = trim($nazwa);
    if ($nazwa === '' || mb_strlen($nazwa) > 80) return [0, 'nazwa kategorii: 1–80 znaków'];
    foreach (wsm_kalk_kategorie($pdo) as $k) {
        if (mb_strtolower($k['nazwa']) === mb_strtolower($nazwa) && $k['id'] !== $id) return [$k['id'], 'taka kategoria już jest'];
    }
    if ($id) { $pdo->prepare("UPDATE wsm_surowce_kat SET nazwa = ? WHERE id = ?")->execute([$nazwa, $id]); return [$id, '']; }
    $pdo->prepare("INSERT INTO wsm_surowce_kat (nazwa, sort_order) VALUES (?, ?)")
        ->execute([$nazwa, (int) $pdo->query("SELECT COALESCE(MAX(sort_order), 0) + 10 FROM wsm_surowce_kat")->fetchColumn()]);
    return [(int) $pdo->lastInsertId(), ''];
}

/** Supprime une catégorie ; ses matières premières restent, sans catégorie. */
function wsm_kalk_kat_usun(PDO $pdo, int $id): void {
    $pdo->prepare("UPDATE wsm_surowce SET kat_id = NULL WHERE kat_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM wsm_surowce_kat WHERE id = ?")->execute([$id]);
}

/** Enregistre un frais type. Rend [id, erreurs]. */
function wsm_kalk_szablon_zapisz(PDO $pdo, array $in, ?int $id = null): array {
    $e = [];
    $nazwa = trim((string) ($in['nazwa'] ?? ''));
    if ($nazwa === '' || mb_strlen($nazwa) > 120) $e['nazwa'] = 'nazwa: 1–120 znaków';
    $sp = wsm_kalk_sposob((string) ($in['sposob'] ?? 'stala'));
    $il = wsm_kalk_liczba((string) ($in['ilosc'] ?? '1'));
    $sw = wsm_kalk_liczba((string) ($in['stawka'] ?? '0'));
    if ($il === null) $e['ilosc'] = 'liczba';
    if ($sw === null) $e['stawka'] = 'liczba';
    if ($sp === 'proc' && $il !== null && $il >= 100) $e['ilosc'] = 'mniej niż 100 %';
    if ($e) return [0, $e];
    $dom = !empty($in['domyslny']) ? 1 : 0;
    if ($id) {
        $pdo->prepare("UPDATE wsm_koszty_szablony SET nazwa = ?, sposob = ?, ilosc = ?, stawka = ?, domyslny = ? WHERE id = ?")
            ->execute([$nazwa, $sp, $il, $sw, $dom, $id]);
        return [$id, []];
    }
    $pdo->prepare("INSERT INTO wsm_koszty_szablony (nazwa, sposob, ilosc, stawka, domyslny, sort_order) VALUES (?,?,?,?,?,?)")
        ->execute([$nazwa, $sp, $il, $sw, $dom, (int) $pdo->query("SELECT COALESCE(MAX(sort_order), 0) + 10 FROM wsm_koszty_szablony")->fetchColumn()]);
    return [(int) $pdo->lastInsertId(), []];
}

function wsm_kalk_szablon_usun(PDO $pdo, int $id): void {
    $pdo->prepare("DELETE FROM wsm_koszty_szablony WHERE id = ?")->execute([$id]);
}

/**
 * Lit le formulaire d'une recette. Une ligne sans matière première (ou à
 * quantité nulle) est ignorée ; « nowy » + un nom crée la matière première
 * au passage. Rend [recette, erreurs] — rien n'est écrit ici.
 */
function wsm_kalk_z_formularza(PDO $pdo, array $post): array {
    $e = [];
    $wyd = wsm_kalk_liczba((string) ($post['wydajnosc'] ?? '1'));
    if ($wyd === null || $wyd < 1) { $e['wydajnosc'] = 'co najmniej 1'; $wyd = 1.0; }
    $cel = wsm_kalk_liczba((string) ($post['cel'] ?? '0'));
    if ($cel === null || $cel >= 100) { $e['cel'] = 'marża w %, mniej niż 100'; $cel = 0.0; }
    $surowce = wsm_kalk_surowce($pdo, true);
    $poz = []; $nowe = [];
    $sIds = (array) ($post['s'] ?? []); $ilo = (array) ($post['q'] ?? []);
    foreach ($sIds as $i => $sid) {
        if (count($poz) >= WSM_KALK_MAX_POZ) break;
        $sid = (string) $sid;
        $q = wsm_kalk_liczba((string) ($ilo[$i] ?? ''));
        if ($sid === '' || $sid === '0') continue;
        if ($q === null) { $e['q' . $i] = 'ilość, np. 1,5'; continue; }
        if ($q <= 0) continue;
        if ($sid === 'nowy') {
            $nz = trim((string) ($post['nz'][$i] ?? ''));
            if ($nz === '') { $e['nz' . $i] = 'nazwa nowego surowca'; continue; }
            $nowe[$i] = ['nazwa' => $nz, 'jednostka' => (string) ($post['nj'][$i] ?? 'szt.'), 'cena' => (string) ($post['nc'][$i] ?? '0'),
                         'kat_id' => (string) ($post['nk'][$i] ?? '0')];
            $poz[] = ['surowiec_id' => -1 - $i, 'ilosc' => $q];
            continue;
        }
        if (!isset($surowce[(int) $sid])) { $e['s' . $i] = 'nieznany surowiec'; continue; }
        $poz[] = ['surowiec_id' => (int) $sid, 'ilosc' => $q];
    }
    $koszty = [];
    foreach ((array) ($post['kn'] ?? []) as $i => $kn) {
        $kn = trim((string) $kn);
        $sp = wsm_kalk_sposob((string) ($post['ks'][$i] ?? 'stala'));
        $il = wsm_kalk_liczba((string) ($post['ki'][$i] ?? ($sp === 'stala' ? '1' : '0')));
        $sw = wsm_kalk_liczba((string) ($post['kw'][$i] ?? '0'));
        if ($kn === '') continue;
        if ($il === null || $sw === null) { $e['k' . $i] = 'liczby, np. 1,5 albo 45'; continue; }
        if ($sp === 'proc' && $il >= 100) { $e['k' . $i] = 'mniej niż 100 %'; continue; }
        $koszty[] = ['nazwa' => mb_substr($kn, 0, 120), 'sposob' => $sp, 'ilosc' => $sp === 'stala' ? 1.0 : $il, 'stawka' => $sp === 'proc' ? 0.0 : $sw];
    }
    return [['wydajnosc' => $wyd, 'cel' => $cel, 'koszt' => 0.0, 'poz' => $poz, 'koszty' => $koszty, 'nowe' => $nowe], $e];
}

/**
 * Enregistre la recette d'un produit (matières premières nouvelles comprises),
 * recalcule son coût et le pose comme cena zakupu. Rend [ok, erreurs, calcul].
 */
function wsm_kalk_zapisz(PDO $pdo, string $pid, array $post, string $kto): array {
    $p = wsm_kalk_produkt($pdo, $pid);
    if (!$p) return [false, ['produkt' => 'nie ma takiego produktu'], null];
    [$rec, $e] = wsm_kalk_z_formularza($pdo, $post);
    foreach ($rec['nowe'] as $i => $n) {
        foreach (wsm_kalk_surowiec_bledy($n) as $k => $m) $e['n' . $k . $i] = 'nowy surowiec: ' . $m;
    }
    if ($e) return [false, $e, null];
    wsm_tx($pdo, function () use ($pdo, $pid, &$rec, $kto): void {
        // Les matières premières nouvelles, créées dans la même transaction.
        $map = [];
        foreach ($rec['nowe'] as $i => $n) { [$nid] = wsm_kalk_surowiec_zapisz($pdo, $n + ['dostawca' => ''], null); $map[-1 - $i] = $nid; }
        foreach ($rec['poz'] as &$x) if ($x['surowiec_id'] < 0) $x['surowiec_id'] = $map[$x['surowiec_id']] ?? 0;
        unset($x);
        $pdo->prepare("DELETE FROM wsm_receptury_poz WHERE product_id = ?")->execute([$pid]);
        $pdo->prepare("DELETE FROM wsm_receptury_koszty WHERE product_id = ?")->execute([$pid]);
        $pdo->prepare("DELETE FROM wsm_receptury WHERE product_id = ?")->execute([$pid]);
        $pdo->prepare("INSERT INTO wsm_receptury (product_id, wydajnosc, cel, koszt, zmieniono, kto) VALUES (?,?,?,0,?,?)")
            ->execute([$pid, $rec['wydajnosc'], $rec['cel'], date('Y-m-d H:i:s'), mb_substr($kto, 0, 120)]);
        $ins = $pdo->prepare("INSERT INTO wsm_receptury_poz (product_id, surowiec_id, ilosc, sort_order) VALUES (?,?,?,?)");
        foreach ($rec['poz'] as $i => $x) if ($x['surowiec_id'] > 0) $ins->execute([$pid, $x['surowiec_id'], $x['ilosc'], $i]);
        $ins = $pdo->prepare("INSERT INTO wsm_receptury_koszty (product_id, nazwa, sposob, ilosc, stawka, sort_order) VALUES (?,?,?,?,?,?)");
        foreach ($rec['koszty'] as $i => $k) $ins->execute([$pid, $k['nazwa'], $k['sposob'], $k['ilosc'], $k['stawka'], $i]);
        wsm_kalk_przelicz($pdo, [$pid]);
    });
    $zap = wsm_kalk_receptura($pdo, $pid);
    return [true, [], wsm_kalk_licz($zap, wsm_kalk_surowce($pdo, true), (float) $p['prix'], (float) ($p['vat_rate'] ?? 0.23))];
}

/** Supprime la recette d'un produit ; sa cena zakupu redevient saisie à la main (elle garde la dernière valeur). */
function wsm_kalk_usun(PDO $pdo, string $pid): void {
    wsm_tx($pdo, function () use ($pdo, $pid): void {
        foreach (['wsm_receptury_poz', 'wsm_receptury_koszty', 'wsm_receptury'] as $t) {
            $pdo->prepare("DELETE FROM $t WHERE product_id = ?")->execute([$pid]);
        }
    });
}

/** Les produits qui ont une recette : [product_id => koszt]. */
function wsm_kalk_z_receptura(PDO $pdo): array {
    $out = [];
    try {
        foreach ($pdo->query("SELECT product_id, koszt, cel FROM wsm_receptury")->fetchAll() ?: [] as $r) {
            $out[(string) $r['product_id']] = ['koszt' => (float) $r['koszt'], 'cel' => (float) $r['cel']];
        }
    } catch (Throwable $e) { /* tables pas encore créées */ }
    return $out;
}
