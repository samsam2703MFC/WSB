<?php
declare(strict_types=1);
/**
 * kalkulacja.php — Kalkulacja marży : la recette de chaque produit, la base
 * des matières premières et de leurs catégories, les frais types.
 *
 * Client, 28.11.2026 : « pour chaque produit, un bouton calcul des marges où
 * ils peuvent créer la recette du produit de façon facile (tableau avec
 * ajouter une ligne), créer leur base de matières premières et de catégories,
 * rajouter des frais ». La logique vit dans php-api/kalkulacja.php ; cet écran
 * ne fait que montrer et transmettre.
 *
 *   ?widok=produkty            les produits, leur coût, leur marge (défaut)
 *   ?id=<produit>              la recette d'un produit
 *   ?widok=surowce|kategorie|koszty   les bases
 *
 * Enregistrer une recette pose son coût comme cena zakupu du produit : la
 * liste Produkty montre la marge aussitôt. Tout fonctionne sans script ; le
 * script ajoute les lignes d'un clic et recalcule pendant la saisie.
 */
require_once __DIR__ . '/console.php';
[$pdo, $me, $isAdmin] = console_boot();
$API = console_api_dir();
require_once $API . '/kalkulacja.php';
require_once $API . '/delivery.php';   // wsm_audit
require_once $API . '/shop.php';       // wsm_parse_price
wsm_kalk_ensure($pdo);

function kz(float $v, int $d = 2): string { return number_format($v, $d, ',', "\u{202F}") . "\u{202F}zł"; }
/** Un prix à l'unité : deux décimales, jusqu'à quatre s'il en faut (0,035 zł / g). */
function kzc(float $v): string {
    $d = round($v, 2) == round($v, 4) ? 2 : (round($v, 3) == round($v, 4) ? 3 : 4);
    return kz($v, $d);
}
function kn(float $v, int $max = 4): string {
    $s = rtrim(rtrim(number_format($v, $max, ',', ''), '0'), ',');
    return $s === '' || $s === '-0' ? '0' : $s;
}

$csrf = console_csrf();
$pid = (string) ($_GET['id'] ?? '');
$widok = $pid !== '' ? 'receptura' : (string) ($_GET['widok'] ?? 'produkty');
if (!in_array($widok, ['produkty', 'receptura', 'surowce', 'kategorie', 'koszty'], true)) $widok = 'produkty';
$mozeCene = wsm_droit_ecran($me, 'produkty.php') === 'w';
$kto = (string) ($me['nom'] ?? '');
$flash = ''; $kind = 'ok'; $bledy = []; $wpisane = null;

$wroc = function (string $q, string $ok) {
    header('Location: kalkulacja.php?' . $q . ($q !== '' ? '&' : '') . 'ok=' . rawurlencode($ok), true, 303);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!console_csrf_ok()) { http_response_code(400); exit('Bad request.'); }
    $a = (string) ($_POST['a'] ?? '');
    if (!$isAdmin) {
        $flash = 'Twoja rola pozwala tylko przeglądać kalkulację.'; $kind = 'err';
    } elseif ($a === 'receptura' && $pid !== '') {
        [$ok, $e, $w] = wsm_kalk_zapisz($pdo, $pid, $_POST, $kto);
        if ($ok) {
            wsm_audit($pdo, $kto, 'Receptura zapisana', 'wsm_products ' . $pid . ' koszt ' . number_format((float) $w['razem'], 2, '.', ''), 'Sieć');
            $wroc('id=' . rawurlencode($pid), 'receptura');
        }
        $bledy = $e; $wpisane = $_POST; $flash = 'Popraw zaznaczone pola — nic nie zapisano.'; $kind = 'err';
    } elseif ($a === 'receptura_usun' && $pid !== '') {
        wsm_kalk_usun($pdo, $pid);
        wsm_audit($pdo, $kto, 'Receptura usunięta', 'wsm_products ' . $pid, 'Sieć');
        $wroc('id=' . rawurlencode($pid), 'usunieta');
    } elseif ($a === 'cena' && $pid !== '') {
        $c = wsm_parse_price((string) ($_POST['cena'] ?? ''));
        if (!$mozeCene) { $flash = 'Cenę produktu zmienia rola, która może edytować Produkty.'; $kind = 'err'; }
        elseif ($c === null || $c <= 0) { $flash = 'Nie rozumiem tej ceny.'; $kind = 'err'; }
        else {
            $pdo->prepare("UPDATE wsm_products SET prix = ? WHERE id = ?")->execute([round($c, 2), $pid]);
            wsm_kalk_przelicz($pdo, [$pid]);   // la commission suit le prix
            wsm_audit($pdo, $kto, 'Cena z kalkulacji', 'wsm_products ' . $pid . ' → ' . number_format($c, 2, '.', ''), 'Sieć');
            $wroc('id=' . rawurlencode($pid), 'cena');
        }
    } elseif ($a === 'surowiec') {
        $sid = (int) ($_POST['sid'] ?? 0);
        [$nid, $e] = wsm_kalk_surowiec_zapisz($pdo, $_POST, $sid > 0 ? $sid : null);
        if (!$e) $wroc('widok=surowce', $sid > 0 ? 'surowiec' : 'surowiec_nowy');
        $bledy = ['s' . $sid => implode(' · ', $e)]; $wpisane = $_POST; $flash = 'Surowiec: ' . implode(' · ', $e) . '.'; $kind = 'err';
    } elseif ($a === 'surowiec_usun') {
        $r = wsm_kalk_surowiec_usun($pdo, (int) ($_POST['sid'] ?? 0));
        $wroc('widok=surowce', $r === 'ukryty' ? 'surowiec_ukryty' : 'surowiec_usuniety');
    } elseif ($a === 'kat') {
        $kid = (int) ($_POST['kid'] ?? 0);
        [, $e] = wsm_kalk_kat_zapisz($pdo, (string) ($_POST['nazwa'] ?? ''), $kid > 0 ? $kid : null);
        if ($e === '') $wroc('widok=kategorie', 'kat');
        $flash = 'Kategoria: ' . $e . '.'; $kind = 'err';
    } elseif ($a === 'kat_usun') {
        wsm_kalk_kat_usun($pdo, (int) ($_POST['kid'] ?? 0));
        $wroc('widok=kategorie', 'kat_usunieta');
    } elseif ($a === 'szablon') {
        $tid = (int) ($_POST['tid'] ?? 0);
        [, $e] = wsm_kalk_szablon_zapisz($pdo, $_POST, $tid > 0 ? $tid : null);
        if (!$e) $wroc('widok=koszty', 'szablon');
        $flash = 'Koszt: ' . implode(' · ', $e) . '.'; $kind = 'err';
    } elseif ($a === 'szablon_usun') {
        wsm_kalk_szablon_usun($pdo, (int) ($_POST['tid'] ?? 0));
        $wroc('widok=koszty', 'szablon_usuniety');
    }
}
$komunikaty = [
    'receptura' => 'Zapisano recepturę. Koszt całkowity jest teraz ceną zakupu produktu.',
    'usunieta' => 'Usunięto recepturę. Cena zakupu zostaje taka, jaka była — możesz ją wpisywać ręcznie w fiszce.',
    'cena' => 'Ustawiono nową cenę sprzedaży produktu.',
    'surowiec' => 'Zapisano surowiec. Receptury, które go używają, przeliczone.',
    'surowiec_nowy' => 'Dodano surowiec do bazy.',
    'surowiec_ukryty' => 'Surowiec jest w recepturach — ukryto go z listy wyboru (receptury liczą dalej).',
    'surowiec_usuniety' => 'Usunięto surowiec.',
    'kat' => 'Zapisano kategorię.', 'kat_usunieta' => 'Usunięto kategorię — jej surowce zostały bez kategorii.',
    'szablon' => 'Zapisano koszt.', 'szablon_usuniety' => 'Usunięto koszt.',
];
if ($flash === '' && isset($komunikaty[(string) ($_GET['ok'] ?? '')])) $flash = $komunikaty[(string) $_GET['ok']];

