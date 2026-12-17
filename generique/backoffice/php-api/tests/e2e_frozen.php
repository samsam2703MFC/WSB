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
$pdo->exec("INSERT INTO wsm_products (id,category_id,nom,prix,statut,active,shop_visible,slug,stock,vat_rate,weight_g,is_frozen)
    VALUES ('quiche',(SELECT id FROM wsm_categories LIMIT 1),'Quiche',50,'Opublikowany',1,1,'quiche',40,0.08,500,1)");
$pdo->exec("UPDATE wsm_shipping_methods SET active=0");
$pdo->exec("UPDATE wsm_shipping_methods SET active=1,price_net=1000,free_from=20000,max_weight_g=600 WHERE id='inpost_locker'");
$pdo->exec("DELETE FROM wsm_discount_tiers");
$pdo->exec("INSERT INTO wsm_discount_tiers(min_weight_g, percent) VALUES(900,10)");
$cold = [['id'=>'quiche','qty'=>1]];
$mixed = array_merge($b2b['items'], $cold);
[$q,$e] = wsm_shop_quote($pdo,$mixed,'inpost_locker','pl');
ok('no frozen service', str_contains($e['frozen_method'], 'Brak dostawy mrożonej'), $e);
$pdo->exec("INSERT INTO wsm_shipping_methods(id,carrier,kind,active,price_net,vat_rate,free_from,max_weight_g,is_frozen)
    VALUES ('freeze','manual','adres',1,2000,0.08,6000,600,1)");
[$preview] = wsm_shop_quote($pdo,$mixed,'','pl',['explicit_delivery'=>true]);
ok('no shipping charged before selection', $preview['shipping_gross']===0 && $preview['total_gross']===$preview['items_gross']);
$pdo->exec("UPDATE wsm_shipping_methods SET countries='DE' WHERE id='freeze'");
[, $errors] = wsm_shop_quote($pdo,$mixed,'','pl');
ok('country restriction', str_contains($errors['frozen_method'], 'kraju (PL)'));
$pdo->exec("UPDATE wsm_shipping_methods SET countries='PL', min_weight_g=100, max_weight_g=1000000 WHERE id='freeze'");
foreach ([0, 1300000] as $grams) {
    $pdo->prepare("UPDATE wsm_products SET weight_g=? WHERE id='quiche'")->execute([$grams]);
    [, $errors] = wsm_shop_quote($pdo,$cold,'','pl');
    ok("weight out of range $grams", str_contains($errors['delivery_method'], ($grams / 1000).' kg')
        && str_contains($errors['delivery_method'], 'od 0,1 kg do 1000 kg'));
}
$pdo->exec("UPDATE wsm_products SET weight_g=500 WHERE id='quiche'");
$pdo->exec("UPDATE wsm_shipping_methods SET min_weight_g=0, max_weight_g=600 WHERE id='freeze'");
[$q,$e] = wsm_shop_quote($pdo,$b2b['items'],'inpost_locker','pl');
ok('regular only', !$e && array_column($q['methods'],'id') === ['inpost_locker'] && $q['shipping_free'], $e);
[$q,$e] = wsm_shop_quote($pdo,$cold,'freeze','pl');
ok('frozen only', !$e && array_column($q['methods'],'id') === ['freeze'] && $q['shipping_gross'] === 2160, $e);
$body = ['items'=>$mixed, 'frozen_method'=>'freeze'] + $b2b;
foreach (['delivery_method','frozen_method','ship_city','inpost_point'] as $field) {
    $bad = $body;
    unset($bad[$field]);
    [$o,$e] = wsm_shop_create_order($pdo,$bad);
    ok('missing '.$field, !$o && isset($e[$field]), $e);
}
foreach (['delivery_method'=>'freeze','frozen_method'=>'inpost_locker'] as $field=>$value) {
    [$o,$e] = wsm_shop_create_order($pdo,[$field=>$value]+$body);
    ok('wrong '.$field, !$o && isset($e[$field]), $e);
}
[$q,$e] = wsm_shop_quote($pdo,$mixed,'inpost_locker','pl',$body);
ok('separate weight limits, shared discount', !$e && $q['discount_percent']==10 && $q['weight_g']===1000, $e);
ok('separate thresholds after discount', $q['shipping_gross']===3390 && $q['total_gross']===25890, $q['total_gross']);
ok('VAT by service', array_sum(array_column($q['vat_breakdown'],'vat'))===$q['total_vat']);
foreach (['regular'=>'frozen','frozen'=>'regular'] as $first=>$second) {
    [$o,$e] = wsm_shop_create_order($pdo,$body);
    ok('created', $o && $o['mixed'] && $o['items'][1]['is_frozen'] && $o['frozen_weight_g']===500, $e);
    $id = $o['id'];
    $payload = wsm_vat_payload($o,wsm_invoice_cfg(),'Test','2026-01-01','2026-01-01');
    ok('two delivery charges', count($payload['positions'])===4 && $payload['positions'][3]['tax']==8);
    $result = wsm_order_status_set($pdo,$id,'wyslane','test',$first);
    ok('partial', $result['status']==='czesciowo_wyslane' && !wsm_invoice_for_order($pdo,$id),$result);
    ok('repeat blocked', !wsm_order_status_set($pdo,$id,'wyslane','test',$first)['ok']);
    ok('delivery blocked', !wsm_order_status_set($pdo,$id,'dostarczone','test')['ok']);
    $result = wsm_order_status_set($pdo,$id,'wyslane','test',$second);
    ok('complete', $result['ok'] && wsm_order_by_id($pdo,$id)['status']==='wyslane', $result);
    $invoice = wsm_invoice_for_order($pdo,$id);
    ok('local invoice', $invoice && $invoice['total_gross']===25890, $result['note']);
    ok('single carrier cannot complete both', !wsm_order_status_set($pdo,$id,'dostarczone','inpost')['ok']);
    ok('confirm both', wsm_order_status_set($pdo,$id,'dostarczone','test')['ok']);
}
$pdo->exec("UPDATE wsm_shipping_methods SET free_from=4000 WHERE id='freeze'");
[$q,$e] = wsm_shop_quote($pdo,$mixed,'inpost_locker','pl',$body);
ok('frozen free only', !$e && $q['shipping_gross']===1230);
$pdo->exec("UPDATE wsm_shipping_methods SET free_from=15000 WHERE id='inpost_locker'");
[$q,$e] = wsm_shop_quote($pdo,$mixed,'inpost_locker','pl',$body);
ok('both free', !$e && $q['shipping_free']);
[$o,$e] = wsm_shop_create_order($pdo,['delivery_method'=>'freeze','items'=>$cold,'inpost_point'=>''] + $b2b);
ok('frozen shipment only', $o && !$o['mixed'] && $o['frozen_method']==='freeze', $e);
require_once dirname(__DIR__) . '/inpost.php';
require_once dirname(__DIR__) . '/dpd.php';
ok('no standard InPost label', str_contains(wsm_inpost_create($pdo,$o)[1], 'ręcznie'));
ok('no standard DPD label', str_contains(wsm_dpd_create($pdo,$o)[1], 'ręcznie'));
$pdo->exec("UPDATE wsm_products SET is_frozen=0 WHERE id='quiche'");
ok('snapshot survives change', wsm_order_by_id($pdo,$o['id'])['items'][0]['is_frozen']);
echo "OK, $pass assertions\n";
