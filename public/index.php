<?php

declare(strict_types=1);

/*
 * Front controller: every request goes through this file (see .htaccess / router.php).
 * 1. start a secure session   2. handle a POST action   3. render the page for the URL.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/views/layout.php';

// ---------------------------------------------------------------- session & security headers
session_name('bb_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => isHttps(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');
session_start();

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin'); // keeps reset/invitation tokens out of Referer headers
if (isHttps()) {
    header('Strict-Transport-Security: max-age=31536000');
}

$error = null;
$notice = null;

// Inactivity timeout.
$timeout = appSettings()['session_timeout_seconds'];
if (isset($_SESSION['user'], $_SESSION['last_activity']) && time() - (int)$_SESSION['last_activity'] > $timeout) {
    signOut();
    session_start();
    $error = t('Session expired. Please sign in again.');
}
$_SESSION['last_activity'] = time();

// Language switch for visitors who are not signed in (?lang=en).
if (isset($_GET['lang']) && !isset($_SESSION['user'])) {
    setGuestLocale((string)$_GET['lang']);
}

$path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') ?: '/';
if ($path === '/login') {
    $path = '/';
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Re-check the account on every request (deactivated, role changed, logged out elsewhere).
if (isset($_SESSION['user']) && refreshCurrentUser() === null) {
    signOut();
    session_start();
    $error = t('Your session has ended. Please sign in again.');
}
$user = currentUser();

// ---------------------------------------------------------------- POST actions
if ($method === 'POST') {
    verifyCsrf();
    try {
        if (isset($_POST['admin_action'])) {
            require dirname(__DIR__) . '/app/actions/admin.php';
            handleAdminAction(requireAdmin(), (string)$_POST['admin_action']);
        }
        $action = (string)($_POST['action'] ?? '');
        require_once dirname(__DIR__) . '/app/actions/auth.php';
        require_once dirname(__DIR__) . '/app/actions/employee.php';
        match ($action) {
            'login' => handleLogin(),
            'logout' => handleLogout(),
            'forgot_password' => handleForgotPassword(),
            'reset_password' => handleResetPassword(),
            'accept_invitation' => handleAcceptInvitation(),
            'save_entry' => handleSaveEntry(requireEmployee()),
            'complete_task' => handleCompleteTask(requireEmployee()),
            'profile_update' => handleProfileUpdate(requireLogin()),
            'set_locale' => handleSetLocale(requireLogin()),
            default => throw new InvalidArgumentException(t('Unknown action.')),
        };
    } catch (InvalidArgumentException $exception) {
        rollBackIfNeeded();
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        rollBackIfNeeded();
        error_log('Database error: ' . $exception->getMessage());
        $error = databaseErrorMessage($exception);
    }
    $user = currentUser();
}

function rollBackIfNeeded(): void
{
    try {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
    } catch (Throwable) {
    }
}

function databaseErrorMessage(PDOException $exception): string
{
    $driverCode = (int)($exception->errorInfo[1] ?? 0);
    if ($driverCode === 1146 || $driverCode === 1054) {
        return t('The database is missing tables or columns. Import database/upgrade_2026_12_fixes.sql in phpMyAdmin.');
    }
    if ($driverCode === 1062) {
        return t('A record with these details already exists.');
    }
    if ($driverCode === 1451) {
        return t('This record is still in use and cannot be deleted.');
    }
    return t('Could not save your request. Please try again.');
}

// ---------------------------------------------------------------- pages
$views = dirname(__DIR__) . '/app/views';

if (!$user) {
    match ($path) {
        '/' => require $views . (isset($_GET['invite']) ? '/invitation.php' : '/login.php'),
        '/forgot-password' => require $views . '/forgot-password.php',
        '/reset-password' => require $views . '/reset-password.php',
        default => redirect('/'),
    };
    exit;
}

$isAdmin = $user['role'] === 'admin';
switch ($path) {
    case '/':
        redirect(homePath($user));
    case '/logout':
        require $views . '/logout.php';
        break;
    case '/avatar':
        require $views . '/avatar.php';
        break;
    case '/admin':
        requireAdmin();
        require $views . '/admin.php';
        break;
    case '/admin/export':
        requireAdmin();
        require $views . (str_starts_with((string)($_GET['type'] ?? ''), 'budget_') ? '/../budget-export.php' : '/export.php');
        break;
    case '/dashboard':
        $isAdmin ? redirect('/admin') : require $views . '/dashboard.php';
        break;
    case '/timesheet':
        $isAdmin ? redirect('/admin?section=hours') : require $views . '/timesheet.php';
        break;
    case '/tasks':
        $isAdmin ? redirect('/admin?section=tasks') : require $views . '/tasks.php';
        break;
    case '/events':
        $isAdmin ? redirect('/admin?section=events') : require $views . '/events.php';
        break;
    case '/profile':
        $isAdmin ? redirect('/admin?section=profile') : require $views . '/profile.php';
        break;
    case '/forgot-password':
    case '/reset-password':
        redirect(homePath($user));
    default:
        http_response_code(404);
        renderAppStart($user, t('Page not found'), '');
        echo '<section class="admin-panel"><h2>' . e(t('Page not found')) . '</h2><p><a href="' . e(homePath($user)) . '">' . e(t('Back to the workspace')) . '</a></p></section>';
        renderAppEnd();
}
