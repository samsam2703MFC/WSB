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
const WSM_AI_LIMITE_SMS_IP = [50, 3600];    // envois par IP
const WSM_AI_LIMITE_CODE_IP = [100, 900];    // vérifications par IP
const WSM_AI_LIMITE_SMS_TEL_JOUR = [10, 86400];   // codes par numéro et par jour, tous buts confondus
const WSM_AI_LIMITE_SMS_GLOBAL = [200, 3600];     // SMS envoyés par heure, toute la boutique (clé « global »)
const WSM_AI_PANNE_SEC = 1800;              // une panne de SMSAPI rouvre le lien e-mail pendant 30 min après le dernier échec
const WSM_AI_PANNE_GARDE = 7 * 86400;       // le marqueur de panne survit à la purge de 24 h des freins (la console le montre 24 h)
/** Les pays où le code part par SMS (indicatifs E.164). Les autres sont refusés comme un numéro invalide. */
const WSM_AI_PAYS_SMS = ['+48', '+33', '+32', '+31', '+49', '+352', '+41', '+44', '+43', '+420', '+34', '+39'];

function wsm_ai_sms_actif(): bool {
    require_once __DIR__ . '/smsapi.php';
    return wsm_sms_enabled();
}

/**
 * Le numéro en E.164 ('' si on ne sait pas le lire : jamais un destinataire inventé).
 * Hors de l'interface polonaise, un numéro sans indicatif (ni « + » ni « 00 ») est refusé : « 06 12 34 56 78 »
 * tapé par un Français deviendrait sinon un portable polonais (+48 612…) et le code partirait chez un inconnu.
 * Seuls les pays de WSM_AI_PAYS_SMS passent.
 */
function wsm_ai_tel(string $saisi, string $langue = 'pl'): string {
    require_once __DIR__ . '/marketing.php';
    if ($langue !== 'pl' && !wsm_ai_tel_indicatif($saisi)) return '';
    $tel = wsm_mkt_phone($saisi);
    return $tel !== '' && wsm_ai_tel_pays($tel) ? $tel : '';
}

/** La saisie commence-t-elle par un indicatif (« + » ou « 00 ») ? */
function wsm_ai_tel_indicatif(string $saisi): bool {
    $net = preg_replace('/[^\d+]/', '', trim($saisi)) ?? '';
    return str_starts_with($net, '+') || str_starts_with($net, '00');
}

/** Un numéro E.164 d'un pays où l'on envoie des SMS. */
function wsm_ai_tel_pays(string $e164): bool {
    foreach (WSM_AI_PAYS_SMS as $p) if (str_starts_with($e164, $p)) return true;
    return false;
}

