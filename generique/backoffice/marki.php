<?php
// ============================================================================
//  marki.php, Agenci AI → Marki i sklepy.
//
//  Les marques de Trooper : un regroupement de magasins (sklepy), une charte
//  éditoriale et une médiathèque privée. La console en crée, les renomme,
//  désigne le propriétaire, rattache ou détache un client, tient les magasins.
//  La charte et les médias de la marque ne s'écrivent ici QUE tant que la
//  marque n'a pas de propriétaire : ensuite ils sont à lui.
//  Le contenu des médias des clients n'est PAS affiché (seulement des nombres).
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/console.php';
[$pdo, $me, $isAdmin] = console_boot();
$API = console_api_dir();
require_once $API . '/agenci.php';
require_once __DIR__ . '/agenci_wspolne.php';
agenci_wymagaj($pdo, $me, 'Marki i sklepy');
wsm_ai_langue('pl');   // les messages de la bibliothèque, dans la langue de la console

$kto = (string) ($me['email'] ?? $me['nom'] ?? 'konsola');
$id = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$flash = ''; $kind = 'ok';
$sklep = (int) ($_GET['sklep'] ?? 0);

/** Les lignes d'un champ « une par ligne, champs séparés par ; » en listes pour la charte. */
$lignes = function (string $txt, array $cles): array {
    $r = [];
    foreach (preg_split('/\R/u', $txt) ?: [] as $l) {
        if (trim($l) === '') continue;
        $p = array_map('trim', explode(';', $l));
        $x = [];
        foreach ($cles as $i => $c) $x[$c] = $p[$i] ?? '';
        $r[] = $x;
    }
    return $r;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!console_csrf_ok()) { http_response_code(400); exit('Bad request.'); }
    if (!$isAdmin) { $flash = 'Tylko podgląd, brak uprawnień do zmian.'; $kind = 'err'; }
    elseif (isset($_POST['nowa'])) {
        [$ok, $flash, $nid] = wsm_ai_marque_console_creer($pdo, (string) ($_POST['nazwa'] ?? ''), $kto);
        $kind = $ok ? 'ok' : 'err';
        if ($ok) { header('Location: marki.php?id=' . $nid); exit; }
    } elseif (isset($_POST['zmien'])) {
        [$ok, $flash] = wsm_ai_marque_renommer($pdo, $id, (string) ($_POST['nazwa'] ?? ''), $kto);
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['wlasciciel'])) {
        [$ok, $flash] = wsm_ai_marque_proprietaire_definir($pdo, $id, (int) ($_POST['firma'] ?? 0), $kto);
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['przypisz'])) {
        [$ok, $flash] = wsm_ai_rattacher_console($pdo, (int) ($_POST['firma'] ?? 0), $id, $kto);
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['odepnij'])) {
        $fz = wsm_ai_firma($pdo, (int) $_POST['odepnij']);
        if (!$fz || (int) $fz['marque_id'] !== $id) { $flash = 'Ten klient nie należy do tej marki.'; $kind = 'err'; }
        else { [$ok, $flash] = wsm_ai_detacher($pdo, (int) $fz['id'], 'console:' . $kto); $kind = $ok ? 'ok' : 'err'; }
    } elseif (isset($_POST['sklep_zapisz'])) {
        $sid = (int) ($_POST['sklep_id'] ?? 0);
        $in = [];
        foreach (WSM_AI_MAGASIN_CHAMPS as $c) $in[$c] = is_scalar($_POST[$c] ?? null) ? (string) $_POST[$c] : '';
        $in['firma_id'] = (int) ($_POST['firma_id'] ?? 0);
        [$ok, $flash] = wsm_ai_magasin_console($pdo, $id, $in, $sid, $kto);
        $kind = $ok ? 'ok' : 'err';
        if ($ok) $sklep = 0;
    } elseif (isset($_POST['karta'])) {
        [$ok, $flash] = wsm_ai_charte_console($pdo, $id, [
            'ton' => (string) ($_POST['ton'] ?? ''), 'mots_eviter' => (string) ($_POST['mots_eviter'] ?? ''),
            'hashtags' => (string) ($_POST['hashtags'] ?? ''), 'exemples' => (string) ($_POST['exemples'] ?? ''),
            'couleurs' => $lignes((string) ($_POST['couleurs'] ?? ''), ['hex', 'nom', 'usage']),
            'typos' => $lignes((string) ($_POST['typos'] ?? ''), ['nom', 'usage', 'source']),
        ], $kto);
        $kind = $ok ? 'ok' : 'err';
    } elseif (isset($_POST['plik_wyslij'])) {
        $up = $_FILES['plik'] ?? [];
        $tmp = (string) ($up['tmp_name'] ?? '');
        if (($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) { $flash = 'Nie wybrano pliku albo wysyłka się nie udała.'; $kind = 'err'; }
        else {
            [$ok, $flash] = wsm_ai_media_console_ajouter($pdo, $id, $tmp, (string) ($up['name'] ?? ''), [
                'type' => (string) ($_POST['typ'] ?? ''), 'role' => (string) ($_POST['rola'] ?? ''), 'titre' => (string) ($_POST['tytul'] ?? ''),
                'alt' => (string) ($_POST['alt'] ?? ''),
            ], $kto);
            $kind = $ok ? 'ok' : 'err';
        }
    }
}

