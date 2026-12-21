<?php
declare(strict_types=1);
// Verwaltung: Drucker im Netz suchen oder per IP-Adresse prüfen, einrichten, Papier je Drucker wählen, Testseite drucken.
require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/admin-layout.php';
startSession();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireAdminPost();
    @set_time_limit(180);
    $action = (string) ($_POST['action'] ?? '');
    $printers = netPrinters();
    $id = (string) ($_POST['id'] ?? '');
    $index = null;
    foreach ($printers as $i => $printer) {
        if ($printer['id'] === $id) {
            $index = $i;
        }
    }

    try {
        switch ($action) {
            case 'probe':
            case 'scan':
                $address = trim((string) ($_POST['address'] ?? ''));
                if ($action === 'probe' && !str_contains($address, '/') && !str_contains($address, '*')) {
                    $answer = probePrinter($address);
                    $found = [['uri' => $answer['uri'], 'model' => (string) ($answer['attributes']['printer-make-and-model'][0] ?? ''),
                        'location' => (string) ($answer['attributes']['printer-location'][0] ?? '')]];
                } else {
                    $networks = $action === 'probe' ? [$address] : printerNetworks();
                    if ($networks === []) {
                        throw new IppError('Das eigene Netz des Servers ist nicht bekannt. Gib die IP-Adresse des Druckers ein.');
                    }
                    $found = discoverPrinters($networks);
                }
                // Mehrere Adressen nacheinander prüfen: die Treffer sammeln sich, bis man sie freigibt
                $keep = $action === 'probe' && !isset($networks) ? ($_SESSION['printer_found']['items'] ?? []) : [];
                $found = array_values(array_column(array_merge($keep, $found), null, 'uri'));
                $_SESSION['printer_found'] = ['at' => date('c'), 'networks' => $networks ?? [], 'items' => $found];
                redirectWith('printer.php', $found === [] ? 'Kein Drucker gefunden' . (isset($networks) ? ' (' . implode(', ', $networks) . ')' : '') . '. Ist IPP am Drucker eingeschaltet? Sonst die IP-Adresse eingeben.'
                    : count($found) . ' Drucker gefunden. Wähle aus, welche du freigeben willst.');
            case 'add':
                // Einen oder mehrere gefundene Drucker freigeben
                $uris = array_map('strval', (array) ($_POST['uris'] ?? []));
                $offered = array_column($_SESSION['printer_found']['items'] ?? [], 'uri');
                $uris = array_values(array_intersect($uris, $offered));
                if ($uris === []) {
                    redirectWith('printer.php', 'Wähle mindestens einen gefundenen Drucker aus.');
                }
                $names = [];
                foreach ($uris as $uri) {
                    $answer = probePrinter($uri);
                    $index = null;
                    $existing = [];
                    foreach ($printers as $i => $printer) {
                        if (strcasecmp($printer['uri'], $answer['uri']) === 0) {
                            [$existing, $index] = [$printer, $i];
                        }
                    }
                    $printer = printerFromAnswer($answer['uri'], $answer['attributes'], $existing === [] ? [] : array_diff_key($existing, ['model' => 1, 'location' => 1]));
                    $index === null ? $printers[] = $printer : $printers[$index] = $printer;
                    $names[] = "«{$printer['name']}» (Papier: " . printerPaperLabel($printer) . ')';
                }
                saveNetPrinters($printers);
                $_SESSION['printer_found']['items'] = array_values(array_filter($_SESSION['printer_found']['items'], static fn (array $f): bool => !in_array($f['uri'], $uris, true)));
                redirectWith('printer.php', 'Freigegeben: ' . implode(', ', $names) . '. Beim Auftrag kann man jetzt direkt darauf drucken.');
        }

        if ($action === 'notify') {
            [$emails, $invalid] = parseEmails((string) ($_POST['emails'] ?? ''));
            if ($invalid !== []) {
                redirectWith('printer.php', 'Nicht gespeichert, ungültige Adresse: ' . implode(', ', array_slice($invalid, 0, 3)));
            }
            $subject = mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) ($_POST['subject'] ?? ''))), 0, 200);
            $text = mb_substr(str_replace("\r\n", "\n", trim((string) ($_POST['text'] ?? ''))), 0, 5000);
            store()->saveSetting('print_notify', ['emails' => $emails,
                'subject' => $subject === PRINT_NOTIFY_SUBJECT ? '' : $subject, 'text' => $text === trim(PRINT_NOTIFY_TEXT) ? '' : $text]);
            redirectWith('printer.php', 'E-Mail bei Druckaufträgen gespeichert.');
        }
        if ($index === null) {
            redirectWith('printer.php', 'Diesen Drucker gibt es nicht mehr.');
        }
        $printer = $printers[$index];
        switch ($action) {
            case 'save':
                $printer['name'] = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80) ?: $printer['model'];
                foreach (['media_type', 'media_source', 'media'] as $key) {
                    $printer[$key] = mb_substr(trim((string) ($_POST[$key] ?? $printer[$key])), 0, 100);
                }
                // Eigener Papiername, genau wie er am Drucker heisst (z. B. «Schweres Hochglanzpapier (gestrichen)»)
                $typed = mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) ($_POST['media_type_name'] ?? ''))), 0, 100);
                if ($typed !== '') {
                    $printer['media_type'] = $typed;
                }
                $xerox = (string) ($_POST['xerox_media_type'] ?? '');
                $printer['xerox_media_type'] = in_array($xerox, Ipp::XEROX_MEDIA_TYPES, true) ? $xerox : '';
                if (isset($_POST['custom_names'])) {
                    $printer['custom_names'] = printerCustomNames((array) $_POST['custom_names']);
                }
                $sides = (string) ($_POST['sides'] ?? '');
                $printer['sides'] = in_array($sides, PRINTER_SIDES, true) ? $sides : 'two-sided-long-edge';
                $printers[$index] = $printer;
                saveNetPrinters($printers);
                redirectWith('printer.php', "«{$printer['name']}» gespeichert.");
            case 'check':
                $printers[$index] = printerFromAnswer($printer['uri'], (new Ipp($printer['uri']))->printerAttributes(), $printer);
                saveNetPrinters($printers);
                redirectWith('printer.php', "«{$printer['name']}» hat geantwortet.");
            case 'test':
                $pdf = (new PdfBuilder(store(), config('base_url')))->testPage(printOffset('dx'), printOffset('dy'));
                $result = (new Ipp($printer['uri']))->printPdf($pdf, 'Kontaktkarten Testseite', identity()->actor(), printerOptions($printer));
                redirectWith('printer.php', 'Testseite an «' . $printer['name'] . '» geschickt' . (isset($result['job-id'][0]) ? ' (Druckauftrag ' . (int) $result['job-id'][0] . ')' : '') . '.');
            case 'default':
                unset($printers[$index]);
                array_unshift($printers, $printer);
                saveNetPrinters($printers);
                redirectWith('printer.php', "«{$printer['name']}» ist jetzt der Standard.");
            case 'remove':
                unset($printers[$index]);
                saveNetPrinters($printers);
                redirectWith('printer.php', "Freigabe für «{$printer['name']}» aufgehoben." . ($printers === [] ? ' Es gibt nur noch den Download.' : ''));
        }
    } catch (IppError $e) {
        redirectWith('printer.php', $e->getMessage());
    }
    redirectWith('printer.php', 'Unbekannte Aktion.');
}

