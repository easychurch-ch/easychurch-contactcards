<?php
declare(strict_types=1);

define('APP_DIR', dirname(__DIR__));

// TCPDF: eigene Schriften und Standardschrift, bevor die Bibliothek geladen wird.
define('K_TCPDF_EXTERNAL_CONFIG', true);
// Die PDF-Bibliothek darf nur freigegebene Ordner lesen.
define('K_ALLOWED_PATHS', [APP_DIR . DIRECTORY_SEPARATOR . 'assets', config('data_dir') . DIRECTORY_SEPARATOR . 'photos',
    config('data_dir') . DIRECTORY_SEPARATOR . 'brand']);
define('K_PATH_FONTS', realpath(APP_DIR . '/fonts') . DIRECTORY_SEPARATOR);
define('PDF_FONT_NAME_MAIN', 'montserrat');

require APP_DIR . '/vendor/autoload.php';
require __DIR__ . '/content.php';
require __DIR__ . '/photos.php';
require __DIR__ . '/Store.php';
require __DIR__ . '/PdfBuilder.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/landing.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/voucher.php';
require __DIR__ . '/Platform/Ticket.php';
require __DIR__ . '/Platform/PortalClient.php';
require __DIR__ . '/Platform/Identity.php';
require __DIR__ . '/Platform/UserDirectory.php';
require __DIR__ . '/Platform/Mailer.php';
require __DIR__ . '/Ipp.php';
require __DIR__ . '/printer.php';
require __DIR__ . '/nav.php';

// Eigener Sitzungsname; im Portal ein anderer als der des Portals
define('SESSION_NAME', config('session_name'));

date_default_timezone_set('Europe/Zurich');

function config(string $key): mixed
{
    static $config = null;
    $config ??= require APP_DIR . '/config.php';
    return $config[$key];
}

// Anmeldung, Benutzerliste und Mailversand: je nach Betrieb (config 'mode') der eigenständige oder der Plugin-Adapter
function directory(): UserDirectory
{
    static $directory = null;
    return $directory ??= config('mode') === 'plugin' ? new PluginDirectory(new PortalClient(config('api_url'), config('api_key'))) : new StandaloneDirectory();
}

function mailer(): Mailer
{
    static $mailer = null;
    return $mailer ??= config('mode') === 'plugin' ? new PluginMailer(new PortalClient(config('api_url'), config('api_key'))) : new StandaloneMailer();
}

function store(): Store
{
    static $store = null;
    return $store ??= new Store(config('data_dir'));
}

// Gemeinde-Gestaltung (Logos, Schriftzug), nicht im Repository: zuerst <Datenordner>/brand/, dann assets/.
//   logos/blau.svg, logos/weiss.svg (Seitenverhältnis 510 × 215), photos/voucher-claim.png (1400 × 480, durchsichtig)
// Fehlt eine Datei, lassen Karte, Vorschau und Willkommensseite sie einfach weg.
function brandFile(string $name): ?string
{
    foreach ([config('data_dir') . '/brand/' . $name, APP_DIR . '/assets/' . $name] as $path) {
        if (is_file($path)) {
            return $path;
        }
    }
    return null;
}

// Adresse für <img>: Dateien aus assets/ direkt, aus dem Datenordner eingebettet (der ist nicht abrufbar)
function brandSrc(string $name): ?string
{
    $path = brandFile($name);
    if ($path === null) {
        return null;
    }
    if (str_starts_with(str_replace('\\', '/', $path), str_replace('\\', '/', APP_DIR . '/assets/'))) {
        return 'assets/' . $name;
    }
    $type = str_ends_with($name, '.svg') ? 'image/svg+xml' : 'image/png';
    return 'data:' . $type . ';base64,' . base64_encode((string) file_get_contents($path));
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function startSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        // Eigener Ordner, damit andere Anwendungen die Anmeldung nicht vorzeitig aufräumen
        $sessions = config('data_dir') . '/sessions';
        if (!is_dir($sessions)) {
            mkdir($sessions, 0700, true);
        }
        session_save_path($sessions);
        ini_set('session.gc_maxlifetime', (string) ADMIN_SECONDS);
        ini_set('session.gc_probability', '1');
        session_name(SESSION_NAME);
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'cookie_path' => basePath(),
            'use_strict_mode' => true,
        ]);
    }
    $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

// Pfad der Anwendung auf diesem Server, z. B. /contactcards/
function basePath(): string
{
    return rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/') . '/';
}

function requireCsrf(): void
{
    startSession();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Die Seite ist abgelaufen. Bitte zurückgehen und neu laden.');
    }
}

// Bis SSO kommt, ist der Benutzername eine freie Eingabe.
function cleanUsername(string $name): string
{
    $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name));
    return mb_substr($name, 0, 60);
}

function remember(string $key, string $value): void
{
    setcookie($key, $value, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'httponly' => true]);
    $_COOKIE[$key] = $value;
}

// Druckerjustierung in mm (Korrektur der Innenseite), pro Browser gemerkt.
function offsetFrom(mixed $value): float
{
    $number = (float) str_replace(',', '.', (string) $value);
    return max(-10.0, min(10.0, round($number, 1)));
}

// Tägliche Erinnerung «Druckaufträge warten»: nach dem Ausliefern einer Seite prüfen (höchstens einmal pro Tag).
// Zuverlässiger: php cron.php regelmässig aufrufen (Aufgabenplanung).
if (PHP_SAPI !== 'cli') {
    register_shutdown_function(static function (): void {
        try {
            if ((store()->setting('print_notify_last')['date'] ?? '') === date('Y-m-d') || (int) date('G') < PRINT_NOTIFY_HOUR) {
                return;
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            dailyPrintReminder();
        } catch (Throwable $e) {
            error_log('Kontaktkarten Erinnerung: ' . $e->getMessage());
        }
    });
}

