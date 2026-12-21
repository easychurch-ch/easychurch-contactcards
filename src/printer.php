<?php
declare(strict_types=1);

// Drucker im Netz: einrichten (suchen oder Adresse prüfen), Papier je Drucker, Druck eines Auftrags über IPP.
// Gespeichert in der Einstellung «printers» als Liste; der erste Drucker ist der Standard.

const PRINTER_FIELDS = ['id' => '', 'name' => '', 'uri' => '', 'model' => '', 'location' => '', 'checked_at' => '', 'attributes' => [],
    'media_type' => '', 'media_source' => '', 'media' => '', 'xerox_media_type' => '', 'sides' => 'two-sided-long-edge', 'custom_names' => []];
const PRINTER_SIDES = ['two-sided-long-edge', 'two-sided-short-edge', 'one-sided'];
// Papier, das die Karten brauchen (René, Dez. 2026): so heisst es am Xerox WorkCentre
const PRINTER_PAPER = 'Schweres Hochglanzpapier (gestrichen)';
// Wo IPP-Drucker üblicherweise antworten (Xerox, HP, Canon, Brother … und CUPS)
const PRINTER_PATHS = ['/ipp/print', '/ipp', '/'];

function netPrinters(): array
{
    $saved = store()->setting('printers');
    if ($saved === null) {
        // Einstellung bis 1.1.x: genau ein Drucker
        $old = store()->setting('printer') ?? [];
        if (($old['uri'] ?? '') === '') {
            return [];
        }
        $caps = store()->setting('printer_caps') ?? [];
        $saved = ['items' => [$old + ['attributes' => $caps['attributes'] ?? [], 'checked_at' => $caps['at'] ?? '']]];
    }
    $list = [];
    foreach ($saved['items'] ?? [] as $item) {
        $printer = array_merge(PRINTER_FIELDS, array_intersect_key((array) $item, PRINTER_FIELDS));
        if ($printer['uri'] === '') {
            continue;
        }
        $printer['id'] = $printer['id'] ?: printerId($printer['uri']);
        $printer['custom_names'] = is_array($printer['custom_names']) ? $printer['custom_names'] : [];
        $attributes = $printer['attributes'];
        $printer['model'] = $printer['model'] ?: (string) ($attributes['printer-make-and-model'][0] ?? '');
        $printer['name'] = $printer['name'] ?: ($printer['model'] ?: (string) parse_url($printer['uri'], PHP_URL_HOST));
        $list[] = $printer;
    }
    return $list;
}

function saveNetPrinters(array $list): void
{
    store()->saveSetting('printers', ['items' => array_values($list)]);
}

function printerId(string $uri): string
{
    return substr(hash('sha256', strtolower($uri)), 0, 10);
}

// Ein Drucker nach ID, ohne ID der Standard (erster). null, wenn keiner eingerichtet ist.
function netPrinter(?string $id = null): ?array
{
    foreach (netPrinters() as $printer) {
        if ($id === null || $id === '' || $printer['id'] === $id) {
            return $printer;
        }
    }
    return null;
}

function printerReady(): bool
{
    return netPrinters() !== [];
}

// Ältere Geräte (IPP 1.1, z. B. Xerox WorkCentre 7556) kennen media-col nicht: dann nur «media» (z. B. iso-a4-white)
function printerSimple(array $attributes): bool
{
    return $attributes !== [] && !isset($attributes['media-type-supported']) && !isset($attributes['media-col-supported']);
}

function printerOptions(array $printer): array
{
    return ['copies' => 1, 'sides' => $printer['sides'], 'media_col' => !printerSimple($printer['attributes']), 'media' => $printer['media'],
        'media_type' => $printer['media_type'], 'media_source' => $printer['media_source'], 'xerox_media_type' => $printer['xerox_media_type']];
}

