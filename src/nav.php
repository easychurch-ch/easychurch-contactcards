<?php
declare(strict_types=1);

// Kopfleiste mit Reitern: «Home» ganz links, die übrigen rechtsbündig.
// Jeder sieht «Home» und «Statistik», Cafeteria-Personal zusätzlich «Cafeteria», Admins zusätzlich «Verwaltung».
function appHeader(string $active, string $title = ''): void
{
    $base = h(basePath());
    $tabs = [['stats', 'Statistik', 'stats.php', true]];
    $tabs[] = ['cafeteria', 'Cafeteria', 'admin.php', isStaff() || isAdmin()];
    $tabs[] = ['manage', 'Verwaltung', 'manage.php', isAdmin()];
    $tab = static fn (string $key, string $label, string $href): string => '<a href="' . $base . $href . '" class="tab' . ($key === $active ? ' on' : '')
        . '"' . ($key === $active ? ' aria-current="page"' : '') . '>' . h($label) . '</a>';
    echo '<header class="bar tabs"><nav aria-label="Hauptmenü">' . $tab('home', 'Home', 'index.php') . '<span class="right">';
    foreach ($tabs as [$key, $label, $href, $show]) {
        if ($show) {
            echo $tab($key, $label, $href);
        }
    }
    echo '</span></nav></header>';
    if ($title !== '') {
        echo '<div class="pagetitle"><h1>' . h($title) . '</h1></div>';
    }
}
