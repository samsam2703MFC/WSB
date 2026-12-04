# Trooper socle, lot 1 : la sortie — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** Troop tourne depuis `WSB/trooper/`, dans son propre conteneur, avec ses clés chiffrées, et parle au cockpit, au
Marketing et au Social en HTTPS avec un jeton réservé à Trooper ; encore un seul client.

**Architecture :** on copie le code de Troop tel quel (consultant_BO `trooper/`), puis on coupe ses attaches au serveur du
cockpit : plus de `tr_cockpit()`, d'`erpCle()`, de `ceo_app_setting` ni de cookie du siège. Les applications du groupe
deviennent des **connexions** (table `ai_tro_connexions` : adresse, jeton chiffré) appelées par un seul client HTTP
(`tr_service`). Le cockpit et le module Marketing/Social acceptent un en-tête `X-Trooper-Jeton`. Le socle a son image
Docker, sa base MariaDB, son déploiement (`wsm trooper`), et une porte provisoire (mot de passe Apache) jusqu'à la
connexion par SMS du lot 3.

**Tech Stack :** PHP 8.3 sans framework ni Composer, PDO (MariaDB en ligne, SQLite en test), libsodium, curl, JavaScript
sans compilation, Apache dans `php:8.3-apache`, `librsvg2-bin`, Docker Compose derrière le Traefik du serveur WSB.

**Spec :** `docs/superpowers/specs/2026-12-04-trooper-socle-multi-clients-design.md` (sections 3, 5.4, 5.6, 5.8, 6 lot 1).

## Global Constraints

- Chaque fichier de `trooper/src/` commence par `defined('TROOPER') || exit;` et `declare(strict_types=1);` (comme Troop).
- Tables : préfixe `ai_tro_`. Aucune autre table n'est écrite par le socle.
- Aucun secret dans git, dans un journal, dans une réponse à Claude ou au navigateur ; les secrets en base sont chiffrés
  (libsodium `crypto_secretbox`) avec une clé qui vit hors de la base, dans le dossier `cles` de la configuration.
- Appels sortants vers les applications du groupe : HTTPS seulement ; `http://` admis pour `127.0.0.1` et `localhost`
  (tests) et rien d'autre.
- Textes des écrans : pas de tiret cadratin (« — ») ; captures bureau 1280 px et iPhone 13 pour tout écran changé.
- consultant_BO : les clés par `shared/src/erp_cles.php` seulement ; `php shared/bin/tests_noms_globaux.php` et
  `php shared/bin/test_chargement.php` verts ; mise en ligne par PR dans la branche par défaut (`shared/CLAUDE.md`).
- marketing : suivre son `CLAUDE.md` ; le jeton de service du groupe (`erp_jeton_service`) ne sort pas du serveur du cockpit.
- Messages de commit en français.

## Review Focus

1. **Jeton absent ou faux** sur le cockpit, le Marketing ou le Social : 401, jamais un repli silencieux sur une autre source
   d'identité ; Troop dit « connexion au cockpit refusée » plutôt qu'un chiffre vide.
2. **Une route d'écriture du cockpit** (`/sync`, `/envoyer`, `/coffre`…) appelée avec le jeton de Trooper : refusée par le
   cockpit lui-même, pas seulement par Troop.
3. **Une clé de chiffrement perdue ou changée** : les secrets illisibles rendent `''` et un message « clé à ressaisir »,
   jamais une exception qui casse toute la page.
4. **Une adresse de connexion en `http://` vers un hôte public, ou avec des identifiants dans l'URL** : refusée à
   l'enregistrement et à l'appel.
5. **Le conteneur redémarré** : base, données, clés et configuration survivent (volumes), le cron des rapports repart.

---

## Plan des fichiers

