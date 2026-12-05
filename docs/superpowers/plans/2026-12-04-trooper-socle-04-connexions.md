# Trooper socle, lot 4 : les connexions — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** chaque client branche ses systèmes : les applications du groupe, GitHub, son compte SMSAPI, et toute autre API
saisie à la main (Swagger, clé, opérations permises) ; les outils de Troop suivent ses connexions ; une version 0 neutre
des postes sert aux nouveaux clients ; TF Buddy a sa place, réservée au protocole. Le client branche aussi son compte mail ;
un agent s'adapte par l'assistant « Adapter un agent » ; ses fonctions (le contrôle automatique élargi : quand, une ou deux
données, une part en %, un mail, les destinataires) lisent des données nommées ; l'exploitant tient le tronc commun des
métiers et chaque client le spécialise (choix B du PDG).

**Ordre d'exécution :** 0 à 11, dans l'ordre (0 et 11 ajoutés le 05/12/2026, Ruling P15 du pré-vol). Avant la Task 1, toutes les maquettes du lot (les « Step 0 » des Tasks 1, 3,
5, 9 et 10) sont faites ensemble et montrées au PDG en une fois.

**Architecture :** `ai_tro_connexions` (lot 1, client au lot 2) accueille tous les types. Chaque outil déclare la
connexion dont il a besoin (`TR_OUTILS_CONNEXION`) : sans elle, l'outil n'est ni proposé à Claude ni exécutable, et la
fonction qui ne garde aucun outil disparaît des écrans. Une connexion « à la main » (logique reprise de WSB
`agenci_api.php`, recopiée) lit le Swagger, garde les opérations choisies, chiffre la clé, protège le transport (adresses
privées refusées) ; elle devient une **fonction** `api:<id>` que le dirigeant donne par profil ou par personne ; une
écriture est une action à confirmer à l'écran par la personne qui l'a demandée. Le registre `ai_tro_api` de Troop
(API vues dans les dépôts) devient la liste des suggestions à brancher.

**Tech Stack :** celui des lots précédents ; un faux serveur d'API avec son `openapi.json` pour les tests.

**Spec :** `docs/superpowers/specs/2026-12-04-trooper-socle-multi-clients-design.md` (sections 5.1 postes, 5.4, 5.5, 5.6
SMS métier, 6 lot 4, 6.1) et `docs/superpowers/specs/2026-12-04-trooper-assistants-back-office-design.md` (5.3 étape
connexions, 5.4 à 5.8, 6 lot 4 ; approuvée par le PDG le 04/12/2026).

## Global Constraints

- Tout ce que disent les lots 1 à 3.
- Une API saisie à la main : Swagger / OpenAPI 3 ou 2 (JSON ou YAML) de 2 Mo au plus, 300 opérations lues au plus, 40
  opérations permises au plus par connexion ; réponses de 15 000 caractères au plus (`TR_SORTIE_MAX`) ; délai 25 s.
- Transport des API à la main : HTTPS seulement ; adresses résolues vérifiées (pas de boucle locale, de réseau privé, de
  lien local, de métadonnées de nuage), connexion faite à l'adresse vérifiée (pas de seconde résolution), pas de
  redirection suivie. En test seulement : `TROOPER_API_HOTES_TEST=127.0.0.1` admet le faux serveur.
- Une écriture (POST, PUT, PATCH, DELETE) n'est jamais faite par Claude seul : elle devient une action `api` en attente,
  faite au clic « Confirmer » de la personne qui a posé la question.
- Avant de changer un écran (Connexions, matrice des fonctions, assistants) : capture, maquette, accord du PDG ; captures
  livrées en quatre langues sur bureau 1280 px et iPhone 13.
- Le mail : SMTP avec TLS seulement (465 TLS direct, ou 587 avec STARTTLS), authentifié ; même transport protégé que les
  API à la main (adresse publique vérifiée, connexion à l'adresse vérifiée) ; aucun retour à la ligne dans une adresse ou
  un sujet ; les réponses vont à l'adresse de réponse de la connexion mail du client (par défaut son expéditeur), jamais à
  Trooper. Sans connexion mail, l'action « mail » n'apparaît pas.
- Une fonction d'agent ne coûte rien à chaque passage : aucun appel à Claude. Une même alerte (fonction, magasin, période,
  branche) ne part qu'une fois, même si deux passages se croisent. Son message n'est pas traduit.
- Tronc commun (choix B du PDG, spec des assistants 5.7) : ce qui change ce qui est envoyé (texte, destinataires, seuil,
  condition, action, moment) ne s'applique jamais tout seul à une fonction active ni à ce que le client a réglé : il voit
  qu'une nouvelle version existe, compare, adopte d'un clic ; le nom, l'ordre et l'aide suivent le tronc ; une fonction
  coupée et jamais réglée suit le tronc en entier ; une fonction nouvelle du tronc arrive coupée.
- Droits : le tronc et les données nommées sont à l'exploitant seul (console) ; « Adapter un agent », les connexions et
  les liaisons de données sont au dirigeant du client.

## Review Focus

1. **Un Swagger énorme, mal formé, ou en YAML avec des références circulaires** : un message clair (« Swagger illisible :
   … »), aucune connexion à moitié enregistrée.
2. **Une adresse qui résout vers 127.0.0.1 ou 169.254.169.254** (DNS piégé, redirection 302) : refusée, même si l'URL saisie
   est un nom public.
3. **La clé d'une API dans une réponse** (écho d'un en-tête, message d'erreur) : masquée avant d'aller à Claude, au journal
   ou à l'écran.
4. **Une connexion retirée pendant qu'une action est en attente** : la confirmation répond « connexion retirée », rien ne part.
5. **Un franchisé qui n'a pas la fonction `api:<id>`** et qui demande quand même cette API : l'outil n'est pas proposé ; appelé
   de force, refusé ; il ne voit pas la connexion dans ses écrans.

---

## Plan des fichiers

```
trooper/src/connexions.php        types, plusieurs connexions par type, tests de connexion, TR_OUTILS_CONNEXION
trooper/src/api_manuelle.php      NOUVEAU : Swagger, transport protégé, authentification, appel, outil par connexion
trooper/src/acces.php             tr_fonctions() (fonctions api:<id>), outils filtrés par connexion
trooper/src/outils.php, sms.php, depots.php, controles_auto.php   suivent leurs connexions
trooper/src/postes_v0.php         NOUVEAU : la version 0 neutre des 12 postes
trooper/src/formation_postes.php  lit la version 0 neutre ; ses constantes d'aujourd'hui partent (export du lot 5)
trooper/public/api/admin.php, admin/admin.js   l'écran Connexions
trooper/tests/connexions_ecran.php, outils_connexion.php, api_manuelle.php, postes_v0.php, faux_api.php   NOUVEAUX
trooper/docs/postes-v0.md         produit par bin/postes_v0_doc.php, pour la relecture du PDG
trooper/src/mail.php              NOUVEAU : envoi SMTP par la connexion mail du client
trooper/src/controles_auto.php    la fonction d'agent : quand, deux données, part, mail, destinataires, une fois par période
trooper/src/donnees.php           NOUVEAU : données nommées, liaisons par type de connexion et par client
trooper/src/tronc.php             NOUVEAU : tronc commun versionné, suivi par client, adoption
trooper/public/admin/agent.js     NOUVEAU : les assistants « Adapter un agent » et « Une fonction »
trooper/public/console/tronc.js   NOUVEAU : le tronc commun dans la console
trooper/tests/mail.php, fonctions.php, donnees.php, tronc.php, adapter_agent.php, faux_smtp.php   NOUVEAUX
consultant_BO : consultant/src/ventes_pro.php et shared/public/api/index.php (la route du B2B par magasin et par mois)
```

---

### Task 0 : Un parcours dans un navigateur par application (Ruling final-4 du lot 3)

