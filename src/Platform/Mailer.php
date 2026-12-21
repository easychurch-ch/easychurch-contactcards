<?php
declare(strict_types=1);

// Mailversand. Im Portal über die Plugin-API (POST /mail, Scope mail:send), eigenständig über PHP mail().
interface Mailer
{
    // true, wenn die Mail an alle Empfänger übergeben wurde
    public function send(array $to, string $subject, string $text): bool;
}

final class StandaloneMailer implements Mailer
{
    public function send(array $to, string $subject, string $text): bool
    {
        $ok = $to !== [];
        foreach ($to as $address) {
            $ok = @mail((string) $address, '=?UTF-8?B?' . base64_encode($subject) . '?=', $text,
                "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit") && $ok;
        }
        return $ok;
    }
}

final class PluginMailer implements Mailer
{
    public function __construct(private readonly PortalClient $portal)
    {
    }

    public function send(array $to, string $subject, string $text): bool
    {
        if ($to === []) {
            return false;
        }
        return ($this->portal->mail(array_values($to), $subject, $text)['ok'] ?? false) === true;
    }
}
