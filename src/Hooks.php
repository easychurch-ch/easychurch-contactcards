<?php
declare(strict_types=1);

// Hooks install / update / uninstall. easychurch ruft sie über das Web auf (POST mit JSON, Kopf X-Easychurch-Signature);
// von Hand gehen sie auf der Kommandozeile:  php hooks/install.php   |   php hooks/uninstall.php --purge

// Prüft die Signatur: 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, $secret) mit dem rohen Inhalt und dem Zeitstempel aus
// X-Easychurch-Timestamp, höchstens 5 Minuten alt. $secret ist das Geheimnis aus easychurch.key.php.
function hookSignatureValid(string $body, string $header, string $secret, string $timestamp = '', ?int $now = null): bool
{
    if ($secret === '' || $header === '' || !ctype_digit($timestamp) || abs(($now ?? time()) - (int) $timestamp) > 300) {
        return false;
    }
    return hash_equals('sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret), trim($header));
}

// Führt einen Hook aus. $action: fn(array $payload): array{0:int,1:string[]} (Code, Meldungen)
function runHook(callable $action): never
{
    if (PHP_SAPI === 'cli') {
        global $argv;
        [$code, $messages] = $action(['keep_data' => !in_array('--purge', $argv ?? [], true)]);
        echo implode("\n", $messages), "\n";
        exit($code);
    }
    header('Content-Type: application/json; charset=utf-8');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        exit('{"ok":false,"error":"POST erwartet"}');
    }
    $body = (string) file_get_contents('php://input');
    $given = (string) ($_SERVER['HTTP_X_EASYCHURCH_SIGNATURE'] ?? '');
    $timestamp = (string) ($_SERVER['HTTP_X_EASYCHURCH_TIMESTAMP'] ?? '');
    if (!hookSignatureValid($body, $given, config('hook_secret'), $timestamp)) {
        // Zum Suchen: nur Anfang der Werte, nie das Geheimnis
        $expected = config('hook_secret') === '' ? '(kein Geheimnis)' : 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, config('hook_secret'));
        error_log(sprintf('Kontaktkarten Hook: Signatur ungültig (erhalten %s…, erwartet %s…, Zeit %s, Abweichung %ds, %d Byte Inhalt)',
            substr($given, 0, 14), substr($expected, 0, 14), $timestamp, ctype_digit($timestamp) ? time() - (int) $timestamp : -1, strlen($body)));
        http_response_code(403);
        exit('{"ok":false,"error":"Signatur ungültig"}');
    }
    $payload = json_decode($body, true);
    try {
        [$code, $messages] = $action(is_array($payload) ? $payload : []);
    } catch (Throwable $e) {
        error_log('Kontaktkarten Hook: ' . $e->getMessage());
        http_response_code(500);
        exit(json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE));
    }
    http_response_code($code === 0 ? 200 : 500);
    echo json_encode(['ok' => $code === 0, 'messages' => $messages], JSON_UNESCAPED_UNICODE);
    exit;
}

// install und update: Datenordner und Schema bereitstellen
function hookInstall(array $payload): array
{
    $messages = [];
    $dir = config('data_dir');
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return [1, ["Datenordner kann nicht angelegt werden: $dir"]];
    }
    if (!is_file($dir . '/.htaccess')) {
        file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    $store = new Store($dir);
    $messages[] = 'Datenordner: ' . $dir;
    $messages[] = 'Datenbankschema: Version ' . $store->schemaVersion();
    if (!is_file(__DIR__ . '/../fonts/montserrat.json')) {
        $messages[] = 'Warnung: Die Schriftdefinitionen (fonts/) fehlen. Das Release-ZIP verwenden oder  php bin/fonts.php  ausführen.';
    }
    if (config('mode') === 'plugin' && config('api_key') === '') {
        $messages[] = 'Warnung: easychurch.key.php enthält keinen API-Schlüssel.';
    }
    return [0, $messages];
}

// Geplante Aufgabe (plugin.json «tasks»): easychurch stösst sie an, Ergebnis erscheint unter System → Geplante Aufgaben. Meldungen ohne Personendaten.
function hookTask(array $payload): array
{
    if (($payload['event'] ?? '') !== 'task' || ($payload['task'] ?? '') !== 'print-reminder') {
        return [1, ['Unbekannte Aufgabe.']];
    }
    if ((int) date('G') < PRINT_NOTIFY_HOUR) {
        return [0, ['Die Erinnerung geht erst ab ' . PRINT_NOTIFY_HOUR . ' Uhr hinaus.']];
    }
    if ((store()->setting('print_notify_last')['date'] ?? '') === date('Y-m-d')) {
        return [0, ['Heute ging schon eine E-Mail hinaus.']];
    }
    $sent = count(dailyPrintReminder());
    if ($sent > 0) {
        return [0, ['E-Mail an ' . $sent . ($sent === 1 ? ' Person' : ' Personen') . ' verschickt.']];
    }
    return store()->pendingPrintouts() === [] ? [0, ['Kein Druckauftrag wartet.']]
        : [1, ['Es warten Druckaufträge, aber es ging keine E-Mail hinaus. Bitte Empfänger und E-Mail-Versand prüfen.']];
}

// uninstall: Daten bleiben, ausser keep_data ist false. Gedruckte Gutscheine gelten nur, solange Datenbank und secret.key da sind.
function hookUninstall(array $payload): array
{
    $dir = config('data_dir');
    if (($payload['keep_data'] ?? true) !== false) {
        return [0, ["Daten behalten: $dir"]];
    }
    if (!is_dir($dir)) {
        return [0, ['Kein Datenordner vorhanden.']];
    }
    // Nur bekannte Dateien löschen, nie den ganzen Ordner blind leeren
    foreach (['contactcards.sqlite', 'contactcards.sqlite-wal', 'contactcards.sqlite-shm', 'cardgeneration.log', 'secret.key',
              'admin-pin.hash', 'cafeteria-pin.hash', '.htaccess'] as $file) {
        if (is_file("$dir/$file")) {
            unlink("$dir/$file");
        }
    }
    foreach (['photos', 'sessions'] as $sub) {
        foreach (glob("$dir/$sub/*") ?: [] as $file) {
            is_file($file) && unlink($file);
        }
        is_dir("$dir/$sub") && @rmdir("$dir/$sub");
    }
    @rmdir($dir);
    return [0, [is_dir($dir) ? "Daten gelöscht. Der Ordner $dir enthält noch andere Dateien und bleibt." : "Daten gelöscht: $dir"]];
}
