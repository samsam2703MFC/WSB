<?php
// Trooper — la fiche de chaque poste et sa formation continue (29/11/2026, Sam : « dans le back office, il me faut pour
// chaque poste les specs de ce poste, et comment, de façon de formation continue, améliorer le prompt, sa vision et sa
// connaissance de ce sujet »).
//
//  - LA FICHE (TR_FICHE_CHAMPS) : mission, responsabilités, KPI, sources, méthode, règles, vision, limites, ton. La
//    version 0 est la version neutre du socle (TR_POSTES_V0, src/postes_v0.php : ses lignes marquées ne restent que si
//    la connexion est là, lot 4) ; chaque changement validé est une ligne d'ai_tro_savoir (genre fiche), qui passe
//    d'abord, l'historique est gardé, on revient à une version d'avant en la revalidant.
//  - LES LEÇONS : ce que le poste a appris (une règle, un fait, une erreur à ne plus faire), une ligne chacune.
//  - LA FORMATION CONTINUE, trois sources, toutes PROPOSÉES puis validées par le PDG au back office :
//      1. le PDG corrige Troop sur un sujet du poste → Troop propose la leçon (outil proposer_lecon) ;
//      2. le PDG écrit lui-même une leçon ou réécrit un champ de la fiche (validé d'office : c'est lui) ;
//      3. « Former le poste » (bouton) : Claude relit la fiche, les leçons et les dernières réponses du poste, et propose
//         des corrections de la fiche et des leçons (un appel, compté dans le budget du PDG).
//  - DANS LE PROMPT : quand une question est pour un poste (deviné dès la question), sa fiche et ses leçons partent dans le
//    contexte de cette question ; l'outil fiche_poste les donne quand Troop choisit lui-même un poste. Un consultant ou un
//    franchisé n'en reçoit que la partie métier (ni vision, ni sources du siège, ni leçons non partagées).
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_FICHE_CHAMPS = [
    'mission' => 'Mission',
    'responsabilites' => 'Responsabilités',
    // Ce qu'il sait faire (29/11/2026, Sam : « un tableau avec ce qu'il doit savoir faire : créer des posts suivant le design
    // system (= community manager), vérifier et adapter les posts, proposer des posts Facebook en fonction des campagnes
    // commerciales… ») : une ligne par savoir-faire — « - ce qu'il sait faire → avec quoi → bien fait quand ».
    'competences' => 'Ce qu\'il sait faire',
    'kpis' => 'KPI suivis et seuils',
    'sources' => 'Sources de données',
    'methode' => "Méthode d'analyse",
    'regles' => 'Règles métier et bonnes pratiques',
    'vision' => 'Vision : où {entreprise} veut aller',   // {entreprise} : le nom du client (tr_fiche_champs)
    'limites' => 'Limites : ce qu\'il ne fait pas, quand il passe la main',
    'ton' => 'Ton et format du compte rendu',
    // Son rapport (29/11/2026, Sam : « faire les rapports pour chaque poste ») : ce qu'il contient, où il le lit, son
    // graphique. Le sous-agent du rapport le suit (src/rapports.php) ; la formation continue l'améliore comme le reste.
    'rapport' => 'Son rapport : sections, données lues, graphique',
    // Ses points de contrôle (Sam : « structurer aussi : est-ce que leurs tâches et contrôles sont faits, est-ce qu'il y a
    // des posts, est-ce que… ») : des questions oui / non, vérifiées dans les données, magasin par magasin, en tête du rapport.
    'controles' => 'Ses points de contrôle (oui / non, magasin par magasin)',
    // Ses 5 humeurs (29/11/2026, Sam : « chaque poste a ses 5 humeurs ») : quand il est dans chacune — le bilan [[bilan:hN]]
    // qu'il donne, et le portrait de lui qui s'affiche (metiers/…_H1-tres-content … _H5-pas-content-du-tout).
    'humeur_1' => 'Humeur 1 · très content : quand',
    'humeur_2' => 'Humeur 2 · content : quand',
    'humeur_3' => 'Humeur 3 · neutre : quand',
    'humeur_4' => 'Humeur 4 · pas content : quand',
    'humeur_5' => 'Humeur 5 · pas content du tout : quand',
];
/** Ce qu'un consultant ou un franchisé reçoit de la fiche (le reste est au siège). */
const TR_FICHE_PARTAGEE = ['mission', 'responsabilites', 'competences', 'kpis', 'methode', 'regles', 'limites', 'ton', 'humeur_1', 'humeur_2', 'humeur_3', 'humeur_4', 'humeur_5'];

