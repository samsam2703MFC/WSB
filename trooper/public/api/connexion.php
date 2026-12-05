<?php
// La connexion par code SMS (lot 3 du socle, Task 1 ; src/connexion_sms.php). Un geste par écran :
//   POST {op: 'code', telephone}            → {message} : toujours le même, que le numéro ait accès ou non ; le code part
//                                             après la réponse (sa durée ne dit rien du numéro). 422 : un numéro illisible,
//                                             ou sans indicatif ni 0 en tête (TR_TEL_SANS_INDICATIF, T1-8).
//   POST {op: 'verifier', telephone, code, retour?}
//                                           → {comptes: [{client_id, client, profil}]} : les comptes de ce numéro. Un seul :
//                                             la session s'ouvre tout de suite ({connecte, moi, client, retour}) ;
//                                             plusieurs : le choix, à usage unique, gardé 5 minutes (cookie troop_c).
//                                             401 : code faux, échu, 5 essais passés, ou 20 essais faux de cette adresse
//                                             en une heure. Toute réponse met TR_SMS_VERIFIER_DUREE (T1-7).
//   POST {op: 'choisir', client_id, retour?} → ouvre la session chez ce client ({connecte, moi, client, retour}). 401 : pas
//                                             de choix en cours (échu, déjà pris) ; 403 : un client hors de la liste.
//   retour : où la page allait (?retour=/admin/), rendu s'il est un chemin de ce site (tr_chemin_retour), '' sinon.
//   Une session ouverte pose aussi le cookie d'appareil (troop_a, un an, T1-9) : le code de ce numéro, redemandé de ce
//   navigateur, n'est pas compté dans son plafond de 10 SMS par heure. Il ne donne aucun accès.
//   POST {op: 'deconnexion'}                → la session close, le cookie effacé.
//   POST {op: 'langue', langue}             → la personne connectée choisit sa langue (fr, pl, en, nl ; 400 sinon ; 401
//                                             sans session ; l'accès support : 403, comme tout POST) → {ok, langue}.
//   GET                                     → {connecte, moi, client, langue} : la session du cookie, s'il y en a une ;
//                                             langue : celle de l'écran (src/langues.php), avant la connexion aussi.
// La page tourne sans client fixé tant que la session ne le dit pas (TR_CONNEXION_SANS_CLIENT, L2-R18 : elle seule le
// pose). Le cookie resté d'un client suspendu ne la ferme pas : elle fait comme sans session.
define('TR_SANS_GARDE', 1);
define('TR_CONNEXION_SANS_CLIENT', 1);
require __DIR__ . '/_amorce.php';

tr_api(function () {
    $in = tr_entree();
    $retour = tr_chemin_retour((string) ($in['retour'] ?? ''));
    // La réponse d'une session ouverte : la personne et son client.
    $ouverte = static fn(array $extra = []) => tr_json($extra + ['connecte' => true, 'moi' => tr_moi_public(), 'client' => ['id' => tr_client(), 'nom' => tr_client_nom()],
        'langue' => tr_langue()]);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $op = (string) ($in['op'] ?? '');
        if ($op === 'deconnexion') { tr_deconnecter(); tr_json(['connecte' => false]); }
        if ($op === 'code') {
            $saisi = (string) ($in['telephone'] ?? '');
            $tel = tr_tel_normaliser($saisi);
            if ($tel === '') tr_erreur(tr_tel_sans_indicatif($saisi) ? tr_t(TR_TEL_SANS_INDICATIF) : tr_t('Numéro de portable illisible.'), 422);
            $ip = tr_ip_client();
            tr_json_puis(['message' => tr_t(TR_SMS_MESSAGE)], fn() => tr_sms_code_demander('connexion', $tel, $ip, tr_appareil_reconnu($tel)));
        }
        if ($op === 'verifier') {
            // Une durée fixe, jusqu'à un instant cible (pas une pause de plus) : qu'un code soit en cours ou non pour ce
            // numéro, juste ou faux, la réponse ne se mesure pas (T1-7).
            $fin = microtime(true) + TR_SMS_VERIFIER_DUREE;
            $tel = tr_tel_normaliser((string) ($in['telephone'] ?? ''));
            $comptes = tr_sms_code_verifier('connexion', $tel, (string) ($in['code'] ?? ''), tr_ip_client()) ? tr_comptes_du_tel($tel) : [];
            if (!$comptes) { tr_attendre_jusqua($fin); tr_erreur(tr_t('Code faux ou expiré.'), 401); }
            $liste = array_map(static fn($c) => ['client_id' => $c['client_id'], 'client' => $c['client'], 'profil' => $c['profil']], $comptes);
            if (count($comptes) === 1) {
                tr_session_ouvrir($comptes[0]['client_id'], $comptes[0]['personne_id']);
                tr_appareil_poser($tel);
                tr_attendre_jusqua($fin);
                $ouverte(['comptes' => $liste, 'retour' => $retour]);
            }
            tr_choix_ouvrir($tel);
            tr_attendre_jusqua($fin);
            tr_json(['comptes' => $liste]);
        }
        if ($op === 'choisir') {
            $tel = tr_choix_prendre();
            if ($tel === '') tr_erreur(tr_t('Le choix a expiré. Recommence.'), 401);
            $client = (int) ($in['client_id'] ?? 0);
            foreach (tr_comptes_du_tel($tel) as $c) {
                if ($c['client_id'] !== $client) continue;
                tr_session_ouvrir($c['client_id'], $c['personne_id']);
                tr_appareil_poser($tel);
                $ouverte(['retour' => $retour]);
            }
            tr_erreur(tr_t('Ce compte n\'est pas proposé à ce numéro.'), 403);
        }
        if ($op === 'langue') {
            if (!tr_client_fixe() || tr_session() === null) tr_json(['erreur' => tr_t('connexion exigée'), 'connexion' => true], 401);
            tr_moi_poser(tr_personne(tr_session()['personne_id']));
            try { tr_langue_personne_ecrire(is_string($in['langue'] ?? null) ? $in['langue'] : ''); }
            catch (InvalidArgumentException $e) { tr_erreur($e->getMessage(), 400); }
            tr_json(['ok' => true, 'langue' => tr_langue()]);
        }
        tr_erreur(tr_t('opération inconnue'), 400);
    }
    if (!tr_client_fixe() || tr_session() === null) tr_json(['connecte' => false, 'moi' => null, 'langue' => tr_langue_avant_connexion()]);
    tr_moi_poser(tr_personne(tr_session()['personne_id']));
    $ouverte();
});
