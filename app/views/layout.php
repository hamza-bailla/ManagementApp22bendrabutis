<?php

declare(strict_types=1);

/*
 * Page frame shared by every screen.
 *   renderHead()      <head> + <body>
 *   renderAppStart()  sidebar + top bar for signed-in users (admin or employee menu)
 *   renderAppEnd()    closes it
 *   renderGuestStart()/renderGuestEnd() for the login, reset and invitation screens
 */

function adminMenu(): array
{
    return [
        'overview' => ['Overview', '⌂'],
        'employees' => ['Employees', '♙'],
        'targets' => ['Schedules & targets', '⌁'],
        'hours' => ['Working hours', '◷'],
        'absences' => ['Absences', '◌'],
        'holidays' => ['Holidays', '✳'],
        'tasks' => ['Tasks', '✓'],
        'events' => ['Events & workshops', '▦'],
        'reports' => ['Reports', '▤'],
        'locations' => ['Work locations', '⌖'],
        'budget' => ['Budget Management', '€'],
        'activity' => ['Activity log', '↻'],
        'profile' => ['My profile', '◎'],
    ];
}

function staffMenu(): array
{
    return [
        'dashboard' => ['Dashboard', '⌂', '/dashboard'],
        'timesheet' => ['Timesheet', '◷', '/timesheet'],
        'tasks' => ['My tasks', '✓', '/tasks'],
        'events' => ['Events', '▦', '/events'],
        'profile' => ['My profile', '◎', '/profile'],
    ];
}

