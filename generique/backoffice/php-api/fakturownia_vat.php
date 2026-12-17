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

// Only known field names and fixed explanations may leave the HTTP adapter.
// Arbitrary API messages can echo the invoice, credentials or customer data.
function wsm_vat_problem(string $stage, array $response, int $orderId = 0): DomainException {
    [$code, $data] = $response;
    $meta = $response[2] ?? [];
    $parts = [$stage, $code ? "HTTP $code" : 'brak odpowiedzi'];
    if (!empty($meta['type'])) $parts[] = $meta['type'];
    if (isset($meta['ms'])) $parts[] = $meta['ms'] . ' ms';
    if (!empty($meta['request_id'])) $parts[] = 'ID ' . $meta['request_id'];
    if (!empty($meta['errno'])) {
        $parts[] = 'cURL ' . $meta['errno'] . ' ' . curl_strerror($meta['errno']);
    } elseif (!empty($meta['format']) && $meta['format'] !== 'JSON') {
        $parts[] = $meta['format'];
    }
    $message = $data['message'] ?? $data['errors'] ?? $data['error'] ?? null;
    $fields = ['department_id','seller_tax_no','seller_bank_account','seller_name','buyer_tax_no',
        'buyer_name','buyer_email','buyer_country','buyer_post_code','positions','quantity','tax',
        'total_price_gross','calculating_strategy','number','oid','issue_date','sell_date','payment_to',
        'paid','paid_date','payment_type','currency','status'];
    $bad = is_array($message) ? array_intersect($fields, array_keys($message)) : [];
    if ($bad) $parts[] = 'Pola: ' . implode(', ', $bad);
    $reason = ($meta['hint'] ?? '') ?: match ($code) {
        401 => 'Sprawdź token API.',
        403 => 'Sprawdź uprawnienia do operacji.',
        404 => 'Nie znaleziono zasobu.',
        409 => 'Konflikt. Sprawdź istniejący dokument.',
        422 => 'Błąd walidacji danych.',
        429 => 'Przekroczono limit zapytań.',
        500 => 'Wewnętrzny błąd serwera.',
        502, 503, 504 => 'Usługa chwilowo niedostępna.',
        default => $code ? 'Nieoczekiwana odpowiedź API.' : '',
    };
    if ($reason !== '') $parts[] = $reason;
    $detail = implode(' · ', $parts);
    error_log('[wsm][fakturownia] order_id=' . $orderId . ' ' . $detail);
    return new DomainException($detail);
}

// A department is optional. Verify the seller before creating any document.
function wsm_vat_department(array $payload, int $orderId): array {
    $id = trim((string) (wsm_config()['fakturownia']['department_id'] ?? ''));
    if ($id === '') return $payload;
    if (!preg_match('/^[1-9][0-9]{0,14}$/D', $id)) throw new DomainException('Nieprawidłowe ID działu.');
    $response = wsm_fiskal_call('GET', '/departments/' . $id . '.json');
    [$code, $department] = $response;
    if (!wsm_fiskal_ok($code, $department) || !is_array($department)) {
        throw wsm_vat_problem('GET dział', $response, $orderId);
    }
    $nip = static fn($v) => preg_replace('/[^0-9]/', '', (string) $v);
    if ((string) ($department['id'] ?? '') !== $id || !$nip($department['tax_no'] ?? '')
        || $nip($department['tax_no']) !== $nip($payload['seller_tax_no'])) {
        throw new DomainException('Sprawdź ID działu i zgodność NIP sprzedawcy z WSB.');
    }
    unset($payload['seller_name'], $payload['seller_tax_no'], $payload['seller_bank_account']);
    $payload['department_id'] = (int) $id;
    return $payload;
}

// Après une réponse perdue, retrouver uniquement la facture portant notre OID.
function wsm_vat_find(string $oid, string $date, int $orderId = 0): ?array {
    for ($page = 1; $page <= 10; $page++) {
        $response = wsm_fiskal_call('GET', '/invoices.json', [
            'kind' => 'vat', 'period' => 'more', 'date_from' => $date, 'date_to' => date('Y-m-d'),
            'per_page' => 100, 'page' => $page,
        ]);
        [$code, $rows] = $response;
        if (!wsm_fiskal_ok($code, $rows) || !is_array($rows) || !array_is_list($rows)
            || !($response[2]['list'] ?? true)) {
            throw wsm_vat_problem('GET lista faktur', $response, $orderId);
        }
        foreach ($rows as $row) {
            if (!is_array($row) || empty($row['id'])) throw wsm_vat_problem('GET lista faktur', $response, $orderId);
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
    $result = $key === $saved ? null : wsm_vat_find($oid, $firstDate, $id);
    if (!$result) {
        $payload = wsm_vat_department($payload, $id);
        $response = wsm_fiskal_call('POST', '/invoices.json', [], ['invoice' => $payload]);
        [$code, $result] = $response;
        if (!wsm_fiskal_ok($code, $result) || !is_array($result)) {
            throw wsm_vat_problem('POST faktura VAT', $response, $id);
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
    $response = wsm_fiskal_call('GET', '/invoices/' . $inv['vat_id'] . '.pdf');
    [$code, $pdf] = $response;
    if ($code !== 200 || !is_string($pdf) || !str_starts_with($pdf, '%PDF-') || !str_contains($pdf, '%%EOF')) {
        throw wsm_vat_problem('GET PDF', $response, (int) ($inv['order_id'] ?? 0));
    }
    return $pdf;
}
