<?php
declare(strict_types=1);

// Un choix par boutique. La présence des clés des tickets ne suffit pas.
function wsm_vat_enabled(): bool {
    return (wsm_config()['fakturownia']['vat'] ?? '') === 'fakturownia';
}

function wsm_vat_request(PDO $pdo, int $id): string {
    $q = $pdo->prepare('SELECT vat_request FROM wsm_orders WHERE id=?');
    $q->execute([$id]);
    return (string) $q->fetchColumn();
}

function wsm_vat_failure(PDO $pdo, int $id, Throwable $e): array {
    $error = $e instanceof DomainException ? $e->getMessage() : 'Sprawdź połączenie i dokumenty na koncie.';
    $note = mb_substr('Fakturownia: ' . $error, 0, 250);
    $pdo->prepare('UPDATE wsm_orders SET vat_error=? WHERE id=?')->execute([$note, $id]);
    return [null, $note];
}

function wsm_vat_payload(array $order, array $seller, string $buyer, string $date, string $due): array {
    $money = fn(int $amount) => number_format($amount / 100, 2, '.', '');
    $items = $order['items'];
    if ($order['shipping_gross'] > 0) {
        $items[] = ['name' => 'Dostawa, ' . $order['delivery_method'], 'qty' => 1,
            'line_gross' => $order['shipping_gross'],
            'vat_rate' => round($order['shipping_vat'] / max(1, $order['shipping_net']), 2)];
    }
    if (!$items || array_sum(array_column($items, 'line_gross')) !== (int) $order['total_gross']) {
        throw new DomainException('Suma pozycji nie zgadza się z zamówieniem.');
    }
    $positions = [];
    foreach ($items as $item) {
        $positions[] = ['name' => $item['name'], 'quantity' => (int) $item['qty'],
            'tax' => round(100 * $item['vat_rate'], 2),
            'total_price_gross' => $money($item['line_gross'])];
    }
    $bill = !empty($order['bill']['street']) ? $order['bill'] : $order['ship'];
    $paid = $order['payment_status'] === 'oplacone';
    $payload = [
        'kind' => 'vat', 'number' => null, 'oid_unique' => 'yes',
        'description' => 'Zamówienie ' . $order['code'],
        'seller_tax_no' => $seller['seller_nip'], 'seller_name' => $seller['seller_name'],
        'seller_bank_account' => $seller['iban'],
        'buyer_name' => $buyer, 'buyer_email' => $order['email'],
        'buyer_tax_no' => $order['nip'] ?: $order['vat_eu'],
        'buyer_street' => trim($bill['street'] . ' ' . $bill['building']),
        'buyer_post_code' => $bill['postcode'], 'buyer_city' => $bill['city'], 'buyer_country' => $bill['country'],
        'issue_date' => $date, 'sell_date' => substr($order['created_at'], 0, 10), 'payment_to' => $due,
        'currency' => $order['currency'], 'payment_type' => 'transfer',
        'status' => $paid ? 'paid' : 'issued', 'paid' => $paid ? $money($order['total_gross']) : '0.00',
        'positions' => $positions, 'calculating_strategy' => ['position' => 'keep_gross', 'sum' => 'keep_gross'],
    ];
    if ($paid && !empty($order['paid_at'])) $payload['paid_date'] = substr($order['paid_at'], 0, 10);
    if ($order['reverse_charge']) {
        $payload['reverse_charge'] = true;
        $payload['buyer_tax_no_kind'] = 'nip_ue';
        $payload['buyer_tax_no'] = $order['vat_eu'];
    }
    return $payload;
}

// Après une réponse perdue, retrouver uniquement la facture portant notre OID.
function wsm_vat_find(string $oid, string $date): ?array {
    for ($page = 1; $page <= 10; $page++) {
        [$code, $rows] = wsm_fiskal_call('GET', '/invoices.json', [
            'kind' => 'vat', 'period' => 'more', 'date_from' => $date, 'date_to' => date('Y-m-d'),
            'per_page' => 100, 'page' => $page,
        ]);
        if (!wsm_fiskal_ok($code, $rows) || !is_array($rows)) throw new DomainException('Nie można sprawdzić istniejących faktur.');
        foreach ($rows as $row) {
            if (($row['oid'] ?? '') === $oid) return $row;
        }
        if (count($rows) < 100) return null;
    }
    throw new DomainException('Sprawdź ręcznie fakturę o identyfikatorze ' . $oid);
}

