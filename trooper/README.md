# Trooper (« Troop ») — l'assistant vocal du PDG

Une page mobile : on parle à Troop, il répond à voix haute. Il est relié aux
dépôts GitHub et aux API de l'entreprise, range tout ce que le PDG sait
(idées, décisions, savoir-faire, personnes, risques), documente les classes,
lance des audits avec des sous-agents, et sert d'outil de passation pour le
futur repreneur. Son caractère et ses algorithmes sont une table que le PDG
affine (chaque changement est une version, réversible).

Design : le thème de chaque client (lot 3 du socle, Task 6 : ses couleurs, ses polices déposées, son logo, le nom et
l'icône de son appli, réglés au back office, section « Thème ») posé sur le thème Trooper par défaut (les couleurs de
`generique/trooper/trooper.css`, les polices du système, le nom « Trooper ») ; aucune police ni couleur d'un client dans
le dépôt. Le robot des planches du paquet de design (`public/trooper-robot.js`, design v2 : la bouche suit la voix en
continu, et `public/motions.css`) garde ses couleurs : un thème ne le touche pas.

## L'écran

- **La scène** (onglet Trooper) : les bulles s'empilent à droite, celles de Troop pointent vers le robot en bas à
  gauche ; l'échange qui se termine passe dans le fil, pâli (deux échanges gardés).
- **Le repos** : à l'ouverture, après « Nouvelle » et une minute sans geste après la dernière réponse, plus de bulles
  ni de fil : le robot en grand au centre, sa phrase dessous. La question suivante remet la scène.