**Files :**
- Create : `trooper/tests/parcours.php`, `trooper/tests/parcours/parcours.mjs`
- Modify : `.github/workflows/trooper.yml` (une étape après « La suite du socle » : Playwright et Chromium installés, puis
  `TROOPER_PARCOURS_EXIGE=1 php tests/parcours.php`), `trooper/CLAUDE.md` (la liste des tests, la plage de ports 18900 à
  18999)

**Interfaces :**
- Produces : `tests/parcours.php` lance le site (`tr_test_serveur`), le faux SMSAPI et le faux Claude (ports 18900 à
  18902), sème deux clients, puis `node tests/parcours/parcours.mjs` (Playwright, Chromium sans options) ; sans
  `playwright` résolvable par node : une ligne « parcours sautés : pas de navigateur » et sortie 0, sauf avec
  `TROOPER_PARCOURS_EXIGE=1` (sortie 1). La dernière ligne suit le format des autres tests.
- Les trois parcours : (1) la connexion par code SMS (le code lu dans le journal du faux SMSAPI), l'appli s'ouvre, une
  question reçoit sa réponse du faux Claude ; (2) l'accès support ouvert depuis la console : le bandeau « Accès support,
  lecture seule » ; une question refusée se dit en toast, rien n'est écrit ; (3) se déconnecter puis entrer chez l'autre
  client (le numéro est chez les deux : le choix du compte) : la page est rechargée, rien du premier client ne reste à
  l'écran.
- [ ] **Step 1 :** écrire le parcours ; il passe sur l'écran d'aujourd'hui (aucun écran ne change).
- [ ] **Step 2 :** la suite verte ; l'étape de CI écrite (rien d'autre dans le workflow ne change).
- [ ] **Step 3 : Commit** — `git commit -am "Trooper socle : un parcours dans un navigateur par application"`

---

### Task 1 : Tous les types de connexion et leur écran

**Files :**
- Modify : `trooper/src/connexions.php`, `trooper/src/schema.php`, `trooper/public/api/admin.php`,
  `trooper/public/admin/admin.js`, `trooper/public/admin/admin.css`, `trooper/lang/*.php`, `trooper/src/depots.php`
  (jetons et dépôts lus dans la connexion `github`), `trooper/src/sms.php` (compte du client lu dans la connexion `smsapi`)
- Create : `trooper/tests/connexions_ecran.php`

