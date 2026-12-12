# Maquette : l'assistant commercial de Trooper, ses imprimés et catalogues

11/12/2026, version 2. L'agent **Commercial** de l'espace client Trooper (`/trooper/?p=agent`,
`generique/trooper/pages/agent.php`) devient un **assistant commercial complet**. Il crée catalogues, leaflets,
dépliants et bons de commande **avec toutes les fonctions du module Marketing « Imprimés et catalogues »**
(consultant_BO, `marketing/app`, §14 du registre d'API). Il applique **la charte** (page Marque et Charte des
catalogues) et sert aussi **les franchisés**. **Validée par le PDG le 11/12/2026.**

- `maquette.html` (`?e=<écran>` ; sans paramètre, la liste des écrans) s'appuie sur les vraies feuilles livrées :
  `generique/trooper/trooper.css` et `tokens/trooper-shop.css` du design system.
  `maquette.css` ajoute ce qu'elles n'ont pas : l'assistant, l'atelier d'imprimé et les pages du catalogue.
- Rendu : `node rendre.js` (tout) ou `node rendre.js <écran…>`. Il lit les pages en `file://`, sans serveur.
  - `-bureau` : 1280 px de large, x2, page entière.
  - `-iphone13` : l'iPhone 13 de Playwright.
  - Le script signale une page qui déborde en largeur.
- `planches/parcours-catalogue.png` montre les six étapes du catalogue sur une image.
- Données fictives :
  - Une boulangerie de gros inventée, Fournil Mercier, avec ses boutiques de Namur et de Wavre ; aucune personne ni marque réelle.
  - Les pages du catalogue sont aux couleurs **du client** (sa charte), pas de Trooper.
  - Les photos et le QR sont dessinés.
- Règles du PDG tenues :
  - style Apple minimal aux couleurs et typo Trooper (Baloo 2, Work Sans) ;
  - rectangles aux coins arrondis ;
  - un seul bouton jaune par écran ;
  - Troop en petit ;
  - un état dit par la couleur du texte ;
  - aucun tiret cadratin ;
  - rien n'est envoyé ni imprimé sans validation.

## Ce que l'assistant reprend du module « Imprimés et catalogues »

| Fonction du module | Où dans la maquette |
|---|---|
| Supports : Catalogue, Leaflet A5 (6 produits), Dépliant A4 (9 produits), Bon de commande ; carte de visite | `cat-1-catalogue`, `matrice` |
| Format A5 ou A4 ; pages de 8 à 16, par 2, calculées (« 12 pages (calculé) ») ou fixées | `cat-1-catalogue`, `cat-3-presentation` |
| Source : au choix, une gamme du webshop, une campagne | `cat-1-catalogue` |
| Langues FR et NL ; une version générale et une par boutique (ses prix, son QR, son adresse) | `cat-1-catalogue`, `cat-5-validation`, `franchise-version` |
| Les 4 pages de la marque, verrouillées (couverture, page 2, avant-dernière, dernière « Commandez en ligne ») | `cat-3-presentation`, `charte` |
| Produits lus dans le webshop, par catégorie ; gammes avec leur période de vente | `cat-2-produits` |
| Promotions : bundle en vignette, remise programmée en prix barré ; le 2 + 1 avec bon n'est pas imprimé | `cat-2-produits`, pages 5 et 9 |
| Mises en page : 1 vedette + 4, Grille 2 × 3, Liste avec prix, Grandes vignettes 2 × 2, 1 image, 2 images, Pleine page, Présentation seule, Présentation + liste | `cat-3-presentation`, `cat-page`, `matrice` |
| Gabarits A Classique, B Bandeau, C Épuré ; en-têtes Titre + pictogramme, Bandeau illustré, Grande illustration ; catégorie en manuscrite | `cat-3-presentation`, `cat-page` |
| Gamme par gamme : présentation sur une page de gauche, page libre de parité (photo de la médiathèque ou illustration), place libre | `cat-3-presentation`, `cat-4-questions` |
| Disponibilité en pied de page (« du 2/01 au 31/01 · sur commande 48 h ») | page 9 |
| Validation par version : contrôles alerte, question, ok (pages, marque, promotions, photos, prix, NL, QR et adresse) | `cat-5-validation` |
| Feuilleter ; PDF imprimeur (fond perdu 3 mm, traits de coupe), aperçu, livret A4, bon de commande FR et NL, affiche A3 avec QR, catalogue en ligne ; états Brouillon, PDF prêt, Imprimé | `cat-6-imprimer` |
| Franchisé : reçoit le catalogue de la marque, l'adapte (ses produits, ses prix, sa dernière page, ses conditions de commande) sans toucher aux pages de la marque | `franchise-recu`, `franchise-version` |

