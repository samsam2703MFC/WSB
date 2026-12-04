<?php
// ============================================================================
//  firmy.php, Agenci AI → Firmy klientów.
//
//  Les entreprises clientes de Trooper : état (essai, abonnement, suspendue),
//  dates (fin d'essai, suppression programmée), agents et budgets, membres,
//  API branchées (jamais leurs jetons), journal.
//
//  Les gestes de l'équipe, tous JOURNALISÉS et visibles par le client :
//  prolonger un essai, suspendre / réactiver, générer un lien de connexion
//  pour le propriétaire, ouvrir un accès support (motif, 30 min, lecture
//  seule), exceptions de modèle, suppression immédiate des données.
//  Le contenu des conversations et des documents n'est PAS affiché ici.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/console.php';
[$pdo, $me, $isAdmin] = console_boot();
$API = console_api_dir();
require_once $API . '/agenci.php';
require_once $API . '/agenci_sms_commercial.php';
require_once __DIR__ . '/agenci_wspolne.php';
agenci_wymagaj($pdo, $me, 'Firmy klientów');

$kto = (string) ($me['email'] ?? $me['nom'] ?? 'konsola');
$id = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$flash = ''; $kind = 'ok'; $link = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!console_csrf_ok()) { http_response_code(400); exit('Bad request.'); }
    if (!$isAdmin) { $flash = 'Tylko podgląd, brak uprawnień do zmian.'; $kind = 'err'; }
    elseif (isset($_POST['przedluz'])) {
        [$ok, $flash] = wsm_ai_essai_prolonger($pdo, $id, (int) ($_POST['dni'] ?? 0), $kto);
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['zawies'])) {
        [$ok, $flash] = wsm_ai_firma_suspendre($pdo, $id, $_POST['zawies'] === '1', (string) ($_POST['motif'] ?? ''), $kto);
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['link'])) {
        [$ok, $flash, $link] = wsm_ai_lien_proprietaire($pdo, $id, $kto);
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['usun_tel'])) {
        // Numer zgubiony: znika ze WSZYSTKICH przestrzeni tej osoby (każdy wiersz z tym numerem, każda firma).
        $n = wsm_ai_console_tel_effacer($pdo, $id, (int) $_POST['usun_tel'], $kto);
        $flash = $n > 0 ? 'Numer usunięty we wszystkich przestrzeniach tej osoby (wierszy: ' . $n . ').' : 'Nie ma takiej osoby albo nie ma numeru.'; $kind = $n > 0 ? 'ok' : 'err';
    } elseif (isset($_POST['serwis'])) {
        [$ok, $flash, $link] = wsm_ai_support_ouvrir($pdo, $id, (string) ($me['email'] ?? ''), (string) ($_POST['motif'] ?? ''));
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['wyjatki'])) {
        [$ok, $flash] = wsm_ai_exceptions_zapisz($pdo, $id, (array) ($_POST['model'] ?? []), $kto);
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['koryguj'])) {
        $kw = str_replace([' ', ','], ['', '.'], trim((string) ($_POST['kwota'] ?? '')));
        if (!preg_match('/^[+-]?\d+(\.\d{1,2})?$/', $kw)) { $flash = 'Podaj kwotę w złotych, np. 50 albo -12,50.'; $kind = 'err'; }
        else {
            [$ok, $flash] = wsm_ai_solde_ajuster_console($pdo, $id, (int) round((float) $kw * 100), (string) ($_POST['powod'] ?? ''), $kto, $me, (string) ($_POST['nonce'] ?? ''));
            $kind = $ok ? 'ok' : 'err';
        }
        // POST puis redirection : un rafraîchissement ne rejoue pas la correction.
        if (session_status() === PHP_SESSION_ACTIVE) { $_SESSION['firmy_flash'] = [$flash, $kind]; header('Location: firmy.php?id=' . $id, true, 303); exit; }
    } elseif (isset($_POST['zaksieguj'])) {
        [$ok, $flash] = wsm_ai_recharge_rejouer_console($pdo, $id, (int) $_POST['zaksieguj'], $kto, $me);
        $kind = $ok ? 'ok' : 'err';
        if (session_status() === PHP_SESSION_ACTIVE) { $_SESSION['firmy_flash'] = [$flash, $kind]; header('Location: firmy.php?id=' . $id, true, 303); exit; }
    } elseif (isset($_POST['sms_nadawca_zapisz'])) {
        [$ok, $flash] = wsm_ai_smsc_nadawca_zapisz($pdo, $id, (string) ($_POST['sms_nadawca'] ?? ''), $kto); $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['usun'])) {
        $f = wsm_ai_firma($pdo, $id);
        if (!$f || trim((string) ($_POST['potwierdz'] ?? '')) !== (string) $f['nom']) { $flash = 'Wpisz dokładnie nazwę firmy, aby potwierdzić.'; $kind = 'err'; }
        else { [$ok, $flash] = wsm_ai_purger($pdo, $id, $kto, 'suppression depuis la console : ' . mb_substr((string) ($_POST['motif'] ?? ''), 0, 200)); $kind = $ok ? 'ok' : 'err'; }
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !empty($_SESSION['firmy_flash'])) { [$flash, $kind] = $_SESSION['firmy_flash']; unset($_SESSION['firmy_flash']); }
$f = $id > 0 ? wsm_ai_firma($pdo, $id) : null;
console_head($f ? (string) $f['nom'] : 'Firmy klientów', $me, AGENCI_CSS, '');
console_flash($flash, $kind);
if ($link !== ''): ?>
  <div class="panel"><p><b>Link</b> (pokazany tylko teraz, jednorazowy):</p><p class="lien"><?= h($link) ?></p></div>
