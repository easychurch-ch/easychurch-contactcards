<?php
declare(strict_types=1);

// Willkommensseite einer Karte: Texte, Entwurfsstatus und Darstellung.
// Texte stehen je Karte in den Einstellungen («landing_<Nr>») und für die ganze Gemeinde in «site_<Sprache>».
// Jedes Feld hat einen Wert und den Status «freigegeben». Vorschläge aus landing-defaults.php sind Entwürfe
// und erscheinen gelb, bis sie in der Verwaltung freigegeben sind.
require __DIR__ . '/landing-defaults.php';

const LANDING_TOOLTIP = 'Die gelb eingefärbten Daten sind Entwurfsdaten für die Vorschau, sie müssen in der Konfiguration noch editiert und freigegeben werden.';
const SERVICE_START = '09:45';   // Beginn des Gottesdienstes für die Kalenderdatei (Sonntag)

// Felder einer Willkommensseite: Schlüssel => [Bezeichnung, Höchstlänge, Gruppe]
function landingFields(): array
{
    $f = [
        'eyebrow' => ['Kleine Zeile über dem Titel', 45, 'Kopf'], 'h1' => ['Titel', 70, 'Kopf'], 'lead' => ['Einleitung', 320, 'Kopf'],
        'cta1' => ['Knopf 1 (führt zum Besuch)', 45, 'Kopf'], 'cta2' => ['Knopf 2 (führt zum Kontakt)', 45, 'Kopf'],
        'expect_h' => ['Überschrift «Was erwartet dich»', 60, 'Drei Punkte'],
    ];
    foreach ([1, 2, 3] as $n) {
        $f["e{$n}t"] = ["Punkt $n: Titel", 40, 'Drei Punkte'];
        $f["e{$n}x"] = ["Punkt $n: Text", 230, 'Drei Punkte'];
    }
    $f['step_h'] = ['Überschrift der Schritte', 60, 'Besuch'];
    foreach ([1, 2, 3] as $n) {
        $f["s$n"] = ["Schritt $n", 180, 'Besuch'];
    }
    $f += ['note_h' => ['Hinweiskasten: Titel', 40, 'Hinweis'], 'note_x' => ['Hinweiskasten: Text', 320, 'Hinweis'], 'langs_h' => ['Überschrift der Sprachen', 40, 'Sprachen']];
    foreach ([1, 2, 3, 4, 5] as $n) {
        $f["l$n"] = ["Sprache $n: Satz in der Sprache", 70, 'Sprachen'];
    }
    foreach ([1, 2, 3] as $n) {
        $f["f{$n}q"] = ["Frage $n", 100, 'Fragen'];
        $f["f{$n}a"] = ["Antwort $n", 300, 'Fragen'];
    }
    return $f;
}

// Felder der Gemeindeangaben
function siteFields(): array
{
    return [
        'time' => ['Zeit des Gottesdienstes', 40, 'Besuch'], 'address' => ['Adresse', 100, 'Besuch'],
        'gift' => ['Text zum Geschenk und Gutschein', 220, 'Besuch'], 'live' => ['Hinweis auf den Livestream', 140, 'Besuch'],
        'person' => ['Ansprechperson', 60, 'Kontakt'], 'phone' => ['Telefon', 30, 'Kontakt'], 'email' => ['E-Mail', 70, 'Kontakt'],
        'contact_url' => ['Adresse der Kontaktseite (https://…)', 200, 'Kontakt'],
    ];
}

// Schlüssel => ['v' => Text, 'draft' => bool]. Nur Felder, die für diese Karte vorgesehen sind (bei Karten mit Entwurfsvorschlag).
function landingValues(string $id, ?array $stored = null): array
{
    $defaults = landingDefaults()[$id] ?? ['ok' => [], 'draft' => []];
    $stored ??= store()->setting('landing_' . $id)['f'] ?? [];
    return mergeFields($defaults, $stored, array_keys(landingFields()));
}

function siteValues(string $lang, ?array $stored = null): array
{
    $defaults = siteDefaults()[$lang] ?? siteDefaults()['de'];
    $stored ??= store()->setting('site_' . $lang)['f'] ?? [];
    return mergeFields($defaults, $stored, array_keys(siteFields()));
}