$kategorie = wsm_kalk_kategorie($pdo);
$surowce = wsm_kalk_surowce($pdo, true);
$szablony = wsm_kalk_szablony($pdo);
$dis = $isAdmin ? '' : ' disabled';

$produkt = null; $rec = null; $wynik = null; $maRec = false;
if ($widok === 'receptura') {
    $produkt = wsm_kalk_produkt($pdo, $pid);
    if (!$produkt) { http_response_code(404); $widok = 'produkty'; $flash = 'Nie ma takiego produktu.'; $kind = 'err'; }
    else {
        $rec = wsm_kalk_receptura($pdo, $pid);
        $maRec = $rec !== null;
        $rec ??= wsm_kalk_nowa($pdo);
        $wynik = wsm_kalk_licz($rec, $surowce, (float) $produkt['prix'], (float) ($produkt['vat_rate'] ?? 0.23));
    }
}

console_head('Kalkulacja marży', $me, <<<'CSS'
  .kz-tabs { display: inline-flex; flex-wrap: wrap; gap: 2px; padding: 3px; border-radius: 10px; background: var(--bo-fill); margin: 0 0 18px; }
  .kz-tabs a { padding: 7px 14px; border-radius: 8px; color: var(--text-strong); text-decoration: none; font-size: 13.5px; font-weight: 500; }
  .kz-tabs a.on { background: var(--surface-card); font-weight: 650; box-shadow: var(--shadow-xs), 0 0 0 .5px var(--border-subtle); }
  .kz-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 18px; align-items: start; }
  @media (min-width: 1100px) { .kz-grid { grid-template-columns: minmax(0, 1fr) 330px; } .kz-bilan { position: sticky; top: calc(var(--wsm-bar-h, 64px) + 14px); } }
  .kz-tab { width: 100%; border-collapse: collapse; }
  .kz-tab th { text-align: left; font-size: 12px; font-weight: 600; color: var(--text-muted); padding: 6px; border-bottom: 1px solid var(--border-subtle); white-space: nowrap; }
  .kz-tab td { padding: 5px 6px; border-bottom: 1px solid var(--border-subtle); vertical-align: middle; }
  .kz-tab .num { text-align: right; white-space: nowrap; }
  .kz-tab input, .kz-tab select { width: 100%; min-width: 0; }
  .kz-tab input.num { text-align: right; }
  .kz-tab .auto { color: var(--text-muted); font-size: 12.5px; white-space: nowrap; }
  .kz-tab .koszt { font-weight: 650; }
  .kz-tab .x { min-height: 32px; width: 34px; padding: 0; border-radius: 8px; background: transparent; border: 0; color: var(--text-muted); font-size: 18px; cursor: pointer; }
  .kz-tab .x:hover { color: var(--danger); background: color-mix(in srgb, var(--danger) 10%, transparent); }
  .kz-tab .nowy-s { display: grid; grid-template-columns: 2fr 1fr 1fr 1.4fr; gap: 6px; margin-top: 6px; }
  .kz-tab .nowy-s[hidden] { display: none; }
  .kz-dodaj { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px; }
  .kz-dodaj button { background: transparent; border: 0; color: var(--brand); font-weight: 650; padding: 6px 8px; border-radius: 8px; cursor: pointer; }
  .kz-dodaj button:hover { background: var(--brand-quiet); }
  .kz-wyd { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; margin: 6px 0 4px; font-size: 13.5px; }
  .kz-wyd label { display: inline-flex; align-items: center; gap: 8px; font-weight: 600; }
  .kz-wyd input { width: 90px; text-align: right; }
  .kz-bilan .l { display: flex; justify-content: space-between; gap: 10px; padding: 7px 0; border-bottom: 1px solid var(--border-subtle); font-size: 14px; }
  .kz-bilan .l span { color: var(--text-muted); }
  .kz-bilan .l b { white-space: nowrap; }
  .kz-bilan .l.tot b { font-size: 16px; }
  .kz-zysk { margin: 14px 0 8px; padding: 14px; border-radius: 12px; background: color-mix(in srgb, var(--success) 12%, transparent); color: var(--success); }
  .kz-zysk.minus { background: color-mix(in srgb, var(--danger) 11%, transparent); color: var(--danger); }
  .kz-zysk small { display: block; font-weight: 650; font-size: 12.5px; }
  .kz-zysk b { font-size: 26px; letter-spacing: -.02em; }
  .kz-zysk em { font-style: normal; font-weight: 650; font-size: 14px; margin-left: 6px; }
  .kz-pasek { height: 10px; border-radius: 99px; overflow: hidden; display: flex; background: var(--bo-fill); margin: 10px 0 6px; }
  .kz-pasek i { display: block; height: 100%; }
  .kz-leg { display: flex; gap: 4px 12px; flex-wrap: wrap; font-size: 11.5px; color: var(--text-muted); }
  .kz-leg i { display: inline-block; width: 8px; height: 8px; border-radius: 2px; margin-right: 4px; }
  .kz-sug { margin-top: 12px; padding: 12px; border-radius: 12px; background: var(--brand-quiet); color: var(--brand); font-size: 13.5px; }
  .kz-sug b { font-size: 17px; }
  .kz-st { display: inline-flex; align-items: center; height: 26px; padding: 0 9px; border-radius: 7px; font-size: 12px; font-weight: 650; white-space: nowrap; background: var(--bo-fill); color: var(--text-muted); }
  .kz-st.ok { background: color-mix(in srgb, var(--success) 13%, transparent); color: var(--success); }
  .kz-st.zle { background: color-mix(in srgb, var(--danger) 12%, transparent); color: var(--danger); }
  .kz-st.brak { background: color-mix(in srgb, var(--warning) 15%, transparent); color: var(--warning); }
  .kz-prod { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; }
  .kz-prod img, .kz-prod .ph { width: 52px; height: 52px; border-radius: 12px; object-fit: contain; background: #fff; box-shadow: inset 0 0 0 1px var(--border-subtle); flex: none; }
  .kz-prod .ph { background: var(--surface-sunken); box-shadow: none; }
  .kz-prod b { font-size: 17px; display: block; color: var(--text-strong); }
  .kz-prod small { color: var(--text-muted); }
  .kz-err { color: var(--danger); font-size: 12px; font-weight: 600; }
  @media (max-width: 760px) {
    .kz-tab.rwd-k thead { display: none; }
    .kz-tab.rwd-k tr { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)) auto; gap: 6px; align-items: center; padding: 8px 0; border-bottom: 1px solid var(--border-subtle); }
    .kz-tab.rwd-k td { border: 0; padding: 0; }
    .kz-tab.rwd-k td.s, .kz-tab.rwd-k td.sp, .kz-tab.rwd-k td.akcje { grid-column: 1 / -1; }
    .kz-tab.rwd-k td.akcje { text-align: right; }
    .kz-tab .hide-m { display: none; }
  }