```
WSB/trooper/
  src/                 copie de consultant_BO trooper/src (puis modifiée)
    secrets.php        NOUVEAU : clé maîtresse, tr_chiffrer / tr_dechiffrer (sortis de session.php)
    connexions.php     NOUVEAU : ai_tro_connexions, tr_connexion, tr_service
  public/              copie de consultant_BO trooper/public/trooper (l'appli servie à la racine du domaine)
    admin/             le back office (inchangé de place : /admin/)
    api/               l'API (inchangée)
  bin/worker.php       copie
  bin/deployer.sh      NOUVEAU : déploiement sur le serveur (appelé par « wsm trooper »)
  docker/              NOUVEAU : Dockerfile, compose.yml, apache.conf, cron, fonts.conf
  tests/               copie, chemins adaptés ; e2e_cockpit.php et renommage_tables.php retirés
    secrets.php        NOUVEAU
    e2e_connexions.php NOUVEAU (remplace e2e_cockpit.php)
    sans_cockpit.php   NOUVEAU (test statique)
  visuel/              copie (polices et modèles : sortis du dépôt au lot 2)
  CLAUDE.md, README.md, PROVENANCE.md
WSB/serveur/wsm, WSB/serveur/installer.sh       une commande « trooper » et sa ligne sudoers
WSB/.github/workflows/trooper.yml               tests + déploiement
consultant_BO/shared/src/trooper_service.php    NOUVEAU : le jeton de Trooper sur l'API du cockpit
consultant_BO/shared/public/api/index.php       la garde l'accepte ; GET /trooper/routes
consultant_BO/shared/bin/trooper_jeton.php      NOUVEAU : tirer le jeton (une fois, sur le serveur)
marketing/api/src/Support/Identity.php, Settings.php ; marketing/api/social/src/bootstrap.php, troop.php
```

---

### Task 1 : La copie de Troop dans `WSB/trooper/`, ses tests verts

**Files :**
- Create : `trooper/` (copie, voir plan des fichiers), `trooper/PROVENANCE.md`
- Modify : `trooper/tests/e2e_trooper.php`, `trooper/tests/acces.php` et les autres tests (détection des chemins)
- Delete : `trooper/tests/renommage_tables.php`, `trooper/tests/e2e_cockpit.php` (remplacé à la tâche 4)

**Interfaces :**
- Produces : l'arborescence ci-dessus ; `trooper/src/tout.php` reste le point d'entrée du code serveur.

- [ ] **Step 1 : Copier**

```bash
SRC=/home/user/consultant_BO/trooper; DST=/home/user/WSB/trooper
mkdir -p "$DST"
cp -a "$SRC/src" "$SRC/bin" "$SRC/tests" "$SRC/visuel" "$SRC/CLAUDE.md" "$SRC/README.md" "$DST/"
mkdir -p "$DST/docs" && cp -a "$SRC/docs/maquettes" "$DST/docs/"
cp -a "$SRC/public/trooper" "$DST/public"
rm "$DST/bin/deploy_verifier.sh" "$DST/tests/renommage_tables.php" "$DST/tests/e2e_cockpit.php"
```

- [ ] **Step 2 : `PROVENANCE.md`** : le commit source (`git -C /home/user/consultant_BO rev-parse HEAD`), la date, et la
  règle : « le Troop de consultant_BO continue de servir le PDG jusqu'au lot 5 ; un correctif fait là-bas avant la bascule
  se reporte ici ».

- [ ] **Step 3 : Chemins des tests.** Dans chaque test, la détection « WSB : projets/trooper/site / consultant_BO :
  public/trooper » devient un seul cas : `$site = dirname(__DIR__) . '/public'; $lib = dirname(__DIR__) . '/src/tout.php';`.

- [ ] **Step 4 : Lancer la suite**

```bash
cd /home/user/WSB/trooper && for t in tests/{e2e_trooper,acces,controles_auto,jauges,postes_formation,rapports,reparation_historique}.php; do php "$t" | tail -1; done
```

Expected : chaque ligne « N réussis, 0 échoués ». Un échec dû à une dépendance au cockpit se corrige aux tâches 2 à 4 :
le noter dans le commit, ne pas le masquer.

- [ ] **Step 5 : `CLAUDE.md`** : remplacer l'en-tête « Ce dossier » par la place du socle (WSB, son conteneur, ses tests) ;
  le reste est gardé et mis à jour par chaque tâche qui change une règle.

- [ ] **Step 6 : Commit** — `git add trooper && git commit -m "Trooper socle : copie de Troop (consultant_BO) dans trooper/"`

---

### Task 2 : Les clés chiffrées et une configuration sans cockpit

**Files :**
- Create : `trooper/src/secrets.php`, `trooper/tests/secrets.php`
- Modify : `trooper/src/base.php`, `trooper/src/session.php` (ses `tr_chiffrer`/`tr_dechiffrer` partent dans secrets.php),
  `trooper/src/tout.php`, `trooper/src/claude.php`, `trooper/src/voix.php`, `trooper/src/sms.php`, `trooper/src/credit.php`,
  `trooper/src/depots.php`, `trooper/src/facebook.php`, `trooper/src/caractere.php`

