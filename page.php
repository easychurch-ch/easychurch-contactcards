<?php
declare(strict_types=1);

// Verwaltung der Willkommensseite einer Karte (page.php?id=04) und der Gemeindeangaben (page.php?site=de).
// Jedes Feld hat den Status «freigegeben». Vorschläge sind Entwürfe und erscheinen auf der Seite gelb.
require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/admin-layout.php';
startSession();

$siteLang = isset($_GET['site']) ? (isset(LANGUAGES[$_GET['site']]) ? (string) $_GET['site'] : 'de') : null;
$id = (string) ($_GET['id'] ?? '');
$design = $siteLang === null ? (designs()[$id] ?? null) : null;
if ($siteLang === null && $design === null) {
    http_response_code(404);
    exit('Diese Karte gibt es nicht.');
}
$settingName = $siteLang !== null ? 'site_' . $siteLang : 'landing_' . $id;
$fields = $siteLang !== null ? siteFields() : landingFields();
$load = static fn (?array $stored = null): array => $siteLang !== null ? siteValues($siteLang, $stored) : landingValues($id, $stored);
$back = $siteLang !== null ? 'page.php?site=' . $siteLang : 'page.php?id=' . $id;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireAdminPost();
    $action = (string) ($_POST['action'] ?? 'save');
    if ($action === 'reset') {
        store()->deleteSetting($settingName);
        redirectWith($back, 'Auf die Vorschläge zurückgesetzt. Alle Vorschläge sind wieder Entwürfe.');
    }
    $stored = [];
    $errors = [];
    foreach ($fields as $key => [$label, $max]) {
        $value = cleanText($_POST['f'][$key] ?? '', $max);
        if ($key === 'contact_url' && $value !== '' && cleanRedirect($value) === '') {
            $errors[] = 'Die Kontaktseite muss eine vollständige Adresse sein, die mit https:// beginnt.';
            $value = '';
        }
        if ($key === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Die E-Mail-Adresse ist ungültig.';
            $value = '';
        }
        $stored[$key] = ['v' => $value, 'ok' => $action === 'approve' ? true : isset($_POST['ok'][$key])];
    }
    if ($errors) {
        redirectWith($back, 'Nicht gespeichert: ' . implode(' ', array_unique($errors)));
    }
    store()->saveSetting($settingName, ['f' => $stored]);
    redirectWith($back, $action === 'approve' ? 'Gespeichert, alle Felder sind freigegeben.' : 'Gespeichert.');
}

