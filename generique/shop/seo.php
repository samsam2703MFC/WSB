<?php
// ============================================================================
//  seo.php — ce que les moteurs lisent de la boutique, en huit langues.
//
//  CINQ RÈGLES, DANS L'ORDRE D'IMPORTANCE :
//
//   1. TOUT CE QUI EST PERSONNEL EST `noindex`. Le panier, la caisse et
//      surtout la page de suivi de commande — qui porte un nom, une adresse
//      et le détail d'un achat. Un lien de suivi partagé une fois, ou suivi
//      par un robot depuis un e-mail, et la commande de quelqu'un devient
//      cherchable. Ce n'est pas une question de référencement, c'est une
//      fuite de données. Elle passe d'abord.
//
//   2. LES hreflang SONT ABSOLUS. Google ignore purement et simplement un
//      hreflang relatif : la grappe entière est jetée sans un mot dans la
//      Search Console. La boutique en émettait depuis le début — et ils
//      n'ont jamais rien fait.
//
//   3. LA GRAPPE EST COMPLÈTE ET RÉCIPROQUE. Chaque page liste TOUTES les
//      langues publiées, y compris elle-même, plus un `x-default` qui dit où
//      envoyer un visiteur dont la langue n'est pas servie. Une grappe où il
//      manque un membre est ignorée en entier.
//
//   4. ON N'ANNONCE QUE CE QUI EST PUBLIÉ. Une langue décochée dans la
//      console ne doit apparaître ni en hreflang ni au sitemap : ce serait
//      envoyer un moteur sur une page qui retombe en polonais, et lui
//      apprendre que le site ment.
//
//   5. LE PRIX BALISÉ EST LE PRIX PAYÉ. Un JSON-LD qui annonce un montant
//      différent de la page fait retirer les résultats enrichis — et c'est
//      mérité. On lit donc la même source que l'affichage, jamais une copie.
// ============================================================================

/**
 * L'origine publique (schéma + hôte), proxy TLS compris.
 *
 * Sans en-tête Host — une exécution en ligne de commande, un sitemap généré
 * hors requête — on ne devine pas : on renvoie une chaîne vide et l'appelant
 * n'émet rien, plutôt que de publier « http://localhost » à des moteurs.
 */
function seo_origin(): string {
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '') return '';
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    return ($https ? 'https://' : 'http://') . $host;
}

/**
 * L'adresse absolue d'un chemin de la boutique, dans une langue donnée.
 *
 * La langue par défaut n'emporte PAS de « ?lang=pl » : deux adresses pour la
 * même page, c'est du contenu dupliqué qu'il faut ensuite expliquer au moteur
 * à coups de canonique. Autant ne pas le créer.
 */
function seo_url(string $path, string $lang, string $defaut = 'pl', array $q = []): string {
    $o = seo_origin();
    if ($o === '') return '';
    $p = shop_base() . '/' . ltrim($path, '/');
    if ($p !== shop_base() . '/') $p = rtrim($p, '/');
    // Les paramètres qui FONT la page (?k=3 : un rayon) restent dans
    // l'adresse canonique ; tout le reste (utm_*, fbclid, gclid des
    // publicités) en sort — une campagne ne doit pas fabriquer de doublons.
    if ($lang !== $defaut) $q['lang'] = $lang;
    return $o . $p . ($q ? '?' . http_build_query($q) : '');
}

/**
 * Une description lisible par un moteur : du texte, sans balise ni retour à
 * la ligne, coupée à un mot vers 155 caractères — au-delà, Google tronque au
 * milieu d'un mot et la phrase perd son sens.
 */
function seo_desc(string $t, int $max = 158): string {
    $t = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], ' ', $t)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = trim((string) preg_replace('/\s+/u', ' ', $t));
    if (mb_strlen($t) <= $max) return $t;
    $c = mb_substr($t, 0, $max - 1);
    $sp = mb_strrpos($c, ' ');
    if ($sp !== false && $sp > $max * 0.6) $c = mb_substr($c, 0, $sp);
    return rtrim($c, " ,.;:–-") . '…';
}

