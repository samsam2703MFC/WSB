<?php
// ============================================================================
//  Trooper — le client courant et la garde des requêtes (lot 2 du socle, 04/12/2026 ; spec 5.2 : « chaque lecture et
//  chaque écriture passent par le client de la session, un seul point d'accès dans le code »).
//
//  Le client (ai_tro_clients, une table de la plateforme) est l'unité d'isolement. Chaque point d'entrée fixe le sien,
//  et jamais « le client 1 » par défaut :
//    - une page de l'API : tr_client_de_la_requete (public/api/_amorce.php) — celui de la session (src/session.php),
//      sinon 401, qu'il y ait un client ou dix (lot 3 : plus de porte, plus de repli « client unique », L2-R29) ;
//    - un sous-agent : celui de sa mission (tr_worker_client, src/missions.php) ; une tâche de fond : le client donné, ou
//      pour « rapports » sans client (le cron) un processus par client actif, chacun le sien (tr_cron_rapports) ;
//    - un script de l'exploitant (bin/connexion.php) : --client=<slug>, sinon le seul client s'il est actif
//      (tr_client_cli) ;
//    - la console de l'exploitant (public/api/console.php, lot 3, Task 2) : AUCUN ; chacune de ses requêtes nomme le
//      client par son numéro (client_id = ?), sans le fixer.
//  La garde (tr_garde_client, appelée par tr_q) refuse une requête qui nomme une table d'un client sans client_id. Les
//  requêtes sans garde (tr_q_brut…, base.php) : la plateforme, le schéma, le passage d'une base, le client d'une mission
//  ou d'une session. Les réglages de la plateforme (TR_REGLAGES_PLATEFORME et TR_REGLAGES_PLATEFORME_SECRETS, base.php)
//  sont au client 0.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

/** Un client refusé : absent, la plateforme (0), ou pas actif. Seul ce refus se dit « client absent ou suspendu » ; une
 *  panne de la base reste une panne de la base (PDOException), jamais confondue avec lui. */
final class TrClientRefuse extends RuntimeException {
    public function __construct() { parent::__construct('client absent ou suspendu'); }
}

/** Ce que dit un appel payant (Claude, la voix, l'écoute, un SMS métier) d'un client suspendu pendant qu'il travaillait,
 *  et la mission que la suspension arrête (tr_budget_client_refus, tr_missions_arreter_client ; revue finale du lot 3,
 *  A4). */
const TR_CLIENT_SUSPENDU = 'Votre compte Trooper est suspendu. Votre contact Trooper peut le réactiver.';

/** TR_CLIENT_SUSPENDU dans la langue par défaut du client $c : ce qu'une mission arrêtée par la suspension garde (elle
 *  se lit dans Questions), écrit sans personne connectée (la console, un worker). */
function tr_client_suspendu_texte(int $c): string {
    $l = (string) tr_val('SELECT langue_defaut FROM ai_tro_clients WHERE id = ?', [$c]);
    return tr_dans_langue(isset(TR_LANGUES[$l]) ? $l : 'fr', fn() => tr_t(TR_CLIENT_SUSPENDU));
}

/** La ligne du client courant (ai_tro_clients) : posée par tr_client_poser, null tant qu'aucun client n'est fixé. Un
 *  `static` plutôt qu'une globale : seul tr_client_fixer (ce fichier, par tr_client_poser) la pose ($poser) ; ailleurs,
 *  on la lit seulement (tr_client, tr_client_ligne). tests/garde_client.php vérifie qu'aucun autre fichier ne l'appelle
 *  pour la poser. Un processus ne sert qu'un client : le cron en donne un à chacun (tr_cron_rapports, src/missions.php). */
function tr_client_etat(?array $ligne = null, bool $poser = false): ?array {
    static $c = null;
    if ($poser) $c = $ligne;
    return $c;
}

/** Un champ refusé par « Nouveau client » (la console, lot 3, Task 2) : 400, le champ nommé (nom, slug, langue_defaut,
 *  societes, dirigeant.nom, dirigeant.telephone, dirigeant.email, budget_mois_eur). */
final class TrChampRefuse extends InvalidArgumentException {
    public function __construct(public readonly string $champ, string $message) { parent::__construct($message, 400); }
}

/** Les genres d'une société d'un client. */
const TR_GENRES_SOCIETE = ['reseau', 'erp', 'autre'];

/** Le client courant. LogicException('aucun client') s'il n'est pas fixé : jamais de client par défaut. */
function tr_client(): int {
    $c = tr_client_etat();
    if ($c === null) throw new LogicException('aucun client');
    return (int) $c['id'];
}

/** Un client est-il fixé ? Seule la page de connexion (public/api/connexion.php) tourne sans (L2-R18). */
function tr_client_fixe(): bool { return tr_client_etat() !== null; }

/** Fixe le client courant, avec son fuseau. Seul un client actif est admis (comme tr_clients_actifs) : absent, 0 (la
 *  plateforme), suspendu ou tout autre statut → TrClientRefuse. Une panne de la base passe telle quelle (PDOException).
 *  Son fuseau (lot 2, tâche 7) : son réglage fuseau (un nom IANA), lu ici avec sa ligne et gardé avec elle. */
