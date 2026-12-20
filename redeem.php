<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
requireCsrf();
if (!isStaff()) {
    http_response_code(403);
    exit('Bitte neu anmelden.');
}
$number = (string) ($_POST['cardnumber'] ?? '');
if (store()->card($number) === null) {
    http_response_code(404);
    exit('Unbekannte Kartennummer.');
}
$undo = ($_POST['action'] ?? '') === 'undo';
$changed = $undo ? store()->undoRedeem($number, identity()->actor()) : store()->redeem($number, identity()->actor());
$_SESSION['flash'] = match (true) {
    !$changed => 'Nichts geändert: Der Gutschein ' . $number . ' war schon so gesetzt oder ist abgelaufen.',
    $undo => 'Einlösung von ' . $number . ' zurückgenommen.',
    default => 'Eingelöst: ' . $number,
};
header('Location: ' . basePath() . 'admin.php?nr=' . $number, true, 303);
