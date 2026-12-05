# Maquettes du lot 4 : connexions, API, compte mail, « Adapter un agent », « Une fonction », tronc commun (avant / après)

05/12/2026. Les « Step 0 : Écran » des Tasks 1, 3, 5, 9 et 10 du plan
`docs/superpowers/plans/2026-12-04-trooper-socle-04-connexions.md`, faits ensemble, à faire valider par le PDG en une fois
avant la Task 1. Même méthode et même forme que le lot 3 (`../lot3/`, validé « telles quelles, choix compris »).

- **Avant** : captures de l'appli d'aujourd'hui (le lot 3 livré), lancée en local comme le font les tests : `php -S
  127.0.0.1:18968` sur `trooper/public`, base SQLite et données hors du dépôt (`tr_test_config` de
  `trooper/tests/outils_test.php`), garde stricte, sans synchro ; puis les connexions du groupe semées vers le faux cockpit
  des tests (`tests/faux_cockpit.php`, port 18969 ; `tr_test_semer_connexions`) pour les pages des postes. Le client
  d'exemple Ola Flora, son dirigeant Jan Kowalski et une franchisée (Anna Nowak), Bienvenue arrêté avant sa fin (deux
  étapes faites) ; un exploitant d'essai pour la console. Rien n'y est retouché. Les chiffres viennent de ces données
  d'essai : 12 agents actifs sur 12, « 4 branchées » (cockpit, Marketing, Social, Landing semés), un numéro +32.
- **Après** : `maquette.html` (`?e=<écran>` ; sans paramètre, la liste des écrans), sur les vraies feuilles livrées au
  lot 3 : `public/admin/admin.css` pour le back office, `public/console/console.css` pour la console (choisie par le nom de
  l'écran, `console-` et `tronc-`), plus `lot4.css` pour ce qu'elles n'ont pas (le thème Trooper neutre dans son `:root`,
  les tableaux compacts, les états en couleur de texte, les curseurs de poids, les sections glissées, les champs
  insérables, la comparaison de versions). Données d'exemple, numéros, adresses et clés factices (`••••6789`), aucune
  personne réelle, aucune marque ni couleur de L'Atelier By ou de TF Buddy (sauf la ligne réservée « TF Buddy », grisée).
- **Avant / après côte à côte** : `avant-apres.html?e=<écran>`, pour les seuls écrans qui existent aujourd'hui.
- **Planches** : `planches.html?p=<planche>`, un parcours par image (les rendus `-bureau` et les avant / après).
- Rendu Playwright (Chromium) : `node rendre.js` (tout : écrans, avant / après, planches ; `node rendre.js <écran…>` pour
  quelques écrans), lu en `file://`, sans serveur. `-bureau` = 1280 px de large, x2, page entière ; `-iphone13` =
  l'iPhone 13 de Playwright, page entière.
- Règles du PDG appliquées : écrans sobres, peu de texte, petits tableaux compacts ; un état se dit par la couleur de son
  texte (vert réussi, rouge refusé, ambre à faire ou manquant), sans badge ni pastille ajoutés ; ni pilule ni disque
  (boutons, champs, bascules, cases, curseurs : coins de 6 à 8 px) ; assistants : un geste par écran, « Étape n sur m »
  et la barre comme Bienvenue, un résumé avant « Enregistrer », rien d'offert que la personne ne puisse faire ; aucun tiret
  cadratin dans un texte d'écran.

## Avant (captures)

- `avant-back-office-*.png` (Task 10, Step 0) : « Que veux-tu faire ? » du back office, deux tuiles et la carte « Terminer
  la mise en route ».
- `avant-bienvenue-connexions-*.png` (Task 10, Step 0) : Bienvenue 1 sur 4, les connexions en lecture seule (rien de
  branché à ce moment).
