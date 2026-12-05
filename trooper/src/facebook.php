<?php
// ============================================================================
//  Trooper — les posts Facebook (29/11/2026, Sam : « tu dois pouvoir me créer des posts Facebook, me montrer ce que ça
//  donne, et quand je te demande de les poster, tu me les postes »).
//
//  Par le module Social du Marketing (dépôt marketing, api/social/src/troop.php), par la connexion « social »
//  (src/connexions.php, jeton de Trooper en X-Trooper-Jeton) — jamais par Meta en direct : les posts vivent dans le calendrier
//  Social comme les autres. Troop prépare un BROUILLON (rien ne part) et le montre à l'écran comme Facebook le
//  montrera ; il ne part que si le PDG touche « Publier » ou le demande en toutes lettres (« poste-le »).
//  Pages : la marque par défaut, un magasin quand le PDG le nomme. Images : une photo existante (catalogue,
//  médiathèque du Marketing), par son adresse https.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

/** Le module Social est là quand sa connexion l'est (outils Social, posts, visuels). */
function tr_facebook_actif(): bool { return tr_a_connexion('social'); }

/** Un appel au module Social par sa connexion : [code HTTP, corps décodé]. Le jeton n'en sort jamais (tr_service).
 *  Un corps qui n'est pas du JSON (une page d'erreur du serveur) est marqué « illisible » : ce n'est pas un refus formulé. */
function tr_social(string $methode, string $chemin, ?array $corps = null): array {
    [$code, $r] = tr_service('social', $methode, $chemin, [], $corps, 120);
    $d = json_decode($r, true);
    if ($code === 401) return [$code, ['error' => 'connexion au Social refusée (le jeton de Trooper manque ou n\'est plus le bon)']];
    return [$code, is_array($d) ? $d : ['error' => mb_substr($r, 0, 300), 'illisible' => true]];
}

/** L'échec d'un appel au Social, pour la personne (L2-R16) : un refus formulé (4xx, un message en JSON : « l'heure doit être
 *  à venir », le jeton refusé) devient TrRefusApi et garde son texte ; une panne (5xx, rien de lisible) reste une
 *  RuntimeException, que tr_message_personne ne montre pas (« erreur du serveur », le détail au journal). */
function tr_fb_echec(int $code, array $d, string $defaut = ''): RuntimeException {
    $dit = trim((string) ($d['error'] ?? '')) ?: $defaut;
    if ($code >= 500 || ($code < 400 && $code !== 200) || !empty($d['illisible']) || $dit === '')
        return new RuntimeException('module Social : HTTP ' . $code . ' ' . tr_sans_secret(mb_substr($dit, 0, 300)));
    return new TrRefusApi('module Social (HTTP ' . $code . ') : ' . $dit, $code, 'social');
}

/** Les noms dits par le PDG → les ids des Pages (la marque si rien). Rend [ids, erreur, Pages trouvées (avec leurs langues)]. */
function tr_fb_pages(array $noms): array {
    [$code, $d] = tr_social('GET', '/integration/pages');
    if ($code !== 200) return [[], 'module Social : HTTP ' . $code . ' ' . ($d['error'] ?? ''), []];
    $pages = (array) ($d['pages'] ?? []);
    $plat = fn(string $s): string => strtolower(trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s)))));
    $ids = [];
    foreach (array_filter(array_map('strval', $noms), fn($n) => trim($n) !== '') ?: ['marque'] as $n) {
        $q = $plat($n); $trouve = null;
        foreach ($pages as $p) {
            if ($n === $p['id'] || $q === $plat((string) $p['nom']) || (in_array($q, ['marque', 'la marque', $plat(tr_client_nom())], true) && $p['id'] === 'marque')) { $trouve = $p; break; }
        }
        if (!$trouve) foreach ($pages as $p) if ($q !== '' && str_contains($plat((string) $p['nom']), $q)) { $trouve = $p; break; }
        if (!$trouve) return [[], "Page inconnue : « $n ». Les Pages : " . implode(', ', array_map(fn($p) => $p['nom'] . ($p['facebook'] ? '' : ' (sans Page Facebook)'), $pages)), []];
        if (!$trouve['facebook']) return [[], "« {$trouve['nom']} » n'a pas de Page Facebook reliée dans le module Social.", []];
        $ids[] = (string) $trouve['id'];
        $vues[(string) $trouve['id']] = $trouve;
    }
    return [array_values(array_unique($ids)), null, array_values($vues ?? [])];
}

