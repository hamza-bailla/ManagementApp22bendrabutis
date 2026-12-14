<?php

declare(strict_types=1);

/*
 * End-to-end tests through HTTP against the test database (see tests/run.php).
 * Variables from run.php: $base (server URL), $mailLog (file), $ids (seeded user ids), $pdo.
 */

$today = date('Y-m-d');
$lastWeekday = static function (string $from): string {
    $d = new DateTimeImmutable($from);
    while ((int)$d->format('N') >= 6) {
        $d = $d->modify('-1 day');
    }
    return $d->format('Y-m-d');
};
$workDay = $lastWeekday($today);
$mailLinks = static function (string $pattern) use ($mailLog): array {
    preg_match_all($pattern, is_file($mailLog) ? (string)file_get_contents($mailLog) : '', $m);
    return $m[0];
};
$count = static fn(string $sql, array $params = []): int => (int)fetchRow($sql, $params)['c'];
$employeePassword = 'Employee-Pass-2026!';

$admin = new Browser($base);
$anna = new Browser($base);

section('Login page, headers, language');

test('logged-out home page is only the login screen, in Lithuanian, with noindex', function () use ($base) {
    $guest = new Browser($base);
    $r = $guest->get('/');
    assertSame(200, $r['status']);
    assertContains('name="password"', $r['body']);
    assertContains('Prisijungti', $r['body']);
    assertContains('Pamiršote slaptažodį?', $r['body']);
    assertContains('<meta name="robots" content="noindex,nofollow">', $r['body']);
    assertSame('noindex, nofollow', $r['headers']['x-robots-tag'] ?? '');
    // No self-registration: no sign-up link or form on the public page.
    $body = strtolower($r['body']);
    assertNotContains('href="/register', $body);
    assertNotContains('sign up', $body);
    assertNotContains('registruotis', $body);
    assertTrue($guest->get('/register')['status'] !== 200, '/register must not exist');
    assertContains('Sign in', $guest->get('/?lang=en')['body']);
});

test('protected pages redirect to the login page', function () use ($base) {
    $guest = new Browser($base);
    foreach (['/dashboard', '/admin', '/admin/export?type=report', '/timesheet', '/avatar'] as $path) {
        $r = $guest->get($path);
        assertSame(302, $r['status'], $path);
        assertSame('/', $r['location'], $path);
    }
});

test('a POST without a CSRF token is refused (419)', function () use ($base) {
    $guest = new Browser($base);
    $guest->get('/');
    assertSame(419, $guest->post('/', ['action' => 'login', 'email' => 'admin@test.lt', 'password' => 'x'], false)['status']);
});

test('wrong password and unknown e-mail give the same generic message', function () use ($base) {
    $guest = new Browser($base);
    $a = $guest->login('anna@test.lt', 'wrong-password')['body'];
    $b = $guest->login('nobody@test.lt', 'wrong-password')['body'];
    assertContains('Neteisingas el. paštas arba slaptažodis.', $a);
    assertContains('Neteisingas el. paštas arba slaptažodis.', $b);
});

test('login is rate-limited after 5 failed attempts for an e-mail', function () use ($base) {
    $guest = new Browser($base);
    for ($i = 0; $i < 5; $i++) {
        $guest->login('locked@test.lt', 'wrong');
    }
    assertContains('Per daug bandymų prisijungti', $guest->login('locked@test.lt', 'wrong')['body']);
});

section('Roles and permissions');

test('admin and employee land on their own home pages', function () use ($admin, $anna, $employeePassword) {
    assertSame('/admin', $admin->login('admin@test.lt', 'Admin-Password-2026!')['location']);
    assertSame('/dashboard', $anna->login('anna@test.lt', $employeePassword)['location']);
});

test('an employee cannot reach admin pages, exports or admin actions', function () use ($anna, $count) {
    assertSame(403, $anna->get('/admin')['status']);
    assertSame(403, $anna->get('/admin?section=hours')['status']);
    assertSame(403, $anna->get('/admin/export?type=report&month=' . date('Y-m'))['status']);
    assertSame(403, $anna->get('/admin/export?type=budget_summary&year=2026')['status']);
    $anna->get('/dashboard');
    $before = $count('SELECT COUNT(*) AS c FROM users');
    assertSame(403, $anna->post('/dashboard', ['admin_action' => 'invite', 'name' => 'X', 'email' => 'x@test.lt', 'employment_type' => 'full_time'])['status']);
    assertSame($before, $count('SELECT COUNT(*) AS c FROM users'));
});

