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
| Administration (propriétaire, admins) | `admin` (mise en route), `entreprise`, `marque` (charte, logos, réseau de franchisés), `mediatheque` (photos, vidéos, documents, logos ; envoi, filtres, modification), `magasins`, `agents`, `poste`, `connaissances`, `connexions`, `equipe`, `conso`, `abonnement`, `confidentialite`, `export` |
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
