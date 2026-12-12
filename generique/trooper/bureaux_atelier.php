<?php
// ============================================================================
//  bureaux_atelier.php, ce que les écrans des bureaux partagent (12/12/2026) :
//  l'en-tête de l'assistant, la bulle de Troop, les 4 étapes en petits traits,
//  les dates courtes (« hier à 8 h 14 »), « lu il y a », une ligne de liste et
//  la page introuvable.
//
//  Les écrans reprennent la maquette validée (docs/trooper-assistant-commercial/,
//  écrans bx-bureaux, bx-demande, bx-siege, bx-relier, bx-relie, bx-connexion).
//  Trooper ne range aucune coordonnée : elles ne passent ici que pour être
//  affichées, lues en direct dans le cockpit. Chargé par pages/bureau*.php.
// ============================================================================
defined('TROOPER') || exit;
require_once __DIR__ . '/catalogue_atelier.php';

/** Un instant rangé (heure du serveur) dans le fuseau du client ; null s'il est vide. */
function tr_bx_dt(?string $v, array $f): ?DateTime {
    if ($v === null || $v === '') return null;
    try {
        $d = new DateTime($v, new DateTimeZone(date_default_timezone_get()));
        $d->setTimezone(new DateTimeZone((string) ($f['fuseau'] ?? '') !== '' ? (string) $f['fuseau'] : 'Europe/Paris'));
        return $d;
    } catch (Throwable $e) { return null; }
}

/** « 8 h 14 », avec des espaces insécables (« 8:14 » en pl, en, nl, par le dictionnaire). */
function tr_bx_heure(DateTime $d): string { return t("%s\u{A0}h\u{A0}%s", $d->format('G'), $d->format('i')); }

/** Le jour, court : « aujourd'hui », « hier » ou « le 9/12 ». */
function tr_bx_jour(?string $v, array $f, int $now): string {
    $d = tr_bx_dt($v, $f);
    if (!$d) return '';
    $auj = (clone $d)->setTimestamp($now)->format('Y-m-d');
    $hier = (clone $d)->setTimestamp($now - 86400)->format('Y-m-d');
    return match ($d->format('Y-m-d')) { $auj => t('aujourd\'hui'), $hier => t('hier'), default => t('le %s', $d->format('j/n')) };
}

/** Le jour et l'heure : « hier à 8 h 14 », « le 9/12 à 10 h 05 ». */
function tr_bx_quand(?string $v, array $f, int $now): string {
    $d = tr_bx_dt($v, $f);
    return $d ? t('%s à %s', tr_bx_jour($v, $f, $now), tr_bx_heure($d)) : '';
}

/** Une date courte, « 9/12 ». */
function tr_bx_date(?string $v, array $f): string { $d = tr_bx_dt($v, $f); return $d ? $d->format('j/n') : ''; }

/** Depuis combien de temps : « 26 h », « 40 min ». */
function tr_bx_duree(int $secondes): string {
    $m = max(0, intdiv($secondes, 60));
    return $m < 90 ? t("%d\u{A0}min", $m) : t("%d\u{A0}h", intdiv($m, 60));
}

/** Les 4 étapes en petits traits (Reçue, Contactée, Bureau créé, En ligne). */
function tr_bx_pas(int $n): string {
    $noms = [t('Reçue'), t('Contactée'), t('Bureau créé'), t('En ligne')];
    $lib = $n >= 1 ? t('%s, étape %d sur 4', $noms[min(4, $n) - 1], $n) : t('Arrêtée');
    $h = '<span class="bx-pas" role="img" aria-label="' . e($lib) . '">';
    for ($i = 1; $i <= 4; $i++) $h .= '<i' . ($i <= $n ? ' class="f"' : '') . '></i>';
    return $h . '</span>';
}

/** L'étiquette de la source : Meta ou Questionnaire. */
function tr_bx_source(string $source): string {
    return $source === 'meta' ? tr_tag(t('Meta'), 'info') : tr_tag(t('Questionnaire'));
}

/** Troop qui parle (la bulle de l'assistant commercial). */
function tr_bx_troop(string $html): string {
    return '<div class="dit"><span class="av" style="background-image:url(\'' . e(tr_ds('obrazy/postes/commercial-fr.svg')) . '\')" aria-hidden="true"></span><div class="bulle">' . $html . '</div></div>';
}

/** L'en-tête de l'assistant : le fil, l'illustration, le titre, son état et l'introduction. */
function tr_bx_tete(PDO $pdo, array $f, string $intro): string {
    $poste = wsm_ai_cat_poste($pdo, (int) $f['id']);
    $illu = tr_ds('obrazy/postes/commercial-fr.svg');
    $fil = $poste ? '<a href="' . e(tr_url('agent', ['id' => (int) $poste['id']])) . '">' . e(t('Mes agents')) . '</a>' : e(t('Mes agents'));
    return '<p class="fil">' . $fil . ' › ' . e(t('Commercial')) . '</p><div class="ac-tete">'
         . ($illu !== '' ? '<img class="illu" src="' . e($illu) . '" alt="" width="104">' : '')
         . '<div><div class="titre-ligne"><h1>' . e(t('Assistant commercial')) . '</h1>' . ($poste ? tr_etat_poste(wsm_ai_poste_etat($pdo, $f, $poste)) : '') . '</div>'
         . '<p class="intro">' . e($intro) . '</p></div></div>';
}

