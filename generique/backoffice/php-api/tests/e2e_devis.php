<?php
// ============================================================================
//  e2e_devis.php, les devis clients de l'espace Trooper (lot 1).
//  Base SQLite temporaire. Usage : php tests/e2e_devis.php
//  Les sections se suivent dans l'ordre des tâches et partagent leurs variables.
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$tmp = sys_get_temp_dir() . '/wsm-devis-' . getmypid();
@mkdir("$tmp/media", 0775, true);
putenv("WSM_SQLITE_PATH=$tmp/base.sqlite");
putenv('WSM_DB_ENGINE=sqlite');
putenv("WSM_MEDIA_DIR=$tmp/media");
putenv("WSM_DATA_DIR=$tmp");
register_shutdown_function(fn() => shell_exec('rm -rf ' . escapeshellarg($tmp)));

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/delivery.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/katalog.php';
require_once dirname(__DIR__) . '/shop.php';
require_once dirname(__DIR__) . '/mail.php';
require_once dirname(__DIR__) . '/agenci.php';
wsm_config_overlay(['shop_url' => 'https://trooper.test/shop', 'anthropic_api_key' => '']);
$pdo = wsm_bootstrap();
wsm_mail_transport(fn(array $m) => [true, '']);
wsm_ai_pret($pdo);

echo "webshop, end-to-end devis clients (Trooper)\n\n";

$fid  = wsm_ai_firma_creer($pdo, 'Boulangerie Test', 'boulangerie@exemple.test', 'essai');
$fid2 = wsm_ai_firma_creer($pdo, 'Autre Client', 'autre@exemple.test', 'essai');
$admin    = wsm_ai_membre($pdo, $fid, 'boulangerie@exemple.test');   // le propriétaire : administrateur
$membre2  = wsm_ai_membre($pdo, $fid2, 'autre@exemple.test');
$posteId  = wsm_ai_poste_assurer($pdo, $fid, 'commercial', 'essai', 60);
wsm_ai_poste_assurer($pdo, $fid2, 'commercial', 'essai', 60);
$firma = wsm_ai_firma($pdo, $fid);
wsm_ai_membre_enregistrer($pdo, $firma, $admin, 'commercial@exemple.test', 'Camille Commercial', 'collaborateur', [$posteId], false);
$commercial = wsm_ai_membre($pdo, $fid, 'commercial@exemple.test');
ok('en-tête : le commercial utilise le poste, sans valider',
    wsm_ai_cat_peut($pdo, $firma, $commercial, 'utiliser') && !wsm_ai_cat_peut($pdo, $firma, $commercial, 'valider'));

echo "-- 1. données --\n";
$csv = "ref;nom;categorie;prix;prix_pro;tva\n"
     . "C1;Pain de campagne 1 kg;Pains;4,50;3,90;6\n"
     . "B1;Baguette tradition;Pains;1,20;1,05;6 %\n"
     . "K1;Cookie noisette;Pâtisseries;1,50;;5,5\n";
$r = wsm_ai_produits_importer_csv($pdo, $fid, $csv, 'test');
ok('import : prix pro et TVA', $r['crees'] === 3 && $r['erreurs'] === [], $r);
$pp = array_column(wsm_ai_produits($pdo, $fid), null, 'ref');
ok('prix pro en centimes', $pp['C1']['prix_pro_cents'] === 390 && $pp['B1']['prix_pro_cents'] === 105);
ok('sans prix pro : null', $pp['K1']['prix_pro_cents'] === null);
ok('TVA en points de base', $pp['B1']['tva_bp'] === 600 && $pp['K1']['tva_bp'] === 550);
$r = wsm_ai_produits_importer_csv($pdo, $fid, "ref;nom;prix;tva\nX;X;1;140\n", 'test');
ok('TVA hors bornes : erreur de ligne', $r['erreurs'][0]['ligne'] === 2);
ok('lecture de la TVA', wsm_ai_produits_tva('5.5') === 550 && wsm_ai_produits_tva('21 %') === 2100 && wsm_ai_produits_tva('0') === 0 && wsm_ai_produits_tva('') === null);
$f = wsm_ai_firma($pdo, $fid);
[$okM] = wsm_ai_firma_mentions_ecrire($pdo, $f, $admin, ['raison' => 'Fournil Mercier SRL', 'adresse' => 'Rue de Fer 12', 'cp' => '5000', 'ville' => 'Namur',
        'pays' => 'BE', 'tva' => 'BE 0123.456.789', 'iban' => 'be71096123456769', 'tel' => '081 00 00 00']);
ok('IBAN valide enregistré', $okM && wsm_ai_firma_mentions(wsm_ai_firma($pdo, $fid))['iban'] === 'BE71 0961 2345 6769');
[$okX, $msgX] = wsm_ai_firma_mentions_ecrire($pdo, $f, $admin, ['iban' => 'BE00 0000 0000 0001']);
ok('IBAN faux refusé', !$okX && $msgX === "L'IBAN n'est pas valide.");
ok('écriture partielle : le reste ne bouge pas', wsm_ai_firma_mentions(wsm_ai_firma($pdo, $fid))['ville'] === 'Namur');
ok('un commercial n\'écrit pas les mentions', !wsm_ai_firma_mentions_ecrire($pdo, $f, $commercial, ['ville' => 'Liège'])[0]);
ok('un administrateur d\'une autre entreprise non plus', !wsm_ai_firma_mentions_ecrire($pdo, $f, $membre2, ['ville' => 'Liège'])[0]);
[$okV] = wsm_ai_firma_mentions_ecrire($pdo, $f, $admin, ['iban' => '']);
ok('IBAN vide : effacé', $okV && wsm_ai_firma_mentions(wsm_ai_firma($pdo, $fid))['iban'] === '');
ok('raison sociale vide : le nom', wsm_ai_firma_mentions(wsm_ai_firma($pdo, $fid2))['raison'] === 'Autre Client' && wsm_ai_firma_mentions(wsm_ai_firma($pdo, $fid2))['email'] === 'autre@exemple.test');

