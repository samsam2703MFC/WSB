# Makiety — Trooper (« Troop »), l'assistant vocal (28.11.2026)

Première proposition, à valider avant d'écrire le moindre code. Les chiffres et
les textes sont des exemples.

- `0-planche.png` — les six écrans côte à côte.
- `1-accueil` — la page vide : Troop au repos, le bouton rouge pour parler, le
  clavier à gauche, la roue des réglages en bas à droite.
- `2-ecoute` — tu parles : il penche la tête, son antenne capte, tes mots
  s'écrivent en direct.
- `3-repond` — il répond à voix haute ; le texte déjà dit est foncé, la suite
  plus claire. Il cite ce qu'il a lu et propose de ranger la décision.
- `4-questions` — l'onglet Questions : chaque question avec la tête que Troop
  faisait ; une question en cours montre ses sous-agents et leur avancement.
- `5-reglages` — la roue : modèle (toujours le plus puissant), effort, voix,
  caractère, dépôts et API, mémoire, dossier du repreneur.
- `6-caractere` — la table du caractère et des algorithmes, versionnée.
- `7-emotions` — les neuf humeurs. La scène prend la couleur de l'humeur.

Sources : `zrodla/szablony/*.html`, le robot dans `zrodla/troop.js` (SVG, une
humeur par appel, réutilisable tel quel dans la vraie page). Pour refaire les
images : `node docs/makiety-trooper/zrodla/rendu.js`.

Polices : Baloo 2 (la voix de Troop, les titres) et Work Sans (l'interface),
copiées du design system de Poszła w las.

## La vraie page (28.11.2026, après le paquet de design)

`vraie-page/` : captures de la page qui tourne (`projets/trooper/site`), au
design system de L'Atelier By (Ruby Red, Beige, Abricot ; Gotham, Vank) avec
le robot des planches, sur un faux serveur Claude et des données d'exemple.
`vraie-page/0-planche.png` : les huit écrans côte à côte.
