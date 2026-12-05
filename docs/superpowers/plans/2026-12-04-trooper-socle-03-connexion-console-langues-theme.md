# Trooper socle, lot 3 : connexion par SMS, console, budget, langues, thème — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** chacun se connecte avec son téléphone et un code SMS ; l'exploitant crée et suit les clients dans sa console ;
chaque client a son budget du mois, sa langue et son thème ; la porte provisoire du lot 1 disparaît ; les deux espaces
(console, back office) s'ouvrent sur « Que veux-tu faire ? », l'exploitant crée un client par l'assistant « Nouveau
client » et le dirigeant fait sa mise en route par l'assistant « Bienvenue » (équipe, agents).

**Ordre d'exécution :** 0, 1, 2, 3, 7, 4, 5, 6, 8. Avant la Task 1, toutes les maquettes du lot (les « Step 0 » des Tasks
1, 2, 6 et 8) sont faites ensemble et montrées au PDG en une fois ; les tâches sans écran (0, 3, 7) n'attendent pas son
accord.

**Architecture :** la connexion ERP de Troop (`session.php` : realm, jetons ERP) est remplacée par un code SMS envoyé par
le compte SMSAPI de la plateforme (logique reprise de WSB `agenci_sms.php`, recopiée, sans dépendance à `generique/`).
La session (`troop_s`) porte la personne **et** le client. L'exploitant a sa table, sa connexion par SMS (même code), son
cookie et sa console (`public/console/`). La consommation (Claude, voix, SMS) est comptée par client dans une table de la
plateforme ; au-delà du budget du mois, plus de réponse. Les écrans passent par `tr_t()` / `t()` (le texte français est la
clé, dictionnaires `pl`, `en`, `nl`) ; le thème du client (couleurs, polices, logo, nom et icône de l'appli) est servi en
CSS et en manifeste par l'API.

**Tech Stack :** celui des lots 1 et 2 ; faux SMSAPI des tests de Troop (`tests/faux_smsapi.php`) ; Playwright (Chromium
préinstallé) pour les captures.

**Spec :** `docs/superpowers/specs/2026-12-04-trooper-socle-multi-clients-design.md` (sections 2 objectifs 6 à 8, 5.3, 5.6,
6 lot 3, 6.1) et `docs/superpowers/specs/2026-12-04-trooper-assistants-back-office-design.md` (5.1, 5.2, 5.3, 5.8, 6 lot 3 ;
approuvée par le PDG le 04/12/2026). Ce que les lots 1 et 2 ont laissé au lot 3 :
`docs/superpowers/plans/2026-12-04-trooper-socle-decisions-lots-1-2.md` (L2-R28, L2-R29, L2-R32, « Reporté », « ménage »).

## Global Constraints

- Tout ce que disent les lots 1 et 2 (garde stricte, secrets chiffrés, aucun mot de la maison dans le code).
- **Avant de changer un écran** (connexion, console, choix de langue, thème) : capture de l'écran actuel et maquette
  « après », montrées au PDG, et son accord ; puis captures bureau 1280 px et iPhone 13 de l'écran livré.
- Code SMS : 6 chiffres, valable 300 secondes, 5 essais par code ; 3 envois par téléphone par 15 minutes, 20 par adresse IP
  par heure ; la même réponse pour un numéro inconnu et un numéro connu (« Si ce numéro a accès à Trooper, un code vient de
  partir. »). Le code n'est jamais gardé en clair (empreinte HMAC avec la clé maîtresse).
- Langues : `fr` (source), `pl`, `en`, `nl`. Le texte français est la clé ; valeurs par `%s` / `%d` (comme WSB). Troop
  parle, écoute, et ses postes et son caractère restent en français.
- Pas de tiret cadratin dans les écrans, dans aucune langue.
- Un client ne peut ni bloquer ni sonder la connexion d'un autre (critère d'acceptation, L2-R28) : essayé avec trois
  clients (Piwarnia Warka et Ola Flora ne sont créés qu'une fois la console livrée ; les tests nomment A, B, C).
- Assistants (spec des assistants 5.8) : un geste par écran, un résumé avant d'enregistrer ; un assistant n'offre que
  ce que la personne peut faire ; « Nouveau client » est à l'exploitant seul ; peu de texte, pas de badges empilés.

## Review Focus

1. **Le même téléphone dans deux clients** : après le code, le choix du client ; la session ne mélange jamais les deux.
2. **Un code demandé plusieurs fois** : seul le dernier vaut ; un ancien code juste est refusé.
3. **Budget atteint au milieu d'une mission** : les sous-agents s'arrêtent avant leur prochain appel à Claude, la mission
   le dit ; rien n'est facturé au-delà du dernier appel commencé.
4. **Une langue sans traduction pour un texte** : le français s'affiche (jamais une clé vide), et le test des textes le
   signale avant la livraison.
5. **L'accès support** : il expire seul (2 heures), il est journalisé, et aucune écriture ne passe (POST refusés), même
   par une page ouverte avant l'expiration.

---

## Plan des fichiers

```
trooper/src/connexion_sms.php     NOUVEAU : téléphone, freins, code, envoi par la plateforme
trooper/src/session.php           réécrit : session = personne + client ; plus d'ERP
trooper/src/exploitants.php       NOUVEAU : exploitants, leur session, journal du support
trooper/src/conso.php             NOUVEAU : consommation par client, budget du mois
trooper/src/langues.php           NOUVEAU : tr_langue, tr_t
trooper/src/theme.php             NOUVEAU : thème du client, CSS, manifeste
trooper/lang/{pl,en,nl}.php       NOUVEAUX : dictionnaires
trooper/public/lang/{pl,en,nl}.json   produits par bin/textes.php
trooper/public/i18n.js            NOUVEAU : t() côté page
trooper/public/api/connexion.php  réécrit (code SMS) ; api/console.php, api/theme.php, api/manifest.php NOUVEAUX
trooper/public/console/           NOUVEAU : index.html, console.js, console.css
trooper/bin/exploitant.php, bin/textes.php   NOUVEAUX
trooper/src/bienvenue.php         NOUVEAU : l'état de la mise en route du client
trooper/tests/connexion_sms.php, console.php, budget.php, langues.php, theme.php, cron.php, bienvenue.php   NOUVEAUX
```

---

### Task 0 : Le ménage laissé par le lot 2

**Files :**
- Modify : `trooper/src/facebook.php` (`:128` et ses refus `:112`, `:119`, `:123`), `trooper/src/connexions.php`
  (`tr_service` : « pas de connexion », « adresse refusée »), `trooper/src/outils.php` (`:367`), `trooper/src/client.php`
  (`tr_transaction_annuler`, échec de `tr_client_fixer` dans la boucle), `trooper/src/visuel.php`
  (`tr_polices_libres_fichiers` une fois), `trooper/public/api/parler.php` (une seule ligne de journal),
  `trooper/public/api/reglages.php` (en-tête), `trooper/README.md` (`:219`, `:311`), `trooper/tests/isolement.php`,
  `trooper/tests/maison_hors_code.php`, `trooper/tests/messages_personne.php`

**Interfaces :**
- Consumes : `tr_message_personne(Throwable $e, bool $anthropic = false): string` (`src/base.php`, lot 2), `TrRefusApi`.
- Produces :
  - Le résultat d'une action Facebook passe par `tr_message_personne` ; les refus formulés de Social deviennent `TrRefusApi`.
  - `tr_service` lève `TrRefusApi` pour « pas de connexion » et « adresse refusée » (texte gardé pour la personne) ;
    « injoignable » reste caché.
  - `outils.php` : une réponse 5xx du cockpit n'est pas un refus voulu (« erreur du serveur », aucun extrait du corps) ;
    401 et 403 gardent leur texte (`tr_connexion_refus`).
  - Les autres lignes « Remarques peuvent attendre » du relevé des décisions : faites telles qu'écrites.
- [ ] **Step 1 : Le test qui échoue** — `messages_personne.php` (ajouts) :

```php
ok('facebook : une panne interne ne range pas son texte', !preg_match('/SQLSTATE|PDO|SELECT/', $resultatFacebook('panne-base')));
ok('facebook : un refus de Social garde son texte', str_contains($resultatFacebook('refus-social'), $texteRefusSocial));
ok('formation sans connexion : « pas de connexion » lisible', str_contains($resultatFormationSansConnexion(), 'pas de connexion'));
ok('cockpit 503 : rien du corps', !str_contains($sortieOutil(503, 'corps-du-503'), 'corps-du-503'));
ok('cockpit 403 : le refus dit', str_contains($sortieOutil(403, ''), 'refus'));
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter, puis le reste du ménage (isolement : contrôle positif par client
  des requêtes à Claude, jetons Social distincts, `tr_test_arreter_serveurs()` dans `outils_test.php`, `array_merge` ; témoin
  `DejaVuSansMono.ttf` pour le test L2-R31 ; README : `rsync -a` au lieu de la boucle `for f in *`, le dirigeant nommé dans
  la règle « aucune personne d'un deuxième client »).
- [ ] **Step 4 :** la suite verte. **Step 5 : Commit** — `git commit -am "Trooper socle : le ménage laissé par le lot 2"`

---

### Task 1 : Le code SMS et la session personne + client

**Files :**
- Create : `trooper/src/connexion_sms.php`, `trooper/tests/connexion_sms.php`
- Modify : `trooper/src/session.php`, `trooper/src/schema.php`, `trooper/src/acces.php` (`tr_moi`, `tr_vraie_connexion`),
  `trooper/src/outils.php` (`tr_outil_erp_moi`, `TR_ERP_ROUTES`), `trooper/src/mediatheque.php`,
  `trooper/public/api/connexion.php`, `trooper/public/app.js` et `index.html` (l'écran de connexion),
  `trooper/public/admin/admin.js` (plus de realm), `trooper/docker/apache.conf` et `bin/deployer.sh` (porte provisoire retirée),
  `trooper/src/client.php` (`tr_client_seul` et le repli « client unique » côté web, `tr_client_creer`),
  `trooper/bin/plateforme.php` (`client-creer` : téléphone toujours exigé), `trooper/public/index.html` (le manifeste
  n'a plus `crossorigin="use-credentials"`), `trooper/README.md` (mise en route sans porte), `trooper/tests/isolement.php`

**Interfaces :**
- Produces :
  - Tables de la plateforme (ajoutées à `TR_TABLES_PLATEFORME`) : `ai_tro_sms_codes (id …, telephone VARCHAR(20) NOT NULL,
    but VARCHAR(12) NOT NULL, empreinte VARCHAR(64) NOT NULL, essais INTEGER NOT NULL DEFAULT 0, expire INTEGER NOT NULL,
    ip VARCHAR(45) NOT NULL DEFAULT '', cree DATETIME)` et `ai_tro_sms_freins (sorte VARCHAR(12) NOT NULL, cle VARCHAR(64) NOT
    NULL, compte INTEGER NOT NULL, debut INTEGER NOT NULL, PRIMARY KEY (sorte, cle))`.
  - `ai_tro_sessions` : `client_id`, `personne_id`, `empreinte`, `expire`, `cree`, `vu` (les colonnes `realm`, `jeton`,
    `renouvellement`, `jeton_expire` disparaissent) ; `ai_tro_personnes` perd `realm` et `erp_id`, gagne
    `langue VARCHAR(5) NOT NULL DEFAULT ''`.
  - `tr_tel_normaliser(string $saisi, string $pays = '32'): string` — chiffres E.164 sans « + », `''` si invalide.
  - `tr_sms_code_demander(string $but, string $tel, string $ip): string` — `$but` ∈ `connexion`, `console` ; rend toujours
    le message générique ; n'envoie que si le numéro a au moins une personne active (but `connexion`) ou un exploitant
    actif (`console`) et que les freins le permettent ; un nouveau code efface les anciens de ce téléphone et de ce but.
  - `tr_sms_code_verifier(string $but, string $tel, string $code, string $ip): bool`.
  - `tr_sms_plateforme_envoyer(string $tel, string $texte): bool` — jeton SMSAPI de la plateforme
    (`tr_plateforme_reglage('sms.plateforme_cle')`, ajouté à `TR_REGLAGES_PLATEFORME`), expéditeur
    `sms.plateforme_expediteur`, adresse `TROOPER_SMSAPI_URL` en test.
  - `tr_comptes_du_tel(string $tel): array` → `[['client_id' => …, 'client' => nom, 'personne_id' => …]]` (clients actifs).
  - `tr_session_ouvrir(int $client, int $personne): void` (cookie `troop_s`, 30 jours) ; `tr_session(): ?array` →
    `['client_id', 'personne_id']` et fixe `tr_client()` ; `tr_deconnecter(): void`.
  - API `connexion.php` : `POST {op: 'code', telephone}` → `{message}` ; `POST {op: 'verifier', telephone, code}` →
    `{comptes: [...]}` (et l'empreinte d'un choix à usage unique gardée 5 minutes côté serveur) ; `POST {op: 'choisir',
    client_id}` → ouvre la session ; un seul compte : ouverte tout de suite.
  - L'accès ouvert devient la règle : sans session, l'API répond 401 (`tr_vraie_connexion()` = session valide) ; le réglage
    `acces.ouvert` et la porte Apache du lot 1 disparaissent.
  - `erp_mes_magasins` et `mediatheque_erp` : leurs définitions restent, déclarées pour la connexion `tfbuddy`
    (`TR_OUTILS_CONNEXION`, lot 4) ; d'ici là, jamais proposées. `TR_ERP_ROUTES` reste (le protocole TF Buddy s'en servira).
  - Le repli « client unique » disparaît avec la porte (L2-R29) : `tr_client_seul()` n'est plus appelé côté web ; sans
    session valable, toute route de l'appli et du back office répond 401, qu'il y ait un client ou dix. En ligne de
    commande (l'exploitant, sur le serveur), `--client=<slug>` reste exigé dès qu'il y a plus d'un client, et le seul client
    actif reste admis sans lui.
  - `tr_client_creer(string $nom, string $slug, string $telephone): int` — le téléphone est toujours exigé (le dirigeant
    entre par SMS) ; `bin/plateforme.php client-creer "<nom>" <slug> <tel>` refuse sans lui.
  - L'exception « ce numéro est dans plusieurs clients » (400) et `TrPasDErp` (502) disparaissent : un numéro présent dans
    plusieurs clients reçoit le choix du compte, après le code seulement.
  - `ai_tro_sessions.expire` est un instant UTC (`INTEGER`, secondes depuis 1970, comparé à `time()`) : changer le fuseau
    d'un client ne change plus la fin de ses sessions (L2-R32).
  - Critère d'acceptation (L2-R28) : un client ne peut ni bloquer ni sonder la connexion d'un autre. Le back office d'un
    client qui ajoute une personne au numéro d'une personne d'un autre client reçoit la même réponse que pour un numéro
    neuf ; la personne de l'autre client entre toujours chez elle ; les noms des clients d'un numéro ne se montrent
    qu'après le bon code.
- [ ] **Step 0 : Écran** — capture de l'écran de connexion actuel (téléphone + mot de passe), maquette « téléphone → code à
  6 chiffres → choix du compte », accord du PDG.
- [ ] **Step 1 : Le test qui échoue** — `connexion_sms.php` (faux SMSAPI sur 18934, journal `FAUX_SMS_JOURNAL`) :

```php
$r1 = $post('/api/connexion.php', ['op' => 'code', 'telephone' => '0470 00 00 99']);   // inconnu
$r2 = $post('/api/connexion.php', ['op' => 'code', 'telephone' => '0470 00 00 01']);   // connu (deux clients)
ok('même réponse, connu ou non', $r1[1]['message'] === $r2[1]['message']);
ok('un seul SMS parti', count($sms()) === 1 && preg_match('/\b\d{6}\b/', $sms()[0]['message']));
ok('le code n\'est pas en clair en base', !str_contains(json_encode(tr_tous_brut('SELECT * FROM ai_tro_sms_codes')), $code));
for ($i = 0; $i < 5; $i++) $post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '32470000001', 'code' => '000000']);
ok('un ancien code juste est refusé après un nouvel envoi', $verifierAncienCode() === false);
ok('5 essais faux : le bon code ne passe plus', !isset($post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '32470000001', 'code' => $code])[1]['comptes']));
// nouveau code, juste :
ok('deux comptes proposés', count($verif[1]['comptes']) === 2);
ok('le choix ouvre la session du bon client', $etatApres($choisir(2))['client_id'] === 2);
ok('expiré après 300 s', $verifierApres(301) === false);
ok('4e envoi en 15 min freiné', count($sms()) === 3 + $avant);
ok('sans session : 401', $get('/api/questions.php', '')[0] === 401);
ok('un seul client et pas de session : 401 aussi', $avecUnSeulClient(fn() => $get('/api/etat.php', '')[0]) === 401);
// L2-R28, trois clients A, B, C ; 32470000001 est une personne de A
$ajoutB = $adminPost($cookiePdgB, ['op' => 'personne', 'nom' => 'X', 'telephone' => '32470000001', 'profil' => 'equipe']);
$ajoutNeuf = $adminPost($cookiePdgB, ['op' => 'personne', 'nom' => 'Y', 'telephone' => '32470000077', 'profil' => 'equipe']);
ok('B ajoute le numéro de A : même réponse qu\'un numéro neuf', $ajoutB[0] === $ajoutNeuf[0] && array_keys($ajoutB[1]) === array_keys($ajoutNeuf[1]));
ok('rien de A dans la réponse à B', !str_contains(json_encode($ajoutB), $nomA));
ok('la personne de A entre toujours chez A', $connecterEtChoisir('32470000001', $idA)['client_id'] === $idA);
ok('avant le code, aucun nom de client', !str_contains(json_encode($post('/api/connexion.php', ['op' => 'code', 'telephone' => '32470000001'])), $nomA));
ok('C ne voit aucune personne de A ni de B', $personnesVuesPar($cookiePdgC) === [$personneC]);
// L2-R32
$expireAvant = (int) tr_val_brut('SELECT expire FROM ai_tro_sessions WHERE client_id = ?', [$idA]);
$reglerFuseau($idA, 'Asia/Tokyo');
ok('changer le fuseau ne change pas la fin de la session', (int) tr_val_brut('SELECT expire FROM ai_tro_sessions WHERE client_id = ?', [$idA]) === $expireAvant && $get('/api/etat.php', $cookieA)[0] === 200);
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter ; reprendre la suite (`acces.php` : connexion ERP remplacée par la
  connexion SMS, le faux ERP ne sert plus qu'au protocole ; `isolement.php` : les tests qui passaient par le repli ouvrent
  une session). **Step 4 :** la suite verte.