/** Prépare le brouillon et l'action à confirmer. Rend [texte pour Claude, erreur ?]. */
function tr_fb_preparer(array $in, array $ctx): array {
    $txt = fn(string $k): string => trim((string) ($in[$k] ?? ''));
    if ($txt('texte') === '' && $txt('texte_nl') === '') return ['texte du post vide', true];
    [$ids, $err, $vues] = tr_fb_pages((array) ($in['pages'] ?? []));
    if ($err !== null) return [$err, true];
    // La langue de chaque Page (03/12/2026, un magasin flamand) : une Page qui ne publie pas en français veut texte_nl.
    $langues = [];
    foreach ($vues as $v) {
        $L = array_values(array_map('strval', (array) ($v['langues'] ?? ['fr']))) ?: ['fr'];
        $langues[$v['nom']] = $L;
        if (!in_array('fr', $L, true) && in_array('nl', $L, true) && $txt('texte_nl') === '')
            return ["« {$v['nom']} » publie en néerlandais : donne le texte en néerlandais (texte_nl), relu, et garde le français dans texte si une autre Page le veut.", true];
        if (!in_array('nl', $L, true) && $txt('texte') === '') return ["« {$v['nom']} » publie en français : le texte en français (texte) est obligatoire.", true];
    }
    // La programmation (03/12/2026) : date ET heure, à venir ; rien n'est programmé avant la confirmation du PDG.
    $prog = null;
    if ($txt('date') !== '' || $txt('heure') !== '') {
        $date = $txt('date'); $heure = $txt('heure');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure)) return ['programmation : date (AAAA-MM-JJ) ET heure (HH:MM) attendues', true];
        $t = strtotime("$date $heure");
        if ($t === false || date('Y-m-d H:i', $t) !== "$date $heure") return ["programmation : date inconnue ($date $heure)", true];
        if ($t < time() + 600) return ["programmation : $date $heure est passé ou trop proche (10 minutes au moins) ; sans date, il part quand le PDG touche « Publier ».", true];
        if ($t > time() + 90 * 86400) return ['programmation : 90 jours à l\'avance au plus', true];
        $prog = ['date' => $date, 'heure' => $heure];
    }
    $image = $txt('image');
    $logoDit = '';
    if ($txt('visuel') !== '') {   // le visuel composé au design system, vérifié puis rendu en PNG ici
        // Le logo : celui du franchisé sur la Page d'UN magasin qui en a un ; sinon le logo officiel de la marque.
        $logo = null;
        if (count($ids) === 1 && $ids[0] !== 'marque') { try { $logo = tr_logo_franchise($ids[0]); } catch (Throwable $e) { $logo = null; } }
        $logoDit = $logo !== null ? ' Logo : celui du franchisé.' : ' Logo : l\'officiel de la marque.';
        try { [$png] = tr_visuel_rendre($txt('visuel'), $logo); $image = 'data:image/png;base64,' . base64_encode($png); }
        catch (InvalidArgumentException $e) { return [$e->getMessage(), true]; }
        catch (Throwable $e) { return ['visuel : ' . tr_sans_secret($e->getMessage()), true]; }
    }
    [$code, $d] = tr_social('POST', '/integration/posts', array_filter(['texte' => $txt('texte'), 'texteNl' => $txt('texte_nl'),
        'image' => $image, 'lien' => $txt('lien'), 'pages' => $ids, 'titre' => $txt('titre')], fn($v) => $v !== '' && $v !== []));
    if ($code !== 201) return ['module Social : HTTP ' . $code . ' — ' . (string) ($d['error'] ?? ''), true];
    $noms = implode(', ', array_map(fn($p) => $p['nom'], (array) ($d['apercu']['pages'] ?? [])));
    $quand = $prog ? tr_fb_quand($prog) : '';
    $id = tr_inserer('ai_tro_actions', ['question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'facebook',
        'titre' => mb_substr('Post Facebook sur ' . $noms . ($prog ? ", programmé $quand" : ''), 0, 255),
        'params' => json_encode(['post' => (string) $d['post']['id'], 'titre' => (string) $d['post']['titre'], 'pages' => $d['apercu']['pages'] ?? [],
            'images' => $d['apercu']['images'] ?? [], 'programme' => $prog], JSON_UNESCAPED_UNICODE),
        'statut' => 'attente', 'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    $dits = implode(' ; ', array_map(fn($n, $L) => "$n : " . implode(' puis ', $L), array_keys($langues), $langues));
    return ["Post Facebook #$id prêt (brouillon dans le calendrier Social, sur $noms" . ($dits !== '' ? " — langues de la Page : $dits" : '') . ") : le PDG voit l'aperçu à l'écran. RIEN n'est "
        . ($prog ? "programmé ni publié.$logoDit Il le PROGRAMME ($quand) en touchant « Programmer »" : "publié.$logoDit Il le publie en touchant « Publier »")
        . ", ou en te le demandant en toutes lettres (« poste-le », « programme-le ») : alors seulement, publier_post_facebook.", false];
}

/** Publie le brouillon d'une action Facebook en attente. Rend le résultat (lève en cas d'échec). */
function tr_fb_publier(int $action): string {
    $a = tr_un("SELECT * FROM ai_tro_actions WHERE id = ? AND client_id = ? AND genre = 'facebook'", [$action, tr_client()]);
    if (!$a) throw new InvalidArgumentException(tr_t('pas de post Facebook #%d', $action));
    if ($a['statut'] === 'fait') return 'déjà publié : ' . (string) $a['resultat'];
    if ($a['statut'] !== 'attente') throw new InvalidArgumentException(tr_t('le post #%d n\'est plus à publier (%s)', $action, (string) $a['statut']));
    tr_maj('ai_tro_actions', $action, ['statut' => 'en_cours', 'maj' => tr_maintenant()]);
    $p = json_decode((string) $a['params'], true) ?: [];
    try {
        if (!empty($p['programme'])) {   // programmé : le module Social le met en file, il part à l'heure dite
            [$code, $d] = tr_social('POST', '/integration/posts/' . rawurlencode((string) $p['post']) . '/programmer', ['date' => $p['programme']['date'], 'heure' => $p['programme']['heure']]);
            if ($code !== 200 || ($d['post']['statut'] ?? '') !== 'Programmé') throw tr_fb_echec($code, $d, $code === 200 ? 'le post n\'est pas programmé (' . (string) ($d['post']['statut'] ?? '?') . ')' : '');
            $res = 'Programmé sur Facebook : ' . implode(', ', array_map(fn($pg) => $pg['nom'], (array) ($p['pages'] ?? []))) . ', ' . tr_fb_quand($p['programme'])
                . ' (la file du module Social le publie à l\'heure dite ; il se déplace ou se retire dans son calendrier)';
            tr_maj('ai_tro_actions', $action, ['statut' => 'fait', 'resultat' => $res, 'signale' => 0, 'maj' => tr_maintenant()]);
            return $res;
        }
        [$code, $d] = tr_social('POST', '/integration/posts/' . rawurlencode((string) $p['post']) . '/publier');
        if ($code !== 200) throw tr_fb_echec($code, $d);
        $noms = [];
        foreach ((array) ($p['pages'] ?? []) as $pg) if (in_array((string) $pg['id'], (array) ($d['publiees'] ?? []), true)) $noms[] = $pg['nom'];
        $ko = array_map(fn($e) => ($e['shop'] ?? '?') . ' : ' . ($e['reason'] ?? 'échec'), (array) ($d['post']['echecs'] ?? []));
        if (!$noms) throw new TrRefusApi('Facebook n\'a rien publié' . ($ko ? ' : ' . implode(' ; ', $ko) : ((string) ($d['post']['erreur'] ?? '') !== '' ? ' : ' . $d['post']['erreur'] : '')), 200, 'social');
        $res = 'Publié sur Facebook : ' . implode(', ', $noms) . ($ko ? ' ; échecs : ' . implode(' ; ', $ko) : '');
        tr_maj('ai_tro_actions', $action, ['statut' => 'fait', 'resultat' => $res, 'signale' => 0, 'maj' => tr_maintenant()]);
        return $res;
    } catch (Throwable $e) {   // un refus formulé (Social, Facebook) dit en clair ; une panne, jamais son texte (L2-R16)
        tr_maj('ai_tro_actions', $action, ['statut' => 'erreur', 'resultat' => tr_message_personne($e, "action #$action"), 'signale' => 0, 'maj' => tr_maintenant()]);
        throw $e;
    }
}

/** « le lundi 30/11 à 19:00 » */
function tr_fb_quand(array $prog): string {
    $t = (int) strtotime($prog['date'] . ' ' . $prog['heure']);
    return 'le ' . ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'][(int) date('w', $t)] . ' ' . date('d/m', $t) . ' à ' . date('H:i', $t);
}

/** Le PDG a-t-il demandé de publier, en toutes lettres, dans sa dernière question ? (garde serveur de publier_post_facebook) */
function tr_fb_demande_explicite(?int $question): bool {
    $t = $question ? mb_strtolower((string) tr_val('SELECT texte FROM ai_tro_questions WHERE id = ? AND client_id = ?', [$question, tr_client()])) : '';
    return (bool) preg_match('/\b(poste|postes|postez|poster|publie|publies|publiez|publier|programme|programmes|programmez|programmer|mets?[- ]le en ligne|balance|envoie[- ]le|go)\b/u', $t);
}
