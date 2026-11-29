<?php
// ============================================================================
//  kurs.php — le cours de l'euro (NBP) et les prix affichés en euros.
//
//  LA DÉCISION (PDG, 29/11/2026) : dans les langues étrangères que la boutique
//  désigne (design system → « ceny_eur »), les prix s'affichent en EUROS, au
//  cours moyen de la Banque nationale de Pologne (NBP, table A), ARRONDIS
//  TOUJOURS VERS LE BAS à la dizaine : 21 404,76 € s'affiche 21 400 €. Sous
//  10 €, la dizaine donnerait zéro : on arrondit alors à l'euro (7,80 € → 7 €).
//  L'arrondi ne joue jamais contre le client.
//
//  LE PAIEMENT RESTE EN ZŁOTYS. Commandes, Stripe, factures et KSeF ne
//  connaissent que le złoty ; les pages où l'on paie montrent donc le montant
//  réellement prélevé, en złotys, à côté de son équivalent en euros.
//
//  JAMAIS DE COURS INVENTÉ. Le cours vient de l'API publique du NBP ; il est
//  gardé en base (wsm_settings, « kurs.eur ») et rafraîchi par la tâche
//  planifiée (kolejka.php). Pas de cours connu, ou un cours de plus de dix
//  jours (le NBP publie chaque jour ouvré) : la boutique reste en złotys.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/db.php';

const WSM_KURS_URL = 'https://api.nbp.pl/api/exchangerates/rates/a/eur/?format=json';
const WSM_KURS_CLE = 'kurs.eur';
/** On redemande le cours toutes les six heures : le NBP le publie vers midi. */
const WSM_KURS_ODSWIEZ_S = 21600;
/** Au-delà, le cours est trop vieux pour qu'on affiche un prix avec. */
const WSM_KURS_MAX_DNI = 10;

/**
 * Le cours gardé en base, s'il est utilisable.
 * @return array{mid:float, data:string, pobrano:int}|null
 */
function wsm_kurs_get(PDO $pdo): ?array {
    static $cache = [];
    $k = spl_object_id($pdo);
    if (array_key_exists($k, $cache)) return $cache[$k];
    $cache[$k] = null;
    try {
        $st = $pdo->prepare("SELECT val FROM wsm_settings WHERE cle = ?");
        $st->execute([WSM_KURS_CLE]);
        $v = json_decode((string) $st->fetchColumn(), true);
    } catch (Throwable $e) { return null; }
    if (!is_array($v) || !is_numeric($v['mid'] ?? null) || (float) $v['mid'] <= 0) return null;
    $data = (string) ($v['data'] ?? '');
    $ts = strtotime($data);
    if (!$ts || $ts < time() - WSM_KURS_MAX_DNI * 86400) return null;
    return $cache[$k] = ['mid' => (float) $v['mid'], 'data' => $data, 'pobrano' => (int) ($v['pobrano'] ?? 0)];
}

/** Le transport HTTP, remplaçable dans les tests. */
function wsm_kurs_http(?callable $set = null): callable {
    static $f = null;
    if ($set !== null) $f = $set;
    return $f ?? static function (string $url): array {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4,
                                CURLOPT_HTTPHEADER => ['Accept: application/json'], CURLOPT_USERAGENT => 'wsm-sklep/1.0']);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, is_string($body) ? $body : ''];
    };
}

/**
 * Redemande le cours au NBP si le nôtre a plus de six heures (ou si $force).
 * Une réponse illisible ne remplace JAMAIS un cours connu.
 * @return array{0:bool, 1:string}
 */
function wsm_kurs_odswiez(PDO $pdo, bool $force = false): array {
    try {
        $st = $pdo->prepare("SELECT val FROM wsm_settings WHERE cle = ?");
        $st->execute([WSM_KURS_CLE]);
        $old = json_decode((string) $st->fetchColumn(), true);
    } catch (Throwable $e) { return [false, 'brak tabeli wsm_settings']; }
    if (!$force && is_array($old) && (int) ($old['pobrano'] ?? 0) > time() - WSM_KURS_ODSWIEZ_S) return [true, 'kurs aktualny'];

    try { [$code, $body] = (wsm_kurs_http())(WSM_KURS_URL); }
    catch (Throwable $e) { return [false, 'NBP: ' . $e->getMessage()]; }
    $j = json_decode((string) $body, true);
    $r = is_array($j) ? ($j['rates'][0] ?? null) : null;
    $mid = is_array($r) ? (float) ($r['mid'] ?? 0) : 0.0;
    $data = is_array($r) ? (string) ($r['effectiveDate'] ?? '') : '';
    // Un euro entre 2 et 8 złotys : hors de là, c'est une réponse fausse, pas un cours.
    if ($code !== 200 || $mid < 2 || $mid > 8 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
        return [false, 'NBP: nieczytelna odpowiedź (HTTP ' . $code . ')'];
    }
    $val = json_encode(['mid' => $mid, 'data' => $data, 'tabela' => (string) ($r['no'] ?? ''), 'pobrano' => time()]);
    try {
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM wsm_settings WHERE cle = ?")->execute([WSM_KURS_CLE]);
        $pdo->prepare("INSERT INTO wsm_settings (cle, val, secret, updated_at, updated_by) VALUES (?,?,0,?,?)")
            ->execute([WSM_KURS_CLE, $val, date('Y-m-d H:i:s'), 'NBP']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [false, 'zapis kursu: ' . $e->getMessage()];
    }
    return [true, sprintf('1 EUR = %.4f PLN (NBP, %s)', $mid, $data)];
}

/**
 * Le prix en euros ENTIERS : cours NBP, arrondi vers le bas à la dizaine
 * (à l'euro sous 10 €). 8 990 000 grosze à 4,20 → 21 404,76 € → 21 400.
 */
function wsm_kurs_eur(int $grosze, float $mid): int {
    if ($grosze <= 0 || $mid <= 0) return 0;
    $eur = (int) floor($grosze / 100 / $mid + 1e-9);
    return $eur >= 10 ? intdiv($eur, 10) * 10 : $eur;
}
