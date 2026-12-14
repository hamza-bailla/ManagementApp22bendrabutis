<?php
/** Admin workspace shell: picks the section from ?section= and includes app/views/admin/<section>.php. */

$menu = adminMenu();
$section = (string)($_GET['section'] ?? 'overview');
if (!isset($menu[$section])) {
    $section = 'overview';
}
$title = t($menu[$section][0]);
$notice = takeFlash();
$pendingTasks = (int)fetchRow("SELECT COUNT(*) AS c FROM task_assignments WHERE status = 'pending'")['c'];

/** Used by budget-page.php. */
function adminQuery(string $sql, array $params = []): array
{
    return fetchAllRows($sql, $params);
}

/** Active employees for select boxes. */
function activeEmployees(): array
{
    return fetchAllRows("SELECT id, name FROM users WHERE role = 'employee' AND status = 'active' ORDER BY name");
}

/** All employees except pending ones (for history filters: includes deactivated people). */
function historyEmployees(): array
{
    return fetchAllRows("SELECT id, name, status FROM users WHERE role = 'employee' AND status <> 'pending' ORDER BY name");
}

/** A small POST form with one button (delete, toggle, ...). */
function actionButton(string $action, array $fields, string $label, string $confirm = '', string $class = 'button button-soft', string $icon = ''): string
{
    $html = '<form method="post"' . ($confirm !== '' ? ' onsubmit="return confirm(' . e(json_encode($confirm, JSON_UNESCAPED_UNICODE)) . ')"' : '') . '>' . csrfField()
        . '<input type="hidden" name="admin_action" value="' . e($action) . '">';
    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . e($name) . '" value="' . e((string)$value) . '">';
    }
    $content = $icon !== '' ? $icon : e($label);
    return $html . '<button class="' . e($class) . ($icon !== '' ? ' icon-action' : '') . '" type="submit" title="' . e($label) . '" aria-label="' . e($label) . '">' . $content . '</button></form>';
}

function iconEdit(): string
{
    return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/></svg>';
}

function iconDelete(): string
{
    return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="m19 6-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/></svg>';
}

function editLink(string $href, string $label): string
{
    return '<a class="button button-soft icon-action" href="' . e($href) . '" title="' . e($label) . '" aria-label="' . e($label) . '">' . iconEdit() . '</a>';
}

renderAppStart($user, $title, $section, $pendingTasks);
?>
<div class="admin-page-heading"><div><span class="eyebrow"><?= e(t('22 BENDRA BŪTIS · ADMIN')) ?></span><h1><?= e($title) ?></h1><p><?= e(t("Manage your team's daily work from one place.")) ?></p></div></div>
<?php
renderAlerts($error, $notice);
if ($section === 'budget') {
    // The budget module prints English text; translate its static texts on the way out.
    ob_start();
    require dirname(__DIR__) . '/budget-page.php';
    echo translateHtmlTexts((string)ob_get_clean());
} elseif ($section === 'profile') {
    require __DIR__ . '/partials/profile-form.php';
} else {
    require __DIR__ . '/admin/' . $section . '.php';
}
renderAppEnd();
