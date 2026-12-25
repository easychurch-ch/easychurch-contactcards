<?php
// Einfache Tests ohne Framework:  php tests/run.php
declare(strict_types=1);

$tmp = sys_get_temp_dir() . '/contactcards-test-' . bin2hex(random_bytes(4));
mkdir($tmp, 0777, true);
putenv("CONTACTCARDS_DATA_DIR=$tmp/data");
putenv('CONTACTCARDS_MODE=standalone');
require __DIR__ . '/../src/bootstrap.php';

$failed = 0;
function check(string $name, bool $ok): void
{
    global $failed;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    $failed += $ok ? 0 : 1;
}
function throwsOf(callable $f): ?string
{
    try {
        $f();
    } catch (Throwable $e) {
        return $e::class;
    }
    return null;
}
function jwt(array $claims, string $secret = 'geheim', string $alg = 'HS256'): string
{
    $head = Ticket::encode(json_encode(['alg' => $alg, 'typ' => 'JWT']));
    $body = Ticket::encode(json_encode($claims));
    return "$head.$body." . Ticket::encode(hash_hmac('sha256', "$head.$body", $secret, true));
}
$now = time();
$good = ['iss' => 'easychurch', 'aud' => 'contactcards', 'sub' => '7', 'exp' => $now + 60, 'jti' => 'abc',
    'user' => ['id' => '7', 'name' => 'Anna Muster', 'email' => 'a@example.ch', 'level' => 'staff', 'active' => true,
        'permissions' => ['view']]];

echo "Ticket\n";
check('gültiges Ticket wird geprüft', Ticket::decode(jwt($good), 'geheim', 'contactcards', 'easychurch')['verified'] === true);
check('ohne Secret: nicht geprüft', Ticket::decode(jwt($good), null, 'contactcards')['verified'] === false);
check('falsches Secret', throwsOf(fn () => Ticket::decode(jwt($good, 'anders'), 'geheim', 'contactcards')) === TicketError::class);
check('alg none wird abgelehnt', throwsOf(fn () => Ticket::decode(jwt($good, '', 'none'), 'geheim', 'contactcards')) === TicketError::class);
check('abgelaufen', throwsOf(fn () => Ticket::decode(jwt(['exp' => $now - 60] + $good), 'geheim', 'contactcards')) === TicketError::class);
check('exp zu weit in der Zukunft', throwsOf(fn () => Ticket::decode(jwt(['exp' => $now + 99999] + $good), 'geheim', 'contactcards')) === TicketError::class);
check('andere App (aud)', throwsOf(fn () => Ticket::decode(jwt(['aud' => 'andere'] + $good), 'geheim', 'contactcards')) === TicketError::class);
check('anderer Aussteller (iss)', throwsOf(fn () => Ticket::decode(jwt($good), 'geheim', 'contactcards', 'fremd')) === TicketError::class);
check('jti fehlt', throwsOf(fn () => Ticket::decode(jwt(array_diff_key($good, ['jti' => 1])), 'geheim', 'contactcards')) === TicketError::class);
check('kein JWT', throwsOf(fn () => Ticket::decode('abc', 'geheim', 'contactcards')) === TicketError::class);
check('veränderte Nutzdaten', throwsOf(function () use ($good) {
    [$h, , $s] = explode('.', jwt($good));
    Ticket::decode("$h." . Ticket::encode(json_encode(['user' => ['permissions' => ['admin']]] + $good)) . ".$s", 'geheim', 'contactcards');
}) === TicketError::class);

echo "Rechte und Weiterleitung\n";
$user = $good['user'];
$login = PluginIdentity::loginFromTicketUser($user, 'contactcards', null, 100);
check('view', $login !== null && $login['rights'] === ['view'] && $login['id'] === '7');
check('Zuordnung statt Liste', PluginIdentity::loginFromTicketUser(['permissions' => ['redeem' => true, 'admin' => false]] + $user, 'contactcards', null, 100)['rights'] === ['redeem']);
check('ohne Recht der App', PluginIdentity::loginFromTicketUser(['permissions' => ['plugin.contactcards.view']] + $user, 'contactcards', null, 100) === null);
check('inaktiver Benutzer', PluginIdentity::loginFromTicketUser(['active' => false] + $user, 'contactcards', null, 100) === null);
check('Name ohne Steuerzeichen', !str_contains(PluginIdentity::loginFromTicketUser(['name' => "A\tB\nC"] + $user, 'contactcards', null, 100)['name'], "\t"));
check('Zielseite erlaubt', PluginIdentity::landingPath('manage.php') === 'manage.php' && PluginIdentity::landingPath('/job.php?id=3') === 'job.php?id=3');
check('Zielseite: keine fremde Adresse', PluginIdentity::landingPath('https://evil.example/x') === 'index.php');
check('Zielseite: kein Ausbruch', PluginIdentity::landingPath('../../etc/passwd') === 'index.php' && PluginIdentity::landingPath('start.php') === 'index.php');

