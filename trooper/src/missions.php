<?php
// ============================================================================
//  Trooper — les missions de fond et leurs sous-agents.
//
//  Une mission (parent) a des enfants qui tournent chacun dans un processus
//  PHP à part (worker.php). L'ordonnanceur lance les enfants en attente (6 au
//  plus en même temps), relance ceux dont le processus est mort (battement
//  trop vieux), et, quand tous les enfants ont fini, lance la synthèse.
//  Il passe à chaque création, à la fin de chaque worker et à chaque coup
//  d'œil de la page sur l'onglet Questions : rien ne reste coincé.
//
//  Genres — parents : mission, audit, groupe. Enfants : sousagent,
//  audit_depot, synchro, dossier, synthese.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_TERMINES = ['fini', 'erreur', 'arrete'];
const TR_BATTEMENT_MORT = 240;     // secondes sans signe de vie : le worker est mort

function tr_mission_parent(string $genre, string $titre, string $consigne, ?int $question_id, array $params = []): int {
    $id = tr_inserer('ai_tro_missions', ['genre' => $genre, 'titre' => mb_substr($titre, 0, 255), 'consigne' => $consigne, 'params' => json_encode($params, JSON_UNESCAPED_UNICODE),
        'statut' => 'en_cours', 'question_id' => $question_id, 'debut' => tr_maintenant(), 'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    if ($question_id) tr_maj('ai_tro_questions', $question_id, ['mission_id' => $id, 'statut' => 'mission', 'maj' => tr_maintenant()]);
    return $id;
}

/** Un enfant d'une mission : il prend la personne de sa mission parente, chez le client courant. Un parent absent, ou
 *  d'un autre client, est un défaut du code : LogicException, jamais un enfant à la personne 0 ni à une autre personne
 *  (lot 2, tâche 6 ; pas de repli sur tr_moi, qui donnerait la mission à quelqu'un qui ne l'a pas lancée). */
function tr_mission_enfant(int $parent, string $genre, string $titre, string $consigne, array $params = []): int {
    $personne = (int) tr_val('SELECT personne_id FROM ai_tro_missions WHERE id = ? AND client_id = ?', [$parent, tr_client()]);
    if ($personne <= 0) throw new LogicException("mission parente #$parent introuvable chez ce client");
    return tr_inserer('ai_tro_missions', ['parent_id' => $parent, 'genre' => $genre, 'titre' => mb_substr($titre, 0, 255), 'consigne' => $consigne,
        'params' => json_encode($params, JSON_UNESCAPED_UNICODE), 'statut' => 'en_attente', 'personne_id' => $personne,   // celle de la mission
        'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
}

/** Une mission libre : un sous-agent par sous-tâche, puis une synthèse. */
function tr_mission_creer(string $titre, string $consigne, array $sous_taches, ?int $question_id = null): int {
    $p = tr_mission_parent('mission', $titre ?: 'Mission', $consigne, $question_id);
    foreach ($sous_taches as $st) {
        $deps = array_values(array_filter(array_map('strval', (array) ($st['depots'] ?? []))));
        $c = "Mission « $titre » : $consigne\n\nTa part : " . ($st['consigne'] ?? '') . ($deps ? "\nDépôts concernés : " . implode(', ', $deps) : '');
        tr_mission_enfant($p, 'sousagent', (string) ($st['titre'] ?? 'Sous-agent'), $c, ['depots' => $deps]);
    }
    tr_ordonnancer();
    return $p;
}

/** Une tâche seule (synchroniser, rédiger le dossier) dans un groupe. */
function tr_mission_simple(string $genre, string $titre, array $params = [], ?int $question_id = null): int {
    $p = tr_mission_parent('groupe', $titre, '', $question_id);
    tr_mission_enfant($p, $genre, $titre, '', $params);
    tr_ordonnancer();
    return $p;
}

/** Les volets « entreprise » de l'analyse complète : un analyste chacun, sur les données du cockpit. */
const TR_ANALYSES = [
    'Ventes et marges' => "chiffre d'affaires par magasin et pour le réseau, évolution, panier moyen, marges, produits qui portent et qui pèsent",
    'Exploitation et qualité' => "production, autocontrôles et contrôles qualité (résultats, magasins en défaut, grilles), tâches en retard",
    'Réseau et franchisés' => "magasins, franchisés, consultants, visites et plans d'action, réclamations, helpdesk",
    'Marketing et fidélité' => "campagnes, budget et mesure, fidélité, promotions, avis clients",
    'Formation et SOP' => "manuel du réseau, SOP, formations, examens : ce qui existe, ce qui manque, ce qui est à jour",
];

const TR_CONSIGNE_ANALYSE = <<<'TXT'
Analyse complète de {entreprise}, pour le PDG et pour le futur repreneur — volet « %s » : %s.
Lis les données du cockpit (cockpit_lire, formation_lire) ; ne devine pas, cite la route lue pour chaque chiffre.
Sois économe : lis les listes et les agrégats plutôt que chaque fiche, 20 lectures au plus.
1. L'état actuel, chiffré.
2. La tendance (3 et 12 mois si les données existent).
3. Ce qui cloche, du plus grave au moins grave (5 au plus), et les 3 forces.
4. Ce qu'un repreneur doit savoir (risques, dépendances à une personne).
5. Les 3 actions à mener.
Termine par rendre_rapport.
TXT;

/** L'analyse complète et l'audit : seulement à la demande expresse du PDG (bouton de la roue, ou action confirmée à l'écran). */
function tr_analyse_complete_lancer(float $plafond, ?int $question_id = null): int {
    $deja = tr_val("SELECT id FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NULL AND genre = 'audit' AND statut = 'en_cours' AND params LIKE '%\"expres\":1%' LIMIT 1", [tr_client()]);
    if ($deja) throw new InvalidArgumentException(tr_t('une analyse complète tourne déjà (mission #%d)', (int) $deja));
    if ($plafond <= 0) throw new InvalidArgumentException(tr_t("plafond de l'analyse complète à régler dans les Réglages de Troop"));
    $p = tr_mission_parent('audit', 'Analyse complète et audit', '', $question_id, ['depots' => [], 'expres' => 1, 'plafond' => $plafond]);
    tr_mission_enfant($p, 'synchro', 'Inventaire : copie à jour des dépôts', '', ['depots' => []]);
    foreach (TR_ANALYSES as $titre => $quoi) tr_mission_enfant($p, 'analyse', 'Analyste : ' . $titre, tr_nommer(sprintf(TR_CONSIGNE_ANALYSE, $titre, $quoi)));
    tr_ordonnancer();
    return $p;
}

const TR_CONSIGNE_AUDIT = <<<'TXT'
Audite le dépôt %s pour le PDG et pour le futur repreneur de l'entreprise. Lis le code, ne devine pas.
1. Inventaire : à quoi sert le dépôt, pour qui, comment il se déploie, langages, cadres, structure des dossiers.
2. Dépendances et versions (package.json, composer.json, requirements, pubspec…) : ce qui est vieux ou abandonné.
3. Secrets exposés : clés, mots de passe, jetons écrits dans le code ou la config (cite le fichier et la ligne, JAMAIS la valeur).
4. Tests : y en a-t-il, que couvrent-ils, comment les lancer.
5. Classes, modules et écrans principaux, et ce qu'ils font (les 10 à 30 qui comptent).
6. API appelées : lesquelles, pour quoi faire, où est la clé (le nom de la variable ou de l'écran de réglages).
7. Dette technique et risques, du plus grave au moins grave.
Appelle enregistrer_audit (résumé, audit complet en markdown, api, classes), puis rendre_rapport.
TXT;

/** Les sous-agents du client courant en même temps : son réglage sousagents.max (1 au moins), borné par le plafond de
 *  la plateforme (sousagents.plafond, 1 à 12, 3 par défaut ; posé dans la console de l'exploitant, lot 3). */
function tr_sousagents_max(): int {
    $plafond = min(12, max(1, (int) tr_plateforme_reglage('sousagents.plafond', '3')));
    return min(max(1, (int) tr_reglage('sousagents.max')), $plafond);
}

/** Lance ce qui doit tourner. Sans danger si appelé souvent ou en même temps. Chez le client courant (lot 2) : ses
 *  missions, sa limite de sous-agents ; chaque client passe ici à son tour (sa page, ses workers, l'horloge des rapports). */
function tr_ordonnancer(): void {
    if (tr_support() > 0) return;   // l'accès support ne lance ni ne relance rien (lecture seule, T2-1)
    $now = time();
    $c = tr_client();
    // Les processus morts : on remet en attente (3 essais), sinon erreur.
    foreach (tr_tous("SELECT * FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NOT NULL AND statut IN ('lance','en_cours')", [$c]) as $m) {
        $b = $m['battement'] ? strtotime((string) $m['battement']) : 0;
        $limite = $m['statut'] === 'lance' ? 90 : TR_BATTEMENT_MORT;
        if ($now - $b < $limite) continue;
        if ((int) $m['essais'] >= 3) tr_maj('ai_tro_missions', (int) $m['id'], ['statut' => 'erreur', 'erreur' => 'le travail s\'est arrêté trois fois', 'maj' => tr_maintenant()]);
        else tr_q("UPDATE ai_tro_missions SET statut = 'en_attente', maj = ? WHERE id = ? AND client_id = ? AND statut = ?", [tr_maintenant(), (int) $m['id'], $c, $m['statut']]);
    }
    // Les parents : étapes suivantes et fin.
    foreach (tr_tous("SELECT * FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NULL AND statut = 'en_cours'", [$c]) as $p) tr_parent_avancer($p);
    // Les enfants en attente, dans la limite.
    $max = tr_sousagents_max();
    $actifs = (int) tr_val("SELECT COUNT(*) FROM ai_tro_missions WHERE client_id = ? AND statut IN ('lance','en_cours') AND parent_id IS NOT NULL", [$c]);
    foreach (tr_tous("SELECT id FROM ai_tro_missions WHERE client_id = ? AND statut = 'en_attente' AND parent_id IS NOT NULL ORDER BY id", [$c]) as $m) {
        if ($actifs >= $max) break;
        $st = tr_q("UPDATE ai_tro_missions SET statut = 'lance', battement = ?, maj = ? WHERE id = ? AND client_id = ? AND statut = 'en_attente'", [tr_maintenant(), tr_maintenant(), (int) $m['id'], $c]);
        if ($st->rowCount() !== 1) continue;
        tr_lancer_worker((int) $m['id']);
        $actifs++;
    }
}

function tr_parent_avancer(array $p): void {
    $enf = tr_tous('SELECT * FROM ai_tro_missions WHERE client_id = ? AND parent_id = ? ORDER BY id', [tr_client(), (int) $p['id']]);
    $n = count($enf);
    // Un parent tout juste créé n'a pas encore ses enfants (tr_mission_enfant suit tr_mission_parent) : un autre processus
    // qui ordonnance entre les deux le finissait vide (« Mission accomplie. », un rapport sans son bilan). Une minute de grâce.
    if (!$n && strtotime((string) $p['cree']) > time() - 60) return;
    $faits = count(array_filter($enf, fn($e) => in_array($e['statut'], TR_TERMINES, true)));
    $prog = $n ? (int) round(array_sum(array_map(fn($e) => in_array($e['statut'], TR_TERMINES, true) ? 100 : (int) $e['progression'], $enf)) / $n) : 0;
    $etape = '';
    foreach ($enf as $e) if ($e['statut'] === 'en_cours' && $e['etape'] !== '') { $etape = $e['titre'] . ' : ' . $e['etape']; break; }
    tr_q('UPDATE ai_tro_missions SET progression = ?, etape = ?, maj = ? WHERE id = ? AND client_id = ?', [min(99, $prog), mb_substr($etape, 0, 255), tr_maintenant(), (int) $p['id'], tr_client()]);
    if ($faits < $n) return;
    $params = json_decode((string) $p['params'], true) ?: [];
    $expres = !empty($params['expres']);
    if ($p['genre'] === 'audit' && !array_filter($enf, fn($e) => $e['genre'] === 'audit_depot') && !($expres && tr_expres_arret((int) $p['id']))) {
        // La synchro est finie : un auditeur par dépôt copié.
        $w = 'client_id = ? AND actif = 1 AND instantane IS NOT NULL'; $pp = [tr_client()];
        if (!empty($params['depots'])) { $w .= ' AND nom_complet IN (' . implode(',', array_fill(0, count($params['depots']), '?')) . ')'; $pp = [tr_client(), ...array_map(fn($x) => tr_depot((string) $x)['nom_complet'], $params['depots'])]; }
        $deps = tr_tous("SELECT nom_complet FROM ai_tro_depots WHERE $w ORDER BY pousse DESC", $pp);
        foreach ($deps as $d) tr_mission_enfant((int) $p['id'], 'audit_depot', 'Auditeur : ' . $d['nom_complet'], sprintf(TR_CONSIGNE_AUDIT, $d['nom_complet']), ['depots' => [$d['nom_complet']]]);
        if ($deps) return;
    }
    $synth = array_values(array_filter($enf, fn($e) => $e['genre'] === 'synthese'));
    if (!$synth && in_array($p['genre'], ['mission', 'audit'], true) && count($enf) > 1) {
        $rapports = '';
        foreach ($enf as $e) $rapports .= "\n\n## {$e['titre']} ({$e['statut']})\n" . tr_couper((string) ($e['resultat'] ?: $e['erreur'] ?: 'pas de rapport'), 12000);
        $but = $p['genre'] === 'audit' ? ($expres ? "l'analyse complète de l'entreprise (son activité dans le cockpit, et le code de ses dépôts)" : "l'audit général des dépôts et des API") : "la mission « {$p['titre']} » : {$p['consigne']}";
        tr_mission_enfant((int) $p['id'], 'synthese', 'Synthèse', "Voici les rapports des sous-agents de $but.$rapports\n\n"
            . "Écris la synthèse pour le PDG (et pour le futur repreneur) : ce qui est sûr, ce qui cloche par ordre de gravité, ce qui reste à vérifier, et les 3 prochaines actions. "
            . "Vérifie avec tes outils ce qui te paraît douteux. Termine par rendre_rapport ; le résumé (2 phrases) sera dit à voix haute par Troop, avec son caractère.");
        return;
    }
    // Fin du parent.
    $der = $synth ? $synth[0] : (count($enf) === 1 ? $enf[0] : null);
    $res = $der ? (string) ($der['resultat'] ?? '') : implode("\n\n", array_map(fn($e) => "## {$e['titre']}\n" . $e['resultat'], $enf));
    $resume = $der ? (string) (json_decode((string) $der['params'], true)['resume'] ?? '') : '';
    $tousErreur = $n && count(array_filter($enf, fn($e) => $e['statut'] === 'erreur')) === $n;
    tr_maj('ai_tro_missions', (int) $p['id'], ['statut' => $tousErreur ? 'erreur' : 'fini', 'progression' => 100, 'resultat' => $res, 'signale' => 0,
        'erreur' => $tousErreur ? (string) $enf[0]['erreur'] : null, 'etape' => '', 'maj' => tr_maintenant()]);
    if ($p['question_id'] && !empty($params['rapport']) && !$tousErreur && $der) {   // un rapport de poste (src/rapports.php)
        $dp = json_decode((string) $der['params'], true) ?: [];
        tr_rapport_finir((int) $p['question_id'], (string) $params['rapport'], $res, $resume, isset($dp['bilan']) ? (int) $dp['bilan'] : null);
    } elseif ($p['question_id']) {
        tr_maj('ai_tro_questions', (int) $p['question_id'], ['statut' => $tousErreur ? 'erreur' : 'repondu', 'humeur' => $tousErreur ? 'decu' : 'mission-ok',
            'parole' => $resume !== '' ? $resume : ($tousErreur ? 'La mission a échoué.' : 'Mission accomplie.'), 'detail' => $res, 'maj' => tr_maintenant()]);
    }
    if ($p['genre'] === 'audit' && !$tousErreur) {
        $r = tr_un("SELECT id FROM ai_tro_dossier WHERE client_id = ? AND chapitre = 'audit'", [tr_client()]);
        $l = ['titre' => 'Audit général des dépôts et des API (' . date('d.m.Y') . ')', 'contenu' => $res, 'maj' => tr_maintenant()];
        if ($r) tr_maj('ai_tro_dossier', (int) $r['id'], $l); else tr_inserer('ai_tro_dossier', $l + ['chapitre' => 'audit', 'ordre' => 50]);
    }
}

/** Le sous-agent d'une mission, dans son propre processus (worker.php <mission> : il lit le client de sa mission). Son
 *  journal est celui du client courant (<donnees>/clients/<client>/journaux/worker.log), le client de la mission. */
function tr_lancer_worker(int $id): void {
    if (getenv('TROOPER_WORKER_SYNC') === '1') { tr_worker($id); return; }   // tests
    $cmd = 'TROOPER_CONFIG=' . escapeshellarg(tr_config()['_fichier'])
         . (getenv('TROOPER_ANTHROPIC_URL') ? ' TROOPER_ANTHROPIC_URL=' . escapeshellarg((string) getenv('TROOPER_ANTHROPIC_URL')) : '')
         . ' setsid nohup ' . escapeshellarg(tr_php_cli()) . ' ' . escapeshellarg(tr_worker_script()) . ' ' . $id
         . ' >> ' . escapeshellarg(tr_donnees('journaux') . '/worker.log') . ' 2>&1 &';
    exec($cmd);
}

/** Une tâche de fond nommée (worker.php <nom> <client>) : « mots » relit les mots de Scribe dans le cockpit. Elle part
 *  toujours avec le client courant (lot 2 ; sans client fixé, refusée ici : tr_client), et son journal est celui de ce
 *  client. */
function tr_tache_lancer(string $nom): void {
    if (!preg_match('/^[a-z]{2,20}$/', $nom)) return;
    $client = tr_client();
    if (getenv('TROOPER_WORKER_SYNC') === '1') { tr_tache($nom); return; }   // tests
    $cmd = 'TROOPER_CONFIG=' . escapeshellarg(tr_config()['_fichier'])
         . ' setsid nohup ' . escapeshellarg(tr_php_cli()) . ' ' . escapeshellarg(tr_worker_script()) . ' ' . $nom . ' ' . $client
         . ' >> ' . escapeshellarg(tr_donnees('journaux') . '/worker.log') . ' 2>&1 &';
    exec($cmd);
}

/** worker.php : à côté de lib/ en ligne (le déploiement à plat), dans bin/ dans le dépôt. */
function tr_worker_script(): string {
    return is_file(dirname(__DIR__) . '/worker.php') ? dirname(__DIR__) . '/worker.php' : dirname(__DIR__) . '/bin/worker.php';
}

/**
 * worker.php <tache> [<client>] (lot 2 ; lot 3, tâche 7) : avec un client, la tâche chez lui seul (absent ou suspendu :
 * refusé) ; « rapports » y prend d'abord le verrou de ce client, <donnees>/verrous/rapports.<client>.lock (pris : un
 * autre processus fait déjà ce client, sortie 0 sans rien faire ni rien écrire). Sans
 * client, seule « rapports » (le cron) passe : un processus par client actif (tr_cron_rapports) ; les autres tâches
 * (mots, diag, visuel…) exigent leur client. Rend [lignes de sortie, lignes d'erreur].
 */
function tr_tache_cli(string $nom, string $client = ''): array {
    if ($nom === '') return [[], ['usage : php bin/worker.php <mission> | <tache> [<client>]']];
    if ($client !== '') {
        if (!ctype_digit($client)) return [[], ["client illisible : « $client » (un numéro de client)"]];
        $verrou = $nom === 'rapports' ? tr_verrou('rapports.' . (int) $client) : null;   // tenu jusqu'au retour
        if ($nom === 'rapports' && $verrou === null) return [[], []];   // un autre processus fait ce client : rien à faire, rien à dire
        try { tr_client_fixer((int) $client); }
        catch (Throwable $e) { return [[], ["client $client : " . tr_panne_cli($e, "tâche $nom, client $client")]]; }   // la vraie cause : error_log
        try { return [[tr_tache($nom)], []]; }
        catch (Throwable $e) { tr_transaction_annuler("tâche $nom, client $client"); return [[], ["client $client : " . tr_panne_cli($e, "tâche $nom, client $client")]]; }
    }
    if ($nom !== 'rapports') return [[], ["aucun client : php bin/worker.php $nom <client>"]];
    return tr_cron_rapports();
}

const TR_CRON_PARALLELE = 4;     // le cron des rapports : des processus de clients en même temps, au plus
const TR_CRON_DUREE_MAX = 600;   // secondes : au-delà, le processus d'un client est tué (une ligne à son journal)

/** La durée maximale du processus d'un client dans le cron : TR_CRON_DUREE_MAX. TROOPER_CRON_DUREE_MAX la raccourcit
 *  pour tests/cron.php SEULEMENT (un client trop long, arrêté en 1 s) : jamais posée en ligne (ni docker/cron, ni le
 *  conteneur, ni la configuration) ; elle ne peut que raccourcir, et une valeur illisible est ignorée. */
function tr_cron_duree_max(): int {
    $s = (string) getenv('TROOPER_CRON_DUREE_MAX');
    return ctype_digit($s) && (int) $s >= 1 && (int) $s < TR_CRON_DUREE_MAX ? (int) $s : TR_CRON_DUREE_MAX;
}

/**
 * Un verrou de la plateforme, pris sans attendre (lot 3, tâche 7) : <donnees>/verrous/<nom>.lock, hors de tout dossier
 * de client, flock(LOCK_EX | LOCK_NB). Rend le fichier ouvert, qui tient le verrou tant qu'il l'est (au plus tard
 * jusqu'à la fin du processus, même tué : le système le rend), ou null quand un autre processus le tient. Ouvert en
 * close-on-exec (« e ») : un processus lancé ensuite (celui d'un client, un sous-agent en tâche de fond) ne l'emporte
 * pas. Le fichier porte le numéro du processus qui le tient (qui travaille ?). Un verrou qui ne se pose pas (dossier
 * interdit, système de fichiers sans verrou) : RuntimeException.
 * @return resource|null
 */
function tr_verrou(string $nom) {
    $f = @fopen(tr_donnees_dossier('verrous') . "/$nom.lock", 'ce');
    if ($f === false) throw new RuntimeException("verrou « $nom » : fichier impossible à ouvrir");
    if (!flock($f, LOCK_EX | LOCK_NB, $pris)) {
        fclose($f);
        if ($pris) return null;
        throw new RuntimeException("verrou « $nom » : impossible à poser");
    }
    ftruncate($f, 0);
    fwrite($f, getmypid() . "\n");
    fflush($f);
    return $f;
}

/**
 * Le cron des rapports (worker.php rapports sans client ; docker/cron, toutes les 5 minutes ; lot 3, tâche 7). Un
 * passage à la fois : le verrou <donnees>/verrous/rapports.lock (pris : la seule ligne « rapports : un passage est déjà
 * en cours », sortie 0). Puis un processus par client actif, worker.php rapports <client> (proc_open sans shell, la
 * même configuration), TR_CRON_PARALLELE à la fois, chacun tué au-delà de tr_cron_duree_max() secondes : rien d'un
 * client ne passe à un autre (chacun sa mémoire, sa connexion à la base, son fuseau), et un client lent ou en panne ne
 * retient ni le passage ni les autres. Rend [lignes, erreurs] pour le journal de la plateforme (la sortie du cron), dans
 * l'ordre des clients : ce que dit chaque client qui a fini (« client N : rapports : … ») ; d'un client en panne ou tué,
 * une ligne neutre (tr_cron_fin). Une erreur (sortie 1) seulement quand la liste des clients ne se lit pas.
 */
function tr_cron_rapports(): array {
    $verrou = tr_verrou('rapports');   // tenu jusqu'au retour : jusqu'à la fin du dernier processus de client
    if ($verrou === null) return [['rapports : un passage est déjà en cours'], []];
    try { $attente = tr_clients_actifs(); }
    catch (Throwable $e) { return [[], [tr_panne_cli($e, 'cron des rapports, la liste des clients')]]; }
    if (!$attente) return [['rapports : aucun client actif'], []];
    $max = tr_cron_duree_max();
    $env = ['TROOPER_CONFIG' => (string) tr_config()['_fichier']] + getenv();
    $en = []; $dit = [];
    while ($attente || $en) {
        while ($attente && count($en) < TR_CRON_PARALLELE) {
            $c = array_shift($attente);
            // ce qu'il écrit (sortie, erreurs) va dans deux fichiers temporaires : jamais un tuyau qui se remplit et le bloque
            $sorties = [tmpfile(), tmpfile()];
            $p = !in_array(false, $sorties, true) ? proc_open([tr_php_cli(), tr_worker_script(), 'rapports', (string) $c],
                [0 => ['file', '/dev/null', 'r'], 1 => $sorties[0], 2 => $sorties[1]], $tuyaux, null, $env) : false;
            if (is_resource($p)) $en[$c] = ['proc' => $p, 'debut' => microtime(true), 'sorties' => $sorties];
            else $dit[$c] = tr_cron_fin($c, $sorties, 'en panne', 'processus non lancé');
        }
        usleep(100000);
        foreach ($en as $c => $e) {
            $st = proc_get_status($e['proc']);
            if ($st['running'] && microtime(true) - $e['debut'] < $max) continue;
            if ($st['running']) { proc_terminate($e['proc'], 9); [$dite, $detail] = ["tué après $max s", '']; }   // SIGKILL ; proc_close attend sa fin
            elseif ($st['signaled']) [$dite, $detail] = ['en panne', "signal {$st['termsig']}"];
            else [$dite, $detail] = $st['exitcode'] === 0 ? [null, ''] : ['en panne', "sortie {$st['exitcode']}"];
            proc_close($e['proc']);
            $dit[$c] = tr_cron_fin($c, $e['sorties'], $dite, $detail);
            unset($en[$c]);
        }
    }
    ksort($dit);
    return [array_merge(...array_values($dit)), []];
}

/**
 * La fin du processus d'un client dans le cron (tr_cron_rapports) : rend ses lignes pour le journal de la plateforme, et
 * écrit le sien, rapports.log (tr_journal_client : celui que nomme son numéro, même quand tr_client_fixer l'a refusé
 * dans son processus, décision P1 ; jamais celui d'un autre). $sorties : ses deux fichiers (sortie, erreurs). $dite :
 * null quand il a fini (sortie 0) — ses lignes passent au journal de la plateforme (« client N : … »), ses erreurs
 * éventuelles (avertissements, error_log) au sien ; sinon la ligne NEUTRE du journal de la plateforme (« en panne »,
 * « tué après 600 s »), seule à y aller : au sien, cette ligne, son $detail (« sortie 1 », « signal 11 », « processus
 * non lancé ») et tout ce qu'il a écrit. Toujours sans secret (tr_sans_secret), 64 Ko au plus de chaque sortie.
 */
function tr_cron_fin(int $c, array $sorties, ?string $dite, string $detail = ''): array {
    $lire = function ($f): array {
        if (!is_resource($f)) return [];
        rewind($f);
        $t = (string) stream_get_contents($f, 65536);
        fclose($f);
        return array_values(array_filter(array_map('rtrim', explode("\n", tr_sans_secret($t))), fn(string $l): bool => $l !== ''));
    };
    [$sortie, $erreurs] = [$lire($sorties[0] ?? null), $lire($sorties[1] ?? null)];
    $journal = $dite === null ? $erreurs : array_merge(["client $c : $dite" . ($detail !== '' ? " ($detail)" : '')], $sortie, $erreurs);
    if ($journal) tr_journal_client($c, 'rapports.log', $journal);
    return $dite === null ? array_map(fn(string $l): string => "client $c : $l", $sortie) : ["client $c : $dite"];
}

/** Le client d'un sous-agent (worker.php <mission>) : celui de sa mission, lu sans garde puis fixé. Une mission sans
 *  client (0), ou dont le client est absent, passe en erreur : jamais un client par défaut. Un client suspendu (la
 *  console, pendant que le worker démarrait) : la mission s'arrête, comme celles que la suspension arrête, et le dit
 *  dans la langue du client (registre 95, A4 : elle finissait en erreur). Une panne de la base se dit « base de données
 *  indisponible » dans la mission, jamais le texte de PDO (au journal du serveur seulement). */
function tr_worker_client(int $id): bool {
    $client = 0;
    try { $client = (int) tr_val_brut('SELECT client_id FROM ai_tro_missions WHERE id = ?', [$id]); tr_client_fixer($client); return true; }
    catch (TrClientRefuse $e) { $erreur = $e->getMessage(); }
    catch (RuntimeException $e) { $erreur = 'base de données indisponible'; }   // PDOException, configuration : la base
    error_log("trooper worker #$id : " . tr_sans_secret($e->getMessage()));
    try {
        $suspendu = $e instanceof TrClientRefuse && $client > 0 && (string) tr_val('SELECT statut FROM ai_tro_clients WHERE id = ?', [$client]) === 'suspendu';
        if ($suspendu) tr_q_brut("UPDATE ai_tro_missions SET statut = 'arrete', erreur = ?, etape = '', maj = ? WHERE id = ? AND statut NOT IN ('fini', 'erreur', 'arrete')",
            [tr_client_suspendu_texte($client), tr_maintenant(), $id]);
        else tr_q_brut("UPDATE ai_tro_missions SET statut = 'erreur', erreur = ?, etape = '', maj = ? WHERE id = ? AND statut NOT IN ('fini', 'erreur', 'arrete')",
            [$erreur, tr_maintenant(), $id]);
    } catch (RuntimeException $e) { error_log("trooper worker #$id : la mission n'a pas pu passer en erreur (base de données indisponible)"); }
    return false;
}

/** Rend un compte rendu d'une ligne (le journal du worker, et le déploiement qui l'affiche). */
function tr_tache(string $nom): string {
    if ($nom === 'mots') {
        $c = tr_ecoute_mots_relire();
        $e = json_decode((string) tr_reglage('ecoute.mots_auto_compte', '{}'), true) ?: [];
        $p = $e['produits'] ?? null;
        return 'mots du cockpit : ' . ($c ? implode(', ', array_map(fn($f, $n) => "$f $n", array_keys($c), $c)) : 'aucun')
            . (is_array($p) ? " (produits : {$p['fiches']} fiches lues, {$p['actives']} actives, " . ($c['produits'] ?? 0) . ' noms distincts)' : '')
            . ' ; envoyés à Scribe : ' . count(tr_ecoute_mots()) . (!empty($e['erreurs']) ? ' ; en panne : ' . implode(' ; ', $e['erreurs']) : '');
    }
    if ($nom === 'diag') return tr_diagnostic();
    if ($nom === 'rapports') {   // l'horloge des rapports des postes (cron du serveur, toutes les 5 minutes)
        $r = tr_rapports_echus(); tr_ordonnancer();
        $c = tr_controles_echus();   // les contrôles automatiques réglés à une heure (src/controles_auto.php)
        $h = tr_humeurs_rafraichir(3);   // l'humeur du jour des agents (écran principal) : 3 postes à la fois, plus d'une heure
        return ($r ? 'rapports : ' . implode(' ; ', array_map(fn($k, $v) => "$k $v", array_keys($r), $r)) : 'rapports : rien à l\'heure')
            . ($c ? ' ; contrôles : ' . implode(' ; ', array_map(fn($k, $v) => "#$k $v", array_keys($c), $c)) : '')
            . ($h ? ' ; humeurs : ' . implode(' ; ', array_map(fn($k, $v) => "$k $v", array_keys($h), $h)) : '');
    }
    if ($nom === 'visuel') { try { return tr_visuel_essai(); } catch (Throwable $e) { return 'visuels : ' . tr_sans_secret($e->getMessage()); } }
    return '';
}

/**
 * Diagnostic pour le journal du déploiement (28/11/2026 : « hors ligne », erreur messages.3 qui persiste) : la forme de
 * la conversation en cours telle qu'elle part à l'API (rôles et TYPES de blocs, jamais leur contenu), la règle des
 * paires d'outils serveur, la dernière erreur de question, l'encodage JSON de l'état.
 */
/**
 * Où part l'argent (29/11/2026, Sam devant la Console : « une utilisation pareille est beaucoup de trop ») : les dépenses
 * estimées de Troop des 7 derniers jours, par jour, par modèle et par genre de conversation (le PDG, les missions et
 * leurs sous-agents, l'audit), avec les jetons d'entrée (cache compris). Rien d'autre qu'une lecture de ai_tro_messages.
 */
function tr_depenses_resume(int $jours = 7): string {
    $depuis = date('Y-m-d 00:00:00', time() - ($jours - 1) * 86400);
    $par = [];
    foreach (tr_tous("SELECT m.modele, m.conso, m.cree, c.type FROM ai_tro_messages m JOIN ai_tro_conversations c ON c.id = m.conversation_id AND c.client_id = m.client_id
                      WHERE m.client_id = ? AND m.role = 'assistant' AND m.conso IS NOT NULL AND m.cree >= ?", [tr_client(), $depuis]) as $r) {
        $u = json_decode((string) $r['conso'], true);
        if (!is_array($u)) continue;
        $entree = (int) ($u['input_tokens'] ?? 0) + (int) ($u['cache_read_input_tokens'] ?? 0) + (int) ($u['cache_creation_input_tokens'] ?? 0);
        $cout = tr_cout_conso((string) $r['modele'], $u);
        $k = substr((string) $r['cree'], 0, 10) . ' ' . ($r['modele'] ?: '?') . ' ' . $r['type'];
        $par[$k] ??= [0.0, 0, 0, 0];
        $par[$k][0] += $cout; $par[$k][1] += $entree; $par[$k][2] += (int) ($u['output_tokens'] ?? 0); $par[$k][3]++;
    }
    if (!$par) return "dépenses de Troop ($jours jours) : rien";
    ksort($par);
    $l = [];
    foreach ($par as $k => [$cout, $in, $out, $n]) $l[] = sprintf('%s : %s $ (%d appels, %s M jetons d\'entrée, %s k de sortie)', $k, tr_dollars($cout), $n, number_format($in / 1e6, 2, ',', ''), number_format($out / 1e3, 0, ',', ''));
    $j = tr_budget_jour();
    return "dépenses de Troop ($jours jours, estimées) : " . implode(' ; ', $l) . sprintf(' | aujourd\'hui ≈ %s € pour un plafond de %s € (arrêt à %s €) ; modèle %s, effort %s', tr_euros($j['depense']), tr_euros($j['budget']), tr_euros($j['arret']), tr_modele(), tr_effort());
}

function tr_diagnostic(): string {
    $l = [tr_depenses_resume()];
    $c = tr_un("SELECT id, cree, jetons, close FROM ai_tro_conversations WHERE client_id = ? AND type = 'troop' ORDER BY id DESC LIMIT 1", [tr_client()]);
    if ($c) {
        $brut = tr_tous('SELECT role FROM ai_tro_messages WHERE client_id = ? AND conversation_id = ? ORDER BY id', [tr_client(), (int) $c['id']]);
        $msgs = tr_messages((int) $c['id']);
        $forme = []; $faute = '';
        foreach ($msgs as $k => $m) {
            $types = is_array($m->content) ? array_map(fn($b) => is_object($b) ? (string) ($b->type ?? '?') : gettype($b), $m->content) : [gettype($m->content)];
            $forme[] = "$k:" . substr($m->role, 0, 1) . '[' . implode(',', array_map(fn($t) => str_replace(['_tool_result', 'server_tool_use', 'tool_use', 'thinking', 'text'], ['_res', 'stu', 'tu', 'th', 'tx'], $t), $types)) . ']';
            if ($m->role === 'assistant' && is_array($m->content)) {
                $vus = [];
                foreach ($m->content as $n => $b) {
                    if (!is_object($b)) continue;
                    if (($b->type ?? '') === 'server_tool_use') $vus[(string) ($b->id ?? '')] = true;
                    elseif (tr_resultat_serveur($b) && !isset($vus[(string) $b->tool_use_id]) && $faute === '') $faute = "messages.$k.content.$n résultat sans appel";
                }
            }
        }
        $l[] = "conversation #{$c['id']} du {$c['cree']} (close {$c['close']}, {$c['jetons']} jetons) : " . count($brut) . ' messages en base, ' . count($msgs) . ' envoyés ; paires serveur ' . ($faute ?: 'OK');
        $l[] = 'forme : ' . implode(' ', array_slice($forme, 0, 14)) . (count($forme) > 14 ? ' …' : '');
        // Les blocs d'outils serveur tels qu'ils sont EN BASE : type, fin d'identifiant, nom, appelant, champs.
        $det = [];
        foreach (tr_tous('SELECT id, contenu FROM ai_tro_messages WHERE client_id = ? AND conversation_id = ? AND role = ? ORDER BY id', [tr_client(), (int) $c['id'], 'assistant']) as $row) {
            foreach ((array) json_decode((string) $row['contenu']) as $n => $b) {
                if (!is_object($b) || !(($b->type ?? '') === 'server_tool_use' || isset($b->tool_use_id) && ($b->type ?? '') !== 'tool_result')) continue;
                $id = (string) ($b->id ?? $b->tool_use_id ?? '');
                $det[] = "m{$row['id']}.$n " . ($b->type ?? '?') . ' …' . substr($id, -5) . (isset($b->name) ? ' ' . $b->name : '')
                    . (isset($b->caller) ? ' appelant=' . json_encode($b->caller) : '') . ' {' . implode(',', array_keys((array) $b)) . '}';
            }
        }
        if ($det) $l[] = 'blocs serveur : ' . implode(' ; ', array_slice($det, 0, 12));
        $sec = (string) tr_reglage('conv.' . (int) $c['id'] . '.sans_serveur', '');
        if ($sec !== '') $l[] = 'mode de secours depuis ' . mb_substr($sec, 0, 120);
    } else $l[] = 'aucune conversation';
    $q = tr_un("SELECT id, statut, cree, parole FROM ai_tro_questions WHERE client_id = ? ORDER BY id DESC LIMIT 1", [tr_client()]);
    if ($q && $q['statut'] === 'erreur') $l[] = "dernière question #{$q['id']} en erreur : " . mb_substr(preg_replace('/\s+/', ' ', (string) $q['parole']), 0, 160);
    foreach (['reglages' => tr_reglages_publics(), 'derniere' => $q ? tr_question((int) $q['id']) : null] as $nom => $v) {
        if (json_encode($v, JSON_UNESCAPED_UNICODE) === false) $l[] = "état : « $nom » ne s'encode pas en JSON (" . json_last_error_msg() . ')';
    }
    return implode(' | ', $l);
}

/** Le travail d'un enfant (dans worker.php). */
function tr_worker(int $id): void {
    $st = tr_q("UPDATE ai_tro_missions SET statut = 'en_cours', pid = ?, battement = ?, essais = essais + 1, debut = COALESCE(debut, ?), maj = ? WHERE id = ? AND client_id = ? AND statut = 'lance'",
        [getmypid(), tr_maintenant(), tr_maintenant(), tr_maintenant(), $id, tr_client()]);
    if ($st->rowCount() !== 1) return;
    $m = tr_un('SELECT * FROM ai_tro_missions WHERE id = ? AND client_id = ?', [$id, tr_client()]);
    $params = json_decode((string) $m['params'], true) ?: [];
    $battre = function (?string $etape = null, ?int $prog = null) use ($id) {
        $l = ['battement' => tr_maintenant(), 'maj' => tr_maintenant()];
        if ($etape !== null) $l['etape'] = mb_substr($etape, 0, 255);
        if ($prog !== null) $l['progression'] = $prog;
        tr_maj('ai_tro_missions', $id, $l);
    };
    $continuer = fn() => (string) tr_val('SELECT statut FROM ai_tro_missions WHERE id = ? AND client_id = ?', [$id, tr_client()]) === 'en_cours';
    try {
        if ($m['genre'] === 'synchro') {
            $battre('Je relis la liste des dépôts sur GitHub', 2);
            // Sans jeton : les dépôts connus, les publics lus sans jeton (les privés attendent un jeton).
            $n = tr_depots_rafraichir();
            $w = 'client_id = ? AND actif = 1'; $pp = [tr_client()];
            if (!empty($params['depots'])) { $w .= ' AND nom_complet IN (' . implode(',', array_fill(0, count($params['depots']), '?')) . ')'; $pp = [tr_client(), ...array_map(fn($x) => tr_depot((string) $x)['nom_complet'], $params['depots'])]; }
            $deps = tr_tous("SELECT * FROM ai_tro_depots WHERE $w ORDER BY pousse DESC", $pp);
            $l = []; $k = 0;
            foreach ($deps as $d) {
                if (!$continuer()) return;
                if ((int) $d['prive'] && !isset(tr_jetons_github()[(int) $d['jeton']])) { $l[] = "- {$d['nom_complet']} : privé, jeton GitHub manquant"; continue; }
                $battre('Copie de ' . $d['nom_complet'], (int) (5 + 90 * $k++ / max(1, count($deps))));
                try { $r = tr_instantane($d); $l[] = "- {$d['nom_complet']} : {$r['fichiers']} fichiers"; }
                catch (Throwable $e) { $l[] = "- {$d['nom_complet']} : ÉCHEC " . tr_sans_secret($e->getMessage()); }
            }
            tr_maj('ai_tro_missions', $id, ['statut' => 'fini', 'progression' => 100, 'etape' => '', 'maj' => tr_maintenant(),
                'resultat' => "$n dépôts vus sur GitHub, " . count($deps) . " copiés :\n" . implode("\n", $l),
                'params' => json_encode($params + ['resume' => count($deps) . ' dépôts synchronisés, classes et API indexées.'], JSON_UNESCAPED_UNICODE)]);
        } else {
            $role = ['audit_depot' => 'audit', 'dossier' => 'dossier', 'rapport' => 'rapport'][$m['genre']] ?? 'sousagent';
            // L'analyse complète (demande expresse du PDG) : ses conversations à part, sous son propre plafond.
            $racine = $m['parent_id'] ? json_decode((string) tr_val('SELECT params FROM ai_tro_missions WHERE id = ? AND client_id = ?', [(int) $m['parent_id'], tr_client()]), true) : [];
            $expres = !empty($racine['expres']) ? (int) $m['parent_id'] : 0;
            if ($m['conversation_id']) $conv = tr_un('SELECT * FROM ai_tro_conversations WHERE id = ? AND client_id = ?', [(int) $m['conversation_id'], tr_client()]);
            else {
                $conv = tr_conversation_creer($expres ? 'expres' : 'sousagent', tr_systeme('sousagent'), $role);
                tr_maj('ai_tro_missions', $id, ['conversation_id' => (int) $conv['id']]);
                $consigne = $m['genre'] === 'dossier' ? tr_consigne_dossier() : (string) $m['consigne'];
                // Un rapport de poste : le rapport du cockpit de ses blocs, déjà calculé (src/rapports_cockpit.php).
                if ($m['genre'] === 'rapport' && !empty($params['role'])) {
                    $battre('Je demande le rapport du cockpit', 3);
                    try { $rc = tr_rapport_cockpit((string) $params['role'], (string) ($params['frequence'] ?? 'semaine')); }
                    catch (Throwable $e) { $rc = '(rapport du cockpit indisponible : ' . tr_sans_secret($e->getMessage()) . ')'; }
                    try { $ca = tr_controles_tableau((string) $params['role']); } catch (Throwable $e) { $ca = ''; }
                    if ($ca !== '') $consigne .= "\n\n# Tes contrôles automatiques, vérifiés à l'instant (déjà faits : reprends-les tels quels dans « Les contrôles »)\n" . $ca;
                    $consigne .= "\n\n# Le rapport du cockpit pour ton poste (déjà calculé par le cockpit : ses chiffres sont sûrs, ne les recalcule pas ; reprends-les dans tes tableaux et tes contrôles)\n" . $rc;
                }
                tr_message_ajouter((int) $conv['id'], 'user', [['type' => 'text', 'text' => $consigne]]);
            }
            $tours = 0;
            $r = tr_boucle($conv, ['role' => $role, 'mission_id' => $id, 'continuer' => $continuer, 'expres' => $expres,
                'question_id' => isset($params['question_id']) ? (int) $params['question_id'] : null,   // un rapport : ses graphiques vont avec
                'battement' => fn() => $battre(),
                'etape' => function (string $s) use ($battre, &$tours) { $tours++; $battre($s, min(95, 5 + $tours * 6)); }], null, 60);
            if (($r['stop'] ?? '') === 'arret') return;
            // Le budget du mois du client atteint (tr_boucle, avant l'appel suivant) : toute la mission s'arrête, ses
            // autres sous-agents avant leur prochain appel (continuer), et elle le dit.
            if (($r['budget_mois'] ?? '') !== '') tr_mission_arreter((int) ($m['parent_id'] ?: $id), (string) $r['budget_mois']);
            else {
                $rapport = $r['rapport'] ?? trim(tr_texte([(object) ['type' => 'text', 'text' => $r['texte']]]));
                tr_maj('ai_tro_missions', $id, ['statut' => 'fini', 'progression' => 100, 'etape' => '', 'resultat' => $rapport !== '' ? $rapport : '(pas de rapport)',
                    'params' => json_encode($params + ['resume' => (string) ($r['resume'] ?? ''), 'bilan' => $r['bilan'] ?? null], JSON_UNESCAPED_UNICODE), 'maj' => tr_maintenant()]);
            }
        }
    } catch (Throwable $e) {
        $erreur = tr_message_personne($e, "worker #$id", true);   // l'erreur de la mission se montre : jamais le texte d'une panne (I1)
        tr_transaction_annuler("worker #$id");
        tr_maj('ai_tro_missions', $id, ['statut' => 'erreur', 'erreur' => $erreur, 'etape' => '', 'maj' => tr_maintenant()]);
    }
    tr_ordonnancer();
}

/** Arrête une mission et ses enfants. $pourquoi : arrêtée par Trooper (le budget du mois, tr_worker), la mission et sa
 *  question le disent (son erreur, la parole de la question) ; sans lui, le PDG l'a arrêtée. */
function tr_mission_arreter(int $id, string $pourquoi = ''): void {
    tr_q("UPDATE ai_tro_missions SET statut = 'arrete', etape = '', maj = ? WHERE client_id = ? AND (id = ? OR parent_id = ?) AND statut NOT IN ('fini','erreur','arrete')", [tr_maintenant(), tr_client(), $id, $id]);
    if ($pourquoi !== '') tr_q("UPDATE ai_tro_missions SET erreur = ? WHERE id = ? AND client_id = ? AND statut = 'arrete'", [$pourquoi, $id, tr_client()]);
    $m = tr_un('SELECT question_id FROM ai_tro_missions WHERE id = ? AND client_id = ?', [$id, tr_client()]);
    if ($m && $m['question_id']) tr_maj('ai_tro_questions', (int) $m['question_id'], ['statut' => 'arrete', 'maj' => tr_maintenant()]
        + ($pourquoi !== '' ? ['humeur' => 'quota', 'parole' => $pourquoi] : []));
}

/** Arrête toutes les missions en cours d'un client (la console, quand l'exploitant le suspend ; lot 3) : parents et
 *  sous-agents passent à « arrete », leurs questions aussi. Le client est donné, pas fixé : chaque requête nomme son
 *  client_id. Un worker relit le statut avant chaque appel à Claude (bin/worker.php) et s'arrête au suivant ; ceux des
 *  autres clients continuent. Rend le nombre de missions arrêtées. */
function tr_missions_arreter_client(int $client): int {
    $vivantes = "client_id = ? AND statut NOT IN ('fini','erreur','arrete')";
    $questions = array_map('intval', array_column(tr_tous("SELECT DISTINCT question_id FROM ai_tro_missions WHERE $vivantes AND question_id IS NOT NULL", [$client]), 'question_id'));
    // le message dans la langue du client (A9) : il se lit dans Questions
    $n = tr_q("UPDATE ai_tro_missions SET statut = 'arrete', etape = '', erreur = ?, maj = ? WHERE $vivantes", [tr_client_suspendu_texte($client), tr_maintenant(), $client])->rowCount();
    foreach ($questions as $q) tr_q("UPDATE ai_tro_questions SET statut = 'arrete', maj = ? WHERE id = ? AND client_id = ?", [tr_maintenant(), $q, $client]);
    return $n;
}

/** Les missions pour l'onglet Questions et pour l'outil etat_missions. */
function tr_missions_liste(int $limite = 30): array {
    $out = [];
    foreach (tr_tous('SELECT * FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NULL ORDER BY id DESC LIMIT ' . (int) $limite, [tr_client()]) as $p) {
        $p['enfants'] = tr_tous('SELECT id, genre, titre, statut, progression, etape, erreur, debut, maj FROM ai_tro_missions WHERE client_id = ? AND parent_id = ? ORDER BY id', [tr_client(), (int) $p['id']]);
        unset($p['consigne']);
        $p['depuis'] = max(0, (in_array($p['statut'], TR_TERMINES, true) ? strtotime((string) $p['maj']) : time()) - strtotime((string) ($p['debut'] ?: $p['cree'])));
        $out[] = $p;
    }
    return $out;
}

function tr_missions_resume(int $id = 0): string {
    $l = $id ? array_filter(tr_missions_liste(100), fn($m) => (int) $m['id'] === $id) : tr_missions_liste(10);
    if (!$l) return 'Aucune mission.';
    $t = [];
    foreach ($l as $m) {
        $t[] = "#{$m['id']} {$m['titre']} — {$m['statut']} ({$m['progression']} %)";
        foreach ($m['enfants'] as $e) $t[] = "   - {$e['titre']} : {$e['statut']} {$e['progression']} %" . ($e['etape'] ? " ({$e['etape']})" : '') . ($e['erreur'] ? " — {$e['erreur']}" : '');
        if ($id && $m['resultat']) $t[] = tr_couper((string) $m['resultat'], 8000);
    }
    return implode("\n", $t);
}

function tr_consigne_dossier(): string {
    return tr_nommer(<<<'TXT'
Rédige le dossier de passation pour le futur repreneur de {entreprise}. Il ne connaît ni le PDG, ni le code, ni les fournisseurs.
Sers-toi de la mémoire (chercher_memoire : décisions, faits, procédures, personnes, risques, savoir-faire, idées), des dépôts (lister_depots, et leurs audits), des API branchées (leurs outils api_…, en lecture) et des classes.
Écris ces chapitres avec ecrire_chapitre (markdown, concret, avec les sources) :
- entreprise : l'entreprise, le réseau de franchise, qui fait quoi.
- decisions : les décisions prises et leurs raisons.
- savoir_faire : les procédures et le savoir-faire du PDG.
- code : chaque application, à quoi elle sert, où elle tourne, son état.
- api : chaque API, à quoi elle sert, où est la clé (jamais la clé).
- risques : les risques et la dette, du plus grave au moins grave.
- idees : les idées en cours, pas encore faites.
- trous : ce que Troop ne sait pas encore et qu'il faut demander au PDG avant la vente.
Termine par rendre_rapport (un résumé de deux phrases).
TXT);
}
