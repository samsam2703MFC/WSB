<?php
// ============================================================================
//  index.php, l'aiguillage de l'espace client Trooper : ?p=<page>.
//
//  Pages publiques : connexion, essai, lien (ouverture d'un lien reçu par
//  e-mail), rejoindre (invitation à rejoindre une marque). Toutes les autres exigent une session ET une entreprise choisie.
//  Les pages vivent dans pages/ (fermé au web) et ne sont jamais appelées
//  directement. La page « envoi » répond en JSON (envoi en morceaux, POST). La page « media » rend un fichier, pas du HTML : elle ne
//  passe jamais par tr_head() et sort d'elle-même.
// ============================================================================
declare(strict_types=1);

require __DIR__ . '/lib.php';
header('X-Frame-Options: DENY');
header("Content-Security-Policy: frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

tr_session();
tr_langue_init();
$pdo = tr_pdo();

if (!wsm_ai_wlaczone($pdo)) {
    http_response_code(503);
    tr_head(t('Indisponible'), ['firma' => null, 'membre' => null, 'support' => null, 'email' => '', 'firmy' => []], '');
    echo tr_vide(t('Espace Trooper indisponible'), t('Ce service n\'est pas ouvert sur cette boutique pour le moment.'));
    tr_foot();
    exit;
}

const TR_PUBLIQUES = ['connexion', 'essai', 'lien', 'sortie', 'rejoindre', 'code', 'stop'];
const TR_PAGES = ['connexion', 'essai', 'lien', 'sortie', 'rejoindre', 'code', 'stop', 'portable', 'choisir',
                  'accueil', 'mes-agents', 'agent', 'taches', 'tache', 'validations', 'automatisations',
                  'admin', 'entreprise', 'marque', 'mediatheque', 'media', 'magasins', 'agents', 'poste', 'connaissances', 'connexions', 'equipe', 'conso', 'recharge', 'abonnement', 'confidentialite', 'export', 'envoi', 'contacts',
                  'catalogues', 'catalogue', 'catalogue-charte', 'catalogue-imprimer', 'produits', 'devis', 'devis-atelier', 'devis-regles', 'devis-imprimer',
                  'bureaux', 'bureau'];

$p = is_string($_GET['p'] ?? null) ? $_GET['p'] : '';
$ctx = tr_ctx();
$connecte = $ctx['email'] !== '' || $ctx['support'] !== null;

// L'envoi en morceaux répond en JSON : ses refus (session, jeton, droits) sont des codes HTTP, jamais des redirections.
if ($p === 'envoi') { require __DIR__ . '/pages/envoi.php'; exit; }

// Une session ouverte par un lien e-mail, le SMS actif : rien d'autre que « portable » et la sortie (et les pages publiques).
// Pendant une panne récente de SMSAPI (marqueur de moins de 30 min, relu à chaque requête), le lien e-mail ouvre l'espace.
$sessionEmail = $connecte && $ctx['support'] === null && $ctx['tel'] === '' && wsm_ai_sms_porte($pdo);
if ($p === '') $p = !$connecte ? 'connexion' : ($sessionEmail ? 'portable' : ($ctx['firma'] ? 'accueil' : 'choisir'));
if (!in_array($p, TR_PAGES, true)) { http_response_code(404); $p = $connecte && $ctx['firma'] ? 'accueil' : 'connexion'; }

if (!in_array($p, TR_PUBLIQUES, true)) {
    if (!$connecte) tr_aller('connexion', [], t('Connectez-vous pour continuer.'), 'info');
    if ($sessionEmail && $p !== 'portable') tr_aller('portable');
    if ($p !== 'choisir' && $p !== 'portable' && !$ctx['firma']) tr_aller('choisir');
}

if (tr_post()) {
    // Un envoi plus lourd que ce que PHP accepte arrive VIDE (ni champs ni jeton) : le dire, plutôt que « la page a expiré ».
    if (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) tr_aller($p, [], t('L\'envoi est trop lourd pour le serveur : choisissez un fichier plus léger.'), 'err');
    $garder = in_array($p, ['rejoindre', 'essai'], true) && is_string($_GET['i'] ?? null) && $_GET['i'] !== '' ? ['i' => $_GET['i']] : [];
    if (!tr_csrf_ok()) { http_response_code(400); tr_aller($p === 'lien' ? 'connexion' : $p, $p === 'stop' && is_string($_GET['c'] ?? null) ? ['c' => $_GET['c']] : $garder, t('La page a expiré : recommencez.'), 'err'); }
    // L'accès support ne modifie RIEN : seule la sortie est permise.
    if ($ctx['support'] !== null && $p !== 'sortie') tr_aller($p, array_diff_key($_GET, ['p' => 1]), t('Accès support : lecture seule.'), 'err');
}

require __DIR__ . '/pages/' . $p . '.php';