$values = $load();
$title = $siteLang !== null ? 'Gemeindeangaben (' . LANGUAGES[$siteLang] . ')' : 'Willkommensseite ' . $id . ' ' . $design['title'];
adminStart($title);
$drafts = count(array_filter($values, static fn (array $f): bool => $f['draft'] && $f['v'] !== ''));
$preview = $siteLang !== null ? null : basePath() . 'welcome/' . rawurlencode($id) . '?preview=1';
$groups = [];
foreach ($fields as $key => [$label, $max, $group]) {
    $groups[$group][$key] = [$label, $max];
}
$input = static function (string $key, string $label, int $max, array $values): void {
    $v = $values[$key]['v'] ?? '';
    $draft = ($values[$key]['draft'] ?? false) && $v !== '';
    echo '<div class="pf' . ($draft ? ' draft' : '') . '"><label for="f_' . h($key) . '"><span>' . h($label) . ' <small>(höchstens ' . $max . ')</small></span>';
    echo $max > 90
        ? '<textarea id="f_' . h($key) . '" name="f[' . h($key) . ']" maxlength="' . $max . '" rows="' . min(5, max(2, (int) ceil($max / 80))) . '">' . h($v) . '</textarea>'
        : '<input id="f_' . h($key) . '" name="f[' . h($key) . ']" maxlength="' . $max . '" value="' . h($v) . '">';
    echo '</label><label class="ok"><input type="checkbox" name="ok[' . h($key) . ']" ' . ($v !== '' && !$draft ? 'checked' : '') . '> freigegeben</label>'
        . ($draft ? '<span class="tag">Entwurf</span>' : ($v !== '' ? '<span class="tag done">freigegeben</span>' : '')) . '</div>';
};
?>
<style>
 .pf{display:grid;grid-template-columns:1fr auto;gap:6px 14px;align-items:start;padding:10px 12px;margin:0 0 8px;border:1px solid #d9dde3;border-radius:6px;background:#fff}
 .pf.draft{background:#fff9d6;border-color:#eadf8a}.pf label:first-child{display:block}.pf label span{display:block;font-weight:600;margin-bottom:3px}
 .pf input[type=text],.pf input:not([type]),.pf textarea{width:100%}.pf .ok{white-space:nowrap;font-size:.9rem;padding-top:22px}.pf .tag{grid-column:2;font-size:.75rem;font-weight:700;color:#7a6200;text-align:right;margin-top:-4px}
 .pf .tag.done{color:#2f6b34}.pf small{font-weight:400;color:#6b7684}.sticky-actions{position:sticky;bottom:0;background:#fff;padding:12px 0;border-top:1px solid #d9dde3;display:flex;gap:10px;flex-wrap:wrap}
 details.more{margin:10px 0}details.more summary{cursor:pointer;font-weight:600}
</style>
<main class="narrow">
    <p><a href="<?= h(basePath()) ?>manage.php">← Verwaltung</a><?= $preview ? ' · <a href="' . h($preview) . '" target="_blank" rel="noopener">Vorschau öffnen</a>' : '' ?>
       <?= $siteLang === null ? ' · <a href="' . h(basePath()) . 'card.php?id=' . h($id) . '">Karte bearbeiten</a>' : '' ?></p>
    <?php if ($siteLang !== null): ?>
        <p class="hint">Diese Angaben stehen auf allen Willkommensseiten dieser Sprache: Zeit, Adresse, Ansprechperson und Kontakt.
            Gemeindeangaben: <?php foreach (LANGUAGES as $code => $name): ?><a href="?site=<?= h($code) ?>"><?= $code === $siteLang ? '<strong>' . h($name) . '</strong>' : h($name) ?></a> <?php endforeach ?></p>
    <?php else: ?>
        <p class="hint">Das ist die Seite, auf die der QR-Code dieser Karte führt (wenn keine eigene Weiterleitung eingestellt ist).
            Gemeindeangaben (Zeit, Adresse, Kontakt) pflegst du <a href="?site=<?= h($design['lang']) ?>">hier</a>.</p>
    <?php endif ?>
    <div class="<?= $drafts ? 'warn' : 'box' ?>"><?= $drafts ? "<strong>$drafts Entwurfsfelder.</strong> Sie erscheinen auf der Seite gelb, bis du sie freigibst." : 'Alle Felder sind freigegeben.' ?></div>
    <form method="post">
        <?= csrfField() ?>
        <?php foreach ($groups as $group => $list):
            $shown = array_filter($list, static fn (array $x, string $k): bool => ($values[$k]['v'] ?? '') !== '', ARRAY_FILTER_USE_BOTH);
            $hidden = array_diff_key($list, $shown);
            if (!$shown && $siteLang === null && !in_array($group, ['Hinweis', 'Sprachen'], true)) { $shown = $list; $hidden = []; } ?>
            <h2><?= h($group) ?></h2>
            <?php foreach ($shown as $key => [$label, $max]) { $input($key, $label, $max, $values); } ?>
            <?php if ($hidden): ?><details class="more"><summary>Weitere Felder (leer: erscheinen nicht auf der Seite)</summary>
                <?php foreach ($hidden as $key => [$label, $max]) { $input($key, $label, $max, $values); } ?></details><?php endif ?>
        <?php endforeach ?>
        <div class="sticky-actions">
            <button type="submit" name="action" value="save">Speichern</button>
            <button type="submit" name="action" value="approve" class="secondary">Speichern und alles freigeben</button>
            <button type="submit" name="action" value="reset" class="secondary" onclick="return confirm('Alle Texte dieser Seite wieder auf die Vorschläge setzen? Eigene Änderungen gehen verloren.')">Auf Vorschläge zurücksetzen</button>
        </div>
    </form>
</main>
<?php pageEnd();
