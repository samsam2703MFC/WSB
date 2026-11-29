<?php
// ============================================================================
//  czat.php — Kontakty → Czat z Troopem : ce que les clients demandent.
//
//  Le journal des échanges (php-api/czat.php, table wsm_czat) : la question,
//  la réponse, qui a répondu (l'IA ou la recherche de Troop) et, s'il y en a
//  eu une, la panne. Ce qu'on y lit nourrit le catalogue et les kits :
//  une question qui revient sans réponse est un produit qui manque.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/console.php';
[$pdo, $me, $isAdmin] = console_boot();
$API = console_api_dir();
require_once $API . '/czat.php';
wsm_czat_ensure($pdo);

$dzis = date('Y-m-d 00:00:00');
$ile = fn(string $where, array $p = []) => (function () use ($pdo, $where, $p) { $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_czat WHERE $where"); $st->execute($p); return (int) $st->fetchColumn(); })();
$k = ['dzis' => $ile('created_at >= ?', [$dzis]), 'ai' => $ile("zrodlo = 'ai' AND created_at >= ?", [$dzis]),
      'regula' => $ile("zrodlo = 'regula' AND created_at >= ?", [$dzis]), 'bledy' => $ile("blad <> '' AND created_at >= ?", [$dzis])];
$lista = $pdo->query("SELECT * FROM wsm_czat ORDER BY id DESC LIMIT 100")->fetchAll() ?: [];

console_head('Czat z Troopem', $me, <<<'CSS'
  .hint { color: var(--text-muted); font-size: 13.5px; margin: 0 0 20px; max-width: 82ch; line-height: 1.6; }
  .kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 14px; margin-bottom: 22px; }
  .kpi { background: var(--surface-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 14px 16px; }
  .kpi b { display: block; font-family: var(--font-mono); font-size: 22px; color: var(--text-strong); }
  .kpi span { font-size: 12.5px; color: var(--text-muted); }
  .m { padding: 12px 14px; border: 1px solid var(--border-subtle); border-radius: var(--radius-md); background: var(--surface-card); margin-bottom: 10px; }
  .m .q { font-weight: 600; color: var(--text-strong); }
  .m .a { margin: 6px 0 0; color: var(--text-body); white-space: pre-line; }
  .m small { display: block; color: var(--text-muted); font-size: 12px; margin-top: 6px; }
  .zr { font-size: 11.5px; padding: 1px 8px; border-radius: 8px; border: 1px solid var(--border-subtle); }
CSS, '');
console_crumbs(['Pulpit' => 'pulpit.php', 'Czat z Troopem' => null]);
?>
  <p class="hint">
    Pytania klientów z czatu w prawym dolnym rogu sklepu i odpowiedzi Troopa.
    <?php if (wsm_czat_ai_on()): ?>
      Odpowiada <b>asystent AI (Claude)</b> — limit <?= WSM_CZAT_MAX_AI_DZIEN ?> odpowiedzi dziennie i <?= WSM_CZAT_MAX_IP_H ?> pytań na godzinę od jednej osoby; powyżej — wyszukiwarka Troopa.
    <?php else: ?>
      <b>AI wyłączone</b> — brak klucza Claude (<a href="ustawienia.php">Klucze i integracje → Claude</a>). Odpowiada wyszukiwarka Troopa.
    <?php endif; ?>
    Czat włączasz i wyłączasz w <a href="funkcje.php">Funkcje sklepu</a>.
  </p>
  <div class="kpis">
    <div class="kpi"><b><?= $k['dzis'] ?></b><span>pytań dzisiaj</span></div>
    <div class="kpi"><b><?= $k['ai'] ?></b><span>odpowiedzi AI</span></div>
    <div class="kpi"><b><?= $k['regula'] ?></b><span>odpowiedzi wyszukiwarki</span></div>
    <div class="kpi"><b><?= $k['bledy'] ?></b><span>błędów AI (zastąpionych)</span></div>
  </div>
  <div class="panel">
    <h2>Ostatnie rozmowy</h2>
    <?php if (!$lista): ?><p class="muted">Jeszcze nikt nie pisał.</p><?php endif; ?>
    <?php foreach ($lista as $r): ?>
    <div class="m">
      <div class="q"><?= h((string) $r['pytanie']) ?></div>
      <p class="a"><?= h((string) $r['odpowiedz']) ?></p>
      <small><span class="zr"><?= $r['zrodlo'] === 'ai' ? 'AI' : 'wyszukiwarka' ?></span>
        · <?= h(strtoupper((string) $r['lang'])) ?> · <?= h((string) $r['created_at']) ?>
        <?php if ((string) $r['blad'] !== ''): ?> · błąd AI: <?= h((string) $r['blad']) ?><?php endif; ?></small>
    </div>
    <?php endforeach; ?>
  </div>
<?php console_foot();
