<?php
// Trooper — les tables (MariaDB en production, SQLite pour les tests), créées
// au premier passage et complétées quand TR_SCHEMA_VERSION monte. Rien n'est
// jamais effacé.
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_TABLES = [
    "CREATE TABLE IF NOT EXISTS ai_tro_reglages (cle VARCHAR(120) PRIMARY KEY, val MEDIUMTEXT, secret INTEGER NOT NULL DEFAULT 0, maj DATETIME)",
    // Le caractère et les algorithmes : la version courante de chaque règle…
    "CREATE TABLE IF NOT EXISTS ai_tro_regles (id INTEGER PRIMARY KEY AUTO_INCREMENT, type VARCHAR(20) NOT NULL, cle VARCHAR(80) NOT NULL,
        libelle VARCHAR(120) NOT NULL DEFAULT '', texte TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1, actif INTEGER NOT NULL DEFAULT 1,
        ordre INTEGER NOT NULL DEFAULT 0, maj DATETIME)",
    // … et chaque changement, pour revenir en arrière.
    "CREATE TABLE IF NOT EXISTS ai_tro_regles_hist (id INTEGER PRIMARY KEY AUTO_INCREMENT, regle_id INTEGER NOT NULL, type VARCHAR(20) NOT NULL,
        cle VARCHAR(80) NOT NULL, libelle VARCHAR(120) NOT NULL DEFAULT '', texte TEXT NOT NULL, actif INTEGER NOT NULL DEFAULT 1,
        version INTEGER NOT NULL, version_globale INTEGER NOT NULL, auteur VARCHAR(40) NOT NULL DEFAULT '', raison TEXT, quand DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_conversations (id INTEGER PRIMARY KEY AUTO_INCREMENT, type VARCHAR(20) NOT NULL DEFAULT 'troop',
        titre VARCHAR(200) NOT NULL DEFAULT '', systeme MEDIUMTEXT, outils_empreinte VARCHAR(64) NOT NULL DEFAULT '',
        caractere_version INTEGER NOT NULL DEFAULT 0, jetons INTEGER NOT NULL DEFAULT 0, close INTEGER NOT NULL DEFAULT 0, cree DATETIME, maj DATETIME)",
    // Les messages exactement comme l'API les a rendus : on les rejoue tels quels.
    "CREATE TABLE IF NOT EXISTS ai_tro_messages (id INTEGER PRIMARY KEY AUTO_INCREMENT, conversation_id INTEGER NOT NULL, role VARCHAR(12) NOT NULL,
        contenu MEDIUMTEXT NOT NULL, modele VARCHAR(60) NOT NULL DEFAULT '', conso TEXT, cree DATETIME)",
    // L'onglet Questions : une ligne par chose demandée à Troop.
    "CREATE TABLE IF NOT EXISTS ai_tro_questions (id INTEGER PRIMARY KEY AUTO_INCREMENT, conversation_id INTEGER, texte TEXT NOT NULL,
        parole TEXT, detail MEDIUMTEXT, humeur VARCHAR(20) NOT NULL DEFAULT 'content', statut VARCHAR(20) NOT NULL DEFAULT 'en_cours',
        genre VARCHAR(20) NOT NULL DEFAULT 'question', mission_id INTEGER, choix TEXT, sources TEXT, modele VARCHAR(60) NOT NULL DEFAULT '',
        cree DATETIME, maj DATETIME)",
    // Les missions de fond et leurs sous-agents.
    "CREATE TABLE IF NOT EXISTS ai_tro_missions (id INTEGER PRIMARY KEY AUTO_INCREMENT, parent_id INTEGER, question_id INTEGER, conversation_id INTEGER,
        genre VARCHAR(30) NOT NULL DEFAULT 'sousagent', titre VARCHAR(255) NOT NULL DEFAULT '', consigne MEDIUMTEXT, params TEXT,
        statut VARCHAR(20) NOT NULL DEFAULT 'en_attente', progression INTEGER NOT NULL DEFAULT 0, etape VARCHAR(255) NOT NULL DEFAULT '',
        resultat MEDIUMTEXT, erreur TEXT, pid INTEGER, battement DATETIME, essais INTEGER NOT NULL DEFAULT 0, signale INTEGER NOT NULL DEFAULT 0,
        debut DATETIME, cree DATETIME, maj DATETIME)",
    // Ce que Troop propose de faire et que le PDG doit confirmer.
    "CREATE TABLE IF NOT EXISTS ai_tro_actions (id INTEGER PRIMARY KEY AUTO_INCREMENT, question_id INTEGER, mission_id INTEGER,
        genre VARCHAR(30) NOT NULL, titre VARCHAR(255) NOT NULL DEFAULT '', params MEDIUMTEXT, statut VARCHAR(20) NOT NULL DEFAULT 'attente',
        resultat TEXT, signale INTEGER NOT NULL DEFAULT 0, cree DATETIME, maj DATETIME)",
    // Tout ce que le PDG sait : idées, décisions, faits, procédures, personnes, risques.
    "CREATE TABLE IF NOT EXISTS ai_tro_memoire (id INTEGER PRIMARY KEY AUTO_INCREMENT, genre VARCHAR(20) NOT NULL, titre VARCHAR(255) NOT NULL,
        contenu TEXT, tags VARCHAR(255) NOT NULL DEFAULT '', source VARCHAR(40) NOT NULL DEFAULT 'voix', question_id INTEGER,
        archive INTEGER NOT NULL DEFAULT 0, cree DATETIME, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_depots (id INTEGER PRIMARY KEY AUTO_INCREMENT, nom_complet VARCHAR(190) NOT NULL, compte VARCHAR(100) NOT NULL DEFAULT '',
        nom VARCHAR(100) NOT NULL DEFAULT '', description TEXT, langage VARCHAR(40) NOT NULL DEFAULT '', prive INTEGER NOT NULL DEFAULT 0,
        branche VARCHAR(100) NOT NULL DEFAULT 'main', pousse DATETIME, instantane DATETIME, instantane_sha VARCHAR(64) NOT NULL DEFAULT '',
        fichiers INTEGER NOT NULL DEFAULT 0, octets INTEGER NOT NULL DEFAULT 0, resume TEXT, audit MEDIUMTEXT, audit_maj DATETIME,
        jeton INTEGER NOT NULL DEFAULT 0, actif INTEGER NOT NULL DEFAULT 1, maj DATETIME)",
    // Les classes, fonctions, composants et tables trouvés dans les dépôts.
    "CREATE TABLE IF NOT EXISTS ai_tro_classes (id INTEGER PRIMARY KEY AUTO_INCREMENT, depot VARCHAR(190) NOT NULL, fichier VARCHAR(500) NOT NULL,
        ligne INTEGER NOT NULL DEFAULT 0, nom VARCHAR(190) NOT NULL, genre VARCHAR(20) NOT NULL, langage VARCHAR(20) NOT NULL DEFAULT '',
        signature VARCHAR(500) NOT NULL DEFAULT '', resume TEXT)",
    // Les API : à quoi elles servent, où, où est la clé (jamais la clé elle-même).
    "CREATE TABLE IF NOT EXISTS ai_tro_api (id INTEGER PRIMARY KEY AUTO_INCREMENT, nom VARCHAR(120) NOT NULL, hotes TEXT, base_url VARCHAR(500) NOT NULL DEFAULT '',
        role TEXT, depots TEXT, doc_url VARCHAR(500) NOT NULL DEFAULT '', cle_ou TEXT, etat TEXT, notes TEXT,
        lecture INTEGER NOT NULL DEFAULT 0, en_tete VARCHAR(100) NOT NULL DEFAULT 'Authorization', prefixe VARCHAR(40) NOT NULL DEFAULT 'Bearer',
        source VARCHAR(20) NOT NULL DEFAULT 'manuel', maj DATETIME)",
    // Le dossier du repreneur, chapitre par chapitre.
    "CREATE TABLE IF NOT EXISTS ai_tro_dossier (id INTEGER PRIMARY KEY AUTO_INCREMENT, chapitre VARCHAR(80) NOT NULL, titre VARCHAR(255) NOT NULL,
        contenu MEDIUMTEXT, ordre INTEGER NOT NULL DEFAULT 0, maj DATETIME)",
    // Qui a accès à Troop (29/11/2026, Sam : « je l'ouvre à moi, aux franchisés et aux consultants ») : src/acces.php.
    // Le téléphone est celui de la connexion à l'ERP ; aucun mot de passe n'est gardé.
    "CREATE TABLE IF NOT EXISTS ai_tro_personnes (id INTEGER PRIMARY KEY AUTO_INCREMENT, nom VARCHAR(120) NOT NULL, telephone VARCHAR(20) NOT NULL,
        profil VARCHAR(20) NOT NULL, realm VARCHAR(20) NOT NULL DEFAULT '', erp_id VARCHAR(40) NOT NULL DEFAULT '', magasins TEXT, fonctions_plus TEXT,
        fonctions_moins TEXT, budget_jour VARCHAR(12), actif INTEGER NOT NULL DEFAULT 1, note VARCHAR(500) NOT NULL DEFAULT '',
        derniere_connexion DATETIME, cree DATETIME, maj DATETIME)",
    // Les sessions (src/session.php) : l'empreinte du secret du cookie, les jetons de l'ERP chiffrés.
    "CREATE TABLE IF NOT EXISTS ai_tro_sessions (id INTEGER PRIMARY KEY AUTO_INCREMENT, personne_id INTEGER NOT NULL, empreinte VARCHAR(64) NOT NULL,
        realm VARCHAR(20) NOT NULL, jeton TEXT, renouvellement TEXT, jeton_expire INTEGER NOT NULL DEFAULT 0, expire DATETIME, cree DATETIME, vu DATETIME)",
    // La fiche et la formation continue des postes (src/formation_postes.php) : chaque champ de fiche et chaque leçon,
    // proposés puis validés par le PDG ; l'historique reste (remplacé, retiré, refusé).
    "CREATE TABLE IF NOT EXISTS ai_tro_savoir (id INTEGER PRIMARY KEY AUTO_INCREMENT, poste VARCHAR(40) NOT NULL, genre VARCHAR(10) NOT NULL,
        champ VARCHAR(30) NOT NULL DEFAULT '', texte TEXT NOT NULL, raison VARCHAR(500) NOT NULL DEFAULT '', source VARCHAR(20) NOT NULL DEFAULT 'pdg',
        statut VARCHAR(12) NOT NULL DEFAULT 'propose', partage INTEGER NOT NULL DEFAULT 0, question_id INTEGER, cree DATETIME, maj DATETIME)",
    // Les contrôles automatiques des postes (src/controles_auto.php) : une question oui / non, sa route, sa règle, et ce
    // qui se passe si oui et si non (rien, notification, SMS).
    "CREATE TABLE IF NOT EXISTS ai_tro_controles (id INTEGER PRIMARY KEY AUTO_INCREMENT, poste VARCHAR(40) NOT NULL, question VARCHAR(200) NOT NULL,
        source VARCHAR(12) NOT NULL DEFAULT 'cockpit', chemin VARCHAR(300) NOT NULL, champ VARCHAR(120) NOT NULL DEFAULT '', operateur VARCHAR(10) NOT NULL,
        liste VARCHAR(120) NOT NULL DEFAULT '', groupe VARCHAR(60) NOT NULL DEFAULT '', filtre VARCHAR(200) NOT NULL DEFAULT '',
        valeur VARCHAR(120) NOT NULL DEFAULT '', heure VARCHAR(5) NOT NULL DEFAULT '', actif INTEGER NOT NULL DEFAULT 0,
        si_oui_action VARCHAR(14) NOT NULL DEFAULT 'rien', si_oui_dest VARCHAR(10) NOT NULL DEFAULT 'pdg', si_oui_numero VARCHAR(20) NOT NULL DEFAULT '', si_oui_message VARCHAR(300) NOT NULL DEFAULT '',
        si_non_action VARCHAR(14) NOT NULL DEFAULT 'rien', si_non_dest VARCHAR(10) NOT NULL DEFAULT 'pdg', si_non_numero VARCHAR(20) NOT NULL DEFAULT '', si_non_message VARCHAR(300) NOT NULL DEFAULT '',
        dernier MEDIUMTEXT, dernier_le DATETIME, cree DATETIME, maj DATETIME)",
];

