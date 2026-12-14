<?php

declare(strict_types=1);

/*
 * Page frame shared by every screen.
 *   renderHead()      <head> + <body>
 *   renderAppStart()  sidebar + top bar for signed-in users (admin or employee menu)
 *   renderAppEnd()    closes it
 *   renderGuestStart()/renderGuestEnd() for the login, reset and invitation screens
 */

/** Admin menu: key => [label, icon]. */
function adminMenu(): array
{
    return [
        'overview' => ['Overview', 'home'],
        'employees' => ['Employees', 'people'],
        'targets' => ['Schedules & targets', 'target'],
        'hours' => ['Working hours', 'clock'],
        'absences' => ['Absences', 'moon'],
        'holidays' => ['Holidays', 'star'],
        'tasks' => ['Tasks', 'check'],
        'events' => ['Events & workshops', 'calendar'],
        'reports' => ['Reports', 'chart'],
        'locations' => ['Work locations', 'pin'],
        'budget' => ['Budget Management', 'euro'],
        'activity' => ['Activity log', 'history'],
        'profile' => ['My profile', 'person'],
    ];
}

/** Employee menu: key => [label, icon, url]. */
function staffMenu(): array
{
    return [
        'dashboard' => ['Dashboard', 'home', '/dashboard'],
        'timesheet' => ['Timesheet', 'sheet', '/timesheet'],
        'tasks' => ['My tasks', 'check', '/tasks'],
        'events' => ['Events', 'calendar', '/events'],
        'profile' => ['My profile', 'person', '/profile'],
    ];
}

