# Trooper, livraison 1 : le socle marques, magasins, médiathèque, charte

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** donner à chaque client Trooper une marque, des magasins, une
médiathèque privée et une charte graphique, avec le rattachement des
franchisés à la marque de leur franchiseur, sans casser l'espace actuel.

**Architecture:** deux nouvelles bibliothèques à côté de `agenci.php` :
`agenci_marques.php` (marques, magasins, rattachement, invitations, charte)
et `agenci_medias.php` (médiathèque : stockage privé, droits, service des
fichiers). Cinq tables nouvelles et une colonne `marque_id` sur
`wsm_ai_firmy`. L'espace client gagne cinq pages (`marque`, `mediatheque`,
`magasins`, `rejoindre`, `media`) ; la console gagne `marki.php`. Toute la
logique et tous les droits vivent dans les bibliothèques ; les pages ne font
qu'afficher et appeler.

**Tech Stack:** PHP 8.3, PDO (SQLite en local et en test, MySQL sur le
serveur), GD pour ré-encoder les images, tests PHP « maison » (`ok()`), le
design system « Trooper Shop » en style Apple (`generique/trooper/trooper.css`).

**Spec:** `docs/superpowers/specs/2026-12-03-trooper-donnees-marque-magasin-design.md`
(sections 5.1 à 5.3, 5.6, 5.11, 7 ; étape 1 de la section 6).

## Global Constraints

- Branche `claude/determined-maxwell-katwdy` ; commit avec les deux lignes
  `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` et
  `Claude-Session: https://claude.ai/code/session_01BN39E5TPZyjyoJy6n9as6d`.
- Tout texte visible de l'espace client passe par `t()`, `th()`, `tn()` (pages)
  ou `wsm_ai_t()` (bibliothèques), en français source, traduit en `pl`, `en`,
  `nl` dans `backoffice/php-api/agenci_lang/{pl,en,nl}.php`. La console parle
  polonais, sans traduction.
- **Aucun tiret long « — »** dans un texte visible (code, traductions, e-mails).
- Design : un filet de 1 px, aucune bordure plus épaisse, aucune ombre hors
  des jetons `--t-ombre-*` / `--t-anneau`, aucun rayon 999px, **un seul
  bouton jaune (`.btn.primaire`) par écran**.
- Chaque POST de l'espace client : CSRF (déjà dans `index.php`), droits
  vérifiés **dans la bibliothèque**, accès support en lecture seule (déjà
  refusé par `index.php`).
- Les deux schémas `schema/webshop_mrszoko.mysql.sql` et `.sqlite.sql`
  reçoivent les mêmes tables ; une base existante les reçoit par
  `wsm_ai_pret()` (schéma rejoué + `wsm_ensure_columns`).
- Toute nouvelle table entre dans `wsm_ai_export()` et `wsm_ai_purger()`.
- Un franchisé ne voit **jamais** ce qu'un autre client a rangé (portées
  client et magasin) ; seul le propriétaire de la marque lit les données de
  portée magasin de ses franchisés, sans les modifier (spec 7.1).
- Les fichiers de la médiathèque vivent hors du dossier public
  (`wsm_data_dir() . '/trooper-medias'`) et ne sont servis que par la page
  `media` après contrôle.

## Review Focus

