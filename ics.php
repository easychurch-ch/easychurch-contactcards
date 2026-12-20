<?php
declare(strict_types=1);

// Kalenderdatei für den nächsten Gottesdienst (Sonntag 9:45 Uhr), öffentlich, ohne Daten von Besuchern.
require __DIR__ . '/src/bootstrap.php';

$lang = ($_GET['lang'] ?? '') === 'en' ? 'en' : 'de';
$site = siteValues($lang);
$zone = new DateTimeZone('Europe/Zurich');
$now = new DateTimeImmutable('now', $zone);
[$hour, $minute] = array_map('intval', explode(':', SERVICE_START));
$start = $now->setTime($hour, $minute);
if ((int) $now->format('w') !== 0 || $now >= $start) {
    $start = $start->modify('next sunday')->setTime($hour, $minute);
}
$end = $start->modify('+90 minutes');
$esc = static fn (string $s): string => addcslashes(str_replace(["\r", "\n"], ['', '\n'], $s), ",;\\");
$summary = $lang === 'en' ? 'Service at Pfimi – Kirche Waldau' : 'Gottesdienst in der Pfimi – Kirche Waldau';
$description = $lang === 'en' ? 'We look forward to meeting you. Coffee and a chat afterwards.' : 'Wir freuen uns auf dich. Nachher gibt es Kaffee und Zeit zum Kennenlernen.';
$lines = [
    'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Pfimi Kirche Waldau//Kontaktkarten//DE', 'CALSCALE:GREGORIAN', 'BEGIN:VEVENT',
    'UID:' . $start->format('Ymd') . '-gottesdienst@pfimi-sg.ch', 'DTSTAMP:' . gmdate('Ymd\THis\Z'),
    'DTSTART;TZID=Europe/Zurich:' . $start->format('Ymd\THis'), 'DTEND;TZID=Europe/Zurich:' . $end->format('Ymd\THis'),
    'SUMMARY:' . $esc($summary), 'LOCATION:' . $esc($site['address']['v'] ?? ''), 'DESCRIPTION:' . $esc($description),
    'BEGIN:VALARM', 'TRIGGER:-PT90M', 'ACTION:DISPLAY', 'DESCRIPTION:' . $esc($summary), 'END:VALARM', 'END:VEVENT', 'END:VCALENDAR',
];
header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="gottesdienst.ics"');
echo implode("\r\n", $lines), "\r\n";
