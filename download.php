<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
requireCsrf();
requireRight('view');

$job = store()->job((int) ($_POST['id'] ?? 0));
if (!ownsJob($job)) {
    http_response_code(404);
    exit('Auftrag nicht gefunden.');
}
if ($job['downloads'] > 0 && ($_POST['confirm'] ?? '') !== '1') {
    header('Location: job.php?id=' . (int) $job['id'], true, 303);
    exit;
}
$builder = new PdfBuilder(store(), config('base_url'));
$pdf = $builder->cards($job['cards'], printOffset('dx'), printOffset('dy'), 'Kontaktkarten · Auftrag ' . $job['id']);
store()->registerDownload((int) $job['id'], identity()->userId() !== null ? identity()->actor() : $job['username']);

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="contactcards-auftrag-' . (int) $job['id'] . '.pdf"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: no-store');
echo $pdf;
