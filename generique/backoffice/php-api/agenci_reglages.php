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

/**
 * Les indicateurs de résultat. `sens` : 'min' = la cible est un plancher (valeur >= cible), 'max' = un plafond.
 * Chacun a une cible réglable `cible.<indicateur>` (voir WSM_AI_REGLAGES : agent ou poste, nombre >= 0,
 * vide = pas de cible, l'indicateur s'affiche alors sans juger).
 */
const WSM_AI_INDICATEURS = [
    'taches_terminees' => ['nom' => 'Zadania zakończone', 'sens' => 'min', 'unite' => ''],
    'part_approuvee' => ['nom' => 'Odsetek zatwierdzonych', 'sens' => 'min', 'unite' => '%'],
    'part_modifiee' => ['nom' => 'Odsetek zmodyfikowanych', 'sens' => 'max', 'unite' => '%'],
    'delai_validation' => ['nom' => 'Czas walidacji (mediana)', 'sens' => 'max', 'unite' => 'h'],
    'part_echec' => ['nom' => 'Odsetek niepowodzeń', 'sens' => 'max', 'unite' => '%'],
    'cout_moyen' => ['nom' => 'Koszt na zakończone zadanie', 'sens' => 'max', 'unite' => 'kredytów'],
];

const WSM_AI_REGLAGES = [
    'credits_mois' => ['nom' => 'Limit kredytów', 'aide' => 'na miesiąc (abonament) lub na cały okres próbny', 'type' => 'int', 'min' => 0, 'max' => 1000000,
                       'defaut' => null, 'niveaux' => ['agent', 'poste']],
    'seuils'       => ['nom' => 'Progi nastroju budżetu (%)', 'type' => 'seuils', 'min' => 1, 'max' => 100,
                       'defaut' => WSM_AI_SEUILS_DEFAUT, 'niveaux' => ['agent', 'poste']],
    'cible.taches_terminees' => ['nom' => 'Cel: zadania zakończone', 'type' => 'nombre', 'min' => 0, 'max' => 1000000,
                    'defaut' => null, 'niveaux' => ['agent', 'poste']],
    'cible.part_approuvee' => ['nom' => 'Cel: odsetek zatwierdzonych (%)', 'type' => 'nombre', 'min' => 0, 'max' => 100,
                    'defaut' => null, 'niveaux' => ['agent', 'poste']],
    'cible.part_modifiee' => ['nom' => 'Cel: odsetek zmodyfikowanych (%)', 'type' => 'nombre', 'min' => 0, 'max' => 100,
                    'defaut' => null, 'niveaux' => ['agent', 'poste']],
    'cible.delai_validation' => ['nom' => 'Cel: czas walidacji (mediana) (h)', 'type' => 'nombre', 'min' => 0, 'max' => 1000000,
                    'defaut' => null, 'niveaux' => ['agent', 'poste']],
    'cible.part_echec' => ['nom' => 'Cel: odsetek niepowodzeń (%)', 'type' => 'nombre', 'min' => 0, 'max' => 100,
                    'defaut' => null, 'niveaux' => ['agent', 'poste']],
    'cible.cout_moyen' => ['nom' => 'Cel: koszt na zakończone zadanie (kredytów)', 'type' => 'nombre', 'min' => 0, 'max' => 1000000,
                    'defaut' => null, 'niveaux' => ['agent', 'poste']],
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
    if ($d['type'] === 'nombre') {
        // Nombre >= 0, au plus deux décimales ; la virgule vaut le point.
        $v = str_replace(',', '.', $valeur);
        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $v) || (float) $v < $d['min'] || (float) $v > $d['max']) {
            return [false, "$nom : liczba od {$d['min']} do {$d['max']}."];
        }
        return [true, (string) (float) $v];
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

/** Le compte d'une fonction (si_approuvee par défaut, tant que le tableau des fonctions n'a pas le champ). */
function wsm_ai_fonction_compte(array $poste, string $fonctionId): string {
    foreach ((array) ($poste['def']['fonctions'] ?? []) as $f) {
        if (($f['id'] ?? '') === $fonctionId) return (string) ($f['compte'] ?? 'si_approuvee');
    }
    return 'si_approuvee';
}

/**
 * Les résultats d'un poste sur la période du budget, à partir des tâches qui COMPTENT : hors tests, hors fonctions
 * `jamais`, réglées (terminée, refusée, échouée). Une refusée reste dans le compte, la part approuvée, la part en
 * échec et le délai ; `toujours` décide seulement si elle compte comme « terminée » (tâches terminées, coût moyen).
 * Un dénominateur nul donne une valeur null, jamais jugée. CONSOLE SEULEMENT : jamais montré dans l'espace client.
 * @return array{comptees:int,indicateurs:array,humeur:?int,raison:string}
 */
