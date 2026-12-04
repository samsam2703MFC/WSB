<?php
// ============================================================================
//  Trooper — le schéma du lot 1 (TR_SCHEMA_VERSION 9), figé pour le test du passage au lot 2 (tests/schema_clients.php) :
//  les tables, les colonnes ajoutées après coup et les index de src/schema.php au commit 39cca61, tels quels (sans les
//  commentaires). À ne jamais mettre à jour : c'est la base d'hier, celle qu'on fait passer au schéma d'aujourd'hui.
//  Chargé avant src/tout.php (ni TROOPER ni fonction du socle ici).
// ============================================================================
declare(strict_types=1);

const TR_LOT1_TABLES = [
    "CREATE TABLE IF NOT EXISTS ai_tro_reglages (cle VARCHAR(120) PRIMARY KEY, val MEDIUMTEXT, secret INTEGER NOT NULL DEFAULT 0, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_regles (id INTEGER PRIMARY KEY AUTO_INCREMENT, type VARCHAR(20) NOT NULL, cle VARCHAR(80) NOT NULL,
        libelle VARCHAR(120) NOT NULL DEFAULT '', texte TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1, actif INTEGER NOT NULL DEFAULT 1,
        ordre INTEGER NOT NULL DEFAULT 0, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_regles_hist (id INTEGER PRIMARY KEY AUTO_INCREMENT, regle_id INTEGER NOT NULL, type VARCHAR(20) NOT NULL,
        cle VARCHAR(80) NOT NULL, libelle VARCHAR(120) NOT NULL DEFAULT '', texte TEXT NOT NULL, actif INTEGER NOT NULL DEFAULT 1,
        version INTEGER NOT NULL, version_globale INTEGER NOT NULL, auteur VARCHAR(40) NOT NULL DEFAULT '', raison TEXT, quand DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_conversations (id INTEGER PRIMARY KEY AUTO_INCREMENT, type VARCHAR(20) NOT NULL DEFAULT 'troop',
        titre VARCHAR(200) NOT NULL DEFAULT '', systeme MEDIUMTEXT, outils_empreinte VARCHAR(64) NOT NULL DEFAULT '',
        caractere_version INTEGER NOT NULL DEFAULT 0, jetons INTEGER NOT NULL DEFAULT 0, close INTEGER NOT NULL DEFAULT 0, cree DATETIME, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_messages (id INTEGER PRIMARY KEY AUTO_INCREMENT, conversation_id INTEGER NOT NULL, role VARCHAR(12) NOT NULL,
        contenu MEDIUMTEXT NOT NULL, modele VARCHAR(60) NOT NULL DEFAULT '', conso TEXT, cree DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_questions (id INTEGER PRIMARY KEY AUTO_INCREMENT, conversation_id INTEGER, texte TEXT NOT NULL,
        parole TEXT, detail MEDIUMTEXT, humeur VARCHAR(20) NOT NULL DEFAULT 'content', statut VARCHAR(20) NOT NULL DEFAULT 'en_cours',
        genre VARCHAR(20) NOT NULL DEFAULT 'question', mission_id INTEGER, choix TEXT, sources TEXT, modele VARCHAR(60) NOT NULL DEFAULT '',
        cree DATETIME, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_missions (id INTEGER PRIMARY KEY AUTO_INCREMENT, parent_id INTEGER, question_id INTEGER, conversation_id INTEGER,
        genre VARCHAR(30) NOT NULL DEFAULT 'sousagent', titre VARCHAR(255) NOT NULL DEFAULT '', consigne MEDIUMTEXT, params TEXT,
        statut VARCHAR(20) NOT NULL DEFAULT 'en_attente', progression INTEGER NOT NULL DEFAULT 0, etape VARCHAR(255) NOT NULL DEFAULT '',
        resultat MEDIUMTEXT, erreur TEXT, pid INTEGER, battement DATETIME, essais INTEGER NOT NULL DEFAULT 0, signale INTEGER NOT NULL DEFAULT 0,
        debut DATETIME, cree DATETIME, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_actions (id INTEGER PRIMARY KEY AUTO_INCREMENT, question_id INTEGER, mission_id INTEGER,
        genre VARCHAR(30) NOT NULL, titre VARCHAR(255) NOT NULL DEFAULT '', params MEDIUMTEXT, statut VARCHAR(20) NOT NULL DEFAULT 'attente',
        resultat TEXT, signale INTEGER NOT NULL DEFAULT 0, cree DATETIME, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_memoire (id INTEGER PRIMARY KEY AUTO_INCREMENT, genre VARCHAR(20) NOT NULL, titre VARCHAR(255) NOT NULL,
        contenu TEXT, tags VARCHAR(255) NOT NULL DEFAULT '', source VARCHAR(40) NOT NULL DEFAULT 'voix', question_id INTEGER,
        archive INTEGER NOT NULL DEFAULT 0, cree DATETIME, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_depots (id INTEGER PRIMARY KEY AUTO_INCREMENT, nom_complet VARCHAR(190) NOT NULL, compte VARCHAR(100) NOT NULL DEFAULT '',
        nom VARCHAR(100) NOT NULL DEFAULT '', description TEXT, langage VARCHAR(40) NOT NULL DEFAULT '', prive INTEGER NOT NULL DEFAULT 0,
        branche VARCHAR(100) NOT NULL DEFAULT 'main', pousse DATETIME, instantane DATETIME, instantane_sha VARCHAR(64) NOT NULL DEFAULT '',
        fichiers INTEGER NOT NULL DEFAULT 0, octets INTEGER NOT NULL DEFAULT 0, resume TEXT, audit MEDIUMTEXT, audit_maj DATETIME,
        jeton INTEGER NOT NULL DEFAULT 0, actif INTEGER NOT NULL DEFAULT 1, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_classes (id INTEGER PRIMARY KEY AUTO_INCREMENT, depot VARCHAR(190) NOT NULL, fichier VARCHAR(500) NOT NULL,
        ligne INTEGER NOT NULL DEFAULT 0, nom VARCHAR(190) NOT NULL, genre VARCHAR(20) NOT NULL, langage VARCHAR(20) NOT NULL DEFAULT '',
        signature VARCHAR(500) NOT NULL DEFAULT '', resume TEXT)",
    "CREATE TABLE IF NOT EXISTS ai_tro_api (id INTEGER PRIMARY KEY AUTO_INCREMENT, nom VARCHAR(120) NOT NULL, hotes TEXT, base_url VARCHAR(500) NOT NULL DEFAULT '',
        role TEXT, depots TEXT, doc_url VARCHAR(500) NOT NULL DEFAULT '', cle_ou TEXT, etat TEXT, notes TEXT,
        lecture INTEGER NOT NULL DEFAULT 0, en_tete VARCHAR(100) NOT NULL DEFAULT 'Authorization', prefixe VARCHAR(40) NOT NULL DEFAULT 'Bearer',
        source VARCHAR(20) NOT NULL DEFAULT 'manuel', maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_dossier (id INTEGER PRIMARY KEY AUTO_INCREMENT, chapitre VARCHAR(80) NOT NULL, titre VARCHAR(255) NOT NULL,
        contenu MEDIUMTEXT, ordre INTEGER NOT NULL DEFAULT 0, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_personnes (id INTEGER PRIMARY KEY AUTO_INCREMENT, nom VARCHAR(120) NOT NULL, telephone VARCHAR(20) NOT NULL,
        profil VARCHAR(20) NOT NULL, realm VARCHAR(20) NOT NULL DEFAULT '', erp_id VARCHAR(40) NOT NULL DEFAULT '', magasins TEXT, fonctions_plus TEXT,
        fonctions_moins TEXT, budget_jour VARCHAR(12), actif INTEGER NOT NULL DEFAULT 1, note VARCHAR(500) NOT NULL DEFAULT '',
        derniere_connexion DATETIME, cree DATETIME, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_sessions (id INTEGER PRIMARY KEY AUTO_INCREMENT, personne_id INTEGER NOT NULL, empreinte VARCHAR(64) NOT NULL,
        realm VARCHAR(20) NOT NULL, jeton TEXT, renouvellement TEXT, jeton_expire INTEGER NOT NULL DEFAULT 0, expire DATETIME, cree DATETIME, vu DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_savoir (id INTEGER PRIMARY KEY AUTO_INCREMENT, poste VARCHAR(40) NOT NULL, genre VARCHAR(10) NOT NULL,
        champ VARCHAR(30) NOT NULL DEFAULT '', texte TEXT NOT NULL, raison VARCHAR(500) NOT NULL DEFAULT '', source VARCHAR(20) NOT NULL DEFAULT 'pdg',
        statut VARCHAR(12) NOT NULL DEFAULT 'propose', partage INTEGER NOT NULL DEFAULT 0, question_id INTEGER, cree DATETIME, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_controles (id INTEGER PRIMARY KEY AUTO_INCREMENT, poste VARCHAR(40) NOT NULL, question VARCHAR(200) NOT NULL,
        source VARCHAR(12) NOT NULL DEFAULT 'cockpit', chemin VARCHAR(300) NOT NULL, champ VARCHAR(120) NOT NULL DEFAULT '', operateur VARCHAR(10) NOT NULL,
        liste VARCHAR(120) NOT NULL DEFAULT '', groupe VARCHAR(60) NOT NULL DEFAULT '', filtre VARCHAR(200) NOT NULL DEFAULT '',
        valeur VARCHAR(120) NOT NULL DEFAULT '', heure VARCHAR(5) NOT NULL DEFAULT '', actif INTEGER NOT NULL DEFAULT 0,
        si_oui_action VARCHAR(14) NOT NULL DEFAULT 'rien', si_oui_dest VARCHAR(10) NOT NULL DEFAULT 'pdg', si_oui_numero VARCHAR(20) NOT NULL DEFAULT '', si_oui_message VARCHAR(300) NOT NULL DEFAULT '',
        si_non_action VARCHAR(14) NOT NULL DEFAULT 'rien', si_non_dest VARCHAR(10) NOT NULL DEFAULT 'pdg', si_non_numero VARCHAR(20) NOT NULL DEFAULT '', si_non_message VARCHAR(300) NOT NULL DEFAULT '',
        dernier MEDIUMTEXT, dernier_le DATETIME, cree DATETIME, maj DATETIME)",
    "CREATE TABLE IF NOT EXISTS ai_tro_connexions (id INTEGER PRIMARY KEY AUTO_INCREMENT, type VARCHAR(20) NOT NULL,
        nom VARCHAR(120) NOT NULL DEFAULT '', url VARCHAR(500) NOT NULL, config TEXT, secret TEXT, actif INTEGER NOT NULL DEFAULT 1, maj DATETIME)",
];

const TR_LOT1_COLONNES = [
    ['ai_tro_conversations', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    ['ai_tro_questions', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    ['ai_tro_actions', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    ['ai_tro_missions', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    ['ai_tro_memoire', 'personne_id', 'INTEGER NOT NULL DEFAULT 0'],
    ['ai_tro_questions', 'role', "VARCHAR(40) NOT NULL DEFAULT ''"],
    ['ai_tro_questions', 'bilan', 'INTEGER'],
];

const TR_LOT1_INDEX = [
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
    "CREATE UNIQUE INDEX IF NOT EXISTS ai_tro_connexions_type ON ai_tro_connexions (type)",
];

/** Une base du lot 1 telle que tr_schema_a_jour du lot 1 la laissait, sans la graine du caractère : les tables, puis les
 *  colonnes ajoutées après coup, puis les index, et la version 9 dans les réglages. SQLite (les tests) ou MariaDB. */
function tr_lot1_base(PDO $pdo): void {
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    foreach (TR_LOT1_TABLES as $sql) {
        if ($mysql) $sql .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        else $sql = str_replace('AUTO_INCREMENT', 'AUTOINCREMENT', $sql);
        $pdo->exec($sql);
    }
    foreach (TR_LOT1_COLONNES as [$t, $c, $def]) $pdo->exec("ALTER TABLE $t ADD COLUMN $c $def");
    foreach (TR_LOT1_INDEX as $sql) $pdo->exec($sql);
    $pdo->prepare("INSERT INTO ai_tro_reglages (cle, val, secret, maj) VALUES ('schema.version', '9', 0, ?)")->execute(['2026-12-04 00:00:00']);
}
