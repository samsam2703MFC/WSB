<?php
// ============================================================================
//  vitrine_agents.php : la vitrine d'une boutique d'agents IA (Trooper).
//
//  Allumée par le design system (ds.json → « vitrine_agents »). La boutique
//  devient une vitrine SANS PANIER : on choisit son agent, on le nourrit de
//  ses documents, on le teste, dans l'espace client (/trooper/), où l'essai
//  s'ouvre avec les agents déjà cochés. Troop, dans l'en-tête, aide à choisir
//  (trois questions, puis sa recommandation).
//
//  Ce que la vitrine garde de la boutique : l'adresse des fiches (/p/<slug>),
//  la langue, les jetons du design system, le pied de page légal. Le panier
//  et la caisse restent là pour UN usage : l'abonnement commandé depuis
//  l'espace client (lien « Commander » → fiche ?abonnement=1).
//
//  Les textes : français dans le code (clés), traduits par les dictionnaires
//  de l'espace client (backoffice/php-api/agenci_lang/), comme tout Trooper.
// ============================================================================

/** La vitrine est-elle allumée pour cette boutique ? */
function va_on(): bool {
    return funkcja_on('vitrine_agents', function_exists('wsm_ds') && !empty(wsm_ds()['vitrine_agents']));
}

/** La bibliothèque des agents, dans la langue de la page. */
function va_init(): void {
    static $fait = false;
    if ($fait) return;
    $fait = true;
    require_once $GLOBALS['WSM_API_DIR'] . '/agenci.php';
    wsm_ai_langue((string) ($GLOBALS['lang'] ?? 'fr'));
}

/** Un texte de la vitrine dans la langue de la page (clé = le français). */
function vt(string $fr, ...$a): string {
    va_init();
    return wsm_ai_t($fr, ...$a);
}

// ---- Le conseiller : trois questions, une recommandation -------------------
// Ce qui prend du temps → les agents qui le reprennent (poids 3) ; l'activité
// départage (poids 1) ; la taille dit combien d'agents conseiller.
const VA_BESOINS = [
    'emails'     => ['Emails, agenda et comptes rendus', ['assistant-direction']],
    'ventes'     => ['Prospects, devis et relances', ['commercial']],
    'clients'    => ['Questions de vos clients', ['support-client']],
    'contenus'   => ['Marketing, contenus et réseaux sociaux', ['specialiste-marketing', 'community-manager']],
    'equipe'     => ['Recrutement et formation', ['recruteur', 'formateur']],
    'chiffres'   => ['Chiffres, trésorerie et achats', ['directeur-financier', 'acheteur']],
    'magasins'   => ['Magasins et points de vente', ['animateur-reseau', 'vente-planogramme']],
    'production' => ['Production et qualité', ['responsable-production', 'controle-qualite']],
];
const VA_ACTIVITES = [
    'services'  => ['Services aux entreprises', ['commercial', 'assistant-direction', 'support-client']],
    'commerce'  => ['Commerce, magasins, franchise', ['vente-planogramme', 'animateur-reseau', 'acheteur', 'formateur']],
    'industrie' => ['Industrie, production, artisanat', ['responsable-production', 'controle-qualite', 'acheteur']],
    'en-ligne'  => ['Vente en ligne, marque', ['specialiste-marketing', 'community-manager', 'support-client']],
];
const VA_TAILLES = [
    'petite'  => ['Moins de 10 personnes', 2],
    'moyenne' => ['De 10 à 50 personnes', 3],
    'grande'  => ['Plus de 50 personnes', 3],
];
const VA_NIVEAUX = ['lire' => 'Lit', 'preparer' => 'Prépare', 'agir' => 'Agit après votre accord'];

// ---- Les agents de terrain -------------------------------------------------
// Demande du PDG (03/12/2026) : les agents de terrain sont les ouvriers de la
// troupe (« fraiseur, coupeur de gâteau, dépalettiseur… ») : les cobots de
// MyCobotBuddy, un par métier, dans leur propre section, chacun relié à son
// métier sur MyCobotBuddy. Les métiers sont lus dans le design system de
// MyCobotBuddy (ds.json → « rozwiazania », « branze ») : un seul endroit.

// ---- Données ---------------------------------------------------------------

/** Les agents publiés, chacun avec son produit de la boutique (prix, fiche). */
function va_catalogue(PDO $pdo): array {
    static $c = null;
    if ($c !== null) return $c;
    va_init();
    $prod = [];
    foreach (wsm_shop_products($pdo, (string) $GLOBALS['lang']) as $p) $prod[(string) $p['id']] = $p;
    $c = ['agents' => [], 'packs' => [], 'prod' => $prod];
    foreach (wsm_ai_agents($pdo, true) as $k => $a) {
        $p = $prod[(string) $a['produit']] ?? null;
        $c['agents'][$k] = $a + ['p' => $p];
    }
    foreach (wsm_ai_paquets($pdo) as $pid => $kods) {
        $p = $prod[$pid] ?? null;
        if (!$p) continue;
        $c['packs'][$pid] = ['p' => $p, 'agents' => array_values(array_filter($kods, fn($k) => isset($c['agents'][$k])))];
    }
    return $c;
}

/** L'adresse de l'espace client (/trooper/), voisin de la boutique. */
function va_espace(string $p, array $q = []): string {
    $base = rtrim(dirname(shop_base() === '' ? '/x' : shop_base()), '/') . '/trooper/';
    return $base . '?' . http_build_query(['p' => $p] + $q + ['lang' => (string) ($GLOBALS['lang'] ?? 'fr')]);
}

