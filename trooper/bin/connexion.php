<?php
// Trooper — les connexions d'un client, depuis le terminal du serveur (l'exploitant ; le dirigeant a l'écran
// « Connexions » du back office depuis le lot 4). Même configuration que le worker :
//   TROOPER_CONFIG=/…/config.php php bin/connexion.php ecrire <type> <url> [cle=valeur …] [nom=…]
//       le jeton : UNE ligne sur l'entrée standard (vide = garder le jeton actuel, même vers une autre adresse : c'est
//       l'exploitant) ; jamais en argument (il resterait dans l'historique du shell et la liste des processus). La
//       config donnée remplace l'ancienne. Types et réglages (TR_CONNEXION_TYPES) : cockpit (url_formation=…),
//       marketing, social (ds_url=…), landing, github (comptes=a,b ; les jetons séparés par des virgules), smsapi
//       (expediteur=…, pays=32), manuelle (nom=… obligatoire : une API saisie à la main). tfbuddy : réservé.
//   TROOPER_CONFIG=/…/config.php php bin/connexion.php liste
//       type, nom, adresse, réglages, actif (« adresse refusée » si elle n'est plus valable), « jeton : oui / non » :
//       jamais le jeton ; puis l'adresse de l'ERP du client.
//   TROOPER_CONFIG=/…/config.php php bin/connexion.php erp <url>|aucun
//       l'adresse de l'API de l'ERP du client (réglage erp.url, lot 2 tâche 7 : https://…/api/v1), gardée pour le
//       protocole TF Buddy (lot 4) ; « aucun » l'efface. Elle ne sert plus à la connexion : depuis le lot 3, on entre
//       par un code SMS (src/connexion_sms.php). Pas depuis la page : c'est l'exploitant qui la pose.
// Les connexions d'UN client (lot 2) : --client=<slug> (php bin/plateforme.php clients), ou le seul client de la
// plateforme s'il est actif ; sinon un refus clair (plusieurs clients, suspendus compris : « précisez --client=<slug> »).
// Chaque ligne de confirmation, et la liste, nomment le client (son slug) : on voit chez qui on a écrit.
// Sous l'utilisateur du site seulement (le propriétaire de cles/, www-data sur le serveur) : lancé en root, il
// créerait la clé maîtresse à root (0600), que le site ne pourrait pas lire (tous les secrets vides). Refusé.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require is_file(__DIR__ . '/lib/tout.php') ? __DIR__ . '/lib/tout.php' : dirname(__DIR__) . '/src/tout.php';

$usage = "usage : php bin/connexion.php [--client=<slug>] ecrire <type> <url> [cle=valeur …] [nom=…]   (le jeton sur l'entrée standard)\n"
       . "        php bin/connexion.php [--client=<slug>] liste\n"
       . "        php bin/connexion.php [--client=<slug>] erp <url>|aucun   (l'adresse de l'API de l'ERP du client)\n"
       . 'types : ' . implode(', ', array_map(fn($t) => $t . (TR_CONNEXION_TYPES[$t] ? ' (' . implode(', ', TR_CONNEXION_TYPES[$t]) . ')' : '') . ($t === 'manuelle' ? ' (nom=… obligatoire)' : ''),
           array_diff(array_keys(TR_CONNEXION_TYPES), TR_CONNEXION_RESERVEES))) . "\n";
[$argv, $slug] = tr_client_argument($argv);
$op = (string) ($argv[1] ?? '');

try {
    if (in_array($op, ['ecrire', 'liste', 'erp'], true)) {
        if (($refus = tr_cli_refus_proprietaire('connexion.php')) !== '') { fwrite(STDERR, $refus); exit(1); }
        tr_client_cli($slug);
        $chez = 'client « ' . tr_client_ligne()['slug'] . ' » : ';
    }
    if ($op === 'ecrire') {
        $type = (string) ($argv[2] ?? ''); $url = (string) ($argv[3] ?? '');
        if ($type === '' || $url === '') { fwrite(STDERR, $usage); exit(2); }
        $config = []; $nom = null;
        foreach (array_slice($argv, 4) as $a) {
            if (!str_contains($a, '=')) { fwrite(STDERR, "réglage illisible : « $a » (cle=valeur)\n"); exit(2); }
            [$k, $v] = explode('=', $a, 2);
            if ($k === 'nom') $nom = $v; else $config[$k] = $v;
        }
        $tty = stream_isatty(STDIN);
        if ($tty) { fwrite(STDERR, "Jeton pour « $type » (vide = garder l'actuel) : "); @shell_exec('stty -echo 2>/dev/null'); }
        $l = fgets(STDIN);
        if ($tty) { @shell_exec('stty echo 2>/dev/null'); fwrite(STDERR, "\n"); }
        $jeton = trim($l === false ? '' : $l);
        $c = tr_connexion_ligne(tr_connexion_ecrire($type, $url, $config, $jeton === '' ? null : $jeton, $nom, cleAilleurs: true));
        $nomme = in_array($type, TR_CONNEXION_PLUSIEURS, true) ? " « {$c['nom']} »" : '';
        echo $chez . "connexion « $type »$nomme enregistrée : {$c['url']}, jeton : " . ((string) $c['secret'] !== '' ? 'oui' : 'non') . "\n";
    } elseif ($op === 'erp') {
        $url = (string) ($argv[2] ?? '');
        if ($url === '' || count($argv) > 3) { fwrite(STDERR, $usage); exit(2); }
        if ($url !== 'aucun') { $url = tr_connexion_url($url, "l'adresse de l'ERP"); tr_connexion_url_publique($url, "l'adresse de l'ERP"); }
        tr_reglage_ecrire('erp.url', $url === 'aucun' ? null : $url);
        echo $chez . ($url === 'aucun' ? "adresse de l'ERP effacée\n" : "adresse de l'ERP enregistrée : " . tr_erp_base() . "\n");
    } elseif ($op === 'liste') {
        $l = tr_connexions_liste();
        echo rtrim($chez, ' :') . "\n";
        if (!$l) echo "aucune connexion\n";
        foreach ($l as $c) {
            echo $c['type'] . (in_array($c['type'], TR_CONNEXION_PLUSIEURS, true) ? " « {$c['nom']} »" : '') . ' · ' . $c['url'] . ($c['config'] ? ' · ' . json_encode($c['config'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '')
                . ' · ' . ($c['actif'] ? 'actif' : 'inactif') . ($c['permise'] ? '' : ' (adresse refusée : connexion ignorée)') . ' · jeton : ' . ($c['jeton'] === 'illisible' ? 'non (illisible, à ressaisir)' : $c['jeton']) . "\n";
        }
        try { echo 'erp · ' . tr_erp_base() . "\n"; } catch (TrSansErp $e) { echo "erp · aucune adresse\n"; }
    } else { fwrite(STDERR, $usage); exit(2); }
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, 'échec : ' . tr_sans_secret($e->getMessage()) . "\n");
    exit(1);
}
