<?php
// ============================================================================
//  Trooper — l'appel à Claude (API Messages, en flux), comme les autres appels
//  Claude de WSB (translate.php) : HTTP direct, sans dépendance.
//
//  - La clé : celle qui existe déjà (console WSB, variable d'environnement),
//    jamais dans la page.
//  - Le modèle : « toujours le plus puissant » — GET /v1/models une fois par
//    jour, le plus haut de gamme disponible ; l'autre en relais.
//  - Effort « extra » (xhigh), réflexion adaptative, progrès entre les outils
//    (display: updates), relais côté serveur si le modèle refuse (fallbacks).
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_API_URL = 'https://api.anthropic.com';
const TR_API_VERSION = '2026-10-21';
const TR_BETAS = ['server-side-fallback-2026-07-01', 'thinking-display-updates-2026-08-18', 'thinking-binding-controls-2026-08-01'];
const TR_MODELE_DEFAUT = 'claude-fable-5-2';
const TR_EFFORTS = ['low', 'medium', 'high', 'xhigh', 'max'];

/** L'adresse de l'API (les tests la remplacent par un faux serveur). */
function tr_api_url(): string { return rtrim((string) (getenv('TROOPER_ANTHROPIC_URL') ?: (tr_config()['anthropic_url'] ?? TR_API_URL)), '/'); }

// ---------------------------------------------------------------------------
//  La clé
// ---------------------------------------------------------------------------
/** [clé, d'où elle vient]. Ordre : la roue de Troop, config.php du projet,
 *  ANTHROPIC_API_KEY / WSM_ANTHROPIC_API_KEY, puis la console WSB (siège
 *  d'abord), lue par la MÊME fonction que les traductions (wsm_tr_key). */
function tr_cle_anthropic(): array {
    static $k = null;
    if ($k !== null) return $k;
    $v = trim((string) tr_reglage('anthropic.cle', ''));
    if ($v !== '') return $k = [$v, 'réglage de Troop'];
    $v = trim((string) (tr_config()['anthropic_api_key'] ?? ''));
    if ($v !== '' && $v !== 'xxxx') return $k = [$v, 'config du projet'];
    if (tr_cockpit()) {
        // Le cockpit (shared/src/anthropic.php) : la clé de Paramètres › Connecteurs, sinon la clé commune
        // d'erp_cles (anthropic_api_key), lue par erpCle — le seul accès à erp_cles.
        try { $s = json_decode((string) (tr_val('SELECT value FROM ceo_app_setting WHERE `key` = ?', ['anthropic']) ?? ''), true); } catch (Throwable $e) { $s = null; }
        $v = trim((string) (is_array($s) ? ($s['cle'] ?? '') : ''));
        if ($v !== '') return $k = [$v, 'cockpit (Paramètres › Connecteurs)'];
        $v = trim(erpCle('anthropic_api_key'));
        if ($v !== '') return $k = [$v, 'erp_cles (clé commune de l\'ERP)'];
    }
    foreach (['ANTHROPIC_API_KEY', 'WSM_ANTHROPIC_API_KEY'] as $e) {
        $v = trim((string) getenv($e));
        if ($v !== '' && $v !== 'xxxx') return $k = [$v, "variable $e"];
    }
    return $k = tr_cle_wsb();
}

function tr_php_cli(): string {
    if (PHP_SAPI === 'cli' && PHP_BINARY !== '') return PHP_BINARY;
    foreach (['/usr/local/bin/php', '/usr/bin/php'] as $p) if (is_executable($p)) return $p;
    return 'php';
}

/** La clé Claude de la console WSB : chaque boutique (le siège d'abord) dans un
 *  processus à part, avec SA configuration, comme le fait Apache pour elle. */
