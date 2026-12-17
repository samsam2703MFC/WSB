<?php
// Test autonome, sans données de production, sans SMTP et sans réseau.
declare(strict_types=1);
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/invoice_pdf.php';
require_once dirname(__DIR__) . '/ksef.php';
require_once dirname(__DIR__) . '/fiskal.php';
require_once dirname(__DIR__) . '/mail.php';
wsm_config_overlay(['engine' => 'sqlite', 'sqlite_path' => ':memory:']);
$pdo = wsm_bootstrap();
$pass = 0;
function ok(string $label, bool $condition, $why = null): void {
    global $pass;
    if (!$condition) throw new RuntimeException($label . ' ' . json_encode($why));
    ++$pass;
}
wsm_mail_transport(fn($mail) => [true, '']);
wsm_config_overlay(['orders' => ['doc_mail' => '1', 'doc_status' => 'wyslane'],
    'fakturownia' => ['domena' => 'test', 'api_token' => 'test', 'vat' => 'wsb']]);
wsm_config_overlay(['invoice' => [
    'seller_name' => 'ATELIER WRO01 sp. z o.o.', 'seller_nip' => '8971902620',
    'seller_address' => 'ul. Leszczyńskiego 4/29, 50-078 Wrocław', 'place' => 'Wrocław',
    'iban' => 'PL00 0000 0000 0000 0000 0000 0000', 'bank' => 'Bank Testowy',
    'payment_days' => '14', 'number_format' => 'xxx/mm/yy',
]]);
ok('rien ne manque pour facturer', wsm_invoice_blockers() === [], wsm_invoice_blockers());

$pid = 'test-fv-' . bin2hex(random_bytes(3));
$pdo->prepare("INSERT INTO wsm_products (id, category_id, nom, prix, statut, active, shop_visible, slug,
                                         stock, vat_rate, weight_g, length_mm, width_mm, height_mm, sku)
               VALUES (?, (SELECT id FROM wsm_categories LIMIT 1), ?, ?, 'Opublikowany', 1, 1, ?, 40, 0.23, 250, 120, 80, 40, ?)")
     ->execute([$pid, 'Czekolada testowa', 100.00, $pid, strtoupper($pid)]);

$base = [
    'lang' => 'pl', 'delivery_method' => 'inpost_locker', 'inpost_point' => 'WRO01A',
    'items' => [['id' => $pid, 'qty' => 2]],
    'email' => 'firma.test@example.com', 'phone' => '600100200', 'consent_terms' => 1,
    'ship_street' => 'Leszczyńskiego', 'ship_building' => '4', 'ship_postcode' => '50-078',
    'ship_city' => 'Wrocław', 'ship_country' => 'PL',
];
$b2b = $base + [
    'client_type' => 'firma', 'first_name' => 'Jan', 'last_name' => 'Kowalski',
    'company' => 'Cukiernia Testowa sp. z o.o.', 'nip' => '5252248481', 'invoice' => 1,
    'bill_street' => 'Testowa', 'bill_building' => '10', 'bill_postcode' => '00-001',
    'bill_city' => 'Warszawa', 'bill_country' => 'PL',
];
[$order, $errs] = wsm_shop_create_order($pdo, $b2b);
ok('commande professionnelle créée', $order !== null, $errs);
[$old] = wsm_invoice_issue($pdo, $order);
$pdf = wsm_invoice_pdf($old);
ok('PDF local', str_starts_with($pdf, '%PDF-'));
wsm_config_overlay(['fakturownia' => ['vat' => 'fakturownia']]);
$posts = 0;
$response = null;
$pdfOk = false;
wsm_fiskal_transport(function ($method, $path, $query, $body) use (&$posts, &$response, &$pdfOk, $pdf) {
    if ($method === 'POST') {
        ++$posts;
        $payload = $body['invoice'];
        $response = array_replace($payload, ['id' => 135, 'number' => 'FV/135',
            'price_gross' => $payload['paid']]);
        return [0, null]; // réponse perdue après création
    }
    if ($path === '/invoices/135.pdf') return $pdfOk ? [200, $pdf] : [503, 'error'];
    return [200, [$response]];
});
ok('ancienne facture conservée', wsm_invoice_issue($pdo, $order)[0]['id'] === $old['id'] && !$posts);
[$next] = wsm_shop_create_order($pdo, $b2b);
$next['payment_status'] = 'oplacone';
$out = wsm_order_document($pdo, $next);
ok('aucune facture locale après timeout', !$out['doc'] && !wsm_invoice_for_order($pdo, $next['id']), $out);
ok('incident visible', !empty(wsm_invoice_pending_orders($pdo)[0]['vat_error']));
ok('montants TTC et livraison', array_sum(array_map(fn($p) => (int) round($p['total_price_gross'] * 100),
    $response['positions'])) === $next['total_gross'] && $response['status'] === 'paid');
