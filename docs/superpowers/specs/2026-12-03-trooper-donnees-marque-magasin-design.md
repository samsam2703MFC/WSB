# Trooper : les données de marque et de magasin qui nourrissent les agents, et les applications

Design, 03/12/2026. Demandé par le PDG pendant la conversation sur la mise en
route des agents (« Nourrir »). Ce document dit **quoi** construire et
**pourquoi** ; le plan d'exécution viendra après son approbation.

## 1. Intention

Aujourd'hui, un agent Trooper ne reçoit que du **texte collé** : la charte de
marque en quelques lignes, les ventes en CSV collé, les tarifs fournisseurs en
texte. Le PDG veut que chaque agent ait accès à **tout ce dont il a besoin pour
faire son métier**, en commençant par deux exemples :

- le **community manager** : une médiathèque (photos, vidéos), la charte
  graphique complète (logos, couleurs, typos, ton), et les comptes Meta,
  Instagram, TikTok et LinkedIn reliés ;
- le **planogramme** : les ventes par magasin et par produit, les rayons et
  vitrines, les photos des rayons, les règles de la marque.

Puis « faire la même chose pour l'onboarding de tous les autres agents » :
les 13 agents. Et, précisé ensuite : « le formateur crée des procédures, des
manuels et des SOP, des checklists et des tâches ». Un agent ne fait donc pas
que **lire** ces données : certains en **produisent**, qui servent ensuite aux
autres agents et aux équipes.

Les mots du PDG qui fixent la structure :

- « la base de données doit être générique pour tout le monde, avec id brand,
  id shop, ensuite toutes les autres données » ;
- le client Trooper est « un franchisé ou tout autre client » ;
- « chaque franchisé est aussi un client sur une marque spécifique » ;
- la médiathèque est « à créer sur la base de TF Buddy ».

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**

1. Une seule structure de données, la même pour tous les clients et tous les
   agents : **marque → magasin → données**, chaque donnée portant `marque_id`
   et `magasin_id`.
2. Un **client = un franchisé (ou une entreprise) sur une marque précise**.
3. Un **socle commun** rempli une fois et lu par tous les agents : la
   **médiathèque** et la **charte graphique**.
4. Un **rangement générique** pour toutes les autres données : chaque agent
   déclare les types de données qu'il lui faut ; ajouter un type ou un agent
   ne demande pas de code.
5. Une **mise en route par agent** qui montre ce qu'il lui faut, ce qu'il a
   déjà et ce qui manque, avec un bouton pour l'ajouter.
6. Des agents qui **lisent réellement** ces données pendant une tâche (et plus
   seulement des extraits de texte choisis par mots-clés).
7. Des agents qui **écrivent** dans ces données : un résultat validé (une
   procédure, une SOP, une checklist, un planogramme) est rangé comme une
   donnée de son type, à la bonne portée, et devient lisible par les autres
   agents.

**Non-objectifs (pour ce chantier)**

- Recopier les tables de TF Buddy (option C, écartée).
- Faire de Trooper un ERP : on range ce que les agents lisent, on ne gère pas
  la caisse, les stocks ou la paie.
- L'analyse visuelle des photos par l'IA (« que montre cette photo ? ») : en
  phase 1, l'agent choisit les médias par leur description ; la vision vient
  plus tard.

**Anti-objectifs (ce qui ferait échouer le projet même s'il « marche »)**

- **Un franchisé qui voit les données d'un autre franchisé** (ventes, équipe,
  fournisseurs) : inacceptable.
- **N'importe qui qui se rattache à une marque** (« L'Atelier by ») et lit sa
  charte, sa médiathèque, ses procédures.
- Un agent qui **publie** sur un réseau social sans validation humaine.
- Un onboarding plus long qu'aujourd'hui pour un client qui n'a qu'un
  magasin : la marque et le magasin doivent se créer d'eux-mêmes pour lui.

## 3. Contraintes

- **Code existant** : l'espace client `generique/trooper/` (pages PHP, une par
  écran), la bibliothèque `generique/backoffice/php-api/agenci.php` et
  `agenci_api.php`, les définitions des agents
  `webshops/trooper-agents/agenci/agenci.json`, la console (écrans Agenci AI).
  Deux schémas à tenir en phase : `schema/webshop_mrszoko.mysql.sql` et
  `.sqlite.sql`.
