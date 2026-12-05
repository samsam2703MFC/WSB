# Trooper socle, lot 2 : le multi-clients — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** chaque donnée du socle appartient à un client, et un client ne voit jamais rien d'un autre ; les constantes de
L'Atelier By sortent du code.

**Architecture :** une colonne `client_id` sur chaque table `ai_tro_*` ; un client courant par requête, par sous-agent et
par tâche de fond (`tr_client()`) ; une **garde** dans `tr_q()` qui refuse toute requête sur une table de client sans
`client_id` (strict en test comme en ligne : mieux vaut une panne qu'une fuite) ; les insertions et mises à jour
ajoutent le client d'elles-mêmes. `client_id = 0` est réservé à la plateforme (ses réglages : clés Anthropic, ElevenLabs,
SMSAPI). Les fichiers vont dans `donnees/clients/<id>/`. Le PDG devient une vraie personne (profil `pdg`, libellé
« Dirigeant ») au lieu de la « personne 0 ».

**Tech Stack :** celui du lot 1 (PHP 8.3, PDO MariaDB / SQLite, scripts de test autonomes).

**Spec :** `docs/superpowers/specs/2026-12-04-trooper-socle-multi-clients-design.md` (sections 2 anti-objectifs, 5.1, 5.2,
5.5, 6 lot 2).

## Global Constraints

- Tout le lot 1 (en-tête des fichiers, secrets chiffrés, HTTPS, pas de tiret cadratin dans les écrans, commits en français).
- Aucune requête sur une table de client sans `client_id` ; aucune exception « pour aller vite » : la garde est stricte.
- Rien de L'Atelier By dans `trooper/src/` ni `trooper/public/` : ni nom, ni domaine, ni magasin, ni dépôt, ni police de
  la marque. Les tests (`trooper/tests/`) peuvent en garder dans leurs jeux de données.
- Le socle n'a pas encore de données en ligne (le Troop de consultant_BO sert le PDG jusqu'au lot 5) : le passage du
  schéma n'a qu'à garder les lignes d'essai du lot 1, au client 1.

## Review Focus

1. **Un sous-agent ou une tâche de fond lancés sans client** (vieille mission, cron) : refus net (« aucun client »), jamais
   le client 1 par défaut.
2. **Deux clients avec le même téléphone, le même nom de dépôt, la même clé de règle** : chacun sa ligne, aucun conflit
   d'index unique.
3. **Un identifiant d'un autre client passé à la main** (`questions.php?id=`, `affiche.php?id=`, confirmer une action) :
   404, comme une ligne qui n'existe pas.
4. **Les caches gardés en réglage** (`ds.cache`, `objectif.jour`, `cockpit.routes`, `modele.liste`) : propres à chaque
   client, jamais servis à un autre.
5. **Le cron sur plusieurs clients** : un client en panne (cockpit injoignable) n'empêche pas les rapports des autres.

---

## Plan des fichiers

```
trooper/src/client.php            NOUVEAU : client courant, garde, réglages de la plateforme
trooper/src/schema.php            tables des clients, colonne client_id partout, index, passage du lot 1
trooper/src/base.php              tr_q (garde), tr_inserer, tr_maj, tr_reglage*, tr_donnees
trooper/src/*.php, public/api/*.php   chaque requête porte le client
trooper/src/missions.php, bin/worker.php   le client des sous-agents et des tâches
trooper/src/acces.php, session.php        le PDG devient une personne
trooper/src/visuel.php, voix.php, depots.php   constantes changées en réglages du client
trooper/tests/garde_client.php, schema_clients.php, isolement.php, maison_hors_code.php   NOUVEAUX
```

---

### Task 1 : Le schéma des clients

**Files :**
- Modify : `trooper/src/schema.php`
- Create : `trooper/tests/schema_clients.php`, `trooper/tests/fixtures/schema_lot1.php` (le `TR_TABLES` du lot 1, figé)

