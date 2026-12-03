# Trooper : solde prépayé et recharge Stripe (livraison 1) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** chaque entreprise cliente a un solde prépayé en złotys, rechargé par Stripe (à la main ou automatiquement), qui paie, avec la marge Trooper, la consommation au-delà des crédits du mois de ses agents.

**Architecture:** un grand livre `wsm_ai_solde` (une ligne par mouvement, référence unique) dans une nouvelle bibliothèque `agenci_solde.php` ; la tâche réserve sur le solde la part qui dépasse les crédits du poste et la débite au rapprochement ; une recharge est une **vraie commande de la boutique** trooper-agents (produit « Recharge Trooper » à 1 zł, quantité = montant), payée par le Checkout Stripe intégré existant, créditée dans `wsm_ai_sur_paiement` ; la recharge automatique réutilise la carte enregistrée par un paiement hors session.

**Tech Stack:** PHP 8.3 sans framework, MySQL et SQLite (`schema/webshop_mrszoko.{mysql,sqlite}.sql`), Stripe Connect (`stripe.php`, API `2026-09-30.endive`), espace client `generique/trooper/`, console `generique/backoffice/` (polonais).

**Spec:** `docs/superpowers/specs/2026-12-03-trooper-sms-whatsapp-solde-design.md` (sections 5.1, 6.1 ; les numéros, SMS et WhatsApp sont les livraisons 2 et 3, hors de ce plan).

## Global Constraints

