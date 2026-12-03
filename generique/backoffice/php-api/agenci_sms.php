<?php
// ============================================================================
//  agenci_sms.php, la connexion à l'espace client Trooper par code SMS.
//
//  Le numéro est celui d'un MEMBRE (wsm_ai_membres.telephone), pas d'une
//  adresse : un même numéro peut ouvrir plusieurs entreprises. Le code a 6
//  chiffres, vit 300 s, tolère 5 essais, n'est jamais stocké en clair et se
//  jette après usage. Même réponse à l'écran que le numéro soit connu ou non
//  (connexion) : aucune énumération. Le SMS est payé par Trooper, jamais
//  débité du solde du client. Modèle : le code de la console (logowanie_wsb.php).
// ============================================================================
declare(strict_types=1);

const WSM_AI_CODE_SEC = 300;
const WSM_AI_CODE_ESSAIS = 5;
const WSM_AI_LIMITE_SMS_TEL = [3, 900];     // codes par numéro : nombre, fenêtre en secondes
const WSM_AI_LIMITE_SMS_IP = [10, 3600];    // envois par IP
const WSM_AI_LIMITE_CODE_IP = [20, 900];    // vérifications par IP

function wsm_ai_sms_actif(): bool {
    require_once __DIR__ . '/smsapi.php';
    return wsm_sms_enabled();
}

/** Le numéro en E.164 ('' si on ne sait pas le lire : jamais un destinataire inventé). */
function wsm_ai_tel(string $saisi): string {
    require_once __DIR__ . '/marketing.php';
    return wsm_mkt_phone($saisi);
}

/** Un numéro non vide déjà en E.164 : le seul qu'on ose chercher ou écrire en base ('' correspond à toutes les lignes sans numéro). */
function wsm_ai_tel_valide(string $tel): bool {
    return $tel !== '' && $tel === wsm_ai_tel($tel);
}

/** « +48 ••• ••200 » : de quoi reconnaître son numéro sans le montrer. */
function wsm_ai_tel_masque(string $e164): string {
    if (strlen($e164) < 7) return '•••';
    return substr($e164, 0, 3) . ' ••• ••' . substr($e164, -3);
}

/**
 * Crée les colonnes et tables de la connexion par SMS sur une base d'avant.
 * La colonne passe AVANT le schéma : son index l'exige.
 */
function wsm_ai_sms_pret(PDO $pdo): void {
    wsm_ensure_columns($pdo, 'wsm_ai_membres', [
        'telephone' => ["VARCHAR(20) NOT NULL DEFAULT ''", "TEXT NOT NULL DEFAULT ''"],
        // 0 = adresse jamais prouvée (espace d'essai ouvert par SMS) : un numéro non prouvé cède devant l'adresse prouvée par un lien.
        'email_verifie' => ["TINYINT(1) NOT NULL DEFAULT 1", "INTEGER NOT NULL DEFAULT 1"],
    ]);
    $mysql = wsm_config()['engine'] === 'mysql';
    if (in_array('telephone', wsm_table_columns($pdo, 'wsm_ai_membres'), true)) {
        try {
            if ($mysql) {
                $st = $pdo->query("SHOW INDEX FROM wsm_ai_membres WHERE Key_name = 'ix_wsm_ai_membres_tel'");
                if (!$st || $st->fetch() === false) $pdo->exec("ALTER TABLE wsm_ai_membres ADD KEY `ix_wsm_ai_membres_tel` (`telephone`)");
            } else {
                $pdo->exec("CREATE INDEX IF NOT EXISTS ix_wsm_ai_membres_tel ON wsm_ai_membres (telephone)");
            }
        } catch (Throwable $e) { error_log('wsm_ai_sms_pret : index telephone : ' . $e->getMessage()); }
    }
    if (!wsm_table_exists($pdo, 'wsm_ai_codes_sms') || !wsm_table_exists($pdo, 'wsm_ai_sms_freins')) {
        try { wsm_apply_schema($pdo); }
        catch (Throwable $e) { error_log('wsm_ai_sms_pret : schéma : ' . $e->getMessage()); }
    }
}

/**
 * Frein à fenêtre glissante. true = REFUSÉ. Compte la tentative (sauf $compter = false)
 * et purge les lignes de plus de 24 h.
 */
