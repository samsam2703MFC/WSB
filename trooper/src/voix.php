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
const TR_EL_MODELE_DEFAUT = 'eleven_flash_v2_5';   // 28/11/2026 : Flash, deux fois plus rapide (mesuré : 0,3 s contre 0,6 s)

function tr_el_url(): string { return rtrim((string) (getenv('TROOPER_ELEVENLABS_URL') ?: TR_EL_URL), '/'); }

/** [clé, d'où elle vient] : la clé de la plateforme (voix.elevenlabs_cle, client 0), puis ELEVENLABS_API_KEY. */
function tr_cle_elevenlabs(): array {
    $v = trim((string) tr_plateforme_reglage('voix.elevenlabs_cle', ''));
    if ($v !== '') return [$v, 'réglage de Troop'];
    $v = trim((string) getenv('ELEVENLABS_API_KEY'));
    return $v !== '' ? [$v, 'variable ELEVENLABS_API_KEY'] : ['', ''];
}

/** Un appel à ElevenLabs : [code HTTP, JSON décodé ou null, corps brut]. */
function tr_elevenlabs(string $methode, string $chemin, ?array $corps = null, array $query = []): array {
    [$cle] = tr_cle_elevenlabs();
    if ($cle === '') throw new TrRefusApi(tr_t("aucune clé ElevenLabs : elle se pose sur le serveur, par l'exploitant de la plateforme"), 401, 'cle');
    $ch = curl_init(tr_el_url() . $chemin . ($query ? '?' . http_build_query($query) : ''));
    $h = ['xi-api-key: ' . $cle, 'Accept: application/json'];
    if ($corps !== null) $h[] = 'Content-Type: application/json';
    curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 10]);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps, JSON_UNESCAPED_UNICODE));
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new TrRefusApi(tr_t('ElevenLabs injoignable : %s', $err), 0, 'reseau');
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
    if ($texte === '') throw new InvalidArgumentException(tr_t('rien à dire'));
    // Le budget du mois du client (src/conso.php) : plus de voix au-delà (402 ; la page reprend la voix du navigateur).
    if (($refus = tr_budget_client_refus()) !== '') throw new TrRefusApi($refus, 402, 'budget');
    $voix = tr_el_voix_choisie();
    if ($voix === '') throw new TrRefusApi(tr_t('aucune voix ElevenLabs choisie : Réglages de Troop → Voix'), 400, 'voix');
    $vs = (TR_EL_MODES[$mode] ?? TR_EL_MODES['parle']) + ['use_speaker_boost' => true];
    $modele = (string) tr_reglage('voix.elevenlabs_modele', TR_EL_MODELE_DEFAUT);
    [$code, $j, $brut] = tr_elevenlabs('POST', '/v1/text-to-speech/' . rawurlencode($voix) . '/with-timestamps',
        ['text' => $texte, 'model_id' => $modele, 'voice_settings' => $vs], ['output_format' => 'mp3_44100_128']);
    if ($code !== 200 || !is_array($j) || empty($j['audio_base64'])) {
        $msg = is_array($j) ? (string) ($j['detail']['message'] ?? $j['detail'] ?? $j['message'] ?? '') : '';
        throw new TrRefusApi($msg !== '' ? tr_t('ElevenLabs : HTTP %d : %s', $code, tr_sans_secret(is_string($msg) ? $msg : json_encode($msg))) : tr_t('ElevenLabs : HTTP %d', $code), $code, 'voix');
    }
    tr_conso_noter_au_prix('voix', $modele, mb_strlen($texte), TR_PRIX_VOIX_CAR);   // ses caractères, au client qui parle
    return ['audio' => (string) $j['audio_base64'], 'alignement' => $j['alignment'] ?? $j['normalized_alignment'] ?? null];
}

/** Les voix du compte (pour la roue). */
function tr_el_voix(): array {
    [$code, $j] = tr_elevenlabs('GET', '/v1/voices');
    if ($code !== 200 || !is_array($j)) throw new TrRefusApi(tr_t('ElevenLabs : HTTP %d', $code), $code, 'voix');
    $out = [];
    foreach ((array) ($j['voices'] ?? []) as $v) {
        $l = (array) ($v['labels'] ?? []);
        $out[] = ['id' => (string) $v['voice_id'], 'nom' => (string) $v['name'], 'categorie' => (string) ($v['category'] ?? ''),
            'details' => trim(implode(', ', array_filter([$l['gender'] ?? '', $l['accent'] ?? '', $l['age'] ?? '', $l['description'] ?? $l['descriptive'] ?? '']))) ];
    }
    return $out;
}

