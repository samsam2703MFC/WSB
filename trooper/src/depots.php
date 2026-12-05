<?php
// ============================================================================
//  Trooper — les dépôts : GitHub (la connexion github du client : ses jetons, ses comptes,
//  ses dépôts connus ; src/connexions.php, lot 4), une copie locale de
//  chaque dépôt (l'archive zip de GitHub, sans images ni node_modules), la
//  recherche dans le code, l'index des classes et la détection des API.
//
//  Copie locale : <donnees>/depots/<compte>__<nom>/ — lire et chercher sans
//  appeler GitHub à chaque question, et sans limite de débit.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_GH = 'https://api.github.com';
const TR_DOSSIERS_IGNORES = ['node_modules', 'vendor', '.git', 'dist', 'build', '.next', 'coverage', '.cache', '__pycache__', '.venv', 'venv', 'Pods', '.gradle', '.expo', '.turbo'];
const TR_EXT_BINAIRES = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'ico', 'bmp', 'tif', 'tiff', 'psd', 'ai', 'sketch', 'fig', 'pdf',
    'woff', 'woff2', 'ttf', 'otf', 'eot', 'zip', 'gz', 'tgz', 'rar', '7z', 'jar', 'war', 'mp3', 'mp4', 'mov', 'avi', 'wav', 'ogg', 'webm',
    'exe', 'dll', 'so', 'dylib', 'bin', 'class', 'pyc', 'o', 'a', 'apk', 'ipa', 'keystore', 'jks', 'p12', 'pfx', 'sqlite', 'db', 'heic', 'mpg'];
const TR_TAILLE_MAX_FICHIER = 600_000;

/** La forme des dépôts connus (lot 2, tâche 7 : le réglage depots.connus ; depuis le lot 4, la config « depots » de la
 *  connexion github) : [{"nom": "compte/depot", "prive": false}], 200 au plus. */
const TR_DEPOTS_FORME = '[{"nom": "compte/depot", "prive": false}]';
const TR_DEPOTS_MAX = 200;

/**
 * Vérifie et normalise les dépôts connus : une liste (tableau PHP) ou son texte JSON. Rend la liste rangée
 * ([['nom' => 'compte/depot', 'prive' => bool], …]) ; [] pour une valeur vide. InvalidArgumentException : une forme
 * fausse, avec la forme attendue (comme la maison du client, src/maison.php).
 */
function tr_depots_valider(mixed $val): array {
    $forme = 'depots.connus : une liste JSON est attendue, ' . TR_DEPOTS_FORME;
    if ($val === null) return [];
    if (is_string($val)) {
        if (trim($val) === '') return [];
        $val = json_decode($val, true);
        if (!is_array($val)) throw new InvalidArgumentException($forme);
    }
    if (!is_array($val) || !array_is_list($val)) throw new InvalidArgumentException($forme);
    if (count($val) > TR_DEPOTS_MAX) throw new InvalidArgumentException(tr_t('%s : %d entrées au plus', 'depots.connus', TR_DEPOTS_MAX));
    $out = []; $vus = [];
    foreach ($val as $i => $e) {
        $refus = static fn(string $quoi): InvalidArgumentException => new InvalidArgumentException('depots.connus, entrée ' . ($i + 1) . " : $quoi ; forme attendue : " . TR_DEPOTS_FORME);
        if (!is_array($e)) throw $refus('un objet est attendu');
        $nom = trim((string) (is_scalar($e['nom'] ?? null) ? $e['nom'] : ''));
        if (!preg_match('~^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})/[A-Za-z0-9._-]{1,100}$~', $nom) || str_contains($nom, '..')) throw $refus('nom : compte/depot');
        $p = $e['prive'] ?? null;
        if (!in_array($p, [true, false, 0, 1], true)) throw $refus('prive : true ou false');
        if (isset($vus[strtolower($nom)])) throw $refus("dépôt « $nom » en double");
        $vus[strtolower($nom)] = true;
        $out[] = ['nom' => $nom, 'prive' => (bool) $p];
    }
    return $out;
}

/** La connexion github du client courant (null : absente ou retirée). */
function tr_github(): ?array { return tr_connexion('github'); }

