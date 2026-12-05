<?php
// ============================================================================
//  Trooper — les SMS par SMSAPI (28/11/2026, Sam : « rajoute la possibilité
//  d'envoyer des SMS via SMSAPI », jeton à ranger dans la table des clés de Troop).
//
//  Troop PRÉPARE un SMS (outil envoyer_sms) ; il ne part qu'après la confirmation
//  du PDG à l'écran (ai_tro_actions, genre « sms »), comme une pull request.
//  Le compte du client : sa connexion smsapi (lot 4, src/connexions.php ; l'écran Connexions, ou
//  la roue de Troop, Clé API → SMSAPI) : son jeton (le secret), son adresse, son expéditeur et
//  l'indicatif de son pays (config). Elle seule (lot 2, tâche 7 : plus de repli dans
//  l'environnement du serveur, qui serait celui de tous les clients). Jamais renvoyé à la page ni
//  à Claude. Mêmes plateformes et mêmes codes d'erreur que le client du cockpit
//  (marketing/src/metadonnee.php, MdSms).
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_SMS_PLATEFORMES = ['https://api.smsapi.com', 'https://api.smsapi.pl'];
const TR_SMS_MAX = 918;   // 6 SMS concaténés

/** [jeton, d'où il vient] : celui de la connexion smsapi du client, ou ['', '']. La roue le dit « réglage de Troop »,
 *  comme avant le lot 4. */
function tr_cle_sms(): array {
    $v = trim((string) (tr_connexion('smsapi')['jeton'] ?? ''));
    return $v !== '' ? [$v, 'réglage de Troop'] : ['', ''];
}

/** L'expéditeur des SMS du client (le nom validé chez SMSAPI), '' sans lui : la config de sa connexion smsapi. */
function tr_sms_expediteur(): string { return (string) (tr_connexion('smsapi')['expediteur'] ?? ''); }

/** Un numéro en chiffres internationaux (32476123456), ou null. « 0476… » prend l'indicatif du pays de la connexion
 *  smsapi (32 sans lui). */
function tr_sms_numero(string $brut): ?string {
    $b = trim($brut);
    $plus = str_starts_with($b, '+');
    $d = (string) preg_replace('/\D+/', '', $b);
    if ($d === '') return null;
    if (!$plus) {
        if (str_starts_with($d, '00')) $d = substr($d, 2);
        elseif (str_starts_with($d, '0')) $d = (string) (tr_connexion('smsapi')['pays'] ?? '32') . substr($d, 1);
    }
    return preg_match('/^[1-9]\d{7,14}$/', $d) ? $d : null;
}

/** Les plateformes à essayer : l'adresse de la connexion smsapi d'abord, puis celle qui a marché la dernière fois
 *  (réglage sms.plateforme, s'il est admis pour SMSAPI), puis les deux de SMSAPI (ou TROOPER_SMSAPI_URL seule, pour les
 *  tests). Jamais une autre adresse : celles de SMSAPI seulement (tr_connexion_adresse_admise). */
function tr_sms_plateformes(): array {
    $f = trim((string) getenv('TROOPER_SMSAPI_URL'));
    if ($f !== '') return [rtrim($f, '/')];
    $c = (string) (tr_connexion('smsapi')['url'] ?? '');
    $p = rtrim((string) tr_reglage('sms.plateforme', ''), '/');
    if ($p !== '' && !tr_connexion_adresse_admise('smsapi', $p)) $p = '';
    return array_values(array_unique(array_merge(array_filter([$c, $p], fn($x) => $x !== ''), TR_SMS_PLATEFORMES)));
}

function tr_sms_erreur(int $code, $res, string $base): string {
    $num = is_array($res) && isset($res['error']) ? (int) $res['error'] : 0;
    $msg = is_array($res) ? (string) ($res['message'] ?? '') : '';
    $aide = [101 => ' — jeton refusé : jeton OAuth avec la permission « sms », sur la bonne plateforme',
        112 => ' — pays bloqué sur le compte SMSAPI (Limitation des pays d\'envoi)', 13 => ' — numéro refusé',
        14 => ' — expéditeur refusé : nom non validé chez SMSAPI', 103 => ' — plus de crédit SMS'][$num] ?? '';
    return 'SMSAPI ' . parse_url($base, PHP_URL_HOST) . ' : ' . ($num ? "($num) " : '') . ($msg !== '' ? $msg : ($code ? "HTTP $code" : 'injoignable')) . $aide;
}

/**
 * Envoie un SMS. Rend ['id', 'a', 'plateforme', 'expediteur', 'points'] ; lève TrRefusApi sinon. Un jeton refusé (101)
 * passe à l'autre plateforme ; un expéditeur refusé (14) repart sans expéditeur (le numéro par défaut du compte).
 */
function tr_sms_envoyer(string $numero, string $message): array {
    // Le budget du mois du client (src/conso.php) : plus de SMS métier au-delà. Ils partent avec le jeton du client et
    // ne se comptent pas dans sa conso ; le SMS de connexion, lui, part toujours (src/connexion_sms.php).
    if (($refus = tr_budget_client_refus()) !== '') throw new TrRefusApi($refus, 402, 'budget');
    [$jeton] = tr_cle_sms();
    if ($jeton === '') throw new TrRefusApi(tr_t('aucun jeton SMSAPI : Réglages de Troop → Clé API → SMSAPI'), 401, 'cle');
    $to = tr_sms_numero($numero);
    if ($to === null) throw new TrRefusApi(tr_t('numéro illisible : %s', $numero), 400, 'sms');
    $message = trim($message);
    if ($message === '' || mb_strlen($message) > TR_SMS_MAX) throw new TrRefusApi(tr_t('message vide ou trop long (%d caractères au plus)', TR_SMS_MAX), 400, 'sms');
    $exp = trim(tr_sms_expediteur());
    $froms = array_values(array_unique([$exp, '']));
    $dernier = null;
    foreach (tr_sms_plateformes() as $base) {
        foreach ($froms as $from) {
            $champs = ['to' => $to, 'message' => $message, 'encoding' => 'utf-8', 'format' => 'json'] + ($from !== '' ? ['from' => $from] : []);
            $ch = curl_init($base . '/sms.do');
            curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($champs), CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $jeton], CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 6]);
            $raw = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
            $res = $raw === false ? null : json_decode((string) $raw, true);
            if ($code >= 200 && $code < 300 && is_array($res) && !isset($res['error'])) {
                $l0 = is_array($res['list'][0] ?? null) ? $res['list'][0] : [];
                tr_reglage_ecrire('sms.plateforme', $base);
                return ['id' => (string) ($l0['id'] ?? ''), 'a' => '+' . $to, 'plateforme' => (string) parse_url($base, PHP_URL_HOST),
                    'expediteur' => $from, 'points' => isset($l0['points']) ? (float) $l0['points'] : null];
            }
            $dernier = [$code, $res, $base];
            $err = is_array($res) ? (int) ($res['error'] ?? 0) : 0;
            if ($err === 14) continue;                                   // expéditeur refusé : sans expéditeur
            if ($err === 101 || ($code === 401 && !$err)) continue 2;     // jeton refusé ici : l'autre plateforme
            throw new TrRefusApi(tr_sms_erreur($code, $res, $base), $code ?: 0, 'sms');
        }
    }
    throw new TrRefusApi(tr_sms_erreur($dernier[0] ?? 0, $dernier[1] ?? null, $dernier[2] ?? TR_SMS_PLATEFORMES[0]), 401, 'sms');
}
