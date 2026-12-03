# agenci_lang/, les langues de l'espace client Trooper

L'espace client (`/trooper/`) et la vitrine d'agents (`/shop/`, quand le
design system l'allume) parlent **français, polonais, anglais et
néerlandais**. Le français est la langue source : il est écrit dans le code et
sert de clé. Chaque fichier `<langue>.php` rend un tableau
`texte français ⇒ traduction`.

| Fichier | Langue |
|---|---|
| `pl.php` | polonais |
| `en.php` | anglais |
| `nl.php` | néerlandais |

Une clé absente s'affiche en français : une phrase ajoutée sans traduction ne
casse rien, elle attend sa traduction.

## Comment le code s'en sert

- Espace client : `t('Texte', …$valeurs)` (texte brut, à échapper avec `e()`),
  `th('Texte avec <b>balises</b> %s', …)` (HTML, valeurs échappées),
  `tn($n, 'singulier %d', 'pluriel %d')`. Voir `generique/trooper/lib.php`.
- Bibliothèque (`agenci.php`, `agenci_api.php`, `agenci_marques.php`,
  `agenci_medias.php`, les quatre scannées par `cles.php`) : `wsm_ai_t('Texte', …)`.
- Vitrine d'agents (`generique/shop/vitrine_agents.php`) : `vt('Texte', …)`,
  même dictionnaire, langue de la boutique (`?lang=`). Les libellés de
  l'assistant de Troop (`VA_BESOINS`, `VA_ACTIVITES`, `VA_TAILLES`,
  `VA_NIVEAUX`) sont des clés comme les autres.
- Les valeurs variables passent en arguments `%s`, `%d`, jamais collées dans
  la clé. Avec des arguments, un « % » littéral s'écrit `%%`.
- La langue de la page : `?lang=` (retenue en session et dans un cookie d'un
  an), sinon la langue du navigateur, sinon le français. Le sélecteur
  FR · PL · EN · NL est dans l'en-tête de chaque page.
- Les e-mails envoyés par l'horloge ou à la suite d'un paiement partent dans la
  **langue de l'entreprise** (Administration → Entreprise), grâce à
  `wsm_ai_dans_langue()`.
- Les fiches des agents (mission, fonctions, exemples, réglages…) et des
  connecteurs se traduisent dans `webshops/<boutique>/agenci/agenci.json`,
  sous `"i18n": {"pl": {…}, "en": {…}, "nl": {…}}` : seuls les champs présents
  remplacent le français ; `fonctions` et `champs` se rapprochent par `id`.
  Les **gains** (3) et **exemples de sorties** (2) de chaque agent, montrés
  sur sa page de la vitrine, se traduisent là aussi, en entier, ligne pour
  ligne.
  Les **instructions** d'un agent restent en français : l'agent répond dans la
  langue de l'entreprise.
- La console (`/backoffice/`) reste en polonais ; elle n'utilise pas ces
  fichiers.

## Ajouter ou modifier un texte

1. Écrire la phrase française dans le code, dans `t()` / `th()` / `wsm_ai_t()`.
2. `php agenci_lang/cles.php` : le bilan, langue par langue (manquantes, en
   trop).
3. `php agenci_lang/cles.php --manque nl` : les clés à traduire en
   néerlandais, au format JSON ; ajouter les traductions dans `nl.php`.
4. Modifier une phrase française change sa clé : reporter la nouvelle clé dans
   les trois fichiers (l'ancienne apparaît alors « en trop »).

Règles d'une traduction : mêmes `%s` / `%d` dans le même ordre, mêmes balises
HTML pour les clés passées à `th()`, et le vocabulaire déjà employé (agent IA,
crédits, validation, connexion…).

**Pas de tiret cadratin** (U+2014) dans les textes Trooper, en aucune langue
(demande du client) : une virgule, deux-points ou des parenthèses à la place.
`tests/e2e_vitrine_agents.php` le vérifie, avec le bilan des traductions de la
vitrine.