function tr_client_fixer(int $id): void {
    $c = $id > 0 ? tr_un_brut('SELECT * FROM ai_tro_clients WHERE id = ?', [$id]) : null;
    if ($c === null || (string) $c['statut'] !== 'actif') throw new TrClientRefuse();
    $c['fuseau'] = (string) tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'fuseau'", [$id]);
    tr_client_poser($c);
}

/** Pose le client courant (null : aucun) et son heure : « aujourd'hui », les dates et les heures des rapports et des
 *  contrôles sont celles de son fuseau ; sans fuseau valable, celui du serveur (tr_fuseau_defaut, base.php). */
function tr_client_poser(?array $c): void {
    tr_client_etat($c, true);
    $f = (string) ($c['fuseau'] ?? '');
    date_default_timezone_set(tr_fuseau_valable($f) ? $f : tr_fuseau_defaut());
}

/** Le fuseau d'un client (lot 3, Task 3 : le mois de sa consommation, src/conso.php, même quand il n'est pas fixé) :
 *  celui que tr_client_fixer lui pose, son réglage fuseau s'il est valable, sinon celui de la plateforme. */
function tr_client_fuseau(int $id): string {
    $f = (string) tr_val_brut("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'fuseau'", [$id]);
    return tr_fuseau_valable($f) ? $f : tr_fuseau_defaut();
}

/** La ligne du client courant (ai_tro_clients), telle qu'elle était quand il a été fixé (et son fuseau). */
function tr_client_ligne(): array {
    tr_client();
    return (array) tr_client_etat();
}

/** Le nom du client courant (ai_tro_clients.nom) : celui de l'entreprise, pour les consignes de Troop et la page. */
function tr_client_nom(): string { return (string) tr_client_ligne()['nom']; }

/** Un texte du code qui nomme l'entreprise : {entreprise} devient le nom du client courant (le code n'en nomme aucune). */
function tr_nommer(string $t): string { return str_replace('{entreprise}', tr_client_nom(), $t); }

/** Les clients actifs (leurs numéros, dans l'ordre) : pour le cron et les scripts. */
function tr_clients_actifs(): array {
    return array_map('intval', array_column(tr_tous_brut("SELECT id FROM ai_tro_clients WHERE statut = 'actif' ORDER BY id"), 'id'));
}

/**
 * Le repli d'un script de l'exploitant sans --client (tr_client_cli), et de lui seul : le SEUL client de ai_tro_clients,
 * quels que soient les statuts, s'il est actif ; sinon null. Dès qu'un deuxième client existe, suspendu compris, plus
 * aucun repli (revue finale du lot 2, C1). Jamais côté web depuis le lot 3 (L2-R29) : une page sans session répond
 * 401. Lu sans garde : la table de la plateforme.
 */
function tr_client_seul(): ?int {
    $l = tr_tous_brut('SELECT id, statut FROM ai_tro_clients ORDER BY id LIMIT 2');
    return count($l) === 1 && (string) $l[0]['statut'] === 'actif' ? (int) $l[0]['id'] : null;
}

/**
 * Crée un client (actif) depuis le serveur (bin/plateforme.php client-creer, les tests) : son dirigeant (une personne
 * « Dirigeant », profil pdg, au téléphone donné) et son caractère de départ, en une transaction (tr_client_inserer).
 * Ne le fixe pas. Rend son numéro. Le téléphone est TOUJOURS exigé (lot 3) : le dirigeant entre par un code SMS à ce
 * numéro, il n'y a pas d'autre porte. Sans société, en français, sans budget du mois (0) : la console les règle
 * (« Nouveau client » : tr_client_nouveau). InvalidArgumentException : un nom vide, un slug illisible (tr_slug_valable,
 * la règle de la console) ou déjà pris, un téléphone absent ou illisible.
 */
function tr_client_creer(string $nom, string $slug, string $telephone): int {
    $nom = trim($nom);
    if ($nom === '' || mb_strlen($nom) > 120) throw new InvalidArgumentException(tr_t('nom du client : 1 à 120 caractères'));
    if (!tr_slug_valable($slug)) throw new InvalidArgumentException(tr_t('slug « %s » illisible : 2 à 40 caractères, a-z et 0-9, un tiret seulement entre deux', $slug));
    $tel = tr_telephone_normal($telephone);
    if (trim($telephone) === '') throw new InvalidArgumentException(tr_t('le téléphone du dirigeant est obligatoire : son numéro de portable, celui du code de connexion (+32…)'));
    if ($tel === '') throw new InvalidArgumentException(tr_t('téléphone du dirigeant illisible : son numéro de portable (+32…)'));
    if (tr_val_brut('SELECT id FROM ai_tro_clients WHERE slug = ?', [$slug]) !== null) throw new InvalidArgumentException(tr_t('slug « %s » déjà pris', $slug));
    return tr_client_inserer(['nom' => $nom, 'slug' => $slug, 'langue_defaut' => 'fr', 'budget_mois_eur' => '0', 'societes' => [],
        'dirigeant' => ['nom' => 'Dirigeant', 'telephone' => $tel, 'email' => '', 'note' => 'le dirigeant du client (lot 2)']]);
}

