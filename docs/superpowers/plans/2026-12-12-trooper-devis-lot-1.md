# Les devis clients dans l'espace Trooper, lot 1 : les données, le calcul, l'atelier et le PDF

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Un client de l'espace Trooper prépare un devis en 4 étapes (le client, les lignes et les prix, les conditions, la validation), chiffré avec ses tarifs et ses règles de remise, et l'imprime en PDF A4 dans sa charte.

**Architecture:**
- Le calcul (prix d'une ligne, TVA par taux, remise, livraison, totaux par livraison et par mois, contrôles) vit dans des fonctions pures, testées sans base, comme `agenci_catalogues_regles.php`.
- Le stockage (clients, règles, devis, numérotation) vit dans un fichier de la bibliothèque de l'espace, et filtre tout par `firma_id`.
- Les écrans sont des pages PHP de `generique/trooper/pages/`, dans l'onglet « Devis » de l'assistant commercial. Le document reprend la charte du client par `tr_cat_variables` (`catalogue_rendu.php:47`). L'impression est une page sans `tr_head` qui appelle `window.print()`, comme `catalogue-imprimer.php`.

**Tech Stack:** PHP 8 (`declare(strict_types=1)`), MySQL et SQLite (schémas jumeaux), HTML et CSS (`@page`, unités `cqw`), tests PHP autonomes (`generique/backoffice/php-api/tests/`), Playwright pour les captures.

**Spec:**
- La maquette validée par le PDG le 12/12/2026 : `docs/trooper-assistant-commercial/LISEZMOI.md`, section « Les devis », et les écrans `devis*` de `maquette.js` (captures `devis*-bureau.png`, `devis*-iphone13.png`).
- Les 6 choix validés avec elle (même section du LISEZMOI).

## Les lots (un plan par lot ; celui-ci est le lot 1)

1. **Lot 1, ce plan.** Le tarif professionnel et la TVA des produits, les mentions de l'entreprise, les clients, les règles des devis, le calcul et les contrôles, la numérotation, l'atelier en 4 étapes sans Troop, le PDF A4 dans la charte, la liste. Écrans : `devis`, `devis-1-demande` (sans l'e-mail lu), `devis-2-lignes` (sans les questions), `devis-3-conditions` (sans l'e-mail), `devis-4-validation`, `devis-document`, `devis-regles`.
2. **Lot 2.** L'envoi par Validations (un e-mail avec le lien), la page d'acceptation en ligne (`devis-client`, un jeton, sans compte), le suivi d'ouverture, l'histoire et l'expiration (`devis-suivi` sans Troop), le QR du document.
3. **Lot 3.** Troop : partir d'un e-mail ou d'une demande, relever, poser ses questions, rédiger l'introduction et l'e-mail dans le ton de la charte, proposer les relances et la suite d'un accord.
4. **Lot 4.** Les franchisés : plafond de remise et mentions fixés par la marque, numérotation de la boutique (`D-WAV-…`).

## Global Constraints

- Aucun tiret cadratin (U+2014) dans un texte affiché, un dictionnaire ou un littéral de code hors commentaire. `tests/e2e_vitrine_agents.php:110` le vérifie : chaque nouveau fichier entre dans sa liste.
- Tout texte affiché passe par `t()`, `th()` ou `tn()` (pages) ou `wsm_ai_t()` (bibliothèque). Les traductions vont dans `agenci_lang/pl.php`, `en.php` et `nl.php`. Chaque nouveau fichier entre dans la liste de `agenci_lang/cles.php:23`.
- Chaque table nouvelle existe dans les deux schémas (`generique/backoffice/php-api/schema/webshop_mrszoko.mysql.sql` et `.sqlite.sql`), avec le préfixe `wsm_ai_`. Une base existante la reçoit par une fonction `…_pret($pdo)` appelée dans `wsm_ai_pret` (`agenci.php:190`). Les colonnes ajoutées passent par `wsm_ensure_columns`.
- Toute lecture et toute écriture filtrent par `firma_id`. Une page d'un autre client répond 404 sans corps.
- Les montants sont des entiers en centimes. La TVA est un entier en points de base : 600 = 6 %, 550 = 5,5 %, 2100 = 21 %. Arrondi au centime, la moitié vers le haut, par taux.
- Aucun prix inventé. Un prix vient de la liste de produits du client ou d'une ligne libre saisie. Au tarif professionnel, un produit sans prix professionnel n'est **jamais** chiffré au prix public : il reste non chiffré.
- Droits : ceux des catalogues, `wsm_ai_cat_peut($pdo, $firma, $membre, 'utiliser' | 'valider')` (`agenci_catalogues.php:179`). Les règles s'écrivent par un administrateur (`tr_admin($ctx)`).
- Style de l'espace client : `trooper.css`, jetons `--t-*`, `.carte`, `.colonnes`, `.pile`, `.seg`. Coins arrondis, jamais en pilule. Un seul `.btn.primaire` (jaune) par écran.
- Numéro : `<préfixe>-<AAAA>-<NNNN>`, `D` par défaut (« D-2026-0042 »).
- États : `brouillon`, `pret`, `envoye`, `accepte`, `refuse`, affichés « Brouillon », « Prêt », « Envoyé », « Accepté », « Refusé ». « Expiré » se calcule à l'affichage, il ne s'écrit pas.
- Libellés de la maquette, repris tels quels : les étapes « La demande », « Les lignes et les prix », « Conditions et message », « Validation et envoi » ; « Par livraison, HT », « TVA 6 % », « Par livraison, TTC », « Par mois (13 livraisons), HT », « Dès le 3e mois, fidélité −3 % » ; « Bon pour accord ».

## Review Focus

1. **Le tarif change après la création du devis, ou un produit est retiré de la liste.** Le devis garde ses prix (prix fermes). Un contrôle « question » nomme les lignes dont le tarif actuel diffère, et un produit retiré reste sur sa ligne, sans erreur.
2. **Un produit sans prix professionnel, pour un client au tarif professionnel.** La ligne est « non chiffrée », le contrôle est une alerte et le devis ne passe pas « Prêt ». Jamais de repli silencieux sur le prix public.
3. **Plusieurs taux de TVA avec une remise.** La remise se répartit sur les taux au prorata, la TVA se calcule par taux après remise, et TTC = HT + TVA au centime. Les totaux du mois valent ceux d'une livraison multipliés par le nombre de livraisons.
4. **Deux devis créés en même temps, ou dans deux entreprises.** Les numéros se suivent par entreprise et par année, sans doublon ni réemploi.
5. **Des saisies hors bornes** : quantité 0, négative ou au-delà de 100 000, remise au-delà du plafond avec accord, plus de 31 livraisons par mois, un devis d'une autre entreprise. Chaque cas est refusé avec un message, jamais une erreur 500.

---

### Task 1: Le tarif professionnel, la TVA des produits et les mentions de l'entreprise

**Files:**
- Modify:
  - `generique/backoffice/php-api/agenci_produits.php` : colonnes `prix_pro_cents INTEGER NULL` et `tva_bp INTEGER NULL` (pour une base existante, dans `wsm_ai_produits_pret`, par `wsm_ensure_columns`). Ajouter `'prix_pro' => 'prix_pro_cents'` et `'tva' => 'tva_bp'` à `WSM_AI_PRODUITS_COLONNES`. `wsm_ai_produit_ligne` rend `prix_pro_cents: ?int` et `tva_bp: ?int`.
  - `generique/backoffice/php-api/agenci.php` : colonnes de `wsm_ai_firmy` (dans `wsm_ai_pret`, par `wsm_ensure_columns`, `TEXT NOT NULL DEFAULT ''`) : `leg_raison`, `leg_adresse`, `leg_cp`, `leg_ville`, `leg_pays`, `leg_tva`, `leg_iban`, `leg_tel`.
  - Les deux schémas, pour une base neuve.
  - `generique/trooper/pages/entreprise.php` : une carte « Mentions des devis » (raison sociale, adresse, code postal, ville, pays, numéro de TVA, IBAN, téléphone), écrite par un administrateur.
  - `generique/trooper/pages/produits.php` : colonnes « Prix pro » et « TVA » dans la liste ; l'aide du CSV nomme `prix_pro` et `tva`.
- Test: `generique/backoffice/php-api/tests/e2e_devis.php` (nouveau, sur le modèle de `tests/e2e_catalogues.php:1-35`).

**Interfaces:**
- Produces :
  - `wsm_ai_produits_tva(string $v): ?int`. Lit « 6 », « 5,5 », « 21 % », « 0 » ; rend des points de base, ou null si vide ; une valeur hors de 0 à 10 000 est une erreur de ligne.
  - `wsm_ai_firma_mentions(array $firma): array{raison:string, adresse:string, cp:string, ville:string, pays:string, tva:string, iban:string, tel:string, email:string}`. `raison` vaut `nom` si `leg_raison` est vide ; `email` est l'e-mail de l'entreprise.
  - `wsm_ai_firma_mentions_ecrire(PDO $pdo, array $firma, array $membre, array $m): array`. Rend `[bool $ok, string $msg]`. Réservée aux administrateurs. Une clé absente de `$m` garde sa valeur. L'IBAN est mis en majuscules par groupes de 4 ; un IBAN dont la clé (mod 97) est fausse est refusé avec le message « L'IBAN n'est pas valide. ».

- [ ] **Step 1: Write the failing test** (section « 1. données »)

```php
$csv = "ref;nom;categorie;prix;prix_pro;tva\n"
     . "C1;Pain de campagne 1 kg;Pains;4,50;3,90;6\n"
     . "B1;Baguette tradition;Pains;1,20;1,05;6 %\n"
     . "K1;Cookie noisette;Pâtisseries;1,50;;5,5\n";
$r = wsm_ai_produits_importer_csv($pdo, $fid, $csv, 'test');
ok('import : prix pro et TVA', $r['crees'] === 3 && $r['erreurs'] === [], $r);
$pp = array_column(wsm_ai_produits($pdo, $fid), null, 'ref');
ok('prix pro en centimes', $pp['C1']['prix_pro_cents'] === 390 && $pp['B1']['prix_pro_cents'] === 105);
ok('sans prix pro : null', $pp['K1']['prix_pro_cents'] === null);
ok('TVA en points de base', $pp['B1']['tva_bp'] === 600 && $pp['K1']['tva_bp'] === 550);
$r = wsm_ai_produits_importer_csv($pdo, $fid, "ref;nom;prix;tva\nX;X;1;140\n", 'test');
ok('TVA hors bornes : erreur de ligne', $r['erreurs'][0]['ligne'] === 2);
$f = wsm_ai_firma($pdo, $fid);
[$okM] = wsm_ai_firma_mentions_ecrire($pdo, $f, $admin, ['raison' => 'Fournil Mercier SRL', 'adresse' => 'Rue de Fer 12', 'cp' => '5000', 'ville' => 'Namur',
        'pays' => 'BE', 'tva' => 'BE 0123.456.789', 'iban' => 'be71096123456769', 'tel' => '081 00 00 00']);
ok('IBAN valide enregistré', $okM && wsm_ai_firma_mentions(wsm_ai_firma($pdo, $fid))['iban'] === 'BE71 0961 2345 6769');
[$okX, $msgX] = wsm_ai_firma_mentions_ecrire($pdo, $f, $admin, ['iban' => 'BE00 0000 0000 0001']);
ok('IBAN faux refusé', !$okX && $msgX === "L'IBAN n'est pas valide.");
ok('écriture partielle : le reste ne bouge pas', wsm_ai_firma_mentions(wsm_ai_firma($pdo, $fid))['ville'] === 'Namur');
ok('un commercial n\'écrit pas les mentions', !wsm_ai_firma_mentions_ecrire($pdo, $f, $commercial, ['ville' => 'Liège'])[0]);
```

L'en-tête du test (comme `tests/e2e_catalogues.php`) crée deux entreprises, `$fid` (« boulangerie@exemple.test ») et `$fid2`, et trois membres : `$admin` (administrateur de `$fid`), `$commercial` (« commercial@exemple.test », membre de `$fid` au droit `utiliser` sur le poste commercial, sans le droit `valider`) et `$membre2` (de `$fid2`). La suite ajoute ses sections dans l'ordre des tâches et réutilise leurs variables.

- [ ] **Step 2: Run test to verify it fails**

Run: `php generique/backoffice/php-api/tests/e2e_devis.php`
Expected: FAIL, la clé `prix_pro_cents` absente, puis « Call to undefined function wsm_ai_firma_mentions_ecrire ».

- [ ] **Step 3: Implement the columns, the CSV columns, the mentions and the two screens**

- [ ] **Step 4: Run test to verify it passes**

Run: `php generique/backoffice/php-api/tests/e2e_devis.php && php generique/backoffice/php-api/tests/e2e_catalogues.php`
Expected: tout passe ; les catalogues restent à 133 ✓.

- [ ] **Step 5: Commit**

```bash
git add generique/backoffice/php-api generique/trooper/pages/entreprise.php generique/trooper/pages/produits.php
git commit -m "feat(trooper): tarif professionnel, TVA des produits et mentions des devis"
```

### Task 2: Le calcul d'un devis (fonctions pures)

**Files:**
- Create: `generique/backoffice/php-api/agenci_devis_regles.php` (sans base, sans `wsm_ai_t` : les contrôles rendent des clés de texte, traduites par l'appelant).
- Modify: `generique/backoffice/php-api/agenci.php` : `require_once` après `agenci_catalogues.php`.
- Test: `generique/backoffice/php-api/tests/devis_regles.php` (nouveau, sur le modèle de `tests/catalogues_regles.php`).

**Interfaces:**
- Produces :
  - `WSM_AI_DEVIS_QTE_MAX = 100000`, `WSM_AI_DEVIS_LIVRAISONS_MAX = 31`.
  - `wsm_ai_devis_prix_tarif(array $produit, string $tarif): ?int`. `'pro'` rend `prix_pro_cents` (null s'il manque) ; `'public'` rend `prix_cents`.
  - `wsm_ai_devis_tva(array $produit, array $regles): ?int`. Ordre : `tva_bp` du produit, puis `$regles['tva_categories'][categorie]`, puis `$regles['tva_defaut']` ; null si aucun.
  - `wsm_ai_devis_calculer(array $lignes, array $regles, array $o): array`.
    - Une ligne : `{type: 'produit'|'libre', produit_id: int, libelle: string, qte: int, prix_cents: ?int, tva_bp: ?int, option: bool}`.
    - Les options : `{recurrence: 'une_fois'|'livraison', livraisons_mois: int, livraison: bool, remise_pct: int}`.
    - Le résultat : `{lignes: list<ligne + total_cents: ?int>, produits_ht: int, livraison: ?array{frais_cents:int, offerte:bool, tva_bp:int}, remise_cents: int, ht: int, tva: array<int, int> (taux → montant), tva_total: int, ttc: int, options_ht: int, non_chiffrees: list<int> (index), mois: ?array{n:int, ht:int, tva_total:int, ttc:int}, fidelite: ?array{pct:int, des_mois:int, ht_mois:int}, plafonds: array{sans_accord:int, avec_accord:int}}`.
  - `wsm_ai_devis_controles(array $devis, array $calc, array $regles, array $ctx): list<array{niveau:'ok'|'question'|'alerte', cle:string, args:list<string>}>`. `$devis` : `{lignes, remise_pct, client: array, valide_jusqu}`. `$regles` porte en plus `accord_nom` (le nom du membre de `accord_membre_id`, posé par l'appelant). `$ctx` : `{mentions: array, tarifs_actuels: array<int, ?int> (produit_id → prix au tarif du client, null si retiré), jour: 'AAAA-MM-JJ'}`. Mentions exigées : `raison`, `adresse`, `tva`, `iban`. Client complet : `societe` ou `contact`, et `adresse`.
  - `wsm_ai_devis_regles_defauts(): array` et `wsm_ai_devis_regles_normaliser(array $in): array`. Clés : `tva_defaut: ?int`, `tva_categories: array<string, int>`, `fidelite: {pct, des_mois}`, `volume: {pct, seuil_cents}`, `immediate_max_pct: int`, `accord_membre_id: int`, `livraison: {offerte_des_cents, frais_cents, tva_bp: ?int}`, `validite_jours: int`, `paiement: string`, `prix_fermes_mois: int`, `prefixe: string`. Défauts : `tva_defaut` null, fidélité 0 % dès 3 mois, volume 0 %, immédiate 0 %, livraison offerte dès 10 000 c, frais 800 c, validité 30 jours, paiement « 30 jours fin de mois », prix fermes 3 mois, préfixe « D ». Le normaliseur borne : pourcentages de 0 à 50, validité de 1 à 365 jours, préfixe de 1 à 6 lettres ou chiffres en majuscules.

Règles du calcul (celles que les tests ne fixent pas seuls) :
- Une ligne en option est montrée et totalisée à part (`options_ht`), jamais dans HT, TVA ou TTC.
- La livraison (si `livraison` est vrai) : offerte quand `produits_ht ≥ offerte_des_cents`, sinon `frais_cents`. Son taux : `livraison.tva_bp`, sinon le taux de la plus grande base produit.
- La remise porte sur `produits_ht` (sans la livraison). Elle se répartit sur les taux au prorata des bases ; le dernier taux, dans l'ordre croissant, prend le reste du centime.
- Plafonds : `sans_accord` vaut `volume.pct` quand le HT du mois (ou du devis, une fois) atteint `volume.seuil_cents`, sinon 0 ; `avec_accord` vaut `sans_accord + immediate_max_pct`.
- Le mois (récurrence `livraison` seulement) : HT, TVA et TTC d'une livraison multipliés par `livraisons_mois`.
- La fidélité (récurrence `livraison` et `fidelite.pct > 0`) : `ht_mois` = HT du mois moins la remise fidélité, arrondie.

Les clés des contrôles et leurs textes, à traduire dans les pages :
- `prix_non_chiffre` (alerte) : « Non chiffré au tarif professionnel : %s ».
- `prix_change` (question) : « Le tarif a changé depuis le devis : %s ».
- `produit_retire` (question) : « Plus dans votre liste de produits : %s ».
- `tva_manquante` (alerte) : « Sans taux de TVA : %s ».
- `remise_accord` (question) : « Remise de %s % : l'accord de %s est demandé ».
- `remise_ok` (ok) : « Remise dans vos règles ».
- `mentions_manquantes` (alerte) : « Mentions à remplir sur la page Entreprise : %s ».
- `client_incomplet` (alerte) : « Le client n'a pas de %s ».
- `total_nul` (alerte) : « Le devis est à 0 € ».
- `perime` (alerte) : « La date de validité est passée ».
- `prix_ok`, `tva_ok`, `mentions_ok` (ok) : « Prix conformes à vos tarifs », « TVA sur chaque ligne », « Mentions complètes ».

- [ ] **Step 1: Write the failing tests** (`tests/devis_regles.php`)

```php
$R = wsm_ai_devis_regles_normaliser(['tva_defaut' => 600, 'fidelite' => ['pct' => 3, 'des_mois' => 3],
      'volume' => ['pct' => 5, 'seuil_cents' => 200000], 'immediate_max_pct' => 5]);
$L = [['type' => 'produit', 'produit_id' => 1, 'libelle' => 'Pain de campagne 1 kg', 'qte' => 20, 'prix_cents' => 390, 'tva_bp' => 600, 'option' => false],
      ['type' => 'produit', 'produit_id' => 2, 'libelle' => 'Baguette tradition', 'qte' => 40, 'prix_cents' => 105, 'tva_bp' => 600, 'option' => false],
      ['type' => 'produit', 'produit_id' => 3, 'libelle' => 'Croissant beurre', 'qte' => 30, 'prix_cents' => 95, 'tva_bp' => 600, 'option' => true]];
$c = wsm_ai_devis_calculer($L, $R, ['recurrence' => 'livraison', 'livraisons_mois' => 13, 'livraison' => true, 'remise_pct' => 0]);
ok('Garnier : HT, TVA, TTC par livraison', [$c['ht'], $c['tva_total'], $c['ttc']] === [12000, 720, 12720], $c);
ok('Garnier : livraison offerte dès 100 €', $c['livraison']['offerte'] === true && $c['livraison']['frais_cents'] === 0);
ok('Garnier : option à part', $c['options_ht'] === 2850);
ok('Garnier : par mois', [$c['mois']['ht'], $c['mois']['tva_total'], $c['mois']['ttc']] === [156000, 9360, 165360]);
ok('Garnier : fidélité dès le 3e mois', $c['fidelite'] === ['pct' => 3, 'des_mois' => 3, 'ht_mois' => 151320]);
$c2 = wsm_ai_devis_calculer([['type' => 'libre', 'produit_id' => 0, 'libelle' => 'A', 'qte' => 1, 'prix_cents' => 1000, 'tva_bp' => 600, 'option' => false],
                             ['type' => 'libre', 'produit_id' => 0, 'libelle' => 'B', 'qte' => 1, 'prix_cents' => 1000, 'tva_bp' => 2100, 'option' => false]],
                            $R, ['recurrence' => 'une_fois', 'livraisons_mois' => 1, 'livraison' => false, 'remise_pct' => 10]);
ok('deux taux, remise 10 % répartie', $c2['remise_cents'] === 200 && $c2['tva'] === [600 => 54, 2100 => 189] && $c2['ttc'] === 2043, $c2);
$c3 = wsm_ai_devis_calculer([['type' => 'libre', 'produit_id' => 0, 'libelle' => 'C', 'qte' => 1, 'prix_cents' => 105, 'tva_bp' => 550, 'option' => false]],
                            $R, ['recurrence' => 'une_fois', 'livraisons_mois' => 1, 'livraison' => true, 'remise_pct' => 0]);
ok('arrondi à la moitié vers le haut', $c3['tva'][550] === 6 + 44, $c3);   // par taux : (105 + 800) × 5,5 % = 49,775 → 50
ok('livraison payante sous le seuil', $c3['livraison']['frais_cents'] === 800 && $c3['ht'] === 905);
$c4 = wsm_ai_devis_calculer([['type' => 'produit', 'produit_id' => 9, 'libelle' => 'Cookie', 'qte' => 5, 'prix_cents' => null, 'tva_bp' => 550, 'option' => false]],
                            $R, ['recurrence' => 'une_fois', 'livraisons_mois' => 1, 'livraison' => false, 'remise_pct' => 0]);
ok('non chiffré : ligne sans total, nommée', $c4['lignes'][0]['total_cents'] === null && $c4['non_chiffrees'] === [0]);
ok('plafonds : volume atteint au mois', $c['plafonds'] === ['sans_accord' => 0, 'avec_accord' => 5]
   && wsm_ai_devis_calculer($L, $R, ['recurrence' => 'livraison', 'livraisons_mois' => 20, 'livraison' => true, 'remise_pct' => 0])['plafonds'] === ['sans_accord' => 5, 'avec_accord' => 10]);
$k = fn($ctl) => array_column($ctl, 'niveau', 'cle');
$ctl = wsm_ai_devis_controles(['lignes' => $L, 'remise_pct' => 3, 'client' => ['societe' => 'Brasserie Garnier', 'adresse' => 'Rue Fictive 8'], 'valide_jusqu' => '2027-01-10'],
        $c, $R + ['accord_nom' => 'Sophie Mercier'], ['mentions' => ['raison' => 'Fournil', 'adresse' => 'x', 'tva' => 'x', 'iban' => 'x'], 'tarifs_actuels' => [1 => 410, 2 => 105, 3 => null], 'jour' => '2026-12-11']);
ok('contrôle : tarif changé', $k($ctl)['prix_change'] === 'question');
ok('contrôle : produit retiré', $k($ctl)['produit_retire'] === 'question');
ok('contrôle : remise demande l\'accord', $k($ctl)['remise_accord'] === 'question');
ok('contrôle : mentions complètes', $k($ctl)['mentions_ok'] === 'ok');
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `php generique/backoffice/php-api/tests/devis_regles.php`
Expected: FAIL, « Call to undefined function wsm_ai_devis_regles_normaliser ».

- [ ] **Step 3: Implement `agenci_devis_regles.php`**

- [ ] **Step 4: Run the tests to verify they pass**

Run: `php generique/backoffice/php-api/tests/devis_regles.php`
Expected: tout passe.

- [ ] **Step 5: Commit**

```bash
git add generique/backoffice/php-api/agenci_devis_regles.php generique/backoffice/php-api/agenci.php generique/backoffice/php-api/tests/devis_regles.php
git commit -m "feat(trooper): le calcul des devis (TVA, remise, livraison, mois, contrôles)"
```

### Task 3: Les clients, les règles des devis et les devis (stockage)

**Files:**
- Create: `generique/backoffice/php-api/agenci_devis.php`.
- Modify:
  - `generique/backoffice/php-api/agenci.php` : `require_once` après `agenci_devis_regles.php` ; `wsm_ai_devis_pret($pdo)` dans `wsm_ai_pret`.
  - Les deux schémas : tables `wsm_ai_clients`, `wsm_ai_devis_regles`, `wsm_ai_devis`.
- Test: `tests/e2e_devis.php`, section « 2. stockage ».

**Interfaces:**
- Consumes : Task 2 (`wsm_ai_devis_calculer`, `wsm_ai_devis_controles`, `wsm_ai_devis_regles_normaliser`, `wsm_ai_devis_prix_tarif`, `wsm_ai_devis_tva`) ; Task 1 (`wsm_ai_firma_mentions`).
- Tables :
  - `wsm_ai_clients` : id, firma_id, societe, contact, email, telephone, adresse, code_postal, ville, pays, numero_tva, tarif (`pro` | `public`), magasin_id, langue, created_at, updated_at.
  - `wsm_ai_devis_regles` : firma_id (clé), contenu_json, updated_at, updated_by.
  - `wsm_ai_devis` : id, firma_id, marque_id, magasin_id, numero (UNIQUE avec firma_id), client_id, client_json (la copie du client au moment du devis), titre, demande, intro, conditions_json, lignes_json, recurrence, livraisons_mois, livraison, remise_pct, langue, statut, valide_jusqu, total_ht_cents, created_at, updated_at, updated_by.
- Produces :
  - `wsm_ai_devis_pret(PDO $pdo): void`.
  - `wsm_ai_clients(PDO $pdo, int $firmaId): array` et `wsm_ai_client(PDO $pdo, int $firmaId, int $id): ?array`.
  - `wsm_ai_client_ecrire(PDO $pdo, array $firma, array $membre, array $c, int $id = 0): array`. Rend `[bool $ok, string $msg, int $id]`. Il faut une société ou un contact ; un e-mail donné doit être valide ; `tarif` vaut `pro` ou `public`.
  - `wsm_ai_devis_regles(PDO $pdo, int $firmaId): array` (normalisées, défauts si rien) et `wsm_ai_devis_regles_ecrire(PDO $pdo, array $firma, array $membre, array $in): array` (`[bool, string]`, administrateurs seulement ; `accord_membre_id` doit être un membre de l'entreprise).
  - `wsm_ai_devis_creer(PDO $pdo, array $firma, array $membre, array $e): array`. Rend `[bool, string, int $id]`. Pose le numéro, la validité (aujourd'hui + `validite_jours`) et l'état `brouillon`.
  - `wsm_ai_devis_maj(PDO $pdo, array $firma, array $membre, int $id, array $e): array`. Rend `[bool, string]`. Champs : client_id, titre, demande, intro, conditions (validite, paiement, debut, livraison_txt, prix_fermes, modification), recurrence, livraisons_mois, livraison, remise_pct, langue, et `ajouter` (`{produit_id, qte, option}` ou `{libelle, qte, prix_cents, tva_bp, option}`), `lignes` (index → `{qte, option}`), `retirer` (index). Un produit ajouté prend son prix au tarif du client **à cet instant**, et sa TVA par `wsm_ai_devis_tva`. Un devis `pret` modifié repasse `brouillon`.
  - `wsm_ai_devis_un(PDO $pdo, int $firmaId, int $id): ?array`. Le devis avec `client`, `lignes`, `conditions` décodés, `calc` et `controles`.
  - `wsm_ai_devis_liste(PDO $pdo, int $firmaId): array`, du plus récent au plus ancien, avec `etat` (l'état, ou `expire`).
  - `wsm_ai_devis_statut(PDO $pdo, array $firma, array $membre, int $id, string $statut): array`. Droit `valider`. `pret` est refusé tant qu'un contrôle est une alerte (« Corrigez d'abord : %s. »). Passages permis : brouillon → pret ; pret → brouillon ou envoye ; envoye → accepte ou refuse.
  - `wsm_ai_devis_etat(array $d, string $jour): string`. `expire` si l'état est `pret` ou `envoye` et `valide_jusqu < $jour`.

Numérotation : dans une transaction, le plus grand `NNNN` de l'entreprise pour `<préfixe>-<AAAA>-`, plus 1 ; sur un conflit d'unicité, un seul nouvel essai. Un numéro n'est jamais réemployé : un devis ne se supprime pas au lot 1.

- [ ] **Step 1: Write the failing test** (section « 2. stockage »)

```php
[$okR] = wsm_ai_devis_regles_ecrire($pdo, $f, $admin, ['tva_defaut' => 600, 'immediate_max_pct' => 5, 'accord_membre_id' => (int) $admin['id']]);
ok('règles écrites', $okR && wsm_ai_devis_regles($pdo, $fid)['immediate_max_pct'] === 5);
ok('règles : un commercial ne les écrit pas', !wsm_ai_devis_regles_ecrire($pdo, $f, $commercial, ['tva_defaut' => 0])[0]);
[$okC, , $cid] = wsm_ai_client_ecrire($pdo, $f, $commercial, ['societe' => 'Brasserie Garnier', 'contact' => 'Paul Garnier', 'email' => 'paul@exemple.test', 'adresse' => 'Rue Fictive 8', 'tarif' => 'pro']);
ok('client créé', $okC && $cid > 0);
ok('client : e-mail faux refusé', !wsm_ai_client_ecrire($pdo, $f, $commercial, ['societe' => 'X', 'email' => 'pas-un-email'])[0]);
[$ok1, , $d1] = wsm_ai_devis_creer($pdo, $f, $commercial, ['client_id' => $cid, 'titre' => 'Pains du midi']);
[$ok2, , $d2] = wsm_ai_devis_creer($pdo, $f, $commercial, ['client_id' => $cid]);
$an = date('Y');
ok('numéros qui se suivent', wsm_ai_devis_un($pdo, $fid, $d1)['numero'] === "D-$an-0001" && wsm_ai_devis_un($pdo, $fid, $d2)['numero'] === "D-$an-0002");
[, , $dx] = wsm_ai_devis_creer($pdo, wsm_ai_firma($pdo, $fid2), $membre2, []);
ok('autre entreprise : sa propre suite', wsm_ai_devis_un($pdo, $fid2, $dx)['numero'] === "D-$an-0001" && wsm_ai_devis_un($pdo, $fid, $dx) === null);
$ids = array_column(wsm_ai_produits($pdo, $fid), 'id', 'ref');
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['produit_id' => $ids['C1'], 'qte' => 20, 'option' => false]]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['produit_id' => $ids['B1'], 'qte' => 40, 'option' => false], 'recurrence' => 'livraison', 'livraisons_mois' => 13, 'livraison' => true]);
$d = wsm_ai_devis_un($pdo, $fid, $d1);
ok('prix au tarif pro, total du mois', $d['lignes'][0]['prix_cents'] === 390 && $d['calc']['mois']['ht'] === 156000, $d['calc']);
ok('quantité 0 refusée', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['lignes' => [0 => ['qte' => 0]]])[0]);
ok('quantité trop grande refusée', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['lignes' => [0 => ['qte' => 100001]]])[0]);
ok('32 livraisons refusées', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['livraisons_mois' => 32])[0]);
ok('remise au-delà du plafond refusée', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['remise_pct' => 6])[0]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['produit_id' => $ids['K1'], 'qte' => 5, 'option' => false]]);
[$okP, $msgP] = wsm_ai_devis_statut($pdo, $f, $admin, $d1, 'pret');
ok('non chiffré : « Prêt » refusé', !$okP && str_contains($msgP, 'Cookie noisette'), $msgP);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['retirer' => 2]);
wsm_ai_produits_importer_csv($pdo, $fid, "ref;nom;categorie;prix;prix_pro;tva\nC1;Pain de campagne 1 kg;Pains;4,50;4,10;6\nB1;Baguette tradition;Pains;1,20;1,05;6\n", 'test');
$d = wsm_ai_devis_un($pdo, $fid, $d1);
ok('tarif changé : le devis garde 3,90 €, le contrôle le dit', $d['lignes'][0]['prix_cents'] === 390 && in_array('prix_change', array_column($d['controles'], 'cle'), true));
ok('« Prêt » accepté sans alerte', wsm_ai_devis_statut($pdo, $f, $admin, $d1, 'pret')[0]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['titre' => 'Pains du midi, 3 fois par semaine']);
ok('modifié : repasse brouillon', wsm_ai_devis_un($pdo, $fid, $d1)['statut'] === 'brouillon');
ok('expiré se calcule', wsm_ai_devis_etat(['statut' => 'envoye', 'valide_jusqu' => '2026-01-10'], '2026-02-01') === 'expire');
```

`$commercial`, `$admin`, `$membre2` et `$fid2` viennent de l'en-tête du test (Task 1).

- [ ] **Step 2: Run test to verify it fails**

Run: `php generique/backoffice/php-api/tests/e2e_devis.php`
Expected: FAIL, « Call to undefined function wsm_ai_devis_regles_ecrire ».

- [ ] **Step 3: Implement the tables and `agenci_devis.php`**

- [ ] **Step 4: Run test to verify it passes**

Run: `php generique/backoffice/php-api/tests/e2e_devis.php && php generique/backoffice/php-api/tests/devis_regles.php`
Expected: tout passe.

- [ ] **Step 5: Commit**

```bash
git add generique/backoffice/php-api
git commit -m "feat(trooper): clients, règles et devis, numérotés par entreprise"
```

### Task 4: Le document A4 et sa page d'impression

**Files:**
- Create:
  - `generique/trooper/devis_rendu.php` : le document.
  - `generique/trooper/devis.css` : le document et l'atelier.
  - `generique/trooper/pages/devis-imprimer.php`.
- Modify: `generique/trooper/index.php:36` : `devis-imprimer` dans `TR_PAGES`.
- Test: `tests/e2e_devis.php`, section « 3. document ».

**Interfaces:**
- Consumes : `wsm_ai_devis_un` (Task 3), `wsm_ai_firma_mentions` (Task 1), `tr_cat_variables`, `tr_cat_polices_liens` (`catalogue_rendu.php:47`, `:75`), `wsm_ai_charte`, `wsm_ai_marque_de`, `wsm_ai_media_logo`, `wsm_ai_dans_langue`.
- Produces :
  - `tr_dv_contexte(PDO $pdo, array $firma, array $devis, callable $urlMedia): array`. `{charte, marque, logo_id, mentions, magasin: ?array, lang, url_media}`.
  - `tr_dv_document(array $devis, array $ctx): string`. Le `<div class="dv-doc" style="--v:…">` du document, rendu dans la langue du devis.
  - `tr_dv_montant(int $cents, string $lang): string` (« 1 560,00 € », espace fine insécable entre milliers).

Le document, dans l'ordre de la maquette (`devisDoc()` de `maquette.js`) : l'en-tête (logo ou initiales, raison sociale, adresse, e-mail, téléphone ; numéro, date, « Valable jusqu'au … ») ; le bloc « Pour » (société, contact, adresse, TVA du client) ; le titre et l'introduction ; le tableau (Produit, Qté, Prix HT, TVA, Total HT ; une ligne non chiffrée montre « à chiffrer ») ; les totaux (par livraison, TVA par taux, TTC ; par mois si récurrence) ; les options (« En option » : libellé, quantité, prix) ; les conditions ; « Bon pour accord » (date, nom et signature) ; le pied (raison sociale, numéro de TVA, IBAN). Pas de QR au lot 1.

La page d'impression : comme `catalogue-imprimer.php` (pas de `tr_head`, `session_write_close`, 404 sans corps pour un autre client ou sans le droit `utiliser`), `@page { size: A4; margin: 12mm }`, `.dv-doc { width: 186mm }` pour que les unités `cqw` se résolvent, l'en-tête du tableau répété sur chaque page (`thead { display: table-header-group }`), une barre « Imprimer ou enregistrer en PDF » (`window.print()`) cachée à l'impression. Une charte sans couleur prend `#1B1F4B` et les polices Baloo 2 et Work Sans (comme `tr_cat_variables`).

