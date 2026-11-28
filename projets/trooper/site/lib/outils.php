<?php
// ============================================================================
//  Trooper — les outils que Claude peut appeler.
//
//  Lire : mémoire, dépôts, code, classes, API (GET seulement), web (côté
//  Claude). Écrire : seulement la mémoire de Troop et sa table de caractère.
//  Tout ce qui touche l'extérieur (pull request) devient une ACTION en
//  attente, que le PDG confirme sur l'écran.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_GENRES_MEMOIRE = ['idee', 'decision', 'fait', 'procedure', 'personne', 'risque', 'savoir_faire'];

function tr_o(string $nom, string $desc, array $props, array $requis = []): array {
    return ['name' => $nom, 'description' => $desc, 'eager_input_streaming' => true,
        'input_schema' => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $requis]];
}

/** Les outils d'un rôle : troop (la conversation), sousagent, audit, dossier. */
function tr_outils(string $role): array {
    $s = fn($d) => ['type' => 'string', 'description' => $d];
    $lecture = [
        tr_o('chercher_memoire', "Cherche dans la mémoire de l'entreprise (idées, décisions, faits, procédures, personnes, risques, savoir-faire du PDG). À faire avant de répondre sur l'entreprise.",
            ['requete' => $s('mots à chercher'), 'genre' => ['type' => 'string', 'enum' => TR_GENRES_MEMOIRE]], ['requete']),
        tr_o('lister_depots', 'Liste les dépôts GitHub connus : nom, compte, langage, dernier push, résumé de l\'audit.', []),
        tr_o('lister_fichiers', 'Liste les fichiers d\'un dépôt (copie locale), éventuellement sous un dossier ou filtrés par motif (ex. *.php).',
            ['depot' => $s('nom du dépôt (compte/nom ou nom)'), 'dossier' => $s('dossier de départ'), 'motif' => $s('motif de nom, ex. *.yml')], ['depot']),
        tr_o('lire_fichier', 'Lit un fichier d\'un dépôt, avec les numéros de ligne (400 lignes par défaut).',
            ['depot' => $s('nom du dépôt'), 'chemin' => $s('chemin dans le dépôt'), 'de' => ['type' => 'integer'], 'a' => ['type' => 'integer']], ['depot', 'chemin']),
        tr_o('chercher_code', 'Cherche une expression régulière dans le code de tous les dépôts (ou de ceux donnés). Rend dépôt/chemin:ligne: texte.',
            ['motif' => $s('expression régulière (PCRE) ou texte'), 'depots' => ['type' => 'array', 'items' => ['type' => 'string']], 'fichiers' => $s('filtre de nom, ex. *.php'), 'max' => ['type' => 'integer']], ['motif']),
        tr_o('chercher_classes', 'Cherche dans l\'index des classes, fonctions, composants et tables de tous les dépôts.',
            ['requete' => $s('nom ou partie du nom'), 'depot' => $s('limiter à un dépôt')], ['requete']),
        tr_o('historique_depot', 'Les derniers commits d\'un dépôt (GitHub).', ['depot' => $s('nom du dépôt'), 'nombre' => ['type' => 'integer']], ['depot']),
        tr_o('lister_api', 'Le registre des API de l\'entreprise : à quoi elles servent, où elles sont appelées, où est la clé (jamais la clé).', []),
        tr_o('appeler_api', 'Appelle une API du registre en LECTURE (GET), avec la clé gardée sur le serveur. Seulement les API marquées « lecture permise ».',
            ['api' => $s('nom de l\'API dans le registre'), 'chemin' => $s('chemin après l\'adresse de base, ex. /v1/balance'), 'parametres' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]], ['api', 'chemin']),
    ];
    $noter = tr_o('noter', "Range une chose dans la mémoire de l'entreprise (pour le PDG et le futur repreneur). Une entrée par idée, décision, fait, procédure, personne, risque ou savoir-faire. Jamais de secret.",
        ['genre' => ['type' => 'string', 'enum' => TR_GENRES_MEMOIRE], 'titre' => $s('titre court'), 'contenu' => $s('le détail, compréhensible par un inconnu : quoi, pourquoi, qui, quand'), 'tags' => $s('mots-clés séparés par des virgules')],
        ['genre', 'titre', 'contenu']);
    if (tr_cockpit()) $lecture = array_merge($lecture, tr_outils_formation($role === 'troop'), [tr_outil_cockpit(), tr_outil_marketing_module(), tr_outil_landing()]);
    if ($role === 'troop') {
        return array_merge($lecture, [
            $noter,
            tr_o('modifier_memoire', 'Corrige ou archive une entrée de la mémoire (par son numéro).',
                ['id' => ['type' => 'integer'], 'titre' => $s('nouveau titre'), 'contenu' => $s('nouveau contenu'), 'genre' => ['type' => 'string', 'enum' => TR_GENRES_MEMOIRE], 'archiver' => ['type' => 'boolean']], ['id']),
            tr_o('affiner_caractere', "Change une règle de ta table de caractère ou d'algorithmes, ou un réglage (humour, franchise, concision, autonomie : 0–100 ; accent : street ou standard), quand le PDG te corrige. Crée une nouvelle version.",
                ['type' => ['type' => 'string', 'enum' => ['caractere', 'algorithme', 'parametre']], 'cle' => $s('clé de la règle (existante pour la modifier, nouvelle pour l\'ajouter)'),
                 'texte' => $s('la règle complète, ou la valeur du réglage'), 'libelle' => $s('nom court affiché'), 'raison' => $s('ce que le PDG a dit'), 'retirer' => ['type' => 'boolean']],
                ['type', 'cle', 'texte', 'raison']),
            tr_o('noter_api', 'Ajoute ou complète une API dans le registre (rôle, adresse, documentation, où est la clé). Jamais la clé.',
                ['nom' => $s('nom'), 'role' => $s('à quoi elle sert'), 'base_url' => $s('adresse de base'), 'doc_url' => $s('documentation'), 'cle_ou' => $s('où la clé est gardée'), 'notes' => $s('remarques')], ['nom']),
            tr_o('lancer_mission', "Lance une mission de fond avec des sous-agents en parallèle (un par dépôt ou par sujet). Le PDG suit l'avancement dans l'onglet Questions ; le résultat revient tout seul.",
                ['titre' => $s('titre court'), 'consigne' => $s('le but de la mission'),
                 'sous_taches' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['titre' => ['type' => 'string'], 'consigne' => ['type' => 'string'], 'depots' => ['type' => 'array', 'items' => ['type' => 'string']]], 'required' => ['titre', 'consigne']]]],
                ['titre', 'consigne', 'sous_taches']),
            tr_o('lancer_audit', "Lance l'audit général : copie à jour de chaque dépôt, puis un sous-agent auditeur par dépôt (inventaire, langages, dépendances, secrets exposés, tests, classes, dette, API), puis la synthèse.",
                ['depots' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'limiter à ces dépôts (sinon tous)']]),
            tr_o('synchroniser', 'Relit la liste des dépôts sur GitHub et met à jour leurs copies locales, l\'index des classes et les API détectées.', []),
            tr_o('etat_missions', 'L\'état des missions en cours ou récentes, et leurs résultats.', ['id' => ['type' => 'integer']]),
            tr_o('proposer_pull_request', 'Propose un changement de code : le PDG le voit et confirme sur l\'écran ; seulement alors une branche et une pull request sont créées.',
                ['depot' => $s('dépôt'), 'titre' => $s('titre de la PR'), 'description' => $s('pourquoi et quoi'),
                 'fichiers' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['chemin' => ['type' => 'string'], 'contenu' => ['type' => 'string', 'description' => 'le fichier COMPLET après changement']], 'required' => ['chemin', 'contenu']]]],
                ['depot', 'titre', 'description', 'fichiers']),
        ]);
    }
    $fin = tr_o('rendre_rapport', 'Termine ta tâche : ton rapport en markdown (vérifié, trouvé avec dépôt/chemin:ligne, incertain) et un résumé de deux phrases.',
        ['rapport' => $s('rapport en markdown'), 'resume' => $s('deux phrases')], ['rapport', 'resume']);
    $o = array_merge($lecture, [$noter, $fin]);
    if ($role === 'audit') {
        $o[] = tr_o('enregistrer_audit', "Enregistre l'audit d'un dépôt (avant rendre_rapport).",
            ['depot' => $s('dépôt'), 'resume' => $s('à quoi sert le dépôt, en 2 ou 3 phrases'), 'audit' => $s('l\'audit complet en markdown'),
             'api' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['nom' => ['type' => 'string'], 'role' => ['type' => 'string'], 'base_url' => ['type' => 'string'], 'cle_ou' => ['type' => 'string']], 'required' => ['nom', 'role']]],
             'classes' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['nom' => ['type' => 'string'], 'fichier' => ['type' => 'string'], 'role' => ['type' => 'string']], 'required' => ['nom', 'role']]]],
            ['depot', 'resume', 'audit']);
    }
    if ($role === 'dossier') {
        $o[] = tr_o('ecrire_chapitre', 'Écrit (ou remplace) un chapitre du dossier du repreneur, en markdown.',
            ['chapitre' => $s('identifiant du chapitre'), 'titre' => $s('titre'), 'contenu' => $s('markdown')], ['chapitre', 'titre', 'contenu']);
    }
    return $o;
}