/** Pourquoi wsm_ai_tel() a refusé cette saisie : le message à montrer, dans la langue courante. */
function wsm_ai_tel_refus(string $saisi, string $langue): string {
    require_once __DIR__ . '/marketing.php';
    $chiffres = preg_replace('/\D/', '', $saisi) ?? '';
    if ($langue !== 'pl' && $chiffres !== '' && !wsm_ai_tel_indicatif($saisi)) return wsm_ai_t('Saisissez votre numéro avec l\'indicatif du pays, par exemple +33 6 12 34 56 78.');
    $tel = wsm_mkt_phone($saisi);
    if ($tel !== '' && !wsm_ai_tel_pays($tel)) return wsm_ai_t('Ce pays n\'est pas encore pris en charge pour les SMS.');
    return wsm_ai_t('Numéro de portable invalide.');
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
    static $fait = [];   // une vérification de schéma par PDO et par requête (comme wsm_ai_pret)
    $k = spl_object_id($pdo);
    if (isset($fait[$k])) return;
    $fait[$k] = true;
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
 * et purge les lignes de plus de 24 h (le marqueur de panne : 7 jours) et les codes périmés depuis plus d'une heure.
 */
function wsm_ai_sms_frein(PDO $pdo, string $sorte, string $cle, array $limite, bool $compter = true): bool {
    $now = time();
    // Le marqueur de panne n'est pas un frein : il est gardé 7 jours (la console le montre 24 h).
    $pdo->prepare("DELETE FROM wsm_ai_sms_freins WHERE quand < ? AND sorte <> 'panne'")->execute([$now - 86400]);
    $pdo->prepare("DELETE FROM wsm_ai_sms_freins WHERE quand < ? AND sorte = 'panne'")->execute([$now - WSM_AI_PANNE_GARDE]);
    // Les codes périmés depuis plus d'une heure ne servent plus à rien (un code périmé récent répond encore « stary »).
    $pdo->prepare("DELETE FROM wsm_ai_codes_sms WHERE expire < ?")->execute([$now - 3600]);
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

/**
 * L'envoi. WSM_AI_SMS_FICHIER est un crochet de test : jamais réglé en production.
 * Un échec est écrit dans le journal d'erreurs de PHP (le code et le message de SMSAPI, jamais le numéro
 * ni le code envoyé) ; un échec du COMPTE (crédit, jeton, expéditeur, réseau : « panne ») est noté en base :
 * le lien e-mail sert alors de repli (wsm_ai_sms_en_panne) et la console affiche une alerte.
 */
function wsm_ai_sms_envoyer(PDO $pdo, string $tel, string $texte): bool {
    $f = (string) getenv('WSM_AI_SMS_FICHIER');
    if ($f !== '') return @file_put_contents($f, $tel . "\t" . $texte . "\n", FILE_APPEND | LOCK_EX) !== false;
    require_once __DIR__ . '/smsapi.php';
    $r = wsm_sms_send_raw($tel, $texte, false);
    if (!empty($r['ok'])) return true;
    // Un message d'erreur peut citer le destinataire : toute suite de 6 chiffres ou plus est masquée.
    $err = preg_replace('/\d{6,}/', '…', mb_substr((string) ($r['error'] ?? ''), 0, 300)) ?? '';
    error_log('[trooper] SMS du code non envoyé vers ' . wsm_ai_tel_masque($tel) . ' : ' . $err . (!empty($r['panne']) ? ' (panne du compte SMSAPI)' : ''));
    if (!empty($r['panne'])) wsm_ai_sms_panne_noter($pdo);
    return false;
}

/** Note une panne du compte SMSAPI (une seule ligne, la plus récente). */
function wsm_ai_sms_panne_noter(PDO $pdo): void {
    try {
        $pdo->prepare("DELETE FROM wsm_ai_sms_freins WHERE sorte = 'panne' AND cle = 'smsapi'")->execute();
        $pdo->prepare("INSERT INTO wsm_ai_sms_freins (sorte, cle, quand) VALUES ('panne', 'smsapi', ?)")->execute([time()]);
    } catch (Throwable $e) { error_log('[trooper] panne SMS non notée : ' . $e->getMessage()); }
}

/** L'instant du dernier échec du compte SMSAPI (0 : aucun dans les 7 derniers jours). */
function wsm_ai_sms_panne_derniere(PDO $pdo): int {
    try {
        return (int) ($pdo->query("SELECT MAX(quand) FROM wsm_ai_sms_freins WHERE sorte = 'panne' AND cle = 'smsapi'")->fetchColumn() ?: 0);
    } catch (Throwable $e) { return 0; }
}

/** SMSAPI a-t-il échoué (compte, pas un numéro) dans les $sec dernières secondes ? */
function wsm_ai_sms_en_panne(PDO $pdo, int $sec = WSM_AI_PANNE_SEC): bool {
    $t = wsm_ai_sms_panne_derniere($pdo);
    return $t > 0 && $t >= time() - $sec;
}

/**
 * Le SMS est-il, en ce moment, la porte d'entrée de l'espace client ? Réglé ET pas en panne récente.
 * Pendant une panne, le lien e-mail ouvre l'espace comme avant le SMS ; dès que le marqueur vieillit
 * (30 min sans nouvel échec), une session ouverte par lien e-mail ne mène de nouveau qu'à « portable ».
 */
function wsm_ai_sms_porte(PDO $pdo): bool {
    return wsm_ai_sms_actif() && !wsm_ai_sms_en_panne($pdo);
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
 * Envoie un code. 'ok' | 'tel' (numéro illisible, sans indicatif hors du polonais, ou pays non pris en charge) | 'limit' | 'sms'.
 * $but : connexion | essai | portable | changer | reconnexion. $langue : la langue de l'interface (lecture du
 * numéro, texte du SMS). Pour « connexion », un numéro sans membre rend 'ok' sans rien envoyer (même réponse
 * qu'un numéro connu) : les freins par IP et par numéro (3 par quart d'heure) répondent avant, pareil pour les deux.
 * Le plafond par numéro et par jour et le plafond global ne valent que pour essai/portable/changer ; seul un SMS
 * réellement envoyé à un de ces numéros compte dans le plafond global.
 */
function wsm_ai_code_envoyer(PDO $pdo, string $but, string $tel, string $email, int $firmaId, string $ip, string $langue = 'fr'): string {
    wsm_ai_pret($pdo);
    if (wsm_ai_sms_frein($pdo, 'sms-ip', $ip, WSM_AI_LIMITE_SMS_IP)) return 'limit';
    $tel = wsm_ai_tel($tel, $langue);
    if ($tel === '') return 'tel';
    if (wsm_ai_sms_frein($pdo, 'sms-tel', $tel, WSM_AI_LIMITE_SMS_TEL)) return 'limit';
    // Plafond par numéro et par jour, et plafond global : UNIQUEMENT pour un numéro pas encore prouvé (essai, portable, changer).
    // Sur connexion/reconnexion ils laisseraient n'importe qui enfermer un membre 24 h, ou vider le plafond global pour que personne n'entre.
    $neuf = in_array($but, ['essai', 'portable', 'changer'], true);
    if ($neuf) {
        if (wsm_ai_sms_frein($pdo, 'sms-tel-jour', $tel, WSM_AI_LIMITE_SMS_TEL_JOUR)) return 'limit';
        if (wsm_ai_sms_frein($pdo, 'sms-global', 'global', WSM_AI_LIMITE_SMS_GLOBAL, false)) return 'limit';
    }
    $email = strtolower(trim($email));
    if ($but === 'connexion' && !wsm_ai_firmy_du_tel($pdo, $tel)) return 'ok';
    if ($neuf && wsm_ai_sms_frein($pdo, 'sms-global', 'global', WSM_AI_LIMITE_SMS_GLOBAL)) return 'limit';
    $code = sprintf('%06d', random_int(0, 999999));
    $efface = fn() => $pdo->prepare("DELETE FROM wsm_ai_codes_sms WHERE but = ? AND telephone = ? AND email = ?")->execute([$but, $tel, $email]);
    $efface();
    try {
        $pdo->prepare("INSERT INTO wsm_ai_codes_sms (but, telephone, email, firma_id, hash, expire, essais, created_at) VALUES (?,?,?,?,?,?,0,?)")
            ->execute([$but, $tel, $email, max(0, $firmaId), wsm_ai_code_hash($but, $tel, $email, $code), time() + WSM_AI_CODE_SEC, wsm_ai_maintenant()]);
    } catch (PDOException $e) {
        // Une autre demande pour la même clé (double clic, deux onglets) a inséré entre l'effacement et l'insertion : elle a son code.
        return 'limit';
    }
    if (!wsm_ai_sms_envoyer($pdo, $tel, wsm_ai_sms_texte($code, $langue))) {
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

/** Le journal d'un geste sur un numéro : jamais le numéro complet, seulement sa forme masquée. */
function wsm_ai_journal_tel(PDO $pdo, int $firmaId, string $acteur, string $action, string $ancien, string $nouveau): void {
    $d = $ancien !== '' && $nouveau !== '' ? wsm_ai_tel_masque($ancien) . ' → ' . wsm_ai_tel_masque($nouveau)
       : wsm_ai_tel_masque($nouveau !== '' ? $nouveau : $ancien);
    wsm_ai_journal($pdo, $firmaId, $acteur, $action, $d);
}

/**
 * Ce numéro est-il déjà celui d'une AUTRE personne (autre adresse, ligne non retirée) dans l'une des entreprises
 * où il serait posé ? Un numéro ouvre toutes les lignes qui le portent : deux personnes d'une même entreprise ne le partagent pas.
 */
function wsm_ai_tel_conflit_firmes(PDO $pdo, array $firmaIds, string $email, string $tel): bool {
    $ids = array_values(array_unique(array_filter(array_map('intval', $firmaIds))));
    if (!$ids || !wsm_ai_tel_valide($tel)) return false;
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_membres WHERE telephone = ? AND email <> ? AND statut <> 'desactive'
                          AND firma_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
    $st->execute(array_merge([$tel, strtolower(trim($email))], $ids));
    return (int) $st->fetchColumn() > 0;
}

/** Les lignes où wsm_ai_tel_poser_email() écrirait le numéro de cette adresse. */
function wsm_ai_tel_lignes_a_poser(PDO $pdo, string $email): array {
    $st = $pdo->prepare("SELECT id, firma_id, telephone FROM wsm_ai_membres WHERE email = ? AND statut <> 'desactive' AND (telephone = '' OR email_verifie = 0)");
    $st->execute([strtolower(trim($email))]);
    return $st->fetchAll() ?: [];
}

/** Conflit pour « Ajoutez votre portable » (lien e-mail puis code). */
function wsm_ai_tel_conflit_email(PDO $pdo, string $email, string $tel): bool {
    return wsm_ai_tel_conflit_firmes($pdo, array_column(wsm_ai_tel_lignes_a_poser($pdo, $email), 'firma_id'), $email, $tel);
}

/** Conflit pour « Changer de numéro » : dans chaque entreprise du numéro actuel, le nouveau est-il à quelqu'un d'autre ? */
function wsm_ai_tel_conflit_changer(PDO $pdo, string $ancien, string $nouveau): bool {
    if (!wsm_ai_tel_valide($ancien) || !wsm_ai_tel_valide($nouveau)) return false;
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_membres a JOIN wsm_ai_membres b ON b.firma_id = a.firma_id
                          WHERE a.telephone = ? AND a.statut <> 'desactive' AND b.telephone = ? AND b.email <> a.email AND b.statut <> 'desactive'");
    $st->execute([$ancien, $nouveau]);
    return (int) $st->fetchColumn() > 0;
}

/** Conflit pour la confirmation d'un essai (une seule entreprise). */
function wsm_ai_tel_conflit_firma(PDO $pdo, int $firmaId, string $email, string $tel): bool {
    return wsm_ai_tel_conflit_firmes($pdo, [$firmaId], $email, $tel);
}

/**
 * Après un lien e-mail et un code juste : pose le numéro sur les lignes non désactivées de cette adresse qui n'en ont pas,
 * et le REMPLACE sur celles dont l'adresse n'a jamais été prouvée (email_verifie = 0, essai ouvert par SMS : l'adresse
 * prouvée l'emporte sur un numéro non prouvé). Un numéro d'une ligne à adresse prouvée n'est jamais remplacé.
 * Toutes les lignes non désactivées de l'adresse passent alors « adresse prouvée ». Chaque ligne écrite laisse une
 * trace dans le journal de son entreprise. Refusé (0, rien n'est écrit) si le numéro est celui d'une autre personne
 * d'une de ces entreprises.
 */
function wsm_ai_tel_poser_email(PDO $pdo, string $email, string $tel): int {
    if (!wsm_ai_tel_valide($tel) || trim($email) === '') return 0;
    $email = strtolower(trim($email));
    if (wsm_ai_tel_conflit_email($pdo, $email, $tel)) return 0;
    $u = $pdo->prepare("UPDATE wsm_ai_membres SET telephone = ? WHERE id = ? AND statut <> 'desactive' AND (telephone = '' OR email_verifie = 0)");
    $n = 0;
    foreach (wsm_ai_tel_lignes_a_poser($pdo, $email) as $l) {
        $avant = (string) $l['telephone'];
        if ($avant === $tel) continue;
        $u->execute([$tel, (int) $l['id']]);
        if ($u->rowCount() !== 1) continue;
        $n++;
        wsm_ai_journal_tel($pdo, (int) $l['firma_id'], $email, $avant === '' ? 'tel_pose' : 'tel_remplace', $avant, $tel);
    }
    $pdo->prepare("UPDATE wsm_ai_membres SET email_verifie = 1 WHERE email = ? AND statut <> 'desactive'")->execute([$email]);
    return $n;
}

/** Remplace un numéro par un autre sur toutes les lignes qui le portent (journal dans chaque entreprise). 0 si conflit. */
function wsm_ai_tel_changer(PDO $pdo, string $ancien, string $nouveau): int {
    if (!wsm_ai_tel_valide($ancien) || !wsm_ai_tel_valide($nouveau)) return 0;
    if (wsm_ai_tel_conflit_changer($pdo, $ancien, $nouveau)) return 0;
    $st = $pdo->prepare("SELECT id, firma_id, email FROM wsm_ai_membres WHERE telephone = ?");
    $st->execute([$ancien]);
    $lignes = $st->fetchAll() ?: [];
    $u = $pdo->prepare("UPDATE wsm_ai_membres SET telephone = ? WHERE id = ? AND telephone = ?");
    $n = 0;
    foreach ($lignes as $l) {
        $u->execute([$nouveau, (int) $l['id'], $ancien]);
        if ($u->rowCount() !== 1) continue;
        $n++;
        wsm_ai_journal_tel($pdo, (int) $l['firma_id'], (string) $l['email'], 'tel_change', $ancien, $nouveau);
    }
    return $n;
}

/** Cette adresse a-t-elle une ligne non désactivée sans numéro ? */
function wsm_ai_email_sans_tel(PDO $pdo, string $email): bool {
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_membres WHERE email = ? AND telephone = '' AND statut <> 'desactive'");
    $st->execute([strtolower(trim($email))]);
    return (int) $st->fetchColumn() > 0;
}

/**
 * Le lien e-mail ne sert qu'à poser un premier numéro, à reprendre une adresse dont le numéro n'est pas prouvé,
 * quand le SMS est éteint, ou pendant une panne récente de SMSAPI (repli : personne n'est enfermé dehors).
 */
function wsm_ai_lien_permis(PDO $pdo, string $email): bool {
    if (!wsm_ai_sms_porte($pdo) || wsm_ai_email_sans_tel($pdo, $email)) return true;
    $st = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_membres WHERE email = ? AND telephone <> '' AND email_verifie = 0 AND statut <> 'desactive'");
    $st->execute([strtolower(trim($email))]);
    return (int) $st->fetchColumn() > 0;
}

/** Les adresses encore non prouvées des lignes de ce numéro (espaces ouverts, non supprimés). */
function wsm_ai_tel_non_verifie(PDO $pdo, string $tel): array {
    if (!wsm_ai_tel_valide($tel)) return [];
    $st = $pdo->prepare("SELECT DISTINCT m.email FROM wsm_ai_membres m JOIN wsm_ai_firmy f ON f.id = m.firma_id
                          WHERE m.telephone = ? AND m.email_verifie = 0 AND m.statut <> 'desactive' AND f.donnees <> 'supprimees' ORDER BY m.email");
    $st->execute([$tel]);
    return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
}

/**
 * Le lien « confirmer votre adresse » ouvert dans la session de ce numéro : les lignes qui portent CE numéro ET
 * cette adresse passent « adresse prouvée » (seulement elles). Rend le nombre de lignes confirmées.
 */
function wsm_ai_email_verifier(PDO $pdo, string $tel, string $email): int {
    if (!wsm_ai_tel_valide($tel) || trim($email) === '') return 0;
    $email = strtolower(trim($email));
    $st = $pdo->prepare("SELECT m.id, m.firma_id FROM wsm_ai_membres m JOIN wsm_ai_firmy f ON f.id = m.firma_id
                          WHERE m.telephone = ? AND m.email = ? AND m.email_verifie = 0 AND m.statut <> 'desactive' AND f.donnees <> 'supprimees'");
    $st->execute([$tel, $email]);
    $u = $pdo->prepare("UPDATE wsm_ai_membres SET email_verifie = 1 WHERE id = ? AND telephone = ? AND email = ? AND email_verifie = 0");
    $n = 0;
    foreach ($st->fetchAll() ?: [] as $l) {
        $u->execute([(int) $l['id'], $tel, $email]);
        if ($u->rowCount() !== 1) continue;
        $n++;
        wsm_ai_journal($pdo, (int) $l['firma_id'], $email, 'email_confirme', $email);
    }
    return $n;
}

/**
 * Envoie le lien « confirmer votre adresse » (7 jours, une fois), dans la langue courante. false : trop de demandes
 * (5 liens par heure et par adresse). Un e-mail resté dans la file de la boutique (Poczta) repartira de là.
 */
function wsm_ai_email_verifier_envoyer(PDO $pdo, string $email): bool {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    $j = wsm_ai_jeton_creer($pdo, $email, 'verifier', '', 7 * 24 * 60);
    if ($j === null) return false;
    wsm_ai_mail($pdo, $email, wsm_ai_t('Confirmez votre adresse e-mail Trooper'),
        wsm_ai_t("Bonjour,\n\nPour confirmer votre adresse e-mail sur Trooper, ouvrez ce lien dans le navigateur où vous êtes connecté à Trooper avec votre numéro de portable (valable 7 jours, une seule fois) :\n%s\n\nSi vous n'avez pas ouvert d'espace Trooper, ignorez ce message.\n\nL'équipe Trooper",
            wsm_ai_url('lien', ['j' => $j])));
    return true;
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

/**
 * Console : la personne a perdu son téléphone. Vide le numéro de cette ligne sur TOUTES les lignes qui le portent
 * (toutes ses entreprises : sinon le numéro perdu ouvrirait encore les autres), une ligne de journal dans chaque
 * entreprise touchée. La personne reprendra le lien e-mail et redonnera un numéro. Rend le nombre de lignes vidées.
 */
function wsm_ai_console_tel_effacer(PDO $pdo, int $firmaId, int $membreId, string $kto): int {
    $st = $pdo->prepare("SELECT email, telephone FROM wsm_ai_membres WHERE id = ? AND firma_id = ?");
    $st->execute([$membreId, $firmaId]);
    $m = $st->fetch();
    $tel = $m ? (string) $m['telephone'] : '';
    if ($tel === '') return 0;
    $st = $pdo->prepare("SELECT id, firma_id, email FROM wsm_ai_membres WHERE telephone = ?");
    $st->execute([$tel]);
    $u = $pdo->prepare("UPDATE wsm_ai_membres SET telephone = '' WHERE id = ? AND telephone = ?");
    $n = 0;
    foreach ($st->fetchAll() ?: [] as $l) {
        $u->execute([(int) $l['id'], $tel]);
        if ($u->rowCount() !== 1) continue;
        $n++;
        wsm_ai_journal($pdo, (int) $l['firma_id'], $kto, 'tel_efface_console', (string) $l['email'] . ' · ' . wsm_ai_tel_masque($tel));
    }
    return $n;
}
