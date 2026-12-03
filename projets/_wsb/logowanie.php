<?php
// logowanie.php, l'entrée des écrans internes d'un projet par la porte générale WSB
// (dostep_lib.php) : numéro de téléphone → code de 6 chiffres par SMS → session de 24 heures,
// puis l'écran demandé (?wroc=Poczta.dc.html ; par défaut le Back office). Aussi : « Wyloguj ».
//
// LES ADRESSES SIMPLES (Apache, serveur/wsm projet_brama) : https://olaflora.pl/admin, le panel :
// la connexion si besoin, sinon le Back office tout de suite, et https://olaflora.pl/logowanie.
// L'ancienne _wsb/logowanie.php répond toujours.
//
// LA MARQUE DU PROJET : son logo (app/marka.php) ; ses polices et ses couleurs, celles du
// design system du site (_ds/…/tokens), avec des valeurs de repli, ou celles de app/marka.php
// ('kolory', 'logo_largeur' pour un logo carré). Sa langue ('langue' : pl par défaut, fr),
// celle aussi du SMS.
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

// Les textes de la page, dans la langue du projet.
$T = ds_jezyk() === 'fr' ? [
    'expire' => 'Le formulaire a expiré, rechargez la page.', 'sorti' => 'Vous êtes déconnecté.',
    'envoye' => 'Si ce numéro a un accès, nous venons d’envoyer un SMS avec un code de 6 chiffres (valable 5 minutes).',
    'tel' => 'Ce n’est pas un numéro de téléphone. Tapez-le avec l’indicatif du pays, par exemple +32 470 00 00 00.',
    'trop' => 'Trop d’essais. Réessayez dans un quart d’heure.', 'sms' => 'Le SMS n’a pas pu partir. Réessayez dans un instant.',
    'zly' => 'Ce code n’est pas le bon.', 'trop_kod' => 'Trop d’essais. Demandez un nouveau code dans un quart d’heure.',
    'blad' => 'Petit souci du serveur. Réessayez dans un instant.', 'stary' => 'Ce code a expiré, demandez-en un nouveau.',
    'titre' => 'Connexion', 'entre' => 'Connecté', 'sesja' => 'session valable 24 heures après la connexion',
    'ouvrir' => 'Ouvrir le Back office', 'sortir' => 'Se déconnecter', 'kod' => 'Code reçu par SMS',
    'kod_ok' => 'Se connecter pour 24 heures', 'autre' => 'Autre numéro ou nouveau code', 'numer' => 'Numéro de téléphone',
    'ph' => '+32 470 00 00 00', 'wyslij' => 'Recevoir le code par SMS', 'pied' => 'Accès réservé aux numéros autorisés · session de 24 h',
] : [
    'expire' => 'Formularz wygasł, odśwież stronę.', 'sorti' => 'Wylogowano.',
    'envoye' => 'Jeśli ten numer ma dostęp, wysłaliśmy SMS z 6-cyfrowym kodem (ważny 5 minut).',
    'tel' => 'To nie wygląda na numer telefonu. Wpisz go z numerem kierunkowym, np. +48 600 000 000.',
    'trop' => 'Za dużo prób. Spróbuj ponownie za kwadrans.', 'sms' => 'Nie udało się wysłać SMS-a. Spróbuj ponownie za chwilę.',
    'zly' => 'Kod jest nieprawidłowy.', 'trop_kod' => 'Za dużo prób. Poproś o nowy kod za kwadrans.',
    'blad' => 'Chwilowy problem z serwerem. Spróbuj ponownie za chwilę.', 'stary' => 'Kod wygasł, poproś o nowy.',
    'titre' => 'Logowanie', 'entre' => 'Zalogowano', 'sesja' => 'sesja ważna 24 godziny od zalogowania',
    'ouvrir' => 'Otwórz panel', 'sortir' => 'Wyloguj', 'kod' => 'Kod z SMS-a',
    'kod_ok' => 'Zaloguj na 24 godziny', 'autre' => 'Inny numer / nowy kod', 'numer' => 'Numer telefonu',
    'ph' => '+48 600 000 000', 'wyslij' => 'Wyślij kod SMS', 'pied' => 'Dostęp tylko dla uprawnionych numerów · sesja 24 h',
];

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
    exit($T['expire']);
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
        $msg = $T['sorti'];
    } elseif ($krok === 'zmien') {
        unset($_SESSION['ds_etap']); $etap = null;
    } elseif ($krok === 'tel') {
        $tel = (string) ($_POST['tel'] ?? '');
        $r = ds_wyslij_kod($tel, (string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($r === 'ok') {
            $etap = $_SESSION['ds_etap'] = ['tel' => ds_tel($tel), 'do' => time() + DS_KOD_SEKUNDY];
            $msg = $T['envoye'];
        } elseif ($r === 'tel') $err = $T['tel'];
        elseif ($r === 'limit') $err = $T['trop'];
        else $err = $T['sms'];
    } elseif ($krok === 'kod' && $etap) {
        $r = ds_sprawdz_kod((string) $etap['tel'], (string) ($_POST['kod'] ?? ''));
        if ($r === 'ok') {
            unset($_SESSION['ds_etap']);
            session_regenerate_id(true);
            header('Location: ' . $cel, true, 303);
            exit;
        }
        if ($r === 'zly') $err = $T['zly'];
        else {
            unset($_SESSION['ds_etap']); $etap = null;
            $err = match ($r) {
                'limit' => $T['trop_kod'],
                'blad'  => $T['blad'],
                default => $T['stary'],
            };
        }
    } elseif (!$post && ($panel || isset($_GET['wroc'])) && ds_zalogowany() !== null) {
        // Déjà entré (24 h) : droit à l'écran demandé.
        header('Location: ' . $cel, true, 303);
        exit;
    }
} catch (Throwable $e) {
    error_log('wsb dostep : ' . $e->getMessage());
    $err = $T['blad'];
}

$zalogowany = ds_zalogowany();
$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$nazwa = ds_nazwa();

// La marque : logo du projet (app/marka.php), polices et couleurs de son design system.
$site = dirname(__DIR__);
$marka = ds_marka();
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
// Les couleurs données par app/marka.php ('kolory'), à la place de celles du design system.
$kolory = '';
$zmienne = ['tlo' => ['--of-linen-100'], 'karta' => ['--of-linen-50'], 'tekst' => ['--of-umber-900'], 'doux' => ['--of-umber-600', '--of-umber-700'],
            'bord' => ['--of-linen-300', '--of-linen-400'], 'action' => ['--pwl-olive-700'], 'info' => ['--pwl-sage-200'],
            'police' => ['--font-body', '--font-display-of', '--font-mono']];
foreach ((array) ($marka['kolory'] ?? []) as $k => $v) {
    if (!isset($zmienne[$k]) || !is_string($v) || !preg_match('/^[#\w\s,.()"%-]{1,200}$/', $v)) continue;
    foreach ($zmienne[$k] as $z) $kolory .= $z . ':' . $v . ';';
}
?><!doctype html>
<html lang="<?= ds_jezyk() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $h($podpis !== '' ? $podpis : $T['titre']) ?> · <?= $h($nazwa) ?></title>
<?php foreach ($tokeny as $t): ?><link rel="stylesheet" href="<?= $h($t) ?>">
<?php endforeach; ?>
<style>
  <?php if ($kolory !== ''): ?>:root{<?= $kolory ?>}<?php endif; ?>
  <?php $lw = (int) ($marka['logo_largeur'] ?? 0); if ($lw >= 32 && $lw <= 240): ?>.logo{width:<?= $lw ?>px!important;margin-bottom:18px!important}<?php endif; ?>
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
  <h1><?= $zalogowany ? $T['entre'] : $T['titre'] ?></h1>
  <?php if ($msg !== ''): ?><p class="info" role="status"><?= $h($msg) ?></p><?php endif; ?>
  <?php if ($err !== ''): ?><p class="blad" role="alert"><?= $h($err) ?></p><?php endif; ?>

  <?php if ($zalogowany): ?>
    <p class="ja"><?= $zalogowany['imie'] !== '' ? $h($zalogowany['imie']) . ' · ' : '' ?><?= $h(ds_tel_maska($zalogowany['tel'])) ?><br><?= $h($T['sesja']) ?></p>
    <form method="get" action="<?= $h($cel) ?>"><button type="submit"><?= $h($T['ouvrir']) ?></button></form>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="wroc" value="<?= $h($wroc) ?>">
      <button class="drugi" name="krok" value="wyloguj"><?= $h($T['sortir']) ?></button>
    </form>
  <?php elseif ($etap): ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="wroc" value="<?= $h($wroc) ?>">
      <label for="kod"><?= $h($T['kod']) ?> · <?= $h(ds_tel_maska((string) $etap['tel'])) ?></label>
      <input class="kod" id="kod" name="kod" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required autofocus placeholder="••••••">
      <button name="krok" value="kod"><?= $h($T['kod_ok']) ?></button>
    </form>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="wroc" value="<?= $h($wroc) ?>">
      <button class="drugi" name="krok" value="zmien"><?= $h($T['autre']) ?></button>
    </form>
  <?php else: ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="wroc" value="<?= $h($wroc) ?>">
      <label for="tel"><?= $h($T['numer']) ?></label>
      <input id="tel" name="tel" type="tel" inputmode="tel" autocomplete="tel" required autofocus placeholder="<?= $h($T['ph']) ?>">
      <button name="krok" value="tel"><?= $h($T['wyslij']) ?></button>
    </form>
  <?php endif; ?>
  <p class="stopka"><?= $h($T['pied']) ?></p>
</main>
</body>
</html>
