<?php
// Trooper — les connexions aux applications du groupe, depuis le terminal du serveur (en attendant l'écran des
// connexions du lot 4). Même configuration que le worker :
//   TROOPER_CONFIG=/…/config.php php bin/connexion.php ecrire <type> <url> [cle=valeur …]
//       le jeton de Trooper : UNE ligne sur l'entrée standard (vide = garder le jeton actuel) ; jamais en argument
//       (il resterait dans l'historique du shell et la liste des processus). La config donnée remplace l'ancienne.
//       types et réglages : cockpit (url_formation=…), marketing, social (ds_url=…), landing.
//   TROOPER_CONFIG=/…/config.php php bin/connexion.php liste
//       type, adresse, réglages, actif (« adresse refusée » si elle n'est plus valable), « jeton : oui / non » : jamais
//       le jeton.
// Sous l'utilisateur du site seulement (le propriétaire de cles/, www-data sur le serveur) : lancé en root, il
// créerait la clé maîtresse à root (0600), que le site ne pourrait pas lire (tous les secrets vides). Refusé.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require is_file(__DIR__ . '/lib/tout.php') ? __DIR__ . '/lib/tout.php' : dirname(__DIR__) . '/src/tout.php';

$usage = "usage : php bin/connexion.php ecrire <type> <url> [cle=valeur …]   (le jeton sur l'entrée standard)\n"
       . "        php bin/connexion.php liste\n"
       . 'types : ' . implode(', ', array_map(fn($t, $k) => $t . ($k ? ' (' . implode(', ', $k) . ')' : ''), array_keys(TR_CONNEXION_TYPES), TR_CONNEXION_TYPES)) . "\n";
$op = (string) ($argv[1] ?? '');

/** '' si l'utilisateur effectif possède cles/ (ou, s'il n'existe pas encore, le dossier qui le recevra) ; sinon le refus,
 *  avec la bonne commande. */
function tr_connexion_cli_refus(): string {
    $cles = tr_dossier_cles_chemin();
    $ref = is_dir($cles) ? $cles : dirname($cles);
    $proprio = @fileowner($ref);
    $moi = function_exists('posix_geteuid') ? posix_geteuid() : null;
    if ($proprio === false || $moi === null || $moi === $proprio) return '';
    $nom = function_exists('posix_getpwuid') ? (string) ((posix_getpwuid($proprio) ?: [])['name'] ?? $proprio) : (string) $proprio;
    return "refusé : à lancer sous « $nom », le propriétaire de $ref (sous un autre utilisateur, la clé maîtresse serait créée "
        . "à son nom et le site lirait tous les secrets vides) :\n"
        . "  sudo docker exec -it -u www-data trooper-web php /srv/trooper/current/bin/connexion.php …   (le serveur WSB)\n"
        . "  sudo -u $nom php bin/connexion.php …                                                       (ailleurs)\n";
}

try {
    if (in_array($op, ['ecrire', 'liste'], true) && ($refus = tr_connexion_cli_refus()) !== '') { fwrite(STDERR, $refus); exit(1); }
    if ($op === 'ecrire') {
        $type = (string) ($argv[2] ?? ''); $url = (string) ($argv[3] ?? '');
        if ($type === '' || $url === '') { fwrite(STDERR, $usage); exit(2); }
        $config = [];
        foreach (array_slice($argv, 4) as $a) {
            if (!str_contains($a, '=')) { fwrite(STDERR, "réglage illisible : « $a » (cle=valeur)\n"); exit(2); }
            [$k, $v] = explode('=', $a, 2);
            $config[$k] = $v;
        }
        $tty = stream_isatty(STDIN);
        if ($tty) { fwrite(STDERR, "Jeton de Trooper pour « $type » (vide = garder l'actuel) : "); @shell_exec('stty -echo 2>/dev/null'); }
        $l = fgets(STDIN);
        if ($tty) { @shell_exec('stty echo 2>/dev/null'); fwrite(STDERR, "\n"); }
        $jeton = trim($l === false ? '' : $l);
        tr_connexion_ecrire($type, $url, $config, $jeton === '' ? null : $jeton);
        $c = tr_connexion($type);
        echo "connexion « $type » enregistrée : " . ($c['url'] ?? $url) . ', jeton : ' . (($c['jeton'] ?? '') !== '' ? 'oui' : 'non') . "\n";
    } elseif ($op === 'liste') {
        $l = tr_connexions_liste();
        if (!$l) echo "aucune connexion\n";
        foreach ($l as $c) {
            echo $c['type'] . ' · ' . $c['url'] . ($c['config'] ? ' · ' . json_encode($c['config'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '')
                . ' · ' . ($c['actif'] ? 'actif' : 'inactif') . ($c['permise'] ? '' : ' (adresse refusée : connexion ignorée)') . ' · jeton : ' . ($c['jeton'] === 'illisible' ? 'non (illisible, à ressaisir)' : $c['jeton']) . "\n";
        }
    } else { fwrite(STDERR, $usage); exit(2); }
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, 'échec : ' . tr_sans_secret($e->getMessage()) . "\n");
    exit(1);
}
