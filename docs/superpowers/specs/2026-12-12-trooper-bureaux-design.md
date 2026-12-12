# Trooper : les demandes de bureau et leur onboarding (assistant Commercial)

Date : 12/12/2026. Demandé par le PDG de L'Atelier by. Statut : conception à valider, maquette à suivre.

## Intention

L'Atelier by livre des bureaux (traiteur entreprises). Les demandes arrivent par les
formulaires de publicité Meta (Facebook, Instagram) et par un formulaire de page
d'atterrissage. Aujourd'hui rien ne les recueille dans Trooper : une demande payée en
publicité peut rester sans réponse.

Le PDG veut que l'assistant Commercial :

1. récupère ces demandes ;
2. les donne au bon magasin, selon les codes postaux de sa zone de chalandise ;
3. guide le franchisé dans l'onboarding du bureau, avec l'assistant ;
4. passe le bureau au statut « En ligne » à la fin : il est client actif, ses livraisons
   commencent.

Succès : aucune demande perdue, chaque demande au bon franchisé sans que le siège ait à
trier, et un bureau signé passé « En ligne » sans oubli d'étape.

## Ce qui est décidé (par le PDG, dans la conversation)

- Sources : formulaire Meta et formulaire de page d'atterrissage.
- Répartition : par les codes postaux de la zone de chalandise de chaque magasin.
- L'onboarding est mené par le franchisé, dans son espace, avec l'assistant.
- « En ligne » est un statut (client actif), pas un accès de commande pour le bureau.
- Lecture des demandes Meta : toutes les 15 minutes (pas de webhook Meta).
- Les formulaires Meta du PDG ont le code postal obligatoire : la répartition par zone
  vaut pour Meta comme pour la page d'atterrissage (réponse du PDG, 12/12/2026). Une
  demande Meta sans code postal reste possible (ancien formulaire) et va au siège.
- La maquette, avec ses captures, est validée avant tout code.

## Non-buts

