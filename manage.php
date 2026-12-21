<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/admin-layout.php';
startSession();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireAdminPost();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'defaults') {
        $quantities = [];
        foreach (activeDesigns() as $id => $d) {
            $quantities[$id] = max(0, min(config('max_cards_per_job'), (int) ($_POST['qty'][$id] ?? 0)));
        }
        $total = array_sum($quantities);
        if ($total % config('cards_per_sheet') !== 0 || $total > config('max_cards_per_job')) {
            redirectWith('manage.php', "Nicht gespeichert: $total Karten ergeben keine vollen Blätter (Fünferschritte).");
        }
        // Nur die Anzahl ändern, die übrigen Felder der Karte bleiben
        $saved = store()->savedDesigns();
        foreach ($quantities as $id => $quantity) {
            $id = str_pad((string) $id, 2, '0', STR_PAD_LEFT);
            store()->saveDesign($id, ['default' => $quantity] + ($saved[$id] ?? []));
        }
        store()->saveSetting('offset', ['dx' => offsetFrom($_POST['dx'] ?? 0), 'dy' => offsetFrom($_POST['dy'] ?? 0)]);
        redirectWith('manage.php', 'Standardwerte gespeichert.');
    }
    if ($action === 'texts') {
        $texts = [];
        foreach (LANGUAGES as $lang => $name) {
            foreach (GLOBAL_FIELDS as $key => [$label, $max]) {
                $value = cleanText($_POST['t'][$lang][$key] ?? '', $max);
                // Leere Felder fallen auf die Vorgabe zurück
                if ($value !== '') {
                    $texts[$lang][$key] = $value;
                }
            }
        }
        store()->saveSetting('texts', $texts);
        redirectWith('manage.php', 'Texte für alle Karten gespeichert.');
    }
}

