<?php
declare(strict_types=1);
/**
 * katalog.php, LE CATALOGUE DE DÉPART D'UNE BOUTIQUE, depuis un fichier.
 *
 * Chaque boutique a sa base, et donc son catalogue. Celui de Szoko vient du
 * jeu de démonstration (seed.php) ; une boutique neuve part d'un fichier
 * qu'on relit, qu'on corrige et qu'on versionne : webshops/<slug>/katalog/katalog.json.
 *
 *     php migrate.php --import-katalog ../../../webshops/mycobot/katalog/katalog.json
 *
 * CE QU'IL POSE : les catégories et leurs sous-catégories, les modes de
 * livraison propres à la boutique (« bez wysyłki » pour les formations et
 * les licences), les produits, et leurs textes dans chaque langue.
 *
 * ON PEUT LE REJOUER. Tout s'aligne sur une clé stable : le NOM pour une
 * catégorie, l'IDENTIFIANT pour un produit et un mode de livraison, (langue,
 * clé) pour un texte. Rejouer le fichier met à jour, ne duplique rien.
 *
 * IL N'ÉCRASE PAS LE TRAVAIL DE LA CONSOLE SUR LA VITRINE. Une photo déposée
 * depuis la console (image_url) et un produit retiré de la vente à la main
 * restent ce qu'ils sont : le fichier pose un point de départ, la console
 * fait foi ensuite. Les prix, eux, suivent le fichier, c'est lui qu'on
 * corrige quand un tarif est revu avant l'ouverture. Le stock (« stan »),
 * non : il n'est posé qu'à la création du produit, les ventes et le magasin
 * le tiennent ensuite. Les photos en plus (« galeria ») suivent la règle de
 * la photo : posées tant que le produit n'en a pas. Pour REMPLACER les photos
 * d'un produit déjà en ligne : « zdjecia_wersja » + 1 dans le fichier.
 * « aktywny »: false retire un produit de la vente, true l'y remet.
 * « scalone_z »: ["ancien-id", …] FUSIONNE des doublons dans ce produit : chaque
 * ancien est retiré de la vente et son stock passe sur celui-ci (une
 * « Korekta » de chaque côté dans Magazyn). Rejouer ne recompte rien : une
 * fois passé, l'ancien est à zéro.
 *
 * TOUT OU RIEN. Une transaction : un fichier à moitié importé laisserait des
 * produits rangés dans des catégories qui n'existent pas encore.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/commerce.php';   // wsm_categorie_assure()
require_once __DIR__ . '/shop.php';       // WSM_RODZAJE, wsm_slugify()
require_once __DIR__ . '/media.php';      // wsm_media_dir(), wsm_media_url()
require_once __DIR__ . '/stock.php';      // wsm_stock_apply() : la fusion des doublons laisse une trace

/**
 * Une image du fichier de catalogue, DÉCODÉE puis RÉ-ENCODÉE en WebP dans
 * media/, sous un nom tiré au sort, la même règle que l'envoi depuis la
 * console (media.php) : ce qui atterrit dans media/ est une image que nous
 * avons fabriquée, pas un fichier recopié.
 *
 * @return string l'adresse « media/… », ou '' si ce n'est pas une image lisible
 */
function wsm_katalog_image(string $fichier): string {
    $info = @getimagesize($fichier);
    $lecteurs = wsm_media_readers();
    if (!$info || !isset($lecteurs[(int) $info[2]])) return '';
    $src = @$lecteurs[(int) $info[2]]($fichier);
    if (!$src) return '';
    // La transparence d'une icône PNG survit au passage en WebP.
    imagealphablending($src, false);
    imagesavealpha($src, true);
    $dir = wsm_media_dir();
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $nom = bin2hex(random_bytes(12)) . '.webp';
    $ok = @imagewebp($src, "$dir/$nom", 82);
    imagedestroy($src);
    return $ok ? wsm_media_url($nom) : '';
}

/** Les champs du vendeur que le catalogue peut poser sur les factures (Integracje → Faktura). */
const WSM_KATALOG_FAKTURA = ['seller_name', 'seller_nip', 'seller_address', 'place'];

/** Un NIP polonais : 10 chiffres, le dernier = somme pondérée mod 11. */
function wsm_katalog_nip_ok(string $nip): bool {
    $d = preg_replace('/\D/', '', $nip) ?? '';
    if (strlen($d) !== 10) return false;
    $s = 0;
    foreach ([6, 5, 7, 2, 3, 4, 5, 6, 7] as $i => $w) $s += $w * (int) $d[$i];
    return $s % 11 === (int) $d[9];
}

/**
 * Contrôle le fichier AVANT d'écrire quoi que ce soit.
 *
 * @return string[] les problèmes, en polonais (ils s'affichent tels quels)
 */
/** Le chemin du fichier des agents : dans le dossier du catalogue, ou dans « ../agenci/ » à côté, jamais ailleurs. */
function wsm_katalog_agenci_rel(string $rel): bool {
    if (str_starts_with($rel, '../agenci/')) $rel = substr($rel, 10);
    return $rel !== '' && !str_contains($rel, '..') && !str_starts_with($rel, '/');
}