/**
 * La voix de Troop, choisie d'office si la clé est là et qu'aucune voix ne l'est encore (28/11/2026, Sam : « mettre
 * ElevenLabs actif ») : une voix d'homme du compte, de préférence une voix « premade » (toujours disponible), sinon
 * la première. Un essai raté (clé refusée, réseau) n'est retenté qu'après 10 minutes. Rend l'id de la voix, ou ''.
 */
/** La voix par défaut de Troop (28/11/2026, Sam : « mets Siba comme voix par défaut ») : Siba, homme, parisien. */
const TR_EL_VOIX_DEFAUT = 'UkISSuKyxzas0T0C1LaL';

function tr_el_voix_choisie(): string {
    // Une seule fois : Siba remplace la voix choisie d'office jusque-là. Un choix fait ensuite dans la roue est gardé.
    if (tr_reglage('voix.defaut_pose', '') !== TR_EL_VOIX_DEFAUT) {
        tr_reglage_ecrire('voix.elevenlabs_voix', TR_EL_VOIX_DEFAUT);
        tr_reglage_ecrire('voix.defaut_pose', TR_EL_VOIX_DEFAUT);
        return TR_EL_VOIX_DEFAUT;
    }
    $v = (string) tr_reglage('voix.elevenlabs_voix', '');
    if ($v !== '') return $v;
    [$cle] = tr_cle_elevenlabs();
    if ($cle === '') return '';
    if (time() - (int) tr_reglage('voix.elevenlabs_essai', '0') < 600) return '';
    tr_reglage_ecrire('voix.elevenlabs_essai', (string) time());
    try { $voix = tr_el_voix(); } catch (Throwable $e) { error_log('trooper elevenlabs : ' . tr_sans_secret($e->getMessage())); return ''; }
    if (!$voix) return '';
    $note = function (array $x): int {
        $d = mb_strtolower($x['details']);
        return ($x['id'] === TR_EL_VOIX_DEFAUT ? 100 : 0) + (preg_match('/french|parisian|fran/', $d) ? 8 : 0)
             + (preg_match('/\bmale\b|homme/', $d) && !preg_match('/female|femme/', $d) ? 4 : 0)
             + ($x['categorie'] === 'premade' ? 2 : 0) + (preg_match('/deep|grave|middle/', $d) ? 1 : 0);
    };
    usort($voix, fn($a, $b) => $note($b) <=> $note($a));
    $id = (string) $voix[0]['id'];
    if (!preg_match('/^[A-Za-z0-9]{8,40}$/', $id)) return '';
    tr_reglage_ecrire('voix.elevenlabs_voix', $id);
    return $id;
}

/** Les mots que Scribe doit reconnaître chez tous les clients : Troop lui-même et ses outils. Ceux d'une maison sont à
 *  elle (réglage ecoute.mots_maison, lot 2 tâche 7), puis viennent ceux de la roue (ecoute.mots, virgules ou lignes). */
const TR_ECOUTE_COMMUNS = ['Troop', 'Trooper', 'SMSAPI', 'ElevenLabs'];
/** Le budget de Scribe : 5 000 jetons pour tous les mots (mesuré : 1 000 mots refusés, 300 acceptés sans ralentir).
 *  ~2,5 caractères par jeton : 10 000 caractères laissent de la marge. */
const TR_ECOUTE_BUDGET = 10000;

/**
 * Les mots que Scribe doit reconnaître, par priorité : les communs, ceux de la maison (ecoute.mots_maison), ceux de la
 * roue (ecoute.mots), puis ceux que ses sources rendent, relus chaque jour (ecoute.mots_auto : les noms de ses magasins,
 * franchisés, produits…), jusqu'au budget. $budget : pour réessayer avec moins quand Scribe refuse.
 */
function tr_ecoute_mots(int $budget = TR_ECOUTE_BUDGET): array {
    $plus = preg_split('/[,;\n]+/u', (string) tr_reglage('ecoute.mots', '')) ?: [];
    $auto = json_decode((string) tr_reglage('ecoute.mots_auto', '[]'), true) ?: [];
    $out = []; $vus = []; $taille = 0;
    foreach (array_merge(TR_ECOUTE_COMMUNS, tr_maison('ecoute.mots_maison'), $plus, $auto) as $m) {
        $m = trim((string) preg_replace('/\s+/u', ' ', (string) $m));
        $k = mb_strtolower($m);
        if ($m === '' || mb_strlen($m) > 50 || mb_strlen($m) < 2 || isset($vus[$k])) continue;
        if ($taille + mb_strlen($m) + 1 > $budget) break;
        $vus[$k] = true; $out[] = $m; $taille += mb_strlen($m) + 1;
    }
    return $out;
}

