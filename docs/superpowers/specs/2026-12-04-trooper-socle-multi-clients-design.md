# Trooper : le socle indépendant et multi-clients

Design, 04/12/2026. Remplace `2026-12-04-trooper-atelier-by-premier-client-design.md`
(import dans les tables `wsm_ai_*`), écrit avant les décisions ci-dessous. Ce
document dit **quoi** construire et **pourquoi** ; le plan d'exécution viendra
après son approbation.

## 1. Intention

Les mots du PDG, dans l'ordre de la conversation :

- « intégrer dans Trooper L'Atelier comme premier client, avec les données de
  /trooper qui sont dans le consultant BO » ;
- « il faut faire un nouveau socle indépendant car Trooper doit être pour
  plusieurs clients » ; point de départ choisi : **Troop**, rendu
  multi-clients (« B. Partir de Troop et le rendre multi-clients ») ;
- le socle vit « dans wsb / trooper » ;
- « TF Buddy est la société sœur de Trooper (ERP) » ; « TF Buddy et Atelier
  sur le même client » ;
- « les clients peuvent ou ne peuvent pas utiliser TF Buddy » ; « si TF Buddy,
  le protocole est le même ; si autre, il doit le rentrer à la main ».

Aujourd'hui, Troop (`trooper/` de consultant_BO) est l'assistant d'une seule
entreprise, câblé au cockpit de L'Atelier By. Le PDG veut en faire un produit
pour plusieurs clients : chaque client a son Trooper (sa voix, sa mémoire, ses
postes, ses missions), branché sur ses propres données. Le premier client
regroupe L'Atelier By et TF Buddy ; il passe sur le socle avec tout ce que Troop
sait déjà.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**

1. Un socle Trooper dans le dépôt WSB, dossier `trooper/` à la racine,
   **indépendant** de consultant_BO, du cockpit et du code des webshops
   (`generique/`) : son code, sa base, sa mise en ligne.
2. **Multi-clients** : chaque donnée appartient à un client ; un client ne voit
   jamais rien d'un autre.
3. Tout ce que Troop fait aujourd'hui marche pour chaque client : voix,
   questions, mémoire, missions et sous-agents, postes (fiches, humeurs,
   formation continue, rapports, contrôles), graphiques, visuels, SMS,
   caractère, back office.
4. Les données d'un client arrivent par **ses connexions** : TF Buddy par le
   protocole (le même pour tous les clients sur TF Buddy), tout autre système
   saisi à la main, et les applications du groupe (cockpit, Marketing, Social,
   site, GitHub) quand le client en a.
