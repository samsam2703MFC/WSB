<?php
// ============================================================================
//  siege/ — le superadmin BuddyCorp. UN site, à part des boutiques
//  (admin.<domaine>), le seul qui détienne la clé maîtresse de la table
//  centrale : il lit et écrit les clés d'intégration de TOUTES les boutiques,
//  et décide pour chacune (php-api/siec.php) si elle est branchée et quelles
//  fonctions de la console elle a.
//
//  Sur le site d'une boutique, cette page n'existe pas (404) : sa
//  configuration n'a ni clé maîtresse ni liste de téléphones.
//
//    ?            entrée : téléphone + code du jour, puis code SMS → 12 h
//    ?p=przeglad  le mois : ce qui demande une action, l'argent, chaque boutique
//    ?p=sklepy    le réseau : état (branchée ?), avancement de Start sklepu, en préparation
//    ?p=sklep     UNE boutique : interrupteur, fonctions, Start sklepu, chiffres, clés, journal
//    ?p=nowy      l'assistant « Nowy sklep » : de l'idée à la boutique ouverte, étape par étape
//    ?p=klucze    les clés d'une boutique (lecture : état ; écriture : nouvelle valeur)
//    ?p=logowanie les comptes SMS des consoles, le compte SMSAPI de WSB
//    ?p=projekty  les projets du serveur hors boutiques
//    ?p=dziennik  qui a changé quoi (des noms de clés, jamais une valeur)
//    ?p=wyloguj   fin de session
//
//  Habillage (client, 28 nov. 2026 : « plus léger, plus style Apple ») :
//  siege.css — clair, aéré, listes groupées, la prune TF Buddy pour l'action.
// ============================================================================
declare(strict_types=1);

$API = is_dir(__DIR__ . '/../backoffice/api') ? __DIR__ . '/../backoffice/api' : __DIR__ . '/../backoffice/php-api';
require_once $API . '/db.php';
require_once $API . '/settings.php';
require_once $API . '/siege_auth.php';
require_once $API . '/siege_dane.php';
require_once $API . '/logowanie_wsb.php';
require_once $API . '/siec.php';
require_once $API . '/motyw.php';

if (!wsb_siege_actif()) { http_response_code(404); exit; }
wsb_motyw_z_adresu();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
// « Konsola ↗ » poste ici puis redirige vers le domaine de la boutique :
// form-action doit l'accepter (https:).
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self' https: http:; frame-ancestors 'none'; base-uri 'none'");
header('X-Robots-Tag: noindex, nofollow');

$pdo = wsb_pdo();
if (!$pdo) { http_response_code(503); exit('Centrala niedostępna.'); }
wsb_schema($pdo);

session_name('wsb_etap');
session_set_cookie_params(['path' => '/', 'secure' => wsb_https(), 'httponly' => true, 'samesite' => 'Strict']);
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
$csrf = $_SESSION['csrf'];
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Formularz wygasł — odśwież stronę.'); }

$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$p = (string) ($_GET['p'] ?? '');
$kto = wsb_sesja($pdo);
$msg = ''; $err = '';

