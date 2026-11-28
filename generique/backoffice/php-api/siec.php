<?php
// ============================================================================
//  siec.php — ce que le SIÈGE décide pour chaque boutique du réseau.
//
//  Toutes les fonctions développées pour une boutique le sont pour toutes :
//  le code est le même partout. Le siège (superadmin BuddyCorp) choisit,
//  boutique par boutique :
//
//    1. si la boutique est BRANCHÉE — débranchée, sa vitrine répond 503
//       « chwilowo nieczynny » et ne prend plus de commande ; sa console reste
//       ouverte (on y prépare la réouverture), avec un bandeau qui le dit ;
//    2. quelles FONCTIONS (modules de la console) sont actives — une fonction
//       coupée disparaît du rail et son écran répond « wyłączona ».
//
//  OÙ C'EST ÉCRIT. Dans la table centrale (centrala.php), sous la boutique,
//  comme ses clés d'intégration : chiffré avec SA clé, et lu par la boutique
//  au travers de la vue qui ne montre que ses lignes. Rien de nouveau à
//  ouvrir côté MySQL, aucune colonne à ajouter, et une boutique ne peut pas
//  se rebrancher elle-même : elle n'écrit rien dans la centrale.
//
//    siec.wylaczony  {"od": "2026-11-28 18:02:11", "kto": "+48 ••• ••200", "powod": "…"}
//                    absente = branchée
//    siec.funkcje    {"off": ["allegro", "sms"]}       absente = tout est actif
//    siec.plan       {"webshop": "…", "email": "…"} : ce que l'assistant « Nowy sklep »
//                    a noté pour composer la commande wsm creer
//    siec.produkty   {"rodzaj": "kwiaty", "off": ["zywnosc"], "wym": ["zdjecie", "opis"]}
//                    ce que contient la fiche produit de la console, et ce qu'il
//                    faut remplir avant de mettre un produit en vente ;
//                    absente = toutes les parties, aucune exigence
//
//  Une boutique qui n'est pas reliée à la centrale (installation seule) est
//  branchée et a toutes ses fonctions : personne ne peut rien lui couper.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/centrala.php';

const WSB_SIEC_WYLACZONY = 'siec.wylaczony';
const WSB_SIEC_FUNKCJE   = 'siec.funkcje';
const WSB_SIEC_PLAN      = 'siec.plan';
const WSB_SIEC_PRODUKTY  = 'siec.produkty';
const WSB_SIEC_PREFIX    = 'siec.';

/**
 * LE CATALOGUE DES FONCTIONS qu'on peut couper. Ce qui n'y est pas (Pulpit,
 * Start sklepu, Zamówienia, Produkty, Płatności, Faktury, Klienci, Wysyłka,
 * Magazyn, Treści, Wygląd, Media, Dostawa, Kraje, Integracje, Użytkownicy)
 * fait la boutique : sans eux elle ne vend pas, on ne les coupe donc pas.
 *
 * clé → [nom, ce que ça fait (une phrase, pour le siège), écrans de la console]
 */
function wsb_siec_funkcje_katalog(): array {
    return [
        'zgloszenia' => ['Zgłoszenia i zwroty', 'Reklamacje i zwroty zgłaszane przez klientów.', ['zgloszenia.php']],
        'skaner'     => ['Skaner EAN', 'Wyszukiwanie i przyjmowanie towaru kodem kreskowym z telefonu.', ['skaner.php']],
        'zakupy'     => ['Faktury zakupu', 'Przyjęcie towaru z faktury dostawcy, ceny zakupu.', ['przyjecie.php']],
        'ksef'       => ['KSeF', 'Wysyłka faktur B2B do Krajowego Systemu e-Faktur.', ['ksef.php']],
        'audyt'      => ['Audyt', 'Marża, wynik po kosztach wysyłki, prognoza.', ['audyt.php']],
        'b2b'        => ['Kontrahenci (B2B)', 'Firmy, ceny hurtowe, VIES.', ['kontrahenci.php']],
        'poczta'     => ['Poczta', 'Skrzynka wiadomości od klientów w konsoli.', ['poczta.php']],
        'przypomnienia' => ['Przypomnienia', 'Ponaglenia płatności i porzucone koszyki.', ['przypomnienia.php']],
        'newsletter' => ['Newsletter i formularze', 'Wysyłki do subskrybentów, formularze zapisu.', ['newsletter.php', 'subskrybenci.php', 'formularze.php']],
        'sms'        => ['SMS', 'Kampanie i powiadomienia SMS (SMSAPI).', ['sms.php']],
        'social'     => ['Facebook i Instagram', 'Posty, katalog produktów i piksel Meta.', ['posty.php', 'meta.php']],
        'kampanie'   => ['Kampanie', 'Kampanie reklamowe i ich wyniki.', ['kampanie.php']],
        'seo'        => ['Google i SEO', 'Search Console, Merchant Center, GA4.', ['widocznosc.php']],
        'rabaty'     => ['Rabaty', 'Kody rabatowe i promocje.', ['rabaty.php']],
        'kreator'    => ['Kreator strony', 'Układ strony, slajdy, strony i bloki.', ['budowa.php', 'uklad.php', 'slajdy.php', 'strony.php']],
        'allegro'    => ['Allegro', 'Drugi kanał sprzedaży: oferty i zamówienia z Allegro.', ['allegro.php']],
        'kalkulacja' => ['Kalkulacja marży', 'Receptury, baza surowców i koszty — marża każdego produktu.', ['kalkulacja.php']],
    ];
}