/** Les colonnes ajoutées après coup à des tables qui existent déjà (CREATE TABLE IF NOT EXISTS ne les ajoute pas). */
const TR_COLONNES = [
    // À qui est la conversation, la question, l'action, la mission, la note (0 : le PDG, comme avant l'ouverture).
    ['ai_tro_conversations', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    ['ai_tro_questions', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    ['ai_tro_actions', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    ['ai_tro_missions', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    ['ai_tro_memoire', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    // Le poste qui a répondu (formation continue : ses dernières réponses relues).
    ['ai_tro_questions', 'role', "VARCHAR(40) NOT NULL DEFAULT ''"],
    // Le bilan du poste (1 très content … 5 pas content du tout) : le portrait d'un rapport (src/rapports.php).
    ['ai_tro_questions', 'bilan', 'INTEGER'],
];

const TR_INDEX = [
    "CREATE UNIQUE INDEX IF NOT EXISTS ai_tro_regles_cle ON ai_tro_regles (type, cle)",
    "CREATE INDEX IF NOT EXISTS ai_tro_regles_hist_r ON ai_tro_regles_hist (regle_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_messages_c ON ai_tro_messages (conversation_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_questions_cree ON ai_tro_questions (cree)",
    "CREATE INDEX IF NOT EXISTS ai_tro_missions_statut ON ai_tro_missions (statut)",
    "CREATE INDEX IF NOT EXISTS ai_tro_missions_parent ON ai_tro_missions (parent_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_memoire_genre ON ai_tro_memoire (genre)",
    "CREATE UNIQUE INDEX IF NOT EXISTS ai_tro_depots_nom ON ai_tro_depots (nom_complet)",
    "CREATE INDEX IF NOT EXISTS ai_tro_classes_nom ON ai_tro_classes (nom)",
    "CREATE INDEX IF NOT EXISTS ai_tro_classes_depot ON ai_tro_classes (depot)",
    "CREATE UNIQUE INDEX IF NOT EXISTS ai_tro_api_nom ON ai_tro_api (nom)",
    "CREATE UNIQUE INDEX IF NOT EXISTS ai_tro_dossier_ch ON ai_tro_dossier (chapitre)",
    "CREATE UNIQUE INDEX IF NOT EXISTS ai_tro_personnes_tel ON ai_tro_personnes (telephone)",
    "CREATE INDEX IF NOT EXISTS ai_tro_sessions_p ON ai_tro_sessions (personne_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_savoir_p ON ai_tro_savoir (poste, statut)",
    "CREATE INDEX IF NOT EXISTS ai_tro_conversations_p ON ai_tro_conversations (personne_id)",
    "CREATE INDEX IF NOT EXISTS ai_tro_questions_p ON ai_tro_questions (personne_id)",
];

function tr_schema_a_jour(PDO $pdo): void {
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    try {
        $v = $pdo->query("SELECT val FROM ai_tro_reglages WHERE cle = 'schema.version'")->fetchColumn();
        if ((int) $v === TR_SCHEMA_VERSION) return;
    } catch (Throwable $e) { /* première fois : la table n'existe pas encore */ }
    tr_schema_renommer($pdo, $mysql);
    foreach (TR_TABLES as $sql) {
        if ($mysql) $sql .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        else $sql = str_replace('AUTO_INCREMENT', 'AUTOINCREMENT', $sql);
        $pdo->exec($sql);
    }
    foreach (TR_COLONNES as [$t, $c, $def]) {
        try { $pdo->query("SELECT $c FROM $t LIMIT 0"); continue; } catch (Throwable $e) { /* absente : on l'ajoute */ }
        $pdo->exec("ALTER TABLE $t ADD COLUMN $c $def");
    }
    foreach (TR_INDEX as $sql) {
        try { $pdo->exec($sql); } catch (Throwable $e) { /* déjà là (MySQL sans IF NOT EXISTS) */ }
    }
    require_once __DIR__ . '/caractere.php';
    tr_caractere_graine($pdo);
    $now = date('Y-m-d H:i:s');
    $pdo->prepare("DELETE FROM ai_tro_reglages WHERE cle = 'schema.version'")->execute();
    $pdo->prepare("INSERT INTO ai_tro_reglages (cle, val, secret, maj) VALUES ('schema.version', ?, 0, ?)")->execute([(string) TR_SCHEMA_VERSION, $now]);
}

/**
 * Le rangement du 29/11/2026 (Sam : « toutes les tables de la suite sont ai_tro_ ») : les tables prennent le préfixe
 * ai_tro_. La migration shared/db/migrations/007_trooper_tables.php les renomme au déploiement ; ce garde-fou fait la
 * même chose si Troop passe avant elle, pour ne jamais créer de tables neuves et vides à côté des anciennes. Les paires
 * viennent du registre (shared/src/reorg_tables.php, groupe TRO) : les anciens noms n'existent que là. Données gardées
 * (RENAME, jamais DROP) ; les index suivent le nouveau nom.
 */
function tr_schema_renommer(PDO $pdo, bool $mysql): void {
    $registre = dirname(__DIR__, 2) . '/shared/src/reorg_tables.php';
    if (!is_file($registre)) return;
    require_once $registre;
    if (!defined('REORG_TABLES') || empty(REORG_TABLES['TRO'])) return;
    $existe = static function (string $t) use ($pdo): bool {
        try { $pdo->query("SELECT 1 FROM $t LIMIT 0"); return true; } catch (Throwable $e) { return false; }
    };
    // L'ancien préfixe, lu dans le registre (la paire de la table des réglages) plutôt qu'écrit ici.
    $prefixe = substr((string) array_search('ai_tro_reglages', REORG_TABLES['TRO'], true), 0, -strlen('reglages'));
    foreach (REORG_TABLES['TRO'] as $a => $n) {
        if (!$existe($a) || $existe($n)) continue;
        try { $pdo->exec($mysql ? "RENAME TABLE `$a` TO `$n`" : "ALTER TABLE $a RENAME TO $n"); }
        catch (Throwable $e) { error_log("trooper : renommage $a → $n : " . $e->getMessage()); }
    }
    // Les index portaient l'ancien préfixe : même nom, nouveau préfixe.
    foreach (TR_INDEX as $sql) {
        if (!preg_match('/INDEX IF NOT EXISTS (ai_tro_\w+) ON (ai_tro_\w+)/', $sql, $m)) continue;
        if ($prefixe === '') break;
        $vieux = $prefixe . substr($m[1], strlen('ai_tro_'));
        try {
            if ($mysql) $pdo->exec("ALTER TABLE `{$m[2]}` RENAME INDEX `$vieux` TO `{$m[1]}`");
            else $pdo->exec("DROP INDEX IF EXISTS $vieux");   // SQLite (tests) : recréé sous le nouveau nom juste après
        } catch (Throwable $e) { /* l'index n'existait pas sous l'ancien nom */ }
    }
}
