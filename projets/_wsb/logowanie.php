<?php
// logowanie.php — l'entrée des écrans internes d'un projet par la porte générale WSB
// (dostep_lib.php) : numéro de téléphone → code de 6 chiffres par SMS → session de 24 heures,
// puis retour à l'écran demandé (?wroc=Back office.dc.html). Aussi : « Wyloguj ».
// Liste vide au siège (mot de passe du projet) : 404.
declare(strict_types=1);
require_once __DIR__ . '/dostep_lib.php';

if (ds_cfg() === null || !ds_sms()) { http_response_code(404); exit; }

$sciezka = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$baza = ds_baza($sciezka, '_wsb/');
$wroc = (string) ($_POST['wroc'] ?? $_GET['wroc'] ?? '');
if (!preg_match(DS_EKRANY, $wroc)) $wroc = 'Back office.dc.html';
$cel = $baza . rawurlencode($wroc);

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');

session_name('wsb_logowanie');
session_set_cookie_params(['path' => $baza . '_wsb/', 'secure' => ds_https(), 'httponly' => true, 'samesite' => 'Strict']);
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$csrf = (string) $_SESSION['csrf'];

$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if ($post && !hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
    http_response_code(400);
    exit('Formularz wygasł — odśwież stronę.');
}
$krok = $post ? (string) ($_POST['krok'] ?? '') : '';
$msg = ''; $err = '';

// L'étape 2 vaut 5 minutes, comme le code.
$etap = $_SESSION['ds_etap'] ?? null;
if (!is_array($etap) || (int) ($etap['do'] ?? 0) < time()) { unset($_SESSION['ds_etap']); $etap = null; }

