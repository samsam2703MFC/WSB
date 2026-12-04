# Trooper : le community manager vérifie les posts des pages Facebook liées

Demandé par le PDG le 4 décembre 2026 : « rajouter une fonction au community
manager : vérifier tous les posts des pages Facebook et effacer (si
acceptation) les posts qui ne sont pas validés par la charte graphique »,
précisé en « la vérification des posts des pages liées ». Approche A choisie
(« a »).

## 1. Intention

Une marque en réseau (franchise) veut que toutes ses pages Facebook, la
sienne et celles de ses magasins, respectent sa charte graphique. Le
community manager de la marque parcourt les posts publiés, les compare à la
charte, et propose de supprimer ceux qui ne la respectent pas. Rien n'est
supprimé sans l'accord d'un humain de la marque.

C'est l'étape « après publication » prévue au §5.5 du design des réglages
fins (`2026-12-03-trooper-reglages-fins-design.md`), avec la règle §7.2 : le
retrait d'un post de franchisé est validé par le propriétaire de la marque,
le franchisé donne son accord une fois en liant sa page.

## 2. Objectifs, non-objectifs, anti-objectifs

Objectifs :

- lier une page Facebook à la marque et à chaque magasin ;
- une fonction du community manager « Vérifier les posts des pages liées »,
  lançable à la demande ou programmée (automatisations existantes) ;
- un rapport par page : vérifiés, conformes, hors charte avec la raison et le
  lien du post ;
- la suppression des posts hors charte, post par post, après validation.

Non-objectifs (plus tard) :

- Instagram, LinkedIn ;
- les posts de visiteurs et les commentaires (seuls les posts publiés par la
  page) ;
- un bouton « Se connecter avec Facebook » (demande l'examen de l'application
  par Meta) ;
- masquer au lieu de supprimer ;
- la vérification avant publication (tâche 7 du plan des réglages fins), qui
  réutilisera la même vérification de conformité.

Anti-objectifs (échec même si ça marche) :

- un post supprimé sans validation humaine, ou un post que le valideur avait
  décoché ;
- un post supprimé parce que la vérification n'a pas pu se faire (image
  illisible, réponse du modèle invalide) ;
- un jeton de page visible dans une page, un journal ou un export ;
- une marque qui lit ou supprime sur une page qui n'est pas liée à elle, ou
  dont le lien a été retiré ;
- des crédits dépensés deux fois sur le même post, ou au-delà du budget du
  poste.

## 3. Contraintes

- Espace client en pl, fr, en, nl (`t()`, `agenci_lang/cles.php` à 0/0) ;
  console en polonais.
- Tables `wsm_ai_*`, MySQL et SQLite tenus ensemble, créées par
  `wsm_ai_pret()` sur une base existante.
- Appels sortants par `wsm_ai_api_http` (HTTPS seulement, adresse épinglée,
  adresses privées refusées, taille et durée bornées), transport injectable
  pour les tests.
- Jeton chiffré par `wsm_ai_chiffrer` (libsodium), jamais renvoyé au
  navigateur.
- Le budget de crédits du poste et la réservation de `wsm_ai_tache_creer`
  s'appliquent ; aucune dépense au-delà de la réservation.
- Pas de « — » dans le texte visible.

## 4. Approches

- **A. Vérification menée par le serveur (choisie).** Le serveur lit les
  posts de chaque page liée, fait vérifier chaque post (texte et image) par
  un appel au modèle avec la charte, retient le verdict, et propose les
  suppressions à la validation. Coût prévisible, mémoire des posts vérifiés,
  verdicts structurés.
- B. L'agent explore les pages avec des outils Facebook dans la boucle
  d'outils existante. Plus souple, mais cher et peu fiable sur des centaines
  de posts avec images, plafonné à 8 tours, sans mémoire. Écartée.
- C. Le client déclare l'API Graph dans « Connexions » (Swagger). Irréaliste
  pour un client. Écartée.

## 5. Décisions

### 5.1 Lier une page

- Une page est liée à une marque et, au choix, à un magasin de cette marque
  (`magasin_id` 0 = page de la marque). Une seule page par marque et par
  magasin.
- Qui lie : un administrateur du client propriétaire de la marque pour la page
  de la marque et pour les magasins qu'il exploite lui-même ; un
  administrateur du client exploitant pour son magasin.
- Saisie : identifiant de la page et jeton d'accès de la page (droits de
  lecture et de gestion des posts). Le serveur teste aussitôt
  (`GET /{page_id}?fields=id,name`) et garde le nom de la page ; un échec
  refuse l'enregistrement avec la raison donnée par Meta.