- Pas d'accès de commande pour le bureau, ni de compte client en ligne.
- Pas de webhook Meta (possible plus tard si 15 minutes s'avèrent trop longues).
- Pas d'outil intermédiaire (Zapier, Make).
- Pas de construction de la page d'atterrissage elle-même : on fournit l'adresse de
  réception et un exemple de formulaire à coller (mon choix, voir « Choix à vérifier »).
- Pas de réponse automatique au prospect, pas d'e-mail parti sans une personne.
- Pas d'appel à Claude pour récupérer ou répartir : c'est mécanique, sans crédit consommé.

## Anti-buts (échec même si « ça marche »)

- Une demande perdue, ou lue deux fois et devenue deux bureaux.
- Un franchisé qui voit les demandes d'un autre magasin.
- Une demande qui disparaît : on ne supprime jamais, on classe avec un motif.
- Un bureau « En ligne » sans devis accepté ni livraison planifiée.
- Une coordonnée de prospect qui sort ailleurs que dans l'espace du magasin concerné et
  du siège (journal, export, page d'un autre client).

## Contraintes (celles du projet, inchangées)

- Aucun tiret cadratin (U+2014) dans les textes de l'interface ni dans les littéraux.
- Style Trooper « Apple minimal » : marine #1B1F4B, jaune #FFC933, lavande, beige ;
  Baloo 2 et Work Sans ; rectangles arrondis, jamais de pilules ; un seul bouton jaune
  par écran ; Troop petit.
- Quatre langues (fr, pl, en, nl) ; pas de collision ni de débordement sur bureau
  1280 px et iPhone 13, y compris en pl et nl.
- Droits existants : `utiliser` pour travailler, `valider` pour les passages qui
  engagent (ici : passer « En ligne », classer une demande).
- Base : les deux schémas (MySQL et SQLite) et une migration `*_pret` idempotente.
- Montants en centimes, comme les devis.

## Comment c'est fait aujourd'hui (ce sur quoi on s'appuie)

- Une marque appartient au siège ; chaque magasin a un exploitant (le franchisé), qui a
  son propre espace Trooper (`agenci_marques.php`, `wsm_ai_magasins.firma_id`).
- Les magasins ont une adresse, un code postal, une ville, un pays ; pas de zone.
- Les pages Facebook de la marque et des magasins sont déjà reliées, avec une clé chiffrée
  (`agenci_pages_fb.php`, `wsm_ai_pages_fb`), pour la vérification des publications.
- L'assistant Commercial a les onglets Accueil, Imprimés et catalogues, Devis, Historique.
- Les devis (lot 1 livré) ont des clients (`wsm_ai_clients`) et des états : brouillon,
  prêt, envoyé, accepté, refusé.
- Le planificateur tourne chaque minute (`zegar.php`, lancé par cron).
- Le back office des boutiques a déjà des zones de chalandise (`wsm_catchment` : codes
  postaux par point de vente, « exclusive »). Trooper n'y est pas relié : modèle à
  imiter, pas à réutiliser.

## Approches considérées

1. **Lecture toutes les 15 minutes avec la clé de page déjà reliée (retenue).** Le
   planificateur lit les formulaires de chaque page reliée, puis leurs demandes depuis la
   dernière lecture. Rien à faire valider chez Meta. Coût : au plus 15 minutes d'attente,
   et chaque page doit être reliée une nouvelle fois pour ajouter l'autorisation de lire
   les demandes.
2. **Meta prévient à chaque demande (webhook).** Immédiat, mais il faut une application
   Meta validée (des semaines), une adresse publique signée, et quand même la lecture de
   rattrapage. Écartée pour ce projet.
3. **Outil intermédiaire (Zapier, Make).** Moins de code, mais un abonnement, un réglage
   par franchisé, et les coordonnées passent par un tiers. Écartée.

Le PDG a choisi l'approche 1.

## Le parcours

### 1. La zone de chalandise d'un magasin

Sur la page Magasins (côté siège, propriétaire de la marque), chaque magasin reçoit une
zone : une liste de codes postaux. Saisie libre, séparée par des virgules ou des retours
à la ligne ; un préfixe suivi de `*` couvre une plage (`13*`).

- Les codes se normalisent : majuscules, sans espace ni tiret (`00-950` devient `00950`,
  `1012 AB` devient `1012AB`).
- Si deux magasins de la même marque couvrent le même code, l'écran le signale à
  l'enregistrement (il n'empêche pas d'enregistrer).
- Le franchisé voit la zone de son magasin, sans pouvoir la modifier (mon choix).

### 2. L'arrivée d'une demande

Trois entrées, une seule boîte :

- **Meta** : toutes les 15 minutes, pour chaque page reliée de la marque et de ses
  magasins qui a l'autorisation de lire les demandes. Chaque demande Meta a un
  identifiant : lue deux fois, elle n'est écrite qu'une fois.
- **Page d'atterrissage** : une adresse de réception publique, propre à la marque
  (identifiant public, pas secret). Elle accepte un envoi de formulaire ou du JSON,
  refuse les robots (champ piège), limite les envois par adresse IP (5 par heure, comme
  le formulaire Franchise Buddy) et exige la case d'accord (RGPD).
- **Saisie à la main** : une personne du magasin ou du siège ajoute une demande reçue par
  téléphone ou par e-mail.

Champs retenus : société, contact, e-mail, téléphone, code postal, ville, nombre de
personnes, message, source, date de réception. Les réponses Meta brutes sont gardées
avec la demande, pour ne rien perdre d'une question ajoutée au formulaire.

### 3. La répartition

- Exactement un magasin de la marque couvre le code postal : la demande lui est donnée,
  sans intervention.
- Aucun magasin, plusieurs magasins, ou code postal absent ou illisible : la demande va
  dans « Demandes à relier », chez le siège, avec la raison (« hors zone », « deux
  magasins », « code postal manquant »). Le siège choisit le magasin ; le choix est
  journalisé.
- Une demande Meta venue de la page d'un magasin suit quand même la règle du code
  postal (mon choix : la publicité d'un magasin peut toucher la zone d'un voisin) ;
  sans code postal, elle va à ce magasin.

### 4. L'onboarding (chez le franchisé)

L'assistant Commercial reçoit un onglet **Bureaux**, avec trois listes : Demandes
reçues, En onboarding, En ligne. Une demande reçue se « commence » ; elle passe alors
par cinq étapes, dans l'ordre, chacune visible et cochée :

1. **Fiche** : la fiche client se remplit depuis la demande (société, contact, adresse,
   nombre de personnes) ; le franchisé complète (TVA, adresse de facturation). C'est un
   client du module Devis (`wsm_ai_clients`) rattaché au magasin.
2. **Devis** : un devis est créé avec l'assistant Devis, prérempli avec ce client et le
   magasin. L'étape est faite quand un devis est lié.
3. **Accord** : faite quand le devis lié est « accepté » (état du module Devis).
4. **Livraison** : jours de livraison, créneau, adresse et accès (étage, code, quai),
   contact sur place, date de première livraison.
5. **En ligne** : un bouton, réservé au droit `valider`, possible seulement quand les
   étapes 1 à 4 sont faites. Le bureau passe dans la liste « En ligne » du magasin.

Une demande qui n'aboutit pas se **classe** (droit `valider`), avec un motif : pas
intéressé, hors budget, doublon, injoignable, autre. Elle reste lisible et peut être
rouverte.

### 5. Ce que voit le siège

- La liste « Demandes à relier » de sa marque, complète.
- Un tableau par magasin : nombre de demandes reçues, en onboarding, en ligne, classées,
  et le délai moyen entre réception et « Commencer ». Pas les coordonnées des prospects
  déjà donnés à un franchisé (mon choix, voir « Choix à vérifier »).

### 6. Signalement

L'accueil de l'assistant et l'onglet Bureaux montrent le nombre de demandes reçues non
commencées. Une demande non commencée après 24 heures est marquée « en attente » (mon
choix). Pas d'e-mail ni de SMS dans ce projet.

## Lots

- **Lot 1** : zones de chalandise ; réception de la page d'atterrissage et saisie à la
  main ; répartition ; « Demandes à relier » chez le siège ; onglet Bureaux et ses cinq
  étapes ; statut « En ligne » ; classement ; tableau du siège.
- **Lot 2** : lecture Meta toutes les 15 minutes ; nouvelle liaison des pages avec
  l'autorisation de lire les demandes ; état de la lecture par page (dernière lecture,
  erreur).

(Mon choix : le lot 1 est utilisable seul, par la page d'atterrissage et la saisie ; la
lecture Meta dépend d'une nouvelle liaison des pages et se teste à part.)

## Choix à vérifier par le PDG (pris par défaut)

- La page d'atterrissage elle-même n'est pas construite ; on fournit l'adresse et un
  exemple de formulaire.
- Le siège ne voit pas les coordonnées des prospects donnés à un franchisé, seulement
  les chiffres.
- Une demande venue de la page Facebook d'un magasin suit quand même le code postal.
- Le franchisé ne modifie pas la zone de son magasin.
- Une demande non commencée est « en attente » au bout de 24 heures.
- Meta passe au lot 2.

## Précisions après relecture (mes choix, sauf mention)

- **Plusieurs magasins par franchisé** : un franchisé peut exploiter plusieurs magasins
  (`wsm_ai_magasins.firma_id`). Il voit les demandes de tous ses magasins, avec un filtre
  par magasin ; jamais celles d'un magasin qu'il n'exploite pas.
- **Le bureau** est une fiche client du module Devis plus un dossier d'onboarding (la
  demande, ses étapes, ses dates). Les informations de livraison sont gardées dans ce
  dossier, pour l'équipe du magasin ; aucun autre système ne les lit dans ce projet.
- **Doublons** : à l'arrivée, une demande dont l'e-mail ou le téléphone existe déjà dans la
  marque depuis 90 jours est marquée « doublon possible », avec un lien vers l'autre.
  Rien n'est classé tout seul.
- **Réaffecter** : le siège peut changer le magasin d'une demande tant qu'elle n'est pas
  commencée. Le franchisé peut la « rendre au siège » (hors de sa zone, par exemple)
  tant qu'elle n'est pas commencée, avec un motif.
- **Rouvrir** une demande classée la remet à l'étape où elle était.
- **Droits** : saisir et faire avancer une demande demande `utiliser` ; classer, rouvrir
  et passer « En ligne » demandent `valider`. Le siège lit le détail des demandes à
  relier ; il n'agit pas dans l'onboarding d'un magasin.
- **Zone modifiée plus tard** : les demandes déjà données ne bougent pas.
- **RGPD** : « on ne supprime jamais » vaut pour le travail courant. Sur demande de la
  personne, une demande s'anonymise (droit `valider`) : coordonnées effacées, la ligne
  et ses chiffres restent. Pas de durée de conservation automatique dans ce projet
  (à fixer par le PDG s'il en veut une).
- **Page d'atterrissage** : en plus du champ piège et de la limite par IP, chaque marque
  déclare les adresses de sites autorisées à envoyer (contrôle de l'origine).
- **Meta, lot 2** : la nouvelle liaison réutilise les pages déjà reliées
  (`wsm_ai_pages_fb`) en demandant l'autorisation en plus ; la vérification des
  publications continue. Une demande Meta est identifiée par son numéro Meta, unique :
  lue depuis la page de la marque et depuis celle d'un magasin, elle n'est écrite
  qu'une fois. Une demande venue de la page d'un magasin appartient à la marque de ce
  magasin.

## Laissé au constructeur

- Le nom des tables et colonnes, et si la zone est une colonne des magasins ou une table.
- La correspondance des champs Meta (noms standard et questions personnalisées).
- Le format exact de la réponse de l'adresse de réception.
- La présentation du tableau du siège, dans le style existant.

## Suite

1. Maquette des écrans, avec captures bureau et iPhone en fr, pl, en et nl, validée par
   le PDG.
2. Plan du lot 1, puis exécution.
