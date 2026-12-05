<?php
// Le thème du client (lot 3 du socle, Task 6, src/theme.php).
//   GET            la feuille du thème (text/css : :root{…} et ses @font-face) du client de la session ; sans session, le
//                  thème Trooper par défaut (l'écran de connexion). Lue seulement : l'accès support la lit sans rien écrire.
//   GET ?json      {theme, defaut, client} : le thème du client, complet, le défaut et le nom du client (la section
//                  « Thème » du back office, l'en-tête de l'appli).
//   POST (le PDG)  {op: "enregistrer", theme: {…}} : vérifié, gardé ; ses fichiers qu'il ne nomme plus sont retirés.
//                  {op: "deposer", genre: "police"|"logo"|"icone", nom, donnees: "data:…;base64,…"} : un fichier rangé
//                  dans les données du client, vérifié avant (src/theme.php) ; rend {fichier[, famille, graisse]}.
//   Un refus de forme : 422, son message en clair ; un autre profil : 403 ; sans session : 401 ; l'accès support : 403.
//   Toute autre méthode (PUT, DELETE, PATCH, OPTIONS…) : 405, avec ou sans session (comme api/fichier.php).
require_once dirname(__DIR__, 2) . '/src/tout.php';   // tr_methode, avant _amorce.php : la méthode choisit la garde
$methode = tr_methode();
$lecture = in_array($methode, ['GET', 'HEAD'], true);
define('TR_THEME_SANS_SESSION', 1);
define($lecture || $methode !== 'POST' ? 'TR_SANS_GARDE' : 'TR_PDG_SEUL', 1);
require __DIR__ . '/_amorce.php';
if (!$lecture && $methode !== 'POST') { header('Allow: GET, HEAD, POST'); tr_erreur(tr_t('requête refusée'), 405); }

if ($lecture) {
    try { $t = tr_theme_courant(); }
    catch (Throwable $e) { error_log('trooper thème : ' . get_class($e) . ' : ' . tr_sans_secret($e->getMessage())); $t = TR_THEME_DEFAUT; }
    if (isset($_GET['json'])) tr_json(['theme' => $t, 'defaut' => TR_THEME_DEFAUT, 'client' => tr_client_fixe() ? (string) tr_client_ligne()['nom'] : '']);
    header('Content-Type: text/css; charset=utf-8');
    header('Cache-Control: private, no-cache');
    header('Vary: Cookie');
    echo tr_theme_css($t);
    exit;
}

$b = tr_entree();
try {
    switch ((string) ($b['op'] ?? '')) {
        case 'enregistrer':
            if (!is_array($b['theme'] ?? null)) throw new InvalidArgumentException(tr_t('thème absent'));
            tr_json(['ok' => true, 'theme' => tr_theme_enregistrer($b['theme'])]);
        case 'deposer':
            $texte = fn(string $k) => is_string($b[$k] ?? null) ? $b[$k] : '';
            tr_json(['ok' => true] + tr_theme_deposer($texte('genre'), $texte('nom'), $texte('donnees')));
        default:
            tr_erreur(tr_t('opération inconnue'), 400);
    }
} catch (InvalidArgumentException $e) {
    tr_erreur(tr_sans_secret($e->getMessage()), 422);
} catch (Throwable $e) {
    error_log('trooper thème : ' . get_class($e) . ' : ' . tr_sans_secret($e->getMessage()) . ' @ ' . $e->getFile() . ':' . $e->getLine());
    tr_erreur(tr_t('erreur du serveur'), 500);
}
