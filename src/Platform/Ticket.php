<?php
declare(strict_types=1);

final class TicketError extends RuntimeException
{
}

// Start-Ticket des Portals: JWT mit HS256. Prüft Aufbau, Signatur, Ablauf, Zielgruppe (aud) und Aussteller (iss).
// Die Einmaligkeit sichert zusätzlich das Portal beim Einlösen und die App über die jti-Liste.
final class Ticket
{
    // Gibt die Behauptungen (claims) zurück; 'verified' ist false, wenn kein gemeinsames Secret eingestellt ist.
    public static function decode(string $jwt, ?string $secret, string $audience, ?string $issuer = null, ?int $now = null): array
    {
        $now ??= time();
        $parts = explode('.', $jwt);
        if (strlen($jwt) > 8192 || count($parts) !== 3) {
            throw new TicketError('Das Ticket ist kein gültiges JWT.');
        }
        [$head, $body, $signature] = $parts;
        // Nur HS256: «none» oder ein anderes Verfahren wird nie akzeptiert
        if ((self::json($head)['alg'] ?? null) !== 'HS256') {
            throw new TicketError('Das Ticket nutzt ein nicht erlaubtes Signaturverfahren.');
        }
        $verified = false;
        if ($secret !== null && $secret !== '') {
            if (!hash_equals(self::encode(hash_hmac('sha256', "$head.$body", $secret, true)), $signature)) {
                throw new TicketError('Die Signatur des Tickets stimmt nicht.');
            }
            $verified = true;
        }
        $claims = self::json($body);

        $exp = $claims['exp'] ?? null;
        if (!is_int($exp) && !is_float($exp)) {
            throw new TicketError('Das Ticket hat kein Ablaufdatum.');
        }
        if ($exp < $now - 5) {
            throw new TicketError('Das Ticket ist abgelaufen.');
        }
        if ($exp > $now + 600) {
            throw new TicketError('Das Ticket hat ein unplausibles Ablaufdatum.');
        }
        $aud = $claims['aud'] ?? null;
        if (!(is_string($aud) ? $aud === $audience : (is_array($aud) && in_array($audience, $aud, true)))) {
            throw new TicketError('Das Ticket gilt nicht für diese App.');
        }
        if ($issuer !== null && $issuer !== '' && ($claims['iss'] ?? null) !== $issuer) {
            throw new TicketError('Das Ticket stammt von einem unbekannten Aussteller.');
        }
        foreach (['jti', 'sub'] as $name) {
            if (!isset($claims[$name]) || !is_scalar($claims[$name]) || (string) $claims[$name] === '') {
                throw new TicketError("Im Ticket fehlt «{$name}».");
            }
        }
        if (!is_array($claims['user'] ?? null)) {
            throw new TicketError('Im Ticket fehlen die Benutzerdaten.');
        }
        return ['claims' => $claims, 'verified' => $verified];
    }

    public static function encode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    private static function json(string $part): array
    {
        $raw = base64_decode(strtr($part, '-_', '+/') . str_repeat('=', (4 - strlen($part) % 4) % 4), true);
        $data = $raw === false ? null : json_decode($raw, true);
        if (!is_array($data)) {
            throw new TicketError('Das Ticket ist beschädigt.');
        }
        return $data;
    }
}