test('admin is redirected away from employee-only pages', function () use ($admin) {
    assertSame('/admin', $admin->get('/dashboard')['location']);
    assertSame('/admin?section=tasks', $admin->get('/tasks')['location']);
});

test('EN/LT switch in the top bar changes the language, is saved, and only returns to this site', function () use ($admin, $ids) {
    $page = $admin->get('/admin?section=hours')['body'];
    assertContains('name="action" value="set_locale"', $page);
    assertContains('Darbo valandos', $page, 'Lithuanian by default');

    $r = $admin->post('/', ['action' => 'set_locale', 'locale' => 'en', 'return_to' => '/admin?section=hours']);
    assertSame('/admin?section=hours', $r['location'], 'back to the same page');
    assertContains('Working hours', $admin->get('/admin?section=hours')['body']);
    assertSame('en', fetchRow('SELECT locale FROM users WHERE id = ?', [$ids['admin']])['locale'], 'saved on the account');

    $r = $admin->post('/', ['action' => 'set_locale', 'locale' => 'lt', 'return_to' => '//evil.example/x']);
    assertSame('/admin', $r['location'], 'external return address is ignored');
    $r = $admin->post('/', ['action' => 'set_locale', 'locale' => 'fr', 'return_to' => '/admin']);
    assertSame('lt', fetchRow('SELECT locale FROM users WHERE id = ?', [$ids['admin']])['locale'], 'unsupported language refused');
});

section('Timesheet entries');

test('an employee saves their own entry; a user_id in the form is ignored', function () use ($anna, $ids, $workDay, $count) {
    $anna->get('/timesheet');
    $r = $anna->post('/timesheet', ['action' => 'save_entry', 'user_id' => $ids['ben'], 'work_date' => $workDay, 'arrival_time' => '09:00', 'leaving_time' => '16:30', 'location_id' => 1, 'description' => 'Workshop prep']);
    assertSame(302, $r['status'], 'saved and redirected');
    assertSame(450, (int)fetchRow('SELECT worked_minutes FROM time_entries WHERE user_id = ? AND work_date = ?', [$ids['anna'], $workDay])['worked_minutes']);
    assertSame(0, $count('SELECT COUNT(*) AS c FROM time_entries WHERE user_id = ?', [$ids['ben']]));
});

test('saving the same date again updates the one entry (unique per day)', function () use ($anna, $ids, $workDay, $count) {
    $anna->get('/timesheet');
    $anna->post('/timesheet', ['action' => 'save_entry', 'work_date' => $workDay, 'arrival_time' => '08:00', 'leaving_time' => '16:00', 'location_id' => 1]);
    assertSame(1, $count('SELECT COUNT(*) AS c FROM time_entries WHERE user_id = ? AND work_date = ?', [$ids['anna'], $workDay]));
    assertSame(480, (int)fetchRow('SELECT worked_minutes FROM time_entries WHERE user_id = ? AND work_date = ?', [$ids['anna'], $workDay])['worked_minutes']);
});

test('invalid times, future dates, old dates and wrong events are rejected', function () use ($anna, $today, $pdo, $ids) {
    $anna->get('/timesheet');
    $cases = [
        [['arrival_time' => 'now', 'leaving_time' => '+1 hour'], 'VV:MM'],
        [['arrival_time' => '17:00', 'leaving_time' => '09:00'], 'Išvykimo laikas turi būti vėlesnis'],
        [['work_date' => date('Y-m-d', strtotime('+1 day'))], 'ne ateityje'],
        [['work_date' => date('Y-m-d', strtotime('-10 days'))], 'tik administratorius'],
        [['location_id' => 999], 'Pasirinkite vietą'],
    ];
    foreach ($cases as [$override, $expected]) {
        $r = $anna->post('/timesheet', array_merge(['action' => 'save_entry', 'work_date' => $today, 'arrival_time' => '09:00', 'leaving_time' => '10:00', 'location_id' => 1], $override));
        assertSame(200, $r['status'], json_encode($override));
        assertContains($expected, $r['body'], json_encode($override));
    }
    $pdo->prepare("INSERT INTO events (title, event_date, created_by) VALUES ('Other day', ?, ?)")->execute([date('Y-m-d', strtotime('-1 day')), $ids['admin']]);
    $r = $anna->post('/timesheet', ['action' => 'save_entry', 'work_date' => $today, 'arrival_time' => '09:00', 'leaving_time' => '10:00', 'location_id' => 1, 'event_id' => (int)$pdo->lastInsertId()]);
    assertContains('tą pačią darbo dieną', $r['body']);
});

