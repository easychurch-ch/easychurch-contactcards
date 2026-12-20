<?php
declare(strict_types=1);

// Statistik: wie viele Karten erzeugt, wie oft der QR-Code geklickt und wie viele Gutscheine eingelöst wurden.
// Jeder sieht seine eigenen Zahlen, Admins wählen einen Benutzer oder alle. Messwerte: Jahr und Monat.
require __DIR__ . '/src/bootstrap.php';
startSession();
requireRight('view');

const MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
const MONTHS_SHORT = ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];

$embedded = identity()->embedded();
$admin = isAdmin();
$year = (int) ($_GET['year'] ?? date('Y'));
$year = $year >= 2000 && $year <= 2100 ? $year : (int) date('Y');
$month = isset($_GET['month']) && (int) $_GET['month'] >= 1 && (int) $_GET['month'] <= 12 ? (int) $_GET['month'] : null;

// Wessen Zahlen? Eigene, bei Admins auch andere oder alle.
$own = identity()->userId() !== null ? ['user_id' => identity()->userId()] : (($n = cleanUsername((string) ($_GET['user'] ?? $_COOKIE['ka_user'] ?? ''))) !== '' ? ['username' => $n] : null);
$who = $admin ? (string) ($_GET['who'] ?? 'all') : '';   // Admins sehen standardmässig alle Benutzer
if ($admin && $who === 'all') {
    $scope = [];
    $label = 'Alle Benutzer';
} elseif ($admin && str_starts_with($who, 'u:')) {
    $scope = ['user_id' => substr($who, 2)];
    $label = 'Benutzer';
} elseif ($admin && str_starts_with($who, 'n:')) {
    $scope = ['username' => substr($who, 2)];
    $label = substr($who, 2);
} else {
    $scope = $admin ? [] : $own;
    $label = $scope === [] || $own === null ? 'Alle Benutzer' : (identity()->displayName() ?? ($own['username'] ?? ''));
    $who = $admin ? 'all' : '';
}
$printers = $admin ? store()->printers() : [];
foreach ($printers as $p) {
    if (isset($scope['user_id']) && $p['user_id'] === $scope['user_id']) {
        $label = $p['username'];
    }
}
$self = static fn (array $q = []): string => '?' . http_build_query(array_filter(
    $q + ['year' => $year, 'month' => $month, 'who' => $who !== '' ? $who : null, 'user' => $own['username'] ?? null],
    static fn ($v): bool => $v !== null && $v !== '',
));

pageStart('Statistik – Kontaktkarten', basePath());
appHeader('stats', $admin ? 'Statistik · alle Benutzer im Überblick' : 'Deine Statistik');
echo '<main class="stats">';
if ($scope === null) {
    echo '<div class="box"><h2>Wessen Karten?</h2><form method="get"><p><label>Dein Benutzername<br><input name="user" required maxlength="60" autocomplete="username"></label></p>'
        . '<button type="submit">Statistik anzeigen</button></form></div></main>';
    pageEnd();
    exit;
}

