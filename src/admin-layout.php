<?php
declare(strict_types=1);

// Kopf der Seiten hinter dem Login. Leitet ohne Anmeldung zum Login um.
function adminStart(string $title): void
{
    requireRight('admin');
    pageStart($title . ' – Kontaktkarten', basePath());
    appHeader('manage', $title);
    if (isset($_SESSION['flash'])) {
        echo '<div class="flash" role="status">' . h($_SESSION['flash']) . '</div>';
        unset($_SESSION['flash']);
    }
}

function redirectWith(string $target, string $message): never
{
    $_SESSION['flash'] = $message;
    header('Location: ' . basePath() . $target, true, 303);
    exit;
}

// Nur angemeldete Admins dürfen speichern, immer mit gültigem Formular-Schlüssel.
function requireAdminPost(): void
{
    requireCsrf();
    if (!isAdmin()) {
        http_response_code(403);
        exit('Bitte neu anmelden.');
    }
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';
}

// Eingabe kürzen und Steuerzeichen entfernen; Zeilenumbrüche bleiben bei mehrzeiligen Feldern.
function cleanText(mixed $value, int $max): string
{
    $value = str_replace("\r\n", "\n", trim((string) $value));
    $value = (string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $value);
    return mb_substr($value, 0, $max);
}

function textField(string $name, string $label, string $value, int $max): void
{
    $rows = $max > 60 ? min(6, (int) ceil($max / 50)) : 0;
    echo '<label class="field"><span>' . h($label) . ' <small>(höchstens ' . $max . ' Zeichen)</small></span>';
    echo $rows || str_contains($value, "\n")
        ? '<textarea name="' . h($name) . '" maxlength="' . $max . '" rows="' . max(3, $rows) . '">' . h($value) . '</textarea>'
        : '<input name="' . h($name) . '" maxlength="' . $max . '" value="' . h($value) . '">';
    echo '</label>';
}
