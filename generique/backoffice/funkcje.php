<?php
// ============================================================================
//  funkcje.php, Konfiguracja → Funkcje sklepu.
//
//  PDG, 29/11/2026 : « tout est bien sûr disponible dans le back office ».
//  Ce que le design system allume par défaut (le chat de Troop, « Umów
//  rozmowę », le mode sombre, les prix en euros, les deux modes), la
//  boutique peut l'allumer ou l'éteindre ici, sans développeur. Et le cours
//  NBP de l'euro, lisible, avec un bouton pour le redemander.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/console.php';
[$pdo, $me, $isAdmin] = console_boot();
$API = console_api_dir();
require_once $API . '/funkcje.php';
require_once $API . '/kurs.php';
require_once $API . '/ds.php';
require_once $API . '/i18n.php';

$csrf = (string) ($_COOKIE['ms_bo_csrf'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $csrf)) {
    $csrf = bin2hex(random_bytes(16));
    setcookie('ms_bo_csrf', $csrf, ['expires' => time() + 86400, 'path' => '/',
        'httponly' => true, 'samesite' => 'Lax', 'secure' => wsm_is_https()]);
}

$flash = ''; $kind = 'ok';
$kto = (string) ($me['nom'] ?? $me['email'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!hash_equals($csrf, (string) ($_POST['_t'] ?? ''))) { http_response_code(400); exit('Bad request.'); }
    if (!$isAdmin) { $flash = 'Tylko rola Centrala może zmieniać funkcje sklepu.'; $kind = 'err'; }
    elseif (isset($_POST['funkcja'])) {
        $v = (string) ($_POST['stan'] ?? '');
        [$ok, $flash] = wsm_funkcja_zapisz($pdo, (string) $_POST['funkcja'], $v === '' ? null : $v === '1', $kto);
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['eur_langs'])) {
        wsm_funkcja_eur_langs_zapisz($pdo, (array) ($_POST['langs'] ?? []), $kto);
        $flash = 'Języki z cenami w euro zapisane.';
    } elseif (isset($_POST['kurs'])) {
        [$ok, $flash] = wsm_kurs_odswiez($pdo, true);
        $kind = $ok ? 'ok' : 'err';
    }
}

$ds = wsm_ds();
$zDs = ['czat' => !empty($ds['czat']), 'rozmowa' => !empty($ds['rozmowa']), 'motyw_ciemny' => !empty($ds['motyw_ciemny']),
        'ceny_eur' => isset($ds['ceny_eur']), 'tryby' => !empty($ds['tryby']), 'agenci' => !empty($ds['agenci']),
        'buddycorp' => !empty($ds['buddycorp'])];
$kurs = wsm_kurs_get($pdo);
$eurC = wsm_funkcja_eur_langs($pdo);
$eurDs = array_map('strval', (array) ($ds['ceny_eur'] ?? []));
$eurTeraz = $eurC ?: ($eurDs ?: WSM_FUNKCJE_EUR_DOMYSLNE);

