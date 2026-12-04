# Trooper (« Troop ») — l'assistant vocal du PDG

Une page mobile : on parle à Troop, il répond à voix haute. Il est relié aux
dépôts GitHub et aux API de l'entreprise, range tout ce que le PDG sait
(idées, décisions, savoir-faire, personnes, risques), documente les classes,
lance des audits avec des sous-agents, et sert d'outil de passation pour le
futur repreneur. Son caractère et ses algorithmes sont une table que le PDG
affine (chaque changement est une version, réversible).

Design : le design system de L'Atelier By pour l'interface (Ruby Red #8D1D2C,
Beige #EAE4DC, Abricot ; Gotham pour le texte, Vank pour les titres — polices
dans `public/trooper/fonts/`), et le robot des planches du paquet de design
(`public/trooper/trooper-robot.js`, design v2 : la bouche suit la voix en continu, et `public/trooper/motions.css`).
L'humeur de Troop colore le halo derrière lui.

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

Son propre conteneur, derrière le Traefik du serveur WSB, et une **porte provisoire** (mot de passe Apache, utilisateur
`trooper`) sur tout le site, l'API comprise, jusqu'à la connexion par SMS du lot 3. Apache donne `REMOTE_USER` à PHP :
c'est une vraie connexion (`tr_vraie_connexion`).

- `docker/` : l'image `trooper-web` (`php:8.3-apache` ; gd, intl, zip, pdo_mysql ; librsvg2-bin, fontconfig, cron),
  `apache.conf` (DocumentRoot `/srv/trooper/current/public`, `SetEnv PROJET_CONFIG /srv/trooper/config.php`, la porte
  sur tout le site, `<Location />`, sans rien qui dépende de l'adresse du client ; ni `/server-status`, ni `/icons/`, ni
  liste de dossiers), `cron` (l'horloge des rapports, toutes les 5 minutes, sous www-data), `fonts.conf` (les polices
  de la marque), `compose.yml` (projet `trooper` : `trooper-web` et `trooper-db`, MariaDB 11.4 sur un réseau interne
  sans sortie ; `trooper-web` voit `/srv/trooper` en **lecture seule**, sauf `donnees/` et `cles/`).
- `.github/workflows/trooper.yml` : à chaque push qui touche `trooper/`, la suite des tests ; sur `main`, et seulement si
  la variable GitHub `TROOPER_DOMAINE` existe, `wsm version $SHA` puis `wsm trooper $SHA $TROOPER_DOMAINE` par la clé
  de `wsm-deploy`. Un déploiement à la fois (groupe `trooper-deployer`) ; si `main` a déjà avancé, il ne fait rien
  (un push plus récent qui touche `trooper/` déploie ; sinon, à la main, plus bas).
- `wsm trooper <sha> [<domaine>]` (serveur/wsm) : refuse un sha qui n'a pas la forme `^[0-9a-f]{7,40}$`, un domaine
  mal formé, tout autre argument, et un dépôt de wsm qui n'est pas à ce commit ; puis lance `bin/deployer.sh` du commit.
  `wsm version` et `wsm trooper` prennent le même verrou (`/run/wsm-depot.lock`) : l'un après l'autre.
- `bin/deployer.sh` : copie `trooper/` du commit dans `/srv/trooper/releases/<sha>/` (git archive), crée une fois ce qui
  manque (mots de passe, configuration, porte), construit l'image (si elle ne se construit pas, rien ne change), bascule
  `current`, lance les conteneurs, vérifie avec le `bin/sante.sh` du commit (lu dans git, jamais celui de
  `releases/`) ; en échec, l'ancienne version reprend sa place. Rejoué, il ne retire au sort aucun mot de passe et ne
  réécrit ni la configuration ni la porte. Garde 5 versions. Un lien symbolique à la place d'un fichier ou d'un dossier
  de `/srv/trooper` est refusé (rien ne change).
- `bin/sante.sh [-k] [--local] [--porte <fichier>] [--attendre <s>] <url>` : `GET <url>/api/etat.php` sans la porte →
  401, avec → 200 et du JSON. N'affiche que des codes et une taille.

À la main, sur le serveur WSB :

```bash
sudo wsm version <sha> && sudo wsm trooper <sha>          # le domaine déjà donné est gardé
sudo wsm version <sha> && sudo wsm trooper <sha> <domaine>  # la première fois, ou pour en changer
cat /srv/trooper/precedente                               # la version d'avant : pour y revenir, la même commande
sudo bash /srv/webshops/depot/trooper/bin/sante.sh --local https://<domaine>   # -k tant que le certificat n'est pas là
docker logs trooper-web ; docker logs trooper-db
```

### Où sont les mots de passe

