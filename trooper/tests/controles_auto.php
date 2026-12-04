<?php
// ============================================================================
//  Trooper — les contrôles automatiques (29/11/2026, Sam : « certaines questions ont une API spécifique, avec un si oui
//  et un si non ; la réponse peut être une notification, ou un SMS »). Faux cockpit (port 18995, les connexions semées
//  par outils_test.php), faux SMSAPI (18996), SQLite.
//      php trooper/tests/controles_auto.php
// ============================================================================
declare(strict_types=1);
require __DIR__ . '/outils_test.php';

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = tr_test_config('ctrl');
[$pk, $ps] = [18995, 18996];
putenv("FAUX_COCKPIT_JOURNAL=$tmp/cockpit.jsonl");
putenv("TROOPER_SMSAPI_URL=http://127.0.0.1:$ps");
putenv("FAUX_SMS_JOURNAL=$tmp/sms.jsonl");
tr_test_serveur(__DIR__ . '/faux_cockpit.php', $pk, $tmp);
tr_test_serveur(__DIR__ . '/faux_smsapi.php', $ps, $tmp);
require dirname(__DIR__) . '/src/tout.php';
// le faux cockpit, par sa connexion (src/connexions.php)
tr_test_semer_connexions($pk);
tr_reglage_ecrire('sms.smsapi_cle', 'sms-test-jeton-factice-1234567890', true);
tr_reglage_ecrire('acces.pdg', '+32470000001');
$fr = tr_personne_ecrire(['nom' => 'Franchisé Waterloo', 'telephone' => '+32470000014', 'profil' => 'franchise', 'magasins' => [['id' => 14, 'nom' => 'Waterloo']], 'actif' => true]);
$sms = fn() => is_file("$tmp/sms.jsonl") ? array_map(fn($l) => json_decode($l, true), file("$tmp/sms.jsonl", FILE_IGNORE_NEW_LINES)) : [];

echo "Lire une réponse, juger\n";
$d = ['semaines' => [['tickets' => 5], ['tickets' => 9]], 'items' => [1, 2, 3], 'total' => ['ca' => '1200.5']];
ok('chemins : a.b, dernier, premier, # (combien), absent = null', tr_ctrl_lire($d, 'semaines.dernier.tickets') === 9 && tr_ctrl_lire($d, 'semaines.premier.tickets') === 5
    && tr_ctrl_lire($d, 'items.#') === 3 && tr_ctrl_lire($d, 'total.ca') === '1200.5' && tr_ctrl_lire($d, 'total.marge') === null);
ok('règles : ≥, <, =, ≠, vide, non vide, contient ; valeur absente = ❓', tr_ctrl_juger(9, '>=', '9') === true && tr_ctrl_juger('1200.5', '<', '1000') === false
    && tr_ctrl_juger('fait', '=', 'fait') && tr_ctrl_juger(3, '!=', '4') && tr_ctrl_juger([], 'vide', '') && tr_ctrl_juger([1], 'non_vide', '')
    && tr_ctrl_juger('Photos en retard', 'contient', 'retard') && tr_ctrl_juger(null, '>=', '1') === null);

echo "Régler un contrôle\n";
$refus = function (array $in): bool { try { tr_controle_ecrire($in); return false; } catch (InvalidArgumentException $e) { return true; } };
$base = ['poste' => 'specialiste-marketing', 'question' => 'Le trafic de la semaine dépasse-t-il 1 000 clients ?', 'source' => 'cockpit',
    'chemin' => '/ventes/semaines?shop={shop}&vue=semaine&n=2', 'champ' => 'semaines.dernier.tickets', 'operateur' => '>=', 'valeur' => '1000', 'heure' => '18:00', 'actif' => true,
    'si_oui_action' => 'notification', 'si_oui_dest' => 'pdg', 'si_oui_message' => '{magasin} : {valeur} clients, bravo.',
    'si_non_action' => 'sms', 'si_non_dest' => 'franchise', 'si_non_message' => '{magasin} : {valeur} clients cette semaine, sous les 1 000. On en parle ?'];