console_head('Funkcje sklepu', $me, <<<'CSS'
  .hint { color: var(--text-muted); font-size: 13.5px; margin: 0 0 20px; max-width: 82ch; line-height: 1.6; }
  .f { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 8px 16px; align-items: center; padding: 14px 16px;
       border: 1px solid var(--border-subtle); border-radius: var(--radius-md); background: var(--surface-card); margin-bottom: 10px; }
  .f b { font-size: 15px; color: var(--text-strong); }
  .f small { display: block; color: var(--text-muted); font-size: 13px; margin-top: 3px; line-height: 1.5; }
  .stan { font-size: 12.5px; padding: 2px 10px; border-radius: 8px; border: 1px solid var(--border-subtle); margin-left: 8px; }
  .stan.on { color: var(--success, #1b7f4c); border-color: color-mix(in srgb, var(--success, #1b7f4c) 45%, transparent); }
  .seg { display: inline-flex; gap: 4px; }
  .seg form { margin: 0; }
  .seg button[aria-pressed="true"] { font-weight: 600; box-shadow: inset 0 0 0 2px var(--text-strong); }
  .langs { display: flex; flex-wrap: wrap; gap: 10px 16px; margin: 8px 0 12px; }
  .kurs b { font-family: var(--font-mono); font-size: 22px; color: var(--text-strong); }
CSS, '');
console_flash($flash, $kind);
console_crumbs(['Pulpit' => 'pulpit.php', 'Funkcje sklepu' => null]);
?>
  <p class="hint">
    Każdą funkcję możesz <b>włączyć</b> albo <b>wyłączyć</b> dla tego sklepu. „Jak w design systemie” wraca do ustawienia
    marki. Zmiana działa od razu, bez wdrożenia.
  </p>

  <div class="panel">
    <h2>Funkcje</h2>
    <?php foreach (WSM_FUNKCJE as $k => [$nazwa, $opis]):
          $c = wsm_funkcja($pdo, $k); $teraz = $c ?? $zDs[$k]; ?>
    <div class="f">
      <span><b><?= h($nazwa) ?></b><span class="stan<?= $teraz ? ' on' : '' ?>"><?= $teraz ? 'włączone' : 'wyłączone' ?><?= $c === null ? ' · jak w design systemie' : '' ?></span>
        <small><?= h($opis) ?></small></span>
      <span class="seg">
        <?php foreach (['1' => 'Włącz', '0' => 'Wyłącz', '' => 'Jak w design systemie'] as $v => $lab):
              $v = (string) $v;   // PHP range « '1' » et « '0' » en entiers
              $wybrane = ($v === '' && $c === null) || ($v === '1' && $c === true) || ($v === '0' && $c === false); ?>
        <form method="post"><input type="hidden" name="_t" value="<?= h($csrf) ?>"><input type="hidden" name="funkcja" value="<?= h($k) ?>">
          <button type="submit" name="stan" value="<?= h($v) ?>" aria-pressed="<?= $wybrane ? 'true' : 'false' ?>"<?= $isAdmin ? '' : ' disabled' ?>><?= h($lab) ?></button></form>
        <?php endforeach; ?>
      </span>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="panel">
    <h2>Ceny w euro</h2>
    <p class="hint" style="margin-bottom:8px">Klient z Polski widzi złote, z innych krajów, euro (kraj z ustawień przeglądarki); zawsze może przełączyć zł | €.
      Gdy kraju nie da się ustalić, decyduje język strony, zaznacz języki, które mają pokazywać euro.</p>
    <form method="post">
      <input type="hidden" name="_t" value="<?= h($csrf) ?>">
      <div class="langs">
        <?php foreach (WSM_LANGS as $code => [$nom]): if ($code === 'pl') continue; ?>
        <label><input type="checkbox" name="langs[]" value="<?= h($code) ?>"<?= in_array($code, $eurTeraz, true) ? ' checked' : '' ?><?= $isAdmin ? '' : ' disabled' ?>> <?= h($nom) ?></label>
        <?php endforeach; ?>
      </div>
      <?php if ($isAdmin): ?><button type="submit" name="eur_langs" value="1">Zapisz języki</button><?php endif; ?>
    </form>
  </div>

  <div class="panel kurs">
    <h2>Kurs euro (NBP)</h2>
    <?php if ($kurs): ?>
      <p><b>1 € = <?= h(number_format($kurs['mid'], 4, ',', '')) ?> zł</b>
        <span class="muted">tabela A NBP z <?= h(date('d.m.Y', (int) strtotime($kurs['data']))) ?>,
        pobrany <?= h(date('d.m H:i', (int) $kurs['pobrano'])) ?></span></p>
      <p class="hint" style="margin:0">Ceny w euro: kurs NBP, zawsze w dół do pełnej dziesiątki (poniżej 10 €, do pełnego euro).
        Kurs odświeża się co 6 godzin.</p>
    <?php else: ?>
      <p class="hint" style="margin:0">Brak aktualnego kursu, sklep pokazuje złote. Kliknij „Pobierz kurs teraz”.</p>
    <?php endif; ?>
    <form method="post" style="margin-top:12px"><input type="hidden" name="_t" value="<?= h($csrf) ?>">
      <button type="submit" name="kurs" value="1">Pobierz kurs teraz</button></form>
  </div>
<?php console_foot();
