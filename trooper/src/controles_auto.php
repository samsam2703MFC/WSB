<?php
// Trooper — les contrôles automatiques (29/11/2026, Sam : « certaines questions ont une API spécifique, avec un si oui et
// un si non ; la réponse peut être une notification, ou un SMS »).
//
// Un contrôle : une question oui / non d'un poste, la route qui y répond (cockpit ou module Social, en lecture), le chiffre
// à lire dans sa réponse (un chemin : « total.tickets », « semaines.dernier.tickets », « items.# » = combien), une règle
// (= ≠ > ≥ < ≤ vide non_vide contient) et ce qui se passe SI OUI et SI NON : rien, une notification dans Troop (une alerte
// dans Questions, au PDG ou au franchisé du magasin), ou un SMS (au PDG, au franchisé du magasin, ou à un numéro donné).
// Une route avec {shop} se vérifie magasin par magasin (les magasins ouverts du cockpit). Une route qui rend TOUS les
// magasins d'un coup (« liste ») : la liste (ex. magasins, lignes), un filtre (ex. date={hier}), le champ qui nomme le
// magasin (groupe), et le chiffre de chaque magasin — un champ (taux) ou un comptage (#etat=a_noter : combien de lignes
// « à noter »). Dans la route et le filtre : {hier}, {aujourdhui}, {mois}, {mois_hier}.
// Sam, 29/11/2026 : « est-ce que les tâches ont été faites ? GET… est-ce qu'elles ont été notées ? GET… » : les contrôles
// de départ (tr_controles_graine) — tâches obligatoires d'hier (/taches/classement), photos d'hier notées et rendues
// (/controles/qualite).
//
// Sans Claude : rien ne coûte. Il tourne à son heure (chaque jour à HH:MM, par l'horloge des rapports) et avec le rapport
// de son poste, qui reçoit ses résultats comme base. Une même alerte (contrôle, magasin, réponse) ne part qu'une fois
// par jour. Les SMS partent sans confirmation à l'écran : c'est le PDG qui les a réglés, au back office, à l'avance.
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_CTRL_SOURCES = ['cockpit' => 'Cockpit (API du cockpit)', 'social' => 'Module Social'];
const TR_CTRL_OPERATEURS = ['=' => 'égal à', '!=' => 'différent de', '>' => 'plus grand que', '>=' => 'au moins', '<' => 'plus petit que', '<=' => 'au plus',
    'vide' => 'vide (ou 0)', 'non_vide' => 'non vide', 'contient' => 'contient'];
const TR_CTRL_ACTIONS = ['rien' => 'Rien', 'notification' => 'Notification dans Troop', 'sms' => 'SMS'];
const TR_CTRL_DESTINATAIRES = ['pdg' => 'Le PDG', 'franchise' => 'Le franchisé du magasin', 'numero' => 'Un numéro'];
/** Les libellés des contrôles au back office, dans la langue de la personne (lot 3) ; les clés ne changent pas. En
 *  français, les constantes mot pour mot (un test le vérifie). */
function tr_ctrl_libelles(): array {
    return [
        'sources' => ['cockpit' => tr_t('Cockpit (API du cockpit)'), 'social' => tr_t('Module Social')],
        'operateurs' => ['=' => tr_t('égal à'), '!=' => tr_t('différent de'), '>' => tr_t('plus grand que'), '>=' => tr_t('au moins'), '<' => tr_t('plus petit que'),
            '<=' => tr_t('au plus'), 'vide' => tr_t('vide (ou 0)'), 'non_vide' => tr_t('non vide'), 'contient' => tr_t('contient')],
        'actions' => ['rien' => tr_t('Rien'), 'notification' => tr_t('Notification dans Troop'), 'sms' => tr_t('SMS')],
        'destinataires' => ['pdg' => tr_t('Le PDG'), 'franchise' => tr_t('Le franchisé du magasin'), 'numero' => tr_t('Un numéro')],
    ];
}

function tr_controles(?string $role = null, bool $actifsSeuls = false): array {
    $w = ['client_id = ?']; $p = [tr_client()];
    if ($role !== null) { $w[] = 'poste = ?'; $p[] = $role; }
    if ($actifsSeuls) $w[] = 'actif = 1';
    return array_map('tr_controle_ligne', tr_tous('SELECT * FROM ai_tro_controles WHERE ' . implode(' AND ', $w) . ' ORDER BY poste, id', $p));
}

