<?php
// ============================================================================
//  e2e_emails.php, les e-mails de Trooper aux couleurs du client.
//  Base SQLite temporaire. Usage : php tests/e2e_emails.php
// ============================================================================

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, $got = null) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; echo "  ✗ $label" . ($got !== null ? "  (got: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ")" : "") . "\n"; }
}

$tmp = sys_get_temp_dir() . '/wsm-emails-' . getmypid();
@mkdir("$tmp/media", 0775, true);
putenv("WSM_SQLITE_PATH=$tmp/base.sqlite");
putenv('WSM_DB_ENGINE=sqlite');
putenv("WSM_MEDIA_DIR=$tmp/media");
putenv("WSM_DATA_DIR=$tmp");
register_shutdown_function(fn() => shell_exec('rm -rf ' . escapeshellarg($tmp)));

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/delivery.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/katalog.php';
require_once dirname(__DIR__) . '/shop.php';
require_once dirname(__DIR__) . '/mail.php';
wsm_config_overlay(['shop_url' => 'https://trooper.test/shop', 'anthropic_api_key' => '']);
$pdo = wsm_bootstrap();

$captured = [];
wsm_mail_transport(function (array $m) use (&$captured) { $captured[] = $m; return [true, '']; });

echo "webshop, end-to-end e-mails aux couleurs du client\n\n";

echo "-- 1. images intégrées (cid) --\n";
ok('colonne images', in_array('images', wsm_table_columns($pdo, 'wsm_messages'), true));

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$tmpPng = "$tmp/logo.png";
file_put_contents($tmpPng, $png);
$big = "$tmp/gros.png";
file_put_contents($big, str_repeat('A', 1048577));

// Texte seul
$id = wsm_mail_queue($pdo, ['email' => 'a@b.test', 'subject' => 'Texte', 'body' => "Bonjour\nSalut"]);
[$o, $e] = wsm_mail_send($pdo, $id);
$m = end($captured);
ok('texte : envoyé', $o === true && $e === '');
ok('texte : images vide', ($m['images'] ?? null) === []);
ok('texte : corps inchangé', wsm_mail_body($m) === "Bonjour\nSalut");
ok('texte : text/plain', str_starts_with(wsm_mail_headers($m)['Content-Type'], 'text/plain'));

// HTML sans image : octets d'avant
$id = wsm_mail_queue($pdo, ['email' => 'a@b.test', 'subject' => 'H', 'body' => 'txt', 'html' => '<p>Hi</p>']);
wsm_mail_send($pdo, $id);
$m = end($captured);
$b = wsm_mail_boundary($m);
$attendu = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode('txt') . "\r\n"
         . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode('<p>Hi</p>') . "\r\n--$b--\r\n";
ok('html sans image : octets identiques', wsm_mail_body($m) === $attendu);
ok('html sans image : pas de related', !str_contains(wsm_mail_body($m), 'multipart/related'));

// HTML + PNG
$id = wsm_mail_queue($pdo, ['email' => 'a@b.test', 'subject' => 'Logo', 'body' => 'txt',
    'html' => '<p><img src="cid:logo"></p>', 'images' => [['cid' => 'logo', 'chemin' => $tmpPng, 'mime' => 'image/png']]]);
[$o, $e] = wsm_mail_send($pdo, $id);
$m = end($captured);
$body = wsm_mail_body($m);
ok('png : envoyé', $o === true && $e === '');
ok('png : images transmises', count($m['images']) === 1 && $m['images'][0]['cid'] === 'logo');
ok('png : multipart/alternative', str_starts_with(wsm_mail_headers($m)['Content-Type'], 'multipart/alternative'));
ok('png : multipart/related', str_contains($body, 'multipart/related'));
ok('png : Content-ID', str_contains($body, 'Content-ID: <logo>'));
ok('png : inline', str_contains($body, 'Content-Disposition: inline'));
ok('png : base64 du fichier', str_contains($body, rtrim(chunk_split(base64_encode($png), 76, "\r\n"))));
ok('png : texte avant HTML', strpos($body, 'text/plain') < strpos($body, 'text/html'));
ok('png : related ferme', str_contains($body, '--' . wsm_mail_boundary($m) . '_r--'));

// Images invalides
$bad = [
    ['cid' => 'absent', 'chemin' => "$tmp/nexiste.png", 'mime' => 'image/png'],
    ['cid' => 'gros', 'chemin' => $big, 'mime' => 'image/png'],
    ['cid' => 'svg', 'chemin' => $tmpPng, 'mime' => 'image/svg+xml'],
    ['cid' => 'Bad Cid', 'chemin' => $tmpPng, 'mime' => 'image/png'],
];
$id = wsm_mail_queue($pdo, ['email' => 'a@b.test', 'subject' => 'Bad', 'body' => 'txt', 'html' => '<p>x</p>', 'images' => $bad]);
[$o, $e] = wsm_mail_send($pdo, $id);
$m = end($captured);
ok('images invalides : envoyé', $o === true && $e === '');
ok('images invalides : ignorées', !str_contains(wsm_mail_body($m), 'multipart/related') && !str_contains(wsm_mail_body($m), 'Content-ID'));

// Fichier supprimé entre la file et l'envoi
$tmp2 = "$tmp/ephemere.png"; file_put_contents($tmp2, $png);
$id = wsm_mail_queue($pdo, ['email' => 'a@b.test', 'subject' => 'Del', 'body' => 'txt', 'html' => '<p>x</p>',
    'images' => [['cid' => 'logo', 'chemin' => $tmp2, 'mime' => 'image/png']]]);
unlink($tmp2);
[$o, $e] = wsm_mail_send($pdo, $id);
ok('fichier supprimé : envoyé sans image', $o === true && !str_contains(wsm_mail_body(end($captured)), 'Content-ID'));

echo "\n$pass réussis, $fail échoués\n";
exit($fail ? 1 : 0);
