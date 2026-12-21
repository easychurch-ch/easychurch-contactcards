<?php
declare(strict_types=1);

// Kleiner IPP-Client (RFC 8010/8011) für den Druck direkt auf einen Netzwerkdrucker, ohne CUPS.
// Nur was die App braucht: Drucker abfragen (Get-Printer-Attributes) und ein PDF drucken (Print-Job).

final class IppError extends RuntimeException
{
}

final class Ipp
{
    private const GET_PRINTER_ATTRIBUTES = 0x000B;
    private const PRINT_JOB = 0x0002;
    private const GET_JOBS = 0x000A;

    // Werte-Tags
    private const OPERATION = 0x01;
    private const JOB = 0x02;
    private const END = 0x03;
    private const PRINTER = 0x04;
    private const INTEGER = 0x21;
    private const BOOLEAN = 0x22;
    private const ENUM = 0x23;
    private const BEGIN_COLLECTION = 0x34;
    private const RANGE = 0x33;
    private const TEXT = 0x41;
    private const NAME = 0x42;
    private const KEYWORD = 0x44;
    private const URI = 0x45;
    private const CHARSET = 0x47;
    private const LANGUAGE = 0x48;
    private const MIME = 0x49;
    private const MEMBER_NAME = 0x4A;
    private const END_COLLECTION = 0x37;

    // Vom Drucker gefragt: was die Einstellungsseite anzeigt
    public const WANTED = ['printer-make-and-model', 'printer-state', 'printer-state-message', 'printer-info', 'printer-location',
        'document-format-supported', 'media-type-supported', 'media-source-supported', 'sides-supported', 'media-supported',
        'media-ready', 'media-default', 'media-col-supported', 'copies-supported'];

    public function __construct(private readonly string $uri, private readonly int $timeout = 20)
    {
        if (!preg_match('#^ipps?://[^/\s]+(/\S*)?$#i', $uri)) {
            throw new IppError('Die Druckeradresse muss mit ipp:// oder ipps:// beginnen, z. B. ipp://10.10.10.20/ipp/print');
        }
    }

    // ipp://host/pfad -> http://host:631/pfad (ipps -> https)
    public static function httpUrl(string $uri): string
    {
        $parts = parse_url($uri);
        $secure = strtolower((string) ($parts['scheme'] ?? '')) === 'ipps';
        $port = $parts['port'] ?? 631;
        $host = (string) ($parts['host'] ?? '');
        $host = str_contains($host, ':') ? "[$host]" : $host;
        return ($secure ? 'https' : 'http') . "://$host:$port" . (($parts['path'] ?? '') !== '' ? $parts['path'] : '/ipp/print');
    }

    public function printerAttributes(): array
    {
        $body = $this->header(self::GET_PRINTER_ATTRIBUTES, 1)
            . $this->attr(self::KEYWORD, 'requested-attributes', self::WANTED)
            . chr(self::END);
        return $this->send($body)['printer'];
    }

    // Aufträge auf dem Drucker (Get-Jobs). $which: not-completed oder completed. Liste je Auftrag: Name => Werte.
    public function jobs(string $which = 'not-completed', int $limit = 50): array
    {
        $body = $this->header(self::GET_JOBS, 3)
            . $this->attr(self::INTEGER, 'limit', [$limit])
            . $this->attr(self::KEYWORD, 'which-jobs', [$which])
            . $this->attr(self::KEYWORD, 'requested-attributes', ['job-id', 'job-name', 'job-state', 'job-originating-user-name', 'job-state-reasons'])
            . chr(self::END);
        return $this->send($body)['jobs'];
    }

    // Lesbarer Zustand eines Auftrags (job-state, RFC 8011)
    public static function jobState(int $state): string
    {
        return match ($state) {
            3 => 'Wartet', 4 => 'Angehalten', 5 => 'Wird gedruckt', 6 => 'Angehalten (Drucker)', 7 => 'Abgebrochen', 8 => 'Fehler', 9 => 'Gedruckt',
            default => 'Unbekannt',
        };
    }