- **Les agents, à faire défiler** (au siège seulement) : au repos, un glissement à gauche ou à droite (ou les flèches du
  clavier) passe de Troop à chaque agent : son portrait à son humeur du jour, son nom, une petite jauge ronde de son score
  (sur 150 %, à la couleur de l'humeur, le score au centre), l'humeur et le ton à côté, et l'heure de la mesure. Un agent
  pas encore mesuré aujourd'hui affiche « pas encore mesuré ». Sous le robot, **l'anneau** : Troop et les agents en mini,
  chacun à son humeur, sur un cercle en perspective ; il tourne au glissement, et toucher un mini le montre au centre.
  Retour à Troop après 2 minutes sans geste, et à chaque question. Les humeurs sont remesurées par le serveur toutes les
  5 minutes pour les postes dont la mesure a plus d'une heure (3 à la fois, sans Claude) : l'écran ne calcule rien à
  l'ouverture.
  **Son humeur et pourquoi** (03/12/2026) : la carte d'un agent montre « H2 · content », une phrase courte qui donne
  la raison, et l'heure de la mesure ; si l'agent reste montré un instant (0,7 s), Troop la dit à voix haute (un autre
  glissement coupe la voix). Une seule raison, le fait seul (« 179 références sous le stock minimum. », « On finirait à
  98 % de l'objectif, encore 5 h d'ouverture. ») ; quand ça coince, la vraie cause. L'objectif du jour est jugé sur la
  projection de fin de journée (réalisé + ce que les heures restantes rapportent d'habitude), pas sur le réalisé du
  matin ; l'accueil (« on est à xx % ») reste sur le réalisé.
- **Les positions de Troop** : au repos, après 30 secondes sans geste, il change de position toutes les 40 à 60 secondes
  (assis sur un tabouret, au téléphone, couché, zen, rêveur, il chante, lit, bâille…) ; la nuit (22 h – 6 h), il est couché
  ou dort. Après un quart d'heure sans geste, il se couche et dort. Un toucher le réveille.
- **L'ouverture** : une salutation de sapeur, toujours nouvelle (préparée d'avance) ; une ancienne erreur n'est plus
  réaffichée, la dernière réponse est dans Questions.
- **Questions** : les missions en cours et terminées, et ce qui attend la confirmation du PDG (« Confirmer » /
  « Refuser ») : un SMS, une suppression dans la Formation, une pull request.
- **La pastille d'état** dit « serveur en panne » (ou « hors ligne » sans réseau), la raison en message ; la roue
  s'ouvre quand même et dit pourquoi.
- **Le caractère** : accent standard (plus d'accent street), plus franc et cynique, réponses écrites courtes (3 à
  8 lignes) ; il crie de temps en temps quand quelque chose ne va pas.
- **Les langues de l'écran** (lot 3) : français, polski, English, Nederlands. Avant la connexion, les liens FR PL EN NL
  sous la carte (sinon la langue du navigateur) ; ensuite, Réglages → Langue (le bouton au nom de la personne, en
  haut). Troop parle toujours français. Le texte français est la clé (`tr_t` / `t`), les traductions sont dans
  `lang/<langue>.php` ; après un texte ajouté : `php bin/textes.php` (il refait `public/lang/*.json` et dit ce qui
  manque).
- **Le thème** (lot 3) : back office → Troop → Thème. Huit couleurs nommées et les cinq des graphiques, les polices
  déposées (.otf, .ttf, .woff2, 2 Mo au plus) puis celle des titres et celle du texte, le logo (PNG, ou SVG simple : ni
  script, ni feuille de style, ni lien externe, ni métadonnées d'un logiciel de dessin), le nom, le nom court et
  l'icône de l'appli (PNG carré, 512 px au moins), le fond de son écran de démarrage. Un aperçu en direct, un seul
  « Enregistrer », « Revenir au thème Trooper ». Sans session (l'écran de connexion), et dans la console de
  l'exploitant : le thème Trooper.
- **Le back office s'ouvre sur « Que veux-tu faire ? »** (lot 3) : tant que la mise en route n'est pas finie, la carte
  « Terminer la mise en route » reprend l'assistant « Bienvenue » à la première étape non faite (vos connexions, en
  lecture seule ; votre équipe, « + une personne » ; vos agents, un interrupteur chacun ; la fin, ce qui reste). Chaque
  étape s'enregistre en avançant ; « Plus tard » ramène à l'accueil. Finie, elle ne revient plus ; « Ajouter une
  personne » et « Choisir mes agents » restent sur l'accueil. Au dirigeant seul ; les autres ont, comme avant,
  « Le back office est réservé au siège (profil Dirigeant). »

## En ligne (consultant_BO)

`https://185.180.206.46/trooper/` — livré avec le cockpit (`shared/bin/deploy.sh` : alias `/trooper/`, dossier privé
`/var/lib/consulant_bo/prive/trooper`). Pas de mot de passe pour le moment (la connexion du siège du cockpit revient
avec `TR_CONNEXION_EXIGEE`). Le micro demande https.

Une vraie application (PWA) : roue → Application → « Installer Troop » (sur iPhone, Safari : Partager → « Sur l'écran
d'accueil ») ; l'icône est la tête du robot, un appui long ouvre Questions ou Mémoire, la page se rouvre sans réseau
(l'API, elle, demande le réseau). Roue → Conversation → Notifications : prévenu quand une mission finit,
téléphone verrouillé.

Ce Troop-là sert le PDG jusqu'au lot 5 ; le socle (ci-dessous) se met en route à côté, sans le toucher.

## Le socle sur le serveur WSB (lot 1)

Son propre conteneur, derrière le Traefik du serveur WSB. Plus de porte Apache depuis le lot 3 : la page et ses
fichiers sont publics, l'API se ferme elle-même sans session.

**On entre par un code SMS** (lot 3). La page demande le numéro de portable ; si c'est celui d'une personne active
d'un client actif (le dirigeant, posé à la création du client, ou une personne ajoutée au back office), un code à
6 chiffres part par SMS, au nom de la plateforme (son jeton SMSAPI, « Mise en route »). La réponse de la page est la
même que le numéro ait accès ou non. Le bon code ouvre une session de 30 jours chez ce client ; un numéro chez
plusieurs clients choisit alors son compte. Sans session, l'API répond 401 (`{"connexion": true}`), qu'il y ait un
client ou dix : personne n'est le PDG par défaut. Le détail : `CLAUDE.md`, « La connexion par code SMS ».

- `docker/` : l'image `trooper-web` (`php:8.3-apache` ; gd, intl, zip, pdo_mysql ; librsvg2-bin, fontconfig,
  fonts-dejavu-core, cron ;
  `php.ini-production`, puis `php.ini` du socle : mémoire 256M, corps de POST 32M, envois 8M), `apache.conf`
  (DocumentRoot `/srv/trooper/current/public`, `SetEnv PROJET_CONFIG /srv/trooper/config.php`, sans porte (l'API
  se ferme elle-même sans session), sans rien qui dépende de l'adresse du client ; ni `/server-status`, ni `/icons/`, ni liste de
  dossiers), `cron` (l'horloge des rapports, une seule ligne, `php bin/worker.php rapports`, toutes les 5 minutes, sous
  www-data : un passage à la fois, sous le verrou `donnees/verrous/rapports.lock`, et un processus par client actif,
  4 à la fois, tué au-delà de 600 s ; sa sortie dans `donnees/plateforme/journaux/rapports.log` ; à la main, toujours en
  www-data : `docker exec -u www-data trooper-web php /srv/trooper/current/bin/worker.php rapports`), `compose.yml` (projet `trooper` :
  `trooper-web` et `trooper-db`, MariaDB 11.4 sur un réseau interne sans sortie ; `trooper-web` voit `/srv/trooper` en
  **lecture seule**, sauf `donnees/` et `cles/`), `compose.certificat.yml` (l'étiquette du résolveur de certificats de
  Traefik, ajoutée seulement quand le `traefik.env` de wsm en donne un). L'image n'a aucune police de marque : le rendu
  des visuels d'un client lit SA configuration de polices, écrite dans ses données
  (`donnees/clients/<client>/rendu/`), qui voit `donnees/clients/<client>/polices`, puis les polices libres de la
  plateforme (DejaVu, paquet `fonts-dejavu-core`, `/usr/share/fonts/truetype/dejavu` ; les mêmes pour tous les
  clients) : les familles génériques (sans-serif, serif, cursive) y mènent, et toute famille sans police (aucune
  font-family, un fichier manquant) à DejaVu Sans, jamais à une autre police du dossier (DejaVu Math TeX Gyre du
  paquet `fonts-dejavu-extra`, par exemple). Sans elles, ou sans DejaVu Sans ou DejaVu Serif dans le dossier (un
  `polices_libres` qui mène à d'autres polices), le rendu est refusé et `worker.php visuel <client>` le dit, en nommant
  les familles introuvables.
- `.github/workflows/trooper.yml` : à chaque push qui touche `trooper/`, la suite des tests, l'image `trooper-web`
  construite (ses réglages PHP et ses extensions vérifiés) et `compose.yml` lu avec des variables d'essai ; sur `main`,
  et seulement si la variable GitHub `TROOPER_DOMAINE` existe, `wsm version $SHA` puis `wsm trooper $SHA
  $TROOPER_DOMAINE` par la clé de `wsm-deploy`. Un déploiement à la fois (groupe `trooper-deployer`) ; si `main` a déjà
  avancé, il ne fait rien (un push plus récent qui touche `trooper/` déploie ; sinon, Actions → Trooper (socle) → Run
  workflow sur `main`, ou à la main, plus bas). Lecture seule du dépôt (`permissions: contents: read`).
- `wsm trooper <sha> [<domaine>]` (serveur/wsm) : refuse un sha qui n'a pas la forme `^[0-9a-f]{7,40}$`, un domaine
  mal formé, tout autre argument, et un dépôt de wsm qui n'est pas à ce commit ; puis lance `bin/deployer.sh` du commit.
  `wsm version` et `wsm trooper` prennent le même verrou (`/run/wsm-depot.lock`) : l'un après l'autre.
- `bin/deployer.sh` : copie `trooper/` du commit dans `/srv/trooper/releases/<sha>/` (git archive), crée une fois ce qui
  manque (mots de passe, configuration), construit l'image (si elle ne se construit pas, rien ne change), bascule
  `current`, lance les conteneurs, vérifie avec le `bin/sante.sh` du commit (lu dans git, jamais celui de
  `releases/`) ; en échec, l'ancienne version reprend sa place. Rejoué, il ne retire au sort aucun mot de passe, ne
  réécrit pas la configuration, et ne touche pas aux droits d'un `donnees/` ou d'un `cles/` qui existe avant
  de les régler ; `donnees/plateforme/journaux/` est créé par www-data lui-même (`setpriv`, util-linux). Garde 5 versions. Un lien
  symbolique à la place d'un fichier ou d'un dossier de `/srv/trooper` est refusé (rien ne change).
- `bin/sante.sh [-k] [--local] [--attendre <s>] <url>` : `GET <url>/api/etat.php` avec le cookie d'une session qui
  n'existe pas → 401 et `{"connexion": true}` de Trooper : l'application a lu la base et refuse comme il faut (sain) ;
  une base en panne répond 503, une page en panne 500 (pas sain). N'affiche que des codes et une taille. `--local` joint le Traefik de cette
  machine sans passer par le DNS ; sans lui, le DNS du domaine est vérifié aussi.

À la main, sur le serveur WSB :

```bash
sudo wsm version <sha> && sudo wsm trooper <sha>          # le domaine déjà donné est gardé
sudo wsm version <sha> && sudo wsm trooper <sha> <domaine>  # la première fois, ou pour en changer
cat /srv/trooper/precedente                               # la version d'avant : pour y revenir, la même commande
sudo bash /srv/trooper/current/bin/sante.sh --local https://<domaine>   # -k tant que le certificat n'est pas là
sudo bash /srv/trooper/current/bin/sante.sh https://<domaine>           # par le DNS, comme un téléphone
docker logs trooper-web ; docker logs trooper-db
sudo tail /srv/trooper/donnees/plateforme/journaux/rapports.log         # l'horloge des rapports (cron)
```

### Où sont les mots de passe

Le déploiement tourne depuis GitHub Actions, dont le journal est **public** : aucun mot de passe n'y est écrit. Ils sont
tirés au sort sur le serveur, une seule fois, et ne se lisent qu'en root, dans leurs fichiers :

| Fichier (`/srv/trooper/`) | Contenu | Droits |
|---|---|---|
| `db.env` | les mots de passe de MariaDB (utilisateur `trooper`, root), lus par compose pour `trooper-db` | root, 0600 |
| `config.php` | la configuration de Trooper (dsn, utilisateur et mot de passe de la base, `donnees`, `cles` ; facultatifs : `fuseau_defaut`, un nom IANA, le fuseau de la plateforme et des clients sans réglage `fuseau`, UTC sans lui ; `polices_libres`, le dossier des polices libres de la plateforme, `/usr/share/fonts/truetype/dejavu` sans lui) | root:www-data, 0640 |
| `cles/` | la clé maîtresse (`maitre.key`, créée par Trooper) qui chiffre les secrets des réglages et des connexions | www-data, 0700 |
| `donnees/` | les données hors base : `clients/<client>/` (instantanés des dépôts, journaux des sous-agents, photos, affiches, polices, modèles et rendus des visuels), `plateforme/` (les journaux de la plateforme) | www-data, 0750 |
| `donnees/plateforme/journaux/` | `rapports.log`, la sortie du cron des rapports (créé par le déploiement, sous www-data) ; d'un client en panne ou tué, une ligne neutre seulement (« client 2 : en panne ») : le détail est dans `donnees/clients/<client>/journaux/rapports.log` | www-data, 0750 |
| `donnees/verrous/` | les verrous du cron des rapports (`rapports.lock`, puis `rapports.<client>.lock`, chacun avec le numéro du processus qui le tient ; le verrou d'un client déjà pris : son processus sort à 0 sans rien écrire), hors de tout dossier de client (créé par le déploiement, sous www-data) | www-data, 0750 |
| `db/` | la base (volume de `trooper-db`) | 0700 |
| `releases/`, `current` | les versions copiées du dépôt, et celle en ligne | root, 0755 |

Dans `trooper-web`, `/srv/trooper` est monté en lecture seule, au même chemin : le site ne peut rien y poser (ni code,
ni configuration) ; il n'écrit que dans `donnees/` et `cles/`, montés à part, et dans `/tmp` du conteneur.
À la main, `sante.sh` se lance depuis `/srv/trooper/current/bin/` (à root, en lecture seule dans le conteneur), jamais
depuis `/srv/webshops/depot` : ce dépôt est monté en écriture dans le conteneur des boutiques, et root y lancerait ce
qu'un autre a pu y poser. Le déploiement, lui, prend le `sante.sh` du commit, lu dans git.

www-data est celui de l'image (Debian : uid et gid 33, comme sur Ubuntu) : `deployer.sh` le lit dans l'image à chaque
déploiement et règle les propriétaires en conséquence. Les `porte.motdepasse` et `porte.htpasswd` d'avant le lot 3 ne
servent plus : le déploiement ne les crée ni ne les lit, et ne les efface pas (une version d'avant le lot 3, si l'on y
revenait, en a besoin). Une fois le lot 3 en ligne, sans retour prévu :
`sudo rm /srv/trooper/porte.htpasswd /srv/trooper/porte.motdepasse`. Ne jamais effacer `db.env` : la base garde son mot de
passe, et `deployer.sh` refuse d'en tirer un autre quand la base existe.

### Les sauvegardes, avant de vraies données

`wsm sauvegarde` ne couvre que les boutiques : rien ne sauvegarde encore Trooper. Avant d'y mettre de vraies données,
sauvegarder **ensemble** la base ET la clé maîtresse : les secrets en base (clés de la roue et de la plateforme, jetons des
connexions) ne se lisent qu'avec la `maitre.key` du même moment ; l'une sans l'autre ne rend pas les secrets.

```bash
d=/root/sauvegardes/trooper-$(date +%F); sudo install -d -m 0700 "$d"
sudo docker exec trooper-db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb-dump -u root --single-transaction trooper' \
  | sudo tee "$d/trooper.sql" >/dev/null
sudo cp -p /srv/trooper/cles/maitre.key "$d/" && sudo chmod 0600 "$d/trooper.sql"
```

Les deux ensemble ouvrent tous les secrets : à garder hors du serveur, en lieu sûr, jamais dans git ni une conversation.

### La clé maîtresse illisible

Si `cles/maitre.key` est illisible pour www-data ou n'a pas 32 octets (copiée de travers, créée par root…), les
secrets se lisent vides (« clé à ressaisir » dans la roue) et chaque écriture d'un secret échoue (« clé maîtresse
illisible ») tant que le fichier est là. La reprise :

```bash
sudo stat -c '%U %a %s' /srv/trooper/cles/maitre.key   # attendu : www-data 600 32
# à root (bin/connexion.php lancé en root sur une installation neuve, avant son refus) : le rendre à www-data
sudo docker exec trooper-web chown www-data:www-data /srv/trooper/cles/maitre.key
# sinon (mauvaise taille, ou clé d'une autre installation) : la mettre de côté ; Trooper en crée une neuve à la première
# écriture d'un secret
sudo docker exec -u www-data trooper-web mv /srv/trooper/cles/maitre.key /srv/trooper/cles/maitre.key.illisible
```

Avec une clé neuve, les anciens secrets sont perdus : ressaisir les clés de la plateforme (Anthropic, clé admin,
ElevenLabs : `p ecrire …`), celle de la roue (SMSAPI), les jetons GitHub (Dépôts et API) et le jeton des connexions
(`e ecrire …`, « Mise en route ») ; les sessions ouvertes restent (elles ne gardent aucun secret chiffré), un code
SMS demandé juste avant ne vaut plus (en redemander un). Une `maitre.key` sauvegardée avec la base (plus haut) les rend sans rien ressaisir.

### Mise en route (tâche 8 du lot 1, une fois le domaine connu)

- [ ] Sur le serveur WSB, une fois : `wsm docker-init` fait (Traefik détecté), et la ligne sudoers de `wsm trooper`
  (GitHub ne relance pas `installer.sh`) : `sudo visudo -f /etc/sudoers.d/wsm-deploy`, ajouter
  `, /usr/local/sbin/wsm trooper *` au bout de la ligne.
- [ ] Le DNS du domaine mène au serveur WSB.
- [ ] `TROOPER_DOMAINE` posé dans les variables du dépôt GitHub (Settings → Secrets and variables → Actions →
  Variables) ; un push sur `main` qui touche `trooper/` déploie (le journal finit par « Trooper … en ligne »).
- [ ] Sur le serveur : `sudo bash /srv/trooper/current/bin/sante.sh https://<domaine>` → vert, sans `-k` ni `--local`
  (le DNS et le certificat vérifiés comme un téléphone les voit).
- [ ] **Le premier client** (lot 2 du socle), avant les clés et les connexions : sans session, chaque appel de la
  page répond 401 « connexion exigée », qu'il y ait un client ou non (`bin/sante.sh` le prend pour une réponse saine).
  Le slug : 2 à 40 minuscules et chiffres, un tiret seulement entre deux (la règle de la console). Le téléphone : le
  numéro de portable du dirigeant, obligatoire (il y reçoit son code de connexion ; sans lui, rien n'est créé). Son
  caractère de départ est posé avec lui.

  ```bash
  p() { sudo docker exec -it -u www-data trooper-web php /srv/trooper/current/bin/plateforme.php "$@"; }
  p client-creer "<nom du client>" <slug> <téléphone>
  p clients                                         # numéro · slug · nom · statut
  ```

  Seul le numéro donné ici est une personne (le dirigeant). Les autres (PDG, consultants, franchisés) s'ajoutent au
  back office (une personne, son profil, son portable) : la connexion n'en crée aucune, et un numéro qui n'est une
  personne active d'aucun client actif ne reçoit pas de code (la page répond la même chose qu'à un numéro connu).
  Depuis le lot 3, la console de l'exploitant fait la même chose à l'écran (« Nouveau client », ligne suivante).
- [ ] **L'exploitant et sa console** (lot 3, Task 2) : `https://<domaine>/console/`. L'exploitant s'ajoute sur le
  serveur seulement ; il entre par un code SMS à son numéro, comme l'appli (seul un exploitant actif en reçoit un).
  Sa session (12 heures) est à part de celle d'un client. Il y crée les clients (« Nouveau client » : le client, ses
  sociétés, son dirigeant, son budget du mois, le résumé), règle leur budget, les suspend (leurs missions
  s'arrêtent), ouvre leur appli en lecture seule (l'accès support : 2 heures, chaque requête au journal, aucune
  écriture, même un cache gardé par une lecture), et pose les clés, les prix et le plafond des sous-agents de la plateforme (les secrets masqués).

  ```bash
  x() { sudo docker exec -it -u www-data trooper-web php /srv/trooper/current/bin/exploitant.php "$@"; }
  x ajouter <téléphone avec indicatif> "<nom>"     # +32…, +48…
  x liste                                          # numéro · nom · téléphone · actif ou retiré
  x retirer <téléphone>                            # ses sessions tombent tout de suite
  ```
- [ ] **Un serveur déjà en service au lot 1** (ses fichiers directement dans `donnees/` : `depots/`, `journaux/`,
  `photos/`, affiches) : le premier appel du lot 2 passe la base au multi-clients et crée le client 1 (« Client 1 »,
  `client-1`) avec toutes les lignes du lot 1 ; ne pas le recréer par `client-creer`. Ses fichiers vont chez lui,
  `donnees/clients/1/`, juste après le déploiement du lot 2 et avant que quiconque se serve de Troop. Le contrôle de
  santé du déploiement et le cron ont pu créer `clients/1/` (ses `journaux/`, voire `photos/`) : `rsync -a` fusionne
  dans un dossier qui existe, là où `mv` refuse ou range `photos/` dans `photos/photos/`. Il prend aussi les fichiers
  cachés, et n'écrase rien (`--ignore-existing`) : un fichier qui a déjà son homonyme chez le client 1 reste où il est,
  la dernière commande le liste, à comparer à la main. rsync est sur l'hôte (`serveur/installer.sh`), pas dans
  l'image ; la commande tourne sous le propriétaire des données (`setpriv`, comme `bin/deployer.sh` : root n'agit pas
  dans un dossier que le site peut écrire). Rejouer la commande ne change rien ; `clients/`, `plateforme/` et un
  `cles/` éventuel restent où ils sont :

  ```bash
  D=/srv/trooper/donnees; u=$(sudo stat -c %u "$D"); g=$(sudo stat -c %g "$D")
  sudo setpriv --reuid="$u" --regid="$g" --clear-groups sh -c 'cd /srv/trooper/donnees && mkdir -p clients/1 &&
    rsync -a --ignore-existing --remove-source-files --exclude=/clients/ --exclude=/plateforme/ --exclude=/cles/ ./ clients/1/ &&
    find . -depth -mindepth 1 -type d -empty ! -path ./clients ! -path "./clients/*" ! -path ./plateforme \
      ! -path "./plateforme/*" ! -path ./cles ! -path "./cles/*" -delete'
  sudo find "$D" -mindepth 1 \( -path "$D/clients" -o -path "$D/plateforme" -o -path "$D/cles" \) -prune -o -print
  # rien : tout est chez le client 1 (un fichier listé a son homonyme dans clients/1 : comparer, puis trancher à la main)
  sudo ls "$D" "$D/clients/1"                       # clients plateforme · depots journaux photos…
  ```
- [ ] **Avant de tirer le jeton** (R34) : dans consultant_BO, ajouter `/dashboard/bureaux-dev` › `questionnaire.jeton` à
  `TROOPER_CHAMPS_RETIRES` (`shared/src/trooper_service.php`), avec son test, et le mettre en ligne. Ce lien permet de
  créer un client TF Buddy et un bon : Trooper ne doit jamais le lire.
- [ ] Sur le serveur du cockpit (consultant_BO livré) : `php shared/bin/trooper_jeton.php` tire UN jeton de Trooper
  (clé commune `trooper_jeton_service` du cockpit), affiché une fois. Le même jeton sert les connexions `cockpit`,
  `marketing` et `social` (il n'y a plus de `MAR_TROOPER_TOKEN`). Un jeton déjà rangé n'est pas remplacé : le script
  refuse sans `--remplacer`, et le remplacer coupe Trooper du cockpit, du Marketing et du Social d'un coup, jusqu'à ce
  que le nouveau soit saisi dans les trois connexions.
- [ ] Le câblage vérifié, une fois le jeton tiré, depuis n'importe quelle machine (`<cockpit>` : plus bas). Le jeton se
  tape sans écho et passe par l'entrée standard, jamais en argument (il serait dans `ps` et l'historique) :

  ```bash
  c=https://<cockpit>; f='X-Trooper-Jeton: faux-jeton-de-verification-0123456789'
  for u in "$c/consulant_bo/api/cockpit/stores" "$c/marketing/api/v1/marketing/campaigns" \
           "$c/marketing/social/api/v1/social/state"; do
    curl -s -o /dev/null -w "%{http_code}  faux jeton  $u\n" -H "$f" "$u"            # attendu : 401 (les trois)
  done
  read -rs J                                                                         # le vrai jeton, sans écho
  printf 'X-Trooper-Jeton: %s\n' "$J" | curl -s -o /dev/null -w '%{http_code}  GET /stores\n' -H @- \
    "$c/consulant_bo/api/cockpit/stores"                                             # attendu : 200
  printf 'X-Trooper-Jeton: %s\n' "$J" | curl -s -o /dev/null -w '%{http_code}  POST /ventes/sync\n' -X POST -H @- \
    "$c/consulant_bo/api/cockpit/ventes/sync"                                        # attendu : 403 (fermée à Trooper)
  unset J
  ```
- [ ] L'opérateur le saisit sur le serveur WSB, au terminal, à la demande (sans écho) ; jamais en argument, dans une
  conversation ni dans git. `<cockpit>` : l'adresse du serveur du cockpit (aujourd'hui celle de « En ligne
  (consultant_BO) ») :

  ```bash
  e() { sudo docker exec -it -u www-data trooper-web php /srv/trooper/current/bin/connexion.php "$@"; }
  e ecrire cockpit   https://<cockpit>/consulant_bo/api/cockpit url_formation=https://<cockpit>/formation/api/cockpit
  e ecrire marketing https://<cockpit>/marketing/api/v1/marketing
  e ecrire social    https://<cockpit>/marketing/social/api/v1/social   # design system : à côté (ds_url=… sinon)
  e ecrire landing   https://<cockpit>/landing      # API publique : pas de jeton, laisser vide (Entrée)
  e liste                                           # type, adresse, « jeton : oui / non » ; jamais le jeton
  ```

  Les connexions sont celles d'un client : le seul client de la plateforme s'il est actif ; dès qu'il y en a deux,
  suspendu compris, `e --client=<slug> ecrire …` (refusé sans : « précisez --client=<slug> »). Chaque confirmation, et
  la liste, nomment le client.
- [ ] Facultatif d'ici le lot 4 : l'adresse de l'ERP du client (réglage `erp.url`, celle de son API :
  `https://…/api/v1`), gardée pour le protocole TF Buddy. Elle ne sert plus à la connexion (le code SMS, lot 3) :

  ```bash
  e erp https://<erp>/api/v1                        # « aucun » l'efface ; e liste la montre
  ```
