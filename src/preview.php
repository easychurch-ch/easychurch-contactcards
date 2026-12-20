<?php
declare(strict_types=1);

// Bildschirm-Vorschau einer Karte als Büchlein: Titelseite, Innenseiten, Rückseite.
// Gleiche Masse in mm wie PdfBuilder (beschnittene Karte 85 × 53). Wird dort am Layout etwas geändert, auch hier ändern.
// --mm ist die Bildschirmgrösse eines Millimeters (style.css).

function previewBox(float $x, float $y, ?float $w = null, ?float $h = null): string
{
    $style = "left:calc(var(--mm)*$x);top:calc(var(--mm)*$y)";
    if ($w !== null) {
        $style .= ";width:calc(var(--mm)*$w)";
    }
    if ($h !== null) {
        $style .= ";height:calc(var(--mm)*$h)";
    }
    return $style;
}

function previewText(string $text, float $x, float $y, float $w, float $size, array|string $color, bool $bold = false): string
{
    $color = is_array($color) ? hex($color) : $color;
    return '<div class="t" style="' . previewBox($x, $y, $w) . ";font-size:calc(var(--mm)*$size);color:$color" . ($bold ? ';font-weight:700' : '') . '">' . h($text) . '</div>';
}

function previewImage(?string $src, float $x, float $y, float $w, ?float $h = null): string
{
    if ($src === null) {
        return '';
    }
    return '<img src="' . h($src) . '" alt="" style="' . previewBox($x, $y, $w, $h) . '">';
}

// Muster-Code: führt auf die allgemeine Seite, nie auf eine gültige Kartennummer
function previewQr(string $url, float $x, float $y, float $size): string
{
    $png = (new \Com\Tecnick\Barcode\Barcode())->getBarcodeObj('QRCODE,M', $url, -6, -6, '#283241')->setBackgroundColor('white')->getPngData();
    return '<img class="qr" src="data:image/png;base64,' . base64_encode($png) . '" alt="" style="' . previewBox($x, $y, $size, $size) . '">';
}

function previewFront(array $d): string
{
    return '<div class="face" style="background:' . hex($d['bg']) . '">'
        . '<div class="photo" style="' . previewBox(0, -1, 88, 32.2) . '"><img src="' . h(photoUrl($d['photo'])) . '" alt="" style="object-position:50% ' . ((float) $d['focus'] * 100) . '%"></div>'
        . '<div class="head" style="' . previewBox(4, 31.2, 52, 21.8) . ';color:' . hex($d['fg']) . '">' . h($d['head']) . '</div>'
        . previewImage(brandSrc('logos/' . $d['logo'] . '.svg'), 59, 37.9, 22)
        . '</div>';
}

function previewMessage(string $id, array $d): string
{
    $blue = '#283241';
    $label = $d['bg'] === [175, 205, 70] ? $blue : hex($d['bg']);
    $base = rtrim(config('base_url'), '/');
    return '<div class="face" style="background:#fff">'
        . '<div class="fill" style="' . previewBox(0, 0, 85, 1.6) . ';background:' . hex($d['bg']) . '"></div>'
        . previewText(mb_strtoupper($d['label']), 4.6, 5.2, 76, 1.8, $label, true)
        . previewText($d['text'], 4.6, 9.6, 76, empty($d['big']) ? 2.7 : 3.0, $blue)
        . previewQr("$base/welcome?cardnumber=" . date('Y') . "-$id-0000", 4.6, 32, 17.5)
        . '<div class="stack" style="' . previewBox(25, 35.5, 56) . '">'
        . '<div style="font-size:calc(var(--mm)*2.2);font-weight:700">' . h($d['next']) . '</div>'
        . '<div style="font-size:calc(var(--mm)*1.7);color:#5a626e;margin-top:var(--mm)">' . h(texts($d['lang'])['address']) . '</div>'
        . '</div></div>';
}

