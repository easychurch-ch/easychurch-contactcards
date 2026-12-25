<?php
declare(strict_types=1);

// Inhalte der Karten: Vorgaben aus dem Code, überschrieben durch das, was in der Verwaltung gespeichert ist.
// Das Layout ist fest, änderbar sind Texte, Farbschema, Foto und die vorgeschlagene Anzahl.

// Farbschemen aus dem CD
const SCHEMES = [
    'green' => ['name' => 'Grün', 'bg' => [175, 205, 70], 'fg' => [40, 50, 65], 'logo' => 'blau'],
    'blue' => ['name' => 'Dunkelblau', 'bg' => [40, 50, 65], 'fg' => [255, 255, 255], 'logo' => 'weiss'],
    'teal' => ['name' => 'Türkis', 'bg' => [52, 130, 158], 'fg' => [255, 255, 255], 'logo' => 'weiss'],
    'blue-green' => ['name' => 'Dunkelblau mit grüner Schrift', 'bg' => [40, 50, 65], 'fg' => [175, 205, 70], 'logo' => 'weiss'],
];
const PHOTO_FOCUS = ['0' => 'oben', '0.3' => 'eher oben', '0.5' => 'Mitte', '1' => 'unten'];
const BUILTIN_PHOTOS = ['familie', 'krise', 'fragen', 'english', 'jugend', 'senioren', 'kinder', 'welcome', 'schweiz', 'sprachen'];
const LANGUAGES = ['de' => 'Deutsch', 'en' => 'Englisch'];

// Felder einer Karte: Bezeichnung und Höchstlänge (damit der Text ins feste Layout passt)
const CARD_FIELDS = [
    'title' => ['Name im Set (wird nicht gedruckt)', 40],
    'head' => ['Titel auf der Vorderseite', 70],
    'label' => ['Überschrift innen', 45],
    'text' => ['Text innen', 260],
    'next' => ['Hinweis neben dem QR-Code', 90],
    'verse' => ['Bibelvers (Rückseite)', 150],
    'ref' => ['Stellenangabe', 40],
];
// Texte, die auf allen Karten stehen
const GLOBAL_FIELDS = [
    'backLabel' => ['Rückseite: Überschrift über dem Vers', 40],
    'address' => ['Innen: Adresse (2 Zeilen)', 120],
    'voucherTitle' => ['Gutschein: grosse Überschrift', 11],
    'offer' => ['Gutschein: Angebot im Balken', 24],
    'redeem' => ['Gutschein: Wo und wie einlösen', 115],
    'validUntil' => ['Gutschein: vor dem Datum', 16],
    'numberPrefix' => ['Gutschein: vor der Nummer', 6],
    'checkHint' => ['Gutschein: Hinweis neben dem QR-Code (3 Zeilen)', 55],
    'webService' => ['Willkommensseite: Gottesdienstzeit', 60],
    'webVoucher' => ['Willkommensseite: Hinweis zum Gutschein', 120],
];

function defaultGlobalTexts(): array
{
    $address = "Pfimi – Kirche Waldau · Zürcher Strasse 68b\n9000 St.Gallen · www.pfimi-sg.ch";
    return [
        'de' => [
            'backLabel' => 'EIN WORT FÜR DICH', 'address' => $address,
            'voucherTitle' => 'GUTSCHEIN', 'offer' => '1× Kaffee und Gebäck',
            'redeem' => 'In der Cafeteria nach dem Gottesdienst vorzeigen und einlösen. Einmal gültig, für eine Person.',
            'validUntil' => 'gültig bis', 'numberPrefix' => 'Nr.',
            'checkHint' => "Die Gültigkeit\nkann per QR-Code\ngeprüft werden.",
            'webService' => 'Gottesdienst, Sonntag 9:45 Uhr',
            'webVoucher' => 'Bring den Gutschein von deiner Karte mit: Kaffee und Gebäck gehen auf uns.',
        ],
        'en' => [
            'backLabel' => 'A WORD FOR YOU', 'address' => $address,
            'voucherTitle' => 'VOUCHER', 'offer' => '1 coffee and a pastry',
            'redeem' => 'Show it in the cafeteria after the service to redeem it. Valid once, for one person.',
            'validUntil' => 'valid until', 'numberPrefix' => 'No.',
            'checkHint' => "Validity can be\nchecked using\nthe QR code.",
            'webService' => 'Sunday service, 9:45 am',
            'webVoucher' => 'Bring the voucher from your card: coffee and a pastry are on us.',
        ],
    ];
}

function texts(string $lang): array
{
    $defaults = defaultGlobalTexts()[$lang] ?? defaultGlobalTexts()['de'];
    return array_merge($defaults, store()->setting('texts')[$lang] ?? []);
}