- `avant-bienvenue-fin-*.png` (Task 10, Step 0) : Bienvenue 4 sur 4, la fin et ce qui reste (rien : le mail n'existe pas).
- `avant-acces-*.png` (Task 3 ; Task 2) : « Accès », la matrice « Fonctions par profil », toutes les fonctions, même
  celles dont la connexion manque.
- `avant-console-*.png` (Task 10, Step 0) : « Que veux-tu faire ? » de la console, trois tuiles.
- `avant-poste-questions-*.png` (Task 9, Step 0) : la page du directeur financier, onglet « Questions et contrôles ».
- `avant-poste-rapport-*.png` (Task 9, Step 0) : la même page, onglet « Rapport ».
- `avant-poste-controles-*.png` (Task 9, Step 0) : les contrôles d'aujourd'hui (oui / non par magasin, leur colonne
  « Alerte » : notification ou SMS), sur la page du contrôle qualité qui en a. Il n'y a plus d'onglet « Contrôles » à part :
  depuis le 29/11, questions et contrôles sont dans un seul tableau.
- `avant-poste-nouvelle-question-*.png` (Task 9, Step 0) : « Nouvelle question », l'assistant d'aujourd'hui (sept onglets
  dans une fenêtre), ouvert sur la sorte oui / non.

## Après (maquettes)

- `bo-accueil-*.png` (Task 10, Step 0) : « Que veux-tu faire ? » du back office, avec « Adapter un agent » et « Brancher une
  connexion » ; « Connexions » dans le rail et dans les réglages.
- `connexions-1-tableau-*.png` (Task 1, Step 0 ; Tasks 3, 5) : l'écran « Connexions », une ligne par connexion (cockpit,
  GitHub, SMS, compte mail, trois API saisies à la main, dont une refusée et une jamais essayée), la ligne TF Buddy grisée.
- `connexions-2-ajouter-*.png` (Task 1, Step 0) : « Ajouter », le choix du type.
- `connexions-3-modifier-*.png` (Task 1, Step 0) : modifier le cockpit (adresse de l'API, adresse de la Formation, jeton
  vide = garder l'ancien).
- `connexions-4-compte-mail-*.png` (Task 5, Step 0) : le formulaire « Compte mail », essai réussi.
- `connexions-5-vues-depots-*.png` (Task 3, Step 0) : l'onglet « Vues dans vos dépôts », les suggestions et « Brancher ».
- `api-1-description-*.png` à `api-6-resume-*.png` (Task 3, Step 0) : « Ajouter une API » en six écrans, avec Caisse Nova :
  sa description, adresse de base et clé, les opérations permises, l'essai, qui y a droit, le résumé.
- `api-1b-illisible-*.png` (Task 3, Step 0) : le message d'un Swagger illisible.
- `acces-fonctions-*.png` (Task 3 ; Task 2) : « Accès », les fonctions des connexions branchées, puis une ligne par API.
- `agent-0-choisir-*.png` (Task 9, Step 0) : « Adapter un agent », quel agent.
- `agent-1-surveille-*.png` (Task 9, Step 0) : écran 1 sur 5, ce qu'il surveille (le directeur financier d'Ola Flora).
- `agent-1b-nouvelle-version-*.png` (Task 9, Step 0 ; Task 8) : la comparaison « nouvelle version », « Adopter ».
- `agent-2-poids-*.png` (Task 9, Step 0) : écran 2 sur 5, ce qui compte le plus.
- `agent-3-rapport-*.png` (Task 9, Step 0) : écran 3 sur 5, son rapport, une section en train d'être glissée.
- `agent-4-apercu-*.png` (Task 9, Step 0) : écran 4 sur 5, l'aperçu avec les données de novembre, rien n'est envoyé.
- `agent-5-enregistrer-*.png` (Task 9, Step 0) : écran 5 sur 5, enregistrer.
- `fonction-1-quand-*.png` à `fonction-7-resume-*.png` (Task 9, Step 0 ; Tasks 5, 6, 7) : « Une fonction » en sept
  écrans, l'alerte B2B du PDG réglée : quand, ce qu'il lit, la condition, l'action, les destinataires, le message, le
  résumé.
- `fonction-2b-relier-*.png` (Task 9, Step 0 ; Task 7) : écran 2, une donnée non reliée qu'on relie (Piwarnia Warka, sans
  cockpit, par son API Kasa Plus).
- `bienvenue-1-connexions-*.png` (Task 10, Step 0) : Bienvenue 1 sur 4, les connexions en saisie, rien de branché.
- `bienvenue-1b-connexions-branchees-*.png` (Task 10, Step 0) : la même étape, une API et le compte SMS branchés et
  essayés.
