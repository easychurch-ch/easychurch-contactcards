<?php
// Baut das Release-ZIP für easychurch: plugin.json liegt im Wurzelordner, vendor und fonts sind dabei,
// auf dem Server braucht es keinen Build-Schritt.
//   php tools/build-zip.php [--tag v1.0.0]     (--tag prüft, dass der Tag zur Version in plugin.json passt)
declare(strict_types=1);

$root = dirname(__DIR__);
$manifest = json_decode((string) file_get_contents($root . '/plugin.json'), true, 512, JSON_THROW_ON_ERROR);
$version = (string) ($manifest['version'] ?? '');
if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
    fwrite(STDERR, "plugin.json: version fehlt oder ist nicht von der Form 1.2.3\n");
    exit(1);
}
$tag = array_search('--tag', $argv, true);
if ($tag !== false && ($argv[$tag + 1] ?? '') !== 'v' . $version) {
    fwrite(STDERR, 'Der Tag ' . ($argv[$tag + 1] ?? '(leer)') . " passt nicht zu plugin.json (Version $version).\n");
    exit(1);
}
foreach (['vendor/autoload.php', 'fonts/montserrat.json', 'fonts/montserratb.json'] as $needed) {
    if (!is_file("$root/$needed")) {
        fwrite(STDERR, "Fehlt: $needed. Zuerst  composer install --no-dev  und  php bin/fonts.php  ausführen.\n");
        exit(1);
    }
}

// Was ins ZIP kommt. Nie: Konfiguration, Schlüssel, Daten, Entwicklungsdateien.
$include = ['plugin.json', 'config.example.php', 'config.php', '.htaccess', 'README.md', 'LICENSE', 'style.css', 'landing.css', 'preview.js',
    'assets', 'bin', 'fonts', 'hooks', 'src', 'vendor', 'welcome'];
$skipDirs = ['tests', 'examples', 'test', 'docs', '.git', '.github'];
$files = glob($root . '/*.php') ?: [];
$files = array_filter($files, static fn (string $f): bool => !in_array(basename($f), ['config.php', 'config.local.php', 'easychurch.key.php'], true));

$list = [];
foreach (array_map('basename', $files) as $name) {
    $list[$name] = "$root/$name";
}
$add = static function (string $path) use (&$add, &$list, $root, $skipDirs): void {
    $relative = str_replace('\\', '/', ltrim(substr($path, strlen($root)), '/\\'));
    // Gestaltung der Gemeinde gehört nie ins ZIP (liegt im Datenordner unter brand/)
    if ($relative === 'assets/logos' || $relative === 'assets/photos/voucher-claim.png') {
        return;
    }
    if (is_file($path)) {
        $list[ltrim(substr($path, strlen($root)), '/\\')] = $path;
        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..' || in_array($entry, $skipDirs, true)) {
            continue;
        }
        $add("$path/$entry");
    }
};
foreach ($include as $entry) {
    if (file_exists("$root/$entry")) {
        $add("$root/$entry");
    }
}
$list['config.php'] = "$root/config.php";

@mkdir("$root/dist", 0775, true);
$target = "$root/dist/contactcards-$version.zip";
@unlink($target);
$zip = new ZipArchive();
if ($zip->open($target, ZipArchive::CREATE) !== true) {
    fwrite(STDERR, "ZIP kann nicht angelegt werden\n");
    exit(1);
}
ksort($list);
foreach ($list as $name => $path) {
    $zip->addFile($path, str_replace('\\', '/', $name));
}
$zip->close();

// Kontrolle: plugin.json im Wurzelordner, keine Geheimnisse
$check = new ZipArchive();
$check->open($target);
$names = [];
for ($i = 0; $i < $check->numFiles; $i++) {
    $names[] = $check->getNameIndex($i);
}
foreach ($names as $name) {
    if (preg_match('#(^|/)(config\.local\.php|easychurch\.key\.php|secret\.key|.*\.sqlite|.*\.hash)$#', $name)) {
        $check->close();
        unlink($target);
        fwrite(STDERR, "Verbotene Datei im ZIP: $name\n");
        exit(1);
    }
}
if (!in_array('plugin.json', $names, true) || !in_array('start.php', $names, true) || !in_array('vendor/autoload.php', $names, true)) {
    $check->close();
    unlink($target);
    fwrite(STDERR, "Das ZIP ist unvollständig (plugin.json, start.php oder vendor fehlt im Wurzelordner).\n");
    exit(1);
}
$check->close();
printf("%s: %d Dateien, %.1f MB\n", $target, count($names), filesize($target) / 1048576);