/** Les dépôts de l'entreprise que Troop connaît sans jeton (28/11/2026, Sam : « relie aussi les autres repos à Troop ») :
 *  ceux de la connexion github du client (sa config « depots »). Les publics se lisent sans jeton (API GitHub
 *  anonyme) ; les privés attendent un jeton (l'écran Connexions, ou la roue de Troop). */
function tr_depots_connus_regles(): array { return tr_github()['depots'] ?? []; }

/** Les comptes GitHub du client : ceux de sa connexion github (config « comptes »), puis ceux de ses dépôts connus
 *  (pour l'aide de la page : un jeton par compte). */
function tr_depots_comptes(): array {
    $l = [...(tr_github()['comptes'] ?? []), ...array_map(static fn($d) => explode('/', $d['nom'], 2)[0], tr_depots_connus_regles())];
    $out = [];
    foreach ($l as $c) if (!in_array(strtolower($c), array_map('strtolower', $out), true)) $out[] = $c;
    return $out;
}

/** L'adresse de l'API GitHub du client : celle de sa connexion github, sinon https://api.github.com. */
function tr_gh_base(): string { return (string) (tr_github()['url'] ?? TR_GH); }

/** Les dépôts connus que les jetons n'ont pas déjà listés : publics lus sans jeton, privés notés « jeton manquant ». */
function tr_depots_connus(array $vus): int {
    $n = 0;
    foreach (tr_depots_connus_regles() as ['nom' => $nom, 'prive' => $prive]) {
        $prive = $prive ? 1 : 0;
        if (isset($vus[$nom]) || tr_val('SELECT id FROM ai_tro_depots WHERE client_id = ? AND LOWER(nom_complet) = LOWER(?) AND jeton >= 0', [tr_client(), $nom])) continue;
        [$compte, $court] = explode('/', $nom, 2);
        $l = ['compte' => $compte, 'nom' => $court, 'prive' => $prive, 'jeton' => -1, 'maj' => tr_maintenant()];
        if (!$prive) {
            try {
                [$code, $d] = tr_gh('GET', '/repos/' . $nom, null, -1);
                if ($code === 200 && is_array($d)) $l += ['description' => (string) ($d['description'] ?? ''), 'langage' => (string) ($d['language'] ?? ''),
                    'branche' => (string) ($d['default_branch'] ?? 'main'), 'pousse' => !empty($d['pushed_at']) ? date('Y-m-d H:i:s', strtotime((string) $d['pushed_at'])) : null];
            } catch (Throwable $e) { /* hors ligne : on garde le nom */ }
        } else $l['description'] = 'Dépôt privé : un jeton GitHub est nécessaire pour le lire (Réglages de Troop → Dépôts et API).';
        $id = tr_val('SELECT id FROM ai_tro_depots WHERE client_id = ? AND LOWER(nom_complet) = LOWER(?)', [tr_client(), $nom]);
        if ($id) tr_maj('ai_tro_depots', (int) $id, $l); else tr_inserer('ai_tro_depots', $l + ['nom_complet' => $nom, 'branche' => $l['branche'] ?? 'main']);
        $n++;
    }
    return $n;
}

/** Les jetons GitHub du client (un par compte), ceux de sa connexion github seulement (son secret, séparés par des
 *  virgules) : l'environnement du serveur n'en donne pas (lot 2, tâche 7 : un jeton de l'environnement serait celui de
 *  tous les clients). */
function tr_jetons_github(): array {
    return array_values(array_filter(array_map('trim', explode(',', (string) (tr_github()['jeton'] ?? ''))), fn($x) => $x !== ''));
}

function tr_gh(string $methode, string $chemin, ?array $corps = null, int $jeton = 0, bool $brut = false): array {
    $jetons = tr_jetons_github();
    $url = str_starts_with($chemin, 'http') ? $chemin : tr_gh_base() . $chemin;
    $h = ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28', 'User-Agent: trooper'];
    if (isset($jetons[$jeton])) $h[] = 'Authorization: Bearer ' . $jetons[$jeton];
    if ($corps !== null) $h[] = 'Content-Type: application/json';
    $ch = curl_init($url);
    curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h,
        CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5]);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $r = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($r === false) throw new RuntimeException('GitHub injoignable : ' . $err);
    return [$code, $brut ? $r : json_decode((string) $r, true)];
}

