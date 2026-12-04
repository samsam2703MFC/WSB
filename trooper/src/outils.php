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

// Ce qu'un outil renvoie à Claude, en caractères (40 000 jusqu'au 29/11/2026) : chaque retour reste dans la conversation
// et repart à chaque question.
const TR_SORTIE_MAX = 15000;

/** L'outil graphique (Troop et les rapports des postes). */
function tr_outil_graphique(): array {
    $s = fn($d) => ['type' => 'string', 'description' => $d];
    return tr_o('graphique', "Montre un graphique à l'écran, sous ta réponse (barres, barres empilées, courbe, aire, camembert). Les chiffres viennent de ce que tu as LU (outils), jamais inventés. Une seule échelle ; 5 séries au plus ; 60 étiquettes au plus. Aux couleurs du design system : donne à chaque série son rôle quand il y en a un (realise = le chiffre du moment, precedent = l'an passé ou la période d'avant, objectif = l'objectif, reseau = la moyenne du réseau). Ex. « le trafic d'un magasin sur 5 semaines » : cockpit_lire /ventes/semaines?shop=<son id>&vue=semaine&n=5, puis une courbe des tickets (role realise) avec ceux de l'an passé (n1, role precedent). Courbe/aire pour une évolution dans le temps ; barres pour comparer ; camembert seulement pour les parts d'un tout (6 parts au plus). À l'oral, dis la conclusion, pas les chiffres un par un.",
                ['type' => ['type' => 'string', 'enum' => TR_GRAPHIQUE_TYPES], 'titre' => $s('titre court, ex. « CA par magasin, novembre »'),
                 'unite' => $s('unité des valeurs : €, %, clients, h…'), 'etiquettes' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'les étiquettes de l\'axe (dates, magasins…), dans l\'ordre'],
                 'series' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['nom' => ['type' => 'string'], 'valeurs' => ['type' => 'array', 'items' => ['type' => 'number']],
                     'role' => ['type' => 'string', 'enum' => TR_GRAPHIQUE_ROLES]], 'required' => ['nom', 'valeurs']], 'description' => 'une à cinq séries, une valeur par étiquette'],
                 'source' => $s('d\'où viennent les chiffres (outil, route, période)')],
                ['type', 'titre', 'etiquettes', 'series']);
}

/** Les graphiques (29/11/2026, Sam : « est-ce que Troop est capable de rendre des graphiques ? ») : le rendu est sur la page. */
const TR_GRAPHIQUE_TYPES = ['barres', 'barres_empilees', 'courbe', 'aire', 'camembert'];
/** Les rôles d'une série, aux couleurs du design system (docs/DESIGN_SYSTEM.md, Sam : « les graphiques gardés via le design
 *  system ») : réalisé --chart-real, période précédente --chart-prev, objectif --chart-goal, réseau --muted. */
const TR_GRAPHIQUE_ROLES = ['realise', 'precedent', 'objectif', 'reseau'];

