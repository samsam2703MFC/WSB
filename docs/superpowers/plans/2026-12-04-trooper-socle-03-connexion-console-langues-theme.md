# Trooper socle, lot 3 : connexion par SMS, console, budget, langues, thème — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** chacun se connecte avec son téléphone et un code SMS ; l'exploitant crée et suit les clients dans sa console ;
chaque client a son budget du mois, sa langue et son thème ; la porte provisoire du lot 1 disparaît.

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
6 lot 3).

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
trooper/tests/connexion_sms.php, console.php, budget.php, langues.php, theme.php   NOUVEAUX
```

---

### Task 1 : Le code SMS et la session personne + client

**Files :**
- Create : `trooper/src/connexion_sms.php`, `trooper/tests/connexion_sms.php`
- Modify : `trooper/src/session.php`, `trooper/src/schema.php`, `trooper/src/acces.php` (`tr_moi`, `tr_vraie_connexion`),
  `trooper/src/outils.php` (`tr_outil_erp_moi`, `TR_ERP_ROUTES`), `trooper/src/mediatheque.php`,
  `trooper/public/api/connexion.php`, `trooper/public/app.js` et `index.html` (l'écran de connexion),
  `trooper/public/admin/admin.js` (plus de realm), `trooper/docker/apache.conf` et `bin/deployer.sh` (porte provisoire retirée)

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
ok('5 essais faux : le bon code ne passe plus', !isset($post('/api/connexion.php', ['op' => 'verifier', 'telephone' => '32470000001', 'code' => $code])[1]['comptes']));
// nouveau code, juste :
ok('deux comptes proposés', count($verif[1]['comptes']) === 2);
ok('le choix ouvre la session du bon client', $etatApres($choisir(2))['client_id'] === 2);
ok('expiré après 300 s', $verifierApres(301) === false);
ok('4e envoi en 15 min freiné', count($sms()) === 3 + $avant);
ok('sans session : 401', $get('/api/questions.php', '')[0] === 401);
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter ; reprendre la suite (`acces.php` : connexion ERP remplacée par la
  connexion SMS, le faux ERP ne sert plus qu'au protocole). **Step 4 :** la suite verte.
- [ ] **Step 5 :** captures de l'écran livré (bureau 1280 px, iPhone 13) dans `trooper/docs/captures/lot3/`.
- [ ] **Step 6 : Commit** — `git commit -am "Trooper socle : connexion par code SMS, session personne + client"`

---

### Task 2 : La console de l'exploitant

**Files :**
- Create : `trooper/src/exploitants.php`, `trooper/public/console/{index.html,console.js,console.css}`,
  `trooper/public/api/console.php`, `trooper/bin/exploitant.php`, `trooper/tests/console.php`
- Modify : `trooper/src/schema.php`, `trooper/src/base.php` (`tr_entree` : POST refusé en support), `trooper/public/app.js`
  (bandeau « Accès support, lecture seule »)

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
- [ ] **Step 0 : Écran** — maquette de la console (liste des clients en tableau : nom, statut, budget, consommation du mois,
  dernière activité ; tiroir « Nouveau client » ; page d'un client), accord du PDG.
- [ ] **Step 1 : Le test qui échoue** — `console.php` :

```php
ok('sans exploitant : 401', $get('/api/console.php?op=clients', '')[0] === 401);
$id = $consolePost(['op' => 'client_creer', 'nom' => 'Essai SA', 'slug' => 'essai', 'langue_defaut' => 'nl', 'budget_mois_eur' => '50',
    'societes' => [['nom' => 'Essai SA', 'genre' => 'reseau']], 'dirigeant' => ['nom' => 'Jan', 'telephone' => '32470000055']])[1]['id'];
ok('le dirigeant peut se connecter au nouveau client', $connecter('32470000055')['client_id'] === $id);
$consolePost(['op' => 'client_suspendre', 'id' => $id]);
ok('client suspendu : sa session refusée', $get('/api/etat.php', $cookieJan)[0] === 403);
$support = $consolePost(['op' => 'support_ouvrir', 'id' => 1]);
ok('support : lecture admise', $get('/api/questions.php', $support['cookie'])[0] === 200);
ok('support : écriture refusée', $post('/api/memoire.php', ['op' => 'noter', 'titre' => 'x'], $support['cookie'])[0] === 403);
ok('support journalisé', (int) tr_val_brut('SELECT COUNT(*) FROM ai_tro_journal_support WHERE client_id = 1') >= 2);
ok('support expiré après 2 h', $get('/api/questions.php', $supportApres(7201))[0] === 401);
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
- [ ] **Step 1 : Le test qui échoue** — `budget.php` :

```php
tr_q_brut('UPDATE ai_tro_clients SET budget_mois_eur = ? WHERE id = 1', ['1']);
tr_conso_noter('claude', 'claude-fable-5-2', 1000, 0.99);
ok('sous le budget : réponse', $question('bonjour')['erreur'] ?? '' === '');
tr_conso_noter('voix', 'eleven_flash_v2_5', 500, 0.02);
ok('budget atteint : plus de réponse', str_contains($question('bonjour')['erreur'], 'budget du mois'));
ok('le client 2 répond toujours', ($questionClient2('bonjour')['erreur'] ?? '') === '');
ok('une mission s\'arrête avant l\'appel suivant', $missionApresBudget()['statut'] === 'arretee');
ok('le SMS de connexion part et se compte', $smsConnexion() && tr_conso_mois(1) > 1.01);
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
  Delete : `trooper/public/fonts/` (Gotham)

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