1. **Un identifiant de média deviné** (`?p=media&id=N` d'un autre client) :
   réponse 404, aucun octet du fichier. Test : Task 3, `wsm_ai_media_fichier`
   renvoie `null` pour le média d'un autre franchisé.
2. **Un lien d'invitation ouvert par un scanner d'e-mails** (GET) : il ne doit
   pas être consommé. Test : Task 5, `wsm_ai_invitation_lire` deux fois puis
   `wsm_ai_rattacher` réussit encore.
3. **Un logo PNG transparent** : la transparence survit au ré-encodage. Test :
   Task 3, pixel (0,0) d'un PNG transparent envoyé comme `logo` garde un
   alpha de 127.
4. **Le franchiseur dont l'essai expire et dont les données sont purgées** :
   ses franchisés gardent la charte et les médias de la marque. Test : Task 6.
5. **La même adresse invitée par deux marques** : deux clients distincts,
   l'écran « choisir » les liste tous les deux, aucun média ne passe de l'un
   à l'autre. Test : Task 5.

---

### Task 1 : tables, colonne `marque_id`, migration des clients existants

**Files:**
- Modify: `generique/backoffice/php-api/schema/webshop_mrszoko.mysql.sql` (après `wsm_ai_journal`, et colonne dans `wsm_ai_firmy`)
- Modify: `generique/backoffice/php-api/schema/webshop_mrszoko.sqlite.sql` (idem)
- Create: `generique/backoffice/php-api/agenci_marques.php`
- Modify: `generique/backoffice/php-api/agenci.php` (`wsm_ai_pret`, `wsm_ai_firma_creer`, `require_once` en tête)
- Create: `generique/backoffice/php-api/tests/e2e_marques.php`

**Interfaces:**
- Produces (tables) :
  - `wsm_ai_marques` : `id`, `nom` VARCHAR(200), `proprietaire_firma_id` INT UNSIGNED NOT NULL DEFAULT 0 (0 = aucun), `origine` VARCHAR(20) (`client` | `console`), `code_externe` VARCHAR(80) DEFAULT '', `created_at`, `updated_at`.
  - `wsm_ai_magasins` : `id`, `marque_id`, `firma_id` (exploitant, 0 = aucun), `nom`, `adresse`, `code_postal`, `ville`, `pays` CHAR(2) DEFAULT 'FR', `horaires` VARCHAR(1000), `code_externe`, `created_at`, `updated_at` ; index (`marque_id`), (`firma_id`).
  - `wsm_ai_medias` : `id`, `marque_id`, `firma_id` (auteur ; 0 = équipe Trooper), `magasin_id` DEFAULT 0, `portee` VARCHAR(10), `type` VARCHAR(10), `role` VARCHAR(20) DEFAULT '', `fichier` VARCHAR(80), `mime` VARCHAR(60), `octets` INT, `largeur` INT, `hauteur` INT, `titre` VARCHAR(200), `alt` VARCHAR(300), `mots_cles` VARCHAR(500), `occasion` VARCHAR(100), `produit` VARCHAR(200), `langue` VARCHAR(5), `publie_le` DATE NULL, `expire_le` DATE NULL, `credit` VARCHAR(200), `droits` VARCHAR(300), `membre_id`, `created_at`, `updated_at` ; index (`marque_id`, `portee`), (`firma_id`).
  - `wsm_ai_chartes` : `marque_id` PRIMARY KEY, `ton` VARCHAR(1000), `mots_eviter` VARCHAR(1000), `hashtags` VARCHAR(500), `exemples` TEXT, `couleurs_json` TEXT, `typos_json` TEXT, `updated_at`, `updated_by` VARCHAR(200).
  - `wsm_ai_invitations` : `id`, `marque_id`, `email`, `firma_nom` VARCHAR(200), `magasins` VARCHAR(500) DEFAULT '', `hash` CHAR(64) UNIQUE, `par` VARCHAR(200), `expires_at`, `used_at` NULL, `firma_id` INT DEFAULT 0 (le client rattaché), `created_at`.
  - `wsm_ai_firmy.marque_id` INT UNSIGNED NOT NULL DEFAULT 0.
- Produces (fonctions, `agenci_marques.php`) :
  - `wsm_ai_marques_pret(PDO $pdo): void` : `wsm_ensure_columns($pdo, 'wsm_ai_firmy', ['marque_id' => [...]])`, puis `wsm_ai_marques_migrer()` si un client a `marque_id = 0`.
  - `wsm_ai_marque_creer(PDO $pdo, string $nom, int $proprietaireFirmaId, string $origine): int`
  - `wsm_ai_marque(PDO $pdo, int $id): ?array`
  - `wsm_ai_marque_de(PDO $pdo, array $firma): ?array`
  - `wsm_ai_marque_proprietaire(array $marque, array $firma): bool`
  - `wsm_ai_marque_clients(PDO $pdo, int $marqueId): array` (clients dont `donnees <> 'supprimees'`)
  - `wsm_ai_marque_provisoire(PDO $pdo, array $marque): bool` : `origine = 'client'`, un propriétaire, et aucun autre client rattaché.
  - `wsm_ai_marques_migrer(PDO $pdo): int` : pour chaque client sans marque, une marque à son nom (`origine` `client`, propriétaire = lui) et une charte dont `ton` = `wsm_ai_firmy.ton` ; renvoie le nombre migré.
- Modifies : `wsm_ai_firma_creer(PDO $pdo, string $nom, string $email, string $etat, string $nomPersonne = '', string $langue = 'fr', int $marqueId = 0): int` : sans `$marqueId`, crée la marque du client (comme la migration).

- [ ] **Step 1 : écrire les tests qui échouent** dans `tests/e2e_marques.php` (même en-tête que `tests/e2e_agenci.php` : base SQLite temporaire, `WSM_DATA_DIR`, `WSM_MEDIA_DIR`, transport mail simulé, import du catalogue Trooper ; résumé final identique « ✓ N vérifications, toutes vertes »). Section `-- 1. migration --` :

```php
// Un client « d'avant » : marque_id = 0, ton rempli.
$pdo->exec("UPDATE wsm_ai_firmy SET marque_id = 0");
$id0 = wsm_ai_firma_creer($pdo, 'Boulangerie Ancienne', 'ancienne@exemple.test', 'essai');
$pdo->prepare("UPDATE wsm_ai_firmy SET marque_id = 0, ton = ? WHERE id = ?")->execute(['vouvoiement, chaleureux', $id0]);
$n = wsm_ai_marques_migrer($pdo);
$f0 = wsm_ai_firma($pdo, $id0); $m0 = wsm_ai_marque_de($pdo, $f0);
ok('migration : une marque à son nom, dont il est propriétaire', $n >= 1 && $m0['nom'] === 'Boulangerie Ancienne' && wsm_ai_marque_proprietaire($m0, $f0));
ok('migration : le ton passe dans la charte', wsm_ai_charte($pdo, (int) $m0['id'])['ton'] === 'vouvoiement, chaleureux');
ok('migration idempotente', wsm_ai_marques_migrer($pdo) === 0);
$id1 = wsm_ai_firma_creer($pdo, 'Studio Neuf', 'neuf@exemple.test', 'en_attente');
ok('un nouveau client reçoit sa marque', ($m1 = wsm_ai_marque_de($pdo, wsm_ai_firma($pdo, $id1))) !== null && $m1['origine'] === 'client');
ok('sa marque est provisoire tant qu\'il est seul', wsm_ai_marque_provisoire($pdo, $m1));
```

(`wsm_ai_charte` est livrée en Task 4 : pour cette Task, une version minimale qui lit `ton` suffit, complétée en Task 4.)

- [ ] **Step 2 : lancer, constater l'échec**

Run: `php generique/backoffice/php-api/tests/e2e_marques.php`
Expected: erreur fatale « Call to undefined function wsm_ai_marques_migrer ».

- [ ] **Step 3 : écrire les tables dans les deux schémas, `agenci_marques.php` (fonctions ci-dessus), et brancher `wsm_ai_marques_pret()` à la fin de `wsm_ai_pret()`** ; `wsm_ai_pret()` rejoue le schéma si `wsm_ai_marques` manque. `agenci.php` fait `require_once __DIR__ . '/agenci_marques.php'` (et `agenci_medias.php` en Task 3).

- [ ] **Step 4 : relancer**

Run: `php generique/backoffice/php-api/tests/e2e_marques.php && php generique/backoffice/php-api/tests/e2e_agenci.php`
Expected: section 1 verte ; `e2e_agenci` reste à 123 vérifications vertes.

- [ ] **Step 5 : commit** « Trooper : marques, magasins, médias, chartes et invitations en base, migration des clients ».

---

### Task 2 : les magasins et leurs droits

**Files:**
- Modify: `generique/backoffice/php-api/agenci_marques.php`
- Test: `generique/backoffice/php-api/tests/e2e_marques.php` (section 2)

**Interfaces:**
- Consumes : Task 1.
- Produces :
  - `wsm_ai_magasins(PDO $pdo, array $firma): array` : ceux qu'il exploite ; s'il possède la marque, tous ceux de la marque. Chaque ligne a `exploitant_nom`.
  - `wsm_ai_magasin(PDO $pdo, array $firma, int $id): ?array` (visible seulement).
  - `wsm_ai_magasin_enregistrer(PDO $pdo, array $firma, array $membre, array $in, int $id = 0): array` → `[bool $ok, string $msg, int $id]`. Champs `nom` (requis, 2 à 200), `adresse`, `code_postal`, `ville`, `pays`, `horaires`, `firma_id` (exploitant). Règles : admin requis ; propriétaire de la marque : crée et modifie tous les magasins, choisit l'exploitant parmi `wsm_ai_marque_clients()` ou 0 ; client sur une marque **sans** propriétaire : crée les siens (exploitant = lui) ; franchisé d'une marque possédée : ne crée rien, modifie le seul détail (adresse, horaires) de ceux qu'il exploite, jamais l'exploitant.
  - `wsm_ai_magasin_supprimer(PDO $pdo, array $firma, array $membre, int $id): array` → `[bool, string]` : propriétaire de la marque, ou exploitant sur marque sans propriétaire ; refusé si des médias de portée magasin y sont rattachés (message qui le dit).
  - `wsm_ai_magasin_console(PDO $pdo, int $marqueId, array $in, int $id, string $kto): array` → `[bool, string, int]` (mêmes champs, sans contrôle de rôle client, journalisé).

- [ ] **Step 1 : tests** (section `-- 2. magasins --`). Mise en place partagée avec les sections suivantes : une marque « L'Atelier test » possédée par le client `$franchiseur`, deux franchisés `$fA` et `$fB` rattachés par `UPDATE wsm_ai_firmy SET marque_id = ?` (le vrai rattachement est testé en Task 5), un indépendant `$ind`. Assertions :

```php
[$ok, , $lille] = wsm_ai_magasin_enregistrer($pdo, $franchiseur, $mFr, ['nom' => 'Lille', 'firma_id' => $fA['id']]);
ok('le franchiseur crée un magasin et le confie à A', $ok && wsm_ai_magasin($pdo, $fA, $lille) !== null);
ok('B ne voit pas le magasin de A', wsm_ai_magasin($pdo, $fB, $lille) === null && wsm_ai_magasins($pdo, $fB) === []);
ok('le franchiseur voit tous les magasins de sa marque', count(wsm_ai_magasins($pdo, $franchiseur)) === 1);
[$ok2] = wsm_ai_magasin_enregistrer($pdo, $fA, $mA, ['nom' => 'Pirate']);
ok('un franchisé ne crée pas de magasin sur une marque possédée', !$ok2);
[$ok3] = wsm_ai_magasin_enregistrer($pdo, $fA, $mA, ['nom' => 'Lille', 'horaires' => '7h-19h', 'firma_id' => $fB['id']], $lille);
ok('A modifie les horaires de son magasin, pas son exploitant', $ok3 && (int) wsm_ai_magasin($pdo, $fA, $lille)['firma_id'] === (int) $fA['id']);
[$ok4] = wsm_ai_magasin_enregistrer($pdo, $ind, $mInd, ['nom' => 'Atelier Gand']);
ok('un indépendant crée son magasin', $ok4 && count(wsm_ai_magasins($pdo, $ind)) === 1);
ok('un collaborateur ne crée rien', !wsm_ai_magasin_enregistrer($pdo, $ind, $collabInd, ['nom' => 'X'])[0]);
```

- [ ] **Step 2 : lancer, échec attendu** (`wsm_ai_magasin_enregistrer` indéfinie).
- [ ] **Step 3 : implémenter** les fonctions ci-dessus ; chaque écriture journalisée par `wsm_ai_journal()` (`magasin_cree`, `magasin_modifie`, `magasin_supprime`).
- [ ] **Step 4 : relancer**, sections 1 et 2 vertes.
- [ ] **Step 5 : commit** « Trooper : les magasins, confiés par le franchiseur ».

---

### Task 3 : la médiathèque (stockage privé, droits, service des fichiers)

**Files:**
- Modify: `generique/backoffice/php-api/media.php` (extraire le ré-encodage)
- Create: `generique/backoffice/php-api/agenci_medias.php`
- Test: `generique/backoffice/php-api/tests/e2e_marques.php` (section 3)

**Interfaces:**
- Produces (`media.php`) : `wsm_media_reencoder(string $tmp, string $dir, bool $alpha = false): array` → `[?string $nomFichier, ?string $code, int $largeur, int $hauteur]`, codes `pas_image`, `format`, `gd`, `lecture`, `dossier`, `ecriture`. `wsm_media_store()` l'appelle et garde ses messages polonais actuels (aucun changement de comportement pour la console).
- Produces (`agenci_medias.php`) :
  - `const WSM_AI_MEDIA_TYPES = ['photo' => 'Photo', 'video' => 'Vidéo', 'document' => 'Document', 'logo' => 'Logo'];`
  - `const WSM_AI_LOGO_ROLES = ['logo_principal' => 'Logo principal', 'logo_clair' => 'Logo clair', 'logo_fonce' => 'Logo foncé', 'icone' => 'Icône'];`
  - `const WSM_AI_PORTEES = ['marque' => 'Toute la marque', 'client' => 'Notre entreprise', 'magasin' => 'Un magasin'];`
  - `wsm_ai_media_dir(): string` → `wsm_data_dir() . '/trooper-medias'` (créé en 0775 avec un `.htaccess` « Require all denied »).
  - `wsm_ai_media_ajouter(PDO $pdo, array $firma, array $membre, array $fichier, array $meta): array` → `[bool, string, int $id]`. `$fichier` = une entrée de `$_FILES` (les tests passent par `wsm_ai_media_ajouter_chemin`, ci-dessous). Types et limites : photo et logo = image ré-encodée par `wsm_media_reencoder` (logo avec `$alpha = true`), 8 Mo ; document = PDF seulement (les 5 premiers octets valent `%PDF-`), 20 Mo, stocké tel quel ; vidéo = MP4 seulement (octets 4 à 7 valent `ftyp`), 50 Mo, stocké tel quel. Nom de fichier tiré au sort (`bin2hex(random_bytes(12))` + extension issue du format réel). Droits : admin requis ; portée `marque` seulement si `wsm_ai_marque_proprietaire()` ; portée `magasin` seulement pour un magasin que le client exploite ; `role` seulement pour `type = logo` et portée `marque`, et un rôle déjà pris par un autre logo de la marque lui est retiré (un seul logo par rôle).
  - `wsm_ai_media_ajouter_chemin(PDO $pdo, array $firma, array $membre, string $chemin, string $nomOrigine, array $meta): array` : même chose à partir d'un fichier local (tests, console, import futur) ; `wsm_ai_media_ajouter` vérifie `is_uploaded_file()` puis l'appelle.
  - `wsm_ai_media_console_ajouter(PDO $pdo, int $marqueId, string $chemin, string $nomOrigine, array $meta, string $kto): array` : portée `marque`, `firma_id = 0`, permis seulement si la marque n'a pas de propriétaire.
  - `wsm_ai_media(PDO $pdo, int $id): ?array` : la ligne brute, sans contrôle d'accès (usage interne et tests ; jamais appelée par une page avec un identifiant venu du navigateur).
  - `wsm_ai_media_visible(PDO $pdo, array $firma, array $media): bool` : même marque ET (portée `marque`, OU `firma_id` = ce client, OU portée `magasin` et ce client possède la marque).
  - `wsm_ai_media_modifiable(PDO $pdo, array $firma, array $media): bool` : portée `marque` → propriétaire de la marque ; sinon `firma_id` = ce client.
  - `wsm_ai_medias(PDO $pdo, array $firma, array $filtres = []): array` : les visibles, filtres `portee`, `type`, `magasin_id`, `q` (titre, alt, mots-clés, produit, occasion) ; chaque ligne a `modifiable` (bool).
  - `wsm_ai_media_modifier(PDO $pdo, array $firma, array $membre, int $id, array $meta): array` → `[bool, string]` (métadonnées seulement).
  - `wsm_ai_media_supprimer(PDO $pdo, array $firma, array $membre, int $id): array` → `[bool, string]` : supprime la ligne ET le fichier.
  - `wsm_ai_media_fichier(PDO $pdo, array $firma, int $id): ?array` → `['chemin' => string, 'mime' => string, 'nom' => string, 'inline' => bool]` ou `null` si invisible ou absent ; `inline` vrai pour image et vidéo, faux pour un document.
  - `wsm_ai_media_logo(PDO $pdo, int $marqueId, string $role): ?array`.

- [ ] **Step 1 : tests** (section `-- 3. médiathèque --`), fichiers fabriqués dans le dossier temporaire avec GD :

```php
$png = "$tmp/logo.png"; $im = imagecreatetruecolor(40, 20); imagesavealpha($im, true);
imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127)); imagepng($im, $png);
[$ok, , $idLogo] = wsm_ai_media_ajouter_chemin($pdo, $franchiseur, $mFr, $png, 'logo.png', ['type' => 'logo', 'portee' => 'marque', 'role' => 'logo_principal', 'titre' => 'Logo']);
$fic = wsm_ai_media_fichier($pdo, $fA, $idLogo);
ok('le franchiseur dépose le logo de la marque, A le voit', $ok && $fic !== null);
$re = imagecreatefromstring((string) file_get_contents($fic['chemin']));
ok('la transparence du logo survit', (imagecolorat($re, 0, 0) >> 24 & 0x7F) === 127);
ok('le fichier est hors du dossier public', str_starts_with($fic['chemin'], wsm_ai_media_dir()) && !str_starts_with($fic['chemin'], wsm_media_dir()));
file_put_contents("$tmp/faux.jpg", '<?php echo 1;');
ok('un faux JPEG est refusé', !wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, "$tmp/faux.jpg", 'faux.jpg', ['type' => 'photo', 'portee' => 'client'])[0]);
file_put_contents("$tmp/faux.pdf", 'pas un pdf');
ok('un faux PDF est refusé', !wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, "$tmp/faux.pdf", 'faux.pdf', ['type' => 'document', 'portee' => 'client'])[0]);
[, , $idA] = wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, $photo, 'vitrine.jpg', ['type' => 'photo', 'portee' => 'magasin', 'magasin_id' => $lille, 'titre' => 'Vitrine de Lille']);
ok('B ne voit pas la photo du magasin de A (identifiant deviné)', wsm_ai_media_fichier($pdo, $fB, $idA) === null);
ok('le franchiseur la voit, sans pouvoir la modifier', wsm_ai_media_fichier($pdo, $franchiseur, $idA) !== null && !wsm_ai_media_modifier($pdo, $franchiseur, $mFr, $idA, ['titre' => 'X'])[0]);
ok('A ne dépose rien au niveau de la marque', !wsm_ai_media_ajouter_chemin($pdo, $fA, $mA, $photo, 'x.jpg', ['type' => 'photo', 'portee' => 'marque'])[0]);
ok('A ne modifie pas le logo de la marque', !wsm_ai_media_supprimer($pdo, $fA, $mA, $idLogo)[0]);
[, , $idLogo2] = wsm_ai_media_ajouter_chemin($pdo, $franchiseur, $mFr, $png, 'logo2.png', ['type' => 'logo', 'portee' => 'marque', 'role' => 'logo_principal']);
ok('un seul logo principal par marque', (int) wsm_ai_media_logo($pdo, $marqueId, 'logo_principal')['id'] === $idLogo2 && wsm_ai_media($pdo, $idLogo)['role'] === '');
[$okS] = wsm_ai_media_supprimer($pdo, $fA, $mA, $idA);
ok('supprimer efface aussi le fichier', $okS && !is_file($cheminA));
```

- [ ] **Step 2 : lancer, échec attendu.**
- [ ] **Step 3 : extraire `wsm_media_reencoder()` de `wsm_media_store()`, puis écrire `agenci_medias.php`** (fonctions ci-dessus ; journal `media_ajoute`, `media_modifie`, `media_supprime`).
- [ ] **Step 4 : relancer** `e2e_marques.php`, puis les tests qui touchent `media.php` : `php generique/backoffice/php-api/tests/e2e_media.php && php generique/backoffice/php-api/tests/e2e_brand.php && php generique/backoffice/php-api/tests/e2e_galeria.php` ; ils doivent donner le même résultat que sur `main` (relever leur état sur `main` avant de commencer).
- [ ] **Step 5 : commit** « Trooper : la médiathèque privée, par marque, client et magasin ».

---

### Task 4 : la charte graphique, et l'agent qui la reçoit

**Files:**
- Modify: `generique/backoffice/php-api/agenci_marques.php`
- Modify: `generique/backoffice/php-api/agenci.php` (`wsm_ai_prompt_systeme`, son appel dans `wsm_ai_tache_executer`)
- Test: `generique/backoffice/php-api/tests/e2e_marques.php` (section 4)

**Interfaces:**
- Produces :
  - `wsm_ai_charte(PDO $pdo, int $marqueId): array` → clés `ton`, `mots_eviter`, `hashtags`, `exemples` (string), `couleurs` (liste de `['nom','hex','usage']`), `typos` (liste de `['nom','usage','source']`), `updated_at` ; valeurs vides si aucune ligne.
  - `wsm_ai_charte_normaliser(array $in): array` → `[?array $charte, string $erreur]`. Couleurs : au plus 12 ; `hex` accepté en `#RGB` ou `#RRGGBB`, rendu en `#RRGGBB` majuscules ; tout autre format refusé (erreur qui cite la valeur). Typos : au plus 6 ; `source` vide ou une adresse `https://`. Textes coupés aux longueurs des colonnes.
  - `wsm_ai_charte_enregistrer(PDO $pdo, array $firma, array $membre, array $in): array` → `[bool, string]` : admin ET propriétaire de la marque.
  - `wsm_ai_charte_console(PDO $pdo, int $marqueId, array $in, string $kto): array` → `[bool, string]` : seulement si la marque n'a pas de propriétaire.
  - `wsm_ai_charte_prompt(array $marque, array $charte): string` : un bloc `## La marque` (nom, ton, mots à éviter, hashtags, couleurs « nom #HEX (usage) », typographies) ; chaîne vide si tout est vide.
- Modifies : `wsm_ai_prompt_systeme(array $firma, array $poste, array $fn, bool $test, bool $apis = false, string $marque = ''): string` ajoute `$marque` (le bloc ci-dessus) après la section « L'entreprise cliente » ; la ligne « Ton et marque » de `firma.ton` n'est plus écrite quand la charte a un ton.

- [ ] **Step 1 : tests** (section `-- 4. charte --`) :

```php
[$okC] = wsm_ai_charte_enregistrer($pdo, $franchiseur, $mFr, ['ton' => 'tutoiement, joyeux', 'couleurs' => [['nom' => 'Marine', 'hex' => '#1b1f4b', 'usage' => 'texte'], ['nom' => 'Jaune', 'hex' => '#fc3', 'usage' => 'bouton']], 'hashtags' => '#atelier']);
$c = wsm_ai_charte($pdo, $marqueId);
ok('le franchiseur enregistre la charte, couleurs normalisées', $okC && $c['couleurs'][0]['hex'] === '#1B1F4B' && $c['couleurs'][1]['hex'] === '#FFCC33');
ok('une couleur « red » est refusée', !wsm_ai_charte_enregistrer($pdo, $franchiseur, $mFr, ['couleurs' => [['nom' => 'R', 'hex' => 'red']]])[0]);
ok('un franchisé ne modifie pas la charte', !wsm_ai_charte_enregistrer($pdo, $fA, $mA, ['ton' => 'pirate'])[0]);
ok('une typo avec une source http:// est refusée', !wsm_ai_charte_enregistrer($pdo, $franchiseur, $mFr, ['typos' => [['nom' => 'X', 'source' => 'http://x.test']]])[0]);
$bloc = wsm_ai_charte_prompt(wsm_ai_marque($pdo, $marqueId), $c);
ok('le bloc de l\'agent porte le ton et les couleurs', str_contains($bloc, 'tutoiement, joyeux') && str_contains($bloc, '#1B1F4B'));
// L'agent de A reçoit la charte de la marque : une tâche de démonstration de A, puis lecture du system prompt via le transport simulé.
ok('l\'agent du franchisé reçoit la charte de sa marque', str_contains($systemeCapture, 'tutoiement, joyeux'));
```

(`$systemeCapture` : poser `wsm_ai_transport()` sur une fonction qui garde `$body['system'][0]['text']` et répond comme le simulateur de `e2e_agenci.php`, avec une clé Claude factice dans `wsm_config_overlay`.)

- [ ] **Step 2 : lancer, échec attendu.**
- [ ] **Step 3 : implémenter** ; dans `wsm_ai_tache_executer`, calculer `wsm_ai_charte_prompt(wsm_ai_marque_de(...), wsm_ai_charte(...))` et le passer en 6ᵉ argument.
- [ ] **Step 4 : relancer** `e2e_marques.php` et `e2e_agenci.php` (123 vertes).
- [ ] **Step 5 : commit** « Trooper : la charte de la marque, donnée à chaque agent ».

---

### Task 5 : inviter, rattacher, détacher

**Files:**
- Modify: `generique/backoffice/php-api/agenci_marques.php`
- Modify: `generique/backoffice/php-api/agenci.php` (`wsm_ai_essai_inscrire`)
- Test: `generique/backoffice/php-api/tests/e2e_marques.php` (section 5)

**Interfaces:**
- Produces :
  - `wsm_ai_invitation_creer(PDO $pdo, array $firma, array $membre, string $email, string $nomEntreprise, array $magasinIds): array` → `[bool, string, ?string $lien]` : propriétaire de l'espace ET de la marque ; jeton 48 hexadécimaux, haché en base, **valable 7 jours**, au plus 20 invitations par marque et par jour ; e-mail dans la langue du client invitant, lien `wsm_ai_url('rejoindre', ['i' => $jeton])` ; `$lien` renvoyé seulement si l'e-mail n'a pas pu partir (comme l'essai). Les magasins cités doivent appartenir à la marque.
  - `wsm_ai_invitation_lire(PDO $pdo, string $jeton): ?array` : **ne consomme rien** ; `null` si format, hachage inconnu, expiré ou déjà utilisé ; sinon la ligne + `marque_nom`.
  - `wsm_ai_invitation_espaces(PDO $pdo, array $invitation): array` : les clients dont l'adresse invitée est propriétaire ET dont la marque est provisoire (`wsm_ai_marque_provisoire`).
  - `wsm_ai_rattacher(PDO $pdo, string $jeton, int $firmaId): array` → `[bool, string]` : relit l'invitation, vérifie que `$firmaId` est dans `wsm_ai_invitation_espaces()`, consomme le jeton (UPDATE conditionnel `used_at IS NULL`), puis : les médias de portée `marque` de la marque provisoire passent en portée `client`, le ton de sa charte provisoire est recopié dans `wsm_ai_firmy.ton` (niveau client : rien n'est perdu) puis la charte provisoire est supprimée, les magasins de la marque provisoire passent sous la nouvelle marque, les magasins cités dans l'invitation reçoivent ce client comme exploitant, la marque provisoire est supprimée, `firma.marque_id` change. Journal des deux côtés (`marque_rattachee`).
  - `wsm_ai_rattacher_console(PDO $pdo, int $firmaId, int $marqueId, string $kto): array` → `[bool, string]` : même déplacement, sans jeton.
  - `wsm_ai_detacher(PDO $pdo, int $firmaId, string $acteur): array` → `[bool, string]` : refusé pour le propriétaire de la marque ; crée une marque provisoire au nom du client, y déplace les magasins qu'il exploite, `firma.marque_id` change ; ses médias de portée client et magasin restent à lui. Appelé par le propriétaire de la marque (retirer un franchisé), par le propriétaire de l'espace franchisé (quitter), ou par la console.
