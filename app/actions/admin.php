<?php

declare(strict_types=1);

/*
 * Administrator actions (POST with admin_action=...). requireAdmin() has already run.
 * Every change is written to the activity log with its old and new values.
 */

function handleAdminAction(array $admin, string $action): never
{
    $budgetActions = ['budget_save', 'budget_delete', 'category_create', 'category_update', 'category_toggle', 'invoice_create',
        'invoice_update', 'invoice_delete', 'payment_create', 'payment_update', 'payment_delete'];
    if (in_array($action, $budgetActions, true)) {
        $pdo = db();
        require dirname(__DIR__) . '/budget-actions.php';
        exit;
    }

    $section = match ($action) {
        'invite' => adminInvite($admin),
        'employee_update' => adminEmployeeUpdate($admin),
        'employee_deactivate' => adminEmployeeStatus($admin, 'deactivated'),
        'employee_reactivate' => adminEmployeeStatus($admin, 'active'),
        'employee_invite_again' => adminInviteAgain($admin),
        'schedule' => adminScheduleCreate($admin),
        'schedule_delete' => adminScheduleDelete($admin),
        'time_entry_save' => adminTimeEntrySave($admin),
        'time_entry_delete' => adminTimeEntryDelete($admin),
        'absence' => adminAbsenceCreate($admin),
        'absence_delete' => adminAbsenceDelete($admin),
        'holiday_pack_create', 'holiday_pack_update' => adminHolidayPackSave($admin, $action),
        'holiday_pack_delete' => adminHolidayPackDelete($admin),
        'holiday_delete' => adminHolidaysDelete($admin),
        'holidays_load_public' => adminLoadPublicHolidays($admin),
        'task', 'task_update' => adminTaskSave($admin, $action),
        'task_delete' => adminTaskDelete($admin),
        'assignment_reopen' => adminAssignmentReopen($admin),
        'event', 'event_update' => adminEventSave($admin, $action),
        'event_delete' => adminEventDelete($admin),
        'location', 'location_update' => adminLocationSave($admin, $action),
        'location_toggle' => adminLocationToggle($admin),
        'location_delete' => adminLocationDelete($admin),
        default => throw new InvalidArgumentException(t('Unknown admin action.')),
    };
    if (!isset($_SESSION['flash'])) {
        flash(t('Saved successfully.'));
    }
    $back = (string)($_POST['return_to'] ?? '');
    // Only allow returning to a page inside the admin area.
    redirect(preg_match('#^/admin\?section=[a-z_]+(&[\w=\-&%]*)?$#', $back) ? $back : '/admin?section=' . $section);
}

// ================================================================ helpers

function postString(string $key, int $maxLength = 0): string
{
    $value = trim((string)($_POST[$key] ?? ''));
    if ($maxLength > 0 && mb_strlen($value) > $maxLength) {
        throw new InvalidArgumentException(t('A field is too long (maximum {max} characters).', ['max' => $maxLength]));
    }
    return $value;
}

function findEmployee(int $id, bool $activeOnly = false): array
{
    $employee = fetchRow("SELECT id, name, email, status FROM users WHERE id = ? AND role = 'employee'" . ($activeOnly ? " AND status = 'active'" : ''), [$id]);
    if (!$employee) {
        throw new InvalidArgumentException(t('Employee not found.'));
    }
    return $employee;
}