/** La Formation du cockpit (consultant_BO) : le Manuel du réseau, les SOP, le référentiel, les formations, les
 *  examens, la médiathèque — par l'API du cockpit (/formation/api/cockpit/formation/…), comme son écran. */
const TR_FORMATION_ROUTES = <<<'TXT'
Lectures (GET) :
- /formation/manuel : le manuel opératoire (parties Pré-ouverture, Ouverture, Opérationnel, Formation continue ; procédures et vidéos)
- /formation/referentiel : le référentiel RH (postes, niveaux, compétences, formations, procédures) ; /formation/liens ; /formation/v25 (référentiel v25)
- /formation/competence?id=, /formation/niveau?id=, /formation/procedure?id=, /formation/formation?id=, /formation/ressource?id= : une fiche
- /formation/carte : la carte des métiers ; /formation/recherche?q= : chercher dans tout le catalogue
- /formation/sop/liste : les SOP ; /formation/sop/fiche/<code> : une SOP ; /formation/sop/fiche/<code>/versions/<v> ; /formation/sop/manuel ; /formation/sop/competences ; /formation/sop/equipe (suivi par personne) ; /formation/sop/fil
- /formation/ref : le référentiel commun (guides) ; /formation/ref/correspondance ; /formation/ref/fiches… (fiches techniques)
- /formation/continue… : la formation continue (types, dossiers par boutique) ; /formation/examens : la banque de questions des examens ; /formation/mediatheque : les vidéos
Écritures :
- POST /formation/sop/fiche (créer une SOP) ; PUT /formation/sop/fiche/<code> (publier une version) ; PATCH /formation/sop/fiche/<code> (réglages)
- PATCH /formation/manuel/procedure/<id> ; PATCH /formation/manuel/formation/FO-<n> ; PATCH /formation/competences/<id>
- POST /formation/niveau/<id>/competences ; POST /formation/examens/questions ; POST /formation/examens/valider {ids} ; POST /formation/ref/correspondance/proposer
Avant d'écrire, lis la fiche (GET) pour connaître ses champs exacts, et n'envoie que ce qui change.
TXT;

