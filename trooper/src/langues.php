<?php
// ============================================================================
//  Trooper — les quatre langues de l'écran (lot 3 du socle, Task 4) : fr (la source), pl, en, nl. Le texte français est
//  la clé, ses valeurs passent par %s et %d ; les dictionnaires sont lang/<langue>.php, et l'écran lit les siens dans
//  public/lang/<langue>.json (produits par bin/textes.php). Troop, lui, parle et écoute toujours en français (le réglage
//  « langue », fr-FR, est celui de sa reconnaissance vocale, pas celui de l'écran).
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les langues de Trooper (spec 5.2), chacune nommée dans sa propre langue : celle de l'écran d'une personne, la langue
 *  par défaut d'un client. */
const TR_LANGUES = ['fr' => 'Français', 'pl' => 'Polski', 'en' => 'English', 'nl' => 'Nederlands'];

/** Un même mot français qui se traduit de deux façons (« Nom » d'une société, « Nom » d'une personne : « Nazwa »,
 *  « Imię i nazwisko ») : la clé porte son contexte devant, séparé par ce caractère (comme msgctxt de gettext),
 *  « personne\x04Nom » ; le français affiché est ce qui suit. */
const TR_CONTEXTE = "\x04";

/** Le cookie de la langue choisie avant la connexion (les liens FR PL EN NL, posé par public/i18n.js). */
const TR_COOKIE_LANGUE = 'trooper_langue';

/**
 * La langue de l'écran. Une personne connectée : la sienne (ai_tro_personnes.langue), sinon celle de son client
 * (ai_tro_clients.langue_defaut), sinon fr. Sans personne connectée (la page de connexion, la console de l'exploitant,
 * qui n'a pas de langue en base) : le cookie trooper_langue, sinon Accept-Language parmi les quatre, sinon fr.
 * Ne fait que lire (l'accès support n'écrit rien, même par un GET).
 */
function tr_langue(): string {
    $forcee = $GLOBALS['TR_LANGUE_FORCEE'] ?? null;
    if (is_string($forcee) && isset(TR_LANGUES[$forcee])) return $forcee;
    if (!defined('TR_CONSOLE') && tr_client_fixe()) {
        $moi = $GLOBALS['TR_MOI'] ?? null;
        $l = is_array($moi) ? (string) ($moi['langue'] ?? '') : '';
        if (isset(TR_LANGUES[$l])) return $l;
        $l = (string) (tr_client_ligne()['langue_defaut'] ?? '');
        return isset(TR_LANGUES[$l]) ? $l : 'fr';
    }
    return tr_langue_avant_connexion();
}

/** Avant la connexion : le cookie trooper_langue s'il nomme l'une des quatre, sinon la première des quatre que le
 *  navigateur demande (Accept-Language, par ordre de préférence q), sinon fr. */