CSS);
console_flash($flash, $kind);
console_crumbs($widok === 'receptura'
    ? ['Pulpit' => 'pulpit.php', 'Kalkulacja marży' => 'kalkulacja.php', (string) ($produkt['nom'] ?? '') => null]
    : ['Pulpit' => 'pulpit.php', 'Kalkulacja marży' => null]);

$tabs = ['produkty' => 'Produkty i marże', 'surowce' => 'Baza surowców', 'kategorie' => 'Kategorie surowców', 'koszty' => 'Koszty stałe'];
echo '<nav class="kz-tabs" aria-label="Kalkulacja">';
if ($widok === 'receptura') echo '<a class="on" href="kalkulacja.php?id=' . h(rawurlencode($pid)) . '" aria-current="page">Receptura</a>';
foreach ($tabs as $k => $l) echo '<a href="kalkulacja.php?widok=' . $k . '"' . ($widok === $k ? ' class="on" aria-current="page"' : '') . '>' . h($l) . '</a>';
echo '</nav>';
if (!$isAdmin) echo '<p class="warnbox">Twoja rola pozwala tylko przeglądać kalkulację.</p>';

// ═══════════════════════════════════════════════════════════════════════════
//  PRODUKTY I MARŻE
// ═══════════════════════════════════════════════════════════════════════════
if ($widok === 'produkty'):
    $zRec = wsm_kalk_z_receptura($pdo);
    $rows = $pdo->query("SELECT id, nom, prix, vat_rate, base_cost, shop_visible FROM wsm_products WHERE active = 1 ORDER BY sort_order, nom")->fetchAll() ?: [];
    $nRec = 0; $nPod = 0; $nBrak = 0;
    foreach ($rows as $r) {
        $k = (float) $r['base_cost'];
        if (isset($zRec[(string) $r['id']])) $nRec++;
        if ($k <= 0) { $nBrak++; continue; }
        $net = (float) $r['prix'] / (1 + (float) ($r['vat_rate'] ?? 0.23));
        $cel = (float) ($zRec[(string) $r['id']]['cel'] ?? 0);
        if ($net > 0 && $cel > 0 && ($net - $k) / $net * 100 < $cel) $nPod++;
    } ?>
  <div class="kpis">
    <div class="kpi"><b><?= $nRec ?> / <?= count($rows) ?></b><span>Produkty z recepturą</span></div>
    <div class="kpi"><b><?= $nPod ?></b><span>Poniżej docelowej marży</span></div>
    <div class="kpi"><b><?= $nBrak ?></b><span>Bez ceny zakupu</span></div>
  </div>
  <section class="panel">
    <h2>Produkty i marże</h2>
    <p class="hint">Koszt pochodzi z receptury (surowce + koszty dodatkowe) albo z ceny zakupu wpisanej w fiszce. Kliknij produkt, żeby ułożyć jego recepturę.</p>
    <div class="tablewrap"><table class="kz-tab">
      <thead><tr><th>Produkt</th><th class="num">Cena brutto</th><th class="num">Koszt netto</th><th class="hide-m">Źródło</th><th class="num">Zysk / szt.</th><th class="num">Marża</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
            $id = (string) $r['id']; $k = (float) $r['base_cost'];
            $net = (float) $r['prix'] / (1 + (float) ($r['vat_rate'] ?? 0.23));
            $z = $net - $k; $m = $net > 0 ? $z / $net * 100 : 0; $cel = (float) ($zRec[$id]['cel'] ?? 0);
            $st = $k <= 0 ? ['brak', 'brak kosztu'] : ($z < 0 ? ['zle', 'strata'] : ($cel > 0 && $m < $cel ? ['zle', 'poniżej ' . kn($cel, 1) . ' %'] : ['ok', $cel > 0 ? 'cel ' . kn($cel, 1) . ' % ✓' : 'ok'])); ?>
        <tr>
          <td><a href="kalkulacja.php?id=<?= h(rawurlencode($id)) ?>"><b><?= h((string) $r['nom']) ?></b></a><?= (int) $r['shop_visible'] ? '' : ' <span class="muted">· ukryty</span>' ?></td>
          <td class="num"><?= h(kz((float) $r['prix'])) ?></td>
          <td class="num"><?= $k > 0 ? h(kz($k)) : '—' ?></td>
          <td class="hide-m"><?= isset($zRec[$id]) ? '<span class="kz-st ok">receptura</span>' : ($k > 0 ? '<span class="kz-st">ręcznie</span>' : '') ?></td>
          <td class="num"><?= $k > 0 ? h(kz($z)) : '—' ?></td>
          <td class="num"><?= $k > 0 ? h(kn($m, 1)) . ' %' : '—' ?> <span class="kz-st <?= $st[0] ?>"><?= h($st[1]) ?></span></td>
          <td class="num"><a href="kalkulacja.php?id=<?= h(rawurlencode($id)) ?>"><?= isset($zRec[$id]) ? 'Receptura →' : '+ Receptura' ?></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