**Interfaces :**
- Produces :
  - `ai_tro_clients (id INTEGER PRIMARY KEY AUTO_INCREMENT, nom VARCHAR(120) NOT NULL, slug VARCHAR(60) NOT NULL,
    statut VARCHAR(12) NOT NULL DEFAULT 'actif', langue_defaut VARCHAR(5) NOT NULL DEFAULT 'fr', budget_mois_eur VARCHAR(12)
    NOT NULL DEFAULT '0', cree DATETIME, maj DATETIME)`, index unique `slug`.
  - `ai_tro_societes (id …, client_id INTEGER NOT NULL, nom VARCHAR(120) NOT NULL, genre VARCHAR(12) NOT NULL DEFAULT 'autre',
    cree DATETIME)` — `genre` ∈ `reseau`, `erp`, `autre`.
  - `ai_tro_magasins (id …, client_id INTEGER NOT NULL, societe_id INTEGER, ref VARCHAR(40) NOT NULL DEFAULT '',
    nom VARCHAR(120) NOT NULL, actif INTEGER NOT NULL DEFAULT 1)`.
  - `const TR_TABLES_CLIENT` : toutes les tables `ai_tro_*` du lot 1 (les 17 de Troop + `ai_tro_connexions`) +
    `ai_tro_societes`, `ai_tro_magasins` ; chacune a `client_id INTEGER NOT NULL`.
  - `const TR_TABLES_PLATEFORME = ['ai_tro_clients']` (les lots 3 et 4 y ajoutent les leurs).
  - Index uniques avec le client : `ai_tro_reglages` clé primaire `(client_id, cle)` ; `ai_tro_regles (client_id, type, cle)` ;
    `ai_tro_depots (client_id, nom_complet)` ; `ai_tro_api (client_id, nom)` ; `ai_tro_dossier (client_id, chapitre)` ;
    `ai_tro_personnes (client_id, telephone)` ; `ai_tro_connexions (client_id, type, nom)` ; un index `(client_id)` sur les
    autres.
  - `tr_schema_clients(PDO $pdo): void` : sur une base du lot 1, ajoute `client_id` (valeur 1), refait les index, recrée
    `ai_tro_reglages` avec sa nouvelle clé primaire (copie des lignes ; les clés de la plateforme, voir Task 2, vont au
    client 0), crée le client 1 « Client 1 » s'il y a des lignes. `TR_SCHEMA_VERSION` = 10.

- [ ] **Step 1 : Le test qui échoue** — `schema_clients.php` :

```php
foreach (TR_TABLES_CLIENT as $t) ok("$t a client_id", in_array('client_id', $colonnes($t), true));
tr_inserer_brut('ai_tro_personnes', ['client_id' => 1, 'nom' => 'A', 'telephone' => '32470000001', 'profil' => 'pdg']);
tr_inserer_brut('ai_tro_personnes', ['client_id' => 2, 'nom' => 'B', 'telephone' => '32470000001', 'profil' => 'pdg']);
ok('même téléphone dans deux clients', (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_personnes') === 2);
// base du lot 1 (fixtures/schema_lot1.php) avec une mémoire et un réglage :
ok('passage du lot 1 : mémoire au client 1', tr_val_brut('SELECT client_id FROM ai_tro_memoire') == 1);
ok('le client 1 existe', tr_val_brut('SELECT nom FROM ai_tro_clients WHERE id = 1') === 'Client 1');
```

  (`tr_inserer_brut`, `tr_val_brut` : Task 2.)
- [ ] **Step 2 :** il échoue.
- [ ] **Step 3 :** implémenter le schéma et `tr_schema_clients` (SQLite et MariaDB : la recréation de `ai_tro_reglages`
  passe par une table neuve + copie + renommage, les deux moteurs).
- [ ] **Step 4 :** il passe.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : le schéma des clients (client_id partout)"`

---

### Task 2 : Le client courant et la garde des requêtes

**Files :**
- Create : `trooper/src/client.php`, `trooper/tests/garde_client.php`
- Modify : `trooper/src/base.php`, `trooper/src/tout.php`