echo "\n-- 2. stockage --\n";
wsm_ai_firma_mentions_ecrire($pdo, $f, $admin, ['iban' => 'BE71 0961 2345 6769']);   // la section 1 l'a effacé
[$okR] = wsm_ai_devis_regles_ecrire($pdo, $f, $admin, ['tva_defaut' => 600, 'immediate_max_pct' => 5, 'accord_membre_id' => (int) $admin['id']]);
ok('règles écrites', $okR && wsm_ai_devis_regles($pdo, $fid)['immediate_max_pct'] === 5);
ok('règles : un commercial ne les écrit pas', !wsm_ai_devis_regles_ecrire($pdo, $f, $commercial, ['tva_defaut' => 0])[0]);
ok('règles : un membre d\'une autre entreprise non plus', !wsm_ai_devis_regles_ecrire($pdo, $f, $membre2, ['tva_defaut' => 0])[0]);
ok('règles : accord par un étranger refusé', !wsm_ai_devis_regles_ecrire($pdo, $f, $admin, ['accord_membre_id' => (int) $membre2['id']])[0]);
[$okC, , $cid] = wsm_ai_client_ecrire($pdo, $f, $commercial, ['societe' => 'Brasserie Garnier', 'contact' => 'Paul Garnier', 'email' => 'paul@exemple.test', 'adresse' => 'Rue Fictive 8', 'tarif' => 'pro']);
ok('client créé', $okC && $cid > 0);
ok('client : e-mail faux refusé', !wsm_ai_client_ecrire($pdo, $f, $commercial, ['societe' => 'X', 'email' => 'pas-un-email'])[0]);
ok('client : sans société ni contact refusé', !wsm_ai_client_ecrire($pdo, $f, $commercial, ['email' => 'a@exemple.test'])[0]);
ok('client : tarif inconnu refusé', !wsm_ai_client_ecrire($pdo, $f, $commercial, ['societe' => 'X', 'tarif' => 'gratuit'])[0]);
ok('client : une autre entreprise ne le lit pas', wsm_ai_client($pdo, $fid2, $cid) === null && wsm_ai_client($pdo, $fid, $cid)['societe'] === 'Brasserie Garnier');
ok('client : une autre entreprise ne le modifie pas', !wsm_ai_client_ecrire($pdo, $f, $membre2, ['societe' => 'Pirate'], $cid)[0]);
[$ok1, , $d1] = wsm_ai_devis_creer($pdo, $f, $commercial, ['client_id' => $cid, 'titre' => 'Pains du midi']);
[$ok2, , $d2] = wsm_ai_devis_creer($pdo, $f, $commercial, ['client_id' => $cid]);
$an = date('Y');
ok('numéros qui se suivent', wsm_ai_devis_un($pdo, $fid, $d1)['numero'] === "D-$an-0001" && wsm_ai_devis_un($pdo, $fid, $d2)['numero'] === "D-$an-0002");
ok('devis : un membre étranger ne crée pas', !wsm_ai_devis_creer($pdo, $f, $membre2, [])[0]);
[, , $dx] = wsm_ai_devis_creer($pdo, wsm_ai_firma($pdo, $fid2), $membre2, []);
ok('autre entreprise : sa propre suite', wsm_ai_devis_un($pdo, $fid2, $dx)['numero'] === "D-$an-0001" && wsm_ai_devis_un($pdo, $fid, $dx) === null);
ok('devis d\'une autre entreprise : pas modifiable', !wsm_ai_devis_maj($pdo, $f, $commercial, $dx, ['titre' => 'x'])[0]);
$ids = array_column(wsm_ai_produits($pdo, $fid), 'id', 'ref');
wsm_ai_produits_importer_csv($pdo, $fid2, "ref;nom;prix\nZ1;Produit étranger;2,00\n", 'test');
$zid = (int) array_column(wsm_ai_produits($pdo, $fid2), 'id', 'ref')['Z1'];
ok('produit d\'une autre entreprise refusé', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['produit_id' => $zid, 'qte' => 1, 'option' => false]])[0]);
ok('produit inconnu refusé', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['produit_id' => 999999, 'qte' => 1, 'option' => false]])[0]);
ok('quantité négative refusée à l\'ajout', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['produit_id' => $ids['C1'], 'qte' => -3, 'option' => false]])[0]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['produit_id' => $ids['C1'], 'qte' => 20, 'option' => false]]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['produit_id' => $ids['B1'], 'qte' => 40, 'option' => false], 'recurrence' => 'livraison', 'livraisons_mois' => 13, 'livraison' => true]);
$d = wsm_ai_devis_un($pdo, $fid, $d1);
ok('prix au tarif pro, total du mois', $d['lignes'][0]['prix_cents'] === 390 && $d['calc']['mois']['ht'] === 156000, $d['calc']);
ok('quantité 0 refusée', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['lignes' => [0 => ['qte' => 0]]])[0]);
ok('quantité négative refusée', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['lignes' => [0 => ['qte' => -2]]])[0]);
ok('quantité trop grande refusée', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['lignes' => [0 => ['qte' => 100001]]])[0]);
ok('index de ligne hors bornes refusé', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['lignes' => [9 => ['qte' => 1]]])[0] && !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['retirer' => 9])[0]);
ok('32 livraisons refusées', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['livraisons_mois' => 32])[0]);
ok('récurrence inconnue refusée', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['recurrence' => 'jamais'])[0]);
ok('remise au-delà du plafond refusée', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['remise_pct' => 6])[0]);
ok('remise négative refusée', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['remise_pct' => -1])[0]);
ok('remise dans le plafond acceptée', wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['remise_pct' => 5])[0] && wsm_ai_devis_un($pdo, $fid, $d1)['remise_pct'] === 5);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['remise_pct' => 0]);
ok('ligne libre : libellé vide refusé', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['libelle' => ' ', 'qte' => 1, 'prix_cents' => 100, 'tva_bp' => 600]])[0]);
ok('ligne libre : prix négatif refusé', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['libelle' => 'Frais', 'qte' => 1, 'prix_cents' => -1, 'tva_bp' => 600]])[0]);
ok('ligne libre : prix trop haut refusé', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['libelle' => 'Frais', 'qte' => 1, 'prix_cents' => 100000001, 'tva_bp' => 600]])[0]);
ok('ligne libre : TVA hors bornes refusée', !wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['libelle' => 'Frais', 'qte' => 1, 'prix_cents' => 100, 'tva_bp' => 10001]])[0]);
ok('ligne libre acceptée', wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['libelle' => 'Mise en place', 'qte' => 1, 'prix_cents' => 5000, 'tva_bp' => 2100]])[0]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['retirer' => 2]);
ok('retrait de la ligne libre', count(wsm_ai_devis_un($pdo, $fid, $d1)['lignes']) === 2);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['produit_id' => $ids['K1'], 'qte' => 5, 'option' => false]]);
[$okP, $msgP] = wsm_ai_devis_statut($pdo, $f, $admin, $d1, 'pret');
ok('non chiffré : « Prêt » refusé', !$okP && str_contains($msgP, 'Cookie noisette'), $msgP);
ok('K1 sans prix pro : pas de « produit retiré »', !in_array('produit_retire', array_column(wsm_ai_devis_un($pdo, $fid, $d1)['controles'], 'cle'), true));
ok('« Prêt » : le commercial n\'a pas le droit', !wsm_ai_devis_statut($pdo, $f, $commercial, $d1, 'pret')[0]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['retirer' => 2]);
wsm_ai_produits_importer_csv($pdo, $fid, "ref;nom;categorie;prix;prix_pro;tva\nC1;Pain de campagne 1 kg;Pains;4,50;4,10;6\nB1;Baguette tradition;Pains;1,20;1,05;6\n", 'test');
$d = wsm_ai_devis_un($pdo, $fid, $d1);
ok('tarif changé : le devis garde 3,90 €, le contrôle le dit', $d['lignes'][0]['prix_cents'] === 390 && in_array('prix_change', array_column($d['controles'], 'cle'), true));
ok('« Prêt » accepté sans alerte', wsm_ai_devis_statut($pdo, $f, $admin, $d1, 'pret')[0]);
ok('passage interdit : pret vers accepte', !wsm_ai_devis_statut($pdo, $f, $admin, $d1, 'accepte')[0]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['titre' => 'Pains du midi, 3 fois par semaine']);
ok('modifié : repasse brouillon', wsm_ai_devis_un($pdo, $fid, $d1)['statut'] === 'brouillon');
wsm_ai_produits_importer_csv($pdo, $fid, "ref;nom;categorie;prix;prix_pro;tva\nC1;Pain de campagne 1 kg;Pains;4,50;4,10;6\nB1;Baguette tradition;Pains;1,20;1,05;6\nK1;Cookie noisette;Pâtisseries;1,50;;5,5\n", 'test');
[, , $d3] = wsm_ai_devis_creer($pdo, $f, $commercial, []);
wsm_ai_devis_maj($pdo, $f, $commercial, $d3, ['ajouter' => ['produit_id' => $ids['K1'], 'qte' => 2, 'option' => false]]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d3, ['ajouter' => ['produit_id' => $ids['C1'], 'qte' => 2, 'option' => false]]);
ok('sans client : prix public', wsm_ai_devis_un($pdo, $fid, $d3)['lignes'][1]['prix_cents'] === 450);
wsm_ai_devis_maj($pdo, $f, $commercial, $d3, ['client_id' => $cid]);
$x = wsm_ai_devis_un($pdo, $fid, $d3);
ok('client pro posé : rechiffré au tarif pro', $x['lignes'][1]['prix_cents'] === 410 && $x['lignes'][0]['prix_cents'] === null, $x['lignes']);
[$okQ, $msgQ] = wsm_ai_devis_statut($pdo, $f, $admin, $d3, 'pret');
ok('rechiffré : « Prêt » refusé, Cookie noisette nommé', !$okQ && str_contains($msgQ, 'Cookie noisette'), $msgQ);
ok('rechiffré : pas de « produit retiré »', !in_array('produit_retire', array_column($x['controles'], 'cle'), true));
ok('la liste, du plus récent au plus ancien', array_column(wsm_ai_devis_liste($pdo, $fid), 'id') === [$d3, $d2, $d1]);
ok('expiré se calcule', wsm_ai_devis_etat(['statut' => 'envoye', 'valide_jusqu' => '2026-01-10'], '2026-02-01') === 'expire' && wsm_ai_devis_etat(['statut' => 'brouillon', 'valide_jusqu' => '2026-01-10'], '2026-02-01') === 'brouillon');

