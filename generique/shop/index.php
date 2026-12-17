<?php
// ============================================================================
//  index.php, contrôleur de la boutique Mister Szoko.
//
//  Cinq pages, toutes rendues côté serveur depuis la base :
//    /                      catalogue
//    /p/<slug>              fiche produit
//    /koszyk                panier
//    /kasa                  caisse
//    /zamowienie/<code>     confirmation et suivi
//
//  Les mutations du panier et la commande passent par de vrais formulaires
//  POST : la boutique reste utilisable si le JavaScript ne charge pas.
// ============================================================================
declare(strict_types=1);

require __DIR__ . '/lib.php';
require __DIR__ . '/seo.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/vitrine_agents.php';   // la vitrine d'agents IA (Trooper), si le design system l'allume

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
// Les pages portent le panier et l'adresse de l'acheteur : jamais de cache partagé.
header('Cache-Control: private, no-cache, must-revalidate');

try {
    $pdo = wsm_bootstrap();
} catch (Throwable $ex) {
    http_response_code(503);
    exit('Sklep chwilowo niedostępny.');
}

// DÉBRANCHÉE PAR LE SIÈGE (php-api/siec.php) : ni vitrine, ni panier, ni
// commande, ni flux produits, une page 503 qui dit « chwilowo nieczynny ».
// Les notifications de paiement passent par l'API, pas par ici : une
// commande déjà payée se termine normalement.
require_once $WSM_API_DIR . '/siec.php';
if (wsm_sklep_wylaczony() !== null) wsm_sklep_wylaczony_strona(wsm_brand_name());

// ---- Langue ----------------------------------------------------------------
//  L'ordre vient du registre des langues (i18n.php), pas d'une liste écrite
//  ici : à trois langues une constante passait, à huit elle laisse tomber les
//  cinq qu'elle ne connaît pas au même rang.
$langs = wsm_shop_available_langs($pdo);
$lang  = pick_lang($pdo);

if (isset($_GET['lang'])) {
    // ON NE REDIRIGE PLUS. Auparavant « ?lang=en » posait un cookie puis
    // renvoyait en 302 vers la même adresse sans la langue : la langue ne
    // vivait que dans le cookie, et « ?lang=en » n'était donc pas une page.
    //
    // Trois conséquences, toutes invisibles depuis un navigateur :
    //  • toute la grappe hreflang pointait sur des adresses qui redirigeaient
    //    vers UNE seule page, un moteur en conclut qu'il n'y a qu'une page,
    //    et le multilingue ne référence rien du tout ;
    //  • le sitemap listait les mêmes redirections ;
    //  • un lien « ?lang=en » partagé affichait au destinataire la langue de
    //    SON cookie, pas celle qu'on avait voulu montrer.
    //
    // La page se rend donc à son adresse, en 200. Le cookie garde le choix
    // pour la navigation suivante, et « ?lang=pl », qui ferait doublon avec
    // « / », est ramené sur « / » par la balise canonique.
    remember_lang($lang);
}
$S = wsm_shop_strings($pdo, $lang);
$cold = wsm_frozen_config($pdo);
$S['_cold'] = $cold['enabled'] ? (($cold['texts'][$lang] ?? '') ?: $cold['texts']['pl']) : '';

function frozen_notice(array $S): void {
    if ($S['_cold'] !== '') {
        echo '<p class="frozen-notice"><span aria-hidden="true">❄</span> ' . e($S['_cold']) . '</p>';
    }
}

// ---- Jeton anti-CSRF -------------------------------------------------------
function csrf_token(): string {
    static $t = null;
    if ($t !== null) return $t;
    $t = (string) ($_COOKIE['ms_csrf'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $t)) {
        $t = bin2hex(random_bytes(16));
        setcookie('ms_csrf', $t, ['expires' => time() + 86400, 'path' => shop_base() . '/',
            'httponly' => true, 'samesite' => 'Lax', 'secure' => wsm_is_https()]);
    }
    return $t;
}
function csrf_field(): string {
    return '<input type="hidden" name="_t" value="' . e(csrf_token()) . '">';
}
function csrf_ok(): bool {
    $sent = (string) ($_POST['_t'] ?? '');
    $have = (string) ($_COOKIE['ms_csrf'] ?? '');
    return $sent !== '' && $have !== '' && hash_equals($have, $sent);
}

// Le jeton doit être émis AVANT le moindre octet de page : setcookie() écrit
// un en-tête, et un en-tête ne s'ajoute plus une fois le corps commencé.
// Appelé ici, il vaut pour tous les formulaires rendus plus bas.
csrf_token();

// LA DEVISE choisie dans l'en-tête (?waluta=PLN|EUR) : gardée un an.
if (waluty_on() && in_array($_GET['waluta'] ?? '', ['PLN', 'EUR'], true)) {
    setcookie('waluta', (string) $_GET['waluta'], ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'secure' => wsm_is_https()]);
    $_COOKIE['waluta'] = (string) $_GET['waluta'];
}

// LE MODE CLAIR / SOMBRE choisi sans JavaScript (?motyw=ciemny|jasny) : gardé
// un an, et lu par layout_head avant le premier octet. Avec JavaScript, le
// bouton pose le même cookie et bascule la page sur place.
if (motyw_on() && in_array($_GET['motyw'] ?? '', ['ciemny', 'jasny'], true)) {
    setcookie('motyw', (string) $_GET['motyw'], ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'secure' => wsm_is_https()]);
    $_COOKIE['motyw'] = (string) $_GET['motyw'];
}

$seg    = route_segments();
$page   = $seg[0] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$cart   = cart_read();

// ---- Lien direct tracé : ?l=xxxxxx -----------------------------------------
//  Un lien partagé doit pouvoir DIRE ce qu'il a rapporté, sinon on reconduit
//  une campagne sans savoir si elle a vendu. Le lien peut aussi poser le code
//  de réduction annoncé dans le message : sans ça, le visiteur cherche où le
//  taper et referme l'onglet.
//
//  AUCUN PISTAGE : pas de cookie d'identification, pas d'adresse IP. On note
//  la SOURCE sur la commande, comme « vu en vitrine » sur un ticket.
if (isset($_GET[WSM_LINK_PARAM_PUB]) && $method === 'GET') {
    $lf = $WSM_API_DIR . '/links.php';
    if (is_file($lf)) {
        require_once $lf;
        $lien = wsm_link_find($pdo, (string) $_GET[WSM_LINK_PARAM_PUB]);
        if ($lien) {
            wsm_link_hit($pdo, (string) $lien['code']);
            source_write((string) $lien['code']);
            if (trim((string) $lien['kod']) !== '') voucher_write((string) $lien['kod']);
            if ((string) $lien['cible'] === 'koszyk' && trim((string) $lien['produkt']) !== '') {
                $cart[(string) $lien['produkt']] = min(WSM_SHOP_MAX_QTY,
                    ($cart[(string) $lien['produkt']] ?? 0) + 1);
                cart_write($cart);
                redirect(u('koszyk'));
            }
            if ((string) $lien['cible'] === 'produkt' && trim((string) $lien['produkt']) !== '') {
                $pr = wsm_shop_product($pdo, (string) $lien['produkt'], $lang);
                if ($pr) redirect(u('p/' . $pr['slug']));
            }
            // UN LIEN « SKLEP » POSÉ SUR UNE AUTRE PAGE Y RESTE. La newsletter
            // met ?l=nl12 sur la fiche d'un produit : renvoyer à l'accueil
            // ferait perdre au client le produit sur lequel il a cliqué. On
            // garde le chemin demandé (le nôtre, jamais une adresse tierce) et
            // on retire seulement le paramètre.
            $ici = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '');
            if ($ici !== '' && str_starts_with($ici, '/') && !str_starts_with($ici, '//') && rtrim($ici, '/') !== rtrim((string) parse_url(u(), PHP_URL_PATH), '/')) {
                $reste = $_GET;
                unset($reste[WSM_LINK_PARAM_PUB]);
                redirect($ici . ($reste ? '?' . http_build_query($reste) : ''));
            }
            redirect(u());
        }
        // Un code inconnu ne casse rien : on sert la boutique, sans source.
    }
}

// ==================== CE QUE LES MOTEURS VONT CHERCHER =======================
//  Servis avant tout le reste : ce sont des fichiers, pas des pages, ils
//  n'ont ni en-tête, ni panier, ni session à charger.
if ($page === 'robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo seo_robots_txt();
    exit;
}

if ($page === 'sitemap.xml') {
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    // Le catalogue, puis chaque produit visible. Les pages personnelles n'y
    // sont pas : elles portent un `noindex`, et les lister ici reviendrait à
    // signaler leur existence à un robot pour lui demander de les ignorer.
    $urls = [['path' => '/', 'priority' => '1.0'],
             ['path' => '/kontakt', 'priority' => '0.5'],
             ['path' => '/zwroty', 'priority' => '0.4']];
    $wszystkie = wsm_shop_products($pdo, $lang);
    if (tryby_on()) $urls[] = ['path' => '/rozwiazania', 'priority' => '0.8'];
    // Les rayons : des pages d'entrée à part entière (?k=…), comme les
    // collections d'une boutique en ligne.
    foreach (wsm_shop_categories($pdo, $S) as $kc) {
        $urls[] = ['path' => '/', 'q' => ['k' => (int) $kc['id']], 'priority' => '0.7'];
    }
    foreach ($wszystkie as $prod) {
        if (($prod['slug'] ?? '') === '') continue;
        $zdj = array_values(array_filter(array_merge([(string) ($prod['image'] ?? '')], array_map('strval', (array) ($prod['galeria'] ?? [])))));
        $urls[] = ['path' => '/p/' . $prod['slug'], 'priority' => '0.8', 'images' => $zdj];
    }
    // Les pages publiées depuis Strony : indexables, donc listées.
    if (function_exists('wsm_page_sitemap')) {
        foreach (wsm_page_sitemap($pdo) as $sl) $urls[] = ['path' => '/' . $sl, 'priority' => '0.6'];
    }
    // Les formulaires actifs (hurt, próbki, warsztaty…) : ce sont des pages
    // d'entrée pour les professionnels qui cherchent un fournisseur.
    if (is_file($WSM_API_DIR . '/formularze.php')) {
        require_once $WSM_API_DIR . '/formularze.php';
        foreach (wsm_forms_sitemap($pdo) as $sl) $urls[] = ['path' => '/f/' . $sl, 'priority' => '0.6'];
    }
    echo seo_sitemap($urls, $langs, WSM_SHOP_DEFAULT_LANG);
    exit;
}

// LE FLUX PRODUITS, Google Merchant Center (onglet Zakupy) et catalogue Meta
// (boutique Facebook et Instagram) le relisent chaque jour à cette adresse.
// Même source que les pages : le prix du flux est le prix affiché.
if ($page === 'feed' && ($seg[1] ?? '') === 'produkty.xml') {
    require_once $WSM_API_DIR . '/mediateka.php';      // versions JPEG des photos
    $base = seo_origin() !== '' ? seo_origin() . shop_base() : wsm_shop_base_url();
    $fl = in_array((string) ($_GET['lang'] ?? ''), $langs, true) ? (string) $_GET['lang'] : WSM_SHOP_DEFAULT_LANG;
    $feed = wsm_feed_produkty($pdo, $fl, $base);
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=1800');
    // Un fichier pour les robots des places de marché, pas une page à
    // indexer : il dupliquerait chaque fiche produit dans les résultats.
    header('X-Robots-Tag: noindex');
    echo wsm_feed_xml($feed['items'], (string) ($S['brand'] ?? 'Szoko Shop'), $base . '/');
    exit;
}

/**
 * Le bloc « może się przydać ».
 *
 * CHAQUE CARTE PORTE SA SOURCE : « często kupowane razem » n'est écrit que
 * sous des produits réellement vus dans les mêmes commandes payées. Le repli
 * dit « z tej samej półki », ce qui est exact et n'invente aucune
 * statistique. Une suggestion est une affirmation ; une affirmation fausse
 * décrédibilise toute la page le jour où quelqu'un s'en aperçoit.
 */
function upsell_block(PDO $pdo, array $ids, string $lang, array $S): void {
    global $WSM_API_DIR;
    $f = $WSM_API_DIR . '/upsell.php';
    if (!is_file($f)) return;
    require_once $f;
    $sug = wsm_upsell_for($pdo, $ids, $lang);
    if (!$sug) return;                       // rien d'honnête à proposer : rien
    ?>
  <section class="upsell">
    <h2><?= e($S['upsell.title'] ?? '') ?></h2>
    <div class="grid">
      <?php foreach ($sug as $x): $p = $x['product']; ?>
      <article class="card">
        <a class="card-media" href="<?= e(u('p/' . $p['slug'])) ?>">
          <?= product_visual($p, 'card-photo') ?>
        </a>
        <div class="card-body">
          <p class="card-meta mono"><?= e($S[wsm_upsell_cle($x['source'])] ?? '') ?></p>
          <h3><a href="<?= e(u('p/' . $p['slug'])) ?>"><?= e($p['name']) ?></a></h3>
          <div class="card-buy">
            <span class="price"><?= frozen_mark($p) ?><?= e(cena($p['price'])) ?><?= cena_jednostka($p) ?><small><?= e($S['price.vat_incl'] ?? '') ?></small></span><?php
              // LE PRIX AU KILO, EN PETIT. La même chocolat existe en 1 kg et
              // en 3 kg : 64,90 et 169,90 ne se comparent pas de tête, et c'est
              // le moment où le client décide. Rien ne s'affiche quand le poids
              // manque, « 0,00 zł/kg » se lirait comme une gratuité.
              if (!empty($p['price_per_kg'])): ?><span class="za-kg mono"><?= e(cena($p['price_per_kg'])) ?><?= e($S['price.per_kg'] ?? '') ?></span><?php endif; ?>
            <form method="post" action="<?= e(u('koszyk')) ?>" data-add <?= !empty($p['is_frozen']) ? 'data-frozen' : '' ?> data-cena="<?= (int) $p['price'] ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="add" value="<?= e($p['id']) ?>">
              <input type="hidden" name="qty" value="1">
              <button class="btn btn--brand btn--sm" type="submit"><?= e($S['product.add'] ?? '') ?></button>
            </form>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </section>
    <?php
}

// ---- Désabonnement : ?stop=<adresse>&t=<jeton> ------------------------------
//  EN UN CLIC, SANS FORMULAIRE ET SANS CONNEXION. Un désabonnement qui exige
//  de retrouver un mot de passe n'est pas un désabonnement : c'est un
//  signalement pour courrier indésirable, et celui-là coûte la réputation du
//  domaine, donc les confirmations de commande.
//
//  Le jeton est signé : sans lui, n'importe qui pourrait désabonner
//  n'importe quelle adresse en devinant un e-mail.
if (isset($_GET['stop']) && $method === 'GET') {
    $cf = $WSM_API_DIR . '/campaign.php';
    if (is_file($cf)) {
        require_once $cf;
        $adr = (string) $_GET['stop'];
        $stopOk = wsm_camp_stop_ok($adr, (string) ($_GET['t'] ?? ''));
        if ($stopOk) [$stopOk, ] = wsm_camp_stop($pdo, $adr, 'klient');
        layout_head($S, $lang, $langs, $S['stop.title'] ?? '', '', 'koszyk');  // noindex
        layout_header($S, $lang, $langs, cart_count($cart));
        echo '<main class="wrap block"><h1>' . e($S['stop.title'] ?? '') . '</h1>';
        echo '<p class="lead">' . e($stopOk ? ($S['stop.done'] ?? '') : ($S['stop.bad'] ?? '')) . '</p>';
        echo '<p><a class="btn btn--brand" href="' . e(u()) . '">' . e($S['cart.empty_cta'] ?? '') . '</a></p></main>';
        layout_footer($S);
        exit;
    }
}

// ============================ ACTIONS (POST) ================================
if ($method === 'POST') {
    if (!csrf_ok()) { http_response_code(400); exit('Bad request.'); }

    // ---- La session de paiement intégrée (demandée par la page Zapłać) ----
    // Le navigateur ne reçoit qu'un secret de session à usage unique ; la
    // commande, son montant et le compte connecté sont fixés ICI. Une
    // commande payée, annulée ou inconnue n'ouvre rien.
    if ($page === 'zaplac' && ($seg[2] ?? '') === 'sesja') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $oZ = wsm_order_by_code($pdo, (string) ($seg[1] ?? ''), (string) ($_GET['t'] ?? ''));
        if (!$oZ || $oZ['payment_status'] === 'oplacone' || $oZ['status'] === 'anulowane' || !wsm_stripe_ready() || wsm_stripe_hors_session_en_cours($pdo, $oZ)) {
            http_response_code(409);
            echo json_encode(['error' => 'unavailable']);
            exit;
        }
        $powrot = wsm_shop_base_url() . '/zamowienie/' . rawurlencode($oZ['code'])
                . '?t=' . rawurlencode((string) $oZ['access_token']) . '&session_id={CHECKOUT_SESSION_ID}';
        $rZ = wsm_stripe_checkout($pdo, $oZ, $powrot);
        if ($rZ['client_secret'] === '') {
            http_response_code(502);
            echo json_encode(['error' => 'stripe']);
            exit;
        }
        echo json_encode(['clientSecret' => $rZ['client_secret']]);
        exit;
    }

    if ($page === 'koszyk' || $page === '' || $page === 'p') {
        // LE MODE DE LIVRAISON CHOISI SURVIT À UN CHANGEMENT DE QUANTITÉ. Le
        // panier revenait sur « Paczkomat » après chaque « + » : le client qui
        // avait pris DPD voyait le prix de port changer sous ses yeux.
        $dost = (string) ($_POST['dostawa'] ?? '');
        $choices = array_filter(['dostawa' => $dost, 'frozen_method' => (string) ($_POST['frozen_method'] ?? '')],
            fn($id) => preg_match('/^[a-z0-9_]{1,40}$/', $id));
        $wrot = u('koszyk', $choices);
        // UN KIT ENTIER (Rozwiązania, réponse de Troop) : chaque produit une fois,
        // par le même panier, vingt lignes au plus, le cookie reste borné.
        if (isset($_POST['zestaw']) && is_array($_POST['zestaw'])) {
            foreach (array_slice($_POST['zestaw'], 0, 20) as $zid) {
                $zid = (string) $zid;
                if ($zid === '' || strlen($zid) > 64) continue;
                $cart[$zid] = min(WSM_SHOP_MAX_QTY, ($cart[$zid] ?? 0) + 1);
            }
            cart_write($cart);
            redirect(u('koszyk'));
        }
        if (isset($_POST['add'])) {
            $id  = (string) $_POST['add'];
            // La carte de quantité cochée sur la fiche (« ile » = 1, 11, 25…),
            // sinon le champ « Inna ilość », et partout ailleurs le seul
            // champ « qty » des cartes du catalogue. Le champ l'emporte dès
            // qu'il dit autre chose que 1 : sans JavaScript, cliquer dedans ne
            // coche pas sa carte, la carte « 1 » resterait cochée et l'on
            // ajouterait 1 au lieu des 30 tapés. Avec JavaScript, choisir une
            // carte remet le champ à 1 (shop.js).
            $ile  = (string) ($_POST['ile'] ?? '');
            $wpis = (int) ($_POST['qty'] ?? 1);
            $qty  = max(1, min(WSM_SHOP_MAX_QTY, (ctype_digit($ile) && $wpis <= 1) ? (int) $ile : $wpis));
            $cart[$id] = min(WSM_SHOP_MAX_QTY, ($cart[$id] ?? 0) + $qty);
            cart_write($cart);
            redirect(u('koszyk'));
        }
        if (isset($_POST['remove'])) {
            unset($cart[(string) $_POST['remove']]);
            cart_write($cart);
            redirect($wrot);
        }
        // Le code de réduction : posé ou retiré, puis on recharge le panier.
        // Il n'est PAS validé ici, c'est le devis qui juge, et lui seul sait
        // ce que pèse le panier au moment où on le regarde.
        if (isset($_POST['kod_set'])) {
            voucher_write((string) ($_POST['kod'] ?? ''));
            redirect($wrot);
        }
        if (isset($_POST['kod_drop'])) {
            voucher_write('');
            redirect($wrot);
        }
        // Les quantités tapées, PUIS le « − » ou le « + » cliqué : un bouton
        // ne porte qu'un pas (krok[id] = -1 | 1), jamais une quantité, la
        // quantité affichée peut avoir changé dans le champ juste avant.
        // Un produit qui n'est pas dans le panier ne s'y ajoute pas par là.
        if ((isset($_POST['set']) && is_array($_POST['set'])) || (isset($_POST['krok']) && is_array($_POST['krok']))) {
            foreach ((array) ($_POST['set'] ?? []) as $id => $q) {
                $q = (int) $q;
                if ($q <= 0) unset($cart[(string) $id]);
                else $cart[(string) $id] = min(WSM_SHOP_MAX_QTY, $q);
            }
            foreach ((array) ($_POST['krok'] ?? []) as $id => $k) {
                $id = (string) $id;
                if (!isset($cart[$id])) continue;
                $q = $cart[$id] + ((int) $k < 0 ? -1 : 1);
                if ($q <= 0) unset($cart[$id]);
                else $cart[$id] = min(WSM_SHOP_MAX_QTY, $q);
            }
            cart_write($cart);
            redirect($wrot);
        }
        redirect($wrot);
    }

    // ---- Mise en place d'un abonnement depuis la confirmation ---------------
    //  Le jeton d'accès de la commande fait foi : sans lui, connaître un
    //  numéro de commande ne suffit pas à abonner quelqu'un d'autre.
    if ($page === 'zamowienie' && isset($_POST['zgloszenie'])) {
        $oCl = wsm_order_by_code($pdo, (string) ($seg[1] ?? ''), (string) ($_GET['t'] ?? ''));
        if ($oCl) {
            require_once $WSM_API_DIR . '/claims.php';
            [$cid, $mCl] = wsm_claim_open($pdo, (int) $oCl['id'], (string) ($_POST['ctype'] ?? ''),
                                          (string) ($_POST['craison'] ?? ''), 'klient');
            if ($cid > 0) {
                $c = wsm_claim_get($pdo, $cid);
                $claimMsg = str_replace('{numer}', (string) ($c['numer'] ?? ''),
                                        $S['claim.done'] ?? $mCl);
            } else {
                $claimErr = $mCl;                 // le message dit ce qui manque
            }
        }
        // On retombe sur l'affichage du suivi, plus bas.
    }

    // ---- Remplir la facture depuis le registre ------------------------------
    //
    // POURQUOI DEUX REGISTRES. On nous a demande de remplir les champs « depuis
    // VIES ». VIES ne peut pas le faire pour un NIP polonais : il ne connait
    // que les numeros enregistres pour le commerce intracommunautaire, donc une
    // societe qui vend uniquement en Pologne n'y figure pas. On lui aurait
    // repondu « numer nieznany », vrai pour VIES, FAUX pour le client, dont le
    // NIP est parfaitement valide.
    //
    //   · un numero de TVA UE  → VIES
    //   · un NIP polonais      → Biala lista du ministere
    //
    // SANS JAVASCRIPT : le bouton poste le formulaire, le serveur remplit ce
    // qu'il sait, et la page revient avec les cases pleines. Rien a charger,
    // rien qui echoue en silence sur un telephone qui bloque les scripts.
    if ($page === 'kasa' && isset($_POST['pobierz_dane'])) {
        $formValues = $_POST;
        $vatUE = trim((string) ($_POST['vat_eu'] ?? ''));
        $nipPl = trim((string) ($_POST['nip'] ?? ''));
        $trouve = null; $regInfo = ''; $regKind = 'warn';

        if ($vatUE !== '') {
            require_once $WSM_API_DIR . '/vies.php';
            $r = wsm_vies_check($pdo, $vatUE);
            if (($r['status'] ?? '') === 'valid') { $trouve = $r; $regInfo = $S['reg.ok_vies'] ?? ''; $regKind = 'ok'; }
            elseif (($r['status'] ?? '') === 'invalid') $regInfo = $S['reg.nieznany'] ?? '';
            else $regInfo = $S['reg.niedostepny'] ?? '';
        } elseif ($nipPl !== '') {
            require_once $WSM_API_DIR . '/mf.php';
            $r = wsm_mf_check($pdo, $nipPl);
            if (($r['status'] ?? '') === 'valid') { $trouve = $r; $regInfo = $S['reg.ok_mf'] ?? ''; $regKind = 'ok'; }
            elseif (($r['status'] ?? '') === 'invalid') $regInfo = $S['reg.nieznany'] ?? '';
            else $regInfo = $S['reg.niedostepny'] ?? '';
        } else {
            $regInfo = $S['reg.podaj'] ?? '';
        }

        if ($trouve) {
            // ON NE REMPLIT QUE CE QUI EST VIDE. Ecraser ce que quelqu'un vient
            // de taper, c'est lui reprendre son travail sans le prevenir, et
            // le registre n'a pas toujours raison : une societe demenagee met
            // des semaines a y apparaitre a sa nouvelle adresse.
            if (trim((string) ($formValues['company'] ?? '')) === '' && ($trouve['name'] ?? '') !== '') {
                $formValues['company'] = (string) $trouve['name'];
            }
            require_once $WSM_API_DIR . '/mf.php';
            $ad = wsm_mf_adresse((string) ($trouve['address'] ?? ''));
            foreach (['street' => 'bill_street', 'building' => 'bill_building',
                      'postcode' => 'bill_postcode', 'city' => 'bill_city'] as $k => $champ) {
                if ($ad[$k] !== '' && trim((string) ($formValues[$champ] ?? '')) === '') {
                    $formValues[$champ] = $ad[$k];
                }
            }
            $formValues['invoice'] = '1';           // on vient de demander une facture
        }
        // on retombe sur l'affichage de la caisse, plus bas
    }

    // ---- Passage de commande ----------------------------------------------
    // Validate the destination and reprice before accepting a final order.
    if ($page === 'kasa' && !isset($_POST['pobierz_dane']) && (
        isset($_POST['reprice']) || empty($_POST['place_order']) ||
        empty($_POST['delivery_method']) ||
        ($_POST['priced_country'] ?? '') !== ($_POST['ship_country'] ?? '') ||
        ($_POST['priced_delivery'] ?? '') !== (($_POST['delivery_method'] ?? '') . '|' . ($_POST['frozen_method'] ?? ''))
    )) {
        $formValues = $_POST;
        if (isset($_POST['priced_country']) && $_POST['priced_country'] !== ($_POST['ship_country'] ?? '')) {
            unset($formValues['delivery_method'], $formValues['frozen_method'], $formValues['inpost_point']);
        }
    } elseif ($page === 'kasa' && !isset($_POST['pobierz_dane'])) {
        $body = $_POST;
        $body['items'] = cart_items($cart);
        $body['lang']  = $lang;
        $body['invoice'] = !empty($_POST['invoice']);
        $body['consent_terms'] = !empty($_POST['consent_terms']);
        // L'accord e-paragon n'existe que si la case a été MONTRÉE (champ
        // témoin) : une case décochée n'envoie rien, et rien ne doit valoir
        // « pas demandé » quand c'est un « non ».
        $body['e_paragon'] = isset($_POST['e_paragon_pole']) ? !empty($_POST['e_paragon']) : null;
        // Le code vient du cookie, jamais d'un champ caché : un champ caché
        // est modifiable dans le navigateur, et le cookie est de toute façon
        // revalidé en base à la création de la commande.
        $body['voucher'] = voucher_read();
        // La source suit la commande, figée. Sans elle, un lien partagé ne
        // peut jamais dire ce qu'il a rapporté.
        $body['source'] = source_read();

        [$order, $errors] = wsm_shop_create_order($pdo, $body);
        if ($errors) {
            $formErrors = $errors;
            $formValues = $_POST;
            // on retombe sur l'affichage de la caisse, plus bas
        } else {
            cart_write([]);
            // L'ACCORD COOKIES TEL QU'IL ÉTAIT EN COMMANDANT. C'est lui, et lui
            // seul, qui autorisera l'envoi de l'achat à Meta par le serveur
            // une fois la commande payée (reklama.php).
            if (function_exists('wsm_ads_order_capture')) {
                try {
                    require_once $WSM_API_DIR . '/contact.php';      // wsm_contact_ip()
                    wsm_ads_order_capture($pdo, (int) ($order['id'] ?? 0), wsm_zgody_odczyt(), $_COOKIE, wsm_contact_ip(),
                                          (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), seo_url('/kasa', $lang, WSM_SHOP_DEFAULT_LANG));
                } catch (Throwable $e) { /* la commande d'abord */ }
            }
            // Les cases marketing de la caisse : inscription avec la preuve
            // (texte exact affiché). Ne fait jamais échouer la commande.
            if (!empty($_POST['zgoda_nl']) || !empty($_POST['zgoda_sms'])) {
                try {
                    require_once $WSM_API_DIR . '/marketing.php';
                    require_once $WSM_API_DIR . '/contact.php';
                    wsm_mkt_subscribe($pdo, [
                        'email' => (string) ($order['email'] ?? ($_POST['email'] ?? '')), 'phone' => (string) ($_POST['phone'] ?? ''),
                        'name' => trim((string) ($_POST['first_name'] ?? '')), 'lang' => $lang, 'source' => 'kasa',
                        'newsletter' => !empty($_POST['zgoda_nl']),
                        'sms' => !empty($_POST['zgoda_sms']) && wsm_mkt_phone((string) ($_POST['phone'] ?? '')) !== '',
                        'ip' => wsm_contact_ip(),
                        'tekst_email' => (string) ($S['checkout.nl_optin'] ?? ''), 'tekst_sms' => (string) ($S['checkout.sms_optin'] ?? ''),
                    ]);
                } catch (Throwable $e) { /* la commande d'abord ; l'inscription se refait */ }
            }
            // Le code part avec le panier : il vient d'être consommé, et le
            // laisser traîner le ferait re-tenter, puis refuser, sur la
            // commande suivante, ce qui ressemblerait à une panne.
            voucher_write('');
            // LE PAIEMENT SE FAIT CHEZ NOUS : la page « Zapłać » porte le
            // formulaire Stripe intégré, pas de redirection vers un site tiers.
            // Sans Stripe prêt, la commande existe quand même ; la tentative
            // est tracée « niedostepne » et sa page le dit.
            $qZ = ['t' => $order['access_token']];
            if (wsm_stripe_ready()) redirect(u('zaplac/' . rawurlencode($order['code']), $qZ));
            wsm_stripe_checkout($pdo, $order, '');
            redirect(u('zamowienie/' . rawurlencode($order['code']), $qZ));
        }
    }
}

