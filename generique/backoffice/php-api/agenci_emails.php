<?php
// ============================================================================
//  agenci_emails.php, les e-mails de Trooper : les 13 types et leurs textes.
//
//  Chaque type a un texte d'origine (en français, traduit par wsm_ai_t comme
//  avant) et, par langue, un modèle que la console peut remplacer. Le texte
//  part toujours ; wsm_ai_email() y joint un HTML aux couleurs de la marque
//  (logo et Troop en images intégrées cid:, jamais d'URL publique), et
//  retombe sur le texte seul (wsm_ai_mail) si la mise en page échoue.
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
        // Pas de tiret cadratin (U+2014) dans ce que lit le client ; le message le nomme sans l'écrire.
        if (str_contains($texte, "\u{2014}")) return [false, "$nom : bez długiej pauzy; użyj przecinka lub dwukropka."];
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

// ---------------------------------------------------------------------------
//  Mise en page HTML : aux couleurs de la marque, avec Troop
// ---------------------------------------------------------------------------

const WSM_AI_EMAIL_COULEUR = '#3D5AFE';      // Trooper, texte blanc
const WSM_AI_EMAIL_LARGEUR = 600;
const WSM_AI_EMAIL_LOGO_MAX = 200 * 1024;    // au-delà : réduit à 400 px de large
const WSM_AI_EMAIL_LOGO_LARGEUR = 400;
const WSM_AI_EMAIL_TROOP = 120;              // affiché à 120 px, PNG de 240 px
const WSM_AI_EMAIL_LOGO_PIXELS = 16000000;   // au-delà, l'image n'est pas décodée