- [ ] **Step 1: Write the failing test** (section « 3. document », par le serveur `php -S` ; reprendre de `e2e_catalogues.php:222-247` le lancement du serveur, `$http`, `$csrf`, `$ouvrirSession` et `$propre`)

```php
$sc = $ouvrirSession('boulangerie@exemple.test');
$h = $http("?p=devis-imprimer&id=$d1");
$plat = str_replace(["\u{202F}", "\u{00A0}"], ' ', $h['body']);
ok('document : numéro et client', $h['code'] === 200 && str_contains($h['body'], "D-$an-0001") && str_contains($h['body'], 'Brasserie Garnier') && $propre($h['body']));
ok('document : totaux du mois', str_contains($plat, '1 560,00') && str_contains($plat, '1 653,60'));
ok('document : A4, impression par le navigateur', str_contains($h['body'], 'size: A4') && str_contains($h['body'], 'window.print()'));
ok('document : mentions et bon pour accord', str_contains($h['body'], 'BE71 0961 2345 6769') && str_contains($h['body'], 'Bon pour accord'));
ok('document : pas de trooper.css', !str_contains($h['body'], 'trooper.css'));
ok('autre entreprise : 404 sans corps', ($r = $http("?p=devis-imprimer&id=$dx"))['code'] === 404 && trim($r['body']) === '');
```