echo "\n-- 3. document --\n";
// L'état attendu de $d1 : 20 pains à 3,90 € et 40 baguettes à 1,05 €, 13 livraisons, livraison comptée.
$d = wsm_ai_devis_un($pdo, $fid, $d1);
$bon = count($d['lignes']) === 2 && $d['lignes'][0]['prix_cents'] === 390 && $d['lignes'][0]['qte'] === 20 && $d['lignes'][1]['prix_cents'] === 105
    && $d['lignes'][1]['qte'] === 40 && $d['livraisons_mois'] === 13 && $d['livraison'] && $d['remise_pct'] === 0;
if (!$bon) {
    for ($i = count($d['lignes']) - 1; $i >= 0; $i--) wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['retirer' => $i]);
    wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['produit_id' => $ids['C1'], 'qte' => 20, 'option' => false]]);
    wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['produit_id' => $ids['B1'], 'qte' => 40, 'option' => false], 'recurrence' => 'livraison', 'livraisons_mois' => 13, 'livraison' => true, 'remise_pct' => 0]);
}
wsm_ai_firma_mentions_ecrire($pdo, $f, $admin, ['iban' => 'BE71 0961 2345 6769']);
require_once dirname(__DIR__, 3) . '/trooper/devis_rendu.php';
ok('montant : espace fine entre milliers, insécable avant €', tr_dv_montant(156000, 'fr') === "1\u{202F}560,00\u{00A0}€" && tr_dv_montant(156000, 'nl') === "1\u{202F}560,00\u{00A0}€" && tr_dv_montant(-5, 'fr') === "\u{2212}0,05\u{00A0}€");

$srv = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr((string) stream_socket_get_name($srv, false), ':'), 1);
fclose($srv);
$journalSrv = "$tmp/serveur.log";
$env = 'WSM_DB_ENGINE=sqlite WSM_SQLITE_PATH=' . escapeshellarg("$tmp/base.sqlite") . ' WSM_DATA_DIR=' . escapeshellarg($tmp)
     . ' WSM_MEDIA_DIR=' . escapeshellarg("$tmp/media") . ' WSM_DESIGN_SYSTEM=trooper-agents';
$pidSrv = (int) trim((string) shell_exec("$env " . escapeshellarg(PHP_BINARY) . " -d display_errors=0 -d log_errors=1 -S 127.0.0.1:$port -t " . escapeshellarg(dirname(__DIR__, 3))
     . ' > ' . escapeshellarg($journalSrv) . ' 2>&1 & echo $!'));
