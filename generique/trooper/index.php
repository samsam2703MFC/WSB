<?php
// ============================================================================
//  index.php, l'aiguillage de l'espace client Trooper : ?p=<page>.
//
//  Pages publiques : connexion, essai, lien (ouverture d'un lien reçu par
//  e-mail), rejoindre (invitation à rejoindre une marque). Toutes les autres exigent une session ET une entreprise choisie.
//  Les pages vivent dans pages/ (fermé au web) et ne sont jamais appelées
//  directement.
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

const TR_PUBLIQUES = ['connexion', 'essai', 'lien', 'sortie', 'rejoindre'];
const TR_PAGES = ['connexion', 'essai', 'lien', 'sortie', 'rejoindre', 'choisir',
                  'accueil', 'mes-agents', 'agent', 'taches', 'tache', 'validations', 'automatisations',
                  'admin', 'entreprise', 'marque', 'magasins', 'agents', 'poste', 'connaissances', 'connexions', 'equipe', 'conso', 'abonnement', 'confidentialite', 'export'];

$p = (string) ($_GET['p'] ?? '');
$ctx = tr_ctx();
$connecte = $ctx['email'] !== '' || $ctx['support'] !== null;

if ($p === '') $p = !$connecte ? 'connexion' : ($ctx['firma'] ? 'accueil' : 'choisir');
if (!in_array($p, TR_PAGES, true)) { http_response_code(404); $p = $connecte && $ctx['firma'] ? 'accueil' : 'connexion'; }

if (!in_array($p, TR_PUBLIQUES, true)) {
    if (!$connecte) tr_aller('connexion', [], t('Connectez-vous pour continuer.'), 'info');
    if ($p !== 'choisir' && !$ctx['firma']) tr_aller('choisir');
}

if (tr_post()) {
    if (!tr_csrf_ok()) { http_response_code(400); tr_aller($p === 'lien' ? 'connexion' : $p, $p === 'rejoindre' ? ['i' => (string) ($_GET['i'] ?? '')] : [], t('La page a expiré : recommencez.'), 'err'); }
    // L'accès support ne modifie RIEN : seule la sortie est permise.
    if ($ctx['support'] !== null && $p !== 'sortie') tr_aller($p, array_diff_key($_GET, ['p' => 1]), t('Accès support : lecture seule.'), 'err');
}

require __DIR__ . '/pages/' . $p . '.php';