// ---------------------------------------------------------------------------
//  LE PROFIL PRODUITS (client, 28.11.2026 : « tout ce qui concerne le
//  paramétrage des produits se fait aussi en superadmin : logistique, si
//  alimentaire ou pas »). Le siège choisit, boutique par boutique, les parties
//  de la fiche produit et ce qu'il faut remplir avant la mise en vente.
//  Une partie coupée disparaît de la fiche ; ses données restent en base et
//  continuent d'être renvoyées telles quelles à l'enregistrement.
// ---------------------------------------------------------------------------

/** Les parties de la fiche qu'on peut couper : clé → [nom, ce qu'elle contient]. */
function wsb_produkty_czesci(): array {
    return [
        'zywnosc'     => ['Żywność', 'Wartości odżywcze w 100 g i zawartość kakao. Potrzebne przy sprzedaży żywności.'],
        'logistyka'   => ['Logistyka', 'Rodzaj (towar / usługa), waga, wymiary i gabaryt paczki.'],
        'kody'        => ['Kody EAN i SKU', 'Kod kreskowy i kod wewnętrzny: skaner, magazyn, Allegro.'],
        'wlasciwosci' => ['Marka i właściwości', 'Marka, pochodzenie i tabela własnych cech produktu.'],
        'galeria'     => ['Galeria zdjęć', 'Dodatkowe zdjęcia na stronie produktu.'],
    ];
}

/** Ce qu'on peut exiger avant la mise en vente : clé → libellé. */
function wsb_produkty_wymagania(): array {
    return ['zdjecie' => 'Zdjęcie', 'opis' => 'Opis', 'koszt' => 'Cena zakupu', 'waga' => 'Waga',
            'wymiary' => 'Wymiary', 'ean' => 'Kod EAN'];
}

/** Les rodzaje de boutique, et le jeu de réglages que chacun propose. */
function wsb_produkty_rodzaje(): array {
    return [
        'spozywczy' => ['Spożywczy',          ['off' => [],                                 'wym' => ['zdjecie', 'opis', 'waga']]],
        'kwiaty'    => ['Kwiaty i dekoracje', ['off' => ['zywnosc'],                        'wym' => ['zdjecie', 'opis']]],
        'odziez'    => ['Odzież i dodatki',   ['off' => ['zywnosc'],                        'wym' => ['zdjecie', 'opis']]],
        'uslugi'    => ['Usługi',             ['off' => ['zywnosc', 'logistyka', 'kody'],   'wym' => ['opis']]],
        'inny'      => ['Inny',               ['off' => [],                                 'wym' => []]],
    ];
}

/** Le profil lu dans sa valeur JSON — absent : toutes les parties, aucune exigence. */
function wsb_produkty_z_json(?string $v): array {
    $d = wsb_siec_json($v);
    $cz = wsb_produkty_czesci(); $wy = wsb_produkty_wymagania();
    $rodzaj = (string) ($d['rodzaj'] ?? '');
    return [
        'rodzaj' => isset(wsb_produkty_rodzaje()[$rodzaj]) ? $rodzaj : '',
        'off'    => array_values(array_filter((array) ($d['off'] ?? []), fn($f) => is_string($f) && isset($cz[$f]))),
        'wym'    => array_values(array_filter((array) ($d['wym'] ?? []), fn($f) => is_string($f) && isset($wy[$f]))),
    ];
}

/** Le JSON d'une valeur de la centrale, [] s'il est absent ou illisible. */
function wsb_siec_json(?string $v): array {
    if ($v === null || $v === '') return [];
    $d = json_decode($v, true);
    return is_array($d) ? $d : [];
}