function tr_cle_wsb(): array {
    if (tr_cockpit()) return ['', ''];
    $bout = (string) (tr_config()['boutiques'] ?? (dirname(tr_dossier_projet(), 2) . '/boutiques'));
    if (!is_dir($bout)) return ['', ''];
    $dirs = glob($bout . '/*', GLOB_ONLYDIR) ?: [];
    usort($dirs, fn($a, $b) => (basename($a) === 'siege' ? 0 : 1) <=> (basename($b) === 'siege' ? 0 : 1) ?: strcmp($a, $b));
    $code = 'error_reporting(0); ini_set("display_errors","0"); require getenv("TR_API_PHP");'
          . ' if (function_exists("wsm_pdo")) { try { wsm_pdo(); } catch (Throwable $e) {} }'
          . ' echo function_exists("wsm_tr_key") ? wsm_tr_key() : "";';
    foreach ($dirs as $d) {
        $api = "$d/current/backoffice/api/translate.php";
        if (!is_file("$d/config.php") || !is_file($api)) continue;
        $env = ['PATH' => '/usr/local/bin:/usr/bin:/bin', 'TR_API_PHP' => $api,
                'WSM_CONFIG_FILE' => "$d/config.php", 'WSM_DATA_DIR' => "$d/data", 'WSM_MEDIA_DIR' => "$d/media"];
        $p = @proc_open([tr_php_cli(), '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $d, $env);
        if (!is_resource($p)) continue;
        $out = trim((string) stream_get_contents($pipes[1]));
        fclose($pipes[1]); fclose($pipes[2]); proc_close($p);
        if ($out !== '' && $out !== 'xxxx' && strlen($out) > 20 && !str_contains($out, ' ')) return [$out, 'console WSB (' . basename($d) . ')'];
    }
    return ['', ''];
}

// ---------------------------------------------------------------------------
//  Le modèle
// ---------------------------------------------------------------------------
/** Le rang d'un modèle : famille puis version. Fable / Mythos au-dessus d'Opus. */
function tr_modele_rang(string $id): ?array {
    if (!preg_match('/^claude-(fable|mythos|opus|sonnet|haiku)-(\d+)(?:-(\d+))?$/', $id, $m)) return null;
    $fam = ['fable' => 5, 'mythos' => 4, 'opus' => 3, 'sonnet' => 2, 'haiku' => 1][$m[1]];
    return [$fam, (int) $m[2], (int) ($m[3] ?? 0)];
}

function tr_modele_meilleur(array $ids): ?string {
    $best = null; $br = null;
    foreach ($ids as $id) {
        $r = tr_modele_rang((string) $id);
        if ($r !== null && ($br === null || $r > $br)) { $best = (string) $id; $br = $r; }
    }
    return $best;
}

/** Les modèles que la clé peut utiliser (GET /v1/models), du plus puissant au moins. */
function tr_modeles_disponibles(): array {
    [$cle] = tr_cle_anthropic();
    if ($cle === '') return [];
    $ids = []; $apres = null;
    for ($i = 0; $i < 5; $i++) {
        $url = tr_api_url() . '/v1/models?limit=100' . ($apres ? '&after_id=' . rawurlencode($apres) : '');
        [$code, $corps] = tr_http('GET', $url, null, tr_entetes($cle));
        $j = json_decode($corps, true);
        if ($code !== 200 || !is_array($j)) throw new RuntimeException('liste des modèles : HTTP ' . $code);
        foreach ((array) ($j['data'] ?? []) as $m) if (!empty($m['id'])) $ids[] = (string) $m['id'];
        if (empty($j['has_more'])) break;
        $apres = (string) ($j['last_id'] ?? '');
    }
    $ids = array_values(array_filter(array_unique($ids), fn($id) => tr_modele_rang($id) !== null));
    usort($ids, fn($a, $b) => tr_modele_rang($b) <=> tr_modele_rang($a));
    return $ids;
}

/** Le modèle de Troop maintenant. « Toujours le plus puissant » : la liste
 *  est relue une fois par jour ; sans réponse, Fable 5.2. */
function tr_modele(): string {
    tr_economie_poser();
    if (tr_reglage('modele.auto') !== '1') return (string) tr_reglage('modele.choisi');
    $d = (string) tr_reglage('modele.decouvert', '');
    $quand = (string) tr_reglage('modele.decouvert_le', '');
    if ($d === '' || $quand === '' || strtotime($quand) < time() - 86400) {
        try {
            $ids = tr_modeles_disponibles();
            if ($ids) {
                $d = $ids[0];
                tr_reglage_ecrire('modele.decouvert', $d);
                tr_reglage_ecrire('modele.liste', json_encode($ids));
                tr_reglage_ecrire('modele.secours', $ids[1] ?? 'claude-opus-5-5');
            }
            tr_reglage_ecrire('modele.decouvert_le', tr_maintenant());
        } catch (Throwable $e) {
            error_log('trooper: modèles : ' . $e->getMessage());
        }
    }
    return $d !== '' ? $d : TR_MODELE_DEFAUT;
}

function tr_effort(): string {
    $e = (string) tr_reglage('effort');
    return in_array($e, TR_EFFORTS, true) ? $e : 'high';
}

/**
 * L'effort d'un tour avec le PDG (28/11/2026, Sam : « comment accélérer les réponses ? » → effort automatique).
 * Extra (tr_effort) pour le travail ; rapide pour un simple échange : un bonjour, une phrase courte sans chiffres ni
 * travail demandé. Réglage effort.auto (1 par défaut) ; à 0, Extra toujours. Les sous-agents restent en Extra.
 */
function tr_effort_pour(string $texte): string {
    $base = tr_effort();
    if (tr_reglage('effort.auto', '1') !== '1') return $base;
    $t = mb_strtolower(trim($texte));
    $mots = count(preg_split('/\s+/u', $t, -1, PREG_SPLIT_NO_EMPTY));
    $travail = '/\d|%|€|\b(chiffres?|ventes?|ca|marges?|analyse|audit|code|dépôts?|depots?|repos?|api|bugs?|mission|compare|pourquoi|combien|rapport|plan|stratégie|budget|prévision|formation|sms|envoie|écris|rédige|liste|résume|cherche|vérifie|calcule|prix|coûts?|chiffre|explique|propose|prépare|lance)\b/u';
    if (preg_match($travail, $t)) return $base;
    if ($mots <= 6) return 'low';
    if ($mots <= 15) return 'medium';
    return $base;
}

// ---------------------------------------------------------------------------
//  HTTP
// ---------------------------------------------------------------------------
/** L'espace de travail Anthropic, pour une clé d'organisation (cockpit : réglage, puis erp_cles, puis l'environnement). */
function tr_espace_anthropic(): string {
    static $e = null;
    if ($e !== null) return $e;
    $e = '';
    if (tr_cockpit()) {
        try { $s = json_decode((string) (tr_val('SELECT value FROM ceo_app_setting WHERE `key` = ?', ['anthropic']) ?? ''), true); } catch (Throwable $x) { $s = null; }
        $e = trim((string) (is_array($s) ? ($s['espace'] ?? '') : '')) ?: trim(erpCle('anthropic_workspace_id'));
    }
    return $e = $e ?: trim((string) getenv('ANTHROPIC_WORKSPACE_ID'));
}

function tr_entetes(string $cle, array $betas = []): array {
    $h = ['content-type: application/json', 'x-api-key: ' . $cle, 'anthropic-version: ' . TR_API_VERSION];
    if (tr_espace_anthropic() !== '') $h[] = 'anthropic-workspace-id: ' . tr_espace_anthropic();
    if ($betas) $h[] = 'anthropic-beta: ' . implode(',', $betas);
    return $h;
}

/** Une requête simple : [code HTTP, corps]. */
function tr_http(string $methode, string $url, ?string $corps, array $entetes, int $delai = 60): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, tr_curl_vivant() + [
        CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $entetes,
        CURLOPT_TIMEOUT => $delai, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_FOLLOWLOCATION => false,
    ]);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $corps);
    $r = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($r === false) throw new RuntimeException('réseau : ' . $err);
    return [$code, (string) $r];
}

