<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/preview.php';
startSession();

requireRight('view');
$username = printerName((string) ($_GET['user'] ?? $_COOKIE['ka_user'] ?? ''));
$userId = identity()->userId();
if (isset($_GET['user']) && !identity()->embedded()) {
    remember('ka_user', $username);
}
$dx = printOffset('dx');
$dy = printOffset('dy');
$perSheet = config('cards_per_sheet');
$max = config('max_cards_per_job');

pageStart('Kontaktkarten – Karten drucken');
?>
<?php appHeader('home', 'Karten drucken'); ?>
<?php if (!isAdmin() && !identity()->embedded()): ?><p style="text-align:right;margin:8px 24px 0"><a href="login.php?to=manage">Admin-Login</a></p><?php endif ?>
<main>
<form method="post" action="generate.php" id="order">
    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
    <div class="box row">
        <div>
            <label for="username"><strong>Dein Benutzername</strong></label><br>
            <input id="username" name="username" required maxlength="60" value="<?= h($username) ?>" autocomplete="username"<?= identity()->embedded() ? ' readonly' : '' ?>>
        </div>
        <p class="hint">Jede Karte bekommt eine eigene Nummer und wird <?= identity()->embedded() ? 'deinem Konto im Portal' : 'diesem Namen' ?> zugeordnet.</p>
    </div>

    <h2>Welche Karten, wie viele?</h2>
    <p class="hint">Vorgeschlagen ist ein Set für 2 A4-Blätter. Du kannst die Anzahl ändern. Ein Klick auf eine Karte zeigt sie zum Durchblättern.</p>
    <div class="grid">
    <?php foreach (activeDesigns() as $id => $d): ?>
        <div class="tile">
            <button type="button" class="open" data-card="<?= h((string) $id) ?>" aria-label="<?= h('Karte ' . $d['title'] . ' ansehen') ?>">
                <img src="<?= h(photoUrl($d['photo'])) ?>" alt="">
                <span class="band" style="background:<?= hex($d['bg']) ?>;color:<?= hex($d['fg']) ?>"><?= h($d['head']) ?></span>
            </button>
            <label><span><?= h($id . ' · ' . $d['title']) ?></span>
                <input type="number" name="qty[<?= h((string) $id) ?>]" min="0" max="<?= $max ?>" value="<?= (int) ($d['default'] ?? 0) ?>" class="qty"></label>
        </div>
    <?php endforeach ?>
    </div>

    <div class="box">
        <p class="sheet" id="summary" role="status">Noch keine Karte gewählt.</p>
        <button type="submit" id="submit" disabled>Nummern vergeben und PDF erzeugen</button>
        <p class="hint"><?= $perSheet ?> Karten pro A4-Blatt, doppelseitig. Es werden nur volle Blätter gedruckt, damit kein Papier verloren geht.</p>
    </div>
</form>

<details class="box">
    <summary><strong>Drucker justieren</strong> (aktuell: seitlich <?= number_format($dx, 1) ?> mm, Höhe <?= number_format($dy, 1) ?> mm)</summary>
    <ol>
        <li>Testseite ohne Korrektur laden und doppelseitig drucken: 100 %, Spiegeln an der langen Kante.</li>
        <li>Auf beiden Seiten den Abstand vom Papierrand zum Rahmen messen und hier eintragen.</li>
        <li>Speichern und zur Kontrolle die Testseite mit Korrektur drucken.</li>
    </ol>
    <p><a class="button" href="testpage.php?plain=1">Testseite ohne Korrektur</a>
       <a class="button" href="testpage.php">Testseite mit Korrektur</a></p>
    <div class="scroll"><table>
        <tr><th></th><th>links</th><th>rechts</th><th>oben</th><th>unten</th></tr>
        <?php foreach (['f' => 'Vorderseite', 'b' => 'Rückseite'] as $key => $label): ?>
        <tr><th><?= $label ?></th>
            <?php foreach (['l', 'r', 't', 'u'] as $edge): ?>
            <td><input type="number" step="0.1" class="measure" id="<?= $key . $edge ?>" aria-label="<?= $label . ' ' . $edge ?>"></td>
            <?php endforeach ?>
        </tr>
        <?php endforeach ?>
    </table></div>
    <form method="post" action="offset.php" class="row">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
        <label>seitlich (mm, + nach rechts)<br><input type="number" step="0.1" min="-10" max="10" name="dx" id="dx" value="<?= $dx ?>"></label>
        <label>Höhe (mm, + nach unten)<br><input type="number" step="0.1" min="-10" max="10" name="dy" id="dy" value="<?= $dy ?>"></label>
        <button type="submit">Speichern</button>
        <button type="submit" class="secondary" name="reset" value="1" formnovalidate>Standard verwenden</button>
    </form>
    <p class="hint">Die Korrektur verschiebt nur die Innenseite und wird in diesem Browser gemerkt.</p>
