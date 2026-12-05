<?php
// POST (corps : l'enregistrement audio du téléphone, Content-Type audio/…) → {texte} : la dictée par ElevenLabs Scribe.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    if (tr_methode() !== 'POST') { header('Allow: POST'); tr_erreur(tr_t('requête refusée'), 405); }   // la dictée coûte : POST seulement (A1)
    if (($_SERVER['HTTP_X_TROOPER'] ?? '') !== '1') tr_erreur(tr_t('requête refusée'), 403);
    $audio = (string) file_get_contents('php://input', false, null, 0, 25 * 1024 * 1024);
    try { tr_json(tr_el_transcrire($audio, (string) ($_SERVER['CONTENT_TYPE'] ?? 'audio/webm'))); }
    catch (TrRefusApi $e) { tr_erreur($e->getMessage(), $e->http >= 400 ? $e->http : 502); }
});
