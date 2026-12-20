<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
requireCsrf();
requireRight('view');
foreach (['dx', 'dy'] as $axis) {
    if (isset($_POST['reset'])) {
        // Cookie löschen: Es gilt wieder der Standard aus der Verwaltung
        setcookie('ka_' . $axis, '', ['expires' => 1, 'path' => '/']);
    } else {
        remember('ka_' . $axis, (string) offsetFrom($_POST[$axis] ?? 0));
    }
}
header('Location: index.php', true, 303);