/** Relit la liste des dépôts de chaque jeton. Rend le nombre de dépôts vus. */
function tr_depots_rafraichir(): int {
    $vus = [];
    foreach (tr_jetons_github() as $i => $_) {
        for ($page = 1; $page <= 10; $page++) {
            [$code, $l] = tr_gh('GET', "/user/repos?per_page=100&page=$page&affiliation=owner,collaborator,organization_member&sort=pushed", null, $i);
            if ($code !== 200 || !is_array($l)) { error_log("trooper : GitHub, jeton " . ($i + 1) . " refusé (HTTP $code)"); tr_reglage_ecrire('github.erreur', "jeton " . ($i + 1) . " : HTTP $code le " . tr_maintenant()); break; }
            foreach ($l as $d) {
                $nom = (string) $d['full_name'];
                if (isset($vus[$nom])) continue;
                $vus[$nom] = true;
                $ligne = ['compte' => (string) $d['owner']['login'], 'nom' => (string) $d['name'], 'description' => (string) ($d['description'] ?? ''),
                    'langage' => (string) ($d['language'] ?? ''), 'prive' => !empty($d['private']) ? 1 : 0, 'branche' => (string) ($d['default_branch'] ?? 'main'),
                    'pousse' => $d['pushed_at'] ? date('Y-m-d H:i:s', strtotime((string) $d['pushed_at'])) : null, 'jeton' => $i, 'maj' => tr_maintenant()];
                $id = tr_val('SELECT id FROM ai_tro_depots WHERE client_id = ? AND nom_complet = ?', [tr_client(), $nom]);
                if ($id) tr_maj('ai_tro_depots', (int) $id, $ligne); else tr_inserer('ai_tro_depots', $ligne + ['nom_complet' => $nom]);
            }
            if (count($l) < 100) break;
        }
    }
    return count($vus) + tr_depots_connus($vus);
}

function tr_depot(string $nom): array {
    $nom = trim($nom);
    $c = tr_client();
    $d = tr_un('SELECT * FROM ai_tro_depots WHERE client_id = ? AND nom_complet = ?', [$c, $nom])
      ?? tr_un('SELECT * FROM ai_tro_depots WHERE client_id = ? AND LOWER(nom) = LOWER(?) ORDER BY pousse DESC', [$c, $nom])
      ?? tr_un('SELECT * FROM ai_tro_depots WHERE client_id = ? AND LOWER(nom_complet) = LOWER(?)', [$c, $nom]);
    if (!$d) throw new InvalidArgumentException("dépôt inconnu : $nom (lister_depots donne les noms)");
    return $d;
}

function tr_depot_dossier(array $d): string { return tr_donnees('depots') . '/' . str_replace('/', '__', (string) $d['nom_complet']); }

/** Télécharge l'archive du dépôt et remplace la copie locale. */
function tr_instantane(array $d): array {
    if ((int) $d['prive'] && !isset(tr_jetons_github()[(int) $d['jeton']])) throw new RuntimeException('dépôt privé : il faut un jeton GitHub (Réglages de Troop → Dépôts et API)');
    $zip = tempnam(sys_get_temp_dir(), 'trz');
    $fh = fopen($zip, 'wb');
    $jetons = tr_jetons_github();
    $ch = curl_init(tr_gh_base() . '/repos/' . $d['nom_complet'] . '/zipball/' . rawurlencode((string) $d['branche']));
    $h = ['User-Agent: trooper', 'Accept: application/vnd.github+json'];
    if (isset($jetons[(int) $d['jeton']])) $h[] = 'Authorization: Bearer ' . $jetons[(int) $d['jeton']];
    curl_setopt_array($ch, tr_curl_vivant() + [CURLOPT_FILE => $fh, CURLOPT_HTTPHEADER => $h, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 900, CURLOPT_CONNECTTIMEOUT => 20]);
    $ok = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch); fclose($fh);
    if (!$ok || $code !== 200) { @unlink($zip); throw new RuntimeException("archive de {$d['nom_complet']} : HTTP $code"); }
    $r = tr_instantane_depuis_zip($d, $zip);
    @unlink($zip);
    return $r;
}

