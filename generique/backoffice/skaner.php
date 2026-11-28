<?php
// ============================================================================
//  skaner.php — le magasin au lecteur de codes-barres (ou à l'appareil photo).
//
//  Demande du magasin (Szoko, 26/11/2026) : « que le système sache à quel
//  produit ajouter une quantité quand on scanne, et ce qui sort quand on prend
//  des produits ». Trois modes, un seul geste — scanner :
//
//    Przyjęcie   une livraison : chaque scan ajoute une pièce au bon (PZ) ;
//                les quantités et le prix d'achat se corrigent avant d'enregistrer.
//    Wydanie     ce qui sort du magasin hors commande (atelier, échantillons,
//                casse) : chaque scan ajoute une pièce ; un motif est exigé.
//    Sprawdź     le scan montre le produit et son stock, sans rien changer.
//
//  Les sorties d'une COMMANDE ne passent pas ici : le stock baisse déjà au
//  moment de la commande. Leur contrôle au scanner est l'emballage
//  (pakowanie.php), qui vérifie qu'on met les bons produits dans le colis.
//
//  Un code inconnu se rattache sur place à un produit de la base (recherche
//  par nom ou SKU, ceux sans EAN d'abord), ou devient un produit NOUVEAU
//  (brouillon, pas en boutique, avec son EAN) : la fois suivante, le scanner
//  le reconnaît.
//
//  Un lecteur USB ou Bluetooth « tape » le code puis Entrée : le champ de scan
//  garde le focus. Sur téléphone, « Aparat » lit le code avec la caméra
//  (BarcodeDetector, Chrome / Android) quand le navigateur le permet.
//
//  Lecture : tout compte qui ouvre le Magazyn. Écriture : Centrala.
// ============================================================================
declare(strict_types=1);
require_once __DIR__ . '/console.php';
[$pdo, $me, $isAdmin] = console_boot();
$API = console_api_dir();
require_once $API . '/shop.php';
require_once $API . '/stock.php';
require_once $API . '/ean.php';

$tryby = ['przyjecie' => 'Przyjęcie (PZ)', 'wydanie' => 'Wydanie / ubytek', 'sprawdz' => 'Sprawdź produkt'];
$tryb = (string) ($_GET['tryb'] ?? $_POST['tryb'] ?? 'przyjecie');
if (!isset($tryby[$tryb])) $tryb = 'przyjecie';
$actor = (string) ($me['nom'] ?? '');

