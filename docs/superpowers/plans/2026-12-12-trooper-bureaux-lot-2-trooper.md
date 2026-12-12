# Les bureaux, lot 2 : l'onglet Bureaux de l'assistant Commercial (Trooper)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Dans l'espace client Trooper (`generique/trooper`), l'assistant Commercial gagne un onglet **Bureaux** : le franchisé suit les demandes de bureau de ses magasins (Meta et questionnaire) et ouvre l'onboarding dans son dashboard ; le siège relie au bon magasin les leads que le cockpit n'a pas su attribuer.

**Architecture:**
- Une bibliothèque `agenci_bureaux.php` (préfixe `wsm_ai_bureaux`) : la connexion « Cockpit du réseau » (une par marque, jeton chiffré), la correspondance des magasins (une colonne de `wsm_ai_magasins`), la relève de 15 minutes dans `wsm_ai_zegar`, les vues franchisé et siège, et Relier.
- Trooper ne garde que la liste légère du cockpit ; les coordonnées d'une demande sont lues en direct à l'ouverture du détail et jamais rangées.
- Deux pages (`bureaux`, `bureau`), un onglet dans `tr_cat_onglets`, une carte dans Connexions, des lignes « À faire » à l'Accueil.

**Tech Stack:** PHP 8, PDO (MySQL et SQLite), pages PHP de `generique/trooper`, tests `generique/backoffice/php-api/tests/e2e_*.php` sur SQLite temporaire, captures Playwright (`docs/trooper-imprimes-catalogues/rendre.js`).

**Spec:** `docs/superpowers/specs/2026-12-12-trooper-bureaux-design.md`. Maquette validée par le PDG le 12/12/2026 : `docs/trooper-assistant-commercial/maquette.js`, écrans `bx-bureaux`, `bx-demande`, `bx-siege`, `bx-relier`, `bx-relie`, `bx-connexion` (captures `bx-*-bureau.png` et `bx-*-iphone13.png`). Les pages reprennent ces écrans : mêmes blocs, mêmes textes.

**Dépend de :** le lot 1 (`docs/superpowers/plans/2026-12-12-trooper-bureaux-lot-1-cockpit.md`) pour les réponses du cockpit. Ce lot se construit et se teste sans lui : le cockpit est doublé par `wsm_ai_api_transport`.

## Global Constraints

- Aucun tiret cadratin (U+2014) dans les textes de l'interface, les dictionnaires ni les littéraux hors commentaires ; espace insécable (U+00A0) avant « : » et dans « 8 h 15 », comme les pages existantes.
- Style Trooper « Apple minimal » : marine #1B1F4B, jaune #FFC933, lavande, beige ; Baloo 2 et Work Sans ; rectangles arrondis, jamais de pilules ; **un seul bouton jaune (`btn primaire`) par écran** ; Troop petit.
- Quatre langues (fr, pl, en, nl). Ni collision ni débordement à 1280 px et sur iPhone 13, y compris en pl et nl.
- Droits : `wsm_ai_cat_peut($pdo, $firma, $membre, 'utiliser')` pour lire ; Relier exige le propriétaire de la marque (`wsm_ai_marque_proprietaire`) **et** `wsm_ai_cat_peut(..., 'valider')`. La connexion et la correspondance : propriétaire de la marque et `tr_admin($ctx)`.
- Un franchisé ne voit que les demandes dont le magasin du cockpit (`shop`) est celui d'un magasin qu'il exploite (`wsm_ai_magasins($pdo, $firma)` filtré sur `cockpit_shop`). Le siège voit toute sa marque.
- Trooper ne range **jamais** : nom de contact, e-mail, téléphone, adresse, réponses du formulaire. Le jeton du cockpit est chiffré (`wsm_ai_chiffrer`), jamais réaffiché, jamais journalisé, jamais passé à Claude ni à une page (seules ses 4 dernières lettres, `secret_fin`).
- Appels au cockpit : `wsm_ai_api_http` seulement (https, IP publique), en-tête `X-Trooper-Jeton`, `Accept: application/json`, réponse au plus 2 Mo pour la liste, 256 Ko pour un détail, et un seul essai (pas de relance dans la même minute).
- Relève : `GET /trooper/bureaux?jours=60`, toutes les 15 minutes (`prochain_at = maintenant + 900`). « En ligne » ne montre que les 30 derniers jours.
- Lien vers le dashboard : `base_url` dont la fin `/api/cockpit` devient `/dashboard/`, plus `?shop=<cockpit_shop>&vue=bureaux` (encodé).
- Migration idempotente sur les deux schémas : tables dans `schema/webshop_mrszoko.mysql.sql` et `.sqlite.sql`, et `wsm_ai_bureaux_pret` appelé par `wsm_ai_pret`.
- Noms : fonctions `wsm_ai_bureaux_*` (bibliothèque), `tr_bx_*` (pages) ; commentaires en français datés « 12/12/2026 » comme les fichiers voisins.
- Pas de pull request, pas de fusion, pas de mise en ligne dans ce plan : le PDG les demande. La boutique `trooper-agents` se met à jour par « Nouveau serveur (wsm) », action `deployer`.

## Review Focus

1. **Un magasin Trooper sans correspondance** (ou deux magasins sur le même `cockpit_shop`) : le premier ne reçoit rien et le dit (« Pas relié au cockpit ») ; le doublon est refusé à l'enregistrement.
2. **Le cockpit muet, lent ou qui répond autre chose que du JSON** (500, délai, HTML d'une page d'erreur, `leads` absent) : la liste précédente reste, `statut = 'erreur'`, « lu il y a 47 min » en orange et « Connexion à rétablir : Cockpit du réseau » à l'Accueil ; rien n'est effacé.
3. **Un franchisé qui force `?p=bureau&source=meta&id=<lead d'un autre magasin>`** : la même page « introuvable » qu'un numéro inexistant, et aucun appel au cockpit.
4. **Relier un lead que le siège a relié entre-temps dans le cockpit** (409 `deja_relie`) : message en clair « Déjà relié à Fournil Wavre dans le cockpit : rien n'a changé. », la ligne locale prend le magasin rendu, aucun autre effet.
5. **Un collaborateur sans `valider`, ou un franchisé, qui poste le formulaire Relier à la main** : refus, aucun `PUT` envoyé (le transport doublé le compte).

