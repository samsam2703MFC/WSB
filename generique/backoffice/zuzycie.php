<?php
// ============================================================================
//  zuzycie.php — Agenci AI → Zużycie i koszty.
//
//  Ce que les agents coûtent (tokens, coût IA en dollars, au prix des profils
//  datés) face à ce qu'ils rapportent (commandes payées de produits « agents »,
//  en złotys) — par mois, par entreprise et par agent. Sans aucun contenu :
//  la consommation est agrégée et survit à la suppression des données.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/console.php';
[$pdo, $me, $isAdmin] = console_boot();
$API = console_api_dir();
require_once $API . '/agenci.php';
require_once __DIR__ . '/agenci_wspolne.php';
agenci_wymagaj($pdo, $me, 'Zużycie i koszty');

$mois = (string) ($_GET['mois'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mois)) $mois = date('Y-m');
$prev = date('Y-m', (int) strtotime($mois . '-01 -1 month'));
$next = date('Y-m', (int) strtotime($mois . '-01 +1 month'));

$matrice = wsm_ai_matrice($pdo, $mois);
$recettes = wsm_ai_recettes($pdo, $mois);
$tot = ['appels' => 0, 'credits' => 0, 'tin' => 0, 'tout' => 0, 'cout' => 0];
$parFirma = [];
foreach ($matrice as $r) {
    foreach (['appels', 'credits', 'tin', 'tout', 'cout'] as $k) $tot[$k] += (int) $r[$k];
    $fid = (int) $r['firma_id'];
    $parFirma[$fid] = ($parFirma[$fid] ?? 0) + (int) $r['cout'];
}
arsort($parFirma);

$deb = $mois . '-01 00:00:00';
$fin = $next . '-01 00:00:00';
$st = $pdo->prepare("SELECT t.firma_id, f.nom, t.statut, COUNT(*) n FROM wsm_ai_taches t LEFT JOIN wsm_ai_firmy f ON f.id = t.firma_id
                      WHERE t.created_at >= ? AND t.created_at < ? AND t.statut IN ('echouee','annulee') GROUP BY t.firma_id, f.nom, t.statut ORDER BY n DESC LIMIT 30");
$st->execute([$deb, $fin]);
$echecs = $st->fetchAll() ?: [];
$st = $pdo->prepare("SELECT action, COUNT(*) n FROM wsm_ai_journal WHERE created_at >= ? AND created_at < ? AND action IN ('api_lecture','api_ecriture','validation_approuver','validation_refuser','acces_support') GROUP BY action");
$st->execute([$deb, $fin]);
$gestes = array_column($st->fetchAll() ?: [], 'n', 'action');

console_head('Zużycie i koszty', $me, AGENCI_CSS, '');
console_crumbs(['Pulpit' => 'pulpit.php', 'Zużycie i koszty' => null]);
?>
  <div class="row-form">
    <a class="btn ghost" href="zuzycie.php?mois=<?= h($prev) ?>">‹ <?= h($prev) ?></a>
    <b class="mono"><?= h($mois) ?></b>
    <a class="btn ghost" href="zuzycie.php?mois=<?= h($next) ?>"><?= h($next) ?> ›</a>
  </div>
  <div class="kpis">
    <div class="kpi"><b><?= h(agenci_zl($recettes['total'])) ?></b><span>Przychód (opłacone, brutto)</span></div>
    <div class="kpi"><b><?= h(agenci_usd($tot['cout'])) ?></b><span>Koszt AI (USD)</span></div>
    <div class="kpi"><b><?= number_format($tot['credits'], 0, ',', ' ') ?></b><span>Kredyty</span></div>
    <div class="kpi"><b><?= number_format($tot['appels'], 0, ',', ' ') ?></b><span>Zadania</span></div>
    <div class="kpi"><b><?= number_format(($tot['tin'] + $tot['tout']) / 1000, 0, ',', ' ') ?> k</b><span>Tokeny</span></div>
  </div>
  <p class="hint">Koszt liczony z cen profili (Modele i limity) — sprawdź ich datę. Przychód: zamówienia opłacone w tym miesiącu z produktów agentów
    i pakietów. Waluty są różne: porównanie wymaga kursu.
    API klientów: <?= (int) ($gestes['api_lecture'] ?? 0) ?> odczytów, <?= (int) ($gestes['api_ecriture'] ?? 0) ?> zapisów po akceptacji ·
    Walidacje: <?= (int) ($gestes['validation_approuver'] ?? 0) ?> zaakceptowanych, <?= (int) ($gestes['validation_refuser'] ?? 0) ?> odrzuconych ·
    Dostępy serwisowe: <?= (int) ($gestes['acces_support'] ?? 0) ?>.</p>

  <div class="panel">
    <h2>Firma × agent</h2>
    <?php if (!$matrice): ?><p class="muted">Brak zużycia w tym miesiącu.</p><?php else: ?>
    <div class="tablewrap"><table class="rwd">
      <thead><tr><th>Firma</th><th>Agent</th><th class="num">Zadania</th><th class="num">Kredyty</th><th class="num">Tokeny wej.</th><th class="num">Tokeny wyj.</th><th class="num">Koszt</th><th>Modele</th></tr></thead>
      <tbody>
      <?php foreach ($matrice as $r): ?>
      <tr>
        <td data-l="Firma"><a href="firmy.php?id=<?= (int) $r['firma_id'] ?>"><?= h((string) ($r['nom'] ?? ('#' . $r['firma_id']))) ?></a></td>
        <td data-l="Agent"><?= h((string) $r['agent_kod']) ?></td>
        <td data-l="Zadania" class="num"><?= (int) $r['appels'] ?></td>
        <td data-l="Kredyty" class="num"><?= (int) $r['credits'] ?></td>
        <td data-l="Tokeny wej." class="num"><?= number_format((int) $r['tin'], 0, ',', ' ') ?></td>
        <td data-l="Tokeny wyj." class="num"><?= number_format((int) $r['tout'], 0, ',', ' ') ?></td>
        <td data-l="Koszt" class="num"><?= h(agenci_usd((int) $r['cout'])) ?></td>
        <td data-l="Modele"><small class="mono"><?= h((string) $r['modeles']) ?></small></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>

  <div class="kol2">
    <div class="panel">
      <h2>Najdroższe firmy</h2>
      <?php if (!$parFirma): ?><p class="muted">Brak.</p><?php endif; ?>
      <ol><?php foreach (array_slice($parFirma, 0, 10, true) as $fid => $c):
            $nm = ''; foreach ($matrice as $r) if ((int) $r['firma_id'] === $fid) { $nm = (string) $r['nom']; break; } ?>
        <li><a href="firmy.php?id=<?= (int) $fid ?>"><?= h($nm ?: '#' . $fid) ?></a> — <?= h(agenci_usd($c)) ?></li>
      <?php endforeach; ?></ol>
    </div>
    <div class="panel">
      <h2>Zadania nieudane i anulowane</h2>
      <p class="hint">Bez treści — tylko liczby. Powód widzi klient w swoim zadaniu.</p>
      <?php if (!$echecs): ?><p class="muted">Brak.</p><?php endif; ?>
      <ul><?php foreach ($echecs as $e): ?>
        <li><a href="firmy.php?id=<?= (int) $e['firma_id'] ?>"><?= h((string) ($e['nom'] ?? '#' . $e['firma_id'])) ?></a> —
          <?= (int) $e['n'] ?> × <?= h(WSM_AI_STATUTS_TACHE[$e['statut']] ?? $e['statut']) ?></li>
      <?php endforeach; ?></ul>
    </div>
  </div>
<?php
console_foot();