/** Le chemin de la page en cours, sans la chaîne de requête. */
function seo_path(): string {
    $p = strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
    $base = shop_base();
    if ($base !== '' && str_starts_with((string) $p, $base)) $p = substr((string) $p, strlen($base));
    return '/' . ltrim((string) $p, '/');
}

/**
 * Les pages qui ne doivent jamais entrer dans un index.
 *
 * `zamowienie` porte le nom, l'adresse et le contenu d'une commande. Les deux
 * autres n'ont aucun sens hors session — et une caisse indexée envoie des
 * visiteurs sur un panier vide, ce qui se paie en taux de rebond.
 */
const SEO_PRIVE = ['koszyk', 'kasa', 'zamowienie', 'zaplac', 'newsletter'];

function seo_indexable(string $page): bool {
    return !in_array($page, SEO_PRIVE, true);
}

/**
 * Les balises de tête : robots, canonique, grappe de langues, partage social.
 *
 * @param string   $page   premier segment de route ('' = catalogue)
 * @param string[] $langs  langues PUBLIÉES, dans l'ordre d'affichage
 */
function seo_head(string $page, string $lang, array $langs, string $title,
                  string $desc, string $defaut = 'pl', string $image = '', array $o = []): void {
    // Une page d'erreur (404 d'un produit retiré, 503…) n'entre jamais dans
    // un index, quelle que soit la route : sinon « Produkt nie istnieje »
    // devient une page indexée, avec sa canonique.
    $code = (int) (http_response_code() ?: 200);
    $index = seo_indexable($page) && $code < 400 && empty($o['noindex']);
    $path  = seo_path();
    $q     = (array) ($o['q'] ?? []);
    $canon = seo_url($path, $lang, $defaut, $q);

    // 1. Les robots d'abord : c'est la ligne qui protège une commande.
    if (!$index) {
        // `noarchive` en plus : sans lui, un moteur peut servir une copie en
        // cache d'une page qu'on vient de retirer de l'index.
        echo '<meta name="robots" content="noindex, nofollow, noarchive">' . "\n";
        // Une page non indexée n'a pas besoin de canonique ni de grappe : les
        // émettre enverrait deux consignes contradictoires au même robot.
        return;
    }

    echo '<meta name="robots" content="index, follow, max-image-preview:large">' . "\n";
    if ($canon !== '') echo '<link rel="canonical" href="' . e($canon) . '">' . "\n";

    // 2. La grappe : absolue, complète, réciproque, avec x-default.
    if (seo_origin() !== '') {
        foreach ($langs as $l) {
            $href = seo_url($path, $l, $defaut, $q);
            if ($href !== '') {
                echo '<link rel="alternate" hreflang="' . e($l) . '" href="' . e($href) . '">' . "\n";
            }
        }
        // Où envoyer quelqu'un dont la langue n'est pas servie. Sans cette
        // ligne, la grappe est incomplète et Google la traite comme telle.
        $x = seo_url($path, $defaut, $defaut, $q);
        if ($x !== '') echo '<link rel="alternate" hreflang="x-default" href="' . e($x) . '">' . "\n";
    }

    // 3. Le partage social. Un lien collé dans un message sans vignette ni
    //    titre se clique deux fois moins — c'est du référencement au sens
    //    large, celui qui amène vraiment des gens.
    echo '<meta property="og:type" content="' . ($page === 'p' ? 'product' : 'website') . '">' . "\n";
    echo '<meta property="og:title" content="' . e($title) . '">' . "\n";
    if ($desc !== '')  echo '<meta property="og:description" content="' . e($desc) . '">' . "\n";
    if ($canon !== '') echo '<meta property="og:url" content="' . e($canon) . '">' . "\n";
    echo '<meta property="og:locale" content="' . e(seo_og_locale($lang)) . '">' . "\n";
    if (($o['site'] ?? '') !== '') echo '<meta property="og:site_name" content="' . e((string) $o['site']) . '">' . "\n";
    if ($image !== '') {
        echo '<meta property="og:image" content="' . e($image) . '">' . "\n";
        echo '<meta property="og:image:alt" content="' . e((string) ($o['alt'] ?? $title)) . '">' . "\n";
        echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
    } else {
        echo '<meta name="twitter:card" content="summary">' . "\n";
    }
    // Les balises produit que lisent Facebook, Instagram et Pinterest quand
    // un lien de fiche est partagé ou mis dans une publicité : le prix et la
    // disponibilité s'affichent sur la carte. Même source que le JSON-LD.
    if (!empty($o['produit'])) {
        foreach (['price:amount', 'price:currency', 'availability', 'condition', 'brand', 'retailer_item_id'] as $k) {
            $v = (string) ($o['produit'][$k] ?? '');
            if ($v !== '') echo '<meta property="product:' . $k . '" content="' . e($v) . '">' . "\n";
        }
    }
}