function wsm_ai_sms_frein(PDO $pdo, string $sorte, string $cle, array $limite, bool $compter = true): bool {
    $now = time();
    $pdo->prepare("DELETE FROM wsm_ai_sms_freins WHERE quand < ?")->execute([$now - 86400]);
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_sms_freins WHERE sorte = ? AND cle = ? AND quand >= ?");
    if (!$compter) {
        $cnt->execute([$sorte, $cle, $now - (int) $limite[1]]);
        return (int) $cnt->fetchColumn() >= (int) $limite[0];
    }
    // On inscrit D'ABORD, puis on compte (la ligne qu'on vient d'ajouter comprise) : des appels
    // simultanés se voient les uns les autres, ils ne passent pas tous sur le même décompte.
    $pdo->prepare("INSERT INTO wsm_ai_sms_freins (sorte, cle, quand) VALUES (?,?,?)")->execute([$sorte, $cle, $now]);
    $id = (int) $pdo->lastInsertId();
    $cnt->execute([$sorte, $cle, $now - (int) $limite[1]]);
    if ((int) $cnt->fetchColumn() > (int) $limite[0]) {
        $pdo->prepare("DELETE FROM wsm_ai_sms_freins WHERE id = ?")->execute([$id]);
        return true;
    }
    return false;
}

function wsm_ai_code_hash(string $but, string $tel, string $email, string $code): string {
    return hash('sha256', $but . '|' . $tel . '|' . $email . '|' . $code);
}

/** Le texte du SMS : ASCII (GSM-7), dans la langue demandée (repli : fr), plus la ligne de remplissage automatique iPhone. */
function wsm_ai_sms_texte(string $code, string $langue): string {
    $t = [
        'fr' => 'Trooper : votre code %s, valable 5 min',
        'pl' => 'Trooper: Twoj kod %s, wazny 5 min',
        'en' => 'Trooper: your code %s, valid 5 min',
        'nl' => 'Trooper: uw code %s, 5 min geldig',
    ];
    $s = sprintf($t[$langue] ?? $t['fr'], $code);
    $host = strtolower((string) parse_url((string) (wsm_config()['shop_url'] ?? ''), PHP_URL_HOST));
    if (preg_match('/^(?=.*[a-z])[a-z0-9-]+(\.[a-z0-9-]+)+$/', $host)) $s .= "\n\n@" . $host . ' #' . $code;
    return $s;
}

/** L'envoi. WSM_AI_SMS_FICHIER est un crochet de test : jamais réglé en production. */
function wsm_ai_sms_envoyer(string $tel, string $texte): bool {
    $f = (string) getenv('WSM_AI_SMS_FICHIER');
    if ($f !== '') return file_put_contents($f, $tel . "\t" . $texte . "\n", FILE_APPEND | LOCK_EX) !== false;
    require_once __DIR__ . '/smsapi.php';
    return (bool) (wsm_sms_send_raw($tel, $texte, false)['ok'] ?? false);
}

/**
 * Les entreprises ouvertes par ce numéro : UNIQUEMENT les lignes qui le portent
 * (un collaborateur sans numéro dans l'entreprise A ne s'y ouvre pas parce qu'un
 * autre espace de la même adresse a un numéro).
 */