<?php endif;

if (!$f):
    console_crumbs(['Pulpit' => 'pulpit.php', 'Firmy klientów' => null]);
    $filtr = (string) ($_GET['etat'] ?? '');
    $q = trim((string) ($_GET['q'] ?? ''));
    $sql = "SELECT f.*, (SELECT COUNT(*) FROM wsm_ai_postes p WHERE p.firma_id = f.id) postes,
                   (SELECT COUNT(*) FROM wsm_ai_membres m WHERE m.firma_id = f.id AND m.statut <> 'desactive') membres
              FROM wsm_ai_firmy f WHERE 1 = 1";
    $args = [];
    if (isset(AGENCI_ETATY[$filtr])) { $sql .= " AND f.etat = ?"; $args[] = $filtr; }
    if ($q !== '') { $sql .= " AND (f.nom LIKE ? OR f.email LIKE ?)"; $args[] = "%$q%"; $args[] = "%$q%"; }
    $st = $pdo->prepare($sql . " ORDER BY f.created_at DESC LIMIT 300");
    $st->execute($args);
    $firmy = $st->fetchAll() ?: [];
    $liczby = [];
    $panne = wsm_ai_sms_actif() ? wsm_ai_sms_panne_derniere($pdo) : 0;
    if (!wsm_ai_sms_actif()): ?>
  <div class="panel"><p><b>SMSAPI nie jest skonfigurowane:</b> klienci logują się linkiem e-mail. Ustaw token i nadawcę w Ustawienia → SMS.</p></div>
<?php elseif ($panne >= time() - 86400): ?>
  <div class="panel"><p><b>SMSAPI nie wysyła SMS-ów (ostatni błąd: <?= h(date('d.m.Y H:i', $panne)) ?>).</b> Klienci logują się linkiem e-mail. Sprawdź środki i nadawcę w panelu SMSAPI.</p></div>
<?php endif;
    foreach ($pdo->query("SELECT etat, COUNT(*) n FROM wsm_ai_firmy GROUP BY etat")->fetchAll() ?: [] as $r) $liczby[(string) $r['etat']] = (int) $r['n'];
