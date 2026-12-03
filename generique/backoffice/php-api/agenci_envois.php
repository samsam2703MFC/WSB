<?php
// ============================================================================
//  agenci_envois.php, l'envoi en morceaux de l'espace client Trooper.
//
//  Le serveur refuse tout envoi de plus de 2 Mo. Le navigateur découpe donc le
//  fichier en morceaux de 1 Mo (envoi.js) ; ils s'accumulent ici, puis
//  wsm_ai_envoi_finir() les assemble et passe par la médiathèque, qui contrôle
//  le contenu comme pour un envoi classique.
//
//  Un envoi vit dans wsm_data_dir()/trooper-envois/<24 hex>/ (hors du dossier
//  public, .htaccess « Require all denied ») : un fichier par morceau (p<index>)
//  et envoi.json (entreprise, membre, nom d'origine, taille annoncée, type,
//  morceaux reçus). Seul le membre qui l'a ouvert, de la même entreprise, le
//  retrouve ; tout autre identifiant répond « envoi introuvable », sans rien
//  dire de plus. Un envoi inachevé est effacé par l'horloge après 24 h.
// ============================================================================
declare(strict_types=1);

const WSM_AI_ENVOI_MORCEAU = 1048576;   // 1 Mo
const WSM_AI_ENVOI_INACTIF = 900;   // secondes sans morceau reçu avant qu'un envoi soit tenu pour abandonné
const WSM_AI_ENVOIS_MAX_MEMBRE = 3;                // envois en cours par membre
const WSM_AI_ENVOIS_MAX_FIRMA = 200 * 1048576;     // somme des tailles annoncées des envois en cours d'une entreprise

/** Le dossier privé des envois en cours, créé au besoin avec un .htaccess qui refuse tout accès web. */
function wsm_ai_envois_dir(): string {
    $d = wsm_data_dir() . '/trooper-envois';
    if (!is_dir($d)) @mkdir($d, 0775, true);
    $h = $d . '/.htaccess';
    if (is_dir($d) && !is_file($h)) @file_put_contents($h, "Require all denied\n");
    return $d;
}

/** Le dossier d'un envoi ; null si l'identifiant n'est pas un des nôtres (jamais de chemin venu du navigateur). */
function wsm_ai_envoi_dossier(string $id): ?string {
    return preg_match('/^[a-f0-9]{24}$/', $id) ? wsm_ai_envois_dir() . '/' . $id : null;
}

/** Le nombre de morceaux d'un fichier de cette taille. */
function wsm_ai_envoi_nb_morceaux(int $taille): int {
    return max(1, intdiv($taille + WSM_AI_ENVOI_MORCEAU - 1, WSM_AI_ENVOI_MORCEAU));
}

/** Les métadonnées d'un envoi, s'il appartient à ce membre de cette entreprise ; null sinon. */
function wsm_ai_envoi_meta(array $firma, array $membre, string $id): ?array {
    $d = wsm_ai_envoi_dossier($id);
    if ($d === null || !is_file("$d/envoi.json")) return null;
    $m = json_decode((string) @file_get_contents("$d/envoi.json"), true);
    if (!is_array($m) || (int) ($m['firma_id'] ?? 0) !== (int) ($firma['id'] ?? -1) || (int) ($m['membre_id'] ?? 0) !== (int) ($membre['id'] ?? -1)) return null;
    return $m;
}

