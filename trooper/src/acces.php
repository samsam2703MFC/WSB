<?php
// Trooper — qui a accès à quoi (29/11/2026, Sam : « faire un vrai back office avec qui a accès à quoi, et mettre tous
// les postes et fonctions, car j'ai décidé de l'ouvrir : à moi-même, accès complet, mais aussi aux franchisés (commandes,
// consulter les KPI…) et aux consultants comme moi, mais plus fin »). Il choisit : budget réglé
// dans le back office, périmètre des consultants réglé par personne. La connexion : un code SMS au numéro de la
// personne, puis le choix du compte si ce numéro est chez plusieurs clients (lot 3, src/connexion_sms.php).
//
//  - les FONCTIONS : ce que Troop peut faire (TR_FONCTIONS), chacune ouvre des outils ;
//  - les PROFILS : PDG (tout, toujours), consultant, franchisé — chacun ses fonctions et son budget, au back office ;
//  - les PERSONNES (ai_tro_personnes) : un profil, ses magasins, des fonctions en plus ou en moins, son budget, actif ou
//    non. Chaque client a toujours son dirigeant : une vraie personne de profil pdg (tr_dirigeant ; la « personne 0 »
//    implicite d'avant le lot 2 n'existe plus, ses lignes sont passées au dirigeant de leur client, src/schema.php).
// Rien n'est ouvert par défaut : un consultant ou un franchisé a 0 € de budget tant que le PDG ne l'a pas réglé.
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les fonctions de Troop : [libellé, ce que ça permet, outils ouverts, sensible (jamais par défaut hors PDG)]. */
const TR_FONCTIONS = [
    'kpi_magasins'   => ['KPI de ses magasins', "Ventes, objectifs, tendances, plannings et classements des magasins de la personne (par l'ERP, avec SES droits)", ['erp_mes_magasins'], false],
    'commandes'      => ['Commandes', "Les commandes de ses magasins (lecture ; une commande passée l'est après confirmation à l'écran)", ['erp_mes_magasins'], false],
    'graphiques'     => ['Graphiques', 'Courbes, barres, camemberts dans la bulle', ['graphique'], false],
    'web'            => ['Recherche web', 'Chercher et lire des pages sur internet', ['web_search', 'web_fetch'], false],
    'formation_lire' => ['Formation (lecture)', 'Le Manuel du réseau, les SOP, les formations, les examens', ['formation_lire'], false],
    'marketing_lire' => ['Marketing (lecture)', 'Le module Marketing, le site public, le module Social, le design system', ['marketing_module_lire', 'landing_lire', 'social_lire', 'design_system_visuels'], false],
    'reseau_kpi'     => ['KPI de tout le réseau', "Toute l'API du cockpit en lecture : ventes, exploitation, production, réseau, visites, marketing, fidélité ; son reporting", ['cockpit_lire', 'rapport_cockpit', 'photos_taches'], true],
    'formation_ecrire' => ['Formation (écriture)', 'Créer et modifier le Manuel, les SOP, les formations', ['formation_ecrire'], true],
    'facebook'       => ['Posts Facebook et affiches', 'Préparer des posts (brouillons), les publier ou les programmer sur demande expresse ; composer des affiches A4', ['preparer_post_facebook', 'publier_post_facebook', 'preparer_affiche', 'mediatheque_erp', 'modele_visuel', 'essayer_visuel'], true],
    'sms'            => ['SMS', 'Préparer des SMS, envoyés après confirmation à l\'écran', ['envoyer_sms'], true],
    'memoire_lire'   => ['Mémoire du PDG (lecture)', 'Les idées, décisions, faits, procédures, personnes et risques du PDG', ['chercher_memoire'], true],
    'memoire_ecrire' => ['Mémoire du PDG (écriture)', 'Noter et corriger la mémoire', ['noter', 'modifier_memoire'], true],
    'code'           => ['Code et dépôts', 'Lire les dépôts GitHub, chercher dans le code, proposer des pull requests', ['lister_depots', 'lister_fichiers', 'lire_fichier', 'chercher_code', 'chercher_classes', 'historique_depot', 'synchroniser', 'proposer_pull_request'], true],
    'api_registre'   => ['Registre des API', 'Noter une API vue dans un dépôt : elle devient une suggestion de l\'écran Connexions', ['noter_api'], true],
    'missions'       => ['Missions de fond', 'Lancer des sous-agents en parallèle, et les rapports des postes', ['lancer_mission', 'etat_missions', 'lancer_rapport'], true],
    'audit'          => ['Analyse complète et audit', 'Proposer l\'audit (confirmé à l\'écran, plafond à part)', ['lancer_audit'], true],
    'caractere'      => ['Caractère de Troop', 'Changer ses règles et ses réglages', ['affiner_caractere'], true],
    'former_postes'  => ['Former les postes', 'Proposer des leçons aux postes quand on le corrige (validées au back office) ; mettre à jour le tableau des questions et l\'échelle d\'un poste sur ordre (points haut et bas demandés) ; son tableau « Ce qu\'il sait faire »', ['proposer_lecon', 'creer_controle', 'poste_questions', 'poste_question', 'poste_echelle', 'poste_savoir_faire'], true],
];