- Modifies : `wsm_ai_essai_inscrire()` lit `$in['invitation']` : si présent et valide (`wsm_ai_invitation_lire`), l'e-mail doit être celui de l'invitation, le client est créé avec `$marqueId` = la marque invitante (via `wsm_ai_firma_creer(..., $marqueId)`), les magasins cités lui sont confiés, l'invitation est consommée ; la règle « un espace par adresse propriétaire » devient « un espace par adresse propriétaire **et par marque** » (sans invitation : la vérification actuelle ne regarde que les clients sur une marque provisoire).

- [ ] **Step 1 : tests** (section `-- 5. invitations --`) :

```php
[$okI, , ] = wsm_ai_invitation_creer($pdo, $franchiseur, $mFr, 'dupont@exemple.test', 'Dupont SARL', [$lille]);
$j = $lien('dupont@exemple.test', 'rejoindre');           // le jeton de l'e-mail
ok('le franchiseur invite un franchisé', $okI && strlen($j) === 48);
ok('A (franchisé) ne peut pas inviter', !wsm_ai_invitation_creer($pdo, $fA, $mA, 'x@exemple.test', 'X', [])[0]);
wsm_ai_invitation_lire($pdo, $j); wsm_ai_invitation_lire($pdo, $j);
ok('lire l\'invitation (scanner d\'e-mails) ne la consomme pas', wsm_ai_invitation_lire($pdo, $j) !== null);
// Dupont a déjà un essai indépendant, avec une photo au niveau de sa marque provisoire.
$fD = /* essai Dupont créé plus haut */; [, , $idPhotoD] = wsm_ai_media_ajouter_chemin($pdo, $fD, $mD, $photo, 'p.jpg', ['type' => 'photo', 'portee' => 'marque']);
ok('son espace provisoire est proposé', array_column(wsm_ai_invitation_espaces($pdo, wsm_ai_invitation_lire($pdo, $j)), 'id') === [(int) $fD['id']]);
[$okR] = wsm_ai_rattacher($pdo, $j, (int) $fD['id']);
$fD = wsm_ai_firma($pdo, (int) $fD['id']);
ok('rattaché à la marque, magasin de Lille confié', $okR && (int) $fD['marque_id'] === $marqueId && (int) wsm_ai_magasin($pdo, $fD, $lille)['firma_id'] === (int) $fD['id']);
ok('sa photo devient de portée client, rien n\'est perdu', wsm_ai_media($pdo, $idPhotoD)['portee'] === 'client');
ok('l\'invitation ne sert qu\'une fois', !wsm_ai_rattacher($pdo, $j, (int) $fD['id'])[0]);
ok('un client qui n\'est pas à l\'adresse invitée ne peut pas se rattacher', !wsm_ai_rattacher($pdo, $j2, (int) $fB['id'])[0]);
// Même adresse, deuxième marque : un deuxième client, deux entrées dans « choisir ».
[$okE] = wsm_ai_essai_inscrire($pdo, ['email' => 'dupont@exemple.test', 'entreprise' => 'Dupont Marque Y', 'agents' => ['commercial'], 'accepte' => 1, 'invitation' => $jY], '1.2.3.4');
ok('la même adresse, invitée par une 2ᵉ marque, a un 2ᵉ client', $okE && count(wsm_ai_firmy_de($pdo, 'dupont@exemple.test')) === 2);
ok('aucun média ne passe d\'une marque à l\'autre', /* le client Y ne voit pas la photo de Dupont sur la marque 1 */ true === (wsm_ai_media_fichier($pdo, $fDY, $idPhotoD) === null));
ok('expirée après 7 jours', /* invitation dont expires_at est forcé dans le passé */ wsm_ai_invitation_lire($pdo, $jVieux) === null);
[$okQ] = wsm_ai_detacher($pdo, (int) $fD['id'], 'dupont@exemple.test');
$fD = wsm_ai_firma($pdo, (int) $fD['id']);
ok('quitter la marque : une marque provisoire, ses magasins le suivent, la charte de la marque n\'est plus visible', $okQ && (int) $fD['marque_id'] !== $marqueId
   && wsm_ai_magasin($pdo, $fD, $lille) !== null && wsm_ai_media_fichier($pdo, $fD, $idLogo) === null);
ok('le propriétaire de la marque ne peut pas la quitter', !wsm_ai_detacher($pdo, (int) $franchiseur['id'], 'fr@exemple.test')[0]);
```