// ---- Petits rendus partagés -------------------------------------------------
/** Un pictogramme au trait (SVG, couleur du texte). */
function ikona(string $n): string {
    $d = [
        'przeglad' => '<rect x="3" y="3" width="7" height="9" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/><rect x="3" y="16" width="7" height="5" rx="2"/>',
        'klucze'   => '<circle cx="8" cy="15" r="4"/><path d="M10.8 12.2 20 3m-4 4 3 3m-6 0 2 2"/>',
        'sklepy'   => '<path d="M4 9h16l-1.2-4.2A1 1 0 0 0 17.8 4H6.2a1 1 0 0 0-1 .8z"/><path d="M5 9v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9"/><path d="M10 20v-5h4v5"/>',
        'dziennik' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'projekty' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'logowanie'=> '<rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="M10.5 18.5h3"/><path d="M9.5 9.5h5M9.5 12.5h5"/>',
        'wyjscie'  => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 16l-4-4 4-4M6 12h10"/>',
        'strzalka' => '<path d="M7 17 17 7M9 7h8v8"/>',
        'ok'       => '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.6 2.5L16 9.5"/>',
        'blad'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/>',
        'szewron'  => '<path d="m9 6 6 6-6 6"/>',
        'wstecz'   => '<path d="m15 5-7 7 7 7"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'wiecej'   => '<circle cx="5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="19" cy="12" r="1.3"/>',
        'zebatka'  => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'kopiuj'   => '<rect x="9" y="9" width="11" height="11" rx="2.5"/><path d="M5 15V6a2 2 0 0 1 2-2h8"/>',
        'zasilanie'=> '<path d="M12 3v8"/><path d="M6.4 6.6a8 8 0 1 0 11.2 0"/>',
    ][$n] ?? '';
    return '<svg class="ik" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

/** Un message en bandeau (succès ou erreur). */
function bandeau(string $ok, string $blad): string {
    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $o = '';
    if ($ok !== '')   $o .= '<div class="baner ok" role="status">' . ikona('ok') . '<span>' . $h($ok) . '</span></div>';
    if ($blad !== '') $o .= '<div class="baner blad" role="alert">' . ikona('blad') . '<span>' . $h($blad) . '</span></div>';
    return $o;
}

/** Les initiales d'un nom, pour la pastille d'une boutique. */
function inicjaly(string $s): string {
    $w = preg_split('/[\s\-_.]+/u', trim($s), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
    $i = mb_strtoupper(mb_substr($w[0], 0, 1) . (isset($w[1]) ? mb_substr($w[1], 0, 1) : mb_substr($w[0], 1, 1)));
    return $i !== '' ? $i : '?';
}

/**
 * La règle de Start sklepu, en une ligne de segments : un par étape qui
 * compte (ni optionnelle, ni coupée), vert si faite, prune pour la suivante.
 */
function linijka(?array $st): string {
    if (!$st || empty($st['ok'])) return '';
    $o = '<span class="linijka" role="img" aria-label="Start sklepu: ' . (int) $st['fait'] . ' z ' . (int) $st['razem'] . '">';
    foreach ((array) $st['etapy'] as $e) {
        if (!empty($e['opcja']) || !empty($e['off'])) continue;
        $c = $e['fait'] ? 'tak' : (($e['k'] ?? '') === ($st['nastepny'] ?? null) ? 'teraz' : '');
        $o .= '<i class="' . $c . '" title="' . htmlspecialchars((string) $e['tytul'], ENT_QUOTES, 'UTF-8') . '"></i>';
    }
    return $o . '</span>';
}

/** L'interrupteur « sklep włączony » : un vrai formulaire, sans script. */
function przelacznik(array $s, string $csrf, string $wroc): string {
    $h = fn($x) => htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8');
    $on = $s['siec']['wylaczony'] === null;
    $etyk = $on ? 'Wyłącz sklep ' . $s['nazwa'] : 'Włącz sklep ' . $s['nazwa'];
    // Éteindre passe par une confirmation (la page du magasin) ; rallumer est immédiat.
    if ($on) {
        return '<a class="przelacznik" role="switch" aria-checked="true" aria-label="' . $h($etyk) . '" title="' . $h($etyk) . '"'
             . ' href="?p=sklep&amp;b=' . $h($s['slug']) . '&amp;wylacz=1#stan"><i></i></a>';
    }
    return '<form method="post" action="?p=sklep&amp;b=' . $h($s['slug']) . '" class="przelacznik-f">'
         . '<input type="hidden" name="csrf" value="' . $h($csrf) . '"><input type="hidden" name="a" value="wlacz">'
         . '<input type="hidden" name="wroc" value="' . $h($wroc) . '">'
         . '<button class="przelacznik" role="switch" aria-checked="false" aria-label="' . $h($etyk) . '" title="' . $h($etyk) . '"><i></i></button></form>';
}

/** L'état d'une boutique en une pastille. */
function pastylka(array $s): string {
    [$c, $t] = match ($s['stan']) {
        'wylaczony' => ['wyl', 'Wyłączony'],
        'blad'      => ['blad', 'Baza niedostępna'],
        'nowy'      => ['nowy', 'Do utworzenia'],
        'otwarty'   => ['tak', 'Sprzedaje'],
        default     => ['prz', 'W przygotowaniu'],
    };
    return '<span class="pastylka ' . $c . '"><i></i>' . $t . '</span>';
}

$zl0 = fn(int $g) => number_format($g / 100, 0, ',', ' ') . ' zł';
$zl  = fn(int $g) => number_format($g / 100, 2, ',', ' ') . ' zł';

// ---- Entrée ------------------------------------------------------------------
if ($kto === null) {
    $etap2 = is_array($_SESSION['wsb_etap'] ?? null) && ($_SESSION['wsb_etap']['do'] ?? 0) > time();
    if ($post && ($_POST['a'] ?? '') === 'etap1') {
        $r = wsb_etap1($pdo, (string) ($_POST['tel'] ?? ''), (string) ($_POST['kod'] ?? ''), $ip);
        if ($r === 'ok') { $etap2 = true; $msg = 'Jeśli numer jest uprawniony, wysłaliśmy SMS z kodem (ważny 3 minuty).'; }
        elseif ($r === 'kod') $err = 'Kod dnia jest nieprawidłowy.';
        elseif ($r === 'limit') $err = 'Zbyt wiele prób. Spróbuj ponownie za 15 minut.';
        else $err = 'Nie udało się wysłać SMS-a. Sprawdź konfigurację SMSAPI siedziby.';
        // Numéro hors liste : on montre l'étape 2 quand même (rien ne trahit la liste).
        if ($r === 'ok' && !isset($_SESSION['wsb_etap'])) $_SESSION['wsb_etap'] = ['tel' => '', 'do' => time() + WSB_ETAP_SEKUNDY];
    } elseif ($post && ($_POST['a'] ?? '') === 'etap2') {
        $r = (($_SESSION['wsb_etap']['tel'] ?? '') === '') ? 'zly' : wsb_etap2($pdo, (string) ($_POST['sms'] ?? ''), $ip);
        if ($r === 'ok') { header('Location: ?p=przeglad', true, 303); exit; }
        $err = ['zly' => 'Kod SMS jest nieprawidłowy.', 'stary' => 'Kod SMS wygasł — zacznij od nowa.',
                'brak' => 'Sesja logowania wygasła — zacznij od nowa.', 'limit' => 'Zbyt wiele prób — zacznij od nowa za 15 minut.'][$r]
              ?? 'SMSAPI nie odpowiada. Spróbuj ponownie.';
        $etap2 = is_array($_SESSION['wsb_etap'] ?? null);
    } elseif (isset($_GET['od-nowa'])) {
        unset($_SESSION['wsb_etap']); $etap2 = false;
    }
    strona('Logowanie', function () use ($h, $csrf, $etap2, $msg, $err) { ?>
      <div class="wejscie">
        <div class="wejscie-karta">
          <div class="logo-duze">B</div>
          <h1>BuddyCorp</h1>
          <p class="pod"><?= $etap2 ? 'Wpisz kod, który przyszedł SMS-em.' : 'Panel superadministratora' ?></p>
          <div class="kroki" aria-label="Krok <?= $etap2 ? 2 : 1 ?> z 2"><span class="<?= $etap2 ? 'zrob' : 'teraz' ?>"></span><span class="<?= $etap2 ? 'teraz' : '' ?>"></span></div>
          <?= bandeau($msg, $err) ?>
          <?php if (!$etap2): ?>
          <form method="post" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="a" value="etap1">
            <div class="grupa">
              <label class="wiersz"><span>Telefon</span><input name="tel" type="tel" required placeholder="+48 600 000 000" autofocus></label>
              <label class="wiersz"><span>Kod dnia</span><input name="kod" inputmode="numeric" required maxlength="8" placeholder="••••••"></label>
            </div>
            <button class="glowny pelny">Wyślij kod SMS</button>
          </form>
          <?php else: ?>
          <form method="post" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="a" value="etap2">
            <input class="kod-sms" name="sms" inputmode="numeric" autocomplete="one-time-code" required maxlength="10" placeholder="Kod z SMS-a" aria-label="Kod z SMS-a" autofocus>
            <button class="glowny pelny">Zaloguj na 12 godzin</button>
          </form>
          <a class="cichy" href="?od-nowa=1">Zacznij od nowa</a>
          <?php endif; ?>
        </div>
        <p class="stopka">Dostęp tylko dla uprawnionych numerów. Sesja trwa 12 godzin.</p>
        <?= wsb_motyw_przelacznik() ?>
      </div>
    <?php });
    exit;
}

// ---- Connecté ----------------------------------------------------------------
if ($p === 'wyloguj') {
    if ($post) { wsb_sesja_zamknij($pdo); session_destroy(); header('Location: ./', true, 303); exit; }
    $p = 'przeglad';
}
$znane = ['przeglad', 'sklepy', 'sklep', 'nowy', 'klucze', 'logowanie', 'projekty', 'dziennik', 'sso'];
if (!in_array($p, $znane, true)) $p = 'przeglad';
$kto_m = wsb_tel_maska($kto);
$siege = (string) (wsb_siege_cfg()['boutique'] ?? 'buddycorp');

/**
 * LE RÉSEAU, en une liste : les boutiques du serveur et celles du registre
 * qui n'y sont pas encore (« do utworzenia »). Chaque entrée porte son nom
 * lisible, son état réseau (siec.php), ses chiffres et, sur demande,
 * l'avancement de Start sklepu lu par la boutique elle-même.
 */
function zbierz(PDO $pdo, string $siege, bool $start = true, bool $swieze = false, bool $liczby = true, ?string $tylko = null): array {
    $serw = wsb_sklepy_serwera();
    $rej = [];
    foreach (wsb_boutiques($pdo) as $r) if ($r['slug'] !== $siege) $rej[$r['slug']] = $r;
    if ($tylko !== null) {
        $serw = array_intersect_key($serw, [$tylko => 1]);
        $rej = array_intersect_key($rej, [$tylko => 1]);
    }
    $starty = $start ? wsb_start_sklepow($serw, $swieze) : [];
    $out = [];
    foreach ($serw as $slug => $s) {
        $d = $liczby ? wsb_dane_sklepu($s) : $s + ['dostepny' => wsb_sklep_pdo($s['config']) !== null];
        $nz = (string) ($d['sprzedawca'] ?? '');
        $nazwa = (string) ($rej[$slug]['nom'] ?? '') ?: ($nz !== '' && stripos($nz, 'UZUPE') === false ? $nz : $slug);
        $siec = wsb_siec_stan($slug);
        $st = $starty[$slug] ?? null;
        $otwarte = false;
        foreach ((array) ($st['etapy'] ?? []) as $e) if (($e['k'] ?? '') === 'otwarcie') $otwarte = !empty($e['fait']);
        $stan = $siec['wylaczony'] !== null ? 'wylaczony' : (empty($d['dostepny']) ? 'blad' : ($otwarte ? 'otwarty' : 'przygotowanie'));
        $out[$slug] = ['slug' => $slug, 'nazwa' => $nazwa, 'domena' => $s['domena'], 'na_serwerze' => true,
                       'rej' => $rej[$slug] ?? null, 'dane' => $d, 'siec' => $siec, 'start' => $st, 'stan' => $stan];
    }
    foreach ($rej as $slug => $r) {
        if (isset($out[$slug])) continue;
        $out[$slug] = ['slug' => $slug, 'nazwa' => (string) ($r['nom'] ?: $slug), 'domena' => (string) $r['domaine'], 'na_serwerze' => false,
                       'rej' => $r, 'dane' => null, 'siec' => wsb_siec_stan($slug), 'start' => null, 'stan' => 'nowy'];
    }
    return $out;
}

/** Une boutique connue (serveur ou registre), ou null. */
function sklep_znany(PDO $pdo, string $siege, string $b): bool {
    if ($b === '' || $b === $siege || !preg_match('/^[a-z0-9][a-z0-9-]{1,39}$/', $b)) return false;
    if (isset(wsb_sklepy_serwera()[$b])) return true;
    foreach (wsb_boutiques($pdo) as $r) if ($r['slug'] === $b) return true;
    return false;
}

// Entrée directe dans la console d'une boutique : un lien signé d'une minute.
if ($p === 'sso') {
    $b = (string) ($_POST['b'] ?? '');
    $serw = wsb_sklepy_serwera();
    $cel = isset($serw[$b]) ? wsb_adres_sklepu($serw[$b], '/backoffice/sso.php') : '';
    if (!$post || $cel === '') { http_response_code(404); exit('Nieznany sklep.'); }
    $jeton = wsb_sso_jeton($b, $kto_m);
    wsb_dziennik($pdo, $kto_m, $b, 'wejście do konsoli sklepu');
    header('Location: ' . $cel . '?t=' . rawurlencode($jeton), true, 303);
    exit;
}

/** Le bouton « Konsola » (entrée directe, lien signé d'une minute). */
function konsola_btn(string $slug, string $csrf, string $klasa = 'glowny maly'): string {
    $h = fn($x) => htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8');
    return '<form method="post" action="?p=sso" target="_blank" class="inline">'
         . '<input type="hidden" name="csrf" value="' . $h($csrf) . '"><input type="hidden" name="b" value="' . $h($slug) . '">'
         . '<button class="' . $h($klasa) . '" title="Wejście bez hasła — link jednorazowy, ważny 1 minutę">Konsola ' . ikona('strzalka') . '</button></form>';
}

// ============================================================================
//  PRZEGLĄD — le mois : ce qui demande une action, l'argent, chaque boutique.
// ============================================================================
if ($p === 'przeglad') {
    $sklepy = zbierz($pdo, $siege);
    $uwaga = [];
    foreach ($sklepy as $s) {
        $u = '?p=sklep&b=' . rawurlencode($s['slug']);
        if ($s['stan'] === 'wylaczony') {
            $od = (string) ($s['siec']['wylaczony']['od'] ?? '');
            $uwaga[] = ['wyl', $s['nazwa'] . ' jest wyłączony', ($od !== '' ? 'Od ' . date('d.m.Y H:i', strtotime($od)) . '. ' : '') . 'Klienci widzą stronę „chwilowo nieczynny”.', $u];
        } elseif ($s['stan'] === 'blad') {
            $uwaga[] = ['blad', $s['nazwa'] . ': baza nie odpowiada', 'Sklep nie może przyjmować zamówień, a centrala nie widzi jego liczb.', $u];
        } elseif ($s['stan'] === 'nowy') {
            $uwaga[] = ['nowy', $s['nazwa'] . ' czeka na utworzenie', 'Asystent nowego sklepu pokazuje następny krok.', '?p=nowy&b=' . rawurlencode($s['slug'])];
        } elseif (!empty($s['start']['ok']) && $s['start']['fait'] < $s['start']['razem']) {
            $uwaga[] = ['prz', $s['nazwa'] . ': Start sklepu ' . $s['start']['fait'] . ' z ' . $s['start']['razem'], 'Następny krok: ' . $s['start']['nastepny_tytul'] . '.', $u];
        }
    }
    $sum = ['n' => 0, 'g' => 0, 'pn' => 0, 'pg' => 0, 'd' => 0, 'pd' => 0];
    $online = 0; $serwer = 0;
    foreach ($sklepy as $s) {
        if (!$s['na_serwerze']) continue;
        $serwer++;
        if ($s['stan'] !== 'wylaczony' && $s['stan'] !== 'blad') $online++;
        $d = $s['dane'];
        if (empty($d['dostepny'])) continue;
        $sum['n'] += $d['teraz']['orders']; $sum['g'] += $d['teraz']['gross']; $sum['d'] += $d['rozl_teraz']['do_zaplaty'];
        $sum['pn'] += $d['poprz']['orders']; $sum['pg'] += $d['poprz']['gross']; $sum['pd'] += $d['rozl_poprz']['do_zaplaty'];
    }
    strona('Przegląd', function () use ($h, $sklepy, $uwaga, $sum, $online, $serwer, $zl0) {
        // Évolution face au mois précédent. Rien à comparer : on n'affiche rien.
        $zmiana = function (int|float $a, int|float $b) use ($h): string {
            if ($b == 0) return $a > 0 ? '<span class="delta up">nowe</span>' : '';
            $x = ($a - $b) / $b * 100;
            return '<span class="delta ' . ($x >= 0 ? 'up' : 'down') . '">' . ($x >= 0 ? '↑ ' : '↓ ') . $h(number_format(abs($x), 0, ',', ' ')) . ' %</span>';
        };
        $miesiace = ['', 'styczeń', 'luty', 'marzec', 'kwiecień', 'maj', 'czerwiec', 'lipiec', 'sierpień', 'wrzesień', 'październik', 'listopad', 'grudzień'];
        $miesiac = $miesiace[(int) date('n')] . ' ' . date('Y'); ?>
      <header class="naglowek">
        <div><h1>Przegląd</h1><p class="podtytul">Sieć BuddyCorp, <?= $h($miesiac) ?></p></div>
        <a class="glowny" href="?p=nowy"><?= ikona('plus') ?>Nowy sklep</a>
      </header>

      <?php if ($uwaga): ?>
      <h2 class="sekcja">Wymaga uwagi</h2>
      <section class="lista">
        <?php foreach ($uwaga as [$c, $t, $o, $u]): ?>
        <a class="wiersz-lista uwaga <?= $h($c) ?>" href="<?= $h($u) ?>">
          <span class="kropka" aria-hidden="true"></span>
          <span class="rozciag"><b><?= $h($t) ?></b><small><?= $h($o) ?></small></span>
          <?= ikona('szewron') ?>
        </a>
        <?php endforeach; ?>
      </section>
      <?php endif; ?>

      <h2 class="sekcja">Ten miesiąc</h2>
      <section class="kafle">
        <div class="kafel"><span>Sklepy online</span><b><?= $online ?> <small class="z">z <?= $serwer ?></small></b></div>
        <div class="kafel"><span>Zamówienia</span><b><?= $sum['n'] ?></b><small><?= $zmiana($sum['n'], $sum['pn']) ?> poprzednio <?= $sum['pn'] ?></small></div>
        <div class="kafel"><span>Obrót brutto</span><b><?= $h($zl0($sum['g'])) ?></b><small><?= $zmiana($sum['g'], $sum['pg']) ?> poprzednio <?= $h($zl0($sum['pg'])) ?></small></div>
        <div class="kafel akcent"><span>Należne BuddyCorp</span><b><?= $h($zl0($sum['d'])) ?></b><small><?= $zmiana($sum['d'], $sum['pd']) ?> poprzednio <?= $h($zl0($sum['pd'])) ?></small></div>
      </section>

      <h2 class="sekcja">Sklepy</h2>
      <section class="lista">
        <?php if (!$sklepy): ?><div class="pusto"><p>Sieć nie ma jeszcze sklepu.</p><a class="glowny" href="?p=nowy"><?= ikona('plus') ?>Załóż pierwszy sklep</a></div><?php endif; ?>
        <?php foreach ($sklepy as $s): $d = $s['dane']; ?>
        <a class="wiersz-lista sklep-wiersz" href="<?= $s['na_serwerze'] ? '?p=sklep&amp;b=' . $h($s['slug']) : '?p=nowy&amp;b=' . $h($s['slug']) ?>">
          <span class="awatar"><?= $h(inicjaly($s['nazwa'])) ?></span>
          <span class="rozciag"><b><?= $h($s['nazwa']) ?></b><small><?= $h($s['domena'] ?: $s['slug']) ?></small></span>
          <?= pastylka($s) ?>
          <?php if (!empty($d['dostepny'])): $r = $d['rozl_teraz']; ?>
          <dl class="liczby">
            <div><dt>Zamówienia</dt><dd><?= (int) $d['teraz']['orders'] ?></dd></div>
            <div><dt>Obrót</dt><dd><?= $h($zl0($d['teraz']['gross'])) ?></dd></div>
            <div><dt>Do zapłaty</dt><dd><?= $h($zl0($r['do_zaplaty'])) ?></dd></div>
          </dl>
          <?php else: ?><span class="liczby pusto-liczby">—</span><?php endif; ?>
          <?= ikona('szewron') ?>
        </a>
        <?php endforeach; ?>
      </section>
      <p class="przypis">Kwoty z opłaconych zamówień bieżącego miesiąca (bez anulowanych), w porównaniu z poprzednim. Prowizja i czynsz według warunków ustawionych w konsoli sklepu.</p>
    <?php });
    exit;
}

// ============================================================================
//  SKLEPY — le réseau : qui est branché, où en est chacun.
// ============================================================================
if ($p === 'sklepy') {
    if (isset($_GET['ok'])) $msg = (string) $_GET['ok'] === 'wlaczony' ? 'Sklep włączony. Klienci znów mogą zamawiać.' : '';
    $sklepy = zbierz($pdo, $siege, true, isset($_GET['swieze']), false);
    $f = (string) ($_GET['f'] ?? '');
    $filtry = ['' => 'Wszystkie', 'otwarty' => 'Sprzedają', 'przygotowanie' => 'W przygotowaniu', 'wylaczony' => 'Wyłączone'];
    $liczba = fn(string $k) => $k === '' ? count($sklepy) : count(array_filter($sklepy, fn($s) => $s['stan'] === $k || ($k === 'przygotowanie' && in_array($s['stan'], ['nowy', 'blad'], true))));
    $widoczne = $f === '' ? $sklepy : array_filter($sklepy, fn($s) => $s['stan'] === $f || ($f === 'przygotowanie' && in_array($s['stan'], ['nowy', 'blad'], true)));
    strona('Sklepy', function () use ($h, $csrf, $widoczne, $filtry, $f, $liczba, $msg, $err) { ?>
      <header class="naglowek">
        <div><h1>Sklepy</h1><p class="podtytul">Włączanie, postęp uruchomienia i funkcje każdego sklepu.</p></div>
        <a class="glowny" href="?p=nowy"><?= ikona('plus') ?>Nowy sklep</a>
      </header>
      <?= bandeau($msg, $err) ?>
      <nav class="segment" aria-label="Filtr">
        <?php foreach ($filtry as $k => $l): ?>
          <a href="?p=sklepy<?= $k !== '' ? '&amp;f=' . $h($k) : '' ?>" class="<?= $k === $f ? 'on' : '' ?>"<?= $k === $f ? ' aria-current="true"' : '' ?>><?= $h($l) ?> <span><?= $liczba($k) ?></span></a>
        <?php endforeach; ?>
      </nav>
      <section class="lista">
        <?php if (!$widoczne): ?><div class="pusto"><p>Żaden sklep nie pasuje do filtra.</p></div><?php endif; ?>
        <?php foreach ($widoczne as $s): $st = $s['start']; $u = $s['na_serwerze'] ? '?p=sklep&b=' . rawurlencode($s['slug']) : '?p=nowy&b=' . rawurlencode($s['slug']); ?>
        <div class="sklep">
          <a class="sklep-kto" href="<?= $h($u) ?>">
            <span class="awatar"><?= $h(inicjaly($s['nazwa'])) ?></span>
            <span class="rozciag"><b><?= $h($s['nazwa']) ?></b><small><?= $h($s['domena'] ?: $s['slug']) ?></small></span>
          </a>
          <div class="sklep-postep">
            <?php if (!$s['na_serwerze']): ?>
              <span class="szary">Jeszcze nie ma go na serwerze.</span> <a href="<?= $h($u) ?>">Następny krok</a>
            <?php elseif ($st && !empty($st['ok'])): ?>
              <?= linijka($st) ?>
              <span class="postep-opis"><b><?= (int) $st['fait'] ?> z <?= (int) $st['razem'] ?></b><?= $st['nastepny'] !== null ? ' · następny: ' . $h($st['nastepny_tytul']) : ' · gotowy do sprzedaży' ?></span>
            <?php else: ?>
              <span class="szary"><?= $h($st['blad'] ?? 'Postęp niedostępny.') ?></span>
            <?php endif; ?>
          </div>
          <div class="sklep-akcje">
            <?= pastylka($s) ?>
            <?php if ($s['na_serwerze']): ?><?= przelacznik($s, $csrf, 'sklepy') ?><?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </section>
      <p class="przypis">Postęp „Start sklepu” sprawdza sam sklep, na swoich danych (odświeżane co 2 minuty, <a href="?p=sklepy&amp;swieze=1<?= $f !== '' ? '&amp;f=' . $h($f) : '' ?>">sprawdź teraz</a>). Wyłączony sklep pokazuje klientom stronę „chwilowo nieczynny”; jego konsola działa dalej.</p>
    <?php });
    exit;
}

// ============================================================================
//  SKLEP — une boutique : interrupteur, fonctions, Start sklepu, chiffres.
// ============================================================================
if ($p === 'sklep') {
    $b = (string) ($_GET['b'] ?? '');
    $serw = wsb_sklepy_serwera();
    if (!isset($serw[$b])) {
        if (sklep_znany($pdo, $siege, $b)) { header('Location: ?p=nowy&b=' . rawurlencode($b), true, 303); exit; }
        header('Location: ?p=sklepy', true, 303); exit;
    }
    if ($post) {
        $a = (string) ($_POST['a'] ?? '');
        if ($a === 'wylacz') {
            wsb_siec_wylacz($pdo, $b, $kto_m, (string) ($_POST['powod'] ?? ''));
            header('Location: ?p=sklep&b=' . rawurlencode($b) . '&ok=wylaczony#stan', true, 303); exit;
        }
        if ($a === 'wlacz') {
            wsb_siec_wlacz($pdo, $b, $kto_m);
            if (($_POST['wroc'] ?? '') === 'sklepy') { header('Location: ?p=sklepy&ok=wlaczony', true, 303); exit; }
            header('Location: ?p=sklep&b=' . rawurlencode($b) . '&ok=wlaczony#stan', true, 303); exit;
        }
        if ($a === 'funkcje') {
            $akt = array_values(array_filter((array) ($_POST['f'] ?? []), 'is_string'));
            [$off, $on] = wsb_siec_funkcje_zapisz($pdo, $b, $akt, $kto_m);
            header('Location: ?p=sklep&b=' . rawurlencode($b) . '&ok=funkcje&off=' . count($off) . '&on=' . count($on) . '#funkcje', true, 303); exit;
        }
        // Le profil produits : un rodzaj choisi sans toucher au reste pose son
        // jeu de réglages ; les cases cochées à la main l'emportent ensuite.
        if ($a === 'produkty') {
            $rodzaj = (string) ($_POST['rodzaj'] ?? '');
            $czesci = array_values(array_filter((array) ($_POST['cz'] ?? []), 'is_string'));
            $wym = array_values(array_filter((array) ($_POST['wym'] ?? []), 'is_string'));
            if (!empty($_POST['zestaw']) && isset(wsb_produkty_rodzaje()[$rodzaj])) {
                $z = wsb_produkty_rodzaje()[$rodzaj][1];
                $czesci = array_values(array_diff(array_keys(wsb_produkty_czesci()), $z['off']));
                $wym = $z['wym'];
            }
            $zm = wsb_siec_produkty_zapisz($pdo, $b, $rodzaj, $czesci, $wym, $kto_m);
            header('Location: ?p=sklep&b=' . rawurlencode($b) . '&ok=' . ($zm ? 'produkty' : 'produkty0') . '#produkty', true, 303); exit;
        }
    }
    $s = zbierz($pdo, $siege, true, true, true, $b)[$b];
    $ok = (string) ($_GET['ok'] ?? '');
    if ($ok === 'wylaczony') $msg = 'Sklep wyłączony. Klienci widzą stronę „chwilowo nieczynny”.';
    elseif ($ok === 'wlaczony') $msg = 'Sklep włączony. Klienci znów mogą zamawiać.';
    elseif ($ok === 'funkcje') {
        $n_off = (int) ($_GET['off'] ?? 0); $n_on = (int) ($_GET['on'] ?? 0);
        $msg = ($n_off || $n_on) ? 'Zapisano funkcje: włączone ' . $n_on . ', wyłączone ' . $n_off . '.' : 'Funkcje bez zmian.';
    }
    elseif ($ok === 'produkty') $msg = 'Zapisano profil produktów. Fiszka produktu w konsoli sklepu już go stosuje.';
    elseif ($ok === 'produkty0') $msg = 'Profil produktów bez zmian.';
    $pyt = isset($_GET['wylacz']) && $s['siec']['wylaczony'] === null;
    $pola = wsm_settings_klucze_fields();
    $wart = wsb_klucze($b, true);
    $sk = wsb_sklep_dla($pdo, $b, false);
    $konta = $sk ? count(wsb_konta($sk['kod'])) : 0;
    $st = $pdo->prepare("SELECT kiedy, kto, akcja, szczegoly FROM wsb_dziennik WHERE boutique = ? ORDER BY id DESC LIMIT 8");
    $st->execute([$b]);
    $zdarzenia = $st->fetchAll();

    strona($s['nazwa'], function () use ($h, $csrf, $s, $pyt, $pola, $wart, $sk, $konta, $zdarzenia, $msg, $err, $zl0, $zl) {
        $d = $s['dane']; $w = $s['siec']['wylaczony']; $start = $s['start'];
        $sklepUrl = wsb_adres_sklepu($d, '/shop/'); ?>
      <a class="wstecz" href="?p=sklepy"><?= ikona('wstecz') ?>Sklepy</a>
      <header class="naglowek">
        <div class="naglowek-sklep">
          <span class="awatar duzy"><?= $h(inicjaly($s['nazwa'])) ?></span>
          <div><h1><?= $h($s['nazwa']) ?></h1>
            <p class="podtytul"><?php if ($sklepUrl !== ''): ?><a href="<?= $h($sklepUrl) ?>" target="_blank" rel="noopener"><?= $h($s['domena'] ?: $s['slug']) ?> <?= ikona('strzalka') ?></a><?php else: ?><?= $h($s['slug']) ?><?php endif; ?></p></div>
        </div>
        <div class="naglowek-akcje"><?= pastylka($s) ?><?= konsola_btn($s['slug'], $csrf, 'glowny') ?></div>
      </header>
      <?= bandeau($msg, $err) ?>

      <section class="lista stan-karta<?= $w !== null ? ' wyl' : '' ?>" id="stan">
        <?php if ($pyt): ?>
        <form method="post" class="potwierdz">
          <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="a" value="wylacz">
          <h2>Wyłączyć <?= $h($s['nazwa']) ?>?</h2>
          <ul>
            <li>Klienci zobaczą stronę „Sklep jest chwilowo nieczynny” i nie złożą zamówienia.</li>
            <li>Konsola sklepu działa dalej — zespół widzi informację, że sklep wyłączyła centrala.</li>
            <li>Zamówienia już opłacone kończą się normalnie. Włączysz sklep jednym ruchem.</li>
          </ul>
          <label class="pole-pion"><span>Powód (widoczny tylko w centrali i dzienniku)</span>
            <input name="powod" maxlength="200" placeholder="np. zaległa faktura za październik"></label>
          <div class="przyciski"><a class="drugi" href="?p=sklep&amp;b=<?= $h($s['slug']) ?>#stan">Anuluj</a><button class="glowny niebezpieczny"><?= ikona('zasilanie') ?>Wyłącz sklep</button></div>
        </form>
        <?php else: ?>
        <div class="stan-wiersz">
          <span class="rozciag">
            <b><?= $w === null ? 'Sklep włączony' : 'Sklep wyłączony' ?></b>
            <small><?php if ($w === null): ?>Klienci widzą sklep i mogą zamawiać.<?php else: ?>Od <?= $h($w['od'] !== '' ? date('d.m.Y H:i', strtotime($w['od'])) : '—') ?>, wyłączył <?= $h($w['kto'] ?: '—') ?><?= $w['powod'] !== '' ? '. Powód: ' . $h($w['powod']) : '' ?>.<?php endif; ?></small>
          </span>
          <?= przelacznik($s, $csrf, 'sklep') ?>
        </div>
        <?php endif; ?>
      </section>

      <div class="kolumny">
        <div>
          <h2 class="sekcja">Start sklepu</h2>
          <section class="lista start-karta">
            <?php if ($start && !empty($start['ok'])): ?>
            <div class="start-gora">
              <div><b class="duza"><?= (int) $start['fait'] ?> <small>z <?= (int) $start['razem'] ?></small></b>
                <span class="szary"><?= $start['nastepny'] !== null ? 'Następny krok: ' . $h($start['nastepny_tytul']) : 'Wszystkie kroki zrobione — sklep gotowy do sprzedaży.' ?></span></div>
              <?= linijka($start) ?>
            </div>
            <ol class="etapy">
              <?php foreach ($start['etapy'] as $e):
                $c = !empty($e['off']) ? 'off' : ($e['fait'] ? 'tak' : (($e['k'] === $start['nastepny']) ? 'teraz' : ''));
                $etyk = !empty($e['off']) ? 'wyłączone' : ($e['fait'] ? ($e['mode'] === 'reczne' ? 'zaznaczone' : 'gotowe') : (!empty($e['opcja']) ? 'opcjonalne' : ($c === 'teraz' ? 'teraz' : 'do zrobienia'))); ?>
              <li class="etap <?= $c ?>">
                <span class="znak" aria-hidden="true"></span>
                <span class="rozciag"><b><?= $h($e['tytul']) ?></b><small><?= $h($e['opis']) ?></small></span>
                <span class="etap-stan"><?= $h($etyk) ?></span>
              </li>
              <?php endforeach; ?>
            </ol>
            <?php else: ?>
            <div class="pusto"><p><?= $h($start['blad'] ?? 'Nie udało się odczytać postępu.') ?></p></div>
            <?php endif; ?>
          </section>
          <p class="przypis">Stan sprawdza sam sklep, na swoich danych i kluczach. Kroki „zaznaczane ręcznie” zaznacza administrator sklepu w jego konsoli (Start sklepu).</p>
        </div>

        <div>
          <h2 class="sekcja" id="funkcje">Funkcje konsoli</h2>
          <form method="post" class="lista funkcje">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="a" value="funkcje">
            <?php foreach (wsb_siec_funkcje_katalog() as $k => [$nom, $opis]): $on = !in_array($k, $s['siec']['off'], true); ?>
            <label class="funkcja">
              <span class="rozciag"><b><?= $h($nom) ?></b><small><?= $h($opis) ?></small></span>
              <input type="checkbox" class="przelacznik-pole" role="switch" name="f[]" value="<?= $h($k) ?>"<?= $on ? ' checked' : '' ?>>
            </label>
            <?php endforeach; ?>
            <div class="stopka-formularza"><span class="szary">Wyłączona funkcja znika z menu konsoli tego sklepu. Dane zostają.</span><button class="glowny">Zapisz funkcje</button></div>
          </form>

          <?php // LE PROFIL PRODUITS : ce que contient la fiche produit de CE sklep
                // (alimentaire ou non, logistique…) et ce qu'il faut remplir avant
                // de mettre en vente. Client, 28.11.2026. ?>
          <?php $pp = $s['siec']['produkty'] ?? wsb_produkty_z_json(null); ?>
          <h2 class="sekcja" id="produkty">Profil produktów</h2>
          <form method="post" class="lista funkcje profil-produktow">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="a" value="produkty">
            <div class="funkcja rodzaj-sklepu">
              <span class="rozciag"><b>Rodzaj sklepu</b><small>Gotowy zestaw poniżej — „Zastosuj zestaw” ustawia części i wymagania; potem każde można zmienić.</small>
                <span class="rodzaje">
                  <?php foreach (wsb_produkty_rodzaje() as $rk => [$rnom]): ?>
                  <label class="rodzaj"><input type="radio" name="rodzaj" value="<?= $h($rk) ?>"<?= $pp['rodzaj'] === $rk ? ' checked' : '' ?>><span><?= $h($rnom) ?></span></label>
                  <?php endforeach; ?>
                </span>
                <button class="drugi" name="zestaw" value="1">Zastosuj zestaw</button>
              </span>
            </div>
            <?php foreach (wsb_produkty_czesci() as $ck => [$cnom, $copis]): $on = !in_array($ck, $pp['off'], true); ?>
            <label class="funkcja">
              <span class="rozciag"><b><?= $h($cnom) ?></b><small><?= $h($copis) ?></small></span>
              <input type="checkbox" class="przelacznik-pole" role="switch" name="cz[]" value="<?= $h($ck) ?>"<?= $on ? ' checked' : '' ?>>
            </label>
            <?php endforeach; ?>
            <div class="funkcja wymagane">
              <span class="rozciag"><b>Wymagane przed wystawieniem</b><small>Bez nich przełącznik „W sprzedaży” się nie włączy, a konsola powie, czego brakuje.</small>
                <span class="rodzaje">
                  <?php foreach (wsb_produkty_wymagania() as $wk => $wnom): ?>
                  <label class="rodzaj"><input type="checkbox" name="wym[]" value="<?= $h($wk) ?>"<?= in_array($wk, $pp['wym'], true) ? ' checked' : '' ?>><span><?= $h($wnom) ?></span></label>
                  <?php endforeach; ?>
                </span>
              </span>
            </div>
            <div class="stopka-formularza"><span class="szary">Wyłączona część znika z fiszki produktu. Dane zostają.</span><button class="glowny">Zapisz profil</button></div>
          </form>
        </div>
      </div>

      <?php if (!empty($d['dostepny'])): $r = $d['rozl_teraz']; $wa = $d['warunki']; ?>
      <h2 class="sekcja">Ten miesiąc</h2>
      <section class="kafle">
        <div class="kafel"><span>Zamówienia</span><b><?= (int) $d['teraz']['orders'] ?></b><small>poprzednio <?= (int) $d['poprz']['orders'] ?></small></div>
        <div class="kafel"><span>Obrót brutto</span><b><?= $h($zl0($d['teraz']['gross'])) ?></b><small>poprzednio <?= $h($zl0($d['poprz']['gross'])) ?></small></div>
        <div class="kafel akcent"><span>Do zapłaty BuddyCorp</span><b><?= $h($zl0($r['do_zaplaty'])) ?></b><small>prowizja <?= $h($zl($r['prowizja'])) ?>, czynsz <?= $h($zl($r['czynsz'])) ?></small></div>
        <div class="kafel"><span>Produkty w sprzedaży</span><b><?= (int) $d['produkty'] ?></b><small>ostatnie zamówienie <?= $h($d['ostatnie'] !== '' ? date('d.m.Y', strtotime($d['ostatnie'])) : '—') ?></small></div>
      </section>
      <p class="przypis">Warunki: <?= $h(rtrim(rtrim(number_format($wa['rate'] * 100, 2, ',', ''), '0'), ',')) ?> % <?= $wa['basis'] === 'towar' ? 'od wartości towaru' : 'od obrotu brutto' ?><?= $wa['ustalone'] ? '' : ' (domyślne — nie ustawiono ich w konsoli sklepu)' ?>.</p>
      <?php endif; ?>

      <div class="kolumny">
        <div>
          <h2 class="sekcja">Integracje</h2>
          <section class="lista">
            <?php foreach (WSM_SETTINGS_KLUCZE as $g => $tytul):
              $grupa = array_filter($pola, fn($x) => $x[0] === $g); if (!$grupa) continue;
              $n = count(array_intersect_key($wart, $grupa)); ?>
            <a class="wiersz-lista" href="?p=klucze&amp;b=<?= $h($s['slug']) ?>#g-<?= $h($g) ?>">
              <span class="rozciag"><b><?= $h($tytul) ?></b></span>
              <span class="licznik <?= $n === count($grupa) ? 'pelny' : ($n ? 'czesc' : '') ?>"><?= $n ?> z <?= count($grupa) ?></span>
              <?= ikona('szewron') ?>
            </a>
            <?php endforeach; ?>
          </section>
          <h2 class="sekcja">Logowanie do konsoli</h2>
          <section class="lista">
            <a class="wiersz-lista" href="?p=logowanie<?= $sk ? '#s-' . $h($sk['kod']) : '' ?>">
              <span class="rozciag"><b><?= $konta ? $konta . ' ' . ($konta === 1 ? 'konto' : 'kont(a)') . ' przez SMS' : 'Hasło (bez kont SMS)' ?></b>
                <small><?= $konta ? 'Numer telefonu → kod SMS → 24 godziny.' : 'Dodaj numery, aby zespół logował się kodem SMS.' ?></small></span>
              <?= ikona('szewron') ?>
            </a>
          </section>
        </div>
        <div>
          <h2 class="sekcja">Ostatnie zmiany</h2>
          <section class="lista">
            <?php if (!$zdarzenia): ?><div class="pusto"><p>Centrala nie zapisała jeszcze zmian dla tego sklepu.</p></div><?php endif; ?>
            <?php foreach ($zdarzenia as $z): ?>
            <div class="zdarzenie">
              <span class="godzina"><?= $h(date('d.m H:i', strtotime((string) $z['kiedy']))) ?></span>
              <span class="rozciag"><b><?= $h($z['akcja']) ?></b><?php if ((string) $z['szczegoly'] !== ''): ?> <span class="szczegol"><?= $h($z['szczegoly']) ?></span><?php endif; ?><small><?= $h($z['kto']) ?></small></span>
            </div>
            <?php endforeach; ?>
            <a class="wiersz-lista wiecej" href="?p=dziennik&amp;b=<?= $h($s['slug']) ?>"><span class="rozciag">Cały dziennik sklepu</span><?= ikona('szewron') ?></a>
          </section>
          <h2 class="sekcja">Serwer</h2>
          <section class="lista dane-techniczne">
            <dl>
              <div><dt>Identyfikator</dt><dd><?= $h($s['slug']) ?></dd></div>
              <div><dt>Wersja kodu</dt><dd><?= $h((string) $d['wersja'] ?: '—') ?></dd></div>
              <div><dt>Commit</dt><dd><?= $h(substr((string) $d['commit'], 0, 7) ?: '—') ?></dd></div>
              <div><dt>Wygląd i katalog</dt><dd><?= $h((string) $d['webshop'] ?: '—') ?></dd></div>
              <div><dt>Na serwerze od</dt><dd><?= $h((string) $d['od'] !== '' ? date('d.m.Y', strtotime((string) $d['od'])) : '—') ?></dd></div>
            </dl>
            <a class="wiersz-lista wiecej" href="?p=nowy&amp;b=<?= $h($s['slug']) ?>"><span class="rozciag">Asystent uruchomienia (domena, HTTPS)</span><?= ikona('szewron') ?></a>
          </section>
        </div>
      </div>
    <?php });
    exit;
}

// ============================================================================
//  NOWY SKLEP — l'assistant : du nom à la boutique ouverte.
//
//  Créer la boutique sur le serveur demande root (base, site, certificat) :
//  le siège ne le fait pas, il NOTE le plan, compose la commande exacte à
//  coller, puis VÉRIFIE chaque étape par ce qu'il constate — le dossier de la
//  boutique, sa base, le DNS, le certificat, les comptes, son Start sklepu.
// ============================================================================
if ($p === 'nowy') {
    if ($post && ($_POST['a'] ?? '') === 'zacznij') {
        $nazwa = trim((string) ($_POST['nazwa'] ?? ''));
        $slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
        $dom = strtolower(trim((string) ($_POST['domena'] ?? '')));
        $dom = (string) preg_replace('#^https?://|/.*$#', '', $dom);
        $ws = strtolower(trim((string) ($_POST['webshop'] ?? '')));
        $mail = trim((string) ($_POST['email'] ?? ''));
        if ($nazwa === '') $err = 'Podaj nazwę sklepu.';
        elseif (!preg_match('/^[a-z0-9][a-z0-9-]{1,39}$/', $slug) || in_array($slug, ['siege', $siege], true)) $err = 'Identyfikator: małe litery, cyfry i myślniki (2–40 znaków), np. ola-flora.';
        elseif (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $dom)) $err = 'Domena wygląda na niepoprawną — wpisz np. olaflora.pl.';
        elseif ($ws !== '' && !preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $ws)) $err = 'Wygląd i katalog: nazwa folderu z webshops/ (małe litery, cyfry, myślniki).';
        elseif ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) $err = 'Adres e-mail administratora jest niepoprawny.';
        elseif (sklep_znany($pdo, $siege, $slug)) $err = 'Sklep „' . $slug . '” już jest w sieci — otwórz go z listy Sklepy.';
        else {
            wsb_boutique_enregistrer($pdo, $slug, $nazwa, $dom);
            wsb_siec_plan($pdo, $slug, $ws, $mail, $kto_m, $dom);
            header('Location: ?p=nowy&b=' . rawurlencode($slug), true, 303); exit;
        }
    }
    if ($post && ($_POST['a'] ?? '') === 'porzuc') {
        $b = (string) ($_POST['b'] ?? '');
        if (sklep_znany($pdo, $siege, $b) && !isset(wsb_sklepy_serwera()[$b])) {
            $pdo->prepare("DELETE FROM wsb_boutiques WHERE slug = ?")->execute([$b]);
            $pdo->prepare("DELETE FROM wsb_integracje WHERE boutique = ? AND cle LIKE ?")->execute([$b, WSB_SIEC_PREFIX . '%']);
            wsb_dziennik($pdo, $kto_m, $b, 'nowy sklep: porzucony');
        }
        header('Location: ?p=sklepy', true, 303); exit;
    }

    $b = (string) ($_GET['b'] ?? '');
    if ($b !== '' && !sklep_znany($pdo, $siege, $b)) { header('Location: ?p=nowy', true, 303); exit; }

    if ($b === '') {
        $w_toku = array_filter(zbierz($pdo, $siege, false, false, false), fn($s) => !$s['na_serwerze']);
        $f = fn(string $k) => $h((string) ($_POST[$k] ?? ''));
        strona('Nowy sklep', function () use ($h, $csrf, $err, $f, $w_toku) { ?>
      <a class="wstecz" href="?p=sklepy"><?= ikona('wstecz') ?>Sklepy</a>
      <header class="naglowek"><div><h1>Nowy sklep</h1><p class="podtytul">Asystent prowadzi od nazwy do pierwszej sprzedaży i sam sprawdza każdy krok.</p></div></header>
      <?= bandeau('', $err) ?>
      <ol class="mapa" aria-label="Kroki asystenta">
        <li class="teraz">Dane sklepu</li><li>Utworzenie na serwerze</li><li>Domena i HTTPS</li><li>Logowanie zespołu</li><li>Start sklepu</li>
      </ol>
      <form method="post" class="lista formularz" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="a" value="zacznij">
        <label class="wiersz"><span>Nazwa</span><input name="nazwa" required maxlength="120" value="<?= $f('nazwa') ?>" placeholder="Ola flora" data-nazwa autofocus></label>
        <label class="wiersz"><span>Identyfikator</span><input name="slug" required pattern="[a-z0-9][a-z0-9\-]{1,39}" maxlength="40" value="<?= $f('slug') ?>" placeholder="ola-flora" data-slug></label>
        <label class="wiersz"><span>Domena</span><input name="domena" required value="<?= $f('domena') ?>" placeholder="olaflora.pl" inputmode="url"></label>
        <label class="wiersz"><span>Wygląd i katalog</span><input name="webshop" value="<?= $f('webshop') ?>" placeholder="taki sam jak identyfikator"></label>
        <label class="wiersz"><span>E-mail administratora</span><input name="email" type="email" value="<?= $f('email') ?>" placeholder="domyślny z serwera"></label>
        <div class="stopka-formularza"><span class="szary">Identyfikator to nazwa folderu i bazy — nie zmienia się później. „Wygląd i katalog” to folder z webshops/ w repozytorium.</span><button class="glowny">Dalej</button></div>
      </form>
      <?php if ($w_toku): ?>
      <h2 class="sekcja">W toku</h2>
      <section class="lista">
        <?php foreach ($w_toku as $s): ?>
        <a class="wiersz-lista" href="?p=nowy&amp;b=<?= $h($s['slug']) ?>"><span class="awatar"><?= $h(inicjaly($s['nazwa'])) ?></span>
          <span class="rozciag"><b><?= $h($s['nazwa']) ?></b><small><?= $h($s['domena']) ?></small></span><?= pastylka($s) ?><?= ikona('szewron') ?></a>
        <?php endforeach; ?>
      </section>
      <?php endif; ?>
        <?php });
        exit;
    }

    // ---- Le suivi d'une boutique ----
    $s = zbierz($pdo, $siege, false, false, false, $b)[$b];
    $serw = wsb_sklepy_serwera();
    $plan = $s['siec'];
    $ws = $plan['webshop'] !== '' ? $plan['webshop'] : $b;
    $dom = (string) ($s['domena'] ?: ($s['rej']['domaine'] ?? ''));
    $komenda = 'sudo wsm creer ' . $b . ' ' . ($dom !== '' ? $dom : '<domena>') . ($ws !== $b ? ' --webshop ' . $ws : '') . ($plan['email'] !== '' ? ' --email ' . $plan['email'] : '');
    $baza = $s['na_serwerze'] && wsb_sklep_pdo($serw[$b]['config']) !== null;
    // L'adresse du serveur : réglée, notée par wsm (ALIAS d'une boutique), ou celle par laquelle on nous parle.
    $host = (string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
    $ipSerwera = wsb_ip_serwera($host);
    $dns = $dom !== '' ? (@gethostbynamel($dom) ?: []) : [];
    $dnsOk = $dns && $ipSerwera !== '' && in_array($ipSerwera, $dns, true);
    $https = false;
    if ($dnsOk) {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $dom, 'SNI_enabled' => true]]);
        $sock = @stream_socket_client('ssl://' . $dom . ':443', $en, $es, 4, STREAM_CLIENT_CONNECT, $ctx);
        if ($sock) { $https = true; fclose($sock); }
    }
    $sk = $s['na_serwerze'] ? wsb_sklep_dla($pdo, $b, false) : null;
    $konta = $sk ? count(wsb_konta($sk['kod'])) : 0;
    $start = $s['na_serwerze'] ? (wsb_start_sklepow([$b => $serw[$b]])[$b] ?? null) : null;
    $startOk = $start && !empty($start['ok']) && $start['fait'] >= $start['razem'];

    $kroki = [
        ['Wpis w centrali', true, 'Sklep jest w rejestrze BuddyCorp od ' . date('d.m.Y', strtotime((string) ($s['rej']['creee'] ?? 'now'))) . '.', ''],
        ['Utworzenie na serwerze', $s['na_serwerze'],
            $s['na_serwerze'] ? 'Folder, baza i konfiguracja istnieją.' : 'Zaloguj się na serwer i wklej polecenie. Hasło administratora pokaże się raz — zapisz je.', 'komenda'],
        ['Baza danych', $baza, $baza ? 'Baza sklepu odpowiada.' : 'Pojawi się po utworzeniu sklepu na serwerze.', ''],
        ['Domena wskazuje na serwer', $dnsOk,
            $dom === '' ? 'Sklep nie ma domeny.' : ($dnsOk ? $dom . ' → ' . $ipSerwera . '.' : ($dns ? $dom . ' wskazuje na ' . implode(', ', $dns) . ', a serwer to ' . ($ipSerwera ?: 'nieznany adres') . '. Popraw rekord A u rejestratora.' : 'U rejestratora domeny dodaj rekord A: ' . $dom . ' → ' . ($ipSerwera ?: 'adres IP serwera') . ' (i www, jeśli chcesz). Zmiana DNS trwa do kilku godzin.')), ''],
        ['Certyfikat HTTPS', $https, $https ? 'https://' . $dom . ' ma ważny certyfikat.' : 'Gdy domena wskazuje na serwer, wydaj certyfikat poleceniem: sudo wsm https ' . $b, 'https'],
        ['Logowanie zespołu (SMS)', $konta > 0, $konta > 0 ? $konta . ' kont(a) logują się kodem SMS.' : 'Dodaj numery telefonów zespołu w zakładce Logowanie. Bez tego konsola działa na hasło.', 'logowanie'],
        ['Start sklepu', $startOk, $start && !empty($start['ok'])
            ? ($startOk ? 'Wszystkie kroki zrobione — sklep gotowy do sprzedaży.' : $start['fait'] . ' z ' . $start['razem'] . ' kroków. Następny: ' . $start['nastepny_tytul'] . '.')
            : 'Lista kroków sklepu (płatności, dostawa, produkty…) pojawi się po utworzeniu na serwerze.', 'start'],
    ];
    $zrobione = count(array_filter($kroki, fn($k) => $k[1]));
    $teraz = null; foreach ($kroki as $i => $k) if (!$k[1]) { $teraz = $i; break; }

    strona('Nowy sklep · ' . $s['nazwa'], function () use ($h, $csrf, $s, $kroki, $zrobione, $teraz, $komenda, $b, $sk) { ?>
      <a class="wstecz" href="?p=sklepy"><?= ikona('wstecz') ?>Sklepy</a>
      <header class="naglowek">
        <div class="naglowek-sklep"><span class="awatar duzy"><?= $h(inicjaly($s['nazwa'])) ?></span>
          <div><h1><?= $h($s['nazwa']) ?></h1><p class="podtytul"><?= $h($s['domena'] ?: $s['slug']) ?>, krok <?= min(count($kroki), $zrobione + 1) ?> z <?= count($kroki) ?></p></div></div>
        <?php if ($s['na_serwerze']): ?><div class="naglowek-akcje"><a class="drugi" href="?p=sklep&amp;b=<?= $h($b) ?>">Karta sklepu</a></div><?php endif; ?>
      </header>
      <ol class="asystent">
        <?php foreach ($kroki as $i => [$tytul, $ok, $opis, $akcja]): $c = $ok ? 'tak' : ($i === $teraz ? 'teraz' : 'czeka'); ?>
        <li class="krok <?= $c ?>">
          <span class="znak" aria-hidden="true"><?= $ok ? ikona('ok') : $i + 1 ?></span>
          <div class="rozciag">
            <b><?= $h($tytul) ?></b>
            <p><?= $h($opis) ?></p>
            <?php if (!$ok && $akcja === 'komenda'): ?>
              <div class="komenda"><code id="kmd-<?= $i ?>"><?= $h($komenda) ?></code><button type="button" class="drugi maly" data-kopiuj="kmd-<?= $i ?>"><?= ikona('kopiuj') ?>Kopiuj</button></div>
            <?php elseif (!$ok && $akcja === 'https' && $i === $teraz): ?>
              <div class="komenda"><code id="kmd-<?= $i ?>">sudo wsm https <?= $h($b) ?></code><button type="button" class="drugi maly" data-kopiuj="kmd-<?= $i ?>"><?= ikona('kopiuj') ?>Kopiuj</button></div>
            <?php elseif (!$ok && $akcja === 'logowanie' && $s['na_serwerze']): ?>
              <a class="drugi maly" href="?p=logowanie<?= $sk ? '#s-' . $h($sk['kod']) : '' ?>">Dodaj numery</a>
            <?php elseif ($akcja === 'start' && $s['na_serwerze']): ?>
              <a class="drugi maly" href="?p=sklep&amp;b=<?= $h($b) ?>">Zobacz kroki sklepu</a>
            <?php endif; ?>
          </div>
        </li>
        <?php endforeach; ?>
      </ol>
      <div class="przyciski-dol">
        <a class="drugi" href="?p=nowy&amp;b=<?= $h($b) ?>">Sprawdź ponownie</a>
        <?php if (!$s['na_serwerze']): ?>
        <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="a" value="porzuc"><input type="hidden" name="b" value="<?= $h($b) ?>">
          <button class="tekst niebezpieczny">Usuń z rejestru</button></form>
        <?php endif; ?>
      </div>
    <?php });
    exit;
}