/** Vérifie un graphique demandé par Claude et le rend propre (rien d'inventé : on ne complète pas, on refuse). */
function tr_graphique_valider(array $in): array {
    $type = (string) ($in['type'] ?? '');
    if (!in_array($type, TR_GRAPHIQUE_TYPES, true)) throw new InvalidArgumentException('type : ' . implode(', ', TR_GRAPHIQUE_TYPES));
    $et = array_values(array_map(static fn($e) => mb_substr(trim((string) $e), 0, 40), is_array($in['etiquettes'] ?? null) ? $in['etiquettes'] : []));
    if (!$et || count($et) > 60) throw new InvalidArgumentException('etiquettes : de 1 à 60');
    $se = [];
    foreach (is_array($in['series'] ?? null) ? $in['series'] : [] as $s) {
        if (!is_array($s)) continue;
        $v = is_array($s['valeurs'] ?? null) ? array_values($s['valeurs']) : [];
        if (count($v) !== count($et)) throw new InvalidArgumentException('chaque série a une valeur par étiquette (' . count($et) . ')');
        foreach ($v as $x) if (!is_int($x) && !is_float($x) && !(is_string($x) && is_numeric($x))) throw new InvalidArgumentException('valeurs : des nombres');
        $role = (string) ($s['role'] ?? '');
        $se[] = ['nom' => mb_substr(trim((string) ($s['nom'] ?? '')), 0, 60) ?: 'Série ' . (count($se) + 1), 'valeurs' => array_map(static fn($x) => round((float) $x, 4), $v),
            'role' => in_array($role, TR_GRAPHIQUE_ROLES, true) ? $role : ''];
    }
    if (!$se || count($se) > 5) throw new InvalidArgumentException('series : de 1 à 5 (au-delà, regroupe en « Autres » ou fais deux graphiques)');
    if ($type === 'camembert') {
        if (count($se) !== 1 || count($et) > 6) throw new InvalidArgumentException('camembert : une seule série, 6 parts au plus (sinon des barres)');
        foreach ($se[0]['valeurs'] as $x) if ($x < 0) throw new InvalidArgumentException('camembert : pas de part négative');
    }
    return ['type' => $type, 'titre' => mb_substr(trim((string) ($in['titre'] ?? '')), 0, 120), 'unite' => mb_substr(trim((string) ($in['unite'] ?? '')), 0, 20),
        'etiquettes' => $et, 'series' => $se, 'source' => mb_substr(trim((string) ($in['source'] ?? '')), 0, 200)];
}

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
    // Les applications du groupe : un outil n'existe que si sa connexion est là (src/connexions.php).
    if (tr_a_connexion('formation')) $lecture = array_merge($lecture, tr_outils_formation($role === 'troop'));
    if (tr_a_connexion('cockpit')) array_push($lecture, tr_outil_cockpit(), tr_outil_photos());
    if (tr_a_connexion('marketing')) $lecture[] = tr_outil_marketing_module();
    if (tr_a_connexion('landing')) $lecture[] = tr_outil_landing();
    if (($o = tr_outil_erp_moi()) !== null) $lecture[] = $o;   // un consultant, un franchisé : ses magasins, par l'ERP
    $lecture[] = tr_o('fiche_poste', 'La fiche d\'un poste (mission, KPI, méthode, règles…) et ce qu\'il a appris. À lire quand tu réponds en ce poste sans l\'avoir dans le contexte.',
        ['poste' => ['type' => 'string', 'enum' => array_keys(TR_ROLES)]], ['poste']);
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
            tr_o('lancer_audit', "Propose l'analyse complète et l'audit (l'activité dans le cockpit, un analyste par volet ; le code, un auditeur par dépôt ; puis la synthèse). Coûteux : SEULEMENT quand le PDG le demande expressément. Rien ne part : le PDG confirme à l'écran (ou par le bouton des Réglages de Troop), sous un plafond à part.", []),
            tr_o('synchroniser', 'Relit la liste des dépôts sur GitHub et met à jour leurs copies locales, l\'index des classes et les API détectées.', []),
            tr_o('etat_missions', 'L\'état des missions en cours ou récentes, et leurs résultats.', ['id' => ['type' => 'integer']]),
            tr_o('proposer_pull_request', 'Propose un changement de code : le PDG le voit et confirme sur l\'écran ; seulement alors une branche et une pull request sont créées.',
                ['depot' => $s('dépôt'), 'titre' => $s('titre de la PR'), 'description' => $s('pourquoi et quoi'),
                 'fichiers' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['chemin' => ['type' => 'string'], 'contenu' => ['type' => 'string', 'description' => 'le fichier COMPLET après changement']], 'required' => ['chemin', 'contenu']]]],
                ['depot', 'titre', 'description', 'fichiers']),
            tr_o('rapport_cockpit', "Le reporting du cockpit (Cockpit CEO) : demande un aperçu de ses blocs calculés (rien n'est envoyé par e-mail) et le lit en tableaux. Blocs : " . implode(', ', array_map(fn($k, $v) => "$k ($v)", array_keys(TR_BLOCS_COCKPIT), TR_BLOCS_COCKPIT)) . '. Pour un chiffre de réseau déjà calculé (CA N vs N-1, tâches, food cost, CA par ETP…), c\'est plus sûr que de le recalculer.',
                ['blocs' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(TR_BLOCS_COCKPIT)]], 'periode' => ['type' => 'string', 'enum' => ['jour', 'semaine', 'mois'], 'description' => 'jour = hier, semaine = semaine passée, mois = mois passé'],
                 'magasins' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'noms des magasins (vide = tout le réseau)']], ['blocs']),
            tr_o('creer_controle', "Crée un contrôle automatique d'un poste (le PDG : « vérifie chaque jour à 18 h que les tâches de chaque magasin sont faites, sinon SMS au franchisé ») : une question oui / non, la route GET qui y répond (cockpit ou social ; {shop} = magasin par magasin), le chiffre à y lire (champ : a.b, dernier, # = combien), la règle, l'heure, et si oui / si non : rien, notification (une alerte dans Troop) ou sms (pdg, franchise du magasin, ou un numéro). Explore d'abord la route avec cockpit_lire pour trouver le bon champ. Le contrôle est créé INACTIF et testé (rien n'est envoyé) : le PDG l'active au back office. Son POINT HAUT et son POINT BAS (la part des magasins qui répondent oui, en %, pour H1 et H5) : demande-les TOUJOURS au PDG, ne les invente jamais. Préfère poste_question, qui fait aussi les questions chiffrées.",
                ['poste' => ['type' => 'string', 'enum' => array_keys(TR_ROLES)], 'question' => $s('la question, finie par « ? »'), 'source' => ['type' => 'string', 'enum' => array_keys(TR_CTRL_SOURCES)],
                 'chemin' => $s('la route GET, ex. /ventes/semaines?shop={shop}&vue=semaine&n=2 ; dates : {hier}, {aujourdhui}, {mois}, {mois_hier}'), 'champ' => $s('le chiffre à lire, ex. semaines.dernier.tickets ; avec une liste : un champ (taux) ou un comptage (#etat=a_noter)'),
                 'liste' => $s('si la route rend tous les magasins d\'un coup : la liste (ex. magasins, lignes)'), 'groupe' => $s('avec une liste : le champ qui nomme le magasin (ex. nom, shop)'), 'filtre' => $s('avec une liste : champ=valeur&… (ex. date={hier})'),
                 'operateur' => ['type' => 'string', 'enum' => array_keys(TR_CTRL_OPERATEURS)], 'valeur' => $s('la valeur de la règle'), 'heure' => $s('HH:MM, ou vide = avec le rapport du poste'),
                 'si_oui_action' => ['type' => 'string', 'enum' => array_keys(TR_CTRL_ACTIONS)], 'si_oui_dest' => ['type' => 'string', 'enum' => array_keys(TR_CTRL_DESTINATAIRES)], 'si_oui_numero' => $s('si numero'), 'si_oui_message' => $s('message ({magasin}, {valeur}, {question})'),
                 'si_non_action' => ['type' => 'string', 'enum' => array_keys(TR_CTRL_ACTIONS)], 'si_non_dest' => ['type' => 'string', 'enum' => array_keys(TR_CTRL_DESTINATAIRES)], 'si_non_numero' => $s('si numero'), 'si_non_message' => $s('message ({magasin}, {valeur}, {question})'),
                 'point_haut' => ['type' => 'number', 'description' => 'H1 : la part des magasins qui répondent oui (%), DITE par le PDG'], 'point_bas' => ['type' => 'number', 'description' => 'H5 : la part des magasins qui répondent oui (%), DITE par le PDG'],
                 'poids' => ['type' => 'number', 'description' => 'son poids dans le score du poste (1 par défaut)']],
                ['poste', 'question', 'source', 'chemin', 'operateur', 'point_haut', 'point_bas']),
            // le tableau des questions d'un poste, mis à jour par les ordres du PDG (29/11/2026, Sam : « évidemment, les tableaux
            // seront mis à jour avec les ordres que je donne à chaque Trooper, à son poste », et « le Trooper doit toujours me
            // demander, à chaque nouveau contrôle, quel est le point haut et bas »)
            tr_o('poste_questions', "Le tableau des questions d'un poste : chaque question (un chiffre comparé à ses points, un oui / non magasin par magasin, ou à répondre dans son rapport), sa demande à l'API, son point haut (H1) et son point bas (H5), son poids, sa réponse et son % de l'objectif ; le score pondéré, l'humeur et le ton ; l'échelle. Lis-le avant de le changer.",
                ['poste' => ['type' => 'string', 'enum' => array_keys(TR_ROLES)]], ['poste']),
            tr_o('poste_question', "Ajoute, change ou retire une question du tableau d'un poste, sur ORDRE du PDG. Sortes : chiffre (une route GET de la bibliothèque d'API, comparée à ses points), ouinon (un contrôle magasin par magasin, avec alerte ; une alerte SMS le crée INACTIF, le PDG l'active au back office), rapport (le poste y répond dans son rapport, sans poids). Pour chiffre et ouinon, le POINT HAUT (très content, H1) et le POINT BAS (pas content du tout, H5) : demande-les TOUJOURS au PDG avant de créer, ne les invente JAMAIS (le serveur refuse des points que le PDG n'a pas dits). Le normal (H3) est leur milieu ; pour « moins, c'est mieux », le point haut est le plus petit (ex. 0 réclamation en haut, 4 en bas). Explore la route avec cockpit_lire pour le bon champ.",
                ['poste' => ['type' => 'string', 'enum' => array_keys(TR_ROLES)], 'action' => ['type' => 'string', 'enum' => ['ajouter', 'modifier', 'retirer']],
                 'cle' => $s('pour modifier ou retirer : la clé de la question (poste_questions : j:…, c:…, r:…)'), 'sorte' => ['type' => 'string', 'enum' => ['chiffre', 'ouinon', 'rapport']],
                 'question' => $s('la question'), 'source' => ['type' => 'string', 'enum' => array_keys(TR_JAUGE_SOURCES)], 'chemin' => $s('la route GET de la bibliothèque, avec ses paramètres (ex. /fournisseurs/reclamations?mois=3)'),
                 'liste' => $s('la liste des magasins dans la réponse (ex. lignes)'), 'groupe' => $s('le champ qui nomme le magasin (ex. magasin)'), 'filtre' => $s('champ=valeur&… ; aussi != > >= < <= (ex. ouverte=1&age>7)'),
                 'champ' => $s('le chiffre lu : a.b, # (combien de lignes), #etat=a_noter'), 'agregat' => ['type' => 'string', 'enum' => array_keys(TR_JAUGE_AGREGATS)], 'unite' => $s('l\'unité (%, €, réclamations…)'),
                 'point_haut' => ['type' => 'number', 'description' => 'H1, DIT par le PDG (oui / non : % des magasins oui)'], 'point_bas' => ['type' => 'number', 'description' => 'H5, DIT par le PDG'],
                 'part' => ['type' => 'number', 'description' => 'sa part du score du poste, en % (0 à 100) : les autres questions se partagent le reste'], 'operateur' => ['type' => 'string', 'enum' => array_keys(TR_CTRL_OPERATEURS)], 'valeur' => $s('ouinon : la valeur de la règle du oui'),
                 'heure' => $s('ouinon : HH:MM, ou vide = avec le rapport'), 'si_non_action' => ['type' => 'string', 'enum' => array_keys(TR_CTRL_ACTIONS)], 'si_non_dest' => ['type' => 'string', 'enum' => array_keys(TR_CTRL_DESTINATAIRES)],
                 'si_non_message' => $s('ouinon : le message ({magasin}, {valeur}, {question})'), 'ou' => $s('rapport : où le poste le vérifie')], ['poste', 'action']),
            tr_o('poste_echelle', "Règle l'échelle d'un poste, sur ORDRE du PDG : pour chaque humeur (1 très content … 5 pas content du tout), de … à … % de l'objectif et le ton qui va avec. Les humeurs non données gardent leur réglage.",
                ['poste' => ['type' => 'string', 'enum' => array_keys(TR_ROLES)], 'humeurs' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['n' => ['type' => 'integer'], 'de' => ['type' => ['number', 'null']], 'a' => ['type' => ['number', 'null']], 'ton' => ['type' => 'string']], 'required' => ['n']]]], ['poste', 'humeurs']),
            tr_o('poste_savoir_faire', "Le tableau « Ce qu'il sait faire » d'un poste (ex. community manager : créer des posts suivant le design system, vérifier et adapter les posts, proposer des posts Facebook selon les campagnes) : le lire, et sur ORDRE du PDG ajouter, changer ou retirer une ligne. Une ligne : le savoir-faire, avec quoi (tes outils, les routes, les règles), bien fait quand. Rends-lui le tableau à jour.",
                ['poste' => ['type' => 'string', 'enum' => array_keys(TR_ROLES)], 'action' => ['type' => 'string', 'enum' => ['lire', 'ajouter', 'modifier', 'retirer']],
                 'numero' => ['type' => 'integer', 'description' => 'modifier ou retirer : le numéro de la ligne (lire d\'abord)'], 'savoir_faire' => $s('ce qu\'il sait faire'),
                 'avec' => $s('avec quoi : tes outils (preparer_post_facebook, social_lire…), les routes, les règles'), 'bien_fait' => $s('bien fait quand : le résultat attendu, vérifiable')], ['poste', 'action']),
            tr_o('lancer_rapport', "Lance MAINTENANT le rapport d'un poste (à la demande du PDG : « fais le rapport du community manager ») ; poste « tous » : un rapport par poste (« fais les rapports de chaque poste »). Un sous-agent le rédige avec les vraies données ; il arrive dans l'onglet Questions, avec le portrait du poste et son humeur. Coûte un peu : seulement sur demande.",
                ['poste' => ['type' => 'string', 'enum' => array_merge(array_keys(TR_ROLES), ['tous'])]], ['poste']),
            tr_o('proposer_lecon', "Propose une leçon à un poste (ou une correction d'un champ de sa fiche) quand le PDG te corrige ou t'apprend quelque chose sur ce métier : une idée par leçon, courte, utile la prochaine fois. Le PDG la valide au back office ; rien ne change avant.",
                ['poste' => ['type' => 'string', 'enum' => array_keys(TR_ROLES)], 'texte' => $s('la leçon (ou le champ de fiche COMPLET réécrit)'),
                 'raison' => $s('ce que le PDG a dit'), 'champ' => ['type' => 'string', 'enum' => array_keys(TR_FICHE_CHAMPS), 'description' => 'seulement pour corriger un champ de la fiche']],
                ['poste', 'texte', 'raison']),
            tr_outil_graphique(),
            tr_o('envoyer_sms', "Prépare un SMS (SMSAPI) : le PDG voit le numéro et le texte, et confirme sur l'écran ; seulement alors il part. Numéro international (+32…) ou belge (04…). Texte court, signé si besoin ; 918 caractères au plus.",
                ['numero' => $s('numéro du destinataire'), 'message' => $s('le texte du SMS'), 'destinataire' => $s('à qui (nom, rôle), pour l\'écran du PDG')],
                ['numero', 'message']),
        ], !tr_facebook_actif() ? [] : [
            // Les posts Facebook (29/11/2026, src/facebook.php) : par le module Social, avec la connexion Social (src/connexions.php).
            tr_o('social_lire', "Lit le module Social & Ads du Marketing par la connexion Social de Trooper, en lecture (GET) : /state (posts, publicités, campagnes, formulaires, boutiques, réglages), /shops, /meta/calendriers?du=&au= (publications des Pages, 100 jours au plus), /meta/post-stats?id=&compte=, /commentaires, /messages, /google (avis), /pub/meilleurs, /pub/demandes, /repost, /bilan?periode=semaine|mois, /operations, /suivi/abonnes, /instagram/grille, /instagram/abonnes, /darkposts/commentaires, /meta/campagnes, /meta/portefeuille, /catalogue/offres, /kit, /mediatheque, /audit/api, /shops/api.",
                ['chemin' => $s('chemin après /api/v1/social, ex. /bilan'), 'parametres' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]], ['chemin']),
            tr_o('design_system_visuels', "Le design system des visuels de la marque (palette, polices, étiquettes, logos, illustrations, règles), lu à sa source (le module Social). À lire AVANT de composer un visuel : seul ce qu'il contient est admis.", []),
            tr_o('preparer_post_facebook', "Prépare un post Facebook : un BROUILLON dans le calendrier du module Social, rien n'est publié ; le PDG voit à l'écran ce que ça donnera (la Page, le texte, le visuel). Page de la marque par défaut ; la Page d'un magasin quand le PDG le nomme. Le visuel : PARS D'UN MODÈLE (modele_visuel), ESSAIE-le (essayer_visuel : tu vois le rendu, corrige) avant de le préparer ; en SVG (paramètre visuel) avec le design system SEULEMENT (lis design_system_visuels d'abord : ses polices, ses couleurs, son logo, ses illustrations, les photos de la médiathèque) — le serveur refuse le reste et le rend en image ; ou une photo existante par son adresse https (image). Variables possibles dans le texte : {ville}, {adresse}, {horaires}, {lien}. Texte : le ton de la marque, court, 1 à 3 emojis au plus, pas ton cynisme. LANGUE : chaque Page publie dans ses langues (les magasins flamands en néerlandais) : texte_nl pour eux, en bon néerlandais. PROGRAMMER : date et heure (« publie lundi à 19 h ») ; il part à l'heure dite une fois que le PDG a confirmé. Photos et dessins des sites de la marque (design_system_visuels les nomme : façades des magasins, produits — landing_lire r=all) admis dans le visuel ; adresse et téléphone du magasin : landing_lire.",
                ['texte' => $s('le texte du post, en français'), 'texte_nl' => $s('le texte en néerlandais : obligatoire pour une Page flamande, en plus du français pour une Page bilingue'),
                 'date' => $s('pour PROGRAMMER : la date, AAAA-MM-JJ (facultatif ; sans date, publié quand le PDG confirme)'), 'heure' => $s('pour programmer : l\'heure, HH:MM'),
                 'visuel' => $s('le visuel en SVG complet, au design system (viewBox 0 0 1080 1350 de préférence) ; facultatif'),
                 'image' => $s('ou : adresse https d\'une photo existante (facultatif)'), 'lien' => $s('lien à mettre sous le post (facultatif)'),
                 'pages' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'noms des magasins, tels que le PDG les dit ; vide = la page de la marque'],
                 'titre' => $s('titre court, pour le calendrier')], []),
            tr_o('modele_visuel', "Un MODÈLE éprouvé de visuel, en SVG au design system (" . (implode(', ', array_keys(tr_visuel_modeles())) ?: 'aucun réglé pour ce client') . ") : pars toujours de celui qui va, change ses textes et ses images. Sans nom : la liste.",
                ['nom' => $s(implode(', ', array_keys(tr_visuel_modeles())) ?: 'aucun modèle réglé')], []),
            tr_o('essayer_visuel', "ESSAIE un visuel (post ou affiche) : vérifié et rendu comme pour de vrai, rien n'est créé ; tu reçois l'IMAGE du rendu. Regarde-la et corrige avant preparer_post_facebook / preparer_affiche (3 essais au plus).",
                ['visuel' => $s('le SVG complet'), 'format' => ['type' => 'string', 'enum' => ['post', 'affiche'], 'description' => 'post (1080×1350…) ou affiche (A4, 1240×1754)']], ['visuel']),
            ...(in_array('mediatheque_erp', tr_outils_connexion_ouverts(), true) ? [tr_o('mediatheque_erp', "La Médiathèque de l'ERP (TFBuddy) : les photos et vidéos ACTIVES du réseau, en lecture. Sans id : la liste et ses tags (filtres de l'ERP en paramètres : recherche, tag, type, page…) ; avec id : un lien signé d'aperçu, temporaire. Pour en mettre une dans un visuel ou une affiche : <image href=\"erp-media:<id>\" …/> (le serveur la récupère). Rien ne s'y dépose, rien ne s'y archive.",
                ['id' => $s('l\'id d\'un matériau (facultatif) : son lien d\'aperçu'), 'parametres' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]], [])] : []),
            tr_o('preparer_affiche', "Compose une AFFICHE A4 à imprimer (vitrine, comptoir : fermeture, événement, nouveauté) : PARS d'un modèle d'affiche (modele_visuel) et ESSAIE-la (essayer_visuel, format affiche) avant ; SVG au design system SEULEMENT (lis design_system_visuels d'abord), viewBox 0 0 1240 1754 (A4) ; le serveur la vérifie comme un visuel, la rend en PDF A4 et en aperçu, le PDG la voit sous ta réponse et la télécharge. Rien n'est imprimé ni envoyé. Photos " . (in_array('mediatheque_erp', tr_outils_connexion_ouverts(), true) ? "de la Médiathèque de l'ERP (mediatheque_erp, <image href=\"erp-media:<id>\"/>) et " : '') . "des sites de la marque (design_system_visuels les nomme ; landing_lire r=all) admises ; l'adresse et le téléphone du magasin : landing_lire. Bilingue pour un magasin flamand (néerlandais d'abord). Marges de 60 au moins, textes lisibles de loin.",
                ['visuel' => $s('l\'affiche en SVG complet, viewBox 0 0 1240 1754'), 'titre' => $s('titre court (« Fermé le 30/11 »)')], ['visuel']),
            tr_o('publier_post_facebook', "Publie MAINTENANT un post Facebook préparé (action en attente) — ou le PROGRAMME, s'il a été préparé avec une date. SEULEMENT quand le PDG le demande en toutes lettres dans son dernier message (« poste-le », « publie-le », « programme-le ») : jamais de toi-même, jamais sur un « ok » vague. Sinon, il le fait lui-même avec le bouton de l'écran.",
                ['action' => ['type' => 'integer', 'description' => 'le numéro du post (#) donné par preparer_post_facebook']], ['action']),
        ]);
    }
    $fin = tr_o('rendre_rapport', 'Termine ta tâche : ton rapport en markdown (vérifié, trouvé avec dépôt/chemin:ligne, incertain) et un résumé de deux phrases.',
        ['rapport' => $s('rapport en markdown'), 'resume' => $s('deux phrases'), 'bilan' => ['type' => 'integer', 'description' => 'pour un rapport de poste : ton bilan, 1 (très content) à 5 (pas content du tout)']], ['rapport', 'resume']);
    $o = array_merge($lecture, [$noter, $fin]);
    if ($role === 'rapport') $o[] = tr_outil_graphique();   // un rapport de poste peut joindre ses graphiques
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
 *  examens, la médiathèque — par l'API du cockpit (url_formation de sa connexion + /formation/…), comme son écran. */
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
    $o = [tr_o('formation_lire', "Lit la Formation de l'entreprise (Manuel du réseau, SOP, référentiel, formations, examens, médiathèque) par l'API du cockpit.
" . TR_FORMATION_ROUTES,
        ['chemin' => $s('chemin commençant par /formation/, ex. /formation/sop/liste'), 'parametres' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]], ['chemin'])];
    if ($ecrire) $o[] = tr_o('formation_ecrire', "Écrit dans la Formation (créer ou modifier une SOP, une procédure du manuel, une compétence, une question d'examen…) par l'API du cockpit. Les suppressions (DELETE) attendent la confirmation du PDG sur l'écran. Les routes : voir formation_lire.",
        ['methode' => ['type' => 'string', 'enum' => ['POST', 'PUT', 'PATCH', 'DELETE']], 'chemin' => $s('chemin commençant par /formation/'),
         'corps' => ['type' => 'object', 'description' => 'le corps JSON de la requête'], 'pourquoi' => $s('ce que ça change, en une phrase (gardé dans le journal de Troop)')],
        ['methode', 'chemin', 'pourquoi']);
    return $o;
}

