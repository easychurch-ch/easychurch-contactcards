<?php
declare(strict_types=1);
// Verwaltung: Netzwerkdrucker (IPP) einrichten, Papierarten vom Drucker abfragen, Testseite drucken.
require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/admin-layout.php';
startSession();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireAdminPost();
    $action = (string) ($_POST['action'] ?? '');
    $settings = printerSettings();
    $uri = trim((string) ($_POST['uri'] ?? $settings['uri']));
    if ($uri !== '' && !preg_match('#^ipps?://#i', $uri)) {
        $uri = 'ipp://' . $uri;
    }
    $settings['uri'] = mb_substr($uri, 0, 200);
    foreach (['media_type', 'media_source', 'media'] as $key) {
        $settings[$key] = mb_substr(trim((string) ($_POST[$key] ?? $settings[$key])), 0, 100);
    }
    $sides = (string) ($_POST['sides'] ?? $settings['sides']);
    $xerox = (string) ($_POST['xerox_media_type'] ?? $settings['xerox_media_type']);
    $settings['xerox_media_type'] = in_array($xerox, Ipp::XEROX_MEDIA_TYPES, true) ? $xerox : '';
    $settings['sides'] = in_array($sides, ['two-sided-long-edge', 'two-sided-short-edge', 'one-sided'], true) ? $sides : 'two-sided-long-edge';

    try {
        if ($settings['uri'] !== '') {
            new Ipp($settings['uri']);
        }
    } catch (IppError $e) {
        redirectWith('printer.php', 'Nicht gespeichert: ' . $e->getMessage());
    }
    store()->saveSetting('printer', $settings);

    if ($action === 'check' || $action === 'test') {
        try {
            $ipp = new Ipp($settings['uri']);
            if ($action === 'check') {
                store()->saveSetting('printer_caps', ['at' => date('c'), 'attributes' => $ipp->printerAttributes()]);
                redirectWith('printer.php', 'Der Drucker hat geantwortet. Wähle unten Papierart und Fach.');
            }
            $pdf = (new PdfBuilder(store(), config('base_url')))->testPage(printOffset('dx'), printOffset('dy'));
            $result = $ipp->printPdf($pdf, 'Kontaktkarten Testseite', identity()->actor(), printerOptions($settings));
            redirectWith('printer.php', 'Testseite geschickt' . (isset($result['job-id'][0]) ? ' (Druckauftrag ' . (int) $result['job-id'][0] . ')' : '') . '.');
        } catch (IppError $e) {
            redirectWith('printer.php', $e->getMessage());
        }
    }
    redirectWith('printer.php', $settings['uri'] === '' ? 'Drucker entfernt. Es gibt nur noch den Download.' : 'Drucker gespeichert.');
}

adminStart('Drucker');
$settings = printerSettings();
$caps = store()->setting('printer_caps');
$attributes = $caps['attributes'] ?? [];
$first = static fn (string $name): string => (string) ($attributes[$name][0] ?? '');
// Ohne media-type/media-col (ältere Geräte) lässt sich nur die Papiergrösse wählen, nicht die Papiersorte
$simple = $attributes !== [] && !isset($attributes['media-type-supported']) && !isset($attributes['media-col-supported']);

