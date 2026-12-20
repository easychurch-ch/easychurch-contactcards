<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
if (identity()->embedded()) {
    http_response_code(404);
    exit('Die Anmeldung läuft über das Portal.');
}
requireCsrf();
logout();
header('Location: ' . basePath() . 'index.php', true, 303);