/** Les données du cockpit en LECTURE (28/11/2026, Sam : « il doit avoir accès aux mêmes données que les dashboards et
 *  le back office ») : toute l'API qui sert le dashboard magasin et le back office du cockpit, en GET, par sa connexion. Fermées
 *  à Troop : le coffre-fort, l'authentification et l'accès, l'administration, et les routes qui lancent un travail. */
const TR_COCKPIT_INTERDITS = '~^/(coffre|auth|acces|admin)(/|$)|/(cron|sync|tick|webhook|test|tester|generer|envoyer|envoi|importer|import|purger|relance|publier)(/|$)~';
const TR_COCKPIT_ROUTES = <<<'TXT'
Lectures (GET), les mêmes que le dashboard magasin et le back office du cockpit (beaucoup prennent ?shop=<id> et une période) :
- Réseau : /stores (magasins), /stores/perf, /franchises, /consultants, /centrale…, /benchmarks…, /kpi-table…, /targets, /scoring…
- Ventes et analyse : /ventes… (64 routes : jour, semaine, mois, année, produits, canaux, historique), /analyse…, /croisements…, /historique…, /kpi…
  · Trafic (clients = tickets), CA et panier d'UN magasin, période par période face à l'an passé : /ventes/semaines?shop=<id>&vue=semaine|mois&n=2…13
    (ex. un magasin, 5 dernières semaines : n=5 ; chaque période : tickets, ca, panier, et n1 = la même période un an plus tôt). L'id d'un magasin : /stores.
  · Tous les magasins face à l'an passé : /ventes/reseau?vue=semaine|mois|annee