/** All ids must be active employees. */
function assertActiveEmployees(array $ids): void
{
    if (!$ids) {
        return;
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $count = (int)fetchRow("SELECT COUNT(*) AS c FROM users WHERE role = 'employee' AND status = 'active' AND id IN ($marks)", $ids)['c'];
    if ($count !== count($ids)) {
        throw new InvalidArgumentException(t('Choose only active employees.'));
    }
}

function createInvitation(int $userId, int $adminId): string
{
    $token = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', time() + appSettings()['invitation_hours'] * 3600);
    db()->prepare('UPDATE invitations SET expires_at = NOW() WHERE user_id = ? AND accepted_at IS NULL AND expires_at > NOW()')->execute([$userId]);
    db()->prepare('INSERT INTO invitations (user_id, token_hash, expires_at, created_by) VALUES (?, ?, ?, ?)')
        ->execute([$userId, hash('sha256', $token), $expires, $adminId]);
    return $token;
}

/** E-mail the invitation. Returns a flash message for the admin. */
function sendInvitation(string $name, string $email, string $token, string $locale = 'lt'): string
{
    $link = appUrl() . '/?invite=' . $token;
    $hours = appSettings()['invitation_hours'];
    $sent = Mailer::send(
        $email,
        t('Your staff account invitation', [], $locale) . ' · 22 Bendra Būtis',
        t("Hello {name},\n\nAn account has been created for you in the 22 Bendra Būtis working-hours app.\nOpen this link within {hours} hours and choose your password:\n{link}\n\nIf you were not expecting this e-mail, ignore it.", ['name' => $name, 'hours' => $hours, 'link' => $link], $locale)
    );
    return $sent
        ? t('Invitation sent to {email}. The link is valid for {hours} hours.', ['email' => $email, 'hours' => $hours])
        : t('The e-mail could not be sent. Share this link privately with the employee within {hours} hours: {link}', ['hours' => $hours, 'link' => $link]);
}

/** @return int[] working weekdays 1..7 from the form */
function postedWorkingDays(): array
{
    $days = array_values(array_unique(array_map('intval', is_array($_POST['working_days'] ?? null) ? $_POST['working_days'] : [])));
    sort($days);
    if (!$days || array_filter($days, static fn(int $d) => $d < 1 || $d > 7)) {
        throw new InvalidArgumentException(t('Choose at least one working day.'));
    }
    return $days;
}

/**
 * Add a schedule version starting on $from. Earlier versions are kept unchanged up to the day before,
 * so past months keep their old target. A version already starting on $from is replaced.
 */
function saveScheduleVersion(int $userId, int $minutes, array $workingDays, string $from, int $adminId): void
{
    if ($minutes < 1 || $minutes > 1440 || !isValidDate($from)) {
        throw new InvalidArgumentException(t('Enter a daily target between 1 and 1440 minutes and a valid start date.'));
    }
    $pdo = db();
    $daysJson = json_encode(array_values($workingDays));

    $same = fetchRow('SELECT id, daily_target_minutes, working_days FROM employee_schedules WHERE user_id = ? AND effective_from = ?', [$userId, $from]);
    if ($same) {
        $pdo->prepare('UPDATE employee_schedules SET daily_target_minutes = ?, working_days = ? WHERE id = ?')->execute([$minutes, $daysJson, $same['id']]);
        logActivity($adminId, 'schedule_updated', 'employee_schedule', (int)$same['id'],
            ['daily_target_minutes' => (int)$same['daily_target_minutes'], 'working_days' => json_decode((string)$same['working_days'], true)],
            ['user_id' => $userId, 'daily_target_minutes' => $minutes, 'working_days' => $workingDays, 'effective_from' => $from]);
        return;
    }

    // The version that covers $from ends the day before.
    $previous = fetchRow('SELECT id, effective_to FROM employee_schedules WHERE user_id = ? AND effective_from < ? AND (effective_to IS NULL OR effective_to >= ?) ORDER BY effective_from DESC LIMIT 1', [$userId, $from, $from]);
    if ($previous) {
        $pdo->prepare('UPDATE employee_schedules SET effective_to = DATE_SUB(?, INTERVAL 1 DAY) WHERE id = ?')->execute([$from, $previous['id']]);
    }
    // The new version ends where the next one starts (if a later version already exists).
    $next = fetchRow('SELECT effective_from FROM employee_schedules WHERE user_id = ? AND effective_from > ? ORDER BY effective_from LIMIT 1', [$userId, $from]);
    $to = $next ? date('Y-m-d', strtotime($next['effective_from'] . ' -1 day')) : ($previous['effective_to'] ?? null);

    $pdo->prepare('INSERT INTO employee_schedules (user_id, daily_target_minutes, working_days, effective_from, effective_to) VALUES (?, ?, ?, ?, ?)')
        ->execute([$userId, $minutes, $daysJson, $from, $to]);
    logActivity($adminId, 'schedule_created', 'employee_schedule', (int)$pdo->lastInsertId(), null,
        ['user_id' => $userId, 'daily_target_minutes' => $minutes, 'working_days' => $workingDays, 'effective_from' => $from, 'effective_to' => $to]);
}

// ================================================================ employees

function adminInvite(array $admin): string
{
    $name = postString('name', 160);
    $email = mb_strtolower(postString('email', 190));
    $type = (string)($_POST['employment_type'] ?? 'full_time');
    $from = postString('effective_from') ?: date('Y-m-d');
    $types = appSettings()['employment_types'];
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !isset($types[$type]) || !isValidDate($from)) {
        throw new InvalidArgumentException(t('Enter a name, valid email, employment type and start date.'));
    }
    if (fetchRow('SELECT id FROM users WHERE email = ?', [$email])) {
        throw new InvalidArgumentException(t('An account already exists for that email.'));
    }

    $pdo = db();
    $pdo->beginTransaction();
    // The account gets a random unusable password until the employee chooses one through the invitation.
    $pdo->prepare("INSERT INTO users (name, email, password, role, status) VALUES (?, ?, ?, 'employee', 'pending')")
        ->execute([$name, $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]);
    $userId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO employees (user_id, employment_type) VALUES (?, ?)')->execute([$userId, $type]);
    saveScheduleVersion($userId, $types[$type]['minutes'], [1, 2, 3, 4, 5], $from, (int)$admin['id']);
    $token = createInvitation($userId, (int)$admin['id']);
    logActivity((int)$admin['id'], 'employee_invited', 'user', $userId, null, ['name' => $name, 'email' => $email, 'employment_type' => $type]);
    $pdo->commit();

    flash(sendInvitation($name, $email, $token));
    return 'employees';
}