<?php
// ═══════════════════════════════════════════════════════════════════════════
//  RECEPTURA PRODUKTU
// ═══════════════════════════════════════════════════════════════════════════
elseif ($widok === 'receptura'):
    $vat = (float) ($produkt['vat_rate'] ?? 0.23);
    // Un formulaire refusé revient tel que saisi.
    if ($wpisane !== null) {
        [$recW] = wsm_kalk_z_formularza($pdo, $wpisane);
        $rec = ['wydajnosc' => $recW['wydajnosc'], 'cel' => $recW['cel'], 'poz' => array_values(array_filter($recW['poz'], fn($x) => $x['surowiec_id'] > 0)), 'koszty' => $recW['koszty']] + $rec;
    }
    $poGrupach = [];
    foreach ($surowce as $s) if ($s['aktywny'] || array_filter($rec['poz'], fn($x) => $x['surowiec_id'] === $s['id'])) {
        $poGrupach[$s['kat_id'] !== null && isset($kategorie[$s['kat_id']]) ? $kategorie[$s['kat_id']]['nazwa'] : 'Bez kategorii'][] = $s;
    }
    ksort($poGrupach);
    $opcje = function (int $wybrany) use ($poGrupach): string {
        $o = '<option value="">— wybierz surowiec —</option>';
        foreach ($poGrupach as $g => $lista) {
            $o .= '<optgroup label="' . h($g) . '">';
            foreach ($lista as $s) $o .= '<option value="' . $s['id'] . '" data-j="' . h($s['jednostka']) . '" data-c="' . h((string) $s['cena']) . '" data-k="' . h($g) . '"'
                . ($s['id'] === $wybrany ? ' selected' : '') . '>' . h($s['nazwa']) . '</option>';
            $o .= '</optgroup>';
        }
        return $o . '<option value="nowy">＋ nowy surowiec…</option>';
    };
    $wierszS = function (int $i, int $sid, float $q) use ($opcje, $surowce, $kategorie, $dis, $bledy): string {
        $s = $surowce[$sid] ?? null;
        $kOpts = '<option value="0">bez kategorii</option>';
        foreach ($kategorie as $k) $kOpts .= '<option value="' . $k['id'] . '">' . h($k['nazwa']) . '</option>';
        $err = ($bledy['q' . $i] ?? $bledy['s' . $i] ?? $bledy['nz' . $i] ?? '');
        return '<tr data-s>'
            . '<td class="s"><select name="s[' . $i . ']" data-sel aria-label="Surowiec"' . $dis . '>' . $opcje($sid) . '</select>'
            . '<div class="nowy-s" hidden><input name="nz[' . $i . ']" placeholder="Nazwa nowego surowca" aria-label="Nazwa nowego surowca"' . $dis . '>'
            . '<input name="nj[' . $i . ']" list="kz-jedn" value="szt." aria-label="Jednostka"' . $dis . '>'
            . '<input name="nc[' . $i . ']" class="num" placeholder="cena / jedn." inputmode="decimal" data-nc aria-label="Cena netto za jednostkę"' . $dis . '>'
            . '<select name="nk[' . $i . ']" aria-label="Kategoria"' . $dis . '>' . $kOpts . '</select></div>'
            . ($err !== '' ? '<div class="kz-err">' . h($err) . '</div>' : '') . '</td>'
            . '<td><input class="num" name="q[' . $i . ']" value="' . ($q > 0 ? h(kn($q)) : '') . '" inputmode="decimal" placeholder="0" data-q aria-label="Ilość"' . $dis . '></td>'
            . '<td><span class="auto" data-wj>' . h($s['jednostka'] ?? '') . '</span></td>'
            . '<td class="num hide-m"><span class="auto" data-wc>' . ($s ? h(kzc($s['cena'])) : '') . '</span></td>'
            . '<td class="num koszt" data-wk>' . ($s && $q > 0 ? h(kz($q * $s['cena'])) : '—') . '</td>'
            . '<td>' . ($dis === '' ? '<button type="button" class="x" data-usun title="Usuń wiersz" aria-label="Usuń wiersz">×</button>' : '') . '</td></tr>';
    };
    $wierszK = function (int $i, array $k) use ($dis, $bledy): string {
        $o = '';
        foreach (WSM_KALK_SPOSOBY as $sk => $sl) $o .= '<option value="' . $sk . '"' . ($k['sposob'] === $sk ? ' selected' : '') . '>' . h($sl) . '</option>';
        $err = $bledy['k' . $i] ?? '';
        return '<tr data-kr>'
            . '<td class="s"><input name="kn[' . $i . ']" value="' . h($k['nazwa']) . '" placeholder="np. Robocizna, Opakowanie" aria-label="Nazwa kosztu"' . $dis . '>'
            . ($err !== '' ? '<div class="kz-err">' . h($err) . '</div>' : '') . '</td>'
            . '<td class="sp"><select name="ks[' . $i . ']" data-sp aria-label="Sposób liczenia"' . $dis . '>' . $o . '</select></td>'
            . '<td><input class="num" name="ki[' . $i . ']" value="' . h(kn((float) $k['ilosc'])) . '" inputmode="decimal" data-ki aria-label="Ilość albo procent"' . $dis . '></td>'
            . '<td><input class="num" name="kw[' . $i . ']" value="' . h(kn((float) $k['stawka'])) . '" inputmode="decimal" data-kw aria-label="Stawka w zł"' . $dis . '></td>'
            . '<td class="num koszt" data-kk>—</td>'
            . '<td>' . ($dis === '' ? '<button type="button" class="x" data-usun title="Usuń" aria-label="Usuń koszt">×</button>' : '') . '</td></tr>';
    };
    $img = (string) ($produkt['image_url'] ?? '');
    $imgSrc = $img === '' ? '' : img_src($img);
    ?>
  <div class="kz-prod">
    <?php if ($imgSrc !== ''): ?><img src="<?= h($imgSrc) ?>" alt=""><?php else: ?><span class="ph"></span><?php endif; ?>
    <div><b><?= h((string) $produkt['nom']) ?></b>
      <small><?= h($pid) ?> · cena <?= h(kz((float) $produkt['prix'])) ?> brutto · VAT <?= h(kn($vat * 100, 1)) ?> %
        · <a href="produkty.php?id=<?= h(rawurlencode($pid)) ?>#p-<?= h($pid) ?>">fiszka produktu</a></small></div>
  </div>

  <datalist id="kz-jedn"><?php foreach (WSM_KALK_JEDNOSTKI as $j) echo '<option value="' . h($j) . '">'; ?></datalist>
  <form method="post" action="kalkulacja.php?id=<?= h(rawurlencode($pid)) ?>" id="kz-form" data-vat="<?= h((string) $vat) ?>">
    <?= console_csrf_field() ?><input type="hidden" name="a" value="receptura">
    <div class="kz-grid">
      <div>
        <section class="panel">
          <h2>Surowce</h2>
          <p class="hint">Wybierz z bazy — jednostka i cena podstawiają się same. Brakuje surowca? „＋ nowy surowiec…” na końcu listy dodaje go do bazy przy zapisie.</p>
          <div class="kz-wyd">
            <label>Z tej receptury powstaje <input name="wydajnosc" value="<?= h(kn((float) $rec['wydajnosc'])) ?>" inputmode="decimal" data-wyd<?= $dis ?>> szt.</label>
            <span class="muted">Surowce i koszty dzielą się na tyle sztuk (np. partia czekolady = 10 tabliczek); prowizja % liczy się od ceny 1 szt.</span>
            <?php if (isset($bledy['wydajnosc'])): ?><span class="kz-err"><?= h($bledy['wydajnosc']) ?></span><?php endif; ?>
          </div>
          <div class="tablewrap"><table class="kz-tab rwd-k" id="kz-s">
            <thead><tr><th style="width:44%">Surowiec</th><th class="num" style="width:13%">Ilość</th><th>Jedn.</th><th class="num hide-m">Cena netto / jedn.</th><th class="num">Koszt</th><th></th></tr></thead>
            <tbody>
              <?php $i = 0; foreach ($rec['poz'] as $x) echo $wierszS($i++, (int) $x['surowiec_id'], (float) $x['ilosc']);
                    for ($n = 0; $n < ($rec['poz'] ? 1 : 3); $n++) echo $wierszS($i++, 0, 0.0); ?>
            </tbody>
          </table></div>
          <?php if ($dis === ''): ?><div class="kz-dodaj"><button type="button" data-dodaj="kz-s">＋ Dodaj wiersz</button>
            <a class="view" href="kalkulacja.php?widok=surowce">Baza surowców →</a></div><?php endif; ?>
        </section>

        <section class="panel">
          <h2>Koszty dodatkowe</h2>
          <p class="hint">Robocizna, opakowanie, prowizja za płatność… Nowa receptura dostaje koszty oznaczone jako domyślne w „Koszty stałe”.</p>
          <div class="tablewrap"><table class="kz-tab rwd-k" id="kz-k">
            <thead><tr><th style="width:32%">Koszt</th><th style="width:22%">Sposób liczenia</th><th class="num" style="width:12%">Ilość / %</th><th class="num" style="width:13%">Stawka (zł)</th><th class="num">Koszt</th><th></th></tr></thead>
            <tbody>
              <?php $i = 0; foreach ($rec['koszty'] as $k) echo $wierszK($i++, $k);
                    echo $wierszK($i, ['nazwa' => '', 'sposob' => 'stala', 'ilosc' => 1, 'stawka' => 0]); ?>
            </tbody>
          </table></div>
          <?php if ($dis === ''): ?><div class="kz-dodaj"><button type="button" data-dodaj="kz-k">＋ Dodaj koszt</button>
            <a class="view" href="kalkulacja.php?widok=koszty">Koszty stałe →</a></div><?php endif; ?>
        </section>
      </div>

      <aside class="panel kz-bilan">
        <h2>Wynik na 1 szt.</h2>
        <div class="l"><span>Surowce</span><b data-b="surowce"><?= h(kz($wynik['surowce'])) ?></b></div>
        <div class="l"><span>Koszty dodatkowe</span><b data-b="koszty"><?= h(kz($wynik['koszty'])) ?></b></div>
        <div class="l tot"><span>Koszt całkowity netto</span><b data-b="razem"><?= h(kz($wynik['razem'])) ?></b></div>
        <div class="l"><span>Cena brutto → netto</span><b><span data-brutto="<?= h((string) (float) $produkt['prix']) ?>"><?= h(kz((float) $produkt['prix'])) ?></span> → <span data-b="netto"><?= h(kz($wynik['netto'])) ?></span></b></div>
        <div class="kz-zysk<?= $wynik['zysk'] < 0 ? ' minus' : '' ?>" data-b="box"><small>Zysk na 1 sprzedanej szt.</small><b data-b="zysk"><?= h(kz($wynik['zysk'])) ?></b><em data-b="marza"><?= h(kn($wynik['marza'], 1)) ?> %</em></div>
        <div class="kz-pasek" data-b="pasek"></div>
        <div class="kz-leg"><span><i style="background:#c8a26b"></i>surowce</span><span><i style="background:#8e8e93"></i>koszty</span><span><i style="background:#34c759"></i>zysk</span></div>
        <label class="f" style="margin-top:14px">Docelowa marża (%)
          <input name="cel" value="<?= $rec['cel'] > 0 ? h(kn((float) $rec['cel'], 2)) : '' ?>" inputmode="decimal" placeholder="np. 45" data-cel<?= $dis ?>>
          <?php if (isset($bledy['cel'])): ?><small class="err"><?= h($bledy['cel']) ?></small><?php endif; ?>
        </label>
        <div class="kz-sug" data-b="sugbox"<?= $wynik['sugestia'] === null ? ' hidden' : '' ?>>Cena dla tej marży: <b data-b="sug"><?= $wynik['sugestia'] !== null ? h(kz($wynik['sugestia'], 0)) : '' ?></b> brutto</div>
        <?php if ($dis === ''): ?>
        <div class="actions" style="margin-top:14px"><button class="primary" type="submit">Zapisz recepturę</button></div>
        <p class="muted" style="font-size:12.5px;margin:8px 0 0">Zapis wpisuje koszt całkowity jako cenę zakupu produktu — lista Produkty pokaże zysk od razu.<?= $maRec && $rec['zmieniono'] !== '' ? ' Ostatnio: ' . h(date('d.m.Y H:i', strtotime($rec['zmieniono']))) . ($rec['kto'] !== '' ? ', ' . h($rec['kto']) : '') . '.' : '' ?></p>
        <?php endif; ?>
      </aside>
    </div>
  </form>

  <?php if ($dis === ''): ?>
  <div class="actions" style="margin-top:6px">
    <?php if ($mozeCene && $wynik['sugestia'] !== null): ?>
    <form method="post" action="kalkulacja.php?id=<?= h(rawurlencode($pid)) ?>" onsubmit="return confirm('Ustawić cenę sprzedaży <?= h(number_format((float) $wynik['sugestia'], 2, ',', ' ')) ?> zł brutto?')">
      <?= console_csrf_field() ?><input type="hidden" name="a" value="cena"><input type="hidden" name="cena" value="<?= h(number_format((float) $wynik['sugestia'], 2, '.', '')) ?>">
      <button type="submit">Ustaw cenę <?= h(kz((float) $wynik['sugestia'], 0)) ?> (zapisanej marży)</button>
    </form>
    <?php endif; ?>
    <?php if ($maRec): ?>
    <form method="post" action="kalkulacja.php?id=<?= h(rawurlencode($pid)) ?>" onsubmit="return confirm('Usunąć recepturę tego produktu? Cena zakupu zostanie taka, jaka jest.')">
      <?= console_csrf_field() ?><input type="hidden" name="a" value="receptura_usun">
      <button class="danger" type="submit">Usuń recepturę</button>
    </form>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <script>
  (function () {
    var f = document.getElementById('kz-form'); if (!f) return;
    var vat = parseFloat(f.dataset.vat) || 0.23;
    var brutto = parseFloat(f.querySelector('[data-brutto]').dataset.brutto) || 0;
    function num(v) { v = String(v || '').replace(/\s/g, '').replace(',', '.'); var n = parseFloat(v); return isNaN(n) ? 0 : n; }
    function zl(v, d) {
      d = d === undefined ? 2 : d;
      var t = v.toFixed(d), neg = t.charAt(0) === '-'; if (neg) t = t.slice(1);
      var p = t.split('.'), ent = p[0].replace(/\B(?=(\d{3})+(?!\d))/g, '\u202f'), dec = p[1] || '';
      if (d > 2) dec = dec.replace(/0+$/, ''); if (d > 0 && dec.length < 2) dec = (dec + '00').slice(0, 2);
      return (neg ? '-' : '') + ent + (dec ? ',' + dec : '') + '\u202fzł';
    }
    function b(k) { return f.querySelector('[data-b="' + k + '"]'); }
    function calc() {
      var wyd = Math.max(1, num(f.querySelector('[data-wyd]').value)), sur = 0, stale = 0, proc = 0;
      f.querySelectorAll('#kz-s tr[data-s]').forEach(function (tr) {
        var sel = tr.querySelector('[data-sel]'), o = sel.options[sel.selectedIndex], q = num(tr.querySelector('[data-q]').value);
        var nowy = sel.value === 'nowy', c = nowy ? num(tr.querySelector('[data-nc]').value) : num(o && o.dataset.c);
        tr.querySelector('.nowy-s').hidden = !nowy;
        tr.querySelector('[data-wj]').textContent = nowy ? '' : (o && o.dataset.j) || '';
        tr.querySelector('[data-wc]').textContent = sel.value && !nowy ? zl(c, c < 1 ? 4 : 2) : '';
        var k = sel.value ? q * c : 0; sur += k;
        tr.querySelector('[data-wk]').textContent = sel.value && q ? zl(k) : '—';
      });
      f.querySelectorAll('#kz-k tr[data-kr]').forEach(function (tr) {
        var sp = tr.querySelector('[data-sp]').value, il = num(tr.querySelector('[data-ki]').value), sw = num(tr.querySelector('[data-kw]').value), k = 0;
        var named = tr.querySelector('input').value.trim() !== '';
        tr.querySelector('[data-kw]').disabled = sp === 'proc' || f.dataset.ro === '1';
        tr.querySelector('[data-ki]').disabled = sp === 'stala' || f.dataset.ro === '1';
        if (!named) { tr.querySelector('[data-kk]').textContent = '—'; return; }
        if (sp === 'proc') { proc += il / 100; k = il / 100 * brutto; }
        else if (sp === 'stala') { stale += sw; k = sw / wyd; }
        else { stale += il * sw; k = il * sw / wyd; }
        tr.querySelector('[data-kk]').textContent = zl(k);
      });
      sur /= wyd; stale /= wyd;
      var koszty = stale + proc * brutto, razem = sur + koszty, netto = brutto / (1 + vat), zysk = netto - razem;
      b('surowce').textContent = zl(sur); b('koszty').textContent = zl(koszty); b('razem').textContent = zl(razem);
      b('netto').textContent = zl(netto); b('zysk').textContent = zl(zysk);
      b('marza').textContent = (netto > 0 ? zysk / netto * 100 : 0).toFixed(1).replace('.', ',') + ' %';
      b('box').classList.toggle('minus', zysk < 0);
      var t = Math.max(netto, razem) || 1;
      b('pasek').innerHTML = '<i style="width:' + (sur / t * 100) + '%;background:#c8a26b"></i><i style="width:' + (koszty / t * 100) + '%;background:#8e8e93"></i><i style="width:' + (Math.max(zysk, 0) / t * 100) + '%;background:#34c759"></i>';
      var cel = num(f.querySelector('[data-cel]').value) / 100, den = (1 - cel) - proc * (1 + vat);
      var ok = cel > 0 && cel < 1 && den > 0;
      b('sugbox').hidden = !ok;
      if (ok) b('sug').textContent = zl(Math.ceil((sur + stale) / den * (1 + vat)), 0);
    }
    // Une ligne de plus : copie de la dernière, vidée, numérotée à la suite.
    f.addEventListener('click', function (e) {
      var d = e.target.closest('[data-dodaj]');
      if (d) {
        var tb = document.querySelector('#' + d.dataset.dodaj + ' tbody'), last = tb.lastElementChild, tr = last.cloneNode(true);
        var i = tb.children.length;
        tr.querySelectorAll('input, select').forEach(function (el) {
          el.name = el.name.replace(/\[\d+\]/, '[' + i + ']');
          if (el.tagName === 'SELECT') el.selectedIndex = el.name.indexOf('ks[') === 0 ? 1 : (el.name.indexOf('nk[') === 0 ? 0 : 0);
          else if (el.name.indexOf('nj[') === 0) el.value = 'szt.';
          else el.value = el.name.indexOf('ki[') === 0 ? '1' : '';
        });
        tr.querySelectorAll('.kz-err').forEach(function (x) { x.remove(); });
        tb.appendChild(tr); calc();
        var first = tr.querySelector('select, input'); if (first) first.focus();
        return;
      }
      var u = e.target.closest('[data-usun]');
      if (u) {
        var row = u.closest('tr'), body = row.parentNode;
        if (body.children.length > 1) row.remove();
        else row.querySelectorAll('input').forEach(function (el) { el.value = ''; });
        calc();
      }
    });
    f.addEventListener('input', calc);
    f.addEventListener('change', calc);
    // Le bouton « Dodaj » est hors du formulaire : on l'y raccroche.
    document.querySelectorAll('.kz-dodaj [data-dodaj]').forEach(function (btn) {
      btn.addEventListener('click', function () { f.dispatchEvent(new MouseEvent('click', { bubbles: false })); });
    });
    calc();
  })();
  </script>