test('an inactive location cannot be chosen by an employee', function () use ($anna, $pdo, $today) {
    $pdo->exec("INSERT INTO work_locations (name, active) VALUES ('Closed office', 0)");
    $anna->get('/timesheet');
    $r = $anna->post('/timesheet', ['action' => 'save_entry', 'work_date' => $today, 'arrival_time' => '09:00', 'leaving_time' => '10:00', 'location_id' => (int)$pdo->lastInsertId()]);
    assertContains('Pasirinkite vietą', $r['body']);
});

test('admin correction is stored in the activity log with old and new values', function () use ($admin, $ids) {
    $old = date('Y-m-d', strtotime('-20 days'));
    $admin->get('/admin?section=hours');
    $admin->post('/admin?section=hours', ['admin_action' => 'time_entry_save', 'user_id' => $ids['anna'], 'work_date' => $old, 'arrival_time' => '09:00', 'leaving_time' => '12:00', 'location_id' => 1]);
    $entry = fetchRow('SELECT id, last_edited_by FROM time_entries WHERE user_id = ? AND work_date = ?', [$ids['anna'], $old]);
    assertTrue($entry !== null, 'entry older than 7 days added by admin');
    $admin->post('/admin?section=hours', ['admin_action' => 'time_entry_save', 'user_id' => $ids['anna'], 'work_date' => $old, 'arrival_time' => '09:00', 'leaving_time' => '13:00', 'location_id' => 1]);
    $log = fetchRow("SELECT old_values, new_values FROM activity_logs WHERE action = 'time_entry_corrected' AND subject_id = ?", [$entry['id']]);
    assertTrue($log !== null, 'correction logged');
    assertSame(180, json_decode($log['old_values'], true)['worked_minutes']);
    assertSame(240, json_decode($log['new_values'], true)['worked_minutes']);
    assertSame($ids['admin'], (int)fetchRow('SELECT last_edited_by FROM time_entries WHERE id = ?', [$entry['id']])['last_edited_by']);
});

section('Tasks');

test('an employee cannot complete another employee\'s task, even by changing the id', function () use ($anna, $ids) {
    $assignment = (int)fetchRow('SELECT id FROM task_assignments WHERE user_id = ?', [$ids['ben']])['id'];
    $anna->get('/tasks');
    $r = $anna->post('/tasks', ['action' => 'complete_task', 'assignment_id' => $assignment]);
    assertContains('Užduotis nerasta.', $r['body']);
    assertSame('pending', fetchRow('SELECT status FROM task_assignments WHERE id = ?', [$assignment])['status']);
});

test('an employee sees only their own tasks and can complete them with a note', function () use ($anna, $ids) {
    $body = $anna->get('/tasks')['body'];
    assertContains('Anna task', $body);
    assertNotContains('Ben secret task', $body);
    $assignment = (int)fetchRow('SELECT id FROM task_assignments WHERE user_id = ?', [$ids['anna']])['id'];
    $anna->post('/tasks', ['action' => 'complete_task', 'assignment_id' => $assignment, 'note' => 'Finished']);
    $row = fetchRow('SELECT status, note FROM task_assignments WHERE id = ?', [$assignment]);
    assertSame('done', $row['status']);
    assertSame('Finished', $row['note']);
});

test('admin can reopen a completed assignment', function () use ($admin, $ids) {
    $assignment = (int)fetchRow('SELECT id FROM task_assignments WHERE user_id = ?', [$ids['anna']])['id'];
    $admin->get('/admin?section=tasks');
    $admin->post('/admin?section=tasks', ['admin_action' => 'assignment_reopen', 'assignment_id' => $assignment]);
    assertSame('pending', fetchRow('SELECT status FROM task_assignments WHERE id = ?', [$assignment])['status']);
});

section('Schedules, holidays, reports');