echo "Datenbank\n";
// Alte Datenbank ohne Version und ohne user_id
mkdir("$tmp/old", 0777, true);
$old = new PDO("sqlite:$tmp/old/contactcards.sqlite");
$old->exec('CREATE TABLE jobs (id INTEGER PRIMARY KEY, username TEXT NOT NULL, created_at TEXT NOT NULL, downloads INTEGER NOT NULL DEFAULT 0)');
$old->exec("INSERT INTO jobs (username, created_at) VALUES ('alt', '2026-01-01')");
$old = null;
$store = new Store("$tmp/old");
check('alte Datenbank wird migriert', $store->schemaVersion() === Store::SCHEMA);
check('alter Auftrag bleibt', $store->job(1)['username'] === 'alt' && $store->job(1)['user_id'] === null);
check('zweites Öffnen ändert nichts', (new Store("$tmp/old"))->schemaVersion() === Store::SCHEMA);
$id = $store->createJob('Anna', ['01' => 5], 2026, '7');
check('Auftrag mit Portal-ID', $store->job($id)['user_id'] === '7' && count($store->jobsOfUser('7')) === 1 && $store->jobsOfUser('8') === []);
check('Ticket nur einmal', $store->useTicket('t1', $now + 60) === true && $store->useTicket('t1', $now + 60) === false);

echo "Portal-Schnittstelle\n";
$seen = [];
$client = new PortalClient('http://portal/api/plugin/v1', 'schluessel', function (string $url, array $headers, string $body) use (&$seen): array {
    $seen = [$url, $headers, $body];
    return [200, '{"user":{"id":"7"}}'];
});
check('Ticket einlösen', $client->redeemTicket('xyz')['user']['id'] === '7' && $seen[0] === 'http://portal/api/plugin/v1/ticket'
    && in_array('Authorization: Bearer schluessel', $seen[1], true) && $seen[2] === '{"ticket":"xyz"}');
check('Ablehnung', throwsOf(fn () => (new PortalClient('http://p', 'k', fn () => [401, '{}']))->redeemTicket('x')) === PortalError::class);
check('ohne Schlüssel', throwsOf(fn () => new PortalClient('http://p', '')) === PortalError::class);
check('Benutzerliste ohne Portal', throwsOf(fn () => (new PluginDirectory())->users()) === NotAvailable::class);
$pages = [];
$directory = new PluginDirectory(new PortalClient('http://portal/api/plugin/v1', 'k', function (string $url) use (&$pages): array {
    $pages[] = $url;
    $page = str_ends_with($url, '&page=2') ? 2 : 1;
    return [200, json_encode(['data' => [['id' => $page, 'name' => "P$page", 'email' => "p$page@x.ch", 'active' => true, 'permissions' => $page === 1 ? ['view', 'admin'] : ['view']]],
        'meta' => ['page' => $page, 'last_page' => 2]])];
}));
$listed = $directory->users();
check('Benutzerliste seitenweise mit Rechten', count($listed) === 2 && $listed[0]['permissions'] === ['view', 'admin'] && count($pages) === 2
    && str_contains($pages[0], '/users?active=1&per_page=200&page=1'));
$mailSeen = [];
$mailer = new PluginMailer(new PortalClient('http://portal/api/plugin/v1', 'schluessel', function (string $url, array $headers, string $body) use (&$mailSeen): array {
    $mailSeen = [$url, json_decode($body, true)];
    return [200, '{"ok":true,"sent":2}'];
}));
check('Mail über das Portal', $mailer->send(['a@b.ch', 'c@d.ch'], 'Betreff', 'Text') && $mailSeen[0] === 'http://portal/api/plugin/v1/mail'
    && $mailSeen[1] === ['to' => ['a@b.ch', 'c@d.ch'], 'subject' => 'Betreff', 'text' => 'Text']);
