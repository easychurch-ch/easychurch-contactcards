<?php
declare(strict_types=1);

// Netzwerkdrucker: Einstellungen (in der Datenbank, nur Admin) und Druck eines Auftrags über IPP.

const PRINTER_DEFAULTS = ['uri' => '', 'media_type' => '', 'media_source' => '', 'media' => '', 'xerox_media_type' => '', 'sides' => 'two-sided-long-edge'];

function printerSettings(): array
{
    return array_merge(PRINTER_DEFAULTS, array_intersect_key(store()->setting('printer') ?? [], PRINTER_DEFAULTS));
}

// Ältere Geräte (IPP 1.1, z. B. Xerox WorkCentre 7556) kennen media-col nicht: dann nur «media» (z. B. iso-a4-white)
function printerOptions(array $settings): array
{
    $attributes = store()->setting('printer_caps')['attributes'] ?? [];
    $mediaCol = $attributes === [] || isset($attributes['media-col-supported']) || isset($attributes['media-type-supported']);
    return ['copies' => 1, 'sides' => $settings['sides'], 'media_col' => $mediaCol, 'media' => $settings['media'],
        'media_type' => $settings['media_type'], 'media_source' => $settings['media_source'], 'xerox_media_type' => $settings['xerox_media_type']];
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
    // Immer genau ein Exemplar: jeden Gutschein darf es nur einmal geben
    $result = (new Ipp($settings['uri'], 120))->printPdf($pdf, 'Kontaktkarten Auftrag ' . $job['id'], $actor, printerOptions($settings));
    store()->registerDownload((int) $job['id'], $actor, 'PRINT');
    return isset($result['job-id'][0]) ? (int) $result['job-id'][0] : null;
}