/**
 * « Nouveau client » (la console de l'exploitant, lot 3, Task 2 ; spec des assistants 5.2) : vérifie tout ce que les
 * cinq écrans vérifient, puis crée en une transaction (tr_client_inserer) le client, ses sociétés, son dirigeant
 * (profil pdg, son numéro aussi dans acces.pdg, son courriel) et son caractère de départ. Rien n'est écrit si un champ
 * est refusé : TrChampRefuse (400, le champ nommé). $in : nom, slug (tr_slug_valable), langue_defaut (TR_LANGUES),
 * budget_mois_eur (> 0), societes [{nom, genre}] (au moins une ; genre : reseau, erp, autre), dirigeant {nom,
 * telephone (avec son indicatif, ou un 0 belge), email (facultatif)}. Rend le numéro du client ; ne le fixe pas.
 */
function tr_client_nouveau(array $in): int {
    $texte = static fn($v): string => is_scalar($v) ? trim((string) $v) : '';
    $nom = $texte($in['nom'] ?? '');
    if ($nom === '' || mb_strlen($nom) > 120) throw new TrChampRefuse('nom', tr_t('Le nom du client : 1 à 120 caractères.'));
    $slug = $texte($in['slug'] ?? '');
    if (!tr_slug_valable($slug)) throw new TrChampRefuse('slug', tr_t('Identifiant court : 2 à 40 minuscules et chiffres, un tiret seulement entre deux.'));
    $langue = $texte($in['langue_defaut'] ?? '');
    if (!isset(TR_LANGUES[$langue])) throw new TrChampRefuse('langue_defaut', tr_t('Langue par défaut : Français, Polski, English ou Nederlands.'));
    $societes = [];
    foreach (is_array($in['societes'] ?? null) ? $in['societes'] : [] as $so) {
        $n = $texte(is_array($so) ? ($so['nom'] ?? '') : '');
        $g = $texte(is_array($so) ? ($so['genre'] ?? '') : '');
        if ($n === '' || mb_strlen($n) > 120) throw new TrChampRefuse('societes', tr_t('Chaque société a un nom (120 caractères au plus).'));
        if (!in_array($g, TR_GENRES_SOCIETE, true)) throw new TrChampRefuse('societes', tr_t('Le genre d\'une société : réseau, ERP ou autre.'));
        $societes[] = ['nom' => $n, 'genre' => $g];
    }
    if (!$societes) throw new TrChampRefuse('societes', tr_t('Au moins une société.'));
    if (count($societes) > 30) throw new TrChampRefuse('societes', tr_t('30 sociétés au plus.'));
    $d = is_array($in['dirigeant'] ?? null) ? $in['dirigeant'] : [];
    $dNom = $texte($d['nom'] ?? '');
    if ($dNom === '' || mb_strlen($dNom) > 120) throw new TrChampRefuse('dirigeant.nom', tr_t('Le nom du dirigeant : 1 à 120 caractères.'));
    $saisi = $texte($d['telephone'] ?? '');
    $tel = tr_telephone_normal($saisi);
    if ($saisi === '') throw new TrChampRefuse('dirigeant.telephone', tr_t('Le téléphone du dirigeant est obligatoire : il entre par un code SMS.'));
    if ($tel === '') throw new TrChampRefuse('dirigeant.telephone', tr_tel_sans_indicatif($saisi) ? tr_t(TR_TEL_SANS_INDICATIF) : tr_t('Le téléphone du dirigeant est illisible.'));
    $email = tr_email_valider($d['email'] ?? '');
    if ($email === null) throw new TrChampRefuse('dirigeant.email', tr_t('Le courriel est illisible (il est facultatif).'));
    $budget = tr_budget_mois_valider($in['budget_mois_eur'] ?? '');
    if ($budget === null) throw new TrChampRefuse('budget_mois_eur', tr_t('Le budget du mois : un montant en euros, plus de 0.'));
    if (tr_val_brut('SELECT id FROM ai_tro_clients WHERE slug = ?', [$slug]) !== null) throw new TrChampRefuse('slug', tr_t('Cet identifiant court est déjà pris.'));
    return tr_client_inserer(['nom' => $nom, 'slug' => $slug, 'langue_defaut' => $langue, 'budget_mois_eur' => $budget, 'societes' => $societes,
        'dirigeant' => ['nom' => $dNom, 'telephone' => $tel, 'email' => $email, 'note' => '']]);
}

/** Un identifiant court (slug), une seule règle partout (la console, tr_client_creer, bin/plateforme.php ; A5) : 2 à 40
 *  minuscules et chiffres, un tiret seulement entre deux (ni « -- », ni « -a » : « --client=-a » se lirait mal en ligne
 *  de commande). La même dans console.js (slugValable). */
function tr_slug_valable(string $slug): bool {
    return strlen($slug) >= 2 && strlen($slug) <= 40 && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) === 1;
}

/** Un slug est-il libre ? (lisible et pas encore pris ; la console, pendant l'écran 1) */
function tr_slug_libre(string $slug): bool {
    return tr_slug_valable($slug) && tr_val_brut('SELECT id FROM ai_tro_clients WHERE slug = ?', [$slug]) === null;
}

