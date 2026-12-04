<?php
// ============================================================================
//  Trooper — les clés chiffrées, hors base.
//
//  Une clé maîtresse (32 octets) vit dans <cles>/maitre.key, un dossier hors web, en 0700 (le fichier en 0600).
//  Les secrets des réglages (clés d'API) et les jetons des sessions de l'ERP sont chiffrés avec elle avant d'aller en
//  base : « tr1: » + base64(nonce . boîte), libsodium (secretbox). Perdre ou changer la clé rend les secrets
//  illisibles (rendus vides, sans exception) : il faut les ressaisir, les sessions se reconnectent.
//  Aucun secret ni aucune clé n'entre dans un message d'erreur.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_PREFIXE_CHIFFRE = 'tr1:';

/** Le chemin du dossier des clés, sans rien créer : le réglage « cles » de la configuration, sinon <donnees>/cles. */
function tr_dossier_cles_chemin(): string {
    $d = (string) (tr_config()['cles'] ?? '');
    return $d !== '' ? $d : (string) (tr_config()['donnees'] ?? (tr_dossier_projet() . '/donnees')) . '/cles';
}

/** Le dossier des clés (tr_dossier_cles_chemin). Créé en 0700. */
function tr_dossier_cles(): string {
    $d = tr_dossier_cles_chemin();
    if (!is_dir($d)) {
        $old = umask(0077);
        @mkdir($d, 0700, true);
        umask($old);
    }
    if (!is_dir($d)) throw new RuntimeException('dossier des clés introuvable');
    return $d;
}

/** Lit la clé maîtresse sans jamais la créer ni lever d'exception : null si absente, illisible ou de mauvaise taille. */
function tr_cle_maitre_lire(): ?string {
    try {
        $f = tr_dossier_cles() . '/maitre.key';
        if (!is_file($f)) return null;
        $k = @file_get_contents($f);
        return is_string($k) && strlen($k) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES ? $k : null;
    } catch (Throwable $e) { return null; }
}

/** La clé maîtresse : 32 octets, créée en 0600 au premier appel (création exclusive : le perdant relit). */
function tr_cle_maitre(): string {
    $k = tr_cle_maitre_lire();
    if ($k !== null) return $k;
    $f = tr_dossier_cles() . '/maitre.key';
    if (!is_file($f)) {
        $old = umask(0077);
        $h = @fopen($f, 'x');
        umask($old);
        if ($h !== false) {
            $ecrit = fwrite($h, random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
            fclose($h);
            if ($ecrit === false) throw new RuntimeException('clé maîtresse non écrite');
            @chmod($f, 0600);
        }
        $k = tr_cle_maitre_lire();
        if ($k !== null) return $k;
    }
    throw new RuntimeException('clé maîtresse illisible');
}

function tr_chiffrer(string $clair): string {
    if ($clair === '') return '';
    $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return TR_PREFIXE_CHIFFRE . base64_encode($n . sodium_crypto_secretbox($clair, $n, tr_cle_maitre()));
}

/** Le clair, ou '' si la valeur est illisible (mauvaise clé, valeur abîmée, ancien format sans préfixe). */
function tr_dechiffrer(string $c): string {
    if (!str_starts_with($c, TR_PREFIXE_CHIFFRE)) return '';   // l'ancien format des sessions : elles se reconnectent
    $b = base64_decode(substr($c, strlen(TR_PREFIXE_CHIFFRE)), true);
    if (!is_string($b) || strlen($b) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return '';
    $cle = tr_cle_maitre_lire();   // une lecture ne crée jamais la clé et ne lève jamais d'exception
    if ($cle === null) return '';
    $r = sodium_crypto_secretbox_open(substr($b, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($b, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $cle);
    return $r === false ? '' : $r;
}

/** Un script de l'exploitant (bin/connexion.php, bin/plateforme.php) ne tourne que sous le propriétaire de cles/ (ou,
 *  s'il n'existe pas encore, du dossier qui le recevra) : lancé en root, il créerait la clé maîtresse à root (0600), que
 *  le site ne pourrait pas lire (tous les secrets vides). '' s'il peut tourner ; sinon le refus, avec la bonne commande. */
function tr_cli_refus_proprietaire(string $script): string {
    $cles = tr_dossier_cles_chemin();
    $ref = is_dir($cles) ? $cles : dirname($cles);
    $proprio = @fileowner($ref);
    $moi = function_exists('posix_geteuid') ? posix_geteuid() : null;
    if ($proprio === false || $moi === null || $moi === $proprio) return '';
    $nom = function_exists('posix_getpwuid') ? (string) ((posix_getpwuid($proprio) ?: [])['name'] ?? $proprio) : (string) $proprio;
    return "refusé : à lancer sous « $nom », le propriétaire de $ref (sous un autre utilisateur, la clé maîtresse serait créée "
        . "à son nom et le site lirait tous les secrets vides) :\n"
        . "  sudo docker exec -it -u www-data trooper-web php /srv/trooper/current/bin/$script …   (le serveur WSB)\n"
        . "  sudo -u $nom php bin/$script …   (ailleurs)\n";
}