- [ ] **Step 5 :** captures de l'écran livré (bureau 1280 px, iPhone 13) dans `trooper/docs/captures/lot3/`.
- [ ] **Step 6 : Commit** — `git commit -am "Trooper socle : connexion par code SMS, session personne + client"`

---

### Task 2 : La console de l'exploitant

**Files :**
- Create : `trooper/src/exploitants.php`, `trooper/public/console/{index.html,console.js,console.css}`,
  `trooper/public/api/console.php`, `trooper/bin/exploitant.php`, `trooper/tests/console.php`
- Modify : `trooper/src/schema.php`, `trooper/src/base.php` (`tr_entree` : POST refusé en support ; `sousagents.max`),
  `trooper/src/client.php` (`tr_client_creer` : sociétés, dirigeant, courriel), `trooper/src/acces.php` (`TR_PROFILS`,
  `tr_personne_ecrire` : courriel), `trooper/src/missions.php` (`tr_missions_arreter_client`), `trooper/public/app.js`
  (bandeau « Accès support, lecture seule » ; `:417` et `:1028`), `trooper/public/api/reglages.php` et la roue de l'appli
  (plus de clés de la plateforme), `trooper/public/admin/admin.js` (libellé « Dirigeant », courriel d'une personne)

**Interfaces :**
- Produces :
  - Tables de la plateforme : `ai_tro_exploitants (id …, nom VARCHAR(120) NOT NULL, telephone VARCHAR(20) NOT NULL UNIQUE,
    actif INTEGER NOT NULL DEFAULT 1, cree DATETIME)`, `ai_tro_exploitant_sessions (id …, exploitant_id INTEGER NOT NULL,
    empreinte VARCHAR(64) NOT NULL, expire DATETIME, cree DATETIME)`, `ai_tro_journal_support (id …, exploitant_id INTEGER
    NOT NULL, client_id INTEGER NOT NULL, action VARCHAR(40) NOT NULL, detail TEXT, quand DATETIME)`.
  - `php bin/exploitant.php ajouter <telephone> <nom>` | `retirer <telephone>` | `liste` (sur le serveur seulement).
  - Cookie `trooper_console` (12 heures), connexion par `tr_sms_code_demander('console', …)`.
  - `api/console.php` (exploitant connecté seulement), ops :
    - `clients` → `[{id, nom, slug, statut, langue_defaut, budget_mois_eur, conso_mois_eur, personnes, derniere_activite}]` ;
    - `client_creer {nom, slug, langue_defaut, budget_mois_eur, societes: [{nom, genre}], dirigeant: {nom, telephone}}` →
      `{id}` (le dirigeant est une personne de profil `pdg`) ;
    - `client_budget {id, budget_mois_eur}` ; `client_suspendre {id}` ; `client_reprendre {id}` ;
    - `client_conso {id, mois}` → par jour et par genre (`claude`, `voix`, `sms`), et par modèle pour Claude ;
    - `support_ouvrir {id}` → ouvre l'appli du client en lecture seule : session `troop_s` marquée `support = exploitant_id`,
      2 heures, une ligne au journal ; chaque requête faite en support y écrit aussi sa route.
  - En support : `tr_entree()` refuse tout POST (403 « accès support en lecture seule »), sauf `connexion.php` op `sortir`.
  - **La page « Que veux-tu faire ? »** (spec des assistants 5.1) : la console s'ouvre sur elle ; entrées : Nouveau client,
    Les clients (le tableau : budget, consommation, suspendre, reprendre, ouvrir un accès support), Réglages de la
    plateforme. Le lot 4 y ajoute « Tronc commun ».
  - **L'assistant « Nouveau client »** (spec des assistants 5.2) : cinq écrans, un geste chacun, côté page ; rien n'est
    écrit avant « Créer ». 1 le client (nom, slug `^[a-z0-9-]{2,40}$`, langue par défaut parmi `TR_LANGUES`) ; 2 ses
    sociétés (nom, genre ∈ `reseau`, `erp`, `autre`, au moins une) ; 3 son dirigeant (nom, téléphone exigé et normalisé par
    `tr_tel_normaliser`, courriel facultatif) ; 4 son budget du mois (> 0) ; 5 le résumé et « Créer » → `client_creer`.
    Op de contrôle pendant l'écran 1 : `slug_libre {slug}` → `{libre: bool}`. `client_creer` refuse ce que les écrans
    refusent (400, le champ nommé), en une transaction : client, sociétés, dirigeant (profil `pdg`, son numéro dans
    `acces.pdg`), graine du caractère.
  - `ai_tro_personnes` gagne `email VARCHAR(190) NOT NULL DEFAULT ''` (spec des assistants 5.6) : vide ou une adresse
    (`filter_var(…, FILTER_VALIDATE_EMAIL)`) ; saisi ici pour le dirigeant, dans la section Personnes et dans « Bienvenue »
    pour les autres (Task 8) ; servira aux mails du lot 4.
  - `client_suspendre` arrête aussi les sous-agents du client : `tr_missions_arreter_client(int $client): int`
    (`src/missions.php`) passe ses missions non finies à `arrete` (comme `tr_mission_arreter`), et le worker d'une mission
    relit son statut avant chaque appel à Claude et s'arrête ; `client_reprendre` ne les relance pas.
  - **Réglages de la plateforme** (op `plateforme_reglages`, `plateforme_reglage_ecrire {cle, val}`) : les clés de
    `TR_REGLAGES_PLATEFORME` (secrets masqués par `tr_masque`, jamais renvoyés), `sms.plateforme_cle`,
    `sms.plateforme_expediteur`, les prix de la Task 3, et `sousagents.plafond` (1 à 12, 3 par défaut) : le
    `sousagents.max` d'un client est borné par lui, `tr_sousagents_max(): int` (`src/missions.php`, lu à la place de
    `tr_reglage('sousagents.max')` à `:120` et dans `outils.php`). La roue de l'appli et `reglages.php` ne montrent plus aucune
    clé de la plateforme ; `app.js:417` et `:1028` disent « Il me manque la clé Anthropic. Votre contact Trooper peut la
    poser. » à la place de « Ouvre les Réglages de Troop ».
  - `TR_PROFILS['pdg']` se lit « Dirigeant » à l'écran (la clé `pdg` reste) ; plus de nom « PDG xxxx » posé à la première
    connexion (la personne a son nom depuis sa création).
