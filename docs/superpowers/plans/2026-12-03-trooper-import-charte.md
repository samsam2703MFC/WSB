# Trooper : importer la charte depuis un PDF. Plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Le propriétaire d'une marque dépose le PDF de sa charte, ses polices et ses illustrations ; Trooper propose la charte remplie ; il compare et applique en un clic.

**Architecture:** Un envoi en morceaux de 1 Mo, générique, sert toute la médiathèque. Deux nouveaux types de média (`typographie`, `illustration`). Une proposition de charte par marque, produite par une lecture du PDF (API de fichiers du modèle : dépôt, lecture par référence, suppression), affichée à côté de la charte actuelle sur la page Marque, appliquée champ par champ.

**Tech Stack:** PHP 8.3 sans framework, MySQL et SQLite (`wsm_ai_*`), JavaScript sans dépendance dans l'espace client, API Messages et API Files du modèle par curl, transports injectables pour les tests.

**Spec:** `docs/superpowers/specs/2026-12-03-trooper-import-charte-design.md`

## Global Constraints

- Rien n'est écrit dans la charte sans le clic « Appliquer la proposition » du propriétaire (ou de la console pour une marque sans propriétaire).
- Limites : PDF 50 Mo et 100 pages ; police 10 Mo ; illustration 8 Mo ; morceau d'envoi 1 Mo ; envois inachevés effacés après 24 h.
- Type par le contenu, jamais par le nom : PDF `%PDF-` ; TTF `00 01 00 00` ou `true` ; OTF `OTTO` ; WOFF2 `wOF2` ; images réencodées comme les photos ; SVG converti en PNG (Imagick), original jamais gardé ; sans Imagick SVG, SVG refusé avec un message.
- Le fichier déposé chez le fournisseur du modèle est supprimé juste après la lecture, réussie ou non.
- Fichiers de la médiathèque : hors du dossier public, noms aléatoires `[a-f0-9]{24}.<ext>` (extensions ajoutées : `ttf`, `otf`, `woff2`), servis par la page `media` après contrôle ; une police est toujours servie en pièce jointe.
- Les crédits de la lecture sont estimés et affichés avant, puis comptés dans `wsm_ai_conso` de l'entreprise (agent `import-charte`) ; refus si le plafond global de l'entreprise est atteint.
- Mode démonstration (pas de clé) : proposition d'exemple clairement marquée « exemple », sans appel réseau.
- Espace client en pl, fr, en, nl (`t()` / `wsm_ai_t()`, clés littérales, `cles.php` 0 manquante 0 en trop) ; console en polonais ; aucune « — » ; un seul bouton jaune par écran.
- Nouvelles tables dans les deux schémas, `wsm_ai_pret()`, `wsm_ai_export()` et `wsm_ai_purger()`.

## Review Focus

1. Envoi coupé au milieu, morceau rejoué deux fois, morceaux dans le désordre ou taille totale qui ment : rien d'assemblé de faux, reprise possible, pas de fichier orphelin après 24 h.
2. PDF protégé par mot de passe, scanné sans texte, de plus de 100 pages, ou réponse du modèle qui n'est pas le JSON attendu : message clair, aucun crédit compté pour un refus avant lecture, charte intacte.
3. Couleurs proposées mal formées (`#FFF`, `rgb(...)`, noms) ou plus de 12 couleurs, plus de 6 typographies : normalisées ou écartées par `wsm_ai_charte_normaliser`, jamais écrites telles quelles.
4. Un franchisé (non propriétaire) qui force l'adresse d'import ou d'application : refus par la bibliothèque, rien de lu ni d'écrit.
5. Un fichier `.woff2` qui est en fait un HTML ou un SVG avec script renommé : refusé par la signature ; jamais servi inline.

---

### Task 1: Envoi en morceaux pour la médiathèque

**Files:**
- Create: `generique/backoffice/php-api/agenci_envois.php`
- Modify: `generique/trooper/index.php` (route POST `envoi`, non publique, CSRF comme les autres), `generique/trooper/pages/mediatheque.php` (le formulaire passe par l'envoi en morceaux ; sans JavaScript, l'envoi classique reste), `generique/trooper/trooper.js` ou le script existant de l'espace client
- Modify: `generique/backoffice/php-api/agenci.php` (horloge : nettoyage des envois de plus de 24 h)
- Test: `generique/backoffice/php-api/tests/e2e_import_charte.php` (nouveau)