function tr_controle_ligne(array $r): array {
    foreach (['id', 'actif'] as $k) $r[$k] = (int) $r[$k];
    $r['dernier'] = json_decode((string) ($r['dernier'] ?? ''), true) ?: null;
    return $r;
}

/** Crée ou met à jour un contrôle (back office, ou proposé par Troop : inactif). Rend son numéro. */
function tr_controle_ecrire(array $in): int {
    $role = (string) ($in['poste'] ?? '');
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException(tr_t('poste inconnu'));
    $q = trim((string) ($in['question'] ?? ''));
    if ($q === '' || mb_strlen($q) > 200) throw new InvalidArgumentException(tr_t('question : 1 à 200 caractères, finie par « ? »'));
    $src = (string) ($in['source'] ?? 'cockpit');
    if (!isset(TR_CTRL_SOURCES[$src])) throw new InvalidArgumentException(tr_t('source : cockpit ou social'));
    $ch = trim((string) ($in['chemin'] ?? ''));
    if (!preg_match('#^/[A-Za-z0-9_\-/{}.]*(\?[A-Za-z0-9_\-=&{}.,:%]*)?$#', $ch)) throw new InvalidArgumentException(tr_t('route : un chemin qui commence par « / » (ex. /ventes/semaines?shop={shop}&vue=semaine&n=2)'));
    if ($src === 'cockpit') tr_chemin_cockpit((string) preg_replace('/\?.*$/', '', str_replace('{shop}', '1', $ch)));   // mêmes routes fermées que cockpit_lire
    if (function_exists('tr_api_dans_bibliotheque') && !tr_api_dans_bibliotheque($src, $ch)) throw new InvalidArgumentException(tr_t('route hors de la bibliothèque d\'API : choisis-la dans la bibliothèque'));
    $op = (string) ($in['operateur'] ?? '');
    if (!isset(TR_CTRL_OPERATEURS[$op])) throw new InvalidArgumentException(tr_t('règle : %s', implode(' ', array_keys(TR_CTRL_OPERATEURS))));
    $champ = trim((string) ($in['champ'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9_.#\-]{0,120}(=[^&]{0,60})?$/u', $champ)) throw new InvalidArgumentException(tr_t('champ : un chemin comme total.tickets, semaines.dernier.tickets, items.# ; avec une liste : taux, ou #etat=a_noter'));
    $liste = trim((string) ($in['liste'] ?? '')); $groupe = trim((string) ($in['groupe'] ?? '')); $filtre = trim((string) ($in['filtre'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9_.\-]{0,120}$/', $liste) || !preg_match('/^[A-Za-z0-9_\-]{0,60}$/', $groupe) || !preg_match(TR_CTRL_FILTRE_RE, $filtre))
        throw new InvalidArgumentException(tr_t('liste : un chemin (ex. magasins) ; groupe : un champ (ex. nom) ; filtre : champ=valeur&… (ex. date={hier}, ouverte=1&age>7)'));
    if ($liste !== '' && $groupe === '') throw new InvalidArgumentException(tr_t('une liste a besoin du champ qui nomme le magasin (groupe)'));
    $heure = trim((string) ($in['heure'] ?? ''));
    if ($heure !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure)) throw new InvalidArgumentException(tr_t('heure : HH:MM, ou vide (avec le rapport du poste)'));
    $ligne = ['poste' => $role, 'question' => $q, 'source' => $src, 'chemin' => $ch, 'champ' => $champ, 'operateur' => $op,
        'valeur' => mb_substr(trim((string) ($in['valeur'] ?? '')), 0, 120), 'heure' => $heure, 'liste' => $liste, 'groupe' => $groupe, 'filtre' => $filtre, 'actif' => !empty($in['actif']) ? 1 : 0, 'maj' => tr_maintenant()];
    foreach (['oui', 'non'] as $cas) {
        $si = $cas === 'oui' ? tr_t('si oui') : tr_t('si non');   // dans la langue de la personne (lot 3), comme le reste du refus
        $a = (string) ($in["si_{$cas}_action"] ?? 'rien');
        if (!isset(TR_CTRL_ACTIONS[$a])) throw new InvalidArgumentException(tr_t('%s : rien, notification ou sms', $si));
        $d = (string) ($in["si_{$cas}_dest"] ?? 'pdg');
        if (!isset(TR_CTRL_DESTINATAIRES[$d])) throw new InvalidArgumentException(tr_t('%s : destinataire pdg, franchise ou numero', $si));
        $num = trim((string) ($in["si_{$cas}_numero"] ?? ''));
        if ($a === 'sms' && $d === 'numero' && tr_telephone_normal($num) === '') throw new InvalidArgumentException(tr_t('%s : le numéro du SMS (+32…)', $si));
        $m = trim((string) ($in["si_{$cas}_message"] ?? ''));
        if ($a !== 'rien' && ($m === '' || mb_strlen($m) > 300)) throw new InvalidArgumentException(tr_t('%s : le message (300 caractères au plus ; {magasin}, {valeur}, {question} possibles)', $si));
        $ligne += ["si_{$cas}_action" => $a, "si_{$cas}_dest" => $d, "si_{$cas}_numero" => tr_telephone_normal($num), "si_{$cas}_message" => $m];
    }
    // Un SMS « si oui » ou « si non » part avec le compte SMS du client (sa connexion smsapi) : sans elle, rien ne
    // s'enregistre (lot 4, Task 2 ; 400 au back office, le même refus à Troop).
    if (in_array('sms', [$ligne['si_oui_action'], $ligne['si_non_action']], true) && !tr_a_connexion('smsapi'))
        throw new InvalidArgumentException(tr_t('pas de compte SMS pour ce client'), 400);
    $id = (int) ($in['id'] ?? 0);
    if ($id > 0) { if (!tr_un('SELECT id FROM ai_tro_controles WHERE id = ? AND client_id = ?', [$id, tr_client()])) throw new InvalidArgumentException(tr_t('contrôle inconnu')); tr_maj('ai_tro_controles', $id, $ligne); return $id; }
    return tr_inserer('ai_tro_controles', $ligne + ['cree' => tr_maintenant()]);
}

/** Lit un chemin dans une réponse : « a.b.0.c », « dernier » (le dernier élément), « # » (combien d'éléments). */
function tr_ctrl_lire($data, string $champ) {
    if ($champ === '') return $data;
    foreach (explode('.', $champ) as $seg) {
        if ($seg === '#') return is_array($data) ? count($data) : 0;
        if (!is_array($data)) return null;
        if ($seg === 'dernier' || $seg === '-1') { $data = $data ? $data[array_key_last($data)] : null; continue; }
        if ($seg === 'premier') { $data = $data ? $data[array_key_first($data)] : null; continue; }
        if (!array_key_exists($seg, $data)) return null;
        $data = $data[$seg];
    }
    return $data;
}

/** La règle : vrai (oui), faux (non), ou null quand la valeur manque. */
function tr_ctrl_juger($v, string $op, string $attendu): ?bool {
    if ($op === 'vide') return $v === null || $v === '' || $v === [] || $v === 0 || $v === '0' || $v === 0.0;
    if ($op === 'non_vide') return !($v === null || $v === '' || $v === [] || $v === 0 || $v === '0' || $v === 0.0);
    if ($v === null) return null;
    if ($op === 'contient') return str_contains(mb_strtolower(is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE)), mb_strtolower($attendu));
    if (is_bool($v)) $v = $v ? 1 : 0;
    $num = is_numeric($v) && is_numeric(str_replace(',', '.', $attendu));
    $a = $num ? (float) $v : (string) (is_scalar($v) ? $v : json_encode($v));
    $b = $num ? (float) str_replace(',', '.', $attendu) : $attendu;
    return match ($op) { '=' => $a == $b, '!=' => $a != $b, '>' => $a > $b, '>=' => $a >= $b, '<' => $a < $b, '<=' => $a <= $b, default => null };
}

/** Un filtre de liste : « champ=valeur », reliés par & ; aussi != > >= < <= (29/11/2026 : « ouverte=1&age>7 », les
 *  réclamations ouvertes depuis plus de 7 jours). */
const TR_CTRL_FILTRE_RE = '/^$|^[A-Za-z0-9_\-]+(=|!=|>=|<=|>|<)[^&<>=!]*(&[A-Za-z0-9_\-]+(=|!=|>=|<=|>|<)[^&<>=!]*)*$/u';

/** Le filtre lu : [[champ, opérateur, valeur]]. */
function tr_ctrl_filtres(string $f): array {
    $out = [];
    if ($f === '') return $out;
    foreach (explode('&', tr_ctrl_dates($f)) as $x) if (preg_match('/^([A-Za-z0-9_\-]+)(=|!=|>=|<=|>|<)(.*)$/u', $x, $m)) $out[] = [$m[1], $m[2], $m[3]];
    return $out;
}

/** Une ligne de la liste passe-t-elle le filtre ? (= et != comparent le texte, true = « 1 » ; les autres, des nombres) */
function tr_ctrl_filtre_ok(array $it, array $filtres): bool {
    foreach ($filtres as [$k, $op, $v]) {
        $x = $it[$k] ?? null;
        $t = is_bool($x) ? ($x ? '1' : '0') : (is_scalar($x) ? (string) $x : '');
        if ($v === 'true' || $v === 'false') { $v = $v === 'true' ? '1' : '0'; }   // l'assistant montre les booléens en true / false
        if ($op === '=') { if ($t !== $v) return false; continue; }
        if ($op === '!=') { if ($t === $v) return false; continue; }
        if (!is_numeric($t) || !is_numeric($v)) return false;
        $a = (float) $t; $b = (float) $v;
        if (!match ($op) { '>' => $a > $b, '>=' => $a >= $b, '<' => $a < $b, '<=' => $a <= $b }) return false;
    }
    return true;
}

/** Les dates dans une route ou un filtre : {hier}, {aujourdhui}, {mois}, {mois_hier}. */
function tr_ctrl_dates(string $s, ?int $t = null): string {
    $t ??= time();
    return strtr($s, ['{hier}' => date('Y-m-d', strtotime('-1 day', $t)), '{aujourdhui}' => date('Y-m-d', $t), '{mois}' => date('Y-m', $t),
        '{mois_hier}' => date('Y-m', strtotime('-1 day', $t))]);
}

/** Une liste de magasins (mode « liste ») : filtrée, groupée par magasin, un chiffre chacun (un champ, ou #champ=valeur : combien). */
function tr_ctrl_liste($b, array $c): array {
    $items = tr_ctrl_lire($b, (string) $c['liste']);
    if (!is_array($items)) return [];
    $filtres = tr_ctrl_filtres((string) $c['filtre']);
    $groupes = [];
    foreach ($items as $it) {
        if (!is_array($it)) continue;
        if (!tr_ctrl_filtre_ok($it, $filtres)) continue;
        $groupes[(string) ($it[$c['groupe']] ?? '?')][] = $it;
    }
    $out = [];
    $champ = (string) $c['champ'];
    foreach ($groupes as $nom => $its) {
        if (str_starts_with($champ, '#')) {
            [$k, $v] = explode('=', substr($champ, 1), 2) + [1 => null];
            if ($v === 'true' || $v === 'false') $v = $v === 'true' ? '1' : '0';
            $val = $k === '' ? count($its) : count(array_filter($its, static fn($x) => $v === null ? !empty($x[$k]) : (is_bool($x[$k] ?? null) ? ($x[$k] ? '1' : '0') : (string) ($x[$k] ?? '')) === $v));
        } else $val = tr_ctrl_lire($its[0], $champ);
        $id = $its[0]['shopId'] ?? $its[0]['shop_id'] ?? null;   // le numéro du magasin, s'il est dans la liste (pour son franchisé)
        $out[] = ['magasin' => $nom, 'valeur' => $val, 'shop' => is_numeric($id) ? (int) $id : null];
    }
    return $out;
}

/** Les magasins ouverts du cockpit (pour une route avec {shop}) : [[id, nom]]. $code : le code HTTP de /stores (0 sans
 *  réponse), pour dire POURQUOI la liste est vide (un 401 ou un 403 n'est pas « aucun magasin »). */
function tr_ctrl_magasins(?int &$code = null): array {
    $code = 0;
    try { [$c, $r] = tr_cockpit_api('GET', '/stores', [], null, 'cockpit', 30); } catch (Throwable $e) { return []; }
    $code = $c;
    $out = [];
    foreach ($c === 200 ? (json_decode($r, true) ?: []) : [] as $s)
        if (is_array($s) && (int) ($s['id'] ?? 0) > 0 && ($s['status'] ?? 'Ouvert') === 'Ouvert') $out[] = ['id' => (int) $s['id'], 'nom' => (string) ($s['nom'] ?? $s['id'])];
    return $out;
}

/** La connexion que lit une demande (un contrôle, une question d'un poste : « social », sinon « cockpit ») manque-t-elle ?
 *  Rend alors son refus, « pas de connexion « social » », sinon null. Sans sa connexion, une demande n'appelle rien (comme
 *  un outil, et comme l'objectif du jour) : son erreur se montre, et rien ne part au journal à chaque mesure — ce n'est pas
 *  une panne, c'est le réglage du client (lot 3, tâche 7, suite : le cron d'un client sans Social écrivait une ligne par
 *  demande du community manager à chaque passage). */
function tr_ctrl_sans_connexion(array $c): ?string {
    $type = ($c['source'] ?? '') === 'social' ? 'social' : 'cockpit';
    return tr_a_connexion($type) ? null : "pas de connexion « $type »";
}

/** Une lecture de la route du contrôle : [code, réponse décodée]. */
function tr_ctrl_appeler(array $c, ?int $shop): array {
    $chemin = tr_ctrl_dates($shop !== null ? str_replace('{shop}', (string) $shop, $c['chemin']) : $c['chemin']);
    $q = [];
    if (str_contains($chemin, '?')) { [$chemin, $qs] = explode('?', $chemin, 2); parse_str($qs, $q); }
    if ($c['source'] === 'social') { [$code, $b] = tr_social('GET', $chemin . ($q ? '?' . http_build_query($q) : '')); return [$code, $b]; }
    [$code, $r] = tr_cockpit_api('GET', $chemin, array_map('strval', $q), null, 'cockpit', 60);
    return [$code, json_decode($r, true)];
}

/** L'erreur d'une réponse autre que 200 : un refus de la connexion (401, 403) dit en clair, sinon « HTTP code ». */
function tr_ctrl_erreur_http(array $c, int $code): string {
    return tr_connexion_refus(($c['source'] ?? '') === 'social' ? 'social' : 'cockpit', $code) ?? "HTTP $code";
}

/**
 * Vérifie un contrôle : une ligne par magasin (ou une seule pour le réseau) — {magasin, valeur, oui (true|false|null),
 * erreur}. $agir : envoyer les notifications et les SMS réglés (pas au « Tester » du back office). L'erreur d'une ligne
 * se montre : un refus dit tel quel, une panne (« injoignable », la base) jamais son texte (tr_message_personne ; le
 * texte entier au journal du serveur, sans secret).
 */
function tr_controle_verifier(array $c, bool $agir = true): array {
    // sans la connexion qu'il lit : une ligne qui le dit, aucun appel (tr_ctrl_sans_connexion)
    $sans = tr_ctrl_sans_connexion($c);
    $mags = $sans !== null ? [] : (str_contains($c['chemin'], '{shop}') ? tr_ctrl_magasins($cm) : [['id' => null, 'nom' => 'Réseau']]);
    $lignes = $sans !== null ? [['magasin' => 'Réseau', 'shop' => null, 'valeur' => null, 'oui' => null, 'erreur' => $sans]] : [];
    // la liste des magasins refusée par le cockpit (jeton, route fermée) : une ligne qui le dit, pas un contrôle muet
    if ($sans === null && !$mags && ($refus = tr_connexion_refus('cockpit', (int) ($cm ?? 0))) !== null)
        $lignes[] = ['magasin' => 'Réseau', 'shop' => null, 'valeur' => null, 'oui' => null, 'erreur' => $refus];
    if ($sans === null && ($c['liste'] ?? '') !== '') {   // une route qui rend tous les magasins d'un coup
        $mags = [];
        try {
            [$code, $b] = tr_ctrl_appeler($c, null);
            if ($code !== 200) $lignes[] = ['magasin' => 'Réseau', 'shop' => null, 'valeur' => null, 'oui' => null, 'erreur' => tr_ctrl_erreur_http($c, $code)];
            else foreach (tr_ctrl_liste($b, $c) as $g) {
                $lignes[] = ['magasin' => $g['magasin'], 'shop' => $g['shop'], 'valeur' => is_scalar($g['valeur']) || $g['valeur'] === null ? $g['valeur'] : null,
                    'oui' => tr_ctrl_juger($g['valeur'], (string) $c['operateur'], (string) $c['valeur']), 'erreur' => null];
            }
        } catch (Throwable $e) { $lignes[] = ['magasin' => 'Réseau', 'shop' => null, 'valeur' => null, 'oui' => null, 'erreur' => tr_message_personne($e, "contrôle #{$c['id']}")]; }
    }
    foreach ($mags as $m) {
        try {
            [$code, $b] = tr_ctrl_appeler($c, $m['id']);
            if ($code !== 200) { $lignes[] = ['magasin' => $m['nom'], 'shop' => $m['id'], 'valeur' => null, 'oui' => null, 'erreur' => tr_ctrl_erreur_http($c, $code)]; continue; }
            $v = tr_ctrl_lire($b, (string) $c['champ']);
            $lignes[] = ['magasin' => $m['nom'], 'shop' => $m['id'], 'valeur' => is_scalar($v) || $v === null ? $v : mb_substr(json_encode($v, JSON_UNESCAPED_UNICODE), 0, 80),
                'oui' => tr_ctrl_juger($v, (string) $c['operateur'], (string) $c['valeur']), 'erreur' => null];
        } catch (Throwable $e) { $lignes[] = ['magasin' => $m['nom'], 'shop' => $m['id'], 'valeur' => null, 'oui' => null, 'erreur' => tr_message_personne($e, "contrôle #{$c['id']}")]; }
    }
    if ($agir) foreach ($lignes as &$l) $l['action'] = tr_ctrl_agir($c, $l);
    unset($l);
    tr_maj('ai_tro_controles', (int) $c['id'], ['dernier' => json_encode(['le' => tr_maintenant(), 'lignes' => $lignes], JSON_UNESCAPED_UNICODE), 'dernier_le' => tr_maintenant()]);
    return $lignes;
}

/** Ce que fait une réponse (oui ou non) : rien, une alerte dans Troop, un SMS. Une fois par jour et par magasin. Un SMS
 *  dont le compte SMS du client a été retiré depuis (sa connexion smsapi) ne part pas : l'alerte s'écrit dans Questions,
 *  au dirigeant (c'est lui qui rebranche le compte), avec la raison, rien au journal (comme tr_ctrl_sans_connexion). */
function tr_ctrl_agir(array $c, array $l): string {
    if ($l['oui'] === null) return '';
    $cas = $l['oui'] ? 'oui' : 'non';
    $action = (string) $c["si_{$cas}_action"];
    if ($action === 'rien') return '';
    $cle = 'ctrl.fait.' . $c['id'] . '.' . ($l['shop'] ?? 0) . '.' . $cas;
    if (tr_reglage($cle, '') === date('Y-m-d')) return 'déjà envoyé aujourd\'hui';
    $msg = strtr((string) $c["si_{$cas}_message"], ['{magasin}' => (string) $l['magasin'], '{valeur}' => is_scalar($l['valeur']) ? (string) $l['valeur'] : '', '{question}' => (string) $c['question']]);
    $dest = (string) $c["si_{$cas}_dest"];
    $franchises = $dest === 'franchise' && $l['shop'] !== null
        ? array_values(array_filter(tr_personnes(), static fn($p) => $p['profil'] === 'franchise' && $p['actif'] && in_array((int) $l['shop'], array_map(static fn($m) => (int) $m['id'], $p['magasins']), true)))
        : [];
    $alerte = static fn(int $pid, string $parole) => tr_inserer('ai_tro_questions', ['texte' => '🔔 ' . $c['question'] . ($l['shop'] !== null ? ' — ' . $l['magasin'] : ''),
        'parole' => $parole, 'statut' => 'repondu', 'humeur' => $l['oui'] ? 'content' : 'alerte', 'genre' => 'alerte', 'role' => $c['poste'], 'bilan' => $l['oui'] ? 2 : 4,
        'personne_id' => $pid, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    try {
        if ($action === 'notification') {
            $pour = $dest === 'franchise' ? array_map(static fn($p) => (int) $p['id'], $franchises) : [(int) tr_dirigeant()['id']];
            if (!$pour) return 'pas de franchisé connu pour ce magasin';
            foreach ($pour as $pid) $alerte($pid, $msg);
            $fait = 'notification';
        } elseif (!tr_a_connexion('smsapi')) {
            $alerte((int) tr_dirigeant()['id'], $msg . ' (' . tr_t('pas de compte SMS pour ce client') . ')');
            $fait = 'pas de compte SMS : alerte écrite dans Questions';
        } else {
            $nums = $dest === 'numero' ? [(string) $c["si_{$cas}_numero"]] : ($dest === 'franchise' ? array_column($franchises, 'telephone') : tr_pdg_telephones());
            if (!$nums) return 'aucun numéro pour ce SMS';
            foreach ($nums as $n) tr_sms_envoyer($n, $msg);
            $fait = 'SMS à ' . count($nums) . ' numéro(s)';
        }
        tr_reglage_ecrire($cle, date('Y-m-d'));
        return $fait;
    } catch (Throwable $e) { return 'échec : ' . tr_sans_secret($e->getMessage()); }
}

/** L'heure venue (horloge des rapports) : les contrôles réglés à une heure, une fois par jour, après cette heure. */
function tr_controles_echus(?int $maintenant = null): array {
    tr_controles_graine();
    $t = $maintenant ?? time();
    $out = [];
    foreach (tr_controles(null, true) as $c) {
        if ($c['heure'] === '') continue;
        $h = strtotime(date('Y-m-d', $t) . ' ' . $c['heure'] . ':00');
        if ($t < $h || $t - $h > TR_RAPPORT_RETARD_MAX) continue;
        if (substr((string) ($c['dernier_le'] ?? ''), 0, 10) === date('Y-m-d', $t) && strtotime((string) $c['dernier_le']) >= $h) continue;
        $l = tr_controle_verifier($c);
        $out[$c['id']] = count(array_filter($l, fn($x) => $x['oui'] === false)) . ' non sur ' . count($l);
    }
    return $out;
}

/** Les contrôles automatiques d'un poste, vérifiés, en tableau markdown (pour son rapport). */
function tr_controles_tableau(string $role, bool $agir = true): string {
    $cs = tr_controles($role, true);
    if (!$cs) return '';
    $l = ["| Contrôle automatique | Magasin | Valeur | Réponse | Suite |", '|---|---|---|---|---|'];
    foreach ($cs as $c) foreach (tr_controle_verifier($c, $agir) as $x)
        $l[] = '| ' . str_replace('|', '/', $c['question']) . ' | ' . $x['magasin'] . ' | ' . ($x['erreur'] ?? (is_scalar($x['valeur']) ? (string) $x['valeur'] : '—'))
            . ' | ' . ($x['oui'] === null ? '❓' : ($x['oui'] ? '✅ oui' : '❌ non')) . ' | ' . (($x['action'] ?? '') ?: '—') . ' |';
    return implode("\n", $l);
}

/**
 * Les contrôles de départ (Sam : « est-ce que les tâches ont été faites ? GET… est-ce qu'elles ont été notées ? GET… »),
 * posés une fois : au contrôle qualité, chaque matin, une notification au PDG pour chaque magasin en défaut. Ensuite, le
 * back office les règle (SMS, franchisé, heure) ou les coupe.
 */
const TR_CONTROLES_GRAINE = [
    ['poste' => 'controle-qualite', 'question' => "Les tâches obligatoires d'hier sont-elles toutes faites ?", 'source' => 'cockpit', 'chemin' => '/taches/classement?date={hier}',
        'liste' => 'magasins', 'groupe' => 'nom', 'filtre' => '', 'champ' => 'obligatoiresManquees', 'operateur' => '=', 'valeur' => '0', 'heure' => '08:30', 'actif' => true,
        'si_oui_action' => 'rien', 'si_non_action' => 'notification', 'si_non_dest' => 'pdg', 'si_non_message' => "{magasin} : {valeur} tâche(s) obligatoire(s) d'hier pas faite(s)."],
    ['poste' => 'controle-qualite', 'question' => "Les photos des tâches d'hier sont-elles toutes notées ?", 'source' => 'cockpit', 'chemin' => '/controles/qualite?m={mois_hier}',
        'liste' => 'lignes', 'groupe' => 'shop', 'filtre' => 'date={hier}', 'champ' => '#etat=a_noter', 'operateur' => '=', 'valeur' => '0', 'heure' => '10:00', 'actif' => true,
        'si_oui_action' => 'rien', 'si_non_action' => 'notification', 'si_non_dest' => 'pdg', 'si_non_message' => "{magasin} : {valeur} photo(s) d'hier encore à noter."],
    ['poste' => 'controle-qualite', 'question' => "Les photos des tâches d'hier ont-elles toutes été rendues ?", 'source' => 'cockpit', 'chemin' => '/controles/qualite?m={mois_hier}',
        'liste' => 'lignes', 'groupe' => 'shop', 'filtre' => 'date={hier}', 'champ' => '#etat=non_rendue', 'operateur' => '=', 'valeur' => '0', 'heure' => '10:00', 'actif' => true,
        'si_oui_action' => 'rien', 'si_non_action' => 'notification', 'si_non_dest' => 'pdg', 'si_non_message' => "{magasin} : {valeur} photo(s) de tâche d'hier jamais rendue(s)."],
    // 29/11/2026, « remplis les tableaux de tous les postes » : le recruteur (points : 100 % et 80 % des magasins oui)
    ['poste' => 'recruteur', 'question' => "Chaque magasin ouvert hier avait-il un planning ?", 'source' => 'cockpit', 'chemin' => '/exploitation/jour?date={hier}',
        'liste' => 'magasins', 'groupe' => 'magasin', 'filtre' => 'ouvert=1', 'champ' => 'planningHeures', 'operateur' => '>', 'valeur' => '0', 'heure' => '09:30', 'actif' => true,
        'si_oui_action' => 'rien', 'si_non_action' => 'notification', 'si_non_dest' => 'pdg', 'si_non_message' => "{magasin} : ouvert hier sans planning.", 'ponderation' => [1, 100, 80]],
];
/** Les contrôles de départ : chacun posé UNE fois (29/11/2026 : la liste grandit — « remplis les tableaux de tous les
 *  postes »). Ceux déjà posés sont retenus (`controles.graine.faites`) : un contrôle que le PDG a supprimé ne revient pas.
 *  L'installation d'avant (marque `controles.graine` seule) : ses trois premiers comptent comme posés. Chacun peut avoir son
 *  poids et ses points (`ponderation`). Ils lisent le cockpit : seulement chez un client qui a sa connexion (lot 2,
 *  tâche 7) ; sans elle, rien n'est posé ni retenu, et ils viendront avec elle. */
function tr_controles_graine(): void {
    if (!tr_a_connexion('cockpit')) return;
    $faites = json_decode((string) tr_reglage('controles.graine.faites', ''), true);
    if (!is_array($faites)) $faites = tr_reglage('controles.graine', '') !== '' ? array_column(array_slice(TR_CONTROLES_GRAINE, 0, 3), 'question') : [];
    $avant = count($faites);
    foreach (TR_CONTROLES_GRAINE as $c) {
        if (in_array($c['question'], $faites, true)) continue;
        $faites[] = $c['question'];
        if (tr_val('SELECT id FROM ai_tro_controles WHERE client_id = ? AND question = ?', [tr_client(), $c['question']])) continue;
        try {
            $pd = $c['ponderation'] ?? null; unset($c['ponderation']);
            $id = tr_controle_ecrire($c);
            if ($pd && function_exists('tr_ctrl_ponderation_ecrire')) tr_ctrl_ponderation_ecrire($id, $pd[0], $pd[1], $pd[2]);
        } catch (Throwable $e) { error_log('trooper contrôles de départ : ' . tr_sans_secret($e->getMessage())); }
    }
    if (count($faites) !== $avant || tr_reglage('controles.graine.faites', '') === '') tr_reglage_ecrire('controles.graine.faites', json_encode($faites, JSON_UNESCAPED_UNICODE));
    if (tr_reglage('controles.graine', '') === '') tr_reglage_ecrire('controles.graine', tr_maintenant());
}
