<?php
// ============================================================================
//  Trooper — la base : configuration, connexion, réglages, réponses JSON.
//
//  La configuration est celle de « wsm projet » : un fichier config.php à
//  côté du site (Apache : SetEnv PROJET_CONFIG), qui rend
//  ['dsn' => 'mysql:…', 'user' => …, 'pass' => …, 'donnees' => …, 'cles' => …, 'fuseau_defaut' => …]. Le worker
//  (CLI) et les tests la reçoivent par TROOPER_CONFIG. fuseau_defaut (facultatif, un nom IANA) : le fuseau de la
//  plateforme et des clients qui n'ont pas le leur (réglage fuseau, tr_client_fixer) ; UTC sans lui. polices_libres
//  (facultatif) : le dossier des polices libres de la plateforme, repli des rendus de tous les clients (src/visuel.php,
//  TR_POLICES_LIBRES par défaut). Les données qui ne vont pas en base vont dans <donnees> (par défaut
//  <dossier du projet>/donnees) : celles d'un client dans <donnees>/clients/<client> (tr_donnees), celles de la
//  plateforme dans <donnees>/plateforme (tr_donnees_plateforme) ; les clés dans <cles> (par défaut <donnees>/cles),
//  voir secrets.php.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || define('TROOPER', 1);

const TR_SCHEMA_VERSION = 15;  // 15 : les connexions de tous les types, leur dernier essai ; github.jetons, depots.connus, sms.smsapi_cle, sms.expediteur, sms.pays dans leurs connexions (lot 4, Task 1)   // 14 : la console de l'exploitant, l'accès support, le courriel des personnes (lot 3, Task 2)   // 13 : la consommation par client, ai_tro_conso (lot 3, Task 3)   // 12 : la connexion par code SMS, la session personne + client (lot 3, Task 1)   // 11 : le dirigeant est une personne, plus de personne 0 (lot 2, tâche 5)   // 10 : les clients, client_id partout (lot 2 du socle)   // 9 : les connexions du groupe (lot 1 du socle)   // 8 : les contrôles automatiques   // 7 : les rapports des postes   // 6 : la fiche et la formation des postes   // 5 : les personnes, l'accès et les sessions (29/11/2026)

/** La configuration : le fichier rendu par TROOPER_CONFIG ou PROJET_CONFIG (environnement ou Apache). */
function tr_config(): array {
    static $c = null;
    if ($c !== null) return $c;
    $f = (string) (getenv('TROOPER_CONFIG') ?: getenv('PROJET_CONFIG') ?: ($_SERVER['PROJET_CONFIG'] ?? $_SERVER['REDIRECT_PROJET_CONFIG'] ?? ''));
    if ($f === '' || !is_file($f)) throw new RuntimeException('configuration introuvable (PROJET_CONFIG)');
    $c = require $f;
    if (!is_array($c) || empty($c['dsn'])) throw new RuntimeException('configuration invalide');
    $c['_fichier'] = $f;
    date_default_timezone_set(tr_fuseau_valable((string) ($c['fuseau_defaut'] ?? '')) ? (string) $c['fuseau_defaut'] : 'UTC');
    return $c;
}

/** Un fuseau horaire IANA connu de PHP (Europe/…, America/…, UTC). */
function tr_fuseau_valable(string $f): bool { return $f !== '' && in_array($f, DateTimeZone::listIdentifiers(), true); }

/** Le fuseau de la plateforme et des clients sans le leur (lot 2, tâche 7) : fuseau_defaut de config.php, sinon UTC. */
function tr_fuseau_defaut(): string {
    $f = (string) (tr_config()['fuseau_defaut'] ?? '');
    return tr_fuseau_valable($f) ? $f : 'UTC';
}

/** Le dossier du projet sur le serveur WSB (/srv/webshops/projets/trooper). */
function tr_dossier_projet(): string { return dirname(tr_config()['_fichier']); }

/** Les données hors base du client fixé (lot 2, tâche 6) : <donnees>/clients/<client>/<sous> (photos, affiches,
 *  instantanés des dépôts, polices et rendus des visuels, journaux de ses tâches). Sans client fixé : refus
 *  (tr_client). Ce qui n'est à aucun client va dans tr_donnees_plateforme ; les clés restent dans tr_dossier_cles. */
function tr_donnees(string $sous = '', bool $creer = true): string { return tr_donnees_dossier('clients/' . tr_client(), $sous, $creer); }

