# Maquette : l'assistant commercial de Trooper, et ses catalogues

11/12/2026. L'agent **Commercial** de l'espace client Trooper (`/trooper/?p=agent`, `generique/trooper/pages/agent.php`)
devient un **assistant commercial complet**, et il sait **créer un catalogue** : on part d'un catalogue en place (la
matrice des catalogues et de leurs types de page), on choisit les produits, Troop place tout, puis demande ce qui manque,
page par page. À faire valider par le PDG avant de coder.

- `maquette.html` (`?e=<écran>` ; sans paramètre, la liste des écrans), sur les vraies feuilles livrées :
  `generique/trooper/trooper.css` et `tokens/trooper-shop.css` du design system, plus `maquette.css` pour ce qu'elles
  n'ont pas (l'assistant, l'atelier de catalogue, les pages du catalogue).
- Rendu : `node rendre.js` (tout) ou `node rendre.js <écran…>`, lu en `file://`, sans serveur. `-bureau` = 1280 px de
  large, x2, page entière ; `-iphone13` = l'iPhone 13 de Playwright. Le script signale une page qui déborde en largeur.
- `planches/parcours-catalogue.png` : les cinq étapes du catalogue sur une image.
- Données fictives : une boulangerie de gros inventée (Fournil Mercier), ses 15 produits et ses 4 catalogues ; aucune
  personne ni marque réelle. Les pages du catalogue sont aux couleurs **du client** (sa charte, Administration › Marque),
  pas de Trooper. Les photos sont dessinées (la maquette n'a pas de photos).
- Règles du PDG tenues : style Apple minimal aux couleurs et typo Trooper (Baloo 2, Work Sans), rectangles aux coins
  arrondis, un seul bouton jaune par écran, Troop en petit, un état dit par la couleur du texte, aucun tiret cadratin ;
  rien n'est envoyé sans validation.

## Les écrans

| Écran | Ce qu'il montre |
|---|---|
| `accueil` | L'assistant commercial : une demande libre, six actions (catalogue, devis, réponse, qualification, SMS, CRM), ce qui est en cours, les catalogues en place, les limites. |
| `cat-1-modele` | Étape 1 sur 5 : **la matrice** (catalogues en place × types de page, le nombre de pages de chaque type), choisir un modèle ou une page blanche ; nom, cible, format, langue. |
| `cat-2-produits` | Étape 2 : choisir les produits (vos tarifs en vigueur), filtres ; Troop compte la place des grilles et propose un produit de saison. |
| `cat-3-pages` | Étape 3 : le plan tiré du modèle, une page par ligne, son type (liste des gabarits de la matrice), son contenu, son état ; le contrôle (produits placés, grilles pleines). |
| `cat-4-questions` | Étape 4 : Troop pose ses questions page par page (vedette, prix HT ou TTC, remise affichée), réponses en un clic ou en texte ; la page en question à côté. |
| `cat-5-apercu` | Étape 5 : les 8 pages rendues, le résumé, « Créer le PDF » ; l'envoi aux prospects passe par Validations. |
| `cat-page` | Modifier une page : son type, son produit, ses textes ; « Demander à Troop » (plus court, allergènes, autre photo). |
| `modeles` | Administration : la matrice des catalogues en place, modifiable ; ajouter un ancien catalogue PDF, Troop reconnaît ses pages. |
| `devis` | Un devis préparé depuis un e-mail, contrôlé (tarifs, remise, livraison), le catalogue joint. |
| `prospects` | Le suivi des prospects et les relances proposées. |

## Les types de page (gabarits)

Couverture, Édito, Sommaire, Grille de 6, Grille de 9, Produit vedette, Duo, Tarifs (24 lignes), Conditions,
Bon de commande (24 lignes), 4e de couverture. Un catalogue en place = un nombre de pages de chaque type, dans un ordre.

## À décider avant de coder

1. La matrice : réglée par l'administrateur (écran `modeles`), ou seulement apprise des anciens PDF ?
2. Le PDF : produit par le serveur (même moteur que les visuels de Troop) ou par un service d'impression ?
3. Les produits : seulement « Offres et tarifs en vigueur » (Connaissances), ou aussi une API catalogue du client (Connexions) ?
