<?php
// ============================================================================
//  agenci_reglages.php, les RÉGLAGES FINS par niveau (Trooper).
//
//  Un réglage se pose au niveau de l'agent (catalogue, pour tous les clients)
//  ou d'un poste (un agent chez un client), qui remplace l'agent champ par
//  champ. Une valeur vide efface la ligne : on retombe sur l'héritage. La
//  console dit toujours d'où vient la valeur effective : « stanowisko » (le
//  poste), « katalog » (l'agent), « domyślne » (aucune ligne).
//
//  Chargé par agenci.php (qui fournit wsm_ai_maintenant, wsm_ai_journal).
// ============================================================================
declare(strict_types=1);

const WSM_AI_SEUILS_DEFAUT = '50,80,90,100';

const WSM_AI_REGLAGES = [
    'credits_mois' => ['nom' => 'Limit kredytów na miesiąc', 'type' => 'int', 'min' => 0, 'max' => 1000000,
                       'defaut' => null, 'niveaux' => ['agent', 'poste']],
    'seuils'       => ['nom' => 'Progi nastroju budżetu (%)', 'type' => 'seuils', 'min' => 1, 'max' => 100,
                       'defaut' => WSM_AI_SEUILS_DEFAUT, 'niveaux' => ['agent', 'poste']],
];

/** Crée la table des réglages sur une base d'avant (idempotent). */
function wsm_ai_reglages_pret(PDO $pdo): void {
    if (!wsm_table_exists($pdo, 'wsm_ai_reglages')) wsm_apply_schema($pdo);
}

/** Valide et normalise une valeur selon le type du réglage. @return array{0:bool,1:string} [ok, valeur normalisée ou message] */
function wsm_ai_reglage_valider(string $cle, string $valeur): array {
    $d = WSM_AI_REGLAGES[$cle];
    $nom = $d['nom'];
    $valeur = trim($valeur);
    if ($d['type'] === 'int') {
        if (!preg_match('/^\d{1,9}$/', $valeur) || (int) $valeur < $d['min'] || (int) $valeur > $d['max']) {
            return [false, "$nom : wartość od {$d['min']} do {$d['max']}."];
        }
        return [true, (string) (int) $valeur];
    }
    if ($d['type'] === 'seuils') {
        $parts = explode(',', $valeur);
        $out = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if (substr($p, -1) === '%') $p = trim(substr($p, 0, -1));
            if (!preg_match('/^\d{1,3}$/', $p)) return [false, "$nom : cztery liczby oddzielone przecinkami."];
            $out[] = (int) $p;
        }
        $ok = count($out) === 4;
        foreach ($out as $i => $n) {
            if ($n < $d['min'] || $n > $d['max'] || ($i > 0 && $n <= $out[$i - 1])) $ok = false;
        }
        if (!$ok) return [false, "$nom : cztery rosnące liczby od {$d['min']} do {$d['max']}."];
        return [true, implode(',', $out)];
    }
    return [true, mb_substr($valeur, 0, 1000)];   // texte
}

/** La valeur effective d'un réglage et sa source : poste, sinon agent, sinon défaut. */
function wsm_ai_reglage(PDO $pdo, string $cle, string $agentKod, int $posteId = 0): array {
    $defaut = ['valeur' => WSM_AI_REGLAGES[$cle]['defaut'] ?? null, 'source' => 'domyślne'];
    if (!isset(WSM_AI_REGLAGES[$cle])) return $defaut;
    $cibles = [];
    if ($posteId > 0) $cibles[] = ['poste', (string) $posteId, 'stanowisko'];
    if ($agentKod !== '') $cibles[] = ['agent', $agentKod, 'katalog'];
    try {
        $st = $pdo->prepare("SELECT valeur FROM wsm_ai_reglages WHERE niveau = ? AND cible = ? AND cle = ?");
        foreach ($cibles as [$niveau, $cible, $source]) {
            $st->execute([$niveau, $cible, $cle]);
            $v = $st->fetchColumn();
            if ($v !== false) return ['valeur' => (string) $v, 'source' => $source];
        }
    } catch (Throwable $e) { /* base d'avant les réglages : le défaut */ }
    return $defaut;
}

