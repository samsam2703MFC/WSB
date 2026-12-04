# Trooper : e-mails aux couleurs du client, implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** the 13 e-mails Trooper sends to a client's team go out in HTML with the client's logo, colours and Troop, and their texts can be edited in the console per language. The agents' outgoing e-mails carry a brand or store signature, which is visible at validation.

**Architecture:**
- **`mail.php`** learns inline images (`multipart/related`).
- **New `agenci_emails.php`** holds the e-mail types registry, the editable templates (table `wsm_ai_emails_modeles`), the HTML layout and the brand resolution. It provides `wsm_ai_email()`, which replaces the 13 direct `wsm_ai_mail()` calls.
- **Signatures** live on `wsm_ai_marques` and `wsm_ai_magasins`. They are resolved per poste, given to the agent, and checked on the validation screen.

**Tech Stack:** PHP 8.3 with no framework, MySQL and SQLite, GD (if present) for logo resizing, and Playwright/Chromium (dev only) to generate the Troop PNGs once.

**Spec:** `docs/superpowers/specs/2026-12-04-trooper-emails-couleurs-client-design.md` (the authority). It is step 4 of `docs/superpowers/specs/2026-12-03-trooper-reglages-fins-design.md` §5.6.

## Global Constraints

- **Languages:**
  - The console is in Polish and its strings are not translated.
  - The client space and the e-mails are in fr, pl, en and nl.
  - Every new `wsm_ai_t()` / `t()` string has pl, en and nl entries.
  - `php generique/backoffice/php-api/agenci_lang/cles.php` reports 0 missing and 0 extra. Add `agenci_emails.php` to its file list in `cles.php`.
- **No em dash (U+2014)** in any visible text: pages, e-mails or translations.
- **Schemas:** MySQL and SQLite stay in step (`schema/webshop_mrszoko.mysql.sql` and `.sqlite.sql`). New tables and columns are also created on existing databases, through the same mechanism as the surrounding code (`wsm_ai_pret` / `wsm_ensure_columns`).
- **Private files:**
  - Logo and media stay private. An e-mail never contains a public URL to them; images are inline (`cid:`).
  - Image paths given to `mail.php` always come from server code, never from a request.
- **Sending:**
  - An e-mail is never lost because of the HTML. If building the HTML or reading an image fails, the text version goes out alone.
  - The text body of an e-mail without a console override is **byte-identical** to today's text.
- **Escaping and security:** every value displayed in a page goes through `e()` (client space) or `h()` (console). Every POST is CSRF-checked, following the existing pattern of the page.
- **Data:** tables keep the `wsm_ai_` prefix. Export and purge cover new data (`wsm_ai_export`, `wsm_ai_purger`).
- **Defaults:**
  - The Trooper default colour is `#3D5AFE` with white text.
  - Layout width is 600 px.
  - Troop is displayed at 120 px wide, from a 240 px PNG.
  - Logo limit: 200 Ko, resized to 400 px wide.
  - Signature: 1000 characters at most.
  - Template subject: 200 characters at most. Template body: 5000 characters at most.
- **Commits:**
  - Stage files by name, never `git add -A`.
  - End every message with:
    ```
    Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
    Claude-Session: https://claude.ai/code/session_01BN39E5TPZyjyoJy6n9as6d
    ```
  - Push to `claude/determined-maxwell-katwdy`. No force-push.
  - No server IP, no personal data and no model identifier in the repo.
- **Tests:** one new suite, `generique/backoffice/php-api/tests/e2e_emails.php`, in the style of `tests/e2e_sms_commercial.php`: temporary SQLite, transport captured with `wsm_mail_transport(fn)`, and the « N réussis, 0 échoués » summary. Each task adds a numbered section to it.

## Review Focus