/** Un courriel : '' (vide, il est facultatif) ou une adresse (FILTER_VALIDATE_EMAIL, 190 caractères au plus) ; null s'il
 *  est illisible. */
function tr_email_valider(mixed $v): ?string {
    if (!is_scalar($v)) return null;
    $e = trim((string) $v);
    if ($e === '') return '';
    return mb_strlen($e) <= 190 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false ? $e : null;
}

/** Un budget du mois saisi (« 80 », « 2,5 ») : la chaîne rangée (« 2.5 ») s'il est un montant en euros de plus de 0
 *  (2 décimales, un million au plus), sinon null. */
function tr_budget_mois_valider(mixed $v): ?string {
    if (!is_scalar($v)) return null;
    $b = str_replace([',', ' ', '€'], ['.', '', ''], trim((string) $v));
    if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/D', $b) || (float) $b <= 0 || (float) $b > 1000000) return null;
    return $b;
}

/**
 * Écrit un client déjà vérifié, en une transaction : sa ligne, son dirigeant (tr_schema_dirigeant : profil pdg, son nom,
 * son numéro, son courriel), son numéro dans acces.pdg, ses sociétés, son caractère de départ (tr_caractere_graine). Une
 * écriture qui échoue annule tout (rien n'est écrit) et passe telle quelle. Sans garde pour les lignes du client : le
 * client n'est pas fixé (chaque requête nomme client_id). Rend son numéro.
 */