$sklepy = wsb_boutiques($pdo);
$slugi = array_values(array_unique(array_merge([$siege], array_keys(wsb_sklepy_serwera()), array_column($sklepy, 'slug'))));
$nazwy = [$siege => 'Siedziba'];
foreach ($sklepy as $r) if ($r['nom'] !== '') $nazwy[$r['slug']] = $r['nom'];

// ---- Logowanie : la table des sklepy, leurs comptes de connexion, le compte SMSAPI de WSB ----
// L'entrée générale de toutes les consoles (php-api/logowanie_wsb.php) : numéro → code SMS
// → 24 h. Un sklep sans compte garde le mot de passe de ses consoles.
if ($p === 'logowanie') {
    // Chaque site du serveur a son sklep (code = 3 premières lettres : olaflora-sklep → OLA).
    foreach (array_merge(array_keys(wsb_sklepy_serwera()), array_keys(wsb_projekty_serwera())) as $st) wsb_sklep_dla($pdo, (string) $st);
    // Les rôles des consoles de boutique (php-api/auth.php) ; Superadmin n'entre que par le siège.
    // Sur le site d'un projet (Ola flora), tout compte de la liste entre.
    $role = ['Administrator', 'Sprzedaż', 'Magazyn', 'Księgowość', 'Podgląd'];
    $wpisane = [];   // un formulaire refusé, rendu tel que saisi
    if ($post && ($_POST['a'] ?? '') === 'sklep') {
        $sk = wsb_sklep_po_kodzie($pdo, (string) ($_POST['kod'] ?? ''));
        if (!$sk) { $err = 'Nieznany sklep.'; }
        else {
            // Le tableau : une ligne par personne (numéro, nom, rôle, « usuń »). Une ligne sans
            // numéro est ignorée ; un numéro illisible bloque l'enregistrement (rien n'est perdu :
            // le formulaire revient tel quel, avec l'erreur).
            $tels = (array) ($_POST['tel'] ?? []); $imiona = (array) ($_POST['imie'] ?? []);
            $rolePost = (array) ($_POST['rola'] ?? []); $usun = (array) ($_POST['usun'] ?? []);
            $linie = []; $zle = []; $wiersze = [];
            foreach ($tels as $i => $t) {
                $t = trim((string) $t);
                $imie = trim((string) preg_replace('/[;,|\t\r\n]+/', ' ', (string) ($imiona[$i] ?? '')));
                $r = (string) ($rolePost[$i] ?? WSB_LOG_ROLA);
                if (!in_array($r, $role, true)) $r = WSB_LOG_ROLA;
                if ($t === '' || isset($usun[$i])) continue;
                $wiersze[] = ['tel' => $t, 'imie' => $imie, 'rola' => $r];
                $n = wsb_log_tel($t);
                if ($n === '') { $zle[] = $t; continue; }
                $linie[$n] = $n . '; ' . mb_substr($imie, 0, 80) . '; ' . $r;
            }
            if ($zle) {
                $err = $sk['kod'] . ' : nieprawidłowy numer — ' . implode(', ', $zle) . '. Wpisz go z numerem kierunkowym, np. +48 600 000 000. Nic nie zapisano.';
                $wpisane[$sk['kod']] = ['nazwa' => (string) ($_POST['nazwa'] ?? ''), 'konta' => $wiersze];
            } else {
                wsb_sklep_nazwa($pdo, $sk['kod'], (string) ($_POST['nazwa'] ?? ''));
                // Gardée sous une forme propre : « +48…; imię; rola », une personne par ligne.
                $tekst = implode("\n", array_values($linie));
                $stare = (string) (wsb_klucze(wsb_sklep_ns($sk['kod']), true)['logowanie.konta'] ?? '');
                if ($tekst !== $stare) wsb_zapisz($pdo, wsb_sklep_ns($sk['kod']), 'logowanie.konta', $tekst, $kto_m);
                header('Location: ?p=logowanie&ok=' . rawurlencode($sk['kod']) . '&n=' . count($linie) . '#s-' . $sk['kod'], true, 303);
                exit;
            }
        }
    }
    if ($post && ($_POST['a'] ?? '') === 'smsapiwsb') {
        $tok = trim((string) ($_POST['token'] ?? ''));
        if (!empty($_POST['token_usun'])) wsb_zapisz($pdo, WSB_LOG_NS_WSB, 'smsapiwsb.token', '', $kto_m);
        elseif ($tok !== '' && !str_starts_with($tok, '•')) wsb_zapisz($pdo, WSB_LOG_NS_WSB, 'smsapiwsb.token', $tok, $kto_m);
        $obecne = wsb_klucze(WSB_LOG_NS_WSB, true);
        $nad = trim((string) ($_POST['nadawca'] ?? ''));
        if ($nad !== (string) ($obecne['smsapiwsb.nadawca'] ?? '')) wsb_zapisz($pdo, WSB_LOG_NS_WSB, 'smsapiwsb.nadawca', mb_substr($nad, 0, 11), $kto_m);
        $reg = (string) ($_POST['region'] ?? 'pl');
        if (in_array($reg, ['pl', 'com'], true) && $reg !== (string) ($obecne['smsapiwsb.region'] ?? 'pl')) wsb_zapisz($pdo, WSB_LOG_NS_WSB, 'smsapiwsb.region', $reg, $kto_m);
        header('Location: ?p=logowanie&ok=smsapiwsb#smsapiwsb', true, 303);
        exit;
    }
    if (isset($_GET['ok'])) {
        $msg = $_GET['ok'] === 'smsapiwsb' ? 'Zapisano konto SMSAPI WSB.'
             : 'Zapisano ' . (string) $_GET['ok'] . ': ' . (int) ($_GET['n'] ?? 0) . ' kont(a).';
    }
    $lista = wsb_sklepy_lista($pdo);
    $konta = []; foreach ($lista as $sk) $konta[$sk['kod']] = wsb_konta($sk['kod']);
    $wsb = wsb_klucze(WSB_LOG_NS_WSB, true);
    $zapasowy = (string) (wsb_klucze($siege, true)['smsapi.token'] ?? '') !== '';
    strona('Logowanie', function () use ($h, $csrf, $lista, $konta, $wsb, $zapasowy, $role, $wpisane, $msg, $err) { ?>
      <header class="naglowek"><div><h1>Logowanie</h1><p class="podtytul">Numer telefonu → kod SMS (6 cyfr) → 24 godziny, w każdej konsoli.</p></div></header>
      <?= bandeau($msg, $err) ?>
      <section class="lista">
        <?php foreach ($lista as $sk): $n = count($konta[$sk['kod']]); ?>
        <a class="wiersz-lista" href="#s-<?= $h($sk['kod']) ?>">
          <span class="awatar"><?= $h($sk['kod']) ?></span>
          <span class="rozciag"><b><?= $h($sk['nazwa']) ?></b><small><?= $h(implode(', ', $sk['strony'])) ?></small></span>
          <span class="licznik <?= $n ? 'pelny' : '' ?>"><?= $n ? $n . ' przez SMS' : 'hasło' ?></span>
          <?= ikona('szewron') ?>
        </a>
        <?php endforeach; ?>
      </section>

      <?php foreach ($lista as $sk):
        $w = $wpisane[$sk['kod']] ?? null;
        $wiersze = $w['konta'] ?? $konta[$sk['kod']];
        $wiersze[] = ['tel' => '', 'imie' => '', 'rola' => WSB_LOG_ROLA];      // une ligne vide pour ajouter quelqu'un ?>
      <h2 class="sekcja" id="s-<?= $h($sk['kod']) ?>"><?= $h($sk['nazwa']) ?> <span class="szary">(<?= $h($sk['kod']) ?>)</span></h2>
      <form method="post" class="lista formularz">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="a" value="sklep"><input type="hidden" name="kod" value="<?= $h($sk['kod']) ?>">
        <label class="wiersz"><span>Nazwa</span><input name="nazwa" value="<?= $h($w['nazwa'] ?? $sk['nazwa']) ?>" maxlength="120"></label>
        <div class="konta">
          <table class="konta-tab">
            <thead><tr><th>Numer telefonu</th><th>Imię i nazwisko</th><th>Rola</th><th><span class="ukryte">Usuń</span></th></tr></thead>
            <tbody>
            <?php foreach (array_values($wiersze) as $i => $k): ?>
              <tr>
                <td><input name="tel[<?= $i ?>]" type="tel" inputmode="tel" autocomplete="off" value="<?= $h($k['tel']) ?>" placeholder="+48 600 000 000" aria-label="Numer telefonu"></td>
                <td><input name="imie[<?= $i ?>]" value="<?= $h($k['imie']) ?>" maxlength="80" placeholder="Imię i nazwisko" aria-label="Imię i nazwisko"></td>
                <td><select name="rola[<?= $i ?>]" aria-label="Rola"><?php foreach ($role as $r): ?><option<?= $r === $k['rola'] ? ' selected' : '' ?>><?= $h($r) ?></option><?php endforeach; ?></select></td>
                <td><?php if ($k['tel'] !== ''): ?><label class="usun"><input type="checkbox" name="usun[<?= $i ?>]" value="1"> Usuń</label><?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          <button type="button" class="tekst dodaj" data-dodaj>+ Dodaj osobę</button>
        </div>
        <div class="stopka-formularza"><span class="szary">Pusta lista = logowanie hasłem. Rola liczy się w konsoli sklepu. Nazwa pojawia się w SMS-ie i na stronie logowania (<?= $h(implode(', ', $sk['strony'])) ?>).</span><button class="glowny">Zapisz</button></div>
      </form>
      <?php endforeach; ?>
      <script src="logowanie.js?v=<?= $h((string) @filemtime(__DIR__ . '/logowanie.js')) ?>" defer></script>

      <h2 class="sekcja" id="smsapiwsb">Konto SMSAPI WSB</h2>
      <form method="post" class="lista formularz" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="a" value="smsapiwsb">
        <label class="wiersz"><span>Token OAuth</span>
          <input name="token" type="password" autocomplete="new-password" placeholder="<?= isset($wsb['smsapiwsb.token']) ? 'Ustawiony — wklej nowy, aby zmienić' : ($zapasowy ? 'Brak — używany token siedziby' : 'Wklej token z uprawnieniem „SMS”') ?>"></label>
        <?php if (isset($wsb['smsapiwsb.token'])): ?><div class="wiersz"><span>Token ustawiony</span><label class="usun"><input type="checkbox" name="token_usun" value="1"> Usuń token</label></div><?php endif; ?>
        <label class="wiersz"><span>Nadawca</span><input name="nadawca" maxlength="11" value="<?= $h((string) ($wsb['smsapiwsb.nadawca'] ?? '')) ?>" placeholder="zatwierdzony w SMSAPI, maks. 11 znaków"></label>
        <label class="wiersz"><span>Platforma</span><select name="region"><?php foreach (['pl' => 'smsapi.pl', 'com' => 'smsapi.com'] as $v => $l): ?><option value="<?= $v ?>"<?= ($wsb['smsapiwsb.region'] ?? 'pl') === $v ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
        <div class="stopka-formularza"><span class="szary">Szyfrowane w tabeli kluczy centrali, nigdy nie wyświetlane.</span><button class="glowny">Zapisz</button></div>
      </form>
    <?php });
    exit;
}

