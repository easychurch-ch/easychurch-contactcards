<?php
declare(strict_types=1);

final class NotAvailable extends RuntimeException
{
}

// Benutzerliste: im Portal über die Plugin-API (Scope users:read), eigenständig gibt es keine Konten.
interface UserDirectory
{
    // Aktive Konten: Liste aus ['id' => …, 'name' => …, 'email' => …, 'permissions' => [Rechte in diesem Plugin]]
    public function users(): array;
}

final class StandaloneDirectory implements UserDirectory
{
    public function users(): array
    {
        return [];
    }
}

final class PluginDirectory implements UserDirectory
{
    public function __construct(private readonly ?PortalClient $portal = null)
    {
    }

    public function users(): array
    {
        if ($this->portal === null) {
            throw new NotAvailable('Die Benutzerliste ist nicht freigeschaltet (Scope users:read).');
        }
        $users = [];
        for ($page = 1; $page <= 50; $page++) {
            $answer = $this->portal->users($page);
            foreach ($answer['data'] ?? [] as $user) {
                $users[] = ['id' => $user['id'] ?? null, 'name' => (string) ($user['name'] ?? ''), 'email' => (string) ($user['email'] ?? ''),
                    'active' => ($user['active'] ?? true) === true, 'permissions' => (array) ($user['permissions'] ?? [])];
            }
            if ($page >= (int) ($answer['meta']['last_page'] ?? 1)) {
                break;
            }
        }
        return $users;
    }
}
