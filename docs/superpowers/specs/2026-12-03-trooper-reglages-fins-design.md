# Trooper : les réglages fins de chaque agent dans la console, ses fonctions, ses cibles, et ses e-mails

Livraison qui suit le socle (marques, magasins, médiathèque, charte). Demandé
par le PDG le 3 décembre 2026, en plusieurs messages ; « fais tout et continue
ton plan » vaut accord sur les propositions faites dans la conversation, et
les deux questions restées sans réponse sont tranchées en section 7.

## 1. Intention

Le super admin (la console, en polonais) doit pouvoir régler **très finement**
chaque agent du catalogue et chaque agent d'un client (« poste ») :

- les **cibles de crédits** et les seuils où Troop change d'humeur ;
- des **cibles de résultat** (tâches terminées, part approuvée, délai…) et
  une humeur qui suit ces résultats ;
- le **tableau des fonctions** de chaque poste : ce que l'agent fait, quand il
  le fait, comment, où va le résultat, et quand ça compte ;
- des **e-mails aux couleurs du client** : ceux de Trooper à l'équipe du client
  (logo, agent, humeur de Troop, texte réglable) et ceux que les agents
  envoient dehors au nom du client (logo, signature, sans Troop).

Exemples donnés par le PDG, qui servent de scénarios d'acceptation :

- **Centrale d'achat** : relever les prix fournisseurs chaque jour et en faire
  un tableau ; envoyer aux fournisseurs le volume acheté (par an, par mois,
  par magasin) ; valider l'offre ; informer les magasins.
- **Community manager** : vérifier tous les posts et retirer ceux qui ne
  respectent pas le design system ou la charte de la marque.

## 2. Objectifs, non-objectifs, anti-objectifs

Objectifs :

- chaque valeur qui pilote un agent est visible et réglable dans la console,
  au niveau de l'agent du catalogue, et remplaçable pour un poste précis ;
- la console montre toujours la **valeur effective** et **d'où elle vient**
  (catalogue ou poste) ;
- une fonction ajoutée dans la console survit à la réimportation du catalogue ;
- les e-mails de Trooper portent la marque du client.

Non-objectifs (plus tard) :

- un déclencheur « quand un fournisseur répond » (il faut lire une boîte mail) ;
- la lecture et le retrait des posts publiés sur Meta, Instagram, TikTok,
  LinkedIn : c'est l'étape 3 du design des données (réseaux sociaux) ;
  cette livraison livre la vérification **avant** publication et la fonction
  prête à recevoir la connexion ;
- un éditeur visuel d'e-mails.

Anti-objectifs (ce qui serait un échec même si ça marche) :

- un client qui voit une humeur de résultat qui le juge (voir 7.1) ;
- une fonction enchaînée qui agit dehors sans validation humaine ;
- une chaîne de fonctions qui tourne en boucle ou consomme des crédits sans
  fin ;