function wsm_vat_issue(PDO $pdo, array $order, array $seller, string $buyer, string $date, string $due): array {
    require_once __DIR__ . '/fiskal.php';
    $host = wsm_fiskal_cfg()['host'];
    if (!wsm_vat_enabled() || !wsm_fiskal_enabled() || strlen($host) > 120) {
        throw new DomainException('Sprawdź tryb VAT, adres konta i token API.');
    }
    $id = (int) $order['id'];
    $payload = wsm_vat_payload($order, $seller, $buyer, $date, $due);
    // Réserver avant tout appel réseau, hors de la transaction d'enregistrement.
    // Deux clics concurrents partagent le même oid, même après un redémarrage.
    $key = $host . '|' . $date . '|WSB-' . $order['code'] . '-' . bin2hex(random_bytes(6));
    $claim = $pdo->prepare("UPDATE wsm_orders SET vat_request=? WHERE id=? AND vat_request=''
        AND NOT EXISTS (SELECT 1 FROM wsm_invoices WHERE order_id=? AND kind IN ('faktura','paragon'))");
    $claim->execute([$key, $id, $id]);
    $saved = wsm_vat_request($pdo, $id);
    if (!str_starts_with($saved, $host . '|')) throw new DomainException('Sprawdź konto i wcześniejsze dokumenty zamówienia.');
    [, $firstDate, $oid] = explode('|', $saved);
    $payload['oid'] = $oid;
    $result = $key === $saved ? null : wsm_vat_find($oid, $firstDate);
    if (!$result) {
        [$code, $result] = wsm_fiskal_call('POST', '/invoices.json', [], ['invoice' => $payload]);
        if (!wsm_fiskal_ok($code, $result) || !is_array($result)) {
            throw new DomainException(wsm_fiskal_err($result, $code));
        }
    }
    $taxId = fn($value) => preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $value));
    if (empty($result['id']) || !ctype_digit((string) $result['id']) || empty($result['number'])
        || mb_strlen($result['number']) > 40 || ($result['kind'] ?? '') !== 'vat'
        || ($result['oid'] ?? '') !== $oid || ($result['currency'] ?? '') !== $order['currency']
        || $taxId($result['buyer_tax_no'] ?? '') !== $taxId($payload['buyer_tax_no'])
        || $taxId($result['seller_tax_no'] ?? '') !== $taxId($seller['seller_nip'])
        || (int) round(100 * (float) str_replace(',', '.', (string) ($result['price_gross'] ?? -1))) !== (int) $order['total_gross']
        || empty($result['issue_date'])) {
        throw new DomainException('Sprawdź numer, strony i kwotę dokumentu w Fakturowni. OID ' . $oid);
    }
    return ['id' => (string) $result['id'], 'host' => $host, 'number' => $result['number'],
        'issue_date' => $result['issue_date'], 'payment_to' => $result['payment_to'] ?? $due];
}

function wsm_vat_pdf(array $inv): string {
    require_once __DIR__ . '/fiskal.php';
    if (!wsm_fiskal_enabled() || $inv['vat_host'] !== wsm_fiskal_cfg()['host'] || !ctype_digit((string) $inv['vat_id'])) {
        throw new DomainException('Sprawdź konto Fakturowni dla tej faktury.');
    }
    [$code, $pdf] = wsm_fiskal_call('GET', '/invoices/' . $inv['vat_id'] . '.pdf');
    if ($code !== 200 || !is_string($pdf) || !str_starts_with($pdf, '%PDF-') || !str_contains($pdf, '%%EOF')) {
        throw new DomainException('Nie udało się pobrać PDF z Fakturowni.');
    }
    return $pdf;
}
