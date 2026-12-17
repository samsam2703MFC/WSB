<?php
// ============================================================================
//  lib.php, socle de la boutique Mister Szoko.
//
//  Les pages sont rendues PAR LE SERVEUR, depuis la base. C'est le choix qui
//  rend la boutique rapide : la première réponse HTML contient déjà les
//  produits, les prix et les textes. Rien n'attend un aller-retour JavaScript
//  pour s'afficher, et la boutique fonctionne même sans JavaScript, le panier
//  passe par un cookie et des formulaires, pas par une application cliente.
//
//  Aucun libellé n'est écrit ici : tout vient de wsm_shop_i18n via shop.php.
// ============================================================================
declare(strict_types=1);

// L'API vit à ../backoffice/api sur le serveur et ../backoffice/php-api dans
// le dépôt. On accepte les deux pour que `php -S` marche en local sans copie.
$WSM_API_DIR = is_dir(__DIR__ . '/../backoffice/api')
    ? __DIR__ . '/../backoffice/api'
    : __DIR__ . '/../backoffice/php-api';
require_once $WSM_API_DIR . '/db.php';
require_once $WSM_API_DIR . '/auth.php';    // wsm_is_https() et la session partagée
require_once $WSM_API_DIR . '/shop.php';
if (is_file($WSM_API_DIR . '/kurs.php')) require_once $WSM_API_DIR . '/kurs.php';   // le cours NBP de l'euro
if (is_file($WSM_API_DIR . '/funkcje.php')) require_once $WSM_API_DIR . '/funkcje.php';   // les fonctions allumées dans la console

/**
 * UNE FONCTION DE LA BOUTIQUE EST-ELLE ALLUMÉE ? Le choix de la console
 * (Konfiguracja → Funkcje sklepu) d'abord ; sinon le design system.
 */
function funkcja_on(string $k, bool $zDs): bool {
    if (!function_exists('wsm_funkcja')) return $zDs;
    try { $c = wsm_funkcja(wsm_pdo(), $k); } catch (Throwable $e) { $c = null; }
    return $c ?? $zDs;
}
if (is_file($WSM_API_DIR . '/instagram.php')) require_once $WSM_API_DIR . '/instagram.php';   // Instagram et Facebook côté visiteur
// Les pages et blocs écrits dans la console (Strony). Fail-soft : si le
// fichier manque à l'assemblage, la boutique vit sans pages, et le contrôle
// de déploiement le dit, au lieu de tomber entière.
if (is_file($WSM_API_DIR . '/pages.php')) require_once $WSM_API_DIR . '/pages.php';
// L'ordre des sections, du menu et du pied de page (Układ strony). Même
// règle : absent, la boutique garde son ordre d'origine, tout visible.
if (is_file($WSM_API_DIR . '/layout.php')) require_once $WSM_API_DIR . '/layout.php';
// Les sections du Kreator (sections.php). Même règle : absent, la boutique
// vit sans sections, et le contrôle de déploiement le dit.
if (is_file($WSM_API_DIR . '/sections.php')) require_once $WSM_API_DIR . '/sections.php';
// Les logos de livraison et de paiement (quoi montrer) et les dessins de la
// boutique (comment). Absents, la vitrine vit sans eux, le contrôle de
// déploiement le dit.
if (is_file($WSM_API_DIR . '/metody.php')) require_once $WSM_API_DIR . '/metody.php';
if (is_file(__DIR__ . '/znaki.php')) require_once __DIR__ . '/znaki.php';
if (is_file(__DIR__ . '/buddycorp.php')) require_once __DIR__ . '/buddycorp.php';   // la ligne BuddyCorp sous le pied des sites du groupe
require_once $WSM_API_DIR . '/stripe.php';
// Google et Meta : réglages, accord du visiteur, événements de mesure.
if (is_file($WSM_API_DIR . '/reklama.php')) require_once $WSM_API_DIR . '/reklama.php';

/**
 * La caisse fiscale est-elle branchée ? Charge fiskal.php à la demande : la
 * case « e-paragon » de la caisse et la ligne « Paragon » de la commande n'ont
 * de sens que si une imprimante fiscale enregistre vraiment la vente.
 */
function kasa_fiskalna(): bool {
    global $WSM_API_DIR;
    $f = $WSM_API_DIR . '/fiskal.php';
    if (!function_exists('wsm_fiskal_enabled') && is_file($f)) require_once $f;
    return function_exists('wsm_fiskal_enabled') && wsm_fiskal_enabled();
}