function wsm_katalog_check(array $k, string $base = ''): array {
    $e = [];
    $img = function (string $rel, string $ou) use ($base, &$e): void {
        if ($rel === '') return;
        $f = $base . '/' . $rel;
        if (str_contains($rel, '..') || !is_file($f) || !@getimagesize($f)) $e[] = "$ou: obraz „{$rel}” nie istnieje albo nie jest obrazem";
    };
    foreach ((array) ($k['slajdy'] ?? []) as $i => $sl) $img((string) ($sl['zdjecie'] ?? ''), "slajd #$i");
    // « agenci » : les définitions des agents IA (boutique Trooper), un fichier JSON à côté.
    if (isset($k['agenci'])) {
        $rel = (string) $k['agenci'];
        $f = $base . '/' . $rel;
        $d = wsm_katalog_agenci_rel($rel) && is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        if (!is_array($d) || empty($d['agents']) || !is_array($d['agents'])) $e[] = "agenci: plik „{$rel}” nie istnieje albo nie zawiera agentów";
        else foreach ($d['agents'] as $i => $ag) {
            if (empty($ag['kod']) || empty($ag['produit']) || trim((string) ($ag['instructions'] ?? '')) === '') $e[] = "agenci #$i: kod, produit i instructions są wymagane";
        }
    }
    foreach (array_values((array) ($k['ikony_obietnic'] ?? [])) as $i => $rel) $img((string) $rel, 'ikona obietnicy ' . ($i + 1));
    // Le vendeur sur les factures (« faktura ») : un NIP faux partirait sur chaque document.
    foreach ((array) ($k['faktura'] ?? []) as $cle => $v) {
        if (!in_array($cle, WSM_KATALOG_FAKTURA, true)) { $e[] = "faktura: nieznane pole „{$cle}”"; continue; }
        if (trim((string) $v) === '' || mb_strlen((string) $v) > 200) $e[] = "faktura.$cle: 1–200 znaków";
        if ($cle === 'seller_nip' && !wsm_katalog_nip_ok((string) $v)) $e[] = 'faktura.seller_nip: nieprawidłowy NIP (10 cyfr, cyfra kontrolna)';
    }
    if (isset($k['strona_glowna']) && !preg_match('#^https://[a-z0-9.-]+\.[a-z]{2,}(/\S*)?$#i', (string) $k['strona_glowna'])) {
        $e[] = 'strona_glowna: adres https://… strony marki';
    }
    $noms = [];
    foreach ((array) ($k['kategorie'] ?? []) as $i => $c) {
        $n = trim((string) ($c['nazwa'] ?? ''));
        if ($n === '' || mb_strlen($n) > 80) $e[] = "kategoria #$i: nazwa 1–80 znaków";
        $noms[mb_strtolower($n)] = true;
        foreach ((array) ($c['pod'] ?? []) as $j => $p) {
            $pn = trim((string) ($p['nazwa'] ?? ''));
            if ($pn === '' || mb_strlen($pn) > 80) $e[] = "podkategoria $n #$j: nazwa 1–80 znaków";
            if (isset($noms[mb_strtolower($pn)])) $e[] = "kategoria „{$pn}” występuje dwa razy (nazwy są unikalne)";
            $noms[mb_strtolower($pn)] = true;
        }
    }
    foreach ((array) ($k['dostawa'] ?? []) as $i => $d) {
        if (!preg_match('/^[a-z0-9_]{2,40}$/', (string) ($d['id'] ?? ''))) $e[] = "dostawa #$i: id [a-z0-9_]";
        if (!in_array((string) ($d['kind'] ?? 'adres'), ['punkt', 'adres', 'brak', 'odbior'], true)) $e[] = "dostawa #$i: kind punkt | adres | brak | odbior";
    }
    $ids = []; $scalone = [];
    foreach ((array) ($k['produkty'] ?? []) as $i => $p) {
        $id = (string) ($p['id'] ?? '');
        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,59}$/', $id)) $e[] = "produkt #$i: id [a-z0-9-]";
        if (isset($ids[$id])) $e[] = "produkt $id: id występuje dwa razy";
        $ids[$id] = true;
        if (!isset($noms[mb_strtolower(trim((string) ($p['kategoria'] ?? '')))])) $e[] = "produkt $id: nieznana kategoria „" . ($p['kategoria'] ?? '') . '”';
        if (!isset(WSM_RODZAJE[(string) ($p['rodzaj'] ?? 'towar')])) $e[] = "produkt $id: rodzaj " . implode(' | ', array_keys(WSM_RODZAJE));
        if (!is_numeric($p['cena'] ?? null) || (float) $p['cena'] <= 0) $e[] = "produkt $id: cena > 0";
        if (!in_array((float) ($p['vat'] ?? 0.23), [0.0, 0.05, 0.08, 0.23], true)) $e[] = "produkt $id: VAT 0 / 0.05 / 0.08 / 0.23";
        if (($p['rodzaj'] ?? 'towar') === 'towar' && (int) ($p['waga_g'] ?? 0) <= 0) $e[] = "produkt $id: towar musi mieć wagę (waga_g), bez niej przewoźnik go nie wyceni";
        if (trim((string) ($p['teksty']['pl']['name'] ?? $p['nazwa'] ?? '')) === '') $e[] = "produkt $id: brak nazwy";
        $img((string) ($p['zdjecie'] ?? ''), "produkt $id");
        if (isset($p['wideo'])) {
            if (!is_array($p['wideo'])) $e[] = "produkt $id: wideo = lista linków";
            else foreach ($p['wideo'] as $w) if (wsm_wideo_norm((string) $w) === '') $e[] = "produkt $id: wideo, nie rozpoznano „" . mb_substr((string) $w, 0, 60) . "” (YouTube albo Vimeo)";
        }
        $gal = $p['galeria'] ?? [];
        if (!is_array($gal) || !array_is_list($gal)) $e[] = "produkt $id: galeria = lista zdjęć";
        elseif (count($gal) > WSM_GALERIA_MAX) $e[] = "produkt $id: galeria, maks. " . WSM_GALERIA_MAX . ' zdjęć';
        else foreach ($gal as $j => $rel) $img((string) $rel, "produkt $id, galeria #" . ($j + 1));
        if (isset($p['zdjecia_wersja']) && (!is_int($p['zdjecia_wersja']) || $p['zdjecia_wersja'] < 1)) $e[] = "produkt $id: zdjecia_wersja = liczba ≥ 1";
        if (array_key_exists('aktywny', $p) && !is_bool($p['aktywny'])) $e[] = "produkt $id: aktywny = true | false";
        if (array_key_exists('ukryty', $p) && !is_bool($p['ukryty'])) $e[] = "produkt $id: ukryty = true | false";
        if (isset($p['scalone_z'])) {
            if (!is_array($p['scalone_z']) || !array_is_list($p['scalone_z'])) $e[] = "produkt $id: scalone_z = lista id";
            else foreach ($p['scalone_z'] as $stary) {
                if ((string) $stary === $id) $e[] = "produkt $id: scalone_z, produkt nie scala się sam ze sobą";
                $scalone[(string) $stary][] = $id;
            }
        }
    }
    // Un ancien produit fusionné : il existe dans le fichier, il est retiré de
    // la vente, et il ne part que dans UN produit (sinon son stock compterait deux fois).
    foreach ($scalone as $stary => $dokad) {
        if (!isset($ids[$stary])) $e[] = "scalone_z: nieznany produkt „{$stary}”";
        if (count($dokad) > 1) $e[] = "scalone_z: „{$stary}” scalony w " . implode(' i ', $dokad) . ', tylko w jeden produkt';
        foreach ((array) $k['produkty'] as $p) {
            if ((string) ($p['id'] ?? '') === $stary && ($p['aktywny'] ?? null) !== false) $e[] = "scalone_z: „{$stary}” musi mieć aktywny: false";
        }
    }
    return $e;
}