**Interfaces :**
- Produces :
  - `TR_CONNEXION_TYPES` complet : `cockpit` (`url_formation`), `marketing`, `social` (`ds_url`), `landing`, `github`
    (`comptes` : liste ; `depots` : la liste `depots.connus` du lot 2 ; jetons dans le secret, séparés par des virgules),
    `smsapi` (`expediteur`, `pays` ; jeton dans le secret), `manuelle` (Task 3), `tfbuddy` (réservé : non enregistrable,
    l'écran dit « Arrive avec le protocole TF Buddy »).
  - Plusieurs connexions `manuelle` par client (index unique `(client_id, type, nom)`) ; une seule des autres types.
  - `tr_connexion_tester(int $id): array` → `['ok' => bool, 'message' => string]` — cockpit : `GET /stores` ; Marketing :
    `GET /session` refusé n'est pas une erreur, `GET /catalogue-charter/checks` → 200 ; Social : `GET /state` ; Landing :
    `lp_api.php?r=all` ; GitHub : `GET /user` par jeton ; SMSAPI : `GET /profile` ; manuelle : la première opération GET
    permise sans paramètre obligatoire, sinon « rien à essayer sans paramètre ».
  - `admin.php` ops : `connexions` (liste, jamais de secret : `secret_pose: bool` et les 4 derniers caractères),
    `connexion_enregistrer {id?, type, nom, url, config, jeton?}` (jeton vide = garder l'ancien), `connexion_tester {id}`,
    `connexion_retirer {id}` (passe `actif = 0` et met en échec les actions en attente de cette connexion, « connexion
    retirée »). Dirigeant seulement (`tr_est_pdg`).
  - Les réglages `github.jetons`, `depots.connus`, `sms.smsapi_cle`, `sms.expediteur`, `sms.pays` passent dans leurs
    connexions (passage de schéma : lus une fois, écrits dans la connexion, effacés des réglages).
- [ ] **Step 0 : Écran** — maquette « Connexions » du back office (rail → Troop → Connexions : un tableau, une ligne par
  connexion : type, nom, adresse, état du dernier essai, Tester, Modifier, Retirer ; « Ajouter » ; la ligne TF Buddy grisée
  « Arrive avec le protocole TF Buddy ») ; accord du PDG.
- [ ] **Step 1 : Le test qui échoue** — `connexions_ecran.php` :

```php
$r = $admin(['op' => 'connexion_enregistrer', 'type' => 'cockpit', 'nom' => 'Cockpit', 'url' => 'http://127.0.0.1:18940/consulant_bo/api/cockpit', 'config' => ['url_formation' => 'http://127.0.0.1:18940/formation/api/cockpit'], 'jeton' => str_repeat('a', 40)]);
ok('enregistrée', $r[0] === 200);
ok('la liste ne montre pas le jeton', !str_contains(json_encode($admin(['op' => 'connexions'])[1]), str_repeat('a', 40)));
ok('tester : ok', $admin(['op' => 'connexion_tester', 'id' => $r[1]['id']])[1]['ok'] === true);
ok('tfbuddy refusé', $admin(['op' => 'connexion_enregistrer', 'type' => 'tfbuddy', 'nom' => 'TF Buddy', 'url' => 'https://x.example'])[0] === 400);
ok('un franchisé ne voit pas les connexions', $adminFranchise(['op' => 'connexions'])[0] === 403);
ok('les jetons GitHub ont quitté les réglages', tr_reglage('github.jetons') === null && (tr_connexion('github')['jeton'] ?? '') !== '');
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** la suite verte. **Step 5 :** captures.
- [ ] **Step 6 : Commit** — `git commit -am "Trooper socle : l'écran des connexions (groupe, GitHub, SMSAPI, TF Buddy réservé)"`

---

### Task 2 : Les outils suivent les connexions

**Files :**
- Modify : `trooper/src/connexions.php` (`TR_OUTILS_CONNEXION`), `trooper/src/acces.php` (`tr_outils_permis`,
  `tr_fonctions`, chaque `TR_FONCTIONS` lu passe par `tr_fonctions()`), `trooper/src/outils.php` (`tr_outils`,
  `tr_outil_executer`), `trooper/src/controles_auto.php` (action SMS), `trooper/src/caractere.php` (le protocole ne cite que
  les outils du client)
- Create : `trooper/tests/outils_connexion.php`

**Interfaces :**
- Produces :
  - `const TR_OUTILS_CONNEXION` : `cockpit_lire`, `formation_lire`, `formation_ecrire`, `photos_taches`, `rapport_cockpit`
    → `cockpit` ; `marketing_module_lire` → `marketing` ; `landing_lire` → `landing` ; `social_lire`,
    `preparer_post_facebook`, `publier_post_facebook`, `design_system_visuels`, `modele_visuel`, `essayer_visuel`,
    `preparer_affiche` → `social` ; `envoyer_sms` → `smsapi` ; `lister_depots`, `lister_fichiers`, `lire_fichier`,
    `chercher_code`, `chercher_classes`, `historique_depot`, `synchroniser`, `proposer_pull_request`, `enregistrer_audit`
    → `github` ; `erp_mes_magasins`,
    `mediatheque_erp` → `tfbuddy`. Un outil absent de la table n'a besoin de rien.
  - `tr_outil_disponible(string $nom): bool` — sa connexion existe et est active.
  - `tr_outils_permis()` garde les outils permis ET disponibles (le dirigeant compris) ; `tr_outil_executer()` refuse un
    outil indisponible (« pas de connexion <type> pour ce compte »).
  - `tr_fonctions(): array` — `TR_FONCTIONS` sans les fonctions dont aucun outil n'est disponible, plus les fonctions
    `api:<id>` (Task 3). Les écrans (matrice des profils, tiroir des personnes) lisent `tr_fonctions()`.
  - Un contrôle automatique « si oui / si non : SMS » ne s'enregistre pas sans connexion `smsapi` (« pas de compte SMS pour
    ce client ») ; un contrôle déjà réglé l'écrit dans Questions au lieu d'envoyer.
- [ ] **Step 1 : Le test qui échoue** — `outils_connexion.php` :

```php
$noms = fn() => array_column(tr_outils_permis(tr_outils('troop'), tr_dirigeant()), 'name');
ok('sans social : pas de post Facebook', !in_array('preparer_post_facebook', $noms(), true));
ok('sans tfbuddy : pas d\'ERP', !in_array('erp_mes_magasins', $noms(), true) && !in_array('mediatheque_erp', $noms(), true));
ok('forcé : refusé', str_contains(tr_outil_executer('preparer_post_facebook', ['texte' => 'x'], $ctx)[0], 'pas de connexion'));
ok('la fonction Facebook disparaît des écrans', !array_key_exists('facebook', tr_fonctions()));
$semer('social');
ok('avec social : le post revient', in_array('preparer_post_facebook', $noms(), true));
ok('contrôle SMS sans compte : refusé', $creerControleSms()[0] === 400);
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** la suite verte.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : les outils et les fonctions suivent les connexions du client"`

---

### Task 3 : Les API saisies à la main

**Files :**
- Create : `trooper/src/api_manuelle.php`, `trooper/tests/api_manuelle.php`, `trooper/tests/faux_api.php`
  (sert `openapi.json` : `GET /v1/ventes`, `GET /v1/ventes/{id}`, `POST /v1/notes` ; exige `Authorization: Bearer cle-api-test-0123456789` ; journal des requêtes)
- Modify : `trooper/src/connexions.php`, `trooper/src/acces.php`, `trooper/src/outils.php` (outils `api_<id>`, action
  `api`), `trooper/public/api/questions.php` (op confirmer : action `api`), `trooper/public/api/admin.php` (ops ci-dessous),
  `trooper/public/admin/admin.js` (assistant d'ajout), `trooper/src/jauges.php` (`tr_api_bibliotheque` : les GET permis des
  connexions manuelles s'ajoutent), `trooper/src/depots.php` (registre `ai_tro_api` → suggestions)

**Interfaces :**
- Produces :
  - `tr_openapi_lire(string $texte, string $source = ''): array` → `['titre', 'serveurs' => [...], 'operations' =>
    [['id', 'methode', 'chemin', 'resume', 'parametres' => [...], 'corps' => bool]]]` ; références `$ref` locales résolues
    sur 8 niveaux au plus ; `InvalidArgumentException` avec la raison sinon. YAML lu par `yaml_parse` s'il existe, sinon
    refusé (« donnez la version JSON »).
  - `tr_api_cible(string $url): array` → `['hote', 'ip', 'port', 'url']` ou `InvalidArgumentException` ;
    `tr_ip_publique(string $ip): bool` ; `tr_api_http(string $methode, string $url, array $entetes, ?string $corps): array`
    → `[int $code, string $corps, array $entetes]` (connexion à l'IP vérifiée par `CURLOPT_RESOLVE`, pas de redirection).
  - `tr_api_auth(string $type, string $nom, string $secret): array` → en-têtes ou paramètres ; types `bearer`, `entete`
    (`<nom>: <secret>`), `basique` (`utilisateur:motdepasse`), `requete` (`?<nom>=<secret>`).
  - Config d'une connexion `manuelle` : `{"swagger_url": "…", "auth": {"type", "nom"}, "operations": [{"id", "methode",
    "chemin", "resume", "parametres"}], "permises": ["opId", …]}` ; le Swagger complet est gardé dans
    `tr_donnees('api/<id>.json')`.
  - `tr_api_appeler(array $connexion, string $opId, array $args): array` → `[string $texte, bool $erreur]` — opération
    permise seulement ; paramètres de chemin encodés ; réponse coupée à `TR_SORTIE_MAX` et passée par `tr_sans_secret()` et
    par un masquage de la valeur exacte de la clé.
  - Outil par connexion permise : `api_<id>` (« <nom> : <titre> »), paramètres `operation` (enum des `permises`) et
    `parametres` (objet) ; une opération GET s'exécute ; une autre crée une action `api` (`params` : connexion, opération,
    arguments, `personne_id` du demandeur) et répond « à confirmer à l'écran ».
  - Confirmation (`questions.php`, op `confirmer`) : action `api` seulement par la personne qui l'a demandée ; connexion
    retirée ou opération plus permise → échec « connexion retirée » / « opération plus permise ».
  - `tr_fonctions()` ajoute `api:<id>` = `[<nom de la connexion>, 'L\'API <nom>, opérations permises', ['api_<id>'], false]`
    pour chaque connexion manuelle active ; le dirigeant la donne par profil (matrice) ou par personne (plus / moins),
    comme les autres fonctions.
  - `admin.php` ops : `api_lire_swagger {url | texte}` → les opérations (rien n'est gardé) ; `connexion_enregistrer` avec
    `type: manuelle`, `config.permises` ; `api_essayer {id, operation, parametres}` (GET seulement).
  - Les lignes de `ai_tro_api` deviennent des **suggestions** (onglet « Vues dans vos dépôts » de l'écran Connexions,
    bouton « Brancher » qui préremplit l'adresse) ; `noter_api` y range une suggestion ; les outils `lister_api` et
    `appeler_api` sont retirés (une API se branche ou ne s'appelle pas).
- [ ] **Step 0 : Écran** — maquette de l'assistant « Ajouter une API » (1. adresse du Swagger ou fichier ; 2. adresse de
  base et authentification, clé ; 3. opérations à permettre, cochées, GET d'abord ; 4. essai ; 5. qui y a droit : profils)
  ; accord du PDG.
- [ ] **Step 1 : Le test qui échoue** — `api_manuelle.php` (faux API sur 18960, `TROOPER_API_HOTES_TEST=127.0.0.1`) :

```php
$ops = tr_openapi_lire(file_get_contents('http://127.0.0.1:18960/openapi.json'));
ok('trois opérations lues', count($ops['operations']) === 3);
$id = $enregistrer(['permises' => ['listerVentes', 'creerNote'], 'jeton' => 'cle-api-test-0123456789']);
ok('GET permis : données, clé masquée', str_contains($appel('listerVentes')[0], '"ventes"') && !str_contains($appel('listerVentes')[0], 'cle-api-test'));
ok('opération non permise : refusée', $appel('lireVente', ['id' => 1])[1] === true);
ok('POST : action en attente, rien n\'est parti', str_contains($appel('creerNote', ['texte' => 'x'])[0], 'confirmer') && !$fauxApiAVu('POST'));
ok('confirmée par un autre : 404', $confirmer($actionId, $autrePersonne)[0] === 404);
ok('confirmée par le demandeur : partie', $confirmer($actionId, $demandeur)[0] === 200 && $fauxApiAVu('POST'));
putenv('TROOPER_API_HOTES_TEST');
ok('127.0.0.1 refusé hors test', !$peutCibler('http://127.0.0.1:18960/'));
ok('métadonnées refusées', !tr_ip_publique('169.254.169.254') && !tr_ip_publique('10.1.2.3') && !tr_ip_publique('::1'));
ok('un franchisé sans api:<id> ne voit pas l\'outil', !in_array("api_$id", $outilsDe($franchise), true));
ok('donnée par le dirigeant : il la voit', in_array("api_$id", $outilsDe($franchiseAvecApi), true));
ok('Swagger mal formé : message clair', str_contains($erreurSwagger('{"openapi": "3.0.0", "paths": 5}'), 'Swagger illisible'));
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter (recopier la logique de `generique/backoffice/php-api/agenci_api.php`
  sans l'inclure ; noms et tables du socle). **Step 4 :** la suite verte. **Step 5 :** captures.
- [ ] **Step 6 : Commit** — `git commit -am "Trooper socle : les API saisies à la main (Swagger, clé, opérations, droits)"`

---

### Task 4 : La version 0 neutre des postes

**Files :**
- Create : `trooper/src/postes_v0.php`, `trooper/bin/postes_v0_doc.php`, `trooper/docs/postes-v0.md` (produit),
  `trooper/tests/postes_v0.php`
- Modify : `trooper/src/formation_postes.php` (`tr_fiche`, `tr_fiche_texte`, `tr_competences` lisent la version 0 neutre ;
  `TR_FICHES`, `TR_FICHE_HUMEURS`, `TR_FICHE_COMPETENCES`, `TR_FICHE_CONTROLES`, `TR_FICHE_RAPPORTS` quittent le socle),
  `trooper/tests/postes_formation.php`

**Interfaces :**
- Produces :
  - `const TR_POSTES_V0` : pour les 12 postes de `TR_ROLES` (identifiants inchangés), chaque champ de `TR_FICHE_CHAMPS`
    (mission, responsabilités, KPI et seuils, sources, méthode, règles, vision, limites, ton, `humeur_1` … `humeur_5`,
    `competences`, `rapport`, `controles`) écrit pour un réseau de franchise **sans nommer d'outil, de route ni de
    logiciel**. Une ligne qui dépend d'une connexion commence par `[cockpit]`, `[social]`, `[marketing]`, `[github]` ou
    `[smsapi]`.
  - `tr_fiche_v0(string $poste, string $champ): string` — garde les lignes sans marque et celles dont la connexion est
    active (marque retirée) ; retire les autres.
  - `tr_fiche()` : la version validée du client (`ai_tro_savoir`, genre `fiche`) d'abord, sinon `tr_fiche_v0()`. Le client
    n°1 recevra au lot 5 ses fiches d'aujourd'hui comme versions validées : rien ne change pour lui.
  - `php bin/postes_v0_doc.php` écrit `docs/postes-v0.md` (un chapitre par poste, champ par champ, les marques lisibles :
    « Avec le cockpit : … »).
  - La rédaction suit ce que chaque poste fait aujourd'hui (`TR_ROLES`, fiches de Troop), réécrit pour n'importe quel réseau ;
    `TR_JAUGES_DEFAUT`, `TR_CONTROLES_GRAINE`, `TR_RAPPORT_BLOCS` restent du logiciel du cockpit (lot 2, Task 7).
- [ ] **Step 1 : Le test qui échoue** — `postes_v0.php` :

```php
foreach (TR_ROLES as $poste => $_) foreach (TR_FICHE_CHAMPS as $champ => $_)
    ok("$poste · $champ rempli", trim(TR_POSTES_V0[$poste][$champ] ?? '') !== '');
$sansMarque = fn($t) => implode("\n", array_filter(explode("\n", $t), fn($l) => !preg_match('/^\[(cockpit|social|marketing|github|smsapi)\]/', $l)));
foreach (TR_POSTES_V0 as $poste => $champs) foreach ($champs as $champ => $t)
    ok("$poste · $champ : aucune route hors marque", !preg_match('~(^|\s)/[a-z][a-z0-9_-]+/~', $sansMarque($t)));
ok('client sans cockpit : aucune ligne [cockpit]', !str_contains(tr_fiche_texte('directeur-financier'), '[cockpit]') && !str_contains(tr_fiche_texte('directeur-financier'), '/exploitation/'));
$semer('cockpit');
ok('avec le cockpit : ses lignes, sans la marque', str_contains(tr_fiche_v0('directeur-financier', 'sources'), 'cockpit') && !str_contains(tr_fiche_v0('directeur-financier', 'sources'), '[cockpit]'));
ok('rien de la maison', !preg_match("/atelier|halle|croissant|boulanger/i", json_encode(TR_POSTES_V0)));
```

  (« boulanger » : la version neutre parle de réseau de franchise, pas de boulangerie ; un client boulanger l'écrit dans
  ses fiches.)
- [ ] **Step 2 :** il échoue. **Step 3 :** rédiger `TR_POSTES_V0`, brancher `tr_fiche`, produire `docs/postes-v0.md`.
- [ ] **Step 4 :** la suite verte (`postes_formation.php` adapté : il sème ses fiches d'essai comme versions validées).
- [ ] **Step 5 :** le PDG relit `docs/postes-v0.md` et valide (ou corrige) avant la fusion du lot.
- [ ] **Step 6 : Commit** — `git commit -am "Trooper socle : la version 0 neutre des 12 postes"`

---

### Task 5 : La connexion mail

**Files :**
- Create : `trooper/src/mail.php`, `trooper/tests/mail.php`, `trooper/tests/faux_smtp.php` (port 18965 : EHLO, STARTTLS
  refusé, AUTH LOGIN et PLAIN, MAIL, RCPT, DATA, QUIT ; exige `utilisateur` / `mot-de-passe-test` ; journal
  `FAUX_SMTP_JOURNAL`, un message brut par ligne JSON)
- Modify : `trooper/src/connexions.php` (type `mail`, `tr_connexion_tester`), `trooper/public/admin/admin.js` (formulaire
  du type mail dans l'écran Connexions), `trooper/lang/*.php`

**Interfaces :**
- Consumes : `tr_api_cible(string $url): array` (Task 3) pour l'adresse du serveur ; `tr_sans_secret(string): string`.
- Produces :
  - Type `mail` dans `TR_CONNEXION_TYPES` (une par client) : `url` = `smtps://hote:465` ou `smtp://hote:587` ; config
    `{"utilisateur", "expediteur", "nom_expediteur", "repondre_a"}` ; le mot de passe dans le secret (chiffré, jamais rendu).
  - `tr_mail_envoyer(string $a, string $sujet, string $texte): array` → `[bool $parti, string $raison]` — connexion mail du
    client courant ; `From: "<nom_expediteur>" <expediteur>`, `Reply-To: <repondre_a ou expediteur>`, sujet en
    `=?UTF-8?B?…?=`, corps `text/plain; charset=UTF-8` en base64 ; adresse ou sujet avec `\r` ou `\n`, ou adresse qui ne
    passe pas `FILTER_VALIDATE_EMAIL` → `[false, 'adresse refusée']` sans connexion ; délai 20 s ; client SMTP écrit dans
    `mail.php` (flux `stream_socket_client`, `ssl://` pour 465, `stream_socket_enable_crypto` après STARTTLS), aucune
    bibliothèque ajoutée.
  - `smtp://` sans STARTTLS n'est admis que si `TROOPER_API_HOTES_TEST` admet l'hôte (le faux serveur) ; sinon refusé.
  - `tr_connexion_tester` d'une connexion mail : EHLO, (STARTTLS), AUTH, QUIT ; aucun mail ne part.
  - `tr_mail_disponible(): bool` — une connexion mail active ; l'action `mail` des fonctions n'existe qu'avec elle (Task 6).
- [ ] **Step 0 : Écran** — maquette du formulaire « Compte mail » dans l'écran Connexions (serveur, port, utilisateur, mot
  de passe, expéditeur, nom, adresse de réponse ; Tester) ; accord du PDG.
- [ ] **Step 1 : Le test qui échoue** — `mail.php` :

```php
$enregistrerMail(['url' => 'smtp://127.0.0.1:18965', 'config' => ['utilisateur' => 'utilisateur', 'expediteur' => 'alertes@essai.be', 'nom_expediteur' => 'Troop', 'repondre_a' => 'direction@essai.be'], 'jeton' => 'mot-de-passe-test']);
ok('tester : ok, rien n\'est parti', $tester()['ok'] === true && $mails() === []);
[$parti] = tr_mail_envoyer('jan@essai.be', 'Alerte B2B', "Le B2B de Halle fait 40 %.");
ok('parti', $parti && count($mails()) === 1);
ok('réponses au client', str_contains($mails()[0], 'Reply-To: direction@essai.be'));
ok('expéditeur', str_contains($mails()[0], 'From: "Troop" <alertes@essai.be>'));
ok('injection d\'en-tête refusée', tr_mail_envoyer("jan@essai.be\r\nBcc: x@y.z", 'x', 'x') === [false, 'adresse refusée'] && count($mails()) === 1);
ok('le mot de passe nulle part', !str_contains(json_encode($admin(['op' => 'connexions'])[1]) . $journalServeur(), 'mot-de-passe-test'));
putenv('TROOPER_API_HOTES_TEST');
ok('smtp sans TLS refusé hors test', tr_mail_envoyer('jan@essai.be', 'x', 'x')[0] === false);
ok('le client 2 n\'envoie pas par le compte du client 1', $avecClient(2, fn() => tr_mail_disponible()) === false);
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** la suite verte ; captures.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : la connexion mail du client"`

---

### Task 6 : La fonction d'agent (le contrôle automatique élargi)

**Files :**
- Modify : `trooper/src/schema.php`, `trooper/src/controles_auto.php`, `trooper/src/rapports.php` (fonctions « avec le
  rapport »), `trooper/public/api/admin.php` (op `controle` : nouveaux champs ; op `fonction_journal`)
- Create : `trooper/tests/fonctions.php`

**Interfaces :**
- Consumes : `tr_mail_envoyer`, `tr_mail_disponible` (Task 5) ; `tr_ctrl_appeler`, `tr_ctrl_lire`, `tr_ctrl_juger`,
  `tr_ctrl_magasins` (aujourd'hui).
- Produces :
  - `ai_tro_controles` gagne : `quand VARCHAR(8) NOT NULL DEFAULT 'jour'` (`jour`, `semaine`, `mois`, `rapport`) ;
    `jour_periode INTEGER NOT NULL DEFAULT 0` (semaine : 1 à 7, lundi = 1 ; mois : 1 à 28) ; `periode_lue VARCHAR(8) NOT
    NULL DEFAULT 'courante'` (`courante`, `ecoulee`) ; `par_magasin INTEGER NOT NULL DEFAULT 0` ; `b_chemin VARCHAR(300)
    NOT NULL DEFAULT ''`, `b_champ VARCHAR(120) NOT NULL DEFAULT ''` (la donnée B, même source que A) ; `part INTEGER NOT
    NULL DEFAULT 0` (1 : la valeur jugée est A ÷ B × 100, arrondie à 1 décimale ; B = 0 → pas de jugement, « B nul ») ;
    `si_oui_adresse`, `si_non_adresse VARCHAR(190) NOT NULL DEFAULT ''`. `si_oui_dest` et `si_non_dest` deviennent une
    liste séparée par des virgules (`VARCHAR(40)` ; MariaDB : `MODIFY`) ; `si_oui_message` et `si_non_message` deviennent
    `TEXT` (300 caractères au plus pour SMS et notification, 2 000 pour un mail, vérifié à l'écriture).
  - `TR_CTRL_ACTIONS` + `mail` ; `TR_CTRL_DESTINATAIRES` = `pdg` (« Le dirigeant »), `franchise` (« Le franchisé du
    magasin », personnes de profil `franchise` dont les magasins contiennent le magasin ; aucun → rien à ce titre),
    `numero`, `adresse`. `mail` sans `tr_mail_disponible()` → 400 « pas de compte mail pour ce client ».
  - Champs du message : `{magasin}`, `{valeur}` (A), `{valeur_b}`, `{part}` (« 40,0 % »), `{seuil}`, `{mois}`
    (« 11/2026 »), `{jour}` (« 30/11/2026 ») ; le sujet d'un mail = la question de la fonction, ses champs remplacés.
  - Table du client `ai_tro_fonction_envois (id …, client_id INTEGER NOT NULL, controle_id INTEGER NOT NULL, magasin
    VARCHAR(40) NOT NULL DEFAULT '', periode VARCHAR(10) NOT NULL, branche VARCHAR(3) NOT NULL, destinataire VARCHAR(190)
    NOT NULL DEFAULT '', etat VARCHAR(10) NOT NULL, detail VARCHAR(200) NOT NULL DEFAULT '', quand DATETIME)` avec un index
    unique `(client_id, controle_id, magasin, periode, branche, destinataire)` ; la ligne s'insère AVANT l'envoi (doublon →
    rien ne part), `etat` ∈ `parti`, `manque` (personne sans adresse ou sans numéro, envoi refusé) ; c'est le journal de la
    fonction (op `fonction_journal {id}`).
  - `tr_periode(string $quand, string $periodeLue, int $t): array` → `['cle' => …, 'mois' => 'Y-m', 'du' => 'Y-m-d', 'au'
    => 'Y-m-d']` : `cle` = `Y-m-d` (jour), `o-\WW` (semaine), `Y-m` (mois et rapport), de la période lue (`ecoulee` : la
    précédente) ; le chemin reçoit `{mois}`, `{du}`, `{au}`, et `{magasin}` quand `par_magasin`.
  - `tr_controles_echus()` suit `quand` ; `rapport` ne passe jamais par l'horloge : `tr_rapport_lancer()` exécute les
    fonctions `rapport` du poste avant d'écrire.
  - `tr_controle_verifier(array $c, bool $agir = true): array` garde sa forme ; `$agir = false` calcule tout, n'écrit
    aucune ligne d'envoi et ne fait rien partir (l'aperçu).
- [ ] **Step 1 : Le test qui échoue** — `fonctions.php` (faux cockpit : `/ventes/b2b?shop={magasin}&mois={mois}` →
  Halle 400 / 1 000, Wavre 200 / 1 000, Uccle 350 / 1 000 ; Halle a une franchisée avec courriel, Uccle n'a pas de
  franchisé, le dirigeant a un courriel ; faux SMTP ; faux Claude) :

```php
$id = $fonction(['poste' => 'directeur-financier', 'question' => 'Alerte B2B {magasin} {mois}', 'quand' => 'mois', 'jour_periode' => 1, 'heure' => '08:00',
    'periode_lue' => 'ecoulee', 'par_magasin' => 1, 'chemin' => '/ventes/b2b?shop={magasin}&mois={mois}', 'champ' => 'caPro', 'b_chemin' => '/ventes/b2b?shop={magasin}&mois={mois}', 'b_champ' => 'ca',
    'part' => 1, 'operateur' => '>', 'valeur' => '30', 'si_oui_action' => 'mail', 'si_oui_dest' => 'pdg,franchise',
    'si_oui_message' => 'Le B2B de {magasin} fait {part} du CA de {mois}.', 'actif' => 1])[1]['id'];
$passer('2026-12-01 08:00');
ok('Halle : au dirigeant et à sa franchisée', $destinatairesDe('Halle') == ['dirigeant@essai.be', 'halle@essai.be']);
ok('Wavre (20 %) : rien', $destinatairesDe('Wavre') === []);
ok('Uccle sans franchisé : au dirigeant seulement', $destinatairesDe('Uccle') === ['dirigeant@essai.be']);
ok('le message rempli', str_contains($mails()[0], 'Le B2B de Halle fait 40,0 % du CA de 11/2026.'));
$avant = count($mails()); $passer('2026-12-01 08:05'); $passerEnMemeTemps('2026-12-01 08:06');
ok('une fois par période, même deux passages croisés', count($mails()) === $avant);
ok('sans Claude', $appelsClaude() === 0);
tr_q('UPDATE ai_tro_personnes SET email = ? WHERE client_id = ? AND profil = ?', ['', tr_client(), 'franchise']);
$passer('2027-01-01 08:00');
ok('franchisée sans courriel : manque au journal', in_array('manque', array_column($journal($id), 'etat'), true));
ok('B nul : pas de jugement', $verifierAvecB(0)['jugement'] === null);
ok('aperçu : rien ne part, rien au journal', $apercu($id) && count($mails()) === $avantApercu && count($journal($id)) === $journalAvant);
ok('mail sans compte mail : 400', $sansMail(fn() => $fonction(['si_oui_action' => 'mail'])[0]) === 400);
ok('le client 2 ne lit rien du client 1', $avecClient(2, fn() => tr_controles('directeur-financier')) === []);
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter ; les contrôles existants gardent leur sens (valeurs par défaut :
  `quand = 'jour'`, une donnée, un destinataire). **Step 4 :** la suite verte.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : la fonction d'agent (quand, part, mail, destinataires, une fois par période)"`

---

### Task 7 : Les données nommées et leurs liaisons

**Files :**
- Create : `trooper/src/donnees.php`, `trooper/tests/donnees.php`
- Modify : `trooper/src/schema.php`, `trooper/src/controles_auto.php` (lire `donnee_a` / `donnee_b`), `trooper/public/api/
  admin.php` (ops ci-dessous), `trooper/public/api/console.php` (ops de l'exploitant)
- consultant_BO : `consultant/src/ventes_pro.php` (`ep_exploitation_pro_mois()`), `shared/public/api/index.php` (la route),
  son test dans `consultant/bin/tests_*.php`, la liste des routes du jeton de Trooper s'il y en a une
  (`shared/bin/tests_trooper_service.php`), une ligne dans `shared/deploy.trigger`

**Interfaces :**
- Produces :
  - Table de la plateforme `ai_tro_donnees_nommees (cle VARCHAR(60) PRIMARY KEY, nom VARCHAR(120) NOT NULL, unite
    VARCHAR(8) NOT NULL DEFAULT 'eur', par_magasin INTEGER NOT NULL DEFAULT 1, exemple VARCHAR(40) NOT NULL DEFAULT '',
    liens TEXT)` — `liens` : par type de connexion, `{"cockpit": {"chemin": "…{magasin}…{mois}…", "champ": "…"}}`.
    Graine : `ca_mois` (« CA du mois ») et `ca_b2b_mois` (« CA B2B du mois »), liées au cockpit par la route ci-dessous.
  - Table du client `ai_tro_donnees_liens (id …, client_id INTEGER NOT NULL, cle VARCHAR(60) NOT NULL, connexion_id
    INTEGER NOT NULL, operation VARCHAR(120) NOT NULL, parametres TEXT, champ VARCHAR(120) NOT NULL, maj DATETIME)`
    (une par `cle` et client) : une donnée reliée à une opération GET permise d'une connexion `manuelle`.
  - `tr_donnee_lien(string $cle): ?array` → `['type' => 'cockpit' | 'manuelle' | …, 'connexion_id' => int, 'chemin' =>
    string, 'operation' => string, 'parametres' => array, 'champ' => string]` (`chemin` pour une connexion du groupe,
    `operation` et `parametres` pour une manuelle) — le lien du client d'abord, sinon celui du tronc pour un type de
    connexion active du client, sinon `null`. `tr_donnee_lire(string $cle, string $magasin, array $periode): array` →
    `[?float $valeur, string $raison]` (`$periode` : la forme de `tr_periode`, Task 6).
  - `ai_tro_controles` gagne `donnee_a VARCHAR(60) NOT NULL DEFAULT ''` et `donnee_b VARCHAR(60) NOT NULL DEFAULT ''` :
    posée, une donnée nommée remplace la route (A ou B). Activer une fonction dont une donnée n'est pas reliée → 400
    « donnée non reliée : <nom> » ; la liste des fonctions le dit (`manque: [<nom>]`).
  - Magasin par magasin : les magasins du client (`ai_tro_magasins`, `ref` = l'identifiant dans le système relié) ; avec
    le cockpit, `tr_ctrl_magasins()` comme aujourd'hui.
  - Back office : `donnees` → `[{cle, nom, reliee, par}]` ; `donnee_relier {cle, connexion_id, operation, parametres,
    champ}` ; `donnee_essayer {cle, magasin, mois}` → la valeur lue. Console : `donnees_nommees`,
    `donnee_nommee_ecrire {cle, nom, unite, par_magasin, exemple, liens}`.
  - consultant_BO : `GET /exploitation/pro/mois?shop=<id>&mois=YYYY-MM` → `{shop, mois, ca, caPro, part}` (les relevés
    du jour déjà gravés, additionnés sur le mois calendaire ; un jour sans relevé est dit `joursManquants`). La route
    d'aujourd'hui `/exploitation/pro` (jour et 30 jours glissants) ne change pas. Mise en ligne par la règle de
    consultant_BO : PR vers `claude/new-session-deedox` avec sa ligne dans `shared/deploy.trigger`, fusion et avance de la
    branche de déploiement avec l'accord du PDG.
- [ ] **Step 1 : Le test qui échoue** — `donnees.php` (faux cockpit avec la nouvelle route ; faux API avec
  `GET /v1/ventes/mois`) :

```php
ok('client avec cockpit : ca_b2b_mois reliée par le tronc', tr_donnee_lien('ca_b2b_mois')['type'] === 'cockpit');
ok('lue pour Halle en 11/2026', tr_donnee_lire('ca_b2b_mois', '5', $mois('2026-11'))[0] === 400.0);
ok('client sans cockpit : non reliée', $avecClient(2, fn() => tr_donnee_lien('ca_b2b_mois')) === null);
ok('activer sans liaison : 400 qui nomme la donnée', str_contains($avecClient(2, fn() => $activer($fonctionB2B))[1]['erreur'], 'CA B2B du mois'));
$avecClient(2, fn() => $admin(['op' => 'donnee_relier', 'cle' => 'ca_b2b_mois', 'connexion_id' => $apiClient2, 'operation' => 'ventesDuMois', 'parametres' => ['magasin' => '{magasin}', 'mois' => '{mois}'], 'champ' => 'b2b']));
ok('reliée à son API : activable', $avecClient(2, fn() => $activer($fonctionB2B))[0] === 200);
ok('la liaison du client 2 ne touche pas le client 3', $avecClient(3, fn() => tr_donnee_lien('ca_b2b_mois')) === null);
ok('un franchisé ne relie rien', $adminFranchise(['op' => 'donnee_relier', 'cle' => 'ca_mois'])[0] === 403);
```
  Et dans consultant_BO, `consultant/bin/tests_ventes_pro_mois.php` : deux jours gravés pour un magasin → `ca` et `caPro`
  sommés, `part` juste, `mois` invalide → 400, `shop` absent → 400.
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter (WSB, puis consultant_BO sur `claude/lucid-dijkstra-8nvce6`).
  **Step 4 :** la suite verte des deux dépôts.
- [ ] **Step 5 : Commit** (un par dépôt) — `git commit -am "Trooper socle : les données nommées et leurs liaisons"` ;
  `git commit -am "Cockpit : le B2B d'un magasin sur un mois (pour Trooper)"`

---

### Task 8 : Le tronc commun et la spécialisation

**Files :**
- Create : `trooper/src/tronc.php`, `trooper/tests/tronc.php`
- Modify : `trooper/src/schema.php`, `trooper/src/formation_postes.php` (`tr_fiche` : la version suivie du tronc),
  `trooper/src/controles_auto.php` (une fonction du tronc lue par le client), `trooper/src/rapports.php` et
  `trooper/src/jauges.php` (sections du rapport et échelle des humeurs suivies), `trooper/public/api/admin.php`,
  `trooper/public/api/console.php`

**Interfaces :**
- Consumes : `TR_POSTES_V0`, `tr_fiche_v0` (Task 4) ; la fonction et ses champs (Tasks 6 et 7).
- Produces :
  - Table de la plateforme `ai_tro_tronc (id …, metier VARCHAR(40) NOT NULL, unite VARCHAR(80) NOT NULL, version INTEGER NOT
    NULL, contenu MEDIUMTEXT NOT NULL, envoi VARCHAR(64) NOT NULL, cree DATETIME)`, unique `(metier, unite, version)` ;
    `unite` ∈ `fiche`, `echelle`, `rapport:<section>`, `fonction:<cle>` ; `contenu` en JSON ; `envoi` = sha256 de ce qui
    change ce qui est envoyé (une fonction : `quand`, `jour_periode`, `heure`, `periode_lue`, `par_magasin`, les données,
    la condition, `part`, les deux branches ; une section, la fiche, l'échelle : tout leur contenu). Le nom, l'ordre et
    l'aide (`nom`, `ordre`, `aide`) n'y entrent pas.
  - Version 1 semée de `TR_POSTES_V0` (fiche, échelle `humeur_1` à `humeur_5`, sections tirées de `rapport`) et d'une
    fonction : `directeur-financier` / `fonction:alerte-b2b` (chaque mois le 1er à 08:00, mois écoulé, par magasin,
    `ca_b2b_mois` ÷ `ca_mois` > 30 %, mail au dirigeant et au franchisé, le message de la spec des assistants 5.5).
  - Table du client `ai_tro_tronc_suivi (id …, client_id INTEGER NOT NULL, metier VARCHAR(40) NOT NULL, unite VARCHAR(80)
    NOT NULL, version INTEGER NOT NULL DEFAULT 0)`, unique `(client_id, metier, unite)` : `0` = suit la dernière version.
    `ai_tro_controles` gagne `tronc_unite VARCHAR(80) NOT NULL DEFAULT ''` (la fonction du tronc qu'elle spécialise).
  - `tr_tronc_ecrire(string $metier, string $unite, array $contenu): int` (l'exploitant ; une nouvelle version) ;
    `tr_tronc_dernier(string $metier, string $unite): ?array` ; `tr_tronc_pour_client(string $metier): array` → par unité
    `['unite', 'version', 'derniere', 'a_adopter' => bool, 'contenu']` ; `tr_tronc_figer(string $metier, string $unite):
    void` (à l'activation d'une fonction, à l'activation du rapport, au premier changement fait par le client : la version
    suivie devient la dernière) ; `tr_tronc_adopter(string $metier, string $unite): void` (prend la dernière : ses champs
    d'envoi remplacent ceux du client, sa version devient la dernière).
  - Règle (choix B) : `a_adopter` = version suivie > 0 et une version plus récente dont `envoi` diffère ; même `envoi` →
    la version suivie avance seule ; le nom, l'ordre et l'aide viennent toujours de la dernière ; une fonction du tronc sans
    ligne chez le client est montrée coupée (rien ne part) et suit la dernière ; l'activer crée sa ligne et la fige.
  - `tr_fiche()` : la version validée du client (`ai_tro_savoir`) d'abord, sinon la fiche du tronc à la version suivie,
    sinon `tr_fiche_v0()`.
  - Back office : `tronc_client {poste}`, `tronc_comparer {poste, unite}` → `{sienne, nouvelle, changes: [champ, …]}`,
    `tronc_adopter {poste, unite}`. Console : `tronc` (métiers, unités, versions), `tronc_ecrire {metier, unite, contenu}`.
- [ ] **Step 1 : Le test qui échoue** — `tronc.php` (clients A, B, C) :

```php
$activer('A', 'alerte-b2b');
tr_tronc_ecrire('directeur-financier', 'fonction:alerte-b2b', $avec(['valeur' => '25']));
ok('A (active) : envoie toujours à 30', $seuil('A', 'alerte-b2b') === '30');
ok('A voit la nouvelle version', $tronc('A')['fonction:alerte-b2b']['a_adopter'] === true);
ok('B (coupée, jamais réglée) : suit à 25, rien à adopter', $seuil('B', 'alerte-b2b') === '25' && $tronc('B')['fonction:alerte-b2b']['a_adopter'] === false);
tr_tronc_ecrire('directeur-financier', 'fonction:alerte-b2b', $avec(['valeur' => '25', 'nom' => 'Alerte B2B et trésorerie']));
ok('le nom suit seul, même chez A', $nom('A', 'alerte-b2b') === 'Alerte B2B et trésorerie' && $seuil('A', 'alerte-b2b') === '30');
$adopter('A', 'alerte-b2b');
ok('A adopte : 25', $seuil('A', 'alerte-b2b') === '25' && $tronc('A')['fonction:alerte-b2b']['a_adopter'] === false);
ok('l\'adoption de A ne touche pas C', $tronc('C')['fonction:alerte-b2b']['version'] === 0);
tr_tronc_ecrire('directeur-financier', 'fonction:stock-mort', $nouvelleFonction);
ok('fonction nouvelle : coupée chez tous', !$active('A', 'stock-mort') && !$active('B', 'stock-mort') && !$active('C', 'stock-mort'));
$regler('C', 'fiche', ['ton' => 'tutoiement']);
tr_tronc_ecrire('directeur-financier', 'fiche', $ficheChangee);
ok('fiche réglée par C : la sienne reste, la nouvelle est proposée', str_contains(tr_fiche_texte_de('C', 'directeur-financier'), 'tutoiement') && $tronc('C')['fiche']['a_adopter']);
ok('un dirigeant n\'écrit pas le tronc', $adminPost($cookiePdgA, ['op' => 'tronc_ecrire'])[0] === 404);
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** la suite verte.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : le tronc commun et la spécialisation (choix B)"`

---

### Task 9 : Les assistants « Adapter un agent » et « Une fonction »

**Files :**
- Create : `trooper/public/admin/agent.js`, `trooper/public/console/tronc.js`, `trooper/tests/adapter_agent.php`
- Modify : `trooper/public/admin/index.html`, `trooper/public/admin/admin.css`, `trooper/public/api/admin.php` (ops
  `agent`, `agent_apercu`, `agent_enregistrer`), `trooper/public/console/index.html`, `trooper/public/api/console.php`
  (`tronc_apercu`), `trooper/lang/*.php`

**Interfaces :**
- Consumes : `tr_controles`, `tr_controle_ecrire`, `tr_controle_verifier($c, false)` (Task 6), `tr_ctrl_ponderation_ecrire`,
  `tr_rapport_blocs_ecrire`, `tr_rapport_cfg_ecrire`, `tr_tronc_pour_client`, `tr_tronc_adopter` (Task 8), `donnees`
  (Task 7).
- Produces :
  - « Adapter un agent » (spec des assistants 5.4), au dirigeant, cinq écrans : 1 ce qu'il surveille (ses fonctions, du
    tronc et à lui, une ligne chacune avec un interrupteur ; « nouvelle version » en une mention sobre, qui ouvre la
    comparaison et « Adopter » ; « + une fonction ») ; 2 ce qui compte le plus (le poids des fonctions qui en ont un) ;
    3 son rapport (ses sections, dans l'ordre, glissées) ; 4 aperçu ; 5 enregistrer.
  - `agent {poste}` → `{fonctions: [...], poids: {...}, rapport: [...], tronc: [...]}` ; `agent_apercu {poste, brouillon}`
    → `{fonctions: [{id, jugement, magasins, envoyes_si_actif: [destinataire, …], sans_adresse: [nom, …]}], rapport: <les
    blocs de données du rapport>}` (une personne sans adresse ni numéro est dite ; l'activation reste possible) : calculé avec les vraies données, rien n'est envoyé, aucun appel à Claude (le rapport rédigé ne se
    régénère pas dans l'aperçu ; « Lancer le rapport » reste dans la page du poste) ; `agent_enregistrer {poste,
    fonctions: [{id | tronc_unite, actif}], poids, rapport}` en une transaction (fige le tronc par `tr_tronc_figer`).
  - « Une fonction » (spec des assistants 5.5), un écran par question : quand ; ce qu'il lit (une ou deux données nommées,
    ou une route de la bibliothèque ; tout le client ou par magasin ; une donnée non reliée se relie ici) ; la condition
    (dont la part) ; l'action (le mail seulement avec un compte mail) ; les destinataires ; le message avec ses champs
    insérables ; le résumé, puis « Enregistrer » (op `controle`).
  - Dans la console, « Tronc commun » : les mêmes écrans sur le tronc (`tronc_ecrire`) ; l'aperçu (`tronc_apercu {metier,
    unite, client_id?}`) avec les valeurs d'exemple des données nommées, ou sur un client par un accès support ouvert
    (lecture seule, journalisé).
  - Les onglets de la page du poste restent pour le réglage fin.
- [ ] **Step 0 : Écran** — captures de la page d'un poste d'aujourd'hui (onglets Questions, Contrôles, Rapport) ;
  maquettes des cinq écrans de « Adapter un agent », des écrans de « Une fonction » (avec l'exemple du PDG réglé), de la
  comparaison « nouvelle version », et du « Tronc commun » de la console ; accord du PDG.
- [ ] **Step 1 : Le test qui échoue** — `adapter_agent.php` :

```php
$a = $adminGet('agent', 'poste=directeur-financier', $cookiePdg);
ok('les fonctions du tronc et les siennes', in_array('fonction:alerte-b2b', array_column($a['fonctions'], 'tronc_unite'), true));
$ap = $adminPost($cookiePdg, ['op' => 'agent_apercu', 'poste' => 'directeur-financier', 'brouillon' => $avecAlerteActive]);
ok('aperçu : Halle jugée, ses destinataires dits', $ap[1]['fonctions'][0]['envoyes_si_actif'] === ['dirigeant@essai.be', 'halle@essai.be']);
ok('aperçu : une personne sans adresse est dite', $apercuSansCourrielUccle()['fonctions'][0]['sans_adresse'] === ['Franchisé Uccle']);
ok('aperçu : rien n\'est parti, aucun appel à Claude', $mails() === [] && $appelsClaude() === 0 && $journalFonctions() === []);
$adminPost($cookiePdg, ['op' => 'agent_enregistrer', 'poste' => 'directeur-financier', 'fonctions' => [['tronc_unite' => 'fonction:alerte-b2b', 'actif' => true]], 'poids' => [], 'rapport' => $sections]);
ok('enregistré : active et figée', $active('alerte-b2b') && $versionSuivie('fonction:alerte-b2b') > 0);
ok('une erreur dans un champ : rien d\'enregistré', $adminPost($cookiePdg, ['op' => 'agent_enregistrer', 'poste' => 'directeur-financier', 'rapport' => 'pas-une-liste'])[0] === 400 && $sectionsInchangees());
ok('un franchisé n\'adapte pas d\'agent', $adminGet('agent', 'poste=directeur-financier', $cookieFranchise)[0] === 403);
ok('aperçu du tronc avec les valeurs d\'exemple', $consoleGet('tronc_apercu', 'metier=directeur-financier&unite=fonction:alerte-b2b')['fonctions'][0]['jugement'] !== null);
ok('les écrans sont traduits', $textesVerifies() === 0);
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** la suite verte ; captures (fr et pl, bureau 1280 px,
  iPhone 13).
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : les assistants « Adapter un agent » et « Une fonction »"`

---

### Task 10 : L'étape connexions de « Bienvenue » et les entrées des deux pages « Que veux-tu faire ? »

**Files :**
- Modify : `trooper/public/admin/admin.js` (l'étape connexions, la page « Que veux-tu faire ? »),
  `trooper/public/console/console.js`, `trooper/src/bienvenue.php` (`reste`), `trooper/tests/bienvenue.php`,
  `trooper/lang/*.php`

**Interfaces :**
- Consumes : l'écran Connexions et ses ops (Tasks 1, 3, 5), `tr_bienvenue()` (lot 3, Task 8).
- Produces :
  - L'étape connexions de « Bienvenue » (spec des assistants 5.3, 1) devient la saisie : son système (« Ajouter une API »,
    Task 3 ; TF Buddy grisé « Arrive avec le protocole TF Buddy »), son compte SMS (`smsapi`), son compte mail (`mail`) ;
    chaque ligne « Tester » ; « Plus tard » passe à l'étape suivante.
  - `reste` dit aussi : « aucun compte mail » (les fonctions mail ne pourront pas partir) et « une donnée non reliée »
    pour chaque fonction active qui en a une.
  - « Que veux-tu faire ? » du back office gagne « Adapter un agent » et « Brancher une connexion » (au dirigeant) ; celle
    de la console gagne « Tronc commun ».
- [ ] **Step 0 : Écran** — maquette de l'étape connexions de « Bienvenue » (lot 3 : lecture seule ; lot 4 : saisie) et des
  deux pages avec leurs nouvelles entrées ; accord du PDG.
- [ ] **Step 1 : Le test qui échoue** — `bienvenue.php` (ajouts) :

```php
ok('sans compte mail : c\'est dit', in_array('Aucun compte mail', $bienvenue($cookiePdg)['reste'], true));
$enregistrerMail($compteMailEssai);
ok('avec un compte mail : plus dit', !in_array('Aucun compte mail', $bienvenue($cookiePdg)['reste'], true));
ok('une donnée non reliée est dite', in_array('Donnée non reliée : CA B2B du mois', $avecClient(2, fn() => $bienvenue($cookiePdgClient2)['reste']), true));
ok('un franchisé ne voit pas « Brancher une connexion »', !in_array('connexions', $entrees($cookieFranchise), true));
```
- [ ] **Step 2 :** il échoue. **Step 3 :** implémenter. **Step 4 :** la suite verte ; captures.
- [ ] **Step 5 : Commit** — `git commit -am "Trooper socle : Bienvenue, l'étape connexions ; les entrées des assistants"`

---

### Task 11 : Le ménage du lot 4 (restes du lot 3)

**Files :**
- Modify : `trooper/public/api/reglages.php` (op `modeles`), `trooper/src/missions.php` (le cron), `trooper/bin/plateforme.php`, `trooper/src/maison.php`, `trooper/src/sms.php`, `trooper/src/claude.php`, `trooper/lang/*.php`
- Test : les tests existants qui couvrent ces fichiers (`langues.php`, `console.php`, `secrets.php`…)

**Interfaces :**
- `reglages.php?op=modeles` (GET d'un client) lit `modele.liste` sans jamais l'écrire ; la liste se relit une fois par
  jour par le cron (le parent de `worker.php rapports`, au niveau de la plateforme) et à la main par
  `php bin/plateforme.php modeles` (aucun écran ne change).
- Les messages de `src/maison.php` qui atteignent un écran (`$forme`, `$refus`) passent par `tr_t` ; `tr_sms_erreur`
  n'a plus de tiret cadratin ; le message de `src/claude.php` montré à l'écran passe par `tr_t` (traduit en pl, en, nl).
- [ ] **Step 1 :** un test qui échoue pour chacun (GET `op=modeles` n'écrit rien ; un 400 de la maison en polonais ; aucun
  tiret cadratin dans `tr_sms_erreur`). **Step 2 :** implémenter. **Step 3 :** la suite verte, `php bin/textes.php --verifier`.
- [ ] **Step 4 : Commit** — `git commit -am "Trooper socle : le ménage du lot 4"`
