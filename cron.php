<?php
declare(strict_types=1);
// Tägliche Erinnerung «Druckaufträge warten» (Aufgabenplanung, z. B. täglich 7:30): php cron.php
// Fragt die Drucker nach den wartenden Ausdrucken und schickt die E-Mail, falls noch etwas im Drucker liegt.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/src/bootstrap.php';
$names = dailyPrintReminder(in_array('--jetzt', $argv, true));
echo $names === [] ? "Keine E-Mail nötig.\n" : 'E-Mail an: ' . implode(', ', $names) . "\n";
