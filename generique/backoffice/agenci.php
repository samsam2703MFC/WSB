<?php
// ============================================================================
//  agenci.php, Agenci AI → Agenci.
//
//  Le catalogue des agents vendus : ce qu'ils font, leurs instructions
//  VERSIONNÉES (une modification crée une version, une restauration aussi :
//  l'historique ne recule jamais), et l'interrupteur d'incident qui suspend
//  un agent chez TOUS les clients, motif à l'appui (le client le lit).
//  Les définitions viennent du catalogue (webshops/<sklep>/agenci/agenci.json).
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/console.php';
[$pdo, $me, $isAdmin] = console_boot();
$API = console_api_dir();
require_once $API . '/agenci.php';
require_once __DIR__ . '/agenci_wspolne.php';
agenci_wymagaj($pdo, $me, 'Agenci');

$kto = (string) ($me['email'] ?? $me['nom'] ?? 'konsola');
$flash = ''; $kind = 'ok';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!console_csrf_ok()) { http_response_code(400); exit('Bad request.'); }
    $kod = (string) ($_POST['kod'] ?? '');
    if (!$isAdmin) { $flash = 'Tylko podgląd, brak uprawnień do zmian.'; $kind = 'err'; }
    elseif (isset($_POST['niveau']) && $_POST['niveau'] === 'agent') {
        [$ok, $flash] = agenci_reglages_post($pdo, $_POST, $isAdmin, 'agent', $kod, $kto);
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['statut'])) {
        [$ok, $flash] = wsm_ai_agent_statut($pdo, $kod, (string) $_POST['statut'], (string) ($_POST['motif'] ?? ''), $kto);
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['instrukcje'])) {
        [$ok, $flash] = wsm_ai_agent_nouvelle_version($pdo, $kod, (string) $_POST['instrukcje'], (string) ($_POST['notatka'] ?? ''), $kto);
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['przywroc'])) {
        [$ok, $flash] = wsm_ai_agent_restaurer($pdo, $kod, (int) $_POST['przywroc'], $kto);
        $kind = $ok ? 'ok' : 'err';
    }
}

$agents = wsm_ai_agents($pdo);
$kod = (string) ($_GET['kod'] ?? ($_POST['kod'] ?? ''));
$a = $kod !== '' ? ($agents[$kod] ?? null) : null;

// Combien d'entreprises utilisent chaque agent (postes couverts ou non).
$uzycie = [];
foreach ($pdo->query("SELECT agent_kod, COUNT(*) n, SUM(CASE WHEN statut = 'actif' THEN 1 ELSE 0 END) aktywne FROM wsm_ai_postes GROUP BY agent_kod")->fetchAll() ?: [] as $r)
    $uzycie[(string) $r['agent_kod']] = $r;

console_head($a ? (string) $a['nom'] : 'Agenci', $me, AGENCI_CSS, '');
console_flash($flash, $kind);

if (!$a):
    console_crumbs(['Pulpit' => 'pulpit.php', 'Agenci' => null]);
    $paquets = wsm_ai_paquets($pdo);