1. **Brand with nothing:** a brand with no charte and no logo gives Trooper colours and the brand name in text, and the e-mail is still sent (T3 test).
2. **Broken template:** a console override that removes a required `{lien}`, or adds an unknown `{x}`, is refused. A valid override is used only in its own language (T2 test).
3. **Missing image:** a logo file deleted between queueing and sending lets the e-mail go out without that image, with no error (T1 test).
4. **Hostile names:** a brand or company name containing `<script>` or `&` is escaped in the HTML and unchanged in the text (T3 test).
5. **Missing signature:** if the signature is absent from a proposed outgoing e-mail, or no signature is set at all, the validation screen shows « La signature manque dans cet e-mail » and nothing is added silently (T6 test).

---

### Task 1: Inline images in `mail.php`

**Files:**
- Modify: `generique/backoffice/php-api/mail.php` (`wsm_mail_queue`, `wsm_mail_send`, `wsm_mail_headers`, `wsm_mail_body`)
- Modify: `generique/backoffice/php-api/db.php`: the `wsm_ensure_columns($pdo, 'wsm_messages', …)` call gets `'images' => ['TEXT NULL', 'TEXT NULL']`
- Modify: both schema files (`wsm_messages.images`)
- Test: create `generique/backoffice/php-api/tests/e2e_emails.php` (section 1)

**Interfaces:**
- Produces:
  - `wsm_mail_queue($pdo, [..., 'images' => list<array{cid:string, chemin:string, mime:string}>])` stores the list as JSON in `wsm_messages.images` (only when it is non-empty).
  - `wsm_mail_send` passes `'images' => list<…>` (decoded) to the transport.
  - The transport array keys are `to, subject, body, html, unsub_url, images`.

- [ ] **Step 1: Write the failing tests** in `e2e_emails.php` §1. Capture the transport, then:
  - **Text only:** queue a text-only message. The captured `images` is `[]` and `wsm_mail_body` is unchanged (same string as before for the same input).
  - **HTML plus a PNG:** queue HTML containing `<img src="cid:logo">` and `images=[['cid'=>'logo','chemin'=>$tmpPng,'mime'=>'image/png']]`. Then:
    - The headers' `Content-Type` starts with `multipart/alternative`.
    - The body contains `multipart/related`, `Content-ID: <logo>`, `Content-Disposition: inline` and the base64 of the PNG.
    - The text part comes before the HTML part.
  - **Bad images:** an image whose `chemin` does not exist, a file over 1 048 576 octets, or a mime outside `image/png|image/jpeg|image/gif` is skipped. The message is still sent, `[true, '']`.
- [ ] **Step 2: Run** `php generique/backoffice/php-api/tests/e2e_emails.php`. Expected: FAIL (the `images` key is ignored).
- [ ] **Step 3: Implement.** The structure is `multipart/alternative` → (text/plain, `multipart/related` → (text/html, image parts)) when at least one image is readable. Otherwise it stays as today.
  - The related part's boundary derives from the main boundary (suffix `_r`).
  - Each image part is base64 at 76 columns, with `Content-Type: <mime>; name="<cid>.<ext>"`, `Content-ID: <cid>`, `Content-Disposition: inline; filename="<cid>.<ext>"`.
  - The cid matches `/^[a-z0-9._-]{1,60}$/`; any other cid is skipped.
- [ ] **Step 4: Run** `e2e_emails.php`: PASS. Then run `tests/e2e_newsletter.php` (or the existing suite that covers HTML mail, if it exists) to show the newsletter path is unchanged.
- [ ] **Step 5: Commit** `feat(mail): images intégrées (cid) dans les e-mails HTML`.

### Task 2: E-mail types, editable templates, text rendering

**Files:**
- Create: `generique/backoffice/php-api/agenci_emails.php` (required from `agenci.php` next to the other `agenci_*.php` requires)
- Modify: both schema files and the setup in `wsm_ai_pret`: table `wsm_ai_emails_modeles(id, type VARCHAR(40), langue CHAR(2), sujet VARCHAR(200), corps TEXT, par VARCHAR(200), updated_at DATETIME, UNIQUE(type, langue))`
- Modify: `agenci_lang/cles.php` (scan `agenci_emails.php`)
- Test: `e2e_emails.php` §2