<?php
// ═══════════════════════════════════════════════════════════════════════════
//  BAZA SUROWCÓW
// ═══════════════════════════════════════════════════════════════════════════
elseif ($widok === 'surowce'):
    $kOpts = function (?int $sel) use ($kategorie): string {
        $o = '<option value="0">bez kategorii</option>';
        foreach ($kategorie as $k) $o .= '<option value="' . $k['id'] . '"' . ($sel === $k['id'] ? ' selected' : '') . '>' . h($k['nazwa']) . '</option>';
        return $o;
    };
    $aktywne = array_filter($surowce, fn($s) => $s['aktywny']); ?>
  <section class="panel">
    <h2>Baza surowców</h2>
    <p class="hint">Wspólna dla wszystkich produktów. Zmiana ceny przelicza od razu każdą recepturę, w której surowiec występuje — i cenę zakupu tych produktów.</p>
    <datalist id="kz-jedn"><?php foreach (WSM_KALK_JEDNOSTKI as $j) echo '<option value="' . h($j) . '">'; ?></datalist>
    <div class="tablewrap"><table class="kz-tab rwd-k">
      <thead><tr><th style="width:28%">Surowiec</th><th>Kategoria</th><th style="width:9%">Jedn.</th><th class="num" style="width:13%">Cena netto / jedn.</th><th class="hide-m">Dostawca</th><th class="num hide-m">W produktach</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($aktywne as $s): $f = 'sf-' . $s['id']; ?>
        <tr>
          <td class="s"><input form="<?= $f ?>" name="nazwa" value="<?= h($s['nazwa']) ?>" aria-label="Nazwa"<?= $dis ?>></td>
          <td><select form="<?= $f ?>" name="kat_id" aria-label="Kategoria"<?= $dis ?>><?= $kOpts($s['kat_id']) ?></select></td>
          <td><input form="<?= $f ?>" name="jednostka" value="<?= h($s['jednostka']) ?>" list="kz-jedn" aria-label="Jednostka"<?= $dis ?>></td>
          <td><input form="<?= $f ?>" class="num" name="cena" value="<?= h(kn($s['cena'])) ?>" inputmode="decimal" aria-label="Cena netto za jednostkę"<?= $dis ?>></td>
          <td class="hide-m"><input form="<?= $f ?>" name="dostawca" value="<?= h($s['dostawca']) ?>" aria-label="Dostawca"<?= $dis ?>></td>
          <td class="num hide-m"><?= (int) $s['w'] ?></td>
          <td class="num akcje" style="white-space:nowrap"><?php if ($dis === ''): ?>
            <form id="<?= $f ?>" method="post" action="kalkulacja.php?widok=surowce" style="display:inline"><?= console_csrf_field() ?><input type="hidden" name="a" value="surowiec"><input type="hidden" name="sid" value="<?= $s['id'] ?>"><button type="submit">Zapisz</button></form>
            <form method="post" action="kalkulacja.php?widok=surowce" style="display:inline" onsubmit="return confirm('Usunąć <?= h(addslashes($s['nazwa'])) ?>?')"><?= console_csrf_field() ?><input type="hidden" name="a" value="surowiec_usun"><input type="hidden" name="sid" value="<?= $s['id'] ?>"><button type="submit" class="x" title="Usuń" aria-label="Usuń">×</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($dis === ''): $nw = $wpisane !== null && (int) ($wpisane['sid'] ?? 0) === 0 ? $wpisane : []; ?>
        <tr>
          <td class="s"><input form="sf-nowy" name="nazwa" value="<?= h((string) ($nw['nazwa'] ?? '')) ?>" placeholder="＋ Nowy surowiec, np. Wstążka lniana" aria-label="Nazwa nowego surowca"></td>
          <td><select form="sf-nowy" name="kat_id" aria-label="Kategoria"><?= $kOpts((int) ($nw['kat_id'] ?? 0) ?: null) ?></select></td>
          <td><input form="sf-nowy" name="jednostka" value="<?= h((string) ($nw['jednostka'] ?? 'szt.')) ?>" list="kz-jedn" aria-label="Jednostka"></td>
          <td><input form="sf-nowy" class="num" name="cena" value="<?= h((string) ($nw['cena'] ?? '')) ?>" placeholder="0,00" inputmode="decimal" aria-label="Cena netto za jednostkę"></td>
          <td class="hide-m"><input form="sf-nowy" name="dostawca" value="<?= h((string) ($nw['dostawca'] ?? '')) ?>" placeholder="Dostawca" aria-label="Dostawca"></td>
          <td class="hide-m"></td>
          <td class="num akcje"><form id="sf-nowy" method="post" action="kalkulacja.php?widok=surowce"><?= console_csrf_field() ?><input type="hidden" name="a" value="surowiec"><input type="hidden" name="sid" value="0"><button class="primary" type="submit">Dodaj</button></form></td>
        </tr>
      <?php endif; ?>
      </tbody>
    </table></div>
    <?php if (!$aktywne): ?><p class="muted">Baza jest pusta — dodaj pierwszy surowiec w wierszu powyżej albo prosto z receptury produktu.</p><?php endif; ?>
  </section>
