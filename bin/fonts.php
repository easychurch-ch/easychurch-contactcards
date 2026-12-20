<?php
// Erzeugt die Montserrat-Schriftdefinitionen für TCPDF aus den TTF-Dateien.
// Einmal nach der Installation ausführen:  php bin/fonts.php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';

$out = __DIR__ . '/../fonts/';
if (!is_dir($out) && !mkdir($out, 0775, true)) {
    fwrite(STDERR, "Ordner fonts/ kann nicht angelegt werden\n");
    exit(1);
}
foreach (['Montserrat-Regular', 'Montserrat-Bold'] as $name) {
    $key = strtolower(str_replace('-', '', $name));
    if (is_file($out . $key . '.json')) {
        continue;
    }
    new \Com\Tecnick\Pdf\Font\Import(realpath(__DIR__ . "/../assets/fonts/$name.ttf"), realpath($out) . DIRECTORY_SEPARATOR);
}
echo implode("\n", array_map('basename', glob($out . '*.json'))), "\n";
