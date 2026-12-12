# trooper/, l'espace client des agents IA

Servi à `/<site>/trooper/`, à côté de la vitrine (`shop/`) et de la console
(`backoffice/`). Toute la logique métier est dans la bibliothèque
`backoffice/php-api/agenci.php` (et `agenci_api.php` pour les API du client) ;
ce dossier n'est que l'interface. Guide d'exploitation :
`webshops/trooper-agents/README.md`.

## Organisation

```
index.php     l'aiguillage : ?p=<page>, en-têtes de sécurité, session, CSRF
lib.php       session, contexte (entreprise, membre, rôle), mise en page, aides
trooper.css   la feuille de style : le design system « Trooper Shop » de la
              boutique en style Apple (jetons --trp-), comme la vitrine
pages/        une page par écran, fermé au web (.htaccess) et chaque page
              s'arrête si elle n'est pas appelée par index.php
```

| Partie | Pages |
|---|---|
| Publiques | `connexion`, `essai` (agents cochés d'avance par `?agent=kod` ou `?agents=a,b,c`, au plus la limite de l'essai), `lien` (lien reçu par e-mail), `rejoindre` (invitation à rejoindre une marque : GET ne consomme rien, POST rattache un espace), `sortie` |
| Travail (tout membre) | `accueil`, `mes-agents`, `agent`, `taches`, `tache`, `validations`, `automatisations` |
| Administration (propriétaire, admins) | `admin` (mise en route), `entreprise`, `marque` (charte, logos, réseau de franchisés), `mediatheque` (photos, vidéos, documents, logos ; envoi, filtres, modification), `magasins`, `agents`, `poste`, `connaissances`, `connexions`, `equipe`, `conso`, `recharge`, `abonnement`, `confidentialite`, `export` |
| Plusieurs entreprises | `choisir` |
| Fichiers | `media` (`?p=media&id=N` : le fichier d'un média, après contrôle des droits ; 404 sans corps sinon ; aucun HTML) |

## Règles tenues partout

- **Pas de mot de passe** : un lien à usage unique (30 min). La page `lien`
  demande un clic « Continuer » (POST) : un scanner d'e-mails qui ouvre le
  lien ne le consomme pas.
- **Aucun lien de connexion n'est jamais affiché** sur une page publique, même
  quand l'e-mail n'a pas pu partir (ce serait une prise de compte).
- **CSRF** sur chaque POST ; session propre (`trooper_sid`), `HttpOnly`,
  `SameSite=Lax`, `Secure` en HTTPS ; identifiant régénéré à la connexion.
- **Rôles** : propriétaire, administrateur, collaborateur (+ « peut valider »).
  Seul le propriétaire nomme un admin, supprime l'espace ou démarre l'essai.
- **Accès support** (ouvert depuis la console) : lecture seule, tout POST
  refusé sauf la sortie, pas d'export, bandeau visible.
- **Le jeton d'une API n'est jamais renvoyé** au navigateur : on n'en montre
  que la fin, un champ vide le garde.
- **Supprimer l'espace** exige une connexion de moins de 15 minutes et le nom
  de l'entreprise recopié.
- **Fichiers privés** : les médias (photos, vidéos, documents, logos) vivent
  dans `wsm_data_dir()/trooper-medias`, dossier fermé au web (`.htaccess`).
  Un fichier n'est servi que par la page `media`, après contrôle des droits :
  sinon 404 sans corps, jamais de lien direct.
- **Droits par portée** : un média est de portée *entreprise* (le client),
  *magasin* ou *marque*. Un franchisé ne voit jamais les données d'un autre
  client ; seul le propriétaire de la marque lit, en lecture seule, ce qui
  est de portée magasin chez ses franchisés. Une invitation (`rejoindre`)
  rattache un client à une marque.
- Une tâche s'exécute après la réponse (`fastcgi_finish_request`) ; la page de
  la tâche se recharge seule tant qu'elle tourne.

## Langues

L'espace parle **français, polonais, anglais et néerlandais** (sélecteur
FR · PL · EN · NL en haut de chaque page). Le français est écrit dans le code
et sert de clé : `t('Texte', …)` (texte brut, à passer par `e()`),
`th('Texte <b>%s</b>', …)` (HTML, valeurs échappées), `tn($n, 'un', 'plusieurs')`.
Les traductions vivent dans `backoffice/php-api/agenci_lang/` (voir son
README, et `php agenci_lang/cles.php` pour le bilan). La langue : `?lang=`,
puis la session, le cookie `trooper_lang`, la langue du navigateur, sinon le
français. Le lien d'essai de la vitrine emporte la langue de la vitrine.

## En local

```bash
cd generique
WSM_DB_ENGINE=sqlite WSM_SQLITE_PATH=/tmp/trooper.sqlite WSM_DATA_DIR=/tmp/trooper \
WSM_MEDIA_DIR=/tmp/trooper/media WSM_DESIGN_SYSTEM=trooper-agents php -S 127.0.0.1:8099 -t .
```

Puis importer le catalogue (`php backoffice/php-api/migrate.php --import-katalog
../webshops/trooper-agents/katalog/katalog.json`), activer la fonction
« agenci » dans la console, et ouvrir `http://127.0.0.1:8099/trooper/?p=essai`.
Sans serveur de messagerie, le lien de confirmation se lit dans le journal des
e-mails de la console.

## Importer la charte depuis un PDF

