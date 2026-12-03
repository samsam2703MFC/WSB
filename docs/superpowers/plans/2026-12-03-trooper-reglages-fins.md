# Trooper : réglages fins, cibles, fonctions et e-mails de marque. Plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Donner à la console (super admin) des tableaux de réglage par agent du catalogue et par poste client : crédits et seuils d'humeur, cibles de résultat avec humeur de résultat, tableau des fonctions (déclencheur, destination, comptage, enchaînement), e-mails aux couleurs du client, et la vérification de conformité à la charte du community manager.

**Architecture:** Une table de réglages à trois niveaux (`global`, `agent`, `poste`) résolue champ par champ (poste, sinon agent, sinon défaut), et une table de fonctions surchargées ou ajoutées, fusionnées avec agenci.json à la lecture. Le moteur existant (`wsm_ai_budget`, `wsm_ai_fonctions`, `wsm_ai_tache_creer`, `wsm_ai_valider`, l'horloge) lit les valeurs effectives. Les e-mails passent par `mail.php`, étendu aux pièces jointes intégrées (`cid:`).

**Tech Stack:** PHP 8.3 sans framework, MySQL et SQLite (`wsm_ai_*`), console en polonais, espace client `/trooper/` en pl, fr, en, nl, tests e2e PHP en CLI, Chromium headless (Playwright) pour les PNG de Troop.

**Spec:** `docs/superpowers/specs/2026-12-03-trooper-reglages-fins-design.md`

## Global Constraints

- Console en polonais, sans `t()` ; espace client et e-mails en quatre langues via `wsm_ai_t()` / `t()`, clés littérales seulement, `agenci_lang/cles.php` à 0 manquante et 0 en trop pour pl, en, nl.
- Toute table nouvelle est préfixée `wsm_ai_`, déclarée dans `schema/webshop_mrszoko.mysql.sql` ET `schema/webshop_mrszoko.sqlite.sql`, et créée ou complétée par `wsm_ai_pret()` (`wsm_apply_schema`, `wsm_ensure_columns`) sur une base existante.
- Résolution : valeur effective = poste, sinon agent, sinon défaut ; sources affichées `stanowisko`, `katalog`, `domyślne` ; une valeur vide = hérite.
- Seuils d'humeur : quatre entiers strictement croissants entre 1 et 100, défaut `50, 80, 90, 100`.
- Humeur de résultat : toutes les cibles atteintes → 1 ; ≥ 75 % → 2 ; ≥ 50 % → 3 ; ≥ 25 % → 4 ; sinon 5 ; moins de 5 tâches qui comptent, ou aucune cible : pas d'humeur (« za mało danych » / « brak celów »). Visible dans la console seulement.
- Déclencheurs : `demande`, `planifie:quotidien|hebdo|mensuel`, `apres:<fonction>`. Destinations : `validation`, `connexion`, `donnees:marque|magasin`, `email:<modèle>`. Comptage : `toujours`, `si_approuvee` (défaut), `jamais` ; une tâche de test ne compte jamais.
- Enchaînement : profondeur maximale 5 ; cycle refusé à l'enregistrement ; chaque maillon passe par `wsm_ai_tache_creer` (budget, droits, réserve) ; un maillon de niveau `agir` passe toujours par la validation.
- Aucune action extérieure sans validation humaine ; le budget du client (`budget_client`) reste un plafond que la console ne contourne jamais.
- Le logo de marque part en pièce jointe intégrée (`cid:`), jamais en lien public ; le texte brut part toujours à côté du HTML ; un message sans HTML ni pièce intégrée sort octet pour octet comme aujourd'hui.
- Pas de « — » dans le texte visible ; écrans console dans le style sobre existant (`AGENCI_CSS`, `panel`, `kol2`, `tablewrap`).
- Chaque écriture de réglage ou de fonction est journalisée (`wsm_ai_journal`, firma 0 pour `global` et `agent`).

## Review Focus

1. Seuils saisis dans le désordre, avec `%`, espaces, virgules décimales ou un champ vide : refus clair, rien d'écrit ; un champ entièrement vide remet l'héritage.
2. Réimport du catalogue après des changements console : les fonctions ajoutées et les surcharges survivent ; une surcharge qui vise une fonction disparue du catalogue est ignorée sans erreur et signalée dans la console.
3. Chaîne qui boucle (A après B, B après A, A après A) ou de profondeur 6 : refus à l'enregistrement ; à l'exécution, un maillon sans budget s'arrête proprement avec une ligne de journal, sans tâche orpheline `en_cours`.
4. Marque sans logo, sans couleurs de charte, ou fichier logo absent du disque : l'e-mail part quand même, en-tête et couleurs Trooper, partie texte présente.
5. Plafond de poste relevé dans la console alors que le client a fixé un budget plus bas : le plafond effectif reste le budget du client ; le client peut encore baisser ; `wsm_ai_poste_configurer` borne au plafond effectif.

---

### Task 1: Réglages par niveau, crédits et seuils d'humeur (bibliothèque)

**Files:**
- Create: `generique/backoffice/php-api/agenci_reglages.php`
- Modify: `generique/backoffice/php-api/agenci.php` (`require_once` près des autres, `wsm_ai_pret`, `wsm_ai_budget` l. ~1007, `wsm_ai_poste_configurer` l. ~964)
- Modify: `schema/webshop_mrszoko.mysql.sql`, `schema/webshop_mrszoko.sqlite.sql`
- Test: `generique/backoffice/php-api/tests/e2e_reglages.php` (nouveau)

**Interfaces:**
- Produces:
  - table `wsm_ai_reglages (id, niveau TEXT 'global'|'agent'|'poste', cible TEXT, cle TEXT, valeur TEXT, updated_at, updated_by)`, unique `(niveau, cible, cle)` ; `cible` = `''` pour global, `agent_kod` pour agent, id du poste en texte pour poste.
  - `const WSM_AI_REGLAGES` : `cle => ['nom' => libellé polonais, 'type' => 'int'|'seuils'|'texte', 'min' => ?, 'max' => ?, 'niveaux' => [...]]`, avec au moins `credits_mois` (int 0..1000000, agent et poste) et `seuils` (agent et poste).
  - `wsm_ai_reglage(PDO $pdo, string $cle, string $agentKod, int $posteId = 0): array` → `['valeur' => ?string, 'source' => 'stanowisko'|'katalog'|'domyślne']`.
  - `wsm_ai_reglage_ecrire(PDO $pdo, string $niveau, string $cible, string $cle, ?string $valeur, string $kto): array` → `[bool, string]` ; `null` ou `''` supprime la ligne (retour à l'héritage).
  - `wsm_ai_plafond(PDO $pdo, array $poste): int` → crédits effectifs : poste, sinon agent, sinon `$poste['credits_mois']`.
  - `wsm_ai_seuils(PDO $pdo, array $poste): array` → 4 entiers.
  - `wsm_ai_humeur_budget(float $ratio, array $seuils): int` (1..5).

- [ ] **Step 1: Écrire les tests qui échouent** dans `tests/e2e_reglages.php` (même amorce SQLite temporaire que `tests/e2e_marques.php`) :
  - sans réglage, `wsm_ai_reglage($pdo,'seuils','acheteur',$pid)` donne source `domyślne` et `wsm_ai_seuils` = `[50,80,90,100]` ;
  - écrire `seuils` = `40,70,85,95` niveau agent → source `katalog` pour tout poste de cet agent ; écrire `60,80,90,100` niveau poste → source `stanowisko` pour ce poste seul ;
  - refus, sans écriture : `80,50,90,100`, `50,80,90`, `0,50,80,100`, `50,80,90,101`, `50,50,90,100`, `abc` ; accepté et normalisé : ` 50 , 80 ,90, 100 ` et `50%,80%,90%,100%` → `50,80,90,100` ;
  - `wsm_ai_humeur_budget(0.49,[50,80,90,100])` = 1, `0.5` → 2, `0.95` → 4, `1.0` → 5 ; avec `[40,70,85,95]` : `0.45` → 2, `0.96` → 5 ;
  - `credits_mois` poste = 900 alors que l'agent en a 300 → `wsm_ai_budget(...)['plafond']` = 900 ; avec `budget_client` = 200 → 200 (Review Focus 5) ; `wsm_ai_poste_configurer` avec 950 borne à 900 ;
  - écrire puis écrire `''` → ligne supprimée, source revient à `katalog` ou `domyślne` ;
  - chaque écriture laisse une ligne `wsm_ai_journal` (action `reglage`, détail `niveau:cible:cle=valeur`).
- [ ] **Step 2: Lancer** `php generique/backoffice/php-api/tests/e2e_reglages.php` : échec (fonctions inconnues).
- [ ] **Step 3: Implémenter** `agenci_reglages.php`, la table dans les deux schémas et `wsm_ai_pret`, puis brancher `wsm_ai_budget` sur `wsm_ai_plafond` et `wsm_ai_seuils` + `wsm_ai_humeur_budget` (les seuils remplacent les constantes 0.5/0.8/0.9/1.0), et `wsm_ai_poste_configurer` sur `wsm_ai_plafond`. `wsm_ai_alertes_budget` garde ses seuils d'alerte 80 et 100 (ce sont des alertes, pas l'humeur).
- [ ] **Step 4: Relancer** `e2e_reglages.php` (tout vert) puis `e2e_agenci.php`, `e2e_marques.php`, `e2e_vitrine_agents.php` : aucun recul.
- [ ] **Step 5: Commit** `feat(trooper): réglages par niveau, plafond et seuils d'humeur effectifs`.

### Task 2: Console, réglages de l'agent et page du poste

**Files:**
- Modify: `generique/backoffice/agenci.php` (fiche agent : panneau « Ustawienia »)
- Create: `generique/backoffice/stanowisko.php` (page d'un poste : `?firma=<id>&poste=<id>`)
- Modify: `generique/backoffice/firmy.php` (tableau « Agenci » : lien vers `stanowisko.php` par poste)
- Modify: `generique/backoffice/agenci_wspolne.php` (aide d'affichage partagée)
- Test: `generique/backoffice/php-api/tests/e2e_reglages.php` (section console)

**Interfaces:**
- Consumes: Task 1 (`WSM_AI_REGLAGES`, `wsm_ai_reglage`, `wsm_ai_reglage_ecrire`).
- Produces:
  - `agenci_reglage_ligne(string $cle, array $def, array $eff, bool $isAdmin, array $ukryte): string` dans `agenci_wspolne.php` : une ligne de tableau (nom, valeur effective, source en `agenci_st`, champ, bouton « Przywróć dziedziczenie »). `$ukryte` = champs cachés du formulaire (`kod` ou `firma`/`poste`).
  - POST `reglage[<cle>]` + `niveau` sur les deux pages ; `przywroc=<cle>` remet l'héritage. Lecture seule sans `$isAdmin`. CSRF par `console_csrf_ok()`.
  - `stanowisko.php` : en-tête (firma, agent, état, budget effectif avec humeur et illustration), panneau « Ustawienia stanowiska » ; les tâches 3, 4 et 5 y ajoutent leurs panneaux.

- [ ] **Step 1: Tests console qui échouent** (rendu PHP en CLI comme les tests console existants, voir `tests/e2e_konsola_csrf.php`) : la fiche `agenci.php?kod=acheteur` contient « Ustawienia », la source `domyślne` pour `seuils` ; un POST admin avec CSRF écrit `seuils` niveau agent ; un POST sans CSRF → 400 ; un POST non admin → message « Tylko podgląd » et rien d'écrit ; `stanowisko.php?firma=X&poste=Y` affiche `stanowisko` après écriture niveau poste et le plafond effectif ; un poste d'une autre firma → 404.
- [ ] **Step 2: Lancer**, constater l'échec.
- [ ] **Step 3: Implémenter** les deux panneaux et la page, dans le style existant.
- [ ] **Step 4: Relancer** `e2e_reglages.php`, `e2e_konsola_csrf.php`.
- [ ] **Step 5: Commit** `feat(konsola): ustawienia agenta i strona stanowiska`.

### Task 3: Cibles de résultat et humeur de résultat

**Files:**
- Modify: `generique/backoffice/php-api/agenci_reglages.php` (clés `cible.*`, calcul)
- Modify: `generique/backoffice/php-api/agenci.php` (colonne `a_valider_at` posée quand une tâche passe `a_valider`)
- Modify: schémas (colonne `a_valider_at` sur `wsm_ai_taches`, `wsm_ensure_columns`)
- Modify: `generique/backoffice/agenci.php` (cibles dans « Ustawienia »), `generique/backoffice/stanowisko.php` (panneau « Wyniki »)
- Test: `tests/e2e_reglages.php` (section résultats)

**Interfaces:**
- Consumes: Task 1, Task 2 (`agenci_reglage_ligne`), `wsm_ai_periode`, `wsm_ai_fonctions` (champ `compte`, défaut `si_approuvee` tant que la tâche 4 n'est pas faite).
- Produces:
  - `const WSM_AI_INDICATEURS` : `taches_terminees` (min), `part_approuvee` (min, %), `part_modifiee` (max, %), `delai_validation` (max, heures, médiane), `part_echec` (max, %), `cout_moyen` (max, crédits) ; une clé de réglage `cible.<indicateur>` par indicateur (niveaux agent et poste, nombre ≥ 0, vide = pas de cible).
  - `wsm_ai_resultats(PDO $pdo, array $firma, array $poste, ?int $now = null): array` → `['comptees' => int, 'indicateurs' => [cle => ['valeur' => ?float, 'cible' => ?float, 'source' => string, 'sens' => 'min'|'max', 'atteint' => ?bool]], 'humeur' => ?int, 'raison' => ''|'za mało danych'|'brak celów']`.
  - `wsm_ai_humeur_resultat(int $atteintes, int $cibles, int $comptees): ?int`.
- Règles de calcul (décision du plan) : tâches de la période (`created_at` dans les mois de `wsm_ai_periode`), `test = 0`, fonction effective `compte` ≠ `jamais`. « Tâches terminées » = statut `terminee`, plus les `refusee` dont la fonction compte `toujours`. Part approuvée = approuvées / (approuvées + refusées) dans `wsm_ai_validations`. Part modifiée = approuvées dont `contenu_final` diffère du contenu (texte) ou des appels (JSON) proposés. Délai = médiane de `validations.created_at - taches.a_valider_at` en heures. Part en échec = `echouee` / toutes. Coût moyen = somme `credits` / terminées. Dénominateur nul → valeur `null`, cible non jugée (et non comptée dans les cibles).

- [ ] **Step 1: Tests qui échouent** : avec 4 tâches qui comptent → `humeur` null, `raison` « za mało danych » ; 6 tâches (4 terminées dont 1 approuvée modifiée et 1 refusée, 1 échouée, 1 test qui ne compte pas) et cibles `taches_terminees=4`, `part_echec=10` → valeurs attendues exactes, 1 cible sur 2 atteinte → humeur 3 ; toutes atteintes → 1 ; fonction réglée `jamais` → ses tâches sortent du compte ; aucune cible → `raison` « brak celów » ; `wsm_ai_humeur_resultat(3,4,10)` = 2, `(1,4,10)` = 4, `(0,4,10)` = 5 ; zéro validation → `part_approuvee` null sans division par zéro ; `stanowisko.php` montre le panneau « Wyniki » ; l'espace client (`/trooper/`, page du poste) ne contient aucune humeur de résultat.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter**, poser `a_valider_at` dans le `$finir` de `wsm_ai_tache_executer` quand le statut est `a_valider`.
- [ ] **Step 4: Relancer** `e2e_reglages.php`, `e2e_agenci.php`.
- [ ] **Step 5: Commit** `feat(trooper): cibles de résultat et humeur de résultat (console)`.

### Task 4: Tableau des fonctions (données, résolution, console)

**Files:**
- Modify: `generique/backoffice/php-api/agenci_reglages.php` (fonctions)
- Modify: `generique/backoffice/php-api/agenci.php` (`wsm_ai_fonctions` l. ~948, `wsm_ai_prompt_systeme` l. ~1340 : la consigne de la fonction)
- Modify: schémas (table `wsm_ai_fonctions_reglees`)
- Modify: `generique/backoffice/agenci.php` (tableau « Funkcje » éditable), `generique/backoffice/stanowisko.php` (tableau « Funkcje stanowiska »)
- Test: `generique/backoffice/php-api/tests/e2e_fonctions.php` (nouveau)

**Interfaces:**
- Consumes: Tasks 1-3.
- Produces:
  - table `wsm_ai_fonctions_reglees (id, niveau 'agent'|'poste', cible, fonction_id, champs_json, ajoutee INTEGER 0|1, updated_at, updated_by)`, unique `(niveau, cible, fonction_id)`. (Nom choisi pour ne pas se confondre avec la fonction PHP `wsm_ai_fonctions`.)
  - `const WSM_AI_FN_CHAMPS` : `nom`, `consigne`, `niveau` (`lire|preparer|agir`), `type_tache` (`classification|redaction|analyse`), `connexion` (clé de `wsm_ai_connecteurs` ou vide), `declencheur`, `destination`, `compte`, `controle` (`''|charte`), `active` (`0|1`). Défauts : `declencheur=demande`, `destination=validation`, `compte=si_approuvee`, `controle=''`, `active=1`.
  - `wsm_ai_fonctions_tableau(PDO $pdo, string $agentKod, int $posteId = 0): array` → liste de `['id', 'champs' => [...effectifs], 'sources' => [champ => 'stanowisko'|'katalog'|'domyślne'], 'origine' => 'katalog'|'agent'|'stanowisko', 'orpheline' => bool]` ; les inactives incluses.
  - `wsm_ai_fonction_ecrire(PDO $pdo, string $niveau, string $cible, string $fonctionId, array $champs, string $kto, bool $ajout = false): array` → `[bool, string]` ; valide les valeurs, l'id d'un ajout (`/^[a-z0-9-]{2,40}$/`, unique pour l'agent), et l'enchaînement : `apres:<id>` vers une fonction existante, sans cycle, profondeur ≤ 5 sur le graphe effectif du poste (ou de l'agent).
  - `wsm_ai_fonction_reinitialiser(PDO $pdo, string $niveau, string $cible, string $fonctionId, string $kto): array`.
  - `wsm_ai_fonctions(PDO $pdo, array $poste): array` garde sa signature et ses clés (`dispo`, `apis`, `raison`), ne rend que les actives, avec les champs effectifs ci-dessus.

- [ ] **Step 1: Tests qui échouent** dans `e2e_fonctions.php` : sans réglage, `wsm_ai_fonctions` rend exactement les fonctions de agenci.json avec les défauts ; surcharge agent `consigne` + poste `active=0` → la fonction disparaît pour ce poste seul ; ajout agent `releve-prix` (`analyse`, `planifie:quotidien`, `donnees:marque`) → présent pour tous les postes, et toujours présent après `wsm_ai_definitions_import` du même catalogue (Review Focus 2) ; surcharge visant une fonction retirée du catalogue → `orpheline` true, absente de `wsm_ai_fonctions`, pas d'erreur ; refus : `apres:inconnue`, A après B + B après A, A après A, chaîne de 6, `niveau=tout`, `compte=parfois`, id `Prix!` ; la consigne effective apparaît dans `wsm_ai_prompt_systeme` pour cette fonction et pas pour une autre ; console : le tableau « Funkcje » affiche les colonnes et sources, un POST admin modifie, un POST « Przywróć » réinitialise.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter.**
- [ ] **Step 4: Relancer** `e2e_fonctions.php`, `e2e_reglages.php`, `e2e_agenci.php`.
- [ ] **Step 5: Commit** `feat(trooper): tableau des fonctions par agent et par poste`.

### Task 5: E-mails aux couleurs du client

**Files:**
- Modify: `generique/backoffice/php-api/mail.php` (`wsm_mail_queue`, `wsm_mail_headers`, `wsm_mail_body`, `wsm_mail_boundary`)
- Modify: schéma `wsm_messages` (colonne `inline_json`, `wsm_ensure_columns`)
- Create: `generique/backoffice/php-api/agenci_mails.php`
- Create: `tools/troop-png.js` (Playwright) et les PNG `generique/shop/ds/trooper-agents/obrazy/postes/png/<poste>-h<n>.png` (240 px de large)
- Modify: `generique/backoffice/php-api/agenci.php` et `agenci_marques.php` (envois : invitation l. ~608 et `agenci_marques.php` l. ~496, budget l. ~1542, fin d'essai l. ~1812 et ~1841)
- Modify: schéma `wsm_ai_marques` et table des magasins (colonne `signature TEXT`), page client `generique/trooper/pages/marque.php` et `magasins.php` (champ « Signature des e-mails »), traductions pl, en, nl
- Create: `generique/backoffice/agenci_maile.php` (console « Maile Trooper » : modèles par type et langue), lien depuis le menu Agenci AI
- Test: `generique/backoffice/php-api/tests/e2e_mails_marque.php` (nouveau), `tests/e2e_mail.php` (aucun recul)

**Interfaces:**
- Consumes: Task 1 (`wsm_ai_reglage_ecrire` niveau `global` pour les modèles : clés `mail.<type>.<langue>.sujet` et `.corps`), le socle (`wsm_ai_marque_de`/charte/médias : logo principal et palette).
- Produces:
  - `wsm_mail_queue` accepte `'inline' => [['cid' => string, 'type' => 'image/png'|'image/jpeg'|'image/webp', 'path' => chemin absolu]]`, rangé dans `inline_json` ; à l'envoi, `multipart/related` (alternative texte + HTML, puis les images en base64 avec `Content-ID`) ; un chemin illisible est sauté sans échouer l'envoi.
  - `const WSM_AI_MAIL_TYPES = ['a_valider', 'rapport_pret', 'budget', 'fin_essai', 'invitation']`.
  - `wsm_ai_mail_modele(PDO $pdo, string $type, string $langue): array` → `['sujet', 'corps', 'source' => 'konsola'|'domyślne']` ; variables `{agent}`, `{firma}`, `{lien}`, `{detail}`.
  - `wsm_ai_mail_interne(PDO $pdo, array $firma, ?array $poste, string $email, string $type, array $vars, string $cle): bool` : logo de la marque, nom de l'agent et Troop PNG dans l'humeur de budget du moment, couleurs de la charte (sinon Trooper), signature Trooper.
  - `wsm_ai_mail_externe(PDO $pdo, array $firma, array $poste, string $email, string $sujet, string $texte, int $magasinId, string $cle): bool` : logo et signature de la marque (ou du magasin), sans Troop.
  - `wsm_ai_troop_png(array $poste, int $humeur): ?string` (chemin absolu ou null).
- Décision du plan : `a_valider` et `rapport_pret` n'existent pas encore comme envois ; ils sont envoyés seulement pour les tâches sans personne devant l'écran (automatisation, planifiée, enchaînée : tâche 6), aux membres qui peuvent valider, ou au membre de l'automatisation pour `rapport_pret`. Lien de connexion, confirmation d'essai et « agents prêts » restent tels quels.

- [ ] **Step 1: Tests qui échouent** : avec un transport injecté (`wsm_mail_transport`), un message texte seul est identique octet pour octet à l'actuel ; un message avec HTML + 1 image intégrée contient `multipart/related`, `Content-ID: <logo>`, une partie `text/plain` ; `wsm_ai_mail_interne` pour une marque avec logo et palette : HTML contient `cid:logo`, `cid:troop`, la couleur de la palette, le nom de l'agent ; marque sans logo ni palette, ou logo absent du disque (Review Focus 4) : envoyé, sans `cid:logo`, couleurs Trooper ; modèle console `mail.budget.pl.sujet` écrit → utilisé, sinon défaut traduit ; `wsm_ai_mail_externe` : signature du magasin si définie, sinon de la marque, et jamais `cid:troop` ; le texte `{lien}` d'un modèle n'injecte pas de HTML (échappé) ; les PNG existent pour chaque poste du catalogue et chaque humeur 1..5.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Générer les PNG** : `node tools/troop-png.js` (Chromium headless, un rendu par SVG `obrazy/postes/*-h[1-5].svg`) ; contrôle : `ls generique/shop/ds/trooper-agents/obrazy/postes/png | wc -l` = nombre de SVG d'humeur ; puis `php tools/build-ds.php --check` reste vert.
- [ ] **Step 4: Implémenter** mail.php, `agenci_mails.php`, la page console, les champs de signature côté client (4 langues), et basculer les quatre envois existants sur `wsm_ai_mail_interne`.
- [ ] **Step 5: Relancer** `e2e_mails_marque.php`, `e2e_mail.php`, `e2e_mailtr.php`, `e2e_marques.php`, `e2e_agenci.php`, `agenci_lang/cles.php`.
- [ ] **Step 6: Commit** `feat(trooper): e-mails aux couleurs du client, logo intégré et Troop en PNG`.

### Task 6: Fonctions au travail : planification, enchaînement, destinations

**Files:**
- Modify: `generique/backoffice/php-api/agenci.php` (`wsm_ai_tache_creer` l. ~1242 : options `parent_id`, `profondeur`, `origine` ; fin de `wsm_ai_tache_executer` ; `wsm_ai_valider` l. ~1563 ; l'horloge l. ~1790)
- Modify: schémas (`wsm_ai_taches` : `parent_id`, `profondeur`, `origine` ; `wsm_ai_sources` : `marque_id`, `magasin_id`)
- Test: `generique/backoffice/php-api/tests/e2e_fonctions.php` (section exécution)

**Interfaces:**
- Consumes: Task 4 (champs effectifs), Task 5 (`wsm_ai_mail_externe`, `wsm_ai_mail_interne` types `a_valider`, `rapport_pret`).
- Produces:
  - `wsm_ai_suites(PDO $pdo, array $firma, array $poste, array $tache, string $resultat): array` → ids des tâches suivantes créées (`apres:<fonction>` de la tâche approuvée, ou terminée sans validation) ; demande = résultat tronqué à 20000 ; profondeur parent + 1 ; refus au-delà de 5 avec ligne de journal `chaine_stop`.
  - `wsm_ai_destination(PDO $pdo, array $firma, array $poste, array $tache, string $contenu): array` → `[bool, string]` : `validation` et `connexion` = comportement actuel ; `donnees:marque|magasin` = une ligne `wsm_ai_sources` (`poste_id` 0, `marque_id`, `magasin_id` du membre ou 0, titre « <nom fonction> · <date> », type `tableau` si le contenu est un tableau Markdown ou CSV, sinon `texte`) ; `email:<modèle>` = `wsm_ai_mail_externe` au destinataire de l'action, seulement après approbation, adresse validée par `filter_var`.
  - Étape d'horloge « fonctions planifiées » : pour chaque poste actif et chaque fonction effective `planifie:<fréquence>`, une tâche par période (jour, semaine ISO, mois) au nom du propriétaire de la firma, `origine='planifie'`, sans doublon si l'horloge tourne deux fois.
- Décision du plan : un maillon de niveau `agir` passe par `a_valider` même si sa destination est `donnees` ; une tâche de niveau `lire` sans action déclenche ses suites dès qu'elle est terminée.

- [ ] **Step 1: Tests qui échouent** (moteur IA simulé comme dans `e2e_agenci.php`) : centrale d'achat, scénario d'acceptation : `releve-prix` (`planifie:quotidien`, `donnees:marque`) → l'horloge crée 1 tâche, deux passages le même jour n'en créent qu'une, le résultat finit dans `wsm_ai_sources` avec `marque_id` ; `volume-fournisseurs` (`agir`, `email:fournisseur`) → `a_valider`, rien d'envoyé avant approbation, un e-mail externe après ; `informer-magasins` `apres:valider-offre` → créée à l'approbation de `valider-offre`, pas au refus ; chaîne arrêtée à la profondeur 5 ; budget épuisé au 2e maillon → pas de tâche créée, journal `chaine_stop`, aucune tâche `en_cours` restante (Review Focus 3) ; tâche planifiée qui arrive en `a_valider` → e-mail interne `a_valider` aux valideurs ; destinataire invalide → refus clair, rien d'envoyé ; résultats (tâche 3) : `compte=toujours` compte une refusée comme terminée.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter.**
- [ ] **Step 4: Relancer** `e2e_fonctions.php`, `e2e_reglages.php`, `e2e_mails_marque.php`, `e2e_agenci.php`, `e2e_marques.php`.
- [ ] **Step 5: Commit** `feat(trooper): fonctions planifiées, enchaînées et destinations`.

### Task 7: Community manager, conformité à la charte avant publication

**Files:**
- Modify: `webshops/trooper-agents/agenci/agenci.json` (community-manager : fonction `conformite` « Vérifier la conformité à la charte », `classification`, `lire` ; `controle: "charte"` sur `posts` et `publier`), textes de l'agent en 4 langues selon le format existant du fichier
- Modify: `generique/backoffice/php-api/agenci.php` (après le résultat d'une fonction `controle=charte`, avant `a_valider`)
- Modify: `generique/trooper/pages/` (écran de validation : liste des écarts), traductions pl, en, nl
- Test: `generique/backoffice/php-api/tests/e2e_fonctions.php` (section conformité)

**Interfaces:**
- Consumes: Task 4 (`controle`), le socle (charte : palette, logo officiel, typographies, ton, mots à éviter, hashtags ; médias).
- Produces:
  - `wsm_ai_conformite(PDO $pdo, array $firma, array $poste, array $action): array` → `['conforme' => bool, 'ecarts' => string[], 'credits' => int]` ; un appel au modèle `classification` avec la charte et le texte du post ; les images de la médiathèque citées par l'action (`action['medias']`, ids) sont jointes en blocs image ; sortie JSON stricte, une réponse illisible = non conforme avec l'écart « vérification impossible ».
  - Boucle : non conforme → la tâche est refaite une fois avec les écarts en consigne ; encore non conforme → présentée en `a_valider` avec `action['ecarts']`. Les crédits de la vérification sont comptés sur le poste.

- [ ] **Step 1: Tests qui échouent** (modèle simulé) : post conforme → `a_valider` sans écarts, 1 vérification ; post non conforme puis conforme → refait une fois, présenté sans écarts ; deux fois non conforme → présenté avec les écarts, jamais publié sans validation ; marque sans charte → vérification sautée, rien de bloqué ; une fonction sans `controle` → aucun appel de vérification ; l'écran client de validation affiche les écarts dans les 4 langues ; agenci.json reste valide et `wsm_ai_definitions_import` passe.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter.**
- [ ] **Step 4: Relancer** `e2e_fonctions.php`, `e2e_agenci.php`, `e2e_vitrine_agents.php`, `agenci_lang/cles.php`.
- [ ] **Step 5: Commit** `feat(trooper): community manager, conformité à la charte avant publication`.

### Task 8: Docs, vérification complète, captures

**Files:**
- Modify: `generique/backoffice/README.md` et `generique/trooper/README.md` (sections réglages, fonctions, e-mails)
- Test: suites existantes

- [ ] **Step 1:** Relancer `e2e_reglages.php`, `e2e_fonctions.php`, `e2e_mails_marque.php`, `e2e_marques.php`, `e2e_agenci.php`, `e2e_vitrine_agents.php`, `e2e_mail.php`, `e2e_mailtr.php`, `e2e_konsola_csrf.php`, `e2e_wyglad.php`, `e2e_media.php`, `e2e_brand.php`, `e2e_galeria.php` (1 échec préexistant « en vente : exactement les trois couronnes » admis), `php agenci_lang/cles.php`, `php tools/build-ds.php --check`.
- [ ] **Step 2:** Captures (Playwright, deviceScaleFactor 2) : fiche agent console avec « Ustawienia » et « Funkcje », page `stanowisko.php` avec « Wyniki », page « Maile Trooper », un e-mail interne rendu en HTML, l'écran client de validation avec écarts en pl, fr, en, nl.
- [ ] **Step 3:** Mettre à jour les README.
- [ ] **Step 4: Commit** `docs(trooper): réglages fins, fonctions et e-mails de marque`.
