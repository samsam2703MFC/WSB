<?php
// Trooper — la plateforme, depuis le terminal du serveur (lot 2 du socle ; depuis le lot 3, la console de l'exploitant,
// /console/, fait la même chose à l'écran, et les exploitants s'ajoutent par bin/exploitant.php). Même
// configuration que le worker :
//   TROOPER_CONFIG=/…/config.php php bin/plateforme.php client-creer "<nom>" <slug> <telephone>
//       crée un client (slug : 2 à 40 minuscules et chiffres, un tiret seulement entre deux) avec son dirigeant (une
//       personne « Dirigeant », profil pdg, au téléphone donné, aussi mis dans acces.pdg) et son caractère de départ ;
//       dit son numéro. Le téléphone est TOUJOURS exigé (lot 3) : le dirigeant entre par un code SMS à ce numéro, il
//       n'y a pas d'autre porte.
//   TROOPER_CONFIG=/…/config.php php bin/plateforme.php clients
//       numéro, slug, nom et statut de chaque client.
//   TROOPER_CONFIG=/…/config.php php bin/plateforme.php ecrire <cle>
//       une clé de la plateforme (anthropic.cle, anthropic.cle_admin, anthropic.espace, anthropic.solde,
//       voix.elevenlabs_cle ; sms.plateforme_cle et sms.plateforme_expediteur, le jeton SMSAPI et l'expéditeur des codes
//       de connexion, lot 3 ; prix.voix_car, prix.ecoute_sec, prix.sms, les prix de la consommation en euros, lot 3,
//       src/conso.php) : la valeur sur UNE ligne de l'entrée standard (sans écho au terminal), jamais en argument
//       (elle resterait dans l'historique du shell et la liste des processus). Les secrets sont chiffrés (tr1:).
//   TROOPER_CONFIG=/…/config.php php bin/plateforme.php liste
//       chaque clé de la plateforme : « réglée » ou « absente » ; jamais la valeur.
//   TROOPER_CONFIG=/…/config.php php bin/plateforme.php effacer <cle>
//       efface une clé de la plateforme (le solde emporte sa date) ; une clé inconnue est refusée sans être répétée.
//   TROOPER_CONFIG=/…/config.php php bin/plateforme.php client-reglage <slug> <cle>
//       un réglage d'UN client, nommé par son slug, même quand plusieurs clients sont actifs : erp.url, fuseau, ceux de
//       la roue, la maison (visuel.…, ecoute.…), sms.smsapi_cle, github.jeton, depots.connus (ces trois dans les
//       connexions smsapi et github du client depuis le lot 4, comme sms.expediteur et sms.pays), api.<n>.cle. La valeur
//       sur l'entrée standard (une ligne sans écho au terminal, ou tout ce qui est envoyé dans un tuyau ; vide :
//       effacée), jamais en argument. Les vérifications de la roue (tr_reglage_client_poser, src/client.php :
//       tr_maison_valider, un nom IANA pour le fuseau, tr_connexion_url pour erp.url) ; une clé de la plateforme est
//       refusée (ecrire, plus haut). Revue finale du lot 2, item 8 et L2-R25.
// Aucune valeur n'est jamais affichée : ni à la saisie, ni dans une confirmation, ni dans un refus.
// Sous l'utilisateur du site seulement (le propriétaire de cles/, www-data sur le serveur), comme bin/connexion.php.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require is_file(__DIR__ . '/lib/tout.php') ? __DIR__ . '/lib/tout.php' : dirname(__DIR__) . '/src/tout.php';

$usage = "usage : php bin/plateforme.php client-creer \"<nom>\" <slug> <telephone>\n"
       . "        php bin/plateforme.php clients\n"
       . "        php bin/plateforme.php ecrire <cle>   (la valeur sur l'entrée standard)\n"
       . "        php bin/plateforme.php liste\n"
       . "        php bin/plateforme.php effacer <cle>   (une clé de la plateforme)\n"
       . "        php bin/plateforme.php client-reglage <slug> <cle>   (un réglage de ce client, la valeur sur l'entrée standard)\n"
       . 'clés de la plateforme : ' . implode(', ', TR_REGLAGES_PLATEFORME) . "\n"
       . "réglages d'un client : erp.url, fuseau, ceux de la roue, la maison, sms.smsapi_cle, github.jeton, depots.connus, api.<n>.cle\n"
       . "aucune valeur n'est jamais affichée ni lue en argument\n";
$op = (string) ($argv[1] ?? '');

