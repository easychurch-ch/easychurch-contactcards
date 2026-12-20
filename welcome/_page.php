<?php
declare(strict_types=1);
// Willkommensseite eines Kartendesigns. Wird von welcome/<Nummer>.php eingebunden.
require __DIR__ . '/../src/bootstrap.php';

$number = (string) ($_GET['cardnumber'] ?? '');
// Das Design steckt in der Kartennummer (Jahr-Design-Laufnummer). Alte Adressen geben es mit (welcome/NN).
$design ??= preg_match('/^\d{4}-([0-9]{2})-\d{4,}$/', $number, $m) ? $m[1] : (preg_match('/^[0-9]{2}$/', (string) ($_GET['design'] ?? '')) ? (string) $_GET['design'] : '');
$d = designs()[$design] ?? null;
if ($d === null) {
    http_response_code(404);
    exit('Seite nicht gefunden.');
}
// Vorschau für Admins (welcome/NN?preview=1): weder zählen noch weiterleiten
$preview = false;
if (isset($_GET['preview'])) {
    startSession();
    $preview = isAdmin();
}
// Nur bekannte Nummern dieses Designs zählen
if (!$preview && preg_match('/^\d{4}-' . $design . '-\d{4,}$/', $number) && store()->card($number)) {
    store()->registerScan($number, 'welcome');
}
// Weiterleitung auf die Seite des Kartentyps (Verwaltung → Karte → Weiterleitung). Mit Herkunft für die Statistik der Zielseite.
if (!$preview && ($target = redirectTarget((string) ($d['redirect'] ?? ''), $design)) !== null) {
    header('Cache-Control: no-store');
    header('Location: ' . $target, true, 302);
    exit;
}
$base = rtrim(config('base_url'), '/') . '/';
// Die Adresse der Kalenderdatei bleibt im Ordner der App (auch bei welcome/NN, wo base_url gilt)
renderLanding($design, $d, $base, $base . 'ics.php?lang=' . ($d['lang'] === 'en' ? 'en' : 'de'));
