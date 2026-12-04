# Trooper : vérification des posts des pages Facebook liées. Plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Le community manager du propriétaire d'une marque vérifie les posts des pages Facebook liées (marque et magasins) contre la charte, et propose de supprimer les posts hors charte, supprimés seulement après validation post par post.

**Architecture:**
- Nouveau fichier `agenci_pages_fb.php`, chargé par `agenci.php`. Il contient :
  - les pages liées, avec leur jeton chiffré ;
  - le client Graph, qui passe par `wsm_ai_api_http` ;
  - la vérification d'un post par le modèle ;
  - le passage par lots avec mémoire des posts vérifiés.
- Le moteur de tâches existant appelle ce passage pour la fonction `verifier-pages`.
- Les suppressions passent par la validation existante, sous forme d'appels proposés d'un type interne (`op = 'fb_supprimer'`), exécutés après approbation.

**Tech Stack:** PHP 8.3 sans framework, MySQL et SQLite (`wsm_ai_*`), API Graph de Meta v21.0, API Claude (profil `classification`), espace client `/trooper/` en pl, fr, en, nl, tests e2e PHP en CLI avec transports injectés.

**Spec:** `docs/superpowers/specs/2026-12-04-trooper-verification-pages-facebook-design.md`

## Global Constraints

- **Langues :**
  - L'espace client parle pl, fr, en, nl via `t()` / `wsm_ai_t()`, avec des clés littérales seulement.
  - `php generique/backoffice/php-api/agenci_lang/cles.php` doit afficher 0 manquante et 0 en trop pour pl, en et nl.
  - La console reste en polonais, sans `t()`.
- **Tables :**
  - Toute table nouvelle est préfixée `wsm_ai_`.
  - Elle est déclarée dans `generique/backoffice/php-api/schema/webshop_mrszoko.mysql.sql` ET dans `webshop_mrszoko.sqlite.sql`.
  - Sur une base existante, elle est créée par `wsm_ai_pret()`.
- **Appels sortants :**
  - Ils passent uniquement par `wsm_ai_api_http` : HTTPS, adresse épinglée, adresses privées refusées.
  - Les tests remplacent le réseau par `wsm_ai_api_transport` (Graph, images) et `wsm_ai_transport` (modèle).
- **Graph :**
  - Base : `https://graph.facebook.com/v21.0`.
  - Le jeton part dans l'en-tête `Authorization: Bearer`, jamais dans l'URL.
  - Le jeton n'apparaît jamais dans une page, un journal ou un export.
- **Jeton :** chiffré par `wsm_ai_chiffrer`, relu par `wsm_ai_dechiffrer`.
- **Valeurs fixes :**
  - Lots : `WSM_AI_FB_LOT = 25` posts par tâche.
  - Premier passage d'une page : `WSM_AI_FB_PREMIER = 100` posts.
  - Image : au plus 5 Mo (`WSM_AI_FB_IMAGE_MAX = 5242880`), types jpeg, png, webp ou gif.
  - Hôtes d'image acceptés : se terminant par `.fbcdn.net` ou `.facebook.com`.
- **Verdicts :** `conforme`, `non_conforme`, `illisible`. Un post `illisible` n'est jamais proposé à la suppression et il est revérifié au passage suivant.
- **Suivi du retrait :** `''`, `propose`, `supprime`, `garde`, `echec`. Un post `garde` n'est jamais reproposé.
- **Suppression :**
  - Rien n'est supprimé sans approbation, et les posts décochés ne sont jamais supprimés.
  - À l'exécution, le serveur revérifie que la page est toujours liée à la marque du client qui valide et qu'elle est en état `ok`.
- **Budget :** aucune dépense au-delà de la réservation de la tâche, et aucun post payé deux fois.
- **Texte d'accord** (exact, fr) : « En liant cette page, vous acceptez que la marque %s vérifie ses posts et puisse, après validation, supprimer ceux qui ne respectent pas sa charte. »
- **Mention de validation** (exacte, fr) : « La suppression sur Facebook est définitive. »
- **Style :** pas de « — » dans le texte visible.