- Exploitation du magasin : /exploitation… (commandes, tâches, temps morts, équipe), /caisse…, /stock…, /tresorerie…, /taches, /planning, /cadence…
- Production et produits : /production…, /produits…, /products…, /rayons, /planogramme…, /fournisseurs…, /referentiels…
- Pilotage consultant : /visites…, /suivi…, /plan…, /plans, /rapports…, /verification…, /helpdesk…, /reclamations, /dossiers…, /journal…, /projects…
- Qualité : /autocontrole/controles (les autocontrôles faits en magasin, résultats), /autocontrole/grilles (les grilles par catégorie), /autocontrole/produits/<id> (réglages qualité d'un produit), /controles/qualite (le contrôle des tâches photo), /ia/controles/auto (le contrôle IA automatique)
- Marketing : /marketing… (campagnes, hub, mesure, budget, KPI, agences, avis, newsletter, social, brand-guard), /fonds, /visibilite, /metadonnee…, /fidelite…, /promo…, /promotions…, /promos-magasin
- Formation : /formation… ; Tablettes : /tablette/book, /tablette/objectifs, /tablette/remarques ; PWA : /pwa… ; IA : /ia…, /assistant…
Une route inconnue répond 404 : essaie le segment voisin. Les données de clients et d'employés ne se répètent pas à voix haute.
TXT;

/**
 * Les photos des magasins, à REGARDER (29/11/2026, Sam : « l'assistant technique, c'est surtout de l'analyse de photos ») :
 * les photos des tâches d'un magasin un jour donné (/pwa/tasks/photos : la tâche, sa checklist, l'avis déjà posé), rendues
 * en IMAGES à Claude (adresse signée, valable 20 minutes : tr_messages_photos ne la garde que dans le tour en cours).
 */
const TR_PHOTOS_MAX = 8;
function tr_outil_photos(): array {
    return tr_o('photos_taches', "Regarde les PHOTOS des tâches d'un magasin un jour donné (comptoirs, vitrines, chambre froide, étiquetage, produits…) : tu reçois les images elles-mêmes, avec la tâche, sa checklist et l'avis déjà posé (note de 1 à 5 : 5 exemplaire, 4 conforme, 3 non conforme mineur, 2 majeur, 1 critique). C'est l'outil de l'assistant technique : juge ce que tu VOIS (produits bien poussés, bien cuits, réguliers ; comptoir plein et rangé ; étiquettes lisibles), dis ta confiance, et compare à l'avis posé.",
        ['magasin' => ['type' => 'string', 'description' => 'le magasin : son numéro ou son nom'], 'date' => ['type' => 'string', 'description' => 'YYYY-MM-DD (défaut : hier)'],
         'contient' => ['type' => 'string', 'description' => 'seulement les tâches dont la checklist ou la tâche contient ce mot (ex. comptoir, vitrine, étiquetage)'],
         'seulement' => ['type' => 'string', 'enum' => ['toutes', 'a_noter', 'sous_conforme'], 'description' => 'a_noter : sans avis ; sous_conforme : note sous 4'],
         'max' => ['type' => 'integer', 'description' => 'combien de photos (1 à ' . TR_PHOTOS_MAX . ', défaut 6)']], ['magasin']);
}

/** Les photos des tâches d'un magasin, en blocs pour Claude : [blocs, erreur ?]. */
function tr_photos_taches(array $in): array {
    $m = trim((string) ($in['magasin'] ?? '')); $mags = tr_ctrl_magasins($cm); $shop = null;
    // le cockpit refuse (jeton, route fermée) : le dire, pas « Magasin inconnu »
    if (!$mags && tr_connexion_refus('cockpit', $cm) !== null) return tr_service_resultat('cockpit', $cm, '');
    foreach ($mags as $s) if ((string) $s['id'] === $m || ($m !== '' && mb_stripos($s['nom'], $m) !== false)) { $shop = $s; break; }
    if (!$shop) return ['Magasin inconnu : ' . ($mags ? implode(', ', array_map(fn($s) => $s['id'] . ' ' . $s['nom'], $mags)) : 'liste des magasins illisible'), true];
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($in['date'] ?? '')) ? (string) $in['date'] : date('Y-m-d', strtotime('-1 day'));
    [$code, $r] = tr_cockpit_api('GET', '/pwa/tasks/photos', ['shop' => (string) $shop['id'], 'date' => $date], null, 'cockpit', 60);
    if (tr_connexion_refus('cockpit', $code) !== null) return tr_service_resultat('cockpit', $code, '');
    $j = json_decode($r, true);
    if ($code !== 200 || !is_array($j)) return ["Photos illisibles (HTTP $code).", true];
    $mot = mb_strtolower(trim((string) ($in['contient'] ?? ''))); $seul = (string) ($in['seulement'] ?? 'toutes');
    $max = max(1, min(TR_PHOTOS_MAX, (int) ($in['max'] ?? 6)));
    $ph = array_values(array_filter((array) ($j['photos'] ?? []), function ($p) use ($mot, $seul) {
        if (!is_array($p) || !preg_match('~^https://~', (string) ($p['photo'] ?? ''))) return false;
        if ($mot !== '' && !str_contains(mb_strtolower(($p['checklist'] ?? '') . ' ' . ($p['tache'] ?? '')), $mot)) return false;
        $n = $p['avis']['note'] ?? null;
        return $seul === 'a_noter' ? $n === null : ($seul === 'sous_conforme' ? ($n !== null && (int) $n < 4) : true);
    }));
    $tot = count($ph); $ph = array_slice($ph, 0, $max);
    $tete = "{$shop['nom']}, le $date : $tot photo(s)" . ($mot !== '' ? " (« $mot »)" : '') . ($tot > $max ? ", les $max premières" : '') . '.' . ($j['api']['erreur'] ?? null ? ' Le panel dit : ' . $j['api']['erreur'] : '');
    if (!$ph) return [$tete . ' Aucune photo à regarder.', false];
    $blocs = [['type' => 'text', 'text' => $tete]];
    foreach ($ph as $i => $p) {
        $a = (array) ($p['avis'] ?? []);
        $blocs[] = ['type' => 'text', 'text' => sprintf('Photo %d — %s (tâche %s)%s', $i + 1, $p['checklist'] ?? '?', $p['taskId'] ?? '?',
            isset($a['note']) ? " — avis posé : {$a['note']}/5" . (!empty($a['comment']) ? ' « ' . mb_substr((string) $a['comment'], 0, 200) . ' »' : '') : ' — sans avis')];
        $blocs[] = ['type' => 'image', 'source' => ['type' => 'url', 'url' => (string) $p['photo']]];
    }
    return [$blocs, false];
}

function tr_outil_cockpit(): array {
    return tr_o('cockpit_lire', "Lit les données de l'entreprise comme le dashboard magasin et le back office du cockpit (lecture seule : rien ne s'écrit).\n" . TR_COCKPIT_ROUTES,
        ['chemin' => ['type' => 'string', 'description' => 'chemin de l\'API du cockpit, ex. /ventes/semaine ou /marketing/mesure (paramètres à part)'],
         'parametres' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]], ['chemin']);
}

function tr_chemin_cockpit(string $chemin): string {
    $chemin = '/' . ltrim(trim($chemin), '/');
    if (!preg_match('~^/[A-Za-z0-9_./\-]*$~', $chemin) || str_contains($chemin, '..')) throw new InvalidArgumentException('chemin invalide (paramètres à part)');
    if (preg_match(TR_COCKPIT_INTERDITS, $chemin)) throw new InvalidArgumentException('route fermée à Troop (coffre-fort, accès, administration, ou elle lance un travail)');
    return $chemin;
}

/** Le module Marketing (dépôt marketing) et le site public Landing (dépôt landing), en LECTURE (28/11/2026, Sam :
 *  « relie aussi landing et marketing à Troop »), par leurs connexions (src/connexions.php, jeton de Trooper en
 *  X-Trooper-Jeton) ; GET seulement. Landing : son API publique de contenu (lp_api.php?r=…). */
const TR_LANDING_ROUTES = ['all', 'hero', 'seasonal', 'collabs', 'highlights', 'offers', 'franchise', 'shops', 'shop_photos', 'shop_info',
    'season_photos', 'seasons', 'catalog', 'pickers', 'families', 'franchise_page', 'legal', 'footer', 'nav', 'i18n', 'params', 'app',
    'services', 'sections', 'od', 'galette', 'od_zones', 'campaigns', 'seo'];

function tr_outil_marketing_module(): array {
    return tr_o('marketing_module_lire', "Lit le module Marketing (l'application des campagnes, catalogues imprimés, Social, signage) par son API, en lecture seule. Chemins après /api/v1/marketing, par exemple : /campaigns, /campaigns/calendar, /campaigns/<id>, /campaigns/<id>/monitor, /campaigns/<id>/leads, /campaign-offers, /campaign-types, /shops, /brands, /references, /offer-items, /funds/ledger, /funds/levers, /funds/recurrences, /roi, /roi/quarterly. Fermées à Troop : /session, /keys, /variables, et les impressions, générations et exports. Le registre complet : dépôt marketing, docs/API_REGISTRY.md.",
        ['chemin' => ['type' => 'string', 'description' => 'chemin après /api/v1/marketing, ex. /campaigns/calendar'], 'parametres' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]], ['chemin']);
}

function tr_outil_landing(): array {
    return tr_o('landing_lire', "Lit le site public de la marque (landing : accueil, saisons, offres, boutiques, catalogue public, page franchise, textes, SEO, campagnes affichées) par son API publique, en lecture seule.",
        ['route' => ['type' => 'string', 'enum' => TR_LANDING_ROUTES], 'parametres' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]], ['route']);
}

/** Un GET public, sans jeton (le catalogue du design system du Social) : adresse permise seulement (https://). */
function tr_get(string $url, array $entetes = []): array {
    if (!tr_url_permise($url)) throw new RuntimeException('adresse refusée (https:// seulement)');
    $ch = curl_init($url);
    curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPGET => true, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'User-Agent: trooper'], $entetes)]);
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new RuntimeException('injoignable : ' . $err);
    return [$code, (string) $r];
}

function tr_chemin_formation(string $chemin): string {
    $chemin = '/' . ltrim(trim($chemin), '/');
    if (!preg_match('~^/formation/[A-Za-z0-9_./\-]*$~', $chemin) || str_contains($chemin, '..')) throw new InvalidArgumentException('chemin de la Formation invalide (/formation/…)');
    if (str_starts_with($chemin, '/formation/sop/tablette/')) throw new InvalidArgumentException('les routes des tablettes ne sont pas pour Troop');
    return $chemin;
}

