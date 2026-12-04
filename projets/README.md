# Projets à part (pas des boutiques)

Un projet = un site livré tel quel (par exemple un projet Claude Design exporté en
zip : pages `.dc.html`, `support.js`, design system, photos), installé sur le
serveur par `wsm projet <nom> <lien du zip>` sous `http://<IP>/<nom>/`, avec SA
base MySQL `<nom>`.

Les pages ne sont PAS modifiées, à une ligne près : `_wsb/stockage.js`, glissé en
tête de chaque page, fait aller ce que la page range dans le navigateur
(`localStorage`) dans la base MySQL du projet (table `of_store`, une ligne par
clé, chaque version gardée dans `of_store_historia`). Les mêmes données sur tous
les appareils, sauvegardées avec le serveur.

- `_wsb/stockage.js`, chargé en premier : lit les données du serveur
  (synchrone, avant le code de la page), puis envoie chaque `setItem` /
  `removeItem` au serveur.
- `_wsb/stockage.php`, public : aucune clé ; rien ne s'y lit ni ne s'y écrit.
- `_wsb/prive/stockage.php`, toutes les clés, derrière le mot de passe du
  projet (Apache, Basic, en https).

Les écrans internes (Back office, Poczta, Super admin, Asystent rozmowy,
Retroplan, Karta misji) demandent le mot de passe ; le site public reste ouvert.

## Entrée des écrans internes : la porte générale WSB

La même que celle des consoles de boutique (`generique/backoffice/php-api/logowanie_wsb.php`) :
numéro de téléphone → code de 6 chiffres par SMS (valable 5 minutes) → session de 24 heures.
Seuls les numéros de la liste reçoivent un code ; la page répond pareil pour les autres.

- **Où ça se règle** : siège BuddyCorp → **Logowanie**. La table des sklepy (base centrale
  `wsb_sklepy`) : un numéro, un code de 3 lettres (les 3 premières du nom : `tfb` → **TFB**), les sites
  qu'il couvre. Pour chaque sklep, la liste `numer; imię; rola` (table des clés, chiffrée,
  sous `sklep-tfb`). Le compte SMSAPI de
  l'entrée : `smsapiwsb` (à défaut, celui du siège).
- **Adresse du panel** : `https://<domaine du projet>/admin`, la connexion si besoin (logo du projet,
  `app/marka.php` ; polices et couleurs de son design system, `_ds/…/tokens`), sinon le Back
  office tout de suite. Aussi `https://<domaine du projet>/logowanie` (« Wyloguj »).
- **Langue** : la page de connexion et le SMS sont en polonais, en français si `app/marka.php`
  dit `'langue' => 'fr'` (The Franchise Buddy : `/tfb/admin`, couleurs `'kolory'` du site).
  Un numéro se tape avec l'indicatif (+32…, +33…) : « 0470… » est refusé comme illisible.
- **La boutique dans le Back office** : « Sklep · produkty i zamówienia » (barre latérale, `adapt.js`)
  ouvre sa console à `https://<domaine du projet>/sklep/backoffice/` (`app/marka.php` : `'sklep'`), sans
  second code : `_wsb/sklep.php` demande au siège un lien d'une minute (`?k=`, signé pour cette
  console, au compte et au rôle de la personne). La console tire `../shop/` (styles, photos) de
  `/sklep/shop/`, non indexé.
- **Liste vide** : le mot de passe du projet (`projets/<nom>/htpasswd`), vérifié par
  `brama.php` et `straz.php`, Apache ne le demande plus lui-même.
- **Le lien** : `wsm` dépose `projets/<nom>/centrala.php` (la clé du site, dérivée de la
  maîtresse ; hors du site, root:www-data 640) à chaque push. Le projet signe ses requêtes au
  siège avec elle (`logowanie_api.php`, servi au seul 127.0.0.1 sous `wsb-centrala.wewn`) et ne
  voit ni la liste, ni le jeton SMSAPI.
- **Apache** (`wsm`, `projet_sms`) : les écrans internes sont réécrits au niveau du site vers
  `_wsb/brama.php` (en direct : refusés) ; `_wsb/straz.php` passe avant chaque script de
  `_wsb/prive/`.
- **Session** : table `wsb_dostep_sesje` de la base du projet ; toutes les 15 minutes le siège
  redit si le numéro a toujours un compte (retiré : session fermée). Session finie pendant un
  enregistrement : `stockage.js` garde le changement, renvoie à la connexion, puis l'envoie.

## Un site qui vit dans le dépôt : `projets/<nom>/site/`

Sans zip : `wsm projet <nom>` (lien vide) copie `projets/<nom>/site/` tel quel, puis le code
commun `projets/_wsb` (porte des écrans internes, API privée) et `app/` du projet, comme pour un
zip. Les pages ne reçoivent PAS `stockage.js` : ce qu'elles gardent dans le navigateur y reste.
Chaque push le remet à jour (`wsm projets-depot`). Première installation : workflow « Nouveau
serveur (wsm) », action « projet », boutique `<nom>`, domaine vide.

## The Franchise Buddy, le site (`projets/tfb`, 03/12/2026)

Le site public de The Franchise Buddy, l'ERP des réseaux de franchise, repris de la maquette V4
validée (canvas « Site-Boutique / Site-Acheter / Site-Panier ») : HTML, CSS et JavaScript simples,
servi à `https://<IP>/tfb/` (le nom de domaine se donne dans `projets/tfb.conf`).

- **Pages** : `index.html` (boutique : ouverture, l'écosystème BuddyCorp, rayons, recherche,
  captures, comparatif des formules, devis à droite), `abonnement.html` (les cinq choix),
  `panier.html` (lignes, société à facturer, paiement souhaité, envoi), `merci.html`.
- **L'écosystème** : l'ERP (The Franchise Buddy), les agents IA de Trooper qui s'y branchent, les
  cobots de MyCobotBuddy dans les magasins (les agents de terrain). Les liens vers les sites du
  groupe suivent la règle de la ligne BuddyCorp (`generique/shop/buddycorp.php`) : voisins sur
  l'IP (`/trooper-agents/shop/`, `/coboty/shop/`), sinon seulement une adresse connue.
- **Tarifs** : `site/assets/tarifs.json`, le seul endroit. Le site les affiche, le serveur
  recalcule chaque demande avec eux (le navigateur n'envoie que des choix). Prix indicatifs,
  pas encore validés au 03/12/2026.
- **Panier** : dans le navigateur (`localStorage`, clé `tfb_panier`) jusqu'à l'envoi. Aucun
  paiement en ligne : une demande de devis, confirmée par l'équipe.
- **Demandes** : `_wsb/app/demande.php` (public, JSON seulement, champ piège, 5 par heure et par
  adresse, 300 par jour) → table `tfb_demandes` (`schema.sql`), numéro `TFB-AAAA-NNNN`.
- **Back office** : `/tfb/admin` (la porte générale WSB : SMS si le sklep a des comptes, sinon le
  mot de passe du projet), puis « Back office.dc.html » : les demandes, à traiter ou traitées, par
  `_wsb/prive/app/demandes.php`.
- **Test** : `php generique/backoffice/php-api/tests/e2e_tfb.php` (hors ligne, SQLite).

## Trooper, retiré (28/11/2026)

L'assistant vocal du PDG ne tourne plus ici : il vit dans le dépôt
consultant_BO (`trooper/`), sur le serveur du cockpit (`/trooper/`). Le projet
installé sur ce serveur se retire par l'action « supprimer », boutique
`trooper` (`wsm supprimer` retire aussi un projet, après sauvegarde de sa base).