/** Quand le cockpit a été lu : [texte, en retard ?]. En retard : statut « erreur » ou plus de 30 minutes. */
function tr_bx_lu(?array $cx, int $now): array {
    $lu = wsm_ai_bureaux_instant($cx['lu_at'] ?? null);
    $retard = ($cx['statut'] ?? '') === 'erreur' || $lu === null || $now - $lu > 1800;
    $txt = $lu === null ? t('pas encore') : ($now - $lu < 60 ? t('à l\'instant') : t('il y a %s', tr_bx_duree($now - $lu)));
    return [$txt, $retard];
}

/** La valeur « Lu » des cartes : verte, ou orange quand la lecture est en retard. */
function tr_bx_lu_html(?array $cx, int $now): string {
    [$txt, $retard] = tr_bx_lu($cx, $now);
    return '<b class="lu ' . ($retard ? 'retard' : 'c-ok') . '">' . e($txt) . '</b>';
}

/** La prochaine lecture : « dans 9 min », « bientôt ». */
function tr_bx_prochaine(?array $cx, int $now): string {
    $p = wsm_ai_bureaux_instant($cx['prochain_at'] ?? null);
    return $p === null || $p <= $now ? t('bientôt') : t('dans %s', tr_bx_duree($p - $now + 59));
}

/** Le nom à montrer d'une demande. */
function tr_bx_nom(array $r): string {
    $n = trim((string) ($r['entreprise'] ?? ''));
    return $n !== '' ? $n : t('Sans nom de société');
}

/** Une adresse https du cockpit (lien TF Buddy, dashboard) ; '' sinon : jamais de javascript: ni de http. */
function tr_bx_https(string $u): string {
    return preg_match('#^https://[^\s"<>]+$#i', $u) ? $u : '';
}

/** Le lien vers une demande. */
function tr_bx_url(array $r): string {
    return tr_url('bureau', ['source' => (string) $r['source'], 'id' => (string) $r['ext_id']]);
}

/** Une ligne de la liste du franchisé : le nom, la source, les étapes, où elle en est, « Ouvrir ». */
function tr_bx_li(array $r, string $groupe, array $f, int $now): string {
    $meta = $r['source'] === 'meta';
    $etape = (int) ($r['etape'] ?? wsm_ai_bureaux_etape($r));
    if ($groupe === 'en_ligne') {
        $depuis = tr_bx_date((string) ($r['connecte_at'] ?: ($r['traite_at'] ?? '')), $f);
        return '<li><div class="txt"><b>' . e(tr_bx_nom($r) . ', ' . ($r['magasin_nom'] ?? '')) . '</b><small class="c-ok">'
             . e($depuis !== '' ? t('En ligne depuis le %s', $depuis) : t('En ligne')) . '</small></div></li>';
    }
    if ($groupe === 'hors_zone') {
        // Hors zone (R7 amendée, 12/12/2026) : à lire seulement ; ni étapes, ni action, « Ouvrir » pour la lire.
        return '<li class="bx-li"><div class="txt"><b>' . e(tr_bx_nom($r) . ', ' . ($r['magasin_nom'] ?? '')) . '</b><small class="bx-ligne">' . tr_bx_source((string) $r['source'])
             . ' <span>' . e(t('reçue %s', tr_bx_quand((string) $r['recu_at'], $f, $now))) . ((string) $r['cp'] !== '' ? ' · ' . e((string) $r['cp']) : '') . '</span></small></div>'
             . '<a class="btn" href="' . e(tr_bx_url($r)) . '">' . e(t('Ouvrir')) . '</a></li>';
    }
    if ($groupe === 'a_traiter') {
        $titre = tr_bx_nom($r) . ((string) $r['cp'] !== '' ? ', ' . $r['cp'] : '');
        $etat = e(t('reçue %s', tr_bx_quand((string) $r['recu_at'], $f, $now)));
        if ($meta) {
            $depuis = wsm_ai_bureaux_instant($r['envoye_at'] ?? null) ?? wsm_ai_bureaux_instant($r['recu_at'] ?? null) ?? $now;
            $msg = empty($r['vu_at']) ? t('pas vue depuis %s', tr_bx_duree($now - $depuis)) : t('vue, pas encore contactée');
            $etat .= ' <span class="' . (!empty($r['en_retard']) ? 'c-amb' : '') . '">' . e($msg) . '</span>';
        } else {
            $etat .= ' · ' . e(($r['statut'] ?? '') === 'reprise' ? t('à reprendre') : t('à valider'));
        }
    } else {
        $titre = tr_bx_nom($r) . ', ' . ($r['magasin_nom'] ?? '');
        if ($etape === 2) $etat = e(($d = tr_bx_date($r['contacte_at'] ?? null, $f)) !== '' ? t('contactée le %s', $d) : t('contactée'));
        else {
            $d = tr_bx_date($r['traite_at'] ?? null, $f);
            $etat = e($d !== '' ? t('bureau créé le %s', $d) : t('bureau créé'));
            if ($meta) $etat .= e(t(', pas encore connecté'));
        }
    }
    return '<li class="bx-li"><div class="txt"><b>' . e($titre) . '</b><small class="bx-ligne">' . tr_bx_source((string) $r['source']) . ' ' . tr_bx_pas($etape) . ' <span>' . $etat . '</span></small></div>'
         . '<a class="btn" href="' . e(tr_bx_url($r)) . '">' . e(t('Ouvrir')) . '</a></li>';
}