**Interfaces :**
- Produces :
  - `tr_client(): int` — le client courant ; `LogicException('aucun client')` s'il n'est pas fixé.
  - `tr_client_fixer(int $id): void` — refuse un client absent ou `suspendu` (`RuntimeException`).
  - `tr_client_ligne(): array` — la ligne de `ai_tro_clients`.
  - `tr_clients_actifs(): array` — les ids, pour le cron.
  - `tr_garde_client(string $sql): void` — si `$sql` nomme une table de `TR_TABLES_CLIENT` (regex
    `\bai_tro_[a-z_]+\b`, `TR_TABLES_PLATEFORME` exceptées) sans contenir `client_id` : `LogicException('requête sans client : '
    . tr_couper($sql, 200))`. Mode par `TROOPER_GARDE_CLIENT` : `strict` (défaut), `journal` (écrit la requête dans
    `<donnees>/garde.log` et laisse passer : seulement pendant les tâches 3 et 4).
  - `tr_q()` appelle `tr_garde_client()` ; `tr_q_brut(string $sql, array $p = []): PDOStatement` (+ `tr_un_brut`,
    `tr_tous_brut`, `tr_val_brut`, `tr_inserer_brut`) : sans garde, pour la plateforme, le schéma, le passage du lot 5, et
    pour lire le client d'une mission.
  - `tr_inserer($table, $ligne)` ajoute `client_id => tr_client()` pour une table de client (refuse un `client_id` différent
    déjà dans `$ligne`) ; `tr_maj($table, $id, $ligne)` ajoute `AND client_id = ?`.
  - Réglages : `tr_reglage`, `tr_reglage_ecrire`, `tr_reglages_publics` lisent et écrivent ceux du client courant ;
    `tr_plateforme_reglage(string $cle, ?string $defaut = null): ?string` et
    `tr_plateforme_reglage_ecrire(string $cle, ?string $val, bool $secret = false): void` ceux du client 0.
    `const TR_REGLAGES_PLATEFORME` : `anthropic.cle`, `anthropic.cle_admin`, `anthropic.espace`, `anthropic.solde`,
    `anthropic.solde_le`, `voix.elevenlabs_cle`, `modele.liste` — leurs lecteurs (`tr_cle_anthropic` de `claude.php`,
    `credit.php`, `tr_cle_elevenlabs` de `voix.php`) passent à `tr_plateforme_reglage`. `sms.smsapi_cle` reste au client
    (ses SMS métier ; le lot 4 en fait sa connexion `smsapi`). `tr_reglage_ecrire` refuse une clé de
    `TR_REGLAGES_PLATEFORME` (`InvalidArgumentException`) : un client ne peut pas poser la clé de la plateforme.

- [ ] **Step 1 : Le test qui échoue** — `garde_client.php` :

```php
putenv('TROOPER_GARDE_CLIENT=strict');
$leve = function (callable $f) { try { $f(); return false; } catch (LogicException $e) { return true; } };
ok('sans client : refus', $leve(fn() => tr_client()));
tr_client_fixer(1);
ok('requête sans client refusée', $leve(fn() => tr_tous('SELECT * FROM ai_tro_memoire')));
ok('requête avec client admise', is_array(tr_tous('SELECT * FROM ai_tro_memoire WHERE client_id = ?', [tr_client()])));
ok('table de la plateforme admise', is_array(tr_tous('SELECT * FROM ai_tro_clients')));
$id = tr_inserer('ai_tro_memoire', ['genre' => 'idee', 'titre' => 'x', 'cree' => tr_maintenant()]);
ok('tr_inserer pose le client', tr_val_brut('SELECT client_id FROM ai_tro_memoire WHERE id = ?', [$id]) == 1);
tr_client_fixer(2); tr_maj('ai_tro_memoire', $id, ['titre' => 'pris']);
ok('tr_maj ne touche pas un autre client', tr_val_brut('SELECT titre FROM ai_tro_memoire WHERE id = ?', [$id]) === 'x');
tr_plateforme_reglage_ecrire('anthropic.cle', 'sk-ant-test-0000', true);
ok('clé de la plateforme hors des clients', tr_reglage('anthropic.cle') === null && tr_plateforme_reglage('anthropic.cle') === 'sk-ant-test-0000');
tr_q_brut("UPDATE ai_tro_clients SET statut = 'suspendu' WHERE id = 2");
ok('client suspendu refusé', (function () { try { tr_client_fixer(2); return false; } catch (RuntimeException $e) { return true; } })());
```

- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** il passe.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : le client courant et la garde des requêtes"`

---

### Task 3 : Le client dans chaque requête (première moitié)

**Files :** Modify : `trooper/src/{caractere,agent,claude,missions,outils,sms,voix,credit,memoire?,personnalisation}.php` et
`trooper/public/api/{parler,questions,memoire,etat,accueil,reglages,voix,ecoute,credit,caractere,dossier,analyse}.php`
(les fichiers qui existent ; la liste exacte vient de `grep -ln "ai_tro_" src public`).

**Interfaces :** Consumes : `tr_client()`, `tr_q`, `tr_inserer`, `tr_maj` (Task 2).

- [ ] **Step 1 : La mesure** — lancer la suite avec `TROOPER_GARDE_CLIENT=journal` et un client 1 fixé dans les tests
  (`outils_test.php` : `tr_test_config()` crée le client 1 et le fixe) ; lister `garde.log` par fichier d'origine.
- [ ] **Step 2 :** pour chaque requête des fichiers de cette tâche : `WHERE … AND client_id = ?` (ou `WHERE client_id = ?`),
  jointures comprises (`a.client_id = ? AND b.client_id = a.client_id`), sous-requêtes comprises.
- [ ] **Step 3 :** la suite en mode `journal` : plus aucune ligne de `garde.log` venant de ces fichiers ; tous les tests verts.
- [ ] **Step 4 : Commit** — `git commit -am "Trooper socle : le client dans les requêtes (conversations, questions, missions, outils)"`

---

### Task 4 : Le client dans chaque requête (seconde moitié), garde stricte

**Files :** Modify : `trooper/src/{acces,session,formation_postes,rapports,rapports_cockpit,controles_auto,jauges,depots,visuel,facebook,mediatheque,connexions}.php`,
`trooper/public/api/{admin,connexion,depots,affiche}.php`, `trooper/tests/outils_test.php` (mode `strict` par défaut).

- [ ] **Step 1 :** même méthode qu'à la Task 3 pour ces fichiers.
- [ ] **Step 2 :** passer tous les tests en `TROOPER_GARDE_CLIENT=strict` ; `garde.log` vide ; le mode `journal` reste
  documenté dans `CLAUDE.md` pour le diagnostic, jamais posé en ligne.
- [ ] **Step 3 :** la suite verte en strict.
- [ ] **Step 4 : Commit** — `git commit -am "Trooper socle : le client dans toutes les requêtes, garde stricte"`

---

### Task 5 : Le PDG devient une personne

**Files :** Modify : `trooper/src/acces.php` (`tr_moi`, `tr_est_pdg`, libellés des profils), `trooper/src/session.php`,
`trooper/src/schema.php` (passage), `trooper/public/admin/admin.js` (libellé), `trooper/tests/acces.php`