check('Mail ohne Empfänger', $mailer->send([], 's', 't') === false);

echo "Hooks\n";
require __DIR__ . '/../src/Hooks.php';
$ts = (string) $now;
$sig = 'sha256=' . hash_hmac('sha256', $ts . '.{"a":1}', 'geheim');
check('Signatur gültig', hookSignatureValid('{"a":1}', $sig, 'geheim', $ts));
check('Signatur: anderer Inhalt', !hookSignatureValid('{"a":2}', $sig, 'geheim', $ts));
check('Signatur: ohne Zeitstempel im Inhalt (alt) falsch', !hookSignatureValid('{"a":1}', 'sha256=' . hash_hmac('sha256', '{"a":1}', 'geheim'), 'geheim', $ts));
check('Signatur: falscher Zeitstempel', !hookSignatureValid('{"a":1}', $sig, 'geheim', (string) ($now - 1)));
check('Signatur: zu alt', !hookSignatureValid('{"a":1}', 'sha256=' . hash_hmac('sha256', ($now - 400) . '.{"a":1}', 'geheim'), 'geheim', (string) ($now - 400)));
check('Signatur: leer/ohne Secret', !hookSignatureValid('{"a":1}', '', 'geheim', $ts) && !hookSignatureValid('{"a":1}', $sig, '', $ts));
check('Geplante Aufgabe: unbekannt', hookTask(['event' => 'task', 'task' => 'x'])[0] === 1 && hookTask(['event' => 'install', 'task' => 'print-reminder'])[0] === 1);
foreach (json_decode((string) file_get_contents(__DIR__ . '/../plugin.json'), true)['tasks'] as $task) {
    check('Geplante Aufgabe: Datei zu ' . $task['key'], is_file(__DIR__ . '/../' . $task['path']));
}

echo "Weiterleitung\n";
check('https erlaubt', cleanRedirect('https://www.pfimi-sg.ch/welcome-04') === 'https://www.pfimi-sg.ch/welcome-04');
check('javascript/ftp/relativ/leer abgelehnt', cleanRedirect('javascript:alert(1)') === '' && cleanRedirect('ftp://a.ch/') === '' && cleanRedirect('/x') === '' && cleanRedirect('') === '' && cleanRedirect("https://a.ch/ x") === '');
check('Herkunft angehängt', redirectTarget('https://a.ch/x', '04') === 'https://a.ch/x?utm_source=karte&utm_medium=qr&utm_campaign=karte-04');
check('bestehende Query und Anker bleiben', redirectTarget('https://a.ch/x?y=1#top', '04') === 'https://a.ch/x?y=1&utm_source=karte&utm_medium=qr&utm_campaign=karte-04#top');
check('ohne Adresse keine Weiterleitung', redirectTarget('', '04') === null);

echo "Willkommensseiten\n";
$def = landingDefaults();
check('alle Karten mit Vorschlag haben Titel und Einleitung', count(array_filter($def, fn ($p) => isset($p['ok']['h1'], $p['ok']['lead']))) === count($def));
check('Felder von ok und draft überschneiden sich nie', array_reduce($def, fn ($c, $p) => $c && array_intersect_key($p['ok'], $p['draft']) === [], true));
check('alle Schlüssel sind bekannte Felder', array_reduce($def, fn ($c, $p) => $c && array_diff(array_keys($p['ok'] + $p['draft']), array_keys(landingFields())) === [], true));
check('Vorschläge halten die Höchstlängen der Verwaltung ein', array_reduce($def, fn ($c, $p) => $c && array_filter($p['ok'] + $p['draft'], fn ($v, $k) => mb_strlen($v) > landingFields()[$k][1], ARRAY_FILTER_USE_BOTH) === [], true)
    && array_reduce(defaultDesigns(), fn ($c, $d) => $c && array_filter(CARD_FIELDS, fn ($f, $k) => mb_strlen($d[$k]) > $f[1], ARRAY_FILTER_USE_BOTH) === [], true));