## Review Focus

1. **Jeton expiré ou révoqué** au moment de la lecture ou de la suppression (Graph renvoie 190) :
   - la page passe en `erreur` avec la raison ;
   - le rapport le dit ;
   - la ligne de suppression échoue proprement, et aucune autre page n'est touchée.
2. **Page déliée, ou franchisé détaché de la marque**, entre la proposition et l'approbation : la suppression n'est pas tentée (ligne `echec`, raison claire).
3. **Réponse du modèle invalide, image trop grosse ou d'un hôte inattendu :**
   - réponse invalide : verdict `illisible`, ou vérification sur le texte seul avec la mention dans le rapport ;
   - dans tous ces cas, jamais de suppression proposée sur un doute.
4. **Budget épuisé au milieu d'un lot :**
   - arrêt propre et crédits réglés pour ce qui a été fait ;
   - les posts restants sont vérifiés au passage suivant, et aucun post n'est compté deux fois.
5. **Deux passages lancés coup sur coup :** un post déjà vérifié n'est ni repayé ni reproposé (clé unique page et post).

---

### Task 1: Pages liées (bibliothèque), client Graph, détacher, purger, exporter

**Files:**
- Create: `generique/backoffice/php-api/agenci_pages_fb.php`
- Modify: `generique/backoffice/php-api/agenci.php` (`require_once` près des autres, et `wsm_ai_pret`)
- Modify: les deux schémas
- Modify: `generique/backoffice/php-api/agenci_marques.php` (`wsm_ai_detacher`, `wsm_ai_marques_purger_client`, `wsm_ai_marques_export`)
- Test: `generique/backoffice/php-api/tests/e2e_pages_fb.php` (nouveau, même amorce SQLite que `tests/e2e_marques.php`)

**Interfaces:**
- Produces:
  - **Table `wsm_ai_pages_fb`** :
    - colonnes : `id`, `marque_id`, `magasin_id` (0 = page de la marque), `firma_id` (client qui a lié la page), `page_id`, `nom`, `jeton` (chiffré), `statut` `'ok'|'erreur'`, `erreur`, `accord_at`, `accord_par`, `dernier_passage_at`, `created_at`, `updated_at` ;
    - index unique sur (`marque_id`, `magasin_id`).
  - **Table `wsm_ai_posts_fb`** :
    - colonnes : `id`, `page_ref` (id de `wsm_ai_pages_fb`), `post_id`, `lien`, `extrait` (300 car.), `cree_le`, `verdict`, `ecarts_json`, `tache_id`, `verifie_at`, `retrait` (défaut `''`), `retrait_at` ;
    - index unique sur (`page_ref`, `post_id`).
  - Constantes : `WSM_AI_FB_GRAPH`, `WSM_AI_FB_LOT`, `WSM_AI_FB_PREMIER`, `WSM_AI_FB_IMAGE_MAX`.
  - `wsm_ai_fb_graph(string $methode, string $chemin, string $jeton, array $query = []): array` renvoie `['code' => int, 'json' => ?array, 'erreur' => string]`. L'erreur est le message Meta, ou celle du transport.
  - `wsm_ai_fb_peut_lier(PDO $pdo, array $firma, array $membre, int $magasinId): array` renvoie `[bool, string]` :
    - le membre doit être admin (`wsm_ai_peut($membre,'admin')`) ;
    - si `magasinId` vaut 0 : son client doit être propriétaire de la marque ;
    - sinon : le magasin doit appartenir à la marque, et son client doit en être l'exploitant, ou en être le propriétaire quand le magasin n'a pas d'exploitant ou qu'il l'exploite lui-même.
  - `wsm_ai_fb_lier(PDO $pdo, array $firma, array $membre, int $magasinId, string $pageId, string $jeton, bool $accord): array` renvoie `[bool, string]` :
    - teste `GET /{page_id}?fields=id,name` ;
    - un `accord` est obligatoire si le client n'est pas propriétaire de la marque ;
    - remplace la page déjà liée à ce magasin ;
    - journal `fb_page_liee`, sans jeton.
  - `wsm_ai_fb_delier(PDO $pdo, array $firma, array $membre, int $magasinId): array` renvoie `[bool, string]`. Le propriétaire de la marque peut aussi délier la page d'un magasin.
  - `wsm_ai_fb_pages(PDO $pdo, int $marqueId): array` renvoie les lignes sans la colonne `jeton`, chacune avec `magasin_nom`.
  - `wsm_ai_fb_page(PDO $pdo, int $marqueId, int $pageRef): ?array` renvoie la ligne avec le jeton déchiffré dans `jeton_clair`. Usage serveur seulement.
  - `wsm_ai_fb_oublier_client(PDO $pdo, int $firmaId): int`. Il efface les pages liées par ce client, et leurs posts suivis.

