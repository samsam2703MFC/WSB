<?php
// ============================================================================
//  stanowisko.php, Agenci AI → Firmy klientów → stanowisko (un agent chez un client).
//
//  `?firma=<id>&poste=<id>`. En-tête : entreprise, agent, état, budget effectif
//  et humeur de Troop. Panneau « Ustawienia stanowiska » : les réglages fins du
//  poste, qui remplacent ceux de l'agent champ par champ. Un poste qui
//  n'appartient pas à l'entreprise donnée répond 404.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/console.php';
[$pdo, $me, $isAdmin] = console_boot();
$API = console_api_dir();
require_once $API . '/agenci.php';
require_once __DIR__ . '/agenci_wspolne.php';
agenci_wymagaj($pdo, $me, 'Stanowisko');

$kto = (string) ($me['email'] ?? $me['nom'] ?? 'konsola');
$firmaId = (int) ($_GET['firma'] ?? ($_POST['firma'] ?? 0));
$posteId = (int) ($_GET['poste'] ?? ($_POST['poste'] ?? 0));
$f = $firmaId > 0 ? wsm_ai_firma($pdo, $firmaId) : null;
$p = $f ? agenci_poste_de_firmy($pdo, (int) $f['id'], $posteId) : null;
if (!$f || !$p) { http_response_code(404); exit('Nie ma takiego stanowiska.'); }

$flash = ''; $kind = 'ok';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!console_csrf_ok()) { http_response_code(400); exit('Bad request.'); }
    [$ok, $flash] = agenci_reglages_post($pdo, $_POST, $isAdmin, 'poste', (string) $p['id'], $kto);
    $kind = $ok ? 'ok' : 'err';
    $p = agenci_poste_de_firmy($pdo, (int) $f['id'], $posteId) ?? $p;
}

$e = wsm_ai_poste_etat($pdo, $f, $p);
$b = wsm_ai_budget($pdo, $f, $p);
$seuils = wsm_ai_seuils($pdo, $p);
$nomAgent = (string) $p['agent']['nom'];
console_head($nomAgent . ' · ' . (string) $f['nom'], $me, AGENCI_CSS, '');
console_flash($flash, $kind);
console_crumbs(['Pulpit' => 'pulpit.php', 'Firmy klientów' => 'firmy.php', (string) $f['nom'] => 'firmy.php?id=' . (int) $f['id'], $nomAgent => null]);
?>
  <div class="panel">
    <h2><?= h($nomAgent) ?> <?= agenci_st($e['libelle'], $e['code'] === 'actif' ? 'ok' : (in_array($e['code'], ['suspendu', 'expire'], true) ? 'err' : 'warn')) ?></h2>
    <p>Firma: <a href="firmy.php?id=<?= (int) $f['id'] ?>"><b><?= h((string) $f['nom']) ?></b></a> · <?= $p['origine'] === 'abonnement' ? 'abonament' : 'okres próbny' ?></p>
    <p>Budżet efektywny: <b><?= (int) $b['utilise'] ?> / <?= (int) $b['plafond'] ?></b> kredytów
      (zarezerwowane: <?= (int) $b['reserve'] ?>, pozostało: <?= (int) $b['restant'] ?>)</p>
    <p>Nastrój Troopa: <b>H<?= (int) $b['humeur'] ?></b>, <?= h(AGENCI_HUMEURS[(int) $b['humeur']] ?? '') ?>
      <small class="muted">(progi: <?= h(implode(', ', $seuils)) ?> %)</small></p>
  </div>
  <div class="panel">
    <h2>Ustawienia stanowiska</h2>
    <p class="hint">Wartość ustawiona tutaj zastępuje ustawienie agenta tylko dla tego klienta. Puste pole oznacza dziedziczenie.</p>
    <?= agenci_reglages_tableau($pdo, 'poste', (string) $p['agent_kod'], (int) $p['id'], $isAdmin, ['firma' => (string) $f['id'], 'poste' => (string) $p['id']],
      agenci_credits_efektywne($pdo, 'poste', (string) $p['agent_kod'], $p, null)) ?>
  </div>
  <div class="panel">
    <h2>Wyniki</h2>
    <?= agenci_wyniki_panneau($pdo, $f, $p) ?>
  </div>
<?php
console_foot();