- Solde tenu en **złotys, TTC**, en grosze (entier) ; l'équivalent en euros est seulement affiché, comme dans la boutique.
- Ordre de paiement : crédits du mois du poste, puis solde de l'entreprise ; les deux épuisés : refus comme aujourd'hui, avec un lien « Recharger ».
- Prix au-delà = coût fournisseur × (1 + marge) × taux USD→PLN × (1 + TVA) ; marge par défaut **30 %**, réglable dans la console (« Modele i limity »).
- Plafonds du client toujours appliqués : un poste avec `budget_client > 0` ne déborde jamais sur le solde ; `budget_global > 0` limite tous les crédits du mois, inclus et payés.
- Recharges proposées **100, 200, 500 zł**, montant libre, minimum **50 zł** ; seulement pour une entreprise `abonne` (pas pendant l'essai).
- Recharge automatique en option : sous un seuil choisi, un montant choisi, **au plus une fois par 24 h** ; un échec la désactive et prévient par e-mail.
- Un paiement ne fait foi que sur webhook signé ou session relue chez Stripe ; une référence de mouvement ne passe qu'une fois (UNIQUE en base).
- Solde inutilisé **conservé** sans limite ; le grand livre survit à la purge (comme `wsm_ai_conso`), sans données personnelles ; il est dans l'export.
- TVA et facture : celles de la commande de la boutique ; la commission Stripe de la plateforme est absorbée par la marge.
- Pas de recharge simulée en mode démonstration : sans Stripe configuré, la recharge est indisponible et le dit (on ne crée jamais d'argent fictif).
- Tolérance négative (−20 zł) réservée aux messages reçus (livraison 2) : **dans cette livraison, aucun débit ne rend le solde négatif**.
- Espace client pl, fr, en, nl par `t()` (clés françaises littérales, `agenci_lang/cles.php` 0 manquant 0 en trop) ; console en polonais ; aucune « — » visible ; un seul bouton jaune par écran ; style Apple minimal ; audit `tests/audit_mise_en_page/audit.js --rapide --strict` propre.

## Review Focus

1. Deux tâches lancées en même temps qui ensemble dépasseraient le solde disponible : la seconde doit être refusée (réservation sous verrou), pas débiter au-delà.
2. Un webhook Stripe rejoué, ou la page de retour puis le webhook : une recharge n'est créditée qu'une fois.
3. Une commande de recharge payée d'un montant différent, ou dans une autre devise : jamais créditée (le contrôle existant de `wsm_stripe_apply_session` doit couvrir la commande de recharge).
4. Une tâche qui échoue ou est annulée après avoir réservé sur le solde : la réservation est libérée, rien n'est débité.
5. La recharge automatique qui se déclenche deux fois (horloge et tâche dans la même minute) : une seule commande en 24 h.

---

### Task 1: Le grand livre et les prix

**Files:**
- Create: `generique/backoffice/php-api/agenci_solde.php`
- Modify: `generique/backoffice/php-api/schema/webshop_mrszoko.mysql.sql`, `…sqlite.sql` (table `wsm_ai_solde` ; colonnes de `wsm_ai_firmy` : `solde_auto` TINYINT 0, `solde_auto_seuil` INT 0, `solde_auto_montant` INT 0, `stripe_customer` VARCHAR(64) '', `stripe_pm` VARCHAR(64) '', `solde_alerte_at` DATETIME NULL, `solde_auto_at` DATETIME NULL ; colonne de `wsm_ai_taches` : `solde_reserve` INT 0), `agenci.php` (`require_once`, `WSM_AI_PARAMS`, `wsm_ai_pret`, export, purge)
- Test: `generique/backoffice/php-api/tests/e2e_solde.php` (nouveau)

**Interfaces:**
- Produces:
  - table `wsm_ai_solde (id, firma_id, type, montant, ref UNIQUE, libelle, created_at, created_by)` ; `type` ∈ `recharge`, `debit`, `ajustement`, `remboursement` ; `montant` en grosze, signé (débit négatif).
  - `wsm_ai_solde(PDO $pdo, int $firmaId): int` : somme des montants.
  - `wsm_ai_solde_reserve(PDO $pdo, int $firmaId): int` : somme de `solde_reserve` des tâches `en_cours`.
  - `wsm_ai_solde_disponible(PDO $pdo, int $firmaId): int` = solde − réservé, jamais négatif.
  - `wsm_ai_solde_mouvement(PDO $pdo, int $firmaId, string $type, int $montant, string $ref, string $libelle, string $par): bool` : false si la référence existe déjà (aucune exception).
  - `wsm_ai_prix_credit(PDO $pdo): float` : prix TTC d'un crédit en grosze (`credit_usd × usd_pln × (1 + marge_pct/100) × (1 + tva_pct/100) × 100`).
  - `wsm_ai_credits_en_grosze(PDO $pdo, int $credits): int` (arrondi supérieur) et `wsm_ai_grosze_en_credits(PDO $pdo, int $grosze): int` (arrondi inférieur).
  - `wsm_ai_solde_lignes(PDO $pdo, int $firmaId, int $limite = 50): array`.
  - nouveaux `WSM_AI_PARAMS` : `marge_pct` [30, 'Marża Trooper na przekroczeniu (%)', 0, 300], `usd_pln` [4.0, 'Kurs USD→PLN', 1, 10], `tva_pct` [23, 'VAT (%)', 0, 30], `recharge_min` [50, 'Minimalne doładowanie (zł)', 10, 1000].

- [ ] **Step 1: Tests qui échouent** (`e2e_solde.php`, base SQLite temporaire comme `e2e_import_charte.php`) : solde vide = 0 ; recharge 20000 puis débit −1234 → 18766 ; même `ref` deux fois → `false` et solde inchangé ; `wsm_ai_prix_credit` avec `credit_usd` 0.02, `usd_pln` 4.0, marge 30, TVA 23 → 12.792 ; `wsm_ai_credits_en_grosze(.., 10)` = 128 ; `wsm_ai_grosze_en_credits(.., 128)` = 10 ; réservé d'une tâche `en_cours` à 500 → disponible 18266 ; tâche `terminee` à 500 non comptée ; export contient les lignes ; purge : lignes gardées, `libelle` et `created_by` vidés.
- [ ] **Step 2: Lancer** `php generique/backoffice/php-api/tests/e2e_solde.php` : échec (fonction absente).
- [ ] **Step 3: Implémenter** dans `agenci_solde.php` ; tables et colonnes par `wsm_ai_pret` (`wsm_apply_schema`, `wsm_ensure_columns`) ; paramètres visibles dans « Modele i limity » sans autre changement (l'écran parcourt `WSM_AI_PARAMS`).
- [ ] **Step 4: Relancer** `e2e_solde.php`, `e2e_agenci.php`, `e2e_marques.php` : verts.
- [ ] **Step 5: Commit** `feat(trooper): grand livre du solde et prix au-delà des crédits`.

### Task 2: Les tâches paient au-delà des crédits du mois

**Files:**
- Modify: `generique/backoffice/php-api/agenci.php` (`wsm_ai_tache_creer` ~l.1260-1320 ; le rapprochement ~l.1440-1500 ; annulation et échec d'une tâche), `agenci_import_charte.php` (la lecture de charte suit la même règle)
- Test: `tests/e2e_solde.php`

**Interfaces:**
- Consumes: Task 1.
- Produces: `wsm_ai_couverture(PDO $pdo, array $firma, array $poste, int $estime): array` → `['ok' => bool, 'credits' => int, 'solde' => int, 'raison' => string]` : `credits` pris sur le poste, `solde` (grosze) à réserver sur le solde.

- [ ] **Step 1: Tests qui échouent** : poste à 10 crédits restants, tâche estimée 25, solde 100 zł, `budget_client` 0 → acceptée, `solde_reserve` = `wsm_ai_credits_en_grosze(15)` ; même cas avec `budget_client` > 0 → refusée « budget épuisé » ; solde insuffisant → refus dont le texte contient « Recharger » ; `budget_global` atteint → refus du plafond de l'entreprise, même avec du solde ; deux tâches concurrentes (la seconde créée après la première, solde réservé) qui ensemble dépassent le disponible → la seconde refusée ; rapprochement : tâche réelle 30 crédits pour 10 restants → débit ref `tache:<id>` de `credits_en_grosze(20)`, `solde_reserve` remis à 0 ; tâche échouée ou annulée → aucun débit, réservation libérée ; rapprochement rejoué → un seul débit ; entreprise en essai → jamais de débordement ; jamais de solde négatif (le débit est plafonné au solde, l'écart journalisé).
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter** `wsm_ai_couverture` et l'utiliser dans `wsm_ai_tache_creer` sous le verrou existant (ligne du poste, plus la ligne de l'entreprise en MySQL pour le solde) ; débit au rapprochement dans la même transaction que `wsm_ai_conso_ajouter`.
- [ ] **Step 4: Relancer** `e2e_solde.php`, `e2e_agenci.php`, `e2e_import_charte.php`, `e2e_marques.php` : verts.
- [ ] **Step 5: Commit** `feat(trooper): les tâches débordent sur le solde après les crédits du mois`.

### Task 3: Recharger à la main par Stripe

**Files:**
- Modify: `webshops/trooper-agents/katalog/` (produit `tr-recharge`, « Recharge Trooper » / « Doładowanie Trooper », 1,00 zł TTC, TVA 23 %, non visible en vitrine), `generique/backoffice/php-api/shop.php` (extraire de la création de commande du panier (~l.1600) un `wsm_order_creer(PDO $pdo, array $client, array $lignes, string $lang): array` réutilisé par le panier, sans changer son comportement), `agenci_solde.php`, `agenci.php` (`wsm_ai_sur_paiement` : une ligne `tr-recharge` crédite le solde, ref `commande:<order_id>`, montant = `total_gross`), `generique/trooper/index.php` (page `recharge`), `generique/trooper/pages/recharge.php` (nouvelle), traductions
- Test: `tests/e2e_solde.php`, `tests/e2e_vitrine_agents.php` (le produit n'apparaît pas en vitrine)

**Interfaces:**
- Consumes: Tasks 1-2 ; `wsm_stripe_checkout`, `wsm_stripe_session_sync`, `wsm_stripe_transport` (injectable).
- Produces: `wsm_ai_recharge_commande(PDO $pdo, array $firma, array $membre, int $montantZl): array` → `[bool, string, ?array $order]`.

- [ ] **Step 1: Tests qui échouent** : 49 zł → refus « 50 zł au moins » ; entreprise en essai → refus ; collaborateur → refus (admin et propriétaire seulement) ; 200 zł → commande `tr-recharge` × 200, `total_gross` 20000, e-mail et société de l'entreprise ; session Stripe simulée payée (transport injecté) → solde +20000 ; même session relue puis webhook rejoué → +20000 une seule fois ; session au montant 19900 → non créditée (événement « kwota ») ; panier de la boutique : la commande d'un agent marche comme avant (test existant vert) ; la page `recharge` sans Stripe configuré dit que le paiement est indisponible, sans bouton jaune actif.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter** ; la page `recharge` (admin) montre les montants proposés et libre, puis le formulaire Stripe intégré comme la page « Zapłać » de la boutique, et le retour relit la session (`wsm_stripe_session_sync`) ; une commande de recharge ne crée ni agent ni entreprise.
- [ ] **Step 4: Relancer** `e2e_solde.php`, `e2e_vitrine_agents.php`, `e2e_agenci.php`, les tests de la boutique qui couvrent la commande (`grep -l wsm_stripe tests/*.php`), `cles.php` : verts.
- [ ] **Step 5: Commit** `feat(trooper): recharger le solde par Stripe`.

### Task 4: La recharge automatique

**Files:**
- Modify: `generique/backoffice/php-api/stripe.php` (option `setup_future_usage = off_session` et création du client Stripe pour une commande de recharge ; `wsm_stripe_paiement_hors_session(PDO $pdo, array $order, string $customer, string $pm): array` ; événements `payment_intent.succeeded` et `payment_intent.payment_failed` dans `wsm_stripe_webhook`, mêmes contrôles de compte, devise, montant), `agenci_solde.php`, `agenci.php` (horloge `wsm_ai_zegar`), `generique/trooper/pages/recharge.php`, traductions
- Test: `tests/e2e_solde.php`

**Interfaces:**
- Consumes: Task 3.
- Produces: `wsm_ai_solde_auto_regler(PDO $pdo, array $firma, array $membre, bool $actif, int $seuilZl, int $montantZl): array` → `[bool, string]` ; `wsm_ai_solde_auto_verifier(PDO $pdo, array $firma): ?string` → code de la commande lancée ou null.

- [ ] **Step 1: Tests qui échouent** : activer sans carte enregistrée → refus « faites d'abord une recharge » ; après une recharge payée dont le PaymentIntent porte `customer` et `payment_method` → `stripe_customer` et `stripe_pm` enregistrés ; seuil 100 zł, montant 200 zł, solde 90 zł → une commande hors session de 200 zł, `solde_auto_at` posé ; deuxième vérification dans les 24 h → rien ; `payment_intent.succeeded` signé → +20000 une fois ; `payment_intent.payment_failed` → `solde_auto` = 0, e-mail au propriétaire, ligne de journal ; montant ou compte différent dans l'événement → non crédité ; entreprise plus `abonne` → rien n'est débité.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter** ; la vérification tourne à l'horloge et après chaque débit ; un verrou (`solde_auto_at` mis à jour sous condition SQL) empêche deux lancements.
- [ ] **Step 4: Relancer** `e2e_solde.php` et les tests Stripe de la boutique : verts.
- [ ] **Step 5: Commit** `feat(trooper): recharge automatique du solde`.

### Task 5: Le solde dans « Consommation », les alertes, la console

**Files:**
- Modify: `generique/trooper/pages/conso.php` (carte « Solde » en tête), le bandeau de l'en-tête de l'espace client (`lib.php`), `agenci_solde.php` (alertes), console : l'écran de détail d'une entreprise cliente (`grep -l "Firmy klientów" generique/backoffice/*.php`), `generique/trooper/README.md`, traductions
- Test: `tests/e2e_solde.php`, `tests/e2e_vitrine_agents.php` (contrôles statiques), `tests/audit_mise_en_page/` (données de démonstration du solde dans `seed.php`)

**Interfaces:**
- Consumes: Tasks 1-4.
- Produces: `wsm_ai_solde_alerte(PDO $pdo, array $firma): void` (idempotente) ; `wsm_ai_solde_ajuster_console(PDO $pdo, int $firmaId, int $montantGrosze, string $motif, string $kto): array` → `[bool, string]`.

- [ ] **Step 1: Tests qui échouent** : la carte « Solde » montre le solde en zł et en euros (taux de la boutique), le prix d'un crédit au-delà, le seuil et l'état de la recharge automatique, les 20 derniers mouvements avec leur libellé traduit ; le bouton « Recharger » est le seul bouton jaune de la page ; un collaborateur voit le solde sans bouton ; texte de la page mis à jour (le dépassement n'est plus refusé si le solde le couvre) ; solde sous le seuil (celui de la recharge automatique s'il est réglé, sinon 50 zł) → un e-mail et un bandeau, pas un second e-mail tant que le solde n'est pas remonté au-dessus ; crédits du mois d'un agent à 80 % → l'alerte existante dit qu'au-delà le solde paiera (ou qu'il faut recharger) ; console : ajustement sans motif refusé, avec motif → ligne `ajustement` signée du compte console, journal ; console d'une autre entreprise sans droit → refus.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter** dans le style existant ; console sobre, en polonais.
- [ ] **Step 4: Relancer** `e2e_solde.php`, `e2e_vitrine_agents.php`, `e2e_agenci.php`, `e2e_konsola_csrf.php`, `cles.php`, puis `node generique/backoffice/php-api/tests/audit_mise_en_page/audit.js --rapide --strict` : verts.
- [ ] **Step 5: Captures** (ordinateur 1280 et iPhone 13, pl fr en nl) de « Consommation » avec solde, de la page « Recharger », dans `docs/trooper-solde/` ; README : le solde, la recharge, la marge, le grand livre.
- [ ] **Step 6: Commit** `feat(trooper): le solde dans Consommation, alertes et console`.