---

### Task 1: La connexion « Cockpit du réseau » et la correspondance des magasins

**Files:**
- Create: `generique/backoffice/php-api/agenci_bureaux.php`
- Modify: `generique/backoffice/php-api/agenci.php` (`require_once` après `agenci_devis.php`, appel `wsm_ai_bureaux_pret($pdo)` à la fin de `wsm_ai_pret`), `generique/backoffice/php-api/schema/webshop_mrszoko.mysql.sql`, `generique/backoffice/php-api/schema/webshop_mrszoko.sqlite.sql`
- Test: `generique/backoffice/php-api/tests/e2e_bureaux.php` (nouveau, gabarit `tests/e2e_devis.php` lignes 1-40)

**Interfaces:**
- Produces:
  - Table `wsm_ai_bureaux_cockpit` : `marque_id` (PK), `base_url`, `secret` (chiffré), `secret_fin` (4 car.), `statut` (`a_tester`, `ok`, `erreur`), `lu_at`, `lu_msg`, `prochain_at`, `lectures_json` (les 3 dernières : `[{at, ok, n, msg}]`), `membre_id`, `updated_at`.
  - Colonne `wsm_ai_magasins.cockpit_shop` (`VARCHAR(40) NOT NULL DEFAULT ''` en MySQL, `TEXT NOT NULL DEFAULT ''` en SQLite), posée par `wsm_ensure_columns`.
  - `wsm_ai_bureaux_pret(PDO $pdo): void` (idempotent, `static $fait` comme `wsm_ai_devis_pret`).
  - `wsm_ai_bureaux_connexion(PDO $pdo, array $firma): ?array` : la connexion de la marque du client (franchisé compris), sans `secret`.
  - `wsm_ai_bureaux_connexion_enregistrer(PDO $pdo, array $firma, array $membre, string $baseUrl, string $jeton): array` → `[bool ok, string message]`.
  - `wsm_ai_bureaux_cockpit_appel(PDO $pdo, array $cx, string $method, string $chemin, ?array $corps = null, int $max = 2097152): array` → `[int code, ?array json, string erreur]` ; `$cx` est la ligne complète (avec `secret`) ; `json` null si le corps n'est pas un objet JSON.
  - `wsm_ai_bureaux_tester(PDO $pdo, array $firma, array $membre): array` → `[bool ok, string message, array magasinsCockpit]` (`[['id' => string, 'nom' => string]]`, lus dans `GET /stores`).
  - `wsm_ai_bureaux_correspondance_enregistrer(PDO $pdo, array $firma, array $membre, array $map): array` → `[bool ok, string message]` ; `$map` : `[magasinId => cockpitShop]`, `''` délie.
  - `wsm_ai_bureaux_suggestion_nom(string $nomTrooper, array $magasinsCockpit): string` : l'id du magasin du cockpit dont le nom contient le nom Trooper ou l'inverse (sans casse ni accents), sinon `''`.

- [ ] **Step 1: Write the failing tests** (section « 1. connexion » de `e2e_bureaux.php`)

Mise en place : une marque `Fournil` dont `Boulangerie Test` (`$siege`, e-mail `boulangerie@exemple.test`, administrateur `$adminSiege`) est propriétaire (`wsm_ai_marque_proprietaire_definir`) ; un franchisé `Franchisé Wavre` (`$franchise`, `franchise@exemple.test`, `$adminFranchise`) qui exploite le magasin « Wavre » (`$magWavre`, code postal 1340) ; le siège qui exploite « Namur » (`$magNamur`, 5000) ; au siège, un collaborateur `$commercialSiege` qui a le poste Commercial sans `valider` (comme `e2e_devis.php` lignes 38-48) ; `$marqueId`, `$t0` (un instant fixe). `wsm_ai_api_resolveur(fn($h) => ['93.184.216.34'])`. Le transport doublé enregistre chaque appel dans `$appels[]` (`[method, url, headers, body]`) et répond selon `$reponses[$method . ' ' . chemin]`.

