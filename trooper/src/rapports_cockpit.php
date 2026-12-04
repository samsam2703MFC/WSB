<?php
// Trooper — les rapports du cockpit, repris et adaptés pour Troop (29/11/2026, Sam : « récupérer les rapports aussi de
// consultant_BO CEO, et les adapter pour Troop »).
//
// Le cockpit a son reporting (consultant/src/rapports.php : des « blocs » calculés — CA face à l'an passé, clients,
// panier, avis Google, bilan et classement des tâches, food cost, CA par ETP, rentabilité…). Troop ne refait pas ces
// calculs : il demande au cockpit un APERÇU (POST /rapports/apercu, jamais envoyé par e-mail : pas de champ « envoyer »),
// puis lit son HTML (GET /rapports/run/<id>), qu'il remet en markdown (tableaux gardés) pour le sous-agent du poste.
// Chaque poste a ses blocs (TR_RAPPORT_BLOCS, réglables au back office) ; la période suit le rythme du rapport.
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les blocs du cockpit (consultant/src/rapports.php, rapBlocDefs) : leurs noms, pour le back office. */
const TR_BLOCS_COCKPIT = [
    'trafic-ca' => 'Chiffre d\'affaires — période, cumul du mois, objectif', 'trafic-clients' => 'Clients par jour vs moyenne réseau',
    'trafic-passage' => 'Passage clients par jour', 'trafic-nvn1' => 'CA N vs N-1', 'recurrence-panier' => 'Ticket moyen et articles par ticket',
    'recurrence-avis' => 'Réputation Google', 'xp-ticket' => 'Ticket moyen — magasin, réseau', 'xp-bilan' => 'Bilan des tâches de la période',
    'xp-taches' => 'Tâches sous le seuil', 'xp-classement' => 'Classement des tâches — réseau', 'food-cost' => 'Food cost du mois',
    'food-stock' => 'Stocks négatifs', 'labour-caetp' => 'CA par ETP', 'overhead-jours' => 'Jours à résultat net négatif',
    'rentab-heatmap' => 'Rentabilité par jour', 'kpi-derives' => 'KPI personnalisés', 'kpi-table' => 'Table KPI par magasin',
    'kpi-tuiles' => 'Tuiles KPI', 'crois-combos' => 'Croisements A × B', 'kpi-heatmap' => 'Heatmap 7 jours des KPI',
    'royalties-retard' => 'Redevances en retard', 'centrale-commandes' => 'Commandes fournisseurs à passer',
];

/** Les blocs du cockpit de chaque poste, version 0 (adaptés des rapports du cockpit : « Exceptions de la veille »,
 *  « Synthèse réseau de la semaine », « Votre semaine, par levier »…). */
const TR_RAPPORT_BLOCS = [
    'assistant-direction'   => ['xp-taches', 'xp-bilan', 'recurrence-avis', 'food-stock', 'centrale-commandes', 'royalties-retard'],
    'directeur-financier'   => ['trafic-ca', 'trafic-nvn1', 'trafic-clients', 'recurrence-panier', 'food-cost', 'labour-caetp', 'overhead-jours', 'rentab-heatmap', 'royalties-retard'],
    'community-manager'     => ['recurrence-avis'],
    'specialiste-marketing' => ['trafic-clients', 'trafic-passage', 'recurrence-panier', 'crois-combos', 'recurrence-avis'],
    'controle-qualite'      => ['xp-bilan', 'xp-taches', 'xp-classement', 'food-stock'],
    'recruteur'             => ['labour-caetp', 'xp-classement'],
    'specialiste-vente'     => ['trafic-ca', 'trafic-clients', 'recurrence-panier', 'crois-combos'],
    'assistant-technique'   => ['xp-bilan', 'xp-taches', 'xp-classement'],
    'animateur-reseau'      => ['trafic-nvn1', 'xp-classement', 'recurrence-avis', 'royalties-retard'],
    'acheteur'              => ['centrale-commandes', 'food-stock', 'food-cost'],
    'responsable-production' => ['food-cost', 'food-stock', 'xp-taches'],
    'formateur'             => ['xp-classement', 'labour-caetp'],
];