adminStart('Verwaltung');
$offset = store()->setting('offset') ?? ['dx' => 0, 'dy' => 0];
?>
<main class="wide">
    <h2>Drucker</h2>
    <div class="box">
        <?php $netPrinters = netPrinters(); if ($netPrinters === []): ?>
        <p>Noch kein Drucker freigegeben. Mit einem Drucker im Netz kann man beim Auftrag direkt drucken statt das PDF herunterzuladen.</p>
        <?php else: ?>
        <p>Freigegeben: <?php foreach ($netPrinters as $i => $p): ?><?= $i > 0 ? ', ' : '' ?><strong><?= h($p['name']) ?></strong> (<?= h(printerPaperLabel($p)) ?>)<?php endforeach ?></p>
        <?php endif ?>
        <p><a class="button" href="printer.php">Drucker einrichten</a></p>
    </div>

    <h2>Karten im Set</h2>
    <p class="hint">Texte, Farbe und Foto lassen sich ändern, das Layout bleibt fest. Änderungen gelten auch für Nachdrucke und die Willkommensseiten.</p>
    <div class="grid">
    <?php foreach (designs() as $id => $d): ?>
        <a class="tile link <?= $d['active'] ? '' : 'off' ?>" href="card.php?id=<?= h((string) $id) ?>">
            <img src="<?= h(photoUrl($d['photo'])) ?>" alt="">
            <div class="band" style="background:<?= hex($d['bg']) ?>;color:<?= hex($d['fg']) ?>"><?= h($d['head']) ?></div>
            <div class="name"><?= h($id . ' · ' . $d['title']) ?><?= $d['active'] ? '' : ' (ausgeblendet)' ?></div>
        </a>
    <?php endforeach ?>
    </div>
    <p><a class="button" href="card.php?new=1">Neue Karte gestalten</a> <a class="button plain" href="photos.php">Fotos verwalten</a></p>


    <h2>Standardwerte</h2>
    <form method="post" class="box">
        <?= csrfField() ?><input type="hidden" name="action" value="defaults">
        <p><strong>Vorgeschlagenes Set</strong> <span class="hint">(zusammen ein Vielfaches von <?= (int) config('cards_per_sheet') ?>)</span></p>
        <div class="row">
        <?php foreach (activeDesigns() as $id => $d): ?>
            <label><?= h($id . ' · ' . $d['title']) ?><br><input type="number" min="0" max="<?= (int) config('max_cards_per_job') ?>" name="qty[<?= h((string) $id) ?>]" value="<?= (int) $d['default'] ?>"></label>
        <?php endforeach ?>
        </div>
        <p><strong>Druckerjustierung</strong> <span class="hint">(gilt, solange jemand im eigenen Browser nichts anderes gespeichert hat)</span></p>
        <div class="row">
            <label>seitlich (mm, + nach rechts)<br><input type="number" step="0.1" min="-10" max="10" name="dx" value="<?= h((string) $offset['dx']) ?>"></label>
            <label>Höhe (mm, + nach unten)<br><input type="number" step="0.1" min="-10" max="10" name="dy" value="<?= h((string) $offset['dy']) ?>"></label>
        </div>
        <p><button type="submit">Standardwerte speichern</button></p>
    </form>

    <h2>Statistik je Kartentyp</h2>
    <div class="box"><table>
        <tr><th>Karte</th><th>Gedruckt</th><th>Scans</th><th>Karten gescannt</th><th>Gutscheine eingelöst</th><th>Letzter Scan</th><th>Willkommensseite</th></tr>
        <?php $stats = store()->scanStatistics(); foreach (designs() as $sid => $sd): $sid = (string) $sid; $s = $stats[$sid] ?? ['cards' => 0, 'scans' => 0, 'scanned' => 0, 'redeemed' => 0, 'last' => null]; ?>
            <tr><td><?= h($sid . ' ' . $sd['title']) ?></td><td><?= $s['cards'] ?></td><td><?= $s['scans'] ?></td>
                <td><?= $s['scanned'] ?><?= $s['cards'] ? ' (' . round(100 * $s['scanned'] / $s['cards']) . ' %)' : '' ?></td>
                <td><?= $s['redeemed'] ?></td><td><?= $s['last'] ? h(date('d.m.Y H:i', strtotime($s['last']))) : '–' ?></td>
                <td><?php $dc = draftCount((string) $sid); ?><a href="page.php?id=<?= h($sid) ?>">Bearbeiten</a> · <a href="welcome/<?= h($sid) ?>?preview=1" target="_blank" rel="noopener">Vorschau</a><?= $dc ? ' <span class="tag" style="background:#fff6b8;padding:1px 6px;border-radius:3px;font-size:.8rem">' . $dc . ' Entwurf</span>' : '' ?></td></tr>
        <?php endforeach ?>
    </table>
    <p class="hint">Willkommensseite und Gemeindeangaben (Zeit, Adresse, Kontakt): <?php foreach (LANGUAGES as $lc => $ln): ?><a href="page.php?site=<?= h($lc) ?>"><?= h($ln) ?></a> <?php endforeach ?></p>
    <p class="hint">«Scans» zählt jeden Aufruf der Willkommensadresse, «Karten gescannt» jede Karte nur einmal. Wer die Seite neu lädt, zählt mehrfach.</p></div>

    <h2>Texte auf allen Karten</h2>
    <form method="post">
        <?= csrfField() ?><input type="hidden" name="action" value="texts">
        <div class="columns">
        <?php foreach (LANGUAGES as $lang => $name): $current = texts($lang); ?>
            <fieldset class="box"><legend><?= h($name) ?></legend>
                <?php foreach (GLOBAL_FIELDS as $key => [$label, $max]) { textField("t[$lang][$key]", $label, $current[$key], $max); } ?>
            </fieldset>
        <?php endforeach ?>
        </div>
        <p class="hint">Ein geleertes Feld bekommt wieder den ursprünglichen Text. Der Schriftzug «Gemeinschaft mit Menschen» ist ein Bild und hier nicht änderbar.</p>
        <p><button type="submit">Texte speichern</button></p>
    </form>

    <?php if (!identity()->embedded()): ?><form method="post" action="logout.php"><?= csrfField() ?><p><button type="submit" class="secondary">Abmelden</button></p></form><?php endif ?>
</main>
<?php pageEnd();