function tr_langue_avant_connexion(): string {
    $c = (string) ($_COOKIE[TR_COOKIE_LANGUE] ?? '');
    if (isset(TR_LANGUES[$c])) return $c;
    return tr_langue_du_navigateur((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
}

/** La langue la plus demandée par un en-tête Accept-Language (« pl-PL,pl;q=0.9,en;q=0.8 ») parmi les quatre, sinon fr. */
function tr_langue_du_navigateur(string $entete): string {
    $choix = [];
    foreach (explode(',', substr($entete, 0, 400)) as $i => $morceau) {
        $parts = explode(';', trim($morceau));
        $l = strtolower(substr(trim($parts[0]), 0, 2));
        $q = 1.0;
        foreach (array_slice($parts, 1) as $p) if (preg_match('/^\s*q\s*=\s*([01](?:\.\d{0,3})?)\s*$/', $p, $m)) $q = (float) $m[1];
        if ($q > 0 && isset(TR_LANGUES[$l])) $choix[] = [$q, -$i, $l];
    }
    if (!$choix) return 'fr';
    rsort($choix);
    return $choix[0][2];
}

/** Le dictionnaire d'une langue (lang/<langue>.php : texte français => traduction) ; fr n'en a pas. */
function tr_dico(string $langue): array {
    static $dicos = [];
    if ($langue === 'fr' || !isset(TR_LANGUES[$langue])) return [];
    if (!isset($dicos[$langue])) {
        $f = dirname(__DIR__) . "/lang/$langue.php";
        $d = is_file($f) ? include $f : [];
        $dicos[$langue] = is_array($d) ? $d : [];
    }
    return $dicos[$langue];
}

/**
 * Un texte de l'écran dans la langue de l'écran (tr_langue) : sa traduction, ou le français si elle manque (jamais une
 * clé vide). Avec des valeurs, sprintf (%s, %d ; %% pour un % du texte) ; une traduction mal formée retombe sur le
 * français. bin/textes.php relève chaque tr_t('…') : le texte s'écrit en toutes lettres (ou par une constante const).
 */
function tr_t(string $fr, string|int|float ...$valeurs): string {
    $texte = (string) (tr_dico(tr_langue())[$fr] ?? '');
    $fr = tr_sans_contexte($fr);
    if ($texte === '') $texte = $fr;
    if (!$valeurs) return $texte;
    foreach ([$texte, $fr] as $modele) {
        try { return vsprintf($modele, $valeurs); } catch (ValueError|ArgumentCountError) {}
    }
    return $fr;
}

/** Le texte français d'une clé, sans son contexte (TR_CONTEXTE). */
function tr_sans_contexte(string $cle): string {
    $p = strpos($cle, TR_CONTEXTE);
    return $p === false ? $cle : substr($cle, $p + 1);
}

/** $f dans une langue donnée (les tests ; un texte écrit pour une autre personne) ; la langue d'avant revient ensuite. */
function tr_dans_langue(string $langue, callable $f): mixed {
    if (!isset(TR_LANGUES[$langue])) throw new InvalidArgumentException("langue inconnue : $langue");
    $avant = $GLOBALS['TR_LANGUE_FORCEE'] ?? null;
    $GLOBALS['TR_LANGUE_FORCEE'] = $langue;
    try { return $f(); }
    finally { $GLOBALS['TR_LANGUE_FORCEE'] = $avant; }
}

/** À l'ouverture d'une session (le bon code, le compte choisi ; tr_session_ouvrir) : la personne qui n'a pas encore de
 *  langue en base prend celle qu'elle a choisie avant d'entrer, par les liens FR PL EN NL (le cookie trooper_langue,
 *  T4-6). Une langue déjà en base reste ; Accept-Language n'est jamais enregistré (ce n'est pas un choix) ; l'accès
 *  support n'ouvre pas sa session par ici et n'écrit rien. */
function tr_langue_retenir_a_l_entree(): void {
    $choisie = (string) ($_COOKIE[TR_COOKIE_LANGUE] ?? '');
    $moi = $GLOBALS['TR_MOI'] ?? null;
    if (!isset(TR_LANGUES[$choisie]) || !is_array($moi) || (string) ($moi['langue'] ?? '') !== '') return;
    if (!empty($GLOBALS['TR_SESSION']['support'])) return;
    tr_langue_personne_ecrire($choisie);
}

/** La personne connectée choisit sa langue (Réglages, « Langue ») : l'une des quatre, sinon 400. Elle seule, dans son
 *  client (tr_maj) ; l'accès support est refusé avant d'arriver ici (tr_entree, 403). */
function tr_langue_personne_ecrire(string $langue): void {
    if (!isset(TR_LANGUES[$langue])) throw new InvalidArgumentException(tr_t('Langue : Français, Polski, English ou Nederlands.'), 400);
    $moi = $GLOBALS['TR_MOI'] ?? null;
    if (!is_array($moi)) throw new LogicException('aucune personne connectée');
    tr_maj('ai_tro_personnes', (int) $moi['id'], ['langue' => $langue, 'maj' => tr_maintenant()]);
    $moi['langue'] = $langue;
    tr_moi_poser($moi);
}