function adminInviteAgain(array $admin): string
{
    $employee = findEmployee((int)($_POST['user_id'] ?? 0));
    if ($employee['status'] !== 'pending') {
        throw new InvalidArgumentException(t('Only pending employees can receive a new setup link.'));
    }
    $pdo = db();
    $pdo->beginTransaction();
    $token = createInvitation((int)$employee['id'], (int)$admin['id']);
    logActivity((int)$admin['id'], 'employee_invitation_resent', 'user', (int)$employee['id']);
    $pdo->commit();
    flash(sendInvitation($employee['name'], $employee['email'], $token));
    return 'employees';
}

function adminEmployeeUpdate(array $admin): string
{
    $employeeId = (int)($_POST['user_id'] ?? 0);
    $name = postString('name', 160);
    $email = mb_strtolower(postString('email', 190));
    $type = (string)($_POST['employment_type'] ?? '');
    $notes = postString('notes', 2000);
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !isset(appSettings()['employment_types'][$type])) {
        throw new InvalidArgumentException(t('Enter a valid employee name, email and employment type.'));
    }
    findEmployee($employeeId);
    if (fetchRow('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $employeeId])) {
        throw new InvalidArgumentException(t('Another account already uses that email.'));
    }
    $old = fetchRow('SELECT u.name, u.email, e.employment_type, e.notes FROM users u LEFT JOIN employees e ON e.user_id = u.id WHERE u.id = ?', [$employeeId]);

    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')->execute([$name, $email, $employeeId]);
    $pdo->prepare('INSERT INTO employees (user_id, employment_type, notes) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE employment_type = VALUES(employment_type), notes = VALUES(notes)')
        ->execute([$employeeId, $type, $notes === '' ? null : $notes]);
    logActivity((int)$admin['id'], 'employee_updated', 'user', $employeeId, $old, ['name' => $name, 'email' => $email, 'employment_type' => $type, 'notes' => $notes]);
    $pdo->commit();
    flash(t('Employee saved. Change the daily target under Schedules & targets.'));
    return 'employees';
}

function adminEmployeeStatus(array $admin, string $status): string
{
    $employee = findEmployee((int)($_POST['user_id'] ?? 0));
    if ($status === 'active' && $employee['status'] !== 'deactivated') {
        throw new InvalidArgumentException(t('Only deactivated employees can be reactivated.'));
    }
    $pdo = db();
    $pdo->beginTransaction();
    // session_version + 1 ends the employee's open sessions immediately.
    $pdo->prepare('UPDATE users SET status = ?, session_version = session_version + 1 WHERE id = ?')->execute([$status, $employee['id']]);
    if ($status === 'deactivated') {
        $pdo->prepare('UPDATE invitations SET expires_at = NOW() WHERE user_id = ? AND accepted_at IS NULL')->execute([$employee['id']]);
    }
    logActivity((int)$admin['id'], $status === 'active' ? 'employee_reactivated' : 'employee_deactivated', 'user', (int)$employee['id'], ['status' => $employee['status']], ['status' => $status]);
    $pdo->commit();
    flash($status === 'active' ? t('Employee reactivated.') : t('Employee deactivated. Their history is kept.'));
    return 'employees';
}

