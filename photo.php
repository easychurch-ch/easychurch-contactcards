<?php
declare(strict_types=1);
// Liefert ein hochgeladenes Foto aus dem Datenordner (öffentlich, z. B. auf den Willkommensseiten).
require __DIR__ . '/src/bootstrap.php';

$id = (string) ($_GET['id'] ?? '');
if (!isUploadedPhoto($id) || !photoExists($id)) {
    http_response_code(404);
    exit;
}
header('Content-Type: image/jpeg');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');
header('Content-Length: ' . filesize(photoPath($id)));
readfile(photoPath($id));