/** Les outils de tout le monde : lire la fiche d'un poste (la partie métier seulement hors du siège). */
const TR_OUTILS_COMMUNS = ['fiche_poste'];

/**
 * Les fonctions que ce client peut avoir (lot 4, Task 2) : TR_FONCTIONS sans celles dont aucun outil n'est disponible
 * (tr_outil_disponible : la connexion de l'outil, TR_OUTILS_CONNEXION). Les écrans ne lisent qu'elles (la matrice, le
 * tiroir d'une personne, « Ce que tu peux me demander »), comme le protocole d'une personne et ses outils. Même forme et
 * même ordre que TR_FONCTIONS. Puis les API saisies à la main (lot 4, Task 3) : api:<id> pour chaque API active avec
 * une opération permise, [son nom, « L'API <nom>, opérations permises », ['api_<id>'], false], dans l'ordre de leur
 * création ; retirée, elle disparaît d'ici, ses cases restent en base (tr_fonctions_fusion, tr_profils).
 */
function tr_fonctions(): array {
    $vu = [];
    $f = array_filter(TR_FONCTIONS, static function (array $f) use (&$vu): bool {
        foreach ($f[2] as $o) if (tr_outil_disponible($o, $vu)) return true;
        return false;
    });
    foreach (tr_api_connexions() as $c) $f['api:' . $c['id']] = [$c['nom'], 'L\'API ' . $c['nom'] . ', opérations permises', ['api_' . $c['id']], false];
    return $f;
}

/** Une fonction d'API saisie (api:<id>), qu'elle soit branchée ou non. */
function tr_fonction_api(mixed $k): bool { return is_string($k) && preg_match('/^api:[1-9]\d{0,9}$/D', $k) === 1; }

/**
 * Les fonctions cachées faute de connexion, pour la phrase sous la matrice (Rulings P5, T2-c) : [{fonction, libelle,
 * connexions}], dans l'ordre de TR_FONCTIONS ; libelle dans la langue de la personne (tr_fonctions_libelles) ;
 * connexions, les types distincts de ses outils dans l'ordre de TR_CONNEXION_TYPES, TF Buddy écarté sauf s'il est seul
 * (réservé : « Marketing, Social ou Landing » se branchent, lui pas encore).
 */
function tr_fonctions_sans_connexion(): array {
    $libelles = tr_fonctions_libelles();
    $out = [];
    foreach (array_diff_key(TR_FONCTIONS, tr_fonctions()) as $k => $f) {
        $types = array_values(array_intersect(array_keys(TR_CONNEXION_TYPES), array_map(static fn($o) => TR_OUTILS_CONNEXION[$o] ?? '', $f[2])));
        if (count($types) > 1) $types = array_values(array_diff($types, TR_CONNEXION_RESERVEES));
        $out[] = ['fonction' => $k, 'libelle' => $libelles[$k][0] ?? $f[0], 'connexions' => $types];
    }
    return $out;
}

