<?php

declare(strict_types=1);

/**
 * All working-hours calculations live here.
 *
 * compute() is a PURE function: it receives plain arrays and returns plain arrays,
 * with no database access. That makes it easy to test (see tests/TimesheetCalculatorTest.php).
 * month(), year() and week() load the data from MySQL and then call compute().
 *
 * Rules (SPEC Part 3):
 *  - A day's target comes from the schedule version valid on that date (effective_from/effective_to).
 *    No schedule on a date (e.g. before the employee started) = no target.
 *  - Weekends / non-working weekdays, public holidays and full-day absences have no target.
 *  - A partial absence reduces that day's target by the absence minutes.
 *  - Minutes worked on a day without a target are "extra" minutes, shown separately.
 *  - Status is only given to past/today working days with a target.
 */
final class TimesheetCalculator
{
    public const STATUS_GOOD = 'good';
    public const STATUS_INSUFFICIENT = 'insufficient';
    public const STATUS_LOW = 'low';
    public const STATUS_MISSING = 'missing';

    /** Status for one working day. Thresholds come from app/settings.php. */
    public static function statusFor(?int $workedMinutes, int $targetMinutes): ?string
    {
        if ($targetMinutes <= 0) {
            return null;
        }
        if ($workedMinutes === null) {
            return self::STATUS_MISSING;
        }
        $settings = appSettings()['status'];
        $ratio = $workedMinutes / $targetMinutes;
        if ($ratio >= $settings['good_ratio']) {
            return self::STATUS_GOOD;
        }
        if ($ratio >= $settings['insufficient_ratio']) {
            return self::STATUS_INSUFFICIENT;
        }
        return self::STATUS_LOW;
    }

    /**
     * Calculate one month.
     *
     * @param string $month      'YYYY-MM'
     * @param array  $schedules  rows: daily_target_minutes, working_days (JSON string or array), effective_from, effective_to|null
     * @param array  $entries    rows keyed by 'Y-m-d': worked_minutes, arrival_time, leaving_time, ... (anything else is passed through)
     * @param array  $holidays   'Y-m-d' => holiday name
     * @param array  $absences   rows: start_date, end_date, minutes_per_day|null, type
     * @param string $today      'Y-m-d' (injected so tests can fix "today")
     */
    public static function compute(string $month, array $schedules, array $entries, array $holidays, array $absences, string $today): array
    {
        [$first, $last] = self::monthBounds($month);

        $days = [];
        $totals = [
            'target_minutes' => 0,          // whole month
            'target_to_date_minutes' => 0,  // up to and including today
            'actual_minutes' => 0,          // worked on days that have a target
            'extra_minutes' => 0,           // worked on days without a target
            'entry_count' => 0,
        ];
        $statusCounts = [self::STATUS_GOOD => 0, self::STATUS_INSUFFICIENT => 0, self::STATUS_LOW => 0, self::STATUS_MISSING => 0];

        for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            $weekday = (int)$day->format('N'); // 1 = Monday ... 7 = Sunday
            $isFuture = $date > $today;

            $schedule = self::scheduleOn($schedules, $date);
            $isWorkingWeekday = $schedule !== null && in_array($weekday, self::workingDays($schedule), true);
            $holidayName = $holidays[$date] ?? null;

            // Absences: a full-day absence wins; otherwise take the largest partial absence.
            $absenceType = null;
            $fullAbsence = false;
            $absenceMinutes = 0;
            foreach ($absences as $absence) {
                if ($absence['start_date'] > $date || $absence['end_date'] < $date) {
                    continue;
                }
                $absenceType = $absence['type'] ?? 'other';
                if ($absence['minutes_per_day'] === null) {
                    $fullAbsence = true;
                    break;
                }
                $absenceMinutes = max($absenceMinutes, (int)$absence['minutes_per_day']);
            }

            $target = 0;
            if ($isWorkingWeekday && $holidayName === null && !$fullAbsence) {
                $target = max(0, (int)$schedule['daily_target_minutes'] - $absenceMinutes);
            }

            $entry = $entries[$date] ?? null;
            $worked = $entry === null ? null : (int)$entry['worked_minutes'];
            $hasTarget = $target > 0;

            $status = (!$hasTarget || $isFuture) ? null : self::statusFor($worked, $target);
            $extra = (!$hasTarget && $worked !== null) ? $worked : 0;

            $totals['target_minutes'] += $target;
            if (!$isFuture) {
                $totals['target_to_date_minutes'] += $target;
            }
            if ($worked !== null) {
                $totals['entry_count']++;
                if ($hasTarget) {
                    $totals['actual_minutes'] += $worked;
                }
            }
            $totals['extra_minutes'] += $extra;
            if ($status !== null) {
                $statusCounts[$status]++;
            }

            $days[] = [
                'work_date' => $date,
                'weekday' => $weekday,
                'entry_id' => $entry['id'] ?? null,
                'arrival_time' => $entry['arrival_time'] ?? null,
                'leaving_time' => $entry['leaving_time'] ?? null,
                'worked_minutes' => $worked,
                'target_minutes' => $target,
                'status' => $status,
                'is_non_working' => !$hasTarget,  // greyed row
                'is_future' => $isFuture,
                'holiday' => $holidayName,
                'absence_type' => $absenceType,
                'absence_full_day' => $fullAbsence,
                'location' => $entry['location'] ?? null,
                'location_id' => $entry['location_id'] ?? null,
                'description' => $entry['description'] ?? null,
                'event_id' => $entry['event_id'] ?? null,
                'event_title' => $entry['event_title'] ?? null,
                'extra_minutes' => $extra,
            ];
        }