- [ ] **Step 0 : Écran** — maquette de la console : « Que veux-tu faire ? », les cinq écrans de « Nouveau client », le
  tableau des clients (nom, statut, budget, consommation du mois, dernière activité), la page d'un client, les réglages de
  la plateforme ; accord du PDG.
- [ ] **Step 1 : Le test qui échoue** — `console.php` :

```php
ok('sans exploitant : 401', $get('/api/console.php?op=clients', '')[0] === 401);
$id = $consolePost(['op' => 'client_creer', 'nom' => 'Essai SA', 'slug' => 'essai', 'langue_defaut' => 'nl', 'budget_mois_eur' => '50',
    'societes' => [['nom' => 'Essai SA', 'genre' => 'reseau']], 'dirigeant' => ['nom' => 'Jan', 'telephone' => '32470000055', 'email' => 'jan@essai.be']])[1]['id'];
ok('le dirigeant peut se connecter au nouveau client', $connecter('32470000055')['client_id'] === $id);
$consolePost(['op' => 'client_suspendre', 'id' => $id]);
ok('client suspendu : sa session refusée', $get('/api/etat.php', $cookieJan)[0] === 403);
$support = $consolePost(['op' => 'support_ouvrir', 'id' => 1]);
ok('support : lecture admise', $get('/api/questions.php', $support['cookie'])[0] === 200);
ok('support : écriture refusée', $post('/api/memoire.php', ['op' => 'noter', 'titre' => 'x'], $support['cookie'])[0] === 403);
ok('support journalisé', (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_journal_support WHERE client_id = 1') >= 2);
ok('support expiré après 2 h', $get('/api/questions.php', $supportApres(7201))[0] === 401);
$mauvais = fn(array $chg) => $consolePost(array_replace_recursive($clientValide, $chg))[0];
ok('sans société : 400', $mauvais(['societes' => []]) === 400);
ok('dirigeant sans téléphone : 400', $mauvais(['dirigeant' => ['telephone' => '']]) === 400);
ok('budget 0 : 400', $mauvais(['budget_mois_eur' => '0']) === 400);
ok('slug pris : 400, rien d\'écrit', $mauvais(['slug' => 'essai']) === 400 && (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_clients') === $nbClients);
ok('slug_libre', $consoleGet('slug_libre', 'slug=essai')['libre'] === false && $consoleGet('slug_libre', 'slug=neuf')['libre'] === true);
ok('le dirigeant garde son courriel', tr_val_brut('SELECT email FROM ai_tro_personnes WHERE client_id = ? AND profil = ?', [$id, 'pdg']) === 'jan@essai.be');
ok('courriel invalide : 400', $mauvais(['slug' => 'autre', 'dirigeant' => ['email' => 'pas-un-courriel']]) === 400);
$id2 = $consolePost(array_replace_recursive($clientValide, ['slug' => 'essai2']))[1]['id'];
$mission = $lancerMission($id2);
$consolePost(['op' => 'client_suspendre', 'id' => $id2]);
ok('suspendu : ses sous-agents s\'arrêtent', $statutMission($mission) === 'arrete' && $workerFini($mission, 10));
ok('le sous-agent d\'un autre client continue', $statutMission($missionClient1) === 'en_cours');
ok('sousagents.max borné par le plafond', $avecPlafond(2, fn() => tr_reglage_ecrire('sousagents.max', '9')) && tr_sousagents_max() === 2);
ok('la roue ne montre aucune clé de la plateforme', !preg_match('/anthropic|elevenlabs|plateforme/', json_encode($get('/api/reglages.php', $cookieJan)[1])));
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** la suite verte. **Step 5 :** captures.
- [ ] **Step 6 : Commit** — `git commit -am "Trooper socle : la console de l'exploitant"`

---

### Task 3 : La consommation et le budget du mois

**Files :**
- Create : `trooper/src/conso.php`, `trooper/tests/budget.php`
- Modify : `trooper/src/schema.php`, `trooper/src/acces.php` (`tr_budget_refus`), `trooper/src/credit.php`,
  `trooper/src/voix.php` (`tr_el_dire`, `tr_el_transcrire`), `trooper/src/connexion_sms.php`, `trooper/src/agent.php`
  (avant chaque appel), `trooper/src/missions.php` (sous-agents)

**Interfaces :**
- Produces :
  - Table de la plateforme `ai_tro_conso (id …, client_id INTEGER NOT NULL, genre VARCHAR(8) NOT NULL, modele VARCHAR(60)
    NOT NULL DEFAULT '', unites INTEGER NOT NULL, cout_eur VARCHAR(16) NOT NULL, quand DATETIME)` — `genre` ∈ `claude`,
    `voix`, `ecoute`, `sms` ; elle est hors garde (écrite et lue par `tr_q_brut` dans `conso.php` seulement).
  - `tr_conso_noter(string $genre, string $modele, int $unites, float $coutEur): void` (client courant) — Claude :
    une ligne par appel (`tr_cout_conso`, 1 € = 1 $ comme Troop) ; voix : caractères × `TR_PRIX_VOIX_CAR` ; écoute :
    secondes × `TR_PRIX_ECOUTE_SEC` ; SMS : 1 × `TR_PRIX_SMS`. Les trois prix sont des réglages de la plateforme
    (`prix.voix_car`, `prix.ecoute_sec`, `prix.sms`) ; leurs valeurs viennent des factures ElevenLabs et SMSAPI de la
    plateforme, posées par l'exploitant dans la console (0 tant qu'elles ne le sont pas).
  - `tr_conso_mois(int $client, ?string $mois = null): float`.
  - `tr_budget_client_refus(): string` — `''` ou « Le budget du mois de votre compte Trooper est atteint. Votre contact
    Trooper peut le relever. » quand `budget_mois_eur > 0` et `tr_conso_mois(tr_client()) >= budget_mois_eur` ; vérifié
    dans `tr_budget_refus()` (donc avant chaque appel à Claude, sous-agents compris), avant une voix et avant un SMS métier.
    Le SMS de connexion part toujours (sinon le client ne peut plus entrer voir pourquoi) et se compte.
  - Les plafonds du jour de Troop (`budget.jour`, `budget.reseau`, `budget.audit`, par personne) restent, à l'intérieur.
    Tous les clients appellent Claude avec la clé de la plateforme : le budget du mois posé par l'exploitant est le
    plafond de ce que chacun dépense sur elle (L2-R29) ; un client sans budget (0, d'avant « Nouveau client ») n'a pas de
    plafond, et la console le signale : sa case budget dit « aucun » et le client vient en tête du tableau.
- [ ] **Step 1 : Le test qui échoue** — `budget.php` :

```php
tr_q_brut('UPDATE ai_tro_clients SET budget_mois_eur = ? WHERE id = 1', ['1']);
tr_conso_noter('claude', 'claude-fable-5-2', 1000, 0.99);
ok('sous le budget : réponse', $question('bonjour')['erreur'] ?? '' === '');
tr_conso_noter('voix', 'eleven_flash_v2_5', 500, 0.02);
ok('budget atteint : plus de réponse', str_contains($question('bonjour')['erreur'], 'budget du mois'));
ok('le client 2 répond toujours', ($questionClient2('bonjour')['erreur'] ?? '') === '');
ok('une mission s\'arrête avant l\'appel suivant', $missionApresBudget()['statut'] === 'arrete');
ok('le SMS de connexion part et se compte', $smsConnexion() && tr_conso_mois(1) > 1.01);
$direAuClient1('bonjour');
ok('la voix se compte au client qui parle', $consoGenre(1, 'voix') > 0 && $consoGenre(2, 'voix') === 0.0);
ok('console : un client sans budget vient en tête, « aucun »', $console('clients')[0]['budget_mois_eur'] === '0');
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** la suite verte.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : consommation par client et budget du mois"`

