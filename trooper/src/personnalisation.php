<?php
// Trooper — ce que le back office règle sans toucher au code (29/11/2026, Sam : « un vrai back office complet et super
// paramétrable, avec les humeurs, les danses… ») : les postes (la matrice TR_ROLES, ses mots), les humeurs (les noms des
// cinq bilans, crier ou non), la danse (seuil, durée, quand, quelles danses, le texte). Les valeurs du code sont les
// valeurs par défaut ; le back office ne garde que ce qu'il change (réglages postes, humeurs, danse, en JSON).
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les postes tels que réglés : id => [nom, code du portrait, prend, lit, rend compte de, échelle], actifs seulement. */
/** Les noms d'origine d'avant (un nom enregistré identique au back office n'était pas un choix). */
const TR_NOMS_ANCIENS = ['recruteur' => ['Recruteur']];

function tr_roles(bool $tous = false): array {
    $r = json_decode((string) tr_reglage('postes', '{}'), true) ?: [];
    $out = [];
    foreach (TR_ROLES as $id => [$nom, $code, $prend, $lit, $compte, $echelle]) {
        $o = is_array($r[$id] ?? null) ? $r[$id] : [];
        if (!$tous && isset($o['actif']) && !$o['actif']) continue;
        // un nom d'avant, enregistré tel quel au back office, suit le nouveau nom d'origine (29/11/2026, Sam : « changer le
        // recruteur en Spécialiste R.H. ») ; un nom vraiment choisi par le PDG est gardé
        if (in_array($o['nom'] ?? null, TR_NOMS_ANCIENS[$id] ?? [], true)) unset($o['nom']);
        $t = static fn(string $k, string $d) => isset($o[$k]) && is_string($o[$k]) && trim($o[$k]) !== '' ? trim($o[$k]) : $d;
        $out[$id] = [$t('nom', $nom), $code, $t('prend', $prend), $t('lit', $lit), $t('compte', $compte), $t('echelle', $echelle)];
    }
    return $out;
}

/** Les postes pour le back office : chaque champ, sa valeur par défaut, les mots, actif. */
function tr_postes_bo(): array {
    $r = json_decode((string) tr_reglage('postes', '{}'), true) ?: [];
    $reg = tr_roles(true);
    $out = [];
    foreach (TR_ROLES as $id => $d) {
        $o = is_array($r[$id] ?? null) ? $r[$id] : [];
        $out[] = ['id' => $id, 'code' => $d[1], 'nom' => $reg[$id][0], 'prend' => $reg[$id][2], 'lit' => $reg[$id][3], 'compte' => $reg[$id][4],
            'echelle' => $reg[$id][5], 'mots' => (string) ($o['mots'] ?? ''), 'actif' => !isset($o['actif']) || (bool) $o['actif'],
            'defaut' => ['nom' => $d[0], 'prend' => $d[2], 'lit' => $d[3], 'compte' => $d[4], 'echelle' => $d[5]],
            'portrait' => sprintf('metiers/trooper_M04-direction_%s_%s_H2-content.svg', $d[1], $id)];
    }
    return $out;
}

function tr_poste_ecrire(string $id, array $in): void {
    if (!isset(TR_ROLES[$id])) throw new InvalidArgumentException(tr_t('poste inconnu'));
    $r = json_decode((string) tr_reglage('postes', '{}'), true) ?: [];
    $o = [];
    foreach (['nom' => 60, 'prend' => 400, 'lit' => 300, 'compte' => 300, 'echelle' => 300] as $k => $max) {
        $v = trim((string) ($in[$k] ?? ''));
        if (mb_strlen($v) > $max) throw new InvalidArgumentException(tr_t('%s : %d caractères au plus', $k, $max));
        if ($v !== '') $o[$k] = $v;
    }
    $mots = trim((string) ($in['mots'] ?? ''));
    if (mb_strlen($mots) > 600 || preg_match('/[<>\\\\\/()\[\]{}|^$*+?]/u', $mots)) throw new InvalidArgumentException(tr_t('mots : des mots séparés par des virgules (600 caractères au plus, sans symboles)'));
    if ($mots !== '') $o['mots'] = $mots;
    $o['actif'] = !array_key_exists('actif', $in) || (bool) $in['actif'];
    $r[$id] = $o;
    tr_reglage_ecrire('postes', json_encode($r, JSON_UNESCAPED_UNICODE));
}

/** Allume ou coupe un poste (l'étape « agents » de Bienvenue, lot 3, Task 8) : seul `actif` change dans le réglage
 *  `postes`, ses autres champs (nom, mots, textes) restent. Un poste inconnu : InvalidArgumentException, rien d'écrit. */
function tr_poste_activer(string $id, bool $actif): void {
    if (!isset(TR_ROLES[$id])) throw new InvalidArgumentException(tr_t('poste inconnu'));
    $r = json_decode((string) tr_reglage('postes', '{}'), true);
    $r = is_array($r) ? $r : [];
    $r[$id] = (is_array($r[$id] ?? null) ? $r[$id] : []);
    $r[$id]['actif'] = $actif;
    tr_reglage_ecrire('postes', json_encode($r, JSON_UNESCAPED_UNICODE));
}

