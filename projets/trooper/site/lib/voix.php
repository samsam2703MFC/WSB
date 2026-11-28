<?php
// ============================================================================
//  Trooper — la voix ElevenLabs (28/11/2026, Sam : « est-ce qu'on peut avoir de
//  meilleurs modèles vocaux ? » → ElevenLabs).
//
//  Le texte part du serveur (la clé ne va jamais au téléphone), avec le minutage
//  de chaque caractère (« with-timestamps ») : la page cale la bouche du robot
//  dessus et ajoute l'effet robot de dessin animé (Web Audio). Sans clé ou en
//  panne, la page reprend la voix du navigateur.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_EL_URL = 'https://api.elevenlabs.io';
const TR_EL_MODELE_DEFAUT = 'eleven_multilingual_v2';

function tr_el_url(): string { return rtrim((string) (getenv('TROOPER_ELEVENLABS_URL') ?: TR_EL_URL), '/'); }

/** [clé, d'où elle vient] : la roue de Troop, puis erp_cles (`elevenlabs_api_key`), puis ELEVENLABS_API_KEY. */
function tr_cle_elevenlabs(): array {
    $v = trim((string) tr_reglage('voix.elevenlabs_cle', ''));
    if ($v !== '') return [$v, 'réglage de Troop'];
    if (tr_cockpit()) {
        $v = trim(erpCle('elevenlabs_api_key'));
        if ($v !== '') return [$v, 'erp_cles (elevenlabs_api_key)'];
    }
    $v = trim((string) getenv('ELEVENLABS_API_KEY'));
    return $v !== '' ? [$v, 'variable ELEVENLABS_API_KEY'] : ['', ''];
}

/** Un appel à ElevenLabs : [code HTTP, JSON décodé ou null, corps brut]. */
function tr_elevenlabs(string $methode, string $chemin, ?array $corps = null, array $query = []): array {
    [$cle] = tr_cle_elevenlabs();
    if ($cle === '') throw new TrRefusApi('aucune clé ElevenLabs : roue → Voix', 401, 'cle');
    $ch = curl_init(tr_el_url() . $chemin . ($query ? '?' . http_build_query($query) : ''));
    $h = ['xi-api-key: ' . $cle, 'Accept: application/json'];
    if ($corps !== null) $h[] = 'Content-Type: application/json';
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 10]);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps, JSON_UNESCAPED_UNICODE));
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new TrRefusApi('ElevenLabs injoignable : ' . $err, 0, 'reseau');
    return [$code, json_decode((string) $r, true), (string) $r];
}

/** Le ton de chaque volume : plus il monte, plus la voix est expressive et moins elle est stable. */
const TR_EL_MODES = [
    'chuchote' => ['stability' => 0.65, 'similarity_boost' => 0.8, 'style' => 0.10],
    'parle'    => ['stability' => 0.45, 'similarity_boost' => 0.8, 'style' => 0.35],
    'crie'     => ['stability' => 0.30, 'similarity_boost' => 0.8, 'style' => 0.65],
    'hurle'    => ['stability' => 0.22, 'similarity_boost' => 0.8, 'style' => 0.85],
];

/** Dit un texte : ['audio' => base64 (mp3), 'alignement' => {characters, character_start_times_seconds, …}]. */
function tr_el_dire(string $texte, string $mode = 'parle'): array {
    $texte = trim(mb_substr($texte, 0, 2500));
    if ($texte === '') throw new InvalidArgumentException('rien à dire');
    $voix = (string) tr_reglage('voix.elevenlabs_voix', '');
    if ($voix === '') throw new TrRefusApi('aucune voix ElevenLabs choisie : roue → Voix', 400, 'voix');
    $vs = (TR_EL_MODES[$mode] ?? TR_EL_MODES['parle']) + ['use_speaker_boost' => true];
    [$code, $j, $brut] = tr_elevenlabs('POST', '/v1/text-to-speech/' . rawurlencode($voix) . '/with-timestamps',
        ['text' => $texte, 'model_id' => (string) tr_reglage('voix.elevenlabs_modele', TR_EL_MODELE_DEFAUT), 'voice_settings' => $vs],
        ['output_format' => 'mp3_44100_128']);
    if ($code !== 200 || !is_array($j) || empty($j['audio_base64'])) {
        $msg = is_array($j) ? (string) ($j['detail']['message'] ?? $j['detail'] ?? $j['message'] ?? '') : '';
        throw new TrRefusApi('ElevenLabs : HTTP ' . $code . ($msg !== '' ? ' — ' . tr_sans_secret(is_string($msg) ? $msg : json_encode($msg)) : ''), $code, 'voix');
    }
    return ['audio' => (string) $j['audio_base64'], 'alignement' => $j['alignment'] ?? $j['normalized_alignment'] ?? null];
}

/** Les voix du compte (pour la roue). */
function tr_el_voix(): array {
    [$code, $j] = tr_elevenlabs('GET', '/v1/voices');
    if ($code !== 200 || !is_array($j)) throw new TrRefusApi('ElevenLabs : HTTP ' . $code, $code, 'voix');
    $out = [];
    foreach ((array) ($j['voices'] ?? []) as $v) {
        $l = (array) ($v['labels'] ?? []);
        $out[] = ['id' => (string) $v['voice_id'], 'nom' => (string) $v['name'], 'categorie' => (string) ($v['category'] ?? ''),
            'details' => trim(implode(', ', array_filter([$l['gender'] ?? '', $l['accent'] ?? '', $l['age'] ?? '', $l['description'] ?? $l['descriptive'] ?? '']))) ];
    }
    return $out;
}