**Interfaces :**
- Produces :
  - `tr_config(): array` lit seulement `TROOPER_CONFIG` / `PROJET_CONFIG` ; clés : `dsn`, `user`, `pass`, `donnees`,
    `cles` (dossier des clés, défaut `<donnees>/cles`).
  - `tr_dossier_cles(): string` (créé en 0700).
  - `tr_cle_maitre(): string` — 32 octets, fichier `<cles>/maitre.key` créé en 0600 au premier appel.
  - `tr_chiffrer(string $clair): string` → `'tr1:' . base64(nonce . boîte)` ; `tr_dechiffrer(string $c): string` → le clair,
    ou `''` si illisible (mauvaise clé, valeur abîmée).
  - `tr_reglage()` déchiffre une ligne `secret = 1` qui commence par `tr1:` ; `tr_reglage_ecrire($cle, $val, true)` chiffre.
    `tr_reglages_publics()` masque à partir du clair (`••••` + 4 derniers caractères, comme avant).
- Retirés : `tr_cockpit`, `tr_racine_cockpit`, `tr_reglage_cockpit`, `TR_COOKIE_SIEGE`, `tr_siege_valide`, `tr_connecter`,
  `TR_CONNEXION_EXIGEE`, `tr_connexion_exigee`, `tr_schema_renommer`.

- [ ] **Step 1 : Le test qui échoue** — `trooper/tests/secrets.php` (même squelette que les autres : config SQLite
  temporaire, `TROOPER_CONFIG`) :

```php
tr_reglage_ecrire('sms.smsapi_cle', 'cle-tres-secrete-1234', true);
$brut = (string) tr_val("SELECT val FROM ai_tro_reglages WHERE cle = 'sms.smsapi_cle'");
ok('le secret est chiffré en base', str_starts_with($brut, 'tr1:') && !str_contains($brut, 'tres-secrete'));
ok('il se relit en clair', tr_reglage('sms.smsapi_cle') === 'cle-tres-secrete-1234');
ok('la page ne voit que la fin', tr_reglages_publics()['sms.smsapi_cle'] === '••••1234');
ok('la clé maîtresse est en 0600', (fileperms(tr_dossier_cles() . '/maitre.key') & 0777) === 0600);
file_put_contents(tr_dossier_cles() . '/maitre.key', random_bytes(32));   // une autre clé
ok('clé changée : vide, pas d\'exception', tr_dechiffrer($brut) === '');
ok('un réglage non secret reste en clair', (tr_reglage_ecrire('langue', 'fr-FR') ?? true) && tr_val("SELECT val FROM ai_tro_reglages WHERE cle = 'langue'") === 'fr-FR');
```

- [ ] **Step 2 :** `php trooper/tests/secrets.php` → échoue (`tr_dossier_cles` indéfinie).

- [ ] **Step 3 : Implémenter** `secrets.php` (les fonctions ci-dessus ; `tr_chiffrer`/`tr_dechiffrer` reprennent le
  format de `session.php`, préfixe `tr1:` en plus), le chiffrement transparent dans `tr_reglage`/`tr_reglage_ecrire`, et
  `tr_config()` sans branche cockpit. Les sessions ERP (`session.php`) gardent leurs jetons chiffrés par les mêmes fonctions.

- [ ] **Step 4 : Les clés, sans `erpCle()`.** Chaque lecteur garde l'ordre « réglage (roue) → variable d'environnement » et
  perd la branche `erp_cles` : `claude.php` (clé, espace : réglage `anthropic.espace` au lieu de `ceo_app_setting`
  `anthropic`), `voix.php` (`elevenlabs`), `sms.php` (`sms.smsapi_cle`), `credit.php` (`anthropic.cle_admin`),
  `depots.php` (`github.jetons`). `facebook.php` et le jeton du Social passent à la tâche 3. `caractere.php:278` : la branche
  cockpit lit l'objectif par `tr_objectif_jour()` (tâche 3) au lieu de tester `tr_cockpit()`.

- [ ] **Step 5 :** `php trooper/tests/secrets.php` → tout ✓ ; puis la suite de la tâche 1 → toujours verte.

- [ ] **Step 6 : Commit** — `git commit -am "Trooper socle : clés chiffrées hors base, configuration sans le cockpit"`

---

### Task 3 : Les connexions du groupe et `tr_service`