        return [
            'month' => $month,
            'days' => $days,
            'target_minutes' => $totals['target_minutes'],
            'target_to_date_minutes' => $totals['target_to_date_minutes'],
            'actual_minutes' => $totals['actual_minutes'],
            'extra_minutes' => $totals['extra_minutes'],
            'total_minutes' => $totals['actual_minutes'] + $totals['extra_minutes'],
            'entry_count' => $totals['entry_count'],
            'status_counts' => $statusCounts,
            // Performance is measured against the target that is already due (whole month once it is over).
            'performance_percent' => self::percent($totals['actual_minutes'], $totals['target_to_date_minutes']),
        ];
    }

    /** Sum several month (or day) results. */
    public static function sum(array $results): array
    {
        $sum = ['target_minutes' => 0, 'target_to_date_minutes' => 0, 'actual_minutes' => 0, 'extra_minutes' => 0, 'total_minutes' => 0, 'entry_count' => 0];
        $counts = [self::STATUS_GOOD => 0, self::STATUS_INSUFFICIENT => 0, self::STATUS_LOW => 0, self::STATUS_MISSING => 0];
        foreach ($results as $result) {
            foreach ($sum as $key => $value) {
                $sum[$key] = $value + (int)($result[$key] ?? 0);
            }
            foreach ($counts as $status => $value) {
                $counts[$status] = $value + (int)($result['status_counts'][$status] ?? 0);
            }
        }
        $sum['status_counts'] = $counts;
        $sum['performance_percent'] = self::percent($sum['actual_minutes'], $sum['target_to_date_minutes']);
        return $sum;
    }

    public static function percent(int $actual, int $target): float
    {
        return $target > 0 ? round($actual * 100 / $target, 1) : 0.0;
    }

    // ---------------------------------------------------------------- database loaders

    public static function month(PDO $pdo, int $userId, string $month): array
    {
        [$first, $last] = self::monthBounds($month);
        $data = self::load($pdo, $userId, $first->format('Y-m-d'), $last->format('Y-m-d'));
        return self::compute($month, $data['schedules'], $data['entries'], $data['holidays'], $data['absences'], date('Y-m-d'));
    }

    public static function year(PDO $pdo, int $userId, int $year): array
    {
        $data = self::load($pdo, $userId, sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year));
        $today = date('Y-m-d');
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[] = self::compute(sprintf('%04d-%02d', $year, $m), $data['schedules'], $data['entries'], $data['holidays'], $data['absences'], $today);
        }
        return ['year' => $year, 'months' => $months] + self::sum($months);
    }

    /** Monday–Sunday week containing $date. */
    public static function week(PDO $pdo, int $userId, string $date): array
    {
        $anchor = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$anchor || $anchor->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException(t('Choose a valid date.'));
        }
        $start = $anchor->modify('monday this week');
        $end = $start->modify('+6 days');
        $data = self::load($pdo, $userId, $start->format('Y-m-d'), $end->format('Y-m-d'));
        $today = date('Y-m-d');

        $byMonth = [];
        foreach ([$start->format('Y-m'), $end->format('Y-m')] as $month) {
            $byMonth[$month] ??= self::compute($month, $data['schedules'], $data['entries'], $data['holidays'], $data['absences'], $today);
        }
        $days = [];
        foreach ($byMonth as $result) {
            foreach ($result['days'] as $day) {
                if ($day['work_date'] >= $start->format('Y-m-d') && $day['work_date'] <= $end->format('Y-m-d')) {
                    $days[] = $day;
                }
            }
        }
        $sum = ['target_minutes' => 0, 'target_to_date_minutes' => 0, 'actual_minutes' => 0, 'extra_minutes' => 0, 'entry_count' => 0];
        foreach ($days as $day) {
            $sum['target_minutes'] += $day['target_minutes'];
            if (!$day['is_future']) {
                $sum['target_to_date_minutes'] += $day['target_minutes'];
            }
            if ($day['worked_minutes'] !== null) {
                $sum['entry_count']++;
                if (!$day['is_non_working']) {
                    $sum['actual_minutes'] += $day['worked_minutes'];
                }
            }
            $sum['extra_minutes'] += $day['extra_minutes'];
        }
        return [
            'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
            'days' => $days,
            'total_minutes' => $sum['actual_minutes'] + $sum['extra_minutes'],
            'performance_percent' => self::percent($sum['actual_minutes'], $sum['target_to_date_minutes']),
        ] + $sum;
    }

    /** Load everything compute() needs for one employee and date range. */
    private static function load(PDO $pdo, int $userId, string $from, string $to): array
    {
        $q = $pdo->prepare('SELECT daily_target_minutes, working_days, effective_from, effective_to FROM employee_schedules
            WHERE user_id = ? AND effective_from <= ? AND (effective_to IS NULL OR effective_to >= ?) ORDER BY effective_from');
        $q->execute([$userId, $to, $from]);
        $schedules = $q->fetchAll();

        $q = $pdo->prepare('SELECT t.id, t.work_date, t.arrival_time, t.leaving_time, t.worked_minutes, t.location_id, l.name AS location,
                t.description, t.event_id, ev.title AS event_title
            FROM time_entries t
            JOIN work_locations l ON l.id = t.location_id
            LEFT JOIN events ev ON ev.id = t.event_id
            WHERE t.user_id = ? AND t.work_date BETWEEN ? AND ?');
        $q->execute([$userId, $from, $to]);
        $entries = [];
        foreach ($q->fetchAll() as $row) {
            $entries[$row['work_date']] = $row;
        }

        $q = $pdo->prepare('SELECT holiday_date, name FROM holidays WHERE holiday_date BETWEEN ? AND ?');
        $q->execute([$from, $to]);
        $holidays = [];
        foreach ($q->fetchAll() as $row) {
            $holidays[$row['holiday_date']] = $row['name'];
        }

        $q = $pdo->prepare('SELECT type, start_date, end_date, minutes_per_day FROM absences WHERE user_id = ? AND start_date <= ? AND end_date >= ?');
        $q->execute([$userId, $to, $from]);
        $absences = $q->fetchAll();

        return ['schedules' => $schedules, 'entries' => $entries, 'holidays' => $holidays, 'absences' => $absences];
    }

    // ---------------------------------------------------------------- small helpers

    /** @return array{0: DateTimeImmutable, 1: DateTimeImmutable} first and last day of the month */
    private static function monthBounds(string $month): array
    {
        $first = DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01');
        if (!preg_match('/^\d{4}-\d{2}$/', $month) || !$first || $first->format('Y-m') !== $month) {
            throw new InvalidArgumentException('Month must use YYYY-MM format.');
        }
        return [$first, $first->modify('last day of this month')];
    }

    /** The schedule version valid on $date, or null. Later effective_from wins if versions overlap. */
    private static function scheduleOn(array $schedules, string $date): ?array
    {
        $found = null;
        foreach ($schedules as $schedule) {
            if ($schedule['effective_from'] <= $date && ($schedule['effective_to'] === null || $schedule['effective_to'] >= $date)) {
                if ($found === null || $schedule['effective_from'] >= $found['effective_from']) {
                    $found = $schedule;
                }
            }
        }
        return $found;
    }

    /** @return int[] ISO weekdays (1 = Monday) */
    private static function workingDays(array $schedule): array
    {
        $days = $schedule['working_days'];
        if (is_string($days)) {
            $days = json_decode($days, true);
        }
        if (!is_array($days)) {
            return [1, 2, 3, 4, 5];
        }
        return array_values(array_map('intval', $days));
    }
}