/** Le savoir d'un poste, ligne par ligne : genre fiche (un champ) ou leçon ; proposé, validé, refusé, remplacé, retiré. */
function tr_savoir(string $role, string $genre = '', array $statuts = ['valide']): array {
    $w = ['client_id = ?', 'poste = ?']; $p = [tr_client(), $role];
    if ($genre !== '') { $w[] = 'genre = ?'; $p[] = $genre; }
    if ($statuts) { $w[] = 'statut IN (' . implode(',', array_fill(0, count($statuts), '?')) . ')'; array_push($p, ...$statuts); }
    return tr_tous('SELECT * FROM ai_tro_savoir WHERE ' . implode(' AND ', $w) . ' ORDER BY id', $p);
}

/** Les champs de la fiche et leurs noms, le nom du client à la place de {entreprise} (lot 2, tâche 7). En français :
 *  c'est ce que Troop et les postes lisent. */
function tr_fiche_champs(): array { return array_map('tr_nommer', TR_FICHE_CHAMPS); }

/** Les mêmes noms au back office, dans la langue de la personne (lot 3) ; les clés ne changent pas. En français,
 *  tr_fiche_champs mot pour mot (un test le vérifie). */
function tr_fiche_champs_ecran(): array {
    return array_map('tr_nommer', [
        'mission' => tr_t('Mission'),
        'responsabilites' => tr_t('Responsabilités'),
        'competences' => tr_t('Ce qu\'il sait faire'),
        'kpis' => tr_t('KPI suivis et seuils'),
        'sources' => tr_t('Sources de données'),
        'methode' => tr_t('Méthode d\'analyse'),
        'regles' => tr_t('Règles métier et bonnes pratiques'),
        'vision' => tr_t('Vision : où {entreprise} veut aller'),
        'limites' => tr_t('Limites : ce qu\'il ne fait pas, quand il passe la main'),
        'ton' => tr_t('Ton et format du compte rendu'),
        'rapport' => tr_t('Son rapport : sections, données lues, graphique'),
        'controles' => tr_t('Ses points de contrôle (oui / non, magasin par magasin)'),
        'humeur_1' => tr_t('Humeur 1 · très content : quand'),
        'humeur_2' => tr_t('Humeur 2 · content : quand'),
        'humeur_3' => tr_t('Humeur 3 · neutre : quand'),
        'humeur_4' => tr_t('Humeur 4 · pas content : quand'),
        'humeur_5' => tr_t('Humeur 5 · pas content du tout : quand'),
    ]);
}

/** Les marques de la version 0 que ces champs d'un poste portent (pour ne lire que ces connexions-là). */
function tr_fiche_v0_marques(string $role, array $champs): array {
    return tr_postes_v0_marques(implode("\n", array_map(static fn($c) => (string) (TR_POSTES_V0[$role][$c] ?? ''), $champs)));
}

/** La version 0 d'une fiche chez le client courant : la version neutre (TR_POSTES_V0), ses lignes marquées gardées si la
 *  connexion est là (tr_fiche_v0). $actives : les connexions déjà lues ; null : chacune lue ici, une fois. */
function tr_fiche_defaut(string $role, ?array $actives = null): array {
    $actives ??= tr_postes_v0_actives(tr_fiche_v0_marques($role, array_keys(TR_FICHE_CHAMPS)));
    $f = [];
    foreach (array_keys(TR_FICHE_CHAMPS) as $k) $f[$k] = tr_fiche_v0($role, $k, $actives);
    return $f;
}

/** La fiche d'un poste : chaque champ à sa dernière version validée par le client, sinon sa version 0 (tr_fiche_v0), et
 *  le numéro de version. Seules les connexions dont la version 0 a besoin sont lues, chacune une fois. */
