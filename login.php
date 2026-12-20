<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
if (identity()->embedded()) {
    http_response_code(404);
    exit('Die Anmeldung läuft über das Portal.');
}
startSession();

// Nach der Anmeldung zurück zum gescannten Gutschein. Nur feste Ziele, nie eine freie Adresse.
$number = (string) ($_GET['cardnumber'] ?? '');
$code = (string) ($_GET['c'] ?? '');
$manage = ($_GET['to'] ?? '') === 'manage';
$target = preg_match('/^\d{4}-\d{2}-\d{4,}$/', $number) && preg_match('/^[A-Za-z0-9]{6}$/', $code)
    ? 'vouchercheck.php?cardnumber=' . $number . '&c=' . $code
    : 'admin.php';
// Zur Verwaltung darf nur «admin»
$goto = static fn (): string => basePath() . ($manage && isAdmin() ? 'manage.php' : $target);

$error = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireCsrf();
    $error = login((string) ($_POST['user'] ?? ''), (string) ($_POST['pin'] ?? ''));
    if ($error === null) {
        header('Location: ' . $goto(), true, 303);
        exit;
    }
} elseif ($manage ? isAdmin() : isStaff()) {
    header('Location: ' . $goto(), true, 303);
    exit;
}

pageStart('Anmeldung – Kontaktkarten', basePath());
?>
<header class="bar"><h1>Anmeldung</h1><nav><a href="<?= h(basePath()) ?>index.php">Karten drucken</a></nav></header>
<main class="narrow">
    <?php if (pinHash('admin') === null && pinHash('cafeteria') === null): ?>
        <div class="warn">Es ist noch kein PIN eingerichtet. Am Server ausführen: <code>php bin/set-pin.php</code></div>
    <?php else: ?>
    <form method="post" class="box">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
        <?php if ($error): ?><div class="warn" role="alert"><?= h($error) ?></div><?php endif ?>
        <p><label>Benutzername<br><input name="user" value="<?= h((string) ($_POST['user'] ?? ($manage ? 'admin' : 'cafeteria'))) ?>" autocomplete="username" required></label></p>
        <p><label>PIN<br><input type="password" name="pin" inputmode="numeric" autocomplete="current-password" required autofocus></label></p>
        <button type="submit">Anmelden</button>
        <p class="hint">Die Anmeldung gilt 4 Stunden.</p>
    </form>
    <?php endif ?>
</main>
<?php pageEnd();
