<?php
declare(strict_types=1);

// Einstiegspunkt im Portal: löst das Start-Ticket ein (?ec_ticket=…&ec_path=…) und öffnet die eigene Sitzung.
// Eigenständig gibt es diese Seite nicht.
require __DIR__ . '/src/bootstrap.php';

if (config('mode') !== 'plugin') {
    http_response_code(404);
    exit;
}

function startFailed(int $status, string $message): never
{
    http_response_code($status);
    pageStart('Anmeldung nicht möglich – Kontaktkarten', basePath());
    echo '<main class="narrow"><div class="warn" role="alert"><strong>' . h($message) . '</strong> Bitte Kontaktkarten im Portal neu öffnen.</div></main>';
    pageEnd();
    exit;
}

function landing(string $requested): never
{
    header('Location: ' . basePath() . PluginIdentity::landingPath($requested), true, 303);
    exit;
}

$ticket = (string) ($_GET['ec_ticket'] ?? '');
if ($ticket === '') {
    // Schon angemeldet (z. B. Seite neu geladen): direkt weiter
    if (identity()->can('view') || identity()->can('redeem')) {
        landing((string) ($_GET['ec_path'] ?? ''));
    }
    startFailed(400, 'Es fehlt das Start-Ticket.');
}

try {
    $decoded = Ticket::decode($ticket, config('ticket_secret'), config('plugin_id'), config('ticket_issuer'));
    $claims = $decoded['claims'];
    // Ohne gemeinsames Secret muss das Portal das Ticket beim Einlösen prüfen
    if (!$decoded['verified'] && config('api_key') === '') {
        throw new TicketError('Weder Secret noch API-Schlüssel sind eingerichtet.');
    }
    if (!store()->useTicket((string) $claims['jti'], (int) $claims['exp'])) {
        throw new TicketError('Das Ticket wurde schon verwendet.');
    }
    $user = $claims['user'];
    $by = $claims['impersonated_by'] ?? null;
    if (config('api_key') !== '') {
        // Einmaliges Einlösen beim Portal (POST /api/plugin/v1/ticket). Die Antwort des Portals gilt vor dem Ticket.
        $response = (new PortalClient(config('api_url'), config('api_key')))->redeemTicket($ticket);
        if (is_array($response['user'] ?? null) && isset($response['user']['id'], $response['user']['permissions'])) {
            $user = $response['user'];
        }
        $by = $response['impersonated_by'] ?? $by;
    }
} catch (TicketError | PortalError $e) {
    error_log('Kontaktkarten Start-Ticket: ' . $e->getMessage());
    startFailed(403, 'Die Anmeldung über das Portal hat nicht geklappt.');
}

$by = is_array($by) ? (string) ($by['name'] ?? $by['id'] ?? '') : (is_scalar($by) ? (string) $by : '');
$login = PluginIdentity::loginFromTicketUser($user, config('plugin_id'), $by !== '' ? cleanUsername($by) : null, ADMIN_SECONDS);
if ($login === null) {
    startFailed(403, 'Dir fehlt das Recht für Kontaktkarten, oder dein Konto ist nicht aktiv.');
}
startSession();
session_regenerate_id(true);
$_SESSION['portal'] = $login;
landing((string) ($_GET['ec_path'] ?? ''));