ok('oid unique', $response['oid_unique'] === 'yes' && !empty($response['oid']));
wsm_config_overlay(['fakturownia' => ['vat' => 'wsb']]);
ok('pas de repli local', !wsm_invoice_issue($pdo, $next)[0]);
wsm_config_overlay(['fakturownia' => ['vat' => 'fakturownia']]);
$out = wsm_order_document($pdo, $next);
$doc = $out['doc'];
ok('récupération par oid', $doc && $doc['number'] === 'FV/135' && $doc['vat_id'] === '135', $out);
ok('calcul selon le compte', !array_key_exists('calculating_strategy', $response));
ok('série compatible MySQL', $doc['series'] === 'FKT' && strlen($doc['series']) <= 10);
ok('idempotence', wsm_invoice_issue($pdo, $next)[0]['id'] === $doc['id'] && $posts === 1);
ok('KSeF exclu', count(wsm_ksef_queue($pdo)) === 1 && wsm_ksef_wyslij($pdo, $doc)[1] === 'KSeF obsługuje Fakturownia');
$mailId = (int) $pdo->query("SELECT id FROM wsm_messages WHERE event_key='dok:FV/135'")->fetchColumn();
ok('message automatique', $mailId > 0);
$sent = [];
wsm_mail_transport(function ($mail) use (&$sent) { $sent[] = $mail; return [true, '']; });
ok('pas de message sans PDF', !wsm_mail_send($pdo, $mailId)[0] && !$sent);
$pdfOk = true;
ok('nouvel essai', wsm_mail_send($pdo, $mailId)[0] && $sent[0]['pdf'] === $pdf);
$manual = wsm_mail_queue($pdo, ['order_id' => $old['order_id'], 'email' => $old['buyer_email'],
    'attachment_invoice_id' => $old['id'], 'body' => 'Faktura', 'html' => '<b>Faktura</b>']);
ok('PDF historique', wsm_mail_send($pdo, $manual)[0] && $sent[1]['pdf'] === $pdf);
$headers = wsm_mail_headers($sent[1]);
$mime = wsm_mail_body($sent[1]);
ok('MIME', str_contains($headers['Content-Type'], 'multipart/mixed') && str_contains($mime, 'multipart/alternative')
    && str_contains($mime, 'Content-Disposition: attachment') && str_contains($mime, chunk_split(base64_encode($pdf))));

require_once dirname(__DIR__) . '/settings.php';
wsm_config_overlay(['fakturownia' => ['vat' => 'wsb']]);
$changes = wsm_settings_save($pdo, ['fakturownia__vat' => 'fakturownia'], 'test');
wsm_settings_apply($pdo);
ok('activation en console', in_array('fakturownia.vat', $changes, true) && wsm_vat_enabled());
[$third] = wsm_shop_create_order($pdo, $b2b);
wsm_invoice_proforma($pdo, $third);
$created = null;
wsm_fiskal_transport(function ($method, $path, $query, $body) use (&$created, $third) {
    if ($method === 'POST') {
        $created = array_replace($body['invoice'], ['id' => 136, 'number' => 'FV/136',
            'price_gross' => number_format($third['total_gross'] / 100, 2, ',', '')]);
    }
    return [200, $created];
});
[$new, $err] = wsm_invoice_issue($pdo, $third);
ok('création après une proforma', $new && $new['number'] === 'FV/136' && !$new['paid'], $err);
wsm_fiskal_webhook($pdo, '{"id":136,"status":"paid"}');
ok('webhook seul insuffisant', !wsm_invoice_by_id($pdo, (int) $new['id'])['paid']);
$created['status'] = 'paid';
wsm_fiskal_webhook($pdo, '{"id":136}');
ok('paiement confirmé par le prestataire', (bool) wsm_invoice_by_id($pdo, (int) $new['id'])['paid']);