function tr_outils_formation(bool $ecrire): array {
    $s = fn($d) => ['type' => 'string', 'description' => $d];
    $o = [tr_o('formation_lire', "Lit la Formation de L'Atelier By (Manuel du réseau, SOP, référentiel, formations, examens, médiathèque) par l'API du cockpit.
" . TR_FORMATION_ROUTES,
        ['chemin' => $s('chemin commençant par /formation/, ex. /formation/sop/liste'), 'parametres' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]], ['chemin'])];
    if ($ecrire) $o[] = tr_o('formation_ecrire', "Écrit dans la Formation (créer ou modifier une SOP, une procédure du manuel, une compétence, une question d'examen…) par l'API du cockpit. Les suppressions (DELETE) attendent la confirmation du PDG sur l'écran. Les routes : voir formation_lire.",
        ['methode' => ['type' => 'string', 'enum' => ['POST', 'PUT', 'PATCH', 'DELETE']], 'chemin' => $s('chemin commençant par /formation/'),
         'corps' => ['type' => 'object', 'description' => 'le corps JSON de la requête'], 'pourquoi' => $s('ce que ça change, en une phrase (gardé dans le journal de Troop)')],
        ['methode', 'chemin', 'pourquoi']);
    return $o;
}

/** Les données du cockpit en LECTURE (28/11/2026, Sam : « il doit avoir accès aux mêmes données que les dashboards et
 *  le back office ») : toute l'API qui sert le dashboard magasin et le back office du cockpit, en GET, en siège. Fermées
 *  à Troop : le coffre-fort, l'authentification et l'accès, l'administration, et les routes qui lancent un travail. */
const TR_COCKPIT_INTERDITS = '~^/(coffre|auth|acces|admin)(/|$)|/(cron|sync|tick|webhook|test|tester|generer|envoyer|envoi|importer|import|purger|relance|publier)(/|$)~';
const TR_COCKPIT_ROUTES = <<<'TXT'
Lectures (GET), les mêmes que le dashboard magasin et le back office du cockpit (beaucoup prennent ?shop=<id> et une période) :
- Réseau : /stores (magasins), /stores/perf, /franchises, /consultants, /centrale…, /benchmarks…, /kpi-table…, /targets, /scoring…
- Ventes et analyse : /ventes… (64 routes : jour, semaine, mois, année, produits, canaux, historique), /analyse…, /croisements…, /historique…, /kpi…
- Exploitation du magasin : /exploitation… (commandes, tâches, temps morts, équipe), /caisse…, /stock…, /tresorerie…, /taches, /planning, /cadence…
- Production et produits : /production…, /produits…, /products…, /rayons, /planogramme…, /fournisseurs…, /referentiels…
- Pilotage consultant : /visites…, /suivi…, /plan…, /plans, /rapports…, /verification…, /helpdesk…, /reclamations, /dossiers…, /journal…, /projects…
- Marketing : /marketing… (campagnes, hub, mesure, budget, KPI, agences, avis, newsletter, social, brand-guard), /fonds, /visibilite, /metadonnee…, /fidelite…, /promo…, /promotions…, /promos-magasin
- Formation : /formation… ; Tablettes : /tablette/book, /tablette/objectifs, /tablette/remarques ; PWA : /pwa… ; IA : /ia…, /assistant…
Une route inconnue répond 404 : essaie le segment voisin. Les données de clients et d'employés ne se répètent pas à voix haute.
TXT;

function tr_outil_cockpit(): array {
    return tr_o('cockpit_lire', "Lit les données de L'Atelier By comme le dashboard magasin et le back office du cockpit (lecture seule : rien ne s'écrit).\n" . TR_COCKPIT_ROUTES,
        ['chemin' => ['type' => 'string', 'description' => 'chemin de l\'API du cockpit, ex. /ventes/semaine ou /marketing/mesure (paramètres à part)'],
         'parametres' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]], ['chemin']);
}

function tr_chemin_cockpit(string $chemin): string {
    $chemin = '/' . ltrim(trim($chemin), '/');
    if (!preg_match('~^/[A-Za-z0-9_./\-]*$~', $chemin) || str_contains($chemin, '..')) throw new InvalidArgumentException('chemin invalide (paramètres à part)');
    if (preg_match(TR_COCKPIT_INTERDITS, $chemin)) throw new InvalidArgumentException('route fermée à Troop (coffre-fort, accès, administration, ou elle lance un travail)');
    return $chemin;
}

/** Le module Marketing (dépôt marketing, servi à /marketing/) et le site public Landing (dépôt landing, servi à
 *  /landing/), en LECTURE (28/11/2026, Sam : « relie aussi landing et marketing à Troop »). Le module : son API,
 *  avec le jeton de service que le cockpit présente déjà (X-Marketing-Service, fichier service-token lisible par
 *  www-data), comme marketingAppel ; GET seulement. Landing : son API publique de contenu (lp_api.php?r=…). */
const TR_LANDING_ROUTES = ['all', 'hero', 'seasonal', 'collabs', 'highlights', 'offers', 'franchise', 'shops', 'shop_photos', 'shop_info',
    'season_photos', 'seasons', 'catalog', 'pickers', 'families', 'franchise_page', 'legal', 'footer', 'nav', 'i18n', 'params', 'app',
    'services', 'sections', 'od', 'galette', 'od_zones', 'campaigns', 'seo'];