---

### Task 4 : Les quatre langues, le mécanisme et la connexion

**Files :**
- Create : `trooper/src/langues.php`, `trooper/lang/{pl,en,nl}.php`, `trooper/public/i18n.js`, `trooper/bin/textes.php`,
  `trooper/tests/langues.php`
- Modify : `trooper/public/api/etat.php` (`langue`), `trooper/public/api/connexion.php`, `trooper/src/connexion_sms.php`
  (texte du SMS), `trooper/public/index.html`, l'écran de connexion et la console (tâches 1 et 2)

**Interfaces :**
- Produces :
  - `const TR_LANGUES = ['fr' => 'Français', 'pl' => 'Polski', 'en' => 'English', 'nl' => 'Nederlands'];`
  - `tr_langue(): string` — la personne (`ai_tro_personnes.langue`), sinon `ai_tro_clients.langue_defaut`, sinon `fr` ;
    avant la connexion : `Accept-Language` parmi les quatre, sinon `fr`.
  - `tr_t(string $fr, ...$valeurs): string` — `sprintf` du texte de la langue, ou du français s'il manque.
  - Dictionnaires `trooper/lang/<langue>.php` : `return ['Texte français' => 'traduction', …];`
  - `bin/textes.php` : relève tous les `tr_t('…')` (PHP) et `t('…')` (JS) de `src/` et `public/`, écrit
    `public/lang/<langue>.json` à partir des dictionnaires PHP, et sort en erreur (code 1) en listant les textes sans
    traduction par langue.
  - `public/i18n.js` : `window.t(fr, ...valeurs)` (`%s`, `%d`), dictionnaire chargé depuis `lang/<langue>.json` avant le
    premier rendu ; `fr` sans chargement.
  - La personne choisit sa langue (Réglages de l'appli, « Langue ») ; l'exploitant pose la langue par défaut du client.
- [ ] **Step 1 : Le test qui échoue** — `langues.php` :

```php
ok('fr par défaut', tr_t('Se connecter') === 'Se connecter');
$avecLangue('nl', fn() => ok('nl traduit', tr_t('Se connecter') === 'Inloggen'));
$avecLangue('pl', fn() => ok('texte manquant : le français', tr_t('Texte jamais traduit') === 'Texte jamais traduit'));
ok('valeurs', $avecLangue('en', fn() => tr_t('Code envoyé au %s', '+32 470') ) === 'Code sent to +32 470');
exec(PHP_BINARY . ' ' . dirname(__DIR__) . '/bin/textes.php --verifier', $sortie, $code);
ok('tous les textes traduits dans les trois langues', $code === 0, implode("\n", $sortie));
ok('aucun tiret cadratin dans les dictionnaires', !preg_match('/—/u', implode('', array_map('file_get_contents', glob(dirname(__DIR__) . '/lang/*.php')))));
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter ; traduire l'écran de connexion, la console et le SMS.
- [ ] **Step 4 :** la suite verte. **Step 5 : Commit** — `git commit -am "Trooper socle : quatre langues (mécanisme, connexion, console)"`

---

### Task 5 : Les quatre langues dans l'appli et le back office

**Files :** Modify : `trooper/public/app.js`, `trooper/public/admin/admin.js`, `trooper/public/admin/index.html`,
`trooper/public/index.html`, `trooper/public/graphique.js`, `trooper/public/api/*.php` (messages d'erreur montrés),
`trooper/src/*.php` (messages montrés à l'écran : `tr_erreur_lisible`, refus de budget, refus d'accès), `trooper/lang/*.php`

**Interfaces :** Consumes : `tr_t`, `t`, `bin/textes.php` (Task 4).
- Ce qui reste en français : les réponses de Troop et de ses postes, ses noms de postes et d'humeurs tels que le PDG les a
  réglés, le contenu des fiches, la mémoire (ce sont des données, pas des textes d'écran).
- [ ] **Step 1 :** `php bin/textes.php --verifier` sur une version de `app.js` où un texte est entouré de `t()` sans
  traduction → échec attendu (le test de la Task 4 échoue).
- [ ] **Step 2 :** entourer chaque texte d'écran de `t()` / `tr_t()` ; écrire les traductions `pl`, `en`, `nl`.
- [ ] **Step 3 :** la suite verte ; `bin/textes.php --verifier` → 0.
- [ ] **Step 4 :** captures de l'appli et du back office en `nl` et en `pl` (bureau 1280 px, iPhone 13) ; relecture des
  traductions par le PDG (il choisit qui relit le polonais et le néerlandais).
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : l'appli et le back office en quatre langues"`

---

### Task 6 : Le thème du client

**Files :**
- Create : `trooper/src/theme.php`, `trooper/public/api/theme.php`, `trooper/public/api/manifest.php`,
  `trooper/public/api/fichier.php`, `trooper/tests/theme.php`
- Modify : `trooper/public/index.html`, `trooper/public/admin/index.html` (liens vers `api/theme.php` et `api/manifest.php`
  au lieu des fichiers fixes), `trooper/public/app.css`, `trooper/public/admin/admin.css`, `trooper/public/graphique.js`
  (couleurs lues dans les variables CSS), `trooper/public/sw.js` (`api/theme.php` et `api/manifest.php` en réseau d'abord),
  `trooper/public/admin/admin.js` (section « Thème » : couleurs, polices déposées, logo, nom et icône) ;
  Delete : `trooper/public/fonts/` (Gotham, GC_Vank) et les familles `Gotham`, `Vank`, `Ruby` de `app.css` et `admin.css`

**Interfaces :**
- Produces :
  - Réglage du client `theme` (JSON) : `{"couleurs": {"--<variable>": "#rrggbb", …}, "polices": [{"famille", "fichier",
    "graisse"}], "logo": "fichier", "nom_app": "…", "nom_court": "…", "icone": "fichier", "fond_app": "#rrggbb"}` ; fichiers
    dans `tr_donnees('theme')`.
  - `const TR_THEME_DEFAUT` : le thème Trooper neutre — les variables CSS que `app.css`, `admin.css` et `graphique.js`
    utilisent aujourd'hui (relevées dans ces fichiers), valeurs prises dans `generique/trooper/trooper.css` (`:root`), polices
    système (`system-ui, -apple-system, "Segoe UI", Roboto, sans-serif`), nom « Trooper ». Les couleurs d'identification
    des graphiques (`--chart-*`) font partie des variables.
  - `tr_theme(): array` (le thème du client fusionné sur le défaut) ; `tr_theme_css(array $t): string` (`:root{…}` +
    `@font-face` vers `api/fichier.php?f=theme/<fichier>`) ; `tr_theme_manifeste(array $t): array`.
  - `api/fichier.php?f=<sous-dossier>/<nom>` : sert un fichier de `tr_donnees()` du client de la session ; `theme/` et
    `polices/` seulement ; noms `[A-Za-z0-9._-]+` ; 404 sinon. Sans session : le thème par défaut (l'écran de connexion).
  - Valeurs `#rrggbb` vérifiées à l'enregistrement ; fichiers de police `.otf`, `.ttf`, `.woff2` de 2 Mo au plus ; image
    PNG ou SVG sans script.
- [ ] **Step 0 : Écran** — capture de l'appli d'aujourd'hui ; maquette de la section « Thème » du back office ; accord du PDG.
- [ ] **Step 1 : Le test qui échoue** — `theme.php` :

```php
ok('sans thème : le défaut', str_contains($css(1), '--') && !str_contains($css(1), 'Gotham'));
tr_reglage_ecrire('theme', json_encode(['couleurs' => ['--accent' => '#B03048'], 'nom_app' => 'Troop', 'polices' => [['famille' => 'Essai', 'fichier' => 'essai.woff2', 'graisse' => '400']]]));
ok('la couleur du client', str_contains($css(1), '--accent:#B03048'));
ok('la police du client', str_contains($css(1), "font-family:'Essai'") && str_contains($css(1), 'api/fichier.php?f=theme/essai.woff2'));
ok('manifeste au nom du client', $manifeste(1)['name'] === 'Troop');
ok('fichier du client 1 : 404 pour le client 2', $get('/api/fichier.php?f=theme/essai.woff2', $cookieClient2)[0] === 404);
ok('chemin hors dossier refusé', $get('/api/fichier.php?f=../cles/maitre.key', $cookieClient1)[0] === 404);
ok('couleur invalide refusée', !tr_theme_valide(['couleurs' => ['--accent' => 'red;}body{']]));
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter ; le thème d'aujourd'hui de L'Atelier By n'est écrit nulle part dans
  WSB (il arrive avec l'export du lot 5). **Step 4 :** la suite verte ; captures (thème par défaut, et un thème d'essai).
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : le thème de chaque client (couleurs, polices, logo, appli)"`

---

### Task 7 : Le cron sous verrou, un processus par client

**Files :**
- Modify : `trooper/bin/worker.php`, `trooper/src/missions.php` (`tr_tache_cli`), `trooper/src/client.php`
  (`tr_chez_chaque_client` : l'échec de `tr_client_fixer` va au journal du client), `trooper/README.md` (la ligne du cron)
- Create : `trooper/tests/cron.php`

**Interfaces :**
- Consumes : `tr_clients_actifs(): array`, `tr_donnees(string $sous): string`, `tr_panne_cli(Throwable, string): string`.
- Produces :
  - `php bin/worker.php rapports` (sans client, la ligne du cron) : prend le verrou `flock(LOCK_EX | LOCK_NB)` du fichier
    `<donnees>/verrous/rapports.lock` ; déjà pris → une ligne « rapports : un passage est déjà en cours », sortie 0, rien
    d'autre. Sinon lance `php bin/worker.php rapports <client_id>` pour chaque client actif, `TR_CRON_PARALLELE = 4` à la
    fois au plus, chacun limité à `TR_CRON_DUREE_MAX = 600` secondes (au-delà : tué, une ligne au journal de ce client).
  - `php bin/worker.php rapports <client_id>` : prend `<donnees>/verrous/rapports.<client_id>.lock` de la même façon ;
    pris → sortie 0 sans rien faire. La panne d'un client ne touche ni le passage ni les autres clients ; elle s'écrit
    dans `<donnees>/clients/<client>/journaux/rapports.log` (et une ligne neutre « client <id> : en panne » au journal de
    la plateforme).
  - Le dossier `verrous/` est hors de tout dossier de client.
- [ ] **Step 1 : Le test qui échoue** — `cron.php` (trois clients, un rapport échu chez chacun, faux Claude ; le client 2
  a une panne posée par le test) :

```php
[$a, $b] = $deuxPassagesEnMemeTemps();
ok('deux passages en même temps : un seul travaille', ($a['code'] === 0 && $b['code'] === 0) && (str_contains($a['sortie'] . $b['sortie'], 'déjà en cours')));
ok('chaque rapport échu ne part qu\'une fois', $rapportsPartis() === [1 => 1, 3 => 1]);
ok('la panne du client 2 n\'empêche pas le client 3', $rapportsPartis()[3] === 1);
ok('la panne du client 2 est dans son journal', str_contains($journalClient(2, 'rapports.log'), 'en panne') || $journalClient(2, 'rapports.log') !== '');
ok('rien du client 2 dans le journal des autres', $journalClient(1, 'rapports.log') === '' && $journalClient(3, 'rapports.log') === '');
ok('un processus par client', count(array_unique($pidsDesClients())) === 3);
ok('un client trop long est arrêté', $avecDureeMax(1, fn() => $passageAvecClientLent())['client_lent'] === 'tué');
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter (`proc_open` sans shell, arguments en tableau). **Step 4 :** la suite
  verte. **Step 5 : Commit** — `git commit -am "Trooper socle : le cron sous verrou, un processus par client"`

---

### Task 8 : « Que veux-tu faire ? » du back office et l'assistant « Bienvenue »

**Files :**
- Create : `trooper/src/bienvenue.php`, `trooper/tests/bienvenue.php`
- Modify : `trooper/public/admin/index.html`, `trooper/public/admin/admin.js`, `trooper/public/admin/admin.css`,
  `trooper/public/api/admin.php` (ops `bienvenue`, `bienvenue_avancer`, `poste_activer`), `trooper/src/personnalisation.php`
  (`tr_poste_activer`), `trooper/lang/{pl,en,nl}.php`

**Interfaces :**
- Consumes : `tr_personne_ecrire(array $in): int` (avec `email`, Task 2), `TR_ROLES`, le réglage `postes`, `tr_t` / `t`
  (Task 4), `tr_session()` (Task 1).
- Produces :
  - **La page « Que veux-tu faire ? » du back office** (spec des assistants 5.1) : le back office s'ouvre sur elle ;
    une entrée par action, seulement celles que la personne peut faire (profil et fonctions, comme les sections
    d'aujourd'hui) : « Terminer la mise en route » (tant que « Bienvenue » n'est pas fini, le dirigeant seul), « Ajouter une
    personne », « Choisir mes agents », puis les sections d'aujourd'hui sous leur nom. Le lot 4 y ajoute « Adapter un
    agent » et « Brancher une connexion ».
  - Réglage du client `bienvenue` (JSON) : `{"faites": ["connexions", "equipe", "agents"], "fini": false}`.
    `tr_bienvenue(): array` → `['etapes' => ['connexions', 'equipe', 'agents', 'fin'], 'faites' => [...], 'fini' => bool,
    'reste' => [string, ...]]` ; `tr_bienvenue_avancer(string $etape): array` (marque l'étape faite ; `fin` pose
    `fini = true`). Le dirigeant seul (profil `pdg`) ; les autres : 403.
  - Les quatre écrans de « Bienvenue » (spec des assistants 5.3) :
    1. **connexions** : ce qui est branché (lecture seule au lot 3 : le cockpit, Social, SMS, les API saisies, sans aucune
       clé) ; « Suivant ». Le lot 4 y met la saisie.
    2. **équipe** : les personnes en tableau compact (nom, profil, magasins, courriel), « + une personne » (nom,
       téléphone, profil, magasins, courriel), un résumé avant d'enregistrer ; enregistre par `tr_personne_ecrire`.
    3. **agents** : les postes de `TR_ROLES` avec un interrupteur chacun ; `tr_poste_activer(string $id, bool $actif):
       void` ne touche que `actif` dans le réglage `postes` (les autres champs restent) ; au lot 3 chaque poste part de ses
       réglages d'aujourd'hui, le tronc commun vient au lot 4.
    4. **fin** : `reste` en une liste courte (aucune connexion ; seul dans l'équipe ; aucun agent actif), puis « Terminer ».
  - Chaque étape s'enregistre en avançant ; à la reconnexion, l'assistant reprend à la première étape non faite ; une fois
    fini il ne revient plus, et chaque étape reste ouverte depuis « Que veux-tu faire ? ».
  - Tous les textes passent par `t()` / `tr_t()`, traduits en `pl`, `en`, `nl` (`bin/textes.php --verifier` reste à 0).
- [ ] **Step 0 : Écran** — capture du back office d'aujourd'hui (son ouverture) ; maquettes de « Que veux-tu faire ? » et
  des quatre écrans de « Bienvenue » (bureau 1280 px, iPhone 13) ; accord du PDG.
- [ ] **Step 1 : Le test qui échoue** — `bienvenue.php` :

```php
ok('neuf : rien de fait, pas fini', $bienvenue($cookiePdg)['faites'] === [] && $bienvenue($cookiePdg)['fini'] === false);
ok('un franchisé n\'y a pas accès', $adminGet('bienvenue', $cookieFranchise)[0] === 403);
$avancer($cookiePdg, 'connexions');
ok('reprise : la première étape non faite', $premiereNonFaite($bienvenue($cookiePdg)) === 'equipe');
$adminPost($cookiePdg, ['op' => 'personne', 'nom' => 'Ola', 'telephone' => '32470000088', 'profil' => 'franchise', 'email' => 'ola@essai.be']);
ok('l\'équipe garde le courriel', tr_val_brut('SELECT email FROM ai_tro_personnes WHERE telephone = ?', ['32470000088']) === 'ola@essai.be');
$posteAvant = $reglagePostes()['directeur-financier'] ?? [];
$adminPost($cookiePdg, ['op' => 'poste_activer', 'id' => 'directeur-financier', 'actif' => false]);
ok('poste_activer ne touche que actif', array_diff_key($reglagePostes()['directeur-financier'], ['actif' => 1]) == array_diff_key($posteAvant, ['actif' => 1]) && $reglagePostes()['directeur-financier']['actif'] === false);
ok('ce qui reste est dit', in_array('Aucune connexion', $bienvenue($cookiePdg)['reste'], true));
$avancer($cookiePdg, 'fin');
ok('fini : ne revient plus', $bienvenue($cookiePdg)['fini'] === true);
ok('le client 2 n\'a rien de la mise en route du client 1', $bienvenue($cookiePdgClient2)['faites'] === []);
ok('les écrans sont traduits', $textesVerifies() === 0);
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** la suite verte ; captures (fr et nl, bureau 1280 px,
  iPhone 13) dans `trooper/docs/captures/lot3/`.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : « Que veux-tu faire ? » et l'assistant Bienvenue"`