- **Règles déjà tenues partout dans l'espace client** (voir
  `generique/trooper/README.md`) : CSRF sur chaque POST, rôles (propriétaire,
  administrateur, collaborateur, « peut valider »), accès support en lecture
  seule, jeton d'API jamais renvoyé au navigateur, masquage des données
  personnelles avant tout enregistrement (`wsm_ai_pii_analyser`), export
  complet (`wsm_ai_export`) et purge (`wsm_ai_purger`) des données d'un client.
  **Toutes les nouvelles tables entrent dans l'export et la purge.**
- **Fichiers envoyés** : la règle de `media.php` s'applique, une image est
  décodée puis ré-encodée par GD, nom tiré au sort, dossier sans exécution.
- **Quatre langues** (fr source, pl, en, nl) pour tout texte visible, via
  `t()` et `agenci_lang/`, et pour les définitions de `agenci.json` (bloc
  `i18n`).
- **Aucun tiret long « — »** dans un texte visible (règle du PDG).
- **Design** : le design system « Trooper Shop » en style Apple, déjà en place
  (un filet de 1 px, un seul bouton jaune par écran, Baloo 2 et Work Sans).
- **Instagram** va chercher lui-même chaque photo à une adresse **https
  publique avec un vrai certificat** ; le serveur actuel répond sur une
  adresse IP, sans domaine. Publier sur Instagram exige donc un domaine.
- **TikTok et LinkedIn** n'ouvrent la publication qu'à une application
  validée par eux (plusieurs semaines) ; Meta demande aussi une revue de
  l'application pour publier au nom d'une page.

## 4. Approches envisagées

| | Approche | Pour | Contre |
|---|---|---|---|
| A | Une table par sorte de donnée (médias, charte, produits, ventes, fournisseurs, recettes…), chacune avec `marque_id` et `magasin_id` | Précis ; calculs faciles en SQL | Chaque nouvelle donnée = une table, un écran, du code |
| **B** | **Un socle fixe (marques, magasins, médiathèque, charte) + un rangement générique** pour tout le reste, chaque agent déclarant les types qu'il lui faut | Ajouter un type ou un agent sans code ; une seule structure pour tous | Les calculs se font dans le code plutôt qu'en SQL |
| C | Copier les tables de TF Buddy | Import direct | Taillé pour un réseau de boulangeries ; mauvais pour « tout autre client » |

**Choisi par le PDG : B** (« oui B »). C'est la réponse la plus directe à
« générique pour tout le monde » ; un import TF Buddy viendra remplir les
mêmes types.

## 5. Ce qui est décidé

### 5.1 Qui est qui

```
marque (marque_id)                     ex. « L'Atelier by », ou la marque d'un indépendant
 ├ client = un compte Trooper sur CETTE marque
 │   (un franchisé, le franchiseur, ou une entreprise indépendante)
 │   └ ses magasins (magasin_id), chacun appartenant à la marque
 └ données de la marque : charte, médiathèque de la marque, catalogue, procédures…
```

- **Un client est un compte sur une seule marque.** Ses agents, sa
  consommation, sa facture et ses données lui sont propres.
- **Un franchisé qui exploite deux marques a deux clients.** Il choisit son
  client à la connexion avec l'écran « choisir » qui existe déjà pour les
  personnes rattachées à plusieurs entreprises. Les données des deux marques
  ne se mélangent jamais.
- **Une entreprise indépendante est un client sur sa propre marque**, qu'elle
  possède.
- **Un magasin appartient à une marque et est exploité par un client.**
  Un client peut n'avoir aucun magasin (un cabinet, un bureau) : les agents qui
  n'ont pas besoin de magasin fonctionnent sans.

### 5.2 Les trois niveaux d'une donnée

Chaque donnée a une **portée** :

| Portée | Clés | Qui la voit | Qui la modifie | Exemples |
|---|---|---|---|---|
| **marque** | `marque_id`, `magasin_id` vide | tous les clients de la marque | le propriétaire de la marque | charte, logos, médiathèque de la marque, catalogue, procédures, standards du réseau, règles de merchandising, normes qualité |
| **client** | `marque_id`, `firma_id`, `magasin_id` vide | ce client seulement | ses administrateurs | fournisseurs et tarifs, budget et objectifs, organigramme, exemples d'e-mails, grille salariale |
| **magasin** | `marque_id`, `firma_id`, `magasin_id` | le client qui exploite ce magasin, et le propriétaire de la marque en lecture (voir 7) | ses administrateurs | ventes, rayons et vitrines, photos des rayons, équipe et horaires, capacités des équipements, non-conformités |

