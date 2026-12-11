# Imprimés et catalogues dans l'espace client Trooper, lot 1 : le moteur et l'atelier

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Un client de l'espace Trooper crée un catalogue imprimable (A4 ou A5, de 8 à 16 pages par 2) à partir de sa liste de produits importée, dans sa charte. Les 4 pages de la marque sont verrouillées. Le PDF se fait dans le navigateur.

**Architecture:**
- Le module Marketing « Imprimés et catalogues » (consultant_BO, `marketing/app/api/src/Service/CatalogueService.php`) est **repris en PHP** dans la bibliothèque de l'espace client.
- Les règles des pages (capacités des mises en page, pages par 2, 4 pages de la marque, gamme par gamme, page de parité, remplissage) vivent dans des fonctions pures, testées sans base. On y ajoute un fichier pour les produits et un pour le stockage.
- Les écrans sont des pages PHP de `generique/trooper/pages/`. Le rendu des pages utilise les couleurs et les polices de la charte du client (`wsm_ai_chartes`), jamais celles de L'Atelier by.
- L'impression est une page sans `tr_head` qui appelle `window.print()`, comme `faktura_druk.php`.

**Tech Stack:** PHP 8 (`declare(strict_types=1)`), MySQL et SQLite (schémas jumeaux), HTML et CSS (`@page`, unités `cqw`), tests PHP autonomes (`generique/backoffice/php-api/tests/`), Playwright pour les captures.

**Spec:**
- La maquette validée par le PDG le 11/12/2026 : `docs/trooper-assistant-commercial/` (`LISEZMOI.md`, `maquette.js`, captures).
- Le module d'origine : consultant_BO `marketing/app/docs/API_REGISTRY.md` §14 et `marketing/app/api/src/Service/CatalogueService.php`.

## Les lots (un plan par lot ; celui-ci est le lot 1)

1. **Lot 1, ce plan.** Les produits importés, le moteur des pages, la charte des catalogues (les 4 pages de la marque), l'atelier en 6 étapes sans Troop, les contrôles et l'impression.
2. **Lot 2.** Troop dans l'atelier :
   - créer depuis une demande ;
   - ses questions sur ce que les règles laissent ouvert ;
   - les textes dans le ton de la charte ;
   - le PDF et l'état (PDF prêt, Imprimé) demandés par Troop passent par Validations (décision 1).
3. **Lot 3.** Les versions par magasin (prix, QR, adresse, horaires des fêtes, conditions de commande), FR et NL. Le franchisé reçoit, adapte et crée (décision 3).
4. **Lot 4.**
   - Les autres supports : leaflet A5, dépliant A4, bon de commande, affiche A3 avec QR, catalogue en ligne à feuilleter.
   - La matrice des imprimés.

## Global Constraints