Ce que Troop ajoute :
- il part d'un imprimé en place ;
- il pose les questions que les règles du module laissent ouvertes (2 × 2 ou 2 × 3, pleine page, page de parité) ;
- il rédige les textes dans le ton de la charte ;
- il compare la version d'un franchisé avec sa boutique.

## Les écrans

| Écran | Ce qu'il montre |
|---|---|
| `accueil` | L'assistant commercial : une demande libre, six actions, ce qui est en cours, les imprimés en place, les limites. |
| `cat-1-catalogue` | Étape 1 sur 6 : le support, le titre, la source, le format, les pages, les langues, les versions par boutique. Partir d'un imprimé en place (ses mises en page). **La charte appliquée** et les 4 pages de la marque. |
| `cat-2-produits` | Étape 2 : les produits du webshop par catégorie et par gamme (produit sans photo signalé), et les promotions à imprimer. |
| `cat-3-presentation` | Étape 3 : catégorie par catégorie, la mise en page, la pleine page, le gabarit, l'en-tête et la manuscrite. Le plan des 12 pages avec les pages de la marque verrouillées, et le contrôle. |
| `cat-4-questions` | Étape 4 : les questions de Troop, réponses en un clic ou en texte ; la page en question à côté. |
| `cat-5-validation` | Étape 5 : les 12 pages de chaque version et les contrôles du module, avec le résumé et le coût. |
| `cat-6-imprimer` | Étape 6 : feuilleter en double page, imprimer (six sorties) et l'état. Les envois passent par Validations. |
| `cat-page` | Une page : mise en page, gabarit, en-tête, gamme, place libre, description, disponibilité ; « Demander à Troop ». |
| `charte` | La charte de la page Marque (couleurs, polices, logos, ton, mots à éviter), les 4 pages de la Charte des catalogues et ce que Troop en fait. |
| `matrice` | Les supports du module (format, pages, produits, modèles) et les imprimés en place, avec leurs mises en page. |
| `franchise-recu` | Côté franchisé (Wavre) : le catalogue de la marque arrive ; Troop signale les produits non vendus, les prix et les horaires manquants. Il sépare ce qui reste de la marque de ce qui est à la boutique. |
| `franchise-version` | La version Wavre : ce qui change, les conditions de commande, l'impression. |
| `devis` à `devis-regles` | La deuxième mission : les devis clients, voir la section « Les devis » plus bas (version 3, à valider). |
| `prospects` | Le suivi des prospects et les relances proposées. |

## Les devis (version 3, validée par le PDG le 12/12/2026)

La deuxième mission de l'agent Commercial : **préparer des devis clients**. Troop lit la demande, chiffre avec les tarifs et les règles de remise du client, écrit dans le ton de sa charte, et le devis part après Validations. Le client l'accepte en ligne, ou il signe le PDF. L'écran `devis` de la version 2 (un devis seul) devient ce parcours en 9 écrans.

| Écran | Ce qu'il montre |
|---|---|
| `devis` | L'onglet Devis : une demande libre, la liste des devis et leur état (À valider, Vu sans réponse, Accepté, Brouillon, Expiré, Refusé), les règles en résumé. |
| `devis-1-demande` | Étape 1 sur 4 : l'e-mail du client, ce que Troop y a relevé (avec ce qui reste à décider), la fiche du client lue dans Contacts, le numéro, la validité, la langue. |
| `devis-2-lignes` | Étape 2 : les questions de Troop (quantité manquante, geste demandé), les lignes au tarif professionnel, l'option, la livraison, la TVA, les totaux par livraison et par mois, le contrôle. |
| `devis-3-conditions` | Étape 3 : les conditions (validité, paiement, début, heure, prix fermes), le mot d'introduction et l'e-mail écrits par Troop, les pièces jointes (le catalogue de la boutique). |
| `devis-4-validation` | Étape 4 : le devis A4 dans la charte du client, les contrôles, l'envoi par Validations. |
| `devis-document` | Le PDF du devis, agrandi. |
| `devis-client` | La page que reçoit le client, aux couleurs du Fournil et non de Trooper, sans compte : accepter, demander une modification, ajouter l'option, télécharger le PDF. |
| `devis-suivi` | Un devis envoyé : son histoire (ouvert, téléchargé), la relance proposée par Troop ; ce qu'il propose après un accord. |
| `devis-regles` | Les règles des devis : tarifs, remises (sans accord, avec accord, jamais), livraison, TVA, numérotation, validité, franchisés. |