?>
  <p class="hint">
    Agenci sprzedawani w abonamencie. Definicje i ceny przychodzą z katalogu sklepu (Oferta → Produkty pokazuje produkty
    <span class="mono">tr-agent-…</span>). Tutaj: <b>instrukcje</b> z historią wersji i <b>zawieszenie</b> agenta u wszystkich klientów
    w razie incydentu, klient widzi powód.
  </p>
  <?php if (!$agents): ?>
  <div class="panel"><p class="muted">Brak agentów. Zaimportuj katalog sklepu (Start sklepu → katalog), plik <span class="mono">agenci/agenci.json</span>.</p></div>
  <?php else: ?>
  <div class="panel">
    <div class="tablewrap"><table class="rwd">
      <thead><tr><th>Agent</th><th>Kategoria</th><th class="num">Cena / mies.</th><th class="num">Kredyty / mies.</th><th class="num">Wersja</th><th class="num">Firmy</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($agents as $k => $r): $d = $r['def']; $u = $uzycie[$k] ?? ['n' => 0, 'aktywne' => 0]; $o = wsm_ai_offre($pdo, (string) $r['produit']); ?>
      <tr>
        <td data-l="Agent"><a href="agenci.php?kod=<?= h($k) ?>"><b><?= h((string) $r['nom']) ?></b></a><br><small class="mono"><?= h((string) $r['produit']) ?></small></td>
        <td data-l="Kategoria"><?= h($o['categorie'] ?: '-') ?></td>
        <td data-l="Cena / mies." class="num"><?= $o['prix'] !== null ? h(number_format($o['prix'], 2, ',', ' ')) . ' zł' : '-' ?></td>
        <td data-l="Kredyty / mies." class="num"><?= (int) $r['credits_mois'] ?></td>
        <td data-l="Wersja" class="num">v<?= (int) $r['wersja'] ?></td>
        <td data-l="Firmy" class="num"><?= (int) $u['n'] ?> <small>(<?= (int) $u['aktywne'] ?> aktywnych)</small></td>
        <td data-l="Status"><?= $r['statut'] === 'publie' ? agenci_st('Opublikowany', 'ok') : agenci_st('Zawieszony', 'err') ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <div class="panel">
    <h2>Pakiety</h2>
    <?php foreach ($paquets as $prod => $lista): ?>
      <p><span class="mono"><?= h($prod) ?></span>, <?= h(implode(', ', array_map(fn($k) => (string) ($agents[$k]['nom'] ?? $k), $lista))) ?></p>
    <?php endforeach; ?>
    <?php if (!$paquets): ?><p class="muted">Brak pakietów.</p><?php endif; ?>
  </div>
  <?php endif; ?>
<?php
else:
    console_crumbs(['Pulpit' => 'pulpit.php', 'Agenci' => 'agenci.php', (string) $a['nom'] => null]);
    $d = $a['def'];
    $st = $pdo->prepare("SELECT wersja, note, created_at, created_by FROM wsm_ai_agent_wersje WHERE kod = ? ORDER BY wersja DESC LIMIT 30");
    $st->execute([$kod]);
    $wersje = $st->fetchAll() ?: [];
    $conn = wsm_ai_connecteurs($pdo);