/** Un appel à l'API du cockpit par sa connexion (tr_service, jeton de Trooper) : $domaine « cockpit » = les données, en
 *  GET seulement, routes fermées refusées ; sinon la Formation (url_formation de la connexion), /formation/… seulement. */
function tr_cockpit_api(string $methode, string $chemin, array $params = [], $corps = null, string $domaine = 'formation', int $delai = 60): array {
    if ($domaine === 'cockpit') {
        if ($methode !== 'GET') throw new InvalidArgumentException('les données du cockpit sont en lecture seule');
        return tr_service('cockpit', 'GET', tr_chemin_cockpit($chemin), $params, null, $delai);
    }
    return tr_service('formation', $methode, tr_chemin_formation($chemin), $params, $corps, $delai);
}

/** Une écriture de la Formation confirmée par le PDG à l'écran (la suppression en attente, `questions.php`) : « METHODE
 *  chemin → HTTP code », ou un refus de l'API mis en mots (TrRefusApi, un refus voulu : la personne le lit tel quel,
 *  tr_message_personne) qui dit le refus en clair (jeton, route fermée), pas un « HTTP 401 » nu. Une réponse 5xx n'est
 *  pas un refus voulu mais une panne du cockpit : RuntimeException, la personne lit « erreur du serveur » et le corps ne
 *  va qu'au journal du serveur. */
function tr_formation_confirmee(array $p): string {
    $quoi = "{$p['methode']} {$p['chemin']}";
    [$code, $rep] = tr_cockpit_api((string) $p['methode'], (string) $p['chemin'], [], $p['corps'] ?? null);
    if ($code >= 500) throw new RuntimeException("$quoi → HTTP $code " . mb_substr(tr_sans_secret($rep), 0, 200));
    if ($code >= 400) throw new TrRefusApi("$quoi → " . (tr_connexion_refus('formation', $code) ?? "HTTP $code " . mb_substr(tr_sans_secret($rep), 0, 200)), $code, 'cockpit');
    return "$quoi → HTTP $code";
}

// ---------------------------------------------------------------------------
//  L'ERP (TF Buddy). Depuis le lot 3, la connexion n'est plus celle de l'ERP (un code SMS, src/connexion_sms.php) : plus
//  de session de l'ERP, plus de jeton de la personne. Les outils qui lisaient l'ERP avec SES droits gardent leur
//  définition, déclarée pour la connexion « tfbuddy » (TR_OUTILS_CONNEXION) que le lot 4 branche (le protocole TF
//  Buddy) ; d'ici là, jamais proposés. TR_ERP_ROUTES reste : le protocole s'en servira.
// ---------------------------------------------------------------------------

/** Les outils d'une connexion à venir : [type de connexion => ses outils]. Jamais proposés tant que la connexion n'est
 *  pas branchée (tr_outils_connexion_ouverts). */
const TR_OUTILS_CONNEXION = ['tfbuddy' => ['erp_mes_magasins', 'mediatheque_erp']];

/** Les outils de TR_OUTILS_CONNEXION qu'on peut proposer : ceux d'une connexion branchée. Aucune ne l'est avant le
 *  lot 4 (le protocole TF Buddy). */
function tr_outils_connexion_ouverts(): array {
    return [];
}

/** Le client n'a pas d'ERP : pas d'adresse (réglage erp.url), ou une adresse qui n'est pas permise. */
final class TrSansErp extends RuntimeException {
    public function __construct() { parent::__construct("ce client n'a pas d'adresse d'ERP"); }
}

/** L'adresse de l'API de l'ERP du client courant (lot 2, tâche 7) : son réglage erp.url (https://…/api/v1 ; les
 *  adresses d'essai permises sont celles de tr_connexion_url_valable), posé sur le serveur (php bin/connexion.php erp
 *  <url>) ou par l'export du lot 5. Sans elle : TrSansErp. */
function tr_erp_base(): string {
    $u = rtrim(trim((string) tr_reglage('erp.url', '')), '/');
    if ($u === '' || !tr_connexion_url_valable($u)) throw new TrSansErp();
    return $u;
}

/** Un appel à l'ERP : [code HTTP, corps décodé]. */
function tr_erp_http(string $methode, string $chemin, ?array $corps = null, string $jeton = '', int $delai = 25): array {
    $ch = curl_init(tr_erp_base() . $chemin);
    $h = ['Accept: application/json', 'Content-Type: application/json', 'User-Agent: trooper'];
    if ($jeton !== '') $h[] = 'Authorization: Bearer ' . $jeton;
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h,
        CURLOPT_TIMEOUT => $delai, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false]);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new RuntimeException('ERP injoignable : ' . $err);
    $j = json_decode((string) $r, true);
    return [$code, is_array($j) ? $j : []];
}

/** Le jeton de l'ERP de la personne qui parle, et son réalm (owner, consultant) : '' tant que le protocole TF Buddy
 *  (lot 4) ne les donne pas. La connexion par code SMS n'en garde aucun. */
function tr_erp_jeton_moi(): string { return ''; }
function tr_erp_realm_moi(): string { return ''; }

/**
 * Les magasins de la personne connectée, par l'ERP et avec SES droits (29/11/2026) : l'ERP ne lui rend que ce qu'il a le
 * droit de voir. Les routes de son réalm, en lecture (swagger de l'ERP du 29/11/2026). Le PDG lit le cockpit (cockpit_lire).
 */
const TR_ERP_ROUTES = [
    'owner' => ['/owner/shops', '/owner/network/dashboard/today', '/owner/network/sales/trend', '/owner/network/schedule/weekly', '/owner/network/tasks/ranking'],
    'consultant' => ['/consultant/shops', '/consultant/shops/sales-kpis', '/consultant/shops/sales-kpis/quarterly', '/consultant/shops/monthly-sales',
        '/consultant/shops/category-sales', '/consultant/shops/pnl-summary', '/consultant/shops/pnl/monthly', '/consultant/shops/material-complaints',
        '/consultant/shops/{shopId}/pnl', '/consultant/shops/{shopId}/pnl/daily', '/consultant/shops/{shopId}/pnl/monthly', '/consultant/shops/{shopId}/margin-heatmap',
        '/consultant/shops/{shopId}/targets', '/consultant/shops/{shopId}/targets/range', '/consultant/shops/{shopId}/tasks', '/consultant/shops/{shopId}/checklists',
        '/consultant/shops/{shopId}/checklists/progress', '/consultant/shops/{shopId}/notes', '/consultant/targets', '/consultant/tasks', '/consultant/network/tasks',
        '/consultant/network/tasks/ranking', '/consultant/metric-definitions', '/consultant/product-sectors', '/consultant/responsibility-areas', '/consultant/note-types'],
];
/** L'outil erp_mes_magasins de la personne qui parle : sa définition (les routes de son réalm), proposée seulement quand
 *  la connexion tfbuddy est branchée (lot 4) et qu'elle a un réalm ; null sinon (toujours, avant le lot 4). */
function tr_outil_erp_moi(): ?array {
    $realm = tr_erp_realm_moi();
    if (!in_array('erp_mes_magasins', tr_outils_connexion_ouverts(), true) || !isset(TR_ERP_ROUTES[$realm])) return null;
    return tr_o('erp_mes_magasins', "Lit l'ERP pour la personne qui te parle, avec SES droits (ses magasins seulement), en lecture : " . implode(', ', TR_ERP_ROUTES[$realm])
        . ". Remplace {shopId} par le numéro d'un de SES magasins. Paramètres de requête possibles selon la route (from, to, period, month, year…).",
        ['chemin' => ['type' => 'string', 'description' => 'une des routes listées'], 'parametres' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]], ['chemin']);
}

