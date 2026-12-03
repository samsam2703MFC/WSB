# Trooper : importer la charte de marque depuis un PDF

Petite livraison entre le socle (marques, magasins, médiathèque, charte) et les
réglages fins. Demandée par le PDG le 3 décembre 2026 (« dans la marque,
incorporer les typos, les illustrations ; peut-on charger un PDF et des fichiers
et que ça se fasse automatiquement ? ») ; schéma validé (« oui do it »), avec le
choix « pré-remplie puis validée en un clic par le propriétaire ».

## 1. Intention

Le propriétaire d'une marque a déjà une charte graphique, presque toujours en
PDF, avec ses polices et ses illustrations. Il ne doit pas la recopier champ par
champ : il dépose ses fichiers, Trooper propose la charte remplie, il valide.
La charte alimente ensuite tous ses agents et ceux de ses franchisés, et la
vérification de conformité du community manager (livraison suivante).

## 2. Objectifs, non-objectifs, anti-objectifs

Objectifs :
- déposer un PDF de charte (jusqu'à 50 Mo), des polices et des illustrations ;
- recevoir une proposition de charte : ton, mots à éviter, hashtags, exemples,
  couleurs (code et usage), typographies (nom, usage, fichier relié) ;
- comparer la charte actuelle et la proposition, champ par champ, et
  appliquer en un clic.

Non-objectifs :
- extraire les logos dessinés dans le PDF (les logos restent déposés à part) ;
- se servir des polices pour dessiner des visuels ;
- un éditeur de charte plus riche que l'actuel.

Anti-objectifs :
- une charte modifiée sans clic du propriétaire ;
- un SVG servi tel quel (il peut contenir du script) ;
- un fichier de charte qui reste chez le fournisseur du modèle après la lecture.

## 3. Contraintes

- Le serveur refuse les envois de plus de 2 Mo (`upload_max_filesize`) ;
  on ne dépend pas d'un réglage de l'hébergement.
- Une requête au modèle est limitée en taille ; un PDF est lu jusqu'à 100 pages.
- Médiathèque privée du socle : fichiers hors du dossier public, noms
  aléatoires, contrôle par le contenu, portées.
- Espace client en pl, fr, en, nl ; aucune « — ».

## 4. Approches (envoi des gros fichiers)

- **A. Relever la limite d'envoi sur l'hébergement.** Simple, mais dépend de
  PHP et du serveur web, et peut sauter à une remise en ligne.
- **B. Envoi en morceaux de 1 Mo, recomposés sur le serveur** (choisie).
  Marche partout ; quelques lignes de JavaScript et une reprise en cas de
  coupure.

Lecture du PDF : par l'API de fichiers du fournisseur (dépôt, lecture par
référence, puis suppression immédiate), ce qui évite la limite de taille d'une
requête ; le fichier reste toujours rangé dans la médiathèque de la marque.

## 5. Décisions

- **Où** : page Marque, bloc « Importer la charte » (propriétaire de la marque
  seulement, et la console pour une marque sans propriétaire).
- **Fichiers** : PDF (type « Document », 50 Mo) ; polices `.ttf`, `.otf`,
  `.woff2` (nouveau type « Typographie », 10 Mo, contrôlées par leur signature
  binaire) ; illustrations PNG, JPG, WebP ou SVG (nouveau type « Illustration »,
  8 Mo ; un SVG est converti en PNG et l'original n'est pas gardé). Tout est
  rangé en portée « Toute la marque ».
- **Lecture** : un agent de classification lit le PDF et rend un JSON strict
  (ton, mots à éviter, hashtags, exemples, couleurs `#RRGGBB` avec nom et
  usage, typographies avec nom et usage). Une police proposée est reliée au
  fichier déposé dont le nom correspond. Le coût en crédits est estimé et
  affiché avant ; il est compté sur le budget de l'entreprise. Un PDF scanné
  est lu quand même, avec l'avertissement « lecture moins précise ».
- **Proposition** : rangée à part (une par marque, la dernière remplace la
  précédente) ; écran côte à côte, une case par champ, cochée quand le champ
  change ; « Appliquer la proposition » écrit seulement les champs cochés.
  Rien n'est écrit sans ce clic.
- **Agents** : le bloc charte du prompt cite les typographies et illustrations
  disponibles avec leur usage (titres et noms, pas les fichiers).
- **Repris du socle** : quand un franchisé quitte une marque et devient
  propriétaire d'une nouvelle marque, son ton propre est copié dans la charte
  de cette marque (sinon il serait perdu).

## 6. Laissé au constructeur

- La forme de la table de proposition et des morceaux d'envoi temporaires
  (nettoyés par l'horloge après 24 h).
- La conversion SVG vers PNG (Chromium headless ou Imagick, selon ce qui est
  disponible sur le serveur ; à défaut, SVG refusé avec un message clair).
- La mise en page de l'écran de comparaison, dans le style existant.