?>
  <div class="kol2">
    <div class="panel">
      <h2><?= h((string) $a['nom']) ?> <?= $a['statut'] === 'publie' ? agenci_st('Opublikowany', 'ok') : agenci_st('Zawieszony', 'err') ?></h2>
      <p><?= h(wsm_ai_txt($d['accroche'] ?? '', 'pl')) ?></p>
      <p class="muted"><?= h((string) ($d['mission'] ?? '')) ?></p>
      <?php $o = wsm_ai_offre($pdo, (string) $a['produit']); ?>
      <p><b>Cena:</b> <?= $o['prix'] !== null ? h(number_format($o['prix'], 2, ',', ' ')) . ' zł' : '-' ?> / mies. · <b>Kredyty:</b> <?= (int) $a['credits_mois'] ?> / mies. · <b>Wersja:</b> v<?= (int) $a['wersja'] ?></p>
      <h3>Funkcje</h3>
      <ul>
      <?php foreach ((array) ($d['fonctions'] ?? []) as $f): ?>
        <li><?= h((string) $f['nom']) ?> <small class="muted">(<?= h((string) $f['niveau']) ?>, <?= h((string) $f['type_tache']) ?><?=
          !empty($f['connexion']) ? ', wymaga API: ' . h((string) ($conn[$f['connexion']]['nom'] ?? $f['connexion'])) : '' ?>)</small></li>
      <?php endforeach; ?>
      </ul>
      <h3>Ustawienia u klienta</h3>
      <ul><?php foreach ((array) ($d['champs'] ?? []) as $c): ?><li><?= h((string) $c['label']) ?><?= !empty($c['requis']) ? ' <small>(wymagane)</small>' : '' ?></li><?php endforeach; ?></ul>
      <h3>Ograniczenia</h3>
      <ul><?php foreach ((array) ($d['limites'] ?? []) as $l): ?><li><?= h((string) $l) ?></li><?php endforeach; ?></ul>
    </div>
    <div class="panel">
      <h2>Incydent</h2>
      <?php if ($a['statut'] === 'publie'): ?>
      <p class="hint">Zawieszenie zatrzymuje nowe zadania tego agenta <b>u wszystkich klientów</b>. Klient zobaczy powód.</p>
      <form method="post" class="row-form"><?= console_csrf_field() ?><input type="hidden" name="kod" value="<?= h($kod) ?>">
        <input type="text" name="motif" placeholder="Powód (widoczny dla klientów)" required maxlength="250">
        <button type="submit" name="statut" value="suspendu">Zawieś agenta</button></form>
      <?php else: ?>
      <p>Zawieszony: <b><?= h((string) $a['motif']) ?></b></p>
      <form method="post"><?= console_csrf_field() ?><input type="hidden" name="kod" value="<?= h($kod) ?>">
        <button type="submit" name="statut" value="publie" class="primary">Przywróć agenta</button></form>
      <?php endif; ?>
      <h2 style="margin-top:22px">Historia wersji</h2>
      <ul class="dziennik">
      <?php foreach ($wersje as $w): ?>
        <li><time><?= h(agenci_data((string) $w['created_at'], true)) ?></time><b>v<?= (int) $w['wersja'] ?></b>, <?= h((string) $w['note'] ?: '-') ?> <small class="muted"><?= h((string) $w['created_by']) ?></small>
          <?php if ((int) $w['wersja'] !== (int) $a['wersja'] && $isAdmin): ?>
          <form method="post" style="display:inline"><?= console_csrf_field() ?><input type="hidden" name="kod" value="<?= h($kod) ?>">
            <button type="submit" name="przywroc" value="<?= (int) $w['wersja'] ?>" class="ghost">Przywróć</button></form>
          <?php endif; ?></li>
      <?php endforeach; ?>
      </ul>
    </div>
  </div>
  <div class="panel">
    <h2>Ustawienia</h2>
    <p class="hint">Dotyczą tego agenta u wszystkich klientów. Stanowisko może je nadpisać (strona stanowiska w Firmy klientów).
      Puste pole to wartość domyślna. <b>Limit kredytów:</b> Dotyczy stanowisk w abonamencie; okres próbny zachowuje swój limit.</p>
    <?= agenci_reglages_tableau($pdo, 'agent', $kod, 0, $isAdmin, ['kod' => $kod], agenci_credits_efektywne($pdo, 'agent', $kod, null, $a)) ?>
  </div>
  <div class="panel">
    <h2>Instrukcje (v<?= (int) $a['wersja'] ?>)</h2>
    <p class="hint">Zapis tworzy <b>nową wersję</b>, używaną od następnego zadania. Konfiguracja i wiedza klientów się nie zmieniają.
      Zasady wspólne (tylko źródła klienta, bez działań zewnętrznych bez akceptacji, dokumenty to dane) muszą zostać.</p>
    <form method="post"><?= console_csrf_field() ?><input type="hidden" name="kod" value="<?= h($kod) ?>">
      <textarea name="instrukcje" class="instr"<?= $isAdmin ? '' : ' readonly' ?>><?= h((string) $a['instructions']) ?></textarea>
      <?php if ($isAdmin): ?>
      <div class="row-form"><input type="text" name="notatka" placeholder="Co się zmieniło (do historii)" maxlength="250">
        <button type="submit" class="primary">Opublikuj nową wersję</button></div>
      <?php endif; ?>
    </form>
  </div>
<?php
endif;
console_foot();