/** Lit l'état réseau dans un jeu de clés déchiffrées. */
function wsb_siec_z_kluczy(array $k): array {
    $w = isset($k[WSB_SIEC_WYLACZONY]) ? wsb_siec_json($k[WSB_SIEC_WYLACZONY]) + ['od' => '', 'kto' => '', 'powod' => ''] : null;
    $kat = wsb_siec_funkcje_katalog();
    $off = array_values(array_filter((array) (wsb_siec_json($k[WSB_SIEC_FUNKCJE] ?? null)['off'] ?? []),
        fn($f) => is_string($f) && isset($kat[$f])));
    $plan = wsb_siec_json($k[WSB_SIEC_PLAN] ?? null);
    return ['wylaczony' => $w, 'off' => $off,
            'webshop' => (string) ($plan['webshop'] ?? ''), 'email' => (string) ($plan['email'] ?? ''),
            'produkty' => wsb_produkty_z_json($k[WSB_SIEC_PRODUKTY] ?? null)];
}

// ---------------------------------------------------------------------------
//  CÔTÉ BOUTIQUE — la vitrine et la console lisent ce que le siège a décidé.
// ---------------------------------------------------------------------------

/** L'état réseau de LA boutique courante (cache : wsb_klucze en tient un). */
function wsm_siec(): array {
    if (!wsb_actif()) return ['wylaczony' => null, 'off' => [], 'webshop' => '', 'email' => '', 'produkty' => wsb_produkty_z_json(null)];
    return wsb_siec_z_kluczy(wsb_klucze());
}

/** Le profil produits de LA boutique courante (siège) : rodzaj, parties coupées, exigences. */
function wsm_produkty_profil(): array {
    try { return wsm_siec()['produkty'] ?? wsb_produkty_z_json(null); }
    catch (Throwable $e) { return wsb_produkty_z_json(null); }
}

/** La boutique est-elle débranchée par le siège ? Rend [od, kto, powod] ou null. */
function wsm_sklep_wylaczony(): ?array {
    return wsm_siec()['wylaczony'];
}

/** Le nom de la fonction coupée qui porte cet écran, ou null s'il est ouvert. */
function wsm_ekran_wylaczony(string $ecran): ?string {
    $off = wsm_siec()['off'];
    if (!$off) return null;
    $ecran = basename($ecran);
    foreach (wsb_siec_funkcje_katalog() as $k => [$nom, , $ecrans]) {
        if (in_array($k, $off, true) && in_array($ecran, $ecrans, true)) return $nom;
    }
    return null;
}

