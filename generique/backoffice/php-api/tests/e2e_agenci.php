<?php
// ============================================================================
//  e2e_agenci.php — le module Agents IA (boutique Trooper), de bout en bout.
//
//  Ce qu'il tient, dans l'ordre d'importance :
//    1. CLOISONNEMENT : une entreprise ne voit ni les postes, ni les tâches, ni
//       les API d'une autre ; un collaborateur ne voit que ses agents ;
//    2. PAIEMENT : seul un paiement confirmé provisionne, une seule fois par
//       ligne, en prolongeant sans dupliquer ; la souscription annule la purge ;
//    3. API DU CLIENT : jeton chiffré, adresses internes refusées, lectures
//       faites par l'agent, écritures JAMAIS exécutées avant validation ;
//    4. VALIDATION : refuser n'envoie rien ; une validation expirée non plus ;
//    5. ESSAI : démarre au clic, une fois ; expire ; données purgées à
//       l'échéance, consommation agrégée conservée ;
//    6. MASQUAGE des données sensibles avant l'agent ; BUDGET qui bloque.
//
//  Base SQLite temporaire ; Claude, l'e-mail, le DNS et les API sont simulés.
//  Usage : php tests/e2e_agenci.php
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$tmp = sys_get_temp_dir() . '/wsm-agenci-' . getmypid();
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

$mails = [];
wsm_mail_transport(function (array $m) use (&$mails) { $mails[] = $m; return [true, '']; });
$lien = function (string $email) use (&$mails): string {
    for ($i = count($mails) - 1; $i >= 0; $i--) {
        if ($mails[$i]['to'] === $email && preg_match('#[?&]j=([a-f0-9]{48})#', $mails[$i]['body'], $m)) return $m[1];
    }
    return '';
};

echo "webshop — end-to-end agenci AI (Trooper)\n\n";

// ---- 1. Catalogue et définitions -------------------------------------------
echo "-- katalog i definicje --\n";
$racine = dirname(__DIR__, 4);
$base = "$racine/webshops/trooper-agents/katalog";
$k = json_decode((string) file_get_contents("$base/katalog.json"), true);
ok('le catalogue Trooper passe le contrôle', wsm_katalog_check($k, $base) === [], wsm_katalog_check($k, $base));
$b = wsm_katalog_import($pdo, $k, $base);
ok('import réussi', !empty($b['ok']), $b);
ok('13 agents, 4 packs importés', count(wsm_ai_agents($pdo)) === 13 && count(wsm_ai_paquets($pdo)) === 4, $b['agenci'] ?? null);
wsm_katalog_import($pdo, $k, $base);
ok('réimport : aucune nouvelle version', (int) $pdo->query("SELECT MAX(wersja) FROM wsm_ai_agents")->fetchColumn() === 1);
ok('un chemin d\'agents hors du dossier est refusé', !wsm_katalog_agenci_rel('../../etc/x.json') && !wsm_katalog_agenci_rel('../agenci/../../x') && wsm_katalog_agenci_rel('../agenci/agenci.json'));
[$okv] = wsm_ai_agent_nouvelle_version($pdo, 'commercial', wsm_ai_agent($pdo, 'commercial')['instructions'] . "\nToujours proposer un rendez-vous.", 'test', 'e2e');
ok('nouvelle version des instructions', $okv && (int) wsm_ai_agent($pdo, 'commercial')['wersja'] === 2);
[$okr] = wsm_ai_agent_restaurer($pdo, 'commercial', 1, 'e2e');
ok('restaurer v1 crée la v3 (l\'historique ne recule pas)', $okr && (int) wsm_ai_agent($pdo, 'commercial')['wersja'] === 3
    && !str_contains(wsm_ai_agent($pdo, 'commercial')['instructions'], 'Toujours proposer un rendez-vous'));
ok('les produits mènent aux agents', wsm_ai_agents_du_produit($pdo, 'tr-agent-commercial') === ['commercial']
    && count(wsm_ai_agents_du_produit($pdo, 'tr-pack-bureau')) === 3);

