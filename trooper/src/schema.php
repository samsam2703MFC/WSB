<?php
// Trooper — les tables (MariaDB en production, SQLite pour les tests), créées
// au premier passage et complétées quand TR_SCHEMA_VERSION monte. Rien n'est
// jamais effacé (le passage au lot 2 recrée ai_tro_reglages : ses lignes sont
// copiées d'abord).
//
// Multi-clients (lot 2 du socle) : chaque table d'un client (TR_TABLES_CLIENT)
// porte client_id, et ses index uniques commencent par lui. Le client 0 est la
// plateforme : ses réglages (TR_REGLAGES_PLATEFORME) et la version du schéma.
// Les tables de la plateforme (TR_TABLES_PLATEFORME) n'ont pas de client.
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les réglages : une ligne par client et par clé. tr_schema_clients en fait une copie neuve pour une base du lot 1. */
const TR_TABLE_REGLAGES = "CREATE TABLE IF NOT EXISTS ai_tro_reglages (client_id INTEGER NOT NULL, cle VARCHAR(120) NOT NULL, val MEDIUMTEXT,
        secret INTEGER NOT NULL DEFAULT 0, maj DATETIME, PRIMARY KEY (client_id, cle))";

/** Les sessions de connexion (lot 3) : la personne et son client, rien d'autre. tr_schema_connexion_sms en fait une
 *  copie neuve pour une base d'avant (les sessions de l'ERP). */
const TR_TABLE_SESSIONS = "CREATE TABLE IF NOT EXISTS ai_tro_sessions (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, personne_id INTEGER NOT NULL,
        empreinte VARCHAR(64) NOT NULL, expire INTEGER NOT NULL DEFAULT 0, cree DATETIME, vu DATETIME, support INTEGER NOT NULL DEFAULT 0)";