function renderHead(string $title, string $bodyClass = ''): void
{
    ?><!doctype html>
<html lang="<?= e(currentLocale()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> · 22 Bendra Būtis</title>
<link rel="icon" href="<?= e(asset('logo.png')) ?>">
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('modals.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('row-actions.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('extra.css')) ?>">
<script>window.APP_I18N = <?= json_encode(jsTranslations(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script defer src="<?= e(asset('app.js')) ?>"></script>
</head>
<body class="<?= e($bodyClass) ?>">
<?php
}

/** Texts used by public/assets/app.js. */
function jsTranslations(): array
{
    $keys = [
        'Choose an image smaller than 2 MB.', 'Image could not be opened.', 'Image dimensions are not supported.',
        'This browser cannot prepare the image.', 'Image could not be converted.', 'The photo could not be prepared. Try another image.',
        'Leaving time must be later than arrival time.', 'Close dialog', 'Select at least one item first.', 'Delete the selected items?',
        'Edit details', 'Details', 'Update annual budget', 'Annual budget', 'Add invoice', 'Edit invoice', 'Add category',
        'Add expense category', 'Edit category', 'Edit expense category', 'Add payment', 'Register payment', 'Edit payment',
    ];
    $out = [];
    foreach ($keys as $key) {
        $out[$key] = t($key);
    }
    return $out;
}

/**
 * @param string $current active menu key
 * @param int    $badge   number shown next to "Tasks" in the admin menu
 */
function renderAppStart(array $user, string $title, string $current, int $badge = 0): void
{
    renderHead($title, 'admin-body');
    $isAdmin = $user['role'] === 'admin';
    $hasAvatar = is_file(avatarFile((int)$user['id']));
    ?>
<aside class="admin-sidebar" id="admin-sidebar">
  <a class="brand admin-brand" href="<?= e(homePath($user)) ?>"><img class="brand-logo" src="<?= e(asset('logo.png')) ?>" alt="22 Bendra Būtis"></a>
  <div class="sidebar-label"><?= e($isAdmin ? t('WORKSPACE') : t('MY WORKSPACE')) ?></div>
  <nav class="admin-nav" aria-label="<?= e(t('Navigation')) ?>">
    <?php if ($isAdmin): ?>
      <?php foreach (adminMenu() as $key => [$label, $symbol]): ?>
        <a class="admin-nav-link <?= $current === $key ? 'active' : '' ?>" href="/admin?section=<?= e($key) ?>">
          <span class="sidebar-symbol"><?= e($symbol) ?></span><?= e(t($label)) ?>
          <?php if ($key === 'tasks' && $badge > 0): ?><span class="nav-count"><?= $badge ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    <?php else: ?>
      <?php foreach (staffMenu() as $key => [$label, $symbol, $url]): ?>
        <a class="admin-nav-link <?= $current === $key ? 'active' : '' ?>" href="<?= e($url) ?>"><span class="sidebar-symbol"><?= e($symbol) ?></span><?= e(t($label)) ?></a>
      <?php endforeach; ?>
    <?php endif; ?>
  </nav>
  <div class="sidebar-bottom">
    <div class="sidebar-user">
      <?php if ($hasAvatar): ?>
        <img class="avatar-initials avatar-photo" src="/avatar?v=<?= filemtime(avatarFile((int)$user['id'])) ?>" alt="">
      <?php else: ?>
        <span class="avatar-initials"><?= e(initials($user['name'])) ?></span>
      <?php endif; ?>
      <span><strong><?= e($user['name']) ?></strong><small><?= e($isAdmin ? t('Administrator') : t('Employee')) ?></small></span>
    </div>
    <a class="sidebar-logout" href="/logout">↪ &nbsp; <?= e(t('Log out')) ?></a>
  </div>
</aside>
<div class="admin-main">
  <header class="admin-topbar">
    <button id="sidebar-toggle" class="sidebar-toggle" type="button" aria-label="<?= e(t('Toggle navigation')) ?>">☰</button>
    <div class="breadcrumbs"><?= e(t('Workspace')) ?> <span>/</span> <strong><?= e($title) ?></strong></div>
    <span class="today-label"><?= e(formatLongDate(date('Y-m-d'))) ?></span>
  </header>
  <main class="admin-content">
<?php
}

function renderAppEnd(): void
{
    ?>
    <div class="admin-note"><?= e(t('Time zone: Europe/Vilnius · Internal staff workspace')) ?></div>
  </main>
</div>
</body>
</html>
<?php
}

function renderGuestStart(string $title): void
{
    renderHead($title);
    $here = strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?') ?: '/';
    $query = $_GET;
    ?>
<header class="topbar">
  <a class="brand" href="/"><img class="brand-logo" src="<?= e(asset('logo.png')) ?>" alt="22 Bendra Būtis"></a>
  <nav class="language-switch" aria-label="<?= e(t('Language')) ?>">
    <?php foreach (appSettings()['locales'] as $code => $label): ?>
      <a class="<?= currentLocale() === $code ? 'active' : '' ?>" href="<?= e($here . '?' . http_build_query(array_merge($query, ['lang' => $code]))) ?>" hreflang="<?= e($code) ?>"><?= e(strtoupper($code)) ?></a>
    <?php endforeach; ?>
  </nav>
</header>
<main class="container">
<?php
}

function renderGuestEnd(): void
{
    ?>
</main>
<footer><span>22 Bendra Būtis</span><span><?= e(t('Staff access only')) ?> · Europe/Vilnius</span></footer>
</body>
</html>
<?php
}

/** Success / error banner. */
function renderAlerts(?string $error, ?string $notice): void
{
    // t() again: messages from older modules (budget) are English keys; already translated text passes through unchanged.
    if ($error) {
        echo '<div class="alert" id="form-validation-error" data-form-action="' . e((string)($_POST['admin_action'] ?? $_POST['action'] ?? '')) . '" role="alert">' . e(t($error)) . '</div>';
    } elseif ($notice) {
        echo '<div class="alert success" role="status">' . e(t($notice)) . '</div>';
    }
}

/** A status pill for a timesheet day. */
function statusTag(?string $status, ?string $fallback = null): string
{
    if ($status === null) {
        return $fallback !== null ? '<span class="status-tag quiet">' . e($fallback) . '</span>' : '—';
    }
    $class = [
        TimesheetCalculator::STATUS_GOOD => 'good',
        TimesheetCalculator::STATUS_INSUFFICIENT => 'mid',
        TimesheetCalculator::STATUS_LOW => 'low',
        TimesheetCalculator::STATUS_MISSING => 'missing',
    ][$status] ?? 'quiet';
    return '<span class="status-tag ' . $class . '">' . e(statusLabel($status)) . '</span>';
}

/** Why a day has no target: holiday name, absence type, or "Day off". */
function dayOffLabel(array $day): string
{
    if ($day['holiday']) {
        return $day['holiday'];
    }
    if ($day['absence_type'] && $day['absence_full_day']) {
        return t(appSettings()['absence_types'][$day['absence_type']] ?? 'Absence');
    }
    return t('Day off');
}
