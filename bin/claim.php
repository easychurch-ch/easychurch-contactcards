<?php
// Setzt «Gemeinschaft mit Menschen» in der CD-Schrift Hertine als durchsichtiges Bild für den Gutschein.
// Die PDF-Bibliothek kann diese OTF-Schrift nicht selbst einbetten, darum ein hochaufgelöstes Bild.
// Aufruf:  php bin/claim.php "<Pfad zu Hertine.otf>"
// Die Schriftdatei wird bewusst nicht in den Web-Ordner kopiert.
declare(strict_types=1);

$font = $argv[1] ?? '';
if (PHP_SAPI !== 'cli' || !is_file($font)) {
    fwrite(STDERR, "Aufruf: php bin/claim.php \"<Pfad zur Hertine-Schrift>\"\n");
    exit(1);
}
// 1400 × 480 Pixel auf 23 mm Breite sind gut 1500 dpi
$width = 1400;
$height = 480;
$image = imagecreatetruecolor($width, $height);
imagealphablending($image, false);
imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
imagealphablending($image, true);
imagesavealpha($image, true);
$ink = imagecolorallocate($image, 40, 50, 65);

$measure = static function (string $text, float $size) use ($font): array {
    $box = imagettfbbox($size, 0, $font, $text);
    $xs = [$box[0], $box[2], $box[4], $box[6]];
    $ys = [$box[1], $box[3], $box[5], $box[7]];
    return [min($xs), min($ys), max($xs) - min($xs), max($ys) - min($ys)];
};
// Grösse so wählen, dass die erste Zeile fast die ganze Breite und beide Zeilen die Höhe füllen
$size = 100.0;
[, , $w] = $measure('Gemeinschaft', $size);
$size *= ($width - 40) / $w;
[, , , $h1] = $measure('Gemeinschaft', $size);
[, , , $h2] = $measure('mit Menschen', $size * 0.82);
$size *= min(1.0, ($height - 60) / ($h1 * 0.72 + $h2));

$draw = static function (string $text, float $size, float $centre, float $top) use ($image, $measure, $font, $ink): float {
    [$left, $up, $w, $h] = $measure($text, $size);
    imagettftext($image, $size, 0, (int) round($centre - $w / 2 - $left), (int) round($top - $up), $ink, $font, $text);
    return $top + $h;
};
$end = $draw('Gemeinschaft', $size, $width / 2, 6);
[, , , $h1] = $measure('Gemeinschaft', $size);
$end = $draw('mit Menschen', $size * 0.82, $width / 2 + 40, $end - $h1 * 0.28);

// Kurzer Strich in Grün unter dem Schriftzug
imagefilledrectangle($image, $width / 2 - 60, (int) min($height - 12, $end + 14), $width / 2 + 200, (int) min($height - 4, $end + 22), imagecolorallocate($image, 175, 205, 70));
// Ziel ist der Datenordner (brand/): Schrift und Schriftzug sind nicht frei verwendbar und gehören nicht ins Repository
$config = require __DIR__ . '/../config.php';
$target = rtrim((string) $config['data_dir'], '/\\') . '/brand/photos';
if (!is_dir($target)) {
    mkdir($target, 0775, true);
}
imagepng($image, "$target/voucher-claim.png");
echo "$target/voucher-claim.png erzeugt\n";
