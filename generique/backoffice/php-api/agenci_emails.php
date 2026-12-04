<?php
// ============================================================================
//  agenci_emails.php, les e-mails de Trooper : les 13 types et leurs textes.
//
//  Chaque type a un texte d'origine (en français, traduit par wsm_ai_t comme
//  avant) et, par langue, un modèle que la console peut remplacer. Ce fichier
//  ne rend que du TEXTE ; la mise en page vient plus tard.
//
//  Un modèle réglé par la console écrit ses variables entre accolades :
//  {lien}, {entreprise}… Une variable inconnue, ou un lien obligatoire qui
//  manque, refuse l'enregistrement. Le « % » d'un modèle est un « % » : on ne
//  passe jamais un modèle réglé par vsprintf.
//
//  Chargé par agenci.php (qui fournit wsm_ai_t, wsm_ai_langue,
//  wsm_ai_dans_langue, wsm_ai_maintenant, wsm_ai_journal, WSM_AI_LANGUES).
//  Les modèles sont globaux (pas par entreprise) : ni export ni purge.
// ============================================================================

const WSM_AI_EMAIL_SUJET_MAX = 200;
const WSM_AI_EMAIL_CORPS_MAX = 5000;

/** La table des modèles, sur une base d'avant. */
function wsm_ai_emails_pret(PDO $pdo): void {
    static $fait = [];
    $k = spl_object_id($pdo);
    if (isset($fait[$k])) return;
    if (!wsm_table_exists($pdo, 'wsm_ai_emails_modeles')) wsm_apply_schema($pdo);
    $fait[$k] = true;
}

/**
 * Les 13 types d'e-mails de Trooper.
 *
 * sujet / corps : les textes d'origine, appelés avec les valeurs des variables dans l'ordre de
 * vars_sujet / vars_corps. Les littéraux restent dans wsm_ai_t() : l'inventaire des traductions
 * (agenci_lang/cles.php) les trouve.
 * requis : variables qui doivent figurer dans le corps d'un modèle réglé (un e-mail sans son lien est inutile).
 * bouton : variable portant le lien du bouton. marque : qui signe la mise en page (firma, invitante, trooper).
 * troop : la mascotte accompagne-t-elle cet e-mail.
 *
 * @return array<string, array{libelle:string, sujet:Closure, corps:Closure, vars_sujet:list<string>, vars_corps:list<string>, requis:list<string>, bouton:?string, marque:string, troop:bool}>
 */