**Interfaces:**
- Produces:
  - `wsm_ai_emails_types(): array<string, array{libelle:string, sujet:Closure, corps:Closure, vars_sujet:list<string>, vars_corps:list<string>, requis:list<string>, bouton:?string, marque:string, troop:bool}>`.
    - `libelle` is a Polish label for the console.
    - `sujet` and `corps` are closures `fn(...$a) => wsm_ai_t('<the exact French string used today>', ...$a)`. The **literal** strings stay inside `wsm_ai_t(...)` calls so that `cles.php` still finds them and the existing translations keep working.
    - `marque` is one of `'firma'`, `'invitante'` or `'trooper'`.
  - `wsm_ai_email_defaut(string $type, string $langue): array{sujet:string, corps:string}`: the template with named placeholders. It calls the closures in that language with the arguments `'{var}'`.
  - `wsm_ai_email_modele(PDO $pdo, string $type, string $langue): array{sujet:string, corps:string, perso:bool}`: the override if one exists, otherwise the default.
  - `wsm_ai_email_textes(PDO $pdo, string $type, array $vars): array{sujet:string, corps:string}`, in the current `wsm_ai_langue()`:
    - with no override: the closures called with the values in `vars_*` order, which gives today's exact text;
    - with an override: `{var}` replaced by the values;
    - unknown braces are left as they are.
  - `wsm_ai_email_modele_enregistrer(PDO $pdo, string $type, string $langue, string $sujet, string $corps, string $kto): array{0:bool, 1:string}` (message in Polish).
  - `wsm_ai_email_modele_effacer(PDO $pdo, string $type, string $langue, string $kto): void`. Both write to the journal (`email_modele`, `email_modele_reset`).
- **The 13 types:** each entry below gives the type, the `vars_sujet` | `vars_corps`, then the `requis`, `bouton` and `marque` values. The French strings are copied verbatim from the current call sites.
  1. `membre_invitation`: `entreprise` | `qui, entreprise, lien`. requis `lien`, bouton `lien`, marque `firma`. This is the SMS-active variant (agenci.php ~648).
  2. `membre_invitation_lien`: same, for the non-SMS variant.
  3. `connexion`: none | `lien`. requis `lien`, bouton `lien`, marque `trooper` (~706).
  4. `essai_confirmation`: none | `salutation, entreprise, lien`. requis `lien`, bouton `lien`, marque `trooper` (~844).
  5. `agents_prets`: none | `message, lien`. requis `lien`, bouton `lien`, marque `firma`, troop `true` (~967).
  6. `budget`: `seuil, agent` | `detail, lien`. bouton `lien`, marque `firma`, troop `true` (~1773).
  7. `essai_fin`: none | `entreprise, date, lien`. bouton `lien`, marque `firma` (~2124).
  8. `essai_rappel`: `jours` | `entreprise, date, lien`. bouton `lien`, marque `firma`. Subject « se termine dans %s jours » (~2153).
  9. `essai_rappel_veille`: same, with the singular subject « dans %s jour ».
  10. `recharge_auto_echec`: none | `entreprise, raison, lien`. bouton `lien`, marque `firma` (agenci_solde.php ~369).
  11. `solde_bas`: `solde` | `entreprise, solde, seuil, lien`. bouton `lien`, marque `firma` (~473).
  12. `marque_invitation`: `marque` | `entreprise, marque, lien`. requis `lien`, bouton `lien`, marque `invitante` (agenci_marques.php ~574).
  13. `email_verifier`: none | `lien`. requis `lien`, bouton `lien`, marque `trooper` (agenci_sms.php ~438).