/**
 * Ce qui s'enregistre d'une liste de fonctions venue d'un écran (Ruling T2-b) : les fonctions proposées (tr_fonctions)
 * comme l'écran les envoie ; les fonctions cachées faute de connexion gardent leur état enregistré ($gardees), même si
 * l'écran en envoie (il ne les montre pas). Une connexion retirée puis rebranchée retrouve ainsi ses cases ; une API
 * saisie retirée aussi (api:<id> enregistré, gardé tel quel). Dans l'ordre de TR_FONCTIONS, puis les API saisies.
 */
function tr_fonctions_fusion($envoyees, array $gardees): array {
    $visibles = tr_fonctions();
    $envoyees = is_array($envoyees) ? $envoyees : [];
    $cles = array_keys(TR_FONCTIONS + $visibles);
    foreach ($gardees as $k) if (tr_fonction_api($k) && !in_array($k, $cles, true)) $cles[] = $k;
    return array_values(array_filter($cles, static fn($k) => isset($visibles[$k]) ? in_array($k, $envoyees, true) : in_array($k, $gardees, true)));
}

const TR_PROFILS = ['pdg' => 'Dirigeant', 'consultant' => 'Consultant', 'franchise' => 'Franchisé'];   // pdg : « Dirigeant » à l'écran (lot 3)

/** Les noms des profils à l'écran, dans la langue de la personne (lot 3) : en français, TR_PROFILS mot pour mot (un
 *  test le vérifie). Troop, lui, les lit en français (TR_PROFILS). */
function tr_profils_noms(): array {
    return ['pdg' => tr_t('Dirigeant'), 'consultant' => tr_t('Consultant'), 'franchise' => tr_t('Franchisé')];
}

/** Le nom et la description de chaque fonction au back office, dans la langue de la personne : [id => [nom,
 *  description]], dans l'ordre de TR_FONCTIONS ; en français, ses textes mot pour mot (un test le vérifie). */
function tr_fonctions_libelles(): array {
    return [
        'kpi_magasins' => [tr_t('KPI de ses magasins'), tr_t('Ventes, objectifs, tendances, plannings et classements des magasins de la personne (par l\'ERP, avec SES droits)')],
        'commandes' => [tr_t('Commandes'), tr_t('Les commandes de ses magasins (lecture ; une commande passée l\'est après confirmation à l\'écran)')],
        'graphiques' => [tr_t('Graphiques'), tr_t('Courbes, barres, camemberts dans la bulle')],
        'web' => [tr_t('Recherche web'), tr_t('Chercher et lire des pages sur internet')],
        'formation_lire' => [tr_t('Formation (lecture)'), tr_t('Le Manuel du réseau, les SOP, les formations, les examens')],
        'marketing_lire' => [tr_t('Marketing (lecture)'), tr_t('Le module Marketing, le site public, le module Social, le design system')],
        'reseau_kpi' => [tr_t('KPI de tout le réseau'), tr_t('Toute l\'API du cockpit en lecture : ventes, exploitation, production, réseau, visites, marketing, fidélité ; son reporting')],
        'formation_ecrire' => [tr_t('Formation (écriture)'), tr_t('Créer et modifier le Manuel, les SOP, les formations')],
        'facebook' => [tr_t('Posts Facebook et affiches'), tr_t('Préparer des posts (brouillons), les publier ou les programmer sur demande expresse ; composer des affiches A4')],
        'sms' => [tr_t('SMS'), tr_t('Préparer des SMS, envoyés après confirmation à l\'écran')],
        'memoire_lire' => [tr_t('Mémoire du PDG (lecture)'), tr_t('Les idées, décisions, faits, procédures, personnes et risques du PDG')],
        'memoire_ecrire' => [tr_t('Mémoire du PDG (écriture)'), tr_t('Noter et corriger la mémoire')],
        'code' => [tr_t('Code et dépôts'), tr_t('Lire les dépôts GitHub, chercher dans le code, proposer des pull requests')],
        'api_registre' => [tr_t('Registre des API'), tr_t('Noter une API vue dans un dépôt : elle devient une suggestion de l\'écran Connexions')],
        'missions' => [tr_t('Missions de fond'), tr_t('Lancer des sous-agents en parallèle, et les rapports des postes')],
        'audit' => [tr_t('Analyse complète et audit'), tr_t('Proposer l\'audit (confirmé à l\'écran, plafond à part)')],
        'caractere' => [tr_t('Caractère de Troop'), tr_t('Changer ses règles et ses réglages')],
        'former_postes' => [tr_t('Former les postes'), tr_t('Proposer des leçons aux postes quand on le corrige (validées au back office) ; mettre à jour le tableau des questions et l\'échelle d\'un poste sur ordre (points haut et bas demandés) ; son tableau « Ce qu\'il sait faire »')],
    ];
}