if ($p === 'projekty') {
    $projekty = wsb_projekty_serwera();
    // Entrée par SMS : son sklep (code) a des comptes — le mot de passe ne sert plus.
    foreach ($projekty as $nom => $pr) {
        $sk = wsb_sklep_dla($pdo, (string) $nom);
        $n = $sk ? count(wsb_konta($sk['kod'])) : 0;
        $projekty[$nom]['sms'] = $n > 0 ? $sk['kod'] . ', ' . $n . ' kont(a)' : '';
    }
    $host = (string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
    strona('Projekty', function () use ($h, $projekty, $host) { ?>
      <header class="naglowek"><div><h1>Projekty</h1><p class="podtytul">Strony na tym serwerze, poza sklepami.</p></div></header>
      <section class="lista">
        <?php if (!$projekty): ?><div class="pusto"><p>Brak projektów. Instaluje je polecenie <code>wsm projet</code>.</p></div><?php endif; ?>
        <?php foreach ($projekty as $pr): $url = 'https://' . $host . '/' . rawurlencode($pr['nom']) . '/'; ?>
        <div class="wiersz-lista">
          <span class="awatar"><?= $h(inicjaly($pr['nom'])) ?></span>
          <span class="rozciag"><b><?= $h($pr['nom']) ?></b><small>baza MySQL <?= $h($pr['baza']) ?><?= $pr['od'] ? ', od ' . $h(substr($pr['od'], 0, 10)) : '' ?></small></span>
          <?php if (!empty($pr['sms'])): ?>
          <span class="szary">logowanie SMS: <?= $h($pr['sms']) ?></span>
          <?php else: ?>
          <span class="szary">login <code><?= $h($pr['login']) ?></code> hasło <code><?= $h($pr['haslo']) ?></code></span>
          <?php endif; ?>
          <a class="glowny maly" href="<?= $h($url) ?>" target="_blank" rel="noopener">Otwórz <?= ikona('strzalka') ?></a>
        </div>
        <?php endforeach; ?>
      </section>
    <?php });
    exit;
}

if ($p === 'dziennik') {
    $b = (string) ($_GET['b'] ?? '');
    if ($b !== '' && !in_array($b, $slugi, true)) $b = '';
    $st = $pdo->prepare("SELECT kiedy, kto, boutique, akcja, szczegoly FROM wsb_dziennik" . ($b !== '' ? " WHERE boutique = ?" : '') . " ORDER BY id DESC LIMIT 300");
    $st->execute($b !== '' ? [$b] : []);
    $rows = $st->fetchAll();
    strona('Dziennik', function () use ($h, $rows, $b, $slugi, $nazwy) {
        $dzien = ''; ?>
      <header class="naglowek"><div><h1>Dziennik</h1><p class="podtytul">Kto, co i kiedy zmienił — nazwy kluczy, nigdy ich wartości. Ostatnie 300 zdarzeń.</p></div></header>
      <nav class="segment" aria-label="Sklep">
        <a href="?p=dziennik" class="<?= $b === '' ? 'on' : '' ?>">Wszystkie</a>
        <?php foreach ($slugi as $s): ?><a href="?p=dziennik&amp;b=<?= $h($s) ?>" class="<?= $s === $b ? 'on' : '' ?>"><?= $h($nazwy[$s] ?? $s) ?></a><?php endforeach; ?>
      </nav>
      <?php if (!$rows): ?><section class="lista"><div class="pusto"><p>Brak zdarzeń.</p></div></section><?php endif; ?>
      <?php foreach ($rows as $r):
        $d = substr((string) $r['kiedy'], 0, 10);
        if ($d !== $dzien): if ($dzien !== '') echo '</section>'; $dzien = $d; ?>
          <h2 class="sekcja"><?= $h(date('d.m.Y', strtotime($d))) ?></h2><section class="lista">
        <?php endif; ?>
        <div class="zdarzenie">
          <span class="godzina"><?= $h(substr((string) $r['kiedy'], 11, 5)) ?></span>
          <span class="rozciag"><b><?= $h($r['akcja']) ?></b><?php if ((string) $r['szczegoly'] !== ''): ?> <span class="szczegol"><?= $h($r['szczegoly']) ?></span><?php endif; ?>
            <small><?= $h($r['kto']) ?></small></span>
          <?php if ((string) $r['boutique'] !== ''): ?><span class="etykieta"><?= $h($nazwy[$r['boutique']] ?? $r['boutique']) ?></span><?php endif; ?>
        </div>
      <?php endforeach; if ($dzien !== '') echo '</section>'; ?>
    <?php });
    exit;
}

// ---- Klucze ------------------------------------------------------------------
$b = (string) ($_GET['b'] ?? $slugi[0]);
if (!in_array($b, $slugi, true)) $b = $slugi[0];
$pola = wsm_settings_klucze_fields();
if ($post && ($_POST['a'] ?? '') === 'zapisz') {
    $zmiany = 0;
    foreach ($pola as $k => $d) {
        $f = str_replace('.', '__', $k);
        if (!empty($_POST[$f . '__usun'])) { wsb_zapisz($pdo, $b, $k, '', $kto_m); $zmiany++; continue; }
        $v = trim((string) ($_POST[$f] ?? ''));
        if ($v === '' || str_starts_with($v, '•')) continue;            // inchangé
        if (str_starts_with($d[4], 'select:') && !in_array($v, explode('|', substr($d[4], 7)), true)) continue;
        if ($d[4] === 'pem' && !str_contains($v, '-----BEGIN')) { $err = $d[1] . ' : to nie jest klucz PEM.'; continue; }
        wsb_zapisz($pdo, $b, $k, $v, $kto_m); $zmiany++;
    }
    if (!$err) { header('Location: ?p=klucze&b=' . rawurlencode($b) . '&ok=' . $zmiany, true, 303); exit; }
}
$wart = wsb_klucze($b, true);
$meta = wsb_klucze_meta($pdo, $b);
if (isset($_GET['ok'])) $msg = (int) $_GET['ok'] > 0 ? 'Zapisano zmian: ' . (int) $_GET['ok'] . '.' : 'Bez zmian — wszystkie pola były puste.';

strona('Klucze integracji', function () use ($h, $csrf, $b, $slugi, $nazwy, $pola, $wart, $meta, $msg, $err) {
    $razem = count($pola); $ust = count(array_intersect_key($wart, $pola)); ?>
  <header class="naglowek">
    <div><h1>Klucze integracji</h1><p class="podtytul"><?= $ust ?> z <?= $razem ?> ustawionych dla: <?= $h($nazwy[$b] ?? $b) ?>. Każda wartość jest szyfrowana kluczem sklepu.</p></div>
  </header>
  <nav class="segment" aria-label="Sklep">
    <?php foreach ($slugi as $s): ?>
      <a href="?p=klucze&amp;b=<?= $h($s) ?>" class="<?= $s === $b ? 'on' : '' ?>"<?= $s === $b ? ' aria-current="true"' : '' ?>><?= $h($nazwy[$s] ?? $s) ?></a>
    <?php endforeach; ?>
  </nav>
  <?= bandeau($msg, $err) ?>
  <form method="post" autocomplete="off" class="klucze">
    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="a" value="zapisz">
    <?php foreach (WSM_SETTINGS_KLUCZE as $g => $tytul):
      $grupa = array_filter($pola, fn($d) => $d[0] === $g); if (!$grupa) continue;
      $n = count(array_intersect_key($wart, $grupa)); ?>
      <details class="lista grupa-kluczy" id="g-<?= $h($g) ?>"<?= $n ? ' open' : '' ?>>
        <summary>
          <span class="rozciag"><b><?= $h($tytul) ?></b></span>
          <span class="licznik <?= $n === count($grupa) ? 'pelny' : ($n ? 'czesc' : '') ?>"><?= $n ?> z <?= count($grupa) ?></span>
          <?= ikona('szewron') ?>
        </summary>
        <?php foreach ($grupa as $k => $d):
          [$grp, $label, $path, $env, $type, $help] = $d;
          $f = str_replace('.', '__', $k); $jest = isset($wart[$k]); $m = $meta[$k] ?? null; ?>
        <div class="pole">
          <div class="pole-gora">
            <label for="<?= $h($f) ?>"><?= $h($label) ?></label>
            <span class="stan <?= $jest ? 'tak' : 'nie' ?>"<?= $m ? ' title="' . $h(substr($m['zmieniono'], 0, 16) . ', ' . $m['przez']) . '"' : '' ?>><i></i><?= $jest ? 'Ustawiony' : 'Brak' ?></span>
          </div>
          <?php if (str_starts_with($type, 'select:')): ?>
            <select id="<?= $h($f) ?>" name="<?= $h($f) ?>"><option value="">Bez zmian</option>
            <?php foreach (explode('|', substr($type, 7)) as $o) echo '<option' . (($wart[$k] ?? null) === $o ? ' selected' : '') . '>' . $h($o) . '</option>'; ?>
            </select>
          <?php elseif ($type === 'pem'): ?>
            <textarea id="<?= $h($f) ?>" name="<?= $h($f) ?>" rows="3" placeholder="<?= $jest ? 'Ustawiony — wklej nowy, aby zmienić' : '-----BEGIN PUBLIC KEY-----' ?>"></textarea>
          <?php elseif ($type === 'secret'): ?>
            <input id="<?= $h($f) ?>" name="<?= $h($f) ?>" type="password" autocomplete="new-password" placeholder="<?= $jest ? 'Ustawiony — wklej nowy, aby zmienić' : 'Wklej klucz' ?>">
          <?php else: ?>
            <input id="<?= $h($f) ?>" name="<?= $h($f) ?>" placeholder="<?= $h($jest ? $wart[$k] : 'Nie ustawiono') ?>">
          <?php endif; ?>
          <div class="pole-dol">
            <code><?= $h($k) ?></code>
            <?php if ($help): ?><span class="pomoc"><?= $h($help) ?></span><?php endif; ?>
            <?php if ($jest): ?><label class="usun"><input type="checkbox" name="<?= $h($f) ?>__usun" value="1"> Usuń</label><?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </details>
    <?php endforeach; ?>
    <div class="pasek-zapisu">
      <span class="szary">Puste pole zostaje bez zmian.</span>
      <button class="glowny">Zapisz klucze: <?= $h($nazwy[$b] ?? $b) ?></button>
    </div>
  </form>
<?php });

// ---- Gabarit -----------------------------------------------------------------
function strona(string $tytul, callable $tresc): void {
    global $kto, $csrf, $p;
    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $v = substr(md5((string) @filemtime(__DIR__ . '/siege.css') . (string) @filemtime(__DIR__ . '/siege.js')), 0, 8);
    $aktywna = $p === 'sklep' || $p === 'nowy' ? 'sklepy' : $p;
    // Le rail : le travail. Sous la roue ⚙ (client, 28.11.2026 : « les
    // paramètres et les clés dans un menu avec roue paramètre, que ça reste
    // simple ») : les clés des sklepów et la porte d'entrée par SMS.
    $menu = ['przeglad' => 'Przegląd', 'sklepy' => 'Sklepy', 'projekty' => 'Projekty', 'dziennik' => 'Dziennik'];
    $ustawienia = ['klucze' => 'Klucze integracji', 'logowanie' => 'Logowanie (SMS)'];
    $wUst = isset($ustawienia[$aktywna]); ?>
<!doctype html><html lang="pl" data-motyw="<?= $h(wsb_motyw()) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow"><meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#f5f5f7" media="(prefers-color-scheme: light)"><meta name="theme-color" content="#000000" media="(prefers-color-scheme: dark)"><title><?= $h($tytul) ?> · BuddyCorp</title>
<link rel="stylesheet" href="siege.css?v=<?= $h($v) ?>"><script src="siege.js?v=<?= $h($v) ?>" defer></script>
</head><body class="<?= $kto === null ? 'bez-menu' : '' ?>">
<?php if ($kto !== null): ?>
<a class="pomin" href="#tresc">Przejdź do treści</a>
<aside class="menu">
  <div class="marka"><span class="logo">B</span><span>BuddyCorp<small>Superadmin</small></span></div>
  <nav aria-label="Menu główne">
    <?php foreach ($menu as $k => $l): ?>
      <a href="?p=<?= $k ?>" class="<?= $aktywna === $k ? 'on' : '' ?> m-<?= $k ?>"<?= $aktywna === $k ? ' aria-current="page"' : '' ?>><?= ikona($k) ?><span><?= $l ?></span></a>
    <?php endforeach; ?>
    <?php // Téléphone : la barre du bas porte les quatre écrans du travail, et
          // la roue ouvre le reste (réglages, clés, thème, sortie). ?>
    <details class="wiecej-menu">
      <summary class="<?= $wUst ? 'on' : '' ?>"><?= ikona('zebatka') ?><span>Ustawienia</span></summary>
      <div class="wiecej-panel">
        <?= wsb_motyw_przelacznik() ?>
        <?php foreach ($ustawienia as $k => $l): ?>
        <a href="?p=<?= $k ?>"<?= $aktywna === $k ? ' class="on" aria-current="page"' : '' ?>><?= ikona($k) ?><?= $l ?></a>
        <?php endforeach; ?>
        <form method="post" action="?p=wyloguj"><input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><button><?= ikona('wyjscie') ?>Wyloguj</button></form>
      </div>
    </details>
  </nav>
  <div class="ja">
    <details class="zebatka">
      <summary class="<?= $wUst ? 'on' : '' ?>" title="Ustawienia i klucze"><?= ikona('zebatka') ?><span>Ustawienia</span><i aria-hidden="true">›</i></summary>
      <div class="zebatka-panel">
        <?php foreach ($ustawienia as $k => $l): ?>
        <a href="?p=<?= $k ?>"<?= $aktywna === $k ? ' class="on" aria-current="page"' : '' ?>><?= ikona($k) ?><?= $l ?></a>
        <?php endforeach; ?>
      </div>
    </details>
    <?= wsb_motyw_przelacznik() ?>
    <span class="ja-tel"><?= $h(wsb_tel_maska($kto)) ?></span>
    <form method="post" action="?p=wyloguj"><input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><button class="ikonowy" title="Wyloguj"><?= ikona('wyjscie') ?><span>Wyloguj</span></button></form>
  </div>
</aside>
<?php endif; ?>
<main id="tresc"><?php if ($kto !== null && $wUst): ?>
<nav class="segment ust-pasek" aria-label="Ustawienia"><?= ikona('zebatka') ?><?php foreach ($ustawienia as $k => $l): ?><a href="?p=<?= $k ?>"<?= $aktywna === $k ? ' class="on" aria-current="page"' : '' ?>><?= $l ?></a><?php endforeach; ?></nav>
<?php endif; ?><?php $tresc(); ?></main></body></html>
<?php }