function wsm_ai_firmy_du_tel(PDO $pdo, string $tel): array {
    if (!wsm_ai_tel_valide($tel)) return [];
    $st = $pdo->prepare("SELECT f.*, m.role AS m_role, m.id AS m_id, m.email AS m_email FROM wsm_ai_membres m JOIN wsm_ai_firmy f ON f.id = m.firma_id
                          WHERE m.telephone = ? AND m.statut <> 'desactive' AND f.donnees <> 'supprimees' ORDER BY f.nom");
    $st->execute([$tel]);
    return $st->fetchAll() ?: [];
}

/**
 * Envoie un code. 'ok' | 'tel' (numéro illisible) | 'limit' | 'sms'.
 * $but : connexion | essai | portable | changer. Pour « connexion », un numéro
 * sans membre rend 'ok' sans rien envoyer (même réponse qu'un numéro connu).
 */
function wsm_ai_code_envoyer(PDO $pdo, string $but, string $tel, string $email, int $firmaId, string $ip, string $langue = 'fr'): string {
    wsm_ai_pret($pdo);
    if (wsm_ai_sms_frein($pdo, 'sms-ip', $ip, WSM_AI_LIMITE_SMS_IP)) return 'limit';
    $tel = wsm_ai_tel($tel);
    if ($tel === '') return 'tel';
    if (wsm_ai_sms_frein($pdo, 'sms-tel', $tel, WSM_AI_LIMITE_SMS_TEL)) return 'limit';
    $email = strtolower(trim($email));
    if ($but === 'connexion' && !wsm_ai_firmy_du_tel($pdo, $tel)) return 'ok';
    $code = sprintf('%06d', random_int(0, 999999));
    $efface = fn() => $pdo->prepare("DELETE FROM wsm_ai_codes_sms WHERE but = ? AND telephone = ? AND email = ?")->execute([$but, $tel, $email]);
    $efface();
    $pdo->prepare("INSERT INTO wsm_ai_codes_sms (but, telephone, email, firma_id, hash, expire, essais, created_at) VALUES (?,?,?,?,?,?,0,?)")
        ->execute([$but, $tel, $email, max(0, $firmaId), wsm_ai_code_hash($but, $tel, $email, $code), time() + WSM_AI_CODE_SEC, wsm_ai_maintenant()]);
    if (!wsm_ai_sms_envoyer($tel, wsm_ai_sms_texte($code, $langue))) {
        $efface();
        return 'sms';
    }
    return 'ok';
}

/** Vérifie un code. @return array{wynik:string, firma:int} wynik = ok | zly | stary | limit */
function wsm_ai_code_verifier(PDO $pdo, string $but, string $tel, string $email, string $code, string $ip): array {
    wsm_ai_pret($pdo);
    if (wsm_ai_sms_frein($pdo, 'code-ip', $ip, WSM_AI_LIMITE_CODE_IP)) return ['wynik' => 'limit', 'firma' => 0];
    $tel = wsm_ai_tel($tel);
    $email = strtolower(trim($email));
    $code = trim($code);
    if ($tel === '' || !preg_match('/^\d{6}$/', $code)) return ['wynik' => 'zly', 'firma' => 0];
    $cle = [$but, $tel, $email];
    $usun = fn() => $pdo->prepare("DELETE FROM wsm_ai_codes_sms WHERE but = ? AND telephone = ? AND email = ?")->execute($cle);
    // L'essai se prend par UNE écriture conditionnelle : seules les requêtes qui la gagnent comparent,
    // et jamais plus de WSM_AI_CODE_ESSAIS, quel que soit le nombre de requêtes simultanées.
    $u = $pdo->prepare("UPDATE wsm_ai_codes_sms SET essais = essais + 1 WHERE but = ? AND telephone = ? AND email = ? AND essais < ? AND expire >= ?");
    $u->execute([$but, $tel, $email, WSM_AI_CODE_ESSAIS, time()]);
    if ($u->rowCount() !== 1) {
        $st = $pdo->prepare("SELECT expire, essais FROM wsm_ai_codes_sms WHERE but = ? AND telephone = ? AND email = ?");
        $st->execute($cle);
        $r = $st->fetch();
        if (!$r || (int) $r['expire'] < time()) { $usun(); return ['wynik' => 'stary', 'firma' => 0]; }
        $usun();
        return ['wynik' => 'limit', 'firma' => 0];
    }
    $st = $pdo->prepare("SELECT hash, firma_id FROM wsm_ai_codes_sms WHERE but = ? AND telephone = ? AND email = ?");
    $st->execute($cle);
    $r = $st->fetch();
    if (!$r) return ['wynik' => 'stary', 'firma' => 0];
    if (!hash_equals((string) $r['hash'], wsm_ai_code_hash($but, $tel, $email, $code))) return ['wynik' => 'zly', 'firma' => 0];
    // Une seule requête gagne la suppression : deux envois simultanés du bon code n'ouvrent qu'une fois.
    $d = $pdo->prepare("DELETE FROM wsm_ai_codes_sms WHERE but = ? AND telephone = ? AND email = ? AND hash = ?");
    $d->execute([$but, $tel, $email, $r['hash']]);
    if ($d->rowCount() !== 1) return ['wynik' => 'stary', 'firma' => 0];
    return ['wynik' => 'ok', 'firma' => (int) $r['firma_id']];
}

/**
 * Après un lien e-mail et un code juste : pose le numéro sur les lignes non désactivées de cette adresse qui n'en ont pas,
 * et le REMPLACE sur celles dont l'adresse n'a jamais été prouvée (email_verifie = 0, essai ouvert par SMS : l'adresse
 * prouvée l'emporte sur un numéro non prouvé). Un numéro d'une ligne à adresse prouvée n'est jamais remplacé.
 * Toutes les lignes non désactivées de l'adresse passent alors « adresse prouvée ».
 */
function wsm_ai_tel_poser_email(PDO $pdo, string $email, string $tel): int {
    if (!wsm_ai_tel_valide($tel) || trim($email) === '') return 0;
    $email = strtolower(trim($email));
    $st = $pdo->prepare("UPDATE wsm_ai_membres SET telephone = ? WHERE email = ? AND statut <> 'desactive' AND (telephone = '' OR email_verifie = 0)");
    $st->execute([$tel, $email]);
    $n = $st->rowCount();
    $pdo->prepare("UPDATE wsm_ai_membres SET email_verifie = 1 WHERE email = ? AND statut <> 'desactive'")->execute([$email]);
    return $n;
}

/** Remplace un numéro par un autre sur toutes les lignes qui le portent. */
function wsm_ai_tel_changer(PDO $pdo, string $ancien, string $nouveau): int {
    if (!wsm_ai_tel_valide($ancien) || !wsm_ai_tel_valide($nouveau)) return 0;
    $st = $pdo->prepare("UPDATE wsm_ai_membres SET telephone = ? WHERE telephone = ?");
    $st->execute([$nouveau, $ancien]);
    return $st->rowCount();
}

/** Cette adresse a-t-elle une ligne non désactivée sans numéro ? */
function wsm_ai_email_sans_tel(PDO $pdo, string $email): bool {
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_membres WHERE email = ? AND telephone = '' AND statut <> 'desactive'");
    $st->execute([strtolower(trim($email))]);
    return (int) $st->fetchColumn() > 0;
}

/** Le lien e-mail ne sert qu'à poser un premier numéro, à reprendre une adresse dont le numéro n'est pas prouvé, ou quand le SMS est éteint. */
function wsm_ai_lien_permis(PDO $pdo, string $email): bool {
    if (!wsm_ai_sms_actif() || wsm_ai_email_sans_tel($pdo, $email)) return true;
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_membres WHERE email = ? AND telephone <> '' AND email_verifie = 0 AND statut <> 'desactive'");
    $st->execute([strtolower(trim($email))]);
    return (int) $st->fetchColumn() > 0;
}

/** Un code juste vaut ouverture : les lignes de ce numéro passent actives. */
function wsm_ai_membres_connectes_tel(PDO $pdo, string $tel): void {
    if (!wsm_ai_tel_valide($tel)) return;
    $pdo->prepare("UPDATE wsm_ai_membres SET statut = 'actif', last_login = ? WHERE telephone = ? AND statut <> 'desactive'")
        ->execute([wsm_ai_maintenant(), $tel]);
}

/** Efface le numéro d'un membre de CETTE entreprise (il devra le redonner). Mêmes droits que le retrait d'un membre. */
function wsm_ai_membre_tel_effacer(PDO $pdo, array $firma, array $par, int $id): array {
    if (!wsm_ai_peut($par, 'admin')) return [false, wsm_ai_t('Action réservée aux administrateurs.')];
    $st = $pdo->prepare("SELECT * FROM wsm_ai_membres WHERE id = ? AND firma_id = ?");
    $st->execute([$id, (int) $firma['id']]);
    $m = $st->fetch();
    if (!$m) return [false, wsm_ai_t('Membre introuvable.')];
    if ($m['role'] === 'proprietaire') return [false, wsm_ai_t('Le numéro du propriétaire ne s\'efface pas ici.')];
    if ($m['role'] === 'admin' && !wsm_ai_peut($par, 'proprietaire')) return [false, wsm_ai_t('Seul le propriétaire efface le numéro d\'un administrateur.')];
    if ((int) $m['id'] === (int) ($par['id'] ?? 0)) return [false, wsm_ai_t('Vous ne pouvez pas effacer votre propre numéro.')];
    $pdo->prepare("UPDATE wsm_ai_membres SET telephone = '' WHERE id = ?")->execute([$id]);
    wsm_ai_journal($pdo, (int) $firma['id'], (string) $par['email'], 'membre_tel_efface', (string) $m['email']);
    return [true, wsm_ai_t('Numéro effacé pour %s.', $m['email'])];
}

/** Console : vide le numéro d'une ligne de CETTE entreprise (propriétaire compris). La personne reprendra le lien e-mail et redonnera un numéro. */
function wsm_ai_console_tel_effacer(PDO $pdo, int $firmaId, int $membreId, string $kto): bool {
    $st = $pdo->prepare("SELECT email, telephone FROM wsm_ai_membres WHERE id = ? AND firma_id = ?");
    $st->execute([$membreId, $firmaId]);
    $m = $st->fetch();
    if (!$m || (string) $m['telephone'] === '') return false;
    $pdo->prepare("UPDATE wsm_ai_membres SET telephone = '' WHERE id = ? AND firma_id = ?")->execute([$membreId, $firmaId]);
    wsm_ai_journal($pdo, $firmaId, $kto, 'tel_efface_console', (string) $m['email']);
    return true;
}
