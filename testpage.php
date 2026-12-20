<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
requireRight('view');

$plain = isset($_GET['plain']);
$pdf = (new PdfBuilder(store(), config('base_url')))->testPage(
    $plain ? 0.0 : printOffset('dx'),
    $plain ? 0.0 : printOffset('dy'),
);
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="contactcards-testseite.pdf"');
echo $pdf;
