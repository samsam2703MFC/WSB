# Trooper : L'Atelier By, premier client

> **Remplacée le 04/12/2026** par
> `2026-12-04-trooper-socle-multi-clients-design.md` : le PDG a choisi un
> socle Trooper indépendant et multi-clients, parti de Troop, dans
> `WSB/trooper/`. Ce document est gardé pour l'historique ; ne pas le
> construire.

Design, 04/12/2026. Demandé par le PDG : « intégrer dans Trooper L'Atelier
comme premier client (avec les données de /trooper) qui sont dans le
consultant BO », en mettant à jour les bases « suivant données, clé API,
swagger, charte graphique, comme si Atelier By est le premier client de
Trooper ». Trois approches lui ont été présentées ; il a choisi **B**
(« b »). Ce document dit **quoi** construire et **pourquoi** ; le plan
d'exécution viendra après son approbation.

Deux dépôts sont touchés : **WSB** (la plateforme Trooper : `generique/`,
tables `wsm_ai_*`) et **consultant_BO** (Troop, l'assistant vocal du PDG :
`trooper/`, tables `ai_tro_*`).

## 1. Intention

Troop, dans consultant_BO, sait déjà beaucoup de L'Atelier By : ses magasins
(par l'API TF Buddy), sa charte de visuels, les fiches et le savoir-faire de
ses douze postes, la mémoire du PDG, ses contrôles automatiques. La
plateforme Trooper, elle, vend des agents à des entreprises, mais n'a encore
aucun vrai client.

Le PDG veut que L'Atelier By devienne ce premier client : un espace Trooper
réel, rempli de ses vraies données, branché en direct sur son ERP (TF Buddy)
par son Swagger et ses accès, avec sa charte graphique. Pas une démo.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**

1. Un espace Trooper « L'Atelier By », abonné, propriétaire de la marque
   L'Atelier By (le franchiseur).
2. Rempli avec ce que Troop sait : marque, magasins, charte (couleurs,
   polices, logos, illustrations, modèles), un poste par métier, les fiches
   et savoir-faire validés, la mémoire triée, le propriétaire.
3. Branché **en direct** sur l'API TF Buddy : chaque agent lit ce qui le
   concerne, au moment de la tâche.
4. **Rejouable** : relancer l'import met à jour ce qui a changé, sans doublon
   et sans écraser ce que le client a saisi lui-même dans Trooper.
5. Deux évolutions **génériques** de Trooper, utiles à tout client branché
   sur une API à connexion (TF Buddy en premier) :
   - une authentification « identifiants + jeton renouvelé » ;
   - l'import d'un gros Swagger, avec des opérations choisies **par agent**.

**Non-objectifs (cette livraison)**

- Troop ne change pas : conversations, questions, missions, règles du
  caractère, voix, écrans restent dans consultant_BO et ne sont pas repris.
- Pas de copie des ventes, produits ou recettes de TF Buddy dans Trooper :
  les agents les lisent par l'API (règle « tout par l'API TF Buddy »).
- Pas d'espaces pour les franchisés : ils viendront ensuite, chacun le sien,
  rattaché à la marque par invitation (le modèle déjà livré).
- Pas le « rangement générique » (étape 2 du design du 03/12/2026,
  `2026-12-03-trooper-donnees-marque-magasin-design.md`). Ce projet réalise
  une partie de son étape 5 (« l'import TF Buddy ») : marque, magasins,
  supports de la charte ; les ventes et produits restent en lecture directe.
- Pas d'autre connexion que TF Buddy (cockpit, Marketing, ElevenLabs,
  SMSAPI : plus tard).
- Pas de synchronisation automatique : l'import se relance à la main.
- Pas les contrôles automatiques de Troop : ils lisent tous le cockpit ou le
  module Social (`/taches/classement`, `/controles/qualite`,
  `/exploitation/jour`…), que Trooper n'aura pas. Ils viendront avec une
  connexion au cockpit.