- un réglage de poste qui contourne les droits ou le plafond fixé par le
  client (le client peut toujours **baisser** son budget, jamais la console
  ne le monte à son insu au-delà du plafond de l'agent).

## 3. Contraintes

- Console en polonais, sans traduction ; espace client en quatre langues.
- Les tables restent préfixées `wsm_ai_`, MySQL et SQLite tenus ensemble.
- Aucune action extérieure sans validation (règle commune des agents).
- Les dessins de Troop sont des SVG ; Gmail et Outlook ne les affichent pas.
- Le logo de la marque est privé (médiathèque du socle).
- La couche e-mail (`mail.php`) envoie du texte et du HTML (multipart), sans
  pièce jointe aujourd'hui.

## 4. Approches

- **A. Tout en JSON dans les lignes existantes** (`def` de l'agent,
  `config_json` du poste). Peu de code, mais la réimportation du catalogue
  écrase la définition, l'historique se perd et la console ne sait pas dire
  d'où vient une valeur.
- **B. Une table de réglages par niveau, résolue champ par champ** (choisie).
  `wsm_ai_reglages` (niveau `agent` ou `poste`, clé, valeur) et
  `wsm_ai_fonctions` (fonctions ajoutées ou modifiées dans la console). La
  valeur effective = poste, sinon agent, sinon défaut du code ou du
  catalogue. Chaque changement est journalisé.
- **C. Copier la définition de l'agent pour chaque client.** Totalement
  libre, mais chaque correction du catalogue ne descend plus chez les
  clients : refusé.

B garde le catalogue comme source, permet l'exception par poste et dit
toujours d'où vient une valeur.

## 5. Décisions

### 5.1 Deux niveaux, résolution champ par champ

- Niveau **agent** (catalogue) : vaut pour tous les clients.
- Niveau **poste** (un agent chez un client) : remplace champ par champ ; une
  valeur vide = hérite.
- La console affiche pour chaque champ : la valeur effective, sa source
  (« katalog », « stanowisko », « domyślne ») et un bouton pour revenir à
  l'héritage.

### 5.2 Cibles de crédits et humeur de budget

- Crédits par mois : `credits_mois` de l'agent (existant) ; un plafond de
  poste peut le remplacer (pour un client précis). Le budget que le client
  fixe lui-même (`budget_client`) continue de ne pouvoir que baisser.
- Seuils d'humeur : quatre seuils croissants, par défaut 50, 80, 90, 100 %
  (valeurs actuelles du code). Réglables par agent et par poste ; refusés
  s'ils ne sont pas strictement croissants entre 1 et 100.
- L'humeur de budget reste celle que voit le client (inchangé).

### 5.3 Cibles de résultat et humeur de résultat

Indicateurs, calculés sur la période du budget (le mois, ou tout l'essai), à
partir des tâches qui **comptent** (5.4) :

| Indicateur | Calcul | Sens |
|---|---|---|
| Tâches terminées | nombre de tâches `terminee` | au moins |
| Part approuvée | approuvées / (approuvées + refusées) | au moins (%) |
| Part modifiée | approuvées avec contenu final différent / approuvées | au plus (%) |
| Délai de validation | médiane des heures entre « à valider » et la décision | au plus (h) |
| Part en échec | échouées / toutes | au plus (%) |
| Coût moyen | crédits / tâches terminées | au plus (crédits) |

- Une cible = un indicateur + une valeur ; sans cible, l'indicateur s'affiche
  sans juger.
- Humeur de résultat, de 1 à 5, selon la part des cibles atteintes : toutes
  → 1 ; au moins 75 % → 2 ; au moins 50 % → 3 ; au moins 25 % → 4 ; moins →
  5. Moins de 5 tâches qui comptent sur la période : pas d'humeur
  (« za mało danych »).
- **Visible dans la console seulement** (7.1).

### 5.4 Le tableau des fonctions

Colonnes, par fonction :

| Champ | Valeurs |
|---|---|
| Nom et consigne | texte ; la consigne s'ajoute aux instructions de l'agent pour cette fonction |
| Niveau | `lire`, `preparer`, `agir` (existant) |
| Type de tâche | `classification`, `redaction`, `analyse` (existant : choisit le modèle) |
| Connexion | catégorie de connecteur requise ou aucune (existant) |
| Déclencheur | `demande` ; `planifie` (quotidien, hebdo, mensuel : automatisations existantes) ; `apres:<fonction>` |
| Destination | `validation` (défaut) ; `connexion` (envoi par la connexion, après validation) ; `donnees:<type>` (rangé dans les données de la marque ou du magasin) ; `email:<modèle>` |
| Compte pour les cibles | `toujours`, `si_approuvee` (défaut), `jamais` ; une tâche de test ne compte jamais |
| Active | oui / non |

- Les fonctions du catalogue (agenci.json) restent la base ; la console peut
  en **modifier** les champs et en **ajouter** au niveau agent ; au niveau
  poste, elle peut **couper** une fonction, **changer** déclencheur,
  destination, comptage, consigne, et **ajouter** une fonction propre à ce
  client. Les ajouts vivent en base et survivent à l'import du catalogue.
- **Enchaînement** `apres:<fonction>` : quand une tâche de la fonction
  précédente est approuvée (ou terminée sans validation pour un niveau
  `lire`), une tâche de la fonction suivante est créée avec le résultat comme
  entrée. Profondeur maximale 5 ; un cycle est refusé à l'enregistrement ;
  chaque maillon réserve ses crédits et s'arrête si le budget est épuisé. Un
  maillon `agir` passe toujours par la validation.
- Destination `donnees:<type>` : le type est un des types déclarés par
  l'agent (étape 2 du design des données) ; dans cette livraison, un tableau
  ou un texte rangé comme document de la marque (portée choisie : marque ou
  magasin), lisible ensuite par les agents.

### 5.5 Community manager : la conformité à la charte

- Nouvelle fonction du catalogue « Vérifier la conformité à la charte » :
  texte et image comparés à la charte (couleurs de la palette, logo officiel,
  typographies, ton, mots à éviter, hashtags) ; sortie : conforme, ou la liste
  des écarts.
- **Avant publication** (cette livraison) : tout post préparé par le
  community manager passe la vérification avant d'arriver à la validation ;
  un post non conforme est refait une fois, puis présenté avec ses écarts.
- **Après publication** (étape 3, réseaux) : lecture des comptes connectés,
  liste des posts hors charte avec la raison, retrait validé par le
  propriétaire de la marque (7.2).

### 5.6 E-mails aux couleurs du client

Deux familles :

| | Trooper à l'équipe du client | Agents vers l'extérieur |
|---|---|---|
| En-tête | logo principal de la marque | logo principal de la marque |
| Agent | nom de l'agent et Troop dans l'humeur de budget du moment | rien |
| Couleurs | charte (bandeau, bouton) ; à défaut, couleurs Trooper | charte |
| Texte | modèle par type (tâche à valider, rapport prêt, budget presque épuisé, fin d'essai, invitation), réglable dans la console, par langue | texte de la tâche validée |
| Signature | Trooper | signature de la marque, ou du magasin, réglée par le client |

- Troop dans l'e-mail : une version PNG de chaque dessin par humeur
  (générée une fois à partir des SVG du design system, rangée avec eux).
- Logo : joint à l'e-mail en pièce jointe intégrée (`cid:`), ce qui demande
  d'ajouter les pièces jointes intégrées à `mail.php` ; jamais un lien public
  permanent.
- Le texte brut reste toujours envoyé à côté du HTML.

## 6. Étapes de livraison

1. Réglages : tables, résolution, console « Ustawienia agenta » (catalogue)
   et onglet par poste dans « Firmy klientów » : crédits et seuils d'humeur.
2. Résultats : indicateurs, cibles, humeur de résultat dans la console.
3. Fonctions : tableau par agent et par poste, déclencheurs, enchaînement,
   destinations, comptage.
4. E-mails : modèle HTML, PNG de Troop, logo intégré, modèles réglables,
   signature côté client.
5. Community manager : vérification de conformité avant publication.

## 7. Choix tranchés sans réponse du PDG

1. **L'humeur de résultat n'est visible que dans la console.** Un client qui
   verrait Troop inquiet parce que ses propres validations traînent pourrait
   le lire comme un reproche. Revenir dessus = afficher l'indicateur dans
   l'espace client, sans toucher au calcul.
2. **Le retrait d'un post de franchisé hors charte est validé par le
   propriétaire de la marque** ; le franchisé donne son accord une fois, en
   connectant son compte (étape 3). Revenir dessus = changer qui reçoit la
   validation.

## 8. Laissé au constructeur

- Le nom exact des clés de réglage et la forme de la table.
- La mise en page de la console (dans le style sobre existant).
- La méthode de génération des PNG (Chromium headless disponible).
- La forme du texte d'un tableau rangé en données (CSV ou Markdown).
