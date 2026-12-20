<?php
declare(strict_types=1);

// Zwei Zugänge mit eigenem PIN, später ersetzt durch SSO:
//   admin      Verwaltung und Einlösen
//   cafeteria  nur Einlösen
// Die PINs liegen nur als Hash im Datenordner; gesetzt werden sie mit  php bin/set-pin.php [cafeteria]
const ROLES = ['admin', 'cafeteria'];
const ADMIN_SECONDS = 4 * 3600;
const LOCK_SECONDS = 15 * 60;
const TRIES_PER_ADDRESS = 5;
const TRIES_TOTAL = 30;

function pinFile(string $role): string
{
    return config('data_dir') . "/$role-pin.hash";
}

function pinHash(string $role): ?string
{
    return is_file(pinFile($role)) ? trim((string) file_get_contents(pinFile($role))) : null;
}

// 'admin', 'cafeteria' oder null
function currentRole(): ?string
{
    // Anonyme Besucher bekommen keine Sitzung
    if (!isset($_COOKIE[SESSION_NAME]) && session_status() !== PHP_SESSION_ACTIVE) {
        return null;
    }
    startSession();
    $login = $_SESSION['login'] ?? null;
    if ($login === null || $login['until'] <= time() || !in_array($login['role'], ROLES, true)) {
        return null;
    }
    // Ein neuer PIN beendet die laufenden Anmeldungen dieses Zugangs
    $hash = pinHash($login['role']);
    return $hash !== null && hash_equals($login['pin'], hash('sha256', $hash)) ? $login['role'] : null;
}

function identity(): Identity
{
    static $identity = null;
    return $identity ??= config('mode') === 'plugin' ? new PluginIdentity() : new StandaloneIdentity();
}

// Darf verwalten
function isAdmin(): bool
{
    return identity()->can('admin');
}

// Darf Gutscheine einlösen
function isStaff(): bool
{
    return identity()->can('redeem');
}

// Seite nur mit dem Recht 'view', 'redeem' oder 'admin'. Eigenständig: zur Anmeldung; im Portal: Hinweis.
function requireRight(string $right): void
{
    if (identity()->can($right)) {
        return;
    }
    if (identity()->embedded()) {
        http_response_code(403);
        pageStart('Kein Zugriff – Kontaktkarten', basePath());
        echo '<main class="narrow"><div class="warn" role="alert"><strong>Kein Zugriff.</strong> Die Sitzung ist abgelaufen oder dir fehlt das Recht dafür. '
            . 'Bitte Kontaktkarten im Portal neu öffnen.</div></main>';
        pageEnd();
        exit;
    }
    header('Location: ' . basePath() . 'login.php' . ($right === 'admin' ? '?to=manage' : ''), true, 303);
    exit;
}

// Name für Aufträge: im Portal der Name aus dem Portal, sonst die freie Eingabe
function printerName(string $typed = ''): string
{
    return cleanUsername(identity()->displayName() ?? $typed);
}

// Gehört der Auftrag dem Benutzer? Im Portal zählt die Portal-ID (Admins sehen alle), sonst der gemerkte Name.
function ownsJob(?array $job): bool
{
    if ($job === null) {
        return false;
    }
    if (identity()->userId() !== null) {
        return isAdmin() || ($job['user_id'] ?? null) === identity()->userId();
    }
    return $job['username'] === ($_COOKIE['ka_user'] ?? '');
}

// Gibt null bei Erfolg zurück, sonst eine Fehlermeldung.
function login(string $user, string $pin): ?string
{
    $address = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unbekannt');
    // Versuch wird vor der Prüfung gezählt, damit parallele Anfragen die Sperre nicht umgehen
    if (!store()->allowLoginTry($address, LOCK_SECONDS, TRIES_PER_ADDRESS, TRIES_TOTAL)) {
        return 'Zu viele Fehlversuche. Bitte in 15 Minuten nochmals versuchen.';
    }
    $role = mb_strtolower(trim($user));
    $hash = in_array($role, ROLES, true) ? pinHash($role) : null;
    if ($hash === null || !password_verify($pin, $hash)) {
        return 'Benutzername oder PIN stimmt nicht.';
    }
    store()->clearLoginTries($address);
    startSession();
    session_regenerate_id(true);
    $_SESSION['login'] = ['role' => $role, 'until' => time() + ADMIN_SECONDS, 'pin' => hash('sha256', $hash)];
    return null;
}

function logout(): void
{
    startSession();
    unset($_SESSION['login']);
    session_regenerate_id(true);
}