$m = mergeFields(['ok' => ['a' => 'A'], 'draft' => ['b' => 'B']], [], ['a', 'b', 'c']);
check('Vorschlag: ok freigegeben, draft Entwurf, Rest fehlt', $m['a'] === ['v' => 'A', 'draft' => false] && $m['b'] === ['v' => 'B', 'draft' => true] && !isset($m['c']));
$m = mergeFields(['ok' => ['a' => 'A'], 'draft' => ['b' => 'B']], ['a' => ['v' => 'X'], 'b' => ['v' => 'Y', 'ok' => true], 'c' => ['v' => '', 'ok' => true]], ['a', 'b', 'c']);
check('gespeichert: ohne Haken Entwurf, mit Haken freigegeben, leer bleibt leer', $m['a'] === ['v' => 'X', 'draft' => true] && $m['b'] === ['v' => 'Y', 'draft' => false] && $m['c']['v'] === '');
check('Entwurf wird mit Hinweis markiert und maskiert', str_contains(lt(['x' => ['v' => '<b>', 'draft' => true]], 'x'), 'class="dr"') && str_contains(lt(['x' => ['v' => '<b>', 'draft' => true]], 'x'), '&lt;b&gt;') && !str_contains(lt(['x' => ['v' => 'ok', 'draft' => false]], 'x'), 'dr'));
$s = landingStrings('de') + ['lang' => 'de'];
check('nächster Gottesdienst: Sonntag vor Beginn heute, danach in einer Woche', str_contains(nextService($s, new DateTimeImmutable('2026-12-20 09:00', new DateTimeZone('Europe/Zurich'))), '20. Dezember') && str_contains(nextService($s, new DateTimeImmutable('2026-12-20 10:00', new DateTimeZone('Europe/Zurich'))), '27. Dezember') && str_contains(nextService($s, new DateTimeImmutable('2026-12-23', new DateTimeZone('Europe/Zurich'))), '27. Dezember'));

echo "Gestaltung der Gemeinde (Logos, Schriftzug)\n";
$brandDir = config('data_dir') . '/brand/logos';
check('ohne Logo: keine Datei', is_file(APP_DIR . '/assets/logos/blau.svg') || brandFile('logos/blau.svg') === null);
$ids = array_keys(designs());
$pdf = (new PdfBuilder(store(), 'https://karten.example.ch'))->cards([['number' => date('Y') . '-' . $ids[0] . '-0001', 'design' => $ids[0]]], 0.0, 0.0, 'Test');
check('Karte entsteht auch ohne Logos und Schriftzug', str_starts_with($pdf, '%PDF'));
mkdir($brandDir, 0777, true);
file_put_contents("$brandDir/blau.svg", '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 510 215"><rect width="510" height="215"/></svg>');
check('Logo aus dem Datenordner hat Vorrang', brandFile('logos/blau.svg') === "$brandDir/blau.svg");
check('Logo aus dem Datenordner wird eingebettet', str_starts_with((string) brandSrc('logos/blau.svg'), 'data:image/svg+xml;base64,'));

echo "Netzwerkdrucker (IPP)\n";
check('ipp:// wird zu http://…:631', Ipp::httpUrl('ipp://10.10.10.20/ipp/print') === 'http://10.10.10.20:631/ipp/print'
    && Ipp::httpUrl('ipps://drucker.local') === 'https://drucker.local:631/ipp/print');
check('falsche Adresse', throwsOf(fn () => new Ipp('http://10.10.10.20')) === IppError::class);
$ippLog = "$tmp/ipp-request.bin";
$port = 18631;
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/fake-ipp.php'], [1 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'], 2 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w']],
    $pipes, null, ['FAKE_IPP_LOG' => $ippLog] + getenv());
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100000);
}
$ipp = new Ipp("ipp://127.0.0.1:$port/ipp/print");
$caps = $ipp->printerAttributes();
check('Drucker abfragen: Modell', ($caps['printer-make-and-model'][0] ?? '') === 'Xerox WorkCentre Test');
check('Drucker abfragen: Papierarten inkl. eigener Name', ($caps['media-type-supported'] ?? []) === ['stationery', 'stationery-heavyweight-coated', 'Schweres Hochglanzpapier (gestrichen)']);
check('Sammlungen werden übersprungen', !isset($caps['media-type']) && ($caps['sides-supported'] ?? []) === ['one-sided', 'two-sided-long-edge']);
check('Zustand als Zahl', ($caps['printer-state'][0] ?? 0) === 3);
$job = $ipp->printPdf('%PDF-1.4 test', 'Kontaktkarten Auftrag 1', 'Anna Muster', ['sides' => 'two-sided-long-edge', 'media_type' => 'Schweres Hochglanzpapier (gestrichen)', 'media_source' => 'tray-1']);
$sent = (string) file_get_contents($ippLog);
check('Druck: Job-Nummer', ($job['job-id'][0] ?? 0) === 4711);
check('Druck: Print-Job mit PDF am Schluss', unpack('n', substr($sent, 2, 2))[1] === 2 && str_ends_with($sent, "\x03%PDF-1.4 test"));
check('Druck: beidseitig, A4, eigene Papierart als Name', str_contains($sent, 'two-sided-long-edge') && str_contains($sent, "\x42\x00\x00\x00\x25Schweres Hochglanzpapier (gestrichen)")
    && str_contains($sent, 'x-dimension') && str_contains($sent, pack('N', 21000)) && str_contains($sent, "\x44\x00\x00\x00\x06tray-1"));
