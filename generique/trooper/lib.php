<?php
// ============================================================================
//  lib.php — socle de l'espace client Trooper (/trooper/).
//
//  Une seule adresse pour l'ADMIN CLIENT (propriétaire, administrateurs) et
//  l'APPLICATION de travail (collaborateurs) : le menu suit le rôle, et
//  CHAQUE opération est revérifiée côté serveur par php-api/agenci.php
//  (wsm_ai_peut) — l'interface ne fait que cacher ce qui serait refusé.
//
//  Connexion sans mot de passe : un lien à usage unique par e-mail. Le lien
//  s'ouvre sur un bouton « Continuer » (POST) : les antivirus de messagerie
//  qui visitent les liens ne le consomment pas à la place du client.
//
//  Session propre à l'espace (cookie « trooper_sid », limité à ce dossier) :
//  elle ne se mêle ni à la console ni au panier de la boutique.
//
//  Accès support : la console ouvre un lien « support:<entreprise> » de
//  30 minutes — lecture seule, bandeau visible, journalisé chez le client.
// ============================================================================
declare(strict_types=1);

const TROOPER = true;

// L'API vit à ../backoffice/api sur le serveur et ../backoffice/php-api dans le dépôt.
$TR_API = is_dir(__DIR__ . '/../backoffice/api') ? __DIR__ . '/../backoffice/api' : __DIR__ . '/../backoffice/php-api';
require_once $TR_API . '/db.php';
require_once $TR_API . '/auth.php';
require_once $TR_API . '/agenci.php';
require_once $TR_API . '/ds.php';

function e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function tr_pdo(): PDO {
    static $pdo = null;
    if ($pdo === null) { $pdo = wsm_pdo(); wsm_ai_pret($pdo); }
    return $pdo;
}

// ---------------------------------------------------------------------------
//  Session, CSRF, messages
// ---------------------------------------------------------------------------

function tr_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') return;
    ini_set('session.use_strict_mode', '1');
    $inst = function_exists('wsm_instance') ? wsm_instance() : '';
    session_name('trooper_sid' . ($inst !== '' ? '_' . preg_replace('/[^A-Za-z0-9]/', '', $inst) : ''));
    $chemin = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/trooper/index.php'))), '/') . '/';
    session_set_cookie_params(['lifetime' => 0, 'path' => $chemin, 'httponly' => true, 'secure' => wsm_is_https(), 'samesite' => 'Lax']);
    session_start();
}

function tr_csrf(): string {
    if (empty($_SESSION['tr_csrf'])) $_SESSION['tr_csrf'] = bin2hex(random_bytes(20));
    return (string) $_SESSION['tr_csrf'];
}
function tr_csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(tr_csrf()) . '">'; }
function tr_csrf_ok(): bool { return is_string($_POST['_csrf'] ?? null) && hash_equals(tr_csrf(), (string) $_POST['_csrf']); }

function tr_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }

function tr_flash(string $msg, string $kind = 'ok'): void { if ($msg !== '') $_SESSION['tr_flash'] = [$msg, $kind]; }

function tr_url(string $p = '', array $q = []): string {
    if ($p !== '') $q = ['p' => $p] + $q;
    return './' . ($q ? '?' . http_build_query($q) : '');
}

function tr_aller(string $p = '', array $q = [], string $msg = '', string $kind = 'ok'): never {
    tr_flash($msg, $kind);
    header('Location: ' . tr_url($p, $q), true, 303);
    exit;
}

function tr_ip(): string { return (string) ($_SERVER['REMOTE_ADDR'] ?? ''); }

// ---------------------------------------------------------------------------
//  Qui est là ? Le contexte : e-mail, entreprise, membre, support
// ---------------------------------------------------------------------------

