<?php
// Trooper — les tables (MariaDB en production, SQLite pour les tests), créées
// au premier passage et complétées quand TR_SCHEMA_VERSION monte. Rien n'est
// jamais effacé.
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_TABLES = [
    "CREATE TABLE IF NOT EXISTS troop_reglages (cle VARCHAR(120) PRIMARY KEY, val MEDIUMTEXT, secret INTEGER NOT NULL DEFAULT 0, maj DATETIME)",
    // Le caractère et les algorithmes : la version courante de chaque règle…
    "CREATE TABLE IF NOT EXISTS troop_regles (id INTEGER PRIMARY KEY AUTO_INCREMENT, type VARCHAR(20) NOT NULL, cle VARCHAR(80) NOT NULL,
        libelle VARCHAR(120) NOT NULL DEFAULT '', texte TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1, actif INTEGER NOT NULL DEFAULT 1,
        ordre INTEGER NOT NULL DEFAULT 0, maj DATETIME)",
    // … et chaque changement, pour revenir en arrière.
    "CREATE TABLE IF NOT EXISTS troop_regles_hist (id INTEGER PRIMARY KEY AUTO_INCREMENT, regle_id INTEGER NOT NULL, type VARCHAR(20) NOT NULL,
        cle VARCHAR(80) NOT NULL, libelle VARCHAR(120) NOT NULL DEFAULT '', texte TEXT NOT NULL, actif INTEGER NOT NULL DEFAULT 1,
        version INTEGER NOT NULL, version_globale INTEGER NOT NULL, auteur VARCHAR(40) NOT NULL DEFAULT '', raison TEXT, quand DATETIME)",
    "CREATE TABLE IF NOT EXISTS troop_conversations (id INTEGER PRIMARY KEY AUTO_INCREMENT, type VARCHAR(20) NOT NULL DEFAULT 'troop',
        titre VARCHAR(200) NOT NULL DEFAULT '', systeme MEDIUMTEXT, outils_empreinte VARCHAR(64) NOT NULL DEFAULT '',
        caractere_version INTEGER NOT NULL DEFAULT 0, jetons INTEGER NOT NULL DEFAULT 0, close INTEGER NOT NULL DEFAULT 0, cree DATETIME, maj DATETIME)",
    // Les messages exactement comme l'API les a rendus : on les rejoue tels quels.
    "CREATE TABLE IF NOT EXISTS troop_messages (id INTEGER PRIMARY KEY AUTO_INCREMENT, conversation_id INTEGER NOT NULL, role VARCHAR(12) NOT NULL,
        contenu MEDIUMTEXT NOT NULL, modele VARCHAR(60) NOT NULL DEFAULT '', conso TEXT, cree DATETIME)",
    // L'onglet Questions : une ligne par chose demandée à Troop.
    "CREATE TABLE IF NOT EXISTS troop_questions (id INTEGER PRIMARY KEY AUTO_INCREMENT, conversation_id INTEGER, texte TEXT NOT NULL,
        parole TEXT, detail MEDIUMTEXT, humeur VARCHAR(20) NOT NULL DEFAULT 'content', statut VARCHAR(20) NOT NULL DEFAULT 'en_cours',
        genre VARCHAR(20) NOT NULL DEFAULT 'question', mission_id INTEGER, choix TEXT, sources TEXT, modele VARCHAR(60) NOT NULL DEFAULT '',
        cree DATETIME, maj DATETIME)",
    // Les missions de fond et leurs sous-agents.
    "CREATE TABLE IF NOT EXISTS troop_missions (id INTEGER PRIMARY KEY AUTO_INCREMENT, parent_id INTEGER, question_id INTEGER, conversation_id INTEGER,
        genre VARCHAR(30) NOT NULL DEFAULT 'sousagent', titre VARCHAR(255) NOT NULL DEFAULT '', consigne MEDIUMTEXT, params TEXT,
        statut VARCHAR(20) NOT NULL DEFAULT 'en_attente', progression INTEGER NOT NULL DEFAULT 0, etape VARCHAR(255) NOT NULL DEFAULT '',
        resultat MEDIUMTEXT, erreur TEXT, pid INTEGER, battement DATETIME, essais INTEGER NOT NULL DEFAULT 0, signale INTEGER NOT NULL DEFAULT 0,
        debut DATETIME, cree DATETIME, maj DATETIME)",
    // Ce que Troop propose de faire et que le PDG doit confirmer.
    "CREATE TABLE IF NOT EXISTS troop_actions (id INTEGER PRIMARY KEY AUTO_INCREMENT, question_id INTEGER, mission_id INTEGER,
        genre VARCHAR(30) NOT NULL, titre VARCHAR(255) NOT NULL DEFAULT '', params MEDIUMTEXT, statut VARCHAR(20) NOT NULL DEFAULT 'attente',
        resultat TEXT, signale INTEGER NOT NULL DEFAULT 0, cree DATETIME, maj DATETIME)",
    // Tout ce que le PDG sait : idées, décisions, faits, procédures, personnes, risques.
    "CREATE TABLE IF NOT EXISTS troop_memoire (id INTEGER PRIMARY KEY AUTO_INCREMENT, genre VARCHAR(20) NOT NULL, titre VARCHAR(255) NOT NULL,
        contenu TEXT, tags VARCHAR(255) NOT NULL DEFAULT '', source VARCHAR(40) NOT NULL DEFAULT 'voix', question_id INTEGER,
        archive INTEGER NOT NULL DEFAULT 0, cree DATETIME, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS troop_depots (id INTEGER PRIMARY KEY AUTO_INCREMENT, nom_complet VARCHAR(190) NOT NULL, compte VARCHAR(100) NOT NULL DEFAULT '',
        nom VARCHAR(100) NOT NULL DEFAULT '', description TEXT, langage VARCHAR(40) NOT NULL DEFAULT '', prive INTEGER NOT NULL DEFAULT 0,
        branche VARCHAR(100) NOT NULL DEFAULT 'main', pousse DATETIME, instantane DATETIME, instantane_sha VARCHAR(64) NOT NULL DEFAULT '',
        fichiers INTEGER NOT NULL DEFAULT 0, octets INTEGER NOT NULL DEFAULT 0, resume TEXT, audit MEDIUMTEXT, audit_maj DATETIME,
        jeton INTEGER NOT NULL DEFAULT 0, actif INTEGER NOT NULL DEFAULT 1, maj DATETIME)",
    // Les classes, fonctions, composants et tables trouvés dans les dépôts.
    "CREATE TABLE IF NOT EXISTS troop_classes (id INTEGER PRIMARY KEY AUTO_INCREMENT, depot VARCHAR(190) NOT NULL, fichier VARCHAR(500) NOT NULL,
        ligne INTEGER NOT NULL DEFAULT 0, nom VARCHAR(190) NOT NULL, genre VARCHAR(20) NOT NULL, langage VARCHAR(20) NOT NULL DEFAULT '',
        signature VARCHAR(500) NOT NULL DEFAULT '', resume TEXT)",
    // Les API : à quoi elles servent, où, où est la clé (jamais la clé elle-même).
    "CREATE TABLE IF NOT EXISTS troop_api (id INTEGER PRIMARY KEY AUTO_INCREMENT, nom VARCHAR(120) NOT NULL, hotes TEXT, base_url VARCHAR(500) NOT NULL DEFAULT '',
        role TEXT, depots TEXT, doc_url VARCHAR(500) NOT NULL DEFAULT '', cle_ou TEXT, etat TEXT, notes TEXT,
        lecture INTEGER NOT NULL DEFAULT 0, en_tete VARCHAR(100) NOT NULL DEFAULT 'Authorization', prefixe VARCHAR(40) NOT NULL DEFAULT 'Bearer',
        source VARCHAR(20) NOT NULL DEFAULT 'manuel', maj DATETIME)",
    // Le dossier du repreneur, chapitre par chapitre.
    "CREATE TABLE IF NOT EXISTS troop_dossier (id INTEGER PRIMARY KEY AUTO_INCREMENT, chapitre VARCHAR(80) NOT NULL, titre VARCHAR(255) NOT NULL,
        contenu MEDIUMTEXT, ordre INTEGER NOT NULL DEFAULT 0, maj DATETIME)",
];

