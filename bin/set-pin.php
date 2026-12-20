<?php
// Richtet einen PIN ein oder ändert ihn:
//   php bin/set-pin.php             PIN für «admin» (Verwaltung und Einlösen)
//   php bin/set-pin.php cafeteria   PIN für «cafeteria» (nur Einlösen)
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../src/bootstrap.php';

function ask(string $question): string
{
    echo $question;
    return trim((string) fgets(STDIN));
}

$role = $argv[1] ?? 'admin';
if (!in_array($role, ROLES, true)) {
    fwrite(STDERR, "Unbekannter Zugang. Möglich: " . implode(', ', ROLES) . "\n");
    exit(1);
}
$pin = ask("Neuer PIN für «{$role}» (mindestens 6 Ziffern): ");
if (!preg_match('/^\d{6,12}$/', $pin)) {
    fwrite(STDERR, "Der PIN muss aus 6 bis 12 Ziffern bestehen. Nichts geändert.\n");
    exit(1);
}
if (ask('PIN wiederholen: ') !== $pin) {
    fwrite(STDERR, "Die Eingaben stimmen nicht überein. Nichts geändert.\n");
    exit(1);
}
store(); // legt den Datenordner an
foreach (array_diff(ROLES, [$role]) as $other) {
    if (pinHash($other) !== null && password_verify($pin, pinHash($other))) {
        fwrite(STDERR, "Bitte einen anderen PIN wählen als für «{$other}». Nichts geändert.\n");
        exit(1);
    }
}
if (file_put_contents(pinFile($role), password_hash($pin, PASSWORD_DEFAULT), LOCK_EX) === false) {
    fwrite(STDERR, "PIN konnte nicht gespeichert werden.\n");
    exit(1);
}
echo "PIN für «{$role}» gespeichert. Laufende Anmeldungen dieses Zugangs sind beendet.\n";
