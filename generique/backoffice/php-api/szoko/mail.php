<?php
declare(strict_types=1);

function wsm_szoko_escape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function wsm_szoko_items(array $order, string $lang): string {
    [$product, $qty, $value, $total] = match ($lang) {
        'en' => ['Product', 'Qty', 'Amount', 'Total'],
        'de' => ['Produkt', 'Menge', 'Betrag', 'Gesamt'],
        'fr' => ['Produit', 'Qté', 'Montant', 'Total'],
        'nl' => ['Product', 'Aantal', 'Bedrag', 'Totaal'],
        'uk' => ['Товар', 'К-сть', 'Сума', 'Разом'],
        default => ['Produkt', 'Ilość', 'Wartość', 'Razem'],
    };
    $html = '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font:14px/1.45 Arial,sans-serif;color:#301911">'
          . '<tr style="color:#502410;border-top:1px solid #ca834e;border-bottom:1px solid #ca834e">'
          . "<th align=\"left\" style=\"padding:9px 0\">$product</th><th style=\"padding:0 6px;white-space:nowrap\">$qty</th><th align=\"right\" style=\"white-space:nowrap\">$value</th></tr>";
    foreach ($order['items'] as $item) {
        $html .= '<tr style="border-bottom:1px solid #eadfd7"><td style="padding:10px 0;overflow-wrap:anywhere">'
              . wsm_szoko_escape((string) $item['name']) . '</td><td align="center" style="padding:0 6px">'
              . (int) $item['qty'] . '</td><td align="right" style="white-space:nowrap">'
              . wsm_mail_money((int) $item['line_gross']) . ' zł</td></tr>';
    }
    return $html . '<tr style="font-weight:bold;border-bottom:1px solid #ca834e"><td colspan="2" style="padding:12px 0">'
         . $total . '</td><td align="right" style="white-space:nowrap">' . wsm_mail_money((int) $order['total_gross']) . ' zł</td></tr></table>';
}

// Le texte de la console et les données du client ne sont jamais du HTML.
function wsm_szoko_text(string $text): string {
    $out = '';
    foreach (preg_split('/\R\h*\R/u', trim($text)) ?: [] as $paragraph) {
        $paragraph = trim($paragraph);
        if ($paragraph === '') continue;
        $safe = preg_replace_callback('~https?://[^\s<>"\']+~i', static function ($match) {
            $url = $match[0];
            return '<a style="color:#693412;overflow-wrap:anywhere" href="' . $url . '">' . $url . '</a>';
        }, wsm_szoko_escape($paragraph));
        if ($paragraph === 'Szoko Shop') $safe = '<strong style="color:#482113">Szoko Shop</strong>';
        $out .= '<p style="margin:0 0 18px">' . nl2br($safe, false) . '</p>';
    }
    return $out;
}