- Aucun tiret cadratin (U+2014) dans un texte affiché, un dictionnaire ou un littéral de code hors commentaire. `tests/e2e_vitrine_agents.php` §5 le vérifie : les nouveaux fichiers sont ajoutés à ses deux listes.
- Tout texte affiché passe par `t()`, `th()` ou `tn()`, avec sa traduction dans `agenci_lang/pl.php`, `en.php` et `nl.php`. Les nouveaux fichiers sont ajoutés à la liste de `agenci_lang/cles.php:26`.
- Le style est celui de l'espace client : `trooper.css`, jetons `--t-*`, `.carte`, `.colonnes`, `.pile`, `.seg`. Les coins sont arrondis, jamais en pilule. Il y a un seul `.btn.primaire` (jaune) par écran.
- Chaque table nouvelle existe dans les deux schémas (`schema/webshop_mrszoko.mysql.sql` et `.sqlite.sql`), préfixe `wsm_ai_`. Une base existante la reçoit par une fonction `…_pret($pdo)` appelée depuis `wsm_ai_pret` (`agenci.php:186`).
- Toute lecture et toute écriture filtrent par `firma_id` (l'entreprise de la session). Une marque se lit par `marque_id` via `wsm_ai_marque_de`.
- Valeurs du module, reprises telles quelles :
  - `PAGE_COUNTS = [8, 10, 12, 14, 16]` ;
  - `BRAND_PAGES = 4` ;
  - `FORMATS = ['A5', 'A4']` (148 × 210 et 210 × 297 mm) ;
  - `STATUSES = ['brouillon', 'pret', 'imprime']` ;
  - `LANGS = ['fr', 'nl']` ;
  - `LAYOUTS = ['vedette' => 5, 'grille' => 6, 'liste' => 12, 'mosaique' => 4, 'une_image' => 1, 'deux_images' => 2, 'pleine' => 1, 'presentation' => 0, 'presentation_liste' => 8]` ;
  - `TEMPLATES = ['A', 'B', 'C']` ;
  - `HEADERS = ['titre', 'bandeau', 'grande']` ;
  - `FILLERS = ['photo', 'illustration']` ;
  - `EMPTY_PAGE = ['layout' => 'grille', 'category' => null]`.
- Libellés affichés, ceux de la maquette :
  - mises en page : « 1 vedette + 4 », « Grille 2 × 3 », « Liste avec prix », « Grandes vignettes 2 × 2 », « 1 image », « 2 images », « Pleine page », « Présentation seule », « Présentation + liste » ;
  - gabarits : « A · Classique », « B · Bandeau », « C · Épuré » ;
  - en-têtes : « Titre + pictogramme », « Bandeau illustré », « Grande illustration » ;
  - états : « Brouillon », « PDF prêt », « Imprimé ».
- Aucun prix inventé : un prix vient de la liste de produits du client, en centimes.

## Review Focus

1. **Une liste de produits importée deux fois, ou modifiée après coup.** Un produit déjà dans un catalogue garde sa place : on ne recrée pas les identifiants. On met à jour par la référence (`ref`), et un produit retiré de la liste passe `actif = 0`.
2. **Trop de produits pour 16 pages.** On passe en listes. Si cela ne suffit pas, la dernière page devient « Notre sélection » en liste et un contrôle « alerte » nomme les produits restés sans place. Jamais d'erreur 500, jamais de produit perdu sans le dire.
3. **Une charte sans couleur ni police.** Le rendu prend les couleurs et polices par défaut de l'espace (`--t-*`, Baloo 2 et Work Sans), sans erreur.
4. **Réduire le nombre de pages.** Une page qui porte des produits ou une présentation n'est jamais retirée en silence : un refus nomme les pages concernées (règle `CATALOGUE_PAGES_NOT_EMPTY` du module).
5. **Un franchisé ouvre la charte des catalogues.** Il lit en lecture seule ; seul le propriétaire de la marque l'écrit (comme `wsm_ai_chartes`, `agenci_marques.php:234`).

---

### Task 1: La liste des produits et son import

**Files:**
- Create: `generique/backoffice/php-api/agenci_produits.php`
- Modify:
  - `generique/backoffice/php-api/agenci.php:43` : `require_once` après `agenci_sms_commercial.php` ; appel `wsm_ai_produits_pret($pdo)` dans `wsm_ai_pret`.
  - `schema/webshop_mrszoko.mysql.sql`, `schema/webshop_mrszoko.sqlite.sql` : tables `wsm_ai_produits`, `wsm_ai_promotions`.
- Test: `generique/backoffice/php-api/tests/e2e_catalogues.php` (nouveau, sur le modèle de `tests/e2e_marques.php:1-50` : SQLite temporaire, `ok()`, `exit($fail ? 1 : 0)`)

**Interfaces:**
- Produces :
  - `wsm_ai_produits_pret(PDO $pdo): void`.
  - `wsm_ai_produits(PDO $pdo, int $firmaId, bool $actifsSeuls = true): array`. Rend une liste de produits `{id, ref, nom, categorie, gamme, prix_cents, unite, desc_fr, desc_nl, media_id, dispo_du, dispo_au, actif}`, triée par catégorie puis par nom.
  - `wsm_ai_produits_importer_csv(PDO $pdo, int $firmaId, string $csv, string $par): array`. Rend `{crees:int, maj:int, retires:int, erreurs: list<array{ligne:int, message:string}>}`.
  - `wsm_ai_promotions(PDO $pdo, int $firmaId, ?string $jour = null): array`. Rend les promotions actives ce jour-là, `{id, type: 'bundle'|'remise', libelle, prix_cents, prix_avant_cents, pct, produits: list<int>, du, au}`.
  - `wsm_ai_promotion_ecrire(PDO $pdo, int $firmaId, array $p): array`. Rend `[bool $ok, string $msg, int $id]`.
- Tables :
  - `wsm_ai_produits` : id, firma_id, ref (UNIQUE avec firma_id), nom, categorie, gamme, prix_cents, unite, desc_fr, desc_nl, media_id, dispo_du, dispo_au, actif, updated_at.
  - `wsm_ai_promotions` : id, firma_id, type, libelle, prix_cents, prix_avant_cents, pct, produits_json, du, au, actif.

- [ ] **Step 1: Write the failing test** (section « 1. produits » de `e2e_catalogues.php`)

```php
$csv = "ref;nom;categorie;gamme;prix;unite;description_fr;description_nl\n"
     . "B1;Baguette tradition;Pains;;1,20;pièce;Au levain;\n"
     . "G1;Galette frangipane, 6 parts;Galettes;Épiphanie;19,50;pièce;;\n";
$r = wsm_ai_produits_importer_csv($pdo, $fid, $csv, 'test');
ok('import : 2 créés', $r['crees'] === 2 && $r['erreurs'] === [], $r);
$p = wsm_ai_produits($pdo, $fid);
ok('prix en centimes', $p[0]['prix_cents'] === 120 || $p[1]['prix_cents'] === 120);
$id1 = (int) array_values(array_filter($p, fn($x) => $x['ref'] === 'B1'))[0]['id'];
$r2 = wsm_ai_produits_importer_csv($pdo, $fid, "ref;nom;categorie;prix\nB1;Baguette tradition;Pains;1,30\n", 'test');
ok('réimport : mis à jour par ref, même id', $r2['maj'] === 1 && (int) wsm_ai_produits($pdo, $fid)[0]['id'] === $id1);
ok('réimport : G1 absent passe inactif', $r2['retires'] === 1 && count(wsm_ai_produits($pdo, $fid)) === 1);
$r3 = wsm_ai_produits_importer_csv($pdo, $fid, "ref;nom;prix\n;Sans ref;abc\n", 'test');
ok('ligne fausse : erreur nommée, rien d\'écrit', $r3['crees'] === 0 && $r3['erreurs'][0]['ligne'] === 2);
ok('autre entreprise : rien', wsm_ai_produits($pdo, $fid2) === []);
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php generique/backoffice/php-api/tests/e2e_catalogues.php`
Expected: FAIL, « Call to undefined function wsm_ai_produits_importer_csv ».

- [ ] **Step 3: Implement the tables and the functions in `agenci_produits.php`**

Règles du CSV :
- séparateur `;` ou `,`, deviné sur l'en-tête ; en-têtes sans casse ni accents ;
- colonnes reconnues : ref, nom, categorie, gamme, prix (virgule ou point, en euros, vers des centimes), unite, description_fr, description_nl, photo (identifiant d'un média de la médiathèque visible par l'entreprise, sinon ignoré), dispo_du, dispo_au (AAAA-MM-JJ ou JJ/MM/AAAA) ;
- `ref` et `nom` sont obligatoires, prix ≥ 0 ; 2 000 lignes au plus ;
- une ligne fausse n'arrête pas les autres, mais **si une seule ligne est fausse, rien n'est écrit** (transaction), et les erreurs sont rendues ;
- import réussi : les produits absents du fichier passent `actif = 0`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php generique/backoffice/php-api/tests/e2e_catalogues.php`
Expected: la section 1 est entièrement ✓, sortie 0.

- [ ] **Step 5: Commit**

```bash
git add generique/backoffice/php-api/agenci_produits.php generique/backoffice/php-api/agenci.php generique/backoffice/php-api/schema generique/backoffice/php-api/tests/e2e_catalogues.php
git commit -m "Trooper : la liste des produits d'une entreprise, importée en CSV"
```

### Task 2: Le moteur des pages (repris du module)

**Files:**
- Create: `generique/backoffice/php-api/agenci_catalogues_regles.php` (fonctions pures, sans base ; chargé par `agenci.php`)
- Test: `generique/backoffice/php-api/tests/catalogues_regles.php` (nouveau, sans base)

**Interfaces:**
- Constantes : `WSM_AI_CAT_PAGES = [8,10,12,14,16]`, `WSM_AI_CAT_MARQUE = 4`, `WSM_AI_CAT_FORMATS = ['A5' => [148,210], 'A4' => [210,297]]`, `WSM_AI_CAT_MISES` (= `LAYOUTS` du module), `WSM_AI_CAT_PRESENTATIONS = ['presentation','presentation_liste']`, `WSM_AI_CAT_GABARITS`, `WSM_AI_CAT_ENTETES`, `WSM_AI_CAT_STATUTS`, `WSM_AI_CAT_VIDE`.
- Une page : `{layout, category: ?string, gamme: ?string, product: ?int, template: 'A'|'B'|'C', header, script: bool, filler: ?string, filler_media: ?int, desc: bool, text: ?string}`. Une catégorie est son nom ; une gamme aussi.
- Fonctions produites :
  - `wsm_ai_cat_taille(int $interieures): int` : la plus petite taille qui les contient (`smallestFormat`, `CatalogueService.php:1071`).
  - `wsm_ai_cat_pages_auto(array $produits, array $gammes): array` (`autoPages`, `CatalogueService.php:2104`). Paramètres : `$produits` est une liste de `{id, categorie, gamme}`, `$gammes` la liste ordonnée des gammes cochées. Rend `{pages: list<page>, taille: int}`.
    - Une catégorie occupe sa page, la première en vedette.
    - Gamme par gamme : sa présentation **sur une page paire (de gauche) du catalogue entier**, couverture = page 1. Sinon une page libre `{layout:'libre'}` est insérée devant.
    - Passe en listes si la taille dépasse 16 ; au-delà, la dernière page devient « Notre sélection » (`layout:'liste', category:null`).
  - `wsm_ai_cat_remplir(array $pages, array $produits): array` (`fill`, `CatalogueService.php:2286`). Rend `{items: list<list<int>>, restes: list<int>}`.
    - Chaque page prend les produits de sa catégorie (et de sa gamme quand elle en a), dans la limite de sa capacité.
    - « Notre sélection » prend ce qui reste, en dernier.
    - Une pleine page prend son `product`.
  - `wsm_ai_cat_redimensionner(array $pages, int $taille, array $produits): array` (`resize`, `CatalogueService.php:2246`). Lance `InvalidArgumentException` avec le message « La page %d porte %d produit(s). » (page numérotée dans le catalogue entier) quand une page non vide serait retirée.

- [ ] **Step 1: Write the failing tests** (`tests/catalogues_regles.php`)

```php
ok('taille : 5 intérieures → 10', wsm_ai_cat_taille(5) === 10);
ok('taille : 12 → 16 ; 30 → 16', wsm_ai_cat_taille(12) === 16 && wsm_ai_cat_taille(30) === 16);
// le scénario de la maquette : 6 pains, 4 viennoiseries, 3 pâtisseries, 3 galettes (gamme Épiphanie)
$a = wsm_ai_cat_pages_auto($prods, ['Épiphanie']);
ok('12 pages calculées', $a['taille'] === 12, $a['taille']);
$i = array_search('presentation', array_column($a['pages'], 'layout'), true);
ok('présentation de la gamme sur une page paire', (($i + 3) % 2) === 0, $i + 3);
ok('une page libre de parité devant', $a['pages'][$i - 1]['layout'] === 'libre');
$r = wsm_ai_cat_remplir($a['pages'], $prods);
ok('aucun produit sans place', $r['restes'] === []);
ok('grille : 6 au plus par page', max(array_map('count', $r['items'])) <= 6);
$big = wsm_ai_cat_pages_auto(array_map(fn($n) => ['id' => $n, 'categorie' => 'C' . ($n % 20), 'gamme' => ''], range(1, 300)), []);
ok('300 produits : 16 pages, la dernière « Notre sélection »', $big['taille'] === 16 && end($big['pages'])['layout'] === 'liste' && end($big['pages'])['category'] === null);
try { wsm_ai_cat_redimensionner($a['pages'], 8, $prods); ok('réduire : refusé', false); }
catch (InvalidArgumentException $e) { ok('réduire : refusé en nommant la page', str_contains($e->getMessage(), 'La page ')); }
```

- [ ] **Step 2: Run to verify it fails**

Run: `php generique/backoffice/php-api/tests/catalogues_regles.php`
Expected: FAIL, fonctions inconnues.

- [ ] **Step 3: Implement `agenci_catalogues_regles.php`**

Reprendre la logique des méthodes citées, en tableaux PHP simples. Il n'y a ni offres ni blocs du module dans ce lot : la vignette bundle est un `item` de type `promo`, ajouté par la tâche 4.

- [ ] **Step 4: Run to verify it passes**

Run: `php generique/backoffice/php-api/tests/catalogues_regles.php`
Expected: tout ✓, sortie 0.

- [ ] **Step 5: Commit**

```bash
git add generique/backoffice/php-api/agenci_catalogues_regles.php generique/backoffice/php-api/agenci.php generique/backoffice/php-api/tests/catalogues_regles.php
git commit -m "Trooper : le moteur des pages des catalogues, repris du module Marketing"
```

### Task 3: La charte des catalogues (les 4 pages de la marque)

**Files:**
- Create: `generique/backoffice/php-api/agenci_catalogues.php` (stockage des catalogues et de la charte des catalogues)
- Modify: les schémas (table `wsm_ai_charte_catalogues`), `agenci.php` (`require_once`, appel `wsm_ai_catalogues_pret`)
- Test: `tests/e2e_catalogues.php`, section « 2. charte des catalogues »

**Interfaces:**
- Consumes : `wsm_ai_marque_de`, `wsm_ai_marque_proprietaire` (`agenci_marques.php:84`), `wsm_ai_charte`.
- Table `wsm_ai_charte_catalogues` : id, marque_id, version, contenu_json, publie (0/1), publie_at, updated_by. Une ligne par version ; la dernière publiée fait foi.
- Le contenu :
  - `{couverture: {gabarit: 'A'|'B'|'C', media_id: ?int}, page2: {gabarit, titre, texte, media_id}, avant_derniere: {gabarit, titre, texte}, derniere: {gabarit, qr_url, texte}}` ;
  - libellés : couverture A « Pleine couleur », B « Illustration », C « Photo » ; page 2 et avant-dernière A « Texte seul », B « Image en haut », C « Image en bas » ; dernière A « QR et boutique », B « Boutique en avant », C « Le magasin ».
- Fonctions produites :
  - `wsm_ai_charte_cat(PDO $pdo, int $marqueId, ?int $version = null): array`. Rend la publiée ; sans elle, `{version: 0, contenu: défauts}`.
  - `wsm_ai_charte_cat_ecrire(PDO $pdo, array $firma, array $membre, array $contenu, bool $publier): array`. Rend `[bool, string, int $version]`.
  - `wsm_ai_charte_cat_controles(PDO $pdo, int $marqueId): array`. Rend une liste de `{niveau: 'alerte'|'question'|'ok', titre, detail}`. Les contrôles « Avant de publier » : textes remplis et dans leur place (page 2 : 520 signes au plus en gabarit B ou C, 1 000 en A ; reprise de `BRAND_TEXT_FIT`), QR en https.

- [ ] **Step 1: Write the failing test**

```php
ok('sans charte publiée : version 0, défauts', wsm_ai_charte_cat($pdo, $mid)['version'] === 0);
[$okF] = wsm_ai_charte_cat_ecrire($pdo, $franchise, $membreF, $contenu, true);
ok('un franchisé ne l\'écrit pas', $okF === false);
[$ok, , $v] = wsm_ai_charte_cat_ecrire($pdo, $proprio, $membreP, $contenu, true);
ok('le propriétaire publie la version 1', $ok && $v === 1 && wsm_ai_charte_cat($pdo, $mid)['version'] === 1);
$contenu['page2']['texte'] = str_repeat('a', 600); $contenu['page2']['gabarit'] = 'B';
ok('texte trop long : contrôle « alerte »', in_array('alerte', array_column(wsm_ai_charte_cat_controles_pour($contenu), 'niveau'), true));
```

(`wsm_ai_charte_cat_controles_pour(array $contenu): array` est la partie pure de `…_controles`.)

- [ ] **Step 2: Run to verify it fails**

Run: `php generique/backoffice/php-api/tests/e2e_catalogues.php`
Expected: FAIL sur la section 2.

- [ ] **Step 3: Implement** dans `agenci_catalogues.php`. Droits : `wsm_ai_marque_proprietaire` et `tr_admin`, comme pour la charte (`agenci_marques.php:234`).

- [ ] **Step 4: Run to verify it passes** (même commande, sections 1 et 2 ✓)

- [ ] **Step 5: Commit**

```bash
git commit -am "Trooper : la charte des catalogues, ses 4 pages de la marque et ses versions"
```

### Task 4: Le catalogue enregistré, son remplissage et ses contrôles

**Files:**
- Modify: `agenci_catalogues.php`, schémas (table `wsm_ai_catalogues`)
- Test: `tests/e2e_catalogues.php`, section « 3. catalogue »

**Interfaces:**
- Consumes : Task 1 (`wsm_ai_produits`, `wsm_ai_promotions`), Task 2 (tout), Task 3 (`wsm_ai_charte_cat`).
- Table `wsm_ai_catalogues` : id, firma_id, marque_id, titre, support ('catalogue' seul au lot 1), format, taille, taille_fixe, source ('choix'|'gamme'), langs_json, statut, charte_version (posée au passage « imprime »), reglages_json (`{produits: list<int>, gammes: list<string>, promotions: list<int>, pages: list<page>}`), created_at, updated_at, updated_by.
- Fonctions produites :
  - `wsm_ai_catalogue_creer(PDO $pdo, array $firma, array $membre, array $e): array` : `[bool, string, int $id]`.
    - Entrée `$e = {titre, format, source, langs, produits, gammes, promotions, taille?: int}`.
    - Les pages sont calculées par `wsm_ai_cat_pages_auto`, sauf si `taille` est donnée et fixée.
  - `wsm_ai_catalogue(PDO $pdo, int $firmaId, int $id): ?array` : la ligne décodée, plus `pages_remplies` : pour chaque page du catalogue entier (marque comprise), `{n, sorte: 'marque'|'interieure', slot?: 'couverture'|'page2'|'avant_derniere'|'derniere', page?, items: list<produit|promo>}`.
  - `wsm_ai_catalogue_maj(PDO $pdo, array $firma, array $membre, int $id, array $e): array` : `[bool, string]`. Les champs de `creer`, plus `pages` (une liste de pages intérieures) et `repartir: bool` (recalcule). Un changement de taille passe par `wsm_ai_cat_redimensionner`, son refus devient le message.
  - `wsm_ai_catalogue_statut(PDO $pdo, array $firma, array $membre, int $id, string $statut): array` : `[bool, string]`. « imprime » fige `charte_version`.
  - `wsm_ai_catalogue_controles(PDO $pdo, array $cat): array` : une liste de `{niveau, titre, detail, pages: list<int>}`. Les contrôles :
    - pages vides ;
    - produits sans place (alerte) ;
    - produit sans photo (question) ;
    - produit hors disponibilité pendant la diffusion (alerte) ;
    - promotion échue (alerte) ;
    - charte des catalogues non publiée (alerte) ;
    - description NL manquante quand NL est cochée (alerte : « rien n'est imprimé, jamais le français ») ;
    - taille paire entre 8 et 16 (ok).
- Une promotion `bundle` cochée devient un item `{type:'promo'}` en tête de la page de la catégorie de son premier produit et prend une case. Une `remise` barre le prix de ses produits (prix barré, prix remisé, « −N % »).

- [ ] **Step 1: Write the failing test**

```php
[$ok, , $cid] = wsm_ai_catalogue_creer($pdo, $f, $m, ['titre' => 'Restaurants et hôtels, hiver 2027', 'format' => 'A4', 'source' => 'choix', 'langs' => ['fr'], 'produits' => $ids, 'gammes' => ['Épiphanie'], 'promotions' => [$bundleId]]);
$c = wsm_ai_catalogue($pdo, $fid, $cid);
ok('12 pages, 4 de la marque aux bonnes places', count($c['pages_remplies']) === 12 && $c['pages_remplies'][0]['slot'] === 'couverture' && $c['pages_remplies'][11]['slot'] === 'derniere');
ok('le bundle prend une case des galettes', in_array('promo', array_column(array_merge(...array_column($c['pages_remplies'], 'items')), 'type'), true));
ok('un autre client ne le lit pas', wsm_ai_catalogue($pdo, $fid2, $cid) === null);
[$okR, $msg] = wsm_ai_catalogue_maj($pdo, $f, $m, $cid, ['taille' => 8]);
ok('réduire à 8 : refusé, la page nommée', !$okR && str_contains($msg, 'La page '));
ok('NL sans description : alerte', in_array('alerte', array_column(wsm_ai_catalogue_controles($pdo, wsm_ai_catalogue_avec($c, ['langs' => ['fr', 'nl']])), 'niveau'), true));
[$okS] = wsm_ai_catalogue_statut($pdo, $f, $m, $cid, 'imprime');
ok('imprimé : la version de la charte est figée', $okS && wsm_ai_catalogue($pdo, $fid, $cid)['charte_version'] === 1);
```

(`wsm_ai_catalogue_avec(array $cat, array $changes): array` est une aide de test dans le fichier de test.)

- [ ] **Step 2: Run to verify it fails.** Même commande ; la section 3 échoue.
- [ ] **Step 3: Implement** dans `agenci_catalogues.php`. Droits : `wsm_ai_peut($membre, 'utiliser', $posteCommercial)` pour créer et modifier. Statut : propriétaire, admin, ou membre `peut_valider`.
- [ ] **Step 4: Run to verify it passes.** Sections 1 à 3 ✓.
- [ ] **Step 5: Commit**

```bash
git commit -am "Trooper : le catalogue enregistré, ses pages remplies, ses promotions et ses contrôles"
```

### Task 5: Le rendu d'une page, dans la charte du client

**Files:**
- Create: `generique/trooper/catalogue_rendu.php` (chargé par les pages qui montrent un catalogue)
- Create: `generique/trooper/catalogue.css` (les classes `.pg` de la maquette, en `cqw`, sans couleur en dur hors des variables)
- Test: `tests/e2e_catalogues.php`, section « 4. rendu »

**Interfaces:**
- Consumes : `wsm_ai_catalogue` (Task 4), `wsm_ai_charte` (couleurs et polices), `wsm_ai_charte_cat`, `wsm_ai_magasins`, `wsm_ai_media_logo`.
- Produces :
  - `tr_cat_variables(array $charte): string`. Rend un `style="--v:…;--oc:…;--cr:…;--en:…;--f-titre:…;--f-texte:…"` :
    - couleur principale = 1re couleur de la charte ; accent = 2e ; fond clair = la plus claire ; encre = la plus foncée ;
    - sans couleur : les jetons `--t-*` ;
    - polices : 1re typo pour les titres, 2e pour les textes, sinon Baloo 2 et Work Sans.
  - `tr_cat_page(array $page, array $cat, array $ctx): string`. Rend le HTML d'une page (`<div class="pg …">`), avec le rendu de chaque layout de la maquette (`maquette.js`, objet `PG`) : couverture, page 2, avant-dernière, dernière (QR dessiné en SVG côté serveur), grille, vedette, liste, mosaïque, 1 image, 2 images, pleine page (avec promotion), présentation, présentation + liste, libre.
  - `tr_cat_qr(string $url): string`. Rend un SVG.
    - Une bibliothèque QR existe-t-elle déjà ? Chercher `qr` dans `generique/backoffice/php-api/` d'abord ; sinon, encodeur QR minimal en PHP (version 1 à 4, correction M), dans `generique/backoffice/php-api/qr.php`, testé sur une URL connue contre un SVG de référence.
  - Prix affichés par `wsm_ai_prix_txt(int $cents, string $lang)` : « 1,20 € ».
  - Textes affichés : ceux de la langue du catalogue ; jamais un texte inventé.

- [ ] **Step 1: Write the failing test**

```php
$html = tr_cat_page($c['pages_remplies'][2], $c, $ctxRendu);
ok('rendu : la grille montre les noms et les prix', str_contains($html, 'Baguette tradition') && str_contains($html, '1,20'));
ok('rendu : variables de la charte', str_contains(tr_cat_variables(['couleurs' => [['hex' => '#2F4A3A'], ['hex' => '#C8873A']]]), '--v:#2F4A3A'));
ok('rendu : charte vide, pas d\'erreur', tr_cat_variables(['couleurs' => [], 'typos' => []]) !== '');
ok('QR : un SVG', str_starts_with(tr_cat_qr('https://exemple.test/'), '<svg'));
ok('aucun tiret cadratin dans le rendu', !str_contains($html, "\u{2014}"));
```

- [ ] **Step 2 à 4: Run, implement, run.** Même commande ; la section 4 passe de ✗ à ✓.
- [ ] **Step 5: Commit**

```bash
git commit -am "Trooper : le rendu des pages des catalogues dans la charte du client"
```

### Task 6: L'atelier, 6 étapes (sans Troop), et les produits

**Files:**
- Create :
  - `generique/trooper/pages/catalogues.php` : la liste des imprimés, « Créer un imprimé » ;
  - `generique/trooper/pages/catalogue.php` : l'atelier, `?p=catalogue&id=N&e=1..6` ;
  - `generique/trooper/pages/catalogue-charte.php` : la charte appliquée et la charte des catalogues ;
  - `generique/trooper/pages/produits.php` : la liste et l'import CSV, Administration.
- Modify :
  - `generique/trooper/index.php:33` : `TR_PAGES` + `catalogues`, `catalogue`, `catalogue-charte`, `catalogue-imprimer`, `produits`.
  - `generique/trooper/lib.php` : le menu Administration + « Produits ».
  - `generique/trooper/pages/agent.php` : pour l'agent de kod `commercial`, les onglets de la maquette. « Imprimés et catalogues » mène à `catalogues` ; les autres onglets gardent la page actuelle.
  - `generique/trooper/trooper.css` : les classes `.etapes`, `.sup`, `.mep`, `.plan`, `.apercu`, `.checks`, `.double`, `.verrou` de `docs/trooper-assistant-commercial/maquette.css`, sans les classes `.pg` (dans `catalogue.css`).
- Test : `tests/e2e_catalogues.php`, section « 5. écrans » (requêtes HTTP sur `php -S`, comme les autres e2e qui servent l'espace), puis captures Playwright.

**Interfaces:**
- Consumes : Tasks 1 à 5.
- Chaque étape est un formulaire POST (jeton CSRF de `tr_post()`) qui appelle `wsm_ai_catalogue_maj`, puis redirige vers l'étape suivante. Les écrans reprennent la maquette (`cat-1-catalogue` à `cat-6-imprimer`, `cat-page`, `charte`) :
  1. **Catalogue** : support (Catalogue seul actif, les autres grisés « bientôt »), titre, source, format, pages (« N (calculé) » ou fixées), langues. Partir d'un catalogue en place : copie ses pages et ses produits. La charte appliquée est à droite.
  2. **Produits** : la grille des produits actifs avec filtres par catégorie, les promotions à cocher.
  3. **Présentation** : catégorie par catégorie, la mise en page, la pleine page, le gabarit, l'en-tête et la manuscrite. Le plan des pages : les pages de la marque montrées avec leur cadenas, sans liste ; « Répartir automatiquement » ; « Fixer le nombre de pages ».
  4. **Questions** : au lot 1, un écran qui dit « Troop pose ses questions ici au lot 2 », passé d'office. Le lien « Continuer » va à l'étape 5.
  5. **Validation** : toutes les pages rendues (Task 5) et les contrôles (Task 4).
  6. **Feuilleter, imprimer** : la double page, les vignettes, les boutons « PDF imprimeur », « Aperçu au format fini », « Livret A4 plié » (vers Task 7) et l'état (Brouillon, PDF prêt, Imprimé).
- `?p=catalogue&id=N&page=K` : l'écran « une page » (`cat-page`).
- Une seule `.btn.primaire` par écran : « Continuer » ou « PDF imprimeur ».

- [ ] **Step 1: Write the failing test** (section 5) : chaque page répond 200 pour le propriétaire, 404 ou redirection pour une autre entreprise ; l'étape 3 enregistre une mise en page et la page 3 la montre ; aucun tiret cadratin dans le HTML servi.
- [ ] **Step 2: Run to verify it fails.** Même commande ; la section 5 échoue.
- [ ] **Step 3: Implement the five pages.**
- [ ] **Step 4: Run to verify it passes.** Même commande ; sections 1 à 5 ✓.
- [ ] **Step 5: Captures.** Écrire `docs/trooper-imprimes-catalogues/rendre.js` (même principe que `docs/trooper-assistant-commercial/rendre.js`, contre `php -S`, base semée par un script `semer.php` à côté). Le faire tourner sur bureau 1280 et iPhone 13, en fr et en pl : aucun débordement signalé. Relire chaque capture (collisions, marges).
- [ ] **Step 6: Commit**

```bash
git add generique/trooper docs/trooper-imprimes-catalogues generique/backoffice/php-api/tests/e2e_catalogues.php
git commit -m "Trooper : l'atelier des catalogues en 6 étapes, la charte appliquée et les produits"
```

### Task 7: Imprimer : PDF imprimeur, aperçu, livret

**Files:**
- Create: `generique/trooper/pages/catalogue-imprimer.php` (sans `tr_head`, comme `pages/media.php` ; droits vérifiés avant toute sortie)
- Test: `tests/e2e_catalogues.php`, section « 6. impression »

**Interfaces:**
- `?p=catalogue-imprimer&id=N&mode=imprimeur|apercu|livret`.
  - **imprimeur** : `@page { size: <format + 6 mm>; margin: 0 }`, fond perdu 3 mm, traits de coupe dessinés hors du format fini, une page par feuille.
  - **apercu** : `@page { size: <format> }`, sans fond perdu.
  - **livret** : A4 paysage, 2 pages A5 par face, dans l'ordre d'imposition d'un cahier piqué. Pour n pages : feuille k recto = (n − 2k, 2k + 1), verso = (2k + 2, n − 2k − 1), k partant de 0. Refusé pour un catalogue A4 (« Le livret plie deux pages A5 sur une feuille A4. »).
- Un bouton « Imprimer ou enregistrer en PDF » appelle `window.print()`. Il est masqué à l'impression.
- Fonction pure pour le test : `tr_cat_imposition(int $n): array`. Elle rend la liste des faces `[[gauche, droite], …]`.

- [ ] **Step 1: Write the failing test**

```php
ok('imposition 8 pages', tr_cat_imposition(8) === [[8, 1], [2, 7], [6, 3], [4, 5]]);
ok('imposition 12 : 6 faces, chaque page une fois', count(tr_cat_imposition(12)) === 6 && count(array_unique(array_merge(...tr_cat_imposition(12)))) === 12);
// HTTP : mode imprimeur contient « size: 216mm 303mm » pour A4 ; livret sur A4 refusé ; autre entreprise : 404 sans corps
```

- [ ] **Step 2 à 4: Run, implement, run.** Même commande ; la section 6 passe de ✗ à ✓.
- [ ] **Step 5: Vérifier dans Chromium.** Avec Playwright, `page.pdf({preferCSSPageSize: true})` sur les trois modes du catalogue semé. Ouvrir le PDF et le relire en PNG : nombre de pages, fond perdu, traits de coupe, aucune page coupée.
- [ ] **Step 6: Commit**

```bash
git commit -am "Trooper : imprimer un catalogue, PDF imprimeur, aperçu et livret"
```

### Task 8: Traductions, vérifications et documentation

**Files:**
- Modify :
  - `agenci_lang/pl.php`, `en.php`, `nl.php` : chaque nouveau texte ;
  - `agenci_lang/cles.php:26` : les nouveaux fichiers ;
  - `tests/e2e_vitrine_agents.php:90` et `:111` : les nouveaux fichiers dans les deux listes du contrôle du tiret ;
  - `generique/trooper/README.md` : section « Imprimés et catalogues » (produits, charte des catalogues, atelier, impression, ce qui viendra aux lots 2 à 4) ;
  - `docs/trooper-assistant-commercial/LISEZMOI.md` : « Lot 1 livré », avec le lien vers les captures.

- [ ] **Step 1:** Run `php generique/backoffice/php-api/agenci_lang/cles.php --manque nl` (puis pl, en). Expected : aucun texte des nouveaux fichiers sans traduction.
- [ ] **Step 2:** Run la suite :
  - `php generique/backoffice/php-api/tests/catalogues_regles.php`
  - `php generique/backoffice/php-api/tests/e2e_catalogues.php`
  - `php generique/backoffice/php-api/tests/e2e_vitrine_agents.php`
  - `php generique/backoffice/php-api/tests/e2e_agenci.php`
  - `php generique/backoffice/php-api/tests/e2e_marques.php`

  Expected : sortie 0 partout.
- [ ] **Step 3:** Captures en pl et nl (Task 6 step 5), relues : aucun texte qui déborde.
- [ ] **Step 4: Commit et push**

```bash
git commit -am "Trooper : imprimés et catalogues, traductions, vérifications et documentation du lot 1"
git push -u origin claude/cool-franklin-6tdcf6
```
