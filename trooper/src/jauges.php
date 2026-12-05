<?php
// Trooper — les QUESTIONS de chaque poste, pondérées, et ses 5 humeurs (29/11/2026, Sam : « seuil haut, bas, et on divise
// par 5 », « chaque poste a un tableau avec chaque fois les demandes (API), le type de réponse qu'on veut », puis « pour
// chaque poste, l'humeur dépend du % de l'objectif : normal est H3 ; chaque demande de rapport et tâche est pondérée pour
// avoir en dessous un chiffre qui détermine l'humeur du poste ; chaque rapport doit être créé avec une bibliothèque d'API
// disponible », « contrôles et rapport sont à fusionner dans un tableau, avec un très bien construit wizard pour créer les
// questions et pondérer les réponses », « H1 de 90 à 95 : dans un tableau, c'est 2 variables, avec le ton qui va avec »).
//
// Un poste a des questions de trois sortes, dans un même tableau :
//  - UN CHIFFRE (ici, réglage `humeurs.jauges`, poste → liste) : une demande GET de la bibliothèque (l'objectif du jour, le
//    cockpit, le Social ; liste de magasins, champ du magasin, filtre, chiffre ; en option A op B), son POINT HAUT (la réponse
//    qui le rend très content, H1) et son POINT BAS (pas content du tout, H5) — Sam : « le Trooper doit toujours me demander,
//    à chaque nouveau contrôle, quel est le point haut et bas ». Le normal (H3) est leur milieu. Sa réponse devient un % de
//    l'objectif, en ligne droite : le milieu = 100 %, le point haut = 115 %, le point bas = 85 % (borné de 0 à 150 %) ; le sens
//    se lit dans les points (point haut 0, point bas 4 : moins, c'est mieux). Une liste : un % par magasin, le réseau = leur
//    moyenne ;
//  - OUI / NON, magasin par magasin : un contrôle automatique (`ai_tro_controles`, src/controles_auto.php, avec ses alertes) ;
//    sa réponse = la part des magasins qui répondent oui, avec ses points haut et bas (100 % et 80 % des magasins par défaut) ;
//  - LE POSTE RÉPOND DANS SON RAPPORT : les points de contrôle de sa fiche (texte), lus par Claude, sans poids.
// Chaque question a un POIDS ; le SCORE du poste = la moyenne pondérée des % de l'objectif. Son ÉCHELLE (`humeurs.echelle`,
// par poste) : H1 → H5, chacune de … à … % et le TON qui va avec ; 100 % (le normal) tombe en H3. Le score donne l'humeur et
// le ton du poste (ses réponses, ses rapports). Sans Claude, sans coût : des lectures GET, gardées 10 minutes.
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_JAUGE_SOURCES = ['objectif' => 'L\'objectif du jour du réseau (projection de fin de journée)', 'cockpit' => 'Le cockpit (GET)', 'social' => 'Le module Social (GET)'];
const TR_JAUGE_AGREGATS = ['somme' => 'la somme des magasins', 'moyenne' => 'la moyenne des magasins'];
const TR_JAUGE_TYPES = ['nombre' => 'Un nombre', 'pourcentage' => 'Un pourcentage', 'montant' => 'Un montant (€)', 'compte' => 'Un compte (combien de lignes)',
    'jours' => 'Un nombre de jours', 'oui_non' => 'Oui / non (1 / 0)'];
const TR_JAUGE_PLAFOND = 150.0;   // un % de l'objectif ne dépasse pas 150 %
const TR_JAUGE_PENTE = 30.0;   // du point bas au point haut : 30 points de % (85 % → 115 %)
/** L'échelle d'origine d'un poste : 100 % (le normal) en H3 ; chaque humeur, de … à … % (vide : sans borne), et son ton. */
const TR_ECHELLE_DEFAUT = [
    1 => ['de' => 115.0, 'a' => null, 'ton' => 'Enthousiaste et fier : il félicite, cite le chiffre qui brille, propose d\'aller plus loin.'],
    2 => ['de' => 105.0, 'a' => 115.0, 'ton' => 'Positif et encourageant : ce qui va bien d\'abord, puis un point à surveiller.'],
    3 => ['de' => 95.0, 'a' => 105.0, 'ton' => 'Factuel et calme : les chiffres, sans emphase. Normal : on tient le cap.'],
    4 => ['de' => 85.0, 'a' => 95.0, 'ton' => 'Préoccupé et direct : ce qui ne va pas d\'abord, les magasins en cause, une action par problème.'],
    5 => ['de' => null, 'a' => 85.0, 'ton' => 'Alarmé, cynique, il crie : le problème grave en premier, il exige un plan tout de suite.'],
];
const TR_JAUGE_CACHE = 600;
/** Deux demandes combinées (29/11/2026, Sam : « via un wizard… sélectionner dans la bibliothèque d'API, +, −, une seconde
 *  API, mettre les variables, faire un test, la donnée basse et haute, si H1 est en haut ou en bas ») : A op B, magasin par
 *  magasin quand les deux sont des listes ; le réseau, A du réseau op B du réseau. */
const TR_JAUGE_OPS = ['' => 'aucune', '+' => 'A + B', '-' => 'A − B', '*' => 'A × B', '/' => 'A ÷ B', '%' => 'A ÷ B, en %'];

/** Les libellés de l'assistant des indicateurs au back office (sources, réseau, types, opérations), dans la langue de
 *  la personne (lot 3) ; les clés ne changent pas. En français, les constantes mot pour mot (un test le vérifie). */
function tr_jauge_libelles(): array {
    return [
        'sources' => ['objectif' => tr_t('L\'objectif du jour du réseau (projection de fin de journée)'), 'cockpit' => tr_t('Le cockpit (GET)'), 'social' => tr_t('Le module Social (GET)')],
        'agregats' => ['somme' => tr_t('la somme des magasins'), 'moyenne' => tr_t('la moyenne des magasins')],
        'types' => ['nombre' => tr_t('Un nombre'), 'pourcentage' => tr_t('Un pourcentage'), 'montant' => tr_t('Un montant (€)'), 'compte' => tr_t('Un compte (combien de lignes)'),
            'jours' => tr_t('Un nombre de jours'), 'oui_non' => tr_t('Oui / non (1 / 0)')],
        'ops' => ['' => tr_t('aucune'), '+' => 'A + B', '-' => 'A − B', '*' => 'A × B', '/' => 'A ÷ B', '%' => tr_t('A ÷ B, en %')],
    ];
}
const TR_JAUGE_OP_SIGNES = ['+' => '+', '-' => '−', '*' => '×', '/' => '÷', '%' => '÷ (en %)'];
/** La bibliothèque de l'assistant : les demandes de lecture connues, avec la liste et le chiffre quand on les connaît (sinon,
 *  l'essai montre la réponse et on choisit). Les routes : celles que lisent déjà les écrans du cockpit et du Social. */
