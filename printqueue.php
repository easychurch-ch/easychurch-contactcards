<?php
declare(strict_types=1);
// Warteschlange: die eigenen Ausdrucke auf den Druckern im Netz mit dem Zustand, den der Drucker meldet.
require __DIR__ . '/src/bootstrap.php';
startSession();
requireRight('view');

$userId = identity()->userId();
$username = (string) ($_COOKIE['ka_user'] ?? '');
$jobs = $userId !== null ? store()->jobsOfUser($userId) : ($username !== '' ? store()->jobsOf($username) : []);
[$printouts, $errors] = printQueue(store()->printoutsOf(array_column($jobs, 'id')));
markFinishedPrintouts($printouts);
$active = array_filter($printouts, static fn (array $p): bool => $p['active']);
$notified = array_filter($active, static fn (array $p): bool => !empty($p['notified_to']));
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

pageStart('Kontaktkarten – Warteschlange');
// Solange etwas gedruckt wird, alle 15 Sekunden neu laden
if ($active !== []) {
    echo '<meta http-equiv="refresh" content="15">';
}
appHeader('home', 'Meine Druckaufträge');
?>
<?php if ($flash !== null): ?><div class="flash" role="status"><?= h($flash) ?></div><?php endif ?>
<main class="wide">
    <?php foreach ($errors as $error): ?><div class="warn"><?= h($error) ?></div><?php endforeach ?>
    <?php if ($active !== []): ?>
    <div class="warn">
        <strong><?= count($active) ?> Auftrag/Aufträge von dir warten noch in der Warteschlange des Druckers.</strong>
        <?php if ($notified !== []): $last = reset($notified); ?>
        <p>Per E-Mail benachrichtigt: <?= h($last['notified_to']) ?> (zuletzt <?= h(date('d.m.Y H:i', (int) strtotime($last['notified_at']))) ?>).
            Sie bekommen täglich eine Erinnerung, bis gedruckt ist.</p>
        <?php else: ?>
        <p>Niemand wurde per E-Mail benachrichtigt. Sag im Sekretariat Bescheid, wenn es nicht vorwärtsgeht.</p>
        <?php endif ?>
    </div>
    <?php endif ?>
    <?php if ($printouts === []): ?>
    <p>Du hast noch nichts auf einem Drucker im Netz gedruckt.</p>
    <?php else: ?>
    <div class="box"><table>
        <tr><th>Geschickt</th><th>Auftrag</th><th>Karten</th><th>Drucker</th><th>Druckauftrag</th><th>Zustand</th></tr>
        <?php foreach ($printouts as $p): ?>
        <tr<?= $p['active'] ? ' style="font-weight:700"' : '' ?>>
            <td><?= h(date('d.m.Y H:i', strtotime($p['at']))) ?></td>
            <td><a href="job.php?id=<?= (int) $p['job_id'] ?>"><?= (int) $p['job_id'] ?></a></td>
            <td><?= (int) $p['amount'] ?></td>
            <td><?= h($p['printer_name']) ?></td>
            <td><?= $p['printer_job'] !== null ? (int) $p['printer_job'] : '–' ?></td>
            <td><?= h($p['state']) ?><?= $p['active'] && $p['ahead'] > 0 ? ' · ' . (int) $p['ahead'] . ' Auftrag/Aufträge davor' : '' ?></td>
        </tr>
        <?php endforeach ?>
    </table></div>
    <p class="hint"><?= $active !== [] ? 'Die Seite lädt sich alle 15 Sekunden neu, solange etwas gedruckt wird.' : 'Alles gedruckt. Die Blätter liegen im Ausgabefach des Druckers.' ?>
        Hält ein Auftrag an, fehlt meist das Papier im Fach: Der Drucker zeigt es an.</p>
    <?php endif ?>
    <p><a href="index.php">Zur Startseite</a></p>
</main>
<?php pageEnd();
