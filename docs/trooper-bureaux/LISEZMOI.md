# Captures : les bureaux de l'assistant commercial (lot 2)

12/12/2026. Les écrans **réels** de l'onglet Bureaux de l'espace client Trooper,
rendus contre `generique/trooper` servi par `php -S` sur une base SQLite semée.
Ils reprennent la maquette validée par le PDG le 12/12/2026
(`docs/trooper-assistant-commercial/bx-*.png`). Le fonctionnement est décrit dans
la section « Bureaux » de `generique/trooper/README.md`.

## Refaire les captures

```
node docs/trooper-bureaux/rendre.js                 # tout, langues par défaut
node docs/trooper-bureaux/rendre.js bx-siege         # un écran
node docs/trooper-bureaux/rendre.js --langues en,pl  # ces langues, bureau et iPhone 13
```

- Il faut PHP 8 (CLI, `pdo_sqlite`) et Node avec Playwright (Chromium). Aucun réseau.
- `semer.php` sème une base neuve dans un dossier temporaire : la marque Fournil
  Mercier, le siège (Namur, Louvain-la-Neuve), le franchisé de Wavre (Wavre,
  Rixensart), la connexion au cockpit, la correspondance des quatre magasins et
  la liste légère du cockpit (dont une demande hors zone), écrite directement
  dans `wsm_ai_bureaux`. Les dates sont relatives au moment du rendu (« reçue hier », « il y a 6 min »).
- Le détail d'une demande et « Relier » appellent le cockpit en direct : le
  serveur reçoit une doublure (`DOSSIER/doublure.php`, par `auto_prepend_file`)
  qui répond depuis `DOSSIER/cockpit.json`. Elle n'existe que dans le dossier
  temporaire, jamais dans le code de production.
- Avant chaque capture `bx-relie`, `semer.php DOSSIER --remettre` rend le lead
  « à relier », puis le bouton jaune « Relier à … » est cliqué.
- Sans `--langues` : chaque écran en français, au bureau (1280 px, x2, page
  entière) et sur l'iPhone 13 ; `bx-bureaux`, `bx-demande`, `bx-siege` et
  `bx-relier` aussi en polonais et en néerlandais sur l'iPhone 13.
- Le script signale une page qui déborde en largeur, un élément qui dépasse de
  sa carte et toute erreur de la page ; il sort alors en 1.

## Les captures

| Capture | Ce qu'elle montre | Maquette |
|---|---|---|
| `bx-bureaux-{bureau,iphone13}-fr`, `bx-bureaux-iphone13-{pl,nl}` | Le franchisé : ce qui attend (Troop), à traiter (une demande en retard), en cours, en ligne sur 30 jours, une demande hors zone (à lire seulement), le bouton vers le dashboard, la lecture du cockpit. | `bx-bureaux` |
| `bx-demande-{bureau,iphone13}-fr`, `bx-demande-iphone13-{pl,nl}` | Une demande Meta pas vue depuis 26 h : ses 4 étapes, ses coordonnées lues en direct et non gardées, d'où elle vient ; « Faire l'onboarding dans le dashboard », « Ouvrir dans TF Buddy ». | `bx-demande` |
| `bx-questionnaire-{bureau,iphone13}-fr` | Une demande du questionnaire du magasin, à valider (personnes, jours, message). | (pas d'écran dans la maquette) |
| `bx-horszone-{bureau,iphone13}-fr` | Une demande du questionnaire hors zone (Liège, pour Wavre) : lue en direct, à lire seulement, aucun bouton jaune. | (pas d'écran dans la maquette) |
| `bx-siege-{bureau,iphone13}-fr`, `bx-siege-iphone13-{pl,nl}` | Le siège : trois leads Meta à relier avec le motif du cockpit, le tableau par magasin (chaque magasin mène à ses demandes), puis les demandes des magasins qu'il exploite lui-même (Namur, Louvain-la-Neuve) avec le choix du magasin, la lecture du cockpit. | `bx-siege` |
| `bx-relier-{bureau,iphone13}-fr`, `bx-relier-iphone13-{pl,nl}` | Relier un lead : le motif du cockpit dit par Troop, la suggestion par le code postal (Louvain-la-Neuve, 1348, la plus proche de 1410), le choix du magasin, réservé à qui valide. | `bx-relier` |
| `bx-relie-{bureau,iphone13}-fr` | Après « Relier » : le message, deux leads restent, Louvain-la-Neuve (un magasin du siège) compte une demande de plus, qui rejoint ses demandes à traiter. | `bx-relie` |
| `bx-connexion-{bureau,iphone13}-fr` | Connexions › Cockpit du réseau (siège) : l'adresse, le jeton (ses 4 dernières lettres), ce qu'il ouvre, la correspondance des magasins, les 3 dernières lectures. | `bx-connexion` |

Écarts voulus avec la maquette : les données (le lead à relier va vers
Louvain-la-Neuve, la plus proche par le code postal ; la maquette disait Wavre),
le bandeau de démonstration et celui de l'essai, et l'onglet Prospects qui n'est
pas encore construit. Le motif d'un lead à relier vient du cockpit, en français.
Le chemin du dashboard (« Livraison › Bureaux › Ajouter un bureau ») reste en
français dans les quatre langues : le dashboard du cockpit n'existe qu'en français.