// ─── Les écritures ───────────────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $json = in_array($_POST['akcja'] ?? '', ['przypisz', 'nowy', 'przyjmij1', 'zdjecie'], true);
    if (!console_csrf_ok()) {
        if ($json) { header('Content-Type: application/json'); echo json_encode(['err' => 'Formularz wygasł — odśwież stronę.']); exit; }
        http_response_code(400); exit('Bad request.');
    }
    if (!$isAdmin) {
        if ($json) { header('Content-Type: application/json'); echo json_encode(['err' => 'Tylko rola Centrala może zmieniać magazyn.']); exit; }
        header('Location: skaner.php?tryb=' . $tryb . '&k=err&ok=' . rawurlencode('Tylko rola Centrala może zmieniać magazyn.'), true, 303); exit;
    }
    $akcja = (string) ($_POST['akcja'] ?? '');

    // Un code inconnu, rattaché à un produit depuis le scanner.
    if ($akcja === 'przypisz') {
        header('Content-Type: application/json');
        $pid = (string) ($_POST['product_id'] ?? '');
        $err = wsm_ean_assign($pdo, $pid, (string) ($_POST['ean'] ?? ''), $actor);
        if ($err !== null) { echo json_encode(['err' => $err]); exit; }
        echo json_encode(['ok' => true, 'produkt' => wsm_ean_find($pdo, (string) $_POST['ean'])]);
        exit;
    }

    // « Od razu na stan » : chaque scan entre tout de suite dans le stock, dans
    // le PZ de la séance (créé au premier scan) ; −1 = cofnij.
    if ($akcja === 'przyjmij1') {
        header('Content-Type: application/json');
        $q = (int) ($_POST['qty'] ?? 1);
        if ($q !== 1 && $q !== -1) { echo json_encode(['err' => 'ilość']); exit; }
        [$r, $err] = wsm_stock_receive_scan($pdo, (int) ($_POST['doc_id'] ?? 0) ?: null, [
            'partner' => trim((string) ($_POST['partner'] ?? '')), 'ref' => trim((string) ($_POST['ref'] ?? '')),
            'issued_at' => date('Y-m-d'), 'note' => 'skaner — od razu na stan', 'actor' => $actor,
        ], (string) ($_POST['product_id'] ?? ''), $q, (int) round(((float) str_replace(',', '.', (string) ($_POST['cost'] ?? '0'))) * 100));
        echo json_encode($err !== null ? ['err' => $err] : ['ok' => true] + $r, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Un code inconnu qui est un produit NOUVEAU : créé en brouillon avec son EAN.
    if ($akcja === 'nowy') {
        header('Content-Type: application/json');
        [$pid, $err] = wsm_ean_nowy_produkt($pdo, (string) ($_POST['nazwa'] ?? ''), (int) ($_POST['category_id'] ?? 0),
                                            (string) ($_POST['cena'] ?? ''), (string) ($_POST['ean'] ?? ''), $actor);
        if ($err !== null) { echo json_encode(['err' => $err]); exit; }
        $p = wsm_ean_find($pdo, (string) $_POST['ean']);
        echo json_encode(['ok' => true, 'produkt' => ['id' => $pid, 'nom' => $p['nom'] ?? '', 'ean' => $p['ean'] ?? '',
                          'sku' => '', 'stock' => 0, 'active' => 1, 'kat' => (int) ($_POST['category_id'] ?? 0), 'img' => '']], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // La photo d'un article créé depuis le scanner (fenêtre « Nieznany kod », écran 3) :
    // seulement s'il n'en a pas encore — on ne remplace pas une photo depuis l'entrepôt.
    if ($akcja === 'zdjecie') {
        header('Content-Type: application/json');
        require_once $API . '/media.php';
        $pid = (string) ($_POST['product_id'] ?? '');
        $st = $pdo->prepare("SELECT image_url FROM wsm_products WHERE id = ?");
        $st->execute([$pid]);
        $avant = $st->fetchColumn();
        if ($avant === false) { echo json_encode(['err' => 'nieznany produkt']); exit; }
        if ((string) $avant !== '') { echo json_encode(['err' => 'produkt ma już zdjęcie']); exit; }
        [$url, $err] = wsm_media_store($_FILES['zdjecie'] ?? []);
        if ($err !== null || $url === null) { echo json_encode(['err' => $err ?? 'zdjęcie nie zapisane']); exit; }
        $pdo->prepare("UPDATE wsm_products SET image_url = ? WHERE id = ?")->execute([$url, $pid]);
        if (function_exists('wsm_audit')) wsm_audit($pdo, $actor, 'Zdjęcie ze skanera', 'wsm_products ' . $pid, 'Magazyn');
        echo json_encode(['ok' => true, 'img' => img_src($url)]);
        exit;
    }

    // Les lignes scannées : [{pid, qty, cost}] en JSON, recontrôlées ici.
    $lignes = [];
    foreach ((array) json_decode((string) ($_POST['lignes'] ?? '[]'), true) as $l) {
        $pid = (string) ($l['pid'] ?? '');
        $qty = (int) ($l['qty'] ?? 0);
        if ($pid === '' || $qty <= 0 || $qty > 100000) continue;
        $lignes[] = ['product_id' => $pid, 'qty' => $qty,
                     'unit_cost' => (int) round(((float) str_replace(',', '.', (string) ($l['cost'] ?? '0'))) * 100)];
    }
    $msg = ''; $k = 'ok';
    if (!$lignes) { $msg = 'Nic nie zeskanowano.'; $k = 'err'; }
    elseif ($akcja === 'przyjmij') {
        [$doc, $err] = wsm_stock_receive($pdo, [
            'partner' => trim((string) ($_POST['partner'] ?? '')), 'ref' => trim((string) ($_POST['ref'] ?? '')),
            'issued_at' => date('Y-m-d'), 'note' => trim((string) ($_POST['note'] ?? '')) ?: 'skaner', 'actor' => $actor,
        ], $lignes);
        if ($err !== null) { $msg = $err; $k = 'err'; }
        else {
            wsm_audit($pdo, $actor, 'Przyjęcie (skaner)', $doc['number'] . ' · ' . $doc['units'] . ' szt.', 'Sieć');
            $msg = 'Zapisano ' . $doc['number'] . ' — ' . $doc['units'] . ' szt. przyjęte na stan.';
        }
    } elseif ($akcja === 'wydaj') {
        $powod = trim((string) ($_POST['powod'] ?? ''));
        if ($powod === '') { $msg = 'Podaj powód wydania.'; $k = 'err'; }
        else {
            $pdo->beginTransaction();
            try {
                $szt = 0;
                foreach ($lignes as $l) {
                    $chk = $pdo->prepare("SELECT 1 FROM wsm_products WHERE id = ?");
                    $chk->execute([$l['product_id']]);
                    if (!$chk->fetchColumn()) throw new RuntimeException('nieznany produkt ' . $l['product_id']);
                    wsm_stock_apply($pdo, $l['product_id'], -$l['qty'], 'korekta', [
                        'reason' => 'Wydanie: ' . $powod, 'note' => 'skaner', 'actor' => $actor,
                    ]);
                    $szt += $l['qty'];
                }
                $pdo->commit();
                wsm_audit($pdo, $actor, 'Wydanie (skaner)', $szt . ' szt. · ' . $powod, 'Sieć');
                $msg = 'Zapisano wydanie — ' . $szt . ' szt. zeszło ze stanu (' . $powod . ').';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $msg = 'Nic nie zapisano: ' . $e->getMessage(); $k = 'err';
            }
        }
    }
    header('Location: skaner.php?tryb=' . $tryb . '&k=' . $k . '&ok=' . rawurlencode($msg), true, 303);
    exit;
}

$flash = (string) ($_GET['ok'] ?? '');
$kind = in_array($_GET['k'] ?? '', ['ok', 'err'], true) ? (string) $_GET['k'] : 'ok';

// Le catalogue, embarqué dans la page : le scan répond sans aller-retour serveur.
$produits = [];
foreach ($pdo->query("SELECT id, nom, ean, sku, stock, image_url, active, category_id FROM wsm_products ORDER BY active DESC, nom") as $r) {
    $produits[] = ['id' => (string) $r['id'], 'nom' => (string) $r['nom'], 'ean' => (string) ($r['ean'] ?? ''),
                   'sku' => (string) ($r['sku'] ?? ''), 'stock' => (int) $r['stock'], 'active' => (int) $r['active'],
                   'kat' => (int) ($r['category_id'] ?? 0),
                   'img' => (string) ($r['image_url'] ?? '') !== '' ? img_src((string) $r['image_url']) : ''];
}
$kategorie = $pdo->query("SELECT id, name FROM wsm_categories WHERE active = 1 ORDER BY sort_order, name")->fetchAll();
$bezEan = count(array_filter($produits, fn($p) => $p['active'] && $p['ean'] === ''));

console_head('Skaner', $me, <<<'CSS'
  .tryby { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 14px; }
  .tryby a { padding: 9px 14px; border: 1px solid var(--border-default); border-radius: 10px;
             color: var(--text-strong); text-decoration: none; font-weight: 600; font-size: 14px; }
  .tryby a.on { background: var(--brand); border-color: var(--brand); color: var(--paper-50); }
  .scan { display: flex; flex-wrap: wrap; gap: 8px; align-items: stretch; }
  .scan input { flex: 1 1 260px; min-width: 0; font: 600 22px/1.2 var(--font-mono); padding: 14px 16px; letter-spacing: .04em; }
  .scan button { white-space: nowrap; }
  .karta { margin-top: 14px; padding: 14px 16px; border-radius: 12px; border: 2px solid var(--border-subtle);
           display: none; }
  .karta.ok { display: block; border-color: var(--success); background: color-mix(in srgb, var(--success) 8%, transparent); }
  .karta.err { display: block; border-color: var(--danger); background: color-mix(in srgb, var(--danger) 8%, transparent); }
  .karta .nm { font-weight: 700; font-size: 17px; color: var(--text-strong); }
  .karta .mt { font: 13px var(--font-mono); color: var(--text-muted); margin-top: 4px; }
  .karta .big { font: 700 28px/1 var(--font-display); margin-top: 8px; }
  /* La fenêtre « Nieznany kod » : une feuille qui monte du bas (téléphone), centrée sur grand écran. */
  dialog.arkusz { position: fixed; inset: auto 0 0 0; margin: 0 auto; width: 100%; max-width: 520px; max-height: 92vh; overflow: auto;
    border: 0; border-radius: 18px 18px 0 0; padding: 8px 18px calc(22px + env(safe-area-inset-bottom)); background: var(--surface-card);
    color: var(--text-strong); box-shadow: 0 -10px 40px rgba(0, 0, 0, .18); }
  dialog.arkusz[open] { animation: ar-w .22s ease-out; }
  @keyframes ar-w { from { transform: translateY(40px); opacity: .4; } to { transform: none; opacity: 1; } }
  @media (prefers-reduced-motion: reduce) { dialog.arkusz[open] { animation: none; } }
  dialog.arkusz::backdrop { background: rgba(0, 0, 0, .32); }
  @media (min-width: 760px) { dialog.arkusz { inset: 0; margin: auto; border-radius: 18px; max-height: 86vh; } }
  .ar-poignee { width: 38px; height: 5px; border-radius: 3px; background: var(--paper-300, #d1d1d6); margin: 0 auto 14px; }
  .ar-tete { display: flex; align-items: center; gap: 14px; }
  .ar-ikona { width: 52px; height: 52px; border-radius: 12px; display: grid; place-items: center; flex: none;
    background: color-mix(in srgb, var(--warning) 14%, transparent); color: var(--warning); }
  .ar-ikona svg { width: 30px; height: 30px; }
  .arkusz h2 { margin: 0; font: 600 20px/1.25 var(--font-display); color: var(--text-strong); }
  .ar-ean { font: 600 15px ui-monospace, "SF Mono", Menlo, monospace; letter-spacing: .06em; color: var(--text-muted); margin-top: 2px; }
  .ar-srodek { text-align: center; margin: -4px 0 12px; }
  .ar-lead { color: var(--text-muted); margin: 10px 0 18px; font-size: 14.5px; line-height: 1.45; }
  .ar-wybor { display: flex !important; align-items: center; gap: 14px; width: 100%; min-height: 0; padding: 14px !important;
    margin: 0 0 10px; border-radius: 12px !important; text-align: left; background: var(--surface-sunken) !important; color: var(--text-strong) !important; }
  .ar-wybor.glowny { background: var(--brand) !important; color: #fff !important; }
  .ar-wybor .ar-ic { width: 38px; height: 38px; border-radius: 9px; display: grid; place-items: center; flex: none; background: var(--surface-card); color: var(--brand); }
  .ar-wybor.glowny .ar-ic { background: rgba(255, 255, 255, .18); color: #fff; }
  .ar-wybor svg { width: 20px; height: 20px; }
  .ar-wybor b { display: block; font-size: 16px; font-weight: 600; } .ar-wybor small { display: block; font-size: 13px; opacity: .8; font-weight: 400; }
  .ar-chev { margin-left: auto; opacity: .6; font-size: 20px; }
  .ar-anuluj { display: block; width: 100%; background: transparent !important; color: var(--brand) !important; font-weight: 600; }
  .ar-nav { display: grid; grid-template-columns: 80px 1fr 80px; align-items: center; margin-bottom: 12px; }
  .ar-nav h2 { text-align: center; font-size: 17px; }
  .ar-wroc { background: transparent !important; color: var(--brand) !important; padding: 0 !important; min-height: 36px; text-align: left; font-weight: 500; }
  .ar-szukaj { display: flex; align-items: center; gap: 8px; padding: 0 12px; border-radius: 10px; background: var(--surface-sunken);
    border: 2px solid var(--brand); }
  .ar-szukaj svg { width: 18px; height: 18px; color: var(--text-muted); flex: none; }
  .ar-szukaj input { flex: 1; border: 0 !important; background: transparent !important; box-shadow: none !important; font-size: 16px; padding: 11px 0; min-width: 0; }
  .ar-filtry { display: flex; gap: 6px; margin: 12px 0 6px; overflow-x: auto; scrollbar-width: none; }
  .ar-filtry button { flex: none; min-height: 30px; padding: 0 10px !important; font-size: 13px; font-weight: 500; border-radius: 8px !important; }
  .ar-filtry button.on { background: var(--brand) !important; color: #fff !important; }
  .ar-lista { list-style: none; margin: 0; padding: 0; max-height: 46vh; overflow: auto; }
  .ar-lista li { display: flex; align-items: center; gap: 12px; padding: 10px 2px; border-top: 1px solid var(--border-subtle); }
  .ar-lista li:first-child { border-top: 0; }
  .ar-min { width: 46px; height: 46px; border-radius: 9px; object-fit: cover; flex: none; background: var(--surface-sunken);
    display: grid; place-items: center; font-size: 13px; font-weight: 600; color: var(--text-muted); }
  .ar-t { flex: 1; min-width: 0; } .ar-t b { display: block; font-size: 14.5px; font-weight: 500; line-height: 1.25; color: var(--text-strong); }
  .ar-t small { font-size: 12.5px; color: var(--text-muted); }
  .ar-tag { display: inline-block; padding: 1px 6px; border-radius: 6px; font-size: 11.5px; font-weight: 600; margin-left: 4px; }
  .ar-tag.bez { background: color-mix(in srgb, var(--warning) 14%, transparent); color: var(--warning); }
  .ar-tag.ma { background: color-mix(in srgb, var(--success) 14%, transparent); color: var(--success); }
  .ar-lista .ar-przypisz { flex: none; min-height: 34px; padding: 0 12px !important; border-radius: 9px !important;
    background: var(--brand-quiet, #f4ecf6) !important; color: var(--brand) !important; font-weight: 600; font-size: 14px; }
  .ar-zero { color: var(--text-muted); font-size: 14px; }
  .ar-hint { font-size: 12.5px; color: var(--text-muted); margin: 8px 2px 0; }
  .ar-form { background: var(--surface-sunken); border-radius: 12px; margin: 4px 0 12px; }
  .ar-pole { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 4px 14px; min-height: 48px;
    border-top: 1px solid var(--border-subtle); margin: 0; }
  .ar-pole:first-child { border-top: 0; }
  .ar-pole > span:first-child { color: var(--text-muted); font-size: 14px; flex: none; width: 96px; }
  .ar-pole input, .ar-pole select { flex: 1; min-width: 0; text-align: right; background: transparent !important; border: 0 !important;
    box-shadow: none !important; font-size: 16px; padding: 10px 0; }
  .ar-pole select { text-align-last: right; }
  .ar-mono { font: 600 15px ui-monospace, "SF Mono", Menlo, monospace; letter-spacing: .04em; }
  .ar-ilosc { display: inline-flex; align-items: center; gap: 12px; }
  .ar-ilosc button { min-height: 34px; width: 34px; padding: 0 !important; border-radius: 9px !important; font-size: 18px; }
  .ar-ilosc b { min-width: 24px; text-align: center; font-size: 17px; }
  .ar-foto { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 12px; border: 1.5px dashed var(--border-default);
    color: var(--text-muted); font-size: 14px; cursor: pointer; }
  .ar-foto b { display: block; color: var(--text-strong); font-weight: 500; } .ar-foto small { font-size: 13px; }
  .ar-foto-ic { width: 44px; height: 44px; border-radius: 10px; background: var(--surface-sunken); display: grid; place-items: center; flex: none; overflow: hidden; }
  .ar-foto-ic img { width: 100%; height: 100%; object-fit: cover; }
  .ar-blad { color: var(--danger); font-size: 14px; margin: 8px 2px 0; }
  .ar-glowny { display: block; width: 100%; min-height: 50px; margin-top: 16px; border-radius: 12px !important; font-size: 16.5px;
    background: var(--brand) !important; color: #fff !important; font-weight: 600; }
  .ar-drugi { display: block; width: 100%; min-height: 46px; margin-top: 8px; border-radius: 12px !important; font-weight: 600; }
  .ar-glowny[disabled] { opacity: .6; }
  table.linie td, table.linie th { padding: 8px; vertical-align: middle; }
  table.linie input { width: 90px; text-align: right; }
  table.linie .code { font-size: 12px; color: var(--text-muted); }
  tr.flash td { animation: fl .8s ease-out; }
  @keyframes fl { from { background: color-mix(in srgb, var(--success) 30%, transparent); } to { background: transparent; } }
  .suma { font-weight: 700; }
  .od-razu { display: flex; gap: 10px; align-items: flex-start; padding: 12px 14px; margin: 0 0 12px; border-radius: 12px;
             background: var(--surface-sunken, #f3f3f3); cursor: pointer; font-size: 14px; }
  .od-razu input { width: 22px; height: 22px; margin-top: 1px; flex: none; }
  .od-razu-info { margin: 0 0 12px; font-size: 14px; color: var(--success); font-weight: 600; }
  body.tryb-od-razu #zapis .actions { display: none; }
  #wideo { width: 100%; max-height: 260px; border-radius: 12px; margin-top: 10px; display: none; background: #000; object-fit: cover; }
CSS);
?>
<div class="panel">
  <h2>Skaner magazynowy</h2>
  <?php console_flash($flash, $kind); ?>
  <nav class="tryby" aria-label="Tryb skanera">
    <?php foreach ($tryby as $kt => $lt): ?>
      <a href="skaner.php?tryb=<?= h($kt) ?>" class="<?= $kt === $tryb ? 'on' : '' ?>"><?= h($lt) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($bezEan > 0): ?>
  <p class="muted" style="font-size:13px"><b><?= $bezEan ?></b> aktywnych produktów nie ma jeszcze kodu EAN — zeskanuj go tutaj i przypisz, albo wpisz w <a href="produkty.php">Produkty</a>.</p>
  <?php endif; ?>

  <div class="scan">
    <input id="kod" type="text" inputmode="numeric" autocomplete="off" autofocus
           placeholder="Zeskanuj kod EAN…" aria-label="Kod EAN">
    <button type="button" id="zdjecie" hidden>📷 Zdjęcie kodu</button>
    <button type="button" id="na-zywo" hidden>🎥 Skanuj na żywo</button>
  </div>
  <video id="wideo" playsinline muted></video>

  <div class="karta" id="karta" aria-live="polite">
    <div class="nm" id="k-nm"></div>
    <div class="mt" id="k-mt"></div>
    <div class="big" id="k-big"></div>
  </div>
</div>

<?php // ─── « NIEZNANY KOD » : une fenêtre qui monte du bas, en trois écrans ──────────
      // (maquettes validées le 28.11.2026) : 1 le choix, 2 chercher dans la base,
      // 3 un nouvel article. L'encart dans la page passait sous le pouce et se
      // confondait avec le résultat du scan ; ici, on ne peut pas le manquer. ?>
<dialog class="arkusz" id="arkusz" aria-labelledby="ar-tytul">
  <div class="ar-poignee" aria-hidden="true"></div>
  <section data-widok="wybor">
    <div class="ar-tete">
      <span class="ar-ikona" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 7V5h3M17 5h3v2M20 17v2h-3M7 19H4v-2M8 8v8M10.5 8v8M13 8v8M16 8v8"/></svg></span>
      <div><h2 id="ar-tytul">Nieznany kod</h2><div class="ar-ean" data-ean></div></div>
    </div>
    <p class="ar-lead">Żaden produkt w bazie nie ma tego kodu. Wybierz, co z nim zrobić — następnym razem skaner go rozpozna.</p>
    <button type="button" class="ar-wybor glowny" data-idz="szukaj">
      <span class="ar-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/></svg></span>
      <span><b>Szukaj w bazie produktów</b><small>Przypisz kod do istniejącego artykułu</small></span><span class="ar-chev">›</span></button>
    <button type="button" class="ar-wybor" data-idz="nowy">
      <span class="ar-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></span>
      <span><b>Dodaj nowy artykuł</b><small>Kod EAN będzie już wpisany</small></span><span class="ar-chev">›</span></button>
    <button type="button" class="ar-anuluj" data-zamknij>Anuluj</button>
  </section>

  <section data-widok="szukaj" hidden>
    <div class="ar-nav"><button type="button" class="ar-wroc" data-idz="wybor">‹ Wróć</button><h2>Przypisz kod</h2><span></span></div>
    <div class="ar-ean ar-srodek">EAN <span data-ean></span></div>
    <label class="ar-szukaj"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/></svg>
      <input type="search" id="szukaj" autocomplete="off" placeholder="Nazwa, SKU albo EAN" aria-label="Szukaj produktu"></label>
    <div class="ar-filtry" id="ar-filtry" role="group" aria-label="Filtr"></div>
    <ul class="ar-lista" id="wyniki"></ul>
    <p class="ar-hint">Produkt ma już inny EAN? „Przypisz” zastąpi go po potwierdzeniu.</p>
  </section>

  <section data-widok="nowy" hidden>
    <div class="ar-nav"><button type="button" class="ar-wroc" data-idz="wybor">‹ Wróć</button><h2>Nowy artykuł</h2><span></span></div>
    <div class="ar-form">
      <div class="ar-pole"><span>Kod EAN</span><b class="ar-mono"><span data-ean></span> 🔒</b></div>
      <label class="ar-pole"><span>Nazwa</span><input type="text" id="nw-nazwa" maxlength="160" autocomplete="off" placeholder="np. Przyssawka owalna 30×60"></label>
      <label class="ar-pole"><span>Kategoria</span><select id="nw-kat"><option value="">Wybierz…</option>
        <?php foreach ($kategorie as $kt): ?><option value="<?= (int) $kt['id'] ?>"><?= h((string) $kt['name']) ?></option><?php endforeach; ?></select></label>
      <label class="ar-pole"><span>Cena brutto</span><input type="text" id="nw-cena" inputmode="decimal" placeholder="0,00 zł"></label>
      <?php if ($tryb === 'przyjecie'): ?>
      <div class="ar-pole"><span>Ilość (PZ)</span><span class="ar-ilosc"><button type="button" data-ilosc="-1" aria-label="Mniej">−</button><b id="nw-ilosc">1</b><button type="button" data-ilosc="1" aria-label="Więcej">+</button></span></div>
      <?php endif; ?>
    </div>
    <label class="ar-foto"><span class="ar-foto-ic" id="nw-foto-podglad">📷</span>
      <span><b>Zdjęcie produktu</b><small id="nw-foto-opis">Zrób zdjęcie teraz albo dodaj później</small></span>
      <input type="file" id="nw-foto" accept="image/*" capture="environment" hidden></label>
    <p class="ar-hint">Artykuł powstaje jako szkic — poza sklepem, dopóki go nie włączysz w Produktach.</p>
    <p class="ar-blad" id="nw-blad" role="alert" hidden></p>
    <button type="button" class="ar-glowny" id="nw-ok"><?= $tryb === 'przyjecie' ? 'Dodaj i przyjmij <span id="nw-ok-n">1</span> szt.' : 'Dodaj artykuł' ?></button>
    <?php if ($tryb === 'przyjecie'): ?><button type="button" class="ar-drugi" id="nw-szkic">Zapisz szkic bez przyjęcia</button><?php endif; ?>
  </section>
</dialog>
<script>window.WSM_KATEGORIE = <?= json_encode(array_map(fn($k) => ['id' => (int) $k['id'], 'name' => (string) $k['name']], $kategorie), JSON_UNESCAPED_UNICODE) ?>;</script>

<?php if ($tryb !== 'sprawdz'): ?>
<div class="panel">
  <h2><?= $tryb === 'przyjecie' ? 'Przyjmowane na stan' : 'Schodzi ze stanu' ?></h2>
  <?php if ($tryb === 'przyjecie'): ?>
  <label class="od-razu"><input type="checkbox" id="od-razu"> <span><b>Od razu na stan</b> — każdy skan od razu dodaje 1 szt. w Magazynie (jeden dokument PZ na całe skanowanie)</span></label>
  <p class="od-razu-info" id="od-razu-info" hidden></p>
  <?php endif; ?>
  <div class="tablewrap">
    <table class="linie">
      <thead><tr><th>Produkt</th><th class="num">Stan teraz</th><th class="num">Ilość</th>
        <?php if ($tryb === 'przyjecie'): ?><th class="num">Cena zakupu / szt.</th><?php endif; ?><th></th></tr></thead>
      <tbody id="linie"><tr id="pusto"><td colspan="5" class="muted">Zeskanuj pierwszy produkt — każdy skan dodaje 1 szt.</td></tr></tbody>
      <tfoot><tr><td class="suma">Razem</td><td></td><td class="num suma" id="razem">0</td><td colspan="2"></td></tr></tfoot>
    </table>
  </div>
  <form method="post" id="zapis">
    <?= console_csrf_field() ?>
    <input type="hidden" name="tryb" value="<?= h($tryb) ?>">
    <input type="hidden" name="akcja" value="<?= $tryb === 'przyjecie' ? 'przyjmij' : 'wydaj' ?>">
    <input type="hidden" name="lignes" id="lignes" value="[]">
    <div class="grid2" style="margin-top:12px">
      <?php if ($tryb === 'przyjecie'): ?>
      <label class="field"><span>Dostawca</span><input type="text" name="partner" placeholder="np. Callebaut Polska"></label>
      <label class="field"><span>Dokument dostawcy</span><input type="text" name="ref" placeholder="nr faktury / WZ dostawcy"></label>
      <?php else: ?>
      <label class="field"><span>Powód</span>
        <input type="text" name="powod" list="powody" required placeholder="np. do pracowni, próbki, stłuczka">
        <datalist id="powody"><option value="Do pracowni / produkcja"><option value="Próbki / degustacja">
          <option value="Uszkodzenie / stłuczka"><option value="Przeterminowane"><option value="Inwentaryzacja"></datalist></label>
      <?php endif; ?>
      <label class="field"><span>Uwaga</span><input type="text" name="note"></label>
    </div>
    <div class="actions">
      <button class="primary" type="submit" id="zapisz" disabled<?= $isAdmin ? '' : ' title="Tylko rola Centrala"' ?>>
        <?= $tryb === 'przyjecie' ? 'Zapisz przyjęcie (PZ)' : 'Zapisz wydanie' ?></button>
      <button type="button" id="wyczysc">Wyczyść listę</button>
    </div>
  </form>
</div>
<?php endif; ?>

<script src="<?= h(console_asset('kamera.js')) ?>"></script>
<script>
(function () {
  var TRYB = <?= json_encode($tryb) ?>;
  var ADMIN = <?= $isAdmin ? 'true' : 'false' ?>;
  var CSRF = <?= json_encode(console_csrf()) ?>;
  var produkty = <?= json_encode($produits, JSON_UNESCAPED_UNICODE) ?>;
  var poKodzie = {};
  function warianty(e) { var v = [e]; if (e.length === 12) v.push('0' + e); if (e.length === 13 && e[0] === '0') v.push(e.slice(1)); return v; }
  function indeks() { poKodzie = {}; produkty.forEach(function (p) { if (p.ean) warianty(p.ean).forEach(function (w) { poKodzie[w] = p; }); }); }
  indeks();
  var linie = [];     // {p, qty, cost}
  var pole = document.getElementById('kod'), karta = document.getElementById('karta');
  var ostatniNieznany = '';

  // Le son et la vibration disent le résultat sans regarder l'écran.
  var ctx = null;
  function bip(ok) {
    try {
      ctx = ctx || new (window.AudioContext || window.webkitAudioContext)();
      var o = ctx.createOscillator(), g = ctx.createGain();
      o.frequency.value = ok ? 1250 : 220; o.type = ok ? 'sine' : 'square';
      g.gain.value = .08; o.connect(g); g.connect(ctx.destination);
      o.start(); o.stop(ctx.currentTime + (ok ? .09 : .35));
    } catch (e) {}
    if (navigator.vibrate) navigator.vibrate(ok ? 40 : [120, 60, 120]);
  }
  function pokaz(ok, nm, mt, big) {
    karta.className = 'karta ' + (ok ? 'ok' : 'err');
    document.getElementById('k-nm').textContent = nm;
    document.getElementById('k-mt').textContent = mt;
    document.getElementById('k-big').textContent = big || '';
  }
  function cyfry(s) { return (s || '').replace(/\D+/g, ''); }

  function skan(raw) {
    var kod = cyfry(raw);
    if (!kod) return;
    var p = poKodzie[kod];
    if (!p) {
      ostatniNieznany = kod; bip(false);
      pokaz(false, 'Nieznany kod ' + kod, 'Żaden produkt nie ma tego EAN.' + (ADMIN ? ' Przypisz go do produktu z bazy albo dodaj nowy produkt — następnym razem skaner go rozpozna.' : ' Poproś Centralę o przypisanie kodu.'), '');
      if (ADMIN) otworzPrzypisanie(kod);
      return;
    }
    bip(true);
    if (TRYB === 'sprawdz') {
      pokaz(true, p.nom, 'EAN ' + p.ean + (p.sku ? ' · SKU ' + p.sku : '') + (p.active ? '' : ' · nieaktywny'), 'Stan: ' + p.stock + ' szt.');
      var a = document.getElementById('k-mt');
      var l = document.createElement('a'); l.href = 'magazyn_produkt.php?id=' + encodeURIComponent(p.id); l.textContent = ' · historia →';
      a.appendChild(l);
      return;
    }
    var ln = linie.find(function (x) { return x.p.id === p.id; });
    if (odRazu()) { naStan(p, 1); return; }
    if (ln) ln.qty++; else { ln = { p: p, qty: 1, cost: '' }; linie.push(ln); }
    pokaz(true, p.nom, 'EAN ' + p.ean + ' · stan teraz ' + p.stock + ' szt.',
          (TRYB === 'przyjecie' ? '+' : '−') + ln.qty + ' szt.');
    rysuj(p.id);
  }

  // « Od razu na stan » : chaque scan part tout de suite au serveur (PZ de la séance).
  var chk = document.getElementById('od-razu'), info = document.getElementById('od-razu-info');
  var dokument = 0;
  function odRazu() { return TRYB === 'przyjecie' && chk && chk.checked; }
  if (chk) {
    var zap = localStorage.getItem('wsm-skaner-od-razu');
    chk.checked = zap === null ? true : zap === '1';
    var ustaw = function () { document.body.classList.toggle('tryb-od-razu', chk.checked); rysuj(); };
    chk.addEventListener('change', function () { localStorage.setItem('wsm-skaner-od-razu', chk.checked ? '1' : '0'); ustaw(); pole.focus(); });
    document.body.classList.toggle('tryb-od-razu', chk.checked);
  }
  function naStan(p, q) {
    if (!ADMIN) { bip(false); pokaz(false, 'Brak uprawnień', 'Tylko rola Centrala może zmieniać magazyn.', ''); return; }
    var f = document.getElementById('zapis');
    var fd = new FormData(); fd.append('_t', CSRF); fd.append('akcja', 'przyjmij1'); fd.append('tryb', TRYB);
    fd.append('product_id', p.id); fd.append('qty', String(q)); fd.append('doc_id', String(dokument));
    fd.append('partner', f ? (f.elements.partner || {}).value || '' : ''); fd.append('ref', f ? (f.elements.ref || {}).value || '' : '');
    var ln = linie.find(function (x) { return x.p.id === p.id; });
    fd.append('cost', ln ? ln.cost : '');
    fetch('skaner.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.err) { bip(false); pokaz(false, 'Nie zapisano', j.err, ''); return; }
        dokument = j.doc_id;
        if (!ln) { ln = { p: p, qty: 0, cost: '' }; linie.push(ln); }
        ln.qty += q; p.stock = j.stock;
        if (ln.qty <= 0) linie.splice(linie.indexOf(ln), 1);
        if (q > 0) bip(true);
        pokaz(true, p.nom, 'EAN ' + p.ean + ' · zapisane w ' + j.number, 'Stan: ' + j.stock + ' szt.');
        info.hidden = false;
        info.textContent = '✓ Na stanie od razu — dokument ' + j.number + ', razem ' + j.units + ' szt.';
        rysuj(p.id);
      })
      .catch(function () { bip(false); pokaz(false, 'Błąd połączenia', 'Skan nie zapisany — spróbuj jeszcze raz.', ''); });
  }

  function rysuj(swiezy) {
    var tb = document.getElementById('linie');
    if (!tb) return;
    tb.innerHTML = '';
    if (!linie.length) { tb.innerHTML = '<tr><td colspan="5" class="muted">Zeskanuj pierwszy produkt — każdy skan dodaje 1 szt.</td></tr>'; }
    linie.forEach(function (ln, i) {
      var tr = document.createElement('tr'); if (ln.p.id === swiezy) tr.className = 'flash';
      var td = document.createElement('td');
      td.innerHTML = '<b></b><br><span class="code"></span>';
      td.querySelector('b').textContent = ln.p.nom;
      td.querySelector('.code').textContent = 'EAN ' + ln.p.ean + (ln.p.sku ? ' · ' + ln.p.sku : '');
      tr.appendChild(td);
      var st = document.createElement('td'); st.className = 'num'; st.textContent = ln.p.stock; tr.appendChild(st);
      var q = document.createElement('td'); q.className = 'num';
      if (odRazu()) {
        q.textContent = ln.qty + ' szt.';
      } else {
        var iq = document.createElement('input'); iq.type = 'number'; iq.min = '0'; iq.value = ln.qty;
        iq.setAttribute('aria-label', 'Ilość — ' + ln.p.nom);
        iq.addEventListener('input', function () { ln.qty = Math.max(0, parseInt(iq.value || '0', 10)); suma(); });
        q.appendChild(iq);
      }
      tr.appendChild(q);
      if (TRYB === 'przyjecie') {
        var c = document.createElement('td'); c.className = 'num';
        var ic = document.createElement('input'); ic.type = 'text'; ic.inputMode = 'decimal'; ic.placeholder = '0,00'; ic.value = ln.cost;
        ic.setAttribute('aria-label', 'Cena zakupu — ' + ln.p.nom);
        ic.addEventListener('input', function () { ln.cost = ic.value; suma(); });
        c.appendChild(ic); tr.appendChild(c);
      }
      var x = document.createElement('td'); x.className = 'num';
      var bx = document.createElement('button'); bx.type = 'button'; bx.textContent = '✕'; bx.title = 'Usuń z listy';
      if (odRazu()) { bx.textContent = '−1'; bx.title = 'Cofnij jeden skan (zdejmuje 1 szt. ze stanu)'; }
      bx.addEventListener('click', function () {
        if (odRazu()) { naStan(ln.p, -1); pole.focus(); return; }
        linie.splice(i, 1); rysuj(); pole.focus();
      });
      x.appendChild(bx); tr.appendChild(x);
      tb.appendChild(tr);
    });
    suma();
  }
  function suma() {
    var r = document.getElementById('razem'); if (!r) return;
    var n = linie.reduce(function (s, l) { return s + (l.qty || 0); }, 0);
    r.textContent = n + ' szt.';
    document.getElementById('lignes').value = JSON.stringify(linie.filter(function (l) { return l.qty > 0; })
      .map(function (l) { return { pid: l.p.id, qty: l.qty, cost: l.cost }; }));
    document.getElementById('zapisz').disabled = !ADMIN || n === 0;
  }

  // Le lecteur tape le code puis Entrée ; à la main, Entrée aussi.
  pole.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); skan(pole.value); pole.value = ''; }
  });
  // Le focus revient au champ de scan après un clic ailleurs (sauf dans un champ).
  document.addEventListener('click', function (e) {
    if (!e.target.closest('input, select, textarea, button, a')) pole.focus();
  });

  var wyczysc = document.getElementById('wyczysc');
  if (wyczysc) wyczysc.addEventListener('click', function () { if (!linie.length || confirm('Wyczyścić listę?')) { linie = []; rysuj(); pole.focus(); } });
  var zapis = document.getElementById('zapis');
  if (zapis) zapis.addEventListener('submit', function (e) {
    suma();
    var n = linie.reduce(function (s, l) { return s + (l.qty || 0); }, 0);
    if (!confirm((TRYB === 'przyjecie' ? 'Przyjąć na stan ' : 'Zdjąć ze stanu ') + n + ' szt. (' + linie.length + ' produktów)?')) e.preventDefault();
  });

  // ─── « Nieznany kod » : la fenêtre en trois écrans ─────────────────────────
  var ark = document.getElementById('arkusz'), szukaj = document.getElementById('szukaj'), wyniki = document.getElementById('wyniki');
  var filtr = 'wszystkie', ilosc = 1, foto = null;
  function grupuj(k) { return k.length === 13 ? k[0] + ' ' + k.slice(1, 7) + ' ' + k.slice(7) : k; }
  function widok(w) {
    ark.querySelectorAll('section[data-widok]').forEach(function (sec) { sec.hidden = sec.dataset.widok !== w; });
    if (w === 'szukaj') { listuj(); setTimeout(function () { szukaj.focus(); }, 30); }
    if (w === 'nowy') setTimeout(function () { document.getElementById('nw-nazwa').focus(); }, 30);
    if (w === 'wybor') { var b = ark.querySelector('[data-idz="szukaj"]'); setTimeout(function () { b.focus(); }, 30); }
  }
  function zamknij() { if (ark.open) ark.close(); pole.focus(); }
  function otworzPrzypisanie(kod) {
    ark.querySelectorAll('[data-ean]').forEach(function (e) { e.textContent = grupuj(kod); });
    szukaj.value = ''; filtr = 'wszystkie'; ilosc = 1; foto = null;
    document.getElementById('nw-nazwa').value = ''; document.getElementById('nw-cena').value = ''; document.getElementById('nw-kat').value = '';
    document.getElementById('nw-foto').value = ''; document.getElementById('nw-foto-podglad').textContent = '📷';
    document.getElementById('nw-foto-opis').textContent = 'Zrób zdjęcie teraz albo dodaj później';
    document.getElementById('nw-blad').hidden = true;
    ustawIlosc(0);
    filtry();
    if (typeof ark.showModal === 'function') ark.showModal(); else ark.setAttribute('open', '');
    widok('wybor');
  }
  ark.addEventListener('click', function (e) {
    if (e.target === ark) { zamknij(); return; }             // un toucher sur le voile ferme
    var idz = e.target.closest('[data-idz]'); if (idz) { widok(idz.dataset.idz); return; }
    if (e.target.closest('[data-zamknij]')) zamknij();
    var il = e.target.closest('[data-ilosc]'); if (il) ustawIlosc(parseInt(il.dataset.ilosc, 10));
  });
  ark.addEventListener('close', function () { pole.focus(); });

  // Écran 2 : chercher dans la base — sans EAN d'abord, filtres par catégorie.
  function bezAkc(t) { return (t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ł/g, 'l'); }
  function filtry() {
    var box = document.getElementById('ar-filtry'); box.innerHTML = '';
    var uzyte = {}; produkty.forEach(function (p) { if (p.active) uzyte[p.kat] = 1; });
    [['wszystkie', 'Wszystkie'], ['bez', 'Bez EAN']].concat((window.WSM_KATEGORIE || []).filter(function (k) { return uzyte[k.id]; })
      .map(function (k) { return ['k' + k.id, k.name]; })).forEach(function (f) {
      var b = document.createElement('button'); b.type = 'button'; b.textContent = f[1]; b.className = f[0] === filtr ? 'on' : '';
      b.addEventListener('click', function () { filtr = f[0]; filtry(); listuj(); szukaj.focus(); });
      box.appendChild(b);
    });
  }
  function listuj() {
    var q = bezAkc(szukaj.value.trim()).split(/\s+/).filter(Boolean);
    var lista = produkty.filter(function (p) {
      if (!p.active) return false;
      if (filtr === 'bez' && p.ean) return false;
      if (filtr.charAt(0) === 'k' && 'k' + p.kat !== filtr) return false;
      var t = bezAkc(p.nom + ' ' + p.sku + ' ' + p.ean);
      return q.every(function (w) { return t.indexOf(w) >= 0; });
    }).sort(function (a, b) { return (a.ean ? 1 : 0) - (b.ean ? 1 : 0) || a.nom.localeCompare(b.nom, 'pl'); });
    wyniki.innerHTML = '';
    if (!lista.length) {
      var z = document.createElement('li'); z.className = 'ar-zero';
      z.innerHTML = 'Nic nie znaleziono. <button type="button" class="ar-przypisz" data-idz="nowy">Dodaj jako nowy artykuł</button>';
      wyniki.appendChild(z); return;
    }
    lista.slice(0, 60).forEach(function (p) {
      var li = document.createElement('li');
      var mi;
      if (p.img) { mi = document.createElement('img'); mi.src = p.img; mi.alt = ''; mi.loading = 'lazy';
        mi.onerror = function () { var z = document.createElement('span'); z.className = 'ar-min'; z.textContent = (p.nom || '?').slice(0, 2).toUpperCase(); this.replaceWith(z); }; }
      else { mi = document.createElement('span'); mi.textContent = (p.nom || '?').slice(0, 2).toUpperCase(); }
      mi.className = 'ar-min';
      var t = document.createElement('span'); t.className = 'ar-t';
      var n = document.createElement('b'); n.textContent = p.nom;
      var m = document.createElement('small'); m.textContent = (p.sku || '—') + ' · stan ' + p.stock;
      var tg = document.createElement('span'); tg.className = 'ar-tag ' + (p.ean ? 'ma' : 'bez'); tg.textContent = p.ean ? 'EAN ' + p.ean : 'bez EAN';
      t.appendChild(n); t.appendChild(m); t.appendChild(tg);
      var bt = document.createElement('button'); bt.type = 'button'; bt.className = 'ar-przypisz'; bt.textContent = 'Przypisz';
      bt.addEventListener('click', function () {
        if (p.ean && !confirm('„' + p.nom + '” ma już kod ' + p.ean + '. Zastąpić go kodem ' + ostatniNieznany + '?')) return;
        bt.disabled = true;
        wyslij({ akcja: 'przypisz', product_id: p.id }).then(function (j) {
          bt.disabled = false; if (!j) return;
          produkty.forEach(function (x) { if (x.id === p.id) x.ean = j.produkt.ean; });
          indeks(); var k = ostatniNieznany; ostatniNieznany = ''; zamknij(); skan(k);
        });
      });
      li.appendChild(mi); li.appendChild(t); li.appendChild(bt); wyniki.appendChild(li);
    });
  }
  szukaj.addEventListener('input', listuj);
  szukaj.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

  // Écran 3 : un nouvel article, EAN déjà posé ; quantité et photo facultatives.
  function ustawIlosc(d) {
    ilosc = Math.max(1, Math.min(999, ilosc + d));
    var b = document.getElementById('nw-ilosc'), n = document.getElementById('nw-ok-n');
    if (b) b.textContent = ilosc; if (n) n.textContent = ilosc;
  }
  document.getElementById('nw-foto').addEventListener('change', function () {
    foto = this.files && this.files[0] ? this.files[0] : null;
    var pod = document.getElementById('nw-foto-podglad');
    if (foto) { pod.innerHTML = ''; var im = document.createElement('img'); im.src = URL.createObjectURL(foto); pod.appendChild(im);
      document.getElementById('nw-foto-opis').textContent = 'Zdjęcie dodane — zapisze się z artykułem'; }
  });
  function blad(m) { var e = document.getElementById('nw-blad'); e.textContent = m; e.hidden = !m; }
  function utworz(przyjmij) {
    var nazwa = document.getElementById('nw-nazwa').value.trim(), kat = document.getElementById('nw-kat').value;
    if (!nazwa) { blad('Podaj nazwę artykułu.'); document.getElementById('nw-nazwa').focus(); return; }
    if (!kat) { blad('Wybierz kategorię.'); document.getElementById('nw-kat').focus(); return; }
    blad('');
    var ok = document.getElementById('nw-ok'); ok.disabled = true;
    wyslij({ akcja: 'nowy', nazwa: nazwa, category_id: kat, cena: document.getElementById('nw-cena').value }).then(function (j) {
      if (!j) { ok.disabled = false; return null; }
      var p = j.produkt; produkty.push(p); indeks();
      if (!foto) return p;
      var fd = new FormData(); fd.append('_t', CSRF); fd.append('tryb', TRYB); fd.append('akcja', 'zdjecie');
      fd.append('product_id', p.id); fd.append('zdjecie', foto);
      return fetch('skaner.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); })
        .then(function (z) { if (z.ok) p.img = z.img; return p; }, function () { return p; });
    }).then(function (p) {
      ok.disabled = false; if (!p) return;
      ostatniNieznany = ''; zamknij(); bip(true);
      if (przyjmij && TRYB === 'przyjecie') {
        if (odRazu()) { var n = ilosc; (function kolejny() { if (n-- > 0) { naStan(p, 1); setTimeout(kolejny, 350); } })(); }
        else { linie.push({ p: p, qty: ilosc, cost: '' }); rysuj(p.id); }
        pokaz(true, p.nom, 'Nowy artykuł (szkic) · EAN ' + p.ean, '+' + ilosc + ' szt.');
      } else {
        pokaz(true, p.nom, 'Nowy artykuł zapisany jako szkic · EAN ' + p.ean, '');
      }
      var mt = document.getElementById('k-mt'), l = document.createElement('a');
      l.href = 'produkty.php?id=' + encodeURIComponent(p.id); l.textContent = ' · uzupełnij zdjęcie i opis →'; mt.appendChild(l);
    });
  }
  document.getElementById('nw-ok').addEventListener('click', function () { utworz(true); });
  var szkic = document.getElementById('nw-szkic'); if (szkic) szkic.addEventListener('click', function () { utworz(false); });

  function wyslij(pola) {
    if (!ostatniNieznany) return Promise.resolve(null);
    var fd = new FormData(); fd.append('_t', CSRF); fd.append('tryb', TRYB); fd.append('ean', ostatniNieznany);
    Object.keys(pola).forEach(function (k) { fd.append(k, pola[k]); });
    return fetch('skaner.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.err) { bip(false); blad('✕ ' + j.err); if (!ark.querySelector('[data-widok="nowy"]').hidden) return null; alert(j.err); return null; }
        return j;
      }, function () { bip(false); blad('Błąd połączenia — spróbuj jeszcze raz.'); return null; });
  }

  // L'appareil photo du téléphone (kamera.js) : photo du code partout, vidéo en direct en https.
  wsmKamera({ zdjecie: document.getElementById('zdjecie'), naZywo: document.getElementById('na-zywo'),
              wideo: document.getElementById('wideo'),
              kod: function (k) { skan(k); pole.focus(); },
              blad: function (m) { bip(false); pokaz(false, 'Aparat', m, ''); } });
  rysuj();
})();
</script>
<?php console_foot();