(`$lien` : étendre l'aide de `e2e_agenci.php` pour lire le paramètre `i=` d'un lien `p=rejoindre`.)

- [ ] **Step 2 : lancer, échec attendu.**
- [ ] **Step 3 : implémenter** les fonctions et la modification de `wsm_ai_essai_inscrire`, chaque déplacement dans une transaction.
- [ ] **Step 4 : relancer** `e2e_marques.php` et `e2e_agenci.php` (la section « essai » de ce dernier doit rester verte : sans invitation, un 2ᵉ essai à la même adresse renvoie toujours un lien de connexion).
- [ ] **Step 5 : commit** « Trooper : inviter un franchisé, le rattacher à la marque, le détacher ».

---

### Task 6 : export et purge

**Files:**
- Modify: `generique/backoffice/php-api/agenci.php` (`wsm_ai_export`, `wsm_ai_purger`)
- Modify: `generique/backoffice/php-api/agenci_marques.php`
- Test: `generique/backoffice/php-api/tests/e2e_marques.php` (section 6)

**Interfaces:**
- Produces :
  - `wsm_ai_marques_export(PDO $pdo, array $firma): array` → clés `marque` (`nom`, `proprietaire` bool), `magasins` (ceux qu'il exploite), `medias` (métadonnées de ses médias de portée client et magasin, avec `fichier`) ; si propriétaire, en plus `charte` et `medias_marque`.
  - `wsm_ai_marques_purger_client(PDO $pdo, int $firmaId): void` : supprime ses médias de portée client et magasin (lignes ET fichiers) ; ses magasins passent à `firma_id = 0` ; s'il possède la marque, `proprietaire_firma_id = 0` ; si plus aucun autre client n'est rattaché à la marque, supprime les médias de la marque (fichiers compris), sa charte, ses magasins, ses invitations et la marque.
- Modifies : `wsm_ai_export()` ajoute la clé `marque` (= `wsm_ai_marques_export`) ; `wsm_ai_purger()` appelle `wsm_ai_marques_purger_client()` dans sa transaction.

- [ ] **Step 1 : tests** (section `-- 6. export et purge --`) :

```php
$exA = wsm_ai_export($pdo, (int) $fA['id']);
ok('l\'export de A contient ses médias, pas ceux de la marque', isset($exA['marque']['medias']) && !isset($exA['marque']['medias_marque']) && !isset($exA['marque']['charte']));
ok('l\'export du franchiseur contient la charte', isset(wsm_ai_export($pdo, (int) $franchiseur['id'])['marque']['charte']));
wsm_ai_purger($pdo, (int) $franchiseur['id'], 'e2e', 'fin d\'essai');
$m = wsm_ai_marque($pdo, $marqueId);
ok('le franchiseur purgé : la marque reste, sans propriétaire', $m !== null && (int) $m['proprietaire_firma_id'] === 0);
ok('ses franchisés gardent le logo et la charte', wsm_ai_media_fichier($pdo, $fA, $idLogo) !== null && wsm_ai_charte($pdo, $marqueId)['ton'] === 'tutoiement, joyeux');
wsm_ai_purger($pdo, (int) $fA['id'], 'e2e', 'test'); wsm_ai_purger($pdo, (int) $fB['id'], 'e2e', 'test');
ok('le dernier client parti : la marque et ses fichiers disparaissent', wsm_ai_marque($pdo, $marqueId) === null && !is_file($cheminLogo));
```

- [ ] **Step 2 : lancer, échec attendu.**
- [ ] **Step 3 : implémenter.**
- [ ] **Step 4 : relancer** `e2e_marques.php` et `e2e_agenci.php`.
- [ ] **Step 5 : commit** « Trooper : export et purge des marques, magasins et médias ».

---

### Task 7 : les pages « Marque », « Magasins » et « Rejoindre » de l'espace client

**Files:**
- Create: `generique/trooper/pages/marque.php`, `generique/trooper/pages/magasins.php`, `generique/trooper/pages/rejoindre.php`
- Modify: `generique/trooper/index.php` (`TR_PAGES` + `marque`, `magasins`, `rejoindre`, `mediatheque`, `media` ; `TR_PUBLIQUES` + `rejoindre`)
- Modify: `generique/trooper/lib.php` (`tr_menu` : après `entreprise`, `marque` → « Marque », `mediatheque` → « Médiathèque », `magasins` → « Magasins »)
- Modify: `generique/trooper/pages/entreprise.php` (retirer le champ « Ton et éléments de marque », le remplacer par une phrase et un lien vers « Marque »)
- Modify: `generique/trooper/pages/essai.php` (paramètre `i` : champ caché `invitation`, adresse imposée, phrase « Vous rejoignez la marque %s »)
- Modify: `generique/trooper/trooper.css` (pastilles de couleur, liste du réseau)
- Modify: `generique/backoffice/php-api/agenci_lang/{pl,en,nl}.php`, `agenci_lang/cles.php` (fichiers `agenci_marques.php` et `agenci_medias.php`, constantes `WSM_AI_MEDIA_TYPES`, `WSM_AI_LOGO_ROLES`, `WSM_AI_PORTEES`)
- Test: `generique/backoffice/php-api/tests/e2e_vitrine_agents.php` (section 8 : contrôles de `trooper.css` et des pages, déjà là) et vérification dans le navigateur

**Interfaces:**
- Consumes : Tasks 1, 2, 4, 5 (fonctions ci-dessus, inchangées).

Contenu des pages (admin requis sauf `rejoindre`, via `tr_exiger($ctx, 'admin')`) :
- **Marque** : le nom de la marque ; « Vous êtes propriétaire de la marque » ou « Fournie par votre marque : %s » ; la charte (formulaire si propriétaire, lecture seule sinon) : ton, mots à éviter, hashtags, exemples, couleurs (lignes nom, code, usage, avec une pastille), typographies (nom, usage, source) ; les logos par rôle (image servie par `?p=media&id=`, choix parmi les logos de la marque). Si propriétaire et que la marque a au moins un autre client ou que l'espace le souhaite : section « Réseau » (clients rattachés, invitations en attente, formulaire « Inviter un franchisé » : entreprise, e-mail, magasins à lui confier ; bouton « Retirer de la marque » par client avec confirmation). Si franchisé et propriétaire de son espace : « Quitter la marque » en recopiant le nom de la marque. Un seul `.btn.primaire` par écran : « Enregistrer la charte » pour le propriétaire, aucun pour un franchisé.
- **Magasins** : la liste (nom, ville, exploitant, horaires) ; formulaire de création selon les droits de `wsm_ai_magasin_enregistrer` ; modification en ligne ; suppression avec confirmation.
- **Rejoindre** (publique, comme `lien`) : GET affiche la marque et l'invitant à partir de `wsm_ai_invitation_lire` sans rien consommer ; si `wsm_ai_invitation_espaces` n'est pas vide, un bouton POST « Rattacher « %s » à la marque » par espace ; toujours un lien « Créer un espace pour cette marque » vers `essai&i=…` ; invitation invalide : `tr_vide()` avec Troop inquiet et un lien vers la connexion. Après un rattachement réussi : `tr_ouvrir_session($email, $firmaId)` puis `tr_aller('marque')`.

- [ ] **Step 1 : écrire les contrôles statiques qui échouent** dans la section 8 de `tests/e2e_vitrine_agents.php` :

```php
foreach (['marque', 'magasins', 'rejoindre', 'mediatheque', 'media'] as $pg) ok("la page $pg est routée", str_contains($idx, "'$pg'") && is_file("$tr/pages/$pg.php"));
ok('rejoindre est publique, media ne l\'est pas', preg_match("/TR_PUBLIQUES = \[[^\]]*'rejoindre'/", $idx) && !preg_match("/TR_PUBLIQUES = \[[^\]]*'media'/", $idx));
ok('l\'entreprise ne porte plus le ton', !str_contains((string) file_get_contents("$tr/pages/entreprise.php"), 'name="ton"'));
foreach (['marque', 'magasins', 'rejoindre'] as $pg) ok("$pg : au plus un bouton jaune", substr_count((string) file_get_contents("$tr/pages/$pg.php"), 'primaire') <= 1);
```

- [ ] **Step 2 : lancer** `php generique/backoffice/php-api/tests/e2e_vitrine_agents.php`, échec attendu sur les nouvelles lignes.
- [ ] **Step 3 : écrire les pages, le routage, le menu, les changements d'`entreprise` et d'`essai`, le CSS.**
- [ ] **Step 4 : traduire** : `php generique/backoffice/php-api/agenci_lang/cles.php --manque pl` (puis `en`, `nl`) ; ajouter chaque clé manquante aux trois fichiers ; relancer jusqu'à « 0 manquante » pour les trois langues.
- [ ] **Step 5 : vérifier** : `e2e_vitrine_agents.php` vert ; dans le navigateur (serveur local de `generique/trooper/README.md`), en fr, pl, en et nl, en tant que franchiseur, franchisé et indépendant : pas d'erreur PHP, au plus un bouton jaune visible, aucun débordement à 390 px, aucun « — ».
- [ ] **Step 6 : commit** « Trooper : pages Marque, Magasins et Rejoindre, en quatre langues ».

---

### Task 8 : la page « Médiathèque » et le service des fichiers

**Files:**
- Create: `generique/trooper/pages/mediatheque.php`, `generique/trooper/pages/media.php`
- Modify: `generique/trooper/trooper.css` (grille de vignettes)
- Modify: `generique/backoffice/php-api/agenci_lang/{pl,en,nl}.php`
- Test: `generique/backoffice/php-api/tests/e2e_marques.php` (section 7, en HTTP sur un serveur local)

**Interfaces:**
- Consumes : Task 3.

- **Médiathèque** : formulaire d'envoi (`enctype="multipart/form-data"` : fichier, type, portée limitée à ce que le client peut écrire, magasin si portée magasin, titre, texte alternatif, mots-clés, occasion, produit, langue, dates de publication et d'expiration, crédit, droits d'usage) ; filtres (portée, type, magasin, recherche) ; grille de vignettes (`<img src="?p=media&id=N" loading="lazy">`, icône pour document et vidéo) ; chaque carte : titre, portée, magasin, badges, et, si `modifiable`, « Modifier » (mêmes champs que l'envoi, sans fichier) et « Supprimer » (confirmation).
- **media** : `$m = wsm_ai_media_fichier($pdo, $ctx['firma'], (int) $_GET['id'])` ; `null` → 404 sans corps ; sinon `Content-Type` = `mime`, `X-Content-Type-Options: nosniff`, `Content-Disposition: inline` (image, vidéo) ou `attachment; filename="…"` (document, nom assaini `[A-Za-z0-9._-]`), `Cache-Control: private, max-age=300`, `Content-Length`, puis `readfile()` et `exit`. Aucun HTML.