**Files :**
- Create : `trooper/src/connexions.php`
- Modify : `trooper/src/schema.php` (table, `TR_SCHEMA_VERSION` = 9), `trooper/src/tout.php`, `trooper/src/outils.php`
  (`tr_cockpit_api`, `tr_outils` ligne 90, exécution des outils `cockpit_lire`, `formation_*`, `photos_taches`,
  `marketing_module_lire`, `landing_lire`), `trooper/src/rapports_cockpit.php`, `trooper/src/facebook.php`,
  `trooper/src/visuel.php` (`tr_ds_base`, hôtes admis), `trooper/src/voix.php` (mots du cockpit), `trooper/src/jauges.php`
  (`tr_api_bibliotheque`, branches 910 et 939), `trooper/src/mediatheque.php`, `trooper/public/api/admin.php`,
  `trooper/public/api/connexion.php`

**Interfaces :**
- Produces :
  - Table `ai_tro_connexions (id INTEGER PRIMARY KEY AUTO_INCREMENT, type VARCHAR(20) NOT NULL, nom VARCHAR(120) NOT NULL
    DEFAULT '', url VARCHAR(500) NOT NULL, config TEXT, secret TEXT, actif INTEGER NOT NULL DEFAULT 1, maj DATETIME)`,
    index unique `ai_tro_connexions_type (type)` (le lot 2 y ajoute le client, le lot 4 plusieurs connexions manuelles).
  - `const TR_CONNEXION_TYPES = ['cockpit' => ['url_formation'], 'marketing' => [], 'social' => ['ds_url'], 'landing' => []];`
    (clés de `config` admises en plus de `url`).
  - `tr_connexion(string $type): ?array` → `['url' => …, 'jeton' => clair, …config]`, ou `null` (absente ou inactive).
  - `tr_a_connexion(string $type): bool`.
  - `tr_connexion_ecrire(string $type, string $url, array $config = [], ?string $jeton = null): void` (refuse une URL que
    `tr_url_permise` refuse : `InvalidArgumentException`).
  - `tr_url_permise(string $url): bool` — `https://`, ou `http://` vers `127.0.0.1` / `localhost` ; jamais d'identifiants
    dans l'URL.
  - `tr_service(string $type, string $methode, string $chemin, array $params = [], $corps = null, int $delai = 60): array`
    → `[int $code, string $corps]`. Type `formation` = la connexion `cockpit` avec son `url_formation`. En-tête
    `X-Trooper-Jeton: <jeton>` ; `User-Agent: trooper` ; pas de redirection suivie ; `tr_curl_vivant()` gardé.
    Sans connexion : `RuntimeException('pas de connexion « <type> »')`.
  - `tr_cockpit_api()` garde sa signature (ses appelants ne changent pas) et passe par `tr_service`.
- Retirés : les variables `TROOPER_COCKPIT_URL`, `TROOPER_COCKPIT_CHEMIN`, `TROOPER_MARKETING_URL`,
  `TROOPER_MARKETING_JETON_FICHIER`, `TROOPER_LANDING_URL`, `TROOPER_SOCIAL_URL`, `TROOPER_SOCIAL_JETON`, `TROOPER_DS_URL`.

- [ ] **Step 1 : Les tests qui échouent** — ajouter à `trooper/tests/secrets.php` (même base) :

```php
ok('http public refusé', !tr_url_permise('http://exemple.com/api'));
ok('identifiants dans l\'URL refusés', !tr_url_permise('https://a:b@exemple.com/api'));
ok('https admis', tr_url_permise('https://cockpit.exemple.com/consulant_bo/api/cockpit'));
ok('local admis pour les tests', tr_url_permise('http://127.0.0.1:18940/x'));
tr_connexion_ecrire('cockpit', 'http://127.0.0.1:18940/consulant_bo/api/cockpit', ['url_formation' => 'http://127.0.0.1:18940/formation/api/cockpit'], 'jeton-trooper-de-test-0123456789abcdef');
ok('jeton chiffré en base', !str_contains((string) tr_val("SELECT secret FROM ai_tro_connexions WHERE type = 'cockpit'"), 'jeton-trooper'));
ok('connexion relue', (tr_connexion('cockpit')['jeton'] ?? '') === 'jeton-trooper-de-test-0123456789abcdef');
ok('pas de marketing', tr_connexion('marketing') === null);
```

