<?php
// Privé (_wsb/prive : straz.php passe avant, session SMS ou mot de passe du projet) :
// les demandes de devis du site, pour le Back office du projet (« Back office.dc.html »).
//   GET  : les 300 dernières, de la plus récente à la plus ancienne ;
//   POST {"id": 12, "statut": "traitee" | "nouvelle"} : marquer une demande.
declare(strict_types=1);
require dirname(__DIR__, 2) . '/app/lib.php';

$pdo = tfb_pdo();
$qui = mb_substr((string) ($_SERVER['REMOTE_USER'] ?? ''), 0, 120);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // Seulement du JSON : un formulaire d'un autre site ne peut pas l'envoyer sans être bloqué.
    if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0) { tfb_json(['error' => 'json'], 415); exit; }
    $in = json_decode((string) file_get_contents('php://input', false, null, 0, 4000), true);
    $id = (int) ($in['id'] ?? 0);
    $statut = in_array($in['statut'] ?? '', ['nouvelle', 'traitee'], true) ? (string) $in['statut'] : '';
    if ($id <= 0 || $statut === '') { tfb_json(['error' => 'champs'], 422); exit; }
    $pdo->prepare('UPDATE tfb_demandes SET statut = ?, traitee_par = ?, traitee_le = ? WHERE id = ?')
        ->execute([$statut, $statut === 'traitee' ? $qui : null, $statut === 'traitee' ? date('Y-m-d H:i:s') : null, $id]);
    tfb_json(['ok' => true]);
    exit;
}

$rows = $pdo->query('SELECT id, numero, recue_le, statut, societe, contact, email, telephone, tva, pays, adresse, formule,
                            points_de_vente, facturation, paiement, mensuel_ht_cents, recurrent_ht_cents, unique_ht_cents,
                            lignes, message, traitee_par, traitee_le
                     FROM tfb_demandes ORDER BY id DESC LIMIT 300')->fetchAll();
foreach ($rows as &$r) {
    $r['lignes'] = json_decode((string) $r['lignes'], true) ?: [];
    foreach (['id', 'points_de_vente', 'unique_ht_cents'] as $k) $r[$k] = (int) $r[$k];
    foreach (['mensuel_ht_cents', 'recurrent_ht_cents'] as $k) $r[$k] = $r[$k] === null ? null : (int) $r[$k];
}
unset($r);
tfb_json(['demandes' => $rows, 'moi' => $qui]);