/** Ce que chaque profil a par défaut, avant tout réglage du back office. Le PDG a tout, toujours. */
const TR_PROFILS_DEFAUT = [
    'consultant' => ['fonctions' => ['kpi_magasins', 'graphiques', 'formation_lire', 'marketing_lire', 'web'], 'budget' => '0'],
    'franchise'  => ['fonctions' => ['kpi_magasins', 'commandes', 'graphiques', 'formation_lire'], 'budget' => '0'],
];

/** Les profils tels que réglés : fonctions (liste : celles de TR_FONCTIONS, puis les API saisies api:<id>, branchées ou
 *  non) et budget (euros par jour, 0 = fermé). */
function tr_profils(): array {
    $r = json_decode((string) tr_reglage('acces.profils', '{}'), true);
    $out = [];
    foreach (TR_PROFILS_DEFAUT as $p => $d) {
        $f = is_array($r[$p]['fonctions'] ?? null)
            ? array_values(array_unique([...array_intersect(array_keys(TR_FONCTIONS), $r[$p]['fonctions']), ...array_filter($r[$p]['fonctions'], 'tr_fonction_api')]))
            : $d['fonctions'];
        $b = isset($r[$p]['budget']) && is_numeric($r[$p]['budget']) ? (string) max(0, (float) $r[$p]['budget']) : $d['budget'];
        $out[$p] = ['fonctions' => $f, 'budget' => $b];
    }
    return $out;
}

function tr_profils_ecrire(array $profils): void {
    $out = [];
    foreach (TR_PROFILS_DEFAUT as $p => $d) {
        // les fonctions cachées faute de connexion gardent leur état enregistré (Ruling T2-b, tr_fonctions_fusion)
        $f = is_array($profils[$p]['fonctions'] ?? null) ? tr_fonctions_fusion($profils[$p]['fonctions'], tr_profils()[$p]['fonctions']) : tr_profils()[$p]['fonctions'];
        $b = $profils[$p]['budget'] ?? tr_profils()[$p]['budget'];
        if (!is_numeric($b) || (float) $b < 0 || (float) $b > 1000) throw new InvalidArgumentException(tr_t('budget du profil %s : un montant de 0 à 1000 €', tr_profils_noms()[$p] ?? $p));
        $out[$p] = ['fonctions' => $f, 'budget' => (string) round((float) $b, 2)];
    }
    tr_reglage_ecrire('acces.profils', json_encode($out, JSON_UNESCAPED_UNICODE));
}

/** Un client sans dirigeant actif : la base est incohérente (le passage du schéma et tr_client_creer en posent un). */
final class TrSansDirigeant extends RuntimeException {}

/**
 * Le dirigeant du client courant : sa première personne active de profil pdg (le plus petit numéro). Toujours une vraie
 * personne, jamais un numéro 0. TrSansDirigeant (RuntimeException) s'il n'y en a pas.
 */