test('changing a target from a date leaves earlier months unchanged', function () use ($admin, $ids, $pdo) {
    $previousMonth = date('Y-m', strtotime('first day of last month'));
    $before = TimesheetCalculator::month($pdo, $ids['anna'], $previousMonth)['target_minutes'];
    $admin->get('/admin?section=targets');
    $admin->post('/admin?section=targets', ['admin_action' => 'schedule', 'user_id' => $ids['anna'], 'daily_target_minutes' => 240, 'effective_from' => date('Y-m-01'), 'working_days' => [1, 2, 3, 4, 5]]);
    assertSame($before, TimesheetCalculator::month($pdo, $ids['anna'], $previousMonth)['target_minutes'], 'previous month unchanged');
    $versions = fetchAllRows('SELECT effective_from, effective_to, daily_target_minutes FROM employee_schedules WHERE user_id = ? ORDER BY effective_from', [$ids['anna']]);
    assertSame(2, count($versions));
    assertSame(date('Y-m-d', strtotime(date('Y-m-01') . ' -1 day')), $versions[0]['effective_to']);
    assertSame(240, (int)$versions[1]['daily_target_minutes']);
});

test('loading Lithuanian public holidays adds 16 dates once', function () use ($admin, $count) {
    $admin->get('/admin?section=holidays');
    $admin->post('/admin?section=holidays', ['admin_action' => 'holidays_load_public', 'year' => 2027]);
    $admin->post('/admin?section=holidays', ['admin_action' => 'holidays_load_public', 'year' => 2027]);
    assertSame(16, $count("SELECT COUNT(*) AS c FROM holidays WHERE holiday_date BETWEEN '2027-01-01' AND '2027-12-31'"));
});

test('overlapping absences for the same employee are refused', function () use ($admin, $ids, $count) {
    $admin->get('/admin?section=absences');
    $fields = ['admin_action' => 'absence', 'user_id' => $ids['ben'], 'type' => 'annual_leave', 'start_date' => '2027-07-01', 'end_date' => '2027-07-10'];
    $admin->post('/admin?section=absences', $fields);
    $r = $admin->post('/admin?section=absences', array_merge($fields, ['start_date' => '2027-07-05', 'end_date' => '2027-07-12']));
    assertContains('jau turi nebuvimą', $r['body']);
    assertSame(1, $count('SELECT COUNT(*) AS c FROM absences WHERE user_id = ?', [$ids['ben']]));
});

test('CSV and Excel exports match the report figures', function () use ($admin, $ids, $pdo) {
    $month = date('Y-m');
    $csv = $admin->get('/admin/export?type=report&format=csv&month=' . $month)['body'];
    $expected = TimesheetCalculator::month($pdo, $ids['anna'], $month);
    $annaLine = '';
    foreach (explode("\n", $csv) as $line) {
        if (str_contains($line, 'anna@test.lt')) {
            $annaLine = $line;
        }
    }
    $cells = str_getcsv($annaLine, ';', '"', '');
    assertSame(str_replace('.', ',', (string)round($expected['actual_minutes'] / 60, 2)), $cells[5], 'actual hours');
    $xlsx = $admin->get('/admin/export?type=report&format=xlsx&month=' . $month);
    assertSame("PK\x03\x04", substr($xlsx['body'], 0, 4));
    assertContains('spreadsheetml', $xlsx['headers']['content-type'] ?? '');
});

section('Profile, passwords, sessions');

test('profile photo upload rejects a file that is not an image', function () use ($anna) {
    $file = tempnam(sys_get_temp_dir(), 'txt');
    file_put_contents($file, 'this is not an image');
    $anna->get('/profile');
    $r = $anna->post('/profile', ['action' => 'profile_update', 'locale' => 'lt', 'avatar' => new CURLFile($file, 'image/jpeg', 'photo.jpg')]);
    assertContains('JPG, PNG arba WebP', $r['body']);
});

test('a valid small JPEG is accepted, stored privately and served only to its owner', function () use ($anna, $base, $ids) {
    $file = dirname(__DIR__) . '/fixtures/pixel.jpg'; // 8x8 JPEG
    $anna->get('/profile');
    $anna->post('/profile', ['action' => 'profile_update', 'locale' => 'lt', 'avatar' => new CURLFile($file, 'image/jpeg', 'me.jpg')]);
    $r = $anna->get('/avatar');
    assertSame(200, $r['status']);
    assertSame('image/jpeg', $r['headers']['content-type'] ?? '');
    $guest = new Browser($base);
    assertSame(302, $guest->get('/avatar')['status'], 'not public');
    @unlink(dirname(__DIR__, 2) . '/storage/avatars/' . $ids['anna'] . '.jpg');
});