- [ ] **Step 1: Écrire les tests qui échouent** (transport `wsm_ai_api_transport` simulé) :
  - **Lier la page de marque :**
    - le propriétaire lie la page de marque : `[true, …]` ; `nom` vient de Graph ; `jeton` en base n'est pas le jeton clair ; `wsm_ai_fb_page(...)['jeton_clair']` vaut le jeton ;
    - la requête simulée porte `Authorization: Bearer <jeton>`, et l'URL ne contient pas le jeton.
  - **Refus :**
    - Graph répond 400 avec `{"error":{"message":"Invalid OAuth access token"}}` : refus avec ce message, rien d'écrit ;
    - un franchisé lie le magasin qu'il exploite sans accord : refus ;
    - un franchisé lie un magasin qu'il n'exploite pas : refus ;
    - un collaborateur (non admin) tente de lier : refus ;
    - un franchisé lie la page de marque : refus.
  - **Lier avec accord :** le franchisé lie avec accord ; `accord_at` et `accord_par` sont remplis.
  - **Délier :** le propriétaire délie la page d'un magasin franchisé ; la ligne est effacée.
  - **Lecture et nettoyage :**
    - `wsm_ai_fb_pages` ne contient jamais la clé `jeton` ;
    - `wsm_ai_detacher` du franchisé efface sa page liée et ses posts suivis ;
    - `wsm_ai_marques_purger_client` fait de même ;
    - `wsm_ai_marques_export` liste ses pages (`page_id`, `nom`, magasin), sans jeton.
  - **Journal :** aucune ligne `wsm_ai_journal` ne contient le jeton.
- [ ] **Step 2: Lancer** `php generique/backoffice/php-api/tests/e2e_pages_fb.php` : échec (fonctions inconnues).
- [ ] **Step 3: Implémenter** le fichier, les deux tables dans les deux schémas, et `wsm_ai_pret`. Brancher `wsm_ai_fb_oublier_client` dans détacher et purger, et ajouter les pages à l'export.
- [ ] **Step 4: Relancer** :
  - `e2e_pages_fb.php` : tout vert ;
  - `e2e_marques.php`, `e2e_agenci.php`, `e2e_solde.php` : aucun recul.
- [ ] **Step 5: Commit** `feat(trooper): pages Facebook liées à la marque et aux magasins`.

### Task 2: Lier une page dans l'espace client

**Files:**
- Modify: `generique/trooper/pages/marque.php` (bloc « Page Facebook de la marque », propriétaire seulement)
- Modify: `generique/trooper/pages/magasins.php` (par magasin : état et lier / délier)
- Modify: `generique/backoffice/php-api/agenci_lang/{pl,en,nl}.php`
- Test: `tests/e2e_pages_fb.php` (section pages, statique, comme les autres tests des pages client)

**Interfaces:**
- Consumes: Task 1 (`wsm_ai_fb_peut_lier`, `wsm_ai_fb_lier`, `wsm_ai_fb_delier`, `wsm_ai_fb_pages`).
- Produces: POST `fb_lier` (`magasin`, `page_id`, `jeton`, `accord`) et `fb_delier` (`magasin`), avec le jeton CSRF des pages client (`tr_csrf_field`, vérifié comme dans les autres POST de ces pages).

