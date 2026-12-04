# Trooper socle, lot 5 : le passage du client n°1 — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Précondition :** le protocole TF Buddy ↔ Trooper est en service (projet à part, après le lot 4) : la connexion `tfbuddy`
existe et remet `erp_mes_magasins` et `mediatheque_erp` en service. Sans lui, ce lot ne démarre pas.

**Goal :** L'Atelier By et TF Buddy (client n°1) passent sur le socle avec tout ce que Troop sait, sans perte pour le PDG ;
l'ancien Troop renvoie vers la nouvelle adresse et reste lisible 30 jours.

**Architecture :** consultant_BO exporte Troop dans une archive : toutes les lignes `ai_tro_*`, le dossier de données, et
ce qui était écrit dans le code et devient donnée du client (polices, sites, modèles, mots, sources, dépôts, thème,
fiches d'aujourd'hui des postes). Les secrets y sont scellés pour le socle (`sodium_crypto_box_seal` avec sa clé
publique) : l'archive voyage de serveur à serveur sans clé lisible. Le socle importe l'archive dans un client, renumérote
les identifiants, rechiffre les secrets avec sa clé maîtresse, compare les comptes. La même commande sert à la copie à
blanc et à la copie finale (`--remplacer`). Puis l'ancien Troop passe en lecture seule et `/trooper/` renvoie au socle.

**Tech Stack :** PHP 8.3 (socle) et PHP du serveur du cockpit (consultant_BO, ≥ 8.1), libsodium, `tar`, `scp` entre serveurs.

**Spec :** `docs/superpowers/specs/2026-12-04-trooper-socle-multi-clients-design.md` (sections 2 objectif 5 et anti-objectifs,
5.7, 5.9, 6 lot 5).

## Global Constraints

- Tout ce que disent les lots 1 à 4.
- Aucune clé en clair dans l'archive, dans un journal, dans git ou dans une conversation ; l'archive vit sur les serveurs
  (droits 0600) et est effacée après la bascule.
- consultant_BO : règles du dépôt (`erp_cles.php` seul accès aux clés ; tests bloquants ; PR dans la branche par défaut,
  puis avance rapide de la branche de déploiement avec sa ligne dans `shared/deploy.trigger`).
- L'export ne modifie rien dans la base du cockpit (lecture seule), sauf la marque de lecture seule de la Task 5.
- Rien n'est retiré de consultant_BO dans ce lot : le retrait de l'ancien Troop est une étape à part, avec l'accord du PDG,
  après 30 jours.

## Review Focus

1. **Une question posée sur l'ancien Troop entre la copie à blanc et la bascule** : la copie finale la reprend (elle refait
   tout, `--remplacer`), aucune n'est perdue.
2. **Les références croisées** (message → conversation, question → mission, action → question, mission → parent, savoir →
   question) : toutes pointent vers les nouvelles lignes du client n°1, aucune vers une ligne d'un autre client.
3. **La « personne 0 » de Troop** (le PDG) : devient le dirigeant du client n°1, et ses questions, sa mémoire, ses missions
   le suivent.
4. **Un fichier manquant ou abîmé dans l'archive** (empreinte sha256 fausse) : l'import s'arrête avant d'écrire, il dit lequel.
5. **Le téléphone installé** : l'ancienne appli ouvre une page qui dit la nouvelle adresse et comment réinstaller, pas une
   erreur.

---

## Plan des fichiers

```
consultant_BO/trooper/bin/exporter_socle.php     NOUVEAU : l'archive
consultant_BO/trooper/tests/exporter_socle.php   NOUVEAU
consultant_BO/trooper/src/base.php               lecture seule (TROOPER_LECTURE_SEULE)
consultant_BO/shared/bin/deploy.sh               /trooper/ renvoie au socle ; l'ancien à /trooper-ancien/
WSB/trooper/bin/cle_publique.php                 NOUVEAU : la clé publique du socle pour sceller
WSB/trooper/bin/importer_client.php              NOUVEAU : l'import
WSB/trooper/bin/rejouer.php                      NOUVEAU : rejouer des questions anciennes
WSB/trooper/tests/importer_client.php, rejouer.php   NOUVEAUX
WSB/trooper/docs/PASSAGE.md                      NOUVEAU : le déroulé, commande par commande
```

## Le format de l'archive (partagé par les Tasks 1 et 2)

`troop-<AAAAMMJJ-HHMM>.tar.gz` contenant :

- `manifeste.json` : `{"format": 1, "cree": "…", "source": "consultant_BO <sha>", "tables": {"ai_tro_<t>": <nombre de
  lignes>}, "fichiers": {"<chemin>": "<sha256>"}, "reglages_secrets": [<clés>]}`.
