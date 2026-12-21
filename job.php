<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
startSession();
requireRight('view');

$job = store()->job((int) ($_GET['id'] ?? 0));
// Eigenständig ist das nur ein Schutz vor Verwechslungen, keine Anmeldung. Im Portal zählt das Konto.
if (!ownsJob($job)) {
    http_response_code(404);
    pageStart('Nicht gefunden');
    echo '<main class="narrow"><p>Diesen Auftrag gibt es für deinen Benutzernamen nicht.</p><p><a href="index.php">Zur Startseite</a></p></main>';
    pageEnd();
    exit;
}
$again = $job['downloads'] > 0;
$sheets = (int) ceil(count($job['cards']) / config('cards_per_sheet'));

$printers = netPrinters();
$printer = $printers[0] ?? null;
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

pageStart('Kontaktkarten – Auftrag ' . $job['id']);
?>
<header><h1>Deine Karten · Auftrag <?= (int) $job['id'] ?></h1></header>
<?php if ($flash !== null): ?><div class="flash" role="status"><?= h($flash) ?></div><?php endif ?>
<main class="narrow">
    <p><strong><?= count($job['cards']) ?> Karten</strong> auf <?= $sheets ?> A4-Blatt/Blättern für <?= h($job['username']) ?>.</p>
    <form method="post" action="download.php" class="box">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
        <input type="hidden" name="id" value="<?= (int) $job['id'] ?>">
        <?php if ($again): ?>
        <div class="warn">
            <strong>Dieses PDF wurde schon <?= (int) $job['downloads'] ?>× geladen.</strong>
            <p>Drucke es nur nochmals, wenn die Karten verloren gegangen sind, ein Schnittfehler passiert ist oder du sie noch nicht abgegeben hast.
               Nie doppelt ausdrucken: Jeder Gutschein muss einmalig und gültig bleiben.</p>
            <label><input type="checkbox" name="confirm" value="1" required> Ich habe das gelesen und drucke keine Karte doppelt.</label>
        </div>
        <?php endif ?>
        <p><button type="submit">PDF herunterladen</button>
        <?php if ($printer !== null): ?>
            <button type="submit" formaction="printjob.php" class="secondary">Auf dem Drucker drucken</button>
            <?php if (count($printers) > 1): ?>
            <select name="printer" aria-label="Drucker">
                <?php foreach ($printers as $item): ?><option value="<?= h($item['id']) ?>"><?= h($item['name']) ?> – <?= h(printerPaperLabel($item)) ?></option><?php endforeach ?>
            </select>
            <?php else: ?><input type="hidden" name="printer" value="<?= h($printer['id']) ?>"><?php endif ?>
        <?php endif ?></p>
        <?php if ($printer !== null): ?>
        <p class="hint">«Auf dem Drucker drucken» schickt die Blätter direkt an <?= count($printers) > 1 ? 'den gewählten Drucker' : '«' . h($printer['name']) . '», Papier: ' . h(printerPaperLabel($printer)) ?>, 100 %. Einmal drücken genügt. <a href="printqueue.php">Meine Druckaufträge</a></p>
        <?php endif ?>
        <p class="hint">Drucken mit «Tatsächliche Grösse» (100 %), doppelseitig, Spiegeln an der langen Kante. Papier 250–300 g/m².</p>
        <p class="hint"><strong>Schneiden</strong> mit der Aussenseite (farbig) nach oben: 1. Waagrecht an jedem Strich im seitlichen Rand, der schmale Streifen dazwischen fällt weg. 2. Die fünf Streifen aufeinanderlegen und links und rechts so schneiden, dass die kleinen Quadrate oben und unten gerade ganz wegfallen. 3. In der Mitte falzen.</p>
    </form>
    <div class="box"><h2 style="margin-top:0">Kartennummern</h2>
        <p class="hint"><?php foreach ($job['cards'] as $card): ?><?= h($card['number']) ?><br><?php endforeach ?></p></div>
    <p><a href="index.php">Zur Startseite</a></p>
</main>
<?php pageEnd();
