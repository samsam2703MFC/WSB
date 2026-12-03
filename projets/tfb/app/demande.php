<?php
// Public : la demande de devis envoyée par le panier du site (panier.html, « Envoyer ma
// demande de devis ») → tfb_demandes (TFB-AAAA-NNNN). Le navigateur n'envoie que ses choix ;
// le devis est recalculé ici avec assets/tarifs.json. Lue dans le Back office du projet.
declare(strict_types=1);
require __DIR__ . '/lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { tfb_json(['error' => 'POST'], 405); exit; }
if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0) { tfb_json(['error' => 'json'], 415); exit; }
$brut = (string) file_get_contents('php://input', false, null, 0, 40000);
$in = json_decode($brut, true);
if (!is_array($in)) { tfb_json(['error' => 'json'], 400); exit; }

// Le champ piège (invisible pour une personne) : rempli, c'est un robot. Réponse normale, rien d'écrit.
if (trim((string) ($in['site_web'] ?? '')) !== '') { tfb_json(['ok' => true, 'numero' => '']); exit; }

$c = is_array($in['client'] ?? null) ? $in['client'] : [];
$t = fn(string $k, int $max) => mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) ($c[$k] ?? '')) ?? ''), 0, $max);
$societe = $t('societe', 190);
$nom = $t('nom', 120);
$email = strtolower($t('email', 190));
$tel = preg_replace('/[^\d+ ().\/-]/', '', $t('telephone', 40)) ?? '';
$tva = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $t('tva', 30)) ?? '');
$pays = isset(TFB_PAYS[(string) ($c['pays'] ?? '')]) ? (string) $c['pays'] : 'BE';
$adresse = $t('adresse', 255);
$message = mb_substr(trim((string) ($c['message'] ?? '')), 0, 2000);
$paiement = in_array($c['paiement'] ?? '', ['carte', 'sepa'], true) ? (string) $c['paiement'] : '';

$manque = [];
if ($societe === '') $manque[] = 'societe';
if ($nom === '') $manque[] = 'nom';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $manque[] = 'email';
if (($c['accord'] ?? false) !== true) $manque[] = 'accord';
$d = tfb_devis(is_array($in['panier'] ?? null) ? $in['panier'] : [], tfb_tarifs());
if ($d['formule'] === '') $manque[] = 'formule';
if ($manque) { tfb_json(['error' => 'champs', 'champs' => $manque], 422); exit; }

$pdo = tfb_pdo();
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$st = $pdo->prepare('SELECT COUNT(*) FROM tfb_demandes WHERE ip = ? AND recue_le > ?');
$st->execute([$ip, date('Y-m-d H:i:s', time() - 3600)]);
if ((int) $st->fetchColumn() >= 5) { tfb_json(['error' => 'limit'], 429); exit; }
$st = $pdo->prepare('SELECT COUNT(*) FROM tfb_demandes WHERE recue_le > ?');
$st->execute([date('Y-m-d H:i:s', time() - 86400)]);
if ((int) $st->fetchColumn() >= 300) { tfb_json(['error' => 'limit'], 429); exit; }

$pdo->beginTransaction();
try {
    $pdo->prepare('INSERT INTO tfb_demandes (numero, recue_le, statut, societe, contact, email, telephone, tva, pays, adresse,
                       formule, points_de_vente, facturation, paiement, mensuel_ht_cents, recurrent_ht_cents, unique_ht_cents, lignes, message, ip)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute(['', date('Y-m-d H:i:s'), 'nouvelle', $societe, $nom, $email, $tel, $tva, $pays, $adresse,
                   $d['formule'], $d['pdv'], $d['facturation'], $paiement, $d['mensuel'], $d['recurrent'], $d['unique'],
                   json_encode($d['lignes'], JSON_UNESCAPED_UNICODE), $message, $ip]);
    $id = (int) $pdo->lastInsertId();
    $numero = sprintf('TFB-%s-%04d', date('Y'), $id);
    $pdo->prepare('UPDATE tfb_demandes SET numero = ? WHERE id = ?')->execute([$numero, $id]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('tfb demande : ' . $e->getMessage());
    tfb_json(['error' => 'base'], 500);
    exit;
}
tfb_json(['ok' => true, 'numero' => $numero]);