/** Ce que chaque bloc du cockpit donne au poste (29/11/2026, Sam : « les rapports du cockpit dans un tableau, et les KPI
 *  qu'il prend, pour tous les postes ») : le levier, les KPI, le seuil (référentiel des KPI du cockpit, con_kpi_def,
 *  Paramètres ; défaut entre parenthèses) et la source que le cockpit lit — consultant/src/rapports.php, rapBloc. */
const TR_BLOCS_KPI = [
    'trafic-ca'          => ['trafic', 'CA de la période, cumul du mois, A-1, écart, objectif du mois, reste à faire, projection', 'objectif du mois du magasin', 'ventes du panel (période et fenêtre de comparaison), objectifs du mois'],
    'trafic-clients'     => ['trafic', 'Clients par jour, écart à la moyenne du réseau', 'écart trafic-clients (−10 %)', 'KPI du mois du panel'],
    'trafic-passage'     => ['trafic', 'Passage clients par jour : magasin, réseau, comparaison', '—', 'ventes du panel, fenêtre de comparaison'],
    'trafic-nvn1'        => ['trafic', 'CA N face à N-1, écart en %', 'écart nvn1 (−5 %)', 'réseau du panel (semaine)'],
    'recurrence-panier'  => ['récurrence', 'Ticket moyen, articles par ticket, écart au réseau', 'écart panier (−5 %)', 'KPI du mois du panel'],
    'recurrence-avis'    => ['récurrence', 'Note Google, nombre d\'avis, avis 5★ manquants pour la cible', 'note Google cible (4,5)', 'réputation Google'],
    'xp-ticket'          => ['expérience', 'Ticket moyen : magasin, réseau, comparaison', '—', 'ventes du panel, fenêtre de comparaison'],
    'xp-bilan'           => ['expérience', 'Tâches de la période : rendues, notées, sans photo, par tâche', '—', 'tâches et contrôles photo'],
    'xp-taches'          => ['expérience', 'Tâches notées sous le seuil, avec leur fiche photo', 'note des tâches (3 / 5)', 'tâches et contrôles photo'],
    'xp-classement'      => ['expérience', 'Taux d\'exécution des tâches, classement du réseau', 'taux des tâches (80 %)', 'classement des tâches'],
    'food-cost'          => ['food cost', 'Food cost du mois en %', 'cible food cost du réseau', 'heatmap de marge du panel'],
    'food-stock'         => ['food cost', 'Stocks négatifs (articles, quantités)', 'stock < 0', 'stocks'],
    'labour-caetp'       => ['labour cost', 'CA par ETP du mois, ETP planifiés', 'CA / ETP (13 000 €)', 'réseau du panel (mois), plannings'],
    'overhead-jours'     => ['overhead', 'Jours à résultat net négatif', 'jours rouges (3)', 'rentabilité par jour'],
    'rentab-heatmap'     => ['overhead', 'Résultat net par jour et par magasin', '—', 'rentabilité par jour'],
    'kpi-derives'        => ['transverse', 'KPI personnalisés (formules du catalogue)', 'seuils du catalogue', 'catalogue des KPI'],
    'kpi-table'          => ['transverse', 'Indicateurs encodés, par magasin', 'seuils de la table KPI', 'table KPI'],
    'kpi-tuiles'         => ['transverse', 'Les KPI marqués « au rapport », en grand', 'seuils de la table KPI', 'table KPI'],
    'crois-combos'       => ['récurrence', 'Croisements A × B : valeur, target, écart', 'target du combo', 'croisements (con_combo)'],
    'kpi-heatmap'        => ['transverse', 'KPI quotidiens sur 7 jours, magasin par magasin', 'échelle du KPI', 'table KPI, tâches du jour'],
    'royalties-retard'   => ['transverse', 'Redevances en retard : montant, jours de retard', 'échéance dépassée', 'facturation des magasins'],
    'centrale-commandes' => ['transverse', 'Commandes fournisseurs à passer, montants estimés', 'besoins courants', 'centrale d\'achat'],
];