ok('refusés : une route fermée (coffre-fort), une règle inconnue, un SMS sans message, une heure fausse', $refus(['chemin' => '/coffre/cles'] + $base)
    && $refus(['operateur' => '~'] + $base) && $refus(['si_non_message' => ''] + $base) && $refus(['heure' => '18h'] + $base));
$id = tr_controle_ecrire($base);
$c = tr_controles('specialiste-marketing')[0];
ok('enregistré, actif, chaque jour à 18:00', $c['id'] === $id && $c['actif'] === 1 && $c['heure'] === '18:00');

echo "Le tester (rien n'est envoyé)\n";
$l = tr_controle_verifier($c, false);
ok('magasin par magasin ({shop}) : Halle 1 200 → oui, Waterloo 800 → non', count($l) === 2 && $l[0]['magasin'] === 'Halle' && $l[0]['valeur'] === 1200 && $l[0]['oui'] === true
    && $l[1]['magasin'] === 'Waterloo' && $l[1]['oui'] === false, json_encode($l, JSON_UNESCAPED_UNICODE));
ok('… sans rien envoyer', $sms() === [] && !(int) tr_val("SELECT COUNT(*) FROM ai_tro_questions WHERE client_id = ? AND genre = 'alerte'", [tr_client()]));

echo "L'heure venue : si oui, si non\n";
tr_maj('ai_tro_controles', $id, ['dernier_le' => null]);   // l'essai d'avant date la vérification à maintenant : après 18 h, elle passerait pour faite
$r = tr_controles_echus(strtotime(date('Y-m-d') . ' 18:02'));
ok('à 18:02 : vérifié', ($r[$id] ?? '') === '1 non sur 2', json_encode($r, JSON_UNESCAPED_UNICODE));
$al = tr_un("SELECT * FROM ai_tro_questions WHERE client_id = ? AND genre = 'alerte'", [tr_client()]);
ok('si oui (Halle) : une notification au PDG (le dirigeant du client) dans Troop, avec le message', $al && (int) $al['personne_id'] === (int) tr_dirigeant()['id'] && $al['personne_id'] > 0 && $al['parole'] === 'Halle : 1200 clients, bravo.' && str_contains($al['texte'], 'Halle'));
$s = $sms();
ok('si non (Waterloo) : un SMS au franchisé du magasin, avec le message', count($s) === 1 && str_contains((string) ($s[0]['to'] ?? ''), '32470000014')
    && ($s[0]['message'] ?? '') === 'Waterloo : 800 clients cette semaine, sous les 1 000. On en parle ?', json_encode($s, JSON_UNESCAPED_UNICODE));
tr_controles_echus(strtotime(date('Y-m-d') . ' 18:30'));
$l2 = tr_controle_verifier(tr_controles('specialiste-marketing')[0], true);
ok('une fois par jour : ni second SMS ni seconde alerte', count($sms()) === 1 && (int) tr_val("SELECT COUNT(*) FROM ai_tro_questions WHERE client_id = ? AND genre = 'alerte'", [tr_client()]) === 1
    && $l2[1]['action'] === 'déjà envoyé aujourd\'hui');
ok('avant l\'heure : rien', tr_controles_echus(strtotime(date('Y-m-d', strtotime('+1 day')) . ' 17:00')) === []);

echo "Notification au franchisé, avec le rapport\n";
$id2 = tr_controle_ecrire(['question' => 'Le trafic tient-il au-dessus de 900 ?', 'valeur' => '900', 'heure' => '', 'si_oui_action' => 'rien', 'si_non_action' => 'notification', 'si_non_dest' => 'franchise',
    'si_non_message' => '{magasin} : {valeur} clients.'] + $base);
$t = tr_controles_tableau('specialiste-marketing');
ok('le rapport du poste reçoit le tableau de ses contrôles (question, magasin, valeur, réponse, suite)', str_contains($t, '| Contrôle automatique | Magasin | Valeur | Réponse | Suite |')
    && str_contains($t, '| Le trafic tient-il au-dessus de 900 ? | Waterloo | 800 | ❌ non | notification |'), $t);
ok('la notification « au franchisé » arrive dans SES questions à lui', (int) tr_val("SELECT personne_id FROM ai_tro_questions WHERE client_id = ? AND genre = 'alerte' AND parole = 'Waterloo : 800 clients.'", [tr_client()]) === $fr);