check('Druck: IPP 1.1 (ältere Xerox)', substr($sent, 0, 2) === "\x01\x01");
$ipp->printPdf('%PDF-1.4 alt', 'Auftrag 2', 'Anna', ['sides' => 'two-sided-long-edge', 'media_col' => false, 'media' => 'iso-a4-white', 'media_type' => 'glossy']);
$sent2 = (string) file_get_contents($ippLog);
check('Druck ohne media-col: nur «media»', str_contains($sent2, "\x44\x00\x05media\x00\x0ciso-a4-white") && !str_contains($sent2, 'media-col') && !str_contains($sent2, 'glossy'));
$ipp->printPdf('%PDF-1.4 glanz', 'Auftrag 3', 'Anna', ['sides' => 'two-sided-long-edge', 'media_col' => false, 'xerox_media_type' => 'HeavyGlossy']);
$sent3 = (string) file_get_contents($ippLog);
check('Xerox-Kopf: Papiersorte, Duplex, PDF danach', str_contains($sent3, 'application/octet-stream')
    && str_contains($sent3, "\x1B%-12345X@PJL JOB NAME=\"Auftrag 3\"\r\n@PJL COMMENT XRXbegin\r\n@PJL COMMENT OID_ATT_DEFAULT_MEDIUM_TYPE \"HeavyGlossy\";")
    && str_contains($sent3, "@PJL SET BINDING=LONGEDGE\r\n@PJL ENTER LANGUAGE=PDF\r\n%PDF-1.4 glanz\x1B%-12345X@PJL EOJ"));
check('Xerox-Kopf: nur bekannte Papiersorten', throwsOf(fn () => Ipp::xeroxPjl('%PDF', "Glanz\r\n@PJL", '', 'x')) === IppError::class);
check('Druck: immer nur ein Exemplar', str_contains($sent, "\x21\x00\x06copies\x00\x04" . pack('N', 1)));
$probe = probePrinter("127.0.0.1:$port");
check('Adresse prüfen: findet den Drucker unter /ipp/print', $probe['uri'] === "ipp://127.0.0.1:$port/ipp/print" && ($probe['attributes']['printer-make-and-model'][0] ?? '') === 'Xerox WorkCentre Test');
check('Adresse prüfen: Unsinn abgelehnt', throwsOf(fn () => probePrinter('10.10.10.20; rm')) === IppError::class);
$scan = discoverPrinters(['127.0.0.1/32'], $port, 1.0);
check('Im Netz suchen: Drucker gefunden', count($scan) === 1 && $scan[0]['model'] === 'Xerox WorkCentre Test');
check('Im Netz suchen: leerer Bereich', discoverPrinters(['127.0.0.2/32'], 1, 0.5) === []);
$queue = $ipp->jobs();
check('Warteschlange: Aufträge einzeln', count($queue) === 2 && $queue[1]['job-id'][0] === 4711 && $queue[1]['job-state'][0] === 5 && Ipp::jobState(5) === 'Wird gedruckt');
saveNetPrinters([printerFromAnswer($probe['uri'], $probe['attributes'])]);
$fakeId = netPrinter()['id'];
$qJob = store()->createJob('Queue', ['01' => 5]);
store()->addPrintout($qJob, $fakeId, 'Sekretariat', 4711, 'Queue');
store()->addPrintout($qJob, $fakeId, 'Sekretariat', 4600, 'Queue');
store()->addPrintout($qJob, $fakeId, 'Sekretariat', 4500, 'Queue');
[$states, $queueErrors] = printQueue(store()->printoutsOf([$qJob]));
check('Warteschlange: Zustand je Ausdruck', $queueErrors === [] && $states[2]['state'] === 'Wird gedruckt' && $states[2]['active'] && $states[2]['ahead'] === 1
    && $states[1]['state'] === 'Gedruckt' && $states[0]['state'] === 'Erledigt');