- [ ] **Step 2 :** `php trooper/tests/secrets.php` → échoue (`tr_url_permise` indéfinie).

- [ ] **Step 3 : Implémenter** `connexions.php` et la table ; brancher chaque appel listé dans **Files** sur
  `tr_service` :
  - cockpit (`cockpit_lire`, `photos_taches`, mots de la dictée `TR_ECOUTE_SOURCES`, `tr_objectif_jour`,
    `tr_ouverture_jour`, `tr_projection_jour`, jauges, `tr_bo_magasins`) → type `cockpit` ;
  - Formation (`formation_lire`, `formation_ecrire`) → type `formation` ;
  - aperçu des rapports (`tr_cockpit_rapport_apercu`, `POST /rapports/apercu`) → type `cockpit` ;
  - `marketing_module_lire`, logo du franchisé, médiathèque du Marketing (`visuel.php:344`) → `marketing` ;
  - `landing_lire` → `landing` ;
  - Social (`facebook.php`, `social_lire`) → `social` ; le design system (`tr_ds_base`) → `config.ds_url` de la
    connexion `social`, sinon l'`url` du Social sans `api/v1/social`.
  - Chaque `if (tr_cockpit())` devient `if (tr_a_connexion('<type>'))` (outil absent sans sa connexion) ; les messages
    « n'existe que dans consultant_BO » deviennent « pas de connexion au cockpit pour ce compte ».
  - `tr_api_bibliotheque()` lit `GET /trooper/routes` (tâche 5) par la connexion `cockpit`, gardé une heure dans le réglage
    interne `cockpit.routes` (ajouté à `TR_REGLAGES_INTERNES`) ; sans connexion : `[]`.
  - `mediatheque.php` : la branche « jeton admin du cockpit » (`erpAdminToken`) part ; sans jeton ERP de la personne,
    l'outil répond « la Médiathèque de TF Buddy reviendra avec le protocole TF Buddy ».
  - `visuel.php:109` : les hôtes admis pour les images = ceux des connexions `marketing`, `landing`, `social` + `TR_VISUEL_SITES`.

- [ ] **Step 4 :** `php trooper/tests/secrets.php` → tout ✓.

- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : les connexions du groupe (cockpit, Formation, Marketing, Social, Landing) par tr_service"`

---

### Task 4 : Le bout en bout des connexions et la garde statique