**Interfaces:**
- Produces:
  - Dossier `wsm_data_dir() . '/trooper-envois/<id>/'` (id = 24 hex aléatoires), `.htaccess` « Require all denied » comme la médiathèque ; méta en JSON dans le dossier (firma, membre, nom d'origine, taille annoncée, morceaux reçus).
  - `wsm_ai_envoi_ouvrir(array $firma, array $membre, string $nom, int $taille, string $type): array` → `[bool, string $idOuMessage]` ; refuse une taille au-delà de `WSM_AI_MEDIA_MAX[$type]`.
  - `wsm_ai_envoi_morceau(array $firma, array $membre, string $id, int $index, string $chemin): array` → `[bool, string]` ; morceau ≤ 1 Mo, index entre 0 et le nombre attendu, réécrire un même index est permis (reprise).
  - `wsm_ai_envoi_finir(PDO $pdo, array $firma, array $membre, string $id, array $meta): array` → même retour que `wsm_ai_media_ajouter_chemin` ; vérifie que tous les morceaux sont là et que la taille assemblée = taille annoncée, assemble, passe par `wsm_ai_media_ajouter_chemin`, efface le dossier.
  - `wsm_ai_envois_nettoyer(int $maxAge = 86400): int`.
  - Route `?p=envoi` : `action=ouvrir|morceau|finir`, réponse JSON `{ok, id|message, media_id?}`.

- [ ] **Step 1: Tests qui échouent** : un fichier de 3,4 Mo envoyé en 4 morceaux puis fini → un média, contenu identique octet pour octet ; morceau 2 rejoué → toujours un seul média correct ; finir avec un morceau manquant → refus, dossier gardé ; taille annoncée 3 Mo mais 3,4 Mo reçus → refus ; morceau de 1,5 Mo → refus ; id d'un autre membre ou d'une autre entreprise → refus ; id `../x` → refus ; `wsm_ai_envois_nettoyer` efface un dossier de 25 h et garde celui de 1 h ; route sans CSRF → 400.
- [ ] **Step 2: Lancer** `php generique/backoffice/php-api/tests/e2e_import_charte.php`, échec.
- [ ] **Step 3: Implémenter** la bibliothèque, la route et le script (découpe `Blob.slice`, 3 essais par morceau, barre de progression, message traduit).
- [ ] **Step 4: Relancer** `e2e_import_charte.php`, `e2e_marques.php`, `e2e_vitrine_agents.php`.
- [ ] **Step 5: Commit** `feat(trooper): envoi en morceaux pour la médiathèque`.

### Task 2: Types « Typographie » et « Illustration »

**Files:**
- Modify: `generique/backoffice/php-api/agenci_medias.php` (`WSM_AI_MEDIA_TYPES`, `WSM_AI_MEDIA_MAX`, `WSM_AI_MEDIA_MIMES`, `wsm_ai_media_signature`, `wsm_ai_media_creer`, `wsm_ai_media_nom_valide`), `generique/trooper/pages/media.php` (police en pièce jointe), `generique/trooper/pages/mediatheque.php` (filtres, icônes), traductions
- Test: `tests/e2e_import_charte.php` (section types)

**Interfaces:**
- Consumes: Task 1.
- Produces: types `typographie` (10 Mo ; `ttf` `font/ttf`, `otf` `font/otf`, `woff2` `font/woff2`) et `illustration` (8 Mo ; webp, jpg, png réencodés ; SVG converti en PNG par Imagick) ; `wsm_ai_media_svg_png(string $chemin): ?string` (chemin du PNG ou null).

- [ ] **Step 1: Tests qui échouent** : vrais en-têtes TTF, OTF, WOFF2 acceptés ; un HTML renommé `.woff2` refusé ; un SVG avec `<script>` : converti en PNG sans texte du script si Imagick SVG est là, sinon refusé avec le message ; aucun fichier `.svg` dans le dossier des médias ; la page `media` sert une police avec `Content-Disposition: attachment` ; filtres de la médiathèque et libellés dans les 4 langues ; export et purge comptent les nouveaux types.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter.**
- [ ] **Step 4: Relancer** `e2e_import_charte.php`, `e2e_marques.php`, `php agenci_lang/cles.php`.
- [ ] **Step 5: Commit** `feat(trooper): polices et illustrations dans la médiathèque`.

### Task 3: Lire le PDF et proposer la charte (bibliothèque)

**Files:**
- Create: `generique/backoffice/php-api/agenci_import_charte.php`
- Modify: schémas (table `wsm_ai_chartes_propositions`), `agenci.php` (`require_once`, `wsm_ai_pret`, export, purge)
- Test: `tests/e2e_import_charte.php` (section lecture)

**Interfaces:**
- Consumes: Task 2, `wsm_ai_charte`, `wsm_ai_charte_normaliser`, `wsm_ai_conso_ajouter`, `wsm_ai_conso_mois_firma`, `wsm_ai_profil_resolu` (type `classification`), `wsm_ai_transport`.
- Produces:
  - table `wsm_ai_chartes_propositions (id, marque_id UNIQUE, media_id, proposition_json, avertissements_json, credits, exemple INTEGER 0|1, created_at, created_by)`.
  - `wsm_ai_fichiers_transport(?callable $set = null): callable` : `fn(string $methode, string $chemin, ?string $fichier): [int $code, ?array $json]` (dépôt `POST /v1/files`, suppression `DELETE /v1/files/<id>`), remplaçable dans les tests.
  - `wsm_ai_charte_estimer(PDO $pdo, array $media): array` → `['pages' => int, 'credits' => int]` (pages comptées dans le PDF ; 100 pages au plus, sinon refus).
  - `wsm_ai_charte_lire(PDO $pdo, array $firma, array $membre, int $mediaId): array` → `[bool, string]` : droits (propriétaire de la marque), dépôt, appel avec un bloc document par référence et un schéma JSON (ton, mots_eviter, hashtags, exemples, couleurs[{nom, hex, usage}], typos[{nom, usage}], avertissements[]), suppression du dépôt dans un `finally`, normalisation, liaison police ↔ média `typographie` dont le nom de fichier ou le titre contient le nom (insensible à la casse et aux espaces), écriture de la proposition, consommation.
  - `wsm_ai_charte_proposition(PDO $pdo, int $marqueId): ?array`.

- [ ] **Step 1: Tests qui échouent** (transports simulés) : lecture réussie → proposition normalisée, la police « Gotham » reliée au média `gotham-bold.otf`, crédits comptés, fichier distant supprimé ; réponse non JSON → refus, charte intacte, fichier distant supprimé quand même ; dépôt refusé (PDF protégé) → message, aucun crédit ; 120 pages → refus avant tout appel ; plafond global atteint → refus avant tout appel ; non-propriétaire → refus ; sans clé → proposition d'exemple `exemple=1`, aucun appel ; `#FFF` → `#FFFFFF`, `rgb(...)` écarté, 14 couleurs → 12 ; une deuxième lecture remplace la proposition.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter.**
- [ ] **Step 4: Relancer** `e2e_import_charte.php`, `e2e_marques.php`, `e2e_agenci.php`.
- [ ] **Step 5: Commit** `feat(trooper): lecture d'un PDF de charte et proposition`.

### Task 4: Page Marque, importer, comparer, appliquer (et console)

**Files:**
- Modify: `generique/trooper/pages/marque.php` (bloc « Importer la charte » : PDF, polices, illustrations par l'envoi en morceaux ; coût estimé ; bouton « Lire la charte » ; écran de comparaison), `generique/backoffice/php-api/agenci_import_charte.php` (application), `generique/backoffice/marki.php` (mêmes actions pour une marque sans propriétaire), `trooper.css`, traductions
- Test: `tests/e2e_import_charte.php` (section page), `tests/e2e_vitrine_agents.php` (contrôles statiques de la page)

**Interfaces:**
- Consumes: Tasks 1-3.
- Produces: `wsm_ai_charte_appliquer(PDO $pdo, array $firma, array $membre, array $champs): array` → `[bool, string]` ; `$champs` ⊂ `ton`, `mots_eviter`, `hashtags`, `exemples`, `couleurs`, `typos` ; écrit par `wsm_ai_charte_ecrire` les seuls champs cochés, efface la proposition, journalise ; `wsm_ai_charte_appliquer_console(PDO $pdo, int $marqueId, array $champs, string $kto): array`.

- [ ] **Step 1: Tests qui échouent** : la page Marque d'un propriétaire montre le bloc d'import, celle d'un franchisé non ; avec une proposition, les deux colonnes, une case par champ, cochée seulement si le champ diffère ; appliquer `ton` et `couleurs` seuls → ces deux champs changent, les autres non, proposition effacée, ligne de journal ; POST d'un franchisé → refus ; proposition d'exemple marquée « exemple » ; un seul bouton jaune ; console : marque sans propriétaire, même parcours, refus si la marque a un propriétaire.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter.**
- [ ] **Step 4: Relancer** `e2e_import_charte.php`, `e2e_vitrine_agents.php`, `e2e_marques.php`, `php agenci_lang/cles.php`.
- [ ] **Step 5: Commit** `feat(trooper): importer et appliquer la charte depuis la page Marque`.

### Task 5: Agents, ton d'un franchisé qui part, docs et captures

**Files:**
- Modify: `generique/backoffice/php-api/agenci_marques.php` (`wsm_ai_charte_prompt` : typographies avec usage et fichier disponible, illustrations disponibles par titre et usage ; `wsm_ai_detacher` : le ton propre du franchisé qui part est copié dans la charte de sa nouvelle marque puis effacé de la fiche, comme la migration)
- Modify: `generique/trooper/README.md`, `webshops/trooper-agents/README.md`
- Test: `tests/e2e_marques.php` (prompt et départ), suites existantes

- [ ] **Step 1: Tests qui échouent** : le bloc charte du prompt cite « Gotham (titres) » et une illustration par son titre, sans chemin de fichier ni identifiant de stockage ; un franchisé avec un ton propre qui quitte la marque : sa nouvelle charte porte ce ton, sa fiche n'en a plus, le prompt le contient une fois.
- [ ] **Step 2: Lancer**, échec ; **Step 3: Implémenter** ; **Step 4: Relancer** `e2e_marques.php`, `e2e_import_charte.php`, `e2e_agenci.php`, `e2e_vitrine_agents.php`, `e2e_media.php`, `e2e_brand.php`, `php tools/build-ds.php generique/shop/ds --check`.
- [ ] **Step 5: Captures** (Playwright, ordinateur 1280 et iPhone 13, pl fr en nl) : bloc d'import, envoi en cours, écran de comparaison ; un seul bouton jaune, pas de débordement, pas de « — ».
- [ ] **Step 6: README** puis **Commit** `docs(trooper): importer la charte depuis un PDF`.
