<?php
// ============================================================================
//  rozmowy.php — « Umów rozmowę » : les clients qui demandent qu'on les
//  rappelle (le bouton de Troop, en haut à droite de la boutique).
//
//  CE QUE CET ÉCRAN FAIT : fixer l'heure de l'appel. C'est elle qui déclenche
//  la promesse faite au client — « on t'envoie un SMS 5 minutes avant » : la
//  tâche de chaque minute (zegar.php) l'envoie, ou un e-mail sans numéro.
//  Les nouvelles demandes d'abord, la plus ancienne en tête : elle attend
//  depuis le plus longtemps. « Za 5 min » rappelle tout de suite le client
//  que l'appel arrive.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/console.php';
[$pdo, $me, $isAdmin] = console_boot();
$API = console_api_dir();
require_once $API . '/rozmowy.php';
require_once $API . '/smsapi.php';
wsm_rozmowy_ensure($pdo);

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
    $id = (int) ($_POST['id'] ?? 0);
    if (isset($_POST['za'])) {
        [$ok, $flash] = wsm_rozmowa_zaplanuj($pdo, $id, wsm_rozmowa_teraz() + max(5, (int) $_POST['za']) * 60, $kto);
    } elseif (isset($_POST['zaplanuj'])) {
        $ts = wsm_rozmowa_parse((string) ($_POST['termin'] ?? ''));
        [$ok, $flash] = $ts ? wsm_rozmowa_zaplanuj($pdo, $id, $ts, $kto) : [false, 'Podaj datę i godzinę.'];
    } elseif (isset($_POST['status'])) {
        [$ok, $flash] = wsm_rozmowa_status($pdo, $id, (string) $_POST['status'], $kto);
    } else { $ok = false; $flash = 'Nieznana akcja.'; }
    $kind = $ok ? 'ok' : 'err';
    // Le rappel d'un appel « za 5 min » part tout de suite, sans attendre la minute suivante.
    if ($ok) { try { wsm_rozmowy_pompa($pdo); } catch (Throwable $e) { /* la tâche planifiée reprendra */ } }
}

$l = wsm_rozmowy_lista($pdo);
$kanal = ['tel' => 'Telefon', 'sms' => 'SMS', 'mail' => 'E-mail'];
$temu = function (string $d): string {
    $m = (int) floor((wsm_rozmowa_teraz() - (int) strtotime($d)) / 60);
    return $m < 1 ? 'przed chwilą' : ($m < 60 ? $m . ' min temu' : ($m < 1440 ? floor($m / 60) . ' h temu' : floor($m / 1440) . ' dni temu'));
};
$domyslna = wsm_rozmowa_fmt(wsm_rozmowa_teraz() + 3600 - wsm_rozmowa_teraz() % 900, 'Y-m-d\TH:i');