5. **Le client n°1** (L'Atelier By et TF Buddy) passe sur le socle avec toutes
   les données actuelles de Troop, sans perte pour le PDG ; ensuite le Troop
   de consultant_BO s'arrête.
6. Une **console de l'exploitant** Trooper : créer un client, ses sociétés, son
   dirigeant, son budget ; voir sa consommation ; suspendre ; accès support.
7. **Quatre langues pour les écrans** : français, polonais, anglais,
   néerlandais, pour les écrans de l'application, de la console et les SMS
   (le texte français sert de clé, comme dans WSB). Chaque personne choisit
   sa langue ; le client a une langue par défaut.
8. **Un thème par client** : couleurs, polices, logo, nom et icône de
   l'application installée. L'Atelier By garde exactement son apparence
   d'aujourd'hui.

**Non-objectifs (ce projet)**

- **Le protocole TF Buddy ↔ Trooper** : un projet à part. Le socle lui
  réserve sa place (un type de connexion), sans l'échange lui-même. **Le
  passage du client n°1 l'attend** (choix du PDG, 04/12) : sans lui, les
  franchisés et les consultants perdraient leurs KPI et leurs commandes
  dans Trooper, et le PDG la Médiathèque. Jusque-là, le Troop actuel
  continue de servir.
- La plateforme Trooper de WSB (vitrine, espace client `generique/trooper/`,
  module `agenci`) ne change pas ; son avenir à côté du socle se décidera
  plus tard.
- Pas de nouvelle fonction pour les agents.
- Pas de paiement : un budget par client, réglé par l'exploitant, et la
  consommation mesurée (comme Troop le fait déjà par personne).
- Pas de traduction de la voix ni des agents : Troop parle et écoute en
  français, son caractère et ses postes restent en français (« \* 4 » = les
  quatre langues pour les écrans, précisé par le PDG le 04/12).

**Anti-objectifs (ce qui serait un échec même si « ça marche »)**

- Une donnée d'un client vue par un autre : réponse, mémoire, fichier, cache,
  journal, sous-agent, recherche.
- L'Atelier By écrit en dur dans le code du socle : noms, magasins, numéros,
  polices, adresses du cockpit, mots de la dictée, dépôts GitHub. Tout cela
  devient donnée ou réglage du client n°1.
- Un socle qui ne marche qu'avec TF Buddy, ou qu'avec le cockpit.
- Une coupure pour le PDG : mémoire, questions, réglages, voix ou postes
  perdus au passage.
- Une clé en clair, ou une clé d'un client utilisable par un autre.

## 3. Contraintes (constatées le 04/12/2026)

- **Troop** : environ 8 000 lignes PHP, MariaDB en production, SQLite pour les
  tests, 17 tables `ai_tro_*` créées par `src/schema.php`, réglages globaux
  (`ai_tro_reglages`), sous-agents dans leurs propres processus
  (`bin/worker.php`), fichiers dans un dossier de données (photos,
  instantanés des dépôts, journaux), rendu des visuels par `rsvg-convert` et
  les polices de la marque, services Anthropic, ElevenLabs, SMSAPI, GitHub.
- **Troop sait déjà vivre hors du cockpit** : `tr_cockpit()` distingue le
  cockpit et la « maison WSB » (`PROJET_CONFIG`, base à lui). Sa première
  version venait de `projets/trooper/` de WSB.
- **Ce qui l'attache au cockpit et à L'Atelier By** : 29 branches
  `tr_cockpit()` ; les clés lues par `erpCle()` ; le cookie du siège signé
  avec un secret du cockpit ; la connexion des personnes par leurs
  identifiants de l'ERP TF Buddy (`tr_connecter_erp`, rôles admin, consultant,
  propriétaire) ; les outils qui appellent le cockpit en local
  (`cockpit_lire`, rapports, Formation, photos des tâches) ; le jeton de
  service du Marketing lu dans un fichier ; et des constantes propres à la
  maison (`TR_DS_POLICES`, `TR_VISUEL_SITES`, `TR_ECOUTE_MOTS`,
  `TR_ECOUTE_SOURCES`, `TR_DEPOTS_CONNUS`, `TR_CARACTERE_AJOUTS`,
  `TR_CONTROLES_GRAINE`, les numéros des PDG).
- **Le cockpit n'accepte pas d'appel de service de l'extérieur** : Troop
  l'appelle en `127.0.0.1` avec le cookie du siège. Un socle sur un autre
  serveur demande un changement côté consultant_BO (5.4).
- **Règle de consultant_BO** : les données de TF Buddy se lisent par son API,
  jamais en SQL.
- **WSB** : le dépôt est **public** (`serveur/README.md`). Le PDG accepte que
  le code du socle y soit visible (04/12) : consignes aux agents, caractère
  et postes par défaut, robot. Les données des clients (règles du PDG,
  fiches validées, clés) sont en base, jamais dans git. Un projet `wsm`
  ne sert que `projets/<nom>/site/`, dans le conteneur des boutiques
  (`wsb-web`), qui n'a ni `rsvg-convert` ni de quoi lancer le cron et les
  sous-agents de Troop, et renvoie `/<nom>/admin` vers la porte de WSB. Les
  écrans suivent les règles du dépôt (pas de tiret cadratin, captures bureau
  1280 px et iPhone 13).
- **Ce que Troop lit de TF Buddy sans passer par le cockpit** : les KPI et
  les commandes des franchisés et consultants (`erp_mes_magasins`, avec le
  jeton ERP de la personne, obtenu à sa connexion) et la Médiathèque
  (`mediatheque_erp`, avec le jeton admin du cockpit lu dans
  `ceo_app_setting`). Avec la connexion par SMS, ces jetons n'existent plus.
- **Le module Marketing** (dépôt `marketing`, séparé) est appelé en local
  avec un fichier de jeton et le jeton de service du groupe ; le design system
  des visuels et le module Social en dépendent.

## 4. Approches envisagées

