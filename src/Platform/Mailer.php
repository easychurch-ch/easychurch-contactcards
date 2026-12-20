<?php
declare(strict_types=1);

// Mailversand (Scope mail:send). Vorbereitet, aber noch nicht freigeschaltet. Die App versendet heute keine Mail.
interface Mailer
{
    // true, wenn die Mail übergeben wurde
    public function send(string $to, string $subject, string $text): bool;
}

final class StandaloneMailer implements Mailer
{
    public function send(string $to, string $subject, string $text): bool
    {
        return false;
    }
}

final class PluginMailer implements Mailer
{
    public function send(string $to, string $subject, string $text): bool
    {
        // Erst mit dem Scope mail:send und der bestätigten Schnittstelle der Plugin-API umsetzen.
        throw new NotAvailable('Der Mailversand ist nicht freigeschaltet (Scope mail:send).');
    }
}