- `tables/ai_tro_<t>.jsonl` : une ligne JSON par ligne de table, colonnes telles quelles (`ai_tro_sessions` exclue : chacun
  se reconnectera par SMS).
- `donnees/…` : le dossier de données de Troop (`photos/`, `affiches/`, journaux ; pas les instantanés des dépôts, que le
  socle refait par GitHub).
- `maison/reglages.json` : les réglages du client faits des constantes d'aujourd'hui — `visuel.polices`, `visuel.sites`,
  `visuel.modeles`, `ecoute.mots_maison`, `ecoute.sources`, `depots.connus` (→ connexion `github`), `theme` (les variables
  CSS de `public/trooper/app.css`, `admin/admin.css` et des couleurs de `graphique.js` ; nom « Troop », nom court « Troop »).
- `maison/fichiers/` : polices (`visuel/polices/*`, `public/trooper/fonts/*`), modèles (`visuel/modeles/*`), icônes et logo
  de l'appli (`public/trooper/troop-*.png`).
- `maison/fiches.jsonl` : les fiches d'aujourd'hui des 12 postes (`TR_FICHES`, `TR_FICHE_HUMEURS`,
  `TR_FICHE_COMPETENCES`, `TR_FICHE_CONTROLES`, `TR_FICHE_RAPPORTS`) en lignes `ai_tro_savoir` (`genre` `fiche`,
  `statut` `valide`, `source` `origine`), seulement pour les champs que le PDG n'a pas déjà changés (une ligne validée
  existe déjà pour ce poste et ce champ : elle prime).
- `secrets.json` : `{"<nom>": "<base64 de sodium_crypto_box_seal(valeur, clé publique du socle)>"}` — les réglages secrets
  de Troop, et les clés d'`erp_cles` dont le client n°1 a besoin (`smsapi_token`, `github_token`), lues par `erpCle()`.

---

### Task 1 : consultant_BO — l'export

**Files :**
- Create : `consultant_BO/trooper/bin/exporter_socle.php`, `consultant_BO/trooper/tests/exporter_socle.php`
- Modify : `consultant_BO/trooper/CLAUDE.md` (une règle « Le passage vers le socle »)

**Interfaces :**
- Produces : `php trooper/bin/exporter_socle.php --cle-publique <fichier> --sortie <archive.tar.gz>` — écrit l'archive
  (0600) au format ci-dessus ; affiche le manifeste résumé (tables et comptes) ; ne lit la base qu'en lecture.
  `exporter_socle_tables(PDO $pdo): array`, `exporter_socle_maison(): array`, `exporter_socle_secrets(string $clePublique): array`.
- [ ] **Step 1 : Le test qui échoue** — `consultant_BO/trooper/tests/exporter_socle.php` (SQLite, lignes d'essai dans
  chaque table, un réglage secret, une paire de clés de test `sodium_crypto_box_keypair()`) :