- [ ] **Step 1: Tests qui échouent** (lecture des sources) :
  - les deux pages appellent `wsm_ai_fb_lier` et `wsm_ai_fb_delier` ;
  - le champ jeton est de type `password` et `autocomplete="off"` ;
  - aucune page n'affiche le jeton : pas de `jeton_clair`, pas de `wsm_ai_fb_page(` ;
  - le texte d'accord exact est présent dans `magasins.php` ;
  - l'aide pour obtenir le jeton est présente ;
  - les nouvelles clés existent en pl, en et nl.
- [ ] **Step 2: Lancer**, constater l'échec.
- [ ] **Step 3: Implémenter**, dans le style des cartes existantes :
  - **Affichage :**
    - l'état de chaque page : liée avec son nom, en erreur avec la raison, ou non liée ;
    - le propriétaire voit l'état de toutes les pages de la marque.
  - **Lier une page :**
    - le formulaire n'apparaît que si `wsm_ai_fb_peut_lier` le permet ;
    - la case d'accord n'apparaît que pour un client qui n'est pas propriétaire de la marque ;
    - aide courte : « Meta Business Suite ou l'explorateur de l'API Graph : un jeton de page longue durée avec les droits de lecture et de gestion des posts ».
- [ ] **Step 4: Relancer** :
  - `e2e_pages_fb.php` et `php generique/backoffice/php-api/agenci_lang/cles.php` doivent afficher 0/0 ;
  - `node generique/backoffice/php-api/tests/audit_mise_en_page/audit.js --rapide --strict` ne doit montrer aucun recul.
- [ ] **Step 5: Commit** `feat(trooper): lier la page Facebook de la marque et des magasins`.

### Task 3: Vérifier un post et passer une page en revue (bibliothèque)

**Files:**
- Modify: `generique/backoffice/php-api/agenci_pages_fb.php`
- Test: `tests/e2e_pages_fb.php` (section vérification)

**Interfaces:**
- Consumes: Task 1, `wsm_ai_charte_prompt($marque, $charte, $biblio)`, `wsm_ai_charte($pdo, $marqueId)`, `wsm_ai_profil_resolu($pdo, $firma, 'classification')`, `wsm_ai_transport()`.
- Produces:
  - `wsm_ai_fb_image(string $url): ?array` renvoie `['media_type' => string, 'data' => base64]`, ou null :
    - null si l'hôte ou le schéma ne conviennent pas, si le fichier dépasse 5 Mo, si le type n'est pas accepté, ou si le code n'est pas 200 ;
    - le téléchargement passe par `wsm_ai_api_http`.
  - `wsm_ai_fb_conformite(PDO $pdo, array $firma, array $marque, array $charte, string $texte, ?array $image): array` renvoie `['verdict' => 'conforme'|'non_conforme'|'illisible', 'ecarts' => string[], 'usd' => float, 'tin' => int, 'tout' => int, 'modele' => string]` :
    - un appel au modèle ;
    - sortie au format JSON schema `{conforme: boolean, ecarts: string[]}` ;
    - une réponse non 200, un refus ou un JSON invalide donnent `illisible`.
  - `wsm_ai_fb_passage(PDO $pdo, array $firma, array $marque, int $tacheId, float $plafondUsd): array` renvoie `['pages' => [ref => ['nom', 'verifies', 'conformes', 'hors_charte' => [ligne posts_fb…], 'illisibles', 'restants', 'erreur']], 'usd', 'tin', 'tout', 'modele', 'arret' => ''|'lot'|'budget']` :
    - **Pages traitées :** les pages `ok` de la marque, dans l'ordre de leur id.
    - **Posts à vérifier :**
      - on lit `/posts?fields=id,message,full_picture,permalink_url,created_time&limit=25` en suivant `paging.next` ;
      - au premier passage d'une page (`dernier_passage_at` NULL), on regarde au plus 100 posts ;
      - ensuite, on s'arrête au premier post déjà présent avec un verdict autre que `illisible` ;
      - on vérifie les posts absents et les posts `illisible`, au plus 25 au total sur toutes les pages.
    - **Budget :** avant chaque post, si `usd + coût estimé d'un post > plafondUsd`, arrêt `budget`.
    - **Erreur Graph** (code ≥ 400) sur une page : `statut='erreur'` et `erreur` = message ; on passe à la page suivante.
    - **Enregistrement :** chaque verdict est écrit par une insertion qui respecte la clé unique (aucun doublon si deux passages se croisent). Un `illisible` déjà présent est mis à jour.
    - **Fin de page :** `dernier_passage_at` est posé quand la page a été lue jusqu'au bout de sa fenêtre.
    - **Retour :** `hors_charte` ne contient que les posts `non_conforme` dont `retrait` vaut `''`.