/** Les sources des mots de Scribe (28/11/2026, Sam : « rajoute tous les termes : noms de magasins, produits,
 *  catégories, franchisés, consultants, fournisseurs ») : celles du client (réglage ecoute.sources, src/maison.php),
 *  par priorité, chacune [connexion, chemin, champ, priorite, famille, liste ?, parametres ?]. Aucune sans réglage. */
function tr_ecoute_sources(): array { return tr_maison('ecoute.sources'); }

/** Les valeurs des champs $champs dans une réponse JSON (en profondeur ; un élément « actif: false » est sauté). */
function tr_mots_extraire($j, array $champs): array {
    $out = [];
    $marcher = function ($n) use (&$marcher, &$out, $champs) {
        if (!is_array($n)) return;
        if (array_key_exists('actif', $n) && $n['actif'] === false) return;
        foreach ($n as $k => $v) {
            if (is_string($k) && in_array($k, $champs, true) && is_string($v) && trim($v) !== '') $out[] = trim($v);
            elseif (is_array($v)) $marcher($v);
        }
    };
    $marcher($j);
    return $out;
}

/**
 * Relit les mots du cockpit (worker « mots », une fois par jour, ou « Relire » dans la roue). Rend les comptes par
 * famille. Une source en panne n'empêche pas les autres ; les mots déjà connus restent si tout tombe.
 */
function tr_ecoute_mots_relire(): array {
    $sources = tr_ecoute_sources();
    if (!$sources || !tr_a_connexion('cockpit')) return [];   // la seule connexion des sources aujourd'hui (src/maison.php)
    tr_reglage_ecrire('ecoute.mots_auto_le', tr_maintenant());   // même en cas d'échec : pas de relance en boucle
    $cache = []; $mots = []; $comptes = []; $erreurs = []; $fiches = null;
    foreach ($sources as $src) {
        $famille = $src['famille']; $chemin = $src['chemin']; $liste = $src['liste'] ?? ''; $champs = [$src['champ']];
        $params = $src['parametres'] ?? [];
        $k = $chemin . '?' . http_build_query($params);
        if (!array_key_exists($k, $cache)) {
            try {
                [$code, $corps] = tr_cockpit_api('GET', $chemin, $params, null, 'cockpit', 300);   // une liste fraîche (les produits) : jusqu'à 2 min
                $cache[$k] = $code === 200 ? json_decode($corps, true) : null;
                if ($code !== 200) $erreurs[] = "$chemin : HTTP $code";
            } catch (Throwable $e) { $cache[$k] = null; $erreurs[] = "$chemin : " . $e->getMessage(); }
        }
        $j = $cache[$k];
        if (!is_array($j)) continue;
        if (isset($j['data']) && is_array($j['data'])) $j = $j['data'];
        if ($liste !== '') $j = $j[$liste] ?? [];
        // Le détail des produits (28/11/2026, « combien de produits il trouve ? ») : fiches lues, actives, noms distincts.
        if ($famille === 'produits' && is_array($j)) {
            $l = array_filter($j, 'is_array');
            $fiches = ['fiches' => count($l), 'actives' => count(array_filter($l, fn($x) => ($x['actif'] ?? true) !== false))];
        }
        $v = array_values(array_unique(tr_mots_extraire($j, $champs)));
        $comptes[$famille] = ($comptes[$famille] ?? 0) + count($v);
        array_push($mots, ...$v);
    }
    if ($mots) tr_reglage_ecrire('ecoute.mots_auto', json_encode(array_values(array_unique($mots)), JSON_UNESCAPED_UNICODE));
    tr_reglage_ecrire('ecoute.mots_auto_compte', json_encode(['familles' => $comptes, 'erreurs' => $erreurs, 'gardes' => count(tr_ecoute_mots()), 'produits' => $fiches], JSON_UNESCAPED_UNICODE));
    return $comptes;
}

/** Relance la relecture en tâche de fond si elle a plus d'un jour (ou jamais faite). */
function tr_ecoute_mots_a_jour(bool $forcer = false): void {
    if (!tr_a_connexion('cockpit') || !tr_ecoute_sources()) return;
    $le = (string) tr_reglage('ecoute.mots_auto_le', '');
    if (!$forcer && (getenv('TROOPER_SANS_SYNCHRO_AUTO') === '1' || ($le !== '' && strtotime($le) > time() - 86400))) return;
    tr_reglage_ecrire('ecoute.mots_auto_le', tr_maintenant());
    tr_tache_lancer('mots');
}

