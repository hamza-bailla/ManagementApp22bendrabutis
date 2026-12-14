<?php

declare(strict_types=1);

/**
 * Creating, correcting and deleting time entries. Used by employees (their own entry, within the
 * edit window) and by administrators (corrections for anyone, recorded in the activity log).
 * The employee ID always comes from the caller (the session for employees), never from the form.
 */
final class TimeEntryService
{
    /**
     * @param int   $employeeId whose entry this is
     * @param array $input      work_date, arrival_time, leaving_time, location_id, description, event_id
     * @param array $editor     the signed-in user making the change
     * @return array{id:int, old:?array, new:array}
     */
    public static function save(int $employeeId, array $input, array $editor): array
    {
        $isAdmin = $editor['role'] === 'admin';
        $pdo = db();

        $date = trim((string)($input['work_date'] ?? ''));
        $arrival = substr(trim((string)($input['arrival_time'] ?? '')), 0, 5);
        $leaving = substr(trim((string)($input['leaving_time'] ?? '')), 0, 5);
        $locationId = (int)($input['location_id'] ?? 0);
        $description = trim((string)($input['description'] ?? ''));
        $eventId = (int)($input['event_id'] ?? 0);

        if (!isValidDate($date) || $date > date('Y-m-d')) {
            throw new InvalidArgumentException(t('Choose a valid date that is not in the future.'));
        }
        if (!$isAdmin && $date < self::oldestEditableDate()) {
            throw new InvalidArgumentException(t('Entries older than {days} days must be added or corrected by an administrator.', ['days' => appSettings()['employee_edit_window_days']]));
        }
        $minutes = minutesBetween($arrival, $leaving);
        if (mb_strlen($description) > 500) {
            throw new InvalidArgumentException(t('Description must be 500 characters or fewer.'));
        }

        $employee = fetchRow("SELECT id, status FROM users WHERE id = ? AND role = 'employee'", [$employeeId]);
        if (!$employee || $employee['status'] === 'pending') {
            throw new InvalidArgumentException(t('Employee not found.'));
        }

        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT id, work_date, arrival_time, leaving_time, worked_minutes, location_id, description, event_id FROM time_entries WHERE user_id = ? AND work_date = ? FOR UPDATE');
        $lock->execute([$employeeId, $date]);
        $old = $lock->fetch() ?: null;

        // Location: employees choose from the active list; an unchanged old location stays valid.
        $location = fetchRow('SELECT id, active FROM work_locations WHERE id = ?', [$locationId]);
        $keepsOld = $old && (int)$old['location_id'] === $locationId;
        if (!$location || (!(int)$location['active'] && !$keepsOld && !$isAdmin)) {
            throw new InvalidArgumentException(t('Choose a location from the list.'));
        }

        // Optional event: it must take place on the same day.
        $eventValue = null;
        if ($eventId > 0) {
            $event = fetchRow('SELECT id, event_date FROM events WHERE id = ?', [$eventId]);
            if (!$event || $event['event_date'] !== $date) {
                throw new InvalidArgumentException(t('The linked event must take place on the work date.'));
            }
            $eventValue = $eventId;
        }

        $new = [
            'work_date' => $date,
            'arrival_time' => $arrival . ':00',
            'leaving_time' => $leaving . ':00',
            'worked_minutes' => $minutes,
            'location_id' => $locationId,
            'description' => $description === '' ? null : $description,
            'event_id' => $eventValue,
        ];

        if ($old) {
            $pdo->prepare('UPDATE time_entries SET arrival_time = ?, leaving_time = ?, worked_minutes = ?, location_id = ?, description = ?, event_id = ?,
                    last_edited_by = ?, last_edited_at = NOW() WHERE id = ?')
                ->execute([$new['arrival_time'], $new['leaving_time'], $minutes, $locationId, $new['description'], $eventValue, $editor['id'], $old['id']]);
            $id = (int)$old['id'];
        } else {
            $pdo->prepare('INSERT INTO time_entries (user_id, work_date, arrival_time, leaving_time, worked_minutes, location_id, description, event_id, submitted_at, last_edited_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)')
                ->execute([$employeeId, $date, $new['arrival_time'], $new['leaving_time'], $minutes, $locationId, $new['description'], $eventValue, $isAdmin ? $editor['id'] : null]);
            $id = (int)$pdo->lastInsertId();
        }

        if ($isAdmin) {
            unset($old['id']);
            logActivity((int)$editor['id'], $old ? 'time_entry_corrected' : 'time_entry_added_by_admin', 'time_entry', $id, $old ? $old + ['user_id' => $employeeId] : null, $new + ['user_id' => $employeeId]);
        }
        $pdo->commit();

        return ['id' => $id, 'old' => $old, 'new' => $new];
    }

    /** Administrators only: remove an entry (logged with its old values). */
    public static function delete(int $entryId, array $admin): void
    {
        $pdo = db();
        $pdo->beginTransaction();
        $q = $pdo->prepare('SELECT id, user_id, work_date, arrival_time, leaving_time, worked_minutes, location_id, description, event_id FROM time_entries WHERE id = ? FOR UPDATE');
        $q->execute([$entryId]);
        $old = $q->fetch();
        if (!$old) {
            throw new InvalidArgumentException(t('Time entry not found.'));
        }
        $pdo->prepare('DELETE FROM time_entries WHERE id = ?')->execute([$entryId]);
        logActivity((int)$admin['id'], 'time_entry_deleted', 'time_entry', $entryId, $old, null);
        $pdo->commit();
    }

    /** Employees can create or change entries from this date up to today. */
    public static function oldestEditableDate(): string
    {
        return date('Y-m-d', strtotime('-' . appSettings()['employee_edit_window_days'] . ' days'));
    }

    public static function employeeCanEdit(string $date): bool
    {
        return $date >= self::oldestEditableDate() && $date <= date('Y-m-d');
    }
}