    // Druckt ein PDF. $options: copies, sides, media_type, media_source, media_size ('a4'), media (Schlüssel wie iso-a4-white),
    // media_col (false bei Geräten ohne media-col: dann nur 'media'), xerox_media_type (Papiersorte im Xerox-PJL-Kopf, z. B. HeavyGlossy)
    public function printPdf(string $pdf, string $jobName, string $user, array $options = []): array
    {
        $body = $this->header(self::PRINT_JOB, 2)
            . $this->attr(self::NAME, 'requesting-user-name', [self::clean($user, 60) ?: 'contactcards'])
            . $this->attr(self::NAME, 'job-name', [self::clean($jobName, 120)])
            . $this->attr(self::MIME, 'document-format', [!empty($options['xerox_media_type']) ? 'application/octet-stream' : 'application/pdf'])
            . chr(self::JOB)
            . $this->attr(self::INTEGER, 'copies', [max(1, min(99, (int) ($options['copies'] ?? 1)))]);
        if (!empty($options['sides'])) {
            $body .= $this->attr(self::KEYWORD, 'sides', [(string) $options['sides']]);
        }
        if (!empty($options['xerox_media_type'])) {
            $pdf = self::xeroxPjl($pdf, (string) $options['xerox_media_type'], (string) ($options['sides'] ?? ''), $jobName);
        }
        if (($options['media_col'] ?? true) === false) {
            if (!empty($options['media'])) {
                $body .= $this->attr(self::keywordOrName((string) $options['media']), 'media', [(string) $options['media']]);
            }
            $result = $this->send($body . chr(self::END) . $pdf);
            return $result['job'] + ['status' => $result['status']];
        }
        $members = [];
        if (!empty($options['media_type'])) {
            $members[] = $this->member(self::keywordOrName((string) $options['media_type']), 'media-type', (string) $options['media_type']);
        }
        if (!empty($options['media_source'])) {
            $members[] = $this->member(self::keywordOrName((string) $options['media_source']), 'media-source', (string) $options['media_source']);
        }
        if (($options['media_size'] ?? 'a4') === 'a4') {
            // A4 in Hundertstel-Millimetern
            $members[] = $this->memberName('media-size') . pack('Cn', self::BEGIN_COLLECTION, 0) . pack('n', 0)
                . $this->member(self::INTEGER, 'x-dimension', 21000) . $this->member(self::INTEGER, 'y-dimension', 29700)
                . pack('Cnn', self::END_COLLECTION, 0, 0);
        }
        if ($members !== []) {
            $body .= pack('Cn', self::BEGIN_COLLECTION, strlen('media-col')) . 'media-col' . pack('n', 0)
                . implode('', $members) . pack('Cnn', self::END_COLLECTION, 0, 0);
        }
        $result = $this->send($body . chr(self::END) . $pdf);
        return $result['job'] + ['status' => $result['status']];
    }

    private function header(int $operation, int $requestId): string
    {
        // IPP 1.1: verstehen auch ältere Geräte (z. B. Xerox WorkCentre 7556 kennt nur 1.0 und 1.1)
        return pack('CCnN', 1, 1, $operation, $requestId)
            . chr(self::OPERATION)
            . $this->attr(self::CHARSET, 'attributes-charset', ['utf-8'])
            . $this->attr(self::LANGUAGE, 'attributes-natural-language', ['de'])
            . $this->attr(self::URI, 'printer-uri', [$this->uri]);
    }

    private function attr(int $tag, string $name, array $values): string
    {
        $out = '';
        foreach (array_values($values) as $i => $value) {
            $out .= $this->value($tag, $i === 0 ? $name : '', $value);
        }
        return $out;
    }

    private function value(int $tag, string $name, mixed $value): string
    {
        $data = match ($tag) {
            self::INTEGER, self::ENUM => pack('N', (int) $value),
            self::BOOLEAN => chr($value ? 1 : 0),
            default => (string) $value,
        };
        return pack('Cn', $tag, strlen($name)) . $name . pack('n', strlen($data)) . $data;
    }

    private function memberName(string $name): string
    {
        return pack('Cnn', self::MEMBER_NAME, 0, strlen($name)) . $name;
    }

    private function member(int $tag, string $name, mixed $value): string
    {
        return $this->memberName($name) . $this->value($tag, '', $value);
    }

