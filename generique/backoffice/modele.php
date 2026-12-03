<?php
// ============================================================================
//  modele.php — Agenci AI → Modele i limity.
//
//  Les PROFILS de modèle par type de tâche (extraction, rédaction, analyse) :
//  modèle Claude, niveau d'effort, plafond de sortie, prix au million de
//  tokens AVEC la date où ils ont été vérifiés. Le serveur résout le profil à
//  chaque tâche ; une entreprise peut avoir une exception (Firmy klientów).
//
//  Les PARAMÈTRES de l'offre : durée et contenu de l'essai, conservation
//  après la fin, valeur d'un crédit, expiration des validations.
//
//  Et l'état des deux clés dont tout dépend : la clé Claude (Klucze i
//  integracje) et la clé qui chiffre les jetons d'API des clients.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/console.php';
[$pdo, $me, $isAdmin] = console_boot();
$API = console_api_dir();
require_once $API . '/agenci.php';
require_once __DIR__ . '/agenci_wspolne.php';
agenci_wymagaj($pdo, $me, 'Modele i limity');

$kto = (string) ($me['email'] ?? $me['nom'] ?? 'konsola');
$flash = ''; $kind = 'ok';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!console_csrf_ok()) { http_response_code(400); exit('Bad request.'); }
    if (!$isAdmin) { $flash = 'Tylko podgląd — brak uprawnień do zmian.'; $kind = 'err'; }
    elseif (isset($_POST['profil'])) {
        [$ok, $flash] = wsm_ai_profil_zapisz($pdo, (string) $_POST['profil'], $_POST, $kto);
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['param'])) {
        $msgs = []; $ok = true;
        foreach (array_keys(WSM_AI_PARAMS) as $k) {
            if (!isset($_POST['p'][$k])) continue;
            $teraz = wsm_ai_param($pdo, $k);
            if ((string) (0 + $teraz) === trim((string) $_POST['p'][$k])) continue;
            [$o, $m] = wsm_ai_param_zapisz($pdo, $k, (string) $_POST['p'][$k], $kto);
            $ok = $ok && $o; $msgs[] = $m;
        }
        $flash = $msgs ? implode(' ', $msgs) : 'Bez zmian.';
        $kind = $ok ? 'ok' : 'err';
    }
}

$profils = wsm_ai_profils($pdo);
$cle = wsm_ai_cle() !== '';
$chiffr = (string) (wsm_config()['trooper_cle'] ?? '') !== '' ? 'w konfiguracji serwera (trooper_cle)'
        : (is_file(rtrim(wsm_data_dir(), '/') . '/trooper-api.key') ? 'plik w katalogu danych (trooper-api.key) — zrób kopię zapasową' : 'zostanie utworzony przy pierwszym API klienta');

console_head('Modele i limity', $me, AGENCI_CSS, '');
console_flash($flash, $kind);
console_crumbs(['Pulpit' => 'pulpit.php', 'Modele i limity' => null]);
?>
  <div class="kol2">
    <div class="panel">
      <h2>Klucze</h2>
      <p>Klucz Claude: <?= $cle ? agenci_st('ustawiony', 'ok') : agenci_st('brak — agenci działają w trybie demonstracyjnym', 'warn') ?>
        <?= console_lien($me, 'ustawienia.php', 'Klucze i integracje') ?></p>
      <p>Klucz szyfrujący tokeny API klientów: <?= h($chiffr) ?>.</p>
      <p class="hint">Bez klucza szyfrującego tokeny klientów nie dają się odczytać — trzeba je wpisać ponownie. Na kilku serwerach ustaw ten sam
        <span class="mono">trooper_cle</span> (base64, 32 bajty) w config.local.php.</p>
    </div>
    <div class="panel">
      <h2>Oferta</h2>
      <form method="post"><?= console_csrf_field() ?>
        <?php foreach (WSM_AI_PARAMS as $k => [$def, $nom, $min, $max]): ?>
        <div class="row-form"><label style="min-width:280px"><?= h($nom) ?></label>
          <input type="text" name="p[<?= h($k) ?>]" value="<?= h((string) (0 + wsm_ai_param($pdo, $k))) ?>" style="width:110px"<?= $isAdmin ? '' : ' readonly' ?>>
          <small class="muted">domyślnie <?= h((string) $def) ?></small></div>
        <?php endforeach; ?>
        <?php if ($isAdmin): ?><button type="submit" name="param" value="1" class="primary">Zapisz</button><?php endif; ?>
      </form>
    </div>
  </div>

  <div class="panel">
    <h2>Profile modeli</h2>
    <p class="hint">Każde zadanie używa profilu swojego typu. Zmiana działa od następnego zadania. Ceny za milion tokenów (wejście / wyjście)
      służą do liczenia kosztu i kredytów — podaj datę, kiedy je sprawdzono.</p>
    <?php foreach ($profils as $k => $p): ?>
    <form method="post" class="box" style="border:1px solid var(--border-subtle);border-radius:10px;padding:12px 14px;margin:10px 0">
      <?= console_csrf_field() ?><input type="hidden" name="profil" value="<?= h($k) ?>">
      <b><?= h((string) $p['nom']) ?></b> <small class="mono"><?= h($k) ?></small>
      <div class="row-form">
        <label>Model <input type="text" name="modele" value="<?= h((string) $p['modele']) ?>"<?= $isAdmin ? '' : ' readonly' ?>></label>
        <label>Effort <select name="effort"<?= $isAdmin ? '' : ' disabled' ?>><?php foreach (['low', 'medium', 'high', 'xhigh', 'max'] as $e): ?>
          <option<?= $p['effort'] === $e ? ' selected' : '' ?>><?= $e ?></option><?php endforeach; ?></select></label>
        <label>max_tokens <input type="number" name="max_tokens" value="<?= (int) $p['max_tokens'] ?>" min="500" max="64000" style="width:100px"<?= $isAdmin ? '' : ' readonly' ?>></label>
      </div>
      <div class="row-form">
        <label>$ / M wej. <input type="text" name="prix_in" value="<?= h((string) (0 + $p['prix_in'])) ?>" style="width:80px"<?= $isAdmin ? '' : ' readonly' ?>></label>
        <label>$ / M wyj. <input type="text" name="prix_out" value="<?= h((string) (0 + $p['prix_out'])) ?>" style="width:80px"<?= $isAdmin ? '' : ' readonly' ?>></label>
        <label>Cennik z dnia <input type="text" name="prix_date" value="<?= h((string) $p['prix_date']) ?>" style="width:120px"<?= $isAdmin ? '' : ' readonly' ?>></label>
        <?php if ($isAdmin): ?><button type="submit">Zapisz profil</button><?php endif; ?>
        <small class="muted">zmieniono <?= h(agenci_data($p['updated_at'], true)) ?> · <?= h((string) $p['updated_by']) ?></small>
      </div>
    </form>
    <?php endforeach; ?>
  </div>
<?php
console_foot();
