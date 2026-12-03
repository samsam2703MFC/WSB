# Trooper, design system

Boutique d'agents IA pour les entreprises (abonnements mensuels), avec l'espace
client Trooper (`generique/trooper/`). Issu de MyCobotBuddy le 03/12/2026.

## La vitrine : le design system « Trooper Shop » (03/12/2026)

Le même jour, le client a livré **le design system du front end** (artifact
« Trooper Shop », maquettes 1a accueil, 1b catalogue, 1c fiche agent) : le
**style Troop**. Il remplace, **pour la vitrine seulement** (`/shop/`), la
direction « style Apple » ci-dessous, qui reste celle de l'espace client et
de la console (« un style sobre », dit le design system lui-même).

- Tout est **cerné de marine** `#1B1F4B` : 3 px les cartes, boutons, bandeaux
  et la scène ; 2 px les étiquettes, encarts et réponses du conseiller.
- **L'ombre est pleine et décalée**, jamais floue : 5 × 6 px sous les cartes
  agent, 4 × 5 px sous le bouton principal ; rien d'autre n'en porte.
- **Un seul bouton jaune** (`#FFC933`) par écran : l'essai. L'en-tête n'a que
  le bouton sombre « Essayer ».
- **Baloo 2** 800 pour les titres et les boutons, **Work Sans** pour le reste,
  hébergées ici (`fonts/`, mêmes fichiers que Poszła w las).
- Fonds : **beige** `#ECE4DB` à l'accueil, **lavande pâle** `#F6F6FF` sur les
  fiches ; les tons d'humeur (menthe, soleil, rose, bleu calme) pour les
  étiquettes et les scènes.
- **Troop sur chaque écran** : la scène d'accueil (avec trois étiquettes
  « Domaine · résultat »), le conseiller, le bandeau de fin de page.
- La carte d'un agent : son image de poste sur beige, nom, prix, fonction,
  « Exemple : « … » », « Connexion : … » ; la carte entière est le lien.