- [ ] **Step 1: Write the failing tests** (§2):
  - **No override:** for `connexion` with `lien='https://x/l'`, `wsm_ai_email_textes` returns exactly what the current `wsm_ai_t('Votre lien de connexion Trooper')` and its body give, in fr and in pl (via `wsm_ai_dans_langue`).
  - **Default template:** `wsm_ai_email_defaut('connexion','fr')['corps']` contains `{lien}` and no `%s`.
  - **Saving overrides:**
    - Saving a pl override of the `connexion` body without `{lien}` returns `[false, …]`.
    - Saving one with `{nieznane}` returns `[false, …]`.
    - Saving a valid pl override returns `[true, …]`. After that, the pl rendering uses it with the link replaced, and the fr rendering is unchanged.
  - **Reset:** `wsm_ai_email_modele_effacer` restores the default.
  - **Limits:** a subject over 200 characters is refused, and a body over 5000 is refused.
  - **Journal:** it has the `email_modele` line.
  - **Registry:** it holds 13 types. Every `requis` var is in `vars_corps`.
- [ ] **Step 2: Run** `e2e_emails.php`. Expected: FAIL.
- [ ] **Step 3: Implement** in `agenci_emails.php`, with the table created as described above.
  - Placeholder check: `/\{([a-z_]+)\}/` matches in the subject must be in `vars_sujet`, and those in the body must be in `vars_corps`.
  - `%` in an override is literal; there is no vsprintf on overrides.
- [ ] **Step 4: Run** `e2e_emails.php` and `cles.php`: PASS, 0/0.
- [ ] **Step 5: Commit** `feat(trooper): types d'e-mails et modèles réglables`.

### Task 3: HTML layout, brand resolution, Troop PNGs, `wsm_ai_email()`

**Files:**
- Modify: `agenci_emails.php`
- Create: `generique/backoffice/php-api/tests/outils/troop_png.js`. A Playwright script: for each `webshops/trooper-agents/design-system/obrazy/postes/*.svg`, it writes `obrazy/postes-png/<name>.png` at 240 px wide, keeping the aspect ratio, with a transparent background.
- Create: the generated PNGs under `webshops/trooper-agents/design-system/obrazy/postes-png/`, committed.
- Test: `e2e_emails.php` §3

**Interfaces:**
- Consumes: T1 `images`; T2 `wsm_ai_emails_types`, `wsm_ai_email_textes`; `wsm_ai_charte`, `wsm_ai_media_logo`, `wsm_ai_media_dir`, `wsm_ai_budget`, `wsm_ai_illustration`, `wsm_ds_source_dir`, `wsm_ds_compile_dir`, `wsm_ds_slug`.
- Produces:
  - `wsm_ai_email_habillage(PDO $pdo, string $type, array $ctx): array{nom:string, couleur:string, texte_bouton:string, logo:?array{chemin:string,mime:string}, troop:?array{chemin:string,mime:string}, agent:string, pied:string}`.
    - `$ctx` keys: `firma` (array, optional), `marque_id` (int, optional), `poste` (array, optional).
    - Marque `'trooper'`, or no brand found, gives `nom='Trooper'`, `#3D5AFE` and white text.
    - Otherwise:
      - the brand comes from `marque_id`, or else `firma.marque_id`;
      - `couleur` is the first charte colour, or `#3D5AFE` if there is none;
      - `texte_bouton` is `#FFFFFF` if the WCAG contrast of the colour against white is at least 4.5, else `#000000`;
      - the logo is chosen as in spec §5.3: `logo_principal`, then `logo_clair`, then `logo_fonce`, png/jpeg/gif only. Over 200 Ko, GD resizes it to 400 px wide into a cache file in `wsm_ai_media_dir()`; without GD the logo is dropped.
      - `pied` is the company name when there is a firma.
    - `troop`, when the type has `troop` set and a poste is given: the PNG of `wsm_ai_illustration($poste, wsm_ai_budget(...)['humeur'])`. Without a poste: `assistant-direction-h1.png`. The PNG is looked up in the compiled ds dir, then in the source dir; missing means null.
  - `wsm_ai_email_html(array $hab, string $sujet, string $corps, ?string $bouton, bool $apercu = false): string`. The layout from spec §5.1:
    - tables, inline styles, 600 px wide;
    - every text value escaped;
    - URLs made into links;
    - a line equal to the `bouton` value rendered as a button, with the plain link under it;
    - `cid:logo` and `cid:troop`, or `data:` URIs when `$apercu` is true;
    - no em dash, no SVG, no external CSS.
  - `wsm_ai_email(PDO $pdo, string $type, string $email, array $vars, array $ctx = [], string $cle = ''): bool`.
    - It builds the texts (T2) and the HTML from the layout, then queues through `wsm_mail_queue` with `html` and `images`, then sends. It returns the same as `wsm_ai_mail` does today.
    - Any Throwable while building the layout gives a text-only send.
    - The existing `wsm_ai_mail` stays as the text-only fallback.