// Vorgaben für einen neu erkannten Drucker: schweres Hochglanzpapier (gestrichen), beidseitig an der langen Kante.
function printerDefaults(array $attributes): array
{
    $defaults = ['media_type' => '', 'media_source' => '', 'media' => '', 'xerox_media_type' => '', 'sides' => 'two-sided-long-edge'];
    $best = 0;
    foreach ($attributes['media-type-supported'] ?? [] as $type) {
        $type = (string) $type;
        $score = strcasecmp($type, PRINTER_PAPER) === 0 ? 10
            : (preg_match('/hochglanz|glossy/i', $type) ? 2 : 0) + (preg_match('/schwer|heavy/i', $type) ? 2 : 0) + (preg_match('/gestrichen|coated/i', $type) ? 1 : 0);
        if ($score > $best) {
            [$best, $defaults['media_type']] = [$score, $type];
        }
    }
    if ($best < 3) {
        $defaults['media_type'] = '';
    }
    $model = (string) ($attributes['printer-make-and-model'][0] ?? '');
    if (printerSimple($attributes) && stripos($model, 'xerox') !== false) {
        // WorkCentre/AltaLink ohne Papiersorten über IPP: Papiersorte im Xerox-Druckkopf
        $defaults['xerox_media_type'] = 'HeavyGlossy';
    }
    $sides = array_map('strval', $attributes['sides-supported'] ?? []);
    if ($sides !== [] && !in_array('two-sided-long-edge', $sides, true)) {
        $defaults['sides'] = 'one-sided';
    }
    return $defaults;
}

// Welches Papier ein Drucker nimmt, lesbar (für die Auftragsseite)
function printerPaperLabel(array $printer): string
{
    if ($printer['xerox_media_type'] !== '') {
        return printerXeroxLabel($printer, $printer['xerox_media_type']);
    }
    if ($printer['media_type'] !== '') {
        return Ipp::label($printer['media_type']);
    }
    return $printer['media'] !== '' ? Ipp::label($printer['media']) : 'wie am Drucker eingestellt';
}

// Eigene Papiernamen für Custom1–7, so wie sie am Xerox heissen (dort «Benutzerdefiniert 1» … umbenannt)
const XEROX_CUSTOM_TYPES = ['Custom1', 'Custom2', 'Custom3', 'Custom4', 'Custom5', 'Custom6', 'Custom7'];

function printerXeroxLabel(array $printer, string $type): string
{
    $name = trim((string) ($printer['custom_names'][$type] ?? ''));
    return $name !== '' ? "$name ($type)" : Ipp::xeroxLabel($type);
}

function printerCustomNames(array $posted): array
{
    $names = [];
    foreach (XEROX_CUSTOM_TYPES as $type) {
        $name = mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) ($posted[$type] ?? ''))), 0, 60);
        if ($name !== '') {
            $names[$type] = $name;
        }
    }
    return $names;
}

function printerFromAnswer(string $uri, array $attributes, array $existing = []): array
{
    $printer = array_merge(PRINTER_FIELDS, printerDefaults($attributes), $existing);
    $printer['uri'] = $uri;
    $printer['id'] = $printer['id'] ?: printerId($uri);
    $printer['attributes'] = $attributes;
    $printer['checked_at'] = date('c');
    $printer['model'] = (string) ($attributes['printer-make-and-model'][0] ?? '');
    $printer['location'] = (string) ($attributes['printer-location'][0] ?? $attributes['printer-info'][0] ?? '');
    $printer['name'] = ($existing['name'] ?? '') ?: ($printer['model'] ?: (string) parse_url($uri, PHP_URL_HOST));
    return $printer;
}

// Adresse (IP, Name, mit oder ohne Port, oder ganze ipp://-Adresse) prüfen. Gibt ['uri' => …, 'attributes' => …] zurück oder wirft IppError.
function probePrinter(string $address, int $timeout = 5): array
{
    $address = trim($address);
    if (preg_match('#^ipps?://#i', $address)) {
        $uris = [$address];
    } elseif (preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9][a-z0-9.-]*)(:\d{1,5})?$/i', $address)) {
        $uris = array_map(static fn (string $path): string => "ipp://$address$path", PRINTER_PATHS);
    } else {
        throw new IppError('Gib eine IP-Adresse (z. B. 10.10.10.20) oder den Namen des Druckers ein.');
    }
    $last = null;
    foreach ($uris as $uri) {
        try {
            $attributes = (new Ipp($uri, $timeout))->printerAttributes();
            return ['uri' => $uri, 'attributes' => $attributes];
        } catch (IppError $e) {
            $last = $e;
            if (str_starts_with($e->getMessage(), 'Drucker nicht erreichbar')) {
                break; // keine Verbindung: andere Pfade nützen nichts
            }
        }
    }
    throw new IppError("Unter $address antwortet kein Drucker. " . ($last?->getMessage() ?? ''));
}