test('password change needs the current password and a strong new one', function () use ($anna) {
    $anna->get('/profile');
    $weak = $anna->post('/profile', ['action' => 'profile_update', 'locale' => 'lt', 'current_password' => 'Employee-Pass-2026!', 'new_password' => 'weak', 'password_confirmation' => 'weak']);
    assertContains('bent 12 simbolių', $weak['body']);
    $wrong = $anna->post('/profile', ['action' => 'profile_update', 'locale' => 'lt', 'current_password' => 'wrong', 'new_password' => 'New-Strong-Pass-1!', 'password_confirmation' => 'New-Strong-Pass-1!']);
    assertContains('Neteisingas dabartinis slaptažodis', $wrong['body']);
});

test('"log out other devices" ends the other sessions', function () use ($base, $anna, $employeePassword) {
    $phone = new Browser($base);
    $phone->login('anna@test.lt', $employeePassword);
    assertSame(200, $phone->get('/dashboard')['status']);
    $anna->get('/profile');
    $anna->post('/profile', ['action' => 'profile_update', 'locale' => 'lt', 'current_password' => $employeePassword, 'new_password' => 'Changed-Pass-2026!', 'password_confirmation' => 'Changed-Pass-2026!', 'logout_other_devices' => '1']);
    assertSame(302, $phone->get('/dashboard')['status'], 'other device signed out');
    assertSame(200, $anna->get('/dashboard')['status'], 'this device stays signed in');
});

test('forgot password: same answer for unknown e-mails; reset link works once', function () use ($base, $mailLinks) {
    $guest = new Browser($base);
    $guest->get('/forgot-password');
    $guest->post('/forgot-password', ['action' => 'forgot_password', 'email' => 'nobody@test.lt']);
    $unknown = $guest->get('/forgot-password')['body'];
    $guest->post('/forgot-password', ['action' => 'forgot_password', 'email' => 'ben@test.lt']);
    $known = $guest->get('/forgot-password')['body'];
    assertContains('Jei šiuo el. paštu yra aktyvi paskyra', $unknown);
    assertContains('Jei šiuo el. paštu yra aktyvi paskyra', $known);
    $links = $mailLinks('#/reset-password\?token=[a-f0-9]{64}#');
    assertSame(1, count($links), 'one e-mail, only for the real account');
    $path = $links[0];
    $guest->get($path);
    assertSame('/', $guest->post($path, ['action' => 'reset_password', 'token' => substr($path, -64), 'password' => 'Ben-New-Pass-2026!', 'password_confirmation' => 'Ben-New-Pass-2026!'])['location']);
    assertSame('/dashboard', (new Browser($base))->login('ben@test.lt', 'Ben-New-Pass-2026!')['location']);
    assertContains('nebegalioja', $guest->get($path)['body'], 'link cannot be reused');
});

section('Invitations and deactivation');

test('invitation: e-mailed link sets the password and activates the account; it works once', function () use ($admin, $base, $mailLinks) {
    $admin->get('/admin?section=employees');
    $admin->post('/admin?section=employees', ['admin_action' => 'invite', 'name' => 'Neringa', 'email' => 'neringa@test.lt', 'employment_type' => 'part_time_4h', 'effective_from' => date('Y-m-d')]);
    $user = fetchRow("SELECT id, status FROM users WHERE email = 'neringa@test.lt'");
    assertSame('pending', $user['status']);
    $pendingLogin = (new Browser($base))->login('neringa@test.lt', 'anything-at-all');
    assertSame(200, $pendingLogin['status'], 'pending account cannot sign in');
    assertContains('Neteisingas el. paštas arba slaptažodis.', $pendingLogin['body']);
    $links = $mailLinks('#/\?invite=[a-f0-9]{64}#');
    $path = end($links);
    $guest = new Browser($base);
    assertContains('neringa@test.lt', $guest->get($path)['body']);
    assertContains('bent 12 simbolių', $guest->post($path, ['action' => 'accept_invitation', 'token' => substr($path, -64), 'password' => 'weak', 'password_confirmation' => 'weak'])['body']);
    assertSame('/dashboard', $guest->post($path, ['action' => 'accept_invitation', 'token' => substr($path, -64), 'password' => 'Neringa-Pass-2026!', 'password_confirmation' => 'Neringa-Pass-2026!'])['location']);
    assertSame('active', fetchRow('SELECT status FROM users WHERE id = ?', [$user['id']])['status']);
    assertContains('nebegalioja', (new Browser($base))->get($path)['body'], 'used link is invalid');
    assertSame(240, (int)fetchRow('SELECT daily_target_minutes FROM employee_schedules WHERE user_id = ?', [$user['id']])['daily_target_minutes']);
});