- [ ] **Step 1: Generate the PNGs.** Run `node generique/backoffice/php-api/tests/outils/troop_png.js`. Expected: one PNG per SVG in `postes-png/` (62 files), each 240 px wide.
- [ ] **Step 2: Write the failing tests** (§3):
  - **Firm with a brand:** a firma whose brand has a charte (first colour `#FFD400`) and a PNG `logo_principal` gives:
    - `couleur='#FFD400'`;
    - `texte_bouton='#000000'`;
    - an HTML containing `cid:logo`, `#FFD400` and the escaped brand name;
    - captured `images` with the logo.
  - **Brand with nothing:** a brand with no charte and no logo gives `#3D5AFE`, the brand name in text, no `cid:logo`, and the e-mail is still sent (Review Focus 1).
  - **Trooper branding:** marque `'trooper'` gives `nom='Trooper'`.
  - **Hostile names:** a brand named `A<script>&B` appears escaped in the HTML (`A&lt;script&gt;&amp;B`) and as-is in the text (Review Focus 4).
  - **Budget with a poste:** `budget` with a poste gives `cid:troop` and the poste's PNG for its humeur.
  - **Missing logo file:** a logo file deleted after queueing gives an e-mail sent without it, with no error (Review Focus 3, with T1).
  - **Layout failure:** a forced Throwable in the layout (inject via a test hook, `$GLOBALS['wsm_ai_email_casse'] = true`) gives a text-only send that is still `true`.
  - **Text unchanged:** the text body equals the T2 rendering.
- [ ] **Step 3: Run**: FAIL. **Step 4: Implement**. **Step 5: Run**: PASS.
- [ ] **Step 6: Commit** `feat(trooper): e-mails en HTML aux couleurs de la marque, avec Troop`. The commit includes the PNGs and the script.

### Task 4: Switch the 13 call sites to `wsm_ai_email`

**Files:**
- Modify:
  - `agenci.php`: invitation ~648, connexion ~706, essai ~844, agents prêts ~967, budget ~1773, essai fin ~2124, rappels ~2153;
  - `agenci_solde.php`: ~369, ~473;
  - `agenci_marques.php`: ~574;
  - `agenci_sms.php`: ~438.
- Test: `e2e_emails.php` §4, plus the existing suites

**Interfaces:**
- Consumes: T3 `wsm_ai_email`.
- Each site keeps its `wsm_ai_dans_langue` wrapper, its event key (`$cle`) and its return value.
- Pass `ctx`:
  - `['firma' => …]` where a firma exists;
  - `['firma' => …, 'poste' => $poste]` for budget;
  - `['marque_id' => $marque['id']]` for `marque_invitation`;
  - nothing for `connexion`, `essai_confirmation` and `email_verifier`.
- Composite variables are built by the caller with today's exact `wsm_ai_t` code:
  - `detail` for budget;
  - `message` for agents prêts;
  - `salutation` for essai.