- `bienvenue-4-fin-*.png` (Task 10, Step 0) : Bienvenue 4 sur 4, « Aucun compte mail » et « Donnée non reliée » dans ce
  qui reste.
- `console-accueil-*.png` (Task 10, Step 0) : « Que veux-tu faire ? » de la console, avec « Tronc commun ».
- `tronc-1-metiers-*.png` (Task 9, Step 0 ; Task 8) : « Tronc commun », les douze métiers.
- `tronc-2-metier-*.png` (Task 9, Step 0 ; Task 8) : un métier (directeur financier), ses unités, leurs versions, où en
  sont les clients.
- `tronc-3-surveille-*.png` (Task 9, Step 0 ; Task 8) : les mêmes écrans qu'« Adapter un agent », sur le tronc.
- `tronc-4-apercu-exemple-*.png` (Task 9, Step 0 ; Task 7) : l'aperçu avec les valeurs d'exemple des données nommées.
- `tronc-5-apercu-client-*.png` (Task 9, Step 0 ; Task 8) : l'aperçu sur un client, par l'accès support en lecture seule.
- `tronc-6-enregistrer-*.png` (Task 9, Step 0 ; Task 8) : enregistrer une version, et ce qui se passe chez chaque client.

## Avant / après

- `bo-accueil-avant-apres-bureau.png` (Task 10) : deux tuiles, puis quatre.
- `bienvenue-1-connexions-avant-apres-bureau.png` (Task 10) : l'étape connexions, en lecture seule puis en saisie.
- `bienvenue-4-fin-avant-apres-bureau.png` (Task 10) : la fin, sans puis avec le compte mail et les données non reliées.
- `acces-fonctions-avant-apres-bureau.png` (Task 3) : la matrice, toutes les fonctions puis celles des connexions
  branchées et une ligne par API.
- `console-accueil-avant-apres-bureau.png` (Task 10) : trois tuiles, puis « Tronc commun » en plus.
- `agent-1-surveille-avant-apres-bureau.png` (Task 9) : l'onglet « Questions et contrôles », puis « Adapter un agent »,
  écran 1.
- `agent-3-rapport-avant-apres-bureau.png` (Task 9) : l'onglet « Rapport », puis les sections glissées.
- `fonction-1-quand-avant-apres-bureau.png` (Task 9) : « Nouvelle question », sept onglets dans une fenêtre, puis « Une
  fonction », un écran par question.
- `fonction-4-action-avant-apres-bureau.png` (Task 9) : l'alerte d'un contrôle (notification ou SMS), puis l'action avec
  le mail.
- Pas d'avant, ils n'existent pas : l'écran « Connexions » et son onglet « Vues dans vos dépôts », « Ajouter », la
  modification d'une connexion, le compte mail, « Ajouter une API », le choix de l'agent, les poids, l'aperçu et
  l'enregistrement d'« Adapter un agent », la comparaison « nouvelle version », les écrans 2, 3, 5, 6, 7 d'« Une
  fonction » (l'avant le plus proche est la fenêtre « Nouvelle question », montrée avec l'écran 1), et tout « Tronc
  commun ».

## Planches

- `planches/1-connexions.png` : l'écran, « Ajouter », le cockpit, le compte mail, les API vues dans les dépôts, Accès.
- `planches/2-ajouter-une-api.png` : « Ajouter une API », les six écrans et le Swagger illisible.
- `planches/3-adapter-un-agent.png` : « Adapter un agent », ses cinq écrans, le choix de l'agent, la comparaison.
- `planches/4-une-fonction.png` : « Une fonction », ses sept écrans et la donnée reliée.
- `planches/5-tronc-commun.png` : la console, « Tronc commun ».
- `planches/6-bienvenue-accueil.png` : les deux « Que veux-tu faire ? » et l'étape connexions de Bienvenue.

## À trancher (ce que le plan et la spec laissent ouvert)