// UNE ERREUR IMPRÉVUE NE DONNE PAS UNE PAGE BLANCHE AU CLIENT. Rien de
// technique ne s'affiche (ni requête, ni chemin) : une excuse, un lien vers
// l'accueil et le contact. Le détail part dans le journal du serveur.
set_exception_handler(function (Throwable $e): void {
    error_log('[wsm] sklep ' . ($_SERVER['REQUEST_URI'] ?? '') . ': ' . get_class($e) . ': ' . $e->getMessage()
              . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (function_exists('wsm_journal')) wsm_journal('sklep ' . wsm_journal_ou(), get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
    echo '<!doctype html><html lang="pl"><meta charset="utf-8"><meta name="robots" content="noindex">'
       . '<title>Przepraszamy</title><body style="font:17px/1.6 system-ui,sans-serif;max-width:600px;margin:12vh auto;padding:0 16px;color:#2b1a12">'
       . '<h1 style="font-size:1.5rem">Przepraszamy, coś poszło nie tak</h1>'
       . '<p>Spróbuj ponownie za chwilę. Jeśli składałeś zamówienie, sprawdź skrzynkę e-mail, zanim zamówisz drugi raz.</p>'
       . '<p><a href="' . htmlspecialchars(function_exists('u') ? u() : '/', ENT_QUOTES) . '">Strona główna</a></p></body></html>';
});

const WSM_CART_COOKIE = 'ms_cart';
const WSM_LANG_COOKIE = 'ms_lang';
const WSM_VOUCHER_COOKIE = 'ms_kod';
const WSM_SOURCE_COOKIE = 'ms_zrodlo';

// Le paramètre du lien tracé. Le même nom que côté API (links.php), redéclaré
// ici pour que la boutique n'ait pas à charger ce fichier pour lire une URL.
const WSM_LINK_PARAM_PUB = 'l';

/** Échappement HTML, appliqué à TOUTE valeur venant de la base ou du client. */
function e(?string $s): string {
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Montant en grosze → « 64,90 zł ». */
function zl(int $grosze): string {
    return number_format($grosze / 100, 2, ',', "\u{202F}") . "\u{202F}zł";
}

// ---------------------------------------------------------------------------
//  LES PRIX EN EUROS (php-api/kurs.php). Dans les langues que le design system
//  désigne (ds.json → « ceny_eur »), les prix à REGARDER, catalogue, fiche,
//  kits, Troop, assistant, s'affichent en euros : cours NBP, arrondis vers le
//  bas à la dizaine. Là où l'on PAIE (panier, caisse, commande, e-mails), on
//  garde le złoty réellement prélevé : zl(). Pas de cours connu : złotys.
// ---------------------------------------------------------------------------

/** La boutique propose-t-elle l'euro ? (design system → « ceny_eur »). */
function waluty_on(): bool {
    return funkcja_on('ceny_eur', function_exists('wsm_ds') && isset(wsm_ds()['ceny_eur']));
}

/** Les langues qui affichent l'euro quand le pays ne dit rien : la console, sinon le design system, sinon en/de/fr/nl. */
function waluty_eur_langs(): array {
    $c = function_exists('wsm_funkcja_eur_langs') ? (function () { try { return wsm_funkcja_eur_langs(wsm_pdo()); } catch (Throwable $e) { return []; } })() : [];
    if ($c) return $c;
    $ds = function_exists('wsm_ds') ? array_map('strval', (array) (wsm_ds()['ceny_eur'] ?? [])) : [];
    return $ds ?: (defined('WSM_FUNKCJE_EUR_DOMYSLNE') ? WSM_FUNKCJE_EUR_DOMYSLNE : ['en', 'de', 'fr', 'nl']);
}

/**
 * LE PAYS DU VISITEUR, pour la devise (29/11/2026 : « suivant le pays, euro
 * ou złoty »). D'abord un en-tête posé par le proxy s'il y en a un
 * (CF-IPCountry, X-Country-Code) ; sinon la région de la PREMIÈRE langue du
 * navigateur (« pl-PL » → PL, « fr-BE » → BE). '' si rien ne le dit.
 */
function waluta_kraj(): string {
    foreach (['HTTP_CF_IPCOUNTRY', 'HTTP_X_COUNTRY_CODE'] as $h) {
        $c = strtoupper(trim((string) ($_SERVER[$h] ?? '')));
        if (preg_match('/^[A-Z]{2}$/', $c) && $c !== 'XX') return $c;
    }
    $al = (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    if (preg_match('/^\s*([a-z]{2,3})(?:-([A-Za-z]{2}))?/i', $al, $m)) {
        if (!empty($m[2])) return strtoupper($m[2]);
        if (strtolower($m[1]) === 'pl') return 'PL';
    }
    return '';
}

/**
 * LA DEVISE AFFICHÉE : celle que le visiteur a choisie (cookie « waluta »,
 * sélecteur PLN | EUR de l'en-tête) ; sinon celle de son pays, złoty en
 * Pologne, euro ailleurs ; sinon celle de la langue de la page (ceny_eur).
 */
function waluta(): string {
    static $w = null;
    if ($w !== null) return $w;
    if (!waluty_on()) return $w = 'PLN';
    $c = (string) ($_COOKIE['waluta'] ?? '');
    if ($c === 'PLN' || $c === 'EUR') return $w = $c;
    $kraj = waluta_kraj();
    if ($kraj !== '') return $w = $kraj === 'PL' ? 'PLN' : 'EUR';
    $lang = (string) ($GLOBALS['lang'] ?? '');
    return $w = in_array($lang, waluty_eur_langs(), true) ? 'EUR' : 'PLN';
}

/** Le sélecteur PLN | EUR de l'en-tête : des liens, la page revient dans la devise choisie. */
function waluta_przelacznik_html(array $S): string {
    if (!waluty_on()) return '';
    $self = strtok((string) ($_SERVER['REQUEST_URI'] ?? u()), '?');
    $h = '<div class="waluty" role="group" aria-label="' . e(troop_t($S, 'waluta.label', 'Waluta')) . '">';
    foreach (['PLN' => 'zł', 'EUR' => '€'] as $kod => $znak) {
        $q = $_GET; $q['waluta'] = $kod;
        $h .= '<a href="' . e($self . '?' . http_build_query($q)) . '"' . (waluta() === $kod ? ' aria-current="true"' : '') . ' title="' . $kod . '">' . e($znak) . '</a>';
    }
    return $h . '</div>';
}

/** Le cours NBP si la page s'affiche en euros (waluta()), sinon null. */
function cena_kurs(): ?array {
    static $k = false;
    if ($k !== false) return $k;
    $k = null;
    if (waluta() !== 'EUR' || !function_exists('wsm_kurs_get')) return $k;
    try { $k = wsm_kurs_get(wsm_pdo()); } catch (Throwable $e) { $k = null; }
    return $k;
}

/** Des euros entiers, à la manière de la langue : €21,400 · 21.400 € · 21 400 € · € 21.400. */
function eur_fmt(int $eur, string $lang = ''): string {
    $lang = $lang !== '' ? $lang : (string) ($GLOBALS['lang'] ?? 'en');
    $nb = "\u{202F}";
    switch ($lang) {
        case 'en': return '€' . number_format($eur, 0, '.', ',');
        case 'nl': return "€\u{00A0}" . number_format($eur, 0, ',', '.');
        case 'de': return number_format($eur, 0, ',', '.') . "\u{00A0}€";
        default:   return number_format($eur, 0, ',', $nb) . $nb . '€';
    }
}

/** Un prix à REGARDER : en euros si la langue le veut et qu'on a un cours, sinon en złotys. */
function cena(int $grosze): string {
    $k = cena_kurs();
    return $k ? eur_fmt(wsm_kurs_eur($grosze, $k['mid'])) : zl($grosze);
}

/**
 * La somme de plusieurs prix à regarder (un kit) : en euros, c'est la somme des
 * prix AFFICHÉS, pour que l'addition tombe juste sous les yeux du client.
 * @param array<int,int> $grosze
 */
function cena_suma(array $grosze): string {
    $k = cena_kurs();
    if (!$k) return zl(array_sum($grosze));
    return eur_fmt(array_sum(array_map(fn($g) => wsm_kurs_eur((int) $g, $k['mid']), $grosze)));
}

/** Là où l'on paie, en langue « euro » : l'équivalent en euros du montant en złotys (« ≈ 21 400 € »). */
function cena_rownowartosc(int $grosze): string {
    $k = cena_kurs();
    return $k ? '≈' . "\u{00A0}" . eur_fmt(wsm_kurs_eur($grosze, $k['mid'])) : '';
}

/** Racine URL de la boutique, déduite du script, aucun chemin en dur. */
function shop_base(): string {
    static $base = null;
    if ($base !== null) return $base;
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $base = rtrim(str_replace('\\', '/', dirname($script)), '/');
    if ($base === '.' || $base === '/') $base = '';
    return $base;
}

/** Construit une URL de la boutique en conservant la langue choisie. */
function u(string $path = '', array $q = []): string {
    $url = shop_base() . '/' . ltrim($path, '/');
    $url = rtrim($url, '/');
    if ($url === '') $url = shop_base() . '/';
    return $q ? $url . '?' . http_build_query($q) : $url;
}

/**
 * URL d'une ressource statique, suffixée d'une empreinte de son contenu.
 *
 * Le .htaccess garde css/js/images une semaine, c'est ce qu'on veut pour la
 * vitesse. Mais un fichier au nom fixe et au cache long, c'est une correction
 * de style invisible pendant sept jours pour qui a déjà visité le site. La
 * signature change dès que le fichier change : le cache reste long ET juste.
 */
function asset(string $file): string {
    static $v = [];
    if (!isset($v[$file])) {
        $path = __DIR__ . '/' . $file;
        $v[$file] = is_file($path) ? substr(md5((string) filemtime($path) . filesize($path)), 0, 8) : '0';
    }
    return u($file) . '?v=' . $v[$file];
}

/** Segments de la route courante : /p/mon-produit → ['p','mon-produit']. */
function route_segments(): array {
    $p = (string) ($_SERVER['PATH_INFO'] ?? '');
    if ($p === '' && isset($_GET['r'])) $p = (string) $_GET['r'];   // repli sans mod_rewrite
    $p = trim($p, '/');
    return $p === '' ? [] : array_map('urldecode', explode('/', $p));
}

// ---------------------------------------------------------------------------
//  Panier, un cookie, pas une application cliente.
//  Le cookie ne contient que des identifiants et des quantités. Les prix
//  n'y sont jamais : ils sont relus en base à chaque affichage.
// ---------------------------------------------------------------------------
function cart_read(): array {
    $raw = (string) ($_COOKIE[WSM_CART_COOKIE] ?? '');
    if ($raw === '') return [];
    $j = json_decode($raw, true);
    if (!is_array($j)) return [];
    $out = [];
    foreach ($j as $id => $qty) {
        $id = (string) $id;
        $qty = (int) $qty;
        // Un cookie est modifiable par son porteur : on borne ce qu'on en lit.
        if ($id === '' || strlen($id) > 48 || $qty <= 0) continue;
        $out[$id] = min($qty, WSM_SHOP_MAX_QTY);
        if (count($out) >= 40) break;
    }
    return $out;
}

function cart_write(array $cart): void {
    $cart = array_filter($cart, fn($q) => (int) $q > 0);
    $value = $cart ? json_encode($cart, JSON_UNESCAPED_SLASHES) : '';
    setcookie(WSM_CART_COOKIE, $value, [
        'expires'  => $cart ? time() + 30 * 86400 : time() - 3600,
        'path'     => shop_base() . '/',
        'httponly' => false,          // le JS met à jour le compteur sans recharger
        'samesite' => 'Lax',
        'secure'   => wsm_is_https(),
    ]);
    $_COOKIE[WSM_CART_COOKIE] = $value;
}

// ---------------------------------------------------------------------------
//  Le code de réduction, un cookie, comme le panier.
//
//  Il DOIT survivre au passage panier → caisse : un acheteur qui saisit son
//  code puis le voit disparaître à l'écran suivant croit l'avoir perdu, et
//  c'est le moment précis où l'on abandonne un panier. Rien de sensible n'y
//  est stocké : le code seul, revalidé en base à chaque affichage, un cookie
//  trafiqué ne peut donc rien accorder.
// ---------------------------------------------------------------------------
function voucher_read(): string {
    $raw = strtoupper(trim((string) ($_COOKIE[WSM_VOUCHER_COOKIE] ?? '')));
    if ($raw === '' || strlen($raw) > 40) return '';
    return preg_replace('/[^A-Z0-9]/', '', $raw) ?? '';
}

function voucher_write(string $code): void {
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($code)) ?? '');
    if (strlen($code) > 40) $code = '';
    setcookie(WSM_VOUCHER_COOKIE, $code, [
        'expires'  => $code !== '' ? time() + 7 * 86400 : time() - 3600,
        'path'     => shop_base() . '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => wsm_is_https(),
    ]);
    $_COOKIE[WSM_VOUCHER_COOKIE] = $code;
}

// ---------------------------------------------------------------------------
//  La source, d'où vient ce visiteur.
//
//  UN CODE DE CAMPAGNE, PAS UNE IDENTITÉ. Rien ici ne désigne une personne :
//  ni identifiant, ni adresse, ni empreinte. Le cookie porte le nom du lien
//  cliqué, il est recopié sur la commande, et c'est tout ce qu'on saura
//  jamais, l'équivalent d'un « vu en vitrine » noté sur un ticket.
//
//  Trente jours : au-delà, attribuer une vente à un lien cliqué le mois
//  dernier revient à s'attribuer un mérite qu'on ne peut pas prouver.
// ---------------------------------------------------------------------------
function source_read(): string {
    $raw = strtolower(trim((string) ($_COOKIE[WSM_SOURCE_COOKIE] ?? '')));
    if ($raw === '' || strlen($raw) > 40) return '';
    return preg_replace('/[^a-z0-9_.-]/', '', $raw) ?? '';
}

function source_write(string $code): void {
    $code = strtolower(preg_replace('/[^A-Za-z0-9_.-]/', '', trim($code)) ?? '');
    if (strlen($code) > 40) $code = substr($code, 0, 40);
    setcookie(WSM_SOURCE_COOKIE, $code, [
        'expires'  => $code !== '' ? time() + 30 * 86400 : time() - 3600,
        'path'     => shop_base() . '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => wsm_is_https(),
    ]);
    $_COOKIE[WSM_SOURCE_COOKIE] = $code;
}

function cart_count(array $cart): int {
    return array_sum(array_map('intval', $cart));
}

/** Le panier au format attendu par wsm_shop_quote(). */
function cart_items(array $cart): array {
    $out = [];
    foreach ($cart as $id => $qty) $out[] = ['id' => $id, 'qty' => (int) $qty];
    return $out;
}

/** Langue retenue : ?lang, puis cookie, puis en-tête du navigateur, puis pl. */
function pick_lang(PDO $pdo): string {
    $have = wsm_shop_available_langs($pdo);
    foreach ([$_GET['lang'] ?? null, $_COOKIE[WSM_LANG_COOKIE] ?? null] as $c) {
        $c = strtolower(trim((string) $c));
        if ($c !== '' && in_array($c, $have, true)) return $c;
    }
    foreach (explode(',', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $part) {
        $c = strtolower(substr(trim($part), 0, 2));
        if (in_array($c, $have, true)) return $c;
    }
    return wsm_shop_lang($pdo, null);
}

function remember_lang(string $lang): void {
    setcookie(WSM_LANG_COOKIE, $lang, [
        'expires' => time() + 365 * 86400, 'path' => shop_base() . '/',
        'httponly' => false, 'samesite' => 'Lax', 'secure' => wsm_is_https(),
    ]);
}

/** Redirection interne (jamais vers une URL fournie par le client). */
function redirect(string $path, int $code = 303): void {
    header('Location: ' . $path, true, $code);
    exit;
}

/**
 * Vignette produit. Faute de photographie, un dégradé aux couleurs du produit
 * plutôt qu'un cadre gris avec le mot « PHOTO » : c'est du décor assumé, pas
 * un trou dans la page. Dès qu'image_url est renseignée en base, elle gagne.
 */
/**
 * Adresse d'un média stocké par la console.
 *
 * La base garde « media/xxx.webp », un chemin RELATIF à la racine de la
 * boutique. Tel quel dans une page servie sous /p/mon-produit, le navigateur
 * le résout en /p/media/xxx.webp, et l'image est cassée sur toutes les fiches
 * produit, alors qu'elle s'affiche parfaitement sur la page d'accueil. On le
 * ramène donc toujours à la racine de la boutique.
 */
function media_src(string $url): string {
    if ($url === '') return '';
    if (preg_match('#^(https?:)?//#i', $url) || str_starts_with($url, '/')) return $url;
    return u($url);
}

/**
 * Le thème réglé dans Wygląd (console) : polices, couleurs, coins, et les
 * blocs de l'accueil à montrer. theme.php vit dans l'API ; s'il manque à
 * l'assemblage, la boutique garde son habit par défaut au lieu de tomber,
 * et le contrôle de déploiement, lui, le dit.
 */
function theme_values(): array {
    static $t = null;
    if ($t !== null) return $t;
    global $WSM_API_DIR;
    $f = (string) $WSM_API_DIR . '/theme.php';
    if (!function_exists('wsm_theme_get') && is_file($f)) require_once $f;
    if (function_exists('wsm_theme_get')) return $t = wsm_theme_get(wsm_pdo());
    return $t = ['hero_align' => 'srodek'];
}

/**
 * Le logo : celui déposé dans Ustawienia → Sklep, sinon celui du dépôt.
 * « xxxx », le masque d'un réglage vidé, n'est pas une adresse.
 */
function logo_src(): string {
    $l = trim((string) (wsm_config()['shop']['logo_image'] ?? ''));
    // Sans logo déposé : celui du design system de la boutique (chez Szoko,
    // le logo historique de la maison, que l'équipe a voulu retrouver).
    if ($l === '' || preg_match('/^x{2,}$/i', $l)) return u(wsm_ds_logo_path());
    return media_src($l);
}

/**
 * LE SEUIL DE LIVRAISON GRATUITE QUE LA CAISSE APPLIQUE VRAIMENT : le plus
 * bas des modes actifs qui en ont un, en grosze. Null quand aucun mode
 * n'est gratuit. Le bandeau du haut et la promesse « Paczkomat lub kurier »
 * l'écrivent par {prog} : un chiffre tapé à la main dans un texte finit
 * toujours par contredire Dostawa.
 */
function prog_darmowej(PDO $pdo): ?int {
    static $memo = [];
    $k = spl_object_id($pdo);
    if (array_key_exists($k, $memo)) return $memo[$k];
    try {
        $v = $pdo->query("SELECT MIN(free_from) FROM wsm_shipping_methods WHERE active = 1 AND is_frozen = 0 AND free_from > 0")->fetchColumn();
        return $memo[$k] = ($v === false || $v === null) ? null : (int) $v;
    } catch (Throwable $e) { return $memo[$k] = null; }
}

/** « 700 zł », ou « 699,99 zł » quand il y a des grosze. */
function kwota_krotka(int $grosze): string {
    return $grosze % 100 === 0
        ? number_format(intdiv($grosze, 100), 0, ',', "\u{00A0}") . "\u{00A0}zł"
        : number_format($grosze / 100, 2, ',', "\u{00A0}") . "\u{00A0}zł";
}

/**
 * Remplit {prog} dans un texte de Treści. Sans livraison gratuite, la phrase
 * qui la promet disparaît plutôt que d'annoncer « od  zł ».
 */
function z_progiem(string $t, ?int $prog): string {
    if (!str_contains($t, '{prog}')) return $t;
    if ($prog === null) return trim((string) preg_replace('/[^.!?]*\{prog\}[^.!?]*[.!?]?\s*/u', '', $t));
    return str_replace('{prog}', kwota_krotka($prog), $t);
}

/**
 * « 10 kg », « 5,85 kg », « 2,5 kg » : le poids d'un palier dit comme au
 * comptoir. shop.js (kgTxt) écrit exactement la même chose quand la quantité
 * change sur la fiche : deux écritures du même nombre ne doivent pas différer.
 */
function kg_txt(int $g): string {
    return rtrim(rtrim(number_format(max(0, $g) / 1000, 2, ',', ''), '0'), ',') . "\u{00A0}kg";
}

/** « 5 », ou « 2,5 » quand le palier n'est pas un pourcentage rond. */
function procent_txt(float $p): string {
    return rtrim(rtrim(number_format($p, 1, ',', ''), '0'), ',');
}

/**
 * Une phrase de palier : le texte de Treści échappé, {x} et {p} remplis, et
 * ce qui est entre crochets en gras, « Dodaj kolejne [{x}], aby uzyskać
 * [rabat {p} %] ». Les crochets laissent l'équipe choisir ce qui ressort sans
 * écrire de HTML ; un texte sans crochets s'affiche simplement sans gras.
 * shop.js applique la même règle, avec des nœuds de texte (pas d'innerHTML).
 */
function zdanie_html(string $tpl, array $vals): string {
    $h = strtr(e($tpl), array_map('e', $vals));
    return (string) preg_replace('/\[([^\[\]]+)\]/u', '<b>$1</b>', $h);
}

/**
 * LES PALIERS DE REMISE AU POIDS, du plus léger au plus lourd :
 * [['g' => 3000, 'p' => 5.0], …]. La table est celle de Rabaty, la même que
 * la caisse lit (wsm_discount_tiers) : ce que la fiche promet est ce que le
 * panier accorde.
 */
function progi_rabatu(PDO $pdo): array {
    $out = [];
    foreach (wsm_discount_tiers($pdo) as $t) {
        if ((int) $t['min_weight_g'] > 0 && (float) $t['percent'] > 0) {
            $out[] = ['g' => (int) $t['min_weight_g'], 'p' => (float) $t['percent']];
        }
    }
    usort($out, fn($a, $b) => $a['g'] <=> $b['g']);
    return $out;
}

/**
 * Où en est un poids par rapport aux paliers : le rabat atteint, le palier
 * suivant, ce qui manque, et le remplissage de la barre (vers le palier
 * suivant, en pourcent). shop.js (stanProgu) fait le même calcul.
 *
 * @return array{have:float, next:?array, missing:int, pct:int}
 */
function stan_progu(array $progi, int $g): array {
    $have = 0.0; $next = null;
    foreach ($progi as $t) {
        if ($g >= $t['g']) { if ($t['p'] > $have) $have = $t['p']; }
        elseif ($next === null) { $next = $t; }
    }
    return [
        'have'    => $have,
        'next'    => $next,
        'missing' => $next ? $next['g'] - $g : 0,
        'pct'     => $next ? max(0, min(100, (int) floor($g * 100 / $next['g']))) : 100,
    ];
}

/**
 * Ce que pèse DÉJÀ le panier, en grammes. La fiche produit compte avec lui :
 * « Dodaj kolejne 10 kg » doit parler du panier qu'on a, pas d'un panier
 * vide. Seuls les produits vendables comptent, exactement ceux que la caisse
 * pèse (wsm_shop_quote).
 */
function waga_koszyka(PDO $pdo, array $cart): int {
    $ids = array_values(array_filter(array_map('strval', array_keys($cart)), fn($id) => $id !== ''));
    if (!$ids) return 0;
    try {
        $st = $pdo->prepare("SELECT id, weight_g FROM wsm_products WHERE shop_visible = 1 AND active = 1 AND id IN ("
                          . implode(',', array_fill(0, count($ids), '?')) . ")");
        $st->execute($ids);
        $g = 0;
        foreach ($st->fetchAll() as $r) $g += (int) $r['weight_g'] * max(0, (int) ($cart[(string) $r['id']] ?? 0));
        return $g;
    } catch (Throwable $e) { return 0; }
}

/**
 * L'adresse d'un lien de slajd : une ancre (#katalog), un chemin du site ou
 * une adresse complète restent tels quels ; un chemin de la boutique
 * (« p/czekolada », « kontakt ») passe par u() pour suivre la langue et la
 * base du site. La console a déjà refusé tout schéma autre que http(s).
 */
function slajd_href(string $link): string {
    $link = trim($link);
    if ($link === '') return '';
    if (str_starts_with($link, '//')) return '';
    if ($link[0] === '#' || $link[0] === '/' || preg_match('~^https?://~i', $link)) return $link;
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $link)) return '';
    // Un lien vers une autre application de la même boutique (« ../trooper/… »)
    // emporte la langue choisie ici, comme le lien du logo (strona_glowna).
    $lang = (string) ($GLOBALS['lang'] ?? '');
    if (str_starts_with($link, '../') && preg_match('/^[a-z]{2}$/', $lang) && !preg_match('/[?&]lang=/', $link)) {
        $link = (string) preg_replace('/#.*$/', '', $link);
        $link .= (str_contains($link, '?') ? '&' : '?') . 'lang=' . $lang;
    }
    return u($link);
}

/** Le nom à côté du logo ? Oui, sauf si Integracje → Sklep dit « 0 ». */
/**
 * LE SITE DE LA MARQUE, où ramène le logo (un clic sur le logo ramène au site de la
 * marque). Réglé dans Integracje →
 * Sklep (strona_glowna) ou posé par le catalogue. Le lien porte la langue
 * choisie dans la boutique (?lang=en) : le site la lit et la garde, on revient
 * donc dans la même langue. Vide ou invalide = null, et le logo mène à
 * l'accueil de la boutique, comme avant.
 *
 * @return array{href:string, host:string}|null
 */
function strona_glowna(string $lang): ?array {
    $u = trim((string) (wsm_config()['shop']['strona_glowna'] ?? ''));
    if (!preg_match('#^https?://[^\s/?\#]+#i', $u)) return null;
    $host = (string) parse_url($u, PHP_URL_HOST);
    if ($host === '') return null;
    $u = (string) preg_replace('/#.*$/', '', $u);
    return ['href' => $u . (str_contains($u, '?') ? '&' : '?') . 'lang=' . rawurlencode($lang),
            'host' => (string) preg_replace('/^www\./i', '', $host)];
}

function logo_nazwa_on(): bool {
    $v = wsm_config()['shop']['logo_nazwa'] ?? true;
    return !($v === false || $v === 0 || $v === '0');
}

/**
 * L'ADRESSE OÙ LE CLIENT RENVOIE UN COLIS, retour dans les 14 jours ou
 * réclamation. tpay l'exige à trois endroits : le règlement, le pied de page
 * à côté des données de la société, une page à part (« Zwroty »). Les trois
 * lisent CETTE fonction : une adresse, un seul endroit à corriger.
 *
 * Rue, code et ville se posent ensemble dans Integracje → Sklep. Tant qu'il
 * en manque un, c'est l'adresse du siège (Treści, seller.address), une
 * adresse à moitié remplie renverrait un colis nulle part.
 *
 * @return array{odbiorca:string, linie:list<string>, wlasny:bool}
 */
function zwrot_adres(array $S): array {
    $c = wsm_config()['shop'] ?? [];
    $v = function (string $k) use ($c): string {
        $x = trim((string) ($c[$k] ?? ''));
        return preg_match('/^x{2,}$/i', $x) ? '' : $x;      // le masque d'un réglage vidé
    };
    $odbiorca = $v('zwrot_odbiorca') !== '' ? $v('zwrot_odbiorca') : trim((string) ($S['seller.name'] ?? ''));
    if ($v('zwrot_ulica') !== '' && $v('zwrot_kod') !== '' && $v('zwrot_miasto') !== '') {
        return ['odbiorca' => $odbiorca, 'linie' => [$v('zwrot_ulica'), $v('zwrot_kod') . ' ' . $v('zwrot_miasto'), 'Polska'], 'wlasny' => true];
    }
    // « ul. …, 50-078 Wrocław, Polska » : une ligne par virgule.
    $linie = array_values(array_filter(array_map('trim', explode(',', (string) ($S['seller.address'] ?? ''))), fn($l) => $l !== ''));
    return ['odbiorca' => $odbiorca, 'linie' => $linie, 'wlasny' => false];
}

/** La même adresse sur une ligne, pour une phrase du règlement. */
function zwrot_adres_linia(array $S): string {
    $a = zwrot_adres($S);
    return implode(', ', array_filter(array_merge([$a['odbiorca']], $a['linie']), fn($l) => $l !== ''));
}

/**
 * Le lien d'appel d'un numéro tel qu'on l'écrit (« 660 884 677 ») : chiffres
 * seuls, et l'indicatif polonais quand il manque. Un numéro illisible ne fait
 * pas de lien, un tel: faux sonne chez quelqu'un d'autre.
 */
function tel_href(string $tel): string {
    $c = preg_replace('/[^0-9+]/', '', $tel) ?? '';
    if (str_starts_with($c, '00')) $c = '+' . substr($c, 2);
    if (preg_match('/^\d{9}$/', $c)) $c = '+48' . $c;
    return preg_match('/^\+\d{8,15}$/', $c) ? 'tel:' . $c : '';
}

/**
 * Les logos de livraison et de paiement, en deux rangées titrées. Vide quand
 * rien n'est à montrer (metody.php décide quoi).
 */
function metody_html(PDO $pdo, array $S, string $cls = ''): string {
    if (!function_exists('wsm_metody') || !function_exists('znaki_lista')) return '';
    $etiq = fn(string $c) => (string) ($S['metoda.' . $c] ?? (WSM_METODY_WYSYLKI[$c] ?? WSM_METODY_PLATNOSCI[$c] ?? $c));
    $out = '';
    foreach (['wysylka' => 'metody.ship', 'platnosc' => 'metody.pay'] as $co => $titre) {
        $l = znaki_lista(wsm_metody($pdo, $co), $etiq);
        if ($l === '') continue;
        $out .= '<div class="metody-grupa metody-grupa--' . $co . '"><p class="metody-tytul">' . e($S[$titre] ?? '') . '</p>' . $l . '</div>';
    }
    return $out === '' ? '' : '<div class="metody' . ($cls !== '' ? ' ' . $cls : '') . '">' . $out . '</div>';
}

/**
 * La description d'un produit, en paragraphes et en listes. Elle s'affichait
 * en UN paragraphe : les retours à la ligne tapés dans la console étaient
 * perdus, et les « - jako polewę… » s'enchaînaient dans le texte. La même
 * grammaire que les pages (pages.php) : ligne vide = nouveau paragraphe,
 * « - » = liste, **gras**. Un retour simple reste un retour à la ligne.
 */
function opis_html(string $desc): string {
    $desc = trim(str_replace("\r\n", "\n", $desc));
    if ($desc === '') return '';
    if (!function_exists('wsm_page_inline')) return '<p>' . nl2br(e($desc)) . '</p>';
    $u = fn(string $x) => u($x);
    $out = '';
    foreach (preg_split('/\n\s*\n/', $desc) ?: [] as $bloc) {
        // Dans un bloc, les lignes « - … » consécutives font une liste, les
        // autres un paragraphe où chaque retour reste un retour : « Zastosowanie: »
        // suivi de trois tirets donne une phrase, puis une vraie liste.
        $p = []; $ul = [];
        $vide = function () use (&$p, &$ul, &$out, $u): void {
            if ($p)  $out .= '<p>' . implode('<br>', array_map(fn($l) => wsm_page_inline($l, $u), $p)) . '</p>';
            if ($ul) $out .= '<ul>' . implode('', array_map(fn($l) => '<li>' . wsm_page_inline($l, $u) . '</li>', $ul)) . '</ul>';
            $p = []; $ul = [];
        };
        foreach (explode("\n", $bloc) as $l) {
            $l = trim($l);
            if ($l === '') continue;
            if (preg_match('/^[-•]\s+(.+)$/u', $l, $m)) { if ($p) $vide(); $ul[] = $m[1]; continue; }
            if (preg_match('/^#{2,3}\s+(.+)$/u', $l, $m)) { $vide(); $out .= '<h3>' . wsm_page_inline($m[1], $u) . '</h3>'; continue; }
            if ($ul) $vide();
            $p[] = $l;
        }
        $vide();
    }
    return $out;
}

/**
 * Les liens d'une surface (barre du haut ou pied de page), dans l'ordre
 * d'Układ strony : [['href', 'label'], …]. layout.php dit QUOI et dans quel
 * ordre ; ici on met les adresses et les libellés de la langue courante.
 * Sans layout.php : l'ordre d'origine, tout visible.
 */
function liens_uklad(PDO $pdo, array $S, string $lang, string $which): array {
    $def = $which === 'nav'
        ? ['sklep', 'b2b', 'zamowienie', 'zwroty', 'kontakt']
        : ['email', 'telefon', 'zamowienie', 'regulamin', 'prywatnosc', 'zwroty', 'kontakt', 'konsola'];
    $items = function_exists('wsm_layout_liens')
        ? wsm_layout_liens($pdo, $which)
        : array_map(fn($k) => ['k' => $k, 'type' => 'builtin', 'id' => 0, 'slug' => ''], $def);
    if (function_exists('wsm_page_liens')) {
        // Les pages cochées pour cette surface, quand layout.php manque.
        if (!function_exists('wsm_layout_liens')) {
            foreach (wsm_page_liens($pdo, $lang, $which) as $pg) $items[] = ['k' => 'strona:' . $pg['slug'], 'type' => 'strona', 'id' => 0, 'slug' => $pg['slug'], 'title' => $pg['title']];
        }
    }
    $out = [];
    foreach ($items as $it) {
        if ($it['type'] === 'strona') {
            $t = $it['title'] ?? (function_exists('wsm_page_textes') ? wsm_page_textes($pdo, (int) $it['id'], $lang)['title'] : '');
            if ($t === '') continue;
            $out[] = ['href' => u($it['slug']), 'label' => $t];
            continue;
        }
        switch ($it['k']) {
            case 'sklep':      $out[] = ['href' => u() . '#katalog', 'label' => (string) ($S['nav.shop'] ?? '')]; break;
            case 'b2b':        $out[] = ['href' => (tryby_on() ? u('rozwiazania') : u()) . '#pro', 'label' => (string) ($S['story.pro.eyebrow'] ?? '')]; break;
            case 'zamowienie': $out[] = ['href' => u('moje-zamowienie'), 'label' => (string) ($S['nav.order'] ?? 'Moje zamówienie')]; break;
            case 'kontakt':    $out[] = ['href' => u('kontakt'), 'label' => (string) ($S['nav.contact'] ?? 'Kontakt')]; break;
            case 'regulamin':  $out[] = ['href' => u('regulamin'), 'label' => (string) ($S['legal.terms'] ?? '')]; break;
            case 'prywatnosc': $out[] = ['href' => u('prywatnosc'), 'label' => (string) ($S['legal.privacy'] ?? '')]; break;
            case 'zwroty':     $out[] = ['href' => u('zwroty'), 'label' => (string) ($S['returns.nav'] ?? 'Zwroty')]; break;
            case 'konsola':    $out[] = ['href' => shop_base() . '/../backoffice/', 'label' => (string) ($S['footer.console'] ?? '')]; break;
            case 'email':
                if (($S['footer.email'] ?? '') !== '') $out[] = ['href' => 'mailto:' . $S['footer.email'], 'label' => (string) $S['footer.email']];
                break;
            case 'telefon':
                $tel = trim((string) ($S['footer.phone'] ?? ''));
                if ($tel !== '' && tel_href($tel) !== '') $out[] = ['href' => tel_href($tel), 'label' => $tel];
                break;
        }
    }
    return array_values(array_filter($out, fn($l) => $l['label'] !== ''));
}

/**
 * L'adresse d'un bouton ou d'un lien écrit dans Strony : https et locale
 * telles quelles, l'adresse d'une page de la boutique passée par u().
 */
function page_href(string $url): string {
    if (str_starts_with($url, 'https://') || str_starts_with($url, '/') || str_starts_with($url, '#')) return $url;
    return u($url);
}

/**
 * UN bloc écrit dans Strony, à la place qu'Układ lui donne. Non publié ou
 * vide = rien d'imprimé : la page ne change pas quand l'équipe n'a encore
 * rien écrit. Les styles cochés (ciemny, foto_prawo, szeroki) sont des
 * classes, stylées dans shop.css.
 */
function blok_html(PDO $pdo, string $lang, int $id): void {
    if (!function_exists('wsm_page_blok')) return;
    $b = wsm_page_blok($pdo, $id, $lang);
    if (!$b) return;
    {
        $img = (string) ($b['image_url'] ?? '');
        $kl = 'wrap block blok' . ($img !== '' ? ' blok--foto' : '');
        foreach ((array) ($b['styl'] ?? []) as $t) $kl .= ' blok--' . preg_replace('/[^a-z_]/', '', (string) $t);
        ?>
  <section class="<?= e($kl) ?>" id="blok-<?= (int) $b['id'] ?>">
    <div class="blok-in">
      <?php if ($img !== ''): ?><img class="blok-img" src="<?= e(media_src($img)) ?>" alt="" loading="lazy" decoding="async"><?php endif; ?>
      <div class="blok-txt">
        <?php if ($b['title'] !== ''): ?><h2><?= e($b['title']) ?></h2><?php endif; ?>
        <?php if ($b['lead'] !== ''): ?><p class="lead"><?= e($b['lead']) ?></p><?php endif; ?>
        <?php if ($b['body'] !== ''): ?><div class="prose"><?= wsm_page_render($b['body'], fn(string $x) => u($x)) ?></div><?php endif; ?>
        <?php if ($b['cta_label'] !== '' && $b['cta_url'] !== ''): ?>
        <a class="btn btn--accent" href="<?= e(page_href($b['cta_url'])) ?>"><?= e($b['cta_label']) ?></a>
        <?php endif; ?>
      </div>
    </div>
  </section>
        <?php
    }
}

/**
 * UNE SECTION DU KREATOR, rendue. $v vient de wsm_section_view() : textes
 * repliés, items décodés, images validées. Chaque type a son gabarit ; les
 * styles cochés deviennent des classes « sek--… », stylées dans shop.css.
 * Tout texte passe par e() ou par la grammaire de pages.php, jamais brut.
 *
 * $opt['h1'] : le nagłówek natif est caché, le premier nagłówek du Kreator
 * porte le h1 de la page. $opt['home_anchors'] : la section n'est pas sur
 * l'accueil, un bouton « #katalog » renvoie donc à l'accueil, l'ancre
 * n'existe pas ailleurs.
 */
function sekcja_html(array $v, array $opt = []): void {
    static $h1Done = false;
    $typ = (string) $v['type'];
    $kl = 'sek sek--' . preg_replace('/[^a-z_]/', '', $typ);
    foreach ((array) ($v['styl'] ?? []) as $t) $kl .= ' sek--' . preg_replace('/[^a-z_]/', '', (string) $t);
    foreach ((array) ($v['ustawienia'] ?? []) as $k => $val) $kl .= ' sek--' . preg_replace('/[^a-z_0-9]/', '', (string) $k) . '-' . preg_replace('/[^a-z_0-9]/', '', (string) $val);
    $id = 'sek-' . (int) $v['id'];
    $img = (string) ($v['image_url'] ?? '');
    $u = fn(string $x) => u($x);
    $cta = $v['cta_label'] !== '' && $v['cta_url'] !== '';
    $href = fn(string $url) => str_starts_with($url, '#') && !empty($opt['home_anchors']) ? u('') . $url : page_href($url);
    switch ($typ) {
        case 'hero':
            $h1 = !empty($opt['h1']) && !$h1Done; if ($h1) $h1Done = true; $tag = $h1 ? 'h1' : 'h2';
            ?>
  <section class="hero<?= $img !== '' ? ' hero--foto' : '' ?> <?= e($kl) ?>" id="<?= e($id) ?>"<?= $img !== '' ? ' style="--hero-foto:url(' . e(media_src($img)) . ')"' : '' ?>>
    <div class="wrap hero-in">
      <?php if ($v['title'] !== ''): ?><<?= $tag ?> class="sek-h1"><?= e($v['title']) ?></<?= $tag ?>><?php endif; ?>
      <?php if ($v['lead'] !== ''): ?><p class="lead"><?= e($v['lead']) ?></p><?php endif; ?>
      <?php if ($cta): ?><a class="btn btn--accent" href="<?= e($href($v['cta_url'])) ?>"><?= e($v['cta_label']) ?></a><?php endif; ?>
    </div>
  </section>
            <?php
            break;
        case 'tekst':
            ?>
  <section class="wrap block <?= e($kl) ?>" id="<?= e($id) ?>">
    <?php if ($v['title'] !== ''): ?><h2><?= e($v['title']) ?></h2><?php endif; ?>
    <div class="prose<?= ($v['ustawienia']['kolumny'] ?? '1') === '2' ? ' prose--2kol' : '' ?>"><?= wsm_page_render($v['body'], $u) ?></div>
  </section>
            <?php
            break;
        case 'tekst_foto':
            ?>
  <section class="wrap block blok<?= $img !== '' ? ' blok--foto' : '' ?><?php foreach ((array) $v['styl'] as $t) echo ' blok--' . e((string) $t); ?> <?= e($kl) ?>" id="<?= e($id) ?>">
    <div class="blok-in">
      <?php if ($img !== ''): ?><img class="blok-img" src="<?= e(media_src($img)) ?>" alt="" loading="lazy" decoding="async"><?php endif; ?>
      <div class="blok-txt">
        <?php if ($v['title'] !== ''): ?><h2><?= e($v['title']) ?></h2><?php endif; ?>
        <?php if ($v['lead'] !== ''): ?><p class="lead"><?= e($v['lead']) ?></p><?php endif; ?>
        <?php if ($v['body'] !== ''): ?><div class="prose"><?= wsm_page_render($v['body'], $u) ?></div><?php endif; ?>
        <?php if ($cta): ?><a class="btn btn--accent" href="<?= e($href($v['cta_url'])) ?>"><?= e($v['cta_label']) ?></a><?php endif; ?>
      </div>
    </div>
  </section>
            <?php
            break;
        case 'foto':
            if ($img === '') return;
            ?>
  <section class="wrap block <?= e($kl) ?>" id="<?= e($id) ?>">
    <figure class="page-fig sek-foto"><img src="<?= e(media_src($img)) ?>" alt="<?= e($v['lead']) ?>" loading="lazy" decoding="async">
      <?php if ($v['lead'] !== ''): ?><figcaption><?= e($v['lead']) ?></figcaption><?php endif; ?></figure>
  </section>
            <?php
            break;
        case 'galeria':
            $imgs = array_values(array_filter($v['items'], fn($it) => $it['img'] !== ''));
            if (!$imgs) return;
            ?>
  <section class="wrap block <?= e($kl) ?>" id="<?= e($id) ?>">
    <?php if ($v['title'] !== ''): ?><h2><?= e($v['title']) ?></h2><?php endif; ?>
    <div class="galeria galeria--<?= (int) ($v['ustawienia']['kolumny'] ?? 3) ?>">
      <?php foreach ($imgs as $it): ?>
      <figure><img src="<?= e(media_src($it['img'])) ?>" alt="<?= e($it['t']) ?>" loading="lazy" decoding="async">
        <?php if ($it['t'] !== ''): ?><figcaption><?= e($it['t']) ?></figcaption><?php endif; ?></figure>
      <?php endforeach; ?>
    </div>
  </section>
            <?php
            break;
        case 'kafelki':
            if (!$v['items']) return;
            ?>
  <section class="wrap block <?= e($kl) ?>" id="<?= e($id) ?>">
    <?php if ($v['title'] !== '' || $v['lead'] !== ''): ?>
    <div class="section-head"><?php if ($v['title'] !== ''): ?><h2><?= e($v['title']) ?></h2><?php endif; ?>
      <?php if ($v['lead'] !== ''): ?><p class="sub"><?= e($v['lead']) ?></p><?php endif; ?></div>
    <?php endif; ?>
    <div class="promises kafelki kafelki--<?= (int) ($v['ustawienia']['kolumny'] ?? 3) ?>">
      <?php foreach ($v['items'] as $it): ?>
      <div class="promise<?= $it['img'] !== '' ? ' promise--ikona' : '' ?>">
        <?php if ($it['img'] !== ''): ?><img class="promise-ikona" src="<?= e(media_src($it['img'])) ?>" alt="" width="56" height="56" loading="lazy" decoding="async"><?php endif; ?>
        <?php if ($it['t'] !== ''): ?><h3><?= e($it['t']) ?></h3><?php endif; ?>
        <?php if ($it['d'] !== ''): ?><p><?= e($it['d']) ?></p><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
            <?php
            break;
        case 'baner':
            ?>
  <section class="wrap block <?= e($kl) ?>" id="<?= e($id) ?>" style="padding-top:0">
    <div class="pro">
      <div class="pro-in">
        <div>
          <?php if ($v['title'] !== ''): ?><h2><?= e($v['title']) ?></h2><?php endif; ?>
          <?php if ($v['lead'] !== ''): ?><p><?= e($v['lead']) ?></p><?php endif; ?>
        </div>
        <?php if ($cta): ?><a class="btn btn--accent btn--lg" href="<?= e($href($v['cta_url'])) ?>"><?= e($v['cta_label']) ?></a><?php endif; ?>
      </div>
    </div>
  </section>
            <?php
            break;
        case 'faq':
            if (!$v['items']) return;
            ?>
  <section class="wrap block <?= e($kl) ?>" id="<?= e($id) ?>">
    <?php if ($v['title'] !== ''): ?><h2><?= e($v['title']) ?></h2><?php endif; ?>
    <?php if ($v['lead'] !== ''): ?><p class="sub"><?= e($v['lead']) ?></p><?php endif; ?>
    <div class="faq">
      <?php foreach ($v['items'] as $it): if ($it['t'] === '') continue; ?>
      <details class="faq-q"><summary><?= e($it['t']) ?></summary><div class="prose"><?= wsm_page_render($it['d'], $u) ?></div></details>
      <?php endforeach; ?>
    </div>
  </section>
            <?php
            break;
        case 'cytat':
            ?>
  <section class="wrap block <?= e($kl) ?>" id="<?= e($id) ?>">
    <blockquote class="cytat">
      <?php if ($img !== ''): ?><img class="cytat-foto" src="<?= e(media_src($img)) ?>" alt="" width="72" height="72" loading="lazy" decoding="async"><?php endif; ?>
      <p>„<?= e($v['body']) ?>”</p>
      <?php if ($v['lead'] !== ''): ?><footer><?= e($v['lead']) ?></footer><?php endif; ?>
    </blockquote>
  </section>
            <?php
            break;
        case 'odstep':
            ?>
  <div class="wrap <?= e($kl) ?>" id="<?= e($id) ?>"><?= in_array('linia', (array) $v['styl'], true) ? '<hr>' : '' ?></div>
            <?php
            break;
        case 'ogloszenie':
            if ($v['body'] === '') return;
            ?>
<div class="ogloszenie <?= e($kl) ?>" id="<?= e($id) ?>"><div class="wrap ogloszenie-in"><span><?= wsm_page_inline($v['body'], $u) ?></span>
  <?php if ($cta): ?><a href="<?= e($href($v['cta_url'])) ?>"><?= e($v['cta_label']) ?> →</a><?php endif; ?></div></div>
            <?php
            break;
    }
}

/** Une section de l'accueil par identifiant (depuis la liste d'Układ). */
function sekcja_id_html(PDO $pdo, string $lang, int $id, array $opt = []): void {
    if (!function_exists('wsm_section_get')) return;
    $s = wsm_section_get($pdo, $id);
    if (!$s || !(int) $s['published'] || (int) $s['page_id'] !== WSM_SECTION_HOME) return;
    $v = wsm_section_view($pdo, $s, $lang);
    if ($v) sekcja_html($v, $opt);
}

/** Les sections publiées d'une cible, rendues dans l'ordre (hors accueil : les ancres visent l'accueil). */
function sekcje_html(PDO $pdo, string $lang, int $pageId): void {
    if (!function_exists('wsm_section_views')) return;
    foreach (wsm_section_views($pdo, $pageId, $lang) as $v) sekcja_html($v, ['home_anchors' => $pageId !== WSM_SECTION_HOME]);
}

/**
 * L'icône d'une promesse (1 camion, 2 colis, 3 troisième promesse), là où une
 * fiche produit la reprend : celle déposée dans Integracje → Sklep si elle
 * existe, comme sur l'accueil, sinon le dessin de la maison (znaki.php).
 * La fiche montrait toujours le dessin, même quand la boutique avait déposé
 * les siennes : deux icônes différentes pour la même promesse.
 */
function ikona_promesse(int $i): string {
    $ikona = trim((string) ((wsm_config()['shop'] ?? [])["promise_icon_$i"] ?? ''));
    if ($ikona !== '' && !preg_match('/^x{2,}$/i', $ikona)) {
        return '<img class="promise-ikona" src="' . e(media_src($ikona)) . '" alt="" width="28" height="28" loading="lazy" decoding="async">';
    }
    return function_exists('ikona_obietnicy') ? ikona_obietnicy($i) : '';
}

/**
 * L'unité DE PRIX, collée au montant : « / mies. », « / osoba », « / rok ».
 * Seulement quand l'unité commence par « / », chez Szoko, « 1 kg » décrit le
 * conditionnement (il s'affiche ailleurs), pas ce que paie le montant.
 */
function cena_jednostka(array $p): string {
    $u = trim((string) ($p['unit'] ?? ''));
    if (!str_starts_with($u, '/')) return '';
    // Saisie en polonais dans le catalogue : dite dans la langue de la page
    // (Trooper : « 249 zł / mois », « / month », « / maand »).
    $lang = (string) ($GLOBALS['lang'] ?? 'pl');
    $u = CENA_JEDNOSTKI[$u][$lang] ?? $u;
    return '<span class="cena-jedn"> ' . e($u) . '</span>';
}

/** Les unités de prix connues, traduites ; une unité absente d'ici s'affiche telle quelle. */
const CENA_JEDNOSTKI = [
    '/ mies.' => ['en' => '/ month', 'fr' => '/ mois', 'nl' => '/ maand', 'de' => '/ Monat', 'uk' => '/ міс.', 'cs' => '/ měs.', 'sk' => '/ mes.', 'hu' => '/ hó'],
    '/ rok'   => ['en' => '/ year', 'fr' => '/ an', 'nl' => '/ jaar', 'de' => '/ Jahr', 'uk' => '/ рік', 'cs' => '/ rok', 'sk' => '/ rok', 'hu' => '/ év'],
    '/ osoba' => ['en' => '/ person', 'fr' => '/ personne', 'nl' => '/ persoon', 'de' => '/ Person', 'uk' => '/ особа', 'cs' => '/ osoba', 'sk' => '/ osoba', 'hu' => '/ fő'],
];

/** Ce que <head> imprime après shop.css : les jetons redéfinis, ou rien. */
function theme_head(): string {
    theme_values();
    return function_exists('wsm_theme_head') ? wsm_theme_head() : '';
}

function product_visual(array $p, string $class, string $sizes = ''): string {
    if (($p['image'] ?? '') !== '') {
        return '<img class="' . e($class) . '" src="' . e(media_src((string) $p['image'])) . '" alt="' . e($p['name'])
             . '" loading="lazy" decoding="async"' . ($sizes ? ' sizes="' . e($sizes) . '"' : '') . '>';
    }
    $style = 'background:radial-gradient(120% 120% at 30% 20%, var(' . e(wsm_ds_teinte($p['from'] ?: '--brand-500'))
           . '), var(' . e(wsm_ds_teinte($p['to'] ?: '--brand-800')) . '))';
    $mark = $p['cocoa'] !== '' ? $p['cocoa'] : ($p['unit'] ?? '');
    return '<div class="' . e($class) . ' visual" style="' . $style . '" role="img" aria-label="' . e($p['name']) . '">'
         . ($mark !== '' ? '<span class="visual-mark">' . e($mark) . '</span>' : '') . '</div>';
}

/**
 * La photo de la fiche produit, ou sa galerie quand il en a une (galeria).
 *
 * SANS JAVASCRIPT, TOUT MARCHE : les photos sont dans une bande qu'on fait
 * glisser au doigt (scroll-snap), et chaque miniature est une ancre vers sa
 * photo. shop.js ne fait qu'éviter que la page saute au clic et allume la
 * miniature de la photo montrée. Une seule photo : rien de plus qu'avant.
 */
function product_galeria(array $p): string {
    $urls = array_values(array_filter(array_merge([(string) ($p['image'] ?? '')], (array) ($p['galeria'] ?? [])),
                                      fn($u) => (string) $u !== ''));
    // LES VIDÉOS (29/11/2026), après les photos, dans le même carrousel. Une
    // vidéo n'est qu'une FAÇADE, la photo du produit, un ▶, jusqu'au clic :
    // alors seulement shop.js pose l'iframe (YouTube sans cookie, Vimeo sans
    // suivi). Rien ne se charge chez Google tant qu'on n'a rien demandé ; sans
    // JavaScript, le ▶ ouvre la vidéo chez YouTube ou Vimeo.
    $wideo = function_exists('wsm_wideo_clean') ? wsm_wideo_clean((array) ($p['wideo'] ?? [])) : [];
    if (count($urls) + count($wideo) < 2) return product_visual($p, 'product-photo');
    $S = (array) ($GLOBALS['S'] ?? []);
    $n = count($urls) + count($wideo);
    $tor = $min = '';
    foreach ($urls as $i => $u) {
        $alt = $i === 0 ? (string) $p['name'] : $p['name'] . ', ' . ($i + 1) . '/' . $n;
        $tor .= '<img class="product-photo" id="foto-' . ($i + 1) . '" src="' . e(media_src((string) $u)) . '" alt="' . e($alt) . '"'
              . ($i === 0 ? ' fetchpriority="high"' : ' loading="lazy"') . ' decoding="async">';
        $min .= '<a class="galeria-min' . ($i === 0 ? ' is-on" aria-current="true' : '') . '" href="#foto-' . ($i + 1) . '"'
              . ' aria-label="' . e(($i + 1) . ' / ' . $n) . '"><img src="' . e(media_src((string) $u)) . '" alt="" loading="lazy" decoding="async"></a>';
    }
    $poster = $urls ? '<img class="wideo-poster" src="' . e(media_src((string) $urls[0])) . '" alt="" loading="lazy" decoding="async">' : '';
    $play = (string) ($S['product.video_play'] ?? 'Odtwórz wideo');
    foreach ($wideo as $j => $w) {
        $k = count($urls) + $j + 1;
        $zrodlo = str_starts_with($w, 'yt:') ? 'YouTube' : 'Vimeo';
        $tor .= '<div class="product-photo galeria-wideo" id="foto-' . $k . '">'
              . '<a class="wideo-fasada" href="' . e(wsm_wideo_url($w)) . '" target="_blank" rel="noopener" data-wideo="' . e(wsm_wideo_embed($w)) . '"'
              . ' aria-label="' . e($play . ' ' . ($j + 1) . ', ' . $p['name']) . '">' . $poster
              . '<span class="wideo-play" aria-hidden="true"></span>'
              . '<span class="wideo-txt">' . e((string) ($S['product.video'] ?? 'Wideo')) . ' · ' . $zrodlo . '</span></a></div>';
        $min .= '<a class="galeria-min galeria-min--wideo" href="#foto-' . $k . '" aria-label="' . e($play . ' ' . ($j + 1)) . '">'
              . ($urls ? '<img src="' . e(media_src((string) $urls[0])) . '" alt="" loading="lazy" decoding="async">' : '<span class="wideo-min-tlo"></span>')
              . '<span class="wideo-play wideo-play--min" aria-hidden="true"></span></a>';
    }
    return '<div class="galeria-fiche" data-galeria><div class="galeria-tor">' . $tor . '</div>'
         . '<div class="galeria-miniatury">' . $min . '</div></div>';
}

/**
 * Le logo d'une marque, ou son nom si elle n'a pas de logo.
 *
 * On ne laisse jamais un emplacement vide : une marque sans image affiche son
 * nom en toutes lettres. Un cadre vide sur une carte produit se lit comme une
 * image cassée, et fait douter du reste de la page.
 *
 * Le logo n'est pas cliquable sur la carte : la carte entière mène déjà au
 * produit, et deux cibles imbriquées font rater celle qu'on visait.
 */
function brand_mark(?array $b, string $class = 'brand-mark'): string {
    if (!$b || ($b['name'] ?? '') === '') return '';
    $name = (string) $b['name'];
    if (($b['logo'] ?? '') !== '') {
        return '<span class="' . e($class) . '"><img src="' . e(media_src((string) $b['logo'])) . '" alt="' . e($name)
             . '" loading="lazy" decoding="async"></span>';
    }
    return '<span class="' . e($class) . ' ' . e($class) . '--text">' . e($name) . '</span>';
}

// ═══ LES DEUX DOCUMENTS QUE LA LOI EXIGE ═══════════════════════════════════
//
// Regulamin et Polityka Prywatności. L'opérateur de paiement a refusé
// d'activer le compte tant qu'ils n'étaient pas publiés, et il avait raison
// deux fois : la case à cocher de la caisse disait « Akceptuję regulamin » en
// ne pointant sur rien du tout. On faisait accepter un document inexistant.
//
// LE TEXTE VIT DANS LA BASE, comme le reste de la vitrine : il se corrige dans
// Treści sans passer par moi, et un texte juridique se corrige. Mais LES
// CHIFFRES viennent de la CONFIGURATION RÉELLE, jamais du texte : un règlement
// qui promet 48 h pendant que la caisse annonce 24 h ne se contente pas d'être
// faux, il est opposable. Les accolades ci-dessous sont remplies au rendu par
// ce que la boutique fait vraiment.

/** Les valeurs qui remplacent les accolades. Une seule source : la boutique. */
function legal_valeurs(PDO $pdo, array $S): array {
    $api = dirname(__DIR__) . '/backoffice/php-api';
    if (!is_dir($api)) $api = dirname(__DIR__) . '/backoffice/api';
    if (!function_exists('wsm_ship_delai_h') && is_file($api . '/invoice.php')) {
        require_once $api . '/invoice.php';
    }
    $h = function_exists('wsm_ship_delai_h') ? wsm_ship_delai_h() : 24;

    // Le tableau des livraisons, écrit depuis la table : ajoutez un
    // transporteur demain, le règlement le nommera sans qu'on y touche.
    $lignes = [];
    try {
        $st = $pdo->query("SELECT id, is_frozen, price_net, vat_rate, free_from FROM wsm_shipping_methods
                            WHERE active = 1 ORDER BY sort_order, id");
        foreach ($st as $m) {
            $nom = (string) ($S['ship.' . $m['id'] . '.label'] ?? $m['id']);
            $brut = (int) round((int) $m['price_net'] * (1 + (float) $m['vat_rate']));
            $l = '- **' . (!empty($m['is_frozen']) ? '❄ Mrożonki · ' : '') . $nom . '**, ' . number_format($brut / 100, 2, ',', ' ') . ' zł';
            if ((int) $m['free_from'] > 0) {
                $l .= ', bezpłatnie od ' . number_format((int) $m['free_from'] / 100, 2, ',', ' ') . ' zł';
            }
            $lignes[] = $l;
        }
    } catch (Throwable $e) { /* table absente : le document reste lisible */ }

    return [
        '{sklep}'      => (string) ($S['brand'] ?? 'Szoko Shop'),
        '{sprzedawca}' => (string) ($S['seller.name'] ?? ''),
        '{adres}'      => (string) ($S['seller.address'] ?? ''),
        '{ids}'        => (string) ($S['seller.ids'] ?? ''),
        '{email}'      => (string) ($S['footer.email'] ?? ''),
        // seo_origin() vit dans seo.php, que lib.php NE CHARGE PAS : l'appeler
        // nu faisait tomber en « undefined function » tout appelant qui n'avait
        // pas charge les deux. La vitrine les charge tous les deux, donc ca ne
        // se voyait pas, jusqu'au premier autre appelant.
        '{adres_www}'  => (function_exists('seo_origin') && seo_origin() !== '')
                            ? seo_origin() . shop_base() . '/' : shop_base() . '/',
        '{wysylka_h}'  => (string) $h,
        '{zwrot_dni}'  => '14',
        '{adres_zwrotu}' => zwrot_adres_linia($S),
        '{dostawa}'    => $lignes ? implode("\n", $lignes) : '- (brak aktywnych sposobów dostawy)',
    ];
}

/**
 * Le corps d'une section, rendu SANS jamais laisser passer de HTML.
 *
 * Le texte vient d'un champ éditable en console. Y accepter du HTML ferait de
 * l'écran Treści une porte d'entrée pour du script sur la vitrine, la faille
 * la plus banale qui soit. On échappe TOUT, puis on rend une grammaire
 * minuscule et sûre : un paragraphe par ligne vide, une liste par lignes qui
 * commencent par « - », et **gras**.
 */
function legal_corps(string $txt, array $vals): string {
    $txt = strtr($txt, $vals);
    $out = '';
    foreach (preg_split('/\n\s*\n/', trim($txt)) ?: [] as $bloc) {
        $bloc = trim($bloc);
        if ($bloc === '') continue;
        $lignes = preg_split('/\n/', $bloc) ?: [];
        $liste = true;
        foreach ($lignes as $l) if (!str_starts_with(trim($l), '- ')) { $liste = false; break; }
        if ($liste) {
            $out .= '<ul>';
            foreach ($lignes as $l) $out .= '<li>' . legal_gras(substr(trim($l), 2)) . '</li>';
            $out .= '</ul>';
        } else {
            $out .= '<p>' . legal_gras(implode(' ', array_map('trim', $lignes))) . '</p>';
        }
    }
    return $out;
}

/** **gras**, sur du texte DÉJÀ échappé, donc sans risque d'injection. */
function legal_gras(string $s): string {
    $s = e($s);
    return (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $s);
}

/**
 * Les sections d'un document, dans l'ordre, telles qu'elles existent en base.
 *
 * On s'arrête à la première manquante plutôt que de deviner un nombre : une
 * section retirée en console ne doit pas couper le document en deux.
 *
 * @return list<array{0:string,1:string}> [titre, corps rendu]
 */
function legal_sections(array $pl, string $prefixe, array $vals): array {
    $out = [];
    for ($i = 1; $i <= 40; $i++) {
        $t = trim((string) ($pl["$prefixe.s$i.t"] ?? ''));
        $b = trim((string) ($pl["$prefixe.s$i.b"] ?? ''));
        if ($t === '' && $b === '') break;
        $out[] = [$t, legal_corps($b, $vals)];
    }
    return $out;
}

// ============================================================================
//  GOOGLE ET META, la vitrine ne charge leurs scripts qu'après le « oui »
//  (reklama.php). Ici, la colle : réglages, événements de la page, bannière.
// ============================================================================

/** Les réglages Google/Meta vérifiés ; tout vide si le module manque. */
function ads_cfg(): array {
    static $c = null;
    if ($c !== null) return $c;
    global $WSM_API_DIR;
    $f = $WSM_API_DIR . '/reklama.php';
    try {
        if (is_file($f)) { require_once $f; return $c = wsm_ads_cfg(); }
    } catch (Throwable $e) {}
    return $c = ['gsc' => '', 'bing' => '', 'fb_domain' => '', 'ga4' => '', 'ads' => '', 'ads_label' => '', 'pixel' => '', 'bledne' => []];
}

/** Un événement de mesure pour la page en cours (vue produit, achat…). */
function ads_event(array $ev): void {
    $GLOBALS['WSM_ZDARZENIA'][] = $ev;
}

/** La tête : vérifications (sans effet), puis la config de zgody.js s'il y a quoi charger. */
function ads_head(): string {
    $cfg = ads_cfg();
    if (!function_exists('wsm_ads_meta_html')) return '';
    $h = wsm_ads_meta_html($cfg);
    if (!wsm_ads_kategorie($cfg)) return $h;
    $json = json_encode(wsm_ads_js_config($cfg, (array) ($GLOBALS['WSM_ZDARZENIA'] ?? [])),
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    return $h . '<script type="application/json" id="wsm-tags">' . $json . "</script>\n"
              . '<script src="' . e(asset('zgody.js')) . '" defer></script>' . "\n";
}

/**
 * La bannière d'accord. Deux boutons de même poids, « Akceptuję » et
 * « Tylko niezbędne » : un refus caché derrière « Ustawienia » n'est pas un
 * choix libre, et l'UODO le dit. Masquée par défaut : zgody.js l'ouvre
 * quand aucun choix n'est encore fait. Sans JavaScript, rien ne se charge
 * de toute façon, donc rien à demander.
 */
function ads_banner(array $S): string {
    $k = function_exists('wsm_ads_kategorie') ? wsm_ads_kategorie(ads_cfg()) : [];
    if (!$k) return '';
    $t = fn(string $c, string $d = '') => e((string) ($S[$c] ?? $d));
    $h  = '<div class="zgody" id="zgody" role="dialog" aria-modal="false" aria-labelledby="zgody-t" hidden>';
    $h .= '<div class="zgody-in"><h2 id="zgody-t">' . $t('cookies.title', 'Pliki cookies') . '</h2>';
    $h .= '<p>' . $t('cookies.lead') . ' <a href="' . e(u('prywatnosc')) . '">' . $t('cookies.policy', 'Polityka prywatności') . '</a></p>';
    $h .= '<div class="zgody-opcje" hidden>';
    $h .= '<label class="zgody-opt"><input type="checkbox" checked disabled> <span><b>' . $t('cookies.necessary') . '</b> ' . $t('cookies.necessary_d') . '</span></label>';
    if (!empty($k['analityczne'])) $h .= '<label class="zgody-opt"><input type="checkbox" name="a" value="1"> <span><b>' . $t('cookies.analytics') . '</b> ' . $t('cookies.analytics_d') . '</span></label>';
    if (!empty($k['marketingowe'])) $h .= '<label class="zgody-opt"><input type="checkbox" name="m" value="1"> <span><b>' . $t('cookies.marketing') . '</b> ' . $t('cookies.marketing_d') . '</span></label>';
    $h .= '</div><div class="zgody-btn">';
    $h .= '<button type="button" class="btn btn--brand" data-zgody="all">' . $t('cookies.accept', 'Akceptuję') . '</button>';
    $h .= '<button type="button" class="btn" data-zgody="none">' . $t('cookies.reject', 'Tylko niezbędne') . '</button>';
    $h .= '<button type="button" class="btn btn--link" data-zgody="more">' . $t('cookies.settings', 'Ustawienia') . '</button>';
    $h .= '<button type="button" class="btn" data-zgody="save" hidden>' . $t('cookies.save', 'Zapisz wybór') . '</button>';
    $h .= '</div></div></div>';
    return $h;
}

/** Le lien « Ustawienia cookies » du pied de page, seulement s'il y a une bannière. */
function ads_footer_link(array $S): string {
    $k = function_exists('wsm_ads_kategorie') ? wsm_ads_kategorie(ads_cfg()) : [];
    if (!$k) return '';
    return '<button type="button" class="foot-cookies" data-zgody="open">' . e((string) ($S['cookies.footer'] ?? 'Ustawienia cookies')) . '</button>';
}

// ---------------------------------------------------------------------------
//  LES DEUX MODES ET TROOP (design system → « tryby », « asystent »,
//  « rozwiazania ») : une boutique qui les demande (MyCobotBuddy) a, dans
//  l'en-tête, « Kupuj » (l'accueil : la barre de recherche de son assistant,
//  des filtres, la grille, le panier toujours visible) et « Rozwiązania i
//  SaaS » (/rozwiazania : des kits à acheter d'un coup, le SaaS, l'intégration).
//  Les autres boutiques ne voient rien changer.
// ---------------------------------------------------------------------------
function tryby_on(): bool {
    return funkcja_on('tryby', function_exists('wsm_ds') && !empty(wsm_ds()['tryby']));
}

/** Le nom de l'assistant de la marque (« Troop »), sinon celui de la boutique. */
function troop_nazwa(array $S): string {
    $a = function_exists('wsm_ds') ? (wsm_ds()['asystent'] ?? null) : null;
    return is_string($a) && $a !== '' ? $a : (string) ($S['brand'] ?? '');
}

/** Un libellé de la boutique, avec {nazwa} remplacé par le nom de l'assistant. */
function troop_t(array $S, string $k, string $defaut): string {
    return str_replace('{nazwa}', troop_nazwa($S), (string) ($S[$k] ?? $defaut));
}

/** Minuscules sans accents : « Paletyzacja » et « paletyzacja », « Chwytaki » et « chwytaki » se trouvent. */
function troop_norm(string $s): string {
    $s = mb_strtolower($s, 'UTF-8');
    return strtr($s, ['ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
                      'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', '—' => ' ', '–' => ' ']);
}

/**
 * LA RECHERCHE DE TROOP : rapide, sans service extérieur. Un code exact
 * (COB-P15) l'emporte ; sinon un produit dont le nom, le sous-titre, le rayon
 * ou le code contiennent TOUS les mots ; à défaut, ceux qui en contiennent le
 * plus. Les mots d'une lettre et les nombres seuls (« 18 kg ») ne départagent
 * rien et ne comptent pas.
 */
function troop_szukaj(array $products, string $q, ?int &$jakosc = null): array {
    // $jakosc : 2 = la question est comprise en entier (un code exact, ou
    // TOUS ses mots trouvés), 1 = en partie, 0 = rien. Troop en tire son humeur.
    $jakosc = 0;
    $nq = trim(troop_norm($q));
    if ($nq === '') return [];
    foreach ($products as $p) if (troop_norm((string) ($p['sku'] ?? '')) === $nq || troop_norm((string) $p['id']) === $nq) { $jakosc = 2; return [$p]; }
    $mots = array_values(array_filter(preg_split('/[^\p{L}\p{N}-]+/u', $nq) ?: [], fn($m) => mb_strlen($m) >= 3 && !ctype_digit($m)));
    if (!$mots) return [];
    $scores = [];
    foreach ($products as $i => $p) {
        $tas = troop_norm(implode(' ', [$p['name'], $p['subtitle'] ?? '', $p['category'] ?? '', $p['sku'] ?? '', $p['id']]));
        $n = 0;
        foreach ($mots as $m) {
            // « kartonów » trouve « kartony » : on compare la racine (le mot sans ses 2 dernières lettres).
            $racine = mb_strlen($m) > 5 ? mb_substr($m, 0, -2) : $m;
            if (str_contains($tas, $racine)) $n++;
        }
        if ($n > 0) $scores[$i] = $n;
    }
    if (!$scores) return [];
    $max = max($scores);
    $jakosc = $max === count($mots) ? 2 : 1;
    $garde = array_filter($scores, fn($n) => $n === $max || ($max === count($mots) ? false : $n >= max(1, $max - 1)));
    arsort($garde);
    return array_map(fn($i) => $products[$i], array_keys($garde));
}

/**
 * Les kits du design system (ds.json → « rozwiazania ») : un nom, une phrase,
 * des produits du catalogue, des mots qui les appellent. Un produit absent
 * de la vitrine (éteint, supprimé) sort du kit ; un kit vide disparaît.
 */
function troop_zestawy(array $products, string $lang): array {
    $par = [];
    foreach ($products as $p) $par[(string) $p['id']] = $p;
    $out = [];
    foreach ((array) (function_exists('wsm_ds') ? (wsm_ds()['rozwiazania'] ?? []) : []) as $z) {
        $items = array_values(array_filter(array_map(fn($id) => $par[(string) $id] ?? null, (array) ($z['produkty'] ?? []))));
        if (!$items) continue;
        $txt = fn($v) => is_array($v) ? (string) ($v[$lang] ?? $v['pl'] ?? reset($v)) : (string) $v;
        // Un « asystent zawodowy » (assistant métier) porte en plus son poste
        // (« rola »), sa branche (« branza ») et les produits qui sont sa
        // couche logicielle (« ai »), marqués comme tels sur la page.
        $out[] = ['id' => (string) ($z['id'] ?? ''), 'nazwa' => $txt($z['nazwa'] ?? ''), 'opis' => $txt($z['opis'] ?? ''),
                  'rola' => isset($z['rola']) ? $txt($z['rola']) : '', 'branza' => (string) ($z['branza'] ?? ''),
                  'ai' => array_map('strval', (array) ($z['ai'] ?? [])),
                  'slowa' => array_map('troop_norm', (array) ($z['slowa'] ?? [])), 'produkty' => $items,
                  'suma' => array_sum(array_map(fn($p) => (int) $p['price'], $items))];
    }
    return $out;
}

/** Les branches des assistants métier (ds.json → « branze ») : id → nom dans la langue. */
function troop_branze(string $lang): array {
    $out = [];
    foreach ((array) (function_exists('wsm_ds') ? (wsm_ds()['branze'] ?? []) : []) as $b) {
        $n = $b['nazwa'] ?? '';
        $out[(string) ($b['id'] ?? '')] = is_array($n) ? (string) ($n[$lang] ?? $n['pl'] ?? reset($n)) : (string) $n;
    }
    return $out;
}

/** Le kit qu'une question appelle (« paletyzacja kartonów » → Paletyzacja), sinon null. */
function troop_zestaw_dla(array $zestawy, string $q): ?array {
    // UN MOT DU KIT COMPTE S'IL OUVRE UN MOT DE LA QUESTION (5 lettres et plus :
    // « souda » pour « soudage ») ou s'il EST le mot, au pluriel près (4 lettres
    // et moins : « cnc », « four », « tri ») ; une expression (« machine
    // tending ») compte telle quelle. Avant, « piec » (four, en polonais)
    // reconnaissait « pièces », et « kit » chaque « kit de démarrage ». Le kit
    // qui réunit le plus de preuves l'emporte ; à égalité, l'ordre du design system.
    $nq = trim(troop_norm($q));
    if ($nq === '') return null;
    $mots = preg_split('/[^\p{L}\p{N}-]+/u', $nq) ?: [];
    $best = null; $bestScore = 0;
    foreach ($zestawy as $z) {
        $score = 0;
        foreach ($z['slowa'] as $s) {
            $s = trim((string) $s);
            if ($s === '') continue;
            if (str_contains($s, ' ')) { if (str_contains($nq, $s)) $score += mb_strlen($s); continue; }
            $n = mb_strlen($s);
            foreach ($mots as $w) {
                if ($w === '') continue;
                if ($n >= 5 ? str_starts_with($w, $s) : in_array($w, [$s, $s . 's', $s . 'x', $s . 'en', $s . 'e'], true)) { $score += $n; break; }
            }
        }
        if ($score > $bestScore) { $best = $z; $bestScore = $score; }
    }
    return $best;
}

/** Le formulaire qui met un kit entier au panier, le même chemin que « Dodaj do koszyka ». */
function troop_zestaw_form(array $z, string $label, string $class = 'btn btn--brand btn--sm'): string {
    $h = '<form method="post" action="' . e(u('koszyk')) . '" data-add ' . (in_array(true, array_column($z['produkty'], 'is_frozen'), true) ? 'data-frozen' : '') . ' data-cena="' . (int) $z['suma'] . '">' . csrf_field();
    foreach ($z['produkty'] as $p) $h .= '<input type="hidden" name="zestaw[]" value="' . e((string) $p['id']) . '">';
    return $h . '<button class="' . e($class) . '" type="submit">' . e($label) . '</button></form>';
}

/** Une ligne de résultat : vignette, nom, prix, « + ». */
function troop_wiersz(array $p, array $S): string {
    return '<div class="troop-wiersz"><a class="troop-wiersz-link" href="' . e(u('p/' . $p['slug'])) . '">'
         . product_visual($p, 'troop-foto') . '<span><b>' . e((string) $p['name']) . '</b><small>' . e((string) ($p['subtitle'] ?: $p['category'])) . '</small></span></a>'
         . '<span class="troop-cena">' . e(cena((int) $p['price'])) . cena_jednostka($p) . '</span>'
         . '<form method="post" action="' . e(u('koszyk')) . '" data-add ' . (!empty($p['is_frozen']) ? 'data-frozen' : '') . ' data-cena="' . (int) $p['price'] . '">' . csrf_field()
         . '<input type="hidden" name="add" value="' . e((string) $p['id']) . '"><input type="hidden" name="qty" value="1">'
         . '<button class="btn btn--brand btn--sm" type="submit" aria-label="' . e(($S['product.add'] ?? '') . ': ' . $p['name']) . '">+</button></form></div>';
}

/**
 * L'HUMEUR DE TROOP SELON SA RÉPONSE (29/11/2026 : « un des 5 profils de
 * Troop, de très content à pas très content ») : « ravi » quand un kit tout
 * prêt répond, « content » quand toute la question est trouvée, « moze »
 * (peut-être) quand une partie seulement l'est, « confus » quand la question
 * n'a aucun mot qu'il puisse chercher (« ab », « 18 kg »), « decu » quand il
 * ne trouve rien. Le design system dessine chacun (.troop-postac[data-humor]).
 */
function troop_humor(bool $kit, int $jakosc, string $q): string {
    if ($kit) return 'ravi';
    if ($jakosc >= 2) return 'content';
    if ($jakosc === 1) return 'moze';
    $mots = array_filter(preg_split('/[^\p{L}\p{N}-]+/u', troop_norm($q)) ?: [], fn($m) => mb_strlen($m) >= 3 && !ctype_digit($m));
    return $mots ? 'decu' : 'confus';
}

/** L'humeur seule, pour le personnage de la barre quand la page arrive déjà avec une question. */
function troop_humor_dla(array $products, string $q, string $lang): string {
    if (trim($q) === '') return 'salut';
    troop_szukaj($products, $q, $jakosc);
    return troop_humor(troop_zestaw_dla(troop_zestawy($products, $lang), $q) !== null, (int) $jakosc, $q);
}

/**
 * LA RÉPONSE DE TROOP sous la barre : une phrase, le kit que la question
 * appelle (à ajouter d'un coup), puis les produits trouvés (huit au plus) et
 * le lien vers tous. Rien trouvé : il le dit, et donne le chemin du contact.
 * Servie dans la page (?q=…) ET en fragment pour la recherche instantanée.
 */
function troop_wyniki_html(array $products, string $q, array $S, string $lang): string {
    $q = trim($q);
    if ($q === '') return '';
    $trouves = troop_szukaj($products, $q, $jakosc);
    $kit = troop_zestaw_dla(troop_zestawy($products, $lang), $q);
    $humor = troop_humor($kit !== null, (int) $jakosc, $q);
    $h = '<div class="troop-odp" data-humor="' . $humor . '">';
    if (!$trouves && !$kit) {
        $zdanie = $humor === 'confus'
            ? troop_t($S, 'troop.unclear', 'Nie do końca rozumiem. Napisz, do czego potrzebujesz cobota, albo podaj kod produktu (np. COB-P15).')
            : troop_t($S, 'troop.none', 'Nic nie znalazłem. Opisz, czego potrzebujesz, odpowiemy tego samego dnia roboczego.');
        return $h . '<p class="troop-dymek"><b>' . e(troop_nazwa($S)) . ':</b> ' . e($zdanie)
             . ' <a href="' . e(u('kontakt', ['temat' => 'wspolpraca'])) . '">' . e(troop_t($S, 'troop.contact', 'Napisz do nas')) . ' ›</a></p></div>';
    }
    $h .= '<div class="troop-dymek"><b>' . e(troop_nazwa($S)) . ':</b> ';
    if ($kit) {
        $h .= e(str_replace(['{zestaw}', '{suma}'], [$kit['nazwa'], cena_suma(array_map(fn($p) => (int) $p['price'], $kit['produkty']))], troop_t($S, 'troop.kit', 'Do tego polecam zestaw „{zestaw}”: {suma}.')))
            . '<span class="troop-kit-lista">' . e(implode(' + ', array_map(fn($p) => (string) $p['name'], $kit['produkty']))) . '</span>'
            . '<span class="troop-kit-akcje">' . troop_zestaw_form($kit, str_replace('{n}', (string) count($kit['produkty']), troop_t($S, 'troop.kit_add', 'Dodaj zestaw ({n}) do koszyka')))
            . '<a href="' . e(u('rozwiazania')) . '#' . e($kit['id']) . '">' . e(troop_t($S, 'troop.kit_more', 'Szczegóły rozwiązania')) . ' ›</a></span>';
    } else {
        $h .= e(str_replace('{n}', (string) count($trouves), $humor === 'moze'
            ? troop_t($S, 'troop.partial', 'To może być to, {n} podobnych. Dodaj jednym kliknięciem albo doprecyzuj pytanie.')
            : troop_t($S, 'troop.found', 'Znalazłem {n}, dodaj jednym kliknięciem.')));
    }
    $h .= '</div>';
    if ($trouves) {
        $h .= '<div class="troop-lista">';
        foreach (array_slice($trouves, 0, 8) as $p) $h .= troop_wiersz($p, $S);
        $h .= '</div>';
        if (count($trouves) > 8) $h .= '<a class="troop-wszystkie" href="' . e(u('', ['q' => $q])) . '#katalog">' . e(str_replace('{n}', (string) count($trouves), troop_t($S, 'troop.all', 'Pokaż wszystkie ({n}) w katalogu'))) . ' ›</a>';
    }
    return $h . '</div>';
}

/**
 * LE PANIER TOUJOURS VISIBLE du mode « Kupuj » : les lignes, le total, la
 * caisse. Les montants viennent du devis du serveur (wsm_shop_quote), jamais
 * du navigateur ; shop.js le redemande après chaque ajout (?koszyk_mini=1).
 */
function mini_koszyk_html(PDO $pdo, array $cart, array $S, string $lang): string {
    $h = '<div class="mini-koszyk" data-mini-koszyk><h2>' . e($S['cart.title'] ?? 'Koszyk') . '</h2>';
    $items = cart_items($cart);
    if (!$items) return $h . '<p class="muted">' . e(troop_t($S, 'mini.empty', 'Koszyk jest pusty. Dodaj produkt z listy albo zapytaj {nazwa}.')) . '</p></div>';
    try { [$q, ] = wsm_shop_quote($pdo, $items, 'inpost_locker', $lang); } catch (Throwable $e) { $q = ['lines' => [], 'items_gross' => 0]; }
    foreach ((array) $q['lines'] as $l) {
        $h .= '<div class="mini-wiersz"><span><b>' . e((string) $l['name']) . '</b><small>' . (int) $l['qty'] . ' × ' . e(zl((int) $l['unit_gross'])) . '</small></span>'
            . '<b class="mini-kwota">' . e(zl((int) $l['line_gross'])) . '</b></div>';
    }
    return $h . '<div class="mini-razem"><span>' . e(troop_t($S, 'mini.total', 'Razem')) . '</span><b>' . e(zl((int) ($q['items_gross'] ?? 0))) . '</b></div>'
         . '<a class="btn btn--brand btn--block" href="' . e(u('koszyk')) . '">' . e($S['cart.checkout'] ?? 'Przejdź do kasy') . '</a></div>';
}

/**
 * L'assistant d'achat pas à pas (rayon → sorte → modèle → quantité → panier).
 * $o : « kategorie » (tous les rayons, traduits), « produkty », et en option
 * « top » (les rayons de la première étape ; par défaut ceux du haut),
 * « strona » (la page des liens ; '' = l'accueil), « stale » (paramètres à
 * garder dans les liens), « id » (l'ancre, « asystent ») et « wariant »
 * (classe asystent--<wariant> : l'habit que le design system lui donne).
 */
function asystent_html(array $o, array $S): string {
    $kategorie = (array) ($o['kategorie'] ?? []);
    $asProd    = (array) ($o['produkty'] ?? []);
    $strona    = (string) ($o['strona'] ?? '');
    $stale     = (array) ($o['stale'] ?? []);
    $id        = (string) ($o['id'] ?? 'asystent');
    $wariant   = (string) ($o['wariant'] ?? '');
    ob_start(); ?>
  <?php // L'ASSISTANT D'ACHAT, PAS À PAS : sous la photo de l'accueil (Układ
        // strony → « asystent ») et, d'une autre couleur, en tête de la page
        // Rozwiązania i SaaS (sur ses seuls rayons : SaaS, intégration…).
        // une FRISE HORIZONTALE, rayon, sorte (sous-rayon), modèle, quantité,
        // et sous elle les choix de l'étape en cours ; au bout, le panier.
        // Le personnage de la marque (Troop chez MyCobotBuddy) se tient au-dessus
        // de l'étape en cours et change d'humeur en chemin : le design system
        // le dessine (.asystent-postac[data-krok]), shop.css le cache ailleurs.
        // Des LIENS, pas du JavaScript : chaque choix est une adresse
        // (?as=…&ar=…&ap=…#asystent) qui marche partout et revient avec
        // « précédent ». L'ajout est le formulaire des cartes du catalogue :
        // avec JavaScript le client reste ici et peut continuer ; sans, il
        // arrive dans son panier. Un choix inconnu (lien périmé, rayon éteint)
        // retombe sur l'étape d'avant, jamais sur une erreur.
        $asIds  = fn(array $l) => array_map(fn($c) => (int) $c['id'], $l);
        $asTop  = isset($o['top']) ? array_values((array) $o['top'])
                : array_values(array_filter($kategorie, fn($c) => (int) $c['parent_id'] === 0));
        $asK = (int) ($_GET['as'] ?? 0);
        if (!in_array($asK, $asIds($asTop), true)) $asK = 0;
        $asPod = $asK ? array_values(array_filter($kategorie, fn($c) => (int) $c['parent_id'] === $asK)) : [];
        // Un rayon qui a des sous-rayons ET ses propres produits : ceux-là
        // passent par une sorte « Inne », sinon l'assistant ne les montrerait pas.
        $asWlasne = $asK ? count(array_filter($asProd, fn($p) => (int) $p['category_id'] === $asK)) : 0;
        if ($asPod && $asWlasne) $asPod[] = ['id' => $asK, 'name' => (string) ($S['asystent.other'] ?? 'Inne'), 'parent_id' => $asK, 'ile' => $asWlasne];
        $asR = (int) ($_GET['ar'] ?? 0);
        if (!in_array($asR, $asIds($asPod), true)) $asR = 0;
        $asLisc = $asPod ? $asR : $asK;
        $asModele = $asLisc ? array_values(array_filter($asProd, fn($p) => (int) $p['category_id'] === $asLisc)) : [];
        $asP = null;
        foreach ($asModele as $m) if ((string) $m['id'] === (string) ($_GET['ap'] ?? '')) $asP = $m;
        $asQ = fn(array $q) => u($strona, array_filter($q + $stale, fn($v) => $v !== 0 && $v !== '')) . '#' . $id;
        $asNazwa = is_string(wsm_ds()['asystent'] ?? null) ? (string) wsm_ds()['asystent'] : (string) ($S['brand'] ?? '');
        $asT = fn(string $k, string $d) => str_replace('{nazwa}', $asNazwa, (string) ($S[$k] ?? $d));
        $asNom = function (array $l, int $id): string { foreach ($l as $c) if ((int) $c['id'] === $id) return (string) $c['name']; return ''; };
        // Les étapes de la frise. La sorte n'existe que si le rayon a des
        // sous-rayons ; tant qu'aucun rayon n'est choisi, on la montre à venir.
        $asKroki = [['k' => 'kategoria', 'l' => $asT('asystent.step_category', 'Czego potrzebujesz?'), 'v' => $asNom($asTop, $asK), 'href' => $asQ([])]];
        if (!$asK || $asPod) $asKroki[] = ['k' => 'rodzaj', 'l' => $asT('asystent.step_type', 'Jaki rodzaj?'), 'v' => $asNom($asPod, $asR), 'href' => $asK ? $asQ(['as' => $asK]) : ''];
        $asKroki[] = ['k' => 'model', 'l' => $asT('asystent.step_model', 'Który model?'), 'v' => $asP ? (string) $asP['name'] : '', 'href' => $asLisc ? $asQ(['as' => $asK, 'ar' => $asR]) : ''];
        $asKroki[] = ['k' => 'ilosc', 'l' => $asT('asystent.step_qty', 'Ile sztuk?'), 'v' => '', 'href' => ''];
        $asTeraz = !$asK ? 'kategoria' : ($asPod && !$asR ? 'rodzaj' : (!$asP ? 'model' : 'ilosc'));
        $asIdx = (int) array_search($asTeraz, array_column($asKroki, 'k'), true); ?>
  <section class="wrap asystent<?= $wariant !== '' ? ' asystent--' . e($wariant) : '' ?>" id="<?= e($id) ?>" aria-labelledby="<?= e($id) ?>-h">
    <div class="asystent-in">
      <div class="asystent-glowa">
        <h2 id="<?= e($id) ?>-h"><?= e($asT('asystent.title', 'Asystent {nazwa}')) ?></h2>
        <p><?= e($asT('asystent.sub', 'Wybierz kategorię, rodzaj i model, {nazwa} doda je do koszyka.')) ?></p>
        <?php if ($asK): ?><a class="asystent-reset" href="<?= e($asQ([])) ?>"><?= e($asT('asystent.reset', 'Zacznij od nowa')) ?></a><?php endif; ?>
      </div>
      <ol class="asystent-tor">
        <?php foreach ($asKroki as $i => $kr):
              $stan = $i < $asIdx ? 'is-zrobiony' : ($i === $asIdx ? 'is-teraz' : 'is-potem'); ?>
        <li class="asystent-etap <?= $stan ?>"<?= $i === $asIdx ? ' aria-current="step"' : '' ?>>
          <?php if ($i === $asIdx): ?><span class="asystent-postac" data-krok="<?= e($kr['k']) ?>" aria-hidden="true"></span><?php endif; ?>
          <?php if ($i < $asIdx && $kr['href'] !== ''): ?><a href="<?= e($kr['href']) ?>"><?php endif; ?>
          <span class="asystent-nr"><?= $i + 1 ?></span>
          <span class="asystent-etap-txt"><b><?= e($kr['l']) ?></b><?php if ($kr['v'] !== ''): ?><small><?= e($kr['v']) ?></small><?php endif; ?></span>
          <?php if ($i < $asIdx && $kr['href'] !== ''): ?></a><?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ol>
      <div class="asystent-teraz">
        <?php if ($asTeraz === 'kategoria' || $asTeraz === 'rodzaj'):
              $asLista = $asTeraz === 'kategoria' ? $asTop : $asPod; ?>
        <div class="asystent-opcje">
          <?php foreach ($asLista as $c):
                $href = $asTeraz === 'kategoria' ? $asQ(['as' => (int) $c['id']]) : $asQ(['as' => $asK, 'ar' => (int) $c['id']]); ?>
          <a href="<?= e($href) ?>"><?= e((string) $c['name']) ?><i><?= (int) $c['ile'] ?></i></a>
          <?php endforeach; ?>
        </div>
        <?php elseif ($asTeraz === 'model'): ?>
        <div class="asystent-modele">
          <?php foreach ($asModele as $m): ?>
          <a class="asystent-model" href="<?= e($asQ(['as' => $asK, 'ar' => $asR, 'ap' => (string) $m['id']])) ?>">
            <?= product_visual($m, 'asystent-foto') ?>
            <b><?= e((string) $m['name']) ?></b>
            <span><?= e(cena((int) $m['price'])) ?><?= cena_jednostka($m) ?></span>
          </a>
          <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="asystent-koszyk">
          <a class="asystent-model on" href="<?= e(u('p/' . $asP['slug'])) ?>">
            <?= product_visual($asP, 'asystent-foto') ?>
            <b><?= e((string) $asP['name']) ?></b>
            <span><?= e(cena((int) $asP['price'])) ?><?= cena_jednostka($asP) ?></span>
          </a>
          <form method="post" action="<?= e(u('koszyk')) ?>" data-add <?= !empty($asP['is_frozen']) ? 'data-frozen' : '' ?> data-cena="<?= (int) $asP['price'] ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="add" value="<?= e((string) $asP['id']) ?>">
            <label class="sr-only" for="<?= e($id) ?>-ile"><?= e($asT('asystent.step_qty', 'Ile sztuk?')) ?></label>
            <input id="<?= e($id) ?>-ile" name="qty" type="number" inputmode="numeric" min="1" max="<?= (int) WSM_SHOP_MAX_QTY ?>" value="1">
            <button class="btn btn--brand" type="submit"><?= e($S['product.add'] ?? '') ?></button>
          </form>
          <span class="asystent-linki">
            <a href="<?= e(u('koszyk')) ?>"><?= e($asT('asystent.cart', 'Zobacz koszyk')) ?></a>
            <a href="<?= e($asQ([])) ?>"><?= e($asT('asystent.more', 'Dodaj kolejny produkt')) ?></a>
          </span>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </section>
  <?php return (string) ob_get_clean();
}

// ---------------------------------------------------------------------------
//  « UMÓW ROZMOWĘ » (php-api/rozmowy.php) : le bouton de l'assistant dans le
//  coin haut à droite de l'en-tête, visible partout, l'en-tête restant collé
//  en haut, la fenêtre qu'il ouvre, et la page /rozmowa qui fait la même
//  chose sans JavaScript. Allumé par le design system (ds.json → « rozmowa »).
// ---------------------------------------------------------------------------
// ---------------------------------------------------------------------------
//  TRYB CIEMNY / JASNY (29/11/2026 : « un toggle dark / light »). Le design
//  system qui a une palette sombre le dit (ds.json → « motyw_ciemny ») ; le
//  choix du visiteur vit dans un cookie « motyw », lu AVANT d'écrire la page :
//  <html data-motyw="ciemny"> part avec le premier octet, sans éclair blanc.
// ---------------------------------------------------------------------------
function motyw_on(): bool {
    return funkcja_on('motyw_ciemny', function_exists('wsm_ds') && !empty(wsm_ds()['motyw_ciemny']));
}

/** « ciemny » ou « jasny » (le défaut : la boutique telle qu'elle a été dessinée). */
function motyw(): string {
    return motyw_on() && (($_COOKIE['motyw'] ?? '') === 'ciemny') ? 'ciemny' : 'jasny';
}

/** Le bouton lune / soleil de l'en-tête. Sans JavaScript, un lien ?motyw=… ; avec, la page bascule sur place. */
function motyw_przycisk_html(array $S): string {
    if (!motyw_on()) return '';
    $ciemny = motyw() === 'ciemny';
    $cel = $ciemny ? 'jasny' : 'ciemny';
    $self = strtok((string) ($_SERVER['REQUEST_URI'] ?? u()), '?');
    $q = $_GET; $q['motyw'] = $cel;
    $lab = fn(string $k) => troop_t($S, 'motyw.' . $k, $k === 'ciemny' ? 'Tryb ciemny' : 'Tryb jasny');
    return '<a class="motyw-btn" href="' . e($self . '?' . http_build_query($q)) . '" data-motyw-toggle role="button"'
         . ' aria-pressed="' . ($ciemny ? 'true' : 'false') . '" aria-label="' . e($lab('ciemny')) . '" title="' . e($lab($cel)) . '"'
         . ' data-l-ciemny="' . e($lab('ciemny')) . '" data-l-jasny="' . e($lab('jasny')) . '">'
         . '<svg class="motyw-ks" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5Z"/></svg>'
         . '<svg class="motyw-sl" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>'
         . '</a>';
}

function rozmowa_on(): bool {
    return funkcja_on('rozmowa', function_exists('wsm_ds') && !empty(wsm_ds()['rozmowa']));
}

/** Le texte d'une erreur de la demande, dans la langue du visiteur. */
function rozmowa_blad(array $S, string $cle): string {
    $map = ['name' => 'err_name', 'phone' => 'err_phone', 'email' => 'err_email', 'consent' => 'err_consent', '_limit' => 'err_limit'];
    $k = 'rozmowa.' . ($map[$cle] ?? 'err_retry');
    $def = ['rozmowa.err_name' => 'Podaj imię.', 'rozmowa.err_phone' => 'Podaj poprawny numer telefonu.',
            'rozmowa.err_email' => 'Podaj poprawny adres e-mail.', 'rozmowa.err_consent' => 'Zaznacz zgodę, żebyśmy mogli się z Tobą skontaktować.',
            'rozmowa.err_limit' => 'Zbyt wiele próśb, spróbuj za godzinę.', 'rozmowa.err_retry' => 'Coś poszło nie tak. Spróbuj jeszcze raz.'];
    return troop_t($S, $k, $def[$k] ?? '');
}

/**
 * Le formulaire de la demande, le même dans la fenêtre et sur la page.
 * Trois façons d'être joint (téléphone, SMS, e-mail) ; le numéro est demandé
 * pour les deux premières, l'adresse pour la troisième. Mêmes garde-fous que
 * le contact : piège, jeton horodaté signé, et le jeton anti-CSRF.
 */
function rozmowa_form_html(array $S, array $v = [], array $err = [], string $idp = 'rz'): string {
    require_once $GLOBALS['WSM_API_DIR'] . '/contact.php';
    $kanal = in_array($v['kanal'] ?? '', ['tel', 'sms', 'mail'], true) ? $v['kanal'] : 'tel';
    $t = fn(string $k, string $d) => troop_t($S, 'rozmowa.' . $k, $d);
    $pole = function (string $name, string $label, string $type, string $auto, bool $req) use ($v, $err, $S, $idp): string {
        $id = $idp . '-' . $name; $e = isset($err[$name]) ? rozmowa_blad($S, $name) : '';
        return '<p class="field' . ($e ? ' has-error' : '') . '" data-pole="' . e($name) . '"><label for="' . e($id) . '">' . e($label)
             . '<span class="rozmowa-req" aria-hidden="true"' . ($req ? '' : ' hidden') . '> *</span></label>'
             . '<input id="' . e($id) . '" name="' . e($name) . '" type="' . e($type) . '" autocomplete="' . e($auto) . '"'
             . ($type === 'tel' ? ' inputmode="tel" maxlength="24"' : ' maxlength="190"') . ($req ? ' required' : '')
             . ' value="' . e((string) ($v[$name] ?? '')) . '"' . ($e ? ' aria-invalid="true"' : '') . '>'
             . '<small class="err" data-blad' . ($e ? '' : ' hidden') . '>' . e($e) . '</small></p>';
    };
    $h = '<form class="checkout-form rozmowa-form" method="post" action="' . e(u('rozmowa')) . '" novalidate data-rozmowa-form>'
       . csrf_field() . '<input type="hidden" name="_ts" value="' . e(wsm_contact_stamp()) . '">'
       . '<div class="hp" aria-hidden="true"><label for="' . e($idp) . '-firma_www">Nie wypełniaj tego pola</label>'
       . '<input type="text" id="' . e($idp) . '-firma_www" name="firma_www" tabindex="-1" autocomplete="off" value=""></div>'
       . '<p class="rozmowa-ogolny err" data-blad-ogolny' . (array_intersect_key($err, ['_limit' => 1, '_bot' => 1, '_db' => 1, 'csrf' => 1]) ? '' : ' hidden') . '>'
       . e(isset($err['_limit']) ? rozmowa_blad($S, '_limit') : rozmowa_blad($S, '_retry')) . '</p>'
       . '<fieldset class="rozmowa-kanaly"><legend>' . e($t('kanal', 'Jak mamy się z Tobą skontaktować?')) . '</legend><div class="rozmowa-seg">';
    foreach (['tel' => $t('kanal_tel', 'Telefon'), 'sms' => $t('kanal_sms', 'SMS'), 'mail' => $t('kanal_mail', 'E-mail')] as $k => $label) {
        $h .= '<label><input type="radio" name="kanal" value="' . $k . '"' . ($kanal === $k ? ' checked' : '') . '><span>' . e($label) . '</span></label>';
    }
    $h .= '</div></fieldset>'
        . $pole('name', $t('imie', 'Imię'), 'text', 'name', true)
        . $pole('phone', $t('telefon', 'Telefon'), 'tel', 'tel', $kanal !== 'mail')
        . $pole('email', $t('email', 'E-mail'), 'email', 'email', $kanal === 'mail')
        . '<p class="field"><label for="' . e($idp) . '-temat">' . e($t('temat', 'W jakiej sprawie? (opcjonalnie)')) . '</label>'
        . '<textarea id="' . e($idp) . '-temat" name="temat" rows="2" maxlength="600">' . e((string) ($v['temat'] ?? '')) . '</textarea></p>'
        . '<p class="field' . (isset($err['consent']) ? ' has-error' : '') . '" data-pole="consent"><label class="check" for="' . e($idp) . '-consent">'
        . '<input type="checkbox" id="' . e($idp) . '-consent" name="consent" value="1"' . (!empty($v['consent']) ? ' checked' : '') . '>'
        . '<span>' . e($t('zgoda', 'Zgadzam się na kontakt w sprawie mojej prośby, telefonicznie, SMS-em lub e-mailem.')) . '</span></label>'
        . '<small class="err" data-blad' . (isset($err['consent']) ? '' : ' hidden') . '>' . e(isset($err['consent']) ? rozmowa_blad($S, 'consent') : '') . '</small></p>'
        . '<button class="btn btn--brand btn--block" type="submit">' . e($t('wyslij', 'Oddzwońcie do mnie')) . '</button>'
        . '</form>';
    return $h;
}

/** Le bouton de l'en-tête : Troop qui salue, et « Umów rozmowę ». */
function rozmowa_przycisk_html(array $S): string {
    if (!rozmowa_on()) return '';
    return '<a class="troop-rdv" href="' . e(u('rozmowa')) . '" data-rozmowa aria-haspopup="dialog">'
         . '<span class="troop-postac" data-humor="salut" aria-hidden="true"></span>'
         . '<span class="troop-rdv-txt">' . e(troop_t($S, 'rozmowa.przycisk', 'Umów rozmowę')) . '</span></a>';
}

/** La fenêtre, posée une fois en bas de chaque page. */
function rozmowa_okno_html(array $S): string {
    if (!rozmowa_on()) return '';
    $t = fn(string $k, string $d) => troop_t($S, 'rozmowa.' . $k, $d);
    return '<dialog class="rozmowa-okno" id="rozmowa-okno" aria-labelledby="rozmowa-h"><div class="rozmowa-in">'
         . '<button class="rozmowa-zamknij" type="button" data-rozmowa-zamknij aria-label="' . e($t('zamknij', 'Zamknij')) . '">×</button>'
         . '<div class="rozmowa-glowa"><span class="troop-postac" data-humor="salut" aria-hidden="true"></span><div>'
         . '<h2 id="rozmowa-h">' . e($t('tytul', 'Umów rozmowę z nami')) . '</h2>'
         . '<p>' . e($t('lead', 'Oddzwonimy najszybciej, jak to możliwe. 5 minut przed rozmową dostaniesz SMS.')) . '</p></div></div>'
         . rozmowa_form_html($S, [], [], 'rzo')
         . '<div class="rozmowa-ok" data-rozmowa-ok hidden><span class="troop-postac" data-humor="ravi" aria-hidden="true"></span>'
         . '<p><b>' . e($t('ok_tytul', 'Dziękujemy!')) . '</b> ' . e($t('ok', 'Oddzwonimy najszybciej, jak to możliwe. 5 minut wcześniej dostaniesz SMS.')) . '</p>'
         . '<button class="btn btn--ghost btn--sm" type="button" data-rozmowa-zamknij>' . e($t('zamknij', 'Zamknij')) . '</button></div>'
         . '</div></dialog>';
}

// ---------------------------------------------------------------------------
//  « CZAT Z TROOPEM » (php-api/czat.php) : la bulle en bas à droite, sa
//  fenêtre, et ce que la boutique donne au modèle, le catalogue dans la
//  langue et la devise du visiteur, les kits. Le repli sans IA est la
//  recherche de Troop. Allumé par le design system (ds.json → « czat »).
// ---------------------------------------------------------------------------
function czat_on(): bool {
    return funkcja_on('czat', function_exists('wsm_ds') && !empty(wsm_ds()['czat']));
}

/** Le catalogue pour le modèle : id, nom, prix affiché (cena), rayon, sous-titre. */
function czat_katalog(array $products): array {
    $out = [];
    foreach ($products as $p) {
        $out[] = ['id' => (string) $p['id'], 'nazwa' => (string) $p['name'],
                  'cena' => cena((int) $p['price']) . trim(strip_tags(cena_jednostka($p))),
                  'rayon' => (string) ($p['category'] ?? ''), 'opis' => mb_substr((string) ($p['subtitle'] ?? ''), 0, 120)];
    }
    return $out;
}

/** Les kits pour le modèle : nom (le poste pour un assistant métier), produits, total affiché. */
function czat_kity(array $products, string $lang): array {
    $out = [];
    foreach (troop_zestawy($products, $lang) as $z) {
        $out[] = ['nazwa' => $z['rola'] !== '' ? $z['rola'] : $z['nazwa'],
                  'produkty' => array_map(fn($p) => (string) $p['id'], $z['produkty']),
                  'suma' => cena_suma(array_map(fn($p) => (int) $p['price'], $z['produkty']))];
    }
    return $out;
}

/**
 * LE REPLI, sans IA : la recherche de Troop. Un kit si la question en appelle
 * un, sinon les produits trouvés, sinon l'invitation à demander un rappel.
 * @return array{0:string, 1:array, 2:bool} [texte, ids, rozmowa]
 */
function czat_repli(array $products, string $q, array $S, string $lang): array {
    $kit = troop_zestaw_dla(troop_zestawy($products, $lang), $q);
    $trouves = troop_szukaj($products, $q, $jakosc);
    if ($kit) {
        return [str_replace(['{zestaw}', '{suma}'], [$kit['rola'] !== '' ? $kit['rola'] : $kit['nazwa'], cena_suma(array_map(fn($p) => (int) $p['price'], $kit['produkty']))],
                troop_t($S, 'troop.kit', 'Do tego polecam zestaw „{zestaw}”: {suma}.')),
                array_map(fn($p) => (string) $p['id'], array_slice($kit['produkty'], 0, 4)), false];
    }
    if ($trouves) {
        return [str_replace('{n}', (string) count($trouves), troop_t($S, (int) $jakosc >= 2 ? 'troop.found' : 'troop.partial', 'Znalazłem {n}, dodaj jednym kliknięciem.')),
                array_map(fn($p) => (string) $p['id'], array_slice($trouves, 0, 4)), false];
    }
    return [troop_t($S, 'czat.nie_wiem', 'Tego nie wiem na pewno. Zostaw numer, oddzwonimy i doradzimy.'), [], true];
}

/** La bulle et sa fenêtre, une fois en bas de chaque page. */
function czat_okno_html(array $S): string {
    if (!czat_on()) return '';
    $t = fn(string $k, string $d) => troop_t($S, 'czat.' . $k, $d);
    return '<div class="czat" data-czat data-url="' . e(u('czat')) . '" data-t="' . e(csrf_token()) . '"'
         . ' data-blad="' . e($t('blad', 'Coś poszło nie tak. Spróbuj jeszcze raz.')) . '">'
         . '<button class="czat-babel" type="button" data-czat-otworz aria-expanded="false" aria-controls="czat-panel">'
         . '<span class="troop-postac" data-humor="salut" aria-hidden="true"></span><span class="czat-babel-txt">' . e($t('przycisk', 'Zapytaj Troopa')) . '</span></button>'
         . '<section class="czat-panel" id="czat-panel" hidden aria-labelledby="czat-h">'
         . '<header class="czat-glowa"><span class="troop-postac" data-humor="salut" aria-hidden="true" data-czat-humor></span>'
         . '<div><h2 id="czat-h">' . e($t('tytul', 'Troop, asystent MyCobotBuddy')) . '</h2><small>' . e($t('ai_note', 'Odpowiada asystent AI. Ceny i szczegóły sprawdzisz na karcie produktu.')) . '</small></div>'
         . '<button type="button" class="czat-zamknij" data-czat-zamknij aria-label="' . e($t('zamknij', 'Zamknij')) . '">×</button></header>'
         . '<div class="czat-lista" data-czat-lista aria-live="polite">'
         . '<div class="czat-msg czat-msg--troop"><p>' . e($t('powitanie', 'Cześć! Jestem Troop. Powiedz, co chcesz zautomatyzować, dobiorę cobota, chwytak albo gotowy zestaw.')) . '</p></div></div>'
         . '<form class="czat-form" data-czat-form><label class="sr-only" for="czat-q">' . e($t('placeholder', 'Napisz pytanie…')) . '</label>'
         . '<input id="czat-q" name="q" type="text" maxlength="800" autocomplete="off" placeholder="' . e($t('placeholder', 'Napisz pytanie…')) . '" required>'
         . '<button class="btn btn--brand btn--sm" type="submit">' . e($t('wyslij', 'Wyślij')) . '</button></form>'
         . '<template data-czat-rozmowa><a class="czat-rozmowa" href="' . e(u('rozmowa')) . '"' . (rozmowa_on() ? ' data-rozmowa' : '') . '>'
         . e(troop_t($S, 'rozmowa.przycisk', 'Umów rozmowę')) . ' ›</a></template>'
         . '</section></div>';
}

function frozen_mark(array $item): string {
    return empty($item['is_frozen']) ? '' : '<span class="frozen-mark" role="img" aria-label="Produkt mrożony" title="Wymaga transportu mrożonego">❄︎</span>';
}