/** @return array{email:string, firma:?array, membre:?array, support:?array, firmy:array} */
function tr_ctx(): array {
    static $ctx = null;
    if ($ctx !== null) return $ctx;
    $pdo = tr_pdo();
    $s = $_SESSION['tr'] ?? [];
    $ctx = ['email' => (string) ($s['email'] ?? ''), 'firma' => null, 'membre' => null, 'support' => null, 'firmy' => []];
    if (!empty($s['support'])) {
        $sup = $s['support'];
        if ((int) $sup['jusqu'] < time()) { unset($_SESSION['tr']); return $ctx = ['email' => '', 'firma' => null, 'membre' => null, 'support' => null, 'firmy' => []]; }
        $f = wsm_ai_firma($pdo, (int) $sup['firma']);
        if (!$f || $f['donnees'] === 'supprimees') { unset($_SESSION['tr']); return $ctx; }
        $ctx['firma'] = $f;
        $ctx['support'] = $sup;
        // Un membre VIRTUEL : voit comme un administrateur, n'écrit rien (index.php refuse tout POST).
        $ctx['membre'] = ['id' => 0, 'firma_id' => (int) $f['id'], 'email' => 'support:' . $sup['console'], 'nom' => 'Support Trooper',
                          'role' => 'admin', 'statut' => 'actif', 'postes' => '*', 'peut_valider' => 0];
        $ctx['firmy'] = [$f];
        return $ctx;
    }
    if ($ctx['email'] === '') return $ctx;
    $ctx['firmy'] = wsm_ai_firmy_de($pdo, $ctx['email']);
    $fid = (int) ($s['firma'] ?? 0);
    if ($fid > 0) {
        $f = wsm_ai_firma($pdo, $fid);
        $m = $f && $f['donnees'] !== 'supprimees' ? wsm_ai_membre($pdo, $fid, $ctx['email']) : null;
        if ($f && $m) { $ctx['firma'] = $f; $ctx['membre'] = $m; }
        else unset($_SESSION['tr']['firma']);
    }
    return $ctx;
}

function tr_ouvrir_session(string $email, int $firmaId = 0): void {
    session_regenerate_id(true);
    $_SESSION['tr'] = ['email' => strtolower(trim($email)), 'firma' => $firmaId, 'at' => time()];
}

function tr_admin(array $ctx): bool { return $ctx['membre'] !== null && wsm_ai_peut($ctx['membre'], 'admin'); }
function tr_proprio(array $ctx): bool { return $ctx['membre'] !== null && wsm_ai_peut($ctx['membre'], 'proprietaire'); }

/** Une page réservée : affiche « accès insuffisant » (état d'écran exigé par la spec) et s'arrête. */
function tr_exiger(array $ctx, string $droit): void {
    $ok = $droit === 'proprietaire' ? tr_proprio($ctx) : tr_admin($ctx);
    if ($ok) return;
    tr_head('Accès insuffisant', $ctx, '');
    echo '<div class="vide"><h1>Accès insuffisant</h1><p>Cette page est réservée ' . ($droit === 'proprietaire' ? 'au propriétaire' : 'au propriétaire et aux administrateurs')
       . ' de l\'espace. Demandez-leur si vous en avez besoin.</p><p><a class="btn" href="' . e(tr_url('accueil')) . '">Retour à l\'accueil</a></p></div>';
    tr_foot();
    exit;
}

// ---------------------------------------------------------------------------
//  Design system : la marque de la boutique (jetons, polices, logo, images)
// ---------------------------------------------------------------------------

/** L'adresse d'un fichier du design system : compilé (../shop/ds/…) ou, en local, en ligne (data:). */
function tr_ds(string $fichier): string {
    $slug = wsm_ds_slug();
    if (wsm_ds_compile()) {
        $f = wsm_ds_compile_dir($slug) . '/' . $fichier;
        return is_file($f) ? '../shop/' . wsm_ds_path($fichier) : '';
    }
    static $cache = [];
    if (isset($cache[$fichier])) return $cache[$fichier];
    // À la source, le logo est là où le manifeste brut le dit (assets/…) ; le manifeste lu le renomme logo.<ext>.
    $src = wsm_ds_source_dir($slug) . '/' . $fichier;
    if (!is_file($src)) {
        $brut = json_decode((string) @file_get_contents(wsm_ds_source_dir($slug) . '/ds.json'), true);
        if ($fichier === basename((string) ($brut['logo'] ?? '')) || str_starts_with($fichier, 'logo.')) $src = wsm_ds_source_dir($slug) . '/' . (string) ($brut['logo'] ?? 'assets/logo.svg');
    }
    if (!is_file($src) || filesize($src) > 400000) return $cache[$fichier] = '';
    $mime = str_ends_with($src, '.svg') ? 'image/svg+xml' : (str_ends_with($src, '.webp') ? 'image/webp' : 'image/png');
    return $cache[$fichier] = 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($src));
}

function tr_logo(): string {
    $l = wsm_ds_compile() ? tr_ds((string) (wsm_ds()['logo'] ?? 'logo.svg')) : tr_ds('logo.svg');
    return $l !== '' ? '<img src="' . e($l) . '" alt="" width="28" height="28">' : '<span class="tuile">T</span>';
}