function tr_outil_marketing_module(): array {
    return tr_o('marketing_module_lire', "Lit le module Marketing (l'application des campagnes, catalogues imprimés, Social, signage) par son API, en lecture seule. Chemins après /api/v1/marketing, par exemple : /campaigns, /campaigns/calendar, /campaigns/<id>, /campaigns/<id>/monitor, /campaigns/<id>/leads, /campaign-offers, /campaign-types, /shops, /brands, /references, /offer-items, /funds/ledger, /funds/levers, /funds/recurrences, /roi, /roi/quarterly. Le registre complet : dépôt marketing, docs/API_REGISTRY.md.",
        ['chemin' => ['type' => 'string', 'description' => 'chemin après /api/v1/marketing, ex. /campaigns/calendar'], 'parametres' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]], ['chemin']);
}

function tr_outil_landing(): array {
    return tr_o('landing_lire', "Lit le site public de L'Atelier By (landing : accueil, saisons, offres, boutiques, catalogue public, page franchise, textes, SEO, campagnes affichées) par son API publique, en lecture seule.",
        ['route' => ['type' => 'string', 'enum' => TR_LANDING_ROUTES], 'parametres' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]], ['route']);
}

/** Un GET hors cockpit (module Marketing, Landing), sans cookie du siège. */
function tr_get(string $url, array $entetes = []): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPGET => true, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'User-Agent: trooper'], $entetes)]);
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new RuntimeException('injoignable : ' . $err);
    return [$code, (string) $r];
}

function tr_jeton_marketing(): string {
    $f = (string) (tr_reglage_cockpit('marketingServiceTokenFile') ?: (getenv('TROOPER_MARKETING_JETON_FICHIER') ?: '/var/www/private/marketing/service-token'));
    $j = is_readable($f) ? trim((string) @file_get_contents($f)) : '';
    return strlen($j) >= 32 ? $j : '';
}

/** Un appel à l'API du cockpit, en SIÈGE (cookie signé fabriqué ici, 5 minutes : Troop est déjà connecté au siège). */
function tr_chemin_formation(string $chemin): string {
    $chemin = '/' . ltrim(trim($chemin), '/');
    if (!preg_match('~^/formation/[A-Za-z0-9_./\-]*$~', $chemin) || str_contains($chemin, '..')) throw new InvalidArgumentException('chemin de la Formation invalide (/formation/…)');
    if (str_starts_with($chemin, '/formation/sop/tablette/')) throw new InvalidArgumentException('les routes des tablettes ne sont pas pour Troop');
    return $chemin;
}

function tr_cockpit_api(string $methode, string $chemin, array $params = [], $corps = null, string $domaine = 'formation'): array {
    $base = rtrim((string) (getenv('TROOPER_COCKPIT_URL') ?: 'http://127.0.0.1'), '/');
    if ($domaine === 'cockpit') {
        if ($methode !== 'GET') throw new InvalidArgumentException('les données du cockpit sont en lecture seule');
        $chemin = tr_chemin_cockpit($chemin);
        $url = $base . rtrim((string) (getenv('TROOPER_COCKPIT_CHEMIN') ?: '/consulant_bo'), '/') . '/api/cockpit' . $chemin;
    } else {
        $chemin = tr_chemin_formation($chemin);
        $url = $base . '/formation/api/cockpit' . $chemin;
    }
    $url .= $params ? '?' . http_build_query($params) : '';
    $secret = (string) tr_reglage_cockpit('authSecret');
    $h = ['Accept: application/json', 'Content-Type: application/json', 'User-Agent: trooper'];
    if ($secret !== '') { $exp = time() + 300; $h[] = 'Cookie: ' . TR_COOKIE_SIEGE . '=' . $exp . '.' . hash_hmac('sha256', (string) $exp, $secret); }
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => false]);
    if ($corps !== null && $methode !== 'GET') curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new RuntimeException('cockpit injoignable : ' . $err);
    return [$code, (string) $r];
}

/** Les outils côté Claude (recherche et lecture web), si permis. */
function tr_outils_serveur(): array {
    if (tr_reglage('web') !== '1') return [];
    return [['type' => 'web_search_20260209', 'name' => 'web_search', 'max_uses' => 5], ['type' => 'web_fetch_20260209', 'name' => 'web_fetch', 'max_uses' => 5]];
}

