# Trooper : le commercial envoie des SMS par SMSAPI (envoi seul). Plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Le commercial d'un client prépare des SMS pour des contacts qui ont donné leur accord ; une personne habilitée valide ligne par ligne ; le SMS part par SMSAPI sous le nom de la marque, avec un lien de désinscription, et son coût est débité sur les crédits du mois puis sur le solde.

**Architecture:**
- Nouveau fichier `generique/backoffice/php-api/agenci_sms_commercial.php` (préfixe `wsm_ai_smsc_`), chargé par `agenci.php`. Il contient :
  - les contacts SMS d'une entreprise, leur accord et leur désinscription ;
  - le coût d'un SMS en crédits et son débit ;
  - les envois (table `wsm_ai_sms_envois`), leur exécution et la pompe de l'horloge ;
  - la fonction `envoyer-sms` du commercial dans le moteur de tâches.
- Les SMS proposés sont des appels internes `op = 'sms_envoyer'` dans `action_json.appels`, validés ligne par ligne comme les posts Facebook (`retenus[]`), mais traités par `wsm_ai_valider` lui-même (le membre qui valide sert au contrôle de l'essai), jamais par `wsm_ai_api_executer_proposes`.
- L'envoi passe par `wsm_sms_send_raw` (smsapi.php), qui reçoit un expéditeur facultatif.

**Tech Stack:** PHP 8.3 sans framework, MySQL et SQLite (`wsm_ai_*`), API SMSAPI (transport injectable `wsm_sms_transport`, heure injectable `wsm_sms_teraz`), API Claude (profil `redaction`, transport `wsm_ai_transport`), espace client `/trooper/` en pl, fr, en, nl, console en polonais, tests e2e PHP en CLI.

**Spec:** `docs/superpowers/specs/2026-12-04-trooper-sms-commercial-smsapi-design.md`

## Global Constraints

- **Langues :**
  - L'espace client parle pl, fr, en, nl via `t()` / `wsm_ai_t()`, avec des clés littérales seulement.
  - `php generique/backoffice/php-api/agenci_lang/cles.php` doit afficher 0 manquante et 0 en trop pour pl, en et nl.
  - La console reste en polonais, sans `t()`.
  - Aucune « — » dans le texte visible (pages, SMS, console).
- **Tables :**
  - Préfixe `wsm_ai_`, déclarées dans `schema/webshop_mrszoko.mysql.sql` ET `schema/webshop_mrszoko.sqlite.sql`.
  - Sur une base existante : créées et complétées par `wsm_ai_pret()` (via une fonction `wsm_ai_smsc_pret`, comme `wsm_ai_fb_pret`).
- **Données personnelles :**
  - Un numéro n'apparaît jamais en clair dans le journal (`wsm_ai_tel_masque`), ni dans un prompt envoyé au modèle.
  - Le modèle ne reçoit ni le nom ni le numéro d'un contact : seulement une référence `C1…C20`, sa langue et le nom de son magasin. Le nom est remis par le serveur à la place de `{nom}`.
  - L'export (`wsm_ai_export`) et la purge (`wsm_ai_purger`) couvrent les contacts et les envois.
  - Le jeton SMSAPI n'apparaît jamais dans une page, un journal ou un export.
- **Valeurs fixes :**
  - `WSM_AI_SMSC_MAX_CONTACTS = 20` contacts par tâche.
  - `WSM_AI_SMSC_MAX_PARTIES = 2` parties SMS par message, ligne STOP comprise.
  - Heures d'envoi : `wsm_sms_godziny_ok()` (8 h à 21 h, Varsovie). Hors des heures, la ligne attend.
  - Une ligne en attente depuis plus de `WSM_SMS_AGE_J` (3) jours passe `echec`.
  - Identifiant d'envoi SMSAPI : `idx = 'trsms' . <id de la ligne wsm_ai_sms_envois>`, avec `check_idx` (revue finale : préfixe propre à l'installation ajouté après `trsms`).
  - Pays : ceux de `WSM_AI_PAYS_SMS`, lus par `wsm_ai_tel($saisi, $langueInterface)`.
  - Expéditeur d'une entreprise : `/^(?=.*[A-Za-z])[A-Za-z0-9]{1,11}$/` ; vide = `wsm_sms_cfg()['nadawca']`.
  - Paramètre console `sms_partie_pln` : `[0.20, 'Koszt jednej części SMS (zł, przed marżą)', 0.01, 5]` dans `WSM_AI_PARAMS`.
  - Crédits d'une partie : `max(1, (int) ceil(sms_partie_pln / (credit_usd * usd_pln) - 1e-9))` (la marge et la TVA s'appliquent ensuite quand des crédits sont convertis en grosze, comme pour le reste).