// ---- 2. Essai sans carte ------------------------------------------------------
echo "\n-- essai --\n";
[$o] = wsm_ai_essai_inscrire($pdo, ['email' => 'pas-une-adresse', 'entreprise' => 'X', 'agents' => ['commercial'], 'accepte' => 1], '1.2.3.4');
ok('adresse invalide refusée', !$o);
[$o, $m] = wsm_ai_essai_inscrire($pdo, ['email' => 'a@alpha.test', 'entreprise' => 'Alpha', 'agents' => ['commercial', 'acheteur', 'formateur', 'recruteur'], 'accepte' => 1], '1.2.3.4');
ok('plus de 3 agents refusé', !$o, $m);
[$o] = wsm_ai_essai_inscrire($pdo, ['email' => 'a@alpha.test', 'entreprise' => 'Alpha', 'agents' => ['commercial'], 'accepte' => 0], '1.2.3.4');
ok('conditions non acceptées : refusé', !$o);
[$o, $m] = wsm_ai_essai_inscrire($pdo, ['email' => 'A@alpha.test', 'entreprise' => 'Alpha', 'nom' => 'Ana', 'agents' => ['commercial', 'support-client', 'acheteur'], 'accepte' => 1], '1.2.3.4');
$fa = wsm_ai_firma($pdo, (int) $pdo->query("SELECT id FROM wsm_ai_firmy WHERE email = 'a@alpha.test'")->fetchColumn());
ok('inscription : entreprise en attente, 3 postes', $o && $fa && $fa['etat'] === 'en_attente' && count(wsm_ai_postes($pdo, (int) $fa['id'])) === 3, $m);
ok('l\'essai n\'a pas démarré tout seul', $fa['essai_debut'] === null);
$j = $lien('a@alpha.test');
ok('un lien de confirmation part par e-mail', $j !== '');
[$o2] = wsm_ai_essai_inscrire($pdo, ['email' => 'a@alpha.test', 'entreprise' => 'Alpha bis', 'agents' => ['formateur'], 'accepte' => 1], '1.2.3.4');
ok('deuxième essai pour la même adresse : pas de doublon', $o2 && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_firmy WHERE email = 'a@alpha.test'")->fetchColumn() === 1);
$u = wsm_ai_jeton_utiliser($pdo, $j);
ok('le lien ouvre une session une fois', $u && $u['email'] === 'a@alpha.test' && wsm_ai_jeton_utiliser($pdo, $j) === null);
ok('un jeton mal formé est refusé', wsm_ai_jeton_utiliser($pdo, 'abc') === null);
$ma = wsm_ai_membre($pdo, (int) $fa['id'], 'a@alpha.test');
[$o] = wsm_ai_essai_demarrer($pdo, $fa, $ma);
$fa = wsm_ai_firma($pdo, (int) $fa['id']);
ok('« Démarrer mon essai » : 14 jours', $o && $fa['etat'] === 'essai' && wsm_ai_jours_restants($fa) === 14);
ok('date de purge connue dès le départ (fin + 30 j)', abs(strtotime($fa['purge_le']) - strtotime($fa['essai_fin']) - 30 * 86400) < 5);
[$o] = wsm_ai_essai_demarrer($pdo, $fa, $ma);
ok('l\'essai ne redémarre pas', !$o);

// ---- 3. Rôles et cloisonnement -----------------------------------------------
echo "\n-- role --\n";
$postesA = wsm_ai_postes($pdo, (int) $fa['id']);
$pc = null; foreach ($postesA as $p) if ($p['agent_kod'] === 'commercial') $pc = $p;
$pa = null; foreach ($postesA as $p) if ($p['agent_kod'] === 'acheteur') $pa = $p;
[$o] = wsm_ai_membre_enregistrer($pdo, $fa, $ma, 'c@alpha.test', 'Cé', 'collaborateur', [(int) $pc['id']], false);
$mc = wsm_ai_membre($pdo, (int) $fa['id'], 'c@alpha.test');
ok('collaborateur invité sur un seul agent', $o && $mc && count(wsm_ai_postes($pdo, (int) $fa['id'], $mc)) === 1);
ok('il ne peut pas configurer', !wsm_ai_poste_configurer($pdo, $fa, $mc, $pc, ['remise_max' => '5'], 0)[0]);
ok('il ne peut pas inviter', !wsm_ai_membre_enregistrer($pdo, $fa, $mc, 'x@alpha.test', '', 'collaborateur', [], false)[0]);
ok('il ne peut pas utiliser l\'agent qui ne lui est pas ouvert', !wsm_ai_peut($mc, 'utiliser', $pa));
[$o] = wsm_ai_membre_enregistrer($pdo, $fa, $ma, 'ad@alpha.test', '', 'admin', [], true);
$mad = wsm_ai_membre($pdo, (int) $fa['id'], 'ad@alpha.test');
ok('un admin ne nomme pas un autre admin', $o && !wsm_ai_membre_enregistrer($pdo, $fa, $mad, 'ad2@alpha.test', '', 'admin', [], true)[0]);
ok('le propriétaire ne peut pas être retiré', !wsm_ai_membre_desactiver($pdo, $fa, $ma, (int) $ma['id'])[0]);

// Une seconde entreprise, pour le cloisonnement.
wsm_ai_essai_inscrire($pdo, ['email' => 'b@beta.test', 'entreprise' => 'Beta', 'agents' => ['commercial'], 'accepte' => 1], '1.2.3.5');
$fb = wsm_ai_firma($pdo, (int) $pdo->query("SELECT id FROM wsm_ai_firmy WHERE email = 'b@beta.test'")->fetchColumn());
$mb = wsm_ai_membre($pdo, (int) $fb['id'], 'b@beta.test');
wsm_ai_essai_demarrer($pdo, $fb, $mb);
$fb = wsm_ai_firma($pdo, (int) $fb['id']);
ok('un poste d\'Alpha est introuvable depuis Beta', wsm_ai_poste($pdo, (int) $fb['id'], (int) $pc['id']) === null);
ok('Beta ne peut pas inviter sur un poste d\'Alpha', wsm_ai_membre_enregistrer($pdo, $fb, $mb, 'z@beta.test', '', 'collaborateur', [(int) $pc['id']], false)[0]
    && wsm_ai_membre($pdo, (int) $fb['id'], 'z@beta.test')['postes'] === '');

// ---- 4. Masquage ---------------------------------------------------------------
echo "\n-- dane wrażliwe --\n";
$t = "Contact : jean.dupont@client.fr, tél. 06 12 34 56 78. IBAN FR76 3000 6000 0112 3456 7890 189. Carte 4111 1111 1111 1111. mot de passe : Sup3rSecret! clé sk-ant-api03-AAAAAAAAAAAAAAAAAAAAAA. Re-mail jean.dupont@client.fr. Son salaire est de 3000 €.";
$an = wsm_ai_pii_analyser($t);
ok('e-mail, téléphone, IBAN, carte, secrets masqués', !str_contains($an['masque'], 'jean.dupont') && !str_contains($an['masque'], '06 12 34')
    && !str_contains($an['masque'], 'FR76') && !str_contains($an['masque'], '4111') && !str_contains($an['masque'], 'Sup3rSecret') && !str_contains($an['masque'], 'sk-ant'), $an['masque']);
ok('la même valeur garde le même libellé', substr_count($an['masque'], '[EMAIL_001]') === 2, $an['masque']);
ok('mention RH signalée', in_array('salaire', $an['rh'], true));
ok('un numéro quelconque n\'est pas une carte', !str_contains(wsm_ai_pii_analyser('Commande 1234 5678 9012 3456')['masque'], 'CARTE'));

// ---- 5. Configuration, test, activation, tâches (démonstration) --------------
echo "\n-- konfiguracja i zadania (demo) --\n";
$e = wsm_ai_poste_etat($pdo, $fa, $pc);
ok('poste neuf : À configurer, avec la cause', $e['code'] === 'a_configurer' && str_contains($e['cause'], 'Remise'), $e);
ok('pas d\'activation avant le test', !wsm_ai_poste_activer($pdo, $fa, $ma, $pc)[0]);
wsm_ai_poste_configurer($pdo, $fa, $ma, $pc, ['remise_max' => '10', 'signature' => 'Ana, Alpha'], 0);
[$o, , $sid] = wsm_ai_source_ajouter($pdo, $fa, $ma, 0, 'Tarifs', 'tarifs', "Tarifs 2026 : pack A 100 €, pack B 200 €. Contact jean.dupont@client.fr", 'masquer');
$src = wsm_ai_source($pdo, (int) $fa['id'], $sid);
ok('source enregistrée masquée (le texte brut n\'est pas gardé)', $o && !str_contains($src['contenu'], 'jean.dupont') && $src['donnees'] === 'masquees');
[$o, , $sid2] = wsm_ai_source_ajouter($pdo, $fa, $ma, 0, 'Accès', 'texte', "Pour le portail : password: Hunter2xyz et le reste du texte réel.", 'reelles');
ok('même en « données réelles », un secret est masqué', !str_contains(wsm_ai_source($pdo, (int) $fa['id'], $sid2)['contenu'], 'Hunter2'));
ok('un collaborateur n\'ajoute pas de source', !wsm_ai_source_ajouter($pdo, $fa, $mc, 0, 'X', 'texte', str_repeat('a', 40), 'masquer')[0]);
ok('Beta ne voit pas les sources d\'Alpha', wsm_ai_source($pdo, (int) $fb['id'], $sid) === null && wsm_ai_sources($pdo, (int) $fb['id']) === []);
$pc = wsm_ai_poste($pdo, (int) $fa['id'], (int) $pc['id']);
ok('prérequis remplis : Prêt à tester', wsm_ai_poste_etat($pdo, $fa, $pc)['code'] === 'pret_a_tester');
ok('pas de tâche normale avant activation', !wsm_ai_tache_creer($pdo, $fa, $pc, $ma, 'repondre', 'Réponds au client')[0]);
ok('un collaborateur ne lance pas le test', !wsm_ai_tache_creer($pdo, $fa, $pc, $mc, 'repondre', 'Test', ['test' => true])[0]);
[$o, , $tid] = wsm_ai_tache_creer($pdo, $fa, $pc, $ma, 'repondre', 'Un client demande le prix du pack A.', ['test' => true]);
wsm_ai_tache_executer($pdo, $tid);
$tt = wsm_ai_tache($pdo, (int) $fa['id'], $tid);
ok('sans clé Claude : démonstration clairement marquée', $tt['statut'] !== 'echouee' && $tt['mode'] === 'demo' && str_contains($tt['resultat'], 'Démonstration'), $tt['statut']);
ok('tâche de test : action en aperçu, rien à valider', in_array($tt['action_statut'], ['', 'apercu'], true) && $tt['statut'] === 'terminee', $tt['action_statut']);
$pc = wsm_ai_poste($pdo, (int) $fa['id'], (int) $pc['id']);
ok('test réussi : Prêt à activer', wsm_ai_poste_etat($pdo, $fa, $pc)['code'] === 'pret_a_activer');
[$o] = wsm_ai_poste_activer($pdo, $fa, $ma, $pc);
$pc = wsm_ai_poste($pdo, (int) $fa['id'], (int) $pc['id']);
ok('activation', $o && wsm_ai_poste_etat($pdo, $fa, $pc)['code'] === 'actif');
$fns = array_column(wsm_ai_fonctions($pdo, $pc), null, 'id');
ok('fonction CRM indisponible sans API, avec l\'explication', !$fns['crm']['dispo'] && str_contains($fns['crm']['raison'], 'Connexions'));
ok('une fonction indisponible ne se lance pas', !wsm_ai_tache_creer($pdo, $fa, $pc, $ma, 'crm', 'Mets à jour le CRM')[0]);
[$o, , $tid] = wsm_ai_tache_creer($pdo, $fa, $pc, $mc, 'repondre', 'Prix du pack B ?');
ok('le collaborateur utilise l\'agent ouvert', $o);
wsm_ai_tache_executer($pdo, $tid);
ok('Beta ne voit pas les tâches d\'Alpha', wsm_ai_tache($pdo, (int) $fb['id'], $tid) === null && wsm_ai_taches($pdo, (int) $fb['id']) === []);

// ---- 6. Claude simulé : validation ------------------------------------------
echo "\n-- Claude (symulowany) i walidacja --\n";
wsm_config_overlay(['anthropic_api_key' => 'sk-ant-test-0000']);
$appelsClaude = [];
$reponses = [];
wsm_ai_transport(function (array $body) use (&$appelsClaude, &$reponses) {
    $appelsClaude[] = $body;
    $r = array_shift($reponses);
    return [200, $r];
});
$fin = fn(array $j) => ['model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode($j, JSON_UNESCAPED_UNICODE)]],
                        'usage' => ['input_tokens' => 3000, 'output_tokens' => 800]];
$reponses[] = $fin(['resultat' => 'Voici la réponse, écrivez à client@exemple.fr', 'references' => ['S' . $sid, 'S999'], 'manque' => [],
                    'action' => ['type' => 'email', 'destinataire' => 'client@exemple.fr', 'objet' => 'Prix', 'contenu' => 'Bonjour, le pack A coûte 100 €.']]);
[$o, $msg, $tid] = wsm_ai_tache_creer($pdo, $fa, $pc, $ma, 'repondre', 'Réponds à jean.dupont@client.fr sur le prix du pack A');
wsm_ai_tache_executer($pdo, $tid);
$tt = wsm_ai_tache($pdo, (int) $fa['id'], $tid);
$envoye = $appelsClaude[0] ?? [];
ok('la demande part masquée au modèle', !str_contains(json_encode($envoye), 'jean.dupont'), $msg);
ok('requête : modèle du profil, effort, sortie JSON imposée', ($envoye['model'] ?? '') === 'claude-opus-5-5' && isset($envoye['output_config']['format']['schema'])
    && ($envoye['output_config']['effort'] ?? '') === 'medium');
ok('action externe : à valider', $tt['statut'] === 'a_valider' && $tt['action_statut'] === 'a_valider');
ok('références : seulement les sources fournies', $tt['references'] === ['S' . $sid], $tt['references']);
ok('le résultat est re-masqué', !str_contains($tt['resultat'], 'client@exemple.fr'));
ok('consommation comptée (crédits, jetons, coût)', (int) $tt['credits'] >= 1 && (int) $tt['tokens_in'] === 3000 && (int) $tt['cout_micro'] > 0);
ok('le collaborateur sans droit de valider ne valide pas', !wsm_ai_valider($pdo, $fa, $mc, $tid, 'approuver')[0]);
[$o, $msg] = wsm_ai_valider($pdo, $fa, $ma, $tid, 'refuser');
ok('refus : rien n\'est envoyé', $o && str_contains($msg, 'Rien') && wsm_ai_tache($pdo, (int) $fa['id'], $tid)['action_statut'] === 'refusee');
ok('une décision déjà prise ne se rejoue pas', !wsm_ai_valider($pdo, $fa, $ma, $tid, 'approuver')[0]);
$reponses[] = $fin(['resultat' => 'ok', 'references' => [], 'manque' => [], 'action' => ['type' => 'email', 'destinataire' => 'x', 'objet' => 'y', 'contenu' => 'z']]);
[, , $tid] = wsm_ai_tache_creer($pdo, $fa, $pc, $ma, 'repondre', 'Encore une réponse');
wsm_ai_tache_executer($pdo, $tid);
$pdo->prepare("UPDATE wsm_ai_taches SET updated_at = ? WHERE id = ?")->execute([wsm_ai_maintenant(time() - 80 * 3600), $tid]);
ok('validation expirée : refusée, rien envoyé', !wsm_ai_valider($pdo, $fa, $ma, $tid, 'approuver')[0] && wsm_ai_tache($pdo, (int) $fa['id'], $tid)['action_statut'] === 'expiree');
$reponses[] = ['model' => 'claude-opus-5-5', 'stop_reason' => 'refusal', 'content' => [], 'usage' => ['input_tokens' => 100, 'output_tokens' => 0]];
[, , $tid] = wsm_ai_tache_creer($pdo, $fa, $pc, $ma, 'repondre', 'Demande refusée');
$nAvant = count($appelsClaude);
wsm_ai_tache_executer($pdo, $tid);
ok('refus du modèle : tâche échouée, pas de second appel', wsm_ai_tache($pdo, (int) $fa['id'], $tid)['statut'] === 'echouee' && count($appelsClaude) === $nAvant + 1);

// ---- 7. Les API du client ------------------------------------------------------
echo "\n-- API klienta --\n";
wsm_ai_api_resolveur(fn(string $h) => match ($h) { 'api.alpha.test' => ['93.184.216.34'], 'interne.alpha.test' => ['10.0.0.5'], 'meta.alpha.test' => ['169.254.169.254'], default => [] });
$http = [];
wsm_ai_api_transport(function (string $m, string $url, array $h, ?string $body, string $ip) use (&$http) {
    $http[] = compact('m', 'url', 'h', 'body', 'ip');
    if (str_contains($url, 'openapi.json')) return [200, $GLOBALS['specJson'], ''];
    if ($m === 'GET' && str_contains($url, '/contacts')) return [200, '[{"id":7,"nom":"Dupont","email":"jean.dupont@client.fr"}]', ''];
    if ($m === 'POST') return [201, '{"id":8}', ''];
    return [404, '', ''];
});
ok('http:// refusé', !wsm_ai_api_cible('http://api.alpha.test/')[0]);
ok('réseau privé refusé', !wsm_ai_api_cible('https://interne.alpha.test/')[0]);
ok('adresse de métadonnées refusée', !wsm_ai_api_cible('https://meta.alpha.test/')[0]);
ok('localhost et IP privée littérale refusés', !wsm_ai_api_cible('https://localhost/')[0] && !wsm_ai_api_cible('https://127.0.0.1/')[0] && !wsm_ai_api_cible('https://[::1]/')[0]);
ok('IPv4 privée dans IPv6 refusée', !wsm_ai_ip_publique('::ffff:10.0.0.1') && wsm_ai_ip_publique('93.184.216.34'));
ok('adresse publique acceptée', wsm_ai_api_cible('https://api.alpha.test/v1')[0]);
$GLOBALS['specJson'] = json_encode(['openapi' => '3.0.3', 'info' => ['title' => 'CRM Alpha', 'version' => '1'], 'servers' => [['url' => 'https://api.alpha.test/v1']],
    'paths' => [
        '/contacts' => [
            'get' => ['operationId' => 'listContacts', 'summary' => 'Liste des contacts', 'parameters' => [['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string']]]],
            'post' => ['operationId' => 'createContact', 'summary' => 'Créer un contact',
                       'requestBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Contact']]]]],
        ],
        '/contacts/{id}' => ['delete' => ['operationId' => 'deleteContact', 'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]]]],
    ],
    'components' => ['schemas' => ['Contact' => ['type' => 'object', 'required' => ['nom'], 'properties' => ['nom' => ['type' => 'string'], 'email' => ['type' => 'string']]]]]]);