// ============================== RENDU (GET) =================================
$cartCount = cart_count($cart);

// ---------------------------------------------------------------- CATALOGUE -
// Une boutique d'agents IA (design system → vitrine_agents) : une vitrine sans
// panier, l'accueil des agents et de Troop. Voir vitrine_agents.php.
if ($page === '' && va_on()) {
    va_page_accueil($pdo, $S, $lang, $langs, $cartCount);
    exit;
}
if ($page === '') {
    // ─── LE RAYON DEMANDÉ ────────────────────────────────────────────────────
    //
    // Les catégories viennent de la BASE, pas d'une liste écrite dans le code :
    // celles qu'on ajoute dans la console apparaissent ici sans qu'on redéploie.
    // Un identifiant inconnu, lien périmé, catégorie désactivée depuis, ne
    // renvoie pas le catalogue entier sous un titre de rayon : il ramène
    // simplement à « tout », ce qui est vrai et ne fait acheter personne à côté.
    $kategorie = wsm_shop_categories($pdo, $S);
    $katId = isset($_GET['k']) ? (int) $_GET['k'] : 0;
    if ($katId > 0 && !in_array($katId, array_map(fn($c) => (int) $c['id'], $kategorie), true)) {
        $katId = 0;
    }
    $products = wsm_shop_products($pdo, $lang, $katId > 0 ? $katId : null);
    // TOUT le catalogue, pour Troop et l'assistant : un rayon choisi ou une
    // recherche ne doivent pas leur cacher le reste.
    $wszystkieProd = $katId > 0 ? wsm_shop_products($pdo, $lang) : $products;
    $catalogFrozen = in_array(true, array_column($wszystkieProd, 'is_frozen'), true);
    if ($catalogFrozen && !empty($S['promise.1.d'])) {
        $scope = ['pl' => 'Z wyjątkiem mrożonek', 'en' => 'Excluding frozen products', 'uk' => 'Крім заморожених продуктів'];
        $S['promise.1.d'] .= ' (' . ($scope[$lang] ?? $scope['pl']) . ')';
    }
    // LE MODE « KUPUJ » (design system → « tryby ») : la barre de Troop, ses
    // réponses instantanées (fragment ?troop=…), le panier toujours visible
    // (fragment ?koszyk_mini=1), et deux filtres de la grille : la recherche
    // (?q=…) et la disponibilité (?d=magazyn|zamowienie).
    $tryby = tryby_on();
    $troopQ = $tryby ? trim(mb_substr((string) ($_GET['q'] ?? $_GET['troop'] ?? ''), 0, 120)) : '';
    if ($tryby && (isset($_GET['troop']) || isset($_GET['koszyk_mini']))) {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo isset($_GET['koszyk_mini']) ? mini_koszyk_html($pdo, $cart, $S, $lang) : troop_wyniki_html($wszystkieProd, $troopQ, $S, $lang);
        exit;
    }
    $dost = $tryby ? (string) ($_GET['d'] ?? '') : '';
    if ($troopQ !== '' && ($znal = troop_szukaj($products, $troopQ))) $products = $znal;
    if ($dost === 'magazyn')    $products = array_values(array_filter($products, fn($p) => (int) $p['stock'] > 0));
    if ($dost === 'zamowienie') $products = array_values(array_filter($products, fn($p) => (int) $p['stock'] <= 0));
    // UN RAYON EST UNE PAGE : son titre, sa description, son adresse
    // canonique (?k=…). Avant, chaque rayon se déclarait copie de l'accueil
    //, la canonique perdait le ?k, et aucun ne pouvait être trouvé.
    $rayon = null;
    foreach ($kategorie as $kc) if ((int) $kc['id'] === $katId) $rayon = $kc;
    if ($rayon) {
        $opisR = (string) ($S['category.' . $katId . '.desc'] ?? '');
        if ($opisR === '') {
            $noms = implode(', ', array_slice(array_map(fn($x) => (string) $x['name'], $products), 0, 4));
            $opisR = $rayon['name'] . ', ' . count($products) . ' ' . ($S['catalog.products'] ?? 'produktów') . ($noms !== '' ? ': ' . $noms : '') . '. ' . ($S['meta.desc'] ?? '');
        }
        $okladka = '';
        foreach ($products as $px) if (($px['image'] ?? '') !== '') { $okladka = preg_match('#^https?://#i', (string) $px['image']) ? (string) $px['image'] : seo_origin() . shop_base() . '/' . ltrim((string) $px['image'], '/'); break; }
        layout_head($S, $lang, $langs, (string) $rayon['name'], $opisR, '', seo_origin() !== '' ? $okladka : '', ['q' => ['k' => $katId]]);
    } else {
        layout_head($S, $lang, $langs, '', '', '');
    }
    layout_header($S, $lang, $langs, $cartCount);
    // La carte d'identité du vendeur, une seule fois, sur la page d'entrée ;
    // sur un rayon, la collection et son chemin.
    if ($rayon) seo_kategoria($rayon, $products, $lang, WSM_SHOP_DEFAULT_LANG, $S);
    else seo_org($S, $lang, WSM_SHOP_DEFAULT_LANG);
    ?>
<main>
<?php // L'ACCUEIL SE LIT DANS L'ORDRE D'UKŁAD STRONY (layout.php) : chaque entrée
      // est une section intégrée ou un bloc écrit dans Strony. Une section
      // cachée laisse un commentaire à sa place, un contrôle qui ne la trouve
      // pas doit pouvoir distinguer « voulu » de « cassé ». Sans layout.php
      // (assemblage incomplet), l'ordre d'origine, tout visible.
      $uklad = function_exists('wsm_layout_home') ? wsm_layout_home($pdo) : [];
      if (!$uklad) $uklad = array_map(fn($k) => ['k' => $k, 'type' => 'builtin', 'id' => 0, 'on' => 1],
                                      ['hero', 'pasek', 'obietnice', 'katalog', 'pro', 'kontakt']);
      $pasekOn = true;
      foreach ($uklad as $it) if ($it['k'] === 'pasek') $pasekOn = (bool) $it['on'];
      // Le nagłówek natif caché, le premier nagłówek du Kreator porte le h1.
      $heroOn = true; foreach ($uklad as $it) if ($it['k'] === 'hero') $heroOn = (bool) $it['on'];
      // UNE CARTE PRODUIT, la même pour la grille ordinaire et pour le mode « Kupuj ».
      $karta = function (array $p) use ($S): void { ?>
      <article class="card">
        <a class="card-media" href="<?= e(u('p/' . $p['slug'])) ?>">
          <?= product_visual($p, 'card-photo') ?>
          <?php if ($p['badge'] !== ''): ?><span class="badge"><?= e($p['badge']) ?></span><?php endif; ?>
        </a>
        <?php // LE « + » DU TÉLÉPHONE. Deux cartes par ligne ne laissent plus la
              // place d'un bouton « Dodaj do koszyka » lisible : le geste passe
              // sur la photo, là où le pouce tombe. Le même formulaire que le
              // bouton, un seul chemin vers le panier. Caché au bureau. ?>
        <form class="card-plus" method="post" action="<?= e(u('koszyk')) ?>" data-add <?= !empty($p['is_frozen']) ? 'data-frozen' : '' ?> data-cena="<?= (int) $p['price'] ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="add" value="<?= e($p['id']) ?>">
          <input type="hidden" name="qty" value="1">
          <button type="submit" aria-label="<?= e(($S['product.add'] ?? '') . ': ' . $p['name']) ?>">+</button>
        </form>
        <div class="card-body">
          <?php if ($p['brand']): ?><?= brand_mark($p['brand']) ?><?php endif; ?>
          <p class="card-meta mono"><?= e($p['subtitle']) ?></p>
          <h3><a href="<?= e(u('p/' . $p['slug'])) ?>"><?= e($p['name']) ?></a></h3>
          <div class="card-buy">
            <span class="price"><?= frozen_mark($p) ?><?= e(cena($p['price'])) ?><?= cena_jednostka($p) ?><small><?= e($S['price.vat_incl'] ?? '') ?></small></span><?php
              // LE PRIX AU KILO, EN PETIT. La même chocolat existe en 1 kg et
              // en 3 kg : 64,90 et 169,90 ne se comparent pas de tête, et c'est
              // le moment où le client décide. Rien ne s'affiche quand le poids
              // manque, « 0,00 zł/kg » se lirait comme une gratuité.
              if (!empty($p['price_per_kg'])): ?><span class="za-kg mono"><?= e(cena($p['price_per_kg'])) ?><?= e($S['price.per_kg'] ?? '') ?></span><?php endif; ?>
            <?php // Rupture : on prend la commande quand même et on prévient.
                  // Refuser faute de stock, c'est perdre le client. ?>
            <?php if ($p['stock'] <= 0): ?><span class="mono ondemand"><?= e($S['product.on_demand'] ?? '') ?></span><?php endif; ?>
            <form method="post" action="<?= e(u('koszyk')) ?>" data-add <?= !empty($p['is_frozen']) ? 'data-frozen' : '' ?> data-cena="<?= (int) $p['price'] ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="add" value="<?= e($p['id']) ?>">
              <input type="hidden" name="qty" value="1">
              <button class="btn btn--brand btn--sm" type="submit"><?= e($S['product.add'] ?? '') ?></button>
            </form>
          </div>
        </div>
      </article>
<?php };
      foreach ($uklad as $it): $typ = (string) $it['k'];
          if ($typ === 'pasek') continue;                                      // rendu dans le hero
          if ($it['type'] === 'blok') { if ($it['on']) blok_html($pdo, $lang, (int) $it['id']); continue; }
          if ($it['type'] === 'sekcja') { if ($it['on']) sekcja_id_html($pdo, $lang, (int) $it['id'], ['h1' => !$heroOn]); continue; }
          if (!$it['on']) { echo '  ' . wsm_layout_marker($typ) . "\n"; continue; }
          // En mode « Kupuj », les promesses, le panneau B2B et Instagram vivent
          // sur la page Rozwiązania i SaaS : l'accueil reste une boutique.
          if ($tryby && in_array($typ, ['obietnice', 'pro', 'instagram'], true)) { echo '  <!-- ' . $typ . ': strona Rozwiązania i SaaS -->' . "\n"; continue; } ?>
  <?php if ($typ === 'hero'): ?>
  <?php // LA PHOTO DU HERO, si elle est posée dans Ustawienia.
        //
        // Le voile n'est pas décoratif : le titre est blanc, et une photo
        // claire le rendrait illisible. Il est posé EN CSS par-dessus l'image,
        // pas incrusté dans le fichier, pour qu'on puisse changer la photo
        // sans refaire le montage. Sans photo, le dégradé d'origine reste,
        // la page ne dépend pas d'un fichier qui peut manquer.
        $heroImg = trim((string) (wsm_config()['shop']['hero_image'] ?? ''));
        if ($heroImg === '' || strtolower($heroImg) === 'xxxx') $heroImg = ''; ?>
  <?php // Sans photo, une illustration (assets/hero-art.svg) : des pastilles
        // de chocolat à droite du titre. « Jest pusto » disait l'équipe, un
        // seul aplat de couleur, sans image. La photo déposée la remplace.
        //
        // LES SLAJDY passent avant les deux (console → Slajdy) : le boulanger
        // de la maquette, puis les nouvelles datées (« rabaty świąteczne od…
        // do… »). Sans slajd en ligne aujourd'hui, ce haut de page d'origine
        // revient tout seul, jamais de bandeau vide.
        $slajdy = function_exists('wsm_slajdy_widoczne') ? wsm_slajdy_widoczne($pdo, $lang) : [];
        $slUst  = $slajdy ? wsm_slajdy_ustawienia($pdo) : ['auto' => false, 'co' => 5]; ?>
  <section class="hero<?= $tryby ? ' hero--troop' : ($slajdy ? ' hero--slajdy' : ($heroImg !== '' ? ' hero--foto' : ' hero--art')) ?>"<?= !$tryby && !$slajdy && $heroImg !== ''
      ? ' style="--hero-foto:url(' . e($heroImg) . ')"' : '' ?>>
    <?php // LE BANDEAU DU HAUT, juste sous la barre de navigation, là où
          // l'équipe l'a entouré : la livraison gratuite (le seuil que la
          // caisse applique, pas un chiffre recopié) et l'heure limite
          // d'expédition (promise.1.d, la MÊME phrase que la promesse
          // « Wysyłka w 24 h » : une heure, un seul texte). Il remplace le
          // bandeau du bas et ses trois slogans, retirés à sa demande.
          // Układ strony le cache ; caché, il laisse son marqueur.
          if ($pasekOn):
            $darm = z_progiem((string) ($S['info.darmowa'] ?? ''), prog_darmowej($pdo));
            $wys  = trim((string) ($S['promise.1.d'] ?? ''));
            if ($darm !== '' || $wys !== ''): ?>
    <div class="hero-strip hero-strip--gora">
      <div class="wrap hero-strip-in">
        <?php if ($darm !== ''): ?><span class="korzysc"><?= function_exists('ikona_korzysci') ? ikona_korzysci('bus') : '' ?><span><?= e($darm) ?></span></span><?php endif; ?>
        <?php if ($wys !== ''): ?><span class="korzysc"><?= function_exists('ikona_korzysci') ? ikona_korzysci('zegar') : '' ?><span><?= e($wys) ?></span></span><?php endif; ?>
      </div>
    </div>
    <?php // Ni seuil dans Dostawa ni heure dans Treści : rien à dire, mais
          // la page le dit, un contrôle distingue « vide » de « perdu ».
          else: echo "    <!-- pasek: pusty, brak progu i godziny wysyłki -->\n"; endif;
          else: echo '    ' . wsm_layout_marker('pasek') . "\n"; endif; ?>
    <?php if ($tryby): ?>
    <?php // LA BARRE DE TROOP (mode « Kupuj ») : un seul champ pour chercher ou
          // demander, un nom, un code (COB-P15), un besoin (« paletyzacja
          // kartonów »). Troop répond dessous : le kit que la question appelle,
          // à ajouter d'un coup, puis les produits, chacun avec son « + ».
          // Sans JavaScript, c'est un formulaire GET : la page revient avec la
          // réponse et la grille filtrée. Avec, la réponse arrive pendant la
          // frappe (shop.js → ?troop=…). ?>
    <div class="wrap troop" id="troop">
      <h1 class="sr-only"><?= e($S['home.title'] ?? ($S['brand'] ?? '')) ?></h1>
      <form class="troop-bar" method="get" action="<?= e(u()) ?>#troop" role="search">
        <span class="troop-postac" data-humor="<?= e(troop_humor_dla($wszystkieProd, $troopQ, $lang)) ?>" aria-hidden="true"></span>
        <label class="sr-only" for="troop-q"><?= e(troop_t($S, 'troop.label', 'Szukaj lub zapytaj {nazwa}')) ?></label>
        <input id="troop-q" type="search" name="q" value="<?= e($troopQ) ?>" autocomplete="off" enterkeyhint="search" data-troop
               placeholder="<?= e(troop_t($S, 'troop.placeholder', 'Szukaj lub zapytaj {nazwa}: „chwytak do paletyzacji”, „COB-P15”, „przegląd roczny”')) ?>">
        <button class="btn btn--brand" type="submit"><?= e(troop_t($S, 'troop.search', 'Szukaj')) ?></button>
      </form>
      <div class="troop-wyniki" data-troop-wyniki aria-live="polite"><?= troop_wyniki_html($wszystkieProd, $troopQ, $S, $lang) ?></div>
    </div>
    <?php elseif ($slajdy): $ile = count($slajdy); ?>
    <?php // UN SEUL h1 : celui du premier slajd. Les suivants portent un h2 de
          // même allure, un titre par slajd, mais une seule page.
          // Sans JavaScript, seul le premier se montre (les autres sont
          // `hidden`) ; slajdy.js les révèle et les fait tourner. ?>
    <div class="slajdy" data-slajdy data-auto="<?= $slUst['auto'] && $ile > 1 ? '1' : '0' ?>" data-co="<?= (int) $slUst['co'] * 1000 ?>"
         aria-roledescription="carousel" aria-label="<?= e($S['home.title'] ?? '') ?>">
      <div class="slajdy-tor">
        <?php foreach ($slajdy as $i => $sl):
          $maTekst = ($sl['eyebrow'] . $sl['title'] . $sl['tekst']) !== '';
          $href = slajd_href($sl['link']);
          $nr = str_replace('{n}', (string) ($i + 1), $S['hero.slide'] ?? 'Slajd {n}') . ' / ' . $ile; ?>
        <div class="slajd<?= $i === 0 ? ' is-on' : '' ?><?= $maTekst ? '' : ' slajd--obraz' ?><?= $sl['image'] === '' ? ' slajd--bez-zdjecia' : '' ?>"
             role="group" aria-roledescription="slide" aria-label="<?= e($nr) ?>" data-slajd<?= $i > 0 ? ' hidden' : '' ?>>
          <?php if ($sl['image'] !== ''): ?>
          <img class="slajd-foto" src="<?= e(media_src($sl['image'])) ?>" alt=""<?= $i === 0 ? ' fetchpriority="high"' : ($i === 1 && $slUst['auto'] ? ' loading="eager"' : ' loading="lazy"') ?> decoding="async">
          <?php endif; ?>
          <?php if ($maTekst): ?>
          <div class="wrap hero-in">
            <?php if ($sl['eyebrow'] !== ''): ?><p class="eyebrow"><?= e($sl['eyebrow']) ?></p><?php endif; ?>
            <?php if ($sl['title'] !== ''): ?><<?= $i === 0 ? 'h1' : 'h2' ?> class="slajd-h"><?= e($sl['title']) ?></<?= $i === 0 ? 'h1' : 'h2' ?>><?php endif; ?>
            <?php if ($sl['tekst'] !== ''): ?><p class="lead"><?= nl2br(e($sl['tekst']), false) ?></p><?php endif; ?>
            <?php if ($sl['cta'] !== ''): ?><a class="btn btn--accent" href="<?= e($href !== '' ? $href : '#katalog') ?>"><?= e($sl['cta']) ?></a><?php endif; ?>
          </div>
          <?php elseif ($href !== ''): ?>
          <a class="slajd-link" href="<?= e($href) ?>" aria-label="<?= e($nr) ?>"></a>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <?php if ($ile > 1): ?>
      <div class="wrap slajdy-nav" data-slajdy-nav hidden>
        <button class="slajdy-btn" type="button" data-slajdy-wstecz aria-label="<?= e($S['hero.prev'] ?? '') ?>"><?= ikona_ui('wstecz') ?></button>
        <span class="slajdy-kropki">
          <?php for ($i = 0; $i < $ile; $i++): ?>
          <button class="slajdy-kropka" type="button" data-slajdy-idz="<?= $i ?>"<?= $i === 0 ? ' aria-current="true"' : '' ?>
                  aria-label="<?= e(str_replace('{n}', (string) ($i + 1), $S['hero.slide'] ?? 'Slajd {n}')) ?>"></button>
          <?php endfor; ?>
        </span>
        <button class="slajdy-btn" type="button" data-slajdy-dalej aria-label="<?= e($S['hero.next'] ?? '') ?>"><?= ikona_ui('dalej') ?></button>
        <?php if ($slUst['auto']): ?>
        <button class="slajdy-btn" type="button" data-slajdy-pauza aria-label="<?= e($S['hero.pause'] ?? '') ?>"
                data-t-pauza="<?= e($S['hero.pause'] ?? '') ?>" data-t-graj="<?= e($S['hero.play'] ?? '') ?>"><?= ikona_ui('pauza') ?><?= ikona_ui('graj') ?></button>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
    <?php if ($ile > 1): ?>
    <script src="<?= e(asset('slajdy.js')) ?>" async></script>
    <?php endif; ?>
    <?php else: ?>
    <div class="wrap hero-in">
      <p class="eyebrow"><?= e($S['home.eyebrow'] ?? '') ?></p>
      <h1><?= e($S['home.title'] ?? '') ?></h1>
      <p class="lead"><?= e($S['home.lead'] ?? '') ?></p>
      <a class="btn btn--accent" href="#katalog"><?= e($S['home.cta'] ?? '') ?></a>
    </div>
    <?php endif; ?>
  </section>
  <?php elseif ($typ === 'asystent'): ?>
  <?php // L'ASSISTANT D'ACHAT (Układ strony → « asystent »), juste sous la photo :
        // asystent_html() (lib.php). En mode « Kupuj », il reste TOUJOURS
        // visible sous la barre de Troop (29/11/2026) : on cherche, ou on se
        // laisse guider. ?>
  <?= asystent_html(['kategorie' => $kategorie, 'produkty' => $wszystkieProd], $S) ?>
  <?php elseif ($typ === 'obietnice'): ?>
  <?php // « Dlaczego Szoko Shop. » : la bande grise des pages Apple, les trois
        // promesses en cartes blanches dessous. ?>
  <section class="obietnice-pas" aria-labelledby="obietnice-h">
  <div class="wrap">
  <h2 class="tytul-2" id="obietnice-h"><?= e($S['promise.title'] ?? '') ?> <span><?= e($S['promise.sub'] ?? '') ?></span></h2>
  <div class="promises">
    <?php // L'ICÔNE D'UNE PROMESSE, si elle est déposée dans Ustawienia → Sklep.
          // Même règle que la photo du hero : absente, le bloc reste du texte.
          // La page ne dépend pas d'un fichier qui peut manquer, et « xxxx »
          // (le masque d'un réglage vidé) n'est pas une adresse.
          $cfgSklep = wsm_config()['shop'] ?? [];
          for ($i = 1; $i <= 3; $i++): if (!isset($S["promise.$i.t"])) continue;
          $ikona = trim((string) ($cfgSklep["promise_icon_$i"] ?? ''));
          if (preg_match('/^x{2,}$/i', $ikona)) $ikona = ''; ?>
    <?php // Sans icône déposée, le dessin de la maison (znaki.php) : camion,
          // colis, thermomètre, comme sur la maquette de l'équipe. ?>
    <?php $rys = $ikona === '' && function_exists('ikona_obietnicy') ? ikona_obietnicy($i) : ''; ?>
    <div class="promise<?= $ikona !== '' || $rys !== '' ? ' promise--ikona' : '' ?>">
      <?php if ($ikona !== ''): ?>
      <img class="promise-ikona" src="<?= e(media_src($ikona)) ?>" alt="" width="56" height="56" loading="lazy" decoding="async">
      <?php elseif ($rys !== ''): ?>
      <span class="promise-ikona promise-ikona--rys"><?= $rys ?></span>
      <?php endif; ?>
      <div class="promise-txt">
        <h2><?= e($S["promise.$i.t"]) ?></h2>
        <p><?= e(z_progiem((string) ($S["promise.$i.d"] ?? ''), prog_darmowej($pdo))) ?></p>
      </div>
    </div>
    <?php endfor; ?>
  </div>
  </div>
  </section>
  <?php elseif ($typ === 'katalog' && $tryby): ?>
  <?php // LA BOUTIQUE DU MODE « KUPUJ » : à gauche les rayons (deux niveaux) et
        // la disponibilité, au milieu la grille dense, à droite le panier
        // toujours visible. Des liens (?k=…, ?d=…, ?q=…) : ils marchent sans
        // JavaScript, se partagent et reviennent avec « précédent ».
        $katNom = ''; foreach ($kategorie as $c) if ((int) $c['id'] === $katId) $katNom = (string) $c['name'];
        $katParent = 0; foreach ($kategorie as $c) if ((int) $c['id'] === $katId) $katParent = (int) $c['parent_id'] ?: $katId;
        $katTop = array_values(array_filter($kategorie, fn($c) => (int) $c['parent_id'] === 0));
        $filtrQ = fn(array $q) => u('', array_filter($q + ['k' => $katId, 'd' => $dost, 'q' => $troopQ], fn($v) => $v !== 0 && $v !== '')) . '#katalog'; ?>
  <section class="wrap block sklep" id="katalog">
    <aside class="sklep-filtry" aria-label="<?= e(troop_t($S, 'filtr.title', 'Filtry')) ?>">
      <h2><?= e(troop_t($S, 'filtr.kategorie', 'Kategorie')) ?></h2>
      <nav class="sklep-drzewo">
        <a href="<?= e(u('', array_filter(['d' => $dost], fn($v) => $v !== ''))) ?>#katalog"<?= $katId === 0 ? ' class="on" aria-current="true"' : '' ?>><span><?= e($S['catalog.all'] ?? 'Wszystkie') ?></span><i><?= count($wszystkieProd) ?></i></a>
        <?php foreach ($katTop as $c): $otw = $katParent === (int) $c['id']; ?>
        <a href="<?= e($filtrQ(['k' => (int) $c['id'], 'q' => ''])) ?>"<?= $katId === (int) $c['id'] ? ' class="on" aria-current="true"' : '' ?>><span><?= e((string) $c['name']) ?></span><i><?= (int) $c['ile'] ?></i></a>
          <?php if ($otw): foreach ($kategorie as $sc): if ((int) $sc['parent_id'] !== (int) $c['id']) continue; ?>
        <a class="pod<?= $katId === (int) $sc['id'] ? ' on' : '' ?>" href="<?= e($filtrQ(['k' => (int) $sc['id'], 'q' => ''])) ?>"<?= $katId === (int) $sc['id'] ? ' aria-current="true"' : '' ?>><span><?= e((string) $sc['name']) ?></span><i><?= (int) $sc['ile'] ?></i></a>
          <?php endforeach; endif; ?>
        <?php endforeach; ?>
      </nav>
      <h2><?= e(troop_t($S, 'filtr.dostepnosc', 'Dostępność')) ?></h2>
      <nav class="sklep-drzewo">
        <?php foreach (['' => troop_t($S, 'filtr.wszystkie', 'Wszystkie'), 'magazyn' => troop_t($S, 'filtr.magazyn', 'Z magazynu'), 'zamowienie' => troop_t($S, 'filtr.zamowienie', 'Na zamówienie')] as $dk => $dl): ?>
        <a href="<?= e($filtrQ(['d' => $dk])) ?>"<?= $dost === $dk ? ' class="on" aria-current="true"' : '' ?>><span><?= e($dl) ?></span></a>
        <?php endforeach; ?>
      </nav>
    </aside>
    <div class="sklep-glowna">
      <div class="section-head sklep-head">
        <h2><?= e($troopQ !== '' ? '„' . $troopQ . '”' : ($katNom !== '' ? $katNom : ($S['catalog.title'] ?? ''))) ?></h2>
        <span class="muted"><?= count($products) ?> <?= e($S['catalog.products'] ?? 'produktów') ?></span>
        <?php if ($troopQ !== ''): ?><a class="sklep-wyczysc" href="<?= e($filtrQ(['q' => ''])) ?>"><?= e(troop_t($S, 'filtr.clear', 'Wyczyść wyszukiwanie')) ?> ×</a><?php endif; ?>
      </div>
      <?php if (!$products): ?>
        <p class="muted"><?= e($S['catalog.empty'] ?? '') ?></p>
      <?php else: ?>
      <div class="grid sklep-grid">
      <?php foreach ($products as $p) $karta($p); ?>
      </div>
      <?php endif; ?>
    </div>
    <aside class="sklep-koszyk"><?= mini_koszyk_html($pdo, $cart, $S, $lang) ?></aside>
  </section>
  <?php elseif ($typ === 'katalog'): ?>
  <section class="wrap block" id="katalog">
    <?php // LE TITRE SUIT LE RAYON. « Nasze produkty » pour tout le catalogue ;
          // le nom de la catégorie quand un onglet est choisi, « Mąki »
          // au-dessus des farines, pas un titre de chocolaterie. ?>
    <?php $katNom = ''; foreach ($kategorie as $c) if ((int) $c['id'] === $katId) $katNom = (string) $c['name']; ?>
    <div class="section-head">
      <h2><?= e($katNom !== '' ? $katNom : ($S['catalog.title'] ?? '')) ?></h2>
      <?php if ($katNom === ''): ?><p class="sub"><?= e($S['catalog.sub'] ?? '') ?></p><?php endif; ?>
    </div>
    <?php // UN RAYON PAR CATÉGORIE, s'il y en a plus d'une à montrer. Avec une
          // seule, le filtre ne filtre rien : il ferait cliquer pour rien.
          // Des liens, pas du JavaScript, ils marchent partout, se partagent,
          // et le navigateur sait déjà les mettre en signet. ?>
    <?php if (count($kategorie) > 1):
          // DEUX NIVEAUX : les rayons de premier niveau, puis, quand l'un
          // d'eux est ouvert, ses sous-rayons sur une seconde ligne. Un
          // sous-rayon ouvert garde son parent allumé : on voit où l'on est.
          $katParent = 0;
          foreach ($kategorie as $c) if ((int) $c['id'] === $katId) $katParent = (int) $c['parent_id'] ?: $katId;
          $katTop = array_values(array_filter($kategorie, fn($c) => (int) $c['parent_id'] === 0));
          $katPod = $katParent > 0 ? array_values(array_filter($kategorie, fn($c) => (int) $c['parent_id'] === $katParent)) : []; ?>
    <nav class="rayons" aria-label="<?= e($S['catalog.title'] ?? '') ?>">
      <a href="<?= e(u()) ?>#katalog"<?= $katId === 0 ? ' class="on" aria-current="true"' : '' ?>><?= e($S['catalog.all'] ?? 'Wszystkie') ?></a>
      <?php foreach ($katTop as $c): $on = $katId === (int) $c['id'] || $katParent === (int) $c['id']; ?>
      <a href="<?= e(u('', ['k' => (int) $c['id']])) ?>#katalog"<?= $on ? ' class="on"' . ($katId === (int) $c['id'] ? ' aria-current="true"' : '') : '' ?>>
        <?= e((string) $c['name']) ?> <i><?= (int) $c['ile'] ?></i>
      </a>
      <?php endforeach; ?>
    </nav>
    <?php if ($katPod): ?>
    <nav class="rayons rayons--pod" aria-label="<?= e($katNom) ?>">
      <?php foreach ($katPod as $c): ?>
      <a href="<?= e(u('', ['k' => (int) $c['id']])) ?>#katalog"<?= $katId === (int) $c['id'] ? ' class="on" aria-current="true"' : '' ?>>
        <?= e((string) $c['name']) ?> <i><?= (int) $c['ile'] ?></i>
      </a>
      <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <?php endif; ?>
    <?php if (!$products): ?>
      <p class="muted"><?= e($S['catalog.empty'] ?? '') ?></p>
    <?php else: ?>
    <div class="grid">
      <?php foreach ($products as $p) $karta($p); ?>
    </div>
    <?php endif; ?>
  </section>
  <?php elseif ($typ === 'instagram'): ?>
  <?php // INSTAGRAM : les derniers posts, lus par le serveur (instagram.php). Pas de
        // compte relié, pas de post, Meta muet : rien du tout, pas un cadre vide. ?>
  <?php $igPosty = function_exists('wsm_ig_feed') ? wsm_ig_feed(6) : []; $igProf = function_exists('wsm_social_profils') ? wsm_social_profils()['instagram'] : '';
        if ($igPosty): ?>
  <section class="wrap block insta" aria-labelledby="insta-h">
    <div class="insta-head">
      <h2 id="insta-h"><?= e($S['insta.title'] ?? 'Instagram') ?></h2>
      <?php if ($igProf !== ''): ?><a class="insta-follow" href="<?= e($igProf) ?>" target="_blank" rel="noopener"><?= wsm_social_ikona('instagram') ?><span><?= e($S['insta.follow'] ?? 'Obserwuj') ?></span></a><?php endif; ?>
    </div>
    <div class="insta-grid">
      <?php foreach ($igPosty as $ip): ?>
      <a href="<?= e($ip['link']) ?>" target="_blank" rel="noopener" class="insta-item">
        <img src="<?= e($ip['src']) ?>" alt="<?= e($ip['alt'] !== '' ? $ip['alt'] : ($S['insta.title'] ?? 'Instagram')) ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer">
        <?php if (!empty($ip['video'])): ?><span class="insta-video" aria-hidden="true">▶</span><?php endif; ?>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php else: ?>
  <!-- instagram : brak postów albo konto niepołączone -->
  <?php endif; ?>
  <?php elseif ($typ === 'pro' && isset($S['story.pro.title'])): ?>
  <section class="wrap block" id="pro" style="padding-top:0">
    <div class="pro">
      <div class="pro-in">
        <div>
          <p class="eyebrow"><?= e($S['story.pro.eyebrow'] ?? '') ?></p>
          <h2><?= e($S['story.pro.title']) ?></h2>
          <p><?= e($S['story.pro.text'] ?? '') ?></p>
        </div>
        <?php
        // LE FORMULAIRE, PLUS LE « mailto: ».
        //
        // Un lien mailto suppose un client de messagerie configuré sur la
        // machine. Sur un téléphone il ouvre parfois une application que
        // personne n'utilise, au bureau il ouvre Outlook chez les uns et rien
        // du tout chez les autres, et le prospect B2B qu'on vient
        // d'intéresser referme l'onglet. Le formulaire de contact existe, il
        // écrit dans la Poczta, et il ne dépend de rien chez le visiteur.
        //
        // Le sujet voyage en paramètre pour que la demande arrive déjà
        // qualifiée. Il porte un CODE de la liste (« wspolpraca »), pas une
        // phrase : la page de contact ne sait présélectionner qu'une option
        // qui existe. Un libellé libre serait ignoré en silence, le lien
        // marcherait, la demande arriverait classée « inne », et personne ne
        // verrait la différence avant de dépouiller la Poczta.
        ?>
        <a class="btn btn--accent btn--lg"
           href="<?= e(u('kontakt', ['temat' => 'wspolpraca'])) ?>">
          <?= e($S['story.pro.cta'] ?? '') ?>
        </a>
      </div>
    </div>
  </section>
  <?php elseif ($typ === 'kontakt'):
        // LE TÉLÉPHONE ET L'E-MAIL, sur la page d'accueil, et cliquables :
        // sur un téléphone, « zadzwoń » doit appeler, pas faire recopier.
        $tel = trim((string) ($S['footer.phone'] ?? '')); $mail = trim((string) ($S['footer.email'] ?? ''));
        $telHref = tel_href($tel);
        if ($telHref !== '' || $mail !== ''): ?>
  <section class="wrap block kontakt-dom" id="kontakt-dane">
    <div class="kontakt-karta">
      <div class="kontakt-txt">
        <p class="eyebrow"><?= e($S['home.contact.eyebrow'] ?? '') ?></p>
        <h2><?= e($S['home.contact.title'] ?? '') ?></h2>
        <p><?= e($S['home.contact.lead'] ?? '') ?></p>
      </div>
      <div class="kontakt-dane">
        <?php if ($telHref !== ''): ?>
        <a class="kontakt-poz" href="<?= e($telHref) ?>"><?= function_exists('ikona_kontaktu') ? ikona_kontaktu('telefon') : '' ?>
          <span><small><?= e($S['home.contact.phone'] ?? '') ?></small><b><?= e($tel) ?></b></span></a>
        <?php endif; ?>
        <?php if ($mail !== ''): ?>
        <a class="kontakt-poz" href="<?= e('mailto:' . $mail) ?>"><?= function_exists('ikona_kontaktu') ? ikona_kontaktu('email') : '' ?>
          <span><small><?= e($S['home.contact.email'] ?? '') ?></small><b><?= e($mail) ?></b></span></a>
        <?php endif; ?>
        <a class="kontakt-poz kontakt-poz--form" href="<?= e(u('kontakt')) ?>"><?= function_exists('ikona_kontaktu') ? ikona_kontaktu('formularz') : '' ?>
          <span><b><?= e($S['home.contact.form'] ?? '') ?></b></span></a>
      </div>
    </div>
  </section>
  <?php endif; ?>
  <?php endif; ?>
<?php endforeach; ?>
</main>
<?php
    layout_footer($S);
    exit;
}