Le franchiseur, lorsqu'il est client, **possède la marque** et modifie ses
données. Les franchisés **lisent** les données de la marque et ajoutent les
leurs (client et magasin).

### 5.3 Le socle fixe (tables dédiées)

- **Marques** : nom, propriétaire (le client franchiseur ou indépendant, ou
  aucun), code externe (identifiant TF Buddy, pour l'import futur).
- **Magasins** : marque, client exploitant, nom, adresse, ville, pays,
  horaires, code externe (identifiant du magasin dans TF Buddy).
- **Rattachement d'un client à une marque** : `marque_id` sur le client.
  Pour un nouveau client indépendant, sa marque se crée à l'inscription à son
  nom, sans rien lui demander de plus. Un client qui veut se rattacher à une
  marque existante (un franchisé) **ne peut pas le faire seul** : voir 5.6.
- **Médiathèque**, construite sur le modèle des « supports marketing » de
  TF Buddy (titre, type, langue, vignette, dates de publication et
  d'expiration) et de la médiathèque classée de la console
  (`mediateka.php` : ce que montre la photo, l'occasion, le produit, le texte
  alternatif, la version JPEG pour Instagram). Chaque média a sa portée
  (marque ou magasin), un type (photo, vidéo, document, logo), un titre, un
  texte alternatif, des mots-clés, une occasion, un produit lié, une langue,
  des dates de publication et d'expiration, et ses droits (crédit, usage
  autorisé).
- **Charte graphique**, une par marque : logos (principal, clair, foncé,
  icône, pris dans la médiathèque), couleurs (nom, code, usage), typographies
  (nom, usage, fichier ou nom Google Fonts), ton (texte), mots à éviter,
  hashtags de la marque, exemples de contenus réussis.

### 5.4 Le rangement générique

- **Une table de données** : marque, client, magasin, type, période
  (facultative, pour les données datées comme les ventes), format (texte ou
  tableau), contenu, auteur, état du masquage des données personnelles. Les
  documents texte d'aujourd'hui (`wsm_ai_sources`) en deviennent un cas
  particulier : les lignes existantes sont gardées et rangées à la portée
  « client ».
- **Un catalogue des types de données** dans `agenci.json` (nouvelle section
  `types_donnees`), en quatre langues. Chaque type dit : son nom, sa portée
  (marque, client ou magasin), son format (texte, tableau, médias), pour un
  tableau ses colonnes attendues (ex. ventes : date, magasin, produit,
  quantité, chiffre d'affaires), s'il est daté, une aide et un exemple.
- **Chaque agent déclare** dans sa fiche les types qu'il lui faut, en trois
  niveaux, comme aujourd'hui : `indispensables`, `recommandees`,
  `facultatives`, mais avec des **identifiants de types** au lieu de libellés
  libres. Exemple pour le planogramme : indispensable `ventes` ; recommandés
  `rayons_vitrines`, `regles_merchandising`, `catalogue_produits` ;
  facultatif `photos_rayons`.
- **Un écran de saisie générique**, construit à partir du type : coller un
  texte, envoyer un fichier (CSV d'abord), choisir des médias. Pour un
  tableau, Trooper montre les colonnes reconnues avant d'enregistrer, comme
  il montre déjà les données personnelles repérées.

### 5.5 La mise en route d'un agent

Sur la page de l'agent (aujourd'hui `poste.php`), une liste « Ce qu'il lui
faut » :

```
Community manager
  Indispensable   Charte graphique ............ complète        ✓
                  Médiathèque ................. 42 médias       ✓
  Recommandé      Produits et actualités ...... manquant        [Ajouter]
                  Questions des abonnés ....... manquant        [Ajouter]
  Connexions      Instagram ................... reliée          ✓
                  TikTok ...................... non reliée      [Relier]
```

- Ce qui est **indispensable** et manquant empêche le test, comme aujourd'hui
  (`wsm_ai_poste_prerequis`).
- Pour une donnée de portée **marque** qu'un franchisé ne peut pas modifier,
  la ligne dit qui la fournit (« fournie par votre marque ») au lieu d'un
  bouton.
- Pour une donnée de portée **magasin**, la ligne dit pour quels magasins
  elle manque.

### 5.6 Rattacher un franchisé à une marque

Personne ne se rattache seul à une marque : sinon n'importe qui lirait la
charte et les procédures de L'Atelier by. Le rattachement se fait :

- par une **invitation** envoyée par le propriétaire de la marque (le
  franchiseur, depuis son espace), ou
- par l'**équipe Trooper** depuis la console, quand le franchiseur n'est pas
  client.

Tant qu'il n'est pas rattaché, un franchisé travaille sur sa propre marque
provisoire ; une fois rattaché, ses magasins passent sous la marque.

### 5.7 Les agents lisent leurs données

Pendant une tâche, l'agent reçoit :

- la **charte** de sa marque, toujours (courte) ;
- pour chaque type qu'il a déclaré, un **résumé** (quoi, quelle période, quels
  magasins) ;
- des **outils de lecture** pour aller chercher le détail (« lire les ventes
  du magasin de Lille en novembre », « chercher des photos de bûches »),
  construits comme les outils d'API qui existent déjà dans `agenci_api.php` :
  une lecture est exécutée tout de suite, ses résultats sont des données et
  jamais des instructions.

Un agent ne lit **que** les données de son client et de sa marque, et seulement
les types qu'il a déclarés.

### 5.8 Les réseaux sociaux

- La connexion « Réseaux sociaux » s'étend à **Instagram, Facebook, TikTok et
  LinkedIn**, chacun relié par son propre bouton « Relier » (connexion OAuth),
  au niveau du client ou d'un magasin (une page par magasin).
- Lire : publications, commentaires, statistiques. Publier ou répondre en
  public : **toujours après validation humaine** (règle actuelle de l'agent).
- La publication Facebook et Instagram réutilise `social.php` de la console.

### 5.9 Les besoins de chaque agent (première version du catalogue)

| Agent | Indispensable | Recommandé | Connexions |
|---|---|---|---|
| Assistant de direction | exemples d'e-mails et signature (client) | organigramme et contacts, règles de priorité | messagerie, agenda |
| Directeur financier | ventes (magasin), objectifs et indicateurs (client) | budget, règles de marge | données (ERP, caisse) |
| Acheteur | fournisseurs et tarifs (client) | historique des achats, cahier des charges produits (marque) | messagerie |
| Commercial | offres et tarifs (marque ou client) | arguments, critères de qualification, modèle de devis | CRM, messagerie |
| Support client | FAQ, conditions de livraison et de retour (marque) | catalogue produits, procédure de réclamation | helpdesk, messagerie |
| Planogramme | ventes (magasin) | rayons et vitrines, photos des rayons (magasin), règles de merchandising, catalogue (marque) | données |
| Spécialiste marketing | charte, catalogue produits (marque) | cibles et personas, médiathèque, exemples de contenus | site (CMS) |
| Community manager | charte, médiathèque (marque) | produits et actualités, questions des abonnés | Instagram, Facebook, TikTok, LinkedIn |
| Recruteur | fiches de poste (marque) | critères de sélection, présentation de l'entreprise | messagerie |
| Formateur | savoir-faire à formaliser : notes, documents existants, photos et vidéos des gestes (marque) | fiches de poste, équipements, normes qualité, erreurs fréquentes | |
| Animateur réseau | standards du réseau (marque) | chiffres par magasin, comptes rendus de visite | messagerie |
| Contrôle qualité | normes et seuils, plan HACCP (marque) | procédures de nettoyage, non-conformités (magasin) | |
| Responsable production | recettes et nomenclatures (marque), capacités des équipements (magasin) | commandes à venir, relevés de production | données |

Ce tableau est une proposition de départ : il se règle dans `agenci.json`
sans code.

### 5.10 Ce que les agents produisent retourne dans les données

- Une fonction d'agent peut déclarer le **type de donnée qu'elle produit**
  (nouveau champ `produit_type` dans `agenci.json`). Quand son résultat est
  **validé** par un humain, Trooper propose de l'enregistrer comme une donnée
  de ce type, à la portée choisie (marque, client ou magasin). Rien n'est
  rangé sans validation.
- **Le formateur en premier** : il crée des **procédures**, des **manuels**,
  des **SOP** (modes opératoires normalisés), des **checklists** et des
  **tâches**, en plus de ses modules, quiz et parcours d'intégration. Ses
  fonctions deviennent : rédiger une procédure ou une SOP, rédiger un manuel,
  créer une checklist, créer une liste de tâches, créer un module, un quiz, un
  parcours.
- **Ce qu'il produit sert aux autres** : le contrôle qualité vérifie contre
  les SOP et les checklists, l'animateur réseau contrôle leur application en
  visite, le recruteur s'en sert dans les fiches de poste, le formateur
  lui-même construit ses quiz à partir des procédures validées.
- Une procédure, une SOP ou un manuel a une **version** : la nouvelle version
  validée remplace l'ancienne pour les agents, l'ancienne reste consultable.
- Les autres agents suivent le même principe quand c'est utile (le
  planogramme range ses implantations validées par magasin, le community
  manager son calendrier éditorial), réglé dans `agenci.json`.

### 5.11 Règles de détail (choix faits au design, à corriger si besoin)

Ces règles répondent aux questions de la relecture ; chacune est un **choix
du design**, pas une décision du PDG.

- **Portées permises par type.** Un type ne déclare pas une seule portée mais
  la liste de celles qu'il admet, de la plus large à la plus précise
  (ex. `offres_tarifs` : marque, client ; `ventes` : magasin, client ;
  `procedures` : marque, client). L'agent lit **tous les niveaux** visibles
  par son client ; le niveau le plus précis passe en premier et complète le
  plus large sans l'effacer. Un type est « présent » dès qu'une entrée existe
  à l'un de ses niveaux. Un client sans magasin peut donc ranger ses ventes au
  niveau client.
- **Ce qu'un franchisé produit** (une procédure de son formateur) est rangé
  au niveau client ou magasin, jamais au niveau marque : seul le propriétaire
  de la marque écrit au niveau marque.
- **Marque sans propriétaire.** L'équipe Trooper la tient depuis la console
  (écran « Marques ») ou l'importe de TF Buddy ; un client franchiseur peut
  en devenir propriétaire plus tard. En attendant, ses franchisés ne sont pas
  bloqués : ils rangent ce qui manque à leur niveau client.
- **Fin du client propriétaire.** Les données de la marque appartiennent à la
  marque, pas au client : si le propriétaire part (fin d'essai, suppression
  de son espace), la marque redevient « sans propriétaire » et ses données
  restent pour les autres clients. Elles ne sont purgées que lorsque plus
  aucun client n'est rattaché. L'export d'un franchisé contient ses données
  (client et magasins), pas celles de la marque ; l'export du propriétaire
  contient celles de la marque.
- **Rattachement.** L'invitation rattache le client existant du franchisé
  s'il en a un sur une marque provisoire, ou crée son client. Ce qu'il avait
  rangé au niveau de sa marque provisoire (charte, médias, procédures) passe
  à son niveau client : rien n'est perdu. Une même personne peut avoir un
  client par marque (la règle « un espace par e-mail propriétaire » devient
  « un espace par e-mail et par marque »). Le lien peut être rompu par l'un ou
  l'autre : le franchisé perd l'accès aux données de la marque, garde les
  siennes, et ses magasins quittent la marque.
- **Magasins.** Le propriétaire d'une marque crée les magasins de son réseau et
  désigne le client qui exploite chacun ; un client indépendant ou sur une
  marque sans propriétaire crée les siens. Quand un magasin change
  d'exploitant, chaque client garde les données qu'il a rangées : le nouvel
  exploitant repart de zéro pour ce magasin (l'ancien peut l'exporter).
- **Documents existants** (`wsm_ai_sources`). Ils sont repris
  automatiquement : `faq` en FAQ, `tarifs` en offres et tarifs, `procedure` en
  procédures, `charte` en ton de la marque (niveau client), `catalogue` en
  catalogue produits, et tout le reste dans un type **« documents
  généraux »** que **tous** les agents du client lisent. Un document attaché à
  un agent le reste. Aucun agent ne perd ce qu'il lisait.
- **Fichiers privés par défaut.** Les médias et documents de la médiathèque
  sont rangés hors du dossier public et servis par Trooper après contrôle de
  l'accès (un plan HACCP ou une procédure n'a rien à faire à une adresse
  publique). Pour une publication Instagram, Trooper fabrique une adresse
  publique temporaire du seul média publié, qui expire après la publication.