/** Exécute erp_mes_magasins : la route doit être de son réalm, le magasin un des siens (ce que le back office lui laisse). */
function tr_erp_moi_lire(string $chemin, array $params): string {
    $realm = tr_erp_realm_moi();
    if (!isset(TR_ERP_ROUTES[$realm])) throw new InvalidArgumentException("pas d'accès à l'ERP pour toi (il viendra avec le protocole TF Buddy)");
    $chemin = '/' . ltrim(trim($chemin), '/');
    $chemin = (string) preg_replace('#\?.*$#', '', $chemin);
    $ok = false; $shop = null;
    foreach (TR_ERP_ROUTES[$realm] as $r) {
        $re = '#^' . str_replace('\{shopId\}', '(\d+)', preg_quote($r, '#')) . '$#';
        if (preg_match($re, $chemin, $m)) { $ok = true; $shop = isset($m[1]) ? (int) $m[1] : null; break; }
    }
    if (!$ok) throw new InvalidArgumentException('route non permise : ' . implode(', ', TR_ERP_ROUTES[$realm]));
    $mes = array_map(static fn($m) => (int) $m['id'], tr_moi()['magasins'] ?? []);
    foreach (['shopId', 'shop_id', 'shop'] as $k) if (isset($params[$k]) && is_numeric($params[$k])) $shop ??= (int) $params[$k];
    if ($shop !== null && !in_array($shop, $mes, true)) throw new InvalidArgumentException("le magasin #$shop n'est pas un des tiens");
    $jeton = tr_erp_jeton_moi();
    if ($jeton === '') throw new InvalidArgumentException("pas de jeton de l'ERP pour toi (il viendra avec le protocole TF Buddy)");
    $q = array_filter(array_map('strval', $params), static fn($v) => $v !== '' && mb_strlen($v) <= 60);
    [$code, $b] = tr_erp_http('GET', $chemin . ($q ? '?' . http_build_query($q) : ''), null, $jeton);
    if ($code !== 200) return "HTTP $code : " . mb_substr(json_encode($b, JSON_UNESCAPED_UNICODE), 0, 300);
    return tr_couper(json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), TR_SORTIE_MAX);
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
        'envoyer_sms' => ['attend', 'Je prépare un SMS à valider'],
        'fiche_poste' => ['lit-code', 'Je relis la fiche du poste'],
        'lancer_rapport' => ['delegue', 'Je lance le rapport du poste'],
        'creer_controle' => ['concentre', 'Je règle un contrôle automatique'],
        'poste_questions' => ['lit-code', 'Je relis le tableau du poste'],
        'poste_question' => ['concentre', 'Je mets à jour le tableau du poste'],
        'poste_echelle' => ['concentre', 'Je règle l\'échelle du poste'],
        'poste_savoir_faire' => ['concentre', 'Je mets à jour ce que sait faire le poste'],
        'rapport_cockpit' => ['cherche', 'Je demande son rapport au cockpit'],
        'proposer_lecon' => ['memorise', 'Je retiens la leçon pour le poste'],
        'erp_mes_magasins' => ['cherche', 'Je regarde tes magasins : ' . ($d['chemin'] ?? '')],
        'graphique' => ['idee', 'Je dessine le graphique : ' . ($d['titre'] ?? '')],
        'preparer_post_facebook' => ['idee', 'Je compose le post Facebook'],
        'preparer_affiche' => ['idee', 'Je compose l\'affiche'],
        'mediatheque_erp' => ['cherche', 'Je fouille la Médiathèque de l\'ERP'],
        'modele_visuel' => ['idee', 'Je pars d\'un modèle'],
        'essayer_visuel' => ['idee', 'Je regarde ce que ça donne'],
        'design_system_visuels' => ['lit-code', 'Je relis le design system'],
        'social_lire' => ['lit-code', 'Je lis le module Social'],
        'publier_post_facebook' => ['deploiement', 'Je publie sur Facebook'],
        'marketing_module_lire' => ['cherche', 'Je regarde le module Marketing : ' . ($d['chemin'] ?? '')],
        'landing_lire' => ['cherche', 'Je regarde le site public : ' . ($d['route'] ?? '')],
        'cockpit_lire' => ['cherche', 'Je regarde le cockpit : ' . ($d['chemin'] ?? '')],
        'photos_taches' => ['cherche', 'Je regarde les photos : ' . ($d['magasin'] ?? '')],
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
    $in = is_array($entree) ? $entree : (is_object($entree) ? json_decode(json_encode($entree), true) : []);
    // Un outil hors des droits de la personne n'est jamais exécuté, même si Claude l'appelle (src/acces.php).
    if (!tr_est_pdg() && !tr_outils_permis([['name' => $nom]])) return ['Cet outil ne t\'est pas ouvert : demande-le au siège.', true];
    // Un outil d'une connexion pas encore branchée (TR_OUTILS_CONNEXION : TF Buddy, lot 4) n'existe pas, même appelé.
    if (in_array($nom, array_merge(...array_values(TR_OUTILS_CONNEXION)), true) && !in_array($nom, tr_outils_connexion_ouverts(), true)) return ["outil inconnu : $nom", true];
    $ent = fn(string $k, int $def = 0) => isset($in[$k]) ? (int) $in[$k] : $def;
    $txt = fn(string $k) => trim((string) ($in[$k] ?? ''));
    try {
        switch ($nom) {
            case 'rapport_cockpit':
                return [tr_rapport_cockpit('', $txt('periode') ?: 'semaine', array_values(array_intersect(array_keys(TR_BLOCS_COCKPIT), (array) ($in['blocs'] ?? []))), (array) ($in['magasins'] ?? [])), false];
            case 'creer_controle': {
                tr_points_dits($ctx, $in['point_haut'] ?? null, $in['point_bas'] ?? null);
                $id = tr_controle_ecrire(['actif' => false] + $in);
                tr_ctrl_ponderation_ecrire($id, $in['poids'] ?? 1, $in['point_haut'], $in['point_bas']);
                $l = tr_controle_verifier(tr_controles()[array_search($id, array_column(tr_controles(), 'id'), true)], false);
                return ["Contrôle #$id créé, INACTIF (le PDG l'active au back office → Rapports). Essai sans rien envoyer :\n"
                    . implode("\n", array_map(fn($x) => "- {$x['magasin']} : " . ($x['erreur'] ?? json_encode($x['valeur'], JSON_UNESCAPED_UNICODE)) . ' → ' . ($x['oui'] === null ? '❓' : ($x['oui'] ? 'oui' : 'non')), array_slice($l, 0, 20))), false];
            }
            case 'lancer_rapport':
                if ($txt('poste') === 'tous') {
                    $r = tr_rapports_tous();
                    return ['Rapports lancés : ' . implode(' ; ', array_map(fn($k, $v) => $k . (is_int($v) ? ' (#' . $v . ')' : ' : ' . $v), array_keys($r), $r)) . ". Ils arrivent dans l'onglet Questions.", false];
                }
                $q = tr_rapport_lancer($txt('poste'), 'demande');
                return ["Rapport lancé (question #$q) : il arrive dans l'onglet Questions d'ici quelques minutes.", false];
            case 'fiche_poste':
                return [tr_fiche_texte($txt('poste'), tr_est_pdg()) ?: 'poste inconnu ou désactivé', false];
            case 'poste_savoir_faire': return [tr_competences_ordre($in, $ctx), false];
            case 'poste_questions': return [tr_poste_questions_texte($txt('poste')), false];
            case 'poste_question': return [tr_poste_question_ordre($in, $ctx), false];
            case 'poste_echelle': {
                $e = tr_echelle($txt('poste'));
                foreach ((array) ($in['humeurs'] ?? []) as $h) { $h = (array) $h; $n = (int) ($h['n'] ?? 0); if (!isset($e[$n])) continue;
                    foreach (['de', 'a', 'ton'] as $k) if (array_key_exists($k, $h)) $e[$n][$k] = $h[$k]; }
                tr_echelle_ecrire($txt('poste'), $e);
                return ["Échelle du poste réglée :\n" . tr_poste_questions_texte($txt('poste')), false];
            }
            case 'proposer_lecon': {
                $champ = $txt('champ');
                $id = tr_savoir_ajouter($txt('poste'), $champ !== '' ? 'fiche' : 'lecon', $champ, $txt('texte'), $txt('raison'), 'troop',
                    isset($ctx['question_id']) ? (int) $ctx['question_id'] : null, tr_formation_auto());
                return [tr_formation_auto() ? "Leçon #$id apprise par le poste (validation automatique)." : "Leçon #$id proposée : le PDG la valide au back office (Postes → Formation).", false];
            }
            case 'erp_mes_magasins':
                return [tr_erp_moi_lire($txt('chemin'), is_array($in['parametres'] ?? null) ? $in['parametres'] : []), false];
            case 'graphique': {
                $g = tr_graphique_valider($in);
                $id = tr_inserer('ai_tro_actions', ['question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'graphique',
                    'titre' => $g['titre'], 'params' => json_encode($g, JSON_UNESCAPED_UNICODE), 'statut' => 'fait', 'resultat' => 'affiché',
                    'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
                return ["Graphique #$id affiché sous ta réponse (" . count($g['series']) . ' série(s), ' . count($g['etiquettes']) . ' points). Ne relis pas les chiffres à l\'oral : dis ce qu\'ils montrent.', false];
            }
            case 'chercher_memoire': {
                $mots = array_filter(preg_split('/\s+/u', mb_strtolower($txt('requete'))), fn($m) => mb_strlen($m) > 1);
                $w = ['client_id = ?', 'archive = 0']; $p = [tr_client()];
                if ($txt('genre') !== '') { $w[] = 'genre = ?'; $p[] = $txt('genre'); }
                $ou = [];
                foreach (array_slice($mots, 0, 8) as $m) { $ou[] = '(LOWER(titre) LIKE ? OR LOWER(contenu) LIKE ? OR LOWER(tags) LIKE ?)'; array_push($p, "%$m%", "%$m%", "%$m%"); }
                if ($ou) $w[] = '(' . implode(' OR ', $ou) . ')';
                $r = tr_tous('SELECT id, genre, titre, contenu, tags, cree FROM ai_tro_memoire WHERE ' . implode(' AND ', $w) . ' ORDER BY maj DESC LIMIT 30', $p);
                if (!$r) return ['Rien dans la mémoire sur ce sujet. C\'est peut-être une question à poser au PDG.', false];
                return [implode("\n\n", array_map(fn($x) => "#{$x['id']} [{$x['genre']}] {$x['titre']} ({$x['cree']})\n" . tr_couper((string) $x['contenu'], 1500), $r)), false];
            }
            case 'noter': {
                $g = $txt('genre');
                if (!in_array($g, TR_GENRES_MEMOIRE, true)) return ['genre inconnu', true];
                if ($txt('titre') === '') return ['titre vide', true];
                $contenu = tr_sans_secret($txt('contenu'));
                $id = tr_inserer('ai_tro_memoire', ['genre' => $g, 'titre' => mb_substr(tr_sans_secret($txt('titre')), 0, 255), 'contenu' => $contenu,
                    'tags' => mb_substr($txt('tags'), 0, 255), 'source' => ($ctx['role'] ?? 'troop') === 'troop' ? 'voix' : 'audit',
                    'question_id' => $ctx['question_id'] ?? null, 'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
                return ["Noté (#$id, $g).", false];
            }
            case 'modifier_memoire': {
                $r = tr_un('SELECT * FROM ai_tro_memoire WHERE id = ? AND client_id = ?', [$ent('id'), tr_client()]);
                if (!$r) return ['entrée introuvable', true];
                $l = ['maj' => tr_maintenant()];
                if ($txt('titre') !== '') $l['titre'] = mb_substr(tr_sans_secret($txt('titre')), 0, 255);
                if ($txt('contenu') !== '') $l['contenu'] = tr_sans_secret($txt('contenu'));
                if (in_array($txt('genre'), TR_GENRES_MEMOIRE, true)) $l['genre'] = $txt('genre');
                if (!empty($in['archiver'])) $l['archive'] = 1;
                tr_maj('ai_tro_memoire', (int) $r['id'], $l);
                return ['Mémoire #' . $r['id'] . ' mise à jour.', false];
            }
            case 'affiner_caractere': {
                $r = tr_regle_ecrire($txt('type'), $txt('cle'), $txt('texte'), 'troop', $txt('raison'), $txt('libelle') ?: null, !empty($in['retirer']) ? false : null);
                return ['Table de caractère : version ' . tr_caractere_version() . ' (« ' . $r['libelle'] . ' », version ' . $r['version'] . ' de la règle). Elle s\'applique dès ta prochaine réponse.', false];
            }
            case 'lister_depots': {
                $r = tr_tous('SELECT nom_complet, langage, prive, pousse, instantane, fichiers, resume, description FROM ai_tro_depots WHERE client_id = ? AND actif = 1 ORDER BY pousse DESC', [tr_client()]);
                if (!$r) return ['Aucun dépôt connu : il faut un jeton GitHub dans les Réglages de Troop (Dépôts et API), puis synchroniser.', false];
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
                return [count($f) . " fichiers\n" . tr_couper(implode("\n", array_slice($f, 0, 800)), TR_SORTIE_MAX), false];
            }
            case 'lire_fichier':
                return [tr_lire_fichier(tr_depot($txt('depot')), $txt('chemin'), max(1, $ent('de', 1)), $ent('a')), false];
            case 'chercher_code': {
                $r = tr_chercher_code($txt('motif'), (array) ($in['depots'] ?? []), $txt('fichiers'), min(150, max(1, $ent('max', 60))));
                return [$r ? implode("\n", $r) : 'Aucun résultat (les dépôts sans copie locale ne sont pas fouillés).', false];
            }
            case 'chercher_classes': {
                $p = [tr_client(), '%' . mb_strtolower($txt('requete')) . '%']; $w = 'client_id = ? AND LOWER(nom) LIKE ?';
                if ($txt('depot') !== '') { $w .= ' AND depot = ?'; $p[] = tr_depot($txt('depot'))['nom_complet']; }
                $r = tr_tous("SELECT depot, fichier, ligne, nom, genre, signature, resume FROM ai_tro_classes WHERE $w ORDER BY LENGTH(nom), nom LIMIT 60", $p);
                return [$r ? implode("\n", array_map(fn($c) => "{$c['depot']}/{$c['fichier']}:{$c['ligne']} {$c['genre']} {$c['nom']} — " . ($c['resume'] ?: $c['signature']), $r)) : 'Aucune classe de ce nom dans l\'index.', false];
            }
            case 'historique_depot': {
                $d = tr_depot($txt('depot'));
                [$c, $l] = tr_gh('GET', '/repos/' . $d['nom_complet'] . '/commits?per_page=' . min(50, max(1, $ent('nombre', 15))), null, (int) $d['jeton']);
                if ($c !== 200 || !is_array($l)) return ["GitHub : HTTP $c", true];
                return [implode("\n", array_map(fn($x) => substr((string) $x['sha'], 0, 7) . ' ' . substr((string) ($x['commit']['author']['date'] ?? ''), 0, 10) . ' ' . ($x['commit']['author']['name'] ?? '') . ' — ' . strtok((string) $x['commit']['message'], "\n"), $l)), false];
            }
            case 'lister_api': {
                $r = tr_tous('SELECT * FROM ai_tro_api WHERE client_id = ? ORDER BY nom', [tr_client()]);
                if (!$r) return ['Registre vide : synchronise les dépôts pour détecter les API, ou ajoute-les (noter_api).', false];
                return [implode("\n\n", array_map(fn($a) => "{$a['nom']} — " . ($a['role'] ?: 'rôle à préciser') . "\n  adresse : {$a['base_url']}" . ($a['hotes'] ? " (hôtes : {$a['hotes']})" : '')
                    . ($a['cle_ou'] ? "\n  clé : {$a['cle_ou']}" : '') . ($a['etat'] ? "\n  état : {$a['etat']}" : '') . ((int) $a['lecture'] ? "\n  lecture permise (appeler_api)" : '')
                    . ($a['depots'] ? "\n  appelée dans : " . implode(', ', array_slice(explode("\n", (string) $a['depots']), 0, 5)) : ''), $r)), false];
            }
            case 'noter_api': {
                if ($txt('nom') === '') return ['nom vide', true];
                $r = tr_un('SELECT * FROM ai_tro_api WHERE client_id = ? AND nom = ?', [tr_client(), $txt('nom')]);
                $l = ['maj' => tr_maintenant()];
                foreach (['role', 'base_url', 'doc_url', 'cle_ou', 'notes'] as $k) if ($txt($k) !== '') $l[$k] = tr_sans_secret($txt($k));
                if ($r) tr_maj('ai_tro_api', (int) $r['id'], $l); else tr_inserer('ai_tro_api', $l + ['nom' => $txt('nom'), 'source' => 'troop']);
                return ['Registre des API à jour : ' . $txt('nom'), false];
            }
            case 'appeler_api':
                return [tr_appeler_api($txt('api'), $txt('chemin'), (array) ($in['parametres'] ?? [])), false];
            case 'lancer_mission': {
                if (tr_budget_niveau() >= 1) return ["Budget du jour presque épuisé : pas de mission aujourd'hui. Réponds avec ce que tu as, ou le PDG remonte le budget dans les Réglages de Troop.", true];
                $st = array_values(array_filter((array) ($in['sous_taches'] ?? []), fn($x) => is_array($x) && !empty($x['consigne'])));
                if (!$st) return ['il faut au moins une sous-tâche', true];
                $id = tr_mission_creer($txt('titre'), $txt('consigne'), $st, $ctx['question_id'] ?? null);
                return ["Mission #$id lancée : " . count($st) . " sous-agent(s), " . (int) tr_reglage('sousagents.max') . " au plus en même temps. Le résultat te sera donné dans le contexte quand elle sera finie.", false];
            }
            case 'lancer_audit': {
                // 29/11/2026, Sam : « seulement sur demande expresse de ma part » → une action à confirmer, jamais un lancement.
                $plafond = (float) str_replace(',', '.', (string) tr_reglage('budget.audit'));
                $aid = tr_inserer('ai_tro_actions', ['question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'audit',
                    'titre' => sprintf('Analyse complète et audit (jusqu\'à %s €)', tr_euros($plafond)), 'params' => json_encode(['plafond' => $plafond]),
                    'statut' => 'attente', 'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
                return [sprintf("Analyse complète #%d proposée : le PDG la voit et doit la confirmer à l'écran (plafond %s €, en plus du plafond du jour). Rien n'est lancé.", $aid, tr_euros($plafond)), false];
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
                $id = tr_inserer('ai_tro_actions', ['question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'pull_request',
                    'titre' => mb_substr($txt('titre'), 0, 255), 'params' => json_encode(['depot' => $d['nom_complet'], 'titre' => $txt('titre'), 'description' => $txt('description'), 'fichiers' => $f], JSON_UNESCAPED_UNICODE),
                    'statut' => 'attente', 'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
                return ["Pull request #$id en attente : le PDG voit la proposition (" . count($f) . " fichier(s) dans {$d['nom_complet']}) et doit la confirmer sur l'écran. Rien n'est encore envoyé.", false];
            }
            case 'social_lire': {
                // « Troop doit avoir accès à tout » (29/11/2026) : tout le module Social en lecture ; jamais « forcer » (relance de calculs payants).
                $c = '/' . ltrim($txt('chemin'), '/');
                if (!preg_match('~^/[A-Za-z0-9_/\-]*$~', $c) || str_contains($c, '..') || str_starts_with($c, '/integration') || in_array($c, ['/media/webshop', '/google/connexion'], true)) return ['chemin refusé', true];
                $p = array_diff_key(array_map('strval', (array) ($in['parametres'] ?? [])), ['forcer' => 1]);
                [$code, $d] = tr_social('GET', $c . ($p ? '?' . http_build_query($p) : ''));
                return ["HTTP $code\n" . tr_couper(tr_sans_secret((string) json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), TR_SORTIE_MAX), $code >= 400];
            }
            case 'design_system_visuels':
                return [tr_ds_texte(), false];
            case 'preparer_post_facebook':
                return tr_fb_preparer(is_array($in) ? $in : (array) json_decode((string) json_encode($in), true), $ctx);
            case 'modele_visuel':
                return tr_visuel_modele($txt('nom'));
            case 'essayer_visuel':
                return tr_visuel_essayer(is_array($in) ? $in : (array) json_decode((string) json_encode($in), true));
            case 'mediatheque_erp':
                return tr_mediatheque_lire(is_array($in) ? $in : (array) json_decode((string) json_encode($in), true));
            case 'preparer_affiche':
                return tr_affiche_preparer(is_array($in) ? $in : (array) json_decode((string) json_encode($in), true), $ctx);
            case 'publier_post_facebook': {
                // La garde du serveur : le PDG l'a demandé en toutes lettres dans SA dernière question.
                if (!tr_fb_demande_explicite(isset($ctx['question_id']) ? (int) $ctx['question_id'] : null))
                    return ["Le PDG n'a pas demandé de publier dans son dernier message : rien n'est publié. Il touche « Publier » sous l'aperçu, ou te dit « poste-le ».", true];
                // Un refus (Social, Facebook, l'action) dit tel quel ; une panne (« injoignable », la base) : « erreur du
                // serveur », son texte entier au journal du serveur seulement, sans secret (tr_message_personne).
                try { return [tr_fb_publier((int) ($in['action'] ?? 0)), false]; }
                catch (Throwable $e) { return ['Publication refusée : ' . tr_message_personne($e, 'outil publier_post_facebook'), true]; }
            }
            case 'envoyer_sms': {
                $num = tr_sms_numero($txt('numero'));
                if ($num === null) return ['numéro illisible : ' . $txt('numero') . ' (format +32476123456 ou 0476 12 34 56)', true];
                $msg = $txt('message');
                if ($msg === '' || mb_strlen($msg) > TR_SMS_MAX) return ['message vide ou trop long (' . TR_SMS_MAX . ' caractères au plus)', true];
                [$jeton] = tr_cle_sms();
                $qui = $txt('destinataire');
                $id = tr_inserer('ai_tro_actions', ['question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'sms',
                    'titre' => mb_substr('SMS à ' . ($qui !== '' ? "$qui (+$num)" : "+$num"), 0, 255),
                    'params' => json_encode(['numero' => '+' . $num, 'message' => $msg, 'destinataire' => $qui], JSON_UNESCAPED_UNICODE),
                    'statut' => 'attente', 'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
                return ["SMS #$id prêt pour +$num (" . mb_strlen($msg) . " caractères) : le PDG le voit et doit le confirmer sur l'écran. Rien n'est encore parti."
                    . ($jeton === '' ? ' Attention : aucun jeton SMSAPI réglé (Réglages de Troop → Clé API → SMSAPI) — dis-le au PDG.' : ''), false];
            }
            case 'formation_lire': {
                if (!tr_a_connexion('formation')) return [tr_sans_connexion('formation'), true];
                [$code, $rep] = tr_cockpit_api('GET', $txt('chemin'), array_map('strval', (array) ($in['parametres'] ?? [])));
                return tr_service_resultat('formation', $code, $rep);
            }
            case 'photos_taches':
                if (!tr_a_connexion('cockpit')) return [tr_sans_connexion('cockpit'), true];
                return tr_photos_taches($in);
            case 'cockpit_lire': {
                if (!tr_a_connexion('cockpit')) return [tr_sans_connexion('cockpit'), true];
                [$code, $rep] = tr_cockpit_api('GET', $txt('chemin'), array_map('strval', (array) ($in['parametres'] ?? [])), null, 'cockpit');
                return tr_service_resultat('cockpit', $code, $rep);
            }
            case 'marketing_module_lire': {
                if (!tr_a_connexion('marketing')) return [tr_sans_connexion('marketing'), true];
                $c = '/' . ltrim($txt('chemin'), '/');
                if (!preg_match('~^/[A-Za-z0-9_./\-]*$~', $c) || str_contains($c, '..')) return ['chemin invalide (paramètres à part)', true];
                if (preg_match('~^/session|/(print|generate|export|keys|variables)(/|$)~i', $c)) return ['route fermée à Troop', true];
                [$code, $rep] = tr_service('marketing', 'GET', $c, array_map('strval', (array) ($in['parametres'] ?? [])), null, 30);
                return tr_service_resultat('marketing', $code, $rep);
            }
            case 'landing_lire': {
                if (!tr_a_connexion('landing')) return [tr_sans_connexion('landing'), true];
                if (!in_array($txt('route'), TR_LANDING_ROUTES, true)) return ['route inconnue : ' . implode(', ', TR_LANDING_ROUTES), true];
                $p = ['r' => $txt('route')] + array_map('strval', (array) ($in['parametres'] ?? []));
                [$code, $rep] = tr_service('landing', 'GET', '/lp_api.php', $p, null, 30);
                return tr_service_resultat('landing', $code, $rep);
            }
            case 'formation_ecrire': {
                if (!tr_a_connexion('formation')) return [tr_sans_connexion('formation'), true];
                $m = strtoupper($txt('methode'));
                if (!in_array($m, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) return ['méthode : POST, PUT, PATCH ou DELETE', true];
                $chemin = $txt('chemin'); $corps = $in['corps'] ?? null;
                tr_chemin_formation($chemin);   // un chemin invalide est refusé avant tout, même pour une suppression en attente
                $params = json_encode(['methode' => $m, 'chemin' => $chemin, 'corps' => $corps], JSON_UNESCAPED_UNICODE);
                if ($m === 'DELETE') {
                    $id = tr_inserer('ai_tro_actions', ['question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'formation',
                        'titre' => mb_substr('Formation : ' . $txt('pourquoi'), 0, 255), 'params' => $params, 'statut' => 'attente', 'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
                    return ["Suppression #$id en attente : le PDG la confirme sur l'écran. Rien n'est encore supprimé.", false];
                }
                [$code, $rep] = tr_cockpit_api($m, $chemin, [], $corps);
                tr_inserer('ai_tro_actions', ['question_id' => $ctx['question_id'] ?? null, 'mission_id' => $ctx['mission_id'] ?? null, 'genre' => 'formation',
                    'titre' => mb_substr('Formation : ' . $txt('pourquoi'), 0, 255), 'params' => $params, 'statut' => $code < 400 ? 'fait' : 'erreur',
                    'resultat' => "$m $chemin → " . (tr_connexion_refus('formation', $code) ?? "HTTP $code"), 'signale' => 1, 'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
                [$t, $err] = tr_service_resultat('formation', $code, $rep, 8000);   // un refus (jeton, route fermée) dit en clair
                return ["$m $chemin → $t", $err];
            }
            case 'enregistrer_audit': {
                $d = tr_depot($txt('depot'));
                tr_maj('ai_tro_depots', (int) $d['id'], ['resume' => mb_substr($txt('resume'), 0, 2000), 'audit' => $txt('audit'), 'audit_maj' => tr_maintenant()]);
                foreach ((array) ($in['api'] ?? []) as $a) {
                    if (!is_array($a) || empty($a['nom'])) continue;
                    $r = tr_un('SELECT * FROM ai_tro_api WHERE client_id = ? AND nom = ?', [tr_client(), (string) $a['nom']]);
                    $l = ['role' => tr_sans_secret((string) ($a['role'] ?? '')), 'maj' => tr_maintenant()];
                    if (!empty($a['base_url'])) $l['base_url'] = (string) $a['base_url'];
                    if (!empty($a['cle_ou'])) $l['cle_ou'] = tr_sans_secret((string) $a['cle_ou']);
                    if ($r) { if ((string) $r['role'] !== '' && $l['role'] !== '' && !str_contains((string) $r['role'], $l['role'])) $l['role'] = $r['role'] . "\n" . $l['role']; tr_maj('ai_tro_api', (int) $r['id'], $l); }
                    else tr_inserer('ai_tro_api', $l + ['nom' => (string) $a['nom'], 'source' => 'audit', 'depots' => $d['nom_complet']]);
                }
                foreach ((array) ($in['classes'] ?? []) as $c) {
                    if (!is_array($c) || empty($c['nom'])) continue;
                    $q = tr_un('SELECT id FROM ai_tro_classes WHERE client_id = ? AND depot = ? AND nom = ?' . (!empty($c['fichier']) ? ' AND fichier = ?' : ''), array_merge([tr_client(), $d['nom_complet'], (string) $c['nom']], !empty($c['fichier']) ? [(string) $c['fichier']] : []));
                    if ($q) tr_maj('ai_tro_classes', (int) $q['id'], ['resume' => (string) ($c['role'] ?? '')]);
                    else tr_inserer('ai_tro_classes', ['depot' => $d['nom_complet'], 'fichier' => (string) ($c['fichier'] ?? ''), 'ligne' => 0, 'nom' => mb_substr((string) $c['nom'], 0, 190), 'genre' => 'module', 'langage' => '', 'signature' => '', 'resume' => (string) ($c['role'] ?? '')]);
                }
                return ['Audit de ' . $d['nom_complet'] . ' enregistré.', false];
            }
            case 'ecrire_chapitre': {
                $ch = preg_replace('/[^a-z0-9_-]/', '', strtolower($txt('chapitre')));
                if ($ch === '') return ['chapitre invalide', true];
                $r = tr_un('SELECT id FROM ai_tro_dossier WHERE client_id = ? AND chapitre = ?', [tr_client(), $ch]);
                $l = ['titre' => mb_substr($txt('titre'), 0, 255), 'contenu' => tr_sans_secret($txt('contenu')), 'maj' => tr_maintenant()];
                if ($r) tr_maj('ai_tro_dossier', (int) $r['id'], $l);
                else tr_inserer('ai_tro_dossier', $l + ['chapitre' => $ch, 'ordre' => (int) tr_val('SELECT COALESCE(MAX(ordre),0)+1 FROM ai_tro_dossier WHERE client_id = ?', [tr_client()])]);
                return ["Chapitre « {$l['titre']} » écrit.", false];
            }
        }
        return ["outil inconnu : $nom", true];
    } catch (InvalidArgumentException $e) {
        return [$e->getMessage(), true];
    } catch (Throwable $e) {   // un refus d'API (TrRefusApi) dit tel quel ; une panne (« injoignable », la base, un bogue) :
        // « erreur du serveur » pour Claude, son texte entier au journal du serveur seulement, sans secret (tr_message_personne)
        return ['échec : ' . tr_message_personne($e, "outil $nom"), true];
    }
}

/** GET sur une API du registre marquée « lecture permise », avec la clé du serveur. */
function tr_appeler_api(string $nom, string $chemin, array $params): string {
    $a = tr_un('SELECT * FROM ai_tro_api WHERE client_id = ? AND nom = ?', [tr_client(), $nom]);
    if (!$a) throw new InvalidArgumentException("API inconnue : $nom");
    if (!(int) $a['lecture']) throw new InvalidArgumentException("La lecture de $nom n'est pas permise : le PDG l'active dans les Réglages de Troop (Dépôts et API).");
    $base = rtrim((string) $a['base_url'], '/');
    if (!preg_match('~^https://[a-z0-9.-]+(:\d+)?(/.*)?$~i', $base)) throw new InvalidArgumentException('adresse de base invalide (https seulement)');
    $chemin = '/' . ltrim($chemin, '/');
    if (str_contains($chemin, '..') || preg_match('~^//|://~', $chemin)) throw new InvalidArgumentException('chemin invalide');
    $url = $base . $chemin . ($params ? (str_contains($chemin, '?') ? '&' : '?') . http_build_query($params) : '');
    $h = ['Accept: application/json', 'User-Agent: trooper'];
    $cle = (string) tr_reglage('api.' . $a['id'] . '.cle', '');
    if ($cle !== '') $h[] = $a['en_tete'] . ': ' . ($a['prefixe'] !== '' ? $a['prefixe'] . ' ' : '') . $cle;
    $ch = curl_init($url);
    curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPGET => true]);
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    tr_maj('ai_tro_api', (int) $a['id'], ['etat' => "GET $chemin → HTTP $code le " . tr_maintenant()]);
    $txt = (string) $r;
    if ($cle !== '') $txt = str_replace($cle, '[clé]', $txt);
    return "HTTP $code\n" . tr_couper(tr_sans_secret($txt), TR_SORTIE_MAX);
}