    // Papiersorten im PJL-Kopf der Xerox WorkCentre 75xx (PDL Reference Guide, gross/klein beachten)
    public const XEROX_MEDIA_TYPES = ['HeavyGlossy', 'HeavyGlossy2', 'LightGlossy', 'LightGlossy2', 'Cardstock', 'HeavyWeight2',
        'LightCardStock', 'LightCardStock2', 'Standard', 'Bond', 'Recycled', 'Custom1', 'Custom2', 'Custom3', 'Custom4', 'Custom5', 'Custom6', 'Custom7'];

    // Wie die Papiersorten am Xerox-Bedienfeld heissen (deutsch)
    public static function xeroxLabel(string $type): string
    {
        $known = ['HeavyGlossy' => 'Schweres Hochglanzpapier (gestrichen)', 'HeavyGlossy2' => 'Schweres Hochglanzpapier (gestrichen), Rückseite',
            'LightGlossy' => 'Leichtes Hochglanzpapier (gestrichen)', 'LightGlossy2' => 'Leichtes Hochglanzpapier (gestrichen), Rückseite',
            'Cardstock' => 'Karton', 'HeavyWeight2' => 'Schweres Papier, Rückseite', 'LightCardStock' => 'Leichter Karton',
            'LightCardStock2' => 'Leichter Karton, Rückseite', 'Standard' => 'Normalpapier', 'Bond' => 'Bankpostpapier', 'Recycled' => 'Recyclingpapier'];
        return isset($known[$type]) ? "{$known[$type]} ($type)" : $type;
    }

    // PDF in einen Xerox-PJL-Kopf packen: Papiersorte und Duplex. Der Drucker erkennt das PDF danach selbst (ENTER LANGUAGE=PDF).
    public static function xeroxPjl(string $pdf, string $mediaType, string $sides, string $jobName): string
    {
        if (!in_array($mediaType, self::XEROX_MEDIA_TYPES, true)) {
            throw new IppError("Unbekannte Xerox-Papiersorte «{$mediaType}».");
        }
        $uel = "\x1B%-12345X";
        $name = str_replace('"', "'", self::clean($jobName, 80));
        $lines = ['@PJL JOB NAME="' . $name . '"', '@PJL COMMENT XRXbegin', '@PJL COMMENT OID_ATT_DEFAULT_MEDIUM_TYPE "' . $mediaType . '";'];
        $lines[] = '@PJL COMMENT XRXend';
        if ($sides !== '') {
            $lines[] = '@PJL SET DUPLEX=' . ($sides === 'one-sided' ? 'OFF' : 'ON');
            if ($sides !== 'one-sided') {
                $lines[] = '@PJL SET BINDING=' . ($sides === 'two-sided-long-edge' ? 'LONGEDGE' : 'SHORTEDGE');
            }
        }
        $lines[] = '@PJL ENTER LANGUAGE=PDF';
        return $uel . implode("\r\n", $lines) . "\r\n" . $pdf . $uel . '@PJL EOJ NAME="' . $name . '"' . "\r\n" . $uel;
    }

    // Standardwerte sind Schlüsselwörter (klein, mit Bindestrich); eigene Papiernamen des Druckers gehen als Name
    private static function keywordOrName(string $value): int
    {
        return preg_match('/^[a-z0-9][a-z0-9._-]*$/', $value) ? self::KEYWORD : self::NAME;
    }