try {
    if ($krok === 'wyloguj') {
        ds_sesja_zamknij();
        unset($_SESSION['ds_etap']); $etap = null;
        $msg = 'Wylogowano.';
    } elseif ($krok === 'zmien') {
        unset($_SESSION['ds_etap']); $etap = null;
    } elseif ($krok === 'tel') {
        $tel = (string) ($_POST['tel'] ?? '');
        $r = ds_wyslij_kod($tel, (string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($r === 'ok') {
            $etap = $_SESSION['ds_etap'] = ['tel' => ds_tel($tel), 'do' => time() + DS_KOD_SEKUNDY];
            $msg = 'Jeśli ten numer ma dostęp, wysłaliśmy SMS z 6-cyfrowym kodem (ważny 5 minut).';
        } elseif ($r === 'tel') $err = 'To nie wygląda na numer telefonu. Wpisz go z numerem kierunkowym, np. +48 600 000 000.';
        elseif ($r === 'limit') $err = 'Za dużo prób. Spróbuj ponownie za kwadrans.';
        else $err = 'Nie udało się wysłać SMS-a. Spróbuj ponownie za chwilę.';
    } elseif ($krok === 'kod' && $etap) {
        $r = ds_sprawdz_kod((string) $etap['tel'], (string) ($_POST['kod'] ?? ''));
        if ($r === 'ok') {
            unset($_SESSION['ds_etap']);
            session_regenerate_id(true);
            header('Location: ' . $cel, true, 303);
            exit;
        }
        if ($r === 'zly') $err = 'Kod jest nieprawidłowy.';
        else {
            unset($_SESSION['ds_etap']); $etap = null;
            $err = match ($r) {
                'limit' => 'Za dużo prób. Poproś o nowy kod za kwadrans.',
                'blad'  => 'Chwilowy problem z serwerem. Spróbuj ponownie za chwilę.',
                default => 'Kod wygasł — poproś o nowy.',
            };
        }
    } elseif (!$post && ds_zalogowany() !== null && isset($_GET['wroc'])) {
        // Déjà entré (24 h) : droit à l'écran demandé.
        header('Location: ' . $cel, true, 303);
        exit;
    }
} catch (Throwable $e) {
    error_log('wsb dostep : ' . $e->getMessage());
    $err = 'Chwilowy problem z serwerem. Spróbuj ponownie za chwilę.';
}

$zalogowany = ds_zalogowany();
$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$nazwa = ds_nazwa();
?><!doctype html>
<html lang="pl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Logowanie · <?= $h($nazwa) ?></title>
<style>
  *{box-sizing:border-box}
  body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;
       background:#f4efe7;color:#2e2924;font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif}
  main{width:100%;max-width:380px;background:#fbf8f3;border:1px solid #d8cdbd;padding:36px 30px 30px}
  .nad{margin:0;font-size:12px;letter-spacing:.18em;text-transform:uppercase;color:#8a7a64}
  h1{margin:6px 0 24px;font-weight:300;font-size:30px;line-height:1.15}
  label{display:block;font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:#5c5248;margin:0 0 8px}
  input{width:100%;padding:13px 14px;font:inherit;font-size:18px;color:#2e2924;background:#fff;border:1px solid #c9b99f;border-radius:0;-webkit-appearance:none}
  input:focus{outline:2px solid #465802;outline-offset:1px;border-color:#465802}
  input.kod{font-size:26px;letter-spacing:.35em;text-align:center}
  button{width:100%;margin-top:18px;padding:14px;font:inherit;font-size:13px;letter-spacing:.18em;text-transform:uppercase;
         color:#f4efe7;background:#2e2924;border:1px solid #2e2924;cursor:pointer}
  button.drugi{margin-top:10px;color:#2e2924;background:transparent}
  .info,.blad{margin:0 0 18px;padding:12px 14px;font-size:14px}
  .info{background:#eef0e3;border-left:3px solid #465802}
  .blad{background:#f6e6e1;border-left:3px solid #a3412b}
  .stopka{margin:22px 0 0;font-size:12px;color:#8a7a64;text-align:center}
</style>
</head>
<body>
<main>
  <p class="nad"><?= $h($nazwa) ?></p>
  <h1><?= $zalogowany ? 'Zalogowano' : 'Logowanie' ?></h1>
  <?php if ($msg !== ''): ?><p class="info"><?= $h($msg) ?></p><?php endif; ?>
  <?php if ($err !== ''): ?><p class="blad" role="alert"><?= $h($err) ?></p><?php endif; ?>

  <?php if ($zalogowany): ?>
    <p><?= $zalogowany['imie'] !== '' ? $h($zalogowany['imie']) . ' · ' : '' ?>numer <?= $h(ds_tel_maska($zalogowany['tel'])) ?> · sesja ważna 24 godziny od zalogowania.</p>
    <form method="get" action="<?= $h($cel) ?>"><button type="submit">Otwórz panel</button></form>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="wroc" value="<?= $h($wroc) ?>">
      <button class="drugi" name="krok" value="wyloguj">Wyloguj</button>
    </form>
  <?php elseif ($etap): ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="wroc" value="<?= $h($wroc) ?>">
      <label for="kod">Kod z SMS-a · <?= $h(ds_tel_maska((string) $etap['tel'])) ?></label>
      <input class="kod" id="kod" name="kod" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required autofocus placeholder="••••••">
      <button name="krok" value="kod">Zaloguj na 24 godziny</button>
    </form>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="wroc" value="<?= $h($wroc) ?>">
      <button class="drugi" name="krok" value="zmien">Inny numer / nowy kod</button>
    </form>
  <?php else: ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="wroc" value="<?= $h($wroc) ?>">
      <label for="tel">Numer telefonu</label>
      <input id="tel" name="tel" type="tel" inputmode="tel" autocomplete="tel" required autofocus placeholder="+48 600 000 000">
      <button name="krok" value="tel">Wyślij kod SMS</button>
    </form>
  <?php endif; ?>
  <p class="stopka">Dostęp tylko dla uprawnionych numerów · sesja 24 h</p>
</main>
</body>
</html>
