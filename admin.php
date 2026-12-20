<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
requireRight('redeem');
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Eingabe von Hand, falls der Code nicht lesbar ist: Nummer mit oder ohne Prüfziffer
$input = trim((string) ($_GET['nr'] ?? ''));
$card = null;
$error = null;
if ($input !== '') {
    if (!preg_match('/^(\d{4}-\d{2}-\d{4,})(?:-(\d))?$/', $input, $match)) {
        $error = 'Bitte die Nummer wie auf dem Gutschein eingeben, z. B. 2026-01-0001-9.';
    } elseif (isset($match[2]) && (int) $match[2] !== Store::checkDigit($match[1])) {
        $error = 'Die Prüfziffer passt nicht. Bitte die Nummer nochmals ablesen.';
    } else {
        $card = store()->cardDetails($match[1]);
        $error = $card ? null : 'Diese Nummer wurde nie erzeugt.';
    }
}

pageStart('Cafeteria – Gutscheine', basePath());
?>
<?php appHeader('cafeteria', 'Cafeteria · Gutscheine'); ?>
<main class="narrow">
    <?php if ($flash): ?><div class="box" role="status"><strong><?= h($flash) ?></strong></div><?php endif ?>

    <form method="get" class="box row">
        <label>Nummer vom Gutschein<br><input name="nr" value="<?= h($input) ?>" placeholder="2026-01-0001-9" autocomplete="off"></label>
        <button type="submit">Prüfen</button>
    </form>
    <?php if ($error): ?><div class="warn" role="alert"><?= h($error) ?></div><?php endif ?>
    <?php if ($card): [$class, $status, $note] = voucherStatus($card); ?>
        <h2><?= h($card['number'] . '-' . Store::checkDigit($card['number'])) ?></h2>
        <div class="status <?= $class ?>"><?= h($status) ?></div>
        <p><?= h($note) ?></p>
        <?php redeemBox($card) ?>
    <?php endif ?>

    <h2>Zuletzt eingelöst</h2>
    <div class="box scroll"><table>
        <tr><th>Nummer</th><th>Karte</th><th>Wann</th></tr>
        <?php foreach (store()->recentRedemptions() as $row): ?>
        <tr><td><a href="?nr=<?= h($row['number']) ?>"><?= h($row['number']) ?></a></td><td><?= h(designs()[$row['design']]['title'] ?? $row['design']) ?></td>
            <td><?= h(date('d.m.Y H:i', (int) strtotime($row['redeemed_at']))) ?></td></tr>
        <?php endforeach ?>
    </table></div>

    <h2>Was wirkt?</h2>
    <div class="box scroll"><table>
        <tr><th>Karte</th><th>Erzeugt</th><th>Eingelöst</th></tr>
        <?php foreach (store()->statistics() as $row): ?>
        <tr><td><?= h(designs()[$row['design']]['title'] ?? $row['design']) ?></td><td><?= (int) $row['generated'] ?></td><td><?= (int) $row['redeemed'] ?></td></tr>
        <?php endforeach ?>
    </table></div>

    <?php if (!identity()->embedded()): ?>
    <form method="post" action="<?= h(basePath()) ?>logout.php">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
        <p><button type="submit" class="secondary">Abmelden</button></p>
    </form>
    <?php endif ?>
</main>
<?php pageEnd();
