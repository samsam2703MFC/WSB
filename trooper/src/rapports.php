<?php
// Trooper — les rapports des postes (29/11/2026, Sam : « il faut un système de reporting : une fois par semaine le
// community manager, etc., l'assistant tous les jours, ou à la demande »).
//
//  - Chaque poste a son rythme (TR_RAPPORTS_DEFAUT, réglé au back office → Rapports) : jamais, chaque jour, chaque semaine
//    (un jour), chaque mois (un jour du mois), à une heure ; et toujours « à la demande » (bouton, ou « fais le rapport du
//    community manager » à Troop : outil lancer_rapport).
//  - Un rapport = une mission de fond (genre « rapport ») : un sous-agent lit les données avec ses outils, suit la fiche du
//    poste (KPI, méthode, ton, ses 5 humeurs), peut joindre un graphique, et rend son rapport, son résumé et son bilan.
//  - Il arrive dans l'onglet Questions comme une réponse du poste (son portrait, son humeur, le détail, les graphiques).
//  - L'heure venue, il part tout seul : le cron du serveur (worker.php rapports, toutes les 5 minutes, posé par
//    bin/deploy_verifier.sh) et, en secours, l'ouverture de Troop par le PDG. Un rapport en retard de plus de 6 h est sauté
//    (pas de rattrapage la nuit) ; au-delà de 70 % du budget du jour, il attend le prochain créneau.
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_RAPPORT_FREQUENCES = ['jamais' => 'Jamais (à la demande)', 'jour' => 'Chaque jour', 'semaine' => 'Chaque semaine', 'mois' => 'Chaque mois'];
/** Les fréquences au back office, dans la langue de la personne (lot 3) ; en français, TR_RAPPORT_FREQUENCES. */
function tr_rapport_frequences_libelles(): array {
    return ['jamais' => tr_t('Jamais (à la demande)'), 'jour' => tr_t('Chaque jour'), 'semaine' => tr_t('Chaque semaine'), 'mois' => tr_t('Chaque mois')];
}
const TR_JOURS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];
/** Le rythme de départ (Sam : « une fois par semaine le community manager, l'assistant tous les jours ») ; les heures sont décalées. */
const TR_RAPPORTS_DEFAUT = [
    'assistant-direction'   => ['frequence' => 'jour', 'jour' => 1, 'heure' => '07:30'],
    'directeur-financier'   => ['frequence' => 'semaine', 'jour' => 1, 'heure' => '07:40'],
    'community-manager'     => ['frequence' => 'semaine', 'jour' => 1, 'heure' => '07:50'],
    'specialiste-marketing' => ['frequence' => 'semaine', 'jour' => 1, 'heure' => '08:00'],
    'controle-qualite'      => ['frequence' => 'semaine', 'jour' => 1, 'heure' => '08:10'],
    'recruteur'             => ['frequence' => 'semaine', 'jour' => 5, 'heure' => '16:00'],
    'specialiste-vente'     => ['frequence' => 'semaine', 'jour' => 1, 'heure' => '08:20'],
    'assistant-technique'   => ['frequence' => 'semaine', 'jour' => 1, 'heure' => '08:30'],
    'animateur-reseau'      => ['frequence' => 'semaine', 'jour' => 1, 'heure' => '08:40'],
    'acheteur'              => ['frequence' => 'semaine', 'jour' => 1, 'heure' => '08:50'],
    'responsable-production' => ['frequence' => 'semaine', 'jour' => 1, 'heure' => '09:00'],
    'formateur'             => ['frequence' => 'mois', 'jour' => 1, 'heure' => '09:10'],
];
const TR_RAPPORT_RETARD_MAX = 21600;   // 6 h : au-delà, le créneau est sauté

function tr_rapports_cfg(): array {
    $r = json_decode((string) tr_reglage('rapports', '{}'), true) ?: [];
    $out = [];
    foreach (array_keys(TR_ROLES) as $id) {
        $d = TR_RAPPORTS_DEFAUT[$id] ?? ['frequence' => 'jamais', 'jour' => 1, 'heure' => '08:00'];
        $o = is_array($r[$id] ?? null) ? $r[$id] : [];
        $f = isset($o['frequence'], TR_RAPPORT_FREQUENCES[$o['frequence']]) ? (string) $o['frequence'] : $d['frequence'];
        $j = isset($o['jour']) && is_numeric($o['jour']) ? (int) $o['jour'] : $d['jour'];
        $h = isset($o['heure']) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $o['heure']) ? (string) $o['heure'] : $d['heure'];
        $out[$id] = ['frequence' => $f, 'jour' => $f === 'mois' ? max(1, min(28, $j)) : max(1, min(7, $j)), 'heure' => $h];
    }
    return $out;
}

