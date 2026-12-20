<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/admin-layout.php';
startSession();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireAdminPost();
    if (($_POST['consent'] ?? '') !== '1') {
        redirectWith('photos.php', 'Nicht hochgeladen: Bitte die Zustimmung der abgebildeten Personen bestätigen.');
    }
    try {
        saveUploadedPhoto($_FILES['photo'] ?? [], cleanText($_POST['name'] ?? '', 40));
    } catch (InvalidArgumentException $e) {
        redirectWith('photos.php', 'Nicht hochgeladen: ' . $e->getMessage());
    }
    redirectWith('photos.php', 'Foto gespeichert. Du kannst es jetzt bei einer Karte auswählen.');
}

adminStart('Fotos');
?>
<main class="narrow">
    <form method="post" enctype="multipart/form-data" class="box">
        <?= csrfField() ?>
        <label class="field"><span>Foto (JPG, PNG oder WebP, am besten quer, mindestens 800 × 450)</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label>
        <label class="field"><span>Name</span><input name="name" maxlength="40" placeholder="z. B. Welcome Team am Eingang"></label>
        <p><label><input type="checkbox" name="consent" value="1" required> Alle erkennbaren Personen haben zugestimmt, dass das Foto gedruckt, verteilt und im Internet gezeigt wird (bei Kindern die Eltern).</label></p>
        <button type="submit">Hochladen</button>
        <p class="hint">Aufnahmeort und Kameradaten werden beim Speichern entfernt.</p>
    </form>
    <h2>Vorhandene Fotos</h2>
    <div class="grid small">
    <?php foreach (allPhotos() as $photo => $name): ?>
        <figure class="pick"><img src="<?= h(photoUrl($photo)) ?>" alt=""><figcaption><?= h($name) ?></figcaption></figure>
    <?php endforeach ?>
    </div>
</main>
<?php pageEnd();
