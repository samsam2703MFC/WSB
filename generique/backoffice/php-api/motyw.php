<?php
// ============================================================================
//  motyw.php — clair, sombre ou comme le système, pour le siège ET toutes les
//  consoles (client, 28.11.2026 : « fond clair ou dark, avec un toggle, type
//  Apple »). Trois choix, comme Réglages › Apparence sur un Mac :
//
//    jasny   clair          ciemny  sombre          auto  celui du système
//
//  Le choix vit dans un cookie (un an) et se pose sur <html data-motyw="…">
//  AVANT le premier pixel : pas de flash blanc en mode sombre. Les feuilles
//  (siege.css, apple.css) font le reste avec light-dark() et color-scheme.
//  Sans script, le sélecteur est fait de liens « ?motyw=… » que le serveur
//  traite ici ; avec script, il bascule sur place sans recharger.
// ============================================================================
declare(strict_types=1);

const WSB_MOTYWY = ['jasny' => 'Jasny', 'ciemny' => 'Ciemny', 'auto' => 'Auto'];
const WSB_MOTYW_COOKIE = 'wsb_motyw';

/** Le thème choisi (auto si rien n'a été choisi). */
function wsb_motyw(): string {
    $m = (string) ($_COOKIE[WSB_MOTYW_COOKIE] ?? '');
    return isset(WSB_MOTYWY[$m]) ? $m : 'auto';
}

/** « ?motyw=ciemny » : retient le choix et revient sur la même page, sans le paramètre. */
function wsb_motyw_z_adresu(): void {
    $m = (string) ($_GET['motyw'] ?? '');
    if (!isset(WSB_MOTYWY[$m]) || headers_sent()) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    setcookie(WSB_MOTYW_COOKIE, $m, ['expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax', 'secure' => $https]);
    $_COOKIE[WSB_MOTYW_COOKIE] = $m;
    $q = $_GET; unset($q['motyw']);
    $sciezka = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    header('Location: ' . ($sciezka !== '' ? $sciezka : './') . ($q ? '?' . http_build_query($q) : ''), true, 303);
    exit;
}

/** Le sélecteur (contrôle segmenté) : soleil, lune, auto. */
function wsb_motyw_przelacznik(): string {
    $ik = [
        'jasny'  => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6l1.4 1.4M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/>',
        'ciemny' => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/>',
        'auto'   => '<circle cx="12" cy="12" r="8.5"/><path d="M12 3.5v17A8.5 8.5 0 0 0 12 3.5z" fill="currentColor"/>',
    ];
    $q = $_GET; $obecny = wsb_motyw();
    $o = '<div class="motyw" role="group" aria-label="Wygląd">';
    foreach (WSB_MOTYWY as $k => $l) {
        $q['motyw'] = $k;
        $o .= '<a href="?' . htmlspecialchars(http_build_query($q), ENT_QUOTES) . '" data-motyw="' . $k . '" title="' . $l . '"'
            . ' aria-label="Wygląd: ' . $l . '" aria-pressed="' . ($k === $obecny ? 'true' : 'false') . '">'
            . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . $ik[$k] . '</svg></a>';
    }
    return $o . '</div>';
}
