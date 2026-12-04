<?php
// ============================================================================
//  emaile.php, Agenci AI → E-maile Trooper.
//
//  Les 13 e-mails de Trooper : la console règle le sujet et le corps de chacun,
//  par langue (fr pl en nl), voit l'aperçu aux couleurs d'une marque d'exemple,
//  et rend le texte d'origine d'un clic. Les modèles sont globaux (pas par client).
//  Seul l'administrateur écrit ; les autres voient. L'aperçu montre ce qui est
//  ENREGISTRÉ (jamais le champ en cours de saisie), dans un iframe sandbox.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/console.php';
[$pdo, $me, $isAdmin] = console_boot();
$API = console_api_dir();
require_once $API . '/agenci.php';
require_once __DIR__ . '/agenci_wspolne.php';
agenci_wymagaj($pdo, $me, 'E-maile Trooper');
wsm_ai_langue('pl');   // les messages de la bibliothèque, dans la langue de la console

$kto = (string) ($me['email'] ?? $me['nom'] ?? 'konsola');
$typy = wsm_ai_emails_types();
$jezyki = WSM_AI_LANGUES;
$flash = ''; $kind = 'ok';

$pole = fn(string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
$typ = (string) ($_GET['typ'] ?? $pole('typ'));
$jezyk = (string) ($_GET['jezyk'] ?? $pole('jezyk'));
if (!isset($typy[$typ])) $typ = '';
if (!isset($jezyki[$jezyk])) $jezyk = 'pl';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!console_csrf_ok()) { http_response_code(400); exit('Bad request.'); }
    if (!$isAdmin) { $flash = 'Tylko podgląd, brak uprawnień do zmian.'; $kind = 'err'; }
    elseif ($typ === '') { $flash = 'Nieznany typ e-maila.'; $kind = 'err'; }
    elseif (isset($_POST['zapisz'])) {
        [$ok, $flash] = wsm_ai_email_modele_enregistrer($pdo, $typ, $jezyk, $pole('sujet'), $pole('tresc'), $kto);
        $kind = $ok ? 'ok' : 'err';
        // Un refus garde le texte tapé : on ne le perd pas.
        $wpisane = $ok ? null : ['sujet' => $pole('sujet'), 'corps' => $pole('tresc')];
    } elseif (isset($_POST['przywroc'])) {
        wsm_ai_email_modele_effacer($pdo, $typ, $jezyk, $kto);
        $flash = 'Przywrócono domyślny tekst.'; $kind = 'ok';
    }
}

/** Des valeurs d'exemple plausibles par nom de variable. */
const EMAILE_PRZYKLAD = [
    'lien' => 'https://trooper.example/l/abc', 'entreprise' => 'Przykładowa firma', 'agent' => 'Asystent', 'qui' => 'Anna Nowak',
    'marque' => 'Przykładowa marka', 'salutation' => 'Dzień dobry Anno,', 'message' => 'Twoi agenci zostali skonfigurowani i czekają na Ciebie.',
    'seuil' => '80', 'detail' => 'Agent zużył 80 % miesięcznego budżetu.', 'date' => '31.12.2026', 'jours' => '3',
    'raison' => 'karta odrzucona', 'solde' => '12,50',
];
$przyklad = fn(string $v): string => EMAILE_PRZYKLAD[$v] ?? ('[' . $v . ']');
$podstaw = function (string $tekst, array $vars) use ($przyklad): string {
    $map = [];
    foreach ($vars as $v) $map['{' . $v . '}'] = $przyklad($v);
    return $map ? strtr($tekst, $map) : $tekst;
};

