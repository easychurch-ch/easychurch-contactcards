<?php
// Falscher IPP-Drucker für tests/run.php (php -S). Speichert die Anfrage und antwortet wie ein Drucker.
declare(strict_types=1);
$body = (string) file_get_contents('php://input');
file_put_contents((string) getenv('FAKE_IPP_LOG'), $body);
$operation = unpack('n', substr($body, 2, 2))[1];
$id = unpack('N', substr($body, 4, 4))[1];
$attr = static fn (int $tag, string $name, string $value): string => pack('Cn', $tag, strlen($name)) . $name . pack('n', strlen($value)) . $value;
// Wie der Xerox WorkCentre 7556: nur IPP 1.0/1.1
$status = substr($body, 0, 2) === "\x01\x01" ? 0 : 0x0503;
$out = pack('CCnN', 1, 1, $status, $id) . "\x01" . $attr(0x47, 'attributes-charset', 'utf-8') . $attr(0x48, 'attributes-natural-language', 'de');
if ($operation === 0x000B) {
    $out .= "\x04" . $attr(0x41, 'printer-make-and-model', 'Xerox WorkCentre Test')
        . $attr(0x23, 'printer-state', pack('N', 3))
        . $attr(0x49, 'document-format-supported', 'application/pdf') . $attr(0x49, '', 'application/postscript')
        . $attr(0x44, 'media-type-supported', 'stationery') . $attr(0x44, '', 'stationery-heavyweight-coated') . $attr(0x42, '', 'Schweres Hochglanzpapier (gestrichen)')
        . $attr(0x44, 'media-source-supported', 'tray-1') . $attr(0x44, '', 'by-pass-tray')
        // eine Sammlung, die übersprungen werden muss
        . pack('Cn', 0x34, strlen('media-col-default')) . 'media-col-default' . pack('n', 0)
        . pack('Cnn', 0x4A, 0, 10) . 'media-type' . $attr(0x44, '', 'stationery') . pack('Cnn', 0x37, 0, 0)
        . $attr(0x44, 'sides-supported', 'one-sided') . $attr(0x44, '', 'two-sided-long-edge');
} elseif ($operation === 0x000A) {
    // Get-Jobs: offen 4700 (wartet) und 4711 (druckt), erledigt 4600
    $jobs = str_contains($body, 'not-completed') ? [4700 => 3, 4711 => 5] : [4600 => 9];
    foreach ($jobs as $jobId => $state) {
        $out .= "\x02" . $attr(0x21, 'job-id', pack('N', $jobId)) . $attr(0x23, 'job-state', pack('N', $state)) . $attr(0x42, 'job-name', "Auftrag $jobId");
    }
} else {
    $out .= "\x02" . $attr(0x21, 'job-id', pack('N', 4711)) . $attr(0x23, 'job-state', pack('N', 3));
}
header('Content-Type: application/ipp');
echo $out . "\x03";