### 5.12 Paramètres généraux : les applications mobile et desktop

Demandé par le PDG : « dans les paramètres généraux, il faut un lien vers
l'application mobile, et un lien vers l'application desktop (embed) à
intégrer à chaque… », puis « plus une ligne de code pour le Trooper AI
assistant qui est partout dans la page, à la demande ».

- Une page **Paramètres généraux** dans l'espace client (administrateurs)
  regroupe ce qui vaut pour tout le client, dont une rubrique
  **Applications** :
  - **Application mobile** : le lien d'installation (App Store, Google Play
    ou application web) et un QR code à scanner depuis le téléphone ;
  - **Application desktop (embed)** : le lien vers l'application de bureau
    et le code pour l'intégrer dans un autre outil ;
  - **Assistant Trooper en une ligne** : une seule ligne de code
    (`<script src="…/trooper/assistant.js" data-client="…"></script>`) que le
    client colle dans son site ou son outil. Sur **chaque page** où elle est
    collée, Troop apparaît en petit dans un coin ; **à la demande** (un clic),
    l'assistant s'ouvre par-dessus la page et donne accès aux agents du
    client. Fermé, il ne gêne rien. Un bouton « Copier » et un aperçu.
- Les adresses des applications mobile et desktop sont réglées par l'équipe
  Trooper dans la console ; tant qu'une adresse n'est pas réglée, sa ligne ne
  s'affiche pas.