function wsm_ai_emails_types(): array {
    static $types = null;
    if ($types !== null) return $types;
    $invSujet = fn($entreprise) => wsm_ai_t('Invitation à rejoindre %s sur Trooper', $entreprise);
    $rappelCorps = fn($entreprise, $date, $lien) => wsm_ai_t("Bonjour,\n\nL'essai de « %s » se termine le %s.\nRien ne sera facturé automatiquement. Pour garder vos agents et vos réglages, choisissez une offre :\n%s\n\nL'équipe Trooper",
        $entreprise, $date, $lien);
    return $types = [
        'membre_invitation' => [
            'libelle' => 'Zaproszenie członka zespołu (logowanie SMS)',
            'sujet' => $invSujet,
            'corps' => fn($qui, $entreprise, $lien) => wsm_ai_t("Bonjour,\n\n%s vous invite à travailler avec les agents IA de « %s » sur Trooper.\n\nPour accepter (lien valable 72 heures, une seule fois) :\n%s\n\nVous y ajouterez votre numéro de portable et recevrez un code par SMS. Ensuite, vous vous connecterez toujours avec ce numéro et un code reçu par SMS.\n\nL'équipe Trooper",
                $qui, $entreprise, $lien),
            'vars_sujet' => ['entreprise'], 'vars_corps' => ['qui', 'entreprise', 'lien'],
            'requis' => ['lien'], 'bouton' => 'lien', 'marque' => 'firma', 'troop' => false,
        ],
        'membre_invitation_lien' => [
            'libelle' => 'Zaproszenie członka zespołu (logowanie linkiem)',
            'sujet' => $invSujet,
            'corps' => fn($qui, $entreprise, $lien) => wsm_ai_t("Bonjour,\n\n%s vous invite à travailler avec les agents IA de « %s » sur Trooper.\n\nPour vous connecter (lien valable 72 heures, une seule fois) :\n%s\n\nEnsuite, demandez simplement un nouveau lien de connexion avec votre adresse.\n\nL'équipe Trooper",
                $qui, $entreprise, $lien),
            'vars_sujet' => ['entreprise'], 'vars_corps' => ['qui', 'entreprise', 'lien'],
            'requis' => ['lien'], 'bouton' => 'lien', 'marque' => 'firma', 'troop' => false,
        ],
        'connexion' => [
            'libelle' => 'Link do logowania',
            'sujet' => fn() => wsm_ai_t('Votre lien de connexion Trooper'),
            'corps' => fn($lien) => wsm_ai_t("Bonjour,\n\nVoici votre lien de connexion à Trooper (valable 30 minutes, une seule fois) :\n%s\n\nSi vous n'avez rien demandé, ignorez ce message.\n\nL'équipe Trooper", $lien),
            'vars_sujet' => [], 'vars_corps' => ['lien'],
            'requis' => ['lien'], 'bouton' => 'lien', 'marque' => 'trooper', 'troop' => false,
        ],
        'essai_confirmation' => [
            'libelle' => 'Potwierdzenie okresu próbnego',
            'sujet' => fn() => wsm_ai_t('Confirmez votre essai Trooper'),
            'corps' => fn($salutation, $entreprise, $lien) => wsm_ai_t("%s\n\nPour confirmer votre adresse et démarrer l'essai de « %s » :\n%s\n\nLe lien est valable 24 heures. L'essai ne commence qu'au clic sur « Démarrer mon essai ».\n\nL'équipe Trooper",
                $salutation, $entreprise, $lien),
            'vars_sujet' => [], 'vars_corps' => ['salutation', 'entreprise', 'lien'],
            'requis' => ['lien'], 'bouton' => 'lien', 'marque' => 'trooper', 'troop' => false,
        ],
        'agents_prets' => [
            'libelle' => 'Agenci gotowi (po zamówieniu)',
            'sujet' => fn() => wsm_ai_t('Vos agents Trooper sont prêts'),
            'corps' => fn($message, $lien) => wsm_ai_t("Bonjour,\n\n%s\n\nPour vous connecter (lien valable 72 heures, une seule fois) :\n%s\n\nEnsuite : présentez votre entreprise, ajoutez vos documents, testez puis activez chaque agent.\n\nL'équipe Trooper",
                $message, $lien),
            'vars_sujet' => [], 'vars_corps' => ['message', 'lien'],
            'requis' => ['lien'], 'bouton' => 'lien', 'marque' => 'firma', 'troop' => true,
        ],
        'budget' => [
            'libelle' => 'Alert budżetu agenta',
            'sujet' => fn($seuil, $agent) => wsm_ai_t('Trooper : %s %% du budget de « %s »', $seuil, $agent),
            'corps' => fn($detail, $lien) => wsm_ai_t("Bonjour,\n\n%s\n\nDétail : %s\n\nL'équipe Trooper", $detail, $lien),
            'vars_sujet' => ['seuil', 'agent'], 'vars_corps' => ['detail', 'lien'],
            'requis' => [], 'bouton' => 'lien', 'marque' => 'firma', 'troop' => true,
        ],
        'essai_fin' => [
            'libelle' => 'Koniec okresu próbnego',
            'sujet' => fn() => wsm_ai_t('Votre essai Trooper est terminé'),
            'corps' => fn($entreprise, $date, $lien) => wsm_ai_t("Bonjour,\n\nL'essai de « %s » est terminé : les nouvelles tâches sont arrêtées et rien ne vous sera facturé.\n\nVos données sont conservées jusqu'au %s. D'ici là, vous pouvez souscrire (tout est gardé), exporter ou tout supprimer :\n%s\n\nL'équipe Trooper",
                $entreprise, $date, $lien),
            'vars_sujet' => [], 'vars_corps' => ['entreprise', 'date', 'lien'],
            'requis' => [], 'bouton' => 'lien', 'marque' => 'firma', 'troop' => false,
        ],
        'essai_rappel' => [
            'libelle' => 'Przypomnienie o końcu okresu próbnego (kilka dni)',
            'sujet' => fn($jours) => wsm_ai_t('Trooper : votre essai se termine dans %s jours', $jours),
            'corps' => $rappelCorps,
            'vars_sujet' => ['jours'], 'vars_corps' => ['entreprise', 'date', 'lien'],
            'requis' => [], 'bouton' => 'lien', 'marque' => 'firma', 'troop' => false,
        ],
        'essai_rappel_veille' => [
            'libelle' => 'Przypomnienie o końcu okresu próbnego (ostatni dzień)',
            'sujet' => fn($jours) => wsm_ai_t('Trooper : votre essai se termine dans %s jour', $jours),
            'corps' => $rappelCorps,
            'vars_sujet' => ['jours'], 'vars_corps' => ['entreprise', 'date', 'lien'],
            'requis' => [], 'bouton' => 'lien', 'marque' => 'firma', 'troop' => false,
        ],
        'recharge_auto_echec' => [
            'libelle' => 'Automatyczne doładowanie nie powiodło się',
            'sujet' => fn() => wsm_ai_t('Trooper : la recharge automatique a échoué'),
            'corps' => fn($entreprise, $raison, $lien) => wsm_ai_t("Bonjour,\n\nLa recharge automatique du solde de « %s » a échoué (%s). Elle est désactivée. Votre solde ne change que lorsque le paiement est confirmé.\n\nFaites une recharge à la main pour enregistrer une carte valide, puis réactivez la recharge automatique :\n%s\n\nL'équipe Trooper",
                $entreprise, $raison, $lien),
            'vars_sujet' => [], 'vars_corps' => ['entreprise', 'raison', 'lien'],
            'requis' => [], 'bouton' => 'lien', 'marque' => 'firma', 'troop' => false,
        ],
        'solde_bas' => [
            'libelle' => 'Niskie saldo',
            'sujet' => fn($solde) => wsm_ai_t('Trooper : solde bas, %s zł', $solde),
            'corps' => fn($entreprise, $solde, $seuil, $lien) => wsm_ai_t("Bonjour,\n\nLe solde de « %s » est de %s zł, sous le seuil de %s zł. Quand les crédits du mois d'un agent sont épuisés, une tâche que le solde ne couvre plus est refusée.\n\nRecharger le solde : %s\n\nVous ne recevrez pas d'autre message tant que le solde ne sera pas repassé au-dessus du seuil.\n\nL'équipe Trooper",
                $entreprise, $solde, $seuil, $lien),
            'vars_sujet' => ['solde'], 'vars_corps' => ['entreprise', 'solde', 'seuil', 'lien'],
            'requis' => [], 'bouton' => 'lien', 'marque' => 'firma', 'troop' => false,
        ],
        'marque_invitation' => [
            'libelle' => 'Zaproszenie do marki',
            'sujet' => fn($marque) => wsm_ai_t('Invitation à rejoindre la marque %s sur Trooper', $marque),
            'corps' => fn($entreprise, $marque, $lien) => wsm_ai_t("Bonjour,\n\n%s vous invite à rejoindre la marque « %s » sur Trooper : sa charte, ses logos et ses médias seront à la disposition de vos agents.\n\nPour accepter l'invitation (lien valable 7 jours) :\n%s\n\nSi vous ne vous attendiez pas à ce message, ignorez-le.\n\nL'équipe Trooper",
                $entreprise, $marque, $lien),
            'vars_sujet' => ['marque'], 'vars_corps' => ['entreprise', 'marque', 'lien'],
            'requis' => ['lien'], 'bouton' => 'lien', 'marque' => 'invitante', 'troop' => false,
        ],
        'email_verifier' => [
            'libelle' => 'Potwierdzenie adresu e-mail',
            'sujet' => fn() => wsm_ai_t('Confirmez votre adresse e-mail Trooper'),
            'corps' => fn($lien) => wsm_ai_t("Bonjour,\n\nPour confirmer votre adresse e-mail sur Trooper, ouvrez ce lien dans le navigateur où vous êtes connecté à Trooper avec votre numéro de portable (valable 7 jours, une seule fois) :\n%s\n\nSi vous n'avez pas ouvert d'espace Trooper, ignorez ce message.\n\nL'équipe Trooper", $lien),
            'vars_sujet' => [], 'vars_corps' => ['lien'],
            'requis' => ['lien'], 'bouton' => 'lien', 'marque' => 'trooper', 'troop' => false,
        ],
    ];
}

