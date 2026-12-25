<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/admin-layout.php';
startSession();

$designs = designs();
$isNew = isset($_GET['new']);
if ($isNew) {
    $id = sprintf('%02d', $designs ? max(array_map('intval', array_keys($designs))) + 1 : 1);
    $d = ['lang' => 'de', 'scheme' => 'blue', 'photo' => BUILTIN_PHOTOS[0], 'focus' => '0.3', 'big' => false, 'active' => true,
        'title' => '', 'head' => '', 'label' => '', 'text' => '', 'next' => 'Sonntag, 9:45 Uhr. Deinen Gutschein findest du rechts.', 'verse' => '', 'ref' => ''];
} else {
    $id = (string) ($_GET['id'] ?? '');
    $d = $designs[$id] ?? null;
}

$error = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireAdminPost();
    if ($d === null || (int) $id > 99) {
        http_response_code(404);
        exit('Diese Karte gibt es nicht.');
    }
    foreach (CARD_FIELDS as $key => [$label, $max]) {
        $d[$key] = cleanText($_POST[$key] ?? '', $max);
    }
    $d['lang'] = isset(LANGUAGES[$_POST['lang'] ?? '']) ? $_POST['lang'] : 'de';
    $d['scheme'] = isset(SCHEMES[$_POST['scheme'] ?? '']) ? $_POST['scheme'] : 'blue';
    $d['focus'] = isset(PHOTO_FOCUS[$_POST['focus'] ?? '']) ? (string) $_POST['focus'] : '0.3';
    $d['photo'] = photoExists((string) ($_POST['photo'] ?? '')) ? (string) $_POST['photo'] : $d['photo'];
    $redirect = trim((string) ($_POST['redirect'] ?? ''));
    $d['redirect'] = cleanRedirect($redirect);
    $d['big'] = isset($_POST['big']);
    $d['active'] = isset($_POST['active']);

    $missing = array_filter(array_keys(CARD_FIELDS), static fn (string $key): bool => $d[$key] === '');
    if ($redirect !== '' && $d['redirect'] === '') {
        $error = 'Die Weiterleitung muss eine vollständige Adresse sein, die mit https:// beginnt.';
    } elseif ($missing) {
        $error = 'Bitte noch ausfüllen: ' . implode(', ', array_map(static fn (string $key): string => CARD_FIELDS[$key][0], $missing));
    } elseif (($_POST['action'] ?? '') === 'preview') {
        // Vorschau mit Nummer 0000: wird nie vergeben und verbraucht nichts
        $preview = array_merge($d, SCHEMES[$d['scheme']]);
        $number = date('Y') . '-' . $id . '-0000';
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="vorschau-' . $id . '.pdf"');
        echo (new PdfBuilder(store(), config('base_url'), [$id => $preview]))
            ->cards([['number' => $number, 'design' => $id]], printOffset('dx'), printOffset('dy'), 'VORSCHAU – nicht verteilen');
        exit;
    } else {
        $fields = array_intersect_key($d, array_flip([...array_keys(CARD_FIELDS), 'lang', 'scheme', 'focus', 'photo', 'big', 'active', 'redirect']));
        $saved = store()->savedDesigns()[$id] ?? [];
        store()->saveDesign($id, $fields + $saved);
        redirectWith('card.php?id=' . $id, $isNew ? "Neue Karte $id angelegt. Die Anzahl im vorgeschlagenen Set stellst du in der Verwaltung ein." : 'Gespeichert.');
    }
}

adminStart($isNew ? 'Neue Karte ' . $id : 'Karte ' . $id);
if ($d === null) {
    echo '<main class="narrow"><p>Diese Karte gibt es nicht.</p></main>';
    pageEnd();
    exit;
}
?>
<main class="narrow">
    <?php if ($error): ?><div class="warn" role="alert"><?= h($error) ?></div><?php endif ?>
    <form method="post">
        <?= csrfField() ?>
        <div class="box">
            <p><label><strong>Weiterleitung nach dem Scan</strong><br><input type="url" name="redirect" maxlength="300" value="<?= h((string) ($d['redirect'] ?? '')) ?>" placeholder="https://www.pfimi-sg.ch/welcome-<?= h($id) ?>"></label><br>
            <span class="hint"><a href="page.php?id=<?= h($id) ?>">Texte der Willkommensseite bearbeiten</a> · <a href="welcome/<?= h($id) ?>?preview=1" target="_blank" rel="noopener">Vorschau</a><br>Wer den QR-Code dieser Karte scannt, kommt hierhin. Der Scan wird vorher gezählt. Leer: einfache Willkommensseite dieser App. Gilt auch für schon gedruckte Karten.</span></p>
            <?php foreach (CARD_FIELDS as $key => [$label, $max]) { textField($key, $label, (string) $d[$key], $max); } ?>
            <div class="row">
                <label>Sprache<br><select name="lang"><?php foreach (LANGUAGES as $key => $name): ?><option value="<?= h($key) ?>" <?= $d['lang'] === $key ? 'selected' : '' ?>><?= h($name) ?></option><?php endforeach ?></select></label>
                <label>Farbe<br><select name="scheme"><?php foreach (SCHEMES as $key => $scheme): ?><option value="<?= h($key) ?>" <?= $d['scheme'] === $key ? 'selected' : '' ?>><?= h($scheme['name']) ?></option><?php endforeach ?></select></label>
                <label>Bildausschnitt<br><select name="focus"><?php foreach (PHOTO_FOCUS as $key => $name): ?><option value="<?= h((string) $key) ?>" <?= (string) $d['focus'] === (string) $key ? 'selected' : '' ?>><?= h($name) ?></option><?php endforeach ?></select></label>
            </div>
            <p><label><input type="checkbox" name="big" <?= $d['big'] ? 'checked' : '' ?>> Grössere Schrift im Innentext (z. B. für Senioren)</label><br>
               <label><input type="checkbox" name="active" <?= $d['active'] ? 'checked' : '' ?>> Zum Drucken anbieten</label></p>
        </div>

        <h2>Foto</h2>
        <div class="grid small">
        <?php foreach (allPhotos() as $photo => $name): ?>
            <label class="pick"><input type="radio" name="photo" value="<?= h($photo) ?>" <?= $d['photo'] === $photo ? 'checked' : '' ?>>
                <img src="<?= h(photoUrl($photo)) ?>" alt=""><span><?= h($name) ?></span></label>
        <?php endforeach ?>
        </div>
        <p><a href="photos.php">Eigenes Foto hochladen</a> <span class="hint">(vorher speichern)</span></p>

        <p class="row">
            <button type="submit" name="action" value="save">Speichern</button>
            <button type="submit" name="action" value="preview" class="secondary" formtarget="_blank">Vorschau als PDF</button>
        </p>
        <p class="hint">Prüfe lange Texte in der Vorschau: Das Layout ist fest, zu viel Text läuft in den nächsten Bereich.</p>
    </form>
</main>
<?php pageEnd();