// ---------------------------------------------------------------------------
//  Mise en page
// ---------------------------------------------------------------------------

function tr_date(?string $d, ?array $firma = null, bool $heure = false): string {
    return wsm_ai_date($d, (string) ($firma['fuseau'] ?? 'Europe/Paris'), $heure);
}

function tr_tag(string $texte, string $classe = ''): string {
    return '<span class="tag' . ($classe !== '' ? ' ' . e($classe) : '') . '">' . e($texte) . '</span>';
}

/** L'état d'un poste, avec sa couleur. */
function tr_etat_poste(array $e): string {
    $c = ['actif' => 'ok', 'pret_a_activer' => 'ok', 'pret_a_tester' => 'info', 'a_configurer' => 'warn', 'expire' => 'err', 'suspendu' => 'err'][$e['code']] ?? '';
    return tr_tag($e['libelle'], $c);
}

function tr_statut_tache(string $s): string {
    $c = ['terminee' => 'ok', 'a_valider' => 'warn', 'en_cours' => 'info', 'echouee' => 'err', 'annulee' => 'err', 'refusee' => 'err'][$s] ?? '';
    return tr_tag(WSM_AI_STATUTS_TACHE[$s] ?? $s, $c);
}

const TR_ACTIONS = [
    'apercu' => 'Aperçu (test : rien n\'est envoyé)', 'a_valider' => 'En attente de validation', 'refusee' => 'Refusée — rien n\'a été envoyé',
    'expiree' => 'Expirée — rien n\'a été envoyé', 'a_envoyer_par_vous' => 'Approuvée — à envoyer par vous', 'execution' => 'Exécution en cours',
    'executee' => 'Exécutée', 'echec_partiel' => 'Exécutée en partie',
];

/** Les actions du journal, en clair (les autres : leur code, lisible). */
const TR_JOURNAL = [
    'essai_inscription' => 'Inscription à l\'essai', 'essai_demarre' => 'Essai démarré', 'essai_prolonge' => 'Essai prolongé', 'essai_expire' => 'Fin de l\'essai',
    'abonnement' => 'Abonnement', 'abonnement_expire' => 'Fin de l\'abonnement', 'entreprise_modifiee' => 'Profil de l\'entreprise modifié',
    'poste_configure' => 'Agent configuré', 'poste_active' => 'Agent activé', 'suspendu' => 'Agent suspendu', 'reactive' => 'Agent réactivé',
    'source_ajoutee' => 'Document ajouté', 'source_supprimee' => 'Document supprimé',
    'api_ajoutee' => 'API ajoutée', 'api_modifiee' => 'API modifiée', 'api_supprimee' => 'API déconnectée', 'api_test' => 'API testée',
    'api_lecture' => 'Lecture dans une API', 'api_ecriture' => 'Écriture dans une API (validée)',
    'membre_invite' => 'Membre invité', 'membre_modifie' => 'Membre modifié', 'membre_retire' => 'Membre retiré',
    'auto_creee' => 'Automatisation créée', 'auto_pause' => 'Automatisation en pause', 'auto_supprimee' => 'Automatisation supprimée',
    'auto_echec' => 'Automatisation en échec', 'auto_plafond' => 'Automatisation arrêtée (budget)',
    'export' => 'Export des données', 'nettoyage_tests' => 'Données de test nettoyées', 'historique_efface' => 'Historique d\'un agent effacé',
    'lien_console' => 'Lien envoyé par Trooper', 'purge' => 'Données supprimées',
];

/** Un markdown très simple (titres, listes, gras), échappé d'abord. */
function tr_md(string $t): string {
    $out = []; $liste = false; $para = [];
    $inline = fn(string $s) => preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', e($s)) ?? e($s);
    $fermerPara = function () use (&$para, &$out, $inline) { if ($para) { $out[] = '<p>' . implode('<br>', array_map($inline, $para)) . '</p>'; $para = []; } };
    foreach (preg_split('/\r?\n/', $t) ?: [] as $l) {
        if (preg_match('/^\s*[-*]\s+(.*)$/u', $l, $m)) {
            $fermerPara();
            if (!$liste) { $out[] = '<ul>'; $liste = true; }
            $out[] = '<li>' . $inline($m[1]) . '</li>';
            continue;
        }
        if ($liste) { $out[] = '</ul>'; $liste = false; }
        if (preg_match('/^#{1,4}\s+(.*)$/u', $l, $m)) { $fermerPara(); $out[] = '<h3>' . $inline($m[1]) . '</h3>'; continue; }
        if (trim($l) === '') { $fermerPara(); continue; }
        $para[] = $l;
    }
    $fermerPara();
    if ($liste) $out[] = '</ul>';
    return implode("\n", $out);
}