/** Les données hors base de la plateforme, à aucun client : <donnees>/plateforme/<sous> (journal de la garde, journal
 *  de la tâche de fond des rapports, caches communs). */
function tr_donnees_plateforme(string $sous = ''): string { return tr_donnees_dossier('plateforme', $sous); }

/** <donnees>/<ou>[/<sous>], créé au besoin (0770) ; $creer faux : le chemin seul (une lecture, l'accès support). */
function tr_donnees_dossier(string $ou, string $sous = '', bool $creer = true): string {
    $d = rtrim((string) (tr_config()['donnees'] ?? (tr_dossier_projet() . '/donnees')), '/') . '/' . $ou;
    if ($sous !== '') $d .= '/' . $sous;
    if ($creer && !is_dir($d)) @mkdir($d, 0770, true);
    return $d;
}

/** La connexion à la base. $rouvrir : l'ancienne est abandonnée et une neuve ouverte (après une annulation de
 *  transaction qui a échoué, tr_transaction_annuler : la connexion n'est plus sûre). */
function tr_pdo(bool $rouvrir = false): PDO {
    static $pdo = null;
    if ($rouvrir) $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $c = tr_config();
    $pdo = new PDO($c['dsn'], (string) ($c['user'] ?? ''), (string) ($c['pass'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if (tr_mysql($pdo)) $pdo->exec("SET NAMES utf8mb4");
    else { $pdo->exec('PRAGMA journal_mode=WAL'); $pdo->exec('PRAGMA busy_timeout=5000'); }
    require_once __DIR__ . '/schema.php';
    tr_schema_a_jour($pdo);
    return $pdo;
}

function tr_mysql(?PDO $pdo = null): bool {
    return ($pdo ?? tr_pdo())->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
}

function tr_maintenant(): string { return date('Y-m-d H:i:s'); }

// Les requêtes sans garde (lot 2) : la plateforme, le schéma, le passage d'une base, le client d'une mission ou d'une
// session. Les mêmes que tr_q, tr_un, tr_tous, tr_val, tr_inserer ; seules ces dernières passent par la garde du client
// (tr_garde_client, src/client.php).
function tr_q_brut(string $sql, array $p = []): PDOStatement {
    $st = tr_pdo()->prepare($sql);
    $st->execute($p);
    return $st;
}
function tr_un_brut(string $sql, array $p = []): ?array { $r = tr_q_brut($sql, $p)->fetch(); return $r === false ? null : $r; }
function tr_tous_brut(string $sql, array $p = []): array { return tr_q_brut($sql, $p)->fetchAll(); }
function tr_val_brut(string $sql, array $p = []) { $r = tr_q_brut($sql, $p)->fetchColumn(); return $r === false ? null : $r; }
function tr_inserer_brut(string $table, array $ligne): int {
    tr_q_brut(tr_inserer_sql($table, $ligne), array_values($ligne));
    return (int) tr_pdo()->lastInsertId();
}

/** L'INSERT d'une ligne : ses colonnes, ses valeurs en paramètres. */
function tr_inserer_sql(string $table, array $ligne): string {
    $cols = array_keys($ligne);
    return 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
}

/** Une requête gardée : une table d'un client sans client_id est refusée (tr_garde_client, src/client.php). */
function tr_q(string $sql, array $p = []): PDOStatement {
    tr_garde_client($sql);
    tr_support_lecture($sql);   // l'accès support n'écrit rien (src/exploitants.php, T2-1)
    return tr_q_brut($sql, $p);
}
function tr_un(string $sql, array $p = []): ?array { $r = tr_q($sql, $p)->fetch(); return $r === false ? null : $r; }
function tr_tous(string $sql, array $p = []): array { return tr_q($sql, $p)->fetchAll(); }
function tr_val(string $sql, array $p = []) { $r = tr_q($sql, $p)->fetchColumn(); return $r === false ? null : $r; }

/** Une ligne dans une table. Une table d'un client (TR_TABLES_CLIENT) reçoit le client courant ; un autre client_id déjà
 *  dans la ligne est refusé. Une table de la plateforme : telle quelle. */
function tr_inserer(string $table, array $ligne): int {
    if (in_array($table, TR_TABLES_CLIENT, true)) $ligne = ['client_id' => tr_client_de_la_ligne($table, $ligne)] + $ligne;
    tr_q(tr_inserer_sql($table, $ligne), array_values($ligne));
    return (int) tr_pdo()->lastInsertId();
}

/** Met à jour une ligne par son id ; dans une table d'un client, seulement si elle est au client courant (une ligne d'un
 *  autre client ne bouge pas, comme une ligne qui n'existe pas), et jamais vers un autre client. */
function tr_maj(string $table, int $id, array $ligne): void {
    if (!$ligne) return;
    $client = in_array($table, TR_TABLES_CLIENT, true);
    if ($client && array_key_exists('client_id', $ligne)) tr_client_de_la_ligne($table, $ligne);
    $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($ligne)));
    if ($client) tr_q("UPDATE $table SET $set WHERE id = ? AND client_id = ?", [...array_values($ligne), $id, tr_client()]);
    else tr_q("UPDATE $table SET $set WHERE id = ?", [...array_values($ligne), $id]);
}

/** Le client d'une ligne à écrire : le client courant ; un autre, écrit dans la ligne, est refusé (LogicException). */
function tr_client_de_la_ligne(string $table, array $ligne): int {
    $c = tr_client();
    if (array_key_exists('client_id', $ligne) && (string) $ligne['client_id'] !== (string) $c) throw new LogicException("ligne d'un autre client ($table)");
    return $c;
}

// ---------------------------------------------------------------------------
//  Réglages : une ligne par clé. Les secrets ne repartent jamais vers la page
//  (tr_reglages_publics les masque), ni vers Claude.
// ---------------------------------------------------------------------------
const TR_REGLAGES_DEFAUT = [
    // Économe depuis le 29/11/2026 (Sam, Console : 24 $ en un mois, 15 $ en un jour : « une utilisation pareille est
    // beaucoup de trop ») : Sonnet 5.5 (4 fois moins cher que Fable 5.2), effort Élevé, 3 sous-agents, 3 $ par jour.
    'modele.auto'      => '0',                 // 1 : toujours le plus puissant (Fable 5.2)
    'modele.choisi'    => 'claude-fable-5-2',  // quand modele.auto = 0 (Fable 5.2 depuis le 03/12/2026)
    'modele.secours'   => 'claude-opus-5-5',
    'effort'           => 'high',              // « Élevé » (Extra = xhigh, à choisir dans la roue)
    'effort.auto'      => '1',                 // rapide pour un simple échange, l'effort réglé pour le travail (28/11/2026)
    'sousagents.max'   => '3',
    'budget.audit'     => '15',                // EUROS, plafond À PART de l'analyse complète et de l'audit, lancés par le PDG seul
    'budget.jour'      => '3',                 // EUROS par jour, plafond (29/11/2026, Sam : « ça doit me coûter max 3 € par jour ») ; 0 = sans limite
    'web'              => '1',                 // recherche web côté Claude
    'voix.nom'         => '',
    'voix.hauteur'     => '1',                 // « tonalité robot » : multiplie la hauteur du design
    'voix.vitesse'     => '1',
    'voix.bips'        => '0.5',
    'mains_libres'     => '0',
    'voix.moteur'      => 'elevenlabs',        // ElevenLabs si une clé et une voix sont réglées, sinon le navigateur
    'voix.robot'       => '0.25',              // l'effet robot (Web Audio) : 0 = voix nue, 1 = très métallique
    'voix.elevenlabs_modele' => 'eleven_flash_v2_5',   // Flash : deux fois plus rapide que Multilingual (0,3 s / 0,6 s)
    'ecoute.moteur'    => 'scribe',            // la dictée : ElevenLabs Scribe si la clé est là, sinon le téléphone
    'ecoute.mots'      => '',                  // les mots que Scribe doit reconnaître (noms de magasins, de franchisés…)
    'langue'           => 'fr-FR',
];

/** La valeur d'une ligne de réglages : un secret chiffré (préfixe tr1:) est rendu en clair, '' s'il est illisible. */
function tr_reglage_valeur(?string $val, bool $secret): string {
    $val = (string) $val;
    return $secret && str_starts_with($val, TR_PREFIXE_CHIFFRE) ? tr_dechiffrer($val) : $val;
}

// Les réglages ont la clé (client_id, cle) (lot 2) : ceux du client courant (tr_reglage, tr_reglage_ecrire,
// tr_reglages_publics) ; ceux de la plateforme au client 0 (tr_plateforme_reglage, src/client.php).
function tr_reglage(string $cle, ?string $defaut = null): ?string { return tr_reglage_de(tr_client(), $cle, $defaut); }

/** Écrit un réglage du client courant. Une clé de la plateforme est refusée : un client ne la pose pas. */
function tr_reglage_ecrire(string $cle, ?string $val, bool $secret = false): void {
    if (in_array($cle, TR_REGLAGES_PLATEFORME, true)) throw new InvalidArgumentException('clé de la plateforme : dans la console de l\'exploitant, ou sur le serveur, php bin/plateforme.php ecrire ' . $cle);
    tr_reglage_ecrire_de(tr_client(), $cle, $val, $secret);
}

/** Les réglages qu'une requête peut lire ou écrire : ceux du client courant, ou de la plateforme (0). Un autre client :
 *  LogicException (sans client fixé, tr_client lève déjà). */
function tr_reglage_client_admis(int $c): void {
    if ($c !== 0 && $c !== tr_client()) throw new LogicException("réglages d'un autre client ($c)");
}

/** Un réglage du client courant ou de la plateforme (0) : un secret chiffré (tr1:) est rendu en clair. */
function tr_reglage_de(int $c, string $cle, ?string $defaut = null): ?string {
    tr_reglage_client_admis($c);
    $r = tr_un('SELECT val, secret FROM ai_tro_reglages WHERE client_id = ? AND cle = ?', [$c, $cle]);
    if ($r === null || $r['val'] === null) { $v = $defaut ?? (TR_REGLAGES_DEFAUT[$cle] ?? null); return $v === null ? null : (string) $v; }
    return tr_reglage_valeur((string) $r['val'], (bool) (int) $r['secret']);
}

/** Écrit un réglage du client courant ou de la plateforme (0) ; un secret est chiffré par la clé maîtresse avant d'aller
 *  en base. Deux processus peuvent écrire la même clé au même moment (les premiers sous-agents posent l'économie
 *  ensemble) : l'INSERT perdu (clé unique déjà prise) devient un UPDATE, au lieu d'arrêter le sous-agent. */
function tr_reglage_ecrire_de(int $c, string $cle, ?string $val, bool $secret = false): void {
    tr_reglage_client_admis($c);
    // L'accès support (lecture seule, T2-1) : rien n'est gardé ; une lecture qui garderait un cache, une mesure ou une
    // marque lit sans garder (src/exploitants.php, tr_support_lecture).
    if (tr_support() > 0) return;
    if ($val === null) { tr_q('DELETE FROM ai_tro_reglages WHERE client_id = ? AND cle = ?', [$c, $cle]); return; }
    if ($secret) $val = tr_chiffrer($val);
    $maj = fn() => tr_q('UPDATE ai_tro_reglages SET val = ?, secret = ?, maj = ? WHERE client_id = ? AND cle = ?', [$val, $secret ? 1 : 0, tr_maintenant(), $c, $cle]);
    if ((int) tr_val('SELECT COUNT(*) FROM ai_tro_reglages WHERE client_id = ? AND cle = ?', [$c, $cle])) { $maj(); return; }
    try { tr_q('INSERT INTO ai_tro_reglages (client_id, cle, val, secret, maj) VALUES (?,?,?,?,?)', [$c, $cle, $val, $secret ? 1 : 0, tr_maintenant()]); }
    catch (PDOException $e) {
        if ((string) $e->getCode() !== '23000') throw $e;
        $maj();
    }
}

/** Les réglages tels que la page les voit : un secret devient « réglé » ou rien. */
/** Les réglages internes (caches, listes) que la page n'affiche pas : l'état passait à 52 Ko avec les mots de Scribe. */
const TR_REGLAGES_INTERNES = ['ecoute.mots_auto', 'ecoute.mots_auto_compte', 'credit.cache', 'modele.liste', 'ds.cache', 'logos.franchise', 'objectif.jour', 'ouverture.jour', 'projection.jour', 'cockpit.routes'];

/** Les réglages de la plateforme (lot 2) : au client 0, jamais à un client — les clés et le crédit d'Anthropic, la clé
 *  d'ElevenLabs, la liste des modèles ; depuis le lot 3, le jeton SMSAPI et l'expéditeur des codes de connexion
 *  (sms.plateforme_cle, sms.plateforme_expediteur : src/connexion_sms.php ; les codes partent au nom de la plateforme,
 *  avant qu'on sache de quel client est la personne), et les trois prix de la consommation (prix.voix_car,
 *  prix.ecoute_sec, prix.sms : en euros, ceux des factures ElevenLabs et SMSAPI de la plateforme ; src/conso.php,
 *  TR_PRIX_*). Le passage d'une base du lot 1 les y met (tr_schema_clients) ;
 *  ils se lisent et s'écrivent par tr_plateforme_reglage* (src/client.php), et se saisissent dans la console de
 *  l'exploitant (public/api/console.php, lot 3, Task 2 ; les secrets masqués) ou sur le serveur (bin/plateforme.php).
 *  Depuis la Task 2, sousagents.plafond : le plafond des sous-agents d'un client en même temps (1 à 12,
 *  tr_sousagents_max). Le jeton SMSAPI d'un client reste au client (le secret de sa connexion smsapi, lot 4) : ses SMS. */
const TR_REGLAGES_PLATEFORME = ['anthropic.cle', 'anthropic.cle_admin', 'anthropic.espace', 'anthropic.solde', 'anthropic.solde_le', 'voix.elevenlabs_cle', 'modele.liste',
    'sms.plateforme_cle', 'sms.plateforme_expediteur', 'prix.voix_car', 'prix.ecoute_sec', 'prix.sms', 'sousagents.plafond'];

/** Celles des clés de la plateforme qui sont des secrets : chiffrées en base (tr1:), quoi que dise l'appelant
 *  (tr_plateforme_reglage_ecrire). Définies ici, avec TR_REGLAGES_PLATEFORME : une seule place pour les deux listes. */
const TR_REGLAGES_PLATEFORME_SECRETS = ['anthropic.cle', 'anthropic.cle_admin', 'voix.elevenlabs_cle', 'sms.plateforme_cle'];

function tr_masque(string $clair): string { return $clair !== '' ? '••••' . mb_substr($clair, -4) : ''; }

/** Un secret pour la page : la fin en clair, '' s'il est vide, « clé à ressaisir » s'il est là mais illisible (clé changée). */
function tr_masque_secret(string $val): string {
    $clair = tr_reglage_valeur($val, true);
    return $clair === '' && $val !== '' ? 'clé à ressaisir' : tr_masque($clair);
}

function tr_reglages_publics(): array {
    $out = TR_REGLAGES_DEFAUT;
    foreach (tr_tous('SELECT cle, val, secret FROM ai_tro_reglages WHERE client_id = ?', [tr_client()]) as $r) {
        if (in_array($r['cle'], TR_REGLAGES_INTERNES, true)) continue;
        $out[$r['cle']] = (int) $r['secret'] ? tr_masque_secret((string) $r['val']) : (string) $r['val'];
    }
    return $out;
}

// ---------------------------------------------------------------------------
//  Requêtes HTTP de la page
// ---------------------------------------------------------------------------
function tr_json($data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    // Une valeur mal encodée faisait rendre false à json_encode : un 200 vide, et la page affichait « hors ligne »
    // sans dire pourquoi (28/11/2026). Les caractères invalides sont remplacés ; si rien n'y fait, une vraie erreur 500.
    $j = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    if ($j === false) { http_response_code(500); $j = '{"erreur":"réponse illisible : ' . addslashes(json_last_error_msg()) . '"}'; }
    echo $j;
    exit;
}

function tr_erreur(string $message, int $code = 400): never { tr_json(['erreur' => $message], $code); }

/** Répond (JSON, 200) PUIS fait $apres, la connexion déjà rendue au visiteur : ce qui prend du temps (un appel à
 *  SMSAPI) ne se lit pas dans la durée de la réponse (la demande d'un code SMS : connu ou non, la même réponse, aussi
 *  vite). Un échec de $apres va au journal du serveur, sans secret. */
function tr_json_puis($data, callable $apres): never {
    $j = (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    ignore_user_abort(true);
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Content-Length: ' . strlen($j));
    header('Connection: close');
    while (ob_get_level() > 0) ob_end_clean();
    echo $j;
    flush();
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    try { $apres(); }
    catch (Throwable $e) { error_log('trooper après la réponse : ' . get_class($e) . ' : ' . tr_sans_secret($e->getMessage()) . ' @ ' . $e->getFile() . ':' . $e->getLine()); }
    exit;
}

/** Un cookie de la requête, en texte ; absent ou envoyé en tableau (nom[]=…), '' (A11, registre 157 : un tableau
 *  laissait « Array to string conversion » au journal du serveur). */
function tr_cookie_lu(string $nom): string {
    $v = $_COOKIE[$nom] ?? '';
    return is_string($v) ? $v : '';
}

/** La méthode de la requête, en capitales (registre 130 : « post » est un POST, partout ; sans méthode, GET). Seule
 *  cette fonction lit REQUEST_METHOD (tests/console.php le vérifie). */
function tr_methode(): string { return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')); }

/** Le corps JSON d'un POST. Un POST sans l'en-tête X-Trooper est refusé : un
 *  formulaire d'un autre site ne peut pas le poser sans permission (CORS).
 *  $ecrit : la page écrit à chaque appel (parler.php : une question, Claude, une photo) ; toute autre méthode que POST
 *  est refusée, 405 et Allow: POST (revue finale du lot 3, A1 : un GET avec le seul cookie créait une question). Sans
 *  $ecrit, une autre méthode rend la requête ($_GET) : la page la lit, sans rien écrire. */
function tr_entree(bool $ecrit = false): array {
    if (tr_methode() !== 'POST') {
        if (!$ecrit) return $_GET;
        header('Allow: POST');
        tr_erreur(tr_t('requête refusée'), 405);
    }
    if (($_SERVER['HTTP_X_TROOPER'] ?? '') !== '1') tr_erreur(tr_t('requête refusée'), 403);
    $b = json_decode((string) file_get_contents('php://input'), true);
    $b = is_array($b) ? $b : [];
    // L'accès support (lot 3, Task 2, src/exploitants.php) lit seulement : tout POST est refusé, sauf la déconnexion
    // (la page de connexion, la seule à poser TR_CONNEXION_SANS_CLIENT). _amorce.php refuse déjà les autres pages.
    if (tr_support() > 0 && !(defined('TR_CONNEXION_SANS_CLIENT') && ($b['op'] ?? '') === 'deconnexion')) tr_erreur(tr_t(TR_SUPPORT_REFUS), 403);
    return $b;
}

// ---------------------------------------------------------------------------
//  La connexion (lot 3 du socle) : un code SMS, puis la session personne + client (src/connexion_sms.php,
//  src/session.php). Ni porte d'Apache, ni mot de passe, ni repli « client unique » : sans session, c'est 401.
// ---------------------------------------------------------------------------

/** Une vraie connexion : une session valable (la personne et son client, src/session.php). Rien d'autre. */
function tr_vraie_connexion(): bool {
    return tr_session() !== null;
}

/**
 * Ce qu'une personne lit d'un échec rangé ou dit pour elle : la parole d'une question en erreur, l'erreur d'un
 * sous-agent, le résultat d'une action confirmée, l'événement erreur du flux de parler.php (revue finale du lot 2, I1 ;
 * la règle de tr_api). Un refus voulu garde son texte, écrit pour elle : InvalidArgumentException (une saisie, une
 * règle) et TrRefusApi (le refus d'une API, déjà mis en mots) ; $anthropic (là où Claude a pu répondre : une question,
 * un sous-agent) : les erreurs connues d'Anthropic en français (tr_erreur_lisible ; ailleurs, un « HTTP 401 » du cockpit
 * ne devient pas « la clé Anthropic »). Une panne de la base : « base de données indisponible ». Tout le reste (une
 * requête refusée par la garde, un bogue, un chemin du serveur) : « erreur du serveur », jamais son message ; ces deux
 * phrases dans la langue de la personne (tr_t, lot 3). Le détail
 * va au journal du serveur, sans secret, une fois par exception ; $ou dit d'où, la première fois (une panne relancée et
 * dite plus haut, la question ratée puis le flux de parler.php, n'y fait pas une seconde ligne).
 */
function tr_message_personne(Throwable $e, string $ou, bool $anthropic = false): string {
    static $dites = null;
    $dites ??= new WeakMap();
    if (!isset($dites[$e])) {
        $dites[$e] = true;
        error_log("trooper $ou : " . get_class($e) . ' : ' . tr_sans_secret($e->getMessage()) . ' @ ' . $e->getFile() . ':' . $e->getLine());
    }
    if ($e instanceof InvalidArgumentException || $e instanceof TrRefusApi) {
        $m = tr_sans_secret($e->getMessage());
        return $anthropic ? tr_erreur_lisible($m) : $m;
    }
    return $e instanceof PDOException ? tr_t('base de données indisponible') : tr_t('erreur du serveur');
}

/**
 * Une page de l'API : exceptions → JSON propre, jamais de trace (L2-R16). Les refus voulus gardent leur message, écrit
 * pour la personne : InvalidArgumentException (une saisie, une règle) et TrRefusApi (le refus d'une API, déjà mis en
 * mots). Tout le reste (une panne, un bogue, un message technique qui pourrait dire ce qu'il y a derrière) ne sort pas :
 * « base de données indisponible » (503) pour la base, « erreur du serveur » (500) sinon ; le détail va au journal
 * seulement, sans secret.
 */
function tr_api(callable $f): void {
    try { $f(); }
    catch (Throwable $e) {
        error_log('trooper: ' . get_class($e) . ' : ' . tr_sans_secret($e->getMessage()) . ' @ ' . $e->getFile() . ':' . $e->getLine());
        // un refus de forme (InvalidArgumentException) que la page n'a pas rattrapé : 422 et son message (A10)
        if ($e instanceof InvalidArgumentException) tr_erreur(tr_sans_secret($e->getMessage()), 422);
        // un client suspendu en cours de route (A6) : un refus, pas une panne de la base
        if ($e instanceof TrClientRefuse) tr_erreur(tr_t('client absent ou suspendu'), 403);
        if ($e instanceof TrRefusApi) tr_erreur(tr_t('erreur du serveur : %s', tr_sans_secret($e->getMessage())), 500);
        if ($e instanceof PDOException) tr_erreur(tr_t('base de données indisponible'), 503);
        tr_erreur(tr_t('erreur du serveur'), 500);
    }
}

/** Ce qui ressemble à une clé ne sort pas (messages d'erreur, journaux, outils). */
function tr_sans_secret(string $s): string {
    return (string) preg_replace([
        '/sk-ant-[A-Za-z0-9_\-]{8,}/', '/gh[pousr]_[A-Za-z0-9]{20,}/', '/github_pat_[A-Za-z0-9_]{20,}/',
        '/sk_(live|test)_[A-Za-z0-9]{10,}/', '/(?i)(bearer|token|password|passwd|secret|api[_-]?key)(["\'\s:=]+)[^\s"\'<>,;]{8,}/',
    ], ['sk-ant-[masqué]', 'gh_[masqué]', 'github_pat_[masqué]', 'sk_$1_[masqué]', '$1$2[masqué]'], $s);
}

/**
 * Signe de vie pendant les longues attentes (Claude qui réfléchit, un outil lent) : api/parler.php range dans
 * $GLOBALS['TR_SIGNE_DE_VIE'] une fonction qui écrit un commentaire SSE, toutes les 10 secondes au plus. Sans lui,
 * un relais (proxy, opérateur mobile) coupait le flux resté muet et le téléphone affichait « network error »
 * (28/11/2026). Ailleurs (worker, tests), rien.
 */
function tr_signe_de_vie(): void {
    static $dernier = 0;
    $f = $GLOBALS['TR_SIGNE_DE_VIE'] ?? null;
    if (!is_callable($f) || time() - $dernier < 10) return;
    $dernier = time();
    $f();
}
/** Les options curl qui appellent le signe de vie pendant le transfert (à ajouter à curl_setopt_array). */
function tr_curl_vivant(): array {
    // CURLOPT_XFERINFOFUNCTION n'existe qu'à partir de PHP 8.2 : le serveur du cockpit est plus ancien (28/11/2026,
    // « Undefined constant CURLOPT_XFERINFOFUNCTION »). CURLOPT_PROGRESSFUNCTION existe partout, même signature.
    $opt = defined('CURLOPT_XFERINFOFUNCTION') ? constant('CURLOPT_XFERINFOFUNCTION') : CURLOPT_PROGRESSFUNCTION;
    return [CURLOPT_NOPROGRESS => false, $opt => function () { tr_signe_de_vie(); return 0; }];
}

function tr_couper(string $s, int $max): string {
    return mb_strlen($s) <= $max ? $s : mb_substr($s, 0, $max) . "\n… [coupé : " . (mb_strlen($s) - $max) . ' caractères de plus]';
}