/** Un texte de la vitrine, posé ou remplacé. */
function wsm_katalog_texte(PDO $pdo, string $lang, string $k, string $v): void {
    $pdo->prepare("DELETE FROM wsm_shop_i18n WHERE lang = ? AND k = ?")->execute([$lang, $k]);
    $pdo->prepare("INSERT INTO wsm_shop_i18n (lang, k, v) VALUES (?,?,?)")->execute([$lang, $k, $v]);
}

/**
 * Importe le catalogue. Refuse en bloc si le contrôle trouve quoi que ce soit.
 *
 * @return array{ok:bool, erreurs:string[], kategorie:int, produkty:int, dostawa:int, teksty:int}
 */
function wsm_katalog_import(PDO $pdo, array $k, string $base = ''): array {
    $bilan = ['ok' => false, 'erreurs' => wsm_katalog_check($k, $base), 'kategorie' => 0, 'produkty' => 0, 'dostawa' => 0,
              'teksty' => 0, 'zdjecia' => 0, 'slajdy' => 0];
    if ($bilan['erreurs']) return $bilan;
    $bilan['scalone'] = [];
    // Le journal du magasin, AVANT la transaction : sous MySQL, créer une table
    // valide la transaction en cours.
    wsm_ensure_stock($pdo);

    $pdo->beginTransaction();
    try {
        // ---- Catégories, puis leurs sous-catégories ---------------------------
        $catId = [];
        $ordre = 0;
        $pose = function (string $nom, int $parent) use ($pdo, &$catId, &$ordre, &$bilan): void {
            [$id, ] = wsm_categorie_assure($pdo, $nom);
            if ($id <= 0) throw new RuntimeException("kategoria „{$nom}” nie dała się zapisać");
            $pdo->prepare("UPDATE wsm_categories SET parent_id = ?, sort_order = ?, active = 1 WHERE id = ?")
                ->execute([$parent, ++$ordre, $id]);
            $catId[mb_strtolower($nom)] = $id;
            $bilan['kategorie']++;
        };
        // « teksty » d'un rayon : son nom dans les autres langues ({"en": "Wreaths", "de": "Kränze"}),
        // rangé sous category.<id>.name ; sans lui, le rayon garde son nom polonais.
        $nomsRayon = function (array $c) use ($pdo, &$catId, &$bilan): void {
            $id = $catId[mb_strtolower(trim((string) $c['nazwa']))] ?? 0;
            foreach ((array) ($c['teksty'] ?? []) as $lang => $v) {
                $v = trim((string) (is_array($v) ? ($v['name'] ?? '') : $v));
                if ($id > 0 && $v !== '' && $lang !== 'pl') { wsm_katalog_texte($pdo, (string) $lang, "category.$id.name", $v); $bilan['teksty']++; }
            }
        };
        foreach ((array) ($k['kategorie'] ?? []) as $c) {
            $nom = trim((string) $c['nazwa']);
            $pose($nom, 0);
            $nomsRayon($c);
            foreach ((array) ($c['pod'] ?? []) as $p) { $pose(trim((string) $p['nazwa']), $catId[mb_strtolower($nom)]); $nomsRayon($p); }
        }

        // ---- Rayons retirés ---------------------------------------------------
        // « kategorie_wylacz » : les rayons d'une version précédente du fichier
        // (renommés, fondus dans un autre). Éteints, jamais effacés ; un rayon
        // que ce même fichier pose reste allumé.
        foreach ((array) ($k['kategorie_wylacz'] ?? []) as $nomOff) {
            $nomOff = mb_strtolower(trim((string) $nomOff));
            if ($nomOff === '' || isset($catId[$nomOff])) continue;
            foreach ($pdo->query("SELECT id, name FROM wsm_categories WHERE active = 1")->fetchAll() as $r) {
                if (mb_strtolower(trim((string) $r['name'])) === $nomOff) {
                    $pdo->prepare("UPDATE wsm_categories SET active = 0 WHERE id = ?")->execute([(int) $r['id']]);
                }
            }
        }

        // ---- Modes de livraison propres à la boutique ------------------------
        foreach ((array) ($k['dostawa'] ?? []) as $i => $d) {
            $id = (string) $d['id'];
            $vals = [(string) ($d['carrier'] ?? ''), (string) ($d['kind'] ?? 'adres'), (int) ($d['kolejnosc'] ?? (100 + $i)),
                     (int) round(((float) ($d['cena_netto'] ?? 0)) * 100), (float) ($d['vat'] ?? 0.23),
                     (string) ($d['kraje'] ?? '*'), (int) ($d['min_waga_g'] ?? 0), (int) ($d['max_waga_g'] ?? 0)];
            $ex = $pdo->prepare("SELECT 1 FROM wsm_shipping_methods WHERE id = ?");
            $ex->execute([$id]);
            if ($ex->fetchColumn()) {
                $pdo->prepare("UPDATE wsm_shipping_methods SET carrier = ?, kind = ?, sort_order = ?, price_net = ?, vat_rate = ?,
                                      countries = ?, min_weight_g = ?, max_weight_g = ?, active = 1 WHERE id = ?")->execute([...$vals, $id]);
            } else {
                $pdo->prepare("INSERT INTO wsm_shipping_methods (carrier, kind, sort_order, price_net, vat_rate, countries, min_weight_g, max_weight_g, active, id)
                               VALUES (?,?,?,?,?,?,?,?,1,?)")->execute([...$vals, $id]);
            }
            foreach ((array) ($d['teksty'] ?? []) as $lang => $t) {
                foreach (['label', 'note'] as $champ) {
                    if (isset($t[$champ])) { wsm_katalog_texte($pdo, (string) $lang, "ship.$id.$champ", (string) $t[$champ]); $bilan['teksty']++; }
                }
            }
            $bilan['dostawa']++;
        }
        // « dostawa_tylko » : la boutique ne livre QUE par ses propres modes (Ola
        // flora : odbiór w pracowni, dowóz). Les transporteurs posés d'office
        // (InPost, DPD…) sont éteints, jamais effacés : la console les rallume.
        if (!empty($k['dostawa_tylko']) && !empty($k['dostawa'])) {
            $garde = array_map(fn($d) => (string) $d['id'], (array) $k['dostawa']);
            $in = implode(',', array_fill(0, count($garde), '?'));
            $pdo->prepare("UPDATE wsm_shipping_methods SET active = 0 WHERE id NOT IN ($in)")->execute($garde);
        }

        // ---- Produits -----------------------------------------------------------
        $aEffacer = [];   // photos remplacées : effacées APRÈS le commit (un rollback les garde valides)
        $teinte = ['towar' => ['--brand-500', '--brand-800'], 'usluga' => ['--accent-600', '--brand-900'],
                   'subskrypcja' => ['--brand-700', '--accent-500']];
        foreach ((array) ($k['produkty'] ?? []) as $i => $p) {
            $id = (string) $p['id'];
            $rodzaj = (string) ($p['rodzaj'] ?? 'towar');
            $nom = trim((string) ($p['teksty']['pl']['name'] ?? $p['nazwa']));
            $slug = (string) ($p['slug'] ?? '') !== '' ? (string) $p['slug'] : wsm_slugify($nom);
            [$from, $to] = $teinte[$rodzaj];
            $commun = [
                'category_id' => $catId[mb_strtolower(trim((string) $p['kategoria']))],
                'nom' => $nom, 'slug' => $slug, 'rodzaj' => $rodzaj,
                'prix' => round((float) $p['cena'], 2), 'vat_rate' => (float) ($p['vat'] ?? 0.23),
                'weight_g' => $rodzaj === 'towar' ? (int) $p['waga_g'] : 0,
                'stock' => (int) ($p['stan'] ?? 0), 'sku' => (string) ($p['sku'] ?? ''),
                'unit_label' => (string) ($p['jednostka'] ?? ''), 'badge' => (string) ($p['badge'] ?? ''),
                'sort_order' => (int) ($p['kolejnosc'] ?? ($i + 1)),
            ];
            $ex = $pdo->prepare("SELECT 1 FROM wsm_products WHERE id = ?");
            $ex->execute([$id]);
            if ($ex->fetchColumn()) {
                // LE STOCK D'UN PRODUIT DÉJÀ LÀ NE SUIT PAS LE FICHIER. Les ventes
                // le font baisser, le magasin le corrige (avec une trace) : un
                // second import pour ajouter UN produit remettait tous les
                // autres au chiffre du fichier, des pièces déjà vendues
                // redevenaient disponibles. « stan » ne pose que le stock de départ.
                $maj = $commun;
                unset($maj['stock']);
                $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($maj)));
                $pdo->prepare("UPDATE wsm_products SET $set WHERE id = ?")->execute([...array_values($maj), $id]);
            } else {
                $cols = array_merge(['id', 'statut', 'active', 'shop_visible', 'swatch_from', 'swatch_to'], array_keys($commun));
                $vals = array_merge([$id, 'Opublikowany', 1, 1, $from, $to], array_values($commun));
                $pdo->prepare("INSERT INTO wsm_products (" . implode(', ', $cols) . ") VALUES ("
                              . implode(',', array_fill(0, count($cols), '?')) . ")")->execute($vals);
            }
            // La photo et la galerie : posées seulement si le produit n'en a pas,
            // celles déposées depuis la console ne se font pas écraser par un import.
            // SAUF « zdjecia_wersja » plus haut que celle déjà appliquée : c'est la
            // demande explicite de remplacer les photos par celles du fichier (Ola
            // flora, 28/11/2026 : « zamień zdjęcie główne » sur un produit déjà en
            // ligne, rejouer le fichier n'y changeait rien). Les anciennes photos
            // quittent media/ une fois l'import validé.
            $act = $pdo->prepare("SELECT image_url, galeria, zdjecia_wersja FROM wsm_products WHERE id = ?");
            $act->execute([$id]);
            $etat = $act->fetch() ?: [];
            $wersja = max(1, (int) ($p['zdjecia_wersja'] ?? 1));
            $odswiez = $wersja > max(1, (int) ($etat['zdjecia_wersja'] ?? 1));
            $imgAvant = (string) ($etat['image_url'] ?? '');
            if (($p['zdjecie'] ?? '') !== '' && ($odswiez || $imgAvant === '')) {
                $url = wsm_katalog_image($base . '/' . $p['zdjecie']);
                if ($url !== '') {
                    $pdo->prepare("UPDATE wsm_products SET image_url = ? WHERE id = ?")->execute([$url, $id]);
                    $bilan['zdjecia']++;
                    if ($imgAvant !== '') $aEffacer[] = $imgAvant;
                }
            }
            $galAvant = wsm_galeria_decode((string) ($etat['galeria'] ?? ''));
            if ($odswiez || (!empty($p['galeria']) && !$galAvant)) {
                $urls = [];
                foreach ((array) ($p['galeria'] ?? []) as $rel) {
                    if ((string) $rel === '') continue;
                    $url = wsm_katalog_image($base . '/' . $rel);
                    if ($url !== '') { $urls[] = $url; $bilan['zdjecia']++; }
                }
                $pdo->prepare("UPDATE wsm_products SET galeria = ? WHERE id = ?")->execute([wsm_galeria_encode($urls), $id]);
                foreach ($galAvant as $g) $aEffacer[] = $g;
            }
            // « wideo » : les liens YouTube / Vimeo de la fiche (shop.php : wsm_wideo_norm).
            // Absent = on ne touche pas à ce que la console a posé.
            if (array_key_exists('wideo', $p)) {
                $pdo->prepare("UPDATE wsm_products SET wideo = ? WHERE id = ?")->execute([wsm_wideo_encode((array) $p['wideo']), $id]);
            }
            if ($odswiez) $pdo->prepare("UPDATE wsm_products SET zdjecia_wersja = ? WHERE id = ?")->execute([$wersja, $id]);
            // « aktywny » : false = retiré de la vente (comme « Wyłącz » dans Produkty,
            // ni effacé, ni oublié : commandes et factures le nomment toujours) ; true =
            // remis en vente. Absent : la console fait foi (Ola flora, 28/11/2026 :
            // « à part les trois wianki, tous les autres produits inactifs »).
            if (array_key_exists('aktywny', $p)) {
                $on = $p['aktywny'] ? 1 : 0;
                $pdo->prepare("UPDATE wsm_products SET active = ?, shop_visible = ? WHERE id = ?")->execute([$on, $on, $id]);
            }
            // « ukryty » : le produit se commande (une commande de la boutique,
            // créée par le code) mais n'apparaît dans aucun rayon ni vitrine.
            // Ex. la recharge Trooper, commandée depuis l'espace client.
            if (!empty($p['ukryty'])) {
                $pdo->prepare("UPDATE wsm_products SET shop_visible = 0 WHERE id = ?")->execute([$id]);
            }
            foreach ((array) ($p['teksty'] ?? []) as $lang => $t) {
                foreach (['name', 'subtitle', 'desc'] as $champ) {
                    if (isset($t[$champ]) && trim((string) $t[$champ]) !== '') {
                        wsm_katalog_texte($pdo, (string) $lang, "product.$id.$champ", (string) $t[$champ]);
                        $bilan['teksty']++;
                    }
                }
            }
            $bilan['produkty']++;
        }
        // ---- Doublons fusionnés (« scalone_z ») ---------------------------------
        // PDG, 02/12/2026 : « fusionne les doublons ». L'ancien produit reste en
        // base (commandes et factures le nomment) mais hors vente ; ce qu'il a en
        // stock, le chiffre de la base, pas celui du fichier : des pièces ont pu
        // se vendre, passe sur le produit qui reste. Deux mouvements « Korekta »,
        // un de chaque côté : Magazyn montre d'où vient le stock.
        foreach ((array) ($k['produkty'] ?? []) as $p) {
            $id = (string) $p['id'];
            foreach ((array) ($p['scalone_z'] ?? []) as $stary) {
                $stary = (string) $stary;
                $st = $pdo->prepare("SELECT stock FROM wsm_products WHERE id = ?");
                $st->execute([$stary]);
                $ile = (int) $st->fetchColumn();
                $pdo->prepare("UPDATE wsm_products SET active = 0, shop_visible = 0 WHERE id = ?")->execute([$stary]);
                if ($ile <= 0) continue;
                $o = ['reason' => 'Scalenie duplikatów', 'actor' => 'katalog'];
                wsm_stock_apply($pdo, $stary, -$ile, 'korekta', $o + ['note' => 'Stan przeniesiony do ' . strtoupper($id)]);
                wsm_stock_apply($pdo, $id, $ile, 'korekta', $o + ['note' => 'Stan przejęty z ' . strtoupper($stary)]);
                $bilan['scalone'][] = "$stary → $id: $ile szt.";
            }
        }

        // ---- Textes de la vitrine (nom, accroches, promesses) ------------------
        foreach ((array) ($k['teksty'] ?? []) as $lang => $t) {
            foreach ((array) $t as $cle => $v) { wsm_katalog_texte($pdo, (string) $lang, (string) $cle, (string) $v); $bilan['teksty']++; }
        }

        // ---- Vente au poids : les paliers de remise au kilo ---------------------
        // Une boutique de cobots ne vend pas au kilo : « rabaty_wagowe: false »
        // éteint les paliers (hérités d'un jeu de démonstration), et avec eux
        // le prix au kilo et les cartes « 3,3 kg / rabat 5 % » de la fiche.
        if (array_key_exists('rabaty_wagowe', $k) && $k['rabaty_wagowe'] === false) {
            $pdo->exec("UPDATE wsm_discount_tiers SET active = 0");
            wsm_sprzedaz_na_wage(true);
        }

        // ---- Les icônes des trois promesses (comme Integracje → Sklep) ---------
        // Posées seulement là où la console n'en a pas déjà déposé une.
        foreach (array_values((array) ($k['ikony_obietnic'] ?? [])) as $i => $rel) {
            $cle = 'promise_icon_' . ($i + 1);
            $act = $pdo->prepare("SELECT val FROM wsm_settings WHERE cle = ?");
            $act->execute([$cle]);
            if (trim((string) $act->fetchColumn()) !== '') continue;
            $url = wsm_katalog_image($base . '/' . $rel);
            if ($url === '') continue;
            $pdo->prepare("DELETE FROM wsm_settings WHERE cle = ?")->execute([$cle]);
            $pdo->prepare("INSERT INTO wsm_settings (cle, val, secret, updated_at, updated_by) VALUES (?,?,0,?,'katalog')")
                ->execute([$cle, $url, date('Y-m-d H:i:s')]);
            $bilan['zdjecia']++;
        }

        // ---- Le vendeur sur les factures (Integracje → Faktura) ----------------
        // Sans réglage, la configuration retombe sur la société de Szoko : une
        // boutique neuve facturerait sous un autre NIP. Le fichier fait foi tant
        // que personne n'a modifié la valeur dans la console (updated_by =
        // 'katalog'), corriger un NIP dans le fichier doit corriger les factures
        // (Ola flora, 28/11/2026 : premier NIP celui d'une homonyme).
        foreach ((array) ($k['faktura'] ?? []) as $cle => $v) {
            $cle = 'invoice.' . $cle;
            $act = $pdo->prepare("SELECT val, updated_by FROM wsm_settings WHERE cle = ?");
            $act->execute([$cle]);
            $r = $act->fetch() ?: ['val' => '', 'updated_by' => ''];
            if (trim((string) $r['val']) !== '' && (string) $r['updated_by'] !== 'katalog') continue;
            $pdo->prepare("DELETE FROM wsm_settings WHERE cle = ?")->execute([$cle]);
            $pdo->prepare("INSERT INTO wsm_settings (cle, val, secret, updated_at, updated_by) VALUES (?, ?, 0, ?, 'katalog')")
                ->execute([$cle, trim((string) $v), date('Y-m-d H:i:s')]);
        }

        // ---- Le site de la marque, où ramène le logo (Integracje → Sklep) ------
        // Suit le fichier tant que la console n'y a pas touché.
        if (($k['strona_glowna'] ?? '') !== '') {
            $act = $pdo->prepare("SELECT val, updated_by FROM wsm_settings WHERE cle = 'strona_glowna'");
            $act->execute();
            $r = $act->fetch() ?: ['val' => '', 'updated_by' => ''];
            if (trim((string) $r['val']) === '' || (string) $r['updated_by'] === 'katalog') {
                $pdo->prepare("DELETE FROM wsm_settings WHERE cle = 'strona_glowna'")->execute();
                $pdo->prepare("INSERT INTO wsm_settings (cle, val, secret, updated_at, updated_by) VALUES ('strona_glowna', ?, 0, ?, 'katalog')")
                    ->execute([(string) $k['strona_glowna'], date('Y-m-d H:i:s')]);
            }
        }

        // ---- Le haut de page ---------------------------------------------------
        // Les slajdy du fichier REMPLACENT ceux de démonstration : les anciens
        // sont éteints (pas effacés) ; ceux d'un import précédent sont retirés,
        // pour qu'un second import ne les empile pas.
        if (!empty($k['slajdy'])) {
            $vieux = $pdo->query("SELECT id, image_url FROM wsm_slides WHERE updated_by = 'katalog'")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
            foreach ($vieux as $v => $img) {
                if ($img !== '') wsm_media_delete((string) $img);   // pas d'image orpheline dans media/
                $pdo->prepare("DELETE FROM wsm_slide_i18n WHERE slide_id = ?")->execute([$v]);
                $pdo->prepare("DELETE FROM wsm_slides WHERE id = ?")->execute([$v]);
            }
            $pdo->exec("UPDATE wsm_slides SET active = 0");
            $now = date('Y-m-d H:i:s');
            foreach ((array) $k['slajdy'] as $i => $sl) {
                $url = ($sl['zdjecie'] ?? '') !== '' ? wsm_katalog_image($base . '/' . $sl['zdjecie']) : '';
                $pdo->prepare("INSERT INTO wsm_slides (sort_order, active, image_url, link, created_at, updated_at, updated_by)
                               VALUES (?, 1, ?, ?, ?, ?, 'katalog')")
                    ->execute([10 * ($i + 1), $url, (string) ($sl['link'] ?? ''), $now, $now]);
                $sid = (int) $pdo->lastInsertId();
                foreach ((array) ($sl['teksty'] ?? []) as $lang => $t) {
                    $pdo->prepare("INSERT INTO wsm_slide_i18n (slide_id, lang, eyebrow, title, tekst, cta_label) VALUES (?,?,?,?,?,?)")
                        ->execute([$sid, (string) $lang, (string) ($t['eyebrow'] ?? ''), (string) ($t['title'] ?? ''),
                                   (string) ($t['tekst'] ?? ''), (string) ($t['cta_label'] ?? '')]);
                }
                $bilan['slajdy']++;
            }
        }

        $pdo->commit();
        $bilan['ok'] = true;
        foreach (array_unique($aEffacer) as $vieux) if (wsm_media_own_url((string) $vieux)) wsm_media_delete((string) $vieux);
        wsm_sprzedaz_na_wage(true);
    } catch (Throwable $t) {
        $pdo->rollBack();
        $bilan['erreurs'][] = $t->getMessage();
    }

    // LE NOM DE LA BOUTIQUE PARTOUT, à chaque import : les libellés et les modèles d'e-mail
    // venus du semis (seed.php, content_seed.json) signent « Szoko Shop » ; boutique-vierge ne
    // renommait que les libellés présents ce jour-là, les e-mails, et ce qu'une langue ajoutée
    // ensuite apporte (l'allemand), partaient au nom de Szoko.
    $marque = trim((string) ($k['teksty']['pl']['brand'] ?? ''));
    if ($bilan['ok'] && $marque !== '' && $marque !== 'Szoko Shop') {
        $pdo->prepare("UPDATE wsm_shop_i18n SET v = REPLACE(v, 'Szoko Shop', ?) WHERE v LIKE '%Szoko Shop%'")->execute([$marque]);
        try {
            $pdo->prepare("UPDATE wsm_mail_templates SET subject = REPLACE(subject, 'Szoko Shop', ?), body = REPLACE(body, 'Szoko Shop', ?)
                            WHERE subject LIKE '%Szoko Shop%' OR body LIKE '%Szoko Shop%'")->execute([$marque, $marque]);
        } catch (Throwable $e) { /* table absente (base très ancienne) : rien à renommer */ }
    }

    // « jezyki » : les langues PUBLIÉES de la boutique (ex. Ola flora : pl, en, de, pas
    // d'ukrainien). Même règle que la console : une langue sous le seuil de couverture
    // n'est pas publiée, c'est dit dans le bilan ; le polonais reste toujours.
    if ($bilan['ok'] && !empty($k['jezyki']) && is_file(__DIR__ . '/i18n.php')) {
        require_once __DIR__ . '/i18n.php';
        $voulu = array_values(array_filter(array_map('strval', (array) $k['jezyki']), fn($c) => isset(WSM_LANGS[$c])));
        $bilan['jezyki'] = [];
        foreach (array_keys(WSM_LANGS) as $c) {
            if ($c === WSM_LANG_BASE) continue;
            $on = in_array($c, $voulu, true);
            if (!$on && !in_array($c, wsm_lang_published($pdo), true)) continue;
            [$ok, $msg] = wsm_lang_publish($pdo, $c, $on);
            $bilan['jezyki'][] = ($ok ? '' : '✗ ') . $msg;
        }
    }
    // « agenci » : les agents IA vendus (module Trooper). Une définition qui change
    // crée une nouvelle version ; les réglages et les données des clients restent.
    if ($bilan['ok'] && isset($k['agenci']) && is_file(__DIR__ . '/agenci.php')) {
        require_once __DIR__ . '/agenci.php';
        $d = wsm_katalog_agenci_rel((string) $k['agenci']) ? json_decode((string) @file_get_contents($base . '/' . (string) $k['agenci']), true) : null;
        if (is_array($d)) {
            $r = wsm_ai_definitions_import($pdo, $d, 'katalog');
            $bilan['agenci'] = $r['agents'] . ' agentów (' . $r['nouveaux'] . ' nowych, ' . $r['versions'] . ' nowych wersji), ' . $r['paquets'] . ' pakietów'
                             . ($r['erreurs'] ? ', ✗ ' . implode('; ', $r['erreurs']) : '');
        }
    }
    // « uklad_ukryj » : les sections intégrées de l'accueil à cacher (ex. Ola flora :
    // ["hero", "pasek"], la boutique s'ouvre sur ses produits). Les autres gardent leur
    // état ; une section « fixe » (le katalog) ne se cache jamais. Réversible dans Układ.
    if ($bilan['ok'] && isset($k['uklad_ukryj']) && is_file(__DIR__ . '/layout.php')) {
        require_once __DIR__ . '/layout.php';
        $ukryj = array_map('strval', (array) $k['uklad_ukryj']);
        $wbud = wsm_layout_home_builtins();
        $liste = wsm_layout_get($pdo, 'home');
        $bilan['uklad'] = [];
        foreach ($liste as $i => $it) {
            $kk = (string) $it['k'];
            if (!isset($wbud[$kk]) || !empty($wbud[$kk]['fixed'])) continue;
            $on = in_array($kk, $ukryj, true) ? 0 : (int) $it['on'];
            if ($on === 0 && (int) $it['on'] === 1) $bilan['uklad'][] = $kk;
            $liste[$i]['on'] = $on;
        }
        wsm_layout_write($pdo, 'home', $liste, 'katalog');
    }
    return $bilan;
}

/**
 * UNE BOUTIQUE NEUVE PART D'UNE PAGE BLANCHE, pas de la vitrine de Szoko.
 *
 * Le schéma se remplit du jeu de démonstration (seed.php) : il porte tous
 * les libellés de l'interface, sans lui, boutons et menus seraient vides,
 * mais aussi le chocolat, et surtout l'identité légale de Szoko (société,
 * NIP, adresse, téléphone, e-mail). Une autre société ne peut pas ouvrir sous
 * le NIP d'une autre. On garde les libellés, et :
 *   · « Szoko Shop » devient le nom de la boutique, dans toutes les langues ;
 *   · le vendeur, le téléphone et l'e-mail deviennent « DO UZUPEŁNIENIA »,
 *     visible exprès : l'assistant Start le réclame avant l'ouverture ;
 *   · produits, rayons et slajdy de démonstration sont retirés de la vente
 *     (désactivés, pas effacés) ;
 *   · les comptes de démonstration, qui n'ont jamais eu de mot de passe,
 *     sont supprimés.
 * Rejouable : la seconde fois, il n'y a plus rien à changer.
 *
 * @return array<string,int> ce qui a été changé
 */
function wsm_boutique_vierge(PDO $pdo, string $nom): array {
    $nom = trim($nom);
    if ($nom === '' || mb_strlen($nom) > 80) throw new InvalidArgumentException('nazwa sklepu: 1–80 znaków');
    $n = [];
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("UPDATE wsm_shop_i18n SET v = REPLACE(v, 'Szoko Shop', ?) WHERE v LIKE '%Szoko Shop%'");
        $st->execute([$nom]);
        $n['teksty'] = $st->rowCount();
        $doUzup = 'DO UZUPEŁNIENIA';
        $st = $pdo->prepare("UPDATE wsm_shop_i18n SET v = ? WHERE k IN ('seller.name','seller.address','seller.ids','footer.phone','footer.email') AND v <> ?");
        $st->execute([$doUzup, $doUzup]);
        $n['sprzedawca'] = $st->rowCount();
        $n['produkty']  = $pdo->exec("UPDATE wsm_products SET shop_visible = 0, active = 0 WHERE active = 1 OR shop_visible = 1");
        $n['kategorie'] = $pdo->exec("UPDATE wsm_categories SET active = 0 WHERE active = 1");
        $n['slajdy']    = $pdo->exec("UPDATE wsm_slides SET active = 0 WHERE active = 1");
        $n['konta']     = $pdo->exec("DELETE FROM wsm_users WHERE password_hash IS NULL OR password_hash = ''");
        $pdo->commit();
    } catch (Throwable $t) {
        $pdo->rollBack();
        throw $t;
    }
    return $n;
}
