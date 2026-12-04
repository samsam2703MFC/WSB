# Maquettes du lot 3 : connexion, console, langues, thème, Bienvenue (avant / après)

**Validées** par le PDG le 04/12/2026 (« ok valide, continue »), telles quelles, choix de la section « À trancher » compris.

04/12/2026. Les « Step 0 : Écran » du plan `docs/superpowers/plans/2026-12-04-trooper-socle-03-connexion-console-langues-theme.md`,
à faire valider par le PDG avant de construire le moindre écran du lot.

- **Avant** : captures de l'appli d'aujourd'hui, lancée en local (`php -S 127.0.0.1`, base SQLite, faux ERP et faux Claude
  de `trooper/tests/`), comme le font les tests. Rien n'y est retouché. Connexions : le compte admin du faux ERP
  (+32 470 00 00 01, devient le PDG) et son compte franchisé (+32 470 00 00 03).
- **Après** : `maquette.html` (`?e=<écran>` ; sans paramètre, la liste des écrans), la vraie feuille
  `generique/trooper/trooper.css` (son `:root`, le thème Trooper neutre) en polices du système, plus `lot3.css` pour ce
  qu'elle n'a pas. Données d'exemple, numéros factices, aucune personne réelle.
- **Avant / après côte à côte** : `avant-apres.html?e=<écran>`, pour les seuls écrans qui existent aujourd'hui.
- Rendu Playwright (Chromium) : `-bureau` = 1280 px de large, x2, page entière ; `-iphone13` = l'iPhone 13 de Playwright.
- Règles du PDG appliquées : écrans sobres, peu de texte, un geste par écran d'assistant, un résumé avant d'enregistrer ;
  ni pilule ni disque (boutons, champs, bascules, cases : coins de 6 à 8 px) ; un chiffre dit son état par sa couleur
  (vert dans le budget, rouge au-delà), sans badge dans les cellules ; « Nouveau client » dans la console seulement.

## Avant (captures)

- `avant-connexion-*.png` (Task 1, Step 0) : la connexion d'aujourd'hui, téléphone et mot de passe de l'ERP.
- `avant-appli-*.png` (Task 6, Step 0) : l'appli d'aujourd'hui, au thème Troop actuel.
- `avant-roue-*.png` (Task 4) : les réglages de l'appli du PDG à l'ouverture ; `avant-roue-complete-*.png` : la même
  feuille dépliée sur toute sa hauteur ; `avant-roue-franchise-*.png` : celle d'un franchisé. Aucune langue nulle part.
- `avant-back-office-*.png` (Task 8, Step 0 ; Task 6, Step 0) : le back office à son ouverture, sur « Accès », avec la
  bande des postes.

## Après (maquettes)