const TR_TABLES = [
    TR_TABLE_REGLAGES,
    // Le caractère et les algorithmes : la version courante de chaque règle…
    "CREATE TABLE IF NOT EXISTS ai_tro_regles (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, type VARCHAR(20) NOT NULL, cle VARCHAR(80) NOT NULL,
        libelle VARCHAR(120) NOT NULL DEFAULT '', texte TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1, actif INTEGER NOT NULL DEFAULT 1,
        ordre INTEGER NOT NULL DEFAULT 0, maj DATETIME)",
    // … et chaque changement, pour revenir en arrière.
    "CREATE TABLE IF NOT EXISTS ai_tro_regles_hist (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, regle_id INTEGER NOT NULL, type VARCHAR(20) NOT NULL,
        cle VARCHAR(80) NOT NULL, libelle VARCHAR(120) NOT NULL DEFAULT '', texte TEXT NOT NULL, actif INTEGER NOT NULL DEFAULT 1,
        version INTEGER NOT NULL, version_globale INTEGER NOT NULL, auteur VARCHAR(40) NOT NULL DEFAULT '', raison TEXT, quand DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_conversations (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, type VARCHAR(20) NOT NULL DEFAULT 'troop',
        titre VARCHAR(200) NOT NULL DEFAULT '', systeme MEDIUMTEXT, outils_empreinte VARCHAR(64) NOT NULL DEFAULT '',
        caractere_version INTEGER NOT NULL DEFAULT 0, jetons INTEGER NOT NULL DEFAULT 0, close INTEGER NOT NULL DEFAULT 0, cree DATETIME, maj DATETIME)",
    // Les messages exactement comme l'API les a rendus : on les rejoue tels quels.
    "CREATE TABLE IF NOT EXISTS ai_tro_messages (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, conversation_id INTEGER NOT NULL, role VARCHAR(12) NOT NULL,
        contenu MEDIUMTEXT NOT NULL, modele VARCHAR(60) NOT NULL DEFAULT '', conso TEXT, cree DATETIME)",
    // L'onglet Questions : une ligne par chose demandée à Troop.
    "CREATE TABLE IF NOT EXISTS ai_tro_questions (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, conversation_id INTEGER, texte TEXT NOT NULL,
        parole TEXT, detail MEDIUMTEXT, humeur VARCHAR(20) NOT NULL DEFAULT 'content', statut VARCHAR(20) NOT NULL DEFAULT 'en_cours',
        genre VARCHAR(20) NOT NULL DEFAULT 'question', mission_id INTEGER, choix TEXT, sources TEXT, modele VARCHAR(60) NOT NULL DEFAULT '',
        cree DATETIME, maj DATETIME)",
    // Les missions de fond et leurs sous-agents.
    "CREATE TABLE IF NOT EXISTS ai_tro_missions (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, parent_id INTEGER, question_id INTEGER, conversation_id INTEGER,
        genre VARCHAR(30) NOT NULL DEFAULT 'sousagent', titre VARCHAR(255) NOT NULL DEFAULT '', consigne MEDIUMTEXT, params TEXT,
        statut VARCHAR(20) NOT NULL DEFAULT 'en_attente', progression INTEGER NOT NULL DEFAULT 0, etape VARCHAR(255) NOT NULL DEFAULT '',
        resultat MEDIUMTEXT, erreur TEXT, pid INTEGER, battement DATETIME, essais INTEGER NOT NULL DEFAULT 0, signale INTEGER NOT NULL DEFAULT 0,
        debut DATETIME, cree DATETIME, maj DATETIME)",
    // Ce que Troop propose de faire et que le PDG doit confirmer.
    "CREATE TABLE IF NOT EXISTS ai_tro_actions (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, question_id INTEGER, mission_id INTEGER,
        genre VARCHAR(30) NOT NULL, titre VARCHAR(255) NOT NULL DEFAULT '', params MEDIUMTEXT, statut VARCHAR(20) NOT NULL DEFAULT 'attente',
        resultat TEXT, signale INTEGER NOT NULL DEFAULT 0, cree DATETIME, maj DATETIME)",
    // Tout ce que le PDG sait : idées, décisions, faits, procédures, personnes, risques.
    "CREATE TABLE IF NOT EXISTS ai_tro_memoire (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, genre VARCHAR(20) NOT NULL, titre VARCHAR(255) NOT NULL,
        contenu TEXT, tags VARCHAR(255) NOT NULL DEFAULT '', source VARCHAR(40) NOT NULL DEFAULT 'voix', question_id INTEGER,
        archive INTEGER NOT NULL DEFAULT 0, cree DATETIME, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_depots (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, nom_complet VARCHAR(190) NOT NULL, compte VARCHAR(100) NOT NULL DEFAULT '',
        nom VARCHAR(100) NOT NULL DEFAULT '', description TEXT, langage VARCHAR(40) NOT NULL DEFAULT '', prive INTEGER NOT NULL DEFAULT 0,
        branche VARCHAR(100) NOT NULL DEFAULT 'main', pousse DATETIME, instantane DATETIME, instantane_sha VARCHAR(64) NOT NULL DEFAULT '',
        fichiers INTEGER NOT NULL DEFAULT 0, octets INTEGER NOT NULL DEFAULT 0, resume TEXT, audit MEDIUMTEXT, audit_maj DATETIME,
        jeton INTEGER NOT NULL DEFAULT 0, actif INTEGER NOT NULL DEFAULT 1, maj DATETIME)",
    // Les classes, fonctions, composants et tables trouvés dans les dépôts.
    "CREATE TABLE IF NOT EXISTS ai_tro_classes (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, depot VARCHAR(190) NOT NULL, fichier VARCHAR(500) NOT NULL,
        ligne INTEGER NOT NULL DEFAULT 0, nom VARCHAR(190) NOT NULL, genre VARCHAR(20) NOT NULL, langage VARCHAR(20) NOT NULL DEFAULT '',
        signature VARCHAR(500) NOT NULL DEFAULT '', resume TEXT)",
    // Les API : à quoi elles servent, où, où est la clé (jamais la clé elle-même).
    "CREATE TABLE IF NOT EXISTS ai_tro_api (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, nom VARCHAR(120) NOT NULL, hotes TEXT, base_url VARCHAR(500) NOT NULL DEFAULT '',
        role TEXT, depots TEXT, doc_url VARCHAR(500) NOT NULL DEFAULT '', cle_ou TEXT, etat TEXT, notes TEXT,
        lecture INTEGER NOT NULL DEFAULT 0, en_tete VARCHAR(100) NOT NULL DEFAULT 'Authorization', prefixe VARCHAR(40) NOT NULL DEFAULT 'Bearer',
        source VARCHAR(20) NOT NULL DEFAULT 'manuel', maj DATETIME)",
    // Le dossier du repreneur, chapitre par chapitre.
    "CREATE TABLE IF NOT EXISTS ai_tro_dossier (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, chapitre VARCHAR(80) NOT NULL, titre VARCHAR(255) NOT NULL,
        contenu MEDIUMTEXT, ordre INTEGER NOT NULL DEFAULT 0, maj DATETIME)",
    // Qui a accès à Troop (29/11/2026, Sam : « je l'ouvre à moi, aux franchisés et aux consultants ») : src/acces.php.
    // Le téléphone est celui du code SMS de la connexion (lot 3) ; aucun mot de passe n'est gardé. langue : celle de la
    // personne ('' : celle du client, Task 4).
    "CREATE TABLE IF NOT EXISTS ai_tro_personnes (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, nom VARCHAR(120) NOT NULL, telephone VARCHAR(20) NOT NULL,
        profil VARCHAR(20) NOT NULL, magasins TEXT, fonctions_plus TEXT,
        fonctions_moins TEXT, budget_jour VARCHAR(12), actif INTEGER NOT NULL DEFAULT 1, note VARCHAR(500) NOT NULL DEFAULT '',
        derniere_connexion DATETIME, cree DATETIME, maj DATETIME, langue VARCHAR(5) NOT NULL DEFAULT '', email VARCHAR(190) NOT NULL DEFAULT '')",
    // Les sessions (src/session.php) : une personne d'un client ; l'empreinte du secret du cookie ; expire, un instant
    // (secondes depuis 1970, comparé à time() : le fuseau du client n'y change rien, L2-R32).
    TR_TABLE_SESSIONS,
    // La fiche et la formation continue des postes (src/formation_postes.php) : chaque champ de fiche et chaque leçon,
    // proposés puis validés par le PDG ; l'historique reste (remplacé, retiré, refusé).
    "CREATE TABLE IF NOT EXISTS ai_tro_savoir (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, poste VARCHAR(40) NOT NULL, genre VARCHAR(10) NOT NULL,
        champ VARCHAR(30) NOT NULL DEFAULT '', texte TEXT NOT NULL, raison VARCHAR(500) NOT NULL DEFAULT '', source VARCHAR(20) NOT NULL DEFAULT 'pdg',
        statut VARCHAR(12) NOT NULL DEFAULT 'propose', partage INTEGER NOT NULL DEFAULT 0, question_id INTEGER, cree DATETIME, maj DATETIME)",
    // Les contrôles automatiques des postes (src/controles_auto.php) : une question oui / non, sa route, sa règle, et ce
    // qui se passe si oui et si non (rien, notification, SMS).
    "CREATE TABLE IF NOT EXISTS ai_tro_controles (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, poste VARCHAR(40) NOT NULL, question VARCHAR(200) NOT NULL,
        source VARCHAR(12) NOT NULL DEFAULT 'cockpit', chemin VARCHAR(300) NOT NULL, champ VARCHAR(120) NOT NULL DEFAULT '', operateur VARCHAR(10) NOT NULL,
        liste VARCHAR(120) NOT NULL DEFAULT '', groupe VARCHAR(60) NOT NULL DEFAULT '', filtre VARCHAR(200) NOT NULL DEFAULT '',
        valeur VARCHAR(120) NOT NULL DEFAULT '', heure VARCHAR(5) NOT NULL DEFAULT '', actif INTEGER NOT NULL DEFAULT 0,
        si_oui_action VARCHAR(14) NOT NULL DEFAULT 'rien', si_oui_dest VARCHAR(10) NOT NULL DEFAULT 'pdg', si_oui_numero VARCHAR(20) NOT NULL DEFAULT '', si_oui_message VARCHAR(300) NOT NULL DEFAULT '',
        si_non_action VARCHAR(14) NOT NULL DEFAULT 'rien', si_non_dest VARCHAR(10) NOT NULL DEFAULT 'pdg', si_non_numero VARCHAR(20) NOT NULL DEFAULT '', si_non_message VARCHAR(300) NOT NULL DEFAULT '',
        dernier MEDIUMTEXT, dernier_le DATETIME, cree DATETIME, maj DATETIME)",
    // Les connexions d'un client (lot 1 du socle, src/connexions.php ; tous les types au lot 4) : une par type (cockpit,
    // marketing, social, landing, github, smsapi), plusieurs API saisies (manuelle, une par nom) ; son adresse, ses
    // réglages, son secret chiffré (tr1:) et son dernier essai (essai, TR_COLONNES).
    "CREATE TABLE IF NOT EXISTS ai_tro_connexions (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, type VARCHAR(20) NOT NULL,
        nom VARCHAR(120) NOT NULL DEFAULT '', url VARCHAR(500) NOT NULL, config TEXT, secret TEXT, actif INTEGER NOT NULL DEFAULT 1, maj DATETIME)",
    // Les clients (lot 2 du socle) : l'unité d'isolement, une table de la plateforme (sans client_id).
    "CREATE TABLE IF NOT EXISTS ai_tro_clients (id INTEGER PRIMARY KEY AUTO_INCREMENT, nom VARCHAR(120) NOT NULL, slug VARCHAR(60) NOT NULL,
        statut VARCHAR(12) NOT NULL DEFAULT 'actif', langue_defaut VARCHAR(5) NOT NULL DEFAULT 'fr', budget_mois_eur VARCHAR(12) NOT NULL DEFAULT '0',
        cree DATETIME, maj DATETIME)",
    // Les sociétés d'un client (genre : reseau, erp ou autre) et ses magasins.
    "CREATE TABLE IF NOT EXISTS ai_tro_societes (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, nom VARCHAR(120) NOT NULL,
        genre VARCHAR(12) NOT NULL DEFAULT 'autre', cree DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_magasins (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, societe_id INTEGER,
        ref VARCHAR(40) NOT NULL DEFAULT '', nom VARCHAR(120) NOT NULL, actif INTEGER NOT NULL DEFAULT 1)",
    // Les codes SMS de connexion (lot 3, src/connexion_sms.php) : une table de la plateforme (le client n'est connu
    // qu'après le code). Le code n'y est jamais en clair : son empreinte (HMAC, clé maîtresse). but : connexion,
    // console (l'exploitant, Task 2), choix (l'empreinte du choix du compte, après le bon code). expire : un instant.
    "CREATE TABLE IF NOT EXISTS ai_tro_sms_codes (id INTEGER PRIMARY KEY AUTO_INCREMENT, telephone VARCHAR(20) NOT NULL, but VARCHAR(12) NOT NULL,
        empreinte VARCHAR(64) NOT NULL, essais INTEGER NOT NULL DEFAULT 0, expire INTEGER NOT NULL, ip VARCHAR(45) NOT NULL DEFAULT '', cree DATETIME)",
    // Les freins (lot 3, TR_SMS_FREINS) : un compteur par sorte (tel_ip, ip, tel, verifier) et par clé en empreinte, sur
    // une fenêtre qui commence à debut.
    "CREATE TABLE IF NOT EXISTS ai_tro_sms_freins (sorte VARCHAR(12) NOT NULL, cle VARCHAR(64) NOT NULL, compte INTEGER NOT NULL, debut INTEGER NOT NULL,
        PRIMARY KEY (sorte, cle))",
    // La consommation de chaque client sur les clés de la plateforme (lot 3, Task 3, src/conso.php) : une table de la
    // plateforme qui NOMME son client (TR_TABLES_HORS_GARDE). genre : claude, voix, ecoute, sms ; unites : jetons,
    // caractères, secondes, SMS ; cout_eur : une chaîne décimale (8 décimales) ; quand : en UTC.
    "CREATE TABLE IF NOT EXISTS ai_tro_conso (id INTEGER PRIMARY KEY AUTO_INCREMENT, client_id INTEGER NOT NULL, genre VARCHAR(8) NOT NULL,
        modele VARCHAR(60) NOT NULL DEFAULT '', unites INTEGER NOT NULL, cout_eur VARCHAR(16) NOT NULL, quand DATETIME)",
    // L'exploitant de la plateforme (lot 3, Task 2, src/exploitants.php) : ajouté et retiré sur le serveur
    // (bin/exploitant.php) ; il entre dans la console par un code SMS à son numéro (+…, unique). Retiré : actif 0.
    "CREATE TABLE IF NOT EXISTS ai_tro_exploitants (id INTEGER PRIMARY KEY AUTO_INCREMENT, nom VARCHAR(120) NOT NULL, telephone VARCHAR(20) NOT NULL UNIQUE,
        actif INTEGER NOT NULL DEFAULT 1, cree DATETIME)",
    // Ses sessions (cookie trooper_console, 12 heures) : à part de toute session d'un client. L'empreinte du secret du
    // cookie ; expire, un instant (secondes depuis 1970, comparé à time(), décision P6).
    "CREATE TABLE IF NOT EXISTS ai_tro_exploitant_sessions (id INTEGER PRIMARY KEY AUTO_INCREMENT, exploitant_id INTEGER NOT NULL,
        empreinte VARCHAR(64) NOT NULL, expire INTEGER NOT NULL DEFAULT 0, cree DATETIME)",
    // Le journal de l'accès support : l'ouverture, puis chaque route demandée en support, au client et à l'exploitant.
    // Une table de la plateforme qui NOMME son client (TR_TABLES_HORS_GARDE) ; quand : en UTC.
    "CREATE TABLE IF NOT EXISTS ai_tro_journal_support (id INTEGER PRIMARY KEY AUTO_INCREMENT, exploitant_id INTEGER NOT NULL, client_id INTEGER NOT NULL,
        action VARCHAR(40) NOT NULL, detail TEXT, quand DATETIME)",
];