- Pas d'invitation envoyée par l'import : les consultants sont listés « à
  inviter », le PDG les invite depuis la page Équipe quand il le veut.

**Anti-objectifs (ce qui serait un échec même si « ça marche »)**

- Un secret (mot de passe TF Buddy, jeton, clé) qui passe par git, par le
  paquet d'import, par un journal ou par une conversation.
- Une donnée de L'Atelier By écrite en dur dans le code de Trooper.
  L'Atelier By n'est qu'un **paquet** ; l'import et la connexion TF Buddy
  doivent servir tel quel au prochain réseau.
- Un agent qui écrit dans TF Buddy sans validation humaine. Trooper le
  garantit déjà (une écriture devient une action « à valider ») ; rien ici
  ne l'affaiblit.
- Troop cassé, ralenti, ou rendu dépendant de Trooper.
- Des données personnelles des clients de TF Buddy montrées au modèle
  (`/shops/{id}/clients` renvoie `password_hash` et `iban`).

## 3. Contraintes (constatées le 04/12/2026)

- **Deux serveurs, deux bases.** Troop tourne sur le serveur du cockpit
  (`/trooper/`, MariaDB, clés en clair dans `erp_cles`, lues par `erpCle()`).
  Trooper tourne sur le serveur wsm (boutique `trooper-agents`), clés
  chiffrées (libsodium, clé hors base). La fiche de la boutique n'a pas
  encore de domaine (`boutique.json` : « xxxx »).
- **consultant_BO** : Troop n'écrit que ses tables `ai_tro_*` ; TF Buddy se
  lit par `ErpApi`, jamais en SQL ; le design system des visuels vient de
  `ds-catalogue.js` du module Social (`tr_ds()`), ses polices de
  `trooper/visuel/polices`, ses modèles de `trooper/visuel/modeles`.
- **TF Buddy n'a pas de clé API.** Connexion par rôle
  (`/api/v1/{admin|consultant|owner|devices|material-suppliers}/auth/login`,
  corps `{phone, password}`) → `access_token` (JWT, `expires_in` 1800 s) et
  `refresh_token` (tourné à chaque `…/auth/refresh`). Codes 403 (compte
  désactivé ou sans le rôle) et 409 (plusieurs appartenances).
- **Le Swagger TF Buddy** (`https://atelierby.tfbuddy.com/api/documentation/api.php`) :
  OpenAPI 3.0.0, 1,9 Mo, 933 chemins, 1 240 opérations dont 600 en lecture,
  `servers` = `/` (le préfixe `/api/v1` est dans les chemins), 763
  opérations sans tag, beaucoup sans contrat de réponse.