function tr_dirigeant(): array {
    $r = tr_un("SELECT * FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg' AND actif = 1 ORDER BY id LIMIT 1", [tr_client()]);
    if (!$r) throw new TrSansDirigeant('aucun dirigeant actif pour ce client');
    return tr_personne_ligne($r);
}

function tr_personne_ligne(array $r): array {
    $j = static fn($v) => is_array($d = json_decode((string) $v, true)) ? $d : [];
    return ['id' => (int) $r['id'], 'nom' => (string) $r['nom'], 'telephone' => (string) $r['telephone'], 'profil' => (string) $r['profil'],
        'langue' => (string) ($r['langue'] ?? ''), 'magasins' => $j($r['magasins']), 'plus' => $j($r['fonctions_plus']),
        'moins' => $j($r['fonctions_moins']), 'budget' => $r['budget_jour'] === null || $r['budget_jour'] === '' ? null : (string) $r['budget_jour'],
        'actif' => (int) $r['actif'], 'derniere' => $r['derniere_connexion'], 'note' => (string) ($r['note'] ?? ''), 'email' => (string) ($r['email'] ?? '')];
}

function tr_personnes(): array {
    return array_map('tr_personne_ligne', tr_tous('SELECT * FROM ai_tro_personnes WHERE client_id = ? ORDER BY profil, nom', [tr_client()]));
}

function tr_personne(int $id): ?array {
    $r = tr_un('SELECT * FROM ai_tro_personnes WHERE id = ? AND client_id = ?', [$id, tr_client()]);
    return $r ? tr_personne_ligne($r) : null;
}

/** Un téléphone tel que les personnes le gardent (E.164, avec « + ») : 0470… → +32470…, 0032… → +32… ; '' s'il est
 *  illisible ou sans indicatif ni 0 en tête. Une seule règle, celle du code SMS (tr_tel_normaliser,
 *  src/connexion_sms.php). */
function tr_telephone_normal(string $t): string {
    $d = tr_tel_normaliser($t);
    return $d === '' ? '' : '+' . $d;
}