/** Ce que le robot fait pendant un outil : [humeur, phrase de statut]. */
function tr_outil_statut(string $nom, $in): array {
    $d = is_object($in) ? (array) $in : [];
    return match ($nom) {
        'chercher_memoire' => ['cherche', 'Je fouille la mémoire : ' . ($d['requete'] ?? '')],
        'lister_depots' => ['cherche', 'Je passe les dépôts en revue'],
        'lister_fichiers' => ['lit-code', 'J\'ouvre ' . ($d['depot'] ?? '')],
        'lire_fichier' => ['lit-code', 'Je lis ' . ($d['depot'] ?? '') . '/' . ($d['chemin'] ?? '')],
        'chercher_code' => ['cherche', 'Je cherche « ' . mb_substr((string) ($d['motif'] ?? ''), 0, 40) . ' » dans le code'],
        'chercher_classes' => ['cherche', 'Je cherche la classe ' . ($d['requete'] ?? '')],
        'historique_depot' => ['nostalgique', 'Je relis les commits de ' . ($d['depot'] ?? '')],
        'lister_api', 'noter_api' => ['connexion', 'Je regarde le registre des API'],
        'appeler_api' => ['connexion', 'J\'appelle ' . ($d['api'] ?? 'l\'API')],
        'noter' => ['memorise', 'Je note : ' . ($d['titre'] ?? '')],
        'modifier_memoire' => ['memorise', 'Je corrige la mémoire'],
        'affiner_caractere' => ['daccord', 'Je change ma table de caractère'],
        'lancer_mission' => ['delegue', 'J\'envoie l\'escouade'],
        'lancer_audit' => ['audit', 'Je lance l\'audit général'],
        'synchroniser' => ['synchro', 'Je synchronise les dépôts'],
        'etat_missions' => ['concentre', 'Je regarde où en sont les missions'],
        'proposer_pull_request' => ['attend', 'Je prépare une pull request à valider'],
        'marketing_module_lire' => ['cherche', 'Je regarde le module Marketing : ' . ($d['chemin'] ?? '')],
        'landing_lire' => ['cherche', 'Je regarde le site public : ' . ($d['route'] ?? '')],
        'cockpit_lire' => ['cherche', 'Je regarde le cockpit : ' . ($d['chemin'] ?? '')],
        'formation_lire' => ['lit-code', 'J\'ouvre la Formation : ' . ($d['chemin'] ?? '')],
        'formation_ecrire' => ['memorise', 'J\'écris dans la Formation : ' . ($d['pourquoi'] ?? ($d['chemin'] ?? ''))],
        'web_search' => ['cherche', 'Je cherche sur le web'],
        'web_fetch' => ['cherche', 'Je lis une page web'],
        default => ['concentre', $nom],
    };
}

/**
 * Exécute un appel d'outil. $ctx : ['question_id', 'mission_id', 'role'].
 * Rend [texte du résultat, est-ce une erreur].
 */
