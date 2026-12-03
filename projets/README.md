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
- `_wsb/stockage.php`, public : seulement les clés du devis en ligne (le couple
  confirme, réagit) ; rien d'autre ne se lit ni ne s'écrit.
- `_wsb/prive/stockage.php`, toutes les clés, derrière le mot de passe du
  projet (Apache, Basic, en https).

Les écrans internes (Back office, Poczta, Super admin, Asystent rozmowy,
Retroplan, Karta misji) demandent le mot de passe ; le site, le formulaire et le
devis en ligne restent ouverts.

## Entrée des écrans internes : la porte générale WSB

La même que celle des consoles de boutique (`generique/backoffice/php-api/logowanie_wsb.php`) :
numéro de téléphone → code de 6 chiffres par SMS (valable 5 minutes) → session de 24 heures.
Seuls les numéros de la liste reçoivent un code ; la page répond pareil pour les autres.

- **Où ça se règle** : siège BuddyCorp → **Logowanie**. La table des sklepy (base centrale
  `wsb_sklepy`) : un numéro, un code de 3 lettres (les 3 premières du nom : `olaflora` et
  `olaflora-sklep` → **OLA**), les sites qu'il couvre. Pour chaque sklep, la liste
  `numer; imię; rola` (table des clés, chiffrée, sous `sklep-ola`). Le compte SMSAPI de
  l'entrée : `smsapiwsb` (à défaut, celui du siège).
- **Adresse du panel** : `https://olaflora.pl/admin`, la connexion si besoin (logo du projet,
  `app/marka.php` ; polices et couleurs de son design system, `_ds/…/tokens`), sinon le Back
  office tout de suite. Aussi `https://olaflora.pl/logowanie` (« Wyloguj »).
- **Langue** : la page de connexion et le SMS sont en polonais, en français si `app/marka.php`
  dit `'langue' => 'fr'` (The Franchise Buddy : `/tfb/admin`, couleurs `'kolory'` du site).
  Un numéro se tape avec l'indicatif (+32…, +33…) : « 0470… » est refusé comme illisible.
- **La boutique dans le Back office** : « Sklep · produkty i zamówienia » (barre latérale, `adapt.js`)
  ouvre sa console à `https://olaflora.pl/sklep/backoffice/` (`app/marka.php` : `'sklep'`), sans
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

## Ola flora, CMS de la page publique

Back office → STRONA → « strony » édite la page publique (`Ola flora - wesela v2`)
telle qu'elle est dans le zip : chaque texte, chaque photo, chaque adresse de
lien (mail, téléphone, Instagram), le menu, la galerie des réalisations (photos,
ordre, légendes, catégories, noms des filtres) et le bandeau de la page d'accueil.

- La liste des sections n'est écrite nulle part : `adapt.js` (`ofCms`) la lit dans
  le gabarit de la page publique, au chargement du back office ; chaque élément a
  une clé stable (`home:t1a2b3c4d` = onglet + empreinte du texte d'origine).
  La page publique applique la MÊME règle : un nouveau zip garde ce qui a été
  publié, tant que le texte d'origine ne change pas.
- « edytuj » → brouillon enregistré en base (`draft_value`, photos `state=draft`),
  « Publikuj na żywo » → en ligne (`published_value`, `published_at`),
  « Przywróć » → retour au texte du zip. Une section n'existe en base
  (`of_page_sections`) qu'à partir du premier geste.
- « ＋ dodaj zdjęcie z dysku » : la photo est réduite dans le navigateur (2000 px,
  JPEG), gardée en base (`of_media` + `of_media_blobs`), elle survit à un nouveau
  zip, et servie par `_wsb/app/zdjecie.php?id=…`.
- Points d'entrée : `_wsb/app/strona.php` (public, seulement le publié),
  `_wsb/app/zdjecie.php` (public, photos envoyées), `_wsb/prive/app/cms.php`
  (mot de passe : brouillon, publication, retour, envoi d'une photo),
  `_wsb/prive/app/dane.php` (ce que le back office affiche au chargement).
- Un lien n'accepte que `https://`, `mailto:` ou `tel:`.
- **Sezonowo w sklepie** (oferta, maquette B validée) : un bandeau glissé après
  « 05 Kwiaty ». Une ligne par saison dans la section « Sezonowo w sklepie » de
  la page oferta : `nazwa | od (dd.mm) | do (dd.mm) | link do sklepu`, dates
  valables chaque année, une saison n'apparaît qu'entre ses dates ET avec un
  lien ; sans saison visible, pas de bandeau. Titre, texte et photos des deux
  cartes s'éditent comme le reste de la page. D'office : Wianki 01.11–31.12,
  vers `sklep/#katalog` (la boutique `olaflora-sklep`, servie à
  /olaflora/sklep/) ; Dekoracje świąteczne reste en 1re ligne SANS lien, donc
  masquée (28/11/2026 : le sklep ne vend plus que les wianki), un lien la rallume.
  Photo de la carte « Wianki » : `projets/olaflora/zdjecia/sezon-wianki.webp` (le
  wianek à l'orange du sklep), copiée par wsm dans `_wsb/zdjecia/` à chaque push.

## Ola flora, la page publique en PL · EN · DE

- Sélecteur « PL · EN · DE » dans le menu (`?lang=en`, gardé dans le cookie
  `olaflora_lang`, pas dans localStorage, que `stockage.js` envoie au serveur).
- `app/slownik.php` : le dictionnaire PL → EN / DE, écrit à la main (291 textes :
  page, légendes et `alt` des photos, menu, filtres, bandeau, formulaire). Clé = le
  texte polonais d'origine.
- CMS : trois sites dans « strony » (`ola flora · PL / EN / DE`). EN et DE éditent les
  textes et les listes (photos et adresses sont communes) sous la clé `en:…` / `de:…`
  de `of_page_sections`. Ordre à l'affichage : la section de la langue, sinon la
  traduction du texte polonais publié, puis du texte d'origine, sinon le polonais.
- Le formulaire (seul ou embarqué dans l'onglet « formularz ») est traduit au
  chargement (gabarit + chaînes du code, jamais un identifiant) ; ses réponses à choix
  reviennent en polonais au serveur, la langue est notée dans `of_inquiries.source`
  (`formularz-en`, `formularz-de`). Le formulaire embarqué enregistre désormais ses
  demandes (avant : seulement `FormularzWizard.dc.html` ouvert seul).
- Le bandeau « sezonowo » renvoie vers la boutique dans la langue de la page
  (`sklep/?lang=en`, `?lang=de`).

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
