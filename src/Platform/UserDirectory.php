<?php
declare(strict_types=1);

final class NotAvailable extends RuntimeException
{
}

// Benutzerliste (Scope users:read). Vorbereitet, aber noch nicht freigeschaltet: Das Manifest verlangt nur user:self.
interface UserDirectory
{
    // Liste aus ['id' => …, 'name' => …, 'email' => …]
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
    public function users(): array
    {
        // Erst mit dem Scope users:read und der bestätigten Schnittstelle der Plugin-API umsetzen.
        throw new NotAvailable('Die Benutzerliste ist nicht freigeschaltet (Scope users:read).');
    }
}