/** Les tables d'un client : chacune a client_id INTEGER NOT NULL (les 18 du lot 1, les sociétés, les magasins). */
const TR_TABLES_CLIENT = ['ai_tro_reglages', 'ai_tro_regles', 'ai_tro_regles_hist', 'ai_tro_conversations', 'ai_tro_messages', 'ai_tro_questions',
    'ai_tro_missions', 'ai_tro_actions', 'ai_tro_memoire', 'ai_tro_depots', 'ai_tro_classes', 'ai_tro_api', 'ai_tro_dossier', 'ai_tro_personnes',
    'ai_tro_sessions', 'ai_tro_savoir', 'ai_tro_controles', 'ai_tro_connexions', 'ai_tro_societes', 'ai_tro_magasins'];

/** Les tables de la plateforme, sans client (les lots 3 et 4 y ajoutent les leurs). */
const TR_TABLES_PLATEFORME = ['ai_tro_clients', 'ai_tro_sms_codes', 'ai_tro_sms_freins', 'ai_tro_conso', 'ai_tro_exploitants', 'ai_tro_exploitant_sessions',
    'ai_tro_journal_support'];

/** Les tables de la plateforme hors garde (lot 3, Task 3) : elles nomment un client (client_id) sans être à lui ; elles
 *  ne se lisent et ne s'écrivent que dans leur fichier, par tr_q_brut (ai_tro_conso : src/conso.php ; la consommation
 *  du SMS de connexion s'écrit avant qu'un client soit fixé, la console lit celle de chaque client ;
 *  ai_tro_journal_support : src/exploitants.php, écrit par la console et par chaque requête d'un accès support). Une requête gardée
 *  (tr_q, tr_inserer…) qui les nomme est refusée (tr_garde_client) ; tests/requetes_client.php le vérifie. */