- **Les limites actuelles de Trooper** (`agenci_api.php`) : 300 opérations
  lues au plus (le reste est coupé dans l'ordre du fichier), document de
  2 Mo au plus, **40 outils par tâche** pris dans l'ordre des opérations
  actives, les mêmes pour tous les agents qui ont droit à l'API, 8 allers-retours.
  Types d'authentification : bearer, en-tête, paramètre, basic, aucune.
- **Les membres Trooper** sont identifiés par leur e-mail (puis leur
  portable) ; les personnes de Troop (`ai_tro_personnes`) n'ont qu'un nom, un
  téléphone et un profil (pdg, consultant, franchisé).
- **Règles des écrans WSB** : quatre langues (fr, pl, en, nl, le français
  sert de clé), pas de tiret cadratin, captures bureau 1280 px et iPhone 13.

## 4. Approches envisagées

| | Approche | Pour | Contre |
|---|---|---|---|
| A | Par l'interface, comme un client qui s'inscrit (essai, import PDF de la charte, saisie des magasins et des API) | Éprouve le vrai parcours | La mémoire et les fiches de Troop ne passent pas ; bute sur l'authentification TF Buddy et la taille du Swagger |
| **B** | **Un paquet exporté par consultant_BO, importé par Trooper, plus deux évolutions génériques de Trooper** | Reprend vraiment les données ; rejouable ; les évolutions servent au prochain réseau | Un format d'échange et un import à maintenir |
| C | Fusion : Troop devient le moteur de la plateforme | Un seul produit à terme | Des semaines ; Troop est câblé au cockpit (sessions ERP, appels locaux, écritures Formation) : risque sur l'outil quotidien du PDG |

**Choisi par le PDG : B.**

## 5. Ce qui est décidé

### 5.1 Le paquet : le contrat entre les deux dépôts

Un fichier zip : `paquet.json` et un dossier `fichiers/`. Il ne contient
**aucun secret**. Il porte un numéro de format (`format: 1`) ; Trooper refuse
un format qu'il ne connaît pas.

`paquet.json` contient :

- `source` : le système (`tfbuddy`), l'adresse du réseau
  (`https://atelierby.tfbuddy.com`), la date de l'export ;
- `entreprise` : nom, activité, objectifs, site, langue (`fr`), fuseau
  (`Europe/Brussels`) ;
- `marque` : nom et code externe (`tfbuddy:atelierby`) ;
- `magasins` : ceux que rend `GET /api/v1/shops` (nom, adresse, code postal,
  ville, pays, horaires si présents, id TF Buddy comme code externe, ouvert ou
  fermé) ;
- `charte` : couleurs, typographies (et leurs fichiers), logos, illustrations,
  modèles (voir 5.6) ;
- `postes` : pour chaque métier, son code dans le catalogue Trooper, sa fiche
  validée et son savoir-faire (voir 5.5) ;
- `connaissances` : les notes de mémoire retenues (voir 5.5) ;
- `reglages_postes` : les réglages d'agent que Troop connaît déjà (magasins,
  par exemple), pour pré-remplir la mise en route (voir 5.5) ;
- `personnes` : nom et profil des consultants (pour la liste « à inviter »
  du rapport ; pas de portable) ;
- `api` : la connexion TF Buddy **sans identifiants** (adresse du Swagger,
  URL de base, route de connexion, sélection d'opérations par agent, voir 5.4).

### 5.2 L'export (consultant_BO)

- Un script `trooper/bin/exporter_client.php` (ligne de commande) et un
  bouton « Exporter pour Trooper » dans le back office de Troop, réservé au
  PDG, qui télécharge le zip.
- **Lecture seule** : il n'écrit aucune table. Il lit TF Buddy par `ErpApi`,
  le design system par `tr_ds()`, les fiches par `tr_fiche()` et
  `tr_competences()`, la mémoire, les contrôles et les personnes dans les
  tables `ai_tro_*`.
- Le zip contient des noms et des notes internes : il n'est jamais rangé sur
  le serveur du cockpit (fabriqué à la demande, envoyé, effacé).

### 5.3 L'import (WSB)

- Dans la console, fiche « Firmy klientów » : « Importuj klienta (paquet
  Trooper) » (super administrateur), avec l'e-mail et le portable du
  propriétaire saisis dans le formulaire. Aussi en ligne de commande :
  `php migrate.php --import-client <paquet.zip> --email <adresse>`.
- **L'espace** : retrouvé par le code externe de sa marque, sinon créé
  (`wsm_ai_firma_creer`), état `abonne`, `budget_global` = le plafond
  mensuel (5.8).
- **La marque** : origine `console`, code externe du paquet, propriétaire =
  l'espace (`wsm_ai_marque_proprietaire_definir`).
- **Les magasins** : par code externe (`wsm_ai_magasin_console`) ; un
  magasin fermé dans TF Buddy est importé avec la mention, pas effacé.
- **La charte et les médias** : portée marque. Les fonctions console
  existantes (`wsm_ai_charte_console`, `wsm_ai_media_console_ajouter`)
  refusent d'écrire une fois que la marque a un propriétaire, ce que l'import
  fait dès la première fois. L'import a donc son propre chemin d'écriture,
  qui ne lève cette règle que pour **ce qu'il possède** : dans la charte, les
  seuls champs `couleurs_json` et `typos_json` (ton, mots à éviter, hashtags
  et exemples sont au client et l'import n'y écrit jamais) ; dans la
  médiathèque, les médias qu'il a déposés. Un média déjà importé (même
  empreinte du fichier) n'est pas doublé.