- [ ] **Step 1: Write the failing tests** (§4):
  - Each of the 13 flows, triggered through its public function, sends exactly one captured e-mail with `html` non-empty.
  - `connexion` uses the Trooper colour.
  - `budget` contains `cid:troop`.
  - `marque_invitation` uses the inviting brand's colour.
  - **Grep test:** the source files contain no `wsm_ai_mail(` call outside `agenci_emails.php` and its own definition.
- [ ] **Step 2: Run**: FAIL. **Step 3: Implement**. **Step 4: Run**: `e2e_emails`, `e2e_agenci`, `e2e_solde`, `e2e_marques`, `e2e_connexion_sms`, `e2e_reglages` all PASS. This proves the text bodies are unchanged where those suites assert them.
- [ ] **Step 5: Commit** `feat(trooper): les e-mails de Trooper passent au gabarit de la marque`.

### Task 5: Console screen « E-maile Trooper »

**Files:**
- Create: `generique/backoffice/emaile.php`, following the pattern of `marki.php`: `console_boot`, `agenci_wspolne.php`, CSRF, and `$isAdmin` for writes.
- Modify: `generique/backoffice/console.php` (menu `'Agenci AI'` gets `'emaile.php' => 'E-maile Trooper'` after `marki.php`)
- Test: `e2e_emails.php` §5 (source checks and a function-level save), plus `tests/e2e_konsola_csrf.php` if it lists console pages

**Interfaces:** consumes the T2 save, reset, default and template functions, and the T3 `wsm_ai_email_html(…, $apercu = true)`.

- [ ] **Step 1: Tests:**
  - `emaile.php` calls `wsm_ai_email_modele_enregistrer` and `console_csrf_ok`, and uses `h(`.
  - The menu contains `emaile.php`.
  - The function-level save and refusal are already covered in T2.
- [ ] **Step 2: Implement the screen.**
  - **Table of the 13 types:** each row shows the Polish `libelle` and, per language, « domyślny » or « zmieniony ».
  - **Edit view** (`?typ=&jezyk=`):
    - a subject input and a body textarea, pre-filled from `wsm_ai_email_modele`;
    - the variables listed as `{var}`, with the required ones marked;
    - the « Zapisz » and « Przywróć domyślny » buttons;
    - a preview in an `<iframe sandbox srcdoc="…">` rendered with example values and an example brand (Trooper colours, name « Przykładowa marka »).
  - Messages come from the save function. Non-admins see the screen read-only.
- [ ] **Step 3: Run** `e2e_emails`, `e2e_konsola_csrf` and `php -l` on the page: PASS.
- [ ] **Step 4: Commit** `feat(konsola): e-maile Trooper, treści do edycji`.

### Task 6: Brand and store signatures for outgoing e-mails

**Files:**
- Modify: both schema files and `wsm_ai_pret`. The columns are `wsm_ai_marques.signature` and `wsm_ai_magasins.signature`, both `TEXT NULL` on MySQL and `TEXT NOT NULL DEFAULT ''` on SQLite. NULL and '' are read alike.
- Modify: `agenci_marques.php`:
  - `wsm_ai_marque_signature_enregistrer(PDO $pdo, array $firma, array $membre, string $texte): array{0:bool,1:string}`, with the same rights as editing the charte on the Marque page;
  - the store save path accepts `signature`, with the same rights as editing the store;
  - export and purge of these columns, if those functions list columns explicitly.