- [ ] Le fuseau du client (réglage `fuseau`, un nom IANA), sinon `fuseau_defaut` du `config.php` (commenté à
  l'installation), sinon UTC : « aujourd'hui », les heures des rapports et des contrôles suivent ce fuseau. Aucun écran
  ne le pose encore (lot 3) : sur le serveur, pour un client nommé, même quand il y en a plusieurs (la valeur à la
  demande, sans écho, par l'entrée standard ; vide, elle l'efface ; vérifiée comme par la roue) :

  ```bash
  p client-reglage <slug> fuseau                    # America/Montreal, Asia/Tokyo, UTC…
  ```

- [ ] La maison du client (« La maison du client », plus bas) : au client n°1, l'export du lot 5 l'apporte.
- [ ] Les clés de la plateforme, sur le serveur WSB, au terminal (la valeur à la demande, sans écho, par l'entrée
  standard ; jamais en argument) ; la roue les refuse (« clé de la plateforme ») :

  ```bash
  p ecrire anthropic.cle            # la clé Claude
  p ecrire voix.elevenlabs_cle      # voix et dictée
  p ecrire anthropic.cle_admin      # facultatif : le crédit de toute l'organisation (sk-ant-admin…)
  p ecrire anthropic.solde          # le solde relevé dans la Console, en dollars (123.45) ; daté de maintenant
  p ecrire anthropic.espace         # facultatif : l'espace Anthropic
  p ecrire sms.plateforme_cle       # le jeton SMSAPI des codes de connexion (tous les clients) : sans lui, personne n'entre
  p ecrire sms.plateforme_expediteur   # facultatif : l'expéditeur de ces SMS (refusé par SMSAPI : ils partent sans)
  p liste                           # chaque clé : réglée / absente ; jamais la valeur
  p effacer anthropic.cle_admin     # efface une clé de la plateforme (jamais sa valeur à l'écran)
  ```

  Le jeton SMSAPI d'un client (les SMS que Troop prépare pour lui) reste dans sa roue → Clé API ; celui de la
  plateforme n'envoie que les codes de connexion.
- [ ] Le dirigeant entre par son code SMS : sur son téléphone, la page, son numéro, le code reçu. Aucun mot de passe à
  lui remettre. Un numéro s'écrit avec son indicatif (+48…) ou un 0 en tête (0470…, la Belgique). Qui ne reçoit pas de
  code : 3 codes par numéro et par adresse en 15 min, 10 par numéro en une heure et 20 en 24 heures toutes adresses,
  20 demandes et 20 codes faux par adresse en une heure. Les freins d'une adresse ne bloquent qu'elle : ils tiennent
  adresse par adresse, pas contre beaucoup d'adresses (là, seuls les plafonds du numéro tiennent). Le navigateur où la
  personne est déjà entrée (son cookie d'appareil, un an) n'est pas compté dans les plafonds du numéro. Les SMS de
  connexion se voient dans la consommation du client, sans peser sur son budget.
- [ ] Au premier déploiement, derrière Traefik : la demande de code met le même temps pour un numéro qui a accès et pour
  un autre (la réponse part avant le SMS, `tr_json_puis` ; un relais qui la garde jusqu'à la fin du script, ou une
  compression, l'annulerait). Deux fois le numéro du dirigeant (il reçoit deux codes), deux fois un numéro sans compte,
  des durées du même ordre :

  ```sh
  curl -s -o /dev/null -w '%{time_total}\n' -H 'X-Trooper: 1' -H 'Content-Type: application/json' \
    -d '{"op":"code","telephone":"<numéro>"}' https://<domaine>/api/connexion.php
  ```
- [ ] **Chaque client suivant** : `p client-creer "<nom>" <slug> <téléphone>` (le téléphone de son dirigeant est
  exigé), puis, pour lui seul : ses connexions (`e --client=<slug> ecrire …`) ; son fuseau et, facultative d'ici le lot 4,
  l'adresse de son ERP, par `p client-reglage <slug> fuseau` et `p client-reglage <slug> erp.url` (`https://<erp>/api/v1`,
  vérifiée comme par `e --client=<slug> erp`) ; sa maison et son jeton SMSAPI, de même
  (`p client-reglage <slug> visuel.sites`, `… sms.smsapi_cle` : la valeur par l'entrée standard, jamais affichée) ;
  si `depots.connus` nomme des dépôts privés, les jetons GitHub qui les lisent (`… github.jeton`, « Les clés »). Les
  clés de la plateforme servent tous les clients : rien à ressaisir.
  Son dirigeant entre par son code SMS, ses consultants et franchisés aussi une fois ajoutés à son back office. Un
  numéro chez plusieurs clients choisit son compte après le bon code, et ne voit les noms de ses clients qu'alors
  (L2-R28) : le PDG d'un client qui ajoute le numéro d'une personne d'un autre client n'apprend rien de cet autre
  client, et ne bloque pas sa connexion.
- [ ] La base et `cles/maitre.key` sauvegardées ensemble (« Les sauvegardes, avant de vraies données »).
- [ ] Une question « combien de magasins ? » posée au socle répond avec le chiffre du cockpit, pendant que le Troop
  actuel (consultant_BO) continue de servir le PDG, inchangé.

## Les clés

Aucune ne va vers le téléphone. Les clés de la PLATEFORME (Claude, crédit, ElevenLabs, le SMS de connexion, les prix,
le plafond des sous-agents ; `TR_REGLAGES_PLATEFORME`, réglages du client 0) se posent dans la console de l'exploitant
(« Réglages de la plateforme », les secrets masqués ••••1234) ou sur le serveur, `php bin/plateforme.php ecrire <cle>`
(« Mise en route ») ; la roue d'un client ne les montre ni ne les écrit (403), elle dit seulement si Claude et
ElevenLabs sont là. Celles d'un client se règlent dans sa roue → Clé API (ou Dépôts et API pour GitHub). Un secret est chiffré
en base (`tr1:`, par `cles/maitre.key`) ; sans lui, Troop lit l'environnement (le déploiement n'y pose aucune clé).
Ni `erp_cles`, ni le cockpit, ni la console de WSB : le socle ne lit aucune clé ailleurs (`tests/sans_cockpit.php`).

- **Claude** (plateforme) : `anthropic.cle`, sinon `anthropic_api_key` du `config.php` de Trooper, sinon
  `ANTHROPIC_API_KEY` / `WSM_ANTHROPIC_API_KEY`. L'espace Anthropic : `anthropic.espace`, sinon
  `ANTHROPIC_WORKSPACE_ID`.
- **Crédit Anthropic** (plateforme) : Anthropic ne donne pas le solde par API. Le solde relevé dans la Console se note
  sur le serveur (`p ecrire anthropic.solde`) ; Troop affiche « ≈ … $ » en soustrayant ce qui est dépensé depuis —
  toute l'organisation avec une clé admin (`anthropic.cle_admin`, sinon `ANTHROPIC_ADMIN_KEY`), sinon Troop seulement.
- **ElevenLabs** (voix et dictée, plateforme) : `voix.elevenlabs_cle`, sinon `ELEVENLABS_API_KEY`.
- **SMSAPI** (SMS) : le jeton et l'expéditeur dans la roue (`sms.smsapi_cle`), au client seulement : sans lui, pas de
  SMS (aucun repli sur l'environnement). Les codes de connexion partent au nom de la plateforme : son jeton
  (`sms.plateforme_cle`, chiffré) et son expéditeur (`sms.plateforme_expediteur`), `p ecrire …` sur le serveur ; sans
  ce jeton, aucun code ne part (le journal du serveur le dit).
- **GitHub** : les dépôts connus du client (réglage `depots.connus`, « La maison du client ») ; les publics se lisent
  sans jeton, les privés en attendent un, à coller dans la roue → Dépôts et API (`github.jetons`, un par compte ;
  aucun repli sur l'environnement). À la première ouverture, une synchronisation part seule. L'écriture ne sert qu'aux
  pull requests que le PDG confirme à l'écran.
- **Les connexions du groupe** (cockpit et sa Formation, Marketing, Social, Landing) : leur adresse et le jeton de
  Trooper, chiffré, saisis sur le serveur par `bin/connexion.php` (« Mise en route »), jamais dans la roue.
- **API de l'entreprise** : le registre est rempli par la synchronisation
  (hôtes trouvés dans le code, noms des variables de clés) et par les audits.
  Troop n'appelle une API (en GET seulement) que si le PDG l'a permis et a
  collé une clé de lecture pour elle.

## La maison du client

Ce qui est propre à un client se règle chez lui (lot 2, tâche 7), jamais dans le code : des réglages en JSON, posés
par la page (`api/reglages.php`, au PDG ; une forme fausse est refusée en 400 avec la forme attendue,
`src/maison.php`) ou sur le serveur pour un client nommé (`php bin/plateforme.php client-reglage <slug> <cle>`, la valeur
par l'entrée standard, les mêmes vérifications), et, pour le client n°1, par l'export du lot 5, qui apporte aussi les
fichiers.

| Réglage | Forme | Sans lui |
|---|---|---|
| `visuel.polices` | `[{"famille", "fichier", "usage"}]`, fichiers `.otf` / `.ttf` dans `donnees/clients/<client>/polices` | aucune police de marque : le design system le dit, seules les familles génériques (sans-serif…) passent, rendues avec les polices libres de la plateforme (DejaVu) |
| `visuel.sites` | `["hote.example", …]` : les sites dont les photos entrent dans un visuel | les hôtes des connexions (Marketing, Landing, Social), le catalogue R2, `visuel.hotes` et la Médiathèque de l'ERP |
| `visuel.modeles` | `[{"nom", "description"}]`, `<nom>.svg` dans `donnees/clients/<client>/modeles` | aucun modèle |
| `ecoute.mots_maison` | `["un mot", …]` : les mots de la maison pour la dictée | les mots communs (Troop, Trooper, SMSAPI, ElevenLabs) et ceux de la roue |
| `ecoute.sources` | `[{"connexion": "cockpit", "chemin", "champ", "priorite", "famille", "liste", "parametres"}]` | rien n'est relu |
| `depots.connus` | `[{"nom": "compte/depot", "prive"}]` | aucun dépôt connu |
| `erp.url` | l'adresse de l'API de l'ERP (`bin/connexion.php erp` ou `bin/plateforme.php client-reglage`, jamais par la page), pour le protocole TF Buddy (lot 4) | rien d'ici le lot 4 : aucun outil ni la connexion n'appellent l'ERP |
| `fuseau` | un nom IANA | `fuseau_defaut` du `config.php`, sinon UTC |
| `bienvenue` | `{"faites": ["connexions", "equipe", "agents"], "fini": bool}` : la mise en route du back office ; posé par l'assistant « Bienvenue », jamais à la main | rien de fait : « Terminer la mise en route » à l'accueil du back office |
| `theme` | `{"couleurs": {"--accent": "#RRGGBB", …}, "polices": [{"famille", "fichier", "graisse"}], "police_titres", "police_texte", "logo", "nom_app", "nom_court", "icone", "fond_app"}` (seul l'écart au défaut est gardé), fichiers dans `donnees/clients/<client>/theme` ; posé par le back office (section « Thème »), jamais à la main | le thème Trooper (`TR_THEME_DEFAUT`) |

Ce qui est le logiciel du cockpit (contrôles de départ, questions des postes, blocs des rapports, routes connues) reste
dans le code et ne vaut que pour un client qui a la connexion `cockpit`.

## Ce que Troop lit et écrit

- **Le cockpit, en lecture** : les mêmes données que les dashboards et le back
  office (ventes, exploitation, production, réseau, visites, marketing,
  fidélité, formation, qualité, tablettes…). Fermés : le coffre-fort, les accès,
  l'administration et les routes qui lancent un travail (cron, sync, envoi…).
- **La Formation, en lecture et en écriture** ; une suppression attend la
  confirmation du PDG dans Questions.
- **Le module Marketing et le site public Landing**, en lecture.
- **Les SMS** : Troop prépare le SMS, il ne part qu'après « Confirmer et
  envoyer » dans Questions.
- **Posts Facebook et affiches** (03/12/2026) : Troop prépare un post pour une
  Page du module Social ; il ne part qu'après confirmation dans Questions. Il peut
  le **programmer** (une date et une heure, de 10 minutes à 90 jours) : le bouton
  dit alors « Programmer le lundi 30/11 à 19:00 », et le post passe « Programmé »
  dans le calendrier du siège du module Social. Une Page qui ne publie qu'en
  néerlandais refuse un post sans texte néerlandais. Il prépare aussi une
  **affiche A4** : l'aperçu s'affiche dans la réponse, avec « Télécharger le PDF
  (A4) » ; rien n'est imprimé ni envoyé.
- **Les visuels** : Troop part d'un modèle éprouvé du client (`visuel.modeles`),
  regarde son propre rendu et le corrige (3 essais au plus) avant de le proposer ;
  les photos viennent des sites du client (`visuel.sites`) ; la **Médiathèque de
  l'ERP**, en lecture seulement, viendra avec la connexion TF Buddy (lot 4).

## La voix et la dictée

- **Voix ElevenLabs**, active dès que la clé est là ; voix par défaut Siba, au
  choix dans la roue. « Rapide (Flash) » par défaut, « Qualité » au choix. La
  bouche du robot suit le minutage de la voix ; effet robot réglable. En panne,
  la voix du téléphone reprend (« Navigateur »).
- **Dictée ElevenLabs Scribe** (par défaut) : le téléphone enregistre, Scribe
  transcrit après coup, avec les noms du cockpit (magasins, franchisés,
  consultants, catégories, fournisseurs, produits) relus chaque jour, ou par
  « Relire le cockpit maintenant », plus les mots ajoutés dans la roue. En
  panne, la dictée du téléphone reprend pour la session.

## Le moteur

- API Messages en flux, version `2026-10-21`, appel HTTP direct (`src/claude.php`).
- **Le modèle** : celui choisi dans la roue ; Fable 5.2 depuis le 03/12/2026
  (Sonnet 5.5 du 29/11 au 03/12), un autre choix fait ensuite dans la roue est
  gardé. Le plafond du jour de la roue reste en place (il est atteint environ
  4 fois plus vite qu'avec Sonnet). « Toujours le plus puissant » reste au choix :
  `GET /v1/models` une fois par jour, le plus haut de gamme (Fable > Mythos > Opus
  > Sonnet > Haiku, puis la version), `claude-opus-5-5` en relais.
- **Effort automatique** (roue → Effort, actif par défaut) : rapide pour un
  bonjour ou une question simple, l'effort du travail (réglage `effort` : Élevé,
  `high`, par défaut ; Extra, `xhigh`, au choix) dès qu'il y a du travail
  (chiffres, code, analyses, SMS…) ; désactivé, l'effort du travail pour tout ;
  les sous-agents le prennent aussi. Réflexion adaptative avec les
  notes de progrès entre les outils ; relais côté serveur si le modèle refuse
  (`fallbacks: "default"`).
- Historique en ajout seulement : le prompt système d'une conversation est
  figé ; le contexte du moment et les changements de caractère arrivent en
  message « system » ajouté. Une conversation par jour (roue → Conversation →
  « Nouvelle » pour repartir de zéro, la mémoire reste).
- Sous-agents : chacun dans son processus PHP (`worker.php`), avec le client de
  sa mission ; 3 au plus en même temps par défaut (`sousagents.max`, réglable
  dans la roue, borné par `sousagents.plafond`, le plafond de la plateforme posé dans la console, 1 à 12) ; un
  processus mort est relancé (3 essais). Un client suspendu dans la console : ses missions s'arrêtent avant leur
  prochain appel à Claude, celles des autres continuent.

## Fichiers

```
public/index.html, app.js, app.css     la page (onglets Trooper · Questions · Mémoire, la roue), servie à la racine
public/voix.js                         voix (ElevenLabs ou navigateur, bouche synchronisée, bips) et oreille (Scribe,
                                       ou le téléphone)
public/trooper-robot.js, motions.css   le robot du design (v2, bouche paramétrique) ; metiers/, danses/ : les postes,
                                       les danses
public/sw.js, troop-*.png              la PWA (service worker ; icônes de Trooper : la tête du robot sur lilas) ; son
                                       manifeste est celui du thème (api/manifest.php)
public/api/theme.php, manifest.php,    le thème du client (src/theme.php) : sa feuille (variables CSS, @font-face), son
public/api/fichier.php                 manifeste, ses fichiers (theme/, polices/ du client de la session ; 404 sinon)
public/i18n.js, public/lang/*.json     les langues de l'écran : t(), le dictionnaire de la langue (produit par
                                       bin/textes.php, commité)
lang/pl.php, en.php, nl.php            les dictionnaires (texte français => traduction)
public/admin/                          le back office (au dirigeant seul)
public/console/                        la console de l'exploitant (lot 3) : clients, budget, accès support, plateforme
public/api/*.php                       parler (flux), etat, accueil, questions, reglages, caractere, memoire, depots,
                                       dossier, voix, ecoute, credit, connexion, analyse, admin, affiche (PNG, PDF A4),
                                       console (l'exploitant, sa propre session) ;
                                       _amorce.php les charge (la garde : 401 sans session)
src/*.php                              base, schéma, secrets, connexions, caractère, Claude, dépôts, outils, boucle,
                                       missions, accès, session, connexion par code SMS, voix, SMS, crédit, rapports,
                                       jauges…
bin/worker.php                         un sous-agent, et les tâches : rapports (le cron : sous un verrou, un processus
                                       par client actif, worker.php rapports <client>), mots, visuel, diag (avec le
                                       numéro du client : worker.php diag 1)
bin/connexion.php                      les connexions du groupe, saisies sur le serveur (sous www-data seulement)
bin/plateforme.php                     les clients, les clés de la plateforme, les réglages d'un client (www-data)
bin/exploitant.php                     les exploitants de la console : ajouter, retirer, liste (www-data)
bin/textes.php                         relève les textes à traduire, écrit public/lang/*.json ; --verifier
bin/deployer.sh, bin/sante.sh          le déploiement (wsm trooper) et sa vérification
docker/                                l'image trooper-web, Apache, php.ini, cron, compose
tests/*.php                            la suite (faux serveurs php -S sur 127.0.0.1, SQLite) ; outils_test.php et
                                       faux_*.php ne sont pas des tests ; fixtures/ : les modèles d'essai (la police
                                       d'essai est DejaVu Sans, libre, prise au système)
```

## Vérifier

Toute la suite, depuis `trooper/` (c'est ce que lance `.github/workflows/trooper.yml`) :

```bash
cd trooper
pkill -f 'php -S 127.0.0.1:189' || true   # un faux serveur resté d'un test arrêté
( set -o pipefail; for t in tests/[a-z]*.php; do case "$t" in */faux_*|*/outils_test.php) continue;; esac
  echo "== $t"; php "$t" | tail -1 || exit 1; done )   # s'arrête au premier test en échec
```

Un test seul : `php tests/acces.php` (ou `connexion_sms`, `console`, `e2e_trooper`, `e2e_connexions`, `secrets`, `sans_cockpit`, `isolement`…).