/** Crée ou met à jour une personne depuis le back office. Rend son numéro. */
function tr_personne_ecrire(array $in): int {
    $id = (int) ($in['id'] ?? 0);
    $profil = (string) ($in['profil'] ?? '');
    if (!isset(TR_PROFILS[$profil])) throw new InvalidArgumentException(tr_t('profil : pdg, consultant ou franchise'));
    $tel = tr_telephone_normal((string) ($in['telephone'] ?? ''));
    if ($tel === '' && tr_tel_sans_indicatif((string) ($in['telephone'] ?? ''))) throw new InvalidArgumentException(tr_t(TR_TEL_SANS_INDICATIF));
    if ($tel === '') throw new InvalidArgumentException(tr_t('téléphone : son numéro de portable, celui du code de connexion (+32…)'));
    $nom = trim((string) ($in['nom'] ?? ''));
    if ($nom === '' || mb_strlen($nom) > 120) throw new InvalidArgumentException(tr_t('nom : 1 à 120 caractères'));
    // Oui / Non : les fonctions cachées faute de connexion gardent ce qui est enregistré (Ruling T2-b, tr_fonctions_fusion)
    $avant = $id > 0 ? tr_personne($id) : null;
    $fn = static fn($l, string $k) => tr_fonctions_fusion($l, $avant[$k] ?? []);
    $mag = array_values(array_map(static fn($m) => ['id' => (int) ($m['id'] ?? 0), 'nom' => mb_substr((string) ($m['nom'] ?? ''), 0, 120)],
        array_filter(is_array($in['magasins'] ?? null) ? $in['magasins'] : [], static fn($m) => is_array($m) && (int) ($m['id'] ?? 0) > 0)));
    $b = $in['budget'] ?? null;
    if ($b !== null && $b !== '' && (!is_numeric($b) || (float) $b < 0 || (float) $b > 1000)) throw new InvalidArgumentException(tr_t('budget : un montant de 0 à 1000 €, ou vide pour celui du profil'));
    // Le courriel (lot 3) : facultatif ; une page d'avant qui ne l'envoie pas ne l'efface pas.
    $email = array_key_exists('email', $in) ? tr_email_valider($in['email']) : null;
    if (array_key_exists('email', $in) && $email === null) throw new InvalidArgumentException(tr_t('courriel : une adresse valide, ou vide'));
    $deja = (int) tr_val('SELECT id FROM ai_tro_personnes WHERE client_id = ? AND telephone = ? AND id <> ?', [tr_client(), $tel, $id]);
    if ($deja) throw new InvalidArgumentException(tr_t('ce téléphone est déjà celui d\'une autre personne'));
    $ligne = ['nom' => $nom, 'telephone' => $tel, 'profil' => $profil,
        'magasins' => json_encode($mag, JSON_UNESCAPED_UNICODE), 'fonctions_plus' => json_encode($fn($in['plus'] ?? [], 'plus')),
        'fonctions_moins' => json_encode($fn($in['moins'] ?? [], 'moins')), 'budget_jour' => $b === null || $b === '' ? null : (string) round((float) $b, 2),
        'actif' => !empty($in['actif']) ? 1 : 0, 'note' => mb_substr((string) ($in['note'] ?? ''), 0, 500), 'maj' => tr_maintenant()];
    if ($email !== null) $ligne['email'] = $email;
    if ($id > 0) {
        if (!$avant) throw new InvalidArgumentException(tr_t('personne inconnue'));
        $resteDirigeant = $profil === 'pdg' && $ligne['actif'] === 1;
        if ($avant['profil'] === 'pdg' && (int) $avant['actif'] && !$resteDirigeant
            && !tr_val("SELECT id FROM ai_tro_personnes WHERE client_id = ? AND profil = 'pdg' AND actif = 1 AND id <> ?", [tr_client(), $id])) {
            throw new InvalidArgumentException(tr_t('il faut toujours un dirigeant actif : nomme d\'abord un autre dirigeant'));
        }
        tr_maj('ai_tro_personnes', $id, $ligne);
        return $id;
    }
    return tr_inserer('ai_tro_personnes', $ligne + ['cree' => tr_maintenant()]);
}

/** Les fonctions d'une personne, parmi celles du client (tr_fonctions : sans les fonctions dont la connexion manque) :
 *  toutes pour un PDG ; sinon celles de son profil, plus ses ajouts, moins ses retraits. */
function tr_fonctions_de(array $p): array {
    $dispo = tr_fonctions();
    if ($p['profil'] === 'pdg') return array_keys($dispo);
    if (!(int) $p['actif']) return [];
    $f = tr_profils()[$p['profil']]['fonctions'] ?? [];
    return array_values(array_filter(array_diff(array_unique(array_merge($f, $p['plus'] ?? [])), $p['moins'] ?? []), static fn($k) => isset($dispo[$k])));
}

function tr_peut(string $fonction, ?array $p = null): bool {
    return in_array($fonction, tr_fonctions_de($p ?? tr_moi()), true);
}

/** Les outils permis à une personne et disponibles chez son client (lot 4, Task 2 : la connexion de chaque outil,
 *  tr_outil_disponible ; le PDG compris). Le PDG : tous ceux-là. Un outil inconnu du catalogue reste au PDG seul. */
function tr_outils_permis(array $outils, ?array $p = null): array {
    $p ??= tr_moi();
    $vu = [];
    $outils = array_values(array_filter($outils, static function ($o) use (&$vu): bool { return tr_outil_disponible((string) ($o['name'] ?? ''), $vu); }));
    if ($p['profil'] === 'pdg') return $outils;
    $ok = array_fill_keys(TR_OUTILS_COMMUNS, true);
    $fs = tr_fonctions();
    foreach (tr_fonctions_de($p) as $f) foreach ($fs[$f][2] as $o) $ok[$o] = true;
    return array_values(array_filter($outils, static fn($o) => isset($ok[(string) ($o['name'] ?? '')])));
}

