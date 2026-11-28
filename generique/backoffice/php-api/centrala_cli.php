<?php
// ============================================================================
//  centrala_cli.php — la centrale BuddyCorp en ligne de commande, pour wsm.
//  Lancé avec la configuration du SIÈGE (WSM_CONFIG_FILE) : lui seul a la
//  clé maîtresse.
//
//    php centrala_cli.php schema                         crée les tables
//    php centrala_cli.php enregistrer <slug> <nom> <domaine>
//    php centrala_cli.php cle <slug>                     clé de la boutique (hex), pour SA config
//    php centrala_cli.php reprendre-cles <slug> [ancienne-config.php]
//                                                        clés d'une boutique déménagée → centrale
//    php centrala_cli.php konta-kopiuj <site-source> <site-cible>
//                                                        comptes de connexion SMS recopiés (fusion)
//    php centrala_cli.php zapisz <slug> <cle>            valeur lue sur l'entrée standard
//                                                        (jamais en argument : visible dans ps)
//    php centrala_cli.php logowanie                      l'entrée générale vue du siège : chaque sklep,
//                                                        ses comptes (combien), sa ligne de clés — jamais un numéro
// ============================================================================
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/centrala.php';

function sortir(string $m, int $code = 1): never { fwrite(STDERR, $m . "\n"); exit($code); }

if (!wsb_est_siege()) sortir('centrala_cli : pas de clé maîtresse dans cette configuration (siège seulement)');
$pdo = wsb_pdo();
if (!$pdo) sortir('centrala_cli : base centrale injoignable');