// Bereiche, die durchsucht werden: das eigene Netz des Servers (je Netzwerkkarte höchstens die 254 Nachbarn)
function printerNetworks(): array
{
    $networks = [];
    foreach (function_exists('net_get_interfaces') ? (net_get_interfaces() ?: []) : [] as $interface) {
        foreach ($interface['unicast'] ?? [] as $address) {
            $ip = (string) ($address['address'] ?? '');
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || str_starts_with($ip, '127.') || str_starts_with($ip, '169.254.')) {
                continue;
            }
            $mask = (string) ($address['netmask'] ?? '255.255.255.0');
            $bits = max(24, min(30, substr_count(decbin(ip2long($mask) ?: 0), '1') ?: 24));
            $networks[] = "$ip/$bits";
        }
    }
    return array_values(array_unique(array_map(static fn (string $n): string => normalizeNetwork($n), $networks)));
}

function normalizeNetwork(string $network): string
{
    $network = trim(str_replace('*', '0/24', $network));
    if (!preg_match('#^(\d{1,3}(?:\.\d{1,3}){3})/(\d{1,2})$#', $network, $m) || ip2long($m[1]) === false) {
        throw new IppError('Netzbereich wie 10.10.10.0/24 angeben.');
    }
    $bits = (int) $m[2];
    if ($bits < 22 || $bits > 32) {
        throw new IppError('Höchstens 1024 Adressen auf einmal durchsuchen (ab /22).');
    }
    $mask = (~0 << (32 - $bits)) & 0xFFFFFFFF;
    return long2ip(ip2long($m[1]) & $mask) . "/$bits";
}

// Netzbereich nach Druckern durchsuchen: erst wer Port 631 offen hat (alle gleichzeitig), dann nachfragen, ob es ein Drucker ist.
function discoverPrinters(array $networks, int $port = 631, float $wait = 2.0): array
{
    $sockets = [];
    foreach ($networks as $network) {
        [$base, $bits] = explode('/', normalizeNetwork($network));
        $start = ip2long($base);
        $count = 2 ** (32 - (int) $bits);
        for ($i = $count > 2 ? 1 : 0; $i < ($count > 2 ? $count - 1 : $count); $i++) {
            $ip = long2ip($start + $i);
            $socket = @stream_socket_client("tcp://$ip:$port", $errno, $error, 0, STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT);
            if ($socket !== false) {
                $sockets[$ip] = $socket;
            }
        }
    }
    $open = [];
    $deadline = microtime(true) + $wait;
    while ($sockets !== [] && ($left = $deadline - microtime(true)) > 0) {
        $write = array_values($sockets);
        $read = $except = null;
        if (@stream_select($read, $write, $except, 0, (int) min(200000, $left * 1e6)) === false) {
            break;
        }
        foreach ($write as $socket) {
            $ip = array_search($socket, $sockets, true);
            // beschreibbar heisst fertig: verbunden, wenn es eine Gegenstelle gibt
            if (@stream_socket_get_name($socket, true) !== false) {
                $open[] = $ip;
            }
            fclose($socket);
            unset($sockets[$ip]);
        }
    }
    foreach ($sockets as $socket) {
        fclose($socket);
    }
    sort($open, SORT_NATURAL);
    $found = [];
    foreach ($open as $ip) {
        try {
            $answer = probePrinter($port === 631 ? $ip : "$ip:$port", 4);
            $found[] = ['uri' => $answer['uri'], 'model' => (string) ($answer['attributes']['printer-make-and-model'][0] ?? ''),
                'location' => (string) ($answer['attributes']['printer-location'][0] ?? $answer['attributes']['printer-info'][0] ?? '')];
        } catch (IppError) {
            // Port offen, aber kein Drucker
        }
    }
    return $found;
}

// E-Mail «Druckaufträge warten»: geht beim Drucken und danach täglich, solange Aufträge im Drucker liegen.
// Empfänger: im Portal alle mit dem Recht «verwalten» (auch über Sonderrechte), dazu weitere Adressen. Text in der Verwaltung editierbar.
const PRINT_NOTIFY_SUBJECT = 'Kontaktkarten: {anzahl} Druckauftrag/Druckaufträge warten am Drucker';
const PRINT_NOTIFY_TEXT = "Hallo\n\nAm Drucker warten Kontaktkarten:\n\n{liste}\n\nBitte das Papier ins Fach legen, falls der Drucker danach fragt, "
    . "und die Blätter aus dem Ausgabefach nehmen.\nDiese E-Mail kommt täglich, solange noch Aufträge im Drucker sind.\n\nWarteschlange: {warteschlange}\n";
const PRINT_NOTIFY_HOUR = 7; // tägliche Erinnerung frühestens ab 7 Uhr