/** Le budget du jour d'une personne, en euros (null : celui du PDG, budget.jour ; 0 : fermé). */
function tr_budget_personne(array $p): ?float {
    if ($p['profil'] === 'pdg') return null;
    if ($p['budget'] !== null) return max(0.0, (float) $p['budget']);
    return max(0.0, (float) (tr_profils()[$p['profil']]['budget'] ?? 0));
}

/** Ce que la personne a dépensé aujourd'hui (conversations à son nom, hors analyse expresse), en euros. */
function tr_depense_personne(int $id, string $depuis = ''): float {
    $depuis = $depuis ?: date('Y-m-d 00:00:00');
    $t = 0.0;
    foreach (tr_tous("SELECT m.modele, m.conso FROM ai_tro_messages m
            JOIN ai_tro_conversations c ON c.id = m.conversation_id AND c.client_id = m.client_id AND c.type <> 'expres'
            WHERE m.client_id = ? AND c.personne_id = ? AND m.role = 'assistant' AND m.conso IS NOT NULL AND m.cree >= ?", [tr_client(), $id, $depuis]) as $r) {
        $u = json_decode((string) $r['conso'], true);
        if (is_array($u)) $t += tr_cout_conso((string) $r['modele'], $u);
    }
    return round($t / TR_DOLLARS_PAR_EURO, 4);
}

/** Ce que tous les consultants et franchisés ont dépensé aujourd'hui, ensemble, en euros. */
function tr_depense_reseau(string $depuis = ''): float {
    $depuis = $depuis ?: date('Y-m-d 00:00:00');
    $t = 0.0;
    foreach (tr_tous("SELECT m.modele, m.conso FROM ai_tro_messages m
            JOIN ai_tro_conversations c ON c.id = m.conversation_id AND c.client_id = m.client_id AND c.type <> 'expres'
            JOIN ai_tro_personnes p ON p.id = c.personne_id AND p.client_id = m.client_id AND p.profil <> 'pdg'
            WHERE m.client_id = ? AND m.role = 'assistant' AND m.conso IS NOT NULL AND m.cree >= ?", [tr_client(), $depuis]) as $r) {
        $u = json_decode((string) $r['conso'], true);
        if (is_array($u)) $t += tr_cout_conso((string) $r['modele'], $u);
    }
    return round($t / TR_DOLLARS_PAR_EURO, 4);
}

/**
 * Peut-elle encore parler à Troop aujourd'hui ? Rend '' si oui, sinon la raison, dans sa langue. D'abord, pour tous, le
 * dirigeant compris : le budget du mois du client (src/conso.php, tr_budget_client_refus ; la plateforme ne paie pas
 * au-delà). Puis le PDG : son plafond (budget.jour, tr_budget_niveau, vérifié à part). Les autres : leur plafond
 * (0 = fermé) et celui de tout le réseau (budget.reseau).
 */
function tr_budget_refus(?array $p = null): string {
    if (($mois = tr_budget_client_refus()) !== '') return $mois;
    $p ??= tr_moi();
    if ($p['profil'] === 'pdg') return '';
    if (!(int) $p['actif']) return tr_t('Ton accès à Troop est suspendu.');
    $b = (float) tr_budget_personne($p);
    if ($b <= 0) return tr_t('Ton budget Troop n\'est pas encore ouvert : demande-le au siège.');
    if (tr_depense_personne((int) $p['id']) >= $b) return tr_t('Ton budget Troop du jour est épuisé. Il revient à minuit.');
    $r = max(0.0, (float) str_replace(',', '.', (string) tr_reglage('budget.reseau', '0')));
    if ($r <= 0) return tr_t('Le budget Troop du réseau n\'est pas encore ouvert : demande-le au siège.');
    if (tr_depense_reseau() >= $r) return tr_t('Le budget Troop du réseau est épuisé pour aujourd\'hui. Il revient à minuit.');
    return '';
}

/**
 * La personne qui parle : celle de la session (src/session.php ; public/api/_amorce.php la pose, et toute page de
 * l'API exige une session : sans elle, 401 avant d'arriver ici). Sans personne posée (un travail de fond : le cron, un
 * sous-agent, un script de l'exploitant), le dirigeant du client courant (tr_dirigeant), jamais un numéro 0.
 */
function tr_moi(): array {
    $p = $GLOBALS['TR_MOI'] ?? null;
    return is_array($p) ? $p : tr_dirigeant();
}
function tr_moi_poser(?array $p): void { $GLOBALS['TR_MOI'] = $p; }
function tr_est_pdg(?array $p = null): bool { return ($p ?? tr_moi())['profil'] === 'pdg'; }

/** Ce que la page sait de la personne connectée : son nom, son profil, ses magasins, ses fonctions. */
function tr_moi_public(): array {
    $p = tr_moi();
    return ['id' => (int) $p['id'], 'nom' => (string) $p['nom'], 'profil' => (string) $p['profil'], 'profil_nom' => tr_profils_noms()[$p['profil']] ?? '',
        'magasins' => $p['magasins'] ?? [], 'fonctions' => tr_fonctions_de($p),
        // le nom des API saisies (api:<id>) que la personne a, pour « Ce que tu peux me demander » (lot 4, Task 3)
        'fonctions_noms' => (object) array_map(static fn($f) => $f[0], array_filter(tr_fonctions(), 'tr_fonction_api', ARRAY_FILTER_USE_KEY)),
        'session' => isset($GLOBALS['TR_SESSION']),
        'support' => tr_support() > 0];   // l'exploitant, en accès support (lecture seule, src/exploitants.php)
}

/** Les téléphones des dirigeants (le réglage acces.pdg du client, posé à sa création et au back office). */
function tr_pdg_telephones(): array {
    return array_values(array_filter(array_map('tr_telephone_normal', explode(',', (string) tr_reglage('acces.pdg', ''))), static fn($t) => $t !== ''));
}

/** Tout ce que le back office montre de l'accès. */
function tr_acces_etat(): array {
    // Les écrans ne montrent que les fonctions du client (tr_fonctions) ; le Oui / Non d'une fonction cachée reste en base
    // (Ruling T2-b) sans se montrer.
    $fs = tr_fonctions();
    $libelles = tr_fonctions_libelles();
    $personnes = tr_personnes();
    foreach ($personnes as &$p) {
        $p['fonctions'] = tr_fonctions_de($p); $p['depense'] = round(tr_depense_personne($p['id']), 2); $p['budget_effectif'] = tr_budget_personne($p);
        foreach (['plus', 'moins'] as $k) $p[$k] = array_values(array_filter($p[$k], static fn($f) => isset($fs[$f])));
    }
    unset($p);
    return [
        'fonctions' => array_map(static fn($k, $f) => ['id' => $k, 'nom' => $libelles[$k][0] ?? $f[0],
            'description' => $libelles[$k][1] ?? (tr_fonction_api($k) ? tr_t('L\'API %s, opérations permises', $f[0]) : $f[1]), 'outils' => $f[2], 'sensible' => $f[3]],
            array_keys($fs), array_values($fs)),
        'fonctions_sans_connexion' => tr_fonctions_sans_connexion(),
        'profils' => tr_profils(),
        'noms_profils' => tr_profils_noms(),
        'personnes' => $personnes,
        'budget' => ['pdg' => (string) tr_reglage('budget.jour'), 'audit' => (string) tr_reglage('budget.audit'), 'reseau' => (string) tr_reglage('budget.reseau', '0'),
            'depense_pdg' => tr_budget_jour()['depense'], 'depense_reseau' => round(tr_depense_reseau(), 2)],
    ];
}
