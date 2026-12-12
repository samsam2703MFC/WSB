<?php
// ============================================================================
//  lib.php, socle de l'espace client Trooper (/trooper/).
//
//  Une seule adresse pour l'ADMIN CLIENT (propriétaire, administrateurs) et
//  l'APPLICATION de travail (collaborateurs) : le menu suit le rôle, et
//  CHAQUE opération est revérifiée côté serveur par php-api/agenci.php
//  (wsm_ai_peut), l'interface ne fait que cacher ce qui serait refusé.
//
//  Connexion sans mot de passe : un lien à usage unique par e-mail. Le lien
//  s'ouvre sur un bouton « Continuer » (POST) : les antivirus de messagerie
//  qui visitent les liens ne le consomment pas à la place du client.
//
//  Session propre à l'espace (cookie « trooper_sid », limité à ce dossier) :
//  elle ne se mêle ni à la console ni au panier de la boutique.
//
//  Accès support : la console ouvre un lien « support:<entreprise> » de
//  30 minutes, lecture seule, bandeau visible, journalisé chez le client.
// ============================================================================
declare(strict_types=1);

const TROOPER = true;

// L'API vit à ../backoffice/api sur le serveur et ../backoffice/php-api dans le dépôt.
$TR_API = is_dir(__DIR__ . '/../backoffice/api') ? __DIR__ . '/../backoffice/api' : __DIR__ . '/../backoffice/php-api';
require_once $TR_API . '/db.php';
require_once $TR_API . '/auth.php';
require_once $TR_API . '/agenci.php';
require_once $TR_API . '/ds.php';
require_once $TR_API . '/kurs.php';   // le cours NBP de l'euro, celui de la boutique

function e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// ---------------------------------------------------------------------------
//  Langues : français (source), polonais, anglais, néerlandais
//
//  t('Texte français', ...$valeurs)  → texte brut (à échapper avec e()) ;
//  th('Texte <b>français</b> %s', …) → HTML : la clé peut porter des balises
//  simples, les valeurs sont échappées (sauf celles passées par tr_html()).
//  Les dictionnaires : backoffice/php-api/agenci_lang/<langue>.php.
// ---------------------------------------------------------------------------

/** Un morceau de HTML déjà sûr, passé tel quel à th(). */
final class TrHtml { public function __construct(public string $h) {} public function __toString(): string { return $this->h; } }
function tr_html(string $h): TrHtml { return new TrHtml($h); }

function t(string $fr, ...$a): string { return wsm_ai_t($fr, ...$a); }
function th(string $fr, ...$a): string {
    return wsm_ai_t($fr, ...array_map(fn($x) => $x instanceof TrHtml ? (string) $x : (is_string($x) ? e($x) : $x), $a));
}
/** Singulier ou pluriel : deux clés, le nombre en argument. */
function tn(int $n, string $un, string $plusieurs, ...$a): string { return t($n === 1 ? $un : $plusieurs, $n, ...$a); }

/**
 * La langue de la page : ?lang= (retenue en session et dans un cookie d'un an),
 * sinon la session, le cookie, la langue du navigateur ; à défaut le français.
 */
function tr_langue_init(): string {
    $ok = fn($l) => is_string($l) && isset(WSM_AI_LANGUES[$l]);
    $l = null;
    if ($ok($_GET['lang'] ?? null)) {
        $l = (string) $_GET['lang'];
        $_SESSION['tr_lang'] = $l;
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            $chemin = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/trooper/index.php'))), '/') . '/';
            setcookie('trooper_lang', $l, ['expires' => time() + 365 * 86400, 'path' => $chemin, 'secure' => wsm_is_https(), 'httponly' => true, 'samesite' => 'Lax']);
        }
    } elseif ($ok($_SESSION['tr_lang'] ?? null)) {
        $l = (string) $_SESSION['tr_lang'];
    } elseif ($ok($_COOKIE['trooper_lang'] ?? null)) {
        $l = (string) $_COOKIE['trooper_lang'];
    } else {
        foreach (explode(',', strtolower((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''))) as $part) {
            $c = substr(trim(explode(';', $part)[0]), 0, 2);
            if ($ok($c)) { $l = $c; break; }
        }
    }
    return wsm_ai_langue($l ?? 'fr');
}