echo "Par Troop\n";
[$txt, $err] = tr_outil_executer('creer_controle', (object) ['actif' => true, 'question' => 'Halle a-t-il plus de 1 100 clients ?', 'chemin' => '/ventes/semaines?shop=12&vue=semaine&n=2', 'valeur' => '1100'], []);
ok('sans point haut ni point bas, Troop ne crée rien : il doit les demander au PDG', $err && str_contains($txt, 'DEMANDE'), $txt);
[$txt, $err] = tr_outil_executer('creer_controle', (object) (['actif' => true, 'question' => 'Halle a-t-il plus de 1 100 clients ?', 'chemin' => '/ventes/semaines?shop=12&vue=semaine&n=2', 'valeur' => '1100', 'point_haut' => 100, 'point_bas' => 60] + $base), []);
$c3 = tr_un('SELECT * FROM ai_tro_controles WHERE client_id = ? ORDER BY id DESC LIMIT 1', [tr_client()]);
ok('« vérifie chaque jour… » : Troop crée le contrôle INACTIF (même s\'il le demande actif) et le teste sans rien envoyer', !$err && (int) $c3['actif'] === 0
    && str_contains($txt, 'INACTIF') && str_contains($txt, 'Réseau : 1200 → oui') && count($sms()) === 1, $txt);
ok('creer_controle est une fonction du siège (former_postes), pas d\'un franchisé', in_array('creer_controle', TR_FONCTIONS['former_postes'][2], true));

echo "Les tâches : faites ? notées ? (les contrôles de départ)\n";
tr_reglage_ecrire('controles.graine', null);
tr_controles_graine();
$g = tr_controles('controle-qualite');
ok('posés une fois au contrôle qualité : tâches obligatoires faites, photos notées, photos rendues', count($g) === 3 && $g[0]['chemin'] === '/taches/classement?date={hier}' && $g[0]['actif'] === 1);
tr_controles_graine();
ok('… pas deux fois', count(tr_controles('controle-qualite')) === 3);
$l = tr_controle_verifier($g[0], false);
$appel = array_values(array_filter(array_map(fn($x) => json_decode($x, true)['uri'], file("$tmp/cockpit.jsonl", FILE_IGNORE_NEW_LINES)), fn($u) => str_contains($u, '/taches/classement')));
ok('« les tâches d\'hier sont-elles faites ? » : GET /taches/classement?date=hier, Halle oui, Waterloo non (2 obligatoires manquées)', end($appel) === '/consulant_bo/api/cockpit/taches/classement?date=' . date('Y-m-d', strtotime('-1 day'))
    && count($l) === 2 && $l[0]['oui'] === true && $l[1]['magasin'] === 'Waterloo' && $l[1]['valeur'] === 2 && $l[1]['oui'] === false && $l[1]['shop'] === 14, json_encode($l, JSON_UNESCAPED_UNICODE));
$l = tr_controle_verifier($g[1], false);
ok('« sont-elles notées ? » : les photos d\'hier à noter, comptées par magasin (Halle 0 → oui, Waterloo 2 → non ; avant-hier ignoré)', count($l) === 2
    && $l[0]['magasin'] === 'Halle' && $l[0]['valeur'] === 0 && $l[0]['oui'] === true && $l[1]['valeur'] === 2 && $l[1]['oui'] === false, json_encode($l, JSON_UNESCAPED_UNICODE));
$l = tr_controle_verifier($g[2], true);
$al = tr_un("SELECT * FROM ai_tro_questions WHERE client_id = ? AND genre = 'alerte' AND texte LIKE '%rendues%'", [tr_client()]);
ok('« rendues ? » : Waterloo, 1 photo jamais rendue → une notification au PDG', $al && $al['parole'] === 'Waterloo : 1 photo(s) de tâche d\'hier jamais rendue(s).' && (int) $al['personne_id'] === (int) tr_dirigeant()['id'], json_encode($al, JSON_UNESCAPED_UNICODE));