Le déploiement tourne depuis GitHub Actions, dont le journal est **public** : aucun mot de passe n'y est écrit. Ils sont
tirés au sort sur le serveur, une seule fois, et ne se lisent qu'en root, dans leurs fichiers :

| Fichier (`/srv/trooper/`) | Contenu | Droits |
|---|---|---|
| `porte.motdepasse` | le mot de passe de la porte (utilisateur `trooper`) : `sudo cat /srv/trooper/porte.motdepasse` | root, 0600 |
| `porte.htpasswd` | son empreinte (bcrypt), lue par Apache ; hors du site servi | root:www-data, 0640 |
| `db.env` | les mots de passe de MariaDB (utilisateur `trooper`, root), lus par compose pour `trooper-db` | root, 0600 |
| `config.php` | la configuration de Trooper (dsn, utilisateur et mot de passe de la base, `donnees`, `cles`) | root:www-data, 0640 |
| `cles/` | la clé maîtresse (`maitre.key`, créée par Trooper) qui chiffre les secrets des réglages et des connexions | www-data, 0700 |
| `donnees/` | les données hors base (instantanés des dépôts, journaux des sous-agents) | www-data, 0750 |
| `db/` | la base (volume de `trooper-db`) | 0700 |
| `releases/`, `current` | les versions copiées du dépôt, et celle en ligne | root, 0755 |

Dans `trooper-web`, `/srv/trooper` est monté en lecture seule, au même chemin : le site ne peut rien y poser (ni code,
ni configuration, ni porte) ; il n'écrit que dans `donnees/` et `cles/`, montés à part, et dans `/tmp` du conteneur.
`sante.sh` se lance depuis le dépôt de wsm (`/srv/webshops/depot`, à root), jamais depuis `releases/`.

www-data est celui de l'image (Debian : uid et gid 33, comme sur Ubuntu) : `deployer.sh` le lit dans l'image à chaque
déploiement et règle les propriétaires en conséquence. `porte.motdepasse` reste : le déploiement s'en sert pour vérifier
la porte. Changer le mot de passe de la porte : `sudo rm /srv/trooper/porte.htpasswd /srv/trooper/porte.motdepasse`,
puis `sudo wsm trooper <sha>` (un nouveau est tiré au sort). Ne jamais effacer `db.env` : la base garde son mot de
passe, et `deployer.sh` refuse d'en tirer un autre quand la base existe. Pas encore de sauvegarde de la base
(`wsm sauvegarde` ne couvre que les boutiques).

### Mise en route (tâche 8 du lot 1, une fois le domaine connu)

- [ ] Sur le serveur WSB, une fois : `wsm docker-init` fait (Traefik détecté), et la ligne sudoers de `wsm trooper`
  (GitHub ne relance pas `installer.sh`) : `sudo visudo -f /etc/sudoers.d/wsm-deploy`, ajouter
  `, /usr/local/sbin/wsm trooper *` au bout de la ligne.
- [ ] Le DNS du domaine mène au serveur WSB.
- [ ] `TROOPER_DOMAINE` posé dans les variables du dépôt GitHub (Settings → Secrets and variables → Actions →
  Variables) ; un push sur `main` qui touche `trooper/` déploie (le journal finit par « Trooper … en ligne »).
- [ ] Sur le serveur : `sudo bash /srv/webshops/depot/trooper/bin/sante.sh --local https://<domaine>` → vert, sans `-k`.
- [ ] Le mot de passe de la porte (`sudo cat /srv/trooper/porte.motdepasse`) remis au PDG de vive voix : jamais dans une
  conversation, un ticket ni git.