/**
 * Les groupes d'une vue de magasins (wsm_ai_bureaux_franchise) : À traiter, En cours, En ligne, puis Hors zone s'il y en a
 * (12/12/2026). Le franchisé et le siège les partagent ; $filtre est le choix du magasin, posé dans l'en-tête d'À traiter.
 */
function tr_bx_groupes(array $vf, array $f, int $now, string $filtre = ''): string {
    $liste = function (string $g) use ($vf, $f, $now): string {
        $h = '';
        foreach ($vf[$g] as $r) $h .= tr_bx_li($r, $g, $f, $now);
        return '<ul class="afaire">' . $h . '</ul>';
    };
    $h = '<section class="carte" id="a-traiter"><div class="entete-carte"><h2>' . e(t('À traiter')) . '</h2>' . $filtre . '</div>';
    foreach ($vf['sans_correspondance'] as $nomSans) {
        $h .= '<p class="bx-sans">' . tr_tag(t('Pas relié au cockpit'), 'warn') . ' ' . e(t('%s ne reçoit rien tant que le siège ne l\'a pas relié au cockpit.', $nomSans)) . '</p>';
    }
    $h .= ($vf['a_traiter'] ? $liste('a_traiter') : '<p class="doux">' . e(t('Aucune demande à traiter.')) . '</p>') . '</section>';
    $h .= '<section class="carte" id="en-cours"><h2>' . e(t('En cours')) . '</h2>'
        . ($vf['en_cours'] ? $liste('en_cours') : '<p class="doux">' . e(t('Aucune demande en cours.')) . '</p>') . '</section>';
    $h .= '<section class="carte" id="en-ligne"><div class="entete-carte"><h2>' . e(t('En ligne')) . '</h2><span class="doux petit">' . e(t('30 derniers jours')) . '</span></div>'
        . ($vf['en_ligne'] ? $liste('en_ligne') : '<p class="doux">' . e(t('Aucun bureau en ligne ces 30 derniers jours.')) . '</p>') . '</section>';
    if ($vf['hors_zone']) {
        $h .= '<section class="carte" id="hors-zone"><div class="entete-carte"><h2>' . e(t('Hors zone')) . '</h2><span class="doux petit">' . e(t('à lire seulement')) . '</span></div>'
            . $liste('hors_zone') . '</section>';
    }
    return $h;
}

/** Une ligne « À relier » du siège : le nom, le motif du cockpit, « Relier ». */
function tr_bx_li_relier(array $r, array $f, int $now): string {
    $titre = tr_bx_nom($r) . ((string) $r['cp'] !== '' ? ', ' . $r['cp'] : '');
    $motif = trim((string) $r['motif']) !== '' ? (string) $r['motif'] : t('sans magasin');
    return '<li class="bx-li"><div class="txt"><b>' . e($titre) . '</b><small class="bx-ligne">' . tr_bx_source('meta') . ' <span>'
         . e(t('reçue %s', tr_bx_jour((string) $r['recu_at'], $f, $now))) . ' · <span class="c-amb">' . e($motif) . '</span></span></small></div>'
         . '<a class="btn" href="' . e(tr_bx_url($r)) . '">' . e(t('Relier')) . '</a></li>';
}

/** Une demande qui ne peut pas s'ouvrir : 404, la même page qu'un numéro inexistant, sans appel au cockpit. */
function tr_bx_introuvable(PDO $pdo, array $ctx): never {
    http_response_code(404);
    tr_head(t('Demande introuvable'), $ctx, 'mes-agents', ['css' => ['bureaux.css']]);
    echo tr_cat_onglets($pdo, $ctx, 'bureaux');
    echo tr_vide(t('Demande introuvable'), t('Cette demande n\'existe pas, ou elle n\'est pas à l\'un de vos magasins.'), tr_url('bureaux'), t('Les bureaux'));
    tr_foot();
    exit;
}