const TR_INDEX = [
    "CREATE UNIQUE INDEX IF NOT EXISTS troop_regles_cle ON troop_regles (type, cle)",
    "CREATE INDEX IF NOT EXISTS troop_regles_hist_r ON troop_regles_hist (regle_id)",
    "CREATE INDEX IF NOT EXISTS troop_messages_c ON troop_messages (conversation_id)",
    "CREATE INDEX IF NOT EXISTS troop_questions_cree ON troop_questions (cree)",
    "CREATE INDEX IF NOT EXISTS troop_missions_statut ON troop_missions (statut)",
    "CREATE INDEX IF NOT EXISTS troop_missions_parent ON troop_missions (parent_id)",
    "CREATE INDEX IF NOT EXISTS troop_memoire_genre ON troop_memoire (genre)",
    "CREATE UNIQUE INDEX IF NOT EXISTS troop_depots_nom ON troop_depots (nom_complet)",
    "CREATE INDEX IF NOT EXISTS troop_classes_nom ON troop_classes (nom)",
    "CREATE INDEX IF NOT EXISTS troop_classes_depot ON troop_classes (depot)",
    "CREATE UNIQUE INDEX IF NOT EXISTS troop_api_nom ON troop_api (nom)",
    "CREATE UNIQUE INDEX IF NOT EXISTS troop_dossier_ch ON troop_dossier (chapitre)",
];

function tr_schema_a_jour(PDO $pdo): void {
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    try {
        $v = $pdo->query("SELECT val FROM troop_reglages WHERE cle = 'schema.version'")->fetchColumn();
        if ((int) $v === TR_SCHEMA_VERSION) return;
    } catch (Throwable $e) { /* première fois : la table n'existe pas encore */ }
    foreach (TR_TABLES as $sql) {
        if ($mysql) $sql .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        else $sql = str_replace('AUTO_INCREMENT', 'AUTOINCREMENT', $sql);
        $pdo->exec($sql);
    }
    foreach (TR_INDEX as $sql) {
        try { $pdo->exec($sql); } catch (Throwable $e) { /* déjà là (MySQL sans IF NOT EXISTS) */ }
    }
    require_once __DIR__ . '/caractere.php';
    tr_caractere_graine($pdo);
    $now = date('Y-m-d H:i:s');
    $pdo->prepare("DELETE FROM troop_reglages WHERE cle = 'schema.version'")->execute();
    $pdo->prepare("INSERT INTO troop_reglages (cle, val, secret, maj) VALUES ('schema.version', ?, 0, ?)")->execute([(string) TR_SCHEMA_VERSION, $now]);
}