check('Wartende Ausdrucke vor der Abfrage', count(store()->pendingPrintouts()) === 3);
refreshPendingPrintouts();
$pending = store()->pendingPrintouts();
check('Erledigte abgehakt, offener bleibt', count($pending) === 1 && (int) $pending[0]['printer_job'] === 4711);
$mailText = renderPrintNotify(PRINT_NOTIFY_TEXT, $pending);
check('E-Mail-Text mit Liste', str_contains($mailText, "- Auftrag $qJob: 5 Karten (1 A4-Blatt/Blätter) von Queue")
    && str_contains($mailText, 'Drucker «Sekretariat», Papier Schweres Hochglanzpapier (gestrichen), Druckauftrag 4711') && str_contains($mailText, '/printqueue.php')
    && renderPrintNotify('{anzahl} warten', $pending) === '1 warten');
store()->saveSetting('print_notify', ['emails' => ['sekretariat@example.ch'], 'subject' => '', 'text' => 'Eigener Text {anzahl}']);
check('Empfänger eigenständig aus der Liste, eigener Text', printNotifyRecipients() === [[['name' => 'sekretariat@example.ch', 'email' => 'sekretariat@example.ch']], null]
    && printNotifySettings()['text'] === 'Eigener Text {anzahl}' && printNotifySettings()['subject'] === PRINT_NOTIFY_SUBJECT);
check('Adressen prüfen', parseEmails("a@b.ch, A@B.ch\nfalsch") === [['a@b.ch'], ['falsch']]);
store()->saveSetting('print_notify_last', ['date' => date('Y-m-d')]);
check('Erinnerung höchstens einmal pro Tag', dailyPrintReminder() === []);
store()->deleteSetting('printers');
store()->deleteSetting('print_notify');
$added = printerFromAnswer($probe['uri'], $probe['attributes']);
check('Neuer Drucker: Standardpapier schweres Hochglanzpapier (gestrichen)', $added['media_type'] === 'Schweres Hochglanzpapier (gestrichen)'
    && $added['sides'] === 'two-sided-long-edge' && $added['xerox_media_type'] === '' && $added['name'] === 'Xerox WorkCentre Test');
proc_terminate($server);
check('Drucker nicht erreichbar: verständlicher Fehler', throwsOf(fn () => (new Ipp('ipp://127.0.0.1:1/ipp/print', 2))->printerAttributes()) === IppError::class);
check('ohne Drucker kein Knopf', printerReady() === false);
check('Netzbereich: auf Netz gerundet, zu gross abgelehnt', normalizeNetwork('10.10.10.20/24') === '10.10.10.0/24' && normalizeNetwork('10.10.10.*') === '10.10.10.0/24'
    && throwsOf(fn () => normalizeNetwork('10.0.0.0/8')) === IppError::class);
$xerox = printerDefaults(['printer-make-and-model' => ['Xerox WorkCentre 7556 v1'], 'media-supported' => ['iso-a4-white']]);
check('Xerox ohne Papiersorten: HeavyGlossy im Druckkopf', $xerox['xerox_media_type'] === 'HeavyGlossy' && $xerox['media_type'] === ''
    && printerPaperLabel(array_merge(PRINTER_FIELDS, $xerox)) === 'Schweres Hochglanzpapier (gestrichen) (HeavyGlossy)');
check('IPP-Drucker: schwer + glänzend bevorzugt', printerDefaults(['media-type-supported' => ['stationery', 'stationery-glossy', 'stationery-heavyweight-glossy']])['media_type'] === 'stationery-heavyweight-glossy');
check('Kein passendes Papier: wie am Drucker', printerDefaults(['media-type-supported' => ['stationery', 'labels'], 'media-col-supported' => ['media-type']])['media_type'] === '');
store()->saveSetting('printer', ['uri' => 'ipp://10.10.10.20/ipp/print', 'xerox_media_type' => 'HeavyGlossy', 'fremd' => 'x']);
store()->saveSetting('printer_caps', ['at' => '2026-12-20T22:00:00+01:00', 'attributes' => ['printer-make-and-model' => ['Xerox WorkCentre 7556']]]);
$old = netPrinters();
check('Alte Einstellung (ein Drucker) wird übernommen', printerReady() && count($old) === 1 && $old[0]['name'] === 'Xerox WorkCentre 7556'
    && $old[0]['xerox_media_type'] === 'HeavyGlossy' && $old[0]['sides'] === 'two-sided-long-edge' && !isset($old[0]['fremd']));
