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

`assets/logo.svg` : **le vrai Troop, en entier** — la planche TRP-001
« Content » tirée telle quelle du handoff (tête, corps, bras ; contour marine,
écran marine, yeux jaunes), posée sur une tuile bleue `#3D5AFE` aux coins
arrondis, comme une icône d'app. Il est dans l'en-tête, le pied et l'onglet.

Un logo déposé depuis la console (Ustawienia → Sklep) l'emporte sur celui-ci.

## L'assistant d'achat : Troop tout au long du chemin

`ds.json` → `"asystent": "Troop"` allume, juste sous la photo, l'assistant
d'achat de la boutique commune (section « asystent » de Układ strony, qui se
coupe depuis la console) et lui donne le nom de Troop. C'est une frise
horizontale : **catégorie → type → modèle → quantité → panier**. Troop, en
entier, se tient au-dessus de l'étape en cours et change d'humeur en chemin :
il salue (TRP-004), il cherche (TRP-018), il a une idée (TRP-020), il lève le
pouce (TRP-066). Fichiers source : `assets/troop/troop-*.svg` ; ils sont
recopiés en `data:` dans `theme.css`.

## Deux modes : « Kupuj » et « Rozwiązania i SaaS »

Décision du 29/11/2026 (maquette C, avec la barre de l'assistant de la
maquette B). `ds.json` → `"tryby": true` met dans l'en-tête un contrôle
segmenté :

- **Kupuj** (l'accueil) : la barre de Troop à la place de la photo. Un seul
  champ pour chercher ou demander : un nom, un code (COB-P15), un besoin
  (« paletyzacja kartonów »). Troop répond pendant la frappe, avec le kit que
  la question appelle (à ajouter d'un coup) puis les produits, chacun avec son
  « + ». L'assistant pas à pas est TOUJOURS visible dessous. La boutique est en trois
  colonnes : rayons et disponibilité, grille, panier toujours visible.
- **Rozwiązania i SaaS** (`/rozwiazania`) : les kits de `ds.json` →
  `rozwiazania` (Paletyzacja, Pick & place, CNC, Pierwszy cobot, Przegląd
  roczny), chacun avec « Kup zestaw » (tout le kit au panier) et « Zapytaj o
  wdrożenie » ; puis les rayons de `rozwiazania_kategorie` (SaaS, intégration,
  sur mesure), le panneau intégrateurs et l'aide de Troop.

  En tête de cette page, **le même assistant pas à pas** que dans Kupuj
  (29/11/2026 : « fais le même wizard, avec une autre couleur de Troop »),
  sur les seuls rayons de `rozwiazania_kategorie` : SaaS → sorte → modèle →
  quantité → panier. L'assistant reste **blanc**, comme dans Kupuj ; il porte
  la classe `asystent--saas`, et seul **Troop** y change de **couleur
  secondaire** : corps blanc et contour marine inchangés, bandeau et oreilles
  `#8FDDE6` au lieu du lilas, yeux, bouche et antenne `#4FE0EC` (le ton
  « Écoute » de la palette du handoff). Sources : `assets/troop/troop-saas-*.svg`.

**Asystenci zawodowi** (assistants métier, 29/11/2026) : en tête de la page
Rozwiązania, 20 postes tenus par un cobot assisté par IA — 6 en alimentaire
(Nadziewacz ciast, Krojący wypieki, Pakowacz, Układacz na tacki, Pomocnik
piekarza, Operator pakowarki), 8 en industrie (Spawacz, Operator CNC,
Operator prasy, Operator wtryskarki, Montażysta, Operator wkrętarki,
Szlifierz, Operator klejenia), 6 en logistique (Depaletyzator, Paletyzator,
Kompletujący zamówienia, Pakowacz e-commerce, Sortujący paczki, Operator
załadunku taśmy). Un kit avec `rola` (le poste) et `branza` (spozywcza,
przemysl, logistyka — noms dans `branze`) est un assistant ; `ai` désigne la
licence logicielle du kit (monitoring, maintenance prédictive ou programmation
hors ligne), marquée « AI » sur la carte. « Zatrudnij asystenta » met tout le
kit au panier. Les outils spécialisés absents du catalogue (torche de
soudage, poche à douille, couteau) passent par le produit « Chwytak na
zamówienie, projekt i prototyp » : aucun produit ni prix n'est inventé.

Un kit cite des **identifiants de produits** du catalogue (stables) ; ses mots
(`slowa`) sont ceux qui le font proposer par Troop. Les rayons se citent par
leur **nom**, parce que leurs numéros changent d'un serveur à l'autre.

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
- 29/11/2026 : style Apple ultra-minimaliste aux couleurs de Trooper (ce
  fichier). L'accueil marine, l'émeraude, Archivo et le monogramme provisoire
  sont retirés. Puis : plus de pilules, trait plus fin, textes plus petits,
  boutique dense, le vrai Troop en entier sur une tuile bleue en logo, et
  l'assistant d'achat horizontal où Troop accompagne le client. Deux modes
  (Kupuj, Rozwiązania i SaaS), 20 assistants métier, et le même assistant pas
  à pas en mode SaaS, avec Troop en couleur secondaire cyan.
