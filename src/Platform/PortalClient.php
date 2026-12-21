<?php
declare(strict_types=1);

final class PortalError extends RuntimeException
{
}

// Zugriff auf die Plugin-API v1 des Portals. Die App weist sich mit ihrem eigenen Schlüssel aus
// (Authorization: Bearer <api_key>), nicht mit dem Ticket. Kein Zugriff auf die Datenbank des Portals.
final class PortalClient
{
    // $transport: fn(string $url, array $headers, string $body): array{0:int,1:string} (für Tests)
    public function __construct(
        private readonly string $apiUrl,
        private readonly string $apiKey,
        private readonly ?Closure $transport = null,
    ) {
        if ($apiUrl === '' || $apiKey === '') {
            throw new PortalError('Portal-Adresse oder API-Schlüssel fehlen (easychurch.key.php).');
        }
    }

    // Löst ein Start-Ticket einmalig ein (POST /api/plugin/v1/ticket) und gibt die Antwort des Portals zurück.
    public function redeemTicket(string $ticket): array
    {
        return $this->post('/ticket', ['ticket' => $ticket]);
    }

    // E-Mail über den Versand von easychurch (POST /mail, Scope mail:send). Jeder Empfänger bekommt eine eigene Mail.
    public function mail(array $to, string $subject, string $text): array
    {
        return $this->post('/mail', ['to' => $to, 'subject' => $subject, 'text' => $text]);
    }

    // Konten seitenweise (GET /users, Scope users:read)
    public function users(int $page): array
    {
        return $this->request('GET', '/users?active=1&per_page=200&page=' . max(1, $page), '');
    }

    private function post(string $path, array $payload): array
    {
        return $this->request('POST', $path, json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function request(string $method, string $path, string $body): array
    {
        $headers = ['Authorization: Bearer ' . $this->apiKey, 'Content-Type: application/json', 'Accept: application/json'];
        [$status, $response] = $this->transport !== null
            ? ($this->transport)($this->apiUrl . $path, $headers, $body)
            : $this->curl($this->apiUrl . $path, $headers, $body, $method);
        $data = json_decode($response, true);
        if ($status < 200 || $status >= 300) {
            throw new PortalError("Das Portal hat die Anfrage abgelehnt (HTTP $status).");
        }
        return is_array($data) ? $data : [];
    }

    private function curl(string $url, array $headers, string $body, string $method = 'POST'): array
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, $method === 'POST' ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body] : [CURLOPT_HTTPGET => true]);
        curl_setopt_array($handle, [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ]);
        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);
        if ($response === false) {
            throw new PortalError('Das Portal ist nicht erreichbar: ' . $error);
        }
        return [$status, (string) $response];
    }
}