Ce qui manque aujourd'hui à l'espace pour faire ces devis :
- **le tarif professionnel** : une colonne `prix_pro` dans la liste de produits importée (un seul prix aujourd'hui) ;
- **la TVA** par catégorie de produits ;
- **les règles de remise et de livraison**, la validité, la numérotation et l'IBAN (page Entreprise) ;
- **le tarif de chaque contact** (public ou professionnel) dans Contacts ;
- **la page d'acceptation en ligne** et le suivi d'ouverture.

Choix faits dans la maquette, **validés par le PDG avec elle le 12/12/2026** :
1. Le client **accepte en ligne** (nom et case cochée) ou signe le PDF ; ni signature électronique qualifiée ni acompte en ligne.
2. Un devis accepté **ne devient pas encore une commande ni une facture** : Troop propose de mettre la fiche à jour, de prévenir la boutique et d'envoyer le bon de commande, chaque envoi par Validations.
3. Une remise hors des règles demande l'accord nommé dans les règles ; au-delà du plafond, Troop ne la propose jamais.
4. Chez un franchisé, la marque fixe le plafond de remise et les mentions ; la boutique a ses tarifs et sa numérotation et ne voit que ses devis.
5. La page du client est aux couleurs de la charte du client ; le bouton « Accepter » y est vert forêt, pas jaune Trooper.
6. Les montants suivent le cas belge de l'exemple (TVA 6 % sur le pain) : dans le produit, la TVA vient des règles de chaque client.

Rendu : `node rendre.js devis devis-1-demande devis-2-lignes devis-3-conditions devis-4-validation devis-document devis-client devis-suivi devis-regles`. Les autres captures ont aussi été refaites : les coches du contrôle s'affichaient mal depuis le passage de `trooper.css` aux coches dessinées (lot 1).


### Lot 1 livré (12/12/2026)

Le client prépare un devis en 4 étapes (la demande, les lignes et les prix, conditions et message, validation) et l'imprime en PDF A4 dans sa charte. Livré : le tarif professionnel et la TVA des produits, les mentions de l'entreprise, les clients, les règles des devis (remises, livraison, TVA, numérotation, validité), le calcul et les contrôles, la numérotation `D-AAAA-NNNN`, la liste et les règles. Captures dans `docs/trooper-devis/` (exemple : la Brasserie Garnier). Restent : lot 2, l'envoi par Validations, l'acceptation en ligne, le suivi et l'expiration ; lot 3, Troop (relever une demande, poser ses questions, rédiger, relances) ; lot 4, les franchisés (plafond de remise et mentions fixés par la marque, numérotation de la boutique).

## Les bureaux (version 2, validée par le PDG le 12/12/2026)

La troisième mission de l'agent Commercial, rôle **Lire et relier** (choix du PDG, 12/12/2026). Les demandes de bureau sont recueillies, réparties par code postal et suivies par le **cockpit du réseau** (consultant_BO : MétaDonnée pour les formulaires Meta, Bureaux en développement pour le questionnaire du magasin). Trooper les relit toutes les 15 minutes, sans Claude. Le franchisé voit celles de ses magasins et leurs 4 étapes (Reçue, Contactée, Bureau créé, En ligne), et fait l'onboarding dans son **dashboard franchisé** (Livraison › Bureaux › Ajouter un bureau). Le siège relie à un magasin les leads Meta qu'aucun magasin n'a pris. La version 1 (zones, réception et onboarding dans Trooper) est abandonnée : le cockpit le fait déjà. Conception : `docs/superpowers/specs/2026-12-12-trooper-bureaux-design.md`.

| Écran | Ce qu'il montre |
|---|---|
| `bx-bureaux` | L'onglet Bureaux du franchisé (Wavre et Rixensart) : à traiter, en cours, en ligne, avec la source et les étapes lues dans le cockpit ; le bouton vers le dashboard ; l'heure de la dernière lecture. |
| `bx-demande` | Une demande Meta : où elle en est, ses coordonnées lues en direct (non gardées), d'où elle vient ; « Faire l'onboarding dans le dashboard », « Ouvrir dans TF Buddy ». |
| `bx-siege` | Le siège : les leads à relier avec le motif du cockpit, le tableau par magasin (reçues, pas vues, en retard, en ligne), la lecture du cockpit. |
| `bx-relier` | Relier un lead : la suggestion de magasin (dite comme telle), le choix, « Relier à Wavre », réservé à qui valide. |
| `bx-relie` | Après Relier : le lead parti dans l'ERP de Wavre ; ce qui se passe si le cockpit refuse. |
| `bx-connexion` | Connexions (siège) : le cockpit du réseau, son jeton (chiffré, jamais réaffiché), ce qu'il ouvre, la correspondance des magasins, les dernières lectures. |

Rendu : `node rendre.js bx-bureaux bx-demande bx-siege bx-relier bx-relie bx-connexion`. Dans la maquette, la barre d'onglets de l'assistant défile pour garder l'onglet courant en vue (iPhone, pl, nl) ; l'espace réel fera de même.

### Lot 2 construit (12/12/2026)

Les écrans des bureaux sont construits dans l'espace client : l'onglet Bureaux (franchisé et siège), une demande lue en direct, Relier, la carte et la page « Cockpit du réseau » dans Connexions, les lignes « À faire » de l'Accueil, en quatre langues. Voir la section « Bureaux » de `generique/trooper/README.md`. Les captures de l'espace réel (bureau et iPhone 13, pl et nl compris) sont dans [`docs/trooper-bureaux/`](../trooper-bureaux/LISEZMOI.md). Le cockpit lui-même (lot 1, côté consultant_BO) est suivi dans `docs/superpowers/plans/2026-12-12-trooper-bureaux-lot-1-cockpit.md`.

## Décisions du PDG (11/12/2026)

1. **Écriture : tout, avec validation.** Troop crée et modifie les imprimés dans le module (routes catalogue du §14). Il peut aussi demander le PDF et changer l'état (PDF prêt, Imprimé), mais chacune de ces actions passe par Validations avant d'être faite.
2. **Le PDF reste fait par le navigateur**, comme dans le module. Quand une validation « PDF » est acceptée, le PDF se fabrique dans le navigateur de la personne qui valide. Troop ne joint donc pas seul un PDF à un devis : il joint le lien du catalogue en ligne, ou le PDF déjà fait.
3. **Les franchisés adaptent et créent.** Ils adaptent les catalogues de la marque et peuvent créer les leurs, toujours avec les 4 pages de la marque verrouillées.
4. **Le module est repris dans l'espace client des agents**, et non branché : ses règles sont réécrites dans la bibliothèque de l'espace, aux couleurs et polices de la charte de chaque client. Tous les clients y ont donc droit.
5. **Les produits viennent d'une liste importée** pour chaque client : un fichier CSV, ou son API (webshop, ERP), avec les photos de la médiathèque.

Le développement se fait en quatre lots, un plan par lot. Plan du lot 1 : `docs/superpowers/plans/2026-12-11-trooper-imprimes-catalogues-lot-1.md`.

## Lot 1 livré

Les produits importés, la charte des catalogues (les 4 pages de la marque), l'atelier en 6 étapes, les contrôles et l'impression (PDF imprimeur, aperçu, livret A5) sont dans l'espace client : voir la section « Imprimés et catalogues » de `generique/trooper/README.md`. Les captures de l'espace réel (bureau et iPhone) et les trois PDF sont dans `docs/trooper-imprimes-catalogues/`. Troop dans l'atelier vient au lot 2 : au lot 1, l'étape 4 liste les contrôles.

