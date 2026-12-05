<?php
// GET ?genre=&q= : la mémoire et ses compteurs (idées, décisions…, plus classes, dépôts, API).
// POST {op: ajouter|modifier|archiver, …}
define('TR_PDG_SEUL', 1);   // le siège seulement (29/11/2026 : Troop s'ouvre aux consultants et aux franchisés)
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $in = tr_entree();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $op = (string) ($in['op'] ?? '');
        if ($op === 'ajouter') {
            if (!in_array($in['genre'] ?? '', TR_GENRES_MEMOIRE, true) || trim((string) ($in['titre'] ?? '')) === '') tr_erreur(tr_t('genre et titre obligatoires'));
            tr_inserer('ai_tro_memoire', ['genre' => $in['genre'], 'titre' => mb_substr(trim((string) $in['titre']), 0, 255), 'contenu' => tr_sans_secret((string) ($in['contenu'] ?? '')),
                'tags' => mb_substr((string) ($in['tags'] ?? ''), 0, 255), 'source' => 'manuel', 'personne_id' => (int) tr_moi()['id'], 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
        } elseif ($op === 'modifier') {
            $l = ['maj' => tr_maintenant()];
            foreach (['titre', 'contenu', 'tags'] as $k) if (isset($in[$k])) $l[$k] = tr_sans_secret((string) $in[$k]);
            if (isset($in['genre']) && in_array($in['genre'], TR_GENRES_MEMOIRE, true)) $l['genre'] = $in['genre'];
            tr_maj('ai_tro_memoire', (int) ($in['id'] ?? 0), $l);
        } elseif ($op === 'archiver') tr_maj('ai_tro_memoire', (int) ($in['id'] ?? 0), ['archive' => 1, 'maj' => tr_maintenant()]);
        else tr_erreur(tr_t('opération inconnue'));
    }
    $genre = (string) ($in['genre'] ?? '');
    $q = mb_strtolower(trim((string) ($in['q'] ?? '')));
    $c = tr_client();
    $compteurs = [];
    foreach (tr_tous('SELECT genre, COUNT(*) n FROM ai_tro_memoire WHERE client_id = ? AND archive = 0 GROUP BY genre', [$c]) as $r) $compteurs[$r['genre']] = (int) $r['n'];
    $compteurs['classes'] = (int) tr_val('SELECT COUNT(*) FROM ai_tro_classes WHERE client_id = ?', [$c]);
    $compteurs['depots'] = (int) tr_val('SELECT COUNT(*) FROM ai_tro_depots WHERE client_id = ? AND actif = 1', [$c]);
    $compteurs['api'] = (int) tr_val('SELECT COUNT(*) FROM ai_tro_api WHERE client_id = ?', [$c]);
    $items = [];
    if ($genre === 'classes') {
        $items = tr_tous('SELECT id, depot, fichier, ligne, nom, genre, resume FROM ai_tro_classes WHERE client_id = ?' . ($q !== '' ? ' AND LOWER(nom) LIKE ?' : '') . ' ORDER BY resume IS NULL, nom LIMIT 200', $q !== '' ? [$c, "%$q%"] : [$c]);
    } elseif ($genre !== 'depots' && $genre !== 'api') {
        $w = ['client_id = ?', 'archive = 0']; $p = [$c];
        if ($genre !== '') { $w[] = 'genre = ?'; $p[] = $genre; }
        if ($q !== '') { $w[] = '(LOWER(titre) LIKE ? OR LOWER(contenu) LIKE ? OR LOWER(tags) LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%"); }
        $items = tr_tous('SELECT * FROM ai_tro_memoire WHERE ' . implode(' AND ', $w) . ' ORDER BY maj DESC LIMIT 200', $p);
    }
    tr_json(['compteurs' => $compteurs, 'items' => $items]);
});