?>
  <div class="kpis">
    <?php foreach (['essai', 'abonne', 'essai_expire', 'abonnement_expire', 'suspendu'] as $e): ?>
    <div class="kpi"><b><?= (int) ($liczby[$e] ?? 0) ?></b><span><?= h(AGENCI_ETATY[$e]) ?></span></div>
    <?php endforeach; ?>
  </div>
  <form method="get" class="row-form">
    <input type="text" name="q" value="<?= h($q) ?>" placeholder="Nazwa albo e-mail">
    <select name="etat"><option value="">Wszystkie stany</option>
      <?php foreach (AGENCI_ETATY as $k => $l): ?><option value="<?= h($k) ?>"<?= $filtr === $k ? ' selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?>
    </select><button type="submit">Szukaj</button></form>
  <div class="panel">
    <?php if (!$firmy): ?><p class="muted">Brak firm. Pojawią się po pierwszej rejestracji na okres próbny albo po zakupie agenta.</p><?php else: ?>
    <div class="tablewrap"><table class="rwd">
      <thead><tr><th>Firma</th><th>Stan</th><th>Koniec próby</th><th>Usunięcie danych</th><th class="num">Agenci</th><th class="num">Osoby</th><th>Od</th></tr></thead>
      <tbody>
      <?php foreach ($firmy as $r): ?>
      <tr>
        <td data-l="Firma"><a href="firmy.php?id=<?= (int) $r['id'] ?>"><b><?= h((string) $r['nom']) ?></b></a><br><small><?= h((string) $r['email']) ?></small></td>
        <td data-l="Stan"><?= agenci_etat((string) $r['etat']) ?></td>
        <td data-l="Koniec próby"><?= h(agenci_data($r['essai_fin'])) ?></td>
        <td data-l="Usunięcie danych"><?= $r['donnees'] === 'conservees' ? '-' : h(AGENCI_DANE[$r['donnees']] ?? $r['donnees']) . ($r['purge_le'] ? ' ' . h(agenci_data($r['purge_le'])) : '') ?></td>
        <td data-l="Agenci" class="num"><?= (int) $r['postes'] ?></td>
        <td data-l="Osoby" class="num"><?= (int) $r['membres'] ?></td>
        <td data-l="Od"><?= h(agenci_data($r['created_at'])) ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
<?php
else:
    console_crumbs(['Pulpit' => 'pulpit.php', 'Firmy klientów' => 'firmy.php', (string) $f['nom'] => null]);
    $postes = wsm_ai_postes($pdo, (int) $f['id']);
    $membres = wsm_ai_membres($pdo, (int) $f['id']);
    $apis = wsm_ai_apis($pdo, (int) $f['id']);
    $st = $pdo->prepare("SELECT mois, SUM(credits) c, SUM(appels) a, SUM(cout_micro) k FROM wsm_ai_conso WHERE firma_id = ? GROUP BY mois ORDER BY mois DESC LIMIT 12");
    $st->execute([(int) $f['id']]);
    $conso = $st->fetchAll() ?: [];
    $st = $pdo->prepare("SELECT * FROM wsm_ai_journal WHERE firma_id = ? ORDER BY id DESC LIMIT 60");
    $st->execute([(int) $f['id']]);
    $journal = $st->fetchAll() ?: [];
    $st = $pdo->prepare("SELECT statut, COUNT(*) n FROM wsm_ai_taches WHERE firma_id = ? GROUP BY statut");
    $st->execute([(int) $f['id']]);
    $taches = array_column($st->fetchAll() ?: [], 'n', 'statut');
    $exc = json_decode((string) $f['exceptions_json'], true) ?: [];
    $saldo = wsm_ai_solde($pdo, (int) $f['id']);
    $saldoLinie = wsm_ai_solde_lignes($pdo, (int) $f['id'], 20);
    $doZaksiegowania = wsm_ai_recharges_a_rejouer($pdo, (int) $f['id']);