console_head('Rozmowy', $me, <<<'CSS'
  .hint { color: var(--text-muted); font-size: 13.5px; margin: 0 0 20px; max-width: 82ch; line-height: 1.6; }
  .r { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 10px 16px; align-items: start;
       padding: 12px 14px; border: 1px solid var(--border-subtle); border-radius: var(--radius-md);
       background: var(--surface-card); margin-bottom: 10px; }
  .r b { font-size: 14.5px; color: var(--text-strong); }
  .r small { display: block; color: var(--text-muted); font-size: 12.5px; margin-top: 2px; }
  .r .temat { margin: 6px 0 0; font-size: 13px; white-space: pre-line; }
  .r .kanal { font-size: 12px; padding: 1px 8px; border-radius: 8px; border: 1px solid var(--border-subtle); margin-left: 6px; }
  .r .godz { font-family: var(--font-mono); font-size: 18px; color: var(--text-strong); text-align: right; }
  .akcje { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
  .akcje form { display: inline-flex; gap: 6px; align-items: center; margin: 0; }
  .akcje input[type="datetime-local"] { font-size: 13px; padding: 5px 8px; }
  .akcje button { font-size: 13px; }
  .stan { font-size: 12.5px; color: var(--text-muted); }
  .stan.ok { color: var(--success, #1b7f4c); }
CSS, '');
console_flash($flash, $kind);
console_crumbs(['Pulpit' => 'pulpit.php', 'Rozmowy' => null]);
$btn = function (int $id, string $name, string $val, string $label, string $cls = '') use ($csrf): string {
    return '<form method="post"><input type="hidden" name="_t" value="' . h($csrf) . '"><input type="hidden" name="id" value="' . $id . '">'
         . '<button type="submit" name="' . h($name) . '" value="' . h($val) . '"' . ($cls ? ' class="' . h($cls) . '"' : '') . '>' . h($label) . '</button></form>';
};
$kontakt = function (array $r) use ($kanal): string {
    $h = '<span class="kanal">' . h($kanal[$r['kanal']] ?? $r['kanal']) . '</span>';
    $s = [];
    if ($r['telefon'] !== '') $s[] = '<a href="tel:' . h(preg_replace('/[^0-9+]/', '', (string) $r['telefon'])) . '">' . h((string) $r['telefon']) . '</a>';
    if ($r['email'] !== '') $s[] = '<a href="mailto:' . h((string) $r['email']) . '">' . h((string) $r['email']) . '</a>';
    $s[] = 'język: ' . h(strtoupper((string) $r['lang']));
    return $h . '<small>' . implode(' · ', $s) . '</small>';
};
?>

  <p class="hint">
    Klient kliknął <b>„Umów rozmowę”</b> (Troop w prawym górnym rogu sklepu) i czeka na telefon.
    <b>Ustal godzinę</b> — 5 minut wcześniej klient dostanie <b>SMS</b> (albo e-mail, jeśli nie podał numeru).
    „Za 5 min” wysyła przypomnienie od razu. Przypomnienia nie wychodzą w nocy (21:00–8:00) ani po czasie.
  </p>
  <?php if (!wsm_sms_enabled()): ?>
  <div class="panel" style="border-color: color-mix(in srgb, var(--warn, #9a6a00) 40%, transparent)">
    <h2>SMS nie jest skonfigurowany</h2>
    <p class="hint" style="margin:0">Bez SMSAPI (Integracje → SMS) przypomnienie pójdzie e-mailem — tylko do klientów, którzy podali adres.</p>
  </div>
  <?php endif; ?>

  <div class="panel">
    <h2>Czekają na telefon (<?= count($l['nowe']) ?>)</h2>
    <?php if (!$l['nowe']): ?><p class="muted">Nikt nie czeka.</p><?php endif; ?>
    <?php foreach ($l['nowe'] as $r): $id = (int) $r['id']; ?>
    <div class="r">
      <span><b><?= h((string) $r['imie']) ?></b><?= $kontakt($r) ?>
        <?php if ($r['temat'] !== ''): ?><p class="temat"><?= h((string) $r['temat']) ?></p><?php endif; ?></span>
      <span class="stan"><?= h($temu((string) $r['created_at'])) ?></span>
      <div class="akcje">
        <?= $btn($id, 'za', '5', 'Za 5 min', 'primary') ?><?= $btn($id, 'za', '15', 'Za 15 min') ?><?= $btn($id, 'za', '30', 'Za 30 min') ?>
        <form method="post"><input type="hidden" name="_t" value="<?= h($csrf) ?>"><input type="hidden" name="id" value="<?= $id ?>">
          <input type="datetime-local" name="termin" value="<?= h($domyslna) ?>" required><button type="submit" name="zaplanuj" value="1">Zaplanuj</button></form>
        <?= $btn($id, 'status', 'zrobiona', 'Zrobione') ?><?= $btn($id, 'status', 'anulowana', 'Anuluj') ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="panel">
    <h2>Zaplanowane (<?= count($l['zaplanowane']) ?>)</h2>
    <?php if (!$l['zaplanowane']): ?><p class="muted">Brak zaplanowanych rozmów.</p><?php endif; ?>
    <?php foreach ($l['zaplanowane'] as $r): $id = (int) $r['id']; $t = (int) strtotime((string) $r['termin']); ?>
    <div class="r">
      <span><b><?= h((string) $r['imie']) ?></b><?= $kontakt($r) ?>
        <?php if ($r['temat'] !== ''): ?><p class="temat"><?= h((string) $r['temat']) ?></p><?php endif; ?></span>
      <span><span class="godz"><?= h(wsm_rozmowa_fmt($t, 'H:i')) ?></span><small><?= h(wsm_rozmowa_fmt($t, 'd.m')) ?></small>
        <span class="stan<?= in_array($r['przypomnienie'], ['sms', 'mail'], true) ? ' ok' : '' ?>"><?=
          $r['przypomnienie_at'] ? h('przypomnienie: ' . $r['przypomnienie'] . ' (' . wsm_rozmowa_fmt((int) strtotime((string) $r['przypomnienie_at']), 'H:i') . ')')
                                 : 'przypomnienie o ' . h(wsm_rozmowa_fmt($t - WSM_ROZMOWA_PRZED_MIN * 60, 'H:i')) ?></span></span>
      <div class="akcje">
        <?= $btn($id, 'status', 'zrobiona', 'Zrobione', 'primary') ?>
        <form method="post"><input type="hidden" name="_t" value="<?= h($csrf) ?>"><input type="hidden" name="id" value="<?= $id ?>">
          <input type="datetime-local" name="termin" value="<?= h(wsm_rozmowa_fmt($t, 'Y-m-d\TH:i')) ?>" required><button type="submit" name="zaplanuj" value="1">Przełóż</button></form>
        <?= $btn($id, 'status', 'anulowana', 'Anuluj') ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <?php if ($l['zamkniete']): ?>
  <div class="panel">
    <h2>Ostatnio zamknięte</h2>
    <?php foreach ($l['zamkniete'] as $r): ?>
    <div class="r">
      <span><b><?= h((string) $r['imie']) ?></b><?= $kontakt($r) ?></span>
      <span class="stan"><?= h(WSM_ROZMOWA_STATUSY[$r['status']] ?? $r['status']) ?> · <?= h($temu((string) $r['updated_at'])) ?>
        <?php if ($r['updated_by'] !== ''): ?> · <?= h((string) $r['updated_by']) ?><?php endif; ?></span>
      <div class="akcje"><?= $btn((int) $r['id'], 'status', 'nowa', 'Przywróć') ?></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
<?php console_foot();
