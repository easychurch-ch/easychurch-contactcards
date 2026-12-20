<?php
declare(strict_types=1);

// Fotos: die mitgelieferten liegen in assets/photos, eigene im Datenordner (wird mitgesichert).
const PHOTO_MAX_BYTES = 20 * 1024 * 1024;
const PHOTO_MAX_SIDE = 1600;

function uploadDir(): string
{
    return config('data_dir') . DIRECTORY_SEPARATOR . 'photos';
}

function isUploadedPhoto(string $id): bool
{
    return preg_match('/^u-[a-f0-9]{16}$/', $id) === 1;
}

function photoExists(string $id): bool
{
    return in_array($id, BUILTIN_PHOTOS, true) || (isUploadedPhoto($id) && is_file(uploadDir() . "/$id.jpg"));
}

function photoPath(string $id): string
{
    if (isUploadedPhoto($id) && is_file(uploadDir() . "/$id.jpg")) {
        return uploadDir() . "/$id.jpg";
    }
    return APP_DIR . '/assets/photos/' . (in_array($id, BUILTIN_PHOTOS, true) ? $id : BUILTIN_PHOTOS[0]) . '.jpg';
}

function photoUrl(string $id): string
{
    return isUploadedPhoto($id) ? 'photo.php?id=' . $id : 'assets/photos/' . rawurlencode($id) . '.jpg';
}

// id => Name, mitgelieferte zuerst
function allPhotos(): array
{
    $photos = [];
    foreach (BUILTIN_PHOTOS as $id) {
        $photos[$id] = 'Entwurf: ' . ucfirst($id);
    }
    return $photos + (store()->setting('photos') ?? []);
}

// Prüft das Bild und speichert es neu als JPEG. Dabei fallen Kameradaten und GPS-Ort weg.
// Gibt die neue ID zurück oder wirft eine verständliche Meldung.
function saveUploadedPhoto(array $file, string $name): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('Das Hochladen hat nicht geklappt. Bitte eine Datei wählen.');
    }
    if ($file['size'] > PHOTO_MAX_BYTES) {
        throw new InvalidArgumentException('Die Datei ist grösser als 20 MB.');
    }
    $info = @getimagesize($file['tmp_name']);
    $readers = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'];
    if ($info === false || !isset($readers[$info[2]])) {
        throw new InvalidArgumentException('Bitte ein Foto als JPG, PNG oder WebP hochladen (iPhone: nicht HEIC).');
    }
    if ($info[0] < 800 || $info[1] < 450) {
        throw new InvalidArgumentException("Das Foto ist zu klein ({$info[0]} × {$info[1]}). Mindestens 800 × 450 Pixel.");
    }
    if ($info[0] * $info[1] > 60_000_000) {
        throw new InvalidArgumentException('Das Foto hat zu viele Pixel. Bitte vorher verkleinern.');
    }
    $source = @$readers[$info[2]]($file['tmp_name']);
    if (!$source) {
        throw new InvalidArgumentException('Das Foto ist beschädigt.');
    }
    // Hochkant-Fotos richtig drehen
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $angle = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($file['tmp_name'])['Orientation'] ?? 0)] ?? 0;
        if ($angle !== 0) {
            $source = imagerotate($source, $angle, 0);
        }
    }
    $width = imagesx($source);
    $height = imagesy($source);
    $scale = min(1.0, PHOTO_MAX_SIDE / max($width, $height));
    $target = imagecreatetruecolor((int) round($width * $scale), (int) round($height * $scale));
    imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
    imagecopyresampled($target, $source, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);

    if (!is_dir(uploadDir()) && !mkdir(uploadDir(), 0775, true)) {
        throw new RuntimeException('Fotoordner kann nicht angelegt werden.');
    }
    $id = 'u-' . bin2hex(random_bytes(8));
    if (!imagejpeg($target, uploadDir() . "/$id.jpg", 90)) {
        throw new RuntimeException('Foto konnte nicht gespeichert werden.');
    }
    $photos = store()->setting('photos') ?? [];
    $photos[$id] = $name !== '' ? $name : 'Foto vom ' . date('d.m.Y');
    store()->saveSetting('photos', $photos);
    return $id;
}