function tr_fiche(string $role, ?array $actives = null): array {
    $f = array_fill_keys(array_keys(TR_FICHE_CHAMPS), null);
    // {entreprise} devient le nom du client aussi dans une version validée (les fiches du client n°1, reprises au lot 5)
    foreach (tr_savoir($role, 'fiche') as $r) if (array_key_exists($r['champ'], $f)) $f[$r['champ']] = tr_nommer((string) $r['texte']);
    $v0 = array_keys(array_filter($f, 'is_null'));
    if ($v0) {
        $actives ??= tr_postes_v0_actives(tr_fiche_v0_marques($role, $v0));
        foreach ($v0 as $k) $f[$k] = tr_fiche_v0($role, $k, $actives);
    }
    $v = (int) tr_val("SELECT COUNT(*) FROM ai_tro_savoir WHERE client_id = ? AND poste = ? AND statut IN ('valide','remplace','retire')", [tr_client(), $role]);
    return ['champs' => $f, 'version' => $v];
}

/** Les leçons validées d'un poste (pour un consultant ou un franchisé : les partagées seulement). */
function tr_lecons(string $role, bool $partageesSeules = false): array {
    return array_values(array_filter(tr_savoir($role, 'lecon'), static fn($r) => !$partageesSeules || (int) $r['partage']));
}

