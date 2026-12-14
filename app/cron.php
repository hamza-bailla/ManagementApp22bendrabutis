<?php

declare(strict_types=1);

/*
 * Scheduled jobs. Run it from a Hostinger cron job every 15 minutes (every minute also works):
 *   /usr/bin/php /home/USER/management-app/app/cron.php
 *
 * 1. Reminder e-mail (once per working day, after REMINDER_TIME) to active employees who have a
 *    target today and have not registered their hours yet.
 * 2. Pre-load Lithuanian public holidays for this year and next year (only if that year has none yet,
 *    so dates an administrator removed on purpose are not added back).
 * 3. Clean up expired rate-limit rows and old password-reset tokens.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/bootstrap.php';

$pdo = db();
$today = date('Y-m-d');
$log = static fn(string $message) => fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . "] $message\n");

// ---- 1. reminders
$reminderTime = env('REMINDER_TIME', appSettings()['reminder_time_default']);
if ($reminderTime !== 'off' && isValidTime($reminderTime) && date('H:i') >= substr($reminderTime, 0, 5)) {
    $employees = fetchAllRows("SELECT u.id, u.name, u.email, u.locale FROM users u
        WHERE u.role = 'employee' AND u.status = 'active'
          AND NOT EXISTS (SELECT 1 FROM time_entries t WHERE t.user_id = u.id AND t.work_date = ?)
          AND NOT EXISTS (SELECT 1 FROM reminder_log r WHERE r.user_id = u.id AND r.reminder_date = ?)", [$today, $today]);
    $sent = 0;
    foreach ($employees as $employee) {
        $month = TimesheetCalculator::month($pdo, (int)$employee['id'], date('Y-m'));
        $todayRow = array_values(array_filter($month['days'], static fn($d) => $d['work_date'] === $today))[0] ?? null;
        if (!$todayRow || $todayRow['target_minutes'] <= 0) {
            continue; // weekend, holiday, absence or no schedule: no reminder
        }
        $locale = $employee['locale'];
        $ok = Mailer::send(
            $employee['email'],
            t('Reminder: register your working hours', [], $locale),
            t("Hello {name},\n\nYou have not registered your working hours for today ({date}) yet.\nPlease add them here: {link}\n\n22 Bendra Būtis", ['name' => $employee['name'], 'date' => $today, 'link' => appUrl() . '/dashboard'], $locale)
        );
        if ($ok) {
            $pdo->prepare('INSERT IGNORE INTO reminder_log (user_id, reminder_date, sent_at) VALUES (?, ?, NOW())')->execute([$employee['id'], $today]);
            $sent++;
        }
    }
    if ($sent > 0) {
        $log("Reminders sent: $sent");
    }
}

// ---- 2. public holidays
foreach ([(int)date('Y'), (int)date('Y') + 1] as $year) {
    $count = (int)fetchRow('SELECT COUNT(*) AS c FROM holidays WHERE holiday_group_id IS NULL AND holiday_date BETWEEN ? AND ?', [$year . '-01-01', $year . '-12-31'])['c'];
    if ($count === 0) {
        $log('Public holidays loaded for ' . $year . ': ' . LithuanianHolidays::load($pdo, $year));
    }
}

// ---- 3. cleanup
$pdo->exec('DELETE FROM rate_limits WHERE reset_at < NOW()');
$pdo->exec('DELETE FROM password_resets WHERE expires_at < DATE_SUB(NOW(), INTERVAL 7 DAY)');
$pdo->exec('DELETE FROM reminder_log WHERE reminder_date < DATE_SUB(CURDATE(), INTERVAL 90 DAY)');