// Les blocs sont choisis dans le modèle avant substitution, jamais à partir
// du nom d'un client ou d'un produit. Le texte brut garde ses liens complets.
function wsm_szoko_order_html(array $tpl, array $vars, array $order): string {
    $lang = $tpl['lang'] ?? 'pl';
    $source = (string) $tpl['body'];
    if ($vars['imie'] === '') $source = str_replace('Dzień dobry {{imie}},', 'Dzień dobry,', $source);
    $link = $vars['link'];
    $valid = filter_var($link, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $link);
    $source = preg_replace('/(?:Podgląd zamówienia|Podgląd|Order details|Details|Перегляд замовлення|Перегляд|Deine Bestellung ansehen|Je bestelling bekijken|Voir votre commande|Détails)\h*:\h*(?=\{\{link\}\})/u', '', $source);
    $html = '';
    foreach (preg_split('/(\{\{\s*(?:pozycje|link)\s*\}\})/i', $source, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $block) {
        if ($i % 2 === 0) {
            $html .= wsm_szoko_text(wsm_mail_render($block, $vars));
        } elseif (stripos($block, 'pozycje') !== false) {
            if (!empty($order['items'])) {
                $html .= '<div style="padding-bottom:20px">' . wsm_szoko_items($order, $lang) . '</div>';
            }
        } elseif ($valid) {
            $label = match ($lang) {
                'de' => 'Bestellung ansehen', 'fr' => 'Voir la commande', 'nl' => 'Bestelling bekijken',
                'en' => 'View order', 'uk' => 'Переглянути замовлення', default => 'Zobacz zamówienie',
            };
            $html .= '<p style="margin:0 0 20px"><a href="' . wsm_szoko_escape($link)
                  . '" style="display:inline-block;background:#50200c;color:white;text-decoration:none;font:bold 16px Arial,sans-serif;padding:14px 22px;border-radius:26px">'
                  . $label . '</a></p>';
        } elseif ($link !== '') {
            $html .= wsm_szoko_text($link);
        }
    }
    return $html;
}

function wsm_szoko_layout(string $subject, string $content, string $lang): string {
    $title = wsm_szoko_escape($subject);
    $lang = wsm_szoko_escape($lang);
    return <<<HTML
<!doctype html>
<html lang="$lang"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>$title</title></head>
<body style="margin:0;background:#fbf6ed">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#fbf6ed"><tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" bgcolor="#ffffff" style="width:100%;max-width:600px">
<tr><td align="center" style="padding:20px 0;color:#422416;font:bold 34px Georgia,serif">
<img src="cid:szoko-logo" width="72" alt="" style="display:block;margin:0 auto 6px">SZOKO SHOP
<div style="color:#c57731;font:16px Georgia,serif;margin-top:8px">────── ♢ ──────</div>
</td></tr>
<tr><td style="padding:6px 5% 10px;color:#221b18;font:17px/1.5 Arial,sans-serif;overflow-wrap:anywhere">
<h1 style="font:bold 32px/1.15 Georgia,serif;color:#422416;margin:0 0 20px">$title</h1>
$content
</td></tr>
<tr><td><img width="600" style="display:block;width:100%;max-width:600px;height:auto" src="cid:szoko-footer" alt="Do zobaczenia przy kolejnej paczce! · szoko.shop"></td></tr>
</table></td></tr></table></body></html>
HTML;
}

// Les chemins dépendent de la version déployée. Les résoudre à l'envoi
// permet de vider la file après la suppression d'une ancienne version.
function wsm_szoko_images(): array {
    require_once dirname(__DIR__) . '/ds.php';
    $logo = wsm_ds_compile_dir('szoko') . '/logo.png';
    if (!is_file($logo)) $logo = wsm_ds_source_dir('szoko') . '/assets/logo.png';
    return [
        ['cid' => 'szoko-logo', 'chemin' => $logo, 'mime' => 'image/png'],
        ['cid' => 'szoko-footer', 'chemin' => __DIR__ . '/footer.jpg', 'mime' => 'image/jpeg'],
    ];
}

function wsm_szoko_mail_enabled(): bool {
    // WSM : deux boutiques peuvent partager le même design system.
    $file = (string) getenv('WSM_CONFIG_FILE');
    return (wsm_config()['design_system'] ?? '') === 'szoko'
        && ($file === '' || basename(dirname($file)) === 'szoko');
}

function wsm_szoko_message(array $cols, array $message): string {
    $tpl = $message['order_template'] ?? null;
    $subject = $cols['subject'];
    $lang = $tpl['lang'] ?? 'pl';
    if ($tpl) {
        $vars = $message['order_vars'];
        $content = wsm_szoko_order_html($tpl, $vars, $message['order']);
        // Garder les objets personnalisés et le numéro dans le vrai sujet.
        $subject = match ($tpl['subject']) {
            'Zamówienie {{numer}} przyjęte', 'Zamówienie {{numer}}, skontaktujemy się mailowo' => 'Zamówienie przyjęte',
            'Zamówienie {{numer}} anulowane' => 'Zamówienie anulowane',
            default => $subject,
        };
    } else {
        $content = wsm_szoko_text($cols['body']);
    }
    return wsm_szoko_layout($subject, $content, $lang);
}

// Le navigateur du back-office n'a pas accès aux pièces MIME.
function wsm_szoko_preview(string $html): string {
    if (!str_contains($html, 'src="cid:szoko-footer"')) return $html;
    foreach (wsm_mail_images_ok(['images' => wsm_szoko_images()]) as $image) {
        $html = str_replace('src="cid:' . $image['cid'] . '"',
            'src="data:' . $image['mime'] . ';base64,' . base64_encode($image['data']) . '"', $html);
    }
    return $html;
}