```php
$base = 'https://cockpit.exemple.test/api/cockpit';
$jeton = str_repeat('k', 40);
[$okC, $msgC] = wsm_ai_bureaux_connexion_enregistrer($pdo, $siege, $adminSiege, $base, $jeton);
ok('connexion : enregistrée par le siège', $okC, $msgC);
$cx = wsm_ai_bureaux_connexion($pdo, $siege);
ok('connexion : jamais le jeton, sa fin seulement', !isset($cx['secret']) && $cx['secret_fin'] === 'kkkk' && $cx['statut'] === 'a_tester');
ok('connexion : rangée chiffrée', !str_contains((string) $pdo->query("SELECT secret FROM wsm_ai_bureaux_cockpit")->fetchColumn(), $jeton));
ok('connexion : le franchisé la voit (même marque)', wsm_ai_bureaux_connexion($pdo, $franchise)['base_url'] === $base);
ok('connexion : refusée au franchisé', !wsm_ai_bureaux_connexion_enregistrer($pdo, $franchise, $adminFranchise, $base, $jeton)[0]);
ok('connexion : http refusé', !wsm_ai_bureaux_connexion_enregistrer($pdo, $siege, $adminSiege, 'http://cockpit.exemple.test/api/cockpit', $jeton)[0]);
ok('connexion : jeton trop court refusé', wsm_ai_bureaux_connexion_enregistrer($pdo, $siege, $adminSiege, $base, 'court')[1] === 'Le jeton compte au moins 32 caractères.');
ok('connexion : jeton vide, le rangé reste', wsm_ai_bureaux_connexion_enregistrer($pdo, $siege, $adminSiege, $base, '')[0] && wsm_ai_bureaux_connexion($pdo, $siege)['secret_fin'] === 'kkkk');
$reponses['GET /stores'] = [200, json_encode([['id' => 'a1', 'name' => 'Fournil Namur'], ['id' => 'b2', 'name' => 'Fournil Wavre']])];
[$okT, , $mc] = wsm_ai_bureaux_tester($pdo, $siege, $adminSiege);
ok('tester : GET /stores, en-tête X-Trooper-Jeton', $okT && end($appels)[0] === 'GET' && end($appels)[1] === "$base/stores" && in_array("X-Trooper-Jeton: $jeton", end($appels)[2], true));
ok('tester : statut ok, magasins lus', wsm_ai_bureaux_connexion($pdo, $siege)['statut'] === 'ok' && $mc === [['id' => 'a1', 'nom' => 'Fournil Namur'], ['id' => 'b2', 'nom' => 'Fournil Wavre']]);
ok('suggestion par le nom', wsm_ai_bureaux_suggestion_nom('Wavre', $mc) === 'b2' && wsm_ai_bureaux_suggestion_nom('Liège', $mc) === '');
ok('correspondance : enregistrée', wsm_ai_bureaux_correspondance_enregistrer($pdo, $siege, $adminSiege, [$magNamur => 'a1', $magWavre => 'b2'])[0]);
ok('correspondance : un magasin du cockpit pour deux magasins Trooper, refusé', !wsm_ai_bureaux_correspondance_enregistrer($pdo, $siege, $adminSiege, [$magNamur => 'b2', $magWavre => 'b2'])[0]
    && wsm_ai_magasin($pdo, $siege, $magNamur)['cockpit_shop'] === 'a1');
ok('correspondance : refusée au franchisé', !wsm_ai_bureaux_correspondance_enregistrer($pdo, $franchise, $adminFranchise, [$magWavre => ''])[0]);
$reponses['GET /stores'] = [401, '{"error":"jeton"}'];
ok('tester : 401, statut erreur, message clair', !wsm_ai_bureaux_tester($pdo, $siege, $adminSiege)[0] && wsm_ai_bureaux_connexion($pdo, $siege)['statut'] === 'erreur');
ok('le jeton n\'apparaît dans aucun journal', !str_contains(json_encode($pdo->query("SELECT * FROM wsm_ai_journal")->fetchAll()), $jeton));
```

- [ ] **Step 2: Run** `php generique/backoffice/php-api/tests/e2e_bureaux.php`. Expected: FAIL (`wsm_ai_bureaux_connexion_enregistrer` non défini).

- [ ] **Step 3: Implement** le schéma (deux fichiers SQL, même forme que `wsm_ai_devis`), `wsm_ai_bureaux_pret` (tables manquantes → `wsm_apply_schema`, puis `wsm_ensure_columns` pour `cockpit_shop`) et les fonctions de l'Interfaces block. Messages exacts : « Le jeton compte au moins 32 caractères. », « Ce magasin du cockpit est déjà relié à %s. », « Seul le siège de la marque règle cette connexion. », réussite du test « Cockpit joint : %d magasins. », échec « Le cockpit a répondu %d. » ou l'erreur de `wsm_ai_api_http`. L'adresse passe `wsm_ai_api_cible` et perd sa barre finale. `GET /stores` : accepter `name` ou `nom`, `id` en chaîne. Journal (`wsm_ai_journal`) : `bureaux_connexion` et `bureaux_correspondance`, sans jeton ni adresse complète.

- [ ] **Step 4: Run** le test. Expected: PASS, section 1.

- [ ] **Step 5: Commit** `git add` des fichiers ci-dessus ; message « Bureaux : connexion au cockpit et correspondance des magasins ».

---

### Task 2: La relève de 15 minutes

**Files:**
- Modify: `agenci_bureaux.php`, les deux schémas SQL, `agenci.php` (`wsm_ai_zegar` : une étape et le compteur `bureaux_lus`)
- Test: `tests/e2e_bureaux.php`, section « 2. relève »

**Interfaces:**
- Consumes: `wsm_ai_bureaux_cockpit_appel` (Task 1).
- Produces:
  - Table `wsm_ai_bureaux` : `id`, `marque_id`, `source` (`meta`, `questionnaire`), `ext_id`, `shop`, `magasin_cockpit`, `entreprise`, `cp`, `etat`, `motif`, `statut`, `recu_at`, `envoye_at`, `vu_at`, `contacte_at`, `connecte_at`, `traite_at`, `retard_at`, `lien`, `lu_at` ; `UNIQUE (marque_id, source, ext_id)`.
  - `wsm_ai_bureaux_relire(PDO $pdo, int $marqueId, ?int $now = null): array` → `[bool ok, int n, string message]`.
  - `wsm_ai_bureaux_releve_due(PDO $pdo, ?int $now = null): int` : relit chaque connexion dont `prochain_at` est passé (ou nul) ; rend le nombre de relèves réussies (compteur `bureaux_lus` de `wsm_ai_zegar`).

- [ ] **Step 1: Write the failing tests**