[$o, $msg, $spec] = wsm_ai_openapi_lire($GLOBALS['specJson']);
ok('OpenAPI lu : 3 opérations, $ref résolu', $o && count($spec['operations']) === 3 && isset($spec['operations'][1]['corps']['properties']['nom']), $msg);
ok('Swagger 2.0 lu aussi', wsm_ai_openapi_lire(json_encode(['swagger' => '2.0', 'host' => 'api.alpha.test', 'basePath' => '/v2', 'schemes' => ['https'],
    'paths' => ['/x' => ['get' => ['operationId' => 'x', 'parameters' => [['name' => 'n', 'in' => 'query', 'type' => 'integer']]]]]]))[2]['base'] ?? '' === 'https://api.alpha.test/v2');
ok('document non OpenAPI refusé', !wsm_ai_openapi_lire('{"hello":1}')[0]);
ok('un collaborateur ne branche pas d\'API', !wsm_ai_api_enregistrer($pdo, $fa, $mc, ['nom' => 'X'])[0]);
[$o, $msg] = wsm_ai_api_enregistrer($pdo, $fa, $ma, ['nom' => 'CRM', 'categorie' => 'crm', 'spec_url' => 'https://api.alpha.test/openapi.json', 'base_url' => 'https://interne.alpha.test/v1',
                                                    'auth_type' => 'bearer', 'secret' => 'tok_SECRET_123456']);