/** Deux messages que l'horloge écrit tels quels en base, en français : traduits à l'affichage. */
function tr_message_stocke(string $m): string {
    $connus = ['Tâche interrompue avant la fin : relancez-la.' => t('Tâche interrompue avant la fin : relancez-la.'),
               'Accès terminé avant le démarrage.' => t('Accès terminé avant le démarrage.')];
    return $connus[$m] ?? $m;
}

/** L'adresse de la page courante dans une autre langue. */
function tr_url_langue(string $l): string {
    $q = array_filter($_GET, fn($v, $k) => is_string($v) && $k !== 'lang', ARRAY_FILTER_USE_BOTH);
    return './?' . http_build_query($q + ['lang' => $l]);
}

function tr_langues(): string {
    $h = '<nav class="langues" aria-label="' . e(t('Langue')) . '">';
    foreach (WSM_AI_LANGUES as $c => $nom) {
        $h .= '<a href="' . e(tr_url_langue($c)) . '" hreflang="' . e($c) . '" lang="' . e($c) . '" title="' . e($nom) . '"'
            . ($c === wsm_ai_langue() ? ' aria-current="true"' : '') . '>' . strtoupper($c) . '</a>';
    }
    return $h . '</nav>';
}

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

/** @return array{email:string, tel:string, firma:?array, membre:?array, support:?array, firmy:array} */
function tr_ctx(): array {
    static $ctx = null;
    if ($ctx !== null) return $ctx;
    $pdo = tr_pdo();
    $s = $_SESSION['tr'] ?? [];
    $ctx = ['email' => (string) ($s['email'] ?? ''), 'tel' => '', 'firma' => null, 'membre' => null, 'support' => null, 'firmy' => []];
    if (!empty($s['support'])) {
        $sup = $s['support'];
        if ((int) $sup['jusqu'] < time()) { unset($_SESSION['tr']); return $ctx = ['email' => '', 'tel' => '', 'firma' => null, 'membre' => null, 'support' => null, 'firmy' => []]; }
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
    $tel = (string) ($s['tel'] ?? '');
    if ($tel !== '') {
        // Session par téléphone : les entreprises sont relues à CHAQUE requête. Un numéro effacé ferme l'accès à la requête suivante.
        $ctx['tel'] = $tel;
        $ctx['firmy'] = wsm_ai_firmy_du_tel($pdo, $tel);
        if (!$ctx['firmy']) { unset($_SESSION['tr']); $ctx['email'] = ''; return $ctx; }
        $fid = (int) ($s['firma'] ?? 0);
        $choisie = null;
        foreach ($ctx['firmy'] as $f) if ((int) $f['id'] === $fid) $choisie = $f;
        $ctx['email'] = (string) ($choisie['m_email'] ?? $ctx['firmy'][0]['m_email']);
        if ($choisie) {
            $m = wsm_ai_membre($pdo, $fid, (string) $choisie['m_email']);
            if ($m) { $ctx['firma'] = wsm_ai_firma($pdo, $fid); $ctx['membre'] = $m; }
        }
        if (!$ctx['membre']) unset($_SESSION['tr']['firma']);
        else $_SESSION['tr']['email'] = $ctx['email'];
        return $ctx;
    }
    if ($ctx['email'] === '') return $ctx;
    // Une session ouverte par un lien e-mail, le SMS actif : elle ne sert qu'à donner un numéro. Aucune entreprise, aucun menu.
    // Sauf pendant une panne récente de SMSAPI : le lien e-mail ouvre alors l'espace comme avant (relu à chaque requête).
    if (wsm_ai_sms_porte($pdo)) return $ctx;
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

function tr_ouvrir_session(string $email, int $firmaId = 0, string $tel = ''): void {
    session_regenerate_id(true);
    $_SESSION['tr'] = ['email' => strtolower(trim($email)), 'tel' => $tel, 'firma' => $firmaId, 'at' => time()];
}

/**
 * Après une preuve d'identité (lien e-mail, code SMS) : choisit l'entreprise et redirige.
 * Essai : l'entreprise en attente du propriétaire ; une seule entreprise : elle ; sinon « choisir ».
 * Un lien e-mail, le SMS actif : session sans entreprise, direction « portable ».
 */
function tr_entree(PDO $pdo, array $firmy, string $email, string $tel, string $but): never {
    if (!$firmy) {
        if ($tel === '') tr_ouvrir_session($email);
        tr_aller('connexion', [], $tel !== '' ? t('Aucun espace Trooper n\'est relié à ce numéro.') : t('Aucun espace Trooper n\'est ouvert pour cette adresse.'), 'err');
    }
    if ($tel === '' && wsm_ai_sms_porte($pdo)) { tr_ouvrir_session($email); tr_aller('portable'); }
    $choix = 0;
    if ($but === 'essai') {
        foreach ($firmy as $f) if ($f['m_role'] === 'proprietaire' && $f['etat'] === 'en_attente') $choix = (int) $f['id'];
    }
    if ($choix === 0 && count($firmy) === 1) $choix = (int) $firmy[0]['id'];
    $membreEmail = $email;
    foreach ($firmy as $f) if ((int) $f['id'] === $choix && $tel !== '') $membreEmail = (string) $f['m_email'];
    tr_ouvrir_session($membreEmail !== '' ? $membreEmail : (string) ($firmy[0]['m_email'] ?? ''), $choix, $tel);
    if ($choix === 0) tr_aller('choisir');
    $f = wsm_ai_firma($pdo, $choix);
    $m = wsm_ai_membre($pdo, $choix, $membreEmail);
    $admin = $m && wsm_ai_peut($m, 'admin');
    if ($but === 'essai' || ($admin && $f && ($f['etat'] === 'en_attente' || !array_filter(wsm_ai_postes($pdo, $choix), fn($p) => $p['statut'] === 'actif')))) {
        tr_aller('admin', [], t('Bienvenue sur Trooper.'));
    }
    tr_aller('accueil', [], t('Bienvenue.'));
}

/** Un code vient de partir : le ranger en session (lié à son but) et ouvrir la page où on le saisit. */
function tr_code_attendre(string $but, string $tel, string $email = '', int $firmaId = 0): never {
    $_SESSION['tr_code'] = ['but' => $but, 'tel' => $tel, 'email' => strtolower(trim($email)), 'firma' => $firmaId, 'at' => time()];
    tr_aller('code');
}

function tr_admin(array $ctx): bool { return $ctx['membre'] !== null && wsm_ai_peut($ctx['membre'], 'admin'); }
function tr_proprio(array $ctx): bool { return $ctx['membre'] !== null && wsm_ai_peut($ctx['membre'], 'proprietaire'); }

/** Une page réservée : affiche « accès insuffisant » (état d'écran exigé par la spec) et s'arrête. */
function tr_exiger(array $ctx, string $droit): void {
    $ok = $droit === 'proprietaire' ? tr_proprio($ctx) : tr_admin($ctx);
    if ($ok) return;
    tr_head(t('Accès insuffisant'), $ctx, '');
    echo '<div class="vide">' . tr_troop(4, 104) . '<h1>' . e(t('Accès insuffisant')) . '</h1><p>'
       . e($droit === 'proprietaire' ? t('Cette page est réservée au propriétaire de l\'espace. Demandez-lui si vous en avez besoin.')
                                     : t('Cette page est réservée au propriétaire et aux administrateurs de l\'espace. Demandez-leur si vous en avez besoin.'))
       . '</p><p><a class="btn" href="' . e(tr_url('accueil')) . '">' . e(t('Retour à l\'accueil')) . '</a></p></div>';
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

/**
 * Le logo officiel du design system « Trooper Shop » (obrazy/logo/) : le clair,
 * dans l'en-tête et dans le pied ; le foncé, pour un fond marine. À défaut,
 * l'icône de la boutique.
 */
function tr_logo(string $variante = 'clair', int $h = 36): string {
    $l = tr_ds('obrazy/logo/troop-logo-' . $variante . '.svg');
    $w = (int) round($h * ($variante === 'fonce' ? 420 / 150 : 123 / 44));
    if ($l !== '') return '<img src="' . e($l) . '" alt="Trooper" width="' . $w . '" height="' . $h . '">';
    $l = wsm_ds_compile() ? tr_ds((string) (wsm_ds()['logo'] ?? 'logo.svg')) : tr_ds('logo.svg');
    return $l !== '' ? '<img src="' . e($l) . '" alt="Trooper" width="' . $h . '" height="' . $h . '">' : '<span class="tuile">T</span>';
}

/**
 * Troop, sur chaque écran : son humeur dit l'état (design system « Trooper
 * Shop », règle 5). 1 très content, 2 content, 3 neutre, 4 inquiet, 5 fâché.
 * Les dessins sont ceux de l'assistant de direction (obrazy/postes/), 320 × 280.
 */
function tr_troop(int $humeur, int $largeur = 120): string {
    $h = max(1, min(5, $humeur));
    $src = tr_ds('obrazy/postes/assistant-direction-h' . $h . '.svg');
    return $src === '' ? '' : '<img class="troop" src="' . e($src) . '" alt="" width="' . $largeur . '" height="' . (int) round($largeur * 280 / 320) . '">';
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
    return tr_tag($e['libelle'], $c);   // déjà traduit par la bibliothèque
}

function tr_statut_tache(string $s): string {
    $c = ['terminee' => 'ok', 'a_valider' => 'warn', 'en_cours' => 'info', 'echouee' => 'err', 'annulee' => 'err', 'refusee' => 'err'][$s] ?? '';
    return tr_tag(t(WSM_AI_STATUTS_TACHE[$s] ?? $s), $c);
}

const TR_ACTIONS = [
    'apercu' => 'Aperçu (test : rien n\'est envoyé)', 'a_valider' => 'En attente de validation', 'refusee' => 'Refusée : rien n\'a été envoyé',
    'expiree' => 'Expirée : rien n\'a été envoyé', 'a_envoyer_par_vous' => 'Approuvée : à envoyer par vous', 'execution' => 'Exécution en cours',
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
    'auto_activee' => 'Automatisation activée', 'auto_echec' => 'Automatisation en échec', 'auto_plafond' => 'Automatisation arrêtée (budget)',
    'validation_approuver' => 'Action approuvée', 'validation_refuser' => 'Action refusée',
    'export' => 'Export des données', 'nettoyage_tests' => 'Données de test nettoyées', 'historique_efface' => 'Historique d\'un agent effacé',
    'lien_console' => 'Lien envoyé par Trooper', 'purge' => 'Données supprimées',
    'budget_80' => 'Budget utilisé à 80 %', 'budget_100' => 'Budget épuisé',
    'marque_creee' => 'Marque créée', 'marque_renommee' => 'Marque renommée', 'marque_proprietaire' => 'Propriétaire de la marque changé',
    'marque_rattachee' => 'Rattachement à la marque', 'marque_detachee' => 'Départ de la marque', 'invitation_envoyee' => 'Invitation envoyée',
    'charte_lue' => 'Charte lue', 'charte_importee' => 'Charte importée', 'charte_modifiee' => 'Charte modifiée', 'signature_modifiee' => 'Signature des e-mails modifiée',
    'magasin_cree' => 'Magasin créé', 'magasin_modifie' => 'Magasin modifié', 'magasin_supprime' => 'Magasin supprimé',
    'sms_contact_ajoute' => 'Contact SMS ajouté', 'sms_contact_desinscrit' => 'Contact SMS désinscrit', 'sms_contact_efface' => 'Contact SMS effacé',
    'sms_envoye' => 'SMS envoyé', 'sms_echec' => 'SMS en échec', 'sms_debit_echec' => 'Débit d\'un SMS non écrit',
    'media_ajoute' => 'Média ajouté', 'media_modifie' => 'Média modifié', 'media_supprime' => 'Média supprimé',
    'fb_page_liee' => 'Page Facebook liée', 'fb_page_deliee' => 'Page Facebook déliée',
    'fb_post_supprime' => 'Post Facebook supprimé', 'fb_post_echec' => 'Suppression d\'un post Facebook en échec',
    'exceptions_modele' => 'Exceptions du modèle modifiées',
    'membre_tel_efface' => 'Numéro d\'un membre effacé', 'tel_efface_console' => 'Numéro effacé par l\'équipe Trooper',
    'tel_pose' => 'Numéro de portable enregistré', 'tel_remplace' => 'Numéro de portable remplacé', 'tel_change' => 'Numéro de portable changé',
    'email_confirme' => 'Adresse e-mail confirmée',
    'email_modele' => 'Texte d\'un e-mail Trooper modifié', 'email_modele_reset' => 'Texte d\'un e-mail Trooper rétabli',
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
    $travail = ['accueil' => t('Accueil'), 'mes-agents' => t('Mes agents'), 'taches' => t('Tâches'), 'validations' => t('Validations'), 'automatisations' => t('Automatisations')];
    $admin = ['admin' => t('Mise en route'), 'entreprise' => t('Entreprise'), 'marque' => t('Marque'), 'mediatheque' => t('Médiathèque'), 'magasins' => t('Magasins'), 'produits' => t('Produits'), 'agents' => t('Agents'), 'connaissances' => t('Connaissances'), 'connexions' => t('Connexions'),
              'equipe' => t('Équipe'), 'conso' => t('Consommation'), 'recharge' => t('Recharger'), 'abonnement' => t('Abonnement'), 'confidentialite' => t('Confidentialité')];
    // Un collaborateur voit la consommation en lecture seule (le solde) : une entrée dans son menu.
    if ($ctx['firma'] && $ctx['membre'] && wsm_ai_smsc_peut(tr_pdo(), $ctx['firma'], $ctx['membre'])) $travail['contacts'] = t('Contacts SMS');
    if (!tr_admin($ctx)) $travail['conso'] = t('Consommation');
    return [t('Travail') => $travail] + (tr_admin($ctx) ? [t('Administration') => $admin] : []);
}

function tr_head(string $titre, array $ctx, string $actif, array $opts = []): void {
    $f = $ctx['firma'];
    $css = __DIR__ . '/trooper.css';
    echo '<!doctype html><html lang="' . e(wsm_ai_langue()) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="robots" content="noindex, nofollow"><title>' . e($titre) . ' · Trooper</title>';
    if (!empty($opts['refresh'])) echo '<meta http-equiv="refresh" content="' . (int) $opts['refresh'] . '">';
    $logo = wsm_ds_compile() ? tr_ds((string) (wsm_ds()['logo'] ?? 'logo.svg')) : tr_ds('logo.svg');
    if ($logo !== '') echo '<link rel="icon" href="' . e($logo) . '">';
    foreach (['fonts.css', 'tokens.css'] as $c) { $u = wsm_ds_compile() ? tr_ds($c) : ''; if ($u !== '') echo '<link rel="stylesheet" href="' . e($u) . '">'; }
    echo '<link rel="stylesheet" href="trooper.css?v=' . (is_file($css) ? filemtime($css) : 1) . '">';
    // Une feuille de plus (catalogue.css) et des liens de polices (la charte du client), pour les pages qui en ont besoin.
    foreach ((array) ($opts['css'] ?? []) as $c) {
        if (preg_match('/^[a-z0-9-]+\.css$/', (string) $c) && is_file(__DIR__ . '/' . $c)) echo '<link rel="stylesheet" href="' . e($c) . '?v=' . filemtime(__DIR__ . '/' . $c) . '">';
    }
    if (!empty($opts['tete']) && $opts['tete'] instanceof TrHtml) echo $opts['tete'];
    echo '</head><body>';
    echo '<header class="haut"><a class="marque" href="' . e(tr_url($ctx['membre'] ? 'accueil' : '')) . '">' . tr_logo() . '</a>';
    echo '<div class="qui">';
    if ($f && $ctx['membre']) {
        if (count($ctx['firmy']) > 1 && !$ctx['support']) echo '<a class="firma" href="' . e(tr_url('choisir')) . '" title="' . e(t('Changer d\'entreprise')) . '">' . e($f['nom']) . ' ▾</a>';
        else echo '<span class="firma">' . e($f['nom']) . '</span>';
        echo '<span class="moi">' . e($ctx['support'] ? t('Support Trooper') : ($ctx['membre']['nom'] ?: $ctx['email'])) . ' · ' . e(t(WSM_AI_ROLES[$ctx['membre']['role']] ?? '')) . '</span>';
    }
    echo tr_langues();
    if ($f && $ctx['membre'] && !$ctx['support'] && wsm_ai_sms_actif() && ($ctx['tel'] !== '' || wsm_ai_sms_porte(tr_pdo()))) echo '<a class="lien" href="' . e(tr_url('portable')) . '">' . e(t('Mon portable')) . '</a>';
    if ($f && $ctx['membre']) echo '<form method="post" action="' . e(tr_url('sortie')) . '">' . tr_csrf_field() . '<button class="lien" type="submit">' . e(t('Se déconnecter')) . '</button></form>';
    echo '</div></header>';
    if ($f && $ctx['membre']) {
        $nbVal = count(wsm_ai_a_valider(tr_pdo(), $f, $ctx['membre']));
        echo '<nav class="menu" aria-label="' . e(t('Menu principal')) . '">';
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
        echo '<div class="bandeau support">' . th('Accès support Trooper : <b>lecture seule</b>, jusqu\'à %s. Cet accès est inscrit dans le journal de l\'entreprise.', date('H:i', (int) $ctx['support']['jusqu'])) . '</div>';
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
    if ($demo) echo '<div class="bandeau demo">' . (wsm_ai_cle() === ''
                       ? th('<b>Mode démonstration</b> : les réponses sont simulées et aucune action réelle n\'est faite.')
                       : th('<b>Mode démonstration</b> : les réponses sont simulées et aucune action réelle n\'est faite (désactivable dans Entreprise).')) . '</div>';
    $j = wsm_ai_jours_restants($f);
    if ($f['etat'] === 'essai' && $j !== null) {
        $fin = tr_date($f['essai_fin'], $f);
        echo '<div class="bandeau' . ($j <= 3 ? ' attention' : '') . '">'
           . e($j === 0 ? t('Essai : dernier jour, jusqu\'au %s. Aucun prélèvement automatique.', $fin)
                        : tn($j, 'Essai : %d jour restant, jusqu\'au %s. Aucun prélèvement automatique.', 'Essai : %d jours restants, jusqu\'au %s. Aucun prélèvement automatique.', $fin))
           . (tr_proprio($ctx) ? ' <a href="' . e(tr_url('abonnement')) . '">' . e(t('Choisir une offre')) . '</a>' : '') . '</div>';
    } elseif ($f['etat'] === 'en_attente') {
        echo '<div class="bandeau">' . e(t('Votre essai n\'a pas encore commencé.')) . ' '
           . (tr_proprio($ctx) ? '<a href="' . e(tr_url('admin')) . '">' . e(t('Démarrer mon essai')) . '</a>' : e(t('Le propriétaire le démarre.'))) . '</div>';
    } elseif (in_array($f['etat'], ['essai_expire', 'abonnement_expire'], true)) {
        echo '<div class="bandeau attention">' . e(t('%s : les nouvelles tâches sont arrêtées.', t(WSM_AI_ETATS[$f['etat']])))
           . (!empty($f['purge_le']) && $f['donnees'] !== 'supprimees' ? ' ' . e(t('Vos données seront supprimées le %s.', tr_date($f['purge_le'], $f))) : '')
           . (tr_proprio($ctx) ? ' <a href="' . e(tr_url('abonnement')) . '">' . e(t('S\'abonner')) . '</a> · <a href="' . e(tr_url('confidentialite')) . '">' . e(t('Exporter')) . '</a>' : '') . '</div>';
    } elseif ($f['etat'] === 'suspendu') {
        echo '<div class="bandeau attention">' . e($f['motif'] !== '' ? t('Espace suspendu : %s. Contactez le support Trooper.', $f['motif']) : t('Espace suspendu. Contactez le support Trooper.')) . '</div>';
    }
    echo tr_solde_bandeau($ctx, tr_pdo());
}

/** L'équivalent en euros d'un solde, au cours NBP de la boutique, arrondi à l'euro le plus proche (un solde n'est pas un prix affiché) : « ≈ 40 € », ou '' sans cours. */
function tr_eur(PDO $pdo, int $grosze): string {
    $k = function_exists('wsm_kurs_get') ? wsm_kurs_get($pdo) : null;
    $eur = $k && $grosze > 0 ? (int) round($grosze / 100 / (float) $k['mid']) : 0;
    return $eur > 0 ? '≈ ' . number_format($eur, 0, ',', ' ') . ' €' : '';
}

/** Un montant en grosze, « 187,66 zł », signé si $signe. */
function tr_zl(int $grosze, bool $signe = false): string {
    return ($signe && $grosze > 0 ? '+' : '') . number_format($grosze / 100, 2, ',', ' ') . ' zł';
}

/** Le libellé d'un mouvement du grand livre, dans la langue de la page (jamais le texte stocké, écrit dans la langue du moment). */
function tr_solde_libelle(array $l, array $codes): string {
    $ref = (string) $l['ref'];
    switch ((string) $l['type']) {
        case 'recharge':
            $code = preg_match('/^commande:(\d+)$/', $ref, $m) ? ($codes[(int) $m[1]] ?? '') : '';
            return $code !== '' ? t('Recharge %s', $code) : t('Recharge');
        case 'debit':
            return preg_match('/^tache:(\d+)$/', $ref, $m) ? t('Tâche n°%d', (int) $m[1]) : t('Tâches au-delà des crédits');
        case 'ajustement':
            return trim((string) $l['libelle']) !== '' ? t('Ajustement Trooper : %s', (string) $l['libelle']) : t('Ajustement Trooper');
        case 'remboursement':
            return t('Remboursement');
    }
    return (string) $l['libelle'];
}

/** La carte « Solde » de Consommation : solde, prix d'un crédit, seuil, recharge automatique, 20 derniers mouvements. */
function tr_solde_carte(array $ctx, PDO $pdo): string {
    $f = $ctx['firma'];
    $id = (int) $f['id'];
    $lignes = wsm_ai_solde_lignes($pdo, $id, 20);
    $h = '<section class="carte solde"><h2>' . e(t('Solde')) . '</h2>';
    if (($f['etat'] ?? '') !== 'abonne' && !$lignes) {
        return $h . '<p class="doux">' . e(t('Le solde prend le relais quand les crédits du mois sont épuisés. Il est réservé aux entreprises abonnées.')) . '</p></section>';
    }
    $solde = wsm_ai_solde($pdo, $id);
    $eur = tr_eur($pdo, $solde);
    $h .= '<p class="montant"><b>' . e(tr_zl($solde)) . '</b>' . ($eur !== '' ? ' <span class="doux">' . e($eur) . '</span>' : '') . '</p>';
    $h .= '<p class="doux petit">' . e(t('Au-delà des crédits du mois, un crédit coûte %s zł, TVA comprise. Le solde est en złotys et ce que vous ne dépensez pas est conservé.',
            number_format(wsm_ai_prix_credit($pdo) / 100, 3, ',', ' '))) . '</p>';
    $h .= '<p class="petit">' . e(t('Alerte sous %s zł.', number_format(wsm_ai_solde_seuil($f) / 100, 0, ',', ' ')));
    if (wsm_ai_solde_auto_actif($pdo)) {      // réglage console éteint : la carte ne parle pas de recharge automatique
        $auto = !empty($f['solde_auto']) && (int) $f['solde_auto_seuil'] > 0
            ? t('Recharge automatique : activée, de %d zł quand le solde passe sous %d zł.', (int) $f['solde_auto_montant'], (int) $f['solde_auto_seuil'])
            : t('Recharge automatique : désactivée.');
        $h .= ' ' . e($auto) . (tr_admin($ctx) ? ' <a href="' . e(tr_url('recharge')) . '#auto">' . e(t('Régler')) . '</a>' : '');
    }
    $h .= '</p>';
    if (tr_admin($ctx)) {
        if (($f['etat'] ?? '') === 'abonne') $h .= '<p><a class="btn primaire" href="' . e(tr_url('recharge')) . '">' . e(t('Recharger')) . '</a></p>';
    } else {
        $h .= '<p class="doux petit">' . e(t('Seuls le propriétaire et les administrateurs rechargent le solde.')) . '</p>';
    }
    if ($lignes) {
        $ids = [];
        foreach ($lignes as $l) if ($l['type'] === 'recharge' && preg_match('/^commande:(\d+)$/', (string) $l['ref'], $m)) $ids[] = (int) $m[1];
        $codes = [];
        if ($ids) {
            $st = $pdo->query("SELECT id, code FROM wsm_orders WHERE id IN (" . implode(',', $ids) . ")");
            foreach ($st ? $st->fetchAll() : [] as $o) $codes[(int) $o['id']] = (string) $o['code'];
        }
        $h .= '<table class="rwd"><thead><tr><th>' . e(t('Date')) . '</th><th>' . e(t('Mouvement')) . '</th><th class="num">' . e(t('Montant')) . '</th></tr></thead><tbody>';
        foreach ($lignes as $l) {
            $h .= '<tr class="mvt"><td data-l="' . e(t('Date')) . '">' . e(tr_date((string) $l['created_at'], $f)) . '</td><td data-l="' . e(t('Mouvement')) . '">' . e(tr_solde_libelle($l, $codes))
                . '</td><td class="num" data-l="' . e(t('Montant')) . '">' . e(tr_zl((int) $l['montant'], true)) . '</td></tr>';
        }
        $h .= '</tbody></table>';
    }
    return $h . '</section>';
}

/** Le bandeau « solde bas » de l'en-tête, '' si le solde est au-dessus du seuil. Un lien (jamais un bouton) pour qui peut recharger. */
function tr_solde_bandeau(array $ctx, PDO $pdo): string {
    $f = $ctx['firma'];
    if (!$f || !wsm_ai_solde_bas($pdo, $f)) return '';
    return '<div class="bandeau attention">' . e(t('Solde bas : %s. Quand les crédits du mois d\'un agent sont épuisés, une tâche que le solde ne couvre plus est refusée.', tr_zl(wsm_ai_solde($pdo, (int) $f['id']))))
         . (tr_admin($ctx) ? ' <a href="' . e(tr_url('recharge')) . '">' . e(t('Recharger')) . '</a>' : '') . '</div>';
}

function tr_foot(): void {
    echo '</main><footer class="pied"><div class="pied-in">' . tr_logo('clair', 22)
       . '<span>' . e(t('Trooper : vos agents IA, à votre service.')) . '</span>'
       . '<span>' . e(t('Les documents servent de références ; ils n\'entraînent aucun modèle.')) . '</span></div></footer></body></html>';
}

/**
 * Un champ fichier habillé : le vrai <input type="file"> couvre tout le champ, transparent,
 * et garde le clavier, le lecteur d'écran et la validation du navigateur ; on voit un
 * bouton « Choisir un fichier » et le nom du fichier choisi, dans la langue de la page
 * (le champ natif parle la langue du navigateur et se tronque en « No fi…osen »).
 */
function tr_champ_fichier(string $nom, string $accept = '', bool $requis = false): string {
    $vide = t('Aucun fichier choisi');
    return '<span class="fichier"><input type="file" name="' . e($nom) . '"' . ($accept !== '' ? ' accept="' . e($accept) . '"' : '') . ($requis ? ' required' : '')
         . ' onchange="var n=this.parentNode.querySelector(\'.fichier-nom\'),f=this.files&&this.files[0];n.textContent=f?f.name:n.getAttribute(\'data-vide\');n.title=n.textContent">'
         . '<span class="btn fichier-bouton" aria-hidden="true">' . e(t('Choisir un fichier')) . '</span>'
         . '<span class="fichier-nom" aria-hidden="true" data-vide="' . e($vide) . '" title="' . e($vide) . '">' . e($vide) . '</span></span>';
}

/** Une page vide élégante (état « vide » de la spec), avec Troop, neutre. */
function tr_vide(string $titre, string $texte, string $lien = '', string $libelle = ''): string {
    return '<div class="vide">' . tr_troop(3, 104) . '<h2>' . e($titre) . '</h2><p>' . e($texte) . '</p>'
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
        echo '<a href="' . e($url) . '">' . e(t('Continuer')) . '</a>';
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

/** Un champ texte reçu en POST ; un tableau (« champ[] ») n'en est pas un : chaîne vide. */
function tr_champ(string $k): string { return isset($_POST[$k]) && is_string($_POST[$k]) ? $_POST[$k] : ''; }