console_head($typ !== '' ? (string) $typy[$typ]['libelle'] : 'E-maile Trooper', $me, AGENCI_CSS . <<<'CSS'
  .emaile-edycja { display: grid; grid-template-columns: minmax(0, 1fr); gap: 20px; max-width: 760px; }
  .emaile-zmienne { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 14px; padding: 0; list-style: none; }
  .emaile-zmienne code { font-size: 12.5px; padding: 2px 8px; border: 1px solid var(--border-subtle); border-radius: 6px; }
  .emaile-zmienne .req code { font-weight: 700; }
  .emaile-podglad { width: 100%; height: 720px; border: 1px solid var(--border-subtle); border-radius: 10px; background: #fff; }
  .emaile-jezyki { display: flex; gap: 8px; flex-wrap: wrap; margin: 0 0 16px; }
  .emaile-jezyki a { padding: 4px 12px; border: 1px solid var(--border-subtle); border-radius: 999px; text-decoration: none; font-size: 13.5px; }
  .emaile-jezyki a.on { font-weight: 700; border-color: currentColor; }
  .emaile-akcje { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
  .emaile-edycja textarea { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 13.5px; }
CSS, '');
console_flash($flash, $kind);

if ($typ === ''):
    console_crumbs(['Pulpit' => 'pulpit.php', 'E-maile Trooper' => null]);
?>
  <p class="hint">Trooper wysyła 13 rodzajów e-maili. Dla każdego rodzaju i języka można zmienić temat i treść; bez zmiany wychodzi tekst domyślny. Zmiany dotyczą wszystkich klientów.</p>
  <div class="panel">
    <div class="tablewrap"><table class="rwd">
      <thead><tr><th>E-mail</th><?php foreach ($jezyki as $kod => $nazwa): ?><th><?= h($nazwa) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
      <?php foreach ($typy as $kod => $d): ?>
      <tr>
        <td data-l="E-mail"><b><?= h((string) $d['libelle']) ?></b></td>
        <?php foreach ($jezyki as $lk => $nazwa):
            $perso = wsm_ai_email_modele($pdo, $kod, $lk)['perso']; ?>
        <td data-l="<?= h($nazwa) ?>"><a href="emaile.php?typ=<?= h($kod) ?>&amp;jezyk=<?= h($lk) ?>"><?= $perso ? agenci_st('zmieniony', 'warn') : agenci_st('domyślny') ?></a></td>
        <?php endforeach; ?>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
<?php
else:
    $d = $typy[$typ];
    console_crumbs(['Pulpit' => 'pulpit.php', 'E-maile Trooper' => 'emaile.php', (string) $d['libelle'] => null]);
    $mod = wsm_ai_email_modele($pdo, $typ, $jezyk);
    $sujet = $wpisane['sujet'] ?? $mod['sujet'];
    $corps = $wpisane['corps'] ?? $mod['corps'];

    // L'aperçu : le texte ENREGISTRÉ, les variables remplacées (strtr, comme l'e-mail réel), aux couleurs de Trooper.
    $hab = wsm_ai_email_habillage($pdo, $typ, []);
    $hab['nom'] = 'Przykładowa marka';
    $hab['pied'] = 'Przykładowa firma';
    if ($d['troop']) {
        try {
            $firmy = $pdo->query("SELECT * FROM wsm_ai_firmy WHERE donnees <> 'supprimees' ORDER BY id LIMIT 1")->fetch() ?: null;
            $poste = $firmy ? (wsm_ai_postes($pdo, (int) $firmy['id'])[0] ?? null) : null;
            if ($poste) {
                $hab['troop'] = wsm_ai_email_troop_fichier(wsm_ai_illustration($poste, 1));
                $hab['agent'] = trim((string) ($poste['agent']['nom'] ?? ''));
            }
        } catch (Throwable $e) { /* sans poste d'exemple : le Troop par défaut de l'habillage */ }
    }
    $tousVars = array_values(array_unique(array_merge($d['vars_sujet'], $d['vars_corps'])));
    $zapisany = $mod;
    $tekstSujet = $podstaw((string) $zapisany['sujet'], $d['vars_sujet']);
    $tekstCorps = $podstaw((string) $zapisany['corps'], $d['vars_corps']);
    $przycisk = $d['bouton'] !== null ? $przyklad((string) $d['bouton']) : null;
    $html = wsm_ai_dans_langue($jezyk, fn() => wsm_ai_email_html($hab, $tekstSujet, $tekstCorps, $przycisk, true));
?>
  <p class="hint"><a href="emaile.php">&larr; Wszystkie e-maile</a></p>
  <div class="emaile-jezyki">
    <?php foreach ($jezyki as $lk => $nazwa): ?>
    <a href="emaile.php?typ=<?= h($typ) ?>&amp;jezyk=<?= h($lk) ?>"<?= $lk === $jezyk ? ' class="on"' : '' ?>><?= h($nazwa) ?></a>
    <?php endforeach; ?>
  </div>
  <div class="emaile-edycja">
    <div class="panel">
      <h2><?= h((string) $d['libelle']) ?> <?= $mod['perso'] ? agenci_st('zmieniony', 'warn') : agenci_st('domyślny') ?></h2>
      <p class="hint">Zmienne wpisuj dokładnie tak, w nawiasach klamrowych (wielkość liter ma znaczenie). Pogrubione są obowiązkowe w treści.</p>
      <ul class="emaile-zmienne">
        <?php foreach ($tousVars as $v): $req = in_array($v, $d['requis'], true); ?>
        <li<?= $req ? ' class="req"' : '' ?>><code>{<?= h($v) ?>}</code><?= $req ? ' <small class="muted">wymagana</small>' : '' ?></li>
        <?php endforeach; ?>
      </ul>
      <p class="hint">Zmienne w temacie: <?= $d['vars_sujet'] ? h(implode(', ', array_map(fn($v) => '{' . $v . '}', $d['vars_sujet']))) : 'brak' ?>.</p>
      <form method="post"><?= console_csrf_field() ?>
        <input type="hidden" name="typ" value="<?= h($typ) ?>"><input type="hidden" name="jezyk" value="<?= h($jezyk) ?>">
        <label class="field"><span>Temat</span><input type="text" name="sujet" value="<?= h($sujet) ?>" maxlength="<?= WSM_AI_EMAIL_SUJET_MAX ?>"<?= $isAdmin ? '' : ' readonly' ?>></label>
        <label class="field"><span>Treść</span><textarea name="tresc" rows="16" maxlength="<?= WSM_AI_EMAIL_CORPS_MAX ?>"<?= $isAdmin ? '' : ' readonly' ?>><?= h($corps) ?></textarea></label>
        <?php if ($isAdmin): ?>
        <div class="emaile-akcje">
          <button type="submit" name="zapisz" value="1" class="primary">Zapisz</button>
          <?php if ($mod['perso']): ?><button type="submit" name="przywroc" value="1" onclick="return confirm('Przywrócić domyślny tekst tego e-maila w tym języku?')">Przywróć domyślny</button><?php endif; ?>
        </div>
        <?php else: ?><p class="muted">Tylko podgląd, brak uprawnień do zmian.</p><?php endif; ?>
      </form>
    </div>
    <div class="panel">
      <h2>Podgląd</h2>
      <p class="hint">Zapisany tekst, z przykładowymi wartościami zmiennych i przykładową marką w kolorach Trooper. Po zmianie kliknij Zapisz, aby odświeżyć podgląd.</p>
      <p><b><?= h($tekstSujet) ?></b></p>
      <iframe sandbox class="emaile-podglad" title="Podgląd e-maila" srcdoc="<?= h($html) ?>"></iframe>
    </div>
  </div>
<?php
endif;
console_foot();