try {
    if (in_array($op, ['client-creer', 'clients', 'ecrire', 'liste', 'effacer', 'client-reglage'], true) && ($refus = tr_cli_refus_proprietaire('plateforme.php')) !== '') { fwrite(STDERR, $refus); exit(1); }
    if ($op === 'client-creer') {
        $nom = (string) ($argv[2] ?? ''); $slug = (string) ($argv[3] ?? '');
        if ($nom === '' || $slug === '' || count($argv) !== 5) { fwrite(STDERR, "client-creer : le nom, le slug et le téléphone du dirigeant ; le téléphone du dirigeant est obligatoire (son code de connexion arrive par SMS à ce numéro)\n" . $usage); exit(2); }
        $id = tr_client_creer($nom, $slug, (string) $argv[4]);
        echo "client « " . trim($nom) . " » créé : n° $id ($slug), actif, avec son dirigeant et son caractère de départ\n";
    } elseif ($op === 'clients') {
        $l = tr_tous_brut('SELECT id, slug, nom, statut FROM ai_tro_clients ORDER BY id');
        if (!$l) echo "aucun client\n";
        foreach ($l as $c) echo $c['id'] . ' · ' . $c['slug'] . ' · ' . $c['nom'] . ' · ' . $c['statut'] . "\n";
    } elseif ($op === 'ecrire') {
        $cle = (string) ($argv[2] ?? '');
        // le nom donné n'est pas répété : une valeur collée à sa place (une clé) ne doit pas ressortir à l'écran ni au journal
        if (!in_array($cle, TR_REGLAGES_PLATEFORME, true)) { fwrite(STDERR, "clé inconnue : ce n'est pas une clé de la plateforme, rien n'est changé\n" . $usage); exit(2); }
        if (count($argv) > 3) { fwrite(STDERR, "la valeur se lit sur l'entrée standard, jamais en argument : rien n'est changé\n"); exit(2); }
        $tty = stream_isatty(STDIN);
        if ($tty) { fwrite(STDERR, "Valeur de « $cle » : "); @shell_exec('stty -echo 2>/dev/null'); }
        $l = fgets(STDIN);
        if ($tty) { @shell_exec('stty echo 2>/dev/null'); fwrite(STDERR, "\n"); }
        tr_plateforme_cle_saisir($cle, $l === false ? '' : $l);
        echo "clé de la plateforme « $cle » enregistrée" . (in_array($cle, TR_REGLAGES_PLATEFORME_SECRETS, true) ? ' (chiffrée)' : '') . "\n";
    } elseif ($op === 'liste') {
        foreach (TR_REGLAGES_PLATEFORME as $cle) {
            $r = tr_un_brut('SELECT val, secret FROM ai_tro_reglages WHERE client_id = 0 AND cle = ?', [$cle]);
            $val = (string) ($r['val'] ?? '');
            $etat = $val === '' ? 'absente' : ((int) $r['secret'] && tr_reglage_valeur($val, true) === '' ? 'illisible, à ressaisir' : 'réglée');
            echo "$cle : $etat\n";
        }
    } elseif ($op === 'effacer') {
        $cle = (string) ($argv[2] ?? '');
        // le nom donné n'est pas répété : une valeur collée à sa place ne doit pas ressortir
        if (!in_array($cle, TR_REGLAGES_PLATEFORME, true) || count($argv) > 3) { fwrite(STDERR, "clé inconnue : ce n'est pas une clé de la plateforme, rien n'est effacé\n" . $usage); exit(2); }
        $la = tr_val_brut('SELECT COUNT(*) FROM ai_tro_reglages WHERE client_id = 0 AND cle = ?', [$cle]);
        tr_plateforme_reglage_ecrire($cle, null);
        if ($cle === 'anthropic.solde') tr_plateforme_reglage_ecrire('anthropic.solde_le', null);
        echo "clé de la plateforme « $cle » " . ((int) $la ? 'effacée' : 'déjà absente : rien à effacer') . "\n";
    } elseif ($op === 'client-reglage') {
        $slug = (string) ($argv[2] ?? ''); $cle = (string) ($argv[3] ?? '');
        if ($slug === '' || $cle === '') { fwrite(STDERR, $usage); exit(2); }
        if (count($argv) > 4) { fwrite(STDERR, "la valeur se lit sur l'entrée standard, jamais en argument : rien n'est changé\n"); exit(2); }
        tr_client_cli($slug);   // ce client, actif, même quand il y en a plusieurs
        $tty = stream_isatty(STDIN);
        // l'invite ne répète pas la clé : une valeur collée à sa place ne doit pas ressortir
        if ($tty) { fwrite(STDERR, "Valeur (client « $slug ») : "); @shell_exec('stty -echo 2>/dev/null'); }
        $val = $tty ? fgets(STDIN) : stream_get_contents(STDIN);
        if ($tty) { @shell_exec('stty echo 2>/dev/null'); fwrite(STDERR, "\n"); }
        $val = rtrim($val === false ? '' : $val, "\r\n");
        tr_reglage_client_poser($cle, $val, true);
        echo "client « $slug » : réglage « $cle » " . (trim($val) === '' ? 'effacé' : 'enregistré') . (tr_reglage_client_secret($cle) ? ' (chiffré)' : '') . "\n";
    } else { fwrite(STDERR, $usage); exit(2); }
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, 'échec : ' . tr_sans_secret($e->getMessage()) . "\n");
    exit(1);
}
