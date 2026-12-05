<?php
// ============================================================================
//  Trooper — la boucle : une conversation, Claude, les outils, encore Claude…
//
//  L'historique est en AJOUT SEULEMENT : le prompt système d'une conversation
//  est figé à sa création, ce qui change ensuite (contexte du moment, table de
//  caractère) arrive en message « system » ajouté après le message du PDG.
//  Les réponses sont gardées exactement telles que l'API les a rendues
//  (réflexion signée comprise) et rejouées à l'identique.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

// 100 000 jetons de contexte au plus (600 000 jusqu'au 29/11/2026 : chaque question renvoyait tout, 5 millions de jetons
// en un jour) ; la mémoire de Troop (ai_tro_memoire) passe d'une conversation à l'autre.
const TR_JETONS_MAX_CONVERSATION = 100_000;
const TR_CONVERSATION_PAUSE = 7200;   // 2 h sans question : le cache de l'API a expiré, on repart d'une conversation neuve

function tr_empreinte_outils(string $role): string {
    return substr(sha1(json_encode([tr_outils_permis(array_merge(tr_outils($role), tr_outils_serveur()))])), 0, 16);
}

/** La conversation du jour avec Troop (une nouvelle chaque jour, ou quand elle
 *  devient trop longue, ou quand les outils ont changé). */