function wsm_ai_resultats(PDO $pdo, array $firma, array $poste, ?int $now = null): array {
    $mois = wsm_ai_periode($firma, $poste, $now)['mois'];
    $in = implode(',', array_fill(0, count($mois), '?'));
    $st = $pdo->prepare("SELECT t.id, t.fonction, t.statut, t.credits, t.a_valider_at, t.action_json,
                                v.decision, v.contenu_final, v.created_at AS decide_at
                         FROM wsm_ai_taches t LEFT JOIN wsm_ai_validations v ON v.tache_id = t.id
                         WHERE t.poste_id = ? AND t.firma_id = ? AND t.test = 0 AND SUBSTR(t.created_at, 1, 7) IN ($in)
                           AND t.statut IN ('terminee', 'refusee', 'echouee')");
    $st->execute(array_merge([(int) $poste['id'], (int) $firma['id']], $mois));
    $terminees = 0; $echecs = 0; $comptees = 0; $credits = 0;
    $approuvees = 0; $refusees = 0; $modifiees = 0; $delais = [];
    foreach ($st->fetchAll() as $t) {
        $compte = wsm_ai_fonction_compte($poste, (string) $t['fonction']);
        if ($compte === 'jamais') continue;
        $comptees++;
        $credits += (int) $t['credits'];
        if ($t['statut'] === 'echouee') { $echecs++; continue; }
        if ($t['statut'] !== 'refusee' || $compte === 'toujours') $terminees++;
        if ($t['decision'] === null) continue;
        if ($t['decision'] === 'refuser') $refusees++;
        if ($t['decision'] === 'approuver') {
            $approuvees++;
            if (wsm_ai_validation_modifiee((string) $t['action_json'], (string) $t['contenu_final'])) $modifiees++;
        }
        if ($t['a_valider_at'] !== null && $t['decide_at'] !== null) {
            $d = (strtotime((string) $t['decide_at']) - strtotime((string) $t['a_valider_at'])) / 3600;
            if ($d >= 0) $delais[] = $d;
        }
    }
    $mediane = null;
    if ($delais) {
        sort($delais);
        $n = count($delais);
        $mediane = $n % 2 ? $delais[intdiv($n, 2)] : ($delais[$n / 2 - 1] + $delais[$n / 2]) / 2;
    }
    $valeurs = [
        'taches_terminees' => (float) $terminees,
        'part_approuvee'   => $approuvees + $refusees > 0 ? 100 * $approuvees / ($approuvees + $refusees) : null,
        'part_modifiee'    => $approuvees > 0 ? 100 * $modifiees / $approuvees : null,
        'delai_validation' => $mediane,
        'part_echec'       => $comptees > 0 ? 100 * $echecs / $comptees : null,
        'cout_moyen'       => $terminees > 0 ? $credits / $terminees : null,
    ];
    $ind = []; $cibles = 0; $atteintes = 0; $fixees = 0;
    foreach (WSM_AI_INDICATEURS as $cle => $def) {
        $r = wsm_ai_reglage($pdo, "cible.$cle", (string) ($poste['agent_kod'] ?? ''), (int) ($poste['id'] ?? 0));
        $cible = ($r['valeur'] !== null && $r['valeur'] !== '') ? (float) $r['valeur'] : null;
        $v = $valeurs[$cle];
        if ($cible !== null) $fixees++;
        $atteint = ($cible === null || $v === null) ? null : ($def['sens'] === 'min' ? $v >= $cible : $v <= $cible);
        if ($atteint !== null) { $cibles++; if ($atteint) $atteintes++; }
        $ind[$cle] = ['valeur' => $v, 'cible' => $cible, 'source' => $r['source'], 'sens' => $def['sens'], 'atteint' => $atteint];
    }
    $raison = $comptees < 5 ? 'za mało danych' : ($cibles === 0 ? ($fixees > 0 ? 'brak ocenianych celów' : 'brak celów') : '');
    return ['comptees' => $comptees, 'indicateurs' => $ind, 'humeur' => $raison === '' ? wsm_ai_humeur_resultat($atteintes, $cibles, $comptees) : null, 'raison' => $raison];
}

/** L'humeur de résultat (1 à 5) : la part des cibles atteintes. Null sans cible ou avec moins de 5 tâches qui comptent. */
function wsm_ai_humeur_resultat(int $atteintes, int $cibles, int $comptees): ?int {
    if ($cibles <= 0 || $comptees < 5) return null;
    $p = $atteintes / $cibles;
    return $p >= 1 ? 1 : ($p >= 0.75 ? 2 : ($p >= 0.5 ? 3 : ($p >= 0.25 ? 4 : 5)));
}

/** Fins de ligne unifiées et espaces de bord retirés, pour comparer un texte proposé et un texte validé (textarea en CRLF). */
function wsm_ai_texte_normalise(string $t): string {
    return trim(str_replace(["\r\n", "\r"], "\n", $t));
}

/** Le texte validé est-il différent du proposé ? wsm_ai_valider coupe le validé à 20000 caractères : coupé, on compare le début. */
function wsm_ai_texte_change(string $propose, string $valide): bool {
    $coupe = mb_strlen($valide) >= 20000;
    $p = wsm_ai_texte_normalise($propose);
    $v = wsm_ai_texte_normalise($valide);
    if ($coupe) $p = mb_substr($p, 0, mb_strlen($v));
    return $p !== $v;
}

/**
 * Une validation approuvée a-t-elle changé ce que l'agent proposait ? Le texte et les appels d'API se comparent
 * séparément : modifiée si l'un des deux a changé. Les appels d'origine sont gardés dans `action_json.appels_proposes`
 * (posé par wsm_ai_valider) et le texte validé d'une tâche à appels dans `action_json.contenu_valide` ; sans eux
 * (validations d'avant), on ne peut pas savoir : non modifiée.
 */
function wsm_ai_validation_modifiee(string $actionJson, string $contenuFinal): bool {
    $action = json_decode($actionJson, true) ?: [];
    $texteFinal = null;
    if (array_key_exists('appels_proposes', $action)) {
        $propose = (array) $action['appels_proposes'];
        if ($propose) {
            $j = json_decode($contenuFinal, true);
            if (is_array($j) && $j !== $propose) return true;
            $texteFinal = isset($action['contenu_valide']) ? (string) $action['contenu_valide'] : null;
        } else {
            $texteFinal = $contenuFinal;
        }
    } elseif (!(array) ($action['appels'] ?? [])) {
        $texteFinal = $contenuFinal;   // tâche de texte seul, validée sans réécriture de l'action
    }
    return $texteFinal !== null && wsm_ai_texte_change((string) ($action['contenu'] ?? ''), $texteFinal);
}