// ------------------------------------------------------------ FICHE PRODUIT -
if ($page === 'p') {
    $p = wsm_shop_product($pdo, (string) ($seg[1] ?? ''), $lang);
    if (!$p) {
        http_response_code(404);
        layout_head($S, $lang, $langs, $S['product.unknown'] ?? '', '', 'p');
        layout_header($S, $lang, $langs, $cartCount);
        echo '<main class="wrap block"><h1>' . e($S['product.unknown'] ?? '') . '</h1>'
           . '<p><a class="btn btn--brand" href="' . e(u()) . '">' . e($S['product.back'] ?? '') . '</a></p></main>';
        layout_footer($S);
        exit;
    }
    // La fiche d'un agent ou d'un pack : sa fonction, ce qu'il fait gagner,
    // ses exemples de sorties, et l'essai. Un autre produit garde sa fiche.
    if (va_on() && va_page_produit($pdo, $S, $lang, $langs, $cartCount, $p)) exit;
    $related = array_values(array_filter(wsm_shop_products($pdo, $lang), fn($x) => $x['id'] !== $p['id']));
    $related = array_slice($related, 0, 4);
    $stockLabel = $p['stock'] <= 0 ? ($S['product.on_demand'] ?? '')
        : ($p['stock'] <= 10 ? ($S['product.stock_low'] ?? '') : ($S['product.stock_in'] ?? ''));

    $ogImg = ($p['image'] ?? '') !== '' && seo_origin() !== ''
    ? (preg_match('#^https?://#i', (string) $p['image'])
        ? (string) $p['image']
        : seo_origin() . shop_base() . '/' . ltrim((string) $p['image'], '/'))
    : '';
    // La vue produit, pour GA4 et Meta, ne part qu'après l'accord (zgody.js).
    if (function_exists('wsm_ads_item')) ads_event(['n' => 'view_item', 'value' => round($p['price'] / 100, 2), 'items' => [wsm_ads_item($p)]]);
layout_head($S, $lang, $langs, $p['name'], $p['desc'] !== '' ? $p['desc'] : trim(($p['subtitle'] ?? '') . ' ' . $p['name']), 'p', $ogImg, [
        'alt' => $p['name'],
        'produit' => [
            'price:amount' => number_format(((int) $p['price']) / 100, 2, '.', ''), 'price:currency' => 'PLN',
            'availability' => (int) $p['stock'] > 0 ? 'in stock' : 'available for order', 'condition' => 'new',
            'brand' => (string) ($p['brand']['name'] ?? ($S['brand'] ?? '')), 'retailer_item_id' => (string) ($p['sku'] ?: $p['id']),
        ],
    ]);
    layout_header($S, $lang, $langs, $cartCount);
    // Le prix balisé sort du MÊME tableau que le prix affiché douze lignes
    // plus bas : un écart entre les deux fait retirer les résultats enrichis
    // du site entier, et ce serait mérité.
    seo_product($p, $lang, WSM_SHOP_DEFAULT_LANG,
                (function_exists('wsm_ads_ship_min') ? ['ship' => wsm_ads_ship_min($pdo, (int) $p['weight_g']), 'handling' => wsm_ads_handling_days()] : [])
                + ['sklep' => (string) ($S['brand'] ?? '')]);
    ?>
<main class="wrap block">
  <?php // Le fil d'Ariane passe par le RAYON du produit : « Sklep › Mąki ›
        // Mąka tortowa », et le rayon ramène à son onglet du catalogue.
        $rayon = ($p['category'] !== '' && $p['category_id'] > 0)
            ? [$p['category'] => u('', ['k' => $p['category_id']]) . '#katalog']
            : [($S['catalog.title'] ?? $S['nav.shop'] ?? 'Katalog') => u() . '#katalog'];
        layout_crumbs([($S['nav.shop'] ?? 'Sklep') => u()] + $rayon + [$p['name'] => null]); ?>
  <div class="product">
    <div class="product-media"><?= product_galeria($p) ?>
      <?php // Le badge du produit sur la photo de la fiche : caché par défaut (shop.css),
            // montré par le thème qui le veut (ex. « Handmade »). ?>
      <?php if ($p['badge'] !== ''): ?><span class="badge badge--foto" aria-hidden="true"><?= e($p['badge']) ?></span><?php endif; ?></div>
    <div class="product-buy">
      <?php if ($p['brand']): ?>
      <div class="brand-line">
        <?= brand_mark($p['brand'], 'brand-mark brand-mark--lg') ?>
        <span class="brand-name">
          <span class="mono eyebrow"><?= e($S['product.brand'] ?? '') ?></span>
          <?php if (($p['brand']['site'] ?? '') !== ''): ?>
            <a href="<?= e($p['brand']['site']) ?>" target="_blank" rel="noopener nofollow"><?= e($p['brand']['name']) ?></a>
          <?php else: ?>
            <b><?= e($p['brand']['name']) ?></b>
          <?php endif; ?>
        </span>
      </div>
      <?php endif; ?>
      <?php if ($p['subtitle'] !== ''): ?><p class="mono eyebrow"><?= e($p['subtitle']) ?></p><?php endif; ?>
      <h1><?= e($p['name']) ?></h1>
      <p class="price price--lg"><?= frozen_mark($p) ?><?= e(cena($p['price'])) ?><?= cena_jednostka($p) ?><small><?= e($S['price.vat_incl'] ?? '') ?></small><?php
        if (!empty($p['price_per_kg'])): ?><span class="za-kg mono"><?= e(cena($p['price_per_kg'])) ?><?= e($S['price.per_kg'] ?? '') ?></span><?php endif; ?></p>
      <?php if ($kurs = cena_kurs()): ?><p class="muted cena-pln"><?= e(str_replace(['{x}', '{kurs}', '{data}'],
              [zl($p['price']), number_format($kurs['mid'], 4, ',', ''), date('d.m.Y', strtotime($kurs['data']))],
              $S['price.pay_pln'] ?? 'Płatność w złotych: {x} (kurs NBP z {data}: 1 € = {kurs} zł).')) ?></p><?php endif; ?>
      <p class="mono muted"><?= e(zl($p['price_net'])) ?> <?= e($S['price.net'] ?? '') ?>
        · <?= e($S['price.vat_short'] ?? 'VAT') ?> <?= e(wsm_vat_percent((float) $p['vat_rate'])) ?> %
        · <?= e($S['product.' . ($p['stock'] <= 0 ? 'stock_out' : 'stock_in')] ?? '') ?></p>

      <?php if ($p['is_frozen']) frozen_notice($S); ?>
      <?php // L'ACHAT, COMME CHEZ APPLE (maquette « UX style Apple ») : on choisit
            // une QUANTITÉ dans des cartes, et chaque carte dit déjà son prix et
            // sa remise. Les cartes au-delà de « 1 » sont exactement les
            // quantités qui font franchir un palier de Rabaty, panier compris :
            // « Kup 15 kg, aby otrzymać rabat 10 % », écrit en cartes qu'on
            // touche. shop.js recalcule la boîte des paliers et le total ;
            // sans lui, les cartes sont de vrais boutons radio et le formulaire
            // part tel quel. Un produit sans poids ne fait pas avancer la
            // remise : il garde le simple champ de quantité.
            $waga  = (int) $p['weight_g'];
            $progi = $waga > 0 ? progi_rabatu($pdo) : [];
            $wKosz = $progi ? waga_koszyka($pdo, $cart) : 0;
            $rabatDla = function (int $g) use ($progi): float {
                $r = 0.0; foreach ($progi as $t) if ($g >= $t['g'] && $t['p'] > $r) $r = $t['p'];
                return $r;
            };
            $opcje = [1];
            foreach ($progi as $t) {
                $n = (int) ceil(($t['g'] - $wKosz) / max(1, $waga));
                if ($n > 1 && $n <= WSM_SHOP_MAX_QTY && !in_array($n, $opcje, true) && count($opcje) < 4) $opcje[] = $n;
            }
            $maxQ = (int) WSM_SHOP_MAX_QTY; ?>
      <div class="kup" id="kup">
        <form class="buy-form" id="kup-form" method="post" action="<?= e(u('koszyk')) ?>" data-add <?= !empty($p['is_frozen']) ? 'data-frozen' : '' ?> data-cena="<?= (int) $p['price'] ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="add" value="<?= e($p['id']) ?>">
          <?php if ($progi): ?>
          <h2 class="kup-tytul"><?= e($S['product.qty_title'] ?? '') ?> <span><?= e($S['product.qty_sub'] ?? '') ?></span></h2>
          <div class="ile-opcje" role="radiogroup" aria-label="<?= e($S['product.qty'] ?? '') ?>"
               data-t-badge="<?= e($S['product.discount_badge'] ?? 'rabat {p} %') ?>">
            <?php foreach ($opcje as $i => $n): $r = $rabatDla($wKosz + $n * $waga); ?>
            <label class="ile-opcja" data-n="<?= $n ?>">
              <input type="radio" name="ile" value="<?= $n ?>"<?= $i === 0 ? ' checked' : '' ?>>
              <span class="ile-txt"><b><?= e(kg_txt($n * $waga)) ?></b><small><?= $n ?> × <?= e($p['unit'] !== '' ? $p['unit'] : kg_txt($waga)) ?></small></span>
              <?php // Le prix et l'insigne se redessinent après un ajout sur place
                    // (shop.js) : le panier pèse alors plus, la remise change. ?>
              <span class="ile-cena"><span data-ile-cena><?= e(zl((int) round($p['price'] * $n * (1 - $r / 100)))) ?></span><em data-ile-rabat<?= $r > 0 ? '' : ' hidden' ?>><?= $r > 0 ? e(str_replace('{p}', procent_txt($r), $S['product.discount_badge'] ?? 'rabat {p} %')) : '' ?></em></span>
            </label>
            <?php endforeach; ?>
            <label class="ile-opcja ile-opcja--inna">
              <input type="radio" name="ile" value="inna">
              <span class="ile-txt"><b><?= e($S['product.qty_other'] ?? '') ?></b><small><?= e(str_replace('{max}', (string) $maxQ, $S['product.qty_other_sub'] ?? '')) ?></small></span>
              <?php // Le champ est DANS l'étiquette de la carte, dont le contrôle est
                    // le bouton radio : il porte donc son propre nom (aria-label). ?>
              <span class="qty qty--inna"><input type="number" name="qty" value="1" min="1" max="<?= $maxQ ?>" inputmode="numeric"
                     aria-label="<?= e($S['product.qty_other'] ?? ($S['product.qty'] ?? '')) ?>"></span>
            </label>
          </div>

          <?php $stP = stan_progu($progi, $wKosz + $waga); ?>
          <?php // data-w-koszyku, et SURTOUT pas data-koszyk : ce nom-là marque le
                // panier vivant (shop.js). Porté ici, il faisait prendre la fiche
                // pour un panier, elle était remplacée après chaque ajout et
                // perdait ses écouteurs (total figé, barre d'achat disparue). ?>
          <div class="prog-rabat" data-prog data-waga="<?= $waga ?>" data-w-koszyku="<?= (int) $wKosz ?>"
               data-progi="<?= e((string) json_encode($progi)) ?>"
               data-t-next="<?= e($S['product.tier_next'] ?? '') ?>" data-t-top="<?= e($S['product.tier_top'] ?? '') ?>"
               data-t-have="<?= e($S['product.tier_have'] ?? '') ?>" data-t-cart="<?= e($S['product.tier_cart'] ?? '') ?>">
            <?= ikona_prezentu() ?>
            <div class="prog-tresc">
              <p class="prog-zdanie" data-prog-zdanie aria-live="polite"><?= $stP['next']
                  ? zdanie_html($S['product.tier_next'] ?? '', ['{x}' => kg_txt($stP['missing']), '{p}' => procent_txt($stP['next']['p'])])
                  : zdanie_html($S['product.tier_top'] ?? '', ['{p}' => procent_txt($stP['have'])]) ?></p>
              <div class="prog-pasek" aria-hidden="true"><i data-prog-pasek style="width:<?= (int) $stP['pct'] ?>%"></i></div>
              <p class="prog-dopisek">
                <span class="prog-ma" data-prog-ma<?= $stP['next'] && $stP['have'] > 0 ? '' : ' hidden' ?>><?= e(str_replace('{p}', procent_txt($stP['have']), $S['product.tier_have'] ?? '')) ?></span>
                <span class="prog-kosz" data-prog-kosz<?= $wKosz > 0 ? '' : ' hidden' ?>><?= e(str_replace('{k}', kg_txt($wKosz), $S['product.tier_cart'] ?? '')) ?></span>
                <span class="prog-lista"><?= e(str_replace('{lista}', implode(' · ', array_map(fn($t) => strtr($S['product.tier_item'] ?? '{p} % / {kg}', ['{p}' => procent_txt($t['p']), '{kg}' => kg_txt($t['g'])]), $progi)), $S['product.tiers_list'] ?? '')) ?></span>
              </p>
            </div>
          </div>
          <?php else: ?>
          <label class="qty qty--sama">
            <span class="sr-only"><?= e($S['product.qty'] ?? '') ?></span>
            <input type="number" name="qty" value="1" min="1" max="<?= $maxQ ?>" inputmode="numeric">
          </label>
          <?php endif; ?>

          <?php // LA LIVRAISON, avant de payer : l'heure limite, les transporteurs
                // et leur prix (Dostawa), le seuil de gratuité et l'emballage
                // isotherme, les mêmes phrases que les promesses de l'accueil. ?>
          <?php // Le poids d'UNE pièce : un transporteur qui ne la prend pas
                // (Paczkomat au-delà de 25 kg, un minimum de palette) n'est pas
                // annoncé ici, le panier fait le même tri. ?>
          <?php $metodyD = wsm_shipping_methods($pdo, $lang, WSM_SHOP_HOME_COUNTRY, max(0, (int) $p['weight_g']));
                // Une formation ou une licence ne voyage pas : on annonce le mode
                // « bez wysyłki » (s'il existe), et ni Paczkomat ni seuil de port.
                $bezWysylki = $p['rodzaj'] !== 'towar'
                    ? array_values(array_filter($metodyD, fn($m) => $m['kind'] === 'brak')) : [];
                if ($p['rodzaj'] === 'towar') $metodyD = array_values(array_filter($metodyD, fn($m) => $m['kind'] !== 'brak' && $m['is_frozen'] === $p['is_frozen']));
                $darmD = $p['is_frozen'] ? '' : z_progiem((string) ($S['info.darmowa'] ?? ''), prog_darmowej($pdo)); ?>
          <h2 class="kup-tytul"><?= e($S['product.ship_title'] ?? '') ?> <span><?= e($S['product.ship_sub'] ?? '') ?></span></h2>
          <ul class="dostawa-info">
            <?php if ($bezWysylki): $bw = $bezWysylki[0]; ?>
            <li><?= ikona_promesse(2) ?><span><b><?= e($bw['label']) ?></b><?php if ($bw['note'] !== ''): ?><small><?= e($bw['note']) ?></small><?php endif; ?></span></li>
            <?php else: ?>
            <li><?= ikona_promesse(1) ?><span><b><?= e($p['is_frozen'] ? ($S['_cold'] ?: ($S['checkout.ship_frozen'] ?? 'Produkty mrożone')) : (string) ($S['promise.1.d'] ?? '')) ?></b>
              <?php if ($metodyD): ?><small><?= e(implode(' · ', array_map(fn($m) => $m['label'] . ' ' . zl($m['price']), $metodyD))) ?></small><?php endif; ?></span></li>
            <?php if ($darmD !== ''): ?><li><?= ikona_promesse(2) ?><span><b><?= e($darmD) ?></b></span></li><?php endif; ?>
            <?php endif; ?>
            <?php if (($S['promise.3.t'] ?? '') !== ''): ?><li><?= ikona_promesse(3) ?><span><b><?= e((string) $S['promise.3.t']) ?></b><small><?= e((string) ($S['promise.3.d'] ?? '')) ?></small></span></li><?php endif; ?>
          </ul>

          <div class="kup-razem">
            <p><span><?= e($S['product.total'] ?? '') ?></span> <b data-kup-razem><?= e(zl((int) $p['price'])) ?></b>
              <em data-kup-oszczednosc data-t="<?= e($S['product.save'] ?? '') ?>" hidden></em></p>
            <small><?= e($S['product.total_note'] ?? '') ?></small>
          </div>
          <button class="btn btn--accent btn--lg btn--block" type="submit"><?= e($S['product.add'] ?? '') ?></button>
        </form>
        <?php if ($p['stock'] <= 0) notice('warn', $S['product.on_demand_note'] ?? ''); ?>
        <p class="stock"><?= e($stockLabel) ?></p>
      </div>

      <?php // CE QUE LE CLIENT CHERCHE AVANT DE PAYER, en clair et dans l'ordre
            // de la maquette de l'équipe : la référence, le rayon, puis comment
            // il recevra et comment il paiera. ?>
      <dl class="buy-meta">
        <?php if ($p['sku'] !== ''): ?><div><dt><?= e($S['product.sku'] ?? '') ?></dt><dd class="mono"><?= e($p['sku']) ?></dd></div><?php endif; ?>
        <?php if ($p['category'] !== '' && $p['category_id'] > 0): ?>
        <div><dt><?= e($S['product.category'] ?? '') ?></dt><dd><a href="<?= e(u('', ['k' => $p['category_id']]) . '#katalog') ?>"><?= e($p['category']) ?></a></dd></div>
        <?php endif; ?>
      </dl>
      <?php $telP = trim((string) ($S['footer.phone'] ?? '')); if (tel_href($telP) !== ''): ?>
      <p class="kup-pomoc"><?= ikona_kontaktu('telefon') ?><span><?= e($S['product.help'] ?? '') ?> <a href="<?= e(tel_href($telP)) ?>"><?= e($telP) ?></a></span></p>
      <?php endif; ?>
      <?= metody_html($pdo, $S, 'metody--karta') ?>
    </div>
  </div>

  <?php // LA DESCRIPTION, LES PROPRIÉTÉS, LES VALEURS NUTRITIVES, trois blocs
        // distincts, plus « tout fondu dans un seul texte ». Les propriétés
        // s'écrivent ligne à ligne dans la console (Opakowanie, Skład…) ; les
        // valeurs nutritives sont des chiffres pour 100 g, dans l'ordre légal.
        $opis = opis_html((string) $p['desc']);
        $wlasc = [];
        if ($p['origin'] !== '') $wlasc[] = [$S['product.origin'] ?? '', $p['origin']];
        if ($p['cocoa'] !== '')  $wlasc[] = [$S['product.cocoa'] ?? '', $p['cocoa']];
        if ($p['weight_g'] > 0)  $wlasc[] = [$S['product.weight'] ?? '', number_format($p['weight_g'] / 1000, 3, ',', ' ') . ' kg'];
        foreach (wsm_product_props($S, (string) $p['id']) as $pr) $wlasc[] = $pr;
        if ($p['ean'] !== '')    $wlasc[] = [$S['product.ean'] ?? 'EAN', $p['ean']];
        $nutri = wsm_nutrition_rows((array) ($p['nutrition'] ?? []), $S); ?>
  <?php if ($opis !== '' || $wlasc || $nutri): ?>
  <div class="product-info">
    <?php if ($opis !== ''): ?>
    <section class="product-opis">
      <h2><?= e($S['product.desc_title'] ?? '') ?></h2>
      <div class="prose"><?= $opis ?></div>
    </section>
    <?php endif; ?>
    <?php if ($wlasc || $nutri): ?>
    <div class="product-tabele">
      <?php if ($wlasc): ?>
      <section class="product-tabela">
        <h2><?= e($S['product.props'] ?? '') ?></h2>
        <dl class="tabela"><?php foreach ($wlasc as [$k, $v]): ?>
          <div><dt><?= e((string) $k) ?></dt><dd><?= e((string) $v) ?></dd></div><?php endforeach; ?>
        </dl>
      </section>
      <?php endif; ?>
      <?php if ($nutri): ?>
      <section class="product-tabela product-tabela--nutri">
        <h2><?= e($S['product.nutrition'] ?? '') ?></h2>
        <dl class="tabela"><?php foreach ($nutri as [$k, $v, $sous]): ?>
          <div<?= $sous ? ' class="pod"' : '' ?>><dt><?= e((string) $k) ?></dt><dd><?= e((string) $v) ?></dd></div><?php endforeach; ?>
        </dl>
      </section>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($related): ?>
  <section class="block">
    <div class="section-head"><h2><?= e($S['product.related'] ?? '') ?></h2></div>
    <div class="grid">
      <?php foreach ($related as $r): ?>
      <article class="card">
        <a class="card-media" href="<?= e(u('p/' . $r['slug'])) ?>"><?= product_visual($r, 'card-photo') ?></a>
        <div class="card-body">
          <p class="card-meta mono"><?= e($r['subtitle']) ?></p>
          <h3><a href="<?= e(u('p/' . $r['slug'])) ?>"><?= e($r['name']) ?></a></h3>
          <div class="card-buy"><span class="price"><?= frozen_mark($r) ?><?= e(cena($r['price'])) ?></span></div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php // LA BARRE D'ACHAT, collée en bas de l'écran pendant qu'on lit la
        // description et les tableaux, comme sur les pages Apple. Son bouton
        // envoie le formulaire du haut (form="kup-form") : la quantité
        // choisie part avec, même sans JavaScript. shop.js la cache tant que
        // le vrai bouton est à l'écran et y recopie le total. ?>
  <div class="kup-pasek is-ukryty" data-kup-pasek>
    <div class="kup-pasek-in">
      <span class="kup-pasek-txt"><b><?= e($p['name']) ?></b><span data-kup-pasek-razem><?= e(zl((int) $p['price'])) ?></span></span>
      <button class="btn btn--accent" type="submit" form="kup-form"><?= e($S['product.add'] ?? '') ?></button>
    </div>
  </div>
</main>
<?php
    layout_footer($S);
    exit;
}