function tr_client_inserer(array $c): int {
    $pdo = tr_pdo();
    $pdo->beginTransaction();
    try {
        $id = tr_inserer_brut('ai_tro_clients', ['nom' => $c['nom'], 'slug' => $c['slug'], 'statut' => 'actif', 'langue_defaut' => $c['langue_defaut'],
            'budget_mois_eur' => $c['budget_mois_eur'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
        $d = $c['dirigeant'];
        tr_schema_dirigeant($pdo, $id, $d['telephone'], $d['nom'], $d['email'] ?? '', $d['note'] ?? '');
        tr_q_brut("INSERT INTO ai_tro_reglages (client_id, cle, val, secret, maj) VALUES (?, 'acces.pdg', ?, 0, ?)", [$id, $d['telephone'], tr_maintenant()]);
        foreach ($c['societes'] as $so)
            tr_q('INSERT INTO ai_tro_societes (client_id, nom, genre, cree) VALUES (?, ?, ?, ?)', [$id, $so['nom'], $so['genre'], tr_maintenant()]);
        tr_caractere_graine($pdo, $id);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $id;
}

/**
 * Le client d'une requête web (public/api/_amorce.php, avant toute autre requête) : celui de la session du cookie
 * (tr_session, src/session.php, qui le fixe). Sans session valable : 401 « connexion exigée » (la page montre la
 * connexion), qu'il y ait un client ou dix (lot 3 : plus de porte ni de repli, L2-R29). La session d'un client
 * suspendu : 403, jamais un autre client à sa place. Une panne de la base remonte (public/api/_amorce.php : 503).
 * $sansClient (la page de connexion seule, TR_CONNEXION_SANS_CLIENT, L2-R18) : sans session, aucun client n'est fixé
 * au lieu du 401 ; la connexion le fixe quand la personne a choisi son compte. Le cookie d'un client suspendu, sur la
 * page de connexion seulement, compte pour rien (le cookie resté ne doit pas fermer la page qui permet d'en sortir).
 */
function tr_client_de_la_requete(bool $sansClient = false): void {
    try { if (tr_session() !== null) return; }
    catch (TrClientRefuse $e) { if (!$sansClient) tr_erreur(tr_t('client absent ou suspendu'), 403); return; }
    if (!$sansClient) tr_json(['erreur' => tr_t('connexion exigée'), 'connexion' => true], 401);
}

/** Sépare --client=<slug> des arguments d'un script de l'exploitant : [les arguments sans lui, le slug ou null]. */
function tr_client_argument(array $args): array {
    $slug = null; $reste = [];
    foreach ($args as $a) {
        if (is_string($a) && str_starts_with($a, '--client=')) $slug = substr($a, 9);
        else $reste[] = $a;
    }
    return [$reste, $slug];
}

/** Fixe le client d'un script de l'exploitant : le slug donné, sinon le seul client de la plateforme s'il est actif
 *  (tr_client_seul) ; sinon un refus clair (InvalidArgumentException) : plusieurs clients, suspendus compris,
 *  « précisez --client=<slug> » ; un seul, pas actif ; aucun. */
function tr_client_cli(?string $slug): void {
    if ($slug !== null) {
        $id = (int) tr_val_brut('SELECT id FROM ai_tro_clients WHERE slug = ?', [$slug]);
        if (!$id) throw new InvalidArgumentException("client inconnu : « $slug » (la liste : php bin/plateforme.php clients)");
        // tout statut autre qu'actif (suspendu, en pause…) : le même refus que partout ailleurs
        try { tr_client_fixer($id); } catch (TrClientRefuse $e) { throw new InvalidArgumentException("client « $slug » : " . $e->getMessage()); }
        return;
    }
    $seul = tr_client_seul();
    if ($seul !== null) { tr_client_fixer($seul); return; }
    $n = (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients');
    throw new InvalidArgumentException(match (true) {
        $n > 1 => 'plusieurs clients : précisez --client=<slug> (la liste : php bin/plateforme.php clients)',
        $n === 1 => "le seul client n'est pas actif : client absent ou suspendu (la liste : php bin/plateforme.php clients)",
        default => 'aucun client : php bin/plateforme.php client-creer <nom> <slug> <telephone>',
    });
}

/** Des lignes datées (« <date> · <ligne> ») au bout du journal $journal (un nom de fichier) du client $c :
 *  <donnees>/clients/<c>/journaux/<journal>. Le client est celui que NOMME son numéro, jamais le client courant : le
 *  journal d'un client en panne, même refusé par tr_client_fixer dans son processus ou tué par le cron, jamais celui
 *  d'un autre (décision P1 ; tr_cron_fin, src/missions.php). Un journal qui ne s'écrit pas ne fait pas échouer
 *  l'appelant. */
function tr_journal_client(int $c, string $journal, array $lignes): void {
    $d = date('Y-m-d H:i:s');
    $t = implode('', array_map(fn(string $l): string => "$d · $l\n", $lignes));
    @file_put_contents(tr_donnees_dossier('clients/' . $c, 'journaux') . '/' . basename($journal), $t, FILE_APPEND | LOCK_EX);
}

/** Ce qu'un script dit d'une panne, en une ligne et sans trace : un client refusé, son refus ; une panne de la base,
 *  « base de données indisponible » (son texte, sans secret, au journal du serveur : error_log, la sortie d'erreur ; celle
 *  du processus d'un client du cron va dans SON journal, tr_cron_fin) ; sinon « échec : » et le message, sans secret.
 *  $ou : d'où vient la panne, pour le journal. */
function tr_panne_cli(Throwable $e, string $ou): string {
    if ($e instanceof TrClientRefuse) return $e->getMessage();
    if ($e instanceof PDOException) {
        error_log("trooper $ou : PDOException : " . tr_sans_secret($e->getMessage()));
        return 'base de données indisponible';
    }
    return 'échec : ' . tr_sans_secret($e->getMessage());
}

/** Annule la transaction restée ouverte, s'il y en a une, et dit ce qu'elle a fait : null (aucune transaction),
 *  « annulée », ou, si l'annulation elle-même échoue (la connexion perdue, ou une transaction que la base n'a plus),
 *  « annulation impossible, connexion rouverte » : la connexion est abandonnée et rouverte, le travail suivant (un autre
 *  client, une autre mission) ne travaille jamais dans la transaction d'un autre ; « annulation impossible, base de
 *  données indisponible » si elle ne se rouvre pas. $ou : d'où, pour le journal du serveur (« worker #7 », « tâche
 *  rapports, client 1 »). */
function tr_transaction_annuler(string $ou): ?string {
    try {
        if (!tr_pdo()->inTransaction()) return null;
    } catch (Throwable $e) { return null; }   // pas de connexion : pas de transaction
    try { tr_pdo()->rollBack(); return 'annulée'; }
    catch (Throwable $e) {
        error_log("trooper $ou : annulation impossible (" . tr_sans_secret($e->getMessage()) . '), connexion rouverte');
        try { tr_pdo(true); }
        catch (Throwable $e2) {
            error_log("trooper $ou : connexion non rouverte (base de données indisponible)");
            return 'annulation impossible, base de données indisponible';
        }
        return 'annulation impossible, connexion rouverte';
    }
}

// ---------------------------------------------------------------------------
//  La garde des requêtes
// ---------------------------------------------------------------------------
/** strict (défaut, en ligne, et la suite de tests) : une requête sans client est refusée. journal : elle passe et
 *  s'écrit dans garde.log ; un outil de diagnostic à la main seulement, jamais posé en ligne. */
function tr_garde_mode(): string { return getenv('TROOPER_GARDE_CLIENT') === 'journal' ? 'journal' : 'strict'; }

/** Une page servie en garde journal le dit au journal du serveur, une ligne par requête (revue finale du lot 2, M6) :
 *  posé par erreur en ligne, le diagnostic se voit. Rien d'autre ne change ; rien en strict ni en ligne de commande. */
function tr_garde_annoncer(): void {
    static $dit = false;
    if ($dit || PHP_SAPI === 'cli' || tr_garde_mode() !== 'journal') return;
    $dit = true;
    error_log('trooper garde : TROOPER_GARDE_CLIENT=journal, la garde du client est en mode diagnostic (une requête qui oublie '
        . 'son client passe et s\'écrit dans garde.log) ; jamais en ligne');
}

/** Une requête qui nomme une table d'un client (TR_TABLES_CLIENT ; les tables de la plateforme n'en sont pas) sans
 *  contenir client_id : LogicException en strict, une ligne de garde.log en journal. Une table ai_tro_ que la garde ne
 *  connaît pas (ni d'un client, ni de la plateforme) est refusée dans les deux modes : une table nouvelle se range
 *  d'abord dans TR_TABLES_CLIENT ou TR_TABLES_PLATEFORME (schema.php). Une table hors garde (TR_TABLES_HORS_GARDE :
 *  ai_tro_conso, lue et écrite par src/conso.php seulement, ai_tro_journal_support par src/exploitants.php seulement,
 *  par la famille *_brut) est refusée aussi, dans les deux modes. */
function tr_garde_client(string $sql): void {
    // le nom entier (chiffres compris), en capitales comme en minuscules (SQLite ne les distingue pas)
    if (!preg_match_all('/\bai_tro_[a-z0-9_]+\b/i', $sql, $m)) return;
    $tables = array_map('strtolower', $m[0]);
    $inconnues = array_diff($tables, TR_TABLES_CLIENT, TR_TABLES_PLATEFORME);
    if ($inconnues) throw new LogicException('table inconnue de la garde : ' . implode(', ', array_unique($inconnues)));
    if ($hors = array_intersect($tables, TR_TABLES_HORS_GARDE)) throw new LogicException('table hors garde (son fichier seulement, par tr_q_brut) : ' . implode(', ', array_unique($hors)));
    if (str_contains($sql, 'client_id') || !array_intersect($tables, TR_TABLES_CLIENT)) return;
    if (tr_garde_mode() === 'journal') { tr_garde_journal($sql); return; }
    throw new LogicException('requête sans client : ' . tr_couper($sql, 200));
}

/** garde.log : la date, le fichier et la ligne d'où vient la requête (hors base.php et client.php), la requête (sans
 *  ses paramètres). Une fois par requête et par processus. Dans les données de la plateforme
 *  (<donnees>/plateforme/garde.log) : la requête fautive n'a justement pas de client. */
function tr_garde_journal(string $sql): void {
    static $vus = [];
    $origine = '?';
    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $f) {
        $fichier = (string) ($f['file'] ?? '');
        if ($fichier === '' || $fichier === __FILE__ || $fichier === __DIR__ . '/base.php') continue;
        $origine = str_replace(dirname(__DIR__) . '/', '', $fichier) . ':' . (int) ($f['line'] ?? 0);
        break;
    }
    $requete = trim((string) preg_replace('/\s+/', ' ', $sql));
    if (isset($vus[$origine . '|' . $requete])) return;
    $vus[$origine . '|' . $requete] = true;
    @file_put_contents(tr_donnees_plateforme() . '/garde.log', date('Y-m-d H:i:s') . ' · ' . $origine . ' · ' . tr_sans_secret(mb_substr($requete, 0, 500)) . "\n", FILE_APPEND | LOCK_EX);
}

// ---------------------------------------------------------------------------
//  Les réglages de la plateforme (client 0) : les clés et le crédit d'Anthropic, la clé d'ElevenLabs, la liste des
//  modèles. Un client ne les écrit pas (tr_reglage_ecrire les refuse) ; l'exploitant les pose dans sa console
//  (public/api/console.php, lot 3, Task 2), ou sur le serveur (bin/plateforme.php ecrire <cle>).
// ---------------------------------------------------------------------------
function tr_plateforme_reglage(string $cle, ?string $defaut = null): ?string { return tr_reglage_de(0, $cle, $defaut); }

/** Écrit une clé de la plateforme (TR_REGLAGES_PLATEFORME seulement) ; ses secrets sont chiffrés quoi qu'il arrive. */
function tr_plateforme_reglage_ecrire(string $cle, ?string $val, bool $secret = false): void {
    // le nom n'est pas répété : une valeur collée à sa place ne doit ressortir ni à l'écran ni dans un journal
    if (!in_array($cle, TR_REGLAGES_PLATEFORME, true)) throw new InvalidArgumentException('clé inconnue de la plateforme');
    tr_reglage_ecrire_de(0, $cle, $val, $secret || in_array($cle, TR_REGLAGES_PLATEFORME_SECRETS, true));
}

/** Une clé de la plateforme saisie par l'exploitant (la console, ou bin/plateforme.php ecrire) : vérifiée comme la roue le faisait.
 *  Le solde (en dollars, « 123,45 » admis) est daté de maintenant ; la date du solde et la liste des modèles sont
 *  écrites par Trooper lui-même. */
function tr_plateforme_cle_saisir(string $cle, string $val): void {
    // le nom n'est pas répété : une valeur collée à sa place ne doit pas ressortir à l'écran
    if (!in_array($cle, TR_REGLAGES_PLATEFORME, true)) throw new InvalidArgumentException(tr_t('clé inconnue : ce n\'est pas une clé de la plateforme (%s)', implode(', ', TR_REGLAGES_PLATEFORME)));
    if (in_array($cle, ['anthropic.solde_le', 'modele.liste'], true)) throw new InvalidArgumentException(tr_t('« %s » est écrite par Trooper lui-même', $cle));
    $v = trim($val);
    if ($v === '') throw new InvalidArgumentException(tr_t('valeur vide : rien n\'est changé'));
    if ($cle === 'anthropic.solde') {
        $v = str_replace([',', ' ', '$'], ['.', '', ''], $v);
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $v)) throw new InvalidArgumentException(tr_t('montant en dollars attendu, par exemple 123.45'));
        tr_plateforme_reglage_ecrire('anthropic.solde', $v);
        tr_plateforme_reglage_ecrire('anthropic.solde_le', tr_maintenant());
        return;
    }
    if (str_starts_with($cle, 'prix.')) {   // un prix de la consommation (src/conso.php), en euros : « 0,00003 » admis
        $v = str_replace([',', ' ', '€'], ['.', '', ''], $v);
        if (tr_eur_unites($v) === null) throw new InvalidArgumentException(tr_t('prix en euros attendu, positif ou nul, par exemple 0.00003 (8 décimales au plus comptent)'));
        tr_plateforme_reglage_ecrire($cle, $v);
        return;
    }
    if ($cle === 'anthropic.cle_admin' && !str_starts_with($v, 'sk-ant-admin')) throw new InvalidArgumentException(tr_t('une clé admin commence par sk-ant-admin (Console → Settings → Admin keys)'));
    // Le plafond des sous-agents d'un client en même temps (lot 3, Task 2) : le sousagents.max d'un client est borné par
    // lui (tr_sousagents_max, src/missions.php).
    if ($cle === 'sousagents.plafond' && !preg_match('/^([1-9]|1[0-2])$/D', $v)) throw new InvalidArgumentException(tr_t('plafond des sous-agents : un nombre de 1 à 12'));
    if ($cle === 'sms.plateforme_expediteur' && !preg_match('/^[A-Za-z0-9 .\-]{1,11}$/D', $v)) throw new InvalidArgumentException(tr_t('expéditeur des SMS : 11 lettres ou chiffres au plus, le nom validé chez SMSAPI'));
    tr_plateforme_reglage_ecrire($cle, $v);
}

// ---------------------------------------------------------------------------
//  Les réglages d'un client : la roue (public/api/reglages.php) et l'exploitant (bin/plateforme.php client-reglage) les
//  posent par la même fonction, avec les mêmes vérifications (revue finale du lot 2, item 8, L2-R25).
// ---------------------------------------------------------------------------
/** Les réglages simples de la roue et leur forme. */
const TR_REGLABLES = ['modele.auto' => '/^[01]$/', 'modele.choisi' => '/^claude-[a-z0-9-]+$/', 'sousagents.max' => '/^([1-9]|1[0-2])$/', 'web' => '/^[01]$/',
    'voix.nom' => '/^.{0,120}$/u', 'voix.hauteur' => '/^[0-2](\.\d+)?$/', 'voix.vitesse' => '/^[0-2](\.\d+)?$/', 'voix.bips' => '/^[01](\.\d+)?$/',
    'voix.robot' => '/^[01](\.\d+)?$/', 'voix.moteur' => '/^(elevenlabs|navigateur)$/',
    'voix.elevenlabs_voix' => '/^[A-Za-z0-9]{8,40}$/', 'voix.elevenlabs_modele' => '/^[a-z0-9_]{3,60}$/', 'mains_libres' => '/^[01]$/',
    'effort.auto' => '/^[01]$/', 'budget.jour' => '/^\d{1,4}(\.\d{1,2})?$/', 'budget.audit' => '/^\d{1,4}(\.\d{1,2})?$/', 'effort' => '/^(low|medium|high|xhigh|max)$/', 'ecoute.moteur' => '/^(scribe|navigateur)$/', 'ecoute.mots' => '/^[^<>]{0,3000}$/u',
    'langue' => '/^[a-z]{2}-[A-Z]{2}$/'];

/** Ce que la roue pose dans la connexion smsapi du client (lot 4) : la clé de la roue => celle de la config. */
const TR_REGLAGES_SMSAPI = ['sms.expediteur' => 'expediteur', 'sms.pays' => 'pays'];

/** Les réglages qui attendent une valeur simple (un texte, un nombre) : tous ceux de la roue, hors la maison du client
 *  (des listes JSON, src/maison.php), les dépôts connus (une liste) et les ordres sans valeur (ecoute.relire,
 *  github.vider). */
function tr_reglage_simple(string $cle): bool {
    return isset(TR_REGLABLES[$cle]) || isset(TR_REGLAGES_SMSAPI[$cle]) || in_array($cle, ['fuseau', 'sms.smsapi_cle', 'github.jeton'], true) || preg_match('/^api\.\d+\.cle$/', $cle) === 1;
}

/** Les secrets d'un client parmi ce que tr_reglage_client_poser écrit : chiffrés (tr1:), jamais répétés. */
function tr_reglage_client_secret(string $cle): bool {
    return in_array($cle, ['sms.smsapi_cle', 'github.jeton'], true) || preg_match('/^api\.\d+\.cle$/', $cle) === 1;
}

/** Pose un réglage du CLIENT COURANT après l'avoir vérifié : une clé de la plateforme est refusée (code 403), une forme
 *  fausse aussi (400 ; la maison par tr_maison_valider, le fuseau en IANA), une API inconnue (404), un réglage inconnu
 *  (400, sans répéter son nom) ; rien n'est alors écrit. Une valeur vide efface. $serveur : l'exploitant, sur le serveur ;
 *  lui seul pose erp.url (tr_connexion_url : elle reçoit les mots de passe, jamais par la page). Les refus sont des
 *  InvalidArgumentException, leur code est le code HTTP de la page ; aucun ne contient la valeur d'un secret.
 *  Depuis le lot 4, le jeton SMSAPI, l'expéditeur et le pays vont dans la connexion smsapi du client, les jetons GitHub
 *  et les dépôts connus dans sa connexion github (tr_connexion_poser : créée si elle manque) ; la roue les montre
 *  comme avant. */
function tr_reglage_client_poser(string $cle, mixed $val, bool $serveur = false): void {
    if (in_array($cle, TR_REGLAGES_PLATEFORME, true))   // la clé Anthropic, la clé admin, le solde, la clé ElevenLabs…
        throw new InvalidArgumentException(tr_t('clé de la plateforme : elle se pose dans la console de l\'exploitant'), 403);
    if ($val !== null && !is_scalar($val) && (tr_reglage_simple($cle) || $serveur))   // une liste ou un objet : refusé, pas lu « Array » ni effacé
        throw new InvalidArgumentException(tr_t('%s : une valeur simple est attendue (un texte ou un nombre), pas une liste ni un objet', $cle));
    if ($cle === 'sms.smsapi_cle') {             // le jeton SMSAPI (OAuth, permission « sms ») : le secret de la connexion smsapi
        $v = trim((string) $val);
        tr_connexion_poser('smsapi', [], $v === '' ? '' : tr_connexion_secret('smsapi', $v));
    } elseif (isset(TR_REGLAGES_SMSAPI[$cle])) {   // l'expéditeur, le pays : la config de la connexion smsapi
        $k = TR_REGLAGES_SMSAPI[$cle];
        try { $v = tr_connexion_config_valeur('smsapi', $k, (string) $val); }
        catch (InvalidArgumentException $e) { throw new InvalidArgumentException(tr_t('valeur invalide pour %s', $cle)); }
        tr_connexion_poser('smsapi', [$k => $v]);
    } elseif ($cle === 'depots.connus') {        // les dépôts connus : la config « depots » de la connexion github
        tr_connexion_poser('github', ['depots' => tr_depots_valider($val)]);
    } elseif (isset(TR_REGLAGES_MAISON[$cle])) {   // la maison du client : sa forme vérifiée, puis rangée normalisée
        tr_reglage_ecrire($cle, tr_maison_valider($cle, $val));
    } elseif ($cle === 'fuseau') {               // le fuseau du client : « aujourd'hui », les heures des rapports et des contrôles
        $v = trim((string) $val);
        if ($v !== '' && !tr_fuseau_valable($v)) throw new InvalidArgumentException(tr_t('fuseau : un nom IANA est attendu (America/Montreal, Asia/Tokyo, UTC…)'));
        tr_reglage_ecrire('fuseau', $v === '' ? null : $v);
    } elseif ($cle === 'erp.url' && $serveur) {  // l'adresse de l'API de l'ERP du client (comme bin/connexion.php erp)
        $v = trim((string) $val);
        if ($v !== '') { $v = tr_connexion_url($v, "l'adresse de l'ERP"); tr_connexion_url_publique($v, "l'adresse de l'ERP"); }
        tr_reglage_ecrire('erp.url', $v === '' ? null : $v);
    } elseif ($cle === 'github.jeton') {          // ajoute un jeton (un par compte GitHub) aux jetons de la connexion github
        $v = trim((string) $val);
        if ($v === '' || str_contains($v, ',')) throw new InvalidArgumentException(tr_t('jeton GitHub invalide (ghp_… ou github_pat_…)'));
        $v = tr_connexion_secret('github', $v);
        $j = tr_jetons_github();
        if (!in_array($v, $j, true)) $j[] = $v;
        tr_connexion_poser('github', [], implode(',', $j));
    } elseif ($cle === 'github.vider') {          // oublie les jetons ; la connexion et ses dépôts restent
        if (tr_connexion('github') !== null) tr_connexion_poser('github', [], '');
    } elseif (preg_match('/^api\.(\d+)\.cle$/', $cle, $m)) {
        if (!tr_un('SELECT id FROM ai_tro_api WHERE id = ? AND client_id = ?', [(int) $m[1], tr_client()])) throw new InvalidArgumentException(tr_t('API inconnue'), 404);
        $v = trim((string) $val);
        tr_reglage_ecrire($cle, $v === '' ? null : $v, true);
    } elseif (isset(TR_REGLABLES[$cle])) {
        if ($cle === 'effort' && !in_array($val, ['high', 'xhigh'], true)) throw new InvalidArgumentException(tr_t('effort du travail : high (Élevé) ou xhigh (Extra)'));
        $v = (string) $val;
        if (!preg_match(TR_REGLABLES[$cle], $v)) throw new InvalidArgumentException(tr_t('valeur invalide pour %s', $cle));
        tr_reglage_ecrire($cle, $v);
    } else throw new InvalidArgumentException(tr_t('réglage inconnu'));
}