function tr_instantane_depuis_zip(array $d, string $zip): array {
    $za = new ZipArchive();
    if ($za->open($zip) !== true) throw new RuntimeException('archive illisible');
    $cible = tr_depot_dossier($d);
    $tmp = $cible . '.nouveau';
    tr_rm($tmp);
    @mkdir($tmp, 0770, true);
    $n = 0; $octets = 0; $sha = '';
    for ($i = 0; $i < $za->numFiles; $i++) {
        $st = $za->statIndex($i);
        $nom = (string) $st['name'];
        $p = strpos($nom, '/');
        if ($p === false) continue;
        if ($sha === '' && preg_match('/-([0-9a-f]{7,40})\/$/', substr($nom, 0, $p + 1), $m)) $sha = $m[1];
        $rel = substr($nom, $p + 1);
        if ($rel === '' || str_ends_with($rel, '/')) continue;
        if (str_contains($rel, '..') || str_starts_with($rel, '/')) continue;
        $morceaux = explode('/', $rel);
        if (array_intersect($morceaux, TR_DOSSIERS_IGNORES)) continue;
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        if (in_array($ext, TR_EXT_BINAIRES, true) || (int) $st['size'] > TR_TAILLE_MAX_FICHIER) continue;
        $contenu = $za->getFromIndex($i);
        if ($contenu === false || str_contains(substr($contenu, 0, 4000), "\0")) continue;
        $f = $tmp . '/' . $rel;
        @mkdir(dirname($f), 0770, true);
        file_put_contents($f, $contenu);
        $n++; $octets += strlen($contenu);
    }
    $za->close();
    tr_rm($cible . '.ancien');
    if (is_dir($cible)) rename($cible, $cible . '.ancien');
    rename($tmp, $cible);
    tr_rm($cible . '.ancien');
    tr_maj('ai_tro_depots', (int) $d['id'], ['instantane' => tr_maintenant(), 'instantane_sha' => $sha, 'fichiers' => $n, 'octets' => $octets]);
    tr_classes_indexer(tr_un('SELECT * FROM ai_tro_depots WHERE id = ? AND client_id = ?', [(int) $d['id'], tr_client()]));
    tr_api_detecter(tr_un('SELECT * FROM ai_tro_depots WHERE id = ? AND client_id = ?', [(int) $d['id'], tr_client()]));
    return ['fichiers' => $n, 'octets' => $octets, 'sha' => $sha];
}

function tr_rm(string $d): void {
    if (!file_exists($d) && !is_link($d)) return;
    if (is_file($d) || is_link($d)) { @unlink($d); return; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($d);
}

/** Les fichiers de la copie locale, chemins relatifs. */
function tr_fichiers(array $d): array {
    $base = tr_depot_dossier($d);
    if (!is_dir($base)) return [];
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->isFile()) $out[] = substr($f->getPathname(), strlen($base) + 1);
    sort($out);
    return $out;
}

/** Un chemin relatif sûr à l'intérieur du dépôt, ou une erreur. */
function tr_chemin_sur(string $c): string {
    $c = trim(str_replace('\\', '/', $c), '/ ');
    if ($c === '' || str_contains($c, '..') || str_contains($c, "\0")) throw new InvalidArgumentException('chemin invalide');
    return $c;
}

function tr_lire_fichier(array $d, string $chemin, int $de = 1, int $a = 0): string {
    $chemin = tr_chemin_sur($chemin);
    $f = tr_depot_dossier($d) . '/' . $chemin;
    if (is_file($f)) $txt = (string) file_get_contents($f);
    else {
        // Pas de copie locale (ou fichier ignoré) : GitHub directement.
        [$code, $j] = tr_gh('GET', '/repos/' . $d['nom_complet'] . '/contents/' . implode('/', array_map('rawurlencode', explode('/', $chemin))) . '?ref=' . rawurlencode((string) $d['branche']), null, (int) $d['jeton']);
        if ($code !== 200 || !isset($j['content'])) throw new InvalidArgumentException("fichier introuvable : {$d['nom_complet']}/$chemin");
        $txt = (string) base64_decode((string) $j['content']);
    }
    $lignes = explode("\n", $txt);
    $total = count($lignes);
    $de = max(1, $de); $a = $a > 0 ? min($a, $total) : min($total, $de + 399);
    $out = [];
    for ($i = $de; $i <= $a; $i++) $out[] = $i . "\t" . $lignes[$i - 1];
    $tete = "{$d['nom_complet']}/$chemin — lignes $de à $a sur $total\n";
    return $tete . tr_couper(implode("\n", $out), 60000);
}