- [ ] **Step 1 : test HTTP** (section `-- 7. pages --` de `e2e_marques.php`, insérée **avant** la section 6, qui reste la dernière du fichier puisqu'elle purge les clients ; `$idA2` : une photo du magasin de A déposée dans cette section, `$idB` : une photo de portée client de B) : lancer `php -S 127.0.0.1:<port libre> -t generique` avec les mêmes variables d'environnement que la base de test, ouvrir une session de A par un jeton de connexion (`wsm_ai_jeton_creer` puis POST sur `?p=lien`, en gardant le cookie), puis :

```php
ok('A reçoit la photo de son magasin', $get("?p=media&id=$idA2")['code'] === 200 && str_starts_with($get("?p=media&id=$idA2")['type'], 'image/'));
ok('A reçoit 404 pour la photo de B', $get("?p=media&id=$idB")['code'] === 404 && $get("?p=media&id=$idB")['body'] === '');
ok('sans session : pas de fichier', $getSansCookie("?p=media&id=$idA2")['code'] !== 200);
ok('la médiathèque de A ne liste pas la photo de B', !str_contains($get('?p=mediatheque')['body'], 'Vitrine de B'));
```

- [ ] **Step 2 : lancer, échec attendu.**
- [ ] **Step 3 : écrire les deux pages et le CSS ; traduire (même boucle `cles.php --manque` qu'en Task 7).**
- [ ] **Step 4 : relancer** `e2e_marques.php`, `e2e_vitrine_agents.php` ; vérifier dans le navigateur en quatre langues (envoi d'une photo, d'un logo transparent, d'un PDF ; filtres ; modification ; suppression), un seul bouton jaune, rien qui déborde à 390 px.
- [ ] **Step 5 : commit** « Trooper : la page Médiathèque et les fichiers servis après contrôle ».

---

### Task 9 : l'écran « Marki i sklepy » de la console

**Files:**
- Create: `generique/backoffice/marki.php`
- Modify: `generique/backoffice/console.php` (menu « Agenci AI » : `'marki.php' => 'Marki i sklepy'`, après `firmy.php`)
- Modify: `generique/backoffice/firmy.php` (sur la fiche d'un client : sa marque, lien vers `marki.php?id=`)
- Test: `generique/backoffice/php-api/tests/e2e_marques.php` (section 8, fonctions de la console)

**Interfaces:**
- Consumes : Tasks 1 à 6.
- Produces (`agenci_marques.php`) : `wsm_ai_marques_toutes(PDO $pdo): array` (chaque ligne : `nb_clients`, `nb_magasins`, `proprietaire_nom`) ; `wsm_ai_marque_console_creer(PDO $pdo, string $nom, string $kto): array` → `[bool, string, int]` (`origine` `console`) ; `wsm_ai_marque_renommer(PDO $pdo, int $id, string $nom, string $kto): array` ; `wsm_ai_marque_proprietaire_definir(PDO $pdo, int $marqueId, int $firmaId, string $kto): array` (un client rattaché ou 0).

Écran (polonais, structure de `firmy.php` : `console_boot`, `agenci_wymagaj`, CSRF, `$isAdmin` pour écrire) : liste des marques (nom, propriétaire, clients, sklepy, pochodzenie) ; « Nowa marka » ; fiche d'une marque : renommer, choisir le propriétaire, rattacher un client (`wsm_ai_rattacher_console`), détacher (`wsm_ai_detacher`), magasins (`wsm_ai_magasin_console`), et, **seulement si la marque n'a pas de propriétaire**, la charte (`wsm_ai_charte_console`) et l'envoi de médias de la marque (`wsm_ai_media_console_ajouter`). Le contenu des médias des clients n'y est pas affiché (comme `firmy.php` n'affiche pas les documents).

- [ ] **Step 1 : tests** (section `-- 8. console --`, elle aussi avant la section 6 ; `$fC` : un client indépendant créé dans cette section) :

```php
[$okM, , $idM] = wsm_ai_marque_console_creer($pdo, 'Réseau Console', 'admin@console');
ok('la console crée une marque sans propriétaire', $okM && (int) wsm_ai_marque($pdo, $idM)['proprietaire_firma_id'] === 0);
ok('la console tient sa charte tant qu\'elle n\'a pas de propriétaire', wsm_ai_charte_console($pdo, $idM, ['ton' => 'sobre'], 'admin@console')[0]);
wsm_ai_rattacher_console($pdo, (int) $fC['id'], $idM, 'admin@console');
wsm_ai_marque_proprietaire_definir($pdo, $idM, (int) $fC['id'], 'admin@console');
ok('une fois possédée, la console ne modifie plus la charte', !wsm_ai_charte_console($pdo, $idM, ['ton' => 'autre'], 'admin@console')[0]);
ok('le propriétaire doit être un client rattaché', !wsm_ai_marque_proprietaire_definir($pdo, $idM, (int) $fB['id'], 'admin@console')[0]);
```

- [ ] **Step 2 : lancer, échec attendu.**
- [ ] **Step 3 : implémenter les fonctions, puis `marki.php`, le menu et le lien depuis `firmy.php`.**
- [ ] **Step 4 : relancer** `e2e_marques.php` ; ouvrir `marki.php` dans le navigateur (console locale), créer une marque, un magasin, rattacher un client : pas d'erreur PHP.
- [ ] **Step 5 : commit** « Console : l'écran Marki i sklepy ».

---

### Task 10 : documentation, vérification complète, PR

**Files:**
- Modify: `generique/trooper/README.md` (tableau des pages, règles : fichiers privés, droits par portée)
- Modify: `webshops/trooper-agents/README.md` (marques, magasins, franchisés, invitations)
- Modify: `generique/backoffice/php-api/agenci_lang/README.md` (les deux nouveaux fichiers scannés)

- [ ] **Step 1 : écrire la documentation** (aucun « — »).
- [ ] **Step 2 : tout relancer**

Run :
```bash
cd generique/backoffice/php-api && for t in e2e_marques e2e_agenci e2e_vitrine_agents e2e_wyglad e2e_media e2e_brand e2e_galeria; do php tests/$t.php | tail -1; done && php ../../../tools/build-ds.php ../../shop/ds --check
```
Expected : chaque test vert (ou, pour `e2e_media`, `e2e_brand`, `e2e_galeria`, le même résultat que sur `main`), `build-ds --check` OK.

- [ ] **Step 3 : captures** en fr, pl, en, nl (ordinateur et téléphone) des pages Marque, Médiathèque, Magasins, Rejoindre, pour le franchiseur et un franchisé ; vérifier un seul bouton jaune, aucun débordement, aucun « — ».
- [ ] **Step 4 : commit, push, PR** vers `main` (titre « Trooper : le socle des marques, magasins, médiathèque et charte »), corps en français avec « Ce que ça change », « Détails », « Vérifications ». **Fusion et déploiement seulement après l'accord du PDG.**
