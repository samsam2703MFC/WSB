<?php
// ============================================================================
//  Trooper — la session (lot 3 du socle, Task 1, 04/12/2026) : une personne d'un client, rien d'autre. Elle naît après
//  le bon code SMS (src/connexion_sms.php) et, si le numéro est chez plusieurs clients, le choix du compte ; elle dure
//  30 jours. Plus de connexion par l'ERP, plus de jeton de l'ERP gardé, plus de réalm : le profil est celui de la
//  personne chez son client.
//  Le cookie troop_s porte un numéro de session et un secret tiré au hasard ; la base n'en garde que l'empreinte.
//  L'échéance (expire) est un instant (secondes depuis 1970, comparé à time()) : le fuseau du client n'y change rien
//  (L2-R32).
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_COOKIE_TROOP = 'troop_s';
const TR_SESSION_DUREE = 2592000;   // 30 jours

/** Pose un cookie de Trooper (httponly, Lax, secure en https). En ligne de commande (les tests) ou après l'envoi des
 *  en-têtes : $_COOKIE seulement. Une valeur vide l'efface. */
function tr_cookie(string $nom, string $val, int $exp): void {
    if (PHP_SAPI === 'cli' || headers_sent()) { if ($val === '') unset($_COOKIE[$nom]); else $_COOKIE[$nom] = $val; return; }
    setcookie($nom, $val, ['expires' => $exp, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => (($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')]);
    if ($val === '') unset($_COOKIE[$nom]); else $_COOKIE[$nom] = $val;
}

/**
 * La session du cookie, si elle vaut : ['client_id', 'personne_id'] ; sinon null. Elle vaut quand son secret est le bon,
 * que son échéance n'est pas passée, et que sa personne est active, chez le client de la session. Lue sans garde (le
 * client n'est pas encore fixé : c'est elle qui le dit). Aucun client fixé : elle fixe le sien (tr_client_fixer :
 * TrClientRefuse si ce client est suspendu ou absent) ; un autre client déjà fixé : null, une session n'est jamais lue
 * sous un autre client. Pose $GLOBALS['TR_SESSION'] (la session de cette requête ; support : l'exploitant d'un accès
 * support, 0 pour la personne elle-même, lot 3, Task 2).
 */
function tr_session(): ?array {
    $c = (string) ($_COOKIE[TR_COOKIE_TROOP] ?? '');
    if (!preg_match('/^(\d+)\.([a-f0-9]{48})$/', $c, $m)) return null;
    $s = tr_un_brut('SELECT id, client_id, personne_id, empreinte, expire, vu, support FROM ai_tro_sessions WHERE id = ?', [(int) $m[1]]);
    if (!$s || !hash_equals((string) $s['empreinte'], hash('sha256', $m[2])) || (int) $s['expire'] <= time()) return null;
    $p = tr_un_brut('SELECT client_id, actif FROM ai_tro_personnes WHERE id = ?', [(int) $s['personne_id']]);
    if (!$p || !(int) $p['actif'] || (int) $p['client_id'] !== (int) $s['client_id']) return null;
    // un accès support ne survit pas à son exploitant retiré (bin/exploitant.php retirer)
    if ((int) $s['support'] > 0 && !(int) tr_val_brut('SELECT actif FROM ai_tro_exploitants WHERE id = ?', [(int) $s['support']])) return null;
    $client = (int) $s['client_id'];
    if (!tr_client_fixe()) tr_client_fixer($client);
    elseif (tr_client() !== $client) return null;
    if (strtotime((string) $s['vu']) < time() - 300) tr_q('UPDATE ai_tro_sessions SET vu = ? WHERE id = ? AND client_id = ?', [tr_maintenant(), (int) $s['id'], $client]);
    // support : l'exploitant d'un accès support (src/exploitants.php, lecture seule, 2 heures) ; 0 sinon.
    $GLOBALS['TR_SESSION'] = ['id' => (int) $s['id'], 'client_id' => $client, 'personne_id' => (int) $s['personne_id'], 'support' => (int) $s['support']];
    return ['client_id' => $client, 'personne_id' => (int) $s['personne_id']];
}

/**
 * Ouvre une session pour une personne active d'un client actif (après le bon code, et le choix du compte) : le client
 * est fixé, la ligne créée (l'empreinte du secret, l'échéance dans 30 jours), le cookie troop_s posé, la personne
 * devient celle qui parle ; sans langue en base, elle prend celle choisie avant d'entrer (le cookie trooper_langue,
 * T4-6). InvalidArgumentException si la personne n'est pas une personne active de ce client ; TrClientRefuse si le
 * client n'est pas actif.
 */
function tr_session_ouvrir(int $client, int $personne): void {
    tr_client_fixer($client);
    $p = tr_personne($personne);
    if (!$p || !$p['actif']) throw new InvalidArgumentException(tr_t('personne inconnue chez ce client'));
    $secret = bin2hex(random_bytes(24));
    $sid = tr_inserer('ai_tro_sessions', ['personne_id' => $personne, 'empreinte' => hash('sha256', $secret), 'expire' => time() + TR_SESSION_DUREE,
        'cree' => tr_maintenant(), 'vu' => tr_maintenant()]);
    tr_maj('ai_tro_personnes', $personne, ['derniere_connexion' => tr_maintenant()]);
    tr_cookie(TR_COOKIE_TROOP, $sid . '.' . $secret, time() + TR_SESSION_DUREE);
    $GLOBALS['TR_SESSION'] = ['id' => $sid, 'client_id' => $client, 'personne_id' => $personne, 'support' => 0];
    tr_moi_poser(tr_personne($personne));
    tr_langue_retenir_a_l_entree();   // la langue choisie avant d'entrer, si elle n'en a pas encore (T4-6)
}

/** Ferme la session du cookie (son échéance passe à 0) et efface le cookie. Sans session valable : le cookie seul. */
function tr_deconnecter(): void {
    try { $s = tr_session(); } catch (TrClientRefuse $e) { $s = null; }   // le cookie d'un client suspendu : effacé quand même
    if ($s) tr_q('UPDATE ai_tro_sessions SET expire = 0 WHERE id = ? AND client_id = ?', [(int) $GLOBALS['TR_SESSION']['id'], $s['client_id']]);
    unset($GLOBALS['TR_SESSION']);
    tr_cookie(TR_COOKIE_TROOP, '', time() - 3600);
}