/** Cherche une expression dans le code. $motif : expression régulière, ou texte simple si elle est invalide. */
function tr_chercher_code(string $motif, array $depots = [], string $filtre = '', int $max = 60): array {
    $re = '~' . str_replace('~', '\~', $motif) . '~iu';
    if (@preg_match($re, '') === false) $re = '~' . preg_quote($motif, '~') . '~iu';
    $liste = $depots ? array_map('tr_depot', $depots) : tr_tous('SELECT * FROM ai_tro_depots WHERE client_id = ? AND actif = 1 AND instantane IS NOT NULL ORDER BY pousse DESC', [tr_client()]);
    $out = []; $vus = 0;
    foreach ($liste as $d) {
        $base = tr_depot_dossier($d);
        foreach (tr_fichiers($d) as $rel) {
            if ($filtre !== '' && !fnmatch($filtre, $rel) && !fnmatch($filtre, basename($rel))) continue;
            $txt = @file_get_contents("$base/$rel");
            if ($txt === false || !preg_match($re, $txt)) continue;
            $vus++;
            foreach (explode("\n", $txt) as $i => $l) {
                if (preg_match($re, $l)) {
                    $out[] = $d['nom_complet'] . '/' . $rel . ':' . ($i + 1) . ': ' . mb_substr(trim($l), 0, 220);
                    if (count($out) >= $max) return $out;
                }
            }
        }
    }
    return $out;
}

// ---------------------------------------------------------------------------
//  Index des classes : ce qui porte un nom dans le code, sans IA.
// ---------------------------------------------------------------------------
const TR_MOTIFS_CLASSES = [
    'php' => [['class', '/^\s*(?:final\s+|abstract\s+|readonly\s+)*(class|interface|trait|enum)\s+([A-Za-z_][A-Za-z0-9_]*)/'], ['fonction', '/^function\s+&?([A-Za-z_][A-Za-z0-9_]*)\s*\(/']],
    'js' => [['class', '/^\s*(?:export\s+(?:default\s+)?)?class\s+([A-Za-z_$][\w$]*)/'], ['fonction', '/^(?:export\s+(?:default\s+)?)?(?:async\s+)?function\s*\*?\s*([A-Za-z_$][\w$]*)\s*\(/'],
             ['composant', '/^export\s+(?:default\s+)?const\s+([A-Z][\w$]*)\s*[:=]/']],
    'py' => [['class', '/^class\s+([A-Za-z_]\w*)/'], ['fonction', '/^(?:async\s+)?def\s+([A-Za-z_]\w*)\s*\(/']],
    'sql' => [['table', '/create\s+table\s+(?:if\s+not\s+exists\s+)?[`"]?([A-Za-z_][\w]*)/i']],
    'go' => [['class', '/^type\s+([A-Z]\w*)\s+(?:struct|interface)/'], ['fonction', '/^func\s+(?:\([^)]*\)\s*)?([A-Z]\w*)\s*\(/']],
    'java' => [['class', '/^\s*(?:public\s+|private\s+|protected\s+)?(?:abstract\s+|final\s+|data\s+|sealed\s+)*(class|interface|enum|object)\s+([A-Za-z_]\w*)/']],
    'dart' => [['class', '/^\s*(?:abstract\s+)?class\s+([A-Za-z_]\w*)/']],
    'swift' => [['class', '/^\s*(?:public\s+|final\s+|open\s+)*(class|struct|protocol|enum)\s+([A-Za-z_]\w*)/']],
];
const TR_EXT_LANGAGE = ['php' => 'php', 'js' => 'js', 'jsx' => 'js', 'mjs' => 'js', 'ts' => 'js', 'tsx' => 'js', 'py' => 'py', 'sql' => 'sql',
    'go' => 'go', 'java' => 'java', 'kt' => 'java', 'dart' => 'dart', 'swift' => 'swift'];