function printNotifySettings(): array
{
    $saved = store()->setting('print_notify') ?? [];
    return ['emails' => array_values(array_filter((array) ($saved['emails'] ?? []), 'is_string')),
        'subject' => (string) (($saved['subject'] ?? '') ?: PRINT_NOTIFY_SUBJECT), 'text' => (string) (($saved['text'] ?? '') ?: PRINT_NOTIFY_TEXT)];
}

// Adressen aus einem Textfeld (je Zeile, Komma oder Strichpunkt). Gibt [gültige, ungültige] zurück.
function parseEmails(string $text): array
{
    $valid = $invalid = [];
    foreach (preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $address) {
        $address = mb_strtolower(trim($address));
        filter_var($address, FILTER_VALIDATE_EMAIL) && strlen($address) <= 200 ? $valid[$address] = $address : $invalid[] = $address;
    }
    return [array_slice(array_values($valid), 0, 10), $invalid];
}

// Empfänger: [['name' => …, 'email' => …], …] und ein Fehlertext, falls die Konten nicht abrufbar sind
function printNotifyRecipients(): array
{
    $recipients = [];
    $error = null;
    if (config('mode') === 'plugin') {
        try {
            foreach (directory()->users() as $user) {
                if ($user['active'] && in_array('admin', $user['permissions'], true) && filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
                    $recipients[mb_strtolower($user['email'])] = ['name' => $user['name'], 'email' => $user['email']];
                }
            }
        } catch (Throwable $e) {
            $error = 'Die Administratoren lassen sich nicht abrufen: ' . $e->getMessage();
        }
    }
    foreach (printNotifySettings()['emails'] as $email) {
        $recipients[$email] ??= ['name' => $email, 'email' => $email];
    }
    return [array_values($recipients), $error];
}

// Platzhalter im Text ersetzen. $pending: Ausdrucke aus Store::pendingPrintouts()
function renderPrintNotify(string $template, array $pending): string
{
    $lines = [];
    foreach ($pending as $p) {
        $printer = netPrinter($p['printer_id']);
        $sheets = (int) ceil((int) $p['amount'] / config('cards_per_sheet'));
        $lines[] = '- Auftrag ' . $p['job_id'] . ': ' . (int) $p['amount'] . " Karten ($sheets A4-Blatt/Blätter) von {$p['actor']}, "
            . date('d.m.Y H:i', (int) strtotime($p['at'])) . ", Drucker «{$p['printer_name']}»"
            . ($printer !== null ? ', Papier ' . printerPaperLabel($printer) : '') . ($p['printer_job'] !== null ? ', Druckauftrag ' . (int) $p['printer_job'] : '');
    }
    return strtr($template, ['{anzahl}' => (string) count($pending), '{liste}' => implode("\n", $lines),
        '{warteschlange}' => rtrim((string) config('base_url'), '/') . '/printqueue.php', '{datum}' => date('d.m.Y')]);
}

// Schickt die E-Mail für alle wartenden Ausdrucke. Gibt die Namen der Empfänger zurück (leer: nichts geschickt).
function sendPrintNotify(): array
{
    $pending = store()->pendingPrintouts();
    if ($pending === []) {
        return [];
    }
    [$recipients, $error] = printNotifyRecipients();
    if ($error !== null) {
        error_log('Kontaktkarten Benachrichtigung: ' . $error);
    }
    if ($recipients === []) {
        return [];
    }
    $settings = printNotifySettings();
    try {
        $sent = mailer()->send(array_column($recipients, 'email'), renderPrintNotify($settings['subject'], $pending), renderPrintNotify($settings['text'], $pending));
    } catch (Throwable $e) {
        error_log('Kontaktkarten Benachrichtigung: ' . $e->getMessage());
        return [];
    }
    if (!$sent) {
        return [];
    }
    $names = array_column($recipients, 'name');
    store()->markPrintoutsNotified(array_column($pending, 'id'), implode(', ', $names));
    store()->saveSetting('print_notify_last', ['date' => date('Y-m-d')]);
    return $names;
}

// Fragt die Drucker nach den wartenden Ausdrucken und hakt erledigte ab
function refreshPendingPrintouts(): void
{
    markFinishedPrintouts(printQueue(store()->pendingPrintouts())[0]);
}

function markFinishedPrintouts(array $checked): void
{
    foreach ($checked as $p) {
        if (!$p['active'] && ($p['done_at'] ?? null) === null
            && in_array($p['state'], ['Gedruckt', 'Erledigt', 'Abgebrochen', 'Fehler', 'Drucker nicht mehr freigegeben'], true)) {
            store()->markPrintoutDone((int) $p['id']);
        }
    }
}