function tr_conversation_courante(bool $nouvelle = false): array {
    $emp = tr_empreinte_outils('troop');
    if (!$nouvelle) {
        $c = tr_un("SELECT * FROM ai_tro_conversations WHERE client_id = ? AND type = 'troop' AND close = 0 AND personne_id = ? ORDER BY id DESC LIMIT 1", [tr_client(), (int) tr_moi()['id']]);
        // Le modèle a changé : la réflexion d'un modèle ne se relit pas avec un autre (l'API la refuse) → conversation neuve.
        $dernierModele = $c ? (string) tr_val("SELECT modele FROM ai_tro_messages WHERE client_id = ? AND conversation_id = ? AND role = 'assistant' AND modele <> '' ORDER BY id DESC LIMIT 1", [tr_client(), (int) $c['id']]) : '';
        if ($c && substr((string) $c['cree'], 0, 10) === date('Y-m-d') && (int) $c['jetons'] < TR_JETONS_MAX_CONVERSATION && $c['outils_empreinte'] === $emp
            && strtotime((string) $c['maj']) > time() - TR_CONVERSATION_PAUSE && ($dernierModele === '' || str_starts_with($dernierModele, tr_modele()))) return $c;
        if ($c) tr_maj('ai_tro_conversations', (int) $c['id'], ['close' => 1]);
    } else {
        tr_q("UPDATE ai_tro_conversations SET close = 1 WHERE client_id = ? AND type = 'troop' AND close = 0 AND personne_id = ?", [tr_client(), (int) tr_moi()['id']]);
    }
    $id = tr_inserer('ai_tro_conversations', ['type' => 'troop', 'titre' => 'Conversation du ' . date('d.m.Y H:i'), 'systeme' => tr_systeme('troop'),
        'outils_empreinte' => $emp, 'caractere_version' => tr_caractere_version(), 'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    return tr_un('SELECT * FROM ai_tro_conversations WHERE id = ? AND client_id = ?', [$id, tr_client()]);
}

function tr_conversation_creer(string $type, string $systeme, string $role): array {
    $id = tr_inserer('ai_tro_conversations', ['type' => $type, 'titre' => '', 'systeme' => $systeme, 'outils_empreinte' => tr_empreinte_outils($role),
        'caractere_version' => tr_caractere_version(), 'close' => 1, 'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    return tr_un('SELECT * FROM ai_tro_conversations WHERE id = ? AND client_id = ?', [$id, tr_client()]);
}

function tr_message_ajouter(int $conv, string $role, $contenu, string $modele = '', $conso = null): void {
    // Un fichier lu dans un dépôt peut contenir de l'UTF-8 invalide : sans SUBSTITUTE, json_encode rend false et le
    // message part vide — les appels d'outils restent alors sans réponse et la conversation est bloquée (28/11/2026).
    $j = json_encode($contenu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($j === false) throw new RuntimeException('message illisible : ' . json_last_error_msg());
    tr_inserer('ai_tro_messages', ['conversation_id' => $conv, 'role' => $role,
        'contenu' => $j,
        'modele' => $modele, 'conso' => $conso === null ? null : json_encode($conso), 'cree' => tr_maintenant()]);
}

/** Complète la dernière réponse de Troop (la suite d'un tour mis en pause) : un seul message assistant pour tout le tour. */
function tr_message_completer(int $conv, array $suite, string $modele = '', $conso = null): void {
    $r = tr_un("SELECT id, role, contenu, conso FROM ai_tro_messages WHERE client_id = ? AND conversation_id = ? ORDER BY id DESC LIMIT 1", [tr_client(), $conv]);
    if (!$r || $r['role'] !== 'assistant') { tr_message_ajouter($conv, 'assistant', $suite, $modele, $conso); return; }
    $avant = json_decode((string) $r['contenu']) ?: [];
    $j = json_encode(array_merge((array) $avant, $suite), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($j === false) throw new RuntimeException('message illisible : ' . json_last_error_msg());
    // La consommation des deux parties s'additionne (le crédit estimé de la roue la lit).
    $c = json_decode((string) ($r['conso'] ?? ''), true) ?: [];
    foreach ((array) json_decode((string) json_encode($conso), true) as $k => $v) if (is_int($v) || is_float($v)) $c[$k] = ($c[$k] ?? 0) + $v;
    tr_maj('ai_tro_messages', (int) $r['id'], ['contenu' => $j, 'modele' => $modele, 'conso' => json_encode($c)]);
}

/** Les messages tels qu'on les renvoie à l'API (objets : {} reste {}). */
function tr_messages(int $conv): array {
    $out = [];
    foreach (tr_tous('SELECT role, contenu FROM ai_tro_messages WHERE client_id = ? AND conversation_id = ? ORDER BY id', [tr_client(), $conv]) as $m) {
        $out[] = (object) ['role' => $m['role'], 'content' => json_decode((string) $m['contenu'])];
    }
    $out = tr_messages_photos(tr_messages_reparer($out));
    return tr_reglage("conv.$conv.sans_serveur", '') !== '' ? tr_messages_sans_serveur($out) : $out;
}

/** Les photos des messages (bloc {type: image, tr_photo}) : en base64 dans la dernière question du PDG, un simple rappel
 *  dans les plus anciennes (l'API ne reçoit jamais le bloc tel qu'il est rangé). */
function tr_messages_photos(array $msgs): array {
    $derniere = null;
    foreach ($msgs as $k => $m) if ($m->role === 'user' && is_array($m->content) && array_filter($m->content, fn($b) => is_object($b) && ($b->type ?? '') === 'text')) $derniere = $k;
    foreach ($msgs as $k => $m) {
        if ($m->role !== 'user' || !is_array($m->content)) continue;
        foreach ($m->content as $i => $b) {
            if (!is_object($b) || ($b->type ?? '') !== 'image' || !isset($b->tr_photo)) continue;
            $f = tr_donnees() . '/' . basename(dirname((string) $b->tr_photo)) . '/' . basename((string) $b->tr_photo);
            $m->content[$i] = $k === $derniere && is_file($f)
                ? (object) ['type' => 'image', 'source' => (object) ['type' => 'base64', 'media_type' => (string) ($b->media_type ?? 'image/jpeg'), 'data' => base64_encode((string) file_get_contents($f))]]
                : (object) ['type' => 'text', 'text' => is_file($f) ? '(une photo envoyée plus tôt)' : '(une photo, plus disponible)'];
        }
        // les photos des magasins (outil photos_taches) : leur adresse signée expire ; hors du tour en cours, un rappel
        if ($derniere !== null && $k < $derniere) foreach ($m->content as $b) {
            if (!is_object($b) || ($b->type ?? '') !== 'tool_result' || !is_array($b->content ?? null)) continue;
            foreach ($b->content as $j => $c) if (is_object($c) && ($c->type ?? '') === 'image' && in_array(($c->source->type ?? ''), ['url', 'base64'], true))
                $b->content[$j] = (object) ['type' => 'text', 'text' => ($c->source->type ?? '') === 'base64' ? '(rendu regardé plus tôt)' : '(photo regardée plus tôt)'];
        }
    }
    return $msgs;
}

/**
 * Le secours (28/11/2026 : « source tool … not found for tool use block … », après « unexpected tool_use_id … ») : la
 * recherche web filtrée lance des recherches depuis du code exécuté chez Anthropic, et l'API refusait de relire ces
 * blocs dans l'historique. Les anciennes réponses repartent sans leurs blocs d'outils serveur (appels et résultats) :
 * leur texte, leur réflexion et les outils de Troop restent ; seule la dernière réponse (un tour en pause) les garde.
 */
function tr_messages_sans_serveur(array $msgs): array {
    $n = count($msgs);
    foreach ($msgs as $k => $m) {
        if ($m->role !== 'assistant' || !is_array($m->content) || $k === $n - 1) continue;
        $garde = array_values(array_filter($m->content, fn($b) => !(is_object($b) && (($b->type ?? '') === 'server_tool_use' || tr_resultat_serveur($b)))));
        $m->content = $garde ?: [(object) ['type' => 'text', 'text' => '(recherche faite)']];
    }
    return $msgs;
}

/**
 * L'historique rendu valide pour l'API, sans toucher à la base. Deux règles qu'un tour raté peut casser :
 * - chaque tool_use a son tool_result dans le message suivant : un tour coupé pendant l'exécution des outils
 *   laissait des appels sans réponse (« tool_use ids were found without tool_result blocks ») → réponses
 *   « interrompu » pour les orphelins, résultats sans appel retirés, messages illisibles écartés ;
 * - un message « system » précède une réponse « assistant » ou finit la liste : un tour refusé par l'API laissait
 *   son contexte suivi de la question d'après (« role 'system' must precede an 'assistant' message ») → les
 *   contextes en attente sont regroupés en un seul, juste avant la réponse suivante (ou à la fin).
 * Le dernier message n'est pas réparé s'il attend ses résultats d'outils : tr_boucle reprend l'exécution.
 */
function tr_messages_reparer(array $msgs): array {
    $bloc = fn(string $id) => (object) ['type' => 'tool_result', 'tool_use_id' => $id, 'is_error' => true,
        'content' => 'Interrompu : cet appel n\'a pas abouti (tour coupé). Relance-le si tu en as encore besoin.'];
    $texte = function ($c): string {
        if (is_string($c)) return trim($c);
        $t = []; foreach ((array) $c as $b) if (is_object($b) && isset($b->text)) $t[] = (string) $b->text;
        return trim(implode("\n", $t));
    };
    $out = []; $attendus = []; $systemes = [];
    $poserSystemes = function () use (&$out, &$systemes) {
        if ($systemes) $out[] = (object) ['role' => 'system', 'content' => implode("\n\n", $systemes)];
        $systemes = [];
    };
    foreach ($msgs as $m) {
        if ($m->role === 'system') {
            // Un contexte arrivé après des appels d'outils : ce tour-là est abandonné, ses appels reçoivent leur réponse.
            if ($attendus) { $out[] = (object) ['role' => 'user', 'content' => array_map($bloc, $attendus)]; $attendus = []; }
            $t = $texte($m->content);
            if ($t !== '') $systemes[] = $t;
            continue;
        }
        if ($m->role === 'user') {
            if (!is_array($m->content)) $m->content = is_string($m->content) && $m->content !== '' ? [(object) ['type' => 'text', 'text' => $m->content]] : [];
            $vus = []; $reste = [];
            foreach ($m->content as $b) {
                if (is_object($b) && ($b->type ?? '') === 'tool_result') {
                    if (in_array($b->tool_use_id ?? '', $attendus, true) && !in_array($b->tool_use_id, $vus, true)) { $vus[] = $b->tool_use_id; $reste[] = $b; }
                } else $reste[] = $b;
            }
            $m->content = array_merge(array_map($bloc, array_values(array_diff($attendus, $vus))), $reste);
            $attendus = [];
            if ($m->content) $out[] = $m;
            continue;
        }
        // assistant
        if ($attendus) { $out[] = (object) ['role' => 'user', 'content' => array_map($bloc, $attendus)]; $attendus = []; }
        $poserSystemes();
        foreach ((array) $m->content as $b) if (is_object($b) && ($b->type ?? '') === 'tool_use' && isset($b->id)) $attendus[] = (string) $b->id;
        $out[] = $m;
    }
    $poserSystemes();
    return tr_messages_paires_serveur($out);
}

/**
 * Les outils côté serveur (recherche web, lecture de page, exécution de code) : deux réponses de Troop à la suite (la
 * suite d'un tour en pause, rangée à part avant le 28/11/2026) n'en font qu'une ; un résultat d'outil serveur sans son
 * appel plus haut dans la conversation est retiré, comme un bloc lancé (« caller ») par un code absent ; un appel
 * serveur jamais suivi de son résultat aussi, sauf dans la dernière réponse (un tour en pause que le serveur reprend).
 */
function tr_messages_paires_serveur(array $msgs): array {
    $out = [];
    foreach ($msgs as $m) {
        $prec = $out ? $out[count($out) - 1] : null;
        if ($m->role === 'assistant' && $prec && $prec->role === 'assistant' && is_array($prec->content) && is_array($m->content)) {
            $prec->content = array_merge($prec->content, $m->content);
            continue;
        }
        $out[] = $m;
    }
    // Les paires se lisent sur TOUTE la conversation, pas réponse par réponse (28/11/2026, diagnostic du serveur) : le code
    // lancé par la recherche web filtrée continue d'un tour à l'autre — son appel dans une réponse, ses recherches
    // (« caller » : ce code) et son résultat dans la suivante, après les outils de Troop. Retirer l'appel « sans
    // résultat dans la même réponse » donnait « source tool … not found for tool use block … ».
    $n = count($out); $resultats = []; $dernierAssistant = -1;
    foreach ($out as $k => $m) {
        if ($m->role !== 'assistant' || !is_array($m->content)) continue;
        $dernierAssistant = $k;
        foreach ($m->content as $b) if (tr_resultat_serveur($b)) $resultats[(string) $b->tool_use_id] = true;
    }
    $vus = [];
    foreach ($out as $k => $m) {
        if ($m->role !== 'assistant' || !is_array($m->content)) continue;
        $garde = [];
        foreach ($m->content as $b) {
            $source = is_object($b) && isset($b->caller->tool_id) ? (string) $b->caller->tool_id : '';
            if ($source !== '' && !isset($vus[$source])) continue;   // lancé par un code absent de l'historique
            if (is_object($b) && ($b->type ?? '') === 'server_tool_use' && isset($b->id)) {
                // Un appel jamais suivi de son résultat, nulle part : retiré, sauf dans la dernière réponse (en pause).
                if ($k !== $dernierAssistant && !isset($resultats[(string) $b->id])) continue;
                $vus[(string) $b->id] = true;
            } elseif (tr_resultat_serveur($b) && !isset($vus[(string) $b->tool_use_id])) continue;   // résultat sans appel plus haut
            $garde[] = $b;
        }
        $m->content = $garde ?: [(object) ['type' => 'text', 'text' => '(réponse interrompue)']];
    }
    return $out;
}

function tr_corps(array $conv, string $role, array $messages, ?string $effort = null): array {
    $outils = tr_outils_permis(array_merge(tr_outils($role), tr_outils_serveur()));   // ce que la personne a le droit de faire
    return [
        'model' => tr_modele(),
        'max_tokens' => 16000,   // 64 000 jusqu'au 29/11/2026 : une réponse plafonne à ≈ 0,16 $ de sortie sur Sonnet 5.5
        'system' => [['type' => 'text', 'text' => (string) $conv['systeme'], 'cache_control' => ['type' => 'ephemeral']]],
        'tools' => $outils,
        'messages' => $messages,
        'thinking' => ['type' => 'adaptive', 'display' => 'updates', 'block_binding' => ['prefix_mismatch_behavior' => 'drop_block']],
        'output_config' => ['effort' => $effort ?? tr_effort()],
        'fallbacks' => 'default',
        'cache_control' => ['type' => 'ephemeral'],
    ];
}

/** Le contexte du moment, ajouté en message « system » après le message du PDG. */
function tr_contexte(array $conv, string $texte = ''): string {
    tr_caractere_ajouts();
    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $l = ['Maintenant : ' . $jours[(int) date('w')] . ' ' . date('d.m.Y H:i') . ' (' . date_default_timezone_get() . ').'];
    // Un consultant ou un franchisé : son contexte à lui, rien du siège (ni missions, ni actions, ni budget, ni dépôts —
    // et surtout, ses questions ne « consomment » pas les nouvelles destinées au PDG).
    if (!tr_est_pdg()) {
        $moi = tr_moi();
        $prenom = trim((string) preg_replace('/\s.*$/u', '', (string) $moi['nom']));
        if ($texte !== '' && tr_presentation_demandee($texte))
            $l[] = "Il veut que tu présentes tes postes : à l'oral, nomme-les en une phrase chacun, sans [[role:…]].";
        if ($texte !== '' && tr_est_salutation($texte)) $l[] = "Il te salue. Réponds : « Hello $prenom ! Comment puis-je t'aider ? »";
        if ($texte !== '' && ($rd = tr_role_devine($texte)) !== null && ($ft = tr_fiche_texte($rd, false)) !== '') $l[] = $ft;   // la fiche du poste
        foreach (tr_tous("SELECT a.* FROM ai_tro_actions a JOIN ai_tro_questions q ON q.id = a.question_id AND q.client_id = a.client_id WHERE a.client_id = ? AND q.personne_id = ? AND a.statut IN ('fait','refuse','erreur') AND a.signale = 0 AND a.genre <> 'graphique'", [tr_client(), (int) $moi['id']]) as $a) {
            $l[] = "Action #{$a['id']} « {$a['titre']} » : " . ['fait' => 'confirmée et faite', 'refuse' => 'refusée', 'erreur' => 'échec'][$a['statut']];
            tr_maj('ai_tro_actions', (int) $a['id'], ['signale' => 1]);
        }
        return implode("\n", $l);
    }
    if (tr_budget_niveau() >= 1) { $j = tr_budget_jour();
        $l[] = sprintf('Budget du jour presque épuisé (≈ %s € dépensés sur %s €) : réponds court, sans mission ni audit, et dis-le au PDG en une phrase.', tr_euros($j['depense']), tr_euros($j['budget'])); }
    if ($texte !== '' && tr_presentation_demandee($texte))
        $l[] = "Le PDG veut que tu présentes tes postes : à l'oral, nomme les six en une phrase chacun (ce qu'il fait, ce dont il rend compte), sans [[role:…]] ; l'écran montre déjà leurs fiches, pas besoin de [[ecran]].";
    if ($texte !== '' && tr_est_salutation($texte)) {
        $o = tr_objectif_jour();
        $l[] = 'Le PDG te salue. ' . ($o !== null ? "Le réseau est à {$o['pct']} % de l'objectif du jour ({$o['ca']} € réalisés sur {$o['objectif']} €). " : "Pas d'objectif du jour lisible : pas de chiffre. ")
            . 'Réponds : « ' . tr_phrase_accueil() . ' »';
    }
    if ($texte !== '' && ($rd = tr_role_devine($texte)) !== null && ($ft = tr_fiche_texte($rd, true)) !== '') $l[] = $ft;   // la fiche du poste et ses leçons
    if (isset($rd) && $rd !== null && ($jt = tr_jauge_texte($rd)) !== '') $l[] = $jt;   // son humeur, par ses seuils
    if (($d = tr_durees_reelles()) !== '') $l[] = $d;   // pour annoncer juste combien de temps il va chercher
    $ch = tr_caractere_changements((int) $conv['caractere_version']);
    if ($ch !== '') { $l[] = $ch; tr_maj('ai_tro_conversations', (int) $conv['id'], ['caractere_version' => tr_caractere_version()]); }
    foreach (tr_tous("SELECT * FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NULL AND statut IN ('fini','erreur','arrete') AND signale = 0 ORDER BY id", [tr_client()]) as $m) {
        $l[] = "Mission #{$m['id']} « {$m['titre']} » terminée ({$m['statut']}) :\n" . tr_couper((string) ($m['resultat'] ?: $m['erreur']), 3000);
        tr_maj('ai_tro_missions', (int) $m['id'], ['signale' => 1]);
    }
    $enc = tr_tous("SELECT id, titre, progression FROM ai_tro_missions WHERE client_id = ? AND parent_id IS NULL AND statut = 'en_cours'", [tr_client()]);
    if ($enc) $l[] = 'Missions en cours : ' . implode(' ; ', array_map(fn($m) => "#{$m['id']} {$m['titre']} ({$m['progression']} %)", $enc));
    foreach (tr_tous("SELECT * FROM ai_tro_actions WHERE client_id = ? AND statut IN ('fait','refuse','erreur') AND signale = 0", [tr_client()]) as $a) {
        $l[] = "Action #{$a['id']} « {$a['titre']} » : " . ['fait' => 'confirmée et faite', 'refuse' => 'refusée par le PDG', 'erreur' => 'échec'][$a['statut']] . ($a['resultat'] ? " — {$a['resultat']}" : '');
        tr_maj('ai_tro_actions', (int) $a['id'], ['signale' => 1]);
    }
    $att = (int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ? AND statut = 'attente'", [tr_client()]);
    if ($att) $l[] = "$att action(s) attendent la confirmation du PDG.";
    $dep = (int) tr_val('SELECT COUNT(*) FROM ai_tro_depots WHERE client_id = ? AND actif = 1', [tr_client()]);
    $cop = (int) tr_val('SELECT COUNT(*) FROM ai_tro_depots WHERE client_id = ? AND actif = 1 AND instantane IS NOT NULL', [tr_client()]);
    $l[] = "Connu : $dep dépôts ($cop copiés), " . (int) tr_val('SELECT COUNT(*) FROM ai_tro_api WHERE client_id = ?', [tr_client()]) . ' API, ' . (int) tr_val('SELECT COUNT(*) FROM ai_tro_memoire WHERE client_id = ? AND archive = 0', [tr_client()]) . ' entrées de mémoire.'
         . (tr_jetons_github() ? '' : ' Aucun jeton GitHub : le PDG doit en coller un dans les Réglages de Troop (Dépôts et API).');
    return implode("\n", $l);
}

/**
 * Fait tourner la conversation jusqu'à la fin du tour.
 * $emettre(type, données) : pour la page (texte, statut, modele) ; null pour un worker.
 * $ctx : role (troop|sousagent|audit|dossier), question_id, mission_id, battement (callable).
 */
function tr_boucle(array $conv, array $ctx, ?callable $emettre = null, int $max = 40): array {
    $role = $ctx['role'] ?? 'troop';
    $res = ['texte' => '', 'stop' => '', 'modele' => '', 'sources' => [], 'rapport' => null, 'resume' => null, 'tours' => 0, 'budget_mois' => ''];
    $emit = fn(string $t, array $d = []) => $emettre ? $emettre($t, $d) : null;
    $suite = false; $pauses = 0;   // la dernière réponse était en pause (pause_turn) : on la renvoie telle quelle, le serveur reprend
    for ($i = 0; $i < $max; $i++) {
        if (isset($ctx['continuer']) && !($ctx['continuer'])()) { $res['stop'] = 'arret'; break; }
        $msgs = tr_messages((int) $conv['id']);
        $der = end($msgs);
        // Reprise : la dernière réponse attend ses résultats d'outils.
        if (!$suite && $der && $der->role === 'assistant') {
            $appels = array_values(array_filter((array) $der->content, fn($b) => ($b->type ?? '') === 'tool_use'));
            if (!$appels) break;
            $fin = tr_executer_appels($appels, $conv, $ctx, $emit, $res);
            if ($fin) break;
            continue;
        }
        // Le budget du mois du client et son statut (src/conso.php : suspendu, il s'arrête aussi, A4), puis le plafond du
        // jour, avant chaque appel : un tour long ou une mission s'arrête là, même en cours (budget_mois : la mission d'un
        // sous-agent s'arrête, tr_worker).
        $mois = tr_budget_client_refus();
        if ($mois !== '' || (!empty($ctx['expres']) ? tr_expres_arret((int) $ctx['expres']) : (tr_budget_niveau() >= 2 || tr_budget_refus() !== ''))) {
            // l'arrêt est dit à la personne dans sa langue (lot 3), à la suite de la réponse
            $res['texte'] .= "\n[[quota]] " . ($mois !== '' ? $mois : (!empty($ctx['expres']) ? tr_t('Plafond de l\'analyse complète atteint : je m\'arrête là, avec ce que j\'ai.')
                : tr_t('Plafond du jour atteint : je m\'arrête là jusqu\'à minuit.')));
            $res['stop'] = 'budget';
            $res['budget_mois'] = $mois;
            break;
        }
        $corps = tr_corps($conv, $role, $msgs, $ctx['effort'] ?? null);
        $dernierBattement = time();
        try {
            $msg = tr_claude_flux($corps, function (string $t, stdClass $e) use ($emit, &$res, $ctx, &$dernierBattement) {
                if ($t === 'message_start') { $res['modele'] = (string) ($e->message->model ?? ''); $emit('modele', ['modele' => $res['modele']]); }
                elseif ($t === 'content_block_delta' && ($e->delta->type ?? '') === 'text_delta') $emit('texte', ['t' => $e->delta->text]);
                elseif ($t === 'content_block_delta' && ($e->delta->type ?? '') === 'thinking_delta' && trim((string) $e->delta->thinking) !== '') $emit('reflexion', ['t' => $e->delta->thinking]);
                elseif ($t === 'content_block_start' && ($e->content_block->type ?? '') === 'tool_use') { [$h, $s] = tr_outil_statut((string) $e->content_block->name, null); $emit('statut', ['humeur' => $h, 'texte' => $s . '…']); }
                elseif ($t === 'content_block_start' && ($e->content_block->type ?? '') === 'server_tool_use') { [$h, $s] = tr_outil_statut((string) $e->content_block->name, null); $emit('statut', ['humeur' => $h, 'texte' => $s . '…']); }
                elseif ($t === 'content_block_start' && ($e->content_block->type ?? '') === 'fallback') $emit('modele', ['modele' => (string) ($e->content_block->to->model ?? ''), 'relais' => true]);
                if (isset($ctx['battement']) && time() - $dernierBattement >= 20) { $dernierBattement = time(); ($ctx['battement'])(); }
            });
        } catch (TrRefusApi $e) {
            // La porte de tr_claude_flux (402 budget : le budget du mois atteint, ou le client suspendu, entre la
            // vérification ci-dessus et l'appel ; registre 95, A4) : le tour s'arrête comme à la vérification, il ne
            // finit pas en erreur (la mission d'un sous-agent s'arrête, tr_worker).
            if ($e->type === 'budget') {
                $res['texte'] .= "\n[[quota]] " . $e->getMessage();
                $res['stop'] = 'budget';
                $res['budget_mois'] = $e->getMessage();
                break;
            }
            // La recherche web n'est pas ouverte pour ce compte : on la coupe et on recommence.
            // L'API refuse de relire des blocs d'outils serveur de l'historique : la conversation passe en mode de secours
            // (sans ces anciens blocs) et la question repart, une fois.
            if ($e->http === 400 && preg_match('/tool_use_id|server_tool_use|source tool|tool use block|_tool_result/i', $e->getMessage())
                && tr_reglage('conv.' . (int) $conv['id'] . '.sans_serveur', '') === '') {
                error_log('trooper : conversation #' . (int) $conv['id'] . ' en mode sans outils serveur — ' . tr_sans_secret($e->getMessage()));
                tr_reglage_ecrire('conv.' . (int) $conv['id'] . '.sans_serveur', tr_maintenant() . ' ' . mb_substr($e->getMessage(), 0, 300));
                continue;
            }
            if ($e->http === 400 && preg_match('/web_(search|fetch)/i', $e->getMessage()) && tr_reglage('web') === '1') {
                tr_reglage_ecrire('web', '0');
                tr_maj('ai_tro_conversations', (int) $conv['id'], ['outils_empreinte' => tr_empreinte_outils($role)]);
                continue;
            }
            throw $e;
        }
        $content = tr_contenu_rejouable($msg->content);
        // La suite d'un tour en pause complète la même réponse : deux messages assistant à la suite, l'API lit un résultat
        // d'outil serveur sans son appel (« code_execution_tool_result … must have a corresponding server_tool_use »).
        if ($suite) tr_message_completer((int) $conv['id'], $content, (string) ($msg->model ?? ''), $msg->usage ?? null);
        else tr_message_ajouter((int) $conv['id'], 'assistant', $content, (string) ($msg->model ?? ''), $msg->usage ?? null);
        $u = $msg->usage ?? new stdClass();
        $jetons = (int) ($u->input_tokens ?? 0) + (int) ($u->cache_read_input_tokens ?? 0) + (int) ($u->cache_creation_input_tokens ?? 0) + (int) ($u->output_tokens ?? 0);
        tr_q('UPDATE ai_tro_conversations SET jetons = ?, maj = ? WHERE id = ? AND client_id = ?', [$jetons, tr_maintenant(), (int) $conv['id'], tr_client()]);
        $res['texte'] .= tr_texte($content);
        $res['modele'] = (string) ($msg->model ?? $res['modele']);
        $res['stop'] = (string) ($msg->stop_reason ?? '');
        $res['tours']++;
        $suite = $res['stop'] === 'pause_turn';
        if ($suite) { if (++$pauses > 8) break; continue; }   // le serveur reprend là où il s'était arrêté (sans « Continue »)
        if ($res['stop'] === 'refusal') { $res['refus'] = (string) ($msg->stop_details->category ?? ''); break; }
        if ($res['stop'] !== 'tool_use') break;
        $appels = array_values(array_filter($content, fn($b) => ($b->type ?? '') === 'tool_use'));
        if (!$appels) break;
        if (tr_executer_appels($appels, $conv, $ctx, $emit, $res)) break;
    }
    return $res;
}

/** Exécute les appels d'outils d'une réponse ; tous les résultats dans UN message. Rend vrai si la tâche est finie (rendre_rapport). */
function tr_executer_appels(array $appels, array $conv, array $ctx, callable $emit, array &$res): bool {
    $resultats = []; $fini = false;
    foreach ($appels as $b) {
        $nom = (string) $b->name;
        [$h, $s] = tr_outil_statut($nom, $b->input ?? null);
        $emit('statut', ['humeur' => $h, 'texte' => $s]);
        if (isset($ctx['etape'])) ($ctx['etape'])($s);
        tr_signe_de_vie();
        if (!empty($b->_json_invalide) || !isset($b->input) || !is_object($b->input)) {
            $resultats[] = ['type' => 'tool_result', 'tool_use_id' => $b->id, 'content' => 'INVALID_JSON : entrée incomplète, recommence cet appel.', 'is_error' => true];
            continue;
        }
        if ($nom === 'rendre_rapport') {
            $res['rapport'] = (string) ($b->input->rapport ?? '');
            $res['resume'] = (string) ($b->input->resume ?? '');
            $res['bilan'] = isset($b->input->bilan) && is_numeric($b->input->bilan) ? (int) $b->input->bilan : null;
            $resultats[] = ['type' => 'tool_result', 'tool_use_id' => $b->id, 'content' => 'Rapport reçu. Merci.'];
            $fini = true;
            continue;
        }
        try { [$txt, $err] = tr_outil_executer($nom, $b->input, $ctx); }
        catch (Throwable $e) { [$txt, $err] = ['Erreur : ' . tr_sans_secret($e->getMessage()), true]; }
        if (in_array($nom, ['lire_fichier', 'chercher_code', 'lister_fichiers', 'chercher_classes'], true) && !$err) {
            $src = trim(($b->input->depot ?? '') . (isset($b->input->chemin) ? '/' . $b->input->chemin : ''), '/');
            if ($src === '' && $nom === 'chercher_code') $src = 'code : ' . mb_substr((string) ($b->input->motif ?? ''), 0, 40);
            if ($src !== '' && !in_array($src, $res['sources'], true)) $res['sources'][] = $src;
        }
        $r = ['type' => 'tool_result', 'tool_use_id' => $b->id, 'content' => $txt === '' || $txt === [] ? '(vide)' : $txt];   // un tableau : des blocs (texte, images)
        if ($err) $r['is_error'] = true;
        $resultats[] = $r;
    }
    tr_message_ajouter((int) $conv['id'], 'user', $resultats);
    return $fini;
}

/** Un tour de conversation avec le PDG (appelé par api/parler.php). */
/**
 * Une photo envoyée avec une question (29/11/2026, Sam : « Assistant technique (possibilité de mettre une photo) : est-ce
 * que c'est poussé, est-ce bien cuit ? ») : une image data: (JPEG, PNG ou WebP, 6 Mo au plus) vérifiée, rangée dans les
 * données de Troop (photos/). Rend [chemin relatif, type]. Le message garde ce chemin, pas l'image : tr_messages la
 * remet en base64 pour le tour de sa question seulement (une photo ne se repaie pas à chaque tour).
 */
const TR_PHOTO_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const TR_PHOTO_MAX = 6 * 1024 * 1024;
function tr_photo_ranger(string $data): array {
    if (!preg_match('#^data:(image/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=\s]+)$#', $data, $m)) throw new InvalidArgumentException(tr_t('photo illisible (JPEG, PNG ou WebP attendu)'));
    $bin = base64_decode(preg_replace('/\s+/', '', $m[2]), true);
    if ($bin === false || $bin === '') throw new InvalidArgumentException(tr_t('photo illisible'));
    if (strlen($bin) > TR_PHOTO_MAX) throw new InvalidArgumentException(tr_t('photo trop lourde (6 Mo au plus)'));
    $i = @getimagesizefromstring($bin);
    if (!$i || ($i['mime'] ?? '') !== $m[1] || $i[0] < 32 || $i[1] < 32) throw new InvalidArgumentException(tr_t('ce n\'est pas une photo lisible'));
    $rel = 'photos/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . TR_PHOTO_TYPES[$m[1]];
    tr_donnees('photos');
    if (file_put_contents(tr_donnees() . '/' . $rel, $bin) === false) throw new RuntimeException('photo non enregistrée');
    return [$rel, $m[1]];
}

/** La consigne jointe à une photo : qui répond, et ce qu'on juge sur un produit. */
const TR_PHOTO_CONSIGNE = "[Photo jointe. Si c'est un produit de boulangerie ou de pâtisserie, c'est l'assistant technique qui répond ([[role:assistant-technique]]) : le produit reconnu ; la POUSSE (volume, alvéoles, grigne ou feuilletage) ; la CUISSON (couleur de la croûte, dessous, brillance) ; la forme et la régularité de la fournée ; ton verdict (bien poussé ? bien cuit ?), la cause probable et la correction. Dis ta confiance ; si la photo ne suffit pas (floue, sombre, de trop loin), dis-le et demande une vue de dessus, de profil, et le dessous. Pas de verdict sanitaire sur une photo.]";

function tr_parler(string $texte, ?callable $emettre = null, bool $nouvelle = false, string $photo = ''): array {
    // Le budget du mois du client atteint (tous, le dirigeant compris ; l'exploitant le relève) ; le plafond du jour
    // atteint : pas d'appel à Claude jusqu'à minuit (le PDG peut le remonter dans la roue). Un consultant ou un
    // franchisé : son plafond (0 € = pas encore ouvert) et celui du réseau, réglés au back office.
    $refus = tr_budget_refus();
    if ($refus !== '' || (tr_est_pdg() && tr_budget_niveau() >= 2)) {
        $j = tr_budget_jour();
        $parole = $refus !== '' ? $refus : tr_t('Plafond du jour atteint : environ %s euros dépensés sur %s. Je me tais jusqu\'à minuit, sauf si tu le remontes dans les Réglages de Troop.', tr_euros($j['depense']), tr_euros($j['budget']));
        $qid = tr_inserer('ai_tro_questions', ['texte' => mb_substr($texte, 0, 4000), 'statut' => 'en_cours', 'humeur' => 'quota', 'parole' => $parole,
            'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
        if ($emettre) $emettre('question', ['id' => $qid]);
        $d = tr_decouper("[[quota]] $parole");
        tr_maj('ai_tro_questions', $qid, ['statut' => 'repondu', 'maj' => tr_maintenant()]);
        return ['question' => tr_question((int) $qid)] + $d;
    }
    $ph = $photo !== '' ? tr_photo_ranger($photo) : null;   // refusée avant toute question si elle est illisible
    $conv = tr_conversation_courante($nouvelle);
    $qid = tr_inserer('ai_tro_questions', ['conversation_id' => (int) $conv['id'], 'texte' => mb_substr($texte, 0, 4000), 'statut' => 'en_cours',
        'humeur' => 'reflechit', 'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    if ($emettre) $emettre('question', ['id' => $qid]);
    // le poste, tout de suite ; une photo sans autre indice : l'assistant technique (s'il est actif)
    $rd = tr_role_devine($texte) ?? ($ph && isset(tr_roles()['assistant-technique']) ? 'assistant-technique' : null);
    if ($emettre && $rd !== null) $emettre('role', ['role' => $rd, 'bilan' => 3]);
    // Le PDG salue et l'objectif du jour est dépassé : Troop danse (« si on dépasse les 100 %, un Trooper dansant »).
    // Seuil, durée, danses et texte : le back office (tr_danse_cfg).
    if ($emettre && tr_est_salutation($texte) && tr_danse_pour($oj = tr_objectif_jour(), 'salut')) $emettre('danse', ['pct' => $oj['pct'], 'cfg' => tr_danse_cfg()]);
    $equipe = tr_presentation_demandee($texte);   // « présente tes postes » : la fiche de l'équipe, tout de suite
    if ($emettre && $equipe) $emettre('equipe', ['roles' => tr_equipe()]);
    tr_message_ajouter((int) $conv['id'], 'user', $ph ? [['type' => 'image', 'tr_photo' => $ph[0], 'media_type' => $ph[1]], ['type' => 'text', 'text' => $texte . "\n\n" . TR_PHOTO_CONSIGNE]]
        : [['type' => 'text', 'text' => $texte]]);
    if ($ph) tr_maj('ai_tro_questions', $qid, ['texte' => mb_substr('📷 ' . $texte, 0, 4000)]);
    tr_message_ajouter((int) $conv['id'], 'system', tr_contexte($conv, $texte));
    try {
        $effort = tr_budget_niveau() >= 1 ? 'low' : tr_effort_pour($texte);   // budget dépassé : réponses rapides
        if ($emettre) $emettre('effort', ['effort' => $effort]);
        $r = tr_boucle($conv, ['role' => 'troop', 'question_id' => $qid, 'effort' => $effort], $emettre);
    } catch (Throwable $e) {
        // la parole rangée se montre dans Questions : jamais le texte d'une panne (I1), le détail au journal du serveur
        $msg = tr_message_personne($e, "question #$qid", true);
        tr_maj('ai_tro_questions', $qid, ['statut' => 'erreur', 'humeur' => 'erreur', 'parole' => $msg, 'maj' => tr_maintenant()]);
        throw $e;
    }
    $d = tr_decouper($r['texte']);
    if (!empty($d['role']) && tr_est_pdg() && ($jb = tr_jauge_bilan((string) $d['role'])) !== null && $jb !== $d['bilan']) {   // la jauge du poste impose son humeur
        $d['bilan'] = $jb; $d['portrait'] = preg_replace('/_H[1-5]-[a-z\-]+\.svg$/', sprintf('_H%d-%s.svg', $jb, TR_BILANS[$jb]), (string) $d['portrait']);
    }
    if ($equipe) { $d['equipe'] = tr_equipe(); $d['role'] = null; $d['portrait'] = null; }
    if (($r['stop'] ?? '') === 'refusal') { $d['humeur'] = 'gene'; if ($d['parole'] === '') $d['parole'] = 'Ça, je ne peux pas le traiter. Reformule autrement.'; }
    $mission = tr_val('SELECT id FROM ai_tro_missions WHERE client_id = ? AND question_id = ? AND parent_id IS NULL ORDER BY id DESC LIMIT 1', [tr_client(), $qid]);
    $attente = (int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE client_id = ? AND question_id = ? AND statut = 'attente'", [tr_client(), $qid]);
    $genre = (int) tr_val('SELECT COUNT(*) FROM ai_tro_memoire WHERE client_id = ? AND question_id = ?', [tr_client(), $qid]) ? (string) tr_val('SELECT genre FROM ai_tro_memoire WHERE client_id = ? AND question_id = ? ORDER BY id LIMIT 1', [tr_client(), $qid]) : 'question';
    $mfin = $mission && in_array((string) tr_val('SELECT statut FROM ai_tro_missions WHERE id = ? AND client_id = ?', [(int) $mission, tr_client()]), TR_TERMINES, true);
    if ($mfin) {   // la mission a déjà fini (et rempli la question) pendant ce tour
        tr_maj('ai_tro_questions', $qid, ['sources' => json_encode($r['sources'], JSON_UNESCAPED_UNICODE), 'modele' => $r['modele'], 'mission_id' => (int) $mission, 'maj' => tr_maintenant()]);
        return ['question' => tr_question((int) $qid)] + $d;
    }
    tr_maj('ai_tro_questions', $qid, ['role' => (string) ($d['role'] ?? ''), 'bilan' => $d['bilan'] ?? null, 'parole' => $d['parole'], 'detail' => $d['detail'], 'humeur' => $d['humeur'], 'choix' => json_encode($d['choix'], JSON_UNESCAPED_UNICODE),
        'sources' => json_encode($r['sources'], JSON_UNESCAPED_UNICODE), 'modele' => $r['modele'], 'mission_id' => $mission ?: null, 'genre' => $genre,
        'statut' => $mission ? 'mission' : ($attente ? 'attente' : 'repondu'), 'maj' => tr_maintenant()]);
    return ['question' => tr_question((int) $qid)] + $d;
}

function tr_question(int $id): ?array {
    $q = tr_un('SELECT * FROM ai_tro_questions WHERE id = ? AND client_id = ?', [$id, tr_client()]);
    if (!$q) return null;
    $q['choix'] = json_decode((string) ($q['choix'] ?? '[]'), true) ?: [];
    $q['sources'] = json_decode((string) ($q['sources'] ?? '[]'), true) ?: [];
    $q['actions'] = tr_tous('SELECT id, genre, titre, statut, resultat, params FROM ai_tro_actions WHERE client_id = ? AND question_id = ? ORDER BY id', [tr_client(), $id]);
    // Le portrait du poste qui a répondu, à son bilan (un rapport, une réponse de poste).
    $roles = tr_roles(true);
    $q['portrait'] = ($q['role'] ?? '') !== '' && isset($roles[$q['role']]) && !empty($q['bilan'])
        ? sprintf('metiers/trooper_M04-direction_%s_%s_H%d-%s.svg', $roles[$q['role']][1], $q['role'], (int) $q['bilan'], TR_BILANS[(int) $q['bilan']]) : null;
    $q['role_nom'] = ($q['role'] ?? '') !== '' && isset($roles[$q['role']]) ? $roles[$q['role']][0] : null;
    foreach ($q['actions'] as &$a) {
        $p = json_decode((string) $a['params'], true) ?: [];
        $a['depot'] = $p['depot'] ?? '';
        $a['fichiers'] = array_map(fn($f) => ['chemin' => $f['chemin'], 'lignes' => substr_count((string) $f['contenu'], "\n") + 1], (array) ($p['fichiers'] ?? []));
        $a['description'] = $p['description'] ?? '';
        $a['requete'] = isset($p['methode']) ? $p['methode'] . ' ' . $p['chemin'] : '';
        $a['numero'] = (string) ($p['numero'] ?? '');
        $a['message'] = (string) ($p['message'] ?? '');
        if ($a['genre'] === 'facebook') $a['apercu'] = ['pages' => (array) ($p['pages'] ?? []), 'images' => (array) ($p['images'] ?? []),
            'programme' => !empty($p['programme']) ? ['date' => $p['programme']['date'], 'heure' => $p['programme']['heure'], 'texte' => tr_fb_quand($p['programme'])] : null];
        if ($a['genre'] === 'affiche') $a['affiche'] = ['titre' => (string) ($p['titre'] ?? ''), 'ko' => (int) ($p['ko'] ?? 0)];
        if ($a['genre'] === 'graphique') $a['graphique'] = $p;
        if ($a['genre'] === 'api') $a['arguments'] = mb_substr((string) json_encode($p['arguments'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 600);   // ce qui partira
        unset($a['params']);
    }
    return $q;
}