/** « pl » → « pl_PL ». Facebook et LinkedIn attendent la forme longue. */
function seo_og_locale(string $lang): string {
    $m = ['pl' => 'pl_PL', 'en' => 'en_GB', 'uk' => 'uk_UA', 'de' => 'de_DE',
          'fr' => 'fr_FR', 'nl' => 'nl_NL', 'cs' => 'cs_CZ', 'sk' => 'sk_SK', 'hu' => 'hu_HU'];
    return $m[$lang] ?? $lang;
}

/** Un bloc JSON-LD, échappé pour ne pas pouvoir refermer le <script>. */
function seo_jsonld(array $data): void {
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) return;
    // « </script> » dans une valeur fermerait la balise et le reste passerait
    // en HTML : la barre oblique est donc neutralisée.
    echo '<script type="application/ld+json">' . str_replace('</', '<\/', $json) . "</script>\n";
}

/**
 * La politique de retour, une seule fois écrite : la boutique (OnlineStore)
 * et chaque offre la portent. Le droit de retrait du consommateur : 14 jours,
 * par la poste, à ses frais — la règle légale, celle que décrit « Zwroty ».
 */
function seo_zwroty(string $lang, string $defaut = 'pl'): array {
    return array_filter([
        '@type' => 'MerchantReturnPolicy',
        'applicableCountry' => 'PL',
        'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
        'merchantReturnDays' => 14,
        'returnMethod' => 'https://schema.org/ReturnByMail',
        'returnFees' => 'https://schema.org/ReturnFeesCustomerResponsibility',
        'merchantReturnLink' => seo_url('/zwroty', $lang, $defaut),
    ], fn($v) => $v !== '');
}

/**
 * Qui vend, et le site. Émis une fois, sur la page d'accueil.
 *
 * OnlineStore (une Organization qui vend en ligne) : nom, logo, contact,
 * adresse, profils sociaux et politique de retour — ce que Google montre dans
 * le panneau de la marque et sous les fiches. WebSite : le nom du site que
 * Google affiche au-dessus de l'adresse dans les résultats.
 */