/** La mémoire restante (memory_limit) suffit-elle pour $octets de plus ? Sans limite (-1) : oui. */
function wsm_ai_email_memoire_suffit(int $octets): bool {
    $l = trim((string) ini_get('memory_limit'));
    if ($l === '' || $l === '-1') return true;
    $n = (int) $l;
    $n *= match (strtolower(substr($l, -1))) { 'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1 };
    return $n <= 0 || memory_get_usage() + $octets < $n;
}

/** Le libellé du bouton d'un type (court, traduit). */
function wsm_ai_email_bouton_libelle(string $type): string {
    return match ($type) {
        'membre_invitation', 'marque_invitation' => wsm_ai_t('Accepter l\'invitation'),
        'membre_invitation_lien', 'connexion', 'agents_prets' => wsm_ai_t('Se connecter'),
        'essai_confirmation', 'email_verifier' => wsm_ai_t('Confirmer mon adresse'),
        'budget' => wsm_ai_t('Voir la consommation'),
        'essai_rappel', 'essai_rappel_veille' => wsm_ai_t('Choisir une offre'),
        'recharge_auto_echec', 'solde_bas' => wsm_ai_t('Recharger le solde'),
        default => wsm_ai_t('Ouvrir mon espace'),
    };
}

/** Le contraste WCAG d'une couleur #RRGGBB contre le blanc. */
function wsm_ai_email_contraste_blanc(string $hex): float {
    $l = 0.0;
    foreach ([0 => 0.2126, 1 => 0.7152, 2 => 0.0722] as $i => $poids) {
        $c = hexdec(substr($hex, 1 + 2 * $i, 2)) / 255;
        $l += $poids * ($c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4);
    }
    return 1.05 / ($l + 0.05);
}

/**
 * Un logo de la médiathèque prêt pour un e-mail : PNG, JPEG ou GIF d'après son contenu. Plus de
 * 200 Ko : réduit à 400 px de large par GD. Un WebP (le format où la médiathèque range les logos
 * quand GD le sait) est converti en PNG par GD. Les copies vont dans le dossier privé des médias
 * (cache-email/<id>-<fichier>-<mtime>-<octets>), refaites quand le logo change, effacées avec le média
 * (wsm_ai_media_cache_email_effacer). Une image trop grande pour être décodée sans risque (plus de
 * 16 millions de pixels, ou plus que la mémoire restante) est écartée : le nom de la marque en texte.
 * null si rien d'utilisable.
 * @return ?array{chemin:string, mime:string}
 */
function wsm_ai_email_logo_fichier(array $media): ?array {
    $fichier = (string) ($media['fichier'] ?? '');
    if (!wsm_ai_media_nom_valide($fichier)) return null;
    $chemin = wsm_ai_media_dir() . '/' . $fichier;
    if (!is_file($chemin) || !is_readable($chemin)) return null;
    $info = @getimagesize($chemin);
    $type = (int) ($info[2] ?? 0);
    // Garde-fou : un petit fichier très compressé peut annoncer des dimensions énormes, et GD réserverait
    // largeur × hauteur × 4 octets. Dépasser memory_limit est une erreur fatale (pas un Throwable) : l'e-mail serait perdu.
    $w = (int) ($info[0] ?? 0); $h = (int) ($info[1] ?? 0);
    if ($w <= 0 || $h <= 0 || $w * $h > WSM_AI_EMAIL_LOGO_PIXELS) return null;
    $mimes = [IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_GIF => 'image/gif'];
    $octets = (int) filesize($chemin);
    if (isset($mimes[$type]) && $octets <= WSM_AI_EMAIL_LOGO_MAX) return ['chemin' => $chemin, 'mime' => $mimes[$type]];
    if (!isset($mimes[$type]) && $type !== IMAGETYPE_WEBP) return null;   // SVG, autre : le nom en texte
    if (!extension_loaded('gd')) return null;                             // sans GD, pas de logo
    // L'image décodée, puis sa copie (réduite à 400 px au-delà de 200 Ko) : environ 5 octets par pixel chacune.
    $nwEstime = $octets > WSM_AI_EMAIL_LOGO_MAX ? min($w, WSM_AI_EMAIL_LOGO_LARGEUR) : $w;
    if (!wsm_ai_email_memoire_suffit(5 * ($w * $h + $nwEstime * (int) ceil($nwEstime * $h / $w)))) return null;

    $jpeg = $type === IMAGETYPE_JPEG;
    $dir = wsm_ai_media_dir() . '/cache-email';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) return null;
    $id = (int) ($media['id'] ?? 0);
    $prefixe = $dir . '/' . $id . '-' . pathinfo($fichier, PATHINFO_FILENAME) . '-';
    $cible = $prefixe . (int) filemtime($chemin) . '-' . $octets . ($jpeg ? '.jpg' : '.png');
    $mime = $jpeg ? 'image/jpeg' : 'image/png';
    if (is_file($cible)) return ['chemin' => $cible, 'mime' => $mime];

    $lire = [IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_GIF => 'imagecreatefromgif', IMAGETYPE_WEBP => 'imagecreatefromwebp'];
    if (!function_exists($lire[$type])) return null;
    $src = @($lire[$type])($chemin);
    if (!$src) return null;
    $w = imagesx($src); $h = imagesy($src);
    $ecrire = function (int $nw) use ($src, $w, $h, $jpeg, $cible): bool {
        $nh = max(1, (int) round($h * $nw / $w));
        $dst = imagecreatetruecolor($nw, $nh);
        if ($jpeg) {
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        } else {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $tmp = $cible . '.tmp-' . bin2hex(random_bytes(4));   // propre à cette requête : deux envois en même temps ne se marchent pas dessus
        $ok = $jpeg ? @imagejpeg($dst, $tmp, 85) : @imagepng($dst, $tmp, 9);
        imagedestroy($dst);
        if ($ok && @rename($tmp, $cible)) return true;
        @unlink($tmp);
        return false;
    };
    $largeur = $octets > WSM_AI_EMAIL_LOGO_MAX ? min($w, WSM_AI_EMAIL_LOGO_LARGEUR) : $w;
    $ok = $ecrire($largeur);
    // Un WebP léger peut peser lourd une fois en PNG : la même règle des 200 Ko.
    if ($ok && $largeur > WSM_AI_EMAIL_LOGO_LARGEUR && (int) filesize($cible) > WSM_AI_EMAIL_LOGO_MAX) $ok = $ecrire(WSM_AI_EMAIL_LOGO_LARGEUR);
    imagedestroy($src);
    if (!$ok) { @unlink($cible); return null; }
    @chmod($cible, 0644);
    // Les anciennes copies de ce logo ; jamais le fichier temporaire d'une autre requête en cours.
    foreach (glob($prefixe . '*') ?: [] as $vieux) if ($vieux !== $cible && !str_contains(basename($vieux), '.tmp-')) @unlink($vieux);
    return ['chemin' => $cible, 'mime' => $mime];
}

/**
 * Le PNG de Troop d'une illustration du design system (obrazy/postes/<x>.svg rendu en
 * obrazy/postes-png/<x>.png par tests/outils/troop_png.js) : dossier compilé, puis source.
 * Le design system de la boutique d'abord, puis celui de Trooper (seul à avoir Troop).
 * @return ?array{chemin:string, mime:string}
 */
function wsm_ai_email_troop_fichier(string $illustration): ?array {
    if (!preg_match('#^obrazy/postes/([a-z0-9-]+)\.svg$#', $illustration, $m)) return null;
    if (!function_exists('wsm_ds_slug')) require_once __DIR__ . '/ds.php';
    $rel = 'obrazy/postes-png/' . $m[1] . '.png';
    foreach (array_unique([wsm_ds_slug(), 'trooper-agents']) as $slug) {
        foreach ([wsm_ds_compile_dir($slug), wsm_ds_source_dir($slug)] as $d) {
            if (is_file("$d/$rel")) return ['chemin' => "$d/$rel", 'mime' => 'image/png'];
        }
    }
    return null;
}

/**
 * L'habillage d'un e-mail : la marque qui le signe, sa couleur, son logo, Troop.
 * $ctx : firma (array), marque_id (int), poste (array), tous facultatifs.
 * Marque « trooper » ou introuvable : Trooper, #3D5AFE, texte blanc, sans logo.
 *
 * @return array{nom:string, couleur:string, texte_bouton:string, logo:?array{chemin:string,mime:string}, troop:?array{chemin:string,mime:string}, agent:string, pied:string, bouton_libelle:string}
 */
function wsm_ai_email_habillage(PDO $pdo, string $type, array $ctx): array {
    $d = wsm_ai_email_type($type);
    $firma = is_array($ctx['firma'] ?? null) ? $ctx['firma'] : null;
    $poste = is_array($ctx['poste'] ?? null) ? $ctx['poste'] : null;
    $hab = ['nom' => 'Trooper', 'couleur' => WSM_AI_EMAIL_COULEUR, 'texte_bouton' => '#FFFFFF', 'logo' => null, 'troop' => null,
            'agent' => '', 'pied' => $firma !== null ? trim((string) ($firma['nom'] ?? '')) : '', 'bouton_libelle' => wsm_ai_email_bouton_libelle($type)];

    $marque = null;
    if ($d['marque'] !== 'trooper') {
        $mid = (int) ($ctx['marque_id'] ?? 0);
        if ($mid <= 0 && $firma !== null) $mid = (int) ($firma['marque_id'] ?? 0);
        $marque = $mid > 0 ? wsm_ai_marque($pdo, $mid) : null;
    }
    if ($marque !== null) {
        $hab['nom'] = trim((string) $marque['nom']) !== '' ? (string) $marque['nom'] : 'Trooper';
        $c = wsm_ai_charte($pdo, (int) $marque['id'])['couleurs'][0]['hex'] ?? '';
        if (is_string($c) && preg_match('/^#[0-9A-Fa-f]{6}$/', $c)) $hab['couleur'] = strtoupper($c);
        $hab['texte_bouton'] = wsm_ai_email_contraste_blanc($hab['couleur']) >= 4.5 ? '#FFFFFF' : '#000000';
        foreach (['logo_principal', 'logo_clair', 'logo_fonce'] as $role) {
            $media = wsm_ai_media_logo($pdo, (int) $marque['id'], $role);
            if ($media && ($hab['logo'] = wsm_ai_email_logo_fichier($media)) !== null) break;
        }
    }

    if ($d['troop']) {
        $illustration = 'obrazy/postes/assistant-direction-h1.svg';
        if ($poste !== null) {
            $humeur = 1;
            if ($firma !== null) {
                try { $humeur = (int) wsm_ai_budget($pdo, $firma, $poste)['humeur']; } catch (Throwable $e) { $humeur = 1; }
            }
            $illustration = wsm_ai_illustration($poste, $humeur);
            $hab['agent'] = trim((string) ($poste['agent']['nom'] ?? ''));
        }
        $hab['troop'] = wsm_ai_email_troop_fichier($illustration);
    }
    return $hab;
}

/** Une ligne de texte échappée, ses adresses http(s) en liens (ponctuation finale hors du lien). */
function wsm_ai_email_ligne(string $ligne, string $couleurLien): string {
    $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $out = ''; $pos = 0;
    if (preg_match_all('#https?://[^\s<>"\']+#i', $ligne, $mm, PREG_OFFSET_CAPTURE)) {
        foreach ($mm[0] as [$url, $off]) {
            // Par caractères, pas par octets : rtrim ôterait l'octet final de « Ż » (C5 BB), qui est aussi celui de « » ».
            $url = (string) preg_replace('/[.,;:!?)»]+$/u', '', $url);
            if (!preg_match('#^https?://[^/\s]#i', $url)) continue;
            $out .= $h(substr($ligne, $pos, $off - $pos))
                  . '<a href="' . $h($url) . '" style="color:' . $couleurLien . ';text-decoration:underline;word-break:break-all;">' . $h($url) . '</a>';
            $pos = $off + strlen($url);
        }
    }
    return $out . $h(substr($ligne, $pos));
}

/**
 * Le HTML d'un e-mail (spec §5.1) : tableaux, styles en ligne, 600 px, ni SVG ni CSS externe ni
 * police web. Toute valeur affichée est échappée. La ligne du corps égale au lien du bouton devient
 * le bouton, le lien répété en clair dessous ; sans telle ligne, le bouton suit le corps. Images :
 * cid:logo et cid:troop, ou data: en aperçu ($apercu, pour la console).
 */
function wsm_ai_email_html(array $hab, string $sujet, string $corps, ?string $bouton, bool $apercu = false): string {
    $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $hex = fn($c, string $defaut) => is_string($c) && preg_match('/^#[0-9A-Fa-f]{6}$/', $c) ? strtoupper($c) : $defaut;
    $couleur = $hex($hab['couleur'] ?? '', WSM_AI_EMAIL_COULEUR);
    $texteBouton = $hex($hab['texte_bouton'] ?? '', '#FFFFFF');
    $couleurLien = wsm_ai_email_contraste_blanc($couleur) >= 4.5 ? $couleur : '#1F2937';
    $nom = (string) ($hab['nom'] ?? 'Trooper');
    $police = 'font-family:Arial,Helvetica,sans-serif;';
    $src = function (?array $img, string $cid) use ($apercu): string {
        if (!$img || !is_file((string) ($img['chemin'] ?? ''))) return '';
        if (!$apercu) return 'cid:' . $cid;
        $data = @file_get_contents((string) $img['chemin']);
        return $data === false ? '' : 'data:' . (string) $img['mime'] . ';base64,' . base64_encode($data);
    };
    $bouton = $bouton !== null && preg_match('#^https?://[^\s<>"\']+$#i', trim($bouton)) ? trim($bouton) : null;
    $boutonHtml = fn(bool $lienDessous) => '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 ' . ($lienDessous ? '8' : '16') . 'px;"><tr>'
        . '<td bgcolor="' . $couleur . '" style="background:' . $couleur . ';border-radius:6px;">'
        . '<a href="' . $h((string) $bouton) . '" style="display:inline-block;padding:12px 24px;' . $police . 'font-size:16px;font-weight:bold;line-height:20px;color:' . $texteBouton . ';text-decoration:none;border-radius:6px;">'
        . $h((string) ($hab['bouton_libelle'] ?? '')) . '</a></td></tr></table>'
        . ($lienDessous ? '<p style="margin:0 0 16px;' . $police . 'font-size:12px;line-height:18px;color:#6B7280;word-break:break-all;">'
            . '<a href="' . $h((string) $bouton) . '" style="color:#6B7280;text-decoration:underline;">' . $h((string) $bouton) . '</a></p>' : '');

    // Le corps : paragraphes séparés par une ligne vide.
    $p = 'margin:0 0 16px;' . $police . 'font-size:15px;line-height:23px;color:#1F2937;';
    $html = ''; $para = []; $boutonPose = false;
    $fermer = function () use (&$html, &$para, $p) {
        if ($para) $html .= '<p style="' . $p . '">' . implode('<br>', $para) . '</p>';
        $para = [];
    };
    foreach (explode("\n", str_replace("\r\n", "\n", $corps)) as $ligne) {
        if (trim($ligne) === '') { $fermer(); continue; }
        if ($bouton !== null && !$boutonPose && trim($ligne) === $bouton) {
            $fermer();
            $html .= $boutonHtml(true);
            $boutonPose = true;
            continue;
        }
        $para[] = wsm_ai_email_ligne($ligne, $couleurLien);
    }
    $fermer();
    if ($bouton !== null && !$boutonPose) $html .= $boutonHtml(false);

    $logo = $src($hab['logo'] ?? null, 'logo');
    if ($logo !== '') {
        [$lw, $lh] = @getimagesize((string) $hab['logo']['chemin']) ?: [200, 48];
        $echelle = min(1, 48 / max(1, $lh), 200 / max(1, $lw));
        $tete = '<img src="' . $h($logo) . '" alt="' . $h($nom) . '" width="' . max(1, (int) round($lw * $echelle)) . '" height="' . max(1, (int) round($lh * $echelle))
              . '" style="display:block;border:0;outline:none;' . $police . 'font-size:18px;font-weight:bold;color:#1F2937;">';
    } else {
        $tete = '<span style="' . $police . 'font-size:22px;font-weight:bold;line-height:28px;color:#1F2937;">' . $h($nom) . '</span>';
    }

    $agent = '';
    $troop = $src($hab['troop'] ?? null, 'troop');
    if ($troop !== '' || trim((string) ($hab['agent'] ?? '')) !== '') {
        $agent = '<tr><td style="padding:0 32px 8px;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>';
        if ($troop !== '') {
            [$tw, $th] = @getimagesize((string) $hab['troop']['chemin']) ?: [240, 210];
            $agent .= '<td valign="middle" style="padding-right:16px;"><img src="' . $h($troop) . '" alt="Troop" width="' . WSM_AI_EMAIL_TROOP
                    . '" height="' . (int) round(WSM_AI_EMAIL_TROOP * $th / max(1, $tw)) . '" style="display:block;border:0;outline:none;border-radius:8px;"></td>';
        }
        if (trim((string) ($hab['agent'] ?? '')) !== '') {
            $agent .= '<td valign="middle" style="' . $police . 'font-size:17px;font-weight:bold;line-height:22px;color:#1F2937;">' . $h(trim((string) $hab['agent'])) . '</td>';
        }
        $agent .= '</tr></table></td></tr>';
    }

    $pied = 'Trooper' . (trim((string) ($hab['pied'] ?? '')) !== '' ? ' · ' . trim((string) $hab['pied']) : '');
    $l = $h(function_exists('wsm_ai_langue') ? wsm_ai_langue() : 'fr');
    $w = WSM_AI_EMAIL_LARGEUR;
    return '<!DOCTYPE html><html lang="' . $l . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $h($sujet) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#F3F4F6;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F3F4F6;"><tr><td align="center" style="padding:24px 12px;">'
        . '<table role="presentation" width="' . $w . '" cellpadding="0" cellspacing="0" border="0" style="width:' . $w . 'px;max-width:100%;background:#FFFFFF;border-radius:8px;">'
        . '<tr><td height="8" bgcolor="' . $couleur . '" style="height:8px;line-height:8px;font-size:0;background:' . $couleur . ';border-radius:8px 8px 0 0;">&nbsp;</td></tr>'
        . '<tr><td style="padding:24px 32px 16px;">' . $tete . '</td></tr>'
        . $agent
        . '<tr><td style="padding:8px 32px 16px;">' . $html . '</td></tr>'
        . '<tr><td style="padding:16px 32px 24px;border-top:1px solid #E5E7EB;' . $police . 'font-size:12px;line-height:18px;color:#6B7280;">' . $h($pied) . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/** La clé d'événement de cet e-mail est-elle déjà en file (doublon attendu, pas une panne) ? Faux sans clé ou si la lecture échoue. */
function wsm_ai_email_cle_passee(PDO $pdo, string $cle): bool {
    if ($cle === '') return false;
    try {
        $st = $pdo->prepare("SELECT 1 FROM wsm_messages WHERE event_key = ?");
        $st->execute(['trooper:' . $cle]);
        return $st->fetchColumn() !== false;
    } catch (Throwable $e) { return false; }
}

/**
 * UN E-MAIL DE TROOPER, en texte et en HTML aux couleurs de la marque. Le texte est celui de
 * wsm_ai_email_textes (T2) ; le HTML l'habille. Mêmes champs de file, même clé, même retour que
 * wsm_ai_mail. Tout échec de la mise en page (ou de sa mise en file) : le texte part seul, par
 * wsm_ai_mail. Ne fait jamais échouer l'appelant.
 */
function wsm_ai_email(PDO $pdo, string $type, string $email, array $vars, array $ctx = [], string $cle = ''): bool {
    try {
        $d = wsm_ai_email_type($type);
        $tx = wsm_ai_email_textes($pdo, $type, $vars);
    } catch (Throwable $e) { return false; }
    $html = ''; $images = [];
    try {
        if (!empty($GLOBALS['wsm_ai_email_casse'])) throw new RuntimeException('mise en page cassée (test)');
        $hab = wsm_ai_email_habillage($pdo, $type, $ctx);
        $bouton = $d['bouton'] !== null ? trim((string) ($vars[$d['bouton']] ?? '')) : '';
        $html = wsm_ai_email_html($hab, $tx['sujet'], $tx['corps'], $bouton !== '' ? $bouton : null);
        foreach (['logo', 'troop'] as $cid) {
            if ($hab[$cid] !== null && str_contains($html, '"cid:' . $cid . '"')) {
                $images[] = ['cid' => $cid, 'chemin' => (string) $hab[$cid]['chemin'], 'mime' => (string) $hab[$cid]['mime']];
            }
        }
    } catch (Throwable $e) {
        error_log('[trooper] e-mail ' . $type . ', mise en page : ' . $e->getMessage());
        $html = ''; $images = [];
    }
    if ($html === '') return wsm_ai_mail($pdo, $email, $tx['sujet'], $tx['corps'], $cle);
    $id = 0;
    try {
        require_once __DIR__ . '/mail.php';
        $id = wsm_mail_queue($pdo, ['email' => $email, 'subject' => $tx['sujet'], 'body' => $tx['corps'],
                                    'template_code' => 'trooper', 'event_key' => $cle !== '' ? 'trooper:' . $cle : '', 'actor' => 'trooper',
                                    'html' => $html, 'images' => $images]);
        // 0 : la clé est déjà passée (wsm_ai_mail refusera aussi), ou la ligne HTML n'a pas pu s'écrire : le texte seul.
        if ($id <= 0) {
            if (!wsm_ai_email_cle_passee($pdo, $cle)) error_log('[trooper] e-mail ' . $type . ' : la version HTML n\'a pas pu être mise en file, le texte part seul');
            return wsm_ai_mail($pdo, $email, $tx['sujet'], $tx['corps'], $cle);
        }
        [$ok] = wsm_mail_send($pdo, $id);
        return (bool) $ok;
    } catch (Throwable $e) {
        // Rien en file : le texte seul. Déjà en file : l'envoi a été tenté, on ne double pas.
        return $id <= 0 ? wsm_ai_mail($pdo, $email, $tx['sujet'], $tx['corps'], $cle) : false;
    }
}
