<?php
declare(strict_types=1);

// Wer ist angemeldet und was darf er? Rechte der App: view (Karten drucken), redeem (Gutscheine einlösen),
// admin (verwalten, schliesst die anderen ein).
interface Identity
{
    public function can(string $right): bool;

    // Stabile Kennung des Benutzers (Plugin: ID im Portal), null wenn es keine gibt
    public function userId(): ?string;

    // Name, wie ihn das Portal liefert; null, wenn er frei eingegeben wird
    public function displayName(): ?string;

    // Wer im Log steht
    public function actor(): string;

    // true, wenn die Anmeldung vom Portal kommt (keine eigene Anmeldeseite)
    public function embedded(): bool;
}

// Eigenständiger Betrieb: zwei PIN-Zugänge (auth.php), Drucken ohne Anmeldung.
final class StandaloneIdentity implements Identity
{
    public function can(string $right): bool
    {
        $role = currentRole();
        return match ($right) {
            'view' => true,
            'redeem' => $role !== null,
            'admin' => $role === 'admin',
            default => false,
        };
    }

    public function userId(): ?string
    {
        return null;
    }

    public function displayName(): ?string
    {
        return null;
    }

    public function actor(): string
    {
        return currentRole() ?? 'anonym';
    }

    public function embedded(): bool
    {
        return false;
    }
}

// Betrieb im Portal: Benutzer und Rechte stammen aus dem Start-Ticket und liegen in der eigenen Sitzung.
final class PluginIdentity implements Identity
{
    public function can(string $right): bool
    {
        $login = self::login();
        if ($login === null) {
            return false;
        }
        return in_array('admin', $login['rights'], true) || in_array($right, $login['rights'], true);
    }

    public function userId(): ?string
    {
        return self::login()['id'] ?? null;
    }

    public function displayName(): ?string
    {
        return self::login()['name'] ?? null;
    }

    public function actor(): string
    {
        $login = self::login();
        if ($login === null) {
            return 'anonym';
        }
        $text = $login['name'] . ' (' . $login['id'] . ')';
        return cleanUsername($login['impersonated_by'] !== null ? $text . ', angenommen von ' . $login['impersonated_by'] : $text);
    }

    public function embedded(): bool
    {
        return true;
    }

    private static function login(): ?array
    {
        // Anonyme Besucher bekommen keine Sitzung
        if (!isset($_COOKIE[SESSION_NAME]) && session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        startSession();
        $login = $_SESSION['portal'] ?? null;
        return is_array($login) && $login['until'] > time() && $login['rights'] !== [] ? $login : null;
    }

    // Aus den Benutzerdaten des Tickets den Sitzungseintrag bauen. Gibt null zurück, wenn der Benutzer
    // inaktiv ist oder keines der Rechte der App hat.
    public static function loginFromTicketUser(array $user, string $pluginId, ?string $impersonatedBy, int $seconds): ?array
    {
        if (($user['active'] ?? true) === false || !isset($user['id']) || !is_scalar($user['id']) || (string) $user['id'] === '') {
            return null;
        }
        $permissions = $user['permissions'] ?? [];
        // Liste mit Kurznamen ["view", "redeem"] (oder Zuordnung {"view": true})
        $keys = is_array($permissions) && !array_is_list($permissions) ? array_keys(array_filter($permissions)) : (array) $permissions;
        $rights = array_values(array_filter(
            ['view', 'redeem', 'admin'],
            static fn (string $right): bool => in_array($right, $keys, true),
        ));
        if ($rights === []) {
            return null;
        }
        return [
            'id' => (string) $user['id'],
            'name' => cleanUsername((string) ($user['name'] ?? $user['id'])),
            'email' => (string) ($user['email'] ?? ''),
            'rights' => $rights,
            'impersonated_by' => $impersonatedBy,
            'until' => time() + $seconds,
        ];
    }

    // Ziel nach der Anmeldung: nur Seiten dieser App, nie eine freie Adresse
    public static function landingPath(string $requested): string
    {
        $allowed = ['index.php', 'admin.php', 'manage.php', 'photos.php', 'card.php', 'job.php', 'vouchercheck.php'];
        if (preg_match('/^([a-z]+\.php)(\?[A-Za-z0-9=&_.,-]{0,200})?$/', ltrim($requested, '/'), $m) && in_array($m[1], $allowed, true)) {
            return $m[1] . ($m[2] ?? '');
        }
        return 'index.php';
    }
}