// ================================================================ schedules

function adminScheduleCreate(array $admin): string
{
    $employee = findEmployee((int)($_POST['user_id'] ?? 0));
    $pdo = db();
    $pdo->beginTransaction();
    saveScheduleVersion((int)$employee['id'], (int)($_POST['daily_target_minutes'] ?? 0), postedWorkingDays(), postString('effective_from'), (int)$admin['id']);
    $pdo->commit();
    flash(t('Schedule saved. Earlier dates keep their previous target.'));
    return 'targets';
}

function adminScheduleDelete(array $admin): string
{
    $id = (int)($_POST['schedule_id'] ?? 0);
    $schedule = fetchRow('SELECT * FROM employee_schedules WHERE id = ?', [$id]);
    if (!$schedule) {
        throw new InvalidArgumentException(t('Schedule not found.'));
    }
    $pdo = db();
    $pdo->beginTransaction();
    // The previous version takes over the deleted period, so there is no gap.
    $previous = fetchRow('SELECT id FROM employee_schedules WHERE user_id = ? AND effective_from < ? ORDER BY effective_from DESC LIMIT 1', [$schedule['user_id'], $schedule['effective_from']]);
    if ($previous) {
        $pdo->prepare('UPDATE employee_schedules SET effective_to = ? WHERE id = ?')->execute([$schedule['effective_to'], $previous['id']]);
    }
    $pdo->prepare('DELETE FROM employee_schedules WHERE id = ?')->execute([$id]);
    logActivity((int)$admin['id'], 'schedule_deleted', 'employee_schedule', $id, $schedule, null);
    $pdo->commit();
    flash(t('Schedule version deleted.'));
    return 'targets';
}

// ================================================================ time entries (corrections)

function adminTimeEntrySave(array $admin): string
{
    $employeeId = (int)($_POST['user_id'] ?? 0);
    TimeEntryService::save($employeeId, $_POST, $admin);
    flash(t('Time entry saved and recorded in the activity log.'));
    return 'hours';
}

function adminTimeEntryDelete(array $admin): string
{
    TimeEntryService::delete((int)($_POST['entry_id'] ?? 0), $admin);
    flash(t('Time entry deleted and recorded in the activity log.'));
    return 'hours';
}

// ================================================================ absences