<?php
// ═══════════════════════════════════════════════════════════════════════════
//  KATEGORIE SUROWCÓW
// ═══════════════════════════════════════════════════════════════════════════
elseif ($widok === 'kategorie'): ?>
  <section class="panel">
    <h2>Kategorie surowców</h2>
    <p class="hint">Porządkują listę wyboru w recepturze (np. Bazy i konstrukcje, Zieleń, Suszki, Wstążki, Opakowania). Usunięcie kategorii nie usuwa jej surowców.</p>
    <div class="tablewrap"><table class="kz-tab">
      <thead><tr><th>Kategoria</th><th class="num">Surowców</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($kategorie as $k): $f = 'kf-' . $k['id']; ?>
        <tr>
          <td><input form="<?= $f ?>" name="nazwa" value="<?= h($k['nazwa']) ?>" aria-label="Nazwa kategorii"<?= $dis ?>></td>
          <td class="num"><?= $k['n'] ?></td>
          <td class="num akcje" style="white-space:nowrap"><?php if ($dis === ''): ?>
            <form id="<?= $f ?>" method="post" action="kalkulacja.php?widok=kategorie" style="display:inline"><?= console_csrf_field() ?><input type="hidden" name="a" value="kat"><input type="hidden" name="kid" value="<?= $k['id'] ?>"><button type="submit">Zapisz</button></form>
            <form method="post" action="kalkulacja.php?widok=kategorie" style="display:inline" onsubmit="return confirm('Usunąć kategorię? Jej surowce zostaną bez kategorii.')"><?= console_csrf_field() ?><input type="hidden" name="a" value="kat_usun"><input type="hidden" name="kid" value="<?= $k['id'] ?>"><button type="submit" class="x" title="Usuń" aria-label="Usuń">×</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($dis === ''): ?>
        <tr>
          <td><input form="kf-nowa" name="nazwa" placeholder="＋ Nowa kategoria" aria-label="Nazwa nowej kategorii"></td><td></td>
          <td class="num"><form id="kf-nowa" method="post" action="kalkulacja.php?widok=kategorie"><?= console_csrf_field() ?><input type="hidden" name="a" value="kat"><input type="hidden" name="kid" value="0"><button class="primary" type="submit">Dodaj</button></form></td>
        </tr>
      <?php endif; ?>
      </tbody>
    </table></div>
  </section>
