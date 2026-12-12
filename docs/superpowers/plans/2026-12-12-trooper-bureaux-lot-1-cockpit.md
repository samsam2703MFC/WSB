# Les bureaux, lot 1 : le jeton Bureaux et les routes `/trooper/bureaux` du cockpit (consultant_BO)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Le cockpit (dépôt `samsam2703MFC/consultant_BO`) sert à Trooper, sous un jeton qui n'ouvre rien d'autre, la liste légère des demandes de bureau, le détail d'une demande, et « relier un lead encore à attribuer à un magasin ».

**Architecture:**
- Un deuxième jeton de Trooper, `trooper_jeton_bureaux` (clé d'`erp_cles`), présenté dans le même en-tête `X-Trooper-Jeton`. La garde du routeur l'admet sur une liste fermée de routes (`shared/src/trooper_service.php`).
- Un nouveau module `shared/src/trooper_bureaux.php` (préfixe `tbx`) : ses routes lisent `mar_md_lead` et `panel_bureau_dev` sans rien créer, et le relier passe par `wr_md_lead_put` après avoir vérifié que le lead est encore « à attribuer ».
- Rien ne change pour le jeton de Trooper existant, ni pour les sessions du cockpit.

**Tech Stack:** PHP 8 (`declare(strict_types=1)`), tests autonomes sans base ni réseau (`shared/bin/tests_*.php`, doublures de `Db` et `erpCle`).

**Spec:** `docs/superpowers/specs/2026-12-12-trooper-bureaux-design.md` (dépôt WSB), sections « Ce qu'il faut changer dans consultant_BO » et « Choix validés ». Maquette validée par le PDG le 12/12/2026 : `docs/trooper-assistant-commercial/` (WSB), écrans `bx-*`.

**Avant de commencer :** ce dépôt est attaché en lecture seule à la session qui a écrit ce plan. L'attacher en écriture (`add_repo` avec `access: "push"`), travailler sur une branche `claude/…`, lire `CLAUDE.md` et `shared/CLAUDE.md`.

## Global Constraints

- Le jeton Bureaux n'ouvre **que** : `GET /stores`, `GET /trooper/bureaux`, `GET /trooper/bureaux/meta/{id}`, `GET /trooper/bureaux/questionnaire/{id}`, `PUT /trooper/bureaux/meta/{id}`. `{id}` : 1 à 10 chiffres. Toute autre route : 403 « route fermée à Trooper ».
- Le jeton de Trooper existant (`trooper_jeton_service`) garde exactement ses droits ; il peut aussi lire `GET /trooper/bureaux*` (une lecture), jamais le `PUT`.
- Un jeton rangé de moins de 32 caractères ne vaut rien ; comparaison à temps constant (`hash_equals`).
- La liste légère ne contient **ni** nom de contact, **ni** e-mail, **ni** téléphone, **ni** adresse, **ni** lien « capacité » (`jeton=`). Elle ne crée rien (pas de questionnaire, pas d'appel à TF Buddy).
- Le corps du `PUT` est exactement `{"shopId": "<id>"}` : toute autre clé (dont `envoyer`) → 422.
- Relier un lead qui n'est plus `a_attribuer` → 409 `{"error": "deja_relie", "magasin": "<nom du magasin qui l'a>"}`, sans rien changer.
- Les noms globaux nouveaux commencent par `tbx` ou `trooper` et passent `php shared/bin/tests_noms_globaux.php`. `php shared/bin/test_chargement.php` reste vert.
- Commentaires et messages en français, datés comme le reste du fichier (« 12/12/2026 »). Aucune clé lue hors `shared/src/erp_cles.php`.
- Mise en ligne : la règle du dépôt (PR fusionnée dans `claude/new-session-deedox` avec sa ligne dans `shared/deploy.trigger`, puis avance rapide de `claude/deploiement-application-serveur-lmz1bm`). Ni la fusion ni la mise en ligne ne font partie de ce plan : le PDG les demande.

## Review Focus

1. **Le jeton Bureaux sur une route voisine** (`PUT /metadonnee/leads/5`, `POST /trooper/bureaux`, `GET /trooper/bureaux/meta/5/x`, `GET /trooper/bureaux/meta/../5`) : 403, jamais servi.
2. **Les deux jetons rangés identiques** (erreur de manipulation) : l'en-tête vaut le jeton de Trooper, avec ses droits ; le `PUT` reste fermé. `trooper_jeton.php --bureaux` refuse de ranger une valeur égale à `trooper_jeton_service`.
3. **Un lead relié entre la lecture de Trooper et son `PUT`** (par le siège dans le cockpit, ou attribué par un nouveau mapping) : 409 `deja_relie`, le magasin d'origine gardé.
4. **Une demande du questionnaire dont `donnees` est vide ou illisible** : elle paraît dans la liste avec une société vide, sans erreur.
5. **Un magasin inconnu dans le `PUT`** (`shopId` absent de `/stores`, vide, ou un nombre) : 422, rien ne change.

---

### Task 1: Le jeton Bureaux et sa garde

**Files:**
- Modify: `shared/src/trooper_service.php`, `shared/public/api/index.php` (la garde, vers la ligne 448), `shared/bin/trooper_jeton.php`
- Test: `shared/bin/tests_trooper_service.php`

**Interfaces:**
- Produces:
  - `trooperJetonBureauxOk(): bool` : l'en-tête égale `erpCle('trooper_jeton_bureaux')` (au moins 32 caractères, `hash_equals`) ; toujours faux si la valeur rangée égale `trooper_jeton_service` (deux jetons identiques n'ouvrent que les droits du jeton de Trooper).
  - `trooperBureauxPermise(string $method, string $path): bool` : la liste fermée des Global Constraints.
  - `trooperFerme()` : 403 si l'un des deux jetons est bon, 401 sinon.
  - `trooperJetonRemplacementRefuse(string $existant, array $args, string $cle = 'trooper_jeton_service'): ?string` : même refus sans `--remplacer`, le message nomme la clé.
  - Garde du routeur : `$service = $trooper ? ((trooperJetonOk() && trooperRoutePermise($method, $path, $corps)) || (trooperJetonBureauxOk() && trooperBureauxPermise($method, $path))) : …`.

- [ ] **Step 1: Write the failing tests** (nouvelle section « le jeton Bureaux » de `tests_trooper_service.php`)

```php
$bx = str_repeat('b', 48);
$GLOBALS['cles']['trooper_jeton_bureaux'] = $bx;
ok('Bureaux : GET /trooper/bureaux', trooperBureauxPermise('GET', '/trooper/bureaux'));
ok('Bureaux : GET un lead', trooperBureauxPermise('GET', '/trooper/bureaux/meta/42'));
ok('Bureaux : GET une demande', trooperBureauxPermise('GET', '/trooper/bureaux/questionnaire/7'));
ok('Bureaux : PUT relier', trooperBureauxPermise('PUT', '/trooper/bureaux/meta/42'));
ok('Bureaux : GET /stores', trooperBureauxPermise('GET', '/stores'));
foreach ([['GET', '/metadonnee/leads'], ['PUT', '/metadonnee/leads/5'], ['POST', '/trooper/bureaux'], ['PUT', '/trooper/bureaux/questionnaire/5'],
          ['GET', '/trooper/bureaux/meta/5/x'], ['GET', '/trooper/bureaux/meta/12345678901'], ['GET', '/trooper/bureaux/meta/../5'], ['GET', '/dashboard/bureaux-dev'], ['GET', '/trooper/routes']] as [$m, $p]) {
    ok("Bureaux : $m $p refusé", !trooperBureauxPermise($m, $p));
}
$_SERVER['HTTP_X_TROOPER_JETON'] = $bx;
ok('Bureaux : jeton reconnu', trooperJetonBureauxOk() && !trooperJetonOk());
ok('Bureaux : refus 403 sur une route fermée', trooperFerme()[0] === 403);
$GLOBALS['cles']['trooper_jeton_bureaux'] = 'court';
ok('Bureaux : jeton rangé trop court, rien', !trooperJetonBureauxOk() && trooperFerme()[0] === 401);
$GLOBALS['cles']['trooper_jeton_bureaux'] = $GLOBALS['cles']['trooper_jeton_service'] = str_repeat('c', 48);
$_SERVER['HTTP_X_TROOPER_JETON'] = str_repeat('c', 48);
ok('deux jetons identiques : le jeton Bureaux ne vaut rien, le PUT reste fermé', !trooperJetonBureauxOk() && !trooperRoutePermise('PUT', '/trooper/bureaux/meta/1', []));
ok('jeton.php --bureaux sans --remplacer : refusé et nomme la clé', str_contains((string) trooperJetonRemplacementRefuse('x', ['--bureaux'], 'trooper_jeton_bureaux'), 'trooper_jeton_bureaux'));
```

Et dans la section de la garde (`accesRefus`), avec le jeton Bureaux dans l'en-tête : `accesRefus('GET', '/trooper/bureaux', true) === null` ; `accesRefus('GET', '/stores', false)[0] === 403`.

- [ ] **Step 2: Run to see them fail**

Run: `php shared/bin/tests_trooper_service.php`
Expected: FAIL, « Call to undefined function trooperBureauxPermise() ».

- [ ] **Step 3: Implement** the functions of the Interfaces block in `shared/src/trooper_service.php` (et sa doc en tête du fichier : ce que le jeton Bureaux ouvre), la garde du routeur, et `trooper_jeton.php --bureaux` : range `trooper_jeton_bureaux` (intégration « Trooper Bureaux »), refuse sans `--remplacer` si une valeur est rangée, refuse (sortie 1, rien d'affiché) une valeur égale à `trooper_jeton_service`. `trooperExpurger` s'applique aussi aux réponses servies au jeton Bureaux (même branche `$trooper` du routeur).

- [ ] **Step 4: Run to see them pass**

Run: `php shared/bin/tests_trooper_service.php && php shared/bin/tests_noms_globaux.php && php shared/bin/test_chargement.php`
Expected: 0 échec, les trois sortent 0.

- [ ] **Step 5: Commit**

```bash
git add shared/src/trooper_service.php shared/public/api/index.php shared/bin/trooper_jeton.php shared/bin/tests_trooper_service.php
git commit -m "trooper : le jeton Bureaux, sa liste fermée de routes"
```

### Task 2: Les routes `/trooper/bureaux`

**Files:**
- Create: `shared/src/trooper_bureaux.php`
- Modify: `shared/public/api/index.php` (un `require` près de la ligne 11 ; `if (($c = tbxRoute($method, $path)) !== null) { return $c; }` à côté de `bdvRoute`, vers la ligne 584), `shared/CLAUDE.md` ou `docs/PORTAILS.md` (une ligne : ce que sert le jeton Bureaux), `shared/deploy.trigger` (une ligne datée)
- Test: `shared/bin/tests_trooper_bureaux.php` (nouveau, sur le modèle des doublures de `tests_trooper_service.php:19-36` ; `Db::rows`, `Db::row` et `Db::exec` rendent ce que le test a rangé dans `$GLOBALS`)

**Interfaces:**
- Consumes: `mdTables()`, `mdReglages()`, `mdRetard(array $l, array $reg, int $t): ?string`, `mdMagasins(): array`, `mdForm(string)`, `mdMappingEffectif(array)`, `mdJson(?string)`, `mdTelLisible(?string)`, `wr_md_lead_put(int $id): array` (`marketing/src/metadonnee.php`) ; `ensureBureauxDevTables()`, `bdvLigne(array $r): array` (`panel/src/bureaux_dev.php`) ; `body()` (`shared/src/writes.php`).
- Produces (le contrat que le lot 2, dans WSB, consomme tel quel) :
  - `tbxLead(array $row, array $reg, int $t, array $mags): array` →
    `{source: "meta", id: int, shopId: ?string, magasin: ?string, entreprise: string, cp: string, etat: string, motif: string, statut: string, recu: string, envoye: ?string, vu: ?string, contacte: ?string, connecte: ?string, retard: ?string, lien: ?string}`. `motif` : celui du cockpit si `etat = a_attribuer`, sinon `""`. `statut` : `statut_erp` (`""`, `nouveau`, `contacte`, `bureau_cree`, `bureau_connecte`, `perdu`).
  - `tbxDemande(array $row): array` →
    `{source: "questionnaire", id: int, shopId: string, entreprise: string, cp: string, statut: string, recu: string, traite: ?string}`. `entreprise` : `societe`, sinon `bureau`, sinon `""`. `statut` : `a_valider`, `cree`, `rejoint`, `refuse`, `hors_zone`, `reprise`.
  - `GET /trooper/bureaux?jours=N` (N de 1 à 90, 60 par défaut) → `{lu: "AAAA-MM-JJ HH:MM:SS", jours: int, leads: list<tbxLead>, demandes: list<tbxDemande>}`, leads reçus et demandes créées depuis N jours, au plus 2000 de chaque.
  - `GET /trooper/bureaux/meta/{id}` → `{lead: tbxLead + {contact, email, telephone, form, campagne, annonce, sms: ?string, smsRelances: int}, reponses: list<{question: string, reponse: string}>}` ; 404 `{error: "introuvable"}`.
  - `GET /trooper/bureaux/questionnaire/{id}` → `{demande: tbxDemande + {personne, fonction, email, tel, adresse, ville, personnes: int, jours: list<string>, remarque}}` ; 404 de même.
  - `PUT /trooper/bureaux/meta/{id}` `{shopId}` → ce que rend `wr_md_lead_put` (`{ok: true, envoi?: …}`) ; 422 `{error: "corps"}` si une autre clé que `shopId`, 422 `{error: "magasin inconnu"}` si `shopId` n'est pas une chaîne non vide présente dans `mdMagasins()` (vérifié avant `wr_md_lead_put`), 404, 409 `{error: "deja_relie", magasin}` si `etat ≠ a_attribuer`.

- [ ] **Step 1: Write the failing tests**

```php
$reg = ['erp' => ['lienLead' => 'https://erp.exemple/leads/{erp_id}'], 'sms' => ['relanceH' => 4]] + mdReglagesDefautPourTest();
$l = ['id' => 9, 'shop_id' => null, 'entreprise' => 'Clinique Saint-Roch', 'contact' => 'Dr Wauters', 'email' => 'c@x.be', 'telephone' => '+32470', 'cp' => '1410',
      'etat' => 'a_attribuer', 'motif' => 'aucun magasin pour le code postal 1410', 'statut_erp' => '', 'recu_le' => '2026-12-11 16:40:00', 'envoye_le' => null,
      'vu_le' => null, 'contacte_le' => null, 'connecte_le' => null, 'erp_id' => null];
$v = tbxLead($l, $reg, strtotime('2026-12-12 14:00'), []);
ok('lead léger : ni contact, ni e-mail, ni téléphone', !array_intersect(array_keys($v), ['contact', 'email', 'telephone', 'adresse']));
ok('lead léger : motif du cockpit', $v['motif'] === 'aucun magasin pour le code postal 1410' && $v['source'] === 'meta' && $v['shopId'] === null);
$d = tbxDemande(['id' => 3, 'shop_id' => '2', 'statut' => 'a_valider', 'cree_le' => '2026-12-12 09:02:00', 'traite_le' => null,
                 'donnees' => json_encode(['societe' => 'Studio Pixelle', 'email' => 'p@x.be', 'tel' => '0470', 'cp' => '1310', 'prenom' => 'Lou'])]);
ok('demande légère', $d === ['source' => 'questionnaire', 'id' => 3, 'shopId' => '2', 'entreprise' => 'Studio Pixelle', 'cp' => '1310', 'statut' => 'a_valider', 'recu' => '2026-12-12 09:02:00', 'traite' => null]);
ok('demande aux données illisibles : société vide', tbxDemande(['id' => 4, 'shop_id' => '2', 'statut' => 'cree', 'cree_le' => '2026-12-01 10:00:00', 'traite_le' => null, 'donnees' => '{'])['entreprise'] === '');
$GLOBALS['rows'] = [/* mar_md_lead */ [$l], /* panel_bureau_dev */ []];
$r = tbxRoute('GET', '/trooper/bureaux');
ok('liste : jours 60 par défaut, rien de « jeton= »', $r['jours'] === 60 && !str_contains(json_encode($r), 'jeton='));
ok('liste : aucun INSERT ni appel à TF Buddy', $GLOBALS['ecritures'] === []);
// PUT
$GLOBALS['corps'] = ['shopId' => '2', 'envoyer' => true];
ok('PUT : une autre clé que shopId, 422', (tbxRoute('PUT', '/trooper/bureaux/meta/9')['error'] ?? '') === 'corps');
foreach ([['shopId' => ''], ['shopId' => 2], ['shopId' => '999']] as $c) { $GLOBALS['corps'] = $c; ok('PUT : magasin inconnu, 422 ' . json_encode($c), (tbxRoute('PUT', '/trooper/bureaux/meta/9')['error'] ?? '') === 'magasin inconnu'); }
$GLOBALS['row'] = ['etat' => 'envoye', 'shop_id' => '1'] + $l;
$GLOBALS['corps'] = ['shopId' => '2'];
$r = tbxRoute('PUT', '/trooper/bureaux/meta/9');
ok('PUT : déjà relié, 409 et le magasin qui l\'a', ($r['error'] ?? '') === 'deja_relie' && http_response_code() === 409);
ok('PUT : rien écrit', $GLOBALS['ecritures'] === []);
```

`mdReglagesDefautPourTest()` est une doublure du test (les réglages par défaut : `relanceH`, délais de retard). Le test charge les vrais `marketing/src/metadonnee.php` et `panel/src/bureaux_dev.php` si leurs dépendances se doublent simplement ; sinon il doublure `mdReglages`, `mdRetard`, `mdMagasins`, `wr_md_lead_put` et `bdvLigne` (au choix du constructeur, noté dans son rapport).

- [ ] **Step 2: Run to see them fail**

Run: `php shared/bin/tests_trooper_bureaux.php`
Expected: FAIL, « Call to undefined function tbxLead() ».

- [ ] **Step 3: Implement** `shared/src/trooper_bureaux.php` (`tbxLead`, `tbxDemande`, `tbxRoute(string $method, string $path): ?array` qui rend null hors de `/trooper/bureaux…`), son `require` et son appel dans le routeur. La liste lit `SELECT … FROM mar_md_lead WHERE recu_le >= ?` et `SELECT … FROM panel_bureau_dev WHERE cree_le >= ?` (toutes boutiques) ; `ensureBureauxDevTables()` et `mdTables()` seulement (ils créent des tables, pas des lignes). Le `PUT` : relit le lead, vérifie le corps, l'état `a_attribuer`, puis appelle `wr_md_lead_put($id)`.

- [ ] **Step 4: Run to see them pass**

Run: `php shared/bin/tests_trooper_bureaux.php && php shared/bin/tests_trooper_service.php && php shared/bin/tests_noms_globaux.php && php shared/bin/test_chargement.php`
Expected: tout sort 0.

- [ ] **Step 5: Commit**

```bash
git add shared/src/trooper_bureaux.php shared/public/api/index.php shared/bin/tests_trooper_bureaux.php shared/deploy.trigger shared/CLAUDE.md
git commit -m "trooper : les routes /trooper/bureaux (liste légère, détail, relier)"
```

### Après le lot

- Sur le serveur du cockpit, une fois en ligne : `php shared/bin/trooper_jeton.php --bureaux`, le jeton affiché une fois, reporté par le siège dans Trooper (lot 2, Connexions › Cockpit du réseau).
- Vérification depuis n'importe quelle machine (en-tête `X-Trooper-Jeton`) : `GET …/api/cockpit/trooper/bureaux` → 200 ; `GET …/api/cockpit/metadonnee/leads` → 403.
