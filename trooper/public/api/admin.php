<?php
// Le back office de Troop (29/11/2026, Sam : « un vrai back office avec qui a accès à quoi, tous les postes et
// fonctions… complet et super paramétrable, avec les humeurs, les danses ») : /trooper/admin/. Le PDG seulement, et
// toujours avec une session (un code SMS, lot 3 : la garde de _amorce.php l'exige de toutes les pages) : il contient
// les noms et les téléphones des personnes.
// GET : tout ; ?op=bienvenue : la mise en route seule (src/bienvenue.php) ; ?op=connexions : les connexions seules.
// POST {op, …} : pdg, profils, personne, budget, poste, poste_activer, bienvenue_avancer, humeurs, danse, parametre…
// (chaque POST rend tout). L'écran « Connexions » (lot 4, src/connexions.php) : connexions, connexion_enregistrer
// {id?, type, nom, url, config, jeton?} (un jeton vide garde l'actuel), connexion_tester {id} (ou {id?, brouillon :
// la saisie de la fenêtre, rien d'enregistré}), connexion_retirer {id} ; chacune rend sa réponse et la liste, jamais un
// secret (secret_pose, et ses 4 derniers caractères) ; une saisie refusée : 400 ; la connexion d'un autre : 404.
// Les API saisies à la main (lot 4, Task 3, src/api_manuelle.php) : connexion_enregistrer {type: manuelle, nom, url,
// config: {swagger_url, auth: {type, nom}, permises}, swagger_texte?, jeton?, droits?: {consultant, franchise}} ;
// api_lire_swagger {url | texte | id} (les opérations lues, rien n'est gardé) ; api_essayer {id, operation, parametres}
// ou {brouillon: {url, auth, jeton, swagger_url | swagger_texte}, …} (une lecture seulement). La page rend aussi les
// suggestions (les API vues dans les dépôts) et, dans api_bibliotheque.manuelles, les lectures permises des API saisies.
define('TR_PDG_SEUL', 1);
require __DIR__ . '/_amorce.php';

/** Les magasins du réseau (pour cocher ceux d'une personne) : la liste du cockpit (sa connexion), gardée une heure. */
function tr_bo_magasins(): array {
    $c = json_decode((string) tr_reglage('bo.magasins', ''), true);
    if (is_array($c) && (int) ($c['le'] ?? 0) > time() - 3600) return $c['l'];
    $l = [];
    try {
        [$code, $r] = tr_cockpit_api('GET', '/stores', [], null, 'cockpit', 20);
        foreach ($code === 200 ? (json_decode($r, true) ?: []) : [] as $s)
            if (is_array($s) && (int) ($s['id'] ?? 0) > 0) $l[] = ['id' => (int) $s['id'], 'nom' => (string) ($s['nom'] ?? ''), 'fr' => (string) ($s['fr'] ?? ''), 'ouvert' => ($s['status'] ?? '') === 'Ouvert'];
    } catch (Throwable $e) { error_log('trooper bo magasins : ' . tr_sans_secret($e->getMessage())); }
    if ($l) tr_reglage_ecrire('bo.magasins', json_encode(['le' => time(), 'l' => $l], JSON_UNESCAPED_UNICODE));
    return $l;
}

/** Une opération de l'écran « Connexions » : sa réponse, plus la liste (tr_connexions_ecran). Une saisie refusée : 400 ;
 *  une connexion inconnue (ou d'un autre client) : 404. */
function tr_bo_connexions(string $op, array $in): never {
    $id = isset($in['id']) && $in['id'] !== '' && $in['id'] !== null && is_scalar($in['id']) ? (int) $in['id'] : null;
    try {
        $r = match ($op) {
            'connexion_enregistrer' => ['ok' => true, 'id' => tr_connexion_enregistrer_saisie($in)],
            'connexion_tester' => is_array($in['brouillon'] ?? null) ? tr_connexion_essayer_saisie($in['brouillon'], $id) : tr_connexion_tester((int) $id),
            'connexion_retirer' => ['ok' => true, 'actions' => tr_connexion_retirer((int) $id)],
            'api_lire_swagger' => tr_api_lire_saisie($in),
            'api_essayer' => tr_api_essayer_saisie($in),
            default => [],
        };
    } catch (InvalidArgumentException $e) { tr_erreur($e->getMessage(), $e->getCode() === 404 ? 404 : 400); }
    tr_json($r + ['connexions' => tr_connexions_ecran(), 'suggestions' => tr_api_suggestions()]);
}

