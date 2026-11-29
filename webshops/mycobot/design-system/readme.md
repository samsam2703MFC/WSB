# MyCobotBuddy — design system

Boutique d'accessoires et de formations pour cobots, avec une offre SaaS.

**Direction (29/11/2026, décision du PDG)** : garder le **style Apple** de la
boutique commune, **ultra-minimaliste**, aux couleurs de **Trooper** (« Troop »,
l'assistant IA de la société), avec **seulement le logo de Troop, de temps en
temps, petit**. Pas de mascotte en grand, pas d'effets « dessin animé ».
Le même jour, des précisions : **le vrai Troop, en bleu, comme logo**, et **pas de
pilules — des rectangles aux coins arrondis partout, un trait plus fin**.

Source des couleurs et du logo : le handoff « Trooper — assistant IA mobile »
(28/11/2026), planches du robot (`packs/`).

## Ce que la boutique reçoit

| Rôle (contrat) | MyCobotBuddy | Pourquoi |
| --- | --- | --- |
| `--brand-700` / `--brand-900` | `#1B1F4B` | la marine de Troop : contours et écran du robot |
| `--action` / `--on-action` | `#1B1F4B` / `#FFFFFF` | UN bouton : la pilule marine, partout |
| `--accent-500` | `#1B1F4B` | monochrome : l'accent est la marine |
| `--accent-400` | `#FFC933` | le jaune de Troop (yeux, antenne) — seulement en sur-titre sur fond marine |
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

## Le logo de Troop, et où il paraît

`assets/logo.svg` : **le vrai Troop, en bleu** — la tête de la planche TRP-001
« Content » tirée telle quelle du handoff (contour marine, écran marine, yeux
jaunes, joues roses), posée sur une tuile bleue `#3D5AFE` aux coins arrondis,
comme une icône d'app. Elle paraît :

- dans l'en-tête et le pied (le logo de la boutique, 34 à 40 px), et en favicon ;
- **une seule fois dans la page** : 40 px au-dessus de l'offre aux intégrateurs
  (`theme.css`, en `data:` car la feuille est imprimée dans la page).

Un logo déposé depuis la console (Ustawienia → Sklep) l'emporte sur celui-ci.

## `theme.css` est court exprès

L'habit « Apple » de `generique/shop/shop.css` fait le travail. La marque ne
corrige que : aucun libellé en capitales espacées, pas de pictogrammes Szoko
dans le bandeau du haut, titres serrés, les formes que shop.css arrondit en
dur (boutons à 980 px, champ de la lettre, petits boutons ronds) ramenées à
des rectangles aux coins arrondis, un trait plus fin (boutons, filtres,
cartes sans ombre, avec un filet), l'apparition de Troop, et le bouton de la
lettre d'information lisible sur la bande marine.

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
- 29/11/2026 : style Apple ultra-minimaliste aux couleurs de Trooper (ce
  fichier). L'accueil marine, l'émeraude, Archivo et le monogramme provisoire
  sont retirés. Puis : plus de pilules, trait plus fin, textes plus petits, et
  le vrai Troop des planches sur une tuile bleue en logo.