ok('domyślnie bez działu', !isset($created['department_id']) && isset($created['seller_tax_no']));
ok('pole puste', wsm_settings_view($pdo)['fakturownia.department_id']['show'] === '');
$refus = [];
wsm_settings_save($pdo, ['fakturownia__department_id'=>'-1'], 'test', $refus);
ok('błędny numer działu', isset($refus['fakturownia.department_id']));
[$fourth] = wsm_shop_create_order($pdo, $b2b);
$raw = '<html>Gateway Timeout buyer@example.org token=DO_NOT_LOG</html>';
$meta = ['request_id'=>'req-723', 'type'=>'text/html', 'ms'=>923, 'format'=>'odpowiedź poza JSON',
    'hint'=>wsm_fiskal_hint($raw, null)];
$log = tmpfile();
$oldLog = ini_set('error_log', stream_get_meta_data($log)['uri']);
wsm_fiskal_transport(fn() => [500, null, $meta]);
[$doc, $err] = wsm_invoice_issue($pdo, $fourth);
ok('HTML 500', !$doc && str_contains($err, 'POST') && str_contains($err, 'HTTP 500')
    && str_contains($err, '923 ms') && str_contains($err, 'req-723') && str_contains($err, 'text/html')
    && str_contains($err, 'czas oczekiwania'), $err);
ok('szczegóły widoczne w panelu', wsm_invoice_pending_orders($pdo)[0]['vat_error'] === $err);
$attempt = wsm_vat_request($pdo, $fourth['id']);
$calls = [];
wsm_fiskal_transport(function ($method) use (&$calls) {
    $calls[] = $method;
    return [200, [], ['list'=>false, 'type'=>'application/json']];
});
[$doc, $err] = wsm_invoice_issue($pdo, $fourth);
ok('pusty obiekt nie jest listą', !$doc && $calls === ['GET'] && str_contains($err, 'GET lista'), $err);
wsm_fiskal_transport(fn() => [0, null, ['errno'=>28, 'ms'=>15000]]);
[$doc, $err] = wsm_invoice_issue($pdo, $fourth);
ok('timeout podczas sprawdzenia', !$doc && str_contains($err,'cURL 28') && str_contains($err,'15000 ms'), $err);
wsm_fiskal_transport(fn($method) => $method === 'GET' ? [200, []] :
    [422, ['message'=>['buyer_email'=>['buyer@example.org'], 'DO_NOT_LOG'=>['token']]]]);
[$doc, $err] = wsm_invoice_issue($pdo, $fourth);
ok('walidacja bez wartości', !$doc && str_contains($err, 'buyer_email') && !str_contains($err, 'buyer@')
    && !str_contains($err,'DO_NOT_LOG'), $err);
rewind($log);
$trace = stream_get_contents($log);
ini_set('error_log', $oldLog);
fclose($log);
ok('bez danych nabywcy i sekretów', str_contains($trace,'req-723') && !str_contains($trace,'DO_NOT_LOG')
    && !str_contains($trace,'buyer@') && str_contains($trace,'order_id='.$fourth['id']));
ok('ponowienie zachowuje OID', $attempt !== '' && wsm_vat_request($pdo,$fourth['id']) === $attempt);
wsm_settings_save($pdo, ['fakturownia__department_id'=>'123'], 'test');
wsm_settings_apply($pdo);
$tax = '0000000000';
$posts = 0;
wsm_fiskal_transport(function ($method,$path,$query,$body) use (&$posts,&$tax,$fourth) {
    if ($path === '/departments/123.json') return [200, ['id'=>123,'tax_no'=>$tax]];
    if ($method === 'GET') return [200, []];
    ++$posts;
    $inv = $body['invoice'];
    ok('sprzedawca z działu', $inv['department_id'] === 123
        && !array_intersect(['seller_tax_no','seller_bank_account','seller_name'], array_keys($inv)));
    return [201, ['id'=>137, 'number'=>'FV/137', 'seller_tax_no'=>$tax,
        'price_gross'=>number_format($fourth['total_gross']/100,2,'.','')] + $inv];
});
[$doc,$err] = wsm_invoice_issue($pdo,$fourth);
ok('niezgodny NIP blokuje POST', !$doc && !$posts && str_contains($err,'NIP'), $err);
$tax = wsm_invoice_cfg()['seller_nip'];
[$doc,$err] = wsm_invoice_issue($pdo,$fourth);
ok('zgodny dział', $doc && $doc['vat_id']==='137' && $posts===1, $err);
echo "OK, $pass assertions\n";
