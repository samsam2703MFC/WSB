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
    $id = tr_inserer('troop_missions', ['genre' => $genre, 'titre' => mb_substr($titre, 0, 255), 'consigne' => $consigne, 'params' => json_encode($params, JSON_UNESCAPED_UNICODE),
        'statut' => 'en_cours', 'question_id' => $question_id, 'debut' => tr_maintenant(), 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    if ($question_id) tr_maj('troop_questions', $question_id, ['mission_id' => $id, 'statut' => 'mission', 'maj' => tr_maintenant()]);
    return $id;
}

function tr_mission_enfant(int $parent, string $genre, string $titre, string $consigne, array $params = []): int {
    return tr_inserer('troop_missions', ['parent_id' => $parent, 'genre' => $genre, 'titre' => mb_substr($titre, 0, 255), 'consigne' => $consigne,
        'params' => json_encode($params, JSON_UNESCAPED_UNICODE), 'statut' => 'en_attente', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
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

/** L'audit général : synchro, puis un auditeur par dépôt, puis la synthèse. */
function tr_audit_lancer(array $depots = [], ?int $question_id = null): int {
    $p = tr_mission_parent('audit', 'Audit général des dépôts et des API', '', $question_id, ['depots' => array_values($depots)]);
    tr_mission_enfant($p, 'synchro', 'Inventaire : copie à jour des dépôts', '', ['depots' => array_values($depots)]);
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

/** Lance ce qui doit tourner. Sans danger si appelé souvent ou en même temps. */
function tr_ordonnancer(): void {
    $now = time();
    // Les processus morts : on remet en attente (3 essais), sinon erreur.
    foreach (tr_tous("SELECT * FROM troop_missions WHERE parent_id IS NOT NULL AND statut IN ('lance','en_cours')") as $m) {
        $b = $m['battement'] ? strtotime((string) $m['battement']) : 0;
        $limite = $m['statut'] === 'lance' ? 90 : TR_BATTEMENT_MORT;
        if ($now - $b < $limite) continue;
        if ((int) $m['essais'] >= 3) tr_maj('troop_missions', (int) $m['id'], ['statut' => 'erreur', 'erreur' => 'le travail s\'est arrêté trois fois', 'maj' => tr_maintenant()]);
        else tr_q("UPDATE troop_missions SET statut = 'en_attente', maj = ? WHERE id = ? AND statut = ?", [tr_maintenant(), (int) $m['id'], $m['statut']]);
    }
    // Les parents : étapes suivantes et fin.
    foreach (tr_tous("SELECT * FROM troop_missions WHERE parent_id IS NULL AND statut = 'en_cours'") as $p) tr_parent_avancer($p);
    // Les enfants en attente, dans la limite.
    $max = max(1, (int) tr_reglage('sousagents.max'));
    $actifs = (int) tr_val("SELECT COUNT(*) FROM troop_missions WHERE statut IN ('lance','en_cours') AND parent_id IS NOT NULL");
    foreach (tr_tous("SELECT id FROM troop_missions WHERE statut = 'en_attente' AND parent_id IS NOT NULL ORDER BY id") as $m) {
        if ($actifs >= $max) break;
        $st = tr_q("UPDATE troop_missions SET statut = 'lance', battement = ?, maj = ? WHERE id = ? AND statut = 'en_attente'", [tr_maintenant(), tr_maintenant(), (int) $m['id']]);
        if ($st->rowCount() !== 1) continue;
        tr_lancer_worker((int) $m['id']);
        $actifs++;
    }
}

function tr_parent_avancer(array $p): void {
    $enf = tr_tous('SELECT * FROM troop_missions WHERE parent_id = ? ORDER BY id', [(int) $p['id']]);
    $n = count($enf);
    $faits = count(array_filter($enf, fn($e) => in_array($e['statut'], TR_TERMINES, true)));
    $prog = $n ? (int) round(array_sum(array_map(fn($e) => in_array($e['statut'], TR_TERMINES, true) ? 100 : (int) $e['progression'], $enf)) / $n) : 0;
    $etape = '';
    foreach ($enf as $e) if ($e['statut'] === 'en_cours' && $e['etape'] !== '') { $etape = $e['titre'] . ' : ' . $e['etape']; break; }
    tr_q('UPDATE troop_missions SET progression = ?, etape = ?, maj = ? WHERE id = ?', [min(99, $prog), mb_substr($etape, 0, 255), tr_maintenant(), (int) $p['id']]);
    if ($faits < $n) return;
    $params = json_decode((string) $p['params'], true) ?: [];
    if ($p['genre'] === 'audit' && !array_filter($enf, fn($e) => $e['genre'] === 'audit_depot')) {
        // La synchro est finie : un auditeur par dépôt copié.
        $w = 'actif = 1 AND instantane IS NOT NULL'; $pp = [];
        if (!empty($params['depots'])) { $w .= ' AND nom_complet IN (' . implode(',', array_fill(0, count($params['depots']), '?')) . ')'; $pp = array_map(fn($x) => tr_depot((string) $x)['nom_complet'], $params['depots']); }
        $deps = tr_tous("SELECT nom_complet FROM troop_depots WHERE $w ORDER BY pousse DESC", $pp);
        foreach ($deps as $d) tr_mission_enfant((int) $p['id'], 'audit_depot', 'Auditeur : ' . $d['nom_complet'], sprintf(TR_CONSIGNE_AUDIT, $d['nom_complet']), ['depots' => [$d['nom_complet']]]);
        if ($deps) return;
    }
    $synth = array_values(array_filter($enf, fn($e) => $e['genre'] === 'synthese'));
    if (!$synth && in_array($p['genre'], ['mission', 'audit'], true) && count($enf) > 1) {
        $rapports = '';
        foreach ($enf as $e) $rapports .= "\n\n## {$e['titre']} ({$e['statut']})\n" . tr_couper((string) ($e['resultat'] ?: $e['erreur'] ?: 'pas de rapport'), 12000);
        $but = $p['genre'] === 'audit' ? "l'audit général des dépôts et des API" : "la mission « {$p['titre']} » : {$p['consigne']}";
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
    tr_maj('troop_missions', (int) $p['id'], ['statut' => $tousErreur ? 'erreur' : 'fini', 'progression' => 100, 'resultat' => $res, 'signale' => 0,
        'erreur' => $tousErreur ? (string) $enf[0]['erreur'] : null, 'etape' => '', 'maj' => tr_maintenant()]);
    if ($p['question_id']) {
        tr_maj('troop_questions', (int) $p['question_id'], ['statut' => $tousErreur ? 'erreur' : 'repondu', 'humeur' => $tousErreur ? 'decu' : 'mission-ok',
            'parole' => $resume !== '' ? $resume : ($tousErreur ? 'La mission a échoué.' : 'Mission accomplie.'), 'detail' => $res, 'maj' => tr_maintenant()]);
    }
    if ($p['genre'] === 'audit' && !$tousErreur) {
        $r = tr_un("SELECT id FROM troop_dossier WHERE chapitre = 'audit'");
        $l = ['titre' => 'Audit général des dépôts et des API (' . date('d.m.Y') . ')', 'contenu' => $res, 'maj' => tr_maintenant()];
        if ($r) tr_maj('troop_dossier', (int) $r['id'], $l); else tr_inserer('troop_dossier', $l + ['chapitre' => 'audit', 'ordre' => 50]);
    }
}

function tr_lancer_worker(int $id): void {
    if (getenv('TROOPER_WORKER_SYNC') === '1') { tr_worker($id); return; }   // tests
    $cmd = (tr_config()['_fichier'] !== '' ? 'TROOPER_CONFIG=' . escapeshellarg(tr_config()['_fichier']) : 'TROOPER_DONNEES=' . escapeshellarg(tr_donnees()))
         . (getenv('TROOPER_ANTHROPIC_URL') ? ' TROOPER_ANTHROPIC_URL=' . escapeshellarg((string) getenv('TROOPER_ANTHROPIC_URL')) : '')
         . ' setsid nohup ' . escapeshellarg(tr_php_cli()) . ' ' . escapeshellarg(is_file(dirname(__DIR__) . '/worker.php') ? dirname(__DIR__) . '/worker.php' : dirname(__DIR__) . '/bin/worker.php') . ' ' . $id
         . ' >> ' . escapeshellarg(tr_donnees('journaux') . '/worker.log') . ' 2>&1 &';
    exec($cmd);
}

/** Le travail d'un enfant (dans worker.php). */
function tr_worker(int $id): void {
    $st = tr_q("UPDATE troop_missions SET statut = 'en_cours', pid = ?, battement = ?, essais = essais + 1, debut = COALESCE(debut, ?), maj = ? WHERE id = ? AND statut = 'lance'",
        [getmypid(), tr_maintenant(), tr_maintenant(), tr_maintenant(), $id]);
    if ($st->rowCount() !== 1) return;
    $m = tr_un('SELECT * FROM troop_missions WHERE id = ?', [$id]);
    $params = json_decode((string) $m['params'], true) ?: [];
    $battre = function (?string $etape = null, ?int $prog = null) use ($id) {
        $l = ['battement' => tr_maintenant(), 'maj' => tr_maintenant()];
        if ($etape !== null) $l['etape'] = mb_substr($etape, 0, 255);
        if ($prog !== null) $l['progression'] = $prog;
        tr_maj('troop_missions', $id, $l);
    };
    $continuer = fn() => (string) tr_val('SELECT statut FROM troop_missions WHERE id = ?', [$id]) === 'en_cours';
    try {
        if ($m['genre'] === 'synchro') {
            $battre('Je relis la liste des dépôts sur GitHub', 2);
            // Sans jeton : les dépôts connus, les publics lus sans jeton (les privés attendent un jeton).
            $n = tr_depots_rafraichir();
            $w = 'actif = 1'; $pp = [];
            if (!empty($params['depots'])) { $w .= ' AND nom_complet IN (' . implode(',', array_fill(0, count($params['depots']), '?')) . ')'; $pp = array_map(fn($x) => tr_depot((string) $x)['nom_complet'], $params['depots']); }
            $deps = tr_tous("SELECT * FROM troop_depots WHERE $w ORDER BY pousse DESC", $pp);
            $l = []; $k = 0;
            foreach ($deps as $d) {
                if (!$continuer()) return;
                if ((int) $d['prive'] && !isset(tr_jetons_github()[(int) $d['jeton']])) { $l[] = "- {$d['nom_complet']} : privé, jeton GitHub manquant"; continue; }
                $battre('Copie de ' . $d['nom_complet'], (int) (5 + 90 * $k++ / max(1, count($deps))));
                try { $r = tr_instantane($d); $l[] = "- {$d['nom_complet']} : {$r['fichiers']} fichiers"; }
                catch (Throwable $e) { $l[] = "- {$d['nom_complet']} : ÉCHEC " . tr_sans_secret($e->getMessage()); }
            }
            tr_maj('troop_missions', $id, ['statut' => 'fini', 'progression' => 100, 'etape' => '', 'maj' => tr_maintenant(),
                'resultat' => "$n dépôts vus sur GitHub, " . count($deps) . " copiés :\n" . implode("\n", $l),
                'params' => json_encode($params + ['resume' => count($deps) . ' dépôts synchronisés, classes et API indexées.'], JSON_UNESCAPED_UNICODE)]);
        } else {
            $role = ['audit_depot' => 'audit', 'dossier' => 'dossier'][$m['genre']] ?? 'sousagent';
            if ($m['conversation_id']) $conv = tr_un('SELECT * FROM troop_conversations WHERE id = ?', [(int) $m['conversation_id']]);
            else {
                $conv = tr_conversation_creer('sousagent', tr_systeme('sousagent'), $role);
                tr_maj('troop_missions', $id, ['conversation_id' => (int) $conv['id']]);
                $consigne = $m['genre'] === 'dossier' ? tr_consigne_dossier() : (string) $m['consigne'];
                tr_message_ajouter((int) $conv['id'], 'user', [['type' => 'text', 'text' => $consigne]]);
            }
            $tours = 0;
            $r = tr_boucle($conv, ['role' => $role, 'mission_id' => $id, 'continuer' => $continuer,
                'battement' => fn() => $battre(),
                'etape' => function (string $s) use ($battre, &$tours) { $tours++; $battre($s, min(95, 5 + $tours * 6)); }], null, 60);
            if (($r['stop'] ?? '') === 'arret') return;
            $rapport = $r['rapport'] ?? trim(tr_texte([(object) ['type' => 'text', 'text' => $r['texte']]]));
            tr_maj('troop_missions', $id, ['statut' => 'fini', 'progression' => 100, 'etape' => '', 'resultat' => $rapport !== '' ? $rapport : '(pas de rapport)',
                'params' => json_encode($params + ['resume' => (string) ($r['resume'] ?? '')], JSON_UNESCAPED_UNICODE), 'maj' => tr_maintenant()]);
        }
    } catch (Throwable $e) {
        error_log('trooper worker #' . $id . ' : ' . $e->getMessage());
        tr_maj('troop_missions', $id, ['statut' => 'erreur', 'erreur' => tr_sans_secret($e->getMessage()), 'etape' => '', 'maj' => tr_maintenant()]);
    }
    tr_ordonnancer();
}

function tr_mission_arreter(int $id): void {
    tr_q("UPDATE troop_missions SET statut = 'arrete', etape = '', maj = ? WHERE (id = ? OR parent_id = ?) AND statut NOT IN ('fini','erreur','arrete')", [tr_maintenant(), $id, $id]);
    $m = tr_un('SELECT question_id FROM troop_missions WHERE id = ?', [$id]);
    if ($m && $m['question_id']) tr_maj('troop_questions', (int) $m['question_id'], ['statut' => 'arrete', 'maj' => tr_maintenant()]);
}

/** Les missions pour l'onglet Questions et pour l'outil etat_missions. */
function tr_missions_liste(int $limite = 30): array {
    $out = [];
    foreach (tr_tous('SELECT * FROM troop_missions WHERE parent_id IS NULL ORDER BY id DESC LIMIT ' . (int) $limite) as $p) {
        $p['enfants'] = tr_tous('SELECT id, genre, titre, statut, progression, etape, erreur, debut, maj FROM troop_missions WHERE parent_id = ? ORDER BY id', [(int) $p['id']]);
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
    return <<<'TXT'
Rédige le dossier de passation pour le futur repreneur de L'Atelier by. Il ne connaît ni le PDG, ni le code, ni les fournisseurs.
Sers-toi de la mémoire (chercher_memoire : décisions, faits, procédures, personnes, risques, savoir-faire, idées), des dépôts (lister_depots, et leurs audits), des API (lister_api) et des classes.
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
TXT;
}