/**
 * La dictée par ElevenLabs Scribe (28/11/2026, Sam : « comment améliorer le speech to text ? ») : l'enregistrement du
 * téléphone part ici, Scribe v2 le transcrit en français avec la liste de mots de la maison (testé : « Troop » au
 * lieu de « troupe »). Rend ['texte' => …]. Corps multipart écrit à la main (PHP 8.1, mots répétés).
 */
function tr_el_transcrire(string $audio, string $mime, int $budget = TR_ECOUTE_BUDGET): array {
    if (strlen($audio) < 1000) throw new TrRefusApi(tr_t('enregistrement vide ou trop court'), 400, 'ecoute');
    // Le budget du mois du client (src/conso.php) : plus d'écoute au-delà (402 ; la page reprend la reconnaissance du
    // téléphone).
    if (($refus = tr_budget_client_refus()) !== '') throw new TrRefusApi($refus, 402, 'budget');
    [$cle] = tr_cle_elevenlabs();
    if ($cle === '') throw new TrRefusApi(tr_t("aucune clé ElevenLabs : elle se pose sur le serveur, par l'exploitant de la plateforme"), 401, 'cle');
    $mime = strtolower(trim((string) preg_replace('/;.*/', '', $mime))) ?: 'audio/webm';
    if (!preg_match('#^(audio|video)/[a-z0-9.+-]+$#', $mime)) $mime = 'audio/webm';
    $ext = str_contains($mime, 'mp4') || str_contains($mime, 'm4a') || str_contains($mime, 'aac') ? 'm4a' : (str_contains($mime, 'ogg') ? 'ogg' : (str_contains($mime, 'mpeg') ? 'mp3' : (str_contains($mime, 'wav') ? 'wav' : 'webm')));
    $b = '----troop' . bin2hex(random_bytes(12));
    $champ = fn(string $n, string $v) => "--$b\r\nContent-Disposition: form-data; name=\"$n\"\r\n\r\n$v\r\n";
    $modele = (string) tr_reglage('ecoute.modele', 'scribe_v2');
    $corps = $champ('model_id', $modele) . $champ('language_code', 'fra') . $champ('tag_audio_events', 'false');
    foreach (tr_ecoute_mots($budget) as $m) $corps .= $champ('keyterms', $m);
    $corps .= "--$b\r\nContent-Disposition: form-data; name=\"file\"; filename=\"dictee.$ext\"\r\nContent-Type: $mime\r\n\r\n" . $audio . "\r\n--$b--\r\n";
    $ch = curl_init(tr_el_url() . '/v1/speech-to-text');
    curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corps, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['xi-api-key: ' . $cle, 'Accept: application/json', 'Content-Type: multipart/form-data; boundary=' . $b]]);
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new TrRefusApi(tr_t('ElevenLabs injoignable : %s', $err), 0, 'reseau');
    $j = json_decode((string) $r, true);
    if ($code === 400 && $budget > 1000 && is_array($j) && str_contains(json_encode($j), 'keyword')) return tr_el_transcrire($audio, $mime, intdiv($budget, 2));
    if ($code !== 200 || !is_array($j) || !isset($j['text'])) {
        $msg = is_array($j) ? (string) (is_array($j['detail'] ?? null) ? ($j['detail']['message'] ?? '') : ($j['detail'] ?? $j['message'] ?? '')) : '';
        throw new TrRefusApi($msg !== '' ? tr_t('Scribe : HTTP %d : %s', $code, tr_sans_secret($msg)) : tr_t('Scribe : HTTP %d', $code), $code ?: 502, 'ecoute');
    }
    // Ses secondes, au client qui parle (src/conso.php) : la fin du dernier mot rendu par Scribe, et au moins la taille
    // de l'enregistrement à 128 kbit/s (TR_ECOUTE_OCTETS_SEC) ; une seconde au moins.
    $fin = 0.0;
    foreach ((array) ($j['words'] ?? []) as $w) if (is_array($w) && is_numeric($w['end'] ?? null)) $fin = max($fin, (float) $w['end']);
    tr_conso_noter_au_prix('ecoute', $modele, max(1, (int) ceil($fin), (int) ceil(strlen($audio) / TR_ECOUTE_OCTETS_SEC)), TR_PRIX_ECOUTE_SEC);
    return ['texte' => trim((string) $j['text'])];
}