```php
$liste = ['lu' => '2026-12-12 10:00:00', 'jours' => 60,
  'leads' => [
    ['source' => 'meta', 'id' => 101, 'shopId' => null, 'magasin' => null, 'entreprise' => 'Atelier Vasseur', 'cp' => '1410', 'etat' => 'a_attribuer',
     'motif' => 'aucun magasin pour le code postal 1410', 'statut' => '', 'recu' => '2026-12-11 16:40:00', 'envoye' => null, 'vu' => null, 'contacte' => null, 'connecte' => null, 'retard' => null, 'lien' => null],
    ['source' => 'meta', 'id' => 102, 'shopId' => 'b2', 'magasin' => 'Fournil Wavre', 'entreprise' => 'Cabinet Lenoir', 'cp' => '1300', 'etat' => 'envoye',
     'motif' => '', 'statut' => 'nouveau', 'recu' => '2026-12-12 08:15:00', 'envoye' => '2026-12-12 08:16:00', 'vu' => null, 'contacte' => null, 'connecte' => null,
     'retard' => '2026-12-12 09:16:00', 'lien' => 'https://tfbuddy.exemple.test/leads/9', 'contact' => 'Jeanne Lenoir', 'email' => 'j@lenoir.test', 'telephone' => '0470000000'],
  ],
  'demandes' => [['source' => 'questionnaire', 'id' => 7, 'shopId' => 'a1', 'entreprise' => 'Studio Pixelle', 'cp' => '5000', 'statut' => 'a_valider', 'recu' => '2026-12-12 09:02:00', 'traite' => null]]];
$reponses['GET /trooper/bureaux?jours=60'] = [200, json_encode($liste)];
[$okR, $nR] = wsm_ai_bureaux_relire($pdo, $marqueId, $t0);
ok('relève : 3 demandes rangées', $okR && $nR === 3 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_bureaux")->fetchColumn() === 3);
$brut = json_encode($pdo->query("SELECT * FROM wsm_ai_bureaux")->fetchAll());
ok('relève : ni contact, ni e-mail, ni téléphone rangés, même si le cockpit les envoie', !str_contains($brut, 'Jeanne') && !str_contains($brut, 'lenoir.test') && !str_contains($brut, '0470000000'));
$cx = wsm_ai_bureaux_connexion($pdo, $siege);
ok('relève : prochaine dans 15 minutes, lecture notée', strtotime($cx['prochain_at']) === $t0 + 900 && $cx['statut'] === 'ok' && count(json_decode($cx['lectures_json'], true)) === 1);
$liste['leads'] = [$liste['leads'][1]];
$reponses['GET /trooper/bureaux?jours=60'] = [200, json_encode($liste)];
wsm_ai_bureaux_relire($pdo, $marqueId, $t0 + 900);
ok('relève : une demande disparue du cockpit disparaît', (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_bureaux WHERE ext_id = '101'")->fetchColumn() === 0);
foreach ([[500, 'oops'], [200, '<html>erreur</html>'], [200, '{"lu":"x"}'], [0, '']] as $i => $rep) {
    $reponses['GET /trooper/bureaux?jours=60'] = $rep;
    [$okE] = wsm_ai_bureaux_relire($pdo, $marqueId, $t0 + 1800 + $i);
    ok("relève en échec ($i) : la liste précédente reste, statut erreur", !$okE && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_bureaux")->fetchColumn() === 2
        && wsm_ai_bureaux_connexion($pdo, $siege)['statut'] === 'erreur');
}
ok('relève : 3 dernières lectures seulement', count(json_decode(wsm_ai_bureaux_connexion($pdo, $siege)['lectures_json'], true)) === 3);
$n0 = count($appels);
$z = wsm_ai_zegar($pdo, $t0 + 1801);
ok('horloge : pas avant l\'heure', $z['bureaux_lus'] === 0 && count($appels) === $n0);
$reponses['GET /trooper/bureaux?jours=60'] = [200, json_encode($liste)];
ok('horloge : relève due', wsm_ai_zegar($pdo, $t0 + 1803 + 900)['bureaux_lus'] === 1);
```

- [ ] **Step 2: Run** le test. Expected: FAIL (`wsm_ai_bureaux_relire` non défini).

- [ ] **Step 3: Implement.** Une réponse est valable si le code est 200 et que `leads` et `demandes` sont des listes ; chaque ligne est filtrée sur les colonnes de la table (une clé inconnue est ignorée, jamais rangée). En cas de succès : dans une transaction, `DELETE` des lignes de la marque puis `INSERT` de la liste (`lu_at` = maintenant). En cas d'échec : rien ne change dans `wsm_ai_bureaux` ; `statut = 'erreur'`, `lu_msg` dit pourquoi (« Le cockpit a répondu %d. », « Réponse illisible du cockpit. »). Dans les deux cas : `prochain_at = now + 900`, `lectures_json` garde les 3 dernières. Étape de `wsm_ai_zegar` dans un `try`, après les automatisations, sans arrêter les autres étapes.

