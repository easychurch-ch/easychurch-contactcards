<?php
declare(strict_types=1);
// Schickt das PDF eines Auftrags an den eingerichteten Netzwerkdrucker (IPP).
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
$actor = identity()->userId() !== null ? identity()->actor() : $job['username'];
try {
    $printerJob = printJobOnPrinter($job, $actor, printOffset('dx'), printOffset('dy'), (string) ($_POST['printer'] ?? ''));
    $_SESSION['flash'] = 'An den Drucker geschickt' . ($printerJob !== null ? " (Druckauftrag $printerJob)" : '') . '. Die Blätter liegen gleich im Ausgabefach.';
} catch (IppError $e) {
    error_log('Kontaktkarten Druck: ' . $e->getMessage());
    $_SESSION['flash'] = 'Drucken ging nicht: ' . $e->getMessage() . ' Du kannst das PDF herunterladen und von Hand drucken.';
}
header('Location: job.php?id=' . (int) $job['id'], true, 303);
