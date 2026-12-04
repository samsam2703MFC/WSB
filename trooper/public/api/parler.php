<?php
// POST {texte, nouvelle?, photo?} → un flux d'événements (text/event-stream). photo : une image data: (JPEG, PNG, WebP),
// jugée par l'assistant technique (29/11/2026) ; sans texte, la question par défaut est « est-ce bien poussé, bien cuit ? ».
//   question {id} · modele {modele} · texte {t} · reflexion {t} · statut {humeur, texte} · fin {…} · erreur {message}
require __DIR__ . '/_amorce.php';
$in = tr_entree();
$texte = trim((string) ($in['texte'] ?? ''));
$photo = is_string($in['photo'] ?? null) ? $in['photo'] : '';
if ($texte === '' && $photo !== '') $texte = 'Est-ce bien poussé ? Est-ce bien cuit ?';
if ($texte === '') tr_erreur('rien à dire');
set_time_limit(0);
ignore_user_abort(true);      // la réponse finit et s'enregistre même si le téléphone coupe
if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
@ini_set('zlib.output_compression', '0');
while (ob_get_level()) ob_end_clean();
header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-store');
header('X-Accel-Buffering: no');
$envoyer = function (string $type, array $data) {
    if (connection_aborted()) return;
    echo "event: $type\ndata: " . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
    @flush();
};
echo ':' . str_repeat(' ', 2048) . "\n\n"; @flush();
$GLOBALS['TR_SIGNE_DE_VIE'] = function () { if (connection_aborted()) return; echo ": vivant\n\n"; @flush(); };
try {
    $r = tr_parler($texte, $envoyer, !empty($in['nouvelle']), $photo);
    $envoyer('fin', $r);
} catch (TrRefusApi $e) {
    $envoyer('erreur', ['message' => tr_erreur_lisible($e->getMessage()), 'code' => $e->http, 'type' => $e->type]);
} catch (Throwable $e) {
    error_log('trooper parler : ' . $e->getMessage());
    $envoyer('erreur', ['message' => tr_erreur_lisible(tr_sans_secret($e->getMessage()))]);
}