- [ ] **Step 1: Tests qui échouent** (transports simulés) :
  - **Images (`wsm_ai_fb_image`) :**
    - refusées : `http://…fbcdn.net/x.jpg`, `https://evil.example/x.jpg`, `https://x.fbcdn.net.evil.com/a.jpg`, un corps de 6 Mo, un `text/html` ;
    - acceptée : `https://scontent.xx.fbcdn.net/a.jpg` en `image/jpeg`.
  - **Conformité (`wsm_ai_fb_conformite`) :**
    - `{"conforme":false,"ecarts":["Logo déformé"]}` donne `non_conforme` avec cet écart ;
    - un texte non JSON donne `illisible`, et un code 500 aussi ;
    - la requête envoyée contient le bloc charte, le texte du post et un bloc `image` quand une image est fournie.
  - **Passage (`wsm_ai_fb_passage`) :**
    - deux pages de 30 posts : 25 verdicts écrits, `arret='lot'` ; le passage suivant vérifie les 35 restants dans la limite de 25, sans revérifier ni repayer les premiers ;
    - un plafond pour 3 posts : 3 verdicts, `arret='budget'` ;
    - un post `illisible` est revérifié au passage suivant ;
    - un post `non_conforme` avec `retrait='garde'` n'est pas dans `hors_charte` ;
    - Graph renvoie 190 sur la page A : la page A passe en `erreur` et la page B est vérifiée quand même ;
    - au premier passage, une page de 150 posts n'est lue que sur ses 100 derniers.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter.** Le coût estimé d'un post vient du profil (`(3000 * prix_in + max_tokens * prix_out) / 1e6`).
- [ ] **Step 4: Relancer** `e2e_pages_fb.php` et `e2e_agenci.php`.
- [ ] **Step 5: Commit** `feat(trooper): vérifier les posts des pages liées contre la charte`.

### Task 4: La fonction du community manager dans le moteur de tâches

**Files:**
- Modify: `webshops/trooper-agents/agenci/agenci.json` :
  - ajouter, dans `fonctions` du `community-manager`, `{"id":"verifier-pages","nom":"Vérifier les posts des pages liées","niveau":"agir","type_tache":"classification","connexion":null}` ;
  - ajouter les noms dans `i18n.pl/en/nl.fonctions` ;
  - ajouter un exemple de demande en fr, pl, en et nl, au format existant.
- Modify: `generique/backoffice/php-api/agenci.php` :
  - `wsm_ai_fonctions` : disponibilité ;
  - `wsm_ai_tache_creer` : réservation ;
  - `wsm_ai_tache_executer` : branche `verifier-pages` ;
  - `wsm_ai_demo` : rapport d'exemple.
- Modify: `agenci_lang/{pl,en,nl}.php`
- Test: `tests/e2e_pages_fb.php` (section moteur), `tests/e2e_vitrine_agents.php` (aucun recul)