saveNetPrinters([...$old, printerFromAnswer('ipp://10.10.10.21/ipp', ['media-type-supported' => ['stationery-heavyweight-coated']])]);
check('Mehrere Drucker, erster ist Standard', count(netPrinters()) === 2 && netPrinter()['uri'] === 'ipp://10.10.10.20/ipp/print'
    && netPrinter(printerId('ipp://10.10.10.21/ipp'))['media_type'] === 'stationery-heavyweight-coated' && netPrinter('gibtsnicht') === null);
$named = array_merge(PRINTER_FIELDS, ['xerox_media_type' => 'Custom1', 'custom_names' => printerCustomNames(['Custom1' => ' A4, Hochglanz 120G ', 'Custom9' => 'x', 'Custom2' => "A\r\nB"])]);
check('Eigene Papiernamen Custom1–7', $named['custom_names'] === ['Custom1' => 'A4, Hochglanz 120G', 'Custom2' => 'A B']
    && printerPaperLabel($named) === 'A4, Hochglanz 120G (Custom1)' && printerXeroxLabel($named, 'Custom3') === 'Custom3');
check('Drucker ohne Modell heisst wie die Adresse', netPrinters()[1]['name'] === '10.10.10.21');

echo "Konfiguration\n";
putenv('CONTACTCARDS_MODE=plugin');
putenv('CONTACTCARDS_DATA_DIR');
$_SERVER += ['HTTP_HOST' => 'kirche.example.ch'];
$_SERVER['SCRIPT_NAME'] = '/easychurch/plugins/contactcards/welcome/_page.php';
unset($_SERVER['HTTPS']);
$plugin = require __DIR__ . '/../config.php';
check('Adresse aus dem Pfad', $plugin['base_url'] === 'http://kirche.example.ch/easychurch/plugins/contactcards'
    && $plugin['portal_url'] === 'http://kirche.example.ch/easychurch' && $plugin['api_url'] === 'http://kirche.example.ch/easychurch/api/plugin/v1');
check('eigener Sitzungsname', $plugin['session_name'] === 'contactcards_session');
check('Datenordner nicht unter plugins/', str_ends_with($plugin['data_dir'], '/plugin-data/contactcards'));
putenv('CONTACTCARDS_BASE_URL=https://karten.example.ch/');
check('Kurzadresse hat Vorrang', (require __DIR__ . '/../config.php')['base_url'] === 'https://karten.example.ch');
putenv('CONTACTCARDS_BASE_URL');
$_SERVER['SCRIPT_NAME'] = '/irgendwo/index.php';
check('Plugin ohne Adresse: Fehler', throwsOf(fn () => require __DIR__ . '/../config.php') === RuntimeException::class);
putenv('CONTACTCARDS_MODE=standalone');
$_SERVER['HTTPS'] = 'on';
$_SERVER['SCRIPT_NAME'] = '/karten/welcome/_page.php';
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__) . '/welcome/_page.php';
check('eigenständig: Adresse der laufenden App (aus Unterordner)', (require __DIR__ . '/../config.php')['base_url'] === 'https://kirche.example.ch/karten');
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__) . '/index.php';
check('eigenständig: Adresse im Wurzelordner', (require __DIR__ . '/../config.php')['base_url'] === 'https://kirche.example.ch');
unset($_SERVER['HTTPS']);
putenv('CONTACTCARDS_MODE=quatsch');
check('Unbekannter Betrieb', throwsOf(fn () => require __DIR__ . '/../config.php') === RuntimeException::class);

// Aufräumen (unter Windows müssen die Datenbanken zuerst geschlossen sein)
$store = $client = null;
gc_collect_cycles();
$rm = static function (string $path) use (&$rm): void {
    foreach (glob($path . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
        if (in_array(basename($f), ['.', '..'], true)) {
            continue;
        }
        is_dir($f) ? $rm($f) : unlink($f);
    }
    @rmdir($path);
};
$rm($tmp);
echo $failed === 0 ? "\nAlle Tests bestanden.\n" : "\n$failed Test(s) fehlgeschlagen.\n";
exit($failed === 0 ? 0 : 1);