/** Line icons in the style of iOS SF Symbols (24×24, drawn with the text colour). */
function uiIcon(string $name): string
{
    $paths = [
        'home' => '<path d="M3.5 10.5 12 3.5l8.5 7"/><path d="M5.5 9v11h4.5v-6h4v6h4.5V9"/>',
        'people' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5"/><circle cx="17" cy="9" r="2.5"/><path d="M17.2 14.5c2.3.1 3.8 1.5 4.3 4"/>',
        'target' => '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/>',
        'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3.5 2"/>',
        'moon' => '<path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/>',
        'star' => '<path d="m12 3.5 2.6 5.4 5.9.8-4.3 4.1 1 5.8-5.2-2.8-5.2 2.8 1-5.8-4.3-4.1 5.9-.8z"/>',
        'check' => '<circle cx="12" cy="12" r="8.5"/><path d="m8 12.3 2.7 2.7L16 9.5"/>',
        'calendar' => '<rect x="3.5" y="5" width="17" height="15.5" rx="3.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'chart' => '<path d="M4 20h16"/><rect x="5.5" y="11" width="3" height="6" rx="1"/><rect x="10.5" y="6" width="3" height="11" rx="1"/><rect x="15.5" y="9" width="3" height="8" rx="1"/>',
        'pin' => '<path d="M12 21s-6.5-6-6.5-11a6.5 6.5 0 0 1 13 0c0 5-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
        'euro' => '<path d="M17.5 6.5a6.5 6.5 0 1 0 0 11"/><path d="M4.5 10.5h8M4.5 13.5h8"/>',
        'history' => '<path d="M3.5 12a8.5 8.5 0 1 0 2.5-6"/><path d="M3.5 4v4h4"/><path d="M12 8v4l3 2"/>',
        'person' => '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="10" r="3"/><path d="M6.5 18.2c1.2-2.1 3.2-3.2 5.5-3.2s4.3 1.1 5.5 3.2"/>',
        'sheet' => '<rect x="5" y="3.5" width="14" height="17" rx="3"/><path d="M9 8.5h6M9 12h6M9 15.5h4"/>',
        'more' => '<circle cx="12" cy="12" r="8.5"/><path d="M8 12h.01M12 12h.01M16 12h.01" stroke-width="2.6"/>',
        'logout' => '<path d="M14 4h3a3 3 0 0 1 3 3v10a3 3 0 0 1-3 3h-3"/><path d="M10 16l-4-4 4-4M6 12h9"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'lock' => '<rect x="5" y="10.5" width="14" height="10" rx="2.5"/><path d="M8.5 10.5V7.5a3.5 3.5 0 0 1 7 0v3"/><path d="M12 14.5v2"/>',
    ];
    return '<svg class="ui-icon" viewBox="0 0 24 24" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

/** EN / LT segmented control. Signed in: saved on the account (POST). Signed out: ?lang= link. */
function renderLanguageSwitch(bool $signedIn): void
{
    $here = (string)($_SERVER['REQUEST_URI'] ?? '/');
    if ($signedIn): ?>
  <form class="segmented language-switch" method="post" action="/" aria-label="<?= e(t('Language')) ?>">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="set_locale">
    <input type="hidden" name="return_to" value="<?= e($here) ?>">
    <?php foreach (appSettings()['locales'] as $code => $label): ?>
      <button type="submit" name="locale" value="<?= e($code) ?>" class="<?= currentLocale() === $code ? 'active' : '' ?>" title="<?= e($label) ?>" lang="<?= e($code) ?>" <?= currentLocale() === $code ? 'aria-pressed="true"' : 'aria-pressed="false"' ?>><?= e(strtoupper($code)) ?></button>
    <?php endforeach; ?>
  </form>
    <?php else:
        $path = strtok($here, '?') ?: '/';
        $query = $_GET; ?>
  <nav class="segmented language-switch" aria-label="<?= e(t('Language')) ?>">
    <?php foreach (appSettings()['locales'] as $code => $label): ?>
      <a class="<?= currentLocale() === $code ? 'active' : '' ?>" href="<?= e($path . '?' . http_build_query(array_merge($query, ['lang' => $code]))) ?>" hreflang="<?= e($code) ?>" title="<?= e($label) ?>"><?= e(strtoupper($code)) ?></a>
    <?php endforeach; ?>
  </nav>
    <?php endif;
}

function renderHead(string $title, string $bodyClass = ''): void
{
    ?><!doctype html>
<html lang="<?= e(currentLocale()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#f2f2f7">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<title><?= e($title) ?> · 22 Bendra Būtis</title>
<link rel="icon" href="<?= e(asset('logo.png')) ?>">
<link rel="apple-touch-icon" href="<?= e(asset('logo.png')) ?>">
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('modals.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('row-actions.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('extra.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('budget.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('ios.css')) ?>">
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
    renderHead($title, 'admin-body role-' . $user['role']);
    $isAdmin = $user['role'] === 'admin';
    $hasAvatar = is_file(avatarFile((int)$user['id']));
    ?>
<aside class="admin-sidebar" id="admin-sidebar">
  <a class="brand admin-brand" href="<?= e(homePath($user)) ?>"><img class="brand-logo" src="<?= e(asset('logo.png')) ?>" alt="22 Bendra Būtis"></a>
  <div class="sidebar-label"><?= e($isAdmin ? t('WORKSPACE') : t('MY WORKSPACE')) ?></div>
  <nav class="admin-nav" aria-label="<?= e(t('Navigation')) ?>">
    <?php foreach (menuLinks($user) as $key => [$label, $icon, $url]): ?>
      <a class="admin-nav-link <?= $current === $key ? 'active' : '' ?>" href="<?= e($url) ?>" <?= $current === $key ? 'aria-current="page"' : '' ?>>
        <span class="sidebar-symbol"><?= uiIcon($icon) ?></span><span class="nav-text"><?= e(t($label)) ?></span>
        <?php if ($key === 'tasks' && $badge > 0): ?><span class="nav-count"><?= $badge ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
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
    <a class="sidebar-logout" href="/logout"><?= uiIcon('logout') ?><span><?= e(t('Log out')) ?></span></a>
  </div>
</aside>
<div class="admin-main">
  <header class="admin-topbar">
    <button id="sidebar-toggle" class="sidebar-toggle" data-sidebar-toggle type="button" aria-label="<?= e(t('Toggle navigation')) ?>" aria-controls="admin-sidebar"><?= uiIcon('menu') ?></button>
    <div class="breadcrumbs"><span class="crumb-root"><?= e(t('Workspace')) ?></span> <span class="crumb-sep">/</span> <strong><?= e($title) ?></strong></div>
    <div class="topbar-end">
      <span class="today-label"><?= e(formatLongDate(date('Y-m-d'))) ?></span>
      <?php renderLanguageSwitch(true); ?>
    </div>
  </header>
  <main class="admin-content">
<?php
    $GLOBALS['tabBarState'] = [$user, $current, $badge];
}

/** Sidebar links for the signed-in user: key => [label, icon, url]. */
function menuLinks(array $user): array
{
    if ($user['role'] !== 'admin') {
        return staffMenu();
    }
    $links = [];
    foreach (adminMenu() as $key => [$label, $icon]) {
        $links[$key] = [$label, $icon, '/admin?section=' . $key];
    }
    return $links;
}

/** Bottom tab bar on phones, like an iPhone app. Admins get their 4 main sections + "More" (opens the full menu). */
function renderTabBar(array $user, string $current, int $badge): void
{
    $links = menuLinks($user);
    $isAdmin = $user['role'] === 'admin';
    $tabs = $isAdmin ? array_intersect_key($links, array_flip(['overview', 'hours', 'tasks', 'reports'])) : $links;
    ?>
<nav class="tab-bar" aria-label="<?= e(t('Navigation')) ?>">
  <?php foreach ($tabs as $key => [$label, $icon, $url]): ?>
    <a class="<?= $current === $key ? 'active' : '' ?>" href="<?= e($url) ?>" <?= $current === $key ? 'aria-current="page"' : '' ?>>
      <?= uiIcon($icon) ?><span><?= e(t($label)) ?></span>
      <?php if ($key === 'tasks' && $badge > 0): ?><i class="tab-badge"><?= $badge ?></i><?php endif; ?>
    </a>
  <?php endforeach; ?>
  <?php if ($isAdmin): ?>
    <button type="button" data-sidebar-toggle class="<?= isset($tabs[$current]) ? '' : 'active' ?>" aria-controls="admin-sidebar"><?= uiIcon('more') ?><span><?= e(t('More')) ?></span></button>
  <?php endif; ?>
</nav>
<?php
}

function renderAppEnd(): void
{
    ?>
    <div class="admin-note"><?= e(t('Time zone: Europe/Vilnius · Internal staff workspace')) ?></div>
  </main>
</div>
<?php
    if (isset($GLOBALS['tabBarState'])) {
        renderTabBar(...$GLOBALS['tabBarState']);
    }
    ?>
</body>
</html>
<?php
}

function renderGuestStart(string $title): void
{
    renderHead($title, 'guest-body');
    ?>
<div class="auth-shell">
  <aside class="auth-rail">
    <a class="auth-rail-logo" href="/"><img src="<?= e(asset('logo.png')) ?>" alt="22 Bendra Būtis"></a>
  </aside>
  <div class="auth-main">
    <header class="auth-top"><?php renderLanguageSwitch(false); ?></header>
    <main class="auth-content">
<?php
}

/** Organisations shown at the bottom of the sign-in pages: [image in public/assets, name, website]. */
function sponsors(): array
{
    return [
        ['logo.png', '22 Bendra Būtis', 'https://www.22bendrabutis.lt'],
        ['sponsor-vjpc.png', 'Vilniaus jaunimo politikos centras', 'https://www.vjpc.lt'],
    ];
}

function renderGuestEnd(): void
{
    ?>
    </main>
    <footer class="auth-footer">
      <nav class="auth-links" aria-label="<?= e(t('Help')) ?>">
        <a href="/"><?= e(t('Sign in')) ?></a>
        <a href="/forgot-password"><?= e(t('Forgot password?')) ?></a>
        <span><?= e(t('Staff access only')) ?></span>
        <span>Europe/Vilnius</span>
      </nav>
      <div class="auth-sponsors">
        <span class="auth-sponsors-label"><?= e(t('Supported by')) ?></span>
        <?php foreach (sponsors() as [$file, $name, $url]): ?>
          <a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer" title="<?= e($name) ?>"><img src="<?= e(asset($file)) ?>" alt="<?= e($name) ?>"></a>
        <?php endforeach; ?>
      </div>
    </footer>
  </div>
</div>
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
