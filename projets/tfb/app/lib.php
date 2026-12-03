<?php
// The Franchise Buddy, ce que partagent les points d'entrée du site (demande.php public,
// prive/demandes.php) : la base du projet, les tarifs et le calcul du devis.
// Posé par wsm dans _wsb/app/ (projet_wsb_depot) ; jamais servi seul.
declare(strict_types=1);
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }

const TFB_PAYS = ['BE' => 'Belgique', 'FR' => 'France', 'LU' => 'Luxembourg', 'NL' => 'Pays-Bas'];

function tfb_pdo(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $f = (string) (getenv('PROJET_CONFIG') ?: ($_SERVER['PROJET_CONFIG'] ?? ''));
    $c = $f !== '' && is_file($f) ? (include $f) : null;
    if (!is_array($c)) { tfb_json(['error' => 'config'], 500); exit; }
    $pdo = new PDO((string) $c['dsn'], (string) ($c['user'] ?? ''), (string) ($c['pass'] ?? ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    return $pdo;
}

function tfb_json($v, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($v, JSON_UNESCAPED_UNICODE);
}

/** Les tarifs du site (assets/tarifs.json, à la racine du site : _wsb/app → ../../assets). */
function tfb_tarifs(): array {
    static $t = null;
    if ($t !== null) return $t;
    $t = json_decode((string) @file_get_contents(dirname(__DIR__, 2) . '/assets/tarifs.json'), true);
    if (!is_array($t) || !isset($t['formules'], $t['modules'], $t['materiel'], $t['services'])) { tfb_json(['error' => 'tarifs'], 500); exit; }
    return $t;
}

/**
 * Le devis d'un panier envoyé par le site, recalculé ici avec les tarifs (le navigateur
 * n'envoie que des choix, jamais un montant) : la même règle que assets/site.js.
 * Montants en centimes ; 'mensuel' et 'recurrent' à null pour la formule sur devis.
 */
function tfb_devis(array $p, array $T): array {
    $par = fn(array $l) => array_column($l, null, 'k');
    $formules = $par($T['formules']);
    $pdv = max(1, min(9999, (int) ($p['pdv'] ?? 1)));
    $k = (string) ($p['formule'] ?? '');
    $f = $formules[$k] ?? null;
    // Le nombre de points de vente choisit la formule possible (Starter jusqu'à 9, Pro jusqu'à 49).
    if ($f && $f['max'] !== null && $pdv > (int) $f['max']) {
        foreach ($T['formules'] as $g) if ($g['max'] === null || (int) $g['max'] >= $pdv) { $f = $g; break; }
    }
    $an = ($p['facturation'] ?? '') === 'annee';
    $lignes = []; $mois = 0; $une = 0; $surDevis = false;
    if ($f) {
        if ($f['prix'] === null) $surDevis = true; else $mois += (int) $f['prix'] * 100 * $pdv;
        $lignes[] = ['type' => 'formule', 'k' => $f['k'], 'nom' => 'Formule ' . $f['nom'], 'qte' => $pdv, 'unit' => $f['prix'] === null ? null : (int) $f['prix'] * 100];
    }
    $choix = fn(string $g) => is_array($p[$g] ?? null) ? $p[$g] : [];
    foreach ($T['modules'] as $m) {
        if (empty($choix('modules')[$m['k']]) || ($f && in_array($f['k'], (array) ($m['inclus'] ?? []), true))) continue;
        $mois += (int) $m['prix'] * 100 * $pdv;
        $lignes[] = ['type' => 'module', 'k' => $m['k'], 'nom' => $m['nom'], 'qte' => $pdv, 'unit' => (int) $m['prix'] * 100];
    }
    foreach ($T['materiel'] as $m) {
        $q = max(0, min(99, (int) ($choix('materiel')[$m['k']] ?? 0)));
        if (!$q) continue;
        $une += (int) $m['prix'] * 100 * $q;
        $lignes[] = ['type' => 'materiel', 'k' => $m['k'], 'nom' => $m['nom'], 'qte' => $q, 'unit' => (int) $m['prix'] * 100];
    }
    foreach ($T['services'] as $s) {
        if (empty($choix('services')[$s['k']])) continue;
        $une += (int) $s['prix'] * 100;
        $lignes[] = ['type' => 'service', 'k' => $s['k'], 'nom' => $s['nom'], 'qte' => 1, 'unit' => (int) $s['prix'] * 100];
    }
    $off = (int) ($T['annuel_mois_offerts'] ?? 0);
    return [
        'formule' => $f['k'] ?? '',
        'pdv' => $pdv,
        'facturation' => $an ? 'annee' : 'mois',
        'mensuel' => $surDevis ? null : $mois,
        'recurrent' => $surDevis ? null : ($an ? $mois * (12 - $off) : $mois),
        'unique' => $une,
        'lignes' => $lignes,
    ];
}

/** « 1 290,00 € » (centimes → euros) */
function tfb_eur(?int $c): string {
    return $c === null ? 'Sur devis' : number_format($c / 100, 2, ',', ' ') . ' €';
}
