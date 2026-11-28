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

const TR_JETONS_MAX_CONVERSATION = 600_000;

function tr_empreinte_outils(string $role): string {
    return substr(sha1(json_encode([tr_outils($role), tr_outils_serveur()])), 0, 16);
}

/** La conversation du jour avec Troop (une nouvelle chaque jour, ou quand elle
 *  devient trop longue, ou quand les outils ont changé). */
function tr_conversation_courante(bool $nouvelle = false): array {
    $emp = tr_empreinte_outils('troop');
    if (!$nouvelle) {
        $c = tr_un("SELECT * FROM troop_conversations WHERE type = 'troop' AND close = 0 ORDER BY id DESC LIMIT 1");
        if ($c && substr((string) $c['cree'], 0, 10) === date('Y-m-d') && (int) $c['jetons'] < TR_JETONS_MAX_CONVERSATION && $c['outils_empreinte'] === $emp) return $c;
        if ($c) tr_maj('troop_conversations', (int) $c['id'], ['close' => 1]);
    } else {
        tr_q("UPDATE troop_conversations SET close = 1 WHERE type = 'troop' AND close = 0");
    }
    $id = tr_inserer('troop_conversations', ['type' => 'troop', 'titre' => 'Conversation du ' . date('d.m.Y H:i'), 'systeme' => tr_systeme('troop'),
        'outils_empreinte' => $emp, 'caractere_version' => tr_caractere_version(), 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    return tr_un('SELECT * FROM troop_conversations WHERE id = ?', [$id]);
}

function tr_conversation_creer(string $type, string $systeme, string $role): array {
    $id = tr_inserer('troop_conversations', ['type' => $type, 'titre' => '', 'systeme' => $systeme, 'outils_empreinte' => tr_empreinte_outils($role),
        'caractere_version' => tr_caractere_version(), 'close' => 1, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    return tr_un('SELECT * FROM troop_conversations WHERE id = ?', [$id]);
}

function tr_message_ajouter(int $conv, string $role, $contenu, string $modele = '', $conso = null): void {
    tr_inserer('troop_messages', ['conversation_id' => $conv, 'role' => $role,
        'contenu' => json_encode($contenu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'modele' => $modele, 'conso' => $conso === null ? null : json_encode($conso), 'cree' => tr_maintenant()]);
}

/** Les messages tels qu'on les renvoie à l'API (objets : {} reste {}). */
function tr_messages(int $conv): array {
    $out = [];
    foreach (tr_tous('SELECT role, contenu FROM troop_messages WHERE conversation_id = ? ORDER BY id', [$conv]) as $m) {
        $out[] = (object) ['role' => $m['role'], 'content' => json_decode((string) $m['contenu'])];
    }
    return $out;
}

function tr_corps(array $conv, string $role, array $messages): array {
    $outils = array_merge(tr_outils($role), tr_outils_serveur());
    return [
        'model' => tr_modele(),
        'max_tokens' => 64000,
        'system' => [['type' => 'text', 'text' => (string) $conv['systeme'], 'cache_control' => ['type' => 'ephemeral']]],
        'tools' => $outils,
        'messages' => $messages,
        'thinking' => ['type' => 'adaptive', 'display' => 'updates', 'block_binding' => ['prefix_mismatch_behavior' => 'drop_block']],
        'output_config' => ['effort' => tr_effort()],
        'fallbacks' => 'default',
        'cache_control' => ['type' => 'ephemeral'],
    ];
}

/** Le contexte du moment, ajouté en message « system » après le message du PDG. */
function tr_contexte(array $conv): string {
    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $l = ['Maintenant : ' . $jours[(int) date('w')] . ' ' . date('d.m.Y H:i') . ' (' . date_default_timezone_get() . ').'];
    $ch = tr_caractere_changements((int) $conv['caractere_version']);
    if ($ch !== '') { $l[] = $ch; tr_maj('troop_conversations', (int) $conv['id'], ['caractere_version' => tr_caractere_version()]); }
    foreach (tr_tous("SELECT * FROM troop_missions WHERE parent_id IS NULL AND statut IN ('fini','erreur','arrete') AND signale = 0 ORDER BY id") as $m) {
        $l[] = "Mission #{$m['id']} « {$m['titre']} » terminée ({$m['statut']}) :\n" . tr_couper((string) ($m['resultat'] ?: $m['erreur']), 3000);
        tr_maj('troop_missions', (int) $m['id'], ['signale' => 1]);
    }
    $enc = tr_tous("SELECT id, titre, progression FROM troop_missions WHERE parent_id IS NULL AND statut = 'en_cours'");
    if ($enc) $l[] = 'Missions en cours : ' . implode(' ; ', array_map(fn($m) => "#{$m['id']} {$m['titre']} ({$m['progression']} %)", $enc));
    foreach (tr_tous("SELECT * FROM troop_actions WHERE statut IN ('fait','refuse','erreur') AND signale = 0") as $a) {
        $l[] = "Action #{$a['id']} « {$a['titre']} » : " . ['fait' => 'confirmée et faite', 'refuse' => 'refusée par le PDG', 'erreur' => 'échec'][$a['statut']] . ($a['resultat'] ? " — {$a['resultat']}" : '');
        tr_maj('troop_actions', (int) $a['id'], ['signale' => 1]);
    }
    $att = (int) tr_val("SELECT COUNT(*) FROM troop_actions WHERE statut = 'attente'");
    if ($att) $l[] = "$att action(s) attendent la confirmation du PDG.";
    $dep = (int) tr_val('SELECT COUNT(*) FROM troop_depots WHERE actif = 1');
    $cop = (int) tr_val('SELECT COUNT(*) FROM troop_depots WHERE actif = 1 AND instantane IS NOT NULL');
    $l[] = "Connu : $dep dépôts ($cop copiés), " . (int) tr_val('SELECT COUNT(*) FROM troop_api') . ' API, ' . (int) tr_val('SELECT COUNT(*) FROM troop_memoire WHERE archive = 0') . ' entrées de mémoire.'
         . (tr_jetons_github() ? '' : ' Aucun jeton GitHub : le PDG doit en coller un dans la roue (Dépôts et API).');
    return implode("\n", $l);
}

/**
 * Fait tourner la conversation jusqu'à la fin du tour.
 * $emettre(type, données) : pour la page (texte, statut, modele) ; null pour un worker.
 * $ctx : role (troop|sousagent|audit|dossier), question_id, mission_id, battement (callable).
 */
function tr_boucle(array $conv, array $ctx, ?callable $emettre = null, int $max = 40): array {
    $role = $ctx['role'] ?? 'troop';
    $res = ['texte' => '', 'stop' => '', 'modele' => '', 'sources' => [], 'rapport' => null, 'resume' => null, 'tours' => 0];
    $emit = fn(string $t, array $d = []) => $emettre ? $emettre($t, $d) : null;
    for ($i = 0; $i < $max; $i++) {
        if (isset($ctx['continuer']) && !($ctx['continuer'])()) { $res['stop'] = 'arret'; break; }
        $msgs = tr_messages((int) $conv['id']);
        $der = end($msgs);
        // Reprise : la dernière réponse attend ses résultats d'outils.
        if ($der && $der->role === 'assistant') {
            $appels = array_values(array_filter((array) $der->content, fn($b) => ($b->type ?? '') === 'tool_use'));
            if (!$appels) break;
            $fin = tr_executer_appels($appels, $conv, $ctx, $emit, $res);
            if ($fin) break;
            continue;
        }
        $corps = tr_corps($conv, $role, $msgs);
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
            // La recherche web n'est pas ouverte pour ce compte : on la coupe et on recommence.
            if ($e->http === 400 && preg_match('/web_(search|fetch)/i', $e->getMessage()) && tr_reglage('web') === '1') {
                tr_reglage_ecrire('web', '0');
                tr_maj('troop_conversations', (int) $conv['id'], ['outils_empreinte' => tr_empreinte_outils($role)]);
                continue;
            }
            throw $e;
        }
        $content = tr_contenu_rejouable($msg->content);
        tr_message_ajouter((int) $conv['id'], 'assistant', $content, (string) ($msg->model ?? ''), $msg->usage ?? null);
        $u = $msg->usage ?? new stdClass();
        $jetons = (int) ($u->input_tokens ?? 0) + (int) ($u->cache_read_input_tokens ?? 0) + (int) ($u->cache_creation_input_tokens ?? 0) + (int) ($u->output_tokens ?? 0);
        tr_q('UPDATE troop_conversations SET jetons = ?, maj = ? WHERE id = ?', [$jetons, tr_maintenant(), (int) $conv['id']]);
        $res['texte'] .= tr_texte($content);
        $res['modele'] = (string) ($msg->model ?? $res['modele']);
        $res['stop'] = (string) ($msg->stop_reason ?? '');
        $res['tours']++;
        if ($res['stop'] === 'pause_turn') continue;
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
        if (!empty($b->_json_invalide) || !isset($b->input) || !is_object($b->input)) {
            $resultats[] = ['type' => 'tool_result', 'tool_use_id' => $b->id, 'content' => 'INVALID_JSON : entrée incomplète, recommence cet appel.', 'is_error' => true];
            continue;
        }
        if ($nom === 'rendre_rapport') {
            $res['rapport'] = (string) ($b->input->rapport ?? '');
            $res['resume'] = (string) ($b->input->resume ?? '');
            $resultats[] = ['type' => 'tool_result', 'tool_use_id' => $b->id, 'content' => 'Rapport reçu. Merci.'];
            $fini = true;
            continue;
        }
        [$txt, $err] = tr_outil_executer($nom, $b->input, $ctx);
        if (in_array($nom, ['lire_fichier', 'chercher_code', 'lister_fichiers', 'chercher_classes'], true) && !$err) {
            $src = trim(($b->input->depot ?? '') . (isset($b->input->chemin) ? '/' . $b->input->chemin : ''), '/');
            if ($src === '' && $nom === 'chercher_code') $src = 'code : ' . mb_substr((string) ($b->input->motif ?? ''), 0, 40);
            if ($src !== '' && !in_array($src, $res['sources'], true)) $res['sources'][] = $src;
        }
        $r = ['type' => 'tool_result', 'tool_use_id' => $b->id, 'content' => $txt === '' ? '(vide)' : $txt];
        if ($err) $r['is_error'] = true;
        $resultats[] = $r;
    }
    tr_message_ajouter((int) $conv['id'], 'user', $resultats);
    return $fini;
}

/** Un tour de conversation avec le PDG (appelé par api/parler.php). */
function tr_parler(string $texte, ?callable $emettre = null, bool $nouvelle = false): array {
    $conv = tr_conversation_courante($nouvelle);
    $qid = tr_inserer('troop_questions', ['conversation_id' => (int) $conv['id'], 'texte' => mb_substr($texte, 0, 4000), 'statut' => 'en_cours',
        'humeur' => 'reflechit', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    if ($emettre) $emettre('question', ['id' => $qid]);
    tr_message_ajouter((int) $conv['id'], 'user', [['type' => 'text', 'text' => $texte]]);
    tr_message_ajouter((int) $conv['id'], 'system', tr_contexte($conv));
    try {
        $r = tr_boucle($conv, ['role' => 'troop', 'question_id' => $qid], $emettre);
    } catch (Throwable $e) {
        $msg = tr_sans_secret($e->getMessage());
        tr_maj('troop_questions', $qid, ['statut' => 'erreur', 'humeur' => 'erreur', 'parole' => $msg, 'maj' => tr_maintenant()]);
        throw $e;
    }
    $d = tr_decouper($r['texte']);
    if (($r['stop'] ?? '') === 'refusal') { $d['humeur'] = 'gene'; if ($d['parole'] === '') $d['parole'] = 'Ça, je ne peux pas le traiter. Reformule autrement.'; }
    $mission = tr_val('SELECT id FROM troop_missions WHERE question_id = ? AND parent_id IS NULL ORDER BY id DESC LIMIT 1', [$qid]);
    $attente = (int) tr_val("SELECT COUNT(*) FROM troop_actions WHERE question_id = ? AND statut = 'attente'", [$qid]);
    $genre = (int) tr_val('SELECT COUNT(*) FROM troop_memoire WHERE question_id = ?', [$qid]) ? (string) tr_val('SELECT genre FROM troop_memoire WHERE question_id = ? ORDER BY id LIMIT 1', [$qid]) : 'question';
    $mfin = $mission && in_array((string) tr_val('SELECT statut FROM troop_missions WHERE id = ?', [(int) $mission]), TR_TERMINES, true);
    if ($mfin) {   // la mission a déjà fini (et rempli la question) pendant ce tour
        tr_maj('troop_questions', $qid, ['sources' => json_encode($r['sources'], JSON_UNESCAPED_UNICODE), 'modele' => $r['modele'], 'mission_id' => (int) $mission, 'maj' => tr_maintenant()]);
        return ['question' => tr_question((int) $qid)] + $d;
    }
    tr_maj('troop_questions', $qid, ['parole' => $d['parole'], 'detail' => $d['detail'], 'humeur' => $d['humeur'], 'choix' => json_encode($d['choix'], JSON_UNESCAPED_UNICODE),
        'sources' => json_encode($r['sources'], JSON_UNESCAPED_UNICODE), 'modele' => $r['modele'], 'mission_id' => $mission ?: null, 'genre' => $genre,
        'statut' => $mission ? 'mission' : ($attente ? 'attente' : 'repondu'), 'maj' => tr_maintenant()]);
    return ['question' => tr_question((int) $qid)] + $d;
}

function tr_question(int $id): ?array {
    $q = tr_un('SELECT * FROM troop_questions WHERE id = ?', [$id]);
    if (!$q) return null;
    $q['choix'] = json_decode((string) ($q['choix'] ?? '[]'), true) ?: [];
    $q['sources'] = json_decode((string) ($q['sources'] ?? '[]'), true) ?: [];
    $q['actions'] = tr_tous('SELECT id, genre, titre, statut, resultat, params FROM troop_actions WHERE question_id = ? ORDER BY id', [$id]);
    foreach ($q['actions'] as &$a) {
        $p = json_decode((string) $a['params'], true) ?: [];
        $a['depot'] = $p['depot'] ?? '';
        $a['fichiers'] = array_map(fn($f) => ['chemin' => $f['chemin'], 'lignes' => substr_count((string) $f['contenu'], "\n") + 1], (array) ($p['fichiers'] ?? []));
        $a['description'] = $p['description'] ?? '';
        $a['requete'] = isset($p['methode']) ? $p['methode'] . ' ' . $p['chemin'] : '';
        unset($a['params']);
    }
    return $q;
}