register_shutdown_function(function () use ($pidSrv) { if ($pidSrv > 0) @exec("kill $pidSrv 2>/dev/null"); });
$jarre = "$tmp/cookies.txt";
$http = function (string $q, array|string|null $post = null) use ($port, $jarre): array {
    $ch = curl_init("http://127.0.0.1:$port/trooper/" . $q);
    $h = [];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEFILE => $jarre, CURLOPT_COOKIEJAR => $jarre,
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$h) { if (str_contains($l, ':')) { [$k, $v] = explode(':', $l, 2); $h[strtolower(trim($k))] = trim($v); } return strlen($l); }]);
    if ($post !== null) curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post]);
    $b = curl_exec($ch);
    $r = ['code' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'h' => $h, 'body' => (string) $b];
    curl_close($ch);
    return $r;
};
$csrf = fn(string $html) => preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $x) ? $x[1] : '';
for ($i = 0; $i < 50 && $http('?p=connexion')['code'] === 0; $i++) usleep(100000);
$ouvrirSession = function (string $email) use ($pdo, $http, $csrf, $jarre) {
    @unlink($jarre);
    $j = wsm_ai_jeton_creer($pdo, $email, 'connexion', '', 30);
    return $http('?p=lien', ['_csrf' => $csrf($http('?p=lien&j=' . $j)['body']), 'j' => $j]);
};
$propre = fn(string $b) => !str_contains($b, "\u{2014}") && !str_contains($b, 'Warning') && !str_contains($b, 'Fatal error');
$sc = $ouvrirSession('boulangerie@exemple.test');
ok('document : le propriétaire ouvre sa session', $sc['code'] === 303 && !str_contains($sc['h']['location'] ?? '', 'connexion'), [$sc['code'], substr((string) @file_get_contents($journalSrv), 0, 300)]);
$h = $http("?p=devis-imprimer&id=$d1");
$plat = str_replace(["\u{202F}", "\u{00A0}"], ' ', $h['body']);
ok('document : numéro et client', $h['code'] === 200 && str_contains($h['body'], "D-$an-0001") && str_contains($h['body'], 'Brasserie Garnier') && $propre($h['body']), [$h['code'], substr((string) @file_get_contents($journalSrv), 0, 300)]);
ok('document : totaux du mois', str_contains($plat, '1 560,00') && str_contains($plat, '1 653,60'));
ok('document : A4, impression par le navigateur', str_contains($h['body'], 'size: A4') && str_contains($h['body'], 'window.print()'));
ok('document : mentions ; brouillon : « Projet, non valable », sans bon pour accord', str_contains($h['body'], 'BE71 0961 2345 6769') && str_contains($h['body'], 'Projet, non valable') && !str_contains($h['body'], 'Bon pour accord'));
ok('document : pas de trooper.css', !str_contains($h['body'], 'trooper.css'));
ok('document : libellés de la maquette', str_contains($plat, 'Par livraison, HT') && str_contains($plat, 'TVA 6 %') && str_contains($plat, 'Par livraison, TTC') && str_contains($plat, 'Par mois (13 livraisons), HT'));
ok('document : valable jusqu\'au', str_contains($h['body'], 'Valable jusqu&#039;au'));
ok('document : charte par défaut', str_contains($h['body'], '--v:#1B1F4B') && str_contains($h['body'], 'Baloo 2'));
ok('autre entreprise : 404 sans corps', ($r = $http("?p=devis-imprimer&id=$dx"))['code'] === 404 && trim($r['body']) === '');
ok('identifiant inconnu : 404 sans corps', ($r = $http('?p=devis-imprimer&id=999999'))['code'] === 404 && trim($r['body']) === '');
// Un produit non chiffré, une option, la fidélité, le néerlandais.
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['produit_id' => $ids['K1'], 'qte' => 5, 'option' => false]]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['ajouter' => ['libelle' => 'Croissants du vendredi', 'qte' => 30, 'prix_cents' => 95, 'tva_bp' => 600, 'option' => true]]);
$h = $http("?p=devis-imprimer&id=$d1");
ok('document : « à chiffrer » et « En option »', str_contains($h['body'], 'à chiffrer') && str_contains($h['body'], 'En option') && str_contains($h['body'], 'Croissants du vendredi'), $h['code']);
wsm_ai_devis_regles_ecrire($pdo, $f, $admin, ['fidelite' => ['pct' => 3, 'des_mois' => 3]]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['langue' => 'nl']);
$h = $http("?p=devis-imprimer&id=$d1");
ok('document : néerlandais, sans le français', $h['code'] === 200 && str_contains($h['body'], 'lang="nl"') && !str_contains($h['body'], 'Bon pour accord') && !str_contains($h['body'], 'Par livraison'), $h['code']);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['langue' => 'fr']);
$h = $http("?p=devis-imprimer&id=$d1");
ok('document : fidélité', str_contains(str_replace("\u{00A0}", ' ', $h['body']), "Dès le 3e mois, fidélité \u{2212}3 %"), $h['code']);
ok('document : titres en police sans empattement, Baloo 2 par défaut', str_contains($h['body'], "--f-titre:'Baloo 2', system-ui, sans-serif") && !str_contains($h['body'], 'Georgia') && str_contains($h['body'], "--f-texte:'Work Sans', system-ui, sans-serif"));
ok('polices par défaut : fonts.css du design system lié', str_contains(tr_dv_polices_liens(['couleurs' => [], 'typos' => []], '../shop/ds/fonts.css'), 'href="../shop/ds/fonts.css"') && tr_dv_polices_liens(['couleurs' => [], 'typos' => []], '') === '');
ok('polices de la charte : lien Google conservé', str_contains(tr_dv_polices_liens(['typos' => [['nom' => 'Lora', 'source' => 'https://fonts.googleapis.com/css2?family=Lora']]], ''), 'fonts.googleapis.com'));
ok('charte à police serif : le titre finit en sans', str_contains(tr_dv_variables(['typos' => [['nom' => 'Lora']]]), "'Lora', system-ui, sans-serif"));
// Un devis ponctuel (une fois) : 5,5 % et 6 %, une remise.
[, , $d4] = wsm_ai_devis_creer($pdo, $f, $commercial, ['client_id' => $cid, 'titre' => 'Réception']);
wsm_ai_devis_maj($pdo, $f, $commercial, $d4, ['ajouter' => ['produit_id' => $ids['C1'], 'qte' => 10, 'option' => false]]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d4, ['ajouter' => ['libelle' => 'Biscuits', 'qte' => 10, 'prix_cents' => 1000, 'tva_bp' => 550]]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d4, ['remise_pct' => 5]);
$u = wsm_ai_devis_un($pdo, $fid, $d4);
$h4 = $http("?p=devis-imprimer&id=$d4");
$p4 = str_replace(["\u{202F}", "\u{00A0}"], ' ', $h4['body']);
ok('devis ponctuel : totaux sans bloc mensuel', $u['recurrence'] === 'une_fois' && $h4['code'] === 200 && str_contains($p4, 'Total HT') && str_contains($p4, 'Total TTC') && !str_contains($p4, 'Par mois') && !str_contains($p4, 'Par livraison'), $h4['code']);
ok('devis ponctuel : deux taux de TVA', str_contains($p4, 'TVA 5,5 %') && str_contains($p4, 'TVA 6 %'));
ok('devis ponctuel : la remise', str_contains($p4, 'Remise 5 %') && str_contains($p4, "\u{2212}" . number_format($u['calc']['remise_cents'] / 100, 2, ',', ' ') . ' €'), $u['calc']['remise_cents']);
ok('devis ponctuel : le TTC au centime', str_contains($p4, number_format($u['calc']['ttc'] / 100, 2, ',', ' ') . ' €'));
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['retirer' => 3]);
wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['retirer' => 2]);
wsm_ai_devis_regles_ecrire($pdo, $f, $admin, ['fidelite' => ['pct' => 0, 'des_mois' => 3]]);