function previewVoucher(string $id, array $d): string
{
    $t = texts($d['lang']);
    $blue = '#283241';
    $number = date('Y') . "-$id-0000";
    // Bogen wie im PDF: oben bei x = 52.7, unten bei 38.5
    $curve = 'C55.2 7.69 59.7 23.49 53.7 38.5';
    $html = '<div class="face" style="background:#f3eadd">'
        . previewImage('assets/photos/voucher.jpg', 46.6, -1, 41.4, 41.4)
        . "<svg viewBox=\"0 0 85 53\" aria-hidden=\"true\"><defs><clipPath id=\"cut-$id\"><path d=\"M0 -1H52.7{$curve}H0Z\"/></clipPath></defs>"
        . "<path fill=\"#f3eadd\" d=\"M46.5 -1H52.7{$curve}H46.5Z\"/>"
        . "<rect x=\"2.8\" y=\"20\" width=\"70\" height=\"8\" fill=\"$blue\" clip-path=\"url(#cut-$id)\"/>"
        . "<rect x=\"0\" y=\"38.5\" width=\"85\" height=\"14.5\" fill=\"$blue\"/>"
        . '<path stroke="#8c94a0" stroke-width=".25" d="M39.5 41V50.5"/>'
        . '<rect x="43" y="39.2" width="12.8" height="12.8" fill="#fff"/></svg>'
        . previewImage(brandSrc('logos/blau.svg'), 4.2, 3, 21);
    if ($d['lang'] === 'de') {
        $html .= previewImage(brandSrc('photos/voucher-claim.png'), 28.5, 2, 23);
    }
    return $html
        . previewText($t['voucherTitle'], 4.3, 10.6, 56, 7.0, $blue, true)
        . previewText($t['offer'], 5.2, 21.5, 54, 3.9, '#fff', true)
        . previewText($t['redeem'], 4.3, 29, 50, 2.25, $blue)
        . previewImage('assets/icons/calendar.svg', 4.4, 41.2, 3.4)
        . previewText($t['validUntil'] . ' ' . date('d.m.Y', (int) strtotime(Store::validUntil($number))), 9.8, 41.6, 30, 2.3, '#fff')
        . previewImage('assets/icons/ticket.svg', 4.4, 46.4, 3.4)
        . previewText($t['numberPrefix'] . ' ' . $number . ' (Muster)', 9.8, 46.8, 30, 2.3, '#fff')
        . previewQr(rtrim(config('base_url'), '/') . '/vouchercheck', 43.8, 40, 11.2)
        . previewText($t['checkHint'], 58.5, 41.2, 25, 2.2, '#fff')
        . '</div>';
}

function previewBack(array $d): string
{
    $size = mb_strlen($d['verse']) > 100 ? 3.5 : 3.9;
    $color = hex($d['fg']);
    return '<div class="face" style="background:' . hex($d['bg']) . '">'
        . previewText(texts($d['lang'])['backLabel'], 6.5, 5.5, 72, 1.8, $color, true)
        . '<div class="stack" style="' . previewBox(6.5, 13, 72) . ";color:$color\">"
        . "<div style=\"font-size:calc(var(--mm)*$size);font-weight:700\">" . h($d['verse']) . '</div>'
        . '<div style="font-size:calc(var(--mm)*2.2);margin-top:calc(var(--mm)*2)">' . h($d['ref']) . '</div></div>'
        . previewImage(brandSrc('logos/' . $d['logo'] . '.svg'), 6.5, 40.8, 18)
        . '</div>';
}

// Drei Ansichten der Karte, wird erst beim Öffnen in das Fenster kopiert
function previewTemplate(string $id, array $d): string
{
    return "<template id=\"preview-$id\" data-title=\"" . h($d['title']) . '">'
        . '<div class="page" data-name="Vorderseite">' . previewFront($d) . '</div>'
        . '<div class="page" data-name="Innenseiten">' . previewMessage($id, $d) . previewVoucher($id, $d) . '</div>'
        . '<div class="page" data-name="Rückseite">' . previewBack($d) . '</div>'
        . '</template>';
}