/**
 * Les appels à l'API que génère le rapport d'un poste : l'aperçu du cockpit et sa lecture, les routes de ses contrôles
 * automatiques, celles que citent ses points de contrôle et son modèle (lues par le sous-agent). Pour le back office.
 */
function tr_rapport_appels(string $role, string $frequence): array {
    $blocs = tr_rapport_blocs($role);
    $periode = ['jour' => 'hier', 'semaine' => 'semaine-passee', 'mois' => 'mois-passe'][$frequence] ?? 'semaine-passee';
    $out = [];
    if ($blocs) {
        $out[] = ['quand' => 'chaque rapport', 'methode' => 'POST', 'route' => '/api/cockpit/rapports/apercu',
            'corps' => json_encode(['blocs' => $blocs, 'periode' => $periode, 'comparaison' => 'A-1'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'pourquoi' => 'le rapport du cockpit, calculé par le cockpit (un aperçu : jamais d\'e-mail)'];
        $out[] = ['quand' => 'chaque rapport', 'methode' => 'GET', 'route' => '/api/cockpit/rapports/run/{id}', 'corps' => '',
            'pourquoi' => 'lire son HTML, remis en tableaux pour le poste'];
    }
    foreach (tr_tous("SELECT question, source, chemin, heure, actif FROM ai_tro_controles WHERE poste = ? ORDER BY id", [$role]) as $c) {
        $out[] = ['quand' => ($c['heure'] !== '' && $c['heure'] !== null ? 'chaque jour à ' . $c['heure'] : 'avec le rapport') . ((int) $c['actif'] ? '' : ' (inactif)'),
            'methode' => 'GET', 'route' => ($c['source'] === 'social' ? '/social' : '/api/cockpit') . $c['chemin'], 'corps' => '', 'pourquoi' => 'contrôle : ' . $c['question']];
    }
    $f = tr_fiche($role)['champs'] ?? []; $vus = [];
    $base = $role === 'community-manager' ? '/social' : '/api/cockpit';   // ses routes : le module Social (social_lire), sinon le cockpit
    foreach (['controles' => 'point de contrôle', 'rapport' => 'section du rapport'] as $k => $nom) {
        foreach (preg_split('/\R/u', (string) ($f[$k] ?? '')) as $ligne) {
            if (!preg_match_all('#(?<![\w/])(/[a-z][\w\-/]*(?:\?[\w=&<>%\-{}.]*)?)#u', $ligne, $m)) continue;
            $quoi = trim(preg_replace('/\s*→.*$|^\s*(?:[-•*]|\d+[.)])\s*/u', '', $ligne) ?? '');
            foreach ($m[1] as $r) {
                if (isset($vus[$r])) continue; $vus[$r] = 1;
                $out[] = ['quand' => 'chaque rapport (le sous-agent)', 'methode' => 'GET', 'route' => $base . rtrim($r, '.,;'), 'corps' => '', 'pourquoi' => $nom . ' : ' . mb_substr($quoi, 0, 120)];
            }
        }
    }
    return $out;
}

/** Les blocs d'un poste tels que réglés. */
function tr_rapport_blocs(string $role): array {
    $r = json_decode((string) tr_reglage('rapports.blocs', '{}'), true) ?: [];
    if (isset($r[$role]) && is_array($r[$role])) return array_values(array_intersect(array_keys(TR_BLOCS_COCKPIT), $r[$role]));
    return TR_RAPPORT_BLOCS[$role] ?? [];
}

function tr_rapport_blocs_ecrire(string $role, array $blocs): void {
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException('poste inconnu');
    $r = json_decode((string) tr_reglage('rapports.blocs', '{}'), true) ?: [];
    $r[$role] = array_values(array_intersect(array_keys(TR_BLOCS_COCKPIT), $blocs));
    tr_reglage_ecrire('rapports.blocs', json_encode($r));
}

/** Un HTML de rapport du cockpit, en markdown : titres, tableaux (une ligne par <tr>), paragraphes. */
function tr_html_vers_md(string $html): string {
    $h = preg_replace('#<(script|style|head)\b.*?</\1>#is', '', $html) ?? '';
    $h = preg_replace_callback('#<tr\b[^>]*>(.*?)</tr>#is', static function ($m) {
        preg_match_all('#<t[hd]\b[^>]*>(.*?)</t[hd]>#is', $m[1], $c);
        $cells = array_map(static fn($x) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($x), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? ''), $c[1]);
        return $cells ? "\n| " . implode(' | ', array_map(static fn($x) => str_replace('|', '/', $x), $cells)) . " |\n" : '';
    }, $h) ?? $h;
    $h = preg_replace('#<h([1-4])\b[^>]*>(.*?)</h\1>#is', "\n\n## $2\n", $h) ?? $h;
    $h = preg_replace('#<(br|/p|/div|/li|/table|/section)\b[^>]*>#i', "\n", $h) ?? $h;
    $t = html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace("/[ \t]+/u", ' ', $t) ?? $t;
    $t = preg_replace("/\n\s*\n\s*\n+/u", "\n\n", $t) ?? $t;
    return trim($t);
}

/**
 * Le rapport du cockpit pour ce poste et cette période : l'aperçu (calculé par le cockpit, rien n'est envoyé), lu en
 * markdown. $frequence : jour → hier, semaine → semaine passée, mois → mois passé. Rend le texte ou un message d'échec.
 */
function tr_rapport_cockpit(string $role, string $frequence, ?array $blocs = null, array $magasins = []): string {
    if (!tr_cockpit()) return '(pas de cockpit ici)';
    $blocs ??= tr_rapport_blocs($role);
    if (!$blocs) return '(aucun bloc du cockpit pour ce poste)';
    $roles = tr_roles(true);
    $corps = ['nom' => 'Troop — ' . ($roles[$role][0] ?? $role), 'poste' => 'Troop', 'blocs' => $blocs,
        'periode' => ['jour' => 'hier', 'semaine' => 'semaine-passee', 'mois' => 'mois-passe'][$frequence] ?? 'semaine-passee',
        'magasins' => array_values(array_filter($magasins, 'is_string')), 'comparaison' => 'A-1'];
    [$code, $r] = tr_cockpit_rapport_apercu($corps);
    $j = json_decode($r, true);
    if ($code !== 200 || !is_array($j) || empty($j['runId'])) return "(le cockpit n'a pas produit le rapport : HTTP $code " . mb_substr(strip_tags($r), 0, 160) . ')';
    if (($j['statut'] ?? '') === 'vide') return '(le cockpit n\'a rien à dire sur cette période : rapport vide)';
    [$c2, $html] = tr_cockpit_api('GET', '/rapports/run/' . (int) $j['runId'], [], null, 'cockpit', 60);
    if ($c2 !== 200) return "(rapport du cockpit #{$j['runId']} illisible : HTTP $c2)";
    return tr_couper(tr_html_vers_md($html), 14000);
}

/** La seule écriture permise au cockpit hors Formation : un APERÇU de rapport, jamais envoyé (pas de champ envoyer). */
function tr_cockpit_rapport_apercu(array $corps): array {
    unset($corps['envoyer'], $corps['destinataires'], $corps['rapportId']);
    $base = rtrim((string) (getenv('TROOPER_COCKPIT_URL') ?: 'http://127.0.0.1'), '/');
    $url = $base . rtrim((string) (getenv('TROOPER_COCKPIT_CHEMIN') ?: '/consulant_bo'), '/') . '/api/cockpit/rapports/apercu';
    $secret = (string) tr_reglage_cockpit('authSecret');
    $h = ['Accept: application/json', 'Content-Type: application/json', 'User-Agent: trooper'];
    if ($secret !== '') { $exp = time() + 300; $h[] = 'Cookie: ' . TR_COOKIE_SIEGE . '=' . $exp . '.' . hash_hmac('sha256', (string) $exp, $secret); }
    $ch = curl_init($url);
    curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 240,
        CURLOPT_POSTFIELDS => json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), CURLOPT_FOLLOWLOCATION => false]);
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new RuntimeException('cockpit injoignable : ' . $err);
    return [$code, (string) $r];
}