echo "\n-- 4. atelier --\n";
$ouvrirSession('commercial@exemple.test');
$h = $http('?p=devis');
ok('liste : le devis, son numéro, son état', $h['code'] === 200 && str_contains($h['body'], "D-$an-0001") && str_contains($h['body'], 'Brouillon') && $propre($h['body']), [$h['code'], substr((string) @file_get_contents($journalSrv), -400)]);
ok('onglet Devis', str_contains($h['body'], 'aria-current="page">Devis'));
ok('liste : un seul bouton jaune, « Nouveau devis »', substr_count($h['body'], 'btn primaire') === 1 && str_contains($h['body'], 'Nouveau devis'));
ok('liste : le montant du mois', str_contains(str_replace(["\u{202F}", "\u{00A0}"], ' ', $h['body']), '1 560 € HT par mois'));
ok('liste : filtre « Acceptés » sans brouillon', !str_contains($http('?p=devis&f=acceptes')['body'], "D-$an-0001"));
for ($e = 1; $e <= 4; $e++) {
    $r = $http("?p=devis-atelier&id=$d1&e=$e");
    ok("étape $e : 200, « Étape $e sur 4 », un seul bouton jaune", $r['code'] === 200 && str_contains($r['body'], "Étape $e sur 4") && substr_count($r['body'], 'btn primaire') === 1 && $propre($r['body']), [$r['code'], substr_count($r['body'], 'btn primaire'), substr((string) @file_get_contents($journalSrv), -400)]);
}
$avant = count(wsm_ai_devis_un($pdo, $fid, $d1)['lignes']);
$f2 = $http("?p=devis-atelier&id=$d1&e=2")['body'];
ok('étape 2 : le contrôle en coches (ul.verif), comme la maquette', str_contains($f2, '<ul class="verif"><li') && !str_contains($f2, '<ul class="checks">'));
$r = $http("?p=devis-atelier&id=$d1&e=2", ['_csrf' => $csrf($f2), 'ajouter_produit' => (string) $ids['B1'], 'qte' => '10']);
ok('étape 2 : ajouter une ligne', $r['code'] === 303 && count(wsm_ai_devis_un($pdo, $fid, $d1)['lignes']) === $avant + 1, $r['code']);
$r = $http("?p=devis-atelier&id=$d1&e=2", ['_csrf' => $csrf($f2), 'libre_libelle' => 'Mise en place', 'libre_qte' => '1', 'libre_prix' => '12,50', 'libre_tva' => '21 %']);
$l = wsm_ai_devis_un($pdo, $fid, $d1)['lignes'];
$der = end($l);
ok('étape 2 : une ligne libre (euros et pourcent lus)', $r['code'] === 303 && $der['type'] === 'libre' && $der['prix_cents'] === 1250 && $der['tva_bp'] === 2100, $der);
$r = $http("?p=devis-atelier&id=$d1&e=2", ['_csrf' => $csrf($f2), 'libre_libelle' => 'Frais', 'libre_qte' => '1', 'libre_prix' => 'beaucoup', 'libre_tva' => '6']);
ok('étape 2 : prix illisible refusé', $r['code'] === 303 && count(wsm_ai_devis_un($pdo, $fid, $d1)['lignes']) === $avant + 2);
$n = count($l);
$q = ['_csrf' => $csrf($f2), 'recurrence' => 'livraison', 'livraisons_mois' => '13', 'livraison' => '1', 'remise_pct' => '0'];
for ($i = 0; $i < $n; $i++) $q["lignes[$i][qte]"] = (string) $l[$i]['qte'];
$q['lignes[0][qte]'] = '0';
$r = $http("?p=devis-atelier&id=$d1&e=2", $q);
$h = $http("?p=devis-atelier&id=$d1&e=2");
ok('étape 2 : quantité 0 refusée, message affiché, jamais 500', $r['code'] === 303 && $h['code'] === 200 && str_contains($h['body'], 'La quantité va de 1 à 100000.') && wsm_ai_devis_un($pdo, $fid, $d1)['lignes'][0]['qte'] === 20, [$r['code'], $h['code']]);
$q['lignes[0][qte]'] = '25';
$q["lignes[1][option]"] = '1';
$r = $http("?p=devis-atelier&id=$d1&e=2", $q);
$x = wsm_ai_devis_un($pdo, $fid, $d1);
ok('étape 2 : quantités et option enregistrées, étape 3 ensuite', $r['code'] === 303 && str_contains($r['h']['location'] ?? '', 'e=3') && $x['lignes'][0]['qte'] === 25 && !empty($x['lignes'][1]['option']) && empty($x['lignes'][0]['option']), [$r['code'], $r['h']['location'] ?? '']);
$r = $http("?p=devis-atelier&id=$d1&e=2", ['_csrf' => $csrf($f2), 'retirer' => (string) ($n - 1)] + $q);
ok('étape 2 : retirer une ligne', $r['code'] === 303 && count(wsm_ai_devis_un($pdo, $fid, $d1)['lignes']) === $n - 1);
$r = $http("?p=devis-atelier&id=$d1&e=2", ['_csrf' => 'faux', 'ajouter_produit' => (string) $ids['B1'], 'qte' => '1']);
ok('étape 2 : jeton faux refusé', in_array($r['code'], [303, 400], true) && count(wsm_ai_devis_un($pdo, $fid, $d1)['lignes']) === $n - 1, $r['code']);
$f3 = $http("?p=devis-atelier&id=$d1&e=3")['body'];
$r = $http("?p=devis-atelier&id=$d1&e=3", ['_csrf' => $csrf($f3), 'titre' => 'Pains du midi', 'intro' => 'Merci pour votre demande.', 'validite' => '15', 'paiement' => 'À la livraison',
    'debut' => 'Lundi 4 janvier', 'livraison_txt' => 'Avant 10 h', 'prix_fermes' => '6', 'modification' => 'La veille avant 14 h']);