**Interfaces:**
- Consumes: Task 3 (`wsm_ai_fb_passage`).
- Produces:
  - **Disponibilité :** `wsm_ai_fonctions` met `dispo=false` sur `verifier-pages`, avec une `raison` traduite, dans trois cas :
    - le client n'est pas propriétaire de sa marque : « Réservé au propriétaire de la marque. » ;
    - la charte est vide : « Remplissez d'abord la charte de la marque. » ;
    - aucune page n'est liée en état `ok` : « Liez au moins une page Facebook (Marque ou Magasins). ».
  - **Réservation :** pour `verifier-pages` en mode claude, `$estime` = estimation d'un post × `WSM_AI_FB_LOT`.
  - **Rapport :** la tâche terminée a pour `resultat` un texte par page, avec :
    - le nom de la page ;
    - les nombres de posts vérifiés, conformes et illisibles, et de posts restant à vérifier ;
    - chaque post hors charte : lien, extrait et écarts ;
    - l'erreur de page s'il y en a une.
  - **Action :** les posts hors charte deviennent `action_json.appels`, au plus 25, de la forme `['api_id' => 0, 'api' => 'Facebook · ' . nom, 'op' => 'fb_supprimer', 'methode' => 'DELETE', 'chemin' => '/' . post_id, 'args' => ['page_ref' => int, 'post_id' => string, 'lien' => string, 'extrait' => string, 'ecarts' => string[]]]`.
    - S'il y a au moins un appel : statut `a_valider`, `a_valider_at` posé, et les lignes `wsm_ai_posts_fb` passent `retrait='propose'`.
    - Sinon : `terminee`.
  - **Crédits :** réglés par `wsm_ai_conso_regler` sur le coût réel, comme les autres tâches.

- [ ] **Step 1: Tests qui échouent** (modèle et Graph simulés, client propriétaire avec charte et deux pages) :
  - **Disponibilité :** sans page liée, `dispo` faux avec la raison ; idem chez un franchisé, et idem avec une charte vide.
  - **Une tâche `verifier-pages`, cas nominal :**
    - 2 posts hors charte sur 5 donnent `a_valider`, 2 appels `fb_supprimer` avec les bons `args`, et le rapport qui cite les deux liens ;
    - les crédits sont réglés et `credits > 0`.
  - **Cas d'arrêt et de vide :**
    - tout est conforme : `terminee`, sans appel ;
    - budget de réservation trop bas : arrêt `budget`, le rapport dit combien restent, et aucune tâche ne reste `en_cours` ;
    - mode démo : aucun appel au transport Graph ni au modèle, et le rapport est marqué démonstration.
  - **Catalogue :** agenci.json reste valide, et `wsm_ai_definitions_import` passe.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter.**
- [ ] **Step 4: Relancer** :
  - `e2e_pages_fb.php`, `e2e_agenci.php`, `e2e_vitrine_agents.php`, `e2e_solde.php`, `e2e_reglages.php` ;
  - puis `cles.php`, qui doit afficher 0/0.
- [ ] **Step 5: Commit** `feat(trooper): le community manager vérifie les pages liées`.

### Task 5: Valider et supprimer, post par post

**Files:**
- Modify: `generique/backoffice/php-api/agenci.php` (`wsm_ai_valider` : paramètre `?array $retenus = null`)
- Modify: `generique/backoffice/php-api/agenci_api.php` (`wsm_ai_api_executer_proposes` : branche `fb_supprimer`)
- Modify: `generique/backoffice/php-api/agenci_pages_fb.php`
- Modify: `generique/trooper/pages/tache.php` (rendu des appels `fb_supprimer`) et la page qui reçoit son POST
- Modify: `agenci_lang/{pl,en,nl}.php`
- Test: `tests/e2e_pages_fb.php` (section validation)