- Pour un magasin exploité par un autre client que le propriétaire, la case
  d'accord est obligatoire : « En liant cette page, vous acceptez que la
  marque %s vérifie ses posts et puisse, après validation, supprimer ceux qui
  ne respectent pas sa charte. » L'accord (date, membre) est gardé.
- Délier efface la ligne et le jeton. Le propriétaire voit l'état de chaque
  page (liée, en erreur, non liée), jamais le jeton.
- Un client détaché de la marque, ou purgé, perd ses pages liées ; l'export
  du client liste ses pages (sans jeton).
- Une aide courte dit comment obtenir le jeton (Meta Business Suite ou
  l'explorateur de l'API Graph, jeton de page longue durée).

### 5.2 La fonction

- Agent `community-manager`, nouvelle fonction `verifier-pages`, « Vérifier les
  posts des pages liées », niveau `agir`, type `classification`, sans
  connexion d'API générique.
- Disponible seulement pour le client propriétaire de la marque, avec une
  charte remplie et au moins une page liée en état `ok` ; sinon indisponible
  avec la raison.
- Lots : au plus 25 posts vérifiés par tâche (`WSM_AI_FB_LOT`). Premier
  passage d'une page : ses 100 derniers posts au plus
  (`WSM_AI_FB_PREMIER`), du plus récent au plus ancien. Passages suivants :
  les posts jamais vérifiés. Ce qui n'a pas été vérifié faute de lot ou de
  budget l'est au passage suivant, et le rapport le dit.
- Réservation à la création : estimation d'un post × 25, bornée par ce qui
  reste ; la vérification s'arrête dès que la réservation serait dépassée.

### 5.3 La vérification d'un post

- Lecture : `GET /{page_id}/posts?fields=id,message,full_picture,permalink_url,created_time`,
  avec pagination, Graph v21.0, jeton dans l'en-tête `Authorization: Bearer`.
- Image : `full_picture` est téléchargée seulement si l'hôte se termine par
  `.fbcdn.net` ou `.facebook.com`, en https, au plus 5 Mo, jpeg, png, webp ou
  gif ; sinon le post est vérifié sur son texte et le rapport l'indique.
- Un appel au modèle par post (profil `classification`), avec le bloc charte
  existant (`wsm_ai_charte_prompt`) et l'image en bloc image, sortie JSON
  stricte `{conforme: bool, ecarts: string[]}`.
- Verdicts : `conforme`, `non_conforme` (avec les écarts), `illisible`
  (réponse invalide, image refusée par le modèle). Un post `illisible` n'est
  jamais proposé à la suppression ; il est revérifié au passage suivant.
- Chaque post vérifié est gardé (page, identifiant du post, lien, date du
  post, verdict, écarts, tâche) : jamais payé deux fois.

### 5.4 Le rapport et la suppression

- Résultat de la tâche : un texte par page (nombre vérifié, conformes, hors
  charte avec écarts et lien, illisibles, restant à vérifier).
- Les posts hors charte deviennent des appels proposés dans l'action de la
  tâche (au plus 25), qui passe « à valider ». Chaque appel porte la page, le
  post, le lien, un extrait du texte et les écarts.
- Écran de validation (`tache.php`) : pour ces appels, une case « Supprimer
  ce post » par post, cochée par défaut, le lien « Voir le post », l'extrait
  et les écarts ; la mention « La suppression sur Facebook est définitive. »
  Approuver supprime les posts cochés (`DELETE /{post_id}` avec le jeton de
  la page), les décochés sont gardés ; refuser garde tout.
- À l'exécution, le serveur revérifie que la page est toujours liée à la
  marque du client qui valide et en état `ok` ; sinon la ligne échoue avec la
  raison, sans appel à Facebook.
- Le suivi de chaque post (proposé, supprimé, gardé, échec) est enregistré ;
  un post gardé n'est plus reproposé.
- Valident : les membres du client propriétaire qui peuvent valider pour ce
  poste (règle existante).

### 5.5 Mode démonstration

Sans clé de modèle ou en mode démo : aucun appel à Facebook ni au modèle ; un
rapport d'exemple et une proposition d'exemple, marqués démonstration, sans
suppression possible.

## 6. Laissé au constructeur

- Les noms exacts des tables, colonnes et fonctions.
- La forme du texte du rapport.
- Le placement des blocs dans `marque.php` et `magasins.php`, dans le style
  existant ; un aperçu des pages liées dans la console `marki.php` si c'est
  peu coûteux.