| | Point de départ | Pour | Contre |
|---|---|---|---|
| A | La plateforme Trooper de WSB, sortie dans son dossier | Déjà multi-clients, sécurité, crédits, langues | Agents moins avancés ; tout Troop à porter dessus |
| **B** | **Troop, rendu multi-clients** | Les meilleurs agents, déjà en service chez le PDG | Chaque table, réglage et outil à ranger par client |
| C | De zéro | Le plus propre sur le papier | Le plus long ; on refait ce qui marche |

**Choisi par le PDG : B**, dans WSB, dossier `trooper/`.

## 5. Ce qui est décidé

### 5.1 Qui est qui

- **Le client** : l'unité d'isolement (un abonné de Trooper).
- **Ses sociétés** (une ou plusieurs) : client n°1 = L'Atelier By (le réseau de
  franchise) et TF Buddy (l'ERP). Une société peut avoir des magasins.
- **Ses personnes** : un téléphone, un profil (dirigeant, consultant,
  franchisé, comme aujourd'hui « PDG, consultant, franchisé »), ses sociétés
  et magasins, ses fonctions en plus ou en moins, son budget. Un même numéro
  peut appartenir à plusieurs clients et choisit à la connexion.
- **Ses postes** : le catalogue des 12 métiers reste commun ; fiches
  validées, leçons, savoir-faire, contrôles, humeurs et activation sont
  propres à chaque client. La version 0 d'aujourd'hui est écrite pour un
  réseau de franchise sur le cockpit (environ 200 routes du cockpit citées) :
  elle devient la version validée du client n°1. Le socle reçoit une version 0
  neutre, chaque partie liée à une connexion, rédigée au lot 4 et validée par
  le PDG. Les nouveaux clients partent d'elle. Cible : les réseaux de
  franchise d'abord (profils dirigeant, consultant, franchisé, magasins).
- **Son caractère** : les règles de Troop, propres à chaque client, partant
  d'un modèle commun.
- **L'exploitant** : l'équipe Trooper, dans sa console (5.6).

### 5.2 L'isolement

- Chaque table du socle porte le client ; chaque lecture et chaque écriture
  passent par le client de la session (un seul point d'accès dans le code, pas
  de requête qui l'oublie).
- Réglages par client ; fichiers rangés par client ; caches, journaux et
  sous-agents portent leur client.
- Un sous-agent ne reçoit que le client de sa mission.
- Des tests le prouvent : deux clients, les mêmes questions, aucune fuite.

### 5.3 La connexion des personnes

- Par **téléphone et code SMS** (6 chiffres, 5 minutes), envoyé par le
  compte SMSAPI de Trooper. Plus d'identifiants de l'ERP dans le socle.
- La logique et les limites reprennent celles déjà éprouvées dans WSB
  (`agenci_sms.php` : code haché, essais limités, réponse identique pour un
  numéro inconnu), recopiées dans le socle, sans dépendance à `generique/`.
- « Se connecter avec TF Buddy » viendra avec le protocole, pour les clients
  sur TF Buddy.

### 5.4 Les connexions d'un client

Chaque outil de Troop déclare la connexion dont il a besoin. Un client qui n'a
pas cette connexion ne voit pas l'outil, et ses postes ne le citent pas.

- **TF Buddy (protocole)** : le même pour tous les clients sur TF Buddy.
  Réservé dans ce projet, construit au projet suivant.
- **Saisie à la main** : pour tout autre système. Le client donne l'adresse
  du Swagger ou de l'OpenAPI, l'URL de base, l'authentification et la clé ;
  il choisit les opérations permises. Chaque connexion devient une
  **fonction** que le dirigeant donne par profil ou par personne, comme les
  fonctions de Troop aujourd'hui ; le poste reste une façon de parler, pas un
  droit. Lecture tout de suite ; une écriture est confirmée à l'écran par la
  personne qui l'a demandée. La logique reprend celle de WSB
  (`agenci_api.php` : lecture du Swagger, clé chiffrée, transport protégé,
  adresses privées refusées, réponses masquées), recopiée dans le socle.
  Les API que Troop note aujourd'hui en conversation (`ai_tro_api`)
  deviennent des suggestions de connexion : l'appel libre d'une API notée
  disparaît, seule une connexion saisie et donnée par le dirigeant s'appelle.
- **Les applications du groupe**, pour les clients qui en ont : cockpit
  (lecture, plus la Formation en écriture), module Marketing, site Landing,
  module Social, GitHub. Chacune avec son adresse et son jeton de service,
  en HTTPS. Plus de `127.0.0.1`, de cookie du siège ni de fichier de jeton.
  **Côté consultant_BO**, il faut que l'API du cockpit (`/api/cockpit/…`,
  `/formation/api/cockpit/…`) accepte un jeton de service réservé à Trooper,
  avec les mêmes routes fermées qu'aujourd'hui (`TR_COCKPIT_INTERDITS`).
  **Côté dépôt `marketing`**, de même : le module Marketing et le module
  Social acceptent un jeton réservé à Trooper, en HTTPS. Le jeton de service
  du groupe ne sort pas du serveur du cockpit.

### 5.5 Ce qui sort du code et devient donnée du client

- Le design system des visuels : adresse de son catalogue, polices (fichiers
  déposés par le client), sites autorisés pour les images.
- Les mots de la dictée et leurs sources.
- Les dépôts GitHub et leurs jetons.
- Les règles dictées par le PDG, les contrôles de départ, les numéros des
  dirigeants.
- Le thème : couleurs, polices, logo, nom et icône de l'application ; les
  graphiques et les visuels le suivent. Un thème Trooper neutre sert aux
  nouveaux clients tant qu'ils n'ont pas le leur, et à la console de
  l'exploitant.
- L'objectif du jour du salut : seulement si le client a une connexion qui le
  donne (le cockpit pour le client n°1), sinon le salut s'en passe.

### 5.6 Les services de la plateforme et la console

- **Anthropic, ElevenLabs, SMSAPI** : les comptes de Trooper. La consommation
  est comptée par client (Troop sait déjà la compter par personne et par
  modèle) ; chaque client a un budget mensuel qui couvre Claude, la voix et
  les SMS de connexion. Au-delà, les demandes sont refusées avec un message
  clair. Les plafonds du jour de Troop (PDG, réseau, audit) restent, à
  l'intérieur de ce budget.
- **Les SMS métier** (envoyer un SMS, alertes des contrôles aux franchisés)
  partent du compte SMSAPI du client, saisi comme une connexion, avec son
  nom d'expéditeur ; pour le client n°1, la clé d'aujourd'hui. Sans ce
  compte, la fonction n'apparaît pas.
- **Clés** : chiffrées, avec une clé hors de la base ; jamais renvoyées au
  navigateur. Celles d'un client (connexions, GitHub) ne servent qu'à lui.
- **Console de l'exploitant** : créer un client, ses sociétés et son premier
  dirigeant (téléphone) ; régler son budget ; voir sa consommation ;
  suspendre ; ouvrir un accès support en lecture seule, journalisé.
  Dans chaque client, le back office actuel de Troop (réglages, personnes,
  postes, budget, humeurs) reste, limité à ce client.

### 5.7 Le passage du client n°1

1. Le socle tourne à côté du Troop actuel, qui continue de servir le PDG.
2. Une **copie à blanc** : toutes les lignes `ai_tro_*` de la base du cockpit
   et le dossier de données vont dans le socle, au client n°1 ; on compare les
   comptes de lignes, on rejoue des questions anciennes.
3. Les connexions du client n°1 sont réglées (TF Buddy par le protocole,
   cockpit, Marketing, Social, Landing, GitHub, SMSAPI) ; les clés passent de serveur à serveur, jamais par git
   ni par une conversation.
4. Le PDG essaie la nouvelle adresse et dit si c'est bon.
5. **Bascule** : copie finale, `/trooper/` sur le serveur du cockpit renvoie
   vers la nouvelle adresse ; l'ancien Troop reste en lecture 30 jours, puis
   son retrait de consultant_BO est une étape à part, avec l'accord du PDG.
   L'application installée sur les téléphones est à réinstaller (nouvelle
   adresse).

### 5.8 Où il tourne

- **Son propre conteneur**, avec son image (PHP, `rsvg-convert`, le cron,
  les sous-agents) et sa base, à côté des boutiques mais séparé d'elles ;
  son propre déploiement. Le conteneur `wsb-web`, qui sert les boutiques en
  ligne, ne change pas ; l'outillage `wsm` gagne une seule commande,
  `wsm trooper <sha>`, et sa ligne sudoers (`/usr/local/sbin/wsm trooper *`),
  pour que le déploiement automatique passe par le même compte limité que
  celui des boutiques.
- Sa propre connexion et son propre back office : rien sous la porte de WSB.
- Du lot 1 au lot 3, avant la connexion par SMS, le socle est fermé par une
  porte provisoire (mot de passe Apache, gardé sur le serveur) : la clé
  Anthropic de la plateforme n'est jamais servie à qui passe.

### 5.9 Vérification

- Les tests actuels de Troop passent sur le socle (faux Claude, faux
  ElevenLabs, faux SMSAPI, vrais processus), plus les tests d'isolement à
  deux clients et le test de la copie.
- Avant de changer un écran (connexion par SMS, console, réglages des
  connexions) : capture de l'état actuel et maquette, validées par le PDG.
- Captures des écrans nouveaux ou changés, bureau 1280 px et iPhone 13.

## 6. Découpage en lots

Chaque lot est livré seul (tests, captures, PR, accord du PDG) :

1. **La sortie** : le code de Troop dans `WSB/trooper/`, dans son conteneur
   (5.8) ; les appels au cockpit, au Marketing et au Social passent par HTTPS
   et un jeton réservé à Trooper (avec les changements côté consultant_BO et
   `marketing`) ; encore un seul client.
2. **Le multi-clients** : le client partout, l'isolement et ses tests,
   réglages et fichiers par client, les constantes de 5.5 changées en données.
3. **La connexion par SMS, la console de l'exploitant, les quatre langues et
   le thème par client** (écrans existants traduits, thème de L'Atelier By
   identique à aujourd'hui).
4. **Les connexions** : saisie à la main, applications du groupe, outils
   filtrés selon les connexions du client, place réservée à TF Buddy.
Puis, projet à part : **le protocole TF Buddy ↔ Trooper**, et son type de
connexion dans le socle.

5. **Le passage du client n°1** (5.7), une fois le protocole en service.

### 6.1 Les clients suivants (le PDG, 04/12/2026)

« add like second client Piwarnia Warka, and third client Ola Flora » :

| N° | Client | Slug |
|---|---|---|
| 1 | L'Atelier By et TF Buddy | `client-1` (déjà dans la base, 5.7) |
| 2 | Piwarnia Warka | `piwarnia-warka` |
| 3 | Ola Flora | `ola-flora` |

- Ils entrent par l'assistant « Nouveau client » de la console (lot 3), ou,
  avant lui, par `bin/plateforme.php client-creer "<nom>" <slug> <téléphone>`
  sur le serveur du socle. Le numéro suit l'ordre d'entrée : le client n°1
  existe déjà dans la base, Piwarnia Warka est créée avant Ola Flora.
- Il leur faut : le socle en ligne (le domaine, 7.1) ; le téléphone de leur
  dirigeant ; leurs sociétés et leurs magasins ; leurs connexions (TF Buddy par
  le protocole, ou leur propre API saisie à la main au lot 4) ; leur langue et
  leur thème (lot 3).
- Aucune de leurs personnes n'est admise avant la connexion du lot 3, où l'on
  choisit son client (revue finale du lot 2, I2) : ils n'ouvrent qu'après le
  lot 3. Critère d'acceptation du lot 3, essayé avec ces trois clients : un
  client ne peut ni bloquer ni sonder la connexion d'un autre.
- Les deux sont sur un autre système que TF Buddy (le PDG, 04/12/2026) : leur
  API se saisit à la main (le lot 4 : adresse, Swagger, clé, la clé passée de
  serveur à serveur, jamais par une conversation), et leurs postes partent de
  la version 0 neutre (lot 4). Ils n'attendent ni le protocole ni le lot 5 : ils
  peuvent ouvrir après les lots 3 et 4, avant le passage du client n°1.

## 7. Questions ouvertes

1. Le domaine (ou l'adresse) où le socle tournera : à donner avant la mise
   en ligne du lot 1 ; il ne change pas le plan.
2. Piwarnia Warka et Ola Flora : le nom de leur système, l'adresse de son API
   et sa documentation (Swagger), à donner avant le lot 4 ; le téléphone de
   leur dirigeant (saisi sur le serveur à la création, pas dans ce document) ;
   leurs magasins, franchisés ou non.

## 8. Laissé au constructeur

- Les noms des tables et colonnes du socle et le point d'accès unique au
  client.
- Le format de la copie à blanc et de la copie finale.
- Le découpage du code recopié de WSB (SMS, connexions à la main) dans le
  socle.
- Les textes des écrans et des messages, et leurs traductions.
- La façon de servir à chaque client le nom et l'icône de son application
  installée.