function tr_classes_indexer(array $d): int {
    $base = tr_depot_dossier($d);
    $c = tr_client();
    tr_q('DELETE FROM ai_tro_classes WHERE client_id = ? AND depot = ?', [$c, $d['nom_complet']]);
    $pdo = tr_pdo(); $pdo->beginTransaction();
    $ins = $pdo->prepare('INSERT INTO ai_tro_classes (client_id, depot, fichier, ligne, nom, genre, langage, signature) VALUES (?,?,?,?,?,?,?,?)');
    $n = 0;
    foreach (tr_fichiers($d) as $rel) {
        $lang = TR_EXT_LANGAGE[strtolower(pathinfo($rel, PATHINFO_EXTENSION))] ?? null;
        if (!$lang || preg_match('~(^|/)(tests?|__tests__|spec|fixtures|migrations)/~i', $rel) && $lang !== 'sql') continue;
        $lignes = @file("$base/$rel", FILE_IGNORE_NEW_LINES);
        if (!$lignes) continue;
        foreach ($lignes as $i => $l) {
            if (strlen($l) > 400) continue;
            foreach (TR_MOTIFS_CLASSES[$lang] as [$genre, $re]) {
                if (!preg_match($re, $l, $m)) continue;
                $nom = end($m);
                if ($genre === 'class' && count($m) > 2) $genre = strtolower($m[1]) === 'class' ? 'class' : strtolower($m[1]);
                $ins->execute([$c, $d['nom_complet'], mb_substr($rel, 0, 500), $i + 1, mb_substr($nom, 0, 190), $genre, $lang, mb_substr(trim($l), 0, 500)]);
                if (++$n >= 20000) break 3;
                break;
            }
        }
    }
    $pdo->commit();
    return $n;
}

// ---------------------------------------------------------------------------
//  Détection des API : les hôtes appelés dans le code, et les noms des clés.
// ---------------------------------------------------------------------------
const TR_API_CONNUES = [
    'api.anthropic.com' => 'Anthropic (Claude)', 'api.stripe.com' => 'Stripe', 'api.openai.com' => 'OpenAI',
    'graph.facebook.com' => 'Meta Graph (Facebook, Instagram)', 'graph.instagram.com' => 'Meta Graph (Facebook, Instagram)',
    'api-shipx-pl.easypack24.net' => 'InPost ShipX', 'sandbox-api-shipx-pl.easypack24.net' => 'InPost ShipX', 'api.inpost.pl' => 'InPost',
    'api.allegro.pl' => 'Allegro', 'allegro.pl' => 'Allegro', 'api.smsapi.pl' => 'SMSAPI', 'api.smsapi.com' => 'SMSAPI',
    'ksef.mf.gov.pl' => 'KSeF', 'ksef-test.mf.gov.pl' => 'KSeF', 'api.github.com' => 'GitHub', 'api.dpd.com.pl' => 'DPD',
    'fakturownia.pl' => 'Fakturownia', 'secure.tpay.com' => 'tpay', 'api.tpay.com' => 'tpay', 'secure.przelewy24.pl' => 'Przelewy24',
    'www.googleapis.com' => 'Google API', 'oauth2.googleapis.com' => 'Google API', 'analyticsdata.googleapis.com' => 'Google Analytics',
    'maps.googleapis.com' => 'Google Maps', 'api.sendgrid.com' => 'SendGrid', 'api.mailgun.net' => 'Mailgun', 'api.brevo.com' => 'Brevo',
    'api.twilio.com' => 'Twilio', 'hooks.slack.com' => 'Slack', 'api.telegram.org' => 'Telegram', 'api.vercel.com' => 'Vercel',
    'api.supabase.co' => 'Supabase', 'firestore.googleapis.com' => 'Firebase', 'fcm.googleapis.com' => 'Firebase Cloud Messaging',
    'exp.host' => 'Expo Push', 'api.cloudinary.com' => 'Cloudinary', 'api.elevenlabs.io' => 'ElevenLabs', 'tfbuddy.com' => 'TF Buddy',
];
const TR_HOTES_IGNORES = '/(^|\.)(w3\.org|schema\.org|example\.(com|org|pl)|localhost|github\.com|githubusercontent\.com|googletagmanager\.com|fonts\.googleapis\.com|fonts\.gstatic\.com|gstatic\.com|cdnjs\.cloudflare\.com|cdn\.jsdelivr\.net|unpkg\.com|npmjs\.(com|org)|mozilla\.org|wikipedia\.org|apache\.org|php\.net|sslip\.io|youtube\.com|instagram\.com|facebook\.com|google\.com|creativecommons\.org|opensource\.org|readthedocs\.io|stackoverflow\.com|shields\.io|reactjs\.org|react\.dev|nextjs\.org|vercel\.app|tailwindcss\.com|ogp\.me|xmlns\.com|purl\.org)$/i';

