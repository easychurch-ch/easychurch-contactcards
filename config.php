<?php
declare(strict_types=1);

// Einstellungen von Kontaktkarten. Rangfolge (das Erste gewinnt):
//   1. Umgebungsvariable CONTACTCARDS_<NAME> (Grossbuchstaben)
//   2. config.local.php   (eigene Werte, nicht im Git; Vorlage: config.example.php)
//   3. easychurch.key.php     (vom Portal bei der Installation angelegt: api_key, secret, api_url, portal_url, app_url)
//   4. Konfigurationsmaske des Portals (GET /api/plugin/v1/config, kurz zwischengespeichert; nur im Plugin-Betrieb)
//   5. Vorgabe

$readPhp = static function (string $name): array {
    // Der Server merkt sich PHP-Dateien (OPcache): Schlüsseldatei immer frisch lesen
    if (function_exists('opcache_invalidate') && is_file(__DIR__ . "/$name")) {
        @opcache_invalidate(__DIR__ . "/$name", true);
    }
    $value = is_file(__DIR__ . "/$name") ? require __DIR__ . "/$name" : [];
    return is_string($value) ? ['api_key' => trim($value)] : (is_array($value) ? $value : []);
};
$sources = [$readPhp('config.local.php'), $readPhp('easychurch.key.php')];
$pick = static function (string $name, mixed $default = null) use ($sources): mixed {
    $env = getenv('CONTACTCARDS_' . strtoupper($name));
    if ($env !== false && $env !== '') {
        return $env;
    }
    foreach ($sources as $source) {
        if (isset($source[$name]) && $source[$name] !== '') {
            return $source[$name];
        }
    }
    return $default;
};

$mode = (string) $pick('mode', getenv('CONTACTCARDS_MODE') === false && ($sources[1]['api_key'] ?? '') !== '' ? 'plugin' : 'standalone');
if (!in_array($mode, ['standalone', 'plugin'], true)) {
    throw new RuntimeException("Unbekannter Betrieb «{$mode}». Erlaubt: standalone, plugin.");
}
$pluginId = (string) $pick('plugin_id', 'contactcards');

// Felder aus der Konfigurationsmaske des Portals. Bei Fehlern gilt weiter, was schon da ist.
if ($mode === 'plugin' && ($sources[1]['api_key'] ?? '') !== '' && !empty($sources[1]['api_url'])) {
    $cache = sys_get_temp_dir() . '/contactcards-config-' . substr(hash('sha256', $sources[1]['api_key']), 0, 16) . '.json';
    $portalConfig = is_file($cache) && filemtime($cache) > time() - 60 ? json_decode((string) file_get_contents($cache), true) : null;
    if (!is_array($portalConfig) && function_exists('curl_init')) {
        $curl = curl_init(rtrim((string) $sources[1]['api_url'], '/') . '/config');
        curl_setopt_array($curl, [CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $sources[1]['api_key'], 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 4, CURLOPT_FOLLOWLOCATION => false]);
        $body = curl_exec($curl);
        $ok = $body !== false && curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200;
        curl_close($curl);
        $decoded = $ok ? json_decode((string) $body, true) : null;
        if (is_array($decoded)) {
            // Antwort entweder {"config": {…}} oder die Felder direkt
            $portalConfig = is_array($decoded['config'] ?? null) ? $decoded['config'] : $decoded;
            @file_put_contents($cache, json_encode($portalConfig), LOCK_EX);
        }
    }
    if (is_array($portalConfig)) {
        $sources[] = $portalConfig;
    }
}

// Im Plugin-Betrieb liegt die App unter  <Portal>/plugins/<id>/  . Daraus ergeben sich Adressen und Portal.
$derived = null;
if (isset($_SERVER['HTTP_HOST'], $_SERVER['SCRIPT_NAME'])
    && preg_match('#^(.*?)/plugins/' . preg_quote($pluginId, '#') . '(?:/|$)#', str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']), $m)) {
    $origin = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'];
    $derived = ['portal' => $origin . $m[1], 'app' => $origin . $m[1] . '/plugins/' . $pluginId];
}

$baseUrl = $pick('base_url') ?? $pick('public_url');
if ($baseUrl === null && $mode === 'plugin' && $derived === null) {
    $baseUrl = $pick('app_url');
}
if ($baseUrl === null) {
    if ($mode === 'plugin') {
        $baseUrl = $derived['app'] ?? (isset($_SERVER['HTTP_HOST']) ? null : '');
        if ($baseUrl === null) {
            throw new RuntimeException('Die öffentliche Adresse (public_url) ist nicht eingestellt und lässt sich nicht ableiten.');
        }
    } else {
        // Eigenständig: Adresse der laufenden App (Schema, Host, Ordner der App), nie fest im Code
        $baseUrl = '';
        if (isset($_SERVER['HTTP_HOST'], $_SERVER['SCRIPT_NAME'], $_SERVER['SCRIPT_FILENAME'])) {
            $scriptDir = str_replace('\\', '/', dirname((string) $_SERVER['SCRIPT_NAME']));
            $below = str_replace('\\', '/', substr((string) realpath(dirname((string) $_SERVER['SCRIPT_FILENAME'])), strlen((string) realpath(__DIR__))));
            if ($below !== '' && str_ends_with($scriptDir, $below)) {
                $scriptDir = substr($scriptDir, 0, -strlen($below));
            }
            $baseUrl = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . rtrim($scriptDir, '/');
        }
    }
}
$portalUrl = rtrim((string) $pick('portal_url', $derived['portal'] ?? ''), '/');

return [
    'mode' => $mode,
    'plugin_id' => $pluginId,
    // Öffentliche Adresse. Sie wird in die QR-Codes gedruckt und lässt sich danach nicht mehr ändern.
    'base_url' => rtrim((string) $baseUrl, '/'),
    // Datenbank, Log und Geheimschlüssel liegen bewusst ausserhalb der abrufbaren Dateien.
    'data_dir' => rtrim((string) $pick('data_dir', $mode === 'plugin'
        ? dirname(__DIR__, 2) . '/plugin-data/' . $pluginId
        : dirname(__DIR__, 2) . '/contactcards-data'), '/\\'),
    'cards_per_sheet' => 5,
    'max_cards_per_job' => 200,
    // Eigener Sitzungsname, damit die Sitzung des Portals unberührt bleibt
    'session_name' => (string) $pick('session_name', $mode === 'plugin' ? 'contactcards_session' : 'contactcards'),
    // Nur Plugin-Betrieb
    'portal_url' => $portalUrl,
    'api_url' => rtrim((string) $pick('api_url', $portalUrl !== '' ? $portalUrl . '/api/plugin/v1' : ''), '/'),
    'api_key' => (string) $pick('api_key', ''),
    'ticket_secret' => (string) $pick('secret', $pick('ticket_secret', '')),
    // Schlüssel zum Prüfen der Hook-Aufrufe (X-Easychurch-Signature); dasselbe Geheimnis wie beim Ticket
    'hook_secret' => (string) $pick('secret', $pick('ticket_secret', '')),
    'ticket_issuer' => (string) $pick('ticket_issuer', ''),
];
