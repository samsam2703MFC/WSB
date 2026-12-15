<?php
declare(strict_types=1);
// Aucune connexion réseau. Vérifie le message relu depuis la file et le MIME.
putenv('WSM_CONFIG_FILE');
putenv('WSM_DB_ENGINE=sqlite');
putenv('WSM_SQLITE_PATH=:memory:');
putenv('WSM_DESIGN_SYSTEM=szoko');
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/delivery.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/mail.php';
$pdo = wsm_bootstrap();
wsm_config_overlay(['shop_url' => 'https://szoko.shop/shop', 'mail' => ['from' => 'test@example.org']]);
$sent = [];
wsm_mail_transport(function ($m) use (&$sent) { $sent[] = $m; return [true, '']; });
function check_mail(bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException($test);
}
$order = [
    'email' => 'test@example.org', 'code' => 'MS-261209-0002', 'access_token' => 'demo&test',
    'first_name' => 'Szymon', 'total_gross' => 148651,
    'items' => [
        ['name' => 'Czekolada biała w kaletkach Velvet W3 32% 2,5 kg', 'qty' => 2, 'line_gross' => 40144],
        ['name' => 'Callebaut czekolada deserowa 54,5% 811 2,5 kg', 'qty' => 2, 'line_gross' => 35512],
        ['name' => 'Czekolada do fontann fondue mleczna 37,8% Callebaut 2,5 kg', 'qty' => 1, 'line_gross' => 19107],
        ['name' => 'Masło kakaowe Callebaut 3 kg CALLETS tłuszcz kakaowy', 'qty' => 1, 'line_gross' => 53888, 'backorder' => 1],
    ],
];
$pdo->prepare('INSERT INTO wsm_orders (code, access_token) VALUES (?, ?)')->execute([$order['code'], $order['access_token']]);
$order['id'] = (int) $pdo->lastInsertId();
foreach (['zamowienie', 'na_zamowienie', 'anulowane'] as $event) {
    $id = $event === 'anulowane' ? wsm_mail_for_status($pdo, $order, $event) : wsm_mail_auto($pdo, $event, $order);
    check_mail($id > 0 && end($sent), $event);
    $m = end($sent);
    $html = $m['html'];
    $mime = wsm_mail_body($m);
    check_mail(substr_count($html, 'cid:szoko-footer') === 1 && str_contains($html, 'Do zobaczenia przy kolejnej paczce!'), 'footer');
    check_mail(str_contains($mime, 'text/plain') && str_contains($mime, 'text/html') &&
        str_contains($mime, 'Content-ID: <szoko-logo>') && str_contains($mime, 'Content-ID: <szoko-footer>'), 'MIME');
    check_mail(!str_contains(wsm_szoko_preview($html), 'cid:'), 'preview');
    check_mail(str_contains($html, 'Zobacz zamówienie') === ($event !== 'anulowane'), 'CTA');
    check_mail(str_contains($html, 'Razem') === ($event === 'zamowienie'), 'table');
    if ($event === 'zamowienie') {
        check_mail(str_contains($html, '1 486,51 zł') && str_contains($html, '401,44 zł'), 'amounts');
        $url = 'https://szoko.shop/shop/zamowienie/MS-261209-0002?t=demo%26test';
        check_mail(str_contains($html, 'href="' . $url . '"') && str_contains($m['body'], $url), 'URL');
    }
    if ($event === 'na_zamowienie') check_mail(str_contains($html, '1 szt. do wykonania'), 'backorder');
}
$order['first_name'] = '<script>alert(1)</script>';
$order['access_token'] = '';
$order['items'][0]['name'] = 'A & B <img src=x>';
foreach (['pl', 'en', 'uk', 'nl', 'de', 'fr'] as $lang) {
    $tpl = wsm_mail_template_for_event($pdo, 'zamowienie', $lang);
    $html = wsm_szoko_order_html($tpl, wsm_mail_vars($order), $order);
    check_mail(!str_contains($html, '<script>') && str_contains($html, 'A &amp; B &lt;img') && !str_contains($html, 'href='), $lang);
}
foreach (['szoko', 'sandbox', 'mycobot'] as $shop) {
    putenv("WSM_CONFIG_FILE=/srv/webshops/boutiques/$shop/config.php");
    $id = wsm_mail_queue($pdo, ['email' => 'test@example.org', 'subject' => 'Test', 'body' => 'Hello']);
    wsm_mail_send($pdo, $id);
    check_mail((end($sent)['html'] !== '') === ($shop === 'szoko'), $shop);
}
echo "OK Szoko Shop\n";