function mergeFields(array $defaults, array $stored, array $keys): array
{
    $out = [];
    foreach ($keys as $key) {
        if (isset($stored[$key]['v'])) {
            $out[$key] = ['v' => (string) $stored[$key]['v'], 'draft' => empty($stored[$key]['ok'])];
        } elseif (isset($defaults['ok'][$key])) {
            $out[$key] = ['v' => $defaults['ok'][$key], 'draft' => false];
        } elseif (isset($defaults['draft'][$key])) {
            $out[$key] = ['v' => $defaults['draft'][$key], 'draft' => true];
        }
    }
    return $out;
}

// Anzahl der Entwurfsfelder einer Karte, die auf der Seite erscheinen
function draftCount(string $id): int
{
    $n = count(array_filter(landingValues($id), static fn (array $f): bool => $f['draft'] && $f['v'] !== ''));
    $lang = designs()[$id]['lang'] ?? 'de';
    return $n + count(array_filter(siteValues($lang), static fn (array $f): bool => $f['draft'] && $f['v'] !== ''));
}

// Feste Bezeichnungen der Seite je Sprache
function landingStrings(string $lang): array
{
    return $lang === 'en' ? [
        'visit' => 'Your visit', 'route' => 'Show route', 'faq' => 'Good to know', 'contact' => 'Talk to us', 'call' => 'Call', 'mail' => 'Write an email',
        'form' => 'Contact form', 'cal' => 'Add to my calendar', 'next' => 'Next service', 'more' => 'More about us', 'web' => 'Website', 'draftbar' => 'Preview: yellow means draft',
        'service' => 'Service every Sunday at 9:45 am', 'title' => 'Welcome', 'days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
        'months' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'], 'at' => 'at', 'oclock' => '',
    ] : [
        'visit' => 'Dein Besuch', 'route' => 'Route anzeigen', 'faq' => 'Gut zu wissen', 'contact' => 'Sprich mit uns', 'call' => 'Anrufen', 'mail' => 'E-Mail schreiben',
        'form' => 'Kontaktformular', 'cal' => 'In meinen Kalender', 'next' => 'Nächster Gottesdienst', 'more' => 'Mehr über uns', 'web' => 'Zur Website', 'draftbar' => 'Vorschau: gelb bedeutet Entwurf',
        'service' => 'Gottesdienst jeden Sonntag um 9:45 Uhr', 'title' => 'Willkommen', 'days' => ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'],
        'months' => ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'], 'at' => 'um', 'oclock' => ' Uhr',
    ];
}

// Datum des nächsten Gottesdienstes (Sonntag, 9:45), heute noch möglich bis zum Beginn
function nextService(array $s, ?DateTimeImmutable $now = null): string
{
    $now ??= new DateTimeImmutable('now', new DateTimeZone('Europe/Zurich'));
    $day = $now->setTime(...array_map('intval', explode(':', SERVICE_START)));
    $day = (int) $now->format('w') === 0 && $now < $day ? $day : $day->modify('next sunday');
    $number = (int) $day->format('j');
    $month = $s['months'][(int) $day->format('n') - 1];
    return $s['lang'] === 'en' ? $s['days'][0] . ', ' . $month . ' ' . $number . ' ' . $s['at'] . ' 9:45 am'
        : $s['days'][0] . ', ' . $number . '. ' . $month . ' ' . $s['at'] . ' 9:45' . $s['oclock'];
}

// Text eines Feldes mit Entwurfsmarkierung
function lt(array $values, string $key, bool $multiline = false): string
{
    if (!isset($values[$key]) || $values[$key]['v'] === '') {
        return '';
    }
    $text = h($values[$key]['v']);
    $text = $multiline ? nl2br($text, false) : $text;
    return $values[$key]['draft'] ? '<span class="dr" tabindex="0" title="' . h(LANDING_TOOLTIP) . '">' . $text . '</span>' : $text;
}

function landingHas(array $values, string $key): bool
{
    return isset($values[$key]) && $values[$key]['v'] !== '';
}