$m = $id > 0 ? wsm_ai_marque($pdo, $id) : null;
console_head($m ? (string) $m['nom'] : 'Marki i sklepy', $me, AGENCI_CSS, '');
console_flash($flash, $kind);

if (!$m):
    console_crumbs(['Pulpit' => 'pulpit.php', 'Marki i sklepy' => null]);
    $marki = wsm_ai_marques_toutes($pdo);
?>
  <p class="hint">Marka grupuje sklepy, prywatną mediatekę i kartę marki. Każdy klient ma swoją markę; franczyzodawca ma jedną markę z wieloma klientami.</p>
  <?php if ($isAdmin): ?>
  <form method="post" class="panel row-form"><?= console_csrf_field() ?>
    <input type="text" name="nazwa" placeholder="Nazwa nowej marki" minlength="2" maxlength="200" required>
    <button type="submit" name="nowa" value="1" class="primary">Nowa marka</button>
  </form>
  <?php endif; ?>
  <div class="panel">
    <?php if (!$marki): ?><p class="muted">Brak marek.</p><?php else: ?>
    <div class="tablewrap"><table class="rwd">
      <thead><tr><th>Marka</th><th>Właściciel</th><th class="num">Klienci</th><th class="num">Sklepy</th><th>Pochodzenie</th></tr></thead>
      <tbody>
      <?php foreach ($marki as $r): ?>
      <tr>
        <td data-l="Marka"><a href="marki.php?id=<?= (int) $r['id'] ?>"><b><?= h((string) $r['nom']) ?></b></a></td>
        <td data-l="Właściciel"><?= $r['proprietaire_nom'] !== '' ? h((string) $r['proprietaire_nom']) : '<span class="muted">brak</span>' ?></td>
        <td data-l="Klienci" class="num"><?= (int) $r['nb_clients'] ?></td>
        <td data-l="Sklepy" class="num"><?= (int) $r['nb_magasins'] ?></td>
        <td data-l="Pochodzenie"><?= $r['origine'] === 'console' ? 'konsola' : 'klient' ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
