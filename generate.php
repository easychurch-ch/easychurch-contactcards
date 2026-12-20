<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
requireCsrf();
requireRight('view');

$username = printerName((string) ($_POST['username'] ?? ''));
$quantities = [];
foreach (activeDesigns() as $id => $design) {
    $quantity = (int) ($_POST['qty'][$id] ?? 0);
    if ($quantity > 0) {
        $quantities[$id] = $quantity;
    }
}
$total = array_sum($quantities);
if ($username === '' || $total < 1 || $total % config('cards_per_sheet') !== 0 || $total > config('max_cards_per_job')) {
    http_response_code(422);
    exit('Bitte Benutzername angeben und eine Anzahl wählen, die volle A4-Blätter ergibt.');
}
if (!identity()->embedded()) {
    remember('ka_user', $username);
}
$id = store()->createJob($username, $quantities, null, identity()->userId());
// Weiterleitung, damit Neuladen keine weiteren Nummern vergibt
header('Location: job.php?id=' . $id, true, 303);