ok('URL de base interne refusée', !$o, $msg);
[$o, $msg, $apiId] = wsm_ai_api_enregistrer($pdo, $fa, $ma, ['nom' => 'CRM', 'categorie' => 'crm', 'spec_url' => 'https://api.alpha.test/openapi.json',
                                                            'auth_type' => 'bearer', 'secret' => 'tok_SECRET_123456']);
ok('API enregistrée depuis l\'adresse du Swagger', $o, $msg);
$brut = (string) $pdo->query("SELECT secret FROM wsm_ai_apis WHERE id = $apiId")->fetchColumn();
ok('jeton chiffré en base, jamais en clair', $brut !== '' && !str_contains($brut, 'tok_SECRET') && str_starts_with($brut, 'v1:'));
$api = wsm_ai_api($pdo, (int) $fa['id'], $apiId);
ok('le jeton ne ressort pas (seulement sa fin)', !array_key_exists('secret', $api) && $api['secret_fin'] === '…3456');
ok('à la création, seules les lectures sont permises', $api['actives'] === ['listContacts'], $api['actives']);
ok('Beta ne voit pas l\'API d\'Alpha', wsm_ai_api($pdo, (int) $fb['id'], $apiId) === null && !wsm_ai_api_tester($pdo, $fb, $mb, $apiId)[0]);
ok('API non testée : la fonction CRM reste indisponible', !array_column(wsm_ai_fonctions($pdo, $pc), null, 'id')['crm']['dispo']);
[$o, $msg] = wsm_ai_api_tester($pdo, $fa, $ma, $apiId);
$dern = end($http);
ok('test de connexion réussi, avec le jeton en en-tête', $o && in_array('Authorization: Bearer tok_SECRET_123456', $dern['h'], true) && $dern['ip'] === '93.184.216.34', $msg);
ok('journal sans le jeton', !str_contains(json_encode($pdo->query("SELECT detail FROM wsm_ai_journal")->fetchAll()), 'tok_SECRET'));
// Écritures permises (création, suppression) ; le jeton est conservé si le champ reste vide.
[$o] = wsm_ai_api_enregistrer($pdo, $fa, $ma, ['nom' => 'CRM', 'categorie' => 'crm', 'auth_type' => 'bearer', 'secret' => '', 'ops' => ['listContacts', 'createContact']], $apiId);
wsm_ai_api_tester($pdo, $fa, $ma, $apiId);
ok('jeton conservé à la modification', $o && in_array('Authorization: Bearer tok_SECRET_123456', end($http)['h'], true));
$pc = wsm_ai_poste($pdo, (int) $fa['id'], (int) $pc['id']);
ok('API connectée : la fonction CRM devient disponible', array_column(wsm_ai_fonctions($pdo, $pc), null, 'id')['crm']['dispo']);
[$outils] = wsm_ai_api_outils($pdo, $fa, $pc);
ok('outils montrés à l\'agent : opérations permises seulement', array_column($outils, 'name') === ['api' . $apiId . '_listContacts', 'api' . $apiId . '_createContact'], array_column($outils, 'name'));