class TrRefusApi extends RuntimeException {
    public function __construct(string $m, public int $http = 0, public string $type = '') { parent::__construct($m); }
}

/**
 * Un appel en flux. $surEvt($type, $data) reçoit chaque événement SSE (objet
 * stdClass, comme le JSON de l'API). Rend le message complet, ses blocs dans
 * l'ordre — tels quels, pour être rejoués à l'identique (les objets vides
 * restent des objets : tout est en stdClass).
 */
function tr_claude_flux(array $corps, ?callable $surEvt = null, int $essais = 3): stdClass {
    [$cle] = tr_cle_anthropic();
    if ($cle === '') throw new TrRefusApi('aucune clé Anthropic : réglages → clé API', 401, 'cle');
    $corps['stream'] = true;
    $json = json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $attente = 2;
    for ($n = 1; ; $n++) {
        $etat = (object) ['msg' => null, 'blocs' => [], 'json' => [], 'tampon' => '', 'erreur' => null, 'recu' => false, 'corps' => ''];
        $ch = curl_init(tr_api_url() . '/v1/messages');
        curl_setopt_array($ch, tr_curl_vivant() + [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => tr_entetes($cle, TR_BETAS), CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 3600,
            CURLOPT_WRITEFUNCTION => function ($ch, string $morceau) use ($etat, $surEvt) {
                $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                if ($code !== 200) { $etat->corps .= $morceau; return strlen($morceau); }
                $etat->tampon .= str_replace("\r\n", "\n", $morceau);
                while (($p = strpos($etat->tampon, "\n\n")) !== false) {
                    $bloc = substr($etat->tampon, 0, $p);
                    $etat->tampon = substr($etat->tampon, $p + 2);
                    $data = '';
                    foreach (explode("\n", $bloc) as $l) if (str_starts_with($l, 'data:')) $data .= ltrim(substr($l, 5));
                    if ($data === '') continue;
                    $evt = json_decode($data);
                    if (!$evt instanceof stdClass) continue;
                    $etat->recu = true;
                    tr_flux_appliquer($etat, $evt);
                    if ($surEvt) $surEvt((string) ($evt->type ?? ''), $evt);
                }
                return strlen($morceau);
            },
        ]);
        $ok = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($ok === false && !$etat->recu) {
            if ($n < $essais) { sleep($attente); $attente *= 2; continue; }
            throw new TrRefusApi('réseau : ' . $err, 0, 'reseau');
        }
        if ($code !== 200) {
            $j = json_decode($etat->corps, true);
            $msg = (string) ($j['error']['message'] ?? ('HTTP ' . $code));
            $type = (string) ($j['error']['type'] ?? '');
            if (($code === 429 || $code === 529 || $code >= 500) && $n < $essais) { sleep($attente); $attente *= 2; continue; }
            throw new TrRefusApi(tr_sans_secret($msg), $code, $type);
        }
        if ($etat->erreur) {
            $t = (string) ($etat->erreur->type ?? '');
            if (!$etat->blocs && in_array($t, ['overloaded_error', 'api_error', 'rate_limit_error'], true) && $n < $essais) { sleep($attente); $attente *= 2; continue; }
            throw new TrRefusApi(tr_sans_secret((string) ($etat->erreur->message ?? 'erreur du flux')), 0, $t);
        }
        if (!$etat->msg) throw new TrRefusApi('flux vide', 0, 'vide');
        ksort($etat->blocs);
        $etat->msg->content = array_values($etat->blocs);
        return $etat->msg;
    }
}