    private static function clean(string $text, int $max): string
    {
        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text)), 0, $max);
    }

    private function send(string $body): array
    {
        if (!function_exists('curl_init')) {
            throw new IppError('PHP-Erweiterung curl fehlt.');
        }
        $curl = curl_init(self::httpUrl($this->uri));
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/ipp', 'Accept: application/ipp', 'Expect:'],
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $this->timeout, CURLOPT_FOLLOWLOCATION => false,
            // Drucker haben meist ein selbst ausgestelltes Zertifikat; es geht nur um das lokale Netz
            CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0]);
        $response = curl_exec($curl);
        $error = curl_error($curl);
        $http = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if ($response === false) {
            throw new IppError('Drucker nicht erreichbar: ' . $error);
        }
        if ($http !== 200) {
            throw new IppError("Der Drucker antwortet mit HTTP $http (stimmt der Pfad, z. B. /ipp/print?).");
        }
        $result = self::decode((string) $response);
        if ($result['status'] >= 0x0400) {
            $message = $result['operation']['status-message'][0] ?? '';
            throw new IppError(sprintf('Der Drucker lehnt ab (Status 0x%04X%s).', $result['status'], $message !== '' ? ": $message" : ''));
        }
        return $result;
    }

    // Antwort zerlegen: Gruppen operation/printer/job mit Name => Liste von Werten. Sammlungen werden übersprungen.
    public static function decode(string $data): array
    {
        if (strlen($data) < 8) {
            throw new IppError('Ungültige Antwort des Druckers.');
        }
        $head = unpack('Cmajor/Cminor/nstatus/Nid', substr($data, 0, 8));
        $groups = [0x01 => 'operation', 0x02 => 'job', 0x04 => 'printer', 0x05 => 'unsupported'];
        $result = ['status' => $head['status'], 'operation' => [], 'job' => [], 'printer' => [], 'unsupported' => [], 'jobs' => []];
        $jobIndex = -1;
        $group = 'operation';
        $name = '';
        $depth = 0;
        $pos = 8;
        $length = strlen($data);
        while ($pos < $length) {
            $tag = ord($data[$pos++]);
            if ($tag === self::END) {
                break;
            }
            if ($tag < 0x10) {
                $group = $groups[$tag] ?? 'other';
                if ($tag === self::JOB) {
                    $result['jobs'][++$jobIndex] = []; // Get-Jobs: eine Gruppe je Auftrag
                }
                continue;
            }
            if ($pos + 2 > $length) {
                break;
            }
            $nameLength = unpack('n', substr($data, $pos, 2))[1];
            $pos += 2;
            $attrName = substr($data, $pos, $nameLength);
            $pos += $nameLength;
            $valueLength = unpack('n', substr($data, $pos, 2))[1] ?? 0;
            $pos += 2;
            $raw = substr($data, $pos, $valueLength);
            $pos += $valueLength;
            if ($tag === self::BEGIN_COLLECTION) {
                $depth++;
                if ($attrName !== '') {
                    $name = $attrName;
                }
                continue;
            }
            if ($tag === self::END_COLLECTION) {
                $depth = max(0, $depth - 1);
                continue;
            }
            if ($depth > 0) {
                continue;
            }
            if ($attrName !== '') {
                $name = $attrName;
            }
            $value = match ($tag) {
                self::INTEGER, self::ENUM => strlen($raw) === 4 ? unpack('N', $raw)[1] : (strlen($raw) === 1 ? ord($raw) : 0),
                self::RANGE => strlen($raw) === 8 ? implode('-', unpack('N2', $raw)) : '',
                self::BOOLEAN => $raw === "\x01",
                default => $raw,
            };
            if (isset($result[$group]) && is_array($result[$group])) {
                $result[$group][$name][] = $value;
            }
            if ($group === 'job' && $jobIndex >= 0) {
                $result['jobs'][$jobIndex][$name][] = $value;
            }
        }
        return $result;
    }

    // Lesbare Namen für bekannte Schlüsselwörter (PWG 5100.x); Unbekanntes bleibt wie vom Drucker gemeldet
    public static function label(string $keyword): string
    {
        $known = [
            'stationery' => 'Normalpapier', 'stationery-lightweight' => 'Leichtes Papier', 'stationery-heavyweight' => 'Schweres Papier',
            'stationery-coated' => 'Gestrichenes Papier', 'stationery-heavyweight-coated' => 'Schweres gestrichenes Papier',
            'stationery-glossy' => 'Hochglanzpapier', 'glossy' => 'Hochglanz', 'cardstock' => 'Karton', 'labels' => 'Etiketten',
            'stationery-recycled' => 'Recyclingpapier', 'transparency' => 'Folie', 'envelope' => 'Umschlag',
            'one-sided' => 'Einseitig', 'two-sided-long-edge' => 'Beidseitig, lange Kante', 'two-sided-short-edge' => 'Beidseitig, kurze Kante',
            'auto' => 'Automatisch', 'main' => 'Hauptfach', 'manual' => 'Manuelle Zufuhr', 'by-pass-tray' => 'Zusatzzufuhr (Bypass)',
            'tray-1' => 'Fach 1', 'tray-2' => 'Fach 2', 'tray-3' => 'Fach 3', 'tray-4' => 'Fach 4', 'tray-5' => 'Fach 5', 'tray-6' => 'Fach 6',
        ];
        return isset($known[$keyword]) ? $known[$keyword] . " ($keyword)" : $keyword;
    }
}
