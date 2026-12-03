# Trooper : connexion par code SMS, plan d'exécution

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** l'espace client `/trooper/` s'ouvre avec un numéro de portable et un code de 6 chiffres reçu par SMS, à la place du lien envoyé par e-mail.

**Architecture:** une petite bibliothèque `agenci_sms.php` (codes hachés, freins, envoi par le compte SMSAPI de la boutique via `wsm_sms_send_raw`) ; le numéro vit sur chaque ligne de `wsm_ai_membres` (`telephone`). Une session « par téléphone » voit exactement les lignes de membre qui portent ce numéro ; une session ouverte par un lien e-mail (ancien membre, invitation) ne mène plus qu'à l'écran « Ajoutez votre portable ». Si SMSAPI n'est pas réglé, tout reste comme aujourd'hui (lien e-mail).

**Tech Stack:** PHP 8.3 sans framework, SQLite/MySQL (`wsm_ai_pret`, `wsm_ensure_columns`), tests `php tests/e2e_*.php`, audit Playwright `tests/audit_mise_en_page/audit.js`.

**Spec:** `docs/superpowers/specs/2026-12-03-trooper-connexion-sms-design.md`

## Global Constraints

- Code valable 300 s, 5 essais par code ; au plus 3 codes par numéro par 900 s, 10 envois par IP par 3600 s, 20 vérifications par IP par 900 s.
- Code : `sprintf('%06d', random_int(0, 999999))`, jamais stocké en clair (`hash('sha256', but|telephone|email|code)`), comparé par `hash_equals`, ligne supprimée après succès.
- Même réponse à l'écran que le numéro soit connu ou non (connexion).
- SMS en ASCII, dans la langue du membre (fr, pl, en, nl) : fr `Trooper : votre code 123456, valable 5 min` ; pl `Trooper: Twoj kod 123456, wazny 5 min` ; en `Trooper: your code 123456, valid 5 min` ; nl `Trooper: uw code 123456, 5 min geldig`. Payé par Trooper, jamais débité du solde du client.
- Numéros au format E.164 par `wsm_mkt_phone` (celui qu'utilise `wsm_sms_send_raw`).
- Repli : si `wsm_sms_enabled()` est faux, connexion par lien e-mail exactement comme aujourd'hui, et la console (firmy.php) affiche une alerte.
- 4 langues dans l'espace client : chaque nouvelle clé `t()` est traduite dans `agenci_lang/{pl,en,nl}.php` ; `php generique/backoffice/php-api/agenci_lang/cles.php` doit rendre 0 manquante, 0 en trop.
- Aucun « — » (U+2014) dans les textes visibles ; un seul bouton jaune (`btn primaire`) par page ; console en polonais ; CSRF sur chaque formulaire (déjà vérifié par `index.php` pour tout POST de l'espace client).
- Pas de mot de passe, pas de Twilio, la console Trooper ne change pas de mode de connexion.
- La durée de la session ne change pas (cookie de session navigateur).

## Review Focus

1. **Adresse e-mail usurpée à l'essai** : quelqu'un ouvre un essai avec l'adresse d'un autre et son propre numéro. Il ne doit voir AUCUNE autre entreprise où cette adresse est (ou sera) membre ou invitée. Test dans la tâche 1 (`firmy_du_tel` ne renvoie que les lignes portant le numéro) et la tâche 3.
2. **Invitation reçue par un membre qui a déjà un numéro** : la ligne invitée (sans numéro) n'apparaît pas dans sa session par téléphone tant qu'il n'a pas ouvert le lien e-mail puis saisi son portable et le code ; une fois fait, elle apparaît. Test tâche 1 (`tel_poser_email` ne remplit que les lignes vides) et tâche 2 (parcours HTTP).
3. **Numéro saisi de mille façons** (`600 100 200`, `+48600100200`, `0048…`, fixe, lettres) : normalisé ou refusé proprement, jamais de SMS vers un numéro invalide. Test tâche 1.
4. **Lien e-mail ancien encore en poche** après l'enregistrement du numéro : il n'ouvre plus rien (sauf s'il reste une ligne sans numéro pour cette adresse, qui mène alors à « Ajoutez votre portable »). Test tâche 1 (`wsm_ai_lien_permis`) et tâche 2.
5. **SMSAPI en panne ou non réglé** : personne n'est enfermé dehors (repli e-mail quand non réglé ; message clair « SMS indisponible, réessayez » quand l'envoi échoue, et la ligne de code est supprimée). Test tâche 1.

---

### Task 1: Bibliothèque des codes SMS et numéro des membres

**Files:**
- Create: `generique/backoffice/php-api/agenci_sms.php`
- Modify: `generique/backoffice/php-api/agenci.php` (require_once près de `agenci_solde.php` l.39 ; `wsm_ai_pret` pour les colonnes et tables ; `wsm_ai_connexion_demander` l.682)
- Modify: `generique/backoffice/php-api/schema/webshop_mrszoko.sqlite.sql`, `…mysql.sql` (colonne `telephone`, index, deux tables)
- Test: `generique/backoffice/php-api/tests/e2e_connexion_sms.php`

**Interfaces:**
- Produces (toutes dans `agenci_sms.php`) :
  - Constantes `WSM_AI_CODE_SEC = 300`, `WSM_AI_CODE_ESSAIS = 5`, `WSM_AI_LIMITE_SMS_TEL = [3, 900]`, `WSM_AI_LIMITE_SMS_IP = [10, 3600]`, `WSM_AI_LIMITE_CODE_IP = [20, 900]`.
  - `wsm_ai_sms_actif(): bool` : `wsm_sms_enabled()`.
  - `wsm_ai_tel(string $saisi): string` : E.164 par `wsm_mkt_phone`, `''` si invalide.
  - `wsm_ai_tel_masque(string $e164): string` : `'•••'` si moins de 7 caractères, sinon `substr(0,3) . ' ••• ••' . substr(-3)`.
  - `wsm_ai_code_envoyer(PDO $pdo, string $but, string $tel, string $email, int $firmaId, string $ip, string $langue = 'fr'): string` → `'ok'|'tel'|'limit'|'sms'`. `$but` ∈ `connexion`, `essai`, `portable`, `changer`. Ordre : frein IP, normalisation (`'tel'`), frein numéro, puis : pour `connexion`, si `wsm_ai_firmy_du_tel` est vide, rend `'ok'` sans rien envoyer ; sinon supprime l'ancienne ligne (but, telephone, email), insère la nouvelle, envoie par `wsm_ai_sms_envoyer`, et en cas d'échec supprime la ligne et rend `'sms'`.
  - `wsm_ai_code_verifier(PDO $pdo, string $but, string $tel, string $email, string $code, string $ip): array` → `['wynik' => 'ok'|'zly'|'stary'|'limit', 'firma' => int]` ; frein IP d'abord (`'limit'`), format `/^\d{6}$/` sinon `'zly'`, ligne absente ou expirée `'stary'`, `essais >= 5` `'limit'`, essai compté AVANT la comparaison, ligne supprimée au succès ; `firma` = `firma_id` de la ligne.
  - `wsm_ai_sms_envoyer(string $tel, string $texte): bool` : si `getenv('WSM_AI_SMS_FICHIER')` est non vide, ajoute `$tel . "\t" . $texte . "\n"` à ce fichier et rend true (crochet de test, jamais réglé en production) ; sinon `wsm_sms_send_raw($tel, $texte, false)['ok']`.
  - `wsm_ai_sms_texte(string $code, string $langue): string` : les 4 textes des Global Constraints, puis, si l'hôte de `wsm_config()['shop_url']` est un nom de domaine valide, `"\n\n@<hôte> #<code>"` (remplissage automatique iPhone).
  - `wsm_ai_sms_frein(PDO $pdo, string $sorte, string $cle, array $limite, bool $compter = true): bool` : fenêtre glissante sur `wsm_ai_sms_freins`, purge des lignes de plus de 24 h ; true = refusé.
  - `wsm_ai_firmy_du_tel(PDO $pdo, string $tel): array` : même forme que `wsm_ai_firmy_de` (`f.*, m.role AS m_role, m.id AS m_id`) plus `m.email AS m_email`, lignes `m.telephone = ? AND m.statut <> 'desactive' AND f.donnees <> 'supprimees'`, triées par `f.nom`.
  - `wsm_ai_tel_poser_email(PDO $pdo, string $email, string $tel): int` : `UPDATE … SET telephone = ? WHERE email = ? AND telephone = '' AND statut <> 'desactive'` ; rend le nombre de lignes.
  - `wsm_ai_tel_changer(PDO $pdo, string $ancien, string $nouveau): int`.
  - `wsm_ai_email_sans_tel(PDO $pdo, string $email): bool` : au moins une ligne non désactivée de cette adresse sans numéro.
  - `wsm_ai_lien_permis(PDO $pdo, string $email): bool` : `!wsm_ai_sms_actif() || wsm_ai_email_sans_tel($pdo, $email)`.
  - `wsm_ai_membres_connectes_tel(PDO $pdo, string $tel): void` : `statut='actif', last_login` sur les lignes non désactivées portant ce numéro.
  - `wsm_ai_membre_tel_effacer(PDO $pdo, array $firma, array $par, int $id): array` → `[bool, string]` ; mêmes droits que `wsm_ai_membre_desactiver` (admin requis, jamais le propriétaire, un admin seulement par le propriétaire, pas soi-même) ; n'efface que la ligne de cette entreprise.
- Schéma : `wsm_ai_membres.telephone TEXT NOT NULL DEFAULT ''` (MySQL `VARCHAR(20) NOT NULL DEFAULT ''`), index `ix_wsm_ai_membres_tel (telephone)` ; table `wsm_ai_codes_sms (id PK, but, telephone, email DEFAULT '', firma_id INTEGER DEFAULT 0, hash, expire INTEGER, essais INTEGER DEFAULT 0, created_at)` avec `UNIQUE (but, telephone, email)` ; table `wsm_ai_sms_freins (id PK, sorte, cle, quand INTEGER)` indexée `(sorte, cle, quand)`. Les deux chemins : fichiers de schéma ET `wsm_ai_pret` (`wsm_ensure_columns` pour la colonne, `CREATE TABLE IF NOT EXISTS` pour les tables, comme le fait déjà `wsm_ai_pret` pour les autres).
- `wsm_ai_connexion_demander` : si `!wsm_ai_lien_permis($pdo, $email)`, rend le même message générique sans créer de jeton ni envoyer de mail.

- [ ] **Step 1: Write the failing test** `tests/e2e_connexion_sms.php`, même montage que `e2e_agenci.php` (SQLite temporaire, `wsm_config_overlay` avec `smsapi => ['token'=>'t','nadawca'=>'Trooper']` et `shop_url => 'https://trooper.test/shop'`, `putenv('WSM_AI_SMS_FICHIER=<tmp>')`, mails capturés par `wsm_mail_transport`). Un helper `$dernier_code($tel)` lit le dernier code du fichier. Assertions :
  - `wsm_ai_tel('600 100 200') === '+48600100200'`, `wsm_ai_tel('0048600100200') === '+48600100200'`, `wsm_ai_tel('+48221234567') === ''` (fixe), `wsm_ai_tel('abc') === ''` ; `wsm_ai_tel_masque('+48600100200') === '+48 ••• ••200'`.
  - Connexion d'un numéro inconnu : `'ok'`, fichier SMS inchangé.
  - Firme A (propriétaire a@x.test), `tel_poser_email('a@x.test','+48600100200')` = 1 ; `code_envoyer('connexion', …)` = `'ok'`, le SMS contient `Trooper : votre code` et `@trooper.test #` ; `code_verifier` avec un mauvais code = `'zly'`, avec le bon = `'ok'`, une seconde fois = `'stary'`.
  - 5 mauvais codes puis le bon = `'limit'`.
  - 4ᵉ envoi au même numéro dans le quart d'heure = `'limit'` ; 11ᵉ envoi depuis la même IP (numéros différents) = `'limit'`.
  - Code expiré (ligne `expire` forcée dans le passé) = `'stary'`.
  - Texte pl/en/nl exact pour `wsm_ai_sms_texte('123456', 'pl'|'en'|'nl')` (sans la ligne `@hôte` quand `shop_url` n'a pas de domaine valide).
  - Échec d'envoi (variable d'environnement vidée et `wsm_sms_transport` qui rend une erreur 500) : `'sms'` et aucune ligne restante dans `wsm_ai_codes_sms`.
  - Usurpation : b@x.test collaborateur sans numéro de la firme A ; une firme B créée par `wsm_ai_firma_creer` pour b@x.test avec numéro +48600999999 posé sur la seule ligne de B → `firmy_du_tel('+48600999999')` ne contient que B.
  - `tel_poser_email` ne remplace jamais un numéro déjà posé ; `wsm_ai_lien_permis('a@x.test')` = false une fois toutes ses lignes numérotées, true si une nouvelle ligne invitée sans numéro existe.
  - `wsm_ai_connexion_demander($pdo, 'a@x.test', ip)` sans ligne vide : `ok` true, aucun mail envoyé.
  - `membre_tel_effacer` : un collaborateur refusé ; l'admin efface un collaborateur (seule la ligne de cette firme est vidée) ; personne n'efface le propriétaire.
  - `wsm_sms_enabled()` faux (overlay `token => ''`) → `wsm_ai_lien_permis` = true.
- [ ] **Step 2: Run** `php generique/backoffice/php-api/tests/e2e_connexion_sms.php` → échec (fonctions absentes).
- [ ] **Step 3: Implement** `agenci_sms.php`, schéma, `wsm_ai_pret`, garde dans `wsm_ai_connexion_demander`.
- [ ] **Step 4: Run** le test → tout passe ; `php tests/e2e_agenci.php` et `php tests/e2e_marques.php` passent encore.
- [ ] **Step 5: Commit** `feat(trooper): codes SMS et numéro des membres`.

### Task 2: Connexion par numéro, page du code, « Ajoutez votre portable »

**Files:**
- Modify: `generique/trooper/lib.php` (`tr_ouvrir_session` l.183, `tr_ctx` l.152, nouveau `tr_entree`, nouveau `tr_code_attendre`, lien « Mon portable » près de « Se déconnecter » l.354)
- Modify: `generique/trooper/index.php` (pages `code` et `portable`, garde)
- Modify: `generique/trooper/pages/connexion.php`, `lien.php`, `choisir.php`, `rejoindre.php`
- Create: `generique/trooper/pages/code.php`, `generique/trooper/pages/portable.php`
- Modify: `generique/backoffice/php-api/agenci_lang/{pl,en,nl}.php`
- Test: `generique/backoffice/php-api/tests/e2e_connexion_sms_http.php`

**Interfaces:**
- Consumes: tout le bloc Produces de la tâche 1.
- Produces :
  - `$_SESSION['tr'] = ['email' => string, 'tel' => string, 'firma' => int, 'at' => int]` ; `tr_ouvrir_session(string $email, int $firmaId = 0, string $tel = ''): void`.
  - `tr_ctx()` gagne la clé `'tel'` (string). Session par téléphone (`tel !== ''`) : `firmy = wsm_ai_firmy_du_tel($pdo, $tel)` ; l'entreprise choisie doit figurer dans cette liste, et `email` = son `m_email`, `membre = wsm_ai_membre($pdo, firma, m_email)`. Session par e-mail : comme aujourd'hui.
  - `tr_entree(PDO $pdo, array $firmy, string $email, string $tel, string $but): never` : choisit l'entreprise et redirige, avec la logique actuelle de `lien.php` (essai → firme `en_attente` du propriétaire ; une seule → elle ; sinon `choisir` ; puis `admin` ou `accueil`). `lien.php` et `code.php` l'appellent.
  - `tr_code_attendre(string $but, string $tel, string $email = '', int $firmaId = 0): never` : range `$_SESSION['tr_code'] = [but, tel, email, firma, at]` et redirige vers `code`. Tâche 3 l'utilise.
  - Pages : `connexion` (publique), `code` (publique), `portable` (session requise, exemptée du choix d'entreprise).
- Comportement :
  - **Garde (index.php)** : SMS actif + session par e-mail (`tel === ''`, pas support) + page non publique autre que `portable` et `sortie` → redirection vers `portable`. `code` et `portable` s'ajoutent à `TR_PAGES` ; `code` à `TR_PUBLIQUES`.
  - **connexion** : SMS actif → champ « Numéro de portable » (`type="tel"`, `autocomplete="tel"`, `inputmode="tel"`), bouton « Recevoir mon code » ; `'tel'` → erreur « Numéro de portable invalide. » ; `'limit'` → « Trop de demandes. Réessayez dans quelques minutes. » ; `'sms'` → « L'envoi du SMS a échoué. Réessayez dans un instant. » ; `'ok'` → `tr_code_attendre('connexion', $tel)`. Un petit lien « Pas encore de portable enregistré ? Recevoir un lien par e-mail » (`?par=email`) montre le formulaire e-mail actuel. SMS inactif → page actuelle inchangée.
  - **code** : sans `tr_code` en session (ou vieux de plus de 10 min) → redirection `connexion`. Montre « Saisissez le code envoyé au %s » avec le numéro masqué, champ `inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6"`, bouton « Valider » ; un second formulaire « Renvoyer le code » (bouton non jaune) et un lien « Changer de numéro » (vers `connexion` ou `portable` selon le but, `essai` pour l'essai). Après `'ok'` : `unset($_SESSION['tr_code'])` puis selon le but :
    - `connexion` : `wsm_ai_membres_connectes_tel`, `tr_entree($pdo, firmy_du_tel, '', $tel, 'connexion')` (si la liste est vide : session ouverte sans entreprise, message « Aucun espace Trooper n'est relié à ce numéro. »).
    - `portable` (session e-mail) : `wsm_ai_tel_poser_email(email, tel)`, `wsm_ai_membres_connectes_tel`, puis `tr_entree` sur `firmy_du_tel`.
    - `changer` (session téléphone) : `wsm_ai_tel_changer(ancien, nouveau)` puis session sur le nouveau numéro, retour `accueil` avec « Votre numéro est enregistré. ».
    - `essai` : laissé à la tâche 3 (la branche appelle une fonction de la tâche 3 ; la tâche 2 prévoit le `match` et une branche `essai` qui redirige vers `connexion` en attendant).
    - `'zly'` → « Code incorrect. » ; `'stary'` → « Ce code a expiré. Demandez-en un nouveau. » ; `'limit'` → « Trop d'essais. Demandez un nouveau code. ».
  - **portable** : session e-mail → titre « Ajoutez votre portable », texte « Désormais, Trooper s'ouvre avec un code reçu par SMS. Saisissez votre numéro de portable : nous y envoyons un code. » ; session téléphone → titre « Changer de numéro », numéro actuel masqué. POST → `wsm_ai_code_envoyer('portable'|'changer', $tel, $email, 0, ip, langue)` puis `tr_code_attendre`. Pour `changer`, refuser le même numéro.
  - **lien.php** : support inchangé ; sinon, si `!wsm_ai_lien_permis($pdo, $email)` → `tr_aller('connexion', [], t('Votre espace s\'ouvre maintenant avec votre numéro de portable.'), 'info')` sans ouvrir de session ; sinon comportement actuel via `tr_entree` (la garde enverra ensuite vers `portable`).
  - **rejoindre.php** : après `wsm_ai_rattacher`, si la ligne du membre dans cette entreprise a un numéro et que le SMS est actif → `tr_aller('connexion', [], <message du rattachement> . ' ' . t('Connectez-vous avec votre numéro de portable.'))` ; sinon comportement actuel.
  - **choisir.php** : en session par téléphone, choisir une entreprise de `firmy` règle aussi `$_SESSION['tr']['email']` sur son `m_email`.
  - **Mon portable** : lien vers `portable` à côté de « Se déconnecter » quand le SMS est actif.

- [ ] **Step 1: Write the failing test** `tests/e2e_connexion_sms_http.php` : base SQLite semée comme dans `tests/audit_mise_en_page/seed.php` (ou en l'appelant), serveur `php -S 127.0.0.1:<port libre>` avec `tests/audit_mise_en_page/router.php`, variables `WSM_SQLITE_PATH`, `WSM_DB_ENGINE=sqlite`, `WSM_DATA_DIR`, `WSM_MEDIA_DIR`, `WSM_DESIGN_SYSTEM=trooper-agents`, `WSM_AI_SMS_FICHIER`, et la configuration SMSAPI de test (`WSM_SMSAPI_TOKEN`/`WSM_SMSAPI_NADAWCA` ou le nom réel des variables lu dans `config.php`). Client HTTP en PHP (`file_get_contents` + contexte, ou `curl_*` avec un fichier de cookies, sans `-k`), qui lit le jeton `_csrf` dans chaque page. Parcours :
  - Ancien membre sans numéro : lien e-mail (jeton par `seed.php jeton`) → `accueil` redirige vers `portable` ; numéro + code du fichier → arrivée dans l'espace ; le même lien e-mail rejoué (nouveau jeton) → redirection `connexion` avec le message « … avec votre numéro de portable. ».
  - Connexion par numéro : `connexion` → `code` affiche le numéro masqué ; mauvais code → « Code incorrect. » ; bon code → espace ouvert.
  - Numéro inconnu : même page `code`, même texte, aucun SMS dans le fichier.
  - Ligne invitée sans numéro (seconde entreprise) : absente de `choisir` en session téléphone ; après lien d'invitation + `portable` + code, présente.
  - Changer de numéro : `portable` en session téléphone → code reçu au nouveau numéro → l'ancien numéro ne connecte plus.
- [ ] **Step 2: Run** `php generique/backoffice/php-api/tests/e2e_connexion_sms_http.php` → échec.
- [ ] **Step 3: Implement** lib.php, index.php, les pages et les traductions pl/en/nl de chaque nouvelle clé.
- [ ] **Step 4: Run** les deux tests de connexion SMS, `e2e_agenci.php`, `e2e_marques.php`, `e2e_vitrine_agents.php`, `php generique/backoffice/php-api/agenci_lang/cles.php` → tout passe, 0/0.
- [ ] **Step 5: Commit** `feat(trooper): connexion par numéro de portable et code SMS`.

### Task 3: Essai ouvert par le code SMS

**Files:**
- Modify: `generique/backoffice/php-api/agenci.php` (`wsm_ai_essai_inscrire` l.709)
- Modify: `generique/trooper/pages/essai.php`, `generique/trooper/pages/code.php` (branche `essai`)
- Modify: `agenci_lang/{pl,en,nl}.php`
- Test: `tests/e2e_connexion_sms.php` (bloc essai), `tests/e2e_connexion_sms_http.php` (parcours essai)

**Interfaces:**
- Consumes: `wsm_ai_code_envoyer`, `wsm_ai_code_verifier`, `tr_code_attendre`, `tr_entree` (tâches 1 et 2).
- Produces :
  - `wsm_ai_essai_inscrire(PDO $pdo, array $in, string $ip): array` rend désormais `[bool ok, string msg, ?string secours, ?array code]` ; `code = ['tel' => e164, 'email' => string, 'firma' => int]` quand un SMS a été envoyé. `$in['telephone']` est obligatoire quand le SMS est actif (« Numéro de portable invalide. » sinon) ; le SMS inactif garde l'envoi du lien actuel (4ᵉ élément null).
  - Avec SMS : après création de l'entreprise (`en_attente`, ligne propriétaire sans numéro), `wsm_ai_code_envoyer($pdo, 'essai', $tel, $email, $firmaId, $ip, 'fr')` ; `'limit'`/`'sms'` → message d'erreur, l'entreprise reste `en_attente` (un nouvel envoi du formulaire pour la même adresse passe par le chemin « adresse déjà propriétaire », qui doit alors renvoyer un code au numéro saisi pour l'entreprise `en_attente` existante si sa ligne propriétaire n'a pas encore de numéro, au lieu d'un lien).
  - `wsm_ai_essai_confirmer(PDO $pdo, int $firmaId, string $email, string $tel): bool` : pose le numéro sur la seule ligne propriétaire de cette entreprise (`firma_id = ? AND email = ? AND role = 'proprietaire' AND telephone = ''`), la passe `actif` avec `last_login`, rend true si une ligne a changé.
  - Branche `essai` de `code.php` : `wsm_ai_essai_confirmer`, puis `tr_entree($pdo, firmy_du_tel($tel), '', $tel, 'essai')` (→ page `admin`, « Bienvenue sur Trooper. »).
- Page essai : champ « Numéro de portable » (`type="tel"`, requis quand le SMS est actif) sous l'e-mail ; bouton « Recevoir mon code » (SMS actif) ou l'actuel « Recevoir mon lien de confirmation » ; succès → `tr_code_attendre('essai', $code['tel'], $code['email'], $code['firma'])`.

- [ ] **Step 1: Write the failing tests** : (bibliothèque) essai avec téléphone → 4ᵉ élément non nul, SMS dans le fichier, aucun mail de lien ; `essai_confirmer` avec le bon code pose le numéro sur la seule ligne propriétaire et ne touche pas une ligne collaborateur de la même adresse dans une autre entreprise ; essai d'une adresse déjà collaboratrice ailleurs (usurpation) → `firmy_du_tel` du numéro saisi ne contient que la nouvelle entreprise ; numéro invalide → refus sans entreprise créée ; SMS inactif → lien e-mail comme avant. (HTTP) essai → `code` → bon code → page `admin`.
- [ ] **Step 2: Run** → échec.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** les tests de la tâche, `e2e_agenci.php` (adapter ses appels à la forme à 4 éléments seulement si nécessaire), `e2e_marques.php` (essai par invitation de marque), `cles.php` → 0/0.
- [ ] **Step 5: Commit** `feat(trooper): l'essai s'ouvre avec un code SMS`.

### Task 4: Équipe et console : numéros des membres

**Files:**
- Modify: `generique/trooper/pages/equipe.php`
- Modify: `generique/backoffice/firmy.php` (liste : alerte ; fiche : panneau « Osoby » l.249-256 et actions POST l.~37)
- Modify: `agenci_lang/{pl,en,nl}.php`
- Test: `tests/e2e_connexion_sms.php` (bloc console), `tests/e2e_connexion_sms_http.php` (équipe)

**Interfaces:**
- Consumes: `wsm_ai_tel_masque`, `wsm_ai_membre_tel_effacer`, `wsm_ai_sms_actif` (tâche 1).
- Produces : `wsm_ai_console_tel_effacer(PDO $pdo, int $firmaId, int $membreId, string $kto): bool` dans `agenci_sms.php` : vide le numéro d'une ligne de cette entreprise (propriétaire compris), journalise par `wsm_ai_journal` comme les autres actions console de firmy.php.
- Équipe : colonne « Portable » (numéro masqué, ou tag « À ajouter ») ; bouton « Effacer le numéro » (classe `lien`, confirmation « Effacer le numéro de cette personne ? Elle devra en enregistrer un nouveau. ») avec les mêmes conditions d'affichage que « Retirer », POST `effacer_tel=<id>`.
- Console (polonais) : en tête de la liste des firmes, si `!wsm_ai_sms_actif()`, alerte « SMSAPI nie jest skonfigurowane: klienci logują się linkiem e-mail. Ustaw token i nadawcę w Ustawienia → SMS. » ; dans « Osoby », le numéro masqué ou « brak numeru », et pour chaque personne qui en a un un bouton « Usuń numer » (POST avec le CSRF de la console, confirmation « Usunąć numer? Osoba zaloguje się linkiem e-mail i poda nowy numer. »). Le bouton existant du lien propriétaire reste.

- [ ] **Step 1: Write the failing tests** : `wsm_ai_console_tel_effacer` vide la ligne du propriétaire et seulement elle, et écrit une ligne de journal ; ensuite `wsm_ai_lien_permis` du propriétaire = true. (HTTP) l'admin voit la colonne Portable et efface le numéro d'un collaborateur ; un collaborateur reçoit « Accès insuffisant » sur `equipe`.
- [ ] **Step 2: Run** → échec.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** les tests SMS, `e2e_agenci.php`, `cles.php` 0/0, `php -l generique/backoffice/firmy.php`.
- [ ] **Step 5: Commit** `feat(trooper): numéros des membres dans l'équipe et la console`.

### Task 5: Audit de mise en page, captures et README

**Files:**
- Modify: `generique/backoffice/php-api/tests/audit_mise_en_page/seed.php` (numéros sur les membres semés ; SMS actif par le fichier de test) et ce qu'il faut pour que l'audit parcoure `connexion`, `code`, `portable`, `essai`
- Create: `generique/backoffice/php-api/tests/audit_mise_en_page/captures_connexion_sms.js`, `docs/trooper-connexion-sms/*.png`
- Modify: `generique/trooper/README.md` (ou le README Trooper qui décrit la connexion ; section « Connexion par code SMS » : parcours, repli, numéro perdu, réglage SMSAPI)

- [ ] **Step 1: Run** `node generique/backoffice/php-api/tests/audit_mise_en_page/audit.js --rapide --strict --pages 'connexion|code|portable|essai|equipe'` → corriger tout écart signalé par l'audit sur les nouvelles pages (un seul bouton jaune, rien qui déborde sur mobile).
- [ ] **Step 2:** captures téléphone et ordinateur de `connexion`, `code`, `portable` et `essai` en fr dans `docs/trooper-connexion-sms/` (deviceScaleFactor 2).
- [ ] **Step 3:** README.
- [ ] **Step 4: Run** l'audit complet `--rapide --strict` et tous les tests SMS → propres.
- [ ] **Step 5: Commit** `docs(trooper): connexion par SMS, audit et captures`.