// La tâche : lecture faite tout de suite, écriture mise de côté, réponse finale.
$nHttp = count($http);
$reponses[] = ['model' => 'claude-opus-5-5', 'stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 2000, 'output_tokens' => 100],
               'content' => [['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'api' . $apiId . '_listContacts', 'input' => ['q' => 'Dupont']]]];
$reponses[] = ['model' => 'claude-opus-5-5', 'stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 2500, 'output_tokens' => 120],
               'content' => [['type' => 'tool_use', 'id' => 'tu_2', 'name' => 'api' . $apiId . '_createContact', 'input' => ['body' => ['nom' => 'Martin', 'email' => '[EMAIL_001]']]]]];
$reponses[] = $fin(['resultat' => 'Dupont existe déjà ; je propose de créer Martin.', 'references' => [], 'manque' => [], 'action' => ['type' => 'aucune', 'destinataire' => '', 'objet' => '', 'contenu' => '']]);
$nClaude = count($appelsClaude);
[$o, $msg, $tid] = wsm_ai_tache_creer($pdo, $fa, $pc, $ma, 'crm', 'Vérifie si Dupont est dans le CRM et crée Martin');
ok('tâche CRM créée', $o, $msg);
wsm_ai_tache_executer($pdo, $tid);
$tt = wsm_ai_tache($pdo, (int) $fa['id'], $tid);
$req2 = $appelsClaude[$nClaude + 1] ?? [];
$resLecture = json_encode($req2['messages'][2]['content'] ?? []);
ok('trois tours avec le modèle', count($appelsClaude) === $nClaude + 3, count($appelsClaude) - $nClaude);
ok('les outils et le prompt des API sont envoyés', isset($appelsClaude[$nClaude]['tools']) && str_contains($appelsClaude[$nClaude]['system'][0]['text'], 'ÉCRITURES ne sont PAS exécutées'));
ok('lecture exécutée par le serveur (GET /contacts?q=Dupont)', count(array_filter(array_slice($http, $nHttp), fn($c) => $c['m'] === 'GET' && str_contains($c['url'], '/contacts?q=Dupont'))) === 1);
ok('la réponse de l\'API est masquée avant le modèle', str_contains($resLecture, 'Dupont') && !str_contains($resLecture, 'jean.dupont@client.fr'), $resLecture);
ok('AUCUNE écriture pendant la tâche', count(array_filter(array_slice($http, $nHttp), fn($c) => $c['m'] === 'POST')) === 0);
ok('l\'écriture attend la validation', $tt['statut'] === 'a_valider' && count($tt['action']['appels']) === 1 && $tt['action']['appels'][0]['methode'] === 'POST');
ok('tokens des trois tours cumulés', (int) $tt['tokens_in'] === 3000 + 2000 + 2500, $tt['tokens_in']);
[$o, $msg] = wsm_ai_valider($pdo, $fa, $ma, $tid, 'approuver');
ok('approbation bloquée tant qu\'une donnée masquée reste', !$o && str_contains($msg, '[EMAIL_001]'), $msg);
[$o, $msg] = wsm_ai_valider($pdo, $fa, $ma, $tid, 'approuver', '', '', [0 => '{"body":{"nom":"Martin","email":"martin@client.fr"}}']);
$post = array_values(array_filter(array_slice($http, $nHttp), fn($c) => $c['m'] === 'POST'));
ok('approuvée : l\'écriture part, avec les valeurs corrigées', $o && count($post) === 1 && str_contains((string) $post[0]['body'], 'martin@client.fr'), $msg);
ok('résultat de l\'appel enregistré', wsm_ai_tache($pdo, (int) $fa['id'], $tid)['action_statut'] === 'executee');
ok('une écriture ne s\'exécute qu\'une fois', !wsm_ai_valider($pdo, $fa, $ma, $tid, 'approuver')[0]);
// Écriture refusée : rien ne part.
$reponses[] = ['model' => 'claude-opus-5-5', 'stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
               'content' => [['type' => 'tool_use', 'id' => 'tu_3', 'name' => 'api' . $apiId . '_createContact', 'input' => ['body' => ['nom' => 'Zed']]]]];
$reponses[] = $fin(['resultat' => 'Je propose Zed.', 'references' => [], 'manque' => [], 'action' => ['type' => 'aucune', 'destinataire' => '', 'objet' => '', 'contenu' => '']]);
[, , $tid] = wsm_ai_tache_creer($pdo, $fa, $pc, $ma, 'crm', 'Crée Zed');
wsm_ai_tache_executer($pdo, $tid);
$nHttp = count($http);
wsm_ai_valider($pdo, $fa, $ma, $tid, 'refuser');
ok('écriture refusée : aucun appel', count($http) === $nHttp && wsm_ai_tache($pdo, (int) $fa['id'], $tid)['action_statut'] === 'refusee');
// Une opération retirée entre la proposition et la validation n'est pas exécutée.
$reponses[] = ['model' => 'claude-opus-5-5', 'stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
               'content' => [['type' => 'tool_use', 'id' => 'tu_4', 'name' => 'api' . $apiId . '_createContact', 'input' => ['body' => ['nom' => 'Yann']]]]];
$reponses[] = $fin(['resultat' => 'Je propose Yann.', 'references' => [], 'manque' => [], 'action' => ['type' => 'aucune', 'destinataire' => '', 'objet' => '', 'contenu' => '']]);
[, , $tid] = wsm_ai_tache_creer($pdo, $fa, $pc, $ma, 'crm', 'Crée Yann');
wsm_ai_tache_executer($pdo, $tid);
wsm_ai_api_enregistrer($pdo, $fa, $ma, ['nom' => 'CRM', 'categorie' => 'crm', 'auth_type' => 'bearer', 'ops' => ['listContacts']], $apiId);
wsm_ai_api_tester($pdo, $fa, $ma, $apiId);
$nHttp = count($http);
[$o] = wsm_ai_valider($pdo, $fa, $ma, $tid, 'approuver');
ok('opération retirée avant validation : non exécutée', !$o && count(array_filter(array_slice($http, $nHttp), fn($c) => $c['m'] === 'POST')) === 0);
ok('Beta ne valide pas une tâche d\'Alpha', !wsm_ai_valider($pdo, $fb, $mb, $tid, 'approuver')[0]);
wsm_ai_transport(fn(array $b) => [200, null]);

// ---- 8. Budget ------------------------------------------------------------------
echo "\n-- budżet --\n";
$b = wsm_ai_budget($pdo, $fa, $pc);
ok('budget d\'essai : 60 crédits, consommation comptée', $b['plafond'] === 60 && $b['utilise'] > 0 && $b['essai'], $b);
wsm_ai_conso_ajouter($pdo, (int) $fa['id'], 'commercial', 'claude-opus-5-5', 100, 0, 0, 0);
$b = wsm_ai_budget($pdo, $fa, $pc);
ok('budget épuisé : humeur H5', $b['humeur'] === 5 && $b['restant'] === 0);
[$o, $msg] = wsm_ai_tache_creer($pdo, $fa, $pc, $ma, 'repondre', 'Encore une ?');
ok('budget épuisé : nouvelle tâche bloquée', !$o && str_contains($msg, 'épuisé'), $msg);
ok('alerte 100 % envoyée une fois', count(array_filter($mails, fn($m) => str_contains($m['subject'], '100 %'))) >= 1);

// ---- 9. Paiement ------------------------------------------------------------------
echo "\n-- płatność --\n";
$commande = function (string $email, array $lignes) use ($pdo): int {
    static $n = 0; $n++;
    $pdo->prepare("INSERT INTO wsm_orders (code, access_token, email, first_name, last_name, company, lang, status, payment_status, created_at, updated_at)
                   VALUES (?, ?, ?, 'Ana', 'A', 'Alpha', 'fr', 'nowe', 'oczekuje', datetime('now'), datetime('now'))")
        ->execute(['TR-E2E-' . $n, bin2hex(random_bytes(8)), $email]);
    $id = (int) $pdo->lastInsertId();
    foreach ($lignes as [$prod, $qty]) {
        $pdo->prepare("INSERT INTO wsm_order_items (order_id, product_id, name, qty, unit_gross, line_gross) VALUES (?,?,?,?,24900,?)")
            ->execute([$id, $prod, $prod, $qty, 24900 * $qty]);
    }
    return $id;
};
$oid = $commande('a@alpha.test', [['tr-agent-commercial', 2]]);
ok('commande non payée : rien de provisionné', wsm_ai_sur_paiement($pdo, $oid)['agents'] === 0);
wsm_order_mark_paid($pdo, $oid, 'e2e');
$fa = wsm_ai_firma($pdo, (int) $fa['id']);
$pc = wsm_ai_poste($pdo, (int) $fa['id'], (int) $pc['id']);
$attendu = strtotime('+2 month');
ok('paiement : abonné, purge annulée', $fa['etat'] === 'abonne' && $fa['purge_le'] === null);
ok('le poste existant est prolongé de 2 mois, pas dupliqué', abs(strtotime($pc['valide_jusqu']) - $attendu) < 120 && $pc['origine'] === 'abonnement'
    && (int) $pdo->query("SELECT COUNT(*) FROM wsm_ai_postes WHERE firma_id = {$fa['id']} AND agent_kod = 'commercial'")->fetchColumn() === 1);
ok('réglages et connaissances conservés', ($pc['config']['remise_max'] ?? '') === '10' && wsm_ai_source($pdo, (int) $fa['id'], $sid) !== null);
wsm_ai_sur_paiement($pdo, $oid);
wsm_order_mark_paid($pdo, $oid, 'e2e');
ok('événement rejoué : pas de double prolongation', wsm_ai_poste($pdo, (int) $fa['id'], (int) $pc['id'])['valide_jusqu'] === $pc['valide_jusqu']);
ok('budget mensuel d\'abonné : 400 crédits', wsm_ai_budget($pdo, $fa, $pc)['plafond'] === 400);
$oid2 = $commande('nouveau@gamma.test', [['tr-pack-bureau', 1]]);
wsm_order_mark_paid($pdo, $oid2, 'e2e');
$fg = $pdo->query("SELECT * FROM wsm_ai_firmy WHERE email = 'nouveau@gamma.test'")->fetch();
ok('nouvelle adresse : espace créé, 3 agents du pack', $fg && $fg['etat'] === 'abonne' && count(wsm_ai_postes($pdo, (int) $fg['id'])) === 3);
ok('e-mail de bienvenue avec lien', $lien('nouveau@gamma.test') !== '');

// ---- 10. Horloge : fin d'essai, purge -------------------------------------------
echo "\n-- zegar --\n";
$pdo->prepare("UPDATE wsm_ai_firmy SET essai_fin = ? WHERE id = ?")->execute([wsm_ai_maintenant(time() - 60), (int) $fb['id']]);
$n = wsm_ai_zegar($pdo);
$fb = wsm_ai_firma($pdo, (int) $fb['id']);
ok('essai échu : terminé, suppression programmée', $n['essais_expires'] === 1 && $fb['etat'] === 'essai_expire' && $fb['donnees'] === 'suppression_programmee');
$pb = wsm_ai_postes($pdo, (int) $fb['id'])[0];
ok('essai terminé : plus de nouvelle tâche', !wsm_ai_tache_creer($pdo, $fb, $pb, $mb, 'repondre', 'x', ['test' => true])[0]);
ok('e-mail de fin d\'essai avec la date de suppression', count(array_filter($mails, fn($m) => $m['to'] === 'b@beta.test' && str_contains($m['subject'], 'terminé'))) === 1);
wsm_ai_source_ajouter($pdo, $fb, $mb, 0, 'Doc Beta', 'texte', 'Contenu de référence de Beta, assez long.', 'masquer');
wsm_ai_conso_ajouter($pdo, (int) $fb['id'], 'commercial', 'démonstration', 3, 0, 0, 0);
$pdo->prepare("UPDATE wsm_ai_firmy SET purge_le = ? WHERE id = ?")->execute([wsm_ai_maintenant(time() - 60), (int) $fb['id']]);
$n = wsm_ai_zegar($pdo);
$fb = wsm_ai_firma($pdo, (int) $fb['id']);
ok('échéance : données supprimées', $n['purges'] === 1 && $fb['donnees'] === 'supprimees' && wsm_ai_sources($pdo, (int) $fb['id']) === []
    && wsm_ai_membres($pdo, (int) $fb['id']) === []);
ok('consommation agrégée conservée', (int) $pdo->query("SELECT SUM(credits) FROM wsm_ai_conso WHERE firma_id = {$fb['id']}")->fetchColumn() === 3);
ok('les données d\'Alpha sont intactes', wsm_ai_source($pdo, (int) $fa['id'], $sid) !== null && wsm_ai_api($pdo, (int) $fa['id'], $apiId) !== null);
ok('plus d\'accès pour un membre purgé', wsm_ai_firmy_de($pdo, 'b@beta.test') === []);
// Une souscription avant l'échéance annule la purge.
wsm_ai_essai_inscrire($pdo, ['email' => 'd@delta.test', 'entreprise' => 'Delta', 'agents' => ['formateur'], 'accepte' => 1], '1.2.3.6');
$fd = $pdo->query("SELECT * FROM wsm_ai_firmy WHERE email = 'd@delta.test'")->fetch();
wsm_ai_essai_demarrer($pdo, $fd, wsm_ai_membre($pdo, (int) $fd['id'], 'd@delta.test'));
$pdo->prepare("UPDATE wsm_ai_firmy SET essai_fin = ? WHERE id = ?")->execute([wsm_ai_maintenant(time() - 60), (int) $fd['id']]);
wsm_ai_zegar($pdo);
wsm_order_mark_paid($pdo, $commande('d@delta.test', [['tr-agent-formateur', 1]]), 'e2e');
$fd = wsm_ai_firma($pdo, (int) $fd['id']);
ok('souscription pendant la conservation : purge annulée', $fd['etat'] === 'abonne' && $fd['donnees'] === 'conservees' && $fd['purge_le'] === null);
// Tâche interrompue.
$pdo->prepare("UPDATE wsm_ai_taches SET statut = 'en_cours', credits_reserves = 5, updated_at = ? WHERE id = ?")->execute([wsm_ai_maintenant(time() - 3600), $tid]);
ok('tâche interrompue : rendue au bout de 15 min', wsm_ai_zegar($pdo)['taches_interrompues'] === 1);

// ---- 11. Export ------------------------------------------------------------------
echo "\n-- eksport --\n";
$x = json_encode(wsm_ai_export($pdo, (int) $fa['id']), JSON_UNESCAPED_UNICODE);
ok('export complet, sans jeton chiffré ni en clair', str_contains($x, 'Tarifs') && str_contains($x, 'CRM') && !str_contains($x, 'tok_SECRET') && !str_contains($x, '"v1:'));

echo "\n-- dostęp serwisowy --\n";
[$sOk, , $sLien] = wsm_ai_support_ouvrir($pdo, (int) $fa['id'], 'serwis@trooper.test', 'Sprawdzenie błędu API');
ok('dostęp serwisowy: link 30 min', $sOk && str_contains($sLien, 'p=lien'));
ok('powód bez 5 znaków: odmowa', wsm_ai_support_ouvrir($pdo, (int) $fa['id'], 'serwis@trooper.test', 'x')[0] === false);
$jr = wsm_ai_journal_lire($pdo, (int) $fa['id'], 5);
ok('klient widzi dostęp w dzienniku, z powodem', ($jr[0]['action'] ?? '') === 'acces_support' && str_contains((string) $jr[0]['detail'], 'Sprawdzenie błędu API'));
ok('dziennik innej firmy: nic z tej', !in_array('Sprawdzenie błędu API', array_column(wsm_ai_journal_lire($pdo, 999999), 'detail'), true));

echo "\n" . ($fail ? "✗ $fail échec(s), $pass réussite(s)\n" : "✓ $pass vérifications, toutes vertes\n");
exit($fail ? 1 : 0);