/** Reconstruit le message à partir des événements du flux. */
function tr_flux_appliquer(stdClass $e, stdClass $evt): void {
    switch ($evt->type ?? '') {
        case 'message_start':
            $e->msg = $evt->message;
            $e->msg->content = [];
            break;
        case 'content_block_start':
            $e->blocs[(int) $evt->index] = $evt->content_block;
            if (property_exists($evt->content_block, 'input')) $e->json[(int) $evt->index] = '';
            break;
        case 'content_block_delta':
            $i = (int) $evt->index; $d = $evt->delta; $b = $e->blocs[$i] ?? null;
            if (!$b) break;
            switch ($d->type ?? '') {
                case 'text_delta': $b->text = ($b->text ?? '') . $d->text; break;
                case 'thinking_delta': $b->thinking = ($b->thinking ?? '') . $d->thinking; break;
                case 'signature_delta': $b->signature = ($b->signature ?? '') . $d->signature; break;
                case 'input_json_delta': $e->json[$i] = ($e->json[$i] ?? '') . $d->partial_json; break;
                case 'citations_delta': $b->citations = array_merge((array) ($b->citations ?? []), [$d->citation]); break;
            }
            break;
        case 'content_block_stop':
            $i = (int) $evt->index;
            if (isset($e->json[$i]) && isset($e->blocs[$i])) {
                $txt = $e->json[$i];
                if ($txt !== '') {
                    $v = json_decode($txt);
                    if ($v instanceof stdClass) $e->blocs[$i]->input = $v;
                    else $e->blocs[$i]->_json_invalide = true;   // entrée tronquée : le tour d'outils le signalera
                }
                unset($e->json[$i]);
            }
            break;
        case 'message_delta':
            if (!$e->msg) break;
            foreach ((array) $evt->delta as $k => $v) $e->msg->$k = $v;
            if (isset($evt->usage)) {
                $e->msg->usage = $e->msg->usage ?? new stdClass();
                foreach ((array) $evt->usage as $k => $v) $e->msg->usage->$k = $v;
            }
            break;
        case 'error':
            $e->erreur = $evt->error ?? (object) ['message' => 'erreur'];
            break;
    }
}

/**
 * Après un relais en cours de réponse (bloc « fallback »), la réponse ne se
 * rejoue pas telle quelle : avant le DERNIER bloc fallback, on retire la
 * réflexion et les appels d'outils (le modèle de relais ne les a pas faits).
 * Le bloc fallback reste exactement à sa place.
 */