$x = wsm_ai_devis_un($pdo, $fid, $d1);
ok('étape 3 : conditions, introduction et titre', $r['code'] === 303 && $x['conditions']['paiement'] === 'À la livraison' && $x['conditions']['prix_fermes'] === '6' && $x['intro'] === 'Merci pour votre demande.' && $x['valide_jusqu'] === date('Y-m-d', strtotime('+15 days')), $x['conditions']);
$f1 = $http("?p=devis-atelier&id=$d1&e=1")['body'];
ok('étape 1 : la validité du devis (15 jours), pas celle des règles', str_contains($f1, '15 jours') && !str_contains($f1, '30 jours'));
ok('étape 1 : le client et la demande', str_contains($f1, 'Brasserie Garnier') && str_contains($f1, 'name="demande"'));
$r = $http("?p=devis-atelier&id=$d1&e=1", ['_csrf' => $csrf($f1), 'client_id' => (string) $cid, 'demande' => 'Pain pour la brasserie', 'langue' => 'fr', 'magasin_id' => '999999']);
ok('étape 1 : magasin inconnu refusé', $r['code'] === 303 && wsm_ai_devis_un($pdo, $fid, $d1)['demande'] !== 'Pain pour la brasserie');
$r = $http("?p=devis-atelier&id=$d1&e=1", ['_csrf' => $csrf($f1), 'client_id' => (string) $cid, 'demande' => 'Pain pour la brasserie', 'langue' => 'fr', 'magasin_id' => '0']);
ok('étape 1 : la demande enregistrée, étape 2 ensuite', $r['code'] === 303 && str_contains($r['h']['location'] ?? '', 'e=2') && wsm_ai_devis_un($pdo, $fid, $d1)['demande'] === 'Pain pour la brasserie');
$f0 = $http('?p=devis-atelier&e=1');
ok('nouveau devis : l\'étape 1 sans numéro', $f0['code'] === 200 && str_contains($f0['body'], 'Étape 1 sur 4') && substr_count($f0['body'], 'btn primaire') === 1 && $propre($f0['body']));
$r = $http('?p=devis-atelier&e=1', ['_csrf' => $csrf($f0['body']), 'client_id' => '0', 'societe' => 'Le Comptoir', 'contact' => 'Claire Fontaine', 'adresse' => 'Place Exemple 2', 'tarif' => 'public', 'demande' => 'Pains', 'langue' => 'nl']);
$nouveau = wsm_ai_devis_liste($pdo, $fid)[0];
ok('nouveau devis : client créé, devis numéroté, langue NL', $r['code'] === 303 && ($nouveau['client']['societe'] ?? '') === 'Le Comptoir' && $nouveau['langue'] === 'nl' && str_contains($r['h']['location'] ?? '', 'id=' . $nouveau['id']), [$r['code'], $nouveau['numero']]);
$h = $http("?p=devis-atelier&id=$d1&e=4");
ok('étape 4 : le document à l\'écran', str_contains($h['body'], 'class="dv-doc'));
ok('étape 4 : les contrôles gardent leurs pastilles (ul.checks)', str_contains($h['body'], '<ul class="checks">') && !str_contains($h['body'], '<ul class="verif">'));
ok('étape 4 : le lien d\'impression, nouvel onglet', str_contains($h['body'], 'p=devis-imprimer&amp;id=' . $d1 . '" target="_blank"'));
ok('étape 4 : le commercial ne change pas l\'état', !str_contains($h['body'], 'name="statut"'));
$rg = $http('?p=devis-regles');
// L'en-tête de l'espace porte le formulaire de déconnexion : on le met de côté.
ok('règles : lecture seule pour un commercial', $rg['code'] === 200 && !preg_match('/<form method="post"(?! action="\.\/\?p=sortie")/', $rg['body']) && $propre($rg['body']));
ok('règles : une ligne par catégorie', str_contains($rg['body'], 'Pains') && str_contains($rg['body'], 'Pâtisseries'));
$r = $http('?p=devis-regles', ['_csrf' => $csrf($rg['body']), 'validite_jours' => '60']);
ok('règles : un commercial ne les écrit pas', wsm_ai_devis_regles($pdo, $fid)['validite_jours'] === 30, $r['code']);
ok('atelier d\'un autre client : 404', $http("?p=devis-atelier&id=$dx&e=1")['code'] === 404);
ok('atelier d\'un autre client : 404 aussi en POST', $http("?p=devis-atelier&id=$dx&e=3", ['_csrf' => $csrf($f3), 'titre' => 'Pirate'])['code'] === 404 && wsm_ai_devis_un($pdo, $fid2, $dx)['titre'] !== 'Pirate');
$ouvrirSession('boulangerie@exemple.test');
$h = $http("?p=devis-atelier&id=$d1&e=4");
ok('étape 4 : l\'administrateur change l\'état', str_contains($h['body'], 'name="statut"'));
$r = $http("?p=devis-atelier&id=$d1&e=4", ['_csrf' => $csrf($h['body']), 'statut' => 'pret']);
ok('étape 4 : « Prêt » enregistré', $r['code'] === 303 && wsm_ai_devis_un($pdo, $fid, $d1)['statut'] === 'pret', [$r['code'], wsm_ai_devis_un($pdo, $fid, $d1)['controles']]);
$h = $http('?p=devis');
ok('liste : « Prêt » en ambre', str_contains($h['body'], '<span class="c-amb">Prêt</span>'));
$rg = $http('?p=devis-regles');
ok('règles : l\'administrateur a le formulaire et un seul bouton jaune', str_contains($rg['body'], 'name="validite_jours"') && substr_count($rg['body'], 'btn primaire') === 1 && $propre($rg['body']));
$r = $http('?p=devis-regles', ['_csrf' => $csrf($rg['body']), 'fidelite_pct' => '3', 'fidelite_des_mois' => '3', 'volume_pct' => '5', 'volume_seuil' => '2 000', 'immediate_max_pct' => '5',
    'accord_membre_id' => (string) $admin['id'], 'livraison_offerte_des' => '100', 'livraison_frais' => '8,00', 'livraison_tva' => '', 'tva_defaut' => '6',
    'tva_cat[Pains]' => '6', 'tva_cat[Pâtisseries]' => '5,5', 'prefixe' => 'D', 'validite_jours' => '45', 'paiement' => '30 jours fin de mois', 'prix_fermes_mois' => '3']);
$rr = wsm_ai_devis_regles($pdo, $fid);
ok('règles : enregistrées par le propriétaire (pourcent et euros convertis)', $r['code'] === 303 && $rr['validite_jours'] === 45 && $rr['volume']['seuil_cents'] === 200000 && $rr['livraison']['frais_cents'] === 800
    && $rr['tva_categories'] === ['Pains' => 600, 'Pâtisseries' => 550] && $rr['tva_defaut'] === 600 && $rr['livraison']['tva_bp'] === null && $rr['fidelite']['pct'] === 3, $rr);
$r = $http('?p=devis-regles', ['_csrf' => $csrf($rg['body']), 'tva_defaut' => '140', 'validite_jours' => '20']);
ok('règles : TVA hors bornes refusée, rien n\'est écrit', $r['code'] === 303 && wsm_ai_devis_regles($pdo, $fid)['validite_jours'] === 45);
wsm_ai_devis_regles_ecrire($pdo, $f, $admin, ['fidelite' => ['pct' => 0, 'des_mois' => 3], 'volume' => ['pct' => 0, 'seuil_cents' => 0], 'validite_jours' => 30]);