- L'assistant intégré respecte les règles de l'espace client : la personne
  doit être connectée à Trooper (sinon il propose de se connecter, sans rien
  montrer d'autre), il ne s'affiche que sur les sites que le client a
  autorisés (liste d'adresses dans les paramètres), et il ne voit que les
  agents ouverts à cette personne. Attention pour le constructeur : la
  session actuelle (`SameSite=Lax`) n'est pas envoyée dans un cadre servi
  sur un autre site ; l'assistant intégré a besoin de son propre mode de
  connexion.

## 6. Découpage en étapes

Chaque étape est livrée seule (tests, quatre langues, captures, PR, fusion et
déploiement avec l'accord du PDG) :

1. **Le socle** : marques, magasins, rattachement des clients (avec
   invitation), médiathèque, charte ; écrans « Marque » et « Magasins » dans
   l'espace client, écran « Marques » dans la console ; migration des clients
   existants (une marque et, s'il le faut, un magasin créés pour chacun).
2. **Le rangement générique** : catalogue des types, déclaration des 13 agents,
   écran de saisie générique, liste « Ce qu'il lui faut » par agent, lecture
   des données par les agents, prérequis, et l'enregistrement des résultats
   validés (le formateur et ses procédures, SOP, manuels, checklists et
   tâches).
3. **Les réseaux sociaux** : Instagram et Facebook d'abord (Meta), puis
   LinkedIn et TikTok quand leurs validations sont obtenues.
4. **Les applications** : page « Paramètres généraux », liens vers les
   applications mobile et desktop, et l'assistant Trooper en une ligne de
   code (5.12). Cette étape ne dépend pas des précédentes et peut passer
   avant si le PDG le souhaite.
5. **L'import TF Buddy** : marques, magasins, supports marketing, ventes,
   produits, en remplissant les mêmes types (sous réserve d'un accès en
   lecture à TF Buddy pour une application, à vérifier).

## 7. Choix par défaut

Deux questions posées au PDG sont restées sans réponse ; le design retient
la recommandation, à corriger s'il le souhaite :

1. **Le franchiseur lit les données des magasins de ses franchisés** (ventes,
   non-conformités, application des SOP), **sans pouvoir les modifier**. Les
   franchisés ne se voient jamais entre eux. C'est ce qui permet à
   l'animateur réseau et au contrôle qualité du franchiseur de travailler sur
   tout le réseau. (Ajoute une quatrième règle de visibilité à 5.2.)
2. **Les checklists et les tâches du formateur sont d'abord des documents**,
   rangés comme les procédures et lisibles par les agents et les équipes. Les
   faire cocher en magasin (attribution, échéance, rappel) sera un chantier à
   part, ou passera par TF Buddy, qui a déjà des rappels de tâches par
   magasin.

3. **« À intégrer à chaque… »** est lu comme **chaque page** du site ou de
   l'outil du client, d'après le message suivant du PDG (« partout dans la
   page, à la demande »).

## 8. Laissé au constructeur

- Les noms exacts des tables et des colonnes (dans la convention `wsm_ai_*`).
- La forme de stockage d'un tableau (lignes JSON ou CSV normalisé) et ses
  plafonds de taille.
- La lecture des fichiers Excel (CSV d'abord ; `.xlsx` si l'extension zip de
  PHP est présente sur le serveur, sans bibliothèque tierce).
- Les limites des vidéos (taille, formats) et leur stockage, sur le même
  principe de dossier sans exécution.
- Le format exact du résumé et des outils de lecture donnés à l'agent.
- Les droits par magasin pour les membres d'un client (un employé limité à
  son magasin), sur le modèle de la colonne `postes` des membres.