- **Texte final d'un SMS :** `wsm_sms_ascii(texte avec {nom} remplacé) . "\nSTOP: " . wsm_ai_url('stop', ['c' => stop_code])`.
- **Textes exacts (fr) :**
  - case d'accord : « Ce contact a accepté de recevoir nos SMS » ;
  - mention de validation : « Le SMS part au nom de %s. Un lien STOP est ajouté à la fin. » ;
  - case par ligne : « Envoyer ce SMS ».
- **Statuts d'une ligne d'envoi :** `attente`, `envoye`, `echec`, `demo`. Statut affiché d'un appel non retenu : `garde`.

## Review Focus

1. **Contact désinscrit, effacé ou d'une autre entreprise entre la proposition et l'approbation** (ou `contact_id` forgé dans le formulaire) : rien ne part, la ligne est `echec` avec la raison, les autres lignes partent.
2. **Texte corrigé par le valideur** avec des lettres polonaises ou trop long : les accents sont convertis en ASCII ; au-delà de 2 parties (ligne STOP comprise), la ligne est refusée, les autres partent.
3. **Approbation à 22 h :** la ligne attend, l'horloge l'envoie après 8 h une seule fois (même `idx`), et le débit n'a lieu qu'une fois, à l'envoi réussi.
4. **Panne du compte SMSAPI** (crédit, jeton, expéditeur refusé) : la ligne reste `attente` sans débit, la panne est notée (`wsm_ai_sms_panne_noter`), l'horloge réessaie ; une erreur propre au numéro passe `echec` sans débit.
5. **Crédits du mois épuisés :** le surplus est pris sur le solde (référence `sms:<id>`), jamais au-delà ; sans solde suffisant (ou pendant l'essai), la ligne est `echec` avec la raison et rien ne part.

---

### Task 1: Contacts SMS, accord, désinscription (bibliothèque et schéma)

**Files:**
- Create: `generique/backoffice/php-api/agenci_sms_commercial.php`
- Modify: `generique/backoffice/php-api/agenci.php` (`require_once` près de `agenci_pages_fb.php` ; `wsm_ai_pret` appelle `wsm_ai_smsc_pret` ; `wsm_ai_export` ; `wsm_ai_purger`)
- Modify: les deux schémas
- Test: `generique/backoffice/php-api/tests/e2e_sms_commercial.php` (nouveau, même amorce SQLite que `tests/e2e_pages_fb.php`)

**Interfaces:**
- Produces:
  - **Table `wsm_ai_sms_contacts`** : `id`, `firma_id`, `magasin_id` (0 = aucun), `nom`, `telephone` (E.164), `langue` (`fr|pl|en|nl`), `source` (`formulaire|magasin|autre`), `accord_at`, `accord_par` (e-mail du membre), `desinscrit_at` (NULL), `desinscrit_par` (`'lien'` ou e-mail), `stop_code` (10 caractères `[A-Za-z0-9]`, index unique), `created_at`, `updated_at` ; index unique (`firma_id`, `telephone`).
  - **Colonne `wsm_ai_firmy.sms_nadawca`** (VARCHAR(11), défaut `''`) et **colonne `wsm_ai_taches.params_json`** (TEXT, défaut `''`), posées par `wsm_ensure_columns` dans `wsm_ai_smsc_pret` (et présentes dans les deux schémas).
  - `wsm_ai_smsc_pret(PDO $pdo): void` (une fois par PDO, comme `wsm_ai_sms_pret`).
  - `wsm_ai_smsc_peut(PDO $pdo, array $firma, array $membre): bool` : admin (`wsm_ai_peut($membre,'admin')`), ou `wsm_ai_peut($membre,'utiliser',$poste)` sur un poste `agent_kod = 'commercial'` de l'entreprise.
  - `wsm_ai_smsc_contacts(PDO $pdo, int $firmaId): array` : lignes avec `magasin_nom`, triées par nom.
  - `wsm_ai_smsc_contact(PDO $pdo, int $firmaId, int $id): ?array`.
  - `wsm_ai_smsc_enregistrer(PDO $pdo, array $firma, array $membre, array $in): array` renvoie `[bool, string, int $id]`. `$in` : `nom`, `telephone`, `langue`, `magasin_id`, `source`, `accord` (bool), `reinscrire` (bool), `langue_interface` (pour lire le numéro). Règles :
    - `wsm_ai_smsc_peut` requis ; `accord` obligatoire ; nom de 1 à 80 caractères ; source dans la liste ; langue dans la liste (défaut : langue de l'entreprise) ;
    - numéro lu par `wsm_ai_tel($telephone, $langue_interface)`, refus par `wsm_ai_tel_refus` ;
    - magasin : 0 ou un id de `wsm_ai_magasins($pdo, $firma)` ;
    - même numéro déjà présent et actif : met à jour nom, langue, magasin, source, et renouvelle l'accord ;
    - même numéro désinscrit : refus « Ce numéro s'est désinscrit. Cochez « Nouvel accord explicite » pour le réinscrire. » sauf si `reinscrire` ; alors `desinscrit_at` NULL et nouvel accord ;
    - journal `sms_contact_ajoute` avec le numéro masqué.
  - `wsm_ai_smsc_desinscrire(PDO $pdo, array $firma, array $membre, int $id): array` `[bool, string]` : `desinscrit_par` = e-mail du membre ; journal `sms_contact_desinscrit`.
  - `wsm_ai_smsc_effacer(PDO $pdo, array $firma, array $membre, int $id): array` `[bool, string]` : admin seulement ; efface la ligne.
  - `wsm_ai_smsc_par_code(PDO $pdo, string $code): ?array` : le contact du code (code au format exact, sinon null), avec `firma_nom`.
  - `wsm_ai_smsc_stop(PDO $pdo, string $code): ?array` : désinscrit (`desinscrit_par = 'lien'`) s'il ne l'est pas déjà ; renvoie le contact, ou null ; journal `sms_contact_desinscrit` (« par le lien »).
  - `wsm_ai_smsc_envoyable(array $contact): bool` : accord posé et pas désinscrit.

- [ ] **Step 1: Écrire les tests qui échouent :**
  - **Ajout :** un admin ajoute « Jan Kowalski », `+48 601 234 567`, accord coché : `[true, …, id]`, `telephone` = `+48601234567`, `accord_at` et `accord_par` remplis, `stop_code` de 10 caractères.
  - **Refus :** sans accord ; numéro `06 12 34 56 78` avec `langue_interface='fr'` (refus, rien d'écrit) ; pays hors liste (`+1 202 555 0100`) ; magasin d'une autre entreprise ; collaborateur sans accès au commercial.
  - **Accès :** un collaborateur qui utilise le poste commercial peut ajouter.
  - **Désinscription :** `wsm_ai_smsc_stop` avec le code : `desinscrit_at` rempli, `desinscrit_par='lien'` ; un second appel ne change rien ; un code inconnu ou de mauvais format donne null.
  - **Réinscription :** ré-ajouter le numéro désinscrit sans `reinscrire` : refus ; avec `reinscrire` et accord : actif, nouvel `accord_at`.
  - **Isolement :** l'entreprise B ne lit pas le contact de A (`wsm_ai_smsc_contact($pdo, $bId, $idA)` null) ; le même numéro peut exister dans A et dans B.
  - **Journal :** aucune ligne de `wsm_ai_journal` ne contient `601234567`.
  - **Export et purge :** `wsm_ai_export` contient `contacts_sms` (sans `stop_code`) ; après `wsm_ai_purger`, plus aucune ligne de contact pour l'entreprise.
- [ ] **Step 2: Lancer** `php generique/backoffice/php-api/tests/e2e_sms_commercial.php` : échec (fonctions inconnues).
- [ ] **Step 3: Implémenter** le fichier, les tables et colonnes dans les deux schémas, `wsm_ai_smsc_pret`, l'export (`contacts_sms`) et la purge.
- [ ] **Step 4: Relancer** `e2e_sms_commercial.php` (vert), puis `e2e_agenci.php`, `e2e_connexion_sms.php`, `e2e_pages_fb.php` : aucun recul.
- [ ] **Step 5: Commit** `feat(trooper): contacts SMS du client, accord et désinscription`.

### Task 2: Pages « Contacts SMS » et page publique de désinscription

**Files:**
- Create: `generique/trooper/pages/contacts.php`, `generique/trooper/pages/stop.php`
- Modify: `generique/trooper/index.php` (`stop` dans `TR_PUBLIQUES` et `TR_PAGES`, `contacts` dans `TR_PAGES`)
- Modify: `generique/trooper/lib.php` (`tr_menu` : entrée « Contacts SMS » dans « Travail » quand `wsm_ai_smsc_peut` ; libellés `sms_contact_ajoute`, `sms_contact_desinscrit`, `sms_envoye`, `sms_echec` dans `TR_JOURNAL`)
- Modify: `generique/backoffice/php-api/agenci_lang/{pl,en,nl}.php`
- Test: `tests/e2e_sms_commercial.php` (section pages, lecture des sources comme `e2e_pages_fb.php`)

**Interfaces:**
- Consumes: Task 1.
- Produces:
  - `contacts.php` : POST `ajouter` (`nom`, `telephone`, `langue`, `magasin`, `source`, `accord`, `reinscrire`), `desinscrire` (`id`), `effacer` (`id`, admin) ; CSRF des pages client. Liste : nom, numéro masqué (`wsm_ai_tel_masque`), magasin, langue, accord (date, membre), état (actif ou désinscrit avec la date). Accès refusé (redirection accueil) sans `wsm_ai_smsc_peut`.
  - `stop.php` (publique) : GET `?c=<code>` montre le nom de l'entreprise et un bouton ; POST désinscrit (comme `lien.php`, un antivirus qui visite le lien ne désinscrit pas). Page dans la langue du contact (`wsm_ai_langue($contact['langue'])`). Code inconnu : « Ce lien n'est pas valable. », sans rien dire d'autre. Après POST : « C'est fait : vous ne recevrez plus de SMS de %s. »

- [ ] **Step 1: Tests qui échouent** (sources) :
  - `contacts.php` appelle `wsm_ai_smsc_enregistrer`, `wsm_ai_smsc_desinscrire`, `wsm_ai_smsc_effacer`, `wsm_ai_tel_masque` et contient le texte exact « Ce contact a accepté de recevoir nos SMS » ; la case d'accord a l'attribut `required` ;
  - `contacts.php` n'affiche pas `stop_code` ;
  - `stop.php` appelle `wsm_ai_smsc_par_code` en GET et `wsm_ai_smsc_stop` seulement sous `tr_post()` ;
  - `index.php` liste `stop` dans `TR_PUBLIQUES` ;
  - les nouvelles clés existent en pl, en et nl.
- [ ] **Step 2: Lancer**, constater l'échec.
- [ ] **Step 3: Implémenter** dans le style des pages existantes (`magasins.php` pour la liste et le formulaire, `lien.php` pour la page publique).
- [ ] **Step 4: Relancer** `e2e_sms_commercial.php`, `cles.php` (0/0) et `node generique/backoffice/php-api/tests/audit_mise_en_page/audit.js --rapide --strict` (aucun recul).
- [ ] **Step 5: Commit** `feat(trooper): page Contacts SMS et désinscription par lien`.

### Task 3: Coût, envoi d'une ligne et pompe de l'horloge

**Files:**
- Modify: `generique/backoffice/php-api/smsapi.php` (`wsm_sms_send_raw(string $to, string $text, bool $raport = true, string $idx = '', string $from = '')` : `$from` non vide remplace `nadawca`)
- Modify: `generique/backoffice/php-api/agenci_sms_commercial.php`
- Modify: `generique/backoffice/php-api/agenci.php` (`WSM_AI_PARAMS['sms_partie_pln']` ; `wsm_ai_zegar` appelle la pompe et compte `sms_envoyes`)
- Modify: les deux schémas
- Test: `tests/e2e_sms_commercial.php` (section envoi), `tests/e2e_marketing*.php` ou le test SMSAPI existant (aucun recul)

**Interfaces:**
- Consumes: Task 1.
- Produces:
  - **Table `wsm_ai_sms_envois`** : `id`, `firma_id`, `poste_id`, `tache_id`, `contact_id`, `membre_id` (valideur), `texte` (texte final, ligne STOP comprise), `parties`, `credits`, `statut` (`attente|envoye|echec|demo`), `erreur`, `sid`, `created_at`, `envoye_at`.
  - `wsm_ai_smsc_credits_partie(PDO $pdo): int` (formule des contraintes globales).
  - `wsm_ai_smsc_expediteur(array $firma): string` : `sms_nadawca` s'il est valide, sinon `wsm_sms_cfg()['nadawca']`.
  - `wsm_ai_smsc_texte_final(array $contact, string $texte): string` (formule des contraintes globales ; `{nom}` remplacé par le nom du contact).
  - `wsm_ai_smsc_apercu(PDO $pdo, array $contact, string $texte): array` renvoie `['texte' => string, 'parties' => int, 'credits' => int, 'ok' => bool, 'raison' => string]` : `ok` faux si le texte est vide ou si `parties > WSM_AI_SMSC_MAX_PARTIES` (« Trop long : %s SMS, 2 au plus. »).
  - `wsm_ai_smsc_programmer(PDO $pdo, array $firma, array $membre, array $poste, int $tacheId, int $contactId, string $texte): array` renvoie `['etat' => 'envoye'|'attente'|'demo'|'echec', 'detail' => string, 'envoi_id' => int]`. Dans l'ordre :
    1. contact de cette entreprise et `wsm_ai_smsc_envoyable`, sinon `echec` (« Contact désinscrit ou introuvable. ») sans ligne écrite ;
    2. aperçu `ok`, sinon `echec` avec la raison ;
    3. pendant l'essai (`etat = 'essai'`) : le numéro du contact doit être celui du membre qui valide (`$membre['telephone']`, non vide), sinon `echec` (« Pendant l'essai, les SMS ne partent que vers votre propre portable vérifié. ») ;
    4. ligne `wsm_ai_sms_envois` écrite en `attente` ;
    5. puis `wsm_ai_smsc_envoyer_ligne`.
  - `wsm_ai_smsc_envoyer_ligne(PDO $pdo, int $envoiId): array` (même forme de retour). Ne fait rien si la ligne n'est plus `attente`. Revérifie le contact (envoyable, même entreprise). Puis :
    - démonstration (`mode_demo` de l'entreprise, ou `!wsm_sms_enabled()`) : `demo`, aucun appel SMSAPI, aucun débit ;
    - hors des heures (`!wsm_sms_godziny_ok()`) : reste `attente` (« Envoi à partir de 8 h. ») ;
    - plus vieille que 3 jours : `echec` (« Expiré : pas envoyé dans les 3 jours. ») ;
    - couverture : `wsm_ai_couverture($pdo, $firma, $poste, $credits)` ; refus : `echec` avec la raison, rien ne part ;
    - envoi `wsm_sms_send_raw($tel, $texte, false, 'trsms' . $id, wsm_ai_smsc_expediteur($firma))` ;
    - succès : `envoye`, `sid`, `envoye_at`, puis `wsm_ai_smsc_debiter` ; journal `sms_envoye` (numéro masqué) ;
    - `panne` : reste `attente`, `wsm_ai_sms_panne_noter`, aucun débit ;
    - autre erreur : `echec` (erreur sans suite de 6 chiffres, comme `wsm_ai_sms_envoyer`), journal `sms_echec`, aucun débit.
    - Le passage `attente` → autre statut se fait par `UPDATE … WHERE id = ? AND statut = 'attente'` : deux pompes simultanées n'envoient pas deux fois.
  - `wsm_ai_smsc_debiter(PDO $pdo, array $firma, array $poste, int $envoiId, int $credits): void` : sous le verrou de l'entreprise (MySQL), dans une transaction ; `wsm_ai_conso_ajouter($pdo, firma, agent_kod, 'sms', $credits, 0, 0, 0)` ; la part au-delà de `wsm_ai_budget(...)['restant']` (lu avant l'ajout) est débitée du solde en grosze (`wsm_ai_credits_en_grosze`), référence `sms:<envoiId>`, plafonnée au solde (comme `wsm_ai_conso_regler`) ; puis recharge automatique et alerte de solde comme dans `wsm_ai_conso_regler`.
  - `wsm_ai_smsc_pompe(PDO $pdo, int $max = 50): int` : envoie les lignes `attente` (les plus anciennes d'abord) ; renvoie le nombre `envoye`.

- [ ] **Step 1: Tests qui échouent** (transport `wsm_sms_transport` simulé qui note chaque appel ; `wsm_sms_teraz` fixé à 10 h puis à 22 h, heure de Varsovie ; config SMSAPI de test avec jeton et `nadawca`) :
  - **Coût :** avec `sms_partie_pln = 0.20`, `credit_usd = 0.02`, `usd_pln = 4.0` : `wsm_ai_smsc_credits_partie` = 3.
  - **Texte :** `{nom}` remplacé ; « Zażółć » devient « Zazolc » ; la fin est `"\nSTOP: "` suivie de l'URL qui contient le `stop_code` ; un texte de 400 caractères donne `ok=false`.
  - **Envoi à 10 h :** une ligne part : un seul POST `/sms.do`, `from` = expéditeur de l'entreprise s'il est réglé (sinon celui de la boutique), `idx = 'trsms<id>'`, `check_idx = 1` ; statut `envoye` ; `wsm_ai_conso` augmente des crédits de la ligne (modèle `sms`).
  - **Débordement :** crédits du mois épuisés, entreprise abonnée avec solde : le solde baisse, mouvement `sms:<id>` ; sans solde : `echec`, aucun POST.
  - **Essai :** vers un autre numéro que celui du membre : `echec`, aucun POST ; vers son propre numéro : `envoye`.
  - **22 h :** `attente`, aucun POST ; la pompe à 22 h n'envoie rien ; la pompe à 9 h le lendemain envoie une fois ; une seconde pompe n'envoie plus rien ; le débit n'a lieu qu'une fois.
  - **Panne** (réponse `{"error":103}`) : reste `attente`, aucun débit, panne notée ; **erreur de numéro** (`{"error":13}`) : `echec`, aucun débit.
  - **Désinscrit entre-temps :** une ligne `attente` dont le contact s'est désinscrit passe `echec` à la pompe, aucun POST.
  - **Démonstration :** `mode_demo` : `demo`, aucun POST, aucun débit.
  - **Expiration :** une ligne `attente` créée il y a 4 jours passe `echec`.
  - **Horloge :** `wsm_ai_zegar` à 9 h envoie une ligne en attente.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter.**
- [ ] **Step 4: Relancer** `e2e_sms_commercial.php`, `e2e_solde.php`, `e2e_connexion_sms.php`, `e2e_agenci.php`, et le test des campagnes SMS existant (`grep -l wsm_sms_send_raw tests/*.php`) : aucun recul.
- [ ] **Step 5: Commit** `feat(trooper): envoi d'un SMS du commercial, coût et horloge`.

### Task 4: La fonction « Envoyer un SMS » dans le moteur de tâches

**Files:**
- Modify: `webshops/trooper-agents/agenci/agenci.json` :
  - dans `fonctions` du `commercial` : `{"id":"envoyer-sms","nom":"Envoyer un SMS","niveau":"agir","type_tache":"redaction","connexion":null}` ;
  - noms dans `i18n.pl/en/nl.fonctions` : « Wysłanie SMS-a », « Send a text message », « Een sms versturen » ;
  - un exemple de demande en fr, pl, en et nl, au format existant (fr : « Relance par SMS les contacts choisis pour leur proposer un rendez-vous cette semaine. »).
- Modify: `generique/backoffice/php-api/agenci.php` (`wsm_ai_fonctions`, `wsm_ai_tache_creer`, `wsm_ai_tache_executer`)
- Modify: `generique/backoffice/php-api/agenci_sms_commercial.php`
- Modify: `generique/trooper/pages/agent.php` (choix des contacts quand la fonction choisie est `envoyer-sms`)
- Modify: `agenci_lang/{pl,en,nl}.php`
- Test: `tests/e2e_sms_commercial.php` (section moteur), `tests/e2e_vitrine_agents.php` (aucun recul)

**Interfaces:**
- Consumes: Tasks 1 et 3 (`wsm_ai_smsc_contact`, `wsm_ai_smsc_envoyable`, `wsm_ai_smsc_apercu`).
- Produces:
  - **Disponibilité** (`wsm_ai_fonctions`) : `envoyer-sms` a `dispo=false` et une `raison` traduite si :
    - ni SMSAPI actif (`wsm_sms_enabled()`) ni entreprise en démonstration : « Les SMS ne sont pas encore activés sur Trooper. » ;
    - aucun contact envoyable : « Ajoutez d'abord des contacts SMS, avec leur accord. ».
  - **Création** : `wsm_ai_tache_creer(..., $opts)` lit `$opts['contacts']` (ids) pour `envoyer-sms` : de 1 à 20 ids distincts, tous envoyables et de l'entreprise, sinon refus « Choisissez de 1 à 20 contacts SMS. » ; écrit `params_json = {"contacts":[ids]}`. Estimation et réservation : celles d'une tâche de rédaction (inchangées).
  - **Exécution** : `wsm_ai_tache_executer` appelle `wsm_ai_smsc_tache_executer($pdo, $t, $firma, $poste, $fn, $finir)` pour `envoyer-sms` (même contrat que `wsm_ai_fb_tache_executer`) :
    - un appel au modèle, sortie JSON schema `{messages: [{contact: string, texte: string}]}` ; le prompt système habituel (`wsm_ai_prompt_systeme`, charte comprise) plus la consigne : un SMS par contact, dans sa langue, 250 caractères au plus, `{nom}` pour le nom, ni lien ni ligne STOP, but tiré de la demande ;
    - contacts présentés `C1…Cn` (langue, magasin) ; jamais le nom ni le numéro ;
    - chaque message valide devient un appel `['api_id' => 0, 'api' => 'SMS', 'op' => 'sms_envoyer', 'methode' => 'POST', 'chemin' => '/sms', 'args' => ['contact_id' => int, 'texte' => string]]` ; un contact sans message est cité dans le rapport ;
    - `resultat` : un texte court (nombre de SMS préparés, contacts sans message) ; `action_statut = 'a_valider'` s'il y a au moins un appel, sinon `terminee` ;
    - réponse invalide ou non 200 : tâche `echouee` comme les autres tâches ;
    - crédits réglés par `wsm_ai_conso_regler` sur le coût réel du modèle.
  - **Démonstration** (mode `demo`) : aucun appel au modèle ; un texte d'exemple par contact (« Bonjour {nom}, … ») avec `args.demo = true`, marqué démonstration dans le rapport.
  - **Page `agent.php`** : quand `envoyer-sms` est disponible, une liste de cases `contacts[]` (nom, magasin, numéro masqué) des contacts envoyables, au plus 20 cochées ; le POST passe `['contacts' => …]` à `wsm_ai_tache_creer`.

- [ ] **Step 1: Tests qui échouent** (modèle simulé par `wsm_ai_transport`, entreprise abonnée avec un poste commercial actif et 3 contacts dont 1 désinscrit) :
  - **Disponibilité :** sans contact envoyable : `dispo` faux avec la raison ; SMSAPI inactif hors démo : `dispo` faux.
  - **Création :** 0 contact, 21 contacts, un contact désinscrit, un contact d'une autre entreprise : refus ; 2 contacts valides : tâche créée, `params_json` les contient.
  - **Exécution :** le modèle rend 2 messages : `a_valider`, 2 appels `sms_envoyer` avec les bons `contact_id` ; la requête envoyée au modèle ne contient ni « Jan Kowalski » ni « 601234567 » ; crédits réglés (`credits > 0`).
  - **Message pour un contact inconnu** (`C9`) : ignoré.
  - **Démonstration :** aucun appel au transport, appels `args.demo = true`.
  - **Catalogue :** `agenci.json` reste valide et `wsm_ai_definitions_import` passe.
  - **Page :** `agent.php` contient `contacts[]` et passe `contacts` à `wsm_ai_tache_creer`.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter.**
- [ ] **Step 4: Relancer** `e2e_sms_commercial.php`, `e2e_agenci.php`, `e2e_vitrine_agents.php`, `e2e_pages_fb.php`, puis `cles.php` (0/0).
- [ ] **Step 5: Commit** `feat(trooper): le commercial prépare des SMS pour ses contacts`.

### Task 5: Valider et envoyer, ligne par ligne

**Files:**
- Modify: `generique/backoffice/php-api/agenci.php` (`wsm_ai_valider`)
- Modify: `generique/trooper/pages/tache.php`
- Modify: `agenci_lang/{pl,en,nl}.php`
- Test: `tests/e2e_sms_commercial.php` (section validation)

**Interfaces:**
- Consumes: Task 3 (`wsm_ai_smsc_programmer`, `wsm_ai_smsc_apercu`, `wsm_ai_smsc_expediteur`), Task 4 (forme des appels), `wsm_ai_fb_retenus_lire` (lecture générique des cases).
- Produces:
  - **`wsm_ai_valider`**, pour les appels `sms_envoyer` :
    - pas de JSON ni de contrôle des données masquées : `$appelsEdites[$i]` est le texte corrigé (chaîne simple), qui remplace `args.texte` s'il n'est pas vide ;
    - `$retenus === null` vaut `[]` quand la tâche a des appels `sms_envoyer` (jamais « tout » par oubli) ;
    - les appels non retenus reçoivent `['ok' => true, 'code' => 0, 'detail' => 'Gardé', 'etat' => 'garde']` ;
    - les appels retenus passent par `wsm_ai_smsc_programmer` (avec le membre qui valide), jamais par `wsm_ai_api_executer_proposes` ; résultat `['api' => 'SMS', 'methode' => 'POST', 'chemin' => '/sms', 'code' => 0, 'ok' => etat ≠ 'echec', 'detail' => detail, 'etat' => etat]` ;
    - un appel en démonstration (`args.demo`) donne `demo` sans rien envoyer ;
    - message : « Approuvé : %s SMS envoyé(s), %s en attente (à partir de 8 h), %s gardé(s). » plus « Voir le détail des échecs ci-dessous. » s'il y a un échec ;
    - `action_statut` : `executee` si aucun échec, sinon `echec_partiel` (comme aujourd'hui).
  - **Écran `tache.php`**, pour chaque appel `sms_envoyer` :
    - nom du contact et numéro masqué (lus en base au rendu, pas dans `args`) ;
    - case `retenus[]` cochée par défaut, « Envoyer ce SMS » ;
    - `textarea name="args[i]"` avec le texte (pas de JSON) ;
    - nombre de parties et crédits de `wsm_ai_smsc_apercu` ;
    - une fois, la mention exacte « Le SMS part au nom de %s. Un lien STOP est ajouté à la fin. » avec `wsm_ai_smsc_expediteur` ;
    - après exécution : l'état de chaque ligne (envoyé, en attente, démonstration, gardé, échec avec la raison).
  - Le POST de `tache.php` lit `retenus` pour les tâches qui ont des appels `fb_supprimer` OU `sms_envoyer`.

- [ ] **Step 1: Tests qui échouent** (SMSAPI simulé, 10 h) :
  - **Approbations :** `retenus=[0]` sur 2 lignes : un seul POST, ligne 0 `envoye`, ligne 1 `garde` ; `retenus` absent (null) : aucun POST ; refus : aucun POST.
  - **Correction :** texte corrigé « Bonjour {nom}, à demain ! » : le POST porte « Bonjour Jan Kowalski, a demain ! » suivi de la ligne STOP ; texte corrigé de 400 caractères : cette ligne `echec`, l'autre part.
  - **Contrôles :** contact désinscrit entre la proposition et l'approbation : `echec`, aucun POST pour lui ; `args.contact_id` forgé vers un contact d'une autre entreprise : `echec`, aucun POST.
  - **22 h :** approbation : `attente`, message « en attente », aucun POST.
  - **Écran `tache.php`** (sources) : `retenus[]`, la mention exacte, `wsm_ai_smsc_apercu`, `wsm_ai_tel_masque`, et pas de `json_encode` pour les appels `sms_envoyer`.
  - **Non-régression :** les tests de validation Facebook (`e2e_pages_fb.php`) restent verts.
- [ ] **Step 2: Lancer**, échec.
- [ ] **Step 3: Implémenter.**
- [ ] **Step 4: Relancer** `e2e_sms_commercial.php`, `e2e_pages_fb.php`, `e2e_agenci.php`, `e2e_reglages.php`, puis `cles.php` (0/0).
- [ ] **Step 5: Commit** `feat(trooper): valider et envoyer les SMS du commercial`.

### Task 6: Console, documentation, vérification complète

**Files:**
- Modify: `generique/backoffice/firmy.php` :
  - fiche entreprise : champ « Nadawca SMS » (POST `sms_nadawca`, validé par la règle des contraintes globales, vide autorisé), avec l'aide « Wpisz dopiero po zatwierdzeniu nazwy w SMSAPI. Puste = nadawca sklepu. » ; journal `sms_nadawca` ;
  - tableau du solde : la référence `sms:<id>` s'affiche « SMS nr <id> » ;
  - le nombre de contacts SMS (actifs / wypisani) et d'envois du mois.
- Modify: `generique/backoffice/php-api/agenci_sms_commercial.php` (`wsm_ai_smsc_nadawca_zapisz(PDO $pdo, int $firmaId, string $nadawca, string $kto): array` `[bool, string]`)
- Modify: `generique/trooper/README.md` (section « SMS du commercial ») et `generique/backoffice/php-api/README.md` si les fichiers y sont listés
- Test: suites existantes

- [ ] **Step 1:** Tests dans `e2e_sms_commercial.php` : `wsm_ai_smsc_nadawca_zapisz` accepte `AtelierBy`, refuse `Atelier By!` et `123456`, accepte `''` ; `firmy.php` appelle `wsm_ai_smsc_nadawca_zapisz` et contient `sms:`. Puis implémenter, avec `h()` sur chaque valeur affichée.
- [ ] **Step 2:** README : qui ajoute un contact et comment l'accord est gardé, la désinscription, le choix des contacts dans la tâche, la validation ligne par ligne, les heures, le coût (paramètre `sms_partie_pln`), l'expéditeur par entreprise, la démonstration et l'essai, les limites (pas de réception, pas de masse, 20 contacts, 2 parties).
- [ ] **Step 3:** Relancer `e2e_sms_commercial`, `e2e_pages_fb`, `e2e_agenci`, `e2e_marques`, `e2e_solde`, `e2e_reglages`, `e2e_vitrine_agents`, `e2e_konsola_csrf`, `e2e_connexion_sms`, `cles.php`, puis l'audit de mise en page `--rapide --strict`.
- [ ] **Step 4: Commit** `docs(trooper): SMS du commercial`.