echo "\n-- 5. revue finale --\n";
$plat = fn(string $b) => str_replace(["\u{202F}", "\u{00A0}"], ' ', $b);
$statuts = fn(string $b) => preg_match_all('/name="statut" value="([a-z]+)"/', $b, $x) ? $x[1] : [];
// Critique 1 : un devis garde les règles de son calcul ; un brouillon prend les nouvelles quand on le modifie.
wsm_ai_devis_regles_ecrire($pdo, $f, $admin, ['fidelite' => ['pct' => 3, 'des_mois' => 3], 'livraison' => ['offerte_des_cents' => 100000, 'frais_cents' => 800, 'tva_bp' => null]]);
[, , $d5] = wsm_ai_devis_creer($pdo, $f, $commercial, ['client_id' => $cid, 'titre' => 'Livraisons de la brasserie']);
wsm_ai_devis_maj($pdo, $f, $commercial, $d5, ['ajouter' => ['produit_id' => $ids['C1'], 'qte' => 10, 'option' => false], 'recurrence' => 'livraison', 'livraisons_mois' => 13, 'livraison' => true]);
$avant5 = wsm_ai_devis_un($pdo, $fid, $d5);
$etapes5 = [wsm_ai_devis_statut($pdo, $f, $admin, $d5, 'pret'), wsm_ai_devis_statut($pdo, $f, $admin, $d5, 'envoye'), wsm_ai_devis_statut($pdo, $f, $admin, $d5, 'accepte')];
ok('figé : 10 × 4,10 € + 8,00 € de livraison, fidélité 3 %, Prêt puis Envoyé puis Accepté',
   $avant5['calc']['ht'] === 4900 && $avant5['calc']['ttc'] === 5194 && $avant5['calc']['fidelite'] !== null && array_column($etapes5, 0) === [true, true, true], [$avant5['calc'], $etapes5]);
wsm_ai_devis_regles_ecrire($pdo, $f, $admin, ['fidelite' => ['pct' => 0, 'des_mois' => 3], 'livraison' => ['offerte_des_cents' => 100000, 'frais_cents' => 1500, 'tva_bp' => null]]);
$apres5 = wsm_ai_devis_un($pdo, $fid, $d5);
ok('accepté : les règles changées ne le rechiffrent pas (livraison, TTC, fidélité)', $apres5['statut'] === 'accepte' && $apres5['calc']['livraison']['frais_cents'] === 800
   && $apres5['calc']['ttc'] === 5194 && $apres5['calc']['fidelite'] === $avant5['calc']['fidelite'], $apres5['calc']);
ok('accepté : la liste et le document disent le même HT', (int) array_column(wsm_ai_devis_liste($pdo, $fid), 'total_ht_cents', 'id')[$d5] === $apres5['calc']['ht']);
$h5 = $plat($http("?p=devis-imprimer&id=$d5")['body']);
ok('accepté : le document garde ses totaux et sa fidélité', str_contains($h5, '51,94 €') && str_contains($h5, "fidélité \u{2212}3 %") && !str_contains($h5, '15,00 €'));
[, , $d6] = wsm_ai_devis_creer($pdo, $f, $commercial, ['client_id' => $cid, 'titre' => 'Brouillon de la brasserie']);
wsm_ai_devis_maj($pdo, $f, $commercial, $d6, ['ajouter' => ['produit_id' => $ids['C1'], 'qte' => 10, 'option' => false], 'livraison' => true]);
ok('brouillon : chiffré avec les règles du moment', wsm_ai_devis_un($pdo, $fid, $d6)['calc']['livraison']['frais_cents'] === 1500);
wsm_ai_devis_regles_ecrire($pdo, $f, $admin, ['livraison' => ['offerte_des_cents' => 100000, 'frais_cents' => 1200, 'tva_bp' => null]]);
ok('brouillon non modifié : il garde les règles de son dernier calcul', wsm_ai_devis_un($pdo, $fid, $d6)['calc']['livraison']['frais_cents'] === 1500);
wsm_ai_devis_maj($pdo, $f, $commercial, $d6, ['titre' => 'Brouillon de la brasserie, modifié']);
$b6 = wsm_ai_devis_un($pdo, $fid, $d6);
ok('brouillon modifié : les nouvelles règles s\'appliquent', $b6['calc']['livraison']['frais_cents'] === 1200 && $b6['total_ht_cents'] === $b6['calc']['ht'], $b6['calc']['livraison']);
$pdo->prepare("UPDATE wsm_ai_devis SET regles_json = NULL WHERE id = ?")->execute([$d6]);
$lu6 = wsm_ai_devis_un($pdo, $fid, $d6);
$st6 = $pdo->prepare("SELECT regles_json FROM wsm_ai_devis WHERE id = ?");
$st6->execute([$d6]);
$j6 = json_decode((string) $st6->fetchColumn(), true);
$st6->closeCursor();
ok('devis d\'avant, sans règles gardées : il prend les règles du moment, une fois, et les garde', $lu6['calc']['livraison']['frais_cents'] === 1200 && ($j6['livraison']['frais_cents'] ?? null) === 1200, $j6);
wsm_ai_devis_regles_ecrire($pdo, $f, $admin, ['livraison' => ['offerte_des_cents' => 100000, 'frais_cents' => 900, 'tva_bp' => null]]);
ok('devis d\'avant : ensuite, il ne bouge plus', wsm_ai_devis_un($pdo, $fid, $d6)['calc']['livraison']['frais_cents'] === 1200);
wsm_ai_devis_regles_ecrire($pdo, $f, $admin, ['livraison' => ['offerte_des_cents' => 10000, 'frais_cents' => 800, 'tva_bp' => null]]);
$x1 = wsm_ai_devis_un($pdo, $fid, $d1);
[$okN] = wsm_ai_devis_maj($pdo, $f, $commercial, $d1, []);
[$okN2] = wsm_ai_devis_maj($pdo, $f, $commercial, $d1, ['titre' => $x1['titre'], 'intro' => $x1['intro'], 'conditions' => $x1['conditions'], 'livraison' => $x1['livraison'], 'remise_pct' => (string) $x1['remise_pct']]);
$y1 = wsm_ai_devis_un($pdo, $fid, $d1);
ok('Prêt : un enregistrement qui ne change rien le laisse Prêt, validité comprise', $x1['statut'] === 'pret' && $okN && $okN2 && $y1['statut'] === 'pret' && $y1['valide_jusqu'] === $x1['valide_jusqu'] && $y1['updated_at'] === $x1['updated_at'], [$x1['statut'], $y1['statut']]);