// Auswahlliste: Werte des Druckers, der gespeicherte Wert bleibt auch dann wählbar, wenn er fehlt
function printerSelect(string $name, array $values, string $current, string $empty): void
{
    if ($current !== '' && !in_array($current, $values, true)) {
        array_unshift($values, $current);
    }
    echo '<select name="' . h($name) . '"><option value="">' . h($empty) . '</option>';
    foreach (array_unique($values) as $value) {
        $value = (string) $value;
        echo '<option value="' . h($value) . '"' . ($value === $current ? ' selected' : '') . '>' . h(Ipp::label($value)) . '</option>';
    }
    echo '</select>';
}
?>
<main class="wide">
    <p class="hint">Mit einem Drucker im Netz erscheint beim Auftrag der Knopf «Auf dem Drucker drucken». Der Server muss den Drucker erreichen (IPP, Port 631).
        Ohne Drucker gibt es nur den Download.</p>
    <form method="post" class="box">
        <?= csrfField() ?>
        <label class="field"><span>Adresse des Druckers</span>
            <input name="uri" maxlength="200" value="<?= h($settings['uri']) ?>" placeholder="ipp://10.10.10.20/ipp/print"></label>
        <p class="hint">Bei Xerox meist <code>ipp://&lt;Adresse&gt;/ipp/print</code>. IPP muss am Drucker eingeschaltet sein. Leer lassen und speichern entfernt den Drucker.</p>

        <div class="row">
            <?php if ($simple): ?>
            <label>Papier<br><?php printerSelect('media', $attributes['media-supported'] ?? [], $settings['media'], 'Wie am Drucker eingestellt'); ?></label>
            <?php else: ?>
            <label>Papierart<br><?php printerSelect('media_type', $attributes['media-type-supported'] ?? [], $settings['media_type'], 'Wie am Drucker eingestellt'); ?></label>
            <label>Fach<br><?php printerSelect('media_source', $attributes['media-source-supported'] ?? [], $settings['media_source'], 'Automatisch'); ?></label>
            <?php endif ?>
            <label>Doppelseitig<br><select name="sides">
                <?php foreach (['two-sided-long-edge', 'two-sided-short-edge', 'one-sided'] as $side): ?>
                    <option value="<?= h($side) ?>"<?= $side === $settings['sides'] ? ' selected' : '' ?>><?= h(Ipp::label($side)) ?></option>
                <?php endforeach ?></select></label>
        </div>
        <div class="row">
            <label>Xerox-Papiersorte (Druckkopf)<br><select name="xerox_media_type"><option value="">Keine</option>
                <?php foreach (Ipp::XEROX_MEDIA_TYPES as $type): ?>
                    <option value="<?= h($type) ?>"<?= $type === $settings['xerox_media_type'] ? ' selected' : '' ?>><?= h($type) ?></option>
                <?php endforeach ?></select></label>
        </div>
        <p class="hint">Nur für Xerox WorkCentre/AltaLink, die die Papiersorte nicht über IPP anbieten (z. B. WorkCentre 7556). «HeavyGlossy» entspricht
            schwerem Hochglanzpapier. Am Drucker muss ein Fach mit dieser Papiersorte belegt sein, sonst hält der Drucker an und verlangt das Papier.</p>
        <p class="hint">Die Karten brauchen «Beidseitig, lange Kante». Die Papierart (z. B. schweres Hochglanzpapier, gestrichen) muss am Drucker auch für das Fach eingestellt sein.</p>
        <p>
            <button type="submit" name="action" value="save">Speichern</button>
            <button type="submit" name="action" value="check" class="secondary">Drucker prüfen</button>
            <?php if ($settings['uri'] !== ''): ?><button type="submit" name="action" value="test" class="secondary">Testseite drucken</button><?php endif ?>
        </p>
    </form>

    <?php if ($attributes !== []): ?>
    <h2>Antwort des Druckers</h2>
    <div class="box"><table>
        <tr><th>Geprüft</th><td><?= h(date('d.m.Y H:i', strtotime((string) $caps['at']))) ?></td></tr>
        <tr><th>Modell</th><td><?= h($first('printer-make-and-model')) ?></td></tr>
        <tr><th>Standort</th><td><?= h($first('printer-location') ?: $first('printer-info')) ?></td></tr>
        <tr><th>Zustand</th><td><?= h(match ((int) $first('printer-state')) { 3 => 'Bereit', 4 => 'Druckt', 5 => 'Angehalten', default => '–' }) ?> <?= h($first('printer-state-message')) ?></td></tr>
        <tr><th>PDF direkt</th><td><?= in_array('application/pdf', $attributes['document-format-supported'] ?? [], true) ? 'Ja' : '<strong>Nein</strong> – dieser Drucker nimmt kein PDF an' ?></td></tr>
        <tr><th>Papierarten</th><td><?= h(implode(', ', array_map('strval', $attributes['media-type-supported'] ?? [])) ?: '–') ?></td></tr>
        <tr><th>Fächer</th><td><?= h(implode(', ', array_map('strval', $attributes['media-source-supported'] ?? [])) ?: '–') ?></td></tr>
    </table></div>
    <?php endif ?>
    <p><a href="manage.php">Zurück zur Verwaltung</a></p>
</main>
<?php pageEnd();