/** Ouvre un envoi : [true, identifiant] ou [false, message]. */
function wsm_ai_envoi_ouvrir(array $firma, array $membre, string $nom, int $taille, string $type): array {
    if (!wsm_ai_peut($membre, 'admin')) return [false, wsm_ai_t('Seuls le propriétaire et les administrateurs gèrent la médiathèque.')];
    if (!isset(WSM_AI_MEDIA_MAX[$type])) return [false, wsm_ai_t('Type de média inconnu.')];
    if ($taille <= 0) return [false, wsm_ai_t('Fichier vide.')];
    if ($taille > WSM_AI_MEDIA_MAX[$type]) return [false, wsm_ai_t('Fichier trop lourd (%d Mo au plus).', intdiv(WSM_AI_MEDIA_MAX[$type], 1048576))];
    // Le disque n'est pas à vendre : un nombre d'envois en cours par membre, un volume par entreprise (sous verrou, le temps de compter et de créer).
    $racine = wsm_ai_envois_dir();
    if (!is_dir($racine) || !is_writable($racine)) return [false, wsm_ai_t('Le dossier des envois n\'est pas disponible.')];
    $verrou = @fopen("$racine/.verrou", 'c');
    if (!$verrou || !flock($verrou, LOCK_EX)) return [false, wsm_ai_t('Le dossier des envois n\'est pas disponible.')];
    try {
        $siens = 0; $volume = 0;
        foreach (scandir($racine) ?: [] as $nomDossier) {
            if (!preg_match('/^[a-f0-9]{24}$/', $nomDossier) || !is_file("$racine/$nomDossier/envoi.json")) continue;
            $x = json_decode((string) @file_get_contents("$racine/$nomDossier/envoi.json"), true);
            if (!is_array($x) || (int) ($x['firma_id'] ?? 0) !== (int) $firma['id']) continue;
            // Un envoi inactif depuis plus de 15 minutes est abandonné (le navigateur n'en reprend aucun) : il ne compte pas et il est effacé.
            if (time() - (int) @filemtime("$racine/$nomDossier") > WSM_AI_ENVOI_INACTIF && !is_link("$racine/$nomDossier")) { wsm_ai_envoi_effacer("$racine/$nomDossier"); continue; }
            $volume += (int) ($x['taille'] ?? 0);
            if ((int) ($x['membre_id'] ?? 0) === (int) $membre['id']) $siens++;
        }
        if ($siens >= WSM_AI_ENVOIS_MAX_MEMBRE) return [false, wsm_ai_t('Trop d\'envois en cours (%d au plus) : terminez-les, ou attendez qu\'ils expirent (24 h).', WSM_AI_ENVOIS_MAX_MEMBRE)];
        if ($volume + $taille > WSM_AI_ENVOIS_MAX_FIRMA) return [false, wsm_ai_t('Les envois en cours de votre entreprise dépassent %d Mo : terminez-les, ou attendez qu\'ils expirent (24 h).', intdiv(WSM_AI_ENVOIS_MAX_FIRMA, 1048576))];
        $id = bin2hex(random_bytes(12));
        $d = wsm_ai_envoi_dossier($id);
        if (!@mkdir($d, 0775)) return [false, wsm_ai_t('Le dossier des envois n\'est pas disponible.')];
        $meta = ['firma_id' => (int) $firma['id'], 'membre_id' => (int) $membre['id'], 'nom' => mb_substr(basename(str_replace('\\', '/', $nom)), 0, 255),
                 'taille' => $taille, 'type' => $type, 'morceaux' => [], 'cree' => time()];
        if (@file_put_contents("$d/envoi.json", json_encode($meta, JSON_UNESCAPED_UNICODE)) === false) {
            @rmdir($d);
            return [false, wsm_ai_t('Le dossier des envois n\'est pas disponible.')];
        }
        return [true, $id];
    } finally {
        flock($verrou, LOCK_UN); fclose($verrou);
    }
}

/** Reçoit un morceau (réécrire le même index est permis : reprise). [ok, message]. */
function wsm_ai_envoi_morceau(array $firma, array $membre, string $id, int $index, string $chemin): array {
    $meta = wsm_ai_envoi_meta($firma, $membre, $id);
    if ($meta === null) return [false, wsm_ai_t('Envoi introuvable : recommencez.')];
    $nb = wsm_ai_envoi_nb_morceaux((int) $meta['taille']);
    if ($index < 0 || $index >= $nb) return [false, wsm_ai_t('Morceau hors de l\'envoi.')];
    if (!is_file($chemin) || !is_readable($chemin)) return [false, wsm_ai_t('Fichier illisible.')];
    $octets = (int) filesize($chemin);
    if ($octets <= 0) return [false, wsm_ai_t('Fichier vide.')];
    if ($octets > WSM_AI_ENVOI_MORCEAU) return [false, wsm_ai_t('Morceau trop lourd (1 Mo au plus).')];
    $attendu = $index < $nb - 1 ? WSM_AI_ENVOI_MORCEAU : (int) $meta['taille'] - ($nb - 1) * WSM_AI_ENVOI_MORCEAU;
    if ($octets !== $attendu) return [false, wsm_ai_t('Ce morceau n\'a pas la taille attendue : recommencez l\'envoi.')];
    $d = (string) wsm_ai_envoi_dossier($id);
    $tmp = "$d/p$index.tmp";
    if (!@copy($chemin, $tmp) || !@rename($tmp, "$d/p$index")) { @unlink($tmp); return [false, wsm_ai_t('L\'écriture du fichier a échoué.')]; }
    // La liste des morceaux reçus, sous verrou : deux morceaux peuvent arriver ensemble.
    $h = @fopen("$d/envoi.json", 'r+');
    if (!$h || !flock($h, LOCK_EX)) return [false, wsm_ai_t('L\'écriture du fichier a échoué.')];
    $m = json_decode((string) stream_get_contents($h), true);
    $m = is_array($m) ? $m : $meta;
    $m['morceaux'] = array_values(array_unique([...(array) ($m['morceaux'] ?? []), $index]));
    sort($m['morceaux']);
    ftruncate($h, 0); rewind($h); fwrite($h, json_encode($m, JSON_UNESCAPED_UNICODE));
    fflush($h); flock($h, LOCK_UN); fclose($h);
    @touch($d);   // l'envoi est vivant : le nettoyage de 24 h repart de là
    return [true, ''];
}

