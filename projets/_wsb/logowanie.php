<?php
// logowanie.php — l'entrée des écrans internes d'un projet par la porte générale WSB
// (dostep_lib.php) : numéro de téléphone → code de 6 chiffres par SMS → session de 24 heures,
// puis l'écran demandé (?wroc=Poczta.dc.html ; par défaut le Back office). Aussi : « Wyloguj ».
//
// LES ADRESSES SIMPLES (Apache, serveur/wsm projet_brama) : https://olaflora.pl/admin — le panel :
// la connexion si besoin, sinon le Back office tout de suite — et https://olaflora.pl/logowanie.
// L'ancienne _wsb/logowanie.php répond toujours.
//
// LA MARQUE DU PROJET : son logo (app/marka.php) ; ses polices et ses couleurs, celles du
// design system du site (_ds/…/tokens), avec des valeurs de repli.
//
// Liste vide au siège (mot de passe du projet) : /admin mène au Back office (le navigateur
// demande le mot de passe) ; la page de connexion n'existe pas (404).
declare(strict_types=1);
require_once __DIR__ . '/dostep_lib.php';

$sciezka = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$baza = ds_baza($sciezka, '_wsb/');
$panel = strcasecmp(basename($sciezka), 'admin') === 0;      // olaflora.pl/admin
$ekran = $baza . rawurlencode('Back office.dc.html');

if (ds_cfg() === null) { http_response_code(404); exit; }
if (!ds_sms()) {
    if ($panel) { header('Location: ' . $ekran, true, 302); exit; }
    http_response_code(404);
    exit;
}

$wroc = (string) ($_POST['wroc'] ?? $_GET['wroc'] ?? '');
if (!preg_match(DS_EKRANY, $wroc)) $wroc = 'Back office.dc.html';
$cel = $baza . rawurlencode($wroc);

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');

session_name('wsb_logowanie');
session_set_cookie_params(['path' => $baza, 'secure' => ds_https(), 'httponly' => true, 'samesite' => 'Strict']);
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
    } elseif (!$post && ($panel || isset($_GET['wroc'])) && ds_zalogowany() !== null) {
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

// La marque : logo du projet (app/marka.php), polices et couleurs de son design system.
$site = dirname(__DIR__);
$marka = is_file(__DIR__ . '/app/marka.php') ? (include __DIR__ . '/app/marka.php') : [];
$marka = is_array($marka) ? $marka : [];
$url = static fn (string $p): string => $baza . implode('/', array_map('rawurlencode', explode('/', $p)));
$logo = (is_string($marka['logo'] ?? null) && !str_contains((string) $marka['logo'], '..') && is_file($site . '/' . $marka['logo']))
      ? $url((string) $marka['logo']) : '';
$podpis = trim((string) ($marka['podpis'] ?? ''));
$tokeny = [];
foreach (glob($site . '/_ds/*/tokens/colors.css') ?: [] as $f) {
    $d = '_ds/' . basename(dirname($f, 2)) . '/tokens/';
    foreach (['fonts.css', 'colors.css'] as $t) if (is_file($site . '/' . $d . $t)) $tokeny[] = $url($d . $t);
    break;
}
?><!doctype html>
<html lang="pl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $h($podpis !== '' ? $podpis : 'Logowanie') ?> · <?= $h($nazwa) ?></title>
<?php foreach ($tokeny as $t): ?><link rel="stylesheet" href="<?= $h($t) ?>">
<?php endforeach; ?>
<style>
  *{box-sizing:border-box}
  body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;
       background:var(--of-linen-100,#f4efe7);color:var(--of-umber-900,#2e2924);
       font:400 16px/1.6 var(--font-body,"Work Sans",system-ui,-apple-system,sans-serif);-webkit-font-smoothing:antialiased}
  main{width:100%;max-width:400px;background:var(--of-linen-50,#fbf8f3);border:1px solid var(--of-linen-300,#d8cdbd);padding:40px 32px 32px}
  .logo{display:block;width:min(240px,80%);height:auto;margin:0 auto 26px}
  .nad{margin:0;text-align:center;font:400 11px/1.4 var(--font-mono,"Space Mono",ui-monospace,monospace);letter-spacing:.14em;text-transform:uppercase;color:var(--of-umber-600,#6a6157)}
  h1{margin:6px 0 28px;text-align:center;font:500 28px/1.15 var(--font-display-of,"Poppins",system-ui,sans-serif);letter-spacing:-.01em}
  label{display:block;font:400 11px/1.4 var(--font-mono,"Space Mono",ui-monospace,monospace);letter-spacing:.14em;text-transform:uppercase;color:var(--of-umber-700,#4a423a);margin:0 0 8px}
  input{width:100%;padding:13px 14px;font:inherit;font-size:18px;color:inherit;background:#fff;border:1px solid var(--of-linen-400,#c9b99f);border-radius:0;-webkit-appearance:none}
  input:focus{outline:2px solid var(--pwl-olive-700,#465802);outline-offset:1px;border-color:var(--pwl-olive-700,#465802)}
  input.kod{font-size:26px;letter-spacing:.35em;text-align:center;font-family:var(--font-mono,"Space Mono",monospace)}
  button{width:100%;margin-top:18px;padding:14px;font:500 13px/1.2 var(--font-body,"Work Sans",sans-serif);letter-spacing:.16em;text-transform:uppercase;
         color:var(--of-linen-100,#f4efe7);background:var(--of-umber-900,#2e2924);border:1px solid var(--of-umber-900,#2e2924);cursor:pointer}
  button:hover{background:var(--pwl-olive-700,#465802);border-color:var(--pwl-olive-700,#465802)}
  button.drugi{margin-top:10px;color:inherit;background:transparent;border-color:var(--of-linen-400,#c9b99f)}
  button.drugi:hover{background:var(--of-linen-100,#f4efe7)}
  .info,.blad{margin:0 0 18px;padding:12px 14px;font-size:14px;line-height:1.5}
  .info{background:var(--pwl-sage-200,#f1f0e2);border-left:3px solid var(--pwl-olive-700,#465802)}
  .blad{background:var(--of-pink-200,#fceef2);border-left:3px solid var(--of-raspberry-700,#730216);color:var(--of-raspberry-700,#730216)}
  .ja{margin:0 0 6px;text-align:center}
  .stopka{margin:24px 0 0;text-align:center;font:400 11px/1.6 var(--font-mono,"Space Mono",monospace);letter-spacing:.06em;color:var(--of-umber-600,#6a6157)}
</style>
</head>
<body>
<main>
  <?php if ($logo !== ''): ?><img class="logo" src="<?= $h($logo) ?>" alt="<?= $h($nazwa) ?>"><?php endif; ?>
  <p class="nad"><?= $h($logo !== '' ? ($podpis !== '' ? $podpis : 'Panel') : $nazwa) ?></p>
  <h1><?= $zalogowany ? 'Zalogowano' : 'Logowanie' ?></h1>
  <?php if ($msg !== ''): ?><p class="info" role="status"><?= $h($msg) ?></p><?php endif; ?>
  <?php if ($err !== ''): ?><p class="blad" role="alert"><?= $h($err) ?></p><?php endif; ?>

  <?php if ($zalogowany): ?>
    <p class="ja"><?= $zalogowany['imie'] !== '' ? $h($zalogowany['imie']) . ' · ' : '' ?><?= $h(ds_tel_maska($zalogowany['tel'])) ?><br>sesja ważna 24 godziny od zalogowania</p>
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