**Interfaces :**
- Produces :
  - Les profils gardent leurs identifiants (`pdg`, `consultant`, `franchise`) ; le libellé de `pdg` devient « Dirigeant ».
  - `tr_dirigeant(): array` — la première personne active de profil `pdg` du client (id le plus bas) ; `RuntimeException`
    s'il n'y en a pas.
  - `tr_moi()` : sans session (accès fermé, porte provisoire du lot 1) = `tr_dirigeant()`, plus jamais `id = 0`.
  - Passage : chaque `personne_id = 0` d'un client devient l'id de son dirigeant (créé « Dirigeant », téléphone du premier
    numéro du réglage `acces.pdg`, s'il manque).
- [ ] **Step 1 : Le test qui échoue** (dans `acces.php`) :

```php
ok('sans session, c\'est le dirigeant du client', tr_moi()['id'] === tr_dirigeant()['id'] && tr_moi()['id'] > 0);
ok('plus aucune ligne à la personne 0', (int) tr_val('SELECT COUNT(*) FROM ai_tro_questions WHERE client_id = ? AND personne_id = 0', [tr_client()]) === 0);
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter (chaque `personne_id = 0` / `=== 0` du code devient `tr_est_pdg(...)` ou
  l'id du dirigeant). **Step 4 :** la suite verte.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : le dirigeant est une personne de son client"`

---

### Task 6 : Les fichiers, les sous-agents et les tâches de fond portent leur client

**Files :** Modify : `trooper/src/base.php` (`tr_donnees`), `trooper/src/missions.php` (lancement, `tr_worker`, `tr_tache`),
`trooper/bin/worker.php`, `trooper/src/rapports.php`, `trooper/src/visuel.php` (`fonts.conf` par client),
`trooper/public/api/affiche.php`, `trooper/docker/cron`

**Interfaces :**
- Produces :
  - `tr_donnees(string $sous = ''): string` → `<donnees>/clients/<tr_client()>/<sous>` ; `tr_donnees_plateforme(string $sous = ''): string`
    → `<donnees>/plateforme/<sous>` ; la clé maîtresse reste dans `tr_dossier_cles()` (lot 1).
  - `worker.php <mission_id>` : lit `client_id` de la mission par `tr_val_brut`, `tr_client_fixer`, puis `tr_worker` ;
    mission sans client ou client suspendu : la mission passe en `erreur` (« client absent ou suspendu »).
  - `worker.php <tache> [<client_id>]` : `rapports` sans client = boucle sur `tr_clients_actifs()`, chaque client dans un
    `try` (l'échec de l'un est écrit dans son journal, les autres continuent) ; `mots`, `diag`, `visuel` exigent le client.
  - `tr_tache_lancer(string $nom)` passe `tr_client()` en second argument.
- [ ] **Step 1 : Le test qui échoue** (dans `isolement.php`, Task 8, ou d'abord dans `rapports.php`) :

```php
ok('photo rangée chez son client', str_contains(tr_photo_ranger($jpeg), '/clients/1/photos/'));
ok('une affiche du client 1 en 404 pour le client 2', $get('/api/affiche.php?id=' . $aid . '&f=png', $cookieClient2)[0] === 404);
ok('cron : le client 2 en panne n\'arrête pas le 1', str_contains($sortieCron, 'client 1 : rapports'));
ok('mission sans client : erreur', tr_val_brut('SELECT statut FROM ai_tro_missions WHERE id = ?', [$sansClient]) === 'erreur');
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** la suite verte.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : fichiers, sous-agents et tâches de fond par client"`

---

### Task 7 : La maison sort du code

**Files :** Modify : `trooper/src/visuel.php`, `trooper/src/voix.php`, `trooper/src/depots.php`, `trooper/src/controles_auto.php`,
`trooper/src/jauges.php`, `trooper/src/rapports_cockpit.php`, `trooper/public/admin/admin.js` (une section « Maison » dans
Réglages : les réglages ci-dessous, en textes simples) ; Delete : `trooper/visuel/polices/`, `trooper/visuel/modeles/` ;
Create : `trooper/tests/maison_hors_code.php`

**Interfaces :**
- Produces (réglages du client, JSON quand c'est une liste) :
  - `visuel.polices` : `[{"famille": "…", "fichier": "…otf"}]`, fichiers dans `tr_donnees('polices')` (remplace `TR_DS_POLICES`
    et `trooper/visuel/polices`) ; `fonts.conf` du rendu écrit par client.
  - `visuel.sites` : hôtes admis pour les images (remplace `TR_VISUEL_SITES`).
  - `visuel.modeles` : les modèles éprouvés, fichiers SVG dans `tr_donnees('modeles')` (remplace `TR_VISUEL_MODELES` et
    `trooper/visuel/modeles`).
  - `ecoute.mots_maison` (remplace `TR_ECOUTE_MOTS`, sauf « Troop », « Trooper », « SMSAPI », « ElevenLabs » qui restent
    communs) et `ecoute.sources` : `[{"connexion": "cockpit", "chemin": "/stores", "champ": "nom", "priorite": 2}]`
    (remplace `TR_ECOUTE_SOURCES`).
  - `depots.connus` (remplace `TR_DEPOTS_CONNUS` ; au lot 4 il passe dans la connexion GitHub).
  - Ce qui est le logiciel du cockpit (pas les données de L'Atelier By) reste dans le code, mais ne s'applique qu'à un
    client qui a la connexion `cockpit` : `TR_CONTROLES_GRAINE`, `TR_JAUGES_DEFAUT`, `TR_RAPPORT_BLOCS`, `TR_BLOCS_KPI`,
    `TR_COCKPIT_ROUTES` (`tr_a_connexion('cockpit')` avant de semer ou de citer).
  - Le caractère commun (`TR_REGLES` v1 et `TR_CARACTERE_AJOUTS`) reste le modèle commun de Troop ; il ne nomme aucune
    entreprise.
  - Les postes et leurs fiches : inchangés dans ce lot (la version 0 neutre est au lot 4).
- [ ] **Step 1 : Le test qui échoue** — `maison_hors_code.php` (statique sur `src/` et `public/`, puis un cas réel) :

```php
foreach (['atelierby', "L'Atelier", 'Atelier By', 'Halle', 'Waterloo', 'samsam2703', 'ThaiZu', 'Gotham', 'Vank', 'Playwrite', 'Ruby'] as $mot)
    ok("aucun « $mot » dans le code", $trouves($mot) === [], implode(', ', $trouves($mot)));
ok('plus de polices dans le dépôt', !is_dir(dirname(__DIR__) . '/visuel/polices'));
ok('sans polices réglées, le design system le dit', str_contains(tr_outil_executer('design_system_visuels', [], $ctx)[0], 'aucune police'));
ok('client sans cockpit : aucun contrôle de départ semé', (int) tr_val('SELECT COUNT(*) FROM ai_tro_controles WHERE client_id = ?', [tr_client()]) === 0);
```

  (Les portraits, danses et icônes de `public/` sont les dessins de Troop, pas de la marque : un mot trouvé dans un SVG
  se corrige dans le titre du SVG s'il nomme la marque, sinon il entre dans la liste blanche du test avec sa raison.)
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter ; les valeurs d'aujourd'hui (polices, sites, modèles, mots, sources,
  dépôts) ne sont écrites nulle part dans WSB : c'est l'export du lot 5 qui les apporte au client n°1.
- [ ] **Step 4 :** la suite verte (les tests sèment leurs propres polices et modèles d'essai dans `tests/fixtures/`).
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : polices, sites, modèles, mots et dépôts deviennent des réglages du client"`

---

### Task 8 : La preuve de l'isolement

**Files :** Create : `trooper/tests/isolement.php`

**Interfaces :** Consumes : tout ce qui précède ; `outils_test.php` (`tr_test_config`, `tr_test_serveur`).

- [ ] **Step 1 : Le test** — deux clients (A, B), chacun un dirigeant et un franchisé, chacun une connexion `cockpit` vers
  deux faux cockpits différents (ports 18950 et 18951). Les mêmes questions posées dans les deux par le faux Claude, une
  mission avec sous-agents dans chacun, une mémoire, une affiche, un réglage secret. Puis, depuis A :

```php
ok('questions : rien de B', !array_intersect($idsQuestions(A), $idsQuestions(B)) && $liste(A) === $propres(A));
ok('mémoire : la recherche ne trouve pas B', !str_contains($chercher(A, 'secret-de-B'), 'secret-de-B'));
ok('le sous-agent de A a lu le cockpit de A', $journalCockpit(18950) !== [] && !$aLu(18951, A));
ok('affiche de B : 404 pour A', $get(A, '/api/affiche.php?id=' . $afficheB)[0] === 404);
ok('confirmer une action de B : 404', $post(A, '/api/questions.php', ['op' => 'confirmer', 'id' => $actionB])[0] === 404);
ok('réglages de A sans ceux de B', !array_key_exists('cle.de.b', $etat(A)['reglages'] ?? []));
ok('cache du design system par client', tr_reglage_de(A, 'ds.cache') !== tr_reglage_de(B, 'ds.cache'));
ok('aucune requête hors garde', !is_file($donnees . '/garde.log'));
```
- [ ] **Step 2 :** le lancer ; corriger chaque fuite là où elle est (pas dans le test).
- [ ] **Step 3 :** la suite complète verte.
- [ ] **Step 4 : Commit** — `git commit -am "Trooper socle : test d'isolement à deux clients"`