Sur la page `marque` (propriétaire de la marque seulement), le bloc
« Importer la charte » reçoit trois sortes de fichiers : le **PDF** de la charte
(50 Mo, 100 pages au plus), des **polices** (TTF, OTF, WOFF2, 10 Mo) et des
**illustrations** (JPEG, PNG, WebP, GIF, SVG selon le serveur ; 8 Mo). Le type
est reconnu par le contenu du fichier, jamais par son nom. Chaque envoi part en
morceaux de 1 Mo (`envoi.js`, avec une barre de progression) ; un envoi
inachevé est effacé après 24 h.

1. Déposez le PDF : la médiathèque de la marque le garde, avec le **coût
   estimé** de sa lecture (pages, crédits), affiché avant tout clic.
2. « Lire la charte » : le PDF est lu, puis le fichier confié au fournisseur du
   modèle est **supprimé aussitôt**, que la lecture réussisse ou non. Les
   crédits sont comptés sur l'entreprise ; la lecture est refusée si son
   plafond global est atteint.
3. L'écran de **comparaison** montre, champ par champ, la charte actuelle et la
   proposition (ton, mots à éviter, hashtags, exemples, couleurs,
   typographies). **Rien n'est écrit sans le clic « Appliquer la
   proposition »** ; décochez ce que vous gardez. « Ignorer la proposition »
   l'efface sans rien changer.

Les polices déposées sont reliées aux typographies de la charte du même nom, et
les agents citent les typographies et les illustrations de la marque par leur
nom, leur titre et leur usage. Sans clé du service, une proposition d'exemple,
clairement marquée, remplace la lecture.