- **Les postes** : `wsm_ai_poste_assurer`, origine `abonnement`, valides
  12 mois, crédits du catalogue.
- **Rejouable** : chaque ligne importée garde sa référence externe et
  l'empreinte de ce qu'elle a écrit, **champ par champ**. Une relance met à
  jour un champ seulement s'il vaut encore ce que l'import y avait mis ; un
  champ changé par le client dans Trooper n'est plus touché (le rapport le
  dit). Un champ vide du paquet ne vide jamais un champ rempli.
- **Ce qui a disparu de la source**, à la relance :
  - une connaissance importée dont la note a été archivée ou supprimée dans
    Troop est **retirée** (une décision dépassée ne doit pas guider un
    agent), si le client ne l'a pas modifiée ; sinon elle est signalée ;
  - un magasin absent de `/shops` est gardé et signalé (des tâches peuvent
    le citer) ;
  - un média ou un poste disparu du paquet est gardé et signalé.
- Un **rapport d'import** : créés, mis à jour, ignorés (et pourquoi), à
  inviter.

### 5.4 Les deux évolutions de Trooper

**a. Authentification « identifiants + jeton renouvelé »** (nouveau type,
dans la page Connexions et `WSM_AI_API_AUTH`) :

- le client saisit l'identifiant et le mot de passe ; la route de connexion,
  les noms des champs, le chemin du jeton et de sa durée sont réglables, et
  pré-remplis par un modèle « TF Buddy » (choix du rôle : admin, consultant,
  propriétaire) ;
- identifiants et jeton sont **chiffrés** comme les jetons d'aujourd'hui,
  jamais renvoyés au navigateur ; le jeton est gardé jusqu'à sa fin ;
- jeton expiré ou réponse 401 : **une** nouvelle connexion, puis l'appel
  repart une fois. Pas de `refresh_token` dans cette livraison (il tourne à
  chaque usage et deux tâches simultanées se le voleraient) ; une connexion
  au plus toutes les 30 minutes par API en régime normal ;
- la connexion passe par le même transport protégé (HTTPS, adresse épinglée,
  adresses privées refusées) ; le journal ne garde ni identifiant ni jeton ;
- « Tester » fait la connexion puis l'opération de test, et dit lequel des
  deux a échoué (403 et 409 de TF Buddy expliqués).

**b. Gros Swagger, opérations par agent** :

- lecture jusqu'à 2 000 opérations et 4 Mo pour le document du Swagger
  seulement (la limite des réponses reste 2 Mo) ; le plafond de 300 porte sur
  les opérations **retenues** ;
- les opérations sont rangées par **familles** : le tag s'il existe, sinon le
  premier segment du chemin après `/api/v1` (`shops`, `products`,
  `recipes`…) ; on coche des familles, puis des opérations ;
- **par agent** : pour chaque agent qui a droit à l'API, sa propre liste
  (40 au plus). Les outils d'une tâche viennent de la liste de son agent ;
  une API sans liste par agent garde le comportement d'aujourd'hui ;
- jamais actives par défaut : connexion et comptes (`auth`, `admin`
  accounts, `employee authentication`), `webhooks`, `internal`, les
  opérations qui rendent des données personnelles de clients
  (`/shops/{id}/clients`…) et celles qui rendent les fiches des salariés
  (`employees`, `Employee evaluations`, `Employee schedule`, `Franchisee
  employee`) : le masquage de Trooper cache les e-mails, téléphones et IBAN,
  pas les noms, adresses, dates de naissance ni salaires ;