- **Connexions dans le rail** : en tête du groupe Troop (Connexions, Humeurs, Danses, Thème, Réglages de Troop) ; aussi
  dans « Les réglages » de « Que veux-tu faire ? ». Pas de bande des postes sur cet écran (elle n'a rien à y dire).
- **Le tableau des connexions** : Type, Nom, Adresse (en chasse fixe, une ligne de détail dessous : comptes et dépôts,
  expéditeur, opérations permises), Dernier essai (« réussi » en vert, « refusé : clé refusée (401) » en rouge, « jamais
  essayé » en ambre, la date dessous), puis Tester, Modifier, Retirer. La ligne TF Buddy grisée, sans bouton, en bas.
- **« Ajouter »** : une fenêtre « Que voulez-vous brancher ? » qui n'offre que les types possibles (Une API, Compte mail,
  Marketing, Social, Site Landing ; TF Buddy grisé) ; ceux qui sont déjà là se modifient dans le tableau, la fenêtre le
  dit. « Brancher une connexion » de l'accueil ouvre ce même choix. Le Marketing, le Social et Landing sont offerts à tout
  client (le plan ne dit pas qu'ils sont réservés au groupe) : à confirmer.
- **Modifier une connexion du groupe** : une fenêtre ; ses adresses (le cockpit : son API et sa Formation), le jeton vide
  (« vide : on garde l'actuel »), « l'actuel finit par ••••1234 », « jamais montré, ni ici ni ailleurs » ; Tester et
  Enregistrer.
- **Le compte mail** : une fenêtre dans l'écran Connexions ; le port en deux boutons (465 TLS direct, 587 STARTTLS) ;
  l'adresse de réponse facultative (« les réponses vont là, sinon à l'expéditeur, jamais à Trooper ») ; l'essai se dit en
  vert sous les champs, « Connexion réussie. Aucun mail n'est parti. »
- **L'onglet des suggestions** (« Vues dans vos dépôts (3) ») : le nombre à brancher dans le nom de l'onglet ; un tableau
  API, Vue dans (dépôt et fichier, date), Adresse, puis « Brancher » (ouvre « Ajouter une API », l'adresse déjà remplie),
  ou « branchée » en vert pour celles qui le sont déjà. Pas de « Ignorer ».
- **« Ajouter une API »** : un assistant en page seule de six écrans (description ; adresse de base et clé ; opérations ;
  essai ; droits ; résumé). Écran 1 : l'adresse ou le fichier déposé ; un Swagger illisible se dit en rouge sous le champ,
  avec la raison et quoi faire. Écran 2 : le nom lu dans la description (modifiable), l'adresse de base au choix parmi
  les serveurs de la description, l'authentification en quatre boutons, la clé masquée (« ensuite, on n'en voit que la
  fin »). Écran 3 : les lectures d'abord, puis les écritures, une ligne chacune (méthode, chemin, résumé) ; la phrase
  sobre « Une écriture ne part qu'après la confirmation, à l'écran, de la personne qui l'a demandée. » ; « 5 permises sur
  14 ; 40 au plus ».
- **Ce que montre l'essai d'une API** : une lecture seulement (le menu ne propose que les GET permis), ses paramètres ;
  « Réponse 200 en 0,4 s · 3 812 caractères » en vert (rouge pour un refus), les premières lignes du JSON en chasse fixe ;
  « Seules les lectures s'essaient. Rien n'est gardé ; la clé n'apparaît nulle part. »
- **Qui y a droit** : les profils en bascules (Dirigeant : « toujours ») ; « Ce que l'API répond, tout le profil le voit :
  Troop ne le trie pas par magasin. » ; une personne seule : section Personnes.
- **La fonction `api:<id>` par profil** : dans la matrice « Fonctions par profil » d'Accès, sous un intertitre « Vos API
  (écran Connexions) », une ligne par API, cochée par profil comme les autres ; par personne, dans Personnes (Oui / Non /
  Profil, comme aujourd'hui). Les fonctions dont la connexion manque ne sont plus dans la matrice ; une phrase sous le
  tableau les nomme avec leur connexion. Le texte de « Registre des API » devient « Noter une API vue dans un dépôt :
  elle devient une suggestion de l'écran Connexions » (proposé). La mention « sensible » reste comme au lot 3 livré.
- **« Adapter un agent »** : on choisit d'abord l'agent (une liste des agents actifs, hors étapes ; « 1 nouvelle version »
  en ambre à côté du directeur financier), puis cinq écrans en page seule. Écran 1 : une ligne par fonction (nom, quand,
  ce qu'elle fait, du tronc ou à vous), « Régler » et un interrupteur ; « nouvelle version » est un lien ambre dans la
  ligne ; « + une fonction ». Écran 2 : un curseur et un pourcentage par fonction qui compte dans l'humeur, le total en
  vert ; les fonctions sans poids sont nommées dessous. Écran 3 : les sections numérotées, une poignée à gauche, glissées
  (au clavier : la poignée, puis les flèches haut et bas) ; chacune dit si elle est « du tronc » ou « à vous ».
- **La comparaison de versions** : une fenêtre, « Version 3 du tronc, du 03/12/2026. La vôtre suit la version 2. », un
  tableau « La vôtre » / « Nouvelle version » ligne par ligne (Quand, Lit, Si, Alors, À, Message) ; ce qui ne change pas
  en gris doux, ce qui change en ambre dans la nouvelle ; « Tant que vous ne l'adoptez pas, votre fonction envoie ce que
  vous avez vu. Son nom et son aide suivent le tronc d'eux-mêmes. » ; « Garder la mienne » ou « Adopter », d'un clic.
- **L'aperçu d'« Adapter un agent »** : avec les données du dernier mois (novembre 2026), « Rien n'est envoyé ». Pour
  l'alerte B2B : un tableau Magasin, Part B2B, Si (rouge au-delà de 30 %, vert sinon), Recevrait un mail ; une personne sans
  adresse le dit en ambre (« Tomasz Zieliński : pas d'adresse mail ») ; un magasin sans franchisé le dit ; puis le mail de
  Kraków Rynek tel qu'il partirait. Les autres fonctions, une ligne chacune avec leur résultat. Le rapport n'est pas écrit
  dans l'aperçu (ce serait un appel à Claude) : « Faire le rapport maintenant », page du poste. L'écran 5 résume et met
  « À savoir » en ambre (la personne sans adresse, avec un lien vers Personnes).
- **« Une fonction »** : une fenêtre de sept écrans par-dessus « Ce qu'il surveille » (on revient à l'agent en la fermant).
  Quand : quatre boutons (chaque jour, chaque semaine, chaque mois, avec le rapport), le jour et l'heure, puis « Sur » : le
  mois écoulé ou en cours. Ce qu'il lit : une donnée A, une donnée B facultative (« ÷ »), chaque magasin ou tout le client,
  et un lien « une route de la bibliothèque à la place ». Une donnée non reliée chez ce client se relie sur place
  (connexion, opération, paramètres, champ lu, « Essayer » et la valeur lue en vert) ; tant qu'une donnée n'est pas
  reliée, la fonction ne peut pas être activée.
- **La condition de part** : une phrase à trous, « Si [la part] [est plus grande que] [30] % », la définition dessous
  (« CA B2B du mois ÷ CA du mois, en %. Un CA du mois nul : pas de jugement. ») et, avec les données du mois, « vraie
  pour 3 magasins sur 5 ».
- **L'action** : « Si » puis « Sinon », chacun en quatre boutons (Rien, Notification, SMS, Mail) ; « Le mail part de
  votre compte alertes@ola-flora.example. » Sans compte mail, le bouton « Mail » n'est pas offert (un assistant n'offre
  que ce qu'on peut faire), et la fin de Bienvenue le dit. Destinataires : le dirigeant, le franchisé du magasin, une
  adresse, en boutons rectangulaires cochés (✓) ; qui est derrière chacun, en une phrase ; une personne sans adresse en
  ambre.
- **Les champs insérables du message** : des boutons rectangulaires « + Magasin », « + Part », « + CA B2B du mois »… au-dessus
  du texte, nommés en clair ; ils posent `{magasin}`, `{part}`… dans le texte ; un exemple rendu en direct dessous (« Kraków
  Rynek, novembre ») ; le compteur « / 2 000 » ; « Envoyé tel quel, sans traduction. » L'objet du mail est le nom de la
  fonction (le plan : « le sujet d'un mail = la question de la fonction »), ses champs remplacés.
- **Enregistrer une fonction du tronc** : la fonction prend la version du tronc qu'on voit ; un changement la fige à cette
  version, une nouvelle version sera proposée, jamais imposée (dit dans le résumé).
- **Bienvenue, étape connexions** : quatre lignes, Votre système par TF Buddy (grisé, « Arrive avec le protocole TF
  Buddy »), Votre système par son API (« Ajouter une API »), Votre compte SMS, Votre compte mail (« Brancher » chacun) ;
  branchée, une ligne dit l'essai et a « Tester » ; « + une autre API ». Rien de branché : en bas « Plus tard », qui passe
  à l'étape suivante ; quelque chose de branché : « Suivant ». Le lien « Plus tard » de l'en-tête reste celui du lot 3
  (il ferme l'assistant) : deux « Plus tard » qui ne font pas la même chose, à confirmer. Les connexions du groupe
  (cockpit, Marketing, Social, Landing) ne s'y montrent pas : elles restent dans l'écran Connexions.
- **Bienvenue, la fin** : « Aucun compte mail » en ambre, « les fonctions mail ne pourront pas partir », et « Brancher » ;
  « Donnée non reliée : CA B2B du mois » en ambre et « Adapter un agent ».
- **Les deux « Que veux-tu faire ? »** : au back office, quatre tuiles (Ajouter une personne, Choisir mes agents, Adapter un
  agent, Brancher une connexion) ; à la console, quatre (Nouveau client, Les clients, Tronc commun, Réglages de la
  plateforme). La page d'un poste ne change pas : ses onglets restent pour le réglage fin.
- **Ce que voit l'exploitant dans « Tronc commun »** : le tableau des métiers (fonctions, sections du rapport, changé le,
  et « chez les 3 clients » : « à jour » ou, en ambre, « 2 clients sur 3 ont une version à adopter ») ; la page d'un
  métier (fiche, échelle, fonctions, sections : leur version, leur date, où en sont les clients, « arrivée coupée chez les
  autres ») et « Adapter le tronc » ; les mêmes écrans qu'« Adapter un agent », où l'interrupteur dit « active ou coupée
  chez un nouveau client » ; l'aperçu, avec les valeurs d'exemple des données nommées ou sur un client choisi par
  l'accès support (le bandeau ambre « Accès support ouvert jusqu'à 11:40 : lecture seule, journalisé ») ; enregistrer une
  version, avec ce qui se passe chez chaque client (proposée là où elle est active ; suivie d'elle-même là où elle est
  coupée et jamais réglée ; un nouveau client la reçoit telle quelle), « Ce qui
  change l'envoi n'est jamais appliqué seul chez un client. »
- **Données** : la suite du lot 3 (Ola Flora, Jan Kowalski, Anna Nowak, adresses `@ola-flora.example`, numéros +48 500 000
  00x) plutôt que `@essai.be` ; magasins inventés aux noms de villes polonaises (Kraków Rynek, Wrocław, Łódź, Gdańsk,
  Poznań) ; Piwarnia Warka pour le client sans cockpit. Bienvenue montre Ola Flora à son arrivée (comme au lot 3), les
  autres écrans un client déjà installé, cockpit compris. La route du cockpit qui rend le CA B2B (donnée « CA B2B du mois »)
  reste à vérifier à la Task 7 (la spec le dit).
- Polices du système : rendues ici en Inter (`system-ui` de cette machine) ; sur un iPhone, ce sera SF.
- Écrans montrés en français ; les vrais suivent la langue de la personne (le texte d'un message, lui, part tel quel).

## Validées par le PDG le 05/12/2026

Les maquettes sont validées, avec ces quatre décisions sur les points « à trancher » :

- **Bienvenue** : le bouton du bas devient « Passer cette étape » (il va à l'étape suivante) ; le lien « Plus tard » de
  l'en-tête reste et ferme l'assistant.
- **« Ajouter »** : le Marketing, le Social et Landing ne sont proposés qu'à un client qui a déjà la connexion au cockpit
  (le groupe) ; le cockpit lui-même n'est pas proposé (l'exploitant le pose). Ailleurs, la fenêtre n'offre que Une API,
  Compte mail, GitHub et SMS (ceux qui manquent), et TF Buddy grisé.
- **« Registre des API »** se décrit : « Noter une API vue dans un dépôt : elle devient une suggestion de l'écran
  Connexions ».
- **La mention « sensible »** de la matrice des fonctions reste comme au lot 3.