function tr_api_detecter(array $d): int {
    $base = tr_depot_dossier($d);
    $hotes = []; $cles = [];
    foreach (tr_fichiers($d) as $rel) {
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        if (in_array($ext, ['md', 'txt', 'lock', 'svg', 'css', 'map', 'csv'], true) || str_ends_with($rel, 'package-lock.json')) continue;
        $txt = @file_get_contents("$base/$rel");
        if ($txt === false) continue;
        if (preg_match_all('~https?://([a-z0-9][a-z0-9.-]+\.[a-z]{2,})(?::\d+)?(/[A-Za-z0-9_\-./]*)?~i', $txt, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $h = strtolower($x[1]);
                if (preg_match(TR_HOTES_IGNORES, $h)) continue;
                $estApi = isset(TR_API_CONNUES[$h]) || preg_match('/^(api|graph|rest|sandbox-api|gateway)[.-]|\.api\.|api\./', $h);
                if (!$estApi) continue;
                $hotes[$h][$rel] = true;
            }
        }
        if (preg_match_all('/\b([A-Z][A-Z0-9_]{2,}_(?:API_KEY|KEY|TOKEN|SECRET|PASSWORD|PASS|CLIENT_SECRET))\b/', $txt, $m)) {
            foreach ($m[1] as $k) $cles[$k][$rel] = true;
        }
    }
    $n = 0;
    foreach ($hotes as $h => $fichiers) {
        $nom = TR_API_CONNUES[$h] ?? $h;
        $ou = array_slice(array_keys($fichiers), 0, 8);
        $r = tr_un('SELECT * FROM ai_tro_api WHERE client_id = ? AND nom = ?', [tr_client(), $nom]);
        $deps = $r ? array_filter(array_map('trim', explode("\n", (string) $r['depots']))) : [];
        foreach ($ou as $f) { $l = $d['nom_complet'] . '/' . $f; if (!in_array($l, $deps, true)) $deps[] = $l; }
        $deps = array_slice($deps, 0, 40);
        $hs = $r ? array_filter(array_map('trim', explode(',', (string) $r['hotes']))) : [];
        if (!in_array($h, $hs, true)) $hs[] = $h;
        $l = ['hotes' => implode(', ', $hs), 'depots' => implode("\n", $deps), 'maj' => tr_maintenant()];
        if ($r) tr_maj('ai_tro_api', (int) $r['id'], $l);
        else tr_inserer('ai_tro_api', $l + ['nom' => $nom, 'base_url' => "https://$h", 'source' => 'detecte', 'role' => '', 'cle_ou' => '', 'etat' => '', 'notes' => '']);
        $n++;
    }
    // Les noms des variables de clés : où chercher la clé, jamais la clé.
    if ($cles) {
        $liste = [];
        foreach ($cles as $k => $f) $liste[] = $k . ' (' . implode(', ', array_slice(array_keys($f), 0, 3)) . ')';
        tr_reglage_ecrire('cles.noms.' . $d['nom_complet'], implode("\n", array_slice($liste, 0, 60)));
    }
    return $n;
}

/**
 * Les API vues dans les dépôts (ai_tro_api : détectées par tr_api_detecter, notées par noter_api), en SUGGESTIONS de
 * l'écran Connexions (onglet « Vues dans vos dépôts », lot 4, Task 3) : [{id, nom, depot (compte/dépôt), fichier (le
 * chemin dans le dépôt), le (AAAA-MM-JJ), adresse (sa description si on la connaît, sinon son adresse de base),
 * branchee (une API saisie active sur le même serveur, ou sous le même nom)}], celles à brancher d'abord, puis par nom.
 * Rien n'y est branché ni appelé : « Brancher » ouvre l'assistant « Ajouter une API » avec l'adresse. Jamais de clé.
 */