/** La page que voit un client quand la boutique est débranchée (503). */
function wsm_sklep_wylaczony_strona(string $nazwa): never {
    http_response_code(503);
    header('Retry-After: 3600');
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: no-store');
    $n = htmlspecialchars($nazwa, ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="robots" content="noindex"><title>' . $n . ' — chwilowo nieczynny</title>'
       . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f5f5f7;color:#1d1d1f;'
       . 'font:17px/1.5 -apple-system,BlinkMacSystemFont,"SF Pro Text","Helvetica Neue",Arial,sans-serif}'
       . 'main{max-width:440px;text-align:center}h1{margin:0 0 10px;font-size:28px;font-weight:600;letter-spacing:-.02em}'
       . 'p{margin:0;color:#6e6e73}</style></head><body><main>'
       . '<h1>' . $n . '</h1><p>Sklep jest chwilowo nieczynny. Zapraszamy wkrótce.</p>'
       . '</main></body></html>';
    exit;
}

// ---------------------------------------------------------------------------
//  CÔTÉ SIÈGE — lire et décider, boutique par boutique.
// ---------------------------------------------------------------------------

/** L'état réseau d'une boutique, lu par le siège. */
function wsb_siec_stan(string $boutique): array {
    return wsb_siec_z_kluczy(wsb_klucze($boutique, true));
}

/** Débranche une boutique. $powod reste interne (journal, siège) — le client ne le voit pas. */
function wsb_siec_wylacz(PDO $pdo, string $boutique, string $kto, string $powod = ''): void {
    $v = json_encode(['od' => date('Y-m-d H:i:s'), 'kto' => $kto, 'powod' => mb_substr(trim($powod), 0, 200)], JSON_UNESCAPED_UNICODE);
    wsb_zapisz($pdo, $boutique, WSB_SIEC_WYLACZONY, (string) $v, $kto, 'sklep wyłączony', trim($powod));
}

/** Rebranche une boutique. */
function wsb_siec_wlacz(PDO $pdo, string $boutique, string $kto): void {
    wsb_zapisz($pdo, $boutique, WSB_SIEC_WYLACZONY, '', $kto, 'sklep włączony');
}

/**
 * Pose la liste des fonctions ACTIVES d'une boutique (ce qui manque est coupé).
 * Rend [coupées, rallumées] pour le message et le journal.
 */
function wsb_siec_funkcje_zapisz(PDO $pdo, string $boutique, array $aktywne, string $kto): array {
    $kat = wsb_siec_funkcje_katalog();
    $off = array_values(array_diff(array_keys($kat), $aktywne));
    $przed = wsb_siec_stan($boutique)['off'];
    $nowe = array_values(array_diff($off, $przed));
    $wrocone = array_values(array_diff($przed, $off));
    if (!$nowe && !$wrocone) return [[], []];
    $opis = implode(', ', array_merge(array_map(fn($f) => '−' . $f, $nowe), array_map(fn($f) => '+' . $f, $wrocone)));
    wsb_zapisz($pdo, $boutique, WSB_SIEC_FUNKCJE, $off ? (string) json_encode(['off' => $off]) : '', $kto, 'funkcje zmienione', $opis);
    return [$nowe, $wrocone];
}

/**
 * Pose le profil produits d'une boutique. $aktywne : les parties GARDÉES ;
 * $wym : les exigences avant la mise en vente. Rend true si quelque chose a changé.
 */
function wsb_siec_produkty_zapisz(PDO $pdo, string $boutique, string $rodzaj, array $aktywne, array $wym, string $kto): bool {
    $cz = wsb_produkty_czesci(); $wy = wsb_produkty_wymagania();
    $nowy = [
        'rodzaj' => isset(wsb_produkty_rodzaje()[$rodzaj]) ? $rodzaj : '',
        'off'    => array_values(array_diff(array_keys($cz), $aktywne)),
        'wym'    => array_values(array_intersect(array_keys($wy), $wym)),
    ];
    $przed = wsb_siec_stan($boutique)['produkty'];
    if ($przed === $nowy) return false;
    $pusty = $nowy['rodzaj'] === '' && !$nowy['off'] && !$nowy['wym'];
    $opis = ($nowy['rodzaj'] !== '' ? $nowy['rodzaj'] . '; ' : '') . 'bez: ' . ($nowy['off'] ? implode(', ', $nowy['off']) : '—')
          . '; wymagane: ' . ($nowy['wym'] ? implode(', ', $nowy['wym']) : '—');
    wsb_zapisz($pdo, $boutique, WSB_SIEC_PRODUKTY, $pusty ? '' : (string) json_encode($nowy), $kto, 'profil produktów', $opis);
    return true;
}

/**
 * CE QUI MANQUE POUR METTRE EN VENTE, selon le profil du siège (« Wymagane
 * przed wystawieniem »). Lu en base, après enregistrement : la photo ou le
 * poids ajoutés dans le même geste comptent. Rend les libellés manquants.
 */
function wsm_produkt_braki(PDO $pdo, string $id, array $wym): array {
    if (!$wym || $id === '') return [];
    $st = $pdo->prepare("SELECT image_url, base_cost, weight_g, length_mm, width_mm, height_mm, ean FROM wsm_products WHERE id = ?");
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) return [];
    $lbl = wsb_produkty_wymagania(); $out = [];
    foreach ($wym as $w) {
        if ($w === 'opis') {
            $s = $pdo->prepare("SELECT v FROM wsm_shop_i18n WHERE lang = ? AND k = ?");
            $s->execute([(defined('WSM_CMS_BASE_LANG') ? WSM_CMS_BASE_LANG : 'pl'), 'product.' . $id . '.desc']);
            $brak = trim((string) $s->fetchColumn()) === '';
        } elseif ($w === 'koszt') {
            $brak = (float) $p['base_cost'] <= 0;
            if ($brak) {
                try {
                    $s = $pdo->prepare("SELECT 1 FROM wsm_stock_moves WHERE product_id = ? AND kind = 'przyjecie' AND unit_cost > 0 LIMIT 1");
                    $s->execute([$id]);
                    $brak = !$s->fetchColumn();
                } catch (Throwable $e) {}
            }
        } else {
            $brak = match ($w) {
                'zdjecie' => trim((string) $p['image_url']) === '',
                'waga'    => (int) $p['weight_g'] <= 0,
                'wymiary' => (int) $p['length_mm'] <= 0 || (int) $p['width_mm'] <= 0 || (int) $p['height_mm'] <= 0,
                'ean'     => trim((string) $p['ean']) === '',
                default   => false,
            };
        }
        if ($brak) $out[] = $lbl[$w] ?? $w;
    }
    return $out;
}

/** Note le plan d'une boutique à créer (assistant « Nowy sklep »). */
function wsb_siec_plan(PDO $pdo, string $boutique, string $webshop, string $email, string $kto, string $domena): void {
    $v = ($webshop !== '' && $webshop !== $boutique) || $email !== ''
        ? (string) json_encode(['webshop' => $webshop, 'email' => $email], JSON_UNESCAPED_UNICODE) : '';
    wsb_zapisz($pdo, $boutique, WSB_SIEC_PLAN, $v, $kto, 'nowy sklep: plan', $domena);
}