/** Les mots qui font deviner un poste : ceux du code, plus ceux du back office (une liste de mots). */
function tr_roles_mots(): array {
    $r = json_decode((string) tr_reglage('postes', '{}'), true) ?: [];
    $actifs = tr_roles();
    $out = [];
    foreach (TR_ROLES_MOTS as $id => $re) {
        if (!isset($actifs[$id])) continue;
        $out[$id] = [$re];
        $mots = array_filter(array_map(static fn($m) => preg_quote(mb_strtolower(trim($m)), '/'), explode(',', (string) ($r[$id]['mots'] ?? ''))), static fn($m) => $m !== '');
        if ($mots) $out[$id][] = '/\b(' . implode('|', $mots) . ')\b/u';
    }
    return $out;
}

/** Les humeurs : les noms des cinq bilans (H1 très content … H5 pas content du tout) et ce que Troop a le droit de faire. */
const TR_HUMEURS_DEFAUT = ['bilans' => [1 => 'très content', 2 => 'content', 3 => 'neutre', 4 => 'pas content', 5 => 'pas content du tout']];

function tr_humeurs(): array {
    $r = json_decode((string) tr_reglage('humeurs', '{}'), true) ?: [];
    $b = TR_HUMEURS_DEFAUT['bilans'];
    foreach ($b as $n => $d) if (isset($r['bilans'][$n]) && is_string($r['bilans'][$n]) && trim($r['bilans'][$n]) !== '') $b[$n] = mb_substr(trim($r['bilans'][$n]), 0, 40);
    $crier = tr_un("SELECT actif FROM ai_tro_regles WHERE client_id = ? AND cle = 'crier' LIMIT 1", [tr_client()]);
    return ['bilans' => $b, 'crier' => $crier ? (bool) $crier['actif'] : false, 'slugs' => TR_BILANS];
}

function tr_humeurs_ecrire(array $in): void {
    $b = [];
    foreach (TR_HUMEURS_DEFAUT['bilans'] as $n => $d) {
        $v = trim((string) ($in['bilans'][$n] ?? $in['bilans'][(string) $n] ?? ''));
        if (mb_strlen($v) > 40) throw new InvalidArgumentException(tr_t('un nom d\'humeur : 40 caractères au plus'));
        if ($v !== '' && $v !== $d) $b[$n] = $v;
    }
    tr_reglage_ecrire('humeurs', json_encode(['bilans' => $b], JSON_UNESCAPED_UNICODE));
    if (array_key_exists('crier', $in)) {
        $r = tr_un("SELECT type, texte FROM ai_tro_regles WHERE client_id = ? AND cle = 'crier' LIMIT 1", [tr_client()]);
        if ($r) tr_regle_ecrire((string) $r['type'], 'crier', (string) $r['texte'], 'pdg', 'back office : crier ' . ($in['crier'] ? 'oui' : 'non'), null, (bool) $in['crier']);
    }
}

/** La danse (« si on dépasse les 100 %, un Trooper dansant », « 5 s en plein écran », « rajouter 100 % objectif »). */
const TR_DANSES = ['01_twist', '02_moonwalk', '03_disco', '04_robot', '05_vague', '06_floss', '07_dab', '08_electro', '09_toupie', '10_slow'];
const TR_DANSE_DEFAUT = ['actif' => true, 'seuil' => 100, 'duree' => 5, 'ouverture' => true, 'salut' => true, 'danses' => TR_DANSES, 'texte' => "de l'objectif du jour"];

function tr_danse_cfg(): array {
    $r = json_decode((string) tr_reglage('danse', '{}'), true) ?: [];
    $c = TR_DANSE_DEFAUT;
    foreach (['actif', 'ouverture', 'salut'] as $k) if (isset($r[$k])) $c[$k] = (bool) $r[$k];
    if (isset($r['seuil']) && is_numeric($r['seuil'])) $c['seuil'] = max(50, min(300, (int) $r['seuil']));
    if (isset($r['duree']) && is_numeric($r['duree'])) $c['duree'] = max(2, min(30, (int) $r['duree']));
    if (isset($r['danses']) && is_array($r['danses'])) { $d = array_values(array_intersect(TR_DANSES, $r['danses'])); if ($d) $c['danses'] = $d; }
    if (isset($r['texte']) && is_string($r['texte'])) $c['texte'] = mb_substr(trim($r['texte']), 0, 60);
    return $c;
}

function tr_danse_ecrire(array $in): void {
    if (isset($in['danses']) && (!is_array($in['danses']) || !array_intersect(TR_DANSES, $in['danses']))) throw new InvalidArgumentException(tr_t('au moins une danse'));
    if (isset($in['seuil']) && (!is_numeric($in['seuil']) || $in['seuil'] < 50 || $in['seuil'] > 300)) throw new InvalidArgumentException(tr_t('seuil : de 50 à 300 %'));
    if (isset($in['duree']) && (!is_numeric($in['duree']) || $in['duree'] < 2 || $in['duree'] > 30)) throw new InvalidArgumentException(tr_t('durée : de 2 à 30 secondes'));
    $c = array_intersect_key(array_merge(tr_danse_cfg(), $in), TR_DANSE_DEFAUT);
    tr_reglage_ecrire('danse', json_encode($c, JSON_UNESCAPED_UNICODE));
}

/** Troop danse-t-il pour ce chiffre, à ce moment (ouverture ou salut) ? */
function tr_danse_pour(?array $objectif, string $moment): bool {
    $c = tr_danse_cfg();
    return $objectif !== null && $c['actif'] && !empty($c[$moment]) && (int) $objectif['pct'] >= $c['seuil'];
}