// ------------------------------------------------------------------ CONTACT -
//  Le message entre dans la MESSAGERIE, pas dans un e-mail : même écran, même
//  recherche, même statuts que le courrier reçu, et rien n'est perdu si le
//  SMTP est muet. Voir php-api/contact.php pour les trois filtres anti-robot.
// ==================== NEWSLETTER I SMS (marketing.php) ======================
//  Quatre gestes, une seule page : s'inscrire (formulaire du pied ou de cette
//  page), confirmer son adresse (lien du mail), se désinscrire de l'e-mail
//  (lien signé), se désinscrire des SMS (lien court /s/…). Se désinscrire
//  demande UN clic de confirmation : les antivirus de messagerie ouvrent les
//  liens tout seuls, et ne doivent pas désinscrire à la place du client.
if ($page === 'newsletter' || $page === 's') {
    require_once $WSM_API_DIR . '/marketing.php';
    require_once $WSM_API_DIR . '/contact.php';      // le piège et l'horodatage, comme le contact
    $titre = $S['nl.title'] ?? 'Newsletter';
    $msg = ''; $msgKind = 'ok'; $bouton = null; $v = []; $nlErr = []; $formulaire = false;
    $etape = (string) ($seg[1] ?? '');

    if ($page === 's') {
        $tok = preg_replace('/[^a-z0-9]/', '', strtolower($etape)) ?? '';
        $titre = $S['nl.sms_unsub_title'] ?? '';
        $q = $pdo->prepare("SELECT sms_status FROM wsm_subscribers WHERE sms_token = ? AND sms_token <> ''");
        $q->execute([$tok]);
        $etat = $q->fetchColumn();
        $marque = (string) ($S['brand'] ?? '');
        if ($etat === false) { $msg = $S['nl.bad_link'] ?? ''; $msgKind = 'warn'; }
        elseif ($etat === 'oczekuje') {
            // Le lien du SMS de confirmation : le TÉLÉPHONE l'ouvre, un bouton
            // confirme (un aperçu de lien qui « ouvre » tout seul ne le presse pas).
            $titre = $S['nl.sms_confirm_title'] ?? $titre;
            if ($method === 'POST' && ($_POST['a'] ?? '') === 'potwierdz') {
                $okSms = wsm_mkt_sms_confirm($pdo, $tok);
                $msg = $okSms ? ($S['nl.sms_ok'] ?? '') : ($S['nl.bad_link'] ?? ''); $msgKind = $okSms ? 'ok' : 'warn';
            } elseif ($method === 'POST') {
                wsm_mkt_unsub_sms($pdo, $tok);
                $msg = $S['nl.sms_unsub_done'] ?? '';
            } else {
                $msg = str_replace('{sklep}', $marque, (string) ($S['nl.sms_confirm_ask'] ?? '')); $msgKind = 'info';
                $bouton = ['action' => u('s/' . $tok), 'label' => $S['nl.sms_confirm_btn'] ?? '', 'champs' => ['a' => 'potwierdz']];
            }
        }
        elseif ($method === 'POST' || $etat === 'wypisany') {
            if ($method === 'POST') wsm_mkt_unsub_sms($pdo, $tok);
            $msg = $S['nl.sms_unsub_done'] ?? '';
        } else {
            $msg = $S['nl.sms_unsub_ask'] ?? ''; $msgKind = 'info';
            $bouton = ['action' => u('s/' . $tok), 'label' => $S['nl.unsub_btn'] ?? '', 'champs' => []];
        }
    } elseif ($etape === 'potwierdz') {
        // Un bouton, pas le simple clic : les antivirus de messagerie ouvrent
        // les liens tout seuls, et une confirmation automatique effacerait un
        // refus donné plus tôt par la personne.
        $tk = preg_replace('/[^a-f0-9]/', '', (string) ($method === 'POST' ? ($_POST['t'] ?? '') : ($_GET['t'] ?? ''))) ?? '';
        if ($method === 'POST') {
            [$ok] = wsm_mkt_confirm($pdo, $tk);
            $titre = $S['nl.confirmed_title'] ?? '';
            $msg = $ok ? ($S['nl.confirmed'] ?? '') : ($S['nl.bad_link'] ?? '');
            $msgKind = $ok ? 'ok' : 'warn';
        } else {
            $msg = $S['nl.confirm_ask'] ?? ''; $msgKind = 'info';
            $bouton = ['action' => u('newsletter/potwierdz'), 'label' => $S['nl.confirm_btn'] ?? '', 'champs' => ['t' => $tk]];
        }
    } elseif ($etape === 'wypisz') {
        $titre = $S['nl.unsub_title'] ?? '';
        $src = $method === 'POST' ? $_POST : $_GET;
        $em = (string) ($src['e'] ?? ''); $tk = (string) ($src['t'] ?? '');
        $rf = preg_replace('/[^a-z0-9:]/', '', (string) ($src['r'] ?? '')) ?? '';
        if (!wsm_mkt_token_email_ok($em, $tk)) { $msg = $S['nl.bad_link'] ?? ''; $msgKind = 'warn'; }
        elseif ($method === 'POST') { wsm_mkt_unsub_email($pdo, $em, $rf); $msg = $S['nl.unsub_done'] ?? ''; }
        else {
            $msg = str_replace('{email}', $em, $S['nl.unsub_ask'] ?? ''); $msgKind = 'info';
            $bouton = ['action' => u('newsletter/wypisz'), 'label' => $S['nl.unsub_btn'] ?? '',
                       'champs' => ['e' => $em, 't' => $tk, 'r' => $rf]];
        }
    } else {
        $formulaire = true;
        if ($method === 'POST') {
            $v = $_POST;
            $ip = wsm_contact_ip();
            [$tsOk] = wsm_contact_stamp_ok((string) ($_POST['_ts'] ?? ''));
            $robot = trim((string) ($_POST['firma_www'] ?? '')) !== '' || !$tsOk;
            if (!$robot && $ip !== '') {
                // Cinq inscriptions par heure et par adresse IP : au-delà, c'est un robot.
                $q = $pdo->prepare("SELECT COUNT(*) FROM wsm_subscribers WHERE ip = ? AND updated_at >= ?");
                $q->execute([$ip, date('Y-m-d H:i:s', time() - 3600)]);
                $robot = (int) $q->fetchColumn() >= 5;
            }
            $chceNl = !empty($_POST['zgoda_nl']); $chceSms = !empty($_POST['zgoda_sms']);
            if (wsm_mkt_email_norm((string) ($_POST['email'] ?? '')) === '') $nlErr['email'] = $S['nl.err_email'] ?? '';
            if (!$chceNl && !$chceSms) $nlErr['zgoda'] = $S['nl.err_consent'] ?? '';
            if ($chceSms && wsm_mkt_phone((string) ($_POST['phone'] ?? '')) === '') $nlErr['phone'] = $S['nl.err_phone'] ?? '';
            if (!$nlErr) {
                // Un robot reçoit la même réponse qu'un humain : lui dire non lui
                // apprendrait à contourner.
                if (!$robot) {
                    // La preuve : le texte des cases tel que le SERVEUR l'affiche,
                    // jamais ce qu'un formulaire renverrait.
                    [$zNl, $zSms] = nl_textes_zgody($S);
                    wsm_mkt_subscribe($pdo, [
                        'email' => (string) $_POST['email'], 'phone' => (string) ($_POST['phone'] ?? ''), 'lang' => $lang,
                        'source' => 'strona', 'newsletter' => $chceNl, 'sms' => $chceSms, 'ip' => $ip,
                        'tekst_email' => $chceNl ? $zNl : '', 'tekst_sms' => $chceSms ? $zSms : '',
                    ]);
                }
                $msg = trim(($chceNl ? str_replace('{email}', strtolower(trim((string) $_POST['email'])), $S['nl.check_mail'] ?? '') : '')
                          . ' ' . ($chceSms ? ($S['nl.sms_check'] ?? '') : ''));
                $formulaire = false; $v = [];
            }
        }
    }

    $GLOBALS['WSM_PAS_DE_NL'] = true;        // pas deux formulaires sur la même page
    layout_head($S, $lang, $langs, $titre, $S['nl.lead'] ?? '', 'newsletter');
    layout_header($S, $lang, $langs, $cartCount);
    ?>
<main class="wrap block nl-page">
  <h1><?= e($titre) ?></h1>
  <?php if ($msg !== '') notice($msgKind, $msg); ?>
  <?php if ($bouton): ?>
  <form method="post" action="<?= e($bouton['action']) ?>">
    <?= csrf_field() ?>
    <?php foreach ($bouton['champs'] as $k => $x): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($x) ?>"><?php endforeach; ?>
    <button class="btn btn--brand" type="submit"><?= e($bouton['label']) ?></button>
  </form>
  <?php endif; ?>
  <?php if ($formulaire): ?>
  <p class="lead"><?= e($S['nl.lead'] ?? '') ?></p>
  <?php nl_form($S, $v, $nlErr); ?>
  <?php endif; ?>
  <p><a class="btn btn--ghost" href="<?= e(u()) ?>"><?= e($S['cart.empty_cta'] ?? '') ?></a></p>
</main>
<?php
    layout_footer($S);
    exit;
}

// ---------------------------------------------------------- FORMULAIRES -----
//  /f/<adresse> : les formulaires construits dans Marketing → Formularze.
//  Même fabrique que Kontakt (piège, jeton horodaté, plafond par IP), et la
//  preuve de l'accord recomposée ici, jamais renvoyée par le navigateur.
if ($page === 'f' && is_file($WSM_API_DIR . '/formularze.php')) {
    require_once $WSM_API_DIR . '/formularze.php';
    $form = wsm_form_by_slug($pdo, (string) ($seg[1] ?? ''));
    if (!$form) {
        http_response_code(404);
        layout_head($S, $lang, $langs, '404', '', 'koszyk');
        layout_header($S, $lang, $langs, $cartCount);
        echo '<main class="wrap block"><h1>404</h1><p class="muted">' . e($S['form.not_found'] ?? '') . '</p>'
           . '<p><a class="btn btn--brand" href="' . e(u()) . '">' . e($S['cart.empty_cta'] ?? '') . '</a></p></main>';
        layout_footer($S);
        exit;
    }
    $sprzedawca = trim((string) ($S['seller.name'] ?? '')) !== '' ? (string) $S['seller.name'] : (string) ($S['brand'] ?? '');
    $tZgoda = str_replace('{sprzedawca}', $sprzedawca, (string) ($S['form.consent'] ?? ''));
    [$tNl] = nl_textes_zgody($S);
    $fErr = []; $fv = [];
    if ($method === 'POST') {
        [$fid, $fErr] = wsm_form_submit($pdo, $form, $_POST, ['zgoda' => $tZgoda, 'nl' => $tNl], $lang);
        // Un robot repéré reçoit la page de remerciement, comme tout le monde :
        // lui dire pourquoi il est refusé lui apprendrait quoi corriger.
        if ($fid || isset($fErr['_bot'])) redirect(u('f/' . $form['slug'], ['ok' => 1]));
        $fv = $_POST;
    }
    $ok = isset($_GET['ok']);
    // La case newsletter est déjà dans ce formulaire : pas un second
    // formulaire d'inscription dans le pied de la même page.
    if (!empty($form['newsletter'])) $GLOBALS['WSM_PAS_DE_NL'] = true;
    layout_head($S, $lang, $langs, (string) $form['nazwa'], mb_substr(trim((string) $form['wstep']), 0, 160), 'f');
    layout_header($S, $lang, $langs, $cartCount);
    ?>
<main class="wrap block formularz">
  <?php layout_crumbs([($S['nav.shop'] ?? 'Sklep') => u(), (string) $form['nazwa'] => null]); ?>
  <h1><?= e((string) $form['nazwa']) ?></h1>
  <?php if (trim((string) $form['wstep']) !== ''): ?><p class="lead"><?= nl2br(e((string) $form['wstep'])) ?></p><?php endif; ?>
  <?php if ($ok): ?>
    <?php notice('ok', trim((string) $form['podziekowanie']) !== '' ? (string) $form['podziekowanie'] : (string) ($S['form.sent'] ?? '')); ?>
    <p><a class="btn btn--brand" href="<?= e(u()) ?>"><?= e($S['cart.empty_cta'] ?? '') ?></a></p>
  <?php else: ?>
    <?php if (isset($fErr['_limit'])) notice('error', $fErr['_limit']); elseif ($fErr) notice('error', $S['contact.error'] ?? ''); ?>
    <form method="post" class="checkout-form" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="_ts" value="<?= e(wsm_contact_stamp()) ?>">
      <div class="hp" aria-hidden="true">
        <label for="f-firma_www">Nie wypełniaj tego pola</label>
        <input type="text" id="f-firma_www" name="firma_www" tabindex="-1" autocomplete="off" value="">
      </div>
      <fieldset>
        <p class="hint"><?= e($S['contact.required'] ?? '') ?></p>
        <?php foreach ($form['pola_list'] as $pole):
            $pid = (string) $pole['id']; $id = 'f-' . $pid; $err = $fErr[$pid] ?? '';
            $val = (string) (($fv['p'] ?? [])[$pid] ?? ''); $req = !empty($pole['wymagane']);
            $aria = $err ? ' aria-invalid="true" aria-describedby="' . e($id) . '-e"' : '';
            $name = 'p[' . e($pid) . ']'; ?>
        <p class="field<?= $err ? ' has-error' : '' ?><?= $pole['typ'] === 'textarea' ? ' wide' : '' ?>">
          <?php if ($pole['typ'] === 'checkbox'): ?>
          <label class="check" for="<?= e($id) ?>"><input type="checkbox" id="<?= e($id) ?>" name="<?= $name ?>" value="1"<?= $val !== '' ? ' checked' : '' ?><?= $aria ?>>
            <span><?= e((string) $pole['etykieta']) ?><?= $req ? ' <span aria-hidden="true">*</span>' : '' ?></span></label>
          <?php else: ?>
          <label for="<?= e($id) ?>"><?= e((string) $pole['etykieta']) ?><?= $req ? ' <span aria-hidden="true">*</span>' : '' ?></label>
          <?php if ($pole['typ'] === 'textarea'): ?>
          <textarea id="<?= e($id) ?>" name="<?= $name ?>" rows="5" maxlength="5000"<?= $req ? ' required' : '' ?><?= $aria ?>><?= e($val) ?></textarea>
          <?php elseif ($pole['typ'] === 'select'): ?>
          <select id="<?= e($id) ?>" name="<?= $name ?>"<?= $req ? ' required' : '' ?><?= $aria ?>>
            <option value=""><?= e($S['form.choose'] ?? '-') ?></option>
            <?php foreach ((array) $pole['opcje'] as $o): ?><option<?= $val === (string) $o ? ' selected' : '' ?>><?= e((string) $o) ?></option><?php endforeach; ?>
          </select>
          <?php else:
              $typ = ['email' => 'email', 'tel' => 'tel', 'number' => 'number', 'date' => 'date'][$pole['typ']] ?? 'text';
              $ac = ['email' => 'email', 'tel' => 'tel'][$pole['typ']] ?? ($pid === 'imie' ? 'name' : ($pid === 'firma' ? 'organization' : '')); ?>
          <input id="<?= e($id) ?>" name="<?= $name ?>" type="<?= $typ ?>" value="<?= e($val) ?>" maxlength="300"<?= $req ? ' required' : '' ?><?= $ac !== '' ? ' autocomplete="' . $ac . '"' : '' ?><?= $pole['typ'] === 'nip' ? ' inputmode="numeric"' : '' ?><?= $pole['typ'] === 'number' ? ' min="0" step="1"' : '' ?><?= $aria ?>>
          <?php endif; endif; ?>
          <?php if ($err): ?><small class="err" id="<?= e($id) ?>-e"><?= e($err) ?></small><?php endif; ?>
        </p>
        <?php endforeach; ?>
        <p class="field wide<?= isset($fErr['zgoda']) ? ' has-error' : '' ?>">
          <label class="check" for="f-zgoda"><input type="checkbox" id="f-zgoda" name="zgoda" value="1"<?= !empty($fv['zgoda']) ? ' checked' : '' ?>>
            <span><?= e($tZgoda) ?> <a href="<?= e(u('prywatnosc')) ?>"><?= e($S['legal.privacy'] ?? '') ?></a> <span aria-hidden="true">*</span></span></label>
          <?php if (isset($fErr['zgoda'])): ?><small class="err"><?= e($fErr['zgoda']) ?></small><?php endif; ?>
        </p>
        <?php if (!empty($form['newsletter'])): ?>
        <p class="field wide">
          <label class="check" for="f-zgoda_nl"><input type="checkbox" id="f-zgoda_nl" name="zgoda_nl" value="1"<?= !empty($fv['zgoda_nl']) ? ' checked' : '' ?>>
            <span><?= e($tNl) ?></span></label>
        </p>
        <?php endif; ?>
      </fieldset>
      <p class="pay-info"><button class="btn btn--brand" type="submit"><?= e($S['form.submit'] ?? ($S['contact.submit'] ?? '')) ?></button></p>
    </form>
  <?php endif; ?>
</main>
<?php
    layout_footer($S);
    exit;
}