- `connexion-1-telephone-*.png` (Task 1, Step 0) : le numéro de portable, « Recevoir un code ».
- `connexion-2-code-*.png` (Task 1, Step 0) : le code à 6 chiffres, renvoyer ou changer de numéro.
- `connexion-3-compte-*.png` (Task 1, Step 0) : le choix du compte (L'Atelier By et TF Buddy, Piwarnia Warka).
- `console-1-accueil-*.png` (Task 2, Step 0) : « Que veux-tu faire ? » de la console, trois tuiles.
- `console-2-nouveau-client-*.png` à `console-6-nouveau-resume-*.png` (Task 2, Step 0) : les cinq écrans de « Nouveau
  client » avec Ola Flora (`ola-flora`, polski) : le client, ses sociétés, son dirigeant, son budget, le résumé.
- `console-7-clients-*.png` (Task 2, Step 0 ; Task 3) : le tableau des clients ; le client sans budget, « aucun », en tête.
- `console-8-client-*.png` (Task 2, Step 0 ; Task 3) : la page d'un client, sa consommation du mois et ses actions.
- `console-9-reglages-*.png` (Task 2, Step 0) : les réglages de la plateforme, clés masquées (`••••1234`), prix, plafond
  des sous-agents.
- `roue-langue-*.png` (Task 4) : « Langue » dans les réglages de l'appli, quatre langues.
- `bo-theme-*.png` (Task 6, Step 0) : la section « Thème » du back office (couleurs, polices déposées, logo, nom et icône
  de l'appli, aperçu).
- `bo-1-accueil-*.png` (Task 8, Step 0) : « Que veux-tu faire ? » du back office.
- `bo-2-bienvenue-connexions-*.png` (Task 8, Step 0) : Bienvenue 1 sur 4, les connexions, en lecture seule.
- `bo-3-bienvenue-equipe-*.png`, `bo-3a-une-personne-*.png`, `bo-3b-une-personne-resume-*.png` (Task 8, Step 0) :
  Bienvenue 2 sur 4, l'équipe, puis « + une personne » (la saisie, puis son résumé).
- `bo-4-bienvenue-agents-*.png` (Task 8, Step 0) : Bienvenue 3 sur 4, les agents (9 actifs sur 12).
- `bo-5-bienvenue-fin-*.png` (Task 8, Step 0) : Bienvenue 4 sur 4, la fin et ce qui reste.

## Avant / après

- `connexion-1-telephone-avant-apres-bureau.png` (Task 1) : mot de passe de l'ERP, puis code SMS.
- `roue-langue-avant-apres-bureau.png` (Task 4) : les réglages d'un franchisé, sans puis avec la langue.
- `bo-1-accueil-avant-apres-bureau.png` (Task 8) : l'ouverture du back office, « Accès » puis « Que veux-tu faire ? ».
- Pas d'avant pour la console, le code, le choix du compte, la section « Thème » et Bienvenue : ils n'existent pas.

## À trancher (ce que le plan laisse ouvert)

- Connexion : les quatre langues (FR PL EN NL) sous la carte, avant que la personne soit connue.
- Code : la même phrase pour tout numéro (« Si ce numéro a accès à Trooper… »), les noms des clients après le bon code.
- Choix du compte : nom du client et profil ; avec un seul compte, on entre sans cet écran.
- La connexion à la console reprend les mêmes écrans (téléphone, code) : pas de maquette à part.
- Nouveau client : l'identifiant court se vérifie sur place (« libre ») ; la langue par défaut en quatre boutons.
- Tableau des clients : sans budget, puis au-delà du budget, en tête ; « aucun » en ambre (ni dans ni hors budget) ;
  statut en texte, « suspendu » en rouge. « Studio Nord » (au-delà) et « Essai SA » (suspendu) sont des exemples.
- Page d'un client : budget, accès support et suspension y vivent, pas dans le tableau ; la consommation en deux tableaux
  (par genre, par modèle Claude), sans graphique ni barre.
- Réglages de la plateforme : « Espace Anthropic : par défaut » ; prix et fins de clés sont des exemples.
- Langue : quatre noms dans leur langue, une case carrée, « Troop parle toujours français. » ; juste sous la personne.
- Les réglages de l'appli s'ouvrent par le bouton au nom de la personne, en haut (plus de roue à l'écran depuis le 29/11).
- Thème : 8 couleurs nommées et 5 couleurs de graphiques ; les polices déposées en tableau, puis « Titres » et « Texte »
  au choix (le plan ne dit pas comment une police déposée prend un rôle) ; aperçu en direct.
- Thème : « Enregistrer » une fois pour toute la section (« Pas encore enregistré. ») ; « Revenir au thème Trooper » ;
  la section dans le groupe Troop du rail.
- Back office : le rail reste, « Que veux-tu faire ? » en tête ; la bande des postes ne se montre ni à l'accueil ni dans
  l'assistant ; « Terminer la mise en route » (2 étapes sur 4) tant que Bienvenue n'est pas fini.
- Bienvenue suit « Nouveau client » (Ola Flora, Jan Kowalski) : connexions toutes « non branché » et « Votre contact
  Trooper les branche pour vous. » ; « + une personne » en modale de deux écrans ; les agents en bascules.
- Formes : `trooper.css` met 10 px aux boutons et champs (`--t-r-md`) ; les maquettes posent 8 px, des bascules et cases
  carrées, ni halo rond derrière le robot ni point vert près du nom. À reporter dans `trooper.css` si c'est accepté.
- `trooper.css` n'habille pas `input[type=tel]` ; `lot3.css` le fait. À reporter avec la Task 1.
- Polices du système : rendues ici en Inter (`system-ui` de cette machine) ; sur un iPhone, ce sera SF.
- Écrans montrés en français ; les vrais suivent la langue de la personne.
