<?php
// diag_cli.php — en ligne de commande seulement (wsm, à chaque push) : ce projet parle-t-il à
// la porte générale WSB ? La même requête que la page de connexion (dostep_lib.php : stan),
// et une ligne pour le journal — public : ni clé, ni numéro, ni jeton ; l'état, ou l'erreur.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/dostep_lib.php';

$c = ds_cfg();
if ($c === null) { echo "pas de lien (centrala.php absent ou illisible)\n"; exit(0); }
$cle = (string) hex2bin((string) $c['klucz']);
$n = bin2hex(random_bytes(16));
$cialo = (string) json_encode(['b' => $c['strona'], 'a' => 'stan', 'ts' => time(), 'n' => $n]);
$podpis = '';
$ch = curl_init((string) ($c['url'] ?? DS_API_URL));
curl_setopt_array($ch, [
    CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => $cialo,
    CURLOPT_HTTPHEADER => ['Host: ' . (string) ($c['host'] ?? DS_API_HOST), 'Content-Type: application/json',
                           'X-WSB-Podpis: ' . ds_podpis($cialo, $cle)],
    CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 20, CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*',
    CURLOPT_HEADERFUNCTION => function ($ch, $l) use (&$podpis) {
        if (stripos($l, 'X-WSB-Podpis:') === 0) $podpis = trim(substr($l, 13));
        return strlen($l);
    },
]);
$out = curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);
if ($out === false) { echo "siège injoignable (" . $err . ")\n"; exit(0); }
$d = json_decode((string) $out, true);
if ($code !== 200) {
    // Les refus du siège sont des mots-clés ({"blad":"podpis"}…), rien de secret.
    $blad = is_array($d) && isset($d['blad']) ? (string) $d['blad'] : substr(preg_replace('/\s+/', ' ', strip_tags((string) $out)) ?? '', 0, 80);
    echo "siège : HTTP $code ($blad)\n";
    exit(0);
}
if (!hash_equals(ds_podpis((string) $out, $cle), $podpis)) { echo "siège : réponse non signée ou signature fausse\n"; exit(0); }
if (!is_array($d) || ($d['n'] ?? '') !== $n) { echo "siège : réponse illisible\n"; exit(0); }
$f = ds_katalog() . '/donnees/logowanie_stan.json';
$cache = is_file($f) ? (json_decode((string) @file_get_contents($f), true) ?: []) : [];
echo 'sklep ' . (string) ($d['kod'] ?? '?') . ' : ' . (!empty($d['sms']) ? 'SMS (liste remplie)' : 'mot de passe (liste vide)')
   . ' · état gardé par le site : ' . (isset($cache['sms']) ? ($cache['sms'] ? 'SMS' : 'mot de passe') . ', il y a ' . (time() - (int) ($cache['czas'] ?? 0)) . ' s' : 'aucun')
   . (is_file($f) && !is_writable($f) ? ' (fichier non modifiable par le serveur web !)' : '')
   . (!is_writable(dirname($f)) ? ' (dossier donnees non modifiable par le serveur web !)' : '') . "\n";