test('an expired invitation link is refused', function () use ($admin, $base, $mailLinks, $pdo) {
    $admin->get('/admin?section=employees');
    $admin->post('/admin?section=employees', ['admin_action' => 'invite', 'name' => 'Jonas', 'email' => 'jonas@test.lt', 'employment_type' => 'part_time_2h', 'effective_from' => date('Y-m-d')]);
    $links = $mailLinks('#/\?invite=[a-f0-9]{64}#');
    $path = end($links);
    $pdo->prepare('UPDATE invitations SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE token_hash = ?')->execute([hash('sha256', substr($path, -64))]);
    $body = (new Browser($base))->get($path)['body'];
    assertContains('nebegalioja', $body);
    assertNotContains('name="password"', $body);
});

test('a deactivated employee is signed out at once and cannot sign in again', function () use ($admin, $base, $ids) {
    $ben = new Browser($base);
    $ben->login('ben@test.lt', 'Ben-New-Pass-2026!');
    assertSame(200, $ben->get('/dashboard')['status']);
    $admin->get('/admin?section=employees');
    $admin->post('/admin?section=employees', ['admin_action' => 'employee_deactivate', 'user_id' => $ids['ben']]);
    assertSame(302, $ben->get('/dashboard')['status'], 'open session ended');
    assertContains('Neteisingas el. paštas arba slaptažodis.', $ben->login('ben@test.lt', 'Ben-New-Pass-2026!')['body']);
});

section('Every page renders without PHP errors');

test('all admin sections and employee pages load cleanly', function () use ($admin, $base, $ids) {
    $neringa = new Browser($base);
    $neringa->login('neringa@test.lt', 'Neringa-Pass-2026!');
    $pages = [];
    foreach (array_keys(adminMenu()) as $section) {
        $pages[] = [$admin, '/admin?section=' . $section];
    }
    $pages[] = [$admin, '/admin?section=hours&employee=' . $ids['anna']];
    $pages[] = [$admin, '/admin?section=reports&employee=' . $ids['anna']];
    $pages[] = [$admin, '/admin?section=employees&edit=' . $ids['anna']];
    $pages[] = [$admin, '/admin/export?type=timesheet&format=xlsx&month=' . date('Y-m') . '&employee=' . $ids['anna']];
    $pages[] = [$admin, '/admin/export?type=budget_summary&year=2026'];
    foreach (['/dashboard', '/timesheet', '/timesheet?view=year', '/tasks', '/events', '/events?view=week', '/events?view=list&mine=1', '/profile', '/logout'] as $path) {
        $pages[] = [$neringa, $path];
    }
    foreach ($pages as [$browser, $path]) {
        $r = $browser->get($path);
        assertSame(200, $r['status'], $path);
        foreach (['Fatal error', 'Warning:', 'Notice:', 'Deprecated:', 'Uncaught'] as $problem) {
            assertNotContains($problem, $r['body'], $path);
        }
    }
});

section('Scheduled jobs');

test('reminder e-mail goes once to an employee with a target and no entry today', function () use ($mailLog) {
    $run = static function (): void {
        $env = array_merge(getenv(), ['REMINDER_TIME' => '00:00']);
        $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/app/cron.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        proc_close($process);
    };
    $before = substr_count((string)@file_get_contents($mailLog), 'Priminimas');
    $run();
    $after = substr_count((string)file_get_contents($mailLog), 'Priminimas');
    if ((int)date('N') <= 5 && !isset(LithuanianHolidays::forYear((int)date('Y'))[date('Y-m-d')])) {
        assertTrue($after > $before, 'a reminder was sent today');
    }
    $run();
    assertSame($after, substr_count((string)file_get_contents($mailLog), 'Priminimas'), 'not sent twice');
});