// --------------------------------------------------------- CZAT Z TROOPEM -
// La bulle en bas à droite (lib.php → czat_okno_html) envoie ici la question
// et les derniers messages (JSON). Claude répond s'il est configuré, sous les
// plafonds (php-api/czat.php) ; sinon, ou en cas de panne, la recherche de
// Troop. La réponse : le texte, les produits en lignes « + » (troop_wiersz),
// et l'offre de rappel. Les identifiants que le modèle cite sont vérifiés
// contre le catalogue : rien d'inventé n'atteint la page.
if ($page === 'czat' && count($seg) === 1 && czat_on() && $method === 'POST') {
    require_once $WSM_API_DIR . '/czat.php';
    require_once $WSM_API_DIR . '/contact.php';           // wsm_contact_ip()
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    // Un formulaire ordinaire (le jeton anti-CSRF y est vérifié comme partout,
    // plus haut) ; l'historique voyage en JSON dans un champ.
    wsm_czat_ensure($pdo);
    $pytanie = trim(mb_substr((string) ($_POST['q'] ?? ''), 0, WSM_CZAT_MAX_ZNAKI));
    $historia = [];
    $hRaw = json_decode((string) ($_POST['historia'] ?? '[]'), true);
    foreach (array_slice(is_array($hRaw) ? $hRaw : [], -WSM_CZAT_HISTORIA) as $m) {
        if (is_array($m)) $historia[] = ['role' => ($m['role'] ?? '') === 'assistant' ? 'assistant' : 'user', 'text' => mb_substr((string) ($m['text'] ?? ''), 0, WSM_CZAT_MAX_ZNAKI)];
    }
    $historia[] = ['role' => 'user', 'text' => $pytanie];
    $ip = wsm_contact_ip();
    if ($pytanie === '') { echo json_encode(['ok' => false]); exit; }
    if (wsm_czat_limit_ip($pdo, $ip)) {
        echo json_encode(['ok' => true, 'tekst' => troop_t($S, 'czat.limit', 'Dużo pytań naraz, zostaw numer, oddzwonimy.'), 'produkty' => '', 'rozmowa' => true, 'humor' => 'confus'], JSON_UNESCAPED_UNICODE); exit;
    }
    $prod = wsm_shop_products($pdo, $lang);
    $wg = [];
    foreach ($prod as $p) $wg[(string) $p['id']] = $p;
    $zrodlo = 'regula'; $blad = '';
    $tekst = ''; $ids = []; $rozm = false;
    if (wsm_czat_ai_on() && !wsm_czat_limit_ai($pdo)) {
        $sys = wsm_czat_system((string) ($S['brand'] ?? wsm_brand_name()), $lang, waluta(), czat_katalog($prod), czat_kity($prod, $lang),
                               [troop_t($S, 'rozmowa.przycisk', 'Umów rozmowę') . ' (the button in the chat or the header: we call back as soon as possible)',
                                'contact form: ' . u('kontakt')],
                               (string) ($S['meta.desc'] ?? ''), troop_nazwa($S));
        $r = wsm_czat_ai($sys, $historia);
        if ($r['ok']) { $zrodlo = 'ai'; $tekst = $r['odpowiedz']; $ids = $r['produkty']; $rozm = $r['rozmowa']; }
        else $blad = $r['blad'];
    }
    if ($zrodlo !== 'ai') [$tekst, $ids, $rozm] = czat_repli($prod, $pytanie, $S, $lang);
    $html = '';
    foreach (array_slice(array_values(array_unique($ids)), 0, 4) as $id) if (isset($wg[$id])) $html .= troop_wiersz($wg[$id], $S);
    wsm_czat_zapisz($pdo, $ip, $lang, $pytanie, $tekst, $zrodlo, $blad);
    echo json_encode(['ok' => true, 'tekst' => $tekst, 'produkty' => $html, 'rozmowa' => $rozm, 'zrodlo' => $zrodlo,
                      'humor' => $html !== '' ? 'content' : ($rozm ? 'moze' : 'salut')], JSON_UNESCAPED_UNICODE);
    exit;
}