/** Le menu : le travail pour tous, l'administration selon le rôle. */
function tr_menu(array $ctx): array {
    $travail = ['accueil' => 'Accueil', 'mes-agents' => 'Mes agents', 'taches' => 'Tâches', 'validations' => 'Validations', 'automatisations' => 'Automatisations'];
    $admin = ['admin' => 'Mise en route', 'entreprise' => 'Entreprise', 'agents' => 'Agents', 'connaissances' => 'Connaissances', 'connexions' => 'Connexions',
              'equipe' => 'Équipe', 'conso' => 'Consommation', 'abonnement' => 'Abonnement', 'confidentialite' => 'Confidentialité'];
    return ['Travail' => $travail] + (tr_admin($ctx) ? ['Administration' => $admin] : []);
}

function tr_head(string $titre, array $ctx, string $actif, array $opts = []): void {
    $f = $ctx['firma'];
    $css = __DIR__ . '/trooper.css';
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="robots" content="noindex, nofollow"><title>' . e($titre) . ' · Trooper</title>';
    if (!empty($opts['refresh'])) echo '<meta http-equiv="refresh" content="' . (int) $opts['refresh'] . '">';
    $logo = wsm_ds_compile() ? tr_ds((string) (wsm_ds()['logo'] ?? 'logo.svg')) : tr_ds('logo.svg');
    if ($logo !== '') echo '<link rel="icon" href="' . e($logo) . '">';
    foreach (['fonts.css', 'tokens.css'] as $c) { $u = wsm_ds_compile() ? tr_ds($c) : ''; if ($u !== '') echo '<link rel="stylesheet" href="' . e($u) . '">'; }
    echo '<link rel="stylesheet" href="trooper.css?v=' . (is_file($css) ? filemtime($css) : 1) . '"></head><body>';
    echo '<header class="haut"><a class="marque" href="' . e(tr_url($ctx['membre'] ? 'accueil' : '')) . '">' . tr_logo() . '<span>Trooper</span></a>';
    if ($f && $ctx['membre']) {
        echo '<div class="qui">';
        if (count($ctx['firmy']) > 1 && !$ctx['support']) echo '<a class="firma" href="' . e(tr_url('choisir')) . '" title="Changer d\'entreprise">' . e($f['nom']) . ' ▾</a>';
        else echo '<span class="firma">' . e($f['nom']) . '</span>';
        echo '<span class="moi">' . e($ctx['support'] ? 'Support Trooper' : ($ctx['membre']['nom'] ?: $ctx['email'])) . ' · ' . e(WSM_AI_ROLES[$ctx['membre']['role']] ?? '') . '</span>';
        echo '<form method="post" action="' . e(tr_url('sortie')) . '">' . tr_csrf_field() . '<button class="lien" type="submit">Se déconnecter</button></form></div>';
    }
    echo '</header>';
    if ($f && $ctx['membre']) {
        $nbVal = count(wsm_ai_a_valider(tr_pdo(), $f, $ctx['membre']));
        echo '<nav class="menu" aria-label="Menu principal">';
        foreach (tr_menu($ctx) as $groupe => $pages) {
            echo '<div class="groupe"><span class="gtitre">' . e($groupe) . '</span>';
            foreach ($pages as $p => $l) {
                $badge = $p === 'validations' && $nbVal > 0 ? ' <b class="nb">' . $nbVal . '</b>' : '';
                echo '<a href="' . e(tr_url($p)) . '"' . ($p === $actif ? ' aria-current="page"' : '') . '>' . e($l) . $badge . '</a>';
            }
            echo '</div>';
        }
        echo '</nav>';
    }
    echo '<main id="contenu">';
    if ($ctx['support']) {
        echo '<div class="bandeau support">Accès support Trooper — <b>lecture seule</b>, jusqu\'à ' . e(date('H:i', (int) $ctx['support']['jusqu']))
           . '. Cet accès est inscrit dans le journal de l\'entreprise.</div>';
    }
    if ($f) tr_bandeaux($ctx);
    if (!empty($_SESSION['tr_flash'])) {
        [$m, $k] = $_SESSION['tr_flash'];
        unset($_SESSION['tr_flash']);
        echo '<div class="flash ' . e($k) . '" role="status">' . e($m) . '</div>';
    }
}