Captures (bureau 1280 px et iPhone 13, en polonais, français, anglais et
néerlandais) dans `docs/trooper-import-charte/` :
`import-<bureau|iphone13>-<pl|fr|en|nl>.png` (le bloc d'import),
`envoi-…` (un envoi en cours) et `comparaison-…` (l'écran de comparaison).

![Bloc d'import, bureau](../../docs/trooper-import-charte/import-bureau-fr.png)
![Envoi en cours, iPhone 13](../../docs/trooper-import-charte/envoi-iphone13-fr.png)
![Comparaison, bureau](../../docs/trooper-import-charte/comparaison-bureau-fr.png)

## Le solde prépayé et la recharge

Un abonnement donne des **crédits par mois et par agent**. Au-delà, une
entreprise abonnée peut payer ses tâches sur un **solde**, rechargé par carte.

- **Qui paie, dans cet ordre** : les crédits du mois du poste, puis le solde de
  l'entreprise. Si les deux sont épuisés, la tâche est refusée avant de commencer
  (jamais de dépassement facturé), avec un lien « Recharger » quand c'est le
  solde qui manque. Pas de débordement pendant l'essai, ni en mode démonstration,
  ni sur un agent dont le client a fixé un budget (`budget_client`). Le plafond
  de l'entreprise (`budget_global`) limite tous les crédits du mois, inclus et
  payés : quand c'est lui qui bloque, le message ne propose pas de recharger.
- **Le solde** est tenu en złotys, TVA comprise, en grosze (entier). La carte
  « Solde » de la page Consommation le montre en zł et en euros (cours moyen NBP
  de la boutique, arrondi à l'euro le plus proche, rien sans cours), avec le prix
  d'un crédit, le seuil d'alerte, l'état de la recharge automatique et les 20
  derniers mouvements. Ce qui n'est pas dépensé est conservé sans limite. Jamais
  négatif dans cette livraison.
- **Le prix d'un crédit** au-delà de l'inclus = coût fournisseur × (1 + **marge**)
  × **taux USD→PLN** × (1 + **TVA**). Défauts : crédit = 0,02 USD, marge 30 %,
  4,00 PLN pour 1 USD, TVA 23 %, soit 0,128 zł le crédit. Tout se règle dans la
  console, « Modele i limity » (`credit_usd`, `marge_pct`, `usd_pln`, `tva_pct`,
  `recharge_min`).
- **Recharge à la main** (page `recharge`, propriétaire et administrateurs) :
  100, 200, 500 zł ou un montant libre (50 zł au moins). C'est une vraie commande
  de la boutique (produit caché `tr-recharge`, 1 zł TTC pièce, quantité = montant),
  payée par le même Stripe, avec la même TVA et la même facture. Le solde n'est
  crédité que quand la boutique marque la commande payée (webhook signé ou session
  relue chez Stripe). Sans Stripe configuré, la recharge est indisponible : jamais
  d'argent fictif.
- **Recharge automatique** : sous un seuil, d'un montant choisi, avec la carte de
  la dernière recharge, au plus une fois par 24 h. Un échec la désactive et prévient
  le propriétaire par e-mail. Les prélèvements restés en attente sont relus par
  l'horloge, sans dépendre du webhook.
- **Alerte de solde bas** : sous le seuil de la recharge automatique, sinon sous
  50 zł, un seul e-mail au propriétaire et aux administrateurs et un bandeau en
  haut de l'espace ; pas d'autre e-mail tant que le solde n'est pas remonté au-dessus
  du seuil. L'alerte à 80 % des crédits d'un agent dit ce qui se passe au-delà
  (le solde paie, ou il faut recharger).
- **Le grand livre** (`wsm_ai_solde`) : une ligne par mouvement, montant signé,
  référence unique (`commande:<id>`, `tache:<id>`, `ajustement:…`). Types :
  `recharge`, `debit`, `ajustement`, `remboursement`. Il survit à la purge (comme
  `wsm_ai_conso`), sans libellé ni auteur, et figure dans l'export.

### Pour l'équipe

- **Marquer à la main une commande de recharge « opłacone »** dans la console de la
  boutique **crédite le solde** : c'est un geste volontaire du personnel, comme le
  rattachement d'un agent à une commande d'abonnement, et il se voit dans le grand
  livre. À ne faire que pour un paiement réellement reçu.
- Console, « Firmy klientów », fiche d'une entreprise : le **saldo**, ses mouvements,
  la **correction** (`ajustement`, montant positif ou négatif, un motif obligatoire
  que le client voit, jamais sous zéro, signée du compte console et journalisée) et
  la liste des recharges payées qui n'ont pas de ligne au grand livre, avec
  « Ponów zaksięgowanie » (idempotent, journalisé).
- **Webhook Stripe** : l'endpoint de la console (« Płatności ») doit être abonné à
  `checkout.session.*`, `payment_intent.succeeded` et `payment_intent.payment_failed`.
- **Rembourser une recharge** : un remboursement (tableau de bord Stripe, réclamation
  ou rétractation de la boutique) ne débite PAS le solde. Avant de rembourser la
  commande d'une recharge, passer d'abord la **correction négative** correspondante
  (« Koryguj saldo ») sur la fiche de l'entreprise. Si le solde a déjà été dépensé,
  le remboursement est une décision commerciale. Un événement de commande
  « trooper_double_paiement » signale un second paiement de la même recharge (deux
  onglets) : rien n'a été crédité, il est à rembourser chez Stripe.
- **La recharge automatique est livrée ÉTEINTE.** Le réglage de la console
  « Modele i limity », « Doładowanie automatyczne dla klientów » (`solde_auto_actif`),
  vaut 0 par défaut : la section « Recharge automatique » de la page Recharger et la
  mention dans la carte Solde sont cachées, l'activation est refusée, et ni
  `wsm_ai_solde_auto_verifier` ni l'horloge ne prélèvent. La relecture des
  PaymentIntents déjà en attente continue de tourner, rien de ce qui est en vol
  n'est perdu. **Ne la mettre à 1 qu'après un essai réel en mode test Stripe** :
  une recharge à la main puis une recharge automatique (carte de test, solde sous le
  seuil), en contrôlant le PaymentIntent, le crédit unique et la facture, avec le
  webhook abonné à `checkout.session.*`, `payment_intent.succeeded` et
  `payment_intent.payment_failed`. Jusque-là, le prélèvement hors session n'a été
  exercé qu'avec un transport simulé.
- Si Stripe refuse les paramètres « garder la carte » du Checkout d'une recharge, la
  recharge à la main n'est jamais bloquée : un seul nouvel essai sans client ni carte
  gardée (le Checkout simple de la boutique) et un événement `trooper_checkout_simple`
  sur la commande.

Captures (bureau 1280 px et iPhone 13, en polonais, français, anglais et
néerlandais) dans `docs/trooper-solde/` : `conso-<bureau|iphone13>-<lang>.png`
(Consommation avec un solde) et `recharge-…` (la page Recharger).

## Vérification des pages Facebook liées

Le community manager de la marque vérifie les posts des pages Facebook liées
contre la charte. Rien n'est supprimé sans validation humaine.

- **Jeton de page** : il faut un jeton de page longue durée, avec les
  permissions `pages_read_engagement` et `pages_manage_posts`. D'une manière
  générale, il s'obtient dans Meta Business Suite ou dans le Graph API Explorer,
  en générant un jeton pour la page puis en l'échangeant contre un jeton longue
  durée. Il est chiffré en base et ne ressort jamais dans une page, un journal
  ou un export.
- **Qui lie** : les admins du propriétaire de la marque, pour la page de la
  marque et pour les magasins qu'ils exploitent eux-mêmes ; les admins d'un
  franchisé, pour son propre magasin, avec une case de consentement obligatoire.
  Relier la même page conserve ses verdicts.
- **Qui valide** : les membres du client propriétaire qui peuvent valider pour
  le poste.
- **Lots** : 25 posts au plus par tâche. Le premier passage lit les 100 derniers
  posts, les suivants lisent les nouveaux ; une page inachevée reprend où elle
  s'est arrêtée. Les verdicts sont conforme, non conforme et illisible ; un
  post illisible est revérifié et jamais proposé à la suppression.
- **Suppression** : définitive sur Facebook, après validation. Les posts non
  cochés sont gardés et jamais reproposés, et un refus garde tout. Une
  validation expirée reproposera ses posts plus tard, comme un échec passager
  de Facebook. Un refus de Facebook marque le post en échec ; avant de
  le dire « déjà supprimé », le serveur le confirme par une lecture.
- **Erreurs de page** : seule une erreur Graph 4xx autre que 429 met la page en
  erreur ; il faut alors la relier.
- **Crédits** : la réserve est l'estimation par post multipliée par 25, plafonnée
  à ce qui reste, avec une seule tâche à la fois par client.
- **Limites** : Facebook seulement, et seulement les posts de la page.
- **Démonstration** : un rapport et une proposition d'exemple ; rien n'est jamais
  supprimé en mode démonstration.
- **Console** : la fiche marque montre le tableau « Strony Facebook » (magasin,
  page, statut, dernier passage), sans jeton.

## Connexion par code SMS

L'espace client s'ouvre par **un numéro de portable et un code à 6 chiffres reçu
par SMS** (plus de lien de connexion par e-mail, sauf repli ci-dessous). L'e-mail
reste pour les factures, les alertes et les invitations. Pages : `connexion`
(le numéro), `code` (le code), `portable` (« Ajoutez votre portable » ou
« Changer de numéro »). Captures dans `docs/trooper-connexion-sms/`.

- **Parcours d'un membre** : sur « Connexion », saisir son portable, puis le code
  reçu. Un numéro membre de plusieurs
  entreprises choisit ensuite son espace. La réponse est la même que le numéro
  soit connu ou non, et un code faux ou périmé se dit toujours « Code incorrect
  ou expiré ».
- **Essai** : le formulaire demande aussi le portable ; l'espace s'ouvre avec le
  code reçu (plus de lien de vérification). Le code prouve le numéro, pas
  l'adresse : tant que l'adresse n'est pas prouvée, son vrai titulaire la
  reprend avec le lien reçu par e-mail puis « Ajoutez votre portable » : son
  numéro prend alors la place de celui saisi à l'essai, et l'espace ouvert avec
  son adresse devient le sien.
- **Invitation** (équipe, franchisé) : toujours envoyée par e-mail ; en
  l'acceptant, la personne saisit son portable et le code, puis entre.
- **Ancien membre sans numéro** : le lien reçu par e-mail marche encore, mais
  il ouvre seulement « Ajoutez votre portable » (numéro, puis code), rien
  d'autre. Une fois le numéro vérifié, le lien ne connecte plus ce membre. Les
  nouveaux liens se demandent par « Recevoir un lien par e-mail » sur la page
  de connexion (`?p=connexion&par=email`).
- **Changer de numéro** : en haut de page, « Mon portable » ; on saisit le
  nouveau numéro et on le confirme par un code envoyé dessus. Un administrateur
  peut aussi effacer le numéro d'un membre de son entreprise (page Équipe,
  « Effacer le numéro » ; la colonne Portable montre le numéro masqué ou
  « À ajouter ») : le membre repasse par « Ajoutez votre portable ».
- **Numéro perdu** (téléphone perdu, plus de ligne) : l'équipe Trooper ouvre la
  fiche de l'entreprise dans la console (Firmy) et clique « Usuń numer » sur le
  membre. Le numéro est effacé de **toutes** les lignes qui le portent, dans
  toutes les entreprises de la personne (sinon le téléphone perdu ouvrirait
  encore les autres) ; chaque entreprise touchée en garde une ligne dans son
  journal, et la console dit combien de lignes ont été vidées. La personne
  demande ensuite un lien par e-mail (« Recevoir un lien par e-mail »), entre
  par ce lien, puis enregistre un nouveau numéro. Le propriétaire qui a
  lui-même perdu son numéro passe par l'équipe Trooper. Tant que le
  propriétaire a un numéro, la console ne génère pas de « Link logowania » (il
  n'ouvrirait rien) : elle dit d'effacer d'abord le numéro.
- **Numéros acceptés** : en polonais, « 600 100 200 » se lit +48 600 100 200 ;
  dans les autres langues, le numéro doit commencer par l'indicatif (« + » ou
  « 00 »), sinon un « 06 12 34 56 78 » français deviendrait un portable
  polonais. Pays pris en charge : +48, +33, +32, +31, +49, +352, +41, +44, +43,
  +420, +34, +39 ; les autres sont refusés (« Ce pays n'est pas encore pris en
  charge pour les SMS. »). Deux personnes d'une même entreprise ne partagent
  jamais un numéro. Chaque numéro posé, remplacé, changé ou effacé laisse une
  ligne dans le journal de l'entreprise (numéro masqué).
- **Adresse d'un essai ouvert par SMS** : le code prouve le numéro, pas
  l'adresse. Un lien « confirmer votre adresse » part par e-mail à la
  confirmation de l'essai (7 jours) ; il ne marche que dans le navigateur
  connecté avec ce numéro. « Mon portable » le renvoie tant que l'adresse n'est
  pas confirmée. Une commande ou une recharge n'est rattachée par e-mail qu'à
  une adresse prouvée.
- **Supprimer l'espace** (session par téléphone) : la reconnexion demandée se
  fait par un code SMS envoyé au numéro de la session.
- **Repli quand SMSAPI n'est pas réglé** : sans jeton et sans nom d'expéditeur,
  rien ne part par SMS. La page de connexion, l'essai et l'invitation reviennent
  alors au lien par e-mail d'avant, la console (Firmy) affiche une alerte, et
  personne n'est enfermé dehors.
- **Repli quand SMSAPI est en panne** (crédit épuisé, jeton refusé, expéditeur
  non validé, serveur injoignable) : l'erreur est écrite dans le journal
  d'erreurs de PHP (jamais le numéro ni le code) et une panne est notée. Pendant
  30 minutes après le dernier échec, la page de connexion montre directement le
  formulaire e-mail (« Les SMS ne partent pas pour le moment… ») et le lien
  e-mail ouvre l'espace comme avant ; ensuite, on revient au SMS. La console
  (Firmy) affiche une alerte pendant 24 h. Sur la page du code, « Pas reçu de
  SMS ? » mène toujours au lien par e-mail.
- **Réglage de SMSAPI** : dans la console, Ustawienia → SMS (clé API SMSAPI et
  nom d'expéditeur). Les SMS sont payés par Trooper, jamais prélevés sur le
  solde du client. Le texte est écrit dans la langue du membre, sans accents
  (« Trooper : votre code 123456, valable 5 min »).
- **Limites et durée** : un code vaut 5 minutes et 5 essais ; au plus 3 codes
  par numéro par quart d'heure et 10 par jour (tous usages), 50 envois par
  adresse IP par heure, 100 essais par adresse IP par quart d'heure, et 200 SMS
  par heure pour toute la boutique. Au-delà, un message « Trop de demandes »
  invite à réessayer plus tard. Le code est stocké haché. La durée de la
  session ne change pas.

Pour les tests et l'audit, `WSM_AI_SMS_FICHIER` envoie les SMS dans un fichier
au lieu de SMSAPI (jamais réglé en production) ; l'audit de mise en page le
règle seul (`tests/audit_mise_en_page/`).

## SMS du commercial

L'agent « commercial » peut rédiger un SMS pour des contacts choisis, qui part
par SMSAPI après validation de chaque ligne. Tout est dans
`backoffice/php-api/agenci_sms_commercial.php` (fonctions `wsm_ai_smsc_*`),
l'interface dans les pages `contacts` et `tache`.

- **Qui ajoute un contact, et l'accord** : un administrateur, ou un membre qui
  utilise un poste commercial, depuis la page `contacts`. La case « Ce contact a
  accepté de recevoir nos SMS » est obligatoire : sans elle rien n'est
  enregistré. La date de l'accord et l'auteur sont gardés avec le contact. Un
  numéro désinscrit ne se réinscrit que par un nouvel accord explicite
  (case dédiée).
- **Désinscription** : chaque SMS se termine par une ligne `STOP: <lien>`
  ajoutée par le serveur (jamais par la rédaction). Le lien est propre au
  contact ; il le désinscrit sans connexion. Un membre peut aussi désinscrire un
  contact depuis la page `contacts`. Un contact désinscrit ne reçoit plus rien,
  même si la ligne avait déjà été proposée. La désinscription survit à
  l'effacement : effacer un contact désinscrit garde une empreinte de son
  numéro (`wsm_ai_sms_oppositions`, jamais le numéro en clair) ; le même numéro
  ne peut être ajouté de nouveau qu'avec la case « Nouvel accord explicite ».
- **Choix des contacts dans la tâche** : la tâche « envoyer-sms » demande de 1
  à 20 contacts de l'entreprise, envoyables. Le modèle ne voit ni leur nom ni
  leur numéro, seulement une référence `C1` à `C20`, la langue et le magasin ;
  le serveur remet le nom à la place de `{nom}`.
- **Validation ligne par ligne** : chaque SMS proposé a sa case « Envoyer ce
  SMS » et son texte modifiable. Le texte est converti en ASCII. Le SMS part au
  nom de l'expéditeur affiché, avec le lien STOP. Une ligne refusée ou
  invalide n'empêche pas les autres de partir.
- **Heures** : les envois ne partent qu'entre 8 h et 21 h (Varsovie). Une
  ligne approuvée en dehors attend, l'horloge l'envoie le matin, une seule
  fois. Une ligne en attente depuis plus de 3 jours passe en échec.
- **Avant chaque envoi** : une entreprise, un poste ou un agent suspendu dans
  la console, ou un accès terminé, fait échouer la ligne avec sa raison ; le
  plafond mensuel fixé par le client pour son entreprise s'applique aussi aux
  SMS. Rien ne part et rien n'est débité.
- **Panne de SMSAPI** : la ligne attend et l'horloge réessaie ; le client ne
  voit qu'un texte neutre et traduit, le message de SMSAPI ne va qu'au journal
  d'erreurs du serveur. L'identifiant d'envoi (`idx`) porte un préfixe propre à
  l'installation, et un « déjà envoyé » de SMSAPI n'est cru que pour une ligne
  déjà présentée une première fois.
- **Coût** : une partie SMS coûte `sms_partie_pln` (réglage de la console,
  0,20 zł avant marge par défaut), convertie en crédits (au moins 1 par
  partie). Le débit n'a lieu qu'à l'envoi réussi : d'abord les crédits du mois
  du poste, puis le solde (référence `sms:<id>`, affichée « SMS nr <id> » dans
  la console). Sans solde suffisant, la ligne échoue avec sa raison et rien
  ne part.
- **Expéditeur par entreprise** : la console (fiche entreprise, « Nadawca SMS »)
  permet de fixer un nom d'expéditeur de 1 à 11 lettres ou chiffres, avec au
  moins une lettre. À renseigner seulement après son approbation chez SMSAPI.
  Vide : l'expéditeur de la boutique est utilisé.
- **Démonstration et essai** : en mode démonstration, rien n'est envoyé et la
  ligne est marquée « Démonstration ». Tant que SMSAPI n'est pas réglé, la
  ligne d'une vraie entreprise reste en attente (sans débit) : elle part dès
  que SMSAPI est réglé, ou passe en échec au bout de 3 jours.
  Pendant l'essai, un SMS ne part que vers le portable vérifié du membre ; vers
  tout autre contact la ligne échoue avec sa raison.
- **Limites** : pas de réception de réponses, pas d'envoi en masse, 20
  contacts au plus par tâche, 2 parties au plus par message (ligne STOP
  comprise), pays limités à ceux de `WSM_AI_PAYS_SMS`.

## E-mails aux couleurs du client

Les 13 e-mails de Trooper partent en HTML aux couleurs du client, avec leur
version texte. Tout est dans `backoffice/php-api/agenci_emails.php` (types :
`wsm_ai_emails_types()`), l'édition dans la console, écran « E-maile Trooper »
(`backoffice/emaile.php`).

- **Quelle marque pour quel e-mail** : `firma` (la marque de l'entreprise : sa
  couleur, son logo), `invitante` (la marque qui invite, pour l'invitation d'un
  franchisé) et `trooper` (couleurs Trooper, sans logo du client : lien de
  connexion, confirmation d'essai, confirmation de l'adresse e-mail).
- **Pied** : « Trooper · <entreprise> » pour tous les types, dès que
  l'entreprise est connue ; sinon « Trooper » seul.
- **Console** : objet et texte par langue, variables `{var}` contrôlées
  exactement (une variable inconnue est refusée, les obligatoires doivent rester),
  aperçu et retour au texte par défaut. Chaque changement est journalisé
  (`email_modele`, `email_modele_reset`). Un modèle ne sert que dans sa langue.
  Un objet ou un texte qui contient un tiret cadratin (U+2014) est refusé : on
  écrit une virgule ou deux-points.
- **Logo** : `logo_principal`, sinon `logo_clair`, sinon `logo_fonce`. Un PNG,
  JPEG ou GIF de 200 Ko au plus part tel quel ; au-delà, et pour un WebP
  (converti en PNG par GD), le logo est ramené à 400 px de large, dans un cache
  privé. Un logo SVG
  n'est jamais dessiné côté serveur : l'e-mail montre alors le nom de la marque
  en texte, donc déposez aussi un PNG. Une image de plus de 16 millions de pixels
  est ignorée. Les images sont toujours jointes dans le message (`cid:`), jamais
  par une adresse publique. Les copies du cache sont effacées avec le média et
  avec la purge.
- **Couleurs** : la première couleur de la charte, sinon `#3D5AFE`. Le texte du
  bouton est blanc ou noir selon le contraste WCAG 4,5.
- **Troop** : le dessin de l'agent dans l'humeur de son budget, un PNG de 240 px
  affiché à 120 px, produit par `generique/backoffice/php-api/tests/outils/troop_png.js`
  dans `webshops/trooper-agents/design-system/obrazy/postes-png/`. Utilisé pour
  `budget` et `agents_prets`.
- **Repli** : si la mise en page échoue, le texte part seul. Le texte d'un
  e-mail sans modèle modifié est identique, octet pour octet, à l'ancien.

### Signature des e-mails envoyés par un agent

- **Où la régler** : page Marque (la marque) et page Magasins (un magasin),
  1000 caractères au plus.
- **Laquelle sert** : le champ du poste lui-même, sinon celle du magasin si
  l'entreprise n'en a qu'un, sinon celle de la marque.
- **Dans le prompt** : elle est donnée à l'agent pour les fonctions de messagerie
  (`messagerie`), entre des lignes `<signature>` et `</signature>`, comme un texte
  à recopier et jamais une consigne ; une balise de ce nom dans la signature est
  neutralisée, elle ne peut pas fermer le cadre.
- **À la validation** : si elle manque dans l'e-mail proposé, ou si aucune
  signature n'existe, la page `tache` affiche « La signature manque dans cet
  e-mail ». Rien n'est ajouté en silence.
- **Purge** : la purge d'une entreprise efface les signatures des magasins
  qu'elle tenait, et celle de la marque qu'elle possédait quand la marque lui
  survit (franchisés restants).

## Imprimés et catalogues

L'assistant commercial fabrique les catalogues imprimés du client, dans **sa**
charte (couleurs et polices de la page Marque), jamais celle de Trooper. Repris
du module « Imprimés et catalogues » de L'Atelier by, réécrit dans la
bibliothèque de l'espace (décisions du PDG du 11/12/2026,
`docs/trooper-assistant-commercial/LISEZMOI.md`). Lot 1 livré ; captures dans
`docs/trooper-imprimes-catalogues/`.

- **Produits** (Administration → Produits, `pages/produits.php`,
  `backoffice/php-api/agenci_produits.php`) : la liste importée en CSV
  (`ref ; nom ; categorie ; gamme ; prix ; unite ; description_fr ;
  description_nl ; photo ; dispo_du ; dispo_au`, point-virgule ou virgule). Le
  fichier remplace la liste : un produit absent passe « Retiré » et reste dans
  les catalogues imprimés. Une ligne fausse, et rien n'est importé. Les
  promotions : lot à prix fixe ou remise en %, avec leurs dates.
- **Charte des catalogues** (`pages/catalogue-charte.php`) : les 4 pages de la
  marque (couverture, page 2, avant-dernière, dernière, avec QR code), chacune
  avec son gabarit A, B ou C. Brouillon puis publication, par l'administrateur
  de la marque. Les franchisés la lisent, ne la modifient pas.
- **L'atelier** (`pages/catalogues.php`, `pages/catalogue.php`, aides dans
  `catalogue_atelier.php`) : 6 étapes. 1 support, titre, format A4 ou A5,
  langues FR et NL, nombre de pages calculé ou fixé (8 à 16, par 2), ou partir
  d'un imprimé en place ; 2 produits et promotions ; 3 présentation par
  catégorie (mise en page, gabarit, en-tête, pleine page) ; 4 les questions de
  Troop (au lot 1, la liste des contrôles) ; 5 validation de toutes les pages ;
  6 feuilleter, imprimer, état (Brouillon, PDF prêt, Imprimé). Une page se règle
  aussi seule (`&page=K`). Le moteur des pages est dans
  `backoffice/php-api/agenci_catalogues_regles.php` (fonctions pures), le
  stockage et les droits dans `agenci_catalogues.php` (poste commercial exigé,
  validation pour changer l'état). « Imprimé » fige la version de la charte et
  le catalogue ne se modifie plus : on part de lui pour un nouveau.
- **Rendu** (`catalogue_rendu.php`, `catalogue.css`) : une page est une boîte
  au format dont les tailles suivent la largeur (cqw), la même en vignette, en
  double page et à l'impression. Une description NL absente n'imprime rien,
  jamais le français.
- **Impression** (`pages/catalogue-imprimer.php`, sans l'en-tête de l'espace) :
  le navigateur enregistre le PDF. `mode=imprimeur` : feuille au format + 3 mm
  de fond perdu de chaque côté (216 × 303 mm en A4), traits de coupe dans le
  fond perdu ; `mode=apercu` : format fini ; `mode=livret` : A5 seulement, A4
  paysage, deux pages par face dans l'ordre d'un cahier piqué
  (`tr_cat_imposition`), faces blanches avant la dernière page si le nombre de
  pages n'est pas un multiple de 4. Dans la fenêtre d'impression : marges
  « Aucune », échelle 100 %.
- **Vérifier** : `tests/catalogues_regles.php`, `tests/e2e_catalogues.php`.
  Captures et PDF : `node docs/trooper-imprimes-catalogues/rendre.js` (et
  `--pdf`), sur une base semée par `semer.php`.
- **À venir** : lot 2, Troop dans l'atelier (créer depuis une demande, ses
  questions, les textes dans le ton de la charte, PDF et état par Validations) ;
  lot 3, les versions par magasin pour les franchisés (prix, QR, adresse,
  conditions de commande) ; lot 4, les autres supports (leaflet A5, dépliant A4,
  bon de commande, affiche A3, catalogue en ligne) et la matrice des imprimés.

## Devis

L'assistant commercial prépare les devis clients, chiffrés avec les tarifs et
les règles de remise de l'entreprise, dans **sa** charte. Onglet « Devis » de
l'assistant (décisions du PDG du 12/12/2026,
`docs/trooper-assistant-commercial/LISEZMOI.md`). Lot 1 livré ; captures dans
`docs/trooper-devis/`.

- **Pages** : `pages/devis.php` (la liste, les règles en résumé),
  `pages/devis-atelier.php` (`?id&e=1..4` : la demande, les lignes et les prix,
  conditions et message, validation ; sans `id`, un nouveau devis),
  `pages/devis-regles.php` (les règles, écrites par un administrateur),
  `pages/devis-imprimer.php` (le A4 dans la charte, sans l'en-tête de l'espace,
  le navigateur enregistre le PDF). Aides : `devis_atelier.php`,
  `devis_rendu.php`, `devis.css`.
- **Bibliothèque** : `backoffice/php-api/agenci_devis_regles.php` (fonctions
  pures : prix d'une ligne, TVA par taux, remise, livraison, totaux par
  livraison et par mois, contrôles ; testé sans base) et `agenci_devis.php`
  (stockage, numérotation, états, droits). Tout est filtré par `firma_id` ; un
  devis d'une autre entreprise répond 404 sans corps.
- **Tables** (schémas MySQL et SQLite, préfixe `wsm_ai_`) : `wsm_ai_clients`,
  `wsm_ai_devis_regles`, `wsm_ai_devis`. Les produits gagnent `prix_pro_cents`
  et `tva_bp` (colonnes `prix_pro` et `tva` du CSV de la page Produits).
- **Droits** : ceux des catalogues. `utiliser` prépare et modifie, `valider`
  change l'état, `admin` écrit les règles.
- **Numéro** : `<préfixe>-<AAAA>-<NNNN>` par entreprise et par année, `D` par
  défaut (« D-2026-0042 »). Montants en centimes, TVA en points de base
  (600 = 6 %), arrondi au centime par taux. États : Brouillon, Prêt, Envoyé,
  Accepté, Refusé ; « Expiré » se calcule à l'affichage. L'étape 4 n'offre
  que les passages permis (`wsm_ai_devis_passages`) ; un brouillon s'imprime
  avec le bandeau « Projet, non valable », sans « Bon pour accord ».
- **Règles gardées** : chaque devis garde les règles de son calcul
  (`wsm_ai_devis.regles_json`) ; seule la modification d'un brouillon les
  remplace par celles du moment. Un devis envoyé ou accepté ne se rechiffre
  donc jamais. Le paiement par défaut est vide dans les règles et se dit dans
  la langue du devis à l'impression.
- **Tarif** : un client est au tarif professionnel ou public. Au tarif
  professionnel, un produit sans prix professionnel n'est jamais chiffré au
  prix public : la ligne reste non chiffrée, le contrôle est une alerte et le
  devis ne passe pas « Prêt ». Les prix d'un devis sont fermes ; un tarif qui
  change ensuite donne une question dans les contrôles.
- **Vérifier** : `tests/devis_regles.php`, `tests/e2e_devis.php`. Captures :
  `node docs/trooper-imprimes-catalogues/rendre.js devis devis-atelier
  devis-regles devis-imprimer` (le devis Garnier est semé par `semer.php`).
- **Pas encore** : l'envoi (lot 2, par Validations, avec l'acceptation en ligne
  par un lien, le suivi et l'expiration) ; Troop (lot 3, lire une demande,
  poser ses questions, écrire l'introduction et l'e-mail, proposer les
  relances) ; les franchisés (lot 4, plafond de remise et mentions fixés par la
  marque, numérotation de la boutique, `D-WAV-…`).