/** L'essai, avec les agents déjà cochés. */
function va_essai(array $kods = []): string {
    return va_espace('essai', $kods ? ['agents' => implode(',', array_slice($kods, 0, 6))] : []);
}

/** L'illustration d'un poste (design system), ou rien. */
function va_illu(array $a, string $cls = 'va-illu', int $h = 1, bool $paresseux = true): string {
    $poste = preg_replace('/[^a-z0-9-]/', '', (string) ($a['def']['poste'] ?? $a['poste'] ?? ''));
    if ($poste === '') return '';
    // Une série d'humeurs (-h1…-h5), sinon l'image du poste dans la langue.
    $f = '';
    foreach (['-h' . $h, '-' . ($GLOBALS['lang'] ?? 'fr'), '-fr', '-pl'] as $suf) {
        if (is_file(__DIR__ . '/' . wsm_ds_path('obrazy/postes/' . $poste . $suf . '.svg'))) { $f = 'obrazy/postes/' . $poste . $suf . '.svg'; break; }
    }
    if ($f === '') return '';
    return '<img class="' . e($cls) . '" src="' . e(u(wsm_ds_path($f))) . '" alt=""' . ($paresseux ? ' loading="lazy"' : '') . '>';
}

function va_prix(?array $p): string {
    if (!$p) return '';
    return '<span class="va-prix">' . e(cena((int) $p['price'])) . cena_jednostka($p) . '</span>';
}

function va_fiche(?array $p): string {
    return $p ? u('p/' . $p['slug']) : u() . '#agents';
}

/** Les langues de l'en-tête, dans l'ordre de Trooper. */
function va_langues(array $langs): array {
    return array_values(array_filter(['fr', 'pl', 'en', 'nl'], fn($l) => in_array($l, $langs, true)));
}

// ---- En-tête et pied ---------------------------------------------------------
// Le design system « Trooper Shop », réadapté en style Apple (03/12/2026) : le
// logo officiel clair dans l'en-tête blanc et dans le pied lavande pâle ; un
// seul bouton jaune par écran (l'en-tête n'a que le bouton sombre « Essayer »).

/** Un logo officiel du design system (obrazy/logo/), ou le logo de la boutique. */
function va_logo(string $variante): string {
    $f = 'obrazy/logo/troop-logo-' . $variante . '.svg';
    return is_file(__DIR__ . '/' . wsm_ds_path($f)) ? u(wsm_ds_path($f)) : logo_src();
}

function va_header(array $S, string $lang, array $langs, int $cartCount): void {
    va_init();
    $self = strtok((string) ($_SERVER['REQUEST_URI'] ?? u()), '?');
    $marque = (string) ($S['brand'] ?? 'Trooper');
    ?>
<header class="va-haut">
  <div class="va-haut-in">
    <a class="va-marque" href="<?= e(u()) ?>"><img src="<?= e(va_logo('clair')) ?>" alt="<?= e($marque) ?>" width="123" height="44"></a>
    <nav class="va-nav" id="va-nav" aria-label="<?= e(vt('Menu')) ?>">
      <a href="<?= e(u()) ?>#agents"><?= e(vt('Agents')) ?></a>
      <a href="<?= e(u()) ?>#terrain"><?= e(vt('Agents de terrain')) ?></a>
      <a href="<?= e(u()) ?>#comment"><?= e(vt('Comment ça marche')) ?></a>
      <a href="<?= e(u()) ?>#packs"><?= e(vt('Packs')) ?></a>
      <a class="va-nav-mobile" href="<?= e(va_espace('connexion')) ?>"><?= e(vt('Se connecter')) ?></a>
      <div class="va-langues va-langues--menu" role="group" aria-label="<?= e(vt('Langue')) ?>">
        <?php foreach (va_langues($langs) as $l): ?>
        <a href="<?= e($self . '?lang=' . $l) ?>" lang="<?= e($l) ?>"<?= $l === $lang ? ' aria-current="true"' : '' ?>><?= e(strtoupper($l)) ?></a>
        <?php endforeach; ?>
      </div>
    </nav>
    <div class="va-droite">
      <a class="va-troop" href="<?= e(u()) ?>#agents" data-va-conseil>
        <span class="troop-postac" data-humor="salut" aria-hidden="true"></span>
        <span class="va-troop-txt"><?= e(vt('%s vous conseille', troop_nazwa($S))) ?></span>
      </a>
      <div class="va-langues" role="group" aria-label="<?= e(vt('Langue')) ?>">
        <?php foreach (va_langues($langs) as $l): ?>
        <a href="<?= e($self . '?lang=' . $l) ?>" lang="<?= e($l) ?>"<?= $l === $lang ? ' aria-current="true"' : '' ?>><?= e(strtoupper($l)) ?></a>
        <?php endforeach; ?>
      </div>
      <?php if ($cartCount > 0): ?>
      <a class="va-panier" href="<?= e(u('koszyk')) ?>" aria-label="<?= e($S['a11y.cart'] ?? '') ?>"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l-1 13H7L6 7Z"/><path d="M9 7V5a3 3 0 0 1 6 0v2"/></svg><span><?= $cartCount ?></span></a>
      <?php endif; ?>
      <a class="va-lien va-cache-mobile" href="<?= e(va_espace('connexion')) ?>"><?= e(vt('Se connecter')) ?></a>
      <a class="va-btn va-btn--sombre" href="<?= e(va_essai()) ?>"><?= e(vt('Essayer')) ?></a>
      <button class="va-menu" type="button" aria-expanded="false" aria-controls="va-nav" aria-label="<?= e(vt('Menu')) ?>">
        <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M4 9h16M4 15h16"/></svg>
      </button>
    </div>
  </div>
</header>
<?php
}