Les totaux du mois supposent le devis `$d1` à 20 pains et 40 baguettes, 13 livraisons ; la section 3 remet ces lignes (`lignes`, `retirer`) avant la requête si la section 2 les a changées.

- [ ] **Step 2: Run test to verify it fails**

Run: `php generique/backoffice/php-api/tests/e2e_devis.php`
Expected: FAIL, la page répond 404 (« devis-imprimer » n'est pas dans `TR_PAGES`).

- [ ] **Step 3: Implement the document and the print page**

- [ ] **Step 4: Run test to verify it passes**

Run: `php generique/backoffice/php-api/tests/e2e_devis.php`
Expected: tout passe.

- [ ] **Step 5: Commit**

```bash
git add generique/trooper generique/backoffice/php-api/tests/e2e_devis.php
git commit -m "feat(trooper): le devis A4 dans la charte du client et son impression"
```

### Task 5: L'atelier en 4 étapes, la liste et les règles

**Files:**
- Create:
  - `generique/trooper/devis_atelier.php` : `tr_dv_etapes(int $n, ?array $devis): string`, `tr_dv_statuts_noms(): array`, `tr_dv_controles_html(array $ctl): string` (traduit les clés de Task 2).
  - `generique/trooper/pages/devis.php` : la liste (écran `devis`).
  - `generique/trooper/pages/devis-atelier.php` : `?id=…&e=1..4` (écrans `devis-1-demande` à `devis-4-validation`).
  - `generique/trooper/pages/devis-regles.php` : écran `devis-regles`.
- Modify:
  - `generique/trooper/index.php:36` : `devis`, `devis-atelier`, `devis-regles` dans `TR_PAGES`.
  - `generique/trooper/catalogue_atelier.php:56` (`tr_cat_onglets`) : l'onglet « Devis » (`tr_url('devis')`) entre « Imprimés et catalogues » et « Historique » ; ses pages passent `'devis'`.
  - `generique/trooper/pages/agent.php` : l'action « Préparer un devis » de l'accueil de l'assistant mène à `devis`.
- Test: `tests/e2e_devis.php`, section « 4. atelier » (requêtes au serveur, POST avec le jeton CSRF comme `e2e_catalogues.php`).

**Interfaces:**
- Consumes : tout ce que produisent les Tasks 1 à 4.

Ce que montre chaque écran (la maquette, sans Troop) :
- `devis` : la demande libre de la maquette est **absente** au lot 1 (Troop arrive au lot 3) ; la carte « Nouveau devis » a un seul bouton jaune « Nouveau devis » ; « Vos devis » avec le filtre Tous, En cours, Acceptés ; chaque ligne : société, numéro, montant (« 1 560 € HT par mois » ou « 420 € HT, une fois »), état en couleur de texte (`c-amb` pour Brouillon et Prêt, `c-ok` pour Accepté, `c-err` pour Refusé, `doux` pour Expiré) ; « Ses règles » en résumé, lien vers `devis-regles`.
- Les 4 étapes : `tr_dv_etapes` affiche « Étape n sur 4 », la barre et les noms de la maquette (`ol.quatre`), en liens quand le devis existe (comme `tr_cat_etapes`).
- Étape 1 : « Le client » (choisir un client existant, ou les champs d'un nouveau), « La demande » (un texte libre gardé avec le devis), le magasin qui livre (les magasins de l'entreprise), la langue FR ou NL, le numéro et la validité.
- Étape 2 : « Les lignes » (`.ldv` de la maquette : produit cherché dans la liste, quantité, prix au tarif du client, TVA, total, case « en option », retirer ; « Ajouter une ligne libre ») ; le segment « Une fois » ou « À chaque livraison » avec le nombre de livraisons par mois ; la case « Livraison » ; la remise en % avec son plafond affiché ; en marge « Les totaux » et « Le contrôle ».
- Étape 3 : « Les conditions » (validité, paiement, début, heure de livraison, prix fermes, modification ; pré-remplies par les règles) ; « Le mot d'introduction » ; le titre. Pas d'e-mail au lot 1.
- Étape 4 : le document (`tr_dv_document` dans un conteneur `.dv-doc` à l'écran), « Les contrôles », l'état (segment Brouillon, Prêt, Envoyé, Accepté, Refusé ; droit `valider`), le bouton jaune « Imprimer ou enregistrer en PDF » (vers `devis-imprimer`, nouvel onglet).
- `devis-regles` : les cartes de la maquette (tarifs, remises, livraison et TVA, le devis). La carte « Franchisés » n'apparaît pas au lot 1. Les champs s'écrivent par un administrateur ; un commercial les lit. Le taux par catégorie : une ligne par catégorie de la liste de produits.

- [ ] **Step 1: Write the failing test** (section « 4. atelier »)

```php
$ouvrirSession('commercial@exemple.test');
$h = $http('?p=devis');
ok('liste : le devis, son numéro, son état', $h['code'] === 200 && str_contains($h['body'], "D-$an-0001") && str_contains($h['body'], 'Brouillon') && $propre($h['body']));
ok('onglet Devis', str_contains($h['body'], 'aria-current="page">Devis'));
for ($e = 1; $e <= 4; $e++) {
    $r = $http("?p=devis-atelier&id=$d1&e=$e");
    ok("étape $e : 200, « Étape $e sur 4 », un seul bouton jaune", $r['code'] === 200 && str_contains($r['body'], "Étape $e sur 4") && substr_count($r['body'], 'btn primaire') === 1 && $propre($r['body']));
}
$avant = count(wsm_ai_devis_un($pdo, $fid, $d1)['lignes']);
$f2 = $http("?p=devis-atelier&id=$d1&e=2")['body'];
$r = $http("?p=devis-atelier&id=$d1&e=2", ['_csrf' => $csrf($f2), 'ajouter_produit' => (string) $ids['B1'], 'qte' => '10']);
ok('étape 2 : ajouter une ligne', $r['code'] === 303 && count(wsm_ai_devis_un($pdo, $fid, $d1)['lignes']) === $avant + 1);
$h = $http("?p=devis-atelier&id=$d1&e=4");
ok('étape 4 : le document à l\'écran', str_contains($h['body'], 'class="dv-doc'));
ok('étape 4 : le commercial ne change pas l\'état', !str_contains($h['body'], 'name="statut"'));
ok('règles : lecture seule pour un commercial', !str_contains($http('?p=devis-regles')['body'], '<form method="post"'));
ok('atelier d\'un autre client : 404', $http("?p=devis-atelier&id=$dx&e=1")['code'] === 404);
$ouvrirSession('boulangerie@exemple.test');
ok('étape 4 : l\'administrateur change l\'état', str_contains($http("?p=devis-atelier&id=$d1&e=4")['body'], 'name="statut"'));
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php generique/backoffice/php-api/tests/e2e_devis.php`
Expected: FAIL sur la section « 4. atelier » (pages absentes de `TR_PAGES`).

- [ ] **Step 3: Implement the pages, the tab and the CSS of the workshop**

- [ ] **Step 4: Run test to verify it passes, then the neighbouring suites**

Run: `php generique/backoffice/php-api/tests/e2e_devis.php && php generique/backoffice/php-api/tests/e2e_catalogues.php && php generique/backoffice/php-api/tests/e2e_agenci.php`
Expected: tout passe.

- [ ] **Step 5: Commit**

```bash
git add generique/trooper generique/backoffice/php-api/tests/e2e_devis.php
git commit -m "feat(trooper): l'atelier des devis en 4 étapes, la liste et les règles"
```

### Task 6: Traductions, contrôles du dépôt, documentation et captures

**Files:**
- Modify:
  - `agenci_lang/cles.php:23` : `agenci_devis.php`, `agenci_devis_regles.php` (ses textes de contrôle sont traduits par `devis_atelier.php`, déjà lu dans `generique/trooper`).
  - `agenci_lang/pl.php`, `en.php`, `nl.php` : toutes les clés manquantes.
  - `tests/e2e_vitrine_agents.php:110` : `agenci_devis.php`, `agenci_devis_regles.php`, `trooper/devis.css`.
  - `generique/trooper/README.md` : une section « Devis ».
  - `docs/trooper-assistant-commercial/LISEZMOI.md` : « Lot 1 des devis livré ».
  - `docs/trooper-imprimes-catalogues/semer.php` et `rendre.js` : un client, un devis Garnier, les écrans `devis`, `devis-atelier` (4 étapes), `devis-regles`, `devis-imprimer` ; captures dans `docs/trooper-devis/`.

- [ ] **Step 1: Run the key check to see what is missing**

Run: `php generique/backoffice/php-api/agenci_lang/cles.php`
Expected: des clés manquantes en pl, en et nl.

- [ ] **Step 2: Add the translations**

Run: `php generique/backoffice/php-api/agenci_lang/cles.php`
Expected: 0 manquante en pl, en et nl.

- [ ] **Step 3: Run the repository checks**

Run: `php generique/backoffice/php-api/tests/e2e_vitrine_agents.php`
Expected: OK, aucun tiret cadratin, aucune bordure de 2 px.

- [ ] **Step 4: Take the screenshots and check them**

Run: `node docs/trooper-imprimes-catalogues/rendre.js --langues fr,pl,nl devis devis-atelier devis-regles`
Expected: code 0, aucun « déborde » ; à l'œil, en pl et nl : rien ne se chevauche, rien n'est coupé, les boutons ne se touchent pas. Seules les captures fr sont gardées.

- [ ] **Step 5: Commit**

```bash
git add generique docs
git commit -m "docs(trooper): devis lot 1, traductions, captures et mode d'emploi"
```
