# Trooper : les assistants du back office

Design, 04/12/2026. Complète la conception du socle multi-clients
(`2026-12-04-trooper-socle-multi-clients-design.md`, appelée ici « la conception du socle ») : ce document dit **quoi**
construire et **pourquoi** ; le plan viendra après son approbation, dans les plans des lots 3 et 4.

## 1. Intention

Les mots du PDG, dans l'ordre de la conversation :

- « créer dans le back office de Trooper des assistants (création, onboarding d'un nouveau client) ou adapter la
  fonction d'un agent, ou toutes les actions que je pourrais faire » ;
- pour qui : « moi comme exploitant, et le dirigeant du client » ;
- un agent à adapter : « le community manager : changer ce qu'il surveille et son rapport » ;
- une fonction nouvelle : « directeur financier : si le montant du B2B du mois est supérieur à 30 %, il envoie un mail en
  demandant si tout est ok au niveau de sa trésorerie et s'il a les produits financiers pour ne pas le subir ; c'est ce
  type d'info que je dois mettre dans l'assistant pour les nouvelles fonctions des agents ; et c'est évidemment un tronc
  commun et une spécialisation par marque (client) » ;
- précisions : « part du CA du mois ; mail au dirigeant du client ; mail au dirigeant du sous-client (si magasin
  franchisé) ».

Le pourquoi, tel qu'il ressort : aujourd'hui, créer un client se fait en ligne de commande sur le serveur, et régler un
poste se fait onglet par onglet, sans fil conducteur. Le PDG veut que l'exploitant (lui) et le dirigeant de chaque client
fassent eux-mêmes ces gestes, guidés, sans passer par un développeur, et qu'un savoir-faire (une fonction comme
l'alerte B2B) écrit une fois serve à tous les clients, chacun l'ajustant à sa marque.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**

1. **Assistant « Nouveau client »** (l'exploitant, dans la console) : le client, ses sociétés, son dirigeant, son
   budget, sa langue ; un résumé ; « créer ».
2. **Assistant « Bienvenue »** (le dirigeant, à sa première connexion) : ses connexions, son équipe, les agents qu'il
   active ; il peut l'interrompre et le reprendre.
3. **Assistant « Adapter un agent »** (le dirigeant pour son client ; l'exploitant pour le tronc commun) : ce que l'agent
   surveille (ses questions, ses fonctions), ce qui compte le plus (poids), son rapport (sections), un aperçu avec les
   vraies données, « enregistrer ».
4. **Une fonction d'agent** se décrit dans l'assistant : quand, ce qu'il lit, la condition, magasin par magasin ou pour
   le client, l'action, les destinataires, le message.
5. **Tronc commun et spécialisation** : chaque métier a ses fonctions types (le tronc, tenu par l'exploitant) ; chaque
   client les active, les règle ou en ajoute (sa spécialisation).
6. **Une page « Que veux-tu faire ? »** dans chaque espace (console de l'exploitant, back office du client) : toutes les
   actions possibles, chacune ouvre son assistant ou la section qui existe déjà.

**Non-objectifs**

- Créer un métier nouveau : le catalogue des 12 métiers reste commun (la conception du socle, 5.1). On adapte un métier,
  on lui ajoute des fonctions ; on n'en invente pas.
- Régler par la conversation (« dis à Troop de… ») : écarté pour ce projet (approche B, section 4) ; la porte reste
  ouverte (approche C).
- L'exploitant qui règle les connexions ou les clés d'un client à sa place : l'accès support reste en lecture seule et
  journalisé (la conception du socle, 5.6).

**Anti-objectifs** (ce qui serait un échec même si ça marche)

- Une clé qui passe par une conversation, un mail, un journal ou une réponse au navigateur.
- Un mail ou un SMS qui part sans qu'une personne du client l'ait réglé à l'avance (la fonction est active parce que
  le dirigeant l'a activée).
- Une modification du tronc qui écrase ce qu'un client a réglé lui-même.
- Un client qui voit la spécialisation, les données ou les destinataires d'un autre.
- Un écran chargé : piles de badges, paragraphes d'explication (règle du PDG : tableau compact, la couleur du texte
  porte l'état, l'explication au survol ou en pied).
- Un écran changé sans capture « avant », maquette « après » et accord du PDG.

## 3. Ce qui existe aujourd'hui (et que les assistants réutilisent)

- **Créer un client** : `bin/plateforme.php client-creer <nom> <slug> [<téléphone du dirigeant>]` (lot 2) ; le téléphone
  est exigé dès qu'un autre client est actif. Les connexions : `bin/connexion.php`. Aucun écran.
- **Le back office d'un client** (`public/admin/`) : sections Accès, Personnes, Budget, Postes, Rapports… ; chaque poste a
  sa page à 9 onglets (Résumé, Ce qu'il sait faire, 1. Questions et contrôles, 2. Scoring, 3. Ses 5 humeurs, Fiche,
  Formation, Rapport, Historique). Chaque changement s'enregistre tout de suite.
- **Les contrôles automatiques** (`src/controles_auto.php`) : une question oui / non d'un poste ; la route qui y répond
  (cockpit ou Social, en lecture) ; le chiffre lu (un chemin dans la réponse, ou un comptage) ; une règle
  (= ≠ > ≥ < ≤ vide non_vide contient) ; magasin par magasin (route avec `{shop}` ou une liste groupée) ; chaque jour à
  HH:MM ou avec le rapport du poste ; SI OUI / SI NON : rien, une notification dans Troop, ou un SMS, au PDG, au
  franchisé du magasin ou à un numéro ; une même alerte une fois par jour et par magasin ; sans Claude (rien ne coûte).
- **Les personnes** : téléphone, profil (PDG, consultant, franchisé), magasins, fonctions en plus ou en moins, budget.
  Pas d'adresse mail.
- **Les sociétés et magasins du client** (`ai_tro_societes`, `ai_tro_magasins`, lot 2) ; le franchisé d'un magasin =
  la personne de profil franchisé rattachée à ce magasin.
- **La version 0 neutre des postes** (lot 4 de la conception du socle) : le socle reçoit une version neutre de chaque
  métier, dont les nouveaux clients partent ; la version d'aujourd'hui devient celle du client n°1.

## 4. Approches

- **A. Des écrans pas à pas dans le back office** (choisie). Chaque assistant est une suite courte d'écrans, un geste par
  écran, un résumé puis « enregistrer ». Précis, prévisible, sans coût de Claude ; les clés se saisissent dans un champ
  chiffré ; chaque écran se valide sur maquette. Limite : chaque nouvelle action demande son assistant.
- **B. Tout par la conversation avec Troop** : écartée. Impossible pour les clés (jamais dans une conversation), donc
  pour créer un client ou brancher ses connexions ; chaque réglage coûte des appels à Claude ; résultat moins prévisible.
- **C. A, plus Troop qui ouvre le bon assistant prérempli** : plus tard, sans rien refaire (la formation des postes sait
  déjà proposer des changements au modèle d'un poste).

Choix du PDG : A. Il ne l'a pas dit en toutes lettres ; il a répondu « c'est ce type d'info que je dois mettre dans
l'assistant », ce que la conversation a pris pour A, sans objection de sa part.

## 5. Ce qui est décidé

### 5.1 Deux espaces, deux portes d'entrée

- **La console de l'exploitant** (lot 3 de la conception du socle) : sa page « Que veux-tu faire ? » — créer un client,
  régler un budget, voir la consommation, suspendre, ouvrir un accès support, tenir le tronc commun des métiers.
- **Le back office du client** : sa page « Que veux-tu faire ? » — compléter la mise en route (Bienvenue), adapter un
  agent, ajouter une personne, brancher une connexion, régler le budget de son équipe, les autres réglages existants.
  Chaque action ouvre son assistant, ou la section d'aujourd'hui quand un assistant n'apporte rien.

### 5.2 Assistant « Nouveau client » (l'exploitant)

1. Le client : nom, identifiant court (slug), langue par défaut (fr, pl, en, nl).
2. Ses sociétés : nom et genre (réseau, ERP, autre) ; au moins une.
3. Son dirigeant : nom et téléphone (exigé, comme la ligne de commande du lot 2 ; normalisé comme à la connexion).
4. Son budget du mois.
5. Résumé, « créer » : le client, ses sociétés, son dirigeant (personne de profil PDG, son numéro dans `acces.pdg`),
   la graine de son caractère.

Le dirigeant se connecte ensuite par SMS (lot 3) et trouve l'assistant « Bienvenue ».

### 5.3 Assistant « Bienvenue » (le dirigeant)

1. Ses connexions : TF Buddy par le protocole quand il existera ; sinon son système à la main (Swagger / OpenAPI, adresse,
   authentification, clé ; la conception du socle, 5.4) ; son compte SMS ; son compte mail (5.6).
2. Son équipe : les personnes, leur profil, leurs magasins.
3. Ses agents : lesquels il active ; chacun part du tronc commun.
4. Fin : ce qui reste à faire, en une liste courte.

Chaque étape s'enregistre en avançant ; il peut s'arrêter et reprendre là où il en était ; l'assistant ne revient plus
une fois fini, mais chaque étape reste accessible depuis « Que veux-tu faire ? ».

### 5.4 Assistant « Adapter un agent »

Pour un métier (exemple : le community manager, le directeur financier) :

1. **Ce qu'il surveille** : ses questions et ses fonctions (5.5), cochées ou non, une ligne par fonction ; « + une
   fonction » ouvre son assistant.
2. **Ce qui compte le plus** : le poids de chaque question dans son humeur (le scoring d'aujourd'hui).
3. **Son rapport** : les sections, dans l'ordre (le modèle de rapport d'aujourd'hui).
4. **Aperçu** : le rapport et le résultat de chaque fonction, calculés avec les vraies données du client, sans rien
   envoyer.
5. **Enregistrer.**

Les onglets de la page du poste restent pour le réglage fin.

### 5.5 Une fonction d'agent

C'est la forme générale du contrôle automatique d'aujourd'hui. L'assistant la décrit en un écran par question :

- **Quand** : chaque jour à HH:MM, chaque semaine (jour, heure), chaque mois (jour, heure), ou avec le rapport du poste.
- **Ce qu'il lit** : une ou deux données d'une connexion du client (une route de sa bibliothèque d'API, comme
  aujourd'hui), pour le client entier ou magasin par magasin.
- **La condition** : celles d'aujourd'hui, plus **une part** : donnée A divisée par donnée B, en %, comparée à un seuil.
  Exemple : le CA B2B du mois divisé par le CA du mois, supérieur à 30 %.
- **L'action** : rien, une notification dans Troop, un SMS, **un mail**.
- **Les destinataires** : le dirigeant du client ; **le dirigeant du sous-client**, c'est-à-dire le franchisé du magasin
  quand le magasin est franchisé (un magasin sans franchisé ne reçoit rien à ce titre) ; un numéro ou une adresse
  donnés.
- **Le message** : un texte écrit dans l'assistant, avec les chiffres insérables (la part, le montant, le magasin, le
  mois).
- **Une fois par période** : une même alerte (fonction, magasin, période) ne part qu'une fois.
- Sans Claude, comme aujourd'hui : rien ne coûte à chaque passage.

L'exemple du PDG, réglé :

```
Agent : Directeur financier — Fonction : « Alerte B2B et trésorerie »
  Quand    : chaque mois, le 1er à 08:00, sur le mois écoulé
  Lit      : CA B2B du mois ÷ CA du mois, magasin par magasin
  Si       : part > 30 %
  Alors    : un mail au dirigeant du client, et au franchisé du magasin s'il y en a un
  Message  : « Le B2B de {magasin} fait {part} du CA de {mois}. Tout va bien côté trésorerie ?
               As-tu les produits financiers pour ne pas le subir ? »
```

Décisions du constructeur, prises à la relecture (à corriger par le PDG s'il le veut) :

- **Une fonction est le contrôle automatique d'aujourd'hui, élargi** (pas un objet à côté) : les contrôles existants
  deviennent des fonctions ; une fonction garde ses deux branches SI OUI / SI NON (l'une peut être « rien ») et, si elle
  est une question du poste, son poids dans l'humeur (poids 0 = hors humeur). L'étape 2 de « Adapter un agent » ne
  montre que les fonctions qui ont un poids.
- **Une donnée du tronc est une donnée nommée** (« CA B2B du mois », « CA du mois »), pas une route : le tronc dit, par
  type de connexion (le cockpit aujourd'hui, le protocole TF Buddy demain), quelle route la donne ; un client sur un
  autre système relie lui-même la donnée à une route de sa bibliothèque dans l'assistant. Tant qu'une donnée d'une
  fonction n'est pas reliée, la fonction ne peut pas être activée, et l'écran dit laquelle manque.
- Pour le client n°1, la donnée existe : le cockpit calcule déjà la part B2B des ventes (`consultant/src/ventes_pro.php`
  de consultant_BO, d'après les tickets du panel) ; la route qui la rend par magasin et par mois est à vérifier, et à
  ajouter dans consultant_BO au lot 4 si elle manque.

### 5.6 Le mail

Troop n'envoie pas de mail aujourd'hui. Comme les SMS métier (la conception du socle, 5.6), les mails partent du
**compte mail du client**, saisi comme une connexion (clé chiffrée, jamais renvoyée au navigateur), avec son nom
d'expéditeur. Sans ce compte, l'action « mail » n'apparaît pas. Les personnes reçoivent une adresse mail (facultative),
saisie dans « Nouveau client » pour le dirigeant, dans l'étape équipe de « Bienvenue » et dans la section Personnes pour
les autres ; une personne sans adresse ne reçoit pas de mail : l'aperçu le dit, l'activation reste possible, et chaque
envoi manqué s'écrit dans le journal de la fonction. Les réponses vont à l'adresse de réponse de la connexion mail du
client (par défaut son adresse d'expéditeur), jamais à Trooper.

### 5.7 Tronc commun et spécialisation

- **Le tronc** : pour chaque métier du catalogue, ses fonctions types, ses questions, son rapport, avec leurs valeurs par
  défaut (l'alerte B2B à 30 %). Il est tenu par l'exploitant, dans sa console, avec le même assistant « Adapter un
  agent ». Il part de la version 0 neutre du lot 4.
- **La spécialisation** : chaque client active ou coupe une fonction du tronc, change ses réglages (seuil, destinataires,
  source, texte, heure), ou ajoute ses propres fonctions.
- **Ce que le tronc couvre** : tout le métier (fiche, questions et fonctions, échelle des humeurs, rapport). L'unité
  suivie est chaque fonction, chaque section du rapport, et la fiche et l'échelle des humeurs chacune d'un bloc. La
  configuration d'aujourd'hui du client n°1 devient sa spécialisation ; le tronc part de la version 0 neutre (lot 4).
- **L'aperçu du tronc** (l'exploitant n'a pas de client) : avec des valeurs d'exemple, ou sur un client choisi à travers
  un accès support ouvert, en lecture seule et journalisé.
- **Quand le tronc change** (choix du PDG, 04/12/2026 : « B, comme tu recommandes ») :
  - ce qui change **ce qui est envoyé** (le texte, les destinataires, le seuil, la condition, l'action, le moment) n'est
    jamais appliqué tout seul à une fonction active : le client voit, sobrement, qu'une nouvelle version du tronc existe,
    la compare à la sienne et l'adopte d'un clic ; tant qu'il ne l'a pas adoptée, sa fonction envoie ce qu'il a vu ;
  - ce qui ne change pas l'envoi (le nom de la fonction, son ordre, son texte d'aide) suit le tronc tout seul ;
  - une fonction coupée et jamais réglée suit le tronc en entier (elle n'envoie rien) ; l'activer fige la version qu'il
    voit à ce moment-là ;
  - une fonction nouvelle du tronc arrive coupée chez les clients existants : rien ne part sans qu'ils l'activent.

### 5.8 Règles communes à tous les assistants

- Les quatre langues des écrans (fr, pl, en, nl) ; la voix et les agents restent en français (la conception du socle).
- Le message d'une fonction est écrit par celui qui la règle, dans sa langue ; Trooper ne le traduit pas.
- Chaque écran : peu de texte, pas de badges empilés, un résumé avant d'enregistrer.
- Avant chaque écran : capture « avant » (quand l'écran existe) et maquette « après », accord du PDG.
- Les droits : un assistant n'offre que ce que la personne peut faire (profil, fonctions) ; « Nouveau client » et le
  tronc commun sont à l'exploitant seul.

## 6. Place dans les lots

- **Lot 3** (connexion par SMS, console, quatre langues, thème) : la page « Que veux-tu faire ? » des deux espaces,
  « Nouveau client », « Bienvenue » (étapes équipe et agents ; l'étape connexions affiche ce qui existe).
- **Lot 4** (les connexions, la version 0 neutre) : l'étape connexions de « Bienvenue », la connexion mail, « Adapter un
  agent », les fonctions (part, mail, destinataires, quand), le tronc commun et la spécialisation.

## 7. Laissé au constructeur

- La forme des données du tronc et de la spécialisation (une seule table avec le client 0 pour le tronc, ou deux), tant
  que la garde des requêtes reste stricte et que 5.7 tient.
- Le fournisseur du mail (SMTP ou l'API d'un service) et la forme de la connexion mail.
- Le découpage des écrans au-delà de ce qui est dit ici ; il se fixe sur les maquettes.
- Les noms des routes et des fonctions du code.