// Important 2 : un brouillon s'imprime marqué « Projet, non valable », sans bon pour accord.
$hb = $http("?p=devis-imprimer&id=$d6")['body'];
ok('brouillon imprimé : bandeau « Projet, non valable », sans « Bon pour accord »', str_contains($hb, 'Projet, non valable') && !str_contains($hb, 'Bon pour accord') && $propre($hb));
$hp = $http("?p=devis-imprimer&id=$d1")['body'];
ok('Prêt imprimé : sans bandeau, avec « Bon pour accord »', !str_contains($hp, 'Projet, non valable') && str_contains($hp, 'Bon pour accord'));
$ha = $http("?p=devis-imprimer&id=$d5")['body'];
ok('Accepté imprimé : sans bandeau, avec « Bon pour accord »', !str_contains($ha, 'Projet, non valable') && str_contains($ha, 'Bon pour accord'));
$e6 = $http("?p=devis-atelier&id=$d6&e=4")['body'];
ok('étape 4, brouillon : l\'aperçu porte le bandeau, sans bon pour accord', str_contains($e6, 'Projet, non valable') && !str_contains($e6, 'Bon pour accord'));
$e1 = $http("?p=devis-atelier&id=$d1&e=4")['body'];
ok('étape 4, Prêt : l\'aperçu sans bandeau, avec bon pour accord', !str_contains($e1, 'Projet, non valable') && str_contains($e1, 'Bon pour accord'));

// Important 3 : le paiement par défaut se dit dans la langue du devis ; un texte saisi reste tel quel.
[, , $d8] = wsm_ai_devis_creer($pdo, $f, $commercial, ['client_id' => $cid, 'langue' => 'nl']);
$hn = $plat($http("?p=devis-imprimer&id=$d8")['body']);
ok('devis NL, règles par défaut : le paiement en néerlandais', str_contains($hn, 'Betaling: 30 dagen einde maand.') && !str_contains($hn, 'jours fin de mois'), mb_substr(strstr($hn, 'Betaling') ?: '', 0, 60));
ok('devis NL brouillon : le bandeau en néerlandais', str_contains($hn, 'Ontwerp, niet geldig') && !str_contains($hn, 'Projet, non valable'));
ok('devis FR, règles par défaut : « Paiement : 30 jours fin de mois. »', str_contains($plat($hb), 'Paiement : 30 jours fin de mois.'));
ok('texte saisi : « Paiement : À la livraison. » tel quel', str_contains($plat($hp), 'Paiement : À la livraison.'));
$e8 = $http("?p=devis-atelier&id=$d8&e=3")['body'];
ok('étape 3 : le paiement par défaut en indication, dans la langue du devis, champ vide', (bool) preg_match('/name="paiement" value="" placeholder="30 dagen einde maand"/', $e8));
$rg5 = $http('?p=devis-regles')['body'];
ok('règles : le paiement par défaut en indication, champ vide', (bool) preg_match('/name="paiement" value="" class="long" aria-label="[^"]*" maxlength="120" placeholder="30 jours fin de mois"/', $rg5));

// Important 4 : une cellule prix_pro faite seulement de « € » ou d'espaces n'est pas un prix de 0 €.
$r = wsm_ai_produits_importer_csv($pdo, $fid2, "ref;nom;prix;prix_pro\nE1;Euro seul;2,00;€\nE2;Insécable;2,00;\u{00A0}\nE3;Fine et euro;2,00;\u{202F}€\nE4;Prix pro;2,00;1,50\u{00A0}€\n", 'test');
$pe = array_column(wsm_ai_produits($pdo, $fid2), 'prix_pro_cents', 'ref');
ok('prix_pro « € », insécable, espace fine : sans prix pro (null), jamais 0', $r['erreurs'] === [] && array_key_exists('E1', $pe) && $pe['E1'] === null && $pe['E2'] === null && $pe['E3'] === null && $pe['E4'] === 150, [$r, $pe]);

// Important 5 : l'étape 4 ne propose que les passages permis.
ok('passages permis', wsm_ai_devis_passages('brouillon') === ['pret'] && wsm_ai_devis_passages('pret') === ['brouillon', 'envoye']
   && wsm_ai_devis_passages('envoye') === ['accepte', 'refuse'] && wsm_ai_devis_passages('accepte') === [] && wsm_ai_devis_passages('refuse') === [] && wsm_ai_devis_passages('x') === []);
ok('étape 4, brouillon : « Passer en Prêt » seulement', $statuts($e6) === ['pret'] && str_contains($e6, 'Passer en Prêt'), $statuts($e6));
ok('étape 4, Prêt : « Repasser en brouillon » et « Marquer envoyé »', $statuts($e1) === ['brouillon', 'envoye'] && str_contains($e1, 'Repasser en brouillon') && str_contains($e1, 'Marquer envoyé'), $statuts($e1));
$e5 = $http("?p=devis-atelier&id=$d5&e=4")['body'];
ok('étape 4, Accepté : l\'état en texte, aucun bouton', $statuts($e5) === [] && str_contains($e5, '<b class="c-ok">Accepté</b>'), $statuts($e5));
wsm_ai_devis_statut($pdo, $f, $admin, $d1, 'envoye');
$e1 = $http("?p=devis-atelier&id=$d1&e=4")['body'];
ok('étape 4, Envoyé : « Accepté » et « Refusé »', $statuts($e1) === ['accepte', 'refuse'] && substr_count($e1, 'btn primaire') === 1 && $propre($e1), $statuts($e1));

// Mineur 6 : sans personne nommée, l'accord est celui d'un administrateur.
ok('accord sans personne nommée : « accord d\'un administrateur requis »', wsm_ai_devis_controle_texte(['niveau' => 'question', 'cle' => 'remise_accord', 'args' => ['3', '']]) === "remise de 3 % : accord d'un administrateur requis"
   && wsm_ai_devis_controle_texte(['niveau' => 'question', 'cle' => 'remise_accord', 'args' => ['3', 'Sophie']]) === 'remise de 3 % : accord de Sophie requis');

// Une base d'avant : la colonne des règles gardées s'ajoute (une base à part, aux trois tables d'avant).
$pdoAvant = new PDO("sqlite:$tmp/avant.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdoAvant->exec("CREATE TABLE wsm_ai_clients (id INTEGER PRIMARY KEY, firma_id INTEGER NOT NULL)");
$pdoAvant->exec("CREATE TABLE wsm_ai_devis_regles (firma_id INTEGER PRIMARY KEY, contenu_json TEXT NOT NULL DEFAULT '{}')");
$pdoAvant->exec("CREATE TABLE wsm_ai_devis (id INTEGER PRIMARY KEY, firma_id INTEGER NOT NULL, lignes_json TEXT NULL, statut TEXT NOT NULL DEFAULT 'brouillon')");
wsm_ai_devis_pret($pdoAvant);
ok('base d\'avant : la colonne regles_json ajoutée', in_array('regles_json', wsm_table_columns($pdoAvant, 'wsm_ai_devis'), true));

echo "\n$pass ✓, $fail ✗\n";
exit($fail ? 1 : 0);
