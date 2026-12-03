<?php
// ============================================================================
//  funkcje.php, les fonctions de la boutique qu'on allume dans la console.
//
//  PDG, 29/11/2026 : « tout est bien sûr disponible dans le back office ».
//  Le design system d'une marque dit ce qui est allumé PAR DÉFAUT (ds.json :
//  « czat », « rozmowa », « motyw_ciemny », « ceny_eur », « tryby ») ; la
//  console (Konfiguracja → Funkcje sklepu) peut l'allumer ou l'éteindre pour
//  CETTE boutique. Le choix vit dans wsm_settings (« funkcja.<clé> » = 1 | 0) ;
//  absent, c'est le design system qui décide. « Comme le design system » se
//  remet d'un clic : la ligne est effacée.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/** Les fonctions, leur nom à l'écran, et ce qu'elles font (une phrase). */
const WSM_FUNKCJE = [
    'czat'         => ['Czat z Troopem', 'Bańka w prawym dolnym rogu: asystent odpowiada klientom (AI, gdy jest klucz Claude; bez klucza, wyszukiwarka Troopa).'],
    'rozmowa'      => ['Umów rozmowę', 'Przycisk w nagłówku: klient zostawia numer, Ty ustalasz godzinę w Kontakty → Rozmowy, 5 min wcześniej dostaje SMS.'],
    'motyw_ciemny' => ['Tryb ciemny', 'Przycisk księżyc / słońce w nagłówku (wymaga ciemnej palety w design systemie).'],
    'ceny_eur'     => ['Ceny w euro', 'Wybór zł | € w menu języka; domyślnie wg kraju klienta. Kurs NBP, w dół do dziesiątek. Płatność zawsze w złotych.'],
    'tryby'        => ['Dwa tryby: Kupuj / Rozwiązania', 'Przełącznik w nagłówku: sklep z wyszukiwarką Troopa albo strona rozwiązań i SaaS.'],
    'agenci'       => ['Agenci AI (Trooper)', 'Sprzedaż agentów AI w abonamencie: przestrzeń klienta /trooper/, okres próbny 14 dni, ekrany „Agenci AI” w konsoli.'],
    'buddycorp'    => ['Linia BuddyCorp', 'Pod stopką: „© BuddyCorp. Wszelkie prawa zastrzeżone.” i linki do MyCobotBuddy, Trooper i The Franchise Buddy, z logo.'],
];

/** Les langues qui affichent l'euro quand le pays du client ne dit rien (sans liste du design system). */
const WSM_FUNKCJE_EUR_DOMYSLNE = ['en', 'de', 'fr', 'nl'];

/** Tous les choix de la console, lus une fois par requête. @return array<string,string> */
function wsm_funkcje_wszystkie(PDO $pdo): array {
    static $cache = [];
    $k = spl_object_id($pdo);
    if (isset($cache[$k])) return $cache[$k];
    $out = [];
    try {
        foreach ($pdo->query("SELECT cle, val FROM wsm_settings WHERE cle LIKE 'funkcja.%'")->fetchAll() ?: [] as $r) {
            $out[substr((string) $r['cle'], 8)] = (string) $r['val'];
        }
    } catch (Throwable $e) { /* base sans table : le design system décide */ }
    return $cache[$k] = $out;
}

/** Le choix de la console pour une fonction : true / false, ou null (= comme le design system). */
function wsm_funkcja(PDO $pdo, string $k): ?bool {
    $v = wsm_funkcje_wszystkie($pdo)[$k] ?? null;
    return $v === null ? null : $v === '1';
}

/** Les langues « euro » choisies dans la console (vide = celles du design system). */
function wsm_funkcja_eur_langs(PDO $pdo): array {
    $v = wsm_funkcje_wszystkie($pdo)['ceny_eur_langs'] ?? '';
    return $v === '' ? [] : array_values(array_filter(explode(',', $v), fn($l) => preg_match('/^[a-z]{2}$/', $l)));
}

/**
 * Écrit un choix. $stan : true / false, ou null pour revenir au design system.
 * @return array{0:bool,1:string}
 */
function wsm_funkcja_zapisz(PDO $pdo, string $k, ?bool $stan, string $kto): array {
    if (!isset(WSM_FUNKCJE[$k])) return [false, 'Nieznana funkcja.'];
    $cle = 'funkcja.' . $k;
    $pdo->prepare("DELETE FROM wsm_settings WHERE cle = ?")->execute([$cle]);
    if ($stan !== null) {
        $pdo->prepare("INSERT INTO wsm_settings (cle, val, secret, updated_at, updated_by) VALUES (?,?,0,?,?)")
            ->execute([$cle, $stan ? '1' : '0', date('Y-m-d H:i:s'), mb_substr($kto, 0, 120)]);
    }
    return [true, WSM_FUNKCJE[$k][0] . ', ' . ($stan === null ? 'jak w design systemie' : ($stan ? 'włączone' : 'wyłączone')) . '.'];
}

/** Les langues « euro » (codes à deux lettres) ; vide = celles du design system. */
function wsm_funkcja_eur_langs_zapisz(PDO $pdo, array $langs, string $kto): void {
    $langs = array_values(array_unique(array_filter(array_map('strval', $langs), fn($l) => preg_match('/^[a-z]{2}$/', $l))));
    $pdo->prepare("DELETE FROM wsm_settings WHERE cle = 'funkcja.ceny_eur_langs'")->execute();
    if ($langs) {
        $pdo->prepare("INSERT INTO wsm_settings (cle, val, secret, updated_at, updated_by) VALUES ('funkcja.ceny_eur_langs',?,0,?,?)")
            ->execute([implode(',', $langs), date('Y-m-d H:i:s'), mb_substr($kto, 0, 120)]);
    }
}
