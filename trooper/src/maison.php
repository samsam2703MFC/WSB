<?php
// ============================================================================
//  Trooper — la maison d'un client, en réglages (lot 2 du socle, tâche 7, 04/12/2026 : « la maison sort du code »).
//
//  Ce qui était écrit dans le code pour le client 1 (ses polices, ses sites, ses modèles de visuels, ses mots et ses
//  sources pour l'écoute, ses dépôts GitHub) devient un réglage du client, en JSON quand c'est une liste :
//    visuel.polices      [{"famille": "…", "fichier": "….otf|ttf", "usage": "…"}]   fichiers dans tr_donnees('polices')
//    visuel.sites        ["hote.example", …]                                         ses photos admises dans un visuel
//    visuel.modeles      [{"nom": "annonce", "description": "…"}]                    <nom>.svg dans tr_donnees('modeles')
//    ecoute.mots_maison  ["un mot", …]                                               reconnus par Scribe après les communs
//    ecoute.sources      [{"connexion": "cockpit", "chemin": "/stores", "champ": "nom", "priorite": 2,
//                          "famille": "magasins", "liste": "…", "parametres": {"cle": "valeur"}}]
//    depots.connus       [{"nom": "compte/depot", "prive": false}]
//  Ils se posent par la page (public/api/reglages.php, le PDG) et, au lot 5, par l'export de la maison du client 1.
//  tr_maison_valider vérifie la forme et la normalise (InvalidArgumentException, message en clair, sinon) ; tr_maison les
//  lit : un réglage absent, vide ou devenu illisible rend [] (illisible : une ligne au journal du serveur).
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les réglages de la maison et la forme attendue de chacun (dite dans le message d'un refus). */
const TR_REGLAGES_MAISON = [
    'visuel.polices' => '[{"famille": "…", "fichier": "….otf ou ….ttf", "usage": "…"}]',
    'visuel.sites' => '["hote.example", …]',
    'visuel.modeles' => '[{"nom": "annonce", "description": "…"}]',
    'ecoute.mots_maison' => '["un mot", …]',
    'ecoute.sources' => '[{"connexion": "cockpit", "chemin": "/…", "champ": "nom", "priorite": 1}]',
    'depots.connus' => '[{"nom": "compte/depot", "prive": false}]',
];
/** Le nombre d'entrées au plus, par réglage. */
const TR_MAISON_MAX = ['visuel.polices' => 20, 'visuel.sites' => 50, 'visuel.modeles' => 30, 'ecoute.mots_maison' => 300, 'ecoute.sources' => 20, 'depots.connus' => 200];

/**
 * Vérifie et normalise un réglage de la maison : $val est une liste (tableau PHP) ou son texte JSON. Rend le JSON à
 * ranger, ou null pour une valeur vide (le réglage s'efface). InvalidArgumentException : clé inconnue ou forme fausse,
 * avec la forme attendue.
 */
function tr_maison_valider(string $cle, $val): ?string {
    if (!isset(TR_REGLAGES_MAISON[$cle])) throw new InvalidArgumentException(tr_t('réglage de la maison inconnu : %s', $cle));
    $forme = "$cle : une liste JSON est attendue, " . TR_REGLAGES_MAISON[$cle];
    if ($val === null) return null;
    if (is_string($val)) {
        if (trim($val) === '') return null;
        $val = json_decode($val, true);
        if (!is_array($val)) throw new InvalidArgumentException($forme);
    }
    if (!is_array($val) || !array_is_list($val)) throw new InvalidArgumentException($forme);
    if ($val === []) return null;
    if (count($val) > TR_MAISON_MAX[$cle]) throw new InvalidArgumentException(tr_t('%s : %d entrées au plus', $cle, TR_MAISON_MAX[$cle]));
    $out = []; $vus = [];
    foreach ($val as $i => $e) {
        $n = $i + 1;
        $refus = static fn(string $quoi): InvalidArgumentException => new InvalidArgumentException("$cle, entrée $n : $quoi ; forme attendue : " . TR_REGLAGES_MAISON[$cle]);
        switch ($cle) {
            case 'visuel.polices':
                if (!is_array($e)) throw $refus('un objet est attendu');
                $famille = trim((string) (is_scalar($e['famille'] ?? null) ? $e['famille'] : ''));
                if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._-]{0,79}$/u', $famille)) throw $refus('famille : 1 à 80 lettres, chiffres, espaces, points ou tirets (ni guillemets, ni virgules)');
                $fichier = trim((string) (is_scalar($e['fichier'] ?? null) ? $e['fichier'] : ''));
                if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,119}\.(otf|ttf)$/i', $fichier)) throw $refus('fichier : le nom d\'un fichier .otf ou .ttf, sans dossier');
                $usage = trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string) (is_scalar($e['usage'] ?? null) ? $e['usage'] : '')));
                if (mb_strlen($usage) > 300) throw $refus('usage : 300 caractères au plus');
                if (isset($vus[mb_strtolower($famille)])) throw $refus("famille « $famille » en double");
                $vus[mb_strtolower($famille)] = true;
                $out[] = ['famille' => $famille, 'fichier' => $fichier] + ($usage !== '' ? ['usage' => $usage] : []);
                break;
            case 'visuel.sites':
                $h = is_string($e) ? strtolower(trim($e)) : '';
                if (strlen($h) > 253 || !preg_match('/^([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $h)) throw $refus('un nom d\'hôte est attendu (hote.example), sans https:// ni chemin');
                if (!isset($vus[$h])) $out[] = $h;
                $vus[$h] = true;
                break;
            case 'visuel.modeles':
                if (!is_array($e)) throw $refus('un objet est attendu');
                $nom = trim((string) (is_scalar($e['nom'] ?? null) ? $e['nom'] : ''));
                if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?$/', $nom)) throw $refus('nom : a-z, 0-9 et tirets (le fichier <nom>.svg)');
                $desc = trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string) (is_scalar($e['description'] ?? null) ? $e['description'] : '')));
                if ($desc === '' || mb_strlen($desc) > 300) throw $refus('description : 1 à 300 caractères');
                if (isset($vus[$nom])) throw $refus("nom « $nom » en double");
                $vus[$nom] = true;
                $out[] = ['nom' => $nom, 'description' => $desc];
                break;
            case 'ecoute.mots_maison':
                $m = is_string($e) ? trim((string) preg_replace('/\s+/u', ' ', $e)) : '';
                if (mb_strlen($m) < 2 || mb_strlen($m) > 50 || preg_match('/[<>\x00-\x1f]/u', $m)) throw $refus('un mot de 2 à 50 caractères est attendu');
                if (!isset($vus[mb_strtolower($m)])) $out[] = $m;
                $vus[mb_strtolower($m)] = true;
                break;
            case 'ecoute.sources':
                if (!is_array($e)) throw $refus('un objet est attendu');
                $cx = (string) (is_scalar($e['connexion'] ?? null) ? $e['connexion'] : '');
                if ($cx !== 'cockpit') throw $refus("connexion « $cx » : seule « cockpit » se relit pour les mots");
                $chemin = trim((string) (is_scalar($e['chemin'] ?? null) ? $e['chemin'] : ''));
                if ($chemin === '' || str_contains($chemin, '?')) throw $refus('chemin : /… sans paramètres (ils vont dans « parametres »)');
                try { $chemin = tr_chemin_cockpit($chemin); } catch (InvalidArgumentException $x) { throw $refus('chemin : ' . $x->getMessage()); }
                $champ = (string) (is_scalar($e['champ'] ?? null) ? $e['champ'] : '');
                if (!preg_match('/^[A-Za-z0-9_]{1,60}$/', $champ)) throw $refus('champ : le nom d\'un champ de la réponse (lettres, chiffres, _)');
                $prio = $e['priorite'] ?? 5;
                if (!is_int($prio) && !(is_string($prio) && ctype_digit($prio))) throw $refus('priorite : un entier de 1 à 9');
                $prio = (int) $prio;
                if ($prio < 1 || $prio > 9) throw $refus('priorite : un entier de 1 à 9');
                $famille = trim((string) (is_scalar($e['famille'] ?? null) ? $e['famille'] : '')) ?: $champ;
                if (mb_strlen($famille) > 40 || preg_match('/[<>\x00-\x1f]/u', $famille)) throw $refus('famille : 40 caractères au plus');
                $liste = (string) (is_scalar($e['liste'] ?? null) ? $e['liste'] : '');
                if (!preg_match('/^[A-Za-z0-9_]{0,60}$/', $liste)) throw $refus('liste : le nom d\'une liste de la réponse (lettres, chiffres, _)');
                $params = $e['parametres'] ?? [];
                if (!is_array($params) || ($params !== [] && array_is_list($params)) || count($params) > 10) throw $refus('parametres : un objet {"cle": "valeur"} (10 au plus)');
                foreach ($params as $k => $v) if (!preg_match('/^[A-Za-z0-9_]{1,40}$/', (string) $k) || !is_scalar($v) || mb_strlen((string) $v) > 100)
                    throw $refus('parametres : des clés (lettres, chiffres, _) et des valeurs de 100 caractères au plus');
                $out[] = ['connexion' => $cx, 'chemin' => $chemin, 'champ' => $champ, 'priorite' => $prio, 'famille' => $famille]
                    + ($liste !== '' ? ['liste' => $liste] : []) + ($params ? ['parametres' => array_map('strval', $params)] : []);
                break;
            case 'depots.connus':
                if (!is_array($e)) throw $refus('un objet est attendu');
                $nom = trim((string) (is_scalar($e['nom'] ?? null) ? $e['nom'] : ''));
                if (!preg_match('~^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})/[A-Za-z0-9._-]{1,100}$~', $nom) || str_contains($nom, '..')) throw $refus('nom : compte/depot');
                $p = $e['prive'] ?? null;
                if (!in_array($p, [true, false, 0, 1], true)) throw $refus('prive : true ou false');
                if (isset($vus[strtolower($nom)])) throw $refus("dépôt « $nom » en double");
                $vus[strtolower($nom)] = true;
                $out[] = ['nom' => $nom, 'prive' => (bool) $p];
                break;
        }
    }
    if ($cle === 'ecoute.sources') usort($out, static fn($a, $b) => $a['priorite'] <=> $b['priorite']);   // stable (PHP 8)
    return json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Un réglage de la maison du client courant, décodé et vérifié : [] s'il est absent, vide ou illisible. */
function tr_maison(string $cle): array {
    $v = (string) tr_reglage($cle, '');
    if ($v === '') return [];
    try { return json_decode((string) tr_maison_valider($cle, $v), true) ?: []; }
    catch (InvalidArgumentException $e) { error_log('trooper maison : réglage illisible, ignoré : ' . tr_sans_secret($e->getMessage())); return []; }
}