/** Une proposition (ou une écriture directe du PDG, validée d'office). Rend son numéro. */
function tr_savoir_ajouter(string $role, string $genre, string $champ, string $texte, string $raison, string $source, ?int $question = null, bool $valider = false, bool $partage = false): int {
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException(tr_t('poste inconnu : %s', implode(', ', array_keys(TR_ROLES))));
    if (!in_array($genre, ['fiche', 'lecon'], true)) throw new InvalidArgumentException(tr_t('genre : fiche ou lecon'));
    if ($genre === 'fiche' && !isset(TR_FICHE_CHAMPS[$champ])) throw new InvalidArgumentException(tr_t('champ de fiche : %s', implode(', ', array_keys(TR_FICHE_CHAMPS))));
    $texte = trim(tr_sans_secret($texte));
    if ($texte === '' || mb_strlen($texte) > ($genre === 'fiche' ? 3000 : 600)) throw new InvalidArgumentException($genre === 'fiche' ? tr_t('texte de la fiche : 1 à 3000 caractères') : tr_t('leçon : 1 à 600 caractères, une seule idée'));
    $id = tr_inserer('ai_tro_savoir', ['poste' => $role, 'genre' => $genre, 'champ' => $genre === 'fiche' ? $champ : '', 'texte' => $texte,
        'raison' => mb_substr(trim($raison), 0, 500), 'source' => $source, 'statut' => 'propose', 'partage' => $partage ? 1 : 0,
        'question_id' => $question, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
    if ($valider) tr_savoir_valider($id);
    return $id;
}

/** Valider une proposition (le texte peut être retouché) ; pour un champ de fiche, l'ancienne version passe « remplacée ». */
function tr_savoir_valider(int $id, ?string $texte = null): void {
    $r = tr_un('SELECT * FROM ai_tro_savoir WHERE id = ? AND client_id = ?', [$id, tr_client()]);
    if (!$r) throw new InvalidArgumentException(tr_t('proposition inconnue'));
    if ($r['genre'] === 'fiche')
        tr_q("UPDATE ai_tro_savoir SET statut = 'remplace', maj = ? WHERE client_id = ? AND poste = ? AND genre = 'fiche' AND champ = ? AND statut = 'valide' AND id <> ?",
            [tr_maintenant(), tr_client(), $r['poste'], $r['champ'], $id]);
    $l = ['statut' => 'valide', 'maj' => tr_maintenant()];
    if ($texte !== null && trim($texte) !== '') $l['texte'] = trim(tr_sans_secret($texte));
    tr_maj('ai_tro_savoir', $id, $l);
}

function tr_savoir_statut(int $id, string $statut): void {
    if (!in_array($statut, ['refuse', 'retire'], true)) throw new InvalidArgumentException(tr_t('statut : refuse ou retire'));
    tr_q('UPDATE ai_tro_savoir SET statut = ?, maj = ? WHERE id = ? AND client_id = ?', [$statut, tr_maintenant(), $id, tr_client()]);
}

/** Revenir à une version d'un champ (une ligne de l'historique) : elle est recopiée et validée. */
function tr_savoir_revenir(int $id): int {
    $r = tr_un("SELECT * FROM ai_tro_savoir WHERE id = ? AND client_id = ? AND genre = 'fiche'", [$id, tr_client()]);
    if (!$r) throw new InvalidArgumentException(tr_t('version inconnue'));
    return tr_savoir_ajouter((string) $r['poste'], 'fiche', (string) $r['champ'], (string) $r['texte'], 'retour à la version #' . $id, 'pdg', null, true);
}

/** Remettre un champ à sa version du code (version 0). */
function tr_fiche_origine(string $role, string $champ): void {
    if (!isset(TR_FICHE_CHAMPS[$champ])) throw new InvalidArgumentException(tr_t('champ inconnu'));
    tr_q("UPDATE ai_tro_savoir SET statut = 'remplace', maj = ? WHERE client_id = ? AND poste = ? AND genre = 'fiche' AND champ = ? AND statut = 'valide'", [tr_maintenant(), tr_client(), $role, $champ]);
}

/** Les PDG valident-ils seuls ce qu'ils dictent ? (réglage du back office, non par défaut). */
function tr_formation_auto(): bool { return tr_reglage('formation.auto_valider', '0') === '1'; }

/**
 * Ce qui part dans le contexte d'une question pour ce poste : sa fiche et ses leçons. Un consultant ou un franchisé n'en
 * reçoit que la partie métier. Coupé à 6 000 caractères (29/11/2026 : avec « ce qu'il sait faire », 4 000 coupait ses leçons).
 */
function tr_fiche_texte(string $role, bool $pdg = true, bool $avecRapport = false): string {
    $roles = tr_roles(true);
    if (!isset($roles[$role])) return '';
    $f = tr_fiche($role);
    $l = ["Fiche du poste « {$roles[$role][0]} » (version {$f['version']}) — applique-la :"];
    foreach (tr_fiche_champs() as $k => $nom) {
        if (str_starts_with($k, 'humeur_') || (in_array($k, ['rapport', 'controles'], true) && !$avecRapport) || (!$pdg && !in_array($k, TR_FICHE_PARTAGEE, true))) continue;
        if (trim($f['champs'][$k] ?? '') !== '') $l[] = "## $nom\n" . trim($f['champs'][$k]);
    }
    $noms = tr_humeurs()['bilans'];
    $h = [];
    for ($n = 1; $n <= 5; $n++) if (trim($f['champs']["humeur_$n"] ?? '') !== '') $h[] = "- [[bilan:h$n]] {$noms[$n]} : " . trim($f['champs']["humeur_$n"]);
    if ($h) $l[] = "## Tes 5 humeurs dans ce poste (ton bilan [[bilan:hN]] suit les FAITS lus, et ton portrait avec)\n" . implode("\n", $h);
    $lecons = tr_lecons($role, !$pdg);
    if ($lecons) $l[] = "## Ce que ce poste a appris (prime sur la fiche si elles se contredisent)\n" . implode("\n", array_map(static fn($r) => '- ' . $r['texte'], $lecons));
    if ($pdg) $l[] = "Si le PDG te corrige ou t'apprend quelque chose sur ce métier, propose-le avec proposer_lecon (une leçon courte, une idée).";
    return tr_couper(implode("\n\n", $l), 6000);
}

/** Les chiffres de la formation, par poste, pour le back office. */
function tr_postes_formation(): array {
    $out = []; $actives = tr_postes_v0_actives();   // les connexions du client, lues une fois pour les 12 postes
    foreach (array_keys(TR_ROLES) as $id) {
        $f = tr_fiche($id, $actives);
        $out[$id] = ['fiche' => $f['champs'], 'version' => $f['version'],
            'defaut' => tr_fiche_defaut($id, $actives),   // la version 0 neutre, telle que ce client la reçoit
            'lecons' => tr_lecons($id),
            'propositions' => tr_savoir($id, '', ['propose']),
            'historique' => tr_tous("SELECT id, genre, champ, texte, raison, source, statut, cree, maj FROM ai_tro_savoir WHERE client_id = ? AND poste = ? AND statut <> 'propose' ORDER BY id DESC LIMIT 60", [tr_client(), $id]),
            'questions' => (int) tr_val('SELECT COUNT(*) FROM ai_tro_questions WHERE client_id = ? AND role = ?', [tr_client(), $id]),
            'revise_le' => (string) tr_reglage("formation.revise.$id", '')];
    }
    return $out;
}

/**
 * « Former le poste » : Claude relit la fiche, les leçons et les dernières réponses du poste, et PROPOSE des corrections
 * (rien n'est appliqué sans le PDG). Un appel, compté dans le budget du PDG (conversation « formation »). Rend le nombre
 * de propositions.
 */
function tr_poste_reviser(string $role): int {
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException(tr_t('poste inconnu'));
    if (tr_budget_niveau() >= 1) throw new InvalidArgumentException(tr_t('budget du jour presque épuisé : la formation attendra demain (ou remonte le plafond)'));
    $roles = tr_roles(true);
    $f = tr_fiche($role);
    $echanges = tr_tous("SELECT texte, parole, detail, humeur FROM ai_tro_questions WHERE client_id = ? AND role = ? AND statut = 'repondu' ORDER BY id DESC LIMIT 25", [tr_client(), $role]);
    $fiche = [];
    foreach (tr_fiche_champs() as $k => $nom) $fiche[] = "### $k ($nom)\n" . ($f['champs'][$k] ?? '');
    $sys = "RÉVISION DE POSTE. Tu es le formateur des postes de Troop, l'assistant du PDG de " . tr_client_nom() . ". "
        . "Tu améliores la fiche d'un poste et ses leçons, à partir de ce qu'il a réellement répondu. Tu ne proposes que ce qui rendrait ses réponses plus justes, plus utiles ou plus conformes à ce que le PDG attend ; rien d'inventé sur l'entreprise. "
        . "Réponds UNIQUEMENT par un objet JSON : {\"fiche\": {\"<champ>\": {\"texte\": \"le champ COMPLET réécrit\", \"raison\": \"pourquoi\"}}, \"lecons\": [{\"texte\": \"une leçon courte\", \"raison\": \"pourquoi\"}]}. "
        . "Champs possibles : " . implode(', ', array_keys(TR_FICHE_CHAMPS)) . ". Au plus 3 champs et 5 leçons ; rien si tout va bien.";
    $u = "Poste : {$roles[$role][0]} ($role), version {$f['version']}.\n\n# Fiche actuelle\n" . implode("\n\n", $fiche)
        . "\n\n# Leçons déjà apprises\n" . (implode("\n", array_map(static fn($r) => '- ' . $r['texte'], tr_lecons($role))) ?: '(aucune)')
        . "\n\n# Ses " . count($echanges) . " dernières réponses (question → réponse)\n"
        . (implode("\n\n", array_map(static fn($q) => '- Q : ' . mb_substr((string) $q['texte'], 0, 400) . "\n  R : " . mb_substr(trim($q['parole'] . "\n" . $q['detail']), 0, 900), $echanges)) ?: '(aucune encore : améliore la fiche d\'après le métier)');
    $conv = tr_conversation_creer('formation', $sys, 'sousagent');
    $msg = tr_claude_flux(['model' => tr_modele(), 'max_tokens' => 6000, 'system' => [['type' => 'text', 'text' => $sys]],
        'messages' => [['role' => 'user', 'content' => [['type' => 'text', 'text' => tr_couper($u, 60000)]]]], 'output_config' => ['effort' => 'medium']]);
    tr_message_ajouter((int) $conv['id'], 'user', [['type' => 'text', 'text' => 'révision du poste ' . $role]]);
    tr_message_ajouter((int) $conv['id'], 'assistant', $msg->content ?? [], (string) ($msg->model ?? ''), $msg->usage ?? null);
    $t = tr_texte((array) ($msg->content ?? []));
    $j = json_decode(preg_match('/\{.*\}/s', $t, $m) ? $m[0] : '', true);
    if (!is_array($j)) throw new TrRefusApi('la révision n\'a pas rendu de propositions lisibles', 0, 'illisible');   // dit au PDG (admin.php : 502)
    $n = 0;
    foreach (array_slice(is_array($j['fiche'] ?? null) ? $j['fiche'] : [], 0, 3, true) as $champ => $p) {
        if (!isset(TR_FICHE_CHAMPS[$champ]) || !is_array($p) || trim((string) ($p['texte'] ?? '')) === '') continue;
        if (trim((string) $p['texte']) === trim($f['champs'][$champ] ?? '')) continue;
        tr_savoir_ajouter($role, 'fiche', (string) $champ, (string) $p['texte'], (string) ($p['raison'] ?? ''), 'revision'); $n++;
    }
    foreach (array_slice(is_array($j['lecons'] ?? null) ? $j['lecons'] : [], 0, 5) as $p) {
        if (!is_array($p) || trim((string) ($p['texte'] ?? '')) === '') continue;
        try { tr_savoir_ajouter($role, 'lecon', '', (string) $p['texte'], (string) ($p['raison'] ?? ''), 'revision'); $n++; } catch (InvalidArgumentException $e) { /* trop longue : écartée */ }
    }
    tr_reglage_ecrire("formation.revise.$role", tr_maintenant());
    return $n;
}

/** Ce que sait faire un poste (sa fiche, champ « competences ») : [[savoir-faire, avec quoi, bien fait quand], …]. */
function tr_competences(string $role): array { return tr_competences_lire((string) (tr_fiche($role)['champs']['competences'] ?? '')); }

/** Un texte « Ce qu'il sait faire » en lignes : [[savoir-faire, avec quoi, bien fait quand], …]. Sans base. */
function tr_competences_lire(string $texte): array {
    $out = [];
    foreach (preg_split('/\R/u', $texte) as $l) {
        $l = trim((string) preg_replace('/^[-•*]\s*/u', '', trim($l)));
        if ($l === '') continue;
        $p = array_map('trim', explode('→', $l, 3));
        $out[] = array_pad($p, 3, '');
    }
    return $out;
}

/** Écrit le tableau « Ce qu'il sait faire » d'un poste : une nouvelle version de sa fiche, validée (ordre du PDG). */
function tr_competences_ecrire(string $role, array $lignes, ?int $question = null, string $raison = 'ordre du PDG'): void {
    $t = [];
    foreach ($lignes as $x) {
        $x = array_map(static fn($v) => trim(str_replace(['→', "\n", "\r"], ['->', ' ', ' '], (string) $v)), array_pad(array_values((array) $x), 3, ''));
        if ($x[0] === '') continue;
        $t[] = '- ' . $x[0] . ($x[1] !== '' || $x[2] !== '' ? ' → ' . $x[1] : '') . ($x[2] !== '' ? ' → ' . $x[2] : '');
    }
    if (!$t) throw new InvalidArgumentException('au moins un savoir-faire');
    tr_savoir_ajouter($role, 'fiche', 'competences', implode("\n", $t), $raison, 'pdg', $question, true);
}

/** Le tableau « Ce qu'il sait faire » d'un poste, pour Troop (outil poste_savoir_faire) : numéroté pour pouvoir le changer. */
function tr_competences_texte(string $role): string {
    $n = tr_roles(true)[$role][0] ?? $role;
    $l = "Ce que sait faire le poste « $n » :\n\n| # | Ce qu'il sait faire | Avec quoi | Bien fait quand |\n|---|---|---|---|\n";
    foreach (tr_competences($role) as $i => [$a, $b, $c]) $l .= '| ' . ($i + 1) . " | $a | $b | $c |\n";
    return $l;
}

/** Un ordre du PDG sur ce que sait faire un poste : ajouter, changer (numéro), retirer (numéro). */
function tr_competences_ordre(array $in, array $ctx = []): string {
    $role = (string) ($in['poste'] ?? ''); $action = (string) ($in['action'] ?? 'lire');
    if (!isset(TR_ROLES[$role])) throw new InvalidArgumentException('poste inconnu');
    if ($action === 'lire') return tr_competences_texte($role);
    $l = tr_competences($role); $n = (int) ($in['numero'] ?? 0);
    $ligne = [(string) ($in['savoir_faire'] ?? ''), (string) ($in['avec'] ?? ''), (string) ($in['bien_fait'] ?? '')];
    if ($action === 'ajouter') { if (trim($ligne[0]) === '') throw new InvalidArgumentException('le savoir-faire'); $l[] = $ligne; }
    elseif ($action === 'modifier' || $action === 'retirer') {
        if (!isset($l[$n - 1])) throw new InvalidArgumentException('le numéro de la ligne (de 1 à ' . count($l) . ')');
        if ($action === 'retirer') array_splice($l, $n - 1, 1);
        else foreach ($ligne as $k => $v) if (trim($v) !== '') $l[$n - 1][$k] = $v;
    } else throw new InvalidArgumentException('action : lire, ajouter, modifier, retirer');
    tr_competences_ecrire($role, $l, isset($ctx['question_id']) ? (int) $ctx['question_id'] : null);
    return ['ajouter' => 'Savoir-faire ajouté.', 'modifier' => "Ligne $n changée.", 'retirer' => "Ligne $n retirée."][$action] . "\n\n" . tr_competences_texte($role);
}