adminStart('Drucker');
$printers = netPrinters();
$found = $_SESSION['printer_found']['items'] ?? [];
$known = array_map('strtolower', array_column($printers, 'uri'));

// Auswahlliste: Werte des Druckers, der gespeicherte Wert bleibt auch dann wählbar, wenn er fehlt
function printerSelect(string $name, array $values, string $current, string $empty, ?callable $label = null): void
{
    $label ??= Ipp::label(...);
    if ($current !== '' && !in_array($current, $values, true)) {
        array_unshift($values, $current);
    }
    echo '<select name="' . h($name) . '"><option value="">' . h($empty) . '</option>';
    foreach (array_unique(array_map('strval', $values)) as $value) {
        echo '<option value="' . h($value) . '"' . ($value === $current ? ' selected' : '') . '>' . h($label($value)) . '</option>';
    }
    echo '</select>';
}
?>
<main class="wide">
    <p class="hint">Freigegebene Drucker stehen beim Auftrag zur Verfügung («Auf dem Drucker drucken»). Der Server muss den Drucker im Netz erreichen
        (IPP, Port 631; am Drucker eingeschaltet). Ohne Drucker gibt es nur den Download.</p>

    <h2>Drucker hinzufügen</h2>
    <form method="post" class="box">
        <?= csrfField() ?>
        <label class="field"><span>IP-Adresse oder Name des Druckers</span>
            <input name="address" maxlength="200" placeholder="10.10.10.20" autocomplete="off"></label>
        <p>
            <button type="submit" name="action" value="probe">Prüfen</button>
            <button type="submit" name="action" value="scan" class="secondary" formnovalidate>Im Netz suchen</button>
        </p>
        <p class="hint">Mit der IP-Adresse geht es am schnellsten. «Im Netz suchen» fragt alle Geräte im Netz des Servers an
            (<?= h(implode(', ', printerNetworks()) ?: 'Netz unbekannt') ?>) und dauert einige Sekunden.
            Ein anderes Netz durchsuchen: Bereich wie <code>10.10.10.0/24</code> eingeben und «Prüfen».</p>
    </form>
    <?php if ($found !== []): ?>
    <form method="post" class="box">
        <?= csrfField() ?>
        <h3 style="margin-top:0">Gefundene Drucker</h3>
        <table>
        <tr><th></th><th>Adresse</th><th>Modell</th><th>Standort</th></tr>
        <?php foreach ($found as $item): $done = in_array(strtolower($item['uri']), $known, true); ?>
        <tr><td><?php if ($done): ?>✓<?php else: ?><input type="checkbox" name="uris[]" value="<?= h($item['uri']) ?>" checked aria-label="Freigeben"><?php endif ?></td>
            <td><code><?= h($item['uri']) ?></code></td><td><?= h($item['model'] ?: '–') ?><?= $done ? ' <span class="hint">(schon freigegeben)</span>' : '' ?></td><td><?= h($item['location'] ?: '–') ?></td></tr>
        <?php endforeach ?>
        </table>
        <p><button type="submit" name="action" value="add">Ausgewählte Drucker freigeben</button></p>
        <p class="hint">Freigegebene Drucker stehen allen zur Verfügung, die Karten drucken dürfen. Papier und Doppelseitig legst du danach unten je Drucker fest.</p>
    </form>
    <?php endif ?>

    <h2>Freigegebene Drucker</h2>
    <?php if ($printers === []): ?><p class="hint">Noch kein Drucker freigegeben. Oben IP-Adresse eingeben und «Prüfen» oder «Im Netz suchen».</p><?php endif ?>
    <?php foreach ($printers as $i => $printer):
        $attributes = $printer['attributes'];
        $first = static fn (string $name): string => (string) ($attributes[$name][0] ?? '');
        $simple = printerSimple($attributes);
        $xerox = $printer['xerox_media_type'] !== '' || ($simple && stripos($printer['model'], 'xerox') !== false); ?>
    <form method="post" class="box">
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= h($printer['id']) ?>">
        <h3 style="margin-top:0"><?= h($printer['name']) ?><?= $i === 0 && count($printers) > 1 ? ' · Standard' : '' ?></h3>
        <p class="hint"><?= h($printer['model'] ?: 'Modell unbekannt') ?> · <code><?= h($printer['uri']) ?></code>
            <?= $printer['location'] !== '' ? ' · ' . h($printer['location']) : '' ?>
            <?= in_array('application/pdf', $attributes['document-format-supported'] ?? [], true) || $attributes === [] ? '' : ' · <strong>nimmt kein PDF an</strong>' ?>
            <?= $printer['checked_at'] !== '' ? ' · geprüft ' . h(date('d.m.Y H:i', strtotime($printer['checked_at']))) : '' ?></p>
        <div class="row">
            <label>Anzeigename (sehen die Mitarbeiter)<br><input name="name" maxlength="80" value="<?= h($printer['name']) ?>" placeholder="z. B. Drucker Sekretariat"></label>
            <?php if ($xerox): ?>
            <label>Papier<br><?php printerSelect('xerox_media_type', Ipp::XEROX_MEDIA_TYPES, $printer['xerox_media_type'], 'Wie am Drucker eingestellt', static fn (string $type): string => printerXeroxLabel($printer, $type)); ?></label>
            <?php elseif ($simple): ?>
            <label>Papier<br><?php printerSelect('media', $attributes['media-supported'] ?? [], $printer['media'], 'Wie am Drucker eingestellt'); ?></label>
            <?php else: ?>
            <label>Papier<br><?php printerSelect('media_type', $attributes['media-type-supported'] ?? [], $printer['media_type'], 'Wie am Drucker eingestellt'); ?></label>
            <label>oder Papiername<br><input name="media_type_name" maxlength="100" placeholder="<?= h(PRINTER_PAPER) ?>"></label>
            <label>Fach<br><?php printerSelect('media_source', $attributes['media-source-supported'] ?? [], $printer['media_source'], 'Automatisch'); ?></label>
            <?php endif ?>
            <label>Doppelseitig<br><select name="sides">
                <?php foreach (PRINTER_SIDES as $side): ?>
                    <option value="<?= h($side) ?>"<?= $side === $printer['sides'] ? ' selected' : '' ?>><?= h(Ipp::label($side)) ?></option>
                <?php endforeach ?></select></label>
        </div>
        <?php if ($xerox): ?>
        <details<?= $printer['custom_names'] !== [] ? ' open' : '' ?>>
            <summary>Eigene Papiernamen (Custom1 bis Custom7)</summary>
            <p class="hint">Am Xerox heissen diese Sorten «Benutzerdefiniert 1» bis «Benutzerdefiniert 7» und lassen sich dort umbenennen.
                Trag hier denselben Namen ein, dann steht er in der Liste und beim Auftrag, z. B. «A4, Hochglanz 120G (Custom1)».</p>
            <div class="row">
            <?php foreach (XEROX_CUSTOM_TYPES as $type): ?>
                <label><?= h($type) ?><br><input name="custom_names[<?= h($type) ?>]" maxlength="60" value="<?= h($printer['custom_names'][$type] ?? '') ?>"></label>
            <?php endforeach ?>
            </div>
        </details>
        <p class="hint">Dieser Xerox meldet die Papiersorten nicht über IPP. Die Papiersorte geht darum im Druckauftrag mit (Xerox-Druckkopf).
            Liegt in keinem Fach dieses Papier, hält der Drucker an und verlangt es.</p>
        <?php endif ?>
        <p class="hint">Die Karten brauchen <?= h(PRINTER_PAPER) ?> und «Beidseitig, lange Kante».</p>
        <p>
            <button type="submit" name="action" value="save">Speichern</button>
            <button type="submit" name="action" value="test" class="secondary">Testseite drucken</button>
            <button type="submit" name="action" value="check" class="secondary">Neu prüfen</button>
            <?php if ($i > 0): ?><button type="submit" name="action" value="default" class="secondary">Als Standard</button><?php endif ?>
            <button type="submit" name="action" value="remove" class="secondary">Freigabe aufheben</button>
        </p>
    </form>
    <?php endforeach ?>
    <h2>E-Mail «Druckaufträge warten»</h2>
    <?php $notify = printNotifySettings(); [$recipients, $recipientError] = printNotifyRecipients(); ?>
    <form method="post" class="box">
        <?= csrfField() ?>
        <p>Geht beim Drucken auf einem Drucker im Netz hinaus und danach <strong>täglich ab <?= PRINT_NOTIFY_HOUR ?> Uhr</strong>, solange noch Aufträge im Drucker liegen.</p>
        <p><strong>Empfänger:</strong>
            <?= $recipients === [] ? 'niemand' : h(implode(', ', array_map(static fn (array $r): string => $r['name'] === $r['email'] ? $r['email'] : "{$r['name']} <{$r['email']}>", $recipients))) ?></p>
        <?php if ($recipientError !== null): ?><div class="warn"><?= h($recipientError) ?></div><?php endif ?>
        <p class="hint"><?= config('mode') === 'plugin'
            ? 'Alle mit dem Recht «Karten, Texte und Fotos verwalten» in easychurch, auch über Sonderrechte. Der Versand läuft über die E-Mail-Einstellungen von easychurch.'
            : 'Eigenständig gibt es keine Konten: Trag die Adressen unten ein. Der Versand läuft über PHP mail() des Servers.' ?></p>
        <label class="field"><span><?= config('mode') === 'plugin' ? 'Weitere Empfänger' : 'Empfänger' ?> (je Zeile eine Adresse, höchstens 10)</span>
            <textarea name="emails" rows="2" placeholder="sekretariat@example.ch"><?= h(implode("\n", $notify['emails'])) ?></textarea></label>
        <label class="field"><span>Betreff</span><input name="subject" maxlength="200" value="<?= h($notify['subject']) ?>"></label>
        <label class="field"><span>Text</span><textarea name="text" rows="12"><?= h($notify['text']) ?></textarea></label>
        <p class="hint">Platzhalter: <code>{liste}</code> wartende Aufträge (je Zeile Auftrag, Karten, Blätter, wer, wann, Drucker, Papier, Druckauftrag),
            <code>{anzahl}</code> Anzahl Aufträge, <code>{warteschlange}</code> Adresse der Warteschlange, <code>{datum}</code> heute.
            Leeren und speichern stellt den Vorschlag wieder her.</p>
        <p><button type="submit" name="action" value="notify">Speichern</button></p>
    </form>
    <p><a href="manage.php">Zurück zur Verwaltung</a></p>
</main>
<?php pageEnd();