tr_api(function () {
    $in = tr_entree();
    // l'assistant « Bienvenue » (lot 3, Task 8) : sa mise en route, sans le reste de la page
    if (tr_methode() !== 'POST' && ($in['op'] ?? '') === 'bienvenue') tr_json(tr_bienvenue());
    if (tr_methode() !== 'POST' && ($in['op'] ?? '') === 'connexions') tr_bo_connexions('connexions', $in);
    if (tr_methode() === 'POST') {
        $op = (string) ($in['op'] ?? '');
        if (in_array($op, ['connexions', 'connexion_enregistrer', 'connexion_tester', 'connexion_retirer', 'api_lire_swagger', 'api_essayer'], true)) tr_bo_connexions($op, $in);
        try {
            switch ($op) {
                case 'pdg': {
                    $t = array_values(array_unique(array_filter(array_map('tr_telephone_normal', is_array($in['telephones'] ?? null) ? $in['telephones'] : explode(',', (string) ($in['telephones'] ?? ''))))));
                    if (!$t) throw new InvalidArgumentException(tr_t('au moins un téléphone de PDG (+32…)'));
                    $moi = tr_moi();
                    if (($moi['telephone'] ?? '') !== '' && !in_array($moi['telephone'], $t, true)) throw new InvalidArgumentException(tr_t('ton propre téléphone doit rester dans la liste : sans lui, les alertes des contrôles « au dirigeant » ne t\'arrivent plus'));
                    tr_reglage_ecrire('acces.pdg', implode(',', $t));
                    break;
                }
                case 'profils': tr_profils_ecrire(is_array($in['profils'] ?? null) ? $in['profils'] : []); break;
                case 'personne': $in['id'] = tr_personne_ecrire($in); break;
                case 'budget': {
                    foreach (['pdg' => 'budget.jour', 'audit' => 'budget.audit', 'reseau' => 'budget.reseau'] as $k => $cle) {
                        if (!array_key_exists($k, $in)) continue;
                        $v = str_replace(',', '.', trim((string) $in[$k]));
                        if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $v)) throw new InvalidArgumentException(tr_t('%s : un montant en euros', $k));
                        tr_reglage_ecrire($cle, $v);
                    }
                    break;
                }
                case 'poste': tr_poste_ecrire((string) ($in['id'] ?? ''), $in); break;
                // l'assistant « Bienvenue » (src/bienvenue.php) : une étape faite ; un agent allumé ou coupé (seul `actif` change)
                case 'bienvenue_avancer': tr_bienvenue_avancer((string) ($in['etape'] ?? '')); break;
                case 'poste_activer': {
                    // actif se dit : absent, vide ou illisible, 422 et rien d'écrit (A7 : il coupait l'agent sans le dire)
                    $a = $in['actif'] ?? null;
                    $actif = is_bool($a) ? $a : (is_int($a) || (is_string($a) && trim($a) !== '') ? filter_var($a, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null);
                    if ($actif === null) throw new InvalidArgumentException(tr_t('actif : vrai ou faux'));
                    tr_poste_activer((string) ($in['id'] ?? ''), $actif);
                    break;
                }
                // La fiche et la formation continue des postes (src/formation_postes.php).
                case 'fiche': tr_savoir_ajouter((string) ($in['poste'] ?? ''), 'fiche', (string) ($in['champ'] ?? ''), (string) ($in['texte'] ?? ''), 'écrit au back office', 'pdg', null, true); break;
                case 'fiche_origine': tr_fiche_origine((string) ($in['poste'] ?? ''), (string) ($in['champ'] ?? '')); break;
                case 'lecon': tr_savoir_ajouter((string) ($in['poste'] ?? ''), 'lecon', '', (string) ($in['texte'] ?? ''), (string) ($in['raison'] ?? 'écrit au back office'), 'pdg', null, true, !empty($in['partage'])); break;
                case 'savoir_valider': tr_savoir_valider((int) ($in['id'] ?? 0), isset($in['texte']) ? (string) $in['texte'] : null); break;
                case 'savoir_refuser': tr_savoir_statut((int) ($in['id'] ?? 0), 'refuse'); break;
                case 'savoir_retirer': tr_savoir_statut((int) ($in['id'] ?? 0), 'retire'); break;
                case 'savoir_partage': tr_q('UPDATE ai_tro_savoir SET partage = ?, maj = ? WHERE id = ? AND client_id = ?', [!empty($in['partage']) ? 1 : 0, tr_maintenant(), (int) ($in['id'] ?? 0), tr_client()]); break;
                case 'savoir_revenir': tr_savoir_revenir((int) ($in['id'] ?? 0)); break;
                // Les rapports des postes (src/rapports.php).
                case 'rapport_cfg': tr_rapport_cfg_ecrire((string) ($in['poste'] ?? ''), $in); break;
                case 'rapport_lancer': tr_rapport_lancer((string) ($in['poste'] ?? ''), 'demande'); break;
                case 'rapport_blocs': tr_rapport_blocs_ecrire((string) ($in['poste'] ?? ''), is_array($in['blocs'] ?? null) ? $in['blocs'] : []); break;
                // Les contrôles automatiques (src/controles_auto.php).
                case 'controle': $GLOBALS['TR_CTRL_ID'] = tr_controle_ecrire($in);
                    // son poids et ses points haut et bas (en % des magasins qui répondent oui), réglés avec lui
                    if (isset($in['poids']) || isset($in['haut'])) tr_ctrl_ponderation_ecrire($GLOBALS['TR_CTRL_ID'], $in['poids'] ?? 1, $in['haut'] ?? 100, $in['bas'] ?? 80);
                    if (isset($in['part']) && $in['part'] !== '' && !empty($in['actif'])) tr_poids_part((string) ($in['poste'] ?? ''), 'c:' . $GLOBALS['TR_CTRL_ID'], $in['part']);
                    break;
                case 'controle_tester': {
                    $id = (int) ($in['id'] ?? 0); $c = null;
                    foreach (tr_controles() as $x) if ($x['id'] === $id) $c = $x;
                    if (!$c) tr_erreur(tr_t('contrôle inconnu'), 404);
                    $GLOBALS['TR_CTRL_TEST'] = ['id' => $id, 'lignes' => tr_controle_verifier($c, false)];
                    break;
                }
                case 'controle_supprimer': tr_q('DELETE FROM ai_tro_controles WHERE id = ? AND client_id = ?', [(int) ($in['id'] ?? 0), tr_client()]); break;
                case 'rapports_tous': $GLOBALS['TR_RAPPORTS_TOUS'] = tr_rapports_tous(); break;
                case 'formation_auto': tr_reglage_ecrire('formation.auto_valider', !empty($in['auto']) ? '1' : '0'); break;
                case 'reviser': {
                    set_time_limit(300);
                    // 502 pour ce que Claude a refusé ou rendu d'illisible, dit au PDG (TrRefusApi) ; le reste remonte à tr_api :
                    // une panne de la base, 503 « base de données indisponible » ; toute autre panne, « erreur du serveur »
                    // (son texte au journal du serveur seulement, L2-R16)
                    try { $n = tr_poste_reviser((string) ($in['poste'] ?? '')); }
                    catch (TrRefusApi $e) { tr_erreur(tr_erreur_lisible(tr_sans_secret($e->getMessage())), 502); }
                    $GLOBALS['TR_REVISION'] = $n;
                    break;
                }
                case 'humeurs': tr_humeurs_ecrire($in); break;
                // les indicateurs d'un poste : ses demandes à l'API, seuil bas et haut, l'écart divisé par 5
                // l'indicateur voyage dans « jauge » : son champ « op » (A ÷ B…) n'est pas l'opération du back office
                case 'jauge': $GLOBALS['TR_JAUGE_ID'] = tr_jauge_ecrire((string) ($in['poste'] ?? ''), (is_array($in['jauge'] ?? null) ? $in['jauge'] : []) + ['id' => (string) ($in['id'] ?? '')]);
                    if (isset($in['part']) && $in['part'] !== '') tr_poids_part((string) ($in['poste'] ?? ''), 'j:' . $GLOBALS['TR_JAUGE_ID'], $in['part']);   // sa part du score, en %
                    break;
                case 'part': tr_poids_part((string) ($in['poste'] ?? ''), (string) ($in['cle'] ?? ''), $in['part'] ?? null); break;
                case 'jauge_essai': $GLOBALS['TR_JAUGE_ESSAI'] = tr_jauge_essai(is_array($in['jauge'] ?? null) ? $in['jauge'] : []); break;   // l'assistant : rien n'est enregistré
                case 'jauge_supprimer': tr_jauge_supprimer((string) ($in['poste'] ?? ''), (string) ($in['id'] ?? '')); break;
                case 'jauge_origine': tr_jauges_origine((string) ($in['poste'] ?? '')); break;
                case 'echelle': tr_echelle_ecrire((string) ($in['poste'] ?? ''), is_array($in['echelle'] ?? null) ? $in['echelle'] : []); break;   // H1 → H5 : de, à, le ton
                case 'ctrl_ponderation': tr_ctrl_ponderation_ecrire((int) ($in['id'] ?? 0), $in['poids'] ?? null, $in['haut'] ?? null, $in['bas'] ?? null); break;
                case 'jauge_mesurer': {
                    $role = (string) ($in['poste'] ?? '');
                    if ($role === 'tous') { foreach (array_keys(TR_ROLES) as $r) tr_jauge_mesurer($r, true); }
                    elseif (!isset(TR_ROLES[$role])) throw new InvalidArgumentException(tr_t('poste inconnu'));
                    elseif (tr_jauge_mesurer($role, true) === null) throw new InvalidArgumentException(tr_t('ce poste n\'a pas d\'indicateur'));
                    break;
                }
                case 'danse': tr_danse_ecrire(array_intersect_key($in, TR_DANSE_DEFAUT)); break;
                case 'parametre': {
                    $cle = (string) ($in['cle'] ?? '');
                    if (!in_array($cle, ['humour', 'franchise', 'concision', 'autonomie'], true)) throw new InvalidArgumentException(tr_t('réglage inconnu'));
                    $v = (string) (int) ($in['valeur'] ?? -1);
                    if ((int) $v < 0 || (int) $v > 100) throw new InvalidArgumentException(tr_t('de 0 à 100'));
                    tr_regle_ecrire('parametre', $cle, $v, 'pdg', 'back office');
                    break;
                }
                default: tr_erreur(tr_t('opération inconnue'));
            }
        } catch (InvalidArgumentException $e) { tr_erreur($e->getMessage(), $e->getCode() === 400 ? 400 : 422); }   // 400 : un contrôle avec un SMS sans compte SMS
    }
    $parametres = array_column(tr_tous("SELECT cle, texte FROM ai_tro_regles WHERE client_id = ? AND type = 'parametre'", [tr_client()]), 'texte', 'cle');
    // les libellés dans la langue de la personne (lot 3) : les clés, elles, ne changent pas
    $jauge = tr_jauge_libelles();
    tr_json([
        'moi' => tr_moi_public(),
        'bienvenue' => tr_bienvenue(),
        'acces' => tr_acces_etat() + ['pdg_telephones' => tr_pdg_telephones()],
        'postes' => tr_postes_bo(),
        'formation' => tr_postes_formation(),
        'fiche_champs' => tr_fiche_champs_ecran(),
        'fiche_partagee' => TR_FICHE_PARTAGEE,
        'formation_auto' => tr_formation_auto(),
        'rapports' => tr_rapports_bo(),
        'rapports_tous' => $GLOBALS['TR_RAPPORTS_TOUS'] ?? null,
        'frequences' => tr_rapport_frequences_libelles(),
        'blocs_cockpit' => TR_BLOCS_COCKPIT,
        'blocs_kpi' => tr_blocs_kpi(),
        'controles' => (function () { tr_controles_graine(); return tr_controles(); })(),
        'ctrl' => tr_ctrl_libelles(),
        'controle_test' => $GLOBALS['TR_CTRL_TEST'] ?? null, 'controle_id' => $GLOBALS['TR_CTRL_ID'] ?? null,
        'revision' => $GLOBALS['TR_REVISION'] ?? null,
        'humeurs' => tr_humeurs(),
        'jauges' => tr_jauges_bo(),
        'jauge_sources' => $jauge['sources'], 'jauge_agregats' => $jauge['agregats'], 'jauge_types' => $jauge['types'],
        'jauge_id' => $GLOBALS['TR_JAUGE_ID'] ?? null, 'jauge_essai' => $GLOBALS['TR_JAUGE_ESSAI'] ?? null,
        'jauge_ops' => $jauge['ops'], 'jauge_bibliotheque' => TR_JAUGE_BIBLIOTHEQUE,
        // la bibliothèque complète : les lectures du cockpit (GET /trooper/routes, gardées une heure) et du Social
        'api_bibliotheque' => ['cockpit' => tr_api_bibliotheque(), 'social' => TR_SOCIAL_BIBLIOTHEQUE, 'manuelles' => tr_api_bibliotheque_manuelles()],
        'danse' => tr_danse_cfg(),
        'danses' => TR_DANSES,
        'parametres' => array_intersect_key($parametres, array_flip(['humour', 'franchise', 'concision', 'autonomie'])),
        'magasins' => tr_a_connexion('cockpit') ? tr_bo_magasins() : [],
        'connexions' => tr_connexions_ecran(),
        'suggestions' => tr_api_suggestions(),
        'activite' => tr_tous("SELECT q.id, q.texte, q.statut, q.cree, q.personne_id, p.nom, p.profil FROM ai_tro_questions q
            JOIN ai_tro_personnes p ON p.id = q.personne_id AND p.client_id = q.client_id
            WHERE q.client_id = ? AND q.personne_id > 0 AND p.profil <> 'pdg' ORDER BY q.id DESC LIMIT 40", [tr_client()]),
    ]);
});