function defaultDesigns(): array
{
    $sunday = 'Sonntag, 9:45 Uhr. Deinen Gutschein findest du rechts.';
    return [
        '01' => [
            'title' => 'Familie', 'default' => 1, 'lang' => 'de', 'photo' => 'familie', 'scheme' => 'green',
            'head' => 'Eure Kinder sind bei uns willkommen.', 'label' => 'Für Familien',
            'text' => 'Bei uns ist Platz für Gross und Klein: Angebote für Kinder, Teenies und Eltern, und Menschen, die sich freuen, euch kennenzulernen.',
            'next' => 'Sonntag, 9:45 Uhr. Euren Gutschein findet ihr rechts.',
            'verse' => '«Lasset die Kindlein zu mir kommen und wehret ihnen nicht; denn solcher ist das Reich Gottes.»', 'ref' => 'Markus 10,14',
        ],
        '02' => [
            'title' => 'Schwere Zeit', 'default' => 1, 'lang' => 'de', 'photo' => 'krise', 'scheme' => 'blue',
            'head' => 'Du musst das nicht allein tragen.', 'label' => 'Wenn es schwer ist',
            'text' => 'Schön, dass wir reden konnten. Wenn du wieder jemanden zum Reden oder zum Beten brauchst: Wir sind für dich da, ohne Druck und ohne Verpflichtung.',
            'next' => 'Melde dich, wann immer du magst. Deinen Gutschein findest du rechts.',
            'verse' => '«Kommet her zu mir alle, die ihr mühselig und beladen seid; ich will euch erquicken.»', 'ref' => 'Matthäus 11,28',
        ],
        '03' => [
            'title' => 'Fragen zum Glauben', 'default' => 1, 'lang' => 'de', 'photo' => 'fragen', 'scheme' => 'teal',
            'head' => 'Du darfst alles fragen.', 'label' => 'Für Neugierige und Skeptiker',
            'text' => 'Zweifel und Fragen gehören dazu. Komm einfach vorbei und schau, wie wir Gottesdienst feiern. Du bestimmst, wie nah du dabei bist.',
            'next' => $sunday,
            'verse' => '«Bittet, so wird euch gegeben; suchet, so werdet ihr finden; klopfet an, so wird euch aufgetan.»', 'ref' => 'Matthäus 7,7',
        ],
        '04' => [
            'title' => 'Neu in der Stadt (Englisch)', 'default' => 1, 'lang' => 'en', 'photo' => 'english', 'scheme' => 'blue',
            'head' => 'New in St.Gallen? You belong here.', 'label' => 'You are welcome',
            'text' => 'Follow our Sunday service in your own language on your phone. Just tell our welcome team which language you speak, and they will show you how it works.',
            'next' => 'Sunday, 9:45 am. Your voucher is on the right.',
            'verse' => '“The Lord shall preserve thy going out and thy coming in from this time forth, and even for evermore.”', 'ref' => 'Psalm 121:8 (KJV)',
        ],
        '05' => [
            'title' => 'Jugend', 'default' => 1, 'lang' => 'de', 'photo' => 'jugend', 'scheme' => 'blue-green',
            'head' => 'Bring deine Freunde mit.', 'label' => 'Für Teenies und Jugendliche',
            'text' => 'Teenie Treff, Jugitreff, Royal Rangers: Orte, an denen du so sein darfst, wie du bist, und neue Leute triffst.',
            'next' => 'Mehr zu den Treffen findest du über den Code. Dein Gutschein ist rechts.',
            'verse' => '«Sei getrost und unverzagt … denn der HERR, dein Gott, ist mit dir in allem, was du tun wirst.»', 'ref' => 'Josua 1,9',
        ],
        '06' => [
            'title' => 'Senioren', 'default' => 1, 'lang' => 'de', 'photo' => 'senioren', 'scheme' => 'teal', 'big' => true,
            'head' => 'Bei uns ist ein Platz für dich am Tisch.', 'label' => 'Für Seniorinnen und Senioren',
            'text' => 'Gottesdienst, Gesellschaftsnachmittage, Ausflüge und Gespräche bei Kaffee. Sag uns, wenn du Hilfe beim Hinkommen brauchst.',
            'next' => $sunday,
            'verse' => '«Ja, ich will euch tragen bis ins Alter und bis ihr grau werdet.»', 'ref' => 'Jesaja 46,4',
        ],
        '07' => [
            'title' => 'Welcome Team', 'default' => 1, 'lang' => 'de', 'photo' => 'welcome', 'focus' => '0.5', 'scheme' => 'green',
            'head' => 'Schön, dass du da bist!', 'label' => 'Herzlich willkommen',
            'text' => 'Du hast zu uns gefunden, das freut uns. Fühl dich wie zu Hause. Wenn du Fragen hast oder jemanden kennenlernen möchtest, sprich einfach unser Welcome Team an.',
            'next' => 'Nach dem Gottesdienst treffen wir uns beim Kaffee. Dein Gutschein ist rechts.',
            'verse' => '«Ich habe dich je und je geliebt; darum habe ich dich zu mir gezogen aus lauter Güte.»', 'ref' => 'Jeremia 31,3',
        ],
        '08' => [
            'title' => 'Nachbarschaft', 'default' => 0, 'active' => false, 'lang' => 'de', 'photo' => 'english', 'scheme' => 'teal',
            'head' => 'Gute Nachbarschaft beginnt mit Hallo.', 'label' => 'Für unsere Nachbarn',
            'text' => 'Wir sind gleich um die Ecke, an der Zürcher Strasse. Ob Kleiderbörse, Weihnachtsfeier oder ein Kaffee nach dem Gottesdienst: Schau vorbei, ganz unverbindlich.',
            'next' => $sunday,
            'verse' => '«Suchet der Stadt Bestes … und betet für sie zum HERRN; denn wenn’s ihr wohl geht, so geht’s euch auch wohl.»', 'ref' => 'Jeremia 29,7',
        ],
        '09' => [
            'title' => 'Kinder', 'default' => 1, 'lang' => 'de', 'photo' => 'kinder', 'scheme' => 'blue-green',
            'head' => 'Komm und erlebe Abenteuer!', 'label' => 'Für Kinder und ihre Eltern',
            'text' => 'Bei den Royal Rangers, im Kinder-Gottesdienst und an Erlebnisnachmittagen gibt es Spiele, Geschichten und neue Freunde. Zeig diese Karte deinen Eltern und kommt zusammen vorbei.',
            'next' => 'Für Eltern: mehr über den Code. Euer Gutschein ist rechts.',
            'verse' => '«Ich danke dir dafür, dass ich wunderbar gemacht bin.»', 'ref' => 'Psalm 139,14',
        ],
        '10' => [
            'title' => 'Neu in der Schweiz', 'default' => 1, 'lang' => 'de', 'photo' => 'schweiz', 'scheme' => 'blue',
            'head' => 'Willkommen! Du bist nicht allein.', 'label' => 'Neu in der Schweiz',
            'text' => 'Komm am Sonntag in den Gottesdienst. Auf deinem Handy kannst du ihn in deiner Sprache verfolgen. Unser Welcome Team hilft dir dabei. Nachher trinken wir zusammen Kaffee.',
            'next' => 'Sonntag, 9:45 Uhr. Rechts ist dein Gutschein.',
            'verse' => '«So seid ihr nun nicht mehr Gäste und Fremdlinge, sondern … Gottes Hausgenossen.»', 'ref' => 'Epheser 2,19',
        ],
        '11' => [
            'title' => 'Mehrsprachig', 'default' => 1, 'lang' => 'de', 'photo' => 'sprachen', 'scheme' => 'blue',
            'head' => 'Wir sprechen deine Sprache.', 'label' => 'Menschen aus vielen Ländern',
            'text' => 'Bei uns treffen sich Menschen aus vielen Ländern. Den Gottesdienst kannst du auf deinem Handy in deiner Sprache verfolgen. Unser Welcome Team zeigt dir, wie es geht.',
            'next' => 'Sonntag, 9:45 Uhr. Deinen Gutschein findest du rechts.',
            'verse' => '«Es danken dir, Gott, die Völker; es danken dir alle Völker.»', 'ref' => 'Psalm 67,4',
        ],
    ];
}