?>
  <div class="kol2">
    <div class="panel">
      <h2><?= h((string) $f['nom']) ?> <?= agenci_etat((string) $f['etat']) ?></h2>
      <p><?= h((string) $f['email']) ?> · język <?= h((string) $f['langue']) ?> · <?= h((string) $f['fuseau']) ?></p>
      <?php $mq = wsm_ai_marque_de($pdo, $f); ?>
      <p>Marka: <?= $mq ? '<a href="marki.php?id=' . (int) $mq['id'] . '"><b>' . h((string) $mq['nom']) . '</b></a>' . (wsm_ai_marque_proprietaire($mq, $f) ? ' (właściciel)' : ' (franczyzobiorca)') : '<span class="muted">brak</span>' ?></p>
      <?php if ($f['etat'] === 'suspendu'): ?><p><b>Powód zawieszenia:</b> <?= h((string) $f['motif']) ?></p><?php endif; ?>
      <p>Próba: <?= h(agenci_data($f['essai_debut'])) ?> → <?= h(agenci_data($f['essai_fin'])) ?>
        <?= $f['etat'] === 'essai' ? ' (' . (int) wsm_ai_jours_restants($f) . ' dni)' : '' ?></p>
      <p>Dane: <b><?= h(AGENCI_DANE[$f['donnees']] ?? $f['donnees']) ?></b><?= $f['purge_le'] ? ', usunięcie ' . h(agenci_data($f['purge_le'], true)) : '' ?>
        <?= $f['purge_faite'] ? ', usunięte ' . h(agenci_data($f['purge_faite'], true)) : '' ?></p>
      <p>Tryb demonstracyjny: <?= $f['mode_demo'] ? 'tak' : 'nie' ?> · Limit firmy: <?= (int) $f['budget_global'] ?: 'brak' ?></p>
      <?php $smsC = wsm_ai_smsc_chiffres($pdo, (int) $f['id']); ?>
      <p>Kontakty SMS: <?= (int) $smsC['actifs'] ?> aktywnych, <?= (int) $smsC['desinscrits'] ?> wypisanych · SMS wysłane w tym miesiącu: <?= (int) $smsC['envoyes_mois'] ?></p>
      <p>Zadania: <?= $taches ? h(implode(' · ', array_map(fn($k, $v) => (WSM_AI_STATUTS_TACHE[$k] ?? $k) . " $v", array_keys($taches), $taches))) : 'brak' ?>
        <small class="muted">(bez treści, treść należy do klienta)</small></p>
    </div>
    <?php if ($isAdmin && $f['donnees'] !== 'supprimees'): ?>
    <div class="panel">
      <h2>Działania (zapisywane w dzienniku klienta)</h2>
      <?php if (in_array($f['etat'], ['essai', 'essai_expire'], true)): ?>
      <form method="post" class="row-form"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
        <input type="number" name="dni" value="7" min="1" max="90" style="width:90px"> dni
        <button type="submit" name="przedluz" value="1">Przedłuż okres próbny</button></form>
      <?php endif; ?>
      <?php if ($f['etat'] !== 'suspendu'): ?>
      <form method="post" class="row-form"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
        <input type="text" name="motif" placeholder="Powód (widoczny dla klienta)" maxlength="250" required>
        <button type="submit" name="zawies" value="1">Zawieś firmę</button></form>
      <?php else: ?>
      <form method="post" class="row-form"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
        <button type="submit" name="zawies" value="0" class="primary">Przywróć firmę</button></form>
      <?php endif; ?>
      <?php
        $stW = $pdo->prepare("SELECT email FROM wsm_ai_membres WHERE firma_id = ? AND role = 'proprietaire' AND statut <> 'desactive'");
        $stW->execute([(int) $f['id']]);
        $emailW = (string) $stW->fetchColumn();
        // SMS aktywny, a właściciel ma numer: link nic by nie otworzył (wsm_ai_lien_permis), nie generujemy martwego linku.
        $linkMartwy = $emailW !== '' && !wsm_ai_lien_permis($pdo, $emailW);
      ?>
      <form method="post" class="row-form"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
        <button type="submit" name="link" value="1"<?= $linkMartwy ? ' disabled' : '' ?>>Link logowania dla właściciela (1 h)</button>
        <?php if ($linkMartwy): ?><small class="muted">Właściciel ma numer: link nic nie otworzy. Najpierw usuń numer.</small><?php endif; ?></form>
      <form method="post" class="row-form"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
        <input type="text" name="motif" placeholder="Powód dostępu serwisowego" minlength="5" maxlength="300" required>
        <button type="submit" name="serwis" value="1">Dostęp serwisowy (30 min, podgląd)</button></form>
      <form method="post" class="row-form"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
        <label for="sms_nadawca">Nadawca SMS</label>
        <input type="text" id="sms_nadawca" name="sms_nadawca" value="<?= h((string) ($f['sms_nadawca'] ?? '')) ?>" maxlength="11" pattern="(?=.*[A-Za-z])[A-Za-z0-9]{1,11}" placeholder="np. AtelierBy">
        <button type="submit" name="sms_nadawca_zapisz" value="1">Zapisz nadawcę SMS</button>
        <small class="muted">Wpisz dopiero po zatwierdzeniu nazwy w SMSAPI. Puste = nadawca sklepu.</small></form>
      <details class="box"><summary>Wyjątki modelu dla tej firmy</summary>
        <form method="post"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
          <?php foreach (wsm_ai_profils($pdo) as $k => $p): ?>
          <div class="row-form"><label style="min-width:180px"><?= h((string) $p['nom']) ?></label>
            <input type="text" name="model[<?= h($k) ?>]" value="<?= h((string) ($exc[$k] ?? '')) ?>" placeholder="<?= h((string) $p['modele']) ?> (profil)"></div>
          <?php endforeach; ?>
          <button type="submit" name="wyjatki" value="1">Zapisz wyjątki</button></form></details>
      <details class="box"><summary>Usuń dane firmy teraz</summary>
        <p class="hint">Usuwa dokumenty, zadania, walidacje, automatyzacje, API (z tokenami) i dostęp osób. Zostaje zagregowane zużycie i dziennik.
          Faktury i zamówienia sklepu nie są ruszane. Nie da się tego cofnąć.</p>
        <form method="post"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
          <div class="row-form"><input type="text" name="motif" placeholder="Powód (np. prośba klienta)" maxlength="200"></div>
          <div class="row-form"><input type="text" name="potwierdz" placeholder="Wpisz: <?= h((string) $f['nom']) ?>" required>
            <button type="submit" name="usun" value="1">Usuń dane</button></div></form></details>
    </div>
    <?php endif; ?>
  </div>

  <div class="panel">
    <h2>Agenci</h2>
    <?php if (!$postes): ?><p class="muted">Brak.</p><?php else: ?>
    <div class="tablewrap"><table class="rwd">
      <thead><tr><th>Agent</th><th>Pochodzenie</th><th>Ważny do</th><th>Stan</th><th class="num">Budżet</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($postes as $p): $e = wsm_ai_poste_etat($pdo, $f, $p); $b = wsm_ai_budget($pdo, $f, $p); ?>
      <tr>
        <td data-l="Agent"><b><?= h((string) $p['agent']['nom']) ?></b></td>
        <td data-l="Pochodzenie"><?= $p['origine'] === 'abonnement' ? 'abonament' : 'próba' ?></td>
        <td data-l="Ważny do"><?= h($p['origine'] === 'abonnement' ? agenci_data($p['valide_jusqu']) : agenci_data($f['essai_fin'])) ?></td>
        <td data-l="Stan"><?= agenci_st($e['libelle'], $e['code'] === 'actif' ? 'ok' : (in_array($e['code'], ['suspendu', 'expire'], true) ? 'err' : 'warn')) ?>
          <?= $e['cause'] !== '' ? '<br><small>' . h($e['cause']) . '</small>' : '' ?></td>
        <td data-l="Budżet" class="num"><?= (int) $b['utilise'] ?> / <?= (int) $b['plafond'] ?> <small>H<?= (int) $b['humeur'] ?></small></td>
        <td data-l=""><a href="stanowisko.php?firma=<?= (int) $f['id'] ?>&amp;poste=<?= (int) $p['id'] ?>">Ustawienia</a></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>

  <div class="panel">
    <h2>Saldo przedpłacone</h2>
    <p>Saldo: <b><?= h(agenci_zl($saldo)) ?></b> · do dyspozycji: <?= h(agenci_zl(wsm_ai_solde_disponible($pdo, (int) $f['id']))) ?>
      · próg alertu: <?= h(agenci_zl(wsm_ai_solde_seuil($f))) ?>
      · doładowanie automatyczne: <?= !empty($f['solde_auto']) ? 'tak (od ' . (int) $f['solde_auto_seuil'] . ' zł, o ' . (int) $f['solde_auto_montant'] . ' zł)' : 'nie' ?></p>
    <?php if ($doZaksiegowania): ?>
    <h3>Opłacone doładowania bez wpisu w saldzie</h3>
    <p class="hint">Płatność jest przyjęta, ale saldo nie zostało zasilone (błąd księgowania). Przycisk ponawia księgowanie: nie da się zaksięgować dwa razy.</p>
    <ul><?php foreach ($doZaksiegowania as $o): ?>
      <li><span class="mono"><?= h((string) $o['code']) ?></span>, <?= h(agenci_zl((int) $o['total_gross'])) ?>, <?= h(agenci_data((string) $o['created_at'], true)) ?>
        <?php if ($isAdmin): ?><form method="post"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
          <button type="submit" name="zaksieguj" value="<?= (int) $o['id'] ?>">Ponów zaksięgowanie</button></form><?php endif; ?></li>
    <?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if ($isAdmin && $f['donnees'] !== 'supprimees'): ?>
    <form method="post" class="row-form"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
      <input type="hidden" name="nonce" value="<?= h(bin2hex(random_bytes(12))) ?>">
      <input type="text" name="kwota" placeholder="Kwota w zł (ujemna = odjęcie)" inputmode="decimal" required>
      <input type="text" name="powod" placeholder="Powód (widoczny dla klienta)" maxlength="200" required>
      <button type="submit" name="koryguj" value="1">Koryguj saldo</button></form>
    <p class="hint">Saldo nie może spaść poniżej zera. Korekta trafia do historii salda klienta i do dziennika.</p>
    <?php endif; ?>
    <?php if (!$saldoLinie): ?><p class="muted">Brak ruchów.</p><?php else: ?>
    <div class="tablewrap"><table class="rwd">
      <thead><tr><th>Data</th><th>Rodzaj</th><th>Opis</th><th class="num">Kwota</th><th>Kto</th></tr></thead>
      <tbody><?php foreach ($saldoLinie as $l): ?>
        <tr><td data-l="Data"><?= h(agenci_data((string) $l['created_at'], true)) ?></td><td data-l="Rodzaj"><?= h(['recharge' => 'Doładowanie', 'debit' => 'Obciążenie zadaniem', 'ajustement' => 'Korekta', 'remboursement' => 'Zwrot'][$l['type']] ?? 'Inny') ?></td>
          <td data-l="Opis"><?= h($l['type'] === 'ajustement' ? (string) $l['libelle'] : (preg_match('/^sms:(\d+)$/', (string) $l['ref'], $ms) ? 'SMS nr ' . $ms[1] : (preg_match('/^(commande|tache):(\d+)$/', (string) $l['ref'], $mm) ? ($mm[1] === 'tache' ? 'Zadanie nr ' : 'Zamówienie nr ') . $mm[2] : 'Płatność Stripe'))) ?></td>
          <td data-l="Kwota" class="num"><?= h(($l['montant'] > 0 ? '+' : '') . agenci_zl((int) $l['montant'])) ?></td>
          <td data-l="Kto"><?= h((string) $l['created_by']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>

  <div class="kol2">
    <div class="panel">
      <h2>Osoby</h2>
      <?php if (!$membres): ?><p class="muted">Brak (dane usunięte).</p><?php endif; ?>
      <ul><?php foreach ($membres as $m): ?>
        <li><?= h((string) $m['email']) ?>, <?= h(AGENCI_ROLE[$m['role']] ?? $m['role']) ?>
          <small class="muted"><?= $m['statut'] === 'desactive' ? 'wyłączony' : ($m['statut'] === 'invite' ? 'zaproszony' : 'ostatnio ' . h(agenci_data($m['last_login'], true))) ?></small>
          <small class="muted"><?= (string) ($m['telephone'] ?? '') !== '' ? h(wsm_ai_tel_masque((string) $m['telephone'])) : 'brak numeru' ?></small>
          <?php if ($isAdmin && (string) ($m['telephone'] ?? '') !== ''): ?>
          <form method="post" class="row-form" style="display:inline"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
            <button type="submit" name="usun_tel" value="<?= (int) $m['id'] ?>" onclick="return confirm(<?= h(json_encode('Usunąć numer? Zniknie ze wszystkich przestrzeni tej osoby (każda firma, w której ma ten numer). Osoba zaloguje się linkiem e-mail i poda nowy numer.', JSON_UNESCAPED_UNICODE)) ?>)">Usuń numer</button></form>
          <?php endif; ?></li>
      <?php endforeach; ?></ul>
      <h2 style="margin-top:18px">API klienta</h2>
      <?php if (!$apis): ?><p class="muted">Brak podłączonych API.</p><?php endif; ?>
      <ul><?php foreach ($apis as $ap): ?>
        <li><b><?= h((string) $ap['nom']) ?></b> <span class="mono"><?= h((string) parse_url((string) $ap['base_url'], PHP_URL_HOST)) ?></span>
          <?= agenci_st(WSM_AI_API_STATUTS[$ap['statut']] ?? $ap['statut'], $ap['statut'] === 'ok' ? 'ok' : ($ap['statut'] === 'erreur' ? 'err' : 'warn')) ?>
          <small class="muted"><?= count($ap['actives']) ?> operacji · token <?= $ap['a_secret'] ? 'zaszyfrowany' : 'brak' ?></small></li>
      <?php endforeach; ?></ul>
      <h2 style="margin-top:18px">Zużycie</h2>
      <?php if (!$conso): ?><p class="muted">Brak.</p><?php endif; ?>
      <ul><?php foreach ($conso as $c): ?>
        <li><span class="mono"><?= h((string) $c['mois']) ?></span>, <?= (int) $c['c'] ?> kredytów, <?= (int) $c['a'] ?> wywołań, <?= h(agenci_usd((int) $c['k'])) ?></li>
      <?php endforeach; ?></ul>
    </div>
    <div class="panel">
      <h2>Dziennik</h2>
      <ul class="dziennik">
      <?php foreach ($journal as $j): ?>
        <li><time><?= h(agenci_data((string) $j['created_at'], true)) ?></time><b><?= h((string) $j['action']) ?></b>, <?= h((string) $j['detail']) ?> <small class="muted"><?= h((string) $j['acteur']) ?></small></li>
      <?php endforeach; ?>
      </ul>
    </div>
  </div>
<?php
endif;
console_foot();