$data = store()->dashboard($scope, $year, $month);
$community = store()->dashboard([], $year, $month)['period'];
$prevYear = $month === null ? $year - 1 : ($month === 1 ? $year - 1 : $year);
$prevMonth = $month === null ? null : ($month === 1 ? 12 : $month - 1);
$prev = store()->dashboard($scope, $prevYear, $prevMonth)['period'];
$p = $data['period'];
$all = $data['all'];
$periodName = $month === null ? (string) $year : MONTHS[$month - 1] . ' ' . $year;
$prevName = $prevMonth === null ? (string) $prevYear : MONTHS[$prevMonth - 1] . ' ' . $prevYear;
$pct = static fn (int $part, int $whole): int => $whole > 0 ? (int) round(100 * $part / $whole) : 0;
$fmt = static fn (int $n): string => number_format($n, 0, '.', '’');
$delta = static function (int $now, int $before, string $name): string {
    $d = $now - $before;
    return '<span class="delta ' . ($d > 0 ? 'up' : ($d < 0 ? 'down' : '')) . '" title="Zeitraum davor: ' . $before . '">' . ($d > 0 ? '▲ +' : ($d < 0 ? '▼ ' : '● ')) . $d . ' gegenüber ' . h($name) . '</span>';
};
?>
<style>
 .stats{padding:12px 24px 24px}
 .stats h2{margin:34px 0 12px;font-size:1.15rem}
 .filters{display:flex;flex-wrap:wrap;gap:8px 18px;align-items:center;margin:0 0 6px}
 .pills{display:flex;flex-wrap:wrap;gap:6px}.pills a{padding:6px 12px;border-radius:99px;border:1px solid #cfd6de;background:#fff;text-decoration:none;color:#283241;font-size:.9rem}
 .pills a.on{background:#283241;color:#fff;border-color:#283241}.pills a:hover{border-color:#283241}
 .hello{margin:14px 0 20px;padding:18px 22px;border-radius:12px;background:linear-gradient(120deg,#283241,#34829e);color:#fff;font-size:1.05rem;line-height:1.55}
 .hello b{color:#cfe98a}.hello small{display:block;margin-top:6px;opacity:.85}
 .kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px}
 .kpi{background:#fff;border:1px solid #dfe3e8;border-radius:12px;padding:18px 20px;border-top:6px solid var(--c)}
 .kpi .l{font-size:.82rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#5b6674}
 .kpi .v{font-size:2.6rem;font-weight:800;line-height:1.1;color:#283241;margin:6px 0 2px}
 .kpi .s{font-size:.88rem;color:#5b6674}.delta{display:block;margin-top:6px;font-size:.82rem;color:#5b6674}.delta.up{color:#2f7d32}.delta.down{color:#b3261e}
 .panel2{overflow-x:auto;background:#fff;border:1px solid #dfe3e8;border-radius:12px;padding:18px 20px}
 .grid2{display:grid;grid-template-columns:1.4fr 1fr;gap:16px}@media(max-width:860px){.grid2{grid-template-columns:1fr}.stats{padding:16px}}
 .legend{display:flex;gap:16px;flex-wrap:wrap;font-size:.85rem;margin:0 0 8px;color:#445}.legend i{display:inline-block;width:12px;height:12px;border-radius:3px;margin-right:6px;vertical-align:-1px}
 svg.chart{width:100%;height:auto;display:block}svg.chart text{font:11px Montserrat,Arial,sans-serif;fill:#5b6674}
 svg.chart a:hover .hit{fill:#eef2f6}.hit{fill:transparent}.sel{fill:#e6eef3}
 .funnel .row{display:grid;grid-template-columns:140px 1fr 90px;gap:10px;align-items:center;margin:10px 0;font-size:.92rem}
 .funnel .track{background:#eef1f4;border-radius:99px;height:16px;overflow:hidden}.funnel .fill{height:100%;border-radius:99px}
 table.t{width:100%;min-width:430px;border-collapse:collapse;font-size:.92rem}table.t th{font-size:.78rem;text-transform:uppercase;letter-spacing:.05em;color:#5b6674;text-align:right;padding:6px 8px;border-bottom:2px solid #dfe3e8}
 table.t td{padding:8px;text-align:right;border-bottom:1px solid #eef1f4}table.t th:first-child,table.t td:first-child{text-align:left}
 .mini{display:inline-block;height:8px;border-radius:4px;vertical-align:middle;margin-right:6px;min-width:2px}
 .top li{display:flex;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid #eef1f4}.top{list-style:none;margin:0;padding:0}
 .comm{margin-top:16px;color:#445;font-size:.92rem}.empty{color:#6b7684;padding:10px 0}
 @media print{.bar,.filters,.pills{display:none}}
</style>
<?php
echo '<div class="filters"><div class="pills" aria-label="Jahr">';
foreach ($data['years'] as $y) {
    echo '<a href="' . h($self(['year' => $y, 'month' => null])) . '" class="' . ($y === $year ? 'on' : '') . '">' . $y . '</a>';
}
echo '</div>';
if ($admin) {
    echo '<form method="get" class="pills" style="align-items:center"><input type="hidden" name="year" value="' . $year . '">' . ($month ? '<input type="hidden" name="month" value="' . $month . '">' : '')
        . '<label>Benutzer <select name="who" onchange="this.form.submit()"><option value="all"' . ($who === 'all' ? ' selected' : '') . '>Alle Benutzer</option>';
    foreach ($printers as $pr) {
        $val = $pr['user_id'] !== null ? 'u:' . $pr['user_id'] : 'n:' . $pr['username'];
        echo '<option value="' . h($val) . '"' . ($val === $who ? ' selected' : '') . '>' . h($pr['username']) . '</option>';
    }
    echo '</select></label><noscript><button type="submit" class="secondary">Anzeigen</button></noscript></form>';
}
echo '</div><div class="pills" aria-label="Monat"><a href="' . h($self(['month' => null])) . '" class="' . ($month === null ? 'on' : '') . '">Ganzes Jahr</a>';
foreach (MONTHS_SHORT as $i => $m) {
    echo '<a href="' . h($self(['month' => $i + 1])) . '" class="' . ($month === $i + 1 ? 'on' : '') . '">' . $m . '</a>';
}
echo '</div>';

// Begrüssung
if ($all['generated'] === 0) {
    echo '<div class="hello">Hier erscheinen deine Zahlen, sobald du Karten erzeugt hast. <a style="color:#cfe98a" href="index.php">Jetzt die ersten Karten drucken</a>, jede Karte ist eine Einladung.</div>';
} else {
    $open = max(0, $all['generated'] - $all['scanned']);
    echo '<div class="hello">' . ($scope === [] ? 'Alle zusammen haben' : 'Du hast') . ' <b>' . $fmt($all['generated']) . '</b> Karten erzeugt. <b>' . $fmt($all['scanned']) . '</b> davon (' . $pct($all['scanned'], $all['generated']) . ' %) wurden gescannt'
        . ($all['redeemed'] ? ', und <b>' . $fmt($all['redeemed']) . '</b> Gutscheine sind eingelöst: ' . ($all['redeemed'] === 1 ? 'ein Mensch ist' : 'Menschen sind') . ' persönlich bei uns angekommen' : '') . '.'
        . ($open > 0 && $scope !== [] ? '<small>Noch ' . $fmt($open) . ' Karten warten darauf, dass jemand sie scannt. Gib sie weiter!</small>' : '') . '</div>';
}

// Kennzahlen
$kpis = [
    ['Generierte Karten', $p['generated'], 'in ' . $periodName, $prev['generated'], '#283241', ''],
    ['Klicks auf den QR-Code', $p['scans'], $p['scanned'] . ' verschiedene Karten', $prev['scans'], '#34829e', ''],
    ['Eingelöste Gutscheine', $p['redeemed'], $all['generated'] ? $pct($all['redeemed'], $all['generated']) . ' % aller Karten bisher' : 'in ' . $periodName, $prev['redeemed'], '#afcd46', ''],
    ['Rücklauf', $pct($all['scanned'], $all['generated']), 'der erzeugten Karten wurden gescannt (alle Karten bisher)', null, '#6c7c4a', '%'],
];
echo '<h2>' . h($label) . ' · ' . h($periodName) . '</h2><div class="kpis">';
foreach ($kpis as [$name, $value, $sub, $before, $color, $unit]) {
    echo '<div class="kpi" style="--c:' . $color . '"><div class="l">' . h($name) . '</div><div class="v">' . $fmt($value) . $unit . '</div><div class="s">' . h($sub) . '</div>' . ($before === null ? '' : $delta($value, $before, $prevName)) . '</div>';
}
echo '</div>';

// Diagramm je Monat
$series = [['generated', 'Erzeugt', '#283241'], ['scans', 'Klicks', '#34829e'], ['redeemed', 'Eingelöst', '#afcd46']];
$max = max(1, ...array_values(array_map(static fn (array $m): int => max($m['generated'], $m['scans'], $m['redeemed']), $data['months'])));
$top = max(4, (int) ceil($max / 4) * 4);   // Achse in vier ganzzahligen Schritten
$W = 760; $H = 270; $left = 36; $bottom = 28; $plotH = $H - $bottom - 12; $groupW = ($W - $left - 6) / 12; $barW = ($groupW - 14) / 3;
echo '<div class="grid2"><div><h2>Verlauf im Jahr ' . $year . '</h2><div class="panel2"><div class="legend">';
foreach ($series as [, $name, $color]) {
    echo '<span><i style="background:' . $color . '"></i>' . $name . '</span>';
}
echo '</div><svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Erzeugte Karten, Klicks und eingelöste Gutscheine je Monat im Jahr ' . $year . '">';
for ($i = 0; $i <= 4; $i++) {
    $v = (int) round($top / 4 * $i);
    $y = 12 + $plotH - $plotH * $i / 4;
    echo '<line x1="' . $left . '" x2="' . $W . '" y1="' . $y . '" y2="' . $y . '" stroke="#e3e7ec"/><text x="' . ($left - 6) . '" y="' . ($y + 4) . '" text-anchor="end">' . $v . '</text>';
}
foreach ($data['months'] as $m => $vals) {
    $x0 = $left + ($m - 1) * $groupW;
    echo '<a href="' . h($self(['month' => $m])) . '"><title>' . MONTHS[$m - 1] . ': ' . $vals['generated'] . ' erzeugt, ' . $vals['scans'] . ' Klicks, ' . $vals['redeemed'] . ' eingelöst</title>'
        . '<rect class="' . ($month === $m ? 'sel' : 'hit') . '" x="' . $x0 . '" y="0" width="' . $groupW . '" height="' . ($H - $bottom + 8) . '" rx="4"/>';
    foreach ($series as $k => [$key, , $color]) {
        $hgt = $plotH * $vals[$key] / $top;
        echo '<rect x="' . round($x0 + 7 + $k * $barW, 2) . '" y="' . round(12 + $plotH - $hgt, 2) . '" width="' . round($barW - 1.5, 2) . '" height="' . round($hgt, 2) . '" rx="2" fill="' . $color . '"/>';
    }
    echo '<text x="' . ($x0 + $groupW / 2) . '" y="' . ($H - 8) . '" text-anchor="middle"' . ($month === $m ? ' style="font-weight:700;fill:#283241"' : '') . '>' . MONTHS_SHORT[$m - 1] . '</text></a>';
}
echo '</svg><p class="hint" style="margin:6px 0 0">Ein Klick auf einen Monat zeigt dessen Zahlen unten.</p></div></div>';

// Trichter
echo '<div><h2>Von der Karte zum Besuch</h2><div class="panel2 funnel">';
foreach ([['Erzeugt', $all['generated'], '#283241'], ['Gescannt', $all['scanned'], '#34829e'], ['Gutschein eingelöst', $all['redeemed'], '#afcd46']] as [$name, $value, $color]) {
    $share = $pct($value, max(1, $all['generated']));
    echo '<div class="row"><span>' . $name . '</span><div class="track"><div class="fill" style="width:' . max($value ? 2 : 0, $share) . '%;background:' . $color . '"></div></div><strong>' . $fmt($value) . ' <small>(' . $share . ' %)</small></strong></div>';
}
echo '<p class="hint" style="margin:8px 0 0">Alle Karten bisher. «Gescannt» zählt jede Karte einmal, auch wenn der Code mehrfach geklickt wurde.</p></div></div></div>';

// Je Kartentyp
echo '<h2>Je Kartentyp · ' . h($periodName) . '</h2><div class="panel2">';
if (!$data['designs']) {
    echo '<p class="empty">In diesem Zeitraum gibt es noch keine Zahlen.</p>';
} else {
    $mx = max(1, ...array_values(array_map(static fn (array $d): int => max($d['generated'], $d['scans']), $data['designs'])));
    echo '<table class="t"><tr><th>Karte</th><th>Erzeugt</th><th>Klicks</th><th>Gescannt</th><th>Eingelöst</th></tr>';
    foreach ($data['designs'] as $id => $d) {
        echo '<tr><td>' . h($id . ' ' . (designs()[$id]['title'] ?? '')) . '</td>'
            . '<td><span class="mini" style="width:' . round(80 * $d['generated'] / $mx) . 'px;background:#283241"></span>' . $d['generated'] . '</td>'
            . '<td><span class="mini" style="width:' . round(80 * $d['scans'] / $mx) . 'px;background:#34829e"></span>' . $d['scans'] . '</td>'
            . '<td>' . $d['scanned'] . ($d['generated'] ? ' <small>(' . $pct($d['scanned'], $d['generated']) . ' %)</small>' : '') . '</td><td>' . $d['redeemed'] . '</td></tr>';
    }
    echo '</table><p class="hint" style="margin:8px 0 0">«Gescannt in Prozent» bezieht sich auf die im Zeitraum erzeugten Karten, kann also über 100 % liegen, wenn ältere Karten gescannt wurden.</p>';
}
echo '</div>';

// Meistgeklickte Karten und Gemeinde
echo '<div class="grid2" style="margin-top:0"><div><h2>Meistgeklickte Karten</h2><div class="panel2">';
if (!$data['top']) {
    echo '<p class="empty">Noch keine Klicks in diesem Zeitraum.</p>';
} else {
    echo '<ol class="top">';
    foreach ($data['top'] as $row) {
        echo '<li><span>' . h($row['number']) . ' <small>' . h(designs()[$row['design']]['title'] ?? '') . '</small></span><strong>' . $row['n'] . ' Klick' . ($row['n'] === 1 ? '' : 's') . '</strong></li>';
    }
    echo '</ol>';
}
echo '</div></div><div><h2>Gemeinde gesamt · ' . h($periodName) . '</h2><div class="panel2"><table class="t"><tr><th></th><th>Gemeinde</th>' . ($scope !== [] ? '<th>Dein Anteil</th>' : '') . '</tr>';
foreach ([['Erzeugte Karten', 'generated'], ['Klicks', 'scans'], ['Eingelöste Gutscheine', 'redeemed']] as [$name, $key]) {
    echo '<tr><td>' . $name . '</td><td>' . $fmt($community[$key]) . '</td>' . ($scope !== [] ? '<td>' . $pct($p[$key], $community[$key]) . ' %</td>' : '') . '</tr>';
}
echo '</table><p class="comm">Jede Karte ist eine Einladung. Danke, dass du sie weitergibst.</p></div></div></div></main>';
pageEnd();
