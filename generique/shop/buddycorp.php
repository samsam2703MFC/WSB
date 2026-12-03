<?php
declare(strict_types=1);

// ============================================================================
//  LA LIGNE BUDDYCORP : la même en bas de chaque site du groupe (MyCobotBuddy,
//  Trooper, The Franchise Buddy). Demande du client, 03.12.2026 : « seulement
//  la ligne © 2026 BuddyCorp. Tous droits réservés. MyCobotBuddy · Trooper ·
//  The Franchise Buddy, avec les liens actifs et le logo du site », logos en
//  gris, en couleur au survol.
//
//  Qui l'affiche : le design system de la boutique, clé « buddycorp », qui dit
//  aussi QUEL site du groupe elle est (« mycobotbuddy », « trooper ») ; la
//  console (Funkcje sklepu) peut l'allumer ou l'éteindre par-dessus.
//
//  Les adresses : un seul endroit, BUDDYCORP_SITES ci-dessous. Le serveur peut
//  les donner sans déploiement, dans config.local.php :
//      'buddycorp' => ['trooper' => 'https://…', 'tfb' => 'https://…'],
//  Un site sans adresse connue s'affiche sans lien (jamais un lien mort) ; le
//  site où l'on est renvoie toujours à sa propre page d'accueil. Au 03.12.2026,
//  seul TF Buddy a un domaine (tfbuddy.com) ; MyCobotBuddy et Trooper n'en ont
//  pas encore (boutique.json : « xxxx »).
//
//  Sur l'adresse IP du serveur, les sites du groupe sont voisins : chacun dans
//  son dossier (serveur/chemins-ip.conf : MyCobotBuddy sous /coboty/, Trooper
//  sous /trooper-agents/, le site de The Franchise Buddy, projet « tfb », sous
//  /tfb/). Quand la page est ouverte par l'IP, le lien va au voisin du même
//  serveur, avant l'adresse écrite dans le code.
// ============================================================================

/** Les sites du groupe, dans l'ordre de la ligne. */
const BUDDYCORP_SITES = [
    'mycobotbuddy' => ['nom' => 'MyCobotBuddy',        'logo' => 'mycobotbuddy.svg',        'adresse' => '',                    'ip' => '/coboty/shop/'],
    'trooper'      => ['nom' => 'Trooper',             'logo' => 'trooper.svg',             'adresse' => '',                    'ip' => '/trooper-agents/shop/'],
    'tfb'          => ['nom' => 'The Franchise Buddy', 'logo' => 'the-franchise-buddy.png', 'adresse' => 'https://tfbuddy.com', 'ip' => '/tfb/'],
];

/** Le site du groupe que cette boutique est, selon son design system ('' : aucun). */
function buddycorp_site(): string {
    $v = function_exists('wsm_ds') ? (wsm_ds()['buddycorp'] ?? '') : '';
    $v = is_string($v) ? strtolower(trim($v)) : '';
    return isset(BUDDYCORP_SITES[$v]) ? $v : '';
}

/** La ligne est-elle allumée ? Le design system d'abord, la console par-dessus. */
function buddycorp_on(): bool {
    return funkcja_on('buddycorp', buddycorp_site() !== '');
}

/** La page est-elle ouverte par l'adresse IP du serveur (et non par un nom de domaine) ? */
function buddycorp_par_ip(): bool {
    $h = preg_replace('~:\d+$~', '', trim((string) ($_SERVER['HTTP_HOST'] ?? ''), '[]'));
    return $h !== '' && filter_var($h, FILTER_VALIDATE_IP) !== false;
}

/**
 * L'adresse d'un site du groupe, '' quand elle est inconnue. Dans l'ordre : le
 * réglage du serveur, le voisin sur l'IP (page ouverte par l'IP), le code.
 */
function buddycorp_adresse(string $k): string {
    $cfg = function_exists('wsm_config') ? (wsm_config()['buddycorp'] ?? []) : [];
    $a = trim((string) (is_array($cfg) ? ($cfg[$k] ?? '') : ''));
    if ($a === '' && buddycorp_par_ip()) $a = (string) (BUDDYCORP_SITES[$k]['ip'] ?? '');
    if ($a === '') $a = trim((string) (BUDDYCORP_SITES[$k]['adresse'] ?? ''));
    return preg_match('~^(https?://[^\s"<>]+|/[A-Za-z0-9._/-]*)$~i', $a) ? $a : '';
}

/** Une page d'un site du groupe (chemin relatif à son adresse), '' quand l'adresse est inconnue. */
function buddycorp_lien(string $k, string $chemin = ''): string {
    $a = buddycorp_adresse($k);
    return $a === '' ? '' : rtrim($a, '/') . '/' . ltrim($chemin, '/');
}

/** Les deux textes de la ligne, dans la langue de la page. */
function buddycorp_textes(string $lang): array {
    $t = [
        'pl' => ['Wszelkie prawa zastrzeżone.', 'Serwisy BuddyCorp'],
        'uk' => ['Усі права захищено.',        'Сайти BuddyCorp'],
        'en' => ['All rights reserved.',        'BuddyCorp sites'],
        'de' => ['Alle Rechte vorbehalten.',    'BuddyCorp-Websites'],
        'fr' => ['Tous droits réservés.',       'Les sites BuddyCorp'],
        'nl' => ['Alle rechten voorbehouden.',  'BuddyCorp-websites'],
    ];
    return $t[$lang] ?? $t['en'];
}

/** La ligne, prête à imprimer après le pied de page. '' quand elle est éteinte. */
function buddycorp_html(string $lang): string {
    if (!buddycorp_on()) return '';
    $ici = buddycorp_site();
    [$droits, $aria] = buddycorp_textes($lang);
    $items = [];
    foreach (BUDDYCORP_SITES as $k => $s) {
        $img = '<img src="' . e(asset('assets/buddycorp/' . $s['logo'])) . '" alt="" width="18" height="18" loading="lazy" decoding="async">';
        $href = $k === $ici ? u() : buddycorp_adresse($k);
        $items[] = $href === ''
            ? '<span class="bc-site">' . $img . e($s['nom']) . '</span>'
            : '<a class="bc-site" href="' . e($href) . '"' . ($k === $ici ? ' aria-current="page"' : '') . '>' . $img . e($s['nom']) . '</a>';
    }
    return '<div class="bc-stopka"><div class="bc-in">'
         . '<p>© ' . e(date('Y')) . ' BuddyCorp. ' . e($droits) . '</p>'
         . '<nav aria-label="' . e($aria) . '">' . implode('<span class="bc-sep" aria-hidden="true">·</span>', $items) . '</nav>'
         . "</div></div>\n";
}