<?php
else:
    console_crumbs(['Pulpit' => 'pulpit.php', 'Marki i sklepy' => 'marki.php', (string) $m['nom'] => null]);
    $mid = (int) $m['id'];
    $bezWlasciciela = (int) $m['proprietaire_firma_id'] === 0;
    $klienci = wsm_ai_marque_clients($pdo, $mid);
    $st = $pdo->prepare("SELECT s.*, COALESCE(f.nom, '') AS exploitant_nom FROM wsm_ai_magasins s LEFT JOIN wsm_ai_firmy f ON f.id = s.firma_id WHERE s.marque_id = ? ORDER BY s.nom, s.id");
    $st->execute([$mid]);
    $sklepy = $st->fetchAll() ?: [];
    $edytowany = null;
    foreach ($sklepy as $s) if ((int) $s['id'] === $sklep) $edytowany = $s;
    $st = $pdo->prepare("SELECT portee, COUNT(*) n FROM wsm_ai_medias WHERE marque_id = ? GROUP BY portee");
    $st->execute([$mid]);
    $media = array_column($st->fetchAll() ?: [], 'n', 'portee');
    // Les espaces qui peuvent rejoindre : ceux qui ont encore leur propre marque provisoire.
    $kandydaci = [];
    foreach ($pdo->query("SELECT * FROM wsm_ai_firmy WHERE donnees <> 'supprimees' AND marque_id <> " . $mid . " ORDER BY nom, id LIMIT 500")->fetchAll() ?: [] as $fz) {
        $mz = wsm_ai_marque_de($pdo, $fz);
        if ($mz && wsm_ai_marque_proprietaire($mz, $fz) && wsm_ai_marque_provisoire($pdo, $mz)) $kandydaci[] = $fz;
    }
    $karta = wsm_ai_charte($pdo, $mid);
    $kolory = implode("\n", array_map(fn($c) => $c['hex'] . ' ; ' . $c['nom'] . ' ; ' . $c['usage'], $karta['couleurs']));
    $typy = implode("\n", array_map(fn($c) => $c['nom'] . ' ; ' . $c['usage'] . ' ; ' . $c['source'], $karta['typos']));
    $logo = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_medias WHERE marque_id = ? AND portee = 'marque'");
    $logo->execute([$mid]);
    $nMarque = (int) $logo->fetchColumn();
    $st = $pdo->prepare("SELECT * FROM wsm_ai_journal WHERE action LIKE 'marque%' AND detail LIKE ? ORDER BY id DESC LIMIT 20");
    $st->execute(['%(#' . $mid . ')%']);
    $journal = $st->fetchAll() ?: [];
    $wlasciciel = '';
    foreach ($klienci as $k) if ((int) $k['id'] === (int) $m['proprietaire_firma_id']) $wlasciciel = (string) $k['nom'];
