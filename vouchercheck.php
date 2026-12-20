<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';

// Öffentliche, anonyme Prüfung. Wem eine Karte gehört, sieht nur der Admin.
$number = (string) ($_GET['cardnumber'] ?? '');
$code = strtoupper((string) ($_GET['c'] ?? ''));
$card = null;
if (preg_match('/^\d{4}-\d{2}-\d{4,}$/', $number) && hash_equals(store()->code($number), $code)) {
    $card = store()->cardDetails($number);
}
$admin = isStaff();
$en = !$admin && $card && designs()[$card['design']]['lang'] === 'en';

if ($card) {
    if (!$admin) {
        store()->registerScan($number, 'vouchercheck');
    }
    [$class, $status, $note] = voucherStatus($card, $en);
} else {
    [$class, $status, $note] = ['bad', 'Nicht gültig', 'Diese Angaben gehören zu keinem Gutschein. Bitte den Code auf dem Gutschein neu scannen.'];
}

pageStart($en ? 'Voucher check' : 'Gutschein prüfen', basePath(), $en ? 'en' : 'de');
?>
<header><h1><?= $en ? 'Voucher check' : 'Gutschein prüfen' ?></h1></header>
<main class="narrow">
    <div class="status <?= $class ?>"><?= h($status) ?></div>
    <p><?= h($note) ?></p>
    <?php if ($card): ?>
        <p>Nr. <?= h($number . '-' . Store::checkDigit($number)) ?></p>
        <?php if ($admin): ?>
            <?php redeemBox($card) ?>
            <p><a href="<?= h(basePath()) ?>admin.php">Zur Admin-Seite</a></p>
        <?php else: ?>
            <?php if (identity()->embedded()): ?>
                <p class="hint">Zum Einlösen: im Portal anmelden und Kontaktkarten öffnen.</p>
            <?php else: ?>
                <p class="hint"><a href="<?= h(basePath() . 'login.php?cardnumber=' . $number . '&c=' . $code) ?>">Cafeteria: anmelden</a></p>
            <?php endif ?>
        <?php endif ?>
    <?php endif ?>
</main>
<?php pageEnd();