function tr_outil_executer(string $nom, $entree, array $ctx): array {
    $in = is_object($entree) ? json_decode(json_encode($entree), true) : [];
    $ent = fn(string $k, int $def = 0) => isset($in[$k]) ? (int) $in[$k] : $def;
    $txt = fn(string $k) => trim((string) ($in[$k] ?? ''));
    try {
        switch ($nom) {
            case 'chercher_memoire': {
                $mots = array_filter(preg_split('/\s+/u', mb_strtolower($txt('requete'))), fn($m) => mb_strlen($m) > 1);
                $w = ['archive = 0']; $p = [];
                if ($txt('genre') !== '') { $w[] = 'genre = ?'; $p[] = $txt('genre'); }
                $ou = [];
                foreach (array_slice($mots, 0, 8) as $m) { $ou[] = '(LOWER(titre) LIKE ? OR LOWER(contenu) LIKE ? OR LOWER(tags) LIKE ?)'; array_push($p, "%$m%", "%$m%", "%$m%"); }
                if ($ou) $w[] = '(' . implode(' OR ', $ou) . ')';
                $r = tr_tous('SELECT id, genre, titre, contenu, tags, cree FROM troop_memoire WHERE ' . implode(' AND ', $w) . ' ORDER BY maj DESC LIMIT 30', $p);
                if (!$r) return ['Rien dans la mémoire sur ce sujet. C\'est peut-être une question à poser au PDG.', false];
                return [implode("\n\n", array_map(fn($x) => "#{$x['id']} [{$x['genre']}] {$x['titre']} ({$x['cree']})\n" . tr_couper((string) $x['contenu'], 1500), $r)), false];
            }
            case 'noter': {
                $g = $txt('genre');
                if (!in_array($g, TR_GENRES_MEMOIRE, true)) return ['genre inconnu', true];
                if ($txt('titre') === '') return ['titre vide', true];
                $contenu = tr_sans_secret($txt('contenu'));
                $id = tr_inserer('troop_memoire', ['genre' => $g, 'titre' => mb_substr(tr_sans_secret($txt('titre')), 0, 255), 'contenu' => $contenu,
                    'tags' => mb_substr($txt('tags'), 0, 255), 'source' => ($ctx['role'] ?? 'troop') === 'troop' ? 'voix' : 'audit',
                    'question_id' => $ctx['question_id'] ?? null, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
                return ["Noté (#$id, $g).", false];
            }
            case 'modifier_memoire': {
                $r = tr_un('SELECT * FROM troop_memoire WHERE id = ?', [$ent('id')]);
                if (!$r) return ['entrée introuvable', true];
                $l = ['maj' => tr_maintenant()];
                if ($txt('titre') !== '') $l['titre'] = mb_substr(tr_sans_secret($txt('titre')), 0, 255);
                if ($txt('contenu') !== '') $l['contenu'] = tr_sans_secret($txt('contenu'));
                if (in_array($txt('genre'), TR_GENRES_MEMOIRE, true)) $l['genre'] = $txt('genre');
                if (!empty($in['archiver'])) $l['archive'] = 1;
                tr_maj('troop_memoire', (int) $r['id'], $l);
                return ['Mémoire #' . $r['id'] . ' mise à jour.', false];
            }
            case 'affiner_caractere': {
                $r = tr_regle_ecrire($txt('type'), $txt('cle'), $txt('texte'), 'troop', $txt('raison'), $txt('libelle') ?: null, !empty($in['retirer']) ? false : null);
                return ['Table de caractère : version ' . tr_caractere_version() . ' (« ' . $r['libelle'] . ' », version ' . $r['version'] . ' de la règle). Elle s\'applique dès ta prochaine réponse.', false];
            }
            case 'lister_depots': {
                $r = tr_tous('SELECT nom_complet, langage, prive, pousse, instantane, fichiers, resume, description FROM troop_depots WHERE actif = 1 ORDER BY pousse DESC');
                if (!$r) return ['Aucun dépôt connu : il faut un jeton GitHub dans la roue (Dépôts et API), puis synchroniser.', false];
                return [implode("\n", array_map(fn($d) => "- {$d['nom_complet']} [" . ($d['langage'] ?: '?') . ($d['prive'] ? ', privé' : '') . "] push {$d['pousse']}"
                    . ($d['instantane'] ? ", copie du {$d['instantane']} ({$d['fichiers']} fichiers)" : ', pas encore copié')
                    . (($d['resume'] ?: $d['description']) ? ' — ' . mb_substr((string) ($d['resume'] ?: $d['description']), 0, 300) : ''), $r)), false];
            }
            case 'lister_fichiers': {
                $d = tr_depot($txt('depot'));
                $f = tr_fichiers($d);
                if (!$f) return ["{$d['nom_complet']} n'a pas encore de copie locale : lance synchroniser.", true];
                $dos = trim($txt('dossier'), '/');
                if ($dos !== '') $f = array_values(array_filter($f, fn($x) => str_starts_with($x, $dos . '/')));
                if ($txt('motif') !== '') $f = array_values(array_filter($f, fn($x) => fnmatch($txt('motif'), basename($x)) || fnmatch($txt('motif'), $x)));
                return [count($f) . " fichiers\n" . tr_couper(implode("\n", array_slice($f, 0, 800)), 40000), false];
            }
            case 'lire_fichier':
                return [tr_lire_fichier(tr_depot($txt('depot')), $txt('chemin'), max(1, $ent('de', 1)), $ent('a')), false];
            case 'chercher_code': {
                $r = tr_chercher_code($txt('motif'), (array) ($in['depots'] ?? []), $txt('fichiers'), min(150, max(1, $ent('max', 60))));
                return [$r ? implode("\n", $r) : 'Aucun résultat (les dépôts sans copie locale ne sont pas fouillés).', false];
            }
            case 'chercher_classes': {
                $p = ['%' . mb_strtolower($txt('requete')) . '%']; $w = 'LOWER(nom) LIKE ?';
                if ($txt('depot') !== '') { $w .= ' AND depot = ?'; $p[] = tr_depot($txt('depot'))['nom_complet']; }
                $r = tr_tous("SELECT depot, fichier, ligne, nom, genre, signature, resume FROM troop_classes WHERE $w ORDER BY LENGTH(nom), nom LIMIT 60", $p);
                return [$r ? implode("\n", array_map(fn($c) => "{$c['depot']}/{$c['fichier']}:{$c['ligne']} {$c['genre']} {$c['nom']} — " . ($c['resume'] ?: $c['signature']), $r)) : 'Aucune classe de ce nom dans l\'index.', false];
            }
            case 'historique_depot': {
                $d = tr_depot($txt('depot'));
                [$c, $l] = tr_gh('GET', '/repos/' . $d['nom_complet'] . '/commits?per_page=' . min(50, max(1, $ent('nombre', 15))), null, (int) $d['jeton']);
                if ($c !== 200 || !is_array($l)) return ["GitHub : HTTP $c", true];
                return [implode("\n", array_map(fn($x) => substr((string) $x['sha'], 0, 7) . ' ' . substr((string) ($x['commit']['author']['date'] ?? ''), 0, 10) . ' ' . ($x['commit']['author']['name'] ?? '') . ' — ' . strtok((string) $x['commit']['message'], "\n"), $l)), false];
            }
            case 'lister_api': {
                $r = tr_tous('SELECT * FROM troop_api ORDER BY nom');
                if (!$r) return ['Registre vide : synchronise les dépôts pour détecter les API, ou ajoute-les (noter_api).', false];
                return [implode("\n\n", array_map(fn($a) => "{$a['nom']} — " . ($a['role'] ?: 'rôle à préciser') . "\n  adresse : {$a['base_url']}" . ($a['hotes'] ? " (hôtes : {$a['hotes']})" : '')
                    . ($a['cle_ou'] ? "\n  clé : {$a['cle_ou']}" : '') . ($a['etat'] ? "\n  état : {$a['etat']}" : '') . ((int) $a['lecture'] ? "\n  lecture permise (appeler_api)" : '')
                    . ($a['depots'] ? "\n  appelée dans : " . implode(', ', array_slice(explode("\n", (string) $a['depots']), 0, 5)) : ''), $r)), false];
            }
            case 'noter_api': {
                if ($txt('nom') === '') return ['nom vide', true];
                $r = tr_un('SELECT * FROM troop_api WHERE nom = ?', [$txt('nom')]);
                $l = ['maj' => tr_maintenant()];
                foreach (['role', 'base_url', 'doc_url', 'cle_ou', 'notes'] as $k) if ($txt($k) !== '') $l[$k] = tr_sans_secret($txt($k));
                if ($r) tr_maj('troop_api', (int) $r['id'], $l); else tr_inserer('troop_api', $l + ['nom' => $txt('nom'), 'source' => 'troop']);
                return ['Registre des API à jour : ' . $txt('nom'), false];
            }
            case 'appeler_api':
                return [tr_appeler_api($txt('api'), $txt('chemin'), (array) ($in['parametres'] ?? [])), false];
            case 'lancer_mission': {
                $st = array_values(array_filter((array) ($in['sous_taches'] ?? []), fn($x) => is_array($x) && !empty($x['consigne'])));
                if (!$st) return ['il faut au moins une sous-tâche', true];
                $id = tr_mission_creer($txt('titre'), $txt('consigne'), $st, $ctx['question_id'] ?? null);
                return ["Mission #$id lancée : " . count($st) . " sous-agent(s), " . (int) tr_reglage('sousagents.max') . " au plus en même temps. Le résultat te sera donné dans le contexte quand elle sera finie.", false];
            }
            case 'lancer_audit': {
                $id = tr_audit_lancer((array) ($in['depots'] ?? []), $ctx['question_id'] ?? null);
                return ["Audit général lancé (mission #$id) : d'abord la copie des dépôts, puis un auditeur par dépôt, puis la synthèse.", false];
            }
            case 'synchroniser': {
                $id = tr_mission_simple('synchro', 'Synchroniser les dépôts', [], $ctx['question_id'] ?? null);
                return ["Synchronisation lancée (mission #$id).", false];
            }
            case 'etat_missions':
                return [tr_missions_resume($ent('id')), false];
            case 'proposer_pull_request': {
                $d = tr_depot($txt('depot'));
                $f = array_values(array_filter((array) ($in['fichiers'] ?? []), fn($x) => is_array($x) && isset($x['chemin'], $x['contenu'])));
                if (!$f) return ['aucun fichier', true];
                foreach ($f as $x) tr_chemin_sur((string) $x['chemin']);
                $id = tr_inserer('troop_actions', ['question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'pull_request',
                    'titre' => mb_substr($txt('titre'), 0, 255), 'params' => json_encode(['depot' => $d['nom_complet'], 'titre' => $txt('titre'), 'description' => $txt('description'), 'fichiers' => $f], JSON_UNESCAPED_UNICODE),
                    'statut' => 'attente', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
                return ["Pull request #$id en attente : le PDG voit la proposition (" . count($f) . " fichier(s) dans {$d['nom_complet']}) et doit la confirmer sur l'écran. Rien n'est encore envoyé.", false];
            }
            case 'formation_lire': {
                if (!tr_cockpit()) return ['la Formation n\'existe que dans le cockpit (consultant_BO)', true];
                [$code, $txt] = tr_cockpit_api('GET', $txt('chemin'), array_map('strval', (array) ($in['parametres'] ?? [])));
                return ["HTTP $code\n" . tr_couper(tr_sans_secret($txt), 40000), $code >= 400];
            }
            case 'cockpit_lire': {
                if (!tr_cockpit()) return ['les données du cockpit n\'existent que dans consultant_BO', true];
                [$code, $txt] = tr_cockpit_api('GET', $txt('chemin'), array_map('strval', (array) ($in['parametres'] ?? [])), null, 'cockpit');
                return ["HTTP $code\n" . tr_couper(tr_sans_secret($txt), 40000), $code >= 400];
            }
            case 'marketing_module_lire': {
                if (!tr_cockpit()) return ['le module Marketing se lit depuis consultant_BO', true];
                $c = '/' . ltrim($txt('chemin'), '/');
                if (!preg_match('~^/[A-Za-z0-9_./\-]*$~', $c) || str_contains($c, '..')) return ['chemin invalide (paramètres à part)', true];
                if (preg_match('~^/session|/(print|generate|export)(/|$)~', $c)) return ['route fermée à Troop', true];
                $base = rtrim((string) (getenv('TROOPER_MARKETING_URL') ?: 'http://127.0.0.1/marketing/api/v1/marketing'), '/');
                $j = tr_jeton_marketing();
                $p = array_map('strval', (array) ($in['parametres'] ?? []));
                [$code, $rep] = tr_get($base . $c . ($p ? '?' . http_build_query($p) : ''), $j !== '' ? ['X-Marketing-Service: ' . $j] : []);
                if ($j !== '') $rep = str_replace($j, '[jeton]', $rep);
                return ["HTTP $code" . ($j === '' ? ' (jeton de service du module introuvable sur ce serveur)' : '') . "\n" . tr_couper(tr_sans_secret($rep), 40000), $code >= 400];
            }
            case 'landing_lire': {
                if (!in_array($txt('route'), TR_LANDING_ROUTES, true)) return ['route inconnue : ' . implode(', ', TR_LANDING_ROUTES), true];
                $base = rtrim((string) (getenv('TROOPER_LANDING_URL') ?: 'http://127.0.0.1/landing'), '/');
                $p = ['r' => $txt('route')] + array_map('strval', (array) ($in['parametres'] ?? []));
                [$code, $rep] = tr_get($base . '/lp_api.php?' . http_build_query($p));
                return ["HTTP $code\n" . tr_couper(tr_sans_secret($rep), 40000), $code >= 400];
            }
            case 'formation_ecrire': {
                if (!tr_cockpit()) return ['la Formation n\'existe que dans le cockpit (consultant_BO)', true];
                $m = strtoupper($txt('methode'));
                if (!in_array($m, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) return ['méthode : POST, PUT, PATCH ou DELETE', true];
                $chemin = $txt('chemin'); $corps = $in['corps'] ?? null;
                tr_chemin_formation($chemin);   // un chemin invalide est refusé avant tout, même pour une suppression en attente
                $params = json_encode(['methode' => $m, 'chemin' => $chemin, 'corps' => $corps], JSON_UNESCAPED_UNICODE);
                if ($m === 'DELETE') {
                    $id = tr_inserer('troop_actions', ['question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'formation',
                        'titre' => mb_substr('Formation : ' . $txt('pourquoi'), 0, 255), 'params' => $params, 'statut' => 'attente', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
                    return ["Suppression #$id en attente : le PDG la confirme sur l'écran. Rien n'est encore supprimé.", false];
                }
                [$code, $rep] = tr_cockpit_api($m, $chemin, [], $corps);
                tr_inserer('troop_actions', ['question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'formation',
                    'titre' => mb_substr('Formation : ' . $txt('pourquoi'), 0, 255), 'params' => $params, 'statut' => $code < 400 ? 'fait' : 'erreur',
                    'resultat' => "$m $chemin → HTTP $code", 'signale' => 1, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
                return ["$m $chemin → HTTP $code\n" . tr_couper(tr_sans_secret($rep), 8000), $code >= 400];
            }
            case 'enregistrer_audit': {
                $d = tr_depot($txt('depot'));
                tr_maj('troop_depots', (int) $d['id'], ['resume' => mb_substr($txt('resume'), 0, 2000), 'audit' => $txt('audit'), 'audit_maj' => tr_maintenant()]);
                foreach ((array) ($in['api'] ?? []) as $a) {
                    if (!is_array($a) || empty($a['nom'])) continue;
                    $r = tr_un('SELECT * FROM troop_api WHERE nom = ?', [(string) $a['nom']]);
                    $l = ['role' => tr_sans_secret((string) ($a['role'] ?? '')), 'maj' => tr_maintenant()];
                    if (!empty($a['base_url'])) $l['base_url'] = (string) $a['base_url'];
                    if (!empty($a['cle_ou'])) $l['cle_ou'] = tr_sans_secret((string) $a['cle_ou']);
                    if ($r) { if ((string) $r['role'] !== '' && $l['role'] !== '' && !str_contains((string) $r['role'], $l['role'])) $l['role'] = $r['role'] . "\n" . $l['role']; tr_maj('troop_api', (int) $r['id'], $l); }
                    else tr_inserer('troop_api', $l + ['nom' => (string) $a['nom'], 'source' => 'audit', 'depots' => $d['nom_complet']]);
                }
                foreach ((array) ($in['classes'] ?? []) as $c) {
                    if (!is_array($c) || empty($c['nom'])) continue;
                    $q = tr_un('SELECT id FROM troop_classes WHERE depot = ? AND nom = ?' . (!empty($c['fichier']) ? ' AND fichier = ?' : ''), array_merge([$d['nom_complet'], (string) $c['nom']], !empty($c['fichier']) ? [(string) $c['fichier']] : []));
                    if ($q) tr_maj('troop_classes', (int) $q['id'], ['resume' => (string) ($c['role'] ?? '')]);
                    else tr_inserer('troop_classes', ['depot' => $d['nom_complet'], 'fichier' => (string) ($c['fichier'] ?? ''), 'ligne' => 0, 'nom' => mb_substr((string) $c['nom'], 0, 190), 'genre' => 'module', 'langage' => '', 'signature' => '', 'resume' => (string) ($c['role'] ?? '')]);
                }
                return ['Audit de ' . $d['nom_complet'] . ' enregistré.', false];
            }
            case 'ecrire_chapitre': {
                $ch = preg_replace('/[^a-z0-9_-]/', '', strtolower($txt('chapitre')));
                if ($ch === '') return ['chapitre invalide', true];
                $r = tr_un('SELECT id FROM troop_dossier WHERE chapitre = ?', [$ch]);
                $l = ['titre' => mb_substr($txt('titre'), 0, 255), 'contenu' => tr_sans_secret($txt('contenu')), 'maj' => tr_maintenant()];
                if ($r) tr_maj('troop_dossier', (int) $r['id'], $l);
                else tr_inserer('troop_dossier', $l + ['chapitre' => $ch, 'ordre' => (int) tr_val('SELECT COALESCE(MAX(ordre),0)+1 FROM troop_dossier')]);
                return ["Chapitre « {$l['titre']} » écrit.", false];
            }
        }
        return ["outil inconnu : $nom", true];
    } catch (InvalidArgumentException $e) {
        return [$e->getMessage(), true];
    } catch (Throwable $e) {
        error_log('trooper outil ' . $nom . ' : ' . $e->getMessage());
        return ['échec : ' . tr_sans_secret($e->getMessage()), true];
    }
}

/** GET sur une API du registre marquée « lecture permise », avec la clé du serveur. */
function tr_appeler_api(string $nom, string $chemin, array $params): string {
    $a = tr_un('SELECT * FROM troop_api WHERE nom = ?', [$nom]);
    if (!$a) throw new InvalidArgumentException("API inconnue : $nom");
    if (!(int) $a['lecture']) throw new InvalidArgumentException("La lecture de $nom n'est pas permise : le PDG l'active dans la roue (Dépôts et API).");
    $base = rtrim((string) $a['base_url'], '/');
    if (!preg_match('~^https://[a-z0-9.-]+(:\d+)?(/.*)?$~i', $base)) throw new InvalidArgumentException('adresse de base invalide (https seulement)');
    $chemin = '/' . ltrim($chemin, '/');
    if (str_contains($chemin, '..') || preg_match('~^//|://~', $chemin)) throw new InvalidArgumentException('chemin invalide');
    $url = $base . $chemin . ($params ? (str_contains($chemin, '?') ? '&' : '?') . http_build_query($params) : '');
    $h = ['Accept: application/json', 'User-Agent: trooper'];
    $cle = (string) tr_reglage('api.' . $a['id'] . '.cle', '');
    if ($cle !== '') $h[] = $a['en_tete'] . ': ' . ($a['prefixe'] !== '' ? $a['prefixe'] . ' ' : '') . $cle;
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPGET => true]);
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    tr_maj('troop_api', (int) $a['id'], ['etat' => "GET $chemin → HTTP $code le " . tr_maintenant()]);
    $txt = (string) $r;
    if ($cle !== '') $txt = str_replace($cle, '[clé]', $txt);
    return "HTTP $code\n" . tr_couper(tr_sans_secret($txt), 20000);
}