**Files :**
- Create : `trooper/tests/e2e_connexions.php`, `trooper/tests/sans_cockpit.php`
- Modify : `trooper/tests/faux_cockpit.php` (exige `X-Trooper-Jeton`, sert `/trooper/routes`), `trooper/tests/faux_social.php`
  (exige `X-Trooper-Jeton`), `trooper/tests/e2e_trooper.php`, `trooper/tests/acces.php`, `trooper/tests/rapports.php`,
  `trooper/tests/jauges.php` (connexions semées au lieu des variables d'environnement retirées)

**Interfaces :**
- Consumes : `tr_connexion_ecrire`, `tr_service`, `tr_outils_permis` (Task 3).
- Produces : `trooper/tests/outils_test.php` : `tr_test_config(string $nom): string` (dossier temporaire + config
  SQLite + `putenv`), `tr_test_serveur(string $script, int $port, string $dossier): array` (proc_open de `php -S`),
  `tr_test_semer_connexions(int $port): void` (cockpit, formation, marketing, social, landing vers le faux serveur,
  jeton `jeton-trooper-de-test-0123456789abcdef`) — les tests existants les reprennent.

- [ ] **Step 1 : Les tests qui échouent.** `e2e_connexions.php` (faux Claude qui appelle `cockpit_lire`, faux cockpit sur
  18940, faux Social sur 18941) :

```php
ok('cockpit_lire passe le jeton', $j[0]['jeton'] === 'jeton-trooper-de-test-0123456789abcdef' && $j[0]['uri'] === '/consulant_bo/api/cockpit/stores');
ok('pas de cookie du siège', ($j[0]['cookie'] ?? '') === '');
ok('formation_ecrire va à url_formation', str_starts_with($jf['uri'], '/formation/api/cockpit/formation/'));
ok('le jeton n\'est pas dans la réponse de l\'outil', !str_contains($resultatOutil, 'jeton-trooper'));
tr_q("UPDATE ai_tro_connexions SET actif = 0 WHERE type = 'cockpit'");
ok('sans cockpit, plus d\'outil cockpit_lire', !in_array('cockpit_lire', array_column(tr_outils('troop'), 'name'), true));
ok('jeton faux : 401 dit clairement', str_contains(tr_outil_executer('cockpit_lire', ['chemin' => '/stores'], $ctx)[0], 'refus'));
ok('la bibliothèque vient de /trooper/routes', isset(tr_api_bibliotheque()['/stores']));
```

  `sans_cockpit.php` (statique, sur `src/` et `public/`, commentaires compris) :

```php
foreach (['tr_cockpit(', 'erpCle(', 'ceo_app_setting', 'cockpit_s', 'tr_racine_cockpit', 'TROOPER_COCKPIT_URL', 'service-token'] as $mot)
    ok("aucun « $mot »", $trouves($mot) === [], implode(', ', $trouves($mot)));
ok('127.0.0.1 seulement dans connexions.php', array_diff($trouves('127.0.0.1'), ['src/connexions.php']) === []);
```

- [ ] **Step 2 :** les deux tests échouent (jeton absent du journal du faux cockpit ; mots encore présents).

- [ ] **Step 3 :** adapter les faux serveurs et les tests existants (semer les connexions par `outils_test.php`), finir les
  branches restantes que le test statique signale.

- [ ] **Step 4 :** toute la suite verte (commande de `00-ensemble`).

- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : bout en bout des connexions, plus aucune attache au cockpit"`

---

### Task 5 : consultant_BO — l'API du cockpit accepte le jeton de Trooper

Dépôt : `/home/user/consultant_BO`, branche de travail du dépôt.

**Files :**
- Create : `shared/src/trooper_service.php`, `shared/bin/trooper_jeton.php`, `shared/bin/tests_trooper_service.php`
- Modify : `shared/public/api/index.php` (la garde, la route `/trooper/routes`, le `require` à côté d'`erp_cles.php`),
  `shared/CLAUDE.md` (une règle), `shared/deploy.trigger` (une ligne, au moment de la mise en ligne)

**Interfaces :**
- Produces :
  - `const TROOPER_INTERDITS = '~^/(coffre|auth|acces|admin)(/|$)|/(cron|sync|tick|webhook|test|tester|generer|envoyer|envoi|importer|import|purger|relance|publier)(/|$)~';`
    (la même que `TR_COCKPIT_INTERDITS` de Troop).
  - `trooperJetonOk(): bool` — en-tête `X-Trooper-Jeton` égal (`hash_equals`) à `erpCle('trooper_jeton_service')`, qui doit
    faire au moins 32 caractères.
  - `trooperRoutePermise(string $method, string $path, array $corps): bool` — GET hors `TROOPER_INTERDITS` ;
    `POST /rapports/apercu` si `empty($corps['envoyer']) && empty($corps['destinataires'])` ; POST, PUT, PATCH, DELETE sur
    `^/formation/` sauf `^/formation/sop/tablette/` ; rien d'autre.
  - `trooperRoutesLecture(): array` — `[chemin => commentaire]`, l'analyse que `tr_api_bibliotheque` faisait du routeur
    (bloc des GET, routes interdites retirées), servie à `GET /trooper/routes` (jeton de Trooper seulement).
  - Dans le routeur : `$service = (erpRouteIntegration($method, $path) && erpJetonServiceOk()) || (trooperJetonOk() && trooperRoutePermise($method, $path, $corps));`
  - `php shared/bin/trooper_jeton.php` : tire 48 caractères (`bin2hex(random_bytes(24))`), les range par
    `erpCleEcrire('trooper_jeton_service', $v, true, 'Trooper')`, les affiche UNE fois sur le terminal du serveur.

- [ ] **Step 1 : Le test qui échoue** — `shared/bin/tests_trooper_service.php` (sans base : `erpCle` remplacé par une
  fonction de test si la base manque, comme les autres `tests_*.php` du dossier) :

```php
ok('GET /stores permis', trooperRoutePermise('GET', '/stores', []));
ok('GET /coffre refusé', !trooperRoutePermise('GET', '/coffre/cles', []));
ok('POST /sync refusé', !trooperRoutePermise('POST', '/ventes/sync', []));
ok('aperçu sans envoi permis', trooperRoutePermise('POST', '/rapports/apercu', ['blocs' => ['ca']]));
ok('aperçu avec envoi refusé', !trooperRoutePermise('POST', '/rapports/apercu', ['envoyer' => true]));
ok('écriture Formation permise', trooperRoutePermise('PUT', '/formation/modules/12', []));
ok('tablette refusée', !trooperRoutePermise('POST', '/formation/sop/tablette/x', []));
ok('POST ailleurs refusé', !trooperRoutePermise('POST', '/stores', []));
$_SERVER['HTTP_X_TROOPER_JETON'] = 'court'; ok('jeton court refusé', !trooperJetonOk());
ok('les routes de lecture se lisent', isset(trooperRoutesLecture()['/stores']));
```

- [ ] **Step 2 :** `php shared/bin/tests_trooper_service.php` → échoue (fichier absent).

- [ ] **Step 3 : Implémenter** les fonctions, la garde, la route, le script du jeton.

- [ ] **Step 4 :** `php shared/bin/tests_trooper_service.php`, `php shared/bin/tests_noms_globaux.php`,
  `php shared/bin/test_chargement.php` → verts.

- [ ] **Step 5 : Commit** (consultant_BO) — `git commit -am "Cockpit : jeton de service réservé à Trooper (lecture, aperçu des rapports, Formation)"`

---

### Task 6 : marketing — le Marketing et le Social acceptent le jeton de Trooper

Dépôt : `samsam2703MFC/marketing` (à rattacher à la session avec `add_repo` en accès « push » avant de commencer).

**Files :**
- Modify : `api/src/Support/Identity.php`, `api/src/Support/Settings.php`, `api/social/src/bootstrap.php`,
  `api/social/src/troop.php` (son en-tête de commentaire), leurs tests (suivre le `CLAUDE.md` du dépôt)

**Interfaces :**
- Produces :
  - Marketing : réglage `MAR_TROOPER_TOKEN` (`'group' => 'Module', 'label' => 'Jeton de Trooper', 'help' => 'Présenté par le
    socle Trooper (X-Trooper-Jeton), lecture seule.', 'deploy' => true`). `Identity::resolve` : un `X-Trooper-Jeton` présenté
    et juste (≥ 32 caractères, `hash_equals`) donne la source `'trooper'` avec `AuthContext::set(0, 'BRAND_ADMIN', null)`
    **pour un GET seulement** ; présenté et faux, ou avec une autre méthode : `null` (401), sans retomber sur le cookie.
  - Social : `socJetonTrooperValide(): bool` (en-tête `X-Trooper-Jeton` égal à `erp_cles.trooper_jeton_service`) accepté
    partout où `socJetonServiceValide()` l'est (lecture GET) et dans `socTroopRoute` (les écritures `/integration/posts…`
    de Troop), à côté de `sfJetonServiceExige()`.

- [ ] **Step 1 :** les tests du dépôt pour : jeton de Trooper juste en GET → 200 ; en POST sur l'API Marketing → 401 ;
  jeton faux → 401 sans repli sur la session ; Social : GET `/state` et `POST /integration/posts` avec le jeton de Trooper → admis.
- [ ] **Step 2 :** ils échouent.
- [ ] **Step 3 :** implémenter.
- [ ] **Step 4 :** la suite du dépôt passe.
- [ ] **Step 5 : Commit** (marketing) — `git commit -am "Marketing et Social : jeton réservé à Trooper (X-Trooper-Jeton)"`

---

### Task 7 : Le conteneur, le déploiement, la porte provisoire

**Files :**
- Create : `trooper/docker/Dockerfile`, `trooper/docker/compose.yml`, `trooper/docker/apache.conf`, `trooper/docker/cron`,
  `trooper/docker/fonts.conf`, `trooper/bin/deployer.sh`, `trooper/bin/sante.sh`, `.github/workflows/trooper.yml`
- Modify : `serveur/wsm` (commande `trooper`), `serveur/installer.sh` (ligne sudoers), `trooper/README.md`

**Interfaces :**
- Produces :
  - Image : `FROM php:8.3-apache` ; extensions `gd` (jpeg, freetype, webp), `intl`, `zip`, `pdo_mysql` ; paquets
    `librsvg2-bin`, `cron`, `fontconfig` ; `apache.conf` : DocumentRoot `/srv/trooper/current/public`, `AllowOverride None`,
    `SetEnv PROJET_CONFIG /srv/trooper/config.php`, refus de `/src`, `/bin`, `/tests`, `/docker` (hors DocumentRoot de toute
    façon) ; `cron` : `*/5 * * * * www-data php /srv/trooper/current/bin/worker.php rapports` ; l'entrée lance `cron` puis
    `apache2-foreground`.
  - `compose.yml`, projet `trooper` : `trooper-web` (l'image, volume hôte `/srv/trooper` monté tel quel, étiquettes Traefik
    `Host(\`${TROOPER_DOMAINE}\`)`, réseau `${TRAEFIK_NET}` lu dans le `traefik.env` de wsm) et `trooper-db`
    (`mariadb:11`, volume `/srv/trooper/db`, mot de passe dans `/srv/trooper/db.env`, réseau interne seulement).
  - `/srv/trooper/` sur l'hôte : `releases/<sha>/` (copie de `trooper/`), `current` (lien), `config.php` (créé une fois par
    `deployer.sh` : `dsn` `mysql:host=trooper-db;dbname=trooper`, mot de passe tiré au sort, `donnees` `/srv/trooper/donnees`,
    `cles` `/srv/trooper/cles`), `donnees/`, `cles/` (0700, www-data), `porte.htpasswd`.
  - `bin/deployer.sh <dossier-de-la-version-wsm> <sha>` : copie `trooper/` dans `releases/<sha>`, crée ce qui manque,
    bascule `current`, `docker compose -p trooper up -d --build`, lance `bin/sante.sh` ; en échec, remet l'ancien `current`.
  - Porte provisoire (jusqu'au lot 3) : `AuthType Basic` sur tout le site, utilisateur `trooper`, mot de passe tiré au sort
    à la création de `porte.htpasswd` et affiché une fois sur le terminal du serveur. Dans le code :
    `tr_vraie_connexion(): bool` = session ERP OU `$_SERVER['REMOTE_USER'] !== ''` — remplace l'exigence « ERP ou siège » du
    back office.
  - `wsm trooper <sha>` : appelle `bin/deployer.sh` de la version `<sha>` construite par `wsm version` ; sudoers :
    `/usr/local/sbin/wsm trooper *`.
  - `.github/workflows/trooper.yml` : sur un push touchant `trooper/**` : job `tests` (ubuntu, php 8.3 avec sqlite, sodium,
    gd ; `librsvg2-bin`) qui lance la suite ; job `deployer` (branche `main`, après `tests`, seulement si
    `vars.TROOPER_DOMAINE` existe) : `wsm version $SHA` puis `wsm trooper $SHA` par la clé `NOWY_SERWER_KLUCZ`, comme
    `serveur.yml`.

- [ ] **Step 1 : Le test qui échoue** — `trooper/bin/sante.sh <url>` : `GET <url>/api/etat.php` avec la porte → 200 et du
  JSON ; sans la porte → 401. Le lancer contre rien : échec attendu.
- [ ] **Step 2 :** écrire `docker/`, `deployer.sh`, la commande `wsm trooper`, la ligne sudoers, le workflow.
- [ ] **Step 3 : Vérifier** — `bash -n trooper/bin/deployer.sh trooper/bin/sante.sh serveur/wsm` ; si Docker est là :
  `docker build trooper/docker` puis `docker compose -f trooper/docker/compose.yml config` (avec des variables de test) ; le
  workflow : `python3 -c "import yaml,sys; yaml.safe_load(open('.github/workflows/trooper.yml'))"`.
- [ ] **Step 4 :** la suite du socle reste verte.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : conteneur, déploiement (wsm trooper), porte provisoire"`

---

### Task 8 : La mise en route (sur le serveur, avec le PDG)

Pas de code : la check-list de `trooper/README.md`, faite une fois le domaine connu.

- [ ] `TROOPER_DOMAINE` posé dans les variables GitHub ; le workflow déploie ; `bin/sante.sh https://<domaine>` → vert.
- [ ] Sur le serveur du cockpit : `php shared/bin/trooper_jeton.php` (consultant_BO livré) ; le jeton est saisi dans le
  back office du socle (connexion `cockpit`) par l'opérateur, sur le serveur ou par la porte provisoire, jamais dans une
  conversation ni dans git. Même chose pour `MAR_TROOPER_TOKEN` et la connexion `marketing`, puis `social` et `landing`.
- [ ] Les clés de la plateforme (Anthropic, ElevenLabs, SMSAPI) saisies dans les réglages du socle.
- [ ] Une question « combien de magasins ? » sur le socle répond avec le chiffre du cockpit ; le Troop actuel continue de
  servir le PDG, inchangé.