function tr_rapport_cfg_ecrire(string $role, array $in): void {
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException(tr_t('poste inconnu'));
    $f = (string) ($in['frequence'] ?? '');
    if (!isset(TR_RAPPORT_FREQUENCES[$f])) throw new InvalidArgumentException(tr_t('fréquence : %s', implode(', ', array_keys(TR_RAPPORT_FREQUENCES))));
    $h = (string) ($in['heure'] ?? '08:00');
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $h)) throw new InvalidArgumentException(tr_t('heure : HH:MM'));
    $j = (int) ($in['jour'] ?? 1);
    if ($f === 'semaine' && ($j < 1 || $j > 7)) throw new InvalidArgumentException(tr_t('jour de la semaine : 1 (lundi) à 7 (dimanche)'));
    if ($f === 'mois' && ($j < 1 || $j > 28)) throw new InvalidArgumentException(tr_t('jour du mois : 1 à 28'));
    $r = json_decode((string) tr_reglage('rapports', '{}'), true) ?: [];
    $r[$role] = ['frequence' => $f, 'jour' => $j, 'heure' => $h];
    tr_reglage_ecrire('rapports', json_encode($r, JSON_UNESCAPED_UNICODE));
}

/** Le dernier créneau prévu au plus tard maintenant (timestamp), ou null pour « jamais ». */
function tr_rapport_creneau(array $c, ?int $maintenant = null): ?int {
    $t = $maintenant ?? time();
    if ($c['frequence'] === 'jamais') return null;
    [$hh, $mm] = array_map('intval', explode(':', $c['heure']));
    $jour = strtotime(date('Y-m-d', $t) . sprintf(' %02d:%02d:00', $hh, $mm));
    if ($c['frequence'] === 'jour') return $jour <= $t ? $jour : strtotime('-1 day', $jour);
    if ($c['frequence'] === 'semaine') {
        $ecart = ((int) date('N', $t) - (int) $c['jour'] + 7) % 7;
        $s = strtotime("-$ecart day", $jour);
        return $s <= $t ? $s : strtotime('-7 day', $s);
    }
    $m = strtotime(date('Y-m-', $t) . sprintf('%02d %02d:%02d:00', $c['jour'], $hh, $mm));
    return $m <= $t ? $m : strtotime('-1 month', $m);
}

/** Le prochain créneau (pour l'écran). */
function tr_rapport_prochain(array $c): ?string {
    if ($c['frequence'] === 'jamais') return null;
    $d = tr_rapport_creneau($c);
    $n = strtotime(['jour' => '+1 day', 'semaine' => '+7 day', 'mois' => '+1 month'][$c['frequence']], (int) $d);
    return date('Y-m-d H:i', $n);
}

/** La période que couvre un rapport, dite au sous-agent. */
function tr_rapport_periode(string $frequence): string {
    return ['jour' => "hier et aujourd'hui jusqu'à maintenant, face au même jour de la semaine passée et de l'an passé",
        'semaine' => "la semaine écoulée (lundi → dimanche), face à la semaine d'avant et à la même semaine l'an passé",
        'mois' => "le mois écoulé, face au mois d'avant et au même mois l'an passé"][$frequence] ?? "la période récente, à ton jugement";
}

/**
 * Lance le rapport d'un poste (le créneau ou la demande). Rend le numéro de la question où il arrivera.
 * $auto : lancé par l'horloge (alors : sauté si le budget du jour est presque épuisé). Le budget du mois du client
 * atteint : refusé, à la main comme par l'horloge (aucune mission créée pour s'arrêter aussitôt).
 */