<?php
// ═══════════════════════════════════════════════════════════════════════════
//  KOSZTY STAŁE (szablony)
// ═══════════════════════════════════════════════════════════════════════════
elseif ($widok === 'koszty'):
    $spOpts = function (string $sel): string {
        $o = '';
        foreach (WSM_KALK_SPOSOBY as $k => $l) $o .= '<option value="' . $k . '"' . ($sel === $k ? ' selected' : '') . '>' . h($l) . '</option>';
        return $o;
    }; ?>
  <section class="panel">
    <h2>Koszty stałe</h2>
    <p class="hint">Koszty, które wracają w każdym produkcie: robocizna (godziny × stawka), opakowanie (kwota), prowizja za płatność (% ceny brutto). Zaznaczone jako „domyślny” wchodzą same do każdej nowej receptury — tam można je zmienić albo usunąć.</p>
    <div class="tablewrap"><table class="kz-tab rwd-k">
      <thead><tr><th style="width:30%">Koszt</th><th>Sposób liczenia</th><th class="num" style="width:12%">Ilość / %</th><th class="num" style="width:13%">Stawka (zł)</th><th>Domyślny</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($szablony as $t): $f = 'tf-' . $t['id']; ?>
        <tr>
          <td class="s"><input form="<?= $f ?>" name="nazwa" value="<?= h($t['nazwa']) ?>" aria-label="Nazwa"<?= $dis ?>></td>
          <td class="sp"><select form="<?= $f ?>" name="sposob" aria-label="Sposób liczenia"<?= $dis ?>><?= $spOpts($t['sposob']) ?></select></td>
          <td><input form="<?= $f ?>" class="num" name="ilosc" value="<?= h(kn($t['ilosc'])) ?>" inputmode="decimal" aria-label="Ilość albo procent"<?= $dis ?>></td>
          <td><input form="<?= $f ?>" class="num" name="stawka" value="<?= h(kn($t['stawka'])) ?>" inputmode="decimal" aria-label="Stawka"<?= $dis ?>></td>
          <td><label class="chk"><input form="<?= $f ?>" type="checkbox" name="domyslny" value="1"<?= $t['domyslny'] ? ' checked' : '' ?><?= $dis ?>> tak</label></td>
          <td class="num akcje" style="white-space:nowrap"><?php if ($dis === ''): ?>
            <form id="<?= $f ?>" method="post" action="kalkulacja.php?widok=koszty" style="display:inline"><?= console_csrf_field() ?><input type="hidden" name="a" value="szablon"><input type="hidden" name="tid" value="<?= $t['id'] ?>"><button type="submit">Zapisz</button></form>
            <form method="post" action="kalkulacja.php?widok=koszty" style="display:inline"><?= console_csrf_field() ?><input type="hidden" name="a" value="szablon_usun"><input type="hidden" name="tid" value="<?= $t['id'] ?>"><button type="submit" class="x" title="Usuń" aria-label="Usuń">×</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($dis === ''): ?>
        <tr>
          <td class="s"><input form="tf-nowy" name="nazwa" placeholder="＋ Nowy koszt, np. Robocizna" aria-label="Nazwa nowego kosztu"></td>
          <td class="sp"><select form="tf-nowy" name="sposob" aria-label="Sposób liczenia"><?= $spOpts('ilosc') ?></select></td>
          <td><input form="tf-nowy" class="num" name="ilosc" value="1" inputmode="decimal" aria-label="Ilość albo procent"></td>
          <td><input form="tf-nowy" class="num" name="stawka" placeholder="0,00" inputmode="decimal" aria-label="Stawka"></td>
          <td><label class="chk"><input form="tf-nowy" type="checkbox" name="domyslny" value="1" checked> tak</label></td>
          <td class="num akcje"><form id="tf-nowy" method="post" action="kalkulacja.php?widok=koszty"><?= console_csrf_field() ?><input type="hidden" name="a" value="szablon"><input type="hidden" name="tid" value="0"><button class="primary" type="submit">Dodaj</button></form></td>
        </tr>
      <?php endif; ?>
      </tbody>
    </table></div>
    <p class="muted" style="font-size:12.5px">Przykład: Robocizna — ilość × stawka, 1,5 × 45 zł · Opakowanie — kwota stała, 12 zł · Prowizja Przelewy24 — % ceny brutto, 1,9.</p>
  </section>
<?php endif;
console_foot();