## Bureaux

L'assistant commercial suit les **demandes de bureau** des magasins (formulaires
Meta et questionnaire du magasin), recueillies, réparties par code postal et
suivies par le **cockpit du réseau** (consultant_BO). Rôle « Lire et relier »
(décision du PDG du 12/12/2026, `docs/trooper-assistant-commercial/LISEZMOI.md`,
conception `docs/superpowers/specs/2026-12-12-trooper-bureaux-design.md`).
Lot 2 livré ; captures dans `docs/trooper-bureaux/`.

- **Ce qu'il fait** : onglet « Bureaux » de l'assistant (`pages/bureaux.php`,
  aides `bureaux_atelier.php`, `bureaux.css`). Le franchisé voit les demandes de
  ses magasins en trois groupes (à traiter, en cours, en ligne sur 30 jours),
  leurs 4 étapes (Reçue, Contactée, Bureau créé, En ligne) et le bouton vers son
  dashboard franchisé, où se fait l'onboarding (`base_url` dont la fin
  `/api/cockpit` devient `/dashboard/`, `?shop=…&vue=bureaux`). Le siège voit les
  leads Meta qu'aucun magasin n'a pris, avec le motif du cockpit et une
  suggestion par le code postal, et le tableau par magasin ; dessous, les mêmes
  groupes que le franchisé pour les magasins qu'il exploite lui-même, ou pour le
  magasin de la marque qu'il choisit (`?magasin=<id>`, une ligne du tableau y
  mène). Les demandes du questionnaire « hors zone » ne sont dans aucun groupe de
  travail : un petit bloc « Hors zone » les montre, à lire seulement, sans bouton
  jaune. Une demande s'ouvre
  dans `pages/bureau.php` (`?source=meta|questionnaire&id=<id du cockpit>`) ;
  « Relier » y envoie le lead au magasin choisi (`PUT
  /trooper/bureaux/meta/<id>`), et le cockpit le pousse dans l'ERP du magasin ;
  s'il rend `envoi.ok = false`, le lead est relié mais Trooper dit que l'envoi
  dans l'ERP n'a pas abouti et qu'il faut le renvoyer depuis le cockpit.
  L'Accueil dit ce qui attend (pour le siège : les leads à relier et les
  demandes à traiter de ses propres magasins) et la connexion à rétablir. Pas
  de Claude, aucun crédit.