function adminAbsenceCreate(array $admin): string
{
    $employee = findEmployee((int)($_POST['user_id'] ?? 0));
    $type = (string)($_POST['type'] ?? '');
    $start = postString('start_date');
    $end = postString('end_date');
    $minutesRaw = postString('minutes_per_day');
    $note = postString('note', 500);
    $minutes = $minutesRaw === '' ? null : (int)$minutesRaw;

    if (!isset(appSettings()['absence_types'][$type]) || !isValidDate($start) || !isValidDate($end) || $end < $start
        || ($minutes !== null && ($minutes < 1 || $minutes > 1440))) {
        throw new InvalidArgumentException(t('Enter valid absence details.'));
    }
    if (fetchRow('SELECT id FROM absences WHERE user_id = ? AND start_date <= ? AND end_date >= ?', [$employee['id'], $end, $start])) {
        throw new InvalidArgumentException(t('This employee already has an absence in that period. Revoke it first or choose other dates.'));
    }
    $pdo = db();
    $pdo->prepare('INSERT INTO absences (user_id, type, start_date, end_date, minutes_per_day, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$employee['id'], $type, $start, $end, $minutes, $note === '' ? null : $note, $admin['id']]);
    logActivity((int)$admin['id'], 'absence_created', 'absence', (int)$pdo->lastInsertId(), null,
        ['user_id' => (int)$employee['id'], 'type' => $type, 'start_date' => $start, 'end_date' => $end, 'minutes_per_day' => $minutes]);
    flash(t('Absence registered.'));
    return 'absences';
}

function adminAbsenceDelete(array $admin): string
{
    $id = (int)($_POST['absence_id'] ?? 0);
    $old = fetchRow('SELECT user_id, type, start_date, end_date, minutes_per_day, note FROM absences WHERE id = ?', [$id]);
    if (!$old) {
        throw new InvalidArgumentException(t('Absence record not found.'));
    }
    db()->prepare('DELETE FROM absences WHERE id = ?')->execute([$id]);
    logActivity((int)$admin['id'], 'absence_deleted', 'absence', $id, $old, null);
    flash(t('Absence revoked.'));
    return 'absences';
}

// ================================================================ holidays

function adminHolidayPackSave(array $admin, string $action): string
{
    $name = postString('name', 160);
    $start = postString('start_date');
    $end = postString('end_date');
    $excludeWeekends = isset($_POST['exclude_weekends']) ? 1 : 0;
    if ($name === '' || !isValidDate($start) || !isValidDate($end) || $end < $start) {
        throw new InvalidArgumentException(t('Enter a holiday name and valid start and end dates.'));
    }
    if ((new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days > 365) {
        throw new InvalidArgumentException(t('A holiday pack can include up to 366 calendar days.'));
    }
    $packId = $action === 'holiday_pack_update' ? (int)($_POST['holiday_pack_id'] ?? 0) : 0;
    $old = null;
    if ($action === 'holiday_pack_update') {
        $old = fetchRow('SELECT name, start_date, end_date, exclude_weekends FROM holiday_groups WHERE id = ?', [$packId]);
        if (!$old) {
            throw new InvalidArgumentException(t('Holiday pack not found.'));
        }
    }

    // Dates in the range. Dates that are already public holidays are skipped (they are non-working anyway).
    $dates = [];
    for ($day = new DateTimeImmutable($start); $day->format('Y-m-d') <= $end; $day = $day->modify('+1 day')) {
        if ($excludeWeekends && (int)$day->format('N') >= 6) {
            continue;
        }
        $dates[] = $day->format('Y-m-d');
    }
    if (!$dates) {
        throw new InvalidArgumentException(t('This range contains only weekend dates. Include weekends or choose weekday dates.'));
    }
    $marks = implode(',', array_fill(0, count($dates), '?'));
    $taken = fetchAllRows("SELECT holiday_date, holiday_group_id FROM holidays WHERE holiday_date IN ($marks)", $dates);
    $skip = [];
    foreach ($taken as $row) {
        if ($row['holiday_group_id'] === null) {
            $skip[] = $row['holiday_date'];          // public holiday: keep it, skip in this pack
        } elseif ((int)$row['holiday_group_id'] !== $packId) {
            throw new InvalidArgumentException(t('One or more selected dates are already in another holiday pack.'));
        }
    }
    $dates = array_values(array_diff($dates, $skip));

    $pdo = db();
    $pdo->beginTransaction();
    if ($packId) {
        $pdo->prepare('UPDATE holiday_groups SET name = ?, start_date = ?, end_date = ?, exclude_weekends = ? WHERE id = ?')
            ->execute([$name, $start, $end, $excludeWeekends, $packId]);
        $pdo->prepare('DELETE FROM holidays WHERE holiday_group_id = ?')->execute([$packId]);
    } else {
        $pdo->prepare('INSERT INTO holiday_groups (name, start_date, end_date, exclude_weekends, is_custom, created_by) VALUES (?, ?, ?, ?, 1, ?)')
            ->execute([$name, $start, $end, $excludeWeekends, $admin['id']]);
        $packId = (int)$pdo->lastInsertId();
    }
    $insert = $pdo->prepare('INSERT INTO holidays (holiday_group_id, holiday_date, name, is_custom) VALUES (?, ?, ?, 1)');
    foreach ($dates as $date) {
        $insert->execute([$packId, $date, $name]);
    }
    logActivity((int)$admin['id'], $old ? 'holiday_pack_updated' : 'holiday_pack_created', 'holiday_group', $packId, $old,
        ['name' => $name, 'start_date' => $start, 'end_date' => $end, 'exclude_weekends' => $excludeWeekends, 'days' => count($dates)]);
    $pdo->commit();
    flash($old ? t('Holiday pack updated.') : t('Holiday pack created.'));
    return 'holidays';
}

function adminHolidayPackDelete(array $admin): string
{
    $packId = (int)($_POST['holiday_pack_id'] ?? 0);
    $old = fetchRow('SELECT name, start_date, end_date, exclude_weekends FROM holiday_groups WHERE id = ?', [$packId]);
    if (!$old) {
        throw new InvalidArgumentException(t('Holiday pack not found.'));
    }
    db()->prepare('DELETE FROM holiday_groups WHERE id = ?')->execute([$packId]); // its dates are removed by ON DELETE CASCADE
    logActivity((int)$admin['id'], 'holiday_pack_deleted', 'holiday_group', $packId, $old, null);
    flash(t('Holiday pack deleted.'));
    return 'holidays';
}

/** Delete one or more single public-holiday dates. */
function adminHolidaysDelete(array $admin): string
{
    $ids = postedIds('holiday_ids');
    if (!$ids) {
        throw new InvalidArgumentException(t('Select at least one holiday date.'));
    }
    $pdo = db();
    $pdo->beginTransaction();
    $find = $pdo->prepare('SELECT holiday_date, name FROM holidays WHERE id = ? AND holiday_group_id IS NULL');
    $delete = $pdo->prepare('DELETE FROM holidays WHERE id = ?');
    $deleted = 0;
    foreach ($ids as $id) {
        $find->execute([$id]);
        $old = $find->fetch();
        if (!$old) {
            continue;
        }
        $delete->execute([$id]);
        logActivity((int)$admin['id'], 'holiday_deleted', 'holiday', $id, $old, null);
        $deleted++;
    }
    $pdo->commit();
    flash(t('{count} holiday date(s) deleted.', ['count' => $deleted]));
    return 'holidays';
}

function adminLoadPublicHolidays(array $admin): string
{
    $year = (int)($_POST['year'] ?? 0);
    if ($year < 2000 || $year > 2100) {
        throw new InvalidArgumentException(t('Choose a year between 2000 and 2100.'));
    }
    $added = LithuanianHolidays::load(db(), $year);
    logActivity((int)$admin['id'], 'public_holidays_loaded', 'holiday', $year, null, ['year' => $year, 'added' => $added]);
    flash(t('{count} Lithuanian public holidays added for {year}.', ['count' => $added, 'year' => $year]));
    return 'holidays';
}

// ================================================================ tasks

function adminTaskSave(array $admin, string $action): string
{
    $title = postString('title', 180);
    $description = postString('description', 5000);
    $due = postString('due_date');
    $priority = (string)($_POST['priority'] ?? 'normal');
    $assignees = postedIds('assignees');
    if ($title === '' || !isset(appSettings()['task_priorities'][$priority]) || ($due !== '' && !isValidDate($due)) || !$assignees) {
        throw new InvalidArgumentException(t('Add a title, priority, and at least one employee.'));
    }

    $pdo = db();
    $pdo->beginTransaction();
    if ($action === 'task_update') {
        $taskId = (int)($_POST['task_id'] ?? 0);
        $old = fetchRow('SELECT title, description, due_date, priority FROM tasks WHERE id = ?', [$taskId]);
        if (!$old) {
            throw new InvalidArgumentException(t('Task not found.'));
        }
        $current = array_map('intval', array_column(fetchAllRows('SELECT user_id FROM task_assignments WHERE task_id = ?', [$taskId]), 'user_id'));
        $old['assignees'] = $current;
        assertActiveEmployees(array_values(array_diff($assignees, $current))); // newly added people must be active
        $pdo->prepare('UPDATE tasks SET title = ?, description = ?, due_date = ?, priority = ? WHERE id = ?')
            ->execute([$title, $description === '' ? null : $description, $due === '' ? null : $due, $priority, $taskId]);
        $removed = array_diff($current, $assignees);
        if ($removed) {
            $marks = implode(',', array_fill(0, count($removed), '?'));
            $pdo->prepare("DELETE FROM task_assignments WHERE task_id = ? AND user_id IN ($marks)")->execute([$taskId, ...array_values($removed)]);
        }
        $addIds = array_diff($assignees, $current);
    } else {
        assertActiveEmployees($assignees);
        $old = null;
        $pdo->prepare('INSERT INTO tasks (title, description, due_date, priority, created_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$title, $description === '' ? null : $description, $due === '' ? null : $due, $priority, $admin['id']]);
        $taskId = (int)$pdo->lastInsertId();
        $addIds = $assignees;
    }
    $assign = $pdo->prepare('INSERT INTO task_assignments (task_id, user_id) VALUES (?, ?)');
    foreach ($addIds as $employeeId) {
        $assign->execute([$taskId, $employeeId]);
    }
    logActivity((int)$admin['id'], $old ? 'task_updated' : 'task_created', 'task', $taskId, $old,
        ['title' => $title, 'due_date' => $due, 'priority' => $priority, 'assignees' => $assignees]);
    $pdo->commit();
    flash($old ? t('Task updated.') : t('Task created.'));
    return 'tasks';
}

function adminTaskDelete(array $admin): string
{
    $taskId = (int)($_POST['task_id'] ?? 0);
    $old = fetchRow('SELECT title, description, due_date, priority FROM tasks WHERE id = ?', [$taskId]);
    if (!$old) {
        throw new InvalidArgumentException(t('Task not found.'));
    }
    db()->prepare('DELETE FROM tasks WHERE id = ?')->execute([$taskId]);
    logActivity((int)$admin['id'], 'task_deleted', 'task', $taskId, $old, null);
    flash(t('Task deleted.'));
    return 'tasks';
}

function adminAssignmentReopen(array $admin): string
{
    $id = (int)($_POST['assignment_id'] ?? 0);
    $old = fetchRow('SELECT task_id, user_id, status, completed_at, note FROM task_assignments WHERE id = ?', [$id]);
    if (!$old || $old['status'] !== 'done') {
        throw new InvalidArgumentException(t('Only completed assignments can be reopened.'));
    }
    db()->prepare("UPDATE task_assignments SET status = 'pending', completed_at = NULL WHERE id = ?")->execute([$id]);
    logActivity((int)$admin['id'], 'task_assignment_reopened', 'task_assignment', $id, $old, ['status' => 'pending']);
    flash(t('Assignment reopened.'));
    return 'tasks';
}

// ================================================================ events

function adminEventSave(array $admin, string $action): string
{
    $title = postString('title', 180);
    $date = postString('event_date');
    $start = postString('start_time');
    $end = postString('end_time');
    $place = postString('place', 180);
    $category = postString('category', 80);
    $description = postString('description', 5000);
    $assignees = postedIds('assignees');
    if ($title === '' || !isValidDate($date) || ($start !== '' && !isValidTime($start)) || ($end !== '' && !isValidTime($end))
        || ($end !== '' && $start === '') || ($start !== '' && $end !== '' && $end <= $start)) {
        throw new InvalidArgumentException(t('Enter an event title, date and a valid time range.'));
    }

    $pdo = db();
    $pdo->beginTransaction();
    $values = [$title, $description === '' ? null : $description, $category === '' ? null : $category, $date, $start === '' ? null : $start, $end === '' ? null : $end, $place === '' ? null : $place];
    if ($action === 'event_update') {
        $eventId = (int)($_POST['event_id'] ?? 0);
        $old = fetchRow('SELECT title, category, event_date, start_time, end_time, place FROM events WHERE id = ? FOR UPDATE', [$eventId]);
        if (!$old) {
            throw new InvalidArgumentException(t('Event or workshop not found.'));
        }
        $current = array_map('intval', array_column(fetchAllRows('SELECT user_id FROM event_assignments WHERE event_id = ?', [$eventId]), 'user_id'));
        assertActiveEmployees(array_values(array_diff($assignees, $current)));
        $pdo->prepare('UPDATE events SET title = ?, description = ?, category = ?, event_date = ?, start_time = ?, end_time = ?, place = ? WHERE id = ?')
            ->execute([...$values, $eventId]);
        $pdo->prepare('DELETE FROM event_assignments WHERE event_id = ?')->execute([$eventId]);
        // Time entries linked to this event must stay on the same day as the event.
        if ($old['event_date'] !== $date) {
            $pdo->prepare('UPDATE time_entries SET event_id = NULL WHERE event_id = ?')->execute([$eventId]);
        }
    } else {
        assertActiveEmployees($assignees);
        $old = null;
        $pdo->prepare('INSERT INTO events (title, description, category, event_date, start_time, end_time, place, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([...$values, $admin['id']]);
        $eventId = (int)$pdo->lastInsertId();
    }
    $assign = $pdo->prepare('INSERT INTO event_assignments (event_id, user_id) VALUES (?, ?)');
    foreach ($assignees as $employeeId) {
        $assign->execute([$eventId, $employeeId]);
    }
    logActivity((int)$admin['id'], $old ? 'event_updated' : 'event_created', 'event', $eventId, $old,
        ['title' => $title, 'category' => $category, 'event_date' => $date, 'start_time' => $start, 'end_time' => $end, 'place' => $place, 'responsible' => $assignees]);
    $pdo->commit();
    flash($old ? t('Event or workshop updated.') : t('Event or workshop created.'));
    return 'events';
}

function adminEventDelete(array $admin): string
{
    $eventId = (int)($_POST['event_id'] ?? 0);
    $old = fetchRow('SELECT title, category, event_date, start_time, end_time, place FROM events WHERE id = ?', [$eventId]);
    if (!$old) {
        throw new InvalidArgumentException(t('Event or workshop not found.'));
    }
    db()->prepare('DELETE FROM events WHERE id = ?')->execute([$eventId]); // linked entries keep their hours (event_id becomes NULL)
    logActivity((int)$admin['id'], 'event_deleted', 'event', $eventId, $old, null);
    flash(t('Event or workshop deleted.'));
    return 'events';
}

// ================================================================ locations

function adminLocationSave(array $admin, string $action): string
{
    $name = postString('name', 100);
    if ($name === '') {
        throw new InvalidArgumentException(t('Enter a location name.'));
    }
    $pdo = db();
    if ($action === 'location_update') {
        $id = (int)($_POST['location_id'] ?? 0);
        $old = fetchRow('SELECT name FROM work_locations WHERE id = ?', [$id]);
        if (!$old) {
            throw new InvalidArgumentException(t('Work location not found.'));
        }
        $pdo->prepare('UPDATE work_locations SET name = ? WHERE id = ?')->execute([$name, $id]);
        logActivity((int)$admin['id'], 'location_updated', 'work_location', $id, $old, ['name' => $name]);
    } else {
        $pdo->prepare('INSERT INTO work_locations (name, active) VALUES (?, 1)')->execute([$name]);
        logActivity((int)$admin['id'], 'location_created', 'work_location', (int)$pdo->lastInsertId(), null, ['name' => $name]);
    }
    return 'locations';
}

function adminLocationToggle(array $admin): string
{
    $id = (int)($_POST['location_id'] ?? 0);
    $old = fetchRow('SELECT name, active FROM work_locations WHERE id = ?', [$id]);
    if (!$old) {
        throw new InvalidArgumentException(t('Work location not found.'));
    }
    $active = (int)$old['active'] ? 0 : 1;
    db()->prepare('UPDATE work_locations SET active = ? WHERE id = ?')->execute([$active, $id]);
    logActivity((int)$admin['id'], $active ? 'location_activated' : 'location_deactivated', 'work_location', $id, ['active' => (int)$old['active']], ['active' => $active]);
    flash($active ? t('Location activated.') : t('Location hidden from the entry form. Existing entries keep it.'));
    return 'locations';
}

function adminLocationDelete(array $admin): string
{
    $id = (int)($_POST['location_id'] ?? 0);
    $old = fetchRow('SELECT name, active FROM work_locations WHERE id = ?', [$id]);
    if (!$old) {
        throw new InvalidArgumentException(t('Work location not found.'));
    }
    if (fetchRow('SELECT id FROM time_entries WHERE location_id = ? LIMIT 1', [$id])) {
        throw new InvalidArgumentException(t('This location is used by time entries. Deactivate it instead.'));
    }
    db()->prepare('DELETE FROM work_locations WHERE id = ?')->execute([$id]);
    logActivity((int)$admin['id'], 'location_deleted', 'work_location', $id, $old, null);
    flash(t('Location deleted.'));
    return 'locations';
}