function tr_rapport_lancer(string $role, string $pourquoi = 'demande', bool $auto = false): int {
    $roles = tr_roles(true);
    if (!isset($roles[$role])) throw new InvalidArgumentException(tr_t('poste inconnu'));
    if (($mois = tr_budget_client_refus()) !== '') throw new InvalidArgumentException($mois);   // le budget du mois (src/conso.php) : il attendra aussi
    if (tr_budget_niveau() >= ($auto ? 1 : 2)) throw new InvalidArgumentException($auto ? tr_t('budget du jour presque épuisé : le rapport attendra') : tr_t('budget du jour épuisé : le rapport attendra'));
    $en = (int) tr_val("SELECT COUNT(*) FROM ai_tro_missions WHERE client_id = ? AND genre = 'rapport' AND statut IN ('en_attente','lance','en_cours') AND params LIKE ?", [tr_client(), '%"role":"' . $role . '"%']);
    if ($en) throw new InvalidArgumentException(tr_t('un rapport de ce poste est déjà en cours'));
    $c = tr_rapports_cfg()[$role];
    $freq = $pourquoi === 'demande' ? ($c['frequence'] === 'jamais' ? 'semaine' : $c['frequence']) : $c['frequence'];
    $titre = ['jour' => 'Rapport du jour', 'semaine' => 'Rapport de la semaine', 'mois' => 'Rapport du mois'][$freq] . ' — ' . $roles[$role][0];
    $dirigeant = (int) tr_dirigeant()['id'];   // le rapport est pour le dirigeant (sans dirigeant actif : refusé, rien d'écrit)
    // La consigne d'abord : elle LIT (sa fiche, et les humeurs du poste mesurées au cockpit, 60 s de délai par lecture ; la
    // mesure gardée en cache est sa seule écriture) et rien du rapport n'existe encore. Puis les écritures, d'un bloc (relecture du lot 3, tâche 7, tour 1) : un processus tué au milieu (le
    // cron, au-delà de TR_CRON_DUREE_MAX, quand le cockpit ne répond plus) ne laisse ni question « rapport » en cours sans
    // mission, ni marque ; le passage suivant refait le rapport, une fois.
    $consigne = "Tu es le poste « {$roles[$role][0]} » de Troop, l'assistant du PDG de " . tr_client_nom() . ". Rédige ton RAPPORT pour le PDG.\n"
        . 'Période : ' . tr_rapport_periode($freq) . ".\n"
        . "Lis les VRAIES données avec tes outils (jamais un chiffre inventé ; une donnée manquante se dit). Suis ta fiche ci-dessous : tes KPI et leurs seuils, ta méthode, ton ton.\n"
        . "Le rapport (markdown, court, lisible sur un téléphone) :\n"
        . "1. Ton bilan en une phrase.\n"
        . "2. « ## Les contrôles » : CHACUN de tes points de contrôle (ta fiche), vérifié dans les données, dans un tableau | Point | Réponse | Magasins en défaut |, la réponse en ✅ oui, ❌ non ou ❓ (donnée introuvable — dis laquelle), et les magasins concernés par leur nom. Aucun point sauté.\n"
        . "3. Puis EXACTEMENT le modèle « Son rapport » de ta fiche (ses sections dans l'ordre, ses sources, son graphique avec les rôles realise / precedent / objectif). Une section sans donnée se dit en une ligne, elle ne disparaît pas.\n"
        . "Ton bilan suit tes contrôles : plusieurs ❌ ne font pas un très content.\n"
        . "Le rapport du cockpit (plus bas, déjà calculé) est ta base : ses chiffres vont dans tes contrôles et tes tableaux ; tes outils complètent ce qu'il n'a pas.\n"
        . "TABLEAUX (Sam : « des tableaux pour toutes ces données, c'est plus compréhensible ») : chaque chiffre va dans un tableau markdown, jamais dans une phrase — une ligne par magasin (ou par campagne, par Page…), une colonne par chiffre, la période de comparaison en colonne (« S-1 », « N-1 », « Écart »), une ligne « Réseau » en bas quand elle a un sens. Les phrases ne servent qu'à dire ce que le tableau montre et ce qu'il faut faire.\n"
        . "Termine par rendre_rapport : le rapport, un résumé de deux phrases (dit à voix haute au PDG) et ton bilan de 1 (très content) à 5 (pas content du tout), selon ta fiche et les faits.\n\n"
        . tr_fiche_texte($role, true, true)
        . (($jt = tr_jauge_texte($role, true)) !== '' ? "\n\n" . $jt : '');   // ses 5 humeurs, par ses seuils
    $pdo = tr_pdo();
    $pdo->beginTransaction();
    try {
        $qid = tr_inserer('ai_tro_questions', ['texte' => $titre, 'statut' => 'en_cours', 'humeur' => 'concentre', 'genre' => 'rapport', 'role' => $role,
            'personne_id' => $dirigeant, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
        $p = tr_mission_parent('groupe', $titre, '', $qid, ['rapport' => $role]);
        tr_mission_enfant($p, 'rapport', $titre, $consigne, ['role' => $role, 'question_id' => $qid, 'frequence' => $freq, 'pourquoi' => $pourquoi]);
        tr_reglage_ecrire("rapports.dernier.$role", tr_maintenant());
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    tr_ordonnancer();
    return $qid;
}

/** Tous les rapports maintenant (« faire les rapports pour chaque poste ») : chaque poste actif, à la demande. */
function tr_rapports_tous(): array {
    $out = [];
    foreach (array_keys(tr_roles()) as $role) {
        try { $out[$role] = tr_rapport_lancer($role, 'demande'); }
        catch (InvalidArgumentException $e) { $out[$role] = $e->getMessage(); }
    }
    return $out;
}

/** L'heure venue : les rapports dont le créneau est passé et pas encore fait partent. Rend ce qui est parti ou sauté. */
function tr_rapports_echus(?int $maintenant = null): array {
    $t = $maintenant ?? time();
    $out = [];
    foreach (tr_rapports_cfg() as $role => $c) {
        if (!isset(tr_roles()[$role])) continue;                  // poste désactivé au back office
        $cr = tr_rapport_creneau($c, $t);
        if ($cr === null) continue;
        $der = strtotime((string) tr_reglage("rapports.dernier.$role", '')) ?: 0;
        if ($der >= $cr) continue;                                // déjà fait pour ce créneau (ou à la demande depuis)
        if ($t - $cr > TR_RAPPORT_RETARD_MAX) { tr_reglage_ecrire("rapports.dernier.$role", date('Y-m-d H:i:s', $cr)); $out[$role] = 'sauté (trop tard)'; continue; }
        try {
            tr_rapport_lancer($role, 'creneau', true); $out[$role] = 'lancé';
            // Le créneau est fait : on retient le plus récent du créneau et de maintenant (une horloge en avance ne le relance pas).
            tr_reglage_ecrire("rapports.dernier.$role", date('Y-m-d H:i:s', max($cr, time())));
        }
        catch (InvalidArgumentException $e) { $out[$role] = $e->getMessage(); }
    }
    return $out;
}

/** La fin d'un rapport : la question reçoit le rapport (détail), le résumé (parole), le bilan et le portrait du poste. */
function tr_rapport_finir(int $qid, string $role, string $rapport, string $resume, ?int $bilan): void {
    $bilan = $bilan !== null ? max(1, min(5, $bilan)) : 3;
    if (($jb = tr_jauge_bilan($role)) !== null) $bilan = $jb;   // la jauge du poste (seuil haut, seuil bas, divisé par 5) donne le bilan
    $humeur = [1 => 'joyeux', 2 => 'content', 3 => 'concentre', 4 => 'sceptique', 5 => 'fache'][$bilan];
    tr_maj('ai_tro_questions', $qid, ['statut' => 'repondu', 'role' => $role, 'humeur' => $humeur,
        'parole' => $resume !== '' ? $resume : mb_substr(trim(strip_tags($rapport)), 0, 300), 'detail' => $rapport, 'bilan' => $bilan, 'maj' => tr_maintenant()]);
}

/** Pour le back office : chaque poste, son rythme, son prochain créneau, ses derniers rapports. */
function tr_rapports_bo(): array {
    $out = [];
    foreach (tr_rapports_cfg() as $role => $c) {
        $out[$role] = $c + ['blocs' => tr_rapport_blocs($role), 'appels' => tr_rapport_appels($role, $c['frequence'] === 'jamais' ? 'semaine' : $c['frequence']), 'prochain' => tr_rapport_prochain($c), 'dernier' => (string) tr_reglage("rapports.dernier.$role", ''),
            'derniers' => tr_tous("SELECT id, texte, parole, statut, humeur, cree FROM ai_tro_questions WHERE client_id = ? AND genre = 'rapport' AND role = ? ORDER BY id DESC LIMIT 5", [tr_client(), $role])];
    }
    return $out;
}