**Interfaces:**
- Consumes: Task 4 (forme des appels), Task 1 (`wsm_ai_fb_page`, `wsm_ai_fb_graph`).
- Produces:
  - **`wsm_ai_valider(..., array $appelsEdites = [], ?array $retenus = null)` :**
    - si `$retenus` n'est pas null, seuls les appels `fb_supprimer` dont l'index figure dans `$retenus` sont exécutés ;
    - les autres reçoivent un résultat `['ok' => true, 'code' => 0, 'detail' => 'Gardé']`, et leur post passe `retrait='garde'` ;
    - les arguments d'un appel `fb_supprimer` ne sont jamais modifiables (on ignore `appelsEdites` pour eux) ;
    - un refus passe tous les posts proposés de la tâche en `garde`.
  - **`wsm_ai_fb_supprimer(PDO $pdo, array $firma, array $args): array`** renvoie `['code' => int, 'ok' => bool, 'detail' => string]` :
    - il revérifie que la marque du client qui valide existe, qu'il en est propriétaire, que la page `page_ref` est liée à cette marque, en état `ok`, et que le post est dans `wsm_ai_posts_fb` pour cette page ;
    - si tout est bon : `DELETE /{post_id}` ;
    - succès : `retrait='supprime'`, sinon `echec` ;
    - journal `fb_post_supprime` ou `fb_post_echec`.
  - **Branche dans `wsm_ai_api_executer_proposes` :** `op === 'fb_supprimer'` appelle `wsm_ai_fb_supprimer`, et `api_id` 0 n'est jamais cherché dans les API du client.
  - **Écran `tache.php`, pour chaque appel `fb_supprimer` :**
    - une case `retenus[]` cochée par défaut, « Supprimer ce post » ;
    - le lien « Voir le post » (`rel="noopener"`, `target="_blank"`), l'extrait et les écarts ;
    - pas de champ JSON ;
    - la mention exacte « La suppression sur Facebook est définitive. ».

- [ ] **Step 1: Tests qui échouent** :
  - **Approbations :**
    - approuver avec `retenus=[0]` sur 2 appels : un seul DELETE envoyé (au bon `post_id`, avec `Authorization: Bearer`) ; le post 0 passe `supprime`, le post 1 passe `garde` ;
    - approuver avec `retenus=[]` : aucun DELETE, les deux passent `garde`, et un nouveau passage ne les repropose pas ;
    - refuser : aucun DELETE, les deux passent `garde`.
  - **Revérifications au moment de la suppression :**
    - page déliée entre proposition et approbation : aucun DELETE, ligne `echec` avec raison ;
    - franchisé détaché : idem ;
    - Graph répond 190 au DELETE : `echec`, la page passe `erreur`, et le DELETE suivant de la même tâche est quand même tenté si sa page est différente ;
    - `args` forgés (`page_ref` d'une autre marque) : aucun DELETE.
  - **Écran `tache.php`** (lecture des sources) : la case, la mention exacte, et l'absence de `textarea` pour `fb_supprimer`.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter.**
- [ ] **Step 4: Relancer** `e2e_pages_fb.php`, `e2e_agenci.php`, `e2e_reglages.php` (part modifiée inchangée), puis `cles.php` (0/0).
- [ ] **Step 5: Commit** `feat(trooper): supprimer les posts hors charte après validation`.

### Task 6: Console, documentation, vérification complète

**Files:**
- Modify: `generique/backoffice/marki.php` (dans la fiche marque, un tableau « Strony Facebook » : magasin, nom de la page, statut, dernier passage, sans jeton)
- Modify: `generique/trooper/README.md` (section « Vérification des pages Facebook liées »)
- Test: suites existantes

- [ ] **Step 1:** Ajouter le tableau console, avec `h()` sur chaque valeur, ainsi qu'un test statique dans `e2e_pages_fb.php` : `marki.php` appelle `wsm_ai_fb_pages` et ne contient pas `jeton_clair`.
- [ ] **Step 2:** README : comment obtenir un jeton de page, qui lie, qui valide, les lots, les limites (Facebook seulement, posts de la page seulement, suppression définitive).
- [ ] **Step 3:** Relancer `e2e_pages_fb`, `e2e_agenci`, `e2e_marques`, `e2e_solde`, `e2e_reglages`, `e2e_vitrine_agents`, `e2e_konsola_csrf`, `e2e_connexion_sms`, `cles.php`, puis l'audit de mise en page `--rapide --strict`.
- [ ] **Step 4: Commit** `docs(trooper): vérification des pages Facebook liées`.