/** Un type du registre ; InvalidArgumentException s'il n'existe pas. */
function wsm_ai_email_type(string $type): array {
    $t = wsm_ai_emails_types();
    if (!isset($t[$type])) throw new InvalidArgumentException("Type d'e-mail inconnu : $type");
    return $t[$type];
}

/** Le texte d'origine d'un type dans une langue, ses variables écrites {nom}. @return array{sujet:string, corps:string} */
function wsm_ai_email_defaut(string $type, string $langue): array {
    $d = wsm_ai_email_type($type);
    $acc = fn(array $vars) => array_map(fn($v) => '{' . $v . '}', $vars);
    return wsm_ai_dans_langue($langue, fn() => [
        'sujet' => (string) ($d['sujet'])(...$acc($d['vars_sujet'])),
        'corps' => (string) ($d['corps'])(...$acc($d['vars_corps'])),
    ]);
}

/** Le modèle d'un type et d'une langue : celui de la console s'il existe, sinon le texte d'origine. @return array{sujet:string, corps:string, perso:bool} */
function wsm_ai_email_modele(PDO $pdo, string $type, string $langue): array {
    wsm_ai_email_type($type);
    try {
        wsm_ai_emails_pret($pdo);
        $st = $pdo->prepare("SELECT sujet, corps FROM wsm_ai_emails_modeles WHERE type = ? AND langue = ?");
        $st->execute([$type, $langue]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { $r = false; }   // la table manque : le texte d'origine, l'e-mail part
    if ($r) return ['sujet' => (string) $r['sujet'], 'corps' => (string) $r['corps'], 'perso' => true];
    return wsm_ai_email_defaut($type, $langue) + ['perso' => false];
}

/**
 * Le sujet et le corps à envoyer, dans la langue courante. Sans modèle de la console : les textes
 * d'origine, octet pour octet. Avec : les {variables} remplacées ; une accolade inconnue reste telle quelle.
 * $vars : nom => valeur.
 *
 * @return array{sujet:string, corps:string}
 */
function wsm_ai_email_textes(PDO $pdo, string $type, array $vars): array {
    $d = wsm_ai_email_type($type);
    $langue = wsm_ai_langue();
    $m = null;
    try {
        wsm_ai_emails_pret($pdo);
        $st = $pdo->prepare("SELECT sujet, corps FROM wsm_ai_emails_modeles WHERE type = ? AND langue = ?");
        $st->execute([$type, $langue]);
        $m = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) { $m = null; }
    if ($m === null) {
        $val = fn(array $noms) => array_map(fn($n) => $vars[$n] ?? '', $noms);
        return ['sujet' => (string) ($d['sujet'])(...$val($d['vars_sujet'])), 'corps' => (string) ($d['corps'])(...$val($d['vars_corps']))];
    }
    $sub = fn(string $texte, array $noms) => strtr($texte, array_combine(
        array_map(fn($n) => '{' . $n . '}', $noms),
        array_map(fn($n) => (string) ($vars[$n] ?? ''), $noms)) ?: []);
    return ['sujet' => $sub((string) $m['sujet'], $d['vars_sujet']), 'corps' => $sub((string) $m['corps'], $d['vars_corps'])];
}

/**
 * Enregistre le modèle d'une langue (console). Message en polonais.
 * @return array{0:bool, 1:string}
 */
function wsm_ai_email_modele_enregistrer(PDO $pdo, string $type, string $langue, string $sujet, string $corps, string $kto): array {
    $types = wsm_ai_emails_types();
    if (!isset($types[$type])) return [false, 'Nieznany typ wiadomości.'];
    if (!isset(WSM_AI_LANGUES[$langue])) return [false, 'Nieznany język.'];
    $d = $types[$type];
    $sujet = trim($sujet);
    $corps = trim(str_replace("\r\n", "\n", $corps));
    if ($sujet === '' || $corps === '') return [false, 'Temat i treść nie mogą być puste.'];
    if (preg_match('/[\r\n]/', $sujet)) return [false, 'Temat musi mieć jedną linię.'];
    if (mb_strlen($sujet) > WSM_AI_EMAIL_SUJET_MAX) return [false, 'Temat jest za długi (najwyżej ' . WSM_AI_EMAIL_SUJET_MAX . ' znaków).'];
    if (mb_strlen($corps) > WSM_AI_EMAIL_CORPS_MAX) return [false, 'Treść jest za długa (najwyżej ' . WSM_AI_EMAIL_CORPS_MAX . ' znaków).'];
    foreach ([['Temat', $sujet, $d['vars_sujet']], ['Treść', $corps, $d['vars_corps']]] as [$nom, $texte, $permis]) {
        // Toute accolade doit former exactement {variable permise} : {Lien}, {lien2}, {lien }, {} ou une accolade seule sont refusés.
        preg_match_all('/\{([^{}]*)\}/', $texte, $mm);
        $inconnues = array_values(array_unique(array_diff($mm[1], $permis)));
        if ($inconnues) {
            return [false, "$nom : nieznana zmienna {" . implode('}, {', $inconnues) . '}. Dozwolone: ' . ($permis ? '{' . implode('}, {', $permis) . '}' : 'brak') . '.'];
        }
        if (preg_match('/[{}]/', preg_replace('/\{[^{}]*\}/', '', $texte))) {
            return [false, "$nom : pojedynczy nawias { lub } jest niedozwolony."];
        }
    }
    foreach ($d['requis'] as $r) {
        if (!str_contains($corps, '{' . $r . '}')) return [false, 'Treść musi zawierać {' . $r . '}.'];
    }
    wsm_ai_emails_pret($pdo);
    $now = wsm_ai_maintenant();
    try {
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM wsm_ai_emails_modeles WHERE type = ? AND langue = ?")->execute([$type, $langue]);
        $pdo->prepare("INSERT INTO wsm_ai_emails_modeles (type, langue, sujet, corps, par, updated_at) VALUES (?,?,?,?,?,?)")
            ->execute([$type, $langue, $sujet, $corps, mb_substr($kto, 0, 200), $now]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[trooper] modèle d\'e-mail : ' . $e->getMessage());
        return [false, 'Zapis nie powiódł się.'];
    }
    wsm_ai_journal($pdo, 0, $kto, 'email_modele', "$type ($langue)");
    return [true, 'Zapisano: ' . $d['libelle'] . ' (' . strtoupper($langue) . ').'];
}

/** Rend à une langue le texte d'origine d'un type. */
function wsm_ai_email_modele_effacer(PDO $pdo, string $type, string $langue, string $kto): void {
    if (!isset(wsm_ai_emails_types()[$type])) return;
    wsm_ai_emails_pret($pdo);
    $pdo->prepare("DELETE FROM wsm_ai_emails_modeles WHERE type = ? AND langue = ?")->execute([$type, $langue]);
    wsm_ai_journal($pdo, 0, $kto, 'email_modele_reset', "$type ($langue)");
}