- [ ] **Step 4: Run** le test. Expected: PASS, sections 1 et 2. Puis `php generique/backoffice/php-api/tests/e2e_agenci.php` (l'horloge) : PASS.

- [ ] **Step 5: Commit** « Bureaux : relève du cockpit toutes les 15 minutes ».

---

### Task 3: Ce que voient le franchisé et le siège

**Files:**
- Modify: `agenci_bureaux.php`
- Test: `tests/e2e_bureaux.php`, section « 3. vues »

**Interfaces:**
- Consumes: tables et connexion des Tasks 1 et 2.
- Produces:
  - `wsm_ai_bureaux_etape(array $row): int` : meta : `connecte_at` → 4, `statut = 'bureau_cree'` → 3, `contacte_at` ou `statut = 'contacte'` → 2, sinon 1 ; `statut = 'perdu'` → 0. Questionnaire : `rejoint` → 4, `cree` → 3, `a_valider`, `reprise`, `hors_zone` → 1, `refuse` → 0.
  - `wsm_ai_bureaux_groupe(array $row, int $now): string` : `a_traiter` (meta envoyé à un magasin, étape 1, sans `vu_at` ni `contacte_at` ; questionnaire `a_valider`), `en_cours` (étapes 2 et 3), `en_ligne` (étape 4 et `connecte_at` ou `traite_at` dans les 30 derniers jours), sinon `''`. Un lead `a_attribuer` n'est jamais d'un groupe franchisé.
  - `wsm_ai_bureaux_franchise(PDO $pdo, array $firma, ?int $magasinId = null, ?int $now = null): array` → `['connexion' => ?array, 'magasins' => [[id, nom, cockpit_shop]], 'a_traiter' => [], 'en_cours' => [], 'en_ligne' => [], 'sans_correspondance' => [noms]]` ; chaque ligne porte `etape`, `en_retard` (bool : `retard_at` passé et étape 1), `magasin_nom` (le nom Trooper).
  - `wsm_ai_bureaux_siege(PDO $pdo, array $firma, ?int $now = null): ?array` (null hors propriétaire) → `['a_relier' => [ligne + 'suggestion' => ?[id, nom]], 'par_magasin' => [[id, nom, recues, pas_vues, en_retard, en_ligne]] (30 jours), 'connexion' => ?array, 'relies' => int, 'magasins' => int]`.
  - `wsm_ai_bureaux_suggestion(string $cp, array $magasins): ?array` : le magasin dont `code_postal` (chiffres seulement) est numériquement le plus proche ; égalité : le plus petit `id` ; `null` si `$cp` ou tous les codes sont vides.
  - `wsm_ai_bureaux_visible(PDO $pdo, array $firma, string $source, int $id): ?array` : la ligne si le client la voit (siège : sa marque ; franchisé : `shop` d'un de ses magasins), sinon null.
  - `wsm_ai_bureaux_detail(PDO $pdo, array $firma, string $source, int $id): array` → `[?array ligne, ?array direct, string erreur]` ; `direct` = la réponse de `GET /trooper/bureaux/{source}/{id}` (max 256 Ko), jamais rangée ; aucun appel si `wsm_ai_bureaux_visible` rend null.
  - `wsm_ai_bureaux_lien_dashboard(string $baseUrl, string $shop): string`.
  - `wsm_ai_bureaux_a_faire(PDO $pdo, array $firma, ?int $now = null): int` : siège : `count(a_relier)` ; franchisé : `count(a_traiter)` (le badge de l'onglet et la ligne de l'Accueil).

- [ ] **Step 1: Write the failing tests**

```php
ok('étapes meta', wsm_ai_bureaux_etape(['source' => 'meta', 'statut' => 'nouveau', 'contacte_at' => null, 'connecte_at' => null]) === 1
    && wsm_ai_bureaux_etape(['source' => 'meta', 'statut' => 'bureau_cree', 'contacte_at' => 'x', 'connecte_at' => null]) === 3
    && wsm_ai_bureaux_etape(['source' => 'meta', 'statut' => 'perdu', 'contacte_at' => 'x', 'connecte_at' => null]) === 0);
ok('étapes questionnaire', wsm_ai_bureaux_etape(['source' => 'questionnaire', 'statut' => 'rejoint']) === 4 && wsm_ai_bureaux_etape(['source' => 'questionnaire', 'statut' => 'hors_zone']) === 1);
$mags = [['id' => 3, 'code_postal' => '1300'], ['id' => 1, 'code_postal' => '5000'], ['id' => 2, 'code_postal' => '1340']];
ok('suggestion : le plus proche', wsm_ai_bureaux_suggestion('1410', $mags)['id'] === 2);
ok('suggestion : égalité, le plus petit id', wsm_ai_bureaux_suggestion('1320', [['id' => 9, 'code_postal' => '1300'], ['id' => 4, 'code_postal' => '1340']])['id'] === 4);
ok('suggestion : sans code postal, aucune', wsm_ai_bureaux_suggestion('', $mags) === null && wsm_ai_bureaux_suggestion('B-1410', $mags)['id'] === 2);
ok('lien du dashboard', wsm_ai_bureaux_lien_dashboard('https://cockpit.exemple.test/api/cockpit', 'b 2') === 'https://cockpit.exemple.test/dashboard/?shop=b%202&vue=bureaux');
$vf = wsm_ai_bureaux_franchise($pdo, $franchise, null, $t1);
ok('franchisé : son lead à traiter, en retard', count($vf['a_traiter']) === 1 && $vf['a_traiter'][0]['entreprise'] === 'Cabinet Lenoir' && $vf['a_traiter'][0]['en_retard']);
ok('franchisé : rien de Namur, rien à relier', !str_contains(json_encode($vf), 'Studio Pixelle') && !str_contains(json_encode($vf), 'Atelier Vasseur'));
ok('franchisé : pas de vue siège', wsm_ai_bureaux_siege($pdo, $franchise, $t1) === null);
$vs = wsm_ai_bureaux_siege($pdo, $siege, $t1);
ok('siège : le lead à relier, avec sa suggestion', count($vs['a_relier']) === 1 && $vs['a_relier'][0]['suggestion']['id'] === $magWavre);
ok('siège : 2 magasins reliés sur 2', $vs['relies'] === 2 && $vs['magasins'] === 2);
ok('en ligne : 30 jours seulement', /* une ligne connectée il y a 31 jours n'est dans aucun groupe */ wsm_ai_bureaux_groupe(['source' => 'meta', 'etat' => 'envoye', 'statut' => 'bureau_connecte', 'connecte_at' => date('Y-m-d H:i:s', $t1 - 31 * 86400), 'contacte_at' => 'x', 'vu_at' => 'x'], $t1) === '');
$n0 = count($appels);
[$l, $d] = wsm_ai_bureaux_detail($pdo, $franchise, 'questionnaire', 7);
ok('détail : demande d\'un autre magasin, introuvable et aucun appel', $l === null && $d === null && count($appels) === $n0);
$reponses['GET /trooper/bureaux/meta/102'] = [200, json_encode(['lead' => ['id' => 102, 'contact' => 'Jeanne Lenoir', 'email' => 'j@lenoir.test'], 'reponses' => [['question' => 'Combien de personnes ?', 'reponse' => '12']]])];
[$l, $d] = wsm_ai_bureaux_detail($pdo, $franchise, 'meta', 102);
ok('détail : lu en direct, jamais rangé', $d['lead']['contact'] === 'Jeanne Lenoir' && !str_contains(json_encode($pdo->query("SELECT * FROM wsm_ai_bureaux")->fetchAll()), 'Jeanne'));
ok('à faire : siège 1, franchisé 1', wsm_ai_bureaux_a_faire($pdo, $siege, $t1) === 1 && wsm_ai_bureaux_a_faire($pdo, $franchise, $t1) === 1);
```

(`$t1` : un instant après la relève de la section 2, avec la liste complète relue. Le constructeur remet la liste de la section 2 au complet avant cette section.)

- [ ] **Step 2: Run** le test. Expected: FAIL (`wsm_ai_bureaux_etape` non défini).

- [ ] **Step 3: Implement** les fonctions de l'Interfaces block. Toutes les dates comparées en UTC comme `wsm_ai_maintenant`.

- [ ] **Step 4: Run** le test. Expected: PASS, sections 1 à 3.

- [ ] **Step 5: Commit** « Bureaux : vues du franchisé et du siège, détail lu en direct ».

---

### Task 4: Relier un lead (siège)

**Files:**
- Modify: `agenci_bureaux.php`
- Test: `tests/e2e_bureaux.php`, section « 4. relier »

**Interfaces:**
- Consumes: `wsm_ai_bureaux_cockpit_appel`, `wsm_ai_bureaux_visible`.
- Produces: `wsm_ai_bureaux_relier(PDO $pdo, array $firma, array $membre, int $leadId, int $magasinId): array` → `[bool ok, string message]`.

- [ ] **Step 1: Write the failing tests**

```php
$n0 = count($appels);
ok('relier : refusé au franchisé, sans appel', !wsm_ai_bureaux_relier($pdo, $franchise, $adminFranchise, 101, $magWavre)[0] && count($appels) === $n0);
ok('relier : refusé à un collaborateur sans valider, sans appel', !wsm_ai_bureaux_relier($pdo, $siege, $commercialSiege, 101, $magWavre)[0] && count($appels) === $n0);
ok('relier : un lead déjà envoyé, refusé sans appel', !wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 102, $magWavre)[0] && count($appels) === $n0);
wsm_ai_bureaux_correspondance_enregistrer($pdo, $siege, $adminSiege, [$magNamur => '']);
ok('relier : magasin sans correspondance', wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 101, $magNamur) === [false, 'Namur n\'est pas relié au cockpit : réglez la correspondance dans Connexions.']);
$reponses['PUT /trooper/bureaux/meta/101'] = [200, json_encode(['ok' => true])];
[$okL, $msgL] = wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 101, $magWavre);
ok('relier : PUT, corps {shopId} seul', $okL && end($appels)[0] === 'PUT' && end($appels)[1] === "$base/trooper/bureaux/meta/101" && json_decode(end($appels)[3], true) === ['shopId' => 'b2']);
ok('relier : la ligne passe à Wavre, message', $msgL === 'Relié à Wavre. Le cockpit l\'envoie dans son ERP et prévient le franchisé.'
    && wsm_ai_bureaux_visible($pdo, $franchise, 'meta', 101) !== null);
// Le lead 103, relié entre-temps dans le cockpit.
$reponses['PUT /trooper/bureaux/meta/103'] = [409, json_encode(['error' => 'deja_relie', 'magasin' => 'Fournil Wavre'])];
ok('relier : 409, dit en clair, rien d\'autre', wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 103, $magWavre) === [false, 'Déjà relié à Fournil Wavre dans le cockpit : rien n\'a changé.']);
$reponses['PUT /trooper/bureaux/meta/104'] = [422, json_encode(['error' => 'magasin inconnu'])];
ok('relier : 422, magasin inconnu du cockpit', wsm_ai_bureaux_relier($pdo, $siege, $adminSiege, 104, $magWavre)[1] === 'Le cockpit ne connaît pas ce magasin : vérifiez la correspondance dans Connexions.');
ok('relier : journal sans jeton', str_contains(json_encode($pdo->query("SELECT * FROM wsm_ai_journal WHERE action = 'bureaux_relier'")->fetchAll()), '101'));
```

(Les leads 103 et 104 sont ajoutés à la liste relue, `a_attribuer`, avant cette section ; la correspondance de Namur est remise après le test « sans correspondance ».)

- [ ] **Step 2: Run** le test. Expected: FAIL (`wsm_ai_bureaux_relier` non défini).

- [ ] **Step 3: Implement.** Ordre : droits (propriétaire de la marque et `valider`), ligne locale meta `a_attribuer` visible, magasin de la marque avec `cockpit_shop`, puis le `PUT`. Réponse 200 : la ligne prend `shop`, `magasin_cockpit`, `etat = 'a_envoyer'`, `motif = ''`. Réponse 409 `deja_relie` : la ligne prend le magasin rendu (`magasin_cockpit`) et `etat = 'envoye'` ; un 409 sans ce corps, un autre code, une erreur réseau : « Le cockpit n'a pas pu relier ce lead (%s). Rien n'a changé. ». Journal `bureaux_relier` (lead, magasin, résultat).

- [ ] **Step 4: Run** le test. Expected: PASS, sections 1 à 4.

- [ ] **Step 5: Commit** « Bureaux : relier un lead à un magasin (siège) ».

---

### Task 5: Les pages, l'onglet, Connexions et l'Accueil

**Files:**
- Create: `generique/trooper/pages/bureaux.php`, `generique/trooper/pages/bureau.php`, `generique/trooper/bureaux.css`
- Modify: `generique/trooper/index.php` (`TR_PAGES` : `bureaux`, `bureau`), `generique/trooper/catalogue_atelier.php` (`tr_cat_onglets`), `generique/trooper/pages/connexions.php`, `generique/trooper/pages/accueil.php`
- Test: `tests/e2e_bureaux.php`, section « 5. pages » (serveur PHP intégré et `$http`, `$csrf`, `$ouvrirSession`, `$propre` comme `e2e_devis.php` lignes 160-195)

**Interfaces:**
- Consumes: toutes les fonctions des Tasks 1 à 4.
- Produces: pages `?p=bureaux` (`&magasin=<id>` pour le filtre), `?p=bureau&source=meta|questionnaire&id=<n>` (POST `relier` + `magasin` pour le siège) ; formulaire de connexion dans `?p=connexions&bureaux=1`.

Ce que montrent les pages : les écrans de la maquette.
- `bureaux` franchisé = `bx-bureaux` : bulle de Troop (une phrase : ce qui attend et depuis quand), chiffres, À traiter / En cours / En ligne, aside « L'onboarding » avec le bouton jaune « Ouvrir le dashboard » (lien du magasin choisi, ou du premier), « D'où ça vient », « Ses limites ». Filtre par magasin s'il en a plusieurs. Magasin sans correspondance : « Pas relié au cockpit ».
- `bureaux` siège = `bx-siege` : À relier (motif du cockpit), tableau Par magasin, carte Le cockpit (« lu il y a %d min », orange si `statut = 'erreur'` ou plus de 30 minutes, prochaine relève), Ses limites.
- `bureau` = `bx-demande` (les 4 étapes en `ul.resume`, la demande lue en direct, « Que faire ? » avec le jaune « Faire l'onboarding dans le dashboard » et « Ouvrir dans TF Buddy » pour un lead Meta avec `lien`) ; pour le siège et un lead à relier = `bx-relier` (bulle de suggestion, `select` avec « (suggéré) », jaune « Relier à <magasin suggéré> ») ; après Relier = `bx-relie` (`p.flash.ok`, ou `p.flash` d'erreur avec le message de Task 4). Si le cockpit ne répond pas au détail : la ligne légère et « Le cockpit ne répond pas : les coordonnées ne sont pas lisibles pour l'instant. ».
- Onglet « Bureaux » dans `tr_cat_onglets`, entre Devis et Historique, seulement si la marque a une connexion ; badge `<span class="pastille">n</span>` quand `wsm_ai_bureaux_a_faire > 0` (un rectangle arrondi, pas une pilule).
- Connexions = `bx-connexion` : carte « Cockpit du réseau » (adresse, jeton masqué `••••kkkk`, Tester, Remplacer), tableau de correspondance (un `select` par magasin, prérempli par `wsm_ai_bureaux_suggestion_nom`), « Ce que le jeton ouvre », « Dernières lectures ». Visible du siège seulement.
- Accueil : `[t('%d demandes de bureau à traiter'), tr_url('bureaux'), 3]` (franchisé) ou `[t('%d leads à relier à un magasin'), tr_url('bureaux'), 3]` (siège) ; `statut = 'erreur'` : `[t('Connexion à rétablir : %s', t('Cockpit du réseau')), tr_url('connexions', ['bureaux' => 1]), 4]` pour le siège.

- [ ] **Step 1: Write the failing tests**

```php
$ouvrirSession('franchise@exemple.test');
$h = $http('?p=bureaux');
ok('franchisé : 200, un seul bouton jaune, propre', $h['code'] === 200 && substr_count($h['body'], 'btn primaire') === 1 && $propre($h['body']), [$h['code'], substr((string) @file_get_contents($journalSrv), -400)]);
ok('franchisé : onglet Bureaux courant, badge 1', str_contains($h['body'], 'aria-current="page">Bureaux') && str_contains($h['body'], 'class="pastille">1<'));
ok('franchisé : son lead, pas celui de Namur ni le lead à relier', str_contains($h['body'], 'Cabinet Lenoir') && !str_contains($h['body'], 'Studio Pixelle') && !str_contains($h['body'], 'Atelier Vasseur'));
ok('franchisé : le lien du dashboard', str_contains($h['body'], 'https://cockpit.exemple.test/dashboard/?shop=b2&amp;vue=bureaux'));
ok('franchisé : demande d\'un autre magasin introuvable', $http('?p=bureau&source=questionnaire&id=7')['code'] === 404);
$d = $http('?p=bureau&source=meta&id=102');
ok('franchisé : le détail, lu en direct, un seul jaune', $d['code'] === 200 && str_contains($d['body'], 'Jeanne Lenoir') && substr_count($d['body'], 'btn primaire') === 1 && str_contains($d['body'], 'Ouvrir dans TF Buddy'));
ok('franchisé : pas de formulaire Relier', !str_contains($d['body'], 'name="relier"'));
$n0 = count($appels);
$r = $http('?p=bureau&source=meta&id=101', ['_csrf' => $csrf($d['body']), 'relier' => '1', 'magasin' => (string) $magWavre]);
ok('franchisé : Relier posté à la main, refusé, aucun PUT', $r['code'] >= 400 && count($appels) === $n0);
ok('franchisé : pas de carte Cockpit dans Connexions', !str_contains($http('?p=connexions')['body'], 'Cockpit du réseau'));
$ouvrirSession('boulangerie@exemple.test');
$s = $http('?p=bureaux');
ok('siège : À relier, motif du cockpit, un seul jaune', str_contains($s['body'], 'aucun magasin pour le code postal 1410') && substr_count($s['body'], 'btn primaire') <= 1 && $propre($s['body']));
$f = $http('?p=bureau&source=meta&id=101')['body'];
ok('siège : Relier, la suggestion', str_contains($f, 'Relier à Wavre') && str_contains($f, '(suggéré)'));
$r = $http('?p=bureau&source=meta&id=101', ['_csrf' => $csrf($f), 'relier' => '1', 'magasin' => (string) $magWavre]);
ok('siège : Relier, 303 puis confirmation', $r['code'] === 303 && str_contains($http('?p=bureau&source=meta&id=101')['body'], 'flash ok'));
ok('siège : Connexions, la carte et la correspondance', str_contains($c = $http('?p=connexions&bureaux=1')['body'], 'Cockpit du réseau') && str_contains($c, '••••') && !str_contains($c, str_repeat('k', 40)));
$liste['leads'][] = ['source' => 'meta', 'id' => 105, 'shopId' => null, 'magasin' => null, 'entreprise' => 'Agence Delmotte', 'cp' => '', 'etat' => 'a_attribuer',
    'motif' => 'pas de code postal dans les réponses', 'statut' => '', 'recu' => '2026-12-12 11:00:00', 'envoye' => null, 'vu' => null, 'contacte' => null, 'connecte' => null, 'retard' => null, 'lien' => null];
$reponses['GET /trooper/bureaux?jours=60'] = [200, json_encode($liste)];
wsm_ai_bureaux_relire($pdo, $marqueId);
ok('accueil : la ligne À faire du siège', str_contains($http('?p=accueil')['body'], '1 leads à relier à un magasin'));
ok('relier sans code postal : aucune suggestion, pas de bouton « Relier à »', !str_contains($http('?p=bureau&source=meta&id=105')['body'], 'Relier à '));
$reponses['GET /trooper/bureaux?jours=60'] = [500, ''];
wsm_ai_bureaux_relire($pdo, $marqueId);
ok('accueil : connexion à rétablir', str_contains($http('?p=accueil')['body'], 'Connexion à rétablir'));
ok('liste : lu il y a, en orange', str_contains($http('?p=bureaux')['body'], 'class="lu retard"'));
```

Sans suggestion, le bouton jaune du détail siège dit « Relier » et le `select` n'a pas d'option présélectionnée. Si le constructeur ajoute une forme au singulier (« 1 lead à relier »), il adapte l'assertion et le note dans son rapport.

- [ ] **Step 2: Run** le test. Expected: FAIL (`?p=bureaux` hors de `TR_PAGES`).

- [ ] **Step 3: Implement** les pages et la CSS (classes et blocs de la maquette `bx-*` ; le CSS de la maquette pour ces écrans est la source). Le détail rend 404 avec `tr_vide` quand `wsm_ai_bureaux_detail` rend une ligne nulle. Le POST Relier vérifie `_csrf` et rend 403 hors siège avant tout appel. Toutes les chaînes passent par `t()`.

- [ ] **Step 4: Run** le test, puis `php generique/backoffice/php-api/tests/e2e_devis.php` et `php generique/backoffice/php-api/tests/e2e_catalogues.php` (l'onglet partagé). Expected: PASS.

- [ ] **Step 5: Commit** « Bureaux : onglet, pages, carte Connexions et Accueil ».

---

### Task 6: Quatre langues, contrôles, documentation et captures

**Files:**
- Modify: `generique/backoffice/php-api/agenci_lang/cles.php` (ajouter `"$api/agenci_bureaux.php"` à la liste), les dictionnaires pl, en, nl de `agenci_lang/`, `generique/backoffice/php-api/tests/e2e_vitrine_agents.php` (ligne 110 : la liste des fichiers contrôlés pour U+2014 : `agenci_bureaux.php`, `pages/bureaux.php`, `pages/bureau.php`, `bureaux.css`), `generique/trooper/README.md` (une section « Bureaux »), `docs/trooper-assistant-commercial/LISEZMOI.md` (ce qui est construit)
- Create: `docs/trooper-bureaux/semer.php`, `docs/trooper-bureaux/LISEZMOI.md`, captures `docs/trooper-bureaux/*.png`

**Interfaces:**
- Consumes: les pages de Task 5.

- [ ] **Step 1: Run** `php generique/backoffice/php-api/agenci_lang/cles.php`. Expected: FAIL, les clés nouvelles manquent en pl, en, nl.

- [ ] **Step 2: Translate** chaque clé nouvelle dans les trois dictionnaires (vocabulaire déjà employé par les dictionnaires pour « franchisé », « siège », « connexion », « lead »).

- [ ] **Step 3: Run** `php generique/backoffice/php-api/agenci_lang/cles.php` et `php generique/backoffice/php-api/tests/e2e_vitrine_agents.php`. Expected: PASS, aucune clé manquante, aucun U+2014.

- [ ] **Step 4: Captures.** `docs/trooper-bureaux/semer.php` (modèle : `docs/trooper-imprimes-catalogues/semer.php`) sème la marque, les deux clients, la correspondance et la liste de la section 2 sans réseau (les lignes `wsm_ai_bureaux` écrites directement, le détail doublé). Rendre avec `node docs/trooper-imprimes-catalogues/rendre.js` (ou une copie locale) : franchisé, détail, siège, relier, relié, connexion ; bureau 1280 et iPhone 13 ; plus `bureaux` et `bureau` en pl et nl sur iPhone 13. Expected: aucun avertissement de débordement ; chaque capture regardée : ni collision, ni texte coupé, un seul jaune, « : » jamais seul en début de ligne. Comparer côte à côte avec les `bx-*` de la maquette.

- [ ] **Step 5: Run** tous les tests touchés : `e2e_bureaux.php`, `e2e_devis.php`, `e2e_catalogues.php`, `e2e_vitrine_agents.php`, `agenci_lang/cles.php`, et `php -l` sur chaque fichier nouveau. Expected: tout PASS.

- [ ] **Step 6: Commit** « Bureaux : quatre langues, documentation et captures ».

---

## Après le lot

- Le PDG regarde les captures, puis décide de la PR, de la fusion et de la mise à jour de `trooper-agents`.
- Mise en service réelle, dans l'ordre : lot 1 en ligne dans le cockpit ; `php shared/bin/trooper_jeton.php --bureaux` dans le cockpit ; le siège colle l'adresse et le jeton dans Connexions › Cockpit du réseau, « Tester », puis règle la correspondance.