- si la connexion rend 409 (plusieurs appartenances), le réglage de
  connexion accepte un champ de plus dans le corps (l'appartenance choisie).

### 5.5 Postes, connaissances, automatisations, personnes

**Correspondance des postes** (Troop → catalogue Trooper) :

| Troop | Trooper |
|---|---|
| assistant-direction, directeur-financier, acheteur, specialiste-marketing, community-manager, recruteur, formateur, animateur-reseau, controle-qualite, responsable-production | même code |
| specialiste-vente | vente-planogramme |
| assistant-technique | non importé (son métier, l'analyse de photos des tâches, est propre à Troop et au cockpit) |
| (aucun) | commercial, support-client : pas activés |

- **Fiche et savoir-faire** : une connaissance par poste, rattachée à
  l'agent (`tr_fiche_texte` du poste, sans la partie réservée au PDG, et son
  tableau de savoir-faire), en données masquées.
- **Mémoire** : les notes non archivées des genres `fait`, `decision`,
  `procedure`, `savoir_faire` deviennent des connaissances communes
  (masquées) ; `idee`, `personne` et `risque` restent dans Troop. Le dossier
  du repreneur n'est pas repris.
- **Mise en route des agents** : ils arrivent « à configurer », comme chez
  tout client. L'import pré-remplit les réglages que Troop connaît déjà (les
  magasins, par exemple) ; le PDG complète le reste (signature et ton de
  l'assistant de direction, responsables, horaires d'atelier…), lance la
  tâche de test et active chaque agent. Le contrôle d'activation de Trooper
  n'est pas contourné.