function seo_org(array $S, string $lang, string $defaut = 'pl'): void {
    $url = seo_url('/', $defaut, $defaut);
    if ($url === '') return;
    $nom = (string) ($S['brand'] ?? 'Szoko Shop');
    $d = [
        '@context' => 'https://schema.org',
        '@type'    => 'OnlineStore',
        '@id'      => $url . '#sklep',
        'name'     => $nom,
        'url'      => $url,
    ];
    // Le logo déposé dans Ustawienia, sinon celui du dépôt — le même que la page montre.
    $logo = function_exists('logo_src') && !str_starts_with(logo_src(), 'http') ? seo_origin() . logo_src()
          : (function_exists('logo_src') ? logo_src() : seo_origin() . shop_base() . '/assets/logo.png');
    if (seo_origin() !== '') $d['logo'] = $logo;
    if (($S['meta.desc'] ?? '') !== '') $d['description'] = seo_desc((string) $S['meta.desc'], 300);
    if (($S['seller.name'] ?? '') !== '' && stripos((string) $S['seller.name'], 'UZUPE') === false) $d['legalName'] = (string) $S['seller.name'];
    if (($S['footer.email'] ?? '') !== '') $d['email'] = (string) $S['footer.email'];
    if (($S['footer.phone'] ?? '') !== '') $d['telephone'] = (string) $S['footer.phone'];
    if (($S['seller.address'] ?? '') !== '' && stripos((string) $S['seller.address'], 'UZUPE') === false) {
        $d['address'] = ['@type' => 'PostalAddress', 'streetAddress' => (string) $S['seller.address'], 'addressCountry' => 'PL'];
    }
    if (isset($d['email']) || isset($d['telephone'])) {
        $d['contactPoint'] = array_filter(['@type' => 'ContactPoint', 'contactType' => 'customer service',
            'email' => $d['email'] ?? '', 'telephone' => $d['telephone'] ?? '', 'url' => seo_url('/kontakt', $lang, $defaut)], fn($v) => $v !== '');
    }
    $sameAs = function_exists('wsm_social_profils') ? array_values(array_filter(wsm_social_profils())) : [];
    if ($sameAs) $d['sameAs'] = $sameAs;
    $d['hasMerchantReturnPolicy'] = seo_zwroty($lang, $defaut);
    seo_jsonld($d);
    seo_jsonld([
        '@context' => 'https://schema.org',
        '@type' => 'WebSite',
        '@id' => $url . '#strona',
        'name' => $nom,
        'url' => $url,
        'inLanguage' => $lang,
        'publisher' => ['@id' => $url . '#sklep'],
    ]);
}

/**
 * Un rayon (?k=3) : une page de collection, la liste de ses produits et le
 * chemin « Sklep › Rayon ». C'est la page d'entrée que cherchent les
 * requêtes génériques (« wianki bawełniane »), comme les collections d'une
 * boutique de dropshipping — elle doit donc exister pour un moteur, avec
 * son titre, sa description et son adresse propres.
 */
function seo_kategoria(array $kat, array $produkty, string $lang, string $defaut = 'pl', array $S = []): void {
    $url = seo_url('/', $lang, $defaut, ['k' => (int) $kat['id']]);
    if ($url === '') return;
    $items = [];
    foreach (array_slice($produkty, 0, 30) as $i => $p) {
        if (($p['slug'] ?? '') === '') continue;
        $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'url' => seo_url('/p/' . $p['slug'], $lang, $defaut), 'name' => (string) ($p['name'] ?? '')];
    }
    seo_jsonld([
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        'name' => (string) $kat['name'],
        'url' => $url,
        'inLanguage' => $lang,
        'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => count($produkty), 'itemListElement' => $items],
    ]);
    seo_jsonld([
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => (string) ($S['nav.shop'] ?? 'Sklep'), 'item' => seo_url('/', $lang, $defaut)],
            ['@type' => 'ListItem', 'position' => 2, 'name' => (string) $kat['name'], 'item' => $url],
        ],
    ]);
}

/** Une page de contact : qui répond, et comment. */
function seo_kontakt(array $S, string $lang, string $defaut = 'pl'): void {
    $url = seo_url('/kontakt', $lang, $defaut);
    if ($url === '') return;
    seo_jsonld(array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'ContactPage',
        'name' => (string) ($S['contact.title'] ?? 'Kontakt'),
        'url' => $url,
        'about' => ['@id' => seo_url('/', $defaut, $defaut) . '#sklep'],
    ]));
}

/**
 * Un produit, avec son offre.
 *
 * LE PRIX VIENT DE LA MÊME SOURCE QUE L'AFFICHAGE. Un balisage qui annonce
 * 39 zł quand la page en montre 42 fait retirer les résultats enrichis du
 * site entier — et ce serait mérité. On ne recalcule rien ici.
 *
 * @param array $p produit tel que wsm_shop_product() le rend
 */
