<?php
// La voix ElevenLabs.  GET ?op=etat : réglée ou non ; GET ?op=voix : les voix du compte ;
// POST {texte, mode} : l'audio (mp3 en base64) et le minutage de chaque caractère.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $in = tr_entree();
    try {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') tr_json(tr_el_dire((string) ($in['texte'] ?? ''), (string) ($in['mode'] ?? 'parle')));
        if (($in['op'] ?? '') === 'voix') tr_json(['voix' => tr_el_voix()]);
        [$cle] = tr_cle_elevenlabs();   // la clé de la plateforme (lot 3) : là ou non, ni sa fin ni sa source
        tr_json(['cle' => $cle !== '', 'source' => '', 'voix' => (string) tr_reglage('voix.elevenlabs_voix', ''),
            'modele' => (string) tr_reglage('voix.elevenlabs_modele', TR_EL_MODELE_DEFAUT), 'moteur' => (string) tr_reglage('voix.moteur', 'elevenlabs')]);
    } catch (TrRefusApi $e) { tr_erreur($e->getMessage(), $e->http >= 400 ? $e->http : 502); }
    catch (InvalidArgumentException $e) { tr_erreur($e->getMessage()); }
});