?>
  <div class="kol2">
    <div class="panel">
      <h2><?= h((string) $m['nom']) ?></h2>
      <p>Pochodzenie: <?= $m['origine'] === 'console' ? 'konsola' : 'klient' ?> · właściciel: <?= $wlasciciel !== '' ? '<b>' . h($wlasciciel) . '</b>' : '<span class="muted">brak</span>' ?>
        · utworzona <?= h(agenci_data((string) $m['created_at'])) ?></p>
      <p>Media: marka <?= (int) ($media['marque'] ?? 0) ?>, klienci <?= (int) ($media['client'] ?? 0) ?>, sklepy <?= (int) ($media['magasin'] ?? 0) ?>
        <small class="muted">(tylko liczby, treść należy do klientów)</small></p>
      <?php if ($isAdmin): ?>
      <form method="post" class="row-form"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= $mid ?>">
        <input type="text" name="nazwa" value="<?= h((string) $m['nom']) ?>" minlength="2" maxlength="200" required>
        <button type="submit" name="zmien" value="1">Zmień nazwę</button></form>
      <form method="post" class="row-form"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= $mid ?>">
        <select name="firma"><option value="0">Brak właściciela</option>
          <?php foreach ($klienci as $k): ?><option value="<?= (int) $k['id'] ?>"<?= (int) $k['id'] === (int) $m['proprietaire_firma_id'] ? ' selected' : '' ?>><?= h((string) $k['nom']) ?></option><?php endforeach; ?>
        </select>
        <button type="submit" name="wlasciciel" value="1">Ustaw właściciela</button></form>
      <p class="hint">Właściciel jest jednym z klientów przypisanych do marki. Gdy marka ma właściciela, tylko on zmienia kartę marki i jej media.</p>
      <?php endif; ?>
    </div>
    <div class="panel">
      <h2>Klienci marki</h2>
      <?php if (!$klienci): ?><p class="muted">Brak klientów.</p><?php endif; ?>
      <ul><?php foreach ($klienci as $k): ?>
        <li><a href="firmy.php?id=<?= (int) $k['id'] ?>"><?= h((string) $k['nom']) ?></a>
          <?= (int) $k['id'] === (int) $m['proprietaire_firma_id'] ? agenci_st('właściciel', 'ok') : '' ?>
          <?php if ($isAdmin && (int) $k['id'] !== (int) $m['proprietaire_firma_id']): ?>
          <form method="post" style="display:inline"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= $mid ?>">
            <button type="submit" name="odepnij" value="<?= (int) $k['id'] ?>" onclick="return confirm('Odłączyć tego klienta od marki? Dostanie własną markę.')">Odłącz</button></form>
          <?php endif; ?></li>
      <?php endforeach; ?></ul>
      <?php if ($isAdmin): ?>
      <?php if ($kandydaci): ?>
      <form method="post" class="row-form"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= $mid ?>">
        <select name="firma" required>
          <?php foreach ($kandydaci as $k): ?><option value="<?= (int) $k['id'] ?>"><?= h((string) $k['nom']) ?></option><?php endforeach; ?>
        </select>
        <button type="submit" name="przypisz" value="1">Przypisz klienta do marki</button></form>
      <p class="hint">Dostępni są klienci, którzy mają jeszcze własną, tymczasową markę. Ich media z poziomu marki stają się mediami klienta.</p>
      <?php else: ?><p class="hint">Żaden klient nie czeka na przypisanie.</p><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

  <div class="panel">
    <h2>Sklepy</h2>
    <?php if (!$sklepy): ?><p class="muted">Brak sklepów.</p><?php else: ?>
    <div class="tablewrap"><table class="rwd">
      <thead><tr><th>Sklep</th><th>Adres</th><th>Operator</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($sklepy as $s): ?>
      <tr>
        <td data-l="Sklep"><b><?= h((string) $s['nom']) ?></b></td>
        <td data-l="Adres"><?= h(trim($s['adresse'] . ' ' . $s['code_postal'] . ' ' . $s['ville'])) ?></td>
        <td data-l="Operator"><?= $s['exploitant_nom'] !== '' ? h((string) $s['exploitant_nom']) : '<span class="muted">brak</span>' ?></td>
        <td><?= $isAdmin ? '<a href="marki.php?id=' . $mid . '&amp;sklep=' . (int) $s['id'] . '#sklep">Edytuj</a>' : '' ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
    <?php if ($isAdmin): $e = $edytowany ?? []; ?>
    <details class="box" id="sklep"<?= $edytowany ? ' open' : '' ?>><summary><?= $edytowany ? 'Edycja sklepu' : 'Nowy sklep' ?></summary>
      <form method="post"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= $mid ?>">
        <input type="hidden" name="sklep_id" value="<?= (int) ($e['id'] ?? 0) ?>">
        <div class="row-form"><input type="text" name="nom" value="<?= h((string) ($e['nom'] ?? '')) ?>" placeholder="Nazwa" minlength="2" maxlength="200" required>
          <input type="text" name="adresse" value="<?= h((string) ($e['adresse'] ?? '')) ?>" placeholder="Adres" maxlength="300"></div>
        <div class="row-form"><input type="text" name="code_postal" value="<?= h((string) ($e['code_postal'] ?? '')) ?>" placeholder="Kod pocztowy" maxlength="20">
          <input type="text" name="ville" value="<?= h((string) ($e['ville'] ?? '')) ?>" placeholder="Miasto" maxlength="120">
          <input type="text" name="pays" value="<?= h((string) ($e['pays'] ?? 'FR')) ?>" placeholder="Kraj (2 litery)" maxlength="2" style="max-width:90px"></div>
        <div class="row-form"><input type="text" name="horaires" value="<?= h((string) ($e['horaires'] ?? '')) ?>" placeholder="Godziny otwarcia" maxlength="1000" style="max-width:520px"></div>
        <div class="row-form"><select name="firma_id"><option value="0">Brak operatora</option>
          <?php foreach ($klienci as $k): ?><option value="<?= (int) $k['id'] ?>"<?= (int) ($e['firma_id'] ?? 0) === (int) $k['id'] ? ' selected' : '' ?>><?= h((string) $k['nom']) ?></option><?php endforeach; ?>
        </select>
        <button type="submit" name="sklep_zapisz" value="1" class="primary">Zapisz sklep</button>
        <?php if ($edytowany): ?><a href="marki.php?id=<?= $mid ?>">Anuluj</a><?php endif; ?></div>
      </form></details>
    <?php endif; ?>
  </div>

  <?php if ($bezWlasciciela): ?>
  <div class="panel">
    <h2>Karta marki</h2>
    <p class="hint">Marka nie ma właściciela, więc kartę prowadzi konsola. Ton, słowa do unikania, hashtagi i przykłady trafiają do poleceń agentów.</p>
    <?php if ($isAdmin): ?>
    <form method="post"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= $mid ?>">
      <label class="field"><span>Ton</span><textarea name="ton" rows="2" maxlength="1000"><?= h($karta['ton']) ?></textarea></label>
      <label class="field"><span>Słowa do unikania</span><textarea name="mots_eviter" rows="2" maxlength="1000"><?= h($karta['mots_eviter']) ?></textarea></label>
      <label class="field"><span>Hashtagi</span><input type="text" name="hashtags" value="<?= h($karta['hashtags']) ?>" maxlength="500"></label>
      <label class="field"><span>Przykłady</span><textarea name="exemples" rows="4" maxlength="5000"><?= h($karta['exemples']) ?></textarea></label>
      <label class="field"><span>Kolory</span><textarea name="couleurs" rows="3" placeholder="#RRGGBB ; nazwa ; zastosowanie"><?= h($kolory) ?></textarea>
        <small class="hint">Jeden kolor w wierszu, do 12.</small></label>
      <label class="field"><span>Typografie</span><textarea name="typos" rows="3" placeholder="nazwa ; zastosowanie ; https://źródło"><?= h($typy) ?></textarea>
        <small class="hint">Jedna czcionka w wierszu, do 6. Źródło zaczyna się od https://.</small></label>
      <button type="submit" name="karta" value="1" class="primary">Zapisz kartę</button>
    </form>
    <?php else: ?>
    <p><?= h($karta['ton'] !== '' ? $karta['ton'] : 'Brak tonu.') ?></p>
    <?php endif; ?>
  </div>

  <div class="panel">
    <h2>Media marki</h2>
    <p class="muted">Plików na poziomie marki: <?= $nMarque ?>.</p>
    <?php if ($isAdmin): ?>
    <form method="post" enctype="multipart/form-data"><?= console_csrf_field() ?><input type="hidden" name="id" value="<?= $mid ?>">
      <div class="row-form">
        <select name="typ"><?php foreach (WSM_AI_MEDIA_TYPES as $k => $l): ?><option value="<?= h($k) ?>"<?= $k === 'logo' ? ' selected' : '' ?>><?= h(wsm_ai_t($l)) ?></option><?php endforeach; ?></select>
        <select name="rola"><option value="">Bez roli logo</option>
          <?php foreach (WSM_AI_LOGO_ROLES as $k => $l): ?><option value="<?= h($k) ?>"><?= h(wsm_ai_t($l)) ?></option><?php endforeach; ?></select>
        <input type="text" name="tytul" placeholder="Tytuł (puste = nazwa pliku)" maxlength="200">
        <input type="text" name="alt" placeholder="Opis alternatywny" maxlength="300"></div>
      <div class="row-form"><input type="file" name="plik" required>
        <button type="submit" name="plik_wyslij" value="1" class="primary">Wyślij plik</button></div>
    </form>
    <?php endif; ?>
  </div>
  <?php else: ?>
  <div class="panel"><p class="muted">Karta marki i jej media należą do właściciela (<?= h($wlasciciel) ?>). Konsola ich tu nie zmienia.</p></div>
  <?php endif; ?>

  <div class="panel">
    <h2>Dziennik marki</h2>
    <?php if (!$journal): ?><p class="muted">Brak wpisów.</p><?php endif; ?>
    <ul class="dziennik"><?php foreach ($journal as $j): ?>
      <li><time><?= h(agenci_data((string) $j['created_at'], true)) ?></time><b><?= h((string) $j['action']) ?></b>, <?= h((string) $j['detail']) ?> <small class="muted"><?= h((string) $j['acteur']) ?></small></li>
    <?php endforeach; ?></ul>
  </div>
<?php
endif;
console_foot();