function tr_api_suggestions(): array {
    $hotes = []; $noms = [];
    foreach (tr_tous("SELECT nom, url, config FROM ai_tro_connexions WHERE client_id = ? AND type = 'manuelle' AND actif = 1", [tr_client()]) as $c) {
        $noms[mb_strtolower((string) $c['nom'])] = true;
        $sw = (string) ((json_decode((string) $c['config'], true) ?: [])['swagger_url'] ?? '');
        foreach ([(string) $c['url'], $sw] as $u) if (($h = strtolower((string) parse_url($u, PHP_URL_HOST))) !== '') $hotes[$h] = true;
    }
    $out = [];
    foreach (tr_tous('SELECT id, nom, hotes, base_url, doc_url, depots, maj FROM ai_tro_api WHERE client_id = ? ORDER BY nom', [tr_client()]) as $a) {
        $premier = trim((string) (preg_split('/\R/', (string) $a['depots'])[0] ?? ''));
        $morceaux = $premier !== '' ? explode('/', $premier, 3) : [];
        $siens = array_filter(array_map(fn($h) => strtolower(trim($h)), explode(',', (string) $a['hotes'])));
        if (($h = strtolower((string) parse_url((string) $a['base_url'], PHP_URL_HOST))) !== '') $siens[] = $h;
        $out[] = ['id' => (int) $a['id'], 'nom' => (string) $a['nom'], 'depot' => count($morceaux) >= 2 ? $morceaux[0] . '/' . $morceaux[1] : '',
            'fichier' => (string) ($morceaux[2] ?? ''), 'le' => substr((string) $a['maj'], 0, 10),
            'adresse' => tr_sans_secret((string) $a['doc_url'] !== '' ? (string) $a['doc_url'] : (string) $a['base_url']),
            'branchee' => isset($noms[mb_strtolower((string) $a['nom'])]) || (bool) array_intersect_key($hotes, array_flip($siens))];
    }
    usort($out, fn($a, $b) => [$a['branchee'], mb_strtolower($a['nom'])] <=> [$b['branchee'], mb_strtolower($b['nom'])]);
    return $out;
}

// ---------------------------------------------------------------------------
//  Pull request (après confirmation du PDG seulement : voir actions)
// ---------------------------------------------------------------------------
/** Un refus de GitHub se dit en mots (TrRefusApi, un refus voulu : le résultat de l'action confirmée le garde tel quel,
 *  tr_message_personne) ; une panne, jamais son texte. Rend l'adresse de la pull request. */
function tr_pull_request(array $d, string $titre, string $description, array $fichiers, string $branche = ''): string {
    $j = (int) $d['jeton'];
    $base = (string) $d['branche'];
    [$c, $ref] = tr_gh('GET', '/repos/' . $d['nom_complet'] . '/git/ref/heads/' . rawurlencode($base), null, $j);
    if ($c !== 200) throw new TrRefusApi("branche $base introuvable (HTTP $c)", $c, 'github');
    $branche = $branche !== '' ? $branche : 'troop/' . substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $titre) ?: 'changement')), '-'), 0, 40) . '-' . date('md-His');
    [$c] = tr_gh('POST', '/repos/' . $d['nom_complet'] . '/git/refs', ['ref' => 'refs/heads/' . $branche, 'sha' => $ref['object']['sha']], $j);
    if ($c !== 201) throw new TrRefusApi("création de la branche refusée (HTTP $c) — le jeton peut-il écrire ?", $c, 'github');
    foreach ($fichiers as $f) {
        $chemin = tr_chemin_sur((string) $f['chemin']);
        $url = '/repos/' . $d['nom_complet'] . '/contents/' . implode('/', array_map('rawurlencode', explode('/', $chemin)));
        [$c0, $ex] = tr_gh('GET', $url . '?ref=' . rawurlencode($branche), null, $j);
        $corps = ['message' => "Troop : $titre", 'content' => base64_encode((string) $f['contenu']), 'branch' => $branche];
        if ($c0 === 200 && isset($ex['sha'])) $corps['sha'] = $ex['sha'];
        [$c] = tr_gh('PUT', $url, $corps, $j);
        if ($c !== 200 && $c !== 201) throw new TrRefusApi("écriture de $chemin refusée (HTTP $c)", $c, 'github');
    }
    [$c, $pr] = tr_gh('POST', '/repos/' . $d['nom_complet'] . '/pulls', ['title' => $titre, 'head' => $branche, 'base' => $base,
        'body' => $description . "\n\n---\n_Proposé par Troop, confirmé par le PDG._"], $j);
    if ($c !== 201) throw new TrRefusApi("pull request refusée (HTTP $c)", $c, 'github');
    return (string) $pr['html_url'];
}