// Tägliche Erinnerung: einmal pro Tag ab 7 Uhr, nur wenn noch etwas im Drucker liegt. Läuft nach einem Seitenaufruf oder per cron.php.
function dailyPrintReminder(bool $force = false): array
{
    $last = store()->setting('print_notify_last')['date'] ?? '';
    if (!$force && ($last === date('Y-m-d') || (int) date('G') < PRINT_NOTIFY_HOUR)) {
        return [];
    }
    if (store()->pendingPrintouts() === []) {
        return [];
    }
    refreshPendingPrintouts();
    return sendPrintNotify();
}

// Druckt das PDF eines Auftrags. Gibt die Job-Nummer des Druckers zurück (oder null) oder wirft IppError.
// Danach: Ausdruck für die Warteschlange merken und die eingestellten Empfänger per E-Mail benachrichtigen.
function printJobOnPrinter(array $job, string $actor, float $dx, float $dy, ?string $printerId = null): ?int
{
    $printer = netPrinter($printerId);
    if ($printer === null) {
        throw new IppError(printerReady() ? 'Diesen Drucker gibt es nicht mehr.' : 'Es ist kein Drucker eingerichtet.');
    }
    $pdf = (new PdfBuilder(store(), config('base_url')))->cards($job['cards'], $dx, $dy, 'Kontaktkarten · Auftrag ' . $job['id']);
    // Immer genau ein Exemplar: jeden Gutschein darf es nur einmal geben
    $result = (new Ipp($printer['uri'], 120))->printPdf($pdf, 'Kontaktkarten Auftrag ' . $job['id'], $actor, printerOptions($printer));
    store()->registerDownload((int) $job['id'], $actor, 'PRINT');
    $printerJob = isset($result['job-id'][0]) ? (int) $result['job-id'][0] : null;
    store()->addPrintout((int) $job['id'], $printer['id'], $printer['name'], $printerJob, $actor);
    return $printerJob;
}

// Zustand der eigenen Ausdrucke: fragt jeden betroffenen Drucker einmal (offene und erledigte Aufträge).
// Gibt die Ausdrucke mit 'state' (Text), 'active' (bool) und 'ahead' (Aufträge davor) zurück, dazu Fehler je Drucker.
function printQueue(array $printouts): array
{
    $errors = [];
    $byPrinter = [];
    foreach ($printouts as $p) {
        $byPrinter[$p['printer_id']] = true;
    }
    $open = $done = [];
    foreach (array_keys($byPrinter) as $id) {
        $printer = netPrinter($id);
        if ($printer === null || $printer['id'] !== $id) {
            continue;
        }
        try {
            $ipp = new Ipp($printer['uri'], 8);
            $open[$id] = [];
            foreach ($ipp->jobs('not-completed') as $j) {
                $open[$id][(int) ($j['job-id'][0] ?? 0)] = (int) ($j['job-state'][0] ?? 0);
            }
            try {
                foreach ($ipp->jobs('completed', 100) as $j) {
                    $done[$id][(int) ($j['job-id'][0] ?? 0)] = (int) ($j['job-state'][0] ?? 0);
                }
            } catch (IppError) {
                // nicht jeder Drucker liefert erledigte Aufträge
            }
        } catch (IppError $e) {
            $errors[$id] = $printer['name'] . ': ' . $e->getMessage();
        }
    }
    foreach ($printouts as &$p) {
        $id = $p['printer_id'];
        $no = $p['printer_job'] !== null ? (int) $p['printer_job'] : null;
        $p['active'] = false;
        $p['ahead'] = 0;
        if (!isset($open[$id]) || $no === null) {
            $p['state'] = isset($errors[$id]) ? 'Drucker nicht erreichbar' : (($no === null && isset($open[$id])) ? 'Unbekannt' : 'Drucker nicht mehr freigegeben');
        } elseif (isset($open[$id][$no])) {
            $p['state'] = Ipp::jobState($open[$id][$no]);
            $p['active'] = true;
            $p['ahead'] = count(array_filter(array_keys($open[$id]), static fn (int $other): bool => $other < $no));
        } elseif (isset($done[$id][$no])) {
            $p['state'] = Ipp::jobState($done[$id][$no]);
        } else {
            $p['state'] = 'Erledigt';
        }
    }
    unset($p);
    return [$printouts, array_values($errors)];
}