function tr_contenu_rejouable(array $content): array {
    // Règle de l'API après un relais en cours de réponse (28/11/2026, relue dans la documentation) : AVANT le dernier
    // bloc « fallback », on retire thinking, redacted_thinking, tool_use, tout server_tool_use sans son résultat, et
    // tout autre bloc interne inconnu ; le texte, les paires d'outils serveur (appel + résultat) et tout ce qui suit la
    // frontière repartent tels quels, le bloc « fallback » à sa place. Avant, Troop retirait tous les appels serveur mais
    // gardait certains résultats : « unexpected tool_use_id found in …_tool_result blocks ».
    $der = -1;
    foreach ($content as $i => $b) if (($b->type ?? '') === 'fallback') $der = $i;
    if ($der < 0) return $content;
    $appels = []; $resultats = [];
    foreach ($content as $b) {
        if (($b->type ?? '') === 'server_tool_use' && isset($b->id)) $appels[(string) $b->id] = true;
        elseif (tr_resultat_serveur($b)) $resultats[(string) $b->tool_use_id] = true;
    }
    $out = [];
    foreach ($content as $i => $b) {
        $t = $b->type ?? '';
        if ($i >= $der) { $out[] = $b; continue; }
        if ($t === 'text') $out[] = $b;
        elseif ($t === 'server_tool_use' && isset($b->id) && isset($resultats[(string) $b->id])) $out[] = $b;
        elseif (tr_resultat_serveur($b) && isset($appels[(string) $b->tool_use_id])) $out[] = $b;
    }
    return $out;
}

/** Un bloc résultat d'outil serveur (web_search_tool_result, code_execution_tool_result…), pas un tool_result du client. */
function tr_resultat_serveur($b): bool {
    return is_object($b) && isset($b->tool_use_id) && ($b->type ?? '') !== 'tool_result' && str_ends_with((string) ($b->type ?? ''), '_tool_result');
}

/** Le texte d'une réponse (tous ses blocs text, dans l'ordre). */
function tr_texte(array $content): string {
    $t = '';
    foreach ($content as $b) if (($b->type ?? '') === 'text') $t .= (string) $b->text;
    return $t;
}

/**
 * Découpe une réponse de Troop selon le protocole de la page :
 * [[humeur]] parole [[ecran]] détail [[choix: a | b]].
 */
function tr_decouper(string $t): array {
    $humeur = 'content'; $voix = 'parle';
    if (preg_match_all('/\[\[([a-z\-]+)\]\]/u', $t, $m)) {
        foreach ($m[1] as $h) if ($h !== 'ecran') $humeur = $h;
    }
    if (preg_match_all('/\[\[voix\s*:\s*(chuchote|parle|crie|hurle)\]\]/u', $t, $m)) $voix = end($m[1]);
    $choix = [];
    if (preg_match('/\[\[choix\s*:\s*([^\]]+)\]\]/u', $t, $m)) {
        $choix = array_values(array_filter(array_map('trim', explode('|', $m[1])), fn($x) => $x !== ''));
        $t = str_replace($m[0], '', $t);
    }
    $role = null; $bilan = null;   // le rôle qui répond (TR_ROLES) et son bilan, 1 très content … 5 pas content du tout
    $roles = tr_roles(true);   // les noms réglés au back office
    if (preg_match('/\[\[role\s*:\s*([a-z\-]+)\]\]/u', $t, $m) && isset($roles[$m[1]])) $role = $m[1];
    if ($role !== null) $bilan = preg_match('/\[\[bilan\s*:\s*h?([1-5])\]\]/u', $t, $m) ? (int) $m[1] : 3;
    $parts = preg_split('/\[\[ecran\]\]/u', $t, 2);
    $marques = '/\[\[[a-z\-]+(\s*:\s*[a-z0-9\-]+)?\]\]/u';
    $parole = trim((string) preg_replace($marques, '', $parts[0]));
    $detail = isset($parts[1]) ? trim((string) preg_replace($marques, '', $parts[1])) : '';
    return ['humeur' => $humeur, 'voix' => $voix, 'parole' => preg_replace('/\s+/u', ' ', $parole), 'detail' => $detail, 'choix' => array_slice($choix, 0, 3),
        'role' => $role, 'role_nom' => $role !== null ? $roles[$role][0] : null, 'bilan' => $bilan,
        'portrait' => $role !== null ? sprintf('metiers/trooper_M04-direction_%s_%s_H%d-%s.svg', $roles[$role][1], $role, $bilan, TR_BILANS[$bilan]) : null];
}