- **Personnes** : le PDG = le propriétaire (e-mail et portable du formulaire
  d'import). Les consultants sont listés « à inviter » dans le rapport,
  sans e-mail ni invitation automatique. Les franchisés ne sont pas importés
  comme membres (5.8).

**Opérations TF Buddy par agent** (familles proposées ; la liste exacte est
arrêtée au lot 3 après des lectures réelles avec le compte choisi) :

| Agent | Familles |
|---|---|
| assistant-direction | `shops`, statistiques de ventes (KPI), `tasks`, `cases` |
| directeur-financier | statistiques de ventes, `invoices`, redevances (lecture) |
| acheteur | `material-suppliers`, `materials`, `demands`, `invoices` |
| vente-planogramme | ventes par groupe de catégories, produits disponibles, `product-categories`, `Sales dayparts` |
| specialiste-marketing, community-manager | produits disponibles, `product-categories`, offres et promotions (lecture), `shops` |
| recruteur | `position-levels`, `career-stages`, `competencies` (les structures, pas les fiches des salariés) |
| formateur | cours (`Course *`), `operational-procedures`, `operational-framework` |
| animateur-reseau | `shops`, KPI, `Shop metric targets`, `tasks`, `franchise` |
| controle-qualite | `tasks`, `cases`, `operational-procedures` |
| responsable-production | `recipes`, `products`, `product-availability-periods`, `demands` |

### 5.6 La charte

- **Couleurs** (`couleurs_json`) : les fonds du design system (Crème
  `#F5EFE4`, Abricot `#F2C9A0`, Ruby `#8D1D2C`, Noir `#232220`, Pop-Up
  `#78554B`, Ambre foncé `#6B4420`) et le trait Blanc, avec leur ton
  (clair, foncé).
- **Typographies** (`typos_json`) et leurs fichiers en médias
  « typographie » : GC Vank (titres, en capitales), Gotham Medium (accroches,
  capitales, interlettrage 0,06 em), Gotham Light (texte), Playwrite DE VA
  Light (manuscrit, une touche). Les fichiers sont ceux de
  `trooper/visuel/polices`, déposés dans la médiathèque privée de la marque.
- **Logos** foncé et clair, **illustrations** (`DS_ILLUS` : titre, famille,
  saison) et les trois **modèles** de visuels (annonce 4:5, annonce A4,
  produit 4:5) en médias de la marque.
- **Ton, mots à éviter, hashtags, exemples** : Troop n'en a pas de source
  fiable (son ton à lui, « Iago », n'est pas celui de la marque). Laissés
  vides par l'import ; remplis ensuite par l'import PDF de la charte de
  Trooper ou à la main.

### 5.7 Sécurité

- Les identifiants TF Buddy sont saisis **dans Trooper** (page Connexions),
  jamais dans le paquet, jamais dans consultant_BO.
- Le paquet n'est gardé ni par l'export ni par l'import (seules les lignes
  importées restent) ; les deux côtés journalisent l'opération sans son
  contenu.
- Les réponses de TF Buddy passent par le masquage de Trooper (`masquer`
  coché par défaut).

### 5.8 Choix par défaut (proposés au PDG, à corriger)

1. Troop reste dans consultant_BO, sans changement.
2. L'espace L'Atelier By est celui du **franchiseur** (le PDG et les
   consultants). Chaque franchisé aura ensuite son espace, rattaché à la
   marque par invitation.
3. Mémoire : faits, décisions, procédures, savoir-faire ; pas les idées, ni
   les fiches de personnes, ni les risques.
4. TF Buddy : un **compte réservé à Trooper**, à demander à TF Buddy, plutôt
   que le compte admin du cockpit.
5. Facturation : espace interne, sans paiement ; postes valides 12 mois ;
   plafond `budget_global` de **5 000 crédits par mois** (100 USD de coût IA
   à 0,02 USD le crédit), modifiable dans la console.

### 5.9 Vérification

- **Avant de coder les écrans** (Connexions, import dans la console) :
  capture de l'état actuel et maquette de l'état proposé, validées par le PDG.
- Tests de bout en bout sur SQLite, avec un **faux TF Buddy** (connexion,
  jeton expiré, 401, 403, 409) : import du paquet deux fois (aucun doublon),
  relance après une modification du client (rien d'écrasé), paquet sans
  secret, outils d'une tâche = la liste de son agent.
- Côté consultant_BO : test de l'export sur les faux serveurs de Troop
  (`faux_erp.php`, `ds-catalogue.js`), contrôle qu'aucune table n'est écrite.
- Captures des écrans changés en quatre langues, bureau et iPhone 13.
- En production : connexion TF Buddy testée depuis Connexions, une tâche de
  test par agent, puis `audit-ui` et `audit-flux` sur cette base remplie.

## 6. Découpage en lots

Chaque lot est livré seul (tests, quatre langues, captures, PR, accord du
PDG avant la mise en ligne) :

1. **Authentification « identifiants + jeton renouvelé »** (WSB).
2. **Gros Swagger et opérations par agent** (WSB).
3. **L'export** (consultant_BO) et le format du paquet, avec la liste
   exacte des opérations par agent, vérifiée par des lectures réelles.
4. **L'import** (WSB) : console et ligne de commande, rapport.
5. **La mise en ligne** : la boutique `trooper-agents` installée sur son
   domaine, import du paquet, identifiants saisis, tests en production.

## 7. Questions ouvertes

1. Le compte TF Buddy de Trooper (rôle et titulaire) : il décide des routes
   qui répondent (`/consultant/*` refuse un jeton admin) et donc des listes
   du lot 3, qui doivent être vérifiées avec ce compte-là. S'il est partagé
   avec le cockpit, vérifier qu'une connexion de Trooper ne ferme pas celle
   du cockpit.
2. Les agents peuvent-ils proposer des écritures dans TF Buddy (après
   validation humaine), ou seulement lire dans cette livraison ?
3. Le domaine (ou l'adresse) où la plateforme Trooper doit tourner, et si
   elle est déjà installée.

## 8. Laissé au constructeur

- Les noms exacts des colonnes ajoutées (`wsm_ai_apis` : configuration de
  connexion, jeton en cache, listes par agent) et la façon de garder les
  références externes (colonnes ou table de correspondance).
- Le format exact de `paquet.json` au-delà de ce qui est listé en 5.1.
- La liste précise des opérations par agent (lot 3), dans les familles de 5.5.
- Les textes des écrans et des messages, dans les quatre langues.