function seo_product(array $p, string $lang, string $defaut = 'pl', array $extra = []): void {
    $url = seo_url('/p/' . (string) ($p['slug'] ?? ''), $lang, $defaut);
    if ($url === '') return;

    $d = [
        '@context' => 'https://schema.org',
        '@type'    => 'Product',
        'name'     => (string) ($p['name'] ?? ''),
        'url'      => $url,
    ];
    if (($p['desc'] ?? '') !== '')  $d['description'] = seo_desc((string) $p['desc'], 5000);
    if (($p['category'] ?? '') !== '') $d['category'] = (string) $p['category'];
    if (($p['sku'] ?? '') !== '')   $d['sku'] = (string) $p['sku'];
    // gtin8 / gtin12 / gtin13 / gtin14 selon la longueur : un EAN-8 déclaré en
    // gtin13 est refusé par Google Merchant.
    if (($p['ean'] ?? '') !== '')   $d['gtin' . (in_array(strlen((string) $p['ean']), [8, 12, 13, 14], true) ? strlen((string) $p['ean']) : 13)] = (string) $p['ean'];
    if (!empty($p['brand']['name'])) {
        $d['brand'] = ['@type' => 'Brand', 'name' => (string) $p['brand']['name']];
    }
    if (($p['image'] ?? '') !== '') {
        $img = (string) $p['image'];
        if (!preg_match('#^https?://#i', $img)) $img = seo_origin() . shop_base() . '/' . ltrim($img, '/');
        $d['image'] = $img;
        // Avec une galerie : la liste, la photo principale en tête (Google la prend en premier).
        if (!empty($p['galeria'])) {
            $d['image'] = [$img];
            foreach ((array) $p['galeria'] as $g) $d['image'][] = seo_origin() . shop_base() . '/' . ltrim((string) $g, '/');
        }
    }

    // L'offre. `price` est en złoty avec deux décimales et un POINT : c'est
    // le format attendu, une virgule fait rejeter le bloc entier.
    $gr = (int) ($p['price'] ?? 0);
    if ($gr > 0) {
        $stock = (int) ($p['stock'] ?? 0);
        $d['offers'] = [
            '@type'         => 'Offer',
            'url'           => $url,
            'price'         => number_format($gr / 100, 2, '.', ''),
            'priceCurrency' => 'PLN',
            // SANS STOCK, LE PRODUIT SE COMMANDE QUAND MÊME (shop.php : « le
            // stock ne bloque plus la vente », la fiche dit « Na zamówienie ») :
            // c'est une commande différée, pas une rupture. « OutOfStock » ici
            // faisait afficher « Niedostępny » par Google sur un produit qu'on
            // vend — et le retirait des annonces Shopping.
            'availability'  => seo_dostepnosc($stock),
            // Sans cette ligne, Google marque l'offre comme incomplète.
            'itemCondition' => 'https://schema.org/NewCondition',
            // Recommandé par Google (sinon un avertissement par fiche dans la
            // Search Console) : le prix vaut jusqu'à la fin de l'an prochain.
            'priceValidUntil' => (date('Y') + 1) . '-12-31',
        ];
        if (!empty($extra['sklep'])) $d['offers']['seller'] = ['@type' => 'Organization', 'name' => (string) $extra['sklep']];
        // LA LIVRAISON ET LE RETOUR, que Google affiche sous le prix
        // (« Dostawa 12,99 zł · Zwrot 14 dni »). Le tarif est celui du
        // transporteur le moins cher de la caisse — le même que le flux
        // Merchant (reklama.php) ; gratuit au-delà du seuil réglé.
        $ship = $extra['ship'] ?? null;
        if (is_array($ship)) {
            $tarif = ((int) $ship['free_from'] > 0 && $gr >= (int) $ship['free_from']) ? 0 : (int) $ship['price'];
            $d['offers']['shippingDetails'] = [
                '@type' => 'OfferShippingDetails',
                'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => number_format($tarif / 100, 2, '.', ''), 'currency' => 'PLN'],
                'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'PL'],
                'deliveryTime' => [
                    '@type' => 'ShippingDeliveryTime',
                    'handlingTime' => ['@type' => 'QuantitativeValue', 'minValue' => 0, 'maxValue' => max(1, (int) ($extra['handling'] ?? 1)), 'unitCode' => 'DAY'],
                    'transitTime'  => ['@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 3, 'unitCode' => 'DAY'],
                ],
            ];
        }
        $d['offers']['hasMerchantReturnPolicy'] = seo_zwroty($lang, $defaut);
    }
    seo_jsonld($d);
}

/** La disponibilité schema.org d'un stock affiché : en stock, sinon commande différée. */
function seo_dostepnosc(int $stock): string {
    return $stock > 0 ? 'https://schema.org/InStock' : 'https://schema.org/BackOrder';
}

/**
 * Le sitemap : toutes les pages indexables, dans toutes les langues publiées.
 *
 * Chaque URL porte la grappe complète de ses traductions (xhtml:link). C'est
 * la forme que Google demande pour un site multilingue, et elle évite d'avoir
 * à recouper les hreflang page par page.
 *
 * @param array $urls  [['path'=>…, 'lastmod'=>…|null, 'priority'=>…|null], …]
 */
function seo_sitemap(array $urls, array $langs, string $defaut = 'pl'): string {
    $o = seo_origin();
    if ($o === '') return '';
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
       . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'
       . ' xmlns:xhtml="http://www.w3.org/1999/xhtml"'
       . ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

    foreach ($urls as $u) {
        $path = (string) ($u['path'] ?? '/');
        $q = (array) ($u['q'] ?? []);
        foreach ($langs as $l) {
            $loc = seo_url($path, $l, $defaut, $q);
            if ($loc === '') continue;
            $x .= "  <url>\n    <loc>" . e($loc) . "</loc>\n";
            foreach ($langs as $alt) {
                $h = seo_url($path, $alt, $defaut, $q);
                if ($h !== '') {
                    $x .= '    <xhtml:link rel="alternate" hreflang="' . e($alt)
                        . '" href="' . e($h) . "\"/>\n";
                }
            }
            $xd = seo_url($path, $defaut, $defaut, $q);
            if ($xd !== '') {
                $x .= '    <xhtml:link rel="alternate" hreflang="x-default" href="' . e($xd) . "\"/>\n";
            }
            if (!empty($u['lastmod']))  $x .= '    <lastmod>' . e(substr((string) $u['lastmod'], 0, 10)) . "</lastmod>\n";
            if (!empty($u['priority'])) $x .= '    <priority>' . e((string) $u['priority']) . "</priority>\n";
            // Les photos du produit : Google Images est la première vitrine
            // d'une boutique en ligne, et il les découvre plus vite ici.
            foreach (array_slice((array) ($u['images'] ?? []), 0, 10) as $img) {
                $src = preg_match('#^https?://#i', (string) $img) ? (string) $img : $o . shop_base() . '/' . ltrim((string) $img, '/');
                $x .= '    <image:image><image:loc>' . e($src) . "</image:loc></image:image>\n";
            }
            $x .= "  </url>\n";
        }
    }
    return $x . "</urlset>\n";
}

/**
 * robots.txt.
 *
 * On interdit explicitement les chemins personnels. Le `noindex` de la page
 * suffirait en théorie — mais il faut avoir chargé la page pour le lire, et
 * un robot mal élevé ne la charge pas pour rien.
 */
function seo_robots_txt(): string {
    $base = shop_base();
    $o = seo_origin();
    $t  = "User-agent: *\n";
    foreach (SEO_PRIVE as $p) $t .= "Disallow: $base/$p\n";
    $t .= "Allow: /\n\n";
    if ($o !== '') $t .= "Sitemap: " . $o . $base . "/sitemap.xml\n";
    return $t;
}