// Prüft die Weiterleitungsadresse einer Karte: nur http(s), mit Host. Gibt sie sonst leer zurück.
function cleanRedirect(string $url): string
{
    $url = trim($url);
    $parts = parse_url($url);
    return $url !== '' && strlen($url) <= 300 && in_array($parts['scheme'] ?? '', ['http', 'https'], true) && !empty($parts['host'])
        && !preg_match('/[\x00-\x20\x7f]/', $url) ? $url : '';
}

// Ziel der Weiterleitung mit Herkunftsangabe (utm_*), damit die Zielseite die Karten auswerten kann. null: keine Weiterleitung.
function redirectTarget(string $url, string $design): ?string
{
    $url = cleanRedirect($url);
    if ($url === '') {
        return null;
    }
    [$base, $fragment] = array_pad(explode('#', $url, 2), 2, null);
    $query = http_build_query(['utm_source' => 'karte', 'utm_medium' => 'qr', 'utm_campaign' => 'karte-' . $design]);
    return $base . (str_contains($base, '?') ? '&' : '?') . $query . ($fragment !== null ? '#' . $fragment : '');
}

// Alle Karten, auch ausgeblendete (für Nachdrucke und Gutscheinprüfung nötig).
function designs(): array
{
    $designs = defaultDesigns();
    foreach (store()->savedDesigns() as $id => $saved) {
        $designs[$id] = array_merge($designs[$id] ?? [], $saved);
    }
    ksort($designs, SORT_STRING);
    foreach ($designs as &$d) {
        $d += ['default' => 0, 'big' => false, 'active' => true, 'focus' => '0.3'];
        $d = array_merge($d, SCHEMES[$d['scheme']] ?? SCHEMES['blue']);
    }
    return $designs;
}

function activeDesigns(): array
{
    return array_filter(designs(), static fn (array $d): bool => (bool) $d['active']);
}

// Standard-Justierung aus der Verwaltung; die eigene Einstellung im Browser hat Vorrang.
function printOffset(string $axis): float
{
    return offsetFrom($_COOKIE['ka_' . $axis] ?? store()->setting('offset')[$axis] ?? 0);
}