const TR_TABLES_HORS_GARDE = ['ai_tro_conso', 'ai_tro_journal_support'];

/** Les tables qui disent à qui est la ligne (personne_id) : une personne du client, jamais 0 (lot 2, tâche 5). */
const TR_TABLES_PERSONNE = ['ai_tro_conversations', 'ai_tro_questions', 'ai_tro_actions', 'ai_tro_missions', 'ai_tro_memoire'];

/** Les colonnes ajoutées après coup à des tables qui existent déjà (CREATE TABLE IF NOT EXISTS ne les ajoute pas). */
const TR_COLONNES = [
    // À qui est la conversation, la question, l'action, la mission, la note : une personne du client. Le 0 d'avant le
    // lot 2 (le PDG sans visage) devient le dirigeant du client au passage (tr_schema_dirigeants) ; le défaut 0 reste
    // celui de la colonne, chaque écriture donne la personne (tests/garde_client.php le vérifie).
    ['ai_tro_conversations', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    ['ai_tro_questions', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    ['ai_tro_actions', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    ['ai_tro_missions', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    ['ai_tro_memoire', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    // Le poste qui a répondu (formation continue : ses dernières réponses relues).
    ['ai_tro_questions', 'role', "VARCHAR(40) NOT NULL DEFAULT ''"],
    // Le bilan du poste (1 très content … 5 pas content du tout) : le portrait d'un rapport (src/rapports.php).
    ['ai_tro_questions', 'bilan', 'INTEGER'],
    // La langue de la personne (lot 3) : '' tant qu'elle n'en a pas choisi (celle du client).
    ['ai_tro_personnes', 'langue', "VARCHAR(5) NOT NULL DEFAULT ''"],
    // Le courriel de la personne (lot 3, Task 2) : vide ou une adresse ; pour les mails du lot 4.
    ['ai_tro_personnes', 'email', "VARCHAR(190) NOT NULL DEFAULT ''"],
    // La session d'un accès support (lot 3, Task 2, décision P6) : le numéro de l'exploitant ; 0 pour une session de la
    // personne elle-même.
    ['ai_tro_sessions', 'support', 'INTEGER NOT NULL DEFAULT 0'],
    // Le dernier essai d'une connexion (lot 4, Task 1, tr_connexion_tester) : {"ok", "code", "n", "le"} ; NULL, jamais
    // essayée (ou modifiée depuis).
    ['ai_tro_connexions', 'essai', 'TEXT'],
];

/** Les réglages d'un client qui ont déménagé dans ses connexions au lot 4 (tr_schema_connexions_reglages). */
const TR_REGLAGES_DEMENAGES = ['github.jetons', 'depots.connus', 'sms.smsapi_cle', 'sms.expediteur', 'sms.pays'];

/** Les colonnes retirées au lot 3 (la connexion par l'ERP) : tr_schema_connexion_sms. */
const TR_COLONNES_RETIREES = ['ai_tro_personnes' => ['realm', 'erp_id']];

const TR_INDEX = [
    // Les index uniques commencent par le client (lot 2) ; ai_tro_reglages a sa clé primaire (client_id, cle).
    "CREATE UNIQUE INDEX IF NOT EXISTS ai_tro_regles_client_cle ON ai_tro_regles (client_id, type, cle)",
    "CREATE UNIQUE INDEX IF NOT EXISTS ai_tro_depots_client_nom ON ai_tro_depots (client_id, nom_complet)",
    "CREATE UNIQUE INDEX IF NOT EXISTS ai_tro_api_client_nom ON ai_tro_api (client_id, nom)",
    "CREATE UNIQUE INDEX IF NOT EXISTS ai_tro_dossier_client_ch ON ai_tro_dossier (client_id, chapitre)",
    "CREATE UNIQUE INDEX IF NOT EXISTS ai_tro_personnes_client_tel ON ai_tro_personnes (client_id, telephone)",
    "CREATE UNIQUE INDEX IF NOT EXISTS ai_tro_connexions_client_type ON ai_tro_connexions (client_id, type, nom)",
    "CREATE UNIQUE INDEX IF NOT EXISTS ai_tro_clients_slug ON ai_tro_clients (slug)",
    // Les autres tables d'un client : un index (client_id).
    "CREATE INDEX IF NOT EXISTS ai_tro_regles_hist_client ON ai_tro_regles_hist (client_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_conversations_client ON ai_tro_conversations (client_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_messages_client ON ai_tro_messages (client_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_questions_client ON ai_tro_questions (client_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_missions_client ON ai_tro_missions (client_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_actions_client ON ai_tro_actions (client_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_memoire_client ON ai_tro_memoire (client_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_classes_client ON ai_tro_classes (client_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_sessions_client ON ai_tro_sessions (client_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_savoir_client ON ai_tro_savoir (client_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_controles_client ON ai_tro_controles (client_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_societes_client ON ai_tro_societes (client_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_magasins_client ON ai_tro_magasins (client_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_regles_hist_r ON ai_tro_regles_hist (regle_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_messages_c ON ai_tro_messages (conversation_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_questions_cree ON ai_tro_questions (cree)",
    "CREATE INDEX IF NOT EXISTS ai_tro_missions_statut ON ai_tro_missions (statut)",
    "CREATE INDEX IF NOT EXISTS ai_tro_missions_parent ON ai_tro_missions (parent_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_memoire_genre ON ai_tro_memoire (genre)",
    "CREATE INDEX IF NOT EXISTS ai_tro_classes_nom ON ai_tro_classes (nom)",
    "CREATE INDEX IF NOT EXISTS ai_tro_classes_depot ON ai_tro_classes (depot)",
    "CREATE INDEX IF NOT EXISTS ai_tro_sessions_p ON ai_tro_sessions (personne_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_savoir_p ON ai_tro_savoir (poste, statut)",
    "CREATE INDEX IF NOT EXISTS ai_tro_conversations_p ON ai_tro_conversations (personne_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_questions_p ON ai_tro_questions (personne_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_sms_codes_tel ON ai_tro_sms_codes (telephone, but)",
    "CREATE INDEX IF NOT EXISTS ai_tro_conso_client_quand ON ai_tro_conso (client_id, quand)",
    "CREATE INDEX IF NOT EXISTS ai_tro_journal_support_client ON ai_tro_journal_support (client_id, quand)",
];

/** Les index uniques du lot 1, sans le client (nom => table) : retirés au passage. Un CREATE … IF NOT EXISTS du même nom
 *  ne les aurait pas remplacés ; les nouveaux ont d'autres noms. */
const TR_INDEX_RETIRES = ['ai_tro_regles_cle' => 'ai_tro_regles', 'ai_tro_depots_nom' => 'ai_tro_depots', 'ai_tro_api_nom' => 'ai_tro_api',
    'ai_tro_dossier_ch' => 'ai_tro_dossier', 'ai_tro_personnes_tel' => 'ai_tro_personnes', 'ai_tro_connexions_type' => 'ai_tro_connexions'];

function tr_schema_a_jour(PDO $pdo): void {
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    try {
        $v = $pdo->query("SELECT val FROM ai_tro_reglages WHERE client_id = 0 AND cle = 'schema.version'")->fetchColumn();
        if ((int) $v === TR_SCHEMA_VERSION) return;
    } catch (Throwable $e) { /* première fois : la table n'existe pas encore ; ou une base d'avant le lot 2, sans client_id */ }
    foreach (TR_TABLES as $sql) $pdo->exec(tr_schema_sql($sql, $mysql));
    foreach (TR_COLONNES as [$t, $c, $def]) {
        if (!tr_schema_a_colonne($pdo, $t, $c)) $pdo->exec("ALTER TABLE $t ADD COLUMN $c $def");
    }
    tr_schema_clients($pdo);
    tr_schema_connexion_sms($pdo);
    // MariaDB et SQLite connaissent IF NOT EXISTS : un échec est une vraie panne. Un index unique (client, clé naturelle)
    // qui ne se pose pas (des doublons) arrête le passage, sans écrire la version : l'isolement en dépend (revue
    // finale du lot 2, M1). Un index simple ne sert qu'à la vitesse : son échec se dit au journal.
    foreach (TR_INDEX as $sql) {
        try { $pdo->exec($sql); } catch (Throwable $e) {
            preg_match('/INDEX IF NOT EXISTS (\w+) ON (\w+)/', $sql, $m);
            $unique = str_contains($sql, 'UNIQUE');
            error_log('trooper schéma : index ' . ($unique ? 'unique ' : '') . ($m[1] ?? '?') . ' sur ' . ($m[2] ?? '?')
                . ' impossible' . ($unique ? ' (des doublons ?), passage arrêté' : '') . ' : ' . tr_sans_secret($e->getMessage()));
            if ($unique) throw $e;
        }
    }
    tr_schema_dirigeants($pdo);
    tr_schema_connexions_reglages($pdo);
    // Le caractère de départ n'est plus posé ici : chaque client reçoit le sien à sa création (tr_client_creer).
    // La version du schéma est celle de la base : au client 0.
    $now = date('Y-m-d H:i:s');
    $pdo->prepare("DELETE FROM ai_tro_reglages WHERE client_id = 0 AND cle = 'schema.version'")->execute();
    $pdo->prepare("INSERT INTO ai_tro_reglages (client_id, cle, val, secret, maj) VALUES (0, 'schema.version', ?, 0, ?)")->execute([(string) TR_SCHEMA_VERSION, $now]);
}

/** Une instruction de TR_TABLES pour le moteur : InnoDB et utf8mb4 pour MariaDB, AUTOINCREMENT pour SQLite. */
function tr_schema_sql(string $sql, bool $mysql): string {
    return $mysql ? $sql . ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : str_replace('AUTO_INCREMENT', 'AUTOINCREMENT', $sql);
}

function tr_schema_a_colonne(PDO $pdo, string $table, string $colonne): bool {
    try { $pdo->query("SELECT $colonne FROM $table LIMIT 0"); return true; } catch (Throwable $e) { return false; }
}

/**
 * Le passage d'une base du lot 1 au multi-clients (lot 2), sans rien perdre ; ai_tro_reglages sans client_id la désigne
 * (elle est recréée en dernier). Chaque table d'un client reçoit client_id (ses lignes : le client 1) ; les index
 * uniques du lot 1 sont retirés (TR_INDEX pose ensuite ceux avec le client) ; le client 1 « Client 1 » est créé s'il y
 * a des lignes ; ai_tro_reglages est recréée avec sa clé (client_id, cle) : table neuve, copie, renommage — les clés de
 * la plateforme (TR_REGLAGES_PLATEFORME) et la version du schéma au client 0, les autres au client 1.
 * Une base neuve ou déjà passée n'y change rien. SQLite : en une transaction. MariaDB (son DDL n'est pas
 * transactionnel) : sous un verrou nommé, chaque étape rejouable si un passage s'est arrêté en route.
 */
function tr_schema_clients(PDO $pdo): void {
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    if (!$mysql) $pdo->exec('BEGIN IMMEDIATE');
    elseif ((int) $pdo->query("SELECT GET_LOCK('ai_tro_schema', 60)")->fetchColumn() !== 1) throw new RuntimeException('passage du schéma : verrou occupé');
    try {
        if (!tr_schema_a_colonne($pdo, 'ai_tro_reglages', 'client_id')) tr_schema_clients_lot1($pdo, $mysql);
        if ($mysql) $pdo->exec('DROP TABLE IF EXISTS ai_tro_reglages_lot1');   // un passage arrêté entre le renommage et l'effacement
        if (!$mysql) $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        if (!$mysql) try { $pdo->exec('ROLLBACK'); } catch (Throwable) { /* déjà annulée par SQLite : l'erreur d'origine compte */ }
        throw $e;
    } finally {
        if ($mysql) $pdo->query("SELECT RELEASE_LOCK('ai_tro_schema')")->fetchAll();
    }
}

/** Le passage lui-même (tr_schema_clients, sous son verrou ou dans sa transaction). */
function tr_schema_clients_lot1(PDO $pdo, bool $mysql): void {
    $tables = array_diff(TR_TABLES_CLIENT, ['ai_tro_reglages']);
    foreach ($tables as $t) {
        // SQLite n'ajoute pas une colonne NOT NULL sans valeur par défaut : 0 (la plateforme, jamais un client) le temps
        // de poser le client 1. MariaDB retire ensuite ce défaut, comme une base neuve (une ligne sans client y est refusée).
        if (!tr_schema_a_colonne($pdo, $t, 'client_id')) $pdo->exec("ALTER TABLE $t ADD COLUMN client_id INTEGER NOT NULL DEFAULT 0");
        $pdo->exec("UPDATE $t SET client_id = 1 WHERE client_id = 0");
        if ($mysql) $pdo->exec("ALTER TABLE $t MODIFY COLUMN client_id INTEGER NOT NULL");
    }
    foreach (TR_INDEX_RETIRES as $nom => $t) $pdo->exec($mysql ? "DROP INDEX IF EXISTS $nom ON $t" : "DROP INDEX IF EXISTS $nom");

    $plateforme = [...TR_REGLAGES_PLATEFORME, 'schema.version'];
    $dans = implode(',', array_fill(0, count($plateforme), '?'));
    $st = $pdo->prepare("SELECT COUNT(*) FROM ai_tro_reglages WHERE cle NOT IN ($dans)");
    $st->execute($plateforme);
    $lignes = (int) $st->fetchColumn();
    $st->closeCursor();   // SQLite : une lecture restée ouverte sur ai_tro_reglages l'empêche d'être effacée plus bas
    foreach ($tables as $t) $lignes += (int) $pdo->query("SELECT COUNT(*) FROM $t WHERE client_id = 1")->fetchColumn();
    if ($lignes > 0 && !(int) $pdo->query('SELECT COUNT(*) FROM ai_tro_clients WHERE id = 1')->fetchColumn()) {
        $now = date('Y-m-d H:i:s');
        $pdo->prepare("INSERT INTO ai_tro_clients (id, nom, slug, cree, maj) VALUES (1, 'Client 1', 'client-1', ?, ?)")->execute([$now, $now]);
    }

    $pdo->exec('DROP TABLE IF EXISTS ai_tro_reglages_neuf');   // un passage arrêté avant le renommage (MariaDB)
    $pdo->exec(tr_schema_sql(str_replace('ai_tro_reglages (', 'ai_tro_reglages_neuf (', TR_TABLE_REGLAGES), $mysql));
    $pdo->prepare("INSERT INTO ai_tro_reglages_neuf (client_id, cle, val, secret, maj)
        SELECT CASE WHEN cle IN ($dans) THEN 0 ELSE 1 END, cle, val, secret, maj FROM ai_tro_reglages")->execute($plateforme);
    if ($mysql) {
        $pdo->exec('RENAME TABLE ai_tro_reglages TO ai_tro_reglages_lot1, ai_tro_reglages_neuf TO ai_tro_reglages');
        $pdo->exec('DROP TABLE ai_tro_reglages_lot1');
    } else {
        $pdo->exec('DROP TABLE ai_tro_reglages');
        $pdo->exec('ALTER TABLE ai_tro_reglages_neuf RENAME TO ai_tro_reglages');
    }
}

/**
 * Le passage à la connexion par code SMS (lot 3, Task 1), rejouable : ai_tro_personnes perd realm et erp_id (la
 * connexion par l'ERP) ; ai_tro_sessions, quand elle a encore ses colonnes de l'ERP (realm, jetons) et son échéance en
 * date locale, est recréée (table neuve, copie, renommage) : chaque ligne gardée, close (expire 0). Une session de
 * l'ERP ne vaut plus rien : chacun entre une fois par code SMS. Les réglages connexion.echecs.* (le compte des échecs du
 * mot de passe de l'ERP) sont effacés. SQLite : en une transaction (DROP COLUMN depuis 3.35) ;
 * MariaDB : sous le verrou nommé du schéma, chaque étape rejouable.
 */
function tr_schema_connexion_sms(PDO $pdo): void {
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    if (!$mysql) $pdo->exec('BEGIN IMMEDIATE');
    elseif ((int) $pdo->query("SELECT GET_LOCK('ai_tro_schema', 60)")->fetchColumn() !== 1) throw new RuntimeException('passage du schéma : verrou occupé');
    try {
        foreach (TR_COLONNES_RETIREES as $t => $colonnes) foreach ($colonnes as $c)
            if (tr_schema_a_colonne($pdo, $t, $c)) $pdo->exec("ALTER TABLE $t DROP COLUMN $c");
        if (tr_schema_a_colonne($pdo, 'ai_tro_sessions', 'realm')) {
            $pdo->exec('DROP TABLE IF EXISTS ai_tro_sessions_neuf');   // un passage arrêté avant le renommage (MariaDB)
            $pdo->exec(tr_schema_sql(str_replace('ai_tro_sessions (', 'ai_tro_sessions_neuf (', TR_TABLE_SESSIONS), $mysql));
            $pdo->exec('INSERT INTO ai_tro_sessions_neuf (id, client_id, personne_id, empreinte, expire, cree, vu)
                SELECT id, client_id, personne_id, empreinte, 0, cree, vu FROM ai_tro_sessions');
            if ($mysql) {
                $pdo->exec('RENAME TABLE ai_tro_sessions TO ai_tro_sessions_erp, ai_tro_sessions_neuf TO ai_tro_sessions');
            } else {
                $pdo->exec('DROP TABLE ai_tro_sessions');
                $pdo->exec('ALTER TABLE ai_tro_sessions_neuf RENAME TO ai_tro_sessions');
            }
        }
        if ($mysql) $pdo->exec('DROP TABLE IF EXISTS ai_tro_sessions_erp');   // un passage arrêté entre le renommage et l'effacement
        // Les échecs de connexion par mot de passe de l'ERP (lot 2 : au client 0 ; un lot 1 passé : au client 1) : morts.
        $pdo->exec("DELETE FROM ai_tro_reglages WHERE client_id IN (0, 1) AND cle LIKE 'connexion.echecs.%'");
        if (!$mysql) $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        if (!$mysql) try { $pdo->exec('ROLLBACK'); } catch (Throwable) { /* déjà annulée par SQLite : l'erreur d'origine compte */ }
        throw $e;
    } finally {
        if ($mysql) $pdo->query("SELECT RELEASE_LOCK('ai_tro_schema')")->fetchAll();
    }
}

/**
 * Le passage au dirigeant-personne (lot 2, tâche 5) : chez chaque client, le dirigeant (tr_schema_dirigeant, créé s'il
 * manque), puis chaque ligne à la personne 0 (TR_TABLES_PERSONNE) passe à lui. Rejouable : un client déjà passé n'a plus
 * de ligne à 0 et garde son dirigeant. SQLite : en une transaction ; MariaDB : sous le verrou nommé du schéma, dans une
 * transaction (les UPDATE d'InnoDB le sont).
 */
function tr_schema_dirigeants(PDO $pdo): void {
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    if (!$mysql) $pdo->exec('BEGIN IMMEDIATE');
    elseif ((int) $pdo->query("SELECT GET_LOCK('ai_tro_schema', 60)")->fetchColumn() !== 1) throw new RuntimeException('passage du schéma : verrou occupé');
    try {
        if ($mysql) $pdo->beginTransaction();
        foreach (array_map('intval', $pdo->query('SELECT id FROM ai_tro_clients ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)) as $c) {
            $d = tr_schema_dirigeant($pdo, $c);
            foreach (TR_TABLES_PERSONNE as $t) $pdo->prepare("UPDATE $t SET personne_id = ? WHERE client_id = ? AND personne_id = 0")->execute([$d, $c]);
        }
        $mysql ? $pdo->commit() : $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        try { $mysql ? ($pdo->inTransaction() && $pdo->rollBack()) : $pdo->exec('ROLLBACK'); } catch (Throwable) { /* déjà annulée : l'erreur d'origine compte */ }
        throw $e;
    } finally {
        if ($mysql) $pdo->query("SELECT RELEASE_LOCK('ai_tro_schema')")->fetchAll();
    }
}

/**
 * Le passage aux connexions GitHub et SMSAPI (lot 4, Task 1), rejouable : chez chaque client, les réglages
 * TR_REGLAGES_DEMENAGES sont lus une fois, écrits dans sa connexion, puis effacés des réglages. github.jetons (une liste
 * JSON chiffrée) devient le secret de la connexion github, ses jetons séparés par des virgules (ajoutés à ceux qu'elle
 * aurait déjà) ; depots.connus, sa config « depots » (si elle n'en a pas) ; la connexion est créée s'il le faut, à
 * https://api.github.com. sms.smsapi_cle (déjà chiffré) devient le secret de la connexion smsapi si elle n'en a pas ;
 * sms.expediteur et sms.pays, sa config (si elle ne les a pas) ; créée s'il le faut, à la plateforme qui avait marché
 * (sms.plateforme, gardé) si c'est une plateforme de SMSAPI (TR_SMS_PLATEFORMES), sinon https://api.smsapi.com : jamais
 * une autre adresse (revue de la Task 1, F1-1). Un client déjà passé n'a plus ces réglages : rien ne change.
 * SQLite : en une transaction ; MariaDB : sous le verrou nommé du schéma, dans une transaction.
 */
function tr_schema_connexions_reglages(PDO $pdo): void {
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    if (!$mysql) $pdo->exec('BEGIN IMMEDIATE');
    elseif ((int) $pdo->query("SELECT GET_LOCK('ai_tro_schema', 60)")->fetchColumn() !== 1) throw new RuntimeException('passage du schéma : verrou occupé');
    try {
        if ($mysql) $pdo->beginTransaction();
        $cles = [...TR_REGLAGES_DEMENAGES, 'sms.plateforme'];
        $dans = implode(',', array_fill(0, count($cles), '?'));
        $maintenant = date('Y-m-d H:i:s');
        $json = fn(array $v): ?string => $v ? json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
        foreach (array_map('intval', $pdo->query('SELECT id FROM ai_tro_clients ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)) as $c) {
            $st = $pdo->prepare("SELECT cle, val, secret FROM ai_tro_reglages WHERE client_id = ? AND cle IN ($dans)");
            $st->execute([$c, ...$cles]);
            $r = [];
            foreach ($st->fetchAll() as $l) $r[(string) $l['cle']] = ['val' => (string) $l['val'], 'secret' => (bool) (int) $l['secret']];
            $st->closeCursor();
            if (!array_intersect_key($r, array_flip(TR_REGLAGES_DEMENAGES))) continue;
            $ligne = function (string $type) use ($pdo, $c): ?array {
                $st = $pdo->prepare('SELECT id, config, secret FROM ai_tro_connexions WHERE client_id = ? AND type = ? ORDER BY id LIMIT 1');
                $st->execute([$c, $type]);
                $l = $st->fetch(); $st->closeCursor();
                return $l === false ? null : $l;
            };
            $ecrire = function (string $type, string $nom, string $url, array $cfg, ?string $secret, ?array $l) use ($pdo, $c, $json, $maintenant): void {
                if ($l !== null) $pdo->prepare('UPDATE ai_tro_connexions SET config = ?, secret = ?, maj = ? WHERE id = ? AND client_id = ?')
                    ->execute([$json($cfg), $secret, $maintenant, (int) $l['id'], $c]);
                else $pdo->prepare('INSERT INTO ai_tro_connexions (client_id, type, nom, url, config, secret, actif, maj) VALUES (?, ?, ?, ?, ?, ?, 1, ?)')
                    ->execute([$c, $type, $nom, $url, $json($cfg), $secret, $maintenant]);
            };
            if (isset($r['github.jetons']) || isset($r['depots.connus'])) {
                $l = $ligne('github');
                $cfg = $l !== null ? (json_decode((string) $l['config'], true) ?: []) : [];
                $jetons = $l !== null && (string) $l['secret'] !== '' ? explode(',', tr_dechiffrer((string) $l['secret'])) : [];
                $anciens = isset($r['github.jetons']) ? json_decode(tr_reglage_valeur($r['github.jetons']['val'], $r['github.jetons']['secret']), true) : [];
                foreach (is_array($anciens) ? $anciens : [] as $j) $jetons[] = is_string($j) ? $j : '';
                $jetons = array_values(array_unique(array_filter(array_map('trim', $jetons), fn($x) => $x !== '')));
                $depots = json_decode($r['depots.connus']['val'] ?? '', true);
                if (empty($cfg['depots']) && is_array($depots) && $depots) $cfg['depots'] = $depots;
                $ecrire('github', 'GitHub', 'https://api.github.com', $cfg, $jetons ? tr_chiffrer(implode(',', $jetons)) : null, $l);
            }
            if (isset($r['sms.smsapi_cle']) || isset($r['sms.expediteur']) || isset($r['sms.pays'])) {
                $l = $ligne('smsapi');
                $cfg = $l !== null ? (json_decode((string) $l['config'], true) ?: []) : [];
                $secret = $l !== null && (string) $l['secret'] !== '' ? (string) $l['secret'] : null;
                if ($secret === null && isset($r['sms.smsapi_cle']) && $r['sms.smsapi_cle']['val'] !== '')
                    $secret = str_starts_with($r['sms.smsapi_cle']['val'], TR_PREFIXE_CHIFFRE) ? $r['sms.smsapi_cle']['val'] : tr_chiffrer($r['sms.smsapi_cle']['val']);
                foreach (['sms.expediteur' => 'expediteur', 'sms.pays' => 'pays'] as $cle => $k)
                    if (!isset($cfg[$k]) && trim($r[$cle]['val'] ?? '') !== '') $cfg[$k] = trim($r[$cle]['val']);
                $plateforme = rtrim($r['sms.plateforme']['val'] ?? '', '/');
                $ecrire('smsapi', 'SMSAPI', in_array(strtolower($plateforme), TR_SMS_PLATEFORMES, true) ? strtolower($plateforme) : TR_SMS_PLATEFORMES[0], $cfg, $secret, $l);
            }
            $d = implode(',', array_fill(0, count(TR_REGLAGES_DEMENAGES), '?'));
            $pdo->prepare("DELETE FROM ai_tro_reglages WHERE client_id = ? AND cle IN ($d)")->execute([$c, ...TR_REGLAGES_DEMENAGES]);
        }
        $mysql ? $pdo->commit() : $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        try { $mysql ? ($pdo->inTransaction() && $pdo->rollBack()) : $pdo->exec('ROLLBACK'); } catch (Throwable) { /* déjà annulée : l'erreur d'origine compte */ }
        throw $e;
    } finally {
        if ($mysql) $pdo->query("SELECT RELEASE_LOCK('ai_tro_schema')")->fetchAll();
    }
}

/**
 * Le dirigeant d'un client (son numéro de personne) : la première personne active de profil pdg (le plus petit numéro),
 * comme tr_dirigeant (src/acces.php) ; s'il n'y en a pas, il est créé, nommé « Dirigeant », au téléphone donné, sinon au
 * premier numéro du réglage acces.pdg du client, sinon sans téléphone. Sans téléphone, personne ne l'atteint (la
 * connexion est un code SMS à son numéro, lot 3) : tr_client_creer exige donc le téléphone ; une base d'avant peut en
 * avoir un, que la console de l'exploitant (Task 2) complète. Un numéro déjà celui d'une autre personne du client n'est
 * pas repris (sans téléphone).
 * Sans garde (le schéma, la création d'un client) : le client est donné, il n'est pas fixé.
 */
function tr_schema_dirigeant(PDO $pdo, int $client, string $telephone = '', string $nom = 'Dirigeant', string $email = '', string $note = 'le dirigeant du client (lot 2)'): int {
    $st = $pdo->prepare("SELECT id FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg' AND actif = 1 ORDER BY id LIMIT 1");
    $st->execute([$client]);
    $id = $st->fetchColumn();
    $st->closeCursor();
    if ($id !== false) return (int) $id;
    if ($telephone === '') {
        $st = $pdo->prepare("SELECT val FROM ai_tro_reglages WHERE client_id = ? AND cle = 'acces.pdg'");
        $st->execute([$client]);
        $telephone = tr_telephone_normal(explode(',', (string) $st->fetchColumn())[0]);
        $st->closeCursor();
    }
    if ($telephone !== '') {
        $st = $pdo->prepare('SELECT COUNT(*) FROM ai_tro_personnes WHERE client_id = ? AND telephone = ?');
        $st->execute([$client, $telephone]);
        if ((int) $st->fetchColumn()) $telephone = '';
        $st->closeCursor();
    }
    $now = date('Y-m-d H:i:s');
    $pdo->prepare("INSERT INTO ai_tro_personnes (client_id, nom, telephone, profil, magasins, fonctions_plus, fonctions_moins, actif, note, cree, maj, email)
        VALUES (?, ?, ?, 'pdg', '[]', '[]', '[]', 1, ?, ?, ?, ?)")->execute([$client, $nom, $telephone, $note, $now, $now, $email]);
    return (int) $pdo->lastInsertId();
}
