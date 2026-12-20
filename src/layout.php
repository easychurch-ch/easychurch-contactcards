<?php
declare(strict_types=1);

function pageStart(string $title, string $base = '', string $lang = 'de'): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    echo '<!doctype html><html lang="' . h($lang) . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . h($title) . '</title>'
        . '<link rel="stylesheet" href="' . h($base) . 'style.css?v=' . filemtime(APP_DIR . '/style.css') . '"></head><body>';
}

function pageEnd(): void
{
    echo '</body></html>';
}

function hex(array $rgb): string
{
    return sprintf('#%02x%02x%02x', ...$rgb);
}