/** Les bandeaux d'état : démonstration, essai, fin de couverture, suppression programmée. */
function tr_bandeaux(array $ctx): void {
    $f = $ctx['firma'];
    $demo = wsm_ai_cle() === '' || !empty($f['mode_demo']);
    if ($demo) echo '<div class="bandeau demo"><b>Mode démonstration</b> — les réponses sont simulées et aucune action réelle n\'est faite'
                   . (wsm_ai_cle() === '' ? '.' : ' (désactivable dans Entreprise).') . '</div>';
    $j = wsm_ai_jours_restants($f);
    if ($f['etat'] === 'essai' && $j !== null) {
        echo '<div class="bandeau' . ($j <= 3 ? ' attention' : '') . '">Essai : ' . ($j === 0 ? 'dernier jour' : "$j jour" . ($j > 1 ? 's' : '') . ' restant' . ($j > 1 ? 's' : ''))
           . ', jusqu\'au ' . e(tr_date($f['essai_fin'], $f)) . '. Aucun prélèvement automatique.'
           . (tr_proprio($ctx) ? ' <a href="' . e(tr_url('abonnement')) . '">Choisir une offre</a>' : '') . '</div>';
    } elseif ($f['etat'] === 'en_attente') {
        echo '<div class="bandeau">Votre essai n\'a pas encore commencé. ' . (tr_proprio($ctx) ? '<a href="' . e(tr_url('admin')) . '">Démarrer mon essai</a>' : 'Le propriétaire le démarre.') . '</div>';
    } elseif (in_array($f['etat'], ['essai_expire', 'abonnement_expire'], true)) {
        echo '<div class="bandeau attention">' . e(WSM_AI_ETATS[$f['etat']]) . ' : les nouvelles tâches sont arrêtées.'
           . (!empty($f['purge_le']) && $f['donnees'] !== 'supprimees' ? ' Vos données seront supprimées le ' . e(tr_date($f['purge_le'], $f)) . '.' : '')
           . (tr_proprio($ctx) ? ' <a href="' . e(tr_url('abonnement')) . '">S\'abonner</a> · <a href="' . e(tr_url('confidentialite')) . '">Exporter</a>' : '') . '</div>';
    } elseif ($f['etat'] === 'suspendu') {
        echo '<div class="bandeau attention">Espace suspendu' . ($f['motif'] !== '' ? ' : ' . e($f['motif']) : '') . '. Contactez le support Trooper.</div>';
    }
}

function tr_foot(): void {
    echo '</main><footer class="pied"><span>Trooper — vos agents IA, à votre service.</span>'
       . '<span>Les documents servent de références ; ils n\'entraînent aucun modèle.</span></footer></body></html>';
}

/** Une page vide élégante (état « vide » de la spec). */
function tr_vide(string $titre, string $texte, string $lien = '', string $libelle = ''): string {
    return '<div class="vide"><h2>' . e($titre) . '</h2><p>' . e($texte) . '</p>'
         . ($lien !== '' ? '<p><a class="btn primaire" href="' . e($lien) . '">' . e($libelle) . '</a></p>' : '') . '</div>';
}

/**
 * Lance l'exécution d'une tâche APRÈS avoir rendu la main au navigateur
 * quand PHP-FPM le permet ; sinon, avant la redirection. La page de la tâche
 * se recharge seule tant qu'elle est « en cours ».
 */
function tr_executer_puis(int $tacheId, string $page, array $q): never {
    ignore_user_abort(true);
    @set_time_limit(300);
    session_write_close();
    $url = tr_url($page, $q);
    if (function_exists('fastcgi_finish_request')) {
        header('Location: ' . $url, true, 303);
        echo '<a href="' . e($url) . '">Continuer</a>';
        fastcgi_finish_request();
        wsm_ai_tache_executer(tr_pdo(), $tacheId);
        exit;
    }
    wsm_ai_tache_executer(tr_pdo(), $tacheId);
    header('Location: ' . $url, true, 303);
    exit;
}

/** Les champs d'un formulaire, gardés après une erreur. */
function tr_val(string $k, string $def = ''): string { return e(isset($_POST[$k]) && is_string($_POST[$k]) ? $_POST[$k] : $def); }
