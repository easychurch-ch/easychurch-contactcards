<?php
declare(strict_types=1);

// Status und Einlöse-Knopf, gemeinsam für Prüfseite und Admin-Seite.
function voucherStatus(array $card, bool $en = false): array
{
    $validUntil = Store::validUntil($card['number']);
    $until = date('d.m.Y', (int) strtotime($validUntil));
    if ($card['redeemed_at'] !== null) {
        $on = date('d.m.Y H:i', (int) strtotime($card['redeemed_at']));
        return ['bad', $en ? 'Already redeemed' : 'Schon eingelöst', ($en ? 'Redeemed on ' : 'Eingelöst am ') . $on];
    }
    if (date('Y-m-d') > $validUntil) {
        return ['bad', $en ? 'Expired' : 'Abgelaufen', ($en ? 'Was valid until ' : 'War gültig bis ') . $until];
    }
    return ['ok', $en ? 'Valid' : 'Gültig', ($en ? 'Valid until ' : 'Gültig bis ') . $until];
}

// Nur für angemeldete Admins aufrufen.
function redeemBox(array $card): void
{
    $design = designs()[$card['design']]['title'] ?? $card['design'];
    $open = $card['redeemed_at'] === null;
    $expired = date('Y-m-d') > Store::validUntil($card['number']);
    ?>
    <div class="box">
        <p class="hint">Karte «<?= h($design) ?>», erzeugt von <?= h($card['username']) ?> am <?= h(date('d.m.Y', (int) strtotime($card['created_at']))) ?>.</p>
        <?php if (!$open || !$expired): ?>
        <form method="post" action="<?= h(basePath()) ?>redeem.php"
              <?php if (!$open): ?>onsubmit="return confirm('Einlösung wirklich zurücknehmen?')"<?php endif ?>>
            <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
            <input type="hidden" name="cardnumber" value="<?= h($card['number']) ?>">
            <input type="hidden" name="action" value="<?= $open ? 'redeem' : 'undo' ?>">
            <button type="submit" class="<?= $open ? 'big' : 'secondary' ?>"><?= $open ? 'Jetzt einlösen' : 'Versehentlich eingelöst? Zurücknehmen' ?></button>
        </form>
        <?php endif ?>
    </div>
    <?php
}