</details>

<div class="box">
    <h2 style="margin-top:0">Meine erzeugten Karten</h2>
    <?php if (!identity()->embedded()): ?>
    <form method="get" class="row">
        <input name="user" maxlength="60" value="<?= h($username) ?>" aria-label="Benutzername" placeholder="Benutzername">
        <button type="submit" class="secondary">Anzeigen</button>
    </form>
    <?php endif ?>
    <?php if ($username !== ''): $jobs = $userId !== null ? store()->jobsOfUser($userId) : store()->jobsOf($username); ?>
        <?php if (!$jobs): ?><p>Noch keine Karten für «<?= h($username) ?>».</p><?php else: ?>
        <div class="scroll"><table>
            <tr><th>Erzeugt</th><th>Karten</th><th>Nummern</th><th>Geladen</th><th></th></tr>
            <?php foreach ($jobs as $job): ?>
            <tr><td><?= h(date('d.m.Y H:i', (int) strtotime($job['created_at']))) ?></td><td><?= (int) $job['amount'] ?></td>
                <td><?= h($job['first']) ?> – <?= h($job['last']) ?></td><td><?= (int) $job['downloads'] ?>×</td>
                <td><a href="job.php?id=<?= (int) $job['id'] ?>">Öffnen</a></td></tr>
            <?php endforeach ?>
        </table></div>
        <?php if (printerReady()): ?><p><a href="printqueue.php">Meine Druckaufträge (Warteschlange)</a></p><?php endif ?>
        <?php endif ?>
    <?php endif ?>
</div>
</main>
<dialog id="book" aria-labelledby="book-title">
    <button type="button" class="close" aria-label="Schliessen">×</button>
    <h2 id="book-title"></h2>
    <div class="row">
        <button type="button" class="nav prev" aria-label="Zurückblättern">‹</button>
        <div class="stage" tabindex="0" role="button" aria-label="Weiterblättern"></div>
        <button type="button" class="nav next" aria-label="Weiterblättern">›</button>
    </div>
    <p id="book-page" role="status"></p>
</dialog>
<?php foreach (activeDesigns() as $id => $d) {
    echo previewTemplate((string) $id, $d);
} ?>
<script src="preview.js?v=<?= filemtime(__DIR__ . '/preview.js') ?>"></script>
<script>
const perSheet = <?= (int) $perSheet ?>, max = <?= (int) $max ?>;
const fields = [...document.querySelectorAll('.qty')];
function update() {
    const total = fields.reduce((sum, f) => sum + Math.max(0, parseInt(f.value, 10) || 0), 0);
    const rest = total % perSheet, sheets = Math.ceil(total / perSheet);
    const cards = n => n === 1 ? '1 Karte' : n + ' Karten';
    const paper = n => n === 1 ? '1 A4-Blatt' : n + ' A4-Blätter';
    let text = 'Noch keine Karte gewählt.';
    if (total > max) text = 'Höchstens ' + max + ' Karten pro Auftrag (gewählt: ' + total + ').';
    else if (total && rest) text = cards(total) + ': füge noch ' + cards(perSheet - rest) + ' hinzu, um auf ' + paper(sheets) + ' zu kommen'
        + (total > perSheet ? ' (oder entferne ' + cards(rest) + ').' : '.');
    else if (total) text = cards(total) + ' = ' + paper(sheets) + ' (' + sheets * 2 + ' PDF-Seiten, doppelseitig drucken).';
    document.getElementById('summary').textContent = text;
    document.getElementById('submit').disabled = !total || rest !== 0 || total > max;
}
fields.forEach(f => f.addEventListener('input', update));
update();
document.getElementById('order').addEventListener('submit', () => {
    document.getElementById('submit').disabled = true;
});
// Korrektur aus den acht Messwerten berechnen
const measures = [...document.querySelectorAll('.measure')];
measures.forEach(m => m.addEventListener('input', () => {
    if (measures.some(x => x.value === '')) return;
    const v = id => parseFloat(document.getElementById(id).value);
    document.getElementById('dx').value = ((v('fr') - v('fl')) / 2 + (v('br') - v('bl')) / 2).toFixed(1);
    document.getElementById('dy').value = ((v('ft') - v('fu')) / 2 - (v('bt') - v('bu')) / 2).toFixed(1);
}));
</script>
<?php pageEnd();