- Pas de thème sombre (le design system n'en définit pas) : `motyw_ciemny`
  est coupé.

Les jetons sont dans `tokens/trooper-shop.css`, préfixés `--trp-` (les noms
du design system) pour ne rien heurter : les jetons du contrat ne bougent
pas, l'espace client garde Inter et ses filets fins. La feuille de la vitrine
est `generique/shop/vitrine-agents.css`. Ce que le design system ne dessine
pas encore (en-tête mobile, pied de page, panier) suit ses règles, en
proposition.

**Les logos officiels** (version 3b : chaque « o » est une tête de Troop) sont
dans `obrazy/logo/`, tels que livrés, sans retouche : `troop-logo-clair.svg`
(en-tête, sur fond clair), `troop-logo-fonce.svg` (pied, sur la marine),
`troop-icone-jaune.svg` (icône d'app). `assets/logo.svg` est cette icône
jaune, avec `aria-label="Trooper"` : l'onglet, l'espace client, les e-mails.
Ne pas les redessiner, recolorer ni incliner ; hauteur minimale 28 px.

## L'espace client : le style Apple (29/11/2026)

**Direction (29/11/2026, décision du PDG)** : garder le **style Apple** de la
boutique commune, **ultra-minimaliste**, aux couleurs de **Trooper** (« Troop »,
l'assistant IA de la société), avec **seulement le logo de Troop, de temps en
temps, petit**. Pas de mascotte en grand, pas d'effets « dessin animé ».
Le même jour, des précisions : **le vrai Troop, en bleu, comme logo**, et **pas de
pilules, des rectangles aux coins arrondis partout, un trait plus fin**.

Source des couleurs et du logo : le handoff « Trooper, assistant IA mobile »
(28/11/2026), planches du robot (`packs/`).

## Ce que la boutique reçoit

| Rôle (contrat) | Trooper | Pourquoi |
| --- | --- | --- |
| `--brand-700` / `--brand-900` | `#1B1F4B` | la marine de Troop : contours et écran du robot |
| `--action` / `--on-action` | `#1B1F4B` / `#FFFFFF` | UN bouton : la pilule marine, partout |
| `--accent-500` | `#1B1F4B` | monochrome : l'accent est la marine |
| `--accent-400` | `#FFC933` | le jaune de Troop (yeux, antenne), seulement en sur-titre sur fond marine |
| `--accent-600` (sur-titres sur clair) | `#5C5F7E` | gris marine discret (6:1 sur blanc) |
| `--paper` (fond de page) | `#FFFFFF` | blanc, comme chez Apple |
| `--paper-soft` (bandes, pied) | `#F5F5F8` | le `#F5F5F7` d'Apple, à peine teinté lavande |
| `--text-strong` / `--text-muted` | `#1B1F4B` / `#5C5F7E` | |
| `--shadow-tint` | `27, 31, 75` | ombres très légères, teintées marine, jamais noires |
| `--font-display` / `--font-sans` | Inter / Inter | une seule famille, dans l'esprit de San Francisco |
| graisses | titres 600, boutons et libellés 500, texte 400 | un trait fin |
| `--radius-sm/md/lg/xl/2xl` | 6 / 10 / 14 / 18 / 20 px | rectangles aux coins arrondis |
| `--radius-pill` | **10 px** | PAS de pilules : le jeton garde son nom, il change de forme |
| `--lift` | `none` | rien ne se soulève au survol |

Wygląd : boutons à la couleur de marque (`przyciski: marka`), Inter pour tout.
Dans la vitrine, `vitrine-agents.css` passe après Wygląd et pose Work Sans et
Baloo 2 (`--font-sans`, `--font-display`) sur toutes les pages du shop.

## Le logo de Troop, et où il paraît

Jusqu'au 03/12/2026, `assets/logo.svg` était le Troop entier (planche TRP-001)
sur une tuile bleue `#3D5AFE`. C'est désormais l'icône officielle du design
system « Trooper Shop » (voir plus haut) : l'onglet, l'espace client, les
e-mails. La vitrine affiche les logos officiels de `obrazy/logo/`.

Un logo déposé depuis la console (Ustawienia → Sklep) l'emporte sur l'icône
pour l'onglet ; l'en-tête et le pied de la vitrine gardent les logos officiels.

## L'assistant d'achat : Troop tout au long du chemin

`ds.json` → `"asystent": "Troop"` allume, juste sous la photo, l'assistant
d'achat de la boutique commune (section « asystent » de Układ strony, qui se
coupe depuis la console) et lui donne le nom de Troop. C'est une frise
horizontale : **catégorie → type → modèle → quantité → panier**. Troop, en
entier, se tient au-dessus de l'étape en cours et change d'humeur en chemin :
il salue (TRP-004), il cherche (TRP-018), il a une idée (TRP-020), il lève le
pouce (TRP-066). Fichiers source : `assets/troop/troop-*.svg` ; ils sont
recopiés en `data:` dans `theme.css`.

## Les illustrations des postes

`obrazy/postes/` : les 12 postes du handoff (packs M04/M05), chacun en cinq
humeurs `<poste>-h1.svg` … `-h5.svg` (H1 ravi → H5 épuisé), plus
`commercial-fr.svg` et `commercial-pl.svg`. Servies sous `ds/trooper-agents/obrazy/postes/`.

- **Boutique** : la vignette de chaque agent est l'humeur H2 (« content »),
  rendue en 1200 px sur le beige du handoff (`katalog/zdjecia/`). Le
  bandeau du haut aligne cinq Troop métiers.
- **Espace client** : l'humeur suit le budget du poste (spec Trooper §11) :
  H1 sous 50 %, H2 sous 80 %, H3 sous 90 %, H4 sous 100 %, H5 au-delà.
  Le Support client utilise les dessins de l'assistant technique.

Dans la vitrine, depuis le design system « Trooper Shop », chaque carte
agent montre l'humeur H1 (« très content ») sur beige, et la fiche la montre
en grand.

## Interrupteurs (`ds.json`)

- `agenci: true`, le module Agents IA (console « Agenci AI », provisionnement
  au paiement, espace client `/trooper/`). Débrayable dans la console
  (Funkcje), comme les autres.
- `tryby: false`, pas de mode « Rozwiązania » : il est propre aux cobots.
- `asystent: "Troop"`, la recherche de la boutique porte le nom de Troop.
- `ceny_eur: ["en", "fr"]`, prix montrés en euros en anglais et en français.

## `theme.css` est court exprès

L'habit « Apple » de `generique/shop/shop.css` fait le travail. La marque ne
corrige que : aucun libellé en capitales espacées, pas de pictogrammes Szoko
dans le bandeau du haut, titres serrés, les formes que shop.css arrondit en
dur (boutons à 980 px, champ de la lettre, petits boutons ronds) ramenées à
des rectangles aux coins arrondis, un trait plus fin (boutons, filtres,
cartes sans ombre, avec un filet), une boutique dense (corps à 14 px, six
vignettes par rangée, photo du haut en bandeau), Troop dans l'assistant, et
le bouton de la lettre d'information lisible sur la bande marine.

## Polices

Hébergées ici (`fonts/`), jamais chez Google : Inter variable (100–900),
JetBrains Mono 400 et 500, sous-ensembles latin, latin-ext, cyrillic,
cyrillic-ext. Source : paquets npm `@fontsource-variable/inter`,
`@fontsource/jetbrains-mono` 5.3.0. Licence SIL Open Font License 1.1
(`fonts/LICENSE-*.txt`).

## Historique

- 12/11/2026 : première version (spécification « Franchise Generation »,
  marine `#0A1C33` + émeraude `#02C9A0`, Archivo + Inter).
- 26/11/2026 : refonte « pro » B2B (accueil marine à deux colonnes).
- 03/12/2026 : Trooper, copie pour la boutique d'agents IA ; retrait des
  kits cobots et des assistants métier cobots ; ajout des postes Trooper.
- 29/11/2026 (MyCobotBuddy) : style Apple ultra-minimaliste aux couleurs de Trooper (ce
  fichier). L'accueil marine, l'émeraude, Archivo et le monogramme provisoire
  sont retirés. Puis : plus de pilules, trait plus fin, textes plus petits,
  boutique dense, le vrai Troop en entier sur une tuile bleue en logo, et
  l'assistant d'achat horizontal où Troop accompagne le client. Deux modes
  (Kupuj, Rozwiązania i SaaS), 20 assistants métier, et le même assistant pas
  à pas en mode SaaS, avec Troop en couleur secondaire cyan.