function renderLanding(string $id, array $d, string $base, string $icsUrl): void
{
    $lang = $d['lang'] === 'en' ? 'en' : 'de';
    $s = landingStrings($lang) + ['lang' => $lang];
    $p = landingValues($id);
    $site = siteValues($lang);
    $anyDraft = count(array_filter($p + $site, static fn (array $f): bool => $f['draft'] && $f['v'] !== '')) > 0;
    $accent = hex($d['bg'] === [40, 50, 65] ? [108, 124, 74] : $d['bg']);
    $maps = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($site['address']['v'] ?? '');
    $contactUrl = cleanRedirect($site['contact_url']['v'] ?? '') ?: 'https://www.pfimi-sg.ch/kontakt/';
    $phone = $site['phone']['v'] ?? '';
    $mail = $site['email']['v'] ?? '';
    $title = ($p['h1']['v'] ?? $d['head']) . ' – Pfimi Kirche Waldau';

    // Eigenes Stylesheet statt der Verwaltungsoberfläche
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    echo '<!doctype html><html lang="' . h($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h($title) . '</title><link rel="stylesheet" href="' . h($base) . 'landing.css?v=' . filemtime(APP_DIR . '/landing.css') . '"></head><body>';
    echo '<div class="lp' . (!empty($d['big']) ? ' big' : '') . '" style="--accent:' . h($accent) . '">';
    if ($anyDraft) {
        echo '<div class="draftbar" title="' . h(LANDING_TOOLTIP) . '"><span class="dr">' . h($s['draftbar']) . '</span></div>';
    }
    $logo = brandSrc('logos/weiss.svg');
    $logo = $logo === null ? '' : (str_starts_with($logo, 'data:') ? $logo : $base . $logo);
    echo '<div class="topbar"><div><a href="https://www.pfimi-sg.ch/">'
        . ($logo !== '' ? '<img src="' . h($logo) . '" alt="Pfimi – Kirche Waldau">' : '<strong>Pfimi – Kirche Waldau</strong>') . '</a>'
        . '<a class="toplink" href="https://www.pfimi-sg.ch/">' . h($s['web']) . '</a></div></div>';

    // Kopf mit Foto
    // Karte «Mehrsprachig»: Das Druckbild enthält Schriftzeilen, die unter dem Titel stören. Darum dasselbe Foto ohne Schrift, Menschen rechts.
    $plain = $d['photo'] === 'sprachen';
    $photo = $plain ? 'assets/photos/sprachen-web.jpg' : photoUrl($d['photo']);
    echo '<header class="hero" style="background-image:url(' . h($base . $photo) . ');background-position:' . ($plain ? '72% ' : '50% ') . (int) round(((float) $d['focus']) * 100) . '%"><div class="in reveal">';
    echo '<p class="eyebrow">' . lt($p, 'eyebrow') . '</p><h1>' . lt($p, 'h1') . '</h1><p class="lead">' . lt($p, 'lead') . '</p>';
    echo '<div class="btns"><a class="btn" href="#besuch">' . lt($p, 'cta1') . '</a><a class="btn ghost" href="#kontakt">' . lt($p, 'cta2') . '</a></div>';
    echo '<p class="when">' . h($s['next']) . ': <strong>' . h(nextService($s)) . '</strong></p></div></header>';

    // Drei Punkte
    echo '<section><div class="w reveal"><h2>' . lt($p, 'expect_h') . '</h2><div class="cards">';
    foreach ([1, 2, 3] as $n) {
        if (landingHas($p, "e{$n}t")) {
            echo '<div class="card"><span class="no">' . $n . '</span><h3>' . lt($p, "e{$n}t") . '</h3><p>' . lt($p, "e{$n}x") . '</p></div>';
        }
    }
    echo '</div>';
    if (landingHas($p, 'note_x')) {
        echo '<div class="note"><strong>' . lt($p, 'note_h') . '</strong> ' . lt($p, 'note_x') . '</div>';
    }
    echo '</div></section>';

    if (landingHas($p, 'l1')) {
        $names = ['ar' => 'العربية', 'tr' => 'Türkçe', 'am' => 'አማርኛ', 'ta' => 'தமிழ்', 'uk' => 'Українська'];
        echo '<section class="soft"><div class="w reveal"><h2>' . lt($p, 'langs_h') . '</h2><div class="langs">';
        $i = 0;
        foreach ($names as $code => $name) {
            $i++;
            if (!landingHas($p, "l$i")) {
                continue;
            }
            echo '<div class="card"><b lang="' . $code . '"' . ($code === 'ar' ? ' dir="rtl"' : '') . '>' . lt($p, "l$i") . '</b><p>' . h($name) . '</p></div>';
        }
        echo '</div></div></section>';
    }

    // Besuch
    echo '<section class="sand" id="besuch"><div class="w visit reveal"><div><h2>' . lt($p, 'step_h') . '</h2><ol class="steps">';
    foreach ([1, 2, 3] as $n) {
        if (landingHas($p, "s$n")) {
            echo '<li><span>' . lt($p, "s$n") . '</span></li>';
        }
    }
    echo '</ol></div><aside class="panel"><h3>' . h($s['visit']) . '</h3>';
    echo '<p class="big-time">' . lt($site, 'time') . '</p><p>' . lt($site, 'address') . '</p>';
    echo '<p><a class="btn" href="' . h($maps) . '">' . h($s['route']) . '</a> <a class="btn ghost" href="' . h($icsUrl) . '">' . h($s['cal']) . '</a></p>';
    if (landingHas($site, 'live')) {
        echo '<p>' . lt($site, 'live') . '</p>';
    }
    if (landingHas($site, 'gift')) {
        echo '<div class="gift">' . lt($site, 'gift') . '</div>';
    }
    echo '</aside></div></section>';

    // Fragen
    $faq = array_filter([1, 2, 3], static fn (int $n): bool => landingHas($p, "f{$n}q"));
    if ($faq) {
        echo '<section><div class="w reveal"><h2>' . h($s['faq']) . '</h2>';
        foreach ($faq as $n) {
            echo '<details><summary>' . lt($p, "f{$n}q") . '</summary><p>' . lt($p, "f{$n}a", true) . '</p></details>';
        }
        echo '</div></section>';
    }

    // Kontakt
    echo '<section class="sand" id="kontakt"><div class="w reveal"><h2>' . h($s['contact']) . '</h2><div class="contact">';
    if (landingHas($site, 'person')) {
        echo '<p class="who">' . lt($site, 'person') . '</p>';
    }
    echo '<p class="btns2">';
    if ($phone !== '') {
        echo '<a class="btn" href="tel:' . h(preg_replace('/[^0-9+]/', '', $phone)) . '">' . h($s['call']) . ': ' . lt($site, 'phone') . '</a>';
    }
    if ($mail !== '') {
        echo '<a class="btn ghost dark" href="mailto:' . h($mail) . '">' . h($s['mail']) . '</a>';
    }
    echo '<a class="btn ghost dark" href="' . h($contactUrl) . '">' . h($s['form']) . '</a></p></div></div></section>';

    // Vers
    echo '<div class="verse reveal"><blockquote>' . h($d['verse']) . '<cite>' . h($d['ref']) . '</cite></blockquote></div>';
    echo '<footer><div class="w"><div><strong>Pfimi – Kirche Waldau</strong><br>' . lt($site, 'address') . '<br>' . h($s['service']) . '</div>'
        . '<div><a href="' . h($contactUrl) . '">' . h($s['contact']) . '</a> · <a href="https://www.pfimi-sg.ch/">' . h($s['more']) . '</a></div></div></footer>';
    echo '<div class="sticky"><a href="' . h($maps) . '">' . h($s['route']) . ' · ' . lt($site, 'time') . '</a></div></div>';
    echo '<script>(function(){var e=document.querySelectorAll(".reveal");if(!("IntersectionObserver"in window)||matchMedia("(prefers-reduced-motion:reduce)").matches)return;'
        . 'document.documentElement.classList.add("js");var o=new IntersectionObserver(function(l){l.forEach(function(x){if(x.isIntersecting){x.target.classList.add("in-view");o.unobserve(x.target)}})},{threshold:.12});e.forEach(function(x){o.observe(x)})})();</script>';
    pageEnd();
}