function va_footer(array $S, string $lang): void {
    va_init();
    $marque = (string) ($S['brand'] ?? 'Trooper');
    ?>
<footer class="va-pied">
  <div class="va-pied-in">
    <div class="va-pied-marque">
      <a class="va-marque" href="<?= e(u()) ?>"><img src="<?= e(va_logo('clair')) ?>" alt="<?= e($marque) ?>" width="123" height="44"></a>
      <p><?= e(vt('Vos agents IA, à votre service. Vos documents servent de références ; ils n\'entraînent aucun modèle.')) ?></p>
      <?php if (($S['seller.name'] ?? '') !== ''): ?>
      <p class="va-legal"><?= e($S['seller.name']) ?><br><?= e($S['seller.address'] ?? '') ?><br><?= e($S['seller.ids'] ?? '') ?></p>
      <?php endif; ?>
      <p class="va-legal"><?= e(date('Y')) ?> · <?= e($marque) ?></p>
    </div>
    <nav class="va-pied-liens" aria-label="<?= e(vt('Informations')) ?>">
      <a href="<?= e(u()) ?>#agents"><?= e(vt('Agents')) ?></a>
      <a href="<?= e(u()) ?>#packs"><?= e(vt('Packs')) ?></a>
      <a href="<?= e(va_essai()) ?>"><?= e(vt('Essai gratuit')) ?></a>
      <a href="<?= e(va_espace('connexion')) ?>"><?= e(vt('Se connecter')) ?></a>
      <?php foreach (liens_uklad(wsm_pdo(), $S, $lang, 'footer') as $l): if (preg_match('~(zamowienie|zwroty|backoffice)~', (string) $l['href'])) continue; ?>
      <a href="<?= e($l['href']) ?>"><?= e($l['label']) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
</footer>
<?= function_exists('buddycorp_html') ? buddycorp_html($lang) : '' ?>
<?= va_conseiller_html($S) ?>
<script src="<?= e(asset('shop.js')) ?>" defer></script>
<script src="<?= e(asset('vitrine-agents.js')) ?>" defer></script>
</body>
</html>
<?php
}

// ---- Le conseiller (Troop) -----------------------------------------------------

