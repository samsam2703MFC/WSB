# Trooper : les demandes de bureau, lues dans le cockpit (assistant Commercial)

Date : 12/12/2026. Demandé par le PDG de L'Atelier by. Statut : conception v2, **validée
par le PDG le 12/12/2026** avec la maquette et ses 5 choix par défaut. La v1 (Trooper reçoit les demandes, fait les zones et l'onboarding)
est abandonnée : consultant_BO le fait déjà.

## Intention

L'Atelier by livre des bureaux. Les demandes arrivent par les formulaires Meta et par le
questionnaire de la page de chaque magasin. **consultant_BO** les recueille déjà, les
répartit et porte l'onboarding :

- **MétaDonnée** lit les formulaires Meta, trouve le magasin par le code postal et envoie
  le lead dans l'ERP (TF Buddy) du magasin. Il suit ensuite le statut du lead dans l'ERP
  (nouveau, contacté, bureau créé, bureau connecté, perdu), relance par SMS et escalade.
  Un lead sans magasin attend en « à attribuer ».
- **Bureaux en développement** (dashboard franchisé) recueille le questionnaire du
  magasin. Le franchisé valide la demande, ce qui crée le bureau dans TF Buddy.
- **L'installation** se fait dans le dashboard franchisé, Livraison › Bureaux ›
  « Ajouter un bureau » (confirmé par le PDG).

Ce que le PDG veut de l'assistant Commercial (rôle choisi : **Lire et relier**) :

1. **Lire** : montrer au franchisé, dans Trooper, les demandes de bureau de ses magasins
   et où en est chacune, et le pousser vers le dashboard pour l'onboarding.
2. **Relier** : montrer au siège les leads Meta qu'aucun magasin n'a pris, et les relier
   à un magasin en un geste. Le cockpit fait le reste (ERP, SMS).

Succès : aucune demande oubliée parce qu'on ne va pas voir le cockpit ; un lead à
attribuer relié dans la journée ; jamais une deuxième saisie ni une deuxième source de
vérité.

## Ce qui est décidé (par le PDG)

- Sources : formulaire Meta et formulaire de la page (questionnaire du magasin).
- Répartition par les codes postaux de la zone du magasin : c'est le cockpit qui la fait.
- L'onboarding se fait dans le dashboard franchisé, pas dans Trooper.
- « En ligne » = le bureau est actif (statut ERP « bureau connecté », ou demande
  « rejoint »), pas un accès de commande.
- Lecture toutes les 15 minutes.
- Les formulaires Meta du réseau ont le code postal obligatoire.
- Rôle de l'assistant : **Lire et relier** (12/12/2026).
- Maquette et captures validées avant tout code.

## Non-buts

- Pas de zones, de formulaire de réception ni de table de leads dans Trooper : le cockpit
  les a.
- Pas d'onboarding dans Trooper : pas de fiche, pas de livraison, pas de « Passer en
  ligne ». Trooper ouvre le dashboard.
- Pas d'écriture dans le cockpit hors « relier un lead à un magasin ».
- Pas de valider ou refuser une demande du questionnaire depuis Trooper : cela crée le
  bureau avec le compte TF Buddy du magasin, ouvert seulement dans le dashboard.
- Pas d'appel à Claude pour lire ou relier : aucun crédit consommé.
- Pas pour les marques sans cockpit : l'onglet Bureaux ne paraît que si la connexion
  existe.

## Anti-buts (échec même si « ça marche »)

- Un franchisé qui voit un lead ou une demande d'un magasin qu'il n'exploite pas.
- Trooper qui garde une copie des coordonnées des prospects (nom, e-mail, téléphone).
- Un relier qui écrase le magasin d'un lead déjà parti dans un ERP.
- Le jeton du cockpit lisible, journalisé ou renvoyé à Claude ou à une page.
- Un chiffre dans Trooper qui contredit le cockpit sans dire de quand il date.

## Contraintes (celles du projet, inchangées)

- Aucun tiret cadratin (U+2014) dans les textes de l'interface ni dans les littéraux.
- Style Trooper « Apple minimal » : marine #1B1F4B, jaune #FFC933, lavande, beige ;
  Baloo 2 et Work Sans ; rectangles arrondis, jamais de pilules ; un seul bouton jaune
  par écran ; Troop petit.
- Quatre langues (fr, pl, en, nl) ; ni collision ni débordement sur bureau 1280 px et
  iPhone 13, y compris en pl et nl.
- Droits existants : `utiliser` pour lire, `valider` pour relier.
- Base : les deux schémas (MySQL et SQLite), migration `*_pret` idempotente.

## Comment c'est fait aujourd'hui (ce sur quoi on s'appuie)

**Dans consultant_BO** (dépôt `samsam2703MFC/consultant_BO`, API `/api/cockpit/...`) :

| Route | Rend | Jeton de Trooper aujourd'hui |
|---|---|---|
| `GET /stores` | les magasins du réseau (id, nom) | ouvert |
| `GET /metadonnee/leads?jours=&filtre=&shop=` | les leads : état, magasin, code postal, statut ERP, dates vu, contacté, connecté, retard, lien vers l'ERP | ouvert |
| `GET /metadonnee/leads/{id}` | un lead : réponses, fil | ouvert |
| `GET /dashboard/bureaux-dev?shop=` | les demandes du questionnaire : statut `a_valider`, `cree`, `rejoint`, `refuse`, `hors_zone`, `reprise` | ouvert |
| `PUT /metadonnee/leads/{id}` `{shopId}` | attribue le lead ; s'il n'est pas parti, il part vers l'ERP du magasin | **fermé** |

Le motif d'un lead à attribuer est dit par le cockpit : « pas de code postal dans les
réponses », « aucun magasin pour le code postal 1410 », « formulaire sans magasin ».
Le PUT refuse (409) un lead déjà parti dans l'ERP d'un autre magasin.

**Dans Trooper** (`generique/trooper`) : l'espace client a déjà les **Connexions**
(`wsm_ai_apis` : adresse, jeton chiffré jamais réaffiché, test, écritures après
validation humaine) et les **Magasins** (`wsm_ai_magasins`, avec `firma_id` de
l'exploitant). La tâche de fond `zegar.php` tourne chaque minute.

## Approches considérées

1. **Lire en direct à chaque ouverture**, sans rien garder : simple, mais pas d'alerte
   « nouvelle demande », et l'écran attend le cockpit.
2. **Relire toutes les 15 minutes une liste légère** (choisie) : état, magasin, code
   postal, société, dates. Les coordonnées ne sont lues qu'à l'ouverture d'une demande,
   en direct, jamais gardées. Les alertes et les compteurs marchent sans attendre.
3. **Webhook du cockpit vers Trooper** : plus frais, mais une route de plus à écrire et à
   protéger dans le cockpit pour un gain de quelques minutes. Écartée.

## Le parcours

### 1. Relier Trooper au cockpit (siège, une fois)

Dans **Connexions**, un connecteur tout prêt « Cockpit du réseau » : l'adresse de l'API,
le jeton (chiffré, jamais réaffiché), « Tester ». Puis la **correspondance des
magasins** : pour chaque magasin Trooper, son magasin du cockpit (liste lue dans
`GET /stores`, proposée par le nom). Un magasin sans correspondance ne reçoit rien et
le dit.

### 2. La relève (toutes les 15 minutes, sans Claude)

`zegar.php` lit `GET /trooper/bureaux?jours=60` (voir « Ce qu'il faut changer dans
consultant_BO »). Il garde, par demande : la source (Meta ou
questionnaire), le numéro dans le cockpit, le magasin, la société, le code postal,
l'état, les dates et le lien vers l'ERP. Il ne garde ni nom de contact, ni e-mail, ni
téléphone. Une demande disparue du cockpit disparaît de Trooper. Une relève en échec
garde la liste précédente et affiche « lu il y a 47 min » en orange, et une alerte
« Connexion à rétablir » à l'Accueil, comme toute connexion.

### 3. Ce que voit le franchisé (onglet Bureaux)

Ses magasins seulement, avec un filtre par magasin s'il en a plusieurs.

- **À traiter** : leads Meta arrivés dans son ERP et pas encore vus ou contactés (en
  orange s'ils sont en retard selon le cockpit), demandes du questionnaire « à valider ».
- **En cours** : contactés, bureau créé.
- **En ligne** : bureau connecté, demande rejointe (30 derniers jours).

Une demande a quatre étapes, lues dans le cockpit : **Reçue · Contactée · Bureau créé ·
En ligne**. Le détail montre la demande (les coordonnées lues en direct), d'où elle vient
et ses dates. Le bouton jaune : **« Faire l'onboarding dans le dashboard »**, qui ouvre
Livraison › Bureaux du dashboard franchisé. Pour un lead Meta, en plus : « Ouvrir dans
TF Buddy » (le lien que donne le cockpit). Troop résume en une phrase ce qui attend et
depuis quand. Il n'écrit à personne.

### 4. Ce que voit le siège (onglet Bureaux, marque)

- **À relier** : les leads Meta « à attribuer », avec le motif du cockpit et une
  suggestion (le magasin dont le code postal est le plus proche, dite comme une
  suggestion). Le siège choisit le magasin et **Relier** (droit `valider`). Trooper
  envoie `PUT /trooper/bureaux/meta/{id}` ; le cockpit l'envoie dans l'ERP du magasin et prévient le franchisé.
  Un refus du cockpit (lead déjà parti ailleurs, magasin inconnu) se dit en clair.
- **Par magasin** : reçues, pas vues, en retard, en ligne, sur 30 jours.
- **La connexion** : lue il y a combien, prochaine relève.

### 5. Signalement

Nouvelle demande à traiter ou lead à relier : un point sur l'onglet Bureaux et une ligne
dans « À faire » de l'Accueil. Pas d'e-mail ni de SMS de Trooper : le cockpit les envoie
déjà.

## Ce qu'il faut changer dans consultant_BO

**Le jeton Bureaux** (choix validé) : une clé `trooper_jeton_bureaux` d'`erp_cles`, tirée
par `php shared/bin/trooper_jeton.php --bureaux`, présentée dans le même en-tête
`X-Trooper-Jeton`. Elle n'ouvre que les routes ci-dessous, et rien d'autre : un jeton volé
ne lit que les demandes de bureau et ne fait que relier.

**Des routes à elle**, plutôt que les routes du tableau plus haut (précision prise en
écrivant le plan, 12/12/2026) : `GET /dashboard/bureaux-dev` **crée** le questionnaire
d'un magasin qui n'en a pas et rend son lien (un lien « capacité », R31), et
`GET /metadonnee/leads` rend les coordonnées. Le cockpit sert donc à Trooper :

| Route | Rend |
|---|---|
| `GET /stores` | les magasins (existante) |
| `GET /trooper/bureaux?jours=60` | la liste légère : leads Meta et demandes du questionnaire, sans nom de contact, e-mail ni téléphone ; sans rien créer |
| `GET /trooper/bureaux/meta/{id}` | un lead, avec ses coordonnées et ses réponses |
| `GET /trooper/bureaux/questionnaire/{id}` | une demande du questionnaire, avec ses coordonnées |
| `PUT /trooper/bureaux/meta/{id}` `{shopId}` | relie un lead **encore à attribuer** ; refusé (409) sinon ; le cockpit l'envoie ensuite comme aujourd'hui |

Ce dépôt est en lecture seule dans cette session : il faudra l'ouvrir en écriture. Sa mise
en ligne suit sa règle (fusion dans sa branche par défaut avec une ligne dans
`shared/deploy.trigger`, puis avance de sa branche de déploiement).

## Lots

1. **consultant_BO** : le PUT ouvert pour `shopId` seul (et le jeton Bureaux si retenu),
   avec tests.
2. **Trooper** : le connecteur « Cockpit du réseau », la correspondance des magasins,
   la relève de 15 minutes, l'onglet Bureaux (franchisé et siège), Relier, l'alerte,
   les quatre langues, les captures.

## Choix validés par le PDG (12/12/2026, pris par défaut puis validés)

1. **Où** : l'assistant Commercial de l'espace client Trooper (`generique/trooper`), à
   côté de Catalogues et Devis, et pas Troop, l'assistant vocal du PDG (`trooper/`).
2. **Jeton Bureaux à part** plutôt que le jeton de Trooper actuel.
3. **Relier** est réservé au siège ; le franchisé ne relie pas.
4. **Les demandes du questionnaire « hors zone »** se lisent seulement ; les relier
   n'est pas prévu.
5. **Profondeur** : 60 jours de leads relus, « En ligne » montré sur 30 jours.

## Précisions du plan (12/12/2026)

- Le lien vers le dashboard : l'adresse de l'API du cockpit dont la fin `/api/cockpit`
  devient `/dashboard/`, plus `?shop=<magasin du cockpit>&vue=bureaux` (le dashboard
  ouvre Livraison › Bureaux sur `vue=bureaux`).
- La connexion appartient à la marque (le client propriétaire) ; la correspondance d'un
  magasin est une colonne du magasin.
- La suggestion : le magasin de la marque dont le code postal est numériquement le plus
  proche de celui du lead ; aucune suggestion sans code postal.

## Laissé au constructeur

- Le nom des colonnes de la relève.

## Suite

1. Maquette avec captures bureau et iPhone, validée par le PDG.
2. Plan des deux lots, puis exécution.
