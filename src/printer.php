<?php
declare(strict_types=1);

// Netzwerkdrucker: Einstellungen (in der Datenbank, nur Admin) und Druck eines Auftrags über IPP.

const PRINTER_DEFAULTS = ['uri' => '', 'media_type' => '', 'media_source' => '', 'sides' => 'two-sided-long-edge'];

function printerSettings(): array
{
    return array_merge(PRINTER_DEFAULTS, array_intersect_key(store()->setting('printer') ?? [], PRINTER_DEFAULTS));
}

function printerReady(): bool
{
    return printerSettings()['uri'] !== '';
}

// Druckt das PDF eines Auftrags. Gibt die Job-Nummer des Druckers zurück (oder null) oder wirft IppError.
function printJobOnPrinter(array $job, string $actor, float $dx, float $dy): ?int
{
    $settings = printerSettings();
    if ($settings['uri'] === '') {
        throw new IppError('Es ist kein Drucker eingerichtet.');
    }
    $pdf = (new PdfBuilder(store(), config('base_url')))->cards($job['cards'], $dx, $dy, 'Kontaktkarten · Auftrag ' . $job['id']);
    $result = (new Ipp($settings['uri'], 120))->printPdf($pdf, 'Kontaktkarten Auftrag ' . $job['id'], $actor, [
        'copies' => 1,      // nie mehr: jeder Gutschein darf es nur einmal geben
        'sides' => $settings['sides'],
        'media_type' => $settings['media_type'],
        'media_source' => $settings['media_source'],
    ]);
    store()->registerDownload((int) $job['id'], $actor, 'PRINT');
    return isset($result['job-id'][0]) ? (int) $result['job-id'][0] : null;
}