$cmd = $argv[1] ?? '';
switch ($cmd) {
    case 'schema':
        wsb_schema($pdo);
        echo "ok\n";
        break;
    case 'enregistrer':
        wsb_boutique_enregistrer($pdo, (string) ($argv[2] ?? ''), (string) ($argv[3] ?? ''), (string) ($argv[4] ?? ''));
        wsb_dziennik($pdo, 'wsm', (string) $argv[2], 'sklep zarejestrowany');
        echo "ok\n";
        break;
    case 'cle':
        $b = (string) ($argv[2] ?? '');
        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,39}$/', $b)) sortir('slug invalide');
        echo bin2hex(wsb_cle_boutique($b)), "\n";
        break;
    case 'reprendre-cles':
        // Les clés d'intégration d'une boutique DÉMÉNAGÉE : celles de sa base
        // (wsm_settings) et celles de son ancien fichier de configuration
        // passent dans la table centrale — sinon, reliée à la centrale, la
        // boutique les ignorerait. Une clé déjà posée au siège n'est pas
        // remplacée. N'affiche que des NOMS.
        require_once __DIR__ . '/settings.php';
        require_once __DIR__ . '/siege_dane.php';
        $b = (string) ($argv[2] ?? '');
        $ancienne = (string) ($argv[3] ?? '');
        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,39}$/', $b)) sortir('slug invalide');
        $shop = wsb_sklep_pdo(wsb_boutiques_dir() . '/' . $b . '/config.php');
        if (!$shop) sortir('base de la boutique injoignable');
        $base = [];
        try {
            foreach ($shop->query("SELECT cle, val FROM wsm_settings")->fetchAll() as $r) $base[(string) $r['cle']] = (string) $r['val'];
        } catch (Throwable $e) {}
        $fichier = $ancienne !== '' && is_file($ancienne) ? (@include $ancienne) : [];
        if (!is_array($fichier)) $fichier = [];
        $deja = wsb_klucze($b, true);
        $poses = []; $ignores = [];
        foreach (wsm_settings_klucze_fields() as $cle => $d) {
            if (isset($deja[$cle]) && $deja[$cle] !== '') continue;
            $v = $base[$cle] ?? '';
            if (wsm_setting_blank($v)) {
                $n = $fichier;
                foreach ((array) $d[2] as $k) { if (!is_array($n) || !array_key_exists($k, $n)) { $n = null; break; } $n = $n[$k]; }
                $v = is_bool($n) ? ($n ? '1' : '0') : (is_scalar($n) ? (string) $n : '');
            }
            if (wsm_setting_blank($v)) continue;
            if ($d[4] === 'pem' && !str_contains($v, '-----BEGIN')) { $ignores[] = $cle; continue; }   // un chemin de l'ancien serveur
            wsb_zapisz($pdo, $b, $cle, $v, 'déménagement');
            $poses[] = $cle;
        }
        echo 'clés reprises : ', count($poses), $poses ? ' (' . implode(', ', $poses) . ')' : '', "\n";
        if ($ignores) echo 'à reposer à la main (fichier de l’ancien serveur) : ', implode(', ', $ignores), "\n";
        break;
    case 'zapisz':
        $v = rtrim((string) stream_get_contents(STDIN), "\r\n");
        wsb_zapisz($pdo, (string) ($argv[2] ?? ''), (string) ($argv[3] ?? ''), $v, 'wsm');
        echo "ok\n";
        break;
    case 'konta-kopiuj':
        // Les comptes de connexion SMS d'un site recopiés vers un autre (client,
        // 28.11.2026 : « la console de Mister Szoko par code SMS, avec les accès
        // d'Ola et de Sam »). Fusion : un numéro n'apparaît qu'une fois, avec le rôle
        // du site source ; les autres comptes du site cible restent. N'affiche que des NOMBRES — le journal est public.
        require_once __DIR__ . '/logowanie_wsb.php';
        wsb_schema($pdo);
        $z = wsb_sklep_dla($pdo, (string) ($argv[2] ?? ''), false);
        $c = wsb_sklep_dla($pdo, (string) ($argv[3] ?? ''));
        if (!$z) sortir('site source inconnu (aucun sklep ne le couvre)');
        if (!$c) sortir('site cible invalide');
        if ($z['kod'] === $c['kod']) sortir('même sklep : rien à copier');
        $konta = [];
        // Le compte copié l'emporte (même rôle que sur le site source) ; ceux du site cible restent.
        foreach (array_merge(wsb_konta($z['kod']), wsb_konta($c['kod'])) as $k) $konta[$k['tel']] ??= $k;
        $avant = count(wsb_konta($c['kod']));
        $tekst = implode("\n", array_map(fn($k) => $k['tel'] . '; ' . $k['imie'] . '; ' . $k['rola'], array_values($konta)));
        wsb_zapisz($pdo, wsb_sklep_ns($c['kod']), 'logowanie.konta', $tekst, 'wsm', 'konta skopiowane z ' . $z['kod'], $z['kod'] . ' → ' . $c['kod']);
        echo $z['kod'] . ' → ' . $c['kod'] . ' : ' . count($konta) . ' compte(s) (avant : ' . $avant . ")\n";
        break;
    case 'logowanie':
        // Pour le journal du déploiement (public) : des codes, des noms de sites, des nombres et
        // des dates — jamais un numéro de téléphone ni un jeton.
        require_once __DIR__ . '/logowanie_wsb.php';
        wsb_schema($pdo);
        foreach (wsb_sklepy_lista($pdo) as $s) {
            $ns = wsb_sklep_ns($s['kod']);
            $st = $pdo->prepare("SELECT zmieniono FROM wsb_integracje WHERE boutique = ? AND cle = 'logowanie.konta'");
            $st->execute([$ns]);
            $kiedy = $st->fetchColumn();
            $k = wsb_klucze($ns, true);
            echo $s['kod'], ' (nr ', $s['id'], ' : ', implode(' + ', $s['strony']), $s['aktywny'] ? '' : ', désactivé', ') : ',
                 $kiedy === false ? 'aucune liste' : ('liste du ' . $kiedy . ', ' . (isset($k['logowanie.konta']) ? count(wsb_konta($s['kod'])) . ' compte(s)' : 'ILLISIBLE')), "\n";
        }
        foreach ($pdo->query("SELECT boutique, zmieniono FROM wsb_integracje WHERE cle = 'logowanie.konta' ORDER BY boutique")->fetchAll() as $r) {
            echo 'ligne logowanie.konta sous « ', $r['boutique'], ' » (', $r['zmieniono'], ")\n";
        }
        $w = wsb_klucze(WSB_LOG_NS_WSB, true);
        echo 'smsapiwsb : ', isset($w['smsapiwsb.token']) ? 'jeton posé' : 'pas de jeton (celui du siège sert)', "\n";
        break;
    default:
        sortir('usage : centrala_cli.php schema | enregistrer <slug> <nom> <domaine> | cle <slug> | zapisz <slug> <cle> (< valeur) | logowanie', 2);
}