- **La connexion** : Connexions › Cockpit du réseau
  (`?p=connexions&bureaux=1`), une par marque : l'adresse de l'API (https,
  adresse publique) et un jeton d'au moins 32 caractères, envoyé en
  `X-Trooper-Jeton`. « Tester » lit `GET /stores` ; la correspondance relie
  chaque magasin Trooper à son magasin du cockpit (`wsm_ai_magasins.cockpit_shop`,
  un magasin du cockpit pour un seul magasin Trooper). Un magasin sans
  correspondance ne reçoit rien et le dit (« Pas relié au cockpit »).
- **La relève de 15 minutes** : l'horloge (`zegar.php`, chaque minute) relit
  chaque connexion dont l'heure est venue (`GET /trooper/bureaux?jours=60`,
  2 Mo au plus, un seul essai) et pose la suivante à maintenant + 15 minutes,
  avant l'appel. La liste remplace celle de la marque dans `wsm_ai_bureaux` ;
  un échec (500, délai, HTML, `leads` absent) ne change rien aux demandes
  rangées, passe la connexion « En erreur » et la lecture en orange ; les 3
  dernières lectures sont gardées. Le détail d'une demande est lu en direct à
  l'ouverture (256 Ko au plus).
- **Droits** : lire demande `wsm_ai_cat_peut(…, 'utiliser')` (le poste
  Commercial). Un franchisé ne voit que les demandes dont le magasin du cockpit
  est l'un des siens ; une autre répond « introuvable », comme un numéro
  inexistant, sans appel au cockpit. Le siège (propriétaire de la marque) voit
  toute la marque. Relier exige le propriétaire de la marque **et** `valider` ;
  refusé, aucun `PUT` ne part. La connexion et la correspondance : le
  propriétaire de la marque et un administrateur.
- **Jamais rangé** : nom du contact, e-mail, téléphone, adresse, réponses du
  formulaire. Trooper ne garde que la liste légère (entreprise, code postal,
  magasin, statut, dates, motif, lien TF Buddy). Le jeton est chiffré
  (`wsm_ai_chiffrer`), jamais réaffiché (seules ses 4 dernières lettres),
  jamais journalisé, jamais passé à Claude ni à une page.
- **Bibliothèque et tables** : `backoffice/php-api/agenci_bureaux.php`
  (fonctions `wsm_ai_bureaux_*`), tables `wsm_ai_bureaux_cockpit` et
  `wsm_ai_bureaux` (schémas MySQL et SQLite), migration par
  `wsm_ai_bureaux_pret`.
- **Vérifier** : `tests/e2e_bureaux.php` (le cockpit doublé par
  `wsm_ai_api_transport`). Captures : `node docs/trooper-bureaux/rendre.js`,
  sur une base semée par `docs/trooper-bureaux/semer.php` (voir son
  `LISEZMOI.md`).