```php
$m = json_decode($lire('manifeste.json'), true);
ok('chaque table comptée', $m['tables']['ai_tro_questions'] === 3 && !isset($m['tables']['ai_tro_sessions']));
ok('lignes = manifeste', count(file($dossier . '/tables/ai_tro_questions.jsonl')) === 3);
ok('aucun secret en clair', !str_contains($toutLeTexteDeLArchive, 'cle-smsapi-de-test'));
ok('le secret s\'ouvre avec la clé du socle', sodium_crypto_box_seal_open(base64_decode($secrets['sms.smsapi_cle']), $paire) === 'cle-smsapi-de-test');
ok('empreintes justes', $toutesLesEmpreintesJustes($m));
ok('la maison : polices et thème', isset($maison['visuel.polices'], $maison['theme']['couleurs']));
ok('une fiche changée par le PDG n\'est pas écrasée', !$ficheOrigineExportee('directeur-financier', 'mission'));
ok('la base n\'a pas changé', $empreinteBaseAvant === $empreinteBaseApres);
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** il passe ; `php shared/bin/tests_noms_globaux.php` et
  `php shared/bin/test_chargement.php` verts.
- [ ] **Step 5 : Commit** (consultant_BO) — `git commit -am "Troop : export vers le socle Trooper (archive scellée)"`

---

### Task 2 : WSB — l'import dans un client

**Files :**
- Create : `trooper/bin/cle_publique.php`, `trooper/bin/importer_client.php`, `trooper/tests/importer_client.php`
- Modify : `trooper/src/secrets.php` (paire de clés de scellement)

**Interfaces :**
- Produces :
  - `tr_cle_scellement(): array` → `[publique, paire]`, paire gardée dans `<cles>/scellement.key` (0600) ;
    `php bin/cle_publique.php` écrit la clé publique (base64) sur la sortie, rien d'autre.
  - `php bin/importer_client.php --archive <f> --client <id> --remplacer [--a-blanc]` :
    1. vérifie le format et chaque empreinte (arrêt avant toute écriture sinon) ;
    2. `--remplacer` : efface toutes les lignes du client `<id>` dans `TR_TABLES_CLIENT` et son dossier de données (le
       client lui-même, ses sociétés, sa connexion et sa console restent) ;
    3. insère table par table dans l'ordre des références (`ai_tro_personnes`, `ai_tro_conversations`, `ai_tro_messages`,
       `ai_tro_missions`, `ai_tro_questions`, `ai_tro_actions`, `ai_tro_memoire`, `ai_tro_savoir`, `ai_tro_controles`,
       `ai_tro_regles`, `ai_tro_regles_hist`, `ai_tro_depots`, `ai_tro_classes`, `ai_tro_api`, `ai_tro_dossier`,
       `ai_tro_reglages`), `client_id = <id>`, identifiants neufs, chaque référence traduite par la table de
       correspondance de sa table d'origine ; les références qui tournent en rond
       (`ai_tro_missions.question_id` ↔ `ai_tro_questions.mission_id`, `ai_tro_missions.parent_id`) sont insérées vides
       puis remplies dans une seconde passe ; `personne_id = 0` → le dirigeant du client (créé s'il manque, téléphone du
       premier numéro du réglage `acces.pdg`) ; colonnes disparues (`realm`, `erp_id`) ignorées ;
    4. réglages de `maison/reglages.json` et fichiers de `maison/fichiers/` dans `tr_donnees()` du client ; `depots.connus`
       et `github_token` → connexion `github` ; `sms.smsapi_cle` (à défaut `smsapi_token` d'`erp_cles`) et
       les autres `sms.*` → connexion `smsapi` (le lot 4 les y a mis) ;
    5. secrets ouverts par `sodium_crypto_box_seal_open` et réécrits par `tr_reglage_ecrire(…, true)` ou dans le secret de
       leur connexion ;
    6. fiches de `maison/fiches.jsonl` dans `ai_tro_savoir` ;
    7. compare : pour chaque table, lignes du manifeste = lignes du client ; fichiers présents ; sortie non nulle sinon.
    `--a-blanc` fait tout dans une transaction annulée à la fin (les fichiers dans un dossier temporaire effacé) et
    n'imprime que la comparaison.
- [ ] **Step 1 : Le test qui échoue** — `trooper/tests/importer_client.php` (une archive d'essai construite par le test au
  format ci-dessus, deux clients dans la base) :

```php
ok('comptes égaux', $sortie['ecarts'] === []);
ok('les messages suivent leur conversation', $orphelins('ai_tro_messages', 'conversation_id', 'ai_tro_conversations') === 0);
ok('les actions suivent leur question', $orphelins('ai_tro_actions', 'question_id', 'ai_tro_questions') === 0);
ok('les sous-missions suivent leur parent', $orphelins('ai_tro_missions', 'parent_id', 'ai_tro_missions') === 0);
ok('la personne 0 est le dirigeant', (int) tr_val('SELECT COUNT(*) FROM ai_tro_questions WHERE client_id = 1 AND personne_id = ?', [tr_dirigeant()['id']]) === 3);
ok('le client 2 n\'a pas bougé', $empreinteClient2Avant === $empreinteClient2Apres);
ok('le secret se relit', tr_connexion('smsapi')['jeton'] === 'cle-smsapi-de-test');
ok('deux fois : même résultat', $importer('--remplacer') && $comptes() === $comptesApresPremier);
ok('à blanc : rien d\'écrit', $importerABlanc() && $comptesClient3() === 0);
ok('empreinte fausse : arrêt avant écriture', $importerAbime()['code'] !== 0 && $comptesClient4() === 0);
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** la suite verte.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : import d'un client depuis l'archive de Troop"`

---

### Task 3 : Rejouer des questions anciennes

**Files :** Create : `trooper/bin/rejouer.php`, `trooper/tests/rejouer.php`

**Interfaces :**
- Produces : `php bin/rejouer.php --client <id> --n <nombre> [--sortie <fichier.md>]` — reprend les `n` dernières questions du
  dirigeant (genre `question`), les repose au socle dans une conversation neuve de type `rejeu` (sur le budget du client),
  et écrit un tableau Markdown | Question | Réponse d'alors | Réponse du socle | Outils appelés |. Rien n'est envoyé ni
  publié : les actions proposées restent en attente et sont annulées à la fin.
