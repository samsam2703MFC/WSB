# Trooper socle, lot 4 : les connexions — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** chaque client branche ses systèmes : les applications du groupe, GitHub, son compte SMSAPI, et toute autre API
saisie à la main (Swagger, clé, opérations permises) ; les outils de Troop suivent ses connexions ; une version 0 neutre
des postes sert aux nouveaux clients ; TF Buddy a sa place, réservée au protocole.

**Architecture :** `ai_tro_connexions` (lot 1, client au lot 2) accueille tous les types. Chaque outil déclare la
connexion dont il a besoin (`TR_OUTILS_CONNEXION`) : sans elle, l'outil n'est ni proposé à Claude ni exécutable, et la
fonction qui ne garde aucun outil disparaît des écrans. Une connexion « à la main » (logique reprise de WSB
`agenci_api.php`, recopiée) lit le Swagger, garde les opérations choisies, chiffre la clé, protège le transport (adresses
privées refusées) ; elle devient une **fonction** `api:<id>` que le dirigeant donne par profil ou par personne ; une
écriture est une action à confirmer à l'écran par la personne qui l'a demandée. Le registre `ai_tro_api` de Troop
(API vues dans les dépôts) devient la liste des suggestions à brancher.

**Tech Stack :** celui des lots précédents ; un faux serveur d'API avec son `openapi.json` pour les tests.

**Spec :** `docs/superpowers/specs/2026-12-04-trooper-socle-multi-clients-design.md` (sections 5.1 postes, 5.4, 5.5, 5.6
SMS métier, 6 lot 4).

## Global Constraints

- Tout ce que disent les lots 1 à 3.
- Une API saisie à la main : Swagger / OpenAPI 3 ou 2 (JSON ou YAML) de 2 Mo au plus, 300 opérations lues au plus, 40
  opérations permises au plus par connexion ; réponses de 15 000 caractères au plus (`TR_SORTIE_MAX`) ; délai 25 s.
- Transport des API à la main : HTTPS seulement ; adresses résolues vérifiées (pas de boucle locale, de réseau privé, de
  lien local, de métadonnées de nuage), connexion faite à l'adresse vérifiée (pas de seconde résolution), pas de
  redirection suivie. En test seulement : `TROOPER_API_HOTES_TEST=127.0.0.1` admet le faux serveur.
- Une écriture (POST, PUT, PATCH, DELETE) n'est jamais faite par Claude seul : elle devient une action `api` en attente,
  faite au clic « Confirmer » de la personne qui a posé la question.
- Avant de changer un écran (Connexions, matrice des fonctions) : capture, maquette, accord du PDG ; captures livrées en
  quatre langues sur bureau 1280 px et iPhone 13.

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
```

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