- [ ] Sur le serveur du cockpit (consultant_BO livré) : `php shared/bin/trooper_jeton.php` tire UN jeton de Trooper
  (clé commune `trooper_jeton_service` du cockpit), affiché une fois. Le même jeton sert les connexions `cockpit`,
  `marketing` et `social` (il n'y a plus de `MAR_TROOPER_TOKEN`). Relancé, il remplace le jeton : à ressaisir partout.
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
- [ ] Les clés de la plateforme (Anthropic, ElevenLabs, SMSAPI) saisies dans les réglages du socle (la roue → Clé API),
  par la porte provisoire.
- [ ] Une question « combien de magasins ? » posée au socle répond avec le chiffre du cockpit, pendant que le Troop
  actuel (consultant_BO) continue de servir le PDG, inchangé.

## Les clés

Toutes se règlent dans la roue → Clé API (ou Dépôts et API pour GitHub), et ne vont jamais vers le téléphone.

- **Claude** : la clé qui existe déjà. Troop la cherche dans cet ordre : celle
  collée dans sa roue, `config.php` du projet, celle du cockpit (Paramètres ›
  Connecteurs), la clé commune `anthropic_api_key` d'`erp_cles`, puis
  `ANTHROPIC_API_KEY` / `WSM_ANTHROPIC_API_KEY`.
- **Crédit Anthropic** : Anthropic ne donne pas le solde par API. Le PDG relève
  le solde dans la Console et le note dans la roue ; Troop affiche « ≈ … $ » en
  soustrayant ce qui est dépensé depuis — toute l'organisation avec une clé
  admin (roue, ou `erp_cles` « anthropic_admin_key »), sinon Troop seulement.
- **ElevenLabs** (voix et dictée) : la roue, sinon `erp_cles` sous
  `elevenlabs_api_key`, sinon `ELEVENLABS_API_KEY`.
- **SMSAPI** (SMS) : le jeton et l'expéditeur dans la roue, sinon `erp_cles`
  « smsapi_token », sinon `SMSAPI_TOKEN`.
- **GitHub** : les 28 dépôts de l'entreprise (samsam2703MFC, ThaiZu) sont
  connus ; les publics se lisent sans jeton, les 6 privés en attendent un, à
  coller dans la roue → Dépôts et API ou à ranger dans `erp_cles` sous
  `github_token`. À la première ouverture, une synchronisation part seule.
  L'écriture ne sert qu'aux pull requests que le PDG confirme à l'écran.
- **API de l'entreprise** : le registre est rempli par la synchronisation
  (hôtes trouvés dans le code, noms des variables de clés) et par les audits.
  Troop n'appelle une API (en GET seulement) que si le PDG l'a permis et a
  collé une clé de lecture pour elle.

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
- **Les visuels** : Troop part d'un modèle éprouvé (annonce 4:5, annonce A4,
  produit 4:5), regarde son propre rendu et le corrige (3 essais au plus) avant de
  le proposer ; les photos viennent du site de la marque et de la **Médiathèque de
  l'ERP**, en lecture seulement.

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

- API Messages en flux, version `2026-10-21`, appel HTTP direct comme les
  autres appels Claude de WSB (`lib/claude.php`).
- **Le modèle** : celui choisi dans la roue ; Fable 5.2 depuis le 03/12/2026
  (Sonnet 5.5 du 29/11 au 03/12), un autre choix fait ensuite dans la roue est
  gardé. Le plafond du jour de la roue reste en place (il est atteint environ
  4 fois plus vite qu'avec Sonnet). « Toujours le plus puissant » reste au choix :
  `GET /v1/models` une fois par jour, le plus haut de gamme (Fable > Mythos > Opus
  > Sonnet > Haiku, puis la version), `claude-opus-5-5` en relais.
- **Effort automatique** (roue → Effort, actif par défaut) : rapide pour un
  bonjour ou une question simple, Extra (`xhigh`) dès qu'il y a du travail
  (chiffres, code, analyses, SMS…) ; désactivé, Extra pour tout ; les
  sous-agents restent en Extra. Réflexion adaptative avec les
  notes de progrès entre les outils ; relais côté serveur si le modèle refuse
  (`fallbacks: "default"`).
- Historique en ajout seulement : le prompt système d'une conversation est
  figé ; le contexte du moment et les changements de caractère arrivent en
  message « system » ajouté. Une conversation par jour (roue → Conversation →
  « Nouvelle » pour repartir de zéro, la mémoire reste).
- Sous-agents : chacun dans son processus PHP (`worker.php`), 6 au plus en
  même temps par défaut (réglable dans la roue) ; un processus mort est relancé (3 essais).

## Fichiers

```
public/trooper/index.html, app.js, app.css   la page (onglets Trooper · Questions · Mémoire, la roue)
public/trooper/voix.js                       voix (ElevenLabs ou navigateur, bouche synchronisée, bips) et oreille (Scribe ou téléphone)
public/trooper/trooper-robot.js, motions.css le robot du design (v2, bouche paramétrique)
public/trooper/manifest.webmanifest, sw.js, troop-*.png   la PWA (manifeste, service worker, icônes)
public/trooper/api/*.php                     parler (flux), etat, questions, reglages, caractere, memoire, depots, dossier,
                                             voix, ecoute, credit, salut, connexion, affiche (aperçu PNG, PDF A4)
visuel/modeles/*.svg               les modèles des visuels (annonce 4:5, annonce A4, produit 4:5)
src/*.php                          base, schéma, caractère, Claude, dépôts, outils, boucle, missions, voix, SMS, crédit
bin/worker.php                     un sous-agent (ligne de commande)
tests/e2e_trooper.php              le test de bout en bout (faux serveur Claude, SQLite, vrais processus)
tests/e2e_cockpit.php              le mode cockpit (base MySQL de test)
```

## Vérifier

```bash
php trooper/tests/e2e_trooper.php
php trooper/tests/reparation_historique.php
```