- Modify: `agenci.php`:
  - `wsm_ai_signature(PDO $pdo, array $firma, array $poste): string`. Rules, in order:
    - the poste's `config['signature']` if it is non-empty;
    - else the signature of the firma's store, if the firma is `firma_id` of exactly one `wsm_ai_magasins` row and that signature is non-empty;
    - else the signature of the firma's brand;
    - else ''.
  - `wsm_ai_poste_prerequis`: a `requis` champ with id `signature` is not missing when `wsm_ai_signature` (ignoring the poste value) is non-empty.
  - **Prompt:** where the system prompt is built for a task (near the `wsm_ai_charte_prompt` call, ~1656), when the function's `connexion` is `'messagerie'` and the signature is non-empty, append:
    ```
    ## Signature des e-mails
    Termine chaque e-mail par cette signature, telle quelle :
    <signature>
    ```
    This text is part of the prompt, which is in French like the rest of it.
  - `wsm_ai_signature_manque(string $signature, array $appel): bool`. It returns true when `$signature` is '' or when its whitespace-normalised text is not contained in any string value of `$appel['args']`, searched recursively.
- Modify: `generique/trooper/pages/marque.php`: a « Signature des e-mails » textarea (1000 characters) with its own form or the charte form.
- Modify: `generique/trooper/pages/magasins.php`: a « Signature des e-mails » field per store.
- Modify: `generique/trooper/pages/tache.php`. For a task whose function has `connexion = 'messagerie'` and a pending validation, show `t('La signature manque dans cet e-mail.')` above each appel for which `wsm_ai_signature_manque` is true.
- Modify: `agenci_lang/pl.php`, `en.php`, `nl.php` for the new strings.
- Test: `e2e_emails.php` §6

- [ ] **Step 1: Write the failing tests** (§6):
  - **Precedence:** a poste value beats a store value, which beats a brand value.
  - **Two stores:** a firma with two stores gets the brand signature.
  - **Prerequis:** a poste with an empty `signature` champ but a brand signature has no « Réglage : Signature… » prerequis.
  - **Prompt:** the prompt of a `messagerie` function contains `## Signature des e-mails` and the text; a non-messagerie function does not.
  - **`wsm_ai_signature_manque`:**
    - true for `''`;
    - true when the args lack the signature;
    - false when it is present with different line breaks or spaces.
  - **tache.php:** the page source calls `wsm_ai_signature_manque` (Review Focus 5).
  - **Save:**
    - the brand save refuses 1001 characters;
    - only the brand owner can save;
    - the signature appears in `wsm_ai_export`.
- [ ] **Step 2: Run**: FAIL. **Step 3: Implement**. **Step 4: Run** `e2e_emails`, `e2e_marques`, `e2e_agenci`, `cles.php` (0/0): PASS.
- [ ] **Step 5: Commit** `feat(trooper): signature de la marque et des magasins pour les e-mails sortants`.

### Task 7: Documentation and full verification

**Files:**
- Modify: `generique/trooper/README.md`, adding a section « E-mails aux couleurs du client ». It covers the 13 types and which brand each uses, editing in the console, the logo rules (PNG/JPEG/GIF; SVG gives the name in text, so upload a PNG too), Troop, the text fallback, and the signature with its precedence and the warning at validation. No em dash.
- Modify: `generique/trooper/pages/mediatheque.php`, adding the hint `t('Pour les e-mails, déposez aussi votre logo en PNG.')` near the logo upload, with translations.

- [ ] **Step 1: Write the README section and the hint.**
- [ ] **Step 2: Run everything and report the counts:**
  - `e2e_emails`, `e2e_agenci`, `e2e_solde`, `e2e_marques`, `e2e_connexion_sms`, `e2e_reglages`, `e2e_sms_commercial`, `e2e_pages_fb`, `e2e_konsola_csrf`, `e2e_vitrine_agents`;
  - `cles.php`;
  - `node generique/backoffice/php-api/tests/audit_mise_en_page/audit.js --rapide --strict`.
- [ ] **Step 3: Render the HTML of `budget` (brand with a logo) and `connexion` to files.** Screenshot each at 600 px with Playwright as a visual check; the screenshots are not committed. Describe them in the report.
- [ ] **Step 4: Commit** `docs(trooper): e-mails aux couleurs du client`.