/**
 * Assemble les morceaux, vérifie la taille annoncée, dépose dans la médiathèque
 * (mêmes droits, mêmes contrôles de contenu) et efface l'envoi. $meta : la portée,
 * le magasin, le titre… Même retour que wsm_ai_media_ajouter_chemin : [ok, message, id].
 * $deposer (la console, pour une marque sans propriétaire) : fn(chemin, nom d'origine, meta complète) => même retour ; par défaut la médiathèque du client.
 * Un refus avant l'assemblage garde le dossier (l'envoi peut être repris) ; après l'assemblage, le dossier est effacé quel que soit le verdict du contenu.
 */
function wsm_ai_envoi_finir(PDO $pdo, array $firma, array $membre, string $id, array $meta, ?callable $deposer = null): array {
    $env = wsm_ai_envoi_meta($firma, $membre, $id);
    if ($env === null) return [false, wsm_ai_t('Envoi introuvable : recommencez.'), 0];
    $d = (string) wsm_ai_envoi_dossier($id);
    $nb = wsm_ai_envoi_nb_morceaux((int) $env['taille']);
    for ($i = 0; $i < $nb; $i++) {
        if (!is_file("$d/p$i")) return [false, wsm_ai_t('Il manque des morceaux : reprenez l\'envoi.'), 0];
    }
    $verrou = @fopen("$d/envoi.json", 'r');
    if (!$verrou || !flock($verrou, LOCK_EX | LOCK_NB)) return [false, wsm_ai_t('Cet envoi est déjà en cours de traitement.'), 0];
    // Un autre « finir » a pu terminer entre notre lecture et ce verrou : le dossier a alors disparu (il part AVANT que le verrou soit rendu).
    if (!is_file("$d/envoi.json")) { fclose($verrou); return [false, wsm_ai_t('Envoi introuvable : recommencez.'), 0]; }
    $assemble = "$d/assemble.bin";
    $sortie = @fopen($assemble, 'wb');
    if (!$sortie) { fclose($verrou); return [false, wsm_ai_t('L\'écriture du fichier a échoué.'), 0]; }
    $total = 0;
    for ($i = 0; $i < $nb; $i++) {
        $in = @fopen("$d/p$i", 'rb');
        $c = $in ? stream_copy_to_stream($in, $sortie) : false;
        if ($in) fclose($in);
        if ($c === false) { fclose($sortie); @unlink($assemble); fclose($verrou); return [false, wsm_ai_t('L\'écriture du fichier a échoué.'), 0]; }
        $total += $c;
    }
    fclose($sortie);
    if ($total !== (int) $env['taille']) {
        @unlink($assemble); fclose($verrou);
        return [false, wsm_ai_t('La taille du fichier reçu ne correspond pas à celle annoncée : reprenez l\'envoi.'), 0];
    }
    $meta = ['type' => (string) $env['type']] + $meta;
    $r = $deposer !== null ? $deposer($assemble, (string) $env['nom'], $meta) : wsm_ai_media_ajouter_chemin($pdo, $firma, $membre, $assemble, (string) $env['nom'], $meta);
    @unlink($assemble);
    // Succès ou refus de contenu, l'envoi est fini : un refus est final (relancer sur les mêmes morceaux échouerait pareil) et ne doit pas occuper une place.
    wsm_ai_envoi_effacer($d);   // avant de rendre le verrou : un second « finir » ne retrouve plus rien
    fclose($verrou);
    return $r;
}

/** Efface un dossier d'envoi (fichiers puis dossier). */
function wsm_ai_envoi_effacer(string $d): void {
    foreach (@scandir($d) ?: [] as $f) if ($f !== '.' && $f !== '..' && is_file("$d/$f")) @unlink("$d/$f");
    @rmdir($d);
}

/** Efface les envois inachevés depuis plus de $maxAge secondes ; renvoie le nombre d'envois effacés. */
function wsm_ai_envois_nettoyer(int $maxAge = 86400): int {
    $n = 0;
    foreach (glob(wsm_ai_envois_dir() . '/*', GLOB_ONLYDIR) ?: [] as $d) {
        if (!preg_match('/^[a-f0-9]{24}$/', basename($d)) || is_link($d)) continue;
        if (time() - (int) filemtime($d) < $maxAge) continue;
        wsm_ai_envoi_effacer($d);
        if (!is_dir($d)) $n++;
    }
    return $n;
}