// ------------------------------------------------------- UMÓW ROZMOWĘ -
// Le bouton de Troop (en-tête) ouvre une fenêtre ; sans JavaScript, ou sans
// <dialog>, il mène ici : la même demande, en page. POST : avec shop.js
// (X-Requested-With: fetch), une réponse JSON, la fenêtre reste ouverte et
// dit merci ; sans, Post/Redirect/Get vers ?ok=1. Le texte de l'accord gardé
// en base est celui de la page, recomposé ici, jamais celui du navigateur.
if ($page === 'rozmowa' && count($seg) === 1 && rozmowa_on()) {
    require_once $WSM_API_DIR . '/rozmowy.php';
    $rzErr = []; $rzV = [];
    if ($method === 'POST') {
        $rzV = $_POST;
        $zgoda = troop_t($S, 'rozmowa.zgoda', 'Zgadzam się na kontakt w sprawie mojej prośby, telefonicznie, SMS-em lub e-mailem.');
        [$rid, $rzErr] = csrf_ok() ? wsm_rozmowa_submit($pdo, array_merge($_POST, ['_zgoda' => $zgoda]), $lang) : [0, ['csrf' => 'token']];
        if (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'fetch') {
            require_once $WSM_API_DIR . '/contact.php';
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            $bledy = [];
            foreach ($rzErr as $k => $_) $bledy[str_starts_with((string) $k, '_') || $k === 'csrf' ? '_ogolny' : $k] = rozmowa_blad($S, (string) $k);
            // Le nouveau jeton est antidaté du délai minimum : le client qui corrige un
            // champ et renvoie aussitôt n'est pas un robot « trop rapide ».
            echo json_encode(['ok' => $rid > 0, 'bledy' => (object) $bledy, 'ts' => wsm_contact_stamp(time() - WSM_CONTACT_DELAI_MIN)], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($rid > 0) { header('Location: ' . u('rozmowa', ['ok' => 1]), true, 303); exit; }
    }
    layout_head($S, $lang, $langs, troop_t($S, 'rozmowa.tytul', 'Umów rozmowę z nami'), troop_t($S, 'rozmowa.lead', 'Oddzwonimy najszybciej, jak to możliwe. 5 minut przed rozmową dostaniesz SMS.'), 'rozmowa');
    layout_header($S, $lang, $langs, $cartCount);
    ?>
<main class="wrap block rozmowa-strona">
  <div class="rozmowa-glowa"><span class="troop-postac" data-humor="<?= isset($_GET['ok']) ? 'ravi' : 'salut' ?>" aria-hidden="true"></span><div>
    <h1><?= e(troop_t($S, 'rozmowa.tytul', 'Umów rozmowę z nami')) ?></h1>
    <p class="lead"><?= e(troop_t($S, 'rozmowa.lead', 'Oddzwonimy najszybciej, jak to możliwe. 5 minut przed rozmową dostaniesz SMS.')) ?></p>
  </div></div>
  <?php if (isset($_GET['ok'])): ?>
    <?php notice('ok', troop_t($S, 'rozmowa.ok_tytul', 'Dziękujemy!') . ' ' . troop_t($S, 'rozmowa.ok', 'Oddzwonimy najszybciej, jak to możliwe. 5 minut wcześniej dostaniesz SMS.')); ?>
    <p><a class="btn btn--brand" href="<?= e(u()) ?>"><?= e($S['cart.empty_cta'] ?? '') ?></a></p>
  <?php else: ?>
    <?= rozmowa_form_html($S, $rzV, $rzErr, 'rzs') ?>
  <?php endif; ?>
</main>
<?php
    layout_footer($S, $lang);
    exit;
}

if ($page === 'kontakt') {
    // $WSM_API_DIR, PAS un chemin en dur : le déploiement renomme php-api en
    // api. Écrit en dur, ce require passait en local et TUAIT la page sur le
    // serveur, 500, corps vide, aucun message dans le navigateur. Le
    // formulaire de contact a été injoignable en production tant que cette
    // ligne a nommé un dossier qui n existe que dans le dépôt.
    require_once $WSM_API_DIR . '/contact.php';

    $envoye = false; $cErr = []; $v = [];
    if ($method === 'POST') {
        $v = $_POST;
        [$cid, $cErr] = wsm_contact_submit($pdo, $_POST, $lang);
        if ($cid) { $envoye = true; $v = []; }
    } else {
        // Le sujet peut arriver de la page d'où l'on vient (le bloc B2B de
        // l'accueil pointe ici avec ?temat=wspolpraca). On le VALIDE contre la
        // liste avant de le présélectionner : un paramètre d'URL est saisi par
        // le visiteur, pas par nous, et il finirait sinon en `selected` sur une
        // option fabriquée. Inconnu, on ne présélectionne rien, le formulaire
        // s'ouvre sur son premier choix, comme si le paramètre n'existait pas.
        $t = (string) ($_GET['temat'] ?? '');
        if ($t !== '' && in_array($t, WSM_CONTACT_SUJETS, true)) $v['topic'] = $t;
    }

    layout_head($S, $lang, $langs, $S['contact.title'] ?? '', $S['contact.lead'] ?? '', 'kontakt');
    seo_kontakt($S, $lang, WSM_SHOP_DEFAULT_LANG);
    layout_header($S, $lang, $langs, $cartCount);

    // Même fabrique de champ que la caisse : un formulaire de ce site doit se
    // ressembler d'une page à l'autre, jusqu'aux messages d'erreur.
    $cField = function (string $name, string $label, array $opt = []) use ($v, $cErr) {
        $err = $cErr[$name] ?? '';
        $id  = 'k-' . $name;
        $req = $opt['required'] ?? true;
        echo '<p class="field' . ($err ? ' has-error' : '') . ($opt['wide'] ?? false ? ' wide' : '') . '">';
        echo '<label for="' . e($id) . '">' . e($label) . ($req ? ' <span aria-hidden="true">*</span>' : '') . '</label>';
        if (($opt['type'] ?? '') === 'textarea') {
            echo '<textarea id="' . e($id) . '" name="' . e($name) . '" rows="7" maxlength="5000"'
               . ($req ? ' required' : '') . ($err ? ' aria-invalid="true" aria-describedby="' . e($id) . '-e"' : '')
               . '>' . e((string) ($v[$name] ?? '')) . '</textarea>';
        } else {
            echo '<input id="' . e($id) . '" name="' . e($name) . '" type="' . e($opt['type'] ?? 'text') . '"'
               . ' value="' . e((string) ($v[$name] ?? '')) . '"'
               . ' maxlength="' . (int) ($opt['maxlength'] ?? 190) . '"'
               . ($req ? ' required' : '')
               . (isset($opt['autocomplete']) ? ' autocomplete="' . e($opt['autocomplete']) . '"' : '')
               . (isset($opt['inputmode']) ? ' inputmode="' . e($opt['inputmode']) . '"' : '')
               . ($err ? ' aria-invalid="true" aria-describedby="' . e($id) . '-e"' : '') . '>';
        }
        if ($err) echo '<small class="err" id="' . e($id) . '-e">' . e($err) . '</small>';
        echo '</p>';
    };
    ?>
<main class="wrap block">
  <?php layout_crumbs([
      ($S['nav.shop'] ?? 'Sklep') => u(),
      ($S['contact.title'] ?? 'Kontakt') => null,
  ]); ?>
  <h1><?= e($S['contact.title'] ?? '') ?></h1>
  <p class="lead"><?= e($S['contact.lead'] ?? '') ?></p>

  <?php // LE TÉLÉPHONE ET L'E-MAIL, AU-DESSUS DU FORMULAIRE. Demandé par
        // l'équipe : qui ouvre « Kontakt » cherche souvent à appeler, pas à
        // écrire. Mêmes sources que l'accueil et le pied de page (Treści :
        // footer.phone, footer.email), un numéro, un seul endroit. ?>
  <?php $kTel = trim((string) ($S['footer.phone'] ?? '')); $kTelHref = $kTel !== '' ? tel_href($kTel) : '';
        $kMail = trim((string) ($S['footer.email'] ?? ''));
        if ($kTelHref !== '' || $kMail !== ''): ?>
  <div class="kontakt-dane kontakt-dane--strona">
    <?php if ($kTelHref !== ''): ?>
    <a class="kontakt-poz" href="<?= e($kTelHref) ?>"><?= function_exists('ikona_kontaktu') ? ikona_kontaktu('telefon') : '' ?>
      <span><small><?= e($S['home.contact.phone'] ?? '') ?></small><b><?= e($kTel) ?></b></span></a>
    <?php endif; ?>
    <?php if ($kMail !== ''): ?>
    <a class="kontakt-poz" href="<?= e('mailto:' . $kMail) ?>"><?= function_exists('ikona_kontaktu') ? ikona_kontaktu('email') : '' ?>
      <span><small><?= e($S['home.contact.email'] ?? '') ?></small><b><?= e($kMail) ?></b></span></a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($envoye): ?>
    <?php notice('ok', $S['contact.sent'] ?? ''); ?>
    <p><a class="btn btn--brand" href="<?= e(u()) ?>"><?= e($S['cart.empty_cta'] ?? '') ?></a></p>
  <?php else: ?>
    <?php
    // Un robot repéré reçoit la MÊME page qu'une erreur de saisie : lui dire
    // « piège » ou « trop rapide » lui apprendrait exactement quoi corriger.
    // Le plafond par IP, lui, s'affiche, c'est peut-être un client insistant.
    if (isset($cErr['_limit']))     notice('error', $cErr['_limit']);
    elseif (isset($cErr['_db']))    notice('error', $cErr['_db']);
    elseif ($cErr)                  notice('error', $S['contact.error'] ?? '');
    ?>
    <form method="post" class="checkout-form" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="_ts" value="<?= e(wsm_contact_stamp()) ?>">
      <?php // Le piège. Hors de la tabulation et masqué à la synthèse vocale :
            // aucun humain ne peut le remplir par accident, un robot qui lit le
            // HTML le remplit presque toujours. ?>
      <div class="hp" aria-hidden="true">
        <label for="firma_www">Nie wypełniaj tego pola</label>
        <input type="text" id="firma_www" name="firma_www" tabindex="-1" autocomplete="off" value="">
      </div>

      <fieldset>
        <p class="hint"><?= e($S['contact.required'] ?? '') ?></p>
        <div class="row">
          <?php $cField('name',  $S['contact.name'] ?? '',  ['autocomplete' => 'name', 'maxlength' => 120]); ?>
          <?php $cField('email', $S['contact.email'] ?? '', ['type' => 'email', 'autocomplete' => 'email']); ?>
        </div>
        <div class="row">
          <?php $cField('phone', $S['contact.phone'] ?? '', ['required' => false, 'autocomplete' => 'tel',
                                                             'inputmode' => 'tel', 'maxlength' => 24]); ?>
          <p class="field">
            <label for="k-topic"><?= e($S['contact.topic'] ?? '') ?></label>
            <select id="k-topic" name="topic">
              <?php foreach (WSM_CONTACT_SUJETS as $code): ?>
              <option value="<?= e($code) ?>"<?= ($v['topic'] ?? '') === $code ? ' selected' : '' ?>><?= e($S['contact.topic.' . $code] ?? $code) ?></option>
              <?php endforeach; ?>
            </select>
          </p>
        </div>
        <?php $cField('message', $S['contact.message'] ?? '', ['type' => 'textarea', 'wide' => true]); ?>

        <p class="field<?= isset($cErr['consent']) ? ' has-error' : '' ?>">
          <label class="check" for="k-consent">
            <input type="checkbox" id="k-consent" name="consent" value="1"<?= !empty($v['consent']) ? ' checked' : '' ?>>
            <span><?= e($S['contact.consent'] ?? '') ?></span>
          </label>
          <?php if (isset($cErr['consent'])): ?><small class="err"><?= e($cErr['consent']) ?></small><?php endif; ?>
        </p>
      </fieldset>

      <p class="pay-info"><button class="btn btn--brand" type="submit"><?= e($S['contact.submit'] ?? '') ?></button></p>
    </form>
  <?php endif; ?>
</main>
<?php
    layout_footer($S);
    exit;
}

// -------------------------------------------------------------------- PANIER -
if ($page === 'koszyk') {
    [$q, $qErr] = wsm_shop_quote($pdo, cart_items($cart), '', $lang, [
        'explicit_delivery' => true, 'email' => (string) ($_POST['email'] ?? $_GET['email'] ?? ''),
        'voucher' => voucher_read(),
    ]);
    $mixed = isset($q['groups'][1]);
    $hasFrozen = $mixed || $q['groups'][0]['is_frozen'];
    $kasaHref = u('kasa');
    layout_head($S, $lang, $langs, $S['cart.title'] ?? '', '', 'koszyk');
    layout_header($S, $lang, $langs, $cartCount);
    ?>
<main class="wrap block">
  <?php layout_crumbs([
      ($S['nav.shop'] ?? 'Sklep') => u(),
      ($S['cart.title'] ?? 'Koszyk') => null,
  ]); ?>
  <?php if (!$q['lines']): ?>
    <h1><?= e($S['cart.title'] ?? '') ?></h1>
    <p class="muted"><?= e($S['cart.empty'] ?? '') ?></p>
    <p><a class="btn btn--brand" href="<?= e(u()) ?>"><?= e($S['cart.empty_cta'] ?? '') ?></a></p>
  <?php else: ?>
  <?php // LE PANIER SE MET À JOUR SUR PLACE (maquette de l'équipe, « interaktywnie ») :
        // « − », « + », la corbeille et le code partent
        // en arrière-plan, et shop.js remplace ce bloc [data-koszyk] par celui
        // que le serveur renvoie. Les montants restent calculés ICI, jamais
        // dans le navigateur. Sans JavaScript, chaque bouton est un vrai
        // envoi de formulaire et la page se recharge : rien ne manque. ?>
  <div class="koszyk-zywy" data-koszyk>
  <header class="torba-glowa">
    <h1><?= e(str_replace('{x}', zl($q['total_gross']), $S['cart.title_sum'] ?? '{x}')) ?></h1>
    <?php if (!$hasFrozen && ($S['promise.1.d'] ?? '') !== ''): ?><p><?= e((string) $S['promise.1.d']) ?></p><?php endif; ?>
    <a class="btn btn--accent btn--lg" href="<?= e($kasaHref) ?>"><?= e($S['cart.checkout'] ?? '') ?></a>
  </header>
  <?php if (!empty($q['backorder'])) notice('warn', $S['cart.backorder'] ?? ''); ?>

  <div class="torba-info">
    <?php // Only show a shared estimate when the available rates agree.
    $limits = array_unique(array_column($q['methods'], 'free_from'));
    $prog = !$mixed && count($limits) === 1 ? (int) reset($limits) : 0;
    $allFree = !$mixed && $q['methods'] && !in_array(false, array_column($q['methods'], 'free'), true);
    ?>
    <?php if ($allFree): ?>
    <div class="darmowa darmowa--ok">
      <span class="darmowa-znak"><?= ikona_ui('ok') ?></span>
      <p><?= e(($prog > 0 && $q['items_gross'] >= $prog) || empty($q['voucher']['free_shipping'])
               ? ($S['cart.free_ok'] ?? '') : ($S['cart.voucher_ship'] ?? '')) ?></p>
      <?= ilustracja_paczki(true) ?>
    </div>
    <?php elseif ($prog > $q['items_gross']): ?>
    <div class="darmowa">
      <div class="darmowa-tresc">
        <p><?= zdanie_html(str_contains($S['cart.free_left'] ?? '', '[') ? ($S['cart.free_left'] ?? '') : str_replace('{x}', '[{x}]', $S['cart.free_left'] ?? ''),
                           ['{x}' => zl(max(0, $prog - $q['items_gross']))]) ?></p>
        <div class="prog-pasek prog-pasek--dostawa" aria-hidden="true"><i data-pasek="dostawa" style="width:<?= max(0, min(100, (int) floor($q['items_gross'] * 100 / $prog))) ?>%"></i></div>
      </div>
      <?= ilustracja_paczki(false) ?>
    </div>
    <?php endif; ?>

    <?php // LE PALIER SUIVANT, avec ce qui manque EN KILOS, la même boîte que
          // sur la fiche produit. Elle se tait quand un code ou un compte
          // professionnel donne déjà plus que ce palier : promettre 5 % à
          // qui a 10 % ferait croire qu'il perd quelque chose.
          $progi = progi_rabatu($pdo);
          $stK = stan_progu($progi, (int) $q['weight_g']);
          $maTeraz = (float) ($q['discount_percent'] ?? 0);
          if ($progi && ($stK['next'] ? $stK['next']['p'] > $maTeraz
                                      : ($stK['have'] > 0 && ($q['discount_source'] ?? 'waga') === 'waga'))): ?>
    <div class="prog-rabat prog-rabat--koszyk">
      <?= ikona_prezentu() ?>
      <div class="prog-tresc">
        <p class="prog-zdanie"><?= $stK['next']
            ? zdanie_html($S['cart.tier_next'] ?? '', ['{x}' => kg_txt($stK['missing']), '{p}' => procent_txt($stK['next']['p'])])
            : zdanie_html($S['product.tier_top'] ?? '', ['{p}' => procent_txt($stK['have'])]) ?></p>
        <div class="prog-pasek" aria-hidden="true"><i data-pasek="rabat" style="width:<?= (int) $stK['pct'] ?>%"></i></div>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div class="cart">
    <form class="cart-lines" method="post" action="<?= e(u('koszyk')) ?>" data-koszyk-form>
      <?= csrf_field() ?>
      <?php // Le bouton par défaut du formulaire : « Entrée » dans un champ de
            // quantité applique les quantités. Sans lui, le navigateur
            // prendrait le PREMIER bouton, le « − » de la première ligne. ?>
      <button class="sr-only" type="submit" tabindex="-1" aria-hidden="true">↻</button>
      <?php foreach ($q['lines'] as $l): ?>
      <div class="cart-line">
        <a class="cart-thumb" href="<?= e(u('p/' . $l['slug'])) ?>">
          <?= product_visual(['image' => $l['image'], 'name' => $l['name'], 'from' => $l['from'], 'to' => $l['to'], 'cocoa' => '', 'unit' => ''], 'thumb') ?>
        </a>
        <div class="cart-info">
          <h2><a href="<?= e(u('p/' . $l['slug'])) ?>"><?= frozen_mark($l) ?><?= e($l['name']) ?></a></h2>
          <p class="muted"><?php if ((string) $l['unit'] !== ''): ?><?= e($l['unit']) ?> · <?php endif; ?><?= e(zl($l['unit_gross'])) ?> <?= e($S['price.vat_incl'] ?? '') ?></p>
        </div>
        <div class="stepper">
          <button class="stepper-btn" type="submit" name="krok[<?= e($l['id']) ?>]" value="-1"
                  aria-label="<?= e(($S['cart.minus'] ?? '−') . ': ' . $l['name']) ?>"><?= ikona_ui('minus') ?></button>
          <label class="qty">
            <span class="sr-only"><?= e($S['cart.qty'] ?? '') ?></span>
            <input type="number" name="set[<?= e($l['id']) ?>]" value="<?= (int) $l['qty'] ?>" min="0" max="<?= (int) WSM_SHOP_MAX_QTY ?>" inputmode="numeric">
          </label>
          <button class="stepper-btn" type="submit" name="krok[<?= e($l['id']) ?>]" value="1"
                  aria-label="<?= e(($S['cart.plus'] ?? '+') . ': ' . $l['name']) ?>"<?= (int) $l['qty'] >= WSM_SHOP_MAX_QTY ? ' disabled' : '' ?>><?= ikona_ui('plus') ?></button>
        </div>
        <div class="cart-kwota">
          <span class="cart-sum"><?= e(zl($l['line_gross'])) ?></span>
          <button class="cart-kosz" type="submit" name="remove" value="<?= e($l['id']) ?>"
                  aria-label="<?= e(($S['cart.remove'] ?? '') . ': ' . $l['name']) ?>"><?= ikona_ui('kosz') ?><span><?= e($S['cart.remove'] ?? '') ?></span></button>
        </div>
      </div>
      <?php endforeach; ?>
      <div class="cart-actions">
        <a class="btn btn--ghost btn--wstecz" href="<?= e(u()) ?>"><?= ikona_ui('wstecz') ?><?= e($S['cart.continue'] ?? '') ?></a>
        <?php // Sans JavaScript il faut un bouton pour appliquer les quantités ;
              // avec, shop.js envoie tout seul et ce bouton n'aurait rien à dire. ?>
        <noscript><button class="btn btn--ghost" type="submit"><?= e($S['cart.qty'] ?? '') ?> ↻</button></noscript>
      </div>
    </form>

    <div class="torba-dol">
      <section class="torba-dostawa">
        <h2 class="kup-tytul"><?= e($S['cart.shipping'] ?? 'Dostawa') ?></h2>
        <p><?= $mixed ? e($S['checkout.ship_split'] ?? 'Zamówienie wyślemy w dwóch przesyłkach. W kasie wybierzesz dostawę osobno dla każdej z nich.')
                      : ($hasFrozen ? e($S['checkout.ship_cold'] ?? 'Mrożonki dostarczamy pod adres. Przewoźnika wybierzesz w kasie.')
                                    : e($S['checkout.ship_later'] ?? 'Koszt i dostępne metody dostawy sprawdzisz w kasie.')) ?></p>
        <?php if ($hasFrozen && !$mixed) frozen_notice($S); ?>
        <?php if ($mixed): foreach ($q['groups'] as $group): ?>
          <p class="muted"><?= $group['is_frozen'] ? '❄ ' . e($S['checkout.ship_frozen'] ?? 'Produkty mrożone') : e($S['checkout.ship_regular'] ?? 'Pozostałe produkty') ?> · <?= e(kg_txt($group['weight_g'])) ?> · <?= e(zl($group['items_gross'])) ?></p>
          <?php if ($group['is_frozen']): frozen_notice($S); elseif (!empty($S['promise.1.d'])): ?>
          <p><?= e($S['promise.1.d']) ?></p>
          <?php endif; ?>
        <?php endforeach; endif; ?>
      </section>

      <aside class="summary" aria-label="<?= e($S['checkout.summary'] ?? '') ?>">
        <?php // Le code de réduction, replié comme chez Apple (« Masz kod
              // rabatowy? »). Ouvert d'office quand un code est posé ou refusé :
              // le motif du refus doit se voir sans chercher. ?>
        <?php $kodCourant = voucher_read(); $kodOtwarty = ($q['voucher']['applied'] ?? false) || ($q['voucher_error'] ?? '') !== '' || $kodCourant !== ''; ?>
        <details class="voucher-zw"<?= $kodOtwarty ? ' open' : '' ?>>
          <summary><?= e($S['cart.voucher_q'] ?? ($S['cart.voucher'] ?? '')) ?></summary>
          <form class="voucher" method="post" action="<?= e(u('koszyk')) ?>" data-koszyk-form>
            <?= csrf_field() ?>
            <?php if (($q['voucher']['applied'] ?? false)): ?>
            <p class="voucher-on">
              <strong><?= e($q['voucher']['code']) ?></strong>
              <span><?= e($q['voucher']['kind'] === 'wysylka'
                         ? ($S['cart.voucher_ship'] ?? '') : $q['voucher']['label']) ?></span>
              <button class="linkbtn" type="submit" name="kod_drop" value="1"><?= e($S['cart.voucher_drop'] ?? '') ?></button>
            </p>
            <?php else: ?>
            <p class="field<?= ($q['voucher_error'] ?? '') !== '' ? ' has-error' : '' ?>">
              <label for="f-kod" class="sr-only"><?= e($S['cart.voucher'] ?? '') ?></label>
              <span class="voucher-row">
                <input id="f-kod" name="kod" type="text" value="<?= e($kodCourant) ?>"
                       placeholder="<?= e($S['cart.voucher_ph'] ?? '') ?>"
                       autocomplete="off" spellcheck="false" maxlength="40"
                       <?= ($q['voucher_error'] ?? '') !== '' ? ' aria-invalid="true" aria-describedby="f-kod-e"' : '' ?>>
                <button class="btn btn--ghost btn--sm" type="submit" name="kod_set" value="1"><?= e($S['cart.voucher_apply'] ?? '') ?></button>
              </span>
              <?php if (($q['voucher_error'] ?? '') !== ''): ?>
              <small class="err" id="f-kod-e"><?= e($q['voucher_error']) ?></small>
              <?php endif; ?>
            </p>
            <?php endif; ?>
          </form>
        </details>

        <dl class="totals">
          <dt><?= e($S['cart.subtotal'] ?? '') ?></dt><dd><?= e(zl($q['items_gross'])) ?></dd>
          <?php if (($q['discount_percent'] ?? 0) > 0): ?>
          <?php // Le libellé dit D'OÙ vient la remise. « Rabat ilościowy » sur une
                // remise venue d'un code nommait la mauvaise raison : celui qui
                // retire son code ne comprenait pas que le montant ne bouge pas. ?>
          <dt class="disc"><?= e(($q['discount_source'] ?? 'waga') === 'waga'
                ? ($S['cart.discount'] ?? '')
                : (string) ($q['discount_label'] ?? ($S['cart.discount'] ?? ''))) ?> −<?= e(procent_txt((float) $q['discount_percent'])) ?> %</dt>
          <dd class="disc">−<?= e(zl($q['discount_amount'])) ?></dd>
          <?php endif; ?>
          <?php // Le bon en MONTANT a sa propre ligne : additionné à la remise
                // au poids il deviendrait illisible, et l'acheteur ne saurait
                // plus lequel des deux il perd s'il retire son code. ?>
          <?php if ((int) ($q['voucher']['amount'] ?? 0) > 0): ?>
          <dt class="disc"><?= e($S['cart.voucher_line'] ?? '') ?> <?= e($q['voucher']['code']) ?></dt>
          <dd class="disc">−<?= e(zl((int) $q['voucher']['amount'])) ?></dd>
          <?php endif; ?>
          <dt class="grand"><?= e($S['checkout.ship_subtotal'] ?? 'Razem bez dostawy') ?></dt><dd class="grand"><?= e(zl($q['items_gross'])) ?></dd>
          <?php if (cena_kurs()): ?><dt class="small"><?= e($S['price.eur_equiv'] ?? 'W euro') ?></dt><dd class="small"><?= e(cena_rownowartosc((int) $q['total_gross'])) ?></dd><?php endif; ?>
          <dt class="small"><?= e($S['cart.vat_of'] ?? '') ?></dt><dd class="small"><?= e(zl($q['total_vat'])) ?></dd>
          <dt class="small"><?= e($S['cart.weight'] ?? '') ?></dt><dd class="small"><?= e(kg_txt((int) $q['weight_g'])) ?></dd>
        </dl>
        <?php if (isset($qErr['weight_g'])) notice('warn', $qErr['weight_g']); ?>
        <a class="btn btn--accent btn--lg btn--block btn--kasa" href="<?= e($kasaHref) ?>"><?= e($S['cart.checkout'] ?? '') ?><?= ikona_ui('dalej') ?></a>
      </aside>
    </div>

    <?php // L'AIDE, sous le récapitulatif : le téléphone, les retours. ?>
    <?php $telK = trim((string) ($S['footer.phone'] ?? '')); ?>
    <div class="torba-pomoc">
      <?php if (tel_href($telK) !== ''): ?>
      <p><b><?= e($S['cart.help_title'] ?? '') ?></b><?= e($S['cart.help_text'] ?? '') ?> <a href="<?= e(tel_href($telK)) ?>"><?= e($telK) ?></a></p>
      <?php endif; ?>
      <p><b><?= e($S['cart.returns_title'] ?? '') ?></b><?= e($S['cart.returns_text'] ?? '') ?> <a href="<?= e(u('zwroty')) ?>"><?= e($S['returns.footer_link'] ?? '') ?> ›</a></p>
    </div>
  </div>
  <?php // Les suggestions vivent ICI et pas sur la fiche produit, qui a déjà
        // sa rangée « podobne ». Deux blocs de propositions sur la même page
        // se neutralisent : on ne choisit plus, on fait défiler. Elles sont
        // DANS le bloc vivant : un produit ajouté d'ici entre dans le panier
        // au-dessus sans recharger la page.
        upsell_block($pdo, array_keys($cart), $lang, $S); ?>
  </div>
  <?php endif; ?>
</main>
<?php
    layout_footer($S);
    exit;
}

// -------------------------------------------------------------------- CAISSE -
if ($page === 'kasa') {
    // Le jeton PUBLIC du sélecteur de Paczkomat vit dans l'adaptateur InPost.
    // Chargé ici seulement : c'est la seule page qui en a besoin.
    $gf = $WSM_API_DIR . '/inpost.php';
    if (is_file($gf)) require_once $gf;

    $errors = $formErrors ?? [];
    $v = $formValues ?? [];
    $shipCty = (string) ($v['ship_country'] ?? ($_GET['kraj'] ?? ''));
    [$q, $qErrors] = wsm_shop_quote($pdo, cart_items($cart), (string) ($v['delivery_method'] ?? ''), $lang,
        ['explicit_delivery' => true, 'frozen_method' => $v['frozen_method'] ?? '', 'country' => $shipCty,
         'vat_eu' => (string) ($v['vat_eu'] ?? ''), 'email' => (string) ($v['email'] ?? ''), 'voucher' => voucher_read()]);
    $mixed = isset($q['groups'][1]);
    $hasFrozen = $mixed || $q['groups'][0]['is_frozen'];
    // Keep the original indexes for delivery_method (0) and frozen_method (1).
    $deliveryGroups = array_reverse($q['groups'], true);
    $kindSel = $q['method']['kind'] ?? '';
    $kinds = array_unique(array_column($q['methods'], 'kind'));
    $addressOnly = $kinds === ['adres'];
    $needsAddress = $hasFrozen || $addressOnly || $kindSel === 'adres';
    $showDelivery = false;
    if (isset($v['ship_country']) && (!isset($v['pobierz_dane']) || isset($v['priced_country']))) {
        [, $addressErrors] = wsm_validate_buyer($v, '', false, ($hasFrozen || $addressOnly) ? 'adres' : 'brak');
        $addressErrors = array_intersect_key($addressErrors, array_flip([
            'first_name','last_name','phone','email','ship_street','ship_building','ship_city','ship_postcode',
        ]));
        if (isset($qErrors['ship_country']) || $shipCty === '') $addressErrors['ship_country'] = 'Wybierz obsługiwany kraj.';
        $errors += $addressErrors;
        $showDelivery = !$addressErrors;
    }
    $ready = $showDelivery && !in_array(null, array_column($q['groups'], 'method'), true);

    /** Champ de formulaire : valeur réaffichée, erreur montrée sous le champ. */
    $field = function (string $name, string $label, array $opt = []) use ($v, $errors, $S) {
        $type = $opt['type'] ?? 'text';
        $err  = $errors[$name] ?? '';
        $val  = (string) ($v[$name] ?? ($opt['value'] ?? ''));
        $id   = 'f-' . $name;
        echo '<p class="field' . ($err ? ' has-error' : '') . ($opt['wide'] ?? false ? ' wide' : '') . '">';
        echo '<label for="' . e($id) . '">' . e($label) . ($opt['required'] ?? true ? ' <span aria-hidden="true">*</span>' : '') . '</label>';
        echo '<input id="' . e($id) . '" name="' . e($name) . '" type="' . e($type) . '" value="' . e($val) . '"'
           . (($opt['required'] ?? true) ? ' required' : '')
           . (isset($opt['autocomplete']) ? ' autocomplete="' . e($opt['autocomplete']) . '"' : '')
           . (isset($opt['inputmode']) ? ' inputmode="' . e($opt['inputmode']) . '"' : '')
           . (isset($opt['placeholder']) ? ' placeholder="' . e($opt['placeholder']) . '"' : '')
           // La longueur de la colonne, dite au navigateur : on ne tape pas
           // ce que la base refusera (le serveur le vérifie de toute façon).
           . (defined('WSM_BUYER_MAX') && isset(WSM_BUYER_MAX[$name]) ? ' maxlength="' . (int) WSM_BUYER_MAX[$name] . '"' : '')
           . ($err ? ' aria-invalid="true" aria-describedby="' . e($id) . '-e"' : '') . '>';
        if (isset($opt['hint'])) echo '<small class="hint">' . e($opt['hint']) . '</small>';
        if ($err) echo '<small class="err" id="' . e($id) . '-e">' . e($err) . '</small>';
        echo '</p>';
    };

    if ($method === 'GET' && $q && function_exists('wsm_ads_item')) {
        ads_event(['n' => 'begin_checkout', 'value' => round(((int) $q['total_gross']) / 100, 2),
                   'items' => array_map(fn($l) => ['id' => (string) $l['id'], 'name' => (string) $l['name'],
                                                   'price' => round(((int) $l['unit_gross']) / 100, 2), 'qty' => (int) $l['qty']],
                                        (array) ($q['lines'] ?? []))]);
    }
    layout_head($S, $lang, $langs, $S['checkout.title'] ?? '', '', 'kasa');
    layout_header($S, $lang, $langs, $cartCount);
    ?>
<main class="wrap block">
  <?php layout_crumbs([
      ($S['nav.shop'] ?? 'Sklep') => u(),
      ($S['cart.title'] ?? 'Koszyk') => u('koszyk'),
      ($S['checkout.title'] ?? 'Kasa') => null,
  ]); ?>
  <h1><?= e($S['checkout.title'] ?? '') ?></h1>
  <?php if (!$q['lines']): ?>
    <p class="muted"><?= e($S['checkout.empty'] ?? '') ?></p>
    <p><a class="btn btn--brand" href="<?= e(u()) ?>"><?= e($S['cart.empty_cta'] ?? '') ?></a></p>
  <?php else: ?>
  <?php if ($errors) notice('error', $S['checkout.error'] ?? ''); ?>
  <div class="checkout">
    <form class="checkout-form" method="post" action="<?= e(u('kasa')) ?>" novalidate>
      <?= csrf_field() ?>
      <button class="sr-only" type="submit" name="reprice" value="1"><?= e($S['checkout.ship_reprice'] ?? 'Przelicz dostawę') ?></button>
      <fieldset>
        <legend><?= e($S['checkout.contact'] ?? '') ?></legend>
        <div class="row">
          <?php $field('first_name', $S['checkout.first_name'] ?? '', ['autocomplete' => 'given-name']); ?>
          <?php $field('last_name', $S['checkout.last_name'] ?? '', ['autocomplete' => 'family-name']); ?>
        </div>
        <div class="row">
          <?php $field('email', $S['checkout.email'] ?? '', ['type' => 'email', 'autocomplete' => 'email', 'hint' => $S['checkout.email_hint'] ?? '']); ?>
          <?php $field('phone', $S['checkout.phone'] ?? '', ['type' => 'tel', 'autocomplete' => 'tel', 'inputmode' => 'numeric', 'hint' => $S['checkout.phone_hint'] ?? '']); ?>
        </div>
      </fieldset>

      <fieldset>
        <legend><?= e($S['checkout.delivery'] ?? '') ?></legend>
        <?php // Le pays commande tout : les transporteurs proposés et le régime
              // de TVA. Il est donc demandé AVANT le mode de livraison. ?>
        <p class="field<?= isset($errors['ship_country']) ? ' has-error' : '' ?>">
          <label for="f-ship_country"><?= e($S['checkout.country'] ?? '') ?> <span aria-hidden="true">*</span></label>
          <select id="f-ship_country" name="ship_country" data-country>
            <?php foreach ($q['countries'] as $c): ?>
            <option value="<?= e($c['code']) ?>"<?= $c['code'] === ($q['country'] ?? 'PL') ? ' selected' : '' ?>><?= e($c['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if (isset($errors['ship_country'])) echo '<small class="err">' . e($errors['ship_country']) . '</small>'; ?>
        </p>
        <?php if ($needsAddress || ($kindSel === '' && array_diff($kinds, ['brak']))): ?>
        <div class="ship-courier">
          <?php if (!$needsAddress && in_array('punkt', $kinds, true)): ?><p class="muted"><?= e($S['checkout.ship_optional'] ?? 'Przy odbiorze w punkcie możesz pominąć adres.') ?></p><?php endif; ?>
          <div class="row">
            <?php $field('ship_street', $S['checkout.street'] ?? '', ['autocomplete' => 'address-line1', 'required' => $needsAddress]); ?>
            <?php $field('ship_building', $S['checkout.building'] ?? '', ['required' => $needsAddress]); ?>
          </div>
          <div class="row">
            <?php $field('ship_postcode', $S['checkout.postcode'] ?? '', ['autocomplete' => 'postal-code', 'placeholder' => '00-000', 'required' => $needsAddress]); ?>
            <?php $field('ship_city', $S['checkout.city'] ?? '', ['autocomplete' => 'address-level2', 'required' => $needsAddress]); ?>
          </div>
        </div>
        <?php endif; ?>
      </fieldset>

      <?php if (!$showDelivery && isset($v['note'])): ?>
        <input type="hidden" name="note" value="<?= e((string) $v['note']) ?>">
      <?php endif; ?>
      <div id="dostawa"<?= $showDelivery && !$errors && isset($v['reprice']) ? ' data-scroll-delivery' : '' ?>>
        <button class="btn btn--ghost btn--block" type="submit" name="reprice" value="1">
          <?= $showDelivery ? e($S['checkout.ship_reprice'] ?? 'Przelicz dostawę') : e($S['checkout.ship_check'] ?? 'Sprawdź dostępne dostawy') ?>
        </button>
        <?php if (!$showDelivery && $hasFrozen) frozen_notice($S); ?>
        <?php if ($showDelivery): ?>
        <input type="hidden" name="priced_country" value="<?= e($q['country']) ?>">
        <input type="hidden" name="priced_delivery" value="<?= e(($q['method']['id'] ?? '') . '|' . ($q['groups'][1]['method']['id'] ?? '')) ?>">
        <?php foreach ($deliveryGroups as $gi => $group): ?>
          <fieldset class="ship-pick">
            <legend><?= $group['is_frozen'] ? '❄ ' . e($S['checkout.ship_frozen'] ?? 'Produkty mrożone') : ($mixed ? e($S['checkout.ship_regular'] ?? 'Pozostałe produkty') : e($S['cart.ship_title'] ?? 'Dostawa')) ?></legend>
            <p class="muted"><?= e(kg_txt($group['weight_g'])) ?> · <?= e(zl($group['items_gross'])) ?></p>
            <?php if ($group['is_frozen']): frozen_notice($S); elseif ($mixed && !empty($S['promise.1.d'])): ?>
            <p><?= e($S['promise.1.d']) ?></p>
            <?php endif; ?>
            <?php if ($group['error'] && (!$group['methods'] || !empty($v[$gi ? 'frozen_method' : 'delivery_method']))) {
                notice('warn', $group['error']);
            } ?>
            <?php foreach ($group['methods'] as $sm):
                $wybrana = $sm['id'] === ($group['method']['id'] ?? '');
                $gratis = $sm['free']; ?>
            <label class="dostawa-opcja<?= $wybrana ? ' is-on' : '' ?>">
              <input type="radio" name="<?= $gi ? 'frozen_method' : 'delivery_method' ?>" value="<?= e($sm['id']) ?>"<?= $wybrana ? ' checked' : '' ?> data-reprice>
              <span class="dostawa-obraz"><?= ilustracja_dostawy((string) $sm['carrier'], (string) $sm['kind']) ?></span>
              <span class="dostawa-txt"><strong><?= e($sm['label']) ?></strong>
                <?php if (!$gratis && $sm['free_from'] > $group['items_gross']): ?><small><?= e(str_replace('{x}', zl($sm['free_from'] - $group['items_gross']), $S['cart.free_left'] ?? '')) ?></small><?php endif; ?>
                <small><?= e($sm['note']) ?></small></span>
              <em class="dostawa-cena<?= $gratis ? ' is-gratis' : '' ?>"><?= $gratis ? e($S['cart.free'] ?? '') : e(zl($sm['price'])) ?></em>
            </label>
            <?php if ($wybrana && $sm['kind'] === 'punkt'): ?>
            <div class="ship-locker">
              <?php $field('inpost_point', $S['checkout.point'] ?? '', ['hint' => $S['checkout.point_hint'] ?? '', 'placeholder' => 'KRA010']); ?>
              <?php
              // LE SÉLECTEUR DE PACZKOMAT SUR CARTE.
              //
              // Sans lui, on demandait au client d'aller chercher « KRA010 » sur
              // inpost.pl et de revenir le taper. Quitter une caisse pour trouver
              // un code ailleurs, c'est l'endroit exact où l'on abandonne un
              // panier, et un code recopié de travers, c'est un colis qui part
              // au mauvais casier.
              //
              // C'est un ENRICHISSEMENT, pas un remplacement : le champ texte
              // reste au-dessus et garde la valeur. Sans jeton, ou sans
              // JavaScript, la caisse fonctionne exactement comme avant.
              $geo = function_exists('wsm_inpost_geowidget_token') ? wsm_inpost_geowidget_token() : '';
              if ($geo !== '' && strtolower($geo) !== 'xxxx'):
              ?>
              <div class="geo" data-geo hidden>
                <button type="button" class="btn btn--ghost btn--sm" data-geo-open>
                  <?= e($S['checkout.point_map'] ?? '') ?></button>
                <p class="geo-chosen mono" data-geo-chosen hidden></p>
                <?php // Montré uniquement si la carte ne vient pas : sinon on
                      // annonce une panne qui n'a pas eu lieu. ?>
                <p class="geo-fail" data-geo-fail hidden><?= e($S['checkout.point_map_fail'] ?? '') ?></p>
                <div class="geo-box" data-geo-box hidden>
                  <inpost-geowidget token="<?= e($geo) ?>" language="<?= e($lang) ?>"
                                    config="parcelCollect" onpoint="wsmGeoPoint"></inpost-geowidget>
                </div>
                <?php
                // LA SORTIE DE SECOURS, MONTRÉE DÈS QUE LA CARTE EST OUVERTE.
                //
                // Le repli au-dessus ne se déclenche que si la carte n'ARRIVE PAS.
                // Il existe un troisième cas, et c'est celui qu'on a rencontré : la
                // carte arrive, se dessine, et affiche à la place « Brak dostępu,
                // sprawdź czy token został wygenerowany dla odpowiedniej witryny ».
                // Le composant est défini, la boîte a sa hauteur : aucune de nos
                // détections ne bronche, et le client reste devant un refus en
                // polonais sans savoir qu'il peut simplement taper son code.
                //
                // On ne cherche pas à reconnaître leur message, il est chez eux,
                // dans trois langues, et il changera. On rend la sortie visible en
                // permanence : c'est vrai quand la carte marche (certains préfèrent
                // taper), et ça sauve la commande quand elle refuse.
                ?>
                <p class="geo-help" data-geo-help hidden><?= e($S['checkout.point_map_help'] ?? '') ?></p>
              </div>
              <?php // Chargés ICI et nulle part ailleurs : uniquement sur la caisse,
                    // uniquement quand le jeton existe. Une boutique qui n'utilise
                    // pas les Paczkomat ne doit pas payer une requête vers un
                    // domaine tiers sur chacune de ses pages. ?>
              <link rel="stylesheet" href="https://geowidget.inpost.pl/inpost-geowidget.css">
              <script src="https://geowidget.inpost.pl/inpost-geowidget.js" defer></script>
              <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php endforeach; ?>
          </fieldset>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
      <fieldset>
        <legend><?= e($S['checkout.invoice'] ?? '') ?></legend>
        <label class="check">
          <input type="checkbox" name="invoice" value="1"<?= !empty($v['invoice']) ? ' checked' : '' ?> data-invoice>
          <span><?= e($S['checkout.want_invoice'] ?? '') ?><small><?= e($S['checkout.invoice_hint'] ?? '') ?></small></span>
        </label>
        <?php // L'ACCORD POUR L'E-PARAGON (art. 111 ust. 3a ustawy o VAT) :
              // proposé seulement quand une caisse fiscale est branchée, et
              // DÉCOCHÉ d'office, un accord se donne, il ne se présume pas.
              // Sans la case, c'est le paragon papier, glissé dans le colis.
              // Après une erreur de formulaire, on garde ce que le client
              // avait choisi. ?>
        <?php if (kasa_fiskalna()): ?>
        <input type="hidden" name="e_paragon_pole" value="1">
        <label class="check">
          <input type="checkbox" name="e_paragon" value="1"<?= !empty($v['e_paragon']) ? ' checked' : '' ?>>
          <span><?= e($S['checkout.ereceipt'] ?? '') ?><small><?= e($S['checkout.ereceipt_hint'] ?? '') ?></small></span>
        </label>
        <?php endif; ?>
        <div class="invoice-fields"<?= !empty($v['invoice']) ? '' : ' hidden' ?> data-invoice-fields>
          <div class="row">
            <?php $field('company', $S['checkout.company'] ?? '', ['required' => false]); ?>
            <?php $field('nip', $S['checkout.nip'] ?? '', ['required' => false, 'inputmode' => 'numeric', 'placeholder' => '5252248481']); ?>
          </div>
          <?php $field('vat_eu', $S['checkout.vat_eu'] ?? '', ['required' => false, 'placeholder' => 'PL5252248481']); ?>

          <?php // ─── REMPLIR DEPUIS LE REGISTRE ────────────────────────────
                // Une adresse recopiee a la main sur une facture, c'est une
                // correction de facture la semaine suivante. Le bouton poste
                // le formulaire ; le serveur lit le registre et renvoie la
                // page remplie. Aucun JavaScript : sur le telephone qui bloque
                // les scripts, il marche exactement pareil. ?>
          <p class="reg-ligne">
            <button class="btn btn--ghost" type="submit" name="pobierz_dane" value="1"
                    formnovalidate><?= e($S['reg.cta'] ?? 'Pobierz dane z rejestru') ?></button>
            <small><?= e($S['reg.hint'] ?? '') ?></small>
          </p>
          <?php if (isset($regInfo) && $regInfo !== '') notice($regKind ?? 'warn', $regInfo); ?>

          <p class="mono muted"><?= e($S['checkout.bill_address'] ?? '') ?></p>
          <div class="row">
            <?php $field('bill_street', $S['checkout.street'] ?? '', ['required' => false]); ?>
            <?php $field('bill_building', $S['checkout.building'] ?? '', ['required' => false]); ?>
          </div>
          <div class="row">
            <?php $field('bill_postcode', $S['checkout.postcode'] ?? '', ['required' => false, 'placeholder' => '00-000']); ?>
            <?php $field('bill_city', $S['checkout.city'] ?? '', ['required' => false]); ?>
          </div>
        </div>
      </fieldset>

      <?php if ($showDelivery): ?>
      <fieldset>
        <legend><?= e($S['checkout.note'] ?? '') ?></legend>
        <p class="field wide">
          <label for="f-note" class="sr-only"><?= e($S['checkout.note'] ?? '') ?></label>
          <textarea id="f-note" name="note" rows="3" maxlength="500"><?= e((string) ($v['note'] ?? '')) ?></textarea>
        </p>
        <p class="field<?= isset($errors['consent_terms']) ? ' has-error' : '' ?>">
          <label class="check">
            <input type="checkbox" name="consent_terms" value="1"<?= !empty($v['consent_terms']) ? ' checked' : '' ?>>
            <?php // LA CASE POINTE ENFIN SUR QUELQUE CHOSE. Elle disait
                  // « Akceptuję regulamin i politykę prywatności » sans qu'aucun
                  // des deux documents n'existe : on faisait accepter le vide,
                  // et c'est ce que l'opérateur de paiement a relevé.
                  //
                  // target="_blank" : le panier est rempli, le formulaire aussi.
                  // Ouvrir le règlement dans le MÊME onglet ferait perdre la
                  // saisie à qui veut simplement lire ce qu'il accepte, donc
                  // apprendrait à cocher sans lire. ?>
            <?php // LES LIBELLES DE LA PHRASE NE SONT PAS CEUX DES PAGES. Le
                  // titre d'une page est au nominatif ; dans une phrase le
                  // polonais le decline. Reutiliser le titre donnait
                  // « zapoznałem się z Polityka prywatności », une faute que
                  // tout client polonais voit, sur la ligne meme ou on lui
                  // demande sa confiance. ?>
            <span><?= e($S['checkout.terms_a'] ?? '') ?>
              <a href="<?= e(u('regulamin')) ?>" target="_blank" rel="noopener"><?= e($S['checkout.terms_l1'] ?? '') ?></a>
              <?= e($S['checkout.terms_b'] ?? '') ?>
              <a href="<?= e(u('prywatnosc')) ?>" target="_blank" rel="noopener"><?= e($S['checkout.terms_l2'] ?? '') ?></a>.</span>
          </label>
          <?php if (isset($errors['consent_terms'])) echo '<small class="err">' . e($errors['consent_terms']) . '</small>'; ?>
        </p>
        <?php // LE MARKETING SE DEMANDE, IL NE SE PRÉSUME PAS : deux cases, vides,
              // séparées de celle du règlement. La newsletter passera encore par
              // la confirmation du mail ; le SMS part au numéro de la commande. ?>
        <?php $zNl = (string) ($S['checkout.nl_optin'] ?? ''); $zSms = (string) ($S['checkout.sms_optin'] ?? ''); ?>
        <?php if ($zNl !== ''): ?>
        <label class="check"><input type="checkbox" name="zgoda_nl" value="1"<?= !empty($v['zgoda_nl']) ? ' checked' : '' ?>>
          <span><?= e($zNl) ?></span></label>
        <?php endif; ?>
        <?php if ($zSms !== ''): ?>
        <label class="check"><input type="checkbox" name="zgoda_sms" value="1"<?= !empty($v['zgoda_sms']) ? ' checked' : '' ?>>
          <span><?= e($zSms) ?></span></label>
        <?php endif; ?>
      </fieldset>

      <?php if ($ready): ?>
      <p class="grand mono"><?= e($S['cart.total'] ?? '') ?> · <?= e(zl($q['total_gross'])) ?></p>
      <?php endif; ?>
      <button class="btn btn--accent btn--lg btn--block" type="submit" name="place_order" value="1"<?= !$ready ? ' disabled' : '' ?>><?= e($S['checkout.submit'] ?? '') ?></button>
      <p class="mono muted pay-info"><?= e($S['checkout.pay_info'] ?? '') ?></p>
      <?php endif; ?>
    </form>

    <aside class="summary">
      <h2><?= e($S['checkout.summary'] ?? '') ?></h2>
      <?php if (!empty($q['backorder'])) notice('warn', $S['cart.backorder'] ?? ''); ?>
      <ul class="sum-lines">
        <?php foreach ($q['lines'] as $l): ?>
        <li><span><?= frozen_mark($l) ?><?= e($l['name']) ?> <em class="mono">×<?= (int) $l['qty'] ?></em></span><span class="mono"><?= e(zl($l['line_gross'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <dl class="totals mono">
        <dt><?= e($S['cart.subtotal'] ?? '') ?></dt><dd><?= e(zl($q['items_gross'])) ?></dd>
        <?php if (($q['discount_percent'] ?? 0) > 0): ?>
        <?php // Le libellé dit D'OÙ vient la remise. « Rabat ilościowy » sur une
              // remise venue d'un code nommait la mauvaise raison : celui qui
              // retire son code ne comprenait pas que le montant ne bouge pas. ?>
        <dt class="disc"><?= e(($q['discount_source'] ?? 'waga') === 'waga'
              ? ($S['cart.discount'] ?? '')
              : (string) ($q['discount_label'] ?? ($S['cart.discount'] ?? ''))) ?> −<?= (int) $q['discount_percent'] ?> %</dt>
        <dd class="disc">−<?= e(zl($q['discount_amount'])) ?></dd>
        <?php endif; ?>
        <?php // Le bon en MONTANT a sa propre ligne : additionné à la remise
              // au poids il deviendrait illisible, et l'acheteur ne saurait
              // plus lequel des deux il perd s'il retire son code. ?>
        <?php if ((int) ($q['voucher']['amount'] ?? 0) > 0): ?>
        <dt class="disc"><?= e($S['cart.voucher_line'] ?? '') ?> <?= e($q['voucher']['code']) ?></dt>
        <dd class="disc">−<?= e(zl((int) $q['voucher']['amount'])) ?></dd>
        <?php endif; ?>
        <?php foreach ($deliveryGroups as $group): ?>
          <dt><?= $group['is_frozen'] ? '❄ ' . e($S['checkout.ship_frozen_fee'] ?? 'Dostawa mrożona') : e($S['cart.shipping'] ?? '') ?></dt>
          <dd<?= $group['free'] ? ' class="disc"' : '' ?>><?= !$group['method'] ? '—' :
              ($group['gross'] === 0 ? e($S['cart.free'] ?? '') : e(zl($group['gross']))) ?></dd>
          <?php endforeach; ?>
        <?php if (!empty($q['reverse_charge'])): ?>
        <dt class="small rc"><?= e($S['checkout.reverse_charge'] ?? '') ?></dt><dd class="small rc">0,00</dd>
        <?php else: foreach ($q['vat_breakdown'] as $vb): ?>
        <dt class="small"><?= e($S['price.vat_short'] ?? 'VAT') ?> <?= (int) round($vb['rate'] * 100) ?> %</dt><dd class="small"><?= e(zl($vb['vat'])) ?></dd>
        <?php endforeach; endif; ?>
        <dt class="grand"><?= !$ready ? ($q['shipping_gross'] ? e($S['checkout.ship_partial'] ?? 'Suma częściowa') : e($S['checkout.ship_subtotal'] ?? 'Razem bez dostawy')) : e($S['cart.total'] ?? '') ?></dt><dd class="grand"><?= e(zl($q['total_gross'])) ?></dd>
        <?php if ($kurs = cena_kurs()): ?><dt class="small"><?= e($S['price.eur_equiv'] ?? 'W euro') ?></dt><dd class="small"><?= e(cena_rownowartosc((int) $q['total_gross'])) ?></dd><?php endif; ?>
      </dl>
      <?php if ($kurs): ?><p class="muted cena-pln"><?= e(str_replace(['{kurs}', '{data}'], [number_format($kurs['mid'], 4, ',', ''), date('d.m.Y', strtotime($kurs['data']))],
            $S['price.pay_note'] ?? 'Płacisz w złotych. Kwota w euro jest orientacyjna (kurs NBP z {data}: 1 € = {kurs} zł).')) ?></p><?php endif; ?>
    </aside>
  </div>
  <?php endif; ?>
</main>
<?php
    layout_footer($S);
    exit;
}

// ------------------------------------------------------ PAGES JURIDIQUES ----
//
// Regulamin et Polityka Prywatności. Deux pages, une seule mécanique : le texte
// vient de la base (donc corrigeable en console), les chiffres viennent de la
// configuration réelle (donc jamais en contradiction avec la caisse).
//
// LE CORPS EST EN POLONAIS, QUELLE QUE SOIT LA LANGUE DU VISITEUR, et c'est un
// choix, pas un oubli : un règlement traduit approximativement est un règlement
// dont on ne sait plus lequel fait foi. Le titre et l'avertissement, eux,
// parlent la langue du visiteur, et l'avertissement DIT que la version
// polonaise est celle qui engage.
if ($page === 'regulamin' || $page === 'prywatnosc') {
    $prefixe = $page === 'regulamin' ? 'terms' : 'privacy';
    $titre   = (string) ($S[$page === 'regulamin' ? 'legal.terms' : 'legal.privacy'] ?? '');
    $pl      = $lang === 'pl' ? $S : wsm_shop_strings($pdo, 'pl');
    $vals    = legal_valeurs($pdo, $pl);
    $sections = legal_sections($pl, $prefixe, $vals);
    $coldSection = null;
    if ($page === 'regulamin' && $S['_cold'] !== '' && $pdo->query(
        "SELECT 1 FROM wsm_products WHERE active = 1 AND shop_visible = 1 AND rodzaj = 'towar' AND is_frozen = 1 LIMIT 1"
    )->fetchColumn()) {
        // A custom legal document may omit the delivery placeholder.
        foreach ($sections as $i => [$heading]) {
            if (str_contains($pl['terms.s' . ($i + 1) . '.b'] ?? '', '{dostawa}')) {
                $coldSection = $i;
                break;
            }
        }
        $coldSection ??= -1;
    }
    $quand   = (string) ($pl[$prefixe . '.updated'] ?? '');

    // Sa propre description (sinon toutes les pages légales reprenaient celle
    // de la boutique, et Google les traite en doublons) : le titre, le
    // vendeur, puis le début du premier article.
    $debut = '';
    foreach ($sections as [$st, $sb]) { $debut = trim(($st !== '' ? $st . '. ' : '') . (is_string($sb) ? $sb : '')); if ($debut !== '') break; }
    $opisL = $titre . ', ' . ($S['brand'] ?? '') . (($pl['seller.name'] ?? '') !== '' ? ' (' . $pl['seller.name'] . ')' : '') . '. ' . $debut;
    layout_head($S, $lang, $langs, $titre, $opisL, $page);
    layout_header($S, $lang, $langs, $cartCount);
    ?>
<main class="wrap block legal">
  <h1><?= e($titre) ?></h1>
  <?php if ($quand !== ''): ?>
  <p class="mono muted"><?= e(str_replace('{data}', $quand, (string) ($S['legal.updated'] ?? ''))) ?></p>
  <?php endif; ?>
  <?php if (($S['legal.pl_only'] ?? '') !== ''): ?>
    <?php notice('warn', (string) $S['legal.pl_only']); ?>
  <?php endif; ?>

  <?php if (!$sections): ?>
  <p class="muted">Dokument nie został jeszcze uzupełniony.</p>
  <?php endif; ?>

  <?php // La numérotation est POSÉE ICI, pas tapée dans le texte : on peut
        // insérer une section sans renuméroter les onze suivantes à la main. ?>
  <ol class="legal-spis">
    <?php foreach ($sections as $i => [$t, ]): ?>
    <li><a href="#p<?= $i + 1 ?>"><?= e($t) ?></a></li>
    <?php endforeach; ?>
  </ol>

  <?php foreach ($sections as $i => [$t, $b]): ?>
  <section class="legal-sec" id="p<?= $i + 1 ?>">
    <h2><span class="nr"><?= $i + 1 ?>.</span> <?= e($t) ?></h2>
    <?= $b ?>
    <?php if ($coldSection === $i) frozen_notice($S); ?>
  </section>
  <?php endforeach; ?>
  <?php if ($coldSection === -1): ?>
  <aside><h2><?= e($S['checkout.ship_frozen'] ?? 'Produkty mrożone') ?></h2><?php frozen_notice($S); ?></aside>
  <?php endif; ?>

  <p class="mono muted"><?= e($S['legal.print'] ?? '') ?></p>
</main>
<?php
    layout_footer($S);
    exit;
}

// ---------------------------------------------------------------- ZWROTY ----
//
// Demandée par tpay : une page à part où le client trouve l'adresse COMPLÈTE
// pour renvoyer un colis, et comment s'y prendre. L'adresse vient de
// zwrot_adres(), la même que le règlement et le pied de page, un seul
// endroit à corriger. Les règles (14 jours, produit non ouvert, rembourse-
// ment) sont celles du règlement, redites simplement et traduites ; le
// règlement, en polonais, reste le texte qui engage, et la page y renvoie.
if ($page === 'zwroty') {
    $adr  = zwrot_adres($S);
    $mail = (string) ($S['footer.email'] ?? '');
    $t = fn(string $k) => str_replace(['{email}', '{dni}'], [$mail, '14'], (string) ($S[$k] ?? ''));

    layout_head($S, $lang, $langs, (string) ($S['returns.title'] ?? ''), $t('returns.lead'), 'zwroty');
    layout_header($S, $lang, $langs, $cartCount);
    ?>
<main class="wrap block zwroty">
  <h1><?= e($S['returns.title'] ?? '') ?></h1>
  <p class="lead"><?= e($t('returns.lead')) ?></p>
  <div class="zwroty-uklad">
    <section class="zwroty-adres" aria-labelledby="zw-adres">
      <h2 id="zw-adres"><?= e($S['returns.address'] ?? '') ?></h2>
      <address>
        <?php if ($adr['odbiorca'] !== ''): ?><strong><?= e($adr['odbiorca']) ?></strong><br><?php endif; ?>
        <?= implode('<br>', array_map(fn($l) => e($l), $adr['linie'])) ?>
      </address>
      <p class="hint"><?= e($t('returns.address_hint')) ?></p>
    </section>
    <section class="zwroty-kroki" aria-labelledby="zw-kroki">
      <h2 id="zw-kroki"><?= e($S['returns.steps'] ?? '') ?></h2>
      <ol>
        <?php for ($i = 1; $i <= 6; $i++): if (trim((string) ($S["returns.step.$i"] ?? '')) === '') continue; ?>
        <li><?= e($t("returns.step.$i")) ?></li>
        <?php endfor; ?>
      </ol>
      <p class="muted"><?= e($t('returns.food')) ?></p>
    </section>
  </div>
  <section class="zwroty-reklamacja">
    <h2><?= e($S['returns.claim.title'] ?? '') ?></h2>
    <p><?= e($t('returns.claim.text')) ?></p>
  </section>
  <p class="zwroty-cta">
    <a class="btn btn--brand" href="<?= e(u('moje-zamowienie')) ?>"><?= e($S['returns.cta.order'] ?? '') ?></a>
    <a class="btn btn--ghost" href="<?= e(u('regulamin')) ?>"><?= e($S['returns.cta.terms'] ?? '') ?></a>
  </p>
</main>
<?php
    layout_footer($S);
    exit;
}

// ------------------------------------------------- RETROUVER SA COMMANDE ----
//
// Le lien signé du mail de confirmation reste la voie normale. Celle-ci existe
// pour le jour où ce mail a disparu, et pour le client qui cherche « gdzie
// moje zamówienie » avant de penser à fouiller sa boîte.
//
// ON N'AFFICHE RIEN ICI. Le couple numéro + e-mail reconnu REDIRIGE vers la
// page de commande existante, avec son jeton. Une deuxième page qui afficherait
// une commande, c'est un deuxième endroit à tenir juste, et le premier qui
// oubliera d'y masquer une donnée.
if ($page === 'moje-zamowienie') {
    $tErr = ''; $tKod = ''; $tMail = '';
    if ($method === 'POST') {
        $tKod  = (string) ($_POST['kod'] ?? '');
        $tMail = (string) ($_POST['email'] ?? '');
        $ip    = wsm_ip_appelant();
        if (wsm_suivi_trop($pdo, $ip)) {
            $tErr = (string) ($S['track.limit'] ?? '');
        } else {
            $trouve = wsm_suivi_cherche($pdo, $tKod, $tMail);
            if ($trouve) {
                redirect(u('zamowienie/' . rawurlencode($trouve['code']), ['t' => $trouve['token']]));
            }
            // UN SEUL MESSAGE POUR LES DEUX ÉCHECS. Dire « ce numéro n'existe
            // pas » d'un côté et « mauvaise adresse » de l'autre, c'est offrir
            // un détecteur de numéros valides : on essaie des numéros jusqu'à
            // changer de message, puis on s'attaque à l'adresse.
            wsm_suivi_echec($pdo, $ip, $tKod);
            $tErr = (string) ($S['track.notfound'] ?? '');
        }
    }
    layout_head($S, $lang, $langs, $S['track.title'] ?? '', $S['track.lead'] ?? '', 'moje-zamowienie');
    layout_header($S, $lang, $langs, $cartCount);
    ?>
<main class="wrap block">
  <h1><?= e($S['track.title'] ?? '') ?></h1>
  <p class="lead"><?= e($S['track.lead'] ?? '') ?></p>

  <?php if ($tErr !== ''): ?>
  <p class="notice notice--error" role="alert"><?= e($tErr) ?></p>
  <?php endif; ?>

  <form method="post" class="checkout-form form--suivi">
    <?php // SANS CE JETON, le formulaire ne part pas : la boutique refuse tout
          // POST sans lui, avec un « Bad request » nu et une page blanche. La
          // page s'affichait parfaitement et le bouton ne faisait rien. ?>
    <?= csrf_field() ?>
    <div class="row">
      <p class="field">
        <label for="t-kod"><?= e($S['track.code'] ?? '') ?></label>
        <input id="t-kod" name="kod" type="text" maxlength="40" required
               autocomplete="off" spellcheck="false"
               value="<?= e($tKod) ?>" placeholder="MS-000000-0000">
        <small><?= e($S['track.code_hint'] ?? '') ?></small>
      </p>
      <p class="field">
        <label for="t-mail"><?= e($S['track.email'] ?? '') ?></label>
        <input id="t-mail" name="email" type="email" maxlength="190" required
               autocomplete="email" value="<?= e($tMail) ?>">
        <small><?= e($S['track.email_hint'] ?? '') ?></small>
      </p>
    </div>
    <p><button class="btn btn--accent" type="submit"><?= e($S['track.submit'] ?? '') ?></button></p>
  </form>

  <p class="muted small"><?= e($S['track.help'] ?? '') ?>
    <a href="<?= e(u('kontakt')) ?>"><?= e($S['nav.contact'] ?? 'Kontakt') ?></a>.</p>
</main>
<?php
    layout_footer($S);
    exit;
}

// ------------------------------------------------------------- CONFIRMATION -
// ------------------------------------------------------------------ ZAPŁAĆ -
// Le paiement, DANS la boutique : le formulaire Stripe (BLIK, Przelewy24,
// carte, Apple Pay, Google Pay) est monté ici par shop.js. Stripe renvoie
// ensuite sur la page de la commande, qui relit la session chez Stripe.
if ($page === 'zaplac' && count($seg) === 2) {
    $o = wsm_order_by_code($pdo, (string) ($seg[1] ?? ''), (string) ($_GET['t'] ?? ''));
    if ($o && ($o['payment_status'] === 'oplacone' || $o['status'] === 'anulowane' || !wsm_stripe_ready() || wsm_stripe_hors_session_en_cours($pdo, $o))) {
        redirect(u('zamowienie/' . rawurlencode($o['code']), ['t' => $o['access_token']]));
    }
    layout_head($S, $lang, $langs, $S['pay.title'] ?? '', '', 'zaplac');
    layout_header($S, $lang, $langs, $cartCount);
    if (!$o) {
        http_response_code(404);
        echo '<main class="wrap block"><h1>' . e($S['order.title'] ?? '') . '</h1>'
           . '<p class="muted">' . e($S['order.not_found'] ?? '') . '</p></main>';
        layout_footer($S);
        exit;
    }
    $qZ = ['t' => $o['access_token']];
    ?>
<main class="wrap block zaplac">
  <?php layout_crumbs([
      ($S['nav.shop'] ?? 'Sklep') => u(),
      ($S['order.title'] ?? 'Zamówienie') . ' ' . $o['code'] => u('zamowienie/' . rawurlencode($o['code']), $qZ),
      ($S['pay.title'] ?? 'Zapłać') => null,
  ]); ?>
  <header class="zaplac-glowa">
    <h1><?= e(str_replace('{x}', zl((int) $o['total_gross']), $S['pay.heading'] ?? '{x}')) ?></h1>
    <p class="muted"><?= e($S['order.number'] ?? '') ?> <b><?= e($o['code']) ?></b> · <?= e($S['pay.lead'] ?? '') ?></p>
  </header>
  <div class="zaplac-grid">
    <section class="zaplac-forma">
      <?php // Le formulaire Stripe se monte ICI (shop.js). La clé publiée et le
            // compte connecté ne sont pas des secrets : ce sont les deux
            // choses que Stripe.js doit connaître pour parler au bon compte. ?>
      <div id="stripe-checkout" class="stripe-checkout" data-stripe-checkout
           data-pk="<?= e(wsm_stripe_cfg()['publishable_key']) ?>"
           data-konto="<?= e(wsm_stripe_account()) ?>"
           data-sesja="<?= e(u('zaplac/' . rawurlencode($o['code']) . '/sesja', $qZ)) ?>"
           data-t="<?= e(csrf_token()) ?>"
           data-blad="<?= e($S['pay.error'] ?? '') ?>">
        <p class="muted zaplac-laduje"><?= e($S['pay.loading'] ?? '') ?></p>
      </div>
      <noscript><?php notice('warn', $S['pay.noscript'] ?? ''); ?></noscript>
      <p class="zaplac-bezp"><?= ikona_ui('klodka') ?><span><?= e($S['pay.secure'] ?? '') ?></span></p>
    </section>
    <aside class="summary zaplac-podsumowanie">
      <h2><?= e($S['order.items'] ?? '') ?></h2>
      <ul class="sum-lines">
        <?php foreach ($o['items'] as $l): ?>
        <li><span><?= frozen_mark($l) ?><?= e($l['name']) ?> <em>×<?= (int) $l['qty'] ?></em></span><span><?= e(zl($l['line_gross'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <dl class="totals">
        <dt><?= e($S['cart.shipping'] ?? '') ?></dt>
        <dd><?= (int) $o['shipping_gross'] === 0 ? e($S['cart.free'] ?? '') : e(zl($o['shipping_gross'])) ?></dd>
        <dt class="grand"><?= e($S['order.total'] ?? '') ?></dt><dd class="grand"><?= e(zl($o['total_gross'])) ?></dd>
      </dl>
    </aside>
  </div>
</main>
<script src="<?= e(WSM_STRIPE_JS) ?>" defer></script>
<?php
    layout_footer($S);
    exit;
}

if ($page === 'zamowienie') {
    $o = wsm_order_by_code($pdo, (string) ($seg[1] ?? ''), (string) ($_GET['t'] ?? ''));
    // LE RETOUR DE STRIPE : on relit la session CHEZ STRIPE (clé secrète) et
    // on applique ce qu'elle dit, le navigateur n'a fourni qu'un identifiant.
    // Le webhook reste la voie principale ; ceci évite d'afficher « en
    // attente » à quelqu'un qui vient de payer.
    if ($o && isset($_GET['session_id']) && $o['payment_status'] !== 'oplacone') {
        wsm_stripe_session_sync($pdo, $o, (string) $_GET['session_id']);
        $o = wsm_order_by_code($pdo, (string) $o['code'], (string) $o['access_token']);
    }
    // L'ACHAT, mesuré une seule fois et seulement payé : même identifiant que
    // celui que le serveur envoie à Meta (dédoublonnage).
    if ($o && $o['payment_status'] === 'oplacone' && function_exists('wsm_ads_purchase_event')) ads_event(wsm_ads_purchase_event($o));
    layout_head($S, $lang, $langs, $S['order.title'] ?? '', '', 'zamowienie');
    layout_header($S, $lang, $langs, $cartCount);
    if (!$o) {
        http_response_code(404);
        echo '<main class="wrap block"><h1>' . e($S['order.title'] ?? '') . '</h1>'
           . '<p class="muted">' . e($S['order.not_found'] ?? '') . '</p>'
           . '<p><a class="btn btn--brand" href="' . e(u()) . '">' . e($S['cart.empty_cta'] ?? '') . '</a></p></main>';
        layout_footer($S);
        exit;
    }
    // Le bouton « Zapłać teraz » mène à la page de paiement intégrée, pour
    // une commande pas encore payée, tant que Stripe est prêt.
    // Une recharge Trooper dont le prélèvement automatique est en cours ne se paie pas à la main (double prélèvement).
    $payUrl = (wsm_stripe_ready() && in_array($o['payment_status'], ['oczekuje', 'nieudane'], true) && $o['status'] !== 'anulowane'
               && !wsm_stripe_hors_session_en_cours($pdo, $o))
        ? u('zaplac/' . rawurlencode($o['code']), ['t' => $o['access_token']]) : '';
    // Le paragon fiscal : son lien quand l'imprimante l'a émis, sinon ce qui
    // va se passer. Rien du tout sans caisse branchée, ni pour une facture.
    $paragon = kasa_fiskalna() ? wsm_fiskal_dla_klienta($pdo, $o) : ['stan' => '', 'url' => ''];
    ?>
<main class="wrap block">
  <?php layout_crumbs([
      ($S['nav.shop'] ?? 'Sklep') => u(),
      ($S['order.title'] ?? 'Zamówienie') => null,
  ]); ?>
  <div class="thanks">
    <h1><?= e($S['order.thanks'] ?? '') ?></h1>
    <p class="mono order-code"><?= e($S['order.number'] ?? '') ?> · <strong><?= e($o['code']) ?></strong></p>
    <p class="muted"><?= e(str_replace('{email}', $o['email'], $S['order.confirm_mail'] ?? '')) ?></p>
    <?php if (!empty($o['backorder'])) notice('warn', $S['order.backorder'] ?? ''); ?>
  </div>

  <div class="order-grid">
    <section>
      <h2><?= e($S['order.items'] ?? '') ?></h2>
      <ul class="sum-lines">
        <?php foreach ($o['items'] as $l): ?>
        <li><span><?= frozen_mark($l) ?><?= e($l['name']) ?> <em class="mono">×<?= (int) $l['qty'] ?></em></span><span class="mono"><?= e(zl($l['line_gross'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <dl class="totals mono">
        <dt><?= e($S['cart.shipping'] ?? '') ?></dt>
        <dd><?= $o['shipping_gross'] === 0 ? e($S['cart.free'] ?? '') : e(zl($o['shipping_gross'])) ?></dd>
        <dt class="grand"><?= e($S['order.total'] ?? '') ?></dt><dd class="grand"><?= e(zl($o['total_gross'])) ?></dd>
      </dl>
    </section>

    <aside class="summary">
      <h2><?= e($S['order.status'] ?? '') ?></h2>
      <dl class="totals">
        <dt><?= e($S['order.status'] ?? '') ?></dt><dd><?= $o['status'] === 'czesciowo_wyslane' ? 'Częściowo wysłane' : e($S['status.' . $o['status']] ?? $o['status']) ?></dd>
        <dt><?= e($S['order.payment'] ?? '') ?></dt><dd><?= e($S['pay.' . $o['payment_status']] ?? $o['payment_status']) ?></dd>
        <dt><?= e($S['order.delivery'] ?? '') ?></dt>
        <dd><?= e($S['ship.' . $o['delivery_method'] . '.label'] ?? $o['delivery_method']) ?>
          <?php if ($o['inpost_point'] !== ''): ?><br><span class="mono"><?= e($o['inpost_point']) ?></span><?php endif; ?>
          <?php if (($o['shipment']['tracking_number'] ?? '') !== ''): ?><br><span class="mono"><?= e($o['shipment']['tracking_number']) ?></span><?php endif; ?>
        </dd>
        <?php if ($o['mixed']): ?>
        <dt>❄ Dostawa mrożona</dt><dd><?= e($S['ship.' . $o['frozen_method'] . '.label'] ?? $o['frozen_method']) ?></dd>
        <?php if ($o['status'] === 'czesciowo_wyslane'): ?>
        <dt>Wysłano</dt><dd><?= $o['first_sent'] === 'frozen' ? 'Produkty mrożone' : 'Pozostałe produkty' ?></dd>
        <?php endif; endif; ?>
        <?php if ($paragon['stan'] !== '' && $o['status'] !== 'anulowane'): ?>
        <dt><?= e($S['order.receipt'] ?? '') ?></dt>
        <dd><?php if ($paragon['stan'] === 'gotowy'): ?>
          <a href="<?= e($paragon['url']) ?>" target="_blank" rel="noopener"><?= e($S['order.receipt_open'] ?? '') ?></a>
        <?php elseif ($paragon['stan'] === 'e'): ?>
          <?= e(str_replace('{email}', $o['email'], $S['order.receipt_wait'] ?? '')) ?>
        <?php else: ?>
          <?= e($S['order.receipt_paper'] ?? '') ?>
        <?php endif; ?></dd>
        <?php endif; ?>
      </dl>
      <?php if ($payUrl !== ''): ?>
        <a class="btn btn--accent btn--lg btn--block" href="<?= e($payUrl) ?>"><?= e($S['order.pay_now'] ?? '') ?></a>
      <?php elseif ($o['payment_status'] === 'niedostepne' || ($o['payment']['status'] ?? '') === 'niedostepne'): ?>
        <?php notice('warn', $S['order.pay_unavailable'] ?? ''); ?>
      <?php endif; ?>
      <?php // Une recharge du solde Trooper : le retour mène à la consommation, où le solde a monté.
            require_once $WSM_API_DIR . '/agenci.php';
            $rechargeTr = false;
            foreach ($o['items'] as $l) if ((string) ($l['product_id'] ?? '') === WSM_AI_PRODUIT_RECHARGE) $rechargeTr = true;
            if ($rechargeTr) { ?>
        <p><a href="<?= e(wsm_ai_url('conso')) ?>"><?= e($S['order.trooper_back'] ?? 'Wróć do Trooper, zakładka Zużycie') ?></a></p>
      <?php } ?>
      <p class="mono muted"><?= e($S['order.keep_link'] ?? '') ?></p>
    </aside>
  </div>

  <?php // ---- Réclamation / rétractation ------------------------------------
        //  Le compteur de jours est AFFICHÉ, y compris quand il est dépassé :
        //  c'est ce chiffre qui fait agir, et le masquer ne l'annule pas.
        //  Le droit de rétractation expire ; celui de signaler un défaut dure
        //  deux ans, et l'écran le dit plutôt que de fermer la porte.
        $clFile = $WSM_API_DIR . '/claims.php';
        if (is_file($clFile)):
          require_once $clFile;
          $reste = wsm_claim_zwrot_reste($pdo, $o);
          $dejaCl = $claimMsg ?? ''; ?>
  <?php // UN LIEN, PAS UN PAVÉ. Quatre-vingt-dix-neuf commandes sur cent se
        // passent bien : leur page n'a pas à s'ouvrir sur un formulaire de
        // réclamation déplié, qui suggère un problème avant qu'il existe.
        //
        // <details> est du HTML natif : il s'ouvre sans une ligne de
        // JavaScript, il est lisible au clavier et par un lecteur d'écran, et
        // il reste ouvert si le formulaire revient avec une erreur, d'où le
        // « open » conditionnel : sinon le message d'erreur serait replié,
        // donc invisible, et le client cliquerait « Wyślij » sans comprendre. ?>
  <details class="claim"<?= ($dejaCl !== '' || isset($claimErr)) ? ' open' : '' ?>>
    <summary><?= e($S['claim.title'] ?? '') ?></summary>
    <p class="muted"><?= e($S['claim.lead'] ?? '') ?></p>
    <?php // Celui qui se rétracte doit savoir OÙ renvoyer : l'adresse est
          // là, avant comme après l'envoi du formulaire. ?>
    <p class="muted claim-adres"><?= e($S['returns.address'] ?? '') ?>: <?= e(zwrot_adres_linia($S)) ?> · <a href="<?= e(u('zwroty')) ?>"><?= e($S['returns.footer_link'] ?? '') ?></a></p>
    <p class="mono muted"><?= $reste['jours'] > 0
        ? e(str_replace('{n}', (string) $reste['jours'], $S['claim.left'] ?? ''))
        : e($S['claim.over'] ?? '') ?></p>
    <?php if ($dejaCl !== ''): ?>
      <?php notice('ok', $dejaCl); ?>
    <?php else: ?>
      <?php if (isset($claimErr)) notice('warn', $claimErr); ?>
    <form method="post" action="<?= e(u('zamowienie/' . rawurlencode($o['code']), ['t' => $o['access_token']])) ?>">
      <?= csrf_field() ?>
      <p class="field">
        <label for="f-ctype"><?= e($S['claim.type'] ?? '') ?></label>
        <select id="f-ctype" name="ctype">
          <?php if ($reste['jours'] > 0): ?>
          <option value="zwrot"><?= e($S['claim.zwrot'] ?? '') ?></option>
          <?php endif; ?>
          <option value="reklamacja"><?= e($S['claim.reklamacja'] ?? '') ?></option>
        </select>
      </p>
      <p class="field">
        <label for="f-craison"><?= e($S['claim.reason'] ?? '') ?></label>
        <textarea id="f-craison" name="craison" rows="4" required
                  placeholder="<?= e($S['claim.reason_ph'] ?? '') ?>"></textarea>
      </p>
      <button class="btn btn--brand" type="submit" name="zgloszenie" value="1"><?= e($S['claim.cta'] ?? '') ?></button>
    </form>
    <?php endif; ?>
  </details>
  <?php endif; ?>
</main>
<?php
    layout_footer($S);
    exit;
}

// ------------------------------------------------- ROZWIĄZANIA I SAAS -
// Le second mode de l'en-tête (design system → « tryby ») : pour qui cherche
// une solution plutôt qu'une pièce. Les KITS du design system (« rozwiazania »)
// s'achètent d'un coup, « Kup zestaw » met chaque produit au panier, ou se
// font chiffrer clés en main ; puis les rayons nommés dans
// « rozwiazania_kategorie » (SaaS, intégration, formations), produit par
// produit ; enfin Troop pour qui ne sait pas par où commencer. Les rayons se
// retrouvent par leur NOM : leurs numéros changent d'un serveur à l'autre.
if ($page === 'rozwiazania' && count($seg) === 1 && tryby_on()) {
    $wszystkie = wsm_shop_products($pdo, $lang);
    $zestawy   = troop_zestawy($wszystkie, $lang);
    $kategorie = wsm_shop_categories($pdo, $S);
    $surowe    = wsm_shop_categories($pdo, []);
    $grupy = [];
    foreach ((array) (wsm_ds()['rozwiazania_kategorie'] ?? []) as $nom) {
        foreach ($surowe as $c) {
            if ((int) $c['parent_id'] !== 0 || troop_norm((string) $c['name']) !== troop_norm((string) $nom)) continue;
            $id = (int) $c['id'];
            $ids = [$id];
            foreach ($surowe as $sc) if ((int) $sc['parent_id'] === $id) $ids[] = (int) $sc['id'];
            $label = (string) $c['name'];
            foreach ($kategorie as $kc) if ((int) $kc['id'] === $id) $label = (string) $kc['name'];
            $prod = array_values(array_filter($wszystkie, fn($p) => in_array((int) $p['category_id'], $ids, true)));
            if ($prod) $grupy[] = ['id' => $id, 'nazwa' => $label, 'produkty' => $prod];
        }
    }
    layout_head($S, $lang, $langs, troop_t($S, 'tryby.rozwiazania', 'Rozwiązania i SaaS'),
                troop_t($S, 'rozw.sub', 'Każde rozwiązanie to lista produktów do kupienia od razu, albo wycena wdrożenia pod klucz.'), 'rozwiazania');
    layout_header($S, $lang, $langs, $cartCount);
    ?>
<?php // LES ASSISTANTS MÉTIER (ds.json → kits avec « rola » et « branza ») :
      // des postes, soudeur, pâtissier, palettiseur… tenus par un cobot et
      // sa couche logicielle (« ai »), classés par branche. Un filtre par
      // branche (?branza=…#asystenci), des liens comme partout. Les kits sans
      // poste (premier cobot, révision annuelle) suivent, en « Gotowe zestawy ».
      $role   = array_values(array_filter($zestawy, fn($z) => $z['rola'] !== ''));
      $kity   = array_values(array_filter($zestawy, fn($z) => $z['rola'] === ''));
      $branze = troop_branze($lang);
      $br = (string) ($_GET['branza'] ?? '');
      // Le visage des cartes (29/11/2026 : « un toggle avatar / zestaw ») :
      // la scène de Troop au travail, ou les photos des produits du kit.
      $widok = ($_GET['widok'] ?? '') === 'zestaw' ? 'zestaw' : 'avatar';
      if (!isset($branze[$br])) $br = '';
      $widoczne = $br === '' ? $role : array_values(array_filter($role, fn($z) => $z['branza'] === $br));
      $kartaZestawu = function (array $z, bool $rola) use ($S, $branze, $widok): void { ?>
      <article class="rozw-zestaw<?= $rola ? ' rozw-rola' : '' ?>" id="<?= e($z['id']) ?>">
        <?php if ($rola && isset($branze[$z['branza']])): ?><span class="rozw-branza"><?= e($branze[$z['branza']]) ?></span><?php endif; ?>
        <?php // LA SCÈNE DU MÉTIER (29/11/2026, maquette A) : Troop au travail, en
              // tenue de son secteur, design system → obrazy/asystenci/<id>.svg.
              // Sans scène, les photos des trois premiers produits du kit.
              $scena = $rola && $widok === 'avatar' ? wsm_ds_path('obrazy/asystenci/' . $z['id'] . '.svg') : '';
              if ($scena !== '' && is_file(__DIR__ . '/' . $scena)): ?>
        <img class="rozw-scena" src="<?= e(u($scena)) ?>" alt="<?= e($z['rola']) ?>" width="320" height="280" loading="lazy" decoding="async">
        <?php else: ?>
        <div class="rozw-fotki"><?php foreach (array_slice($z['produkty'], 0, 3) as $p) echo product_visual($p, 'rozw-foto'); ?></div>
        <?php endif; ?>
        <h3><?= e($rola ? $z['rola'] : $z['nazwa']) ?></h3>
        <?php if ($z['opis'] !== ''): ?><p class="muted"><?= e($z['opis']) ?></p><?php endif; ?>
        <?php // Le détail du kit, REPLIÉ (29/11/2026 : « les détails en liste
              // déroulante repliée ») : un <details> natif, sans JavaScript ;
              // le total et les boutons restent visibles. ?>
        <details class="rozw-sklad">
          <summary><?= e(str_replace('{n}', (string) count($z['produkty']), troop_t($S, 'rozw.contents', 'Skład zestawu ({n})'))) ?></summary>
        <ul class="rozw-lista">
          <?php foreach ($z['produkty'] as $p): $ai = in_array((string) $p['id'], $z['ai'], true); ?>
          <li<?= $ai ? ' class="rozw-ai"' : '' ?>><a href="<?= e(u('p/' . $p['slug'])) ?>"><?php if ($ai): ?><b class="rozw-ai-znak"><?= e(troop_t($S, 'rozw.ai', 'AI')) ?></b> <?php endif; ?><?= e((string) $p['name']) ?></a><span><?= e(cena((int) $p['price'])) ?><?= cena_jednostka($p) ?></span></li>
          <?php endforeach; ?>
        </ul>
        </details>
        <p class="rozw-suma"><span><?= e(troop_t($S, 'rozw.total', 'Razem')) ?></span><b><?= e(cena_suma(array_map(fn($p) => (int) $p['price'], $z['produkty']))) ?></b></p>
        <div class="rozw-akcje">
          <?= troop_zestaw_form($z, $rola ? troop_t($S, 'rozw.hire', 'Zatrudnij asystenta') : troop_t($S, 'rozw.kit_buy', 'Kup zestaw')) ?>
          <a class="btn btn--ghost btn--sm" href="<?= e(u('kontakt', ['temat' => 'wspolpraca'])) ?>"><?= e(troop_t($S, 'rozw.kit_ask', 'Zapytaj o wdrożenie')) ?></a>
        </div>
      </article>
<?php }; ?>
<main class="rozw">
  <section class="wrap block rozw-glowa">
    <h1><?= e(troop_t($S, 'rozw.title', 'Co chcesz zrobotyzować?')) ?></h1>
    <p class="lead"><?= e(troop_t($S, 'rozw.sub', 'Każde rozwiązanie to lista produktów do kupienia od razu, albo wycena wdrożenia pod klucz.')) ?></p>
  </section>
  <?php // LE MÊME ASSISTANT PAS À PAS que dans « Kupuj » (29/11/2026 : « fais le
        // même wizard, avec une autre couleur de Troop ») : sur les seuls
        // rayons de cette page (SaaS, intégration, sur mesure), en tête, dans
        // l'habit « saas » que le design system lui donne. Le filtre des
        // métiers (?branza=…) suit ses liens.
        $saasTop = [];
        foreach ($grupy as $g) foreach ($kategorie as $kc) if ((int) $kc['id'] === $g['id']) $saasTop[] = $kc;
        if ($saasTop && is_string(wsm_ds()['asystent'] ?? null))
            echo asystent_html(['kategorie' => $kategorie, 'top' => $saasTop, 'produkty' => $wszystkie,
                                'strona' => 'rozwiazania', 'stale' => ['branza' => $br], 'wariant' => 'saas'], $S); ?>
  <?php if ($role): ?>
  <section class="wrap rozw-asystenci" id="asystenci" aria-labelledby="asystenci-h">
    <div class="section-head sklep-head">
      <h2 id="asystenci-h"><?= e(troop_t($S, 'rozw.roles_title', 'Asystenci zawodowi')) ?></h2>
      <span class="muted"><?= e(str_replace('{n}', (string) count($role), troop_t($S, 'rozw.roles_count', '{n} zawodów'))) ?></span>
    </div>
    <p class="muted rozw-asystenci-sub"><?= e(troop_t($S, 'rozw.roles_sub', 'Coboty wspierane przez AI, które przejmują powtarzalną część pracy, w tych zawodach nawet 80% zadań.')) ?></p>
    <nav class="tryby rozw-branze" aria-label="<?= e(troop_t($S, 'rozw.branza', 'Branża')) ?>">
      <a href="<?= e(u('rozwiazania', $widok === 'zestaw' ? ['widok' => 'zestaw'] : [])) ?>#asystenci"<?= $br === '' ? ' aria-current="page"' : '' ?>><?= e(troop_t($S, 'rozw.all', 'Wszystkie')) ?> <i><?= count($role) ?></i></a>
      <?php foreach ($branze as $bid => $bnom): $ile = count(array_filter($role, fn($z) => $z['branza'] === $bid)); if (!$ile) continue; ?>
      <a href="<?= e(u('rozwiazania', ['branza' => $bid] + ($widok === 'zestaw' ? ['widok' => 'zestaw'] : []))) ?>#asystenci"<?= $br === $bid ? ' aria-current="page"' : '' ?>><?= e($bnom) ?> <i><?= $ile ?></i></a>
      <?php endforeach; ?>
    </nav>
    <nav class="tryby rozw-widok" aria-label="<?= e(troop_t($S, 'rozw.widok', 'Widok')) ?>">
      <?php foreach (['avatar' => troop_t($S, 'rozw.widok_avatar', 'Stanowisko'), 'zestaw' => troop_t($S, 'rozw.widok_zestaw', 'Zestaw')] as $wk => $wl): ?>
      <a href="<?= e(u('rozwiazania', ($br !== '' ? ['branza' => $br] : []) + ($wk === 'zestaw' ? ['widok' => 'zestaw'] : []))) ?>#asystenci"<?= $widok === $wk ? ' aria-current="page"' : '' ?>><?= e($wl) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="rozw-zestawy rozw-role">
      <?php foreach ($widoczne as $z) $kartaZestawu($z, true); ?>
    </div>
  </section>
  <?php endif; ?>
  <?php if ($kity): ?>
  <section class="wrap block rozw-kity" aria-labelledby="kity-h">
    <div class="section-head sklep-head"><h2 id="kity-h"><?= e(troop_t($S, 'rozw.kits_title', 'Gotowe zestawy')) ?></h2></div>
    <div class="rozw-zestawy">
      <?php foreach ($kity as $z) $kartaZestawu($z, false); ?>
    </div>
  </section>
  <?php endif; ?>
  <?php foreach ($grupy as $g): ?>
  <section class="wrap block rozw-grupa" aria-labelledby="rozw-g<?= (int) $g['id'] ?>">
    <div class="section-head sklep-head">
      <h2 id="rozw-g<?= (int) $g['id'] ?>"><?= e($g['nazwa']) ?></h2>
      <span class="muted"><?= count($g['produkty']) ?> <?= e($S['catalog.products'] ?? 'produktów') ?></span>
      <a class="sklep-wyczysc" href="<?= e(u('', ['k' => $g['id']])) ?>#katalog"><?= e($S['catalog.all'] ?? 'Wszystkie') ?> ›</a>
    </div>
    <div class="rozw-oferty">
      <?php foreach ($g['produkty'] as $p): ?>
      <article class="rozw-oferta">
        <a class="rozw-oferta-link" href="<?= e(u('p/' . $p['slug'])) ?>"><?= product_visual($p, 'rozw-foto') ?>
          <span><b><?= e((string) $p['name']) ?></b><small><?= e((string) ($p['subtitle'] ?: $p['category'])) ?></small></span></a>
        <div class="rozw-oferta-dol">
          <span class="price"><?= e(cena((int) $p['price'])) ?><?= cena_jednostka($p) ?></span>
          <form method="post" action="<?= e(u('koszyk')) ?>" data-add <?= !empty($p['is_frozen']) ? 'data-frozen' : '' ?> data-cena="<?= (int) $p['price'] ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="add" value="<?= e((string) $p['id']) ?>"><input type="hidden" name="qty" value="1">
            <button class="btn btn--brand btn--sm" type="submit"><?= e($S['product.add'] ?? '') ?></button>
          </form>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endforeach; ?>
  <?php if (isset($S['story.pro.title'])): ?>
  <?php // Le panneau B2B de l'accueil vit ici en mode « Kupuj » : le lien
        // « Dla integratorów » du menu y mène (lib.php → liens_uklad). ?>
  <section class="wrap block" id="pro" style="padding-top:0">
    <div class="pro"><div class="pro-in">
      <div>
        <p class="eyebrow"><?= e($S['story.pro.eyebrow'] ?? '') ?></p>
        <h2><?= e($S['story.pro.title']) ?></h2>
        <p><?= e($S['story.pro.text'] ?? '') ?></p>
      </div>
      <a class="btn btn--accent btn--lg" href="<?= e(u('kontakt', ['temat' => 'wspolpraca'])) ?>"><?= e($S['story.pro.cta'] ?? '') ?></a>
    </div></div>
  </section>
  <?php endif; ?>
  <section class="wrap block">
    <div class="rozw-pomoc">
      <span class="troop-postac" data-humor="cherche" aria-hidden="true"></span>
      <div><b><?= e(troop_t($S, 'rozw.help_title', 'Nie wiesz, od czego zacząć?')) ?></b>
        <p class="muted"><?= e(troop_t($S, 'rozw.help_sub', 'Opisz swoją linię, {nazwa} podpowie produkty, a nasz inżynier przygotuje wycenę.')) ?></p></div>
      <a class="btn btn--brand" href="<?= e(u()) ?>#troop"><?= e(troop_t($S, 'rozw.help_ask', 'Zapytaj {nazwa}')) ?></a>
      <a class="btn btn--ghost" href="<?= e(u('kontakt', ['temat' => 'wspolpraca'])) ?>"><?= e(troop_t($S, 'rozw.help_audit', 'Umów audyt')) ?></a>
    </div>
  </section>
</main>
<?php
    layout_footer($S);
    exit;
}

// ------------------------------------------------------- STRONY Z KONSOLI -
// Une page écrite dans Strony : une adresse à UN segment, hors routes
// réservées (pages.php les connaît). Inconnue ou non publiée → le 404
// ci-dessous, comme pour n'importe quelle adresse inventée : un brouillon
// n'existe pas pour le public.
if (count($seg) === 1 && $page !== '' && function_exists('wsm_page_find')) {
    $pg = wsm_page_find($pdo, $page, $lang);
    if ($pg) {
        $img = (string) $pg['image_url'];
        $og  = $img === '' ? '' : (str_starts_with($img, 'https://') ? $img : seo_origin() . media_src($img));
        layout_head($S, $lang, $langs, $pg['title'], $pg['meta_desc'] !== '' ? $pg['meta_desc'] : $pg['lead'], $page, $og);
        layout_header($S, $lang, $langs, $cartCount);
        ?>
<main>
  <div class="wrap block page">
  <article>
    <h1><?= e($pg['title']) ?></h1>
    <?php if ($pg['lead'] !== ''): ?><p class="lead"><?= e($pg['lead']) ?></p><?php endif; ?>
    <?php if ($img !== ''): ?><img class="page-hero" src="<?= e(media_src($img)) ?>" alt="" decoding="async"><?php endif; ?>
    <?php if ($pg['body'] !== ''): ?><div class="prose"><?= wsm_page_render($pg['body'], fn(string $x) => u($x)) ?></div><?php endif; ?>
    <?php if ($pg['cta_label'] !== '' && $pg['cta_url'] !== ''): ?>
    <p><a class="btn btn--accent" href="<?= e(page_href($pg['cta_url'])) ?>"><?= e($pg['cta_label']) ?></a></p>
    <?php endif; ?>
  </article>
  </div>
  <?php // Les sections composées dans le Kreator, sous le corps de la page.
        sekcje_html($pdo, $lang, (int) $pg['id']); ?>
</main>
<?php
        layout_footer($S, $lang);
        exit;
    }
}

// ----------------------------------------------------------------- 404 ------
http_response_code(404);
layout_head($S, $lang, $langs, '404', '', 'koszyk');   // 'koszyk' = non indexable
layout_header($S, $lang, $langs, $cartCount);
echo '<main class="wrap block"><h1>404</h1><p><a class="btn btn--brand" href="' . e(u()) . '">'
   . e($S['cart.empty_cta'] ?? '') . '</a></p></main>';
layout_footer($S);