/** Écrit un réglage ; null ou '' supprime la ligne (retour à l'héritage). @return array{0:bool,1:string} */
function wsm_ai_reglage_ecrire(PDO $pdo, string $niveau, string $cible, string $cle, ?string $valeur, string $kto): array {
    if (!isset(WSM_AI_REGLAGES[$cle])) return [false, 'Nieznane ustawienie.'];
    $d = WSM_AI_REGLAGES[$cle];
    if (!in_array($niveau, $d['niveaux'], true)) return [false, $d['nom'] . ' : ten poziom nie jest dostępny.'];
    if ($cible === '') return [false, $d['nom'] . ' : brak celu.'];
    $vide = $valeur === null || trim($valeur) === '';
    if (!$vide) {
        [$ok, $v] = wsm_ai_reglage_valider($cle, (string) $valeur);
        if (!$ok) return [false, $v];
    }
    wsm_ai_reglages_pret($pdo);
    $pdo->prepare("DELETE FROM wsm_ai_reglages WHERE niveau = ? AND cible = ? AND cle = ?")->execute([$niveau, $cible, $cle]);
    if (!$vide) {
        $pdo->prepare("INSERT INTO wsm_ai_reglages (niveau, cible, cle, valeur, updated_at, updated_by) VALUES (?,?,?,?,?,?)")
            ->execute([$niveau, $cible, $cle, $v, wsm_ai_maintenant(), mb_substr($kto, 0, 200)]);
    }
    // Le journal d'un poste va à son entreprise ; agent et global, à 0.
    $firmaId = 0;
    if ($niveau === 'poste') {
        $st = $pdo->prepare("SELECT firma_id FROM wsm_ai_postes WHERE id = ?");
        $st->execute([(int) $cible]);
        $firmaId = (int) $st->fetchColumn();
    }
    wsm_ai_journal($pdo, $firmaId, $kto, 'reglage', "$niveau:$cible:$cle=" . ($vide ? '' : $v));
    return [true, $d['nom'] . ($vide ? ' : dziedziczone.' : " : $v.")];
}

/**
 * Le plafond de crédits effectif d'un poste. Le réglage du poste vaut toujours (décision explicite pour ce client).
 * Celui de l'agent est un chiffre MENSUEL : il ne vaut que pour un poste sous abonnement, jamais pour un essai
 * (sinon il contournerait essai_credits). Sinon, la valeur copiée à la création du poste.
 */
function wsm_ai_plafond(PDO $pdo, array $poste): int {
    $r = wsm_ai_reglage($pdo, 'credits_mois', (string) ($poste['agent_kod'] ?? ''), (int) ($poste['id'] ?? 0));
    $applicable = $r['source'] === 'stanowisko' || ($r['source'] === 'katalog' && ($poste['origine'] ?? '') === 'abonnement');
    return ($applicable && $r['valeur'] !== null) ? (int) $r['valeur'] : (int) ($poste['credits_mois'] ?? 0);
}

/** Les quatre seuils d'humeur (en %) effectifs d'un poste. @return int[] */
function wsm_ai_seuils(PDO $pdo, array $poste): array {
    $r = wsm_ai_reglage($pdo, 'seuils', (string) ($poste['agent_kod'] ?? ''), (int) ($poste['id'] ?? 0));
    [$ok, $v] = wsm_ai_reglage_valider('seuils', (string) $r['valeur']);
    if (!$ok) $v = WSM_AI_SEUILS_DEFAUT;   // valeur abîmée en base : le défaut
    return array_map('intval', explode(',', $v));
}

/** L'humeur de budget (1 ravi à 5 épuisé) : le rang du ratio de consommation parmi les quatre seuils. */
function wsm_ai_humeur_budget(float $ratio, array $seuils): int {
    $h = 1;
    foreach (array_slice(array_values($seuils), 0, 4) as $s) {
        if ($ratio < $s / 100) return $h;
        $h++;
    }
    return 5;
}
