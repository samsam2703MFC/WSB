<?php
declare(strict_types=1);

require_once __DIR__ . '/invoice.php';

// Pour les factures historiques, produire une copie à partir du document
// figé, sans nouvelle émission ni transmission au prestataire.
function wsm_invoice_pdf(array $inv): string {
    if (!empty($inv['vat_id'])) return wsm_vat_pdf($inv);
    $lines = [];
    $add = static function (string $text, int $size = 10) use (&$lines): void {
        $text = preg_replace('/\s+/u', ' ', $text);
        $width = (int) floor(510 / ($size * 0.6));
        do {
            $lines[] = [mb_substr($text, 0, $width), $size];
            $text = mb_substr($text, $width);
        } while ($text !== '');
    };
    $money = fn($gr) => number_format((int) $gr / 100, 2, ',', ' ');
    $type = ['faktura' => 'Faktura VAT', 'korekta' => 'Faktura korygująca', 'proforma' => 'Pro forma',
             'paragon' => 'Potwierdzenie niefiskalne'][$inv['kind']];
    $add($inv['place'] . '   Data wystawienia: ' . $inv['issued_at'] . '   Data sprzedaży: ' . $inv['sold_at']);
    foreach (['seller' => 'Sprzedawca', 'buyer' => 'Nabywca'] as $side => $label) {
        $add($label, 12);
        $add($inv[$side . '_name'] . '   NIP: ' . ($inv[$side . '_nip'] ?: ($inv['buyer_vat_eu'] ?? '')));
        $add($inv[$side . '_address']);
    }
    $add('Pozycje (' . $inv['currency'] . ')', 12);
    foreach ($inv['items'] as $n => $item) {
        $add(($n + 1) . '. ' . $item['name']);
        $add(sprintf('%s szt. x %s netto | netto %s | VAT %s%%: %s | brutto %s', $item['qty'],
            $money($item['unit_net']), $money($item['line_net']), round(100 * $item['vat_rate'], 2),
            $money($item['line_vat']), $money($item['line_gross'])));
    }
    $add('Podsumowanie', 12);
    foreach ($inv['vat_breakdown'] as $row) {
        $add(sprintf('Stawka %s%%    netto %s    VAT %s    brutto %s', round($row['rate'] * 100, 2),
            $money($row['net']), $money($row['vat']), $money($row['gross'])));
    }
    $add('Razem brutto: ' . $money($inv['total_gross']) . ' ' . $inv['currency'], 14);
    $add($inv['paid'] ? 'Opłacono' : 'Termin płatności: ' . $inv['due_at']);
    $add('Rachunek: ' . $inv['iban'] . ' ' . $inv['bank']);
    if ($inv['reverse_charge']) $add('Odwrotne obciążenie');
    if ($inv['ksef_number']) $add('Numer KSeF: ' . $inv['ksef_number']);
    if ($inv['note']) $add($inv['note']);
    return wsm_invoice_pdf_pages($type . ' ' . $inv['number'], $lines);
}

// Police standard PDF avec les glyphes polonais dans les cases CP1250.
function wsm_invoice_pdf_pages(string $title, array $lines): string {
    $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '',
        3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding << /Type /Encoding /BaseEncoding /WinAnsiEncoding /Differences [140 /Sacute 143 /Zacute 156 /sacute 159 /zacute 163 /Lslash 165 /Aogonek 175 /Zdotaccent 179 /lslash 185 /aogonek 191 /zdotaccent 198 /Cacute 202 /Eogonek 209 /Nacute 230 /cacute 234 /eogonek 241 /nacute] >> >>'];
    $pages = array_chunk($lines, 39);
    $kids = [];
    foreach ($pages as $n => $page) {
        $id = count($objects) + 1;
        $kids[] = "$id 0 R";
        $objects[$id] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . ($id + 1) . ' 0 R >>';
        array_unshift($page, [$title, 13], [($n + 1) . ' / ' . count($pages), 9]);
        $stream = '';
        foreach ($page as $i => [$text, $size]) {
            $bytes = @iconv('UTF-8', 'Windows-1250', $text);
            if ($bytes === false) throw new DomainException('Nieobsługiwane znaki w PDF. Użyj widoku do druku.');
            $stream .= sprintf("BT /F1 %d Tf 40 %d Td <%s> Tj ET\n", $size, 790 - 18 * $i, bin2hex($bytes));
        }
        $objects[] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream';
    }
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    $pdf = "%PDF-1.4\n";
    $xref = "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    foreach ($objects as $id => $obj) {
        $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= "$id 0 obj\n$obj\nendobj\n";
    }
    return $pdf . $xref . 'trailer << /Root 1 0 R /Size ' . (count($objects) + 1) . " >>\nstartxref\n" . strlen($pdf) . "\n%%EOF\n";
}