- [ ] **Step 1 : Le test qui échoue** (faux Claude) : `ok('5 lignes', substr_count($md, "\n| ") === 6)` ;
  `ok('aucune action laissée en attente', $attente() === 0)`.
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** il passe.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : rejouer des questions anciennes"`

---

### Task 4 : consultant_BO — lecture seule et renvoi

**Files :**
- Modify : `consultant_BO/trooper/src/base.php` (`tr_entree`, `tr_api`), `consultant_BO/trooper/public/trooper/api/parler.php`,
  `consultant_BO/trooper/public/trooper/app.js` (bandeau), `consultant_BO/shared/bin/deploy.sh` (alias et renvoi),
  `consultant_BO/trooper/tests/acces.php`
- Interfaces :
  - `TROOPER_LECTURE_SEULE` (adresse du socle, posée par `deploy.sh` quand `erpCle('trooper_nouvelle_adresse')` existe) :
    toute écriture (`tr_entree` en POST, `parler.php`, workers, cron des rapports) répond 410 « Troop a déménagé :
    <adresse> » ; la lecture (questions, mémoire, back office) reste.
  - `deploy.sh` : avec `trooper_nouvelle_adresse`, `/trooper/` répond 302 vers l'adresse du socle et l'ancien Troop est
    servi à `/trooper-ancien/` (même dossier, lecture seule), 30 jours ; sans elle, rien ne change.
  - `sw.js` de l'ancien Troop : la coquille hors ligne montre « Troop a déménagé » et le lien.
- [ ] **Step 1 : Le test qui échoue** (dans `tests/acces.php`) : avec `TROOPER_LECTURE_SEULE=https://socle.example`,
  `ok('parler : 410', $post('/api/parler.php', …)[0] === 410)` ; `ok('questions : lues', $get('/api/questions.php')[0] === 200)`.
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** tests de consultant_BO verts.
- [ ] **Step 5 : Commit** (consultant_BO) — `git commit -am "Troop : lecture seule et renvoi vers le socle Trooper"`

---

### Task 5 : Le passage, avec le PDG

Pas de code : `trooper/docs/PASSAGE.md` écrit, puis suivi pas à pas. Chaque commande se lance sur un serveur, par
l'opérateur ; aucune clé ne passe par une conversation.

- [ ] **Préparer** : le client n°1 créé dans la console (nom « L'Atelier By », sociétés L'Atelier By `reseau` et TF Buddy
  `erp`, dirigeant : le téléphone du PDG, langue `fr`, budget du mois réglé par le PDG) ; ses connexions `cockpit`,
  `marketing`, `social`, `landing`, `tfbuddy` réglées et testées (« Tester » vert).
- [ ] **Copie à blanc** : sur le socle `php bin/cle_publique.php > /tmp/socle.pub` ; copie vers le serveur du cockpit ; là :
  `php trooper/bin/exporter_socle.php --cle-publique /tmp/socle.pub --sortie /tmp/troop.tar.gz` ; copie serveur à serveur ;
  sur le socle `php bin/importer_client.php --archive /tmp/troop.tar.gz --client 1 --remplacer` → aucun écart.
- [ ] **Vérifier** : `php bin/rejouer.php --client 1 --n 10 --sortie /tmp/rejeu.md`, relu avec le PDG ; captures de l'appli
  et du back office, ancien et socle côte à côte (bureau 1280 px, iPhone 13) : même apparence ; les 12 postes, leurs
  humeurs, leurs rapports, la mémoire, les règles du caractère, les réglages : présents.
- [ ] **Le PDG essaie** la nouvelle adresse (connexion par SMS, une question, un rapport, un visuel, une affiche) et dit si
  c'est bon. Sinon : corriger, refaire la copie à blanc.
- [ ] **Bascule** (heure creuse, annoncée au PDG) : `trooper_nouvelle_adresse` posée dans `erp_cles` (écran des clés du
  cockpit) et livraison de consultant_BO → lecture seule et renvoi ; export et import finaux (`--remplacer`) ; comptes
  égaux ; le PDG réinstalle l'appli sur son téléphone depuis la nouvelle adresse.
- [ ] **Après** : archives effacées des deux serveurs ; l'ancien Troop lisible 30 jours à `/trooper-ancien/` ; son retrait
  de consultant_BO est proposé au PDG à J+30, comme une étape à part.