echo "Un refus du cockpit, dit en clair (pas « Magasin inconnu », pas un « HTTP 401 » nu)\n";
[$t, $er] = tr_outil_executer('photos_taches', (object) ['magasin' => 'Waterloo'], []);
ok('photos_taches, la route des photos fermée à Trooper (403) : « connexion au cockpit refusée pour cette route »', $er && str_contains($t, 'connexion au cockpit refusée pour cette route'), $t);
$l = tr_controle_verifier(['chemin' => '/pwa/tasks/photos?shop={shop}&date={hier}', 'champ' => 'photos.#', 'operateur' => '>=', 'valeur' => '1'] + $c, false);
ok('un contrôle magasin par magasin, la route fermée pour Waterloo (403) : sa ligne le dit en clair, Halle est lu', count($l) === 2 && $l[0]['valeur'] === 3
    && $l[1]['magasin'] === 'Waterloo' && str_starts_with((string) $l[1]['erreur'], 'HTTP 403 : connexion au cockpit refusée pour cette route'), json_encode($l, JSON_UNESCAPED_UNICODE));
tr_connexion_ecrire('cockpit', "http://127.0.0.1:$pk/consulant_bo/api/cockpit", ['url_formation' => "http://127.0.0.1:$pk/formation/api/cockpit"], 'jeton-perime-0123456789abcdef0123456789');
[$t, $er] = tr_outil_executer('photos_taches', (object) ['magasin' => 'Halle'], []);
ok('photos_taches, le jeton refusé (401) : « connexion au cockpit refusée », pas « Magasin inconnu »', $er && str_contains($t, 'connexion au cockpit refusée (le jeton')
    && !str_contains($t, 'Magasin inconnu'), $t);
$l = tr_controle_verifier($c, false);
ok('un contrôle magasin par magasin, le jeton refusé : une ligne « Réseau » qui le dit (pas une liste vide)', count($l) === 1 && $l[0]['magasin'] === 'Réseau'
    && str_contains((string) $l[0]['erreur'], 'connexion au cockpit refusée'), json_encode($l, JSON_UNESCAPED_UNICODE));
$l = tr_controle_verifier($g[0], false);
ok('un contrôle qui lit tous les magasins d\'un coup (liste), le jeton refusé : « connexion au cockpit refusée », pas un « HTTP 401 » nu', count($l) === 1
    && str_starts_with((string) $l[0]['erreur'], 'HTTP 401 : connexion au cockpit refusée (le jeton'), json_encode($l, JSON_UNESCAPED_UNICODE));
[$t, $er] = tr_outil_executer('formation_ecrire', (object) ['methode' => 'PUT', 'chemin' => '/formation/modules/12', 'corps' => ['titre' => 'Accueil'], 'pourquoi' => 'essai du refus'], []);
$act = tr_un("SELECT * FROM ai_tro_actions WHERE client_id = ? AND genre = 'formation' ORDER BY id DESC LIMIT 1", [tr_client()]);
ok('formation_ecrire, le jeton refusé : « connexion à la Formation du cockpit refusée », dans la réponse et dans l\'action gardée', $er
    && str_contains($t, 'PUT /formation/modules/12 → HTTP 401 : connexion à la Formation du cockpit refusée') && $act && $act['statut'] === 'erreur'
    && str_contains((string) $act['resultat'], 'connexion à la Formation du cockpit refusée'), $t . ' / ' . json_encode($act, JSON_UNESCAPED_UNICODE));
try { tr_formation_confirmee(['methode' => 'DELETE', 'chemin' => '/formation/modules/12']); $m = ''; } catch (RuntimeException $e) { $m = $e->getMessage(); }
ok('la suppression confirmée par le PDG (Questions), le jeton refusé : le refus en clair, pas un « HTTP 401 » nu', str_starts_with($m, 'DELETE /formation/modules/12 → HTTP 401 : connexion à la Formation du cockpit refusée'), $m);
$j = array_map(fn($x) => json_decode($x, true), file("$tmp/cockpit.jsonl", FILE_IGNORE_NEW_LINES));
ok('… et le jeton refusé est bien celui envoyé (X-Trooper-Jeton), jamais dans les réponses', end($j)['jeton'] === 'jeton-perime-0123456789abcdef0123456789'
    && !str_contains($t . $m . json_encode($l), 'jeton-perime'));

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