function va_conseiller_html(array $S): string {
    $c = va_catalogue(wsm_pdo());
    $agents = [];
    foreach ($c['agents'] as $k => $a) {
        $agents[$k] = ['nom' => $a['nom'], 'accroche' => wsm_ai_txt($a['def']['accroche'] ?? ''), 'url' => va_fiche($a['p']),
                       'illu' => ($i = va_illu($a, 'va-illu', 2)) !== '' ? (string) preg_replace('/^.*src="([^"]+)".*$/s', '$1', $i) : ''];
    }
    $garde = fn(array $l) => array_values(array_filter($l, fn($k) => isset($agents[$k])));
    $besoins = $activites = $tailles = [];
    foreach (VA_BESOINS as $id => [$lib, $l]) if ($garde($l)) $besoins[$id] = ['l' => vt($lib), 'a' => $garde($l)];
    foreach (VA_ACTIVITES as $id => [$lib, $l]) $activites[$id] = ['l' => vt($lib), 'a' => $garde($l)];
    foreach (VA_TAILLES as $id => [$lib, $n]) $tailles[$id] = ['l' => vt($lib), 'n' => $n];
    $donnees = ['agents' => $agents, 'besoins' => $besoins, 'activites' => $activites, 'tailles' => $tailles,
                'essai' => va_essai(['__']), 'max' => 3,
                't' => ['pourquoi' => vt('Pour : %s'), 'essayer1' => vt('Essayer cet agent 14 jours'), 'essayerN' => vt('Essayer ces %d agents 14 jours')]];
    $troop = troop_nazwa($S);
    $opt = function (string $groupe, array $l, bool $multi) {
        $h = '';
        foreach ($l as $id => $x) {
            $h .= '<button type="button" class="va-choix" data-groupe="' . e($groupe) . '" data-id="' . e($id) . '" aria-pressed="false"' . ($multi ? ' data-multi' : '') . '>' . e($x['l']) . '</button>';
        }
        return $h;
    };
    $etape = fn(int $n, string $q, string $aide, string $corps) =>
        '<section class="va-etape" data-etape="' . $n . '"' . ($n > 1 ? ' hidden' : '') . '><p class="va-etape-n">' . e(vt('Question %d sur 3', $n)) . '</p>'
        . '<h3>' . e($q) . '</h3>' . ($aide !== '' ? '<p class="va-doux">' . e($aide) . '</p>' : '') . '<div class="va-choix-grille">' . $corps . '</div></section>';
    return '<dialog class="va-conseil" id="va-conseil" aria-labelledby="va-conseil-t">'
        . '<div class="va-conseil-in">'
        . '<button class="va-fermer" type="button" data-va-fermer aria-label="' . e(vt('Fermer')) . '">×</button>'
        . '<div class="va-conseil-tete"><span class="troop-postac" data-humor="salut" data-va-humeur aria-hidden="true"></span>'
        . '<div><h2 id="va-conseil-t">' . e(vt('%s vous aide à choisir', $troop)) . '</h2>'
        . '<p>' . e(vt('Trois questions, puis les agents qui vous feront gagner le plus de temps.')) . '</p></div></div>'
        . $etape(1, vt('Qu\'est-ce qui vous prend le plus de temps ?'), vt('Deux choix au plus.'), $opt('besoin', $besoins, true))
        . $etape(2, vt('Quelle est votre activité ?'), '', $opt('activite', $activites, false))
        . $etape(3, vt('Combien êtes-vous dans l\'entreprise ?'), '', $opt('taille', $tailles, false))
        . '<section class="va-etape" data-etape="4" hidden><h3>' . e(vt('Ma recommandation')) . '</h3>'
        . '<p class="va-doux">' . e(vt('Essayez-les 14 jours, sans carte bancaire : vous les nourrissez de vos documents, puis vous les testez sur vos vrais cas.')) . '</p>'
        . '<ul class="va-reco" data-va-reco></ul>'
        . '<div class="va-conseil-actions"><a class="va-btn va-btn--primaire" data-va-essai href="' . e(va_essai()) . '">' . e(vt('Essayer')) . '</a>'
        . '<button type="button" class="va-btn va-btn--sm" data-va-recommencer>' . e(vt('Recommencer')) . '</button></div></section>'
        . '<div class="va-conseil-pied"><button type="button" class="va-lien" data-va-retour hidden>' . e(vt('Retour')) . '</button>'
        . '<button type="button" class="va-btn va-btn--primaire" data-va-suivant disabled>' . e(vt('Continuer')) . '</button></div>'
        . '</div>'
        . '<script type="application/json" id="va-conseil-data">' . str_replace('</', '<\\/', (string) json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</script>'
        . '</dialog>';
}

// ---- Les blocs des pages ---------------------------------------------------------

/** Les connexions d'un agent, nommées dans la langue de la page. */
function va_connexions(array $a): string {
    static $conn = null;
    $conn ??= wsm_ai_connecteurs(wsm_pdo());
    $l = array_map(fn($k) => (string) ($conn[$k]['nom'] ?? $k), (array) ($a['def']['connexions'] ?? []));
    return $l ? vt('Connexion : %s', implode(', ', $l)) : vt('Connexion : aucune, vos documents suffisent');
}

/**
 * La carte d'un agent (design system : AgentCard) : son image de poste sur
 * beige, son nom, son prix, sa fonction, un exemple de demande, la connexion
 * qu'il lui faut. La carte entière est le lien vers sa fiche, sans bouton.
 */
function va_carte_agent(array $a): string {
    $d = $a['def'];
    $ex = trim((string) (((array) ($d['exemples'] ?? []))[0] ?? ''));
    return '<a class="va-carte va-carte-agent" href="' . e(va_fiche($a['p'])) . '">'
        . '<span class="va-carte-media">' . va_illu($a) . '</span>'
        . '<span class="va-carte-corps"><b class="va-carte-nom">' . e($a['nom']) . '</b>' . va_prix($a['p'])
        . '<span class="va-carte-fn">' . e(wsm_ai_txt($d['accroche'] ?? '')) . '</span>'
        . ($ex !== '' ? '<span class="va-carte-ex"><span title="' . e($ex) . '">' . e(vt('Exemple : « %s »', $ex)) . '</span></span>' : '')
        . '<span class="va-carte-conn">' . e(va_connexions($a)) . '</span></span></a>';
}

/**
 * Les métiers de cobot de MyCobotBuddy, par secteur, dans la langue de la page :
 * [secteur => ['nom' => …, 'metiers' => [id => [nom, description]]]].
 */
function va_metiers_cobots(): array {
    static $m = null;
    if ($m !== null) return $m;
    $m = [];
    $ds = null;
    foreach ([wsm_ds_compile_dir('mycobot'), wsm_ds_source_dir('mycobot')] as $d) {
        if (is_file($d . '/ds.json')) { $ds = json_decode((string) file_get_contents($d . '/ds.json'), true); break; }
    }
    $lang = (string) ($GLOBALS['lang'] ?? 'fr');
    $txt = fn($t) => is_array($t) ? (string) ($t[$lang] ?? $t['fr'] ?? $t['en'] ?? '') : '';
    foreach ((array) ($ds['branze'] ?? []) as $b) {
        if (is_array($b) && (string) ($b['id'] ?? '') !== '') $m[(string) $b['id']] = ['nom' => $txt($b['nazwa'] ?? null), 'metiers' => []];
    }
    foreach ((array) ($ds['rozwiazania'] ?? []) as $r) {
        if (!is_array($r) || (string) ($r['id'] ?? '') === '' || !isset($m[(string) ($r['branza'] ?? '')])) continue;
        $nom = $txt($r['rola'] ?? null);
        if ($nom !== '') $m[(string) $r['branza']]['metiers'][(string) $r['id']] = [$nom, $txt($r['opis'] ?? null)];
    }
    return array_filter($m, fn($b) => $b['metiers'] && $b['nom'] !== '');
}

/** La section des agents de terrain : les cobots ouvriers de MyCobotBuddy, par secteur, chacun lié à son métier. */
function va_section_terrain(): string {
    $secteurs = va_metiers_cobots();
    if (!$secteurs) return '';
    $lien = fn(string $chemin) => function_exists('buddycorp_lien') ? buddycorp_lien('mycobotbuddy', $chemin) : '';
    $h = '<section class="va-section va-wrap" id="terrain"><h2>' . e(vt('Les agents de terrain')) . '</h2>'
       . '<p class="va-intro">' . e(vt('Les ouvriers de la troupe : chacun est un cobot MyCobotBuddy qui tient un poste, en production, à l\'atelier ou à l\'entrepôt. Ils travaillent avec vos agents : le Responsable production prépare leur plan, le Contrôle qualité suit ce qu\'ils produisent.')) . '</p>';
    foreach ($secteurs as $b) {
        $h .= '<h3 class="va-terrain-secteur">' . e($b['nom']) . '</h3><div class="va-grille-terrain">';
        foreach ($b['metiers'] as $id => [$nom, $desc]) {
            $href = $lien('rozwiazania#' . $id);
            // L'avatar du métier (PDG, 03/12/2026 : « un petit avatar du métier ») :
            // Troop en tenue du métier, la scène de MyCobotBuddy en vignette.
            $av = 'ds/mycobot/obrazy/asystenci/' . preg_replace('/[^a-z0-9-]/', '', (string) $id) . '.svg';
            $img = is_file(__DIR__ . '/' . $av)
                ? '<img class="va-terrain-avatar" src="' . e(u($av)) . '" alt="" width="64" height="56" loading="lazy" decoding="async">' : '';
            $corps = '<span class="va-terrain-tete">' . $img . '<b class="va-carte-nom">' . e($nom) . '</b></span>'
                   . ($desc !== '' ? '<span class="va-carte-fn">' . e($desc) . '</span>' : '');
            $h .= $href !== ''
                ? '<a class="va-carte va-carte-terrain" href="' . e($href) . '">' . $corps . '</a>'
                : '<div class="va-carte va-carte-terrain">' . $corps . '</div>';
        }
        $h .= '</div>';
    }
    $tous = $lien('rozwiazania#asystenci');
    if ($tous !== '') $h .= '<p class="va-terrain-lien"><a class="va-lien" href="' . e($tous) . '">' . e(vt('Voir les métiers des cobots sur MyCobotBuddy')) . ' ›</a></p>';
    return $h . '</section>';
}

function va_trois_etapes(?array $a = null): string {
    $d = $a['def'] ?? [];
    $src = array_merge((array) ($d['sources']['indispensables'] ?? []), (array) ($d['sources']['recommandees'] ?? []));
    $nourrir = $a
        ? vt('Donnez-lui : %s. Il s\'en sert comme références ; vos documents n\'entraînent aucun modèle.', wsm_ai_liste(array_map('mb_strtolower', array_slice($src, 0, 3))))
        : vt('Donnez-lui vos documents (catalogue, FAQ, procédures, exemples) et vos réglages. Il s\'en sert comme références ; ils n\'entraînent aucun modèle.');
    $tester = $a && !empty($d['test']['demande'])
        ? vt('Posez-lui un vrai cas, par exemple : « %s » Vous voyez sa réponse avant toute action.', (string) $d['test']['demande'])
        : vt('Posez-lui un vrai cas. Vous voyez sa réponse avant toute action ; rien ne part sans votre accord.');
    $choisir = $a
        ? vt('%s, avec les réglages de votre entreprise : ton, signature, priorités.', $a['nom'])
        : vt('Prenez l\'agent du poste à décharger : commercial, support, assistant de direction… %s vous aide à choisir.', troop_nazwa($GLOBALS['S'] ?? []));
    $l = [[vt('Choisir'), $choisir], [vt('Nourrir'), $nourrir], [vt('Tester'), $tester]];
    $h = '<ol class="va-etapes">';
    foreach ($l as $i => [$t, $x]) $h .= '<li><h3><span class="va-num" aria-hidden="true">' . ($i + 1) . '</span>' . e($t) . '</h3><p>' . e($x) . '</p></li>';
    return $h . '</ol>';
}

function va_confiance(): string {
    $l = [
        [vt('Rien ne part sans vous'), vt('Emails, devis, publications : l\'agent prépare, vous validez. Chaque action est inscrite au journal.')],
        [vt('Vos documents restent à vous'), vt('Ils servent de références aux réponses et n\'entraînent aucun modèle. Export ou suppression à tout moment.')],
        [vt('Données sensibles masquées'), vt('Emails, téléphones, numéros de compte détectés dans vos documents sont masqués avant usage.')],
    ];
    $h = '<div class="va-infos">';
    foreach ($l as [$t, $x]) $h .= '<div class="va-info"><h3>' . e($t) . '</h3><p>' . e($x) . '</p></div>';
    return $h . '</div>';
}

/** La scène de fin de page : Troop, l'essai (le bouton jaune) et le conseil. */
function va_bandeau_essai(array $kods = [], string $titre = ''): string {
    return '<section class="va-bande va-wrap"><div class="va-bande-in"><span class="troop-postac" data-humor="pouce" aria-hidden="true"></span>'
        . '<div class="va-bande-txt"><h2>' . e($titre !== '' ? $titre : vt('Essayez 14 jours, gratuitement')) . '</h2>'
        . '<p>' . e(vt('Sans carte bancaire. Rien n\'est prélevé à la fin de l\'essai : vous choisissez une offre, ou vous partez avec vos données.')) . '</p></div>'
        . '<div class="va-actions"><a class="va-btn va-btn--primaire" href="' . e(va_essai($kods)) . '">' . e(vt('Commencer l\'essai')) . '</a>'
        . '<a class="va-btn" href="#" data-va-conseil>' . e(vt('Me faire conseiller')) . '</a></div></div></section>';
}

/** Le bandeau sous la grille des agents (un seul par page) : Troop aide à choisir. */
function va_banniere_conseil(array $S): string {
    return '<a class="va-banniere" href="#conseil" data-va-conseil><span class="troop-postac" data-humor="cherche" aria-hidden="true"></span>'
        . '<span><b>' . e(vt('Lequel choisir ?')) . '</b> ' . e(vt('Trois questions, puis les agents qui vous feront gagner le plus de temps.')) . '</span>'
        . '<span class="va-banniere-action">' . e(vt('%s vous aide à choisir', troop_nazwa($S))) . '</span></a>';
}

// ---- Accueil ---------------------------------------------------------------------

function va_page_accueil(PDO $pdo, array $S, string $lang, array $langs, int $cartCount): void {
    $c = va_catalogue($pdo);
    layout_head($S, $lang, $langs, '', '', '');
    va_header($S, $lang, $langs, $cartCount);
    ?>
<main class="va-main">
  <section class="va-heros va-wrap">
    <div class="va-heros-txt">
      <p class="va-sur"><?= e(vt('Agents IA pour les entreprises')) ?></p>
      <h1><?= e(vt('Votre troupe d\'agents IA.')) ?></h1>
      <p class="va-chapo"><?= e(vt('Choisissez un agent, nourrissez-le de vos documents, testez-le sur vos vrais cas. Il travaille ensuite à vos côtés, sous votre contrôle.')) ?></p>
      <div class="va-actions">
        <a class="va-btn va-btn--primaire" href="<?= e(va_essai()) ?>"><?= e(vt('Essayer 14 jours gratuitement')) ?></a>
        <a class="va-btn" href="#agents" data-va-conseil><span class="troop-postac" data-humor="idee" aria-hidden="true"></span><?= e(vt('%s vous aide à choisir', troop_nazwa($S))) ?></a>
      </div>
      <p class="va-note"><?= e(vt('Sans carte bancaire. Rien n\'est prélevé à la fin de l\'essai.')) ?></p>
    </div>
    <figure class="va-scene">
      <span class="troop-postac" data-humor="salut" aria-hidden="true"></span>
      <ul class="va-tags">
        <li class="va-tag va-tag--menthe"><?= e(vt('Support · 18 réponses prêtes')) ?></li>
        <li class="va-tag va-tag--soleil"><?= e(vt('Devis · 3 relances proposées')) ?></li>
        <li class="va-tag va-tag--surprise"><?= e(vt('Emails · 5 brouillons à valider')) ?></li>
      </ul>
    </figure>
  </section>

  <section class="va-section va-wrap" id="comment">
    <h2><?= e(vt('Comment ça marche')) ?></h2>
    <p class="va-intro"><?= e(vt('Trois étapes, dans votre espace Trooper. Comptez une demi-heure pour le premier agent.')) ?></p>
    <?= va_trois_etapes() ?>
  </section>

  <section class="va-section va-wrap" id="agents">
    <h2><?= e(vt('Les agents')) ?></h2>
    <p class="va-intro"><?= e(vt('Chacun reprend les tâches répétitives d\'un poste. Prix par mois, crédits inclus.')) ?></p>
    <div class="va-grille-agents">
      <?php foreach ($c['agents'] as $a) echo va_carte_agent($a); ?>
      <?= va_banniere_conseil($S) ?>
    </div>
  </section>

  <?= va_section_terrain() ?>

  <?php if ($c['packs']): ?>
  <section class="va-section va-wrap" id="packs">
    <h2><?= e(vt('Les packs')) ?></h2>
    <p class="va-intro"><?= e(vt('Plusieurs agents qui travaillent ensemble, à prix réduit.')) ?></p>
    <div class="va-grille-packs">
      <?php foreach ($c['packs'] as $pk): ?>
      <?php $noms = array_map(fn($k) => $c['agents'][$k]['nom'], $pk['agents']); ?>
      <a class="va-carte va-carte-pack" href="<?= e(va_fiche($pk['p'])) ?>">
        <span class="va-carte-media va-carte-media--pack"><?php foreach (array_slice($pk['agents'], 0, 4) as $k) echo va_illu($c['agents'][$k]); ?></span>
        <span class="va-carte-corps">
          <b class="va-carte-nom"><?= e((string) $pk['p']['name']) ?></b>
          <?= va_prix($pk['p']) ?>
          <span class="va-pack-agents"><?= e(count($noms) > 4 ? vt('Les %d agents de Trooper', count($noms)) : implode(', ', $noms)) ?></span>
        </span>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="va-section va-wrap">
    <h2><?= e(vt('Sous votre contrôle')) ?></h2>
    <?= va_confiance() ?>
  </section>
  <?= va_bandeau_essai() ?>
</main>
<?php
    va_footer($S, $lang);
}

// ---- Fiche d'un agent ------------------------------------------------------------

/**
 * La fiche d'un agent ou d'un pack, à l'adresse du produit (/p/<slug>).
 * Faux si le produit n'est ni l'un ni l'autre : la fiche ordinaire prend le relais.
 */
function va_page_produit(PDO $pdo, array $S, string $lang, array $langs, int $cartCount, array $p): bool {
    $c = va_catalogue($pdo);
    $a = null;
    foreach ($c['agents'] as $x) if ((string) $x['produit'] === (string) $p['id']) { $a = $x; break; }
    $pack = $c['packs'][(string) $p['id']] ?? null;
    if (!$a && !$pack) return false;
    $titre = $a ? $a['nom'] : (string) $p['name'];
    $desc = $a ? wsm_ai_txt($a['def']['accroche'] ?? '') : (string) ($p['desc'] ?? '');
    layout_head($S, $lang, $langs, $titre, $desc, 'p');
    va_header($S, $lang, $langs, $cartCount);
    echo '<main class="va-main">';
    if ($a) va_fiche_agent($c, $a, $p);
    else va_fiche_pack($c, $pack, $p);
    echo '</main>';
    va_footer($S, $lang);
    return true;
}

/** L'abonnement (venu de l'espace client) : la seule porte vers le panier. */
function va_abonner(array $p): string {
    if (empty($_GET['abonnement'])) return '';
    $h = '<form class="va-info va-abonner" method="post" action="' . e(u('p/' . $p['slug'])) . '">' . csrf_field()
       . '<input type="hidden" name="add" value="' . e((string) $p['id']) . '">'
       . '<p><b>' . e(vt('Vous êtes déjà client : s\'abonner')) . '</b><br><span class="va-doux">'
       . e(vt('Commandez avec l\'adresse de votre espace : dès le paiement confirmé, l\'agent y est ajouté, réglages et documents intacts.')) . '</span></p>'
       . '<label>' . e(vt('Durée')) . ' <select name="qty">';
    foreach ([1, 3, 6, 12] as $n) $h .= '<option value="' . $n . '">' . e(vt('%d mois', $n)) . '</option>';
    return $h . '</select></label><button class="va-btn va-btn--sm" type="submit">' . e(vt('Commander')) . '</button></form>';
}

function va_fiche_agent(array $c, array $a, array $p): void {
    $d = $a['def'];
    $kod = (string) $a['kod'];
    $gains = (array) ($d['gains'] ?? []);
    $sorties = (array) ($d['sorties'] ?? []);
    $sources = ['indispensables' => vt('Indispensable'), 'recommandees' => vt('Recommandé')];
    ?>
  <nav class="va-fil va-wrap" aria-label="<?= e(vt('Vous êtes ici')) ?>"><a href="<?= e(u()) ?>#agents"><?= e(vt('Agents')) ?></a> <span aria-hidden="true">›</span> <span><?= e($a['nom']) ?></span></nav>
  <section class="va-agent-tete va-wrap">
    <div class="va-agent-illu"><?= va_illu($a, 'va-illu va-illu--grand', 1, false) ?></div>
    <div class="va-agent-txt">
      <p class="va-sur"><?= e(vt('Agent IA')) ?></p>
      <h1><?= e($a['nom']) ?></h1>
      <p class="va-chapo"><?= e(wsm_ai_txt($d['accroche'] ?? '')) ?></p>
      <p class="va-agent-prix"><?= va_prix($p) ?> <span class="va-doux"><?= e(vt('%d crédits par mois inclus', (int) $a['credits_mois'])) ?> · <?= e(va_connexions($a)) ?></span></p>
      <div class="va-actions">
        <a class="va-btn va-btn--primaire" href="<?= e(va_essai([$kod])) ?>"><?= e(vt('Essayer cet agent 14 jours')) ?></a>
        <a class="va-btn" href="#" data-va-conseil><span class="troop-postac" data-humor="idee" aria-hidden="true"></span><?= e(vt('Me faire conseiller')) ?></a>
      </div>
      <p class="va-note"><?= e(vt('Sans carte bancaire. Rien n\'est prélevé à la fin de l\'essai.')) ?></p>
      <?= va_abonner($p) ?>
    </div>
  </section>

  <section class="va-section va-wrap va-deux">
    <div>
      <h2><?= e(vt('Ce qu\'il fait')) ?></h2>
      <p class="va-texte"><?= e((string) ($d['mission'] ?? '')) ?></p>
      <?php if (!empty($d['resultats'])): ?>
      <h3><?= e(vt('Ce que vous recevez')) ?></h3>
      <ul class="va-liste"><?php foreach ((array) $d['resultats'] as $r): ?><li><?= e((string) $r) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </div>
    <div>
      <h3 class="va-h3-haut"><?= e(vt('Ses fonctions')) ?></h3>
      <ul class="va-fonctions">
        <?php foreach ((array) ($d['fonctions'] ?? []) as $f): $niv = (string) ($f['niveau'] ?? ''); ?>
        <li><span><?= e((string) $f['nom']) ?></span><span class="va-niveau va-niveau--<?= e($niv) ?>"><?= e(vt(VA_NIVEAUX[$niv] ?? $niv)) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>

  <?php if ($gains): ?>
  <section class="va-section va-wrap">
    <h2><?= e(vt('Ce qu\'il vous fait gagner')) ?></h2>
    <div class="va-grille3">
      <?php foreach ($gains as $g): ?>
      <div class="va-carte va-gain"><b><?= e((string) ($g['chiffre'] ?? '')) ?></b><span><?= e((string) ($g['texte'] ?? '')) ?></span></div>
      <?php endforeach; ?>
    </div>
    <p class="va-note"><?= e(vt('Ordres de grandeur indicatifs : ils dépendent de vos volumes, de vos documents et du temps que vous prenez pour valider.')) ?></p>
  </section>
  <?php endif; ?>

  <?php if ($sorties): ?>
  <section class="va-section va-wrap">
    <h2><?= e(vt('Exemples de ce qu\'il produit')) ?></h2>
    <p class="va-intro"><?= e(vt('Extraits, avec des données fictives. Avec vos documents, il reprend vos produits, vos prix et votre ton.')) ?></p>
    <div class="va-sorties">
      <?php foreach ($sorties as $s): ?>
      <article class="va-carte va-sortie">
        <h3><?= e((string) ($s['titre'] ?? '')) ?></h3>
        <p class="va-demande"><span><?= e(vt('Vous')) ?></span><?= e((string) ($s['demande'] ?? '')) ?></p>
        <div class="va-doc"><span class="va-doc-qui"><?= e($a['nom']) ?></span><?= nl2br(e((string) ($s['sortie'] ?? '')), false) ?></div>
      </article>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="va-section va-wrap">
    <h2><?= e(vt('Le démarrer en trois étapes')) ?></h2>
    <?= va_trois_etapes($a) ?>
  </section>

  <section class="va-section va-wrap">
    <h2><?= e(vt('Sous votre contrôle')) ?></h2>
    <div class="va-infos">
      <?php if (!empty($d['validation'])): ?>
      <div class="va-info"><p class="va-info-titre"><?= e(vt('Avec votre accord')) ?></p>
        <ul><?php foreach ((array) $d['validation'] as $v): ?><li><?= e((string) $v) ?></li><?php endforeach; ?></ul></div>
      <?php endif; ?>
      <?php if (!empty($d['limites'])): ?>
      <div class="va-info"><p class="va-info-titre"><?= e(vt('Limites')) ?></p>
        <ul><?php foreach ((array) $d['limites'] as $v): ?><li><?= e((string) $v) ?></li><?php endforeach; ?></ul></div>
      <?php endif; ?>
      <?php if (array_filter(array_map(fn($k) => $d['sources'][$k] ?? [], array_keys($sources)))): ?>
      <div class="va-info"><p class="va-info-titre"><?= e(vt('À fournir')) ?></p>
        <?php foreach ($sources as $k => $lib): if (empty($d['sources'][$k])) continue; ?>
        <span><b><?= e($lib) ?> :</b> <?= e(wsm_ai_liste((array) $d['sources'][$k])) ?></span>
        <?php endforeach; ?></div>
      <?php endif; ?>
    </div>
    <?php if (!empty($d['conservation'])): ?><p class="va-note"><?= e((string) $d['conservation']) ?></p><?php endif; ?>
  </section>

  <?php $autres = array_slice(array_values(array_filter($c['agents'], fn($x) => $x['kod'] !== $kod)), 0, 4); if ($autres): ?>
  <section class="va-section va-wrap">
    <h2><?= e(vt('Les autres agents')) ?></h2>
    <div class="va-grille-agents"><?php foreach ($autres as $x) echo va_carte_agent($x); ?></div>
  </section>
  <?php endif; ?>
  <?= va_bandeau_essai([$kod], vt('Essayez %s 14 jours', $a['nom'])) ?>
<?php
}

function va_fiche_pack(array $c, array $pack, array $p): void {
    $kods = $pack['agents'];
    ?>
  <nav class="va-fil va-wrap" aria-label="<?= e(vt('Vous êtes ici')) ?>"><a href="<?= e(u()) ?>#packs"><?= e(vt('Packs')) ?></a> <span aria-hidden="true">›</span> <span><?= e((string) $p['name']) ?></span></nav>
  <section class="va-heros va-heros--simple va-wrap">
    <p class="va-sur"><?= e(vt('Pack')) ?></p>
    <h1><?= e((string) $p['name']) ?></h1>
    <p class="va-chapo"><?= e(tn_va(count($kods))) ?></p>
    <p class="va-agent-prix"><?= va_prix($p) ?></p>
    <div class="va-actions">
      <a class="va-btn va-btn--primaire" href="<?= e(va_essai(array_slice($kods, 0, 3))) ?>"><?= e(vt('Essayer 14 jours gratuitement')) ?></a>
      <a class="va-btn" href="#" data-va-conseil><span class="troop-postac" data-humor="idee" aria-hidden="true"></span><?= e(vt('Me faire conseiller')) ?></a>
    </div>
    <p class="va-note"><?= e(vt('L\'essai porte sur trois agents au plus : choisissez ceux à tester en premier.')) ?></p>
    <?= va_abonner($p) ?>
  </section>
  <section class="va-section va-wrap">
    <h2><?= e(vt('Les agents du pack')) ?></h2>
    <div class="va-grille-agents"><?php foreach ($kods as $k) echo va_carte_agent($c['agents'][$k]); ?></div>
  </section>
  <?= va_bandeau_essai(array_slice($kods, 0, 3)) ?>
<?php
}

function tn_va(int $n): string {
    return $n === 1 ? vt('Un agent qui travaille pour vous, à prix réduit.') : vt('%d agents qui travaillent ensemble, à prix réduit.', $n);
}