const TR_JAUGE_BIBLIOTHEQUE = [
    ['id' => 'objectif', 'groupe_bib' => 'Réseau', 'nom' => 'L\'objectif du jour du réseau, en projection de fin de journée (%)', 'source' => 'objectif', 'chemin' => '', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'CA réalisé aujourd\'hui ÷ objectif du jour, en %.'],
    ['id' => 'periode', 'groupe_bib' => 'Réseau', 'nom' => 'Le résultat de la semaine, jour par jour', 'source' => 'cockpit', 'chemin' => '/exploitation/periode?vue=semaine', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'reseau.jours : CA, objectif de chaque jour.'],
    ['id' => 'stores-perf', 'groupe_bib' => 'Réseau', 'nom' => 'La performance des magasins', 'source' => 'cockpit', 'chemin' => '/stores/perf', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'ventes-reseau', 'groupe_bib' => 'Ventes', 'nom' => 'Les ventes du réseau de la semaine (face à l\'an passé)', 'source' => 'cockpit', 'chemin' => '/ventes/reseau?vue=semaine', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'taches-classement', 'groupe_bib' => 'Exploitation', 'nom' => 'Le classement des tâches d\'hier, par magasin', 'source' => 'cockpit', 'chemin' => '/taches/classement?date={hier}', 'liste' => 'magasins', 'groupe' => 'nom', 'filtre' => '', 'champ' => 'taux', 'aide' => 'taux d\'exécution, obligatoiresManquees.'],
    ['id' => 'controles-qualite', 'groupe_bib' => 'Qualité', 'nom' => 'Les contrôles photo des tâches (le mois)', 'source' => 'cockpit', 'chemin' => '/controles/qualite?m={mois_hier}', 'liste' => 'lignes', 'groupe' => 'shop', 'filtre' => 'date={hier}', 'champ' => '#etat=a_noter', 'aide' => 'Une ligne par tâche photo : etat = la note (1 à 5), a_noter, non_rendue, en_attente.'],
    ['id' => 'autocontroles', 'groupe_bib' => 'Qualité', 'nom' => 'Les autocontrôles faits en magasin', 'source' => 'cockpit', 'chemin' => '/autocontrole/controles', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'reclamations-fournisseurs', 'groupe_bib' => 'Qualité', 'nom' => 'Les réclamations aux fournisseurs (3 mois)', 'source' => 'cockpit', 'chemin' => '/fournisseurs/reclamations?mois=3', 'liste' => 'lignes', 'groupe' => 'magasin', 'filtre' => 'ouverte=1', 'champ' => '#', 'aide' => 'Une ligne par réclamation : ouverte, age (jours), montant, fournisseur.'],
    ['id' => 'reclamations-clients', 'groupe_bib' => 'Qualité', 'nom' => 'Les réclamations', 'source' => 'cockpit', 'chemin' => '/reclamations', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'fidelite', 'groupe_bib' => 'Marketing', 'nom' => 'La fidélité', 'source' => 'cockpit', 'chemin' => '/fidelite', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'social-bilan', 'groupe_bib' => 'Social', 'nom' => 'Le bilan Social de la semaine', 'source' => 'social', 'chemin' => '/bilan?periode=semaine', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'social-commentaires', 'groupe_bib' => 'Social', 'nom' => 'Les commentaires', 'source' => 'social', 'chemin' => '/commentaires', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'social-messages', 'groupe_bib' => 'Social', 'nom' => 'Les messages', 'source' => 'social', 'chemin' => '/messages', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'social-google', 'groupe_bib' => 'Social', 'nom' => 'Les avis Google', 'source' => 'social', 'chemin' => '/google', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
    ['id' => 'social-abonnes', 'groupe_bib' => 'Social', 'nom' => 'Les abonnés', 'source' => 'social', 'chemin' => '/suivi/abonnes', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '', 'aide' => 'Tester pour voir ses chiffres.'],
];

/** Version 0 : seulement ce qui se lit sûrement (l'objectif du jour de l'accueil ; les routes du cockpit que lisent déjà les
 *  contrôles de départ et l'écran des réclamations). Les autres postes se règlent au back office. Le logiciel du cockpit :
 *  seulement chez un client qui a sa connexion (tr_jauges_defaut, lot 2 tâche 7). */
const TR_JAUGES_DEFAUT = [
    'assistant-direction' => [
        ['id' => 'objectif', 'indicateur' => 'Le réseau atteint-il l\'objectif du jour ?', 'source' => 'objectif', 'chemin' => '', 'liste' => '', 'groupe' => '', 'filtre' => '',
            'champ' => '', 'agregat' => 'somme', 'type' => 'pourcentage', 'haut' => 110.0, 'bas' => 90.0, 'poids' => 1, 'unite' => '%'],
        ['id' => 'taches-hier', 'indicateur' => 'Les tâches d\'hier sont-elles faites, magasin par magasin ?', 'source' => 'cockpit', 'chemin' => '/taches/classement?date={hier}', 'liste' => 'magasins',
            'groupe' => 'nom', 'filtre' => '', 'champ' => 'taux', 'agregat' => 'moyenne', 'type' => 'pourcentage', 'haut' => 100.0, 'bas' => 80.0, 'poids' => 2, 'unite' => '%'],
    ],
    'directeur-financier' => [
        ['id' => 'objectif', 'indicateur' => 'Le réseau atteint-il l\'objectif du jour ?', 'source' => 'objectif', 'chemin' => '', 'liste' => '', 'groupe' => '', 'filtre' => '',
            'champ' => '', 'agregat' => 'somme', 'type' => 'pourcentage', 'haut' => 110.0, 'bas' => 90.0, 'poids' => 2, 'unite' => '%'],
        ['id' => 'ca-n1', 'indicateur' => 'Le CA de la semaine tient-il face à l\'an passé, magasin par magasin ?', 'source' => 'cockpit', 'chemin' => '/exploitation/reseau?periode=semaine', 'liste' => 'magasins',
            'groupe' => 'magasin', 'filtre' => '', 'champ' => 'ecart', 'agregat' => 'moyenne', 'type' => 'pourcentage', 'haut' => 10.0, 'bas' => -10.0, 'poids' => 3, 'unite' => '% vs N-1'],
        // le food cost du mois : celui des leviers du cockpit (29/11/2026, Sam : « ne fonctionne pas » — le P&L quotidien du panel
        // (/analyse/pnl/mois) rend un coût matière à 0 : 0 % partout). Points : 36 / 44 → le normal (H3) = 40 %, la cible du
        // réseau (FOOD_COST_CIBLE) ; 44 % = le seuil critique du cockpit.
        ['id' => 'food-cost', 'indicateur' => 'Le food cost du mois tient-il, magasin par magasin ?', 'source' => 'cockpit', 'chemin' => '/leviers/magasins', 'liste' => 'magasins',
            'groupe' => 'nom', 'filtre' => '', 'champ' => 'mois.food.v', 'agregat' => 'moyenne', 'type' => 'pourcentage', 'haut' => 36.0, 'bas' => 44.0, 'poids' => 2, 'unite' => '%'],
    ],
    'recruteur' => [
        // la main-d'œuvre du mois : celle des leviers du cockpit aussi (29/11/2026, Sam : « oui » ; le P&L quotidien du panel en
        // donnait une autre, Corbais 27,4 % au lieu de 19,1 %). Points 14 / 20 → le normal (H3) = 17 %, la cible du réseau
        // (PERSONNEL_CIBLE) ; 20 % = le seuil critique du cockpit.
        ['id' => 'labour', 'indicateur' => 'La main-d\'œuvre tient-elle dans le CA du mois, magasin par magasin ?', 'source' => 'cockpit', 'chemin' => '/leviers/magasins', 'liste' => 'magasins',
            'groupe' => 'nom', 'filtre' => '', 'champ' => 'mois.labour.v', 'agregat' => 'moyenne', 'type' => 'pourcentage', 'haut' => 14.0, 'bas' => 20.0, 'poids' => 2, 'unite' => '%'],
        ['id' => 'ca-heure', 'indicateur' => 'Combien de CA par heure planifiée hier, magasin par magasin ?', 'source' => 'cockpit', 'chemin' => '/exploitation/jour?date={hier}', 'liste' => 'magasins',
            'groupe' => 'magasin', 'filtre' => 'ouvert=1', 'champ' => 'ca', 'agregat' => 'moyenne', 'type' => 'montant', 'haut' => 95.0, 'bas' => 60.0, 'poids' => 2, 'unite' => '€/h', 'op' => '/',
            'b' => ['source' => 'cockpit', 'chemin' => '/exploitation/jour?date={hier}', 'liste' => 'magasins', 'groupe' => 'magasin', 'filtre' => 'ouvert=1', 'champ' => 'planningHeures', 'agregat' => 'somme']],
    ],
    'specialiste-marketing' => [
        ['id' => 'note-google', 'indicateur' => 'La note Google de chaque magasin tient-elle ?', 'source' => 'cockpit', 'chemin' => '/marketing/avis', 'liste' => 'magasins',
            'groupe' => 'nom', 'filtre' => '', 'champ' => 'note', 'agregat' => 'moyenne', 'type' => 'nombre', 'haut' => 4.7, 'bas' => 4.2, 'poids' => 2, 'unite' => '★'],
        ['id' => 'campagnes', 'indicateur' => 'Combien de campagnes sont en cours dans le réseau ?', 'source' => 'cockpit', 'chemin' => '/marketing/hub', 'liste' => '',
            'groupe' => '', 'filtre' => '', 'champ' => 'campagnes.chiffres.enCours', 'agregat' => 'somme', 'type' => 'compte', 'haut' => 3.0, 'bas' => 0.0, 'poids' => 1, 'unite' => 'campagnes'],
    ],
    // le community manager : le bilan Social de la semaine (module Social, une ligne par boutique)
    'community-manager' => [
        ['id' => 'posts-quota', 'indicateur' => 'Chaque magasin a-t-il publié son quota de la semaine ?', 'source' => 'social', 'chemin' => '/bilan?periode=semaine', 'liste' => 'lignes',
            'groupe' => 'nom', 'filtre' => '', 'champ' => 'posts', 'agregat' => 'somme', 'type' => 'pourcentage', 'haut' => 100.0, 'bas' => 50.0, 'poids' => 3, 'unite' => '% du quota', 'op' => '%',
            'b' => ['source' => 'social', 'chemin' => '/bilan?periode=semaine', 'liste' => 'lignes', 'groupe' => 'nom', 'filtre' => '', 'champ' => 'quota', 'agregat' => 'somme']],
        ['id' => 'a-traiter', 'indicateur' => 'Combien de commentaires et messages à traiter, par magasin ?', 'source' => 'social', 'chemin' => '/bilan?periode=semaine', 'liste' => 'lignes',
            'groupe' => 'nom', 'filtre' => '', 'champ' => 'aTraiter', 'agregat' => 'somme', 'type' => 'compte', 'haut' => 0.0, 'bas' => 5.0, 'poids' => 2, 'unite' => 'à traiter'],
        ['id' => 'en-retard', 'indicateur' => 'Combien de réponses en retard (plus de 24 h), par magasin ?', 'source' => 'social', 'chemin' => '/bilan?periode=semaine', 'liste' => 'lignes',
            'groupe' => 'nom', 'filtre' => '', 'champ' => 'enRetard', 'agregat' => 'somme', 'type' => 'compte', 'haut' => 0.0, 'bas' => 3.0, 'poids' => 2, 'unite' => 'en retard'],
        ['id' => 'note-google', 'indicateur' => 'La note Google de chaque magasin tient-elle ?', 'source' => 'social', 'chemin' => '/bilan?periode=semaine', 'liste' => 'lignes',
            'groupe' => 'nom', 'filtre' => '', 'champ' => 'note', 'agregat' => 'moyenne', 'type' => 'nombre', 'haut' => 4.7, 'bas' => 4.2, 'poids' => 1, 'unite' => '★'],
    ],
    // le spécialiste vente et planogramme (29/11/2026) : la semaine du réseau (/exploitation/reseau : panier, produits, tickets
    // par magasin) ; points = seuils du cockpit (KPI « Ticket moyen » alerte 13 €, critique 11 € ; « Articles par ticket » 3,6 et 3,2) :
    // le normal (H3) = le seuil d'alerte, le point bas = le seuil critique. Les photos types des rayons : posées ÷ rayons.
    'specialiste-vente' => [
        ['id' => 'panier-semaine', 'indicateur' => 'Le panier moyen de la semaine tient-il, magasin par magasin ?', 'source' => 'cockpit', 'chemin' => '/exploitation/reseau?periode=semaine', 'liste' => 'magasins',
            'groupe' => 'magasin', 'filtre' => '', 'champ' => 'panier', 'agregat' => 'moyenne', 'type' => 'montant', 'haut' => 15.0, 'bas' => 11.0, 'poids' => 2, 'unite' => '€'],
        ['id' => 'articles-ticket', 'indicateur' => 'Combien d\'articles par ticket cette semaine, magasin par magasin ?', 'source' => 'cockpit', 'chemin' => '/exploitation/reseau?periode=semaine', 'liste' => 'magasins',
            'groupe' => 'magasin', 'filtre' => '', 'champ' => 'produits', 'agregat' => 'somme', 'type' => 'nombre', 'haut' => 4.0, 'bas' => 3.2, 'poids' => 2, 'unite' => 'articles', 'op' => '/',
            'b' => ['source' => 'cockpit', 'chemin' => '/exploitation/reseau?periode=semaine', 'liste' => 'magasins', 'groupe' => 'magasin', 'filtre' => '', 'champ' => 'tickets', 'agregat' => 'somme']],
        ['id' => 'photos-rayons', 'indicateur' => 'Les photos types des rayons sont-elles posées ?', 'source' => 'cockpit', 'chemin' => '/rayons/photos', 'liste' => '',
            'groupe' => '', 'filtre' => '', 'champ' => 'poses', 'agregat' => 'somme', 'type' => 'pourcentage', 'haut' => 100.0, 'bas' => 60.0, 'poids' => 1, 'unite' => '% des rayons', 'op' => '%',
            'b' => ['source' => 'cockpit', 'chemin' => '/rayons/photos', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => 'total', 'agregat' => 'somme']],
    ],
    // l'assistant technique : l'analyse des photos (29/11/2026, Sam : « surtout de l'analyse photos ») — les photos des tâches du
    // mois (/controles/qualite : une ligne par tâche, sa photo, sa note de 1 à 5, son état) : la part des photos notées qui sont
    // conformes (4 ou 5), et la file des photos qui attendent un avis. Les photos elles-mêmes : l'outil photos_taches.
    'assistant-technique' => [
        ['id' => 'photos-conformes', 'indicateur' => 'Les photos des tâches du mois sont-elles conformes, magasin par magasin ?', 'source' => 'cockpit', 'chemin' => '/controles/qualite', 'liste' => 'lignes',
            'groupe' => 'shop', 'filtre' => 'photo=1&note>=4', 'champ' => '#', 'agregat' => 'somme', 'type' => 'pourcentage', 'haut' => 100.0, 'bas' => 80.0, 'poids' => 3, 'unite' => '% conformes', 'op' => '%',
            'b' => ['source' => 'cockpit', 'chemin' => '/controles/qualite', 'liste' => 'lignes', 'groupe' => 'shop', 'filtre' => 'photo=1&note>=1', 'champ' => '#', 'agregat' => 'somme']],
        ['id' => 'photos-a-noter', 'indicateur' => 'Combien de photos attendent leur avis, par magasin ?', 'source' => 'cockpit', 'chemin' => '/controles/qualite', 'liste' => 'lignes',
            'groupe' => 'shop', 'filtre' => 'photo=1', 'champ' => '#etat=a_noter', 'agregat' => 'somme', 'type' => 'compte', 'haut' => 0.0, 'bas' => 40.0, 'poids' => 2, 'unite' => 'photos'],
    ],
    // l'animateur réseau (29/11/2026) : la synthèse des visites (/visites/synthese, une boutique par magasin : le CA des 7 derniers
    // jours face à l'objectif, en %, et les signaux d'alerte — visite due, jamais visitée, note Google sous la cible…), le helpdesk
    'animateur-reseau' => [
        ['id' => 'ca-objectif-semaine', 'indicateur' => 'Le CA des 7 derniers jours tient-il l\'objectif, magasin par magasin ?', 'source' => 'cockpit', 'chemin' => '/visites/synthese', 'liste' => 'boutiques',
            'groupe' => 'court', 'filtre' => '', 'champ' => 'ca.pct', 'agregat' => 'moyenne', 'type' => 'pourcentage', 'haut' => 10.0, 'bas' => -10.0, 'poids' => 2, 'unite' => '% vs objectif'],
        ['id' => 'signaux-alerte', 'indicateur' => 'Combien de signaux d\'alerte par magasin (visite due, jamais visité, note Google…) ?', 'source' => 'cockpit', 'chemin' => '/visites/synthese', 'liste' => 'boutiques',
            'groupe' => 'court', 'filtre' => '', 'champ' => 'motifs.#', 'agregat' => 'somme', 'type' => 'compte', 'haut' => 0.0, 'bas' => 3.0, 'poids' => 2, 'unite' => 'signaux'],
        ['id' => 'helpdesk', 'indicateur' => 'Combien de demandes des franchisés attendent au helpdesk ?', 'source' => 'cockpit', 'chemin' => '/helpdesk/a-traiter', 'liste' => '',
            'groupe' => '', 'filtre' => '', 'champ' => 'n', 'agregat' => 'somme', 'type' => 'compte', 'haut' => 0.0, 'bas' => 10.0, 'poids' => 1, 'unite' => 'demandes'],
    ],
    // l'acheteur : les commandes des franchisés (/centrale/commandes, statut PENDING) et le stock matière (/centrale/stock :
    // alerte = stock négatif ou sous le minimum ; les lignes en alerte viennent en tête de la liste)
    'acheteur' => [
        ['id' => 'commandes-attente', 'indicateur' => 'Combien de commandes des franchisés attendent, par magasin ?', 'source' => 'cockpit', 'chemin' => '/centrale/commandes', 'liste' => 'lignes',
            'groupe' => 'magasin', 'filtre' => '', 'champ' => '#statut=PENDING', 'agregat' => 'somme', 'type' => 'compte', 'haut' => 5.0, 'bas' => 40.0, 'poids' => 2, 'unite' => 'commandes'],
        ['id' => 'sous-minimum', 'indicateur' => 'Combien de références sous le stock minimum, par magasin ?', 'source' => 'cockpit', 'chemin' => '/centrale/stock', 'liste' => 'lignes',
            'groupe' => 'magasin', 'filtre' => '', 'champ' => '#alerte=true', 'agregat' => 'somme', 'type' => 'compte', 'haut' => 0.0, 'bas' => 40.0, 'poids' => 2, 'unite' => 'références'],
    ],
    // le responsable production : les invendus d'hier (en % du CA, magasins qui les déclarent) et la complétude des produits
    // (recette liée, allergènes : /produits/completude, la ligne de chaque jauge)
    'responsable-production' => [
        ['id' => 'invendus-hier', 'indicateur' => 'Les invendus d\'hier tiennent-ils, magasin par magasin ?', 'source' => 'cockpit', 'chemin' => '/exploitation/invendus?periode=jour&date={hier}', 'liste' => 'magasins',
            'groupe' => 'magasin', 'filtre' => 'declare=1', 'champ' => 'part', 'agregat' => 'moyenne', 'type' => 'pourcentage', 'haut' => 2.0, 'bas' => 6.0, 'poids' => 2, 'unite' => '% du CA'],
        ['id' => 'recettes-liees', 'indicateur' => 'Les produits vendus ont-ils leur recette ?', 'source' => 'cockpit', 'chemin' => '/produits/completude', 'liste' => 'jauges',
            'groupe' => 'cle', 'filtre' => 'cle=recette', 'champ' => 'pct', 'agregat' => 'moyenne', 'type' => 'pourcentage', 'haut' => 100.0, 'bas' => 90.0, 'poids' => 1, 'unite' => '% des ventes'],
        ['id' => 'allergenes', 'indicateur' => 'Les produits vendus ont-ils leurs allergènes ?', 'source' => 'cockpit', 'chemin' => '/produits/completude', 'liste' => 'jauges',
            'groupe' => 'cle', 'filtre' => 'cle=allergenes', 'champ' => 'pct', 'agregat' => 'moyenne', 'type' => 'pourcentage', 'haut' => 100.0, 'bas' => 80.0, 'poids' => 1, 'unite' => '% des ventes'],
    ],
    // le formateur : la carte de la Formation (/formation/carte, « manques » : compétences sans formation, sans procédure)
    'formateur' => [
        ['id' => 'competences-sans-formation', 'indicateur' => 'Combien de compétences n\'ont pas encore de formation ?', 'source' => 'cockpit', 'chemin' => '/formation/carte', 'liste' => '',
            'groupe' => '', 'filtre' => '', 'champ' => 'manques.sansFormation', 'agregat' => 'somme', 'type' => 'compte', 'haut' => 0.0, 'bas' => 40.0, 'poids' => 2, 'unite' => 'compétences'],
        ['id' => 'competences-sans-procedure', 'indicateur' => 'Combien de compétences n\'ont pas encore de procédure ?', 'source' => 'cockpit', 'chemin' => '/formation/carte', 'liste' => '',
            'groupe' => '', 'filtre' => '', 'champ' => 'manques.sansProcedure', 'agregat' => 'somme', 'type' => 'compte', 'haut' => 0.0, 'bas' => 80.0, 'poids' => 1, 'unite' => 'compétences'],
    ],
    // le contrôle qualité : les tâches et les photos sont ses contrôles oui / non de départ (TR_CONTROLES_GRAINE) ; ici, les réclamations
    'controle-qualite' => [
        ['id' => 'reclamations-ouvertes', 'indicateur' => 'Combien de réclamations aux fournisseurs encore ouvertes, par magasin ?', 'source' => 'cockpit', 'chemin' => '/fournisseurs/reclamations?mois=3', 'liste' => 'lignes',
            'groupe' => 'magasin', 'filtre' => 'ouverte=1', 'champ' => '#', 'agregat' => 'somme', 'type' => 'compte', 'haut' => 0.0, 'bas' => 4.0, 'poids' => 1, 'unite' => 'réclamations'],
        ['id' => 'reclamations-7j', 'indicateur' => 'Combien de réclamations aux fournisseurs ouvertes depuis plus de 7 jours ?', 'source' => 'cockpit', 'chemin' => '/fournisseurs/reclamations?mois=3', 'liste' => 'lignes',
            'groupe' => 'magasin', 'filtre' => 'ouverte=1&age>7', 'champ' => '#', 'agregat' => 'somme', 'type' => 'compte', 'haut' => 0.0, 'bas' => 2.0, 'poids' => 2, 'unite' => 'réclamations'],
    ],
];
/** Les routes du module Social qu'une question peut lire (le routeur du Social est dans le dépôt marketing). */
const TR_SOCIAL_BIBLIOTHEQUE = ['/state' => 'posts, publicités, campagnes, réglages', '/shops' => 'les boutiques', '/meta/calendriers' => 'les publications des Pages (?du=&au=)',
    '/commentaires' => 'les commentaires', '/messages' => 'les messages', '/google' => 'les avis Google', '/bilan' => 'le bilan (?periode=semaine|mois)', '/operations' => 'les opérations',
    '/suivi/abonnes' => 'les abonnés', '/instagram/abonnes' => 'les abonnés Instagram', '/pub/meilleurs' => 'les meilleures publicités', '/meta/campagnes' => 'les campagnes Meta'];

/** La bibliothèque d'API (29/11/2026, « chaque rapport doit être créé avec une bibliothèque d'API disponible ») : toutes les
 *  routes de LECTURE du cockpit, avec le commentaire qui les précède dans son routeur, que le cockpit sert à Trooper
 *  (GET /trooper/routes, par la connexion « cockpit ») ; sans les routes fermées à Troop (retirées aussi ici). Gardée une
 *  heure (réglage interne cockpit.routes) ; un échec garde l'ancienne liste et réessaie dans 5 minutes. Sans connexion au
 *  cockpit : []. chemin → aide. */
function tr_api_bibliotheque(): array {
    if (!tr_a_connexion('cockpit')) return [];
    $c = json_decode((string) tr_reglage('cockpit.routes', ''), true);
    $vieux = is_array($c['routes'] ?? null) ? $c['routes'] : [];
    if ((int) ($c['quand'] ?? 0) > time() - 3600) return $vieux;
    $b = [];
    try {
        [$code, $rep] = tr_service('cockpit', 'GET', '/trooper/routes', [], null, 30);
        $d = $code === 200 ? json_decode($rep, true) : null;
        if (is_array($d['routes'] ?? null)) $d = $d['routes'];
        foreach (is_array($d) ? $d : [] as $p => $com) {
            $p = (string) $p;
            if (preg_match('#^/[A-Za-z0-9_\-/.]+$#', $p) && !preg_match(TR_COCKPIT_INTERDITS, $p)) $b[$p] = mb_substr(is_string($com) ? trim($com) : '', 0, 160);
        }
        if (!$b) error_log("trooper : bibliothèque d'API du cockpit illisible (HTTP $code)");
    } catch (Throwable $e) { error_log("trooper : bibliothèque d'API du cockpit : " . tr_sans_secret($e->getMessage())); }
    ksort($b);
    tr_reglage_ecrire('cockpit.routes', json_encode(['quand' => $b ? time() : time() - 3300, 'routes' => $b ?: $vieux], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $b ?: $vieux;
}

/** Les lectures permises des API saisies, ajoutées à la bibliothèque (admin.php,
 *  api_bibliotheque.manuelles ; lot 4, Task 3) : [{connexion, nom, operation, chemin, aide}], dans l'ordre des API puis
 *  de leurs opérations. Leurs écritures n'y sont jamais. */
function tr_api_bibliotheque_manuelles(): array {
    $out = [];
    foreach (tr_api_connexions() as $c) foreach ($c['operations'] as $o)
        if ($o['methode'] === 'GET') $out[] = ['connexion' => $c['id'], 'nom' => $c['nom'], 'operation' => $o['id'], 'chemin' => $o['chemin'], 'aide' => $o['resume']];
    return $out;
}

/** Une route est-elle dans la bibliothèque ? (une bibliothèque illisible n'empêche rien) */
function tr_api_dans_bibliotheque(string $source, string $chemin): bool {
    $p = (string) preg_replace('/\?.*$/', '', $chemin);
    if ($source === 'social') return isset(TR_SOCIAL_BIBLIOTHEQUE[$p]);
    $b = tr_api_bibliotheque();
    return !$b || isset($b[$p]);
}

/** Une question « chiffre » telle qu'elle est rangée. Les formats d'avant se relisent : une jauge seule ; « sens bas » (la
 *  jauge du 29/11 : bas = le bon bout) → les points échangés ; un objectif seul → ± 10 % autour de lui. */
function tr_jauge_normale(array $j, int $i = 0): array {
    $j += ['id' => 'l' . ($i + 1), 'indicateur' => '', 'source' => 'objectif', 'chemin' => '', 'liste' => '', 'groupe' => '', 'filtre' => '', 'champ' => '',
        'agregat' => 'somme', 'type' => 'nombre', 'unite' => '', 'op' => '', 'b' => null, 'poids' => 1];
    if (!isset($j['haut'], $j['bas']) && isset($j['objectif'])) { $o = (float) $j['objectif']; $j['haut'] = round($o * 1.1, 4); $j['bas'] = round($o * 0.9, 4); }
    if (($j['sens'] ?? '') === 'bas') { [$j['haut'], $j['bas']] = [$j['bas'] ?? 0, $j['haut'] ?? 1]; }
    unset($j['sens'], $j['objectif']);
    $j['haut'] = (float) ($j['haut'] ?? 1); $j['bas'] = (float) ($j['bas'] ?? 0);
    if ($j['haut'] == $j['bas']) $j['haut'] = $j['bas'] + 1;
    $j['poids'] = max(0.0, min(100.0, round((float) $j['poids'], 2)));
    if ($j['op'] === '' || !is_array($j['b'])) { $j['op'] = ''; $j['b'] = null; }
    return $j;
}

/** Les questions d'origine des postes (TR_JAUGES_DEFAUT) : seulement avec la connexion au cockpit, qu'elles lisent. */
function tr_jauges_defaut(): array { return tr_a_connexion('cockpit') ? TR_JAUGES_DEFAUT : []; }

/** Les indicateurs de chaque poste : poste → liste (vide : pas d'indicateur, il juge sur sa fiche). */
function tr_jauges(): array {
    $defaut = tr_jauges_defaut();
    $r = json_decode((string) tr_reglage('humeurs.jauges', '{}'), true) ?: [];
    $out = [];
    foreach (array_keys(TR_ROLES) as $role) {
        $l = array_key_exists($role, $r) ? $r[$role] : ($defaut[$role] ?? []);
        if (is_array($l) && $l !== [] && !array_is_list($l)) $l = [$l];   // l'ancien format : une jauge seule
        $l = is_array($l) ? array_values(array_filter($l, 'is_array')) : [];
        // les questions d'origine (la liste grandit : « remplis les tableaux de tous les postes ») rejoignent un tableau déjà réglé,
        // sauf celles que le PDG a retirées (`humeurs.jauges.retirees`)
        if (array_key_exists($role, $r)) {
            $ids = array_column($l, 'id'); $ret = tr_jauges_retirees()[$role] ?? [];
            foreach ($defaut[$role] ?? [] as $d) if (!in_array($d['id'], $ids, true) && !in_array($d['id'], $ret, true)) $l[] = $d;
        }
        $l = array_map('tr_jauge_reparee', $l);
        $out[$role] = array_map('tr_jauge_normale', $l, array_keys($l));
    }
    return $out;
}

/** Les questions d'origine rangées avec une lecture qui s'est révélée fausse : leur demande est remplacée (le poids et la
 *  question restent ; les points aussi, sauf s'ils sont encore ceux d'origine). 29/11/2026 : le food cost lisait le coût
 *  matière du P&L quotidien du panel, toujours à 0. */
const TR_JAUGES_REPAREES = [
    'food-cost' => ['ancien' => ['chemin' => '/analyse/pnl/mois?tous=1&du={mois}&au={mois}', 'champ' => 'cumul.matierePct'], 'points' => [30.0, 38.0]],
    'labour' => ['ancien' => ['chemin' => '/analyse/pnl/mois?tous=1&du={mois}&au={mois}', 'champ' => 'cumul.labourPct'], 'points' => [25.0, 35.0]],
];
function tr_jauge_reparee(array $j): array {
    $r = TR_JAUGES_REPAREES[$j['id'] ?? ''] ?? null;
    if (!$r || ($j['chemin'] ?? '') !== $r['ancien']['chemin'] || ($j['champ'] ?? '') !== $r['ancien']['champ']) return $j;
    $d = null; foreach (tr_jauges_defaut() as $l) foreach ($l as $x) if ($x['id'] === $j['id']) $d = $x;
    if (!$d) return $j;
    foreach (['source', 'chemin', 'liste', 'groupe', 'filtre', 'champ', 'agregat'] as $k) $j[$k] = $d[$k];
    if ((float) ($j['haut'] ?? 0) === $r['points'][0] && (float) ($j['bas'] ?? 0) === $r['points'][1]) { $j['haut'] = $d['haut']; $j['bas'] = $d['bas']; }
    return $j;
}

function tr_jauges_de(string $role): array { return tr_jauges()[$role] ?? []; }
function tr_jauges_retirees(): array { return json_decode((string) tr_reglage('humeurs.jauges.retirees', '{}'), true) ?: []; }

/** L'échelle d'un poste : H1 → H5, chacune de … à … % de l'objectif (null : sans borne) et son ton. */
function tr_echelle(string $role): array {
    $r = json_decode((string) tr_reglage('humeurs.echelle', '{}'), true) ?: [];
    $e = TR_ECHELLE_DEFAUT;
    foreach ($r[$role] ?? [] as $n => $x) if (isset($e[(int) $n]) && is_array($x)) $e[(int) $n] = ['de' => is_numeric($x['de'] ?? null) ? (float) $x['de'] : null,
        'a' => is_numeric($x['a'] ?? null) ? (float) $x['a'] : null, 'ton' => (string) ($x['ton'] ?? $e[(int) $n]['ton'])];
    return $e;
}

/** Règle l'échelle d'un poste. Chaque humeur : de < à ; H1 sans haut et H5 sans bas possibles. */
function tr_echelle_ecrire(string $role, array $in): void {
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException(tr_t('poste inconnu'));
    $e = [];
    foreach ([1, 2, 3, 4, 5] as $n) {
        $x = is_array($in[$n] ?? null) ? $in[$n] : (is_array($in[(string) $n] ?? null) ? $in[(string) $n] : []);
        $num = static fn($v) => $v === null || $v === '' ? null : (is_numeric(str_replace(',', '.', (string) $v)) ? (float) str_replace(',', '.', (string) $v) : false);
        $de = $num($x['de'] ?? null); $a = $num($x['a'] ?? null);
        if ($de === false || $a === false) throw new InvalidArgumentException(tr_t('H%d : de et à sont des nombres (en %% de l\'objectif), ou vides', $n));
        if ($de !== null && $a !== null && $de >= $a) throw new InvalidArgumentException(tr_t('H%d : « de » doit être plus petit que « à »', $n));
        $ton = trim((string) ($x['ton'] ?? ''));
        if (mb_strlen($ton) > 300) throw new InvalidArgumentException(tr_t('H%d : le ton, 300 caractères au plus', $n));
        $e[$n] = ['de' => $de, 'a' => $a, 'ton' => $ton !== '' ? $ton : TR_ECHELLE_DEFAUT[$n]['ton']];
    }
    // 100 % (le normal) devrait tomber en H3 : le back office le signale, sans l'empêcher (c'est le choix du PDG)
    $r = json_decode((string) tr_reglage('humeurs.echelle', '{}'), true) ?: [];
    $r[$role] = $e;
    tr_reglage_ecrire('humeurs.echelle', json_encode($r, JSON_UNESCAPED_UNICODE));
    tr_reglage_ecrire("humeurs.mesure.$role", '');
}

/** L'humeur d'un score selon une échelle : la ligne où il tombe (bornes : de ≤ score < à) ; dans un trou, la plus proche. */
function tr_echelle_humeur_de(array $e, float $s): int {
    foreach ([1, 2, 3, 4, 5] as $n) if (($e[$n]['de'] === null || $s >= $e[$n]['de']) && ($e[$n]['a'] === null || $s < $e[$n]['a'])) return $n;
    $mieux = 3; $d = INF;
    foreach ([1, 2, 3, 4, 5] as $n) foreach (['de', 'a'] as $k) if ($e[$n][$k] !== null && abs($s - $e[$n][$k]) < $d) { $d = abs($s - $e[$n][$k]); $mieux = $n; }
    return $mieux;
}
function tr_echelle_humeur(string $role, float $s): int { return tr_echelle_humeur_de(tr_echelle($role), $s); }

/** La pondération d'un contrôle oui / non (réglage `humeurs.ctrl`, numéro → poids, point haut et point bas en % des magasins
 *  qui répondent oui ; 100 % et 80 % par défaut). */
function tr_ctrl_ponderation(int $id): array {
    $r = json_decode((string) tr_reglage('humeurs.ctrl', '{}'), true) ?: [];
    $x = $r[(string) $id] ?? [];
    $h = is_numeric($x['haut'] ?? null) ? (float) $x['haut'] : 100.0; $b = is_numeric($x['bas'] ?? null) ? (float) $x['bas'] : 80.0;
    return ['poids' => max(0.0, min(100.0, round((float) ($x['poids'] ?? 1), 2))), 'haut' => $h, 'bas' => $h == $b ? $h - 20 : $b];
}
function tr_ctrl_ponderation_ecrire(int $id, $poids, $haut, $bas): void {
    if (!is_numeric($poids) || (float) $poids < 0 || (float) $poids > 100) throw new InvalidArgumentException(tr_t('poids : sa part du score, de 0 à 100 %'));
    foreach (['haut' => $haut, 'bas' => $bas] as $n => $v) if (!is_numeric($v) || (float) $v < 0 || (float) $v > 100)
        throw new InvalidArgumentException($n === 'haut' ? tr_t('point haut : la part des magasins qui répondent oui, de 0 à 100 %') : tr_t('point bas : la part des magasins qui répondent oui, de 0 à 100 %'));
    if ((float) $haut == (float) $bas) throw new InvalidArgumentException(tr_t('le point haut et le point bas doivent être différents'));
    // un contrôle du client courant seulement : celui d'un autre client est inconnu, comme un numéro qui n'existe pas
    $role = (string) tr_val('SELECT poste FROM ai_tro_controles WHERE id = ? AND client_id = ?', [$id, tr_client()]);
    if ($role === '') throw new InvalidArgumentException(tr_t('contrôle inconnu'));
    $r = json_decode((string) tr_reglage('humeurs.ctrl', '{}'), true) ?: [];
    $r[(string) $id] = ['poids' => round((float) $poids, 2), 'haut' => (float) $haut, 'bas' => (float) $bas];
    tr_reglage_ecrire('humeurs.ctrl', json_encode($r));
    tr_reglage_ecrire("humeurs.mesure.$role", '');
}

/** Les indicateurs d'un poste, rangés (et la mesure oubliée). */
function tr_jauges_ranger(string $role, array $liste): void {
    $r = json_decode((string) tr_reglage('humeurs.jauges', '{}'), true) ?: [];
    $r[$role] = array_values($liste);
    tr_reglage_ecrire('humeurs.jauges', json_encode($r, JSON_UNESCAPED_UNICODE));
    tr_reglage_ecrire("humeurs.mesure.$role", '');
}

/** Valide une demande (la partie A ou B) : source, route, liste, champ du magasin, filtre, chiffre. */
function tr_jauge_partie(array $in): array {
    $src = (string) ($in['source'] ?? 'objectif');
    if (!isset(TR_JAUGE_SOURCES[$src])) throw new InvalidArgumentException(tr_t('source : objectif, cockpit ou social'));
    $c = ['source' => $src, 'chemin' => '', 'champ' => '', 'liste' => '', 'groupe' => '', 'filtre' => '', 'agregat' => 'somme'];
    $agr = (string) ($in['agregat'] ?? 'somme');
    if (!isset(TR_JAUGE_AGREGATS[$agr])) throw new InvalidArgumentException(tr_t('réseau : somme ou moyenne des magasins'));
    $c['agregat'] = $agr;
    if ($src === 'objectif') return $c;
    foreach (['chemin', 'champ', 'liste', 'groupe', 'filtre'] as $k) $c[$k] = trim((string) ($in[$k] ?? ''));
    if (str_contains($c['chemin'], '{shop}')) throw new InvalidArgumentException(tr_t('une question « chiffre » lit le réseau : pas de {shop} (une liste de magasins, chacun jugé)'));
    tr_jauge_valider_route($c);
    if (!tr_api_dans_bibliotheque($src, $c['chemin'])) throw new InvalidArgumentException(tr_t('route hors de la bibliothèque d\'API : choisis-la dans la bibliothèque'));
    return $c;
}

/** Les points haut et bas d'une question : deux nombres différents (Sam : « le Trooper doit toujours me demander quel est le
 *  point haut et bas »). */
function tr_points(array $in, bool $essai = false): array {
    $n = static fn($k) => is_numeric(str_replace(',', '.', (string) ($in[$k] ?? ''))) ? (float) str_replace(',', '.', (string) $in[$k]) : null;
    $h = $n('haut'); $b = $n('bas');
    if ($essai) return [$h ?? 1.0, $b ?? ($h !== null ? $h - 1 : 0.0)];
    if ($h === null || $b === null) throw new InvalidArgumentException(tr_t('le point haut (très content, H1) et le point bas (pas content du tout, H5) : deux nombres ; demande-les au PDG'));
    if ($h == $b) throw new InvalidArgumentException(tr_t('le point haut et le point bas doivent être différents'));
    return [$h, $b];
}

/** Une question « chiffre » validée (sans l'écrire). $essai : nom et points pas encore exigés (l'assistant teste avant). */
function tr_jauge_preparer(array $in, bool $essai = false): array {
    $ind = trim((string) ($in['indicateur'] ?? ''));
    if (!$essai && ($ind === '' || mb_strlen($ind) > 160)) throw new InvalidArgumentException(tr_t('la question : 160 caractères au plus'));
    [$haut, $bas] = tr_points($in, $essai);
    $poids = $in['poids'] ?? 1;
    if (!is_numeric($poids) || (float) $poids < 0 || (float) $poids > 100) throw new InvalidArgumentException(tr_t('poids : sa part du score, de 0 à 100 %'));
    $type = (string) ($in['type'] ?? 'nombre');
    if (!isset(TR_JAUGE_TYPES[$type])) throw new InvalidArgumentException(tr_t('type de réponse : %s', implode(', ', array_keys(TR_JAUGE_TYPES))));
    $op = (string) ($in['op'] ?? '');
    if (!isset(TR_JAUGE_OPS[$op])) throw new InvalidArgumentException(tr_t('opération : aucune, +, −, ×, ÷ ou ÷ en %'));
    $j = ['indicateur' => $ind !== '' ? mb_substr($ind, 0, 160) : 'Essai', 'type' => $type, 'haut' => $haut, 'bas' => $bas,
        'poids' => round((float) $poids, 2), 'unite' => mb_substr(trim((string) ($in['unite'] ?? '')), 0, 20)] + tr_jauge_partie($in) + ['op' => $op, 'b' => null];
    if ($op !== '') {
        if (!is_array($in['b'] ?? null)) throw new InvalidArgumentException(tr_t('la seconde demande (B) manque'));
        $j['b'] = tr_jauge_partie($in['b']);
    }
    return $j;
}

/** Ajoute ou change un indicateur ($in['id'] vide : un nouveau). Rend son id. Mêmes routes permises que les contrôles. */
function tr_jauge_ecrire(string $role, array $in): string {
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException(tr_t('poste inconnu'));
    $j = tr_jauge_preparer($in);
    $liste = tr_jauges_de($role);
    $id = trim((string) ($in['id'] ?? ''));
    if ($id !== '') {
        $i = array_search($id, array_column($liste, 'id'), true);
        if ($i === false) throw new InvalidArgumentException(tr_t('indicateur inconnu'));
        $liste[$i] = ['id' => $id] + $j;
    } else {
        if (count($liste) >= 12) throw new InvalidArgumentException(tr_t('12 indicateurs au plus par poste'));
        $id = trim(substr((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) (iconv('UTF-8', 'ASCII//TRANSLIT', $j['indicateur']) ?: 'l'))), 0, 24), '-') . '-' . bin2hex(random_bytes(2));
        $liste[] = ['id' => $id] + $j;
    }
    tr_jauges_ranger($role, $liste);
    return $id;
}

function tr_jauge_supprimer(string $role, string $id): void {
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException(tr_t('poste inconnu'));
    if (in_array($id, array_column(tr_jauges_defaut()[$role] ?? [], 'id'), true)) {   // une question d'origine retirée ne revient pas
        $r = tr_jauges_retirees(); $r[$role] = array_values(array_unique([...($r[$role] ?? []), $id]));
        tr_reglage_ecrire('humeurs.jauges.retirees', json_encode($r));
    }
    tr_jauges_ranger($role, array_values(array_filter(tr_jauges_de($role), static fn($j) => $j['id'] !== $id)));
}

/** Revenir aux indicateurs d'origine du poste (ou à aucun). */
function tr_jauges_origine(string $role): void {
    $r = json_decode((string) tr_reglage('humeurs.jauges', '{}'), true) ?: [];
    unset($r[$role]);
    tr_reglage_ecrire('humeurs.jauges', json_encode($r, JSON_UNESCAPED_UNICODE));
    $ret = tr_jauges_retirees(); unset($ret[$role]); tr_reglage_ecrire('humeurs.jauges.retirees', json_encode((object) $ret));
    tr_reglage_ecrire("humeurs.mesure.$role", '');
}

/** La validation des routes des contrôles automatiques, sans rien écrire. */
function tr_jauge_valider_route(array $c): void {
    if (!preg_match('#^/[A-Za-z0-9_\-/{}.]*(\?[A-Za-z0-9_\-=&{}.,:%]*)?$#', $c['chemin'])) throw new InvalidArgumentException(tr_t('route : un chemin qui commence par « / » (ex. /controles/qualite?m={mois_hier})'));
    if ($c['source'] === 'cockpit') tr_chemin_cockpit((string) preg_replace('/\?.*$/', '', $c['chemin']));
    if (!preg_match('/^[A-Za-z0-9_.#\-]{0,120}(=[^&]{0,60})?$/u', $c['champ'])) throw new InvalidArgumentException(tr_t('le chiffre : un chemin comme total.tickets ; avec une liste : un champ, # (combien de lignes) ou #etat=a_noter'));
    if (!preg_match('/^[A-Za-z0-9_.\-]{0,120}$/', $c['liste']) || !preg_match('/^[A-Za-z0-9_\-]{0,60}$/', $c['groupe']) || !preg_match(TR_CTRL_FILTRE_RE, $c['filtre']))
        throw new InvalidArgumentException(tr_t('liste : un chemin (ex. lignes) ; champ du magasin : ex. shop ; filtre : champ=valeur&… (ex. date={hier}, ouverte=1&age>7)'));
    if ($c['liste'] !== '' && $c['groupe'] === '') throw new InvalidArgumentException(tr_t('une liste a besoin du champ du magasin (celui qui le nomme, ex. magasin ou shop)'));
}

/** Une borne de l'échelle en mots (de ≤ score < à) : « ≥ 115 », « 95 – 105 », « < 85 ». */
function tr_jauge_borne(?float $de, ?float $a, string $sens = 'haut'): string {
    $f = static fn(float $x) => rtrim(rtrim(number_format($x, 2, ',', ''), '0'), ',');
    if ($de === null && $a === null) return 'tout';
    if ($de === null) return '< ' . $f($a);
    if ($a === null) return '≥ ' . $f($de);
    return $f($de) . ' – ' . $f($a);
}

/** Une réponse en % de l'objectif, en ligne droite entre les points : le milieu (le normal) = 100 %, le point haut = 115 %,
 *  le point bas = 85 % ; borné de 0 à 150 %. Le sens se lit dans les points (haut < bas : moins, c'est mieux). */
function tr_jauge_pct(float $v, array $j): float {
    $h = (float) $j['haut']; $b = (float) $j['bas'];
    if ($h == $b) return 100.0;
    $p = 100 + TR_JAUGE_PENTE * ($v - ($h + $b) / 2) / ($h - $b);
    return round(max(0.0, min(TR_JAUGE_PLAFOND, $p)), 1);
}

/** Les réponses qui bornent chaque humeur de l'échelle du poste : n → [de, à] (dans l'unité de la question, croissant). */
function tr_jauge_valeurs(array $j, array $e): array {
    $h = (float) $j['haut']; $b = (float) $j['bas']; $out = [];
    $v = static fn(?float $p) => $p === null ? null : round(($h + $b) / 2 + ($p - 100) / TR_JAUGE_PENTE * ($h - $b), 2);
    foreach ($e as $n => $x) { $a = $v($x['de']); $z = $v($x['a']); $out[$n] = $h > $b ? [$a, $z] : [$z, $a]; }
    return $out;
}

/** Lit une demande : ['valeur' => réseau|null, 'magasins' => [nom => chiffre], 'erreur', 'reponse' => la réponse décodée]. */
function tr_jauge_lire_partie(array $c): array {
    $r = ['valeur' => null, 'magasins' => [], 'erreur' => '', 'reponse' => null, 'code' => null];
    try {
        if ($c['source'] === 'objectif') {
            // jugé sur la PROJECTION de fin de journée (03/12/2026, Sam : « oui, juge sur la projection de fin de journée » — à
            // 8 h, le réalisé face à l'objectif de toute la journée mettait l'assistant en H5 tous les matins)
            $p = tr_projection_jour();
            if ($p === null) $r['erreur'] = 'pas encore de projection de fin de journée (aucune vente aujourd\'hui, pas d\'objectif, ou pas de connexion au cockpit)';
            else { $r['valeur'] = (float) $p['pct']; $r['magasins'] = $p['magasins']; }
            return $r;
        }
        // sans sa connexion (le cockpit, le module Social) : l'erreur se montre, aucun appel, rien au journal (tr_ctrl_sans_connexion)
        if (($sans = tr_ctrl_sans_connexion($c)) !== null) { $r['erreur'] = $sans; return $r; }
        [$code, $b] = tr_ctrl_appeler($c, null);
        $r['code'] = $code; $r['reponse'] = $b;
        if ($code !== 200) { $r['erreur'] = tr_ctrl_erreur_http($c, $code); return $r; }
        if ($c['liste'] !== '') {
            if (!is_array(tr_ctrl_lire($b, $c['liste']))) { $r['erreur'] = 'pas de liste « ' . $c['liste'] . ' » dans la réponse'; return $r; }
            $vus = [];
            foreach (tr_ctrl_liste($b, $c) as $l) {
                $v = is_bool($l['valeur']) ? ($l['valeur'] ? 1 : 0) : $l['valeur'];
                if (is_numeric($v)) $r['magasins'][(string) $l['magasin']] = (float) $v;
                if ($l['shop'] !== null) $vus[] = (int) $l['shop'];
            }
            // un compte (#…) : un magasin ouvert absent de la liste filtrée en a zéro — reconnu par son nom ou par son numéro
            // (une liste qui nomme les magasins en court, « Ville », mais porte leur numéro : pas de doublon « Marque - Ville »)
            if (str_starts_with($c['champ'], '#')) foreach (tr_ctrl_magasins() as $s) if (!isset($r['magasins'][$s['nom']]) && !in_array((int) $s['id'], $vus, true)) $r['magasins'][$s['nom']] = 0.0;
            ksort($r['magasins'], SORT_NATURAL | SORT_FLAG_CASE);
            $v = array_values($r['magasins']);
            if (!$v) { $r['erreur'] = 'aucun magasin lisible : pas de chiffre « ' . $c['champ'] . ' » dans la liste « ' . $c['liste'] . ' »'; return $r; }
            $r['valeur'] = $v ? ($c['agregat'] === 'moyenne' ? array_sum($v) / count($v) : array_sum($v)) : 0.0;
            return $r;
        }
        $v = tr_ctrl_lire($b, $c['champ']);
        if (is_bool($v)) $v = $v ? 1 : 0;
        if (is_numeric($v)) $r['valeur'] = (float) $v; else $r['erreur'] = 'le champ « ' . $c['champ'] . ' » n\'est pas un nombre dans la réponse';
    } catch (Throwable $e) { $r['erreur'] = tr_message_personne($e, 'jauge');   // une panne (« injoignable », la base) : jamais son texte
    }
    return $r;
}

/** A op B ; null si B vaut 0 pour une division. */
function tr_jauge_operer(?float $a, ?float $b, string $op): ?float {
    if ($a === null || $b === null) return null;
    return match ($op) { '+' => $a + $b, '-' => $a - $b, '*' => $a * $b, '/' => $b == 0.0 ? null : $a / $b, '%' => $b == 0.0 ? null : $a / $b * 100, default => $a };
}

/** Mesure une question « chiffre » : ['id', 'valeur', 'pct', 'erreur', 'magasins' => [[magasin, valeur, pct]]] (+ 'parties' pour l'essai). */
function tr_jauge_mesurer_un(array $j, bool $garderReponses = false): array {
    $m = ['id' => $j['id'] ?? '', 'valeur' => null, 'pct' => null, 'erreur' => '', 'magasins' => []];
    $a = tr_jauge_lire_partie($j);
    $b = $j['op'] !== '' && is_array($j['b']) ? tr_jauge_lire_partie($j['b']) : null;
    if ($garderReponses) $m['parties'] = ['a' => $a, 'b' => $b];
    if ($a['erreur'] !== '' || ($b && $b['erreur'] !== '')) { $m['erreur'] = trim(($a['erreur'] !== '' ? 'A : ' . $a['erreur'] : '') . ($b && $b['erreur'] !== '' ? ' B : ' . $b['erreur'] : '')); return $m; }
    $mags = $a['magasins'];
    if ($b) {
        $mb = $b['magasins'];
        if ($mags && $mb) $mags = array_filter(array_map(static fn($nom) => tr_jauge_operer($mags[$nom], $mb[$nom] ?? null, $j['op']), array_combine(array_keys($mags), array_keys($mags))), static fn($v) => $v !== null);
        elseif ($mags) $mags = array_filter(array_map(static fn($v) => tr_jauge_operer($v, $b['valeur'], $j['op']), $mags), static fn($v) => $v !== null);
        elseif ($mb) $mags = array_filter(array_map(static fn($v) => tr_jauge_operer($a['valeur'], $v, $j['op']), $mb), static fn($v) => $v !== null);
        $m['valeur'] = tr_jauge_operer($a['valeur'], $b['valeur'], $j['op']);
        if ($m['valeur'] === null && !$mags) { $m['erreur'] = 'division par zéro'; return $m; }
    } else $m['valeur'] = $a['valeur'];
    foreach ($mags as $nom => $v) $m['magasins'][] = ['magasin' => (string) $nom, 'valeur' => round((float) $v, 2), 'pct' => tr_jauge_pct((float) $v, $j)];
    if ($m['valeur'] !== null) $m['valeur'] = round($m['valeur'], 2);
    // le % du réseau : la moyenne des magasins (une liste), sinon celui du chiffre du réseau
    // (l'objectif du jour : celui du réseau, pondéré par les objectifs des magasins ; ses magasins servent au « plus en retard »)
    $m['pct'] = $m['magasins'] && ($j['source'] ?? '') !== 'objectif' ? round(array_sum(array_column($m['magasins'], 'pct')) / count($m['magasins']), 1) : ($m['valeur'] !== null ? tr_jauge_pct($m['valeur'], $j) : null);
    return $m;
}

/** La forme d'une réponse, pour l'assistant : ses listes (chemin, combien, les champs d'une ligne et un exemple) et ses
 *  nombres (chemin, valeur). On clique dessus pour choisir la liste, le champ du magasin, le chiffre. */
function tr_jauge_structure($d, string $chemin = '', int $prof = 0, array &$out = []): array {
    if (count($out) >= 60 || $prof > 4) return $out;
    if (is_array($d) && array_is_list($d)) {
        if ($d && is_array($d[0]) && !array_is_list($d[0])) {
            $cles = [];
            foreach (array_slice($d[0], 0, 30, true) as $k => $v) $cles[(string) $k] = is_scalar($v) || $v === null ? (is_bool($v) ? ($v ? 'true' : 'false') : mb_substr((string) $v, 0, 40)) : (is_array($v) ? (array_is_list($v) ? '[…]' : '{…}') : '');
            $out[] = ['chemin' => $chemin, 'genre' => 'liste', 'n' => count($d), 'cles' => $cles];
            if ($chemin !== '') foreach ($d[0] as $k => $v) if (is_array($v)) tr_jauge_structure($v, "$chemin.premier.$k", $prof + 1, $out);
        } elseif ($chemin !== '') $out[] = ['chemin' => "$chemin.#", 'genre' => 'nombre', 'exemple' => count($d)];
        return $out;
    }
    if (is_array($d)) foreach ($d as $k => $v) {
        $c = $chemin === '' ? (string) $k : "$chemin.$k";
        if (is_array($v)) tr_jauge_structure($v, $c, $prof + 1, $out);
        elseif (is_numeric($v) || is_bool($v)) $out[] = ['chemin' => $c, 'genre' => 'nombre', 'exemple' => is_bool($v) ? ($v ? 1 : 0) : $v];
        if (count($out) >= 60) break;
    }
    return $out;
}

/** L'essai de l'assistant (rien n'est enregistré) : la mesure de l'indicateur en cours, et la forme des réponses A et B. */
function tr_jauge_essai(array $in): array {
    $j = tr_jauge_preparer($in, true) + ['id' => 'essai'];
    $m = tr_jauge_mesurer_un($j, true);
    // une question oui / non : la règle du oui, magasin par magasin
    if (($in['sorte'] ?? '') === 'ouinon' && isset(TR_CTRL_OPERATEURS[(string) ($in['operateur'] ?? '')])) {
        foreach ($m['magasins'] as &$g) $g['oui'] = tr_ctrl_juger($g['valeur'], (string) $in['operateur'], (string) ($in['valeur'] ?? ''));
        unset($g);
        if (!$m['magasins'] && $m['valeur'] !== null) $m['oui'] = tr_ctrl_juger($m['valeur'], (string) $in['operateur'], (string) ($in['valeur'] ?? ''));
    }
    $p = $m['parties']; unset($m['parties']);
    $forme = static fn(?array $x) => $x === null ? null : ['code' => $x['code'], 'erreur' => $x['erreur'], 'valeur' => $x['valeur'] !== null ? round($x['valeur'], 2) : null,
        'magasins' => count($x['magasins']), 'structure' => is_array($x['reponse']) ? tr_jauge_structure($x['reponse']) : []];
    return ['mesure' => $m, 'a' => $forme($p['a']), 'b' => $forme($p['b'])];
}

/** Une question oui / non mesurée : la part des magasins qui répondent oui, en % de l'objectif entre ses points. */
function tr_ctrl_mesurer(array $c): array {
    $pd = tr_ctrl_ponderation((int) $c['id']);
    $m = ['id' => (int) $c['id'], 'valeur' => null, 'pct' => null, 'erreur' => '', 'magasins' => [], 'oui' => 0, 'non' => 0, 'nsp' => 0];
    // l'erreur d'une jauge se montre : une panne (la base, un bogue) jamais son texte, entier au journal (tr_message_personne)
    try { $lignes = tr_controle_verifier($c, false); } catch (Throwable $e) { $m['erreur'] = tr_message_personne($e, "jauge, contrôle #{$c['id']}"); return $m; }
    foreach ($lignes as $l) {
        if ($l['oui'] === null) { $m['nsp']++; if (($l['erreur'] ?? '') !== '' && $l['erreur'] !== null) $m['erreur'] = (string) $l['erreur']; continue; }
        $m[$l['oui'] ? 'oui' : 'non']++;
        if ($l['magasin'] !== 'Réseau') $m['magasins'][] = ['magasin' => (string) $l['magasin'], 'valeur' => $l['oui'] ? 1 : 0, 'pct' => tr_jauge_pct($l['oui'] ? 100.0 : 0.0, $pd)];
    }
    $n = $m['oui'] + $m['non'];
    if ($n) { $m['valeur'] = round($m['oui'] / $n * 100, 1); $m['pct'] = tr_jauge_pct($m['valeur'], $pd); $m['erreur'] = ''; }
    elseif ($m['erreur'] === '') $m['erreur'] = 'aucune réponse lisible';
    return $m;
}

/** Les questions pondérées d'un poste : ses chiffres et ses contrôles oui / non actifs. [[sorte, cle, poids, …]] */
function tr_questions_ponderees(string $role): array {
    $q = [];
    foreach (tr_jauges_de($role) as $j) $q[] = ['sorte' => 'chiffre', 'cle' => 'j:' . $j['id'], 'poids' => $j['poids'], 'item' => $j];
    foreach (tr_controles($role, true) as $c) $q[] = ['sorte' => 'ouinon', 'cle' => 'c:' . $c['id'], 'poids' => tr_ctrl_ponderation((int) $c['id'])['poids'], 'item' => $c];
    return $q;
}

/** Mesure le poste : chaque question (son % de l'objectif), le SCORE (moyenne pondérée), l'humeur et le ton de l'échelle, et
 *  magasin par magasin. null : aucune question pondérée. Gardée 10 minutes. */
function tr_jauge_mesurer(string $role, bool $frais = false): ?array {
    $qs = tr_questions_ponderees($role);
    if (!$qs) return null;
    $c = json_decode((string) tr_reglage("humeurs.mesure.$role", ''), true);
    if (!$frais && is_array($c) && (int) ($c['t'] ?? 0) > time() - TR_JAUGE_CACHE && isset($c['questions'])) return $c;
    $res = []; $som = 0.0; $poids = 0; $mags = [];
    foreach ($qs as $q) {
        $m = $q['sorte'] === 'chiffre' ? tr_jauge_mesurer_un($q['item']) : tr_ctrl_mesurer($q['item']);
        $m['cle'] = $q['cle']; $m['sorte'] = $q['sorte']; $m['poids'] = $q['poids'];
        if ($m['pct'] !== null && $q['poids'] > 0) { $som += $m['pct'] * $q['poids']; $poids += $q['poids']; }
        foreach ($m['magasins'] as $g) if ($q['poids'] > 0) { $mags[$g['magasin']]['s'] = ($mags[$g['magasin']]['s'] ?? 0) + $g['pct'] * $q['poids']; $mags[$g['magasin']]['p'] = ($mags[$g['magasin']]['p'] ?? 0) + $q['poids']; }
        $res[] = $m;
    }
    $e = tr_echelle($role);
    $score = $poids ? round($som / $poids, 1) : null;
    $parMag = [];
    foreach ($mags as $nom => $x) { $s = round($x['s'] / $x['p'], 1); $parMag[] = ['magasin' => (string) $nom, 'score' => $s, 'humeur' => tr_echelle_humeur_de($e, $s)]; }
    usort($parMag, static fn($a, $b) => $a['score'] <=> $b['score']);
    $h = $score !== null ? tr_echelle_humeur_de($e, $score) : null;
    // v 2 : l'objectif du jour en projection de fin de journée (03/12/2026) ; une mesure sans v le lisait en réalisé
    $out = ['questions' => $res, 'score' => $score, 'humeur' => $h, 'ton' => $h ? $e[$h]['ton'] : '', 'magasins' => $parMag, 'le' => tr_maintenant(), 't' => time(), 'v' => 2];
    tr_reglage_ecrire("humeurs.mesure.$role", json_encode($out, JSON_UNESCAPED_UNICODE));
    return $out;
}

/** L'humeur que ses questions imposent au poste, ou null (aucune question, aucune réponse). */
function tr_jauge_bilan(string $role, bool $frais = false): ?int {
    if (!isset(TR_ROLES[$role])) return null;
    return tr_jauge_mesurer($role, $frais)['humeur'] ?? null;
}

/** Une demande en mots (pour le prompt). */
function tr_jauge_demande_texte(array $c): string {
    if ($c['source'] === 'objectif') return 'objectif du jour (projection de fin de journée ÷ objectif)';
    return 'GET ' . ($c['source'] === 'social' ? '/social' : '') . $c['chemin'] . ($c['liste'] !== '' ? " (liste {$c['liste']}" . ($c['filtre'] !== '' ? ", {$c['filtre']}" : '') . ", {$c['champ']})" : " → {$c['champ']}");
}

/** Pour le prompt du poste : ses questions en tableau (réponse, % de l'objectif, poids), le score, l'humeur et son TON, et
 *  magasin par magasin. '' sans question pondérée. */
function tr_jauge_texte(string $role, bool $frais = false): string {
    $m = tr_jauge_mesurer($role, $frais);
    if ($m === null) return '';
    $nb = static fn($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
    $js = array_column(tr_jauges_de($role), null, 'id'); $cs = array_column(tr_controles($role, true), null, 'id');
    $l = "## Tes questions pondérées (point haut = H1, point bas = H5, le normal = leur milieu = 100 % = H3)\n| Question | Demande | Point haut | Point bas | Réponse | % de l'objectif | Poids |\n|---|---|---|---|---|---|---|\n";
    foreach ($m['questions'] as $x) {
        if ($x['sorte'] === 'chiffre') { $j = $js[substr($x['cle'], 2)] ?? null; if (!$j) continue; $u = $j['unite'] !== '' ? ' ' . $j['unite'] : '';
            $q = $j['indicateur']; $dem = tr_jauge_demande_texte($j) . ($j['op'] !== '' ? ' ' . TR_JAUGE_OP_SIGNES[$j['op']] . ' ' . tr_jauge_demande_texte($j['b']) : '');
            $obj = $nb($j['haut']) . $u . ' | ' . $nb($j['bas']) . $u; $rep = $x['erreur'] !== '' ? '❓ ' . $x['erreur'] : $nb($x['valeur']) . $u; }
        else { $c = $cs[(int) substr($x['cle'], 2)] ?? null; if (!$c) continue; $pd = tr_ctrl_ponderation((int) $c['id']);
            $q = $c['question'] . ' (oui / non)'; $dem = 'GET ' . ($c['source'] === 'social' ? '/social' : '') . $c['chemin'] . " → {$c['champ']} {$c['operateur']} {$c['valeur']}";
            $obj = $nb($pd['haut']) . ' % des magasins oui | ' . $nb($pd['bas']) . ' %'; $rep = $x['erreur'] !== '' ? '❓ ' . $x['erreur'] : "{$x['oui']} oui, {$x['non']} non"; }
        $l .= '| ' . str_replace('|', '/', $q) . ' | ' . str_replace('|', '/', $dem) . " | $obj | $rep | " . ($x['pct'] === null ? '—' : $nb($x['pct']) . ' %') . " | {$x['poids']} |\n";
    }
    if ($m['magasins']) {
        $l .= "\nMagasin par magasin (score pondéré) :\n| Magasin | Score | Humeur |\n|---|---|---|\n";
        foreach ($m['magasins'] as $g) $l .= "| {$g['magasin']} | {$nb($g['score'])} % | H{$g['humeur']} |\n";
    }
    $e = tr_echelle($role); $noms = tr_humeurs()['bilans'];
    $l .= "\nTon échelle : " . implode(' ; ', array_map(static fn($n) => "H$n " . tr_jauge_borne($e[$n]['de'], $e[$n]['a'], 'haut') . ' %', [1, 2, 3, 4, 5])) . '.';
    if ($m['humeur'] !== null) $l .= "\nTon score pondéré : {$nb($m['score'])} % de l'objectif → H{$m['humeur']} (" . ($noms[$m['humeur']] ?? '') . "). C'EST ton bilan : [[bilan:h{$m['humeur']}]] (le serveur l'impose). TON TON : {$m['ton']} Dis le score et les questions qui le tirent, et reprends ces tableaux.";
    else $l .= "\nAucune réponse n'a pu être lue : juge sur ta fiche, et dis que tes questions n'ont pas pu lire.";
    return $l;
}

/** Pour le back office : chaque poste, ses questions « chiffre » (et celles d'origine), ses pondérations des oui / non,
 *  son échelle, la dernière mesure. */
function tr_jauges_bo(): array {
    $out = []; $pd = json_decode((string) tr_reglage('humeurs.ctrl', '{}'), true) ?: []; $defaut = tr_jauges_defaut();
    foreach (tr_jauges() as $role => $js) {
        $c = json_decode((string) tr_reglage("humeurs.mesure.$role", ''), true); $e = tr_echelle($role);
        $out[$role] = ['lignes' => array_map(static fn($j) => $j + ['valeurs' => tr_jauge_valeurs($j, $e)], $js),
            'defaut' => array_map('tr_jauge_normale', $defaut[$role] ?? []), 'echelle' => $e,
            'ctrl' => array_map(static fn($x) => tr_ctrl_ponderation((int) $x['id']), array_column(tr_controles($role), null, 'id')),
            'mesure' => is_array($c) && isset($c['questions']) ? $c : null];
    }
    return $out;
}

/** Le PDG a-t-il dit ces points ? (29/11/2026, Sam : « le Trooper doit toujours me demander, à chaque nouveau contrôle, quel
 *  est le point haut et bas ») : les deux nombres doivent être dans SA question en cours. Sans question (un appel interne),
 *  rien à vérifier. Refus : Troop doit les lui demander. */
function tr_points_dits(array $ctx, $haut, $bas): void {
    if (!is_numeric($haut) || !is_numeric($bas)) throw new InvalidArgumentException('le point haut (H1) et le point bas (H5) manquent : DEMANDE-LES au PDG, ne les invente pas');
    if (empty($ctx['question_id'])) return;
    $t = (string) tr_val('SELECT texte FROM ai_tro_questions WHERE id = ? AND client_id = ?', [(int) $ctx['question_id'], tr_client()]);
    $dit = static function ($x) use ($t): bool {
        $f = rtrim(rtrim(number_format((float) $x, 4, '.', ''), '0'), '.');
        foreach (array_unique([$f, str_replace('.', ',', $f)]) as $c) if (preg_match('/(?<![\d.,])' . preg_quote($c, '/') . '(?![\d])/u', $t)) return true;
        return false;
    };
    if (!$dit($haut) || !$dit($bas)) throw new InvalidArgumentException("le PDG n'a pas dit ces points ($haut et $bas) dans sa demande : DEMANDE-LUI le point haut (très content, H1) et le point bas (pas content du tout, H5), puis recommence avec SES chiffres");
}

/** Le tableau des questions d'un poste, pour Troop (outil poste_questions) : chaque question et sa clé, ses points, son poids,
 *  sa réponse ; le score, l'humeur, le ton ; l'échelle. */
function tr_poste_questions_texte(string $role): string {
    if (!isset(TR_ROLES[$role])) return 'poste inconnu';
    $m = tr_jauge_mesurer($role);
    $par = $m ? array_column($m['questions'], null, 'cle') : [];
    $nb = static fn($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
    $l = "Le tableau du poste « " . (tr_roles(true)[$role][0] ?? $role) . " » :\n| Clé | Question | Sorte | Demande | Point haut (H1) | Point bas (H5) | Poids | Réponse | % de l'objectif |\n|---|---|---|---|---|---|---|---|---|\n";
    foreach (tr_jauges_de($role) as $j) { $x = $par['j:' . $j['id']] ?? null; $u = $j['unite'] !== '' ? ' ' . $j['unite'] : '';
        $l .= "| j:{$j['id']} | {$j['indicateur']} | chiffre | " . str_replace('|', '/', tr_jauge_demande_texte($j)) . " | {$nb($j['haut'])}$u | {$nb($j['bas'])}$u | {$j['poids']} | " . ($x ? ($x['erreur'] !== '' ? '❓' : $nb($x['valeur']) . $u) : '—') . ' | ' . ($x && $x['pct'] !== null ? $nb($x['pct']) . ' %' : '—') . " |\n"; }
    foreach (tr_controles($role) as $c) { $pd = tr_ctrl_ponderation((int) $c['id']); $x = $par['c:' . $c['id']] ?? null;
        $l .= "| c:{$c['id']} | {$c['question']} | oui / non" . ($c['actif'] ? '' : ' (inactif)') . " | GET {$c['chemin']} → {$c['champ']} {$c['operateur']} {$c['valeur']} | {$nb($pd['haut'])} % oui | {$nb($pd['bas'])} % oui | {$pd['poids']} | "
            . ($x ? "{$x['oui']} oui, {$x['non']} non" : '—') . ' | ' . ($x && $x['pct'] !== null ? $nb($x['pct']) . ' %' : '—') . " |\n"; }
    foreach (tr_ctrl_lignes_rapport($role) as $i => [$q, $o]) $l .= "| r:$i | $q | dans le rapport | $o | — | — | — | — | — |\n";
    $e = tr_echelle($role);
    $l .= "\nÉchelle : " . implode(' ; ', array_map(static fn($n) => "H$n " . tr_jauge_borne($e[$n]['de'], $e[$n]['a']) . " % ({$e[$n]['ton']})", [1, 2, 3, 4, 5])) . '.';
    $l .= $m && $m['humeur'] !== null ? "\nScore pondéré : {$nb($m['score'])} % de l'objectif → H{$m['humeur']}." : "\nPas encore de score.";
    return $l;
}

/** Les questions « dans le rapport » d'un poste (les points de contrôle de sa fiche) : [[question, où]]. */
function tr_ctrl_lignes_rapport(string $role): array {
    $out = [];
    foreach (preg_split('/\R/u', (string) (tr_fiche($role)['champs']['controles'] ?? '')) as $l) {
        $l = trim((string) preg_replace('/^[-•*]\s*/u', '', trim($l)));
        if ($l === '') continue;
        $i = mb_strrpos($l, '→');
        $out[] = $i === false ? [$l, ''] : [trim(mb_substr($l, 0, $i)), trim(mb_substr($l, $i + 1))];
    }
    return $out;
}

/** Un ordre du PDG sur le tableau d'un poste (outil poste_question) : ajouter, changer, retirer une question. Les points haut et
 *  bas d'une question nouvelle (ou changés) doivent avoir été dits par le PDG. Rend le compte rendu et le tableau à jour. */
function tr_poste_question_ordre(array $in, array $ctx): string {
    $role = (string) ($in['poste'] ?? ''); $action = (string) ($in['action'] ?? ''); $cle = (string) ($in['cle'] ?? '');
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException('poste inconnu');
    $sorte = (string) ($in['sorte'] ?? ($cle !== '' ? ['j' => 'chiffre', 'c' => 'ouinon', 'r' => 'rapport'][$cle[0]] ?? '' : ''));
    [$t, $id] = array_pad(explode(':', $cle, 2), 2, '');
    $donne = static fn(string $k) => array_key_exists($k, $in) && $in[$k] !== null && $in[$k] !== '';
    $qid = isset($ctx['question_id']) ? (int) $ctx['question_id'] : null;
    $rapport = function (array $lignes) use ($role, $qid): void {
        tr_savoir_ajouter($role, 'fiche', 'controles', implode("\n", array_map(static fn($x) => '- ' . $x[0] . ($x[1] !== '' ? ' → ' . $x[1] : ''), $lignes)), 'ordre du PDG', 'pdg', $qid, true);
    };
    if ($action === 'retirer') {
        if ($t === 'j') tr_jauge_supprimer($role, $id);
        elseif ($t === 'c') tr_q('DELETE FROM ai_tro_controles WHERE id = ? AND client_id = ? AND poste = ?', [(int) $id, tr_client(), $role]);
        elseif ($t === 'r') { $l = tr_ctrl_lignes_rapport($role); if (!isset($l[(int) $id])) throw new InvalidArgumentException('question inconnue'); array_splice($l, (int) $id, 1); $rapport($l); }
        else throw new InvalidArgumentException('la clé de la question à retirer (poste_questions)');
        tr_reglage_ecrire("humeurs.mesure.$role", '');
        return "Question $cle retirée.\n\n" . tr_poste_questions_texte($role);
    }
    if (!in_array($action, ['ajouter', 'modifier'], true)) throw new InvalidArgumentException('action : ajouter, modifier ou retirer');
    if ($action === 'modifier' && $id === '') throw new InvalidArgumentException('la clé de la question à modifier (poste_questions)');
    // les points : demandés au PDG pour une question nouvelle, ou quand ils changent
    if ($sorte !== 'rapport' && ($action === 'ajouter' || $donne('point_haut') || $donne('point_bas'))) tr_points_dits($ctx, $in['point_haut'] ?? null, $in['point_bas'] ?? null);
    if ($sorte === 'rapport') {
        $l = tr_ctrl_lignes_rapport($role); $q = trim((string) ($in['question'] ?? ''));
        if ($action === 'ajouter') { if ($q === '') throw new InvalidArgumentException('la question'); $l[] = [$q, trim((string) ($in['ou'] ?? ''))]; }
        else { if (!isset($l[(int) $id])) throw new InvalidArgumentException('question inconnue'); $l[(int) $id] = [$q !== '' ? $q : $l[(int) $id][0], $donne('ou') ? trim((string) $in['ou']) : $l[(int) $id][1]]; }
        $rapport($l);
        return 'Question du rapport ' . ($action === 'ajouter' ? 'ajoutée' : 'changée') . ".\n\n" . tr_poste_questions_texte($role);
    }
    if ($sorte === 'chiffre') {
        $base = $action === 'modifier' ? (array_values(array_filter(tr_jauges_de($role), static fn($j) => $j['id'] === $id))[0] ?? null) : [];
        if ($base === null) throw new InvalidArgumentException('question inconnue');
        $j = $base;
        foreach (['source', 'chemin', 'liste', 'groupe', 'filtre', 'champ', 'agregat', 'unite', 'poids'] as $k) if ($donne($k)) $j[$k] = $in[$k];
        if ($donne('question')) $j['indicateur'] = $in['question'];
        if ($donne('point_haut')) $j['haut'] = $in['point_haut'];
        if ($donne('point_bas')) $j['bas'] = $in['point_bas'];
        $j += ['source' => 'cockpit', 'poids' => 1, 'type' => 'nombre'];
        $nid = tr_jauge_ecrire($role, ['id' => $action === 'modifier' ? $id : ''] + $j);
        if ($donne('part')) tr_poids_part($role, 'j:' . $nid, $in['part']);
        return 'Question chiffrée ' . ($action === 'ajouter' ? "ajoutée (j:$nid)" : 'changée') . ".\n\n" . tr_poste_questions_texte($role);
    }
    if ($sorte !== 'ouinon') throw new InvalidArgumentException('sorte : chiffre, ouinon ou rapport');
    $c = $action === 'modifier' ? (array_values(array_filter(tr_controles($role), static fn($x) => $x['id'] === (int) $id))[0] ?? null) : ['si_oui_action' => 'rien', 'si_non_action' => 'notification', 'si_non_dest' => 'pdg', 'si_non_message' => '{question} Non pour {magasin} ({valeur}).', 'source' => 'cockpit'];
    if ($c === null) throw new InvalidArgumentException('question inconnue');
    foreach (['source', 'chemin', 'liste', 'groupe', 'filtre', 'champ', 'operateur', 'valeur', 'heure', 'si_non_action', 'si_non_dest', 'si_non_message'] as $k) if ($donne($k)) $c[$k] = $in[$k];
    if ($donne('question')) $c['question'] = $in['question'];
    $sms = ($c['si_non_action'] ?? '') === 'sms' || ($c['si_oui_action'] ?? '') === 'sms';
    $c['actif'] = $action === 'modifier' ? ((int) ($c['actif'] ?? 0) === 1 && !$sms) : !$sms;   // une alerte SMS attend le PDG au back office
    $nid = tr_controle_ecrire(['poste' => $role, 'id' => $action === 'modifier' ? (int) $id : 0] + $c);
    $pd = tr_ctrl_ponderation($nid);
    tr_ctrl_ponderation_ecrire($nid, $donne('poids') ? $in['poids'] : $pd['poids'], $donne('point_haut') ? $in['point_haut'] : $pd['haut'], $donne('point_bas') ? $in['point_bas'] : $pd['bas']);
    if ($donne('part') && $c['actif']) tr_poids_part($role, 'c:' . $nid, $in['part']);
    return 'Question oui / non ' . ($action === 'ajouter' ? "ajoutée (c:$nid)" : 'changée') . ($sms ? ' — INACTIVE : une alerte SMS attend que le PDG l\'active au back office' : '') . ".\n\n" . tr_poste_questions_texte($role);
}


/**
 * Fixe la PART d'une question dans le score de son poste, en % (29/11/2026, Sam : « le poids : plutôt en % de la somme
 * totale ») : la question prend $part ; les autres questions pondérées (poids > 0) se partagent les 100 − $part restants
 * dans leurs proportions d'avant. Les poids deviennent des parts : leur somme fait 100. $cle : j:<id> ou c:<numéro>.
 */
function tr_poids_part(string $role, string $cle, $part): void {
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException(tr_t('poste inconnu'));
    if (!is_numeric($part) || (float) $part < 0 || (float) $part > 100) throw new InvalidArgumentException(tr_t('sa part du score : de 0 à 100 %'));
    $part = round((float) $part, 2);
    $qs = tr_questions_ponderees($role);
    if (!in_array($cle, array_column($qs, 'cle'), true)) throw new InvalidArgumentException(tr_t('question inconnue (ou inactive)'));
    $autres = array_values(array_filter($qs, static fn($q) => $q['cle'] !== $cle && $q['poids'] > 0));
    $somme = array_sum(array_column($autres, 'poids'));
    $neuf = [$cle => $part];
    foreach ($autres as $q) $neuf[$q['cle']] = $somme > 0 ? round($q['poids'] * (100 - $part) / $somme, 2) : 0.0;
    // les chiffres : un seul rangement ; les oui / non : leur pondération
    $js = tr_jauges_de($role); $change = false;
    foreach ($js as &$j) if (isset($neuf['j:' . $j['id']])) { $j['poids'] = $neuf['j:' . $j['id']]; $change = true; }
    unset($j);
    if ($change) tr_jauges_ranger($role, $js);
    foreach ($neuf as $k => $p) if (str_starts_with($k, 'c:')) { $pd = tr_ctrl_ponderation((int) substr($k, 2)); tr_ctrl_ponderation_ecrire((int) substr($k, 2), $p, $pd['haut'], $pd['bas']); }
    tr_reglage_ecrire("humeurs.mesure.$role", '');
}

/**
 * Les agents et leur humeur du jour, pour l'écran principal de Troop (01/12/2026, Sam : « je dois pouvoir swiper sur l'écran
 * principal tous les agents un par un, en voyant directement quelle est leur humeur du jour ») : chaque poste actif, sa
 * dernière mesure si elle est d'aujourd'hui (jamais de calcul ici : l'écran s'ouvre sans attendre), son portrait à cette
 * humeur, son score et son ton. Au siège seulement (accueil.php).
 */
function tr_humeurs_du_jour(): array {
    $out = []; $auj = date('Y-m-d'); $noms = tr_humeurs()['bilans'];
    foreach (tr_roles() as $id => [$nom, $code]) {
        $m = json_decode((string) tr_reglage("humeurs.mesure.$id", ''), true);
        $ok = is_array($m) && str_starts_with((string) ($m['le'] ?? ''), $auj) && ($m['humeur'] ?? null) !== null;
        $h = $ok ? (int) $m['humeur'] : null;
        $out[] = ['id' => $id, 'nom' => $nom, 'humeur' => $h, 'humeur_nom' => $h ? ($noms[$h] ?? '') : '', 'score' => $ok ? $m['score'] : null,
            'ton' => $ok ? (string) ($m['ton'] ?? '') : '', 'le' => $ok ? substr((string) $m['le'], 11, 5) : null,
            'phrase' => tr_humeur_phrase($id, $ok ? $m : null),
            'portrait' => sprintf('metiers/trooper_M04-direction_%s_%s_H%d-%s.svg', $code, $id, $h ?: 2, TR_BILANS[$h ?: 2])];
    }
    return $out;
}

/**
 * La phrase qui dit l'humeur d'un agent et POURQUOI (03/12/2026, Sam : « à chaque fois que je sélectionne un poste, il me
 * donne son humeur et une phrase qui explique son humeur et pourquoi : tout va bien, on est à 98 % et il reste 5 h
 * d'ouverture »). Sans Claude : la dernière mesure du poste (ses questions, son score, ses magasins) et les heures
 * d'ouverture du jour (`tr_ouverture_jour`). UNE raison courte : quand ça coince (H4, H5), la question la plus basse ; sinon
 * l'objectif du jour s'il le suit, ou la plus lourde (« Ça coince, 179 références sous le stock minimum. ») ; les heures
 * d'ouverture seulement avec l'objectif du jour.
 */
function tr_humeur_phrase(string $role, ?array $m, ?int $maintenant = null): string {
    $qs = tr_questions_ponderees($role);
    if (!$qs) return 'Pas de question pour me mesurer : règle mes questions au back office.';
    if (!$m || ($m['humeur'] ?? null) === null) return 'Pas encore mesuré aujourd\'hui : l\'horloge me mesure dans l\'heure.';
    $h = (int) $m['humeur'];
    $items = [];
    foreach ($qs as $q) $items[$q['cle']] = $q;
    $rep = array_values(array_filter((array) ($m['questions'] ?? []), static fn($x) => ($x['pct'] ?? null) !== null && ($x['poids'] ?? 0) > 0 && isset($items[$x['cle'] ?? ''])));
    $ancienne = (int) ($m['v'] ?? 0) < 2;
    $dit = static function (array $x) use ($items, $ancienne): string {
        $it = $items[$x['cle']]['item'];
        if ($x['sorte'] === 'ouinon') {
            $n = (int) ($x['oui'] ?? 0) + (int) ($x['non'] ?? 0);
            return tr_humeur_libelle((string) ($it['question'] ?? ''), (int) ($x['oui'] ?? 0) . ' magasins sur ' . $n);
        }
        $v = $x['valeur'];
        $val = $v === null ? '—' : number_format((float) $v, abs((float) $v) < 10 && round((float) $v, 1) != round((float) $v) ? 1 : 0, ',', ' ');
        if (($it['source'] ?? '') === 'objectif') return $ancienne ? "on était à $val % de l'objectif" : "on finirait à $val % de l'objectif";
        $u = trim((string) ($it['unite'] ?? ''));
        return tr_humeur_libelle((string) ($it['indicateur'] ?? ''), $val . ($u === '' ? '' : ' ' . $u));
    };
    // UNE raison, courte (03/12/2026, Sam : « toujours 1 phrase par topic — ceci est trop trop long ») : l'objectif du jour quand
    // le poste le suit, sinon la question la plus basse quand ça coince, la plus lourde quand ça va
    $raison = '';
    if ($rep) {
        $cite = $rep[0];
        foreach ($rep as $x) {
            if ($h >= 4 ? (float) $x['pct'] < (float) $cite['pct'] : (float) $x['poids'] > (float) $cite['poids']) $cite = $x;
        }
        // l'objectif du jour d'abord quand ça va ou que ça tient ; quand ça coince, la VRAIE cause (la plus basse), même si
        // l'objectif tient (l'assistant en H5 par ses tâches d'hier ne dit pas « on finirait à 96 % »)
        if ($h <= 3) foreach ($rep as $x) if (($items[$x['cle']]['item']['source'] ?? '') === 'objectif') { $cite = $x; break; }
        $raison = $dit($cite);
        $citeObjectif = ($items[$cite['cle']]['item']['source'] ?? '') === 'objectif';
    }
    // les heures d'ouverture : pour un poste qui suit l'objectif du jour (le chiffre se fait encore)
    $temps = '';
    if (!empty($citeObjectif) && ($o = tr_ouverture_jour()) !== null) {
        $t = $maintenant ?? time();
        $min = (int) date('G', $t) * 60 + (int) date('i', $t);
        if ($min < $o['ouverture'] * 60) $temps = 'ouverture à ' . $o['ouverture'] . ' h';
        elseif ($min < $o['fermeture'] * 60) {
            $r = $o['fermeture'] * 60 - $min;
            $temps = 'encore ' . ($r >= 90 ? round($r / 60) . ' h' : $r . ' min') . " d'ouverture";
        } else $temps = 'magasins fermés';
    }
    // le FAIT seul, sans « Ça coince » ni « Tout va bien » (03/12/2026, Sam : « arrête avec les ça coince ou autre » — l'humeur est
    // déjà sur la carte, H4 · pas content)
    $p = implode(', ', array_filter([$raison, $temps], static fn($x) => $x !== ''));
    return $p === '' ? '' : mb_strtoupper(mb_substr($p, 0, 1)) . mb_substr($p, 1) . '.';
}

/**
 * Une question du tableau dite en quelques mots, avec sa réponse : « Combien de références sous le stock minimum, par
 * magasin ? » → « 179 références sous le stock minimum » ; « Le CA de la semaine tient-il face à l'an passé ? » → « CA de la
 * semaine : -13 % vs N-1 » (le sujet de la question, sans son article).
 */
function tr_humeur_libelle(string $q, string $reponse): string {
    $q = trim(preg_replace('/\s*,?\s*(magasin par magasin|par magasin|dans le réseau)\s*/iu', ' ', $q));
    $q = rtrim(trim(preg_replace('/\s*\([^)]*\)/u', '', $q)), " ?");
    if (preg_match('/^combien\s+(?:de\s+|d\')(.+)$/iu', $q, $c)) {
        // le nom sans verbe : « campagnes sont en cours » → « campagnes en cours », « commandes … attendent » → « commandes … en
        // attente », « compétences n'ont pas encore de procédure » → « compétences sans procédure »
        $nom = preg_replace(["/\s+n'ont pas (?:encore )?d(?:e\s+|')/u", '/\s+attendent leur avis\b/u', '/\s+attendent\b/u', '/\s+(?:sont|est)\s+/u'],
            [' sans ', " en attente d'avis", ' en attente', ' '], $c[1]);
        $nb = preg_match('/^(-?[\d\s\x{202f},.]+)(?:\s+(\p{L}.*))?$/u', $reponse, $r) ? trim($r[1]) : null;
        // « 179 références sous le stock minimum » ; 0 ou 1 (« 0 campagnes » ne se dit pas) : « Campagnes en cours : 0 »
        if ($nb !== null && isset($r[2]) && (float) str_replace([' ', "\u{202f}", ','], ['', '', '.'], $nb) >= 2) return $nb . ' ' . $nom;
        if ($nb !== null && isset($r[2])) return $nom . ' : ' . $nb;
        $q = $nom;
    }
    elseif (preg_match('/^(.+?)\s+\S+-(?:t-)?(?:il|elle|ils|elles)\b/iu', $q, $c)) $q = $c[1];
    $q = preg_replace('/^(le|la|les)\s+|^l\'/iu', '', $q);
    if (mb_strlen($q) > 70) $q = preg_replace('/\s+\S*$/u', '', mb_substr($q, 0, 70)) . '…';
    return $q . ' : ' . $reponse;
}

/**
 * Les heures d'ouverture du réseau aujourd'hui (celles de la plupart des magasins ouverts, la médiane) : celles où ce jour de
 * semaine vend d'habitude, lues dans `/exploitation/jour` du cockpit (`ouvertureHabituelle`, `fermetureHabituelle`, le
 * profil horaire des six mêmes jours). Gardées pour la journée (`ouverture.jour`) ; sans réponse, retentées après 30 min.
 * null : sans connexion au cockpit, ou pas d'heures connues.
 */
function tr_ouverture_jour(): ?array {
    $c = json_decode((string) tr_reglage('ouverture.jour', ''), true);
    if (is_array($c) && ($c['date'] ?? '') === date('Y-m-d') && ($c['v'] ?? 0) === 2 && (isset($c['fermeture']) || (int) ($c['quand'] ?? 0) > time() - 1800))
        return isset($c['fermeture']) ? $c : null;
    if (!tr_a_connexion('cockpit')) return null;
    $o = ['date' => date('Y-m-d'), 'quand' => time(), 'v' => 2];
    try {
        [$code, $rep] = tr_cockpit_api('GET', '/exploitation/jour', [], null, 'cockpit', 40);
        $d = $code === 200 ? json_decode($rep, true) : null;
        $ouv = []; $fer = [];
        foreach ((array) ($d['magasins'] ?? []) as $l) {
            if (empty($l['ouvert']) || !is_numeric($l['fermetureHabituelle'] ?? null) || !is_numeric($l['ouvertureHabituelle'] ?? null)) continue;
            $ouv[] = (int) $l['ouvertureHabituelle']; $fer[] = (int) $l['fermetureHabituelle'];
        }
        // les heures de la plupart des magasins (la médiane) : un magasin qui ferme tard ne fait pas l'heure du réseau
        $med = static function (array $v): int { sort($v); return $v[intdiv(count($v), 2)]; };
        if ($fer) $o += ['ouverture' => $med($ouv), 'fermeture' => $med($fer), 'magasins' => count($fer)];
    } catch (Throwable $e) { error_log('trooper : heures d\'ouverture : ' . tr_sans_secret($e->getMessage())); }
    tr_reglage_ecrire('ouverture.jour', json_encode($o));
    return isset($o['fermeture']) ? $o : null;
}

/**
 * La projection de fin de journée du réseau, en % de l'objectif du jour (03/12/2026) : celle du cockpit, magasin par magasin
 * (`/exploitation/jour` : le réalisé PLUS ce que les heures restantes rapportent d'habitude, `ca` + `projectionReste`, la
 * moyenne des six mêmes jours heure par heure — des euros observés, pas une tendance), sommée sur les magasins ouverts qui
 * ont un objectif et une projection (un magasin sans vente encore aujourd'hui n'en a pas : il est laissé de côté, objectif
 * compris). Gardée 10 minutes (`projection.jour`). null : sans connexion au cockpit, ou aucun magasin projetable.
 * Rend pct, projection, objectif, ca (€, des magasins retenus), magasins (nom → % projeté), n.
 */
function tr_projection_jour(): ?array {
    $c = json_decode((string) tr_reglage('projection.jour', ''), true);
    if (is_array($c) && ($c['date'] ?? '') === date('Y-m-d') && (int) ($c['quand'] ?? 0) > time() - 600) return isset($c['pct']) ? $c : null;
    if (!tr_a_connexion('cockpit')) return null;
    $o = ['date' => date('Y-m-d'), 'quand' => time()];
    try {
        [$code, $rep] = tr_cockpit_api('GET', '/exploitation/jour', [], null, 'cockpit', 40);
        $d = $code === 200 ? json_decode($rep, true) : null;
        $pr = 0.0; $ob = 0.0; $ca = 0.0; $mags = [];
        foreach ((array) ($d['magasins'] ?? []) as $l) {
            $obj = $l['objectifJour'] ?? null; $reste = $l['projectionReste'] ?? null;
            if (empty($l['ouvert']) || !is_numeric($obj) || (float) $obj <= 0 || !is_numeric($reste)) continue;
            $p = (float) ($l['ca'] ?? 0) + (float) $reste;
            $pr += $p; $ob += (float) $obj; $ca += (float) ($l['ca'] ?? 0);
            $mags[(string) ($l['magasin'] ?? $l['shopId'] ?? '?')] = round($p / (float) $obj * 100, 1);
        }
        if ($ob > 0) $o += ['pct' => (int) round($pr / $ob * 100), 'projection' => round($pr, 2), 'objectif' => round($ob, 2), 'ca' => round($ca, 2), 'magasins' => $mags, 'n' => count($mags)];
    } catch (Throwable $e) { error_log('trooper : projection du jour : ' . tr_sans_secret($e->getMessage())); }
    tr_reglage_ecrire('projection.jour', json_encode($o, JSON_UNESCAPED_UNICODE));
    return isset($o['pct']) ? $o : null;
}

/** L'horloge (worker « rapports », toutes les 5 minutes) remesure les postes dont la mesure a plus d'une heure, $max à la
 *  fois, les plus anciennes d'abord : sans Claude, seulement des lectures du cockpit. Rend les postes mesurés. */
function tr_humeurs_rafraichir(int $max = 3, int $age = 3600): array {
    $vieux = [];
    foreach (array_keys(tr_roles()) as $id) {
        if (!tr_questions_ponderees($id)) continue;
        $m = json_decode((string) tr_reglage("humeurs.mesure.$id", ''), true);
        $t = is_array($m) ? (int) ($m['t'] ?? 0) : 0;
        // une mesure d'avant la projection (sans v 2) d'un poste qui suit l'objectif du jour : refaite d'abord
        if ($t && (int) ($m['v'] ?? 0) < 2 && array_filter(tr_questions_ponderees($id), static fn($q) => ($q['item']['source'] ?? '') === 'objectif')) $t = 1;
        if ($t < time() - $age) $vieux[$id] = $t;
    }
    asort($vieux);
    $fait = [];
    foreach (array_slice(array_keys($vieux), 0, $max) as $id) {
        try { $m = tr_jauge_mesurer($id, true); $fait[$id] = $m && $m['humeur'] ? 'H' . $m['humeur'] : 'sans réponse'; }
        catch (Throwable $e) { $fait[$id] = 'erreur : ' . mb_substr(tr_sans_secret($e->getMessage()), 0, 80); }
    }
    return $fait;
}
